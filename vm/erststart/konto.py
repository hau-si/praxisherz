#!/usr/bin/env python3
"""Praxisherz (fertige VM): erstes Passwort für den Wartungszugang beim ersten Start, ohne Eingabe.

Läuft vor der Installation (praxisherz-erststart.service). Das Konto `praxisadmin` liegt gesperrt im Abbild; hier bekommt es ein
zufälliges Passwort, das beim ersten Anmelden geändert werden muss (`passwd -e`). Das Passwort steht auf der ersten Konsole und auf dem
Anmeldebildschirm (/etc/issue.d/praxisherz-passwort.issue), bis es geändert ist (dann entfernt praxisherz-vorbereiten den Hinweis).
Ist schon ein Passwort gesetzt (Neustart mitten in der Einrichtung), passiert nichts. Es wird nichts abgefragt, damit der Start
ohne Eingabe durchläuft (Wunsch des Nutzers 16.12.2026). Das Konto braucht man nur für Wartung am Server (Konsole oder SSH).
"""
from __future__ import annotations

import os
import secrets
import subprocess
import sys
from pathlib import Path

KONTO = 'praxisadmin'
HINWEIS = Path('/etc/issue.d/praxisherz-passwort.issue')
# Ohne leicht verwechselbare Zeichen (0/O, 1/l/I), damit man es vom Bildschirm abtippen kann; deutsche Tastatur: kein y/z.
ZEICHEN = 'abcdefghijkmnpqrstuvwx23456789'


def gesperrt(konto: str = KONTO, lauf=subprocess.run) -> bool:
    """`passwd -S` meldet „L“ (gesperrt) oder „NP“ (kein Passwort), solange noch keines gesetzt wurde."""
    r = lauf(['passwd', '-S', konto], capture_output=True, text=True)
    teile = r.stdout.split()
    return r.returncode != 0 or len(teile) < 2 or teile[1] in ('L', 'NP')


def erzeugen(zufall=secrets.choice) -> str:
    """Vier Gruppen zu vier Zeichen, z. B. „k7mq-x3ra-…“: rund 78 Bit, gut abzutippen."""
    return '-'.join(''.join(zufall(ZEICHEN) for _ in range(4)) for _ in range(4))


def setzen(passwort: str, konto: str = KONTO, lauf=subprocess.run) -> None:
    lauf(['chpasswd'], input=f'{konto}:{passwort}\n', text=True, check=True)
    lauf(['passwd', '-u', konto], capture_output=True)
    lauf(['passwd', '-e', konto], capture_output=True, check=True)    # beim ersten Anmelden ändern


def hinweis_text(passwort: str) -> str:
    return (f'Wartungszugang: Benutzer {KONTO}, erstes Passwort  {passwort}\n'
            'Beim ersten Anmelden (hier oder per SSH) muss es geändert werden; danach verschwindet dieser Hinweis.\n\n')


def hinweis_schreiben(passwort: str, ziel: Path = HINWEIS) -> None:
    ziel.parent.mkdir(parents=True, exist_ok=True)
    fd = os.open(ziel, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)   # nur root (agetty) liest ihn
    with os.fdopen(fd, 'w', encoding='utf-8') as f:
        f.write(hinweis_text(passwort))


def main(ausgabe=print) -> int:
    if not gesperrt():
        return 0
    passwort = erzeugen()
    setzen(passwort)
    hinweis_schreiben(passwort)
    if sys.stdout.isatty():
        ausgabe('\033[H\033[2J', end='')   # Startmeldungen vom Bildschirm nehmen
    ausgabe('Willkommen bei Praxisherz.')
    ausgabe(hinweis_text(passwort), end='')
    return 0


if __name__ == '__main__':
    sys.exit(main())
