"""Fragebogen: ein Abschnitt je Seite (Patientenseite des Briefkastens, Wahl des Nutzers: Entwurf B): Nachfragen klappen auf, ohne dass die Seite springt, Pflicht und
Grenzen an jeder Frage, Übersicht und zurück, zwei Spalten am Tablet. Der Bogen kommt aus dem mitgelieferten Muster. Nur erfundene Daten; ohne Playwright übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_abschnittseite.py"""
import json
import os
import subprocess
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from test_ablaeufe import ROOT  # noqa: E402
import test_fragebogen_karten as karten  # noqa: E402

PHP = '''require "modules/fragebogen/src/bootstrap.php"; use PraxisherzFragebogen\\{Boegen, Muster};
echo json_encode(["titel" => "Aufnahmebogen"] + Boegen::fuerBriefkasten(Boegen::fuerPatient(Boegen::pruefen(Muster::alle()[$argv[1]]), $argv[2], (int)$argv[3])));'''

GROESSEN = (('handy', 390, 844, False), ('handy-klein', 320, 568, False), ('handy-gross', 390, 844, True), ('hoch', 820, 1180, False), ('quer', 1180, 820, False))


def setUpModule():
    if not karten.sync_playwright:
        raise karten.unittest.SkipTest('Playwright fehlt')


