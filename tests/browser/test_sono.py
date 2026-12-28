"""Sono, Befundseite im echten Browser (Chromium über Playwright) gegen die Vorschau mit erfundenen Daten: Eingaben während eines laufenden
Speicherns, gescheitertes Speichern, zwei Fenster, nachkommende Bilder, Leiste verdeckt nichts, Betrieb ohne Skript. Ohne Playwright übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_sono.py"""
import json
import os
import pathlib
import shutil
import sqlite3
import subprocess
import sys
import tempfile
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from test_ablaeufe import BROWSER, ROOT, freier_port, sync_playwright, warten_auf  # noqa: E402

LAHM = """(() => { const f = window.fetch; window.fetch = (u, o) => String(u).endsWith('/befund')
  ? f(u, o).then(r => new Promise(k => setTimeout(() => k(r), %d))) : f(u, o); })()"""


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Sono(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-sono-')
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp, PHP_CLI_SERVER_WORKERS='3')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        port = freier_port()
        cls.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT, env=env,
                                      stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
        warten_auf(port)
        cls.url = f'http://127.0.0.1:{port}/sono/'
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
        try:
            os.killpg(cls.server.pid, 15)   # auch die Kindprozesse des PHP-Servers
        except ProcessLookupError:
            pass
        cls.server.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    def sql(self, anweisung, *werte):
        db = sqlite3.connect(f'{self.tmp}/sono/sono.db', timeout=10)
        try:
            zeilen = db.execute(anweisung, werte).fetchall()
            db.commit()
            return zeilen
        finally:
            db.close()

    def setUp(self):
        self.sql("UPDATE studien SET status = 'bilder', befund = '', art = 'abdomen' WHERE id = 8")
        self.sql("UPDATE studien SET status = 'bilder', befund = '' WHERE id IN (3, 5, 7)")
        self.kontext = self.browser.new_context(viewport={'width': 1440, 'height': 900})
        self.fehler = []

    def tearDown(self):
        self.kontext.close()
        self.assertEqual(self.fehler, [], 'Skriptfehler')

    def seite(self, nr, lahm=0, breite=0):
        s = self.kontext.new_page()
        if breite:
            s.set_viewport_size({'width': breite, 'height': 800})
        s.on('pageerror', lambda e: self.fehler.append(str(e)))
        s.on('dialog', lambda d: d.accept())
        if lahm:
            s.add_init_script(LAHM % lahm)
        s.goto(f'{self.url}?id={nr}')
        s.wait_for_load_state('networkidle')
        return s

    @staticmethod
    def auf(s, organ):
        s.locator(f'.so-org[data-organ={organ}] .so-okopf').click()

    def test_tippen_waehrend_des_speicherns(self):
        """Nichts, was nach dem Absenden eingegeben wurde, geht mit der Antwort verloren."""
        for ms in (250, 1200):
            with self.subTest(ms=ms):
                self.sql("UPDATE studien SET status = 'bilder', befund = '' WHERE id = 8")
                s = self.seite(8, ms)
                s.locator('#so-normal').click()
                s.locator('#so-procedere').press_sequentially('Kontrolle in 4 Wochen', delay=50)
                s.locator('#so-beurteilung').press('Control+End')
                s.locator('#so-beurteilung').press_sequentially(' Eigener Zusatz.', delay=20)
                s.wait_for_timeout(2 * ms + 2500)
                self.assertEqual(s.locator('#so-procedere').input_value(), 'Kontrolle in 4 Wochen')
                self.assertTrue(s.locator('#so-beurteilung').input_value().endswith(' Eigener Zusatz.'))
                s.reload()
                self.assertEqual(s.locator('#so-procedere').input_value(), 'Kontrolle in 4 Wochen')
                self.auf(s, 'o1')
                s.locator('.so-org[data-organ=o1] button[name=neu]').first.click()
                s.locator('textarea[name="t[o1]"]').press_sequentially('Tippe weiter', delay=30)
                s.wait_for_timeout(2 * ms + 2500)
                self.assertEqual(s.locator('textarea[name="t[o1]"]').input_value(), 'Tippe weiter')
                self.assertEqual(s.evaluate('document.activeElement.name'), 't[o1]', 'der Cursor bleibt, wo weitergeschrieben wurde')
                self.assertEqual(s.locator('.so-org[data-organ=o1] .so-herd').count(), 1)
                s.close()

    def test_recall_zeile_folgt_dem_procedere(self):
        """Vereinbarte Kontrolle: Zeile erscheint beim Tippen, Haken und eigenes Datum bleiben, ein neuer Abstand setzt das Datum neu."""
        s = self.seite(8, 250)
        self.assertEqual(s.locator('#so-recall input[name=recall]').count(), 0)
        s.locator('#so-procedere').press_sequentially('Kontrolle Sono in 6 Monaten', delay=30)
        s.wait_for_timeout(2200)
        self.assertIn('Recall: Ultraschallkontrolle Bauch', s.locator('#so-recall').inner_text())
        self.assertTrue(s.locator('#so-recall input[name=recall]').is_checked())
        self.assertEqual(s.evaluate('document.activeElement.id'), 'so-procedere', 'der Cursor bleibt im Procedere')
        sechs = s.locator('#so-recall input[name=recall_tag]').input_value()
        s.locator('#so-recall input[name=recall]').click()
        s.wait_for_timeout(1500)
        self.assertFalse(s.locator('#so-recall input[name=recall]').is_checked())
        s.locator('#so-procedere').fill('Kontrolle Sono in 12 Monaten')
        s.wait_for_timeout(2200)
        zwoelf = s.locator('#so-recall input[name=recall_tag]').input_value()
        self.assertGreater(zwoelf, sechs)
        self.assertFalse(s.locator('#so-recall input[name=recall]').is_checked(), 'abgewählt bleibt abgewählt')
        s.locator('#so-recall input[name=recall]').click()
        eigen = f'{zwoelf[:5]}{"11" if zwoelf[5:7] != "11" else "10"}-15'
        eigen = eigen if eigen > sechs else zwoelf[:4] + '-12-30'
        s.locator('#so-recall input[name=recall_tag]').fill(eigen)
        s.wait_for_timeout(2200)
        s.reload()
        self.assertEqual(s.locator('#so-recall input[name=recall_tag]').input_value(), eigen, 'eigenes Datum gespeichert')
        self.assertTrue(s.locator('#so-recall input[name=recall]').is_checked())
        if os.environ.get('PH_BILD'):
            s.locator('#so-recall').scroll_into_view_if_needed()
            s.screenshot(path=os.environ['PH_BILD'] + '/recall-befund.png')
            s.set_viewport_size({'width': 390, 'height': 800})
            s.locator('#so-recall').scroll_into_view_if_needed()
            s.screenshot(path=os.environ['PH_BILD'] + '/recall-handy.png')

    def test_neuer_herd_erstes_mass(self):
        s = self.seite(8, 250)
        self.auf(s, 'o1')
        s.locator('.so-org[data-organ=o1] button[name=neu]').first.click()
        s.wait_for_timeout(900)
        s.keyboard.type('1,8 cm')
        s.keyboard.press('Tab')
        s.keyboard.type('<12')
        s.wait_for_timeout(1800)
        self.assertEqual(s.locator('.so-herd input[name$="[a]"]').input_value(), '18', 'Zentimeter umgerechnet')
        self.assertIn('nicht lesbar', s.locator('.so-herd').inner_text())
        self.assertIn('nicht lesbar', s.locator('[data-so-senden]').last.get_attribute('data-frage'))

    def test_abgewaehlte_diagnose_bleibt_abgewaehlt(self):
        for ms in (250, 400):
            self.sql("UPDATE studien SET status = 'bilder', befund = '' WHERE id = 8")
            s = self.seite(8, ms)
            self.auf(s, 'o1')
            s.locator('.so-org[data-organ=o1] label.chip', has_text='Steatose II°').first.click()
            s.wait_for_timeout(1500)
            s.locator('.so-org[data-organ=o1] label.chip', has_text='vergrößert').click()
            s.wait_for_timeout(260)
            wert = s.locator('#so-dx input[type=checkbox]').first.get_attribute('value')
            haken = s.locator(f'#so-dx input[type=checkbox][value="{wert}"]')
            haken.click()
            s.wait_for_timeout(2500)
            self.assertFalse(haken.is_checked())
            s.reload()
            self.assertFalse(haken.is_checked())
            self.assertGreater(s.locator('#so-dx input[type=checkbox]').count(), 1)
            s.close()

    def test_speichern_scheitert(self):
        """Kein Wechsel der Untersuchungsart und kein altes PDF; keine Endlosschleife."""
        s = self.seite(8)
        zahl = [0]

        def ablehnen(r):
            zahl[0] += 1
            r.fulfill(status=403, content_type='application/json', body='{"error":"Sitzung abgelaufen. Bitte die Seite neu laden."}')
        s.route('**/sono/befund', ablehnen)
        s.locator('#so-procedere').fill('abc')
        s.locator('#so-pdf').click()
        s.wait_for_timeout(1500)
        self.assertEqual(len(self.kontext.pages), 1, 'kein PDF mit altem Stand')
        self.assertIn('Sitzung abgelaufen', s.locator('#so-bar .error').inner_text())
        s.locator('.so-artwahl summary').click()
        s.locator('.so-arten button[value=urogenital]').click()
        s.wait_for_timeout(3000)
        self.assertLess(zahl[0], 6)
        self.assertIn('Untersuchungsart bleibt', s.locator('#so-bar .error').inner_text())
        self.assertEqual(self.sql('SELECT art FROM studien WHERE id = 8'), [('abdomen',)])
        s.unroute('**/sono/befund')
        s.locator('.so-artwahl summary').click()
        s.locator('.so-arten button[value=urogenital]').click()
        s.wait_for_url('**ok=**')
        self.assertEqual(self.sql('SELECT art FROM studien WHERE id = 8'), [('urogenital',)])

    def test_zwei_fenster(self):
        a, b = self.seite(8), self.seite(8)
        b.locator('#so-procedere').fill('Aus Fenster B')
        b.wait_for_timeout(1500)
        b.locator('#so-indikation-text').fill('nochmal B')   # dieselbe Seite darf weiter speichern
        b.wait_for_timeout(1500)
        self.assertEqual(b.locator('#so-bar .error').count(), 0)
        self.auf(a, 'o3')
        a.locator('textarea[name="t[o3]"]').fill('Aus Fenster A')
        a.wait_for_timeout(1500)
        self.assertIn('anderen Fenster', a.locator('#so-bar .error').inner_text())
        b.reload()
        self.assertEqual(b.locator('#so-procedere').input_value(), 'Aus Fenster B')

    def test_alles_normal_rueckgaengig_und_hinweis(self):
        s = self.seite(8)
        s.locator('#so-beurteilung').fill('Mein eigener Text.')
        self.auf(s, 'o1')
        s.locator('textarea[name="t[o1]"]').fill('Notiz')
        s.wait_for_timeout(1500)
        s.locator('#so-normal').click()
        s.wait_for_timeout(1000)
        self.assertEqual(s.locator('#so-bar .error').count(), 0, 'keine rote Meldung, wenn alles richtig lief')
        self.assertIn('eigene Beurteilung', s.locator('#so-bar .notice').inner_text())
        self.assertEqual(s.locator('textarea[name="t[o1]"]').input_value(), '')
        s.get_by_text('Rückgängig').first.click()
        s.wait_for_timeout(1000)
        self.assertEqual(s.locator('textarea[name="t[o1]"]').input_value(), 'Notiz')
        self.assertEqual(s.locator('#so-beurteilung').input_value(), 'Mein eigener Text.')

    def test_procedere_vorschlaege_haengen_an(self):
        self.sql("INSERT INTO bausteine (art, daten, geaendert) VALUES ('abdomen', ?, 1)", json.dumps({
            'titel': 'Abdomen', 'normal': 'Unauffällig.', 'werte': [], 'organe': [{'id': 'o1', 'name': 'Leber', 'bausteine': []}],
            'procedere': ['Kontrolle Sono Abdomen in 3 Monaten', 'MRT Leber', 'Kontrolle Labor in 4 Wochen']}))
        self.addCleanup(self.sql, "DELETE FROM bausteine WHERE art = 'abdomen'")
        s = self.seite(8)
        s.locator('#so-procedere').fill('Überweisung zur Gastroenterologie')
        v = s.locator('button[data-proc]')
        self.assertEqual(v.all_inner_texts(), ['MRT Leber', 'Kontrolle Labor in 4 Wochen'], 'die Kontrolle mit Abstand steht nur in den Blasen')
        for soll in ('; MRT Leber', ''):
            v.first.click()
            self.assertEqual(s.locator('#so-procedere').input_value(), 'Überweisung zur Gastroenterologie' + soll)

    def test_kontrollabstand_anklicken(self):
        s = self.seite(8)
        proc, tag = s.locator('#so-procedere'), s.locator('#so-recall input[name=recall_tag]')

        def blase(text):
            return s.locator('.so-abstand button', has_text=text)

        self.assertEqual(blase('keine Kontrolle').count(), 0)
        proc.fill('Diät')
        blase('6 Monate').click()
        tag.wait_for()
        self.assertEqual(proc.input_value(), 'Diät; Kontrolle Sono Abdomen in 6 Monaten')
        self.assertEqual(blase('6 Monate').get_attribute('aria-pressed'), 'true')
        sechs = tag.input_value()
        blase('2 Jahre').click()
        s.locator('.so-abstand button.on', has_text='2 Jahre').wait_for()
        self.assertEqual(proc.input_value(), 'Diät; Kontrolle Sono Abdomen in 2 Jahren', 'getauscht, nicht doppelt')
        self.assertGreater(tag.input_value(), sechs, 'das Datum wandert mit')
        self.assertEqual(s.evaluate('document.activeElement.value'), 'm24', 'der Fokus bleibt auf der Blase')
        blase('keine Kontrolle').click()
        tag.wait_for(state='detached')
        self.assertEqual(proc.input_value(), 'Diät')
        s.get_by_text('Rückgängig').first.click()
        tag.wait_for()
        self.assertEqual(proc.input_value(), 'Diät; Kontrolle Sono Abdomen in 2 Jahren')

    def test_vorgaenge_ohne_neu_laden(self):
        s = self.seite(8)
        s.goto(self.url + 'vorgaenge')
        s.evaluate('window.hier = 1')
        feld, zeilen = s.locator('#so-vg-q'), s.locator('.so-vg-tabelle tbody tr')
        alle = zeilen.count()
        feld.press_sequentially('muster', delay=40)
        s.locator('#so-vg-liste p', has_text='„muster“').wait_for()
        treffer = zeilen.count()
        self.assertTrue(0 < treffer < alle)
        self.assertEqual(s.evaluate('document.activeElement.id'), 'so-vg-q', 'der Cursor bleibt im Suchfeld')
        s.locator('a.vg-chip', has_text='Erledigt').click()
        s.locator('a.vg-chip.on', has_text='Erledigt').wait_for()
        self.assertTrue(0 < zeilen.count() < treffer, 'Suche und Filter gelten zusammen')
        self.assertTrue(s.url.endswith('/vorgaenge?stand=fertig'), 'kein Name in der Adresse: ' + s.url)
        zeilen.first.locator('a').click()
        s.locator('#patient-karte').wait_for()
        s.go_back()
        s.locator('#so-vg-liste p', has_text='„muster“').wait_for()
        self.assertEqual((feld.input_value(), s.url.endswith('?stand=fertig')), ('muster', True), 'zurück: Suche wie verlassen')
        s.evaluate('window.hier = 1')
        feld.fill('')
        s.locator('a[data-so-vg=heute]').click()
        s.locator('.zeitwahl [aria-current]', has_text='Tag').wait_for()
        s.locator('a[data-so-vg=zurueck]').click()
        s.locator('.zeitwahl a', has_text='Monat').click()
        s.locator('.zeitwahl [aria-current]', has_text='Monat').wait_for()
        s.locator('.so-vg-tag input[name=tag]').fill('2026-02-10')
        s.locator('.so-vorgaenge h2', has_text='Februar 2026').wait_for()
        self.assertEqual(s.evaluate('window.hier'), 1, 'die Seite wurde nie neu geladen')

    def tippen(self, s, feld, jahr):
        """11.11.<jahr> Ziffer für Ziffer (gilt in jeder Reihenfolge der Teile), langsamer als der Server antwortet."""
        feld.focus()
        for ziffer in '1111' + jahr:
            s.keyboard.press(ziffer)
            s.wait_for_timeout(250)

    def test_datum_tippen(self):
        """Während getippt wird, bleibt das Datumsfeld stehen (sonst begänne die Eingabe nach jeder Ziffer von vorn)."""
        s = self.seite(7)
        proc, termin = s.locator('#so-procedere'), s.locator('#so-recall input[type="date"]')
        proc.fill('')
        s.locator('#so-recall button[value="m6"]').click()
        s.locator('#so-recall button.on[value="m6"]').wait_for()
        sechs = termin.input_value()
        jahr = str(int(sechs[:4]) + 1)
        self.tippen(s, termin, jahr)
        s.locator('#so-recall', has_text='November ' + jahr).wait_for()
        self.assertEqual(termin.input_value(), jahr + '-11-11')
        # Geleert: Beim Verlassen gilt wieder der Abstand, und die Blasen sind nicht gesperrt
        termin.press('Backspace')
        self.assertEqual(termin.input_value(), '')
        s.locator('#so-recall button[value="m12"]').click()
        s.locator('#so-recall button.on[value="m12"]').wait_for()
        self.assertEqual(proc.input_value(), 'Kontrolle Sono Schilddrüse in 12 Monaten')
        s.locator('#so-recall button[value="keine"]').click()
        termin.wait_for(state='detached')
        self.assertEqual(s.evaluate('document.activeElement.name'), 'abstand', 'der Fokus bleibt bei den Blasen')
        s.goto(self.url + 'vorgaenge')
        tag = s.locator('#so-vg input[type="date"]')
        self.tippen(s, tag, '2025')
        s.locator('#so-vg h2', has_text='11.11.2025').wait_for()
        self.assertEqual((tag.input_value(), s.evaluate('document.activeElement.name')), ('2025-11-11', 'tag'))
        s.locator('#so-vg a[title="Weiter"]').click()
        s.locator('#so-vg h2', has_text='12.11.2025').wait_for()
        self.assertEqual((tag.input_value(), s.evaluate('document.activeElement.title')), ('2025-11-12', 'Weiter'))

    def test_beurteilung_geht_mit(self):
        s = self.seite(8)
        self.auf(s, 'o1')
        s.locator('.so-org[data-organ=o1] label.chip', has_text='Steatose II°').first.click()
        s.wait_for_timeout(800)
        feld = s.locator('#so-beurteilung')
        feld.press('Control+End')
        feld.press_sequentially(' Klinisch unauffällig.')
        s.wait_for_timeout(1500)
        s.locator('.so-org[data-organ=o1] label.chip', has_text='vergrößert').click()
        s.wait_for_timeout(1200)
        self.assertRegex(feld.input_value(), 'vergrößert.*Sonst unauffälliger Befund. Klinisch unauffällig.$')
        self.assertTrue(s.locator('#so-auto').is_visible())

    def test_neue_bilder(self):
        """Das siebte Bild kommt auch, wenn der Cursor im Feld steht; das Feld bleibt an seiner Stelle, nichts geht verloren."""
        self.sql('DELETE FROM bilder WHERE studie = 8 AND nr > 6')
        s = self.seite(8)
        self.assertIn('wenige', s.locator('#so-bilder-a').get_attribute('class'))
        self.auf(s, 'o8')
        s.locator('textarea[name="t[o8]"]').press_sequentially('Notiz')
        feld = s.locator('textarea[name="t[o8]"]')
        s.evaluate("document.querySelector('.so-org[data-organ=o8] .so-okopf').scrollIntoView({block: 'center'})")
        vorher = feld.bounding_box()['y']
        self.sql("INSERT INTO bilder (studie, nr, art, datei, sop, zeit, pdf, breite, hoehe) SELECT 8, 7, 'bild', '1.jpg', 'neu:7', 1, 0, 800, 600")
        s.locator('#so-bilder-a.viele').wait_for(timeout=20000)
        s.wait_for_timeout(400)
        self.assertLess(abs(feld.bounding_box()['y'] - vorher), 3)
        self.assertEqual(s.evaluate('document.activeElement.name'), 't[o8]')
        self.assertEqual(s.locator('textarea[name="t[o8]"]').input_value(), 'Notiz')

    def test_leiste_verdeckt_nichts(self):
        for breite in (1440, 1280, 1024, 390):
            for nr in (5, 7):
                with self.subTest(breite=breite, nr=nr):
                    s = self.seite(nr, breite=breite)
                    self.auf(s, 'o2')
                    s.locator('#so-beurteilung').focus()
                    for _ in range(45):
                        s.keyboard.press('Shift+Tab')
                        r = s.evaluate("""() => { const a = document.activeElement, b = document.getElementById('so-bar');
                            if (b.contains(a) || !a.closest('.so-arbeit')) return null;
                            const t = (a.closest('label') || a).getBoundingClientRect();
                            return [t.bottom <= 0 ? 0 : t.top, b.getBoundingClientRect().bottom, a.name || a.className]; }""")
                        if r is None:
                            break
                        self.assertGreaterEqual(r[0] + 1, r[1], r[2])
                    s.close()
        s = self.seite(8)
        s.evaluate('window.scrollTo(0, 700)')
        s.wait_for_timeout(200)
        self.assertGreaterEqual(s.locator('#so-bilder-a').bounding_box()['y'], s.locator('#so-bar').bounding_box()['y'] + s.locator('#so-bar').bounding_box()['height'])
        s.close()

    def test_bilderspalte_nur_mit_platz(self):
        for breite, spalte in ((1440, True), (1280, False), (1024, False), (390, False)):
            s = self.seite(8, breite=breite)
            b, u = s.locator('#so-bilder-a').bounding_box(), s.locator('#so-uebersicht').bounding_box()
            self.assertEqual(b['x'] > u['x'] + 50, spalte and s.locator('#so-bilder-a.viele').count() == 1, breite)
            self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth - window.innerWidth'), 0)
            self.auf(s, 'o1')
            s.locator('.so-org[data-organ=o1] button[name=neu]').first.click()
            s.locator('.so-herd').first.wait_for()
            self.assertTrue(s.evaluate("""() => { const h = document.querySelector('.so-herd').getBoundingClientRect();
                return [...document.querySelectorAll('.so-herd .so-herdkopf *')].every(e => e.getBoundingClientRect().right <= h.right); }"""), 'nichts ragt aus dem Kasten')
            s.close()
            self.sql("UPDATE studien SET status = 'bilder', befund = '' WHERE id = 8")

    def test_freier_befund_sofort_offen(self):
        self.sql("UPDATE studien SET art = 'frei' WHERE id = 8")
        self.assertTrue(self.seite(8).locator('.so-feld textarea').is_visible())

    def test_ohne_skript(self):
        k = self.browser.new_context(viewport={'width': 1440, 'height': 900}, java_script_enabled=False)
        try:
            s = k.new_page()
            s.goto(f'{self.url}?id=8&auf=o9#organ-o9')
            y = s.locator('.so-org[data-organ=o9] .so-okopf').bounding_box()['y']
            leiste = s.locator('#so-bar').bounding_box()
            self.assertTrue(leiste['y'] + leiste['height'] <= y < 900, 'der Sprung führt zum Abschnitt')
            a, b = (s.locator(f'.so-org[data-organ={o}] .so-ozeile').bounding_box() for o in ('o1', 'o2'))
            self.assertEqual(a['x'], b['x'], 'einspaltig')
        finally:
            k.close()


if __name__ == '__main__':
    unittest.main()
