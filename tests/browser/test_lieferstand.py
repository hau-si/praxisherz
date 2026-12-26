"""Karten „Zahlen aus T2med“ im echten Browser mit dem ausgelieferten core.js und nachgestellten Antworten: Der Stand erneuert sich von selbst, und wird anderswo ausgeschaltet,
bleibt „liest gerade“ nicht stehen. Aufruf: python3 -B -m unittest -v tests/browser/test_lieferstand.py"""
import json
import os
import pathlib
import unittest

try:
    from playwright.sync_api import sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)
ORT = 'https://praxis.example.org'


def block(lage, laeuft, text):
    return f'<div class="t2-stand" role="status" data-t2-stand="hinweise" data-lage="{lage}" data-laeuft="{laeuft}"><p>{text}</p></div>'


@unittest.skipUnless(sync_playwright, 'Playwright fehlt')
class Lieferstand(unittest.TestCase):
    def ablauf(self, tippen, danach):
        with sync_playwright() as p:
            b = p.chromium.launch(executable_path=BROWSER, args=['--no-sandbox'])
            s = b.new_page()
            stand = {'html': block('liest', 1, 'liest gerade'), 'seiten': 0, 'koepfe': []}

            def antwort(r):
                pfad = r.request.url[len(ORT):]
                if pfad == '/core.js':
                    r.fulfill(content_type='text/javascript', body=(ROOT / 'core/public/assets/core.js').read_text(encoding='utf-8'))
                elif pfad == '/verwaltung/t2med/stand':
                    stand['koepfe'].append(r.request.headers.get('x-praxisherz-hintergrund'))
                    r.fulfill(content_type='application/json', body=json.dumps({'stand': {'hinweise': stand['html']}}))
                elif pfad.startswith('/seite'):
                    stand['seiten'] += 1
                    r.fulfill(content_type='text/html; charset=utf-8', body=f'<!doctype html><html lang="de"><body><main>{stand["html"]}<input id="feld"></main>'
                              '<script src="/core.js"></script></body></html>')
                else:
                    r.fulfill(status=404, body='')
            s.route('**/*', antwort)
            s.goto(ORT + '/seite')
            if tippen:
                s.fill('#feld', 'angefangen')
            stand['html'] = danach
            s.locator('[data-lage="liest"]').wait_for(state='detached', timeout=9000)
            s.wait_for_timeout(300)
            erg = (stand['seiten'], s.locator('[data-t2-stand]').count(), s.input_value('#feld'), s.locator('main').inner_text())
            self.assertEqual({'1'}, set(stand['koepfe']))
            b.close()
            return erg

    def test_gelesen_ohne_neuladen(self):
        seiten, bloecke, feld, text = self.ablauf(True, block('gelesen', 0, '1.234 Patienten'))
        self.assertEqual((1, 1, 'angefangen'), (seiten, bloecke, feld))
        self.assertIn('1.234 Patienten', text)

    def test_inzwischen_ausgeschaltet(self):
        self.assertEqual((2, 0, ''), self.ablauf(False, '')[:3])
        self.assertEqual((1, 0, 'angefangen'), self.ablauf(True, '')[:3])


if __name__ == '__main__':
    unittest.main()
