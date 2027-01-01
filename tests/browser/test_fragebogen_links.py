"""Zwischenspeichern am Handy und feste Links im echten Browser: Patientenseite (/f/… und /n/…) mit echtem Briefkasten, danach im Modul „Ohne Patient“,
die Karte unter dem Patienten und „Fester Link“ am Bogen. Nur erfundene Daten. Ohne Playwright übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_fragebogen_links.py   (LINKS_BILDER=<Ordner> legt Bildschirmfotos ab)"""
import json
import os
import shutil
import subprocess
import sys
import time
import unittest

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import test_fragebogen_karten as karten
from test_ablaeufe import ROOT, sync_playwright

BAUSTEINE = [
    {'id': 'ziel', 'typ': 'text', 'frage': 'Wohin reisen Sie?', 'pflicht': True},
    {'id': 'schw', 'typ': 'janein', 'frage': 'Sind Sie schwanger?', 'pflicht': True, 'nur': {'geschlecht': ['w', 'd'], 'alter_min': 12, 'alter_max': 55}},
    {'id': 'tel', 'typ': 'telefon', 'frage': 'Unter welcher Nummer erreichen wir Sie?'},
    {'id': 'sign', 'typ': 'unterschrift', 'frage': 'Bitte unterschreiben Sie.', 'pflicht': True},
    {'id': 'noch', 'typ': 'text', 'frage': 'Möchten Sie uns noch etwas sagen?'}]
PHP = r'''require "core/php/modul/Praxisherz.php"; require "modules/fragebogen/src/bootstrap.php"; use PraxisherzFragebogen\{Boegen, Einladungen, FesteLinks, Postfach, Speicher};
Speicher::$data = $argv[1] . "/fragebogen"; $k = new PraxisherzModul("fragebogen", ["PRAXISHERZ_BENUTZER" => "anna"], $argv[1] . "/verbindungen", $argv[1] . "/schluessel");
if ($argv[2] === "holen") { echo json_encode(Einladungen::abgleichen($k, "Praxis Dr. Beispiel")); exit; }
Speicher::pdo()->exec("DELETE FROM einladungen"); Speicher::pdo()->exec("DELETE FROM feste_links");
$id = Boegen::speichern(0, "Reiseberatung kurz", "", true,
    ["einleitung" => "Bitte beantworten Sie vor der Beratung einige Fragen.", "bausteine" => json_decode($argv[4], true)], "anna");
Postfach::einrichten($k, $argv[2], $argv[3]); $a = Einladungen::abgleichen($k, "Praxis Dr. Beispiel"); FesteLinks::schalten($k, $id, true);
$e = Einladungen::anlegen($k, $id, ["name" => "Paul Platzhalter", "geburtsdatum" => "1961-07-12"], false, "anna"); $b = Einladungen::abgleichen($k, "Praxis Dr. Beispiel");
if (!$a["ok"] || !$b["ok"]) { fwrite(STDERR, $a["meldung"] . $b["meldung"]); exit(1); }
echo json_encode([$id, FesteLinks::url(FesteLinks::zumBogen($id)), Einladungen::link($k, Einladungen::eins($e["id"]))]);'''
ABWEICHEND = r'''require "core/php/modul/Praxisherz.php"; require "core/php/Verzeichnis.php"; require "modules/fragebogen/src/bootstrap.php";
use PraxisherzFragebogen\Speicher; $d = $argv[1];
$v = "Praxisherz\\Core\\Verzeichnis"; $v::$ordner = "$d/patienten"; $v::$nurLesen = false; $v::zuruecksetzen();
$v::speichern(0, ["nummer" => "9911", "vorname" => "Wilma", "nachname" => "Abweichend", "geburt" => "04.05.1990", "email" => "wilma@example.org"], "patient", "Test");
Speicher::$data = "$d/fragebogen"; $k = new PraxisherzModul("fragebogen", ["PRAXISHERZ_BENUTZER" => "anna"], "$d/verbindungen", "$d/schluessel");
Speicher::pdo()->prepare("INSERT INTO einladungen (id, bogen_id, titel, bogen, name, geburtsdatum, schluessel, geheim, status, ablauf, erstellt,
    erstellt_von, ausgefuellt, antworten, geb_ok, geaendert, vertretung, fest)
    VALUES (?, 0, 'Reise', ?, 'Wilma Abweichend', '1990-05-04', '', '', 'ausgefuellt', 0, ?, 'Fester Link', ?, ?, -1, 0, 'link', '{}')")
    ->execute([str_repeat("Q", 22), json_encode(["bausteine" => [["id" => "mail", "typ" => "email", "frage" => "E-Mail?"]]]), time(), time(),
        $k->verschluesseln(json_encode(["antworten" => ["mail" => "fremde.adresse@example.org"]]), "antworten")]);'''
