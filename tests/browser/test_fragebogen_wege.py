"""Wege im echten Browser: Wahl Gesetzlich | Privat | Patient fragen und Vertretung in der Zeile beim Schicken, Schutz „immer bei Privat“ und
„Für den Arzt hervorheben“ im Editor, „Patient fragen“ auf der Patientenseite. Nur erfundene Daten. Ohne Playwright übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_fragebogen_wege.py"""
import json
import os
import shutil
import subprocess
import sys
import unittest

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import test_fragebogen_karten as karten
from test_ablaeufe import ROOT, sync_playwright

BAUSTEINE = [
    {'id': 'grund', 'typ': 'text', 'frage': 'Weshalb kommen Sie zu uns?', 'pflicht': True},
    {'id': 'warn', 'typ': 'mehrfach', 'frage': 'Trifft etwas davon zu?', 'optionen': [{'text': 'Brustschmerz'}, {'text': 'Nichts davon'}]},
    {'id': 'beruf', 'typ': 'text', 'frage': 'Welchen Beruf üben Sie aus?', 'nur': {'vertretung': 'nein'}},
    {'id': 'strasse', 'typ': 'text', 'frage': 'Straße und Hausnummer', 'pflicht': True, 'nur': {'versicherung': ['privat']}, 'immer_privat': True}]
HEIM = r'''require "core/php/modul/Praxisherz.php"; PraxisherzPatienten::$ordner = $argv[1]; PraxisherzPatienten::verzeichnis(); $v = Praxisherz\Core\Verzeichnis::class;
$v::$ordner = $argv[1]; $v::$nurLesen = false;
$v::speichern(0, ["name" => "Seniorenheim Beispiel", "kurz" => "SH Beispiel", "telefon" => "0171 4445556", "fax" => "", "email_fest" => "", "kim" => ""], "fest", "Test");
$v::speichern(0, ["vorname" => "Rita", "nachname" => "Heimer", "geburt" => "01.01.1935", "nummer" => "9801", "handy" => "0171 4445556"], "patient", "Test");'''
ANLEGEN = r'''require "core/php/modul/Praxisherz.php"; require "modules/fragebogen/src/bootstrap.php"; use PraxisherzFragebogen\{Boegen, Speicher, Wege};
Speicher::$data = $argv[1]; $id = Boegen::speichern(0, "Bogen für alle Fälle", "", true, ["bausteine" => json_decode($argv[2], true), "versicherung" => ""], "anna");
Speicher::pdo()->prepare("INSERT INTO bogen_wahl (benutzer, bogen_id, favorit, pos) VALUES ('anna', ?, 1, 0)")->execute([$id]);
$d = Boegen::eins($id)["daten"]; echo json_encode([$id, Boegen::fuerBriefkasten(Boegen::fuerPatient($d, "", 40, Wege::pruefen($d, ["versicherung" => "fragen"])))]);'''

KURZ = r'''require "core/php/modul/Praxisherz.php"; require "modules/fragebogen/src/bootstrap.php"; use PraxisherzFragebogen\{Boegen, Speicher};
Speicher::$data = $argv[1]; echo array_column(Boegen::alle(), "id", "muster")["kurzandere"];'''

