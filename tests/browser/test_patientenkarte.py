"""Patientenkarte im echten Browser (Chromium über Playwright) gegen die Vorschau mit erfundenen Daten: Offenes aus den anderen Modulen ohne Klick,
eigener Vorgang nicht doppelt, Links an genau die Stelle, SMS und Einwilligungen in der Karte; der Patient nie in einer Adresse.
Aufruf: python3 -B -m unittest -v tests/browser/test_patientenkarte.py"""
import contextlib
import datetime
import json
import os
import pathlib
import shutil
import socket
import sqlite3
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
TEXTE = {'dokumente': 'Brief ', 'kasse': 'Rechnung', 'telefon': 'Rezept', 'fragebogen': 'Fragebogen da', 'signatur': 'Unterschrift', 'sono': 'Sono-Befund fehlt'}
# Höhe der Leiste ohne die Zeile mit dem Offenen: am PC eine Zeile, schmal (unter 880 px) die Icons in einer zweiten
HOCH, HOCH_SCHMAL = 60, 106
KACHELN = ['anrufen', 'sms', 'aendern', 'uebersicht', 'erinnern', 'merkblatt', 'liste-neu', 'liste', 'hausbesuch', 'pruefen',
           'frage-email', 'frage-sms', 'frage-erinnerung', 'frage-abrechnung', 'frage-datenschutz', 'frage-rechnung']
