"""Auswertung im echten Browser (Chromium über Playwright) gegen die Vorschau mit erfundenen Zahlen: erstes Einlesen mit Vorschau und Frage nach dem Paket, abgelehnte Datei,
Vergleich, „Geprüft“, Aufgabe anlegen, Ziffern filtern und sortieren, Ersetzen und „Rückgängig“, Breite am Handy;
Hinweise je Patient öffnen, prüfen, nächster, Suche nach Name und Ziffer.
Ohne Playwright übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_auswertung.py"""
import datetime
import os
import pathlib
import re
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


# Diese Prüfungen brauchen die ganzen Regelpakete (docs/LIZENZ.md); alles andere läuft mit den erfundenen Beispielen unter modules/auswertung/tests/beispiel
NUR_MIT_ZUSATZ = unittest.skipUnless(os.path.isdir(os.path.join(os.environ.get('PRAXISHERZ_ZUSATZ') or '/keine', 'pakete')), 'übersprungen: PRAXISHERZ_ZUSATZ fehlt')


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Auswertung(unittest.TestCase):
    JETZT = JETZT
    LEER = '1'
    PAKETE = ''                                  # Ordner der nicht mitgelieferten Regelpakete, leer = scripts/modul-vorschau/regelpakete.php

    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-aw-')
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp, PHP_CLI_SERVER_WORKERS='3', PRAXISHERZ_AUSWERTUNG_JETZT=cls.JETZT, VORSCHAU_AUSWERTUNG_LEER=cls.LEER)
        if cls.PAKETE:
            env['PRAXISHERZ_REGELPAKETE_BESTAND'] = cls.PAKETE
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

    @NUR_MIT_ZUSATZ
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
        s.click('nav.unter-reiter a:has-text("Umsatz")')
        s.wait_for_selector('text=Größte Posten')
        self.assertIn('Größte Posten', s.inner_text('main'))
        # Vorjahr dazu; dieselbe Datei unter einem anderen Quartal wird gemeldet
        s.click('nav.unter-reiter a:has-text("Überblick")')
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
        s.click('nav.vg-reiter a:has-text("Veränderungen")')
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
        s.click('nav.vg-reiter a:has-text("Veränderungen")')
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
        zeilen.nth(1).locator('a').click()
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

    def schalten(self, s, wo, bild=''):
        """Klick auf einen Schalter und Bild danach (PH_BILDER)"""
        s.locator(wo).first.click()
        s.wait_for_load_state('load')
        if bild and os.environ.get('PH_BILDER'):
            s.screenshot(path=os.environ['PH_BILDER'] + '/' + bild)

    @NUR_MIT_ZUSATZ
    def test_ziffer_nicht_benutzt(self):
        """„In unserer Praxis nicht benutzt“: am Vorschlag aus, Rückgängig, an der Ziffer aus und wieder ein, Liste mit Suche; PC und Handy."""
        for breite in (1440, 390):
            s = self.seite('/patienten?b=quartal', breite)
            s.click('.vg-liste a:has-text("Probst, Ilse")')
            s.wait_for_selector('#aw-patient:has-text("Probst")')
            s.click('.aw-punkt .aw-wahl > summary')
            self.breite(s)
            knopf = s.locator('.aw-zmenue button:has-text("Ziffer 03360 bei uns nicht benutzt")')
            kasten = knopf.bounding_box()
            self.assertTrue(kasten['x'] >= 0 and kasten['x'] + kasten['width'] <= breite, kasten)
            self.schalten(s, '.aw-zmenue button:has-text("Ziffer 03360 bei uns nicht benutzt")')
            s.wait_for_selector('.notice:has-text("Ziffer 03360 (KV): keine Vorschläge mehr.")')
            self.frei(s, 'button.aw-rueck')
            # Die Frage bleibt mit der anderen Ziffer stehen, das Menü ist wieder zu
            self.assertEqual(s.locator('.aw-punkt .aw-z').all_inner_texts(), ['03362'])
            self.assertFalse(s.locator('.aw-zmenue').first.is_visible())
            self.schalten(s, 'button.aw-rueck')
            s.wait_for_selector('.notice:has-text("Vorschläge wieder eingeschaltet.")')
            self.assertEqual(s.locator('.aw-punkt .aw-z').all_inner_texts(), ['03360', '03362'])
            self.assertIn('Probst', s.inner_text('#aw-patient'))
        s = self.seite('/ziffern?b=ebm&z=01732')
        schalter = '#verlauf .aw-zschalt button.schalter'
        self.assertEqual(s.get_attribute(schalter, 'aria-checked'), 'true')
        self.schalten(s, '#verlauf .aw-zueberall button')
        self.assertEqual(s.get_attribute(schalter, 'aria-checked'), 'false')
        s.goto(self.url + '/einstellungen#ziffern-aus')
        s.wait_for_selector('#ziffern-aus .aw-zliste')
        alle = s.locator('.aw-zliste > li').count()
        self.assertGreater(alle, 5)
        s.fill('[data-aw-aussuche]', 'untersuchung aok')
        self.assertEqual(s.locator('.aw-zliste > li:visible').count(), 1)
        s.fill('[data-aw-aussuche]', 'gibt es nicht')
        self.assertTrue(s.is_visible('[data-aw-auskeine]'))
        s.fill('[data-aw-aussuche]', '')
        self.schalten(s, '.aw-zliste button.schalter', 'nicht-benutzt.png')
        self.assertEqual(s.locator('.aw-zliste > li').count(), alle - 1)
        s.goto(self.url + '/ziffern?b=ebm&z=01732')
        while s.locator('#verlauf .aw-zueberall button:has-text("wieder")').count():
            self.schalten(s, '#verlauf .aw-zueberall button')
        if s.get_attribute(schalter, 'aria-checked') == 'false':
            self.schalten(s, schalter)
        self.assertEqual(self.fehler, [])

    def frei(self, s, wo):
        """Der Knopf ist zu sehen und wird von nichts verdeckt (am Handy liegt unten die Leiste)"""
        s.wait_for_selector(wo)
        s.wait_for_timeout(600)
        self.assertTrue(s.locator(wo).evaluate('''e => { const r = e.getBoundingClientRect();
            return e.contains(document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2)); }'''), wo)

    def test_menue_in_der_liste(self):
        """Chronikerliste: Der Knopf bleibt beim Öffnen stehen, Esc und ein Klick daneben schließen; Rückgängig führt in die Liste zurück und liegt frei."""
        for breite in (1440, 390):
            s = self.seite('/patienten/listen?l=chroniker&g=fehlt', breite)
            weg = s.url
            wahl = s.locator('.aw-chronik .aw-wahl:has(.aw-zmenue) > summary').first
            wahl.evaluate("e => e.scrollIntoView({block: 'center'})")
            wo = wahl.bounding_box()
            wahl.click()
            self.assertEqual(wahl.bounding_box(), wo)
            kasten = s.locator('.aw-wahl[open] > div').bounding_box()
            self.assertTrue(kasten['y'] >= wo['y'] + wo['height'] - 1 and kasten['x'] >= 0 and kasten['x'] + kasten['width'] <= breite, kasten)
            self.breite(s)
            s.keyboard.press('Escape')
            self.assertEqual(s.locator('.aw-wahl[open]').count(), 0)
            self.assertEqual(s.evaluate('document.activeElement.tagName'), 'SUMMARY')
            wahl.click()
            s.locator('.aw-chronik td').first.click(position={'x': 2, 'y': 2})
            self.assertEqual(s.locator('.aw-wahl[open]').count(), 0)
            wahl.click()
            self.schalten(s, '.aw-wahl[open] button.aw-zaus')
            self.frei(s, 'button.aw-rueck')
            self.schalten(s, 'button.aw-rueck')
            s.wait_for_selector('.notice:has-text("wieder eingeschaltet")')
            self.assertEqual(s.url.split('?')[0], weg.split('?')[0])
            self.assertIn('l=chroniker', s.url)
            s.close()
        # „Hinweis“ steht beim Namen: Nichts liegt unter der festen Spalte mit den Knöpfen
        s = self.seite('/patienten/listen?l=chroniker&g=fehlt', 1400)
        self.assertTrue(s.evaluate('''() => { const t = document.querySelector('.aw-chronik'), z = t.querySelector('tbody tr');
            return t.parentElement.scrollWidth <= t.parentElement.clientWidth && z.querySelector('.aw-satz').getBoundingClientRect().width > 200; }'''))
        self.assertEqual(self.fehler, [])

    def test_ziffer_ohne_vorschlag(self):
        """Nie abgerechnete Ziffer: am Ende von „Je Regel“ ausschalten, mit Rückgängig in beide Richtungen; „noch nie abgerechnet“ am Handy."""
        for breite in (1440, 390):
            s = self.seite('/patienten/uebersicht#ziffern-aus', breite)
            if s.locator('#ziffern-aus').get_attribute('open') is None:
                s.click('#ziffern-aus > summary')
            self.breite(s)
            s.select_option('.aw-zwahl select', 'ebm||38100')
            self.schalten(s, '.aw-zwahl button')
            self.frei(s, 'button.aw-rueck')
            self.assertEqual(s.locator('.aw-zwahl option[value="ebm||38100"]').count(), 0)
            self.schalten(s, 'button.aw-rueck')
            self.assertEqual(s.locator('.aw-zwahl option[value="ebm||38100"]').count(), 1)
            s.close()
            s = self.seite('/patienten/uebersicht#nochnie', breite)
            if not s.locator('.aw-neu li').first.is_visible():
                s.click('#nochnie > summary')
            self.schalten(s, '.aw-neu li button[value=ziffer-aus], .aw-neu li form:has(input[value=ziffer-aus]) button')
            self.frei(s, 'button.aw-rueck')
            self.schalten(s, 'button.aw-rueck')
            s.close()
        self.assertEqual(self.fehler, [])

    def test_akte_gesperrt_sagt_warum(self):
        s = self.seite('/patienten/listen?l=chroniker', 390)
        s.evaluate('''() => { const a = document.querySelector('.akte-zeile'), b = a.querySelector('button'); delete a.dataset.pkModul;
            a.dataset.gesperrt = 'Steht nicht im Patientenverzeichnis.'; b.setAttribute('aria-disabled', 'true'); }''')
        s.locator('.akte-zeile > button').first.focus()
        s.keyboard.press('Enter')
        s.click('.error.schwebt:has-text("Steht nicht im Patientenverzeichnis.")')
        self.assertEqual(s.locator('.schwebt').count(), 0)
        self.assertEqual(self.fehler, [])

    @staticmethod
    def akte_nachstellen(s, anfragen, antwort):
        s.route('**/arbeitsplatz/akte', lambda r: (anfragen.append(r.request.post_data_json), r.fulfill(status=antwort[0], json=antwort[1])))

    @NUR_MIT_ZUSATZ
    def test_akte_aus_jeder_liste(self):
        """Ein Klick öffnet die Akte: Die Liste bleibt offen und steht still, der Knopf sagt Bescheid; ohne erkannten PC steht der Weg da."""
        gut = {'ok': True, 'platz': 'Empfang'}
        for breite in (1440, 390):
            for pfad in ('/patienten?b=quartal', '/patienten/listen?l=chroniker', '/patienten/listen?l=vorsorge', '/patienten/listen?l=hzv',
                         '/dmp', '/patienten/suche?z=03230'):
                s = self.seite(pfad, breite)
                anfragen, antwort = [], [200, gut]
                self.akte_nachstellen(s, anfragen, antwort)
                knopf = s.locator('.akte-zeile > button').last
                knopf.scroll_into_view_if_needed()
                kasten, y, weg = knopf.bounding_box(), s.evaluate('scrollY'), s.url
                self.assertTrue(kasten['width'] >= 34 and kasten['height'] >= 34 and kasten['x'] + kasten['width'] <= breite, (pfad, kasten))
                knopf.focus()
                s.keyboard.press('Enter')
                s.wait_for_selector('.notice.schwebt:has-text("Akte wird in T2med geöffnet (Empfang).")')
                self.assertEqual(knopf.get_attribute('class').split()[-1], 'ok')
                self.assertEqual((s.evaluate('scrollY'), s.url), (y, weg), pfad)
                self.assertEqual([sorted(a) for a in anfragen], [['csrf', 'modul', 'patientennummer']])
                self.assertNotIn(anfragen[0]['patientennummer'], s.url + s.inner_text('.schwebt'))
                antwort[:] = [409, {'error': 'Dieser PC ist noch nicht erkannt.', 'waehlen': True}]
                s.keyboard.press('Enter')
                s.wait_for_selector('.error.schwebt a:has-text("PC von Hand wählen")')
                self.assertEqual(s.evaluate('scrollY'), y, pfad)
                self.breite(s)
                s.close()
        self.assertEqual(self.fehler, [])

    def test_aufgabe_vom_fenster(self):
        """Knopf „Aufgabe für MFA“ im Fenster „Offene Ziffern“: Der Patient ist gewählt, die erste Aufgabe aufgeklappt, beim Neuladen nicht noch einmal."""
        s = self.seite('/patienten?b=quartal')
        weg = s.locator('.vg-liste .vg-zeile > a').nth(1).get_attribute('href').split('#')[0]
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
        s.wait_for_selector('.aw-laut li', state='detached')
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
    @NUR_MIT_ZUSATZ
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

    @NUR_MIT_ZUSATZ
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
                     '/ziffern?ansicht=grenzen&g=35110', '/einlesen', '/uebersicht', '/uebersicht?ansicht=umsatz&k=hzv', '/uebersicht?ansicht=grenzen',
                     '/uebersicht?ansicht=veraenderungen', '/uebersicht?ansicht=praxis',
                     '/patienten?b=quartal', '/patienten/suche?z=03220', '/dmp', '/dmp?r=kandidaten', '/dmp?r=ab', '/patienten/regeln', '/sicherung', '/bescheide'):
            for breite in (390, 820, 1440):
                with self.subTest(pfad=pfad, breite=breite):
                    s = self.seite(pfad, breite)
                    self.breite(s)
                    if os.environ.get('AW_BILDER') and breite != 820:
                        s.screenshot(path=os.path.join(os.environ['AW_BILDER'], f'{breite}{pfad.replace("/", "_").replace("?", "-")}.png'), full_page=True)


