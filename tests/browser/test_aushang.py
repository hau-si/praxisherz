"""Praxisaushang von Hand drucken im echten Browser: ein Klick beim ersten Druck, Rückfrage vor dem zweiten und wenn im Formular daneben etwas ungespeichert
ist (sonst ginge es still verloren), am Handy ohne Querrollen bedienbar. Seiten aus aushang-vorschau.php, ohne Server.
Aufruf: python3 -B -m unittest -v tests/browser/test_aushang.py"""
import os
import pathlib
import shutil
import subprocess
import tempfile
import unittest
import urllib.parse

try:
    from playwright.sync_api import sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Aushang(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-aushang-')
        cls.addClassCleanup(shutil.rmtree, cls.tmp, True)
        subprocess.run(['php', 'tests/browser/aushang-vorschau.php', cls.tmp], cwd=ROOT, check=True, timeout=60)
        pw = sync_playwright().start()
        cls.addClassCleanup(pw.stop)
        try:
            cls.browser = pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox'], **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:  # kein Browser installiert
            raise unittest.SkipTest(f'Kein Browser: {e}') from None
        cls.addClassCleanup(cls.browser.close)

    def seite(self, name, breite=1440):
        pg = self.browser.new_page(viewport={'width': breite, 'height': 800})
        self.addCleanup(pg.close)
        self.gesendet = []
        fehler = []

        def dienst(route):
            pfad = urllib.parse.urlparse(route.request.url)
            if pfad.path.startswith('/assets/'):
                datei = ROOT / 'core/public' / pfad.path[1:]
                route.fulfill(path=datei) if datei.is_file() else route.fulfill(status=404)
            elif route.request.method == 'POST':
                daten = dict(urllib.parse.parse_qsl(route.request.post_data or '', keep_blank_values=True))
                if daten.get('aktion') == 'vorschau':
                    route.fulfill(content_type='application/json', body='{"ok": false, "fehler": ""}')
                    return
                self.gesendet.append(daten)
                route.fulfill(content_type='text/html', body='<p>gedruckt</p>')
            elif pfad.path == '/verwaltung/zeiten':
                route.fulfill(content_type='text/html', body=pathlib.Path(self.tmp, name + '.html').read_text())
            else:
                route.fulfill(content_type='application/json', body='{}')
        pg.route('**/*', dienst)
        pg.on('pageerror', lambda e: fehler.append(str(e)))
        self.addCleanup(lambda: self.assertEqual(fehler, []))
        pg.goto('http://praxis.example.org/verwaltung/zeiten')
        return pg

    def test_ein_klick(self):
        for name, zurueck in (('eintrag', 'eintrag'), ('seite', 'aushang')):
            pg = self.seite(name)
            pg.get_by_role('button', name='Drucken (3 Stück)').click()
            pg.get_by_text('gedruckt', exact=True).wait_for()
            self.assertEqual([(g['aktion'], g['zurueck'], g['gesehen']) for g in self.gesendet], [('aushang-drucken', zurueck, '')])

    def test_zweiter_druck_fragt(self):
        for name in ('eintrag-gedruckt', 'seite-gedruckt'):
            pg = self.seite(name)
            pg.get_by_role('button', name='Drucken (3 Stück)').click()
            self.assertIn('Schon gedruckt. Noch einmal?', pg.locator('.loeschen-frage').inner_text())
            self.assertEqual(self.gesendet, [])
            pg.locator('.loeschen-frage').get_by_role('button', name='Ja').click()
            pg.get_by_text('gedruckt', exact=True).wait_for()
            self.assertTrue(len(self.gesendet) == 1 and self.gesendet[0]['gesehen'].isdigit())

    def test_ungespeichertes_fragt(self):
        for name, feld in (('eintrag', 'input[name=titel]'), ('seite', 'textarea[name=vorlage]')):
            pg = self.seite(name)
            pg.locator(feld).fill('Betriebsausflug')
            pg.get_by_role('button', name='Drucken (3 Stück)').click()
            self.assertIn('Ohne Ihre Änderungen drucken?', pg.locator('.loeschen-frage').inner_text())
            pg.locator('.loeschen-frage').get_by_role('button', name='Abbrechen').click()
            self.assertEqual((self.gesendet, pg.locator(feld).input_value()), ([], 'Betriebsausflug'))

    def test_enter_speichert(self):
        pg = self.seite('eintrag')
        pg.locator('input[name=titel]').press('Enter')
        pg.get_by_text('gedruckt', exact=True).wait_for()
        self.assertEqual(self.gesendet[0]['aktion'], 'ereignis')

    def test_handy(self):
        for name in ('eintrag-gedruckt', 'seite-gedruckt'):
            pg = self.seite(name, 390)
            knopf = pg.get_by_role('button', name='Drucken (3 Stück)')
            knopf.scroll_into_view_if_needed()
            k = knopf.bounding_box()
            self.assertTrue(k['x'] >= 0 and k['x'] + k['width'] <= 390 and k['height'] >= 36, k)
            knopf.click()
            f = pg.locator('.loeschen-frage').bounding_box()
            self.assertLessEqual(f['x'] + f['width'], 390)
            self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), 390)
            if os.environ.get('PH_BILDER'):
                pg.screenshot(path=f"{os.environ['PH_BILDER']}/{name}-390.png", full_page=True)


if __name__ == '__main__':
    unittest.main()
