"""„Läuft gerade“ auf Module und Updates (V::laeuft, core.js): kein Neuladen alle paar Sekunden, nur geänderte Teile, am Ende einmal richtig."""
import http.server
import os
import pathlib
import threading
import unittest

try:
    from playwright.sync_api import sync_playwright
except ImportError:
    sync_playwright = None
ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)


def seite(schritt, fertig=False):
    kasten = '' if fertig else ('<div class="working" data-leise="2"><div data-leise-teil="stand"><strong>Update läuft</strong>'
                                f'<p>Aktueller Schritt: {schritt}.</p></div></div>')
    knopf = '' if fertig else ' disabled aria-busy="true"'
    return ('<!doctype html><html lang="de"><head><meta charset="utf-8"><link rel="stylesheet" href="/core.css"></head><body><main>'
            f'<button class="secondary dreh"{knopf}><svg class="ico" viewBox="0 0 24 24"></svg></button>{kasten}'
            f'<span id="z" data-leise-teil="zustand">{"fertig" if fertig else "läuft"}</span></main><script src="/core.js"></script></body></html>')


@unittest.skipUnless(sync_playwright, 'Playwright fehlt')
class Leise(unittest.TestCase):
    def setUp(self):
        stand = self.stand = {'antwort': (200, seite('laden')), 'fragen': []}

        class H(http.server.BaseHTTPRequestHandler):
            def do_GET(self):
                datei = {'/core.css': 'css', '/core.js': 'javascript'}.get(self.path)
                if datei:
                    status, art, inhalt = 200, f'text/{datei}', (ROOT / 'core/public/assets' / self.path[1:]).read_bytes()
                elif self.path == '/verwaltung/updates':
                    stand['fragen'].append(self.headers.get('X-Praxisherz-Hintergrund') == '1')
                    status, inhalt = stand['antwort']
                    art, inhalt = 'text/html; charset=utf-8', inhalt.encode()
                else:
                    status, art, inhalt = 404, 'text/plain', b''
                self.send_response(status)
                self.send_header('Content-Type', art)
                self.send_header('Content-Length', str(len(inhalt)))
                self.end_headers()
                self.wfile.write(inhalt)

            def log_message(self, *a):
                pass
        s = http.server.ThreadingHTTPServer(('127.0.0.1', 0), H)
        self.addCleanup(s.server_close)
        self.addCleanup(s.shutdown)
        threading.Thread(target=s.serve_forever, daemon=True).start()
        pw = sync_playwright().start()
        self.addCleanup(pw.stop)
        try:
            b = pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox'], **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:
            raise unittest.SkipTest(f'Kein Browser: {e}') from None
        self.addCleanup(b.close)
        self.pg = b.new_page()
        self.url = f'http://127.0.0.1:{s.server_address[1]}/verwaltung/updates'

    def test_ohne_blinken(self):
        pg, stand = self.pg, self.stand
        pg.goto(self.url)
        # Es dreht sich nur der Pfeil selbst, kein zweiter Kreis
        self.assertEqual(pg.evaluate("getComputedStyle(document.querySelector('.dreh'), '::after').content"), 'none')
        self.assertEqual(pg.evaluate("getComputedStyle(document.querySelector('.dreh .ico')).animationName"), 'ph-dreh')
        pg.evaluate("window.nochDa = true; window.kasten = document.querySelector('.working')")
        stand['antwort'] = (200, seite('Dienste neu starten'))
        pg.get_by_text('Aktueller Schritt: Dienste neu starten.').wait_for(timeout=15000)
        stand['antwort'] = (502, 'weg')
        pg.get_by_text('Praxisherz startet gerade neu.').wait_for(timeout=15000)
        stand['antwort'] = (200, seite('aufräumen'))
        pg.get_by_text('Aktueller Schritt: aufräumen.').wait_for(timeout=15000)
        self.assertTrue(pg.evaluate("window.nochDa && window.kasten === document.querySelector('.working')"), 'Seite wurde neu geladen')
        stand['antwort'] = (200, seite('', fertig=True))
        pg.locator('#z', has_text='fertig').wait_for(timeout=15000)
        pg.locator('.working').wait_for(state='detached', timeout=15000)
        self.assertFalse(pg.evaluate('window.nochDa === true'))
        self.assertEqual(stand['fragen'].count(False), 2, 'am Anfang und genau einmal am Ende')


if __name__ == '__main__':
    unittest.main()
