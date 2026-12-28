"""Aufruf „Patientenübersicht“ aus T2med im echten Browser (Chromium über Playwright) gegen die Vorschau, T2med nachgestellt: ein Klick öffnet die
Übersicht mit genau diesem Patienten, der Patient gilt danach im Tab, ein neuer Patient wird mit einem Knopf angelegt; nie Angaben in einer Adresse.
Aufruf: python3 -B -m unittest -v tests/browser/test_t2med_uebersicht.py"""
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
class T2medUebersicht(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-t2p-')
        cls.server = None
        env = dict(os.environ, VORSCHAU_DATEN=f'{cls.tmp}/kasse', VORSCHAU_VERSAND='1', OMP_THREAD_LIMIT='1')
        still = {'cwd': ROOT, 'check': True, 'stdout': subprocess.DEVNULL, 'stderr': subprocess.DEVNULL}
        subprocess.run(['php', 'scripts/kasse-vorschau/init.php'], env=env, **still)
        env = dict(env, VORSCHAU_DATEN=f'{cls.tmp}/module', VORSCHAU_KASSE=f'{cls.tmp}/kasse', PHP_CLI_SERVER_WORKERS='3')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], env=env, **still)
        subprocess.run(['php', 'scripts/modul-vorschau/init-karte.php', f'{cls.tmp}/module', f'{cls.tmp}/kasse'], env=env, **still)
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

    def aufruf(self, *patient):
        return subprocess.run(['php', 'scripts/modul-vorschau/t2med-aufruf.php', f'{self.tmp}/module', *patient], cwd=ROOT, check=True, capture_output=True, text=True).stdout

    def rid(self, nummer):
        with contextlib.closing(sqlite3.connect(f'{self.tmp}/module/patienten/patienten.sqlite')) as db:
            z = db.execute('SELECT rid FROM patienten WHERE nummer = ?', (nummer,)).fetchall()
        return [r[0] for r in z]

    def seite(self, breite=1440):
        pg = self.browser.new_page(viewport={'width': breite, 'height': 900})
        self.addCleanup(pg.close)
        self.fehler, self.adressen = [], []
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.on('console', lambda m: self.fehler.append(m.text) if m.type == 'error' and 'Content Security' in m.text else None)
        pg.on('request', lambda r: self.adressen.append(r.url))
        return pg

    def bild(self, pg, name):
        if os.environ.get('PH_BILDER'):
            pg.screenshot(path=f"{os.environ['PH_BILDER']}/{name}.png", full_page=True)

    def fertig(self, *worte):
        self.assertEqual(self.fehler, [])
        self.assertFalse([a for a in self.adressen if any(w in a for w in worte)], 'Angaben zum Patienten in einer Adresse')

    def test_ein_klick(self):
        pg = self.seite()
        ziel = self.aufruf('0004711', 'Max', 'Mustermann', '1970-04-01')
        self.assertRegex(ziel, r'^/patient-oeffnen#launch=[0-9a-f]{64}&m=telefon$')
        pg.goto(self.url + ziel)
        pg.wait_for_url(f"**/verwaltung/patienten?id={self.rid('4711')[0]}&ansicht=uebersicht")
        pg.locator('.pu-offen .pu-liste li').first.wait_for()
        pg.locator('.pu-karte, #pu-karte').get_by_text('Mustermann').first.wait_for()
        # gilt im Tab weiter, mit dem Zugang zu T2med (Quelle Telefon)
        p = pg.evaluate("JSON.parse(sessionStorage.getItem('ph-patient'))")
        self.assertEqual((p['modul'], p['geburtsdatum'][:4]), ('telefon', '1970'))
        self.assertTrue(p.get('ref'))
        # Rückweg in den Verlauf: der verbrauchte Aufruf wird nicht noch einmal ausgelöst
        pg.goto(self.url + '/telefon/')
        pg.go_back()
        self.assertIn('ansicht=uebersicht', pg.url)
        # Doppelklick in T2med bzw. dieselbe Adresse noch einmal: klare Meldung
        pg.goto(self.url + ziel)
        pg.locator('#tf-laden.fehler').wait_for()
        self.assertIn('T2med', pg.locator('#tf-laden').inner_text())
        self.assertTrue(pg.get_by_role('link', name='Zur Startseite').is_visible())
        self.fertig('ustermann', '4711', '1970')

    def test_ohne_code_und_nach_der_anmeldung(self):
        pg = self.seite(390)
        pg.goto(self.url + '/telefon/patient')
        pg.locator('#tf-laden.fehler').wait_for()
        self.assertIn('Kein Aufruf', pg.locator('#tf-laden').inner_text())
        # Die Anmeldeseite hat den Code im Tab gemerkt und danach an dieselbe Adresse weitergeleitet
        ziel = self.aufruf('4711', 'Max', 'Mustermann', '1970-04-01')
        pg.evaluate("h => sessionStorage.setItem('praxisherz-launch', h)", ziel.split('/patient-oeffnen')[1])
        pg.goto(self.url + '/patient-oeffnen')
        pg.wait_for_url('**ansicht=uebersicht')
        self.assertIsNone(pg.evaluate("sessionStorage.getItem('praxisherz-launch')"))
        self.fertig('ustermann', '4711', '1970')

    def test_widerspruch(self):
        pg = self.seite()
        pg.goto(self.url + self.aufruf('4711', 'Max', 'Mustermann', '1971-04-01'))
        pg.get_by_text('Zur Sicherheit wird nichts geöffnet').wait_for()
        self.assertIn('/telefon/patient?k=', pg.url)
        self.assertEqual(pg.get_by_role('link', name='Eintrag im Verzeichnis ansehen').get_attribute('href'), f"/verwaltung/patienten?id={self.rid('4711')[0]}")
        self.bild(pg, 't2med-widerspruch')
        self.fertig('ustermann', '4711', '1971')

    def test_neuer_patient(self):
        for breite, nummer, name in ((1440, '880001', 'Neuling'), (390, '880002', 'Neuhaus')):
            pg = self.seite(breite)
            pg.goto(self.url + self.aufruf(nummer, 'Nina', name, '1990-05-06'))
            knopf = pg.get_by_role('button', name='Anlegen und Übersicht öffnen')
            knopf.wait_for()
            self.assertIn(name, pg.locator('main').inner_text())
            self.assertEqual(self.rid(nummer), [])
            self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0)
            self.bild(pg, f't2med-neu-{breite}')
            knopf.dblclick()
            pg.wait_for_url('**ansicht=uebersicht')
            self.assertEqual(len(self.rid(nummer)), 1)
            self.assertIn(f'id={self.rid(nummer)[0]}&', pg.url)
            pg.locator('.pu-karte, #pu-karte').get_by_text(name).first.wait_for()
            self.fertig(name, nummer, '1990')


if __name__ == '__main__':
    unittest.main()
