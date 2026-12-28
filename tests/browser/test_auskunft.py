"""Auskunftspersonen: eine Zeile ohne Eintrag, Personen mit Unterschrift, Hochladen des PDFs, Zeile „Auskunft: …“ der Patientenkarte, „ruft an für …“ im
Telefonfenster. Vorschau-Server mit erfundenen Daten; PRAXISHERZ_BILDER=<Ordner> legt Bilder der Seiten ab."""
import json
import os
import pathlib
import shutil
import socket
import subprocess
import tempfile
import time
import unittest

try:
    from playwright.sync_api import sync_playwright
except ImportError:
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)
ANLEGEN = r"""
[, $root, $dir] = $argv;
require $root . '/core/php/bootstrap.php';
$v = Praxisherz\Core\Verzeichnis::class; $v::$ordner = "$dir/patienten";
$max = (int)$v::nachPatientennummer('4711')['rid'];
$rosa = $v::speichern(0, ['nummer' => '9101', 'vorname' => 'Rosa', 'nachname' => 'Allein', 'geburt' => '02.02.1935'], 'patient');
$anna = $v::auskunftSpeichern($max, 0, ['name' => 'Anna Beispiel', 'art' => 'ehe', 'art_text' => 'Ehefrau', 'telefon' => '0170 1112223', 'umfang' => 'alles'], 'Test');
$tom = $v::auskunftSpeichern($max, 0, ['name' => 'Tom Muster', 'art' => 'kind', 'telefon' => '030 7778889', 'umfang' => 'termine', 'bis' => '31.12.2099'], 'Test');
$weg = $v::auskunftSpeichern($max, 0, ['name' => 'Wilma Früher', 'art' => 'pflegedienst'], 'Test');
$v::auskunftWiderrufen($max, $weg, 'Test');
$uwe = $v::speichern(0, ['nummer' => '9102', 'vorname' => 'Uwe', 'nachname' => 'Gesperrt', 'geburt' => '02.02.1940'], 'patient');
$v::auskunftWiderrufen($uwe, $v::auskunftSpeichern($uwe, 0, ['name' => 'Ina Früher', 'art' => 'kind'], 'Test'), 'Test');
echo json_encode(['max' => $max, 'rosa' => $rosa, 'anna' => $anna, 'tom' => $tom, 'uwe' => $uwe]);
"""


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Auskunft(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-auskunft-')
        cls.server = None
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp, OMP_THREAD_LIMIT='1', PHP_CLI_SERVER_WORKERS='3')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        cls.id = json.loads(subprocess.run(['php', '-r', ANLEGEN, '--', str(ROOT), cls.tmp], cwd=ROOT, env=env, check=True, capture_output=True, text=True).stdout)
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0))
            port = s.getsockname()[1]
        cls.url = f'http://127.0.0.1:{port}'
        cls.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT, env=env, start_new_session=True,
                                      stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        for _ in range(100):
            try:
                socket.create_connection(('127.0.0.1', port), timeout=0.2).close()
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
        if cls.server:
            os.killpg(cls.server.pid, 15)   # eigene Gruppe: Server und seine Arbeiter
            cls.server.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    def seite(self, pfad, breite=1440):
        pg = self.browser.new_page(viewport={'width': breite, 'height': 1000})
        self.addCleanup(pg.close)
        self.fehler = []
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.goto(self.url + pfad, wait_until='networkidle')
        return pg

    def fertig(self, pg, name):
        if os.environ.get('PRAXISHERZ_BILDER'):
            pg.screenshot(path=f"{os.environ['PRAXISHERZ_BILDER']}/{name}.png", full_page=True)
        self.assertEqual(self.fehler, [])
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0, name + ': Seite zu breit')

    def test_ohne_eintrag(self):
        """Wer nichts braucht, sieht eine Zeile; aufgeklappt das Formular."""
        for breite in (1400, 390):
            with self.subTest(breite=breite):
                pg = self.seite(f"/verwaltung/patienten?id={self.id['rosa']}", breite)
                teil = pg.locator('#auskunft')
                self.assertEqual(teil.inner_text().strip(), 'Auskunftsperson')
                self.assertLess(teil.bounding_box()['height'], 80)
                self.fertig(pg, f'auskunft-leer-{breite}')
                teil.locator('summary').first.click()
                self.assertTrue(teil.locator('input[name=name]').is_visible())
                self.fertig(pg, f'auskunft-neu-{breite}')

    def test_personen(self):
        for breite in (1400, 390):
            with self.subTest(breite=breite):
                pg = self.seite(f"/verwaltung/patienten?id={self.id['max']}&a={self.id['tom']}", breite)
                teil = pg.locator('#auskunft')
                self.assertEqual(teil.locator('.vz-ap').count(), 3)
                self.assertIn('Keine Auskunft, widerrufen am', teil.inner_text())
                self.assertTrue(teil.locator('.vz-ap[open]').get_by_text('Am Pad unterschreiben lassen').is_visible())
                teil.scroll_into_view_if_needed()
                self.fertig(pg, f'auskunft-personen-{breite}')

    def test_hochladen(self):
        pg = self.seite(f"/verwaltung/patienten?id={self.id['max']}&a={self.id['anna']}")
        feld = pg.locator(f"input[data-ap-hochladen=\"{self.id['anna']}\"]")
        feld.set_input_files({'name': 'Anna Beispiel.pdf', 'mimeType': 'application/pdf', 'buffer': b'<html>kein PDF</html>' * 10})
        meldung = pg.locator(f"[data-ap-meldung=\"{self.id['anna']}\"]")
        pg.wait_for_timeout(500)
        self.assertIn('PDF', meldung.inner_text())
        gesendet = []
        pg.on('request', lambda r: gesendet.append(r.post_data or '') if r.url.endswith('/patienten/auskunft') else None)
        with pg.expect_navigation():
            feld.set_input_files({'name': 'Anna Beispiel.pdf', 'mimeType': 'application/pdf', 'buffer': b'%PDF-1.4\n' + b'x' * 700000 + b'\n%%EOF\n'})
        self.assertEqual(len(gesendet), 2, 'zwei Teile')
        self.assertNotIn('Anna', ''.join(gesendet), 'der Name der Datei geht nicht mit')
        self.assertIn('Unterschrieben (PDF)', pg.locator('#auskunft').inner_text())
        self.assertNotIn('Ehefrau', pg.evaluate('JSON.stringify(sessionStorage) + JSON.stringify(localStorage)'))

    def test_karte(self):
        for breite in (1400, 390):
            with self.subTest(breite=breite):
                pg = self.seite(f"/verwaltung/patienten?id={self.id['max']}&ansicht=uebersicht", breite)
                zeile = pg.locator('.patient-karte .pk-ausk')
                zeile.wait_for()
                self.assertEqual(zeile.inner_text().strip().replace('\n', ' '), 'Auskunft: Anna Beispiel, Ehefrau +2')
                self.fertig(pg, f'auskunft-karte-{breite}')
                zeile.locator('button').click()
                liste = pg.locator('.pk-ausklapp')
                self.assertTrue(liste.is_visible())
                for wort in ('Tom Muster, Kind', 'nur Termine und Rezepte', 'Wilma Früher', 'widerrufen am', '0170 1112223'):
                    self.assertIn(wort, liste.inner_text())
                self.assertEqual(liste.locator('a[href^="tel:"]').count(), 0)
                self.fertig(pg, f'auskunft-karte-auf-{breite}')
                self.assertNotIn('Ehefrau', pg.evaluate('JSON.stringify(sessionStorage) + JSON.stringify(localStorage)'))

    def test_signatur_neu_geladen(self):
        """Die Signatur lädt sich nach der Unterschrift selbst neu: Der eingelöste Auftrag darf dann nicht mehr in der Adresse stehen."""
        pg = self.seite('/signatur/?auskunft=0123456789abcdef')
        self.assertIn('Diesen Auftrag gibt es nicht (mehr)', pg.locator('main').inner_text())
        self.assertNotIn('auskunft=', pg.url)
        pg.reload(wait_until='networkidle')
        self.assertNotIn('Diesen Auftrag gibt es nicht (mehr)', pg.locator('main').inner_text())

    def test_nur_widerrufen(self):
        pg = self.seite(f"/verwaltung/patienten?id={self.id['uwe']}&ansicht=uebersicht", 390)
        zeile = pg.locator('.patient-karte .pk-ausk')
        zeile.wait_for()
        self.assertTrue(zeile.inner_text().startswith('Keine Auskunft an Ina Früher (widerrufen am'), zeile.inner_text())
        self.fertig(pg, 'auskunft-widerrufen-390')


if __name__ == '__main__':
    unittest.main()
