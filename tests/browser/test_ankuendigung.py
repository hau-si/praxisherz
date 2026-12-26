"""Ankündigung vor Neustart und Sicherheitsupdate (core.js, letzter Block; Daten aus GET /sitzung/stand): erscheint auf jeder offenen Seite, wird
höchstens einmal in der Minute je Browser gefragt und verlängert die Sitzung nicht. Seiten und Antworten sind nachgestellt."""
import json
import pathlib
import shutil
import time
import unittest

try:
    from playwright.sync_api import sync_playwright
except ImportError:
    sync_playwright = None

from test_aushang import BROWSER

ROOT = pathlib.Path(__file__).resolve().parents[2]
ASSETS = ROOT / 'core' / 'public' / 'assets'
SEITE = '''<!doctype html><html lang="de"><head><meta charset="utf-8"><link rel="stylesheet" href="/assets/core.css"></head>
<body data-sitzung="1800"><aside class="side"><a class="side-person" data-login="anna" href="/konto">Anna</a>%s</aside>
<main><h1>Seite</h1></main><script src="/assets/core.js"></script></body></html>'''


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Ankuendigung(unittest.TestCase):
    def setUp(self):
        self.pw = sync_playwright().start()
        self.addCleanup(self.pw.stop)
        self.browser = self.pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox'], **({'executable_path': BROWSER} if BROWSER else {}))
        self.addCleanup(self.browser.close)
        self.stand, self.fragen, self.admin = None, [], True
        self.kontext = self.browser.new_context()
        self.kontext.route('**/*', self.antwort)

    def antwort(self, route):
        pfad = route.request.url.split('example.org', 1)[1].split('?')[0]
        if pfad == '/sitzung/stand':
            if route.request.headers.get('x-praxisherz-hintergrund') == '1':
                self.fragen.append(pfad)
            route.fulfill(content_type='application/json', body=json.dumps({'rest': 1500, 'ankuendigung': self.stand}))
        elif pfad.startswith('/assets/core.'):
            route.fulfill(content_type='text/css' if pfad.endswith('css') else 'text/javascript', body=(ASSETS / pfad[8:]).read_text(encoding='utf-8'))
        elif pfad == '/':
            route.fulfill(content_type='text/html', body=SEITE % ('<a href="/verwaltung/server">Server</a>' if self.admin else ''))
        else:
            route.fulfill(status=404, body='')

    def seite(self):
        s = self.kontext.new_page()
        s.goto('https://example.org/')
        return s

    def test_erscheint_und_laesst_sich_schliessen(self):
        self.stand = {'um': int(time.time()) + 500, 'kennung': 'n1', 'titel': 'Der Server startet um 14:20 neu, etwa 3 Minuten.', 'text': 'Bitte speichern. <b>x</b>'}
        s = self.seite()
        leiste = s.locator('.ank-leiste')
        leiste.wait_for(timeout=8000)
        self.assertIn('14:20', leiste.inner_text())
        self.assertIn('<b>x</b>', leiste.inner_text())            # nur Text, nie HTML
        self.assertEqual(leiste.locator('a').get_attribute('href'), '/verwaltung/server?bereich=neustart#sicherheitsupdates')
        zweite = self.seite()
        zweite.locator('.ank-leiste').wait_for(timeout=8000)
        self.assertEqual(len(self.fragen), 1)                     # der zweite Tab nimmt die Antwort des ersten
        leiste.get_by_role('button', name='Verstanden').click()
        self.assertEqual(s.locator('.ank-leiste').count(), 0)

    def test_ohne_adminrechte_kein_link(self):
        self.admin = False
        self.stand = {'um': int(time.time()) + 500, 'kennung': 'n2', 'titel': 'Der Server startet neu.', 'text': 'Bitte speichern.'}
        s = self.seite()
        s.locator('.ank-leiste').wait_for(timeout=8000)
        self.assertEqual(s.locator('.ank-leiste a').count(), 0)

    def test_nichts_zu_sagen(self):
        s = self.seite()
        s.wait_for_timeout(3000)
        self.assertEqual((len(self.fragen), s.locator('.ank-leiste').count()), (1, 0))


if __name__ == '__main__':
    unittest.main()
