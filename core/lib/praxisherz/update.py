"""Updater Praxisherz (root-Dienst, Aufruf über core/bin/praxisherz-update). Konzept: docs/ARCHITEKTUR.md, „Updates“.

Ablauf einer Aktualisierung der Basis:
 1. Release-Liste der Quelle lesen (GitHub-Releases von hau-si/praxisherz), nur Kanal stabil bzw. beta.
 2. Manifest, Signatur und Archiv laden; Signatur, Manifest und Archiv prüfen; nur neuere Versionen.
 3. Archiv in einen Arbeitsordner auspacken und jede Datei gegen das Manifest prüfen.
 4. Kein Update, solange ein Modul „beschäftigt“ meldet (hooks.busy).
 5. Dienste anhalten, Daten-Schnappschuss (Datenordner und Einstellungen der Basis).
 6. Installer des neuen Releases ausführen: Versionsordner /opt/praxisherz/core/releases/<version>, Verweis „current“.
 7. Prüfung nach dem Start: /_health antwortet mit der neuen Version.
 8. Bei Fehler oder Abbruch (auch Stromausfall: Prüfung beim nächsten Start) Rücksprung auf den vorherigen Stand.
Aus kienzle-suite-beta (scripts/self-update.sh, src/Updater.php) übernommen: Anfragedatei, Status und Protokoll,
nur HTTPS, Größenbegrenzung, Rücksicherung bei Fehler, Sperre bei laufender Kartenzahlung (jetzt hooks.busy).

Sicherheitsupdates: Die Kennzeichnung steht im Manifest (release.kennzeichen) und ist damit unterschrieben. Gekennzeichnete Versionen mit
gültiger Signatur spielt automatisch() von selbst ein, zu jeder Uhrzeit und auf demselben Weg wie oben; ohne Signatur wird nur gemeldet.
"""
from __future__ import annotations

import errno
import fcntl
import json
import os
import pwd
import re
import shutil
import stat
import subprocess
import time
import urllib.parse
import urllib.request
from pathlib import Path

from . import dateien
from . import manifest
from . import release
from . import teilen

# runuser liegt in /usr/sbin; der Dienst hat nicht immer sbin im PATH: absoluten Pfad bestimmen.
RUNUSER_BIN = next((c for c in ('/usr/sbin/runuser', '/usr/bin/runuser', '/sbin/runuser') if os.path.exists(c)), 'runuser')

E = os.environ.get
STATE = Path(E('PRAXISHERZ_UPDATE_STATE', '/var/lib/praxisherz/update'))
REQUEST = Path(E('PRAXISHERZ_UPDATE_REQUEST', '/var/lib/praxisherz/core/anfragen/update.json'))
KEYS = Path(E('PRAXISHERZ_UPDATE_KEYS', '/etc/praxisherz/release-keys'))
CORE = Path(E('PRAXISHERZ_UPDATE_CORE', '/opt/praxisherz/core'))
DATA = Path(E('PRAXISHERZ_UPDATE_DATA', '/var/lib/praxisherz/core'))
SETTINGS = Path(E('PRAXISHERZ_UPDATE_SETTINGS', '/etc/praxisherz/core'))
MODULES = Path(E('PRAXISHERZ_UPDATE_MODULES', '/var/lib/praxisherz/core/modules.json'))
SOURCE = E('PRAXISHERZ_UPDATE_QUELLE', 'github:hau-si/praxisherz')
STOP = E('PRAXISHERZ_UPDATE_STOP', 'systemctl stop praxisherz-core-php.service')
START = E('PRAXISHERZ_UPDATE_START', 'systemctl restart praxisherz-core-php.service nginx.service')
HEALTH = E('PRAXISHERZ_UPDATE_HEALTH', '')            # leer = /_health über den ersten Servernamen
HEALTH_SECONDS = int(E('PRAXISHERZ_UPDATE_HEALTH_SECONDS', '60'))
KEEP_RELEASES = 2                                 # die laufende und die vorige Version
KEEP_SNAPSHOTS = 2                                # zwei Rückwege; der ältere, falls ein Update nur neu eingespielt wurde
MAX_LIST = 2 * 1024 * 1024
LISTE_SEITEN = 3                           # je 100 Releases
ANSTOSS = E('PRAXISHERZ_UPDATE_ANSTOSS', 'systemctl --no-block start praxisherz-update-anwenden.service')    # der Prüfdienst darf nichts installieren
ANKUENDIGUNG = int(E('PRAXISHERZ_UPDATE_ANKUENDIGUNG', '300'))   # so viele Sekunden vor einem Update von selbst steht es auf allen offenen Seiten
VERSUCHE = 3                                      # so oft wird ein Sicherheitsupdate von selbst neu versucht, wenn es scheitert (beschäftigt zählt nicht)
WARTEN_MELDEN = 6 * 3600                          # wartet es länger (Module beschäftigt), geht eine E-Mail hinaus
MANIFESTE = 10                                    # so viele der neuesten Releases werden auf Kennzeichen durchgesehen (jedes Manifest wird nur einmal geladen)
INSTALLER = Path(E('PRAXISHERZ_INSTALLER_PID', '/run/praxisherz-installer.pid'))       # schreibt installer/install.sh: seine Prozessnummer


class Fehler(Exception):
    pass


def app_uid() -> int:
    if 'PRAXISHERZ_UPDATE_UID' in os.environ:
        return int(os.environ['PRAXISHERZ_UPDATE_UID'])
    return pwd.getpwnam('ph-core').pw_uid


# ---- Protokoll und Status ----------------------------------------------------------------------------------------
def _write_json(path: Path, data: dict, mode: int = 0o644) -> None:
    path.parent.mkdir(mode=0o755, parents=True, exist_ok=True)
    tmp = path.with_name('.' + path.name + '.neu')
    with open(os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, mode), 'w', encoding='utf-8') as f:
        json.dump(data, f, ensure_ascii=False, indent=1)
    os.chmod(tmp, mode)
    os.replace(tmp, path)


