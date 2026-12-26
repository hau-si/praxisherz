"""Auswertung im echten Browser (Chromium über Playwright) gegen die Vorschau mit erfundenen Zahlen: erstes Einlesen mit Vorschau und Frage nach dem Paket, abgelehnte Datei,
Vergleich, „Geprüft“, Aufgabe anlegen, Ziffern filtern und sortieren, Ersetzen und „Rückgängig“, Breite am Handy;
Hinweise je Patient öffnen, prüfen, nächster, Suche nach Name und Ziffer.
Ohne Playwright übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_auswertung.py"""
import datetime
import os
import pathlib
import shutil
import subprocess
import sys
import tempfile
import unittest
import zoneinfo

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from test_ablaeufe import BROWSER, ROOT, freier_port, sync_playwright, warten_auf  # noqa: E402

# Montag, 05.10.2026, 10:00 Uhr: zuletzt abgeschlossen ist das 3. Quartal 2026
JETZT = str(int(datetime.datetime(2026, 10, 5, 10, 0, tzinfo=zoneinfo.ZoneInfo('Europe/Berlin')).timestamp()))


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Auswertung(unittest.TestCase):
    JETZT = JETZT
    LEER = '1'

    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-aw-')
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp, PHP_CLI_SERVER_WORKERS='3', PRAXISHERZ_AUSWERTUNG_JETZT=cls.JETZT, VORSCHAU_AUSWERTUNG_LEER=cls.LEER)
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        os.makedirs(cls.tmp + '/dateien')
        for name, art, vorher in (('ebm', 'ebm', 0), ('hzv', 'hzv', 0), ('goae', 'goae', 0), ('ebm-alt', 'ebm', 1), ('hzv-alt', 'hzv', 1), ('goae-alt', 'goae', 1)):
            subprocess.run(['php', '-r', 'require "modules/auswertung/tests/beispiel.php"; file_put_contents($argv[1], aw_beispiel($argv[2], $argv[3] === "1"));',
                            f'{cls.tmp}/dateien/{name}.csv', art, str(vorher)], cwd=ROOT, check=True)
        pathlib.Path(cls.tmp, 'dateien/patienten.csv').write_text('Ziffer;Leistungstext;Anzahl;Summe (€);Name\n1;x;1;1;Mustermann\n', encoding='utf-8')
        port = freier_port()
        cls.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT, env=env,
                                      stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
        warten_auf(port)
        cls.url = f'http://127.0.0.1:{port}/auswertung'
        cls.pw = sync_playwright().start()
        try:
            cls.browser = cls.pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox'], **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:  # kein Browser installiert
            cls.tearDownClass()
            raise unittest.SkipTest(f'Kein Browser: {e}') from None

    @classmethod
    def tearDownClass(cls):
        if getattr(cls, 'browser', None):
            cls.browser.close()
        cls.pw.stop()
        try:
            os.killpg(cls.server.pid, 15)   # auch die Kindprozesse des PHP-Servers
        except ProcessLookupError:
            pass
        cls.server.wait()
        shutil.rmtree(cls.tmp, ignore_errors=True)

    def seite(self, pfad='/', breite=1440):
        s = self.browser.new_page(viewport={'width': breite, 'height': 1000}, locale='de-DE')
        self.addCleanup(s.close)
        self.fehler = []
        s.on('pageerror', lambda e: self.fehler.append(str(e)))
        s.on('console', lambda m: self.fehler.append(m.text) if m.type == 'error' and 'Content Security' in m.text else None)
        s.goto(self.url + pfad)
        return s

    def waehlen(self, s, *namen):
        s.wait_for_selector('.aw-hinein input[type=file]', state='attached')
        s.wait_for_load_state('load')     # vorher hört das Skript der Seite noch nicht zu
        s.set_input_files('.aw-hinein input[type=file]', [f'{self.tmp}/dateien/{n}.csv' for n in namen])

    def breite(self, s):
        self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth'), s.viewport_size['width'], s.url)

    def test_ganzer_weg(self):
        s = self.seite('/')
        s.click('text=Statistik einlesen')
        # Patientenliste wird abgelehnt, ohne die anderen aufzuhalten
        self.waehlen(s, 'patienten', 'ebm', 'hzv', 'goae')
        s.wait_for_selector('.aw-vorschau li:nth-child(3)')
        self.assertIn('Angaben zu Patienten', s.inner_text('[data-aw-fehler]'))
        self.assertIn('35 Zeilen', s.inner_text('.aw-vorschau'))
        self.assertEqual(s.locator('[data-aw-uebernehmen]').inner_text().strip(), 'Alle 3 übernehmen')
        self.assertTrue(s.is_visible('[data-aw-frage]'))
        self.assertEqual(s.locator('[data-aw-frage] select').count(), 1)   # nur noch das Fach, das Bundesland kommt aus der Basis
        s.click('[data-aw-uebernehmen]')
        s.wait_for_selector('text=Noch kein Vergleich')
        self.assertIn('Größte Posten', s.inner_text('main'))
        # Vorjahr dazu; dieselbe Datei unter einem anderen Quartal wird gemeldet
        s.click('text=Früheres Quartal einlesen')
        self.assertEqual(s.input_value('[data-aw-quartal]'), '2025-3')
        self.waehlen(s, 'ebm')
        s.wait_for_selector('text=Dieselben Zahlen stehen schon unter 3. Quartal 2026')
        s.click('[data-aw-verwerfen]')
        # Dieselbe Datei zweimal in einem Zug unter zwei Quartalen
        self.waehlen(s, 'ebm-alt', 'ebm-alt')
        s.wait_for_selector('.aw-vorschau li.sperre')
        s.select_option('.aw-vorschau li:nth-child(2) select', '2025-2')
        s.wait_for_selector('text=Dieselben Zahlen wie in')
        s.click('[data-aw-verwerfen]')
        self.waehlen(s, 'ebm-alt', 'hzv-alt', 'goae-alt')
        s.wait_for_selector('.aw-vorschau li:nth-child(3)')
        s.click('[data-aw-uebernehmen]')
        s.wait_for_selector('.rueck button')
        s.goto(self.url + '/')
        self.assertIn('verglichen mit 3. Quartal 2025', s.inner_text('main'))
        # Einzelheiten, Geprüft und wieder aufheben
        s.click('.aw-karte:has-text("Weniger: Hausärztliches Gespräch")')
        s.wait_for_selector('h2:has-text("Hausärztliches Gespräch (03230)")')
        self.assertIn('−37 %', s.inner_text('.aw-einzel').replace('\u00a0', ' '))
        s.click('button:has-text("Geprüft, ist in Ordnung")')
        s.wait_for_selector('text=Als geprüft vermerkt.')
        self.assertFalse(s.is_visible('.aw-karte:has-text("Weniger: Hausärztliches Gespräch")'))
        s.click('summary:has-text("Geprüft (1)")')
        s.click('.aw-karte:has-text("Weniger: Hausärztliches Gespräch")')
        s.click('button:has-text("Aufheben")')
        s.wait_for_selector('text=Vermerk aufgehoben.')
        # Aufgabe: echtes Modul Aufgaben der Vorschau
        s.click('[data-aw-aufgabe]')
        s.wait_for_selector('#aw-aufgabe select[name=an] option', state='attached')
        self.assertIn('398 statt 512', s.input_value('#aw-aufgabe textarea'))
        s.click('#aw-aufgabe button.primary')
        s.wait_for_selector('text=Aufgabe angelegt')
        # Ziffern: suchen, filtern, sortieren
        s.goto(self.url + '/ziffern')
        alle = s.locator('.aw-tab tbody tr:visible').count()
        s.fill('[data-aw-suche]', '1410')
        self.assertEqual(s.locator('.aw-tab tbody tr:visible').count(), 3)   # EBM 01410, HZV 1410 und 01410
        s.fill('[data-aw-suche]', '')
        s.select_option('[data-aw-gruppe]', 'geriatrie')
        self.assertEqual(s.locator('.aw-tab tbody tr:visible').count(), 4)
        s.select_option('[data-aw-gruppe]', '')
        s.click('[data-aw-stark]')
        self.assertLess(s.locator('.aw-tab tbody tr:visible').count(), alle)
        s.click('[data-aw-stark]')
        s.click('th button:has-text("Anzahl")')
        self.assertEqual(s.locator('.aw-tab tbody tr:visible .aw-zi').first.inner_text(), '03040')
        s.click('.aw-tab a:text-is("03230")')
        # Am Handy gibt es keine Kopfzeile: Sortieren über die Auswahl
        h = self.seite('/ziffern', 390)
        h.select_option('.aw-reihenfolge', 'n')
        self.assertEqual(h.locator('.aw-tab tbody tr:visible .aw-zi').first.inner_text(), '03040')
        self.assertFalse(s.is_visible('.aw-reihenfolge'))
        s.wait_for_selector('#verlauf')
        # Ersetzen und Rückgängig
        s.goto(self.url + '/einlesen')
        self.waehlen(s, 'ebm-alt')
        s.wait_for_selector('text=wird ersetzt')
        self.assertEqual(s.locator('[data-aw-uebernehmen]').inner_text().strip(), 'Ersetzen')
        s.click('[data-aw-uebernehmen]')
        s.click('.rueck button')
        s.wait_for_selector('text=Rückgängig gemacht.')
        s.click('.aw-karte:has-text("Weniger: Hausärztliches Gespräch")')
        # Zuschläge: Zwischenstand rechnet, „Bitte eintragen“ springt zum Feld
        s.goto(self.url + '/zuschlaege?q=2026-3')
        self.assertIn('Regeln geprüft am', s.inner_text('main'))
        self.assertNotIn('nicht vergleichbar', s.inner_text('main'))
        s.goto(self.url + '/einlesen')
        s.select_option('[data-aw-quartal]', '2026-4')
        self.waehlen(s, 'ebm', 'hzv')
        s.wait_for_selector('.aw-vorschau li:nth-child(2)')
        s.click('[data-aw-uebernehmen]')
        s.wait_for_selector('.rueck button')
        s.goto(self.url + '/zuschlaege?q=2026-4')
        s.click('.aw-po >> nth=0')
        self.assertTrue(s.is_visible('.aw-po[open] >> text=Quelle:'))
        s.click('.aw-fehlt li:has-text("Laborfallwert") a')
        s.wait_for_selector('.aw-feld.aw-ziel #f-labor_fallwert:focus')
        s.fill('#f-labor_fallwert', '1,40')
        s.click('#zuschlaege button.primary')
        s.wait_for_selector('text=Gespeichert.')
        s.goto(self.url + '/zuschlaege?q=2026-4')
        self.assertIn('Laborbonus', s.inner_text('.aw-posten-karte >> nth=0'))
        # Offene Fragen: eine Seite, ein Knopf; was beantwortet ist, steht nicht mehr da
        s.click('.aw-hin a:has-text("Beantworten") >> nth=0')
        s.wait_for_selector('.aw-frage')
        n = s.locator('.aw-frage').count()
        s.check('#f-napa')
        s.check('#f-verah_std')
        s.click('.aw-fragen button.primary')
        s.wait_for_selector('text=Gespeichert.')
        self.assertEqual(s.locator('.aw-frage').count(), n - 2)
        s.goto(self.url + '/zuschlaege?q=2026-4')
        s.click('.aw-fehlt li:has-text("Eingeschriebene") a >> nth=0')
        s.wait_for_selector('#f-e-AOK_BY_HZV:focus')
        self.assertEqual(self.fehler, [])
        for pfad in ('/', '/zuschlaege?q=2026-4', '/zuschlaege?q=2026-4&ansicht=voraussetzungen', '/zuschlaege?q=2026-4&ansicht=zahlen', '/zuschlaege?q=2026-4&ansicht=fragen',
                     '/ziffern', '/ziffern?ansicht=gruppen', '/einlesen', '/einstellungen', '/ziffern?b=ebm&v=&z=03230&a='):
            for breite in (390, 820, 1440):
                with self.subTest(pfad=pfad, breite=breite):
                    self.breite(self.seite(pfad, breite))


