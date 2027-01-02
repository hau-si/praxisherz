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
from pathlib import Path

from . import dateien, firewall, manifest, patienten, release, teilen, update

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
VERTEILEN = E('PRAXISHERZ_VERTEILEN', str(Path(__file__).resolve().parents[2] / 'bin' / 'praxisherz-verbindungen'))
OWNER = E('PRAXISHERZ_MODULE_OWNER', '')          # nur Tests: Eigentümer statt ph-<id> (ohne root)
HEALTH_SECONDS = int(E('PRAXISHERZ_MODULE_HEALTH_SECONDS', '60'))
SYSTEMD_RUN = Path(E('PRAXISHERZ_SYSTEMD_RUN', '/run/systemd/system'))
ANSTOSS = E('PRAXISHERZ_MODULE_ANSTOSS', 'systemctl --no-block start praxisherz-module-anwenden.service')     # der Prüfdienst darf nichts installieren
KEEP_RELEASES = 2                                 # die laufende und die vorige Version
KEEP_SNAPSHOTS = 1                                # Rückweg nach dem letzten Update
SNAPSHOT_TAGE = 14                                # ältere Schnappschüsse der Module entfernen; der neueste bleibt …
SNAPSHOT_GELUNGEN = 3 * 86400                     # … bis das Update so lange gelungen und seitdem gesichert ist (entbehrlich())
# Große Teile der Datenordner, die sich neu laden oder erzeugen lassen: nicht im Schnappschuss vor einem Update, der Rückweg übernimmt sie
# aus dem laufenden Datenordner. Bewusst eine eigene Liste (backup.exclude der Module nennt auch Aufnahmen und Dateien der Programmversion).
NEU_LADBAR = {
    'telefon': ('firmware', 'piper', 'kokoro', 'whisper', 'kienzlefon/modelle', 'kienzlefon/piper-voices', 'kienzlefon/kokoro', 'stimmproben', '.cache'),
    'dokumente': ('vorschau', 'arbeit', 'besuchsdruck'),          # besuchsdruck: wartet nur auf die Basis, läge im Schnappschuss sonst im Klartext weiter
}
# Dateien, deren Inhalt nie an Ort und Stelle geändert wird (höchstens tritt eine neue Datei an ihre Stelle): im Schnappschuss nur verlinkt,
# also kein zusätzlicher Platz. Bei Dokumente ersetzen Dokumente::anlegen und Verarbeitung::ersetzen immer durch Umbenennen (Test),
# bei der Kasse RechnungPdf::ablegen.
UNVERAENDERLICH = {'sono': re.compile(r'studien/\d+/\d{1,6}(?:-\d{1,4})?\.(?:jpg|mp4)'),
                   'dokumente': re.compile(r'dateien/\d{8}-\d{6}-[0-9a-f]{12}\.pdf'),
                   'kasse': re.compile(r'rechnungen/[0-9a-f]{32}\.pdf'),
                   **dict.fromkeys(('personal', 'tasks'), re.compile(r'dokumente/[0-9a-f]{64}\.pdf'))}    # Name = Prüfsumme des Inhalts
# Zusatzinhalte, die der Dienst praxisherz-lizenz ablegt (regelpakete.py), und der Bestand aus früheren Versionen (bestand_sichern): nur lesen
LIZENZ_ORDNER = {'auswertung': ('/var/lib/praxisherz/lizenz/regelpakete/', '/var/lib/praxisherz/lizenz/regelpakete-bestand/'),
                 'fragebogen': ('/var/lib/praxisherz/lizenz/zusatz/fragebogen/', '/var/lib/praxisherz/lizenz/zusatz-bestand/fragebogen/')}
STIFT_DATEI = {m: ('/var/lib/praxisherz/sicherung/stiftdaten.json',) for m in ('signatur', 'fragebogen')}      # nur der öffentliche Schlüssel (stiftschluessel.py)
BESTAND = {'auswertung': ('pakete', 'regelpakete-bestand'), 'fragebogen': ('scores', 'zusatz-bestand/fragebogen/scores')}      # Ordner im Modul → unter lizenz/
# beispiel: nur für Tests, nie installierbar.
EXCLUDED = frozenset({'beispiel'})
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


def basis_abwarten(sekunden: int = 1800, pause: float = 2) -> bool:
    """Wartet, bis der Updater der Basis fertig ist (samt Prüfung nach dem Start und möglichem Rücksprung). Erst danach dürfen Module auf den
    neuen Stand: Sie gehen beim Rücksprung der Basis nicht mit zurück. False = Zeit abgelaufen oder die Basis ist eine andere als dieses Programm."""
    ende = time.time() + sekunden
    update.STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    while True:
        with open(update.STATE / '.sperre', 'a') as lock:
            try:
                fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
                frei = update.read_status().get('state') != 'running'
            except OSError:
                frei = False
        if frei:
            break
        if time.time() >= ende:
            log('Module nicht aktualisiert: Das Update der Basis ist noch nicht abgeschlossen.')
            return False
        time.sleep(pause)
    try:
        return (Path(__file__).resolve().parents[2] / 'VERSION').read_text(encoding='utf-8') == (update.CORE / 'current' / 'VERSION').read_text(encoding='utf-8')
    except OSError:
        return False


def auto_enabled() -> bool:
    return read_status().get('auto') is not False


