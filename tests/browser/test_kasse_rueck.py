"""Verschicken mit „Rückgängig“ in der Kasse (ksVerschicken in rueckfrage.js) im echten Browser: Die Aufträge warten in der Startseite, während
weitergearbeitet wird; jeder geht genau einmal hinaus, beim Verlassen der ganzen Seite sofort. Gezählt wird am Server (kleiner Zwischenserver), weil
Playwright Anfragen beim Schließen nicht sicher sieht; verschickt wird nie etwas. Aufruf: python3 -B -m unittest -v tests/browser/test_kasse_rueck.py"""
import http.client
import json
import os
import pathlib
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import threading
import time
import unittest
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from typing import ClassVar

try:
    from playwright.sync_api import expect, sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)
HEIM = '''require "core/php/modul/Praxisherz.php"; PraxisherzPatienten::$ordner = $argv[1]; mkdir($argv[1]); PraxisherzPatienten::verzeichnis();
$v = Praxisherz\\Core\\Verzeichnis::class; $v::$ordner = $argv[1]; $v::$nurLesen = false;
$v::speichern(0, ["name" => "Seniorenheim Beispiel", "kurz" => "SH Beispiel", "telefon" => "", "fax" => "", "email_fest" => "station@example.org", "kim" => ""], "fest", "Test");'''
VERSAND = ('invoice_letter', 'invoice_email', 'receipt_email', 'versand_senden', 'vorgaenge_post')


