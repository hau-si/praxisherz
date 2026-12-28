"""Kalender im echten Browser (Chromium über Playwright) gegen die Vorschau mit erfundenen Daten: leerer Kalender, Zeiten eintragen, Termin mit einem Klick
vergeben, „Ist da“, verlegen, „Rückgängig“; zweiter Termin, belegte Zeit, Einschieben, zweite Terminart; Breite am Handy; SMS an hinterlegte, neue und andere
Nummern; Tag sperren. Ohne Playwright übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_kalender.py"""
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

# Dienstag, 12.01.2027, 10:02 Uhr
JETZT = str(int(datetime.datetime(2027, 1, 12, 10, 2, tzinfo=zoneinfo.ZoneInfo('Europe/Berlin')).timestamp()))


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Kalender(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-kal-')
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp, PHP_CLI_SERVER_WORKERS='3', PRAXISHERZ_KALENDER_JETZT=JETZT)
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        for f in glob.glob(cls.tmp + '/kalender/kalender.db*'):   # leerer Kalender wie nach der Installation
            os.unlink(f)
        # Im Verzeichnis: Max Mustermann mit hinterlegter Handynummer, Pia Probe ohne
        anlegen = ('require "core/php/Verzeichnis.php"; $v = "Praxisherz\\Core\\Verzeichnis"; $v::$ordner = $argv[1] . "/patienten";'
                   '$v::speichern((int)($v::nachPatientennummer("4711")["rid"] ?? 0), ["nummer" => "4711", "vorname" => "Max", "nachname" => "Mustermann",'
                   '"geburt" => "01.04.1970", "handy" => "0151 23456789"], "patient");'
                   '$v::speichern(0, ["nummer" => "4790", "vorname" => "Pia", "nachname" => "Probe", "geburt" => "02.05.1980"], "patient");')
        subprocess.run(['php', '-r', anlegen, cls.tmp], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL)
        os.makedirs(cls.tmp + '/meldungen', exist_ok=True)
        port = freier_port()
        cls.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT, env=env,
                                      stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
        warten_auf(port)
        cls.url = f'http://127.0.0.1:{port}/kalender'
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

    def seite(self, breite=1440, hoehe=1000):
        s = self.browser.new_page(viewport={'width': breite, 'height': hoehe}, locale='de-DE')
        s.set_default_timeout(10000)
        self.fehler = []
        s.on('pageerror', lambda e: self.fehler.append(str(e)))
        s.on('console', lambda m: self.fehler.append(m.text) if m.type == 'error' and 'favicon' not in str(m.location) else None)
        self.addCleanup(s.close)
        return s

    def geordnet(self, s):
        s.locator('.pk-platz .patient-karte').wait_for()
        s.locator('.pk-platz .patient-karte').scroll_into_view_if_needed()
        self.assertAlmostEqual(s.locator('.pk-platz .patient-karte').bounding_box()['width'], s.locator('.seitenkopf').bounding_box()['width'], delta=1)
        self.assertLess(s.locator('.kal-schnell').bounding_box()['height'], 620)

    def zeile(self, s, uhr):
        return s.locator('.kal-tag .kal-z', has=s.locator('.kal-uhr', has_text=re.compile(f'^{uhr}$')))

    def ablage(self, ordner):
        return [json.loads(pathlib.Path(f).read_text()) for f in sorted(glob.glob(f'{self.tmp}/{ordner}/*.json'))]

    def leeren(self, ordner):
        for f in glob.glob(f'{self.tmp}/{ordner}/*.json'):
            os.unlink(f)

    def waehlen(self, s, wo, suche='Musterm', name='Mustermann, Max'):
        s.locator(f'{wo} input[type=search]').fill(suche)
        s.locator('.ph-treffer li[data-i]').first.click()
        s.locator(f'{wo} .patient-karte strong', has_text=name).wait_for()
        s.mouse.move(2, 2)      # Rutscht der Karteninhalt unter der Maus nach, verwirft die Basis Klicks für 0,4 s

    def test_1_vom_leeren_kalender_bis_rueckgaengig(self):
        s = self.seite()
        s.goto(self.url + '/')
        self.assertEqual(s.locator('.kal-schnell, .kal-tage').count(), 0)
        s.get_by_role('link', name='Terminzeiten eintragen').click()
        for tag, zeit in (('Dienstag', '10-11'), ('Mittwoch', '8-9')):
            s.get_by_label(tag, exact=True).fill(zeit)
        s.get_by_role('button', name='Zeiten speichern').click()
        s.get_by_text('Zeiten gespeichert.').wait_for()
        self.assertIn('Di 10:00–11:00, Mi 08:00–09:00 · 24 Zeiten', s.locator('.kal-plaene').inner_text().replace('\n', ' '))
        # Am Telefon: Name tippen, Treffer, ein Klick
        s.goto(self.url + '/')
        knopf = s.get_by_role('button', name='10:00 eintragen')
        knopf.click()
        s.get_by_text('Bitte zuerst den Patienten wählen.').wait_for()   # ohne Patient geschieht nichts
        feld = s.locator('.pk-platz input[type=search]')
        self.assertTrue(feld.evaluate('e => e === document.activeElement'))
        # Das Suchfeld ist nicht abgeschnitten
        self.assertEqual(feld.get_attribute('placeholder'), 'Patient suchen: Name, Geburtsdatum oder Patientennummer')
        self.assertLessEqual(feld.evaluate('e => { const c = document.createElement("canvas").getContext("2d"); c.font = getComputedStyle(e).font; '
                                           'return c.measureText(e.placeholder).width - e.clientWidth }'), 0)
        self.waehlen(s, '.pk-platz')
        s.locator('.kal-dazu label', has_text='SMS mit Tag und Uhrzeit an 0151 23456789').wait_for()
        self.assertEqual(s.locator('.kal-stimmt, .kal-anders').count(), 0)       # beim Patienten hinterlegt: nichts zu fragen
        knopf.click()
        z = self.zeile(s, '10:00')
        z.get_by_text('Mustermann, Max').wait_for()
        self.assertNotIn('Muster', s.url)
        self.assertEqual([a['text'] for a in self.ablage('kalender-ausgang')], ['Guten Tag, Ihr Termin ist am Dienstag, 12. Januar um 10:00 Uhr. '
                         'Nur für akute Beschwerden, keine anderen Anliegen.'
                         ' Ihre Praxis Dr. Beispiel'])
        # Der nächste Anrufer: Die Leiste ist leer, auch nach dem Neuladen und unter „Termin vergeben“; in den anderen Modulen bleibt der Patient gewählt
        for u in (None, '/', '/vergeben', '/'):
            if u:
                s.goto(self.url + u)
            s.locator('[data-kal-patient] input[type=search]').wait_for()
            self.assertEqual(s.locator('[data-kal-patient] .ph-wahl-karte').count(), 0)
        self.assertEqual(s.evaluate("JSON.parse(sessionStorage.getItem('ph-patient')).nachname"), 'Mustermann')
        self.assertNotIn('Muster', s.evaluate("sessionStorage.getItem('kal-vergeben')"))
        s.get_by_role('button', name='10:05 eintragen').click()
        s.get_by_text('Bitte zuerst den Patienten wählen.').wait_for()
        # Läuft der Zugang zu T2med ab, bekommt derselbe Patient eine neue Kennung: Vergeben bleibt vergeben
        s.evaluate("() => { const p = JSON.parse(sessionStorage.getItem('ph-patient')); p.id = '0123456789abcdef'; sessionStorage.setItem('ph-patient', JSON.stringify(p)) }")
        s.goto(self.url + '/')
        s.locator('.pk-platz input[type=search]').wait_for()
        # Neue Wahl desselben Patienten gilt wieder, auch auf der nächsten Seite
        self.waehlen(s, '.pk-platz')
        s.goto(self.url + '/vergeben')
        s.locator('.pk-platz .patient-karte strong', has_text='Mustermann, Max').wait_for()
        s.locator('.pk-platz .pk-weg').click()
        s.goto(self.url + '/')
        s.locator('.pk-platz input[type=search]').wait_for()
        # Die Meldung zerdrückt die Schnellleiste nicht und steht nicht doppelt da
        self.geordnet(s)
        # Ist da, und wieder zurück
        z.get_by_role('button', name='Ist da').click()
        z.get_by_text('da 10:02').wait_for()
        z.locator('details.plus-menue summary').click()
        z.get_by_role('button', name='Doch nicht da').click()
        z.get_by_role('button', name='Ist da').wait_for()
        # Verlegen auf eine andere Zeit
        z.locator('details.plus-menue summary').click()
        z.get_by_role('link', name='Verlegen').click()
        s.locator('.kal-bisher', has_text='Di 12.01., 10:00 Uhr').wait_for()
        s.locator('[data-kal-andere] > summary').click()      # die Vorschläge zeigen verschiedene Tage, heute steht hier
        s.locator('.kal-zeit:visible', has_text='10:10').click()
        s.locator('.kal-fazit strong', has_text='Di 12.01., 10:10 Uhr').wait_for()
        s.get_by_role('button', name='Termin verlegen').click()
        s.locator('form.rueck').wait_for()
        self.assertIn('Mustermann', self.zeile(s, '10:10').inner_text())
        self.assertIn('frei', self.zeile(s, '10:00').inner_text())
        # Rückgängig: wieder die alte Zeit
        s.get_by_role('button', name=re.compile('Rückgängig')).click()
        s.get_by_text('Zurückgenommen.').wait_for()
        self.assertIn('Mustermann', self.zeile(s, '10:00').inner_text())
        self.assertIn('frei', self.zeile(s, '10:10').inner_text())
        self.assertEqual(self.fehler, [])

    def test_2_zweiter_termin_belegt_und_einschieben(self):
        s = self.seite()
        s.goto(self.url + '/vergeben')
        self.assertEqual(s.locator('.kal-mehrere').count(), 0, 'nur Akuttermine: davon sieht die Praxis nichts')
        self.waehlen(s, '.pk-platz')
        s.locator('.kal-schon', has_text='Hat schon einen Termin: Di 12.01., 10:00 Uhr').wait_for()
        s.get_by_text('Fieber', exact=True).click()
        s.get_by_text('AU', exact=True).click()
        s.get_by_text('1 Tag vorher').click()
        # Anderer Tag: freie Zeiten nachladen
        s.locator('[data-kal-andere] > summary').click()
        s.get_by_label('Tag', exact=True).fill('2027-01-13')
        s.locator('[data-kal-tageszeiten] .kal-zeit', has_text='08:30').click()
        s.locator('.kal-fazit strong', has_text='Mi 13.01., 08:30 Uhr').wait_for()
        self.assertIn('am Mittwoch, 13. Januar um 08:30 Uhr', s.locator('.kal-sms').inner_text())
        s.get_by_role('button', name='Termin vergeben').click()
        s.locator('.loeschen-frage', has_text='Zweiter Termin?').get_by_role('button', name='Ja').click()
        z = self.zeile(s, '08:30')
        z.get_by_text('AU ab 12.01. für 3 Tage').wait_for()
        self.assertIn('Fieber', z.inner_text())
        # Noch einer aus der Schnellleiste: Seine anderen Termine stehen schon gelb da, nach dem Vergeben keine zweite Meldung
        s.goto(self.url + '/')
        self.waehlen(s, '.pk-platz')
        s.locator('.kal-schon').wait_for()
        s.locator('.kal-schnell .kal-knoepfe button.primary').first.click()
        s.locator('.loeschen-frage').get_by_role('button', name='Ja').click()
        s.locator('form.rueck').wait_for()
        self.assertEqual(s.locator('main p.notice').count(), 0)
        self.assertEqual(s.get_by_text('Termin vergeben').count(), 1)
        # Eine Meldung (hier: die Seite wusste noch nichts von den Terminen) steht unter der Patientenkarte, nicht als Spalte daneben
        s.goto(self.url + '/')
        self.waehlen(s, '.pk-platz')
        s.locator('.kal-schon').wait_for()
        s.evaluate("document.querySelectorAll('[name=schon]').forEach(e => e.remove())")
        s.locator('.kal-schnell .kal-knoepfe button.primary').first.click()
        s.locator('.loeschen-frage').get_by_role('button', name='Ja').click()
        s.locator('.kal-schnell p.notice', has_text='Dieser Patient hat schon 3 andere Termine:').wait_for()
        self.geordnet(s)
        # Einschieben auf eine vergebene Uhrzeit: erst nur mit der ausdrücklichen Wahl
        s.goto(self.url + '/vergeben')
        self.waehlen(s, '.pk-platz')
        s.locator('.kal-schon').wait_for()
        s.locator('[data-kal-andere] > summary').click()
        s.get_by_label('Tag', exact=True).fill('2027-01-13')
        self.assertTrue(s.locator('[data-kal-einschieben]').is_disabled())
        s.get_by_label('Uhrzeit', exact=True).fill('08:30')
        self.assertFalse(s.locator('[data-kal-einschieben]').is_disabled())
        s.get_by_role('button', name='Termin vergeben').click()
        s.locator('.loeschen-frage').get_by_role('button', name='Ja').click()
        s.get_by_text('eingeschoben', exact=True).wait_for()
        self.assertEqual(self.zeile(s, '08:30').count(), 2)
        self.assertEqual(self.fehler, [])

    def test_3_zweite_terminart_und_breiten(self):
        s = self.seite()
        s.goto(self.url + '/einstellungen?art=neu')
        s.get_by_label('Name', exact=True).fill('Gespräch')
        s.get_by_label('Dauer in Minuten', exact=True).fill('30')
        s.get_by_role('button', name='Anlegen', exact=True).click()
        s.get_by_text('Terminart gespeichert.').wait_for()
        s.get_by_label('Donnerstag', exact=True).fill('14-16')
        s.get_by_role('button', name='Zeiten speichern').click()
        s.get_by_text('Zeiten gespeichert.').wait_for()
        s.goto(self.url + '/')
        s.locator('.kal-schnell .vg-chip', has_text='Gespräch').click()
        self.assertTrue(s.get_by_role('button', name='Do 14.01. 14:00 eintragen').is_visible())
        self.assertFalse(s.get_by_role('button', name='10:05 eintragen').is_visible())
        s.goto(self.url + '/woche')
        self.assertEqual(s.locator('.kal-wblock .zeilen .frei').count(), 4)
        s.locator('.kal-wblock .zeilen .frei').nth(1).click()
        s.locator('.kal-fazit strong', has_text='Do 14.01., 14:30 Uhr').wait_for()
        for breite in (390, 768, 1024, 1200, 1440):
            s.set_viewport_size({'width': breite, 'height': 900})
            for u in ('/', '/woche', '/vergeben', '/einstellungen'):
                s.goto(self.url + u)
                self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0, f'{u} bei {breite} px')
        self.assertEqual(self.fehler, [])

    def test_4_handynummer_und_sms(self):
        s = self.seite()
        s.goto(self.url + '/vergeben')
        s.get_by_role('button', name='Termin vergeben').click()
        meldung = s.get_by_text('Bitte zuerst den Patienten wählen.')
        meldung.wait_for()
        s.get_by_role('button', name='Von Hand').click()
        for feld, wert in (('Nachname', 'Beispiel'), ('Vorname', 'Jonas'), ('Geburtsdatum', '02.03.1985')):
            s.get_by_label(feld).first.fill(wert)
        s.locator('.pk-platz').get_by_role('button', name=re.compile('Übernehmen')).first.click()
        s.locator('.pk-platz .patient-karte strong', has_text='Beispiel, Jonas').wait_for()
        self.assertEqual(meldung.count(), 0)                   # sie gilt nicht mehr
        s.mouse.move(2, 2)
        nummer, haken = s.locator('[data-kal-handy]:visible'), s.locator('[data-kal-smsan]')
        self.assertTrue(haken.is_disabled())
        nummer.press_sequentially('0151 23456789')
        self.assertTrue(haken.is_checked())                    # vorgeschlagen, sobald die Nummer stimmt
        haken.click()                                          # direkt aus dem Feld heraus: Der Klick zählt genau einmal
        self.assertFalse(haken.is_checked())
        haken.click()
        self.assertTrue(haken.is_checked())
        nummer.click()
        s.keyboard.press('End')
        s.keyboard.press('Backspace')
        s.keyboard.type('0')
        self.assertTrue(haken.is_checked())
        # Von Hand, ohne Eintrag im Verzeichnis: nicht hinterlegt, also ohne Hinweissatz und ohne „eintragen“
        s.locator('.kal-sms small', has_text='nicht beim Patienten hinterlegt').wait_for()
        self.assertEqual(s.locator('.kal-stimmt, .kal-anders').count(), 0)
        text = s.locator('.kal-sms p').inner_text()
        self.assertTrue(text.startswith('Guten Tag, Ihr Termin ist am ') and text.endswith(' Uhr. Ihre Praxis Dr. Beispiel'), text)
        self.leeren('kalender-ausgang')
        s.get_by_role('button', name='Termin vergeben').click()
        s.locator('form.rueck', has_text='Die SMS wird gleich verschickt.').wait_for()
        self.assertEqual([a['text'] for a in self.ablage('kalender-ausgang')], [text])
        s.locator('form.rueck button').click()
        s.get_by_text('Zurückgenommen.').wait_for()
        self.assertEqual(self.fehler, [])

    def test_5_nummer_eintragen_und_andere_nummer(self):
        s = self.seite()
        for o in ('kalender-ausgang', 'meldungen'):
            self.leeren(o)
        s.goto(self.url + '/vergeben')
        self.waehlen(s, '.pk-platz', 'Probe', 'Probe, Pia')
        nummer, text = s.locator('[data-kal-handy]:visible'), s.locator('.kal-sms p')
        neutral = text.inner_text()
        nummer.press_sequentially('0160 1234567')
        stimmt = s.get_by_label('Nummer stimmt, beim Patienten eintragen')
        stimmt.wait_for()
        # Sichtbar, vorgewählt, abwählbar; die Vorschau folgt dem Haken
        self.assertTrue(stimmt.is_checked())
        self.assertIn('Nur für akute Beschwerden', text.inner_text())
        stimmt.click()                          # direkt aus dem Feld heraus: Der Haken bleibt, wie ihn der Klick gesetzt hat
        s.wait_for_timeout(600)
        self.assertFalse(stimmt.is_checked())
        self.assertEqual(text.inner_text(), neutral)
        stimmt.click()
        gezeigt = text.inner_text()
        s.get_by_role('button', name='Termin vergeben').click()
        s.locator('p.notice', has_text='Handynummer beim Patienten eingetragen.').wait_for()
        m = self.ablage('meldungen')
        self.assertEqual((len(m), m[0]['handy'], m[0]['kontakt_bestaetigt'], m[0]['patient']['nummer']), (1, '+491601234567', True, '4790'))
        self.assertEqual([a['text'] for a in self.ablage('kalender-ausgang')], [gezeigt])
        # Eine andere als die hinterlegte: Warnung, Rückfrage, nichts wird ersetzt
        self.leeren('kalender-ausgang')
        s.goto(self.url + '/vergeben')
        self.waehlen(s, '.pk-platz')
        s.locator('.kal-sms small', has_text='Der Anlass steht nie').wait_for()
        nummer.fill('0151 99999999')
        s.locator('.kal-anders', has_text='Andere Nummer als hinterlegt: 0151 99999999 statt 0151 23456789').wait_for()
        self.assertEqual(s.locator('.kal-stimmt').count(), 0)
        gezeigt = text.inner_text()
        self.assertNotIn('akute Beschwerden', gezeigt)
        haken, knopf = s.locator('[data-kal-smsan]'), s.locator('button.kal-los')
        self.assertIn('andere Nummer', knopf.get_attribute('data-frage'))
        haken.uncheck()
        self.assertNotIn('Nummer', knopf.get_attribute('data-frage') or '')      # ohne SMS gibt es dazu nichts zu fragen
        haken.check()
        knopf.click()
        s.locator('.loeschen-frage', has_text='andere Nummer').get_by_role('button', name='Ja').click()
        s.locator('form.rueck').wait_for()
        self.assertEqual([(a['an'], a['text']) for a in self.ablage('kalender-ausgang')], [('+4915199999999', gezeigt)])
        self.assertEqual(len(self.ablage('meldungen')), 1)
        # Angaben ändern: dieselbe Warnung; zurück auf die hinterlegte Nummer, und sie verschwindet
        s.locator('.kal-z.wahl details.plus-menue summary').click()
        s.get_by_role('link', name='Angaben ändern').click()
        s.locator('.kal-anders').wait_for()
        nummer.fill('0151 23456789')
        s.locator('.kal-anders').wait_for(state='detached')
        self.assertEqual(self.fehler, [])

    def test_6_tag_sperren(self):
        s = self.seite()
        s.goto(self.url + '/?tag=2027-01-19')
        self.assertEqual(s.locator('.kal-tag .kal-z.frei').count(), 12)
        s.get_by_role('button', name='Tag für neue Termine sperren').click()
        s.locator('.kal-sperre', has_text='Für neue Termine gesperrt').wait_for()
        self.assertEqual(s.locator('.kal-tag .kal-z.frei').count(), 0)
        # Bewusst einschieben: Tag und Uhrzeit stehen schon da
        s.get_by_role('link', name='Trotzdem einschieben').click()
        self.waehlen(s, '.pk-platz')
        s.locator('.kal-fazit strong', has_text='Di 19.01., 10:00 Uhr').wait_for()
        s.locator('[data-kal-tageszeiten]', has_text='Für neue Termine gesperrt').wait_for()
        s.locator('button.kal-los').click()
        s.locator('.loeschen-frage').get_by_role('button', name='Ja').click()
        s.locator('.kal-tag .tag', has_text='eingeschoben').wait_for()
        s.get_by_role('button', name='Aufheben').click()
        s.get_by_text('Der Tag ist wieder offen für neue Termine.').wait_for()
        self.assertEqual(s.locator('.kal-sperre').count(), 0)
        # „Arzt fällt aus“ sagt ab und sperrt die Zeit gleich mit; „Rückgängig“ nimmt beides zurück
        frei = s.locator('.kal-tag .kal-z.frei').count()
        self.assertGreater(frei, 0)
        s.get_by_role('link', name='Arzt fällt aus', exact=True).click()
        self.assertTrue(s.get_by_label('Zeit für neue Termine sperren').is_checked())
        s.get_by_role('button', name='1 Termin absagen').click()
        s.locator('.kal-af-rueck', has_text='1 Termin abgesagt.').wait_for()
        s.goto(self.url + '/?tag=2027-01-19')
        self.assertEqual(s.locator('.kal-tag .kal-z.frei').count(), 0)
        s.locator('.kal-af-rueck').get_by_role('button', name='Rückgängig').click()
        s.locator('.kal-af-rueck').wait_for(state='detached')
        s.goto(self.url + '/?tag=2027-01-19')
        self.assertEqual(s.locator('.kal-tag .kal-z.frei').count(), frei)
        s.locator('.kal-tag .tag', has_text='eingeschoben').wait_for()
        for breite in (390, 1440):
            s.set_viewport_size({'width': breite, 'height': 900})
            self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0)
        self.assertEqual(self.fehler, [])

    def test_7_nach_einem_fehler_bleibt_der_patient(self):
        s = self.seite()
        s.goto(self.url + '/')
        self.waehlen(s, '.pk-platz')
        # Inzwischen sperrt jemand anderes den Tag
        t = self.browser.new_page(locale='de-DE')
        self.addCleanup(t.close)
        t.goto(self.url + '/')
        t.get_by_role('button', name='Tag für neue Termine sperren').click()
        t.locator('.kal-sperre').wait_for()
        s.locator('.kal-schnell .kal-knoepfe button.primary').first.click()
        if s.locator('.loeschen-frage').count():
            s.locator('.loeschen-frage').get_by_role('button', name='Ja').click()
        s.locator('p.error', has_text='Für neue Termine gesperrt').wait_for()
        s.locator('.pk-platz .patient-karte strong', has_text='Mustermann, Max').wait_for()
        self.assertIn('Morgen', s.locator('.kal-wann strong').first.inner_text())
        t.set_viewport_size({'width': 390, 'height': 850})                      # am Handy mit langem Knopf „Mi 13.01. 08:00 eintragen“
        self.assertLessEqual(t.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0)
        t.get_by_role('button', name='Aufheben').click()
        t.get_by_text('Der Tag ist wieder offen').wait_for()

    def test_8_patient_aus_t2med(self):
        s = self.seite()
        aufruf = ("ref => sessionStorage.setItem('ph-patient', JSON.stringify({id: ref.repeat(16), zeit: Date.now(), modul: 'telefon', pfad: '/telefon', "
                  "ref: 'ctx-' + ref, csrf: 'x', vorname: 'Tom', nachname: 'Muster', name: 'Tom Muster', geburtsdatum: '1990-06-07', nummer: '4795'}))")
        s.goto(self.url + '/')
        s.evaluate(aufruf, 'a')
        s.goto(self.url + '/')
        karte = s.locator('.pk-platz .patient-karte', has_text='Muster')
        karte.wait_for()
        s.locator('.kal-schnell .kal-knoepfe button.primary').first.click()
        s.locator('form.rueck').wait_for()
        # Vergeben: Leiste leer. Ein neuer Aufruf desselben Patienten gilt wieder
        s.goto(self.url + '/')
        s.locator('.pk-platz input[type=search]').wait_for()
        self.assertEqual(karte.count(), 0)
        s.wait_for_timeout(5)
        s.evaluate(aufruf, 'b')
        s.goto(self.url + '/')
        karte.wait_for()
        self.assertEqual(self.fehler, [])

    def test_a_wunschzeit_und_grosse_ansicht(self):
        s = self.seite()
        # Die Skripte der übrigen Teile hören auf „andere Zeit“ und „anderer Patient“
        s.add_init_script("window.kal = []; ['zeit', 'patient'].forEach(w => document.addEventListener('kal:' + w, e => window.kal.push([w, e.detail])));")
        s.goto(self.url + '/vergeben')
        self.assertEqual([w for w, d in s.evaluate('window.kal') if w == 'patient' and d], [])
        self.waehlen(s, '.pk-platz', 'Probe', 'Probe, Pia')
        for _ in range(100):
            if s.evaluate("window.kal.some(x => x[0] === 'patient' && x[1])"):
                break
            s.wait_for_timeout(50)
        self.assertEqual([d is not None and 'termine' in d for w, d in s.evaluate('window.kal') if w == 'patient'][-2:], [False, True])
        vorher = len([1 for w, _ in s.evaluate('window.kal') if w == 'zeit'])
        # Beim Akuttermin stehen zuerst die nächsten freien Zeiten da, die Wunschzeit ist zugeklappt (auch mit der Tastatur zu öffnen)
        self.assertTrue(s.locator('.kal-zeit').first.is_visible())
        self.assertFalse(s.locator('[data-kal-wtext]').is_visible())
        s.locator('[data-kal-wuensche] > summary').press('Enter')
        # „in 6 Wochen“ getippt oder angetippt: dasselbe Ziel, die nächstliegende Zeit ist schon gewählt
        s.locator('[data-kal-wtext]').fill('in 6 Wochen')
        s.locator('.kal-fazit strong', has_text='Di 23.02., 10:00 Uhr').wait_for()
        zeiten = [d for w, d in s.evaluate('window.kal') if w == 'zeit']
        self.assertGreater(len(zeiten), vorher)
        self.assertTrue(zeiten[-1]['beginn'] > 0 and zeiten[-1]['satz'].startswith('Dienstag, 23. Februar um 10:00'), zeiten)
        s.get_by_text('6 Monaten', exact=True).click()
        s.locator('.kal-fazit strong', has_text='.07., ').wait_for()
        self.assertEqual(s.locator('[data-kal-wtext]').input_value(), 'in 6 Monaten')
        # Zuerst die sechs nächstliegenden Tage, auf Wunsch und in der großen Ansicht alle
        self.assertEqual(s.locator('.kal-wtag:visible').count(), 6)
        s.get_by_text('6 Wochen', exact=True).click()
        s.locator('.kal-fazit strong', has_text='Di 23.02., ').wait_for()
        # Nur mittwochs; nachmittags gibt es dort nichts: das Nächstliegende mit klarem Hinweis
        s.get_by_text('Mi', exact=True).click()
        s.locator('.kal-fazit strong', has_text='Mi 24.02., 08:00 Uhr').wait_for()
        s.get_by_text('nachmittags', exact=True).click()
        s.locator('.kal-wneben, .kal-hinweis, [data-kal-verstanden]', has_text='nichts frei').first.wait_for()
        s.get_by_text('egal', exact=True).click()
        s.locator('.kal-fazit strong', has_text='Mi 24.02., 08:00 Uhr').wait_for()
        # Unverständliches ändert nichts und sagt es
        s.locator('[data-kal-wtext]').fill('irgendwann mal')
        s.locator('[data-kal-verstanden]', has_text='Bitte so sch').wait_for()
        s.locator('[data-kal-wtext]').fill('in 6 Wochen')
        s.locator('.kal-fazit strong', has_text='Mi 24.02., 08:00 Uhr').wait_for()
        # Groß zum gemeinsamen Ansehen: keine Angaben zu Patienten, weder zu anderen noch zu diesem
        s.get_by_role('button', name='Groß zeigen').click()
        self.assertEqual(s.locator('[data-kal-mehr]').count(), 0)
        for wort in ('Probe', 'Mustermann', '0171', 'geb.'):
            self.assertFalse(s.get_by_text(wort).first.is_visible() if s.get_by_text(wort).count() else False, wort)
        self.assertEqual(self.fehler, [])

    def test_b_patientenkopf_und_knopf(self):
        """Der Knopf zum Vergeben ist ohne Rollen zu sehen, mit und ohne Patient; die Woche zeigt den Kopf nur, wenn jemand gewählt ist."""
        s = self.seite()
        for breite, hoehe in ((1440, 900), (1280, 800), (1024, 768), (768, 1024), (390, 844)):
            s.set_viewport_size({'width': breite, 'height': hoehe})
            s.goto(self.url + '/')
            s.evaluate('sessionStorage.clear()')
            unten = hoehe - (s.locator('nav.mnav').bounding_box()['height'] if breite < 761 else 0)
            for gewaehlt in (False, True):
                wo = f'{breite} × {hoehe} {"mit" if gewaehlt else "ohne"} Patient'
                s.goto(self.url + '/woche')
                self.assertEqual(s.locator('.pk-platz .patient-karte:visible').count(), int(gewaehlt), wo)
                s.goto(self.url + '/vergeben')
                if not gewaehlt:
                    s.locator('.pk-platz input[type=search]').wait_for()
                else:
                    s.locator('.pk-platz .pk-raster .pk-k:not(.leer)').first.wait_for()
                    s.locator('.kal-sms small', has_text='Der Anlass steht nie').wait_for()
                    if breite > 1100:       # die Hinweise zum Patienten stehen über dem Knopf, mindestens ihre erste Zeile ist zu sehen
                        self.assertLess(s.locator('.kal-rechts .kal-schon').bounding_box()['y'] + 30, s.locator('.kal-fuss').bounding_box()['y'], wo)
                        haken = s.locator('.kal-sms label.check').bounding_box()     # bei 1280 × 800 erst mit höchstens zwei Terminen im Hinweis
                        self.assertTrue(breite == 1280 or haken['y'] + haken['height'] <= s.locator('.kal-fuss').bounding_box()['y'], wo)
                s.wait_for_timeout(300)
                self.assertEqual(s.evaluate('scrollY'), 0, wo)
                kopf, zeiten, knopf = (s.locator(x).bounding_box() for x in ('.pk-platz .patient-karte', '.kal-formular', 'button.kal-los'))
                self.assertLess(kopf['y'] + kopf['height'], zeiten['y'], wo)
                self.assertLessEqual(knopf['y'] + knopf['height'], unten, wo)
                self.assertTrue(s.evaluate('''([x, y]) => !!document.elementFromPoint(x, y).closest("button.kal-los")''',
                                           [knopf['x'] + knopf['width'] / 2, knopf['y'] + knopf['height'] / 2]), f'{wo}: Knopf verdeckt')
                self.assertEqual(s.locator('button.kal-los small').is_visible(), breite < 1101, wo)      # schwebt er, nennt er die Zeit
                if not gewaehlt:
                    self.waehlen(s, '.pk-platz')
            # Die Rückfrage steht dort, wo der Knopf war
            if s.locator('button.kal-los[data-frage]').count():
                s.locator('button.kal-los').click()
                frage = s.locator('.kal-fuss .loeschen-frage').bounding_box()
                self.assertLessEqual(frage['y'] + frage['height'], unten, wo)
        self.assertEqual(self.fehler, [])

    def test_c_tastatur_und_spaete_antwort(self):
        """Nach der Wahl geht es mit der Tabulatortaste bei den freien Zeiten weiter, nicht durch alle Kacheln des Kopfs. Kommt die Auskunft zum vorigen
        Patienten erst nach dem Wechsel, bleibt sie ohne Wirkung. Eine angefangene SMS im Kopf hindert die Tagesseite am Neuladen."""
        s = self.seite(1280, 800)
        s.goto(self.url + '/vergeben')
        s.keyboard.press('Control+f')
        s.keyboard.type('Musterm')
        s.locator('.ph-treffer li[data-i]').first.wait_for()
        anzahl = [0]

        def spaet(weg):
            anzahl[0] += 1
            s.wait_for_timeout(1200 if anzahl[0] == 1 else 50)
            weg.continue_()
        s.route('**/kalender/patient', spaet)
        s.keyboard.press('Enter')
        s.locator('.pk-platz .patient-karte strong', has_text='Mustermann, Max').wait_for()
        s.keyboard.press('Tab')
        self.assertTrue(s.evaluate("!!document.activeElement.closest('.kal-formular')"))
        self.assertEqual(s.evaluate('scrollY'), 0)
        s.locator('.pk-platz .pk-weg').click()
        s.get_by_role('button', name='Von Hand').click()
        for feld, wert in (('Nachname', 'Beispiel'), ('Vorname', 'Nora'), ('Geburtsdatum', '07.08.1991')):
            s.get_by_label(feld).first.fill(wert)
        s.keyboard.press('Enter')
        s.locator('.pk-platz .patient-karte strong', has_text='Beispiel, Nora').wait_for()
        s.wait_for_timeout(1800)
        s.unroute_all(behavior='ignoreErrors')
        self.assertEqual(anzahl[0], 2)
        self.assertEqual((s.locator('[data-kal-handy]:visible').input_value(), s.locator('.kal-schon').count(), s.locator('[data-kal-smsan]').is_checked()), ('', 0, False))
        self.assertEqual(s.locator('[data-kal-feld]').evaluate_all('f => f.map(x => x.value)'), ['Beispiel', 'Nora', '1991-08-07', ''])
        # Schnellleiste: genauso
        s.goto(self.url + '/')
        s.locator('.pk-platz .pk-weg').click()
        self.waehlen(s, '.pk-platz')
        s.keyboard.press('Tab')
        self.assertTrue(s.evaluate("!!document.activeElement.closest('.kal-schnell')"))
        s.locator('.pk-platz [data-pk-kachel="sms"]').click()
        s.locator('.pk-platz .pk-feld textarea').wait_for()
        self.assertTrue(s.evaluate("!!document.querySelector('main .patient-karte .pk-feld:not([hidden])')"))     # daran erkennt es kalender.js
        self.assertEqual(self.fehler, [])

    def test_9_nach_einem_fehler_nichts_vom_vorigen_patienten(self):
        s, t = self.seite(), self.seite()
        s.goto(self.url + '/vergeben')
        self.waehlen(s, '.pk-platz')
        s.locator('.kal-sms small', has_text='Der Anlass steht nie').wait_for()
        nummer = s.locator('[data-kal-handy]:visible')
        nummer.fill('0151 99999999')
        s.locator('.kal-anders').wait_for()
        s.locator('[data-kal-smsan]').uncheck()
        # In der Schnellleiste: Anlass angetippt, SMS abgewählt
        t.goto(self.url + '/')
        self.waehlen(t, '.pk-platz')
        leiste = t.locator('.kal-dazu label:visible', has_text='SMS mit')
        leiste.locator('input').uncheck()
        # Sperrt jemand alle Tage, scheitern beide
        subprocess.run(['php', '-r', '$d = new PDO("sqlite:" . $argv[1]); for ($i = 0; $i < 95; $i++) '
                        '$d->exec("INSERT INTO tage(tag, gesperrt) VALUES(date(\'2027-01-12\', \'+$i days\'), 1) '
                        'ON CONFLICT(tag) DO UPDATE SET gesperrt = 1");', self.tmp + '/kalender/kalender.db'], check=True)
        t.locator('.kal-schnell .kal-knoepfe button.primary').first.click()
        t.locator('.loeschen-frage').get_by_role('button', name='Ja').click()
        t.locator('p.error', has_text='gesperrt').wait_for()
        s.locator('button.kal-los').click()
        s.locator('.loeschen-frage').get_by_role('button', name='Ja').click()
        s.locator('p.error', has_text='gesperrt').wait_for()
        subprocess.run(['php', '-r', '(new PDO("sqlite:" . $argv[1]))->exec("DELETE FROM tage");', self.tmp + '/kalender/kalender.db'], check=True)
        # Derselbe Patient: seine Nummer steht noch da, die abgewählte SMS bleibt abgewählt
        s.locator('.kal-anders').wait_for()
        self.assertEqual(nummer.input_value(), '0151 99999999')
        self.assertFalse(s.locator('[data-kal-smsan]').is_checked())
        # Jemand anderes: Die Nummer des vorigen Patienten ist weg, nichts ist vorgewählt
        s.locator('.pk-platz .pk-weg').click()
        self.waehlen(s, '.pk-platz', 'Probe', 'Probe, Pia')
        s.wait_for_timeout(500)
        self.assertEqual((nummer.input_value(), s.locator('.kal-stimmt').count(), s.locator('[data-kal-smsan]').is_checked()), ('', 0, False))
        # Schnellleiste: SMS bleibt abgewählt, der Anlass geht nicht auf den Nächsten über
        leiste.wait_for()
        self.assertFalse(leiste.locator('input').is_checked())
        t.goto(self.url + '/')
        leiste.locator('input:checked').wait_for()                            # nur nach dem Fehler, nicht für immer
        t.locator('.kal-dazu .vg-chip', has_text='Fieber').click()
        t.set_viewport_size({'width': 390, 'height': 850})
        self.assertLess(leiste.bounding_box()['height'], 50)                  # ein Satz, nicht vier Spalten
        t.locator('.pk-platz .pk-weg').click()
        self.waehlen(t, '.pk-platz', 'Probe', 'Probe, Pia')
        self.assertEqual(t.locator('.kal-dazu [name="anliegen[]"]:checked').count(), 0)
        self.assertEqual(self.fehler, [])


if __name__ == '__main__':
    unittest.main()
