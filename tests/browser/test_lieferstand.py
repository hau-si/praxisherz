"""Kasten „Lesen“ (Zahlen aus T2med) im echten Browser mit dem ausgelieferten core.js und nachgestellten Antworten:
Der Stand erneuert sich von selbst, und wird anderswo ausgeschaltet,
bleibt „liest gerade“ nicht stehen. Knöpfe sind gesperrt, solange es läuft. Im Modul holt core.js den Kasten bei der Basis.
Aufruf: python3 -B -m unittest -v tests/browser/test_lieferstand.py"""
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


def kasten(html, sperre=''):
    aus = ' disabled' if sperre else ''
    return ('<div class="t2-lesen" data-t2-lesen="/verwaltung/t2med/stand"><form>'
            f'<button data-t2-knopf="alles"{aus}>'
            f'<span data-frei="Alles jetzt lesen">{sperre or "Alles jetzt lesen"}</span></button></form><ul><li>{html}</li></ul></div>') if html else ''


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
                    r.fulfill(content_type='application/json', body=json.dumps({
                        'stand': {'hinweise': stand['html']} if stand['html'] else {}, 'knopf': {'alles': '', 'hinweise': ''}, 'marke': {'hinweise': ['ok', 'gelesen']}}))
                elif pfad.startswith('/seite'):
                    stand['seiten'] += 1
                    r.fulfill(content_type='text/html; charset=utf-8', body=f'<!doctype html><html lang="de"><body><main>'
                              f'{kasten(stand["html"], "liest gerade …")}<span data-t2-marke="hinweise">x</span><input id="feld"></main>'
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
            if danach:
                knopf = s.locator('[data-t2-knopf]')
                self.assertEqual((True, 'Alles jetzt lesen'), (knopf.is_enabled(), knopf.inner_text()))
                self.assertEqual(('gelesen', 'tag ok'), (s.locator('[data-t2-marke]').inner_text(), s.locator('[data-t2-marke]').get_attribute('class')))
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

    def test_im_modul(self):
        with sync_playwright() as p:
            b = p.chromium.launch(executable_path=BROWSER, args=['--no-sandbox'])
            s = b.new_page()
            fragen = []

            def antwort(r):
                pfad = r.request.url[len(ORT):]
                if pfad == '/core.js':
                    r.fulfill(content_type='text/javascript', body=(ROOT / 'core/public/assets/core.js').read_text(encoding='utf-8'))
                elif pfad == '/holen':
                    fragen.append(pfad)
                    r.fulfill(content_type='application/json', body=json.dumps({
                        'html': kasten(block('liest', 1, 'liest gerade'), 'liest gerade …').replace('/verwaltung/t2med/stand', '/stand')}))
                elif pfad == '/stand':
                    fragen.append(pfad)
                    r.fulfill(content_type='application/json', body=json.dumps({'stand': {'hinweise': block('gelesen', 0, 'fertig')}, 'knopf': {'alles': ''}, 'marke': {}}))
                elif pfad == '/seite':
                    r.fulfill(content_type='text/html; charset=utf-8', body='<!doctype html><html lang="de"><body><main>'
                              '<div data-t2-holen="/holen"><p>Wird gelesen</p></div></main><script src="/core.js"></script></body></html>')
                else:
                    r.fulfill(status=404, body='')
            s.route('**/*', antwort)
            s.goto(ORT + '/seite')
            s.locator('[data-lage="liest"]').wait_for(timeout=4000)
            self.assertNotIn('Wird gelesen', s.locator('main').inner_text())
            self.assertTrue(s.locator('[data-t2-knopf]').is_disabled())
            s.locator('[data-lage="gelesen"]').wait_for(timeout=9000)
            self.assertTrue(s.locator('[data-t2-knopf]').is_enabled())
            self.assertEqual(['/holen', '/stand'], fragen)
            b.close()


if __name__ == '__main__':
    unittest.main()