def sicherheit_offen() -> list[dict]:
    """Installierte Module mit gekennzeichnetem Sicherheitsupdate: [{'id', 'name', 'version', 'signed', 'von_hand', 'kennung'}] (_kennzeichen)."""
    out = []
    for row in read_status().get('installed', []):
        up = row.get('update') if isinstance(row, dict) else None
        s = up.get('sicher') if up and up.get('sicherheit') else None
        if s:
            out.append({'id': row['id'], 'name': row.get('name', row['id']), 'version': s['version'], 'signed': s['signed'],
                        'von_hand': s['von_hand'] is True, 'kennung': s['kennung']})
    return out


def _versuche() -> dict:
    d = read_status().get('sicherheit_versuche')
    return d if isinstance(d, dict) else {}


def sicherheit_faellig() -> list[dict]:
    """Davon, was von selbst eingespielt werden darf: mit der geprüften Basis mitgeliefert (signed None) oder gültig signiert, nie mit Handarbeit."""
    if not update.sicherheit_auto():
        return []
    v = _versuche()
    return [m for m in sicherheit_offen() if m['signed'] is not False and not m['von_hand'] and v.get(f'{m["id"]} {m["version"]}', 0) < update.VERSUCHE]


def sicherheit_einspielen(mail=None) -> list[str]:
    """Fällige Sicherheitsupdates der Module, zu jeder Uhrzeit (praxisherz-module-anwenden.service ohne Anfrage). Nur nach Freigabe der Sperre aufrufen."""
    # Die Basis zuerst: Module gehen bei deren Rücksprung nicht mit zurück. Ist sie dran, kommen die Module in der nächsten Stunde.
    if not sicherheit_faellig() or update.faellig() or not basis_abwarten():
        return []
    if warten_auf():
        return []
    if not update.ankuendigen(update.ANKUENDIGUNG, lambda: not REQUEST.exists(), 'module'):
        return []
    # In den Minuten der Ankündigung kann ein Update der Basis oder die Sicherung begonnen haben: noch einmal nachsehen.
    offen: dict = {}
    done: list[str] = []
    if not update.faellig() and basis_abwarten(0) and not warten_auf():
        offen = {m['id']: m for m in sicherheit_faellig()}
        done = auto_update({m: z['version'] for m, z in offen.items()})
    update.ankuendigung_beenden('module')
    if done:
        from . import meldung
        namen = ', '.join(offen[m]['name'] for m in done)
        meldung.senden('Sicherheitsupdate eingespielt', f'Praxisherz hat Sicherheitsupdates von selbst eingespielt: {namen}. Sie müssen nichts tun.', mail)
    return done


def warten_auf() -> bool:
    grund = update.hindernis(False)
    if grund:
        log(f'Sicherheitsupdates der Module warten auf: {grund}. Nächster Versuch in einer Stunde.')
    return bool(grund)


def pruefen() -> dict:
    """Stündlich (praxisherz-module-pruefen): Angebot ermitteln, wartende Sicherheitsupdates melden und fällige anstoßen."""
    s = check()
    faellig = {m['id'] for m in sicherheit_faellig()}
    gemeldet = s.get('sicherheit_gemeldet') if isinstance(s.get('sicherheit_gemeldet'), dict) else {}
    seit = s.get('sicherheit_seit') if isinstance(s.get('sicherheit_seit'), dict) else {}
    offen = sicherheit_offen()
    jetzt = int(time.time())
    seit = {m['id']: seit.get(m['id'], jetzt) for m in offen}
    # Gemeldet wird je gekennzeichneter Version einmal: Weitere Versionen ohne neues Kennzeichen lösen keine neue E-Mail aus.
    warten = [m for m in offen if gemeldet.get(m['id']) != m['kennung'] and (m['id'] not in faellig or jetzt - seit[m['id']] >= update.WARTEN_MELDEN)]
    if warten:
        from . import meldung
        namen = ', '.join(f'{m["name"]} {m["version"]}' for m in warten)
        if meldung.senden('Sicherheitsupdate wartet', f'Für diese Module gibt es ein Sicherheitsupdate: {namen}.\n\n'
                          'Bitte unter Einrichtung → Module einspielen, am besten noch heute. Das dauert wenige Minuten.'):
            gemeldet = {**gemeldet, **{m['id']: m['kennung'] for m in warten}}
    if offen or s.get('sicherheit_seit'):
        s = set_status(sicherheit_gemeldet=gemeldet, sicherheit_seit=seit)
    if faellig and not s.get('running') and ANSTOSS:
        _run(ANSTOSS.split(), timeout=60)
    return s


def auto_update(nur: dict[str, str] | None = None) -> list[str]:
    """Module mit neuerer Version selbst aktualisieren (nachts über praxisherz-module-auto.service, außer abgeschaltet).
    Der Aufrufer braucht Schreibrechte auf /etc, /usr und /opt: nie aus einem Dienst mit ProtectSystem aufrufen.
    Ein beschäftigtes Modul (Haken busy) wird übersprungen und am nächsten Tag erneut versucht.
    nur: genau diese Module auf genau diese Version (fällige Sicherheitsupdates), auch wenn die nächtlichen Updates ausgeschaltet sind."""
    if nur is None and not auto_enabled():
        return []
    done: list[str] = []
    STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    with open(STATE / '.sperre', 'w') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        if nur is not None and update.gehalten(update.STATE / '.sperre'):       # erst jetzt sicher: Die Basis sieht umgekehrt nach dieser Sperre
            log('Sicherheitsupdates der Module warten auf das Update der Basis.')
            return []
        for row in read_status().get('installed', []):
            up = row.get('update') if isinstance(row, dict) else None
            if not up or (nur is not None and row['id'] not in nur):
                continue
            mid = row['id']
            version = up['version'] if nur is None else nur[mid]
            if nur is not None:
                have = installed().get(mid)
                if have and busy(have):                  # zählt nicht als Versuch: in einer Stunde erneut
                    log(f'{mid}: Sicherheitsupdate wartet, das Modul ist beschäftigt.')
                    continue
                schluessel = f'{mid} {version}'
                set_status(sicherheit_versuche={**_versuche(), schluessel: _versuche().get(schluessel, 0) + 1})
            try:
                msg = install(mid, version, nur_signiert=nur is not None)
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


