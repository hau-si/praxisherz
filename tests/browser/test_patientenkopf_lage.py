"""Patientenkopf („Entwurf B“): in jedem Modul an derselben Stelle und gleich breit, mit und ohne Patient; Kacheln gleich groß; am Handy schiebt nichts waagrecht,
der geschlossene Kopf bleibt niedrig, das Offene steht in einer Zeile zum Wischen und nichts rutscht nach, wenn die Antwort spät kommt.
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
# Kalender: „Termin vergeben“ und die Tagesseite
KALENDER = True

MESSEN = """() => { const r = (e) => { const b = e.getBoundingClientRect(); return [b.x, b.y + scrollY, b.width, b.height].map(Math.round); },
    k = [...document.querySelectorAll('.pk-platz .patient-karte')].filter((e) => e.offsetWidth), kopf = document.querySelector('.seitenkopf');
    if (k.length !== 1) return {karten: k.length};
    const innen = k[0].getBoundingClientRect(), raus = [];
    for (const e of k[0].querySelectorAll('button, a, strong, .pk-info, .pk-notiz, .pk-tabs, .pk-k-wort')) {
        const b = e.getBoundingClientRect();
        if (e.closest('.handy .pk-reihe')) continue;         // am Handy eine Zeile zum Wischen (test_handy_offenes_in_einer_zeile)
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
            s |= {'Anliegen': f'/telefon/?id={heute}_081200_000001', 'Posteingang': '/dokumente/?id=1', 'Ausgang': '/dokumente/ausgang?bereich=gesendet&id=6',
                  'Zu vidieren': '/dokumente/vidieren', 'Sono': '/sono/?id=3', 'Verzeichnis': f'/verwaltung/patienten?art=patient&id={self.rid}',
                  'Übersicht': f'/verwaltung/patienten?id={self.rid}&ansicht=uebersicht'}
        else:
            s |= {'Anliegen': '/telefon/?bereich=papierkorb', 'Posteingang': '/dokumente/?q=gibtesnicht', 'Ausgang': '/dokumente/ausgang?bereich=gesendet&q=gibtesnicht',
                  'Sono': '/sono/?neu=1', 'Verzeichnis': '/verwaltung/patienten?art=patient'}
        if KALENDER:
            s |= {'Kalender': '/kalender/vergeben', 'Tag': '/kalender/'}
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
        if patient:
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
        """1440, 1280 und 1024 Punkt: gleiches x und y, gleiche Breite; der Kopf ist so breit wie der Seitenkopf und steht 14 px darunter.
        In Dokumente zählen nur x und y (die Seiten dort dürfen breiter sein)."""
        for breite in (1440, 1280, 1024):
            lagen = {}
            for patient in (False, True):
                for _, name, wo, m in self.messungen(breite, patient):
                    self.assertEqual(m['karten'], 1, f'{wo}: genau eine Karte im Kopf')
                    lagen.setdefault(tuple(m['karte'][:2]) if name in ('Posteingang', 'Ausgang', 'Zu vidieren') else tuple(m['karte'][:3]), []).append(wo)
                    self.assertAlmostEqual(m['karte'][2], m['kopf'][2], delta=1, msg=wo)
                    self.assertAlmostEqual(m['karte'][1] - m['kopf'][1] - m['kopf'][3], 14, delta=1, msg=wo)
                    self.assertEqual((m['raus'], m['zuviel'] > 0), ([], False), wo)
                    if patient:
                        self.kacheln(m, wo)
            self.assertEqual(len({x[:2] for x in lagen}), 1, lagen)
            self.assertEqual(len({x[2] for x in lagen if len(x) > 2}), 1, lagen)

    def test_handy_ohne_schieben(self):
        """390 Punkt: nichts lässt sich waagrecht schieben, auch nicht mit offenem Frageband und sehr langem Namen; je Reihe fünf gleich große Kacheln."""
        x = set()
        for pg, _, wo, m in self.messungen(390, True):
            self.assertEqual(m['karten'], 1, wo)
            x.add(tuple(m['karte'][:3]))
            self.kacheln(m, wo)
            frage = pg.locator('.pk-platz .patient-karte:visible [data-pk-kachel="frage-sms"]')
            if frage.count():
                frage.click()
                pg.locator('.pk-platz .patient-karte:visible [data-pk-frage="sms"]').wait_for()
            pg.evaluate("(n) => { [...document.querySelectorAll('.pk-platz .patient-karte')].find((k) => k.offsetWidth).querySelector('.pk-text strong').textContent = n; }", LANG)
            m = pg.evaluate(MESSEN)
            self.assertEqual((m['raus'], m['zuviel'] > 0), ([], False), f'{wo}, Frageband offen, langer Name')
        self.assertEqual(len(x), 1, x)

    KOPF = '.pk-platz .patient-karte:visible'

    def handy(self, breite=390):
        """Wie ein Handy: Berührung, keine Bildlaufleiste, Patient des Tabs schon gewählt."""
        c = self.browser.new_context(viewport={'width': breite, 'height': 844}, is_mobile=True, has_touch=True, reduced_motion='reduce')
        self.addCleanup(c.close)
        pg = c.new_page()
        pg.goto(self.url + '/fragebogen/', wait_until='domcontentloaded')
        pg.evaluate(f'Praxisherz.patient.waehlen({MAX})')
        return pg

    def test_handy_kopf_niedrig(self):
        """390 und 360 Punkt, Patient mit Notiz und viel Offenem: geschlossen höchstens 335 Punkt hoch, Kacheln ab 44 Punkt mit lesbarem Wort (ab 12),
        „Entfernen“ oben rechts."""
        for breite in (390, 360):
            for pg, name, wo, _ in self.messungen(breite, True):
                k = pg.locator(self.KOPF)
                m = k.evaluate("""(k) => { const kopf = k.getBoundingClientRect(),
                    weg = [...k.querySelectorAll('.pk-weg')].find((e) => e.offsetWidth), w = weg && weg.getBoundingClientRect(),
                    n = k.querySelector('.pk-notiz'), r = k.querySelector('.pk-mehr > .pk-reihe');
                    return {hoehe: kopf.height, kachel: Math.min(...[...k.querySelectorAll('.pk-k')].map((e) => e.offsetHeight)),
                        schrift: Math.min(...[...k.querySelectorAll('.pk-k-wort, .pk-text *, .pk-notiz span')].map((e) => parseFloat(getComputedStyle(e).fontSize))),
                        weg: w && [Math.round(kopf.right - w.right), Math.round(w.top - kopf.top), w.height], notiz: n && n.offsetHeight, reihe: r && r.offsetHeight}; }""")
                self.assertLessEqual(m['hoehe'], 335, wo)
                self.assertGreaterEqual(m['kachel'], 44, wo)
                self.assertGreaterEqual(m['schrift'], 12, wo)
                if m['weg']:
                    self.assertLessEqual(m['weg'][0], 6, wo)
                    self.assertLess(m['weg'][1], 40, wo)
                    self.assertGreaterEqual(m['weg'][2], 44, wo)
                self.assertEqual((m['notiz'], m['reihe']), (None, 0) if name in ('Verzeichnis', 'Übersicht') else (26, 51), wo)

    def test_handy_rutscht_nicht(self):
        """Kommt die Antwort spät, bleibt die Unterkante des Kopfs auf den Punkt, wo sie war – auch beim allerersten Mal und mit Notiz."""
        unten = "() => Math.round([...document.querySelectorAll('.pk-platz')].find((e) => e.offsetHeight).getBoundingClientRect().bottom + scrollY)"
        for breite in (390, 360):
            for name, pfad in self.seiten(True).items():
                pg = self.handy(breite)
                pg.evaluate('localStorage.clear()')
                warten, los = [], []

                def halten(r, _, warten=warten, los=los):       # erst weiterschicken, wenn vorher gemessen ist
                    if los:
                        r.continue_()
                    else:
                        warten.append(r)
                pg.route('**/patienten/karte', halten)
                pg.goto(self.url + pfad, wait_until='domcontentloaded')
                if name == 'Kasse':
                    pg.locator('.vg-zeile-kopf').first.click()
                elif not pg.locator(self.KOPF).count() and pg.locator('a.vg-zeile:visible, .vg-zeile a:visible').count():
                    pg.locator('a.vg-zeile:visible, .vg-zeile a:visible').first.click()
                    pg.wait_for_load_state('domcontentloaded')
                k = pg.locator(self.KOPF)
                k.locator('.pk-raster[aria-hidden]').wait_for()
                pg.wait_for_timeout(350)
                self.assertEqual(k.locator('.pk-raster[aria-hidden]').count(), 1, f'{name}: noch ohne Antwort')
                vorher = pg.evaluate(unten)
                los.append(True)
                for x in warten:
                    x.continue_()
                k.locator('.pk-raster .pk-k:not(.leer)').first.wait_for()
                pg.wait_for_timeout(300)
                self.assertAlmostEqual(pg.evaluate(unten), vorher, delta=1, msg=f'{name} {breite}')
                pg.context.close()

    def test_handy_offenes_in_einer_zeile(self):
        """Rotes zuerst und ganz zu sehen; ein Pfeil über der angeschnittenen Marke schiebt weiter; Tastatur und Vorleseprogramm erreichen jede Marke; die Notiz klappt ganz auf."""
        pg = self.handy()
        pg.goto(self.url + '/telefon/sms', wait_until='networkidle')
        k = pg.locator(self.KOPF)
        k.locator('.pk-offen li').first.wait_for()
        self.assertEqual(len({round(x.bounding_box()['y']) for x in k.locator('.pk-offen li').all()}), 1)
        zeile, rot, pfeil = k.locator('.pk-reihe').bounding_box(), k.locator('.pk-offen .err').first.bounding_box(), k.locator('.pk-weiter')
        self.assertGreaterEqual(rot['x'], zeile['x'])
        self.assertEqual(rot['x'], min(x.bounding_box()['x'] for x in k.locator('.pk-offen li').all()))
        self.assertLess(rot['x'] + rot['width'], zeile['x'] + zeile['width'] - 44)
        self.assertTrue(pfeil.is_visible())
        self.assertEqual((pfeil.get_attribute('aria-hidden'), pfeil.get_attribute('tabindex')), ('true', '-1'))
        for _ in range(6):
            if pfeil.is_visible():
                b = pfeil.bounding_box()
                pg.touchscreen.tap(b['x'] + b['width'] - 12, b['y'] + b['height'] / 2)
                pg.wait_for_timeout(150)
        self.assertFalse(pfeil.is_visible(), 'am Ende kein Pfeil mehr')
        letzte = max((x.bounding_box() for x in k.locator('.pk-offen li').all()), key=lambda b: b['x'])
        self.assertLessEqual(letzte['x'] + letzte['width'], zeile['x'] + zeile['width'])
        # Tastatur: jede Marke bekommt den Fokus und liegt dann ganz im Bild, vor dem Pfeil
        soll, da = k.locator('.pk-offen :is(a, button)').count(), []
        k.locator('.pk-raster .pk-k').last.focus()
        for _ in range(soll):
            pg.keyboard.press('Tab')
            pg.wait_for_timeout(80)
            da.append(pg.evaluate("""() => { const e = document.activeElement, r = e.closest('.pk-reihe'), b = e.getBoundingClientRect(), z = r && r.getBoundingClientRect();
                return r && b.left >= z.left && b.right <= z.right - (r.classList.contains('mehr-rechts') ? 30 : 0) && e.textContent; }"""))
        self.assertEqual((len(set(da)), all(da)), (soll, True), da)
        # Notiz: gekürzt in einer Zeile, der ganze Text mit Name und Datum beim Antippen; noch einmal schließt
        notiz = k.locator('button.pk-notiz')
        self.assertEqual(notiz.get_attribute('aria-expanded'), 'false')
        notiz.tap()
        k.locator('.pk-notizen').get_by_text('Hört schlecht, bitte laut sprechen.').wait_for()
        self.assertRegex(k.locator('.pk-notizen').inner_text(), r'Anna Beispiel, \d\d\.\d\d\.')
        self.assertIn('ansicht=uebersicht', k.locator('.pk-notizen a').get_attribute('href'))
        notiz.tap()
        k.locator('.pk-notizen').wait_for(state='hidden')
        # Eine Marke mit mehreren Vorgängen klappt auf wie am PC
        k.locator('.pk-offen button').first.tap()
        k.locator('.pk-liste:visible a').first.wait_for()

    def test_am_pc_wie_bisher(self):
        """Über 760 Punkt keine Handyform: Notiz als Link in der obersten Zeile, das Offene bricht um, kein Pfeil."""
        for pg, name, wo, _ in self.messungen(1024, True):
            k = pg.locator(self.KOPF)
            self.assertNotIn('handy', k.get_attribute('class'), wo)
            self.assertEqual((k.locator('button.pk-notiz').count(), k.locator('.pk-weiter').count()), (0, 0), wo)
            if name not in ('Verzeichnis', 'Übersicht'):
                self.assertIn('ansicht=uebersicht', k.locator('a.pk-notiz').get_attribute('href'), wo)

    @unittest.skipUnless(KALENDER, 'Der Kalender zieht den Kopf noch nach (KALENDER auf True setzen)')
    def test_kalender(self):
        """„Termin vergeben“: Der Kopf steht wie in der Signatur, mit und ohne Patient."""
        for patient in (False, True):
            m = {name: m['karte'][:3] for _, name, _, m in self.messungen(1440, patient) if name in ('Signatur', 'Kalender')}
            self.assertEqual(m['Kalender'], m['Signatur'])


if __name__ == '__main__':
    unittest.main()
