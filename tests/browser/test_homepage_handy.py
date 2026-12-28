"""Schwebende Knöpfe und Fenster des WordPress-Plugins am Handy (ab Plugin 0.22.0): keine Überdeckung, nichts verdeckt am Seitenende, Tippflächen, große
Schrift, lange eigene Texte. Seite aus modules/homepage/tests/handy.php (erfundene Praxis); ohne Playwright oder Browser übersprungen."""
import json
import subprocess
import tempfile
import unittest
from pathlib import Path

try:
    from playwright.sync_api import sync_playwright
except ImportError:
    sync_playwright = None

WURZEL = Path(__file__).resolve().parents[2]
LANG = 'Termin online buchen, Rezept oder Überweisung bequem anfragen'[:60]


@unittest.skipUnless(sync_playwright, 'Playwright fehlt')
class Handy(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.p = sync_playwright().start()
        chrome = '/usr/bin/google-chrome' if Path('/usr/bin/google-chrome').exists() else None
        try:
            cls.browser = cls.p.chromium.launch(executable_path=chrome, args=['--no-sandbox'])
        except Exception as e:
            cls.p.stop()
            raise unittest.SkipTest(f'kein Browser: {e}') from e

    @classmethod
    def tearDownClass(cls):
        cls.browser.close()
        cls.p.stop()

    def seite(self, breite=375, hoehe=700, **wahl):
        with tempfile.NamedTemporaryFile(suffix='.html') as f:
            subprocess.run(['php', str(WURZEL / 'modules/homepage/tests/handy.php'), f.name, json.dumps(wahl)], check=True, timeout=60)
            html = Path(f.name).read_text(encoding='utf-8')
        k = self.browser.new_context(viewport={'width': breite, 'height': hoehe}, locale='de-DE')
        self.addCleanup(k.close)
        s = k.new_page()
        s.route('**', lambda r: r.fulfill(content_type='text/html', body=html) if r.request.url == 'https://www.example.org/' else r.abort())
        s.goto('https://www.example.org/')
        return s

    def kasten(self, s, wahl):
        return s.locator(wahl).evaluate('e => { const r = e.getBoundingClientRect(); return [r.left, r.top, r.right, r.bottom]; }')

    def getrennt(self, a, b):
        return a[2] <= b[0] or b[2] <= a[0] or a[3] <= b[1] or b[3] <= a[1]

    def pruefen(self, s, breite):
        s.evaluate('scrollTo(0, 1e6)')
        knopf, bewerten, letzte = (self.kasten(s, w) for w in ('.ph-af-knopf', '.ph-bw-schwebend', '#letzte'))
        self.assertTrue(self.getrennt(knopf, bewerten), f'Anfrage {knopf}, Bewerten {bewerten}')
        for k in (knopf, bewerten):
            self.assertGreaterEqual(k[0], 0)
            self.assertLessEqual(k[2], breite)
            self.assertGreaterEqual(k[3] - k[1], 44)
        if breite <= 600:
            self.assertTrue(self.getrennt(knopf, letzte), 'das Seitenende bleibt lesbar')
            self.assertGreaterEqual(bewerten[2] - bewerten[0], breite - 30, 'über die ganze Breite, kein schmaler Kasten')
        self.assertTrue(s.evaluate('document.documentElement.scrollWidth <= innerWidth'))
        ueber = s.evaluate("[...document.querySelectorAll('.ph-af-knopf, .ph-bw-schwebend')].filter(e => e.scrollWidth > e.clientWidth + 1).length")
        self.assertEqual(ueber, 0, 'Text bleibt im Knopf')

    def test_keine_ueberdeckung(self):
        for breite in (320, 375, 430, 600, 601, 1200):
            for wahl in ({}, {'groesse': 200}, {'groesse': 200, 'knopf': LANG, 'bewerten': 'Wie zufrieden waren Sie mit uns? Bewerten'}):
                with self.subTest(breite=breite, **wahl):
                    self.pruefen(self.seite(breite, **wahl), breite)

    def test_ein_schwebender_knopf(self):
        s = self.seite()
        self.assertEqual(s.locator('.ph-af-knopf').inner_text(), 'Termin & Anfrage')
        oben = self.kasten(s, '.ph-af-knopf')
        self.assertEqual((oben[2], oben[3]), (363, 688))
        self.assertGreater(self.kasten(s, '.ph-bw-schwebend')[1], 700, 'Bewerten erst am Seitenende')
        self.assertIn('Rezept', self.seite(1200).locator('.ph-af-knopf').inner_text())
        # nur Bewerten: schwebt allein, verdeckt am Ende nichts
        s = self.seite(320, groesse=200, anfrage=False, termin=False)
        self.assertEqual(self.kasten(s, '.ph-bw-schwebend')[3], 688)
        s.evaluate('scrollTo(0, 1e6)')
        self.assertTrue(self.getrennt(self.kasten(s, '.ph-bw-schwebend'), self.kasten(s, '#letzte')))
        # nur Anfrage
        s = self.seite(320, groesse=200, bewerten='', knopf=LANG)
        s.evaluate('scrollTo(0, 1e6)')
        self.assertTrue(self.getrennt(self.kasten(s, '.ph-af-knopf'), self.kasten(s, '#letzte')))

    def test_formular_auf_der_seite(self):
        """Kurzcode: Der Knopf fällt weg, am Seitenende bleibt nur „Praxis bewerten“ ohne Lücke."""
        s = self.seite(kurzcode=True)
        self.assertFalse(s.locator('.ph-af-knopf').is_visible())
        s.evaluate('scrollTo(0, 1e6)')
        self.assertGreater(self.kasten(s, '.ph-bw-schwebend')[3], 660)

    def test_tippen(self):
        s = self.seite()
        s.locator('#suche').focus()
        self.assertFalse(s.locator('.ph-af-knopf').is_visible(), 'weicht der Bildschirmtastatur')
        s.locator('#suche').blur()
        s.locator('.ph-af-knopf').click()
        s.locator('.ph-af-kachel:has(input[value=rezept])').click()
        s.locator('.ph-af [name=vorname]').focus()
        s.keyboard.press('Escape')
        self.assertFalse(s.locator('dialog').evaluate('d => d.open'))
        self.assertEqual(s.evaluate('document.activeElement.className'), 'ph-af-knopf', 'Tastatur steht wieder auf dem Knopf')

    def test_formular(self):
        for breite in (320, 375, 430):
            with self.subTest(breite=breite):
                s = self.seite(breite)
                s.locator('.ph-af-knopf').click()
                for art in ('rezept', 'ueberweisung', 'sonstiges'):
                    s.locator(f'.ph-af-kachel:has(input[value={art}])').click()
                for plus in s.locator('.ph-af-plus').all():
                    plus.click()
                klein = s.evaluate("""[...document.querySelectorAll('.ph-af-fenster :is(button, a, input:not([type=checkbox], [type=radio]), textarea,' +
                        '.ph-af-check, .ph-af-wahl label)')]
                    .filter(e => e.getClientRects().length && !e.closest('.ph-af-fang'))
                    .map(e => [e.className || e.name || e.textContent, e.getBoundingClientRect().width, e.getBoundingClientRect().height])
                    .filter(x => x[1] < 43.9 || x[2] < 43.9)""")
                self.assertEqual(klein, [], 'Tippflächen mindestens 44 px')
                self.assertTrue(s.evaluate("(d => d.scrollWidth <= d.clientWidth)(document.querySelector('.ph-af-fenster'))"), 'nichts breiter als das Handy')
                self.assertEqual(self.kasten(s, '.ph-af-fenster'), [0, 0, breite, 700])
                senden = s.locator('.ph-af-senden')
                senden.scroll_into_view_if_needed()
                self.assertLessEqual(self.kasten(s, '.ph-af-senden')[3], 700)


if __name__ == '__main__':
    unittest.main()