def zu_neu() -> dict[str, dict]:
    """Eingespielte Module, die eine neuere Basis brauchen (z. B. nach einem Rücksprung der Basis): id → id, name, version."""
    out = {}
    for folder in manifest.installed_folders(PROGRAMS):
        r = manifest.roh(folder)
        if r['zu_neu']:
            out[folder.parent.name] = {k: r[k] for k in ('id', 'name', 'version')}
    return out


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
    neuere: dict[str, list[dict]] = {}          # je installiertem Modul alle neueren Releases (für die Kennzeichnung)
    mit = bundled()
    alt = {r['id']: (r.get('update') or {}).get('sicher') for r in read_status().get('installed', []) if isinstance(r, dict) and 'id' in r}
    for mid, m in mit.items():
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
                if mid in have and release.newer(r['version'], have[mid]['module']['version']):
                    neuere.setdefault(mid, []).append(r)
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
        rows.append({**_summary(m), 'update': {'version': newer['version'], 'source': newer['source'], 'signed': newer['signed'],
                                               **_kennzeichen(mid, m['module']['version'], neuere.get(mid, []), mit.get(mid), alt.get(mid))} if newer else None,
                     'releases': local_releases(mid)})
    neuer = zu_neu()
    available = [o for mid, o in sorted(offer.items()) if mid not in have and mid not in neuer]
    try:
        ensure_running()
        states = service_states()
        for r in rows:
            r['dienste'] = states.get(r['id'], [])
    except (OSError, subprocess.SubprocessError):
        pass
    return set_status(installed=rows, available=available, zu_neu=[z for _, z in sorted(neuer.items())], checked_at=int(time.time()), error=error)


def _kennzeichen(mid: str, current: str, releases: list[dict], b: dict | None, alt: dict | None) -> dict:
    """Wartendes Sicherheitsupdate eines Moduls: {'sicherheit': Zahl, 'sicher': {'version', 'signed', 'von_hand', 'kennung'}} oder {}. version = was
    dafür eingespielt wird; das kann älter sein als das Angebot (eine neuere unsignierte Version verdeckt nichts). Mitgelieferte Module hat die
    Basis mit geprüft (signed None). b = mitgelieferte Fassung, alt = bisher Gemeldetes (bleibt, wenn ein Manifest gerade nicht lesbar ist)."""
    s, unlesbar = update.sicherheit_stand(mid, current, sorted(releases, key=lambda r: release.parse_version(r['version']), reverse=True), STATE / 'kennzeichen.json')
    try:
        if b and release.newer(b['module']['version'], current) and not (s and s['signed'] and release.newer(s['version'], b['module']['version'])):
            ziel = b['module']['version']
            o = release.offen(release.kennzeichen((BUNDLED / mid / 'RELEASE.md').read_text(encoding='utf-8')), current, ziel)
            if o['sicherheit']:
                s = {'version': ziel, 'signed': None, 'liste': o['sicherheit'], 'von_hand': o['von_hand']}
    except (OSError, ValueError, release.Fehler):
        pass
    if not s:
        return {'sicherheit': 1, 'sicher': alt} if unlesbar and update._noch_gueltig(alt, current) else {}
    return {'sicherheit': len(s['liste']), 'sicher': {'version': s['version'], 'signed': s['signed'], 'von_hand': s['von_hand'], 'kennung': s['liste'][0]['version']}}


def local_releases(mid: str) -> list[str]:
    folder = PROGRAMS / mid / 'releases'
    out = [p.name for p in folder.iterdir() if p.is_dir() and not p.is_symlink() and release.VERSION.match(p.name)] if folder.is_dir() else []
    return sorted(out, key=release.parse_version)


# ---- Bausteine ---------------------------------------------------------------------------------------------------
def fetch(mid: str, version: str | None, current: str | None, work: Path, nur_signiert: bool = False) -> tuple[Path, str]:
    """Modulordner nach work holen; liefert (Ordner, Herkunft). Ohne version: mitgelieferte Fassung, sonst die neueste."""
    shutil.rmtree(work, ignore_errors=True)
    work.mkdir(mode=0o700, parents=True)
    b = bundled().get(mid)
    if b and (version is None or version == b['module']['version']):
        target = work / mid
        shutil.copytree(BUNDLED / mid, target, symlinks=True, copy_function=teilen.kopierer(BUNDLED / mid, teilen.ordner(PROGRAMS / mid / 'current'), shutil.copy2))
        return target, 'mitgeliefert'
    if version is None:
        st = check()
        offers = [o for o in st.get('available', []) if o['id'] == mid] + [r['update'] for r in st.get('installed', []) if r['id'] == mid and r.get('update')]
        if not offers:
            raise Fehler(f'Modul „{mid}“ ist weder mitgeliefert noch als Release verfügbar.')
        version = offers[0]['version']
        if b and version == b['module']['version']:
            return fetch(mid, version, current, work)
    signed = update.fetch_release(mid, version, current, work / 'release', nur_signiert)
    folder = work / 'release' / 'modules' / mid
    if not (folder / 'module.toml').is_file():
        raise Fehler('Release enthält das Modul nicht (modules/<id>/ fehlt).')
    log(f'{mid} {version}: ' + ('Signatur, Manifest und alle Dateien geprüft.' if signed else 'OHNE Signatur (zugelassen); Manifest und alle Dateien geprüft.'))
    return folder, 'github'


