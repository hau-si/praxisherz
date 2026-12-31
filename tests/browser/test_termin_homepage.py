"""Akuttermin auf der Homepage (WordPress-Plugin) im echten Browser: Fenster und Kurzcode, buchen, vergebene Zeit, Notfallwort, Krankschreibung,
Absage-Seite, angehalten, ohne JavaScript. Nachgebautes WordPress mit eigener MariaDB (modules/homepage/tests/mariadb.sh, nur Socket).
Ohne Playwright, Browser oder MariaDB übersprungen. BILDER=<Ordner> legt Bilder ab. Nur erfundene Praxis, Zeiten und Personen.

Der Server rechnet mit der echten Uhr; die Antwort mit den freien Zeiten wird für die Anzeige auf Dienstag, 12.01.2027, 08:12 Uhr verschoben."""
import datetime
import json
import os
import re
import shutil
import socket
import subprocess
import tempfile
import time
import unittest
import urllib.request
from pathlib import Path

try:
    from playwright.sync_api import expect, sync_playwright
except ImportError:
    expect = sync_playwright = None

WURZEL = Path(__file__).resolve().parents[2]
TESTS = WURZEL / 'modules/homepage/tests'
ANZEIGE = int(datetime.datetime.fromisoformat('2027-01-12T08:12:00+01:00').timestamp())
TEXTE = {
    'anlaesse': [{'id': i + 1, 'name': n, 'symbol': s, 'woerter': w} for i, (n, s, w) in enumerate((
        ('Erkältung oder Husten', 'virus', ['grippe', 'schnupfen']), ('Halsschmerzen', 'schmerz', ['halsweh']), ('Fieber', 'thermometer', ['temperatur']),
        ('Durchfall oder Erbrechen', 'magen', ['übel']), ('Bauchschmerzen', 'schmerz', ['bauchweh']), ('Rücken- oder Gelenkschmerzen', 'knochen', ['hexenschuss']),
        ('Kopfschmerzen', 'gehirn', ['migräne']), ('Brennen beim Wasserlassen', 'harnblase', ['blase']), ('Schwindel oder Blutdruck', 'puls', []),
        ('Hautausschlag oder Insektenstich', 'schutz', ['zecke']), ('Ohr oder Auge', 'ansehen', []), ('Kleine Verletzung', 'pflaster', ['schnitt']),
        ('Etwas anderes Akutes', 'notiz', [])))],
    'notfall': ['brustschmerz', 'atemnot'], 'krise': ['suizid'], 'rezept': ['rezept'], 'ueberweisung': ['facharzt'], 'hinweis': '', 'telefon': '030 23125100'}


def ab(text):
    """Sekunden vom angezeigten Jetzt bis zu dieser angezeigten Zeit."""
    return int(datetime.datetime.fromisoformat(text + ':00+01:00').timestamp()) - ANZEIGE


ZEITEN = [ab(f'2027-01-12T10:{m:02d}') for m in (25, 35, 40, 50, 55)] + [ab(f'2027-01-13T08:{m:02d}') for m in (10, 15, 25, 35, 45, 55)]


