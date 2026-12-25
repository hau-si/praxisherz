"""Netzwerkspeicher: Dateien per SMB oder SFTP auf ein NAS legen, ohne Mount und ohne root.

Übernommen aus kienzlezeit (kienzlezeit-backup-und-restore.sh: Remote, quote, safe_remote_path, Hochladen mit „.part“,
Rücklesen und SHA-256-Vergleich) und kienzle-suite-beta (src/InvoiceExport.php: smbclient mit Zugangsdatei, Ordner
schrittweise anlegen, Auswertung von NT_STATUS). Läuft als Dienstbenutzer ph-ablage; die Zugangsdaten bekommt nur er
(/etc/praxisherz/verbindungen/ablage.json, root:ph-ablage 0640).

Module legen Aufträge in ihren Ausgangsordner /var/spool/praxisherz/ablage/<modul>/ (Gruppe ph-ablage):
  <auftrag>.json  {"ziel": "steuerbuero", "ordner": "Rechnungen/{jahr}/{monat}", "name": "2026-03-15_RE-42.pdf", "jahr": "2026", "monat": "03"}
                  „ordner“ liegt unterhalb des festen Basisordners des Ziels.
  <auftrag>.daten die Datei selbst
"""
from __future__ import annotations

import errno
import fcntl
import hashlib
import ipaddress
import json
import os
import re
import secrets
import shutil
import subprocess
import tempfile
import time
import unicodedata
from contextlib import contextmanager
from pathlib import Path

from . import dateien

E = os.environ.get
TARGETS = Path(E('PRAXISHERZ_ABLAGE_ZIELE', '/etc/praxisherz/verbindungen/ablage.json'))
SPOOL = Path(E('PRAXISHERZ_ABLAGE_SPOOL', '/var/spool/praxisherz/ablage'))
STATE = Path(E('PRAXISHERZ_ABLAGE_STATE', '/var/lib/praxisherz/ablage'))
SMBCLIENT = E('PRAXISHERZ_SMBCLIENT', '/usr/bin/smbclient')
SFTP = E('PRAXISHERZ_SFTP', '/usr/bin/sftp')
KEYSCAN = E('PRAXISHERZ_SSH_KEYSCAN', '/usr/bin/ssh-keyscan')
IDENTITY = Path(E('PRAXISHERZ_ABLAGE_SCHLUESSEL', '/var/lib/praxisherz/ablage/.ssh/id_ed25519'))
MAX_FILE = 200 * 1024 * 1024
AUFGEBEN_NACH = 2 * 86400           # nur ungültige Aufträge (fehlende Datei, gelöschtes Ziel …): nach zwei Tagen nach „fehlgeschlagen“
# Ist nur das Ziel nicht erreichbar, bleibt der Auftrag im Ausgang, bis es wieder geht. Abstand der Versuche: (ab Versuch, Sekunden).
PAUSEN = ((48, 3600), (12, 900), (0, 0))
ZIEL_FEHLER = 2                     # so viele Fehlschläge hintereinander an einem Ziel, dann ruht es bis zum nächsten Durchlauf

TARGET_ID = re.compile(r'^[a-z][a-z0-9-]{1,30}$')
HOST = re.compile(r'^(?=.{1,253}$)[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*$')
SHARE = re.compile(r'^[A-Za-z0-9_.$ -]{1,80}$')
USER = re.compile(r'^[A-Za-z0-9_.@\\-]{1,64}$')
DIR = re.compile(r'^[A-Za-z0-9_./ {}-]{0,200}$')
NAME = re.compile(r'^[A-Za-z0-9_][A-Za-z0-9_., -]{0,150}\.[A-Za-z0-9]{1,8}$')
# Lauschordner: Dateien aus der Praxis heißen oft „Datenschutzerklärung_2.pdf“ oder „Überweisung (neu).pdf“: Buchstaben aller Sprachen sind erlaubt,
# aber weiterhin keine Pfad- oder Steuerzeichen und nichts, was der NAS-Befehl (quote) ablehnt.
LISTEN_NAME = re.compile(r'^\w[\w., ()+-]{0,150}\.[A-Za-z0-9]{1,8}$')
JOB = re.compile(r'^[A-Za-z0-9_-]{8,64}$')
HOSTKEY = re.compile(r'^\S+ (ssh-ed25519|ecdsa-sha2-nistp256|ecdsa-sha2-nistp384|ecdsa-sha2-nistp521|rsa-sha2-256|rsa-sha2-512|ssh-rsa) [A-Za-z0-9+/=]{40,1000}$')


class Fehler(Exception):
    pass


class Ungueltig(Fehler):
    """Der Auftrag selbst ist falsch; ein späterer Versuch hilft nur, wenn jemand etwas ändert."""


# ---- Prüfung der Angaben -----------------------------------------------------------------------------------------
def remote_dir(value: str) -> str:
    """Zielordner relativ zur Freigabe bzw. zum Startordner: nur einfache Zeichen, kein „..“."""
    value = (value or '').strip().strip('/')
    if not DIR.match(value) or any(p in ('..', '.') for p in value.split('/')) or '//' in value:
        raise Fehler('Ordner: nur Buchstaben, Zahlen, Leerzeichen, /, _, -, Punkt und {jahr}/{monat}; kein „..“.')
    return value