def validate(folder: Path, mid: str) -> dict:
    try:
        m = manifest.check_folder(folder)
    except manifest.Invalid as e:
        r = manifest.roh(folder)
        if r['zu_neu']:
            raise Fehler(f'{r["name"]} {r["version"]} braucht zuerst die neue Basis (Einrichtung → Updates).') from None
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


def braucht_patienten(m: dict) -> bool:
    return any(c.get('id') == 'patienten' for c in m.get('connections', []))


def patienten_zugang(m: dict) -> None:
    """Verzeichnis der Basis: Modul mit der Verbindung „patienten“ in die Gruppe ph-patienten (lesen, Meldungen ablegen), sonst heraus."""
    if OWNER or DATA != Path('/var/lib/praxisherz'):
        return                                          # Tests ohne root: nichts am System ändern
    try:
        patienten.mitglied(owner(m['module']['id']), braucht_patienten(m))
        patienten.einrichten()
    except (OSError, RuntimeError, subprocess.SubprocessError) as e:
        log(f'Verzeichnis: {type(e).__name__}')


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
    # Unverändertes teilt sich die neue Fassung mit der laufenden (teilen.py): danach nie in eine Datei hineinschreiben. chmod und chown unten ändern daran nichts,
    # geteilt wird nur, was schon dieselben Rechte und denselben Besitzer hat.
    shutil.copytree(folder, tmp / mid, symlinks=False, copy_function=teilen.kopierer(folder, teilen.ordner(base / 'current'), shutil.copy2))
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


def bestand_sichern(mid: str, neu: Path) -> int:
    """Was mit der installierten Version kam und in „neu“ (Modulordner der nächsten Version) fehlt, aufheben: Regelpakete der Auswertung und Scores des
    Fragebogens (die stehen erst nach dem ersten Öffnen der Seite in der Datenbank), Ort siehe BESTAND. Die Module lesen sie weiter (Pakete::lesen,
    Zusatz::bestand). Nie wird eine höhere Fassung durch eine kleinere ersetzt; nach einem Rücksprung schaden sie nicht. Fehler gehen hinaus: Lieber kein
    Update als ein fehlender Vertrag."""
    if mid not in BESTAND:
        return 0
    from . import regelpakete
    quelle, ablage = BESTAND[mid]
    alt, ziel, scores = PROGRAMS / mid / 'current' / quelle, DATA / 'lizenz' / ablage, mid == 'fragebogen'

    def kopf(p: Path) -> dict:
        try:
            d = json.loads(p.read_bytes()) if p.is_file() and not p.is_symlink() else None
        except (ValueError, RecursionError):
            d = None
        return d if isinstance(d, dict) and type(d.get('version' if scores else 'fassung')) is int else {}

    def fassung(d: dict) -> int:
        return d.get('version' if scores else 'fassung', -1)
    n = frueher = 0
    for q in sorted(alt.rglob('*.json')):
        rel = q.relative_to(alt)
        if (neu / quelle / rel).is_file():
            continue
        d = kopf(q)
        # Nur echte Inhalte an ihrem Ort; anderes (goae.json, hinweise/) gehört immer zur Version des Moduls
        passt = regelpakete.zusatz_passt(f'fragebogen/scores/{q.stem}', d) if scores else bool(d) and f'{regelpakete._ort(d)}.json' == rel.as_posix()
        if not passt:
            frueher += rel.parts[0] in ('kv', 'hzv', 'kranz')
            continue
        z = ziel / rel
        if fassung(kopf(z)) >= fassung(d):
            continue
        for o in reversed([z.parent, *z.parent.parents][:len(z.relative_to(DATA / 'lizenz').parts) - 1]):
            if not o.is_dir():
                o.mkdir(mode=0o755, parents=True)
            os.chmod(o, 0o755)
        tmp = z.with_name(f'.neu-{os.getpid()}')          # Update und Sicherung können zugleich laufen
        tmp.unlink(missing_ok=True)
        with open(os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o644), 'wb') as f:
            f.write(q.read_bytes())
            f.flush()
            os.fsync(f.fileno())
        os.chmod(tmp, 0o644)
        os.replace(tmp, z)
        n += 1
    if n:
        log(f'{mid}: {n} ' + ('Score(s)' if scores else 'Regelpaket(e)') + ' der bisherigen Version aufgehoben.')
    if frueher:
        log(f'{mid}: {frueher} Regelpaket(e) in früherem Aufbau lassen sich nicht aufheben. Bitte unter Einrichtung → Verbindungen → '
            '„Freischaltung und Forum“ die Zusatzinhalte laden.')
    return n


