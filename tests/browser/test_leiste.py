"""Seitenleiste (core.js, View::page): Alltag und Einrichtung umschalten, schmal klappen, ohne Rollen vollständig. Echter Browser über
Playwright für Node (leiste.test.js); ohne Playwright übersprungen. Bilder: PH_BILD=<Ordner>."""
import shutil
import subprocess
import tempfile
import unittest
from pathlib import Path

HIER = Path(__file__).resolve().parent


def playwright_da() -> bool:
    if not (shutil.which('node') and shutil.which('php')):
        return False
    return subprocess.run(['node', '-e', "require('playwright')"], capture_output=True, cwd=HIER).returncode == 0


@unittest.skipUnless(playwright_da(), 'Node, Playwright oder php fehlt')
class Leiste(unittest.TestCase):
    def test_im_browser(self):
        with tempfile.TemporaryDirectory(prefix='ph-leiste-') as tmp:
            subprocess.run(['php', str(HIER / 'leiste-vorschau.php'), tmp], check=True, cwd=HIER)
            r = subprocess.run(['node', str(HIER / 'leiste.test.js'), tmp], capture_output=True, text=True, timeout=180, cwd=HIER)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        self.assertIn('in Ordnung', r.stdout)


if __name__ == '__main__':
    unittest.main()
