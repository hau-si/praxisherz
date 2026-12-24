"""Kurzfragebögen vor Rückruf oder Termin im echten Browser: Beim Patienten steht der Hinweis (112 bzw. noch heute anrufen) sofort beim Antippen von Brustschmerz oder
starker, plötzlicher Luftnot da, bei den anderen Zeichen nicht; „Nichts davon“ wählt die anderen ab. In der Praxis: am Anliegen schicken, „Rückgängig“, danach die Antworten mit den Warnzeichen oben in Rot – am PC und am Handy (390 px).
Nur erfundene Daten. Ohne Playwright übersprungen. Aufruf: python3 -B -m unittest -v tests/browser/test_kurzbogen.py"""
import base64
import hashlib
import json
import os
import subprocess
import sys
from unittest import mock

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from test_ablaeufe import ROOT  # noqa: E402
import test_fragebogen_karten as karten  # noqa: E402

BOGEN = '''require "modules/fragebogen/src/bootstrap.php"; use PraxisherzFragebogen\\{Boegen, Muster};
$m = Muster::alle()[$argv[1] ?? "kurzruecken"]; $b = Boegen::pruefen($m);
echo json_encode(["titel" => $m["titel"]] + Boegen::fuerBriefkasten(Boegen::fuerPatient($b, "m", 50)));'''

PAAR = '''$p = openssl_pkey_new(["private_key_type" => OPENSSL_KEYTYPE_EC, "curve_name" => "prime256v1"]);
echo preg_replace("/-----.*?-----|\\s/", "", openssl_pkey_get_details($p)["key"]);'''

# Das Modul Fragebogen an Stelle seines Dienstes: anbieten | verschicken und beantworten (der Patient kreuzt ein Warnzeichen an)
DIENST = r'''require "core/php/modul/Praxisherz.php"; require "modules/fragebogen/src/bootstrap.php";
use PraxisherzFragebogen\{Boegen, Einladungen, Kurzbogen, Postfach, Speicher};
date_default_timezone_set("Europe/Berlin");
[, $ziel, $was] = $argv; Speicher::$data = "$ziel/fragebogen"; Kurzbogen::$austausch = "$ziel/austausch/fragebogen_telefon";
if (!is_dir(Kurzbogen::$austausch)) mkdir(Kurzbogen::$austausch, 0770);
$k = new PraxisherzModul("fragebogen", ["PRAXISHERZ_BENUTZER" => ""], "$ziel/verbindungen", "$ziel/schluessel");
if ($was === "anbieten") {
    if (!Postfach::eingerichtet()) Postfach::einrichten($k, "https://fragebogen.example.org", str_repeat("ab", 32));
    Speicher::setzen("bk_version", \PraxisherzFragebogen\Fachbaustein::AB_STOPP);
    foreach (Boegen::alle() as $b) if (Kurzbogen::ist($b["daten"])) Boegen::einschalten((int)$b["id"], true, "anna");
    Kurzbogen::bereitstellen($k); echo count(Kurzbogen::liste()); exit;
}
$n = Kurzbogen::auftraege($k, "Praxis Beispiel", time() + 30);
$e = Speicher::pdo()->query("SELECT * FROM einladungen ORDER BY erstellt DESC, rowid DESC LIMIT 1")->fetch();
(new ReflectionMethod(Einladungen::class, "uebernehmen"))->invoke(null, $k, Einladungen::eins($e["id"]), ["id" => $e["id"], "geburtsdatum" => $e["geburtsdatum"],
    "antworten" => ["rujetzt" => [0], "ruheute" => [7], "ruseit" => 0, "ruwo" => [0, 4], "rustark" => 8, "rualltag" => 2, "ruwunsch" => [0]]], time());
echo $n . Kurzbogen::melden($k);'''


def setUpModule():
    if not karten.sync_playwright:
        raise karten.unittest.SkipTest('Playwright fehlt')


