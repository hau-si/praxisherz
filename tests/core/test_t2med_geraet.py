"""Anmeldung bei T2med ohne Aufruf aus der Akte (OAuth Device Flow, core/lib/praxisherz/t2med_geraet.py und verbindungen.py).

Nachgebauter Anmeldeserver von T2med (HTTPS auf localhost, eigenes Testzertifikat, fest hinterlegt) nach dem Integrationsleitfaden,
Abschnitt 1a: Client-Authentifizierung nur im Kopf (Basic), nie im Körper. Nur erfundene Zugangsdaten.
"""
import base64
import http.server
import json
import sys
import threading
import time
import unittest
import urllib.parse
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).resolve().parent))
import test_ablage as ta  # noqa: E402  (als Modul, damit die Tests von dort hier nicht noch einmal laufen)

make_cert = ta.make_cert

CLIENT_ID, SECRET = 'praxisherz-test', 'Geheim:mit/Zeichen'


# Hier ist die T2med-API freigeschaltet; die Sperre prüft test_t2med_api.py
FREI = mock.patch('praxisherz.t2med_api.frei', return_value=True)


def setUpModule():
    FREI.start()


def tearDownModule():
    FREI.stop()


class Anmeldeserver(http.server.BaseHTTPRequestHandler):
    """Antworten je Aufruf aus Anmeldeserver.plan (Liste von (Status, JSON)); jede Anfrage wird in .anfragen gemerkt."""
    plan: list = []
    anfragen: list = []

    def do_POST(self):
        koerper = self.rfile.read(int(self.headers.get('Content-Length', 0))).decode()
        felder = dict(urllib.parse.parse_qsl(koerper))
        Anmeldeserver.anfragen.append({'pfad': self.path, 'basic': self.headers.get('Authorization', ''), 'felder': felder})
        status, daten = Anmeldeserver.plan.pop(0) if Anmeldeserver.plan else (500, {})
        roh = json.dumps(daten).encode()
        self.send_response(status)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(roh)))
        self.end_headers()
        self.wfile.write(roh)

    def log_message(self, *a):
        pass