# Alle Bögen mit Warnzeichen, dazu ein eigener mit jeder Kombination (auch „still“ ohne Hinweis beim Patienten aus älteren Fassungen); Ausgabe {id: Daten}
WARNBOEGEN = r'''require "core/php/modul/Praxisherz.php"; require "modules/fragebogen/src/bootstrap.php"; use PraxisherzFragebogen\{Boegen, Speicher};
Speicher::$data = $argv[1];
$o = [["text" => "A", "arzt" => true], ["text" => "B", "arzt" => true, "praxis" => true], ["text" => "C", "arzt" => true, "still" => true], ["text" => "D"]];
if (!in_array("Alle Stufen", array_column(Boegen::alle(), "titel"), true)) Boegen::speichern(0, "Alle Stufen", "", true, ["bausteine" => [
    ["id" => "mit", "typ" => "mehrfach", "frage" => "Mit Hinweis?", "arzt" => "warnzeichen", "stopp" => "heute", "optionen" => $o],
    ["id" => "ohne", "typ" => "auswahl", "frage" => "Ohne Hinweis?", "arzt" => "warnzeichen", "optionen" => $o],
    ["id" => "jn", "typ" => "janein", "frage" => "Können Sie trinken?", "arzt" => "warnzeichen", "arzt_nein" => true, "stopp" => "112"],
    ["id" => "frei", "typ" => "text", "frage" => "Sonst noch etwas?", "arzt" => "warnzeichen"]]], "erika");
$aus = []; foreach (Boegen::alle() as $b) if (str_contains((string)json_encode($b["daten"]), "warnzeichen")) $aus[$b["id"]] = $b["daten"];
echo json_encode($aus);'''


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class WegeImBrowser(unittest.TestCase):
    bogen = karten.Karten.bogen

    @classmethod
    def setUpClass(cls):
        karten.Karten.setUpClass.__func__(cls)
        aus = subprocess.run(['php', '-r', ANLEGEN, '--', f'{cls.tmp}/module/fragebogen', json.dumps(BAUSTEINE)], cwd=ROOT, check=True, capture_output=True, text=True).stdout
        cls.id, cls.fragen = json.loads(aus)

    @classmethod
    def tearDownClass(cls):
        karten.Karten.tearDownClass.__func__(cls)

    def seite(self, pfad, breite):
        pg = self.browser.new_page(viewport={'width': breite, 'height': 1000})
        self.addCleanup(pg.close)
        self.fehler = []
        pg.set_default_timeout(8000)
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.goto(f'http://127.0.0.1:{self.ports["module"]}{pfad}', wait_until='networkidle')
        return pg

    def test_nummer_eines_heims(self):
        """Handynummer und Adresse eines Heims: steht unter den Feldern, nur der Knopf dieses Wegs fragt nach; beim Entfernen des Patienten ist alles weg."""
        ordner = f'{self.tmp}/module/patienten'
        os.makedirs(ordner, exist_ok=True)
        subprocess.run(['php', '-r', HEIM, '--', ordner], cwd=ROOT, check=True)
        pg = self.seite('/fragebogen/', 1440)
        pg.locator(f'.fb-kachel[data-fb-bogen="{self.id}"] .fb-kachel-wahl').click()
        pg.locator('#fb-patient .ph-wahl .pk-knopf').click()
        for feld, wert in (('nachname', 'Heimer'), ('vorname', 'Rita'), ('geburtsdatum', '01.01.1935')):
            pg.fill(f'#fb-patient .ph-hand input[name={feld}]', wert)
        pg.locator('#fb-patient .ph-hand button[type=submit]').click()
        kasten = pg.locator('[data-fb-fremd] .ph-fremd')
        kasten.wait_for()
        self.assertIn('Die Handynummer gehört SH Beispiel, nicht dem Patienten.', kasten.inner_text())
        frage = 'els => els.map(e => e.value + ":" + (e.dataset.frage || ""))'
        self.assertEqual({x for x in pg.eval_on_selector_all('#fb-einladen button[name=weg][value=sms], #fb-einladen button[name=weg][value=email]', frage)},
                         {'sms:Trotzdem dorthin senden?', 'email:'})
        self.assertRegex(pg.locator('input[name=fremd]').input_value(), '^[a-f0-9]{16}$')
        pg.fill('[data-fb-feld=telefon]', '0170 1234567')
        pg.locator('[data-fb-feld=telefon]').blur()
        kasten.wait_for(state='detached')
        self.assertEqual(pg.locator('#fb-einladen button[name=weg][data-frage]').count(), 0)
        self.assertIn('steht nicht beim Patienten', pg.locator('[data-fb-fremd]').inner_text())       # neue Nummer: Hinweis, keine Rückfrage
        self.assertEqual(self.fehler, [])

    def test_schicken(self):
        for breite in (390, 1440):
            with self.subTest(breite=breite):
                pg = self.seite('/fragebogen/', breite)
                zeile = pg.locator(f'.fb-kachel[data-fb-bogen="{self.id}"]')
                self.assertEqual(zeile.locator('input[type=radio]:checked').input_value(), 'fragen', 'unbekannte Versicherung: der Bogen fragt den Patienten')
                zeile.locator('.fb-kachel-wahl').click()
                self.assertIn('Patient wird gefragt', pg.locator('[data-fb-korb]').inner_text())
                zeile.locator('.fb-kachel-wahl').click()
                pg.locator('#fb-patient .ph-wahl .pk-knopf').click()
                for feld, wert in (('nachname', 'Neumann'), ('vorname', 'Nora'), ('geburtsdatum', '03.02.1980')):
                    pg.fill(f'#fb-patient .ph-hand input[name={feld}]', wert)
                pg.locator('#fb-patient .ph-hand button[type=submit]').click()
                pg.locator('.fb-pk-kontakt').wait_for()
                pg.wait_for_load_state('networkidle')
                self.assertEqual(zeile.locator('input[type=radio]:checked').input_value(), 'fragen', 'nicht im Verzeichnis: bleibt')
                # Ein Klick wählt Weg und Bogen zugleich
                zeile.locator('.fb-weg label').filter(has_text='Privat').click()
                self.assertTrue(zeile.locator('[data-fb-wahl]').is_checked())
                self.assertEqual(zeile.locator('[data-fb-weg-zahl]').inner_text(), '4 Fragen')
                zeile.locator('.fb-weg label').filter(has_text='Vertretung').click()
                self.assertEqual(zeile.locator('[data-fb-weg-zahl]').inner_text(), '3 Fragen')
                self.assertIn('Privat · Vertretung', pg.locator('[data-fb-korb]').inner_text())
                self.assertLessEqual(pg.evaluate('() => document.documentElement.scrollWidth - innerWidth'), 0, 'nichts ragt hinaus')
                pg.locator('.fb-aktionen button[value=qr]').click()
                pg.wait_for_load_state('networkidle')
                self.assertIn('reiter=verschickt', pg.url)
                self.assertEqual(self.fehler, [])

    def patient(self, pg, nachname, vorname):
        pg.locator('#fb-patient .ph-wahl .pk-knopf').click()
        for feld, wert in (('nachname', nachname), ('vorname', vorname), ('geburtsdatum', '03.02.1980')):
            pg.fill(f'#fb-patient .ph-hand input[name={feld}]', wert)
        pg.locator('#fb-patient .ph-hand button[type=submit]').click()
        pg.locator('.fb-pk-kontakt').wait_for()
        pg.wait_for_load_state('networkidle')

    def test_erst_bogen_dann_patient(self):
        pg = self.seite('/fragebogen/', 1440)
        zeile = pg.locator(f'.fb-kachel[data-fb-bogen="{self.id}"]')
        zeile.locator('.fb-weg label').filter(has_text='Privat').click()
        zeile.locator('.fb-weg label').filter(has_text='Vertretung').click()
        self.patient(pg, 'Neumann', 'Nora')
        self.assertIn('Privat · Vertretung', pg.locator('[data-fb-korb]').inner_text(), 'Wahl vor dem ersten Patienten bleibt')
        # Anderer Patient: nichts vom vorigen übernehmen
        pg.locator('#fb-patient .pk-weg').click()
        self.assertFalse(zeile.locator('[data-fb-vertr-wahl]').is_checked())
        self.assertEqual(zeile.locator('input[type=radio]:checked').input_value(), 'fragen')
        self.patient(pg, 'Anders', 'Anton')
        self.assertFalse(zeile.locator('[data-fb-vertr-wahl]').is_checked())
        self.assertEqual(self.fehler, [])

    def test_nach_fehlermeldung(self):
        """Lehnt der Server ab, bleibt die Wahl von eben – sonst ginge beim zweiten Klick still ein anderer Bogen hinaus."""
        pg = self.seite('/fragebogen/', 1440)
        zeile = pg.locator(f'.fb-kachel[data-fb-bogen="{self.id}"]')
        # Schon vorgewählt: Der Klick wählt trotzdem den Bogen, und zwar bewusst
        zeile.locator('.fb-weg label').filter(has_text='Patient fragen').click()
        self.assertTrue(zeile.locator('[data-fb-wahl]').is_checked())
        self.patient(pg, 'Neumann', 'Nora')
        zeile.locator('.fb-weg label').filter(has_text='Privat').click()
        zeile.locator('.fb-weg label').filter(has_text='Vertretung').click()
        pg.evaluate("() => document.getElementById('fb-einladen').noValidate = true")
        pg.fill('[data-fb-felder] input[name=email], .fb-pk-kontakt input[name=email]', 'keine-adresse')
        pg.locator('.fb-aktionen button[value=email]').click()
        pg.wait_for_url('**fehler=**')
        pg.wait_for_load_state('networkidle')
        self.assertIn('Privat · Vertretung', pg.locator('[data-fb-korb]').inner_text())
        with pg.expect_request(lambda r: r.method == 'POST' and 'vers_selbst' in (r.post_data or '')) as anfrage:
            pg.locator('.fb-aktionen button[value=qr]').click()
        self.assertRegex(anfrage.value.post_data, r'vers_selbst=1')
        pg.wait_for_url('**reiter=verschickt**')
        self.assertEqual(self.fehler, [])

    def test_editor(self):
        pg = self.seite(f'/fragebogen/vorlagen?id={self.id}', 1440)
        pg.locator('.fb-gl-knopf').filter(has_text='Straße').click()
        vertretung = pg.get_by_role('group', name='In der Vertretung')
        vertretung.get_by_role('button', name='nicht').click()
        self.assertIn('Privatpatienten in der Vertretung bekommen diese Frage nicht', pg.locator('.fb-warnung[role=alert]').inner_text())
        self.assertIn('fehlt bei Privat', pg.locator('.fb-gl-zeile.an').inner_text())
        vertretung.get_by_role('button', name='auch').click()
        self.assertEqual(pg.locator('.fb-warnung[role=alert]').count(), 0)
        pg.locator('.fb-gl-knopf').filter(has_text='Trifft etwas').click()
        arzt = pg.locator('details.fb-extra').filter(has_text='Für den Arzt hervorheben')
        arzt.locator('summary').click()
        arzt.locator('select').first.select_option('warnzeichen')
        haken = arzt.locator('.fb-stufe input[type=checkbox]')
        stufen = arzt.locator('.fb-stufe [role=group]')
        self.assertEqual([x.is_checked() for x in haken.all()], [True, False], '„Nichts davon“ nie vorgewählt')
        self.assertEqual(stufen.locator('button').all_inner_texts(), ['nur Praxis warnen', 'nur Hinweis'], 'nur hervorgehobene Antworten; ohne Hinweis beim Patienten zwei Stufen')
        self.assertIn('wählen Sie oben zuerst den Hinweis', arzt.inner_text())
        arzt.locator('select').nth(1).select_option('112')
        an = arzt.locator('.fb-stufe button[aria-pressed=true]')
        self.assertEqual(stufen.locator('button').all_inner_texts(), ['Patient und Praxis warnen', 'nur Praxis warnen', 'nur Hinweis'])
        self.assertEqual(an.all_inner_texts(), ['Patient und Praxis warnen'])
        haken.nth(1).check()
        self.assertEqual(stufen.count(), 2)
        self.assertEqual(stufen.nth(1).get_attribute('aria-label'), 'Wen warnen bei „Nichts davon“?')
        haken.nth(1).uncheck()
        self.assertEqual(stufen.count(), 1)
        for stufe in ('nur Hinweis', 'Patient und Praxis warnen', 'nur Praxis warnen'):
            stufen.get_by_role('button', name=stufe).click()
            self.assertEqual(an.all_inner_texts(), [stufe], 'immer genau eine Stufe')
            self.assertEqual(arzt.locator('.fb-warnung').count(), int(stufe != 'Patient und Praxis warnen'), 'sagt es, wenn der Patient keinen Hinweis sieht')
        # Antworten ändern: das Hervorheben bleibt an der Antwort
        pg.locator('.fb-antworten-ed > button', has_text='+ Antwort').click()
        pg.locator('.fb-antwort-text').nth(2).fill('Luftnot')
        pg.locator('.fb-antwort .zieh-griff').nth(2).drag_to(pg.locator('.fb-antwort-text').nth(0), target_position={'x': 20, 'y': 2})
        self.assertEqual([x.input_value() for x in pg.locator('.fb-antwort-text').all()], ['Luftnot', 'Brustschmerz', 'Nichts davon'])
        self.assertEqual([x.is_checked() for x in haken.all()], [False, True, False])
        pg.locator('.fb-speichern button.primary').click()
        pg.wait_for_url('**ok=bogen**')
        pg.goto(f'http://127.0.0.1:{self.ports["module"]}/fragebogen/vorlagen?id={self.id}', wait_until='networkidle')
        da = json.loads(pg.locator('#fb-daten').text_content())['bausteine']
        self.assertEqual([o.get('arzt', False) for o in da[1]['optionen']], [False, True, False])
        self.assertEqual([(o.get('praxis', False), o.get('still', False)) for o in da[1]['optionen']], [(False, False), (True, False), (False, False)])
        self.assertEqual(da[1]['stopp'], '112')
        self.assertEqual((da[1]['arzt'], da[3]['nur'], da[3]['immer_privat']), ('warnzeichen', {'versicherung': ['privat']}, True))
        self.assertEqual(self.fehler, [])

    def test_speichern_ohne_verlust(self):
        """Öffnen, jede Frage mit Warnzeichen ansehen und speichern: Keine Stufe ändert sich, in keinem Bogen."""
        def daten():
            return json.loads(subprocess.run(['php', '-r', WARNBOEGEN, '--', f'{self.tmp}/module/fragebogen'], cwd=ROOT, check=True, capture_output=True, text=True).stdout)
        vorher = daten()
        self.assertGreaterEqual(len(vorher), 10)
        for nr, bogen in vorher.items():
            with self.subTest(bogen=nr):
                pg = self.seite(f'/fragebogen/vorlagen?id={nr}', 1440)
                for b in bogen['bausteine']:
                    if b.get('arzt') == 'warnzeichen':
                        pg.locator('.fb-gl-knopf').filter(has_text=b['frage']).first.click()
                pg.locator('input[name=kurz]').evaluate("e => { e.value = 'nur die Kurzbeschreibung geändert'; e.dispatchEvent(new Event('input', {bubbles: true})); }")
                pg.locator('.fb-speichern button.primary').click()
                pg.wait_for_url('**ok=bogen**')
                self.assertEqual(self.fehler, [])
                pg.close()
        self.assertEqual(daten(), vorher)

    def test_stufen_am_handy(self):
        """Die drei Stufen passen auf 390 px, sind groß genug zum Tippen, und ein Tipp genügt."""
        nr = subprocess.run(['php', '-r', KURZ, '--', f'{self.tmp}/module/fragebogen'], cwd=ROOT, check=True, capture_output=True, text=True).stdout
        for breite in (390, 1440):
            with self.subTest(breite=breite):
                pg = self.seite(f'/fragebogen/vorlagen?id={nr}', breite)
                pg.locator('.fb-gl-knopf').filter(has_text='JETZT').click()
                arzt = pg.locator('details.fb-extra').filter(has_text='Für den Arzt hervorheben')
                self.assertEqual(arzt.locator('.fb-stufe button[aria-pressed=true]').all_inner_texts(),
                                 ['Patient und Praxis warnen', 'nur Praxis warnen'] * 2 + ['nur Praxis warnen'] * 3)
                self.assertLessEqual(pg.evaluate('() => document.documentElement.scrollWidth - innerWidth'), 0, 'nichts ragt hinaus')
                if breite == 390:
                    self.assertGreaterEqual(min(k.bounding_box()['height'] for k in arzt.locator('.fb-stufe button').all()), 36)
                if os.environ.get('PH_BILDER'):
                    arzt.evaluate('e => scrollBy(0, e.getBoundingClientRect().top - 110)')
                    pg.wait_for_timeout(600)
                    pg.screenshot(path=f"{os.environ['PH_BILDER']}/editor-stufen-{breite}.png")
                zeile = arzt.locator('.fb-stufe').filter(has_text='Lähmung')
                zeile.get_by_role('button', name='nur Hinweis').click()
                self.assertEqual(zeile.locator('button[aria-pressed=true]').inner_text(), 'nur Hinweis')
                zeile.get_by_role('button', name='nur Praxis warnen').click()
                self.assertEqual(self.fehler, [])

    def test_patient_fragen(self):
        pg = self.bogen(390, 844, bogen=dict(self.fragen, titel='Bogen'))
        pg.fill('input[type=date]', '1980-02-03')
        pg.locator('button.haupt').click()
        self.assertEqual(pg.locator('main h2').inner_text(), 'Wie sind Sie versichert?')
        pg.get_by_role('button', name='Privat oder Selbstzahler').click()
        pg.locator('h2', has_text='Weshalb kommen Sie zu uns?').wait_for()
        pg.fill('input[type=text], input:not([type])', 'Husten')
        for _ in range(3):
            pg.locator('button.haupt').click()
        pg.locator('h2', has_text='Straße und Hausnummer').wait_for()
        self.assertEqual(self.fehler, [])


if __name__ == '__main__':
    unittest.main()
