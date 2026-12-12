"""Modulverwaltung der Basis (root-Dienst, Aufruf über core/bin/praxisherz-module). Konzept: docs/ARCHITEKTUR.md, „Module“.

Quellen eines Moduls:
- mitgeliefert: im Release der Basis unter /opt/praxisherz/core/current/modules/<id>/ (ohne das Beispielmodul),
- GitHub: Releases „<id>-v<version>“ derselben Quelle wie die Updates der Basis (Signatur wie dort, siehe update.py).

Installieren bzw. Aktualisieren:
 1. Modulordner holen (Kopie bzw. Download mit Prüfung jeder Datei), module.toml prüfen, Schnittstelle (core_api) prüfen.
 2. Beim Aktualisieren: kein Vorgang, solange hooks.busy „beschäftigt“ meldet; Daten-Schnappschuss des Datenordners.
 3. Ubuntu-Pakete aus [system] packages installieren, Systembenutzer ph-<id>, Datenordner (0700) und Socket-Ordner anlegen.
 4. Programm nach /opt/praxisherz/<id>/releases/<version>/<id>/ (nur root beschreibbar), Verweis „current“ atomar umsetzen.
 5. FastCGI-Module: eigene php-fpm-Instanz als ph-<id> (Dienst praxisherz-<id>-php.service, gehärtet wie die Basis).
    Eigene Dienste des Moduls aus <modul>/systemd/<name> (nur mit User=ph-<id>).
 6. Modulverzeichnis, nginx, AppArmor, Verbindungen und virtuelle Drucker neu schreiben (praxisherz-web module).
    Paketdienste aus [system] disables abschalten (maskieren); Austauschordner ([[exchange]]) anlegen, sobald beide Module
    einander anmelden (root, 0770, ACL nur für die beiden Modulbenutzer), und die Dienste beider Module neu starten.
 7. Haken install bzw. update als ph-<id>, Dienste starten, hooks.health binnen 60 Sekunden.
 8. Bei Fehler: alter Verweis und Daten-Schnappschuss zurück (Aktualisieren) bzw. Modul wieder entfernen (Erstinstallation).
Entfernen: hooks.remove, Dienste und Einheiten entfernen, Programm löschen; Daten und Benutzer nur auf ausdrücklichen Wunsch.
Haken laufen nie als root.
"""
from __future__ import annotations

import errno
import fcntl
import glob
import json
import os
import pwd
import re
import shutil
import stat
import subprocess
import time
import tomllib
from pathlib import Path

from . import manifest, release, update

E = os.environ.get
STATE = Path(E('PRAXISHERZ_MODULE_STATE', '/var/lib/praxisherz/module'))
REQUEST = Path(E('PRAXISHERZ_MODULE_REQUEST', '/var/lib/praxisherz/core/anfragen/module.json'))
PROGRAMS = Path(E('PRAXISHERZ_MODULE_PROGRAMME', '/opt/praxisherz'))
BUNDLED = Path(E('PRAXISHERZ_MODULE_MITGELIEFERT', '/opt/praxisherz/core/current/modules'))
DATA = Path(E('PRAXISHERZ_MODULE_DATEN', '/var/lib/praxisherz'))
ETC = Path(E('PRAXISHERZ_MODULE_ETC', '/etc/praxisherz/module'))
UNITS = Path(E('PRAXISHERZ_MODULE_UNITS', '/etc/systemd/system'))
TMPFILES = Path(E('PRAXISHERZ_MODULE_TMPFILES', '/etc/tmpfiles.d'))
RUN = Path(E('PRAXISHERZ_MODULE_RUN', '/run/praxisherz'))
SPOOL = Path(E('PRAXISHERZ_MODULE_SPOOL', '/var/spool/praxisherz/ablage'))
NACHRICHTEN_SPOOL = Path(E('PRAXISHERZ_MODULE_NACHRICHTEN', '/var/spool/praxisherz/nachrichten'))
EXCHANGE = Path(E('PRAXISHERZ_MODULE_AUSTAUSCH', manifest.EXCHANGE_BASE))
SETFACL = E('PRAXISHERZ_MODULE_SETFACL', '/usr/bin/setfacl')
WEB = E('PRAXISHERZ_MODULE_WEB', str(Path(__file__).resolve().parents[2] / 'bin' / 'praxisherz-web'))
SYSTEMCTL = E('PRAXISHERZ_MODULE_SYSTEMCTL', '/usr/bin/systemctl')
APT = E('PRAXISHERZ_MODULE_APT', '/usr/bin/apt-get')
RUNUSER = E('PRAXISHERZ_MODULE_RUNUSER', '/usr/sbin/runuser')
PHPFPM = E('PRAXISHERZ_MODULE_PHPFPM', '')
OWNER = E('PRAXISHERZ_MODULE_OWNER', '')          # nur Tests: Eigentümer statt ph-<id> (ohne root)
HEALTH_SECONDS = int(E('PRAXISHERZ_MODULE_HEALTH_SECONDS', '60'))
SYSTEMD_RUN = Path(E('PRAXISHERZ_SYSTEMD_RUN', '/run/systemd/system'))
KEEP_RELEASES = 3
KEEP_SNAPSHOTS = 3
# beispiel: nur für Tests, nie installierbar; unterschrift (jetzt signatur) und sumup (jetzt kasse): die alten GitHub-Releases werden nicht mehr angeboten
EXCLUDED = frozenset({'beispiel', 'unterschrift', 'sumup'})
ID = re.compile(r'^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$')
UNIT_NAME = re.compile(r'^praxisherz-[a-z0-9-]+\.(service|timer|path|socket)$')


class Fehler(Exception):
    pass


def without_systemd() -> bool:
    return E('PRAXISHERZ_OHNE_SYSTEMD') == '1' or not SYSTEMD_RUN.is_dir()


# ---- Protokoll und Status ----------------------------------------------------------------------------------------
def read_status() -> dict:
    try:
        data = json.loads((STATE / 'status.json').read_text(encoding='utf-8'))
        return data if isinstance(data, dict) else {}
    except (OSError, ValueError):
        return {}


def set_status(**changes) -> dict:
    s = read_status()
    s.update(changes)
    s['time'] = int(time.time())
    update._write_json(STATE / 'status.json', s)
    return s


def auto_enabled() -> bool:
    return read_status().get('auto') is not False


def auto_update() -> list[str]:
    """Module mit neuerer Version selbst aktualisieren (nachts über praxisherz-module-auto.service, außer abgeschaltet).
    Der Aufrufer braucht Schreibrechte auf /etc, /usr und /opt: nie aus einem Dienst mit ProtectSystem aufrufen.
    Ein beschäftigtes Modul (Haken busy) wird übersprungen und am nächsten Tag erneut versucht."""
    if not auto_enabled():
        return []
    done: list[str] = []
    STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    with open(STATE / '.sperre', 'w') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        for row in read_status().get('installed', []):
            up = row.get('update') if isinstance(row, dict) else None
            if not up:
                continue
            mid = row['id']
            try:
                msg = install(mid, up['version'])
                log(f'{mid}: automatisch aktualisiert.')
                set_status(running=None, last={'ok': True, 'message': 'Automatisch: ' + msg[:380], 'time': int(time.time())})
                done.append(mid)
            except (Fehler, update.Fehler, release.Fehler, OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError) as e:
                msg = str(e) if isinstance(e, (Fehler, update.Fehler, release.Fehler)) else f'Vorgang fehlgeschlagen ({type(e).__name__}).'
                log(f'{mid}: automatische Aktualisierung abgebrochen: {msg}')
                set_status(running=None, last={'ok': False, 'message': f'Automatisch, {mid}: {msg}'[:400], 'time': int(time.time())})
        if done:
            check()
    return done