@unittest.skipUnless(sync_playwright, 'Playwright fehlt')
class Akuttermin(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.laeuft = []
        cls.ordner = Path(os.environ.get('PRAXISHERZ_TEST_DB') or tempfile.mkdtemp(prefix='termin-'))
        cls.ordner.mkdir(exist_ok=True)
        try:
            db = subprocess.Popen(['sh', str(TESTS / 'mariadb.sh'), str(cls.ordner)])
            cls.laeuft.append(db)
            cls.umgebung = {**os.environ, 'WP_DB_SOCKET': str(cls.ordner / 's'), 'WP_DB_NAME': 'wp', 'WP_DB_WARTEN': '1'}
            for _ in range(200):
                if db.poll() is not None or (cls.ordner / 's').exists():
                    break
                time.sleep(.1)
            if db.poll() == 77:
                raise unittest.SkipTest('MariaDB fehlt')
            cls.angebot()
            with socket.socket() as s:
                s.bind(('127.0.0.1', 0))
                port = s.getsockname()[1]
            cls.url = f'http://127.0.0.1:{port}'
            with open(cls.ordner / 'server.log', 'w', encoding='utf-8') as log:
                cls.laeuft.append(subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', str(TESTS / 'wp-server.php')], stdout=log, stderr=log,
                    env={**cls.umgebung, 'WP_HOME': cls.url}))
            for _ in range(50):
                try:
                    urllib.request.urlopen(cls.url + '/termin/', timeout=5).read()
                    break
                except OSError:
                    time.sleep(.1)
            cls.p = sync_playwright().start()
            chrome = '/usr/bin/google-chrome' if Path('/usr/bin/google-chrome').exists() else None
            try:
                cls.browser = cls.p.chromium.launch(executable_path=chrome, args=['--no-sandbox'])
            except Exception as e:
                raise unittest.SkipTest(f'kein Browser: {e}') from e
        except BaseException:
            cls.aufraeumen()
            raise

    @classmethod
    def aufraeumen(cls):
        if getattr(cls, 'browser', None):
            cls.browser.close()
        if getattr(cls, 'p', None):
            cls.p.stop()
        for x in reversed(cls.laeuft):
            x.terminate()
            x.wait(30)
        shutil.rmtree(cls.ordner, ignore_errors=True)

    @classmethod
    def tearDownClass(cls):
        cls.aufraeumen()

    @classmethod
    def php(cls, *args):
        return subprocess.run(['php', str(TESTS / 'termin-plugin.php'), 'prozess', *args], env=cls.umgebung, check=True, capture_output=True, text=True, timeout=60).stdout

    @classmethod
    def angebot(cls, zeiten=ZEITEN, buchen=True, arten=('rezept', 'ueberweisung', 'sonstiges'), **mehr):
        a = json.loads(cls.php('angebot', json.dumps({'zeiten': list(zeiten), 'buchen': buchen, 'arten': list(arten), 'texte': TEXTE, **mehr})))
        assert a['ok'], a
        return a

    def setUp(self):
        a = self.angebot([])
        self.angebot(quittung=[x['buchung'] for x in a['pakete']], frei=[x['buchung'] for x in a['buchungen']])
        self.kontext = None

    def tearDown(self):
        if self.kontext:
            self.kontext.pages[0].unroute_all(behavior='ignoreErrors')
            self.kontext.close()
            self.assertEqual(self.fehler, [])
            self.assertEqual([u for u in self.adressen if not u.startswith(self.url)], [], 'keine fremden Adressen')

    def seite(self, pfad, breite=390, nachladen=0, **mehr):
        self.kontext = self.browser.new_context(viewport={'width': breite, 'height': 844 if breite < 600 else 900}, locale='de-DE',
            timezone_id='America/New_York', device_scale_factor=2 if breite < 600 else 1, **mehr)
        s = self.kontext.new_page()
        s.set_default_timeout(15000)
        self.fehler, self.adressen = [], []
        if nachladen:     # nicht eine Minute warten
            s.add_init_script(f'const a = window.setInterval.bind(window); window.setInterval = (f, ms) => a(f, ms === 60000 ? {nachladen} : ms);')
        s.on('pageerror', lambda e: self.fehler.append(str(e)))
        s.on('request', lambda r: self.adressen.append(r.url))

        def verschieben(route):
            r = route.fetch()
            j = r.json()
            d = ANZEIGE - j['jetzt']
            for z in j['zeiten'] + [z for a in j.get('arten', []) for z in a['zeiten']]:   # auf ganze Minuten, der Abruf dauert
                z['beginn'], z['ende'] = round((z['beginn'] + d) / 60) * 60, round((z['ende'] + d) / 60) * 60
            if j.get('bis'):
                j['bis'] = round((j['bis'] + d) / 60) * 60
            j['jetzt'] = ANZEIGE
            route.fulfill(response=r, json=j)
        s.route(lambda u: u.endswith(('/termin/frei', '/termin/link')), verschieben)
        s.goto(self.url + pfad)
        return s

    def bild(self, s, name):
        if os.environ.get('BILDER'):
            s.wait_for_timeout(200)
            s.screenshot(path=f"{os.environ['BILDER']}/{name}.png")

    def handlich(self, s):
        self.assertTrue(s.evaluate('document.documentElement.scrollWidth <= innerWidth'))
        klein = s.evaluate("""[...document.querySelectorAll('.ph-termin button, .ph-termin .ph-t-wahl, .ph-termin a.ph-t-112, .ph-termin a.ph-t-haupt')]
            .filter(e => e.getClientRects().length && e.getBoundingClientRect().height < 43.5)
            .map(e => e.className + ' ' + e.textContent)""")
        self.assertEqual(klein, [], 'Tasten mindestens 44 px hoch')
        quer = s.evaluate("""[...document.querySelectorAll('.ph-termin *')]
            .filter(e => e.getClientRects().length && !e.closest('.ph-af-fang') && e.clientWidth > 0 && getComputedStyle(e).display !== 'inline')
            .filter(e => e.scrollWidth > e.clientWidth + 2).map(e => e.className)""")
        self.assertEqual(quer, [], 'nichts läuft über')

    def tag(self, t, name):
        return t.locator('.ph-t-aukal').get_by_role('button', name=name, exact=True)

    def bis_angaben(self, s):
        """Schritt 1 und 2 so kurz wie möglich: ein Anlass, ein Bedarf, die nächste Zeit."""
        t = s.locator('.ph-termin')
        t.locator('.ph-t-wahl', has_text='Fieber').click()
        t.locator('.ph-t-wahl', has_text='Rezept').click()
        t.locator('.ph-t-weiter').click()
        t.get_by_role('button', name='Diesen nehmen').click()
        return t

    def test_ohne_rezept_und_krankschreibung(self):
        """Beides ist freiwillig: Der erste Klick auf „Weiter“ weist einmal darauf hin, der zweite geht weiter. „Beratung“ steht nicht zur Wahl."""
        s = self.seite('/termin/')
        t = s.locator('.ph-termin')
        expect(t.locator('.ph-t-bedarf .ph-t-wahl')).to_have_count(2)
        t.locator('.ph-t-wahl', has_text='Fieber').click()
        t.locator('.ph-t-weiter').click()
        expect(t.locator('[data-seite="1"] .ph-t-fehlt')).to_contain_text('Nur wenn Sie es brauchen')
        t.locator('.ph-t-weiter').click()
        expect(t.get_by_role('button', name='Diesen nehmen')).to_be_visible()

    def ausfuellen(self, s):
        for feld, wert in (('vorname', 'Max'), ('nachname', 'Mustermann')):
            s.locator(f'.ph-termin [name={feld}]').fill(wert)
        s.locator('.ph-termin [name=tag]').press_sequentially('01')
        s.keyboard.type('04')          # springt von selbst weiter
        s.keyboard.type('1970')
        self.assertEqual(s.locator('.ph-termin [name=jahr]').input_value(), '1970')
        s.locator('.ph-termin [name=handy]').fill('0170 1234567')
        s.locator('.ph-termin [name=einwilligung]').check()

    def test_sprachwahl(self):
        """Sprachwahl nur, wenn eingeschaltet; Anzeige wechselt hin und her, Notfallsatz steht dauerhaft da, gebucht wird wie sonst."""
        self.angebot()
        s = self.seite('/termin/')
        expect(s.locator('.ph-t-anlaesse')).to_contain_text('Fieber')
        self.assertEqual(s.locator('.ph-sprachen').count(), 0)
        self.kontext.close()
        self.angebot(texte={**TEXTE, 'sprachen': True})
        s = self.seite('/termin/')
        s.get_by_role('button', name='English').click()
        box = s.locator('.ph-termin').first
        for t in ('Emergency?', 'Call 112 now', 'What is it about?', 'Fever', 'Step 1 of 3'):
            expect(box).to_contain_text(t)
        self.bild(s, 'sprache-en-390')
        s.locator('.ph-t-anlaesse label', has_text='Fever').click()
        s.locator('.ph-t-bedarf label', has_text='Sick note').click()
        for t in ('From when until when?', 'Tap the first and the last day', 'January', 'today', 'At the earliest 3 days before'):
            expect(box.locator('.ph-t-au')).to_contain_text(t)
        box.get_by_role('button', name='Thursday, 14 January', exact=True).click()
        expect(box.locator('.ph-t-bis')).to_contain_text('3 days')
        self.bild(s, 'sprache-en-au-390')
        s.locator('.ph-t-bedarf label', has_text='Sick note').click()
        s.locator('.ph-t-bedarf label', has_text='Prescription').click()
        s.get_by_role('button', name='Continue').click()
        expect(box).to_contain_text('Your next free appointment')
        expect(box).to_contain_text('Today')
        s.get_by_role('button', name='Take this one').first.click()
        expect(box).to_contain_text('Who is it for?')
        s.get_by_role('button', name='Book appointment').click()
        expect(box).to_contain_text('Please enter the first name.')
        s.get_by_role('button', name='Українська').click()
        expect(box).to_contain_text("Введіть ім’я.")
        self.bild(s, 'sprache-uk-390')
        self.assertTrue(s.evaluate('document.documentElement.scrollWidth <= innerWidth'))
        s.get_by_role('button', name='Deutsch').click()
        expect(box).to_contain_text('Bitte den Vornamen eintragen.')
        self.assertFalse(s.locator('.ph-sprach-notfall').first.is_visible())

    def test_am_eingang_anmelden(self):
        """Aushang am Eingang: Nachname und Geburtsdatum, immer dieselbe Antwort; ein verschlüsseltes Paket, der Code bleibt aus der Adresse."""
        self.angebot(texte={**TEXTE, 'sprachen': True})
        s = self.seite('/?pa#' + 'A' * 22)
        expect(s.locator('h1')).to_have_text('Sie haben einen Termin?')
        s.locator('input[name=nachname]').fill('Mustermann')
        s.get_by_role('button', name='Ich bin da').click()
        expect(s.locator('.ph-t-fehlt')).to_contain_text('Bitte Tag, Monat und Jahr')
        s.locator('input[name=tag]').fill('01')
        s.locator('input[name=monat]').fill('04')
        s.locator('input[name=jahr]').fill('1970')
        self.bild(s, 'da-390')
        s.get_by_role('button', name='Ich bin da').click()
        expect(s.locator('.ph-da-fertig')).to_be_visible(timeout=30000)
        self.bild(s, 'da-fertig-390')
        self.assertNotIn('#', s.url)
        self.assertFalse(any('Mustermann' in u or 'AAAA' in u for u in self.adressen))
        a = self.angebot([])
        self.assertEqual([p['platz'] for p in a['pakete']], [''])

    def test_sprachwahl_auf_der_uebersicht(self):
        """Schon auf der Übersicht mit den Kacheln: Die Wahl gilt in der Online-Anfrage und im Akuttermin weiter und lässt sich überall zurücknehmen."""
        self.angebot()
        s = self.seite('/praxis/')
        s.locator('.ph-af-knopf').click()
        expect(s.locator('.ph-t-kachel')).to_contain_text('Termin heute')
        self.assertEqual(s.locator('.ph-sprachen').count(), 0)
        s.unroute_all(behavior='ignoreErrors')       # es läuft vielleicht noch eine Abfrage der freien Zeiten
        self.kontext.close()
        for breite in (390, 1440):
            with self.subTest(breite=breite):
                self.setUp()
                self.angebot(texte={**TEXTE, 'sprachen': True})
                s = self.seite('/praxis/', breite)
                s.locator('.ph-af-knopf').click()
                box, fenster = s.locator('.ph-anfrage:not(.ph-termin)'), s.locator('dialog')
                expect(box.locator('.ph-sprachen')).to_have_count(1)
                self.assertFalse(box.locator('.ph-sprach-notfall').is_visible())
                self.bild(s, f'uebersicht-de-{breite}')
                box.get_by_role('button', name='English').click()
                for t in ('Request to the practice', 'How can we help you?', 'Appointment today', 'Repeat', 'Referral', 'Call 112 now'):
                    expect(fenster).to_contain_text(t if t != 'Repeat' else 'Request a repeat prescription')
                self.bild(s, f'uebersicht-en-{breite}')
                # Rezept: Formular in der Sprache, neue Zeile auch, und zurück ins Deutsche
                box.locator('.ph-af-kachel', has=s.locator('input[value=rezept]')).click()
                box.get_by_role('button', name='+ another medicine').click()
                self.assertEqual(box.locator('[name=med_name]').nth(1).get_attribute('placeholder'), 'Name, e.g. Ramipril')
                for t in ('First name', 'How would you like to receive the prescription?', 'Not for emergencies', 'Send request'):
                    expect(box).to_contain_text(t)
                self.bild(s, f'uebersicht-rezept-en-{breite}')
                self.assertTrue(s.evaluate('document.documentElement.scrollWidth <= innerWidth'))
                box.get_by_role('button', name='Deutsch').click()
                self.assertEqual(box.locator('[name=med_name]').nth(1).get_attribute('placeholder'), 'Name, z. B. Ramipril')
                expect(box.locator('.ph-af-senden')).to_have_text('Anfrage senden')
                # Akuttermin: dieselbe Sprache ohne neue Wahl
                box.get_by_role('button', name='Türkçe').click()
                box.locator('.ph-t-kachel').click()
                expect(s.locator('.ph-termin:not(.ph-arten)')).to_contain_text('Acil durum mu?')
                self.assertEqual(s.locator('.ph-termin:not(.ph-arten) .ph-sprachen').count(), 1)
                s.unroute_all(behavior='ignoreErrors')       # es läuft vielleicht noch eine Abfrage der freien Zeiten
                self.kontext.close()
        self.setUp()

    def test_sonstiges_erkennt_akutes(self):
        """Akute Beschwerden unter „Sonstiges“: Vorschlag Akuttermin beim Tippen, bei Notfallwörtern die 112; vorher geht nichts hinaus."""
        for breite in (390, 1440):
            with self.subTest(breite=breite):
                self.setUp()
                self.angebot()
                s = self.seite('/praxis/', breite)
                s.locator('.ph-af-knopf').click()
                s.locator('.ph-af-kachel', has=s.locator('input[value=sonstiges]')).click()
                feld, platz = s.locator('textarea[name=nachricht]'), s.locator('.ph-af-akut')
                feld.fill('Ich brauche eine Bescheinigung')
                s.wait_for_timeout(500)
                self.assertEqual(platz.inner_text(), '')
                feld.fill('Ich habe seit gestern Fieber')
                expect(platz).to_contain_text('Der nächste Akuttermin ist heute, 10:25')
                self.bild(s, f'sonst-akut-{breite}')
                feld.fill('Ich habe Atemnot')
                expect(platz).to_contain_text('Ist das jetzt ein Notfall?')
                self.assertEqual(platz.locator('.ph-t-112').get_attribute('href'), 'tel:112')
                self.assertTrue(s.evaluate('document.documentElement.scrollWidth <= innerWidth'))
                self.bild(s, f'sonst-notfall-{breite}')
                s.locator('form.ph-af').dispatch_event('submit')      # sonst meldet der Browser zuerst die leeren Felder
                expect(s.locator('.ph-af-status')).to_contain_text('zuerst die Frage')
                platz.get_by_role('button', name='Nein, kein Notfall').click()
                self.assertEqual(platz.inner_text(), '')
                feld.fill('Ich habe Atemnot und Fieber')
                platz.get_by_role('button', name='Nein, nur Nachricht').click()
                self.assertEqual(platz.inner_text(), '')
                feld.fill('')
                feld.fill('Fieber')
                platz.get_by_role('button', name='Akuttermin buchen').click()
                expect(s.locator('.ph-termin:not(.ph-arten) .ph-t-schritt')).to_contain_text('Schritt 1 von 3')
                self.assertEqual([u for u in self.adressen if 'Fieber' in u or 'fieber' in u], [])
                s.context.close() if breite == 390 else None
                if breite == 390:
                    self.kontext = None
        # Nichts frei: anrufen statt schreiben
        self.kontext.close()
        self.setUp()
        self.angebot([])
        s = self.seite('/praxis/')
        s.locator('.ph-af-knopf').click()
        s.locator('.ph-af-kachel', has=s.locator('input[value=sonstiges]')).click()
        s.locator('textarea[name=nachricht]').fill('Fieber')
        expect(s.locator('.ph-af-akut a.ph-t-haupt')).to_have_attribute('href', 'tel:03023125100')

    def test_fenster(self):
        for breite in (390, 1440):
            with self.subTest(breite=breite):
                self.setUp()
                self.angebot(termin='https://termine.example.org/praxis')
                s = self.seite('/praxis/', breite)
                t = s.locator('.ph-termin')
                s.locator('.ph-af-knopf').click()
                kachel = s.locator('.ph-t-kachel')
                expect(kachel).to_contain_text('Termin heute, 10:25 Uhr')
                andere = s.locator('.ph-af-termin')
                expect(andere).to_contain_text('Andere Termine')
                self.assertEqual([andere.get_attribute('href'), andere.get_attribute('target')], ['https://termine.example.org/praxis', '_blank'])
                self.bild(s, f'1-fenster-{breite}')
                kachel.click()
                expect(t.locator('.ph-t-schritt')).to_have_text('Schritt 1 von 3 · Worum geht es?')
                self.handlich(s)
                self.bild(s, f'2-worum-{breite}')
                weiter = t.locator('.ph-t-weiter')
                weiter.click()
                expect(t.locator('[data-seite="1"] .ph-t-fehlt')).to_contain_text('worum es geht')
                # Notfallwort: erst beantworten, dann weiter
                t.locator('[name=text]').press_sequentially('brust schmerzen')
                expect(t.locator('.ph-t-kasten')).to_contain_text('Ist das jetzt ein Notfall?')
                self.assertEqual(t.locator('.ph-t-kasten .ph-t-112').get_attribute('href'), 'tel:112')
                self.bild(s, f'3-notfall-{breite}')
                weiter.click()
                expect(t.locator('[data-seite="1"] .ph-t-fehlt')).to_contain_text('erst die Frage')
                t.get_by_role('button', name='Nein, kein Notfall').click()
                expect(t.locator('.ph-t-kasten')).to_have_count(0)
                t.locator('[name=text]').fill('hus')
                t.locator('.ph-t-vor').first.click()
                self.assertTrue(t.locator('[name=anlass][value="1"]').is_checked())
                t.locator('.ph-t-wahl', has_text='Fieber').click()
                t.locator('[name=text]').fill('Husten seit gestern')
                self.bild(s, f'4-gewaehlt-{breite}')
                # Rezept und Krankschreibung sind freiwillig, liegen aber unter der Taste „Weiter“: Der erste Klick zeigt sie einmal
                weiter.click()
                expect(t.locator('[data-seite="1"] .ph-t-fehlt')).to_contain_text('Nur wenn Sie es brauchen')
                expect(t.locator('.ph-t-bedarf')).to_be_in_viewport(ratio=1)
                # Krankschreibung
                t.locator('.ph-t-bedarf .ph-t-wahl', has_text='Krankschreibung').click()
                weiter.click()
                expect(t.locator('[data-seite="1"] .ph-t-fehlt')).to_contain_text('von wann bis wann')
                expect(self.tag(t, 'Dienstag, 12. Januar')).to_contain_text('heute')
                self.assertEqual(t.locator('.ph-t-aukal button:enabled').count(), 17, 'drei Tage zurück, der Termintag und 13 danach')
                self.tag(t, 'Donnerstag, 14. Januar').click()                     # ein Klick: ab dem Termin
                expect(t.locator('.ph-t-bis')).to_have_text('Di 12.01. – Do 14.01.3 Tage')
                self.handlich(s)
                self.bild(s, f'5-au-{breite}')
                weiter.click()
                expect(t.locator('.ph-t-naechster')).to_contain_text('heute, 10:25 Uhr')
                self.assertEqual(t.locator('.ph-t-zeit').all_inner_texts()[:5], ['10:35', '10:40', '10:50', '10:55', '08:10'])
                self.assertNotRegex(t.inner_text(), r'(?i)noch \d+ frei')
                self.handlich(s)
                self.bild(s, f'6-zeit-{breite}')
                # anderer Tag: nur die Krankschreibung noch einmal
                t.locator('.ph-t-zeit', has_text='08:10').click()
                expect(t.locator('[data-seite=au]')).to_contain_text('Ihr Termin ist an einem anderen Tag')
                # Die Auswahl bleibt; gerechnet wird ab dem neuen Termintag
                expect(t.locator('.ph-t-bis')).to_have_text('Di 12.01. – Do 14.01.3 Tage')
                expect(self.tag(t, 'Sonntag, 10. Januar')).to_be_enabled()
                expect(self.tag(t, 'Samstag, 9. Januar')).to_have_count(0)
                self.bild(s, f'7-au-anderer-tag-{breite}')
                t.locator('.ph-t-auweiter').click()
                expect(t.locator('.ph-t-gewaehlt')).to_contain_text('Mittwoch, 13. Januar, 08:10 Uhr')
                # fehlende Angaben am Feld
                t.locator('.ph-t-buchen').click()
                expect(t.locator('.ph-t-fehler[data-zu=handy]')).to_contain_text('Handynummer')
                self.handlich(s)
                self.ausfuellen(s)
                t.locator('[name=handy]').fill('030 23125100')
                t.locator('.ph-t-buchen').click()
                expect(t.locator('.ph-t-fehler:visible')).to_have_count(1)
                self.bild(s, f'8-fuer-wen-{breite}')
                t.locator('[name=handy]').fill('0170 1234567')
                t.locator('.ph-t-buchen').click()
                expect(t.locator('.ph-t-fertig')).to_contain_text('Mittwoch, 13. Januar, 08:10 Uhr', timeout=30000)
                fertig = t.locator('.ph-t-fertig').inner_text()
                self.assertIn('Sie bekommen eine SMS.', fertig)
                self.assertNotRegex(fertig, 'Max|Mustermann|Husten|Fieber')
                self.assertEqual([t.locator(f'[name={f}]').input_value() for f in ('vorname', 'nachname', 'handy', 'text')], [''] * 4, 'Angaben sofort vergessen')
                self.bild(s, f'9-fertig-{breite}')
                a = self.angebot()
                self.assertEqual((len(a['buchungen']), len(a['pakete'])), (1, 1))
                t.get_by_role('button', name='Fertig').click()
                self.assertFalse(s.locator('.ph-af-fenster').evaluate('d => d.open'))
                s.locator('.ph-af-knopf').click()
                self.assertTrue(kachel.is_visible(), 'das nächste Mal wieder von vorn')
                self.tearDown()
                self.kontext = None

    def test_zeit_gerade_weg(self):
        s = self.seite('/termin/')
        t = self.bis_angaben(s)
        self.ausfuellen(s)
        # Jemand anderes nimmt dieselbe Zeit, bevor hier abgeschickt wird
        platz = next(iter(sorted(z['platz'] for z in json.load(urllib.request.urlopen(self.url + '/?rest_route=/praxisherz/v1/termin/frei', timeout=10))['zeiten'])))
        self.assertEqual(self.php('buchen', 'a' * 32, platz), 'ok')
        t.locator('.ph-t-buchen').click()
        expect(t.locator('[data-seite="2"] .ph-t-meldung')).to_have_text('Diese Zeit ist gerade weg. Die nächste freie ist heute, 10:35 Uhr.', timeout=30000)
        self.bild(s, '10-zeit-weg-390')
        t.get_by_role('button', name='Diesen nehmen').click()
        self.assertEqual(t.locator('[name=nachname]').input_value(), 'Mustermann', 'Eingaben bleiben')
        t.locator('.ph-t-buchen').click()
        expect(t.locator('.ph-t-fertig')).to_contain_text('Dienstag, 12. Januar, 10:35 Uhr', timeout=30000)

    def test_zurueck_und_funkloch(self):
        for pfad in ('/termin/', '/praxis/'):
            with self.subTest(pfad=pfad):
                self.setUp()
                s = self.seite(pfad)
                if pfad == '/praxis/':
                    s.locator('.ph-af-knopf').click()
                    s.locator('.ph-t-kachel').click()
                laenge = s.evaluate('history.length')
                t = self.bis_angaben(s)
                self.ausfuellen(s)
                schritt, nachname = t.locator('.ph-t-schritt'), t.locator('[name=nachname]')
                # Zurück-Taste: Schritt für Schritt, nichts geht verloren
                s.go_back()
                expect(schritt).to_contain_text('Schritt 2')
                s.go_back()
                expect(schritt).to_contain_text('Schritt 1')
                self.assertTrue(t.locator('[name=anlass][value="3"]').is_checked())
                self.assertTrue(s.url.endswith(pfad))
                self.assertLessEqual(s.evaluate('history.length'), laenge + 1, 'höchstens ein Eintrag mehr')
                t.locator('.ph-t-weiter').click()
                t.get_by_role('button', name='Diesen nehmen').click()
                expect(nachname).to_have_value('Mustermann')
                # Taste oben links und Esc ebenso
                t.locator('.ph-t-zurueck').click()
                expect(schritt).to_contain_text('Schritt 2')
                t.get_by_role('button', name='Diesen nehmen').click()
                if pfad == '/praxis/':
                    s.keyboard.press('Escape')
                    expect(schritt).to_contain_text('Schritt 2')
                    t.get_by_role('button', name='Diesen nehmen').click()
                    # Klick in den Rand des Fensters oder daneben schließt es nicht, solange etwas eingetragen ist
                    s.set_viewport_size({'width': 1200, 'height': 800})
                    ecke = s.locator('.ph-af-fenster').bounding_box()
                    s.mouse.click(ecke['x'] + 6, ecke['y'] + 200)
                    s.mouse.click(ecke['x'] - 60, ecke['y'] + 200)
                    self.assertTrue(s.locator('.ph-af-fenster').evaluate('d => d.open'))
                    s.set_viewport_size({'width': 390, 'height': 844})
                # Funkloch: alles bleibt stehen, noch einmal versuchen führt zurück zu den Angaben
                self.kontext.set_offline(True)
                t.locator('.ph-t-buchen').click()
                nochmal = t.get_by_role('button', name='Noch einmal versuchen')
                expect(nochmal).to_be_visible(timeout=30000)
                expect(t.locator('.ph-t-satz')).to_have_text('Online gerade nicht möglich, bitte rufen Sie uns an.')
                self.handlich(s)
                self.bild(s, '17-nicht-moeglich-390')
                self.kontext.set_offline(False)
                nochmal.click()
                expect(schritt).to_contain_text('Schritt 3', timeout=20000)
                expect(nachname).to_have_value('Mustermann')
                t.locator('.ph-t-buchen').click()
                expect(t.locator('.ph-t-fertig')).to_contain_text('Dienstag, 12. Januar, 10:25 Uhr', timeout=30000)
                s.wait_for_timeout(200)
                self.assertIsNone(s.evaluate('history.state'), 'Eintrag für die Zurück-Taste ist wieder weg')
                self.assertEqual(len(self.angebot()['buchungen']), 1)
                self.tearDown()
                self.kontext = None

    def test_nachladen_unterbricht_nicht(self):
        s = self.seite('/termin/', nachladen=700)
        t = self.bis_angaben(s)
        t.locator('[name=vorname]').fill('Max')
        for antwort in ('weg', 'leer', 'angehalten'):
            with self.subTest(antwort=antwort):
                abrufe = len([u for u in self.adressen if u.endswith('/termin/frei')])
                s.unroute_all(behavior='wait')

                def stoeren(route, was=antwort):
                    if was == 'weg':
                        route.abort()
                        return
                    r = route.fetch()
                    route.fulfill(response=r, json={**r.json(), 'zeiten': [], 'buchen': was == 'leer'})
                s.route(lambda u: u.endswith('/termin/frei'), stoeren)
                for _ in range(80):
                    if len([u for u in self.adressen if u.endswith('/termin/frei')]) >= abrufe + 2:
                        break
                    s.wait_for_timeout(100)
                else:
                    self.fail('nicht nachgeladen')
                s.wait_for_timeout(200)
                expect(t.locator('.ph-t-schritt')).to_contain_text('Schritt 3')
                expect(t.locator('[name=vorname]')).to_have_value('Max')

    def test_kind_und_monatswechsel(self):
        global ANZEIGE
        vorher, ANZEIGE = ANZEIGE, int(datetime.datetime.fromisoformat('2027-03-01T08:12:00+01:00').timestamp())
        try:
            s = self.seite('/termin/')
            t = s.locator('.ph-termin')
            t.locator('.ph-t-wahl', has_text='Fieber').click()
            t.locator('.ph-t-wahl', has_text='Krankschreibung').click()
            expect(t.locator('.ph-t-aumonat')).to_have_text('Februar – März')
            bis = t.locator('.ph-t-bis')
            self.tag(t, 'Freitag, 26. Februar').click()
            expect(bis).to_have_text('Fr 26.02.1 Tag')                             # nur ein Tag, drei Tage zurück
            self.bild(s, '17-au-ein-tag-390')
            expect(self.tag(t, 'Freitag, 12. März')).to_be_disabled()              # von dort an höchstens 14 Tage
            self.tag(t, 'Samstag, 27. Februar').click()
            expect(bis).to_have_text('Fr 26.02. – Sa 27.02.2 Tage')                # ganz in der Vergangenheit
            self.tag(t, 'Donnerstag, 11. März').click()
            expect(bis).to_have_text('Fr 26.02. – Do 11.03.14 Tage')
            self.assertEqual(t.locator('.ph-t-aukal [aria-pressed=true]').count(), 14)
            expect(t.locator('.ph-t-aukal')).to_be_in_viewport(ratio=1)
            self.handlich(s)
            self.bild(s, '17-au-monatswechsel-390')
            t.locator('.ph-t-weiter').click()
            t.get_by_role('button', name='Diesen nehmen').click()
            t.locator('.ph-t-wahl', has_text='Für mein Kind').click()
            for text in ('Vorname des Kindes', 'Nachname des Kindes', 'Ihre Handynummer für die SMS'):
                expect(t.get_by_label(text)).to_be_visible()
            expect(t.locator('.ph-t-gebtext')).to_have_text('Geburtsdatum des Kindes')
            self.assertEqual(t.locator('[name=vorname]').get_attribute('autocomplete'), 'off', 'nicht der Name der Eltern')
            self.assertNotIn('Ich bin Patientin', t.inner_text())
            self.handlich(s)
            self.bild(s, '18-kind-390')
            t.locator('.ph-t-buchen').click()
            feld = t.locator('[name=vorname]')
            self.assertEqual(s.locator('#' + feld.get_attribute('aria-describedby')).inner_text(), 'Bitte den Vornamen eintragen.')
            t.locator('.ph-t-wahl', has_text='Für mich').click()
            expect(t.locator('label', has_text='Vorname')).to_have_text('Vorname')
        finally:
            ANZEIGE = vorher

    def test_ausgang_unbekannt(self):
        s = self.seite('/termin/')
        t = self.bis_angaben(s)
        self.ausfuellen(s)
        gesendet = []

        def verloren(route):     # kommt an, die Antwort geht verloren
            gesendet.append(route.request.post_data_json['buchung'])
            route.fetch()
            route.abort()
        s.route(lambda u: u.endswith('/v1/termin'), verloren)
        t.locator('.ph-t-buchen').click()
        expect(t.locator('.ph-t-buchen')).to_have_text('Wird gebucht …')
        expect(t.locator('.ph-t-fertig')).to_contain_text('Wir wissen nicht, ob es geklappt hat.', timeout=40000)
        self.assertEqual((len(gesendet), len(set(gesendet))), (4, 1), 'immer dieselbe Kennung')
        self.assertEqual(len(self.angebot()['buchungen']), 1, 'trotz vier Versuchen eine Buchung')
        self.bild(s, '11-unbekannt-390')
        # Noch einmal: Die Buchung ist schon da, jetzt kommt die Bestätigung an
        s.unroute_all(behavior='wait')
        s.on('request', lambda r: gesendet.append(r.post_data_json['buchung']) if r.url.endswith('/v1/termin') else None)
        t.get_by_role('button', name='Noch einmal versuchen').click()
        expect(t.locator('.ph-t-fertig')).to_contain_text('Dienstag, 12. Januar, 10:25 Uhr', timeout=30000)
        self.assertEqual((len(gesendet), len(set(gesendet))), (5, 1))
        self.assertEqual(len(self.angebot()['buchungen']), 1)
        self.assertEqual(t.locator('[name=nachname]').input_value(), '', 'erst jetzt vergessen')

    def test_angehalten_und_andere_wege(self):
        self.angebot(buchen=False)
        s = self.seite('/praxis/')
        s.locator('.ph-af-knopf').click()
        expect(s.locator('.ph-t-kachel')).to_contain_text('Bitte rufen Sie uns an')
        s.locator('.ph-t-kachel').click()
        t = s.locator('.ph-termin')
        expect(t.locator('.ph-t-satz')).to_have_text('Online gerade nicht möglich, bitte rufen Sie uns an.')
        self.assertEqual(t.locator('.ph-t-haupt:visible').get_attribute('href'), 'tel:03023125100')
        self.assertEqual(t.locator('input:visible').count(), 0, 'vor jeder Eingabe')
        self.handlich(s)
        self.bild(s, '12-anrufen-390')
        t.locator('.ph-t-weg:visible', has_text='Praxis soll sich melden').click()
        self.assertTrue(s.locator('textarea[name=nachricht]').is_visible())
        self.assertTrue(s.locator('input[name=art][value=sonstiges]').is_checked())
        # wieder zurück, inzwischen sind Zeiten frei: Rezeptwort führt zur vorhandenen Kachel
        self.angebot()
        s.locator('.ph-t-kachel').click()
        t.locator('[name=text]').fill('brauche Rezept')
        t.locator('.ph-t-vor', has_text='Nur ein Rezept?').click()
        self.assertTrue(s.locator('input[name=med_name]').is_visible())
        # Krise
        s.locator('.ph-t-kachel').click()
        t.locator('[name=text]').fill('Suizid')
        expect(t.locator('.ph-t-kasten')).to_contain_text('Sie sind nicht allein.')
        self.assertEqual(t.locator('.ph-t-kasten a').evaluate_all('l => l.map(a => a.getAttribute("href"))'), ['tel:112', 'tel:08001110111', 'tel:03023125100'])
        self.handlich(s)
        self.bild(s, '13-krise-390')
        # Fenster zu: alles vergessen
        s.locator('.ph-af-zu').click()
        expect(t.locator('[name=text]')).to_have_value('')

    def test_nur_akuttermin(self):
        self.angebot(arten=(), texte={**TEXTE, 'hinweis': 'Nur akute Beschwerden, bitte mit Maske.'})
        s = self.seite('/praxis/', 1440)
        s.locator('.ph-af-knopf').click()
        expect(s.locator('.ph-t-schritt')).to_contain_text('Schritt 1 von 3')
        expect(s.locator('.ph-t-nur')).to_have_text('Nur akute Beschwerden, bitte mit Maske.')
        self.assertEqual(s.locator('.ph-t-weg:visible, .ph-t-zurueck:visible').count(), 0)

    def test_direktlinks(self):
        """?anfrage=akut|kontakt, zum Beispiel aus dem Google-Unternehmensprofil."""
        def neu(pfad, breite=390, **mehr):
            if self.kontext:
                self.kontext.pages[0].unroute_all(behavior='ignoreErrors')
                self.kontext.close()
            self.kontext = None
            return self.seite(pfad, breite, **mehr)
        self.angebot()
        s = neu('/praxis/?x=1&anfrage=akut&y=2#oben')
        t = s.locator('.ph-termin')
        expect(t.locator('.ph-t-schritt')).to_have_text('Schritt 1 von 3 · Worum geht es?')
        self.assertTrue(s.locator('dialog').evaluate('d => d.open'))
        self.assertEqual(s.evaluate('document.activeElement.className'), 'ph-t-titel')
        self.assertEqual(s.url, self.url + '/praxis/?x=1&y=2#oben', 'nur dieser Parameter verschwindet')
        self.assertFalse([u for u in self.adressen[1:] if 'anfrage=' in u])
        t.locator('.ph-t-zurueck').click()
        expect(s.locator('.ph-t-kachel')).to_be_visible()
        s.reload()
        expect(s.locator('.ph-af-knopf')).to_be_visible()
        self.assertFalse(s.locator('dialog').evaluate('d => d.open'), 'Neuladen: normale Seite')
        s = neu('/praxis/?anfrage=kontakt')
        expect(s.locator('textarea[name=nachricht]')).to_be_focused()
        self.assertTrue(s.locator('textarea[name=nachricht]').evaluate('e => { const r = e.getBoundingClientRect(); return r.top >= 0 && r.bottom <= innerHeight; }'),
                        'ohne Scrollen zu sehen')
        self.assertEqual(s.locator('input[name=art]').evaluate_all('l => l.filter(i => i.checked).map(i => i.value)'), ['sonstiges'])
        self.assertEqual(s.url, self.url + '/praxis/')
        # angehalten: wie beim Tippen auf die Kachel
        self.angebot(buchen=False)
        s = neu('/praxis/?anfrage=akut')
        expect(s.locator('.ph-t-satz')).to_be_visible()
        # nicht eingerichtet: die Auswahl, nichts angekreuzt
        self.angebot(zeigen=False)
        s = neu('/praxis/?anfrage=akut')
        expect(s.locator('.ph-af-kacheln')).to_be_visible()
        self.assertEqual([s.locator('.ph-t-kachel').count(), s.locator('input[name=art]:checked').count()], [0, 0])
        self.angebot(arten=('rezept', 'ueberweisung'))
        s = neu('/praxis/?anfrage=kontakt')
        expect(s.locator('.ph-af-kacheln')).to_be_visible()
        self.assertEqual(s.locator('input[name=art]:checked').count(), 0)
        # nur der Akuttermin: Wer Kontakt sucht, bleibt auf der Seite. Unbekannte Werte ebenso
        self.angebot(arten=())
        for pfad in ('/praxis/?anfrage=kontakt', '/praxis/?anfrage=akutes', '/praxis/?anfrage=', '/praxis/?xanfrage=akut'):
            s = neu(pfad)
            self.assertFalse(s.locator('dialog').evaluate('d => d.open'), pfad)
        self.angebot()
        self.assertEqual(neu('/praxis/?anfrage=akut', java_script_enabled=False).locator('dialog:visible').count(), 0, 'ohne JavaScript normale Seite')
        # nur der Kurzcode auf der Seite: dorthin springen
        s = neu('/termin/?anfrage=kontakt')
        expect(s.locator('textarea[name=nachricht]')).to_be_focused()
        expect(s.locator('.ph-t-titel')).to_be_hidden()
        for ziel, stelle in (('akut', '.ph-t-titel'), ('kontakt', 'textarea[name=nachricht]')):
            s = neu(f'/anfrage/?anfrage={ziel}')
            expect(s.locator(stelle)).to_be_focused()
            expect(s.locator(stelle)).to_be_in_viewport()
            self.assertEqual(s.url, self.url + '/anfrage/')
        s = neu('/anfrage/')
        self.assertEqual(s.evaluate('scrollY'), 0)

    def test_direktlinks_sonderfaelle(self):
        """Zusätze von Google, Zurück-Taste, noch einmal antippen, alte Browser, verdrehte Adressen."""
        def neu(pfad, vorher='', **mehr):
            if self.kontext:
                self.kontext.pages[0].unroute_all(behavior='ignoreErrors')
                self.kontext.close()
            self.kontext = None
            s = self.seite('/anfrage/' if vorher else pfad, **mehr)
            s.wait_for_load_state('networkidle')
            if vorher:
                s.add_init_script(vorher)
                s.goto(self.url + pfad)
            return s
        titel = '.ph-t-titel'
        self.angebot(termin='https://termine.example.org/praxis')
        for pfad, danach in (('/praxis/?anfrage=akut&utm_source=google&gclid=Ab_1-2', '/praxis/?utm_source=google&gclid=Ab_1-2'),
                             ('/praxis/?utm_source=google&anfrage=akut', '/praxis/?utm_source=google'),
                             ('/praxis/?anfrage=akut&x=%22%3E%3Cscript%3Ealert(1)%3C/script%3E#"><img src=x onerror=alert(1)>', None)):
            s = neu(pfad)
            expect(s.locator(titel)).to_be_focused()
            self.assertEqual(s.locator('script').count(), 1)
            self.assertEqual(s.locator('img').count(), 0)
            if danach:
                self.assertEqual(s.url, self.url + danach)
        # Noch einmal antippen öffnet wieder; Zurück führt dorthin, wo man herkam
        s = neu('/anfrage/')
        for _ in range(2):
            s.goto(self.url + '/praxis/?anfrage=akut')
            expect(s.locator(titel)).to_be_focused()
            s.wait_for_load_state('networkidle')
        self.assertEqual(s.evaluate('history.length'), 4, 'leere Seite, diese und zweimal der Link: kein zusätzlicher Eintrag im Verlauf')
        s.go_back(wait_until='networkidle')
        s.go_back(wait_until='networkidle')
        self.assertEqual(s.url, self.url + '/anfrage/')
        # Ab Schritt 2 geht die Zurück-Taste nur einen Schritt zurück, die Eingaben bleiben
        s = neu('/praxis/?anfrage=akut')
        s.locator('.ph-t-anlaesse label', has_text='Halsschmerzen').click()
        s.locator('.ph-t-bedarf label', has_text='Rezept').click()
        s.locator('.ph-t-weiter').click()
        expect(s.locator('.ph-t-schritt')).to_contain_text('Schritt 2 von 3')
        s.evaluate('history.back()')
        expect(s.locator('.ph-t-schritt')).to_contain_text('Schritt 1 von 3')
        self.assertTrue(s.locator('dialog').evaluate('d => d.open'))
        self.assertTrue(s.locator('.ph-t-anlaesse label', has_text='Halsschmerzen').locator('input').is_checked())
        self.assertEqual(s.url, self.url + '/praxis/')
        # Fremde Werte tun nichts
        for wert in ('<script>alert(1)</script>', 'akut"onload="alert(1)', 'AKUT', 'akut#', '%61kut', '__proto__', 'akut,kontakt'):
            s = neu('/praxis/?anfrage=' + wert)
            self.assertEqual(s.locator('dialog').evaluate('d => d.open'), wert == 'akut#', wert)
            self.assertEqual(s.locator('script').count(), 1)
        # Alte Browser ohne Fenster: normale Seite; mit dem Kurzcode geht es trotzdem
        ohne = 'delete HTMLDialogElement.prototype.showModal;'
        for ziel in ('akut', 'kontakt'):
            s = neu(f'/praxis/?anfrage={ziel}', ohne)
            self.assertTrue(s.locator('h2', has_text='Willkommen').is_visible())
            self.assertEqual(s.locator('.ph-af-knopf:visible, dialog:visible').count(), 0)
        s = neu('/anfrage/?anfrage=akut', ohne)
        expect(s.locator(titel)).to_be_focused()
        # „//praxis/“ hielte der Browser für einen fremden Rechner
        s = neu('//praxis/?anfrage=akut')
        expect(s.locator(titel)).to_be_focused()
        self.assertEqual(s.url, self.url + '//praxis/')

    def test_andere_termine_beim_kurzcode(self):
        """Die Seite mit [praxisherz_termin] hat keinen schwebenden Knopf: Alle anderen Termine bleiben trotzdem erreichbar."""
        self.angebot(termin='https://termine.example.org/praxis')
        s = self.seite('/termin/')
        a = s.locator('.ph-t-andere:visible')
        expect(a).to_have_count(1)
        expect(a).to_contain_text('Andere Termine')
        self.assertEqual([a.get_attribute('href'), a.get_attribute('target')], ['https://termine.example.org/praxis', '_blank'])
        self.handlich(s)
        a.scroll_into_view_if_needed()
        self.bild(s, '14-kurzcode-andere-390')
        self.angebot([], termin='https://termine.example.org/praxis')
        s.reload()
        expect(s.locator('.ph-t-satz')).to_be_visible()
        expect(a).to_have_count(1)
        self.bild(s, '15-kurzcode-anrufen-390')
        self.kontext.close()
        s = self.seite('/termin/', java_script_enabled=False)
        expect(s.locator('.ph-t-andere:visible')).to_have_count(1)

    def test_ohne_javascript(self):
        s = self.seite('/termin/', java_script_enabled=False)
        self.assertEqual(s.locator('input:visible, button:visible').count(), 0)
        text = s.locator('body').inner_text()
        for teil in ('030 23125100', '112', '116 117', 'Bitte rufen Sie uns an'):
            self.assertIn(teil, text.replace('\xa0', ' '))
        self.bild(s, '14-ohne-javascript-390')

    def test_absagen(self):
        s = self.seite('/?pt#AbCdEfGhIjKlMnOpQrSt-_')
        self.assertIn('Möchten Sie den Termin aus unserer SMS absagen?', s.locator('h1').inner_text())
        self.bild(s, '15-absagen-390')
        s.wait_for_timeout(500)
        self.assertFalse([u for u in self.adressen if u.endswith('/v1/termin')], 'ohne Tippen wird nichts abgesagt')
        s.locator('.ph-ab-ja').click()
        expect(s.locator('.ph-ab-status')).to_have_text('Danke. Falls der Termin noch bestand, ist er abgesagt.', timeout=30000)
        self.assertEqual(s.url, self.url + '/?pt', 'Code aus der Adresszeile')
        self.assertFalse([u for u in self.adressen if 'AbCdEf' in u.split('#')[0]], 'Code nie an den Webserver')
        self.bild(s, '16-abgesagt-390')
        a = self.angebot()
        self.assertEqual([x['platz'] for x in a['pakete']], [''])
        erste = re.sub(r'\s+', ' ', s.locator('main').inner_text())
        # zweite SMS im selben Tab: Der Browser lädt von selbst nicht neu, gelten muss trotzdem der neue Link
        for code in ('ZweiterCodeAusDerSMS-1', 'DritterCodeAusDerSMS-1'):
            s.evaluate("c => { document.documentElement.dataset.vorher = '1'; location.hash = c; }", code)
            expect(s.locator('html:not([data-vorher]) .ph-ab-ja')).to_be_visible()      # erst wenn die Seite wirklich neu geladen ist
            s.wait_for_load_state('load')
        self.assertEqual(len([u for u in self.adressen if u.endswith('/v1/termin')]), 1, 'auch danach nichts ohne Tippen')
        # unsinniger Link: genau derselbe Ablauf
        s.goto('about:blank')
        s.goto(self.url + '/?pt#quatsch')
        s.locator('.ph-ab-ja').click()
        expect(s.locator('.ph-ab-status')).to_contain_text('Danke.', timeout=30000)
        self.assertEqual(re.sub(r'\s+', ' ', s.locator('main').inner_text()), erste)
        self.adressen = [u for u in self.adressen if u != 'about:blank']


if __name__ == '__main__':
    unittest.main()
