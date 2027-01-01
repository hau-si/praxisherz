"""Kasse im echten Browser: unterschriebener Vertrag aus Signatur oder Fragebogen (Leistung mit einem Klick, ohne Betrag wird weiter gefragt) und
„Noch in T2med buchen“ (Haken wirkt sofort, „Rückgängig“). Aufruf: python3 -B -m unittest -v tests/browser/test_kasse_vertraege.py
Mit KASSE_BILDER=<Ordner> legt der Test Bilder bei 1440 und 390 px ab."""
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
import zoneinfo

try:
    from playwright.sync_api import expect, sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)
# Die Kasse rechnet in der Zeit der Praxis; der Rechner und damit der Browser laufen oft in einer anderen.
PRAXIS = zoneinfo.ZoneInfo('Europe/Berlin')
BILDER = os.environ.get('KASSE_BILDER', '')


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class KasseVertraege(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-vertrag-')
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp)
        subprocess.run(['php', 'scripts/kasse-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        for ordner in ('fragebogen_kasse', 'kasse_signatur/vertrag'):
            pathlib.Path(cls.tmp, 'austausch', ordner).mkdir(parents=True)
        with contextlib.closing(cls.db()) as db, db:
            db.execute("UPDATE services SET signature=1 WHERE label='Attest'")
            db.execute("UPDATE payments SET created_at=created_at-86400*200, paid_at=paid_at-86400*200 WHERE t2med_invoice='RE2026-0104'")
            db.execute("UPDATE payments SET t2med_done_at=NULL WHERE t2med_invoice='RE2026-0103'")
        with socket.socket() as s:
            s.bind(('127.0.0.1', int(os.environ.get('KASSE_PORT', '0'))))
            cls.port = s.getsockname()[1]
        cls.php = subprocess.Popen(['php', '-S', f'127.0.0.1:{cls.port}', 'scripts/kasse-vorschau/router.php'], cwd=ROOT, env=dict(env, PHP_CLI_SERVER_WORKERS='4'),
                                   stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
        for _ in range(100):
            try:
                socket.create_connection(('127.0.0.1', cls.port), timeout=0.2).close()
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
        cls.pw.stop()
        os.killpg(cls.php.pid, 15)
        cls.php.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    @classmethod
    def db(cls):
        return sqlite3.connect(pathlib.Path(cls.tmp, 'payments.sqlite'), timeout=10)

    def vertrag(self, kennung, **mehr):
        with contextlib.closing(self.db()) as db:
            attest = db.execute("SELECT id FROM services WHERE label='Attest'").fetchone()[0]
        d = {'format': 1, 'name': 'Erika Beispiel', 'geburtsdatum': '1970-04-01', 'nummer': '', 'am': int(time.time()), 'titel': 'IGeL-Vertrag', 'betrag': None,
             'leistungen': [{'id': attest, 'name': 'Attest', 'code': ''}]} | mehr
        pathlib.Path(self.tmp, 'austausch/kasse_signatur/vertrag', kennung + '.json').write_text(json.dumps(d))

    def seite(self, pfad, breite=1440):
        profil = self.browser.new_context(viewport={'width': breite, 'height': 1000 if breite > 500 else 844})
        self.addCleanup(profil.close)
        pg = profil.new_page()
        self.fehler = []
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.goto(f'http://127.0.0.1:{self.port}{pfad}', wait_until='networkidle')
        return pg

    def bild(self, pg, name):
        if BILDER:
            pg.screenshot(path=f'{BILDER}/{name}.png')

    def test_vertrag_waehlen(self):
        self.vertrag('a' * 16)
        pg = self.seite('/kasse/kassieren?neu=1')
        pg.locator('#free-name').fill('Erika Beispiel')
        pg.locator('#free-birth').fill('1970-04-01')
        pg.locator('#free-birth').blur()
        zeile = pg.locator('.vertrag')
        expect(zeile).to_contain_text('(ohne Betrag)')
        # ein Klick wählt die Leistung, ohne Betrag fragt die Kasse weiter
        zeile.get_by_role('button', name='Attest').click()
        expect(pg.locator('#total')).to_have_text('15,00 €')
        expect(zeile.get_by_role('button', name='Attest')).to_have_attribute('aria-pressed', 'true')
        self.bild(pg, 'vertrag-1440')
        pg.locator('#pay-cash').click()
        frage = pg.locator('.ks-frage')
        expect(frage).to_contain_text('Ohne Unterschrift kassieren?')
        expect(frage).to_contain_text('kein Betrag darin steht')
        frage.get_by_role('button', name='Abbrechen').click()
        # Preis im Vertrag niedriger: sagt es gleich; mit passendem Betrag fragt niemand mehr nach der Unterschrift
        self.vertrag('a' * 16, betrag=1000)
        pg.locator('#pay-cash').click()
        expect(frage).to_contain_text('der Preis nicht passt')
        expect(zeile).to_contain_text('Der Vertrag zählt dafür nicht als Unterschrift')
        frage.get_by_role('button', name='Abbrechen').click()
        self.vertrag('a' * 16, betrag=1500)
        pg.locator('#pay-cash').click()
        expect(frage).to_contain_text('bar erhalten?')
        expect(pg.locator('#sign-note')).to_contain_text('Unterschrieben: Attest')
        frage.get_by_role('button', name='Abbrechen').click()
        # anderer Patient: kein Vertrag, schon während des Tippens nicht mehr
        pg.route('**/kasse/api.php', lambda r: r.abort() if 'vertraege_fuer' in (r.request.post_data or '') else r.continue_())
        pg.locator('#free-name').press('End')
        pg.locator('#free-name').type('x')
        expect(pg.locator('#vertraege')).to_be_hidden()
        pg.unroute('**/kasse/api.php')
        pg.locator('#free-name').fill('Eva Beispiel')
        pg.wait_for_timeout(700)
        expect(pg.locator('#vertraege')).to_be_hidden()
        self.assertEqual(self.fehler, [])

    def test_kombination_und_marke(self):
        with contextlib.closing(self.db()) as db, db:
            ids = [db.execute('SELECT id FROM services WHERE label=?', (n,)).fetchone()[0] for n in ('Attest', 'Sehtest')]
            db.execute('INSERT INTO service_groups (id, label, service_ids_json, active, updated_at) VALUES (?, ?, ?, 1, 1)', ('9' * 32, 'Fahrtauglichkeit', json.dumps(ids)))
        self.vertrag('e' * 16, name='Karl Muster', betrag=1500)
        try:
            pg = self.seite('/kasse/kassieren?neu=1')
            pg.locator('#free-name').fill('Karl Muster')
            pg.locator('#free-birth').fill('1970-04-01')
            knopf = pg.locator('.vertrag-wahl')
            expect(knopf).to_have_attribute('aria-pressed', 'false')
            pg.locator('span.label', has_text='Fahrtauglichkeit').click()
            expect(knopf).to_have_attribute('aria-pressed', 'true')
            # abgewählt wird nur die Leistung des Vertrags, die andere aus der Kombination bleibt
            knopf.click()
            expect(knopf).to_have_attribute('aria-pressed', 'false')
            expect(pg.locator('#total')).to_have_text('7,91 €')
            # ohne die Marke des Browsers nimmt niemand einen Vertrag zurück
            pg.route('**/kasse/api.php', lambda r: r.continue_(headers={k: v for k, v in r.request.headers.items() if k != 'x-csrf-token'}))
            pg.locator('.vertrag').get_by_role('button', name='gilt nicht mehr').click()
            with pg.expect_response(lambda r: 'vertrag_ungueltig' in (r.request.post_data or '')) as antwort:
                pg.locator('.ks-frage').get_by_role('button', name='Ja, gilt nicht mehr').click()
            self.assertEqual(antwort.value.status, 403)
            expect(knopf).to_be_visible()
            self.assertEqual(self.fehler, [])
        finally:
            with contextlib.closing(self.db()) as db, db:
                db.execute("DELETE FROM service_groups WHERE label='Fahrtauglichkeit'")

    def test_vertrag_bezahlt_und_widerrufen(self):
        self.vertrag('c' * 16, name='Paula Muster', betrag=1500)
        name = {'#free-name': 'Paula Muster', '#free-birth': '1970-04-01'}
        pg = self.seite('/kasse/kassieren?neu=1')
        for feld, wert in name.items():
            pg.locator(feld).fill(wert)
        pg.locator('.vertrag-wahl').click()
        # Der zweite PC hat denselben Vertrag schon offen
        zwei = self.seite('/kasse/kassieren?neu=1')
        for feld, wert in name.items():
            zwei.locator(feld).fill(wert)
        zwei.locator('.vertrag-wahl').click()
        pg.locator('#pay-cash').click()
        pg.locator('.ks-frage').get_by_role('button', name='bar erhalten').click()
        expect(pg.locator('#payment')).to_be_visible()
        # dort zählt er danach nicht noch einmal, und es steht da, warum
        zwei.locator('#pay-cash').click()
        expect(zwei.locator('.ks-frage')).to_contain_text('er schon abgerechnet ist')
        self.bild(zwei, 'vertrag-abgerechnet')
        zwei.locator('.ks-frage').get_by_role('button', name='Abbrechen').click()
        expect(zwei.locator('.vertrag')).to_contain_text('bezahlt am')
        expect(zwei.locator('.vertrag-wahl')).to_have_count(0)
        # neue Unterschrift, dann widerrufen: verschwindet nach der Rückfrage
        self.vertrag('d' * 16, name='Paula Muster', betrag=1500)
        zwei.locator('#pay-cash').click()
        expect(zwei.locator('.ks-frage')).to_contain_text('bar erhalten?')
        zwei.locator('.ks-frage').get_by_role('button', name='Abbrechen').click()
        zwei.locator('.vertrag', has=zwei.locator('.vertrag-wahl')).get_by_role('button', name='gilt nicht mehr').click()
        self.bild(zwei, 'vertrag-widerruf')
        zwei.locator('.ks-frage').get_by_role('button', name='Ja, gilt nicht mehr').click()
        expect(zwei.locator('.vertrag-wahl')).to_have_count(0)
        expect(zwei.locator('.vertrag')).to_have_count(1)
        self.assertEqual(self.fehler, [])

    def test_vertrag_mit_zeitraum(self):
        self.vertrag('f' * 16, name='Sina Serie', betrag=1500, monate=12, am=int(time.time()) - 100 * 86400)
        name = {'#free-name': 'Sina Serie', '#free-birth': '1970-04-01'}
        # zweimal nacheinander bezahlen: beide Male nur „bar erhalten?“, nie die Frage nach der Unterschrift
        for runde in range(2):
            pg = self.seite('/kasse/kassieren?neu=1')
            for feld, wert in name.items():
                pg.locator(feld).fill(wert)
            zeile = pg.locator('.vertrag')
            expect(zeile).to_contain_text(', gilt bis ')
            expect(zeile).to_contain_text('15,00 € je Behandlung')
            if runde:
                expect(zeile).to_contain_text('zuletzt bezahlt am ' + datetime.datetime.now(PRAXIS).strftime('%d.%m.%Y'))
            pg.locator('.vertrag-wahl').click()
            self.bild(pg, f'zeitraum-{runde}')
            pg.locator('#pay-cash').click()
            expect(pg.locator('.ks-frage')).to_contain_text('bar erhalten?')
            pg.locator('.ks-frage').get_by_role('button', name='bar erhalten').click()
            expect(pg.locator('#payment')).to_be_visible()
        # Preis im Katalog inzwischen höher: fragt und sagt, warum
        with contextlib.closing(self.db()) as db, db:
            db.execute("UPDATE services SET price_cents=2000 WHERE label='Attest'")
        try:
            pg = self.seite('/kasse/kassieren?neu=1', 390)
            for feld, wert in name.items():
                pg.locator(feld).fill(wert)
            pg.locator('.vertrag-wahl').click()
            expect(pg.locator('.vertrag-achtung')).to_contain_text('Gewählt sind 20,00 €, im Vertrag stehen 15,00 € je Behandlung')
            pg.locator('#pay-cash').click()
            expect(pg.locator('.ks-frage')).to_contain_text('der Preis nicht passt: Gewählt sind 20,00 €, im Vertrag stehen 15,00 € je Behandlung')
            self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), 390)
            pg.locator('.vertrag').scroll_into_view_if_needed()
            self.bild(pg, 'zeitraum-preis-390')
            pg.locator('.ks-frage').get_by_role('button', name='Abbrechen').click()
        finally:
            with contextlib.closing(self.db()) as db, db:
                db.execute("UPDATE services SET price_cents=1500 WHERE label='Attest'")
        pg.locator('.vertrag').get_by_role('button', name='gilt nicht mehr').click()
        pg.locator('.ks-frage').get_by_role('button', name='Ja, gilt nicht mehr').click()
        expect(pg.locator('#vertraege')).to_be_hidden()
        self.assertEqual(self.fehler, [])

    def test_vertrag_handy(self):
        self.vertrag('b' * 16, name='Otto Muster', betrag=1500)
        pg = self.seite('/kasse/kassieren?neu=1', 390)
        pg.locator('#free-name').fill('Otto Muster')
        pg.locator('#free-birth').fill('1970-04-01')
        pg.locator('#free-birth').blur()
        pg.locator('.vertrag').get_by_role('button', name='Attest').click()
        expect(pg.locator('.vertrag')).to_contain_text('15,00 €')
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), 390)
        pg.locator('.vertrag').scroll_into_view_if_needed()
        self.bild(pg, 'vertrag-390')

    def test_noch_buchen(self):
        pg = self.seite('/kasse/vorgaenge')
        reiter = pg.locator('nav.unter-reiter')
        expect(reiter.locator('.n')).to_have_text('2')
        reiter.get_by_role('link', name='Noch in T2med buchen').click()
        zeilen = pg.locator('#vg-body tr')
        expect(zeilen).to_have_count(2)            # über alle Tage, ohne die offene Überweisung
        expect(pg.locator('.ks-vg-bar')).to_be_hidden()
        expect(pg.locator('#vg-status')).to_contain_text('31 Tage')      # Zeitraum statt Kalender
        expect(pg.locator('#vg-sum')).to_contain_text('Ohne Abgleich mit T2med')
        self.bild(pg, 'buchen-1440')
        # Auf Papier: Kästchen und Summe, ohne Knöpfe und Filter
        pg.emulate_media(media='print')
        for weg in ('#vg-druck', '#vg-alle', '#vg-status', '#vg-body tr:first-child input', '#vg-body tr:first-child .ib.haupt'):
            expect(pg.locator(weg)).to_be_hidden()
        self.assertEqual(pg.evaluate("getComputedStyle(document.querySelector('#vg-body td'), '::before').width"), '12px')
        expect(pg.locator('#vg-sum')).to_be_visible()
        expect(pg.locator('#vg-table thead').get_by_text('Betrag')).to_be_visible()
        self.bild(pg, 'buchen-papier')
        pg.emulate_media(media='screen')
        # Nur Angehakte: ein Klick ohne Rückfrage, zurück über „Rückgängig“
        pg.locator('#vg-body tr', has_text='RE2026-0103').get_by_role('checkbox').check()
        expect(pg.locator('#vg-alle')).to_have_text('Angehakte abhaken (1)')
        pg.locator('#vg-alle').click()
        expect(zeilen).to_have_count(1)
        pg.locator('.zieh-meldung').get_by_role('button', name='Rückgängig').click()
        expect(zeilen).to_have_count(2)
        expect(pg.locator('#vg-alle')).to_have_text('Alle abhaken (2)')
        pg.wait_for_timeout(500)
        pg.locator('#vg-body tr', has_text='RE2026-0103').get_by_role('button', name='abhaken').click()
        expect(zeilen).to_have_count(1)
        expect(reiter.locator('.n')).to_have_text('1')
        leiste = pg.locator('.zieh-meldung')
        expect(leiste).to_contain_text('Rechnung RE2026-0103 abgehakt.')
        leiste.get_by_role('button', name='Rückgängig').click()
        expect(zeilen).to_have_count(2)
        # alle auf einmal, mit Rückfrage und Rückgängig
        pg.locator('#vg-alle').click()
        pg.locator('.ks-frage').get_by_role('button', name='Ja, abhaken').click()
        expect(pg.locator('#vg-empty')).to_contain_text('Alles gebucht')
        pg.keyboard.press('Control+z')
        expect(zeilen).to_have_count(2)
        # Doppelklick hakt nur eine ab, obwohl die nächste an dieselbe Stelle rückt
        pg.wait_for_timeout(500)
        pg.locator('#vg-body tr .ib.haupt').first.dblclick()
        pg.wait_for_timeout(600)
        expect(zeilen).to_have_count(1)
        pg.locator('.zieh-meldung').get_by_role('button', name='Rückgängig').click()
        expect(zeilen).to_have_count(2)
        pg.wait_for_timeout(500)
        # Ein anderer PC war schneller: Das sagt die Kasse, und „Rückgängig“ gibt es dafür nicht
        with contextlib.closing(self.db()) as db, db:
            db.execute("UPDATE payments SET t2med_done_at=1000 WHERE t2med_invoice='RE2026-0103'")
        pg.locator('#vg-body tr', has_text='RE2026-0103').get_by_role('button', name='abhaken').click()
        expect(pg.locator('#ks-meldung')).to_contain_text('schon abgehakt')
        with contextlib.closing(self.db()) as db, db:
            self.assertEqual(db.execute("UPDATE payments SET t2med_done_at=NULL WHERE t2med_done_at=1000").rowcount, 1)
        # In der normalen Liste wirkt derselbe Haken ebenso sofort (an ihrem Tag: Kurz nach Mitternacht liegt die Beispielzahlung noch auf dem Vortag)
        with contextlib.closing(self.db()) as db:
            bezahlt = db.execute("SELECT paid_at FROM payments WHERE t2med_invoice='RE2026-0103'").fetchone()[0]
        reiter.get_by_role('link', name='Alle Vorgänge').click()
        pg.locator('#vg-date').fill(datetime.datetime.fromtimestamp(bezahlt, PRAXIS).strftime('%Y-%m-%d'))
        pg.locator('#vg-body tr', has_text='RE2026-0103').get_by_role('button', name='abhaken').click()
        expect(pg.locator('#vg-body tr', has_text='RE2026-0103')).to_contain_text('✓ gebucht')
        expect(reiter.locator('.n')).to_have_text('1')
        pg.locator('.zieh-meldung').get_by_role('button', name='Rückgängig').click()
        expect(pg.locator('#vg-body tr', has_text='RE2026-0103')).to_contain_text('nicht abgehakt')
        self.assertEqual(self.fehler, [])

    def test_auswahl_und_suche(self):
        # Knöpfe zur Auswahl nur, solange etwas angekreuzt ist; jede Sammelaktion meldet, was sie getan hat, und lässt sich zurücknehmen
        with contextlib.closing(self.db()) as db:
            bezahlt = db.execute("SELECT paid_at FROM payments WHERE t2med_invoice='RE2026-0103'").fetchone()[0]
        tag = datetime.datetime.fromtimestamp(bezahlt, PRAXIS)
        for breite in (1440, 390):
            pg = self.seite('/kasse/vorgaenge?tag=' + tag.strftime('%Y-%m-%d'), breite)
            zeile, ab, weg = pg.locator('#vg-body tr', has_text='RE2026-0103'), pg.locator('#vg-done'), pg.locator('#vg-undone')
            expect(zeile).to_be_visible()
            expect(ab).to_be_hidden()
            expect(weg).to_be_hidden()
            oben = pg.locator('#vg-table').bounding_box()['y']
            zeile.get_by_role('checkbox').check()
            expect(ab).to_have_text('Abhaken (1)')
            expect(weg).to_be_hidden()
            self.assertEqual(pg.locator('#vg-table').bounding_box()['y'], oben)     # die Liste rückt beim ersten Kreuz nicht weg
            self.bild(pg, f'auswahl-{breite}')
            ab.click()
            meldung = pg.locator('.zieh-meldung')
            expect(meldung).to_contain_text('Rechnung RE2026-0103 abgehakt.')
            expect(zeile).to_contain_text('✓ gebucht')
            pg.wait_for_timeout(500)
            zeile.get_by_role('checkbox').check()
            expect(weg).to_have_text('Haken entfernen (1)')
            self.assertEqual(pg.locator('#vg-table').bounding_box()['y'], pg.evaluate('''() => { const t = document.querySelector('#vg-table');
                document.querySelector('#vg-undone').hidden = true; const y = t.getBoundingClientRect().top; document.querySelector('#vg-undone').hidden = false; return y; }'''))
            expect(ab).to_be_hidden()
            weg.click()
            expect(meldung).to_contain_text('Haken bei Rechnung RE2026-0103 entfernt.')
            expect(zeile).to_contain_text('nicht abgehakt')
            meldung.get_by_role('button', name='Rückgängig').click()
            expect(zeile).to_contain_text('✓ gebucht')
            pg.wait_for_timeout(500)
            zeile.get_by_role('checkbox').check()
            weg.click()
            expect(zeile).to_contain_text('nicht abgehakt')
            # Was ein Filter ausblendet, zählt nicht mit
            pg.wait_for_timeout(500)
            zeile.get_by_role('checkbox').check()
            pg.locator('#vg-search').fill('gibtesnicht')
            expect(ab).to_be_hidden()
            expect(pg.locator('#vg-empty')).to_contain_text('Kein Vorgang passt zu Suche und Filtern (')
            self.bild(pg, f'suche-leer-{breite}')
            pg.get_by_role('button', name='Im ganzen Jahr suchen').click()
            expect(pg.locator('#vg-art [aria-current]')).to_have_text('Jahr')
            expect(pg.locator('#vg-search')).to_have_value('gibtesnicht')
            expect(pg.locator('#vg-weiter')).to_be_hidden()
            pg.locator('#vg-search').fill('RE2026-0103')
            expect(zeile).to_be_visible()
            self.assertEqual(self.fehler, [])

    def test_leistungen_suche_und_plus(self):
        pg = self.seite('/kasse/igel')
        expect(pg.locator('#cat-suche')).to_have_count(0)          # erst ab zehn Leistungen
        pg.locator('#catalog-box table').get_by_role('button', name='bearbeiten').first.click()
        pg.locator('#cat-neu').click()
        expect(pg.locator('#cat-label')).to_be_focused()
        expect(pg.locator('#cat-label')).to_have_value('')
        pg.locator('#cat-label').fill('Angefangen')
        pg.locator('#cat-neu').click()
        expect(pg.locator('#cat-label')).to_have_value('Angefangen')   # Getipptes bleibt
        pg.evaluate('''() => { const s = catalogData.services[0]; renderCatalog({...catalogData, services: [...catalogData.services,
            ...Array.from({length: 10}, (_, i) => ({...s, id: 'neu' + i, label: 'Probe ' + i}))]}); }''')
        pg.locator('#cat-suche').fill('probe 3')
        expect(pg.locator('#catalog-box table tr:visible')).to_have_count(2)
        self.bild(pg, 'leistungen-suche')
        pg.evaluate('() => renderCatalog(catalogData)')
        expect(pg.locator('#cat-suche')).to_have_value('probe 3')
        expect(pg.locator('#catalog-box table tr:visible')).to_have_count(2)
        self.assertEqual(self.fehler, [])

    def test_rueckgaengig_verdeckt_keinen_versand(self):
        # Ein Brief wartet unten mit „Rückgängig“; die Meldung nach dem Abhaken steht darüber und verdeckt seinen Knopf nicht
        for breite in (1440, 390):
            pg = self.seite('/kasse/vorgaenge?ansicht=buchen', breite)
            pg.evaluate("document.body.dataset.rueck = '30'")
            pg.route('**/kasse/api.php', lambda r: r.abort() if 'vorgaenge_post' in (r.request.post_data or '') else r.continue_())
            pg.evaluate("ksVerschicken({aktion: 'vorgaenge_post', daten: {invoice_id: '0'}, was: 'per Post', posten: [{id: '0', nummer: 'RE2026-0999'}], kopf: {}}) && null")
            pg.locator('#vg-body tr', has_text='RE2026-0103').get_by_role('button', name='abhaken').click()
            meldung = pg.locator('.zieh-meldung')
            expect(meldung).to_contain_text('abgehakt')
            self.bild(pg, f'rueck-{breite}')
            oben, unten = meldung.bounding_box(), pg.locator('.ks-rueck-liste').bounding_box()
            self.assertLessEqual(oben['y'] + oben['height'], unten['y'])
            pg.wait_for_timeout(450)   # so lange wirkt der Knopf noch nicht (zweiter Klick eines Doppelklicks)
            pg.locator('.ks-rueck').get_by_role('button', name='Rückgängig').click()
            expect(pg.locator('.ks-rueck.fertig')).to_contain_text('nicht verschickt')
            meldung.get_by_role('button', name='Rückgängig').click()
            expect(pg.locator('#vg-body tr')).to_have_count(2)
            self.assertEqual(self.fehler, [])

    def test_laut_t2med_weiter_offen(self):
        # Schon abgehakt, eine spätere Sicherung führt sie weiter offen: Die Zeile hat wieder ihren Haken und nennt den Rest
        jetzt, merker = int(time.time()), pathlib.Path(self.tmp, 't2med-rechnungen.json')
        merker.write_text(json.dumps({'stand': jetzt - 3600, 'ab': '2026-01-01', 'sig': 'x'}))
        with contextlib.closing(self.db()) as db, db:
            db.execute("UPDATE payments SET t2med_done_at=?, t2med_stand='teilweise', t2med_rest=1250 WHERE t2med_invoice='RE2026-0103'", (jetzt - 86400,))
        try:
            pg = self.seite('/kasse/vorgaenge?ansicht=buchen')
            zeile = pg.locator('#vg-body tr', has_text='RE2026-0103')
            expect(zeile).to_contain_text('laut T2med weiter offen, es fehlen 12,50')
            zeile.get_by_role('button', name='abhaken').click()
            expect(zeile).to_have_count(0)
        finally:
            merker.unlink()
            with contextlib.closing(self.db()) as db, db:
                db.execute("UPDATE payments SET t2med_done_at=NULL, t2med_stand='', t2med_rest=0 WHERE t2med_invoice='RE2026-0103'")

    def test_noch_buchen_handy(self):
        pg = self.seite('/kasse/vorgaenge?ansicht=buchen', 390)
        expect(pg.locator('#vg-body tr')).to_have_count(2)
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), 390)
        self.bild(pg, 'buchen-390')

    def test_leistungen_tablet(self):
        """Stift und Papierkorb jeder Leistung sind auch am Tablet ganz zu sehen."""
        for breite in (820, 1024):
            pg = self.seite('/kasse/igel', breite)
            pg.locator('.leistungen td.knoepfe').first.wait_for()
            self.assertTrue(pg.evaluate('''() => { const k = document.querySelector('.leistungen').closest('.card').getBoundingClientRect().right;
              return [...document.querySelectorAll('.leistungen td.knoepfe button')].every((b) => b.getBoundingClientRect().right <= k); }'''), breite)


if __name__ == '__main__':
    unittest.main()