def quote(value: str) -> str:
    if any(c in value for c in '\n\r\x00"\\;*?[]'):
        raise Fehler('Nicht unterstütztes Sonderzeichen im Pfad.')
    return '"' + value + '"'


def check_target(t: dict) -> dict:
    """Ziel prüfen und vereinheitlichen. Geheimnisse (passwort) bleiben unverändert drin."""
    if not isinstance(t, dict):
        raise Fehler('Ziel ungültig.')
    out = {'id': str(t.get('id', '')), 'name': str(t.get('name', '')).strip()[:60], 'art': t.get('art')}
    if not TARGET_ID.match(out['id']):
        raise Fehler('Kennung des Ziels: 2–31 Zeichen, Kleinbuchstaben, Ziffern, Bindestrich.')
    if not out['name'] or re.search(r'[\x00-\x1f]', out['name']):
        raise Fehler('Bitte eine Bezeichnung angeben.')
    host = str(t.get('host', '')).strip()
    try:
        ipaddress.ip_address(host)
    except ValueError:
        if not HOST.match(host):
            raise Fehler('Servername oder IP-Adresse ungültig.') from None
    out['host'] = host
    out['ordner'] = remote_dir(str(t.get('ordner', '')))
    if '{' in out['ordner'] or '}' in out['ordner']:
        raise Fehler('Basisordner des Ziels ohne Platzhalter; {jahr}/{monat} bestimmt das Modul für seine Dateien.')
    if out['art'] == 'smb':
        if not SHARE.match(str(t.get('freigabe', ''))):
            raise Fehler('Name der Freigabe ungültig.')
        out['freigabe'] = str(t['freigabe'])
        out['gast'] = t.get('gast') is True
        if not out['gast']:
            for k, rx in (('benutzer', USER),):
                if not rx.match(str(t.get(k, ''))):
                    raise Fehler('Benutzername ungültig.')
            out['benutzer'] = str(t['benutzer'])
            out['domaene'] = str(t.get('domaene', ''))[:64]
            if out['domaene'] and not USER.match(out['domaene']):
                raise Fehler('Domäne ungültig.')
            pw = t.get('passwort', '')
            if not isinstance(pw, str) or any(c in pw for c in '\r\n\x00') or len(pw) > 200:
                raise Fehler('Passwort ungültig.')
            out['passwort'] = pw
    elif out['art'] == 'sftp':
        port = t.get('port', 22)
        if not isinstance(port, int) or not 1 <= port <= 65535:
            raise Fehler('Port ungültig.')
        out['port'] = port
        if not USER.match(str(t.get('benutzer', ''))):
            raise Fehler('Benutzername ungültig.')
        out['benutzer'] = str(t['benutzer'])
        hk = str(t.get('hostkey', '')).strip()
        if hk and not HOSTKEY.match(hk):
            raise Fehler('Schlüssel des Servers ungültig.')
        out['hostkey'] = hk
    else:
        raise Fehler('Art: SMB oder SFTP.')
    return out


def folder_for(template: str, year: str, month: str) -> str:
    if not re.fullmatch(r'\d{4}', year) or not re.fullmatch(r'\d{2}', month):
        raise Fehler('Jahr/Monat ungültig.')
    return remote_dir(template.replace('{jahr}', year).replace('{monat}', month))