class Abschnittseite(karten.unittest.TestCase):
    setUpClass = classmethod(karten.Karten.setUpClass.__func__)
    tearDownClass = classmethod(karten.Karten.tearDownClass.__func__)
    beginnen, passt = karten.Karten.beginnen, karten.Karten.passt

    def oeffnen(self, muster='aufnahmelang', breite=390, hoehe=844, gross=False, sprache=None, fuer=('w', '30')):
        a = subprocess.run(['php', '-r', PHP, muster, *fuer], cwd=ROOT, check=True, capture_output=True, text=True)
        pg = karten.Karten.bogen(self, breite, hoehe, gross, bogen=json.loads(a.stdout))
        if sprache:
            pg.locator('.sprachen button', has_text=sprache).click()
        self.beginnen(pg)
        if sprache:                                                # beginnen() kennt nur die deutsche Einleitung
            pg.locator('button.haupt').click()
        pg.locator('.seite').wait_for()
        return pg

    @staticmethod
    def zeile(pg, kennung):
        return pg.locator(f'.s-zeile[data-id={kennung}]')

    def tippen(self, pg, kennung, text):
        self.zeile(pg, kennung).locator('.option', has=pg.get_by_text(text, exact=True)).click()

    @staticmethod
    def weiter(pg):
        pg.locator('.unten .haupt').click()

    def bild(self, pg, name):
        if os.environ.get('PH_BILDER'):
            pg.wait_for_timeout(300)
            pg.screenshot(path=f"{os.environ['PH_BILDER']}/{name}.png")

    def test_ganzer_bogen(self):
        for name, breite, hoehe, gross in GROESSEN:
            with self.subTest(name):
                pg = self.oeffnen(breite=breite, hoehe=hoehe, gross=gross)
                self.assertEqual((pg.locator('.seite h2').inner_text(), pg.locator('.kopf small').inner_text()), ('Anlass', 'Schritt 1 von 9'))
                self.weiter(pg)                                                    # Pflicht: Hinweis an der Frage, nicht an der freiwilligen
                self.assertTrue(self.zeile(pg, 'grund').locator('.fehler').is_visible())
                self.assertFalse(self.zeile(pg, 'hausarzt').locator('.fehler').is_visible())
                self.zeile(pg, 'grund').locator('textarea').fill('Husten')
                self.assertFalse(self.zeile(pg, 'grund').locator('.fehler').is_visible())
                self.weiter(pg)
                self.tippen(pg, 'erkr', 'Bluthochdruck')
                self.tippen(pg, 'erkr', 'Asthma oder COPD')
                self.assertFalse(self.zeile(pg, 'opw').is_visible())
                self.tippen(pg, 'op', 'Ja')
                self.zeile(pg, 'opw').locator('textarea').fill('Blinddarm 1999')
                self.tippen(pg, 'schw', 'Nein')
                self.passt(pg)
                self.bild(pg, f'erkrankungen-{name}')
                self.weiter(pg)
                self.assertEqual(pg.locator('.seite h2').inner_text(), 'Medikamente und Allergien')
                self.tippen(pg, 'med', 'Ja')
                self.zeile(pg, 'medw').locator('textarea').fill('Ramipril 5 mg')
                self.tippen(pg, 'med', 'Nein')                                     # Nachfrage verschwindet und zählt nicht
                self.assertFalse(self.zeile(pg, 'medw').is_visible())
                self.tippen(pg, 'med', 'Ja')
                self.assertEqual(self.zeile(pg, 'medw').locator('textarea').input_value(), 'Ramipril 5 mg')
                self.weiter(pg)
                self.assertTrue(self.zeile(pg, 'all').locator('.fehler').is_visible())
                self.bild(pg, f'medikamente-{name}')
                self.tippen(pg, 'all', 'Nein')
                pg.locator('.unten .zweit').click()                                # zurück: alles steht noch da
                self.assertEqual(self.zeile(pg, 'opw').locator('textarea').input_value(), 'Blinddarm 1999')
                self.assertEqual(self.zeile(pg, 'erkr').locator('[aria-pressed=true]').count(), 2)
                self.weiter(pg)
                self.assertEqual(self.zeile(pg, 'all').locator('[aria-pressed=true]').inner_text(), 'Nein')
                self.weiter(pg)
                self.tippen(pg, 'rauch', 'Ja')
                self.zeile(pg, 'bi5f19rs').locator('input').fill('10')
                pg.keyboard.press('Enter')                                         # nächstes Feld der Seite
                self.assertTrue(self.zeile(pg, 'rauchjahre').locator('input').evaluate('e => e === document.activeElement'))
                self.zeile(pg, 'groesse').locator('input').fill('17')
                self.passt(pg)
                self.bild(pg, f'rauchen-{name}')
                self.weiter(pg)
                self.assertTrue(self.zeile(pg, 'groesse').locator('.fehler').is_visible())
                self.zeile(pg, 'groesse').locator('input').fill('170')
                kaesten = [k.bounding_box() for k in pg.locator('.seite .option:visible').all()]
                self.assertGreaterEqual(min(min(k['width'], k['height']) for k in kaesten), 44)
                self.weiter(pg)
                self.assertEqual(pg.locator('.seite h2').inner_text(), 'Vorarzt und Vorsorge')
                self.assertEqual([z.get_attribute('data-id') for z in pg.locator('.s-zeile:visible').all()], ['chronkrank', 'checkup'])      # mit 30 Jahren
                self.tippen(pg, 'chronkrank', 'Ja')
                self.tippen(pg, 'vorarzt', 'Ja, etwa alle drei Monate oder öfter')
                self.zeile(pg, 'vorarztname').locator('input').fill('Praxis Beispiel, im Herbst')
                self.tippen(pg, 'vorarzt', 'Nein')
                self.assertFalse(self.zeile(pg, 'vorarztname').is_visible())
                self.tippen(pg, 'checkup', 'Letztes Jahr')
                self.passt(pg)
                self.bild(pg, f'vorsorge-{name}')
                self.weiter(pg)                                                    # alles freiwillig
                self.assertEqual(pg.locator('.seite h2').inner_text(), 'Beruf')
                self.weiter(pg)
                self.weiter(pg)
                pg.locator('.kontakt').wait_for()
                self.assertEqual(pg.locator('.kopf small').inner_text(), 'Schritt 8 von 9')
                self.weiter(pg)
                pg.locator('h2', has_text='noch etwas mitteilen').wait_for()
                self.weiter(pg)
                pg.locator('.unterschrift').wait_for()                             # Unterschrift allein auf ihrer Seite
                self.assertEqual(pg.locator('.kopf small').inner_text(), 'Schritt 9 von 9')
                self.assertEqual(self.fehler, [])

    def test_vorsorge_mit_70(self):
        """Mann von 70 Jahren: höchstens acht Fragen auf einer Seite, sieben davon mit je einem Antippen; ohne Angaben geht es genauso weiter."""
        pg = self.oeffnen(fuer=('m', '70'))
        self.zeile(pg, 'grund').locator('textarea').fill('Husten')
        for _ in range(9):
            if pg.locator('.seite h2').inner_text() == 'Vorarzt und Vorsorge':
                break
            for k in ('schw', 'all', 'med', 'op'):
                if self.zeile(pg, k).count() and self.zeile(pg, k).is_visible():
                    self.tippen(pg, k, 'Nein')
            if self.zeile(pg, 'erkr').count():
                self.zeile(pg, 'erkr').locator('.option').first.click()
            if self.zeile(pg, 'rauch').count():
                self.zeile(pg, 'rauch').locator('.option').last.click()
            for k in ('groesse', 'gewicht'):
                if self.zeile(pg, k).count():
                    self.zeile(pg, k).locator('input').fill('100')
            self.weiter(pg)
            pg.wait_for_timeout(50)
        antworten = {'chronkrank': 'Ja', 'vorarzt': 'Ja, etwa alle drei Monate oder öfter', 'checkup': 'Vorletztes Jahr', 'hautkrebs': 'Noch nie',
                     'darmberat': 'Ja', 'darmspieg': 'Ja, länger her', 'aorta': 'Weiß nicht'}
        for k, t in antworten.items():
            self.tippen(pg, k, t)
        self.assertEqual(pg.locator('.s-zeile:visible').count(), 8)
        self.passt(pg)
        self.bild(pg, 'vorsorge-70')
        self.weiter(pg)
        self.assertEqual(pg.locator('.seite h2').inner_text(), 'Beruf')

    def test_lange_woerter(self):
        """Kleines Handy mit größter Schrift: „Schilddrüsenerkrankung“ bricht um, statt über den Rand zu ragen."""
        pg = self.oeffnen(breite=320, hoehe=568, gross=True)
        self.zeile(pg, 'grund').locator('textarea').fill('Husten')
        self.weiter(pg)
        knopf = self.zeile(pg, 'erkr').locator('.option', has_text='Schilddrüsenerkrankung').bounding_box()
        self.assertLessEqual(knopf['x'] + knopf['width'], 320)
        self.passt(pg)

    def test_aus_der_uebersicht(self):
        pg = self.oeffnen('checkup')
        self.tippen(pg, 'beschw', 'Nein')
        for _ in range(8):
            if pg.locator('.pruef').count():
                break
            self.weiter(pg)
            pg.wait_for_timeout(50)
        pg.locator('.pruef .zeile', has_text='Rauchen Sie?').click()
        self.assertEqual(pg.locator('.seite h2').inner_text(), 'Lebensstil')
        self.zeile(pg, 'rauch').locator('.option').first.click()
        gewaehlt = self.zeile(pg, 'rauch').locator('[aria-pressed=true]').inner_text()
        self.weiter(pg)                                                            # gleich wieder in der Übersicht
        self.assertIn(gewaehlt, pg.locator('.pruef li', has_text='Rauchen Sie?').inner_text())
        pg.locator('.pruef .zeile', has_text='Rauchen Sie?').click()
        self.zeile(pg, 'rauch').locator('.option').first.click()                   # noch einmal angetippt: keine Angabe
        pg.locator('.unten .zweit').click()
        self.assertNotIn(gewaehlt, pg.locator('.pruef li', has_text='Rauchen Sie?').inner_text())

    def test_nichts_springt(self):
        """Eine Wahl, deren nächste Frage schon zu sehen ist, bewegt die Seite nicht; am Tablet stehen kurze Fragen nebeneinander."""
        pg = self.oeffnen('vertretung', 1180, 820)
        self.zeile(pg, 'grund').locator('textarea').fill('Husten')
        self.zeile(pg, 'hausarzt').locator('input').fill('Praxis Muster')
        self.weiter(pg)
        self.zeile(pg, 'all').scroll_into_view_if_needed()
        links, rechts = self.zeile(pg, 'schw').bounding_box(), self.zeile(pg, 'med').bounding_box()
        self.assertEqual(round(links['y']), round(rechts['y']))
        self.assertLess(links['x'], rechts['x'])
        fuss = pg.locator('.unten').bounding_box()
        self.assertLessEqual(fuss['y'] + fuss['height'], 820)                        # „Weiter“ bleibt immer im Bild
        self.tippen(pg, 'schw', 'Nein')
        pg.wait_for_timeout(500)
        self.assertAlmostEqual(self.zeile(pg, 'schw').bounding_box()['y'], links['y'], delta=1)

    def test_andere_sprache(self):
        pg = self.oeffnen('vertretung', sprache='English')
        self.assertEqual((pg.locator('.seite h2').inner_text(), pg.locator('.kopf small').inner_text()), ('Reason for your visit', 'Step 1 of 4'))
        self.passt(pg)


if __name__ == '__main__':
    karten.unittest.main()
