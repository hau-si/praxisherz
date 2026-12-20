"""Einheitliche Tastenbedienung (core.js) nach den Kürzeln von T2med: Strg+F, Strg+Leertaste, Strg+S, Strg+D, Alt+N, Alt+Ziffer, zweimal Strg;
dazu einzelne Tasten /, J, K, N – nie beim Tippen, nie auf Scanner-Seiten,
abschaltbar je Browser. Läuft im echten Browser über Playwright für Node
(tasten.test.js); ohne Node oder Playwright übersprungen."""
import shutil
import subprocess
import unittest
from pathlib import Path

HIER = Path(__file__).resolve().parent


def playwright_da() -> bool:
    if not shutil.which('node'):
        return False
    return subprocess.run(['node', '-e', "require('playwright')"], capture_output=True, cwd=HIER).returncode == 0


@unittest.skipUnless(playwright_da(), 'Node oder Playwright fehlt')
class Tastenbedienung(unittest.TestCase):
    def test_im_browser(self):
        r = subprocess.run(['node', str(HIER / 'tasten.test.js')], capture_output=True, text=True, timeout=180, cwd=HIER)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        self.assertIn('in Ordnung', r.stdout)


if __name__ == '__main__':
    unittest.main()
