#!/usr/bin/env python3
"""Praxisherz: Dateien für den ersten Start der fertigen VM zusammenstellen (Verzeichnisbaum wie im Zielsystem).

  VM_KANAL=stabil|beta dateien.py ZIELORDNER      (Vorgabe stabil: Abbilder zum Herunterladen kommen nur aus main)

Das Erststart-Programm ist dasselbe wie bei der Start-ISO (iso/holen.py); dazu die Release-Schlüssel, die Adressen des Lizenzservers und vm/erststart.
"""
from __future__ import annotations

import os
import shutil
import sys
from pathlib import Path

HIER = Path(__file__).resolve().parent
WURZEL = HIER.parent

# Quelle (relativ zum Repository) -> Ziel im System
DATEIEN = {
    'iso/holen.py': 'usr/local/sbin/praxisherz-holen',
    'vm/erststart/konto.py': 'usr/local/sbin/praxisherz-konto',
    'vm/erststart/gastdienste.sh': 'usr/local/sbin/praxisherz-gastdienste',
    'installer/lizenz/server.json': 'usr/share/praxisherz-iso/lizenz/server.json',
    'vm/erststart/praxisherz-erststart.service': 'etc/systemd/system/praxisherz-erststart.service',
    'vm/erststart/vorbereiten.sh': 'usr/local/sbin/praxisherz-vorbereiten',
    'vm/erststart/praxisherz-vorbereiten.service': 'etc/systemd/system/praxisherz-vorbereiten.service',
    'vm/erststart/praxisherz-gastdienste.service': 'etc/systemd/system/praxisherz-gastdienste.service',
    'vm/erststart/wait-online.conf': 'etc/systemd/system/systemd-networkd-wait-online.service.d/10-praxisherz.conf',
    'vm/erststart/grub.cfg': 'etc/default/grub.d/99-praxisherz.cfg',
    'vm/erststart/01-praxisherz.yaml': 'etc/netplan/01-praxisherz.yaml',
    'vm/erststart/10-praxisherz.conf': 'etc/ssh/sshd_config.d/10-praxisherz.conf',
    'vm/erststart/praxisherz.issue': 'etc/issue.d/praxisherz.issue',
}


LOKAL = '/usr/share/praxisherz-iso/basis'


def optionen(kanal: str) -> str:
    """Startoptionen des Erststart-Programms: stabil = Endversionen (Abbilder aus main), unsigniert oder ohne Endversion nur nach Warnung; beta = Vorabversionen."""
    if kanal not in ('stabil', 'beta'):
        raise SystemExit(f'Kanal unbekannt: {kanal}')
    # Unsigniert nur nach Warnung; ohne Endversion nimmt stabil die neueste Vorabversion.
    # --lokal: die beim Bauen hineingelegte Basis (vm/bauen.sh, BASIS_ORDNER) ohne Download und ohne Lizenzschlüssel installieren;
    # den Schlüssel trägt die Praxis danach im Browser ein (Wunsch des Nutzers 16.12.2026). Fehlt sie, fragt der Server wie früher am Bildschirm.
    # --ohne-rueckfrage: nicht signierte Versionen nur mit Warnung, damit der erste Start ohne Eingabe durchläuft (Wunsch des Nutzers 16.12.2026).
    lokal = ' --ohne-rueckfrage --lokal ' + LOKAL
    return ('--kanal stabil --unsigniert-erlauben --vorabversion-erlauben' if kanal == 'stabil' else '--kanal beta --unsigniert-erlauben') + lokal


def erzeugen(ziel: Path, kanal: str = 'stabil') -> list[str]:
    geschrieben = []
    env = ziel / 'etc/praxisherz-erststart.env'
    env.parent.mkdir(parents=True, exist_ok=True)
    env.write_text(f'PRAXISHERZ_OPTIONEN="{optionen(kanal)}"\n', encoding='ascii')
    env.chmod(0o644)
    geschrieben.append('etc/praxisherz-erststart.env')
    for quelle, pfad in DATEIEN.items():
        z = ziel / pfad
        z.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(WURZEL / quelle, z)
        z.chmod(0o755 if pfad.startswith('usr/local/sbin/') else (0o600 if pfad.startswith('etc/netplan/') else 0o644))
        geschrieben.append(pfad)
    keys = sorted((WURZEL / 'installer' / 'release-keys').glob('*.pem'))
    if not keys:
        raise SystemExit('Keine Release-Schlüssel in installer/release-keys.')
    for k in keys:
        z = ziel / 'usr/share/praxisherz-iso/release-keys' / k.name
        z.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(k, z)
        z.chmod(0o644)
        geschrieben.append(str(z.relative_to(ziel)))
    return geschrieben


if __name__ == '__main__':
    if len(sys.argv) != 2:
        raise SystemExit(__doc__)
    erzeugen(Path(sys.argv[1]), os.environ.get('VM_KANAL', 'stabil'))