# ---- Übertragung -------------------------------------------------------------------------------------------------
class Remote:
    """Nur Dateioperationen über SFTP bzw. smbclient; keine Shell auf dem NAS, kein Mount."""

    def __init__(self, target: dict, work: Path):
        self.t = target
        self.work = work

    def command(self, commands: list[str]) -> str:
        t = self.t
        script = commands
        if t['art'] == 'sftp':
            if not t.get('hostkey'):
                raise Fehler('Schlüssel des Servers noch nicht bestätigt.')
            known = self.work / 'known_hosts'
            known.write_text(t['hostkey'].replace(t['hostkey'].split(' ', 1)[0], f'[{t["host"]}]:{t["port"]}' if t['port'] != 22 else t['host'], 1) + '\n')
            args = [SFTP, '-F', '/dev/null', '-q', '-b', '-', '-P', str(t['port']), '-i', str(IDENTITY), '-o', 'BatchMode=yes', '-o', 'IdentitiesOnly=yes',
                    '-o', 'StrictHostKeyChecking=yes', '-o', 'GlobalKnownHostsFile=/dev/null', '-o', f'UserKnownHostsFile={known}',
                    '-o', 'ConnectTimeout=15', f'{t["benutzer"]}@{t["host"]}']
            r = subprocess.run(args, input='\n'.join(script) + '\n', capture_output=True, text=True, timeout=600)
            failed = r.returncode != 0
        else:
            args = [SMBCLIENT, f'//{t["host"]}/{t["freigabe"]}', '--option=client min protocol=SMB2', '--option=unix charset=UTF-8',
                    '-m', 'SMB3', '-t', '60', '-c', '; '.join(script)]
            if t.get('gast'):
                args += ['-U', 'guest%', '-N', '--use-kerberos=off']
            else:
                auth = self.work / 'auth'
                fd = os.open(auth, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)
                with os.fdopen(fd, 'w') as f:
                    f.write(f'username = {t["benutzer"]}\npassword = {t["passwort"]}\n' + (f'domain = {t["domaene"]}\n' if t.get('domaene') else ''))
                args += ['-A', str(auth)]
            r = subprocess.run(args, capture_output=True, text=True, timeout=600)
            codes = sorted(set(re.findall(r'\bNT_STATUS_[A-Z0-9_]{1,64}\b', r.stdout + r.stderr)) - {'NT_STATUS_OBJECT_NAME_COLLISION'})
            failed = r.returncode != 0 or bool(codes)
            if failed and codes:
                raise Fehler('Netzwerkspeicher: ' + ', '.join(codes[:3]))
        if failed:
            raise Fehler('Übertragung fehlgeschlagen. Server, Freigabe, Zugangsdaten und Rechte prüfen.')
        return r.stdout

    @staticmethod
    def _cds(parts: list[str]) -> list[str]:
        return [f'cd {quote(p)}' for p in parts]

    def mkdirs(self, folder: str) -> list[str]:
        """Ordner Ebene für Ebene anlegen; „existiert bereits“ ist kein Fehler. Liefert die Ebenen."""
        parts = [p for p in self.t['ordner'].split('/') + folder.split('/') if p]
        for i, part in enumerate(parts):
            if self.t['art'] == 'sftp':
                self.command(self._cds(parts[:i]) + [f'-mkdir {quote(part)}'])
            else:
                try:
                    self.command(self._cds(parts[:i]) + [f'mkdir {quote(part)}'])
                except Fehler:
                    pass   # meist „existiert bereits“; echte Fehler zeigt das folgende Hochladen
        return parts

    def put_verified(self, local: Path, folder: str, name: str) -> str:
        """Hochladen als „.part“, zurücklesen, Prüfsumme vergleichen, dann umbenennen."""
        if not NAME.match(name):
            raise Fehler('Dateiname ungültig.')
        cds = self._cds(self.mkdirs(folder))
        part = name + '.part'
        back = self.work / 'zurueck'
        self.command(cds + [f'put {quote(str(local))} {quote(part)}'])
        self.command(cds + [f'get {quote(part)} {quote(str(back))}'])
        if not back.is_file() or sha256(back) != sha256(local):
            raise Fehler('Prüfung nach dem Hochladen fehlgeschlagen.')
        self.command(cds + [f'rename {quote(part)} {quote(name)}'])
        return '/'.join([p for p in [self.t['ordner'], folder] if p] + [name])

    def listing(self, folder: str, streng: bool = False) -> list[str]:
        """Dateinamen (keine Ordner) eines Ordners auf dem NAS; leer, wenn der Ordner fehlt.
        streng: Fehler (auch fehlender Ordner) werfen statt einer leeren Liste – wer daraus „Datei ist weg“ schließt, braucht das."""
        parts = [p for p in self.t['ordner'].split('/') + folder.split('/') if p]
        try:
            out = self.command(self._cds(parts) + (['ls -1'] if self.t['art'] == 'sftp' else ['ls']))
        except Fehler:
            if streng:
                raise
            return []
        names = []
        for line in out.splitlines():
            if self.t['art'] == 'sftp':
                name = line.strip()
            else:
                m = re.match(r'^  (\S.*?)\s+([A-Z]*)\s+(\d+)\s+\w{3} \w{3} ', line)
                if not m or 'D' in m.group(2):
                    continue
                name = m.group(1)
            if LISTEN_NAME.match(unicodedata.normalize('NFC', name)) and not name.endswith('.part') and name not in names:
                names.append(name)
        return sorted(names)

    def fetch(self, folder: str, name: str, local: Path) -> None:
        """Eine Datei holen (Prüfsumme über zweites Lesen), dann auf dem NAS löschen."""
        if not LISTEN_NAME.match(unicodedata.normalize('NFC', name)):
            raise Fehler('Dateiname ungültig.')
        parts = [p for p in self.t['ordner'].split('/') + folder.split('/') if p]
        cds = self._cds(parts)
        second = self.work / 'zweite'
        self.command(cds + [f'get {quote(name)} {quote(str(local))}'])
        self.command(cds + [f'get {quote(name)} {quote(str(second))}'])
        if not local.is_file() or not second.is_file() or sha256(local) != sha256(second):
            raise Fehler('Prüfung nach dem Herunterladen fehlgeschlagen.')
        second.unlink()

    def remove(self, folder: str, name: str) -> None:
        parts = [p for p in self.t['ordner'].split('/') + folder.split('/') if p]
        self.command(self._cds(parts) + [('rm ' if self.t['art'] == 'sftp' else 'del ') + quote(name)])

    def probe(self, folder: str) -> None:
        name = f'praxisherz-verbindungstest-{secrets.token_hex(6)}.txt'
        src = self.work / 'probe'
        src.write_text(secrets.token_hex(16))
        cds = self._cds(self.mkdirs(folder))
        self.command(cds + [f'put {quote(str(src))} {quote(name)}'])
        try:
            back = self.work / 'zurueck'
            self.command(cds + [f'get {quote(name)} {quote(str(back))}'])
            if sha256(back) != sha256(src):
                raise Fehler('Verbindungstest: Inhalt stimmt nach dem Zurücklesen nicht.')
        finally:
            self.command(cds + [('rm ' if self.t['art'] == 'sftp' else 'del ') + quote(name)])


