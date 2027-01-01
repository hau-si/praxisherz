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

    def basis(self, **mehr):
        """Eigene Daten je Prüfung, damit keine von der anderen abhängt."""
        ordner = tempfile.mkdtemp(dir=self.tmp)
        env = dict(os.environ, HB_DATEN=ordner, PHP_CLI_SERVER_WORKERS='3', **mehr)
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

    def test_dokumentation_bis_in_die_akte(self):
        """Tippen und Bausteine speichern von selbst, zwei zugleich fragt nach, ein Klick schreibt, jeder Ausgang des Moduls kommt an. Das Modul Telefon ist nachgestellt."""
        self.basis()
        nr = self.wert(f"SELECT id FROM besuche WHERE rid = {self.rid['max']}")[0]
        adresse = f'{SEITE}?id={nr}'
        pg = self.seite(adresse)
        doku = pg.locator('#doku')
        self.assertEqual([doku.locator(f'[name={k}]').input_value() for k in ('anamnese', 'befund', 'therapie', 'rr')], [''] * 4)          # nichts vorausgewählt
        doku.get_by_role('button', name='Herz', exact=True).click()
        doku.get_by_role('button', name='Wunde', exact=True).click()
        pg.keyboard.type('trocken')                                               # „Wunde: “ – gleich weiterschreiben
        doku.locator('[name=rr]').fill('135/80')
        doku.locator('[name=therapie]').fill('Medikation unverändert.')
        stand = doku.locator('[data-hb-stand]')
        stand.get_by_text('Gespeichert', exact=True).wait_for()
        befund = 'Herz: rhythmisch, keine Geräusche.\nWunde: trocken'
        # Zweite Person am zweiten Gerät ändert dasselbe Feld
        zwei = self.seite(adresse)
        self.assertEqual(zwei.locator('#doku [name=befund]').input_value(), befund)
        zwei.locator('#doku [name=befund]').fill('Vom zweiten Platz')
        zwei.locator('#doku [data-hb-stand]').get_by_text('Gespeichert', exact=True).wait_for()
        doku.locator('[name=befund]').fill(befund + '\nBauch weich')
        frage = doku.locator('[data-hb-konflikt=befund]')
        frage.get_by_text('Vom zweiten Platz').wait_for()
        frage.get_by_role('button', name='Beides behalten').click()
        stand.get_by_text('Gespeichert', exact=True).wait_for()
        pg.goto(self.url + adresse, wait_until='networkidle')
        self.assertEqual(doku.locator('[name=befund]').input_value(), 'Vom zweiten Platz\n' + befund + '\nBauch weich')
        if os.environ.get('HB_BILDER'):
            doku.screenshot(path=os.environ['HB_BILDER'] + '/doku-1440.png')
            schmal = self.seite(adresse, 390)
            schmal.locator('#doku').screenshot(path=os.environ['HB_BILDER'] + '/doku-390.png')
        # In die Akte: erst nicht erreichbar, dann unklar, „Nein, erneut schreiben“, dann fertig
        antworten, bekommen = [], []

        def modul(route):
            bekommen.append(json.loads(route.request.post_data))
            self.assertTrue(route.request.headers.get('x-praxisherz-csrf'))
            route.fulfill(content_type='application/json', body=json.dumps(antworten.pop(0)))
        pg.route('**/telefon/besuch-akte', modul)
        antworten.append({'stand': 'offen', 'text': 'T2med ist nicht erreichbar.'})
        doku.locator('[name=notiz]').fill('Tochter ruft an')                      # noch nicht gespeichert: geht trotzdem mit
        doku.get_by_role('button', name='In die Akte', exact=True).click()
        doku.get_by_text('Noch nicht in der Akte. T2med ist nicht erreichbar.').wait_for()
        paket = bekommen[0]
        self.assertEqual((paket['befehl'], paket['rid'], paket['texte']['notiz']), ('schreiben', self.rid['max'], 'Tochter ruft an'))
        self.assertTrue(paket['texte']['befund'].startswith('RR 135/80 mmHg\n'))
        antworten.append({'stand': 'unklar', 'text': 'Bitte nachsehen.'})
        doku.get_by_role('button', name='In die Akte', exact=True).click()
        doku.get_by_text('Steht der Eintrag in T2med?').wait_for()
        self.assertEqual(doku.locator('textarea').count(), 0)                     # gesperrt, bis jemand nachgesehen hat
        if os.environ.get('HB_BILDER'):
            doku.screenshot(path=os.environ['HB_BILDER'] + '/doku-frage.png')
        antworten.extend([{'stand': 'offen', 'text': ''}, {'stand': 'fertig', 'text': ''}])
        doku.get_by_role('button', name='Nein, erneut schreiben').click()
        doku.locator('.tag.ok', has_text='in der Akte').wait_for()
        self.assertEqual([b['befehl'] for b in bekommen], ['schreiben', 'schreiben', 'nein', 'schreiben'])
        self.assertEqual({b['kennung'] for b in bekommen}, {paket['kennung']})
        # Antwort bleibt aus: Die Seite fragt nach dem Neuladen das Modul, nichts geht doppelt hinaus
        doku.get_by_text('Nachtrag schreiben').click()
        doku.locator('[name=notiz]').fill('Rezept liegt bereit')
        stand.get_by_text('Gespeichert', exact=True).wait_for()
        pg.unroute('**/telefon/besuch-akte')

        def abbruch(route):
            b = json.loads(route.request.post_data)
            bekommen.append(b)
            if b['befehl'] == 'schreiben':
                route.abort()
            else:
                route.fulfill(content_type='application/json', body=json.dumps({'stand': 'fertig', 'text': ''}))
        pg.route('**/telefon/besuch-akte', abbruch)
        doku.get_by_role('button', name='In die Akte', exact=True).click()
        doku.locator('.tag.ok').nth(1).wait_for()
        self.assertEqual([b['befehl'] for b in bekommen[4:]], ['schreiben', 'stand'])
        self.assertEqual(self.wert("SELECT COUNT(*) FROM dokus WHERE stand = 'fertig'")[0], 2)
        druck = self.seite(f'{SEITE}/druck?doku={nr}')
        self.assertIn('Rezept liegt bereit', druck.inner_text('body'))

    def test_dokumentation_zwei_plaetze_und_abgelehnt(self):
        self.basis()
        nr = self.wert(f"SELECT id FROM besuche WHERE rid = {self.rid['max']}")[0]
        eins, zwei = self.seite(f'{SEITE}?id={nr}'), self.seite(f'{SEITE}?id={nr}')

        def tippen(pg, feld, text):
            with pg.expect_response(lambda r: r.request.method == 'POST'):
                pg.locator(f'#doku [name={feld}]').fill(text)
            pg.locator('#doku [data-hb-stand]').get_by_text('Gespeichert', exact=True).wait_for()
        tippen(eins, 'anamnese', 'Schmerzen')
        tippen(zwei, 'befund', 'Bauch weich')                                     # anderes Feld: beide Texte stehen danach auf beiden Seiten
        self.assertEqual(zwei.locator('#doku [name=anamnese]').input_value(), 'Schmerzen')
        tippen(eins, 'anamnese', 'Schmerzen seit gestern')
        tippen(zwei, 'therapie', 'Trinken')
        tippen(zwei, 'notiz', 'ruft an')                                          # früher überschrieb das zweite Speichern den fremden Text
        zwei.reload(wait_until='networkidle')
        steht = {k: zwei.locator(f'#doku [name={k}]').input_value() for k in ('anamnese', 'befund', 'therapie', 'notiz')}
        self.assertEqual(steht, {'anamnese': 'Schmerzen seit gestern', 'befund': 'Bauch weich', 'therapie': 'Trinken', 'notiz': 'ruft an'})
        # Abgemeldet: Es kommt die Anmeldeseite, nie „Gespeichert“
        zwei.route('**/verwaltung/hausbesuche', lambda r: r.fulfill(content_type='text/html', body='<h1>Anmelden</h1>') if r.request.method == 'POST' else r.continue_())
        zwei.locator('#doku [name=notiz]').fill('ruft morgen an')
        zwei.locator('#doku [data-hb-stand]').get_by_text('Nicht gespeichert').wait_for()
        zwei.unroute('**/verwaltung/hausbesuche')
        zwei.locator('#doku').get_by_role('button', name='Speichern', exact=True).click()
        zwei.locator('#doku [data-hb-stand]').get_by_text('Gespeichert', exact=True).wait_for()
        # Modul lehnt ab: sicher nichts geschrieben, gleich wieder offen mit Grund
        zwei.route('**/telefon/besuch-akte', lambda r: r.fulfill(status=403, content_type='application/json', body=json.dumps({'error': 'Recht fehlt.'})))
        zwei.locator('#doku').get_by_role('button', name='In die Akte', exact=True).click()
        zwei.locator('#doku').get_by_text('Noch nicht in der Akte. Recht fehlt.').wait_for()
        self.assertEqual(self.wert('SELECT stand FROM dokus')[0], 'offen')

    def test_dokumentation_geht_beim_weggehen_mit(self):
        self.basis()
        nr = self.wert(f"SELECT id FROM besuche WHERE rid = {self.rid['max']}")[0]
        pg = self.seite(f'{SEITE}?id={nr}', 390)
        pg.locator('#doku [name=anamnese]').fill('Noch nicht gespeichert')
        pg.locator('.hb-rechts').get_by_role('button', name='Besuch erledigt').click()          # sofort, vor dem Speichern beim Tippen
        pg.locator('.hb-rueck').wait_for()
        pg.goto(self.url + SEITE, wait_until='networkidle')
        pg.locator('#akte a', has_text='Mustermann').click()                      # „Noch nicht in der Akte“
        self.assertEqual(pg.locator('#doku [name=anamnese]').input_value(), 'Noch nicht gespeichert')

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
        self.assertIn('2. OG, Zi. 3', pg.locator('.vg-zeile', has_text='Probe, Kai').inner_text())

    def bild(self, pg, name):
        if os.environ.get('PRAXISHERZ_BILDER'):
            pg.screenshot(path=f"{os.environ['PRAXISHERZ_BILDER']}/{name}.png", full_page=True)

    def test_stammdaten(self):
        """Wohnform, Stockwerk, HZV-Vertrag, Heim und Benutzer: aufgeklappt nur, was zur Wahl gehört; am Besuch gleich bei der Adresse."""
        self.basis()
        verzeichnis = '/verwaltung/patienten'
        for breite, art in ((1440, 'pc'), (390, 'handy')):
            pg = self.seite(f'{verzeichnis}?id={self.rid["max"]}', breite)
            hzv, vertrag = pg.locator('input[name=versicherung][value=hzv]'), pg.locator('select[name="ang[hzv]"]')
            wahl = {w: pg.locator(f'label:has(> input[name=wohnform][value={w}])') for w in ('heim', 'haushalt')}
            self.assertEqual(vertrag.is_hidden(), breite > 760)                  # beim zweiten Mal steht der Vertrag schon da
            pg.locator('label', has=hzv).click()
            vertrag.select_option('aok')
            wahl['heim'].click()
            self.assertTrue(pg.locator('input[name="ang[stock]"]').is_hidden() and pg.locator('input[name="ang[h_stock]"]').is_visible())
            wahl['haushalt'].click()
            self.assertEqual(pg.locator('input[name="ang[stock]"]').input_value(), '3. OG' if breite > 760 else '4. OG')
            pg.locator('input[name="ang[stock]"]').fill('4')
            pg.locator('.zf-besuch > summary').click()
            self.assertTrue(pg.locator('input[name="ang[palliativ]"]').is_hidden())
            pg.get_by_label('Palliativpatient').check()
            self.assertTrue(pg.locator('input[name="ang[palliativ]"]').is_visible())
            self.bild(pg, f'gebaut-patient-{art}')
            pg.get_by_label('Palliativpatient').uncheck()
            pg.locator('#vz-haupt button.primary', has_text='Speichern').click()
            pg.wait_for_load_state('networkidle')
            self.assertEqual(self.wert(f"SELECT wohnform, stock, tuer, hzv, palliativ FROM angaben WHERE rid = {self.rid['max']}"), ('haushalt', '4. OG', 'links', 'aok', ''))
            pg.locator('.pk-vers', has_text='H').wait_for()                      # die Karte oben zeigt, was gespeichert ist

            pg = self.seite(f'{verzeichnis}?art=fest&id={self.rid["heim"]}', breite)
            ab = pg.locator('input[name=koop_ab]')
            if breite > 760:
                self.assertTrue(ab.is_hidden() and pg.locator('input[name=auskunft]').is_hidden())
                pg.get_by_label('Kooperationsvertrag mit unserer Praxis').check()
                pg.get_by_label('Wohnbereiche sind eigene Stationen').check()
                ab.fill('2026-01-01')
                pg.locator('input[name=kvb]').fill('2026-02-15')
                pg.locator('#heimdaten button.primary').click()
                pg.locator('#heimdaten .tag.ok', has_text='Vertrag gilt').wait_for()
            self.assertIn('2. OG', pg.locator('body').inner_text())
            self.bild(pg, f'gebaut-heim-{art}')

            pg = self.seite(f'/verwaltung/benutzer/{self.rid["doc"]}', breite)
            self.assertTrue(pg.locator('input[name="hb[palli_kvb]"]').is_visible() and pg.locator('input[name="hb[naepa]"]').is_hidden())
            self.bild(pg, f'gebaut-benutzer-arzt-{art}')
            pg.locator('label:has(> input[name="hb[rolle]"][value=naepa])').click()
            self.assertTrue(pg.locator('input[name="hb[palli_kvb]"]').is_hidden() and pg.locator('input[name="hb[naepa]"]').is_visible())
            self.bild(pg, f'gebaut-benutzer-naepa-{art}')

    def test_besuch_bestellt_und_besucht(self):
        self.basis()
        for breite, art in ((1440, 'pc'), (390, 'handy')):
            pg = self.seite(SEITE, breite)
            pg.locator('.vg-zeile', has_text='Mustermann, Max').locator('a.vg-zeile-kopf').click()
            pg.wait_for_load_state('networkidle')
            self.assertEqual(pg.locator('.hb-platz').inner_text(), '3. OG, Tür links')
            bestellt = pg.locator('#hb-form input[name=bestellt]')
            if breite > 760:
                self.assertTrue(bestellt.is_hidden())
                self.assertTrue(pg.locator('input[name=von][value^="mfa:"]').is_checked())          # die angemeldete Person
                pg.locator('#hb-form label.vg-chip', has_text='Dringend').click()
                self.assertTrue(bestellt.is_visible() and bestellt.input_value())
                with pg.expect_response(lambda r: r.request.method == 'POST'):
                    pg.locator('#hb-form label.vg-chip', has_text='Dr. Beispiel').click()
                pg.locator('[data-hb-stand]', has_text='Gespeichert').wait_for()
                pg.wait_for_timeout(1500)
                self.assertEqual(self.wert(f"SELECT dringend > 0, von FROM besuche WHERE rid = {self.rid['max']}"), (1, f'arzt:{self.rid["doc"]}'))
            self.bild(pg, f'gebaut-besuch-{art}')
        for name in ('ändern', 'Stockwerk und Tür'):
            pg.locator('.hb-platzform summary', has_text=name).first.wait_for()
        pg.locator('.hb-platzform summary').click()
        pg.locator('.hb-platzform input[name="ang[tuer]"]').fill('rechts')
        pg.locator('.hb-platzform button').click()
        pg.locator('.hb-platz', has_text='Tür rechts').wait_for()
        pg.goto(self.url + SEITE, wait_until='networkidle')
        self.bild(pg, 'gebaut-liste-handy')
        pg.locator('.vg-zeile', has_text='Mustermann, Max').get_by_role('button', name='Erledigt').click()
        pg.locator('.hb-rueck').get_by_text('Besuch erledigt.').wait_for()
        self.assertEqual(self.wert(f"SELECT von FROM besuche WHERE rid = {self.rid['max']}")[0], f'arzt:{self.rid["doc"]}')
        nr = self.wert(f"SELECT id FROM besuche WHERE rid = {self.rid['max']}")[0]
        for breite, art in ((390, 'handy'), (1440, 'pc')):
            pg = self.seite(f'{SEITE}?id={nr}&ansicht=erledigt', breite)
            self.assertIn('von Dr. Beispiel', pg.locator('.hb-besuch').inner_text())
            pg.locator('summary', has_text='Person oder Uhrzeit ändern').click()
            self.bild(pg, f'gebaut-erledigt-{art}')

    def test_ziffern(self):
        self.basis(HB_ZIFFERN='1', HB_UHR='19:30')
        nr = {n: self.wert(f"SELECT id FROM besuche WHERE rid = {self.rid[n]} AND stand = 'offen'")[0] for n in ('erika', 'udo', 'max', 'ina', 'ohne')}
        pg = self.seite(f"{SEITE}?id={nr['erika']}")                              # ausgeschaltet geliefert: nichts davon
        self.assertEqual(pg.locator('.zf').count() + pg.locator('a[href*="ansicht=ziffern"]').count(), 0)
        kopf = pg.context
        kopf.add_cookies([{'name': 'als', 'value': 'admin', 'url': self.url}])
        pg.goto(f'{self.url}{SEITE}?ansicht=einstellungen', wait_until='networkidle')
        karte = pg.locator('#ziffern-einst')
        for text in ('Der Arzt entscheidet', 'schickt nichts an eine Abrechnung', 'Stand der Regeln: gültig ab'):
            self.assertIn(text, karte.inner_text())
        self.assertFalse(karte.locator('input[name=an]').is_checked())
        karte.locator('input[name=an]').check()
        self.bild(pg, 'gebaut-ziffern-einstellung')
        karte.get_by_role('button', name='Speichern').click()
        pg.get_by_text('Eingeschaltet.').wait_for()
        kopf.clear_cookies()

        def klick(k):
            with pg.expect_response(lambda r: r.request.method == 'POST') as a:
                k.click()
            self.assertEqual(a.value.status, 200, a.value.text())
            pg.locator('.zf:not([aria-busy]), .zf-tour:not([aria-busy])').first.wait_for()
        pg = self.seite(f"{SEITE}?id={nr['erika']}")
        zf = pg.locator('#ziffern')
        klick(zf.get_by_role('button', name='Dr. Beispiel'))
        reihe = zf.locator('button.zf-z[aria-checked=true]', has_text='01415')
        reihe.wait_for()
        self.bild(pg, 'gebaut-ziffern-pc')
        klick(reihe)
        aus = zf.locator('button[data-zf-an="01415"]')
        self.assertEqual((aus.get_attribute('aria-checked'), pg.evaluate('document.activeElement.dataset.zfAn')), ('false', '01415'))          # Fokus bleibt auf der Zeile
        klick(aus)
        zf.locator('summary[aria-label="Angaben zum Besuch"]').click()
        self.bild(pg, 'gebaut-ziffern-angaben')
        klick(zf.locator('.zf-ang', has_text='Unverzüglich gefahren').get_by_role('button', name='Nein'))
        self.assertTrue(zf.locator('.zf-angaben').is_visible())                   # bleibt aufgeklappt
        klick(zf.locator('.zf-ang', has_text='Unverzüglich gefahren').get_by_role('button', name='Nein'))
        kopie = zf.locator('[data-copy]').first
        self.assertIn('01415', kopie.get_attribute('data-copy'))
        with pg.expect_response(lambda r: r.request.method == 'POST'):            # Berichtigung am Besuch zieht die Karte nach, ohne neu zu laden
            pg.locator('#hb-form label.vg-chip', has_text='Dringend').click()
        zf.locator('.zf-f.rot').wait_for(state='detached')
        with pg.expect_response(lambda r: r.request.method == 'POST'):
            pg.locator('#hb-form label.vg-chip', has_text='Dringend').click()
        zf.locator('.zf-f.rot').wait_for()
        for n in ('erika', 'udo', 'max', 'ina', 'ohne'):
            pg.goto(f'{self.url}{SEITE}?id={nr[n]}', wait_until='networkidle')
            pg.get_by_role('button', name='Besuch erledigt').click()
            pg.locator('.hb-rueck .zf-leiste').wait_for()
        for n in ('udo', 'ina', 'ohne'):
            self.bild(self.seite(f'{SEITE}?id={nr[n]}&ansicht=erledigt'), f'gebaut-ziffern-{n}')
        # Versicherung fehlt: ein Tipp, dann rechnet es
        pg = self.seite(f"{SEITE}?id={nr['ohne']}&ansicht=erledigt", 390)
        zf = pg.locator('#ziffern')
        klick(zf.get_by_role('button', name='Gesetzlich', exact=True))
        zf.locator('button.zf-z[aria-checked=true]').first.wait_for()
        self.eine_zeile(pg, '#ziffern .zf-wer')
        self.eine_zeile(self.seite(f"{SEITE}?id={nr['ohne']}&ansicht=erledigt", 360), '#ziffern .zf-wer')
        self.assertGreaterEqual(zf.locator('button.zf-z').first.bounding_box()['height'], 44)
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0)
        self.assertEqual(pg.locator('.zf-ein').evaluate('k => getComputedStyle(k).filter'), 'none')          # nach dem Tipp nicht grau, als wäre er gesperrt
        self.bild(pg, 'gebaut-ziffern-handy')
        # Liste für die Anmeldung
        for breite, art in ((390, 'handy'), (1440, 'pc')):
            pg = self.seite(f'{SEITE}?ansicht=ziffern', breite)
            if breite < 760:
                self.assertEqual(pg.locator('.zf-akte').count(), 5)
                z = pg.locator('.zf-akte', has_text='Musterfrau, Erika')
                klick(z.get_by_role('checkbox'))
                self.assertEqual(z.get_by_role('checkbox').get_attribute('aria-checked'), 'true')
                # Am anderen Gerät inzwischen geändert: nicht abhaken, sondern den neuen Stand zeigen
                with contextlib.closing(sqlite3.connect(self.db)) as db:
                    db.execute('INSERT INTO ziffern (besuch, wahl) VALUES (?, ?) ON CONFLICT (besuch) DO UPDATE SET wahl = excluded.wahl', (nr['max'], '{"an": {"01410": 0}}'))
                    db.commit()
                z = pg.locator('.zf-akte', has_text='Mustermann, Max')
                self.assertIn('01410', z.inner_text())
                z.get_by_role('checkbox').click()
                pg.get_by_text('Der Vorschlag hat sich inzwischen geändert.').wait_for()
                self.assertNotIn('01410', z.inner_text())
                self.assertEqual(z.get_by_role('checkbox').get_attribute('aria-checked'), 'false')
                with contextlib.closing(sqlite3.connect(self.db)) as db:
                    db.execute("UPDATE ziffern SET wahl = '{}' WHERE besuch = ?", (nr['max'],))
                    db.commit()
                pg.reload(wait_until='networkidle')
            self.assertEqual(pg.locator('#tour h2 .badge').inner_text(), '4')
            self.bild(pg, f'gebaut-tour-{art}')
        # Danach geändert: Haken weg, Wortlaut zum Vergleichen
        pg = self.seite(f"{SEITE}?id={nr['erika']}&ansicht=erledigt")
        klick(pg.locator('#ziffern button[data-zf-an="01415"]'))
        self.assertIn('Schon eingetragen war: 01415', pg.locator('#ziffern').inner_text())
        # Palliativ im Heim mit Vertrag: zwei Wege, die sich im Quartal ausschließen; vorgewählt ist keiner
        with contextlib.closing(sqlite3.connect(self.db)) as db:
            db.execute("UPDATE angaben SET palliativ = (SELECT date(besucht, 'unixepoch') FROM besuche WHERE id = ?), anlage30 = 1 WHERE rid = ?",
                       (nr['erika'], self.rid['erika']))
            db.execute('UPDATE besuche SET dringend = 0 WHERE id = ?', (nr['erika'],))
            db.commit()
        for breite, art in ((390, 'handy'), (1440, 'pc')):
            pg = self.seite(f"{SEITE}?id={nr['erika']}&ansicht=erledigt", breite)
            if breite < 760:
                klick(pg.locator('#ziffern .zf-fehlt').get_by_role('button', name='45', exact=True))
            self.assertEqual(pg.locator('#ziffern .zf-weg').count(), 2)
            self.bild(pg, f'gebaut-ziffern-wege-{art}')
        klick(pg.locator('#ziffern .zf-weg').first)
        self.assertEqual(pg.locator('#ziffern .zf-weg').count(), 0)
        klick(pg.get_by_role('button', name='Anderen Weg wählen'))
        self.assertEqual(pg.locator('#ziffern .zf-weg').count(), 2)
        # Ohne Skript geht dasselbe mit Neuladen; nirgends sonst steht eine Ziffer
        for pfad in ('/', f'{SEITE}/druck', SEITE):
            pg = self.seite(pfad)
            self.assertNotRegex(pg.locator('main, body').first.inner_text(), r'014(1[0-8])|Punkte')

    def eine_zeile(self, pg, wo):
        """„Besucht von“ am Handy: alle Namen nebeneinander, keiner umgebrochen, die gewählte Person sichtbar."""
        lage = pg.locator(wo).evaluate("""e => [...e.children].map(k => { const r = k.getBoundingClientRect();
          return { y: Math.round(r.top), h: r.height, links: r.left, rechts: r.right, an: k.classList.contains('on') }; })""")
        self.assertGreaterEqual(len(lage), 4)
        self.assertEqual(len({k['y'] for k in lage}), 1, lage)
        self.assertLess(max(k['h'] for k in lage), 52, lage)
        for k in lage:
            if k['an']:
                self.assertTrue(k['links'] >= 0 and k['rechts'] <= pg.viewport_size['width'], lage)

    def test_qualifikationen_aus_der_personalakte(self):
        self.basis(HB_PERSONAL='1')
        ordner = pathlib.Path(self.db).parent / 'spool/personal'
        ordner.mkdir()
        leer = {'naepa': '', 'verah': '', 'tele': '', 'geri': False, 'palli_zusatz': False, 'palli_kvb': '', 'kurs40': False}
        datei = ordner / 'qualifikationen.json'
        datei.write_text(json.dumps({'format': 1, 'stand': '2027-01-01T08:00:00', 'personen': [{**leer, 'login': 'beispiel', 'art': 'arzt', 'kurs40': True}]}), encoding='utf-8')
        for breite, art in ((1440, 'pc'), (390, 'handy')):
            pg = self.seite(f'/verwaltung/benutzer/{self.rid["doc"]}', breite)
            karte = pg.locator('.zf-akte-quali')
            for wort in ('40-Stunden-Kurs Palliativmedizin (HZV)', 'gilt nicht mehr', 'Zusatzbezeichnung Palliativmedizin'):
                self.assertIn(wort, karte.inner_text())
            self.assertEqual(karte.get_by_role('link', name='In der Personalakte ändern').get_attribute('href'), '/personal/team?konto=beispiel')
            self.assertEqual(pg.locator('[name^="hb["]').count(), 0)
            self.bild(pg, f'gebaut-benutzer-akte-{art}')
        datei.unlink()                                                             # Modul entfernt: wieder von Hand
        pg = self.seite(f'/verwaltung/benutzer/{self.rid["doc"]}')
        self.assertTrue(pg.get_by_label('Zusatzbezeichnung Palliativmedizin').is_checked())
        pg.locator('label:has(> input[name="hb[rolle]"][value=naepa])').click()
        pg.locator('.zf-team').wait_for()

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

    def test_ausdrucke_aus_t2med(self):
        """Drucker „Hausbesuch“: am Besuch sehen, lesen, nicht Erkanntes mit der Suche zuordnen, am Besuch zuordnen, lösen, löschen."""
        self.basis(HB_DRUCKE='1')
        pg = self.seite(SEITE)
        pg.locator('.bd-kasten', has_text='Noch keinem Patienten zugeordnet').get_by_role('link', name='Zuordnen').click()
        pg.locator('.hb-liste .vg-zeile').nth(1).wait_for()
        self.assertEqual(pg.locator('.hb-liste .vg-zeile').count(), 2)
        self.assertFalse(pg.get_by_role('button', name='Zuordnen', exact=True).is_visible())      # erst wählen
        pg.wait_for_function('() => document.querySelector(".bd-vorschau img").naturalWidth === 1240')
        pg.locator('.bd-wohin label', has_text='Medikationsplan').click()
        pg.fill('#bd-suche', 'Beispiel')
        pg.get_by_role('button', name='Beispiel, Ina').or_(pg.get_by_role('option', name='Beispiel, Ina')).or_(pg.locator('.bd-wohin li', has_text='Ina')).first.click()
        self.assertIn('Ina', pg.locator('[data-bd-gewaehlt]').inner_text())
        self.assertNotIn('Ina', pg.url)
        pg.get_by_role('button', name='Zuordnen', exact=True).click()
        pg.get_by_text('Zugeordnet.').wait_for()
        self.assertEqual(self.wert(f"SELECT COUNT(*) FROM drucke WHERE rid = {self.rid['ina']}")[0], 1)
        # Am Besuch: der zweite gehört Udo
        for breite in (1440, 390):
            nr = self.wert(f"SELECT id FROM besuche WHERE rid = {self.rid['erika']}")[0]
            pg = self.seite(f'{SEITE}?id={nr}', breite)
            oben = pg.evaluate("() => ['#ausdrucke', '#doku'].map((x) => document.querySelector(x).getBoundingClientRect().top + scrollY)")
            self.assertLess(oben[0], oben[1], 'vor der Dokumentation')
            self.assertLess(oben[0], 900, 'ohne langes Wischen zu finden')
            text = pg.locator('#ausdrucke').inner_text()
            for wort in ('Medikationsplan', 'Impfungen', 'älter als 3 Monate', 'Ausdruck vom'):
                self.assertIn(wort, text)
            for wort in ('aktueller Plan', 'Impfstatus'):
                self.assertNotIn(wort, text)
            pg.locator('a.bd-zeile', has_text='Medikationsplan').click()
            pg.wait_for_function('() => [...document.querySelectorAll(".bd-blaetter img")].every((i) => i.complete && i.naturalWidth === 1240)')
            self.assertIn('Musterfrau, Erika', pg.locator('.bd-oben').inner_text())
            self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), breite)
            pg.locator('label', has_text='Größer').click()
            self.assertAlmostEqual(pg.locator('.bd-blaetter img').first.bounding_box()['width'], 1600 if breite > 760 else 945, delta=20)
            pg.locator('label', has_text='Kleiner').click()
            pg.locator('label', has_text='Größer').wait_for()
            pg.get_by_role('link', name='Zurück').click()
            pg.locator('#ausdrucke').wait_for()
        pg = self.seite(f"/verwaltung/patienten?ansicht=uebersicht&id={self.rid['erika']}")
        self.assertGreaterEqual(pg.locator('#ausdrucke').evaluate('(e) => parseFloat(getComputedStyle(e).marginTop)'), 14)
        # Querformat braucht am Handy mehr Vergrößerung
        nr = self.wert(f"SELECT id FROM besuche WHERE rid = {self.rid['max']}")[0]
        pg = self.seite(f'{SEITE}?id={nr}', 390)
        pg.locator('a.bd-zeile', has_text='Medikationsplan').click()
        pg.locator('label', has_text='Größer').click()
        self.assertGreater(pg.locator('.bd-blaetter .quer img').bounding_box()['width'], 1200)
        # Tablet hoch: Suche und Vorschau brauchen Platz
        pg = self.seite(SEITE + '?ansicht=ausdrucke', 768)
        pg.locator('.hb-liste .vg-zeile a').first.click()
        pg.locator('.bd-vorschau img').wait_for()
        self.assertGreater(pg.locator('#bd-suche').bounding_box()['width'], 300)
        self.assertGreater(pg.locator('.bd-vorschau img').bounding_box()['width'], 400)
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), 768)
        nr = self.wert(f"SELECT id FROM besuche WHERE rid = {self.rid['udo']}")[0]
        pg = self.seite(f'{SEITE}?id={nr}')
        pg.locator('.bd-wartet summary').click()
        pg.get_by_role('button', name='Udo Beispielmann zuordnen').click()
        pg.locator('.bd-wartet').get_by_text('Wirklich zuordnen?').wait_for()          # fragt nach
        self.assertEqual(self.wert('SELECT COUNT(*) FROM drucke WHERE rid = 0')[0], 1)
        pg.locator('.bd-wartet').get_by_role('button', name='Ja').first.click()
        pg.locator('a.bd-zeile', has_text='Sonstiges').wait_for()
        self.assertEqual(self.wert('SELECT COUNT(*) FROM drucke WHERE rid = 0')[0], 0)
        pg.get_by_role('button', name='Falscher Patient?').click()
        pg.locator('.bd-wohin', has_text='Zu wem gehört das?').locator('#bd-suche').wait_for()
        pg.get_by_text('Zuordnung gelöst.').wait_for()
        self.assertEqual(self.wert('SELECT COUNT(*) FROM drucke WHERE rid = 0')[0], 1)
        pg = self.seite(SEITE + '?ansicht=ausdrucke')
        weg = pg.get_by_role('button', name='Ausdruck löschen')
        weg.click()
        self.assertEqual(self.wert('SELECT COUNT(*) FROM drucke')[0], 5)
        pg.locator('.bd-wohin').get_by_text('Ausdruck löschen?').wait_for()
        pg.get_by_role('button', name='Ja, löschen').click()
        pg.wait_for_load_state('networkidle')
        self.assertEqual(self.wert('SELECT COUNT(*) FROM drucke')[0], 4)


if __name__ == '__main__':
    unittest.main()
