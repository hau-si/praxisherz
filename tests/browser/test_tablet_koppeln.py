"""Tablet koppeln im echten Browser über den echten Briefkasten: Der Code gilt nur einmal, Neuladen und eine verlorene Antwort schaden nicht, das iPad koppelt erst
beim Start vom Symbol, ein Code früherer Art läuft weiter. Nur erfundene Daten. Aufruf: python3 -B -m unittest -v tests/browser/test_tablet_koppeln.py"""
import hashlib
import hmac
import json
import os
import subprocess
import sys
import time
import urllib.request

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from test_ablaeufe import ROOT  # noqa: E402
import test_fragebogen_karten as karten  # noqa: E402

TID, BW = 'T' * 22, 'B' * 21 + 'A'
IPAD = "Object.defineProperty(Navigator.prototype, 'standalone', {get: () => false, configurable: true});"


def setUpModule():
    if not karten.sync_playwright:
        raise karten.unittest.SkipTest('Playwright fehlt')


def pruef(code):
    js = 'require(process.argv[1]).zugang(process.argv[2]).then(z => process.stdout.write(z))'
    zugang = subprocess.run(['node', '-e', js, str(ROOT / 'briefkasten/public/tablet.js'), code], check=True, capture_output=True, text=True).stdout
    return hashlib.sha256(zugang.encode()).hexdigest()


class Koppeln(karten.unittest.TestCase):
    setUpClass = classmethod(karten.Karten.setUpClass.__func__)
    tearDownClass = classmethod(karten.Karten.tearDownClass.__func__)

    def setUp(self):
        self.basis = f'http://127.0.0.1:{self.ports["bk"]}'
        self.fehler = []

    def abgleich(self, code, bis=3600):
        t = {'id': TID, 'name': 'Wartezimmer', 'praxis': 'Praxis Dr. med. Erika Beispiel', 'pruef': pruef(code)}
        if bis is not None:
            t['koppeln'] = {'bis': int(time.time()) + bis}
        zeit = str(int(time.time()))
        koerper = json.dumps({'zeit': int(zeit), 'tablets': [t], 'nonce': os.urandom(8).hex()})
        signatur = hmac.new(b'a' * 64, f'{zeit}\n{koerper}'.encode(), hashlib.sha256).hexdigest()
        kopf = {'Content-Type': 'application/json', 'X-Praxisherz-Zeit': zeit, 'X-Praxisherz-Signatur': signatur}
        with urllib.request.urlopen(urllib.request.Request(f'{self.basis}/v1/abgleich', koerper.encode(), kopf), timeout=10) as r:
            j = json.load(r)
        self.assertTrue(j['koppeln'])
        return j['tablets'][0]

    def geraet(self, ipad=False):
        ctx = self.browser.new_context(viewport={'width': 1024, 'height': 768})
        self.addCleanup(ctx.close)
        if ipad:
            ctx.add_init_script(IPAD)
        pg = ctx.new_page()
        pg.set_default_timeout(9000)
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.on('console', lambda m: self.fehler.append(m.text) if 'Content Security' in m.text else None)
        return pg

    def verbunden(self, pg):
        pg.locator('.tb-gross', has_text='Praxis Dr. med. Erika Beispiel').wait_for()

    def bild(self, pg, name):
        if os.environ.get('KOPPELN_BILDER'):
            pg.screenshot(path=f'{os.environ["KOPPELN_BILDER"]}/{name}.png')

    def test_einmal(self):
        code = 'a' * 42 + 'A'
        self.abgleich(code)
        link = f'{self.basis}/t/{TID}#e.{code}.{BW}'
        a = self.geraet()
        # Die Antwort geht verloren, danach wird neu geladen: dasselbe Geheimnis gelingt noch einmal
        verloren = []

        def abfangen(r):
            if not verloren:
                r.fetch()
                verloren.append(1)
                return r.abort()
            return r.continue_()
        a.route('**/koppeln', abfangen)
        a.goto(link)
        a.locator('.tb-klein', has_text='Keine Verbindung').wait_for()
        a.reload()
        self.verbunden(a)
        self.assertNotIn(code, a.evaluate('location.href + JSON.stringify(localStorage)'))
        # Zweites Gerät mit demselben Code
        b = self.geraet()
        b.goto(link)
        b.locator('.tb-klein', has_text='schon benutzt').wait_for()
        self.bild(b, 'benutzt')
        # Neu laden mit und ohne Code in der Adresse (das Symbol trägt ihn weiter)
        for ziel in (f'{self.basis}/t/{TID}', link):
            a.goto('about:blank')
            a.goto(ziel)
            self.verbunden(a)
        # Die Praxis übernimmt es erst beim nächsten Abgleich; bis dahin schickt sie weiter den alten Prüfwert
        self.assertIn('kopplung', self.abgleich(code))
        a.reload()
        self.verbunden(a)
        self.assertEqual(self.fehler, [])

    def test_ipad_erst_vom_symbol(self):
        code = 'b' * 42 + 'A'
        self.abgleich(code)
        link = f'{self.basis}/t/{TID}#e.{code}.{BW}'
        safari = self.geraet(ipad=True)
        safari.goto(link)
        safari.locator('.tb-frage', has_text='Zum Home-Bildschirm').wait_for()
        self.bild(safari, 'ipad')
        self.assertIn(code, safari.url)
        symbol = self.geraet()        # eigener Speicher wie auf dem iPad
        symbol.goto(link)
        self.verbunden(symbol)
        safari.locator('button', has_text='Ohne Symbol').click()
        safari.locator('.tb-klein', has_text='schon benutzt').wait_for()

    def test_abgelaufen_und_neuer_code(self):
        code, neu = 'c' * 42 + 'A', 'd' * 42 + 'A'
        self.abgleich(code, -5)
        pg = self.geraet()
        pg.goto(f'{self.basis}/t/{TID}#e.{code}.{BW}')
        pg.locator('.tb-klein', has_text='abgelaufen').wait_for()
        self.abgleich(neu)
        pg.goto('about:blank')
        pg.goto(f'{self.basis}/t/{TID}#e.{neu}.{BW}')
        self.verbunden(pg)

    def test_frueherer_code_laeuft_weiter(self):
        code = 'e' * 42 + 'A'
        self.abgleich(code, None)
        for _ in range(2):
            pg = self.geraet()
            pg.goto(f'{self.basis}/t/{TID}#{code}.{BW}')
            self.verbunden(pg)
        # dasselbe Gerät mit neuem Code; das alte Lesezeichen stört danach nicht
        neu = 'f' * 42 + 'A'
        self.abgleich(neu)
        pg.goto('about:blank')
        pg.goto(f'{self.basis}/t/{TID}#e.{neu}.{BW}')
        self.verbunden(pg)
        pg.goto('about:blank')
        pg.goto(f'{self.basis}/t/{TID}#{code}.{BW}')
        self.verbunden(pg)


if __name__ == '__main__':
    karten.unittest.main()
