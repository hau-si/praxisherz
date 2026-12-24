"""Leistungen der Kasse im Editor der Signatur und des Fragebogens (echter Browser): suchen, anklicken, Betrag, speichern – ohne Kasse unsichtbar.
Nur erfundene Daten; ohne Playwright oder Browser übersprungen. Aufruf: python3 -B -m unittest -v tests/browser/test_vertraege_editor.py
Mit EDITOR_BILDER=<Ordner> legt der Test Bilder bei 1440 und 390 px ab."""
import contextlib
import json
import os
import pathlib
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time
import unittest

try:
    from playwright.sync_api import expect, sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)
BILDER = os.environ.get('EDITOR_BILDER', '')
LISTE = [{'id': 'a' * 32, 'name': 'Reiseimpfung', 'code': '5855'}, {'id': 'b' * 32, 'name': 'Akupunktur', 'code': ''},
         {'id': 'c' * 32, 'name': 'Attest für den Sportverein', 'code': '70'}]


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class VertraegeEditor(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-vertrag-ed-')
        cls.php = None
        still = {'cwd': ROOT, 'stdout': subprocess.DEVNULL, 'stderr': subprocess.DEVNULL}
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp)
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], env=env, check=True, **still)
        for o in ('kasse_signatur', 'fragebogen_kasse'):
            pathlib.Path(cls.tmp, 'austausch', o).mkdir(parents=True, exist_ok=True)
        cls.liste(True)
        with socket.socket() as s:
            s.bind(('127.0.0.1', int(os.environ.get('EDITOR_PORT', '0'))))
            cls.port = s.getsockname()[1]
        cls.php = subprocess.Popen(['php', '-S', f'127.0.0.1:{cls.port}', 'scripts/modul-vorschau/router.php'], env=env, **still)
        for _ in range(100):
            try:
                socket.create_connection(('127.0.0.1', cls.port), timeout=0.2).close()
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
        if getattr(cls, 'pw', None):
            cls.pw.stop()
        if cls.php:
            cls.php.terminate()
            cls.php.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    @classmethod
    def liste(cls, da):
        for o in ('kasse_signatur', 'fragebogen_kasse'):
            f = pathlib.Path(cls.tmp, 'austausch', o, 'leistungen.json')
            if da:
                f.write_text(json.dumps({'format': 1, 'leistungen': LISTE}))
            else:
                f.unlink(missing_ok=True)

    def db(self, pfad, sql):
        with contextlib.closing(sqlite3.connect(f'{self.tmp}/{pfad}', timeout=10)) as c:
            return c.execute(sql).fetchall()

    def seite(self, pfad, breite=1440):
        pg = self.browser.new_page(viewport={'width': breite, 'height': 1000 if breite > 500 else 844})
        self.addCleanup(pg.close)
        self.fehler = []
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.goto(f'http://127.0.0.1:{self.port}{pfad}', wait_until='networkidle')
        return pg

    def bild(self, pg, name):
        if BILDER:
            pg.screenshot(path=f'{BILDER}/{name}.png')

    def test_signatur(self):
        igel = self.db('signatur/signatur.db', "SELECT id FROM vorlagen WHERE art='igel' ORDER BY id LIMIT 1")[0][0]
        pg = self.seite(f'/signatur/editor?vorlage={igel}')
        kasten = pg.locator('#ed-leistung')
        expect(kasten).to_be_visible()
        # Ziffer genügt: Eingabe + Enter wählt; ohne Betrag sagt der Editor gleich, was das an der Kasse heißt
        pg.locator('#ed-kl-suche').fill('5855')
        pg.locator('#ed-kl-suche').press('Enter')
        expect(kasten.locator('.us-chip')).to_have_text(['Reiseimpfung · GOÄ 5855 ×'])
        expect(pg.locator('#ed-kl-hinweis')).to_contain_text('fragt vor dem Bezahlen aber weiter')
        pg.locator('#ed-preis').fill('45')
        expect(pg.locator('#ed-kl-hinweis')).to_be_hidden()      # das Muster enthält {{betrag}}
        expect(pg.locator('#ed-vorschau')).to_contain_text('Reiseimpfung')
        self.bild(pg, 'signatur-1440')
        with pg.expect_response(lambda r: '/editor/speichern' in r.url) as antwort:
            pg.locator('#ed-speichern').click()
        self.assertTrue(antwort.value.ok)
        zeile = self.db('signatur/signatur.db', f'SELECT kassenleistungen, preis FROM vorlagen WHERE id={igel}')[0]
        self.assertEqual((json.loads(zeile[0]), zeile[1]), ([LISTE[0]], 4500))
        pg.wait_for_load_state('networkidle')
        expect(pg.locator('#ed-preis')).to_have_value('45,00')
        self.assertEqual(self.fehler, [])
        # eigene Vorlage ohne Betrag im Text: ein Klick ergänzt ihn
        neu = self.seite('/signatur/editor?vorlage=neu')
        neu.locator('#ed-kl-suche').fill('Akupunktur')
        neu.locator('#ed-preis').fill('30,5')
        expect(neu.locator('#ed-kl-hinweis')).to_contain_text('Der Betrag steht noch nicht im Text.')
        self.bild(neu, 'signatur-hinweis')
        neu.locator('#ed-kl-text').click()
        expect(neu.locator('#ed-kl-hinweis')).to_be_hidden()
        expect(neu.locator('#ed-vorschau')).to_contain_text('Kosten: 30,50 €')
        expect(neu.locator('#ed-dokument')).to_contain_text('Kosten: 30,50 €')
        # Zeitraum: 12 Monate vorgewählt; steht er nicht im Text, ergänzt ihn ein Klick
        expect(neu.locator('#ed-gilt')).to_have_value('1')
        expect(neu.locator('#ed-gilt-monate')).to_be_hidden()
        neu.locator('#ed-gilt').select_option(label='alle Behandlungen innerhalb von')
        expect(neu.locator('#ed-gilt-monate')).to_have_value('12')
        expect(neu.locator('#ed-gilt-hinweis')).to_contain_text('Der Zeitraum steht noch nicht im Text')
        self.bild(neu, 'signatur-zeitraum')
        neu.locator('#ed-gilt-text').click()
        expect(neu.locator('#ed-gilt-hinweis')).to_be_hidden()
        ende = neu.evaluate("""m => { const h = new Date(), z = new Date(h.getFullYear(), h.getMonth() + m + 1, 0); z.setDate(Math.min(h.getDate(), z.getDate()));
            return z.toLocaleDateString('de-DE', {day: '2-digit', month: '2-digit', year: 'numeric'}); }""", 12)
        expect(neu.locator('#ed-vorschau')).to_contain_text(f'gilt für alle Behandlungen bis {ende}')
        neu.locator('#ed-gilt').select_option(label='eine Behandlung')
        expect(neu.locator('#ed-gilt-hinweis')).to_contain_text('gewählt ist aber „eine Behandlung“')
        expect(neu.locator('#ed-gilt-text')).to_be_hidden()
        neu.locator('#ed-gilt').select_option(label='alle Behandlungen innerhalb von')
        neu.locator('#ed-gilt-monate').select_option('6')
        neu.locator('#ed-titel').fill('Akupunktur-Serie')
        with neu.expect_navigation():
            neu.locator('#ed-speichern').click()
        self.assertEqual(self.db('signatur/signatur.db', "SELECT gilt, preis FROM vorlagen WHERE titel='Akupunktur-Serie'"), [(6, 3050)])
        expect(neu.locator('#ed-gilt')).to_have_value('alle')
        expect(neu.locator('#ed-gilt-monate')).to_have_value('6')
        expect(neu.locator('#ed-gilt-hinweis')).to_be_hidden()
        # ohne Zeitraum setzt der Server nichts ein, also zeigt auch die Vorschau keinen Tag
        neu.locator('#ed-gilt').select_option(label='eine Behandlung')
        expect(neu.locator('#ed-vorschau')).to_contain_text('gilt für alle Behandlungen bis ….')
        neu.locator('#ed-gilt').select_option(label='alle Behandlungen innerhalb von')
        serie = neu.url.split('vorlage=')[1]
        neu.locator('#ed-dokument').get_by_text('Diese Vereinbarung gilt').click()
        self.assertEqual(self.db('signatur/signatur.db', f'SELECT gilt FROM vorlagen WHERE id={igel}'), [(0,)])
        # frei geschriebener Satz genügt auch, „eine Behandlung“ nicht
        for satz, da in (('Gilt für alle Behandlungen innerhalb von 6 Monaten.', True), ('Gilt für alle Behandlungen, sechs Monate lang', True),
                         ('Gilt für alle Behandlungen innerhalb von **6** Monaten', True), ('Gilt für eine Behandlung innerhalb von 6 Monaten', False),
                         ('Waren Sie in den letzten 6 Monaten krank?', False), ('Gilt für alle Behandlungen, 16 Monate', False)):
            neu.locator('#ed-eigenschaften textarea').first.fill(satz)
            (expect(neu.locator('#ed-gilt-hinweis')).to_be_hidden if da else expect(neu.locator('#ed-gilt-hinweis')).to_be_visible)()
        self.assertEqual(self.fehler, [])
        # am Handy, dann ohne Kasse
        hd = self.seite(f'/signatur/editor?vorlage={serie}', 390)
        self.assertLessEqual(hd.evaluate('document.documentElement.scrollWidth'), 390)
        hd.locator('#ed-leistung').scroll_into_view_if_needed()
        self.bild(hd, 'signatur-zeitraum-390')
        hd = self.seite(f'/signatur/editor?vorlage={igel}', 390)
        self.assertLessEqual(hd.evaluate('document.documentElement.scrollWidth'), 390)
        hd.locator('#ed-leistung').scroll_into_view_if_needed()
        self.bild(hd, 'signatur-390')
        self.liste(False)
        self.addCleanup(self.liste, True)
        neu = self.seite('/signatur/editor?vorlage=neu')
        expect(neu.locator('#ed-leistung')).to_be_hidden()

    def test_fragebogen(self):
        pg = self.seite('/fragebogen/vorlagen')
        boegen = self.db('fragebogen/fragebogen.db', 'SELECT id, daten FROM boegen')
        nr = next(i for i, d in boegen if 'Reiseimpf' in d and any(b['typ'] == 'unterschrift' for b in json.loads(d)['bausteine']))
        pg.goto(f'http://127.0.0.1:{self.port}/fragebogen/vorlagen?id={nr}', wait_until='networkidle')
        pg.locator('[data-fb-gl-suche]').fill('Unterschrift')
        pg.locator('[data-fb-gliederung] .fb-gl-knopf').last.click()
        block = pg.locator('[data-fb-leistung]')
        expect(block).to_be_visible()
        block.locator('[data-fb-leistung-suche]').fill('reise')
        block.locator('[data-fb-leistung-suche]').press('Enter')
        expect(block.locator('.vg-chip')).to_have_text(['Reiseimpfung · GOÄ 5855 ×'])
        expect(block).to_contain_text('fragt vor dem Bezahlen aber weiter')
        self.assertEqual(pg.evaluate('document.activeElement.hasAttribute("data-fb-betrag")'), True)
        pg.keyboard.type('45')
        expect(block).to_contain_text('über dem Unterschriftenfeld')
        pg.keyboard.press('Tab')
        expect(block.locator('[data-fb-betrag]')).to_have_value('45,00')
        expect(pg.frame_locator('.fb-ed iframe').locator('body')).to_contain_text('Leistung: Reiseimpfung (GOÄ 5855) – 45,00 €', timeout=10000)
        # Zeitraum: erscheint gleich über dem Unterschriftenfeld und übersteht das Speichern
        expect(block.locator('[data-fb-gilt-monate]')).to_be_hidden()
        block.locator('[data-fb-gilt]').select_option(label='alle Behandlungen innerhalb von')
        expect(block.locator('[data-fb-gilt-monate]')).to_have_value('12')
        expect(block).to_contain_text('der Betrag gilt je Behandlung')
        satz = 'gilt für alle Behandlungen bis 12 Monate nach der Unterschrift; der Betrag gilt je Behandlung'
        expect(pg.frame_locator('.fb-ed iframe').locator('body')).to_contain_text(satz, timeout=10000)
        block.locator('[data-fb-gilt-monate]').select_option('24')
        expect(pg.frame_locator('.fb-ed iframe').locator('body')).to_contain_text('bis 24 Monate nach der Unterschrift', timeout=10000)
        block.scroll_into_view_if_needed()
        self.bild(pg, 'fragebogen-1440')
        pg.locator('[data-fb-uebernehmen]').click()
        for _ in range(50):
            unter = [b for b in json.loads(self.db('fragebogen/fragebogen.db', f'SELECT daten FROM boegen WHERE id={nr}')[0][0])['bausteine'] if b.get('leistungen')]
            if unter:
                break
            pg.wait_for_timeout(100)
        self.assertEqual([(b['betrag'], b['gilt']) for b in unter], [(4500, 24)])
        self.assertEqual(self.fehler, [])
        hd = self.seite(f'/fragebogen/vorlagen?id={nr}', 390)
        self.assertLessEqual(hd.evaluate('document.documentElement.scrollWidth'), 390)
        hd.locator('[data-fb-gl-suche]').fill('Unterschrift')
        hd.locator('[data-fb-gliederung] .fb-gl-knopf').last.click()
        hd.locator('[data-fb-leistung]').scroll_into_view_if_needed()
        self.bild(hd, 'fragebogen-390')


if __name__ == '__main__':
    unittest.main()
