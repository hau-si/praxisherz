"""Kalender: „Worum geht es?“ wählt Terminart, Dauer und Fragebogen; Antworten und Warnzeichen am Termin; KI-Suche mit Wartezeit und „Überspringen“ (nachgestellt).
Vorschau (scripts/modul-vorschau). BILDER=<Ordner> legt Bilder ab. Nur erfundene Daten; Dienstag, 12.01.2027, 10:02 Uhr."""
# ruff: noqa: E501  (PHP-Zeilen für die Vorschau)
import json
import os
import pathlib
import subprocess
import sys
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from test_kalender import JETZT, Kalender as Basis, ROOT  # noqa: E402

DATEN = r'''require "core/php/modul/Praxisherz.php"; require "modules/kalender/src/bootstrap.php";
use PraxisherzKalender\{Speicher, Terminarten, Terminbogen, Termine, Aktionen};
$d = $argv[1]; Speicher::$data = "$d/kalender"; Terminbogen::$austausch = "$d/austausch/fragebogen_kalender"; PraxisherzPatienten::$ordner = "$d/patienten"; PraxisherzPatienten::$meldungen = "$d/meldungen";
@mkdir("$d/austausch/fragebogen_kalender/antworten", 0770, true);
if (($argv[2] ?? "") === "antwort") {
    $z = Speicher::zeile("SELECT b.auftrag, t.kennung, t.tag FROM terminboegen b JOIN termine t ON t.id = b.termin");
    $pub = base64_decode(file_get_contents("$d/austausch/fragebogen_kalender/antwort-schluessel"));
    file_put_contents("$d/austausch/fragebogen_kalender/antworten/" . $z["auftrag"] . "-abcdef.json.enc", base64_encode(sodium_crypto_box_seal(json_encode(["format" => 1, "auftrag" => $z["auftrag"], "anliegen" => $z["kennung"], "stand" => "da", "zeit" => time(), "titel" => "Vorsorge vorbereiten", "warn" => ["Druck auf der Brust"], "zeilen" => [["frage" => "Rauchen", "text" => "nein"], ["frage" => "Beschwerden", "text" => "Druck auf der Brust", "hinweis" => true]]]), $pub)));
    echo $z["tag"];
    exit;
}
$k = new PraxisherzModul("kalender", ["PRAXISHERZ_BENUTZER" => "anna", "PRAXISHERZ_ROLLE" => "admin"], "$d/verbindungen", "$d/schluessel");
file_put_contents("$d/austausch/fragebogen_kalender/kurzboegen.json", json_encode(["format" => 1, "zeit" => time(), "schluessel" => base64_encode(sodium_crypto_box_publickey(sodium_crypto_box_keypair())), "boegen" => [["id" => 7, "titel" => "Vorsorge vorbereiten", "symbol" => "dokument", "ab" => 18]]]));
Terminarten::zeitenSpeichern($k, "akut", ["mo" => "10-11", "di" => "10-11", "mi" => "8-9", "do" => "10-11", "fr" => "10-11"]);
$art = Terminarten::speichern($k, "", ["name" => "Vorsorge", "dauer" => "20", "aktiv" => "1", "farbe" => "7", "symbol" => "labor", "hinweis" => ""]);
Terminarten::zeitenSpeichern($k, $art, array_fill_keys(["mo", "di", "mi", "do", "fr"], "8-10, 10:30-12"));
Aktionen::tun($k, ["aktion" => "anlass-speichern", "aktiv" => "1", "symbol" => "person", "pos" => "50", "name" => "Gesundheitsuntersuchung", "terminart" => $art, "dauer" => "40", "bogen" => "7", "woerter" => "Vorsorge, Checkup"], "anna", "Anna");
Aktionen::tun($k, ["aktion" => "anlass-ki", "anbieter" => "aaaaaaaa"], "anna", "Anna");
'''

LANGSAM = r'''(() => { const f = window.fetch; window.fetch = function (u) { const a = arguments;
    return /kalender\/patient$/.test(String(u)) ? new Promise((ja) => setTimeout(ja, 1500)).then(() => f.apply(window, a)) : f.apply(window, a); }; })()'''


