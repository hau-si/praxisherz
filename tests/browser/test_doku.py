"""Doku im echten Browser (Chromium über Playwright, Mikrofon nachgestellt) gegen die Vorschau mit erfundenen Daten: Aufnahme bis zum Entwurf, Speichern
beim Tippen, zwei Fenster, Ausfall des Servers während der Aufnahme, Übertragen per GDT, schmale Fenster. Ohne Playwright übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_doku.py"""
import glob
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

FELDER = ('anamnese', 'befund', 'therapie', 'prozedere')


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Doku(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-doku-')
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp, PHP_CLI_SERVER_WORKERS='3')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        port = freier_port()
        cls.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT, env=env,
                                      stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
        warten_auf(port)
        cls.url = f'http://127.0.0.1:{port}/doku/'
        cls.pw = sync_playwright().start()
        try:
            cls.browser = cls.pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox', '--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'],
                                                 **({'executable_path': BROWSER} if BROWSER else {}))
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
        db = sqlite3.connect(f'{self.tmp}/doku/doku.db', timeout=10)
        try:
            zeilen = db.execute(anweisung, werte).fetchall()
            db.commit()
            return zeilen
        finally:
            db.close()

    def setUp(self):
        self.kontext = self.browser.new_context(viewport={'width': 1400, 'height': 900})
        self.kontext.set_default_timeout(20000)
        self.fehler = []

    def tearDown(self):
        self.kontext.close()
        self.assertEqual(self.fehler, [], 'Skriptfehler')

    def seite(self, pfad='', breite=0):
        s = self.kontext.new_page()
        if breite:
            s.set_viewport_size({'width': breite, 'height': 900})
        s.on('pageerror', lambda e: self.fehler.append(str(e)))
        s.on('console', lambda m: self.fehler.append(m.text) if 'Content Security Policy' in m.text else None)
        s.goto(self.url + pfad)
        s.wait_for_load_state('networkidle')
        return s

    def probe(self):
        """Neue Aufnahme, noch ohne Patient."""
        s = self.seite()
        s.locator('#gd-start').wait_for()
        return s

    def kennung(self, name):
        """Kennung des Gesprächs mit diesem Patienten aus der Liste (in der Datenbank steht er nur verschlüsselt)."""
        s = self.seite('?b=offen')
        z = s.locator('#gd-liste a', has_text=name).first.get_attribute('href')
        s.close()
        return z.split('s=')[1]

    @staticmethod
    def aufnehmen(s, sekunden=2):
        if s.locator('#gd-ja').count():
            s.locator('#gd-ja').check()
        s.locator('#gd-start').click()
        s.locator('#gd-laeuft').wait_for()
        s.wait_for_timeout(sekunden * 1000)
        s.locator('#gd-ende').click()

    def test_aufnahme_bis_entwurf(self):
        s = self.probe()
        vorher = self.sql('SELECT COUNT(*) FROM sitzungen')
        s.locator('#gd-start').click()
        self.assertIn('einverstanden', s.locator('#gd-tonfehler').inner_text())
        self.assertFalse(s.locator('#gd-laeuft').is_visible(), 'ohne Einverständnis nimmt nichts auf')
        self.assertEqual(self.sql('SELECT COUNT(*) FROM sitzungen'), vorher, 'die Seite allein legt nichts an')
        s.locator('#gd-ja').check()
        s.locator('#gd-start').click()
        s.locator('#gd-laeuft').wait_for()
        self.assertTrue(s.locator('#gd-text').get_attribute('readonly') is not None, 'während der Aufnahme ist das Gespräch fest')
        s.wait_for_timeout(1500)
        s.locator('#gd-pause').click()
        self.assertIn('es wird nichts aufgenommen', s.locator('#gd-wort').inner_text())
        uhr = s.locator('#gd-uhr').inner_text()
        s.wait_for_timeout(1500)
        self.assertEqual(s.locator('#gd-uhr').inner_text(), uhr, 'in der Pause steht die Uhr')
        s.locator('#gd-pause').click()
        s.wait_for_timeout(5500)       # mindestens ein Teil geht schon während der Aufnahme hinaus
        self.assertGreater(sum(os.path.getsize(f) for f in glob.glob(f'{self.tmp}/doku-ram/doku/ton/*')), 1000)
        s.locator('#gd-ende').click()
        s.locator('#gd-anamnese').and_(s.locator(':not(:placeholder-shown)')).wait_for()
        self.werte(s, '#gd-anamnese', 'Husten seit 3 Tagen.')
        self.assertIn('[Sprecher 2] Seit drei Tagen Husten.', s.locator('#gd-text').input_value())
        self.assertEqual(s.locator('#gd-befund').input_value(), '')
        self.assertIn('Noch ohne Patient', s.locator('#gd-grund').inner_text())
        self.assertEqual(glob.glob(f'{self.tmp}/doku-ram/doku/ton/*'), [], 'Ton nach der Erkennung gelöscht')
        # zweite Aufnahme: ohne neue Bestätigung, eigener Abschnitt, von Hand Geändertes bleibt
        s.locator('#gd-befund').fill('Lunge frei')
        self.text(s, '#gd-gesichert', 'Gespeichert')
        self.aufnehmen(s)
        self.werte(s, '#gd-text', '--- Aufnahme 2, ')
        self.assertEqual(s.locator('#gd-befund').input_value(), 'Lunge frei')
        self.assertIn('Das Gespräch hat sich geändert', s.locator('#gd-neu').inner_text())
        s.reload()
        self.assertEqual(s.locator('#gd-befund').input_value(), 'Lunge frei')

    def werte(self, s, wo, teil):
        for _ in range(80):
            if teil in s.locator(wo).input_value():
                return
            s.wait_for_timeout(250)
        self.fail(f'{wo}: {teil!r} fehlt in {s.locator(wo).input_value()!r}')

    def text(self, s, wo, teil):
        s.locator(wo, has_text=teil).wait_for()

    def test_diktat(self):
        """Diktieren geht ohne Haken: ins Feld (noch ein Klick beendet) und als eigener Abschnitt; was inzwischen getippt wurde, bleibt."""
        s = self.probe()
        mikro = s.locator('[data-diktat=befund]')
        mikro.click()
        self.text(s, '#gd-d-befund', 'Diktat läuft, 0:01')
        self.assertEqual(mikro.get_attribute('aria-pressed'), 'true')
        self.assertTrue(s.locator('#gd-text').get_attribute('readonly') is None, 'das Gespräch bleibt änderbar')
        if os.environ.get('DOKU_BILDER'):
            s.screenshot(path=os.environ['DOKU_BILDER'] + '/diktat.png', full_page=True)
        s.locator('#gd-befund').fill('Vorher getippt')
        s.locator('#gd-therapie').fill('Ruhe')
        s.wait_for_timeout(600)
        s.locator('[data-diktat=therapie]').click()       # das nächste Feld beendet das laufende Diktat
        self.text(s, '#gd-d-therapie', 'Diktat läuft')
        s.locator('#gd-d-befund').wait_for(state='hidden')       # fertig ist fertig, auch während woanders diktiert wird
        self.assertEqual(mikro.get_attribute('aria-pressed'), 'false')
        s.wait_for_timeout(1200)
        s.locator('[data-diktat=therapie]').click()
        self.werte(s, '#gd-befund', 'Seit drei Tagen Husten')
        self.werte(s, '#gd-therapie', 'Seit drei Tagen Husten')
        for feld, vor in (('befund', 'Vorher getippt'), ('therapie', 'Ruhe')):
            wert = s.locator(f'#gd-{feld}').input_value()
            self.assertTrue(wert.startswith(vor) and '[Sprecher' not in wert and wert.count('Seit drei') == 1, wert)
        self.assertFalse(s.locator('#gd-d-befund').is_visible())
        # Leerzeichen am Ende bleibt beim Tippen stehen, obwohl der Server es weglässt
        s.locator('#gd-anamnese').press_sequentially('Husten seit ')
        self.text(s, '#gd-gesichert', 'Gespeichert')
        s.wait_for_timeout(300)
        self.assertEqual(s.locator('#gd-anamnese').input_value(), 'Husten seit ')
        self.assertEqual(s.locator('#gd-text').input_value(), '')
        s.locator('#gd-diktat').click()
        self.text(s, '#gd-wort', 'Diktat läuft')
        s.wait_for_timeout(1200)
        s.get_by_role('button', name='Diktat beenden').click()
        self.werte(s, '#gd-text', '--- Diktat, ')
        self.assertTrue(s.locator('#gd-ja').count(), 'für das Gespräch bleibt der Haken nötig')
        s.reload()
        self.assertIn('Vorher getippt', s.locator('#gd-befund').input_value())

    def test_danach_zu_tun(self):
        """Nichts ist angehakt; anhaken, dazuschreiben, mit einem Klick an den Empfang, dort abhaken."""
        s = self.seite('?s=00000000000000000000000000004711')
        karte = s.locator('#gd-danach')
        self.assertEqual(karte.locator('input:checked').count(), 0)
        knopf = s.locator('#gd-danach-geben')
        knopf.click()
        self.assertTrue(s.locator('.error:visible').count(), 'ohne Auswahl steht der Grund da')
        karte.get_by_text('Bescheinigung für den Arbeitgeber').click()
        karte.get_by_text('Rezept vorbereiten').click()
        s.locator('#gd-danach-neu').fill('Befund faxen')
        s.locator('#gd-danach-neu').press('Enter')
        self.assertEqual(knopf.inner_text().strip(), '3 Aufgaben an den Empfang geben')
        # Angehaktes geht nicht still verloren: weder beim Übertragen noch beim Wechsel in der Liste
        s.locator('#gd-senden').click()
        self.text(s, '.error', 'noch etwas angehakt')
        s.locator('#gd-liste a[href]').last.click()
        self.assertIn('4711', s.url)
        knopf.click()
        self.text(s, '#gd-danach .gd-gabe', 'Befund faxen')
        e = self.seite('aufgaben')
        block = e.locator('.gd-auftrag', has_text='Befund faxen')
        self.assertIn('Mustermann, Max', block.inner_text())
        block.locator('.gd-aufgabe', has_text='Befund faxen').get_by_role('button', name='Erledigt').click()
        e.locator('.notice', has_text='Erledigt').wait_for()
        self.assertEqual(e.locator('.gd-aufgabe', has_text='Befund faxen').count(), 0)
        s.reload()
        self.text(s, '#gd-danach .gd-gabe', 'erledigt')
        # neues Gespräch: erst der Patient, dann entsteht es mit dem Weitergeben von selbst
        s = self.probe()
        s.locator('#gd-danach').get_by_text('Blutabnahme').click()
        s.locator('#gd-danach-geben').click()
        self.text(s, '.error', 'Noch ohne Patient')
        self.waehlen(s, 'Musterfrau')
        s.locator('#gd-danach-geben').click()
        self.text(s, '#gd-danach .gd-gabe', 'Blutabnahme')

    def test_neue_vorschlaege_behalten_angehaktes(self):
        """Sucht die KI noch einmal, bleibt Angehaktes stehen, auch wenn der neue Vorschlag fehlt; kommt er wieder, steht er nur einmal da."""
        s = self.seite('?s=00000000000000000000000000004711')
        punkt = '<label class="gd-haken"><input type="checkbox" name="punkte[]" value="{0}"><span>{0}</span></label>'
        termin, labor = punkt.format('Termin in zwei Wochen'), punkt.format('Labor holen')
        karten = [termin + labor, '<p class="gd-wartet">Die KI sucht …</p>', labor, termin]
        dran = []

        def antwort(r):
            a = r.fetch()
            j = a.json()
            j.update(danach=karten[min(len(dran), 3)], wartet=False)
            dran.append(1)
            r.fulfill(response=a, json=j)
        s.route('**/speichern', antwort)
        haken = s.locator('#gd-danach input[value="Termin in zwei Wochen"]')
        for i, wort in enumerate(('eins', 'zwei', 'drei', 'vier')):
            s.locator('#gd-text').press_sequentially(' ' + wort)
            self.text(s, '#gd-gesichert', 'Gespeichert')
            s.wait_for_timeout(200)
            if i == 0:
                haken.check()
            self.assertEqual((haken.count(), haken.is_checked()), (1, True), wort)
        haken.uncheck()

    def test_abgelehntes_diktat_sperrt_nichts(self):
        """Lehnt der Server ein Diktat endgültig ab, steht der Grund da, und die Seite geht normal weiter."""
        s = self.probe()
        s.route('**/aufnahme-teil', lambda r: r.fulfill(status=422, json={'ok': False, 'error': 'Diese Aufnahme gibt es nicht mehr.'}))
        s.locator('[data-diktat=befund]').click()
        self.text(s, '#gd-tonfehler', 'gibt es nicht mehr')
        s.unroute('**/aufnahme-teil')
        s.locator('#gd-liste a[href]').last.click()
        s.wait_for_url('**?s=*')

    def test_server_weg_waehrend_der_aufnahme(self):
        """Fällt die Verbindung aus, läuft die Aufnahme weiter und wird vollständig nachgereicht."""
        s = self.probe()
        s.locator('#gd-ja').check()
        s.locator('#gd-start').click()
        s.locator('#gd-laeuft').wait_for()
        s.route('**/aufnahme-teil', lambda r: r.abort())
        self.text(s, '#gd-tonfehler', 'Keine Verbindung zum Server')
        s.locator('#gd-ende').click()
        s.wait_for_timeout(1000)
        s.unroute('**/aufnahme-teil')
        self.werte(s, '#gd-anamnese', 'Husten')
        self.assertFalse(s.locator('#gd-tonfehler').is_visible())

    def test_zwei_fenster(self):
        """Wer zuletzt speichert, überschreibt den anderen nicht; sein Text bleibt sichtbar stehen."""
        k = self.kennung('Beispiel, Tom')
        a, b = self.seite(f'?s={k}'), self.seite(f'?s={k}')
        a.locator('#gd-befund').fill('aus Fenster A')
        self.text(a, '#gd-gesichert', 'Gespeichert')
        b.locator('#gd-befund').fill('aus Fenster B')
        self.text(b, '#gd-gesichert', 'Nicht gespeichert')
        self.assertEqual(b.locator('#gd-befund').input_value(), 'aus Fenster B')
        self.assertTrue(b.locator('.error[role=alert]:visible').count(), 'der Grund steht da')
        a.reload()
        self.assertEqual(a.locator('#gd-befund').input_value(), 'aus Fenster A')

    def test_uebertragen_per_gdt(self):
        k = self.kennung('Musterfrau, Erika')
        s = self.seite(f'?s={k}')
        self.assertIn('Der Entwurf ist noch leer', s.locator('#gd-grund').inner_text())
        s.locator('#gd-anamnese').fill('Husten')
        self.text(s, '#gd-gesichert', 'Gespeichert')
        s.locator('#gd-senden').click()
        self.assertEqual(glob.glob(f'{self.tmp}/doku-gdt/gdt-*'), [], 'ohne Haken geht nichts hinaus')
        s.locator('#gd-geprueft').check()
        s.locator('#gd-therapie').fill('Ruhe')
        self.assertFalse(s.locator('#gd-geprueft').is_checked(), 'eine Änderung nimmt die Bestätigung zurück')
        s.locator('#gd-geprueft').check()
        s.locator('#gd-senden').dblclick(no_wait_after=True)      # sofort nach dem Tippen, doppelt geklickt
        s.locator('.gd-fertig').wait_for()
        d = glob.glob(f'{self.tmp}/doku-gdt/gdt-*.json')
        self.assertEqual(len(d), 1)
        j = json.loads(pathlib.Path(d[0]).read_text())
        self.assertEqual((j['text'], j['patient']['nummer'], j['platz']), ('ANAMNESE\nHusten\n\nTHERAPIE\nRuhe', '1208', '0123456789abcdef'))
        # Der PC meldet zurück: ohne Neuladen
        n = pathlib.Path(d[0]).stem[4:]
        os.unlink(d[0])
        pathlib.Path(f'{self.tmp}/doku-gdt/quittung-{n}.json').write_text(json.dumps({'stand': 'ok', 'text': '', 'zeit': 1}))
        s.locator('#gd-gdt.ok').wait_for()

    def waehlen(self, s, name):
        s.locator('#gd-wahl input[type=search], #gd-wahl input').first.fill(name)
        s.locator('#gd-wahl').get_by_text(name).first.click()

    def test_spaeter_zuordnen(self):
        """Erst aufnehmen, dann oben den Patienten wählen: Die Zeile links zieht mit, danach geht der Eintrag an seine Nummer."""
        s = self.probe()
        s.locator('#gd-anamnese').fill('Rückenschmerz seit gestern')
        self.text(s, '#gd-gesichert', 'Gespeichert')
        self.assertRegex(s.url, r's=[0-9a-f]{32}$')
        self.text(s, '#gd-liste .aktiv', 'Ohne Patient')
        self.text(s, '#gd-grund', 'Noch ohne Patient')
        s.reload()
        s.wait_for_load_state('networkidle')
        zwei = self.seite('?' + s.url.split('?')[1])
        self.waehlen(s, 'Mustermann')
        self.text(s, '#gd-liste .aktiv', 'Mustermann, Max')
        s.locator('#gd-grund').wait_for(state='hidden')
        # das zweite Fenster zeigte noch „ohne Patient“: seine Wahl überschreibt nichts
        self.waehlen(zwei, 'Musterfrau')
        zwei.wait_for_timeout(1500)
        s.reload()
        self.text(s, '.pk-platz .patient-karte', 'Mustermann, Max')
        self.assertEqual(s.locator('#gd-anamnese').input_value(), 'Rückenschmerz seit gestern')
        # Patient wieder heraus, der Text bleibt
        s.get_by_role('button', name='Patient entfernen').click()
        s.locator('.loeschen-frage').get_by_role('button', name='Ja, löschen').click()
        s.locator('#gd-wahl').wait_for()
        self.text(s, '#gd-liste .aktiv', 'Ohne Patient')
        self.assertEqual(s.locator('#gd-anamnese').input_value(), 'Rückenschmerz seit gestern')

    def test_erst_patient_dann_aufnahme(self):
        s = self.probe()
        self.waehlen(s, 'Mustermann')
        s.locator('#gd-wahl .patient-karte').wait_for()
        self.assertNotIn('?s=', s.url, 'Wählen allein legt nichts an')
        self.aufnehmen(s)
        self.text(s, '#gd-liste .aktiv', 'Mustermann, Max')
        # „+“ führt zu einer neuen Aufnahme; der Patient des Tabs bleibt oben stehen
        self.werte(s, '#gd-anamnese', 'Husten')
        s.locator('#gd-plus').click()
        s.wait_for_url(lambda u: 's=' not in u)
        s.locator('#gd-wahl .patient-karte', has_text='Mustermann').wait_for()
        self.assertEqual(s.locator('#gd-anamnese').input_value(), '')

    def test_ohne_haken(self):
        """Der Admin hat beide Haken ausgeschaltet: aufnehmen und übertragen gehen mit je einem Klick."""
        s = self.seite('einstellungen#bestaetigungen')
        for art in ('Haken vor der Aufnahme', 'Haken vor dem Übertragen'):
            s.get_by_role('switch', name=art).click()
            s.locator('#bestaetigungen [role=switch][aria-checked=false]').first.wait_for()
            s.wait_for_load_state('networkidle')
        if os.environ.get('DOKU_BILDER'):
            s.screenshot(path=os.environ['DOKU_BILDER'] + '/haken.png')
        try:
            s = self.probe()
            self.waehlen(s, 'Mustermann')
            s.locator('#gd-wahl .patient-karte').wait_for()
            self.aufnehmen(s)
            self.werte(s, '#gd-anamnese', 'Husten')
            s.locator('#gd-senden').click()
            s.locator('.gd-fertig').wait_for()
        finally:
            self.sql("DELETE FROM einstellungen WHERE name = 'bestaetigungen'")
            for d in glob.glob(f'{self.tmp}/doku-gdt/gdt-*'):
                os.unlink(d)

    def test_von_selbst_aus_t2med(self):
        """Eingeschaltet: Nach dem Aufruf aus T2med beginnt die Aufnahme mit dem Haken, ohne Haken sofort; neu laden beginnt nichts."""
        s = self.seite('einstellungen#von-selbst')
        schalter = s.get_by_role('switch', name='Beim Aufruf aus T2med gleich aufnehmen')
        self.assertEqual(schalter.get_attribute('aria-checked'), 'false', 'ab Werk aus')
        schalter.click()
        s.locator('#von-selbst [role=switch][aria-checked=true]').wait_for()
        if os.environ.get('DOKU_BILDER'):
            s.screenshot(path=os.environ['DOKU_BILDER'] + '/von-selbst.png')

        def aufrufen():
            s = self.seite()
            s.locator('#gd-anamnese').fill('x')          # legt das Gespräch an
            self.text(s, '#gd-gesichert', 'Gespeichert')
            nr = s.url.split('s=')[1]
            s.route('**/doku/start-einloesen', lambda r: r.fulfill(json={'ziel': '/doku/?s=' + nr, 'aufnehmen': nr}))
            s.goto('about:blank')
            s.goto(self.url + '#launch=' + 'b' * 64 + '&m=doku')
            s.wait_for_url('**s=' + nr)
            return s
        try:
            s = aufrufen()
            s.locator('#gd-gleich').wait_for()
            self.assertFalse(s.locator('#gd-ja').is_checked(), 'nie vorangekreuzt')
            self.assertFalse(s.locator('#gd-laeuft').is_visible())
            s.locator('#gd-ja').check()
            s.locator('#gd-laeuft').wait_for()
            s.wait_for_timeout(1500)
            s.locator('#gd-ende').click()
            self.werte(s, '#gd-text', 'Husten')
            s.reload()
            s.wait_for_load_state('networkidle')
            self.assertFalse(s.locator('#gd-laeuft').is_visible(), 'neu laden beginnt nichts')
            self.sql("INSERT OR REPLACE INTO einstellungen (name, wert) VALUES ('bestaetigungen', ?)", json.dumps({'einverstanden': {'name': 'Chef', 'zeit': 1}}))
            s = aufrufen()
            s.locator('#gd-laeuft').wait_for()
            s.wait_for_timeout(1500)
            s.locator('#gd-ende').click()
            self.werte(s, '#gd-text', 'Husten')
        finally:
            self.sql("DELETE FROM einstellungen WHERE name IN ('bestaetigungen', 'von_selbst')")

    TAB = '''{id: '0123456789abcdef', zeit: Date.now(), modul: 'sono', pfad: '/sono', ref: 'ctx-1', csrf: 'x', name: 'Max Mustermann',
        geburtsdatum: '1970-04-01', nummer: '4711', geschlecht: 'male'}'''

    def test_patient_aus_anderem_modul(self):
        """In Sono aus T2med geöffnet: steht in Doku gleich oben, die neue Aufnahme bekommt seinen Zugang; vorhandene ohne Patient bekommen niemanden."""
        s = self.seite()
        s.evaluate(f"sessionStorage.setItem('ph-patient', JSON.stringify({self.TAB}))")
        geholt = []
        s.route('**/sono/patient-uebergabe', lambda r: (geholt.append(r.request.post_data), r.fulfill(json={'code': 'a' * 32})))
        s.route('**/doku/uebergabe-einloesen', lambda r: r.fulfill(json={'patient': {'kontext': 'ctx-1', 'name': 'Max Mustermann'}}))
        s.reload()
        s.wait_for_load_state('networkidle')
        s.locator('#gd-wahl .patient-karte', has_text='Mustermann').wait_for()
        self.assertIn('ziel=doku', geholt[0])
        with s.expect_request('**/doku/neu') as anfrage:
            s.locator('#gd-anamnese').fill('Husten')
        self.assertEqual(json.loads(anfrage.value.post_data)['kontext'], 'ctx-1')
        self.text(s, '#gd-liste .aktiv', 'Mustermann, Max')
        self.assertEqual(s.evaluate("JSON.parse(sessionStorage.getItem('ph-patient')).modul"), 'sono', 'der Zugang bleibt für die anderen Module')
        s.locator('#gd-plus').click()
        s.locator('#gd-wahl .patient-karte', has_text='Mustermann').wait_for()
        self.assertEqual(len(geholt), 1, 'nur einmal geholt')

    def test_patient_ohne_zugang_bleibt(self):
        """Sono gibt den Zugang nicht mehr her: Der Patient bleibt trotzdem stehen, und ein in Doku geöffneter gilt danach im Tab."""
        s = self.seite()
        s.evaluate(f"sessionStorage.setItem('ph-patient', JSON.stringify({self.TAB}))")
        s.route('**/sono/patient-uebergabe', lambda r: r.fulfill(status=409, json={'error': 'Der T2med-Zugang ist abgelaufen.'}))
        s.reload()
        self.text(s, '#gd-wahl .patient-karte', 'Mustermann')
        s.locator('#gd-liste a', has_text='Beispiel, Tom').click()
        s.locator('.pk-platz .patient-karte', has_text='Beispiel').wait_for()
        # Die Karte kommt vom Server, gemerkt wird der Patient erst, wenn core.js gelaufen ist
        for _ in range(100):
            if (nummer := s.evaluate("JSON.parse(sessionStorage.getItem('ph-patient')).nummer")) == '1310':
                break
            s.wait_for_timeout(50)
        self.assertEqual(nummer, '1310')

    def test_liste_filtern(self):
        s = self.seite()
        s.locator('#gd-suche').fill('beisp tom')
        self.assertEqual(s.locator('#gd-liste .vg-zeile:visible').count(), 1)
        s.locator('#gd-suche').fill('gibtesnicht')
        self.assertEqual(s.locator('#gd-liste .vg-zeile:visible').count(), 0)

    def test_ohne_recht_zum_uebertragen(self):
        s = self.seite(f"?s={self.kennung('Mustermann, Max')}&als=carla")
        self.assertEqual(s.locator('#gd-senden').count(), 0)
        self.assertTrue(s.locator('#gd-anamnese').is_visible())

    def test_zahl_und_breiten(self):
        """Jede Breite: nichts schiebt waagrecht, der Hauptknopf ist zu sehen; über 1300 px stehen Gespräch und Entwurf nebeneinander, darunter ist das Gespräch zu."""
        k = '00000000000000000000000000004711'       # feste Kennung der Vorschau
        bilder = os.environ.get('DOKU_BILDER')
        for breite in (1500, 1400, 1024, 820, 390):
            with self.subTest(breite=breite):
                for name, pfad in (('gespraech', f'?s={k}'), ('offen', '?b=offen'), ('einstellungen', 'einstellungen'), ('aufgaben', 'aufgaben'), ('leer', '')):
                    s = self.seite(pfad, breite)
                    self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0, f'{name}: waagrecht zu breit')
                    if name == 'gespraech':
                        self.assertIn('600 mg', s.locator('#gd-z-therapie').inner_text())
                        self.assertFalse(s.locator('#gd-z-anamnese').is_visible(), s.locator('#gd-z-anamnese').inner_text())
                        g, e = s.locator('#gd-gespraech').bounding_box(), s.locator('.gd-entwurf').bounding_box()
                        self.assertEqual(s.locator('#gd-text').is_visible(), breite > 1300)
                        self.assertEqual(abs(g['y'] - e['y']) < 2, breite > 1300, 'nebeneinander')
                        self.assertTrue(s.locator('#gd-senden').is_visible())
                    if name in ('gespraech', 'leer'):
                        karte, mikro = s.locator('.gd-aufnahme').bounding_box(), s.locator('#gd-mikrowahl').bounding_box()
                        self.assertLessEqual(mikro['x'] + mikro['width'], karte['x'] + karte['width'], 'Mikrofonwahl ragt hinaus')
                    if name in ('gespraech', 'offen', 'leer'):
                        liste, arbeit = s.locator('#gd-spalte').bounding_box(), s.locator('.gd-arbeit').bounding_box()
                        if breite > 1000:
                            self.assertLess(liste['x'], arbeit['x'], 'Liste links')
                        else:
                            self.assertEqual(liste['y'] < arbeit['y'], name == 'offen', 'schmal: erst die Arbeit, außer jemand will die Liste')
                        self.assertEqual(s.locator('#gd-zurliste:visible').count(), int(breite <= 1000 and name != 'offen'), 'schmal: oben der Sprung zur Liste')
                    if bilder:
                        s.screenshot(path=f'{bilder}/{name}-{breite}.png', full_page=True)
                    s.close()

    def test_start_aus_t2med_ohne_code_in_der_adresse(self):
        """Der Startcode steht hinter „#“ und verschwindet sofort; ein abgelaufener wird erklärt."""
        s = self.seite('#launch=' + 'a' * 64 + '&m=doku')
        self.text(s, '.error', 'Startlink abgelaufen')
        self.assertNotIn('launch', s.url)


if __name__ == '__main__':
    unittest.main()
