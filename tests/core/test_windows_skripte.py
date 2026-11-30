"""Test: Installation und Deinstallation unter Windows räumen die frühere Fassung des Agents ab (core/client/*.ps1).

Läuft die frühere Fassung (eigene Aufgabe, eigener Ordner) weiter, hält sie die Einzelstart-Sperre, und der neue Agent beendet
sich nach einer Minute wieder; die Aktualisierung scheint zu hängen. PowerShell gibt es in der Testumgebung nicht, daher nur
eine Prüfung des Skripttextes."""
import re
import unittest
from pathlib import Path

CLIENT = Path(__file__).resolve().parents[2] / 'core' / 'client'


class FruehereFassung(unittest.TestCase):
    def pruefen(self, name: str):
        s = (CLIENT / name).read_text(encoding='utf-8-sig')
        self.assertIn('function FruehereFassungEntfernen', s)
        rumpf = s.split('function FruehereFassungEntfernen', 1)[1]
        for teil in ("'Kienzle-Agent'", 'Unregister-ScheduledTask', 'Get-Process kienzle-starter', "Join-Path $env:ProgramFiles 'Kienzle'"):
            self.assertIn(teil, rumpf, f'{name}: {teil}')
        # Aufgerufen wird sie, nachdem der heutige Agent angehalten ist.
        aufruf = [m.start() for m in re.finditer(r'^FruehereFassungEntfernen\s*$', s, re.M)]
        self.assertEqual(len(aufruf), 1, name)
        self.assertLess(s.index('Get-Process praxisherz-starter'), aufruf[0], name)
        # Sichtbare Meldungen nennen den früheren Namen nicht.
        for meldung in re.findall(r"Say '[^']*' '([^']*)'", rumpf.split('\n}\n', 1)[0]):
            self.assertNotIn('Kienzle', meldung, name)

    def test_installation(self):
        self.pruefen('install-windows.ps1')

    def test_deinstallation(self):
        self.pruefen('deinstallieren.ps1')


if __name__ == '__main__':
    unittest.main()
