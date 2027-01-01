"""QM, Kühlschranktemperaturen im echten Browser (Chromium über Playwright) gegen die Vorschau mit erfundenen Daten: Antwort mit einem Klick,
Datei hineinziehen und einmal bestätigen, Reihenfolge und Breite am Handy. Ohne Playwright übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_kuehlschrank.py"""
import base64
import datetime
import os
import pathlib
import re
import shutil
import subprocess
import sys
import tempfile
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from test_ablaeufe import BROWSER, ROOT, freier_port, sync_playwright, warten_auf  # noqa: E402

ABLEGEN = """([name, b64]) => {
  const feld = document.querySelector('[data-ks-hoch]');
  const roh = Uint8Array.from(atob(b64), z => z.charCodeAt(0));
  const dt = new DataTransfer();
  dt.items.add(new File([roh], name, { type: 'text/csv' }));
  for (const t of ['dragenter', 'dragover', 'drop']) feld.dispatchEvent(new DragEvent(t, { bubbles: true, cancelable: true, dataTransfer: dt }));
}"""


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Kuehlschrank(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-kuehl-')
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp, PHP_CLI_SERVER_WORKERS='3')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        port = freier_port()
        cls.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT, env=env,
                                      stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
        warten_auf(port)
        cls.url = f'http://127.0.0.1:{port}/qm/kuehlschrank'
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

    def seite(self, breite=1440, hoehe=1000):
        s = self.browser.new_page(viewport={'width': breite, 'height': hoehe})
        s.set_default_timeout(15000)
        self.fehler = []
        s.on('pageerror', lambda e: self.fehler.append(str(e)))
        s.on('console', lambda m: self.fehler.append(m.text) if m.type == 'error' else None)
        self.addCleanup(s.close)
        return s

    def test_1_handy_frage_vor_dem_kalender(self):
        s = self.seite(390, 800)
        s.goto(self.url)
        frage, kalender = s.locator('#tag').bounding_box(), s.locator('.ks-kalender').bounding_box()
        ablage, karte = s.locator('.ks-leiste').bounding_box(), s.locator('.ks-ampel').first.bounding_box()
        self.assertLess(karte['y'], frage['y'])
        self.assertLess(frage['y'], kalender['y'], 'offene Frage steht vor dem Kalender')
        self.assertLess(kalender['y'], ablage['y'], 'Hochladen und Drucken folgen darunter')
        for breite in (390, 768, 1024, 1440):
            s.set_viewport_size({'width': breite, 'height': 800})
            for u in ('', '/einstellungen?k=1'):
                s.goto(self.url + u)
                self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0, f'{u} bei {breite} px')
            s.goto(self.url)
            zu_breit = s.evaluate('''[...document.querySelectorAll('.ks-tag .ks-w')]
                .filter(e => e.getBoundingClientRect().right > e.parentElement.getBoundingClientRect().right + 0.5).length''')
            self.assertEqual(zu_breit, 0, f'Temperaturen passen in die Kacheln bei {breite} px')
        self.assertEqual(self.fehler, [])

    def test_2_antwort_mit_einem_klick(self):
        s = self.seite()
        s.goto(self.url)
        karte = s.locator('.ks-ampel').first
        self.assertIn('Kühlt richtig, 1 Antwort fehlt', karte.inner_text())   # rot, aber klar: die Temperatur stimmt gerade
        knopf = s.locator('form[data-ks-frage] .ks-ok')
        self.assertTrue(knopf.is_disabled())
        grund = s.get_by_text('Bitte zuerst eine Antwort wählen oder schreiben.')
        self.assertTrue(grund.is_visible())
        s.get_by_text('Tür stand offen, wieder geschlossen').click()
        self.assertTrue(knopf.is_enabled())
        self.assertTrue(grund.is_hidden())
        knopf.click()
        s.get_by_text('Dr. med. Erika Beispiel, ').first.wait_for()
        self.assertIn('geklärt', s.locator('#tag').inner_text())
        self.assertNotIn('Antwort fehlt', s.locator('.ks-ampel').first.inner_text())
        # Zweiter Kühlschrank mit einem Klick auf seine Karte: dort fehlen Werte (gelb)
        s.locator('.ks-ampel').nth(1).click()
        s.get_by_text('Strom war ausgefallen').wait_for()
        self.assertIn('Laborkühlschrank', s.locator('.ks-ampel[aria-current], .ks-ampel.an, .ks-ampel.gewaehlt').first.inner_text())
        self.assertEqual(self.fehler, [])

    def test_3_datei_hineinziehen_und_einmal_bestaetigen(self):
        s = self.seite()
        s.goto(self.url + '?k=2')
        gestern = datetime.date.today() - datetime.timedelta(days=200)
        zeilen = ''.join(f'"{gestern:%Y-%m-%d} {h:02d}:{m:02d}","21.{h % 9}","{4 + (h % 5) / 10:.1f}"\n' for h in range(24) for m in (0, 15, 30, 45))
        csv = ('"Zeit","Raum","Kabel"\n' + zeilen).encode()
        s.evaluate(ABLEGEN, ['Export neu.csv', base64.b64encode(csv).decode()])
        s.wait_for_url('**/kuehlschrank/datei?id=*')
        self.assertIn('Export neu.csv', s.locator('main').inner_text())
        # Hochgeladen auf der Seite des Laborkühlschranks: Der Vorschlag passt schon, ein Klick genügt
        self.assertEqual(['nicht in dieser Datei' in t for t in s.locator('label:has(input:checked)').all_inner_texts()], [True, False])
        self.assertIn('Kabel', s.locator('label:has(input:checked)').nth(1).inner_text())
        s.get_by_role('button', name='Stimmt, einlesen').click()
        s.wait_for_url('**/kuehlschrank?k=2**')
        # Gleicher Aufbau, anderer Tag: ohne Rückfrage
        csv2 = csv.replace(f'{gestern:%Y-%m-%d}'.encode(), f'{gestern + datetime.timedelta(days=1):%Y-%m-%d}'.encode())
        s.evaluate(ABLEGEN, ['Export danach.csv', base64.b64encode(csv2).decode()])
        s.get_by_text('96 neue Werte').wait_for()
        self.assertIn('/kuehlschrank?k=2', s.url)
        self.assertEqual(self.fehler, [])

    def test_4_unvollstaendiger_tag_heisst_nie_in_ordnung(self):
        s = self.seite()
        s.goto(self.url + '/einstellungen?neu=1')
        s.fill('[name=name]', 'Probekühlschrank')
        s.get_by_role('button', name='Anlegen').click()
        s.wait_for_url('**ok=kuehl-neu**')
        nr = re.search(r'k=(\d+)', s.url).group(1)
        tag = datetime.date.today() - datetime.timedelta(days=4)
        zeilen = ''.join(f'{tag:%d.%m.%Y};{h:02d}:{m:02d};{4 + (h % 5) / 10:.1f}\n' for h in range(9) for m in (0, 20, 40))
        s.evaluate(ABLEGEN, ['halber Tag.csv', base64.b64encode(('Datum;Uhrzeit;Probe\n' + zeilen).encode()).decode()])
        s.wait_for_url('**/kuehlschrank/datei?id=*')
        s.get_by_role('button', name='Stimmt, einlesen').click()
        s.wait_for_url(f'**/kuehlschrank?k={nr}**')
        s.goto(f'{self.url}?k={nr}&tag={tag:%Y-%m-%d}')
        text = s.locator('#tag').inner_text()
        self.assertIn('unvollständig', text.lower())
        self.assertIn('Nur Werte bis 08:40 Uhr', text)
        self.assertNotIn('in ordnung', text.lower())
        self.assertIn('Keine neuen Werte', s.locator('.ks-ampel[aria-current], .ks-ampel.an, .ks-ampel.gewaehlt').first.inner_text())
        for breite in (360, 1440):
            s.set_viewport_size({'width': breite, 'height': 800})
            s.goto(f'{self.url}/druck?k={nr}&monat={tag:%Y-%m}')
            self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0, f'Nachweis bei {breite} px')
            blatt = s.locator('body').inner_text()
            self.assertIn('nur Werte bis 08:40 Uhr', blatt)
            self.assertNotIn('Keine Lücken', blatt)
        self.assertEqual(self.fehler, [])


if __name__ == '__main__':
    unittest.main()
