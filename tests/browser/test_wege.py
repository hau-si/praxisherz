"""Wege zu Einstellungen (core.js, Praxisherz.verlinken): später erscheinende Meldungen bekommen ihren Link, und ein Weg ohne Link (kein Recht oder
die offene Seite selbst) lässt den Tab nicht hängen. Im echten Browser über Playwright für Node (wege.test.js); sonst übersprungen."""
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
class WegeZuEinstellungen(unittest.TestCase):
    def test_im_browser(self):
        r = subprocess.run(['node', str(HIER / 'wege.test.js')], capture_output=True, text=True, timeout=180, cwd=HIER)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        self.assertIn('in Ordnung', r.stdout)

    def test_direkte_wege(self):
        # Was fehlt, führt direkt dorthin: Patientenkarte ohne Nummer, PC nicht erkannt, Handynummer für SMS, Suche mit Filter
        r = subprocess.run(['node', str(HIER / 'direkte-wege.test.js')], capture_output=True, text=True, timeout=180, cwd=HIER)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        self.assertIn('in Ordnung', r.stdout)


if __name__ == '__main__':
    unittest.main()