MAX = "{quelle: 'telefonbuch', vorname: 'Max', nachname: 'Mustermann', geburtsdatum: '1970-04-01', nummer: '4711'}"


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

    @staticmethod
    def frage(karte, was):
        """Icon einer Abfrage antippen (wenn ihr Band noch zu ist) und das Frageband zurückgeben."""
        band = karte.locator(f'[data-pk-frage="{was}"]')
        if not band.is_visible():
            karte.locator(f'[data-pk-kachel="frage-{was}"]').click()
            band.wait_for()
        return band

    @staticmethod
    def marke(karte, was):
        return karte.locator(f'[data-pk-kachel="frage-{was}"]').get_attribute('aria-label')

    def privat(self, karte):
        """Als privat vermerken: „?“ oder Wort neben dem Namen, Auswahl, Rückfrage (ein einzelner Klick ändert nichts)."""
        karte.locator('.pk-vers').click()
        karte.locator('.pk-versicherung').get_by_role('button', name='Privat').click()
        karte.get_by_text('Auf „Privat“ ändern?').wait_for()
        self.assertNotIn('v-privat', karte.get_attribute('class'))
        karte.locator('.pk-versicherung .loeschen-frage button').first.click()
        karte.locator('.pk-vers', has_text='Privat').wait_for()
        self.assertIn('v-privat', karte.get_attribute('class'))         # die ganze Leiste ist blau

    def nicht_privat(self):
        """Für die anderen Tests zurück auf „noch nicht bekannt“."""
        with contextlib.closing(sqlite3.connect(f'{self.tmp}/module/patienten/patienten.sqlite', timeout=10)) as db, db:
            db.execute("UPDATE patienten SET versicherung = '' WHERE nummer = '4711'")

    @staticmethod
    def zu(pg):
        """Schließen; laufende Umleitungen vorher beenden, sonst stört ihr Fehler den nächsten Test."""
        if not pg.is_closed():
            pg.unroute_all(behavior='ignoreErrors')
            pg.close()

    def neu(self, breite=1440):
        pg = self.browser.new_page(viewport={'width': breite, 'height': 1000})
        self.addCleanup(self.zu, pg)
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
        pg.locator('.pk-offen').first.wait_for(state='attached')
        return pg

    @staticmethod
    def antworten(koerper):
        return lambda route: route.fulfill(status=200, content_type='application/json', body=koerper)

    def fertig(self):
        self.assertEqual(self.fehler, [])
        # /patienten/wahl ist die Suche im Verzeichnis (eigene Route der Basis), nicht die Karte
        self.assertFalse([a for a in map(ohne_zufall, self.adressen) if '/patienten/wahl' not in a and any(w in a for w in ('ustermann', '4711', '1970'))],
                         'Angaben zum Patienten in einer Adresse')

    def seiten(self):
        heute = datetime.datetime.now(zoneinfo.ZoneInfo('Europe/Berlin')).date().strftime('%Y%m%d')
        return (('sono', '/sono/?id=3'), ('dokumente', '/dokumente/?id=1'), ('telefon', f'/telefon/?id={heute}_081200_000001'), ('kasse', '/kasse/'))

    def test_offenes_in_jedem_modul(self):
        for modul, pfad in self.seiten():
            for breite in (1440, 1024, 390):
                pg = self.oeffnen(pfad, breite)
                pg.wait_for_timeout(300)
                felder = pg.locator('.pk-offen').all_text_contents()
                for anderes, text in TEXTE.items():
                    if anderes != modul:
                        self.assertEqual(sum(text in t for t in felder), 1, f'{modul}: genau ein Feld für {anderes}: {felder}')
                if modul != 'kasse':          # die Kasse nennt die zweite, nicht geöffnete Rechnung weiter
                    self.assertFalse([t for t in felder if TEXTE[modul] in t], f'{modul}: eigener Vorgang doppelt')
                self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0)
                self.assertEqual(pg.locator('.pk-raster').get_by_role('button', name='SMS schreiben').count(), 0 if modul == 'telefon' else 1, modul)
                self.raster(pg.locator('.patient-karte:has(> .pk-raster)').first, f'{modul} {breite}')
                self.assertEqual(pg.locator('.patient-karte:has(> .pk-raster) .pk-text').first.inner_text().count('Jahre'), 1, f'{modul}: Alter einmal')
                if modul == 'kasse':
                    knopf = pg.frame_locator('.start-right iframe').locator('button', has_text='mit Karte').first.bounding_box()
                    self.assertLess(knopf['y'] + knopf['height'], {1440: 500, 1024: 700, 390: 860}[breite], f'{breite}: „mit Karte“ ohne Scrollen')
                self.fertig()
                self.zu(pg)

    def raster(self, karte, wo):
        """Icons: feste Reihenfolge in drei Gruppen, gleich groß, in einer Zeile,
        jedes mit Hinweis und demselben Namen für Vorleseprogramme; die Leiste bleibt schmal."""
        m = karte.evaluate("""(k) => ({
            schmal: k.matches('.schmal'), breite: k.clientWidth, hoehe: k.offsetHeight,
            offen: (k.querySelector('.pk-mehr > .pk-reihe:not([hidden])') || {}).offsetHeight || 0,
            icons: [...k.querySelectorAll('.pk-gruppe:not([hidden]) > :not([hidden])')].map((e) => {
                const x = e.matches('.pk-k') ? e : e.querySelector('.pk-k'), r = x.getBoundingClientRect();
                return {was: e.dataset.pkKachel, b: Math.round(r.width), h: Math.round(r.height), y: Math.round(r.y), titel: x.title, name: x.getAttribute('aria-label')}; })})""")
        self.assertEqual([x['was'] for x in m['icons']], [n for n in KACHELN if n in [x['was'] for x in m['icons']]], wo)
        handy = m['breite'] < 600
        self.assertEqual({(x['b'], x['h']) for x in m['icons']}, {(38, 38) if handy else (34, 34)}, wo)      # am Handy mit unsichtbarem Rand 44 px
        self.assertEqual(len({x['y'] for x in m['icons']}), 1, wo)
        self.assertFalse([x for x in m['icons'] if not x['titel'] or x['titel'] != x['name']], wo)
        self.assertLessEqual(m['hoehe'] - m['offen'], HOCH_SCHMAL if m['schmal'] else HOCH, wo)
        self.assertLess(m['offen'], 48, f'{wo}: Offenes in einer Zeile')

    def test_kopf_ueber_die_ganze_breite(self):
        """In „pk-platz“ direkt unter dem Seitenkopf, mit dem Alter bei den Angaben."""
        for breite in (1440, 1100, 820, 390):
            pg = self.oeffnen('/sono/?id=3', breite)
            karte = pg.locator('.pk-platz > .patient-karte')
            self.raster(karte, f'Kopf {breite}')
            self.assertRegex(karte.locator('.pk-info').inner_text(), r'geb\. 01\.04\.1970 · \d\d\sJahre · ')
            self.assertIn('entfernen', karte.locator('.pk-weg').get_attribute('aria-label'))
            self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0)
            self.fertig()
            self.zu(pg)

    def test_lage_kasse_und_signatur(self):
        """Mit und ohne Patient an derselben Stelle, gleich breit, vor Liste und Arbeitsfläche; nichts lässt sich waagrecht schieben."""
        for breite in (1440, 1100, 820, 390):
            lagen = set()
            for pfad in ('/kasse/', '/signatur/'):
                for patient in (False, True):
                    pg = self.neu(breite)
                    pg.goto(self.url + pfad, wait_until='networkidle')
                    if patient:
                        pg.evaluate(f'() => window.Praxisherz.patient.waehlen({MAX})')
                        pg.goto(self.url + pfad, wait_until='networkidle')
                    if pfad == '/kasse/':
                        if breite < 700:     # am Handy zuerst nur die Liste, ohne Kopf
                            self.assertFalse(pg.locator('.pk-platz').is_visible())
                        if patient and breite < 700:
                            pg.locator('.vg-zeile-kopf').first.click()
                        elif not patient:
                            pg.locator('#free-entry').click()
                    karte = pg.locator('.pk-platz .patient-karte:visible')
                    (pg.locator('.pk-offen').first if patient else pg.locator('.pk-platz .ph-wahl')).wait_for()
                    pg.wait_for_timeout(500)
                    k, kopf = karte.bounding_box(), pg.locator('.seitenkopf').bounding_box()
                    wo = f'{pfad} {breite} {"mit" if patient else "ohne"} Patient'
                    self.assertEqual(karte.count(), 1, wo)
                    self.assertAlmostEqual(k['width'], kopf['width'], delta=1, msg=wo)
                    self.assertAlmostEqual(k['y'] - kopf['y'] - kopf['height'], 14, delta=4, msg=wo)
                    for darunter in ('.vg-spalte', '#work', '.us-rechts'):
                        for r in pg.locator(darunter + ':visible').all():
                            rand = 4 if darunter == '#work' else 0      # der Rahmen der Kassenansicht hat innen 4 px Rand (embed.css)
                            self.assertGreaterEqual(r.bounding_box()['y'], k['y'] + k['height'] + 13 - rand, f'{wo}: {darunter}')
                    self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0, wo)
                    lagen.add((round(k['x']), round(k['width'])) + ((round(k['y']),) if breite > 1400 else ()))
                    self.assertEqual(self.fehler, [], wo)
                    self.zu(pg)
            self.assertEqual(len(lagen), 1, f'{breite}: {lagen}')

    def test_lage_in_sono_und_fragebogen(self):
        """Mit und ohne Patient an derselben Stelle, über Liste und Arbeitsfläche und gleich breit; nichts schiebt waagrecht, der Streifen des Moduls schließt an die Karte an."""
        messen = """() => { const r = (e) => { const b = e.getBoundingClientRect(); return [b.x, b.y + scrollY, b.width, b.bottom + scrollY].map(Math.round); },
            p = document.querySelector('.pk-platz'), a = p.querySelector(':scope > .pk-anhang:not([hidden])'), n = p.nextElementSibling;
            return {platz: r(p), karte: r(p.querySelector('.patient-karte')), anhang: a && r(a), danach: r(n), raster: n.className,
                zuviel: document.documentElement.scrollWidth - document.documentElement.clientWidth}; }"""
        seiten = {'/sono/?liste=1': 'so-gitter', '/sono/?neu=1': 'so-gitter', '/sono/?id=3': 'so-gitter',
                  '/fragebogen/': 'fb-zw', '/fragebogen/?reiter=ausgefuellt': 'fb-zw', '/fragebogen/scores': 'sc-zw'}
        for breite in (1440, 1100, 820, 390):
            lagen = set()
            for patient in (False, True):
                pg = self.neu(breite)
                pg.goto(self.url + '/fragebogen/', wait_until='domcontentloaded')
                if patient:
                    pg.evaluate(f'Praxisherz.patient.waehlen({MAX})')
                for pfad, raster in seiten.items():
                    wo = f'{pfad} {breite} {"mit" if patient else "ohne"} Patient'
                    if pfad == '/sono/?id=3' and not patient:       # eine Untersuchung hat immer einen Patienten
                        continue
                    pg.goto(self.url + pfad, wait_until='networkidle')
                    pg.locator('.pk-platz .patient-karte').wait_for()
                    m = pg.evaluate(messen)
                    lagen.add(tuple(m['platz'][:3]))
                    self.assertIn(raster, m['raster'], wo)
                    self.assertEqual(m['platz'][:3], m['karte'][:3], wo)
                    self.assertAlmostEqual(m['danach'][1] - m['platz'][3], 14, delta=1, msg=wo)
                    self.assertAlmostEqual(m['platz'][2], m['danach'][2], delta=1, msg=wo)
                    if m['anhang']:
                        self.assertAlmostEqual(m['anhang'][1], m['karte'][3], delta=1, msg=wo)
                    self.assertLessEqual(m['zuviel'], 0, wo)
                self.assertEqual(self.fehler, [])
                pg.close()
            self.assertEqual(len(lagen), 1, f'{breite}: {lagen}')

    def test_verzeichnis_bietet_den_patienten_an(self):
        """Praxis → Verzeichnis ohne geöffneten Eintrag: Karte des Patienten dieses Tabs, und das Skript läuft danach weiter (F1)."""
        pg = self.neu()
        pg.route('**/verwaltung/patienten', lambda r: r.fulfill(status=200, content_type='text/html; charset=utf-8', body='<!doctype html><html lang="de"><head>'
                 '<script src="/assets/core.js" defer></script></head><body><main><h1>Verzeichnis</h1><div data-ph-angebot="/verwaltung/patienten"></div></main></body></html>'))
        pg.goto(self.url + '/verwaltung/patienten')
        pg.evaluate(f'() => window.Praxisherz.patient.waehlen({MAX})')
        pg.reload(wait_until='networkidle')
        self.assertEqual(pg.locator('[data-ph-angebot] .patient-karte').count(), 1)
        pg.keyboard.press('F1')
        pg.locator('.tasten-hilfe').wait_for()
        self.assertEqual(self.fehler, [])

    def test_aufnahme_mit_ton_bei_neuem(self):
        """Die Basis setzt data-ton am body („Ton bei Neuem“): Die Aufnahme wird trotzdem nur einmal verdrahtet, Seiten ohne Aufnahme laufen durch."""
        for pfad in (self.seiten()[2][1], '/telefon/anrufe'):
            pg = self.neu()

            def mit_ton(route):
                a = route.fetch()
                route.fulfill(response=a, body=a.text().replace('<body', '<body data-ton="1"', 1))
            pg.route(self.url + pfad, mit_ton)
            pg.add_init_script("HTMLMediaElement.prototype.play = function () { window.spielt = (window.spielt || 0) + 1; return Promise.resolve(); };")
            pg.goto(self.url + pfad, wait_until='networkidle')
            self.assertEqual(pg.locator('body[data-ton]').count(), 1)
            if pfad != '/telefon/anrufe':
                pg.locator('[data-ton-knopf]').first.click()
                self.assertEqual(pg.evaluate('window.spielt'), 1)
            self.assertEqual(self.fehler, [])
            pg.close()

    def test_langer_name(self):
        """Ein langer Doppelname schiebt oder bricht um, verdeckt aber nie einen Knopf und läuft nicht aus der Karte."""
        lang = 'Oberhuber-Leutheusser-Beispielmann, Maximiliane-Friederike'
        seiten = (*self.seiten(), ('signatur', '/signatur/'), ('fragebogen', '/fragebogen/'), ('scores', '/fragebogen/scores'), ('sms', '/telefon/sms'))
        for modul, pfad in seiten:
            for breite in (1440, 1024, 390):
                pg = self.neu(breite)
                pg.goto(self.url + pfad, wait_until='networkidle')
                if modul in ('signatur', 'fragebogen', 'scores', 'sms'):
                    pg.evaluate(f'() => window.Praxisherz.patient.waehlen({MAX})')
                    pg.goto(self.url + pfad, wait_until='networkidle')
                if modul == 'kasse' and breite < 700:
                    pg.locator('.vg-zeile-kopf').first.click()
                pg.locator('.pk-offen').first.wait_for(state='attached')
                pg.locator('.patient-karte:visible .pk-text strong').first.wait_for()
                fehler = pg.evaluate("""(lang) => {
                    const k = [...document.querySelectorAll('.patient-karte')].find((x) => x.offsetHeight), name = k.querySelector('.pk-text strong');
                    name.textContent = lang;
                    const w = document.createRange(); w.selectNodeContents(name);
                    const kr = k.getBoundingClientRect(), aus = [];
                    for (const n of w.getClientRects()) {
                        if (n.right > kr.right + 1) aus.push('Name läuft aus der Karte');
                        for (const b of k.querySelectorAll('button:not(.pk-name), a, .pk-tabs')) {
                            const r = b.getBoundingClientRect();
                            if (b.contains(name) || !r.width) continue;
                            if (r.left < n.right - 1 && r.right > n.left + 1 && r.top < n.bottom - 3 && r.bottom > n.top + 3) aus.push('verdeckt: ' + (b.title || b.textContent));
                        }
                    }
                    if (document.documentElement.scrollWidth > document.documentElement.clientWidth) aus.push('Seite läuft über');
                    return aus; }""", lang)
                self.assertEqual(fehler, [], f'{modul} {breite}')
                self.zu(pg)

    def test_links_fuehren_an_die_stelle(self):
        for text, ziel in ((TEXTE['kasse'], '.vg-zeile.aktiv'), (TEXTE['telefon'], '.vg-zeile.aktiv'), (TEXTE['fragebogen'], '.vg-zeile.aktiv'),
                            (TEXTE['signatur'], '.us-vz:target')):
            pg = self.oeffnen('/sono/?id=3')
            pg.locator('.pk-offen a', has_text=text).click()
            pg.locator(ziel, has_text='ustermann').first.wait_for()
            self.fertig()
            pg.close()

    def test_mehrere_eines_moduls(self):
        pg = self.neu()
        zeilen = [{'text': f'Rezept angefragt, heute 0{i}:15', 'kurz': f'Rezept 0{i}:15',
                   'link': f'/telefon/?id=2026_{i}', 'symbol': 'telefon', 'stufe': 'err' if i == 2 else ''} for i in (1, 2, 3)]
        pg.route('**/telefon/patient-karte', self.antworten(json.dumps({'zeilen': zeilen, 'anzahl': 5, 'mehrzahl': 'Anliegen'})))
        pg.goto(self.url + '/sono/?id=3', wait_until='networkidle')
        feld = pg.locator('.pk-offen button', has_text='5 Anliegen')
        feld.wait_for()
        self.assertIn('err', feld.get_attribute('class'))
        self.assertIn('5 Anliegen', pg.locator('.pk-offen').first.inner_text())       # Dringendes zuerst
        feld.click()
        liste = pg.locator('.pk-liste:visible')
        self.assertEqual(liste.locator('a').all_inner_texts(), [z['text'] for z in zeilen] + ['2 weitere in Telefon'])
        self.assertEqual(liste.locator('a').nth(1).get_attribute('href'), '/telefon/?id=2026_2')
        self.fertig()

    def test_anrufen_vermerkt_am_dokument(self):
        pg = self.neu()
        antwort = {'marke': '{"csrf": "x", "telefon": "201"}', 'waehlen': '{"ok": true, "meldung": "Ihr Telefon wählt."}'}
        for name, koerper in antwort.items():
            pg.route(f'**/telefon/anrufe/{name}', self.antworten(koerper))
        gewaehlt = []

        def karte(route):
            """Kein Telefon an diesem Platz: Die Karte lässt zuerst eines wählen."""
            daten = json.loads(route.request.post_data)
            if daten.get('aktion') == 'telefon':
                gewaehlt.append(daten['telefon'])
                route.fulfill(status=200, content_type='application/json', body='{"ok": true, "meldung": "gemerkt"}')
                return
            j = route.fetch()
            route.fulfill(response=j, json={**j.json(), 'telefone': [{'nummer': '201', 'name': 'Anmeldung'}, {'nummer': '202', 'name': 'Labor'}]})
        pg.route('**/telefon/patient-karte', karte)
        pg.goto(self.url + '/dokumente/?id=1', wait_until='networkidle')
        pg.locator('.patient-karte').first.get_by_role('button', name='Anrufen: ').click()
        pg.locator('.pk-feld:visible').get_by_role('button', name='030 1234580').click()       # mehrere Nummern: erst die Auswahl
        self.assertFalse([a for a, _ in self.gesendet if a == '/telefon/anrufe/waehlen'], 'erst nach der Wahl')
        with pg.expect_navigation():
            pg.locator('.pk-feld:visible').get_by_role('button', name='Labor').click()
        self.assertEqual(gewaehlt, ['202'])
        self.assertIn('0301234580', next(k for a, k in self.gesendet if a == '/telefon/anrufe/waehlen'))
        self.assertIn('telefonat', next(k for a, k in self.gesendet if a == '/dokumente/aktion'))
        self.assertEqual(self.fehler, [])

    def test_eine_nummer_ohne_gewaehltes_telefon(self):
        """Eine Nummer, noch kein Telefon am Platz: Die Kachel klappt die Auswahl auf, Esc schließt sie, nach der Wahl ist die Kachel wieder zu und wählt direkt."""
        pg = self.neu()
        self.abfragen(pg)
        pg.unroute('**/telefon/patient-karte')
        pg.route('**/telefon/patient-karte', lambda r: r.fulfill(json={'ok': True} if 'aktion' in r.request.post_data else {
            'zeilen': [], 'anzahl': 0, 'anrufen': [{'nummer': '0301234567', 'anzeige': '030 1234567'}], 'telefone': [{'nummer': '201', 'name': 'Anmeldung'}]}))
        pg.route('**/telefon/anrufe/marke', self.antworten('{"csrf": "x", "telefon": "201"}'))
        pg.route('**/telefon/anrufe/waehlen', self.antworten('{"ok": true, "meldung": "Ihr Telefon wählt."}'))
        pg.goto(self.url + '/sono/?id=3', wait_until='networkidle')
        karte = pg.locator('.patient-karte').first
        kachel, wahl = karte.locator('[data-pk-kachel="anrufen"]'), karte.locator('.pk-nummern')
        self.assertEqual(kachel.get_attribute('aria-expanded'), 'false')
        kachel.click()
        self.assertTrue(wahl.is_visible() and kachel.get_attribute('aria-expanded') == 'true')
        kachel.press('Escape')
        self.assertTrue(wahl.is_hidden() and kachel.get_attribute('aria-expanded') == 'false')
        kachel.click()
        wahl.get_by_role('button', name='Anmeldung').click()
        pg.get_by_text('Ihr Telefon wählt.').first.wait_for()
        self.assertEqual((wahl.count(), kachel.get_attribute('aria-expanded')), (0, 'false'))
        self.fertig()

    def test_sms_und_einwilligung(self):
        pg = self.oeffnen('/sono/?id=3')
        karte = pg.locator('.patient-karte').first
        knopf, feld = karte.get_by_role('button', name='SMS schreiben'), karte.locator('.pk-sms textarea')
        knopf.click()
        # Eigenes bleibt: der fertige Text kommt an die Schreibstelle
        feld.press_sequentially('Bitte heute noch.')
        feld.press('Home')
        karte.get_by_text('Rezept versandt').click()
        self.assertTrue(feld.input_value().startswith('Guten Tag, Ihr Rezept') and feld.input_value().endswith('Bitte heute noch.'), feld.input_value())
        # Esc schließt nur das Feld; der Entwurf übersteht auch einen Schritt an den Einwilligungen
        entwurf = feld.input_value()
        feld.press('Escape')
        self.assertTrue(feld.is_hidden() and knopf.evaluate('(e) => e === document.activeElement'))
        mail = self.frage(karte, 'email')
        self.assertIn('Fragebogen', mail.inner_text())
        # Zweiter Klick auf dieselbe Kachel schließt das Band, immer nur eines ist offen
        karte.locator('[data-pk-kachel="frage-email"]').click()
        self.assertEqual(karte.locator('.pk-feld:visible').count(), 0)
        weg = self.frage(karte, 'rechnung')
        self.assertEqual(karte.locator('.pk-feld:visible').count(), 1)
        self.assertNotIn('Ja', weg.locator('.tag').inner_text())
        weg.get_by_role('button', name='Künftig per Post').click()
        # Beantwortet: Das Band springt von selbst zur nächsten offenen Abfrage und sagt, was vermerkt wurde
        karte.locator('.pk-frage:visible .pk-stand.gut').wait_for()
        naechste = karte.locator('.pk-frage:visible')
        self.assertNotEqual(naechste.get_attribute('data-pk-frage'), 'rechnung')
        self.assertEqual(naechste.locator('.tag').first.inner_text(), 'Offen')
        self.assertTrue(naechste.locator('.pk-schritte button, .pk-schritte a').first.evaluate('(e) => e === document.activeElement'))
        self.frage(karte, 'rechnung').get_by_text('Rückgängig: ').click()
        weg.get_by_role('button', name='Künftig per Post').wait_for()
        self.frage(karte, 'email').get_by_role('button', name='Nein').click()
        karte.get_by_text('Wirklich widerrufen?').wait_for()
        pg.locator('.loeschen-frage button').first.click()
        karte.get_by_text('Widerruf vermerkt').wait_for()
        self.assertIn('E-Mail abgelehnt', self.marke(karte, 'email'))
        self.assertEqual(self.frage(karte, 'email').locator('.tag').inner_text(), 'Nein')
        # Fragebogen schicken: „Rückgängig“ zählt herunter, nimmt zurück; ohne Klick verschwindet es nach zehn Sekunden
        anfragen = mail.get_by_role('button', name='Fragebogen schicken')
        rueck = karte.locator('.rueck button')
        anfragen.click()
        karte.get_by_text('Der Fragebogen wird gleich verschickt').wait_for()
        self.assertRegex(rueck.inner_text(), r'Rückgängig\s*\((9|10)\)')
        if os.environ.get('PH_BILD'):
            pg.screenshot(path=os.environ['PH_BILD'])
        rueck.click()
        karte.get_by_text('Es wurde nichts verschickt').wait_for()
        self.assertEqual(rueck.count(), 0)
        anfragen.click()
        rueck.wait_for()
        rueck.wait_for(state='detached', timeout=14000)
        knopf.click()
        self.assertEqual(feld.input_value(), entwurf)
        # Antwort geht verloren: „unklar“, derselbe Klick noch einmal schickt dieselbe Kennung
        verloren = []

        def weg_damit(route):
            verloren.append(json.loads(route.request.post_data))
            route.fetch()
            route.abort()
        pg.route('**/telefon/patient-karte', weg_damit)
        karte.get_by_role('button', name='Senden').click()
        karte.get_by_text('Unklar, ob die SMS verschickt wurde').wait_for()
        self.assertEqual(feld.input_value(), entwurf)
        pg.unroute('**/telefon/patient-karte')
        ausgang = pathlib.Path(self.tmp, 'module', 'telefon-ausgang')
        einmal = len(list(ausgang.iterdir()))
        with pg.expect_request('**/telefon/patient-karte') as r:
            karte.get_by_role('button', name='Senden').click()
        self.assertEqual(json.loads(r.value.post_data)['sendung'], verloren[0]['sendung'])
        karte.get_by_text('SMS wird verschickt').wait_for()
        self.assertEqual((len(list(ausgang.iterdir())), feld.input_value()), (einmal, ''), 'nur eine SMS')
        self.fertig()

    def geraete(self, pg, ziele, gesendet, pc=''):
        """Signatur und Fragebogen nachstellen: Feld „pruefen“ mit Geräten; stand['pruefen'] ist der Zustand am Gerät."""
        stand = {'laeuft': None, 'vergleich': None}

        def modul(route):
            ein = json.loads(route.request.post_data)
            aktion = ein.get('aktion', '')
            gesendet.append(ein)
            if aktion == 'pruefen':
                stand['laeuft'] = {'wo': 'iPad Anmeldung', 'kennung': 'k1'}
            elif aktion:
                stand['laeuft'] = stand['vergleich'] = None
            pruefen = {'ziele': ziele, **stand}
            antwort = {'pruefen': pruefen} if ein.get('nur') else {'zeilen': [], 'anzahl': 0, 'pruefen': pruefen}
            route.fulfill(status=200, content_type='application/json', body=json.dumps({**antwort, **({'ok': True, 'meldung': 'Erledigt.'} if aktion else {})}))
        pg.route('**/fragebogen/patient-karte', modul)
        if pc:
            def basis(route):
                a = route.fetch()
                route.fulfill(response=a, json={**a.json(), 'pruefgeraet': pc})
            pg.route('**/patienten/karte', basis)
        return stand

    ZIELE = ({'id': 'tablet:a1', 'name': 'iPad Anmeldung', 'bereit': True}, {'id': 'pad:3', 'name': 'Unterschriftenpad Labor', 'bereit': True},
             {'id': 'tablet:b2', 'name': 'iPad Wartezimmer', 'bereit': False, 'hinweis': 'Briefkasten aktualisieren'})

    def test_daten_pruefen(self):
        """Ein Klick schickt an das Gerät dieses PCs, die Karte wartet leise, Geändertes steht als „Bisher | Neu“ da."""
        for breite in (1440, 390):
            pg, gesendet = self.neu(breite), []
            stand = self.geraete(pg, list(self.ZIELE), gesendet, 'tablet:a1')
            pg.goto(self.url + '/sono/?id=3', wait_until='networkidle')
            karte = pg.locator('.patient-karte').first
            knopf = karte.locator('[data-pk-kachel="pruefen"] .pk-k')
            knopf.wait_for()
            self.assertIn('faellig', knopf.get_attribute('class'))      # noch nie geprüft
            self.assertIn('Daten nie geprüft', knopf.get_attribute('title'))
            pg.wait_for_timeout(300)
            self.raster(karte, f'Daten prüfen {breite}')
            if os.environ.get('PH_BILD2'):
                karte.locator('.pk-pfeil').click()
                karte.screenshot(path=f"{os.environ['PH_BILD2']}-{breite}-a.png")
                karte.locator('.pk-pfeil').click()
            # Ein Klick auf die Kachel startet, am Handy wie am PC; „anderes Gerät“ ist dort ein eigenes Feld zum Tippen
            pfeil = karte.get_by_role('button', name='Daten prüfen: anderes Gerät')
            self.assertGreaterEqual(pfeil.bounding_box()['height'], 38 if breite == 390 else 34)
            pfeil.click()
            karte.locator('.pk-geraete').get_by_role('button', name='Unterschriftenpad Labor').wait_for()
            pfeil.click()
            knopf.click()
            karte.get_by_text('Wartet auf den Patienten: iPad Anmeldung').wait_for()
            self.assertTrue(karte.locator('[data-pk-kachel="pruefen"]').is_disabled())
            self.assertEqual([(e['aktion'], e['ziel']) for e in gesendet if e.get('aktion')], [('pruefen', 'tablet:a1')])
            if os.environ.get('PH_BILD2'):
                karte.screenshot(path=f"{os.environ['PH_BILD2']}-{breite}-b.png")
            # Patient ist fertig und hat die Handynummer geändert
            stand.update(laeuft=None, vergleich={'kennung': 'k1', 'zeilen': [
                {'was': 'Handy', 'bisher': '0151 23456789', 'neu': '0171 7654321'}, {'was': 'Rechnungen', 'bisher': '', 'neu': 'Per Post'}]})
            karte.locator('.pk-vergleich').wait_for(timeout=9000)
            self.assertTrue([e for e in gesendet if e.get('nur') == 'pruefen'])
            tabelle = karte.locator('.pk-vergleich table').inner_text()
            self.assertTrue(all(t in tabelle for t in ('Vom Patienten geändert', '0151 23456789', '0171 7654321', 'Per Post')), tabelle)
            if breite == 390:       # untereinander, jeder Wert in einer Zeile
                self.assertEqual(karte.locator('.pk-vergleich tbody td').first.evaluate('e => getComputedStyle(e, "::before").content'), '"Bisher"')
            else:
                self.assertTrue('Bisher' in tabelle and 'Neu' in tabelle, tabelle)
            for i in range(karte.locator('.pk-vergleich tbody td').count()):
                self.assertLess(karte.locator('.pk-vergleich tbody td').nth(i).bounding_box()['height'], 34, 'kein Umbruch im Wert')
            self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0)
            if os.environ.get('PH_BILD2'):
                karte.screenshot(path=f"{os.environ['PH_BILD2']}-{breite}-c.png")
            karte.get_by_role('button', name='Übernehmen').click()
            karte.locator('.pk-vergleich').wait_for(state='detached')
            self.assertEqual([e for e in gesendet if e.get('aktion')][-1]['kennung'], 'k1')
            self.assertEqual([e for e in gesendet if e.get('aktion')][-1]['aktion'], 'pruefen-uebernehmen')
            self.fertig()
            pg.close()

    def test_daten_pruefen_ohne_antwort(self):
        """Die Karte sagt, wenn das Gerät sich nicht meldet, der Patient schon fertig ist oder ohne Antwort Schluss war – und holt das Verzeichnis nach."""
        pg, gesendet, basis = self.neu(390), [], {'n': 0, 'zeit': 0}
        stand = self.geraete(pg, [self.ZIELE[0]], gesendet)
        pg.route('**/signatur/patient-karte', self.antworten('{"zeilen": [], "anzahl": 0}'))

        def verzeichnis(route):
            a = route.fetch()
            j = a.json()
            basis['n'] += 1
            if basis['zeit'] and basis['n'] >= basis['ab']:
                j['verzeichnis']['geprueft'] = {'stufe': 'ok', 'marke': 'Daten geprüft heute 10:00', 'zeit': basis['zeit'], 'nie': False}
            route.fulfill(response=a, json=j)
        pg.route('**/patienten/karte', verzeichnis)
        pg.goto(self.url + '/sono/?id=3', wait_until='networkidle')
        karte = pg.locator('.patient-karte').first
        karte.locator('[data-pk-kachel="pruefen"]').click()
        karte.get_by_text('Wartet auf den Patienten: iPad Anmeldung').wait_for()
        stand['laeuft'] = {'wo': 'iPad Anmeldung (meldet sich gerade nicht)', 'kennung': 'k1'}
        karte.get_by_text('meldet sich gerade nicht').wait_for(timeout=9000)
        stand['laeuft'] = {'wo': 'iPad Anmeldung', 'kennung': 'k1', 'fertig': True}
        karte.get_by_text('Der Patient ist fertig').wait_for(timeout=9000)
        self.assertEqual(karte.get_by_role('button', name='Abbrechen').count(), 0)
        stand.update(laeuft=None, ende={'text': 'Am Tablet nicht beantwortet: Zeit abgelaufen.', 'zeit': 1000})
        karte.get_by_text('Am Tablet nicht beantwortet: Zeit abgelaufen.').wait_for(timeout=9000)
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0)
        # Neuer Versuch: Der Hinweis geht; nach „Übernehmen“ erscheint der neue Stand des Verzeichnisses von selbst, auch wenn er etwas später kommt
        karte.locator('[data-pk-kachel="pruefen"]').click()
        karte.locator('.pk-wartet').wait_for()
        self.assertEqual(karte.locator('.pk-ende').count(), 0)
        stand.update(laeuft=None, vergleich={'kennung': 'k1', 'zeilen': [{'was': 'Handy', 'bisher': '', 'neu': '0171 7654321'}]})
        karte.locator('.pk-vergleich').wait_for(timeout=9000)
        pg.wait_for_timeout(7000)          # das Nachsehen davor ist zu Ende
        basis.update(zeit=2000, ab=basis['n'] + 3)
        karte.get_by_role('button', name='Übernehmen').click()
        karte.locator('.pk-k[title*="Daten geprüft heute 10:00"]').wait_for(timeout=9000)
        self.assertEqual(karte.locator('.pk-ende').count(), 0)      # inzwischen geprüft: der alte Hinweis ist überholt
        # „Abbrechen“ zeigt, was das Modul meldet
        karte.locator('[data-pk-kachel="pruefen"]').click()
        karte.get_by_role('button', name='Abbrechen').click()
        pg.get_by_text('Erledigt.').first.wait_for()
        self.fertig()

    def test_daten_pruefen_geraet_waehlen(self):
        pg, gesendet = self.neu(), []
        self.geraete(pg, list(self.ZIELE), gesendet)
        pg.goto(self.url + '/sono/?id=3', wait_until='networkidle')
        karte = pg.locator('.patient-karte').first
        # Kein Gerät für diesen PC und noch keines gewählt: erst die Liste; ein altes Programm sagt klar, was fehlt
        karte.locator('[data-pk-kachel="pruefen"]').click()
        liste = karte.locator('.pk-geraete')
        liste.get_by_role('button', name='iPad Wartezimmer').click()
        liste.get_by_text('iPad Wartezimmer: Briefkasten aktualisieren.').wait_for()
        self.assertFalse([e for e in gesendet if e.get('aktion')])
        liste.get_by_role('button', name='Unterschriftenpad Labor').click()
        karte.get_by_role('button', name='Abbrechen').click()
        knopf = karte.locator('[data-pk-kachel="pruefen"] .pk-k')
        knopf.click()       # ab jetzt das zuletzt gewählte
        karte.locator('.pk-wartet').wait_for()
        self.assertEqual([(e['aktion'], e.get('ziel') or e.get('kennung')) for e in gesendet if e.get('aktion')],
                         [('pruefen', 'pad:3'), ('pruefen-weg', 'k1'), ('pruefen', 'pad:3')])
        self.fertig()

    def test_datenschutz_aus_zwei_modulen(self):
        """Signatur und Fragebogen: die neuere gültige gilt, ein Widerruf danach geht vor; widerrufen wird in beiden."""
        def ds(zeit, ende=0, **f):
            ok = zeit > ende
            marke = 'Datenschutz unterschrieben' if ok else 'Datenschutz widerrufen'
            return {'stufe': 'ok' if ok else 'warn', 'marke': marke, 'kurz': 'Datenschutz' if ok else '', 'text': '', 'seit': f'Tag {zeit}',
                    'ansehen': '', 'anfragen': '', 'widerrufen': ok, 'zeit': zeit, 'ende': ende, **f}
        pad = {'quelle': 'Unterschrift am Pad'}
        bogen = {'quelle': 'aus dem Fragebogen', 'ansehen': '/fragebogen/pdf/x'}
        leer = ds(0, marke='Datenschutz offen', text='Keine Unterschrift bekannt', seit='', anfragen='/signatur/', quelle='')
        faelle = (  # Signatur, Fragebogen, Zustand, Quelle, Knöpfe
            (leer, ds(20, **bogen), 'Ja', 'Tag 20 · aus dem Fragebogen', ['Ansehen', 'Widerrufen']),
            (None, ds(20, **bogen), 'Ja', 'Tag 20 · aus dem Fragebogen', ['Ansehen', 'Widerrufen']),
            (ds(30, **pad), ds(20, **bogen), 'Ja', 'Tag 30 · Unterschrift am Pad', ['Widerrufen']),
            (ds(10, 25, anfragen='/signatur/', **pad), ds(20, **bogen), 'Offen', 'Tag 10 · Unterschrift am Pad', ['Unterschreiben lassen']),
            (ds(10, 15, anfragen='/signatur/', **pad), ds(20, **bogen), 'Ja', 'Tag 20 · aus dem Fragebogen', ['Ansehen', 'Widerrufen']),
            (leer, ds(20, 40, **bogen), 'Offen', 'Tag 20 · aus dem Fragebogen', ['Unterschreiben lassen', 'Ansehen']),
            (leer, None, 'Offen', '', ['Unterschreiben lassen']))
        for sig, fb, stand, seit, knoepfe in faelle:
            with self.subTest(sig=sig and sig['zeit'], fb=fb and fb['zeit'], stand=stand):
                pg, lage = self.neu(), {'signatur': sig, 'fragebogen': fb}

                def modul(route, *, lage=lage):
                    name = route.request.url.split('/')[3]
                    ein = json.loads(route.request.post_data)
                    if ein.get('aktion') == 'widerrufen':
                        lage[name] = dict(lage[name], stufe='warn', marke='Datenschutz widerrufen', kurz='', widerrufen=False, ende=99)
                    feld = {'datenschutz': lage[name]} if lage[name] else {}
                    route.fulfill(json={'zeilen': [], 'anzahl': 0, 'ok': True, 'meldung': 'Vermerkt.', **feld})
                for name in lage:
                    pg.route(f'**/{name}/patient-karte', modul)
                pg.goto(self.url + '/sono/?id=3', wait_until='networkidle')
                karte = pg.locator('.patient-karte').first
                zeile = self.frage(karte, 'datenschutz')
                self.assertEqual(zeile.count(), 1)
                self.assertEqual(zeile.locator('.tag').inner_text(), stand)
                self.assertIn(seit, zeile.locator('.pk-frage-kopf').inner_text())
                self.assertEqual(zeile.locator('.pk-schritte > *').all_inner_texts(), knoepfe)
                if seit.startswith('Tag 30'):       # beide gültig: ein Klick widerruft beide
                    zeile.get_by_role('button', name='Widerrufen').click()
                    zeile.locator('.loeschen-frage button').first.click()
                    karte.locator('[data-pk-kachel="frage-datenschutz"].warn').wait_for()
                    self.assertEqual(sorted(a for a, k in self.gesendet if '"widerrufen"' in k), ['/fragebogen/patient-karte', '/signatur/patient-karte'])
                    self.assertIn('Datenschutz widerrufen', self.marke(karte, 'datenschutz'))
                self.fertig()

    def test_rechnungsversand_gesetzlich(self):
        """Gesetzlich versichert ohne Festlegung: neutral, nicht in der Zeile der offenen Punkte, weiter festlegbar; „Privat“ macht ihn wieder offen."""
        pg, art = self.neu(), {'v': 'gesetzlich'}

        def basis(route):
            ein, a = json.loads(route.request.post_data), route.fetch()
            if ein.get('aktion') == 'versicherung':
                art['v'] = 'privat'
            j = a.json()
            j['verzeichnis']['versicherung'] = art['v']
            unnoetig = {'stufe': '', 'marke': 'Rechnungsversand nicht nötig', 'kurz': 'Rechnungsversand nicht nötig', 'stand': 'Nicht nötig',
                        'text': 'gesetzlich versichert', 'anfragen': True}
            offen = {'stufe': 'warn', 'marke': 'Rechnungsweg offen', 'kurz': 'Rechnungsweg offen', 'stand': '', 'text': 'Nicht festgelegt'}
            j['verzeichnis']['rechnung'].update(unnoetig if art['v'] == 'gesetzlich' else offen)
            route.fulfill(response=a, json=j)
        pg.route('**/patienten/karte', basis)
        pg.goto(self.url + '/sono/?id=3', wait_until='networkidle')
        karte = pg.locator('.patient-karte').first
        kachel = karte.locator('[data-pk-kachel="frage-rechnung"]')
        self.assertFalse({'ok', 'warn', 'err'} & set(kachel.get_attribute('class').split()))
        self.assertEqual(kachel.locator('i').count(), 0)
        zeile = self.frage(karte, 'rechnung')
        self.assertEqual(zeile.locator('.pk-wie').inner_text(), 'Nicht nötig gesetzlich versichert')
        self.assertEqual(zeile.locator('.tag').get_attribute('class').split(), ['tag'])
        self.assertEqual(zeile.get_by_role('button', name='Fragebogen schicken').count(), 1)
        if os.environ.get('PH_BILD'):
            pg.screenshot(path=os.environ['PH_BILD'])
        kachel.click()
        self.addCleanup(self.nicht_privat)
        self.privat(karte)
        karte.locator('[data-pk-kachel="frage-rechnung"].warn[aria-label*="Rechnungsweg offen"]').wait_for()
        self.assertTrue(karte.locator('.pk-vers', has_text='Privat').evaluate('(e) => e === document.activeElement'))
        self.fertig()

    def test_privat_und_keine_sms(self):
        """G und P in beide Richtungen nur mit Rückfrage; „keine SMS“ fragt vor dem Senden nach, ohne zu sperren."""
        pg = self.neu()
        pg.route('**/signatur/patient-karte', self.antworten('{"zeilen": [], "anzahl": 0}'))        # die Vorschau meldet dort Pads
        pg.goto(self.url + '/sono/?id=3', wait_until='networkidle')
        karte = pg.locator('.patient-karte').first
        self.assertEqual(karte.locator('.pk-pruef, [data-pk-kachel="pruefen"]').count(), 0)     # kein Modul mit Gerät: kein Knopf und keine Mahnung „nie geprüft“
        self.assertNotIn('nie geprüft', karte.inner_text())
        self.addCleanup(self.nicht_privat)
        self.assertEqual(karte.locator('.pk-vers').inner_text(), '?')
        self.privat(karte)
        karte.locator('.pk-vers').click()
        karte.locator('.pk-versicherung').get_by_role('button', name='Gesetzlich').click()
        karte.locator('.pk-versicherung .loeschen-frage button').first.click()
        karte.locator('.pk-vers', has_text='Gesetzlich').wait_for()
        self.privat(karte)
        self.assertEqual(karte.locator('[data-pk-kachel="frage-erinnerung"]').count(), 1)
        self.frage(karte, 'sms').get_by_role('button', name='Nein').click()         # noch nie zugestimmt: ohne Rückfrage
        karte.get_by_text('Der Patient möchte keine SMS').wait_for()
        self.assertIn('Keine SMS', self.marke(karte, 'sms'))
        karte.get_by_role('button', name='SMS schreiben').click()
        karte.locator('.pk-sms textarea').fill('Ihr Rezept ist fertig.')
        karte.get_by_role('button', name='Senden').click()
        karte.get_by_text('Patient möchte keine SMS. Trotzdem senden?').wait_for()
        self.assertFalse([k for a, k in self.gesendet if '"aktion":"sms"' in k])
        karte.locator('.pk-sms .loeschen-frage button').last.click()
        # für die anderen Tests zurück
        zeile = self.frage(karte, 'sms')
        zeile.get_by_role('button', name='Ja, mündlich').click()
        zeile.locator('.loeschen-frage button').first.click()
        karte.get_by_text('Mündliche Zustimmung vermerkt').wait_for()
        self.assertIsNone(karte.locator('.pk-sms button[type=submit]').get_attribute('data-frage'))
        self.fertig()

    def test_abrechnung_pvs(self):
        """„Abrechnung über PVS“ nur bei Privat: Papier mit Rückfrage, ablehnen, zurücksetzen; nie „mündlich“."""
        pg = self.neu()
        pg.route('**/signatur/patient-karte', self.antworten('{"zeilen": [], "anzahl": 0}'))
        pg.goto(self.url + '/sono/?id=3', wait_until='networkidle')
        karte = pg.locator('.patient-karte').first
        karte.locator('[data-pk-kachel="frage-erinnerung"]').wait_for()
        self.assertEqual(karte.locator('[data-pk-kachel="frage-abrechnung"]').count(), 0)
        self.addCleanup(self.nicht_privat)
        self.privat(karte)
        zeile = self.frage(karte, 'abrechnung')
        self.assertEqual(zeile.get_by_role('button', name='Ja, mündlich').count(), 0)
        self.assertNotIn('PVS', zeile.locator('.pk-allem-satz').inner_text())       # „Allem zugestimmt“ setzt sie nie
        if os.environ.get('PH_BILDER'):
            karte.screenshot(path=os.environ['PH_BILDER'] + '/karte-pvs-offen.png')
        zeile.get_by_role('button', name='Liegt unterschrieben vor').click()
        zeile.get_by_text('Unterschrift liegt vor?').wait_for()
        zeile.locator('.loeschen-frage button').first.click()
        karte.locator('[data-pk-kachel="frage-abrechnung"].ok').wait_for()
        self.assertIn('Liegt unterschrieben vor', self.frage(karte, 'abrechnung').locator('.pk-wie').inner_text())
        zeile.get_by_role('button', name='Zurücksetzen').wait_for()
        if os.environ.get('PH_BILDER'):
            karte.screenshot(path=os.environ['PH_BILDER'] + '/karte-pvs-ja.png')
        zeile.get_by_role('button', name='Zurücksetzen').click()
        zeile.locator('.loeschen-frage button').first.click()
        zeile.get_by_role('button', name='Liegt unterschrieben vor').wait_for()
        self.fertig()

    def test_spaete_antwort_nach_patientenwechsel(self):
        """Der Schritt für Max antwortet erst, wenn die Karte schon Eva zeigt: Evas Karte bleibt Evas – bei Erfolg und bei Fehler."""
        offen = []
        for stand in (200, 422):
            pg = self.oeffnen('/sono/?id=3')
            karte = pg.locator('.patient-karte').first
            offen.clear()

            def basis(route):
                daten = json.loads(route.request.post_data)
                if daten.get('aktion'):
                    offen.append(route)
                    return
                angabe = {'marke': 'E-Mail von Eva offen', 'kurz': 'Stand von Eva', 'stufe': 'warn', 'text': '', 'seit': '', 'quelle': '', 'anfragen': True}
                route.fulfill(status=200, content_type='application/json', body=json.dumps({
                    'ok': True, 'module': [], 'verzeichnis': {'mail': angabe, 'rechnung': angabe, 'link': '/x'}}))
            pg.route('**/patienten/karte', basis)
            self.frage(karte, 'rechnung').locator('.pk-schritte button').first.click()
            karte.evaluate("""(k) => { const p = JSON.parse(k.dataset.pkWer);
                k.dataset.pkWer = JSON.stringify({...p, nummer: '9999', vorname: 'Eva', nachname: 'Muster', geburtsdatum: '1960-03-03'}); }""")
            karte.locator('[data-pk-kachel="frage-email"][aria-label*="E-Mail von Eva offen"]').wait_for()
            self.assertEqual(len(offen), 1)
            offen[0].fulfill(status=stand, content_type='application/json', body=json.dumps({
                'ok': stand == 200, 'error': 'Fehler von Max', 'meldung': 'Stand von Max', 'verzeichnis': {
                'mail': {'marke': 'Max', 'kurz': 'Max', 'stufe': 'ok'}, 'rechnung': {'marke': 'Max', 'kurz': 'Max', 'stufe': 'ok'}, 'link': '/x'}}))
            pg.wait_for_timeout(400)
            self.assertNotIn('von Max', karte.inner_text())
            self.assertIn('E-Mail von Eva offen', self.marke(karte, 'email'))
            self.assertEqual(self.fehler, [])
            pg.close()

    def abfragen(self, pg, **mehr):
        """Basis nachstellen: Einwilligungen mit Gedächtnis, ohne die Daten der Vorschau zu ändern.
        window.phWarten = Verzögerung der Schritte in Millisekunden."""
        def art(marke, stufe='warn', **f):
            return {'marke': marke, 'kurz': marke, 'stufe': stufe, 'text': '', 'seit': '', 'quelle': '', 'wer': '', 'widerrufen': True, 'muendlich': True, **f}
        v = {'mail': art('E-Mail offen', anfragen=True, widerrufen=False), 'sms': art('SMS offen'), 'erinnerung': art('Erinnerungen offen'), 'offen': True, 'link': '/x',
             'versicherung': 'gesetzlich', 'uebersicht': '/y',
             'rechnung': {'marke': 'Rechnung per E-Mail', 'kurz': '', 'stand': 'Per E-Mail', 'stufe': 'ok', 'text': '', 'seit': '', 'quelle': '', 'post': True,
                           'zurueck': ''}, **mehr}
        schritte = []
        pg.add_init_script("const f = window.fetch; window.fetch = (u, o) => (window.phWarten && String((o || {}).body).includes('aktion') "
                           "? new Promise((r) => setTimeout(r, window.phWarten)) : Promise.resolve()).then(() => f(u, o))")

        def basis(route):
            ein = json.loads(route.request.post_data)
            aktion, fuer = ein.get('aktion', ''), {'email': 'mail'}.get(ein.get('fuer'), ein.get('fuer'))
            j = {'ok': True, 'verzeichnis': v}
            if aktion:
                schritte.append((aktion, ein.get('fuer', '')))
                j['meldung'] = f'Vermerkt: {aktion} {fuer}'.strip()
                if aktion in ('widerrufen', 'muendlich'):
                    ja = aktion == 'muendlich'
                    v[fuer] = art(f"{'Ja' if ja else 'Nein'} {fuer}", 'ok' if ja else 'err', widerrufen=ja, muendlich=not ja)
                elif aktion == 'anfordern':
                    j['rueckgaengig'] = {'aktion': 'anfordern-zurueck', 'sekunden': 9}
                elif aktion == 'besuch':
                    v['besuch'] = {'offen': True, 'heute': False, 'text': 'Hausbesuch morgen', 'link': '/z', 'quellen': []}
                elif aktion == 'rechnung-post':
                    v['rechnung'] = {**v['rechnung'], 'stand': 'Per Post', 'marke': 'Rechnung per Post', 'post': False, 'zurueck': 'Per E-Mail'}
            else:
                j['module'] = [{'id': 'telefon', 'name': 'Telefon', 'pfad': '/telefon', 'csrf': 't'}]
            route.fulfill(json=j)
        pg.route('**/patienten/karte', basis)
        pg.route('**/telefon/patient-karte', lambda r: r.fulfill(json={'zeilen': [], 'anzahl': 0, 'sms': {'kennung': 'a', 'anzeige': '0170 1234567', 'max': 320, 'texte': []}}))
        return schritte

    def test_tastatur_und_doppelklick(self):
        """Enter öffnet, Esc schließt auch auf der Kachel und in einer Rückfrage zuerst nur diese; ein Doppelklick beantwortet nur eine Abfrage."""
        pg = self.neu()
        schritte = self.abfragen(pg)
        pg.goto(self.url + '/sono/?id=3', wait_until='networkidle')
        karte = pg.locator('.patient-karte').first
        kachel, band = karte.locator('[data-pk-kachel="frage-sms"]'), karte.locator('[data-pk-frage="sms"]')
        aktiv = '(e) => e === document.activeElement'
        kachel.focus()
        pg.keyboard.press('Enter')
        band.wait_for()
        self.assertEqual((kachel.get_attribute('aria-expanded'), kachel.get_attribute('aria-controls')), ('true', band.get_attribute('id')))
        self.assertEqual(band.get_attribute('aria-label'), 'Dürfen wir SMS schicken?')
        pg.keyboard.press('Escape')
        self.assertTrue(band.is_hidden() and kachel.evaluate(aktiv) and kachel.get_attribute('aria-expanded') == 'false')
        pg.keyboard.press('Enter')
        ja = band.get_by_role('button', name='Ja, mündlich')
        ja.focus()
        pg.keyboard.press('Enter')
        band.get_by_text('Nur mündlich vermerken?').wait_for()
        pg.keyboard.press('Escape')
        self.assertTrue(band.is_visible() and ja.evaluate(aktiv), 'Esc schließt zuerst nur die Rückfrage')
        self.assertEqual(schritte, [])
        # Beide Abfragen haben „Nein“ an derselben Stelle: Der zweite Klick des Doppelklicks darf die nächste nicht mitbeantworten
        band.get_by_role('button', name='Nein').dblclick(delay=20)
        karte.locator('[data-pk-frage="erinnerung"]').wait_for()
        pg.wait_for_timeout(300)
        self.assertEqual(schritte, [('widerrufen', 'sms')])
        # Letzte offene außer der E-Mail: weiter dorthin, danach ist nichts mehr offen
        pg.wait_for_timeout(600)
        karte.locator('[data-pk-frage="erinnerung"]').get_by_role('button', name='Nein').click()
        mail = karte.locator('[data-pk-frage="email"]')
        mail.wait_for()
        self.assertTrue(mail.locator('.pk-schritte button').first.evaluate(aktiv), 'der Cursor geht mit zur nächsten Abfrage')
        mail.get_by_role('button', name='Ja, mündlich').click()
        mail.locator('.loeschen-frage button').first.click()
        karte.get_by_text('Alles geklärt. Vermerkt: muendlich mail').wait_for()
        self.assertTrue(karte.locator('[data-pk-kachel="frage-email"]').evaluate(aktiv))
        self.fertig()

    def test_weitergearbeitet_waehrend_der_antwort(self):
        """Der Server antwortet langsam, und jemand schreibt schon eine SMS: Sie bleibt offen, der Cursor bleibt darin, „Rückgängig“ steht unten in der Leiste."""
        pg = self.neu()
        schritte = self.abfragen(pg)
        pg.goto(self.url + '/sono/?id=3', wait_until='networkidle')
        karte = pg.locator('.patient-karte').first
        pg.evaluate('window.phWarten = 1200')
        feld = karte.locator('.pk-sms textarea')
        for was, knopf in (('sms', 'Nein'), ('email', 'Fragebogen schicken')):
            self.frage(karte, was).get_by_role('button', name=knopf).click()
            karte.get_by_role('button', name='SMS schreiben').click()
            feld.press_sequentially('Hallo ')
            pg.locator('.zieh-meldung:visible').wait_for()
            self.assertTrue(feld.is_visible() and feld.evaluate('(e) => e === document.activeElement'))
            self.assertEqual(karte.locator('.pk-feld:visible').count(), 1)
        self.assertEqual(feld.input_value(), 'Hallo Hallo ')
        self.assertIn('err', karte.locator('[data-pk-kachel="frage-sms"]').get_attribute('class'))
        pg.evaluate('window.phWarten = 0')
        pg.locator('.zieh-meldung').get_by_role('button', name='Rückgängig').click()
        pg.locator('.zieh-meldung').get_by_text('Vermerkt: anfordern-zurueck').wait_for()
        self.assertEqual(schritte, [('widerrufen', 'sms'), ('anfordern', ''), ('anfordern-zurueck', '')])
        # Eine andere Abfrage ist schon offen: sie bleibt es, der Cursor in einem Feld der Seite bleibt dort
        pg.evaluate('window.phWarten = 1200')
        self.frage(karte, 'erinnerung').get_by_role('button', name='Nein').click()
        self.frage(karte, 'rechnung')
        seite = pg.locator('.so-gitter textarea:visible, .so-gitter input[type=text]:visible').first
        seite.focus()
        karte.locator('[data-pk-kachel="frage-erinnerung"].err').wait_for()
        self.assertTrue(karte.locator('[data-pk-frage="rechnung"]').is_visible() and seite.evaluate('(e) => e === document.activeElement'))
        self.fertig()

    def test_hin_und_zurueck_waehrend_der_antwort(self):
        """Max → Eva → Max, während „Privat“ für Max noch läuft: Alle Kacheln der neuen Karte bedienen weiter ihre eigenen Felder; ohne Nummer geht alles genauso."""
        pg = self.neu()
        schritte = self.abfragen(pg)
        pg.goto(self.url + '/sono/?id=3', wait_until='networkidle')
        karte = pg.locator('.patient-karte').first
        setzen = "(k, l) => l.forEach((n, i) => setTimeout(() => { k.dataset.pkWer = JSON.stringify({vorname: n, nachname: 'Mustermann', geburtsdatum: '1970-04-01'}); }, i * 300))"
        karte.evaluate(setzen, ['Max'])
        pg.wait_for_timeout(600)
        karte.locator('[data-pk-kachel="frage-sms"]').wait_for()
        pg.evaluate('window.phWarten = 1500')
        karte.locator('.pk-vers').click()
        karte.locator('.pk-versicherung').get_by_role('button', name='Privat').click()
        karte.locator('.loeschen-frage button').first.click()
        karte.evaluate(setzen, ['Eva', 'Max'])
        pg.wait_for_timeout(2300)
        self.assertEqual([s[0] for s in schritte], ['versicherung'])
        for was in ('email', 'sms', 'erinnerung', 'rechnung'):
            self.frage(karte, was)
            self.assertEqual(karte.locator('.pk-feld:visible').count(), 1)
        self.assertEqual(karte.evaluate("(k) => [...k.querySelectorAll('[data-pk-klappe]')].filter((b) => !document.getElementById(b.dataset.pkKlappe)).length"), 0)
        self.assertNotIn('Mustermann', pg.url)
        self.fertig()

    def test_rechnungsweg_in_der_kasse(self):
        """Auch neben „Versand: …“ der Kasse steht die Kachel „Rechnung“ mit „Künftig per Post“ und „Rückgängig“, wie in jedem Modul."""
        pg = self.neu()
        schritte = self.abfragen(pg)
        pg.goto(self.url + '/kasse/', wait_until='networkidle')
        karte = pg.locator('.patient-karte').first
        karte.locator('#pk-versand').wait_for()
        pg.wait_for_timeout(500)
        self.frage(karte, 'rechnung').get_by_role('button', name='Künftig per Post').click()
        karte.locator('[data-pk-kachel="frage-rechnung"][aria-label*="per Post"]').wait_for()
        self.frage(karte, 'rechnung').get_by_role('button', name='Rückgängig: Per E-Mail').wait_for()
        self.assertEqual(schritte, [('rechnung-post', '')])
        self.fertig()

    def test_ohne_rechte_und_ausgefallen(self):
        """Ohne Rechte bleiben nur Name und Angaben, und beim nächsten Laden ist kein Platz für Icons frei; antwortet ein Modul nicht, steht der Rest da."""
        pg, leer = self.neu(), []
        pg.route('**/patienten/karte', lambda r: r.fulfill(json={'ok': True, 'module': [], 'verzeichnis': None}))
        pg.add_init_script("new MutationObserver(() => { if (document.querySelector('.pk-k.leer')) window.phLeer = 1; }).observe(document, {childList: true, subtree: true})")
        for _ in range(2):
            pg.goto(self.url + '/sono/?id=3', wait_until='networkidle')
            pg.wait_for_timeout(500)
            leer.append(pg.evaluate('window.phLeer || 0'))
            self.assertEqual(pg.locator('.patient-karte').first.locator('.pk-mehr, .pk-raster').count(), 0)
        self.assertEqual(leer, [1, 0])
        pg.unroute('**/patienten/karte')
        self.abfragen(pg, besuch={'offen': False})
        pg.route('**/telefon/patient-karte', lambda r: r.fulfill(status=500, body='kaputt'))
        pg.reload(wait_until='networkidle')
        karte = pg.locator('.patient-karte').first
        karte.locator('[data-pk-kachel="frage-sms"]').wait_for()
        self.assertEqual(karte.locator('[data-pk-kachel="sms"], [data-pk-kachel="anrufen"]').count(), 0)
        # Ohne „Offenes“ ist die Zeile darunter leer und weg; mit dem Hausbesuch kommt sie wieder
        karte.evaluate("(k) => { k.dataset.pkBesuch = '{}'; k.dataset.pkOhne = 'offen'; }")
        karte.locator('.pk-reihe').wait_for(state='hidden')
        karte.locator('[data-pk-kachel="hausbesuch"]').click()
        karte.locator('.pk-besuch').get_by_role('button', name='Auf heute').wait_for()
        self.fertig()

    def stift(self, name, pfad):
        """„Patientendaten ändern“: am PC und am Handy ein Klick (ohne Wischen) zum Eintrag bei den änderbaren Feldern, „Zurück zu …“ und danach überall die neuen Angaben."""
        with contextlib.closing(sqlite3.connect(f'{self.tmp}/module/patienten/patienten.sqlite', timeout=10)) as db:
            rid = db.execute("SELECT rid FROM patienten WHERE nummer = '4711'").fetchone()[0]

        def vorname(neu):
            with contextlib.closing(sqlite3.connect(f'{self.tmp}/module/patienten/patienten.sqlite', timeout=10)) as db, db:
                db.execute('UPDATE patienten SET vorname = ? WHERE rid = ?', (neu, rid))
        self.addCleanup(vorname, 'Max')
        for breite in (1440, 390):
            wo = f'{name} {breite}'
            pg = self.neu(breite)
            pg.goto(self.url + '/fragebogen/', wait_until='domcontentloaded')
            pg.evaluate(f'Praxisherz.patient.waehlen({MAX})')
            pg.goto(self.url + pfad, wait_until='networkidle')
            if name == 'kasse' and breite < 700:
                pg.locator('.vg-zeile-kopf').first.click()
            karte = pg.locator('.patient-karte:visible').first
            stift = karte.locator('.pk-stift')
            stift.wait_for()
            self.assertEqual((stift.count(), stift.get_attribute('title'), stift.get_attribute('aria-label')), (1, *['Patientendaten ändern (Verzeichnis)'] * 2), wo)
            self.assertEqual(stift.get_attribute('href'), f'/verwaltung/patienten?id={rid}#vz-haupt', wo)
            self.assertEqual(karte.locator('.pk-gruppe').nth(1).locator('.pk-k').first.get_attribute('data-pk-kachel'), 'aendern', f'{wo}: immer dieselbe Stelle')
            rand, b = karte.bounding_box(), stift.bounding_box()
            self.assertLess(b['x'] + b['width'], rand['x'] + rand['width'] - 40, f'{wo}: ohne Wischen zu sehen')
            heim = pg.url
            stift.click()
            pg.wait_for_url(f'**/verwaltung/patienten?id={rid}#vz-haupt')       # auch aus der Kasse im ganzen Fenster
            feld = pg.locator('form#vz-haupt input[name=vorname]')
            self.assertTrue(feld.is_visible(), wo)
            self.assertEqual(pg.locator('.pk-stift').count(), 0, f'{wo}: beim Eintrag selbst kein Stift')
            vorname('Maximilian')         # wie nach „Speichern“
            pg.reload(wait_until='networkidle')
            weg = pg.locator('a.pu-zurueck')
            self.assertTrue(weg.is_visible() and weg.inner_text().startswith('Zurück'), wo)
            weg.click()
            pg.wait_for_load_state('networkidle')
            self.assertEqual(pg.url.split('#')[0], heim.split('#')[0], wo)
            self.assertEqual(pg.evaluate('Praxisherz.patient.lesen().vorname'), 'Maximilian', wo)
            if name not in ('kasse', 'dokumente', 'telefon', 'sono'):       # dort nennt die Leiste den Namen des Vorgangs
                pg.locator('.patient-karte:visible strong', has_text='Maximilian').first.wait_for()
            vorname('Max')
            self.adressen = [a for a in self.adressen if not a.startswith(self.url + '/telefon/sms?nr=')]        # eigene Adresse der SMS-Seite, nicht die der Leiste
            self.fertig()
            pg.close()

    def test_stift_sono(self):
        self.stift('sono', '/sono/?id=3')

    def test_stift_dokumente(self):
        self.stift('dokumente', '/dokumente/?id=1')
        self.stift('dokumente', '/dokumente/ausgang?bereich=gesendet&id=6')

    def test_stift_telefon(self):
        self.stift('telefon', self.seiten()[2][1])
        self.stift('sms', '/telefon/sms')

    def test_stift_kasse(self):
        self.stift('kasse', '/kasse/')

    def test_stift_signatur(self):
        self.stift('signatur', '/signatur/')

    def test_stift_fragebogen(self):
        self.stift('fragebogen', '/fragebogen/')
        self.stift('scores', '/fragebogen/scores')

    def test_stift_kalender(self):
        self.stift('kalender', '/kalender/vergeben')

    def test_stift_uebersicht(self):
        with contextlib.closing(sqlite3.connect(f'{self.tmp}/module/patienten/patienten.sqlite')) as db:
            rid = db.execute("SELECT rid FROM patienten WHERE nummer = '4711'").fetchone()[0]
        self.stift('uebersicht', f'/verwaltung/patienten?id={rid}&ansicht=uebersicht')

    def test_stift_nimmt_neue_patienten_auf(self):
        """Noch nicht im Verzeichnis: Derselbe Stift nimmt den Patienten mit den Angaben der Leiste auf und öffnet den neuen Eintrag. Ohne Patientennummer gibt es ihn nicht."""
        pg = self.neu(390)
        pg.goto(self.url + '/signatur/', wait_until='domcontentloaded')
        neu = "{quelle: 'hand', vorname: 'Nora', nachname: 'Neubeispiel', geburtsdatum: '1991-02-03', nummer: '%s'}"
        pg.evaluate(f"Praxisherz.patient.waehlen({neu % ''})")
        pg.goto(self.url + '/signatur/', wait_until='networkidle')
        self.assertEqual(pg.locator('.pk-stift').count(), 0)
        pg.evaluate(f"Praxisherz.patient.waehlen({neu % '58001'})")
        pg.goto(self.url + '/signatur/', wait_until='networkidle')
        pg.locator('.pk-stift').click()
        pg.get_by_text('Dieser Patient steht noch nicht im Verzeichnis.').wait_for()
        pg.get_by_role('button', name='Aufnehmen').click()
        pg.wait_for_url('**/verwaltung/patienten?id=*#vz-haupt')
        self.assertEqual([pg.locator(f'form#vz-haupt input[name={n}]').input_value() for n in ('vorname', 'nachname', 'geburt', 'nummer')],
                         ['Nora', 'Neubeispiel', '03.02.1991', '58001'])
        self.assertTrue(pg.locator('a.pu-zurueck').is_visible())
        self.assertFalse([a for a in map(ohne_zufall, self.adressen) if '/patienten/wahl' not in a and ('Neubeispiel' in a or '58001' in a)])

    def test_farbe_sagt_die_versicherung(self):
        """Blau, orange, grün mit dem Wort hinter dem Namen; nur ohne Angabe weiß mit „?“.
        Ohne Offenes ist die Leiste eine Zeile, und kein Satz sagt, dass nichts offen ist."""
        self.addCleanup(self.nicht_privat)
        farben = set()
        for art, klasse, wort in (('', '', '?'), ('privat', 'v-privat', 'Privat'), ('hzv', 'v-hzv', 'HZV'), ('gesetzlich', 'v-gesetzlich', 'Gesetzlich')):
            with contextlib.closing(sqlite3.connect(f'{self.tmp}/module/patienten/patienten.sqlite', timeout=10)) as db, db:
                db.execute("UPDATE patienten SET versicherung = ? WHERE nummer = '4711'", (art,))
            for breite in (1440, 390):
                pg = self.neu(breite)
                for modul in ('telefon', 'dokumente', 'sono', 'fragebogen', 'signatur', 'kasse', 'kalender'):
                    pg.route(f'**/{modul}/patient-karte', self.antworten('{"zeilen": [], "anzahl": 0}'))
                pg.goto(self.url + '/signatur/', wait_until='domcontentloaded')
                pg.evaluate(f'Praxisherz.patient.waehlen({MAX})')
                pg.goto(self.url + '/signatur/', wait_until='networkidle')
                karte = pg.locator('.patient-karte').first
                karte.locator('.pk-stift').wait_for()
                vers = karte.locator('.pk-vers')
                self.assertEqual((vers.count(), vers.inner_text()), (1, wort))
                self.assertEqual([k for k in karte.get_attribute('class').split() if k.startswith('v-')], [klasse] if klasse else [])
                farben.add(karte.evaluate('(k) => getComputedStyle(k).backgroundColor'))
                karte.locator('.pk-notiz').first.wait_for()         # nur die Notiz: eine Zeile darunter
                self.assertNotIn('ichts ', karte.inner_text())
                karte.evaluate("(k) => k.querySelectorAll('.pk-reihe > li').forEach((e) => e.remove())")
                karte.evaluate("(k) => { k.querySelector('.pk-reihe').hidden = true; }")
                self.assertLessEqual(karte.bounding_box()['height'], 64 if breite == 1440 else 106, f'{art} {breite}')
                vers.click()
                karte.locator('.pk-versicherung').get_by_role('button', name='HZV').wait_for()
                self.fertig()
                pg.close()
        self.assertEqual(len(farben), 4, farben)

    def test_nichts_springt(self):
        """Vor der Antwort hat die Leiste schon ihre Höhe; kommt eine Zeile mit Offenem dazu, bleibt das Feld, in das jemand schreibt, an seiner Stelle."""
        for breite in (1440, 390):
            pg = self.neu(breite)
            pg.route('**/patienten/karte', lambda route: (time.sleep(1.2), route.continue_()))
            pg.goto(self.url + '/sono/?id=3', wait_until='domcontentloaded')
            pg.locator('.patient-karte:has(> .pk-raster)').wait_for()
            feld = pg.locator('.so-gitter textarea:visible, .so-gitter input[type=text]:visible').first
            feld.focus()
            vorher = feld.bounding_box()['y']
            pg.locator('.pk-offen').first.wait_for()
            pg.wait_for_timeout(300)
            self.assertAlmostEqual(feld.bounding_box()['y'], vorher, delta=2, msg=str(breite))
            self.assertEqual(self.fehler, [])
            pg.close()


if __name__ == '__main__':
    unittest.main()