def sha256(path: Path) -> str:
    h = hashlib.sha256()
    with open(path, 'rb') as f:
        for block in iter(lambda: f.read(1 << 20), b''):
            h.update(block)
    return h.hexdigest()


@contextmanager
def _platte():
    """Arbeitsordner für den Inhalt geholter Dateien, auf der Platte: /tmp liegt beim Lauf alle 15 Sekunden im Arbeitsspeicher und ist zu klein für
    zwei Kopien mit je MAX_FILE. Was ein abgebrochener Lauf liegen ließ, verschwindet nach einem Tag."""
    ordner = STATE / 'arbeit'
    ordner.mkdir(mode=0o700, parents=True, exist_ok=True)
    for alt in ordner.iterdir():
        try:
            if alt.name.startswith('praxisherz-ablage-') and alt.lstat().st_mtime < time.time() - 86400:
                shutil.rmtree(alt, ignore_errors=True)
        except OSError:
            continue
    with tempfile.TemporaryDirectory(prefix='praxisherz-ablage-', dir=ordner) as tmp:
        yield Path(tmp)


def test_target(target: dict) -> str:
    """Schreiben, Zurücklesen und Löschen einer Testdatei."""
    t = check_target(target)
    with tempfile.TemporaryDirectory(prefix='praxisherz-ablage-') as tmp:
        Remote(t, Path(tmp)).probe('')
    return f'Schreiben, Zurücklesen und Löschen auf {t["name"]} erfolgreich.'


def scan_hostkey(host: str, port: int) -> list[str]:
    """Schlüssel des SFTP-Servers abrufen (zum Bestätigen durch den Admin anhand des Fingerabdrucks)."""
    if not (HOST.match(host) or _is_ip(host)) or not 1 <= port <= 65535:
        raise Fehler('Server ungültig.')
    r = subprocess.run([KEYSCAN, '-T', '10', '-p', str(port), '-t', 'ed25519,ecdsa,rsa', host], capture_output=True, text=True, timeout=30)
    keys = [line.strip() for line in r.stdout.splitlines() if HOSTKEY.match(line.strip())]
    if not keys:
        raise Fehler('Der Server liefert keinen SSH-Schlüssel. Adresse und Port prüfen.')
    return keys


def fingerprint(hostkey: str) -> str:
    import base64
    blob = base64.b64decode(hostkey.split()[2])
    return 'SHA256:' + base64.b64encode(hashlib.sha256(blob).digest()).decode().rstrip('=')


def _is_ip(v: str) -> bool:
    try:
        ipaddress.ip_address(v)
        return True
    except ValueError:
        return False


# ---- Aufträge der Module -----------------------------------------------------------------------------------------
def load_targets() -> dict[str, dict]:
    try:
        data = json.loads(TARGETS.read_text(encoding='utf-8'))
    except FileNotFoundError:
        return {}
    return {t['id']: check_target(t) for t in data.get('ziele', [])}


def _gemerkte() -> dict:
    """Stände der Aufträge aus status.json."""
    try:
        d = json.loads((STATE / 'status.json').read_text(encoding='utf-8')).get('auftraege')
    except (OSError, ValueError, AttributeError):
        d = None
    return d if isinstance(d, dict) else {}


def _nichts_neues(alt, neu: dict) -> bool:
    """Prüfung eines Lauschordners ohne neue Datei und mit demselben Ergebnis wie beim letzten Mal?"""
    ohne = ('zeit', 'anzahl')
    return isinstance(alt, dict) and not neu.get('anzahl') and {k: v for k, v in alt.items() if k not in ohne} == {k: v for k, v in neu.items() if k not in ohne}


def _status(jobs: dict) -> None:
    alt = _gemerkte()
    STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    d = {'zeit': int(time.time()), 'auftraege': jobs, **liegengeblieben(jobs)}
    # Lauschordner ohne neue Datei: Hat sich nur die Uhrzeit geändert, zählt das nicht als Änderung (sonst alle fünf Minuten die ganze Liste neu).
    if dateien.unveraendert(STATE / 'status.json', {**d, 'auftraege': {k: alt[k] if k.endswith('/lauschen') and _nichts_neues(alt.get(k), j) else j for k, j in jobs.items()}}):
        return
    tmp = STATE / '.status.neu'
    tmp.write_text(json.dumps(d, ensure_ascii=False, indent=1))
    os.chmod(tmp, 0o644)
    os.replace(tmp, STATE / 'status.json')


def _modulordner() -> list[Path]:
    return [p for p in sorted(SPOOL.iterdir()) if re.fullmatch(r'[a-z][a-z0-9-]{1,28}', p.name) and p.is_dir() and not p.is_symlink()] if SPOOL.is_dir() else []


