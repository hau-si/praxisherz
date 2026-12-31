"""Blutabnahme im echten Browser: Der Patient wählt am Handy (390 px) Grund, Versicherung und Zusatzwerte mit Preis. Kein Paket ist vorausgewählt,
„Nein, danke“ steht oben und ist vorbelegt, am Ende steht, dass es nur ein Wunsch ist.
In der Praxis: Terminart mit einem Klick anlegen, der Wunsch steht am Termin, am PC und am Handy. Die Pakete kommen aus der Kasse selbst.
Nur erfundene Daten. Ohne Playwright übersprungen. Aufruf: python3 -B -m unittest -v tests/browser/test_blutabnahme.py"""
import json
import os
import subprocess
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from test_ablaeufe import ROOT  # noqa: E402
import test_fragebogen_karten as karten  # noqa: E402

# Der Bogen, wie ihn ein Mann mit 56 Jahren bekommt, mit der Liste, die die Kasse schreibt
KASSE = '''require "modules/kasse/src/bootstrap.php"; PraxisherzKasse\\Versand::$austausch = $argv[1];
$db = new PraxisherzKasse\\Database("$argv[1]/db"); $db->migrate(); PraxisherzKasse\\Laboranlaesse::listeSchreiben($db);'''
BOGEN = '''require "modules/fragebogen/src/bootstrap.php"; use PraxisherzFragebogen\\{Boegen, Laborwahl, Muster, Rechnungsversand}; Rechnungsversand::$austausch = $argv[1];
$m = Muster::alle()["blutabnahme"]; echo json_encode(["titel" => Laborwahl::NEUTRAL] + Boegen::fuerBriefkasten(
    Laborwahl::einsetzen(Boegen::fuerPatient(Boegen::pruefen($m), "m", 56), 56, "m")));'''
# Im Kalender: ein Termin zur Blutabnahme mit dem Wunsch, wie ihn die Antwort aus dem Fragebogen bringt
WUNSCH = '''require "core/php/modul/Praxisherz.php"; require "modules/kalender/src/bootstrap.php"; use PraxisherzKalender\\{Laborwunsch, Speicher};
Speicher::$data = "$argv[1]/kalender";
$k = new PraxisherzModul("kalender", ["PRAXISHERZ_BENUTZER" => "carla"], "$argv[1]/verbindungen", "$argv[1]/schluessel");
$t = Speicher::zeile("SELECT id, tag FROM termine WHERE stand = 'gebucht' ORDER BY beginn LIMIT 1");
Laborwunsch::uebernehmen($k, (int)$t["id"], Laborwunsch::pruefen(["anlass" => ["id" => "gu", "name" => "Gesundheitsuntersuchung"],
    "versicherung" => "kasse", "frei" => "Zink", "pakete" => [
    ["id" => "gu-plus", "name" => "GU plus", "rechnung" => "praxis", "preis_cents" => 3150],
    ["id" => "vitamin-d", "name" => "Vitamin D", "rechnung" => "labor", "preis_cents" => 2100]]]), time()); echo $t["tag"];'''


def setUpModule():
    if not karten.sync_playwright:
        raise karten.unittest.SkipTest('Playwright fehlt')


