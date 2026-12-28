"""Morgenübersicht der Startseite im echten Browser: Hinweise der Module einsortieren, Fehlende mit „übernehmen“, ausgefallene Module, Handy-Liste.
Die Seite erzeugt startseite-vorschau.php mit erfundenen Angaben; ohne Node oder Playwright übersprungen."""
import subprocess
import tempfile
import unittest
from pathlib import Path

from test_tasten import playwright_da

HIER = Path(__file__).resolve().parent


@unittest.skipUnless(playwright_da(), 'Node oder Playwright fehlt')
class Morgenuebersicht(unittest.TestCase):
    def test_im_browser(self):
        with tempfile.TemporaryDirectory() as t:
            seite = Path(t) / 'start.html'
            r = subprocess.run(['php', str(HIER / 'startseite-vorschau.php'), str(seite)], capture_output=True, text=True, timeout=60)
            self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
            r = subprocess.run(['node', str(HIER / 'heute.test.js'), str(seite)], capture_output=True, text=True, timeout=180, cwd=HIER)
            self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
            self.assertIn('in Ordnung', r.stdout)


if __name__ == '__main__':
    unittest.main()
