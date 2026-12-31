"""Verzeichnis der Basis (Praxis → Verzeichnis): Ordner und Rechte (als root).

Das Verzeichnis selbst pflegt die Basis in PHP (core/php/Verzeichnis.php, als ph-core). Hier nur, was root tun muss:

- Ordner /var/lib/praxisherz/patienten (ph-core:ph-patienten, 2750) und /var/spool/praxisherz/patienten (Meldungen der Module, 3770).
- Module mit der Verbindung „patienten“ gehören zur Gruppe ph-patienten (module.account): sie lesen die Datei und legen Meldungen ab.
"""
import grp
import os
import pwd
import subprocess
import sys
from pathlib import Path

from . import dateien

E = os.environ.get
DATA = Path(E('PRAXISHERZ_PATIENTEN_DATA', '/var/lib/praxisherz/patienten'))
SPOOL = Path(E('PRAXISHERZ_PATIENTEN_SPOOL', '/var/spool/praxisherz/patienten'))
GRUPPE = 'ph-patienten'
CHOWN = E('PRAXISHERZ_PATIENTEN_CHOWN', '1') == '1'


def _gibt(gruppe: str) -> bool:
    try:
        grp.getgrnam(gruppe)
        return True
    except KeyError:
        return False


def _besitz(pfad: Path, modus: int, ordner: bool = False) -> bool:
    besitz = None
    if CHOWN and os.geteuid() == 0:
        besitz = (pwd.getpwnam('ph-core').pw_uid, grp.getgrnam(GRUPPE if _gibt(GRUPPE) else 'ph-core').gr_gid)
    return dateien.rechte(pfad, modus, besitz, ordner)


def ordner() -> None:
    """Ordner anlegen und Rechte setzen (Installer, jedes Update)."""
    for pfad, modus in ((DATA, 0o2750), (SPOOL, 0o3770)):
        if pfad.is_symlink():
            raise RuntimeError(f'{pfad} ist ein Verweis.')
        pfad.mkdir(mode=0o750, parents=True, exist_ok=True)
        if not _besitz(pfad, modus, True):
            raise RuntimeError(f'{pfad} ist kein Ordner.')
    for datei in DATA.glob('patienten.sqlite*'):
        if not _besitz(datei, 0o640) and os.path.lexists(datei):      # -wal und -shm verschwinden jederzeit
            print(f'{datei.name} im Patientenverzeichnis ist keine gewöhnliche Datei, ihre Rechte bleiben unverändert.', file=sys.stderr)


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


def einrichten() -> None:
    """Ordner und Rechte setzen, danach die Datei als ph-core auf die Fassung der Basis umstellen (nach jedem Update – sonst lesen
    die Module eine ältere Datei nicht, bis die Basis sie das erste Mal öffnet)."""
    ordner()
    programm = Path(__file__).resolve().parents[2] / 'bin' / 'praxisherz-patienten'
    if (DATA / 'patienten.sqlite').is_file() and CHOWN and os.geteuid() == 0 and programm.is_file():
        subprocess.run(['/usr/sbin/runuser', '-u', 'ph-core', '--', str(programm)], capture_output=True, timeout=300)
