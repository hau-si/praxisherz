"""Praxis → Texte und Signatur im echten Browser: Ungespeichertes geht nicht still verloren (Text und Signatur sind zwei Formulare), Vorschau, Länge mit
eingesetzten Werten, am Handy erst die Liste, dann nur das Formular mit erreichbarem „Speichern“. Seiten aus texte-vorschau.php, ohne Server.
Aufruf: python3 -B -m unittest -v tests/browser/test_texte_seite.py"""
import os
import pathlib
import shutil
import subprocess
import tempfile
import unittest
import urllib.parse

try:
    from playwright.sync_api import sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)
ADRESSE = 'http://praxis.example.org/verwaltung/texte'


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class TexteSeite(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-texte-')
        cls.addClassCleanup(shutil.rmtree, cls.tmp, True)
        subprocess.run(['php', 'tests/browser/texte-vorschau.php', cls.tmp], cwd=ROOT, check=True, timeout=60)
        pw = sync_playwright().start()
        cls.addClassCleanup(pw.stop)
        try:
            cls.browser = pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox'], **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:  # kein Browser installiert
            raise unittest.SkipTest(f'Kein Browser: {e}') from None
        cls.addClassCleanup(cls.browser.close)

    def seite(self, name, breite=1440, antwort=200):
        pg = self.browser.new_page(viewport={'width': breite, 'height': 800})
        self.addCleanup(pg.close)
        self.gesendet, self.fragen, fehler = [], [], []

        def dienst(route):
            pfad = urllib.parse.urlparse(route.request.url)
            if pfad.path.startswith('/assets/'):
                datei = ROOT / 'core/public' / pfad.path[1:]
                route.fulfill(path=datei) if datei.is_file() else route.fulfill(status=404)
                return
            if route.request.method == 'POST':
                self.gesendet.append(dict(urllib.parse.parse_qsl(route.request.post_data)))
                route.fulfill(status=antwort, content_type='text/html', body='<p class="error">Die Signatur ist zu lang.</p>' if antwort != 200 else '<p>gespeichert</p>')
                return
            route.fulfill(content_type='text/html', body=pathlib.Path(self.tmp, name + '.html').read_text())
        pg.route('**/*', dienst)
        pg.on('pageerror', lambda e: fehler.append(str(e)))
        pg.on('dialog', lambda d: (self.fragen.append(d.type), d.accept()))
        self.addCleanup(lambda: self.assertEqual(fehler, []))
        pg.goto(ADRESSE)
        return pg

    def test_ungespeichertes(self):
        pg = self.seite('wahl')
        pg.locator('.tx-zeile a').nth(1).click()                      # nichts geändert: keine Frage
        pg.wait_for_load_state()
        self.assertEqual(self.fragen, [])
        pg.locator('#text textarea').press_sequentially(' Danke.')
        pg.locator('.tx-zeile a').nth(2).click()
        pg.wait_for_load_state()
        self.assertEqual(self.fragen, ['beforeunload'])

    def test_beide_formulare(self):
        pg = self.seite('wahl')
        pg.locator('#text textarea').press_sequentially(' Danke.')
        pg.locator('#signatur textarea').fill('Ihr Team')
        pg.locator('#signatur button').click()
        pg.get_by_text('gespeichert').first.wait_for()
        self.assertEqual([g['aktion'] for g in self.gesendet], ['speichern', 'signatur'])
        self.assertTrue(' Danke.' in self.gesendet[0]['text'] and self.gesendet[1]['signatur'] == 'Ihr Team')
        self.assertEqual(self.fragen, [])

    def test_anderes_formular_abgelehnt(self):
        pg = self.seite('wahl', antwort=422)
        pg.locator('#text textarea').press_sequentially(' Danke.')
        pg.locator('#signatur textarea').fill('Ihr Team')
        pg.locator('#text .tx-speichern').click()
        pg.get_by_text('Die Signatur ist zu lang.').wait_for()
        self.assertEqual([g['aktion'] for g in self.gesendet], ['signatur'])          # der Text bleibt stehen, nichts ist weg
        self.assertIn(' Danke.', pg.locator('#text textarea').input_value())

    def test_vorschau_und_laenge(self):
        pg = self.seite('fest')
        self.assertIn('https://fragebogen.example.org/f/', pg.locator('[data-tx-vorschau]').inner_text())
        self.assertNotIn('{{', pg.locator('[data-tx-vorschau]').inner_text())
        pg.locator('#text textarea').fill('{{link}}')
        self.assertTrue(pg.locator('[data-tx-zahl]').inner_text().startswith('120 von 320'))
        pg.locator('#text textarea').fill('Ohne Platzhalter')
        self.assertTrue(pg.locator('[data-tx-vorschau]').is_hidden())

    def test_vorschau_ohne_namen(self):
        """SMS und E-Mail nennen in der Vorgabe keinen Namen: Vorschau und Hinweis zeigen es, ohne übrig gebliebene Satzzeichen. Im Fax bleibt alles stehen."""
        pg = self.seite('neu')
        pg.locator('#text textarea').fill('{{anrede}}, fertig, {{vorname}} {{nachname}}. Danke')
        vorschau, hinweis = pg.locator('[data-tx-vorschau]'), pg.locator('[data-tx-ohne-name]')
        self.assertEqual(vorschau.inner_text(), 'Vorschau: Guten Tag, fertig. Danke')
        pg.locator('label', has_text='E-Mail').locator('input').check(force=True)
        pg.locator('label', has_text='SMS').locator('input').uncheck(force=True)
        self.assertEqual(vorschau.inner_text(), 'Vorschau: Guten Tag, fertig. Danke')
        self.assertTrue(hinweis.is_visible())
        pg.locator('label', has_text='Fax').locator('input').check(force=True)
        pg.locator('label', has_text='E-Mail').locator('input').uncheck(force=True)
        self.assertNotEqual(vorschau.inner_text(), 'Vorschau: Guten Tag, fertig. Danke')
        self.assertTrue(hinweis.is_hidden())

    def test_haken_nummer_stimmt(self):
        """SMS-Feld am Anliegen (app.js des Telefons): Wer den Haken „Nummer stimmt“ herausnimmt, wird vor dem Senden gefragt."""
        pg = self.browser.new_page()
        self.addCleanup(pg.close)
        pg.set_content('<section class="tf-sms"><form><input name="an" value="0170 1234567" data-sms-frei="Andere?">'
                       '<input type="checkbox" name="stimmt" value="x" checked data-sms-stimmt="Trotzdem?">'
                       '<button type="submit" data-handy="an">Senden</button></form></section>')
        pg.add_script_tag(path=ROOT / 'modules/telefon/public/assets/app.js')
        knopf, haken = pg.locator('button'), pg.locator('[name=stimmt]')
        self.assertIsNone(knopf.get_attribute('data-frage'))
        haken.uncheck()
        self.assertEqual(knopf.get_attribute('data-frage'), 'Trotzdem?')
        haken.check()
        self.assertIsNone(knopf.get_attribute('data-frage'))
        pg.locator('[name=an]').fill('0170 7654321')
        self.assertEqual(knopf.get_attribute('data-frage'), 'Andere?')

    def test_neuer_text(self):
        pg = self.seite('neu')
        orte = '[name="orte[]"]:checked'
        self.assertEqual(pg.locator(orte).evaluate_all('(e) => e.map((x) => x.value)'), ['telefon', 'karte'])
        pg.locator('label', has_text='Fax').locator('input').check(force=True)
        pg.locator('label', has_text='SMS').locator('input').uncheck(force=True)
        self.assertEqual(pg.locator(orte).evaluate_all('(e) => e.map((x) => x.value)'), ['dokumente'])

    def test_handy(self):
        pg = self.seite('liste', 390)
        self.assertTrue(pg.locator('.tx-liste').is_visible() and pg.locator('#text').is_hidden())
        pg = self.seite('wahl', 390)
        self.assertTrue(pg.locator('.tx-liste').is_hidden() and pg.locator('.tx-zurueck').is_visible())
        knopf, leiste = pg.locator('#text .tx-speichern').bounding_box(), pg.locator('.mnav').bounding_box()
        self.assertLessEqual(knopf['y'] + knopf['height'], leiste['y'])
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), 390)


if __name__ == '__main__':
    unittest.main()