def nachziehen(alle: bool = False) -> dict:
    """Installierte Module auf die mitgelieferte Fassung bringen – nach dem Umzug der internen Namen (alle=True, Installer) oder,
    wenn eine installierte Fassung ungültig geworden ist (jeder Lauf des Installers; z. B. Reste eines abgebrochenen Umzugs).

    Die alten Fassungen sind nach dem Umzug für die Prüfung ungültig (alte Benutzer-, Dienst- und Dateinamen), deshalb geht
    es hier über die Ordner unter /opt/praxisherz, nicht über installed(). Das Modulverzeichnis (nginx, AppArmor, Drucker) wird
    erst am Ende einmal geschrieben, weil es alle Module zugleich prüft und während der Erneuerung noch ungültige enthalten kann.
    Module, die in einem anderen aufgegangen sind (ERSETZT), werden nur entfernt (Daten bleiben).
    Liefert {'erneuert': [ids], 'entfernt': [ids], 'fehler': {id: Meldung}}."""
    done: list[str] = []
    weg: list[str] = []
    fehler: dict[str, str] = {}
    ersetzt = {alt for alte in ERSETZT.values() for alt in alte}
    STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    with open(STATE / '.sperre', 'w') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        gueltig = installed()
        for mid in installed_ids():
            if mid in ersetzt:
                if mid not in gueltig:
                    _remove(mid, None, delete_data=False, run_hook=False, registrieren=False)
                    log(f'{mid}: entfernt (in einem anderen Modul aufgegangen, alte Fassung ungültig); Daten bleiben unter {DATA / mid}.')
                    weg.append(mid)
                continue
            if not alle and mid in gueltig:
                continue
            try:
                msg = install(mid, erneuern=True)
                log(f'{mid}: erneuert.')
                set_status(running=None, last={'ok': True, 'message': 'Erneuert: ' + msg[:380], 'time': int(time.time())})
                done.append(mid)
            except (Fehler, update.Fehler, release.Fehler, OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError) as e:
                msg = str(e) if isinstance(e, (Fehler, update.Fehler, release.Fehler)) else f'Vorgang fehlgeschlagen ({type(e).__name__}).'
                log(f'{mid}: Erneuern abgebrochen: {msg}')
                set_status(running=None, last={'ok': False, 'message': f'Erneuern, {mid}: {msg}'[:400], 'time': int(time.time())})
                fehler[mid] = msg
        if done or weg or alle:
            try:
                register()
            except Fehler as e:
                log(f'Modulverzeichnis nach dem Erneuern: {e}')
                fehler.setdefault('modulverzeichnis', str(e))
            try:
                check()
            except (Fehler, update.Fehler, release.Fehler, OSError, ValueError, KeyError, TypeError):
                pass
    return {'erneuert': done, 'entfernt': weg, 'fehler': fehler}


def log(line: str) -> None:
    STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    path = STATE / 'module.log'
    with open(path, 'a', encoding='utf-8') as f:
        f.write(time.strftime('%Y-%m-%d %H:%M:%S ') + re.sub(r'[\x00-\x08\x0b-\x1f\x7f]', '', line)[:500] + '\n')
    os.chmod(path, 0o644)
    if path.stat().st_size > 262144:
        lines = path.read_text(encoding='utf-8', errors='replace').splitlines()[-500:]
        path.write_text('\n'.join(lines) + '\n', encoding='utf-8')


def _run(cmd: list[str], timeout: int = 600, env: dict | None = None, cwd: str | None = None) -> subprocess.CompletedProcess:
    try:
        return subprocess.run(cmd, capture_output=True, text=True, timeout=timeout, env=env, cwd=cwd)
    except (OSError, subprocess.SubprocessError) as e:
        return subprocess.CompletedProcess(cmd, 127, '', str(e)[:300])


def _systemctl(*args: str) -> subprocess.CompletedProcess | None:
    if without_systemd():
        return None
    return _run([SYSTEMCTL, *args], timeout=120)


# ---- Bestand und Angebot -----------------------------------------------------------------------------------------
def installed() -> dict[str, dict]:
    """Installierte Module: id → geprüfte Beschreibung (aus /opt/praxisherz/<id>/current)."""
    out = {}
    for folder in manifest.installed_folders(PROGRAMS):
        try:
            m = manifest.check_folder(folder)
        except manifest.Invalid:
            continue
        out[m['module']['id']] = m
    return out


def installed_ids() -> list[str]:
    """IDs aller Modulordner unter /opt/praxisherz mit einer Fassung in „current“ – auch solche, deren module.toml die Prüfung
    nicht mehr besteht (nach dem Umzug der Namen oder nach einem Abbruch)."""
    return [p.parent.name for p in manifest.installed_folders(PROGRAMS)]


def alte_fassung(mid: str) -> str | None:
    """Version der installierten Fassung ohne Prüfung des Manifests (nur [module].version lesen); None, wenn nichts installiert ist.
    „unbekannt“, wenn module.toml nicht lesbar ist – der Ordner wird dann trotzdem als installiert behandelt."""
    path = PROGRAMS / mid / 'current' / 'module.toml'
    if not path.is_file():
        return None
    try:
        with open(path, 'rb') as f:
            data = tomllib.load(f)
        version = data['module']['version']
        return version if isinstance(version, str) and release.VERSION.match(version) else 'unbekannt'
    except (OSError, ValueError, KeyError, TypeError, tomllib.TOMLDecodeError):
        return 'unbekannt'


def bundled() -> dict[str, dict]:
    """Mit der Basis mitgelieferte Module: id → geprüfte Beschreibung."""
    out = {}
    if not BUNDLED.is_dir():
        return out
    for folder in sorted(BUNDLED.iterdir()):
        if folder.name in EXCLUDED or folder.is_symlink() or not folder.is_dir() or not (folder / 'module.toml').is_file():
            continue
        try:
            m = manifest.check_folder(folder)
        except manifest.Invalid:
            continue
        out[m['module']['id']] = m
    return out


def _summary(m: dict) -> dict:
    return {'id': m['module']['id'], 'name': m['module']['name'], 'version': m['module']['version'], 'description': m['module'].get('description') or '',
            'path': (m.get('web') or {}).get('path'), 'core_api': m['module']['core_api'], 'requires': m['module'].get('requires', [])}


def check() -> dict:
    """Angebot ermitteln (mitgeliefert und GitHub) und mit dem Bestand für das Webinterface ablegen."""
    have = installed()
    offer: dict[str, dict] = {}
    for mid, m in bundled().items():
        offer[mid] = {**_summary(m), 'source': 'mitgeliefert', 'signed': None}
    error = None
    try:
        sig = '.manifest.json.sig'
        for r in update.source().releases():
            mid = r['part']
            if mid == 'core' or mid in EXCLUDED or not ID.match(mid) or (r['prerelease'] and update.channel() != 'beta'):
                continue
            signed = any(a.endswith(sig) for a in r['assets'])
            if not signed and not update.allow_unsigned(r['prerelease']):
                continue
            known = offer.get(mid)
            try:
                if known and not release.newer(r['version'], known['version']):
                    continue
            except release.Fehler:
                continue
            base = known or {'id': mid, 'name': (have.get(mid) or {}).get('module', {}).get('name', mid), 'description': '', 'path': None, 'core_api': None, 'requires': []}
            offer[mid] = {**base, 'version': r['version'], 'source': 'github', 'signed': signed}
    except (update.Fehler, OSError, ValueError, KeyError, TypeError) as e:
        error = str(e)[:200]
    rows = []
    for mid, m in sorted(have.items()):
        o = offer.get(mid)
        newer = o if o and release.newer(o['version'], m['module']['version']) else None
        rows.append({**_summary(m), 'update': {'version': newer['version'], 'source': newer['source'], 'signed': newer['signed']} if newer else None,
                     'releases': local_releases(mid)})
    available = [o for mid, o in sorted(offer.items()) if mid not in have]
    try:
        ensure_running()
        if 'dokumente' in have:
            fax_telefonbuch_uebergeben('dokumente')
        states = service_states()
        for r in rows:
            r['dienste'] = states.get(r['id'], [])
    except (OSError, subprocess.SubprocessError):
        pass
    return set_status(installed=rows, available=available, checked_at=int(time.time()), error=error)