class Dmp(Auswertung):
    """Seite „DMP“ am 12.01.2027 mit erfundenen Patienten: Filter, Suche, Kasten, Angehakte, Rückgängig, Patientenansicht."""
    JETZT = str(int(datetime.datetime(2027, 1, 12, 9, 30, tzinfo=zoneinfo.ZoneInfo('Europe/Berlin')).timestamp()))
    LEER = ''
    test_ganzer_weg = None

    @classmethod
    def setUpClass(cls):
        os.environ['VORSCHAU_AUSWERTUNG_DMP'] = '1'
        try:
            super().setUpClass()
        finally:
            del os.environ['VORSCHAU_AUSWERTUNG_DMP']

    def test_filter_und_suche(self):
        s = self.seite('/dmp')
        alle = s.locator('.dm-r').count()
        s.select_option('.dm-filter [name=f]', label='Asthma')          # gilt sofort
        s.wait_for_url('**f=4')
        self.assertNotIn('s=', s.url)                                   # leere Filter stehen nicht in der Adresse
        s.select_option('.dm-filter [name=t]', label='Ohne Termin')
        s.wait_for_url('**f=4&t=ohne')
        self.assertIn('Asthma, ohne Termin.', s.inner_text('[data-dm-satz]'))
        self.assertLess(s.locator('.dm-r').count(), alle)
        wort = s.locator('[data-dm-suche]')
        wort.press_sequentially('Musterfeld')
        s.wait_for_selector('[data-dm-satz]:has-text("Ein Treffer, ohne die Filter.")')
        self.assertIn('Musterfeld, Kurt', s.inner_text('[data-dm-zeilen]'))
        self.assertNotIn('Musterfeld', s.url)
        wort.fill('')
        s.wait_for_selector('[data-dm-satz]:has-text("Asthma, ohne Termin.")')
        s.click('text=Alle Filter weg')
        s.wait_for_url('**/dmp')
        s.click('.aw-kachel:has-text("Ansprechen")')
        s.wait_for_url('**r=kandidaten')
        self.assertEqual(s.locator('.aw-kachel[aria-current]').count(), 1)
        self.assertEqual(self.fehler, [])

    def test_zeile(self):
        for breite in (1440, 390):
            s = self.seite('/dmp', breite)
            z = s.locator('.dm-r', has_text='Dummy, Bruno')
            z.get_by_role('button', name='Einladen').click()
            z.locator('.dm-sms').wait_for()
            self.assertNotIn('DMP', z.locator('.dm-sms').inner_text())
            self.breite(s)
            z.get_by_role('button', name='Mehr').click()
            z.locator('[data-dm-kasten] >> text=Will kein DMP').wait_for()
            self.assertEqual(z.locator('.dm-q').count(), 0)                 # die Quartale stehen schon in der Zeile
            self.assertEqual(z.locator('.dm-f').count(), 5)
            self.assertEqual(s.locator('[data-dm-kasten]').count(), 1)      # immer nur einer offen
            self.breite(s)
            s.keyboard.press('Escape')
            self.assertEqual(s.locator('[data-dm-kasten]').count(), 0)
            z.get_by_role('button', name='Mehr').click()
            z.get_by_role('button', name='Will kein DMP').click()
            z.locator('label:has-text("Alle Programme") input').check()
            z.get_by_role('button', name='Speichern').click()
            s.wait_for_selector('[role=status]:has-text("Vermerkt.")')
            self.assertEqual(s.locator('.dm-r', has_text='Dummy, Bruno').count(), 0)
            self.assertNotIn('DMP', s.url.split('ok=')[-1])
            s.click('.aw-rueck')
            s.wait_for_selector('[role=status]:has-text("Zurückgenommen.")')
            self.assertEqual(s.locator('.dm-r', has_text='Dummy, Bruno').count(), 1)
        self.assertEqual(self.fehler, [])

    def test_erledigt(self):
        s = self.seite('/dmp')
        z = s.locator('.dm-r', has_text='Vierling, Vera')
        offen = z.locator('button.dm-f').count()
        self.assertGreater(offen, 1)
        z.scroll_into_view_if_needed()
        s.wait_for_timeout(300)
        oben = z.bounding_box()['y']
        z.locator('button.dm-f').nth(1).click()                         # nur dieses Programm
        s.wait_for_selector('.aw-rueck')
        s.wait_for_timeout(600)
        self.assertEqual(z.locator('.dm-f.vermerkt').count(), 1)
        self.assertLess(abs(z.bounding_box()['y'] - oben), 60)          # die Seite springt nicht
        z.locator('.dm-i').first.hover()
        self.assertTrue(z.locator('.dm-it').first.is_visible())
        s.mouse.move(5, 5)
        z.locator('.dm-ib').first.focus()
        self.assertTrue(z.locator('.dm-it').first.is_visible())
        s.keyboard.press('Escape')
        self.assertFalse(z.locator('.dm-it').first.is_visible())
        z.locator('.dm-a button.primary').click()                       # alle übrigen
        z.wait_for(state='detached')
        s.click('.aw-rueck')
        z.wait_for()
        self.assertEqual(z.locator('button.dm-f').count(), offen)
        self.assertEqual(self.fehler, [])

    def test_stelle_bleibt(self):
        for breite in (1440, 390):
            s = self.seite('/dmp', breite)
            z = s.locator('.dm-r', has_text='Vierling, Vera')
            for knopf in ('button.dm-f.jetzt', '.dm-ab button:not(.an)'):       # ein Programm erledigt, Abstand geändert
                s.wait_for_load_state('load')
                z.evaluate("(e) => e.scrollIntoView({ block: 'center' })")
                s.wait_for_timeout(300)
                oben = z.bounding_box()['y']
                z.locator(knopf).first.click()
                s.wait_for_selector('.notice:has-text("Vierling, Vera:") .aw-rueck')
                self.assertNotIn('Vierling', s.url)
                s.wait_for_timeout(1700)                                        # so lange hält core.js die Stelle
                self.assertLess(abs(z.bounding_box()['y'] - oben), 4)
                self.assertTrue(s.locator('.aw-rueck').is_visible())
                s.click('.aw-rueck')
                s.wait_for_selector('.notice:has-text("Wieder offen."), .notice:has-text("Zurückgenommen."), .notice:has-text("Gemerkt")')
                s.wait_for_timeout(1700)
                self.assertTrue(0 < z.bounding_box()['y'] < s.viewport_size['height'], 'nach „Rückgängig“ ist der Patient im Bild')
        self.assertEqual(self.fehler, [])

    def test_i_und_kasten(self):
        s = self.seite('/dmp')
        s.wait_for_load_state('load')
        i = s.locator('.dm-r', has_text='Baustein, Agnes').locator('.dm-i').first
        i.evaluate("(e) => scrollBy(0, e.getBoundingClientRect().bottom - innerHeight + 60)")
        i.hover()
        kasten = i.locator('.dm-it').bounding_box()
        self.assertLess(kasten['y'] + kasten['height'], s.locator('[data-dm-viele]').bounding_box()['y'] + 1)      # nach oben, nicht hinter der Leiste
        for breite in (768, 1024, 1440):
            s = self.seite('/dmp', breite)
            z = s.locator('.dm-r', has_text='Dummy, Bruno')
            knopf = z.locator('[data-dm-auf=einladen]')
            knopf.click()
            z.locator('[data-dm-kasten] .dm-sms').wait_for()
            self.assertGreater(z.locator('[data-dm-kasten]').bounding_box()['width'], z.bounding_box()['width'] - 32)      # ganze Breite
            s.wait_for_timeout(300)
            self.assertEqual(knopf.evaluate('(e) => [getComputedStyle(e).color, getComputedStyle(e).backgroundColor]'), ['rgb(255, 255, 255)', 'rgb(22, 80, 63)'])
        s = self.seite('/dmp', 1024)
        z = s.locator('.dm-r', has_text='Dummy, Bruno')
        self.assertLess(z.bounding_box()['height'], 130)                        # Name, „Zuletzt da“ und Knöpfe nebeneinander
        s = self.seite('/dmp', 1440)
        s.locator('.dm-n strong').first.evaluate("(e) => { e.textContent = 'Donaudampfschifffahrtskapitän, Anna'; }")
        self.assertTrue(s.locator('.dm-n').first.evaluate('(e) => e.scrollWidth <= e.clientWidth + 1'))
        self.assertEqual(self.fehler, [])

    def test_mehrere(self):
        s = self.seite('/dmp')
        leiste = s.locator('[data-dm-viele]')
        self.assertFalse(leiste.get_by_role('button', name='Nur anrufen').is_visible())
        for name in ('Baustein, Agnes', 'Gestern, Emma'):
            s.locator('.dm-r', has_text=name).locator('input[name="p[]"]').check()
        self.assertIn('2 angehakt', leiste.inner_text())
        leiste.get_by_role('button', name='Nur anrufen').click()
        s.wait_for_selector('[data-stelle-neu]:has-text("Heute weitergegeben:")')
        self.assertIn('für die Anrufliste weitergegeben', s.inner_text('.dm-liste'))
        self.assertEqual(self.fehler, [])

    def test_tastatur(self):
        s = self.seite('/dmp')
        s.focus('.dm-filter [name=f]')
        s.keyboard.press('ArrowDown')
        s.keyboard.press('ArrowDown')
        s.wait_for_timeout(400)
        self.assertTrue(s.url.endswith('/dmp'), s.url)                  # beim Blättern lädt nichts neu
        s.keyboard.press('Enter')
        s.wait_for_url('**f=*')
        s.wait_for_selector('.dm-filter [name=f]:focus')                # der Fokus steht wieder im Filter
        s = self.seite('/dmp')
        vorher = s.locator('.dm-r').count()
        s.locator('[data-dm-suche]').press_sequentially('Musterfeld')
        s.wait_for_selector('[data-dm-satz]:has-text("Ein Treffer")')
        s.keyboard.press('Escape')
        s.wait_for_selector('[data-dm-satz]:has-text("in diesem Quartal dran")')
        self.assertEqual(s.locator('.dm-r').count(), vorher)
        s.evaluate('document.activeElement.blur()')
        s.keyboard.press('j')
        s.wait_for_selector('.dm-r:focus-within')                       # J springt von Patient zu Patient, nicht auf Überschriften
        erste = s.evaluate('document.activeElement.closest(".dm-r").dataset.dmP')
        s.keyboard.press('j')
        self.assertNotEqual(erste, s.evaluate('document.activeElement.closest(".dm-r").dataset.dmP'))
        self.assertEqual(self.fehler, [])

    def test_einladen_rueckgaengig(self):
        s = self.seite('/dmp')
        vorher = s.inner_text('.aw-kachel:has-text("Noch einladen") strong')
        s.locator('.dm-frist button.primary').click()
        s.click('.loeschen-frage button[title="Ja"]')
        s.wait_for_selector('text=Diese Woche schon')
        self.assertNotEqual(vorher, s.inner_text('.aw-kachel:has-text("Noch einladen") strong'))
        s.click('.aw-rueck')
        s.wait_for_selector('[role=status]:has-text("zurückgenommen."), [role=status]:has-text("Zurückgenommen.")')
        self.assertEqual(vorher, s.inner_text('.aw-kachel:has-text("Noch einladen") strong'))
        self.assertEqual(self.fehler, [])

    def test_tablet(self):
        for breite in (768, 820, 1024):
            s = self.seite('/dmp', breite)
            z = s.locator('.dm-r:has(input[name="p[]"])').first
            self.assertGreater(z.locator('.dm-p').bounding_box()['width'], 240)
            s.evaluate('window.scrollTo(0, 0)')
            z.locator('input[name="p[]"]').check()
            leiste = s.locator('[data-dm-viele]').bounding_box()
            self.assertLess(abs(leiste['y'] + leiste['height'] - s.viewport_size['height']), 12)      # ganz unten, ohne Lücke
            self.breite(s)

    def test_tablet_karte(self):
        """Text der DMP-Karte und große Zahlen bleiben in ihrer Karte."""
        for breite in (820, 1024, 1200):
            for pfad, wahl in (('/patienten', '.dm-karte .dm-nt'), ('/uebersicht', '.aw-vier .aw-kachel strong')):
                s = self.seite(pfad, breite)
                drin = s.locator(wahl).evaluate_all('''l => l.map((e) => { const t = document.createRange(); t.selectNodeContents(e);
                  return e.closest('.dm-karte, .aw-kachel').getBoundingClientRect().right - t.getBoundingClientRect().right; })''')
                self.assertTrue(drin, pfad)
                self.assertGreater(min(drin), 8, f'{pfad} {breite}')

    def test_patient(self):
        for breite in (1440, 390):
            s = self.seite('/dmp', breite)
            s.click('.dm-n a:has-text("Muster, Hanna")')
            karte = s.locator('#dmp.dm-karte')
            karte.wait_for()
            karte.get_by_role('button', name='Mehr').click()
            karte.locator('.dm-leg').wait_for()
            self.breite(s)
        self.assertEqual(self.fehler, [])

    def test_xliste_der_datenstelle(self):
        s = self.seite('/dmp')
        s.wait_for_load_state('load')
        s.set_input_files('.dm-ds input[type=file]', self.tmp + '/liste-datenstelle.pdf')
        s.wait_for_selector('[data-dm-ergebnisse] li:has-text("Patienten bitte zuordnen.")')
        s.wait_for_selector('.dm-ds:has-text("Liste der Datenstelle vom 11.01.2027 eingelesen")')
        s.wait_for_selector('[data-dm-fortschritt]:has-text("Fertig eingelesen.")')        # auch nach dem Neuladen
        self.assertEqual(s.locator('.dm-zr').count(), 2)
        for breite in (390, 820, 1100, 1440):
            s.set_viewport_size({'width': breite, 'height': 1000})
            self.breite(s)
        # Zuordnen mit dem Vorschlag, dann über die Suche; die falsche Wahl zurücknehmen
        s.locator('.dm-zr', has_text='Quasi, Olga').get_by_role('button', name='Quasi, Olga').click()
        s.wait_for_selector('[role=status]:has-text("Zugeordnet.")')
        s.locator('.dm-zr [data-dm-zsuche]').press_sequentially('Dummy')
        s.locator('.dm-zs .ph-treffer button, .dm-zs .ph-treffer [role=option]').first.click()
        s.wait_for_url('**ok=Zugeordnet**')
        s.wait_for_selector('.dm-zr', state='detached')
        s.click('.aw-rueck')
        s.wait_for_selector('.dm-zr:has-text("Unbekannt, Nora")')
        s.locator('.dm-zr').get_by_role('button', name='Gehört nicht zu uns').click()
        s.wait_for_selector('.dm-zr', state='detached')
        # Nachreichen
        s.click('.aw-kachel:has-text("Abschicken")')
        s.wait_for_selector('.dm-g:has-text("Nachreichen, sonst nicht bezahlt")')
        z = s.locator('.dm-r', has_text='Halbmuster, Franz')
        self.assertIn('laut Datenstelle, 11.01.2027', z.inner_text())
        z.get_by_role('button', name='Nachgereicht').click()
        s.wait_for_selector('.aw-rueck')
        self.assertEqual(s.locator('.dm-r', has_text='Halbmuster, Franz').count(), 0)
        s.click('.aw-rueck')
        s.wait_for_selector('.dm-r:has-text("Halbmuster, Franz")')
        # Andere Betriebsstätte: erst fragen
        s = self.seite('/dmp')
        s.wait_for_load_state('load')
        s.set_input_files('.dm-ds input[type=file]', self.tmp + '/liste-fremd.pdf')
        s.wait_for_selector('.aw-frage:has-text("BSNR")')
        s.set_viewport_size({'width': 390, 'height': 844})
        lage = s.evaluate('''() => { const f = document.querySelector('.aw-frage'), t = f.firstElementChild.getBoundingClientRect();
            const k = [...f.querySelectorAll('button')].map((x) => x.getBoundingClientRect());
            return [k[0].top - t.bottom, k[1].left - k[0].right]; }''')
        self.assertGreaterEqual(min(lage), 8)                # Text und Knöpfe berühren sich nicht
        self.breite(s)
        s.click('.aw-frage button:has-text("Nein")')
        s.wait_for_selector('[data-dm-fortschritt]:has-text("Nichts eingelesen.")')
        # „Liste entfernen?“ am Handy: der Text behält seine Breite
        s.locator('.dm-dl > summary').click()
        s.locator('.dm-dl .aw-bestand .ib.rot').first.click()
        s.wait_for_selector('.dm-dl .loeschen-frage')
        self.assertGreater(s.locator('.dm-dl .aw-bestand > li > div:has(.loeschen-frage) > span').first.bounding_box()['width'], 240)
        self.breite(s)
        self.assertEqual(self.fehler, [])

    def test_breite(self):
        for pfad in ('/dmp', '/dmp?r=ab', '/dmp?r=kandidaten', '/dmp?s=alle&nein=1', '/einstellungen#dmp', '/einstellungen#qualifikationen'):
            for breite in (390, 820, 1100, 1440):
                with self.subTest(pfad=pfad, breite=breite):
                    self.breite(self.seite(pfad, breite))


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

    @NUR_MIT_ZUSATZ
    def test_uebersicht(self):
        s = self.seite('/uebersicht')
        self.assertEqual(s.locator('.aw-kachel').count(), 4)
        text = s.inner_text('main.modul')
        for name in ('Mustermann', 'Musterfrau', 'Beispiel 0', 'Muster, Hanna'):
            self.assertNotIn(name, text)                     # nie ein Patient
        self.assertEqual(s.locator('.aw-pk li').count(), 4)
        self.assertGreater(s.locator('.aw-linie.aw-c-davor').count(), 0)
        self.assertLessEqual(s.evaluate('document.querySelector(".aw-gewaehr").getBoundingClientRect().bottom'), 900)       # ohne Rollen
        self.assertIn('Die Kurve ist nicht direkt vergleichbar.', s.inner_text('.aw-bild'))       # +14 % an der Kachel, aber ein Sprung in der Kurve
        n = int(re.match(r'\d+', s.inner_text('.aw-nochwas').strip())[0])
        s.click('.aw-nochwas a')                             # führt zur ganzen Liste, schon aufgeklappt
        s.wait_for_selector('.aw-offen[open] > .aw-mehr')
        s.eval_on_selector_all('.aw-offen .aw-mehr', 'l => l.forEach((d) => { d.open = true; })')
        self.assertGreaterEqual(s.locator('.aw-offen .aw-mehr li').count(), n)
        self.assertEqual(s.locator('.aw-offen .aw-mehr li').count(), s.locator('.aw-offen .aw-mehr li:has(a)').count())
        self.assertEqual(s.eval_on_selector_all('.aw-bl svg', '''l => l.filter((x) => { const k = x.querySelector('circle').getBoundingClientRect(), r = x.getBoundingClientRect();
            return getComputedStyle(x).overflow !== 'visible' && k.right > r.right; }).length'''), 0)      # letzter Punkt ganz zu sehen
        s.goto(self.url + '/uebersicht')
        n = int(s.inner_text('.aw-pk .aw-g-nachtrag b'))
        s.click('.aw-pk .aw-g-nachtrag a')                   # die Zahl führt mit einem Klick zu genau diesen Patienten
        s.wait_for_selector('.vg-liste a.vg-zeile-kopf')
        self.assertIn('art=nachtrag', s.url)
        self.assertEqual(s.locator('.vg-liste a.vg-zeile-kopf').count(), n)
        s.goto(self.url + '/uebersicht#pruefzeit-tage')      # altes Lesezeichen
        s.wait_for_url('**ansicht=grenzen#pruefzeit-tage')
        self.assertEqual(s.locator('.aw-monate table').count(), 3)
        self.assertGreater(s.locator('.aw-monate td.lang').count(), 0)
        s.click('.aw-grenze a')
        self.assertIn('ansicht=grenzen&g=03230', s.url)
        s.goto(self.url + '/uebersicht?ansicht=praxis')
        self.assertEqual(s.locator('.aw-alter tbody tr').count(), 5)
        self.assertIn('ohne Betrag', s.inner_text('.aw-g-potenzial'))
        self.assertNotIn('€', s.inner_text('.aw-g-potenzial'))
        s.click('.aw-jeregel [data-aw-nach=n] button')       # sortieren
        zahlen = [int(x) for x in s.eval_on_selector_all('.aw-jeregel tbody tr', 'l => l.map((x) => x.dataset.n)')]
        self.assertEqual(zahlen, sorted(zahlen, reverse=True))
        n = int(s.inner_text('.aw-g-nachtrag td:nth-child(2)'))
        s.click('.aw-g-nachtrag td:nth-child(2) a')
        s.wait_for_selector('.vg-liste a.vg-zeile-kopf')
        self.assertIn('art=nachtrag&wo=kv', s.url)
        self.assertEqual(s.locator('.vg-liste a.vg-zeile-kopf').count(), n)
        s.goto(self.url + '/uebersicht')
        s.click('.aw-kachel:nth-child(3)')                   # eine Kennzahl führt zu ihrem Verlauf
        self.assertIn('ansicht=umsatz', s.url)
        self.assertIn('KV: Euro je Fall', s.inner_text('.aw-bild h2'))
        self.assertRegex(s.inner_text('.aw-bereiche .aw-rg'), r'(?s)In Rechnung gestellt.*€.*bezahlt.*€.*offen.*€')
        s.click('.aw-werkzeug .schalter')                    # Beträge ausblenden, der Reiter bleibt
        self.assertIn('ansicht=umsatz', s.url)
        for reiter in ('umsatz', 'grenzen', 'veraenderungen', 'praxis', ''):
            s.goto(self.url + '/uebersicht' + (f'?ansicht={reiter}' if reiter else ''))
            self.assertNotRegex(s.inner_text('main.modul'), r'\d €')
            for name in ('Mustermann', 'Musterfrau', 'Beispiel 0', 'Muster, Hanna'):
                self.assertNotIn(name, s.inner_text('main.modul'))
            self.assertEqual(s.locator('.aw-rg').count(), 0)
        self.assertEqual(self.fehler, [])

    def test_breite(self):
        for pfad in ('/ziffern?ansicht=grenzen', '/uebersicht', '/uebersicht?ansicht=umsatz&k=faelle', '/uebersicht?ansicht=grenzen', '/uebersicht?ansicht=praxis'):
            for breite in (390, 820, 1100, 1440):
                with self.subTest(pfad=pfad, breite=breite):
                    s = self.seite(pfad, breite)
                    self.breite(s)
                    zu_breit = s.eval_on_selector_all('.aw-ueb .card, .aw-ueb table, .aw-regeln .aw-rolle',
                                                      'l => l.filter((x) => x.scrollWidth > x.clientWidth + 1).map((x) => x.className || x.parentElement.className)')
                    self.assertEqual(zu_breit, [])           # nichts abgeschnitten
                    if os.environ.get('AW_BILDER'):
                        s.screenshot(path=os.path.join(os.environ['AW_BILDER'], f'uebersicht{pfad[11:].replace("?", "-").replace("&", "-")}-{breite}.png'), full_page=True)


