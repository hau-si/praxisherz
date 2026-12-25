"""Auswertung im echten Browser (Chromium über Playwright) gegen die Vorschau mit erfundenen Zahlen: erstes Einlesen mit Vorschau und Frage nach dem Paket, abgelehnte Datei,
Vergleich, „Geprüft“, Aufgabe anlegen, Ziffern filtern und sortieren, Ersetzen und „Rückgängig“, Breite am Handy. Ohne Playwright übersprungen.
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
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-aw-')
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp, PHP_CLI_SERVER_WORKERS='3', PRAXISHERZ_AUSWERTUNG_JETZT=JETZT, VORSCHAU_AUSWERTUNG_LEER='1')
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
        self.assertEqual(s.input_value('[data-aw-frage] [name=hzv]'), 'BY')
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
        # Zuschläge: ohne geprüfte Regeln eine Warnung; Zwischenstand rechnet, „Bitte eintragen“ springt zum Feld
        s.goto(self.url + '/zuschlaege?q=2026-3')
        self.assertIn('Abrechnungsregeln nicht geprüft', s.inner_text('main'))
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
        s.click('.aw-fehlt li:has-text("Eingeschriebene") a >> nth=0')
        s.wait_for_selector('#f-e-AOK_BY_HZV:focus')
        self.assertEqual(self.fehler, [])
        for pfad in ('/', '/zuschlaege?q=2026-4', '/zuschlaege?q=2026-4&ansicht=voraussetzungen', '/zuschlaege?q=2026-4&ansicht=zahlen',
                     '/ziffern', '/ziffern?ansicht=gruppen', '/einlesen', '/einstellungen', '/ziffern?b=ebm&v=&z=03230&a='):
            for breite in (390, 820, 1440):
                with self.subTest(pfad=pfad, breite=breite):
                    self.breite(self.seite(pfad, breite))


if __name__ == '__main__':
    unittest.main()