def local_releases(mid: str) -> list[str]:
    folder = PROGRAMS / mid / 'releases'
    out = [p.name for p in folder.iterdir() if p.is_dir() and not p.is_symlink() and release.VERSION.match(p.name)] if folder.is_dir() else []
    return sorted(out, key=release.parse_version)


# ---- Bausteine ---------------------------------------------------------------------------------------------------
def fetch(mid: str, version: str | None, current: str | None, work: Path) -> tuple[Path, str]:
    """Modulordner nach work holen; liefert (Ordner, Herkunft). Ohne version: mitgelieferte Fassung, sonst die neueste."""
    shutil.rmtree(work, ignore_errors=True)
    work.mkdir(mode=0o700, parents=True)
    b = bundled().get(mid)
    if b and (version is None or version == b['module']['version']):
        target = work / mid
        shutil.copytree(BUNDLED / mid, target, symlinks=True)
        return target, 'mitgeliefert'
    if version is None:
        st = check()
        offers = [o for o in st.get('available', []) if o['id'] == mid] + [r['update'] for r in st.get('installed', []) if r['id'] == mid and r.get('update')]
        if not offers:
            raise Fehler(f'Modul „{mid}“ ist weder mitgeliefert noch als Release verfügbar.')
        version = offers[0]['version']
        if b and version == b['module']['version']:
            return fetch(mid, version, current, work)
    signed = update.fetch_release(mid, version, current, work / 'release')
    folder = work / 'release' / 'modules' / mid
    if not (folder / 'module.toml').is_file():
        raise Fehler('Release enthält das Modul nicht (modules/<id>/ fehlt).')
    log(f'{mid} {version}: ' + ('Signatur, Manifest und alle Dateien geprüft.' if signed else 'OHNE Signatur (zugelassen); Manifest und alle Dateien geprüft.'))
    return folder, 'github'


def validate(folder: Path, mid: str) -> dict:
    try:
        m = manifest.check_folder(folder)
    except manifest.Invalid as e:
        raise Fehler('module.toml ungültig: ' + '; '.join(e.errors)[:400]) from None
    if m['module']['id'] != mid:
        raise Fehler(f'Ordner enthält „{m["module"]["id"]}“, nicht „{mid}“.')
    if mid in EXCLUDED:
        raise Fehler('Das Beispielmodul ist nur für Tests.')
    for name in m['system']['services']:
        unit = folder / 'systemd' / name
        if not unit.is_file() or unit.is_symlink():
            raise Fehler(f'Dienst {name}: Datei systemd/{name} fehlt im Modul.')
        text = unit.read_text(encoding='utf-8')
        users = re.findall(r'(?m)^\s*User\s*=\s*(\S+)\s*$', text)
        if name.endswith('.service') and users != [f'ph-{mid}']:
            raise Fehler(f'Dienst {name}: muss genau „User=ph-{mid}“ enthalten.')
        if re.search(r'(?m)^\s*(Group|SupplementaryGroups|DynamicUser|PermissionsStartOnly|AmbientCapabilities)\s*=', text) or '+/' in text or '!/' in text:
            raise Fehler(f'Dienst {name}: Gruppen, Rechte und Befehle mit Vorrechten sind nicht erlaubt.')
        # Befehle: nur in Diensten, nur mit vollem Pfad und höchstens „-“ davor (systemd führt „+“, „!“ auch kombiniert und ohne Pfad als root aus).
        ganz = re.sub(r'\\\r?\n', ' ', text)
        for befehle in re.findall(r'(?m)^\s*Exec[A-Za-z]*\s*=(.*)$', ganz):
            if not name.endswith('.service'):
                raise Fehler(f'Dienst {name}: Befehle sind nur in .service-Dateien erlaubt.')
            for befehl in re.split(r'\s;\s', befehle):
                if befehl.strip() and not re.match(r'^\s*-?/[^\s]', befehl):
                    raise Fehler(f'Dienst {name}: Befehle brauchen den vollen Pfad und dürfen keine Vorrechte anfordern.')
        # Auslöser (.path, .timer, .socket) starten nur Dienste dieses Moduls.
        for ziel in re.findall(r'(?m)^\s*(?:Unit|Service)\s*=\s*(.*?)\s*$', text):
            if ziel not in m['system']['services']:
                raise Fehler(f'Dienst {name}: darf nur Dienste des eigenen Moduls auslösen.')
    return m


def packages(m: dict) -> None:
    wanted = m['system']['packages']
    if not wanted or not APT:
        return
    missing = []
    for p in wanted:
        r = _run(['/usr/bin/dpkg-query', '-W', '-f=${Status}', p], timeout=30)
        if r.returncode != 0 or 'install ok installed' not in r.stdout:
            missing.append(p)
    if not missing:
        return
    log(f'{m["module"]["id"]}: Pakete installieren: {" ".join(missing)}')
    env = {**os.environ, 'DEBIAN_FRONTEND': 'noninteractive'}
    r = _run([APT, 'install', '-y', '-q', '--no-install-recommends', *missing], timeout=1800, env=env)
    if r.returncode != 0:
        _run([APT, 'update', '-q'], timeout=600, env=env)
        r = _run([APT, 'install', '-y', '-q', '--no-install-recommends', *missing], timeout=1800, env=env)
    if r.returncode != 0:
        raise Fehler('Pakete ließen sich nicht installieren: ' + (r.stderr or r.stdout).strip()[-200:])


def owner(mid: str) -> str:
    return OWNER or f'ph-{mid}'


def account(mid: str) -> None:
    """Systembenutzer, Datenordner (0700) und Socket-Ordner (0750, Gruppe www-data) des Moduls."""
    user = owner(mid)
    data = DATA / mid
    if not OWNER:
        try:
            pwd.getpwnam(user)
        except KeyError:
            r = _run(['/usr/sbin/useradd', '--system', '--home-dir', str(data), '--no-create-home', '--shell', '/usr/sbin/nologin', '--user-group', user], timeout=60)
            if r.returncode != 0:
                raise Fehler(f'Benutzer {user} ließ sich nicht anlegen: ' + r.stderr.strip()[:200]) from None
    data.mkdir(mode=0o700, parents=True, exist_ok=True)
    if data.is_symlink():
        raise Fehler('Datenordner ist ein Verweis.')
    os.chmod(data, 0o700)
    if os.geteuid() == 0:
        shutil.chown(data, user, user)
    (TMPFILES).mkdir(parents=True, exist_ok=True)
    web_group = 'www-data' if not OWNER else user
    _write(TMPFILES / f'praxisherz-{mid}.conf', f'# Praxisherz, Modul {mid}: Socket-Ordner (nur das Modul und nginx).\nd {RUN}/{mid} 0750 {user} {web_group} -\n', 0o644)
    run = RUN / mid
    run.mkdir(mode=0o750, parents=True, exist_ok=True)
    os.chmod(run, 0o750)
    if os.geteuid() == 0:
        shutil.chown(run, user, web_group)


