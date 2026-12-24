"""Urlaubshinweis im Formular der Online-Anfrage (WordPress-Plugin) im echten Browser: Die Seite kommt „aus dem Zwischenspeicher“, das Datum entscheidet.
Seite aus modules/homepage/tests/urlaub.php mit erfundenen Praxen; ohne Playwright oder Chrome übersprungen. BILDER=<Ordner> legt Bilder ab."""
import datetime
import os
import subprocess
import tempfile
import unittest
from pathlib import Path

try:
    from playwright.sync_api import sync_playwright
except ImportError:
    sync_playwright = None

WURZEL = Path(__file__).resolve().parents[2]


@unittest.skipUnless(sync_playwright, 'Playwright fehlt')
class Urlaubshinweis(unittest.TestCase):
    def test_nach_datum(self):
        with tempfile.TemporaryDirectory() as t, sync_playwright() as p:
            seite = Path(t) / 'anfrage.html'
            subprocess.run(['php', str(WURZEL / 'modules/homepage/tests/urlaub.php'), str(seite)], check=True, timeout=60)
            chrome = '/usr/bin/google-chrome' if Path('/usr/bin/google-chrome').exists() else None
            try:
                browser = p.chromium.launch(executable_path=chrome, args=['--no-sandbox'])
            except Exception as e:   # noqa: BLE001 – kein Browser auf diesem Rechner
                self.skipTest(f'kein Browser: {e}')
            for tag, breite, melden in (('2026-12-10', 1440, None), ('2026-12-22', 1440, 'Wir melden uns ab Montag, 04.01.2027.'),
                    ('2026-12-28', 390, 'Wir melden uns ab Montag, 04.01.2027.')):
                with self.subTest(tag=tag):
                    kontext = browser.new_context(viewport={'width': breite, 'height': 900}, timezone_id='Europe/Berlin', locale='de-DE')
                    s = kontext.new_page()
                    fehler = []
                    s.on('pageerror', lambda e, f=fehler: f.append(str(e)))
                    s.route('https://**', lambda r: r.abort())   # keine Anfrage nach draußen
                    s.clock.set_fixed_time(datetime.datetime.fromisoformat(tag + 'T10:00:00+01:00'))
                    s.goto(seite.as_uri())
                    oben = s.locator('.ph-anfrage > .ph-af-urlaub')
                    s.locator('input[name=art][value=rezept]').check(force=True)
                    hinweis = s.locator('.ph-af-hinweis').inner_text()
                    if melden is None:
                        self.assertFalse(oben.is_visible())
                        self.assertIn('am nächsten Werktag', hinweis)
                    else:
                        self.assertIn('im Urlaub.', oben.inner_text())
                        self.assertIn(melden, oben.inner_text())
                        self.assertIn(melden, hinweis)
                        self.assertNotIn('nächsten Werktag', hinweis)
                        self.assertEqual(oben.locator('a').get_attribute('href'), 'tel:08001112223' if tag == '2026-12-22' else 'tel:08004445556')
                        # Bestätigung nach dem Senden: derselbe Hinweis
                        s.evaluate("document.querySelector('.ph-af-fertig').hidden = false")
                        self.assertIn('Vertretung', s.locator('.ph-af-fertig .ph-af-urlaub').inner_text())
                    self.assertTrue(s.evaluate('document.documentElement.scrollWidth <= innerWidth'))
                    self.assertEqual(fehler, [])
                    if os.environ.get('BILDER'):
                        s.screenshot(path=f"{os.environ['BILDER']}/urlaub-{tag}.png", full_page=True)
                    kontext.close()
            browser.close()


if __name__ == '__main__':
    unittest.main()
