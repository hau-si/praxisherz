"""Kalender: „Arzt fällt aus“ und Telefonliste. Zwei Klicks für heute, zu zweit an der Liste, neue Zeit antippen, Rückgängig, Handy, Tastatur, ohne Skript.
Vorschau (scripts/modul-vorschau, init-kalender-ausfall.php). BILDER=<Ordner> legt Bilder ab. Nur erfundene Daten; Dienstag, 12.01.2027, 09:40 Uhr."""
import os
import re
import subprocess
import unittest

from tests.browser import test_kalender_online as online


@unittest.skipUnless(online.sync_playwright and online.shutil.which('php'), 'Playwright oder php fehlt')
class Ausfall(unittest.TestCase):
    seite = online.KalenderOnline.seite

    def setUp(self):
        online.KalenderOnline.setUp(self)

    def daten(self, eingetragen):
        env = dict(os.environ, VORSCHAU_DATEN=self.tmp, PRAXISHERZ_KALENDER_JETZT=online.JETZT, VORSCHAU_KALENDER_AUSFALL='eingetragen' if eingetragen else '')
        subprocess.run(['php', '-d', 'date.timezone=Europe/Berlin', 'scripts/modul-vorschau/init-kalender-ausfall.php'],
                       cwd=online.ROOT, env=env, check=True, stdout=subprocess.DEVNULL)

    def bild(self, s, name, ganz=True):
        self.assertTrue(s.evaluate('document.documentElement.scrollWidth <= innerWidth'), f'{name}: nichts läuft über')
        if os.environ.get('BILDER'):
            s.wait_for_timeout(250)
            s.screenshot(path=f"{os.environ['BILDER']}/{name}.png", full_page=ganz)

    def als_mfa(self, s):
        """Alles auf dieser Seite als Carla Muster (nur Recht „kalender“)."""
        def als(r):
            u = r.request.url
            r.continue_(url=u if '/assets/' in u else u + ('&' if '?' in u else '?') + 'als=carla')
        s.route('**/kalender/**', als)

    def test_heute_mit_zwei_klicks(self):
        expect = online.expect
        self.daten(False)
        for breite in (1440, 390):
            s = self.seite(breite)
            s.get_by_role('link', name='Arzt fällt aus', exact=True).scroll_into_view_if_needed()
            self.bild(s, f'1-tag-knopf-{breite}', False)
            s.get_by_role('link', name='Arzt fällt aus', exact=True).click()
            expect(s.get_by_role('heading', name='Arzt fällt aus')).to_be_visible()
            knopf = s.locator('[data-kal-zahl]')
            zahl = int(re.match(r'(\d+) Termine absagen', knopf.inner_text())[1])
            expect(s.locator('.kal-af-zahl')).to_contain_text('bitte anrufen')
            self.bild(s, f'2-ausfall-heute-{breite}')
            # Einen behalten: Der Knopf zählt mit; ein anderer Wortlaut zeigt gleich den neuen Text, ohne den Haken zu vergessen
            s.locator('.kal-af-termine > summary').click()
            s.locator('input[name="ids[]"]').first.uncheck()
            expect(knopf).to_have_text(f'{zahl - 1} Termine absagen')
            s.locator('.kal-af-wahl > summary').click()
            s.locator('input[name=weiter][value=vertretung]').check()
            text = s.locator('blockquote[data-weiter=vertretung]:visible')
            expect(text).to_contain_text('In dringenden Fällen hilft die Praxis Dr. Muster, Tel. 030 23125200.')
            s.locator('select[name=vertretung]').select_option(label='Praxis Dr. Probe')
            expect(text).to_contain_text('In dringenden Fällen hilft die Praxis Dr. Probe, Tel. 030 23125300.')
            expect(s.locator('blockquote[data-weiter=anruf]')).to_be_hidden()
            self.bild(s, f'3-ausfall-ansehen-{breite}')
            s.locator('input[name="ids[]"]').first.check()
            s.locator('input[name=weiter][value=anruf]').check()
            knopf.click()
            expect(s.locator('.kal-af-rueck')).to_contain_text(f'{zahl} Termine abgesagt.')
            expect(s.get_by_role('heading', name='Telefonliste')).to_be_visible()
            self.assertRegex(s.locator('.kal-tl h2').inner_text(), r'^0 von \d+ erledigt$')
            self.bild(s, f'4-telefonliste-{breite}')
            # „Rückgängig“ holt alles zurück; dann noch einmal für das Handy
            s.locator('.kal-af-rueck').get_by_role('button', name='Rückgängig').click()
            expect(s.locator('.kal-af-rueck')).to_have_count(0)
            s.goto(self.url + '/')
            expect(s.locator('.kal-tag .kal-z.gebucht')).to_have_count(zahl + s.locator('.kal-tag .kal-naechster .kal-z.gebucht').count())
            self.assertEqual(self.fehler, [])
            s.close()

    def test_zu_zweit_am_telefon(self):
        expect = online.expect
        self.daten(True)
        anna, carla = self.seite(1440, '/telefonliste'), None
        fehler = self.fehler
        carla = self.browser.new_page(viewport={'width': 1440, 'height': 1000}, locale='de-DE')
        carla.set_default_timeout(10000)
        self.als_mfa(carla)
        carla.goto(self.url + '/telefonliste')
        self.assertEqual(carla.get_by_role('link', name='Früher zurück').count(), 0)
        otto = lambda s: s.locator('.kal-tl-z', has_text='Muster, Otto').filter(has=s.locator('.kal-uhr', has_text='11:20'))  # noqa: E731
        # Anrufen: Zuerst gehört die Zeile Anna, erst dann wird gewählt
        folge = []
        anna.on('request', lambda r: folge.append(r.url.split('/', 3)[3].split('?')[0]) if r.method == 'POST' or '/anrufe/' in r.url else None)
        otto(anna).get_by_role('button', name='Anrufen').click()
        expect(otto(anna).locator('[data-kal-mehr]')).to_be_visible()
        expect(otto(anna).get_by_text('„Ihr Termin heute um 11:20 Uhr entfällt leider.“')).to_be_visible()
        anna.wait_for_timeout(500)
        self.assertEqual(folge[:2], ['kalender/telefonliste/rufen', 'telefon/anrufe/marke'])
        # Noch kein Telefon gewählt: Die Meldung steht unter dem Knopf, der Name bleibt lesbar
        expect(otto(anna).locator('[data-ph-meldung]')).to_contain_text('ein Telefon wählen')
        self.assertGreater(otto(anna).locator('.kal-wer').bounding_box()['width'], 300)
        self.bild(anna, '5-anruf-1440')
        # Carla sieht es nach wenigen Sekunden, ohne neu zu laden; ihre Notiz an einem anderen Patienten bleibt stehen
        tom = carla.locator('.kal-tl-z', has_text='Beispielmann, Tom')
        tom.locator('[data-kal-auf]').click()
        tom.locator('[data-kal-notiz]').fill('Nummer in T2med gesucht')
        expect(otto(carla).locator('[data-kal-stand]')).to_contain_text('ruft gerade an (seit 09:40)')
        self.assertEqual(tom.locator('[data-kal-notiz]').input_value(), 'Nummer in T2med gesucht')
        self.bild(carla, '6-zweite-person-1440')
        otto(carla).get_by_role('button', name='Anrufen').click()
        expect(otto(carla).locator('.sicher, [data-loeschen-ja], .loesch-frage').or_(otto(carla).get_by_text('Trotzdem anrufen?')).first).to_be_visible()
        # Zeit antippen: Termin steht, Zeile fertig, die nächste ist dran; auch bei Carla
        zeit = otto(anna).locator('button[value^="neu:"]').first
        wann = zeit.inner_text().split(' ')
        zeit.click()
        expect(anna.get_by_text('Neuer Termin vergeben.')).to_be_visible()
        expect(anna.locator('.kal-tl-z', has_text='Muster, Otto').filter(has=anna.locator('.kal-uhr', has_text='11:20'))).to_have_count(0)
        self.assertNotIn('Otto', anna.url)
        expect(otto(carla).locator('[data-kal-stand]')).to_have_text('Hat einen neuen Termin')
        anna.goto(self.url + '/telefonliste?bereich=alle')
        expect(anna.locator('.kal-tl-z.fertig', has_text='Muster, Otto')).to_contain_text(f'Neuer Termin: {wann[0]} {wann[1]}, {wann[2]}')
        # Zwei Termine desselben Patienten: nur die Uhrzeit, nicht noch einmal sein Name
        self.assertIn('Auch: heute 11:00', anna.locator('.kal-tl-z', has_text='Heute 10:20').first.inner_text())
        self.assertEqual(anna.get_by_text('Unter dieser Nummer auch: Mustermann').count(), 0)
        self.bild(anna, '7-alle-absagen-1440')
        anna.locator('form.rueck button').click()
        expect(anna.get_by_text('Zurückgenommen. Der Patient steht wieder in der Telefonliste.')).to_be_visible()
        # Nicht erreicht: unter „Später“, mit der Notiz
        ida = anna.locator('.kal-tl-z', has_text='geb. 06.06.1952')
        ida.locator('[data-kal-auf]').click()
        ida.locator('[data-kal-notiz]').fill('Anrufbeantworter')
        ida.get_by_role('button', name='Nicht erreicht').click()
        anna.locator('.vg-chip', has_text='Später').click()
        expect(ida.locator('[data-kal-stand]')).to_contain_text('1 × nicht erreicht, zuletzt 09:40 · wieder ab 09:55')
        self.assertEqual(ida.locator('[data-kal-notiz]').input_value(), 'Anrufbeantworter')
        self.assertEqual(fehler, [])

    def test_ein_patient_ruft_an(self):
        """Morgens halb acht: Seine SMS wartet noch, da ruft er schon an. Name, neue Zeit, fertig; die SMS geht nicht mehr hinaus."""
        expect = online.expect
        self.daten(True)
        for breite in (1440, 390):
            s = self.seite(breite, '/telefonliste')
            # Über der Liste höchstens zwei Kästen; „Später“ steht erst da, wenn dort jemand wartet
            self.assertEqual(s.locator('main .kal-hinweis:visible, main .kal-af-wer:visible').count(), 2)
            expect(s.locator('.vg-chip', has_text='Später')).to_be_hidden()
            expect(s.get_by_text('Nummer bitte in T2med nachsehen').first).to_be_visible()
            feld = s.get_by_role('searchbox', name='Name suchen')
            feld.fill('musterfrau lena')
            feld.press('Enter')
            zeile = s.locator('.kal-tl-z')
            expect(zeile).to_have_count(1)
            if breite == 1440:
                expect(zeile.locator('[data-kal-stand]')).to_have_text('SMS wird verschickt')
                zeile.get_by_role('button', name='Neuer Termin').click()
                zeile = s.locator('.kal-tl-z', has_text='Musterfrau, Lena')
                expect(zeile.locator('[data-kal-mehr]')).to_be_visible()
                self.bild(s, '13-patient-ruft-an-1440')
                zeile.locator('button[value^="neu:"]').first.click()
                expect(s.get_by_text('Neuer Termin vergeben.')).to_be_visible()
                expect(s.locator('.kal-af-rueck')).to_contain_text('Die 5 Nachrichten gehen')
            else:
                expect(zeile.locator('[data-kal-stand]')).to_contain_text('Neuer Termin: ')
                self.bild(s, '13-patient-ruft-an-390')
            self.assertEqual(self.fehler, [])
            s.close()

    def test_handy_tastatur_und_namen_aus(self):
        expect = online.expect
        self.daten(True)
        s = self.seite(390, '/telefonliste')
        zeile = s.locator('.kal-tl-z').first
        zeile.locator('[data-kal-ruf]').focus()
        s.keyboard.press('Enter')
        expect(zeile.locator('[data-kal-mehr]')).to_be_visible()
        self.bild(s, '5-anruf-390')
        for knopf in zeile.locator('.kal-tl-mehr button:visible').all():
            self.assertGreaterEqual(knopf.bounding_box()['height'], 34, knopf.inner_text())
        # Andere Zeit ab einem Tag: dieselbe Zeile, andere Vorschläge
        zeile.locator('input[name=ab]').fill('2027-01-18')
        zeile.get_by_role('button', name='Zeiten zeigen').click()
        expect(s.locator('.kal-tl-z button[value^="neu:"]').filter(visible=True).first).to_have_text(re.compile(r'^Mo 18\.01\. '))
        # Am Tresen: Namen aus, nur die Zeile, die man gerade bearbeitet, bleibt lesbar
        s.locator('[data-kal-namen]').click()
        expect(s.locator('.kal-tl-z').last.locator('strong[data-kal-p]')).to_be_hidden()
        self.bild(s, '8-namen-aus-390', False)
        s.goto(self.url + '/')
        self.bild(s, '9-tag-danach-390', False)
        self.assertEqual(self.fehler, [])

    def test_frueher_zurueck(self):
        expect = online.expect
        self.daten(True)
        for breite in (1440, 390):
            s = self.seite(breite, '/telefonliste')
            s.get_by_role('link', name='Früher zurück').click()
            expect(s.get_by_role('heading', name='Arzt fällt aus')).to_be_visible()
            self.bild(s, f'10-frueher-{breite}')
            s.goto(self.url + '/telefonliste')
            s.get_by_role('link', name='Länger weg').click()
            self.bild(s, f'11-laenger-{breite}')
            s.goto(self.url + '/telefonliste/druck')
            expect(s.locator('table')).to_contain_text('Muster, Otto')
            if breite > 600:
                self.bild(s, '12-druck-1440')
            self.assertEqual(self.fehler, [])
            s.close()

    def test_ohne_skript(self):
        """Eintragen, anrufen und abhaken gehen auch, wenn das Skript nicht lädt."""
        expect = online.expect
        self.daten(False)
        k = self.browser.new_context(java_script_enabled=False, locale='de-DE')
        self.addCleanup(k.close)
        s = k.new_page()
        s.set_default_timeout(10000)
        s.goto(self.url + '/ausfall?von=2027-01-12')
        s.locator('[data-kal-zahl]').click()
        zeile = s.locator('.kal-tl-z').first
        name = zeile.locator('strong[data-kal-p]').inner_text()
        zeile.locator('[data-kal-ruf]').click()
        offen = s.locator('.kal-tl-z', has_text=name).filter(has=s.locator('[data-kal-mehr]:visible'))
        offen.get_by_role('button', name='Erreicht, kein neuer Termin').click()
        expect(s.locator('.kal-tl h2')).to_contain_text('1 von ')


if __name__ == '__main__':
    unittest.main()