def _write(path: Path, text: str, mode: int) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    tmp = path.with_name('.' + path.name + '.neu')
    fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, mode)
    with os.fdopen(fd, 'w', encoding='utf-8') as f:
        f.write(text)
    os.chmod(tmp, mode)
    os.replace(tmp, path)


def deploy(folder: Path, m: dict) -> Path:
    """Programm in den Versionsordner kopieren (nur root beschreibbar) und „current“ atomar umsetzen. Liefert den alten Ziel-Ordner."""
    mid, version = m['module']['id'], m['module']['version']
    base = PROGRAMS / mid
    (base / 'releases').mkdir(mode=0o755, parents=True, exist_ok=True)
    target = base / 'releases' / version
    tmp = base / 'releases' / f'.neu-{version}-{time.time_ns()}'
    shutil.copytree(folder, tmp / mid, symlinks=False)
    for root, dirs, files in os.walk(tmp):
        for n in dirs:
            os.chmod(os.path.join(root, n), 0o755)
        for n in files:
            p = os.path.join(root, n)
            os.chmod(p, 0o755 if os.stat(p).st_mode & 0o100 else 0o644)
        if os.geteuid() == 0:
            for n in dirs + files:
                os.lchown(os.path.join(root, n), 0, 0)
    os.chmod(tmp, 0o755)
    previous = (base / 'current').resolve() if (base / 'current').is_symlink() else None
    if target.exists():
        # Nur nach einem abgebrochenen früheren Versuch: „current“ zeigt nie hierher (nur neuere Versionen werden eingesetzt).
        shutil.rmtree(target)
    tmp.rename(target)
    link = base / '.current.neu'
    link.unlink(missing_ok=True)
    link.symlink_to(f'releases/{version}/{mid}')
    os.replace(link, base / 'current')
    return previous


def _switch(mid: str, target: Path) -> None:
    base = PROGRAMS / mid
    link = base / '.current.neu'
    link.unlink(missing_ok=True)
    link.symlink_to(os.path.relpath(target, base))
    os.replace(link, base / 'current')


def cleanup(mid: str) -> None:
    keep = set(local_releases(mid)[-KEEP_RELEASES:])
    current = (PROGRAMS / mid / 'current').resolve()
    for p in (PROGRAMS / mid / 'releases').iterdir():
        if p.name.startswith('.') or (p.name not in keep and current.parent != p):
            shutil.rmtree(p, ignore_errors=True)


def phpfpm_binary() -> str:
    if PHPFPM:
        return PHPFPM
    found = sorted(glob.glob('/usr/sbin/php-fpm[0-9]*.[0-9]*'), key=lambda p: [int(x) for x in re.findall(r'\d+', p)])
    if not found:
        raise Fehler('php-fpm ist nicht installiert.')
    return found[-1]


def fpm_conf(m: dict) -> str:
    mid = m['module']['id']
    readable = [*(x['path'] + '/' for x in m.get('exchange', [])),
                f'/opt/praxisherz/{mid}/', f'/var/lib/praxisherz/{mid}/', '/opt/praxisherz/core/', f'/etc/praxisherz/verbindungen/module/{mid}.json',
                f'/etc/praxisherz/verbindungen/zugang/{mid}.json',
                f'/etc/praxisherz/schluessel/{mid}.key', '/var/lib/praxisherz/drucker/status.json', f'/var/spool/praxisherz/ablage/{mid}/',
                f'/var/spool/praxisherz/nachrichten/{mid}/', f'/var/spool/praxisherz/ki/{mid}/',
                f'/var/spool/praxisherz/google/{mid}/', f'/etc/praxisherz/verbindungen/google/{mid}.json',
                '/etc/praxisherz/ca/ca.crt', '/etc/praxisherz/ca/server.crt', '/tmp/', '/usr/bin/', '/usr/share/fonts/', '/usr/share/fonts-dejavu-core/']
    return '\n'.join([
        f'; Praxisherz, Modul {mid}: eigene php-fpm-Instanz als ph-{mid}. Von der Modulverwaltung geschrieben; Änderungen gehen verloren.',
        '[global]', 'error_log = syslog', f'syslog.ident = praxisherz-{mid}-php', 'log_level = notice', 'daemonize = no', '',
        f'[{mid}]', f'listen = /run/praxisherz/{mid}/web.sock',
        f'; Der Ordner /run/praxisherz/{mid} (0750, ph-{mid}:www-data) lässt nur das Modul und nginx hinein.', 'listen.mode = 0666',
        'pm = ondemand', 'pm.max_children = 8', 'pm.process_idle_timeout = 60s', 'pm.max_requests = 500', 'clear_env = yes',
        'catch_workers_output = yes', 'decorate_workers_output = no', f'env[PRAXISHERZ_MODUL] = {mid}', 'env[PATH] = /usr/bin:/bin',
        f'env[HOME] = /var/lib/praxisherz/{mid}', 'env[TMPDIR] = /tmp',
        'php_admin_value[open_basedir] = ' + ':'.join(readable), 'php_admin_value[date.timezone] = Europe/Berlin',
        'php_admin_value[disable_functions] = exec,passthru,shell_exec,system,popen,pcntl_exec,dl',
        'php_admin_flag[display_errors] = off', 'php_admin_flag[display_startup_errors] = off', 'php_admin_flag[log_errors] = on',
        'php_admin_flag[expose_php] = off', 'php_admin_flag[file_uploads] = ' + ('on' if (m.get('web') or {}).get('uploads') else 'off'),
        'php_admin_value[upload_max_filesize] = 3M', 'php_admin_value[upload_tmp_dir] = /tmp', 'php_admin_value[post_max_size] = 8M',
        'php_admin_value[max_execution_time] = 120',
        'php_admin_value[opcache.revalidate_path] = 1', 'php_admin_value[realpath_cache_ttl] = 0',
        'php_admin_value[memory_limit] = 256M', 'php_admin_value[session.auto_start] = 0', ''])


def fpm_unit(m: dict, binary: str) -> str:
    mid = m['module']['id']
    return '\n'.join([
        f'# Praxisherz, Modul {mid}: Weboberfläche (php-fpm als ph-{mid}). Von der Modulverwaltung geschrieben.',
        '[Unit]', f'Description=Praxisherz Modul {mid} (Weboberfläche)', 'After=network.target', '', '[Service]', 'Type=notify',
        f'User=ph-{mid}', f'Group=ph-{mid}', f'ExecStart={binary} --nodaemonize --fpm-config {ETC}/{mid}/php-fpm.conf',
        'ExecReload=/bin/kill -USR2 $MAINPID', 'Restart=on-failure', 'UMask=0077',
        '# Härtung wie die Basis; das Modul darf ins Netz (z. B. Zahlungsdienst, T2med) und nur in seine eigenen Ordner schreiben.',
        'NoNewPrivileges=yes', 'ProtectSystem=strict', 'ProtectHome=yes', 'PrivateTmp=yes', 'PrivateDevices=yes', 'ProtectKernelTunables=yes',
        'ProtectKernelModules=yes', 'ProtectKernelLogs=yes', 'ProtectControlGroups=yes', 'ProtectClock=yes', 'ProtectHostname=yes',
        'RestrictAddressFamilies=AF_UNIX AF_INET AF_INET6', 'RestrictNamespaces=yes', 'RestrictRealtime=yes', 'RestrictSUIDSGID=yes',
        'LockPersonality=yes', 'SystemCallArchitectures=native', 'CapabilityBoundingSet=',
        f'ReadWritePaths=/var/lib/praxisherz/{mid} /run/praxisherz/{mid} -/var/spool/praxisherz/ablage/{mid}'
        f' -/var/spool/praxisherz/nachrichten/{mid} -/var/spool/praxisherz/ki/{mid}'
        f' -/var/spool/praxisherz/google/{mid}'
        + ''.join(f' -{x["path"]}' for x in m.get('exchange', [])),
        '', '[Install]', 'WantedBy=multi-user.target', ''])