def read_status() -> dict:
    try:
        return json.loads((STATE / 'status.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return {}


def set_status(**changes) -> dict:
    # Auch die Modulverwaltung und die stündliche Prüfung schreiben hier (Ankündigung): nie den Stand des anderen verlieren.
    STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    with open(os.open(STATE / '.status.sperre', os.O_WRONLY | os.O_CREAT | os.O_NOFOLLOW, 0o600), 'w') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        s = read_status()
        s.update(changes)
        s['time'] = int(time.time())
        _write_json(STATE / 'status.json', s)
    return s


def log(line: str) -> None:
    STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    path = STATE / 'update.log'
    with open(path, 'a', encoding='utf-8') as f:
        f.write(time.strftime('%Y-%m-%d %H:%M:%S ') + re.sub(r'[\x00-\x08\x0b-\x1f\x7f]', '', line)[:500] + '\n')
    os.chmod(path, 0o644)
    if path.stat().st_size > 262144:
        lines = path.read_text(encoding='utf-8', errors='replace').splitlines()[-500:]
        path.write_text('\n'.join(lines) + '\n', encoding='utf-8')


def _settings() -> dict:
    try:
        data = json.loads((STATE / 'einstellungen.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        data = {}
    return data if isinstance(data, dict) else {}


def channel() -> str:
    c = _settings().get('kanal')
    return c if c in release.CHANNELS else 'stabil'


SIGNATUR = ('pflicht', 'beta', 'aus')
DEFAULT_SIGNATUR = E('PRAXISHERZ_UPDATE_SIGNATUR_VORGABE', 'aus')     # Signatur vorerst optional; „pflicht“ wählbar


def signature_mode() -> str:
    """Signaturprüfung: aus (Vorgabe, Entscheidung vom 22.11.2026) | beta (unsignierte Vorabversionen im Beta-Kanal) | pflicht (jede Version
    darf unsigniert sein). Eine vorhandene, aber falsche Signatur wird in jeder Stufe abgelehnt."""
    s = _settings()
    mode = s.get('signatur') if s.get('signatur') in SIGNATUR else ('beta' if s.get('unsigniert') is True else DEFAULT_SIGNATUR)
    return 'pflicht' if mode == 'beta' and channel() != 'beta' else mode


def allow_unsigned(prerelease: bool = True) -> bool:
    mode = signature_mode()
    return mode == 'aus' or (mode == 'beta' and prerelease)


# ---- Quellen -----------------------------------------------------------------------------------------------------
class _HttpsOnly(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        if urllib.parse.urlparse(newurl).scheme != 'https':
            raise Fehler('Weiterleitung auf eine unverschlüsselte Adresse abgelehnt.')
        return super().redirect_request(req, fp, code, msg, headers, newurl)


class GitHub:
    TAG = re.compile(r'^(core|[a-z][a-z0-9-]{1,28})-v(\d[0-9A-Za-z.-]*)$')

    def __init__(self, repo: str):
        if not re.fullmatch(r'[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+', repo):
            raise Fehler('Ungültige Update-Quelle.')
        self.repo = repo
        self.opener = urllib.request.build_opener(_HttpsOnly())

    def _get(self, url: str, limit: int, accept: str) -> bytes:
        if not url.startswith('https://'):
            raise Fehler('Nur HTTPS-Adressen.')
        req = urllib.request.Request(url, headers={'User-Agent': 'praxisherz-update', 'Accept': accept})
        try:
            with self.opener.open(req, timeout=60) as r:
                data = r.read(limit + 1)
        except OSError as e:
            raise Fehler(f'Download fehlgeschlagen: {str(e)[:120]}') from None
        if len(data) > limit:
            raise Fehler('Download zu groß.')
        return data

    def releases(self) -> list[dict]:
        # Basis und Module teilen sich eine Liste: Auf der ersten Seite allein fiele ein selten geändertes Modul nach einigen Updates heraus.
        roh = []
        for seite in range(1, LISTE_SEITEN + 1):
            teil = json.loads(self._get(f'https://api.github.com/repos/{self.repo}/releases?per_page=100&page={seite}', MAX_LIST, 'application/vnd.github+json'))
            roh += teil
            if len(teil) < 100:
                break
        out = []
        for r in roh:
            m = self.TAG.match(str(r.get('tag_name', '')))
            if not m or r.get('draft'):
                continue
            assets = {a['name']: a['browser_download_url'] for a in r.get('assets', []) if isinstance(a, dict) and 'name' in a}
            out.append({'part': m.group(1), 'version': m.group(2), 'prerelease': bool(r.get('prerelease')),
                        'notes': str(r.get('body') or '')[:4000], 'published': str(r.get('published_at') or '')[:20], 'assets': assets})
        return out

    def fetch(self, url: str, limit: int) -> bytes:
        return self._get(url, limit, 'application/octet-stream')


class Folder:
    """Quelle für Tests: Ordner mit releases.json (Felder wie oben, assets: Name → Dateiname) und den Dateien."""

    def __init__(self, path: str):
        self.path = Path(path)

    def releases(self) -> list[dict]:
        return json.loads((self.path / 'releases.json').read_text(encoding='utf-8'))

    def fetch(self, url: str, limit: int) -> bytes:
        p = self.path / Path(url).name
        if p.stat().st_size > limit:
            raise Fehler('Download zu groß.')
        return p.read_bytes()


def source():
    kind, _, value = E('PRAXISHERZ_UPDATE_QUELLE', SOURCE).partition(':')
    if kind == 'github':
        return GitHub(value)
    if kind == 'ordner':
        return Folder(value)
    raise Fehler('Unbekannte Update-Quelle.')


# ---- Zustand der Installation ------------------------------------------------------------------------------------
def installed(part: str = 'core') -> str:
    return (CORE / 'current' / 'VERSION').read_text(encoding='utf-8').strip()


def local_releases() -> list[str]:
    out = []
    for p in (CORE / 'releases').iterdir() if (CORE / 'releases').is_dir() else []:
        if p.is_dir() and not p.is_symlink() and release.VERSION.match(p.name):
            out.append(p.name)
    return sorted(out, key=release.parse_version)


def candidates(listing: list[dict], part: str, current: str, chan: str) -> list[dict]:
    """Neuere Releases dieses Teils im gewählten Kanal (beta sieht auch stabile), neueste zuerst."""
    out = []
    for r in listing:
        try:
            if r['part'] != part or not release.newer(r['version'], current):
                continue
        except release.Fehler:
            continue
        if r['prerelease'] and chan != 'beta':
            continue
        out.append(r)
    return sorted(out, key=lambda r: release.parse_version(r['version']), reverse=True)


def check() -> dict:
    """Nach neuen Versionen sehen und das Ergebnis für das Webinterface ablegen."""
    current = installed()
    try:
        listing = source().releases()
        found = candidates(listing, 'core', current, channel())
        error = None
    except (Fehler, OSError, ValueError, KeyError, TypeError) as e:
        found, error = [], str(e)[:200]
    sig = release.names('core', '0')['signature'].removeprefix('core-0')

    def entry(r):
        return {**{k: r[k] for k in ('version', 'prerelease', 'notes', 'published')}, 'signed': any(a.endswith(sig) for a in r['assets'])}
    # Ohne Signatur nur anzeigen, was sich auch installieren ließe.
    shown = [r for r in found if entry(r)['signed'] or allow_unsigned(r['prerelease'])]
    alt = read_status().get('sicherheit')
    sicher, unlesbar = sicherheit_stand('core', current, shown, STATE / 'kennzeichen.json')
    if sicher is None and (error or unlesbar) and _noch_gueltig(alt, current):
        sicher = alt                            # Quelle oder Manifest gerade nicht lesbar: ein bekanntes Sicherheitsupdate verschwindet dadurch nicht
    return set_status(sicherheit=sicher, installed={'core': current}, channel=channel(), unsigned=signature_mode() != 'pflicht', signatur=signature_mode(),
                      checked_at=int(time.time()), error=error,
                      local=local_releases(), available={'core': [entry(r) for r in shown[:10]]})


def _noch_gueltig(alt, current: str) -> bool:
    """Quelle gerade nicht erreichbar: ein bekanntes Sicherheitsupdate bleibt gemeldet, solange es noch nicht eingespielt ist."""
    return isinstance(alt, dict) and release.VERSION.match(str(alt.get('version'))) is not None and release.newer(alt['version'], current)


def _manifeste(part: str, eintraege: list[dict], merker: Path) -> tuple[list[dict], bool]:
    """Geprüfte Kennzeichen der neuesten Releases (neueste zuerst): [{'version', 'signed', 'sicherheit', 'von_hand'}] und ob eines nicht lesbar war.
    Durchgesehen werden die neuesten MANIFESTE und darüber hinaus nur signierte, bis ein gültig signiertes gefunden ist. Jedes Manifest wird einmal
    geladen (merker). Ein Manifest mit falscher Signatur zählt nie."""
    try:
        gemerkt = json.loads(merker.read_text(encoding='utf-8'))
        gemerkt = gemerkt if isinstance(gemerkt, dict) else {}
    except (OSError, ValueError):
        gemerkt = {}
    alt = gemerkt.get(part) if isinstance(gemerkt.get(part), dict) else {}
    neu, out, unlesbar, weitere = {}, [], False, 0
    for nr, r in enumerate(eintraege):
        n = release.names(part, r['version'])
        signed = n['signature'] in r['assets']
        if nr >= MANIFESTE:
            if not signed or weitere >= MANIFESTE or any(x['signed'] for x in out):
                continue
            weitere += 1
        a = alt.get(r['version'])
        if not isinstance(a, dict) or a.get('signed') is not signed:
            try:
                s = source()
                raw = s.fetch(r['assets'][n['manifest']], 1024 * 1024)
                if signed:
                    release.verify_signature(raw, s.fetch(r['assets'][n['signature']], 1024), release.trusted_keys(KEYS))
                m = release.parse_manifest(raw, part)
                if m['version'] != r['version'] or (m['channel'] == 'beta' and channel() != 'beta'):
                    raise Fehler('Manifest passt nicht zur Version bzw. zum Kanal.')
            except (Fehler, release.Fehler, OSError, ValueError, KeyError, TypeError) as e:
                log(f'{part} {r["version"]}: Kennzeichnung nicht lesbar: {str(e)[:200]}')
                unlesbar = True
                continue
            a = {'signed': signed, **release.sicherheit(m)}
        neu[r['version']] = a
        out.append({'version': r['version'], 'signed': signed, **release.sicherheit(a)})
    if neu != alt:
        _write_json(merker, {**gemerkt, part: neu})
    return out, unlesbar


def sicherheit_stand(part: str, current: str, eintraege: list[dict], merker: Path) -> tuple[dict | None, bool]:
    """Wartendes Sicherheitsupdate aus allen neueren Releases (neueste zuerst): ({'version', 'signed', 'liste', 'von_hand'} oder None, ob ein Manifest
    nicht lesbar war). version = was eingespielt werden soll: das neueste gültig signierte Release, wenn darin eines steckt, sonst das neueste lesbare.
    So verdeckt eine neuere unsignierte, falsch signierte oder nicht gekennzeichnete Version nie ein signiertes Sicherheitsupdate."""
    da, unlesbar = _manifeste(part, eintraege, merker)

    def offen(quellen: list[dict], ziel: str) -> tuple[list[dict], bool]:
        teile = [release.offen(x, current, x['version']) for x in quellen if not release.newer(x['version'], ziel)]
        liste = {z['version']: z for o in teile for z in o['sicherheit']}
        return sorted(liste.values(), key=lambda z: release.parse_version(z['version']), reverse=True), any(o['von_hand'] for o in teile)
    if not da:
        return None, unlesbar
    alle = offen(da, da[0]['version'])[0]
    signiert = [x for x in da if x['signed']]
    for quellen in ([signiert] if signiert else []) + [da]:
        ziel = quellen[0]
        liste, hand = offen(quellen, ziel['version'])
        if liste:
            return {'version': ziel['version'], 'signed': ziel['signed'], 'liste': alle, 'von_hand': hand}, unlesbar
    return None, unlesbar


# ---- Sicherheitsupdates von selbst -------------------------------------------------------------------------------
def sicherheit_auto() -> bool:
    """Einrichtung → Updates → „Sicherheitsupdates von selbst einspielen“ (Vorgabe: an); gilt für Basis und Module."""
    return _settings().get('sicherheit_auto') is not False


def _automatik() -> dict:
    try:
        d = json.loads((STATE / 'automatik.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        d = {}
    return d if isinstance(d, dict) else {}


def _automatik_merken(**werte) -> dict:
    d = {**_automatik(), **werte}
    _write_json(STATE / 'automatik.json', d)
    return d


def _fuer(s: dict) -> dict:
    """Stand der Automatik zu diesem Sicherheitsupdate. Versuche zählen je Version, die eingespielt werden soll; Wartezeit und E-Mails je neuester
    gekennzeichneter Version (kennung): Weitere Versionen ohne neues Kennzeichen lösen keine neue E-Mail aus."""
    a, kennung = _automatik(), s['liste'][0]['version']
    return {'version': s['version'], 'kennung': kennung,
            **({'versuche': a.get('versuche', 0), 'ergebnis': a.get('ergebnis', '')} if a.get('version') == s['version'] else {'versuche': 0, 'ergebnis': ''}),
            **({'seit': a.get('seit', 0), 'gemeldet': a.get('gemeldet', [])} if a.get('kennung') == kennung else {'seit': int(time.time()), 'gemeldet': []})}


def faellig() -> dict | None:
    """Sicherheitsupdate der Basis, das jetzt von selbst eingespielt werden darf: gekennzeichnet, gültig signiert, ohne Handarbeit, nicht schon gescheitert."""
    s = read_status().get('sicherheit')
    if not isinstance(s, dict) or not s.get('liste') or s.get('signed') is not True or s.get('von_hand') or not sicherheit_auto():
        return None
    if not release.VERSION.match(str(s.get('version'))) or not release.newer(s['version'], installed()):
        return None
    a = _fuer(s)
    return None if zurueckgewechselt(s['version']) or a['ergebnis'] in ('ok', 'zurueck') or a['versuche'] >= VERSUCHE else s


def zurueckgewechselt(version: str) -> bool:
    """Ist jemand von Hand von dieser oder einer neueren Version zurückgegangen? Dann kommt sie nicht von selbst wieder, erst die nächste neuere."""
    von = _automatik().get('zurueck_von')
    return isinstance(von, str) and release.VERSION.match(von) is not None and not release.newer(version, von)


def grund_nicht_von_selbst(s: dict) -> str:
    if not s.get('signed'):
        return 'Praxisherz kann seine Herkunft nicht prüfen (nicht signiert) und spielt es deshalb nie von selbst ein.'
    if s.get('von_hand'):
        return 'Dabei ist ein Schritt von Hand nötig; er steht in den Versionshinweisen.'
    if not sicherheit_auto():
        return 'Das Einspielen von selbst ist ausgeschaltet.'
    ergebnis = _fuer(s)['ergebnis']
    if ergebnis == 'ok' or zurueckgewechselt(s['version']):
        return 'Von dieser Version wurde zurückgewechselt. Praxisherz spielt sie deshalb nicht noch einmal von selbst ein.'
    if ergebnis in ('zurueck', 'abgebrochen'):
        return 'Von selbst ließ es sich nicht einspielen.'
    return 'Praxisherz spielt es von selbst ein, sobald kein Modul mehr beschäftigt ist.'


def sicherheit_melden(mail=None) -> bool:
    """Je Version eine E-Mail, wenn ein Sicherheitsupdate auf die Praxis wartet. Spielt Praxisherz es gleich selbst ein, kommt erst das Ergebnis."""
    s = read_status().get('sicherheit')
    if not isinstance(s, dict) or not s.get('liste') or not release.newer(s['version'], installed()):
        return False
    a = _fuer(s)
    if {**_automatik(), **a} != _automatik():
        _automatik_merken(**a)
    if 'wartet' in a['gemeldet'] or 'gescheitert' in a['gemeldet'] or (faellig() and time.time() - a['seit'] < WARTEN_MELDEN):
        return False
    from . import meldung
    text = (f'Für Praxisherz gibt es ein Sicherheitsupdate: Version {s["version"]}.\n\n' + grund_nicht_von_selbst(s)
            + '\n\nBitte unter Einrichtung → Updates einspielen, am besten noch heute. Das dauert wenige Minuten.')
    if not meldung.senden('Sicherheitsupdate wartet', text, mail):
        return False
    _automatik_merken(gemeldet=[*a['gemeldet'], 'wartet'])
    return True


def ankuendigung_beenden(teil: str = 'basis') -> None:
    """Nur die eigene Ankündigung wegnehmen: Inzwischen kann die der Basis bzw. der Module dort stehen."""
    a = read_status().get('ankuendigung')
    if isinstance(a, dict) and a.get('teil', 'basis') == teil:
        set_status(ankuendigung=None)


def gehalten(sperre: Path) -> bool:
    """Hält gerade ein anderer Vorgang diese Sperrdatei? Fehlt sie, hält sie niemand."""
    try:
        with open(os.open(sperre, os.O_RDONLY | os.O_NOFOLLOW)) as f:
            fcntl.flock(f, fcntl.LOCK_SH | fcntl.LOCK_NB)      # geteilt: Zwei, die nur nachsehen, stören sich nicht
        return False
    except BlockingIOError:
        return True
    except OSError:
        return False


def installer_laeuft() -> bool:
    """Läuft install.sh von Hand (auch die Wiederherstellung eines ganzen Servers)? Es ist kein Dienst; deshalb vermerkt es seine Prozessnummer."""
    try:
        pid = int(INSTALLER.read_text(encoding='ascii').strip())
        return pid > 1 and b'install.sh' in Path(f'/proc/{pid}/cmdline').read_bytes()
    except (OSError, ValueError):
        return False


SICHERUNG = ('praxisherz-sicherung.service', 'praxisherz-sicherung-anwenden.service')


def sicherung_laeuft() -> bool:
    """Sicherung oder Wiederherstellung, auch von Hand gestartet: Sperre in sicherung.backup, sonst restic."""
    from . import aufraeumen
    return gehalten(Path(E('PRAXISHERZ_SICHERUNG_STATE', '/var/lib/praxisherz/sicherung')) / '.lauf') or aufraeumen._restic()


def hindernis(module_auch: bool = True) -> str:
    """Was ein Update von selbst nie stören darf: Sicherung, Wiederherstellung, Installer von Hand und (für die Basis) ein Update der Module. '' = frei."""
    from . import aufraeumen, module
    if aufraeumen._systemctl_aktiv(SICHERUNG) or sicherung_laeuft():
        return 'die Sicherung'
    if installer_laeuft():
        return 'die Installation von Praxisherz'
    return 'ein Update der Module' if module_auch and gehalten(module.STATE / '.sperre') else ''


def ankuendigen(sekunden: int, weiter=lambda: True, teil: str = 'basis') -> bool:
    """„Praxisherz wird gleich aktualisiert“ auf allen offenen Seiten zeigen und so lange warten. False = inzwischen gibt es etwas anderes zu tun."""
    if sekunden <= 0:
        return weiter()
    ende = time.time() + sekunden
    set_status(ankuendigung={'um': int(ende), 'teil': teil})
    while time.time() < ende:
        if REQUEST.exists() or not weiter():
            ankuendigung_beenden(teil)
            return False
        time.sleep(min(5, max(0.1, ende - time.time())))
    return True


def automatisch(mail=None) -> str:
    """Fälliges Sicherheitsupdate einspielen (praxisherz-update-anwenden.service ohne Anfrage). '' = nichts zu tun, sonst das Ergebnis von install()."""
    s = faellig()
    if not s:
        return ''
    version = s['version']
    grund = hindernis() or (busy_modules() and 'ein Modul')
    if grund:                               # nicht erst ankündigen: in einer Stunde erneut
        log(f'Sicherheitsupdate {version} wartet auf: {grund}. Nächster Versuch in einer Stunde.')
        return 'beschaeftigt'
    log(f'Sicherheitsupdate {version} wird von selbst eingespielt.')
    if not ankuendigen(ANKUENDIGUNG, lambda: faellig() is not None):
        return ''
    vorher = installed()
    with open(STATE / '.sperre', 'w') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except OSError:
            ankuendigung_beenden()
            return ''
        grund = hindernis()                 # seit der Ankündigung kann die nächtliche Sicherung begonnen haben
        if grund:
            log(f'Sicherheitsupdate {version} wartet auf: {grund}. Nächster Versuch in einer Stunde.')
            ankuendigung_beenden()
            return 'beschaeftigt'
        a = _fuer(s)
        # Vorher zählen: Bricht der Server mittendrin ab, wird höchstens VERSUCHE-mal neu begonnen, nie endlos.
        _automatik_merken(**{**a, 'versuche': a['versuche'] + 1, 'ergebnis': 'unterbrochen'})
        ergebnis = install(version, nur_signiert=True)
        ankuendigung_beenden()
    if ergebnis == 'beschaeftigt':
        _automatik_merken(versuche=a['versuche'], ergebnis=a['ergebnis'])
    else:
        _automatik_merken(ergebnis=ergebnis)
    _ergebnis_melden(version, vorher, ergebnis, mail)
    return ergebnis


def _ergebnis_melden(version: str, vorher: str, ergebnis: str, mail=None) -> None:
    from . import meldung
    a = _automatik()
    if ergebnis == 'ok':
        art, betreff, text = 'eingespielt', 'Sicherheitsupdate eingespielt', f'Praxisherz hat das Sicherheitsupdate {version} von selbst eingespielt (vorher {vorher}). ' \
            'Sie müssen nichts tun.'
    elif ergebnis == 'zurueck' or a.get('versuche', 0) >= VERSUCHE:
        art, betreff = 'gescheitert', 'Sicherheitsupdate nicht eingespielt'
        text = (f'Das Sicherheitsupdate {version} ließ sich nicht von selbst einspielen. {read_status().get("message", "")}\n\n'
                'Bitte unter Einrichtung → Updates ansehen und dort noch einmal einspielen.')
    else:
        return
    if (art == 'eingespielt' or art not in a.get('gemeldet', [])) and meldung.senden(betreff, text, mail):
        _automatik_merken(gemeldet=[*a.get('gemeldet', []), art])


def pruefen() -> dict:
    """Stündlich (praxisherz-update-pruefen): nachsehen, melden und ein fälliges Sicherheitsupdate anstoßen, zu jeder Uhrzeit."""
    s = check()
    sicherheit_melden()
    if faellig() and read_status().get('state') != 'running' and ANSTOSS:
        subprocess.run(ANSTOSS.split(), capture_output=True, timeout=60)
    return s


# ---- Laden und prüfen (Basis und Module) -------------------------------------------------------------------------
def fetch_release(part: str, version: str, current: str | None, work: Path, nur_signiert: bool = False) -> bool:
    """Release `part`-`version` aus der Quelle laden, Signatur (soweit vorhanden bzw. verlangt), Manifest und jede Datei
    prüfen und nach `work` auspacken. current: installierte Version (nur neuere erlaubt) oder None (Erstinstallation).
    nur_signiert: ohne Rücksicht auf die Einstellung nur mit gültiger Signatur (Updates von selbst). Liefert, ob das Release signiert war."""
    listing = source().releases()
    entry = next((r for r in candidates(listing, part, current or '0.0.0-0', channel()) if r['version'] == version), None)
    if not entry:
        raise Fehler(f'Version {version} ist im Kanal „{channel()}“ nicht verfügbar.')
    n = release.names(part, version)
    if n['archive'] not in entry['assets'] or n['manifest'] not in entry['assets']:
        raise Fehler('Release unvollständig (Archiv oder Manifest fehlt).')
    s = source()
    manifest_raw = s.fetch(entry['assets'][n['manifest']], 1024 * 1024)
    if n['signature'] in entry['assets']:
        # Vorhandene Signatur muss immer stimmen – auch wenn unsignierte Versionen zugelassen sind.
        release.verify_signature(manifest_raw, s.fetch(entry['assets'][n['signature']], 1024), release.trusted_keys(KEYS))
        signed = True
    elif nur_signiert:
        raise Fehler('Release ist nicht signiert und wird deshalb nicht von selbst eingespielt.')
    elif allow_unsigned(entry['prerelease']):
        signed = False
    else:
        raise Fehler('Release ist nicht signiert. Unsignierte Versionen nur nach ausdrücklicher Freigabe (Einrichtung → Updates → Signaturprüfung).')
    manifest = release.parse_manifest(manifest_raw, part)
    if manifest['version'] != version or (manifest['channel'] == 'beta' and channel() != 'beta'):
        raise Fehler('Manifest passt nicht zur angeforderten Version bzw. zum Kanal.')
    if not signed and manifest['channel'] != 'beta' and signature_mode() != 'aus':
        raise Fehler('Unsigniert sind nur Beta-Versionen erlaubt.')
    archive = s.fetch(entry['assets'][n['archive']], release.MAX_ARCHIVE)
    release.check_archive(archive, manifest)
    release.extract(archive, manifest, work, lambda name: _in_voriger(part, name))
    return signed


def _in_voriger(part: str, name: str) -> Path | None:
    """Wo eine Datei des Archivs in der installierten Fassung liegt (Basis: core/x → x, installer/x → installer/x; Modul: modules/<id>/x → x)."""
    if part == 'core':
        return teilen.stelle(teilen.ordner(CORE / 'current'), name.removeprefix('core/'))
    kopf = f'modules/{part}/'
    return teilen.stelle(teilen.ordner(CORE.parent / part / 'current'), name.removeprefix(kopf)) if name.startswith(kopf) else None


# ---- Aktualisieren -----------------------------------------------------------------------------------------------
def _run(cmd: str | list, timeout: int = 1800) -> subprocess.CompletedProcess:
    args = cmd.split() if isinstance(cmd, str) else cmd
    r = subprocess.run(args, capture_output=True, text=True, timeout=timeout)
    for line in (r.stdout + r.stderr).splitlines()[-40:]:
        log('  ' + line)
    return r


def busy_modules() -> list[str]:
    """Module, deren hooks.busy „beschäftigt“ (75) meldet."""
    try:
        data = manifest.registry_lesen(MODULES)
    except manifest.Unsicher:
        return []
    out = []
    for m in data.get('modules', []):
        hook = (m.get('hooks') or {}).get('busy')
        mid = m['module']['id']
        path = Path(f'/opt/praxisherz/{mid}/current') / hook if hook else None
        if path and path.is_file():
            r = subprocess.run([RUNUSER_BIN, '-u', f'ph-{mid}', '--', str(path)], capture_output=True, timeout=30)
            if r.returncode == 75:
                out.append(mid)
    return out


def _zu_neue_module(version: str) -> list[str]:
    """Installierte Module, die mit der aufbewahrten Basis `version` nicht mehr laufen (deren core/API kennt ihre Schnittstelle nicht)."""
    try:
        kennt = {z.strip() for z in (CORE / 'releases' / version / 'API').read_text(encoding='utf-8').splitlines()}
        module = manifest.registry_lesen(MODULES)['modules']
    except (OSError, manifest.Unsicher):
        return []
    return [str(m['module'].get('name') or m['module']['id']) for m in module if str(m['module'].get('core_api')) not in kennt]


def _ownership(root: Path) -> dict[str, list[int]]:
    """Besitzer (uid, gid) aller Dateien unter `root`, damit ein Rückschritt sie wieder so herstellt (copy2 behält den Besitzer nicht)."""
    out: dict[str, list[int]] = {}
    for p in [root, *root.rglob('*')]:
        st = p.lstat()
        out[str(p.relative_to(root))] = [st.st_uid, st.st_gid]
    return out


def _apply_ownership(root: Path, owners: dict, fallback: os.stat_result) -> None:
    """Besitzer wiederherstellen; Dateien ohne Eintrag bekommen den Besitzer des Zielordners."""
    # Über geöffnete Ordner (dir_fd), nie über zusammengesetzte Pfade: ein ausgetauschter Verweis führt sonst zu fremden Dateien.
    def setze(name: str, dfd: int, rel: str) -> None:
        uid, gid = owners.get(rel, [fallback.st_uid, fallback.st_gid])
        try:
            os.chown(name, uid, gid, dir_fd=dfd, follow_symlinks=False)
        except (PermissionError, FileNotFoundError):
            pass   # nicht als root gestartet (Tests) bzw. inzwischen entfernt

    for wurzel, ordner, namen, dfd in os.fwalk(root, topdown=False, follow_symlinks=False):
        for n in (*ordner, *namen):
            setze(n, dfd, os.path.relpath(os.path.join(wurzel, n), root))
        if Path(wurzel) == Path(root):
            setze('.', dfd, '.')


NICHT_SICHERN = ('anfragen', 'karten-protokoll', 'besuchsdruck')


def _nicht_sichern(folder: str, names: list[str]) -> list[str]:
    """Nicht in den Schnappschuss: wartende Anfragen, das Protokoll der Mitarbeiterkarten (nach 7 Tagen weg, core/php/AuditLog.php) sowie Sockets,
    Pipes und Gerätedateien (lassen sich nicht kopieren, der Schnappschuss bräche ab)."""
    skip = []
    for n in names:
        if n in NICHT_SICHERN:
            skip.append(n)
            continue
        try:
            mode = os.lstat(os.path.join(folder, n)).st_mode
        except OSError:
            continue
        if stat.S_ISSOCK(mode) or stat.S_ISFIFO(mode) or stat.S_ISCHR(mode) or stat.S_ISBLK(mode):
            skip.append(n)
    return skip


def snapshot(version: str) -> Path:
    target = STATE / 'schnappschuesse' / 'core' / f'{version}-{time.time_ns()}'
    target.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
    try:
        shutil.copytree(DATA, target / 'daten', symlinks=True, ignore=_nicht_sichern)
        shutil.copytree(SETTINGS, target / 'einstellungen', symlinks=True, ignore=_nicht_sichern)
        (target / 'besitz.json').write_text(json.dumps({'daten': _ownership(DATA), 'einstellungen': _ownership(SETTINGS)}), encoding='utf-8')
        os.chmod(target, 0o700)
    except BaseException:
        # Halber Schnappschuss (z. B. Datenträger voll): nie als Rückweg anbieten, Platz wieder freigeben.
        shutil.rmtree(target, ignore_errors=True)
        raise
    for old in alte_schnappschuesse():
        shutil.rmtree(old, ignore_errors=True)
    return target


def alte_schnappschuesse() -> list[Path]:
    """Was weg kann: Es bleiben die jüngsten und zu jeder hier aufbewahrten Version der jüngste – ohne ihn gäbe es keinen Weg zurück zu ihr."""
    ordner = STATE / 'schnappschuesse' / 'core'
    if not ordner.is_dir() or ordner.is_symlink():
        return []
    snaps = sorted((p for p in ordner.iterdir() if p.is_dir() and not p.is_symlink() and p.name.rsplit('-', 1)[-1].isdigit()), key=lambda p: int(p.name.rsplit('-', 1)[1]))
    bleibt = {*snaps[-KEEP_SNAPSHOTS:], *(latest_snapshot(v) for v in local_releases())}
    return [p for p in snaps if p not in bleibt]


def latest_snapshot(version: str) -> Path | None:
    """Neuester Schnappschuss, der beim Wechsel weg von `version` entstand (Name „<version>-<zeit>“)."""
    folder = STATE / 'schnappschuesse' / 'core'
    found = [p for p in folder.iterdir() if p.is_dir() and re.fullmatch(re.escape(version) + r'-\d+', p.name)] if folder.is_dir() else []
    return max(found, key=lambda p: int(p.name.rsplit('-', 1)[1]), default=None)


def restore(snap: Path) -> None:
    if not (snap / 'daten').is_dir():
        raise Fehler('Der Schnappschuss der Daten fehlt; die Daten bleiben unverändert.')
    try:
        owners = json.loads((snap / 'besitz.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        owners = {}   # Schnappschuss aus älterer Version: Besitzer des Zielordners verwenden
    for name, dest in (('daten', DATA), ('einstellungen', SETTINGS)):
        src = snap / name
        if not src.is_dir():
            continue
        fallback = dest.stat()
        for item in dest.iterdir():
            if item.name in NICHT_SICHERN:
                continue
            shutil.rmtree(item) if item.is_dir() and not item.is_symlink() else item.unlink()
        # Datenbanken zuletzt und in einem Schritt an ihren Platz: Minutendienste oder praxisherz-datenbanken dürfen nie eine halbe öffnen.
        for item in sorted(src.iterdir(), key=lambda p: (bool(dateien.SQLITE.search(p.name)), p.name)):
            # Verweise bleiben Verweise (nie ihr Ziel kopieren: sonst landeten fremde root-Dateien im Datenordner der Weboberfläche).
            if item.is_symlink():
                os.symlink(os.readlink(item), dest / item.name)
            elif item.is_dir():
                shutil.copytree(item, dest / item.name, symlinks=True)
            else:
                neu = dest / f'.{item.name}.zurueck'
                shutil.copy2(item, neu, follow_symlinks=False)
                os.replace(neu, dest / item.name)
        _apply_ownership(dest, (owners.get(name) if isinstance(owners, dict) else None) or {}, fallback)


def _halt_setzen() -> None:
    """Von Hand zur vorigen Version: Die Daten sind älter, der Recall weiß nichts von dem, was seitdem hinausging. Er wartet auf die Bestätigung (wie sicherung._halt_setzen)."""
    f = DATA / 'wiederhergestellt'
    f.unlink(missing_ok=True)
    fd = os.open(f, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
    with os.fdopen(fd, 'w', encoding='utf-8') as h:
        h.write(f'{int(time.time())}\n')
        if os.geteuid() == 0:
            st = DATA.stat()
            os.fchown(h.fileno(), st.st_uid, st.st_gid)


def healthy(version: str) -> bool:
    if (CORE / 'current' / 'VERSION').read_text(encoding='utf-8').strip() != version:
        return False
    deadline = time.time() + HEALTH_SECONDS
    while True:
        if HEALTH:
            r = subprocess.run(HEALTH.split(), capture_output=True, text=True, timeout=30)
            ok = r.returncode == 0 and f'"version":"{version}"' in r.stdout.replace(' ', '')
        else:
            host = json.loads((SETTINGS / 'core.json').read_text(encoding='utf-8'))['hostnames'][0]
            r = subprocess.run(['curl', '-fsS', '--noproxy', '*', '--max-time', '5', '--cacert', '/etc/praxisherz/ca/ca.crt', '--connect-to', f'{host}:443:127.0.0.1:443',
                                f'https://{host}/_health'], capture_output=True, text=True, timeout=30)
            ok = r.returncode == 0 and f'"version":"{version}"' in r.stdout.replace(' ', '')
        if ok:
            return True
        if time.time() > deadline:
            return False
        time.sleep(2)


def _switch_back(previous: str) -> None:
    """Vorherige Version wieder einsetzen: deren Installer, falls vorhanden (ab 0.4.0), sonst nur den Verweis."""
    old = CORE / 'releases' / previous
    if (old / 'installer' / 'install.sh').is_file():
        _run(['bash', str(old / 'installer' / 'install.sh'), '--aktualisieren'])
    else:
        tmp = CORE / '.current.zurueck'
        if tmp.is_symlink() or tmp.exists():
            tmp.unlink()
        os.symlink(f'releases/{previous}', tmp)
        os.replace(tmp, CORE / 'current')
        _run(START)


def rollback(previous: str, snap: str | None, reason: str) -> None:
    log(f'Rücksprung auf {previous}: {reason}')
    _run(STOP)
    if snap and Path(snap).is_dir():
        restore(Path(snap))
        log('Daten aus dem Schnappschuss wiederhergestellt.')
    _switch_back(previous)
    ok = healthy(previous)
    set_status(state='failed', step='', message=f'{reason} Vorherige Version {previous} wiederhergestellt' + ('.' if ok else ' – sie antwortet aber nicht, bitte prüfen.'))


def cleanup(current: str, previous: str) -> None:
    keep = set(local_releases()[-KEEP_RELEASES:]) | {current, previous}
    for v in local_releases():
        if v not in keep:
            shutil.rmtree(CORE / 'releases' / v, ignore_errors=True)
            log(f'Alte Version {v} entfernt.')


def pre_backup() -> None:
    """Vor dem Update eine restic-Sicherung, falls eingerichtet (ARCHITEKTUR.md, Updates Punkt 4). Ein Fehler hält das
    Update nicht auf – der lokale Daten-Schnappschuss danach ist der Rückweg –, steht aber im Protokoll."""
    cmd = E('PRAXISHERZ_UPDATE_SICHERUNG', '/opt/praxisherz/core/current/bin/praxisherz-sicherung')
    if not cmd or not Path(cmd).is_file() or not Path(E('PRAXISHERZ_SICHERUNG_ETC', '/etc/praxisherz/sicherung'), 'einstellungen.json').is_file():
        return
    try:
        letzte = json.loads(Path(E('PRAXISHERZ_SICHERUNG_STATE', '/var/lib/praxisherz/sicherung'), 'status.json').read_text(encoding='utf-8'))['letzte_sicherung']
        if letzte['ok'] is True and 0 <= time.time() - int(letzte['zeit']) < 6 * 3600:
            log('Sicherung vor dem Update: Die letzte ist höchstens 6 Stunden alt und genügt.')
            return
    except (OSError, ValueError, KeyError, TypeError):
        pass
    try:
        r = subprocess.run([cmd, 'jetzt'], capture_output=True, text=True, timeout=6 * 3600)
        log('Sicherung vor dem Update: ' + ('erfolgreich.' if r.returncode == 0 else 'fehlgeschlagen – ' + (r.stderr.strip() or r.stdout.strip())[-200:]))
    except (OSError, subprocess.SubprocessError) as e:
        log(f'Sicherung vor dem Update fehlgeschlagen: {e}')


class Beschaeftigt(Fehler):
    """Ein Modul ist gerade beschäftigt: später erneut, kein Fehlschlag."""


def install(version: str, rollback_to_local: bool = False, nur_signiert: bool = False) -> str:
    """Basis auf `version` bringen. rollback_to_local: auf eine hier aufbewahrte ältere Version zurück (von Hand).
    Ergebnis: ok | beschaeftigt | abgebrochen (nichts verändert) | zurueck (auf den vorherigen Stand zurückgesprungen)."""
    current = installed()
    work = STATE / 'arbeit' / f'core-{version}'
    shutil.rmtree(work, ignore_errors=True)
    set_status(state='running', step='laden', from_version=current, to_version=version, snapshot=None, message=f'Aktualisierung auf {version} läuft.')
    log(f'Aktualisierung {current} → {version} gestartet.')
    try:
        if rollback_to_local:
            if version not in local_releases() or not release.newer(current, version):
                raise Fehler('Diese Version ist hier nicht aufbewahrt oder nicht älter als die installierte.')
            src = CORE / 'releases' / version
            if not (src / 'installer' / 'install.sh').is_file():
                raise Fehler('Diese Version lässt sich nicht von Hand einsetzen (zu alt).')
            target_snap = latest_snapshot(version)
            if target_snap is None:
                raise Fehler(f'Für {version} gibt es keinen Daten-Schnappschuss; ein Rücksprung würde die Datenbank beschädigen.')
            neuer = _zu_neue_module(version)
            if neuer:
                raise Fehler(f'Zurück auf {version} geht nicht: Folgende Module brauchen die neuere Basis und liefen danach nicht mehr: {", ".join(neuer)}.')
        else:
            if not release.newer(version, current):
                raise Fehler(f'{version} ist nicht neuer als die installierte Version {current}.')
            signed = fetch_release('core', version, current, work, nur_signiert)
            src = work
            log('Signatur, Manifest und alle Dateien geprüft.' if signed else
                f'OHNE Signatur (vom Admin zugelassen: {"alle Versionen" if signature_mode() == "aus" else "Beta-Versionen"}); Manifest und alle Dateien geprüft.')
        busy = busy_modules()
        if busy:
            raise Beschaeftigt('Gerade beschäftigt: ' + ', '.join(busy) + '. Bitte später erneut versuchen.')
        # Vor dem ersten Schreiben: Platz für den Schnappschuss der Daten, dazu Luft für Programm und Pakete.
        zu_wenig = dateien.platz_fehlt(STATE, dateien.groesse(DATA) + dateien.groesse(SETTINGS), dateien.GB)
        if zu_wenig:
            raise Fehler(zu_wenig)
    except (Fehler, release.Fehler, OSError, ValueError, KeyError) as e:
        shutil.rmtree(work, ignore_errors=True)
        log(f'Abgebrochen: {e}')
        set_status(state='failed', step='', message=f'Nicht aktualisiert: {e}')
        return 'beschaeftigt' if isinstance(e, Beschaeftigt) else 'abgebrochen'

    set_status(step='sichern')
    pre_backup()
    snap: Path | None = None
    try:
        _run(STOP)
        snap = snapshot(current)
        set_status(step='installieren', snapshot=str(snap))
        log(f'Schnappschuss {snap.name} angelegt, starte Installer.')
        if rollback_to_local:
            restore(target_snap)
            _halt_setzen()
            log(f'Daten von {version} aus Schnappschuss {target_snap.name} eingesetzt (spätere Änderungen gehen verloren).')
        r = _run(['bash', str(src / 'installer' / 'install.sh'), '--aktualisieren'])
        if r.returncode != 0:
            rollback(current, str(snap), f'Installer von {version} fehlgeschlagen.')
            return 'zurueck'
        set_status(step='pruefen-nach-start')
        if not healthy(version):
            rollback(current, str(snap), f'Version {version} antwortet nach dem Start nicht.')
            return 'zurueck'
        cleanup(version, current)
        log(f'Aktualisierung auf {version} abgeschlossen.')
        set_status(state='done', step='', installed={'core': version}, sicherheit=None, local=local_releases(), message=f'Aktualisiert auf {version}.',
                   available={'core': [a for a in read_status().get('available', {}).get('core', []) if release.newer(a['version'], version)]})
        return 'ok'
    except (Fehler, release.Fehler, OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError) as e:
        # Nach dem Anhalten darf nichts die Basis stehen lassen (z. B. voller Datenträger beim Schnappschuss).
        _abbruch(current, snap, e)
        return 'abgebrochen' if snap is None else 'zurueck'
    finally:
        shutil.rmtree(work, ignore_errors=True)


def _grund(e: BaseException) -> str:
    if isinstance(e, OSError) and e.errno == errno.ENOSPC:
        return 'Der Datenträger ist voll.'
    return str(e) if isinstance(e, (Fehler, release.Fehler)) else f'Unerwarteter Fehler ({type(e).__name__}).'


def _versuch(f, *args, **kw) -> bool:
    """Aufruf, der den Abbruchweg nie selbst abbrechen darf (bei vollem Datenträger scheitern auch Protokoll und Status)."""
    try:
        f(*args, **kw)
        return True
    except (Fehler, release.Fehler, OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError):
        return False


def _starten() -> None:
    subprocess.run(START.split(), capture_output=True, text=True, timeout=1800)


def _abbruch(current: str, snap: Path | None, e: BaseException) -> None:
    """Abbruch nach dem Anhalten: Dienste in jedem Fall wieder starten und den Status auf „fehlgeschlagen“ setzen."""
    grund = _grund(e)
    _versuch(log, f'Abgebrochen: {grund} [{type(e).__name__}: {str(e)[:300]}]')
    if snap is None:
        # Vor dem fertigen Schnappschuss wurde nichts verändert: nur wieder starten.
        _versuch(_starten)
        # Lässt sich der Status nicht schreiben (Datenträger voll), räumt recover() beim nächsten Start auf.
        _versuch(set_status, state='failed', step='', snapshot=None, message=f'Nicht aktualisiert: {grund} Es wurde nichts verändert, Praxisherz läuft mit {current} weiter.')
        return
    if _versuch(rollback, current, str(snap), f'Aktualisierung abgebrochen: {grund}'):
        return
    _versuch(log, 'Rücksprung unvollständig.')
    _versuch(_starten)
    _versuch(set_status, state='failed', step='',
             message=f'Aktualisierung abgebrochen: {grund} Der Rücksprung auf {current} ist unvollständig – bitte unter Einrichtung → Updates das Protokoll prüfen.')


def recover() -> None:
    """Beim Start: War eine Aktualisierung mitten im Lauf (Absturz, Stromausfall), auf den vorherigen Stand zurück."""
    s = read_status()
    if s.get('state') != 'running':
        return
    previous, snap = s.get('from_version'), s.get('snapshot')
    if not previous or not release.VERSION.match(str(previous)):
        set_status(state='failed', message='Abgebrochene Aktualisierung ohne bekannten Ausgangsstand.')
        return
    if s.get('step') in ('laden', 'pruefen'):     # noch nichts verändert
        set_status(state='failed', step='', message='Aktualisierung wurde unterbrochen; es wurde nichts verändert.')
        return
    rollback(previous, snap, 'Aktualisierung wurde unterbrochen (Neustart).')


def unterbrochen_zuruecknehmen() -> None:
    """Dienst ohne Anfrage gestartet: Wurde er mitten im Einspielen beendet und neu gestartet (z. B. nach einem Sicherheitsupdate von Ubuntu),
    gleich auf den vorherigen Stand zurück statt erst beim nächsten Neustart des Servers. Läuft noch ein Vorgang, hält er die Sperre."""
    if read_status().get('state') != 'running':
        return
    with open(STATE / '.sperre', 'w') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except OSError:
            return
        recover()


def von_hand_abgeschlossen() -> bool:
    """Nach einer gelungenen Installation von Hand (install.sh): Hing davor ein Update auf „läuft“, ist es damit erledigt. Sonst nähme der nächste
    Neustart die neue Basis samt aller Daten seither zurück, und Module und Webinterface warteten weiter. Hält ein echter Vorgang die Sperre: nichts tun."""
    if read_status().get('state') != 'running':
        return False
    with open(STATE / '.sperre', 'a') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except OSError:
            return False
        version = (CORE / 'current' / 'VERSION').read_text(encoding='utf-8').strip()
        set_status(state='done', step='', to_version=version, snapshot=None, message=f'Version {version} von Hand installiert; das unterbrochene Update ist damit erledigt.')
        log(f'Unterbrochenes Update durch die Installation von {version} von Hand erledigt.')
    return True


# ---- Anfragen des Webinterfaces ----------------------------------------------------------------------------------
def handle() -> None:
    uid = app_uid()
    try:
        fd = os.open(REQUEST, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    except OSError:
        unterbrochen_zuruecknehmen()
        automatisch()
        return
    try:
        info = os.fstat(fd)
        raw = os.read(fd, 4097) if stat.S_ISREG(info.st_mode) and info.st_size <= 4096 and (uid < 0 or info.st_uid == uid) else None
    finally:
        os.close(fd)
        try:
            os.unlink(REQUEST)
        except OSError:
            pass
    try:
        req = json.loads(raw) if raw else None
    except ValueError:
        req = None
    if not isinstance(req, dict):
        set_status(state='failed', message='Anfrage ungültig.')
        return
    STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    with open(STATE / '.sperre', 'w') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)   # nie zwei Aktualisierungen gleichzeitig
        except OSError:
            set_status(message='Es läuft bereits ein Vorgang des Updaters.')
            return
        _dispatch(req)


def _dispatch(req: dict) -> None:
    action = req.get('action')
    if action == 'pruefen':
        check()
    elif action == 'kanal' and req.get('kanal') in release.CHANNELS and isinstance(req.get('unsigniert', False), bool) and req.get('signatur', 'aus') in SIGNATUR:
        mode = req.get('signatur') if 'signatur' in req else ('beta' if req.get('unsigniert') is True else signature_mode())
        if mode == 'beta' and req['kanal'] != 'beta':
            mode = 'pflicht'
        _write_json(STATE / 'einstellungen.json', {'kanal': req['kanal'], 'signatur': mode, 'sicherheit_auto': sicherheit_auto()})
        log(f'Kanal {req["kanal"]}, Signaturprüfung ' + {'pflicht': 'Pflicht', 'beta': 'für Beta-Versionen abgeschaltet', 'aus': 'ABGESCHALTET'}[mode])
        check()
    elif action == 'sicherheit' and isinstance(req.get('an'), bool):
        _write_json(STATE / 'einstellungen.json', {**_settings(), 'sicherheit_auto': req['an']})
        log('Sicherheitsupdates von selbst einspielen: ' + ('an.' if req['an'] else 'AUS.'))
        set_status(message='Sicherheitsupdates werden ' + ('von selbst eingespielt.' if req['an'] else 'nur noch gemeldet.'))
    elif action in ('installieren', 'zurueck') and isinstance(req.get('version'), str) and release.VERSION.match(req['version']):
        vorher = installed()
        if install(req['version'], rollback_to_local=action == 'zurueck') == 'ok' and action == 'zurueck':
            # Wer von Hand zurückgeht, hat einen Grund: Diese Version kommt nicht von selbst wieder, sie wird nur noch gemeldet.
            von = _automatik().get('zurueck_von')
            if not isinstance(von, str) or not release.VERSION.match(von) or release.newer(vorher, von):
                _automatik_merken(zurueck_von=vorher, gemeldet=[])
    else:
        set_status(state='failed', message='Anfrage ungültig.')
