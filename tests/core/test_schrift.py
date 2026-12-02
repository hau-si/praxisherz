"""Feste Schriftstufen (docs/MODUL-GESTALTUNG.md): Bildschirm-Stile der Basis und der Module nutzen nur diese Größen, nie unter 12 px."""
import re
import unittest
from pathlib import Path

WURZEL = Path(__file__).resolve().parents[2]
STUFEN = {12, 13, 14, 15, 16, 18, 20, 24, 28, 32}
# Ausnahmen: Leiste unten am Handy (fünf Einträge auf 390 px), einzelne große Zahlen und Überschriften mit eigener Größe.
ERLAUBT = {10.5, 11, 16.5, 29}


class Schriftstufen(unittest.TestCase):
    def test_stufen(self):
        dateien = [WURZEL / 'core/public/assets/core.css', *sorted(WURZEL.glob('modules/*/public/assets/*.css'))]
        for datei in dateien:
            if 'druck' in datei.name or 'etikett' in datei.name:
                continue
            for nr, zeile in enumerate(datei.read_text(encoding='utf-8').split('\n'), 1):
                for wert in re.findall(r'font-size: ?([0-9.]+)px', zeile):
                    zahl = float(wert)
                    if zahl in ERLAUBT and ('mnav' in zeile or zahl > 12):
                        continue
                    with self.subTest(datei=str(datei.relative_to(WURZEL)), zeile=nr):
                        self.assertIn(zahl, STUFEN, f'Schriftgröße {wert}px ist keine feste Stufe')


if __name__ == '__main__':
    unittest.main()
