"""QM, Fehler und Beschwerden im echten Browser (Chromium über Playwright) gegen die Vorschau mit erfundenen Daten: am Handy ohne Namen eintragen,
der Haken übersteht eine Fehlermeldung, Maßnahme, Punkte für die Teambesprechung, Erledigen, Löschen mit Rückfrage, Breite. Ohne Playwright übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_fehlerbuch.py"""
import os
import pathlib
import shutil
import subprocess
import sys
import tempfile
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from test_ablaeufe import BROWSER, ROOT, freier_port, sync_playwright, warten_auf  # noqa: E402


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Fehlerbuch(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-fehler-')
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp, PHP_CLI_SERVER_WORKERS='3')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        port = freier_port()
        cls.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT, env=env,
                                      stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
        warten_auf(port)
        cls.url = f'http://127.0.0.1:{port}/qm/fehler'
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
        try:
            os.killpg(cls.server.pid, 15)   # auch die Kindprozesse des PHP-Servers
        except ProcessLookupError:
            pass
        cls.server.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    def seite(self, breite=1440, hoehe=1000):
        s = self.browser.new_page(viewport={'width': breite, 'height': hoehe})
        s.set_default_timeout(15000)
        self.fehler = []
        s.on('pageerror', lambda e: self.fehler.append(str(e)))
        s.on('console', lambda m: self.fehler.append(m.text) if m.type == 'error' else None)
        self.addCleanup(s.close)
        return s

    def breite(self, s, wo):
        self.assertTrue(s.evaluate('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth'), f'{wo}: Seite ist zu breit')

    def test_ohne_namen_am_handy(self):
        s = self.seite(390, 844)
        s.goto(self.url)
        s.get_by_role('link', name='Eintragen', exact=True).click()
        self.assertLess(s.locator('.fe-formular').bounding_box()['y'], 500, 'Formular steht am Handy oben')
        self.breite(s, 'Formular')
        self.assertFalse(s.locator('.fe-nurb').is_visible())
        s.locator('label.vg-chip', has_text='Beschwerde').click()
        self.assertTrue(s.locator('.fe-nurb').is_visible(), 'Weg nur bei einer Beschwerde')
        s.locator('label.vg-chip', has_text='Labor').click()
        s.fill('#fe-text', 'Aushang war falsch')
        s.locator('.fe-tagzeile label.check').click()
        # Fehlermeldung des Servers (Tag in der Zukunft): Eingaben und vor allem der Haken bleiben, sonst ginge der Eintrag beim zweiten Mal mit Namen hinaus
        s.evaluate("() => { const f = document.querySelector('.fe-formular form'); f.noValidate = true; f.querySelector('[name=tag]').value = '2099-01-01'; }")
        s.get_by_role('button', name='Eintragen').click()
        s.locator('p.error').wait_for()
        self.assertTrue(s.locator('input[name=ohne]').is_checked(), '„Ohne meinen Namen“ bleibt gesetzt')
        self.assertEqual(s.input_value('#fe-text'), 'Aushang war falsch')
        s.evaluate("() => { const d = new Date(), t = document.querySelector('[name=tag]'); t.value = d.toLocaleDateString('sv-SE'); }")
        s.get_by_role('button', name='Eintragen').click()
        zeile = s.locator('a.vg-zeile', has_text='Aushang war falsch')
        zeile.wait_for()
        self.assertIn('ohne Namen', zeile.inner_text())
        self.assertNotRegex(s.url, r'[?&](e|id|ohne)=', 'die Adresse verrät den Eintrag nicht')
        self.assertIsNone(s.evaluate("() => sessionStorage.getItem('praxisherz.eingaben')"), 'nichts davon bleibt im Browser liegen')
        ok = s.locator('.fe-neu-ok').bounding_box()
        self.assertTrue(0 <= ok['y'] < zeile.bounding_box()['y'], 'Bestätigung steht oben im Bild')
        zeile.click()
        s.locator('.fe-text', has_text='Aushang war falsch').wait_for()
        self.assertLess(abs(s.locator('#eintrag').bounding_box()['y']), 60, 'angeklickter Eintrag rückt am Handy ins Bild')
        self.breite(s, 'Eintrag')
        s.close()

    def test_zurueck_am_gemeinsamen_pc(self):
        """„Zurück“ nach dem Eintragen zeigt der nächsten Person weder Text noch Haken; auch nicht, wenn der Browser die Seite im Speicher behalten hat."""
        s = self.seite()
        s.goto(self.url + '?neu=1')

        def ausfuellen():
            s.locator('label.vg-chip', has_text='Beinahefehler').click()
            s.locator('label.vg-chip', has_text='Empfang').click()
            s.fill('#fe-text', 'Nur für mich')
            s.locator('input[name=ohne]').check()

        ausfuellen()
        s.get_by_role('button', name='Eintragen').click()
        s.locator('.fe-neu-ok').wait_for()
        s.goto(self.url.replace('/fehler', '/handbuch'))
        s.go_back()
        s.go_back()
        s.locator('#fe-text').wait_for()
        s.wait_for_timeout(300)
        self.assertEqual((s.input_value('#fe-text'), s.locator('input[name=ohne]').is_checked()), ('', False))
        ausfuellen()
        aus_speicher = "() => window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }))"
        s.evaluate(aus_speicher)
        self.assertEqual(s.input_value('#fe-text'), 'Nur für mich', 'noch nicht abgeschickt: Eingabe bleibt')
        s.evaluate("() => { const f = document.querySelector('form[data-fe-neu]'); f.addEventListener('submit', (e) => e.preventDefault()); f.requestSubmit(); }")
        s.evaluate(aus_speicher)
        self.assertEqual((s.input_value('#fe-text'), s.locator('input[name=ohne]').is_checked()), ('', False))
        s.close()

    def test_massnahme_bis_erledigt(self):
        s = self.seite()
        s.goto(self.url + '?e=700001')
        s.fill('.fe-m [name=titel]', 'Stärke beim Ausdruck vorlesen')
        s.get_by_role('button', name='Maßnahme speichern').click()
        s.locator('ul.qm-bf-massnahmen li.offen', has_text='Stärke beim Ausdruck vorlesen').wait_for()
        self.assertEqual(s.locator('.vg-tab[aria-current]').inner_text().split()[0], 'In')
        s.get_by_role('button', name='In die Teambesprechung').click()
        s.get_by_role('button', name='Von der Liste nehmen').wait_for()
        s.fill('[name=ergebnis]', 'Wir lesen die Stärke laut vor.')
        s.get_by_role('button', name='Erledigt', exact=True).click()
        s.locator('.fe-ergebnis', has_text='laut vor').wait_for()
        s.close()

    def test_teambesprechung(self):
        s = self.seite()
        s.goto(self.url + '?ansicht=team')
        n = s.locator('ul.fe-punkte:not(.fertig) li').count()
        s.locator('ul.fe-punkte:not(.fertig) li', has_text='Laborröhrchen').locator('input[type=checkbox]').click()
        s.locator('ul.fe-punkte.fertig li', has_text='Laborröhrchen').wait_for()
        self.assertEqual(s.locator('ul.fe-punkte:not(.fertig) li').count(), n - 1)
        s.locator('ul.fe-punkte.fertig input[type=checkbox]').first.click()
        s.locator('ul.fe-punkte:not(.fertig) li', has_text='Laborröhrchen').wait_for()
        s.get_by_role('link', name='Zur Teambesprechung').click()
        s.locator('li.bs-thema h3', has_text='Laborröhrchen ohne Etikett').wait_for()
        s.close()

    def test_loeschen_mit_rueckfrage(self):
        s = self.seite()
        s.goto(self.url + '?e=700010')
        s.get_by_role('button', name='Löschen').first.click()
        self.assertTrue(s.locator('.fe-text').is_visible(), 'erst nach der Rückfrage')
        s.get_by_text('Eintrag löschen?').wait_for()
        s.goto(self.url + '?e=700010')
        self.assertEqual(s.locator('.fe-text').count(), 1, 'ohne Bestätigung bleibt der Eintrag')
        s.close()

    def test_breite(self):
        for breite in (390, 820, 1100):
            s = self.seite(breite, 900)
            for u in ('', '?e=700005', '?ansicht=team', '?stand=erledigt', '/druck', '/team'):
                s.goto(self.url + u)
                self.breite(s, f'{breite} {u}')
            s.goto(self.url + '?neu=1')                      # „Ohne meinen Namen“ steht ganz in der Karte
            text, karte = s.get_by_text('Ihr Name wird dann nirgends gespeichert.').bounding_box(), s.locator('.fe-rechts').bounding_box()
            self.assertLessEqual(text['x'] + text['width'], karte['x'] + karte['width'], breite)
            self.assertGreater(text['width'], 60, breite)
            s.goto(self.url.replace('/fehler', '/brett'))    # Stift und Papierkorb der Mitteilung ganz in der Karte
            rechts = s.locator('.fe-rechts').bounding_box()
            for knopf in s.locator('.fe-rechts .ib:visible').all():
                kasten = knopf.bounding_box()
                self.assertLessEqual(kasten['x'] + kasten['width'], rechts['x'] + rechts['width'], breite)
            s.close()


if __name__ == '__main__':
    unittest.main()
