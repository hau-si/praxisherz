"""Eingeklappte Seitenleiste: Der frei gewordene Platz gehört dem Arbeitsbereich, auch auf breiten Bildschirmen. Am Handy ragt nichts über den Rand."""
import os
import unittest

BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)
WURZEL = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
try:
    from playwright.sync_api import sync_playwright
except ImportError:
    sync_playwright = None


def seite(main='<main class="modul"><section class="card">Inhalt</section></main>', html=''):
    with open(os.path.join(WURZEL, 'core/public/assets/core.css'), encoding='utf-8') as f:
        css = f.read()
    return ('<!doctype html><html lang="de" class="' + html + '"><head><meta name="viewport" content="width=device-width, initial-scale=1"><style>' + css
            + 'main.dk { max-width: 1900px; }</style></head><body><div class="layout"><aside class="side">Menü</aside>' + main + '</div></body></html>')


@unittest.skipUnless(sync_playwright, 'Playwright fehlt')
class Breite(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.p = sync_playwright().start()
        cls.browser = cls.p.chromium.launch(args=['--no-proxy-server', '--no-sandbox'], **({'executable_path': BROWSER} if BROWSER else {}))

    @classmethod
    def tearDownClass(cls):
        cls.browser.close()
        cls.p.stop()

    def breiten(self, fenster, **mehr):
        """(Breite offen, Breite eingeklappt) des Arbeitsbereichs"""
        s = self.browser.new_page(viewport={'width': fenster, 'height': 800})
        s.set_content(seite(**mehr))
        aus = []
        for _ in range(2):
            aus.append(s.evaluate("document.querySelector('main').getBoundingClientRect().width"))
            s.evaluate("document.querySelector('aside.side').classList.add('schmal')")
        s.close()
        return aus

    def test_arbeitsbereich_waechst(self):
        for fenster in (1024, 1366, 1920, 2560):
            offen, schmal = self.breiten(fenster)
            self.assertEqual(round(schmal - offen), 192, fenster)
        offen, schmal = self.breiten(2560, main='<main class="modul dk">Inhalt</main>')
        self.assertEqual((offen, schmal), (1900, 2092))

    def test_handy_bleibt(self):
        offen, schmal = self.breiten(390)
        self.assertEqual(offen, schmal)
        self.assertGreaterEqual(offen, 370)        # ganze Breite, höchstens ohne den Rollbalken

    def test_lange_knopfleiste(self):
        """Tablet hochkant: Eine lange Knopfleiste im Seitenkopf bricht um, statt aus der Seite zu ragen."""
        knoepfe = ''.join(f'<a class="button" href="#{n}">Ein längerer Knopf {n}</a>' for n in range(5))
        for fenster in (768, 820):
            s = self.browser.new_page(viewport={'width': fenster, 'height': 800})
            s.set_content(seite(main='<main class="modul"><header class="seitenkopf"><h1>Titel</h1><div class="start-tools">' + knoepfe + '</div></header></main>'))
            self.assertLessEqual(s.evaluate("Math.max(...[...document.querySelectorAll('.start-tools a')].map((a) => a.getBoundingClientRect().right))"), fenster)
            s.close()


if __name__ == '__main__':
    unittest.main()
