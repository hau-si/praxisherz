"""Verzeichnis der Basis (Praxis → Verzeichnis): Ordner und Rechte (als root).

Das Verzeichnis selbst pflegt die Basis in PHP (core/php/Verzeichnis.php, als ph-core). Hier nur, was root tun muss:

- Ordner /var/lib/praxisherz/patienten (ph-core:ph-patienten, 2750) und /var/spool/praxisherz/patienten (Meldungen der Module, 3770).
- Module mit der Verbindung „patienten“ gehören zur Gruppe ph-patienten (module.account): sie lesen die Datei und legen Meldungen ab.
"""
import grp
import os
import pwd
import shutil
import subprocess
from pathlib import Path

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
