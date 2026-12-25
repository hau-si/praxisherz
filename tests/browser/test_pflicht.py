"""Pflichtfelder (Regel in docs/MODUL-GESTALTUNG.md): Ein einheitlicher Stern aus dem Attribut „required“ (core.js), keine eigenen Zeichen in den Modulen.
Der Ablauf im Browser läuft über Playwright für Node (pflicht.test.js) und wird ohne Node oder Playwright übersprungen."""
import re
import shutil
import subprocess
import unittest
from pathlib import Path

HIER = Path(__file__).resolve().parent
ROOT = HIER.parents[1]


def playwright_da() -> bool:
    if not shutil.which('node'):
        return False
    return subprocess.run(['node', '-e', "require('playwright')"], capture_output=True, cwd=HIER).returncode == 0


class Pflichtfelder(unittest.TestCase):
    @unittest.skipUnless(playwright_da(), 'Node oder Playwright fehlt')
    def test_im_browser(self):
        r = subprocess.run(['node', str(HIER / 'pflicht.test.js')], capture_output=True, text=True, timeout=180, cwd=HIER)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        self.assertIn('in Ordnung', r.stdout)

    def test_keine_eigenen_zeichen(self):
        """Weder Sterne noch „(Pflicht)“ von Hand in Beschriftungen, kein eigenes Stylesheet dafür (Ausnahme: Kassenansicht, läuft ohne core.js)."""
        fehler = []
        for d in [*ROOT.glob('core/php/*.php'), *ROOT.glob('modules/*/src/*.php'), *ROOT.glob('modules/*/seiten/*.php'), *ROOT.glob('modules/*/public/assets/*.js')]:
            for n, zeile in enumerate(d.read_text(encoding='utf-8').splitlines(), 1):
                if re.search(r'<label[^>]*>[^<]{1,80}(\s\*|\(Pflicht(feld)?\))\s*<', zeile):
                    fehler.append(f'{d.relative_to(ROOT)}:{n}')
        for d in ROOT.glob('modules/*/public/assets/*.css'):
            if d.parts[-4] != 'kasse' and re.search(r'\.pflicht(-zeile)?\b(?!-)', d.read_text(encoding='utf-8')):
                fehler.append(str(d.relative_to(ROOT)))
        self.assertEqual(fehler, [], 'Pflichtfelder nur über „required“ kennzeichnen (docs/MODUL-GESTALTUNG.md)')

    def test_kassenansicht(self):
        """Die eingebettete Kassenansicht hat kein core.js: Jedes nötige Feld mit eigener Beschriftung in einem Formular mit mehreren Feldern trägt das Zeichen selbst."""
        html = (ROOT / 'modules/kasse/seiten/index.php').read_text(encoding='utf-8')
        for form in re.findall(r'<form.*?</form>', html, re.S):
            if len(re.findall(r'<(?:input(?![^>]*type="hidden")|select|textarea)\b', form)) < 2:
                continue
            noetig = re.findall(r'<(?:input|select|textarea) id="([^"]+)"[^>]*\brequired\b', form)
            for feld in noetig:
                self.assertRegex(form, rf'<label class="pflicht" for="{feld}">')
            self.assertEqual('class="pflicht-zeile"' in form, bool(noetig))


if __name__ == '__main__':
    unittest.main()