FALSCH, RICHTIG = '1961-07-13', '1961-07-12'


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Links(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        karten.Karten.setUpClass.__func__(cls)
        cls.bogen_id, cls.fest, cls.einladung = json.loads(cls.php(f'http://127.0.0.1:{cls.ports["bk"]}', 'a' * 64, json.dumps(BAUSTEINE)))

    @classmethod
    def tearDownClass(cls):
        karten.Karten.tearDownClass.__func__(cls)

    @classmethod
    def php(cls, *a):
        return subprocess.run(['php', '-r', PHP, '--', f'{cls.tmp}/module', *a], cwd=ROOT, check=True, capture_output=True, text=True).stdout

    def seite(self, url, breite=390, hoehe=844, handy=True):
        """Eigener Browserbereich; handy = Bildschirm eines Telefons mit Fingerbedienung."""
        c = self.browser.new_context(viewport={'width': breite, 'height': hoehe}, screen={'width': breite, 'height': hoehe}, has_touch=handy, is_mobile=handy, locale='de-DE')
        self.addCleanup(c.close)
        self.fehler = []
        pg = c.new_page()
        pg.set_default_timeout(8000)
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.on('console', lambda m: self.fehler.append(m.text) if 'Content Security' in m.text else None)
        # „Zu schnell abgeschickt“: vorgestellte Uhrzeit (nur im Testbetrieb des Briefkastens)
        pg.route('**/senden', lambda r: r.continue_(headers={**r.request.headers, 'x-test-zeit': str(int(time.time()) + 30)}))
        pg.goto(url, wait_until='networkidle')
        return pg

    def bild(self, pg, name, ganz=False):
        if os.environ.get('LINKS_BILDER'):
            pg.wait_for_timeout(250)
            pg.screenshot(path=f'{os.environ["LINKS_BILDER"]}/bau-wege-{name}.png', full_page=ganz)

    def passt(self, pg):
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - innerWidth'), 0, 'Seite breiter als der Bildschirm')

    def weiter(self, pg):
        pg.locator('button.haupt').click()

    def unterschreiben(self, pg):
        k = pg.locator('canvas').bounding_box()
        pg.mouse.move(k['x'] + 40, k['y'] + 60)
        pg.mouse.down()
        for i in range(12):
            pg.mouse.move(k['x'] + 40 + i * 15, k['y'] + 60 + (i % 3) * 20)
        pg.mouse.up()

    def gemerkt(self, pg):
        return pg.evaluate("Object.keys(localStorage).filter(k => k.startsWith('ph-fb-')).map(k => localStorage.getItem(k))")

    def warten_gemerkt(self, pg, vorher=None):
        for _ in range(60):
            g = self.gemerkt(pg)
            if g and g != vorher:
                return g
            pg.wait_for_timeout(100)
        self.fail('nichts gemerkt')

    def test_zwischenspeichern(self):
        pg = self.seite(self.einladung)
        self.assertIn('Sie können später weitermachen.', pg.locator('main').inner_text())
        # Vor dem Geburtsdatum steht nirgends, worum es geht
        self.neutral(pg)
        self.bild(pg, 'neutral-390')
        self.beginnen(pg)
        self.bild(pg, 'merken-frage-390')
        self.assertEqual(self.gemerkt(pg), [], 'ohne Antwort nichts merken')
        pg.locator('main input').first.fill('Lissabon Geheimwort')
        self.weiter(pg)
        erst = self.warten_gemerkt(pg)
        self.assertNotIn('Geheimwort', erst[0])
        self.assertNotIn('1961', erst[0])
        pg.locator('main input').first.fill('0170 1234567')
        self.weiter(pg)
        self.unterschreiben(pg)
        self.weiter(pg)
        self.warten_gemerkt(pg, erst)
        pg.wait_for_timeout(600)
        self.passt(pg)
        # Neu geöffnet: nichts zu sehen, bis das Geburtsdatum stimmt
        pg.reload(wait_until='networkidle')
        self.assertIn('Sie haben schon angefangen', pg.locator('main').inner_text())
        self.assertNotIn('Geheimwort', pg.content())
        self.neutral(pg)
        self.bild(pg, 'merken-weiter-390')
        self.passt(pg)
        pg.locator('input[type=date]').fill(FALSCH)
        self.weiter(pg)
        pg.get_by_text('Dieses Geburtsdatum passt nicht').wait_for()
        pg.locator('input[type=date]').fill(RICHTIG)
        self.weiter(pg)
        pg.get_by_text('Bitte unterschreiben Sie.').first.wait_for()          # Unterschrift nie gemerkt: dort geht es weiter
        self.unterschreiben(pg)
        self.weiter(pg)
        self.weiter(pg)
        self.assertIn('Lissabon Geheimwort', pg.locator('main').inner_text())
        # Löschen fragt nach, danach beginnt der Bogen neu
        pg.locator('.merken button').click()
        self.assertEqual(pg.locator('.merken button').inner_text(), 'Wirklich löschen?')
        pg.locator('.merken button').click()
        pg.locator('input[type=date]').wait_for()
        pg.wait_for_timeout(400)
        self.assertEqual(self.gemerkt(pg), [])
        self.assertEqual(pg.locator('input[type=date]').input_value(), '')
        self.assertEqual(self.fehler, [])

    def neutral(self, pg):
        alles = pg.locator('body').inner_text() + pg.title()
        self.assertIn('Fragebogen Ihrer Praxis', alles)
        for t in ('Reiseberatung', 'vor der Beratung', 'Fragen ·', 'Wohin reisen'):
            self.assertNotIn(t, alles)

    def beginnen(self, pg):
        pg.locator('input[type=date]').fill(RICHTIG)
        self.weiter(pg)
        pg.get_by_text('vor der Beratung').first.wait_for()                    # erst mit dem Geburtsdatum geht der Bogen auf (kurze Prüfung)
        text = pg.locator('main').inner_text()                                 # danach Titel, Einleitung der Praxis und Zahl der Fragen
        self.assertIn('Bitte beantworten Sie vor der Beratung einige Fragen.', text)
        self.assertIn('Fragen', text)
        self.assertIn('Reiseberatung kurz', pg.locator('body').inner_text())
        self.weiter(pg)

    def test_fuenf_falsche_geburtsdaten(self):
        """Das Gemerkte ist nach dem fünften falschen Geburtsdatum weg, auch über das Schließen der Seite hinweg gezählt."""
        pg = self.seite(self.einladung)
        self.beginnen(pg)
        pg.locator('main input').first.fill('Lissabon')
        self.weiter(pg)
        self.warten_gemerkt(pg)
        pg.wait_for_timeout(600)
        for i in range(4):
            if i in (0, 2):
                pg.reload(wait_until='networkidle')
            pg.locator('input[type=date]').fill(FALSCH)
            self.weiter(pg)
            for _ in range(60):
                if json.loads(self.gemerkt(pg)[0]).get('falsch') == i + 1:
                    break
                pg.wait_for_timeout(50)
            else:
                self.fail(f'Versuch {i + 1} nicht gezählt')
            self.assertIn('Dieses Geburtsdatum passt nicht', pg.locator('main').inner_text())
        pg.locator('input[type=date]').fill(FALSCH)
        self.weiter(pg)
        pg.get_by_text('Bitte beginnen Sie neu.').wait_for()
        self.assertEqual(self.gemerkt(pg), [])
        self.neutral(pg)
        self.bild(pg, 'merken-geloescht-390')
        self.beginnen(pg)
        self.assertEqual(pg.locator('main input').first.input_value(), '')
        self.assertEqual(self.fehler, [])

    def test_veraenderter_link(self):
        """Falscher Schlüssel im Link: nichts vom Bogen, nur der Hinweis."""
        ort, _, anhang = self.einladung.partition('#')
        pg = self.seite(f'{ort}#{anhang[::-1]}')
        self.assertIn('unvollständig oder verändert', pg.locator('body').inner_text())
        self.assertNotIn('Reiseberatung', pg.content())

    def test_nicht_merken_am_pc_und_privat(self):
        pg = self.seite(self.einladung, 1440, 900, False)
        self.assertNotIn('später weitermachen', pg.locator('main').inner_text())
        self.beginnen(pg)
        pg.locator('main input').first.fill('Rom')
        self.weiter(pg)
        pg.wait_for_timeout(500)
        self.assertEqual(self.gemerkt(pg), [])
        # Speicher gesperrt (privates Fenster): läuft ohne Meldung weiter
        c = self.browser.new_context(viewport={'width': 390, 'height': 844}, screen={'width': 390, 'height': 844}, has_touch=True, is_mobile=True)
        self.addCleanup(c.close)
        pg = c.new_page()
        self.fehler = []
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.add_init_script("Storage.prototype.setItem = function () { throw new Error('voll'); };")
        pg.goto(self.einladung, wait_until='networkidle')
        self.beginnen(pg)
        pg.locator('main input').first.fill('Rom')
        self.weiter(pg)
        pg.wait_for_timeout(500)
        self.weiter(pg)
        self.assertEqual(pg.locator('.merken').count(), 0, 'ohne Speicher kein Versprechen')
        self.assertEqual(self.fehler, [])

    def ausfuellen(self, pg):
        for f, w in {'vorname': 'Max', 'nachname': 'Mustermann', 'geb': '1970-04-01', 'strasse': 'Beispielweg 1', 'plz': '12345', 'ort': 'Musterstadt',
                     'handy': '0151 23456789'}.items():
            pg.locator(f'main input[name={f}]').fill(w)

    def test_angaben_berichtigen_und_zurueck(self):
        pg = self.seite(self.fest)
        pg.get_by_role('button', name='Nein, ich bin neu').click()
        # Zurück behält auch halbfertige Eingaben
        pg.locator('main input[name=vorname]').fill('Max')
        pg.locator('main input[name=geb]').fill('1970-04-01')
        pg.locator('.unten button').first.click()
        pg.get_by_role('button', name='Nein, ich bin neu').click()
        self.assertEqual(pg.locator('main input[name=vorname]').input_value(), 'Max')
        # Schon hier gemerkt, sobald das Geburtsdatum dasteht – verschlüsselt; nach dem Neuladen geht es auf derselben Seite weiter
        pg.locator('main input[name=nachname]').fill('Mustermann')
        pg.wait_for_timeout(700)
        self.assertNotIn('Mustermann', self.warten_gemerkt(pg)[0])
        self.assertIn('später weitermachen', pg.locator('main').inner_text())
        pg.reload(wait_until='networkidle')
        pg.locator('input[type=date]').fill('1970-04-01')
        self.weiter(pg)
        pg.locator('main input[name=nachname]').wait_for()
        self.assertEqual(pg.locator('main input[name=nachname]').input_value(), 'Mustermann')
        self.ausfuellen(pg)
        pg.get_by_role('button', name='männlich', exact=True).click()
        pg.get_by_role('button', name='Gesetzlich').click()
        self.weiter(pg)
        # Offene Karte: Getipptes ist auch ohne „Weiter“ gemerkt
        pg.locator('main input').first.fill('Peru')
        pg.wait_for_timeout(900)
        pg.reload(wait_until='networkidle')
        pg.locator('input[type=date]').fill('1970-04-01')
        self.weiter(pg)
        pg.locator('h2', has_text='?').or_(pg.locator('canvas')).first.wait_for()      # erst entschlüsseln
        self.assertNotIn('schon angefangen', pg.locator('main').inner_text())
        for _ in range(4):
            if 'Bitte unterschreiben Sie.' in pg.locator('main').inner_text():
                break
            self.weiter(pg)
        self.unterschreiben(pg)
        self.weiter(pg)
        self.weiter(pg)
        self.assertIn('Peru', pg.locator('main').inner_text())
        # Aus der Übersicht: Zurück führt dorthin, eine berichtigte Nummer gilt auch für die vorgetragene Antwort
        angaben = pg.locator('.pruef button', has_text='Max Mustermann')
        angaben.click()
        pg.locator('main input[name=handy]').fill('0151 99999999')
        self.weiter(pg)
        self.assertIn('0151 99999999', pg.locator('.pruef').inner_text())
        self.assertNotIn('0151 23456789', pg.locator('main').inner_text())
        angaben.click()
        pg.locator('main input[name=ort]').fill('')
        pg.locator('.unten button').first.click()
        self.assertIn('Peru', pg.locator('.pruef').inner_text(), 'Zurück zur Übersicht')
        # Selbst geänderte Antwort bleibt
        pg.locator('.pruef button', has_text='0151 99999999').click()
        pg.locator('main input').first.fill('0151 77777777')
        self.weiter(pg)
        for _ in range(4):
            if pg.locator('.pruef').count():
                break
            self.weiter(pg)
        angaben.click()
        self.assertEqual(pg.locator('main input[name=ort]').input_value(), 'Musterstadt', 'Halbfertiges verworfen')
        pg.locator('main input[name=handy]').fill('0151 55555555')
        self.weiter(pg)
        self.assertIn('0151 77777777', pg.locator('.pruef').inner_text())
        self.passt(pg)
        self.assertEqual(self.fehler, [])

    def test_angaben_am_pc_mit_tastatur(self):
        pg = self.seite(self.fest, 1440, 900, False)
        pg.get_by_role('button', name='Ja', exact=True).click()
        self.assertEqual(pg.evaluate('document.activeElement.name'), 'vorname', 'gleich schreiben')
        self.ausfuellen_kurz(pg)
        pg.locator('main input[name=geb]').press('Enter')
        pg.get_by_text('Wohin reisen Sie?').first.wait_for()
        self.assertEqual(self.gemerkt(pg), [], 'am PC nichts merken')
        self.assertEqual(self.fehler, [])

    def ausfuellen_kurz(self, pg):
        for f, w in (('vorname', 'Max'), ('nachname', 'Mustermann'), ('geb', '1970-04-01')):
            pg.locator(f'main input[name={f}]').fill(w)

    def test_fester_link(self):
        pg = self.seite(self.fest)
        self.assertIn('Waren Sie schon einmal bei uns in Behandlung?', pg.locator('main').inner_text())
        self.bild(pg, 'link-start-390')
        pg.get_by_role('button', name='Ja', exact=True).click()
        self.assertEqual(pg.locator('main input').count(), 3)
        self.bild(pg, 'link-wer-390')
        self.passt(pg)
        pg.locator('button.zurueck, .unten button').first.click()
        pg.get_by_role('button', name='Nein, ich bin neu').click()
        self.bild(pg, 'link-neu-390', True)
        self.passt(pg)
        self.weiter(pg)
        pg.get_by_text('Bitte noch ausfüllen: Vorname').wait_for()
        for f, w in (('vorname', 'Max'), ('nachname', 'Mustermann'), ('geb', '1970-04-01'), ('strasse', 'Beispielweg 1'),
                     ('plz', '12345'), ('ort', 'Musterstadt'), ('handy', '0151 23456789')):
            pg.locator(f'main input[name={f}]').fill(w)
        pg.get_by_role('button', name='männlich', exact=True).click()
        self.weiter(pg)
        pg.get_by_text('Bitte noch ausfüllen: Wie sind Sie versichert?').wait_for()
        pg.get_by_role('button', name='Gesetzlich').click()
        self.weiter(pg)
        pg.locator('main input').first.fill('Peru')
        self.weiter(pg)
        self.assertNotIn('schwanger', pg.locator('main').inner_text(), 'Frage nur für andere')
        pg.locator('canvas').wait_for()
        self.assertNotIn('Unter welcher Nummer', pg.locator('main').inner_text(), 'Handynummer steht schon auf der ersten Seite: nicht noch einmal fragen')
        # Unterbrochen: Angaben zur Person und Antworten kommen wieder
        self.warten_gemerkt(pg)
        pg.wait_for_timeout(500)
        pg.reload(wait_until='networkidle')
        pg.locator('input[type=date]').fill('1970-04-01')
        self.weiter(pg)
        pg.locator('canvas').wait_for()
        self.unterschreiben(pg)
        self.weiter(pg)
        self.weiter(pg)
        self.assertIn('Max Mustermann, 01.04.1970', pg.locator('main').inner_text())
        self.assertIn('0151 23456789', pg.locator('main').inner_text(), 'die Nummer geht trotzdem mit')
        self.bild(pg, 'link-pruefen-390', True)
        self.weiter(pg)
        pg.locator('.fertig, .geschafft, h2').filter(has_text='ank').first.wait_for()
        self.assertEqual(self.gemerkt(pg), [], 'nach dem Absenden gelöscht')
        # Danach das Angebot, die Praxis anonym zu bewerten; „Zurück“ des Browsers führt nicht wieder in den Bogen
        self.bild(pg, 'link-ende-390')
        self.passt(pg)
        pg.get_by_role('button', name='Praxis anonym bewerten').click()
        pg.locator('.bw-gesicht').first.wait_for()
        self.assertRegex(pg.url, r'/b#[A-Za-z0-9_-]{22}$')
        self.assertNotIn('Mustermann', pg.content())
        self.assertEqual(self.fehler, [])
        self.assertEqual(json.loads(self.php('holen'))['neu'], 1)

        # Im Modul: Reiter, Angaben, Karte unter dem Patienten
        modul = f'http://127.0.0.1:{self.ports["module"]}/fragebogen'
        for breite in (390, 1440):
            pg = self.seite(f'{modul}/?reiter=ohne', breite, 1000, False)
            zeile = pg.locator('.fb-ohne')
            self.assertEqual(zeile.count(), 1)
            zeile.locator('a.vg-zeile-kopf').click()
            pg.wait_for_load_state('networkidle')
            self.assertIn('Beispielweg 1, 12345 Musterstadt', pg.locator('.fb-stamm').inner_text())
            self.assertEqual(pg.evaluate("sessionStorage.getItem('ph-patient')"), None, 'Ansehen macht niemanden zum Patienten des Tabs')
            self.passt(pg)
            pg.goto(f'{modul}/', wait_until='networkidle')
            pg.locator('#fb-patient .ph-wahl .pk-knopf').click()
            for feld, wert in (('nachname', 'Mustermann'), ('vorname', 'Max'), ('geburtsdatum', '01.04.1970')):
                pg.fill(f'#fb-patient .ph-hand input[name={feld}]', wert)
            pg.locator('#fb-patient .ph-hand button[type=submit]').click()
            pg.locator('.fb-wartet').wait_for()
            self.passt(pg)
            self.assertEqual(self.fehler, [])
        pg.get_by_role('button', name='Ja, gehört zu Max Mustermann').click()
        pg.wait_for_load_state('networkidle')
        self.assertIn('reiter=ausgefuellt', pg.url)
        self.assertIn('Peru', pg.locator('.fb-detail').inner_text())
        self.assertEqual(pg.locator('.fb-ohne').count(), 0)

    def test_zz_kontakt_weicht_ab(self):
        subprocess.run(['php', '-r', ABWEICHEND, '--', f'{self.tmp}/module'], cwd=ROOT, check=True)
        self.addCleanup(self.php_weg)
        modul = f'http://127.0.0.1:{self.ports["module"]}/fragebogen'
        satz = 'Mit dem Patienten geklärt: neue Angaben übernehmen'
        for breite in (390, 1440):
            pg = self.seite(f'{modul}/?reiter=ohne', breite, 1000, False)
            zeile = pg.locator('.fb-ohne', has_text='Abweichend, Wilma')
            self.assertIn('E-Mail weicht ab', zeile.inner_text())
            self.assertEqual(zeile.get_by_role('button', name='Zuordnen').count(), 0)
            zeile.get_by_role('link', name='Vergleichen').click()
            pg.wait_for_load_state('networkidle')
            stellen = [pg.locator('.fb-treffer')]
            self.assertFalse(stellen[0].get_by_label(satz).is_checked())
            b, k = (stellen[0].get_by_role('button', name='Ja, gehört zu').bounding_box(), stellen[0].bounding_box())
            self.assertLessEqual(b['x'] + b['width'], k['x'] + k['width'], 'Knopf bleibt im Kasten')
            self.bild(pg, f'abweichung-{breite}')
            # Suche: erst der Vergleich, dann der Knopf
            pg.route(lambda u: '/patienten/wahl' in u, lambda r: r.fulfill(json={'verzeichnis': True, 'treffer': [  # Suche der Basis (gibt es in der Vorschau nicht)
                {'nummer': '9911', 'vorname': 'Wilma', 'nachname': 'Abweichend', 'geburt': '1990-05-04'}]}))
            pg.locator('[data-fb-psuche]').fill('Abweichend')
            pg.locator('.ph-treffer li', has_text='Wilma').first.click()
            pg.locator('[data-fb-zuordnen]').get_by_text(satz).wait_for()
            self.assertIn('im Verzeichnis: wilma@example.org', pg.locator('[data-fb-zuordnen]').inner_text())
            self.passt(pg)
            # Karte unter dem Patienten
            pg.goto(f'{modul}/', wait_until='networkidle')
            pg.locator('#fb-patient .ph-wahl .pk-knopf').click()
            for feld, wert in (('nachname', 'Abweichend'), ('vorname', 'Wilma'), ('geburtsdatum', '04.05.1990')):
                pg.fill(f'#fb-patient .ph-hand input[name={feld}]', wert)
            pg.locator('#fb-patient .ph-hand button[type=submit]').click()
            pg.locator('.fb-wartet').get_by_text(satz).wait_for()
            self.passt(pg)
            self.assertEqual(self.fehler, [])
        pg.get_by_role('button', name='Ja, gehört zu').click()
        pg.wait_for_load_state('networkidle')
        self.assertIn('noch nicht übernommen', pg.locator('.fb-detail').inner_text())

    def php_weg(self):
        weg = 'Speicher::$data = $argv[1]; Speicher::pdo()->exec("DELETE FROM einladungen WHERE id = \'" . str_repeat("Q", 22) . "\'");'
        subprocess.run(['php', '-r', 'require "core/php/modul/Praxisherz.php"; require "modules/fragebogen/src/bootstrap.php"; use PraxisherzFragebogen\\Speicher; ' + weg,
                        '--', f'{self.tmp}/module/fragebogen'], cwd=ROOT, check=True)

    def test_am_bogen(self):
        for breite in (390, 1440):
            pg = self.seite(f'http://127.0.0.1:{self.ports["module"]}/fragebogen/vorlagen?id={self.bogen_id}', breite, 1000, False)
            karte = pg.locator('#fester-link')
            self.assertEqual(karte.locator('code').inner_text(), self.fest)
            self.assertEqual(karte.locator('[data-copy]').get_attribute('data-copy'), self.fest)
            r = pg.request.get(f'http://127.0.0.1:{self.ports["module"]}' + karte.locator('a', has_text='QR-Code').get_attribute('href'))
            self.assertTrue(r.ok and r.body().startswith(b'%PDF-'))
            self.passt(pg)
            self.assertEqual(self.fehler, [])


if __name__ == '__main__':
    unittest.main()