class Zwischen(BaseHTTPRequestHandler):
    """Reicht alles an die Vorschau weiter; Versandaktionen werden nur gezählt und beantwortet."""
    ziel = 0
    gesendet: ClassVar[list] = []
    durchlassen: ClassVar[bool] = False   # Versand an die echte api.php (nur E-Mail: im Testmodus der Kasse geht nichts hinaus)
    ablehnen: ClassVar[str] = ''   # '' | 'server' (Fehler des Versands) | 'abgemeldet' (nginx leitet zur Anmeldung um)

    def log_message(self, *_):
        pass

    def weiter(self):
        koerper = self.rfile.read(int(self.headers.get('Content-Length') or 0))
        if self.path.endswith('/api.php'):
            d = json.loads(koerper or b'{}')
            if d.get('action') in VERSAND:
                self.gesendet.append(dict(d, marken=bool(self.headers.get('X-Praxisherz-Csrf'))))
            if d.get('action') in VERSAND and not self.durchlassen:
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
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp, VORSCHAU_VERSAND='1', PRAXISHERZ_PATIENTEN_ORDNER=cls.tmp + '/patienten')
        subprocess.run(['php', '-r', HEIM, '--', cls.tmp + '/patienten'], cwd=ROOT, check=True)
        subprocess.run(['php', 'scripts/kasse-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        datei = next(pathlib.Path(cls.tmp).rglob('payments.sqlite'))
        db = sqlite3.connect(datei)   # genug offene Rechnungen (erfunden): Manche Tests kassieren eine
        vorlage = db.execute("SELECT id FROM invoice_inbox WHERE invoice_number = 'IG2026-0002'").fetchone()[0]
        for i in range(4):
            db.execute("""INSERT INTO invoice_inbox (id, invoice_number, invoice_date, amount_cents, patient_name, patient_birthdate, received_at, pdf)
                SELECT ?, ?, invoice_date, 2000 + ?, ?, ?, received_at - 60, pdf FROM invoice_inbox WHERE invoice_number = 'IG2026-0002'""",
                       (f'{i:x}' * 32, f'IG2026-001{i}', i, f'Beispiel-{"ABCD"[i]}, Erika', f'1970-01-0{i + 1}'))
            shutil.copy(datei.parent / 'rechnungen' / f'{vorlage}.pdf', datei.parent / 'rechnungen' / f'{f"{i:x}" * 32}.pdf')
        db.commit()
        db.close()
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
        Zwischen.durchlassen = False
        # Eigenes Profil, das offen bleibt: browser.new_page() beendete beim Schließen des Tabs gleich das ganze Profil und damit auch offene Anfragen
        profil = self.browser.new_context(viewport={'width': 1440, 'height': 1000})
        self.addCleanup(profil.close)
        pg = profil.new_page()
        self.fehler = []
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.goto(f'http://127.0.0.1:{self.web.server_port}{pfad}', wait_until='networkidle')
        return pg

    def per_post(self, pg):
        """Verschicken an der offenen Rechnung: ein Klick (ohne gemerkten Weg eine Rückfrage), danach steht unten in der Startseite die Zeile."""
        f = pg.frame_locator('iframe')
        f.locator('.invoice-send').click()
        f.get_by_role('button', name='Per Post').click()
        pg.locator('.ks-rueck', has_text='geht gleich per Post hinaus').last.wait_for()
        return f

    def oeffnen(self, pg, nr):
        """Rechnung aus der Liste (Position) in der Kassenansicht öffnen; liefert ihre Nummer."""
        # Der Patientenkopf steht über der Liste: erst fertig zeichnen lassen; die Basis nimmt 0,4 s nach einem Sprung keinen Klick an (core.js, einfuegen).
        expect(pg.locator('.patient-karte .pk-raster[aria-hidden]')).to_have_count(0)
        pg.wait_for_timeout(450)
        zeile = pg.locator('#inbox .vg-zeile').nth(nr)
        nummer = zeile.locator('.vg-zeile-kopf small').inner_text().split(' ')[0]
        zeile.locator('.vg-zeile-kopf').click()
        pg.frame_locator('iframe').locator('#invoices h2, #invoices h3, #invoices .invoice-nr', has_text=nummer).first.wait_for()
        return nummer

    def zurueck(self, pg, nr=0):
        pg.wait_for_timeout(450)   # der zweite Klick eines Doppelklicks zählt nicht
        pg.get_by_role('button', name='Rückgängig').nth(nr).click()

    def aktionen(self):
        self.assertTrue(all(d['marken'] for d in Zwischen.gesendet))
        return [d['action'] for d in Zwischen.gesendet]

    def test_zuruecknehmen_und_ablaufen(self):
        pg = self.seite(3)
        nummer = pg.locator('#inbox .vg-zeile.aktiv .vg-zeile-kopf small').inner_text().split(' ')[0]
        f = self.per_post(pg)
        zeile = pg.locator('.ks-rueck')
        self.assertIn(f'Rechnung {nummer} geht gleich per Post hinaus', zeile.inner_text())
        self.assertNotRegex(zeile.inner_text(), 'Muster|Beispiel|Probe')   # nie der Patient
        expect(f.locator('.ks-rueck')).to_have_count(0)
        # Nur dieser Versand ruht, die Kasse ist sofort frei
        expect(f.locator('.invoice-send')).to_be_disabled()
        self.assertIn('Wird gleich verschickt', f.locator('.invoice-send').inner_text())
        for knopf in ('.invoice-pay', '.invoice-cash', '.invoice-later'):
            expect(f.locator(knopf), knopf).to_be_enabled()
        self.assertIn('wird gleich verschickt', pg.locator('#inbox .vg-zeile.aktiv').inner_text())
        self.zurueck(pg)
        pg.locator('.ks-rueck.fertig', has_text=f'Zurückgenommen: Rechnung {nummer} wurde nicht verschickt.').wait_for()
        pg.wait_for_timeout(3500)
        self.assertEqual(self.aktionen(), [])
        # wieder wie vorher: Der Knopf ist da, gefragt wird erneut
        expect(f.locator('.invoice-send')).to_be_enabled()
        self.assertNotIn('wird gleich verschickt', pg.locator('#inbox').inner_text())
        self.per_post(pg)
        self.assertEqual(self.aktionen(), [])
        pg.locator('.ks-rueck.fertig', has_text='Testversand übergeben.').wait_for()
        self.assertEqual(self.aktionen(), ['invoice_letter'])
        self.assertEqual(Zwischen.gesendet[0]['wartete'], 3)   # der Server erfährt, wie lange er wartete
        self.assertEqual(self.fehler, [])

    def test_weiterarbeiten(self):
        """Die nächste Rechnung öffnen, verschicken und kassieren: Beide Aufträge zählen für sich weiter, keiner geht vorzeitig oder doppelt hinaus."""
        pg = self.seite(7)
        erste = pg.locator('#inbox .vg-zeile.aktiv .vg-zeile-kopf small').inner_text().split(' ')[0]
        beginn = time.time()
        self.per_post(pg)
        zweite = self.oeffnen(pg, 1)
        self.assertNotEqual(erste, zweite)
        pg.wait_for_timeout(1000)
        f = self.per_post(pg)
        expect(pg.locator('.ks-rueck')).to_have_count(2)
        self.assertEqual(self.aktionen(), [])
        # zurück zur ersten: weiter gesperrt, auch in der neu geladenen Ansicht
        self.oeffnen(pg, 0)
        expect(f.locator('.invoice-send')).to_be_disabled()
        self.assertFalse(pg.evaluate("ksVerschicken({aktion: 'versand_senden', daten: {}, was: '', posten: items.map(i => ({id: i.id, nummer: i.number})), kopf: {}})"))
        f.locator('.invoice-cash').click()
        f.locator('.ks-frage').get_by_text('Abbrechen').click()
        pg.locator('.ks-rueck.fertig', has_text=f'Rechnung {erste}: Testversand übergeben.').wait_for()
        self.assertGreaterEqual(time.time() - beginn, 6.5)
        self.assertEqual([d['invoice_id'] for d in Zwischen.gesendet], [pg.locator('#inbox .vg-zeile').nth(0).get_attribute('data-id')])
        self.zurueck(pg)   # die zweite allein zurücknehmen
        pg.wait_for_timeout(3000)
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
        self.assertRegex(pg.locator('.ks-rueck').inner_text(), r'geht gleich per E-Mail hinaus\s*Rückgängig\s*\((29|30)\)')
        expect(f.locator('.invoice-versand-feld input[type=email]')).to_be_disabled()
        self.zurueck(pg)
        self.assertEqual(f.locator('.invoice-versand-feld input[type=email]').input_value(), 'erika@example.org')
        expect(f.locator('.invoice-versand-feld input[type=email]')).to_be_enabled()
        expect(f.locator('.invoice-weg input[value=mail]')).to_be_checked()
        self.assertEqual(self.aktionen(), [])
        self.assertEqual(self.fehler, [])

    def test_adresse_eines_heims(self):
        """Die Adresse gehört einem Heim: steht am Feld, „Verschicken“ fragt nach, und die Marke dessen, was dastand, geht mit."""
        pg = self.seite(0)
        f = pg.frame_locator('iframe')
        f.locator('.invoice-weg input[value=mail]').check()
        feld = f.locator('.invoice-versand-feld input[type=email]')
        feld.fill('station@example.org')
        feld.blur()
        expect(f.locator('.ks-fremd')).to_have_text('Die E-Mail-Adresse gehört SH Beispiel, nicht dem Patienten.')
        f.locator('.invoice-send').click()
        expect(f.locator('.ks-frage')).to_contain_text('gehört SH Beispiel, nicht dem Patienten')
        f.locator('.ks-frage').get_by_text('Abbrechen').click()
        self.assertEqual(self.aktionen(), [])
        f.locator('.invoice-send').click()
        f.get_by_text('Trotzdem dorthin senden').click()
        pg.wait_for_timeout(1200)
        self.assertEqual(self.aktionen(), ['invoice_email'])
        self.assertRegex(Zwischen.gesendet[0]['fremd'], '^[a-f0-9]{16}$')
        self.assertEqual(self.fehler, [])

    def test_fehlschlag_nennt_die_rechnung(self):
        """Längst eine andere Rechnung offen: Der Fehler steht mit Nummer da und bleibt, bis ihn jemand schließt; die Rechnung lässt sich neu verschicken."""
        pg = self.seite(3)
        erste = pg.locator('#inbox .vg-zeile.aktiv .vg-zeile-kopf small').inner_text().split(' ')[0]
        Zwischen.ablehnen = 'server'
        f = self.per_post(pg)
        self.oeffnen(pg, 1)
        zeile = pg.locator('.ks-rueck.fehler')
        zeile.wait_for()
        self.assertIn(f'Problem beim Verschicken, Rechnung {erste} per Post: Letterxpress hat abgelehnt.', zeile.inner_text())
        pg.wait_for_timeout(9000)
        expect(zeile).to_be_visible()
        Zwischen.ablehnen = 'abgemeldet'   # Anmeldeseite statt Antwort: nie als „verschickt“ melden
        self.oeffnen(pg, 0)
        expect(f.locator('.invoice-send')).to_be_enabled()
        self.per_post(pg)
        pg.locator('.ks-rueck.fehler', has_text='Nicht bestätigt, ob verschickt wurde.').wait_for()
        expect(pg.locator('.ks-rueck')).to_have_count(1)   # der frühere Fehler zu dieser Rechnung ist überholt
        pg.locator('.ks-rueck.fehler button').click()
        expect(pg.locator('.ks-rueck')).to_have_count(0)
        self.assertEqual(self.aktionen(), ['invoice_letter', 'invoice_letter'])
        self.assertEqual(self.fehler, [])

    def test_seite_verlassen(self):
        for wie in ('weg', 'neu', 'zu'):
            with self.subTest(wie=wie):
                pg = self.seite(20)
                self.per_post(pg)
                self.oeffnen(pg, 1)
                self.per_post(pg)
                self.assertEqual(self.aktionen(), [])
                if wie == 'weg':
                    pg.goto(f'http://127.0.0.1:{self.web.server_port}/kasse/vorgaenge')
                elif wie == 'neu':
                    pg.reload()
                else:
                    pg.close(run_before_unload=False)
                time.sleep(2)
                self.assertEqual(self.aktionen(), ['invoice_letter', 'invoice_letter'])
                self.assertEqual(len({d['invoice_id'] for d in Zwischen.gesendet}), 2)

    def test_sammelversand(self):
        pg = self.seite(3)
        self.per_post(pg)   # wartet schon: gehört nicht noch einmal in den Sammelversand
        zahl = pg.locator('#inbox .vg-zeile').count()
        kasten = pg.locator('.versand-wahl')
        expect(kasten).to_have_count(zahl - 1)
        expect(pg.locator('#versand-leiste')).to_contain_text('Rechnungen ankreuzen')   # kein grauer Knopf ohne Grund
        expect(pg.locator('#versand-leiste button')).to_have_count(1)
        self.zurueck(pg)
        expect(kasten).to_have_count(zahl)
        for i in range(zahl):
            kasten.nth(i).check()
        los = pg.locator('#versand-leiste button', has_text='verschicken')
        los.click()
        pg.get_by_text('Ja, verschicken').click()
        pg.locator('.ks-rueck', has_text=f'{zahl} Rechnungen gehen gleich hinaus').wait_for()
        expect(pg.locator('#inbox .tag', has_text='wird gleich verschickt')).to_have_count(zahl)
        expect(kasten).to_have_count(0)
        expect(pg.frame_locator('iframe').locator('.invoice-send')).to_be_disabled()
        self.zurueck(pg)
        expect(pg.locator('.versand-wahl:checked:enabled')).to_have_count(zahl)
        self.assertEqual(self.aktionen(), [])
        los.click()
        pg.get_by_text('Ja, verschicken').click()
        pg.locator('.ks-rueck.fertig', has_text='Testversand übergeben.').wait_for()
        self.assertEqual(self.aktionen(), ['versand_senden'])
        self.assertEqual(len(Zwischen.gesendet[0]['ids']), zahl)
        self.assertEqual(self.fehler, [])

    def bar_bezahlen(self, pg):
        f = pg.frame_locator('iframe')
        f.locator('.invoice-cash').click()
        f.get_by_text('Ja, bar erhalten').click()
        f.get_by_text('Bezahlt ·').first.wait_for()
        f.locator('#receipt-mail', has_text='E-Mail-Adresse eingeben').click()
        f.locator('#receipt-email').fill('erika@example.org')
        return f

    def test_zz_beleg_und_storno_beim_warten(self):
        """Zahlungsbeleg per E-Mail: gleiche Zeile; wird die Rechnung währenddessen storniert, geht er nicht mehr hinaus. Läuft als letzter Test (zz):
        Die gemeinsame Vorschau zeigt die erste Rechnung danach als storniert."""
        pg = self.seite(4)
        f = self.bar_bezahlen(pg)
        f.locator('#receipt-mail').click()
        zeile = pg.locator('.ks-rueck', has_text='Zahlungsbeleg zu Rechnung')
        zeile.wait_for()
        expect(f.locator('#receipt-mail')).to_be_disabled()
        expect(f.locator('#document')).to_be_enabled()   # abschließen geht sofort
        with pg.expect_download():   # Herunterladen verlässt die Seite nicht: „Rückgängig“ bleibt
            f.locator('#receipt-pdf-download').click()
        self.zurueck(pg)
        f.locator('#receipt-mail-status', has_text='Zurückgenommen').wait_for()
        self.assertEqual(self.aktionen(), [])
        self.assertEqual(f.locator('#receipt-email').input_value(), 'erika@example.org')
        f.locator('#receipt-mail').click()
        f.locator('#receipt-mail-status', has_text='Testversand übergeben.').wait_for()
        self.assertEqual(self.aktionen(), ['receipt_email'])
        f.locator('#receipt-mail', has_text='erneut mailen').click()
        zeile.wait_for()
        f.locator('#stornieren').click()
        f.get_by_text('Ja, stornieren').click()
        pg.locator('.ks-rueck', has_text='ist storniert und wird nicht verschickt.').wait_for()
        pg.wait_for_timeout(4500)
        self.assertEqual(self.aktionen(), ['receipt_email'])
        self.assertEqual(self.fehler, [])

    def per_mail(self, pg):
        f = pg.frame_locator('iframe')
        f.locator('.invoice-weg input[value=mail]').check()
        f.locator('.invoice-versand-feld input[type=email]').fill('erika@example.org')
        f.locator('.invoice-send').click()
        f.get_by_text('Ja, senden').click()
        pg.locator('.ks-rueck', has_text='geht gleich per E-Mail hinaus').last.wait_for()
        return f

    def test_zz_echter_server(self):
        """Die echte api.php nimmt wartende Aufträge an, obwohl längst ein anderer Vorgang offen und der erste bar bezahlt ist; ein zweites Fenster mit
        derselben Rechnung bekommt die Ablehnung. Ebenfalls am Schluss (zz): Die Rechnungen gelten danach als verschickt."""
        pg = self.seite(8)
        Zwischen.durchlassen = True
        erste = self.oeffnen(pg, 1)
        self.per_mail(pg)
        zweite = self.oeffnen(pg, 2)
        self.per_mail(pg)
        self.oeffnen(pg, 1)
        f = pg.frame_locator('iframe')
        f.locator('.invoice-cash').click()
        f.get_by_text('Ja, bar erhalten').click()
        f.get_by_text('Bezahlt ·').first.wait_for()
        zwei = pg.context.new_page()
        zwei.goto(pg.url.split('#')[0], wait_until='networkidle')
        zwei.locator('#inbox .vg-zeile', has_text=zweite).locator('.vg-zeile-kopf').click()
        zwei.frame_locator('iframe').locator('#invoices', has_text=zweite).wait_for()
        self.per_mail(zwei)
        for nummer in (erste, zweite):
            pg.locator('.ks-rueck.fertig', has_text=f'Rechnung {nummer} wurde verschlüsselt').wait_for()
        zwei.locator('.ks-rueck.fehler', has_text=f'Rechnung {zweite} wurde inzwischen schon per E-Mail verschickt').wait_for()
        self.assertEqual(self.aktionen(), ['invoice_email'] * 3)
        self.assertEqual(self.fehler, [])

    def test_vorgaenge_post(self):
        pg = self.seite(5, '/kasse/vorgaenge')
        self.vorgaenge_mit_post(pg)
        knoepfe = pg.locator('#vg-body button[title$="per Post senden"]')
        knoepfe.nth(1).wait_for()
        zahl = knoepfe.count()
        for _ in range(2):   # zwei nebeneinander
            knoepfe.first.click()
            pg.get_by_text('Ja, verschicken').click()
        expect(pg.locator('.ks-rueck')).to_have_count(2)
        expect(knoepfe).to_have_count(zahl - 2)
        expect(pg.locator('#vg-body .tag', has_text='wird gleich verschickt')).to_have_count(2)
        for art in ('Woche', 'Tag'):   # anderer Zeitraum: Aufträge und Marken bleiben
            pg.locator('#vg-art button', has_text=art).click()
            pg.wait_for_load_state('networkidle')
            expect(pg.locator('.ks-rueck'), art).to_have_count(2)
            expect(pg.locator('#vg-body .tag', has_text='wird gleich verschickt'), art).to_have_count(2)
        with pg.expect_download():   # Excel-Liste herunterladen verlässt die Seite nicht: „Rückgängig“ bleibt
            pg.locator('#vg-export').click()
        self.assertEqual(self.aktionen(), [])
        self.zurueck(pg)
        self.zurueck(pg)
        expect(knoepfe).to_have_count(zahl)
        self.assertEqual(self.aktionen(), [])
        knoepfe.first.click()
        pg.get_by_text('Ja, verschicken').click()
        knoepfe.first.click()   # offene Rückfrage der nächsten Zeile bleibt stehen, wenn die Liste neu geladen wird
        pg.locator('.ks-rueck.fertig', has_text='Testversand übergeben.').wait_for()
        expect(pg.get_by_text('Ja, verschicken')).to_be_visible()
        # Die Liste lädt danach neu. Wer währenddessen die nächste Rückfrage öffnet, behält sie, auch wenn die Antwort erst dann kommt.
        pg.evaluate("""() => {
            const f = window.fetch;
            window.fetch = (...a) => f(...a).then(r => new Promise(z => setTimeout(() => z(r), window.phLangsam || 0)));
            window.phLangsam = 1500;
        }""")
        with pg.expect_request(lambda r: '"vorgaenge"' in (r.post_data or '')):
            pg.locator('.ks-frage').get_by_text('Abbrechen').click()
        knoepfe.first.click()
        pg.wait_for_timeout(2500)
        expect(pg.get_by_text('Ja, verschicken')).to_be_visible()
        pg.evaluate('() => { window.phLangsam = 0; }')
        pg.locator('.ks-frage').get_by_text('Abbrechen').click()
        self.assertEqual(self.aktionen(), ['vorgaenge_post'])
        # Anmeldeseite statt Antwort: nicht als „Gesendet“ melden
        Zwischen.ablehnen = 'abgemeldet'
        knoepfe.first.click()
        pg.get_by_text('Ja, verschicken').click()
        pg.locator('.ks-rueck.fehler', has_text='Nicht bestätigt').wait_for()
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
        # Die ungeänderte Liste hat auch schon einige dieser Knöpfe: auf die eigene warten (Knopf in jeder Zeile), sonst zählt der Test zu wenige
        expect(pg.locator('#vg-body tr:not(:has(button[title$="per Post senden"]))')).to_have_count(0)
        pg.locator('#vg-body button[title$="per Post senden"]').first.wait_for()

    def test_storno_rechte(self):
        """Ohne das Recht „Rechnungen stornieren“: Knopf nur an der offenen Überweisung, in Startseite und Vorgängen gleich (der Server prüft es ebenfalls)."""
        def ohne_recht(route):
            r = route.fetch()
            d = r.json() if 'json' in r.headers.get('content-type', '') else None
            if d and 'rights' in d and 'storno' in d['rights']:
                d['rights']['storno'] = False
                return route.fulfill(response=r, json=d)
            return route.fulfill(response=r)
        for pfad in ('/kasse/', '/kasse/vorgaenge'):
            with self.subTest(pfad=pfad):
                pg = self.seite(10, pfad)
                pg.route('**/kasse/api.php', ohne_recht)
                if pfad == '/kasse/':
                    pg.locator('#inv-refresh').click()
                    pg.wait_for_load_state('networkidle')
                    pg.locator('#ablage button', has_text='Alle').click()
                    for text, zahl in (('Überweisung offen', 1), ('Bar', 0)):
                        pg.locator('#inbox .vg-zeile:has(.vg-marken)', has_text=text).filter(has_not_text='storniert').first.locator('.vg-zeile-kopf').click()
                        pg.locator('#detail h2').wait_for()
                        expect(pg.locator('#detail button', has_text='Stornieren'), text).to_have_count(zahl)
                else:
                    pg.locator('#vg-art button', has_text='Woche').click()
                    pg.wait_for_load_state('networkidle')
                    pg.locator('#vg-body tr', has_text='Überweisung offen').first.wait_for()
                    offen = pg.locator('#vg-body tr', has_text='Überweisung offen')
                    # Bis die Woche ohne das Recht da ist, steht noch die Liste vom Öffnen der Seite: warten statt sofort zählen
                    storno = pg.locator('#vg-body tr:has(button[title$="stornieren"])')
                    expect(storno.filter(has_not_text='Überweisung offen')).to_have_count(0)
                    expect(storno).to_have_count(offen.count())
                self.assertEqual(self.fehler, [])

    def test_handy_und_reiter(self):
        """390 px: Die Zeilen bekommen unten eigenen Platz und verdecken keinen Knopf; in der Liste, der Kassenansicht und im Reiter „IGeL“ bleiben sie stehen."""
        pg = self.seite(25)
        pg.set_viewport_size({'width': 390, 'height': 800})
        pg.locator('.vg-zeile .vg-zeile-kopf').first.click()
        pg.frame_locator('iframe').locator('.invoice-send').wait_for()
        f = self.per_post(pg)
        pg.locator('.pk-tab[data-tab=igel]').click()
        expect(f.locator('#service-search')).to_be_visible()
        pg.locator('.pk-tab[data-tab=rechnung]').click()
        frei = """() => {
          const zeile = document.querySelector('.ks-rueck-liste').getBoundingClientRect(), menue = document.querySelector('.mnav').getBoundingClientRect();
          scrollTo(0, document.documentElement.scrollHeight);
          const unten = document.querySelector(document.body.classList.contains('ks-auf') ? '#work' : '#inbox').getBoundingClientRect().bottom;
          return {zeile: zeile.bottom <= menue.top, frei: unten <= zeile.top, breit: document.documentElement.scrollWidth <= 390 && zeile.left >= 0 && zeile.right <= 390};
        }"""
        self.assertEqual(pg.evaluate(frei), {'zeile': True, 'frei': True, 'breit': True})
        pg.locator('#ks-zurueck').click()   # zurück zur Liste schickt nichts los
        pg.wait_for_timeout(500)
        self.assertEqual(self.aktionen(), [])
        self.assertEqual(pg.evaluate(frei), {'zeile': True, 'frei': True, 'breit': True})
        expect(pg.get_by_role('button', name='Rückgängig')).to_be_visible()
        # am PC wird die Kassenansicht oben kürzer, statt dass die Zeile über ihr liegt
        pg.set_viewport_size({'width': 1440, 'height': 1000})
        pg.evaluate("scrollTo(0, 0)")
        for teil in ('#work', '.start-left'):
            for _ in range(30):         # nach dem Vergrößern ordnet sich die Seite erst mit dem nächsten Bild neu an (Höhe des Patientenkopfs)
                unten = pg.evaluate("t => document.querySelector(t).getBoundingClientRect().bottom", teil)
                oben = pg.evaluate("document.querySelector('.ks-rueck-liste').getBoundingClientRect().top + 1")
                if unten <= oben:
                    break
                pg.wait_for_timeout(100)
            self.assertLessEqual(unten, oben, teil)
        self.zurueck(pg)
        self.assertEqual(self.aktionen(), [])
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
                    expect(pg.locator('#ks-meldung')).to_have_count(0)
                    pg.evaluate("sessionStorage.setItem('ks-rueck-offen', JSON.stringify("
                                "JSON.parse(sessionStorage.getItem('ks-rueck-offen')).map(o => ({...o, zeit: o.zeit - 60000}))))")
                if wie:
                    pg.locator('#ks-meldung.error', has_text='Versand nicht bestätigt: Rechnung').wait_for(timeout=4000)
                    self.assertIn('per Post', pg.locator('#ks-meldung').inner_text())
                    pg.reload()
                    pg.wait_for_timeout(1000)
                expect(pg.locator('#ks-meldung')).to_have_count(0)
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
        pg.locator('.ks-rueck.fertig', has_text='Testversand übergeben.').wait_for(timeout=2500)
        expect(pg.get_by_role('button', name='Rückgängig')).to_have_count(0)
        self.assertEqual(self.aktionen(), ['invoice_letter'])


if __name__ == '__main__':
    unittest.main()
