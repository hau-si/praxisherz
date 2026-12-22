"""Personal → Team → Homepage im echten Browser gegen die Vorschau mit erfundenen Daten: Ungespeicherter Text geht nicht ohne Rückfrage verloren,
die Vorschau stimmt auch nach einer Fehlermeldung. Ohne Playwright oder Browser übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_stellen_personal.py"""
import glob
import os
import pathlib
import shutil
import socket
import subprocess
import tempfile
import time
import unittest

try:
    from playwright.sync_api import expect, sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ['/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser',
                            *glob.glob('/opt/pw-browsers/chromium-*/chrome-linux*/chrome')] if os.path.exists(c)), None)


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class StellenPersonal(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-stellen-personal-')
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp)
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0))
            port = s.getsockname()[1]
        cls.basis = f'http://127.0.0.1:{port}/personal/team?ansicht=homepage'
        cls.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT, env=env,
                                      stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        for _ in range(100):
            try:
                socket.create_connection(('127.0.0.1', port), timeout=0.2).close()
                break
            except OSError:
                time.sleep(0.1)
        cls.pw = sync_playwright().start()
        try:
            cls.browser = cls.pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox'], **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:  # kein Browser installiert
            cls.tearDownClass()
            raise unittest.SkipTest(f'Kein Browser: {e}') from None

    @classmethod
    def tearDownClass(cls):
        if getattr(cls, 'browser', None):
            cls.browser.close()
        cls.pw.stop()
        cls.server.terminate()
        cls.server.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    def seite(self, pfad, breite=1400):
        s = self.browser.new_page(viewport={'width': breite, 'height': 950}, locale='de-DE')
        self.addCleanup(s.close)
        self.fehler = []
        s.on('pageerror', lambda e: self.fehler.append(str(e)))
        s.goto(self.basis + pfad)
        return s

    def test_ungespeichert(self):
        for breite in (1400, 390):
            s = self.seite('&w=block', breite)
            schalter = s.locator('.pe-hpl .schalter').nth(1)
            text = s.locator('.pe-hpm textarea[name=text]')
            frage = s.locator('.pe-ueber', has_text='noch nicht gespeichert')
            vorher = schalter.get_attribute('aria-checked')
            # ohne Änderung gilt der Schalter sofort
            schalter.click()
            expect(schalter).not_to_have_attribute('aria-checked', vorher)
            expect(frage).to_have_count(0)
            text.fill('Langer neuer Text, noch nicht gespeichert')
            schalter.click()
            expect(frage).to_be_visible()
            self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth'), breite)
            if os.environ.get('PRAXISHERZ_BILDER'):
                s.screenshot(path=f"{os.environ['PRAXISHERZ_BILDER']}ungespeichert-{breite}.png")
            frage.get_by_text('Zurück zum Text').click()
            expect(frage).to_have_count(0)
            self.assertEqual(text.input_value(), 'Langer neuer Text, noch nicht gespeichert')
            s.locator('.pe-hpm .vg-reiter a').last.click()
            expect(frage).to_be_visible()
            schalter.click()
            frage.get_by_text('Verwerfen').click()
            expect(schalter).to_have_attribute('aria-checked', vorher)
            self.assertNotEqual(text.input_value(), 'Langer neuer Text, noch nicht gespeichert')
            # Speichern selbst fragt nicht
            text.fill(f'Gespeicherter Text {breite}')
            s.get_by_role('button', name='Speichern', exact=True).click()
            expect(s.locator('p.notice').first).to_contain_text('Text gespeichert')
            self.assertEqual(self.fehler, [])

    def test_vorschau_nach_fehler(self):
        s = self.seite('&w=neu')
        s.fill('[name=titel]', 'Erfundene Stelle (m/w/d)')
        s.fill('[name=bis]', '2020-01-01')
        s.get_by_role('button', name='Speichern', exact=True).click()
        expect(s.locator('p.error').first).to_be_visible()
        expect(s.locator('[name=titel]')).to_have_value('Erfundene Stelle (m/w/d)')
        expect(s.locator('[data-vs=titel]')).to_have_text('Erfundene Stelle (m/w/d)')


if __name__ == '__main__':
    unittest.main()