def units(folder: Path, m: dict) -> list[str]:
    """Einheiten schreiben; liefert die Namen der Dienste, die laufen sollen."""
    mid = m['module']['id']
    names = []
    if m['web'] and m['web']['protocol'] == 'fastcgi':
        _write(ETC / mid / 'php-fpm.conf', fpm_conf(m), 0o644)
        _write(UNITS / f'praxisherz-{mid}-php.service', fpm_unit(m, phpfpm_binary() if not without_systemd() else '/usr/sbin/php-fpm'), 0o644)
        names.append(f'praxisherz-{mid}-php.service')
    for name in m['system']['services']:
        if not UNIT_NAME.match(name):
            raise Fehler(f'Dienstname {name} ungültig.')
        _write(UNITS / name, (folder / 'systemd' / name).read_text(encoding='utf-8'), 0o644)
        names.append(name)
    # Einheiten einer älteren Version, die es nicht mehr gibt, entfernen.
    for old in UNITS.glob(f'praxisherz-{mid}-*'):
        if old.name not in names and old.name != f'praxisherz-{mid}-php.service' and not old.name.startswith(f'praxisherz-drucker-{mid}-'):
            _systemctl('disable', '--now', old.name)
            old.unlink(missing_ok=True)
    _systemctl('daemon-reload')
    if not without_systemd():
        _run(['/usr/bin/systemd-tmpfiles', '--create', str(TMPFILES / f'praxisherz-{mid}.conf')], timeout=60)
    return names


def disable_package_services(m: dict) -> None:
    """Dienste aus Ubuntu-Paketen abschalten, die das Modul selbst betreibt (z. B. asterisk.service): stoppen und maskieren,
    damit auch ein Paket-Update sie nicht wieder startet."""
    for name in m['system'].get('disables', []):
        if name in manifest.DISABLES:
            _systemctl('disable', '--now', name)
            _systemctl('mask', name)
            log(f'{m["module"]["id"]}: Paketdienst {name} abgeschaltet.')


def release_package_services(mid: str, m: dict | None) -> None:
    """Beim Entfernen: Maskierung aufheben, wenn kein anderes installiertes Modul den Dienst abschaltet (nicht starten)."""
    if not m:
        return
    others = {d for oid, om in installed().items() if oid != mid for d in om['system'].get('disables', [])}
    for name in m['system'].get('disables', []):
        if name in manifest.DISABLES and name not in others:
            _systemctl('unmask', name)


def exchanges() -> set[str]:
    """Austauschordner aller Modulpaare, die einander anmelden. Liefert die Module, deren Ordner neu angelegt wurde
    (deren Dienste müssen neu starten, damit der Ordner in ReadWritePaths greift)."""
    have = installed()
    fresh: set[str] = set()
    for mid, m in have.items():
        for x in m.get('exchange', []):
            other = have.get(x['module'])
            if not other or mid not in [y['module'] for y in other.get('exchange', [])] or mid > x['module']:
                continue
            path = Path(manifest.exchange_dir(mid, x['module']).replace(manifest.EXCHANGE_BASE, str(EXCHANGE), 1))
            if path.is_symlink():
                raise Fehler(f'Austauschordner {path.name} ist ein Verweis.')
            new = not path.is_dir()
            path.mkdir(mode=0o770, parents=True, exist_ok=True)
            os.chmod(path, 0o770)
            if not OWNER:
                shutil.chown(path, 'root', 'root')
                if not Path(SETFACL).is_file() and APT:
                    _run([APT, 'install', '-y', '-q', '--no-install-recommends', 'acl'], timeout=600,
                         env={**os.environ, 'DEBIAN_FRONTEND': 'noninteractive'})
                users = [f'ph-{mid}', f'ph-{x["module"]}']
                spec = ','.join([f'u:{u}:rwx' for u in users] + [f'd:u:{u}:rwx' for u in users] + ['m::rwx', 'd:m::rwx', 'o::---', 'd:o::---'])
                r = _run([SETFACL, '-m', spec, str(path)], timeout=60)
                if r.returncode != 0:
                    raise Fehler(f'Austauschordner {path.name}: Rechte ließen sich nicht setzen: ' + (r.stderr or '').strip()[:200])
            if new:
                log(f'Austauschordner {path.name} angelegt ({mid} und {x["module"]}).')
                fresh |= {mid, x['module']}
    return fresh


def unit_names(mid: str) -> list[str]:
    return sorted(p.name for p in UNITS.glob(f'praxisherz-{mid}-*') if UNIT_NAME.match(p.name) and not p.name.startswith(f'praxisherz-drucker-{mid}-'))


def register() -> None:
    """Modulverzeichnis, nginx, AppArmor, Verbindungen und Drucker an die installierten Module anpassen."""
    r = _run([WEB, 'module'], timeout=900)
    if r.returncode != 0:
        raise Fehler('Webinterface ließ sich nicht anpassen: ' + (r.stderr or r.stdout).strip()[-300:])


def hook(m: dict, name: str, env_extra: dict | None = None, timeout: int = 600) -> subprocess.CompletedProcess | None:
    mid = m['module']['id']
    rel = (m.get('hooks') or {}).get(name)
    if not rel:
        return None
    path = PROGRAMS / mid / 'current' / rel
    env = {'PATH': '/usr/bin:/bin', 'LANG': 'C.UTF-8', 'HOME': str(DATA / mid), 'PRAXISHERZ_MODUL': mid,
           'PRAXISHERZ_MODUL_VERSION': m['module']['version'], 'PRAXISHERZ_DATEN': str(DATA / mid), **(env_extra or {})}
    cmd = [str(path)] if OWNER else [RUNUSER, '-u', f'ph-{mid}', '--', str(path)]
    return _run(cmd, timeout=timeout, env=env, cwd=str(DATA / mid))


FAX_BUCH_MAX = 5000
# Module, die in einem anderen aufgegangen sind: Wird der Nachfolger installiert oder aktualisiert, entfernt die Basis
# den Vorgänger von selbst (Daten bleiben liegen). Sonst melden beide denselben Drucker und nichts ließe sich ändern.
ERSETZT = {'dokumente': ('fax',)}


