"""„Termin geben“ am Anliegen im echten Browser (Chromium über Playwright): die Module Telefon und Kalender zusammen, erfundene Daten. Ein Klick vergibt, schickt die SMS
und erledigt; „Rückgängig“ nimmt alles zusammen zurück; Abbruch nach jedem Schritt; „Andere Zeit“; belegte Zeit; verlegt und abgesagt; ohne SMS; ohne Kalender; Handy.
Ohne Playwright übersprungen. Aufruf: python3 -B -m unittest -v tests/browser/test_termin_anliegen.py"""
import datetime
import glob
import json
import os
import pathlib
import re
import shutil
import subprocess
import sys
import tempfile
import unittest
import zoneinfo

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from test_ablaeufe import BROWSER, ROOT, freier_port, sync_playwright, warten_auf  # noqa: E402

# Für den Kalender ist es ein Dienstag in frühestens einer Woche, 9:32 Uhr (das Telefon rechnet mit der wirklichen Uhr, der Termin liegt also immer in der Zukunft)
HEUTE = datetime.date.today() + datetime.timedelta(days=7)
HEUTE += datetime.timedelta(days=(1 - HEUTE.weekday()) % 7)
JETZT = str(int(datetime.datetime(HEUTE.year, HEUTE.month, HEUTE.day, 9, 32, tzinfo=zoneinfo.ZoneInfo('Europe/Berlin')).timestamp()))
KOPF = ('require $argv[1] . "/core/php/modul/Praxisherz.php"; require $argv[1] . "/modules/kalender/src/bootstrap.php"; $z = $argv[2];'
        'PraxisherzKalender\\Speicher::$data = "$z/kalender";'
        '$k = new PraxisherzModul("kalender", ["PRAXISHERZ_BENUTZER" => "carla", "PRAXISHERZ_NAME" => "Carla%20Muster"], "$z/verbindungen", "$z/schluessel"); ')
