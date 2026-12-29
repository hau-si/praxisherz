"""Patientenleiste: in jedem Modul an derselben Stelle und gleich breit, mit und ohne Patient; höchstens 64 px hoch, solange nichts offen ist; am Handy schiebt nichts
waagrecht und die Leiste bleibt bei zwei knappen Zeilen, das Offene steht in einer Zeile und nichts rutscht nach, wenn die Antwort spät kommt.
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
import zoneinfo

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
    for (const e of k[0].querySelectorAll('button, a, strong, .pk-info, .pk-notiz, .pk-tabs, .pk-reihe li')) {
        const b = e.getBoundingClientRect();
        if (e.closest('.schmal .pk-raster')) continue;       // am Handy lassen sich die Icons wischen (test_handy_icons_wischen_und_offenes)
        if (b.width > 1 && (b.right > innen.right + 1 || b.left < innen.left - 1)) raus.push((e.title || e.textContent).trim());
    }
    const kacheln = [...k[0].querySelectorAll('.pk-raster .pk-k')].filter((e) => e.offsetWidth);
    return {karten: 1, karte: r(k[0]), kopf: r(kopf), raus, kacheln: kacheln.map((e) => r(e).slice(2)),
        offen: (k[0].querySelector('.pk-mehr > .pk-reihe') || {}).offsetHeight || 0,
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
        heute = datetime.datetime.now(zoneinfo.ZoneInfo('Europe/Berlin')).date().strftime('%Y%m%d')
        s = {'Kasse': '/kasse/', 'SMS': '/telefon/sms', 'Signatur': '/signatur/', 'Fragebogen': '/fragebogen/', 'Scores': '/fragebogen/scores'}
        if patient:
            s |= {'Anliegen': f'/telefon/?id={heute}_081200_000001', 'Posteingang': '/dokumente/?id=1', 'Ausgang': '/dokumente/ausgang?bereich=gesendet&id=6',
                  'Zu vidieren': '/dokumente/vidieren', 'Sono': '/sono/?id=3', 'Doku': '/doku/?s=00000000000000000000000000004711',
                  'Verzeichnis': f'/verwaltung/patienten?art=patient&id={self.rid}',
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

    def icons(self, m, wo):
        self.assertEqual(len({tuple(x) for x in m['kacheln']}), 1, f'{wo}: Icons gleich groß')

    def test_gleiche_stelle_am_pc(self):
        """1440, 1280 und 1024 Punkt: gleiches x und y, gleiche Breite; der Kopf ist so breit wie der Seitenkopf und steht 14 px darunter.
        In Dokumente zählen nur x und y (die Seiten dort dürfen breiter sein)."""
        for breite in (1440, 1280, 1024):
            lagen, hoch = {}, {}
            for patient in (False, True):
                for pg, name, wo, m in self.messungen(breite, patient):
                    if name == 'Kasse' and patient and breite != 1280:
                        self.assertGreater(pg.locator('.pk-tab span').first.bounding_box()['width'], 40, f'{wo}: Umschalter mit Wort')
                    self.assertEqual(m['karten'], 1, f'{wo}: genau eine Karte im Kopf')
                    lagen.setdefault(tuple(m['karte'][:2]) if name in ('Posteingang', 'Ausgang', 'Zu vidieren') else tuple(m['karte'][:3]), []).append(wo)
                    self.assertAlmostEqual(m['karte'][2], m['kopf'][2], delta=1, msg=wo)
                    self.assertAlmostEqual(m['karte'][1] - m['kopf'][1] - m['kopf'][3], 14, delta=1, msg=wo)
                    self.assertEqual((m['raus'], m['zuviel'] > 0), ([], False), wo)
                    self.assertLessEqual(m['karte'][3] - m['offen'], 64 if breite >= 1280 or not patient else 110, f'{wo}: eine schmale Zeile')
                    self.assertLess(m['offen'], 48, f'{wo}: Offenes in einer Zeile')
                    # In jedem Modul auf den Punkt gleich hoch; die Kasse zeigt ohne Tab-Patient ihre erste Rechnung
                    hoch.setdefault((patient, m['offen'] > 0), set()).add(m['karte'][3])
                    if patient:
                        self.icons(m, wo)
            self.assertEqual({k: len(v) for k, v in hoch.items() if len(v) > 1}, {}, f'{breite}: {hoch}')
            self.assertEqual(hoch[(False, False)], {58}, f'{breite}: leere Leiste eine Zeile')
            self.assertEqual(len({x[:2] for x in lagen}), 1, lagen)
            self.assertEqual(len({x[2] for x in lagen if len(x) > 2}), 1, lagen)

    def test_handy_ohne_schieben(self):
        """390 Punkt: nichts lässt sich waagrecht schieben, auch nicht mit offener Frage und sehr langem Namen."""
        x = set()
        for pg, _, wo, m in self.messungen(390, True):
            self.assertEqual(m['karten'], 1, wo)
            x.add(tuple(m['karte'][:3]))
            self.icons(m, wo)
            frage = pg.locator('.pk-platz .patient-karte:visible [data-pk-kachel="frage-sms"]')
            if frage.count():
                frage.click()
                pg.locator('.pk-platz .patient-karte:visible [data-pk-frage="sms"]').wait_for()
            pg.evaluate("(n) => { [...document.querySelectorAll('.pk-platz .patient-karte')].find((k) => k.offsetWidth).querySelector('.pk-text strong').textContent = n; }", LANG)
            m = pg.evaluate(MESSEN)
            self.assertEqual((m['raus'], m['zuviel'] > 0), ([], False), f'{wo}, Frage offen, langer Name')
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
        """390 und 360 Punkt, Patient mit Notiz und viel Offenem: zwei knappe Zeilen, dazu eine mit dem Offenen; Icons mit ihrem Rand 44 Punkt zum Tippen, Schrift ab 12,
        „Entfernen“ oben rechts."""
        for breite in (390, 360):
            for pg, _, wo, _ in self.messungen(breite, True):
                k = pg.locator(self.KOPF)
                m = k.evaluate("""(k) => { const kopf = k.getBoundingClientRect(),
                    weg = [...k.querySelectorAll('.pk-weg')].find((e) => e.offsetWidth), w = weg && weg.getBoundingClientRect(),
                    r = k.querySelector('.pk-mehr > .pk-reihe'), x = k.querySelector('.pk-raster .pk-k'), y = k.querySelector('.pk-knoepfe .pk-wort');
                    return {hoehe: kopf.height, icon: x.offsetHeight - 2 * parseFloat(getComputedStyle(x, '::after').top), wort: y ? y.closest('.pk-knoepfe').offsetHeight : 0,
                        schrift: Math.min(...[...k.querySelectorAll('.pk-text *, .pk-reihe *')].map((e) => parseFloat(getComputedStyle(e).fontSize))),
                        weg: w && [Math.round(kopf.right - w.right), Math.round(w.top - kopf.top), w.height], reihe: r ? r.offsetHeight : 0}; }""")
                self.assertLessEqual(m['hoehe'] - m['reihe'] - m['wort'], 142 if breite == 360 else 106, wo)       # bei 360 dürfen Name und Angaben neben zwei Knöpfen umbrechen
                self.assertLess(m['reihe'], 50, wo)
                self.assertGreaterEqual(m['icon'], 44, wo)
                self.assertGreaterEqual(m['schrift'], 12, wo)
                if m['weg']:
                    self.assertLessEqual(m['weg'][0], 6, wo)
                    self.assertLess(m['weg'][1], 40, wo)
                    self.assertGreaterEqual(m['weg'][2], 44, wo)

    def test_platz_vor_den_skripten(self):
        """Bevor core.js und die Skripte der Module laufen, ist der Platz der Leiste schon so hoch wie am Ende, mit und ohne Offenes, mit und ohne Patient."""
        unten = """() => { const e = [...document.querySelectorAll('.pk-platz')].find((x) => x.offsetHeight);
            return e ? Math.round(e.getBoundingClientRect().bottom + scrollY) : 0; }"""
        for breite in (1440, 1024, 390):
            c = self.browser.new_context(viewport={'width': breite, 'height': 900}, is_mobile=breite < 700, has_touch=breite < 700)
            self.addCleanup(c.close)
            pg = c.new_page()
            for patient in (True, False):
                for name, pfad in self.seiten(patient).items():
                    if name == 'Kasse' and breite < 700 or not patient and name in ('Kasse', 'Tag', 'Anliegen', 'Posteingang', 'Ausgang', 'Verzeichnis'):
                        continue        # am Handy zuerst nur die Liste; ohne Patient steht dort keine Leiste oder eine mit eigenem Inhalt
                    pg.goto(self.url + '/fragebogen/', wait_until='domcontentloaded')
                    pg.evaluate(f'Praxisherz.patient.waehlen({MAX})' if patient else 'sessionStorage.clear()')
                    pg.goto(self.url + pfad, wait_until='networkidle')       # einmal gesehen: Der Browser weiß, ob es Offenes gibt
                    pg.wait_for_timeout(300)
                    halt = []
                    pg.route('**/assets/core.js*', lambda r, _, halt=halt: halt.append(r))
                    pg.goto(self.url + pfad, wait_until='commit')
                    pg.locator('.pk-platz').first.wait_for(state='attached')
                    pg.wait_for_timeout(250)
                    self.assertEqual(len(halt), 1, name)
                    vorher = pg.evaluate(unten)
                    halt[0].continue_()
                    pg.unroute('**/assets/core.js*')
                    pg.wait_for_load_state('networkidle')
                    pg.wait_for_timeout(400)
                    nachher = pg.evaluate(unten)
                    if nachher:             # am Handy steht in manchen Modulen zuerst nur die Liste da
                        self.assertAlmostEqual(nachher, vorher, delta=2, msg=f'{name} {breite} {"mit" if patient else "ohne"} Patient')

    def test_kasse_gibt_den_platz_frei(self):
        """War die Leiste der Kasse zuletzt höher, bleibt die Lücke nur, bis die Leiste steht, und nicht zwei Sekunden."""
        c = self.browser.new_context(viewport={'width': 1440, 'height': 900})
        self.addCleanup(c.close)
        pg = c.new_page()
        pg.goto(self.url + '/fragebogen/', wait_until='domcontentloaded')
        pg.evaluate(f"Praxisherz.patient.waehlen({MAX}); sessionStorage.setItem('ks-kopf-hoehe', '200')")
        pg.goto(self.url + self.seiten(True)['Kasse'], wait_until='commit')
        pg.locator('#pk-platz ul.pk-reihe').first.wait_for(state='attached')
        self.assertEqual(pg.evaluate("document.getElementById('pk-platz').style.minHeight"), '')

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

    def test_handy_icons_wischen_und_offenes(self):
        """Offenes: Rotes zuerst und ganz zu sehen, der Rest hinter „+N“ in der Farbe des Dringendsten, ein Tippen zeigt alles. Icons: wischen oder Pfeil; Tastatur und
        Vorleseprogramm erreichen jedes ohne ihn. Die Notiz klappt ganz auf."""
        pg = self.handy()
        pg.goto(self.url + '/telefon/sms', wait_until='networkidle')
        k = pg.locator(self.KOPF)
        zeile, plus, marken = k.locator('.pk-reihe'), k.locator('.pk-plus button'), k.locator('.pk-reihe > li:not(.pk-plus)')
        k.locator('.pk-offen').first.wait_for()
        sichtbar = k.locator('.pk-reihe > li:visible')
        self.assertEqual(len({round(x.bounding_box()['y']) for x in sichtbar.all()}), 1)
        self.assertEqual(marken.first.locator('.err').count(), 1)
        rand = zeile.bounding_box()
        for x in sichtbar.all():
            b = x.bounding_box()
            self.assertLessEqual(b['x'] + b['width'], rand['x'] + rand['width'] + 1, x.inner_text())
        versteckt = marken.count() - k.locator('.pk-reihe > li:not(.pk-plus):visible').count()
        self.assertGreater(versteckt, 0)
        self.assertEqual((plus.inner_text(), plus.get_attribute('aria-expanded'), plus.get_attribute('aria-label')), (f'+{versteckt}', 'false', f'{versteckt} weitere zeigen'))
        plus.tap()
        self.assertEqual((k.locator('.pk-reihe > li:not(.pk-plus):visible').count(), plus.inner_text()), (marken.count(), 'Weniger'))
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
        # Icons: ein Pfeil rechts, solange dort noch welche stehen
        raster, pfeil = k.locator('.pk-raster').bounding_box(), k.locator('.pk-weiter')
        self.assertTrue(pfeil.is_visible())
        self.assertEqual((pfeil.get_attribute('aria-hidden'), pfeil.get_attribute('tabindex')), ('true', '-1'))
        b = pfeil.bounding_box()             # nicht pfeil.tap(): Playwright rollt vorher selbst
        pg.touchscreen.tap(b['x'] + b['width'] - 12, b['y'] + b['height'] / 2)
        pg.wait_for_timeout(400)
        self.assertGreater(k.locator('.pk-raster').evaluate('(e) => e.scrollLeft'), 0)
        for _ in range(4):
            pfeil.evaluate('(e) => e.click()')
            pg.wait_for_timeout(200)
        self.assertFalse(pfeil.is_visible(), 'am Ende kein Pfeil mehr')
        k.locator('.pk-raster').evaluate('(e) => { e.scrollLeft = 0; }')
        icons = k.locator('.pk-raster .pk-k')
        for x in icons.all():
            x.focus()
            pg.wait_for_timeout(60)
            b = x.bounding_box()
            self.assertTrue(b['x'] >= raster['x'] - 1 and b['x'] + b['width'] <= raster['x'] + raster['width'] + 1, x.get_attribute('title'))

    def test_am_pc(self):
        """1024 Punkt: keine Handyform, alle Icons zu sehen, kein Pfeil; die Notiz führt zur Übersicht."""
        for pg, name, wo, _ in self.messungen(1024, True):
            k = pg.locator(self.KOPF)
            self.assertNotIn('handy', k.get_attribute('class'), wo)
            self.assertEqual((k.locator('button.pk-notiz').count(), k.locator('.pk-weiter:visible').count()), (0, 0), wo)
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
