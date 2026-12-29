"""Übersicht des Patienten im echten Browser (Chromium über Playwright) gegen die Vorschau mit erfundenen Daten: Offenes und Zuletzt aus den Modulen,
Notiz und Aufgabe ohne neues Laden, Rückgängig, Handy ohne seitliches Rollen; der Patient nie in einer Adresse oder im Speicher des Browsers.
Aufruf: python3 -B -m unittest -v tests/browser/test_patient_uebersicht.py"""
import contextlib
import hashlib
import json
import os
import pathlib
import re
import shutil
import socket
import sqlite3
import subprocess
import sys
import tempfile
import time
import unittest
from urllib.parse import parse_qs, urlsplit

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from adressen import ohne_zufall  # noqa: E402

try:
    from playwright.sync_api import sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class PatientUebersicht(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-ueb-')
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

    def oeffnen(self, breite=1440, hoehe=1000):
        pg = self.browser.new_page(viewport={'width': breite, 'height': hoehe})
        self.addCleanup(pg.close)
        self.fehler, self.adressen, self.gesendet = [], [], []
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.on('console', lambda m: self.fehler.append(m.text) if m.type == 'error' and 'Content Security' in m.text else None)
        pg.on('request', lambda r: self.adressen.append(r.url))
        pg.on('request', lambda r: self.gesendet.append(r.post_data or '') if r.method == 'POST' and 'karte' in r.url else None)
        pg.goto(f'{self.url}/verwaltung/patienten?id={self.rid}&ansicht=uebersicht')
        pg.locator('.pu-zuletzt .pu-liste li').first.wait_for()
        pg.locator('.pu-offen .pu-liste li').first.wait_for()
        pg.wait_for_timeout(600)
        self.bild(pg, f'uebersicht-{breite}')
        return pg

    @staticmethod
    def bild(pg, name):
        if os.environ.get('PH_BILDER'):
            pg.screenshot(path=f"{os.environ['PH_BILDER']}/{name}.png", full_page=True)

    def fertig(self, pg):
        self.assertEqual(self.fehler, [])
        self.assertFalse([a for a in map(ohne_zufall, self.adressen) if any(w in a for w in ('ustermann', '4711', '1970'))], 'Angaben zum Patienten in einer Adresse')
        speicher = pg.evaluate('JSON.stringify([Object.assign({}, localStorage), Object.assign({}, sessionStorage)])')
        for wort in ('Hört schlecht', 'Rezept', 'Überweisung', 'bereitlegen'):
            self.assertNotIn(wort, speicher)

    def test_ueberblick(self):
        for breite in (1440, 1100, 390):
            pg = self.oeffnen(breite)
            self.assertEqual(pg.locator('.pu-karte, #pu-karte').count(), 1)
            self.assertEqual(int(pg.locator('.pu-zahl').inner_text()), pg.locator('.pu-offen .pu-liste li').count())
            self.assertIn('Am Telefon', pg.locator('.pu-anruf').inner_text())
            self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0)
            oben = [pg.locator(f'.pu-{t}').bounding_box() for t in ('offen', 'notiz', 'zuletzt')]
            if breite == 390:
                self.assertTrue(oben[0]['y'] < oben[1]['y'] < oben[2]['y'], 'am Handy: Offen, Notiz, Zuletzt')
            if breite == 1440:
                self.assertTrue(oben[0]['x'] < oben[2]['x'] < oben[1]['x'] and oben[0]['y'] == oben[1]['y'], 'drei Spalten')
            # alles nur einmal je Modul gefragt (dazu die leise Nachfrage nach dem Anruf)
            self.assertEqual(len([g for g in self.gesendet if 'umfang' in g and '"uebersicht"' in g]), 6)
            self.fertig(pg)

    def test_zuletzt_filtern(self):
        pg = self.oeffnen()
        liste = pg.locator('.pu-zuletzt .pu-liste li')
        self.assertEqual(liste.count(), 8)
        pg.locator('.pu-zuletzt .pu-mehr').click()
        self.assertGreater(liste.count(), 8)
        pg.locator('.pu-zuletzt .vg-chip', has_text='Anrufe').click()
        self.assertTrue(all('Anruf' in t for t in liste.all_inner_texts()))
        self.assertEqual(pg.locator('.pu-zuletzt .pu-liste div.pu-z').count(), 4, 'Kurzzeilen ohne Link')
        self.fertig(pg)

    def test_alle_module(self):
        """Jedes Modul liefert Offenes und Verlauf: eigene Filterblase, nichts doppelt, jeder Link öffnet genau diesen Vorgang."""
        pg = self.oeffnen()
        offen = ' | '.join(pg.locator('.pu-offen .pu-liste li').all_inner_texts())
        for wort in ('Sono Abdomen', 'Krankenhausbrief', 'ausgefüllt', 'Patientenaufklärung', 'Rechnung', 'Befund fehlt'):
            self.assertIn(wort, offen)
        blasen = pg.locator('.pu-zuletzt .vg-chip')
        for name, wort in (('Sono', 'Sono Schilddrüse'), ('Dokumente', 'Facharztbrief Kardiologie'), ('Fragebögen', 'Aufnahmebogen'), ('Unterschriften', 'Datenschutz'),
                           ('Rechnungen', 'Rechnung 84,20 €'), ('Anrufe', 'Anruf'), ('Anliegen', '')):
            blasen.filter(has_text=name).click()
            self.assertIn(wort, ' | '.join(pg.locator('.pu-zuletzt .pu-liste li').all_inner_texts()), name)
        blasen.first.click()
        while pg.locator('.pu-zuletzt .pu-mehr').is_visible():
            pg.locator('.pu-zuletzt .pu-mehr').click()
        zeilen = pg.locator('.pu-offen .pu-liste li, .pu-zuletzt .pu-liste li').all_inner_texts()
        self.assertEqual(len(zeilen), len(set(zeilen)), 'nichts doppelt')
        self.bild(pg, 'uebersicht-alles')
        ziele = {a.split('?')[0].split('#')[0]: a for a in pg.eval_on_selector_all('.pu-offen a.pu-z, .pu-zuletzt a.pu-z', 'l => l.map((a) => a.getAttribute("href"))')}
        self.assertEqual({z.split('/')[1] for z in ziele}, {'telefon', 'sono', 'dokumente', 'fragebogen', 'signatur', 'kasse'})
        self.fertig(pg)
        for z in ziele.values():
            if '/ansehen/' in z:
                continue
            antwort = pg.goto(self.url + z)
            self.assertEqual(antwort.status, 200, z)
            if 'tag=' in z:
                self.assertEqual(pg.locator('#vg-date').input_value(), z.split('tag=')[1])

    def test_datenschutz_aus_dem_fragebogen(self):
        """Ohne Attrappen: Unterschrift im Fragebogen neuer als die am Pad; „Ansehen“ öffnet den Bogen; der Widerruf gilt in beiden Modulen."""
        signatur = next(pathlib.Path(f'{self.tmp}/module/signatur').glob('*.*q*l*'), None) or next(pathlib.Path(f'{self.tmp}/module/signatur').glob('*.db'))
        dbs = [f'{self.tmp}/module/fragebogen/fragebogen.db', str(signatur)]
        jetzt = int(time.time())
        with contextlib.closing(sqlite3.connect(dbs[0])) as db:
            db.execute('INSERT INTO datenschutz (einladung, nummer_hash, unterschrieben) VALUES (?, ?, ?)', ('V' * 22, hashlib.sha256(b'nummer|4711').hexdigest(), jetzt - 86400))
            db.commit()
        with contextlib.closing(sqlite3.connect(dbs[1])) as db:
            vorher = db.execute('SELECT vorgang_id, bis FROM einwilligungen').fetchall()
        pg = self.oeffnen()
        karte = pg.locator('.patient-karte').first
        kachel = karte.locator('[data-pk-kachel="frage-datenschutz"]')
        kachel.click()
        zeile = karte.locator('[data-pk-frage="datenschutz"]')
        self.assertEqual(zeile.locator('.tag').inner_text(), 'Ja')
        self.assertIn('aus dem Fragebogen', zeile.inner_text())
        self.assertIn('Gültig bis', zeile.inner_text())
        self.assertEqual(zeile.get_by_role('link', name='Ansehen').get_attribute('href'), '/fragebogen/pdf/' + 'V' * 22)
        self.bild(pg, 'uebersicht-datenschutz')
        zeile.get_by_role('button', name='Widerrufen').click()
        zeile.locator('.loeschen-frage button').first.click()
        karte.locator('[data-pk-kachel="frage-datenschutz"].warn').wait_for()
        if not zeile.is_visible():          # das Band ist zur nächsten offenen Abfrage gesprungen
            kachel.click()
        self.assertEqual(zeile.locator('.tag').inner_text(), 'Offen')
        self.assertIn('Widerrufen am', zeile.inner_text())
        with contextlib.closing(sqlite3.connect(dbs[1])) as db:
            self.assertGreater(db.execute('SELECT COUNT(*) FROM einwilligungen WHERE widerrufen > 0').fetchone()[0], 0)
            db.execute('UPDATE einwilligungen SET widerrufen = 0')         # für die anderen Tests zurück
            db.executemany('UPDATE einwilligungen SET bis = ? WHERE vorgang_id = ?', [(b, v) for v, b in vorher])
            db.commit()
        with contextlib.closing(sqlite3.connect(dbs[0])) as db:
            db.execute('DELETE FROM datenschutz')
            db.commit()
        self.fertig(pg)

    def test_notiz(self):
        pg = self.oeffnen()
        form = pg.locator('.pu-form')
        self.assertFalse(pg.get_by_text('Für wen?').is_visible())
        self.assertTrue(form.get_by_role('button', name='Speichern').is_disabled())
        form.locator('textarea').fill('Kommt mit <b>Rollstuhl</b>')
        form.get_by_role('button', name='Speichern').dblclick()
        pg.locator('.pu-n', has_text='Kommt mit <b>Rollstuhl</b>').wait_for()
        self.assertEqual(pg.locator('.pu-n').count(), 2)
        self.bild(pg, 'uebersicht-notiz')
        form.get_by_role('button', name='Rückgängig').click()
        pg.locator('.pu-n', has_text='Rollstuhl').wait_for(state='detached')
        self.assertEqual(form.locator('textarea').input_value(), 'Kommt mit <b>Rollstuhl</b>', 'der Text ist wieder da')
        weg = pg.locator('.pu-n .rot').first
        weg.click()
        self.assertEqual(pg.locator('.pu-n').count(), 1, 'erst fragen')
        self.fertig(pg)

    def test_aufgabe(self):
        pg = self.oeffnen()
        form, offen = pg.locator('.pu-form'), pg.locator('.pu-offen .pu-liste li')
        vorher = offen.count()
        form.locator('textarea').fill('Rezept bereitlegen')
        form.locator('.vg-chip', has_text='heute').click()
        self.assertTrue(pg.get_by_text('Für wen?').is_visible())
        self.bild(pg, 'uebersicht-aufgabe')
        form.get_by_role('button', name='Speichern').dblclick()
        pg.locator('.pu-offen li', has_text='Rezept bereitlegen').wait_for()
        self.assertEqual(offen.count(), vorher + 1)
        self.assertEqual(int(pg.locator('.pu-zahl').inner_text()), vorher + 1)
        form.get_by_role('button', name='Rückgängig').click()
        pg.locator('.pu-offen li', has_text='Rezept bereitlegen').wait_for(state='detached')
        self.assertEqual(offen.count(), vorher)
        self.fertig(pg)

    def test_art_mit_einem_tipp(self):
        """Art antippen genügt: heute, unter „Anliegen“ einsortiert; „nur Notiz“ nimmt die Art wieder weg."""
        for breite in (1440, 390):
            pg = self.oeffnen(breite)
            form = pg.locator('.pu-form')
            an = form.locator('.vg-chip.on')
            self.assertEqual(an.all_inner_texts()[0], 'nur Notiz', 'zuerst nur Notiz, keine Art')
            form.locator('textarea').fill('Ramipril 5 mg bereitlegen')
            form.locator('.vg-chip', has_text='Rezept').click()
            self.assertEqual([t.strip() for t in an.all_inner_texts()][:2], ['Rezept', 'heute'])
            form.locator('.vg-chip', has_text='nur Notiz').click()
            self.assertEqual(an.all_inner_texts()[0], 'nur Notiz')
            form.locator('.vg-chip', has_text='heute').click()
            self.assertEqual(an.all_inner_texts()[0], 'Sonstiges')
            form.locator('.vg-chip', has_text='Rezept').click()
            self.bild(pg, f'uebersicht-art-{breite}')
            self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0)
            form.get_by_role('button', name='Speichern').click()
            zeile = pg.locator('.pu-offen li', has_text='Ramipril 5 mg')
            zeile.wait_for()
            self.assertIn('Rezept für', form.locator('.rueck').inner_text())
            anliegen = self.browser.new_page(viewport={'width': 1440, 'height': 900})
            self.addCleanup(anliegen.close)
            anliegen.goto(self.url + zeile.locator('a').first.get_attribute('href'))
            self.assertIn('Rezept', anliegen.locator('.vg-zeile.aktiv').inner_text())
            form.get_by_role('button', name='Rückgängig').click()
            zeile.wait_for(state='detached')
            self.fertig(pg)

    def suche(self, pg, text):
        pg.keyboard.press('Control+k')
        pg.keyboard.type(text)

    def test_suche_in_der_leiste(self):
        """Strg+K, drei Buchstaben, Enter: Übersicht des Patienten – breite und schmale Leiste, Handy; Seiten bleiben gleich schnell zu finden."""
        for art, breite in (('breit', 1440), ('schmal', 1440), ('handy', 390)):
            with self.subTest(art):
                kontext = self.browser.new_context(viewport={'width': breite, 'height': 900})
                self.addCleanup(kontext.close)
                pg, adressen, koerper = kontext.new_page(), [], []
                pg.on('request', lambda r, a=adressen, k=koerper: (a.append(r.url), k.append(r.post_data or '') if '/patienten/suche' in r.url else None))
                pg.goto(f'{self.url}/telefon/')
                feld, liste = pg.locator('#menu-suche'), pg.locator('#menu-treffer')
                if art == 'schmal':
                    pg.locator('[data-leiste-klappen]').click()
                if art == 'handy':
                    pg.locator('[data-mnav-mehr]').click()
                    feld.click()
                    pg.keyboard.type('mustermann')
                else:
                    self.suche(pg, 'mustermann')
                treffer = liste.locator('a', has_text='Mustermann, Max')
                treffer.first.wait_for()
                self.assertIn('* 01.04.1970', treffer.first.inner_text())
                self.assertNotIn('4711', liste.inner_text())
                self.assertNotIn('030', liste.inner_text())
                self.assertLessEqual(liste.locator('a[href*="/verwaltung/patienten?id="]').count(), 6)
                kasten = liste.bounding_box()
                stelle = [kasten['x'] + kasten['width'] - 12, kasten['y'] + kasten['height'] / 2]
                oben = pg.evaluate("([x, y]) => !!document.elementFromPoint(x, y).closest('#menu-treffer')", stelle)
                self.assertTrue(oben, 'nichts von der Seite liegt über den Treffern')
                self.assertTrue(kasten['x'] >= 0 and kasten['x'] + kasten['width'] <= breite, 'ganz im Bild')
                self.bild(pg, f'suche-{art}')
                pg.keyboard.press('Enter')
                pg.wait_for_url(f'**/verwaltung/patienten?id={self.rid}&ansicht=uebersicht')
                self.assertEqual(koerper, ['{"q":"mustermann"}'], 'einmal gesucht, wenn schnell getippt wird')
                self.assertFalse([a for a in map(ohne_zufall, adressen) if 'mustermann' in a.lower() or '4711' in a or '1970' in a], 'Name nie in der Adresse')

    def test_suche_langsam_seite_und_enter(self):
        """Eine Seite öffnet sofort, auch wenn die Patienten noch laden; ein Name wartet mit Enter auf sie; alte Antworten zählen nicht."""
        pg = self.browser.new_page(viewport={'width': 1440, 'height': 900})
        self.addCleanup(pg.close)
        wartet = []
        pg.route('**/patienten/suche', lambda r: wartet.append(r))
        pg.goto(f'{self.url}/telefon/')
        liste = pg.locator('#menu-treffer')
        self.suche(pg, 'sicherung')
        self.assertIn('Sicherung', liste.locator('a').first.inner_text())
        pg.wait_for_timeout(300)
        wartet.pop().fulfill(json={'ok': True, 'treffer': [{'id': 9, 'name': 'Sicherung, Erika', 'geburt': '1960-02-03'}]})
        liste.locator('a', has_text='Erika').wait_for()
        self.assertNotIn('Erika', liste.locator('a').first.inner_text(), 'die Seite steht zuerst')
        pg.locator('#menu-suche').fill('')
        self.suche(pg, 'mus')
        pg.wait_for_timeout(300)
        alt = wartet.pop()
        pg.keyboard.type('termann')
        pg.wait_for_timeout(300)
        alt.fulfill(json={'ok': True, 'treffer': [{'id': 8, 'name': 'Musil, Alt', 'geburt': ''}]})
        pg.keyboard.press('Enter')
        pg.wait_for_timeout(200)
        self.assertTrue(pg.url.endswith('/telefon/'), 'Enter wartet auf die Patienten')
        self.assertNotIn('Musil', liste.inner_text())
        wartet.pop().fulfill(json={'ok': True, 'treffer': [{'id': self.rid, 'name': 'Mustermann, Max', 'geburt': '1970-04-01'}]})
        pg.wait_for_url(f'**/verwaltung/patienten?id={self.rid}&ansicht=uebersicht')

    def test_suche_gleicher_name(self):
        """Enter vor den Treffern öffnet bei mehreren gleichen Namen nichts ungesehen; ein Name, der nur mitten in einem Seitentitel steckt, steht zuerst."""
        pg = self.browser.new_page(viewport={'width': 1440, 'height': 900})
        self.addCleanup(pg.close)
        wartet = []
        pg.route('**/patienten/suche', lambda r: wartet.append(r))
        pg.goto(f'{self.url}/telefon/')
        liste = pg.locator('#menu-treffer')
        self.suche(pg, 'mustermann')
        pg.wait_for_timeout(300)
        pg.keyboard.press('Enter')
        zwei = [{'id': 8, 'name': 'Mustermann, Erika', 'geburt': '1960-02-03'}, {'id': self.rid, 'name': 'Mustermann, Max', 'geburt': '1970-04-01'}]
        wartet.pop().fulfill(json={'ok': True, 'treffer': zwei})
        liste.locator('a', has_text='Mustermann, Max').wait_for()
        pg.wait_for_timeout(300)
        self.assertTrue(pg.url.endswith('/telefon/'), 'zwei gleiche Namen: erst ansehen')
        pg.keyboard.press('ArrowDown')
        pg.keyboard.press('Enter')
        pg.wait_for_url(f'**/verwaltung/patienten?id={self.rid}&ansicht=uebersicht')
        pg.goto(f'{self.url}/telefon/')
        self.suche(pg, 'laub')
        self.assertIn('Urlaub', liste.inner_text())
        pg.wait_for_timeout(300)
        wartet.pop().fulfill(json={'ok': True, 'treffer': [{'id': 7, 'name': 'Laub, Tina', 'geburt': '1955-05-05'}]})
        liste.locator('a', has_text='Laub, Tina').wait_for()
        self.assertIn('Laub, Tina', liste.locator('a').first.inner_text())

    def test_modul_antwortet_nicht(self):
        pg = self.browser.new_page(viewport={'width': 1440, 'height': 900})
        self.addCleanup(pg.close)
        pg.route('**/sono/patient-karte', lambda r: r.fulfill(status=500, body='x'))
        pg.goto(f'{self.url}/verwaltung/patienten?id={self.rid}&ansicht=uebersicht')
        pg.locator('.pu-fehlt').wait_for()
        self.assertIn('Sono', pg.locator('.pu-fehlt').inner_text())
        self.assertGreater(pg.locator('.pu-offen .pu-liste li').count(), 0)

    def seite(self, *wege, breite=1440):
        """Übersicht mit eigenen Antworten: wege = (Muster, Funktion)."""
        pg = self.browser.new_page(viewport={'width': breite, 'height': 900})
        self.addCleanup(pg.close)
        for muster, f in wege:
            pg.route(muster, f)
        pg.goto(f'{self.url}/verwaltung/patienten?id={self.rid}&ansicht=uebersicht')
        return pg

    def geladen(self, pg):
        pg.locator('.pu-form .vg-chip').first.wait_for()
        pg.locator('.pu-offen .pu-liste li', has_text='Sono').first.wait_for()
        pg.wait_for_timeout(500)

    def aufgabe(self, pg, text, tag='heute'):
        form = pg.locator('.pu-form')
        form.locator('textarea').fill(text)
        # „morgen“ = nächster Praxistag; vor Wochenende und Feiertag steht dort „Mo, 28.12.“ (nicht auch „übermorgen“)
        muster = r'morgen|(Mo|Di|Mi|Do|Fr|Sa|So), \d\d\.\d\d\.' if tag == 'morgen' else tag
        form.locator('.vg-chip', has_text=re.compile(rf'^\s*({muster})\s*$')).first.click()
        form.get_by_role('button', name='Speichern').click()

    def zurueck(self, pg):
        pg.locator('.pu-form').get_by_role('button', name='Rückgängig').click()
        pg.locator('.pu-form', has_text='Zurückgenommen.').wait_for()

    def test_anruf_zu_ende_dann_aufgabe(self):
        """Nach dem Anruf lädt die Übersicht leise neu; eine danach gespeicherte Aufgabe steht trotzdem sofort da."""
        stand = {'aus': False, 'neu': 0}

        def telefon(r):
            daten = r.request.post_data or ''
            if '"nur"' in daten:
                stand['aus'] = True
                r.fulfill(json={'anruf': None})
            elif stand['aus'] and 'aktion' not in daten:
                stand['neu'] += 1
                r.fulfill(json=dict(r.fetch().json(), anruf=None))
            else:
                r.continue_()
        pg = self.seite(('**/telefon/patient-karte', telefon))
        self.geladen(pg)
        pg.locator('.pu-form textarea').fill('Nach dem An')
        pg.locator('.pu-anruf').wait_for(state='hidden')
        pg.wait_for_timeout(1500)
        self.assertEqual((stand['neu'], pg.locator('.pu-form textarea').input_value()), (1, 'Nach dem An'))
        zahl = int(pg.locator('.pu-zahl').inner_text())
        self.aufgabe(pg, 'Nach dem Anruf Rezept')
        pg.locator('.pu-offen li', has_text='Nach dem Anruf Rezept').wait_for(timeout=4000)
        self.assertEqual(int(pg.locator('.pu-zahl').inner_text()), zahl + 1)
        self.zurueck(pg)
        self.assertEqual(int(pg.locator('.pu-zahl').inner_text()), zahl)

    def test_telefon_antwortet_spaet(self):
        """Die Auswahl kommt dazu, ohne dass beim Tippen Text oder Cursor verloren gehen."""
        halt = []
        pg = self.seite(('**/telefon/patient-karte', lambda r: halt.append(r) if 'umfang' in (r.request.post_data or '') else r.continue_()))
        pg.locator('.pu-form textarea').click()
        pg.keyboard.type('Bitte zur')
        halt[0].continue_()
        pg.locator('.pu-form .vg-chip').first.wait_for()
        pg.keyboard.type('ückrufen')
        self.assertEqual(pg.locator('.pu-form textarea').input_value(), 'Bitte zurückrufen')
        self.assertIn('ansicht=uebersicht', pg.url)

    def test_telefon_faellt_aus(self):
        """Fällt das Telefon nach dem Anruf aus, bleiben Auswahl und Zeilen stehen; sobald es wieder antwortet, ist der Hinweis weg."""
        stand = {'aus': False}

        def telefon(r):
            daten = r.request.post_data or ''
            if '"nur"' in daten:
                stand['aus'] = not stand['aus']
                r.fulfill(json={'anruf': None})
            elif stand['aus']:
                r.fulfill(status=502, body='')
            else:
                r.continue_()
        pg = self.seite(('**/telefon/patient-karte', telefon))
        self.geladen(pg)
        zahl = pg.locator('.pu-zahl').inner_text()
        form = pg.locator('.pu-form')
        form.locator('textarea').fill('Rezept bis heute')
        form.locator('.vg-chip', has_text='heute').click()
        pg.locator('.pu-fehlt', has_text='Telefon').wait_for()
        self.assertTrue(form.get_by_text('Für wen?').is_visible())
        self.assertTrue(form.locator('.vg-chip', has_text='heute').locator('input').is_checked())
        self.assertEqual(pg.locator('.pu-zahl').inner_text(), zahl)
        pg.locator('.pu-fehlt').wait_for(state='detached', timeout=9000)
        self.assertEqual(form.locator('textarea').input_value(), 'Rezept bis heute')
        self.assertTrue(form.locator('.vg-chip', has_text='heute').locator('input').is_checked())

    def test_modul_langsam(self):
        """Ein hängendes Modul wird genannt und hält den Anruf nicht auf."""
        pg = self.seite(('**/sono/patient-karte', lambda r: None))
        pg.locator('.pu-laedt').wait_for(timeout=4000)
        self.assertEqual(pg.locator('.pu-laedt').inner_text(), 'Sono wird noch geladen …')
        self.assertIn('Am Telefon', pg.locator('.pu-anruf').inner_text(timeout=1500))
        pg.locator('.pu-fehlt', has_text='Sono').wait_for(timeout=10000)
        self.assertEqual(pg.locator('.pu-laedt').count(), 0)

    def test_unklar_gespeichert(self):
        """Die Antwort geht verloren: dieselbe Eingabe legt nichts doppelt an, eine geänderte ist etwas Neues."""
        def einmal(wort):
            weg = []

            def f(r):
                if wort in (r.request.post_data or '') and not weg:
                    weg.append(1)
                    r.fetch()
                    r.fulfill(status=502, body='')
                else:
                    r.continue_()
            return f
        pg = self.seite(('**/telefon/patient-karte', einmal('"aufgabe"')), ('**/patienten/karte', einmal('"notiz"')))
        self.geladen(pg)
        form, offen = pg.locator('.pu-form'), pg.locator('.pu-offen li')
        self.aufgabe(pg, 'Rezept Probe')
        form.get_by_text('Unklar').wait_for()
        self.aufgabe(pg, 'Rezept Muster', 'morgen')
        offen.filter(has_text='Rezept Muster').wait_for()
        self.assertEqual(offen.filter(has_text='Rezept Probe').count(), 1)
        form.locator('.vg-chip', has_text='nur Notiz').click()
        form.locator('textarea').fill('Zettel eins')
        form.get_by_role('button', name='Speichern').click()
        form.get_by_text('Unklar').wait_for()
        form.get_by_role('button', name='Speichern').click()
        pg.locator('.pu-n', has_text='Zettel eins').wait_for()
        self.assertEqual(pg.locator('.pu-n', has_text='Zettel eins').count(), 1, 'nichts doppelt')
        self.zurueck(pg)
        pg.locator('.pu-n', has_text='Zettel eins').wait_for(state='detached')

    def test_rueckgaengig_scheitert(self):
        for wieder in (True, False):
            weg = []

            def telefon(r, wieder=wieder, weg=weg):
                if 'aufgabe-zurueck' in (r.request.post_data or '') and (not weg or not wieder):
                    weg.append(1)
                    r.fulfill(status=502, body='')
                else:
                    r.continue_()
            pg = self.seite(('**/telefon/patient-karte', telefon))
            self.geladen(pg)
            self.aufgabe(pg, f'Probe zurück {wieder}')
            knopf, zeile = pg.locator('.pu-form').get_by_role('button', name='Rückgängig'), pg.locator('.pu-offen li', has_text=f'Probe zurück {wieder}')
            knopf.click()
            pg.get_by_text('Noch nicht zurückgenommen').wait_for()
            if wieder:
                knopf.click()
                zeile.wait_for(state='detached')
            else:
                pg.get_by_text('Rückgängig hat nicht geklappt. Die Aufgabe steht unter „Noch offen“').wait_for(timeout=15000)   # Zeit für „Rückgängig“: 10 s
                self.assertEqual((knopf.count(), zeile.count()), (0, 1))

    def test_viele_offen(self):
        def sono(r):
            j = r.fetch().json()
            if 'offen' in j:
                j['offen'] = [dict(j['offen'][0], titel=f'Untersuchung {i}', stufe='') for i in range(20)]
            r.fulfill(json=j)
        pg = self.seite(('**/sono/patient-karte', sono), breite=390)
        pg.locator('.pu-offen .pu-mehr').wait_for()
        pg.locator('.pu-laedt').wait_for(state='detached')
        pg.wait_for_timeout(500)
        zahl = int(pg.locator('.pu-zahl').inner_text())
        self.assertGreater(zahl, 20)
        self.assertEqual(pg.locator('.pu-offen .pu-liste li').count(), 8)
        self.assertLess(pg.locator('.pu-notiz').bounding_box()['y'], 1400)
        self.bild(pg, 'uebersicht-viele-390')
        pg.locator('.pu-offen .pu-mehr').click()
        self.assertEqual(pg.locator('.pu-offen .pu-liste li').count(), zahl)
        self.assertTrue(pg.evaluate("document.activeElement === document.querySelectorAll('.pu-offen .pu-liste li')[8].querySelector('a')"))

    def test_zurueck_zur_suche(self):
        pg = self.browser.new_page(viewport={'width': 1440, 'height': 900})
        self.addCleanup(pg.close)
        # Die Vorschau kennt nur die Übersicht: die Liste davor nachgestellt
        ziel = f'/verwaltung/patienten?id={self.rid}&amp;ansicht=uebersicht'

        def liste(r):
            if 'ansicht=' in r.request.url:
                r.continue_()
            else:
                r.fulfill(content_type='text/html', body=f'<a class="vz-zeile" href="{ziel}">x</a>')
        pg.route('**/verwaltung/patienten*', liste)
        pg.goto(f'{self.url}/verwaltung/patienten?q=muster')
        pg.locator('.vz-zeile').click()
        pg.wait_for_url('**ansicht=uebersicht')
        self.assertEqual(pg.locator('.pu-zurueck').get_attribute('href'), '/verwaltung/patienten')
        pg.locator('.pu-zurueck').click()
        pg.wait_for_url('**/verwaltung/patienten?q=muster')
        # ohne Liste davor: das Verzeichnis
        pg = self.seite(('**/verwaltung/patienten', liste))
        pg.locator('.pu-zurueck').click()
        pg.wait_for_url('**/verwaltung/patienten')

    def test_suche_beim_tippen(self):
        """Verzeichnis: Treffer schon beim Tippen, auch mit Namensteilen; der offene Eintrag bleibt, die letzte Eingabe zählt."""
        namen = ('Mustermann, Max', 'Musterfrau, Maria', 'Beispiel, Erika')
        fragen = []

        def seite(r):
            q = parse_qs(urlsplit(r.request.url).query).get('q', [''])[0]
            fragen.append(q)
            if q == 'm':
                time.sleep(0.6)   # langsame Antwort auf eine ältere Eingabe
            teile = q.lower().split()
            zeilen = ''.join(f'<a class="vz-zeile">{n}</a>' for n in namen if all(t in n.lower() for t in teile))
            r.fulfill(content_type='text/html', body='<!doctype html><body><section class="vz-liste"><form method="get" action="/verwaltung/patienten" class="vz-suche">'
                      f'<input type="hidden" name="filter" value="privat"><input type="search" name="q" value="{q}"></form>'
                      f'<div class="vg-chips"><a href="?q={q}">Alle</a></div><div class="vz-zeilen">{zeilen}</div></section>'
                      '<div class="vz-rechts"><input id="offen"></div><script src="/assets/core.js"></script></body>')
        pg = self.browser.new_page(viewport={'width': 1440, 'height': 900})
        self.addCleanup(pg.close)
        pg.route('**/verwaltung/patienten*', seite)
        pg.goto(f'{self.url}/verwaltung/patienten?filter=privat')
        pg.locator('#offen').fill('noch nicht gespeichert')
        feld = pg.locator('.vz-suche input[type=search]')
        feld.press_sequentially('mus ma', delay=30)
        pg.wait_for_url('**/verwaltung/patienten?filter=privat&q=mus+ma')
        self.assertEqual(pg.locator('.vz-zeile').all_inner_texts(), ['Mustermann, Max', 'Musterfrau, Maria'])
        self.assertEqual(pg.locator('.vg-chips a').get_attribute('href'), '?q=mus ma')
        self.assertEqual(pg.locator('#offen').input_value(), 'noch nicht gespeichert')
        self.assertTrue(feld.evaluate('e => e === document.activeElement'), 'weitertippen möglich')
        feld.fill('m')
        pg.wait_for_timeout(300)
        feld.fill('erika')
        pg.wait_for_url('**q=erika')
        pg.wait_for_timeout(700)
        self.assertEqual(pg.locator('.vz-zeile').all_inner_texts(), ['Beispiel, Erika'])
        feld.fill('')
        pg.wait_for_url('**/verwaltung/patienten?filter=privat')
        self.assertEqual(pg.locator('.vz-zeile').count(), 3)

    def test_weg_aus_dem_modul(self):
        for breite in (1440, 390):
            pg = self.browser.new_page(viewport={'width': breite, 'height': 900})
            self.addCleanup(pg.close)
            pg.goto(f'{self.url}/sono/?id=3')
            pg.locator('.pk-notiz').wait_for(state='attached')
            if not pg.locator('.pk-notiz').is_visible():         # am Handy hinter „+N“
                pg.locator('.pk-plus button').click()
            self.assertIn('Hört schlecht', pg.locator('.pk-notiz').inner_text())
            self.bild(pg, f'karte-{breite}')
            pg.locator('[data-pk-kachel="uebersicht"]').click()
            pg.wait_for_url(f'**/verwaltung/patienten?id={self.rid}&ansicht=uebersicht')
            self.assertEqual(pg.locator('[data-pk-kachel="uebersicht"], .pk-notiz').count(), 0, 'auf der Übersicht kein Knopf zu sich selbst')

    def test_merkmal(self):
        """Merkmal eines Moduls (hier vom Telefon nachgestellt): Zeile über den Spalten, Schritt ohne neues Laden, fremde Links nie, nichts bleibt im Browser."""
        schritte = []

        def antwort(route):
            daten = json.loads(route.request.post_data or '{}')
            if daten.get('nur'):
                route.continue_()
                return
            nein = daten.get('aktion') == 'dmp-nein'
            if daten.get('aktion'):
                schritte.append((daten['aktion'], daten['kennung'], daten['umfang']))
            m = {'titel': 'DMP Asthma', 'symbol': 'dokument', 'stand': '' if nein else 'dringend', 'stufe': 'warn',
                 'text': 'Möchte kein DMP' if nein else '· zuletzt 3. Quartal 2026 · kein Termin',
                 'dazu': 'Stand der Sicherung: 11.01.2027', 'marken': [{'text': 'mit Lungenfunktion', 'stufe': 'ok'}],
                 'knoepfe': [] if nein else [{'text': 'Termin', 'symbol': 'kalender', 'link': '/kalender/'}, {'text': 'Fremd', 'link': 'https://example.org/'},
                                             {'text': 'Will kein DMP', 'symbol': 'schliessen', 'aktion': 'dmp-nein', 'kennung': 'a1'}]}
            route.fulfill(json={'ok': True, 'meldung': 'Vermerkt.', 'zeilen': [], 'anzahl': 0, 'offen': [{'zeit': 1, 'wann': '', 'titel': 'Rezept', 'link': ''}],
                                'verlauf': [], 'merkmale': [m]})
        neu = self.browser.new_page
        for breite in (1440, 390):
            self.browser.new_page = lambda **k: self._mit_weg(neu(**k), antwort)
            try:
                pg = self.oeffnen(breite)
            finally:
                del self.browser.new_page
            zeile = pg.locator('.pu-merkmale .pu-m')
            self.assertEqual(zeile.count(), 1)
            self.assertIn('DMP Asthma', zeile.inner_text())
            self.assertEqual(zeile.locator('.pu-m-knoepfe > *').all_inner_texts(), ['Termin', 'Will kein DMP'])
            self.assertLess(pg.locator('.pu-merkmale').bounding_box()['y'], pg.locator('.pu-offen').bounding_box()['y'])
            self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0)
            self.bild(pg, f'merkmal-{breite}')
            zeile.get_by_role('button', name='Will kein DMP').click()
            pg.locator('.pu-merkmale', has_text='Möchte kein DMP').wait_for()
            self.assertEqual(pg.locator('.pu-m-knoepfe').count(), 0)
            self.assertNotIn('Asthma', pg.evaluate('JSON.stringify([Object.assign({}, localStorage), Object.assign({}, sessionStorage)])'))
            self.fertig(pg)
        self.assertEqual(schritte, [('dmp-nein', 'a1', 'uebersicht')] * 2)

    @staticmethod
    def _mit_weg(pg, antwort):
        pg.route('**/telefon/patient-karte', antwort)
        return pg

    def test_geri_assessment(self):
        """Ein Klick in der Übersicht öffnet das Geri-Assessment mit genau diesem Patienten; wechselt er, ist es weg."""
        for breite in (1440, 390):
            pg = self.oeffnen(breite)
            knopf = pg.get_by_role('link', name='Geri-Assessment')
            self.assertLessEqual(knopf.bounding_box()['x'] + knopf.bounding_box()['width'], breite)
            knopf.click()
            pg.wait_for_url('**/fragebogen/scores?geri=1')
            pg.locator('.ge-ziffer .ge-regeln').wait_for()
            self.assertIn('Mustermann, Max', pg.locator('main').inner_text())
            self.assertIn('nicht möglich', pg.locator('.ge-ziffer summary').inner_text())     # 56 Jahre
            pg.locator('.pk-weg').first.click()
            pg.locator('.ge-ziffer').wait_for(state='detached')
            self.assertEqual(self.fehler, [])
            pg.close()


if __name__ == '__main__':
    unittest.main()