def liegengeblieben(jobs: dict | None = None) -> dict:
    """Für die Anzeige der Basis, je Modul Zahl, Bytes und Zeit der ältesten Datei: „wartend“ (im Ausgang, wird weiter versucht) und
    „aufgegeben“ (Ordner fehlgeschlagen; dort holt sie niemand mehr von selbst ab). Bei Wartendem steht der letzte Fehlergrund dabei (aus den Ständen der Aufträge)."""
    out: dict = {'wartend': {}, 'aufgegeben': {}}
    for d in _modulordner():
        for art, ordner in (('wartend', d), ('aufgegeben', d / 'fehlgeschlagen')):
            zahl = summe = 0
            seit = 0
            try:
                namen = [] if ordner.is_symlink() else os.listdir(ordner)
            except OSError:
                continue
            for n in namen:
                try:
                    st = os.lstat(ordner / n)
                except OSError:
                    continue
                if n.endswith('.daten'):
                    summe += st.st_size
                elif n.endswith('.json'):
                    zahl += 1
                    seit = min(seit or int(st.st_mtime), int(st.st_mtime))
            if zahl or (summe and art == 'aufgegeben'):
                out[art][d.name] = {'zahl': zahl, 'bytes': summe, 'seit': seit}
        fehler = [j for k, j in (jobs or {}).items() if k.startswith(d.name + '/') and not k.endswith('/lauschen') and isinstance(j, dict)
                  and j.get('zustand') == 'fehler' and j.get('meldung')]
        if d.name in out['wartend'] and fehler:
            out['wartend'][d.name]['meldung'] = str(max(fehler, key=lambda j: (int(j.get('versuche') or 0) > 0, int(j.get('zeit') or 0)))['meldung'])[:200]
    return out


def _anfrage(pfad: Path, grenze: int, fehler: str) -> dict:
    """Auftrags- bzw. Anfragedatei eines Moduls lesen: nur eine normale Datei, nie über einen Verweis, nie wartend (Pipe)."""
    try:
        roh = dateien.lesen(pfad, grenze)
        d = json.loads(roh.decode('utf-8')) if len(roh) <= grenze else None
    except (OSError, ValueError):
        d = None
    if not isinstance(d, dict):
        raise Ungueltig(fehler)
    return d


BEFEHLE = ('erneut', 'loeschen', 'jetzt', 'verwerfen')       # die letzten beiden gelten Wartendem: ohne Pause versuchen bzw. nach WARTET_LANGE löschen
WARTET_LANGE = 86400
MODUL = re.compile(r'[a-z][a-z0-9-]{1,28}')


def befehl_schreiben(tun: str, modul: str) -> None:
    """Vom root-Dienst der Verbindungen: Liegengebliebenes eines Moduls noch einmal versuchen oder löschen (praxisherz-ablage-lauschen führt aus)."""
    if tun not in BEFEHLE or not MODUL.fullmatch(modul):
        raise ValueError('Unbekannte Auswahl.')
    dateien.schreiben(STATE, f'befehl-{modul}.json', json.dumps({'tun': tun, 'modul': modul}).encode('utf-8'), 0o644)


def _befehle() -> tuple[bool, set[str]]:
    """Wartende Befehle ausführen (nur unter der Sperre aufrufen); liefert, ob es welche gab, und die Module, deren Wartendes sofort dran ist."""
    jetzt: set[str] = set()
    da = sorted(STATE.glob('befehl-*.json')) if STATE.is_dir() else []
    for p in da:
        try:
            d = json.loads(dateien.lesen(p, 1024).decode('utf-8'))
        except (OSError, ValueError):
            d = {}
        p.unlink(missing_ok=True)
        ordner = SPOOL / str(d.get('modul')) / 'fehlgeschlagen'
        if d.get('tun') == 'jetzt' and MODUL.fullmatch(str(d.get('modul'))):
            jetzt.add(d['modul'])
            continue
        if d.get('tun') == 'verwerfen' and MODUL.fullmatch(str(d.get('modul'))) and ordner.parent in _modulordner():
            for meta in ordner.parent.glob('*.json'):
                if _alter(meta) >= WARTET_LANGE:
                    meta.unlink(missing_ok=True)
                    meta.with_suffix('.daten').unlink(missing_ok=True)
            continue
        if d.get('tun') not in BEFEHLE or not MODUL.fullmatch(str(d.get('modul'))) or ordner.parent.is_symlink() or ordner.is_symlink() or not ordner.is_dir():
            continue
        if d['tun'] == 'erneut':
            _zurueck(ordner)
            continue
        for f in list(ordner.iterdir()):
            if f.suffix in ('.daten', '.json') and (f.is_symlink() or not f.is_dir()):
                f.unlink(missing_ok=True)
    return bool(da), jetzt


def _zurueck(ordner: Path) -> None:
    """Aufgegebenes zurück in den Ausgang; die Frist beginnt neu. „.daten“ kommt vor „.json“: ein Auftrag steht nie ohne seine Datei im Ausgang."""
    for f in sorted(ordner.iterdir()):
        ziel = ordner.parent / f.name
        if f.suffix in ('.daten', '.json') and f.is_file() and not f.is_symlink() and not os.path.lexists(ziel):
            try:
                os.utime(f)              # die Dateien gehören dem Modul; mit Schreibrecht der Gruppe ist „jetzt“ erlaubt
            except OSError:
                pass
            os.rename(f, ziel)


LISTEN_EXT = re.compile(r'^[a-z0-9]{2,5}$')
LISTEN_MAX = 20     # Dateien je Durchlauf und Modul


