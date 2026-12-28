#!/usr/bin/env python3
"""Praxisherz (fertige VM): erstes Passwort für den Wartungszugang beim ersten Start, ohne Eingabe.

Läuft vor der Installation (praxisherz-erststart.service). Das Konto `praxisadmin` liegt gesperrt im Abbild; hier bekommt es ein
zufälliges Passwort. Es muss nicht geändert werden (Wunsch des Nutzers 17.12.2026) und steht auf dem Schlüsselblatt der Sicherung
(/etc/praxisherz/wartungszugang.json, nur root). Auf dem Anmeldebildschirm (/etc/issue.d/praxisherz-passwort.issue) steht es, bis das
Schlüsselblatt als gedruckt bestätigt ist. Ändert jemand das Passwort selbst, entfernt `praxisherz-konto --pruefen` (bei jedem Start) Hinweis
und Ablage, damit kein veraltetes Passwort auf dem Blatt landet.
Ist schon ein Passwort gesetzt (Neustart mitten in der Einrichtung), passiert nichts. Es wird nichts abgefragt, damit der Start
ohne Eingabe durchläuft (Wunsch des Nutzers 16.12.2026). Das Konto braucht man nur für Wartung am Server (Konsole oder SSH).
"""
from __future__ import annotations

import json
import os
import secrets
import subprocess
import sys
from pathlib import Path

KONTO = 'praxisadmin'
HINWEIS = Path('/etc/issue.d/praxisherz-passwort.issue')
ABLAGE = Path('/etc/praxisherz/wartungszugang.json')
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


def shadow(konto: str = KONTO, lauf=subprocess.run) -> str:
    """Hash aus /etc/shadow; ändert sich, sobald jemand das Passwort ändert."""
    r = lauf(['getent', 'shadow', konto], capture_output=True, text=True)
    teile = r.stdout.split(':')
    return teile[1] if r.returncode == 0 and len(teile) > 1 else ''


def ablegen(passwort: str, ziel: Path = ABLAGE, lauf=subprocess.run) -> None:
    ziel.parent.mkdir(parents=True, exist_ok=True)
    fd = os.open(ziel, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)
    with os.fdopen(fd, 'w', encoding='utf-8') as f:
        json.dump({'konto': KONTO, 'passwort': passwort, 'shadow': shadow(lauf=lauf)}, f)


def pruefen(ziel: Path = ABLAGE, hinweis: Path = HINWEIS, lauf=subprocess.run) -> bool:
    """Passwort inzwischen von Hand geändert? Dann Ablage und Hinweis entfernen. True = Ablage gilt noch."""
    try:
        daten = json.loads(ziel.read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return False
    if daten.get('shadow') and daten['shadow'] == shadow(lauf=lauf):
        return True
    ziel.unlink(missing_ok=True)
    hinweis.unlink(missing_ok=True)
    return False


def hinweis_text(passwort: str) -> str:
    # Zeilen unter 80 Zeichen (Konsole der VM, Meldung des Nutzers 17.12.2026); die Browser-Adresse steht danach ganz unten (praxisherz.issue).
    return (f'Wartung (Konsole/SSH): Benutzer {KONTO}, Passwort {passwort}\n'
            '(steht auch auf dem Schlüsselblatt; verschwindet nach „gedruckt“)\n\n')


def hinweis_schreiben(passwort: str, ziel: Path = HINWEIS) -> None:
    ziel.parent.mkdir(parents=True, exist_ok=True)
    fd = os.open(ziel, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)   # nur root (agetty) liest ihn
    with os.fdopen(fd, 'w', encoding='utf-8') as f:
        f.write(hinweis_text(passwort))


def main(ausgabe=print, argv=None) -> int:
    if (argv if argv is not None else sys.argv[1:]) == ['--pruefen']:
        pruefen()
        return 0
    if not gesperrt():
        return 0
    passwort = erzeugen()
    setzen(passwort)
    ablegen(passwort)
    hinweis_schreiben(passwort)
    if sys.stdout.isatty():
        ausgabe('\033[H\033[2J', end='')   # Startmeldungen vom Bildschirm nehmen
    ausgabe('Willkommen bei Praxisherz.')
    ausgabe(hinweis_text(passwort), end='')
    return 0


if __name__ == '__main__':
    sys.exit(main())