class Geraet(ta.Umgebung):
    T2MED = ta.Verbindungen.T2MED
    registry = ta.Verbindungen.registry
    request = ta.Verbindungen.request

    def setUp(self):
        super().setUp()
        import ssl
        key, crt = make_cert(self.t)
        srv = http.server.HTTPServer(('127.0.0.1', 0), Anmeldeserver)
        ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        ctx.minimum_version = ssl.TLSVersion.TLSv1_2
        ctx.load_cert_chain(crt, key)
        srv.socket = ctx.wrap_socket(srv.socket, server_side=True)
        threading.Thread(target=srv.serve_forever, daemon=True).start()
        self.addCleanup(srv.shutdown)
        self.auth = f'https://localhost:{srv.server_address[1]}'
        self.pem = crt.read_text()
        Anmeldeserver.plan, Anmeldeserver.anfragen = [], []
        self.registry(extra_connections=[{'id': 't2med', 'purpose': 'Test', 'required': True}, {'id': 't2med_geraet', 'purpose': 'Test', 'required': False}])
        self.request({'action': 't2med', 'daten': {**self.T2MED, 'ca_pem': self.pem, 'pin': True}})

    def config(self):
        return self.vb.load()

    def faellig(self):
        """Der von T2med vorgegebene Abstand bis zur nächsten Abfrage ist um."""
        c = self.config()
        c['t2med_geraet']['vorgang']['naechste'] = 0
        self.vb.save(c)

    def einrichten(self):
        # „Ohne Aufruf“ gibt es je Modul erst mit der Freigabe durch T2med (Einrichtung → T2med → Zugang je Modul).
        self.request({'action': 't2med-zugang', 'daten': {'zeit': {'weg': 'fhir', 'aufruf': True, 'ohne': True, 'freigabe': '2027-01-15'}}})
        return self.request({'action': 't2med-geraet', 'daten': {'client_id': CLIENT_ID, 'client_secret': SECRET, 'auth_url': self.auth, 'lanr': '123456789'}})

    def test_ablauf_anmelden_erneuern_trennen(self):
        s = self.einrichten()
        self.assertEqual(s['t2med_geraet'], {'client_id': CLIENT_ID, 'secret_gesetzt': True, 'auth_url': self.auth, 'lanr': '123456789', 'bsnr': '', 'verbunden': False, 'seit': 0,
                                             'zugang_bis': 0, 'vorgang': None, 'fehler': '', 'zertifikat': ''})
        self.assertNotIn(SECRET, (self.t / 'state-verb' / 'status.json').read_text(), 'Secret nie im Status für das Webinterface')
        modul = json.loads((self.t / 'etc' / 'module' / 'zeit.json').read_text())
        self.assertEqual(modul['t2med_geraet'], {'datei': str(self.t / 'etc' / 'zugang' / 'zeit.json'), 'client_id': CLIENT_ID, 'lanr': '123456789', 'bsnr': ''})
        self.assertNotIn('client_secret', json.dumps(modul), 'Secret geht nie an ein Modul')
        self.assertNotIn('t2med_geraet', json.loads((self.t / 'etc' / 'module' / 'beispiel.json').read_text()), 'nur Module, die es anmelden')

        # Schritt 1: Code anfordern
        Anmeldeserver.plan = [(200, {'device_code': 'geraete-code-0001', 'user_code': 'ABCD-EFGH', 'verification_uri_complete': 'https://t2med.example.org:16596/geraet?code=ABCD-EFGH',
                                     'expires_in': 600, 'interval': 5})]
        s = self.request({'action': 't2med-geraet-starten'})
        self.assertTrue(s['letzte']['ok'], s['letzte'])
        self.assertIn('ABCD-EFGH', s['letzte']['meldung'])
        a = Anmeldeserver.anfragen[-1]
        self.assertEqual(a['pfad'], '/oauth2/device_authorization')
        self.assertEqual(a['basic'], 'Basic ' + base64.b64encode(f'{CLIENT_ID}:{urllib.parse.quote(SECRET, safe="")}'.encode()).decode())
        self.assertEqual(a['felder'], {'client_id': CLIENT_ID, 'scope': 't2med/aps/fhir'}, 'Secret nie im Körper')
        self.assertEqual(s['t2med_geraet']['vorgang']['user_code'], 'ABCD-EFGH')
        self.assertNotIn('geraete-code-0001', json.dumps(s), 'device_code bleibt root-eigen')

        # Schritt 2: noch nicht bestätigt, dann zu schnell gefragt, dann bestätigt
        Anmeldeserver.plan = [(400, {'error': 'authorization_pending'})]
        self.faellig()
        s = self.request({'action': 't2med-geraet-pruefen'})
        self.assertIn('Noch nicht bestätigt', s['letzte']['meldung'])
        self.assertEqual(Anmeldeserver.anfragen[-1]['felder'],
                         {'grant_type': 'urn:ietf:params:oauth:grant-type:device_code', 'device_code': 'geraete-code-0001', 'client_id': CLIENT_ID})
        self.vb.geraet_lauf()                                            # Intervall noch nicht um: keine Anfrage
        self.assertEqual(len(Anmeldeserver.anfragen), 2)
        Anmeldeserver.plan = [(400, {'error': 'slow_down'})]
        self.faellig()
        self.request({'action': 't2med-geraet-pruefen'})
        self.assertEqual(self.config()['t2med_geraet']['vorgang']['intervall'], 10, 'slow_down: mindestens 5 Sekunden länger')
        Anmeldeserver.plan = [(200, {'access_token': 'zugang-token-0001', 'token_type': 'Bearer', 'expires_in': 300, 'refresh_token': 'erneuer-token-0001'})]
        self.faellig()
        s = self.request({'action': 't2med-geraet-pruefen'})
        self.assertEqual(s['letzte'], {**s['letzte'], 'ok': True, 'meldung': 'Bei T2med angemeldet.'})
        g = s['t2med_geraet']
        self.assertTrue(g['verbunden'] and g['seit'] > 0 and g['vorgang'] is None)
        zugang = json.loads((self.t / 'etc' / 'zugang' / 'zeit.json').read_text())
        self.assertEqual((zugang['token'], zugang['base_url']), ('zugang-token-0001', self.T2MED['base_url']))
        self.assertAlmostEqual(zugang['bis'], time.time() + 300, delta=10)
        self.assertEqual(oct((self.t / 'etc' / 'zugang' / 'zeit.json').stat().st_mode & 0o777), '0o640')
        dateien = sorted(p.name for p in (self.t / 'etc' / 'zugang').iterdir())
        self.assertIn('zeit.json', dateien)
        self.assertNotIn('beispiel.json', dateien, 'nur Module, die es anmelden')
        # Kasse und Telefon melden die Verbindung an, haben aber keine Freigabe durch T2med: kein Zugangstoken.
        self.assertNotIn('kasse.json', dateien, 'Kasse ohne Freigabe')
        self.assertNotIn('telefon.json', dateien, 'Telefon ohne Freigabe')
        self.assertNotIn('erneuer-token-0001', json.dumps(s) + (self.t / 'etc' / 'zugang' / 'zeit.json').read_text(), 'Refresh-Token bleibt root-eigen')

        # Erneuern erst kurz vor Ablauf; T2med darf den Refresh-Token tauschen
        self.vb.geraet_lauf()
        self.assertEqual(len(Anmeldeserver.anfragen), 4, 'noch nicht fällig')
        c = self.config()
        c['t2med_geraet']['zugang_bis'] = int(time.time()) + 60
        self.vb.save(c)
        Anmeldeserver.plan = [(200, {'access_token': 'zugang-token-0002', 'expires_in': 300, 'refresh_token': 'erneuer-token-0002'})]
        self.vb.geraet_lauf()
        self.assertEqual(Anmeldeserver.anfragen[-1]['felder'], {'grant_type': 'refresh_token', 'refresh_token': 'erneuer-token-0001', 'client_id': CLIENT_ID})
        self.assertEqual(self.config()['t2med_geraet']['refresh_token'], 'erneuer-token-0002')
        self.assertEqual(json.loads((self.t / 'etc' / 'zugang' / 'zeit.json').read_text())['token'], 'zugang-token-0002')

        # Neu verteilen (z. B. nach Modulinstallation) behält das gültige Token
        self.request({'action': 'verteilen'})
        self.assertEqual(json.loads((self.t / 'etc' / 'zugang' / 'zeit.json').read_text())['token'], 'zugang-token-0002')

        # Widerrufen: invalid_grant beendet die Anmeldung und nimmt den Modulen das Token
        c = self.config()
        c['t2med_geraet']['zugang_bis'] = int(time.time()) + 60
        self.vb.save(c)
        Anmeldeserver.plan = [(400, {'error': 'invalid_grant'})]
        self.vb.geraet_lauf()
        g = self.config()['t2med_geraet']
        self.assertEqual(g['refresh_token'], '')
        self.assertIn('neu anmelden', g['fehler'])
        self.assertFalse((self.t / 'etc' / 'zugang' / 'zeit.json').exists())

        # Trennen und Entfernen
        s = self.request({'action': 't2med-geraet-trennen'})
        self.assertFalse(s['t2med_geraet']['verbunden'])
        s = self.request({'action': 't2med-geraet', 'loeschen': True})
        self.assertIsNone(s['t2med_geraet'])
        self.assertNotIn('t2med_geraet', json.loads((self.t / 'etc' / 'module' / 'zeit.json').read_text()))

    def test_fehlerfaelle(self):
        with self.subTest('ohne Einrichtung'):
            s = self.request({'action': 't2med-geraet-starten'})
            self.assertFalse(s['letzte']['ok'])
        self.einrichten()
        with self.subTest('falsches Secret'):
            Anmeldeserver.plan = [(401, {'error': 'invalid_client'})]
            s = self.request({'action': 't2med-geraet-starten'})
            self.assertFalse(s['letzte']['ok'])
            self.assertIn('Client-Secret', s['letzte']['meldung'])
        with self.subTest('abgelehnt'):
            Anmeldeserver.plan = [(200, {'device_code': 'geraete-code-0002', 'user_code': 'WXYZ-1234', 'verification_uri': 'https://t2med.example.org:16596/geraet'}),
                                  (400, {'error': 'access_denied'})]
            self.request({'action': 't2med-geraet-starten'})
            self.faellig()
            s = self.request({'action': 't2med-geraet-pruefen'})
            self.assertFalse(s['letzte']['ok'])
            self.assertIn('abgelehnt', s['letzte']['meldung'])
            self.assertIsNone(s['t2med_geraet']['vorgang'])
        with self.subTest('Code abgelaufen'):
            Anmeldeserver.plan = [(200, {'device_code': 'geraete-code-0003', 'user_code': 'QRST-5678', 'verification_uri': 'https://t2med.example.org:16596/geraet',
                                         'expires_in': 60})]
            self.request({'action': 't2med-geraet-starten'})
            c = self.config()
            c['t2med_geraet']['vorgang']['bis'] = int(time.time()) - 1
            self.vb.save(c)
            vorher = len(Anmeldeserver.anfragen)
            self.vb.geraet_lauf()
            self.assertEqual(len(Anmeldeserver.anfragen), vorher, 'abgelaufen: keine Anfrage mehr')
            self.assertIn('abgelaufen', self.config()['t2med_geraet']['fehler'])
        with self.subTest('ungültiger Gerätecode'):
            Anmeldeserver.plan = [(200, {'device_code': 'x', 'user_code': '<script>', 'verification_uri': 'javascript:alert(1)'})]
            s = self.request({'action': 't2med-geraet-starten'})
            self.assertFalse(s['letzte']['ok'])
        with self.subTest('eigenes Zertifikat des Anmeldeservers'):
            # FHIR-Server und Anmeldeserver haben verschiedene Zertifikate (so beim Nutzer): erst abrufen und übernehmen
            fremd_dir = self.t / 'fremd'
            fremd_dir.mkdir()
            _, fremd = make_cert(fremd_dir)
            self.request({'action': 't2med', 'daten': {**self.T2MED, 'ca_pem': fremd.read_text(), 'pin': True}})
            s = self.request({'action': 't2med-geraet-starten'})
            self.assertFalse(s['letzte']['ok'])
            self.assertIn('eigenes Zertifikat', s['letzte']['meldung'])
            s = self.request({'action': 't2med-geraet-zertifikat-holen'})
            self.assertTrue(s['letzte']['ok'], s['letzte'])
            fp = s['zertifikate']['t2med_geraet']['fingerprint']
            self.assertEqual(fp, self.vb.t2med_geraet.fingerabdruck(self.pem))
            s = self.request({'action': 't2med-geraet-zertifikat-uebernehmen', 'fingerprint': '0' * 64})
            self.assertFalse(s['letzte']['ok'], 'falscher Fingerabdruck')
            s = self.request({'action': 't2med-geraet-zertifikat-uebernehmen', 'fingerprint': fp})
            self.assertTrue(s['letzte']['ok'], s['letzte'])
            self.assertEqual(s['t2med_geraet']['zertifikat'], fp)
            self.assertNotIn('t2med_geraet', s['zertifikate'])
            Anmeldeserver.plan = [(200, {'device_code': 'geraete-code-0004', 'user_code': 'KLMN-9012', 'verification_uri': 'https://t2med.example.org:16596/geraet'})]
            s = self.request({'action': 't2med-geraet-starten'})
            self.assertTrue(s['letzte']['ok'], s['letzte'])
            # neues Secret behält das Zertifikat, neue Adresse verwirft es
            self.request({'action': 't2med-geraet', 'daten': {'client_id': CLIENT_ID, 'client_secret': 'Neu-1', 'auth_url': self.auth}})
            self.assertEqual(self.config()['t2med_geraet'].get('ca_pem', '').strip(), self.pem.strip())
            self.request({'action': 't2med-geraet', 'daten': {'client_id': CLIENT_ID, 'client_secret': '', 'auth_url': 'https://auth.example.org:16596'}})
            self.assertNotIn('ca_pem', self.config()['t2med_geraet'])
        with self.subTest('Eingaben'):
            for daten in ({'client_id': 'mit leerzeichen', 'client_secret': 'x'}, {'client_id': CLIENT_ID, 'client_secret': 'a\nb'},
                          {'client_id': CLIENT_ID, 'auth_url': 'http://t2med.example.org:16596'}, {'client_id': CLIENT_ID, 'lanr': '1234'},
                          {'client_id': CLIENT_ID, 'bsnr': '12345678a'}):
                s = self.request({'action': 't2med-geraet', 'daten': daten})
                self.assertFalse(s['letzte']['ok'], daten)

    def test_adressen_und_ohne_einrichtung(self):
        tg = self.vb.t2med_geraet
        self.assertEqual(tg.adressen('https://t2med-server:16567/aps/fhir/api/r4'),
                         ('https://t2med-server:16596/oauth2/device_authorization', 'https://t2med-server:16596/oauth2/token'))
        self.assertEqual(tg.adressen('https://192.0.2.10:16567/aps/fhir/api/r4', 'https://auth.example.org:8443/')[1], 'https://auth.example.org:8443/oauth2/token')
        self.vb.geraet_lauf()                                            # nichts eingerichtet: kein Netzverkehr, kein Fehler
        self.assertEqual(Anmeldeserver.anfragen, [])
        self.assertFalse((self.t / 'etc' / 'zugang').exists() and any((self.t / 'etc' / 'zugang').iterdir()))


if __name__ == '__main__':
    unittest.main()
