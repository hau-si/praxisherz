"""Patientenkarte im echten Browser (Chromium über Playwright) gegen die Vorschau mit erfundenen Daten: Offenes aus den anderen Modulen ohne Klick,
eigener Vorgang nicht doppelt, Links an genau die Stelle, SMS und Einwilligungen in der Karte; der Patient nie in einer Adresse.
Aufruf: python3 -B -m unittest -v tests/browser/test_patientenkarte.py"""
import datetime
import os
import pathlib
import shutil
import socket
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
TEXTE = {'dokumente': 'Krankenhausbrief', 'kasse': 'offene Rechnung', 'telefon': 'Rezept oder', 'fragebogen': 'Fragebogen ausgefüllt',
         'signatur': 'Unterschrift offen', 'sono': 'Befund fehlt'}


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Patientenkarte(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-karte-')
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

    def neu(self, breite=1440):
        pg = self.browser.new_page(viewport={'width': breite, 'height': 1000})
        self.addCleanup(pg.close)
        self.fehler, self.adressen, self.gesendet = [], [], []
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.on('request', lambda r: self.adressen.append(r.url))
        pg.on('request', lambda r: self.gesendet.append((r.url.replace(self.url, ''), r.post_data or '')) if r.method == 'POST' else None)
        return pg

    def oeffnen(self, pfad, breite=1440):
        pg = self.neu(breite)
        pg.goto(self.url + pfad, wait_until='networkidle')
        if pfad == '/kasse/' and breite < 700:       # am Handy zuerst die Liste, die Karte nach dem Antippen
            pg.locator('.vg-zeile-kopf').first.click()
        pg.locator('.pk-offen a').first.wait_for()
        return pg

    @staticmethod
    def antworten(koerper):
        return lambda route: route.fulfill(status=200, content_type='application/json', body=koerper)

    def fertig(self):
        self.assertEqual(self.fehler, [])
        # /patienten/wahl ist die Suche im Verzeichnis (eigene Route der Basis), nicht die Karte
        self.assertFalse([a for a in self.adressen if '/patienten/wahl' not in a and ( 'ustermann' in a or '4711' in a or '1970' in a)], 'Angaben zum Patienten in einer Adresse')

    def test_offenes_in_jedem_modul(self):
        heute = datetime.date.today().strftime('%Y%m%d')
        for modul, pfad in (('sono', '/sono/?id=3'), ('dokumente', '/dokumente/?id=1'), ('telefon', f'/telefon/?id={heute}_081200_000001'), ('kasse', '/kasse/')):
            for breite in (1440, 390):
                pg = self.oeffnen(pfad, breite)
                pg.wait_for_timeout(300)
                zeilen = ' | '.join(pg.locator('.pk-offen a').all_inner_texts())
                for anderes, text in TEXTE.items():
                    if anderes != modul:
                        self.assertIn(text, zeilen, f'{modul}: {anderes}')
                if modul != 'kasse':          # die Kasse nennt die zweite, nicht geöffnete Rechnung weiter
                    self.assertNotIn(TEXTE[modul], zeilen, f'{modul}: eigener Vorgang doppelt')
                self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0)
                self.assertEqual(pg.locator('.pk-plus', has_text='SMS').count(), 0 if modul == 'telefon' else 1, modul)
                self.fertig()
                pg.close()

    def test_links_fuehren_an_die_stelle(self):
        for text, ziel in ((TEXTE['kasse'], '.vg-zeile.aktiv'), (TEXTE['telefon'], '.vg-zeile.aktiv'), (TEXTE['fragebogen'], '.vg-zeile.aktiv'),
                            (TEXTE['signatur'], '.us-vz:target')):
            pg = self.oeffnen('/sono/?id=3')
            pg.locator('.pk-offen a', has_text=text).click()
            pg.locator(ziel, has_text='ustermann').first.wait_for()
            self.fertig()
            pg.close()

    def test_anrufen_vermerkt_am_dokument(self):
        pg = self.neu()
        antwort = {'marke': '{"csrf": "x", "telefon": "201"}', 'waehlen': '{"ok": true, "meldung": "Ihr Telefon wählt."}'}
        for name, koerper in antwort.items():
            pg.route(f'**/telefon/anrufe/{name}', self.antworten(koerper))
        pg.goto(self.url + '/dokumente/?id=1', wait_until='networkidle')
        with pg.expect_navigation():
            pg.locator('.pk-plus', has_text='Anrufen').click()
        self.assertIn('0301234580', next(k for a, k in self.gesendet if a == '/telefon/anrufe/waehlen'))
        self.assertIn('telefonat', next(k for a, k in self.gesendet if a == '/dokumente/aktion'))
        self.assertEqual(self.fehler, [])

    def test_sms_und_einwilligung(self):
        pg = self.oeffnen('/sono/?id=3')
        karte = pg.locator('.patient-karte').first
        karte.locator('.pk-plus', has_text='SMS').click()
        karte.get_by_text('Rezept versandt').click()
        self.assertIn('Guten Tag Max Mustermann', karte.locator('textarea').input_value())
        karte.get_by_text('Zeichen · 1 SMS').wait_for()
        karte.get_by_role('button', name='Senden').click()
        karte.get_by_text('SMS wird verschickt').wait_for()
        self.assertEqual(karte.locator('textarea').input_value(), '')
        # Einwilligungen: aufklappen, widerrufen (Rückfrage), „Ja“ steht danach nirgends mehr ohne Quelle
        karte.locator('.pk-einw').click()
        self.assertIn('Fragebogen', karte.locator('.pk-zeile').first.inner_text())
        karte.get_by_role('button', name='Widerrufen').first.click()
        pg.locator('.loeschen-frage button').first.click()
        karte.get_by_text('Widerruf vermerkt').wait_for()
        self.assertIn('Nein', karte.locator('.pk-zeile').first.inner_text())
        self.assertIn('E-Mail abgelehnt', karte.locator('.pk-einw').inner_text())
        self.fertig()


if __name__ == '__main__':
    unittest.main()