class OhneZusatz(Auswertung):
    """Neue Praxis in Bayern vor der Freischaltung: keine HZV-Verträge, keine Regeln der KV. EBM und GOÄ gehen, sonst ein Hinweis mit Link statt leerer Listen."""
    LEER = ''
    PAKETE = '/keine'
    test_ganzer_weg = None

    def test_seiten(self):
        hinweise = 0
        for pfad in ('/', '/dmp', '/ziffern', '/ziffern?ansicht=grenzen', '/zuschlaege', '/patienten', '/patienten/listen', '/patienten/regeln', '/patienten/nachmelden',
                     '/bescheide', '/einlesen', '/einstellungen', '/uebersicht', '/uebersicht?ansicht=grenzen', '/uebersicht?ansicht=umsatz&k=hzv'):
            for breite in (390, 1440):
                with self.subTest(pfad=pfad, breite=breite):
                    s = self.browser.new_page(viewport={'width': breite, 'height': 1000}, locale='de-DE')
                    self.assertEqual(s.goto(self.url + pfad).status, 200)
                    self.assertNotRegex(s.inner_text('body'), r'Fatal error|Warning:|Deprecated:|Undefined')
                    self.breite(s)
                    hinweise += s.locator('main a[href="/verwaltung/verbindungen?v=freischaltung"]').count()
                    s.close()
        self.assertGreater(hinweise, 3)
        s = self.seite('/')
        self.assertIn('Zusatzinhalte', s.inner_text('main'))
        if os.environ.get('AW_BILDER'):
            s.screenshot(path=os.path.join(os.environ['AW_BILDER'], 'ohne-zusatz.png'), full_page=True)


if __name__ == '__main__':
    unittest.main()
