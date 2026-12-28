"""Fragebogen: Kontakt und Einwilligungen auf einer Seite (Patientenseite des Briefkastens): ein Tipp für alles Offene, ein „Nein“ bleibt, fehlende Adresse,
schon Festgelegtes mit „Ändern“, gesendetes Paket. Der Bogen kommt aus dem mitgelieferten Muster. Nur erfundene Daten; ohne Playwright übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_kontaktseite.py"""
import json
import os
import subprocess
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from test_ablaeufe import ROOT  # noqa: E402
import test_fragebogen_karten as karten  # noqa: E402

PHP = '''require "modules/fragebogen/src/bootstrap.php"; use PraxisherzFragebogen\\Boegen;
$b = Boegen::fuerPatient(json_decode(file_get_contents("modules/fragebogen/muster/$argv[1].json"), true)["daten"], "m", 50);
$b["bausteine"] = array_values(array_filter($b["bausteine"], fn($x) => isset($x["seite"]) || $x["id"] === "sonst"));
if ($argv[2] === "bekannt") foreach ($b["bausteine"] as &$x) if ($x["id"] === "einw") $x += ["bekannt" => 0, "thema" => "email"];
unset($x); echo json_encode(["titel" => "Aufnahmebogen"] + Boegen::fuerBriefkasten($b));'''


def setUpModule():
    if not karten.sync_playwright:
        raise karten.unittest.SkipTest('Playwright fehlt')


class Kontaktseite(karten.unittest.TestCase):
    setUpClass = classmethod(karten.Karten.setUpClass.__func__)
    tearDownClass = classmethod(karten.Karten.tearDownClass.__func__)
    beginnen, passt = karten.Karten.beginnen, karten.Karten.passt

    def oeffnen(self, muster, art='', breite=390, hoehe=844):
        a = subprocess.run(['php', '-r', PHP, muster, art], cwd=ROOT, check=True, capture_output=True, text=True)
        pg = karten.Karten.bogen(self, breite, hoehe, bogen=json.loads(a.stdout))
        self.beginnen(pg)
        for _ in range(3):
            if pg.locator('.kontakt').count():
                break
            pg.locator('.unten .haupt').click()
            pg.wait_for_timeout(100)
        pg.locator('.kontakt').wait_for()
        return pg

    def an(self, pg):
        return [k.get_attribute('data-k') for k in pg.locator('.kontakt .option[aria-pressed=true]').all()]

    def test_ein_tipp(self):
        pg = self.oeffnen('aufnahmelang')
        self.passt(pg)
        self.assertEqual(self.an(pg), [])                    # Einwilligungen sind nie vorangekreuzt
        pg.locator('.option[data-k="einwsms:1"]').click()
        pg.locator('.k-alles').click()
        self.assertEqual(self.an(pg), ['einw:0', 'einwsms:1', 'einwerin:0'])      # ein „Nein“ bleibt
        weiter = pg.locator('.unten .haupt')
        weiter.click()
        pg.get_by_text('Dafür brauchen wir Ihre E-Mail-Adresse').wait_for()
        mail = pg.locator('input[type=email]')
        self.assertTrue(mail.evaluate('e => e === document.activeElement'))
        mail.fill('max@example')
        weiter.click()
        self.assertEqual(pg.locator('.kontakt .fehler:visible').count(), 1)
        mail.fill('max@example.org')
        pg.locator('.option[data-k="einwsms:0"]').click()
        self.assertEqual(mail.input_value(), 'max@example.org')                   # Getipptes übersteht das Neuzeichnen
        self.assertEqual(pg.locator('.k-alles').get_attribute('aria-pressed'), 'true')
        weiter.click()
        pg.get_by_text('Dafür brauchen wir Ihre Handynummer').wait_for()
        pg.locator('input[type=tel]').fill('0170 1234567')
        weiter.click()
        pg.locator('h2', has_text='noch etwas mitteilen').wait_for()
        pg.locator('.unten .zweit').click()                  # zurück: alles steht noch da
        self.assertEqual((self.an(pg), pg.locator('input[type=tel]').input_value()), (['einw:0', 'einwsms:0', 'einwerin:0'], '0170 1234567'))

    def test_abschnittsnamen(self):
        a = subprocess.run(['php', '-r', '''require "modules/fragebogen/src/bootstrap.php"; use PraxisherzFragebogen\\{Boegen, Muster};
            $b = Boegen::fuerPatient(Boegen::pruefen(Muster::alle()["vertretung"]), "m", 50);
            $b["bausteine"] = array_values(array_filter($b["bausteine"], fn($x) => in_array($x["id"], ["hausarzt", "erkrw", "sonst"], true)));
            echo json_encode(["titel" => "Aufnahmebogen"] + Boegen::fuerBriefkasten($b));'''], cwd=ROOT, check=True, capture_output=True, text=True)
        for breite in (390, 1024):
            pg = karten.Karten.bogen(self, breite, 844, bogen=json.loads(a.stdout))
            self.beginnen(pg)
            for name in ('Anlass', 'Gesundheit', 'Abschluss'):
                self.assertEqual(pg.locator('.inhalt > .abschnitt').inner_text(), name)
                self.passt(pg)
                pg.locator('.eingabe').fill('Beispiel')
                pg.locator('.unten .haupt').click()
                pg.wait_for_timeout(100)
            pg.locator('.pruef').wait_for()
            self.assertEqual(pg.locator('.pruef h3').all_inner_texts(), ['Anlass', 'Gesundheit', 'Abschluss'])
            self.passt(pg)
            if os.environ.get('PH_BILDER'):
                pg.screenshot(path=f"{os.environ['PH_BILDER']}/abschnitt-{breite}.png")
                pg.locator('.unten .zweit').click()
                pg.locator('.eingabe').wait_for()
                pg.screenshot(path=f"{os.environ['PH_BILDER']}/abschnitt-frage-{breite}.png")

    def test_schon_festgelegt(self):
        pg = self.oeffnen('privat', 'bekannt')
        fest = pg.locator('.k-zeile.fest')
        self.assertEqual(fest.count(), 1)
        self.assertIn('Ja', fest.inner_text())
        self.assertEqual(self.an(pg), ['rgversand:0', 'dokversand:0'])            # Vorbelegung der Praxis; das sind Wünsche, keine Einwilligungen
        pg.locator('.aendern').click()
        self.assertEqual(fest.count(), 0)
        pg.locator('.option[data-k="einw:1"]').click()
        pg.locator('.k-alles').click()
        self.assertIn('einw:1', self.an(pg))
        self.passt(pg)


if __name__ == '__main__':
    karten.unittest.main()
