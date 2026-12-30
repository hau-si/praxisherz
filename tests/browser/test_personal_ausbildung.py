"""Personal, Ausbildungsweg und weitere Anträge im echten Browser (Chromium über Playwright) gegen die Vorschau mit erfundenen Daten: Breite, ein Klick je Stufe, Antrag stellen.
Ohne Playwright übersprungen. Aufruf: python3 -B -m unittest -v tests/browser/test_personal_ausbildung.py"""
import os
import pathlib
import shutil
import subprocess
import sys
import tempfile
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from test_ablaeufe import BROWSER, ROOT, freier_port, sync_playwright, warten_auf  # noqa: E402

SEITEN = ['/team?ansicht=ausbildung', '/team?ansicht=ausbildung&plan=1', '/team?ansicht=ausbildung&plan=1&neu=1', '/urlaub?ansicht=sonst', '/ausbildung-druck?ma=4']


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class PersonalAusbildung(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-ausb-')
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp, PHP_CLI_SERVER_WORKERS='3')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        port = freier_port()
        cls.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT, env=env,
                                      stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
        warten_auf(port)
        cls.host = f'http://127.0.0.1:{port}'
        cls.url = cls.host + '/personal'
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
        cls.server.terminate()
        cls.server.wait()
        shutil.rmtree(cls.tmp, ignore_errors=True)

    def seite(self, breite, als=''):
        k = self.browser.new_context(viewport={'width': breite, 'height': 900})
        if als:
            k.add_cookies([{'name': 'vorschau_als', 'value': als, 'url': self.host}])
        self.addCleanup(k.close)
        return k.new_page()

    def test_breite(self):
        for breite in (390, 820, 1024):
            for als, seiten in (('', SEITEN), ('emil', ['/', '/urlaub?ansicht=sonst&art=fahrt', '/urlaub?ansicht=sonst&art=arzt'])):
                s = self.seite(breite, als)
                for x in seiten:
                    self.assertEqual(s.goto(self.url + x).status, 200, x)
                    self.assertTrue(s.evaluate('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth'), f'{x} ist bei {breite} zu breit')

    def test_ein_klick_je_stufe(self):
        s = self.seite(1280)
        s.goto(self.url + '/team?ansicht=ausbildung')
        zeile = s.locator('.au-tafel tr', has=s.get_by_role('button', name='Stufe 1 abzeichnen')).first
        name = zeile.locator('strong').inner_text()
        zeile.get_by_role('button', name='Stufe 1 abzeichnen').click()
        s.wait_for_url('**ok=ausb-stufe**')
        zeile = s.locator('.au-tafel tr', has_text=name)
        self.assertEqual(zeile.locator('.au-stufe i.voll').count(), 1)
        zeile.get_by_role('button', name='Letzte Stufe zurücknehmen').click()   # core.js fragt an der Stelle nach
        self.assertEqual(zeile.locator('.au-stufe i.voll').count(), 1)

    def test_antrag(self):
        s = self.seite(390, 'emil')
        s.goto(self.url + '/urlaub?ansicht=sonst')
        s.fill('input[name=was]', 'Kasack, Größe S')
        s.get_by_role('button', name='Beantragen').click()
        s.wait_for_url('**ok=antrag**')
        self.assertIn('Kasack, Größe S', s.locator('main').inner_text())
        s.goto(self.url + '/urlaub?ansicht=sonst&art=arzt')
        self.assertEqual(s.locator('#antrag input[type=text], #antrag textarea').count(), 0, 'kein Feld für den Grund')


if __name__ == '__main__':
    unittest.main()
