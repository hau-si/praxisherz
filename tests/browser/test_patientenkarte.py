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
import tempfile
import time
import unittest

try:
    from playwright.sync_api import sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)
TEXTE = {'dokumente': 'Brief ', 'kasse': 'Rechnung', 'telefon': 'Rezept', 'fragebogen': 'Fragebogen da', 'signatur': 'Unterschrift', 'sono': 'Sono-Befund fehlt'}
# Höhe der Karte mit allem: am PC höchstens 205 px, am Handy 330 px, darin eine Zeile für den Notizzettel des Patienten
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

    def privat(self, karte):
        """Als privat vermerken: Buchstabe neben dem Namen, Auswahl, Rückfrage (ein einzelner Klick ändert nichts)."""
        karte.locator('.pk-vers').click()
        karte.locator('.pk-versicherung').get_by_role('button', name='Privat').click()
        karte.get_by_text('Auf „Privat“ ändern?').wait_for()
        self.assertEqual(karte.locator('.pk-vers.p').count(), 0)
        karte.locator('.pk-versicherung .loeschen-frage button').first.click()
        karte.locator('.pk-vers.p').wait_for()
        self.assertEqual(karte.locator('.pk-vers').inner_text(), 'P')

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
        pg.locator('.pk-offen li').first.wait_for()
        return pg

    @staticmethod
    def antworten(koerper):
        return lambda route: route.fulfill(status=200, content_type='application/json', body=koerper)

    def fertig(self):
        self.assertEqual(self.fehler, [])
        # /patienten/wahl ist die Suche im Verzeichnis (eigene Route der Basis), nicht die Karte
        self.assertFalse([a for a in self.adressen if '/patienten/wahl' not in a and ( 'ustermann' in a or '4711' in a or '1970' in a)], 'Angaben zum Patienten in einer Adresse')

    def seiten(self):
        heute = datetime.date.today().strftime('%Y%m%d')
        return (('sono', '/sono/?id=3'), ('dokumente', '/dokumente/?id=1'), ('telefon', f'/telefon/?id={heute}_081200_000001'), ('kasse', '/kasse/'))

    def test_offenes_in_jedem_modul(self):
        for modul, pfad in self.seiten():
            for breite in (1440, 1024, 390):
                pg = self.oeffnen(pfad, breite)
                pg.wait_for_timeout(300)
                felder = pg.locator('.pk-offen > li').all_inner_texts()
                for anderes, text in TEXTE.items():
                    if anderes != modul:
                        self.assertEqual(sum(text in t for t in felder), 1, f'{modul}: genau ein Feld für {anderes}: {felder}')
                if modul != 'kasse':          # die Kasse nennt die zweite, nicht geöffnete Rechnung weiter
                    self.assertFalse([t for t in felder if TEXTE[modul] in t], f'{modul}: eigener Vorgang doppelt')
                self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0)
                self.assertEqual(pg.locator('.pk-rufe').get_by_role('button', name='SMS an').count(), 0 if modul == 'telefon' else 1, modul)
                # flach: bewusst knapp über den Maßen vom 22.12.2026 (vorher ohne Zusatz 94 px), schmal mit „Daten prüfen“ und „Privat“
                hoehe = pg.locator('.patient-karte.mit-mehr').first.bounding_box()['height']
                self.assertLessEqual(hoehe, 205 if breite == 1440 else 330, f'{modul} {breite}')
                if modul == 'kasse':
                    knopf = pg.frame_locator('.start-right iframe').locator('button', has_text='mit Karte').first.bounding_box()
                    self.assertLess(knopf['y'] + knopf['height'], 660, f'{breite}: „mit Karte“ ohne Scrollen')
                self.fertig()
                self.zu(pg)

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
                pg.locator('.pk-offen li').first.wait_for()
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
        self.assertIn('5 Anliegen', pg.locator('.pk-offen li').first.inner_text())       # Dringendes zuerst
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
        self.assertFalse([a for a, _ in self.gesendet if a == '/telefon/anrufe/waehlen'], 'erst nach der Wahl')
        with pg.expect_navigation():
            pg.locator('.pk-feld:visible').get_by_role('button', name='Labor').click()
        self.assertEqual(gewaehlt, ['202'])
        self.assertIn('0301234580', next(k for a, k in self.gesendet if a == '/telefon/anrufe/waehlen'))
        self.assertIn('telefonat', next(k for a, k in self.gesendet if a == '/dokumente/aktion'))
        self.assertEqual(self.fehler, [])

    def test_sms_und_einwilligung(self):
        pg = self.oeffnen('/sono/?id=3')
        karte = pg.locator('.patient-karte').first
        knopf, feld = karte.get_by_role('button', name='SMS an'), karte.locator('.pk-sms textarea')
        knopf.click()
        # Eigenes bleibt: der fertige Text kommt an die Schreibstelle
        feld.press_sequentially('Bitte heute noch.')
        feld.press('Home')
        karte.get_by_text('Rezept versandt').click()
        self.assertTrue(feld.input_value().startswith('Guten Tag Herr Mustermann') and feld.input_value().endswith('Bitte heute noch.'), feld.input_value())
        # Esc schließt nur das Feld; der Entwurf übersteht auch einen Schritt an den Einwilligungen
        entwurf = feld.input_value()
        feld.press('Escape')
        self.assertTrue(feld.is_hidden() and knopf.evaluate('(e) => e === document.activeElement'))
        karte.locator('.pk-einw').click()
        self.assertIn('Fragebogen', karte.locator('.pk-zeile').first.inner_text())
        weg = karte.locator('.pk-zeile', has_text='Rechnungsversand')
        self.assertNotIn('Ja', weg.locator('.tag').inner_text())
        weg.get_by_role('button', name='Künftig per Post').click()
        karte.get_by_text('Rückgängig: ').click()
        weg.get_by_role('button', name='Künftig per Post').wait_for()
        karte.get_by_role('button', name='Widerrufen').first.click()
        pg.locator('.loeschen-frage button').first.click()
        karte.get_by_text('Widerruf vermerkt').wait_for()
        self.assertIn('Nein', karte.locator('.pk-zeile').first.inner_text())
        self.assertIn('E-Mail abgelehnt', karte.locator('.pk-einw').inner_text())
        # Anfragen: „Rückgängig“ zählt herunter, nimmt zurück; ohne Klick verschwindet es nach zehn Sekunden
        anfragen = karte.locator('.pk-zeile').first.get_by_role('button', name='Anfragen')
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
            knopf = karte.get_by_role('button', name='Daten prüfen', exact=True)
            knopf.wait_for()
            self.assertIn('primary', knopf.get_attribute('class'))      # noch nie geprüft
            self.assertIn('Daten nie geprüft', knopf.get_attribute('title'))
            pg.wait_for_timeout(300)
            self.assertLessEqual(karte.bounding_box()['height'], 205 if breite == 1440 else 365)
            if os.environ.get('PH_BILD2'):
                karte.get_by_role('button', name='Daten prüfen: anderes Gerät').click()
                karte.screenshot(path=f"{os.environ['PH_BILD2']}-{breite}-a.png")
                karte.get_by_role('button', name='Daten prüfen: anderes Gerät').click()
            knopf.click()
            karte.get_by_text('Wartet auf den Patienten: iPad Anmeldung').wait_for()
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
        karte.get_by_role('button', name='Daten prüfen', exact=True).click()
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
        karte.get_by_role('button', name='Daten prüfen', exact=True).click()
        karte.locator('.pk-wartet').wait_for()
        self.assertEqual(karte.locator('.pk-ende').count(), 0)
        stand.update(laeuft=None, vergleich={'kennung': 'k1', 'zeilen': [{'was': 'Handy', 'bisher': '', 'neu': '0171 7654321'}]})
        karte.locator('.pk-vergleich').wait_for(timeout=9000)
        pg.wait_for_timeout(7000)          # das Nachsehen davor ist zu Ende
        basis.update(zeit=2000, ab=basis['n'] + 3)
        karte.get_by_role('button', name='Übernehmen').click()
        karte.locator('.pk-pruef [title*="Daten geprüft heute 10:00"]').first.wait_for(timeout=9000)
        self.assertEqual(karte.locator('.pk-ende').count(), 0)      # inzwischen geprüft: der alte Hinweis ist überholt
        # „Abbrechen“ zeigt, was das Modul meldet
        karte.get_by_role('button', name='Daten prüfen', exact=True).click()
        karte.get_by_role('button', name='Abbrechen').click()
        pg.get_by_text('Erledigt.').first.wait_for()
        self.fertig()

    def test_daten_pruefen_geraet_waehlen(self):
        pg, gesendet = self.neu(), []
        self.geraete(pg, list(self.ZIELE), gesendet)
        pg.goto(self.url + '/sono/?id=3', wait_until='networkidle')
        karte = pg.locator('.patient-karte').first
        # Kein Gerät für diesen PC und noch keines gewählt: erst die Liste; ein altes Programm sagt klar, was fehlt
        karte.get_by_role('button', name='Daten prüfen', exact=True).click()
        liste = karte.locator('.pk-geraete')
        liste.get_by_role('button', name='iPad Wartezimmer').click()
        liste.get_by_text('iPad Wartezimmer: Briefkasten aktualisieren.').wait_for()
        self.assertFalse([e for e in gesendet if e.get('aktion')])
        liste.get_by_role('button', name='Unterschriftenpad Labor').click()
        karte.get_by_role('button', name='Abbrechen').click()
        knopf = karte.get_by_role('button', name='Daten prüfen', exact=True)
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
            (leer, ds(20, 40, **bogen), 'Offen', 'Tag 20 · aus dem Fragebogen', ['Ansehen', 'Unterschreiben lassen']),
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
                karte.locator('.pk-einw').click()
                zeile = karte.locator('.pk-zeile', has=pg.locator('strong', has_text='Datenschutz'))
                self.assertEqual(zeile.count(), 1)
                self.assertEqual(zeile.locator('.tag').inner_text(), stand)
                self.assertIn(seit, zeile.locator('.pk-seit').inner_text())
                self.assertEqual(zeile.locator('.pk-schritte > *').all_inner_texts(), knoepfe)
                if seit.startswith('Tag 30'):       # beide gültig: ein Klick widerruft beide
                    zeile.get_by_role('button', name='Widerrufen').click()
                    zeile.locator('.loeschen-frage button').first.click()
                    zeile.locator('.tag', has_text='Offen').wait_for()
                    self.assertEqual(sorted(a for a, k in self.gesendet if '"widerrufen"' in k), ['/fragebogen/patient-karte', '/signatur/patient-karte'])
                    self.assertIn('Datenschutz widerrufen', karte.locator('.pk-einw').inner_text())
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
        self.assertNotIn('Rechnung', karte.locator('.pk-einw').inner_text())
        karte.locator('.pk-einw').click()
        zeile = karte.locator('.pk-zeile', has_text='Rechnungsversand')
        self.assertEqual(zeile.locator('.pk-wie').inner_text(), 'Nicht nötig gesetzlich versichert')
        self.assertEqual(zeile.locator('.tag').get_attribute('class').split(), ['tag'])
        self.assertEqual(zeile.get_by_role('button', name='Anfragen').count(), 1)
        if os.environ.get('PH_BILD'):
            pg.screenshot(path=os.environ['PH_BILD'])
        karte.locator('.pk-einw').click()
        self.addCleanup(self.nicht_privat)
        self.privat(karte)
        karte.locator('.pk-einw', has_text='Rechnungsweg offen').wait_for()
        self.assertTrue(karte.locator('.pk-vers.p').evaluate('(e) => e === document.activeElement'))
        self.fertig()

    def test_privat_und_keine_sms(self):
        """G und P in beide Richtungen nur mit Rückfrage; „keine SMS“ fragt vor dem Senden nach, ohne zu sperren."""
        pg = self.neu()
        pg.route('**/signatur/patient-karte', self.antworten('{"zeilen": [], "anzahl": 0}'))        # die Vorschau meldet dort Pads
        pg.goto(self.url + '/sono/?id=3', wait_until='networkidle')
        karte = pg.locator('.patient-karte').first
        self.assertEqual(karte.locator('.pk-pruef').count(), 0)     # kein Modul mit Gerät: kein Knopf und keine Mahnung „nie geprüft“
        self.assertNotIn('nie geprüft', karte.inner_text())
        self.addCleanup(self.nicht_privat)
        self.assertEqual(karte.locator('.pk-vers').inner_text(), '?')
        self.privat(karte)
        karte.locator('.pk-vers').click()
        karte.locator('.pk-versicherung').get_by_role('button', name='Gesetzlich').click()
        karte.locator('.pk-versicherung .loeschen-frage button').first.click()
        karte.locator('.pk-vers.g').wait_for()
        self.privat(karte)
        karte.locator('.pk-einw').click()
        zeile = karte.locator('.pk-zeile', has_text='Nachrichten per SMS')
        self.assertEqual(karte.locator('.pk-zeile', has_text='Erinnerungen').count(), 1)
        zeile.get_by_role('button', name='Abgelehnt').click()
        karte.get_by_text('Der Patient möchte keine SMS').wait_for()
        self.assertIn('Keine SMS', karte.locator('.pk-einw').inner_text())
        karte.get_by_role('button', name='SMS an').click()
        karte.locator('.pk-sms textarea').fill('Ihr Rezept ist fertig.')
        karte.get_by_role('button', name='Senden').click()
        karte.get_by_text('Patient möchte keine SMS. Trotzdem senden?').wait_for()
        self.assertFalse([k for a, k in self.gesendet if '"aktion":"sms"' in k])
        karte.locator('.pk-sms .loeschen-frage button').last.click()
        # für die anderen Tests zurück
        karte.locator('.pk-einw').click()
        zeile.get_by_role('button', name='Mündlich zugestimmt').click()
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
        karte.locator('.pk-einw').click()
        zeile = karte.locator('.pk-zeile', has_text='Abrechnung über PVS')
        karte.locator('.pk-zeile', has_text='Erinnerungen').wait_for()
        self.assertEqual(zeile.count(), 0)
        self.addCleanup(self.nicht_privat)
        self.privat(karte)
        karte.locator('.pk-einw').click()
        zeile.wait_for()
        self.assertEqual(zeile.get_by_role('button', name='Mündlich zugestimmt').count(), 0)
        if os.environ.get('PH_BILDER'):
            karte.screenshot(path=os.environ['PH_BILDER'] + '/karte-pvs-offen.png')
        zeile.get_by_role('button', name='Liegt unterschrieben vor').click()
        zeile.get_by_text('Unterschrift liegt vor?').wait_for()
        zeile.locator('.loeschen-frage button').first.click()
        zeile.get_by_text('Liegt unterschrieben vor').wait_for()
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
            karte.locator('.pk-einw').click()
            karte.locator('.pk-zeile', has_text='Rechnungsversand').locator('.pk-schritte button').first.click()
            karte.evaluate("""(k) => { const p = JSON.parse(k.dataset.pkWer);
                k.dataset.pkWer = JSON.stringify({...p, nummer: '9999', vorname: 'Eva', nachname: 'Muster', geburtsdatum: '1960-03-03'}); }""")
            karte.locator('.pk-einw', has_text='E-Mail von Eva offen').wait_for()
            self.assertEqual(len(offen), 1)
            offen[0].fulfill(status=stand, content_type='application/json', body=json.dumps({
                'ok': stand == 200, 'error': 'Fehler von Max', 'meldung': 'Stand von Max', 'verzeichnis': {
                'mail': {'marke': 'Max', 'kurz': 'Max', 'stufe': 'ok'}, 'rechnung': {'marke': 'Max', 'kurz': 'Max', 'stufe': 'ok'}, 'link': '/x'}}))
            pg.wait_for_timeout(400)
            self.assertNotIn('von Max', karte.inner_text())
            self.assertIn('E-Mail von Eva offen', karte.locator('.pk-einw').inner_text())
            self.assertEqual(self.fehler, [])
            pg.close()

    def test_nichts_springt(self):
        """Vor der Antwort ist die Zeile schon frei; braucht die Karte mehr, bleibt das Feld, in das jemand schreibt, an seiner Stelle."""
        for breite in (1440, 390):
            pg = self.neu(breite)
            pg.route('**/patienten/karte', lambda route: (time.sleep(1.2), route.continue_()))
            pg.goto(self.url + '/sono/?id=3', wait_until='domcontentloaded')
            pg.locator('.patient-karte.mit-mehr').wait_for()
            feld = pg.locator('.so-gitter textarea:visible, .so-gitter input[type=text]:visible').first
            feld.focus()
            vorher = feld.bounding_box()['y']
            pg.locator('.pk-offen li').first.wait_for()
            pg.wait_for_timeout(300)
            self.assertAlmostEqual(feld.bounding_box()['y'], vorher, delta=2, msg=str(breite))
            self.assertEqual(self.fehler, [])
            pg.close()


if __name__ == '__main__':
    unittest.main()
