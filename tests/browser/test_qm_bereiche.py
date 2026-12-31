"""QM, neue Bereiche im echten Browser (Chromium über Playwright) gegen die Vorschau mit erfundenen Daten: Breite aller Seiten, Wundauswahl nur im Browser,
Wissenscheck, Umfrage, Anhang hochladen, T2med-Vorlage bauen und prüfen. Ohne Playwright übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_qm_bereiche.py"""
import os
import pathlib
import shutil
import subprocess
import sys
import tempfile
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from test_ablaeufe import BROWSER, ROOT, freier_port, sync_playwright, warten_auf  # noqa: E402

SEITEN = ['/', '/brett', '/teamecke', '/diskussion', '/wissen', '/wissen/markierungen', '/gefaehrdung', '/notfall', '/fortbildung', '/fortbildung/einarbeitung',
          '/fortbildung/stand', '/wunde', '/wunde/bearbeiten', '/vorlagen', '/vorlagen?g=Karteikarte', '/vorlagen/briefe', '/vorlagen/briefe?v=1&aendern=1', '/vorlagen/pruefen',
          '/brett?neu=1', '/gefaehrdung?neu=1', '/fortbildung?neu=1', '/wunde/bearbeiten?neu=1']


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class QmBereiche(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-qm-')
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp, PHP_CLI_SERVER_WORKERS='3')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        port = freier_port()
        cls.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT, env=env,
                                      stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
        warten_auf(port)
        cls.host = f'http://127.0.0.1:{port}'
        cls.url = cls.host + '/qm'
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

    def seite(self, breite=1440, hoehe=1000, als=''):
        k = self.browser.new_context(viewport={'width': breite, 'height': hoehe})
        k.grant_permissions(['clipboard-read', 'clipboard-write'], origin=self.host)
        if als:
            k.add_cookies([{'name': 'vorschau_als', 'value': als, 'url': self.host}])
        s = k.new_page()
        s.set_default_timeout(15000)
        fehler = []
        s.on('pageerror', lambda e: fehler.append(str(e)))
        self.addCleanup(lambda: self.assertEqual(fehler, [], 'Fehler im Skript'))
        self.addCleanup(k.close)
        return s

    def test_breite(self):
        for breite in (390, 820, 1024):
            s = self.seite(breite, 900)
            for x in SEITEN:
                self.assertEqual(s.goto(self.url + x).status, 200, x)
                self.assertTrue(s.evaluate('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth'), f'{x} ist bei {breite} zu breit')
                self.assertEqual(s.locator('main p.error').count(), 0, x)
        s.goto(self.url + '/')
        zu_schmal = s.evaluate("() => [...document.querySelectorAll('.qm-kachel strong')].filter((k) => k.scrollWidth > k.clientWidth + 1).map((k) => k.textContent)")
        self.assertEqual(zu_schmal, [], 'Titel der Kachel ist abgeschnitten')

    def test_wunde(self):
        s = self.seite(390, 844, als='carla')
        s.goto(self.url + '/wunde')
        anfragen = []
        # Das Seitensymbol lädt Chrome erst nach der Seite.
        s.on('request', lambda r: r.url.endswith('/assets/favicon.svg') or anfragen.append(r.url))
        zeilen = s.locator('[data-qm-wunde] tbody tr')
        self.assertEqual(zeilen.locator('visible=true').count(), 0)
        s.locator('label.vg-chip', has_text='keine').click()
        s.locator('label.vg-chip', has_text='rosa, neue Haut').click()
        s.locator('label.vg-chip', has_text='mittel').click()
        self.assertIn('Auflage C', zeilen.locator('visible=true').inner_text())
        zeilen.locator('visible=true').get_by_role('button', name='Begründungstext kopieren').click()
        self.assertEqual(s.evaluate('() => navigator.clipboard.readText()'), 'Wundgrund rosa, neue Haut, Exsudat mittel: Auflage C (Beispiel), Beispielprodukt 3.')
        s.locator('label.vg-chip', has_text='vorhanden').click()
        self.assertTrue(s.locator('.qm-wunde-warn').is_visible(), 'Warnzeichen: ärztlich vorstellen')
        self.assertEqual(zeilen.locator('visible=true').count(), 0, 'mit Warnzeichen kein Vorschlag')
        self.assertEqual(anfragen, [], 'die Auswahl geht nicht an den Server')
        self.assertTrue(s.url.endswith('/wunde'))

    def test_teamecke(self):
        s = self.seite(390, 844, als='carla')
        s.goto(self.url + '/teamecke')
        s.locator('#danke select[name="an"]').select_option('emil')
        s.locator('#danke input[name="text"]').fill('für die gute Laune')
        s.locator('#danke').get_by_role('button', name='Danke sagen').click()
        s.get_by_text('Danke an Emil Muster: für die gute Laune').wait_for()
        s.locator('#raten input[name="text"]').fill('200')
        s.locator('#raten').get_by_role('button', name='Tippen').click()
        s.locator('#raten').get_by_role('button', name='Ändern').wait_for()
        self.assertEqual(s.locator('#raten').get_by_text('180').count(), 0, 'fremde Tipps bleiben verdeckt')
        s.goto(self.url + '/')
        s.locator('#team').get_by_role('button', name='Freut mich').click()
        s.locator('#team .te-freut').wait_for(state='detached')
        s.locator('#team input[name="text"]').fill('Der alte Garten.')
        s.locator('#team').get_by_role('button', name='Antworten').click()
        s.locator('#team').get_by_text('3 Antworten lesen').wait_for()

    def test_wissenscheck_und_umfrage(self):
        s = self.seite(als='carla')
        s.goto(self.url + '/fortbildung')
        s.locator('a.vg-zeile', has_text='Blutabnahme vorbereiten').click()
        s.locator('fieldset.qm-frage').nth(0).get_by_label('eines', exact=True).check()
        s.locator('fieldset.qm-frage').nth(1).get_by_label('Name', exact=True).check()
        s.get_by_role('button', name='Antworten prüfen').click()
        s.locator('p.error', has_text='0 von 2 richtig').wait_for()
        s.locator('fieldset.qm-frage').nth(0).get_by_label('zwei').check()
        s.locator('fieldset.qm-frage').nth(1).get_by_label('Name', exact=True).check()
        s.locator('fieldset.qm-frage').nth(1).get_by_label('Geburtsdatum').check()
        s.get_by_role('button', name='Antworten prüfen').click()
        s.locator('.qm-geschafft').wait_for()
        s.goto(self.url + '/diskussion')
        s.get_by_role('button', name='Jeden Tag').click()
        s.locator('p.notice', has_text='Ihre Stimme zählt').wait_for()
        s.get_by_role('button', name='Gar nicht').click()
        s.locator('p.notice', has_text='Ihre Stimme zählt').wait_for()
        self.assertEqual(s.locator('ul.qm-umfrage b').all_inner_texts(), ['0', '0', '1'], 'eine Stimme je Person')

    def test_zwei_geraete(self):
        a, b = self.seite(), self.seite()
        for s in (a, b):
            s.goto(self.url + '/wissen?w=1&aendern=1')
        a.fill('[name=text]', 'Fassung von A')
        a.locator('.fe-formular button', has_text='Speichern').click()
        a.locator('main p.notice').wait_for()
        b.fill('[name=text]', 'Fassung von B')
        for _ in range(2):   # auch der zweite Klick überschreibt nichts, die Eingaben bleiben stehen
            b.locator('.fe-formular button', has_text='Speichern').click()
            b.wait_for_url('**fehler=**')
            b.wait_for_load_state()
            self.assertIn('inzwischen jemand anderes', b.locator('main p.error').inner_text())
            self.assertEqual(b.locator('[name=text]').input_value(), 'Fassung von B')
        b.goto(self.url + '/wissen?w=1&aendern=1')
        self.assertEqual(b.locator('[name=text]').input_value(), 'Fassung von A')
        b.fill('[name=text]', 'Fassung von A und B')
        b.locator('.fe-formular button', has_text='Speichern').click()
        b.locator('main p.notice').wait_for()

    def test_anhang(self):
        s = self.seite()
        s.goto(self.url + '/brett')
        s.set_input_files('[data-qm-hoch] input[type=file]', {'name': 'Plan.pdf', 'mimeType': 'application/pdf', 'buffer': b'%PDF-1.4\n%%EOF\n'})
        s.locator('.qm-anhang', has_text='Plan.pdf').wait_for()
        s.set_input_files('[data-qm-hoch] input[type=file]', {'name': 'boese.pdf', 'mimeType': 'application/pdf', 'buffer': b'<script>alert(1)</script>'})
        s.get_by_text('Nur PDF, Bilder').first.wait_for()
        self.assertEqual(s.locator('.qm-anhang').count(), 1)

    def test_vorlage(self):
        s = self.seite()
        s.goto(self.url + '/vorlagen?q=krankenkasse')
        s.locator('tr', has_text='Kostentraeger.name').get_by_role('button', name='Kopieren').click()
        self.assertEqual(s.evaluate('() => navigator.clipboard.readText()'), '$' + '{Kostentraeger.name}')
        s.goto(self.url + '/vorlagen/briefe?neu=1')
        s.fill('[name=titel]', 'Kurzer Brief')
        s.select_option('[name=anfang]', 'leer')
        s.get_by_role('button', name='Anlegen').click()
        s.get_by_role('button', name='Text', exact=True).click()
        s.locator('ol.qm-bausteine li').wait_for()
        s.fill('ol.qm-bausteine textarea', 'Hallo $' + '{Patient.vornahme}')
        s.get_by_role('button', name='Gruß').click()
        s.locator('ol.qm-bausteine li').nth(1).wait_for()
        s.locator('ol.qm-bausteine input:not([type=hidden])').press('Enter')      # Enter speichert, verschiebt nichts
        s.locator('p.notice').wait_for()
        self.assertEqual(s.locator('ol.qm-bausteine strong').all_inner_texts(), ['Text', 'Gruß'])
        s.get_by_role('button', name='Speichern', exact=True).last.click()
        s.locator('.qm-pruefung', has_text='eine Stelle ansehen').wait_for()
        self.assertEqual(s.get_by_role('button', name='Freigeben').count(), 0, 'mit Fehler keine Freigabe')
        with s.expect_download() as d:
            s.get_by_role('link', name='Als ODT herunterladen').click()
        self.assertEqual(d.value.suggested_filename, 'Kurzer-Brief-Entwurf.odt')
        s.goto(self.url + '/vorlagen/pruefen')
        s.set_input_files('[data-qm-pruefen] input[type=file]', d.value.path())
        s.locator('[data-qm-ergebnis]', has_text='Gemeint ist wohl „vorname“').wait_for()
        s.fill('[data-qm-pruefen] textarea', '$' + '{Patient.plzOrt()}')
        s.get_by_role('button', name='Text prüfen').click()
        s.locator('[data-qm-ergebnis]', has_text='1 Platzhalter geprüft, nichts gefunden').wait_for()


if __name__ == '__main__':
    unittest.main()