class Patienten(Auswertung):
    """Hinweise je Patient mit der erfundenen Lieferung der Vorschau, am 22.12.2026."""
    JETZT = str(int(datetime.datetime(2026, 12, 22, 10, 0, tzinfo=zoneinfo.ZoneInfo('Europe/Berlin')).timestamp()))
    LEER = ''
    test_ganzer_weg = None

    def test_pruefen_und_naechster(self):
        s = self.seite('/patienten?b=quartal')
        zeilen = s.locator('.vg-liste .vg-zeile')
        vorher = zeilen.count()
        self.assertGreater(vorher, 2)
        zeilen.nth(1).click()
        s.wait_for_selector('.vg-zeile.aktiv:nth-child(2)')
        erster, danach = zeilen.nth(1).locator('strong').inner_text(), zeilen.nth(2).locator('strong').inner_text()
        self.assertIn(erster.split(',')[0], s.inner_text('#aw-patient'))
        self.assertIn('Nur eintragen, was gemacht und dokumentiert ist', s.inner_text('.aw-fest'))
        for _ in range(s.locator('.aw-punkt').count()):      # der letzte Knopf führt von selbst zum nächsten Patienten
            s.locator('.aw-punkt button[title^="Geprüft"]').first.click()
            s.wait_for_selector('text=Geprüft.')
        self.assertEqual(s.locator('.vg-zeile.aktiv strong').inner_text(), danach)
        self.assertEqual(zeilen.count(), vorher - 1)
        s.goto(self.url + '/patienten?b=fertig')
        self.assertIn(erster, s.inner_text('.vg-liste'))
        s.click('.aw-erledigt button[title="Wieder öffnen"] >> nth=0')
        s.wait_for_selector('text=Wieder offen.')
        self.assertEqual(self.fehler, [])

    def test_aufgabe_vom_fenster(self):
        """Knopf „Aufgabe für MFA“ im Fenster „Offene Ziffern“: Der Patient ist gewählt, die erste Aufgabe aufgeklappt, beim Neuladen nicht noch einmal."""
        s = self.seite('/patienten?b=quartal')
        weg = s.locator('.vg-liste .vg-zeile').nth(1).get_attribute('href').split('#')[0]
        for breite in (390, 1440):
            s = self.seite(weg.removeprefix('/auswertung') + '&aufgabe=1#aw-patient', breite)
            s.wait_for_selector('.aw-aufgabe:not([hidden])')
            self.assertEqual(s.locator('.aw-aufgabe:not([hidden])').count(), 1)
            self.assertNotIn('aufgabe=1', s.url)
            self.breite(s)
        self.assertEqual(self.fehler, [])

    def test_laut_patient(self):
        """Vorarzt und Vorsorge in anderen Praxen: beim Patienten eintragen, ändern und wieder löschen; am Handy passt alles."""
        s = self.seite('/patienten?b=quartal')
        s.click('.aw-laut summary')
        s.fill('.aw-laut input[name=checkup]', '03/2025')
        s.select_option('.aw-laut select[name=darm]', 'ja')
        s.click('.aw-laut form button')
        s.wait_for_selector('.aw-laut li:has-text("03/2025")')
        weg = s.url.removeprefix(self.url)
        s = self.seite(weg, 390)
        s.click('.aw-laut summary')
        self.breite(s)
        if os.environ.get('PH_BILDER'):
            s.locator('.aw-laut').screenshot(path=os.environ['PH_BILDER'] + '/laut-patient-390.png')
        s.fill('.aw-laut input[name=checkup]', '')
        s.select_option('.aw-laut select[name=darm]', '')
        s.click('.aw-laut form button')
        s.wait_for_selector('.aw-laut:has-text("Noch nichts bekannt")')
        self.assertEqual(self.fehler, [])

    def test_suche(self):
        s = self.seite('/patienten?b=quartal')
        s.fill('.aw-patsuche input', 'Beispiel')
        s.wait_for_selector('.vg-liste:not(:has-text("Muster, Hanna"))')
        self.assertIn('Beispiel, Karl', s.inner_text('.vg-liste'))
        self.assertNotIn('Beispiel', s.url)                  # der Suchtext steht nie in der Adresse
        s.goto(self.url + '/patienten/suche')
        s.click('.aw-sgruppen a:has-text("Geriatrie")')
        s.wait_for_selector('.aw-leute')
        self.assertIn('Probst, Ilse', s.inner_text('.aw-leute'))
        s.fill('.aw-sform input[name=z]', '03220')
        s.click('.aw-sform button:has-text("Suchen")')
        s.wait_for_selector('.aw-leute a:has-text("Vorlage, Renate")')
        self.assertNotIn('Muster, Hanna', s.inner_text('.aw-leute'))
        s.click('.aw-leute a:has-text("Vorlage, Renate")')
        s.wait_for_selector('#aw-patient:has-text("Vorlage")')
        self.assertEqual(self.fehler, [])

    @unittest.skipUnless(shutil.which('pdftotext'), 'pdftotext fehlt')
    def test_vergleich_mit_der_fachgruppe(self):
        for name, art, quartal, dazu in (('hw0021', 'aw_hw0021', '3/2026', '[]'), ('hw0024', 'aw_hw0024', '3/2026', '[]'),
                                         ('kaputt', 'aw_hw0021', '3/2026', '["summe" => ["20" => 1]]')):
            subprocess.run(['php', '-r', 'require "modules/auswertung/src/bootstrap.php"; require "modules/auswertung/tests/beispiel-pruefstelle.php"; '
                            f'file_put_contents($argv[1], {art}("{quartal}", {dazu}));', f'{self.tmp}/dateien/{name}.pdf'], cwd=ROOT, check=True)
        s = self.seite('/einlesen')
        with s.expect_response('**/einlesen/pruefstelle') as antwort:
            s.set_input_files('.aw-hinein input[type=file]', f'{self.tmp}/dateien/kaputt.pdf')
        self.assertEqual(antwort.value.status, 422)
        s.wait_for_selector('[data-aw-fehler]:has-text("Summe einer Leistungsgruppe")')
        self.fehler.clear()                                  # der Browser meldet die abgelehnte Datei auch in der Konsole
        s.set_input_files('.aw-hinein input[type=file]', [f'{self.tmp}/dateien/hw0021.pdf', f'{self.tmp}/dateien/hw0024.pdf'])
        s.wait_for_selector('#pruefstelle:has-text("3. Quartal 2026")')
        s.goto(self.url + '/ziffern?q=2026-3&ansicht=vergleich')
        self.assertIn('Über der Schwelle', s.inner_text('.aw-kasten.rot'))
        s.click('[data-aw-lage=oefter]')
        self.assertIn('von', s.inner_text('[data-aw-zahl]'))
        self.assertTrue(s.locator('[data-aw-tab] tr[data-z="35100"]').is_visible())
        self.assertFalse(s.locator('[data-aw-tab] tr[data-z="01732"]').is_visible())
        s.click('[data-aw-lage=seltener]')
        self.assertFalse(s.locator('[data-aw-tab] tr[data-z="35100"]').is_visible())
        s.click('[data-aw-lage=seltener]')
        s.click('[data-aw-tab] tr[data-z="35100"] a')
        s.wait_for_selector('#verlauf')
        self.assertEqual(self.fehler, [])

    def test_viele_bescheide(self):
        with tempfile.TemporaryDirectory() as ordner:
            subprocess.run(['php', '-r', '''require $argv[1] . "/beispiel-bescheide.php"; $n = 0;
                foreach (["2/2026", "1/2026"] as $q)
                    foreach ([["AOK Bayern", "AOK BY S15"], ["TK", "TK"], ["EK Bayern", "EK BY S12"], ["BKK Bayern", "BKK BY"]] as [$v, $b])
                        file_put_contents($argv[2] . "/nachweis-" . ++$n . ".pdf", aw_nachweis(["vertrag" => $v, "buchung" => $b, "quartal" => $q]));
                file_put_contents($argv[2] . "/kv.pdf", aw_honorar()); file_put_contents($argv[2] . "/napa.pdf", aw_bewertung());
                file_put_contents($argv[2] . "/nachweis-3a.pdf", "%PDF-1.4 kaputt");
                file_put_contents($argv[2] . "/zweiter-arzt.pdf", aw_nachweis(["eingeschrieben" => 40, "haevg" => "0888882", "lanr" => "888888802"]));''',
                            os.path.join(ROOT, 'modules/auswertung/tests'), ordner], check=True)
            dateien = [os.path.join(ordner, d) for d in sorted(os.listdir(ordner))]
            s = self.seite('/bescheide')
            s.wait_for_load_state('load')
            s.set_input_files('[data-aw-bescheide] input[type=file]', dateien)
            s.locator('[data-aw-weiter]').wait_for(state='visible', timeout=60000)
        self.assertEqual(s.inner_text('[data-aw-fortschritt]'), 'Fertig: 11 von 12 gelesen.')          # der Nachweis eines zweiten Arztes kommt dazu
        self.assertIn('Nachweis eines weiteren Arztes', s.locator('.aw-ergebnisse li', has_text='zweiter-arzt').inner_text())
        self.assertEqual((s.locator('.aw-ergebnisse li').count(), s.locator('.aw-ergebnisse li.err').count()), (12, 1))
        s.click('[data-aw-weiter] a')
        self.assertIn('Werte übernehmen', s.inner_text('#werte'))
        self.assertNotIn('nachweis-1', s.content())           # Dateinamen nur im Browser
        s.click('#werte form button.primary')
        s.locator('p.notice[role=status]').wait_for()
        for breite in (390, 820, 1440):
            with self.subTest(breite=breite):
                s = self.seite('/bescheide?q=2026-2', breite)
                s.eval_on_selector_all('details', 'l => l.forEach((d) => { d.open = !d.closest(".aw-aelter, header, nav"); })')
                self.breite(s)
                if os.environ.get('AW_BILDER'):
                    s.screenshot(path=os.path.join(os.environ['AW_BILDER'], f'bescheide-{breite}.png'), full_page=True)

    def test_breite(self):
        for pfad in ('/ziffern?ansicht=vergleich', '/ziffern?ansicht=vergleich&z=35100&arzt=MM', '/ziffern?ansicht=grenzen', '/ziffern?ansicht=grenzen&g=03230',
                     '/ziffern?ansicht=grenzen&g=35110', '/einlesen', '/uebersicht', '/uebersicht?k=hzv',
                     '/patienten?b=quartal', '/patienten/suche?z=03220', '/patienten/listen?l=dmp', '/patienten/regeln', '/sicherung', '/bescheide'):
            for breite in (390, 820, 1440):
                with self.subTest(pfad=pfad, breite=breite):
                    s = self.seite(pfad, breite)
                    self.breite(s)
                    if os.environ.get('AW_BILDER') and breite != 820:
                        s.screenshot(path=os.path.join(os.environ['AW_BILDER'], f'{breite}{pfad.replace("/", "_").replace("?", "-")}.png'), full_page=True)