def fax_telefonbuch_uebergeben(mid: str) -> int:
    """Das Telefonbuch des früheren Moduls Fax einmal an das Modul Dokumente geben (Fax ist dort aufgegangen).

    Die Module dürfen einander nicht in die Datenordner sehen; deshalb liest dieser root-Dienst die Einträge (nur Name, Nummer,
    Notiz, Favorit) und legt sie als `fax-telefonbuch.json` in den Datenordner von Dokumente. Dort übernimmt sie das Modul und
    löscht die Datei. Geschieht nur einmal (Marke im Datenordner des früheren Moduls), wirft nie.
    """
    if mid != 'dokumente':
        return 0
    try:
        alt = DATA / 'fax'
        quelle = alt / 'telefonbuch.sqlite'
        marke = alt / 'telefonbuch.uebergeben'
        if alt.is_symlink() or quelle.is_symlink() or not quelle.is_file() or marke.exists() or quelle.stat().st_size > 50 * 1024 * 1024:
            return 0
        import sqlite3
        db = sqlite3.connect(f'file:{quelle}?mode=ro', uri=True, timeout=5)
        try:
            spalten = {z[1] for z in db.execute('PRAGMA table_info(kontakte)')}
            if not {'name', 'nummer'} <= spalten:
                return 0
            notiz = 'notiz' if 'notiz' in spalten else "''"
            favorit = 'favorit' if 'favorit' in spalten else '0'
            zeilen = db.execute(f'SELECT name, nummer, {notiz}, {favorit} FROM kontakte ORDER BY id LIMIT {FAX_BUCH_MAX}').fetchall()
        finally:
            db.close()
        liste = [{'name': str(n or '')[:200], 'nummer': str(nr or '')[:60], 'notiz': str(no or '')[:400], 'favorit': bool(f)} for n, nr, no, f in zeilen]
        if liste:
            ziel = DATA / mid / 'fax-telefonbuch.json'
            if ziel.is_symlink():
                return 0
            _write(ziel, json.dumps({'format': 1, 'kontakte': liste}, ensure_ascii=False), 0o600)
            if os.geteuid() == 0:
                shutil.chown(ziel, owner(mid), owner(mid))
        _write(marke, 'Das Telefonbuch wurde an das Modul Dokumente gegeben.\n', 0o600)
        log(f'dokumente: Telefonbuch des früheren Moduls Fax übergeben ({len(liste)} Einträge)')
        return len(liste)
    except Exception as e:   # noqa: BLE001 - die Übernahme darf die Installation nie verhindern
        log(f'dokumente: Telefonbuch des früheren Moduls Fax nicht übergeben: {type(e).__name__}')
        return 0


def busy(m: dict) -> bool:
    r = hook(m, 'busy', timeout=30)
    return r is not None and r.returncode == 75


def healthy(m: dict) -> bool:
    deadline = time.time() + HEALTH_SECONDS
    while True:
        r = hook(m, 'health', timeout=30)
        if r is None or r.returncode == 0:
            return True
        if time.time() >= deadline:
            log(f'{m["module"]["id"]}: Gesundheitsprüfung fehlgeschlagen: ' + (r.stderr or r.stdout).strip()[-200:])
            return False
        time.sleep(3)


def start(names: list[str]) -> None:
    for n in names:
        if n.endswith(('.service', '.timer', '.path', '.socket')):
            _systemctl('enable', n)
            _systemctl('restart', n)


def ensure_running() -> list[str]:
    """Dienste installierter Module, die eingeschaltet, aber gestoppt sind, wieder starten (z. B. nach einem unterbrochenen Update).
    Läuft gerade eine Installation oder Aktualisierung, geschieht nichts. Einmalige Dienste (Type=oneshot) werden nicht angefasst."""
    if read_status().get('running'):
        return []
    started: list[str] = []
    for mid in sorted(installed()):
        for n in unit_names(mid):
            if n.endswith('.service'):
                try:
                    if 'Type=oneshot' in (UNITS / n).read_text(encoding='utf-8'):
                        continue
                except OSError:
                    continue
            elif not n.endswith(('.timer', '.path', '.socket')):
                continue
            if n.endswith('.service') and _bedingung_offen(n):
                continue
            enabled, active = _systemctl('is-enabled', n), _systemctl('is-active', n)
            if enabled is None or active is None or enabled.returncode != 0 or active.returncode == 0:
                continue
            _systemctl('start', n)
            log(f'{mid}: {n} war gestoppt und wurde wieder gestartet.')
            started.append(n)
    return started


def _bedingung_offen(n: str) -> bool:
    """Wartet der Dienst auf eine Datei (ConditionPathExists=…), die es noch nicht gibt? Dann ist ein freiwilliger Teil des Moduls
    nicht eingerichtet (z. B. Whisper im Telefon): Der Dienst soll gar nicht laufen und zählt nicht als gestoppt."""
    try:
        text = (UNITS / n).read_text(encoding='utf-8')
    except OSError:
        return False
    oder = []                                         # Bedingungen mit „|“: es genügt eine (systemd: auslösende Bedingungen)
    for zeile in text.splitlines():
        if zeile.startswith('ConditionPathExists='):
            pfad = zeile.split('=', 1)[1].strip()
            liste = pfad.startswith('|')
            pfad = pfad.lstrip('|')
            erfuellt = not Path(pfad[1:]).exists() if pfad.startswith('!') else (not pfad or Path(pfad).exists())
            if liste:
                oder.append(erfuellt)
            elif not erfuellt:
                return True
    return bool(oder) and not any(oder)


def _long_running(n: str) -> bool:
    """Dauerdienst des Moduls (nicht Type=oneshot), der laufen soll (Bedingung des Dienstes erfüllt)."""
    if not n.endswith('.service'):
        return False
    try:
        return 'Type=oneshot' not in (UNITS / n).read_text(encoding='utf-8') and not _bedingung_offen(n)
    except OSError:
        return False


def service_states() -> dict[str, list[dict]]:
    """Je installiertem Modul die Dauerdienste mit Zustand (aktiv: True/False, ohne systemd: None)."""
    out: dict[str, list[dict]] = {}
    for mid in sorted(installed()):
        rows = []
        for n in unit_names(mid):
            if _long_running(n):
                r = _systemctl('is-active', n)
                rows.append({'name': n, 'aktiv': None if r is None else r.returncode == 0})
        out[mid] = rows
    return out


def refresh_states() -> None:
    """Nur die Dienstzustände in der Statusdatei erneuern (ohne Netzzugriff)."""
    states = service_states()
    rows = read_status().get('installed', [])
    for r in rows:
        if isinstance(r, dict):
            r['dienste'] = states.get(r.get('id'), [])
    set_status(installed=rows)


def service_action(mid: str, restart: bool) -> str:
    """Dienste eines Moduls starten oder neu starten."""
    if mid not in installed():
        raise Fehler('Modul ist nicht installiert.')
    names = [n for n in unit_names(mid) if _long_running(n) or n.endswith(('.timer', '.path', '.socket'))]
    if not names:
        raise Fehler('Dieses Modul hat keinen eigenen Dienst.')
    for n in names:
        _systemctl('restart' if restart else 'start', n)
    log(f'{mid}: Dienste ' + ('neu gestartet.' if restart else 'gestartet.'))
    refresh_states()
    return f'{mid}: Dienste ' + ('neu gestartet.' if restart else 'gestartet.')


def stop(mid: str) -> None:
    for n in unit_names(mid):
        _systemctl('stop', n)


def _ohne_sonderdateien(folder: str, names: list[str]) -> list[str]:
    """Sockets, Pipes und Gerätedateien (z. B. asterisk.ctl der laufenden Telefonanlage) lassen sich nicht kopieren und gehören nicht in den Schnappschuss."""
    skip = []
    for n in names:
        try:
            mode = os.lstat(os.path.join(folder, n)).st_mode
        except OSError:
            continue
        if stat.S_ISSOCK(mode) or stat.S_ISFIFO(mode) or stat.S_ISCHR(mode) or stat.S_ISBLK(mode):
            skip.append(n)
    return skip


def _besitz_uebernehmen(src: Path, dst: Path) -> None:
    """Besitzer und Gruppe jeder Datei von src auf die Kopie dst übertragen (copytree als root legt sonst alles als root an)."""
    if os.geteuid() != 0:
        return
    for folder, dirs, files in os.walk(src):
        rel = os.path.relpath(folder, src)
        for n in ['', *dirs, *files]:
            q = os.path.join(folder, n) if n else folder
            z = os.path.normpath(os.path.join(dst, rel, n))
            try:
                st = os.lstat(q)
                os.lchown(z, st.st_uid, st.st_gid)
            except OSError:
                continue   # nicht mitkopiert (Socket, Pipe) oder inzwischen entfernt