def listen(module_dir: Path, targets: dict[str, dict]) -> dict:
    """Lauschordner auf dem NAS: neue Dateien in <Modul>/eingang/ holen, erst nach geprüfter Kopie auf dem NAS löschen.

    Die Anfrage schreibt das Modul in lauschen.anfrage: {"ziel": "<id>", "ordner": "Fax-Eingang", "endungen": ["pdf", …]}."""
    info = {'modul': module_dir.name, 'zeit': int(time.time()), 'zustand': 'ok', 'anzahl': 0}
    request = module_dir / 'lauschen.anfrage'
    try:
        req = _anfrage(request, 2048, 'Lauschordner: Anfrage ungültig.')
        target = targets.get(str(req.get('ziel')))
        if target is None:
            raise Fehler('Lauschordner: unbekanntes Ziel.')
        folder = remote_dir(str(req.get('ordner', '')))
        if not folder:
            raise Fehler('Lauschordner: Ordner fehlt.')
        exts = [str(e).lower() for e in (req.get('endungen') or []) if LISTEN_EXT.match(str(e).lower())][:10] or ['pdf']
        inbox = module_dir / 'eingang'
        inbox.mkdir(mode=0o2770, exist_ok=True)
        if inbox.is_symlink():
            raise Fehler('Lauschordner: Eingang ungültig.')
        for old in inbox.iterdir():          # Dateien früherer Versionen (0660) lesbar machen
            if old.is_file() and not old.is_symlink() and old.stat().st_mode & 0o004 == 0:
                os.chmod(old, 0o664)
        with tempfile.TemporaryDirectory(prefix='praxisherz-ablage-') as tmp:
            remote = Remote(target, Path(tmp))
            for name in remote.listing(folder):
                if name.rsplit('.', 1)[-1].lower() not in exts:
                    continue
                if info['anzahl'] >= LISTEN_MAX:
                    break
                with _platte() as platte:
                    local = platte / 'datei'
                    Remote(target, platte).fetch(folder, name, local)
                    if local.stat().st_size > MAX_FILE:
                        raise Fehler(f'Lauschordner: „{name}“ ist zu groß.')
                    lokal = unicodedata.normalize('NFC', name)      # manche NAS melden Umlaute getrennt (a + Trema)
                    dest = inbox / lokal
                    n = 1
                    while dest.exists():
                        dest = inbox / f'{n}-{lokal}'
                        n += 1
                    # Rechte: das Modul (Besitzer des Ordners, nicht in der Gruppe ph-ablage) muss lesen können; der Ordner (2770) schließt andere aus
                    dateien.schreiben(inbox, dest.name, local, 0o664)
                try:
                    remote.remove(folder, name)
                except Fehler:
                    dest.unlink(missing_ok=True)       # sonst käme die Datei beim nächsten Durchlauf doppelt
                    raise
                info['anzahl'] += 1
    except (Fehler, OSError, ValueError, subprocess.SubprocessError) as e:
        info.update(zustand='fehler', meldung=str(e)[:200])
    return info


HOLEN_MAX = 40          # Dateien je Durchlauf und Modul
LISTE_MAX = 5000        # Dateinamen je Ordnerliste (Antwort an das Modul)


class _Fertig(Exception):
    """Ordnerliste erledigt (kein Holen einer Datei)."""


HOLEN_ALT = 3600        # geholte Dateien, die das Modul nicht abgeholt hat, und liegengebliebene Anfragen nach einer Stunde entfernen


def hat_holen(module_dir: Path) -> bool:
    ordner = module_dir / 'holen'
    return ordner.is_dir() and not ordner.is_symlink() and any(ordner.glob('*.json'))


def holen(module_dir: Path, targets: dict[str, dict]) -> int:
    """Lesezugriff: einzelne Dateien vom NAS zurückholen, ohne sie dort zu löschen.

    Das Modul schreibt <Modul>/holen/<kennung>.json: {"ziel": "<id>", "ordner": "Sono/4711/2026-01-02_Abdomen_S1", "name": "Bild-001.jpg"}.
    Die Datei landet in <Modul>/geholt/<kennung>.daten, das Ergebnis in <kennung>.json ({"ok": true} oder {"ok": false, "meldung": …}).
    Mit "art": "liste" (ohne "name") liefert die Antwort stattdessen die Dateinamen des Ordners: {"ok": true, "namen": […]} – nur Namen,
    keine Inhalte; scheitert die Verbindung oder fehlt der Ordner, {"ok": false} (nie eine leere Liste, damit kein Modul daraus
    „alles gelöscht“ schließt). Jede Anfrage wird genau einmal versucht; liefert die Zahl der geholten Dateien."""
    quelle, ziel = module_dir / 'holen', module_dir / 'geholt'
    if not ziel.is_dir() or ziel.is_symlink() or quelle.is_symlink():
        return 0
    grenze = time.time() - HOLEN_ALT
    for alt in list(ziel.iterdir()) + list(quelle.iterdir()):       # nicht abgeholte Dateien, halbe Anfragen
        try:
            if alt.is_file() and not alt.is_symlink() and alt.stat().st_mtime < grenze:
                alt.unlink()
        except OSError:
            pass
    geholt = 0
    for meta in sorted(quelle.glob('*.json'))[:HOLEN_MAX]:
        job = meta.stem
        ergebnis = {'ok': False, 'zeit': int(time.time())}
        try:
            if not JOB.match(job):
                raise Fehler('Anfrage ungültig.')
            req = _anfrage(meta, 2048, 'Anfrage ungültig.')
            target = targets.get(str(req.get('ziel')))
            if target is None:
                raise Fehler('Unbekanntes Ziel.')
            folder = remote_dir(str(req.get('ordner', '')))
            if '{' in folder or '}' in folder:
                raise Fehler('Ordner ungültig.')
            if req.get('art') == 'liste':
                with tempfile.TemporaryDirectory(prefix='praxisherz-ablage-') as tmp:
                    namen = Remote(target, Path(tmp)).listing(folder, streng=True)
                ergebnis.update(ok=True, namen=namen[:LISTE_MAX], vollstaendig=len(namen) <= LISTE_MAX)
                raise _Fertig
            name = str(req.get('name', ''))
            if not NAME.match(name):
                raise Fehler('Dateiname ungültig.')
            with _platte() as platte:
                local = platte / 'datei'
                Remote(target, platte).fetch(folder, name, local)
                if local.stat().st_size > MAX_FILE:
                    raise Fehler('Die Datei ist zu groß.')
                groesse = local.stat().st_size
                dateien.schreiben(ziel, f'{job}.daten', local, 0o664)       # wie im Eingang des Lauschordners: das Modul liest als Besitzer des Ordners
            ergebnis.update(ok=True, groesse=groesse)
            geholt += 1
        except _Fertig:
            pass
        except (Fehler, OSError, ValueError, subprocess.SubprocessError) as e:
            ergebnis['meldung'] = str(e)[:200]
        try:
            meta.unlink()
        except OSError:
            pass
        if JOB.match(job):
            dateien.schreiben(ziel, f'{job}.json', json.dumps(ergebnis, ensure_ascii=False).encode('utf-8'), 0o664)
    return geholt


