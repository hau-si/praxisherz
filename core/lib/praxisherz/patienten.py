"""Patientenverzeichnis der Basis (Praxis → Patienten): Ordner, Rechte und die einmalige Übernahme des früheren Telefonbuchs (als root).

Das Verzeichnis selbst pflegt die Basis in PHP (core/php/Verzeichnis.php, als ph-core). Hier nur, was root tun muss:

- Ordner /var/lib/praxisherz/patienten (ph-core:ph-patienten, 2750) und /var/spool/praxisherz/patienten (Meldungen der Module, 3770).
- Module mit der Verbindung „patienten“ gehören zur Gruppe ph-patienten (module.account): sie lesen die Datei und legen Meldungen ab.
- Übernahme: Gibt es das Verzeichnis noch nicht, aber das Telefonbuch des Moduls Telefon (bis Telefon 0.1.0-beta.127 dessen eigene Datei),
  wird diese Datei einmal stimmig kopiert (SQLite-Sicherung, auch mit WAL). Die Basis stellt sie beim ersten Öffnen auf Fassung 4 um.
"""
import grp
import json
import os
import re
import pwd
import shutil
import sqlite3
import subprocess
from pathlib import Path

E = os.environ.get
DATA = Path(E('PRAXISHERZ_PATIENTEN_DATA', '/var/lib/praxisherz/patienten'))
SPOOL = Path(E('PRAXISHERZ_PATIENTEN_SPOOL', '/var/spool/praxisherz/patienten'))
TELEFON = Path(E('PRAXISHERZ_PATIENTEN_TELEFON', '/var/lib/praxisherz/telefon/t2med/patienten.sqlite'))
GRUPPE = 'ph-patienten'
CHOWN = E('PRAXISHERZ_PATIENTEN_CHOWN', '1') == '1'


def _gibt(gruppe: str) -> bool:
    try:
        grp.getgrnam(gruppe)
        return True
    except KeyError:
        return False


def _besitz(pfad: Path, modus: int) -> None:
    os.chmod(pfad, modus)
    if CHOWN and os.geteuid() == 0:
        shutil.chown(pfad, 'ph-core', GRUPPE if _gibt(GRUPPE) else 'ph-core')


def ordner() -> None:
    """Ordner anlegen und Rechte setzen (Installer, jedes Update)."""
    for pfad, modus in ((DATA, 0o2750), (SPOOL, 0o3770)):
        if pfad.is_symlink():
            raise RuntimeError(f'{pfad} ist ein Verweis.')
        pfad.mkdir(mode=0o750, parents=True, exist_ok=True)
        _besitz(pfad, modus)
    for datei in DATA.glob('patienten.sqlite*'):
        if datei.is_file() and not datei.is_symlink():
            _besitz(datei, 0o640)


def ortsvorwahl_telefon() -> str:
    """Ortsvorwahl aus den Einstellungen des früheren Telefonbuchs (neben dessen Datei) oder ''."""
    try:
        e = json.loads((TELEFON.parent / 'einstellungen.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return ''
    vw = str(e.get('ortsvorwahl') or '') if isinstance(e, dict) else ''
    return vw if re.fullmatch(r'0[1-9][0-9]{1,5}', vw) else ''


def uebernehmen() -> bool:
    """Telefonbuch des Moduls Telefon einmal ins Verzeichnis kopieren, wenn es das Verzeichnis noch nicht gibt. True = übernommen."""
    ziel = DATA / 'patienten.sqlite'
    if ziel.exists() or not TELEFON.is_file() or TELEFON.is_symlink():
        return False
    neu = DATA / '.patienten.sqlite.neu'
    neu.unlink(missing_ok=True)
    quelle = sqlite3.connect(f'file:{TELEFON}?mode=ro', uri=True, timeout=30)
    try:
        aus = sqlite3.connect(neu)
        try:
            quelle.backup(aus)
            aus.execute('PRAGMA journal_mode=DELETE')
            aus.execute('DROP TABLE IF EXISTS imp')       # Zwischentabelle eines halb eingelesenen Imports
            vw = ortsvorwahl_telefon()
            if vw:                                         # stand beim Telefon in t2med/einstellungen.json, gehört jetzt ins Verzeichnis
                aus.execute('CREATE TABLE IF NOT EXISTS meta (k TEXT PRIMARY KEY, v TEXT NOT NULL)')
                aus.execute("INSERT OR REPLACE INTO meta (k, v) VALUES ('ortsvorwahl', ?)", (vw,))
            aus.commit()
        finally:
            aus.close()
    finally:
        quelle.close()
    _besitz(neu, 0o640)
    os.replace(neu, ziel)
    return True


def mitglied(benutzer: str, soll: bool) -> None:
    """Modulbenutzer in die Gruppe ph-patienten aufnehmen oder entfernen (wirkt beim nächsten Start seiner Dienste)."""
    if not CHOWN or os.geteuid() != 0 or not _gibt(GRUPPE):
        return
    try:
        pwd.getpwnam(benutzer)
    except KeyError:
        return
    ist = benutzer in grp.getgrnam(GRUPPE).gr_mem
    if soll and not ist:
        subprocess.run(['/usr/sbin/usermod', '-aG', GRUPPE, benutzer], capture_output=True, timeout=60)
    elif not soll and ist:
        subprocess.run(['/usr/bin/gpasswd', '-d', benutzer, GRUPPE], capture_output=True, timeout=60)


def einrichten() -> str:
    """Ordner und Rechte; beim ersten Mal das Telefonbuch übernehmen. Danach die Datei als ph-core auf die Fassung der Basis umstellen
    (nach jedem Update – sonst lesen die Module eine ältere Datei nicht, bis die Basis sie das erste Mal öffnet)."""
    ordner()
    neu = uebernehmen()
    programm = Path(__file__).resolve().parents[2] / 'bin' / 'praxisherz-patienten'
    if (DATA / 'patienten.sqlite').is_file() and CHOWN and os.geteuid() == 0 and programm.is_file():
        subprocess.run(['/usr/sbin/runuser', '-u', 'ph-core', '--', str(programm)], capture_output=True, timeout=300)
    return 'Telefonbuch des Moduls Telefon übernommen.' if neu else ''
