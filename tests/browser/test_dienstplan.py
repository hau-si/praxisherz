"""Dienstplan (Modul Personal) im echten Browser gegen die Vorschau mit erfundenen Daten: Lücke füllen, ziehen mit Maus, Finger und Tastatur, tauschen,
Rückgängig, Ausfall mit „bis wann“ – und dasselbe ohne JavaScript. Ohne Playwright oder Browser übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_dienstplan.py"""
import datetime
import glob
import os
import pathlib
import re
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time
import unittest

try:
    from playwright.sync_api import expect, sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ['/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser',
                            *glob.glob('/opt/pw-browsers/chromium-*/chrome-linux*/chrome')] if os.path.exists(c)), None)


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Dienstplan(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-dienstplan-')
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp)
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0))
            cls.port = s.getsockname()[1]
        cls.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{cls.port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT, env=env,
                                      stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        for _ in range(100):
            try:
                socket.create_connection(('127.0.0.1', cls.port), timeout=0.2).close()
                break
            except OSError:
                time.sleep(0.1)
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
        if getattr(cls, 'pw', None):
            cls.pw.stop()
        cls.server.terminate()
        cls.server.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    def setUp(self):
        # Jeder Test beginnt mit demselben Stand: eine Kopie der Datenbank vor dem ersten Test
        db = pathlib.Path(self.tmp, 'personal', 'personal.db')
        if not db.is_file():
            db = next(pathlib.Path(self.tmp, 'personal').glob('*.db'))
        kopie = pathlib.Path(self.tmp, 'anfang.db')
        von, nach = (db, kopie) if not kopie.exists() else (kopie, db)
        with sqlite3.connect(von) as a, sqlite3.connect(nach) as b:
            a.backup(b)
        self.db = db

    def seite(self, breite=1400, pfad='', hoehe=950, **mehr):
        c = self.browser.new_context(viewport={'width': breite, 'height': hoehe}, **mehr)
        self.addCleanup(c.close)
        pg = c.new_page()
        self.fehler = []
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.goto(f'http://127.0.0.1:{self.port}/personal/dienstplan{pfad}', wait_until='networkidle')
        return pg

    def woche(self, pg):
        """Die Woche mit dem Ausfall von Dana (Vorschau-Daten): über den Verweis in der Lückenzeile."""
        pg.locator('.pe-dp-luecken a.andere').first.click()
        expect(pg.locator('.pe-dp-luecken a', has_text='Di Anmeldung').first).to_be_visible()
        self.montag = re.search(r'woche=([\d-]+)', pg.url).group(1)
        return pg

    def tag(self, i):
        return (datetime.date.fromisoformat(self.montag) + datetime.timedelta(days=i)).isoformat()

    def feld(self, pg, name, i):
        return pg.locator('table.pe-dp tbody tr', has=pg.locator('th', has_text=name)).locator(f'td[data-tag="{self.tag(i)}"]')

    def ruhig(self, pg):
        """Warten, bis nichts mehr nachgeladen wird."""
        pg.wait_for_load_state('networkidle')
        expect(pg.locator('[data-dp].laedt')).to_have_count(0)

    def stand(self, pg):
        """Alle Dienste des Plans mit Person, Tag und Kennung (ohne die Umgebung)."""
        return sorted(pg.locator('td[data-ma] a[data-dienst]').evaluate_all(
            'l => l.map(a => [a.closest("td").dataset.ma, a.closest("td").dataset.tag, a.dataset.dienst, a.textContent].join("|"))'))

    def ziehen(self, pg, von, nach):
        self.ruhig(pg)
        # In die Mitte: am Rand des Fensters rollt die Seite beim Ziehen von selbst weiter (so gewollt), das Ziel wanderte dann unter dem Zeiger weg
        von.evaluate('e => e.scrollIntoView({block: "center"})')
        a, b = von.bounding_box(), nach.bounding_box()
        pg.mouse.move(a['x'] + 20, a['y'] + 12)
        pg.mouse.down()
        pg.mouse.move(a['x'] + 40, a['y'] + 20, steps=3)
        pg.mouse.move(b['x'] + b['width'] / 2, b['y'] + b['height'] / 2, steps=8)
        pg.mouse.up()

    def test_luecke_ein_tipp_und_rueckgaengig(self):
        pg = self.woche(self.seite())
        vorher = self.stand(pg)
        pg.evaluate('window.scrollTo(0, 120)')
        oben = 'Math.round(document.querySelector("table.pe-dp").getBoundingClientRect().top)'
        y = pg.evaluate(oben)
        pg.locator('.pe-dp-luecken a', has_text='Di Anmeldung').first.click()
        karte = pg.locator('#dp-tag.wahl')
        expect(karte.locator('.pe-dp-vor button', has_text='Greta Vorlage')).to_contain_text('noch')
        karte.locator('.pe-dp-vor button', has_text='Greta Vorlage').click()
        expect(self.feld(pg, 'Greta', 1).locator('a[data-dienst]')).to_contain_text('Anmeldung')
        self.assertEqual(y, pg.evaluate(oben), 'der Plan springt nicht, auch wenn die Zeile mit den Lücken kürzer wird')
        self.assertNotIn('rueck=', pg.url)
        pg.locator('.zieh-meldung button', has_text='Rückgängig').click()
        expect(self.feld(pg, 'Greta', 1).locator('a[data-dienst]')).to_have_count(0)
        self.assertEqual(vorher, self.stand(pg))
        self.assertEqual([], self.fehler)

    def test_ziehen_maus_frei_belegt_gesperrt(self):
        pg = self.woche(self.seite())
        vorher = self.stand(pg)
        dienst = self.feld(pg, 'Greta', 0).locator('a[data-dienst]')
        nr = dienst.get_attribute('data-dienst')
        self.ziehen(pg, dienst, self.feld(pg, 'Greta', 2))   # freies Feld, keine Warnung: sofort
        expect(self.feld(pg, 'Greta', 2).locator(f'a[data-dienst="{nr}"]')).to_be_visible()
        pg.keyboard.press('Control+z')
        expect(self.feld(pg, 'Greta', 0).locator(f'a[data-dienst="{nr}"]')).to_be_visible()
        self.assertEqual(vorher, self.stand(pg))
        # Dana ist abwesend: gesperrt, nichts geschieht, der Grund steht da – ohne Krankheit
        self.ziehen(pg, self.feld(pg, 'Greta', 0).locator('a[data-dienst]'), self.feld(pg, 'Dana', 1))
        expect(pg.get_by_text('Dana Beispiel ist an diesem Tag abwesend.').first).to_be_visible()
        self.assertEqual(vorher, self.stand(pg))
        # Belegtes Feld: erst fragen, dann tauschen
        self.ziehen(pg, self.feld(pg, 'Ben', 4).locator('a[data-dienst]'), self.feld(pg, 'Carla', 4))
        karte = pg.locator('#dp-tag.wahl')
        expect(karte).to_contain_text('Dort steht schon')
        expect(karte).to_contain_text('Dazulegen geht nicht: die Zeiten überschneiden sich')
        self.assertEqual(vorher, self.stand(pg))
        karte.locator('button', has_text=re.compile('tauschen', re.I)).click()
        expect(self.feld(pg, 'Carla', 4).locator('a[data-dienst]')).to_contain_text('Anmeldung')
        expect(self.feld(pg, 'Ben', 4).locator('a[data-dienst]')).to_contain_text('Assistenz')
        pg.locator('.zieh-meldung button').click()
        expect(self.feld(pg, 'Ben', 4).locator('a[data-dienst]')).to_contain_text('Anmeldung')
        self.assertEqual(vorher, self.stand(pg))
        self.assertEqual([], self.fehler)

    def test_tastatur(self):
        pg = self.woche(self.seite(1280))
        dienst = self.feld(pg, 'Greta', 0).locator('a[data-dienst]')
        nr = dienst.get_attribute('data-dienst')
        dienst.focus()
        vorher = self.stand(pg)
        ziel = pg.locator('.zieh-ziel')
        pg.keyboard.press('Alt+ArrowRight')
        pg.keyboard.press('ArrowRight')   # nur markiert: nichts gespeichert, auch über mehrere Felder hinweg
        self.assertEqual(self.tag(2), ziel.get_attribute('data-tag'))
        pg.keyboard.press('Escape')
        expect(ziel).to_have_count(0)
        self.assertEqual(vorher, self.stand(pg))
        pg.keyboard.press('Alt+ArrowRight')
        pg.keyboard.press('ArrowRight')
        pg.keyboard.press('Enter')
        expect(self.feld(pg, 'Greta', 2).locator(f'a[data-dienst="{nr}"]')).to_be_focused()
        self.ruhig(pg)
        pg.keyboard.press('Control+z')   # ein Schritt, ein „Rückgängig“
        expect(self.feld(pg, 'Greta', 0).locator(f'a[data-dienst="{nr}"]')).to_be_visible()
        self.assertEqual(vorher, self.stand(pg))
        self.assertEqual([], self.fehler)

    def test_finger_am_handy(self):
        pg = self.woche(self.seite(390, hoehe=844, has_touch=True, is_mobile=True))
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), 391)
        dienst = self.feld(pg, 'Greta', 0).locator('a[data-dienst]')
        nr = dienst.get_attribute('data-dienst')
        self.feld(pg, 'Greta', 0).evaluate('e => e.scrollIntoView({block: "center"})')
        pg.locator('.pe-breit').first.evaluate('e => { e.scrollLeft = 0; }')      # je nach Wochentag steht der Plan sonst schon weiter rechts
        a, b = dienst.bounding_box(), self.feld(pg, 'Greta', 1).bounding_box()
        cdp = pg.context.new_cdp_session(pg)
        x, y = a['x'] + 25, a['y'] + 15
        zx, zy = min(b['x'] + b['width'] / 2, 375), b['y'] + 20
        cdp.send('Input.dispatchTouchEvent', {'type': 'touchStart', 'touchPoints': [{'x': x, 'y': y}]})
        pg.wait_for_timeout(500)
        for i in range(1, 9):
            cdp.send('Input.dispatchTouchEvent', {'type': 'touchMove', 'touchPoints': [{'x': x + (zx - x) * i / 8, 'y': y + (zy - y) * i / 8}]})
        cdp.send('Input.dispatchTouchEvent', {'type': 'touchEnd', 'touchPoints': []})
        expect(self.feld(pg, 'Greta', 1).locator(f'a[data-dienst="{nr}"]')).to_be_visible()
        # Antippen öffnet das Blatt von unten, ohne den Dienst zu verdecken
        self.feld(pg, 'Greta', 1).locator('a[data-dienst]').tap()
        karte = pg.locator('#dp-tag.wahl')
        expect(karte).to_contain_text('Greta Vorlage')
        self.ruhig(pg)
        self.assertEqual('sticky', karte.evaluate('e => getComputedStyle(e).position'))
        self.assertGreater(karte.bounding_box()['y'], self.feld(pg, 'Greta', 1).bounding_box()['y'])
        karte.locator('[data-dp-zu]').tap()
        self.ruhig(pg)
        self.feld(pg, 'Carla', 3).locator('a[data-dienst]').tap()   # weiter rechts: rollt ins Bild
        expect(karte).to_contain_text('Carla Muster')
        self.ruhig(pg)
        f = self.feld(pg, 'Carla', 3).bounding_box()
        self.assertTrue(f['x'] >= 90 and f['x'] + f['width'] <= 392 and f['y'] + f['height'] <= karte.bounding_box()['y'], str(f))
        self.assertEqual([], self.fehler)

    def test_karte_ohne_uhrzeit(self):
        """In der Woche nur Schicht und Arbeitsplatz; Uhrzeit nur ohne feste Schicht, sonst im title. Am Ende des Plans keine leere Fläche."""
        pg = self.woche(self.seite())
        karten = pg.locator('td[data-ma] a[data-dienst]').evaluate_all(
            'l => l.map(e => ({b: e.querySelector("b").textContent, rest: [...e.children].slice(1).map(x => x.textContent).join(" "), '
                'title: e.title, bild: e.querySelectorAll("svg").length}))')
        self.assertTrue(karten)
        uhr = re.compile(r'\d{1,2}:\d\d–\d{1,2}:\d\d')
        for k in karten:
            self.assertRegex(k['title'], uhr)
            self.assertNotRegex(k['rest'], uhr)
            self.assertEqual(0, k['bild'])
        self.assertTrue(any(not uhr.search(k['b']) for k in karten), 'Schichten mit Namen')
        for breite, hoehe in ((390, 844), (1024, 768)):
            pg = self.woche(self.seite(breite, hoehe=hoehe))
            self.feld(pg, 'Carla', 3).locator('a[data-dienst]').click()
            expect(pg.locator('#dp-tag.wahl')).to_contain_text('Carla Muster')
            self.ruhig(pg)
            pg.evaluate('window.scrollTo(0, 99999)')
            luft = pg.evaluate('document.querySelector("#dp-tag").getBoundingClientRect().top - document.querySelector("table.pe-dp").getBoundingClientRect().bottom')
            self.assertTrue(0 <= luft <= 40, f'{breite}: {luft}')
        self.assertEqual([], self.fehler)

    def test_langer_name_bleibt_in_der_spalte(self):
        """Ein langer Name bricht in der Namensspalte um und liegt nicht über den Diensten."""
        with sqlite3.connect(self.db) as d:
            d.execute("UPDATE mitarbeiter SET vorname = 'Annemarie-Luise', nachname = 'Musterfrau-Beispielhausen' WHERE nachname = 'Probe'")
        for breite in (1440, 1024, 390):
            pg = self.woche(self.seite(breite))
            zu_breit = pg.locator('table.pe-dp tbody th.n').evaluate_all('l => l.filter(e => e.scrollWidth > e.clientWidth + 1).map(e => e.textContent)')
            self.assertEqual([], zu_breit, str(breite))

    def test_ausfall_bis_wann(self):
        pg = self.woche(self.seite(hoehe=850))   # niedrig: es bleibt Platz zum Rollen
        self.feld(pg, 'Carla', 3).locator('a[data-dienst]').click()
        karte = pg.locator('#dp-tag.wahl')
        karte.locator('summary', has_text='Krank').click()
        form = karte.locator('details[open] form')
        form.locator('input[name=bis]').fill(self.tag(4))
        oben = 'Math.round(document.querySelector("table.pe-dp").getBoundingClientRect().top)'
        pg.evaluate('window.scrollTo(0, 120)')
        y = pg.evaluate(oben)
        form.locator('button').click()
        expect(karte.locator('h3')).to_have_text('Carla Muster fehlt')
        expect(karte.locator('.pe-dp-lz-zeile')).to_have_count(2)
        expect(pg.locator('.zieh-meldung')).to_contain_text('Carla Muster')
        expect(pg.locator('.zieh-meldung button')).to_be_visible()
        self.assertEqual(y, pg.evaluate(oben), 'der Plan bleibt am selben Fleck')
        pg.goto(pg.url, wait_until='networkidle')   # neu geladen: die Lücken stehen noch da
        expect(pg.locator('.pe-dp-luecken a', has_text='Do Labor')).to_be_visible()
        expect(pg.locator('.pe-dp-luecken a', has_text='Fr Assistenz')).to_be_visible()
        zeile = karte.locator('.pe-dp-lz-zeile').nth(1)
        zeile.locator('.pe-dp-vor button').first.click()
        expect(karte.locator('.pe-dp-lz-zeile.fertig')).to_have_count(1)
        self.assertEqual([], self.fehler)

    def test_krank_am_handy(self):
        pg = self.woche(self.seite(390, hoehe=760, has_touch=True, is_mobile=True))
        self.feld(pg, 'Carla', 3).locator('a[data-dienst]').tap()
        karte = pg.locator('#dp-tag.wahl')
        expect(karte).to_contain_text('Carla Muster')
        self.ruhig(pg)
        self.assertEqual(0, karte.evaluate('e => e.scrollTop'), 'die Karte beginnt mit dem Namen')
        karte.locator('summary', has_text='Krank').tap()
        pg.wait_for_timeout(200)
        k, b = karte.bounding_box(), karte.locator('details[open] button').bounding_box()
        self.assertLessEqual(b['y'] + b['height'], k['y'] + k['height'], 'der Knopf ist ohne Rollen zu sehen')
        karte.locator('details[open] button').tap()
        expect(pg.locator('.zieh-meldung button')).to_be_in_viewport()
        pg.locator('.zieh-meldung button').tap()
        expect(self.feld(pg, 'Carla', 3).locator('a[data-dienst]')).to_be_visible()
        self.assertEqual([], self.fehler)

    def test_enter_traegt_keine_abwesenheit_ein(self):
        pg = self.woche(self.seite())
        self.feld(pg, 'Carla', 3).locator('a[data-dienst]').click()
        karte = pg.locator('#dp-tag.wahl')
        expect(karte).to_contain_text('Carla Muster')
        karte.locator('summary', has_text='Krank').click()
        karte.locator('details[open] input[name=bis]').focus()
        pg.keyboard.press('Enter')
        pg.wait_for_timeout(600)
        expect(self.feld(pg, 'Carla', 3).locator('a[data-dienst]')).to_be_visible()
        karte.locator('details[open] button').focus()
        pg.keyboard.press('Enter')
        expect(self.feld(pg, 'Carla', 3).locator('a[data-dienst]')).to_have_count(0)
        self.assertEqual([], self.fehler)

    def test_praxisurlaub_hinweis(self):
        pg = self.woche(self.seite())
        with sqlite3.connect(self.db) as d:
            d.execute("INSERT OR REPLACE INTO einstellungen (name, wert) VALUES ('praxisurlaub_dienste', ?)", (f'{{"n":2,"tag":"{self.montag}"}}',))
        pg.reload()
        expect(pg.get_by_text('2 geplante Dienste sind weggefallen')).to_be_visible()
        pg.locator('button', has_text='Verstanden').click()
        expect(pg.get_by_text('2 geplante Dienste sind weggefallen')).to_have_count(0)
        expect(pg.locator('table.pe-dp')).to_be_visible()
        self.assertEqual([], self.fehler)

    def test_tage_gleich_breit(self):
        for breite in (1400, 1280):
            pg = self.woche(self.seite(breite))
            b = pg.locator('table.pe-dp thead th:not(.n)').evaluate_all('l => l.map(e => Math.round(e.getBoundingClientRect().width))')
            self.assertLessEqual(max(b) - min(b), 1, str(b))

    def test_ohne_javascript(self):
        pg = self.seite(java_script_enabled=False)
        pg.locator('.pe-dp-luecken a.andere').first.click()
        self.montag = re.search(r'woche=([\d-]+)', pg.url).group(1)
        self.feld(pg, 'Greta', 1).locator('a.pe-dp-plus').click()
        pg.locator('#dp-tag form.pe-dp-chips button', has_text='Früh').click()
        expect(self.feld(pg, 'Greta', 1).locator('a[data-dienst]')).to_contain_text('Früh')
        pg.locator('#dp-tag form.pe-dp-chips button', has_text='Anmeldung').click()
        expect(self.feld(pg, 'Greta', 1).locator('a[data-dienst]')).to_contain_text('Anmeldung')
        pg.locator('#dp-tag summary', has_text='Verschieben oder tauschen').click()
        pg.locator('#dp-tag select[name=ztag]').select_option(self.tag(2))
        pg.locator('#dp-tag button', has_text='Verschieben').click()
        expect(self.feld(pg, 'Greta', 2).locator('a[data-dienst]')).to_contain_text('Früh')
        pg.locator('[data-dp-rueck] button').click()
        expect(self.feld(pg, 'Greta', 1).locator('a[data-dienst]')).to_contain_text('Früh')


if __name__ == '__main__':
    unittest.main()
