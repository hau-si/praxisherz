"""Recall an der Patientenkarte und „Patient erinnern“ in Dokumente im echten Browser (Vorschau mit erfundenen Daten): Erledigt mit einem Klick und Rückgängig,
Kontrolle aus einem Brief nur nach dem Klick auf „Vormerken“; Kasse oder Privat im Sono laut Verzeichnis. Aufruf: python3 -B -m unittest -v tests/browser/test_recall_karte.py"""
import contextlib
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
    from playwright.sync_api import sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class RecallKarte(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-recall-')
        cls.server = None
        env = dict(os.environ, VORSCHAU_DATEN=f'{cls.tmp}/module', OMP_THREAD_LIMIT='1', PHP_CLI_SERVER_WORKERS='3')
        still = {'cwd': ROOT, 'check': True, 'stdout': subprocess.DEVNULL, 'stderr': subprocess.DEVNULL}
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], env=env, **still)
        subprocess.run(['php', 'scripts/modul-vorschau/init-recall.php', f'{cls.tmp}/module'], env=env, **still)
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0))
            port = s.getsockname()[1]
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

    def seite(self, pfad, breite=1440):
        pg = self.browser.new_page(viewport={'width': breite, 'height': 1000}, locale='de-DE')
        self.addCleanup(pg.close)
        pg.on('pageerror', lambda e: self.fail(str(e)))
        pg.goto(self.url + pfad, wait_until='networkidle')
        return pg

    def meldungen(self):
        return sorted(pathlib.Path(self.tmp, 'module/dokumente-recall').glob('recall-*.json'))

    def passt(self, pg):
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0)

    def test_erledigt_und_rueckgaengig(self):
        for breite in (1440, 390):
            pg = self.seite('/dokumente/?id=1', breite)
            teil = pg.locator('.pk-recall').first
            teil.get_by_text('Grippeimpfung fällig').wait_for()
            self.assertNotIn('Gesundheitsuntersuchung', teil.inner_text())       # erst in 200 Tagen: nur in der Übersicht
            self.passt(pg)
            teil.get_by_role('button', name='Erledigt').click()
            pg.locator('.pk-recall', has_text='Grippeimpfung fällig').wait_for(state='detached')
            pg.get_by_role('button', name='Rückgängig').first.click()
            pg.locator('.pk-recall').first.get_by_text('Grippeimpfung fällig').wait_for()

    def test_zweiter_pc(self):
        eins, zwei = self.seite('/dokumente/?id=1'), self.seite('/dokumente/?id=1')
        for pg in (eins, zwei):
            pg.locator('.pk-recall').first.get_by_text('Grippeimpfung fällig').wait_for()
        eins.locator('.pk-recall').first.get_by_role('button', name='Erledigt').click()
        eins.get_by_role('button', name='Rückgängig').first.wait_for()
        zwei.locator('.pk-recall').first.get_by_role('button', name='Erledigt').click()    # Karte von vorhin: kein Fehler, nichts doppelt
        zwei.get_by_text('Das war schon erledigt.').wait_for()
        self.assertEqual(zwei.get_by_role('button', name='Rückgängig').count(), 0)
        zwei.locator('.pk-recall', has_text='Grippeimpfung fällig').wait_for(state='detached')
        eins.get_by_role('button', name='Rückgängig').first.click()
        eins.locator('.pk-recall').first.get_by_text('Grippeimpfung fällig').wait_for()

    def test_uebersicht_zeigt_auch_spaeteres(self):
        with contextlib.closing(sqlite3.connect(f'{self.tmp}/module/patienten/patienten.sqlite')) as db:
            rid = db.execute("SELECT rid FROM patienten WHERE nummer = '4711'").fetchone()[0]
        for breite in (1440, 390):
            pg = self.seite(f'/verwaltung/patienten?id={rid}&ansicht=uebersicht', breite)
            spaeter = pg.locator('.pk-recall').get_by_text('Gesundheitsuntersuchung ab')
            spaeter.wait_for(state='attached')
            if not spaeter.is_visible():             # am Handy hinter „+N“
                pg.locator('.pk-plus button').click()
            self.assertTrue(spaeter.is_visible())
            self.assertEqual(pg.locator('.pk-recall').get_by_role('button', name='Erledigt').count(), 2)
            self.passt(pg)

    def test_sono_kasse_laut_verzeichnis(self):
        pg = self.seite('/sono/?id=3')
        teil = pg.locator('#so-leistung')
        wahl = teil.locator('input[name=leistung_art]:checked')
        self.assertEqual(wahl.input_value(), 'kasse')                            # HZV: dieselben Ziffern wie Kasse
        teil.get_by_text('laut Verzeichnis: Kasse (HZV)').wait_for()
        kasse = teil.locator('textarea').input_value()
        self.assertTrue(kasse)
        teil.locator('label.chip', has_text='Privat').click()
        teil.get_by_text('Im Verzeichnis steht: Kasse (HZV)').wait_for()
        self.assertNotEqual(teil.locator('textarea').input_value(), kasse)
        handy = self.seite('/sono/?id=4', 390)                                   # nicht im Verzeichnis: wie immer keine Wahl
        self.assertEqual(handy.locator('#so-leistung input[name=leistung_art]:checked').input_value(), '')
        self.assertEqual(handy.locator('#so-leistung-verz').count(), 0)
        self.passt(handy)

    def test_kontrolle_aus_dem_brief(self):
        pg = self.seite('/dokumente/?id=3&bereich=arzt')
        feld = pg.locator('.dk-kern.zu_tun .dk-erinnern')
        self.assertIn('Patient erinnern: 1 Jahr', feld.locator('summary').inner_text())
        feld.locator('summary').click()
        self.assertIn('Kontrolle in einem Jahr', feld.locator('q').inner_text())
        tag = feld.locator('input[name=termin]')
        self.assertEqual(tag.input_value(), '2027-12-05')                       # ab Briefdatum 05.12.2026
        self.assertIn('21.11.2027', feld.locator('[data-dk-erab]').inner_text())
        feld.get_by_role('button', name='6 Monate').click()
        self.assertEqual(tag.input_value(), '2027-06-05')
        self.assertEqual(feld.get_by_role('button', name='6 Monate').get_attribute('aria-pressed'), 'true')
        feld.locator('select[name=anlass]').select_option('2')
        self.assertTrue(feld.locator('[data-dk-erab]').is_hidden())             # ohne Vorlauf steht nichts da
        feld.locator('select[name=anlass]').select_option('0')
        feld.get_by_role('button', name='1 Jahr').click()
        self.assertEqual(self.meldungen(), [], 'Ansehen und Auswählen merkt nichts vor')
        feld.get_by_role('button', name='Vormerken').click()
        liste = pg.locator('.dk-erliste')
        liste.get_by_text('Kontrolltermin am 05.12.2027').wait_for()
        for teil in ('usterfrau', '815', '1955'):
            self.assertNotIn(teil, pg.url.split('/', 3)[3])        # ohne Rechner und Port, der kann zufällig passen
        self.passt(pg)
        liste.get_by_role('button', name='Rückgängig').click()
        pg.locator('.dk-erliste').wait_for(state='detached')
        self.assertIn('Patient erinnern: 1 Jahr', pg.locator('.dk-kern.zu_tun .dk-erinnern summary').inner_text())
        handy = self.seite('/dokumente/?id=3&bereich=arzt', 390)
        handy.locator('.dk-kern.zu_tun .dk-erinnern summary').click()
        handy.get_by_role('button', name='Vormerken').first.scroll_into_view_if_needed()
        self.passt(handy)


if __name__ == '__main__':
    unittest.main()
