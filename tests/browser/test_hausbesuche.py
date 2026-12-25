"""Hausbesuche im echten Browser mit erfundenen Daten: am PC und am Handy abhaken, zurücknehmen, sortieren, Karte nur mit Adresse und nur nach dem Tipp;
Knopf „Hausbesuch“ an der Patientenkarte in Telefon, Dokumente und Übersicht. Aufruf: python3 -B -m unittest -v tests/browser/test_hausbesuche.py"""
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
    from playwright.sync_api import sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)
SEITE = '/verwaltung/hausbesuche'
LEISE = {'cwd': ROOT, 'stdout': subprocess.DEVNULL, 'stderr': subprocess.DEVNULL}


def starten(router, env):
    with socket.socket() as s:
        s.bind(('127.0.0.1', 0))
        port = s.getsockname()[1]
    server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', router], env=env, start_new_session=True, **LEISE)
    for _ in range(100):
        try:
            socket.create_connection(('127.0.0.1', port), timeout=0.2).close()
            break
        except OSError:
            time.sleep(0.1)
    return server, f'http://127.0.0.1:{port}'


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Hausbesuche(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-besuche-')
        cls.server = []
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
        for s in cls.server:
            os.killpg(s.pid, 15)   # eigene Gruppe: Server und seine Arbeiter
            s.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    def basis(self):
        """Eigene Daten je Prüfung, damit keine von der anderen abhängt."""
        ordner = tempfile.mkdtemp(dir=self.tmp)
        env = dict(os.environ, HB_DATEN=ordner, PHP_CLI_SERVER_WORKERS='3')
        self.rid = json.loads(subprocess.run(['php', 'tests/browser/hausbesuche-vorschau.php', 'init'], cwd=ROOT, env=env, check=True, capture_output=True, text=True).stdout)
        server, self.url = starten('tests/browser/hausbesuche-vorschau.php', env)
        self.server.append(server)
        self.db = f'{ordner}/hausbesuche.sqlite'

    def seite(self, pfad, breite=1440, agent=None):
        handy = breite < 760
        kontext = self.browser.new_context(viewport={'width': breite, 'height': 900}, locale='de-DE', has_touch=handy, is_mobile=handy, **({'user_agent': agent} if agent else {}))
        self.addCleanup(kontext.close)
        pg = kontext.new_page()
        pg.on('pageerror', lambda e: self.fail(str(e)))
        pg.goto(self.url + pfad, wait_until='networkidle')
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0, f'{pfad} bei {breite} px zu breit')
        return pg

    def wert(self, sql):
        with contextlib.closing(sqlite3.connect(self.db)) as db:
            return db.execute(sql).fetchone()

    def test_handy_abhaken_und_aufgabe_danach(self):
        self.basis()
        pg = self.seite(SEITE, 390)
        self.assertTrue(pg.locator('.hb-rechts').is_hidden())                    # zuerst nur die Liste
        plus = pg.locator('a[title="Hausbesuch vormerken"]:visible')             # ohne Wischen erreichbar
        self.assertEqual(plus.count(), 1)
        self.assertLessEqual(plus.bounding_box()['x'] + plus.bounding_box()['width'], 390)
        zeile = pg.locator('.vg-zeile', has_text='Mustermann, Max')
        self.assertEqual(zeile.get_by_role('link', name='Anrufen').get_attribute('href'), 'tel:0301234580')
        self.assertGreaterEqual(zeile.get_by_role('button', name='Erledigt').bounding_box()['height'], 44)
        zeile.get_by_role('button', name='Erledigt').click()
        leiste = pg.locator('.hb-rueck')
        leiste.get_by_text('Besuch erledigt.').wait_for()
        leiste.get_by_role('button', name='Rückgängig').click()                  # verklickt
        pg.goto(self.url + SEITE, wait_until='networkidle')
        pg.locator('.vg-zeile', has_text='Mustermann, Max').get_by_role('button', name='Erledigt').click()
        dann = pg.locator('.hb-dann')
        dann.get_by_role('button', name='Labor').click()
        dann.get_by_role('button', name='Speichern').click()
        pg.locator('#danach', has_text='Labor').wait_for()
        self.assertEqual(self.wert("SELECT COUNT(*) FROM besuche WHERE stand = 'erledigt' AND danach_stand = 'offen'")[0], 1)
        pg.locator('#danach li', has_text='Labor').get_by_role('button').first.click()
        pg.locator('#danach li', has_text='Labor').wait_for(state='detached')
        self.assertEqual(self.wert("SELECT COUNT(*) FROM besuche WHERE danach_stand = 'offen'")[0], 0)

    def test_karte_nur_adresse_nach_dem_tipp(self):
        self.basis()
        pg = self.seite(SEITE, 390, 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15')
        pg.evaluate("() => { window.__auf = []; window.open = function (u, z, w) { window.__auf.push([u, w]); return null; }; }")
        knopf = pg.locator('.vg-zeile', has_text='Mustermann, Max').get_by_role('button', name='Karte öffnen')
        knopf.click()
        hinweis = pg.locator('.hb-hinweis')
        self.assertIn('nie den Namen', hinweis.inner_text())
        self.assertEqual(pg.evaluate('window.__auf.length'), 0)                  # erst nach der Bestätigung
        hinweis.get_by_role('button', name='Karte öffnen').click()
        self.assertEqual(pg.evaluate('window.__auf'), [['https://maps.apple.com/?q=Hauptstr.%205a%2C%2012345%20Musterstadt', 'noopener,noreferrer']])
        knopf.click()                                                            # beim zweiten Mal gleich
        self.assertEqual(pg.evaluate('window.__auf.length'), 2)

    def test_pc_speichert_sortiert_und_nimmt_dazu(self):
        self.basis()
        pg = self.seite(SEITE)
        pg.locator('#hb-form textarea[name=grund]').fill('Sturz, Hüfte rechts')
        pg.locator('#hb-form label.vg-chip', has_text='EKG-Gerät').click()
        pg.locator('[data-hb-stand]', has_text='Gespeichert').wait_for()
        pg.wait_for_timeout(1500)
        self.assertEqual(self.wert("SELECT grund, mitnehmen FROM besuche WHERE dringend > 0"), ('Sturz, Hüfte rechts', '["EKG-Gerät","Verbandmaterial"]'))
        # zurückgeändert: gilt ebenso, obwohl es wieder dasteht wie beim Laden
        with pg.expect_response(lambda r: r.request.method == 'POST'):
            pg.locator('#hb-form label.vg-chip', has_text='EKG-Gerät').click()
        self.assertEqual(self.wert("SELECT mitnehmen FROM besuche WHERE dringend > 0")[0], '["Verbandmaterial"]')
        orte = pg.locator('[data-hb-orte=heute] > .hb-ort .hb-ortname strong')
        self.assertEqual(orte.all_inner_texts()[1:], ['2. Beispielhausen', '3. Musterstadt'])
        with pg.expect_response(lambda r: r.request.method == 'POST'):
            pg.locator('[data-hb-orte=heute] > .hb-ort').nth(2).locator('.vg-zeile-kopf').press('Alt+ArrowUp')
        pg.reload(wait_until='networkidle')
        self.assertEqual(orte.all_inner_texts()[1:], ['2. Musterstadt', '3. Beispielhausen'])
        pg.locator('.hb-auch', has_text='Probe, Kai').get_by_role('button', name='dazunehmen').click()
        pg.locator('.vg-zeile', has_text='Probe, Kai').wait_for()

    def test_patientenkarte_in_den_modulen(self):
        env = dict(os.environ, VORSCHAU_DATEN=f'{self.tmp}/module', OMP_THREAD_LIMIT='1', PHP_CLI_SERVER_WORKERS='3')
        for skript in (['init.php'], ['init-recall.php', f'{self.tmp}/module']):
            subprocess.run(['php', 'scripts/modul-vorschau/' + skript[0], *skript[1:]], env=env, check=True, **LEISE)
        pathlib.Path(self.tmp, 'module/hausbesuche').mkdir(0o700)
        server, self.url = starten('scripts/modul-vorschau/router.php', env)
        self.server.append(server)
        self.db = f'{self.tmp}/module/hausbesuche/hausbesuche.sqlite'
        with contextlib.closing(sqlite3.connect(f'{self.tmp}/module/patienten/patienten.sqlite')) as db:
            rid = db.execute("SELECT rid FROM patienten WHERE nummer = '4711'").fetchone()[0]
        for breite in (390, 1440):
            pg = self.seite('/dokumente/?id=1', breite)                          # Max Mustermann
            teil = pg.locator('.pk-besuch').first
            kachel = pg.locator('[data-pk-kachel="hausbesuch"]')
            kachel.click()
            teil.wait_for(state='attached')
            if not teil.is_visible():                # am Handy hinter „+N“; Icon und Meldung sagen es schon
                pg.locator('.pk-plus button').click()
            teil.get_by_role('link', name='Hausbesuch heute vorgemerkt').wait_for()
            self.assertEqual(self.wert('SELECT modul, kennung FROM quellen'), ('dokumente', '1'))
            self.assertTrue(self.wert('SELECT grund FROM besuche')[0])
            self.assertEqual(kachel.get_attribute('title'), 'Hausbesuch heute vorgemerkt')          # bleibt an ihrer Stelle und führt jetzt dorthin
            if breite == 390:
                pg.get_by_role('button', name='Rückgängig').first.click()
                pg.locator('button[data-pk-kachel="hausbesuch"]').wait_for()
                self.assertEqual(self.wert('SELECT COUNT(*) FROM besuche')[0], 0)
        pg = self.seite(f'/verwaltung/patienten?id={rid}&ansicht=uebersicht', 390)
        pg.locator('.pk-besuch').wait_for(state='attached')
        if not pg.locator('.pk-besuch').is_visible():
            pg.locator('.pk-plus button').click()
        pg.locator('.pk-besuch').get_by_role('link', name='Hausbesuch heute vorgemerkt').wait_for()
        # Anliegen im Telefon: Knopf bzw. Stand an der Karte des zugeordneten Patienten
        pg = self.seite('/telefon/')
        karte = pg.locator('[data-pk-besuch]')
        for zeile in pg.locator('.vg-zeile a.vg-zeile-kopf').all()[:12] if not karte.count() else []:
            pg.goto(self.url + zeile.get_attribute('href'), wait_until='networkidle')
            if karte.count():
                break
        self.assertTrue(json.loads(karte.first.get_attribute('data-pk-besuch'))['grund'])
        pg.locator('[data-pk-kachel="hausbesuch"]').first.wait_for()


if __name__ == '__main__':
    unittest.main()