class Kurzbogen(karten.unittest.TestCase):
    setUpClass = classmethod(karten.Karten.setUpClass.__func__)
    tearDownClass = classmethod(karten.Karten.tearDownClass.__func__)
    beginnen, passt = karten.Karten.beginnen, karten.Karten.passt

    def bild(self, pg, name):
        if os.environ.get('PH_BILDER'):
            pg.wait_for_timeout(300)
            pg.screenshot(path=f"{os.environ['PH_BILDER']}/{name}.png")

    def dienst(self, was):
        return subprocess.run(['php', '-r', DIENST, '--', f'{self.tmp}/module', was], cwd=ROOT, check=True, capture_output=True, text=True).stdout

    def seite(self, pfad, breite, hoehe=900):
        pg = self.browser.new_page(viewport={'width': breite, 'height': hoehe})
        self.addCleanup(pg.close)
        self.fehler = []
        pg.set_default_timeout(8000)
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.on('console', lambda m: self.fehler.append(m.text) if m.type == 'error' and 'Content Security' in m.text else None)
        pg.goto(f'http://127.0.0.1:{self.ports["module"]}{pfad}', wait_until='networkidle')
        return pg

    def test_hinweis_beim_patienten(self):
        bogen = json.loads(subprocess.run(['php', '-r', BOGEN, '--', 'kurzandere'], cwd=ROOT, check=True, capture_output=True, text=True).stdout)
        self.assertNotIn('stopp', bogen['bausteine'][1])
        bogen['bausteine'][1]['stopp'] = {'art': 'heute', 'bei': [1]}                    # die Muster nutzen „heute anrufen“ nicht mehr, eigene Bögen schon
        for name, breite, hoehe, gross in (('handy', 390, 844, False), ('handy-klein-gross', 320, 568, True), ('hoch', 820, 1180, False)):
            with self.subTest(name):
                pg = karten.Karten.bogen(self, breite, hoehe, gross, bogen=bogen)
                self.beginnen(pg)
                pg.locator('.option').first.wait_for()
                self.assertEqual(pg.locator('.stopp').count(), 0)
                kasten = pg.locator('.stopp[role=alert]')
                laehmung, brust = pg.locator('.option', has_text='Plötzliche Lähmung'), pg.locator('.option', has_text='Schmerz in der Brust')
                laehmung.click()                                                        # warnt nur die Praxis
                self.assertEqual(laehmung.get_attribute('aria-pressed'), 'true')
                self.assertEqual(kasten.count(), 0)
                self.assertIn('Im Notfall rufen Sie bitte 112. Ihre Antworten werden nicht sofort gelesen.', pg.locator('main').inner_text())
                self.bild(pg, f'patient-laehmung-{name}')
                laehmung.click()
                brust.click()                                                           # Brustschmerz: gleich, ohne „Weiter“
                kasten.wait_for()
                self.assertIn('112', kasten.inner_text())
                self.assertEqual(kasten.locator('a').get_attribute('href'), 'tel:112')
                self.assertGreaterEqual(kasten.locator('a').bounding_box()['height'], 44)
                kasten.scroll_into_view_if_needed()
                self.passt(pg)
                self.bild(pg, f'stopp-112-{name}')
                pg.locator('.option', has_text='Nichts davon').click()
                self.assertEqual(pg.locator('.option[aria-pressed=true]').count(), 1)
                self.assertEqual(pg.locator('.stopp').count(), 0)
                pg.locator('button.haupt').click()
                pg.locator('.option', has_text='Fieber').first.click()
                kasten.wait_for()
                self.assertIn('116117', kasten.inner_text())
                self.passt(pg)
                self.bild(pg, f'stopp-heute-{name}')
                self.assertEqual(self.fehler, [])

    def test_bis_zum_schluss(self):
        """Einzelauswahl springt bei einem Warnzeichen nicht weiter; der Hinweis steht auch in der Übersicht und nach dem Absenden da. Hinaus geht nur Verschlüsseltes."""
        bogen = json.loads(subprocess.run(['php', '-r', BOGEN, '--', 'kurzdruck'], cwd=ROOT, check=True, capture_output=True, text=True).stdout)
        next(b for b in bogen['bausteine'] if b['id'] == 'drwert')['stopp'] = {'art': 'heute', 'bei': [4]}      # im Muster warnt der Blutdruck nur die Praxis
        # echter öffentlicher Schlüssel, damit der Browser wirklich verschlüsselt
        spki = subprocess.run(['php', '-r', PAAR], check=True, capture_output=True, text=True).stdout
        abdruck = base64.urlsafe_b64encode(hashlib.sha256(base64.b64decode(spki)).digest()).decode()[:22]
        neu = mock.patch.multiple(karten, SCHLUESSEL=spki, ABDRUCK=abdruck)
        neu.start()
        self.addCleanup(neu.stop)
        for name, breite, hoehe in (('handy', 390, 844), ('pc', 1400, 900)):
            with self.subTest(name):
                pg = karten.Karten.bogen(self, breite, hoehe, bogen=bogen)
                gesendet = []
                pg.route('**/senden', lambda r: r.fulfill(status=200, content_type='application/json', body='{"ok": true}'))
                pg.on('request', lambda r, *, g=gesendet: g.append(r.post_data) if r.url.endswith('/senden') else None)
                self.beginnen(pg)
                frage, weiter = pg.locator('section.inhalt h2'), pg.locator('button.haupt')
                for b in bogen['bausteine']:
                    frage.filter(has_text=b['frage']).wait_for()
                    pg.wait_for_timeout(100)
                    pg.locator('.option').nth(4 if b['id'] == 'drwert' else 6 if b['id'] == 'drheute' else 0).click()
                    if b['id'] == 'drwert':                                             # „Über 180“: Einzelauswahl, trotzdem stehen bleiben
                        pg.wait_for_timeout(500)
                        self.assertIn(b['frage'], frage.inner_text())
                        self.assertIn('116117', pg.locator('.stopp').inner_text())
                    if b['id'] in ('drjetzt', 'drwert'):
                        self.passt(pg)
                        self.bild(pg, f'schluss-{b["id"]}-{name}')
                    if b['typ'] == 'mehrfach' or b.get('stopp') and pg.locator('.stopp').count():
                        weiter.click()
                frage.filter(has_text='prüfen').wait_for()
                self.assertEqual(pg.locator('.stopp a').get_attribute('href'), 'tel:112')      # der dringendste zählt
                self.passt(pg)
                self.bild(pg, f'schluss-uebersicht-{name}')
                weiter.click()
                pg.locator('.fertig .stopp').wait_for()
                self.assertIn('112', pg.locator('.fertig .stopp').inner_text())
                self.passt(pg)
                self.bild(pg, f'schluss-danke-{name}')
                self.assertEqual(len(gesendet), 1)
                for wort in ('1970', 'drjetzt', 'antworten', 'Brust'):
                    self.assertNotIn(wort, gesendet[0])
                self.assertEqual(self.fehler, [])

    def test_am_anliegen(self):
        self.assertEqual(self.dienst('anbieten'), '6')
        for name, breite in (('handy', 390), ('pc', 1400)):
            with self.subTest(name):
                pg = self.seite('/telefon/?bereich=neu', breite)
                pg.locator('.vg-zeile', has_text='Homepage · Rezept').first.click()
                pg.wait_for_load_state('networkidle')
                pg.get_by_role('button', name='Kurzfragebogen schicken').click()
                feld = pg.locator('#tf-kurz')
                self.assertEqual(feld.locator('button').count(), 6)
                self.assertIn('Im Notfall 112', feld.inner_text())
                self.passt(pg)
                self.bild(pg, f'anliegen-waehlen-{name}')
                feld.get_by_role('button', name='Rückenschmerzen').click()
                pg.locator('.notice', has_text='wird gleich verschickt').wait_for()
                pg.get_by_role('button', name='Rückgängig').click()
                pg.locator('.notice', has_text='Zurückgenommen').wait_for()
                adresse = pg.locator('.vg-zeile.aktiv').get_attribute('href')
                pg.get_by_role('button', name='Kurzfragebogen schicken').click()
                pg.locator('#tf-kurz').get_by_role('button', name='Rückenschmerzen').click()
                pg.locator('.notice', has_text='wird gleich verschickt').wait_for()
                self.assertEqual(self.dienst('verschicken'), '11')
                pg.goto(f'http://127.0.0.1:{self.ports["module"]}{adresse}', wait_until='networkidle')
                warn = pg.locator('.tf-kurz-warn')
                self.assertIn('Taubes Gefühl', warn.inner_text())
                self.assertLess(warn.bounding_box()['y'], pg.locator('.tf-aktionen').first.bounding_box()['y'])
                self.assertIn('Schmerz (0–10)', pg.locator('.tf-kurz-antwort').first.inner_text())
                self.passt(pg)
                self.bild(pg, f'anliegen-antworten-{name}')
                self.assertEqual(self.fehler, [])


if __name__ == '__main__':
    karten.unittest.main()
