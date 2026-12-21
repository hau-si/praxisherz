"""Zurück an dieselbe Stelle (core.js, stelleHalten): Nach Erfolg, Fehler, Löschen und nach der Passwortabfrage bleibt die Seite, wo der
Knopf war, und die Meldung ist im Bild. Echter Browser über Playwright für Node (stelle.test.js); ohne Playwright übersprungen."""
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
class StelleHalten(unittest.TestCase):
    def test_im_browser(self):
        r = subprocess.run(['node', str(HIER / 'stelle.test.js')], capture_output=True, text=True, timeout=180, cwd=HIER)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        self.assertIn('in Ordnung', r.stdout)


if __name__ == '__main__':
    unittest.main()
