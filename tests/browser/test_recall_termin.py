"""Termin aus dem Recall und „An die Kasse“ im echten Browser (Vorschau mit erfundenen Daten): vom Sono-Befund zum Kalender mit Wunschzeit, offene Vorgaben als Knöpfe
auf „Termin vergeben“, Selbstzahler mit angehakten Leistungen in der Kasse. BILDER=<Ordner> legt Bilder ab. Aufruf: python3 -B -m unittest -v tests/browser/test_recall_termin.py"""
import datetime
import json
import os
import pathlib
import re
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import unittest
import zoneinfo

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from adressen import ohne_zufall  # noqa: E402

try:
    from playwright.sync_api import sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class RecallTermin(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-recall-termin-')
        cls.server = None
        env = dict(os.environ, VORSCHAU_DATEN=f'{cls.tmp}/module', VORSCHAU_KASSE=f'{cls.tmp}/kasse', OMP_THREAD_LIMIT='1', PHP_CLI_SERVER_WORKERS='3')
        def php(*args, **mehr):
            return subprocess.run(['php', *args], cwd=ROOT, env=dict(env, **mehr), check=True, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL).stdout
        php('scripts/modul-vorschau/init.php')
        php('scripts/modul-vorschau/init-recall.php', f'{cls.tmp}/module')
        php('scripts/kasse-vorschau/init.php', VORSCHAU_DATEN=f'{cls.tmp}/kasse')
        cls.wie = json.loads(php('scripts/modul-vorschau/init-recall-termin.php', f'{cls.tmp}/module', f'{cls.tmp}/kasse'))
        while True:
            with socket.socket() as s:
                s.bind(('127.0.0.1', 0))
                port = s.getsockname()[1]
            if '4711' not in str(port):
                break
        cls.url = f'http://127.0.0.1:{port}'
        cls.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT, env=env, start_new_session=True,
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
        if getattr(cls, 'pw', None):
            cls.pw.stop()
        if cls.server:
            os.killpg(cls.server.pid, 15)   # eigene Gruppe: Server und seine Arbeiter
            cls.server.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    def seite(self, pfad, breite=1400):
        pg = self.browser.new_page(viewport={'width': breite, 'height': 1000}, locale='de-DE')
        self.addCleanup(pg.close)
        pg.on('pageerror', lambda e: self.fail(str(e)))
        pg.goto(self.url + pfad, wait_until='networkidle')
        return pg

    def bild(self, pg, name):
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0, name)
        if os.environ.get('BILDER'):
            pg.screenshot(path=f'{os.environ["BILDER"]}/{name}.png', full_page=True)

    def meldungen(self):
        o = []
        for f in sorted(pathlib.Path(self.tmp, 'module/kalender-platz').glob('recall-*.json')):
            o.append(json.loads(f.read_text()))
            f.unlink()
        return o

    def test_sono_zum_kalender(self):
        for breite in (1400, 390):
            pg = self.seite(f'/sono/?id={self.wie["studie"]}&bereich=alle', breite)
            self.bild(pg, f'sono-fertig-{breite}')
            pg.get_by_role('link', name='Kontrolltermin geben').click()
            pg.wait_for_load_state('networkidle')
            self.assertNotRegex(ohne_zufall(pg.url), r'Mustermann|4711|1970')
            um = (datetime.datetime.now(zoneinfo.ZoneInfo('Europe/Berlin')).date() + datetime.timedelta(days=180)).strftime('%d.%m.%Y')
            self.assertEqual(pg.locator('[data-kal-wtext]').input_value(), f'um {um}')
            self.assertIn('Mustermann', pg.locator('.pk-platz').inner_text())
            pg.get_by_role('link', name='Ultraschall').click()
            pg.wait_for_load_state('networkidle')
            self.assertEqual(pg.locator('[data-kal-wtext]').input_value(), f'um {um}')
            pg.locator('[data-kal-wunsch-aus] [data-kal-zeit]:checked').wait_for(state='attached')
            self.assertEqual(pg.locator('[data-kal-recall]').input_value(), 'sono:0123456789abcdef')
            self.bild(pg, f'kalender-kontrolle-{breite}')
        pg.locator('button.kal-los').click()
        pg.get_by_text('Die Erinnerung im Recall ist damit erledigt.').wait_for()
        m = self.meldungen()
        self.assertEqual([(x['was'], x.get('sono'), x['stand']) for x in m], [('termin', '0123456789abcdef', 'vergeben')])
        # Beim nächsten Mal steht die Terminart schon da
        pg = self.seite('/kalender/vergeben?fuer=sono-abdomen')
        self.assertIn('Ultraschall', pg.locator('.kal-arten .on').inner_text())

    def test_offenes_am_tresen(self):
        pg = self.seite(f'/sono/?id={self.wie["studie"]}&bereich=alle')      # damit gilt Max Mustermann im Tab
        pg.goto(self.url + '/kalender/vergeben?art=' + self.wie['art'], wait_until='networkidle')
        k = pg.locator('[data-kal-recall-offen]')
        k.get_by_role('button').first.wait_for()
        self.assertEqual(k.get_by_role('button').count(), 2)
        self.bild(pg, 'kalender-offen-1400')
        k.get_by_role('button', name=re.compile(', um ')).click()
        pg.locator('[data-kal-wunsch-aus] [data-kal-zeit]:checked').wait_for(state='attached')
        wert = pg.locator('[data-kal-recall]').input_value()
        self.assertRegex(wert, r'^posten:\d+$')
        self.assertEqual(k.locator('.on').count(), 1)
        # Jemand anderes gewählt: Der Verweis gehört nicht zu ihm
        pg.locator('.pk-platz .pk-weg').first.click()
        pg.wait_for_timeout(300)
        self.assertTrue(k.is_hidden())
        pg.locator('.pk-platz input').first.fill('Musterfrau')
        pg.get_by_text('Musterfrau').first.click()
        pg.wait_for_timeout(1200)
        self.assertEqual(pg.locator('[data-kal-recall]').input_value(), '')

    def test_stichwort_behaelt_die_erinnerung(self):
        """Erst „Offen im Recall“, dann das Stichwort: Die Seite kommt mit längerer Dauer neu, Wunschzeit und Erinnerung bleiben; Warteliste und Reihe stehen daneben."""
        for breite in (1440, 390):
            pg = self.seite(f'/sono/?id={self.wie["studie"]}&bereich=alle', breite)
            pg.goto(self.url + '/kalender/vergeben?art=' + self.wie['art'], wait_until='networkidle')
            k = pg.locator('[data-kal-recall-offen]')
            k.get_by_role('button', name=re.compile(', um ')).click()
            erinnerung, wunsch = pg.locator('[data-kal-recall]').input_value(), pg.locator('[data-kal-wtext]').input_value()
            pg.locator('#kal-worum').fill('Leber')
            pg.locator('.kal-suche-treffer a', has_text='40 Min.').wait_for()
            self.bild(pg, f'kalender-alles-{breite}')
            pg.locator('#kal-worum').press('Enter')
            pg.wait_for_url('**anlass=*')
            pg.locator('[data-kal-wunsch-aus] [data-kal-zeit]:checked').wait_for(state='attached')
            self.assertEqual((pg.locator('[data-kal-recall]').input_value(), pg.locator('[data-kal-wtext]').input_value()), (erinnerung, wunsch))
            k.locator('.on').wait_for()
            self.assertIn('40 Min.', pg.locator('.kal-fazit').inner_text())
            self.assertEqual(pg.locator('.kal-warte-neu').count(), 1)
            self.bild(pg, f'kalender-anlass-{breite}')
            # Erinnerung wieder abgewählt: Auch die nächste Seite kennt sie nicht mehr
            k.locator('.on').click()
            pg.locator('#kal-worum').fill('Leber')
            pg.locator('#kal-worum').press('Enter')
            pg.wait_for_url(lambda u: 'recall=' not in u)
            self.assertEqual((pg.locator('[data-kal-recall]').input_value(), pg.locator('[data-kal-wtext]').input_value()), ('', ''))

    def test_an_die_kasse(self):
        pg = self.seite(f'/sono/?id={self.wie["studie"]}&bereich=alle')
        pg.get_by_role('link', name='An die Kasse').click()
        pg.wait_for_load_state('networkidle')
        self.assertNotIn('leistung', pg.url)
        f = pg.frame_locator('iframe')
        f.locator('#basket-lines .basket-line').nth(1).wait_for()
        text = f.locator('#basket-lines').inner_text()
        for name in self.wie['leistungen']:
            self.assertIn(name, text)
        self.assertIn('Mustermann', pg.locator('main').inner_text())
        self.bild(pg, 'kasse-1400')
        # Nur einmal: Ein neuer Vorgang beginnt leer
        pg.reload(wait_until='networkidle')
        self.assertEqual(f.locator('#basket-lines .basket-line').count(), 0)

    def test_bausteine(self):
        pg = self.seite('/sono/bausteine?art=abdomen')
        self.assertEqual(pg.locator('input[name="selbst[]"]:checked').count(), 2)


if __name__ == '__main__':
    unittest.main()