class Blutabnahme(karten.unittest.TestCase):
    setUpClass = classmethod(karten.Karten.setUpClass.__func__)
    tearDownClass = classmethod(karten.Karten.tearDownClass.__func__)
    beginnen, passt = karten.Karten.beginnen, karten.Karten.passt

    def php(self, code, *was):
        return subprocess.run(['php', '-d', 'date.timezone=Europe/Berlin', '-r', code, '--', *was], cwd=ROOT, check=True, capture_output=True, text=True).stdout

    def bild(self, pg, name):
        if os.environ.get('PH_BILDER'):
            pg.wait_for_timeout(300)
            pg.screenshot(path=f"{os.environ['PH_BILDER']}/{name}.png", full_page=True)

    def weiter(self, pg):
        pg.locator('button.haupt').click()

    def bogen(self):
        ordner = f'{self.tmp}/kasse'
        if not os.path.isdir(ordner):
            os.mkdir(ordner)
            self.php(KASSE, ordner)
        return json.loads(self.php(BOGEN, ordner))

    def test_patient(self):
        bogen = self.bogen()
        for name, breite, hoehe, gross in (('handy', 390, 844, False), ('handy-gross', 390, 844, True), ('tablet', 820, 1180, False)):
            with self.subTest(name):
                pg = karten.Karten.bogen(self, breite, hoehe, gross, bogen=bogen)
                self.beginnen(pg)
                pg.get_by_text('Wasser ist erlaubt').first.wait_for()
                self.passt(pg)
                self.weiter(pg)
                pg.get_by_text('Wofür ist die Blutabnahme?').wait_for()
                self.assertEqual(pg.locator('.option[aria-pressed=true]').count(), 0)
                self.assertIn('Der Arzt entscheidet, ob und welche Werte medizinisch notwendig sind.', pg.locator('main').inner_text())
                self.passt(pg)
                self.bild(pg, f'{name}-grund')
                pg.locator('.option', has_text='Gesundheitsuntersuchung').click()
                pg.locator('.option', has_text='Gesetzlich').first.click()
                pg.locator('.option', has_text='GU plus').wait_for()
                # „Nein, danke“ steht oben und ist vorbelegt, kein Paket; noch einmal angetippt bleibt es gewählt
                an = pg.locator('.option[aria-pressed=true]:visible')
                self.assertEqual((pg.locator('.option:visible').first.inner_text(), an.all_inner_texts()), ('Nein, danke', ['Nein, danke']))
                self.bild(pg, f'{name}-vorbelegt')
                pg.locator('.option', has_text='Nein, danke').click()
                self.assertEqual(an.all_inner_texts(), ['Nein, danke'])
                pg.locator('.option', has_text='GU plus').click()
                self.passt(pg)
                self.bild(pg, f'{name}-auswahl')
                pg.locator('.option', has_text='Nein, danke').click()
                self.assertEqual(pg.locator('.option[aria-pressed=true]').count(), 1)
                pg.locator('.option', has_text='GU plus').click()
                self.assertEqual(pg.locator('.option', has_text='Nein, danke').get_attribute('aria-pressed'), 'false')
                self.weiter(pg)
                pg.get_by_text('Rechnung vom Labor').first.wait_for()
                self.assertIn('Nur nach einem Gespräch mit dem Arzt.', pg.locator('.option', has_text='PSA').inner_text())
                self.passt(pg)
                self.bild(pg, f'{name}-labor')
                pg.locator('.option', has_text='Nein, danke').click()
                self.weiter(pg)
                pg.get_by_text('Weitere Pakete ansehen?').wait_for()
                self.weiter(pg)
                pg.get_by_text('Möchten Sie einen anderen Wert?').wait_for()
                self.weiter(pg)
                pg.get_by_text('Das ist ein Wunsch, noch kein Vertrag.').first.wait_for()
                self.passt(pg)
                self.bild(pg, f'{name}-ende')
                self.weiter(pg)
                pg.get_by_text('GU plus').first.wait_for()                              # Übersicht vor dem Absenden
                self.passt(pg)
                self.bild(pg, f'{name}-wunsch')
                self.assertNotRegex(pg.locator('main').inner_text(), 'Kasse (zahlt|übernimmt|erstattet)')
                self.assertEqual(self.fehler, [])

    def test_praxis(self):
        ordner = f'{self.tmp}/module'
        for breite in (1440, 390):
            with self.subTest(breite):
                pg = self.browser.new_page(viewport={'width': breite, 'height': 900})
                self.addCleanup(pg.close)
                fehler = []
                pg.set_default_timeout(8000)
                pg.on('pageerror', lambda e, f=fehler: f.append(str(e)))
                pg.on('console', lambda m, f=fehler: f.append(m.text) if 'Content Security' in m.text else None)
                url = f'http://127.0.0.1:{self.ports["module"]}/kalender'
                pg.goto(f'{url}/einstellungen', wait_until='networkidle')
                if breite == 1440:
                    kasten = pg.locator('#blutabnahme')
                    kasten.scroll_into_view_if_needed()
                    self.bild(pg, 'praxis-anlegen')
                    kasten.get_by_role('button', name='Blutabnahme anlegen').click()
                    pg.locator('#blutabnahme').wait_for(state='detached')
                pg.goto(f'{url}/einstellungen#erinnerung', wait_until='networkidle')
                schalter = pg.locator('#labor_erinnern')
                schalter.scroll_into_view_if_needed()
                self.assertNotIn('an', schalter.locator('button.schalter').get_attribute('class').split())
                self.passt(pg)
                self.bild(pg, f'praxis-schalter-{breite}')
                pg.goto(f'{url}/?tag={self.php(WUNSCH, ordner)}', wait_until='networkidle')
                zeile = pg.locator('.kal-labor').first
                zeile.wait_for()
                self.assertIn('Wunsch: GU plus, Vitamin D', zeile.inner_text())
                self.passt(pg)
                zeile.scroll_into_view_if_needed()
                self.bild(pg, f'praxis-tag-{breite}')
                self.assertEqual(fehler, [])


if __name__ == '__main__':
    karten.unittest.main()
