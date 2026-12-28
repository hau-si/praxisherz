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
import zoneinfo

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
if ($frueher === "1") { $alt = strtotime("-200 days 12:00");   // mittags: derselbe Tag in jeder Zeitzone, auch über die Zeitumstellung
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


def heute_hier():
    """Heute in deutscher Zeit, wie die Vorschau; sonst ist zwischen 23 und 24 Uhr UTC ein anderer Tag."""
    return datetime.datetime.now(zoneinfo.ZoneInfo('Europe/Berlin')).date()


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
        lauf = subprocess.run(befehl, cwd=ROOT, capture_output=True, text=True)
        self.assertEqual(lauf.returncode, 0, lauf.stdout[-800:] + lauf.stderr[-800:])
        code = lauf.stdout
        if pg is None:
            pg = self.browser.new_page(viewport={'width': breite, 'height': hoehe}, timezone_id='Europe/Berlin')
            self.addCleanup(pg.close)
            self.fehler = []
            pg.set_default_timeout(8000)
            pg.on('pageerror', lambda e: self.fehler.append(str(e)))
            pg.on('console', lambda m: self.fehler.append(m.text) if m.type == 'error' and 'Content Security' in m.text else None)
        pg.goto(f'http://127.0.0.1:{self.ports["module"]}/fragebogen/#launch={code}&m=fragebogen')
        pg.locator('.ge-ziffer .ge-regeln').wait_for()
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

    def gespeichert(self):
        """Zahl der gespeicherten Assessments aller Patienten."""
        db = sqlite3.connect(glob.glob(f'{self.tmp}/module/fragebogen/*.db')[0])
        try:
            return db.execute('SELECT COUNT(*) FROM score_ergebnisse').fetchone()[0]
        finally:
            db.close()

    def test_ein_klick(self):
        pg = self.aus_der_akte('5101', 'Max', 'Mustermann')
        tag = (heute_hier() - datetime.timedelta(days=200)).strftime('%d.%m.%Y')
        haupt = pg.locator('.ge-haupt button')
        self.assertEqual(haupt.inner_text(), 'Heute geprüft, alles unverändert')
        satz = pg.locator('.ge-haupt p').inner_text()
        for teil in ('Barthel 85', '14 s', 'Uhrentest 3', f'keine neuen Stürze seit {tag}'):
            self.assertIn(teil, satz)
        self.assertEqual(pg.locator('.ge-marke').all_inner_texts(), [f'vom {tag}'] * 3)
        self.assertEqual(pg.locator('.ge-sek input').input_value(), '14')
        self.assertIn('davor 1', pg.locator('[data-ge-feld=stuerze]').inner_text())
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
        pg.locator('[data-ge-feld=uhr] .ge-stufen .ge-opt').nth(2).click()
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
        pg.locator('[data-ge-feld=uhr] .ge-stufen .ge-opt').nth(2).click()
        self.assertEqual(pg.locator('.ge-opt[aria-checked=true]').count(), 13)
        self.aus_der_akte('5111', 'Dora', 'Beispiel', frueher=False, pg=pg)
        self.assertEqual(pg.locator('.ge-opt[aria-checked=true]').count(), 13, 'nur die Vorauswahl')
        self.assertEqual(pg.locator('[data-ge-feld=uhr] [aria-checked=true] b').inner_text(), '1–2')
        self.assertEqual(self.fehler, [])

    def test_breiten(self):
        """In jeder Breite steht jeder Knopf ganz da, nichts läuft über den Rand."""
        pg = self.aus_der_akte('5105', 'Mia', 'Beispiel', breite=1720)
        pg.locator('.ge-sek input').fill('102,5')
        pg.locator('[data-ge-feld=gehen] .ge-opt').nth(3).click()
        for breite in (1720, 1440, 1366, 1361, 1280, 1261, 1181, 1001, 820, 390):
            pg.set_viewport_size({'width': breite, 'height': 900})
            if breite == 390:
                pg.locator('[data-ge-feld=gehen] .ge-wert').click()
            zu_breit = pg.evaluate("""[...document.querySelectorAll('.ge button, .ge button > span, .ge td, .ge .card, .ge-zeile, .ge-messen')]
                .filter(b => b.offsetWidth && !b.classList.contains('ge-fragen') && b.scrollWidth > b.clientWidth + 1).map(b => b.className + ': ' + b.textContent.slice(0, 40))""")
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
        # Mit „geht nicht“ gespeichert und zurückgenommen: Grund und Knopf stehen wieder so da
        pg.locator('[data-ge-feld=uhr] .ge-nm').click()
        pg.locator('[data-ge-grund=uhr] .vg-chip').first.click()
        haupt.click()
        pg.locator('.zieh-meldung button').click()
        haupt.wait_for()
        self.assertEqual(pg.locator('[data-ge-feld=uhr] .ge-nm').get_attribute('aria-pressed'), 'true')
        self.assertEqual(pg.locator('[data-ge-grund=uhr] .vg-chip.on').inner_text(), 'sieht schlecht')
        pg.locator('[data-ge-feld=uhr] .ge-alt').click()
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
        self.assertEqual(json.loads(anfrage.value.post_data)['fuer'], {'name': 'Paul Beispiel', 'geburtsdatum': '1943-04-01', 'tag': heute_hier().isoformat()})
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

    def test_ohne_rollen(self):
        """PC: Hauptknopf, alle zehn Alltagszeilen, Gehzeit, Stürze, Uhrentest, Vergleich und Ziffer stehen ohne Rollen da, auch mit der Zeile „noch nicht in der Akte“."""
        pg = self.aus_der_akte('5112', 'Nora', 'Beispiel')
        pg.route('**/scores/api', lambda r: r.abort() if '"geri-ablegen"' in (r.request.post_data or '') else r.continue_())
        for liegt in (False, True):
            if liegt:       # gestern gespeichert, in T2med nicht angekommen: eine Zeile mehr
                pg.locator('.ge-haupt button').click()
                pg.get_by_text('gespeichert, aber noch nicht in der Akte').wait_for()
                with sqlite3.connect(glob.glob(f'{self.tmp}/module/fragebogen/*.db')[0]) as db:
                    db.execute('UPDATE score_ergebnisse SET zeit = zeit - 86400')
                db.close()
                pg = self.aus_der_akte('5112', 'Nora', 'Beispiel', frueher=False)
                self.assertTrue(pg.locator('.ge-liegt').is_visible())
            for breite, hoehe in ((1440, 900), (1366, 768)):
                pg.set_viewport_size({'width': breite, 'height': hoehe})
                for geaendert in (False, True):
                    if geaendert:
                        pg.locator('.ge-sek input').fill('16')
                        pg.locator('[data-ge-feld=treppe] .ge-opt').nth(2).click()
                    else:
                        pg.locator('.ge-sek input').fill('14')
                    self.assertTrue(pg.locator('aside.side').is_visible())
                    for ziel, anzahl in (('.patient-karte', 1), ('.ge-haupt button', 1), ('.ge-b-alltag .ge-zeile', 10), ('.ge-messen', 3),
                                         ('.ge-vergleich', 1), ('.ge-ziffer', 1), ('.ge-legende', 1)):
                        orte = pg.locator(ziel)
                        self.assertEqual(orte.count(), anzahl, ziel)
                        unten = max(o.bounding_box()['y'] + o.bounding_box()['height'] for o in orte.all())
                        self.assertLessEqual(unten, hoehe, f'{ziel} bei {breite}x{hoehe}, liegt={liegt}')
                    self.assertEqual(pg.evaluate('window.scrollY'), 0)
                    self.assertFalse(pg.locator('.sc-spalte').is_visible(), 'Liste der Scores ist weg')
                    self.assertEqual(pg.evaluate("document.querySelector('.ge-b-alltag').scrollWidth > document.querySelector('.ge-b-alltag').clientWidth"), False)
        # Rückweg zur Liste der Scores
        self.assertEqual(pg.locator('.seitenkopf h1').inner_text(), 'Geri-Assessment')
        pg.get_by_role('button', name='‹ Alle Scores').click()
        self.assertTrue(pg.locator('.sc-spalte').is_visible())
        self.assertEqual(pg.locator('.seitenkopf h1').inner_text(), 'Scores')
        self.assertEqual(self.fehler, [])

    # Texte im Geri-Assessment mit einem Kontrast unter 4,5 : 1 (gesperrte Knöpfe zählen nicht)
    KONTRAST = r"""() => {
      const zahl = f => f.match(/[\d.]+/g).map(Number);
      const licht = f => { const [r, g, b] = f.map(x => { x /= 255; return x <= .03928 ? x / 12.92 : ((x + .055) / 1.055) ** 2.4; }); return .2126 * r + .7152 * g + .0722 * b; };
      const grund = e => { for (; e; e = e.parentElement) { const z = zahl(getComputedStyle(e).backgroundColor); if (z.length < 4 || z[3] === 1) return z; }
        return [255, 255, 255]; };
      return [...document.querySelectorAll('.ge *')]
        .filter(e => e.offsetWidth && !e.closest(':disabled') && getComputedStyle(e).visibility === 'visible')
        .filter(e => [...e.childNodes].some(n => n.nodeType === 3 && n.data.trim()))
        .map(e => { const a = licht(zahl(getComputedStyle(e).color)), b = licht(grund(e));
          return [(Math.max(a, b) + .05) / (Math.min(a, b) + .05), e.className + ': ' + e.textContent.slice(0, 30)]; })
        .filter(x => x[0] < 4.5); }"""

    def test_farbe_folgt_der_spalte(self):
        """Grün, gelb, rot nach der Spalte (nie nach Punkten), nur an der gewählten Antwort; heute Geändertes zusätzlich mit Rahmen; Text überall gut lesbar."""
        pg = self.aus_der_akte('5113', 'Ida', 'Beispiel')
        farbe = "e => getComputedStyle(e).backgroundColor"
        gruen, gelb, rot, blass = 'rgb(191, 224, 210)', 'rgb(236, 210, 138)', 'rgb(243, 201, 195)', 'rgb(241, 245, 244)'
        self.assertEqual(pg.locator('.ge-spalte').all_inner_texts(), ['geht', 'mit Hilfe', 'geht nicht'])
        self.assertEqual(pg.locator('.ge-gruppe').all_inner_texts(), ['Körperpflege und Essen', 'Bewegung', 'Blase und Darm'])
        baden = pg.locator('[data-ge-feld=baden]')
        self.assertEqual(baden.locator('.ge-punkte').inner_text(), '0')
        self.assertEqual(baden.locator('.ge-opt.an').evaluate(farbe), gelb, 'Baden mit Hilfe: 0 Punkte und trotzdem gelb')
        soll = {'umsetzen': [gruen, gelb, gelb, rot], 'gehen': [gruen, gelb, gelb, rot], 'waschen': [gruen, gelb], 'baden': [gruen, gelb]}
        kopf = [k.bounding_box()['x'] for k in pg.locator('.ge-spalte').all()]
        for z in pg.locator('.ge-zeile').all():
            feld, knoepfe = z.get_attribute('data-ge-feld'), z.locator('.ge-opt')
            for n, f in enumerate(soll.get(feld, [gruen, gelb, rot])):
                knoepfe.nth(n).click()
                self.assertEqual([k.evaluate(farbe) for k in knoepfe.all()], [f if i == n else blass for i in range(knoepfe.count())], feld)
                self.assertEqual([k.get_attribute('aria-checked') for k in knoepfe.all()], ['true' if i == n else 'false' for i in range(knoepfe.count())])
                x = knoepfe.nth(n).bounding_box()['x']
                spalte = [gruen, gelb, rot].index(f)
                self.assertGreaterEqual(x, kopf[spalte] - 1, 'steht unter ihrem Spaltenkopf')
                self.assertTrue(spalte == 2 or x < kopf[spalte + 1])
            self.assertEqual(pg.evaluate(self.KONTRAST), [])
        ring = "e => getComputedStyle(e).boxShadow !== 'none'"
        treppe = pg.locator('[data-ge-feld=treppe]')
        self.assertTrue(treppe.locator('.ge-opt').nth(2).evaluate(ring))
        self.assertEqual(treppe.locator('.ge-punkte').inner_text(), '5 → 0')
        self.assertTrue(pg.locator('.ge-legende').is_visible())
        treppe.locator('.ge-opt').nth(1).click()                 # wieder wie zuletzt: kein Rahmen, kein Pfeil
        self.assertFalse(treppe.locator('.ge-opt').nth(1).evaluate(ring))
        self.assertEqual(treppe.locator('.ge-punkte').inner_text(), '5')
        treppe.locator('.ge-opt').nth(1).press('ArrowLeft')     # Pfeiltasten wechseln die Antwort
        self.assertEqual(treppe.locator('.ge-opt').nth(0).get_attribute('aria-checked'), 'true')
        self.assertEqual(pg.evaluate('document.activeElement.textContent'), 'selbständig')
        self.assertEqual(self.fehler, [])

    def test_anleitung(self):
        """„?“: ein Klick auf, Esc, Klick daneben, X oder noch ein Klick zu; Gehzeit und Uhrentest bleiben daneben bedienbar; am Handy im Fluss der Seite."""
        pg = self.aus_der_akte('5114', 'Karl', 'Beispiel', breite=1366, hoehe=768)
        feld = pg.locator('.ge-hilfe')
        for wo, texte in (('.ge-b-alltag .ge-kopf', ('wirklich tut', 'mindestens 50 m', '80 bis 95')),
                          ('[data-ge-feld=tug]', ('Vorbereiten', 'Stehen Sie auf', 'unter 10 s', 'ab 30 s')),
                          ('[data-ge-feld=uhr]', ('10 nach 11', 'Ab 3: auffällig', 'Shulman 1993'))):
            frage = pg.locator(f'{wo} .hilfe-knopf')
            self.assertEqual(frage.get_attribute('aria-expanded'), 'false')
            frage.click()
            self.assertEqual((frage.get_attribute('aria-expanded'), feld.count()), ('true', 1))
            for t in texte:
                self.assertIn(t, feld.inner_text())
            self.assertTrue(pg.evaluate("document.activeElement.classList.contains('ge-hilfe')"), 'Fokus im Feld')
            self.assertEqual(pg.evaluate(self.KONTRAST), [])
            b = feld.bounding_box()
            self.assertLessEqual(b['y'] + b['height'], 768)
            karte = pg.locator('.ge-b-alltag' if 'alltag' in wo else '.ge-rechts').bounding_box()
            self.assertTrue(b['x'] >= karte['x'] + karte['width'] - 1 or b['x'] + b['width'] <= karte['x'] + 1, 'verdeckt die eigene Karte nicht')
            pg.keyboard.press('Escape')
            self.assertEqual((feld.count(), frage.get_attribute('aria-expanded')), (0, 'false'))
            self.assertTrue(frage.evaluate('e => e === document.activeElement'), 'Fokus zurück am „?“')
            frage.click()
            frage.click()
            self.assertEqual(feld.count(), 0)
            frage.click()
            feld.get_by_role('button', name='Anleitung schließen').click()
            self.assertEqual(feld.count(), 0)
            frage.click()
            pg.locator('.ge-vergleich h2' if 'alltag' not in wo else '.ge-b-alltag h2').click()
            self.assertEqual(feld.count(), 0, 'Klick daneben')
        self.assertEqual(pg.locator('.ge-haupt button').inner_text(), 'Heute geprüft, alles unverändert')
        pg.set_viewport_size({'width': 390, 'height': 800})
        pg.locator('[data-ge-feld=tug] .hilfe-knopf').click()
        self.assertTrue(feld.get_by_text('Gehzeit (Timed Up & Go)').is_visible())
        self.assertGreaterEqual(feld.get_by_role('button', name='Anleitung schließen').bounding_box()['height'], 40)
        unten = pg.locator('[data-ge-feld=stuerze]').bounding_box()
        b = feld.bounding_box()
        self.assertTrue(pg.locator('[data-ge-feld=tug]').bounding_box()['y'] < b['y'] and b['y'] + b['height'] <= unten['y'] + 1, 'am Handy zwischen den Zeilen, verdeckt nichts')
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), 390)
        self.assertEqual(self.fehler, [])

    def test_kein_wert_geht_verloren(self):
        """Verdrückt: Noch ein Klick auf „geht nicht“ und der Wert daneben holen genau das zurück, was dasteht, auch wenn heute schon gespeichert ist."""
        pg = self.aus_der_akte('5117', 'Rosa', 'Beispiel')
        haupt, satz = pg.locator('.ge-haupt button'), pg.locator('.ge-haupt p')
        sek, geht_nicht, alt = pg.locator('.ge-sek input'), pg.locator('[data-ge-feld=tug] .ge-nm'), pg.locator('[data-ge-feld=tug] .ge-alt')
        geht_nicht.click()
        self.assertEqual((sek.input_value(), satz.inner_text(), haupt.is_disabled()), ('', 'Noch offen: Gehzeit (Grund).', True))
        geht_nicht.click()
        self.assertEqual((sek.input_value(), haupt.inner_text()), ('14', 'Heute geprüft, alles unverändert'), 'Wert vom letzten Mal wieder da und nicht „heute gemessen“')
        sek.fill('16,5')
        geht_nicht.click()
        geht_nicht.click()
        self.assertEqual(sek.input_value(), '16,5', 'heute Gemessenes wieder da')
        self.assertIn('Neu: Gehzeit.', satz.inner_text())
        uhr = pg.locator('[data-ge-feld=uhr]')
        uhr.locator('.ge-nm').click()
        uhr.locator('.ge-nm').click()
        self.assertEqual(uhr.locator('[aria-checked=true] b').inner_text(), '3–4')
        # Stürze: Der Klick auf „davor 1“ stellt „keine neuen“ wieder her und sagt das auch
        stuerze = pg.locator('[data-ge-feld=stuerze]')
        stuerze.locator('.ge-opt').nth(2).click()
        self.assertRegex(stuerze.locator('.ge-alt').get_attribute('title'), r'^Wieder: keine neuen Stürze seit \d')
        stuerze.locator('.ge-alt').click()
        self.assertEqual(stuerze.locator('[aria-checked=true]').inner_text(), 'keine')
        self.assertIn('seitdem keine neuen Stürze', satz.inner_text())
        # Heute mit 16,5 s in der Akte: „vorher 14 s“ bringt 14 s, nicht 16,5 s, und zwar als bestätigt statt gemessen
        haupt.click()
        self.assertIn('16,5 s, heute gemessen', self.eintraege(6)[0]['text'])
        pg.get_by_text('in die Akte geschrieben').wait_for()
        pg.locator('#sc-geri-zeile button').click()
        self.assertEqual((sek.input_value(), alt.inner_text()), ('16,5', 'vorher 14 s'))
        alt.click()
        self.assertEqual((sek.input_value(), haupt.inner_text()), ('14', 'Korrektur in die Akte'))
        for f in glob.glob(f'{self.ausgang}/*'):
            os.unlink(f)
        haupt.click()
        text = self.eintraege(6)[0]['text']
        self.assertIn('Korrektur', text)
        self.assertRegex(text, r'14 s\b')
        self.assertNotIn('heute gemessen', text)
        self.assertEqual(self.fehler, [])

    def test_tastatur_und_vorleser(self):
        """Strg+S ist der eine Knopf (nie „Nur speichern“); Gruppen heißen wie ihre Zeile; am schmalen Fenster bleibt die Zeile bei Pfeiltasten offen."""
        pg = self.aus_der_akte('5118', 'Hugo', 'Beispiel')
        for n in ('Essen', 'Bett – Stuhl', 'Neue Stürze', 'Uhrentest'):
            self.assertEqual(pg.get_by_role('radiogroup', name=n, exact=True).count(), 1, n)
        self.assertEqual(pg.locator('.ge [role=radiogroup]').count(), 13)
        for g in pg.locator('.ge [role=radiogroup]').all():
            self.assertEqual(g.locator('[role=radio][tabindex="0"]').count(), 1, 'ein Halt je Gruppe')
        pg.set_viewport_size({'width': 390, 'height': 844})
        treppe = pg.locator('[data-ge-feld=treppe]')
        pg.get_by_role('button', name='Treppe mit Hilfe', exact=True).click()
        pg.keyboard.press('ArrowRight')
        self.assertEqual((treppe.locator('.ge-opt:visible').count(), pg.evaluate('document.activeElement.textContent')), (3, 'nicht möglich'))
        pg.keyboard.press('ArrowLeft')
        pg.keyboard.press('Enter')
        self.assertEqual(treppe.locator('.ge-opt:visible').count(), 0)
        self.assertEqual(pg.locator('.ge-haupt button').inner_text(), 'Heute geprüft, alles unverändert')
        pg.set_viewport_size({'width': 1440, 'height': 900})
        with pg.expect_request(lambda r: '"geri-speichern"' in (r.post_data or '')) as anfrage:
            pg.keyboard.press('Control+s')
        self.assertTrue(json.loads(anfrage.value.post_data)['akte'], 'Strg+S speichert mit Akteneintrag')
        self.assertEqual(self.fehler, [])

    def test_alte_antwort_beim_naechsten(self):
        """Kommt die Rechnung zum vorigen Patienten erst nach dem Wechsel an, steht sie nicht beim nächsten."""
        pg = self.aus_der_akte('5119', 'Emil', 'Beispiel')
        offen = []

        def spaet(r):
            d = json.loads(r.request.post_data or '{}')
            if d.get('aktion') == 'geri-rechnen' and d['antworten'].get('uhr_stufe') == 5:
                offen.append(r)       # bleibt liegen, bis die nächste Eingabe da ist
            else:
                r.continue_()
        pg.route('**/scores/api', spaet)
        uhr = pg.locator('[data-ge-feld=uhr] .ge-stufen .ge-opt')
        uhr.nth(2).click()
        while not offen:
            pg.wait_for_timeout(50)
        antwort = offen[0].fetch()
        pg.evaluate("""() => { window.gesehen = []; new MutationObserver(() => window.gesehen.push(document.querySelector('.ge-tabelle tr:last-child td:last-child').textContent))
            .observe(document.querySelector('.ge-vergleich > div'), {childList: true}); }""")
        uhr.nth(0).click()
        pg.evaluate('window.gesehen = []')
        offen[0].fulfill(response=antwort)
        pg.wait_for_timeout(600)
        gesehen = pg.evaluate('window.gesehen')
        self.assertTrue(gesehen and all(g.startswith('1 bis 2') for g in gesehen), gesehen)
        self.assertEqual(self.fehler, [])

    def test_stufen(self):
        """Gehzeit und Uhrentest nur als Stufe antippen: grün, gelb, rot; beim nächsten Mal steht oben, woher die Auswahl kommt."""
        pg = self.aus_der_akte('5177', 'Olga', 'Beispiel')
        self.assertRegex(pg.locator('.ge-anlass:visible').inner_text(), r'^Vorbelegt vom \d\d\.\d\d\.\d{4}$')
        gruen, gelb, rot = 'rgb(191, 224, 210)', 'rgb(236, 210, 138)', 'rgb(243, 201, 195)'
        for feld, farben in (('tug', (gruen, gruen, gelb, rot)), ('uhr', (gruen, gelb, rot))):
            opt = pg.locator(f'[data-ge-feld={feld}] .ge-stufen .ge-opt')
            self.assertEqual(opt.count(), len(farben))
            for n, farbe in enumerate(farben):
                opt.nth(n).click()
                self.assertEqual(opt.nth(n).evaluate('e => getComputedStyle(e).backgroundColor'), farbe, (feld, n))
                self.assertEqual(pg.locator(f'[data-ge-feld={feld}] [aria-checked=true]').count(), 1)
        self.assertEqual(pg.locator('.ge-sek input').input_value(), '')
        pg.locator('.ge-haupt button').click()
        pg.get_by_text('in die Akte geschrieben').wait_for()
        text = next(e['text'] for e in self.eintraege() if e['patient']['nummer'] == '5177')
        self.assertIn('ab 30 s, heute erhoben', text)
        self.assertIn('Uhrentest (Shulman, 1 bis 6): 5 bis 6', text)
        self.assertEqual(self.fehler, [])

    def test_aufruf_abgelaufen(self):
        """Der Aufruf aus T2med läuft ab, während die Seite offen ist: nichts gespeichert, klare Meldung; nach dem neuen Klick in T2med ist die Eingabe noch da."""
        pg = self.aus_der_akte('5120', 'Vera', 'Beispiel', weg='fhir')
        pg.locator('.ge-sek input').fill('21')
        with sqlite3.connect(glob.glob(f'{self.tmp}/module/fragebogen/*.db')[0]) as db:
            db.execute("UPDATE kontexte SET bis = 1000 WHERE kontext = 'ctx-5120'")
        db.close()
        db_zahl = self.gespeichert()
        pg.locator('.ge-haupt button').click()
        pg.get_by_text('nicht mehr geöffnet').first.wait_for()
        self.assertEqual((pg.locator('.ge-sek input').input_value(), pg.locator('.ge-haupt button').is_disabled()), ('21', False))
        self.assertEqual(self.gespeichert(), db_zahl)
        self.aus_der_akte('5120', 'Vera', 'Beispiel', frueher=False, weg='fhir', pg=pg)
        self.assertEqual(pg.locator('.ge-sek input').input_value(), '21')
        self.assertIn('Neu: Gehzeit.', pg.locator('.ge-haupt p').inner_text())
        self.assertEqual(self.fehler, [])

    def test_vorlage_drucken(self):
        """Uhrentest: mit Praxisdrucker geht das Blatt gleich hinaus, sonst öffnet es sich als PDF; nichts vom Patienten in der Adresse."""
        pg = self.aus_der_akte('5115', 'Lotte', 'Beispiel')
        with pg.context.expect_page() as neu, pg.context.expect_event('request', lambda r: 'uhrentest' in r.url) as anfrage:
            pg.locator('[data-ge=uhr]').get_by_role('button', name='Vorlage für den Uhrentest drucken').click()
        self.addCleanup(neu.value.close)
        self.assertEqual((anfrage.value.method, anfrage.value.url.split('/fragebogen/')[1]), ('POST', 'scores/uhrentest.pdf'))
        self.assertEqual(anfrage.value.response().status, 200)
        self.assertIn('application/pdf', anfrage.value.response().headers['content-type'])
        self.assertEqual(pg.locator('.ge-haupt button').inner_text(), 'Heute geprüft, alles unverändert')

        def mit_drucker(r):
            a = r.fetch()
            r.fulfill(response=a, body=a.text().replace('"drucker":false', '"drucker":true'))
        auftraege = []

        def drucken(r):
            d = json.loads(r.request.post_data or '{}')
            if d.get('aktion') != 'geri-vorlage':
                return r.continue_()
            auftraege.append(d)
            if len(auftraege) == 1:
                return r.fulfill(status=200, content_type='application/json', body='{"ok":true}')
            return r.fulfill(status=422, content_type='application/json', body='{"error":"Drucken nicht möglich: Papier fehlt."}')
        pg.route('**/scores?geri=1', mit_drucker)
        pg.route('**/scores/api', drucken)
        self.aus_der_akte('5116', 'Moritz', 'Beispiel', pg=pg)
        pg.locator('[data-ge-feld=uhr] .hilfe-knopf').click()
        pg.locator('.ge-hilfe').get_by_role('button', name='Vorlage drucken').dblclick()
        pg.get_by_text('wird gedruckt').wait_for()
        self.assertEqual([a['fuer'] for a in auftraege], [{'name': 'Moritz Beispiel', 'geburtsdatum': '1943-04-01'}], 'Doppelklick: ein Blatt')
        pg.locator('.ge-hilfe').get_by_role('button', name='Vorlage drucken').click()
        pg.get_by_text('Papier fehlt. Noch ein Klick öffnet die Vorlage als PDF.').wait_for()
        with pg.context.expect_page() as neu:
            pg.locator('.ge-hilfe').get_by_role('button', name='Vorlage drucken').click()
        neu.value.close()
        self.assertEqual(self.fehler, [])

    def tippflaechen(self, pg):
        """Alles Antippbare ist am Handy mindestens 40 px hoch (beim „?“ zählt die vergrößerte Tippfläche)."""
        zu_klein = pg.evaluate("""[...document.querySelectorAll('.ge button, .ge input[type=text], .ge summary, .ge label.fb-check, .sc-alle')]
            .filter(b => b.offsetWidth && !b.disabled)
            .map(b => [b.classList.contains('ge-fragen') ? parseFloat(getComputedStyle(b, '::after').height) : b.offsetHeight, b.className + ': ' + b.textContent])
            .filter(x => x[0] < 40)""")
        self.assertEqual(zu_klein, [])
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), 390)

    def test_aendern_am_handy(self):
        pg = self.aus_der_akte('5103', 'Berta', 'Beispiel', breite=390, hoehe=800)
        haupt, leiste = pg.locator('.ge-haupt button'), pg.locator('.ge-haupt')
        self.tippflaechen(pg)
        self.assertGreaterEqual(haupt.bounding_box()['height'], 48)
        unten = leiste.bounding_box()
        self.assertLessEqual(abs(unten['y'] + unten['height'] - pg.locator('.mnav').bounding_box()['y']), 1, 'fest über der Leiste von Praxisherz')
        self.assertEqual(pg.locator('.ge-b-alltag .ge-opt:visible').count(), 0, 'je Zeile nur der Wert')
        self.assertEqual(pg.locator('[data-ge-feld=baden] .ge-wert').inner_text(), 'braucht Hilfe')
        pg.evaluate('window.scrollTo(0, document.documentElement.scrollHeight)')
        letzte = pg.locator('.ge-nur').bounding_box()
        self.assertLessEqual(letzte['y'] + letzte['height'], leiste.bounding_box()['y'], 'der feste Knopf verdeckt am Ende nichts')
        pg.locator('.ge-stopp').click()
        self.assertTrue(haupt.is_disabled())
        time.sleep(0.4)
        pg.locator('.ge-stopp').click()
        self.assertEqual(haupt.inner_text(), 'Speichern und in die Akte')
        self.assertIn('Neu: Gehzeit. Alles andere geprüft wie am', pg.locator('.ge-haupt p').inner_text())
        self.assertIn('vorher 14 s', pg.locator('[data-ge-feld=tug]').inner_text())
        # Antippen klappt die Antworten an dieser Stelle auf, die Auswahl schließt sie wieder
        treppe = pg.locator('[data-ge-feld=treppe]')
        treppe.locator('.ge-wert').click()
        self.assertEqual((treppe.locator('.ge-opt:visible').count(), treppe.locator('.ge-wert').get_attribute('aria-expanded')), (3, 'true'))
        self.assertGreater(treppe.locator('.ge-opt').first.bounding_box()['y'], treppe.locator('.ge-wert').bounding_box()['y'])
        self.tippflaechen(pg)
        treppe.locator('.ge-opt').nth(2).click()
        self.assertEqual((treppe.locator('.ge-opt:visible').count(), treppe.locator('.ge-wert').inner_text()), (0, 'nicht möglich'))
        self.assertTrue(treppe.locator('.ge-wert').evaluate('e => e === document.activeElement'))
        pg.locator('[data-ge-feld=uhr] .ge-nm').click()
        self.tippflaechen(pg)
        for x in pg.locator('[data-ge-grund=uhr] button, [data-ge-grund=uhr] input').all():
            b = x.bounding_box()
            self.assertTrue(b['x'] >= 0 and b['x'] + b['width'] <= 390, 'alle Gründe und das eigene Feld ohne Wischen da')
        self.assertEqual(pg.evaluate(self.KONTRAST), [])
        pg.locator('[data-ge-feld=uhr] .ge-alt').click()         # doch wieder wie zuletzt
        self.assertEqual(pg.locator('[data-ge-feld=uhr] [aria-checked=true] b').inner_text(), '3–4')
        haupt.click()
        e = self.eintraege(6)
        self.assertIn('heute gemessen', e[0]['text'])
        self.assertIn('Verändert: Treppe mit Hilfe → nein', e[0]['text'])
        self.assertIn('heute nicht neu gezeichnet, bestätigt wie am', e[0]['text'])
        self.assertEqual(self.fehler, [])

    def test_erstes_mal(self):
        """Ohne früheres Assessment heißt der Knopf nie „Heute geprüft“; am Handy stehen alle Antworten gleich offen da."""
        pg = self.aus_der_akte('5104', 'Otto', 'Beispiel', frueher=False, breite=390, hoehe=800)
        haupt = pg.locator('.ge-haupt button')
        self.assertEqual((haupt.inner_text(), haupt.is_disabled()), ('Speichern und in die Akte', False))
        self.assertEqual(pg.locator('.ge-haupt p').inner_text(), 'Alles normal vorausgewählt: Barthel 100, Gehzeit unter 10 s, keine Stürze, Uhrentest 1–2. Bitte kurz prüfen.')
        self.assertEqual(pg.locator('.ge-opt[aria-checked=true]').count(), 13)
        self.assertEqual(pg.locator('.ge-anlass:visible').inner_text(), 'Erstes Assessment')
        self.assertEqual(pg.locator('.ge-alt:visible').count(), 0)
        self.tippflaechen(pg)
        self.assertEqual(pg.locator('.ge-b-alltag .ge-opt:visible').count(), 0)
        pg.locator('.ge-sek input').fill('9,5')
        self.assertIn('unter 10 s', pg.locator('[data-ge-feld=tug] [aria-checked=true]').inner_text())
        pg.locator('[data-ge-feld=uhr]').get_by_role('button', name='geht nicht').click()
        self.assertEqual(pg.locator('.ge-haupt p').inner_text(), 'Noch offen: Uhrentest (Grund).')
        pg.locator('[data-ge-grund=uhr] .vg-chip').first.click()
        self.assertFalse(haupt.is_disabled())
        self.assertEqual(pg.locator('.ge-haupt p').inner_text(), 'Vorausgewählt: Barthel 100, keine Stürze. Bitte kurz prüfen.')
        haupt.click()
        e = self.eintraege(6)
        self.assertIn('Barthel-Index): 100 von 100', e[0]['text'])
        self.assertIn('9,5 s, heute gemessen', e[0]['text'])
        self.assertIn('nicht möglich (sieht schlecht)', e[0]['text'])
        self.assertEqual(self.fehler, [])


if __name__ == '__main__':
    unittest.main()
