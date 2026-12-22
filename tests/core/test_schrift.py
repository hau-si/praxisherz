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

    def test_auch_em_rem_und_kurzform(self):
        """font: … und em/rem gelten genauso (1rem = 16 px); em ist nur mit ganzer Stufe oder als 1em erlaubt."""
        # Die Kassenansicht im iframe hat noch eigene rem-Größen; sie wird mit der Etappe „Arbeitsmodule“ umgestellt.
        ausnahmen = {'modules/kasse/public/assets/style.css'}
        for datei in [WURZEL / 'core/public/assets/core.css', *sorted(WURZEL.glob('modules/*/public/assets/*.css'))]:
            name = str(datei.relative_to(WURZEL))
            if 'druck' in datei.name or 'etikett' in datei.name or name in ausnahmen:
                continue
            for nr, zeile in enumerate(datei.read_text(encoding='utf-8').split('\n'), 1):
                werte = [(float(w), e) for w, e in re.findall(r'font-size: ?([0-9.]+)(rem|em)', zeile)]
                werte += [(float(w), e) for w, e in re.findall(r'[ {;]font: ?[^;}]*?([0-9.]+)(px|rem|em)', zeile)]
                for zahl, einheit in werte:
                    if einheit == 'em' and zahl == 1 or 'kbd' in zeile or name.endswith('homepage.css') and '.hp-v' in zeile:
                        continue
                    with self.subTest(datei=name, zeile=nr):
                        self.assertIn(zahl if einheit == 'px' else zahl * 16, STUFEN, f'{zahl}{einheit} ist keine feste Stufe')

    def test_ueberschriften(self):
        css = (WURZEL / 'core/public/assets/core.css').read_text(encoding='utf-8')
        for regel in ('h2 { font-size: 18px;', 'h3 { font-size: 15px;', 'small { font-size: 13px; }'):
            self.assertIn(regel, css)

    def test_radien(self):
        """Einzelne Eckenradien nur in festen Stufen (4, 6, 8, 10, 12, 14, 16 px, 999 px = Pille, 50 % = Kreis)."""
        for datei in [WURZEL / 'core/public/assets/core.css', *sorted(WURZEL.glob('modules/*/public/assets/*.css'))]:
            if 'druck' in datei.name or 'etikett' in datei.name:
                continue
            for wert in set(re.findall(r'border-radius: ?([0-9.]+)px[;}]', datei.read_text(encoding='utf-8'))):
                with self.subTest(datei=str(datei.relative_to(WURZEL)), wert=wert):
                    self.assertIn(float(wert), {0, 2, 4, 6, 8, 10, 12, 14, 16, 999}, f'Radius {wert}px ist keine feste Stufe')

    def test_klammern(self):
        """Eine überzählige Klammer lässt den Browser die nächste Regel stillschweigend weg."""
        for datei in [WURZEL / 'core/public/assets/core.css', *sorted(WURZEL.glob('modules/*/public/assets/*.css'))]:
            tiefe = 0
            for zeichen in re.findall(r'[{}]', re.sub(r'/\*.*?\*/|"[^"\n]*"', '', datei.read_text(encoding='utf-8'), flags=re.S)):
                tiefe += 1 if zeichen == '{' else -1
                if tiefe < 0:
                    break
            with self.subTest(datei=str(datei.relative_to(WURZEL))):
                self.assertEqual(0, tiefe, 'geschweifte Klammern gehen nicht auf')

    def test_kontrast_grauer_text(self):
        """Grauer Text (--muted) hat auf Weiß und auf dem hellen Grund mindestens 4,5:1."""
        css = (WURZEL / 'core/public/assets/core.css').read_text(encoding='utf-8')
        self.assertIn('--muted: var(--grau-9);', css)
        farbe = re.search(r'--grau-9: (#[0-9a-f]{6});', css).group(1)

        def hell(h):
            teile = [int(h[i:i + 2], 16) / 255 for i in (1, 3, 5)]
            r, g, b = [c / 12.92 if c <= 0.03928 else ((c + 0.055) / 1.055) ** 2.4 for c in teile]
            return 0.2126 * r + 0.7152 * g + 0.0722 * b

        for grund in ('#ffffff', '#eef4f1'):
            oben, unten = sorted([hell(farbe), hell(grund)], reverse=True)
            self.assertGreaterEqual((oben + 0.05) / (unten + 0.05), 4.5, f'{farbe} auf {grund}')

    def test_farbstufen(self):
        """Farben nur aus den festen Stufen: Die Basis nennt sie als Variablen (--grau-1 … --blau-6) und nutzt sonst keine Einzelwerte;
        Module schreiben denselben Wert aus (sie müssen auch mit einer älteren Basis und ohne core.css richtig aussehen)."""
        css = (WURZEL / 'core/public/assets/core.css').read_text(encoding='utf-8')
        stufen = dict(re.findall(r'--((?:weiss|grau|gruen|rot|gelb|blau)(?:-\d+)?): (#[0-9a-f]{6});', css))
        self.assertGreaterEqual(len(stufen), 40)
        self.assertLessEqual(len(stufen), 50, 'Neue Farbe? Erst prüfen, ob eine vorhandene Stufe passt.')
        self.assertEqual(len(set(stufen.values())), len(stufen), 'Zwei Stufen mit gleichem Wert')
        farbe = re.compile(r'#(?:[0-9a-fA-F]{6}|[0-9a-fA-F]{3})(?![0-9a-fA-F])')
        ohne_palette = re.sub(r'--(?:weiss|grau|gruen|rot|gelb|blau)(?:-\d+)?: #[0-9a-f]{6};', '', css)
        # Daneben genau zehn Farben der Personen (Avatar, Kopf der Seitenleiste); nur core.css nennt sie, alles andere nutzt die Klassen pf-1 … pf-10.
        personen = re.findall(r'--person-(\d+): (#[0-9a-f]{6});', ohne_palette)
        self.assertEqual([int(n) for n, _ in personen], list(range(1, 21)))
        self.assertEqual(len({w for _, w in personen}), 20, 'Zwei Personenfarben mit gleichem Wert')
        ohne_palette = re.sub(r'--person-\d+: #[0-9a-f]{6};', '', ohne_palette)
        self.assertEqual(sorted(set(farbe.findall(ohne_palette))), [], 'core.css: Farbe als Einzelwert statt var(--stufe)')
        for name in set(re.findall(r'var\(--((?:weiss|grau|gruen|rot|gelb|blau)(?:-\d+)?)\)', css)):
            self.assertIn(name, stufen, f'var(--{name}) ist nicht festgelegt')
        for datei in sorted(WURZEL.glob('modules/*/public/assets/*.css')):
            if 'druck' in datei.name or 'etikett' in datei.name:
                continue
            fremd = sorted(set(farbe.findall(datei.read_text(encoding='utf-8'))) - set(stufen.values()))
            with self.subTest(datei=str(datei.relative_to(WURZEL))):
                self.assertEqual(fremd, [], 'Farbe ist keine feste Stufe (Liste oben in core.css)')


if __name__ == '__main__':
    unittest.main()