class KalenderAnlass(Basis):
    @classmethod
    def php(cls, *mehr):
        return subprocess.run(['php', '-d', 'date.timezone=Europe/Berlin', '-r', DATEN, cls.tmp, *mehr], cwd=ROOT, env=dict(os.environ, PRAXISHERZ_KALENDER_JETZT=JETZT), check=True, stdout=subprocess.PIPE, text=True).stdout

    @classmethod
    def setUpClass(cls):
        super().setUpClass()
        f = pathlib.Path(cls.tmp) / 'verbindungen' / 'kalender.json'
        d = json.loads(f.read_text())
        d['ki'] = {'ausgang': cls.tmp + '/ki', 'anbieter': [{'id': 'aaaaaaaa', 'name': 'KI im Haus', 'art': 'lokal', 'extern': False, 'modell': 'm', 'bereit': True}]}
        f.write_text(json.dumps(d))
        cls.php()

    def bild(self, s, name):
        if os.environ.get('BILDER'):
            s.screenshot(path=f'{os.environ["BILDER"]}/{name}.png', full_page=True)

    def test_stichwort_bis_antworten(self):
        s = self.seite()
        s.add_init_script(LANGSAM)          # Auskunft zum Patienten kommt nach dem Klick auf „Termin vergeben“: Der Klick wartet auf die Nummer, sonst ginge kein Fragebogen hinaus
        s.goto(self.url + '/vergeben')
        feld = s.locator('#kal-worum')
        feld.fill('checkup')
        t = s.locator('.kal-suche-treffer a')
        self.assertIn('Vorsorge · 40 Min. · Fragebogen', t.first.inner_text())
        self.bild(s, 'suche-1400')
        feld.press('Enter')
        s.wait_for_url('**/vergeben?art=*&anlass=*')
        self.assertTrue(s.locator('#kal-form input[name="anliegen[]"]:checked, input[form=kal-form][name="anliegen[]"]:checked').count() == 1)
        self.waehlen(s, '[data-kal-patient]')
        self.assertTrue(s.locator('input[name=bogen]').is_checked())
        self.bild(s, 'vergeben-1400')
        self.assertEqual(s.locator('[data-kal-handy]:not([type=hidden])').input_value(), '')
        with s.expect_navigation():
            s.get_by_role('button', name='Termin vergeben', exact=False).last.click()
        s.locator('p.notice, .notice').first.wait_for()
        self.assertIn('Fragebogen', s.locator('main').inner_text())
        tag = self.php('antwort')
        s.goto(self.url + '/?tag=' + tag)
        s.locator('.kal-bogen-warn', has_text='Druck auf der Brust').wait_for()
        s.locator('.kal-bogen-da summary').click()
        self.bild(s, 'antworten-1400')
        h = self.seite(390, 844)
        h.goto(self.url + '/?tag=' + tag)
        h.locator('.kal-bogen-da summary').click()
        self.bild(h, 'antworten-390')
        self.assertLessEqual(h.evaluate('document.documentElement.scrollWidth'), 390)
        s.get_by_role('button', name='Gesehen').click()
        s.locator('.kal-bogen-warn').wait_for()
        self.assertEqual(s.get_by_role('button', name='Gesehen').count(), 0)
        self.assertEqual(self.fehler, [])
        # Er hat jetzt schon einen Termin: Der schnelle Klick vergibt keinen zweiten, sondern zeigt erst den Hinweis
        n = self.seite()
        n.add_init_script(LANGSAM)
        n.goto(self.url + '/vergeben')
        n.locator('#kal-worum').fill('checkup')
        n.locator('.kal-suche-treffer a').first.click()
        n.wait_for_url('**/vergeben?art=*&anlass=*')
        self.waehlen(n, '[data-kal-patient]')
        knopf = n.get_by_role('button', name='Termin vergeben', exact=False).last
        knopf.click()
        n.get_by_text('Noch nicht vergeben.').wait_for()
        self.assertIn('Hat schon einen Termin', n.locator('[data-kal-meldungen]').first.inner_text())
        self.assertNotIn('ok=', n.url)
        self.assertEqual(knopf.get_attribute('data-frage'), 'Zweiter Termin?')
        self.assertEqual(self.fehler, [])

    def test_ki_mit_wartezeit_und_ueberspringen(self):
        s = self.seite(390, 844)
        rufe = []

        def ki(r):
            rufe.append(r.request.post_data)
            fertig = len([x for x in rufe if 'stand' in x]) > 1 and 'zweimal' not in rufe[-1]
            a = {'job': '20270112-100200-abcdefabcdef'} if 'fragen' in rufe[-1] else ({'stand': 'fertig', 'ids': [self.id]} if fertig else {'stand': 'wartet'})
            r.fulfill(status=200, content_type='application/json', body=json.dumps(a))
        s.route('**/anlass-ki', ki)
        s.goto(self.url + '/vergeben')
        self.id = json.loads(s.locator('.kal-suche script').text_content())[-1]['id']
        s.locator('#kal-worum').fill('xyzzy etwas')
        self.assertEqual(rufe, [])          # ohne Klick fragt niemand die KI
        s.get_by_role('button', name='Mit KI suchen').click()
        s.locator('.kal-suche-wartet', has_text='noch höchstens').wait_for()
        self.bild(s, 'ki-390')
        self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth'), 390)
        s.locator('.kal-suche-aus', has_text='Vorschlag der KI, bitte prüfen').wait_for()
        rufe.clear()
        s.locator('#kal-worum').fill('xyzzy noch etwas')
        s.get_by_role('button', name='Mit KI suchen').click()
        s.get_by_role('button', name='Überspringen').click()
        s.locator('.kal-suche-aus', has_text='Bitte unten').wait_for()
        s.wait_for_timeout(300)
        self.assertTrue(any('schritt=weg' in x for x in rufe))
        self.assertEqual(self.fehler, [])


for n in dir(Basis):                        # nur die eigenen Tests, nicht noch einmal die geerbten
    if n.startswith('test_'):
        setattr(KalenderAnlass, n, None)
del Basis

if __name__ == '__main__':
    unittest.main()