TELEFON = ('require $argv[1] . "/core/php/modul/Praxisherz.php"; $z = $argv[2]; require $argv[1] . "/modules/telefon/src/bootstrap.php";'
           'PraxisherzTelefon\\Anlage::$data = "$z/telefon";'
           '$k = new PraxisherzModul("telefon", ["PRAXISHERZ_BENUTZER" => "anna", "PRAXISHERZ_NAME" => "Anna%20Beispiel"], "$z/verbindungen", "$z/schluessel"); ')


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class TerminAmAnliegen(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-tka-')
        cls.env = dict(os.environ, VORSCHAU_DATEN=cls.tmp, PHP_CLI_SERVER_WORKERS='4', PRAXISHERZ_KALENDER_JETZT=getattr(cls, 'jetzt', JETZT), TZ='Europe/Berlin',
                       PRAXISHERZ_PATIENTEN_ORDNER=cls.tmp + '/patienten', PRAXISHERZ_PATIENTEN_MELDUNGEN=cls.tmp + '/meldungen')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, env=cls.env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        os.makedirs(cls.tmp + '/meldungen', exist_ok=True)
        cls.env = dict(cls.env, PRAXISHERZ_TELEFON_KALENDER=cls.tmp + '/austausch/kalender_telefon', PRAXISHERZ_KALENDER_TELEFON=cls.tmp + '/austausch/kalender_telefon',
                       PRAXISHERZ_DATEN=cls.tmp + '/telefon')
        subprocess.run(['php', '-r', 'require "core/php/Verzeichnis.php"; $v = "Praxisherz\\Core\\Verzeichnis"; $v::$ordner = $argv[1] . "/patienten";'
                        '$v::speichern((int)($v::nachPatientennummer("4711")["rid"] ?? 0), ["nummer" => "4711", "vorname" => "Max", "nachname" => "Mustermann",'
                        '"geburt" => "01.04.1970", "handy" => "0151 23456789"], "patient");'
                        '$v::speichern(0, ["nummer" => "4790", "vorname" => "Pia", "nachname" => "Probe", "geburt" => "02.05.1980"], "patient");', cls.tmp],
                       cwd=ROOT, env=cls.env, check=True, stdout=subprocess.DEVNULL)
        port = freier_port()
        cls.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT, env=cls.env,
                                      stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
        warten_auf(port)
        cls.url = f'http://127.0.0.1:{port}'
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

    @classmethod
    def php(cls, code, *mehr):
        r = subprocess.run(['php', '-r', code, str(ROOT), cls.tmp, *mehr], cwd=ROOT, env=cls.env, check=True, capture_output=True, text=True)
        return r.stdout

    def setUp(self):
        # Jeder Ablauf beginnt mit leerem Kalender und ohne Anliegen
        for muster in ('kalender-ausgang/*', 'kalender/kalender.db*', 'austausch/kalender_telefon/*/*', 'telefon/kalendertermine.json',
                       'telefon/kienzlefon/vorgaenge/*.*', 'telefon/kienzlefon/vorgaenge/*/*', 'meldungen/*'):
            for f in glob.glob(f'{self.tmp}/{muster}'):
                if os.path.isfile(f):
                    os.unlink(f)
        self.php(KOPF + 'PraxisherzKalender\\Terminarten::zeitenSpeichern($k, "akut", ["mo" => "10-11", "di" => "10-11", "mi" => "8-9", "do" => "10-11", "fr" => "10-11"]);'
                 'PraxisherzKalender\\T2medSperre::bestaetigen();')

    def seite(self, breite=1440, hoehe=1000, als=''):
        kontext = self.browser.new_context(viewport={'width': breite, 'height': hoehe}, locale='de-DE')
        if als:
            kontext.add_cookies([{'name': 'vorschau_als', 'value': als, 'url': self.url}])
        self.addCleanup(kontext.close)
        s = kontext.new_page()
        s.set_default_timeout(10000)
        s.fehler = []
        s.on('pageerror', lambda e: s.fehler.append(str(e)))
        return s

    def anliegen(self, **mehr):
        """Neues Anliegen von Max Mustermann (Termin wegen Rückenschmerzen); gibt die Kennung zurück."""
        return self.php(TELEFON + 'echo PraxisherzTelefon\\Vorgaenge::anlegen($k, json_decode($argv[3], true));',
                        json.dumps({'nummer': '4711', 'telefon': '0151 23456789', 'art': 'termin', 'text': 'Rückenschmerzen seit gestern, hätte gern einen Termin'} | mehr))

    def ort(self, kennung):
        return self.php(TELEFON + 'echo PraxisherzTelefon\\Vorgaenge::ort($argv[3]);', kennung)

    def termine(self, kennung):
        """Termine des Kalenders zu diesem Anliegen: Stand und Beginn."""
        return json.loads(self.php(KOPF + 'echo json_encode(PraxisherzKalender\\Speicher::zeilen("SELECT t.id, t.beginn, t.stand '
                                   'FROM termine t JOIN vorgaenge v ON v.termin = t.id WHERE v.vorgang = ?", [$argv[3]]));', kennung))

    def sms(self):
        return [json.loads(pathlib.Path(f).read_text()) for f in glob.glob(self.tmp + '/kalender-ausgang/*.json')]

    def oeffnen(self, s, kennung, bereich='neu'):
        s.goto(f'{self.url}/telefon/?bereich={bereich}&id={kennung}')

    def zeiten(self, s):
        s.locator('[data-tg-zeit]').first.wait_for()
        return s.locator('[data-tg-zeit]')

    def gruene(self, s):
        return s.evaluate("[...document.querySelectorAll('.tf-vorgang button.primary')].filter((b) => b.getBoundingClientRect().height > 0).length")

    def test_1_ein_klick_und_rueckgaengig(self):
        a = self.anliegen()
        s = self.seite()
        self.oeffnen(s, a)
        z = self.zeiten(s)
        self.assertEqual(z.count(), 3)
        self.assertEqual(z.first.inner_text().strip(), 'Heute 10:00')
        self.assertEqual(self.gruene(s), 1)                                               # nie zwei grüne Knöpfe
        self.assertIn('primary', z.first.get_attribute('class'))
        self.assertIn('10:00 Uhr', s.locator('[data-tg-sms]').inner_text())               # was hinausgeht, steht vorher da
        self.assertEqual(self.termine(a), [])                                             # von selbst wird nichts vergeben
        z.first.click()
        meldung = s.locator('.notice.tf-rueck')
        meldung.wait_for()
        self.assertRegex(meldung.inner_text(), r'Termin Di \d\d\.\d\d\., 10:00 Uhr vergeben\. SMS wird gleich verschickt\. Erledigt: Max Mustermann, Termin')
        self.assertEqual(self.ort(a), 'erledigt')
        self.assertEqual(len(self.sms()), 1)
        self.assertNotIn('Rücken', json.dumps(self.sms(), ensure_ascii=False))
        self.assertEqual(len(self.termine(a)), 1)
        meldung.get_by_role('button', name='Rückgängig').click()
        s.get_by_text('Das Anliegen ist wieder offen.').wait_for()
        self.assertEqual(self.ort(a), 'offen')
        self.assertEqual(self.sms(), [])
        self.oeffnen(s, a)
        self.assertEqual(self.zeiten(s).first.inner_text().strip(), 'Heute 10:00')        # die Zeit ist wieder frei
        self.assertEqual(s.fehler, [])

    # ---- Abbruch nach jedem Schritt -----------------------------------------------------------------------------------

    def test_2_abbruch_vor_dem_kalender(self):
        """Nach der Übergabe geht der Browser zu: nichts vergeben, nichts verschickt, Anliegen offen. Die Übergabe allein kann nichts auslösen."""
        a = self.anliegen()
        s = self.seite()
        weg = []
        # Die Anfrage verlässt den Browser nicht. Nur anhalten genügt nicht: Beim Schließen lässt Chromium angehaltene Anfragen manchmal doch noch hinaus –
        # dann kommt der Klick an und der Termin steht zu Recht (test_6).
        s.route('**/kalender/anliegen', lambda r: (weg.append(json.loads(r.request.post_data)['aktion']), r.abort()))
        self.oeffnen(s, a)
        z = self.zeiten(s)
        with s.expect_event('requestfailed', lambda r: r.url.endswith('/kalender/anliegen')):
            z.first.click()
        s.context.close()
        self.assertEqual((weg[0], self.ort(a), self.termine(a), self.sms()), ('vergeben', 'offen', [], []))

    def test_3_anfrage_kommt_nicht_an(self):
        """Der Kalender hat den Klick nie gesehen: Es wird nachgefragt, dann steht klar da, dass nichts vergeben wurde; der nächste Klick geht."""
        a = self.anliegen()
        s = self.seite()
        weg = []

        def sperre(r):
            if not weg and json.loads(r.request.post_data)['aktion'] == 'vergeben':
                weg.append(1)
                r.abort()
            else:
                r.continue_()
        s.route('**/kalender/anliegen', sperre)
        erste = []
        s.on('request', lambda r: erste.append((r.headers, r.post_data)) if r.url.endswith('/kalender/anliegen') and '"vergeben"' in r.post_data else None)
        self.oeffnen(s, a)
        self.zeiten(s).first.click()
        s.get_by_text('Wird geprüft').wait_for()
        s.get_by_text('Es wurde nichts vergeben. Bitte noch einmal klicken.').wait_for(timeout=20000)
        self.assertEqual((self.ort(a), self.termine(a), self.sms()), ('offen', [], []))
        spaet = s.request.post(self.url + '/kalender/anliegen', headers={k: v for k, v in erste[0][0].items() if k in ('content-type', 'x-praxisherz-csrf')}, data=erste[0][1])
        self.assertEqual((spaet.status, self.termine(a)), (422, []))                       # die Anfrage war nur langsam: Die Auskunft bleibt wahr
        self.zeiten(s).first.click()
        s.locator('.notice.tf-rueck').wait_for()
        self.assertEqual((self.ort(a), len(self.termine(a)), len(self.sms())), ('erledigt', 1, 1))

    def test_4_antwort_verloren(self):
        """Der Kalender hat vergeben, seine Antwort kam nicht an: Nachgefragt wird mit derselben Kennung, vergeben wird nur einmal."""
        a = self.anliegen()
        s = self.seite()

        def verlieren(r):
            if json.loads(r.request.post_data)['aktion'] == 'vergeben':
                r.fetch()
                r.abort()
            else:
                r.continue_()
        s.route('**/kalender/anliegen', verlieren)
        self.oeffnen(s, a)
        self.zeiten(s).first.click()
        s.locator('.notice.tf-rueck', has_text='SMS wird gleich verschickt').wait_for()
        self.assertEqual((self.ort(a), len(self.termine(a)), len(self.sms())), ('erledigt', 1, 1))

    def test_5_kalender_antwortet_gar_nicht_mehr(self):
        """Weder Antwort noch Nachfrage: Es steht „Nicht sicher“ da, mit dem Weg in den Kalender. Der nächste Blick auf die Liste zeigt den wirklichen Stand."""
        a = self.anliegen()
        s = self.seite()

        def tot(r):
            if json.loads(r.request.post_data)['aktion'] == 'vergeben':
                r.fetch()
            r.abort()
        s.route('**/kalender/anliegen', tot)
        self.oeffnen(s, a)
        self.zeiten(s).first.click()
        s.get_by_text('Nicht sicher, ob der Termin steht. Bitte im Kalender nachsehen.').wait_for(timeout=20000)
        self.assertTrue(s.get_by_role('link', name='Im Kalender nachsehen').is_visible())
        self.oeffnen(s, a)
        s.locator('#tf-kalendertermin', has_text='10:00 Uhr').wait_for()
        self.assertEqual((self.ort(a), len(self.termine(a)), len(self.sms())), ('erledigt', 1, 1))

    def test_6_browser_geht_nach_dem_vergeben_zu(self):
        a = self.anliegen()
        s = self.seite()
        zu = []
        s.route('**/telefon/**', lambda r: r.abort() if zu else r.continue_())
        s.route('**/kalender/anliegen', lambda r: (zu.append(1), r.continue_()))           # ab jetzt erreicht nichts mehr das Telefon
        self.oeffnen(s, a)
        z = self.zeiten(s)
        s.wait_for_load_state('networkidle')
        with s.expect_event('requestfailed', lambda r: r.method == 'POST' and '/telefon/' in r.url):
            z.first.click()
        s.context.close()
        self.assertEqual((self.ort(a), len(self.termine(a)), len(self.sms())), ('offen', 1, 1))      # das Telefon weiß noch nichts
        s = self.seite(als='carla')
        s.goto(self.url + '/telefon/')                                                                  # irgendwer öffnet die Liste
        self.assertEqual(self.ort(a), 'erledigt')
        self.assertEqual(s.locator('form[data-tf-termin-zurueck]').count(), 0)

    def test_7_rueckgaengig_bricht_ab(self):
        a = self.anliegen()
        s = self.seite()
        self.oeffnen(s, a)
        self.zeiten(s).first.click()
        s.locator('.notice.tf-rueck').wait_for()
        # 1. Der Kalender ist nicht da: Der Termin steht, nichts hat sich geändert
        s.route('**/patienten/karte', lambda r: r.abort())
        s.get_by_role('button', name='Rückgängig').click()
        s.get_by_text('Der Termin steht noch.').wait_for()
        self.assertEqual((self.ort(a), len(self.sms())), ('erledigt', 1))
        s.unroute('**/patienten/karte')
        # 2. Der Kalender nimmt zurück, dann geht der Browser zu: Der nächste Blick auf die Liste öffnet das Anliegen wieder
        nr = str(self.termine(a)[0]['id'])
        self.assertIn('"stand":"zurueck"', self.php(KOPF + 'echo json_encode(PraxisherzKalender\\Anliegen::zurueck($k, (int)$argv[3], "anna", "Anna Beispiel"));', nr))
        self.assertEqual((self.ort(a), self.sms()), ('erledigt', []))
        s.goto(self.url + '/telefon/')
        self.assertEqual(self.ort(a), 'offen')
        self.oeffnen(s, a)
        self.assertEqual(self.zeiten(s).first.inner_text().strip(), 'Heute 10:00')

    def test_8_zu_spaet_fuer_rueckgaengig(self):
        a = self.anliegen()
        s = self.seite()
        self.oeffnen(s, a)
        self.zeiten(s).first.click()
        s.locator('.notice.tf-rueck').wait_for()
        for f in glob.glob(self.tmp + '/kalender-ausgang/*.json'):     # der Ausgang der Basis hat die SMS abgeholt
            os.unlink(f)
        s.get_by_role('button', name='Rückgängig').click()
        s.get_by_text('Zu spät: Die SMS ist schon unterwegs.').wait_for()
        self.assertTrue(s.get_by_role('link', name='Kalender öffnen').is_visible())
        self.assertEqual((self.ort(a), self.termine(a)[0]['stand']), ('erledigt', 'gebucht'))            # alles oder nichts

    def test_9_sms_laesst_sich_nicht_ablegen(self):
        a = self.anliegen()
        s = self.seite()
        self.oeffnen(s, a)
        z = self.zeiten(s)
        os.rename(self.tmp + '/kalender-ausgang', self.tmp + '/ausgang-weg')
        try:
            z.first.click()
            s.locator('#tf-kalendertermin').wait_for()
        finally:
            os.rename(self.tmp + '/ausgang-weg', self.tmp + '/kalender-ausgang')
        self.assertIn('Bitte anrufen', s.locator('#tf-kalendertermin').inner_text().replace('Der Patient weiß es noch nicht', 'Bitte anrufen'))
        self.assertEqual((self.ort(a), len(self.termine(a))), ('offen', 1))
        s.get_by_role('button', name='Weiß Bescheid – erledigt').click()
        s.get_by_text('Erledigt: Max Mustermann').wait_for()
        self.assertEqual(self.ort(a), 'erledigt')

    # ---- Andere Zeit, belegt, zu zweit, danach --------------------------------------------------------------------------

    def test_a_andere_zeit(self):
        a = self.anliegen(text='Rückenschmerzen seit gestern, bitte auch eine AU')
        s = self.seite()
        self.oeffnen(s, a)
        self.zeiten(s)
        s.get_by_role('button', name='Andere Zeit').click()
        # Davor zeigt der Kalender kurz die Seite ohne das Anliegen, dort steht schon der Patient des Tabs: erst die Karte mit feststehendem Patienten zählt
        s.locator('.pk-platz [data-fest] .patient-karte strong', has_text='Mustermann, Max').wait_for()
        self.assertNotIn('anliegen=', s.url)
        self.assertEqual(s.locator('[data-kal-handy]').input_value(), '0151 23456789')
        self.assertIn('Rückenschmerzen', s.get_by_label('Anlass in Worten').input_value())
        s.get_by_text('AU gewünscht. Bitte erfragen').wait_for()
        s.locator('.vg-chip, label', has_text=re.compile('^2 Wochen$')).first.click()
        ziel = HEUTE + datetime.timedelta(days=14)
        s.locator('.kal-fazit strong', has_text=f'{ziel:%d.%m.}, 10:00 Uhr').wait_for()              # die nächstliegende Zeit ist schon gewählt
        s.get_by_role('button', name='Termin vergeben').click()
        s.locator('form.rueck').wait_for()
        self.assertEqual((len(self.termine(a)), len(self.sms())), (1, 1))
        s.get_by_role('link', name='Zurück zum Anliegen').click()
        s.locator('#tf-kalendertermin', has_text=f'{ziel:%d.%m.}').wait_for()
        self.assertEqual(self.ort(a), 'erledigt')
        self.assertEqual(s.fehler, [])

    def test_b_zeit_inzwischen_weg(self):
        a = self.anliegen()
        s = self.seite()
        self.oeffnen(s, a)
        z = self.zeiten(s)
        self.php(KOPF + 'PraxisherzKalender\\Termine::vergeben($k, ["terminart" => "akut", "beginn" => (string)$argv[3],'
                 '"patient" => ["nachname" => "Beispiel", "vorname" => "Ina", "geburtsdatum" => "1988-11-30"]], "Carla Muster");',
                 z.first.get_attribute('data-tg-zeit'))
        z.first.click()
        s.get_by_text('Diese Zeit ist gerade nicht mehr frei (belegt). Es wurde nichts vergeben.').wait_for()
        self.assertNotIn('Beispiel, Ina', s.locator('[data-tf-tg]').inner_text())
        self.assertEqual(self.zeiten(s).first.inner_text().strip(), 'Heute 10:05')          # drei neue Zeiten, ein Klick genügt
        self.assertEqual((self.ort(a), self.termine(a), self.sms()), ('offen', [], []))
        self.zeiten(s).first.click()
        s.locator('.notice.tf-rueck').wait_for()

    def test_c_zwei_personen(self):
        a = self.anliegen()
        anna, carla = self.seite(), self.seite(als='carla')
        for s in (anna, carla):
            self.oeffnen(s, a)
            self.zeiten(s)
        self.zeiten(carla).first.click()
        carla.locator('.notice.tf-rueck').wait_for()
        self.zeiten(anna).first.click()
        anna.get_by_text('Es wurde nichts vergeben.').wait_for()
        self.assertIn('Carla Muster', anna.locator('[data-tg-fehler]').inner_text())
        self.assertEqual((len(self.termine(a)), len(self.sms())), (1, 1))

    def test_d_verlegt_und_abgesagt(self):
        a = self.anliegen()
        s = self.seite()
        self.oeffnen(s, a)
        self.zeiten(s).first.click()
        s.locator('.notice.tf-rueck').wait_for()
        self.oeffnen(s, a)
        s.get_by_role('link', name='Im Kalender öffnen').click()
        z = s.locator('.kal-tag .kal-z', has_text='Mustermann')
        z.locator('details.plus-menue summary').click()
        z.get_by_role('link', name='Verlegen').click()
        s.locator('[data-kal-andere] > summary').click()      # die Vorschläge zeigen verschiedene Tage, heute steht hier
        s.locator('.kal-zeit:visible', has_text='10:10').click()
        s.get_by_role('button', name='Termin verlegen').click()
        s.locator('form.rueck').wait_for()
        self.oeffnen(s, a)
        s.locator('#tf-kalendertermin', has_text='10:10 Uhr (verlegt)').wait_for()
        self.assertIn('vorher', s.locator('#tf-detail').inner_text())
        s.get_by_role('link', name='Im Kalender öffnen').click()
        z.locator('details.plus-menue summary').click()
        z.get_by_role('button', name='Termin absagen').click()
        s.locator('.loeschen-frage').get_by_role('button', name='Ja').click()
        s.get_by_text('Termin abgesagt.').wait_for()
        self.oeffnen(s, a)
        s.locator('#tf-kalendertermin', has_text='abgesagt von').wait_for()
        self.assertEqual(self.ort(a), 'erledigt')                                          # öffnet sich nicht von selbst

    def test_e_ohne_sms_und_nummer_stimmt(self):
        a = self.anliegen(telefon='030 1234567')
        s = self.seite()
        self.oeffnen(s, a)
        z = self.zeiten(s)
        s.get_by_text('Es geht keine SMS hinaus.').wait_for()
        z.first.click()
        s.get_by_text('Der Patient weiß es noch nicht.').first.wait_for()
        self.assertEqual((self.ort(a), self.sms()), ('offen', []))
        self.assertEqual(self.gruene(s), 1)
        # Nummer noch nicht hinterlegt: Der Klick auf die Zeit bestätigt sie
        b = self.anliegen(nummer='4790', telefon='0171 7654321')
        self.oeffnen(s, b)
        z = self.zeiten(s)
        self.assertTrue(s.get_by_text('Nummer stimmt – eintragen und vergeben:').is_visible())
        self.assertEqual(glob.glob(self.tmp + '/meldungen/*.json'), [])
        z.first.click()
        s.locator('.notice.tf-rueck').wait_for()
        self.assertEqual(len(self.sms()), 1)
        m = [json.loads(pathlib.Path(f).read_text()) for f in glob.glob(self.tmp + '/meldungen/*.json')]
        self.assertEqual([(x['patient']['nummer'], x['handy']) for x in m], [('4790', '+491717654321')])

    def test_f_zweiter_termin_wird_gefragt(self):
        a = self.anliegen()
        self.php(KOPF + 'PraxisherzKalender\\Termine::vergeben($k, ["terminart" => "akut", "beginn" => $argv[3],'
                 '"patient" => ["nummer" => "4711", "nachname" => "Mustermann", "vorname" => "Max", "geburtsdatum" => "1970-04-01"]], "Carla Muster");',
                 str(int(JETZT) + 28 * 60 + 600))
        s = self.seite()
        self.oeffnen(s, a)
        z = self.zeiten(s)
        self.assertIn('10:10 Uhr', s.locator('[data-tg-termine]').inner_text())            # steht vor dem Klick da
        z.first.click()
        self.assertEqual(len(self.termine(a)), 0)
        s.locator('.loeschen-frage', has_text='Zweiter Termin?').get_by_role('button', name='Ja').click()
        s.locator('.notice.tf-rueck').wait_for()
        self.assertEqual(len(self.termine(a)), 1)

    def test_g_ohne_kalender_wie_bisher(self):
        a = self.anliegen()
        s = self.seite()
        s.context.add_cookies([{'name': 'vorschau_ohne', 'value': 'kalender', 'url': self.url}])
        self.oeffnen(s, a)
        s.wait_for_load_state('networkidle')
        self.assertFalse(s.locator('[data-tf-tg]').is_visible())
        # Keine Terminzeiten eingetragen: genauso
        self.php(KOPF + 'PraxisherzKalender\\Terminarten::zeitenSpeichern($k, "akut", ["mo" => "", "di" => "", "mi" => "", "do" => "", "fr" => ""]);')
        s.context.clear_cookies()
        self.oeffnen(s, a)
        s.wait_for_load_state('networkidle')
        self.assertFalse(s.locator('[data-tf-tg]').is_visible())
        self.assertEqual(s.fehler, [])

    def test_i_patient_hat_inzwischen_einen_termin(self):
        """Zwei Anliegen desselben Patienten: Der Kasten lädt neu, zeigt den Termin und fragt beim nächsten Klick."""
        a, b = self.anliegen(), self.anliegen(text='Husten')
        s = self.seite()
        self.oeffnen(s, a)
        self.zeiten(s)
        t = self.seite(als='carla')
        self.oeffnen(t, b)
        self.zeiten(t).first.click()
        t.locator('.notice.tf-rueck').wait_for()
        self.zeiten(s).nth(1).click()
        s.get_by_text('Der Patient hat inzwischen einen Termin').wait_for()
        s.locator('[data-tg-termine]', has_text='10:00 Uhr').wait_for()
        self.assertEqual(self.termine(a), [])
        self.zeiten(s).first.click()
        s.locator('.loeschen-frage', has_text='Zweiter Termin?').wait_for()

    def test_j_am_rezept_klein(self):
        """Kein Terminwunsch: Der Kasten bleibt klein und ohne grünen Knopf; am Handy stehen die Zeiten in einer Zeile je Knopf, groß genug zum Tippen."""
        a = self.anliegen(art='rezept', text='Ramipril 5 mg bitte')
        s = self.seite()
        self.oeffnen(s, a)
        z = self.zeiten(s)
        self.assertNotIn('primary', z.first.get_attribute('class'))
        self.assertLessEqual(s.locator('[data-tf-tg]').bounding_box()['height'], 130)
        s = self.seite(390, 844)
        self.oeffnen(s, a)
        z = self.zeiten(s)
        for i in range(3):
            self.assertTrue(44 <= z.nth(i).bounding_box()['height'] <= 50, z.nth(i).bounding_box())

    def test_k_wunschzeit_am_handy(self):
        """Zuerst drei Tage um die gewählte Zeit, alle auf Knopfdruck. Solange gesucht wird, vergibt der Knopf nicht noch die alte Zeit."""
        s = self.seite(390, 844)
        s.goto(self.url + '/kalender/vergeben')
        s.locator('[data-kal-wuensche] > summary').click()
        s.locator('.vg-chip', has_text=re.compile('^6 Wochen$')).first.click()
        tage = s.locator('.kal-wtag:visible')
        s.locator('.kal-wtag').first.wait_for(state='attached')
        self.assertEqual(tage.count(), 3)
        self.assertEqual(s.locator('.kal-wtag:visible [data-kal-zeit]:checked').count(), 1)
        s.get_by_role('button', name=re.compile('^Alle .* Tage zeigen$')).click()
        self.assertGreater(tage.count(), 8)
        s.route('**/kalender/wunsch?*', lambda r: None)
        s.locator('[data-kal-wtext]').fill('in 3 Monaten')
        s.locator('button.kal-los').click()
        s.get_by_text('Die Zeiten werden noch gesucht.').wait_for()
        self.assertIn('/vergeben', s.url)
        self.assertEqual(s.fehler, [])

    def test_h_breiten(self):
        a = self.anliegen()
        s = self.seite()
        for breite in (390, 768, 1024, 1440):
            s.set_viewport_size({'width': breite, 'height': 900})
            self.oeffnen(s, a)
            self.zeiten(s)
            self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0, f'{breite} px')


if __name__ == '__main__':
    unittest.main()
