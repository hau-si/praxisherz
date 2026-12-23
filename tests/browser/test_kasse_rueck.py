"""„Rückgängig“ nach dem Verschicken in der Kasse (ksRueck in rueckfrage.js) im echten Browser: Der Auftrag wartet im Browser, geht beim Verlassen
der Ansicht sofort und immer genau einmal hinaus. Gezählt wird am Server (kleiner Zwischenserver), weil Playwright Anfragen beim Schließen nicht
sicher sieht; verschickt wird nie etwas. Aufruf: python3 -B -m unittest -v tests/browser/test_kasse_rueck.py"""
import http.client
import json
import os
import pathlib
import shutil
import socket
import subprocess
import tempfile
import threading
import time
import unittest
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from typing import ClassVar

try:
    from playwright.sync_api import sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)
VERSAND = ('invoice_letter', 'invoice_email', 'receipt_email', 'versand_senden', 'vorgaenge_post')


class Zwischen(BaseHTTPRequestHandler):
    """Reicht alles an die Vorschau weiter; Versandaktionen werden nur gezählt und beantwortet."""
    ziel = 0
    gesendet: ClassVar[list] = []
    ablehnen: ClassVar[str] = ''   # '' | 'server' (Fehler des Versands) | 'abgemeldet' (nginx leitet zur Anmeldung um)

    def log_message(self, *_):
        pass

    def weiter(self):
        koerper = self.rfile.read(int(self.headers.get('Content-Length') or 0))
        if self.path.endswith('/api.php'):
            d = json.loads(koerper or b'{}')
            if d.get('action') in VERSAND:
                self.gesendet.append(dict(d, marken=bool(self.headers.get('X-Praxisherz-Csrf'))))
                if self.ablehnen == 'abgemeldet':
                    return self.antwort(200, [('Content-Type', 'text/html')], b'<!doctype html><title>Anmelden</title>')
                art = [('Content-Type', 'application/json'),   # wie ks_rueck_vermerken (json-rahmen.php), geprüft in test_vermerk_des_servers
                       ('Set-Cookie', f"ks_rueck_{self.headers.get('X-Praxisherz-Rueck')}={'nein' if self.ablehnen else 'ok'}; Path=/kasse/; Max-Age=600; SameSite=Strict")]
                if self.ablehnen:
                    return self.antwort(422, art, json.dumps({'error': 'Letterxpress hat abgelehnt.'}).encode())
                return self.antwort(200, art, json.dumps({'message': 'Testversand übergeben.', 'status': 'sent', 'fehler': 0}).encode())
        c = http.client.HTTPConnection('127.0.0.1', self.ziel, timeout=60)
        c.request(self.command, self.path, koerper or None, {k: v for k, v in self.headers.items() if k.lower() not in ('connection', 'accept-encoding')})
        r = c.getresponse()
        inhalt = r.read()
        self.antwort(r.status, [(k, v) for k, v in r.getheaders() if k.lower() not in ('connection', 'content-length', 'transfer-encoding', 'date', 'server')], inhalt)
        c.close()

    def antwort(self, code, kopf, inhalt):
        try:
            self.send_response(code)
            for k, v in kopf:
                self.send_header(k, v)
            self.send_header('Content-Length', str(len(inhalt)))
            self.end_headers()
            self.wfile.write(inhalt)
        except (BrokenPipeError, ConnectionResetError):
            pass

    do_GET = do_POST = weiter


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class KasseRueckgaengig(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-rueck-')
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp, VORSCHAU_VERSAND='1')
        subprocess.run(['php', 'scripts/kasse-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0))
            Zwischen.ziel = s.getsockname()[1]
        cls.php = subprocess.Popen(['php', '-S', f'127.0.0.1:{Zwischen.ziel}', 'scripts/kasse-vorschau/router.php'], cwd=ROOT, env=env,
                                   stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        for _ in range(100):
            try:
                socket.create_connection(('127.0.0.1', Zwischen.ziel), timeout=0.2).close()
                break
            except OSError:
                time.sleep(0.1)
        cls.web = ThreadingHTTPServer(('127.0.0.1', 0), Zwischen)
        threading.Thread(target=cls.web.serve_forever, daemon=True).start()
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
        cls.web.shutdown()
        cls.web.server_close()
        cls.php.terminate()
        cls.php.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    def seite(self, sekunden, pfad='/kasse/'):
        """Seite mit der eingestellten Dauer (Verbindung „texte“ der Basis, Feld rueck)."""
        datei = pathlib.Path(self.tmp, 'verbindungen/kasse.json')
        datei.write_text(json.dumps(dict(json.loads(datei.read_text()), texte={'rueck': sekunden})))
        Zwischen.gesendet.clear()
        Zwischen.ablehnen = ''
        # Eigenes Profil, das offen bleibt: browser.new_page() beendete beim Schließen des Tabs gleich das ganze Profil und damit auch offene Anfragen
        profil = self.browser.new_context(viewport={'width': 1440, 'height': 1000})
        self.addCleanup(profil.close)
        pg = profil.new_page()
        self.fehler = []
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.goto(f'http://127.0.0.1:{self.web.server_port}{pfad}', wait_until='networkidle')
        return pg

    def per_post(self, pg):
        f = pg.frame_locator('iframe')
        f.locator('.invoice-send').click()
        f.get_by_role('button', name='Per Post').click()
        f.locator('.ks-rueck').wait_for()
        return f

    def aktionen(self):
        self.assertTrue(all(d['marken'] for d in Zwischen.gesendet))
        return [d['action'] for d in Zwischen.gesendet]

    def test_zuruecknehmen_und_ablaufen(self):
        pg = self.seite(3)
        f = self.per_post(pg)
        self.assertTrue(f.locator('.invoice-send').is_disabled())
        pg.wait_for_timeout(600)
        f.get_by_role('button', name='Rückgängig').click()
        f.get_by_text('Zurückgenommen: Es wurde nichts verschickt.').wait_for()
        pg.wait_for_timeout(3500)
        self.assertEqual(self.aktionen(), [])
        self.assertEqual(f.locator('.ks-rueck').count(), 0)
        # wieder wie vorher: Knöpfe gehen, gefragt wird erneut
        self.assertTrue(f.locator('.invoice-pay').is_enabled())
        self.per_post(pg)
        self.assertEqual(self.aktionen(), [])
        f.get_by_text('Testversand übergeben.').first.wait_for()
        self.assertEqual(self.aktionen(), ['invoice_letter'])
        self.assertEqual(self.fehler, [])

    def test_mail_eingaben_bleiben(self):
        pg = self.seite(30)
        f = pg.frame_locator('iframe')
        f.locator('.invoice-weg input[value=mail]').check()
        f.locator('.invoice-versand-feld input[type=email]').fill('erika@example.org')
        f.locator('.invoice-send').click()
        f.get_by_text('Ja, senden').dblclick()   # der zweite Klick nimmt nicht gleich wieder zurück
        pg.wait_for_timeout(600)
        self.assertIn('(30)', f.locator('.ks-rueck').inner_text().replace('(29)', '(30)'))
        f.get_by_role('button', name='Rückgängig').click()
        self.assertEqual(f.locator('.invoice-versand-feld input[type=email]').input_value(), 'erika@example.org')
        self.assertTrue(f.locator('.invoice-weg input[value=mail]').is_checked())
        self.assertEqual(self.aktionen(), [])
        self.assertEqual(self.fehler, [])

    def test_andere_rechnung(self):
        pg = self.seite(4)
        self.per_post(pg)
        pg.locator('.vg-zeile .vg-zeile-kopf').last.click()
        pg.locator('#ks-meldung', has_text='Testversand übergeben.').wait_for()   # Ergebnis zeigt die Startseite
        pg.wait_for_timeout(4500)
        self.assertEqual(self.aktionen(), ['invoice_letter'])
        self.assertEqual(self.fehler, [])

    def test_seite_verlassen(self):
        for wie in ('weg', 'neu', 'zu'):
            with self.subTest(wie=wie):
                pg = self.seite(4)
                self.per_post(pg)
                if wie == 'weg':
                    pg.goto(f'http://127.0.0.1:{self.web.server_port}/kasse/vorgaenge')
                elif wie == 'neu':
                    pg.reload()
                else:
                    pg.close(run_before_unload=False)
                time.sleep(5)
                self.assertEqual(self.aktionen(), ['invoice_letter'])

    def test_sammelversand(self):
        pg = self.seite(3)
        kasten = pg.locator('.versand-wahl')
        for i in range(kasten.count()):
            kasten.nth(i).check()
        zahl = kasten.count()
        los = pg.locator('#versand-leiste button', has_text='versenden')
        los.click()
        pg.get_by_text('Ja, versenden').click()
        pg.locator('.ks-rueck').wait_for()
        pg.locator('#inv-search').fill('a')   # Liste neu gezeichnet: Leiste bleibt, Knopf bleibt gesperrt
        self.assertTrue(los.is_disabled())
        pg.locator('#inv-search').fill('')
        # was hinausgeht, steht fest: Kästchen und „Alle markieren“ sind so lange gesperrt
        self.assertEqual(pg.locator('.versand-wahl:disabled').count(), zahl)
        self.assertTrue(pg.locator('#versand-leiste button', has_text='markieren').is_disabled())
        pg.wait_for_timeout(500)
        pg.get_by_role('button', name='Rückgängig').click()
        self.assertEqual(pg.locator('.versand-wahl:checked:enabled').count(), zahl)
        self.assertEqual(self.aktionen(), [])
        los.click()
        pg.get_by_text('Ja, versenden').click()
        pg.locator('#ks-meldung', has_text='Testversand übergeben.').wait_for()
        self.assertEqual(self.aktionen(), ['versand_senden'])
        self.assertEqual(len(Zwischen.gesendet[0]['ids']), zahl)
        self.assertEqual(self.fehler, [])

    def test_beleg_nach_der_zahlung(self):
        pg = self.seite(5)
        f = pg.frame_locator('iframe')
        f.locator('.invoice-cash').click()
        f.get_by_text('Ja, bar erhalten').click()
        f.get_by_text('Bezahlt ·').first.wait_for()
        f.locator('#receipt-mail', has_text='E-Mail-Adresse eingeben').click()
        f.locator('#receipt-email').fill('erika@example.org')
        f.locator('#receipt-mail').click()
        f.locator('.ks-rueck').wait_for()
        with pg.expect_download():   # Herunterladen verlässt die Ansicht nicht: „Rückgängig“ bleibt
            f.locator('#receipt-pdf-download').click()
        pg.wait_for_timeout(500)
        f.get_by_role('button', name='Rückgängig').click()
        f.locator('#receipt-mail-status', has_text='Zurückgenommen').wait_for()
        self.assertEqual(self.aktionen(), [])
        self.assertEqual(f.locator('#receipt-email').input_value(), 'erika@example.org')
        f.locator('#receipt-mail').click()
        f.locator('#receipt-mail-status', has_text='Testversand übergeben.').wait_for()
        self.assertEqual(self.aktionen(), ['receipt_email'])
        self.assertEqual(self.fehler, [])

    def test_vorgaenge_post(self):
        pg = self.seite(3, '/kasse/vorgaenge')
        self.vorgaenge_mit_post(pg)
        knopf = pg.locator('#vg-body button[title$="per Post senden"]').first
        knopf.click()
        pg.get_by_text('Ja, versenden').click()
        pg.locator('.ks-rueck.unten').wait_for()
        pg.wait_for_timeout(500)
        with pg.expect_download():   # Excel-Liste herunterladen verlässt die Seite nicht: „Rückgängig“ bleibt
            pg.locator('#vg-export').click()
        self.assertEqual(self.aktionen(), [])
        pg.get_by_role('button', name='Rückgängig').click()
        self.assertEqual(self.aktionen(), [])
        knopf.click()
        pg.get_by_text('Ja, versenden').click()
        pg.locator('#ks-meldung', has_text='Testversand übergeben.').wait_for()
        self.assertEqual(self.aktionen(), ['vorgaenge_post'])
        # Anmeldeseite statt Antwort: nicht als „Gesendet“ melden
        Zwischen.ablehnen = 'abgemeldet'
        knopf.click()
        pg.get_by_text('Ja, versenden').click()
        pg.locator('#ks-meldung.error', has_text='Nicht bestätigt').wait_for()
        self.assertEqual(self.fehler, [])

    def vorgaenge_mit_post(self, pg):
        def mit_post(route):   # Vorschau ohne versandfähige Zeile: Haken ergänzen
            r = route.fetch()
            d = r.json() if 'json' in r.headers.get('content-type', '') else None
            if d is None:
                route.fulfill(response=r)
                return
            if 'items' in d:
                d['rights']['letter'] = True
                for z in d['items']:
                    z['can_post'] = True
            route.fulfill(response=r, json=d)
        pg.wait_for_load_state('networkidle')   # erst die Liste vom Öffnen der Seite abwarten, sonst zeichnet sie die Rückfrage unter Last wieder weg
        pg.route('**/kasse/api.php', mit_post)
        pg.locator('#vg-today').click()
        pg.wait_for_load_state('networkidle')
        pg.locator('#vg-body button[title$="per Post senden"]').first.wait_for()

    def test_ansicht_ausgeblendet(self):
        """Bezahlte Rechnung geöffnet bzw. am Handy zurück zur Liste: Der Auftrag geht gleich hinaus, eine Ablehnung steht auf der Startseite."""
        for wie in ('detail', 'handy'):
            with self.subTest(wie=wie):
                pg = self.seite(20)
                if wie == 'handy':
                    pg.set_viewport_size({'width': 390, 'height': 800})
                    pg.locator('.vg-zeile .vg-zeile-kopf').first.click()
                    pg.frame_locator('iframe').locator('.invoice-send').wait_for()
                self.per_post(pg)
                Zwischen.ablehnen = 'server'
                if wie == 'handy':
                    pg.locator('#ks-zurueck').click()
                else:
                    pg.evaluate("detail({id: 'x'.repeat(8), number: 'B1', patient: 'Beispiel', amount_cents: 100, method: 'cash', at: 1, t2med: false})")
                pg.locator('#ks-meldung.error', has_text='Letterxpress hat abgelehnt.').wait_for(timeout=4000)
                self.assertTrue(pg.locator('#ks-meldung').is_visible())
                self.assertEqual(self.aktionen(), ['invoice_letter'])
                self.assertEqual(self.fehler, [])

    def test_reiter_igel(self):
        pg = self.seite(20)
        f = self.per_post(pg)
        pg.locator('.pk-tab[data-tab=igel]').click()
        f.locator('.ks-rueck.unten').wait_for()
        knopf = f.get_by_role('button', name='Rückgängig')
        lage = knopf.bounding_box()
        self.assertTrue(lage and 0 < lage['y'] < 1000 - lage['height'], lage)
        pg.wait_for_timeout(500)
        knopf.click()
        self.assertEqual(self.aktionen(), [])
        self.assertTrue(f.locator('#service-search').is_visible())
        pg.locator('.pk-tab[data-tab=rechnung]').click()
        self.assertTrue(f.locator('.invoice-send').is_enabled())
        self.assertEqual(self.fehler, [])

    def test_abgemeldet_beim_warten(self):
        """Sitzung zu Ende (Karte abgenommen): Der Auftrag scheitert beim Verlassen, die nächste Seite der Kasse meldet ihn – einmal."""
        for wie, frist in (('abgemeldet', True), ('server', False), ('', False)):
            with self.subTest(wie=wie):
                pg = self.seite(20)
                self.per_post(pg)
                Zwischen.ablehnen = wie
                pg.goto(f'http://127.0.0.1:{self.web.server_port}/kasse/vorgaenge')
                pg.wait_for_timeout(1500)
                self.assertEqual(self.aktionen(), ['invoice_letter'])
                if frist:   # ohne Antwort des Servers erst nach der Frist (die Anfrage könnte noch laufen): Vermerk altern lassen
                    self.assertEqual(pg.locator('#ks-meldung').count(), 0)
                    pg.evaluate("sessionStorage.setItem('ks-rueck-offen', JSON.stringify("
                                "JSON.parse(sessionStorage.getItem('ks-rueck-offen')).map(o => ({...o, zeit: o.zeit - 60000}))))")
                if wie:
                    pg.locator('#ks-meldung.error', has_text='Versand nicht bestätigt: Rechnung').wait_for(timeout=4000)
                    self.assertIn('per Post', pg.locator('#ks-meldung').inner_text())
                    pg.reload()
                    pg.wait_for_timeout(1000)
                self.assertEqual(pg.locator('#ks-meldung').count(), 0)
                self.assertIsNone(pg.evaluate("sessionStorage.getItem('ks-rueck-offen')"))
                self.assertNotIn('ks_rueck_', pg.evaluate('document.cookie'))

    def test_vermerk_des_servers(self):
        """Echte Antwort von api.php: Ergebnis im Cookie, nur mit gültiger Kennung."""
        c = http.client.HTTPConnection('127.0.0.1', Zwischen.ziel, timeout=30)
        self.addCleanup(c.close)

        def ruf(aktion, kennung, marke):
            c.request('POST', '/kasse/api.php', json.dumps({'action': aktion}), {'Content-Type': 'application/json', 'X-Praxisherz-Rueck': kennung, 'X-Praxisherz-Csrf': marke})
            r = c.getresponse()
            r.read()
            return r.status, [v for k, v in r.getheaders() if k.lower() == 'set-cookie' and 'ks_rueck' in v]
        c.request('GET', '/kasse/')
        marke = c.getresponse().read().decode().split('name="praxisherz-csrf" content="')[1].split('"')[0]
        code, kekse = ruf('open_inbox', 'ab' * 8, marke)
        self.assertEqual(code, 200)
        self.assertTrue(len(kekse) == 1 and kekse[0].startswith('ks_rueck_' + 'ab' * 8 + '=ok;') and 'path=/kasse/' in kekse[0], kekse)
        code, kekse = ruf('open_inbox', 'cd' * 8, 'falsch')
        self.assertEqual(code, 403)
        self.assertTrue(kekse and '=nein;' in kekse[0], kekse)
        self.assertEqual(ruf('open_inbox', 'x; path=/', marke)[1], [])

    def test_ohne_wartezeit(self):
        pg = self.seite(0)
        f = pg.frame_locator('iframe')
        f.locator('.invoice-send').click()
        f.get_by_role('button', name='Per Post').click()
        f.get_by_text('Testversand übergeben.').first.wait_for(timeout=2500)
        self.assertEqual(f.locator('.ks-rueck').count(), 0)
        self.assertEqual(self.aktionen(), ['invoice_letter'])


if __name__ == '__main__':
    unittest.main()