def _sperre(blocking: bool):
    """Sperrdatei: Auftragsdurchlauf und schneller Lauschordner-Durchlauf schreiben beide status.json und dürfen sich nicht überlappen."""
    STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    handle = open(STATE / '.sperre', 'a')  # noqa: SIM115
    try:
        fcntl.flock(handle, fcntl.LOCK_EX | (0 if blocking else fcntl.LOCK_NB))
    except OSError:
        handle.close()
        return None
    return handle


def lauschen_nur() -> dict:
    """Nur die Lauschordner prüfen (alle paar Sekunden aus praxisherz-ablage-lauschen.timer): neue Dateien erscheinen fast sofort.
    Läuft gerade der Auftragsdurchlauf, wird ausgesetzt; ohne Lauschordner-Anfrage endet der Lauf sofort."""
    module_dirs = [p for p in sorted(SPOOL.iterdir()) if p.is_dir() and not p.is_symlink()
                   and re.fullmatch(r'[a-z][a-z0-9-]{1,28}', p.name) and (p / 'lauschen.anfrage').is_file()] if SPOOL.is_dir() else []
    hol_dirs = [p for p in sorted(SPOOL.iterdir()) if p.is_dir() and not p.is_symlink()
                and re.fullmatch(r'[a-z][a-z0-9-]{1,28}', p.name) and hat_holen(p)] if SPOOL.is_dir() else []
    befehle = STATE.is_dir() and any(STATE.glob('befehl-*.json'))
    if not module_dirs and not hol_dirs and not befehle:
        return {}
    sperre = _sperre(False)
    if sperre is None:
        return {}
    try:
        gab_es, jetzt = _befehle() if befehle else (False, set())
        if gab_es:
            try:
                jobs = json.loads((STATE / 'status.json').read_text(encoding='utf-8')).get('auftraege', {})
                for k, j in jobs.items():        # keine Pause mehr: Der nächste Durchlauf (alle fünf Minuten, ohne die kurze Frist dieses Laufs) versucht es
                    if k.split('/')[0] in jetzt and j.get('zustand') == 'fehler':
                        j['versuche'] = 0
                _status(jobs)
            except (OSError, ValueError):
                pass
        targets = load_targets()
        for p in hol_dirs:                  # Lesezugriff der Module (Bilder zurückholen): wartet nicht auf den stündlichen Durchlauf
            holen(p, targets)
        if not module_dirs:
            return {}
        old = _gemerkte()
        neu = {f'{p.name}/lauschen': listen(p, targets) for p in module_dirs}
        # Nur schreiben, wenn sich etwas Sichtbares geändert hat, nie nur für eine neue Uhrzeit.
        if any(not _nichts_neues(old.get(k), v) for k, v in neu.items()):
            _status({**old, **neu})
        return neu
    finally:
        sperre.close()


def process() -> dict:
    """Alle Aufträge aller Module abarbeiten. Fehlgeschlagene bleiben liegen und werden später erneut versucht."""
    sperre = _sperre(True)
    try:
        return _abarbeiten()
    finally:
        if sperre is not None:
            sperre.close()


def _alter(meta: Path) -> float:
    try:
        return time.time() - os.lstat(meta).st_mtime
    except OSError:
        return 0


def _aufgeben(module_dir: Path, meta: Path) -> bool:
    failed = module_dir / 'fehlgeschlagen'
    try:
        failed.mkdir(mode=0o770, exist_ok=True)
        if failed.is_symlink():
            return False
        for f in (meta.with_suffix('.daten'), meta):
            if os.path.lexists(f):
                os.rename(f, failed / f.name)
    except OSError:
        return False
    return True


def _pause(versuche: int) -> int:
    return next(sekunden for ab, sekunden in PAUSEN if versuche >= ab)


