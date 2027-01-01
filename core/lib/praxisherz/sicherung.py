"""Datensicherung mit restic (root-Dienst, Aufruf über core/bin/praxisherz-sicherung). Konzept: docs/ARCHITEKTUR.md, „Backup“.

- Verschlüsselt auf dem Server (AES-256, Schlüssel aus einem zufälligen Passwort, nur root lesbar). Das Passwort steht
  außerdem auf dem Schlüsselblatt; nie auf dem NAS, nach der Einrichtung nie mehr im Webinterface.
- Ziele: SFTP (empfohlen, eigener SSH-Schlüssel, fester Serverschlüssel), restic-REST-Server (Nur-Anfügen möglich),
  SMB nur über ein Kernel-Mount für die Dauer der Sicherung (SMB 3.1.1, verschlüsselt), lokaler Ordner (z. B. USB-Platte).
- Gesichert werden ein stimmiger Stand der Datenbanken (SQLite per „VACUUM INTO“, möglichst im Arbeitsspeicher; Module über backup.snapshot), die
  Datenordner und /etc/praxisherz; keine Programme, nicht das Sicherungspasswort selbst. Dazu ein kleiner „Systemstand“
  (stand/system): Liste der Module mit Versionen, Update-Kanal, echte Drucker – daraus stellt die Komplett-Wiederherstellung
  wieder her, was sich sicher herstellen lässt, und meldet den Rest (nacharbeit()).
- Zusätzlich (freiwillig) eine zweite, unabhängige Sicherung in einen Onlinespeicher (S3-Schnittstelle, Rechenzentrum in
  Deutschland): eigenes Repository mit eigenem Passwort; der Anbieter sieht nur verschlüsselte Daten. Fällt das erste Ziel
  aus, läuft die Online-Sicherung trotzdem.
- Täglich sichern; sonntags aufräumen (forget --prune) und prüfen (check); am ersten Sonntag im Monat zusätzlich einen
  Teil der Daten lesen und die Datenbanken probeweise wiederherstellen (PRAGMA integrity_check).
Übernommen aus kienzlezeit (kienzlezeit-backup-und-restore.sh): geprüfte Wiederherstellung, zeitgesteuerter Ablauf.
"""
from __future__ import annotations

import contextlib
import errno
import fcntl
import grp
import json
import os
import pwd
import re
import secrets
import shutil
import signal
import sqlite3
import stat
import subprocess
import sys
import tempfile
import time
from pathlib import Path

from . import manifest
from . import ablage
from . import dateien
from . import stiftschluessel
from . import t2med_geheim

# runuser liegt in /usr/sbin; der Dienst hat nicht immer sbin im PATH: absoluten Pfad bestimmen.
RUNUSER_BIN = next((c for c in ('/usr/sbin/runuser', '/usr/bin/runuser', '/sbin/runuser') if os.path.exists(c)), 'runuser')

E = os.environ.get
RESTIC = E('PRAXISHERZ_RESTIC', '/usr/bin/restic')
MEMINFO = Path(E('PRAXISHERZ_MEMINFO', '/proc/meminfo'))
MOUNT = E('PRAXISHERZ_MOUNT', '/usr/bin/mount')
UMOUNT = E('PRAXISHERZ_UMOUNT', '/usr/bin/umount')
ETC = Path(E('PRAXISHERZ_SICHERUNG_ETC', '/etc/praxisherz/sicherung'))
STATE = Path(E('PRAXISHERZ_SICHERUNG_STATE', '/var/lib/praxisherz/sicherung'))
# Wartungszugang der fertigen VM (vm/erststart/konto.py): steht mit auf dem Schlüsselblatt (Wunsch des Nutzers 17.12.2026).
WARTUNG = Path(E('PRAXISHERZ_WARTUNG', '/etc/praxisherz/wartungszugang.json'))
WARTUNG_HINWEIS = Path(E('PRAXISHERZ_WARTUNG_HINWEIS', '/etc/issue.d/praxisherz-passwort.issue'))
CACHE = Path(E('PRAXISHERZ_SICHERUNG_CACHE', '/var/cache/praxisherz-sicherung'))
REQUEST = Path(E('PRAXISHERZ_SICHERUNG_REQUEST', '/var/lib/praxisherz/core/anfragen/sicherung.json'))
PRAXISHERZ_ETC = Path(E('PRAXISHERZ_SICHERUNG_PRAXISHERZ_ETC', '/etc/praxisherz'))
DATA = Path(E('PRAXISHERZ_SICHERUNG_DATA', '/var/lib/praxisherz'))
HALT_TEILE = ('core', 'kalender')             # hier geht etwas von selbst an Patienten hinaus: nach dem Zurückholen angehalten (_halt_setzen)
HALT_DATEI = 'wiederhergestellt'
FRISTEN_RUHEN = 'fristen-ruhen'                # im Ordner core: Löschfristen ruhen nach dem Zurückholen, bis ein Admin bestätigt (verbindungen.fristen_fuer_module, Fristen.php)
VERTEILEN = E('PRAXISHERZ_SICHERUNG_VERTEILEN', '/opt/praxisherz/core/current/bin/praxisherz-verbindungen')
MODULES = Path(E('PRAXISHERZ_SICHERUNG_MODULES', '/var/lib/praxisherz/core/modules.json'))
TARGETS = Path(E('PRAXISHERZ_SICHERUNG_ZIELE', '/etc/praxisherz/verbindungen/konfiguration.json'))
MNT = Path(E('PRAXISHERZ_SICHERUNG_MNT', '/run/praxisherz/sicherung'))
# Netzwerkordner, die mit in die Sicherung sollen (Sicherung → Umfang): nur für die Dauer der Sicherung nur lesend eingehängt.
QUELLEN = Path(E('PRAXISHERZ_SICHERUNG_QUELLEN', '/run/praxisherz/sicherung-quellen'))
SSHFS = E('PRAXISHERZ_SSHFS', '/usr/bin/sshfs')
APT = E('PRAXISHERZ_APT', '/usr/bin/apt-get')
TIMER_DROPIN = Path(E('PRAXISHERZ_SICHERUNG_TIMER', '/etc/systemd/system/praxisherz-sicherung.timer.d/zeitplan.conf'))
SYSTEMCTL = E('PRAXISHERZ_SYSTEMCTL', '/usr/bin/systemctl')
CA_CERT = Path(E('PRAXISHERZ_SICHERUNG_CA', '/etc/praxisherz/ca/ca.crt'))
QRENCODE = E('PRAXISHERZ_QRENCODE', '/usr/bin/qrencode')
FREQ = {'taeglich': 36, 'woechentlich': 8 * 24 + 12, 'monatlich': 32 * 24}      # Stunden bis zur Warnung „zu alt“
DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']
TRESOR = E('PRAXISHERZ_TRESOR', str(Path(__file__).resolve().parents[2] / 'bin' / 'praxisherz-tresor'))
EXPORT_HOURS = 24
IDENTITY = Path(E('PRAXISHERZ_ABLAGE_SCHLUESSEL', '/var/lib/praxisherz/ablage/.ssh/id_ed25519'))
HOST = 'praxisherz-suite'
BEENDEN = 120                 # Sekunden, die restic nach einem Zeitablauf zum Aufräumen seiner Sperre bekommt
KEEP_DEFAULT = {'daily': 7, 'weekly': 4, 'monthly': 12, 'yearly': 3}
STALE_HOURS = 36
REST = re.compile(r'^https://[A-Za-z0-9.-]{1,253}(?::\d{1,5})?(?:/[A-Za-z0-9._~-]+)*/?$')


# Onlinespeicher mit S3-Schnittstelle und Rechenzentrum in Deutschland: Endpunkt → (Ort, Region). Gleiche Liste in core/php/Backup.php (Test).
# Synology C2: laut Anbieter steht das europäische Rechenzentrum in Frankfurt; welcher der beiden Endpunkte gilt, zeigt die C2-Konsole.
ANBIETER = {
    'hetzner': {'name': 'Hetzner Object Storage', 'orte': {'fsn1.your-objectstorage.com': ('Falkenstein', 'fsn1'), 'nbg1.your-objectstorage.com': ('Nürnberg', 'nbg1')}},
    'ionos': {'name': 'IONOS Object Storage', 'orte': {'s3.eu-central-3.ionoscloud.com': ('Berlin', 'eu-central-3'),
                                                     's3.eu-central-4.ionoscloud.com': ('Frankfurt', 'eu-central-4'),
                                                     's3.eu-central-1.ionoscloud.com': ('Frankfurt, ältere Buckets', 'de')}},
    'synology': {'name': 'Synology C2 Object Storage', 'orte': {'eu-001.s3.synologyc2.net': ('Europa 1', 'eu-001'), 'eu-002.s3.synologyc2.net': ('Europa 2', 'eu-002')}},
    'andere': {'name': 'Anderer Anbieter (S3)', 'orte': {}},
}
S3_HOST = re.compile(r'^(?=.{4,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+(?::\d{2,5})?$')
S3_BUCKET = re.compile(r'^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]$')
ONLINE_STALE = 'Die letzte Sicherung in den Onlinespeicher ist fehlgeschlagen oder fehlt.'
T2MED_KOPIE = {'passwort': 't2med.kse', 'passwort-online': 't2med-online.kse'}   # im Systemstand: Geheimnisse des T2med-Zugangs, je Sicherung mit ihrem Passwort
SYSTEM = 'system'            # Unterordner des Stands: Systemstand (Module, Update-Kanal, Drucker), siehe _system_stand
MODUL_ID = re.compile(r'^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$')


class Fehler(Exception):
    pass


TAG = 'praxisherz'
FILTER = ('--host', HOST, '--tag', TAG)


# Unterschriebene Auskünfte (Praxis → Verzeichnis): PDFs neben der Datenbank des Verzeichnisses, nur für ph-core lesbar.
AUSKUNFT = 'auskunft'


def _includes(pfade: list[str]) -> list[str]:
    return [a for q in pfade for a in ('--include', q)]


def app_uid() -> int:
    if 'PRAXISHERZ_SICHERUNG_UID' in os.environ:
        return int(os.environ['PRAXISHERZ_SICHERUNG_UID'])
    import pwd
    return pwd.getpwnam('ph-core').pw_uid


def _write(path: Path, data, mode: int, group: str | None = None, user: str = 'root') -> None:
    path.parent.mkdir(mode=0o755, parents=True, exist_ok=True)
    text = data if isinstance(data, str) else json.dumps(data, ensure_ascii=False, indent=1)
    besitz = None
    if group and E('PRAXISHERZ_SICHERUNG_CHOWN', '1') == '1':
        besitz = (pwd.getpwnam(user).pw_uid, grp.getgrnam(group).gr_gid)
    dateien.schreiben(path.parent, path.name, text.encode('utf-8'), mode, besitz)


def settings() -> dict:
    try:
        s = json.loads((ETC / 'einstellungen.json').read_text(encoding='utf-8'))
    except FileNotFoundError:
        return {}
    return s if isinstance(s, dict) else {}


