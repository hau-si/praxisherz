"""Kalender, Vergeben: Telefontermin („Die Praxis ruft an“), mehrere Termine in einem Zug, zweiter Termin danach, Absagen „ab hier“, Handy.
Vorschau mit VORSCHAU_KALENDER_BUCHUNG=1. BILDER=<Ordner> legt Bilder ab. Nur erfundene Daten; Dienstag, 12.01.2027, 09:40 Uhr."""
import os
import re
import subprocess
import unittest

from tests.browser import test_kalender_online as online


@unittest.skipUnless(online.sync_playwright and online.shutil.which('php'), 'Playwright oder php fehlt')
class KalenderBuchung(unittest.TestCase):
    seite = online.KalenderOnline.seite
    bild = online.KalenderOnline.bild

    def setUp(self):
        for name in ('VORSCHAU_KALENDER_ZEITEN', 'VORSCHAU_KALENDER_ALLTAG', 'VORSCHAU_KALENDER_PERSONEN'):
            os.environ.pop(name, None)
        os.environ['VORSCHAU_KALENDER_BUCHUNG'] = '1'
        self.addCleanup(os.environ.pop, 'VORSCHAU_KALENDER_BUCHUNG', None)
        online.KalenderOnline.setUp(self)
        s = self.seite(1440, '/einstellungen')
        self.art = {}
        for name in ('Blutabnahme', 'Laborbesprechung'):
            self.art[name] = re.search(r'art=([a-z0-9]+)', s.get_by_role('link', name=name).first.get_attribute('href')).group(1)
        s.close()

    def anlegen(self, env):
        if 'davor' not in self._testMethodName:
            return
        r = subprocess.run(['php', '-d', 'date.timezone=Europe/Berlin', 'scripts/modul-vorschau/init-kalender-einladung.php'],
                           cwd=online.ROOT, env=env, capture_output=True, text=True, check=False)
        self.assertEqual((r.returncode, r.stderr), (0, ''), r.stdout[-800:])
        self.eingeladen = r.stdout.strip()

    def patient(self, s, nach='Neumann', vor='Nora'):
        """Patient von Hand, wie ihn eine Mitarbeiterin eintippt"""
        s.get_by_role('button', name='Von Hand').first.click()
        s.get_by_label('Nachname').fill(nach)
        s.get_by_label('Vorname').fill(vor)
        s.get_by_label('Geburtsdatum').fill('02.03.1961')
        s.get_by_role('button', name='Übernehmen').click()

    def test_wiederholen(self):
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite, f'/vergeben?art={self.art["Blutabnahme"]}')
            los = s.locator('button.kal-los')
            danach = s.locator('.kal-danach')
            expect(danach).to_contain_text('Danach: Laborbesprechung, frühestens 3 Werktage später')
            self.bild(s, f'vergeben-{breite}')
            self.patient(s)
            s.get_by_text('Mehrere Termine', exact=True).click()
            self.bild(s, f'mehrere-wahl-{breite}')
            # Eingabetaste in der Zahl schlägt vor, statt abzusenden
            s.get_by_label('Zahl der Termine').fill('6')
            s.get_by_label('Zahl der Termine').press('Enter')
            reihe = s.locator('.kal-reihenliste > li')
            expect(reihe).to_have_count(6)
            expect(los).to_contain_text('6 Termine vergeben')
            expect(s.locator('.kal-fazit')).to_contain_text('und 5 weitere Termine')
            expect(danach).to_be_hidden()
            expect(reihe.nth(0).get_by_role('button')).to_have_count(0)
            expect(s.locator('[data-kal-text]')).to_contain_text('Ihre 6 Termine stehen fest.')
            expect(s.locator('[data-kal-satz]')).to_have_text('Zum Absagen ruft der Patient an.')
            # „andere Zeit“ an Ort und Stelle, „weglassen“ zählt neu
            reihe.nth(2).get_by_role('button', name='Andere Zeit').click()
            expect(reihe.nth(2).locator('.kal-umtag').first).to_be_visible()
            self.bild(s, f'mehrere-andere-{breite}')
            tag = reihe.nth(2).locator('.kal-umtag').first
            expect(tag.locator('.vg-chip:visible')).to_have_count(6)
            tag.get_by_role('button', name='freien Zeiten zeigen').click()
            expect(tag.get_by_role('button', name='freien Zeiten zeigen')).to_have_count(0)
            neu = tag.locator('strong').inner_text() + ' ' + tag.locator('.vg-chip').last.inner_text()
            tag.locator('.vg-chip').last.click()
            expect(reihe.nth(2).locator('strong').first).to_have_text(neu)
            reihe.nth(5).get_by_role('button', name='weglassen').click()
            expect(reihe).to_have_count(5)
            expect(los).to_contain_text('5 Termine vergeben')
            self.bild(s, f'mehrere-liste-{breite}')
            # Andere erste Zeit: Die Reihe entsteht neu, und das steht da
            erste = s.locator('.kal-zeiten:visible label.kal-zeit')
            expect(s.get_by_text('Ihre Änderungen in der Liste gelten nicht mehr.')).to_have_count(0)
            erste.nth(1).click()
            expect(reihe).to_have_count(6)
            expect(s.get_by_text('Ihre Änderungen in der Liste gelten nicht mehr.')).to_be_visible()
            erste.nth(0).click()
            expect(s.get_by_text('Ihre Änderungen in der Liste gelten nicht mehr.')).to_have_count(0)
            # Verwerfen: wieder ein Termin
            s.get_by_role('button', name='Verwerfen').click()
            expect(los).to_contain_text('Termin vergeben')
            expect(danach).to_be_visible()
            expect(s.locator('[data-kal-text]')).to_contain_text('Ihr Termin ist am')
            self.assertEqual(s.locator('[data-kal-mehrfeld]').count(), 0)
            # noch einmal und vergeben
            s.get_by_label('Zahl der Termine').fill('3')
            s.locator('[data-kal-vorschlagen="reihe"]').click()
            expect(reihe).to_have_count(3)
            los.click()
            expect(s.locator('body')).to_contain_text('Termine vergeben')
            zeile = s.locator('.kal-z').filter(has_text='Neumann')
            expect(zeile.first).to_contain_text('1 von 3')
            self.assertEqual(self.fehler, [])
            # zurücknehmen für die nächste Breite
            s.get_by_role('button', name='Rückgängig').first.click()
            expect(s.locator('body')).to_contain_text('Die 3 Zeiten sind wieder frei.')
            s.close()

    def test_zweiter_termin(self):
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite, f'/vergeben?art={self.art["Blutabnahme"]}')
            self.patient(s, 'Zweig', 'Zoe')
            s.locator('[data-kal-vorschlagen="fest"]').click()
            reihe = s.locator('.kal-reihenliste > li')
            expect(reihe).to_have_count(2)
            expect(reihe.nth(1)).to_contain_text('Laborbesprechung')
            expect(reihe.nth(1).locator('strong').first).to_contain_text(' ab ')
            nr = s.get_by_label('Nummer für den Anruf')
            expect(nr).to_be_visible()
            s.locator('button.kal-los').click()                 # ohne Nummer geht es nicht hinaus
            expect(s.locator('.kal-reihenliste')).to_be_visible()
            nr.fill('030 1234567')
            self.bild(s, f'zweiter-{breite}')
            s.locator('button.kal-los').click()
            expect(s.locator('body')).to_contain_text('Termine vergeben')
            expect(s.locator('.kal-z').filter(has_text='Zweig').first).to_contain_text('1 von 2')
            self.assertEqual(self.fehler, [])
            s.get_by_role('button', name='Rückgängig').first.click()
            expect(s.locator('body')).to_contain_text('wieder frei')
            s.close()

    def test_zeit_ist_weg(self):
        """Eine Kollegin nimmt inzwischen eine der Zeiten: nichts wird vergeben, die Liste steht mit einem neuen Vorschlag wieder da."""
        expect = online.expect
        s = self.seite(1440, f'/vergeben?art={self.art["Blutabnahme"]}')
        self.patient(s)
        s.get_by_text('Mehrere Termine', exact=True).click()
        s.get_by_label('Zahl der Termine').fill('3')
        s.locator('[data-kal-vorschlagen="reihe"]').click()
        expect(s.locator('.kal-reihenliste > li')).to_have_count(3)
        werte = s.eval_on_selector_all('input[name="mehr[]"]', 'x => x.map(i => i.value)')
        code = """
            require 'modules/kalender/src/bootstrap.php'; require_once 'core/php/modul/Praxisherz.php';
            use PraxisherzKalender\\{Speicher, Termine}; Speicher::$data = getenv('D') . '/kalender';
            $k = new PraxisherzModul('kalender', [], getenv('D') . '/verbindungen', getenv('D') . '/schluessel');
            $patient = ['nachname' => 'Schnell', 'vorname' => 'Sven', 'geburtsdatum' => '1980-01-01'];
            Termine::vergeben($k, ['terminart' => getenv('A'), 'beginn' => (int)getenv('B'), 'patient' => $patient], 'Carla Muster');"""
        r = online.subprocess.run(['php', '-r', code], cwd=online.ROOT, capture_output=True, text=True,
                                  env=dict(os.environ, D=self.tmp, A=self.art['Blutabnahme'], B=werte[1], PRAXISHERZ_KALENDER_JETZT=online.JETZT))
        self.assertEqual((r.returncode, r.stdout), (0, ''), r.stderr)
        s.locator('button.kal-los').click()
        expect(s.locator('p.error').first).to_contain_text('ist gerade vergeben worden. Es wurde noch nichts eingetragen.')
        reihe = s.locator('.kal-reihenliste > li')
        expect(reihe).to_have_count(3)
        expect(reihe.nth(1)).to_contain_text('ist vergeben')
        self.assertNotIn('Neumann', s.url)
        self.bild(s, 'mehrere-weg-1440')
        self.assertEqual(self.fehler, [])

    def test_absagen_ab_hier(self):
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite, '/')
            self.bild(s, f'tag-anrufe-{breite}')
            s.goto(self.url + '/?tag=2027-01-12')
            z = s.locator('.kal-z').filter(has_text='Probe').first
            expect(z).to_contain_text('1 von 4')
            z.locator('summary').first.click()
            s.get_by_text('Alle 4 Termine zeigen').click()
            expect(s.locator('.kal-alle li:visible')).to_have_count(4)
            self.bild(s, f'tag-alle-{breite}')
            # Auch wenn die Rückfrage schon dasteht, nennt sie, was wirklich entfällt
            z.get_by_role('button', name='Termin absagen').click()
            frage = z.locator('.loeschen-frage')
            expect(frage).to_have_text('Termin absagen?')
            s.get_by_text('ab hier alle 4').click()
            expect(frage).to_have_text('Alle 4 absagen?')
            self.bild(s, f'absagen-{breite}')
            s.get_by_text('nur dieser').click()
            expect(frage).to_have_text('Termin absagen?')
            if breite == 390:
                s.get_by_text('ab hier alle 4').click()
                frage.get_by_role('button', name='Ja').click()
                expect(s.locator('body')).to_contain_text('4 Termine ab Di 12.01. entfallen')
                expect(s.locator('.kal-z').filter(has_text='Probe').filter(has_text='1 von 4')).to_have_count(0)
            self.assertEqual(self.fehler, [])
            s.close()

    def test_wer_sagt_ab(self):
        """„Patient“ ist vorgewählt: kein Klick mehr. „Praxis“ kostet einen und zeigt, was dann von selbst geschieht. Auch mit der Tastatur."""
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite, '/?tag=2027-01-12')
            z = s.locator('.kal-tag .kal-z.gebucht').filter(has=s.locator('.kal-absagen input[name=sms]')).last
            z.locator('details.plus-menue summary').click()
            f = z.locator('.kal-absagen')
            expect(f.get_by_role('radio', name='Patient', exact=True)).to_be_checked()
            satz = f.get_by_text('Geht beides nicht, steht er in der Telefonliste.')
            expect(f.get_by_text('Bestätigung per SMS')).to_be_visible()
            expect(satz).to_be_hidden()
            f.scroll_into_view_if_needed()
            self.bild(s, f'wer-patient-{breite}', False)
            f.get_by_role('radio', name='Patient', exact=True).focus()
            s.keyboard.press('ArrowRight')
            expect(f.get_by_role('radio', name='Praxis', exact=True)).to_be_checked()
            expect(satz).to_be_visible()
            expect(f.get_by_role('radio', name='Automatisch')).to_be_checked()
            expect(f.get_by_text('Bestätigung per SMS')).to_be_hidden()
            self.bild(s, f'wer-praxis-{breite}', False)
            if breite == 390:
                f.get_by_role('button', name='Termin absagen').click()
                f.locator('.loeschen-frage').get_by_role('button', name='Ja').click()
                expect(s.locator('form.rueck')).to_contain_text('Termin abgesagt.')
                self.bild(s, f'wer-danach-{breite}', False)
            self.assertEqual(self.fehler, [])
            s.close()

    def test_telefontermin_und_einstellung(self):
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite, f'/vergeben?art={self.art["Laborbesprechung"]}')
            expect(s.get_by_label('Nummer für den Anruf')).to_be_visible()
            self.bild(s, f'telefontermin-{breite}')
            s.goto(self.url + f'/einstellungen?art={self.art["Laborbesprechung"]}')
            self.bild(s, f'einstellungen-anruf-{breite}')
            s.goto(self.url + f'/einstellungen?art={self.art["Blutabnahme"]}&mehr=zweiter')
            probe = s.locator('[data-kal-probetext="folge"]')
            expect(probe).to_contain_text('Beispiel: Blutabnahme am Mo 18.01., Laborbesprechung frühestens am Do 21.01.')
            s.locator('[name=mindestens]').fill('4')
            expect(probe).to_contain_text('Fr 22.01.')
            self.bild(s, f'einstellungen-zweiter-{breite}')
            s.locator('select[name=folge]').select_option('')
            expect(s.locator('.kal-nur-folge')).to_be_hidden()
            self.assertEqual(self.fehler, [])
            s.close()


    def test_davor(self):
        """Eingeladene Patientin: Der Kalender schlägt die Blutabnahme davor vor; vergeben, am Termin sichtbar, beim Absagen beide"""
        expect = online.expect
        for breite in (1440, 390):
            if breite == 390:
                self.anlegen(dict(os.environ, VORSCHAU_DATEN=self.tmp, PRAXISHERZ_KALENDER_JETZT=online.JETZT))      # die neue Einladung
            s = self.seite(breite, self.eingeladen)
            zeile = s.locator('.kal-einladung')
            expect(zeile).to_contain_text('Davor: Blutabnahme, 5 bis 9 Tage vorher')
            self.bild(s, f'davor-vorschlag-{breite}')
            zeile.get_by_role('button', name='Vorschlagen').click()
            reihe = s.locator('.kal-reihenliste > li')
            expect(reihe).to_have_count(2)
            expect(reihe.nth(0)).to_contain_text('Blutabnahme')
            expect(reihe.nth(1)).to_contain_text('Kontrolle')
            expect(reihe.nth(1).get_by_role('button')).to_have_count(0)
            expect(zeile).to_be_hidden()
            expect(s.locator('button.kal-los')).to_contain_text('2 Termine vergeben')
            # Der Knopf nennt beide Tage, nicht „ab“ dem gewählten: Der ist hier der zweite
            davor = s.locator('button.kal-los small').evaluate("e => getComputedStyle(e, '::before').content")
            self.assertRegex(davor, r'^"(Mo|Di|Mi|Do|Fr) \d\d\.\d\d\. und "$')
            self.assertIn(davor[1:11], reihe.nth(0).inner_text())
            # „andere Zeit“ bleibt im Abstand, „weglassen“ macht wieder einen einzelnen Termin daraus
            # Schiebt sich gerade die Patientenleiste ein, zählt ein Klick 0,4 s lang mit Absicht nicht (core.js, „sperre“)
            andere = reihe.nth(0).get_by_role('button', name='Andere Zeit')
            for _ in range(5):
                andere.click()
                if andere.get_attribute('aria-expanded') == 'true':
                    break
                s.wait_for_timeout(500)
            expect(reihe.nth(0).locator('.kal-umtag').first).to_be_visible()
            reihe.nth(0).locator('.kal-umtag .vg-chip:visible').last.click()
            expect(reihe.nth(0).locator('.kal-umtag')).to_have_count(0)
            expect(reihe.nth(0).locator('small')).to_have_count(0)
            self.bild(s, f'davor-liste-{breite}')
            reihe.nth(0).get_by_role('button', name='weglassen').click()
            expect(reihe).to_have_count(0)
            expect(zeile).to_be_visible()
            expect(s.locator('button.kal-los')).to_contain_text('Termin vergeben')
            # Von Hand geht es auch ohne Einladung
            s.get_by_text('Mehrere Termine', exact=True).click()
            s.get_by_label('Terminart davor').select_option(label='Blutabnahme')
            s.locator('.kal-weg', has_text='Termin davor').get_by_role('button', name='Vorschlagen').click()
            expect(reihe).to_have_count(2)
            s.locator('button.kal-los').click()
            termin = s.locator('li.kal-z.wahl')
            expect(termin).to_contain_text('Neumann')
            expect(termin).to_contain_text('2 von 2')
            expect(termin.locator('.kal-bogen-offen')).to_have_count(0)
            termin.get_by_label('Mehr').click()
            expect(termin.locator('.kal-mit-davor')).to_contain_text('Damit entfällt auch: Blutabnahme am')
            expect(termin.locator('.kal-abhier input[value="1"]')).to_be_checked()
            self.bild(s, f'davor-absagen-{breite}')
            termin.get_by_role('button', name='Termin absagen', exact=True).click()
            expect(termin).to_contain_text('Beide absagen?')
            termin.locator('.loeschen-frage button').first.click()
            expect(s.locator('p.notice').first).to_contain_text('2 Termine ab')
            # Ohne den Vorschlag vergeben: „Blutabnahme fehlt“ am Termin, das Symbol steht neben dem Text und nicht darüber
            s.goto(re.sub(r'(//[^/]+).*', r'\1', s.url) + '/kalender' + self.eingeladen)
            s.locator('button.kal-los').click()
            fehlt = s.locator('.kal-bogen-offen', has_text='Blutabnahme fehlt')
            expect(fehlt).to_be_visible()
            ico, text = fehlt.locator('svg').first.bounding_box(), fehlt.locator('.kal-mit-ico > span').bounding_box()
            self.assertGreaterEqual(text['x'], ico['x'] + ico['width'])
            self.assertLess(abs(text['y'] - ico['y']), 12)
            self.bild(s, f'davor-fehlt-{breite}')
            termin.get_by_label('Mehr').click()
            termin.get_by_role('button', name='Termin absagen', exact=True).click()
            termin.locator('.loeschen-frage button').first.click()
            expect(fehlt).to_have_count(0)
            self.assertEqual(self.fehler, [])
            s.close()


if __name__ == '__main__':
    unittest.main()