def _aufgegebenes_zurueck() -> None:
    """Einmalig: Früher galt ein Auftrag schon nach rund vier Stunden ohne Netzwerkspeicher als aufgegeben. Diese Dateien kommen zurück in den
    Ausgang; wirklich ungültige landen danach wieder in „fehlgeschlagen“."""
    marke = STATE / 'aufgegebenes-zurueck'
    if marke.exists():
        return
    for module_dir in _modulordner():
        ordner = module_dir / 'fehlgeschlagen'
        if ordner.is_symlink() or not ordner.is_dir():
            continue
        _zurueck(ordner)
    marke.write_text(str(int(time.time())))


def _uebertragen(meta: Path, targets: dict[str, dict], tot: dict) -> tuple[str, str]:
    """Einen Auftrag übertragen; liefert (Ziel, Pfad auf dem NAS). Hochgeladen wird immer eine eigene Kopie: Der Ausgang gehört dem Modul,
    es könnte die Datei nach der Prüfung gegen einen Verweis auf die Zugangsdaten dieses Dienstes austauschen."""
    if not JOB.match(meta.stem):
        raise Ungueltig('Auftrag ungültig.')
    req = _anfrage(meta, 4096, 'Auftrag ungültig.')
    target = targets.get(str(req.get('ziel')))
    if target is None:
        raise Ungueltig('Unbekanntes Ziel.')
    name = str(req.get('name', ''))
    if not NAME.match(name):
        raise Ungueltig('Dateiname ungültig.')
    try:
        folder = folder_for(remote_dir(str(req.get('ordner', ''))), str(req.get('jahr', '0000')), str(req.get('monat', '00')))
    except Fehler as e:
        raise Ungueltig(str(e)) from None
    if tot.get(target['id'], 0) >= ZIEL_FEHLER:
        raise _Ruht
    with tempfile.TemporaryDirectory(prefix='praxisherz-ablage-') as tmp:
        kopie = Path(tmp) / 'datei'
        try:
            dateien.kopie_holen(meta.with_suffix('.daten'), kopie, MAX_FILE)
        except ValueError:
            raise Ungueltig('Datei fehlt oder ist zu groß.') from None
        except OSError as e:
            if e.errno in (errno.ENOENT, errno.ELOOP, errno.EINVAL, errno.ENXIO):
                raise Ungueltig('Datei fehlt oder ist zu groß.') from None
            raise                                        # z. B. kein Platz für die Kopie: später erneut
        try:
            path = Remote(target, Path(tmp)).put_verified(kopie, folder, name)
        except (Fehler, OSError, ValueError, subprocess.SubprocessError):
            tot[target['id']] = tot.get(target['id'], 0) + 1
            raise
    tot[target['id']] = 0
    return target['id'], path


class _Ruht(Exception):
    """Das Ziel antwortet in diesem Durchlauf nicht; der Auftrag wartet, ohne als Versuch zu zählen."""


def _abarbeiten() -> dict:
    targets = load_targets()
    old = _gemerkte()
    _aufgegebenes_zurueck()
    jetzt = _befehle()[1]
    jobs: dict = {}
    tot: dict = {}
    now = int(time.time())
    geaendert = TARGETS.stat().st_mtime if TARGETS.exists() else 0      # Zugang neu gespeichert: gleich wieder versuchen, ohne Pause
    for module_dir in _modulordner():
        module = module_dir.name
        for meta in sorted(module_dir.glob('*.json')):
            key = f'{module}/{meta.stem}'
            vorher = old.get(key) if isinstance(old.get(key), dict) and old[key].get('zustand') == 'fehler' else {}
            versuche = int(vorher.get('versuche') or 0)
            info = {'modul': module, 'versuche': versuche + 1, 'zeit': int(time.time())}
            if module not in jetzt and versuche and int(vorher.get('zeit') or 0) > geaendert and 0 <= now - int(vorher['zeit']) < _pause(versuche):
                jobs[key] = vorher
                continue
            try:
                ziel, path = _uebertragen(meta, targets, tot)
                meta.unlink()
                meta.with_suffix('.daten').unlink()
                info.update(zustand='abgelegt', ziel=ziel, pfad=path)
            except _Ruht:
                info = {**info, **vorher, 'zustand': 'fehler', 'versuche': versuche, 'meldung': vorher.get('meldung') or 'Der Netzwerkspeicher antwortet nicht.'}
            except (Fehler, OSError, ValueError, subprocess.SubprocessError) as e:
                info.update(zustand='fehler', meldung=str(e)[:200])
                if isinstance(e, Ungueltig) and _alter(meta) >= AUFGEBEN_NACH and _aufgeben(module_dir, meta):
                    info['zustand'] = 'aufgegeben'
            jobs[key] = info
    for module_dir in _modulordner():
        if hat_holen(module_dir):
            holen(module_dir, targets)
        if (module_dir / 'lauschen.anfrage').is_file():
            jobs[f'{module_dir.name}/lauschen'] = listen(module_dir, targets)
    # Erledigte Einträge eine Woche lang anzeigen.
    for key, info in old.items():
        if key not in jobs and info.get('zustand') in ('abgelegt', 'aufgegeben') and info.get('zeit', 0) > time.time() - 7 * 86400:
            jobs[key] = info
    _status(jobs)
    return jobs