def _snap_zeit(p: Path) -> int:
    """Zeitstempel am Ende des Ordnernamens „<version>-<ns>“; nach dem Namen sortiert läge „beta.10“ vor „beta.9“."""
    ende = p.name.rsplit('-', 1)[-1]
    return int(ende) if ende.isdigit() else 0


def snapshot(mid: str, version: str) -> Path | None:
    data = DATA / mid
    if not data.is_dir():
        return None
    target = STATE / 'schnappschuesse' / mid / f'{version}-{time.time_ns()}'
    target.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
    try:
        shutil.copytree(data, target, symlinks=True, ignore=_ohne_sonderdateien)
    except BaseException:
        shutil.rmtree(target, ignore_errors=True)   # halber Schnappschuss (z. B. Datenträger voll): nie als Rückweg, Platz freigeben
        raise
    _besitz_uebernehmen(data, target)
    snaps = sorted((p for p in target.parent.iterdir() if p != target), key=_snap_zeit)
    for old in snaps[:-(KEEP_SNAPSHOTS - 1)]:
        shutil.rmtree(old, ignore_errors=True)
    return target


def restore(mid: str, snap: Path) -> None:
    """Datenordner aus dem Schnappschuss zurückholen. Der bisherige Ordner verschwindet erst, wenn die Kopie vollständig da ist."""
    data = DATA / mid
    if not snap.is_dir():
        raise Fehler('Der Schnappschuss der Daten fehlt; die Daten bleiben unverändert.')
    neu = data.with_name(data.name + '.zurueck')
    alt = data.with_name(data.name + '.vorher')
    shutil.rmtree(neu, ignore_errors=True)
    shutil.rmtree(alt, ignore_errors=True)
    shutil.copytree(snap, neu, symlinks=True)
    _besitz_uebernehmen(snap, neu)
    if os.geteuid() == 0 and not OWNER:
        # Schnappschüsse älterer Fassungen gehören ganz root: Was root gehört, bekommt wieder der Modulbenutzer.
        user = pwd.getpwnam(owner(mid))
        for folder, dirs, files in os.walk(neu):
            for n in ['', *dirs, *files]:
                q = os.path.join(folder, n) if n else folder
                if os.lstat(q).st_uid == 0:
                    os.lchown(q, user.pw_uid, user.pw_gid)
    had = data.exists()
    if had:
        os.rename(data, alt)
    os.rename(neu, data)
    if had:
        shutil.rmtree(alt, ignore_errors=True)


# ---- Abläufe -----------------------------------------------------------------------------------------------------
def install(mid: str, version: str | None = None, erneuern: bool = False) -> str:
    """Installieren oder aktualisieren. Liefert die Meldung für das Webinterface.

    erneuern (nur nachziehen): Eine installierte Fassung wird auch ersetzt, wenn ihr Manifest ungültig ist (alte Namen nach dem
    Umzug) oder die neue nicht neuer ist; Daten und Schnappschuss wie bei einer Aktualisierung. Das Modulverzeichnis schreibt dann
    der Aufrufer, weil es alle Module zugleich prüft."""
    if not ID.match(mid) or mid == 'core':
        raise Fehler('Modul-ID ungültig.')
    have = installed().get(mid)
    current = have['module']['version'] if have else (alte_fassung(mid) if erneuern else None)
    vorhanden = have is not None or current is not None
    work = STATE / 'arbeit' / mid
    set_status(running={'action': 'aktualisieren' if vorhanden else 'installieren', 'id': mid, 'step': 'laden', 'since': int(time.time())})
    folder, origin = fetch(mid, version, current if have else None, work)
    m = validate(folder, mid)
    missing = [r for r in m['module'].get('requires', []) if r not in installed() and r not in installed_ids()]
    if missing:
        raise Fehler(f'{m["module"]["name"]} braucht zuerst das Modul „{", ".join(missing)}“. Bitte dieses vorher installieren.')
    new = m['module']['version']
    if current is not None and not erneuern and not release.newer(new, current):
        raise Fehler(f'{mid} {new} ist nicht neuer als die installierte Version {current}.')
    if have and busy(have):
        raise Fehler(f'{have["module"]["name"]} ist gerade beschäftigt (z. B. laufende Zahlung). Bitte später erneut versuchen.')
    log(f'{mid}: {"Aktualisierung " + current + " → " if current else "Installation "}{new} ({origin}' + (', erneuert' if erneuern else '') + ') gestartet.')
    set_status(running={'action': 'aktualisieren' if vorhanden else 'installieren', 'id': mid, 'step': 'installieren', 'since': int(time.time())})
    # Erst Pakete und Benutzer (scheitert das, ist noch nichts kopiert und nichts angehalten), dann der Schnappschuss.
    packages(m)
    disable_package_services(m)
    account(mid)
    angehalten = False
    try:
        snap = snapshot(mid, current) if vorhanden else None
        if vorhanden:
            angehalten = True
            stop(mid)
        previous = deploy(folder, m)
    except BaseException as e:
        # Nach dem Anhalten darf das Modul nie stehen bleiben (z. B. voller Datenträger): alte Fassung wieder starten.
        shutil.rmtree(work, ignore_errors=True)
        if angehalten:
            _wieder_starten(mid)
        if isinstance(e, OSError) and e.errno == errno.ENOSPC:
            raise Fehler('Der Datenträger ist voll. Das Modul läuft unverändert weiter.') from None
        raise
    try:
        names = units(PROGRAMS / mid / 'current', m)
        vorgaenger_entfernen(mid, registrieren=not erneuern)
        if not erneuern:
            register()
        partners = exchanges() - {mid}
        fax_telefonbuch_uebergeben(mid)
        haken = 'update' if vorhanden else 'install'
        r = hook(m, haken, {'PRAXISHERZ_VORHER': current if current and current != 'unbekannt' else ''})
        if r is not None and r.returncode != 0:
            raise Fehler(f'Haken {haken} fehlgeschlagen: ' + (r.stderr or r.stdout).strip()[-300:])
        start(names)
        for other in sorted(partners):
            start(unit_names(other))
        if not healthy(m):
            raise Fehler('Das Modul antwortet nach dem Start nicht (hooks.health).')
    except (Fehler, OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError) as e0:
        # Auch unerwartete Fehler (nicht nur „Fehler“) gehen den Rückweg, sonst bliebe das Modul angehalten.
        voll = isinstance(e0, OSError) and e0.errno == errno.ENOSPC
        e = e0 if isinstance(e0, Fehler) else Fehler('Der Datenträger ist voll.' if voll else f'Vorgang fehlgeschlagen ({type(e0).__name__}).')
        log(f'{mid}: Fehler: {e}' + ('' if isinstance(e0, Fehler) else f' [{type(e0).__name__}: {str(e0)[:300]}]'))
        if vorhanden and previous is not None and previous != (PROGRAMS / mid / 'current').resolve():
            stop(mid)
            _switch(mid, previous)
            if snap is not None:
                try:
                    restore(mid, snap)
                except (Fehler, OSError) as e3:
                    log(f'{mid}: Daten nicht zurückgeholt: {e3 if isinstance(e3, Fehler) else type(e3).__name__}')
            if have:
                try:
                    old = validate(PROGRAMS / mid / 'current', mid)
                    start(units(PROGRAMS / mid / 'current', old))
                    register()
                except Fehler as e2:
                    log(f'{mid}: Rücksprung unvollständig: {e2}')
            log(f'{mid}: auf {current} zurückgesprungen.')
            raise Fehler(f'{e} Zurück auf {current}.') from None
        _remove(mid, m, delete_data=False, run_hook=False, registrieren=not erneuern)
        raise e from None
    finally:
        shutil.rmtree(work, ignore_errors=True)
    cleanup(mid)
    log(f'{mid}: {new} {"aktualisiert" if vorhanden else "installiert"}.')
    return f'{m["module"]["name"]} {new} ' + ('aktualisiert, Dienste neu gestartet.' if vorhanden else 'installiert. Rechte vergeben unter Praxis → Benutzer und Gruppen.')