def _switch(mid: str, target: Path) -> None:
    base = PROGRAMS / mid
    link = base / '.current.neu'
    link.unlink(missing_ok=True)
    link.symlink_to(os.path.relpath(target, base))
    os.replace(link, base / 'current')


def cleanup(mid: str, vorige: str | None = None) -> None:
    keep = {*local_releases(mid)[-KEEP_RELEASES:], vorige}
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
    # Häufig Gebrauchtes zuerst: PHP geht die Liste bei jedem Dateizugriff von vorn durch und löst jeden Eintrag neu auf. Die Reihenfolge ändert nichts an der Erlaubnis.
    patienten_ordner = ['/var/lib/praxisherz/patienten/', '/var/spool/praxisherz/patienten/'] if braucht_patienten(m) else []
    readable = [f'/opt/praxisherz/{mid}/', f'/var/lib/praxisherz/{mid}/', '/opt/praxisherz/core/', f'/etc/praxisherz/verbindungen/module/{mid}.json',
                f'/etc/praxisherz/schluessel/{mid}.key', f'/var/spool/praxisherz/arbeitsplatz/{mid}/', *patienten_ordner[:1],
                *(x['path'] + '/' for x in m.get('exchange', [])), f'/run/praxisherz/{mid}/',
                f'/etc/praxisherz/verbindungen/zugang/{mid}.json', '/var/lib/praxisherz/drucker/status.json', f'/var/spool/praxisherz/ablage/{mid}/',
                f'/var/spool/praxisherz/nachrichten/{mid}/', f'/var/spool/praxisherz/ki/{mid}/',
                f'/var/spool/praxisherz/google/{mid}/', f'/etc/praxisherz/verbindungen/google/{mid}.json',
                '/etc/praxisherz/ca/ca.crt', '/etc/praxisherz/ca/server.crt', '/tmp/', '/usr/bin/', '/usr/share/fonts/', '/usr/share/fonts-dejavu-core/',
                *patienten_ordner[1:],
                *LIZENZ_ORDNER.get(mid, ()), *STIFT_DATEI.get(mid, ()),
                *(['/var/lib/praxisherz/firewall/status.json'] if m.get('firewall') else [])]
    return '\n'.join([
        f'; Praxisherz, Modul {mid}: eigene php-fpm-Instanz als ph-{mid}. Von der Modulverwaltung geschrieben; Änderungen gehen verloren.',
        '[global]', 'error_log = syslog', f'syslog.ident = praxisherz-{mid}-php', 'log_level = warning', 'daemonize = no', '',
        f'[{mid}]', f'listen = /run/praxisherz/{mid}/web.sock',
        f'; Der Ordner /run/praxisherz/{mid} (0750, ph-{mid}:www-data) lässt nur das Modul und nginx hinein.', 'listen.mode = 0666',
        'pm = ondemand', 'pm.max_children = 8', 'pm.process_idle_timeout = 60s', 'pm.max_requests = 5000',
        # Auffangnetz: max_execution_time zählt Wartezeit auf Programme und Netz nicht; hängende Anfragen belegten sonst auf Dauer die acht Plätze.
        'request_terminate_timeout = 300s', 'clear_env = yes',
        'catch_workers_output = yes', 'decorate_workers_output = no', f'env[PRAXISHERZ_MODUL] = {mid}', 'env[PATH] = /usr/bin:/bin',
        f'env[HOME] = /var/lib/praxisherz/{mid}', 'env[TMPDIR] = /tmp',
        'php_admin_value[open_basedir] = ' + ':'.join(readable), 'php_admin_value[date.timezone] = Europe/Berlin',
        'php_admin_value[disable_functions] = exec,passthru,shell_exec,system,popen,pcntl_exec,dl',
        'php_admin_flag[display_errors] = off', 'php_admin_flag[display_startup_errors] = off', 'php_admin_flag[log_errors] = on',
        # Fehler von PHP mit ihrer Dringlichkeit ins Systemprotokoll statt nur nach /var/log/nginx/error.log
        'php_admin_value[error_log] = syslog', f'php_admin_value[syslog.ident] = praxisherz-{mid}-php',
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
        f' -/var/spool/praxisherz/google/{mid} -/var/spool/praxisherz/arbeitsplatz/{mid}'
        + (' -/var/spool/praxisherz/patienten' if braucht_patienten(m) else '')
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


def fpm_nachziehen() -> list[str]:
    """php-fpm-Einstellungen der installierten Module an diese Basis angleichen, ohne neue Modulversion (install.sh, bevor es deren Webdienste ohnehin
    neu startet). Geschrieben wird nur, was abweicht; liefert die geänderten Module. Scheitert eines, behält es seine Datei, und die anderen gehen weiter."""
    STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    geaendert: list[str] = []
    with open(STATE / '.sperre', 'a') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except OSError:
            log('Einstellungen der Webdienste nicht angeglichen: Es wird gerade ein Modul installiert.')
            return []
        for mid, m in sorted(installed().items()):
            datei = ETC / mid / 'php-fpm.conf'
            if not m.get('web') or m['web']['protocol'] != 'fastcgi' or not datei.is_file():
                continue                          # ohne Datei ist die Installation nicht fertig: Das holt „Module“ nach
            try:
                neu = fpm_conf(m)
                if datei.read_text(encoding='utf-8') != neu:
                    _write(datei, neu, 0o644)
                    geaendert.append(mid)
            except (OSError, ValueError, KeyError, TypeError) as e:
                log(f'{mid}: Einstellungen des Webdienstes nicht angeglichen ({type(e).__name__}); es läuft mit den bisherigen weiter.')
    if geaendert:
        log('Einstellungen der Webdienste angeglichen: ' + ', '.join(geaendert) + '.')
    return geaendert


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
    if not without_systemd():
        firewall.modul_ports_nachziehen()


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


def drucker_names(mid: str) -> list[str]:
    """Virtuelle Drucker des Moduls (eigene Einheiten, laufen als Modulbenutzer)."""
    return sorted(p.name for p in UNITS.glob(f'praxisherz-drucker-{mid}-*') if UNIT_NAME.match(p.name))


def stop(mid: str) -> None:
    # Zeitgeber und Pfad-Einheiten zuerst: sie könnten einen eben angehaltenen Dienst gleich wieder starten.
    for n in sorted(unit_names(mid), key=lambda n: n.endswith('.service')):
        _systemctl('stop', n)


def drucker_anhalten(mid: str) -> list[str]:
    """Laufende virtuelle Drucker des Moduls anhalten (sie schreiben in den Datenordner). Liefert, was danach wieder starten muss."""
    liefen = []
    for n in drucker_names(mid):
        r = _systemctl('is-active', n)
        if r is not None and r.returncode == 0:
            liefen.append(n)
        _systemctl('stop', n)
    return liefen


def _snap_zeit(p: Path) -> int:
    """Zeitstempel am Ende des Ordnernamens „<version>-<ns>“; nach dem Namen sortiert läge „beta.10“ vor „beta.9“."""
    ende = p.name.rsplit('-', 1)[-1]
    return int(ende) if ende.isdigit() else 0


def _hart(mid: str):
    muster = UNVERAENDERLICH.get(mid)
    return (lambda rel: bool(muster.fullmatch(rel))) if muster else None


def snapshot(mid: str, version: str, anhalten=None) -> Path | None:
    """Kopie des Datenordners als Rückweg. Mit „anhalten“ (Funktion) in zwei Durchgängen: große Dateien vorab bei laufendem Modul, dann
    anhalten, dann Datenbanken und alles inzwischen Geänderte – so ist der Stand stimmig und das Modul steht nur kurz.
    Neu ladbare Teile (NEU_LADBAR) fehlen darin; restore() übernimmt sie aus dem bisherigen Datenordner."""
    data = DATA / mid
    if not data.is_dir():
        if anhalten:
            anhalten()
        return None
    ohne, hart = NEU_LADBAR.get(mid, ()), _hart(mid)
    target = STATE / 'schnappschuesse' / mid / f'{version}-{time.time_ns()}'
    target.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
    os.chmod(target.parent, 0o700)
    schnappschuesse_aufraeumen(mid)                            # erst Platz schaffen, dann prüfen und kopieren; der letzte bleibt, bis der neue fertig ist
    zu_wenig = dateien.platz_fehlt(target.parent, dateien.groesse(data, ohne, hart))
    if zu_wenig:
        raise Fehler(zu_wenig + ' Das Modul läuft unverändert weiter.')
    try:
        if anhalten:
            dateien.kopieren(data, target, ohne, hart, vorab=True)
            anhalten()
        dateien.kopieren(data, target, ohne, hart)
    except BaseException:
        shutil.rmtree(target, ignore_errors=True)   # halber Schnappschuss (z. B. Datenträger voll): nie als Rückweg, Platz freigeben
        raise
    schnappschuesse_aufraeumen(mid)
    return target


def _gelungen_merken(mid: str, snap: Path | None) -> None:
    """Nach einem gelungenen Update: Nur eine so gemerkte Kopie wird später entbehrlich, nie die eines gescheiterten."""
    if snap is not None:
        alle = read_status().get('gelungen')
        set_status(gelungen={**(alle if isinstance(alle, dict) else {}), mid: {'kopie': snap.name, 'zeit': int(time.time())}})


def _gesichert_seit(mid: str, zeit: int) -> bool:
    """Begann nach „zeit“ eine Sicherung, die gelungen ist und dieses Modul ohne Hinweis enthält? Im Zweifel nein."""
    from . import sicherung
    try:
        if not sicherung.settings().get('ziel') or not (installed().get(mid) or {}).get('backup', {}).get('paths'):
            return False
        s = sicherung.read_status()['letzte_sicherung']
        return s['ok'] is True and int(s['zeit']) - int(s['dauer']) > zeit and not any(str(h).startswith(f'{mid}:') for h in s['hinweise'])
    except (OSError, ValueError, KeyError, TypeError, AttributeError):
        return False


def entbehrlich(mid: str, snaps: list[Path]) -> list[Path]:
    """Was von den Schnappschüssen eines Moduls (älteste zuerst) weg kann: alle bis auf den jüngsten; auch der jüngste, wenn sein Update seit
    SNAPSHOT_GELUNGEN gelungen und seitdem gesichert ist – danach benutzt ihn niemand mehr. Ohne eingerichtete Sicherung bleibt er."""
    weg = snaps[:-KEEP_SNAPSHOTS]
    alle = read_status().get('gelungen')
    g = alle.get(mid) if isinstance(alle, dict) else None
    if snaps and isinstance(g, dict) and g.get('kopie') == snaps[-1].name and isinstance(g.get('zeit'), int) \
            and time.time() - g['zeit'] >= SNAPSHOT_GELUNGEN and _gesichert_seit(mid, g['zeit']):
        weg = snaps
    return weg


def schnappschuesse_aufraeumen(mid: str | None = None, behalten: int = KEEP_SNAPSHOTS, nachts: bool = False) -> None:
    """Höchstens „behalten“ Schnappschüsse je Modul, ältere als SNAPSHOT_TAGE nur, solange es der neueste ist. nachts: dazu, was entbehrlich() nennt."""
    wurzel = STATE / 'schnappschuesse'
    grenze = (time.time() - SNAPSHOT_TAGE * 86400) * 1e9
    for ordner in ([wurzel / mid] if mid else sorted(wurzel.iterdir()) if wurzel.is_dir() else []):
        if not ordner.is_dir() or ordner.name == 'core':
            continue
        snaps = sorted((p for p in ordner.iterdir() if p.is_dir()), key=_snap_zeit)
        for n, alt in enumerate(snaps):
            if n < len(snaps) - behalten or (n < len(snaps) - 1 and _snap_zeit(alt) < grenze):
                shutil.rmtree(alt, ignore_errors=True)
        for alt in entbehrlich(ordner.name, snaps) if nachts else []:
            shutil.rmtree(alt, ignore_errors=True)


def aufraeumen() -> None:
    """Nächtlicher Schritt: alte und entbehrliche Schnappschüsse der Module entfernen (nie während einer Installation)."""
    STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    with open(STATE / '.sperre', 'w') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        schnappschuesse_aufraeumen(nachts=True)


def _ohne_verweis(wurzel: Path, rel: str) -> bool:
    """Ist kein Ordner auf dem Weg zu wurzel/rel ein Verweis?"""
    p = wurzel
    for teil in rel.split('/')[:-1]:
        p = p / teil
        if p.is_symlink():
            return False
    return True


def _ein_datentraeger(a: Path, b: Path) -> bool:
    return a.stat().st_dev == b.stat().st_dev


def restore(mid: str, snap: Path) -> None:
    """Datenordner aus dem Schnappschuss zurückholen. Auf demselben Datenträger zieht der Schnappschuss selbst um (braucht keinen Platz, er ist
    damit verbraucht), sonst wird er kopiert. Der bisherige Ordner verschwindet erst danach; neu ladbare Teile, die im Schnappschuss fehlen
    (NEU_LADBAR), ziehen aus ihm um."""
    data = DATA / mid
    if not snap.is_dir():
        raise Fehler('Der Schnappschuss der Daten fehlt; die Daten bleiben unverändert.')
    neu = data.with_name(data.name + '.zurueck')
    alt = data.with_name(data.name + '.vorher')
    if not data.exists() and alt.is_dir():
        os.rename(alt, data)        # ein früherer Rückweg brach genau zwischen den beiden Umbenennungen ab
    shutil.rmtree(neu, ignore_errors=True)
    shutil.rmtree(alt, ignore_errors=True)
    umziehen = _ein_datentraeger(snap, DATA)
    quelle = snap if umziehen else neu
    try:
        if not umziehen:
            zu_wenig = dateien.platz_fehlt(DATA, dateien.groesse(snap), dateien.GB // 20)
            if zu_wenig:
                raise Fehler(zu_wenig + ' Die Daten bleiben unverändert.')
            dateien.kopieren(snap, neu)
        if os.geteuid() == 0 and not OWNER:
            # Schnappschüsse älterer Fassungen gehören ganz root: Was root gehört, bekommt wieder der Modulbenutzer.
            user = pwd.getpwnam(owner(mid))
            dateien.besitz_setzen(quelle, user.pw_uid, user.pw_gid, nur_von=0)
    except BaseException:
        shutil.rmtree(neu, ignore_errors=True)
        raise
    had = data.exists()
    if had:
        os.rename(data, alt)
    try:
        os.rename(quelle, data)
    except OSError:
        if had:
            os.rename(alt, data)
        raise
    if had:
        for rel in NEU_LADBAR.get(mid, ()):
            q, z = alt / rel, data / rel
            if os.path.lexists(q) and not os.path.lexists(z) and z.parent.is_dir() and _ohne_verweis(alt, rel) and _ohne_verweis(data, rel):
                os.rename(q, z)
        shutil.rmtree(alt, ignore_errors=True)


# ---- Abläufe -----------------------------------------------------------------------------------------------------
def install(mid: str, version: str | None = None, nur_signiert: bool = False) -> str:
    """Installieren oder aktualisieren. Liefert die Meldung für das Webinterface."""
    if not ID.match(mid) or mid == 'core':
        raise Fehler('Modul-ID ungültig.')
    have = installed().get(mid)
    if not have and mid in zu_neu():
        z = zu_neu()[mid]            # nie durch eine ältere Fassung ersetzen: Die Daten sind schon auf dem neueren Stand
        raise Fehler(f'{z["name"]} {z["version"]} ist eingespielt und braucht eine neuere Basis. Bitte zuerst die Basis aktualisieren (Einrichtung → Updates).')
    current = have['module']['version'] if have else None
    work = STATE / 'arbeit' / mid
    set_status(running={'action': 'aktualisieren' if have else 'installieren', 'id': mid, 'step': 'laden', 'since': int(time.time())})
    folder, origin = fetch(mid, version, current, work, nur_signiert)
    m = validate(folder, mid)
    missing = [r for r in m['module'].get('requires', []) if r not in installed()]
    if missing:
        raise Fehler(f'{m["module"]["name"]} braucht zuerst das Modul „{", ".join(missing)}“. Bitte dieses vorher installieren.')
    new = m['module']['version']
    if current is not None and not release.newer(new, current):
        raise Fehler(f'{mid} {new} ist nicht neuer als die installierte Version {current}.')
    if have and busy(have):
        raise Fehler(f'{have["module"]["name"]} ist gerade beschäftigt (z. B. laufende Zahlung). Bitte später erneut versuchen.')
    log(f'{mid}: {"Aktualisierung " + current + " → " if current else "Installation "}{new} ({origin}) gestartet.')
    set_status(running={'action': 'aktualisieren' if have else 'installieren', 'id': mid, 'step': 'installieren', 'since': int(time.time())})
    # Erst Pakete und Benutzer (scheitert das, ist noch nichts kopiert und nichts angehalten), dann der Schnappschuss.
    packages(m)
    disable_package_services(m)
    account(mid)
    patienten_zugang(m)
    angehalten = False
    drucker_liefen: list[str] = []

    def anhalten() -> None:
        nonlocal angehalten
        angehalten = True
        stop(mid)
        drucker_liefen.extend(drucker_anhalten(mid))

    try:
        bestand_sichern(mid, folder)
        snap = snapshot(mid, current, anhalten) if have else None
        previous = deploy(folder, m)
    except BaseException as e:
        # Nach dem Anhalten darf das Modul nie stehen bleiben (z. B. voller Datenträger): alte Fassung wieder starten.
        shutil.rmtree(work, ignore_errors=True)
        if angehalten:
            _wieder_starten(mid)
            _drucker_starten(drucker_liefen)
        if isinstance(e, OSError) and e.errno == errno.ENOSPC:
            raise Fehler('Der Datenträger ist voll. Das Modul läuft unverändert weiter.') from None
        raise
    try:
        names = units(PROGRAMS / mid / 'current', m)
        register()
        partners = exchanges() - {mid}
        haken = 'update' if have else 'install'
        r = hook(m, haken, {'PRAXISHERZ_VORHER': current or ''})
        if r is not None and r.returncode != 0:
            raise Fehler(f'Haken {haken} fehlgeschlagen: ' + (r.stderr or r.stdout).strip()[-300:])
        if any(c.get('id') == 'postfaecher' for c in m.get('connections', [])):
            # Postfächer, die der Haken aus dem Modul an die Basis übergibt, vor dem Start eintragen und verteilen
            _run([VERTEILEN, 'verteilen'], timeout=120)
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
        if have and previous is not None and previous != (PROGRAMS / mid / 'current').resolve():
            stop(mid)
            _switch(mid, previous)
            daten = ''
            if snap is not None:
                try:
                    restore(mid, snap)
                except (Fehler, OSError) as e3:
                    grund = str(e3) if isinstance(e3, Fehler) else f'Fehler beim Zurückholen ({type(e3).__name__}).'
                    log(f'{mid}: Daten nicht zurückgeholt: {grund} Schnappschuss: {snap}')
                    daten = f' Achtung: Die Daten von vor dem Update ließen sich nicht zurückholen: {grund} Bitte unter Einrichtung → Sicherung wiederherstellen.'
            try:
                old = validate(PROGRAMS / mid / 'current', mid)
                start(units(PROGRAMS / mid / 'current', old))
                register()
            except Fehler as e2:
                log(f'{mid}: Rücksprung unvollständig: {e2}')
            log(f'{mid}: auf {current} zurückgesprungen.')
            raise Fehler(f'{str(e)[:100] if daten else e} Zurück auf {current}.{daten}') from None
        _remove(mid, m, delete_data=False, run_hook=False)
        raise e from None
    finally:
        _drucker_starten(drucker_liefen)
        shutil.rmtree(work, ignore_errors=True)
    _gelungen_merken(mid, snap)
    cleanup(mid, current)
    log(f'{mid}: {new} {"aktualisiert" if have else "installiert"}.')
    return f'{m["module"]["name"]} {new} ' + ('aktualisiert, Dienste neu gestartet.' if have else 'installiert. Rechte vergeben unter Einrichtung → Benutzer und Gruppen.')


def _drucker_starten(names: list[str]) -> None:
    """Vor dem Schnappschuss angehaltene virtuelle Drucker wieder starten (falls es sie noch gibt)."""
    for n in names:
        if (UNITS / n).is_file():
            _systemctl('start', n)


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


def _remove(mid: str, m: dict | None, delete_data: bool, run_hook: bool = True) -> None:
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
    if not delete_data:
        bestand_sichern(mid, BUNDLED / mid)          # eine spätere Installation bringt sie nicht mehr mit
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
        if req is not None:
            _anfrage(req)
        check()
    if req is None:
        sicherheit_einspielen()


def _anfrage(req: dict) -> None:
    try:
        msg = dispatch(req)
        set_status(running=None, last={'ok': True, 'message': msg[:400], 'time': int(time.time())})
    except (Fehler, update.Fehler, release.Fehler, OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError) as e:
        msg = str(e) if isinstance(e, (Fehler, update.Fehler, release.Fehler)) else f'Vorgang fehlgeschlagen ({type(e).__name__}).'
        log(f'Abgebrochen: {msg}' + ('' if isinstance(e, (Fehler, update.Fehler, release.Fehler)) else f' [{type(e).__name__}: {str(e)[:300]}]'))
        set_status(running=None, last={'ok': False, 'message': msg[:400], 'time': int(time.time())})
