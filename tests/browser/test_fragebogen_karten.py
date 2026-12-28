"""Fachbausteine (Rauchen, Größe und Gewicht) und Skala im echten Browser: Patientenseite des Briefkastens am Handy und am Tablet, dazu der Editor
im Modul (frühere Fragen zusammenfassen). Nur erfundene Daten; der Bogen kommt aus einer nachgestellten Antwort. Ohne Playwright übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_fragebogen_karten.py"""
import base64
import hashlib
import json
import os
import shutil
import subprocess
import sys
import tempfile
import unittest

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from test_ablaeufe import BROWSER, ROOT, freier_port, sync_playwright, warten_auf  # noqa: E402

SCHLUESSEL = base64.b64encode(b'erfundener Schluessel').decode()
ABDRUCK = base64.urlsafe_b64encode(hashlib.sha256(b'erfundener Schluessel').digest()).decode()[:22]
BOGEN = {'titel': 'Beispielbogen', 'einleitung': 'Guten Tag, bitte beantworten Sie einige Fragen.',
         'sprachen': {'ar': {'titel': 'نموذج', 'einleitung': '', 'bausteine': {}}}, 'bausteine': [
    {'id': 'r', 'typ': 'rauchen', 'frage': 'Rauchen Sie?', 'pflicht': True},
    {'id': 'h', 'typ': 'janein', 'frage': 'Möchten Sie aufhören?', 'wenn': {'id': 'r', 'wert': 'ja'}},
    {'id': 'k', 'typ': 'koerper', 'frage': 'Wie groß und wie schwer sind Sie?'},
    {'id': 's', 'typ': 'skala', 'frage': 'Wie stark sind die Schmerzen?', 'min': 1, 'max': 10, 'links': 'kaum Schmerz', 'rechts': 'stärkster Schmerz'}]}


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Karten(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-karten-')
        cls.server = []
        env = dict(os.environ, BRIEFKASTEN_TEST='1', BRIEFKASTEN_DATEN=f'{cls.tmp}/bk', VORSCHAU_DATEN=f'{cls.tmp}/module')
        os.mkdir(f'{cls.tmp}/bk')
        with open(f'{cls.tmp}/bk/config.php', 'w', encoding='utf-8') as f:
            f.write("<?php return ['geheim' => '" + 'a' * 64 + "', 'ticket' => '" + 'b' * 64 + "', 'salz' => '" + 'c' * 32 + "'];")
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        cls.ports = {}
        for name, router, ordner in (('bk', 'briefkasten/public/index.php', ROOT / 'briefkasten/public'), ('module', 'scripts/modul-vorschau/router.php', ROOT)):
            cls.ports[name] = freier_port()
            cls.server.append(subprocess.Popen(['php', '-S', f'127.0.0.1:{cls.ports[name]}', str(ROOT / router)], cwd=ordner, env=env,
                                               stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL))
            warten_auf(cls.ports[name])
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
        for s in cls.server:
            s.terminate()
            s.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    def bogen(self, breite, hoehe, gross=False, bogen=None):
        pg = self.browser.new_page(viewport={'width': breite, 'height': hoehe})
        self.addCleanup(pg.close)
        self.fehler = []
        pg.set_default_timeout(6000)
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.on('console', lambda m: self.fehler.append(m.text) if 'Content Security' in m.text else None)
        self.einleitung = (bogen or BOGEN).get('einleitung', '').split('\n')[0]
        antwort = {'praxis': 'Praxis Dr. med. Erika Beispiel', 'bogen': bogen or BOGEN, 'schluessel': SCHLUESSEL, 'ticket': 'x', 'bits': 1, 'ablauf': 2000000000}
        pg.route('**/oeffnen', lambda r: r.fulfill(status=200, content_type='application/json', body=json.dumps(antwort)))
        if gross:
            pg.add_init_script("try { localStorage.setItem('ph-schrift', '2'); } catch (e) {}")
        pg.goto(f'http://127.0.0.1:{self.ports["bk"]}/f/{"A" * 22}#{ABDRUCK}', wait_until='networkidle')
        return pg

    def beginnen(self, pg):
        # Vor dem Geburtsdatum weder Titel noch Einleitung noch Zahl der Fragen
        vorher = pg.locator('body').inner_text() + pg.title()
        einleitung = getattr(self, 'einleitung', BOGEN['einleitung'])
        for t in filter(None, (einleitung, 'Beispielbogen', 'Aufnahmebogen', 'Fragen ·')):
            self.assertNotIn(t, vorher)
        pg.locator('input[type=date]').fill('1970-04-01')
        pg.locator('button.haupt').click()
        if einleitung and pg.get_by_text(einleitung).count():
            pg.locator('button.haupt').click()

    def passt(self, pg):
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), pg.viewport_size['width'], 'Seite breiter als der Bildschirm')

    def bild(self, pg, name):
        if os.environ.get('KARTEN_BILDER'):
            pg.wait_for_timeout(200)
            pg.screenshot(path=f'{os.environ["KARTEN_BILDER"]}/{name}.png')

    def test_patientenseite(self):
        for name, breite, hoehe, gross in (('handy', 390, 844, False), ('handy-gross', 390, 844, True), ('hoch', 820, 1180, False), ('quer', 1180, 820, False)):
            with self.subTest(name):
                pg = self.bogen(breite, hoehe, gross)
                self.beginnen(pg)
                pg.locator('button.haupt').click()                              # Pflicht
                pg.locator('.fehler').wait_for()
                pg.locator('.wahl.status .option').nth(1).click()               # Früher
                self.assertEqual(pg.locator('.teil').count(), 3)
                self.assertFalse(pg.locator('.fehler').is_visible())
                pg.locator('.teil input').nth(0).fill('20')
                self.bild(pg, f'rauchen-{name}')
                pg.locator('.wahl.status .option').nth(2).click()               # Ja: Zahlen bleiben
                self.assertEqual(pg.locator('.teil').count(), 2)
                self.assertEqual(pg.locator('.teil input').nth(0).input_value(), '20')
                pg.locator('.teil input').nth(1).fill('150')
                self.passt(pg)
                pg.locator('button.haupt').click()
                self.assertIn('höchstens 100', pg.locator('.fehler').inner_text())
                pg.locator('.teil input').nth(1).fill('15')
                pg.keyboard.press('Enter')
                pg.locator('h1, h2', has_text='Möchten Sie aufhören?').wait_for()  # Bedingung auf „Ja“
                pg.locator('.option').first.click()
                pg.locator('h1, h2', has_text='Wie groß und wie schwer sind Sie?').wait_for()
                pg.locator('.teil input').nth(0).fill('1,78')
                pg.locator('.teil input').nth(1).fill('82,5')
                self.assertEqual(pg.locator('.teil input').nth(0).input_value(), '178')
                self.bild(pg, f'koerper-{name}')
                self.passt(pg)
                pg.locator('button.haupt').click()
                pg.locator('.stufe').first.wait_for()
                kaesten = [k.bounding_box() for k in pg.locator('.stufe').all()]
                self.assertEqual(len(kaesten), 10)
                self.assertEqual(len({round(k['y']) for k in kaesten}), 1 if breite > 640 else 2)
                self.assertGreaterEqual(min(min(k['width'], k['height']) for k in kaesten), 44)
                self.bild(pg, f'skala-{name}')
                self.passt(pg)
                pg.locator('.stufe').nth(6).click()
                pg.locator('main', has_text='178 cm, 82,5 kg').wait_for()       # Übersicht, ohne BMI und Packungsjahre
                text = pg.locator('main').inner_text()
                self.assertIn('Zigaretten pro Tag: 20', text)
                self.assertNotIn('BMI', text)
                self.assertNotIn('Packungsjahre', text)
                self.assertEqual(self.fehler, [])

    def test_nie_und_arabisch(self):
        pg = self.bogen(390, 844)
        pg.locator('.sprachen button').nth(1).click()
        self.beginnen(pg)
        self.assertEqual(pg.locator('.wahl.status .option').nth(0).inner_text(), 'لا، أبدًا')
        self.passt(pg)
        self.bild(pg, 'arabisch')
        pg.locator('.wahl.status .option').nth(0).click()                       # „Nie“ geht gleich weiter, ohne Folgefrage
        pg.locator('.teile.zwei').wait_for()
        self.assertEqual(self.fehler, [])

    def test_doppeltipp_und_pflicht(self):
        """Zwei schnelle Tipps gehen nur eine Frage weiter; mit fehlender Pflichtantwort wird nie abgesendet."""
        ende = [{'id': 'p', 'typ': 'text', 'frage': 'Allergien?', 'pflicht': True}, {'id': 'x', 'typ': 'text', 'frage': 'Name der Hausärztin?'}]
        for erst, wahl in (({'typ': 'rauchen'}, '.option'), ({'typ': 'janein'}, '.option'), ({'typ': 'skala', 'min': 0, 'max': 5}, '.stufe'),
                           ({'typ': 'auswahl', 'optionen': [{'text': 'A'}, {'text': 'B'}]}, '.option')):
            with self.subTest(erst['typ']):
                pg = self.bogen(390, 844, bogen=dict(BOGEN, bausteine=[dict(erst, id='r', frage='Erste Frage?', pflicht=True)] + ende))
                gesendet = []
                pg.route('**/senden', lambda r, g=gesendet: (g.append(1), r.fulfill(status=200, content_type='application/json', body='{"ok": true}')))
                self.beginnen(pg)
                k = pg.locator(wahl).first.bounding_box()
                pg.mouse.click(k['x'] + 20, k['y'] + 20)
                pg.wait_for_timeout(60)
                pg.mouse.click(k['x'] + 20, k['y'] + 20)
                pg.wait_for_timeout(600)
                self.assertEqual(pg.locator('h2').inner_text(), 'Allergien?')
                self.assertEqual(gesendet, [])
        # Umentschieden, bevor es weitergeht: „Ja“ bleibt auf der Karte
        pg = self.bogen(390, 844)
        self.beginnen(pg)
        pg.evaluate("() => { const o = document.querySelectorAll('.wahl.status .option'); o[0].click(); o[2].click(); }")
        pg.wait_for_timeout(500)
        self.assertEqual(pg.locator('.teil').count(), 2)
        self.assertEqual(self.fehler, [])

    def test_zeichnung_quer_und_meldung(self):
        """Handy im Querformat: Bild ganz sichtbar, daneben Platz zum Rollen. Nach dem ersten Strich verschwindet die Meldung zur Pflicht."""
        zeichnung = {'id': 'z', 'typ': 'zeichnung', 'frage': 'Wo tut es weh?', 'pflicht': True, 'farben': ['pochend', 'drückend', 'stechend']}
        for name, breite, hoehe, gross in (('quer', 844, 390, False), ('quer-gross', 844, 390, True), ('quer-klein', 667, 375, True), ('hoch', 390, 844, False)):
            with self.subTest(name):
                pg = self.bogen(breite, hoehe, gross, dict(BOGEN, bausteine=[zeichnung]))
                self.beginnen(pg)
                bild = pg.locator('.z-bild')
                bild.scroll_into_view_if_needed()
                k = bild.bounding_box()
                self.assertGreater(k['width'], 150)
                self.assertAlmostEqual(k['width'] / k['height'], .9, delta=.02 if breite > hoehe else .1)
                self.passt(pg)
                if breite > hoehe:
                    self.assertLessEqual(k['height'], hoehe * .75)
                    self.assertGreaterEqual(breite - k['width'], 200)
                    self.bild(pg, f'zeichnung-{name}')
                pg.locator('button.haupt').click()
                self.assertTrue(pg.locator('.fehler').is_visible())
                bild.scroll_into_view_if_needed()
                k = bild.bounding_box()
                pg.mouse.move(k['x'] + 60, k['y'] + 60)
                pg.mouse.down()
                pg.mouse.move(k['x'] + 90, k['y'] + 90, steps=4)
                pg.mouse.up()
                self.assertEqual(pg.locator('.z-bild g path').count(), 1)
                self.assertFalse(pg.locator('.fehler').is_visible())
                self.assertEqual(self.fehler, [])

    def test_rauchen_knoepfe_grosse_schrift(self):
        """Lange Wörter bei größter Schrift: Knöpfe brechen um, der Text bleibt im Knopf."""
        sprachen = ('en', 'tr', 'ar', 'ru', 'uk', 'pl', 'ro', 'fr', 'it', 'es')
        bogen = dict(BOGEN, sprachen={c: {'titel': '', 'einleitung': '', 'bausteine': {}} for c in sprachen})
        for breite in (320, 390):
            for c in ('de',) + sprachen:
                with self.subTest(f'{breite} {c}'):
                    pg = self.bogen(breite, 700, True, bogen)
                    pg.locator(f'.sprache[lang={c}]').click()
                    self.beginnen(pg)
                    zu = pg.evaluate("() => Array.from(document.querySelectorAll('.wahl.status .option')).filter(k => k.scrollWidth > k.clientWidth + 1).map(k => k.textContent)")
                    self.assertEqual(zu, [])
                    self.passt(pg)
                    pg.close()

    def test_editor_fasst_zusammen(self):
        pg = self.browser.new_page(viewport={'width': 1440, 'height': 1000})
        self.addCleanup(pg.close)
        fehler = []
        pg.set_default_timeout(6000)
        pg.on('pageerror', lambda e: fehler.append(str(e)))
        pg.goto(f'http://127.0.0.1:{self.ports["module"]}/fragebogen/vorlagen', wait_until='networkidle')
        pg.locator('a[aria-label="Aufnahmebogen (ausführlich) bearbeiten"]').click()
        pg.wait_for_load_state('networkidle')
        vorher = pg.locator('.fb-gl-zeile').count()
        knopf = pg.locator('button', has_text='In einen Baustein zusammenfassen')
        self.assertEqual(knopf.count(), 1)
        self.bild(pg, 'editor-vorher')
        knopf.click()
        self.assertEqual(knopf.count(), 0)
        self.assertIn('erst nach „Übernehmen“', pg.locator('.fb-fassen').inner_text())
        self.assertLess(pg.locator('.fb-gl-zeile').count(), vorher)
        self.bild(pg, 'editor-nachher')
        pg.locator('.fb-speichern button.primary').click()
        pg.wait_for_url('**ok=bogen**')
        self.assertEqual(knopf.count(), 0)
        self.assertEqual(fehler, [])


    def test_editor_tastatur_und_wechsel(self):
        pg = self.browser.new_page(viewport={'width': 1440, 'height': 1000})
        self.addCleanup(pg.close)
        pg.set_default_timeout(6000)
        pg.goto(f'http://127.0.0.1:{self.ports["module"]}/fragebogen/vorlagen?neu=1', wait_until='networkidle')
        pg.locator('[data-fb-neu]').click()
        pg.locator('.fb-art-mehr').select_option('zeichnung')
        for n in ('Knie', 'Bauch'):                                             # Bilder mit der Tastatur durchsehen: der Fokus bleibt am Chip
            pg.locator('.fb-zwahl .vg-chip', has_text=n).focus()
            pg.keyboard.press('Enter')
            self.assertEqual(pg.evaluate('document.activeElement.textContent'), n)
        pg.locator('.fb-art-mehr').select_option('koerper')
        werte = pg.evaluate("Array.from(document.querySelectorAll('[data-fb-bausteine] input, [data-fb-bausteine] textarea')).map(x => x.value)")
        self.assertIn('Wie groß und wie schwer sind Sie?', werte)
        self.assertNotIn('Schmerzbild', werte)


if __name__ == '__main__':
    unittest.main()
