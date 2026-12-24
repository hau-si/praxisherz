"""Geri-Assessment im echten Browser: Aufruf aus der Akte (GDT) öffnet es mit dem Patienten, alles vom letzten Mal steht da, ein Klick speichert und nach der
Frist für „Rückgängig“ geht der Eintrag an T2med. Dazu Rückgängig, Verlassen der Seite, Ändern mit Stoppuhr und das erste Mal am Handy (390 px).
Nur erfundene Daten. Ohne Playwright übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_geri.py"""
import datetime
import glob
import json
import os
import shutil
import sqlite3
import subprocess
import sys
import time
import unittest

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import test_fragebogen_karten as karten
from test_ablaeufe import ROOT, sync_playwright

# Früheres Assessment (vor 200 Tagen) anlegen und den Aufruf aus T2med als GDT-Datei nachstellen; gibt den Startcode aus.
START = r'''require "core/php/modul/Praxisherz.php"; require "modules/fragebogen/src/bootstrap.php";
use PraxisherzFragebogen\{Geri, Mappe, Speicher, Start};
date_default_timezone_set("Europe/Berlin");
[, $ziel, $nummer, $vor, $nach, $frueher, $weg] = $argv; Speicher::$data = "$ziel/fragebogen";
PraxisherzPatienten::$ordner = "$ziel/keine"; PraxisherzPatienten::$meldungen = "$ziel/keine";
$k = new PraxisherzModul("fragebogen", ["PRAXISHERZ_BENUTZER" => "anna"], "$ziel/verbindungen", "$ziel/schluessel");
if ($frueher === "1") { $alt = time() - 200 * 86400;
    $p = Mappe::patient(["name" => "$vor $nach", "geburtsdatum" => "1943-04-01", "nummer" => $nummer, "quelle" => "telefonbuch"], $alt);
    $alltag = ["treppe" => 1, "baden" => 1, "harn" => 1] + array_fill_keys(array_keys(Geri::ALLTAG), 0);
    $werte = ["alltag" => $alltag, "tug" => 14, "stuerze" => 1, "uhr" => 3, "neu" => ["tug", "stuerze", "uhr"], "syndrom" => true, "versicherung" => "gesetzlich"];
    $id = Geri::speichern($k, $p, $werte, "Anna Beispiel", 0, [], $alt);
    Speicher::pdo()->exec("UPDATE score_ergebnisse SET abgelegt = zeit WHERE id = $id"); }
$zeile = static fn(string $feld, string $wert): string => sprintf("%03d%s%s\r\n", strlen($wert) + 9, $feld, $wert);
$gdt = $zeile("8000", "6302") . $zeile("3000", $nummer) . $zeile("3101", $nach) . $zeile("3102", $vor) . $zeile("3103", "01041943") . $zeile("3110", "1");
if ($weg === "fhir") {
    $t2 = new class($nummer, $vor, $nach) extends PraxisherzFragebogen\Fhir {
        public function __construct(private string $nummer, private string $vor, private string $nach) {
            parent::__construct(["base_url" => "https://t2med.example.org/r4", "launch_urls" => ["https://t2med.example.org/r4"]]); }
        public function patient(string $k, string $t): array {
            return ["id" => "pat-" . $this->nummer, "nummer" => $this->nummer, "name" => "$this->vor $this->nach", "vorname" => $this->vor, "nachname" => $this->nach,
                "geburtsdatum" => "1943-04-01", "geschlecht" => "male", "telefon" => "", "email" => ""]; }
    };
    $url = Start::anlegen($k, ["aktion" => "fragebogen-geri", "context_id" => "ctx-$nummer",
        "oauth_token" => "geheim", "fhir_base_url" => "https://t2med.example.org/r4"], $t2, "praxis.example.org")["url"];
} else $url = Start::ausGdt($k, ["aktion" => "fragebogen-geri", "arbeitsplatz" => "abababababababab", "gdt" => base64_encode($gdt)], "praxis.example.org")["url"];
preg_match("/launch=([0-9a-f]{64})/", $url, $m); echo $m[1];'''


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class GeriImBrowser(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        karten.Karten.setUpClass.__func__(cls)
        cls.ausgang = f'{cls.tmp}/gdt'
        os.mkdir(cls.ausgang)
        with open(f'{cls.tmp}/module/verbindungen/fragebogen.json', 'w', encoding='utf-8') as f:
            json.dump({'t2med_zugang': {'weg': 'gdt', 'gdt': True, 'aufruf': False, 'ohne': False, 'ordner': cls.ausgang}, 'texte': {'rueck': 2}}, f)

    @classmethod
    def tearDownClass(cls):
        karten.Karten.tearDownClass.__func__(cls)

    def setUp(self):
        for f in glob.glob(f'{self.ausgang}/*'):
            os.unlink(f)

    def aus_der_akte(self, nummer, vorname, nachname, frueher=True, breite=1440, hoehe=950, weg='gdt', pg=None):
        befehl = ['php', '-r', START, '--', f'{self.tmp}/module', nummer, vorname, nachname, '1' if frueher else '0', weg]
        code = subprocess.run(befehl, cwd=ROOT, check=True, capture_output=True, text=True).stdout
        if pg is None:
            pg = self.browser.new_page(viewport={'width': breite, 'height': hoehe})
            self.addCleanup(pg.close)
            self.fehler = []
            pg.set_default_timeout(8000)
            pg.on('pageerror', lambda e: self.fehler.append(str(e)))
            pg.on('console', lambda m: self.fehler.append(m.text) if m.type == 'error' and 'Content Security' in m.text else None)
        pg.goto(f'http://127.0.0.1:{self.ports["module"]}/fragebogen/#launch={code}&m=fragebogen')
        pg.locator('.ge-ziffer-kopf').wait_for()
        self.assertTrue(pg.url.endswith('/fragebogen/scores?geri=1'), pg.url)
        return pg

    def eintraege(self, sekunden=0.0):
        """Einträge, die an T2med gegangen sind (wartet höchstens so lange auf den ersten)."""
        ende = time.time() + sekunden
        while time.time() < ende and not glob.glob(f'{self.ausgang}/gdt-*.json'):
            time.sleep(0.1)
        o = []
        for f in glob.glob(f'{self.ausgang}/gdt-*.json'):
            with open(f, encoding='utf-8') as d:
                o.append(json.load(d))
        return o

    def test_ein_klick(self):
        pg = self.aus_der_akte('5101', 'Max', 'Mustermann')
        tag = (datetime.date.today() - datetime.timedelta(days=200)).strftime('%d.%m.%Y')
        haupt = pg.locator('.ge-haupt button')
        self.assertEqual(haupt.inner_text(), 'Heute geprüft, alles unverändert')
        satz = pg.locator('.ge-haupt p').inner_text()
        for teil in ('Barthel 85', '14 s', 'Uhrentest 3', f'keine neuen Stürze seit {tag}'):
            self.assertIn(teil, satz)
        self.assertEqual(pg.locator('.ge-marke').all_inner_texts(), [f'vom {tag}'] * 3)
        self.assertEqual(pg.locator('.ge-sek input').input_value(), '14')
        self.assertIn('davor: 1', pg.locator('[data-ge-feld=stuerze]').inner_text())
        self.assertIn('nur bestätigt', pg.locator('.ge-ziffer').inner_text())
        self.assertEqual(self.eintraege(), [])
        haupt.dblclick()
        pg.locator('.zieh-meldung').get_by_text('kommt gleich in die Akte').wait_for()
        self.assertEqual(self.eintraege(), [], 'vor Ablauf von „Rückgängig“ geht nichts hinaus')
        pg.get_by_text('in die Akte geschrieben').wait_for()
        e = self.eintraege()
        self.assertEqual(len(e), 1)
        self.assertEqual((e[0]['aktion'], e[0]['patient']['nummer'], e[0]['platz']), ('fragebogen-geri', '5101', 'abababababababab'))
        self.assertIn(f'Heute geprüft, unverändert gegenüber {tag}: Barthel 85, Timed Up & Go 14 s, Uhrentest 3', e[0]['text'])
        self.assertIn(f'Keine neuen Stürze seit {tag}', e[0]['text'])
        # noch einmal öffnen: heute steht es schon in der Akte, der Knopf tut nichts mehr
        pg.locator('#sc-geri-zeile button').click()
        self.assertEqual(haupt.inner_text(), 'Steht heute in der Akte')
        self.assertTrue(haupt.is_disabled())
        self.assertEqual(self.fehler, [])

    def test_aufruf_per_fhir(self):
        """Derselbe eine Klick bei einem Aufruf per FHIR: richtiger Patient, alles vorbelegt."""
        pg = self.aus_der_akte('5107', 'Frida', 'Beispiel', weg='fhir')
        self.assertIn('Beispiel, Frida', pg.locator('#sc-pkarte').inner_text())
        self.assertEqual(pg.locator('.ge-haupt button').inner_text(), 'Heute geprüft, alles unverändert')
        # T2med ist hier nicht eingerichtet: gespeichert, und die Seite sagt klar, dass es noch nicht in der Akte steht
        pg.locator('.ge-haupt button').click()
        pg.get_by_text('gespeichert, aber noch nicht in der Akte').wait_for()
        self.assertTrue(pg.get_by_text('In T2med ablegen (1)').is_visible())
        self.assertEqual(self.fehler, [])

    def test_patientenwechsel_im_tab(self):
        """Nächster Patient im selben Tab, während „Rückgängig“ noch dasteht: Der Eintrag geht beim ersten in die Akte, beim zweiten steht nichts vom ersten."""
        pg = self.aus_der_akte('5108', 'Anton', 'Beispiel')
        pg.locator('[data-ge-feld=uhr] .ge-opt').nth(4).click()
        pg.locator('.ge-haupt button').click()
        pg.locator('.zieh-meldung button').wait_for()
        self.aus_der_akte('5109', 'Bruno', 'Beispiel', pg=pg)
        self.assertIn('Beispiel, Bruno', pg.locator('#sc-pkarte').inner_text())
        self.assertEqual(pg.locator('.ge-haupt button').inner_text(), 'Heute geprüft, alles unverändert')
        self.assertIn('Uhrentest 3', pg.locator('.ge-haupt p').inner_text())
        e = self.eintraege(3)
        self.assertEqual([x['patient']['nummer'] for x in e], ['5108'])
        # angefangene Eingaben des einen erscheinen nie beim nächsten (beide zum ersten Mal, es gibt also kein früheres Assessment zum Unterscheiden)
        self.aus_der_akte('5110', 'Carl', 'Beispiel', frueher=False, pg=pg)
        pg.locator('[data-ge-feld=uhr] .ge-opt').nth(5).click()
        self.assertEqual(pg.locator('.ge-opt[aria-pressed=true]').count(), 1)
        self.aus_der_akte('5111', 'Dora', 'Beispiel', frueher=False, pg=pg)
        self.assertEqual(pg.locator('.ge-opt[aria-pressed=true]').count(), 0)
        self.assertEqual(self.fehler, [])

    def test_breiten(self):
        """In jeder Breite steht jeder Knopf ganz da, nichts läuft über den Rand."""
        pg = self.aus_der_akte('5105', 'Mia', 'Beispiel', breite=1720)
        for breite in (1720, 1641, 1440, 1301, 1100, 1081, 1000, 820, 390):
            pg.set_viewport_size({'width': breite, 'height': 900})
            if breite == 390:
                for b in ('alltag', 'mobil', 'uhr'):
                    pg.locator(f'[data-ge={b}] .ge-knoepfe').get_by_role('button', name='Ändern').click()
            zu_breit = pg.evaluate("[...document.querySelectorAll('.ge button, .ge td')].filter(b => b.offsetWidth && b.scrollWidth > b.clientWidth + 1).map(b => b.textContent)")
            self.assertEqual(zu_breit, [], breite)
            self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), breite)

    def test_rueckgaengig_und_verlassen(self):
        pg = self.aus_der_akte('5102', 'Erika', 'Musterfrau')
        pg.locator('.ge-haupt button').click()
        pg.locator('.zieh-meldung button').click()
        haupt = pg.locator('.ge-haupt button')
        haupt.wait_for()
        self.assertEqual(haupt.inner_text(), 'Heute geprüft, alles unverändert')
        time.sleep(2.8)
        self.assertEqual(self.eintraege(), [], 'zurückgenommen: nichts in der Akte')
        haupt.click()
        pg.locator('.zieh-meldung button').wait_for()
        pg.goto('about:blank')                       # Seite verlassen, bevor die Zeit um ist
        self.assertEqual(len(self.eintraege(3)), 1)
        self.assertEqual(self.fehler, [])

    def test_nichts_geht_verloren(self):
        """Kommt die Ablage nicht zustande (Server nicht erreichbar), sagt es die Seite; später steht der Patient in der Liste und in seiner Mappe wird es nachgeholt."""
        pg = self.aus_der_akte('5106', 'Paul', 'Beispiel')
        pg.route('**/scores/api', lambda r: r.abort() if '"geri-ablegen"' in (r.request.post_data or '') else r.continue_())
        with pg.expect_request(lambda r: '"geri-speichern"' in (r.post_data or '')) as anfrage:
            pg.locator('.ge-haupt button').click()
        self.assertEqual(json.loads(anfrage.value.post_data)['fuer'], {'name': 'Paul Beispiel', 'geburtsdatum': '1943-04-01', 'tag': datetime.date.today().isoformat()})
        pg.get_by_text('gespeichert, aber noch nicht in der Akte').wait_for()
        self.assertIn('Keine Verbindung zum Server.', pg.locator('p.error').inner_text())
        self.assertEqual(self.eintraege(), [])
        with sqlite3.connect(glob.glob(f'{self.tmp}/module/fragebogen/*.db')[0]) as db:       # am nächsten Tag
            db.execute('UPDATE score_ergebnisse SET zeit = zeit - 86400')
        db.close()
        neu = self.browser.new_page(viewport={'width': 390, 'height': 844})
        self.addCleanup(neu.close)
        neu.set_default_timeout(8000)
        neu.goto(f'http://127.0.0.1:{self.ports["module"]}/fragebogen/scores')
        liegt = neu.locator('#sc-liegen .vg-zeile').filter(has_text='Beispiel, Paul')
        liegt.locator('.vg-zeile-kopf').click()
        neu.get_by_text('In T2med ablegen (1)').wait_for()
        self.assertLessEqual(neu.evaluate('document.documentElement.scrollWidth'), 390)
        # wieder aus der Akte geöffnet: Die Seite sagt es gleich, abgelegt wird genau einmal
        pg = self.aus_der_akte('5106', 'Paul', 'Beispiel', frueher=False, breite=390, hoehe=844)
        self.assertIn('ist noch nicht in der Akte', pg.locator('.ge-liegt').inner_text())
        pg.locator('.ge-liegt button').click()
        pg.get_by_text('In T2med ablegen (1)').click()
        self.assertEqual(len(self.eintraege(3)), 1)
        self.assertEqual(self.eintraege()[0]['patient']['nummer'], '5106')
        pg.locator('#sc-liegen').get_by_text('Beispiel, Paul').wait_for(state='detached')
        self.assertEqual(self.fehler, [])

    def test_aendern_am_handy(self):
        pg = self.aus_der_akte('5103', 'Berta', 'Beispiel', breite=390, hoehe=800)
        haupt = pg.locator('.ge-haupt button')
        self.assertTrue(haupt.is_visible())
        self.assertGreaterEqual(haupt.bounding_box()['height'], 48)
        self.assertLess(haupt.bounding_box()['y'] + haupt.bounding_box()['height'], 800, 'ohne Rollen erreichbar')
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), 390)
        pg.locator('[data-ge=mobil]').get_by_role('button', name='Stoppuhr').click()
        self.assertTrue(haupt.is_disabled())
        time.sleep(0.4)
        pg.locator('.ge-stopp').click()
        self.assertEqual(haupt.inner_text(), 'Speichern und in die Akte')
        self.assertIn('Neu: Aufstehen und Gehen. Alles andere geprüft wie am', pg.locator('.ge-haupt p').inner_text())
        self.assertIn('heute gemessen', pg.locator('[data-ge=mobil] .ge-marke').inner_text())
        pg.locator('[data-ge=alltag]').get_by_role('button', name='Ändern').click()
        pg.locator('[data-ge-feld=treppe] .ge-opt').nth(2).click()
        self.assertTrue(haupt.is_visible())
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), 390)
        haupt.click()
        e = self.eintraege(6)
        self.assertIn('heute gemessen', e[0]['text'])
        self.assertIn('Verändert: Treppe mit Hilfe → nein', e[0]['text'])
        self.assertIn('heute nicht neu gezeichnet, bestätigt wie am', e[0]['text'])
        self.assertEqual(self.fehler, [])

    def test_erstes_mal(self):
        """Ohne früheres Assessment gibt es den Knopf nicht; ausgefüllt wird normal, der nächste Schritt steht am Handy unten."""
        pg = self.aus_der_akte('5104', 'Otto', 'Beispiel', frueher=False, breite=390, hoehe=800)
        self.assertEqual(pg.locator('.ge-haupt').count(), 0)
        unten = pg.locator('.ge-leiste button')
        self.assertEqual((unten.inner_text(), unten.is_disabled()), ('Noch 3 offen', True))
        self.assertEqual(pg.locator('.ge-opt[aria-pressed=true]').count(), 0)
        pg.locator('[data-ge=alltag]').get_by_role('button', name='Ausfüllen').click()
        for z in pg.locator('[data-ge=alltag] .ge-zeile').all():
            z.locator('.ge-opt').first.click()
        pg.locator('[data-ge=mobil]').get_by_role('button', name='Von Hand').click()
        pg.locator('.ge-sek input').fill('9,5')
        pg.locator('[data-ge-feld=stuerze] .ge-opt').first.click()
        pg.locator('[data-ge-feld=uhr]').get_by_role('button', name='nicht möglich').click()
        pg.locator('[data-ge-grund=uhr] .vg-chip').first.click()
        self.assertEqual(unten.inner_text(), 'Speichern und in die Akte')
        unten.click()
        e = self.eintraege(6)
        self.assertIn('Barthel-Index): 100 von 100', e[0]['text'])
        self.assertIn('9,5 s, heute gemessen', e[0]['text'])
        self.assertIn('nicht möglich (sieht schlecht)', e[0]['text'])
        self.assertEqual(self.fehler, [])


if __name__ == '__main__':
    unittest.main()
