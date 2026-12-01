#!/usr/bin/env python3
"""Praxisherz (fertige VM): Passwort für den Wartungszugang beim ersten Start festlegen.

Läuft vor dem Lizenzschlüssel und der Installation (praxisherz-erststart.service, erste Konsole). Das Konto `praxisadmin` liegt gesperrt im
Abbild; hier wählt die Praxis sein Passwort (zweimal, mindestens 10 Zeichen). Ist es schon gesetzt (Neustart mitten in der Einrichtung), passiert nichts.
Das Konto braucht man nur für Wartung am Server (Konsole oder SSH); Praxisherz selbst wird im Browser eingerichtet.
"""
from __future__ import annotations

import getpass
import subprocess
import sys

KONTO = 'praxisadmin'
MINDESTENS = 10


def gesperrt(konto: str = KONTO, lauf=subprocess.run) -> bool:
    """`passwd -S` meldet „L“ (gesperrt) oder „NP“ (kein Passwort), solange noch keines gewählt wurde."""
    r = lauf(['passwd', '-S', konto], capture_output=True, text=True)
    teile = r.stdout.split()
    return r.returncode != 0 or len(teile) < 2 or teile[1] in ('L', 'NP')


def pruefen(eins: str, zwei: str) -> str:
    """Leerer Text = in Ordnung, sonst der Grund für die Ablehnung."""
    if eins != zwei:
        return 'Die beiden Eingaben stimmen nicht überein.'
    if len(eins) < MINDESTENS:
        return f'Bitte mindestens {MINDESTENS} Zeichen verwenden.'
    if eins.strip() != eins or ':' in eins or '\n' in eins:
        return 'Bitte keine Leerzeichen am Anfang oder Ende und keinen Doppelpunkt verwenden.'
    if eins.lower() in (KONTO, 'praxisherz', 'passwort123'):
        return 'Dieses Passwort ist zu leicht zu erraten.'
    return ''


def setzen(passwort: str, konto: str = KONTO, lauf=subprocess.run) -> None:
    lauf(['chpasswd'], input=f'{konto}:{passwort}\n', text=True, check=True)
    lauf(['passwd', '-u', konto], capture_output=True)


def main(eingabe=getpass.getpass, ausgabe=print) -> int:
    if not gesperrt():
        return 0
    if sys.stdout.isatty():
        ausgabe('\033[H\033[2J', end='')   # Startmeldungen vom Bildschirm nehmen
    ausgabe('Willkommen bei Praxisherz.')
    ausgabe(f'Zuerst ein Passwort für den Wartungszugang dieses Servers (Benutzer „{KONTO}“, mindestens {MINDESTENS} Zeichen).')
    ausgabe('Sie brauchen es nur für Arbeiten direkt am Server. Bitte gut aufbewahren.')
    while True:
        try:
            eins = eingabe('Neues Passwort: ')
            zwei = eingabe('Noch einmal: ')
        except EOFError:
            ausgabe('Keine Eingabe am Bildschirm möglich.')
            return 1
        grund = pruefen(eins, zwei)
        if not grund:
            setzen(eins)
            ausgabe('Passwort gespeichert.')
            return 0
        ausgabe(grund)


if __name__ == '__main__':
    sys.exit(main())
