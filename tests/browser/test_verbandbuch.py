"""Personal → Verbandbuch im echten Browser gegen die Vorschau mit erfundenen Daten (PC und Handy): Kachel wählen, eintragen, „Rückgängig“, abhaken, ergänzen,
Schritte ordnen; Adressen enthalten nie Angaben. Ohne Playwright oder Browser übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_verbandbuch.py"""
import glob
import os
import pathlib
import re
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
class Verbandbuch(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-verbandbuch-')
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp)
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0))
            port = s.getsockname()[1]
        cls.basis = f'http://127.0.0.1:{port}'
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

    def seite(self, pfad, breite=1400, mfa=False):
        s = self.browser.new_page(viewport={'width': breite, 'height': 900}, locale='de-DE')
        self.addCleanup(s.close)
        self.fehler, self.adressen = [], []
        s.on('pageerror', lambda e: self.fehler.append(str(e)))
        s.on('framenavigated', lambda f: self.adressen.append(f.url))
        if mfa:   # Carla (MFA) statt der Praxisleitung
            s.context.add_cookies([{'name': 'vorschau_als', 'value': 'carla', 'url': self.basis}])
        s.goto(self.basis + pfad)
        return s

    def passt(self, s):
        self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth'), s.viewport_size['width'], 'Seite rollt quer')
        self.assertEqual(self.fehler, [])

    def test_eintragen(self):
        speicher = "(JSON.stringify(sessionStorage) + JSON.stringify(localStorage)).split('geheim').length - 1"
        for breite in (1400, 390):
            with self.subTest(breite=breite):
                s = self.seite('/personal/verbandbuch', breite, mfa=True)
                eintragen = s.get_by_role('button', name='Eintragen', exact=True)
                expect(eintragen).to_be_hidden()
                expect(s.locator('.vb-schritte:visible')).to_have_count(0)
                self.passt(s)
                s.locator('.vb-kachel', has_text='Sturz').click()
                expect(s.locator('.vb-schritte:visible')).to_have_count(1)
                s.locator('.vb-kachel', has_text='Nadelstich').click()
                schritte = s.locator('.vb-schritte:visible')
                expect(schritte).to_have_count(1)
                expect(schritte).to_contain_text('Durchgangsarzt oder Betriebsarzt angerufen')
                expect(schritte.locator('a[href="tel:01234000020"]')).to_be_visible()
                if breite == 390:   # am Handy zuerst, was jetzt zu tun ist
                    self.assertLess(schritte.bounding_box()['y'], s.locator('.vb-angaben').bounding_box()['y'])
                self.passt(s)
                expect(s.locator('.vb-chips label:has-text("Mir") input')).to_be_checked()
                expect(s.locator('input[name=ort_name]')).to_be_hidden()
                s.locator('.vb-chips label', has_text='Anderer Ort').click()
                s.locator('input[name=ort_name]').fill('Flurgeheim')
                expect(s.locator('input[name=helfer_name]')).to_be_hidden()
                s.locator('select[name=helfer]').select_option('-')
                s.locator('input[name=helfer_name]').fill('Eva Beispiel')
                s.locator('input[name=um]').fill('10:30')
                s.locator('input[name=hilfe_um]').fill('10:20')
                s.locator('textarea[name=hergang]').fill('Hergangsgeheim')
                s.locator('input[name=verletzung]').fill('Stichgeheim')
                s.locator('input[name=hilfe]').fill('Pflastergeheim')
                schritte.locator('label', has_text='Praxisleitung informiert').click()
                # Tippfehler: Meldung, alles bleibt ausgefüllt
                eintragen.click()
                expect(s.locator('p.error')).to_contain_text('nicht vor dem Unfall')
                self.assertEqual(s.evaluate(speicher), 0, 'Angaben im Speicher des Browsers')
                expect(s.locator('textarea[name=hergang]')).to_have_value('Hergangsgeheim')
                expect(s.locator('input[name=ort_name]')).to_have_value('Flurgeheim')
                s.locator('input[name=hilfe_um]').fill('10:35')
                eintragen.click()
                expect(s.locator('.vb-eintrag h2')).to_have_text('Nadelstich')
                # Rückgängig: Formular wieder da, danach endgültig eintragen
                s.get_by_role('button', name='Rückgängig').click()
                expect(s.locator('textarea[name=hergang]')).to_have_value('Hergangsgeheim')
                expect(s.locator('input[name=helfer_name]')).to_have_value('Eva Beispiel')
                eintragen.click()
                expect(s.locator('.vb-eintrag em')).to_have_text('1 von 6 erledigt')
                s.get_by_role('checkbox', name='Der Berufsgenossenschaft gemeldet').click()
                expect(s.locator('.vb-eintrag em')).to_have_text('2 von 6 erledigt')
                expect(s.locator('#nachtrag')).to_be_hidden()
                s.get_by_role('link', name='Ergänzen').click()
                s.locator('#nachtrag textarea').fill('Nachtragsgeheim')
                self.passt(s)
                s.get_by_role('button', name='Nachtrag speichern').click()
                expect(s.locator('.vb-nachtrag')).to_contain_text('Nachtragsgeheim')
                self.passt(s)
                self.assertFalse([a for a in self.adressen if re.search('geheim|nadel|carla.*mir', a, re.I)], self.adressen)
                self.assertEqual(s.evaluate(speicher), 0, 'Angaben im Speicher des Browsers')

    def test_leitung(self):
        for breite in (1400, 390):
            with self.subTest(breite=breite):
                s = self.seite('/personal/verbandbuch', breite)
                expect(s.locator('nav.unter-reiter a[aria-current=page]')).to_have_text('Verbandbuch')
                self.assertLessEqual(s.locator('nav.start-tools a').count(), 5)
                self.passt(s)
                s.locator('.vb-frueher li', has_text='Ben Beispiel').get_by_role('link', name='Eintrag ansehen').click()
                expect(s.locator('.vb-eintrag')).to_contain_text('Ben Beispiel')
                with s.context.expect_page() as neu:
                    s.locator('.vb-kopf').get_by_role('link', name='Eintrag drucken').click()
                expect(neu.value.locator('h1')).to_have_text('Verbandbuch')
                self.assertEqual(neu.value.title(), 'Verbandbuch-Eintrag')
                neu.value.close()

    def test_schritte_ordnen(self):
        s = self.seite('/personal/einstellungen?vb=auge#verbandbuch')
        zeilen = s.locator('#vb-auge input[name="text[]"]')
        erste, zweite = zeilen.nth(0).input_value(), zeilen.nth(1).input_value()
        zeilen.nth(0).focus()
        s.keyboard.press('Alt+ArrowDown')
        expect(zeilen.nth(0)).to_have_value(zweite)
        s.locator('#vb-auge').get_by_role('button', name='Speichern').click()
        expect(s.locator('p.notice')).to_contain_text('Schritte gespeichert.')
        self.assertEqual([zeilen.nth(0).input_value(), zeilen.nth(1).input_value()], [zweite, erste])
        self.passt(s)

    def test_schritte_abgelehnt(self):
        # Falsche Telefonnummer bei „Sturz“: Die Eingaben kommen dorthin zurück und nie in die Schritte einer anderen Unfallart
        s = self.seite('/personal/einstellungen?vb=sturz#verbandbuch', 390)
        nadel = [f.input_value() for f in s.locator('#vb-nadel input').all()]
        s.locator('#vb-sturz input[name="text[]"]').nth(0).fill('Chefin anrufen')
        s.locator('#vb-sturz input[name="nummer[]"]').nth(0).fill('Praxis')
        s.locator('#vb-sturz').get_by_role('button', name='Speichern').click()
        expect(s.locator('p.error')).to_contain_text('nur Ziffern')
        expect(s.locator('#vb-sturz input[name="text[]"]').nth(0)).to_have_value('Chefin anrufen')
        expect(s.locator('#vb-sturz input[name="text[]"]').nth(0)).to_be_visible()
        self.assertEqual([f.input_value() for f in s.locator('#vb-nadel input').all()], nadel)
        self.passt(s)


if __name__ == '__main__':
    unittest.main()