class Uebersicht(Auswertung):
    """Übersicht mit vielen erfundenen Patienten, am 22.12.2026: Kacheln, Abrechnung prüfen, Grenzen, Kalender, Alter, Liste je Regel."""
    JETZT = Patienten.JETZT
    LEER = ''
    test_ganzer_weg = None

    @classmethod
    def setUpClass(cls):
        os.environ['VORSCHAU_AUSWERTUNG_VIELE'] = '1'
        try:
            super().setUpClass()
        finally:
            del os.environ['VORSCHAU_AUSWERTUNG_VIELE']

    def test_uebersicht(self):
        s = self.seite('/uebersicht')
        self.assertEqual(s.locator('.aw-kachel').count(), 4)
        text = s.inner_text('main.modul')
        for name in ('Mustermann', 'Musterfrau', 'Beispiel 0', 'Muster, Hanna'):
            self.assertNotIn(name, text)                     # nie ein Patient
        self.assertEqual(s.locator('.aw-monate table').count(), 3)
        self.assertGreater(s.locator('.aw-monate td.lang').count(), 0)
        self.assertEqual(s.locator('.aw-alter tbody tr').count(), 5)
        self.assertGreater(s.locator('.aw-linie.aw-c-davor').count(), 0)
        self.assertRegex(s.inner_text('.aw-bereiche .aw-rg'), r'(?s)In Rechnung gestellt.*€.*bezahlt.*€.*offen.*€')
        self.assertIn('ohne Betrag', s.inner_text('.aw-g-potenzial'))
        self.assertNotIn('€', s.inner_text('.aw-g-potenzial'))
        s.click('.aw-jeregel [data-aw-nach=n] button')       # sortieren
        zahlen = [int(x) for x in s.eval_on_selector_all('.aw-jeregel tbody tr', 'l => l.map((x) => x.dataset.n)')]
        self.assertEqual(zahlen, sorted(zahlen, reverse=True))
        n = int(s.inner_text('.aw-g-nachtrag td:nth-child(2)'))
        s.click('.aw-g-nachtrag td:nth-child(2) a')          # die Zahl führt zu genau diesen Patienten
        s.wait_for_selector('.vg-liste a.vg-zeile')
        self.assertIn('art=nachtrag&wo=kv', s.url)
        self.assertEqual(s.locator('.vg-liste a.vg-zeile').count(), n)
        s.goto(self.url + '/uebersicht')
        s.click('.aw-kachel:nth-child(3)')                   # Kachel als Schalter
        self.assertIn('KV: Euro je Fall', s.inner_text('.aw-bild h2'))
        s.click('.aw-grenze a')
        self.assertIn('ansicht=grenzen&g=03230', s.url)
        s.goto(self.url + '/uebersicht')
        s.click('.aw-werkzeug .schalter')                    # Beträge ausblenden
        self.assertNotRegex(s.inner_text('main.modul'), r'\d €')
        self.assertEqual(s.locator('.aw-rg').count(), 0)
        self.assertEqual(self.fehler, [])

    def test_breite(self):
        for pfad in ('/ziffern?ansicht=grenzen', '/uebersicht', '/uebersicht?k=faelle'):
            for breite in (390, 820, 1100, 1440):
                with self.subTest(pfad=pfad, breite=breite):
                    s = self.seite(pfad, breite)
                    self.breite(s)
                    zu_breit = s.eval_on_selector_all('.aw-ueb .card, .aw-ueb table, .aw-regeln .aw-rolle',
                                                      'l => l.filter((x) => x.scrollWidth > x.clientWidth + 1).map((x) => x.className || x.parentElement.className)')
                    self.assertEqual(zu_breit, [])           # nichts abgeschnitten
                    if os.environ.get('AW_BILDER'):
                        s.screenshot(path=os.path.join(os.environ['AW_BILDER'], f'uebersicht{pfad[11:].replace("?", "-")}-{breite}.png'), full_page=True)


if __name__ == '__main__':
    unittest.main()
