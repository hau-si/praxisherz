"""Zusatzwerte zur Blutabnahme im echten Browser (Chromium über Playwright) gegen die Vorschau von Kalender, Kasse und Signatur mit erfundenen Daten:
Übersicht des Patienten, Vertrag aus der Kasse nach Signatur,
Unterschrift (nachgestellt), Blut abgenommen, bar bezahlt; „Werte ändern“ und die Laborliste mit Ausdruck. Am Handy (390 px) rollt nichts zur Seite.
Ohne Playwright übersprungen. PH_BILDER=<Ordner> legt Bilder ab.
Aufruf: python3 -B -m unittest -v tests/browser/test_laborauftrag.py"""
import contextlib
import datetime
import os
import pathlib
import shutil
import subprocess
import sys
import tempfile
import unittest
import zoneinfo

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from test_ablaeufe import BROWSER, ROOT, freier_port, sync_playwright, warten_auf  # noqa: E402

# Unterschrift am Pad nachgestellt: den neuesten Vorgang unterschreiben und der Kasse melden wie der Pad-Dienst
UNTERSCHRIFT = '''require "core/php/modul/Praxisherz.php"; require "modules/signatur/src/bootstrap.php";
PraxisherzSignatur\\Speicher::$data = "$argv[1]/signatur"; PraxisherzSignatur\\Ablage::$austausch = "$argv[2]/austausch/kasse_signatur";
$id = (int)PraxisherzSignatur\\Speicher::pdo()->query("SELECT MAX(id) FROM vorgaenge")->fetchColumn();
PraxisherzSignatur\\Speicher::pdo()->exec("UPDATE vorgaenge SET status = 'unterschrieben', unterschrieben = " . time() . " WHERE id = $id");
echo PraxisherzSignatur\\Vertrag::melden(PraxisherzSignatur\\Seite::vorgang($id)) ? "ja" : "nein";'''


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Laborauftrag(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-labor-')
        cls.kasse = tempfile.mkdtemp(prefix='ph-labork-')
        cls.server = None
        # Die Kasse rechnet mit dem echten Tag, der Kalender steht auf 08:15 Uhr desselben Tages
        jetzt = str(int(datetime.datetime.now(zoneinfo.ZoneInfo('Europe/Berlin')).replace(hour=8, minute=15, second=0, microsecond=0).timestamp()))
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp, VORSCHAU_KASSE=cls.kasse, PHP_CLI_SERVER_WORKERS='4', PRAXISHERZ_KALENDER_JETZT=jetzt, VORSCHAU_BILDER='1')
        still = {'cwd': ROOT, 'stdout': subprocess.DEVNULL, 'stderr': subprocess.DEVNULL}
        subprocess.run(['php', 'scripts/kasse-vorschau/init.php'], env=dict(env, VORSCHAU_DATEN=cls.kasse), check=True, **still)
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], env=env, check=True, **still)
        cls.termin = subprocess.run(['php', 'scripts/modul-vorschau/init-kalender-labor.php'], env=env, check=True, cwd=ROOT, capture_output=True, text=True).stdout.strip()
        os.makedirs(cls.tmp + '/zettel', exist_ok=True)      # damit der Kalender in der Übersicht antwortet (router.php)
        port = freier_port()
        cls.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], env=env, start_new_session=True, **still)
        warten_auf(port)
        cls.url = f'http://127.0.0.1:{port}'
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
        if cls.server:
            with contextlib.suppress(ProcessLookupError):
                os.killpg(cls.server.pid, 15)   # eigene Gruppe: Server und seine Arbeiter
            cls.server.wait(timeout=10)
        for o in (cls.tmp, cls.kasse):
            shutil.rmtree(o, ignore_errors=True)

    def seite(self, breite=1440, hoehe=1000):
        s = self.browser.new_page(viewport={'width': breite, 'height': hoehe})
        s.set_default_timeout(15000)
        self.fehler = []
        s.on('pageerror', lambda e: self.fehler.append(str(e)))
        self.addCleanup(s.close)
        return s

    def bild(self, s, name, wo=None):
        ordner = os.environ.get('PH_BILDER')
        if ordner:
            (s.locator(wo) if wo else s).screenshot(path=f'{ordner}/{name}.png')

    def passt(self, s, wo):
        """Nichts rollt zur Seite."""
        breit, sicht = s.evaluate('[document.documentElement.scrollWidth, document.documentElement.clientWidth]')
        self.assertLessEqual(breit, sicht, f'{wo} rollt zur Seite')

    def test_1_laborliste(self):
        for breite, name in ((1440, 'laborliste'), (390, 'laborliste-handy')):
            s = self.seite(breite, 900)
            s.goto(self.url + '/kalender/')
            self.passt(s, name + '-tag')
            self.bild(s, name + '-tag')
            s.locator('.kal-tag .zeitkopf .kal-zur-laborliste').click()      # ein Klick vom Kopf des Tages
            s.locator('.kal-ll-tab .zeile').nth(3).wait_for()
            self.assertIn('Kontrolle Diabetes oder Herz', s.locator('.kal-ll').inner_text())
            self.passt(s, name)
            self.bild(s, name)
            self.assertEqual(self.fehler, [])
        haken = s.locator('.kal-ll-haken').first
        haken.click()
        s.locator('.kal-ll-haken[aria-checked="true"]').wait_for()
        s.locator('.kal-ll-haken').first.click()
        s.locator('.kal-ll-haken[aria-checked="true"]').wait_for(state='detached')
        s = self.seite(900, 700)
        s.goto(self.url + '/kalender/laborliste/druck')
        text = s.locator('body').inner_text()
        self.assertIn('Beispiel, Heinz', text)
        self.assertNotIn('Diabetes', text)
        self.bild(s, 'laborliste-druck')

    def test_2_werte_aendern(self):
        for breite in (1440, 390):
            s = self.seite(breite, 1000)
            s.goto(f'{self.url}/kalender/labor?id={self.termin}')
            s.locator('.kal-lw-form').wait_for()
            self.passt(s, 'Werte ändern')
            self.bild(s, f'werte-{breite}')
        s.locator('input[name="laborname[]"]').first.fill('Zink')
        s.get_by_role('button', name='Speichern').click()
        s.locator('p.notice').wait_for()
        self.assertIn('Zink', s.locator(f'#t{self.termin} .kal-labor').inner_text())
        self.passt(s, 'Tag')
        self.bild(s, 'tag-handy')

    def test_3_vertrag_blut_zahlung(self):
        s = self.seite()
        uebersicht = self.url + '/verwaltung/patienten?ansicht=uebersicht&id=' + self.rid()
        s.goto(uebersicht)
        s.get_by_role('link', name='Vertrag ans Pad').wait_for()
        self.bild(s, 'termintag')
        klein = self.seite(390, 900)
        klein.goto(uebersicht)
        klein.get_by_role('link', name='Vertrag ans Pad').wait_for()
        self.passt(klein, 'Übersicht')
        self.bild(klein, 'termintag-handy')
        s.get_by_role('link', name='Vertrag ans Pad').click()
        s.wait_for_url('**/kasse/**')
        kasse = s.frame_locator('iframe').first
        kasse.locator('.la-schritte').wait_for()
        self.assertIn('Zink', kasse.locator('.la-labor').inner_text())
        self.assertTrue(kasse.get_by_role('button', name='Bar').is_disabled())
        s.set_viewport_size({'width': 1366, 'height': 768})      # der übliche Bildschirm am Empfang: ohne Rollen sichtbar, was zu tun ist
        self.im_bild(s, kasse.get_by_role('button', name='Vertrag ans Pad'))
        ziel = kasse.get_by_role('link', name='Zum Termin').first.get_attribute('href')
        self.assertRegex(ziel, r'^/kalender/\?tag=\d{4}-\d\d-\d\d&id=' + str(self.termin) + '#t' + str(self.termin) + '$')
        self.bild(s, 'kasse-vertrag')
        kasse.get_by_role('button', name='Vertrag ans Pad').click()
        s.wait_for_url('**/signatur/**')
        s.locator('#n-gewaehlt-dok', has_text='Zusätzliche Laborwerte').wait_for()
        self.assertIn('Rechnung vom Labor', s.locator('#n-liste-eintraege').text_content())
        self.assertFalse(s.locator('#n-liste-eintraege').is_visible())      # zugeklappt, die Summe steht da
        self.bild(s, 'signatur')
        self.im_bild(s, s.locator('.us-korb-los'))
        self.bild(s, 'signatur')
        s.get_by_label('Pad (Arbeitsplatz)').select_option(index=1)
        s.locator('.us-korb-los').click()
        s.locator('.vg-zeile', has_text='Zusätzliche Laborwerte').first.wait_for()
        self.assertEqual(subprocess.run(['php', '-r', UNTERSCHRIFT, self.tmp, self.kasse], cwd=ROOT, capture_output=True, text=True).stdout, 'ja')
        s.goto(f'{self.url}/kasse/?labor={self.kennung()}')      # wie der Minutendienst: Die Kasse liest den Vertrag beim Öffnen
        s.frame_locator('iframe').first.locator('.la-schritte li.ok').wait_for()
        s.goto(uebersicht)
        s.get_by_role('button', name='Blut abgenommen').click()
        s.get_by_role('link', name='Rechnung und Zahlung').click()
        s.wait_for_url('**/kasse/**')
        kasse = s.frame_locator('iframe').first
        bar = kasse.get_by_role('button', name='Bar')
        bar.wait_for()
        self.bild(s, 'kasse-zahlung')
        bar.click()
        kasse.get_by_role('button', name='Ja, bar erhalten').click()
        kasse.get_by_text('12,73 € bar').first.wait_for()
        self.bild(s, 'kasse-bezahlt')
        s.goto(uebersicht)
        s.get_by_text('bezahlt', exact=True).first.wait_for()
        self.assertEqual(s.get_by_role('link', name='Werte ändern').count(), 0)
        # Danach abgesagt: Der Hinweis zur Rückzahlung steht auch über der Zahlung
        import sqlite3
        with contextlib.closing(sqlite3.connect(self.tmp + '/kalender/kalender.db')) as db, db:
            db.execute("UPDATE termine SET stand = 'abgesagt', fassung = fassung + 1 WHERE id = ?", (int(self.termin),))
        s.goto(self.url + '/kalender/')
        s.goto(f'{self.url}/kasse/?labor={self.kennung()}')
        hinweis = s.frame_locator('iframe').first.locator('#labor-hinweise')
        hinweis.wait_for()
        self.assertIn('Bitte Rückzahlung prüfen', hinweis.inner_text())
        self.bild(s, 'kasse-rueckzahlung')
        self.assertEqual(self.fehler, [])

    def im_bild(self, s, knopf):
        k = knopf.first.bounding_box()
        self.assertLessEqual(k['y'] + k['height'], s.viewport_size['height'], 'nur mit Rollen zu sehen')

    def rid(self):
        import sqlite3
        with contextlib.closing(sqlite3.connect(self.tmp + '/patienten/patienten.sqlite')) as db:
            return str(db.execute("SELECT rid FROM patienten WHERE nummer = '4711'").fetchone()[0])

    def kennung(self):
        import sqlite3
        with contextlib.closing(sqlite3.connect(self.tmp + '/kalender/kalender.db')) as db:
            return db.execute('SELECT kennung FROM laborwuensche WHERE termin = ?', (int(self.termin),)).fetchone()[0]


if __name__ == '__main__':
    unittest.main()