def read_status() -> dict:
    try:
        return json.loads((STATE / 'status.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return {}


def set_status(**changes) -> dict:
    s = read_status()
    s.update(changes)
    s['zeit'] = int(time.time())
    s['warnungen'] = warnings(s)
    s['zeitplan'], s['mail_an'] = schedule(), settings().get('mail_an') or []   # für die Anzeige (Einstellungen sind nur root lesbar)
    s['netzordner'] = netzordner()
    s['umfang'] = {mid: {k: v for k, v in w.items() if isinstance(v, bool)} for mid, w in (settings().get('umfang') or {}).items() if isinstance(w, dict)}
    s['aufbewahren'] = {**KEEP_DEFAULT, **{k: v for k, v in (settings().get('aufbewahren') or {}).items() if k in KEEP_DEFAULT and isinstance(v, int) and 0 <= v <= 1000}}
    s['online'] = online_public()                                               # ohne Zugangsdaten
    s['reste'] = _reste()
    s['ziel_lokal'] = _ziel_lokal()
    _write(STATE / 'status.json', s, 0o644)
    return s


def _ziel_lokal() -> bool | None:
    """Liegt die Sicherung auf demselben Datenträger wie die Daten (Platzbedarf unter Übersichten)? None = nicht bekannt, z. B. Ordner gerade nicht da."""
    ziel = settings().get('ziel')
    if not isinstance(ziel, dict):
        return None
    if ziel.get('art') != 'lokal':
        return False
    try:
        return os.stat(str(ziel.get('pfad'))).st_dev == os.stat(DATA).st_dev
    except OSError:
        return None


def warnings(s: dict) -> list[str]:
    out = []
    if not settings().get('ziel'):
        return ['Die Datensicherung ist noch nicht eingerichtet.']
    last = s.get('letzte_sicherung') or {}
    hours = FREQ[schedule()['haeufigkeit']]
    if not last.get('ok') or last.get('zeit', 0) < time.time() - hours * 3600:
        out.append(f'Die letzte erfolgreiche Sicherung ist älter als {hours} Stunden.' if last.get('ok') else 'Die letzte Sicherung ist fehlgeschlagen oder fehlt.')
    for key, label in (('letzte_pruefung', 'Prüfung'), ('letzte_probe', 'Probe-Wiederherstellung')):
        if s.get(key) and not s[key].get('ok'):
            out.append(f'Die letzte {label} der Sicherung ist fehlgeschlagen.')
    if settings().get('online'):
        o = s.get('online_sicherung') or {}
        if not o.get('ok') or o.get('zeit', 0) < time.time() - hours * 3600:
            out.append(f'Die letzte erfolgreiche Sicherung in den Onlinespeicher ist älter als {hours} Stunden.' if o.get('ok') else ONLINE_STALE)
        if s.get('online_pruefung') and not s['online_pruefung'].get('ok'):
            out.append('Die letzte Prüfung der Sicherung im Onlinespeicher ist fehlgeschlagen.')
    if not settings().get('nas_schnappschuesse'):
        out.append('Schreibgeschützte Schnappschüsse am NAS sind nicht als eingerichtet bestätigt (Schutz vor Erpressungstrojanern).')
    if (STATE / 'blatt.html').exists():
        out.append('Das Schlüsselblatt wurde noch nicht als gedruckt bestätigt.')
    # Nach einer Komplett-Wiederherstellung: Module, die noch fehlen (30 Tage lang; verschwindet, sobald das Modul installiert ist).
    f = s.get('module_fehlen') or {}
    if isinstance(f, dict) and f.get('module') and f.get('zeit', 0) > time.time() - 30 * 86400:
        try:
            da = {m['module']['id'] for m in manifest.registry_lesen(MODULES)['modules']}
        except (manifest.Unsicher, KeyError, TypeError):
            da = set()
        namen = [str(m.get('name') or m.get('id')) for m in f['module'] if isinstance(m, dict) and m.get('id') not in da]
        if namen:
            out.append('Nach der Wiederherstellung fehlen noch Module: ' + ', '.join(namen[:20]) + '. Bitte unter Einrichtung → Module installieren.')
    return out


# ---- Ziel und restic ---------------------------------------------------------------------------------------------
def _ablage_target(tid: str, direct: dict | None = None) -> dict:
    if direct is not None:                       # nur bei der Wiederherstellung nach Totalausfall (Installer)
        return ablage.check_target(direct)
    try:
        cfg = json.loads(TARGETS.read_text(encoding='utf-8'))
    except FileNotFoundError:
        cfg = {}
    t = next((x for x in cfg.get('ablage', []) if x.get('id') == tid), None)
    if not t:
        raise Fehler('Das gewählte Ziel gibt es unter Verbindungen nicht mehr.')
    return ablage.check_target(t)


def check_target(ziel: dict) -> dict:
    """Ziel der Sicherung: {"art": "ziel", "id": …, "ordner": …} | {"art": "rest", "url": …, "benutzer", "passwort"} | {"art": "lokal", "pfad": …}."""
    if not isinstance(ziel, dict):
        raise Fehler('Ziel ungültig.')
    art = ziel.get('art')
    if art == 'ziel':
        _ablage_target(str(ziel.get('id')))
        return {'art': 'ziel', 'id': str(ziel['id']), 'ordner': ablage.remote_dir(str(ziel.get('ordner') or 'praxisherz-sicherung'))}
    if art == 'rest':
        url = str(ziel.get('url', ''))
        if not REST.match(url):
            raise Fehler('REST-Server: nur https-Adressen, z. B. https://nas.example.org:8000/praxisherz')
        user, pw = str(ziel.get('benutzer', '')), str(ziel.get('passwort', ''))
        if (user and not ablage.USER.match(user)) or re.search(r'[\x00-\x1f]', pw) or len(pw) > 200:
            raise Fehler('Zugangsdaten des REST-Servers ungültig.')
        return {'art': 'rest', 'url': url.rstrip('/'), 'benutzer': user, 'passwort': pw}
    if art == 'lokal':
        p = str(ziel.get('pfad', ''))
        if not re.fullmatch(r'/(?:[A-Za-z0-9_.-]+/)*[A-Za-z0-9_.-]+', p) or '..' in p.split('/') or p.startswith(('/etc', '/var/lib/praxisherz', '/opt', '/proc', '/sys')):
            raise Fehler('Ordner ungültig (absoluter Pfad, z. B. /media/sicherung).')
        return {'art': 'lokal', 'pfad': p}
    if art == 's3':
        return check_online(ziel)
    raise Fehler('Art des Ziels: Netzwerkspeicher, REST-Server oder lokaler Ordner.')


def check_online(o: dict) -> dict:
    """Onlinespeicher: {"anbieter", "endpunkt", "bucket", "ordner", "kennung", "geheim"} → geprüft, mit "art": "s3" und "region"."""
    if not isinstance(o, dict):
        raise Fehler('Onlinespeicher: Angaben ungültig.')
    if o.get('art') == 'ziel':
        # Speicher mit SFTP-Zugang aus „Verbindungen“ (z. B. Hetzner Storage Box, Port 23): eigener Ordner, eigenes Passwort.
        t = _ablage_target(str(o.get('id')))
        if t['art'] != 'sftp':
            raise Fehler('Onlinespeicher: Als zweites Ziel geht nur ein Speicher mit SFTP-Zugang.')
        ordner = ablage.remote_dir(str(o.get('ordner') or 'praxisherz-sicherung'))
        erstes = settings().get('ziel') or {}
        if erstes.get('art') == 'ziel' and erstes.get('id') == t['id']:
            raise Fehler('Onlinespeicher: Dieser Speicher ist schon das erste Ziel der Sicherung. Bitte einen anderen Speicher wählen.')
        return {'art': 'ziel', 'zweit': True, 'id': t['id'], 'ordner': ordner}
    a = str(o.get('anbieter', ''))
    if a not in ANBIETER:
        raise Fehler('Onlinespeicher: bitte einen Anbieter wählen.')
    host = str(o.get('endpunkt', '')).strip().lower().removeprefix('https://').rstrip('/')
    orte = ANBIETER[a]['orte']
    if orte and host not in orte:
        raise Fehler('Onlinespeicher: Dieser Standort gehört nicht zum gewählten Anbieter.')
    if not S3_HOST.match(host):
        raise Fehler('Onlinespeicher: Adresse des Anbieters ungültig (z. B. s3.example.org, ohne https://).')
    bucket, ordner = str(o.get('bucket', '')).strip(), str(o.get('ordner') or 'praxisherz').strip().strip('/')
    if not S3_BUCKET.match(bucket) or '..' in bucket:
        raise Fehler('Onlinespeicher: Name des Buckets ungültig (3–63 Zeichen: kleine Buchstaben, Ziffern, Punkt, Bindestrich).')
    if not re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9._-]{0,59}', ordner) or '..' in ordner:
        raise Fehler('Onlinespeicher: Ordner ungültig (Buchstaben, Ziffern, Punkt, Bindestrich; höchstens 60 Zeichen).')
    kennung, geheim = str(o.get('kennung', '')).strip(), str(o.get('geheim', '')).strip()
    if not re.fullmatch(r'[A-Za-z0-9_+=/.-]{3,128}', kennung):
        raise Fehler('Onlinespeicher: Zugangsschlüssel (Access Key) ungültig.')
    if not re.fullmatch(r'[\x21-\x7e]{8,200}', geheim):
        raise Fehler('Onlinespeicher: geheimer Schlüssel (Secret Key) ungültig.')
    region = orte[host][1] if orte else str(o.get('region', '')).strip()
    if not re.fullmatch(r'[a-z0-9-]{0,40}', region):
        raise Fehler('Onlinespeicher: Region ungültig.')
    return {'art': 's3', 'anbieter': a, 'endpunkt': host, 'region': region, 'bucket': bucket, 'ordner': ordner, 'kennung': kennung, 'geheim': geheim}


def online_public() -> dict | None:
    """Angaben zum Onlinespeicher für die Anzeige – ohne Zugangsdaten."""
    o = settings().get('online')
    if isinstance(o, dict) and o.get('art') == 'ziel':
        try:
            t = _ablage_target(str(o.get('id')))
        except (Fehler, ablage.Fehler):
            t = {'name': str(o.get('id')), 'host': '', 'port': 22}
        adresse = t['host'] + (f':{t["port"]}' if t.get('port', 22) != 22 and t['host'] else '')
        return {'anbieter': 'sftp', 'name': 'SFTP-Speicher „' + t['name'] + '“', 'ort': '', 'endpunkt': adresse,
                'bucket': '', 'ordner': o.get('ordner', ''), 'seit': int(o.get('seit', 0))}
    if not isinstance(o, dict) or o.get('anbieter') not in ANBIETER:
        return None
    ort = ANBIETER[o['anbieter']]['orte'].get(o.get('endpunkt', ''), ('', ''))[0]
    return {'anbieter': o['anbieter'], 'name': ANBIETER[o['anbieter']]['name'], 'ort': ort, 'endpunkt': o.get('endpunkt', ''), 'bucket': o.get('bucket', ''),
            'ordner': o.get('ordner', ''), 'seit': int(o.get('seit', 0))}


class Repo:
    """restic-Aufrufe für ein Ziel; bei SMB wird die Freigabe nur für die Dauer des Vorgangs eingehängt."""

    def __init__(self, ziel: dict):
        self.ziel = ziel
        self.work = Path(tempfile.mkdtemp(prefix='praxisherz-sicherung-'))
        os.chmod(self.work, 0o700)
        self.mounted = False

    def __enter__(self):
        z = self.ziel
        env = {'PATH': '/usr/bin:/bin:/usr/sbin:/sbin', 'HOME': str(self.work), 'RESTIC_PASSWORD_FILE': str(ETC / 'passwort'), 'RESTIC_CACHE_DIR': str(CACHE)}
        self.extra = []
        if z['art'] == 'lokal':
            env['RESTIC_REPOSITORY'] = z['pfad']
        elif z['art'] == 's3':
            # Eigenes Repository mit eigenem Passwort; der Anbieter bekommt nur verschlüsselte Daten.
            env['RESTIC_REPOSITORY'] = f's3:https://{z["endpunkt"]}/{z["bucket"]}/{z["ordner"]}'
            env['RESTIC_PASSWORD_FILE'] = str(ETC / 'passwort-online')
            env['AWS_ACCESS_KEY_ID'], env['AWS_SECRET_ACCESS_KEY'] = z['kennung'], z['geheim']
            if z.get('region'):
                env['AWS_DEFAULT_REGION'] = z['region']
        elif z['art'] == 'rest':
            env['RESTIC_REPOSITORY'] = 'rest:' + z['url']
            if z['benutzer']:
                env['RESTIC_REST_USERNAME'], env['RESTIC_REST_PASSWORD'] = z['benutzer'], z['passwort']
        else:
            t = _ablage_target(z.get('id', ''), z.get('direkt'))
            base = '/'.join(p for p in (t['ordner'], z['ordner']) if p)
            if t['art'] == 'sftp':
                if not t.get('hostkey'):
                    raise Fehler('Schlüssel des SFTP-Servers noch nicht bestätigt (Einrichtung → Verbindungen → Netzwerkspeicher).')
                known = self.work / 'known_hosts'
                known.write_text(t['hostkey'].replace(t['hostkey'].split(' ', 1)[0], t['host'] if t['port'] == 22 else f'[{t["host"]}]:{t["port"]}', 1) + '\n')
                ssh = (f'ssh -F /dev/null -i {IDENTITY} -p {t["port"]} -o BatchMode=yes -o IdentitiesOnly=yes -o StrictHostKeyChecking=yes '
                       f'-o GlobalKnownHostsFile=/dev/null -o UserKnownHostsFile={known} {t["benutzer"]}@{t["host"]} -s sftp')
                self.extra = ['-o', f'sftp.command={ssh}']
                env['RESTIC_REPOSITORY'] = f'sftp:{t["benutzer"]}@{t["host"]}:{base}'
            else:
                MNT.mkdir(mode=0o700, parents=True, exist_ok=True)
                cred = self.work / 'cifs'
                fd = os.open(cred, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)
                with os.fdopen(fd, 'w') as f:
                    f.write(f'username={t.get("benutzer", "")}\npassword={t.get("passwort", "")}\n' + (f'domain={t["domaene"]}\n' if t.get('domaene') else ''))
                opts = f'credentials={cred},vers=3.1.1,seal,sec=ntlmssp,nosuid,nodev,noexec,uid=0,gid=0,file_mode=0600,dir_mode=0700'
                if t.get('gast'):
                    opts = 'guest,vers=3.1.1,nosuid,nodev,noexec,uid=0,gid=0,file_mode=0600,dir_mode=0700'
                r = subprocess.run([MOUNT, '-t', 'cifs', f'//{t["host"]}/{t["freigabe"]}', str(MNT), '-o', opts], capture_output=True, text=True, timeout=60)
                if r.returncode != 0:
                    raise Fehler('Freigabe konnte nicht eingehängt werden: ' + (r.stderr.strip() or r.stdout.strip())[:150])
                self.mounted = True
                env['RESTIC_REPOSITORY'] = str(MNT / base) if base else str(MNT)
        if z.get('zweit'):
            env['RESTIC_PASSWORD_FILE'] = str(ETC / 'passwort-online')
        self.env = env
        return self

    def __exit__(self, *exc):
        if self.mounted:
            subprocess.run([UMOUNT, str(MNT)], capture_output=True, timeout=60)
        shutil.rmtree(self.work, ignore_errors=True)
        return False

    def run(self, *args: str, timeout: int = 6 * 3600) -> subprocess.CompletedProcess:
        """restic ausführen. Bei Zeitablauf zuerst freundlich beenden (SIGINT): restic nimmt dann seine Sperre am Ziel selbst zurück."""
        cmd = [RESTIC, *self.extra, *args]
        p = subprocess.Popen(cmd, env=self.env, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
        try:
            aus, err = p.communicate(timeout=timeout)
        except subprocess.TimeoutExpired:
            p.send_signal(signal.SIGINT)
            try:
                p.communicate(timeout=BEENDEN)
            except subprocess.TimeoutExpired:
                p.kill()
                p.communicate()
            raise Fehler(f'restic {args[0]}: Zeitüberschreitung nach {max(1, round(timeout / 60))} Minuten.') from None
        except BaseException:
            p.kill()
            p.communicate()
            raise
        return subprocess.CompletedProcess(cmd, p.returncode, aus, err)

    def entsperren(self) -> None:
        """Veraltete Sperren am Ziel entfernen (von einem abgebrochenen Lauf). Laufende Vorgänge anderer behalten ihre Sperre; Fehler sind hier egal."""
        try:
            self.run('unlock', timeout=600)
        except (Fehler, OSError):
            pass

    def ok(self, *args: str, timeout: int = 6 * 3600) -> str:
        r = self.run(*args, timeout=timeout)
        if r.returncode != 0:
            raise Fehler('restic ' + args[0] + ': ' + _restic_grund(r.stderr or r.stdout, r.returncode))
        return r.stdout


# Häufige Fehler von restic in Worten, die man in der Praxis versteht (Rest der Meldung bleibt dahinter stehen).
RESTIC_GRUENDE = (
    (('repository does not exist', 'Is there a repository at the following location', 'unable to open config file'),
     'Am Ziel liegt keine Sicherung (Ordner leer, umbenannt, verschoben oder anderer Basisordner). Ordner prüfen (Einrichtung → Verbindungen → Netzwerkspeicher).'),
    (('already locked',), 'Die Sicherung ist gesperrt: Ein anderer Vorgang läuft noch oder eine alte Sperre liegt dort. Später erneut versuchen.'),
    (('wrong password', 'no key found'), 'Das Passwort passt nicht zu dieser Sicherung.'),
    (('permission denied',), 'Keine Berechtigung am Ziel (Rechte des Benutzers auf dem Speicher prüfen).'),
    (('connection refused', 'no route to host', 'i/o timeout', 'connection timed out', 'Connection closed', 'unable to start the sftp session'),
     'Das Ziel ist nicht erreichbar (Gerät aus, Netz oder Dienst am Speicher).'),
)


def _restic_grund(text: str, code: int) -> str:
    """Verständlicher Grund aus der Ausgabe von restic: bekannte Fälle in Worten, sonst die Zeile mit „Fatal:“ statt der letzten Zeile
    (bei „Is there a repository …“ steht in der letzten Zeile nur die Adresse)."""
    zeilen = [z.strip() for z in (text or '').strip().splitlines() if z.strip()]
    if not zeilen:
        return f'Fehler {code}'
    roh = ' '.join(zeilen)
    for muster, worte in RESTIC_GRUENDE:
        if any(m.lower() in roh.lower() for m in muster):
            return worte
    fatal = next((z for z in zeilen if z.startswith('Fatal:')), zeilen[-1])
    return _clean(fatal)


def _clean(text: str) -> str:
    """Meldungen ohne Passwörter oder URLs mit Zugangsdaten."""
    text = re.sub(r'://[^/@\s]+@', '://***@', text)
    return re.sub(r'[\x00-\x08\x0b-\x1f]', '', text)[:300]


# ---- Einrichten --------------------------------------------------------------------------------------------------
def new_password() -> str:
    alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'
    raw = ''.join(secrets.choice(alphabet) for _ in range(40))
    return '-'.join(raw[i:i + 5] for i in range(0, 40, 5))


def _fingerprint_cert(path: Path) -> str:
    import hashlib
    import ssl
    try:
        der = ssl.PEM_cert_to_DER_cert(path.read_text(encoding='ascii'))
    except (OSError, ValueError):
        return ''
    d = hashlib.sha256(der).hexdigest().upper()
    return ':'.join(d[i:i + 2] for i in range(0, len(d), 2))


def _qr(text: str) -> str:
    if not Path(QRENCODE).is_file():
        return ''
    r = subprocess.run([QRENCODE, '-t', 'SVG', '-l', 'M', '-m', '1', '-o', '-', text], capture_output=True, text=True, timeout=10)
    return r.stdout if r.returncode == 0 and r.stdout.lstrip().startswith('<?xml') else ''


def key_section(ziel: dict) -> str:
    """Abschnitt „Schlüssel“ des Blatts: SSH-Schlüssel für das NAS (mit QR-Code), Fingerabdrücke von NAS und Zertifizierungsstelle."""
    from html import escape as h
    out = ''
    target = None
    if ziel.get('art') == 'ziel':
        try:
            target = _ablage_target(ziel.get('id', ''), ziel.get('direkt'))
        except (Fehler, ablage.Fehler):
            target = None
    zweit = settings().get('online') or {}
    if not (target and target['art'] == 'sftp') and zweit.get('art') == 'ziel':      # der Schlüssel gilt auch für den SFTP-Onlinespeicher
        try:
            target = _ablage_target(str(zweit.get('id')))
        except (Fehler, ablage.Fehler):
            target = None
    if target and target['art'] == 'sftp' and IDENTITY.is_file():
        private = IDENTITY.read_text(encoding='ascii').strip()
        pub = Path(str(IDENTITY) + '.pub').read_text(encoding='ascii').strip() if Path(str(IDENTITY) + '.pub').is_file() else ''
        out += ('<h2>SSH-Schlüssel für den Netzwerkspeicher</h2><p>Privater Schlüssel des Servers (für die Wiederherstellung auf einer neuen VM: '
                '<code>sudo bash installer/install.sh --wiederherstellen</code> fragt danach). Der QR-Code enthält denselben Text.</p>'
                f'<pre style="font-size:9pt;white-space:pre-wrap;word-break:break-all">{h(private)}</pre>{_qr(private)}'
                + (f'<p>Öffentlicher Teil (steht am NAS beim Benutzer): <code style="font-size:9pt;word-break:break-all">{h(pub)}</code></p>' if pub else ''))
        if target.get('hostkey'):
            out += f'<p>Fingerabdruck des NAS ({h(target["host"])}): <code>{h(ablage.fingerprint(target["hostkey"]))}</code></p>'
    fp = _fingerprint_cert(CA_CERT)
    if fp:
        out += f'<h2>Zertifizierungsstelle von Praxisherz</h2><p>Fingerabdruck (SHA-256): <code style="font-size:10pt;word-break:break-all">{fp}</code></p>'
    return out


def online_section() -> str:
    """Abschnitt „Onlinespeicher“ des Blatts: Anbieter, Bucket, Zugangsdaten und das eigene Passwort der Online-Sicherung."""
    from html import escape as h
    o = settings().get('online')
    if not isinstance(o, dict) or not (ETC / 'passwort-online').is_file():
        return ''
    pub = online_public() or {}
    pw = (ETC / 'passwort-online').read_text(encoding='utf-8').strip()
    zeile = lambda a, b, code=True: f'<tr><td>{h(a)}</td><td>' + (f'<code style="font-size:11pt;word-break:break-all">{h(b)}</code>' if code else h(b)) + '</td></tr>'  # noqa: E731
    if o.get('art') == 'ziel':
        try:
            t = _ablage_target(str(o.get('id')))
        except (Fehler, ablage.Fehler):
            return ''
        pfad = '/'.join(p for p in (t['ordner'], o.get('ordner', '')) if p)
        return ('<h2>Onlinespeicher (zweite Sicherung)</h2><p>Eigene, getrennt verschlüsselte Sicherung auf einem Speicher mit SFTP-Zugang. Zum Lesen braucht man den '
                'SSH-Schlüssel dieses Blatts <strong>und</strong> das Passwort der Online-Sicherung. Der Anbieter kennt das Passwort nicht.</p><table>'
                + zeile('Speicher', t['name'], False) + zeile('Server', t['host']) + zeile('Port', str(t['port'])) + zeile('Benutzer', t['benutzer']) + zeile('Ordner', pfad)
                + (zeile('Fingerabdruck des Servers', ablage.fingerprint(t['hostkey'])) if t.get('hostkey') else '')
                + f'<tr><td>Passwort der Online-Sicherung</td><td><code>{h(pw)}</code></td></tr>' + zeile('Repository-ID', o.get('repository_id', '')) + '</table>'
                '<p>Wiederherstellen aus dem Onlinespeicher: <code>sudo bash installer/install.sh --wiederherstellen</code>, Auswahl „SFTP“, '
                'Frage nach der zweiten Sicherung mit „ja“ beantworten.</p>')
    return ('<h2>Onlinespeicher (zweite Sicherung)</h2><p>Eigene, getrennt verschlüsselte Sicherung beim Anbieter. Zum Lesen braucht man die Zugangsdaten '
            '<strong>und</strong> das Passwort der Online-Sicherung. Der Anbieter kennt das Passwort nicht.</p><table>'
            + zeile('Anbieter', pub.get('name', '') + (f' ({pub["ort"]})' if pub.get('ort') else ''), False) + zeile('Adresse (Endpunkt)', 'https://' + o.get('endpunkt', ''))
            + zeile('Bucket', o.get('bucket', '')) + zeile('Ordner', o.get('ordner', '')) + (zeile('Region', o['region']) if o.get('region') else '')
            + zeile('Zugangsschlüssel (Access Key)', o.get('kennung', '')) + zeile('Geheimer Schlüssel (Secret Key)', o.get('geheim', ''))
            + f'<tr><td>Passwort der Online-Sicherung</td><td><code>{h(pw)}</code></td></tr>' + zeile('Repository-ID', o.get('repository_id', '')) + '</table>'
            '<p>Wiederherstellen aus dem Onlinespeicher: <code>sudo bash installer/install.sh --wiederherstellen</code>, Auswahl „Onlinespeicher“. Von Hand: '
            f'<code style="font-size:10pt;word-break:break-all">restic -r s3:https://{h(o.get("endpunkt", ""))}/{h(o.get("bucket", ""))}/{h(o.get("ordner", ""))} snapshots</code> '
            'mit den Umgebungsvariablen AWS_ACCESS_KEY_ID und AWS_SECRET_ACCESS_KEY.</p>')


def wartung_section(lauf=subprocess.run) -> str:
    """Benutzer und Passwort für die Anmeldung am Server (Ubuntu), solange es das Passwort vom ersten Start ist."""
    from html import escape as h
    try:
        d = json.loads(WARTUNG.read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return ''
    konto, pw = str(d.get('konto', '')), str(d.get('passwort', ''))
    if not konto or not pw:
        return ''
    r = lauf(['getent', 'shadow', konto], capture_output=True, text=True)
    teile = r.stdout.split(':')
    if r.returncode != 0 or len(teile) < 2 or teile[1] != d.get('shadow'):
        return ''    # inzwischen geändert: kein veraltetes Passwort aufs Blatt
    return ('<h2>Wartungszugang (Anmeldung am Server)</h2><p>Für die Konsole des Servers (schwarzer Bildschirm) und SSH. Wird nur für Wartung gebraucht, '
            'nicht für das Webinterface.</p><table>'
            f'<tr><td>Benutzer</td><td><code>{h(konto)}</code></td></tr><tr><td>Passwort</td><td><code>{h(pw)}</code></td></tr></table>')


def stift_section(password: str) -> str:
    """Abschnitt „Stiftdaten“: öffnet die biometrischen Daten, die das Modul Signatur verschlüsselt ins unterschriebene PDF legt."""
    from html import escape as h
    try:
        text, kennung = stiftschluessel.fuer_blatt(password)
    except (OSError, RuntimeError, subprocess.SubprocessError) as e:
        print(f'Schlüsselblatt ohne Schlüssel für die Stiftdaten ({type(e).__name__}).')       # das Blatt für die Sicherung ist wichtiger
        return ''
    return ('<h2>Schlüssel für Stiftdaten (Unterschriftenpad)</h2><p>Öffnet die Stiftdaten, die in unterschriebenen PDFs verschlüsselt liegen, zum Beispiel für ein '
            'Schriftgutachten: Praxisherz → Signatur → Einstellungen → Stiftdaten im PDF. Er öffnet nicht die Sicherung.</p>'
            f'<p><code style="font-size:12pt">{h(text)}</code></p>{_qr(text)}<p>Kennung: <code style="font-size:11pt">{h(kennung)}</code>. '
            'Sie steht auch im PDF. Hat ein älteres Blatt eine andere Kennung, bewahren Sie es ebenfalls auf: Nur damit lassen sich die PDFs aus dieser Zeit öffnen.</p>')


def stift_freigeben() -> None:
    """Öffentlichen Teil des Schlüssels für das Modul Signatur hinlegen, sobald es ein Passwort der Sicherung gibt. Auf den Druck eines neuen Blatts muss das nicht
    warten: Der geheime Teil lässt sich jederzeit aus dem Passwort berechnen, das schon auf jedem Schlüsselblatt steht. Hält nie die Sicherung auf."""
    try:
        neu = stiftschluessel.fuer_modul((ETC / 'passwort').read_text(encoding='utf-8').strip())
        if _json(STATE / stiftschluessel.DATEI) != neu:
            _write(STATE / stiftschluessel.DATEI, neu, 0o644)
    except FileNotFoundError:
        return              # Sicherung noch nicht eingerichtet
    except (OSError, RuntimeError, subprocess.SubprocessError) as e:
        print(f'Schlüssel für die Stiftdaten nicht bereitgestellt ({type(e).__name__}).')


def sheet(password: str, ziel: dict, repo_id: str, practice: str) -> str:
    """Schlüsselblatt für den Admin (HTML zum Drucken): Passwort der Sicherung, Ablage, SSH-Schlüssel, Fingerabdrücke.
    Wird nach der Bestätigung „gedruckt“ vom Server gelöscht."""
    from html import escape as h
    where = {'ziel': f'Netzwerkspeicher „{ziel.get("id")}“, Ordner {ziel.get("ordner")}', 'rest': f'REST-Server {ziel.get("url")}',
             'lokal': f'Ordner {ziel.get("pfad")}'}[ziel['art']]
    return ('<!doctype html><html lang="de"><head><meta charset="utf-8"><title>Schlüsselblatt</title>'
            '<style>body{font:12pt/1.5 sans-serif;max-width:42rem;margin:2rem auto}code{font-size:14pt}td{padding:.3rem .6rem;vertical-align:top}</style></head><body>'
            f'<h1>Schlüsselblatt für den Admin – Praxisherz</h1><p>{h(practice)} · erstellt {time.strftime("%d.%m.%Y %H:%M")}</p>'
            '<p><strong>Im Praxistresor aufbewahren.</strong> Ohne dieses Passwort lässt sich die Sicherung nicht lesen – auch nicht vom Hersteller. '
            'Wer dieses Blatt hat, kann die Sicherung lesen.</p>'
            f'<table><tr><td>Passwort</td><td><code>{h(password)}</code></td></tr><tr><td>Ablage</td><td>{h(where)}</td></tr>'
            f'<tr><td>Repository-ID</td><td><code>{h(repo_id)}</code></td></tr><tr><td>Programm</td><td>restic (https://restic.net)</td></tr></table>'
            + key_section(ziel) + online_section() + stift_section(password) + wartung_section() +
            '<h2>Nach einem Totalausfall</h2><ol><li>Neue VM mit Ubuntu Server 26.04 anlegen, Praxisherz herunterladen.</li>'
            '<li><code>sudo bash installer/install.sh --wiederherstellen</code> und die Angaben von diesem Blatt eingeben.</li></ol>'
            '<h2>Von Hand (ohne Praxisherz)</h2><p>Auf einem Rechner mit restic: <code>restic -r &lt;Ablage&gt; snapshots</code>, Passwort von oben eingeben, '
            'dann <code>restic -r &lt;Ablage&gt; restore latest --target /tmp/wiederhergestellt</code>. Die Datenbanken liegen unter '
            '<code>var/lib/praxisherz/sicherung/stand/</code>.</p></body></html>')


def setup(ziel: dict, practice: str) -> str:
    z = check_target(ziel)
    ETC.mkdir(mode=0o700, parents=True, exist_ok=True)
    if (ETC / 'passwort').exists() and settings().get('ziel'):
        raise Fehler('Die Sicherung ist schon eingerichtet. Ein neues Ziel bitte über „Ziel ändern“.')
    password = new_password()
    _write(ETC / 'passwort', password + '\n', 0o600)
    with Repo(z) as repo:
        r = repo.run('init')
        if r.returncode != 0 and 'already' not in (r.stderr + r.stdout).lower():
            raise Fehler('Sicherung konnte nicht angelegt werden: ' + _clean((r.stderr or r.stdout).strip()))
        cfg = json.loads(repo.ok('cat', 'config', '--json'))
    current = settings()
    _write(ETC / 'einstellungen.json', {**current, 'ziel': z, 'aufbewahren': current.get('aufbewahren', KEEP_DEFAULT), 'repository_id': cfg.get('id', '')}, 0o600)
    _write(STATE / 'blatt.html', sheet(password, z, cfg.get('id', ''), practice), 0o640, 'ph-core')
    stift_freigeben()
    set_status(eingerichtet=int(time.time()))
    return 'Sicherung eingerichtet. Bitte jetzt das Schlüsselblatt drucken.'


def new_sheet(practice: str) -> str:
    """Schlüsselblatt erneut erzeugen (z. B. nach neuem SSH-Schlüssel oder für eine zweite Ausfertigung)."""
    s = settings()
    if not s.get('ziel') or not (ETC / 'passwort').is_file():
        raise Fehler('Die Sicherung ist noch nicht eingerichtet.')
    password = (ETC / 'passwort').read_text(encoding='utf-8').strip()
    _write(STATE / 'blatt.html', sheet(password, s['ziel'], s.get('repository_id', ''), practice), 0o640, 'ph-core')
    stift_freigeben()
    return 'Schlüsselblatt erzeugt. Bitte drucken und danach als gedruckt bestätigen.'


# ---- Onlinespeicher (zweite Sicherung) ---------------------------------------------------------------------------
def online_setup(angaben: dict, practice: str) -> str:
    s = settings()
    if not s.get('ziel') or not (ETC / 'passwort').is_file():
        raise Fehler('Bitte zuerst die Datensicherung einrichten; der Onlinespeicher kommt als zweite Sicherung dazu.')
    if s.get('online'):
        raise Fehler('Ein Onlinespeicher ist schon eingerichtet. Bitte zuerst entfernen.')
    o = check_online(angaben)
    pwfile = ETC / 'passwort-online'
    fresh = not pwfile.exists()        # nach „Entfernen“ bleibt das Passwort: dieselbe Ablage lässt sich wieder anbinden
    if fresh:
        _write(pwfile, new_password() + '\n', 0o600)
    try:
        with Repo(o) as repo:
            r = repo.run('init', timeout=600)
            if r.returncode != 0 and 'already' not in (r.stderr + r.stdout).lower():
                raise Fehler('Onlinespeicher nicht erreichbar oder Zugangsdaten falsch: ' + _clean(((r.stderr or r.stdout).strip().splitlines() or ['Fehler'])[-1]))
            try:
                cfg = json.loads(repo.ok('cat', 'config', '--json', timeout=600))
            except Fehler:
                raise Fehler('In diesem Ordner des Buckets liegt schon eine Sicherung mit einem anderen Passwort. Bitte einen anderen Ordner wählen.') from None
    except BaseException:
        if fresh:
            pwfile.unlink(missing_ok=True)
        raise
    _write(ETC / 'einstellungen.json', {**settings(), 'online': {**o, 'repository_id': cfg.get('id', ''), 'seit': int(time.time())}}, 0o600)
    new_sheet(practice)
    set_status(online_sicherung=None, online_pruefung=None)
    return 'Onlinespeicher eingerichtet. Bitte das neue Schlüsselblatt drucken; die erste Sicherung dorthin läuft mit der nächsten Sicherung.'


def online_remove() -> str:
    s = settings()
    if not s.get('online'):
        raise Fehler('Es ist kein Onlinespeicher eingerichtet.')
    s.pop('online')
    _write(ETC / 'einstellungen.json', s, 0o600)
    set_status(online_sicherung=None, online_pruefung=None)
    return 'Onlinespeicher entfernt. Die dort liegenden Daten bleiben beim Anbieter, bis Sie sie dort löschen.'


def _online_backup(s: dict, paths: list[str], excludes: list[str], notes: list[str], dauer: int = 6 * 3600) -> None:
    """Zweite Sicherung in den Onlinespeicher. Wirft nie: Das Ergebnis steht im Status (und geht per E-Mail raus)."""
    o = s.get('online')
    if not o:
        return
    started = time.time()
    # Das eigene Passwort bleibt draußen; das Passwort der ersten Sicherung kommt mit (und umgekehrt): So reicht nach einem
    # Totalausfall eines der beiden Passwörter vom Schlüsselblatt, um beide Sicherungen weiterzuführen.
    system = STATE / 'stand' / SYSTEM
    tausch = {str(ETC / 'passwort'): str(ETC / 'passwort-online'), str(system / T2MED_KOPIE['passwort-online']): str(system / T2MED_KOPIE['passwort'])}
    eigene = [tausch.get(e, e) for e in excludes]
    exfile = Path(tempfile.mkstemp(prefix='praxisherz-ausschluss-')[1])
    exfile.write_text('\n'.join(eigene) + '\n')
    try:
        with Repo(o) as repo:
            repo.entsperren()
            out = repo.ok('backup', '--json', '--host', HOST, '--tag', TAG, '--exclude-file', str(exfile), *paths, timeout=dauer)
            belegung = _belegung(repo)
        if belegung:
            set_status(platz={**(read_status().get('platz') or {}), 'online_neu': belegung})
        summary = next((json.loads(line) for line in reversed(out.splitlines()) if '"summary"' in line), {})
        set_status(online_sicherung={'ok': True, 'zeit': int(time.time()), 'dauer': int(time.time() - started), 'snapshot': summary.get('snapshot_id', '')[:16],
                                     'bytes': summary.get('total_bytes_processed', 0), 'neu': summary.get('data_added', 0), 'hinweise': notes})
    except (Fehler, OSError, ValueError, subprocess.SubprocessError) as e:
        set_status(online_sicherung={'ok': False, 'zeit': int(time.time()), 'meldung': _clean(str(e) if isinstance(e, Fehler) else 'Onlinespeicher nicht erreichbar.')})
    finally:
        exfile.unlink(missing_ok=True)


def online_problem() -> list[str]:
    o = read_status().get('online_sicherung') or {}
    return [f'Sicherung in den Onlinespeicher fehlgeschlagen: {o.get("meldung", "")}'] if settings().get('online') and not o.get('ok') else []


def online_care(read_subset: str | None = None) -> str:
    """Onlinespeicher aufräumen (gleiche Aufbewahrung) und prüfen."""
    s = settings()
    if not s.get('online'):
        raise Fehler('Es ist kein Onlinespeicher eingerichtet.')
    keep = {**KEEP_DEFAULT, **{k: v for k, v in s.get('aufbewahren', {}).items() if k in KEEP_DEFAULT and isinstance(v, int) and 0 <= v <= 1000}}
    try:
        with Repo(s['online']) as repo:
            repo.entsperren()
            repo.ok('forget', *FILTER, '--prune', *[a for k, v in keep.items() for a in (f'--keep-{k}', str(v))])
            repo.ok('check', *(['--read-data-subset', read_subset] if read_subset else []))
    except (Fehler, OSError, subprocess.SubprocessError) as e:
        set_status(online_pruefung={'ok': False, 'zeit': int(time.time()), 'meldung': _clean(str(e))})
        raise Fehler(str(e)) from None
    set_status(online_pruefung={'ok': True, 'zeit': int(time.time()), 'umfang': read_subset or 'Struktur'})
    return 'Onlinespeicher aufgeräumt und geprüft: in Ordnung.'


# ---- Zeitplan und Benachrichtigung -------------------------------------------------------------------------------
def schedule() -> dict:
    z = settings().get('zeitplan') or {}
    return {'haeufigkeit': z.get('haeufigkeit') if z.get('haeufigkeit') in FREQ else 'taeglich', 'uhrzeit': z.get('uhrzeit', '02:30'),
            'wochentag': z.get('wochentag', 6), 'tag': z.get('tag', 1)}


def calendar(z: dict) -> str:
    """systemd-OnCalendar für den Zeitplan."""
    if z['haeufigkeit'] == 'woechentlich':
        return f'{DAYS[z["wochentag"]]} *-*-* {z["uhrzeit"]}:00'
    if z['haeufigkeit'] == 'monatlich':
        return f'*-*-{z["tag"]:02d} {z["uhrzeit"]}:00'
    return f'*-*-* {z["uhrzeit"]}:00'


def _timer_schreiben(clean: dict) -> None:
    """Zeitplan als Zusatz zur Timer-Einheit schreiben und den Timer neu laden (auch nach einer Komplett-Wiederherstellung)."""
    _write(TIMER_DROPIN, f'# Praxisherz: Zeitplan der Sicherung (Einrichtung → Sicherung)\n[Timer]\nOnCalendar=\nOnCalendar={calendar(clean)}\n', 0o644)
    if Path(SYSTEMCTL).is_file():
        subprocess.run([SYSTEMCTL, 'daemon-reload'], capture_output=True, timeout=60)
        subprocess.run([SYSTEMCTL, 'restart', 'praxisherz-sicherung.timer'], capture_output=True, timeout=60)


def set_schedule(z: dict) -> str:
    if not isinstance(z, dict) or z.get('haeufigkeit') not in FREQ or not re.fullmatch(r'([01]\d|2[0-3]):[0-5]\d', str(z.get('uhrzeit', ''))) \
            or not isinstance(z.get('wochentag', 6), int) or not 0 <= z.get('wochentag', 6) <= 6 or not isinstance(z.get('tag', 1), int) or not 1 <= z.get('tag', 1) <= 28:
        raise Fehler('Zeitplan ungültig (Uhrzeit HH:MM, Wochentag 0–6, Tag 1–28).')
    clean = {'haeufigkeit': z['haeufigkeit'], 'uhrzeit': z['uhrzeit'], 'wochentag': z.get('wochentag', 6), 'tag': z.get('tag', 1)}
    _write(ETC / 'einstellungen.json', {**settings(), 'zeitplan': clean}, 0o600)
    _timer_schreiben(clean)
    label = {'taeglich': 'täglich', 'woechentlich': 'wöchentlich (' + ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'][clean['wochentag']] + ')',
             'monatlich': f'monatlich (am {clean["tag"]}.)'}[clean['haeufigkeit']]
    return f'Zeitplan gespeichert: {label} um {clean["uhrzeit"]} Uhr.'


def set_recipients(addrs) -> str:
    from .verbindungen import EMAIL
    if not isinstance(addrs, list) or len(addrs) > 5 or not all(isinstance(a, str) and EMAIL.match(a) for a in addrs):
        raise Fehler('Empfänger: bis zu 5 E-Mail-Adressen.')
    _write(ETC / 'einstellungen.json', {**settings(), 'mail_an': addrs}, 0o600)
    return 'Empfänger gespeichert.' if addrs else 'Keine Benachrichtigung per E-Mail.'


def notify(problems: list[str]) -> None:
    """Fehler der Sicherung an die eingetragenen Empfänger melden (zentrale E-Mail-Verbindung). Fehler beim Versand nur im Status."""
    to = settings().get('mail_an') or []
    if not problems or not to:
        return
    from . import verbindungen
    conf = PRAXISHERZ_ETC / 'core' / 'core.json'
    host = (json.loads(conf.read_text(encoding='utf-8')).get('hostnames') or ['?'])[0] if conf.is_file() else '?'
    body = ('Bei der Datensicherung Praxisherz ist ein Fehler aufgetreten:\n\n' + '\n'.join('- ' + p for p in problems)
            + f'\n\nDetails: https://{host}/verwaltung/sicherung\n\nDiese Nachricht wurde automatisch verschickt.\n')
    try:
        verbindungen.send_mail(verbindungen.mail_system(verbindungen.load()), to, 'Praxisherz: Fehler bei der Datensicherung', body)
        set_status(letzte_mail={'ok': True, 'zeit': int(time.time())})
    except (verbindungen.Fehler, OSError, ValueError) as e:
        set_status(letzte_mail={'ok': False, 'zeit': int(time.time()), 'meldung': _clean(str(e))})


# ---- Sichern -----------------------------------------------------------------------------------------------------
def umfang_an(mid: str, option: dict) -> bool:
    """Ist dieser wählbare Teil eines Moduls in der Sicherung (Sicherung → Umfang)? Ohne Wahl gilt die Vorgabe des Moduls."""
    wahl = (settings().get('umfang') or {}).get(mid) or {}
    return wahl[option['id']] if isinstance(wahl.get(option['id']), bool) else option.get('default', False)


# ---- Netzwerkordner mit sichern (Wunsch des Nutzers 20.12.2026: „damit nur eine Sicherung genügt“) ----------------------
def _ablage_ziele() -> list[dict]:
    """Alle Netzwerkspeicher aus Einrichtung → Verbindungen (geprüft); kaputte Einträge fehlen."""
    try:
        cfg = json.loads(TARGETS.read_text(encoding='utf-8'))
    except (FileNotFoundError, ValueError):
        return []
    out = []
    for t in cfg.get('ablage', []) if isinstance(cfg, dict) else []:
        try:
            out.append(ablage.check_target(t))
        except ablage.Fehler:
            continue
    return out


def _geraet(ziel: dict | None) -> str:
    """Gerät (Servername), auf dem ein Sicherungsziel liegt; leer bei Onlinespeicher, REST-Server oder lokalem Ordner."""
    if not ziel or ziel.get('art') in ('lokal', 's3', 'rest'):
        return ''
    try:
        return _ablage_target(ziel.get('id', ''), ziel.get('direkt'))['host'].lower()
    except (Fehler, ablage.Fehler):
        return ''


def netzordner() -> list[dict]:
    """Netzwerkordner für die Anzeige: gewählt? Und wohin gehen sie – nie auf das Gerät, auf dem sie selbst liegen (kein Gewinn)."""
    s = settings()
    wahl = s.get('netzordner') if isinstance(s.get('netzordner'), list) else []
    erstes, online = _geraet(s.get('ziel')), _geraet(s.get('online'))
    return [{'id': t['id'], 'name': t['name'], 'art': t['art'], 'an': t['id'] in wahl,
             'erstes': bool(s.get('ziel')) and t['host'].lower() != erstes, 'online': bool(s.get('online')) and t['host'].lower() != online} for t in _ablage_ziele()]


def _restic_ordner(wurzel: Path, tiefe: int = 3) -> list[str]:
    """Ablagen von restic unter einem Netzwerkordner (z. B. die Sicherung selbst): Sie kommen nie in eine Sicherung."""
    out = []

    def gehe(ordner: Path, rest: int) -> None:
        try:
            namen = {e.name for e in os.scandir(ordner)}
        except OSError:
            return
        if {'config', 'data', 'index', 'keys', 'snapshots'} <= namen:
            out.append(str(ordner))
            return
        if rest:
            for n in sorted(namen):
                unter = ordner / n
                if unter.is_dir() and not unter.is_symlink():
                    gehe(unter, rest - 1)
    gehe(wurzel, tiefe)
    return out


def _einhaengen(t: dict, mnt: Path, work: Path, schreiben: bool = False) -> Path:
    """Einen Netzwerkspeicher einhängen (ohne „schreiben“ nur lesend). Liefert den Ordner mit den Daten (Basisordner des Ziels)."""
    mnt.mkdir(mode=0o700, parents=True, exist_ok=True)
    modus = 'rw' if schreiben else 'ro'
    if t['art'] == 'smb':
        cred = work / ('cifs-' + t['id'])
        fd = os.open(cred, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)
        with os.fdopen(fd, 'w') as f:
            f.write(f'username={t.get("benutzer", "")}\npassword={t.get("passwort", "")}\n' + (f'domain={t["domaene"]}\n' if t.get('domaene') else ''))
        opts = f'{modus},credentials={cred},vers=3.1.1,seal,sec=ntlmssp,nosuid,nodev,noexec,uid=0,gid=0,file_mode=0600,dir_mode=0700'
        if t.get('gast'):
            opts = f'{modus},guest,vers=3.1.1,nosuid,nodev,noexec,uid=0,gid=0,file_mode=0600,dir_mode=0700'
        cmd = [MOUNT, '-t', 'cifs', f'//{t["host"]}/{t["freigabe"]}', str(mnt), '-o', opts]
        daten = mnt / t['ordner'] if t['ordner'] else mnt
    else:
        if not t.get('hostkey'):
            raise Fehler('Schlüssel des SFTP-Servers noch nicht bestätigt (Einrichtung → Verbindungen → Netzwerkspeicher).')
        if not os.access(SSHFS, os.X_OK):
            raise Fehler('Das Hilfsprogramm sshfs fehlt (Sicherung → Umfang noch einmal speichern).')
        known = work / ('known-' + t['id'])
        known.write_text(t['hostkey'].replace(t['hostkey'].split(' ', 1)[0], t['host'] if t['port'] == 22 else f'[{t["host"]}]:{t["port"]}', 1) + '\n')
        opts = (f'{modus},port={t["port"]},IdentityFile={IDENTITY},BatchMode=yes,IdentitiesOnly=yes,StrictHostKeyChecking=yes,GlobalKnownHostsFile=/dev/null,'
                f'UserKnownHostsFile={known},nosuid,nodev,noexec,reconnect,ServerAliveInterval=30')
        cmd = [SSHFS, f'{t["benutzer"]}@{t["host"]}:{t["ordner"]}', str(mnt), '-F', '/dev/null', '-o', opts]
        daten = mnt
    r = subprocess.run(cmd, capture_output=True, text=True, timeout=60)
    if r.returncode != 0:
        raise Fehler('konnte nicht eingehängt werden: ' + (r.stderr.strip() or r.stdout.strip())[:150])
    return daten


class Quellen:
    """Die gewählten Netzwerkordner für die Dauer der Sicherung nur lesend einhängen. Fehlt einer, läuft die Sicherung weiter (Hinweis)."""

    def __init__(self, notes: list[str]):
        self.notes, self.mounts, self.ordner = notes, [], {}
        self.work = Path(tempfile.mkdtemp(prefix='praxisherz-quellen-'))

    def __enter__(self):
        for n in netzordner():
            if not n['an']:
                continue
            t = next(x for x in _ablage_ziele() if x['id'] == n['id'])
            mnt = QUELLEN / t['id']
            try:
                daten = _einhaengen(t, mnt, self.work)
                self.mounts.append(mnt)
                if not daten.is_dir():
                    raise Fehler('der Ordner fehlt dort.')
            except (Fehler, OSError, subprocess.SubprocessError) as e:
                self.notes.append(f'Netzwerkordner „{t["name"]}“ nicht gesichert: {_clean(str(e))}')
                continue
            self.ordner[t['id']] = {'pfad': str(daten), 'geraet': t['host'].lower(), 'aus': _restic_ordner(daten)}
        return self

    def __exit__(self, *exc):
        for mnt in self.mounts:
            subprocess.run([UMOUNT, str(mnt)], capture_output=True, timeout=60)
        shutil.rmtree(self.work, ignore_errors=True)
        return False

    def fuer(self, ziel: dict | None) -> tuple[list[str], list[str]]:
        """(Pfade, Ausschlüsse) für ein Sicherungsziel: ohne die Ordner, die auf demselben Gerät liegen wie das Ziel."""
        g = _geraet(ziel)
        dabei = [o for o in self.ordner.values() if o['geraet'] != g]
        return [o['pfad'] for o in dabei], [a for o in dabei for a in o['aus']]


def netzordner_setzen(ids) -> None:
    bekannt = {t['id']: t for t in _ablage_ziele()}
    if not isinstance(ids, list) or not all(isinstance(i, str) and i in bekannt for i in ids):
        raise Fehler('Netzwerkordner ungültig.')
    if any(bekannt[i]['art'] == 'sftp' for i in ids) and not os.access(SSHFS, os.X_OK):
        # Nur für SFTP-Speicher nötig; kommt aus den Paketquellen von Ubuntu (neue Installationen haben es schon).
        try:
            r = subprocess.run([APT, 'install', '-y', '-q', '--no-install-recommends', 'sshfs'], capture_output=True, text=True, timeout=600,
                               env={'PATH': '/usr/sbin:/usr/bin:/sbin:/bin', 'DEBIAN_FRONTEND': 'noninteractive'})
        except (OSError, subprocess.SubprocessError):
            r = None
        if r is None or r.returncode != 0 or not os.access(SSHFS, os.X_OK):
            raise Fehler('Für Netzwerkordner über SFTP fehlt das Hilfsprogramm sshfs; es ließ sich nicht installieren (Internet des Servers prüfen).')
    _write(ETC / 'einstellungen.json', {**settings(), 'netzordner': sorted(set(ids))}, 0o600)


def netzordner_zurueck(tid: str) -> str:
    """Einen mitgesicherten Netzwerkordner aus der letzten Sicherung zurückholen – in einen neuen Unterordner, nichts wird überschrieben."""
    s = settings()
    t = next((x for x in _ablage_ziele() if x['id'] == tid), None)
    n = next((x for x in netzordner() if x['id'] == tid), None)
    if not t or not n or not (n['erstes'] or n['online']):
        raise Fehler('Für diesen Netzwerkordner gibt es keine Sicherung.')
    ziel = s['ziel'] if n['erstes'] else s['online']
    work = Path(tempfile.mkdtemp(prefix='praxisherz-quellen-'))
    mnt = QUELLEN / (tid + '-zurueck')
    eingehaengt = False
    try:
        daten = _einhaengen(t, mnt, work, schreiben=True)
        eingehaengt = True
        quelle = QUELLEN / tid / t['ordner'] if t['art'] == 'smb' and t['ordner'] else QUELLEN / tid
        name = 'aus-sicherung-' + time.strftime('%Y-%m-%d-%H%M')
        roh = daten / (name + '.teil')              # restic legt den vollen Pfad an (run/praxisherz/…): erst daneben, dann der Inhalt an seinen Platz
        roh.mkdir(mode=0o700, parents=True)
        with Repo(ziel) as repo:
            repo.ok('restore', 'latest', *FILTER, '--target', str(roh), *_includes([str(quelle)]), timeout=24 * 3600)
        innen = roh / str(quelle).lstrip('/')
        if not innen.is_dir():
            shutil.rmtree(roh, ignore_errors=True)
            raise Fehler('In der letzten Sicherung ist dieser Netzwerkordner nicht enthalten.')
        innen.rename(daten / name)
        shutil.rmtree(roh, ignore_errors=True)
    except (OSError, subprocess.SubprocessError) as e:
        raise Fehler('Netzwerkordner: ' + _clean(str(e))) from None
    finally:
        if eingehaengt:
            subprocess.run([UMOUNT, str(mnt)], capture_output=True, timeout=60)
        shutil.rmtree(work, ignore_errors=True)
    return f'Netzwerkordner „{t["name"]}“ aus der letzten Sicherung zurückgeholt: Unterordner „{name}“. Vorhandene Dateien wurden nicht verändert.'


def _registry() -> list[dict]:
    try:
        return manifest.registry_lesen(MODULES)['modules']
    except manifest.Unsicher as e:
        raise Fehler(str(e)) from e


def _json(path: Path) -> dict:
    try:
        d = json.loads(path.read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return {}
    return d if isinstance(d, dict) else {}


def _system_stand(ordner: Path, registry: list[dict], notes: list[str]) -> None:
    """Was außerhalb der Datenordner liegt und nach einem Totalausfall sonst fehlt: Liste der Module mit Versionen und der Schalter
    „automatisch aktualisieren“, Update-Kanal und Signaturstufe, die echten Drucker. Keine Passwörter (auch nicht die der Dateifreigaben)."""
    ordner.mkdir(mode=0o700, parents=True, exist_ok=True)
    rows = [{'id': m['module']['id'], 'name': str(m['module'].get('name', ''))[:80], 'version': str(m['module'].get('version', ''))[:40],
             'braucht': [r for r in m['module'].get('requires', []) if isinstance(r, str)]} for m in registry]
    _write(ordner / 'module.json', {'automatisch': _json(DATA / 'module' / 'status.json').get('auto') is not False, 'module': rows}, 0o600)
    u = _json(DATA / 'update' / 'einstellungen.json')
    if u:
        _write(ordner / 'update.json', {k: u[k] for k in ('kanal', 'signatur') if isinstance(u.get(k), str)}, 0o600)
    from . import drucker
    try:
        _write(ordner / 'drucker.json', drucker.bestand(), 0o600)
    except (drucker.Fehler, OSError, subprocess.SubprocessError):
        notes.append('Die Liste der Drucker ließ sich nicht lesen; sie fehlt in dieser Sicherung.')


def _belegung(repo) -> dict:
    """Alle vorhandenen Sicherungen eines Ziels: belegter Platz (komprimiert, ohne Doppeltes), Summe ihrer vollen Größen und Anzahl. Fehler → leer."""
    try:
        roh = json.loads(repo.ok('stats', '--json', '--mode', 'raw-data'))
        voll = json.loads(repo.ok('stats', '--json', '--mode', 'restore-size', *FILTER))
        return {'belegt': int(roh.get('total_size', 0)), 'voll': int(voll.get('total_size', 0)), 'anzahl': int(voll.get('snapshots_count', 0) or 0)}
    except (Fehler, OSError, ValueError, TypeError, AttributeError, subprocess.SubprocessError):
        return {}


def _groesse(pfade: list[str], ausschluss: list[str]) -> int:
    """Bytes der Dateien unter den Pfaden (ohne Verknüpfungen und Ausschlüsse), wie sie in die Sicherung gehen (vor Kompression)."""
    aus = tuple(ausschluss)
    n = 0
    for p in pfade:
        for wurzel, ordner, namen in os.walk(p):
            if wurzel.startswith(aus):
                ordner[:] = []
                continue
            for d in namen:
                f = os.path.join(wurzel, d)
                try:
                    st = os.lstat(f)
                except OSError:
                    continue
                if not f.startswith(aus) and stat.S_ISREG(st.st_mode):
                    n += st.st_size
    return n


def teile_groesse(excludes: list[str]) -> dict:
    """Platzbedarf je Teil (Basis und Module mit Sicherung) vor Kompression – für die Anzeige „was wie viel braucht“ (Wunsch des Nutzers 20.12.2026)."""
    stand = STATE / 'stand'
    basis = [str(stand / 'core'), str(stand / 'patienten'), str(DATA / 'patienten' / AUSKUNFT), str(stand / SYSTEM), str(PRAXISHERZ_ETC), str(DATA / 'core')]
    out = {'core': _groesse([p for p in basis if os.path.exists(p)], excludes)}
    for m in _registry():
        b = m.get('backup')
        if b:
            kopien = [str(stand / m['module']['id'])] if (stand / m['module']['id']).is_dir() else []      # stimmige Kopien der Datenbanken
            out[m['module']['id']] = _groesse([p for p in b.get('paths', []) if Path(p).exists()] + kopien, excludes)
    return out


# Läuft als Benutzer des Moduls: Kopie der Datenbank mit „VACUUM INTO“ (stimmig, auch während das Modul schreibt).
KOPIE = ("import sqlite3, sys\n"
         "c = sqlite3.connect('file:' + sys.argv[1].replace('%', '%25').replace('?', '%3f').replace('#', '%23') + '?mode=ro', uri=True, timeout=30)\n"
         "c.execute('VACUUM INTO ?', (sys.argv[2],))\n")


def _datenbanken(pfade: list[str], ausschluss: list[str]) -> list[Path]:
    """SQLite-Datenbanken unter den Pfaden (Endung und Dateikopf), ohne Verweise und Ausschlüsse."""
    out = []
    for p in pfade:
        for wurzel, ordner, namen in os.walk(p):
            if _unter(wurzel, ausschluss):
                ordner[:] = []
                continue
            for n in namen:
                f = Path(wurzel) / n
                if not dateien.SQLITE.search(n) or _unter(str(f), ausschluss):
                    continue
                try:
                    fd = os.open(f, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
                except OSError:
                    continue
                with open(fd, 'rb') as h:
                    if stat.S_ISREG(os.fstat(fd).st_mode) and h.read(16) == dateien.SQLITE_KOPF:
                        out.append(f)
    return out


def _unter(pfad: str, liste: list[str]) -> bool:
    return any(pfad == a or pfad.startswith(a.rstrip('/') + '/') for a in liste)


def _modul_datenbanken(mid: str, pfade: list[str], ausschluss: list[str], stand: Path, notes: list[str], im_speicher: bool = False) -> list[str]:
    """Stimmige Kopien aller Datenbanken eines Moduls nach stand/<modul>/…; liefert die Dateien, die dafür nicht mehr mitmüssen.
    Gelingt eine Kopie nicht, geht wie früher die laufende Datei in die Sicherung (mit Hinweis); im Arbeitsspeicher: _Platte."""
    ersetzt: list[str] = []
    basis = DATA / mid
    als_modul = E('PRAXISHERZ_SICHERUNG_CHOWN', '1') == '1'
    for db in _datenbanken(pfade, ausschluss):
        try:
            rel = db.relative_to(basis)
        except ValueError:
            continue
        ziel = stand / mid / rel
        ziel.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
        try:
            st = os.lstat(db)
            zu_wenig = '' if im_speicher else dateien.platz_fehlt(stand, st.st_size)
            if zu_wenig:                             # die Kopie darf die Platte nie füllen
                raise Fehler(zu_wenig)
            if als_modul:
                # Der Ordner im Stand gehört so lange dem Modul; es kommt nur an ihn heran (stand selbst ist für andere nur durchquerbar).
                for o in [ziel.parent, *ziel.parent.parents]:
                    if o == stand:
                        break
                    shutil.chown(o, f'ph-{mid}', f'ph-{mid}')
            cmd = [sys.executable or '/usr/bin/python3', '-I', '-B', '-c', KOPIE, str(db), str(ziel)]
            r = subprocess.run(([RUNUSER_BIN, '-u', f'ph-{mid}', '--'] if als_modul else []) + cmd, capture_output=True, text=True, timeout=3600, cwd='/')
            if r.returncode != 0 or ziel.is_symlink() or not ziel.is_file():
                raise Fehler((r.stderr.strip().splitlines() or ['unbekannter Fehler'])[-1])
            fd = os.open(ziel, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
            try:
                os.fchmod(fd, stat.S_IMODE(st.st_mode) & 0o777)      # Rechte wie das Original (die Kopie kommt beim Zurückspielen an dessen Platz)
            finally:
                os.close(fd)
        except (Fehler, OSError, LookupError, subprocess.SubprocessError) as e:
            ziel.unlink(missing_ok=True)
            if im_speicher:
                raise _Platte from e
            notes.append(f'{mid}: Von „{rel}“ gelang keine stimmige Kopie ({_clean(str(e))[:120]}); gesichert wird die laufende Datei.')
            continue
        ersetzt += [str(db)] + [str(db) + n for n in dateien.BEIWAGEN]
    return ersetzt


# Datenbanken der Basis neben core.sqlite: Erinnerungen (Praxis → Recall), Hausbesuche, Listen „Für den nächsten Kontakt“
NUR_BASIS = ('recall.sqlite', 'hausbesuche.sqlite', 'kontaktliste.sqlite')
# Gekoppelte Handys („Unterwegs“): nie sichern. Sonst wäre nach dem Zurückspielen ein gesperrtes Handy wieder frei.
NIE = 'unterwegs.sqlite'


# ---- Der Stand liegt im Arbeitsspeicher, wenn er dort sicher Platz hat -------------------------------------------------
# Sonst schriebe jede Nacht alle Datenbanken einmal vollständig auf die Platte, nur um sie danach zu löschen. Eingehängt wird am selben Pfad:
# In der Sicherung, beim Zurückspielen und in der Probe ist alles gleich, egal wo die Kopien lagen.
STAND_ANTEIL = 4                              # höchstens ein Viertel des freien Arbeitsspeichers; dieselbe Grenze gilt für den Ordner selbst
STAND_REST = 16 * 1024 * 1024                 # Systemstand und Verwaltung des Ordners


class _Platte(Exception):
    """Im Arbeitsspeicher gelang eine Kopie nicht: alles noch einmal auf der Platte."""


def _speicher_frei() -> int:
    """Freier Arbeitsspeicher in Bytes (was ohne Auslagern zu haben ist); 0, wenn unbekannt."""
    try:
        m = re.search(r'^MemAvailable:\s+(\d+) kB$', MEMINFO.read_text(encoding='ascii', errors='replace'), re.M)
    except OSError:
        return 0
    return int(m[1]) * 1024 if m else 0


def _modul_umfang(m: dict) -> tuple[list[str], list[str]]:
    """(vorhandene Pfade, Ausschlüsse) eines Moduls mit Sicherung."""
    b, mid = m['backup'], m['module']['id']
    return [p for p in b.get('paths', []) if Path(p).exists()], b.get('exclude', []) + [p for o in b.get('optional', []) if not umfang_an(mid, o) for p in o['paths']]


def _stand_bedarf(registry: list[dict]) -> int:
    """So viel brauchen die Kopien höchstens: jede Datenbank mit ihrem Schreibprotokoll."""
    dbs = [DATA / 'core' / n for n in ('core.sqlite', *NUR_BASIS)] + [DATA / 'patienten' / 'patienten.sqlite']
    for m in registry:
        if m.get('backup'):
            dbs += _datenbanken(*_modul_umfang(m))
    summe = STAND_REST
    for db in dbs:
        for n in (str(db), str(db) + '-wal'):
            try:
                summe += os.lstat(n).st_size
            except OSError:
                pass
    return summe


def _stand_weg(stand: Path) -> None:
    """Stand aushängen (auch den eines abgebrochenen Laufs) und löschen."""
    for art in ([], ['-l']):
        if os.path.ismount(stand):
            try:
                subprocess.run([UMOUNT, *art, str(stand)], capture_output=True, timeout=60)
            except (OSError, subprocess.SubprocessError):
                pass
    shutil.rmtree(stand, ignore_errors=True)


def _stand_neu(stand: Path) -> None:
    _stand_weg(stand)
    stand.mkdir(mode=0o711, parents=True, exist_ok=True)


def _im_speicher(stand: Path, registry: list[dict]) -> bool:
    """Den leeren Stand im Arbeitsspeicher einhängen, wenn die Kopien höchstens ein Viertel des freien brauchen; sonst bleibt er auf der Platte."""
    grenze = _speicher_frei() // STAND_ANTEIL
    if _stand_bedarf(registry) > grenze:
        return False
    try:
        subprocess.run([MOUNT, '-t', 'tmpfs', '-o', f'size={grenze},mode=0711,nosuid,nodev,noexec', 'praxisherz-stand', str(stand)], capture_output=True, timeout=60)
    except (OSError, subprocess.SubprocessError):
        pass
    return os.path.ismount(stand)


def prepare() -> tuple[list[str], list[str], list[str]]:
    """Stimmige Kopien anlegen, im Arbeitsspeicher oder auf der Platte. Liefert (Pfade, Ausschlüsse, Hinweise). Danach gehört _stand_weg() dazu."""
    stand = STATE / 'stand'
    registry = _registry()
    _stand_neu(stand)
    if _im_speicher(stand, registry):
        try:
            return _stand_fuellen(stand, registry, True)
        except (_Platte, OSError, sqlite3.Error):
            _stand_neu(stand)
    return _stand_fuellen(stand, registry, False)


def _bestand(registry: list[dict], notes: list[str]) -> None:
    """Inhalte aufheben, die nur noch in der installierten Modulversion stecken (module.bestand_sichern). Verglichen wird mit der Fassung dieser Basis."""
    from . import module as mo
    for mid in {m['module']['id'] for m in registry} & set(mo.BESTAND):
        neu = mo.BUNDLED / mid
        if not (neu / mo.BESTAND[mid][0]).is_dir():
            continue
        try:
            mo.bestand_sichern(mid, neu)
        except (OSError, ValueError) as e:
            notes.append(f'{mid}: Zusatzinhalte der installierten Version ließen sich nicht für die Sicherung aufheben ({type(e).__name__}).')


def _stand_fuellen(stand: Path, registry: list[dict], im_speicher: bool) -> tuple[list[str], list[str], list[str]]:
    os.chmod(stand, 0o711)                    # die Modulbenutzer erreichen nur ihren eigenen Unterordner (die übrigen sind 0700)
    (stand / 'core').mkdir(mode=0o700)
    notes = []
    for name in ('core.sqlite', *NUR_BASIS):
        db = DATA / 'core' / name
        if db.is_file() and not db.is_symlink():
            con = sqlite3.connect(f'file:{db}?mode=ro', uri=True, timeout=30)
            try:
                con.execute('VACUUM INTO ?', (str(stand / 'core' / name),))
            finally:
                con.close()
    # Verzeichnis der Basis (Praxis → Verzeichnis): ebenfalls als stimmige Kopie, die laufende Datei nie.
    vz = DATA / 'patienten' / 'patienten.sqlite'
    if vz.is_file() and not vz.is_symlink():
        (stand / 'patienten').mkdir(mode=0o700)
        con = sqlite3.connect(f'file:{vz}?mode=ro', uri=True, timeout=30)
        try:
            con.execute('VACUUM INTO ?', (str(stand / 'patienten' / 'patienten.sqlite'),))
        finally:
            con.close()
    # Der SSH-Schlüssel des Netzwerkspeichers kommt mit: Nach einem Totalausfall erreicht die neue VM das NAS sofort wieder.
    paths = [str(stand), str(PRAXISHERZ_ETC), str(DATA / 'core')] + ([str(DATA / 'ablage' / '.ssh')] if (DATA / 'ablage' / '.ssh').is_dir() else [])
    # Zusatzinhalte samt Bestand: Der kommt mit keinem Modul mehr mit, den Rest müsste sonst jemand neu laden. Läuft noch eine ältere Modulversion, die sie selbst
    # mitbringt, vorher aufheben: Nach einem Totalausfall wird gleich die neue installiert, und die hat keinen Vorgänger mehr.
    _bestand(registry, notes)
    paths += [str(o) for n in ('regelpakete', 'regelpakete-bestand', 'zusatz', 'zusatz-bestand') if (o := DATA / 'lizenz' / n).is_dir() and not o.is_symlink()]
    # Unterschriebene Auskünfte: nach dem Stand der Datenbank gelesen, damit zu jedem Eintrag darin auch das PDF mitkommt.
    auskunft = DATA / 'patienten' / AUSKUNFT
    if auskunft.is_dir() and not auskunft.is_symlink():
        paths.append(str(auskunft))
    # Nie in die Sicherung: das Passwort selbst, das Blatt mit dem Passwort, die laufende Datenbank (dafür der Stand oben).
    excludes = [str(ETC / 'passwort'), str(STATE / 'blatt.html'), str(DATA / 'core' / 'core.sqlite'), str(DATA / 'core' / 'core.sqlite-wal'),
                str(DATA / 'core' / 'core.sqlite-shm'), str(DATA / 'core' / 'anfragen'),
                str(DATA / 'core' / 'karten-protokoll'),          # Alltag der Mitarbeiterkarten: nach 7 Tagen weg, auch in Kopien (core/php/AuditLog.php)
                *(str(DATA / 'core' / f'{n}{e}') for n in (*NUR_BASIS, NIE) for e in ('', '-journal'))]
    # Zugangstoken für T2med gelten nur Minuten; die Dateien der Module (mit dem API-Schlüssel) schreibt „verteilen“ nach jeder Installation neu.
    excludes += [str(TARGETS.parent / n) for n in ('zugang', 't2med-zugang.json', 'module')]
    _system_stand(stand / SYSTEM, registry, notes)
    # Die Kopie für die Online-Sicherung bleibt hier draußen: Deren Passwort steht in dieser Sicherung (_online_backup tauscht beides).
    excludes.append(str(stand / SYSTEM / T2MED_KOPIE['passwort-online']))
    if not t2med_geheim.uebergeben(TARGETS.parent, TRESOR, {stand / SYSTEM / datei: (ETC / pw).read_text(encoding='utf-8').strip()
                                                            for pw, datei in T2MED_KOPIE.items() if (ETC / pw).is_file()}):
        notes.append('Die Zugangsdaten für T2med fehlen in dieser Sicherung ganz oder teilweise; nach einem Umzug auf einen anderen Server sind sie neu einzutragen.')
    for m in registry:
        b = m.get('backup')
        if not b:
            continue
        mid = m['module']['id']
        hook = b.get('snapshot')
        if hook:
            path = Path(f'/opt/praxisherz/{mid}/current') / hook
            r = subprocess.run([RUNUSER_BIN, '-u', f'ph-{mid}', '--', str(path)], capture_output=True, text=True, timeout=1800) if path.is_file() else None
            if r is None or r.returncode != 0:
                notes.append(f'{mid}: Schnappschuss-Haken fehlgeschlagen; gesichert wird der aktuelle Stand der Dateien.')
        eigene, aus = _modul_umfang(m)
        paths += eigene
        excludes += aus + _modul_datenbanken(mid, eigene, aus, stand, notes, im_speicher)
    return paths, excludes, notes


def backup() -> dict:
    s = settings()
    if not s.get('ziel'):
        raise Fehler('Die Sicherung ist noch nicht eingerichtet.')
    STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    # Nie zwei zugleich: Die zweite löschte sonst den Stand der Datenbanken, den die erste gerade sichert (nächtlicher Lauf und Sicherung vor einem Update).
    with open(os.open(STATE / '.lauf', os.O_WRONLY | os.O_CREAT | os.O_NOFOLLOW, 0o600), 'w') as lauf:
        fcntl.flock(lauf, fcntl.LOCK_EX)
        try:
            return _backup(s)
        finally:
            _stand_weg(STATE / 'stand')


def _backup(s: dict) -> dict:
    started = time.time()
    stift_freigeben()
    paths, excludes, notes = prepare()
    exfile = Path(tempfile.mkstemp(prefix='praxisherz-ausschluss-')[1])
    exfile.write_text('\n'.join(excludes) + '\n')
    try:
        teile = teile_groesse(excludes)
    except OSError:
        teile = {}
    try:
        fehler = None
        with Quellen(notes) as quellen:
            for tid, o in quellen.ordner.items():       # Platzbedarf der mitgesicherten Netzwerkordner
                teile['netz-' + tid] = _groesse([o['pfad']], o['aus'])
            netz, netz_aus = quellen.fuer(s['ziel'])
            exfile.write_text('\n'.join(excludes + netz_aus) + '\n')
            dauer = 24 * 3600 if quellen.ordner else 6 * 3600   # der erste Lauf mit einem großen Netzwerkordner dauert
            try:
                with Repo(s['ziel']) as repo:
                    repo.entsperren()
                    out = repo.ok('backup', '--json', '--host', HOST, '--tag', TAG, '--exclude-file', str(exfile), *paths, *netz, timeout=dauer)
                    belegung = _belegung(repo)   # alle vorhandenen Sicherungen im Ziel
            except (Fehler, OSError, subprocess.SubprocessError) as e:
                set_status(letzte_sicherung={'ok': False, 'zeit': int(time.time()), 'meldung': _clean(str(e)), 'hinweise': notes})
                fehler = e
            netz, netz_aus = quellen.fuer(s.get('online'))
            _online_backup(s, paths + netz, excludes + netz_aus, notes, dauer)      # auch wenn das erste Ziel ausfällt
        if fehler:
            raise fehler
    finally:
        exfile.unlink(missing_ok=True)
    summary = next((json.loads(line) for line in reversed(out.splitlines()) if '"summary"' in line), {})
    result = {'ok': True, 'zeit': int(time.time()), 'dauer': int(time.time() - started), 'snapshot': summary.get('snapshot_id', '')[:16],
              'bytes': summary.get('total_bytes_processed', 0), 'neu': summary.get('data_added', 0), 'hinweise': notes}
    alt = read_status().get('platz') or {}
    set_status(letzte_sicherung=result, platz={'teile': teile, 'zeit': int(time.time()), 'ziel': belegung, 'online': alt.get('online_neu') or alt.get('online') or {}})
    return result


def forget() -> str:
    s = settings()
    keep = {**KEEP_DEFAULT, **{k: v for k, v in s.get('aufbewahren', {}).items() if k in KEEP_DEFAULT and isinstance(v, int) and 0 <= v <= 1000}}
    with Repo(s['ziel']) as repo:
        repo.entsperren()
        repo.ok('forget', *FILTER, '--prune', *[a for k, v in keep.items() for a in (f'--keep-{k}', str(v))])
    set_status(letztes_aufraeumen={'ok': True, 'zeit': int(time.time())})
    return 'Alte Sicherungen nach den Aufbewahrungsregeln entfernt.'


def check(read_subset: str | None = None) -> str:
    s = settings()
    try:
        with Repo(s['ziel']) as repo:
            repo.ok('check', *(['--read-data-subset', read_subset] if read_subset else []))
    except Fehler as e:
        set_status(letzte_pruefung={'ok': False, 'zeit': int(time.time()), 'meldung': _clean(str(e))})
        raise
    set_status(letzte_pruefung={'ok': True, 'zeit': int(time.time()), 'umfang': read_subset or 'Struktur'})
    return 'Sicherung geprüft: in Ordnung.'


def _stand_datenbanken(stand: Path) -> list[Path]:
    """Alle Datenbanken im zurückgeholten Stand (Basis, Patientenverzeichnis, Module); ohne den Systemstand und ohne Verweise."""
    return sorted(p for p in stand.rglob('*') if dateien.SQLITE.search(p.name) and p.is_file() and not p.is_symlink() and p.relative_to(stand).parts[0] != SYSTEM)


def _arbeitsordner(zweck: str) -> Path:
    """Zwischenordner auf demselben Datenträger wie die Daten (nicht /tmp: das kann im Arbeitsspeicher liegen). Reste abgebrochener Läufe
    verschwinden dabei – außer dem Ordner „alt“ einer abgebrochenen Wiederherstellung, in dem die bisherigen Daten stehen können."""
    wurzel = STATE / 'arbeit'
    wurzel.mkdir(mode=0o700, parents=True, exist_ok=True)
    os.chmod(wurzel, 0o700)
    for rest in wurzel.iterdir():
        alt = rest / 'alt'
        if rest.is_dir() and rest.stat().st_mtime < time.time() - 86400:
            shutil.rmtree(rest / 'neu' if alt.is_dir() and any(alt.iterdir()) else rest, ignore_errors=True)      # „neu“ steht auch in der Sicherung
    return Path(tempfile.mkdtemp(prefix=zweck + '-', dir=wurzel))


def _reste() -> list[dict]:
    """Bisherige Daten, die nach einem unterbrochenen Wiederherstellen (Stromausfall, gescheiterter Rückweg) noch im Zwischenordner liegen."""
    out = []
    try:
        for alt in sorted((STATE / 'arbeit').glob('zurueck-*/alt')):
            if not alt.is_symlink() and any(any(n.iterdir()) for n in alt.iterdir()):
                out.append({'pfad': str(alt), 'bytes': dateien.groesse(alt), 'zeit': int(alt.stat().st_mtime)})
    except OSError:
        pass
    return out


def reste_loeschen() -> str:
    """Auf Knopfdruck: das von _reste() Gemeldete entfernen."""
    da = _reste()
    for r in da:
        shutil.rmtree(Path(r['pfad']).parent, ignore_errors=True)
    set_status()
    return 'Die bisherigen Daten des unterbrochenen Wiederherstellens sind gelöscht.' if da else 'Es lag nichts mehr da.'


def probe() -> str:
    """Datenbanken der letzten Sicherung in einen Testordner zurückholen und auf Unversehrtheit prüfen."""
    s = settings()
    tmp = _arbeitsordner('probe')
    try:
        with Repo(s['ziel']) as repo:
            stand = [str(STATE / 'stand')]
            zu_wenig = dateien.platz_fehlt(tmp, _umfang_zurueck(repo, 'latest', stand))
            if zu_wenig:
                raise Fehler(zu_wenig + ' Die Probe lief deshalb nicht; die Sicherung selbst ist davon nicht betroffen.')
            repo.ok('restore', 'latest', *FILTER, '--target', str(tmp), *_includes(stand))
        dbs = _stand_datenbanken(tmp / str(STATE / 'stand').lstrip('/'))
        if not dbs:
            raise Fehler('In der letzten Sicherung fehlt der Stand der Datenbanken.')
        for db in dbs:
            con = sqlite3.connect(f'file:{db}?mode=ro', uri=True)
            try:
                result = con.execute('PRAGMA integrity_check').fetchone()[0]
            finally:
                con.close()
            if result != 'ok':
                raise Fehler(f'Datenbank {db.name} in der Sicherung ist beschädigt.')
    except (Fehler, sqlite3.DatabaseError, OSError) as e:
        set_status(letzte_probe={'ok': False, 'zeit': int(time.time()), 'meldung': _clean(str(e))})
        raise Fehler(str(e)) from None
    finally:
        shutil.rmtree(tmp, ignore_errors=True)
    set_status(letzte_probe={'ok': True, 'zeit': int(time.time()), 'datenbanken': len(dbs)})
    return f'Probe-Wiederherstellung: {len(dbs)} Datenbank(en) unversehrt.'


def snapshots() -> list[dict]:
    s = settings()
    with Repo(s['ziel']) as repo:
        data = json.loads(repo.ok('snapshots', '--json', *FILTER) or '[]')
    out = [{'id': str(x.get('short_id') or x.get('id', ''))[:16], 'zeit': str(x.get('time', ''))[:19]} for x in data]
    set_status(schnappschuesse=out[-60:])
    return out


UNERWARTET = (Fehler, ablage.Fehler, OSError, ValueError, sqlite3.Error, subprocess.SubprocessError)


def _worte(e: BaseException) -> str:
    """Grund eines Fehlers in Worten (Meldungen der Datenbank und des Systems kommen gekürzt mit)."""
    if isinstance(e, OSError) and e.errno == errno.ENOSPC:
        return 'Der Datenträger ist voll.'
    if isinstance(e, sqlite3.Error):
        return 'Eine Datenbank ließ sich nicht lesen: ' + _clean(str(e))
    return _clean(str(e)) or type(e).__name__


def daily(now: float | None = None) -> list[str]:
    """Lauf nach Zeitplan (Timer): sichern; höchstens wöchentlich aufräumen und prüfen; höchstens monatlich
    zusätzlich 5 % der Daten lesen und die Datenbanken probeweise wiederherstellen. Fehler gehen per E-Mail raus."""
    now = now or time.time()
    clean_exports()
    done, problems = [], []
    try:
        backup()
        done.append('gesichert')
    except UNERWARTET as e:                     # auch Zeitablauf, volle Platte oder beschädigte Datenbank: nie ohne Nachricht enden
        grund = _worte(e)
        if not isinstance(e, Fehler):
            set_status(letzte_sicherung={'ok': False, 'zeit': int(time.time()), 'meldung': grund, 'hinweise': []})
        notify([f'Sicherung fehlgeschlagen: {grund}'] + online_problem())
        raise Fehler(grund) from None
    problems += online_problem()
    if settings().get('online') and not problems:
        done.append('Onlinespeicher gesichert')
    st = read_status()
    week = (st.get('letztes_aufraeumen') or {}).get('zeit', 0) < now - 6.5 * 86400
    month = (st.get('letzte_probe') or {}).get('zeit', 0) < now - 27 * 86400
    if week:
        for step, fn in (('aufgeräumt', forget), ('geprüft', lambda: check('5%' if month else None))):
            try:
                fn()
                done.append(step)
            except UNERWARTET as e:
                done.append(step + ' (Fehler)')
                problems.append(f'{step.capitalize()}: {_worte(e)}')
        if settings().get('online') and (read_status().get('online_sicherung') or {}).get('ok'):
            try:
                online_care('5%' if month else None)
                done.append('Onlinespeicher geprüft')
            except UNERWARTET as e:
                done.append('Onlinespeicher geprüft (Fehler)')
                problems.append(f'Onlinespeicher: {_worte(e)}')
    if month:
        try:
            probe()
            done.append('Probe')
        except UNERWARTET as e:
            done.append('Probe (Fehler)')
            problems.append(f'Probe-Wiederherstellung: {_worte(e)}')
    try:
        snapshots()
    except UNERWARTET:
        pass
    notify(problems)
    return done


# ---- Wiederherstellen --------------------------------------------------------------------------------------------
def restore_part(snapshot: str, part: str, stop: list[str], start: list[str]) -> str:
    """Ein Teil (Basis oder Modul) auf den Stand eines Schnappschusses: Dienste anhalten, Daten zurück, starten."""
    if not re.fullmatch(r'[0-9a-f]{8,64}|latest', snapshot):
        raise Fehler('Schnappschuss ungültig.')
    s = settings()
    behalten: list[str] = []
    if part == 'core':
        includes = [str(STATE / 'stand' / 'core'), str(STATE / 'stand' / 'patienten'), str(DATA / 'patienten' / AUSKUNFT), str(DATA / 'core')]
    else:
        m = next((x for x in _registry() if x['module']['id'] == part and x.get('backup')), None)
        if not m:
            raise Fehler('Für dieses Modul gibt es keine Sicherung.')
        includes = [str(STATE / 'stand' / part), *m['backup']['paths']]
        behalten = m['backup'].get('exclude', []) + [p for o in m['backup'].get('optional', []) for p in o['paths']]
    work = _arbeitsordner('zurueck')
    tmp, alt = work / 'neu', work / 'alt'
    fertig = False
    angehalten: list[str] = []
    gestoppt = False
    try:
        with Repo(s['ziel']) as repo:
            zu_wenig = dateien.platz_fehlt(work, _umfang_zurueck(repo, snapshot, includes))
            if zu_wenig:
                raise Fehler(zu_wenig + ' Es wurde nichts verändert.')
            repo.ok('restore', snapshot, *FILTER, '--target', str(tmp), *_includes(includes))
        # Stimmige Kopien der Datenbanken an ihren Platz neben die übrigen Dateien (Sicherungen vor dieser Fassung haben sie nur für die Basis).
        stand = tmp / str(STATE / 'stand').lstrip('/')
        quellen = {Path(p): tmp / p.lstrip('/') for p in includes if not p.startswith(str(STATE))}
        if part == 'core':
            del quellen[DATA / 'patienten' / AUSKUNFT]            # kommt mit dem ganzen Ordner des Verzeichnisses
            quellen[DATA / 'patienten'] = tmp / str(DATA / 'patienten').lstrip('/')
        for db in _stand_datenbanken(stand):
            ziel = tmp / str(DATA / db.relative_to(stand)).lstrip('/')
            ziel.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
            for side in dateien.BEIWAGEN:
                Path(str(ziel) + side).unlink(missing_ok=True)
            os.replace(db, ziel)
        # Besitz und Rechte schon hier: Scheitert das, ist noch nichts angehalten und nichts getauscht.
        neue_daten = tmp / str(DATA).lstrip('/')
        _halt_setzen(part, neue_daten)
        if part == 'core':
            _fristen_ruhen(neue_daten)
        _fix_owner(part, neue_daten)
        if part == 'core':
            _patienten_rechte(neue_daten)
        gestoppt = True
        for cmd in stop:
            _quiet(cmd)
        if part != 'core':
            angehalten = _anhalten(part)
        _tauschen(quellen, alt, part, behalten)
        fertig = True
    finally:
        if fertig or not (alt.is_dir() and any(alt.iterdir())):
            shutil.rmtree(work, ignore_errors=True)
        else:
            shutil.rmtree(tmp, ignore_errors=True)      # „alt“ bleibt und wird gemeldet (_reste)
        if gestoppt:
            for cmd in start:
                _quiet(cmd)
            _starten(angehalten)
    if part == 'core':
        _quiet(f'{VERTEILEN} verteilen')                     # sagt allen Modulen, dass die Fristen ruhen
    set_status(letzte_wiederherstellung={'ok': True, 'zeit': int(time.time()), 'teil': part, 'snapshot': snapshot[:16]})
    return f'{"Basis" if part == "core" else part}: Daten aus Sicherung {snapshot[:8]} wiederhergestellt.'


def _umfang_zurueck(repo: Repo, snapshot: str, includes: list[str]) -> int:
    """Bytes, die das Zurückholen braucht (Liste der Dateien im Schnappschuss). Unbekannt → 0: die Prüfung darf das Zurückholen nicht verhindern."""
    try:
        aus = repo.ok('ls', '--json', *FILTER, '--recursive', snapshot, *includes, timeout=1800)
    except (Fehler, OSError):
        return 0
    summe = 0
    for zeile in aus.splitlines():
        try:
            d = json.loads(zeile)
        except ValueError:
            continue
        if isinstance(d, dict) and d.get('type') == 'file' and isinstance(d.get('size'), int):
            summe += d['size']
    return summe


def _umbenennen(q: Path, z: Path) -> None:
    """Verschieben; liegt ein Datenordner auf einem eigenen Datenträger, wird kopiert und danach entfernt."""
    try:
        os.rename(q, z)
    except OSError as e:
        if e.errno != errno.EXDEV:
            raise
        shutil.move(str(q), str(z))


def _tauschen(quellen: dict[Path, Path], alt: Path, part: str, behalten: list[str]) -> None:
    """Zurückgeholte Einträge an ihren Platz: Bisheriges nach „alt“ umbenennen, Neues hinein. Alles liegt auf demselben Datenträger, es wird
    nichts kopiert. Scheitert ein Schritt, kommt alles Bisherige an seinen Platz zurück. behalten: Pfade, die nie in der Sicherung sind
    (z. B. Aufnahmen); sie ziehen aus dem bisherigen Ordner um."""
    alt.mkdir(mode=0o700)
    getan: list[tuple[Path, Path | None, bool]] = []    # (Ziel, bisheriger Stand, umgezogen = am Ziel liegt das einzige Exemplar)
    try:
        for n, (dest, src) in enumerate(quellen.items()):
            if not src.is_dir() or src.is_symlink():
                continue
            if dest.is_symlink():
                raise Fehler(f'„{dest}“ ist ein Verweis; es wurde nichts verändert.')
            if not dest.exists():
                dest.mkdir(mode=0o700, parents=True)
                st = src.stat()
                os.chown(dest, st.st_uid, st.st_gid)
                os.chmod(dest, stat.S_IMODE(st.st_mode))
            ablage_alt = alt / str(n)
            ablage_alt.mkdir(mode=0o700)
            namen = {i.name for i in src.iterdir()}
            for item in sorted(src.iterdir()):
                target = dest / item.name
                # Verweise auf oberster Ebene nie zurückspielen: Kopieren folgte ihnen und brächte fremde root-Dateien in den Datenordner.
                # Das Modulverzeichnis beschreibt, was jetzt installiert ist: es bleibt, wie root es zuletzt geschrieben hat.
                if item.name in ('anfragen', 'core.sqlite-wal', 'core.sqlite-shm') or item.is_symlink() or (part == 'core' and target == MODULES) \
                        or not (item.is_dir() or item.is_file()):
                    continue
                if os.path.lexists(target):
                    _umbenennen(target, ablage_alt / item.name)
                    getan.append((target, ablage_alt / item.name, False))
                else:
                    getan.append((target, None, False))
                if dateien.SQLITE.search(item.name):          # Nebendateien der bisherigen Datenbank passen nicht zur zurückgeholten
                    for side in dateien.BEIWAGEN:
                        neben = dest / (item.name + side)
                        if item.name + side not in namen and os.path.lexists(neben):
                            _umbenennen(neben, ablage_alt / neben.name)
                            getan.append((neben, ablage_alt / neben.name, False))
                _umbenennen(item, target)
            for pfad in behalten:
                try:
                    rel = Path(pfad).relative_to(dest)
                except ValueError:
                    continue
                q, z = ablage_alt / rel, dest / rel
                wege = [ablage_alt.joinpath(*rel.parts[:i]) for i in range(1, len(rel.parts))]
                if len(rel.parts) > 1 and os.path.lexists(q) and not os.path.lexists(z) and z.parent.is_dir() and not any(w.is_symlink() for w in wege):
                    _umbenennen(q, z)
                    getan.append((z, q, True))
    except BaseException:
        try:
            # Rückwärts: Umgezogenes geht zuerst zurück in den bisherigen Ordner, erst danach verschwindet der neue. Scheitert ein Schritt, wird
            # nichts Weiteres gelöscht.
            for target, frueher, umgezogen in reversed(getan):
                if umgezogen:
                    _umbenennen(target, frueher)
                    continue
                if target.is_dir() and not target.is_symlink():
                    shutil.rmtree(target)
                elif os.path.lexists(target):
                    target.unlink()
                if frueher is not None:
                    _umbenennen(frueher, target)
        except OSError as e:
            raise Fehler(f'Zurückspielen abgebrochen: {_worte(e).rstrip(".")}. Die bisherigen Daten liegen zum Teil noch unter {alt}.') from None
        for n in alt.iterdir():
            if not any(n.iterdir()):
                n.rmdir()
        raise


def _quiet(cmd: str) -> None:
    try:
        subprocess.run(cmd.split(), capture_output=True, timeout=120)
    except (OSError, subprocess.SubprocessError):
        pass


def _module_units(part: str) -> list[str]:
    """Alle Einheiten eines Moduls, wie sie auf dem Server liegen: eigene Dienste, Weboberfläche und virtuelle Drucker."""
    from . import module as mo
    return mo.unit_names(part) + mo.drucker_names(part)


def _systemctl(*args: str) -> subprocess.CompletedProcess | None:
    try:
        return subprocess.run([SYSTEMCTL, *args], capture_output=True, text=True, timeout=120)
    except (OSError, subprocess.SubprocessError):
        return None


def _anhalten(part: str) -> list[str]:
    """Das Modul ganz anhalten. Liefert die Einheiten, die liefen: nur sie starten danach wieder."""
    units = sorted(_module_units(part), key=lambda n: n.endswith('.service'))      # Zeitgeber und Pfad-Einheiten zuerst
    liefen = [u for u in units if (r := _systemctl('is-active', u)) is not None and r.returncode == 0]
    for u in units:
        _systemctl('stop', u)
    return liefen


def _starten(units: list[str]) -> None:
    for u in reversed(units):                                                     # Dienste vor den Zeitgebern
        _systemctl('start', u)


def _halt_setzen(part: str, wurzel: Path) -> None:
    """Zurückgeholte Daten kennzeichnen, bevor ein Dienst sie sieht: Recall, automatische Terminanrufe und Warteliste wissen nichts von dem, was seit der Sicherung schon
    hinausging. Sie stehen, bis ein Admin bestätigt (Recall::zurueckgeholt, Kalender Sicherungshalt); dann löscht das Programm die Datei."""
    d = wurzel / part
    if part in HALT_TEILE and d.is_dir() and not d.is_symlink():
        f = d / HALT_DATEI
        f.unlink(missing_ok=True)
        _write(f, f'{int(time.time())}\n', 0o600)


def _fristen_ruhen(wurzel: Path) -> None:
    """Mit der Basis kommen auch die Löschfristen von damals zurück, vielleicht kürzere als zuletzt: Bis ein Admin bestätigt, löscht niemand nach Frist."""
    d = wurzel / 'core'
    if d.is_dir() and not d.is_symlink():
        f = d / FRISTEN_RUHEN
        f.unlink(missing_ok=True)
        _write(f, f'{int(time.time())}\n', 0o600)


def fristen_ruhen() -> bool:
    return (DATA / 'core' / FRISTEN_RUHEN).is_file()


def _fix_owner(part: str, wurzel: Path | None = None) -> None:
    """Besitzer der Daten eines Teils; wurzel: noch nicht eingesetzte Daten im Zwischenordner statt des Datenordners."""
    if E('PRAXISHERZ_SICHERUNG_CHOWN', '1') != '1':
        return
    user = 'ph-core' if part == 'core' else f'ph-{part}'
    p = pwd.getpwnam(user)
    if wurzel is None or (wurzel / part).is_dir():
        dateien.besitz_setzen((wurzel or DATA) / part, p.pw_uid, grp.getgrnam(user).gr_gid)
    # Das Modulverzeichnis gehört root (die Basis liest es nur über ihre Gruppe): root-Dienste lesen es sonst nicht mehr (manifest.registry_lesen).
    if part == 'core' and wurzel is None and MODULES.is_file() and not MODULES.is_symlink():
        shutil.chown(MODULES, 'root', user)
        os.chmod(MODULES, 0o640)


def _patienten_rechte(wurzel: Path | None = None) -> None:
    """Verzeichnis nach dem Zurückspielen: Ordner 2750, Datei 0640, ph-core:ph-patienten (Module der Gruppe lesen es); die unterschriebenen
    Auskünfte liest nur die Basis (Ordner 0700, Dateien 0600, ph-core)."""
    base = (wurzel or DATA) / 'patienten'
    if E('PRAXISHERZ_SICHERUNG_CHOWN', '1') != '1' or not base.is_dir() or base.is_symlink():
        return
    try:
        grp.getgrnam('ph-patienten')
        gruppe = 'ph-patienten'
    except KeyError:
        gruppe = 'ph-core'
    shutil.chown(base, 'ph-core', gruppe)
    os.chmod(base, 0o2750)
    for p in base.iterdir():
        if p.is_file() and not p.is_symlink():
            shutil.chown(p, 'ph-core', gruppe)
            os.chmod(p, 0o640)
    auskunft = base / AUSKUNFT
    if auskunft.is_dir() and not auskunft.is_symlink():
        shutil.chown(auskunft, 'ph-core', 'ph-core')
        os.chmod(auskunft, 0o700)
        for p in auskunft.iterdir():
            if p.is_file() and not p.is_symlink():
                shutil.chown(p, 'ph-core', 'ph-core')
                os.chmod(p, 0o600)


def install_ssh_key(text: str) -> None:
    """Privaten SSH-Schlüssel vom Schlüsselblatt als Schlüssel des Netzwerkspeichers (ph-ablage) einsetzen."""
    text = text.strip().replace('\r', '')
    if not re.fullmatch(r'-----BEGIN OPENSSH PRIVATE KEY-----\n[A-Za-z0-9+/=\n]{100,5000}\n-----END OPENSSH PRIVATE KEY-----', text):
        raise Fehler('Das ist kein privater SSH-Schlüssel im OpenSSH-Format.')
    IDENTITY.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
    _write(IDENTITY, text + '\n', 0o600, 'ph-ablage', 'ph-ablage')
    keygen = shutil.which('ssh-keygen')
    if keygen:
        r = subprocess.run([keygen, '-y', '-f', str(IDENTITY)], capture_output=True, text=True, timeout=30)
        if r.returncode != 0:
            raise Fehler('Der SSH-Schlüssel lässt sich nicht lesen (abgeschrieben? Passwort-geschützt?).')
        _write(Path(str(IDENTITY) + '.pub'), r.stdout.strip() + ' ph-ablage\n', 0o644)


def full_restore(ziel: dict, password: str, ssh_key: str | None = None) -> list[str]:
    """Nach einem Totalausfall (installer/install.sh --wiederherstellen): letzte Sicherung vollständig zurückholen.

    ziel: {"art": "lokal", "pfad"} | {"art": "rest", …} | {"art": "ziel", "direkt": <Netzwerkspeicher wie unter Verbindungen>, "ordner"}.
    Zurück kommen /etc/praxisherz, die Datenordner (auch die der Module), Update-Kanal und Zeitplan der Sicherung. Der Installer richtet
    danach nur die Basis ein; Module und echte Drucker installiert er NICHT. Dafür legt diese Funktion den Plan „nacharbeit.json“ ab,
    den nacharbeit() am Ende des Installers abarbeitet (Module wieder installieren, Drucker anlegen, Rest melden).
    Liefert die zurückgeholten Teile.
    """
    if not isinstance(password, str) or not 8 <= len(password.strip()) <= 200:
        raise Fehler('Passwort ungültig.')
    if ziel.get('art') == 'ziel':
        z = {'art': 'ziel', 'id': '', 'direkt': ablage.check_target(ziel.get('direkt')), 'ordner': ablage.remote_dir(str(ziel.get('ordner') or 'praxisherz-sicherung'))}
        if ziel.get('zweit') is True:          # zweite Sicherung auf einem SFTP-Speicher: eigenes Passwort
            z['zweit'] = True
    else:
        z = check_target(ziel)
    if (DATA / 'core' / 'core.sqlite').exists():
        raise Fehler('Auf diesem Server gibt es schon Daten von Praxisherz. Wiederherstellen nur auf einer frischen Installation.')
    ETC.mkdir(mode=0o700, parents=True, exist_ok=True)
    if ssh_key:
        install_ssh_key(ssh_key)
    pwfile = ETC / ('passwort-online' if z['art'] == 's3' or z.get('zweit') else 'passwort')
    _write(pwfile, password.strip() + '\n', 0o600)
    tmp = _arbeitsordner('komplett')
    done = []
    try:
        with Repo(z) as repo:
            repo.ok('snapshots', '--json', timeout=600)
            # Doppelt: Die Daten liegen eine Zeit lang im Zwischenordner und an ihrem Platz.
            zu_wenig = dateien.platz_fehlt(tmp, 2 * _umfang_zurueck(repo, 'latest', [str(PRAXISHERZ_ETC), str(DATA)]))
            if zu_wenig:
                raise Fehler(zu_wenig + ' Bitte die Festplatte dieses Servers vergrößern und erneut versuchen; es wurde noch nichts zurückgeholt.')
            repo.ok('restore', 'latest', *FILTER, '--target', str(tmp), '--exclude', str(QUELLEN))   # Netzwerkordner bleiben draußen (zu groß für den Server)
        stand = tmp / str(STATE / 'stand').lstrip('/')
        if not (stand / 'core' / 'core.sqlite').is_file():
            raise Fehler('In der Sicherung fehlt der Stand der Datenbank der Basis.')
        for src_root, dest_root in ((tmp / str(PRAXISHERZ_ETC).lstrip('/'), PRAXISHERZ_ETC), (tmp / str(DATA).lstrip('/'), DATA)):
            if not src_root.is_dir():
                continue
            for item in sorted(src_root.iterdir()):
                if item.name == 'sicherung' or item.is_symlink():
                    continue
                shutil.copytree(item, dest_root / item.name, dirs_exist_ok=True, symlinks=True) if item.is_dir() else shutil.copy2(item, dest_root / item.name)
                done.append(str(dest_root / item.name))
        for db in _stand_datenbanken(stand):
            dest = DATA / db.relative_to(stand)        # Unterordner bleiben erhalten (stand/<teil>/a/b.sqlite → <teil>/a/b.sqlite)
            dest.parent.mkdir(parents=True, exist_ok=True)
            for side in dateien.BEIWAGEN:
                Path(str(dest) + side).unlink(missing_ok=True)
            shutil.copy2(db, dest)
        # Einstellungen der Sicherung (mit dem gewählten Ziel) und das eingegebene Passwort gelten weiter.
        old = tmp / str(ETC / 'einstellungen.json').lstrip('/')
        settings_now = json.loads(old.read_text(encoding='utf-8')) if old.is_file() else {}
        if z['art'] == 's3':
            settings_now['online'] = {**(settings_now.get('online') or {}), **z, 'seit': int((settings_now.get('online') or {}).get('seit', time.time()))}
        elif z['art'] != 'ziel':
            settings_now['ziel'] = z
        _write(ETC / 'einstellungen.json', settings_now, 0o600)
        # Das jeweils andere Passwort liegt in der Sicherung: beide Sicherungen laufen danach weiter.
        for name in ('passwort', 'passwort-online'):
            alt = tmp / str(ETC / name).lstrip('/')
            if alt.is_file() and not (ETC / name).exists():
                _write(ETC / name, alt.read_text(encoding='utf-8'), 0o600)
        for part in HALT_TEILE:
            _halt_setzen(part, DATA)
        _fristen_ruhen(DATA)
        for part in ('core', 'ablage'):
            if (DATA / part).is_dir():
                _fix_owner(part)
        _patienten_rechte()
        with t2med_geheim.sperre(TARGETS.parent):
            t2med_geheim.uebernehmen(TARGETS.parent, TRESOR, stand / SYSTEM / T2MED_KOPIE[pwfile.name], password.strip())
        _system_zurueck(stand / SYSTEM, settings_now)
    except BaseException:
        pwfile.unlink(missing_ok=True)
        raise
    finally:
        shutil.rmtree(tmp, ignore_errors=True)
    set_status(eingerichtet=int(time.time()), letzte_wiederherstellung={'ok': True, 'zeit': int(time.time()), 'teil': 'alles', 'snapshot': 'latest'})
    return done


def _system_zurueck(ordner: Path, settings_now: dict) -> None:
    """Systemstand aus der Sicherung einsetzen: Update-Kanal, Schalter der Modul-Updates, Zeitplan. Module und Drucker kommen in den Plan
    für nacharbeit() – beim Zurückholen gibt es weder den Druckdienst noch die Modulverwaltung."""
    from . import release, update
    u = _json(ordner / 'update.json')
    if u.get('kanal') in release.CHANNELS and u.get('signatur', 'aus') in update.SIGNATUR:
        _write(DATA / 'update' / 'einstellungen.json', {'kanal': u['kanal'], 'signatur': u.get('signatur', 'aus')}, 0o644)
    m = _json(ordner / 'module.json')
    if m.get('automatisch') is False:
        _write(DATA / 'module' / 'status.json', {**_json(DATA / 'module' / 'status.json'), 'auto': False}, 0o644)
    z = settings_now.get('zeitplan')
    if isinstance(z, dict):
        try:
            _timer_schreiben(schedule())       # sonst gälte bis zur nächsten Änderung wieder „täglich 02:30“
        except (KeyError, TypeError, ValueError, IndexError):
            pass
    rows = [{'id': r['id'], 'name': str(r.get('name') or r['id'])[:80], 'version': r['version'], 'braucht': [b for b in r.get('braucht') or [] if isinstance(b, str)]}
            for r in m.get('module') or [] if isinstance(r, dict) and isinstance(r.get('id'), str) and MODUL_ID.match(r['id'])
            and isinstance(r.get('version'), str) and release.VERSION.match(r['version'])]
    d = _json(ordner / 'drucker.json')
    if rows or d:
        _write(STATE / 'nacharbeit.json', {'zeit': int(time.time()), 'module': rows, 'drucker': d}, 0o600)


OHNE_VERTRAEGE = '0.1.0-beta.19'          # ab hier bringt die Auswertung nur noch den Bund und Baden-Württemberg mit


def nacharbeit() -> dict:
    """Nach full_restore, wenn die Basis eingerichtet ist (Ende von install.sh --wiederherstellen): echte Drucker wieder anlegen und die
    gesicherten Module wieder installieren. Installiert wird nur, wenn mindestens die gesicherte Version angeboten wird (eine ältere
    Programmfassung könnte die neueren Daten beschädigen). Liefert {'erledigt': […], 'offen': […]} in Alltagssprache; wirft nie wegen
    eines einzelnen Moduls oder Druckers."""
    plan = _json(STATE / 'nacharbeit.json')
    done: list[str] = []
    offen: list[str] = []
    fehlend: list[dict] = []
    if not plan:
        return {'erledigt': done, 'offen': offen}
    from . import drucker, release, update
    from . import module as mo
    if t2med_geheim.oeffnen(TARGETS.parent, _json(TARGETS)):
        offen.append('Die Zugangsdaten für T2med lassen sich auf diesem Server nicht entschlüsseln. Bitte unter Einrichtung → T2med neu eintragen und neu anmelden.')
    if settings().get('zeitplan'):
        _timer_schreiben(schedule())
    if isinstance(plan.get('drucker'), dict):
        d, o = drucker.wiederherstellen(plan['drucker'])
        done += d
        offen += o
    rows = [r for r in plan.get('module') or [] if isinstance(r, dict) and MODUL_ID.match(str(r.get('id', ''))) and release.VERSION.match(str(r.get('version', '')))]
    if rows:
        mo.STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
        with open(mo.STATE / '.sperre', 'w') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX)
            try:
                angebot = {a['id']: a for a in mo.check().get('available', []) if isinstance(a, dict)}
            except (mo.Fehler, update.Fehler, release.Fehler, OSError, ValueError, KeyError) as e:
                angebot = {}
                offen.append('Das Angebot an Modulen ließ sich nicht abrufen' + (f' ({e})' if isinstance(e, (mo.Fehler, update.Fehler, release.Fehler)) else '') + '.')
            # Reihenfolge: Module, die ein anderes brauchen, kommen nach diesem dran.
            warten = [r for r in rows if r['id'] not in mo.installed()]
            reihe: list[dict] = []
            while warten:
                bereit = [r for r in warten if not any(b in {w['id'] for w in warten} for b in r.get('braucht') or [])] or warten
                reihe += bereit
                warten = [r for r in warten if r not in bereit]
            for r in reihe:
                mid, name, version = r['id'], r.get('name') or r['id'], r['version']
                # Benutzer anlegen und ihm die zurückgeholten Daten geben – auch wenn das Modul erst später von Hand installiert wird
                # (die Wiederherstellung legt alles als root an; das Modul könnte seine Daten sonst nicht lesen).
                besitz = True
                try:
                    mo.account(mid)
                    if (DATA / mid).is_dir():
                        _fix_owner(mid)
                except (mo.Fehler, OSError, LookupError, subprocess.SubprocessError):
                    besitz = False
                a = angebot.get(mid)
                if not besitz:
                    offen.append(f'Modul „{name}“: Der Benutzer des Moduls ließ sich nicht anlegen. Bitte „sudo bash installer/install.sh“ erneut ausführen '
                                 'und das Modul danach unter Einrichtung → Module installieren.')
                    fehlend.append(r)
                    continue
                if not a or not release.VERSION.match(str(a.get('version', ''))):
                    offen.append(f'Modul „{name}“ (gesichert: Version {version}) wird hier nicht angeboten. Die Daten sind zurückgeholt. Bitte unter '
                                 'Einrichtung → Module installieren, sobald es dort erscheint (Lizenz und Update-Kanal prüfen).')
                    fehlend.append(r)
                    continue
                if release.newer(version, a['version']):
                    offen.append(f'Modul „{name}“: Angeboten wird nur die ältere Version {a["version"]}, gesichert wurde {version}. Bitte NICHT installieren, '
                                 f'bevor mindestens {version} angeboten wird (Einrichtung → Updates: Kanal prüfen) – eine ältere Fassung kann die Daten beschädigen.')
                    fehlend.append(r)
                    continue
                try:
                    mo.install(mid, a['version'])
                    done.append(f'Modul „{name}“ {a["version"]} wieder installiert' + ('.' if a['version'] == version else f' (gesichert war {version}).'))
                except (mo.Fehler, update.Fehler, release.Fehler, OSError, ValueError, KeyError, TypeError, LookupError, subprocess.SubprocessError) as e:
                    grund = str(e) if isinstance(e, (mo.Fehler, update.Fehler, release.Fehler)) else f'Vorgang fehlgeschlagen ({type(e).__name__}).'
                    offen.append(f'Modul „{name}“ ließ sich nicht wieder installieren: {_clean(grund)} Die Daten sind zurückgeholt; bitte unter '
                                 'Einrichtung → Module erneut installieren.')
                    fehlend.append(r)
                finally:
                    mo.set_status(running=None)
            try:
                mo.check()
            except (mo.Fehler, update.Fehler, release.Fehler, OSError, ValueError, KeyError):
                pass
    if any(r['id'] == 'auswertung' and release.newer(OHNE_VERTRAEGE, r['version']) for r in rows) and not (mo.PROGRAMS / 'auswertung' / 'current' / 'pakete' / 'hzv').is_dir() \
            and not any((DATA / 'lizenz' / 'regelpakete-bestand').rglob('*.json')):
        offen.append('Auswertung: Die Regeln der Hausarztverträge und der KV Bayern waren in dieser Sicherung noch nicht enthalten. Bitte unter Einrichtung → '
                     'Verbindungen → „Freischaltung und Forum“ die Zusatzinhalte laden.')
    (STATE / 'nacharbeit.json').unlink(missing_ok=True)
    last = read_status().get('letzte_wiederherstellung') or {}
    set_status(letzte_wiederherstellung={**last, 'erledigt': done[:50], 'offen': offen[:50]},
               module_fehlen={'zeit': int(time.time()), 'module': [{'id': r['id'], 'name': r.get('name') or r['id'], 'version': r['version']} for r in fehlend]})
    return {'erledigt': done, 'offen': offen}


# ---- Export der Einstellungen ------------------------------------------------------------------------------------
def _settings_paths(existing: bool = True) -> list[tuple[Path, str]]:
    """(Pfad, Teil): /etc/praxisherz der Basis und die [backup] settings der Module."""
    out = [(PRAXISHERZ_ETC, 'core')]
    for m in _registry():
        for p in (m.get('backup') or {}).get('settings', []):
            if Path(p).exists() or not existing:
                out.append((Path(p), m['module']['id']))
    return out


USERS_ARC = 'benutzer/core.sqlite'


def clean_exports(max_age: float = EXPORT_HOURS * 3600) -> None:
    d = STATE / 'export'
    for f in d.glob('*.kse') if d.is_dir() else []:
        if f.stat().st_mtime < time.time() - max_age:
            f.unlink(missing_ok=True)
    s = read_status().get('export')
    if s and not (d / str(s.get('datei', ''))).is_file():
        set_status(export=None)


def export_settings(password: str, with_backup_password: bool = False, with_users: bool = True) -> str:
    """Alle Einstellungen (Basis und Module) als eine mit dem Passwort verschlüsselte Datei (Argon2id + XChaCha20-Poly1305)."""
    import io
    import tarfile
    if not isinstance(password, str) or len(password) < 12 or len(password) > 200 or re.search(r'[\x00-\x1f]', password):
        raise Fehler('Passwort: mindestens 12 Zeichen, keine Steuerzeichen.')
    skip = set() if with_backup_password else {str(ETC / 'passwort'), str(ETC / 'passwort-online')}
    skip |= {str(ETC / 'blatt.html'), str(TARGETS.parent / t2med_geheim.DATEI), str(TARGETS.parent / 't2med-zugang.json')}
    buf = io.BytesIO()
    listing = []
    with tarfile.open(fileobj=buf, mode='w:gz') as tar:
        for path, part in _settings_paths():
            for f in [path] if path.is_file() else sorted(x for x in path.rglob('*') if x.is_file() and not x.is_symlink()):
                if str(f) in skip or f.name.endswith(('.neu', '.teil')) or TARGETS.parent / 'zugang' in f.parents:
                    continue
                if f == TARGETS:                         # der Schlüssel dieses Servers gilt anderswo nicht; der Export ist selbst verschlüsselt
                    offen = json.dumps(t2med_geheim.geoeffnet(f.parent), ensure_ascii=False, indent=1).encode()
                    ti = tar.gettarinfo(f, arcname=str(f).lstrip('/'))
                    ti.size = len(offen)
                    tar.addfile(ti, io.BytesIO(offen))
                    listing.append({'pfad': str(f), 'teil': part})
                    continue
                tar.add(f, arcname=str(f).lstrip('/'), recursive=False)
                listing.append({'pfad': str(f), 'teil': part})
        db = DATA / 'core' / 'core.sqlite'
        if with_users and db.is_file():
            # Benutzerkonten, Rechte, Passkeys und Einstellungen der Basis: stimmiger Stand der Datenbank.
            snap = Path(tempfile.mkdtemp(prefix='praxisherz-export-')) / 'core.sqlite'
            try:
                con = sqlite3.connect(f'file:{db}?mode=ro', uri=True, timeout=30)
                try:
                    con.execute('VACUUM INTO ?', (str(snap),))
                finally:
                    con.close()
                tar.add(snap, arcname=USERS_ARC, recursive=False)
                listing.append({'pfad': str(db), 'teil': 'benutzer'})
            finally:
                shutil.rmtree(snap.parent, ignore_errors=True)
        info = json.dumps({'format': 1, 'zeit': int(time.time()), 'dateien': listing, 'mit_sicherungspasswort': with_backup_password,
                           'mit_benutzern': with_users}, ensure_ascii=False).encode()
        ti = tarfile.TarInfo('praxisherz-einstellungen.json')
        ti.size, ti.mtime = len(info), int(time.time())
        tar.addfile(ti, io.BytesIO(info))
    out_dir = STATE / 'export'
    out_dir.mkdir(mode=0o750, parents=True, exist_ok=True)
    if E('PRAXISHERZ_SICHERUNG_CHOWN', '1') == '1':
        shutil.chown(out_dir, 'root', 'ph-core')
    for old in out_dir.glob('*.kse'):
        old.unlink()
    name = time.strftime('praxisherz-einstellungen-%Y%m%d-%H%M%S.kse')
    target = out_dir / name
    r = subprocess.run([TRESOR, 'verschluesseln', str(target)], input=password.encode() + b'\n' + buf.getvalue(), capture_output=True, timeout=300)
    if r.returncode != 0:
        target.unlink(missing_ok=True)
        raise Fehler('Verschlüsseln fehlgeschlagen: ' + _clean(r.stderr.decode(errors='replace').strip()))
    os.chmod(target, 0o640)
    if E('PRAXISHERZ_SICHERUNG_CHOWN', '1') == '1':
        shutil.chown(target, 'root', 'ph-core')
    set_status(export={'datei': name, 'zeit': int(time.time()), 'groesse': target.stat().st_size, 'dateien': len(listing), 'mit_sicherungspasswort': with_backup_password})
    return f'Einstellungen exportiert ({len(listing)} Dateien). Die Datei liegt {EXPORT_HOURS} Stunden zum Herunterladen bereit.'


def _restore_users(src, zwischen: Path) -> None:
    """Datenbank der Basis aus dem Export einsetzen (nach Prüfung). Der Installer startet die Dienste danach neu.
    zwischen: eigener Ordner für die Prüfung; der Ordner der Basis gehört ph-core."""
    tmp = zwischen / 'benutzer.sqlite'
    (DATA / 'core').mkdir(parents=True, exist_ok=True)
    with open(tmp, 'wb') as f:
        shutil.copyfileobj(src, f)
    try:
        con = sqlite3.connect(f'file:{tmp}?mode=ro', uri=True)
        try:
            ok = con.execute('PRAGMA integrity_check').fetchone()[0] == 'ok' and con.execute("SELECT count(*) FROM sqlite_master WHERE name='users'").fetchone()[0] == 1
        finally:
            con.close()
    except sqlite3.DatabaseError:
        ok = False
    if not ok:
        raise Fehler('Die Benutzerdatenbank im Export ist beschädigt.')
    for side in ('-wal', '-shm'):
        (DATA / 'core' / ('core.sqlite' + side)).unlink(missing_ok=True)
    besitz = (pwd.getpwnam('ph-core').pw_uid, grp.getgrnam('ph-core').gr_gid) if E('PRAXISHERZ_SICHERUNG_CHOWN', '1') == '1' else None
    dateien.schreiben(DATA / 'core', 'core.sqlite', tmp, 0o600, besitz)


def _exists(fn, name: str) -> bool:
    try:
        fn(name)
        return True
    except KeyError:
        return False


def import_settings(path: Path, password: str, apply: bool, target: Path | None = None) -> list[str]:
    """Export entschlüsseln und prüfen; mit apply=True die Dateien an ihren Platz zurücklegen, sonst nach target auspacken."""
    import tarfile
    tmp = Path(tempfile.mkdtemp(prefix='praxisherz-import-'))
    try:
        plain = tmp / 'daten.tar.gz'
        r = subprocess.run([TRESOR, 'entschluesseln', str(path), str(plain)], input=password.encode() + b'\n', capture_output=True, timeout=300)
        if r.returncode != 0:
            raise Fehler(_clean(r.stderr.decode(errors='replace').strip()) or 'Entschlüsseln fehlgeschlagen.')
        # Nur /etc/praxisherz und die angemeldeten Einstellungen der hier installierten Module – nichts sonst unter /var/lib.
        allowed = [str(PRAXISHERZ_ETC).lstrip('/')] + [str(p).lstrip('/') for p, part in _settings_paths(existing=False) if part != 'core']
        done = []
        with tarfile.open(plain, 'r:gz') as tar:
            members = tar.getmembers()
            for m in members:
                n = m.name
                if n in ('praxisherz-einstellungen.json', USERS_ARC) and m.isfile():
                    continue
                if not m.isfile() or n.startswith('/') or '..' in n.split('/') or not any(n == a or n.startswith(a.rstrip('/') + '/') for a in allowed):
                    raise Fehler(f'Unerwarteter Eintrag in der Datei: {n[:80]}')
            dest_root = Path('/') if apply else target
            if dest_root is None:
                raise Fehler('Zielordner fehlt.')
            # Mit Sperre: Der minütliche Lauf der Verbindungen darf nicht zwischen neuer Konfiguration und altem Chiffrat dazwischenkommen.
            with t2med_geheim.sperre(TARGETS.parent) if apply else contextlib.nullcontext():
                for m in members:
                    if m.name == 'praxisherz-einstellungen.json' and apply:
                        continue
                    if m.name == USERS_ARC and apply:
                        _restore_users(tar.extractfile(m), tmp)
                        done.append(str(DATA / 'core' / 'core.sqlite'))
                        continue
                    dest = (dest_root / m.name)
                    dest.parent.mkdir(parents=True, exist_ok=True)
                    besitz = None
                    if apply and E('PRAXISHERZ_SICHERUNG_CHOWN', '1') == '1':
                        # Nach Namen, nicht nach Nummer: Auf einer neuen VM haben die Benutzer andere Nummern.
                        user = m.uname if m.uname and _exists(pwd.getpwnam, m.uname) else 'root'
                        group = m.gname if m.gname and _exists(grp.getgrnam, m.gname) else 'root'
                        besitz = (pwd.getpwnam(user).pw_uid, grp.getgrnam(group).gr_gid)
                    dateien.schreiben(dest.parent, dest.name, tar.extractfile(m), m.mode & 0o777, besitz)
                    done.append('/' + m.name)
                if apply and any(Path(n).name in ('fristen.json', 'core.sqlite') for n in done):
                    _fristen_ruhen(DATA)                                              # auch hier vielleicht kürzere Löschfristen als zuletzt
                if apply and str(TARGETS) in done:
                    (TARGETS.parent / t2med_geheim.DATEI).unlink(missing_ok=True)      # es gilt nur, was im Export steht
                    t2med_geheim.umstellen(TARGETS.parent)
        return done
    finally:
        shutil.rmtree(tmp, ignore_errors=True)


# ---- Anfragen des Webinterfaces ----------------------------------------------------------------------------------
STOP = {'core': ['systemctl stop praxisherz-patienten.path praxisherz-recall.timer praxisherz-entfernung.path praxisherz-entfernung.timer praxisherz-core-php.service '
                 'praxisherz-patienten.service praxisherz-recall.service praxisherz-entfernung.service']}
START = {'core': ['systemctl start praxisherz-core-php.service praxisherz-patienten.path praxisherz-recall.timer praxisherz-entfernung.path praxisherz-entfernung.timer']}


def handle() -> None:
    uid = app_uid()
    try:
        fd = os.open(REQUEST, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    except OSError:
        return
    try:
        info = os.fstat(fd)
        raw = os.read(fd, 16385) if stat.S_ISREG(info.st_mode) and info.st_size <= 16384 and (uid < 0 or info.st_uid == uid) else None
    finally:
        os.close(fd)
        REQUEST.unlink(missing_ok=True)
    try:
        req = json.loads(raw) if raw else None
        if not isinstance(req, dict):
            raise Fehler('Anfrage ungültig.')
        set_status(laeuft=str(req.get('action'))[:20])
        msg = dispatch(req)
        set_status(laeuft='', letzte={'ok': True, 'meldung': msg, 'zeit': int(time.time())})
    except (Fehler, ablage.Fehler, ValueError, TypeError, KeyError, OSError, sqlite3.Error, subprocess.SubprocessError) as e:
        msg = str(e) if isinstance(e, (Fehler, ablage.Fehler)) else 'Vorgang fehlgeschlagen.'
        set_status(laeuft='', letzte={'ok': False, 'meldung': _clean(msg), 'zeit': int(time.time())})


def dispatch(req: dict) -> str:
    a = req.get('action')
    if a == 'einrichten':
        return setup(req.get('ziel'), str(req.get('praxis', ''))[:80])
    if a == 'jetzt':
        r = backup()
        snapshots()
        online = '' if not settings().get('online') else ' Onlinespeicher: Fehler, siehe unten.' if online_problem() else ' Auch im Onlinespeicher.'
        return f'Gesichert ({r["bytes"] // 1048576} MB geprüft, {r["neu"] // 1048576} MB neu).' + online
    if a == 'pruefen':
        return check('5%' if req.get('lesen') is True else None)
    if a == 'probe':
        return probe()
    if a == 'aufraeumen':
        return forget()
    if a == 'aufbewahren':
        keep = req.get('aufbewahren')
        if not isinstance(keep, dict) or set(keep) != set(KEEP_DEFAULT) or not all(isinstance(v, int) and 0 <= v <= 1000 for v in keep.values()) or not any(keep.values()):
            raise Fehler('Aufbewahrung ungültig.')
        _write(ETC / 'einstellungen.json', {**settings(), 'aufbewahren': keep}, 0o600)
        set_status()   # die Seite zeigt die gespeicherten Zahlen
        return 'Aufbewahrung gespeichert.'
    if a == 'umfang':
        wahl = req.get('umfang')
        erlaubt = {m['module']['id']: {o['id'] for o in (m.get('backup') or {}).get('optional', [])} for m in _registry()}
        gut = isinstance(wahl, dict) and all(mid in erlaubt and isinstance(w, dict) and set(w) <= erlaubt[mid] and all(isinstance(v, bool) for v in w.values())
                                             for mid, w in wahl.items())
        if not gut:
            raise Fehler('Umfang ungültig.')
        if 'netzordner' in req:
            netzordner_setzen(req['netzordner'])
        _write(ETC / 'einstellungen.json', {**settings(), 'umfang': wahl}, 0o600)
        set_status()
        return 'Umfang gespeichert. Er gilt ab der nächsten Sicherung.'
    if a == 'netz-zurueck':
        return netzordner_zurueck(str(req.get('id', '')))
    if a == 'nas-schnappschuesse':
        _write(ETC / 'einstellungen.json', {**settings(), 'nas_schnappschuesse': req.get('bestaetigt') is True}, 0o600)
        return 'Gespeichert.'
    if a == 'zeitplan':
        return set_schedule(req.get('zeitplan'))
    if a == 'mail-an':
        return set_recipients(req.get('an'))
    if a == 'online-einrichten':
        return online_setup(req.get('online'), str(req.get('praxis', ''))[:80])
    if a == 'online-entfernen':
        return online_remove()
    if a == 'online-pruefen':
        return online_care()
    if a == 'blatt-neu':
        return new_sheet(str(req.get('praxis', ''))[:80])
    if a == 'blatt-gedruckt':
        (STATE / 'blatt.html').unlink(missing_ok=True)
        WARTUNG_HINWEIS.unlink(missing_ok=True)    # Wartungspasswort steht jetzt auf dem Ausdruck, nicht mehr am Bildschirm
        return 'Schlüsselblatt entfernt. Das Passwort steht nur noch auf dem Ausdruck und auf dem Server (nur root).'
    if a == 'wiederherstellen':
        part = str(req.get('teil', ''))
        if part != 'core' and not re.fullmatch(r'[a-z][a-z0-9-]{1,28}', part):
            raise Fehler('Teil ungültig.')
        return restore_part(str(req.get('snapshot', '')), part, STOP.get(part, []), START.get(part, []))
    if a == 'reste-loeschen':
        return reste_loeschen()
    if a == 'export':
        return export_settings(str(req.get('passwort', '')), req.get('mit_sicherungspasswort') is True, req.get('mit_benutzern', True) is not False)
    if a == 'export-loeschen':
        clean_exports(-1)
        return 'Export-Datei gelöscht.'
    if a == 'schnappschuesse':
        return f'{len(snapshots())} Sicherungen vorhanden.'
    raise Fehler('Anfrage ungültig.')