def vorgaenger_entfernen(mid: str, registrieren: bool = True) -> list[str]:
    """Entfernt Module, die im Modul „mid“ aufgegangen sind – auch eine Fassung, deren Manifest ungültig geworden ist (nach dem
    Umzug der Namen; dann ohne remove-Haken). Die Daten bleiben erhalten."""
    weg = []
    vorhanden = set(installed_ids())
    for alt in ERSETZT.get(mid, ()):
        m = installed().get(alt)
        if not m and alt not in vorhanden:
            continue
        _remove(alt, m, delete_data=False, run_hook=m is not None, registrieren=registrieren)
        log(f'{alt}: entfernt, weil es in {mid} aufgegangen ist; Daten bleiben unter {DATA / alt}.')
        weg.append(alt)
    return weg


def _wieder_starten(mid: str) -> None:
    """Dienste der installierten Fassung wieder starten; wirft nie (Aufruf aus dem Abbruchweg)."""
    try:
        old = validate(PROGRAMS / mid / 'current', mid)
        start(units(PROGRAMS / mid / 'current', old))
        log(f'{mid}: abgebrochen, Dienste der bisherigen Version wieder gestartet.')
    except (Fehler, OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError) as e:
        try:
            log(f'{mid}: Dienste ließen sich nach dem Abbruch nicht starten: {e if isinstance(e, Fehler) else type(e).__name__}')
        except OSError:
            pass


def _remove(mid: str, m: dict | None, delete_data: bool, run_hook: bool = True, registrieren: bool = True) -> None:
    release_package_services(mid, m)
    if m and run_hook:
        r = hook(m, 'remove')
        if r is not None and r.returncode != 0:
            log(f'{mid}: Haken remove meldet einen Fehler (wird übergangen): ' + (r.stderr or r.stdout).strip()[-200:])
    for n in unit_names(mid):
        _systemctl('disable', '--now', n)
        (UNITS / n).unlink(missing_ok=True)
    _systemctl('daemon-reload')
    shutil.rmtree(ETC / mid, ignore_errors=True)
    shutil.rmtree(PROGRAMS / mid, ignore_errors=True)
    (TMPFILES / f'praxisherz-{mid}.conf').unlink(missing_ok=True)
    shutil.rmtree(RUN / mid, ignore_errors=True)
    if registrieren:
        try:
            register()
        except Fehler as e:
            log(f'{mid}: {e}')
    if delete_data:
        shutil.rmtree(DATA / mid, ignore_errors=True)
        shutil.rmtree(STATE / 'schnappschuesse' / mid, ignore_errors=True)
        shutil.rmtree(SPOOL / mid, ignore_errors=True)
        shutil.rmtree(NACHRICHTEN_SPOOL / mid, ignore_errors=True)
        if not OWNER:
            _run(['/usr/sbin/userdel', f'ph-{mid}'], timeout=60)


def remove(mid: str, delete_data: bool) -> str:
    m = installed().get(mid)
    if not m:
        raise Fehler('Modul ist nicht installiert.')
    if busy(m):
        raise Fehler(f'{m["module"]["name"]} ist gerade beschäftigt. Bitte später erneut versuchen.')
    users = [o['module']['name'] for oid, o in installed().items() if oid != mid and mid in o['module'].get('requires', [])]
    if users:
        raise Fehler(f'{m["module"]["name"]} wird noch gebraucht von: {", ".join(users)}. Bitte zuerst dieses Modul entfernen.')
    set_status(running={'action': 'entfernen', 'id': mid, 'step': 'entfernen', 'since': int(time.time())})
    _remove(mid, m, delete_data)
    log(f'{mid}: entfernt' + (' samt Daten.' if delete_data else '; Daten bleiben unter /var/lib/praxisherz/' + mid + '.'))
    return f'{m["module"]["name"]} entfernt.' + ('' if delete_data else ' Die Daten bleiben erhalten; eine erneute Installation übernimmt sie.')


# ---- Anfragen des Webinterfaces ----------------------------------------------------------------------------------
def app_uid() -> int:
    if 'PRAXISHERZ_MODULE_UID' in os.environ:
        return int(os.environ['PRAXISHERZ_MODULE_UID'])
    return pwd.getpwnam('ph-core').pw_uid


def read_request() -> dict | None:
    try:
        fd = os.open(REQUEST, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    except OSError:
        return None
    try:
        info = os.fstat(fd)
        raw = os.read(fd, 4097) if stat.S_ISREG(info.st_mode) and info.st_size <= 4096 and info.st_uid == app_uid() else None
    finally:
        os.close(fd)
        REQUEST.unlink(missing_ok=True)
    try:
        req = json.loads(raw) if raw else None
    except ValueError:
        return None
    return req if isinstance(req, dict) else None


def dispatch(req: dict) -> str:
    action = req.get('action')
    if action == 'pruefen':
        check()
        refresh_states()   # der Drehpfeil der Modulseite erneuert beides
        return 'Angebot und Zustand der Dienste aktualisiert.'
    if action == 'status':
        refresh_states()
        return 'Status der Module aktualisiert.'
    if action == 'automatisch':
        on = req.get('an') is True
        set_status(auto=on)
        return 'Module werden automatisch aktualisiert.' if on else 'Automatische Modul-Updates sind aus.'
    mid = req.get('id')
    if not isinstance(mid, str) or not ID.match(mid) or mid == 'core':
        raise Fehler('Modul-ID ungültig.')
    version = req.get('version')
    if version is not None and (not isinstance(version, str) or not release.VERSION.match(version)):
        raise Fehler('Version ungültig.')
    if action in ('installieren', 'aktualisieren'):
        if (action == 'installieren') == (mid in installed()):
            raise Fehler('Modul ist bereits installiert.' if action == 'installieren' else 'Modul ist nicht installiert.')
        return install(mid, version)
    if action == 'entfernen':
        return remove(mid, req.get('daten_loeschen') is True)
    if action in ('dienst-start', 'dienst-neustart'):
        return service_action(mid, action == 'dienst-neustart')
    raise Fehler('Anfrage ungültig.')


def handle() -> None:
    STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    with open(STATE / '.sperre', 'w') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        req = read_request()
        if req is None:
            check()
            return
        try:
            msg = dispatch(req)
            set_status(running=None, last={'ok': True, 'message': msg[:400], 'time': int(time.time())})
        except (Fehler, update.Fehler, release.Fehler, OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError) as e:
            msg = str(e) if isinstance(e, (Fehler, update.Fehler, release.Fehler)) else f'Vorgang fehlgeschlagen ({type(e).__name__}).'
            log(f'Abgebrochen: {msg}' + ('' if isinstance(e, (Fehler, update.Fehler, release.Fehler)) else f' [{type(e).__name__}: {str(e)[:300]}]'))
            set_status(running=None, last={'ok': False, 'message': msg[:400], 'time': int(time.time())})
        check()
