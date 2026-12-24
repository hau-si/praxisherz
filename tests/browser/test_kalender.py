"""Kalender im echten Browser (Chromium über Playwright) gegen die Vorschau mit erfundenen Daten: leerer Kalender, Zeiten eintragen, Termin mit einem Klick
vergeben, „Ist da“, verlegen, „Rückgängig“; zweiter Termin, belegte Zeit, Einschieben, zweite Terminart; Breite am Handy. Ohne Playwright übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_kalender.py"""
import datetime
import glob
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
        s.locator('.kal-suche .patient-karte').wait_for()
        s.locator('.kal-suche .patient-karte').scroll_into_view_if_needed()
        self.assertGreater(s.locator('.kal-suche .patient-karte').bounding_box()['width'], 300)
        self.assertLess(s.locator('.kal-schnell').bounding_box()['height'], 620)

    def zeile(self, s, uhr):
        return s.locator('.kal-tag .kal-z', has=s.locator('.kal-uhr', has_text=re.compile(f'^{uhr}$')))

    def waehlen(self, s, wo):
        s.locator(f'{wo} input[type=search]').fill('Musterm')
        s.locator('.ph-treffer li[data-i]').first.click()
        s.locator(f'{wo} .patient-karte strong', has_text='Mustermann, Max').wait_for()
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
        self.assertEqual(s.get_by_label('Dienstag', exact=True).input_value(), '10:00–11:00')
        # Am Telefon: Name tippen, Treffer, ein Klick
        s.goto(self.url + '/')
        knopf = s.get_by_role('button', name='10:00 eintragen')
        knopf.click()
        s.get_by_text('Bitte zuerst den Patienten wählen.').wait_for()   # ohne Patient geschieht nichts
        feld = s.locator('.kal-suche input[type=search]')
        self.assertTrue(feld.evaluate('e => e === document.activeElement'))
        self.waehlen(s, '.kal-suche')
        knopf.click()
        z = self.zeile(s, '10:00')
        z.get_by_text('Mustermann, Max').wait_for()
        self.assertNotIn('Muster', s.url)
        # Die Meldung zerdrückt die Schnellleiste nicht und steht nicht doppelt da
        self.assertEqual(s.get_by_text('Termin vergeben').count(), 1)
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
        s.locator('.kal-zeit:visible', has_text='10:10').click()
        self.assertEqual(s.locator('.kal-fazit strong').inner_text(), 'Di 12.01., 10:10 Uhr')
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
        self.waehlen(s, '.kal-rechts')
        s.locator('.kal-schon', has_text='Hat schon einen Termin: Di 12.01., 10:00 Uhr').wait_for()
        s.get_by_text('Fieber', exact=True).click()
        s.get_by_text('AU', exact=True).click()
        s.get_by_text('1 Tag vorher').click()
        # Anderer Tag: freie Zeiten nachladen
        s.locator('[data-kal-andere] > summary').click()
        s.get_by_label('Tag', exact=True).fill('2027-01-13')
        s.locator('[data-kal-tageszeiten] .kal-zeit', has_text='08:30').click()
        self.assertEqual(s.locator('.kal-fazit strong').inner_text(), 'Mi 13.01., 08:30 Uhr')
        self.assertIn('Mi 13.01., 08:30 Uhr', s.locator('.kal-sms').inner_text())
        s.get_by_role('button', name='Termin vergeben').click()
        s.locator('.loeschen-frage', has_text='Zweiter Termin?').get_by_role('button', name='Ja').click()
        z = self.zeile(s, '08:30')
        z.get_by_text('AU ab 12.01. für 3 Tage').wait_for()
        self.assertIn('Fieber', z.inner_text())
        # Noch einer aus der Schnellleiste: Seine anderen Termine stehen schon gelb da, nach dem Vergeben keine zweite Meldung
        s.goto(self.url + '/')
        s.locator('.kal-schon').wait_for()
        s.locator('.kal-schnell .kal-knoepfe button.primary').first.click()
        s.locator('.loeschen-frage').get_by_role('button', name='Ja').click()
        s.locator('form.rueck').wait_for()
        self.assertEqual(s.locator('main p.notice').count(), 0)
        # Eine Meldung (hier: die Seite wusste noch nichts von den Terminen) steht unter der Patientenkarte, nicht als Spalte daneben
        s.goto(self.url + '/')
        s.locator('.kal-schon').wait_for()
        s.evaluate("document.querySelectorAll('[name=schon]').forEach(e => e.remove())")
        s.locator('.kal-schnell .kal-knoepfe button.primary').first.click()
        s.locator('.loeschen-frage').get_by_role('button', name='Ja').click()
        s.locator('.kal-schnell p.notice', has_text='Dieser Patient hat schon 3 andere Termine:').wait_for()
        self.geordnet(s)
        # Einschieben auf eine vergebene Uhrzeit: erst nur mit der ausdrücklichen Wahl
        s.goto(self.url + '/vergeben')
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
        s.get_by_label('Dauer in Minuten').fill('30')
        s.get_by_role('button', name='Anlegen').click()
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
        self.assertEqual(s.locator('.kal-fazit strong').inner_text(), 'Do 14.01., 14:30 Uhr')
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
        s.locator('.kal-rechts').get_by_role('button', name=re.compile('Übernehmen')).first.click()
        s.locator('.kal-rechts .patient-karte strong', has_text='Beispiel, Jonas').wait_for()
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
        s.get_by_role('button', name='Termin vergeben').click()
        s.locator('form.rueck', has_text='Die SMS wird gleich verschickt.').wait_for()
        s.locator('form.rueck button').click()
        s.get_by_text('Zurückgenommen.').wait_for()
        self.assertEqual(self.fehler, [])


if __name__ == '__main__':
    unittest.main()
