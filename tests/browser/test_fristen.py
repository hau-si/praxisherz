"""Einrichtung → Übersichten → Löschfristen im echten Browser mit erfundenen Zahlen: Der Platzbedarf rechnet beim Umstellen mit (und gleich wie der
Server), Kürzen fragt nach und gilt
nach 24 Stunden, Zurücknehmen, zwei Fenster, Suche, Tastatur, ohne JavaScript, Handy und Tablet. Bilder: PH_BILD=<Ordner>"""
import contextlib
import os
import pathlib
import re
import shutil
import signal
import subprocess
import sys
import tempfile
import unittest

try:
    from playwright.sync_api import expect, sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

sys.path.insert(0, str(pathlib.Path(__file__).parent))
from test_hausbesuche import BROWSER as VORHANDEN, LEISE, ROOT, starten  # noqa: E402

BROWSER = os.environ.get('PRAXISHERZ_CHROME') or VORHANDEN
ROUTER = str(ROOT / 'tests/browser/fristen-vorschau.php')
SEITE = '/verwaltung/uebersichten'
TERMINE, ZAEHLER, SPERREN = ('#fr-kalender-' + n for n in ('termine', 'zaehler', 'sperren'))


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Fristen(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.pw = sync_playwright().start()
        try:
            cls.browser = cls.pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox'], **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:  # kein Browser installiert
            cls.pw.stop()
            raise unittest.SkipTest(f'Kein Browser: {e}') from None
        cls.vorlage = tempfile.mkdtemp(prefix='ph-fristen-')
        subprocess.run(['php', ROUTER, 'init'], env={**os.environ, 'FR_DATEN': cls.vorlage}, check=True, **LEISE)

    @classmethod
    def tearDownClass(cls):
        cls.browser.close()
        cls.pw.stop()
        shutil.rmtree(cls.vorlage, True)

    def setUp(self):
        self.tmp = tempfile.mkdtemp(prefix='ph-fristen-')
        self.addCleanup(shutil.rmtree, self.tmp, True)
        shutil.copytree(self.vorlage, self.tmp, dirs_exist_ok=True)
        server, self.url = starten(ROUTER, {**os.environ, 'FR_DATEN': self.tmp, 'PHP_CLI_SERVER_WORKERS': '3'})

        def ende():
            with contextlib.suppress(ProcessLookupError):
                os.killpg(server.pid, signal.SIGTERM)
            server.wait(timeout=10)
        self.addCleanup(ende)

    def fenster(self, breite=1280, hoehe=900, **mehr):
        k = self.browser.new_context(viewport={'width': breite, 'height': hoehe}, **mehr)
        k.set_default_timeout(8000)
        self.addCleanup(k.close)
        s = k.new_page()
        fehler = []
        s.on('pageerror', lambda e: fehler.append(str(e)))
        self.addCleanup(lambda: self.assertEqual(fehler, []))
        s.goto(self.url + SEITE)
        return s

    def bild(self, s, name, ganz=True):
        if os.environ.get('PH_BILD'):
            s.screenshot(path=f'{os.environ["PH_BILD"]}/fristen-{name}.png', full_page=ganz)

    @staticmethod
    def platz(s, feld):
        return s.locator(f'.fr-zeile:has({feld}) [data-fr="platz"]')

    def test_rechnet_mit_und_stimmt_mit_dem_server(self):
        s = self.fenster()
        ohne = self.fenster(java_script_enabled=False)
        for wahl in ('[data-fr="platz"]', '[data-fr="dann"]', '[data-fr="jahr"]', '[data-fr="reicht"]'):
            self.assertEqual(s.locator(wahl).all_text_contents(), ohne.locator(wahl).all_text_contents(), wahl)
        self.assertIn('belegt etwa 900 MB · bei dieser Wahl etwa 420 MB', self.platz(s, TERMINE).text_content())
        s.locator(TERMINE).select_option('365')
        expect(self.platz(s, TERMINE)).to_contain_text('bei dieser Wahl etwa 10,7 GB')
        expect(s.locator('[data-fr="zahl"]')).to_have_text('1 Frist geändert')
        expect(s.locator('.fr-zeile:has(#fr-kalender-termine) .fr-nie')).to_be_hidden()
        s.locator(TERMINE).select_option('0')
        expect(self.platz(s, TERMINE)).to_contain_text('je Jahr etwa 10,7 GB mehr')
        expect(s.locator('.fr-zeile:has(#fr-kalender-termine) .fr-nie')).to_be_visible()
        expect(s.locator('[data-fr="reicht"]')).to_contain_text('wird der Platz auf dem Server etwa im')
        gerechnet = [s.locator(f'[data-fr="{n}"]').text_content() for n in ('dann', 'jahr', 'reicht')] + [self.platz(s, TERMINE).text_content()]
        self.bild(s, 'unbegrenzt', False)
        s.get_by_role('button', name='Speichern').click()
        expect(s.locator('p.notice')).to_contain_text('Gespeichert. Es gilt gleich.')
        ohne.reload()          # der Server rechnet dasselbe
        self.assertEqual(gerechnet, [ohne.locator(f'[data-fr="{n}"]').text_content() for n in ('dann', 'jahr', 'reicht')] + [self.platz(ohne, TERMINE).text_content()])

    def test_nachladen_verwirft_keine_auswahl(self):
        for f in pathlib.Path(self.tmp, 'ueberblick').glob('*.json'):          # alte Angaben: Die Seite fragt neu und lädt einmal nach
            f.write_text(re.sub(r'"zeit":\d+', '"zeit":1', f.read_text(), count=1))
        ruhig, s = self.fenster(), self.fenster()
        s.locator(TERMINE).focus()
        s.keyboard.press('ArrowDown')
        ruhig.wait_for_url('**neu=1', timeout=9000)
        s.wait_for_timeout(1500)
        self.assertNotIn('neu=1', s.url)
        expect(s.locator('[data-fr="zahl"]')).to_have_text('1 Frist geändert')

    def test_kuerzen(self):
        s = self.fenster()
        zweites = self.fenster()
        s.locator(TERMINE).select_option('7')
        s.get_by_role('button', name='Speichern').click()
        expect(s.get_by_role('heading', name='Wirklich kürzen?')).to_be_visible()
        expect(s.locator('.fr-frage')).to_contain_text('Etwa 128 Einträge, die älter als 7 Tage sind.')
        self.bild(s, 'frage')
        s.get_by_role('link', name='Abbrechen').click()
        expect(s.locator(TERMINE)).to_have_value('14')
        s.locator(TERMINE).select_option('7')
        s.get_by_role('button', name='Speichern').click()
        s.get_by_role('button', name='Kürzen', exact=True).dblclick()
        expect(s.locator('.fr-bald')).to_contain_text('7 Tage, bis dahin 14 Tage')
        expect(s.locator('p.notice')).to_be_visible()
        self.bild(s, 'wartet')
        # Das zweite Fenster zeigt noch den alten Stand: nichts überschreiben, die andere Auswahl bleibt stehen
        zweites.locator(TERMINE).select_option('30')
        zweites.locator(ZAEHLER).select_option('24')
        zweites.locator(SPERREN).select_option('24')
        zweites.get_by_role('button', name='Speichern').click()
        expect(zweites.locator('p.error')).to_contain_text('inzwischen an anderer Stelle geändert')
        expect(zweites.locator(ZAEHLER)).to_have_value('24')
        zweites.get_by_role('button', name='Speichern').click()          # auch der zweite Klick überschreibt nichts
        expect(zweites.locator('p.error')).to_contain_text('inzwischen an anderer Stelle geändert')
        zweites.get_by_role('link', name='Seite neu laden').click()
        expect(zweites.locator(TERMINE)).to_have_value('7')
        s.get_by_role('button', name='Zurücknehmen').click()
        expect(s.locator('p.notice')).to_contain_text('Zurückgenommen.')
        expect(s.locator('.fr-bald')).to_have_count(0)
        expect(s.locator(TERMINE)).to_have_value('14')

    def test_abhaengig(self):
        s = self.fenster()
        s.locator(SPERREN).select_option('6')
        s.get_by_role('button', name='Speichern').click()
        expect(s.locator('p.error')).to_contain_text('darf nicht kürzer bleiben als')
        expect(s.locator(SPERREN)).to_have_value('6')

    def test_suche_und_tastatur(self):
        s = self.fenster()
        s.locator('#fr-suche').fill('warteliste')
        expect(s.locator('.fr-zeile:visible')).to_have_count(1)
        s.keyboard.press('Enter')          # schickt nichts ab
        expect(s.locator('#fr-suche')).to_have_value('warteliste')
        s.locator('#fr-suche').fill('ausfälle')          # steht unter „Feste Fristen“
        expect(s.locator('details.fold .fr-zeile:visible')).to_have_count(1)
        s.locator('#fr-suche').fill('gibtesnicht')
        expect(s.locator('.fr-leer')).to_be_visible()
        s.locator('#fr-suche').fill('')
        s.locator(TERMINE).focus()
        s.keyboard.press('ArrowDown')
        expect(s.locator('[data-fr="zahl"]')).to_have_text('1 Frist geändert')
        # „Zurück“ nach dem Absenden: Auswahl und Anzeige passen zusammen
        self.assertEqual(s.locator('button.primary:visible').count(), 1)

    def test_ohne_javascript(self):
        s = self.fenster(java_script_enabled=False)
        s.locator(TERMINE).select_option('7')
        s.get_by_role('button', name='Speichern').click()
        s.get_by_role('button', name='Kürzen', exact=True).click()
        expect(s.locator('.fr-bald')).to_contain_text('7 Tage')
        expect(s.locator('#fr-suche')).to_be_hidden()

    def test_ruht_und_nur_admin(self):
        pathlib.Path(self.tmp, 'fristen-ruhen').touch()
        s = self.fenster()
        expect(s.get_by_role('heading', name='Gerade wird nichts von selbst gelöscht')).to_be_visible()
        self.bild(s, 'ruht', False)
        s.get_by_role('button', name='Fristen gelten wieder').click()
        expect(s.locator('p.notice')).to_contain_text('gelten wieder')
        self.assertFalse(pathlib.Path(self.tmp, 'fristen-ruhen').exists())
        s.context.add_cookies([{'name': 'wer', 'value': 'carla', 'url': self.url}])
        self.assertEqual(s.goto(self.url + SEITE).status, 403)

    def test_breiten(self):
        for breite in (390, 820, 1024, 1440):
            with self.subTest(breite):
                s = self.fenster(breite, 844)
                self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth'), breite)
                ragt = s.evaluate('''() => [...document.querySelectorAll('.fr-zeile *, .fr-summe *, .fr-speichern *')]
                    .filter(e => e.getClientRects().length && !e.closest('.sr-only'))
                    .filter(e => e.getBoundingClientRect().right > innerWidth + 1).map(e => e.className + ' ' + e.textContent.slice(0, 40))''')
                self.assertEqual(ragt, [])
                if breite == 390:
                    for wahl in (TERMINE, '#fr-suche', '.fr-speichern button'):
                        self.assertGreaterEqual(s.locator(wahl).bounding_box()['height'], 44, wahl)
                self.assertTrue(s.evaluate('''() => { const k = document.querySelector('.fr-speichern button'), r = k.getBoundingClientRect();
                    return document.elementFromPoint(r.left + r.width / 2, r.bottom - 4) === k; }'''), 'Menüleiste verdeckt „Speichern“ nicht')
                unten = s.locator('.fr-speichern').bounding_box()
                self.assertLessEqual(unten['y'] + unten['height'], 845, 'Speichern bleibt sichtbar')
                self.bild(s, str(breite))
                self.bild(s, f'{breite}-oben', False)


if __name__ == '__main__':
    unittest.main()
