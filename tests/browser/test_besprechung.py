"""QM, Teambesprechung im echten Browser (Chromium über Playwright) gegen die Vorschau mit erfundenen Daten: zwei PCs schreiben gleichzeitig, Vorführen mit
Pfeiltasten, Reihenfolge ziehen und mit der Tastatur, Herunternehmen und Abschluss mit Rückgängig, Handy. Ohne Playwright übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_besprechung.py"""
import os
import pathlib
import shutil
import sqlite3
import subprocess
import sys
import tempfile
import time
import unittest
from contextlib import closing

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from test_ablaeufe import BROWSER, ROOT, freier_port, sync_playwright, warten_auf  # noqa: E402

WARTEZEIT = 'Wie zufrieden waren Sie mit der Wartezeit?'
VERTRETUNG = 'Vertretung über den Jahreswechsel'


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Besprechung(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-besprechung-')
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp, PHP_CLI_SERVER_WORKERS='3')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        shutil.copy(cls.tmp + '/qm/qm.db', cls.tmp + '/frisch.db')
        port = freier_port()
        cls.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT, env=env,
                                      stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
        warten_auf(port)
        cls.url = f'http://127.0.0.1:{port}/qm/besprechung'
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
        cls.server.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    def setUp(self):
        """Jeder Test beginnt mit derselben Besprechung."""
        self.erlaubt = ''   # absichtlicher Fehler in der Konsole
        with closing(sqlite3.connect(self.tmp + '/frisch.db')) as von, closing(sqlite3.connect(self.tmp + '/qm/qm.db')) as nach:
            von.backup(nach)

    def db(self, sql, *werte):
        with closing(sqlite3.connect(self.tmp + '/qm/qm.db')) as d:
            return d.execute(sql, werte).fetchall()

    def bis(self, sql, soll, wo):
        for _ in range(60):
            ist = self.db(sql)
            if ist == soll:
                return
            time.sleep(0.1)
        self.fail(f'{wo}: {ist}')

    def seite(self, breite=1440, hoehe=1000, adresse=''):
        s = self.browser.new_page(viewport={'width': breite, 'height': hoehe})
        s.set_default_timeout(15000)
        fehler = []
        s.on('pageerror', lambda e: fehler.append(str(e)))
        s.on('console', lambda m: fehler.append(m.text) if m.type == 'error' and not (self.erlaubt and self.erlaubt in m.text) else None)
        self.addCleanup(lambda: self.assertEqual(fehler, [], 'Fehler im Browser'))
        self.addCleanup(s.close)
        s.goto(self.url + adresse)
        return s

    @staticmethod
    def thema(s, titel):
        return s.locator('li.bs-thema', has=s.locator('h3', has_text=titel))

    def titel(self, s):
        return s.locator('li.bs-thema h3').all_inner_texts()

    def breite(self, s, wo):
        self.assertTrue(s.evaluate('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth'), f'{wo}: Seite ist zu breit')

    def test_zwei_schreiben_gleichzeitig(self):
        a, b = self.seite(), self.seite()
        fa, fb = (self.thema(x, WARTEZEIT).locator('textarea') for x in (a, b))
        fa.fill('Montag zwei Akutzeiten mehr')
        fb.click()
        fb.press_sequentially('Bescheid sagen ab 20 Minuten', delay=5)
        # Beide Eingaben bleiben, auf beiden Bildschirmen, ohne Knopf und ohne Neuladen
        for f in (fa, fb):
            f.page.wait_for_timeout(50)
            for _ in range(100):
                w = f.input_value()
                if 'Akutzeiten' in w and '20 Minuten' in w:
                    break
                f.page.wait_for_timeout(100)
            self.assertIn('Montag zwei Akutzeiten mehr', f.input_value())
            self.assertIn('Bescheid sagen ab 20 Minuten', f.input_value())
        # Weitertippen, während der andere PC dasselbe Feld ändert: Cursor und Eingabe bleiben
        fa.click()
        fa.press('Control+End')
        self.thema(b, VERTRETUNG).locator('textarea').fill('Ben übernimmt')
        fb.press('Control+Home')
        fb.press_sequentially('Ab Januar: ')
        fa.press_sequentially(' (Empfang hängt aus)', delay=270)   # langsam: Zwischendurch wird abgefragt, aber nie gespeichert
        self.assertTrue(fa.input_value().endswith(' (Empfang hängt aus)'), fa.input_value())
        for _ in range(80):
            if fa.input_value().startswith('Ab Januar: ') and fa.input_value() == fb.input_value():
                break
            a.wait_for_timeout(100)
        self.assertEqual(fa.input_value(), fb.input_value())
        self.assertRegex(fa.input_value(), r'(?s)^Ab Januar: .* \(Empfang hängt aus\)$')
        for _ in range(80):
            if self.thema(a, VERTRETUNG).locator('textarea').input_value() == 'Ben übernimmt':
                break
            a.wait_for_timeout(100)
        self.assertEqual(self.thema(a, VERTRETUNG).locator('textarea').input_value(), 'Ben übernimmt', 'andere Felder ziehen nach, obwohl A gerade schreibt')
        self.assertTrue(a.evaluate("() => document.activeElement.dataset.bsFeld === 'ergebnis'"), 'Schreibmarke bleibt im Feld')

    def test_ohne_verbindung_geht_nichts_verloren(self):
        self.erlaubt = '503'
        s = self.seite()
        s.route('**/besprechung/tun', lambda r: r.fulfill(status=503, body='{}'))
        s.on('dialog', lambda d: d.accept())
        f = self.thema(s, WARTEZEIT).locator('textarea')
        f.fill('Bleibt stehen')
        s.locator('.error', has_text='503').first.wait_for()
        self.assertEqual(f.input_value(), 'Bleibt stehen')
        s.unroute('**/besprechung/tun')
        self.bis("SELECT COUNT(*) FROM besprechung_themen WHERE ergebnis = 'Bleibt stehen'", [(1,)], 'wird von selbst nachgeholt')

    def test_antwort_verloren_nichts_doppelt(self):
        """Der Server hat gespeichert, die Antwort kam nicht an, inzwischen wurde weitergetippt."""
        self.erlaubt = 'ERR_FAILED'
        s = self.seite()
        s.on('dialog', lambda d: d.accept())

        def verlieren(r):
            r.fetch()
            r.abort()
        s.route('**/besprechung/tun', verlieren)
        f = self.thema(s, WARTEZEIT).locator('textarea')
        f.press_sequentially('Ab Januar')
        s.locator('.error', has_text='Keine Verbindung').first.wait_for()
        f.press_sequentially(' zwei Akutzeiten')
        s.unroute('**/besprechung/tun')
        f.blur()
        self.bis("SELECT ergebnis FROM besprechung_themen WHERE quelle = 'befragung' AND ergebnis <> ''", [('Ab Januar zwei Akutzeiten',)], 'einmal, nicht doppelt')

    def test_aufgabe_und_verlassen(self):
        s = self.seite()
        t = self.thema(s, VERTRETUNG)
        t.get_by_role('button', name='Aufgabe').click()
        z = t.locator('.bs-aufgabe')
        z.wait_for()
        self.assertTrue(z.locator('input[type=text]').evaluate('(e) => e === document.activeElement'), 'gleich lostippen')
        s.keyboard.type('Rezepte vorbereiten')
        z.locator('select').select_option('ben')
        z.locator('input[type=date]').fill('2027-01-02')
        t.locator('textarea').press_sequentially('Ben übernimmt')
        s.goto(self.url.replace('/besprechung', '/handbuch'))   # sofort weg: Getipptes ist trotzdem gespeichert
        self.bis("SELECT COUNT(*) FROM besprechung_themen WHERE ergebnis = 'Ben übernimmt'", [(1,)], 'Ergebnis')
        self.bis("SELECT text, login, bis FROM besprechung_aufgaben ORDER BY id DESC LIMIT 1", [('Rezepte vorbereiten', 'ben', '2027-01-02')], 'Aufgabe')
        s.goto(self.url)
        self.thema(s, VERTRETUNG).get_by_role('button', name='Aufgabe löschen').click()
        self.assertEqual(self.thema(s, VERTRETUNG).locator('.bs-aufgabe').count(), 1, 'erst nach der Rückfrage')
        s.locator('.loeschen-frage button').first.click()
        self.thema(s, VERTRETUNG).locator('.bs-aufgabe').wait_for(state='detached')

    def test_reihenfolge_und_herunternehmen(self):
        s = self.seite()
        n = self.titel(s)
        self.assertEqual(n[0], VERTRETUNG)
        self.thema(s, VERTRETUNG).locator('textarea').focus()   # irgendwo im Thema genügt
        s.keyboard.press('Alt+ArrowDown')
        for _ in range(50):
            if self.titel(s)[1] == VERTRETUNG:
                break
            s.wait_for_timeout(50)
        self.assertEqual(self.titel(s)[:2], [n[1], VERTRETUNG], 'mit der Tastatur')
        s.wait_for_timeout(500)
        self.assertTrue(self.thema(s, VERTRETUNG).locator('textarea').evaluate('(e) => e === document.activeElement'), 'gleich noch einmal möglich')
        von, nach = self.thema(s, WARTEZEIT).locator('.zieh-griff'), self.thema(s, n[1])
        von.scroll_into_view_if_needed()
        a = von.bounding_box()
        s.mouse.move(a['x'] + 5, a['y'] + 5)
        s.mouse.down()
        for _ in range(12):   # nach oben ziehen; am Rand rollt die Seite mit
            z = nach.bounding_box()
            s.mouse.move(a['x'] + 5, max(5, z['y'] + 4), steps=4)
            s.wait_for_timeout(60)
        s.mouse.up()
        s.wait_for_timeout(700)
        self.assertEqual(self.titel(s)[0], WARTEZEIT, 'mit der Maus')
        s.reload()
        self.assertEqual(self.titel(s)[0], WARTEZEIT, 'gespeichert')
        self.thema(s, WARTEZEIT).get_by_role('button', name='Von der Liste nehmen').click()
        self.thema(s, WARTEZEIT).wait_for(state='detached')
        s.locator('.zieh-meldung').get_by_role('button', name='Rückgängig').click()
        self.thema(s, WARTEZEIT).wait_for()
        self.assertEqual(self.titel(s)[0], WARTEZEIT, 'wieder an derselben Stelle')

    def test_vorfuehren(self):
        s = self.seite(adresse='?vorfuehren=1')
        sichtbar = s.locator('li.bs-thema:visible')
        self.assertEqual(sichtbar.count(), 1)
        n = s.locator('li.bs-thema').count()
        s.keyboard.press('ArrowRight')
        self.assertEqual(s.locator('[data-bs-nr]').inner_text(), '2')
        s.keyboard.press('PageDown')
        s.keyboard.press('ArrowLeft')
        self.assertEqual(s.locator('[data-bs-nr]').inner_text(), '2')
        s.keyboard.press('ArrowLeft')
        self.assertEqual(sichtbar.locator('h3').inner_text(), VERTRETUNG)
        f = sichtbar.locator('textarea')
        f.fill('ab')
        s.keyboard.press('ArrowLeft')
        s.keyboard.type('x')
        self.assertEqual(f.input_value(), 'axb', 'im Feld bewegen die Pfeile die Schreibmarke')
        s.keyboard.press('Escape')
        s.get_by_role('button', name='Vertagen').click()
        s.locator('[data-bs-nr]', has_text='2').wait_for()
        self.assertEqual(self.db('SELECT vertagt, ergebnis FROM besprechung_themen WHERE titel = ?', VERTRETUNG), [(1, 'axb')])
        for _ in range(n - 2):
            s.get_by_role('button', name='Nächstes Thema').click()
        self.assertEqual(s.locator('[data-bs-nr]').inner_text(), str(n))
        s.keyboard.press('ArrowRight')
        self.assertIn('vorfuehren=1', s.url, 'Pfeiltaste beendet nichts aus Versehen')
        s.get_by_role('button', name='Zum Abschluss').click()
        s.get_by_role('button', name='Abschließen und allen vorlegen').wait_for()

    def test_abschluss_und_rueckgaengig(self):
        s, zweiter = self.seite(), self.seite()
        self.thema(s, VERTRETUNG).locator('textarea').fill('Ben übernimmt am 2. Januar')
        s.get_by_role('button', name='Abschließen und allen vorlegen').click()   # sofort: das eben Getippte kommt noch mit
        s.locator('.bs-protokoll .bs-ergebnis', has_text='Ben übernimmt am 2. Januar').wait_for()
        s.get_by_text('1 von 5 gelesen').first.wait_for()
        zweiter.locator('.bs-protokoll').wait_for()   # der andere PC landet von selbst beim Protokoll
        s.locator('.zieh-meldung').get_by_role('button', name='Rückgängig').click()
        s.get_by_role('button', name='Abschließen und allen vorlegen').wait_for()
        self.assertEqual(self.thema(s, VERTRETUNG).locator('textarea').input_value(), 'Ben übernimmt am 2. Januar')

    def test_handy_abschluss_zeigt_protokoll_von_oben(self):
        s = self.seite(390, 844)
        s.locator('a.vg-zeile', has_text='Heute').click()
        s.locator('#bs-live').wait_for()
        s.get_by_role('button', name='Abschließen und allen vorlegen').click()
        t = s.locator('.bs-protokoll h2')
        t.wait_for()
        s.wait_for_timeout(2000)   # core.js führt die Stelle noch kurz nach
        y = t.bounding_box()['y']
        self.assertTrue(0 <= y < 400, f'Protokoll beginnt bei {y}')
        k = s.get_by_role('button', name='Wieder öffnen')
        self.assertLess(s.locator('.bs-protokoll .bs-knoepfe a').bounding_box()['height'], 50, 'Knöpfe einzeilig')
        k.click()
        s.get_by_role('button', name='Abschließen und allen vorlegen').wait_for()

    def test_handy(self):
        s = self.seite(390, 844, '?als=carla')
        self.breite(s, 'Teambesprechung')
        self.assertLess(s.locator('#vorschlagen').bounding_box()['y'], 600, 'Vorschlagen steht am Handy oben')
        s.fill('#bs-thema', 'Kaffeemaschine <defekt>')
        with s.expect_request(lambda r: r.method == 'POST' and r.url.endswith('/besprechung')):
            s.get_by_role('button', name='Auf die Liste').click()
        s.locator('p.notice').first.wait_for()
        self.assertEqual(self.db("SELECT COUNT(*) FROM besprechung_themen WHERE titel = 'Kaffeemaschine <defekt>'"), [(1,)])
        for u in ('', '?vorfuehren=1', '?neu=1', '?b=1', '?protokolle=1'):
            s.goto(self.url + u)
            self.breite(s, u)
        s.goto(self.url)
        klein = s.locator('#bs-live').evaluate(
            "(e) => [...e.querySelectorAll('button, a.button, input, select, textarea')].filter((x) => x.offsetParent && "
            "x.getBoundingClientRect().height < 34).map((x) => x.outerHTML.slice(0, 80))")
        self.assertEqual(klein, [], 'mit dem Finger zu treffen')

    def test_termin_am_letzten_mittwoch(self):
        s = self.seite(adresse='?neu=1')
        for tag, wort in (('2027-01-12', 'am zweiten Dienstag'), ('2027-01-27', 'am letzten Mittwoch')):
            s.fill('[name=tag]', tag)
            s.locator('[name=tag]').dispatch_event('change')
            self.assertEqual(s.locator('[name=nr]').evaluate('(e) => e.selectedOptions[0].textContent'), wort)
        s.select_option('[name=art]', 'woche')
        self.assertFalse(s.locator('[name=nr]').is_visible(), 'nur bei monatlich und vierteljährlich')


if __name__ == '__main__':
    unittest.main()
