"""Patientenkopf („Entwurf B“): in jedem Modul an derselben Stelle und gleich breit, mit und ohne Patient; Kacheln gleich groß; am Handy schiebt nichts waagrecht.
Chromium über Playwright gegen die Vorschau mit erfundenen Daten. Aufruf: python3 -B -m unittest -v tests/browser/test_patientenkopf_lage.py"""
import contextlib
import datetime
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
MAX = "{quelle: 'telefonbuch', vorname: 'Max', nachname: 'Mustermann', geburtsdatum: '1970-04-01', nummer: '4711'}"
LANG = 'Mustermann-Beispielhausen, Maximilian Alexander'
# Der Kalender steht bereit, sobald er den Kopf in „pk-platz“ zeigt (Seite „Termin vergeben“): dann auf True
KALENDER = False

MESSEN = """() => { const r = (e) => { const b = e.getBoundingClientRect(); return [b.x, b.y + scrollY, b.width, b.height].map(Math.round); },
    k = [...document.querySelectorAll('.pk-platz .patient-karte')].filter((e) => e.offsetWidth), kopf = document.querySelector('.seitenkopf');
    if (k.length !== 1) return {karten: k.length};
    const innen = k[0].getBoundingClientRect(), raus = [];
    for (const e of k[0].querySelectorAll('button, a, strong, .pk-info, .pk-notiz, .pk-tabs, .pk-k-wort')) {
        const b = e.getBoundingClientRect();
        if (b.width > 1 && (b.right > innen.right + 1 || b.left < innen.left - 1)) raus.push((e.title || e.textContent).trim());
    }
    const kacheln = [...k[0].querySelectorAll('.pk-raster .pk-k')].filter((e) => e.offsetWidth);
    return {karten: 1, karte: r(k[0]), kopf: r(kopf), raus, kacheln: kacheln.map((e) => r(e).slice(2)),
        voll: kacheln.filter((e) => e.scrollWidth > e.clientWidth).map((e) => e.textContent),
        zuviel: document.documentElement.scrollWidth - document.documentElement.clientWidth}; }"""


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class PatientenkopfLage(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-lage-')
        cls.server = None
        env = dict(os.environ, VORSCHAU_DATEN=f'{cls.tmp}/kasse', VORSCHAU_VERSAND='1', OMP_THREAD_LIMIT='1')
        still = {'cwd': ROOT, 'check': True, 'stdout': subprocess.DEVNULL, 'stderr': subprocess.DEVNULL}
        subprocess.run(['php', 'scripts/kasse-vorschau/init.php'], env=env, **still)
        env = dict(env, VORSCHAU_DATEN=f'{cls.tmp}/module', VORSCHAU_KASSE=f'{cls.tmp}/kasse', PHP_CLI_SERVER_WORKERS='3')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], env=env, **still)
        subprocess.run(['php', 'scripts/modul-vorschau/init-karte.php', f'{cls.tmp}/module', f'{cls.tmp}/kasse'], env=env, **still)
        with contextlib.closing(sqlite3.connect(f'{cls.tmp}/module/patienten/patienten.sqlite')) as db:
            cls.rid = db.execute("SELECT rid FROM patienten WHERE nummer = '4711'").fetchone()[0]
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

    def seiten(self, patient):
        """Name → Adresse. Ohne Patient: eine Ansicht, in der nichts gewählt ist."""
        heute = datetime.date.today().strftime('%Y%m%d')
        s = {'Kasse': '/kasse/', 'SMS': '/telefon/sms', 'Signatur': '/signatur/', 'Fragebogen': '/fragebogen/', 'Scores': '/fragebogen/scores'}
        if patient:
            s |= {'Anliegen': f'/telefon/?id={heute}_081200_000001', 'Posteingang': '/dokumente/?id=1', 'Ausgang': '/dokumente/ausgang', 'Zu vidieren': '/dokumente/vidieren',
                  'Sono': '/sono/?id=3', 'Verzeichnis': f'/verwaltung/patienten?art=patient&id={self.rid}', 'Übersicht': f'/verwaltung/patienten?id={self.rid}&ansicht=uebersicht'}
        else:
            s |= {'Anliegen': '/telefon/?bereich=papierkorb', 'Posteingang': '/dokumente/?q=gibtesnicht', 'Ausgang': '/dokumente/ausgang?bereich=gesendet&q=gibtesnicht',
                  'Sono': '/sono/?neu=1', 'Verzeichnis': '/verwaltung/patienten?art=patient'}
        if KALENDER:
            s['Kalender'] = '/kalender/neu'
        return s

    def gehen(self, pg, name, pfad, patient, breite):
        pg.goto(self.url + pfad, wait_until='networkidle')
        if name == 'Kasse':
            if not patient:
                pg.locator('#free-entry').click()
            elif breite < 700:       # am Handy zuerst nur die Liste, der Kopf nach dem Antippen
                pg.locator('.vg-zeile-kopf').first.click()
        elif breite < 700 and not pg.locator('.pk-platz .patient-karte:visible').count() and pg.locator('a.vg-zeile:visible, .vg-zeile a:visible').count():
            pg.locator('a.vg-zeile:visible, .vg-zeile a:visible').first.click()
            pg.wait_for_load_state('networkidle')
        if patient and name != 'Ausgang':
            pg.locator('.pk-platz .pk-raster .pk-k:not(.leer)').first.wait_for()
        pg.wait_for_timeout(400)

    def messungen(self, breite, patient):
        pg = self.browser.new_page(viewport={'width': breite, 'height': 1000})
        self.addCleanup(pg.close)
        fehler = []
        pg.on('pageerror', lambda e: fehler.append(str(e)))
        pg.goto(self.url + '/fragebogen/', wait_until='domcontentloaded')
        for name, pfad in self.seiten(patient).items():
            pg.evaluate(f'Praxisherz.patient.waehlen({MAX})' if patient else 'sessionStorage.clear()')
            self.gehen(pg, name, pfad, patient, breite)
            wo = f'{name} {breite} {"mit" if patient else "ohne"} Patient'
            yield pg, name, wo, pg.evaluate(MESSEN)
            self.assertEqual(fehler, [], wo)

    def kacheln(self, m, wo):
        breiten, hoehen = {b for b, _ in m['kacheln']}, {h for _, h in m['kacheln']}
        self.assertLessEqual(max(breiten) - min(breiten), 1, f'{wo}: Kacheln gleich breit {sorted(breiten)}')
        self.assertEqual(len(hoehen), 1, f'{wo}: Kacheln gleich hoch {sorted(hoehen)}')
        self.assertEqual(m['voll'], [], f'{wo}: Wort läuft aus der Kachel')

    def test_gleiche_stelle_am_pc(self):
        """1440 und 1280 Punkt: gleiches x und y, gleiche Breite; der Kopf ist so breit wie der Seitenkopf und steht 14 px darunter.
        In Dokumente zählen nur x und y (die Seiten dort dürfen breiter sein)."""
        for breite in (1440, 1280):
            lagen = {}
            for patient in (False, True):
                for _, name, wo, m in self.messungen(breite, patient):
                    self.assertEqual(m['karten'], 1, f'{wo}: genau eine Karte im Kopf')
                    lagen.setdefault(tuple(m['karte'][:2]) if name in ('Posteingang', 'Ausgang', 'Zu vidieren') else tuple(m['karte'][:3]), []).append(wo)
                    self.assertAlmostEqual(m['karte'][2], m['kopf'][2], delta=1, msg=wo)
                    self.assertAlmostEqual(m['karte'][1] - m['kopf'][1] - m['kopf'][3], 14, delta=1, msg=wo)
                    self.assertEqual((m['raus'], m['zuviel'] > 0), ([], False), wo)
                    if patient and name != 'Ausgang':
                        self.kacheln(m, wo)
            self.assertEqual(len({x[:2] for x in lagen}), 1, lagen)
            self.assertEqual(len({x[2] for x in lagen if len(x) > 2}), 1, lagen)

    def test_handy_ohne_schieben(self):
        """390 Punkt: nichts lässt sich waagrecht schieben, auch nicht mit offenem Frageband und sehr langem Namen; je Reihe fünf gleich große Kacheln."""
        x = set()
        for pg, name, wo, m in self.messungen(390, True):
            self.assertEqual(m['karten'], 1, wo)
            x.add(tuple(m['karte'][:3]))
            if name != 'Ausgang':
                self.kacheln(m, wo)
            frage = pg.locator('.pk-platz .patient-karte:visible [data-pk-kachel="frage-sms"]')
            if frage.count():
                frage.click()
                pg.locator('.pk-platz .patient-karte:visible [data-pk-frage="sms"]').wait_for()
            pg.evaluate("(n) => { [...document.querySelectorAll('.pk-platz .patient-karte')].find((k) => k.offsetWidth).querySelector('.pk-text strong').textContent = n; }", LANG)
            m = pg.evaluate(MESSEN)
            self.assertEqual((m['raus'], m['zuviel'] > 0), ([], False), f'{wo}, Frageband offen, langer Name')
        self.assertEqual(len(x), 1, x)

    @unittest.skipUnless(KALENDER, 'Der Kalender zieht den Kopf noch nach (KALENDER auf True setzen)')
    def test_kalender(self):
        """„Termin vergeben“: Der Kopf steht wie in der Signatur, mit und ohne Patient."""
        for patient in (False, True):
            m = {name: m['karte'][:3] for _, name, _, m in self.messungen(1440, patient) if name in ('Signatur', 'Kalender')}
            self.assertEqual(m['Kalender'], m['Signatur'])


if __name__ == '__main__':
    unittest.main()
