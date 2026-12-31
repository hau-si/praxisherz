"""SMS über ein eigenes Gerät (core/lib/praxisherz/sms_geraet.py, sms_handy.py, sms_stick.py, sms_hilink.py): nachgestelltes Handy (http) und
nachgestellte Sticks (Quectel über ModemManager, Huawei über seine Schnittstelle).
Nur erfundene Nummern. Weder ein echtes Handy noch ein echter Stick."""
import base64
import hashlib
import hmac
import json
import os
import socket
import sys
import tempfile
import threading
import time
import unittest
from datetime import datetime, timezone
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from unittest import mock
from urllib.parse import parse_qs, urlparse

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'core' / 'lib'))
from praxisherz import nachrichten as n  # noqa: E402
from praxisherz import nachrichten_da as da  # noqa: E402
from praxisherz import sms_geraet as g  # noqa: E402
from praxisherz import sms_handy as h  # noqa: E402
from praxisherz import sms_hilink as hl  # noqa: E402
from praxisherz import sms_stick as st  # noqa: E402
from praxisherz import verbindungen as v  # noqa: E402

NR, NR2 = '+491701234567', '+4915112345678'


class Handy:
    """Verhält sich wie die App (Quelle: deren Quelltext): Kennung nur einmal (409), Stand je SMS, Eingang neueste zuerst."""

    def __init__(self):
        self.sms, self.eingang, self.wie, self.weg, self.akku, self.stumm = {}, [], 'Sent', [], 80, False
        aussen = self

        class Anfrage(BaseHTTPRequestHandler):
            def log_message(self, *a):
                pass

            def ab(self, status, d):
                b = json.dumps(d).encode()
                self.send_response(status)
                self.send_header('Content-Length', str(len(b)))
                self.end_headers()
                self.wfile.write(b)

            def tun(self):
                u = urlparse(self.path)
                daten = self.rfile.read(int(self.headers.get('Content-Length') or 0))
                if u.path != '/health' and self.headers.get('Authorization') != 'Basic ' + base64.b64encode(b'sms:geheim123').decode():
                    return self.ab(401, {})
                if self.command == 'POST' and u.path == '/message':
                    d = json.loads(daten)
                    if d['id'] in aussen.sms:
                        return self.ab(409, {'message': 'gibt es schon'})
                    aussen.sms[d['id']] = d | {'state': aussen.wie}
                    if aussen.wie in ('Sent', 'Processed'):
                        aussen.weg.append((d['phoneNumbers'][0], d['textMessage']['text']))
                    if aussen.stumm:                        # angenommen, aber die Antwort kommt nie an
                        self.close_connection = True
                        return None
                    return self.ab(202, self.stand(d['id']))
                if u.path.startswith('/message/'):
                    k = u.path[9:]
                    if k not in aussen.sms:
                        return self.ab(404, None)
                    if self.command == 'DELETE':
                        aussen.sms[k]['state'] = 'Cancelled'
                    return self.ab(200, self.stand(k))
                if u.path == '/inbox':
                    q = {a: b[0] for a, b in parse_qs(u.query).items()}
                    ab = datetime.fromisoformat(q['from'].replace('Z', '+00:00'))
                    alle = sorted((x for x in aussen.eingang if datetime.fromisoformat(x['createdAt']) >= ab), key=lambda x: x['createdAt'], reverse=True)
                    return self.ab(200, alle[int(q['offset']):int(q['offset']) + int(q['limit'])])
                if u.path == '/health':
                    return self.ab(200, {'status': 'pass', 'checks': {'battery:level': {'observedValue': aussen.akku}, 'battery:charging': {'observedValue': 0}}})
                return self.ab(200, {'status': 'ok', 'model': 'Beispiel'})

            def stand(self, k):
                s = aussen.sms[k]['state']
                fehler = 'Send result: RESULT_ERROR_NO_SERVICE +491701234567' if s == 'Failed' else None
                return {'id': k, 'state': s, 'recipients': [{'phoneNumber': '***', 'state': s, 'error': fehler}]}
            do_GET = do_POST = do_DELETE = tun
        self.server = ThreadingHTTPServer(('127.0.0.1', 0), Anfrage)
        self.port = self.server.server_address[1]
        threading.Thread(target=self.server.serve_forever, daemon=True).start()

    def rein(self, von, text, zeit):
        self.eingang.append({'id': f'text:{len(self.eingang)}', 'type': 'SMS', 'sender': von, 'recipient': None, 'simNumber': 1, 'contentPreview': text,
                             'createdAt': datetime.fromtimestamp(zeit, timezone.utc).strftime('%Y-%m-%dT%H:%M:%S.000+00:00')})


class Grund(unittest.TestCase):
    def setUp(self):
        self.t = Path(tempfile.mkdtemp())
        (self.t / 'state').mkdir()
        (self.t / 'spool' / 'telefon' / 'eingang').mkdir(parents=True)
        (self.t / 'dienst').mkdir()
        for m, a in ((g, {'DIENST': self.t / 'dienst', 'STATE': self.t / 'state', 'SPOOL': self.t / 'spool'}), (h, {'PAUSE': 0.01, 'WARTEN': 0.05}),
                     (n, {'STATE': self.t / 'state', 'SPOOL': self.t / 'spool', 'CONFIG': self.t / 'nachrichten.json'})):
            for k, w in a.items():
                p = mock.patch.object(m, k, w)
                p.start()
                self.addCleanup(p.stop)
        self.jetzt = time.time()

    def einst(self, **neu):
        return g.einstellen(None, {'art': 'handy', 'adresse': f'127.0.0.1:{self.handy.port}', 'nutzer': 'sms', 'passwort': 'geheim123', 'an': True,
                                    'empfang': 'aus'} | neu, int(self.jetzt) - 60)


class MitHandy(Grund):
    def setUp(self):
        super().setUp()
        self.handy = Handy()
        self.addCleanup(self.handy.server.server_close)
        self.addCleanup(self.handy.server.shutdown)

    def test_einstellungen(self):
        c = self.einst()
        self.assertEqual((c['adresse'], c['port'], c['je_stunde'], c['je_tag'], c['sim']), ('127.0.0.1', self.handy.port, 20, 100, 0))
        gleich = {'art': 'handy', 'adresse': f'http://127.0.0.1:{self.handy.port}/', 'nutzer': 'sms', 'passwort': ''}
        self.assertEqual(g.einstellen(c, gleich)['passwort'], 'geheim123')
        for falsch in ({'adresse': '192.0.2.99:8080'}, {'nutzer': 'anders'}):       # ein gespeichertes Passwort geht nie an eine andere Adresse
            with self.assertRaises(g.Fehler):
                g.einstellen(c, gleich | falsch)
        for falsch in ({'adresse': 'https://192.0.2.20'}, {'adresse': '8.8.8.8:8080'}, {'adresse': ''}, {'adresse': '192.0.2.20:99999'}, {'nutzer': ''}, {'empfang': 'x'},
                       {'empfang': 'antwort', 'antwort': ''}, {'antwort': 'x' * 321}, {'je_stunde': '0'}, {'art': 'taube'}):
            with self.assertRaises(g.Fehler, msg=str(falsch)):
                self.einst(**falsch)
        self.assertNotIn('geheim123', json.dumps(g.ansicht(c)))
        self.assertIn('Akku 80 %', g.pruefen(c))
        with self.assertRaisesRegex(g.Fehler, 'Passwort'):
            g.pruefen(c | {'passwort': 'falsch'})

    def test_verschicken_nie_doppelt(self):
        c, m = self.einst(), g.Merkzettel(g.STATE)
        g.senden(c, NR, 'Beispiel ä', 'telefon/a1', m=m)
        self.assertEqual(self.handy.weg, [(NR, 'Beispiel ä')])
        # Die Antwort des Handys geht verloren: Der nächste Lauf fragt nach, statt noch einmal zu senden, und der Ersatz springt nicht ein.
        self.handy.stumm = True
        with self.assertRaises(g.Fehler) as e:
            g.senden(c, NR, 'Zwei', 'telefon/a2', m=m)
        self.assertFalse(e.exception.sicher)
        self.handy.stumm = False
        g.senden(c, NR, 'Zwei', 'telefon/a2', m=g.Merkzettel(g.STATE))
        self.assertEqual(self.handy.weg.count((NR, 'Zwei')), 1)
        self.assertNotIn(NR[3:], (g.STATE / 'geraet-intern.json').read_text())     # die ganze Nummer: drei Ziffern kommen auch im zufälligen Salz vor
        self.assertEqual((g.STATE / 'geraet-intern.json').stat().st_mode & 0o777, 0o600)

    def test_unterwegs_und_fehlschlag(self):
        c, m = self.einst(), g.Merkzettel(g.STATE)
        self.handy.wie = 'Pending'
        with self.assertRaises(g.Unterwegs):
            g.senden(c, NR, 'x', 'k1', m=m, jetzt=self.jetzt)
        with self.assertRaises(g.Unterwegs):
            g.senden(c, NR, 'x', 'k1', m=m, jetzt=self.jetzt + 20)
        with self.assertRaises(g.Fehler) as e:                                       # hängt fest: am Handy zurückgenommen, jetzt darf der Ersatz ran
            g.senden(c, NR, 'x', 'k1', m=m, jetzt=self.jetzt + 700)
        self.assertTrue(e.exception.sicher)
        self.handy.wie = 'Failed'
        with self.assertRaisesRegex(g.Fehler, 'kein Mobilfunknetz') as e:
            g.senden(c, NR, 'y', 'k2', m=m, jetzt=self.jetzt)
        self.assertNotIn('+49', str(e.exception))
        zahl = len(self.handy.sms)
        with self.assertRaises(g.Fehler):                                            # gleich danach kein neuer Versuch
            g.senden(c, NR, 'y', 'k2', m=m, jetzt=self.jetzt + 20)
        self.assertEqual(len(self.handy.sms), zahl)
        self.handy.wie = 'Sent'
        g.senden(c, NR, 'y', 'k2', m=m, jetzt=self.jetzt + 130)
        self.assertEqual(self.handy.weg, [(NR, 'y')])

    def test_bremse(self):
        c, m = self.einst(je_stunde='2', je_tag='3'), g.Merkzettel(g.STATE)
        for i in range(2):
            g.senden(c, NR, f't{i}', f'b{i}', m=m, jetzt=self.jetzt)
        with self.assertRaises(g.Fehler) as e:
            g.senden(c, NR, 't2', 'b2', m=m, jetzt=self.jetzt + 10)
        self.assertTrue(e.exception.bremse and e.exception.sicher)
        g.senden(c, NR, 't2', 'b2', m=m, jetzt=self.jetzt + 3700)
        with self.assertRaises(g.Fehler):
            g.senden(c, NR, 't3', 'b3', m=m, jetzt=self.jetzt + 8000)
        g.senden(c, NR, 'Code', eilig=True)                                          # Anmeldecodes bremst nichts
        self.assertEqual(len(self.handy.weg), 4)

    def auftrag(self, name, text='Beispiel', alter=0):
        o = self.t / 'spool' / 'telefon'
        p = o / f'{name}.json'
        p.write_text(json.dumps({'art': 'sms', 'an': NR, 'text': text}))
        os.utime(p, (self.jetzt - alter, self.jetzt - alter))
        return p

    def lauf(self, c, ersatz=None):
        config = {'sms_geraet': c, 'sms': ersatz}
        n.CONFIG.write_text(json.dumps({'sms': v.sms_zugang(config), 'sms_geraet': c, 'mail': None, 'module': ['telefon']}))
        return n.abarbeiten(self.jetzt)

    def test_ausgang_mit_ersatz(self):
        seven = {'anbieter': 'seven', 'api_key': 'k', 'absender': ''}
        self.auftrag('auftrag-01')
        with mock.patch.object(v, '_sms_call', return_value={'success': '100'}) as call:
            self.assertEqual(self.lauf(self.einst(ersatz=True), seven)['gesendet'], 1)
            call.assert_not_called()
            self.assertEqual(json.loads((self.t / 'spool/telefon/auftrag-01.ergebnis').read_text())['stand'], 'gesendet')
            c = self.einst(ersatz=True) | {'port': 1}                                # Handy aus
            self.auftrag('auftrag-02', alter=10)
            self.assertEqual(self.lauf(c, seven)['wartet'], 1)                       # kurz warten, es könnte gleich wieder da sein
            call.assert_not_called()
            self.auftrag('auftrag-02', alter=200)
            self.assertEqual(self.lauf(c, seven)['gesendet'], 1)
            call.assert_called_once()
            self.auftrag('auftrag-03', alter=200)
            self.assertEqual(self.lauf(c | {'ersatz': False}, seven)['wartet'], 1)   # ohne Haken nie über den bezahlten Weg
            call.assert_called_once()
            self.auftrag('auftrag-03', alter=2000)
            self.assertEqual(self.lauf(c | {'ersatz': False}, seven)['fehler'], 1)
        self.assertEqual(self.lauf(self.einst(an=False), None)['fehler'], 0)
        self.assertIsNone(v.sms_zugang({'sms_geraet': self.einst(an=False), 'sms': None}))

    def test_ausgang_bremse_ist_keine_stoerung(self):
        c = self.einst(je_stunde='1')
        self.auftrag('auftrag-11')
        self.auftrag('auftrag-12')
        r = self.lauf(c)
        self.assertEqual((r['gesendet'], r['wartet'], r['fehler']), (1, 1, 0))
        self.assertTrue(json.loads((n.STATE / 'stand.json').read_text())['sms']['ok'])
        self.auftrag('auftrag-12', alter=5 * 3600)
        self.assertEqual(self.lauf(c)['fehler'], 1)

    def schluessel(self):
        from cryptography.hazmat.primitives import serialization
        from cryptography.hazmat.primitives.asymmetric import rsa
        k = rsa.generate_private_key(public_exponent=65537, key_size=2048)
        (self.t / 'spool/telefon/eingang/telefon-schluessel.pem').write_bytes(
            k.public_key().public_bytes(serialization.Encoding.PEM, serialization.PublicFormat.SubjectPublicKeyInfo))
        return k

    def oeffnen(self, k, datei):
        from cryptography.hazmat.primitives import hashes
        from cryptography.hazmat.primitives.asymmetric import padding
        from cryptography.hazmat.primitives.ciphers.aead import AESGCM
        d = {a: base64.b64decode(b) if a in ('ek', 'iv', 'ct', 'tag') else b for a, b in json.loads(datei.read_text()).items()}
        key = k.decrypt(d['ek'], padding.OAEP(mgf=padding.MGF1(hashes.SHA1()), algorithm=hashes.SHA1(), label=None))
        return json.loads(AESGCM(key).decrypt(d['iv'], d['ct'] + d['tag'], b'praxisherz-vorgang-v2'))

    def test_empfang_als_anliegen(self):
        c, j, k = self.einst(empfang='anliegen'), self.jetzt, self.schluessel()
        self.auftrag('auftrag-21', 'Ihr Rezept ist fertig')
        self.lauf(c)
        self.handy.rein(NR, 'Uralt', j - 600)                                        # vor dem Einschalten angekommen
        self.handy.rein('0170 1234567', 'Danke, bitte auch', j)
        self.handy.rein('Netzanbieter', 'Ihr Datenvolumen …', j)
        g.lauf(c, j + 5)
        self.handy.rein(NR, 'eine Überweisung', j + 15)
        for dt in (25, 45):                                                          # mehrere SMS hintereinander: erst sammeln
            g.lauf(c, j + dt)
        ein = self.t / 'spool/telefon/eingang'
        self.assertEqual(list(ein.glob('*.json.enc')), [])
        for dt in (70, 90):
            g.lauf(c, j + dt)
        dateien = list(ein.glob('*.json.enc'))
        self.assertEqual(len(dateien), 1)
        self.assertRegex(dateien[0].name, r'^\d{8}_\d{6}_sms-[0-9a-f]{12}\.json\.enc$')
        self.assertEqual(dateien[0].stat().st_mode & 0o777, 0o644)
        self.assertNotIn('Überweisung', dateien[0].read_text())
        d = self.oeffnen(k, dateien[0])
        self.assertEqual((d['typ'], d['payload']['quelle'], d['payload']['telefon'], d['payload']['anliegen'], d['payload']['bezug']),
                         ('sms', 'sms', NR, 'Danke, bitte auch\neine Überweisung', 'auftrag-21'))
        self.assertEqual(len(self.handy.sms), 1)                                     # keine automatische Antwort
        self.assertTrue(json.loads((g.STATE / 'geraet.json').read_text())['ok'])

    def test_empfang_ohne_telefon_bleibt_liegen(self):
        c, j = self.einst(empfang='anliegen'), self.jetzt
        self.handy.rein(NR, 'Hallo', j)
        g.lauf(c, j + 1)
        g.lauf(c, j + 50)
        s = json.loads((g.STATE / 'geraet.json').read_text())
        self.assertEqual((s['ok'], 'Modul Telefon' in s['meldung']), (False, True))
        self.schluessel()
        g.lauf(c, j + 70)
        self.assertEqual(len(list((self.t / 'spool/telefon/eingang').glob('*.json.enc'))), 1)

    def test_standardantwort(self):
        c, j = self.einst(empfang='antwort', antwort='Wird nicht gelesen: https://praxis.example.org'), self.jetzt
        self.handy.rein(NR, 'Hallo', j)
        self.handy.rein('+43664123456', 'Ausland', j)
        self.handy.rein('22022', 'Kurzwahl', j)
        for dt in (1, 50, 70):
            g.lauf(c, j + dt)
        self.assertEqual(self.handy.weg, [(NR, c['antwort'])])
        self.handy.rein(NR, 'Noch einmal', j + 100)                                  # höchstens eine am Tag
        for dt in (101, 150):
            g.lauf(c, j + dt)
        self.assertEqual(len(self.handy.weg), 1)
        self.assertNotIn('Hallo', ''.join(p.read_text() for p in g.STATE.iterdir()))
        self.assertEqual(list((self.t / 'spool/telefon/eingang').iterdir()), [])

    def test_empfang_aus(self):
        self.handy.rein(NR, 'Hallo', self.jetzt)
        for dt in (1, 60):
            g.lauf(self.einst(), self.jetzt + dt)
        self.assertEqual(self.handy.weg, [])

    def test_vorabpruefung(self):
        with mock.patch.object(da, 'CONFIG', str(self.t / 'c.json')):
            self.assertIsNone(da.geraet())
            for c, da_ist in ((self.einst(), True), (self.einst(an=False), False), (self.einst(an=False, empfang='anliegen'), True)):
                (self.t / 'c.json').write_text(json.dumps({'sms_geraet': c}))
                self.assertEqual(da.geraet() is not None, da_ist)

    def test_ausfall_wird_gemerkt(self):
        c = self.einst() | {'port': 1}
        g.lauf(c, self.jetzt)
        g.lauf(c, self.jetzt + 900)
        s = json.loads((g.STATE / 'geraet.json').read_text())
        self.assertEqual((s['ok'], s['seit']), (False, int(self.jetzt)))


class FakeBus:
    """ModemManager, soweit benutzt (Namen und Zahlen aus dessen Beschreibung org.freedesktop.ModemManager1)."""

    class dbus:   # noqa: N801
        ObjectPath = str

    def __init__(self, stand=8, sperre=1):
        self.p = {st.MODEM: {'State': stand, 'StateFailedReason': 2, 'UnlockRequired': sperre, 'SignalQuality': (61, True), 'Manufacturer': 'QUALCOMM', 'Model': 'EC25'},
                  st.NACHRICHTEN: {}, st.NETZ: {'OperatorName': 'Beispielnetz'}}
        self.sms, self.nr, self.fehler, self.weg = {}, 0, '', []

    def text(self, w):
        return w

    def rufen(self, pfad, iface, methode, *w, frist=25):
        if methode == 'GetManagedObjects':
            return {'/m/0': self.p}
        if methode == 'Enable':
            self.p[st.MODEM]['State'] = 8
        elif methode == 'List':
            return list(self.sms)
        elif methode == 'GetAll':
            return self.sms[pfad]
        elif methode == 'Create':
            self.nr += 1
            self.sms[f'/s/{self.nr}'] = {'State': 0, 'PduType': 2, 'Number': w[0]['number'], 'Text': w[0]['text']}
            return f'/s/{self.nr}'
        elif methode == 'Send':
            if self.fehler and 'NoReply' not in self.fehler:
                raise st.Dbus(self.fehler)
            self.sms[pfad]['State'] = 5
            self.weg.append((self.sms[pfad]['Number'], self.sms[pfad]['Text']))
            if self.fehler:
                raise st.Dbus(self.fehler)
        elif methode == 'Delete':
            self.sms.pop(w[0], None)
        return None


class MitStick(Grund):
    def bus(self, **a):
        b = FakeBus(**a)
        p = mock.patch.object(st, 'Bus', lambda: b)
        p.start()
        self.addCleanup(p.stop)
        return b

    def einst(self, **neu):
        return g.einstellen(None, {'art': 'stick', 'an': True, 'empfang': 'aus'} | neu, int(self.jetzt) - 60)

    def test_verschicken(self):
        b, c, m = self.bus(), self.einst(), g.Merkzettel(g.STATE)
        g.senden(c, NR, 'Eins', 'k1', m=m)
        self.assertEqual((b.weg, b.sms), ([(NR, 'Eins')], {}))
        b.fehler = 'org.freedesktop.DBus.Error.NoReply'                              # hinausgegangen, aber die Bestätigung fehlt
        with self.assertRaises(g.Unterwegs):
            g.senden(c, NR, 'Zwei', 'k2', m=m)
        b.fehler = ''
        g.senden(c, NR, 'Zwei', 'k2', m=m)
        self.assertEqual(len(b.weg), 2)
        b.fehler = 'org.freedesktop.ModemManager1.Error.MobileEquipment.NoNetwork'
        with self.assertRaisesRegex(g.Fehler, 'kein Mobilfunknetz') as e:
            g.senden(c, NR, 'Drei', 'k3', m=m)
        self.assertEqual((e.exception.sicher, b.sms), (True, {}))
        self.assertIn('Beispielnetz', g.pruefen(c))

    def test_hindernisse(self):
        for a, text in (({'sperre': 2}, 'PIN'), ({'stand': -1}, 'SIM-Karte'), ({'stand': 7}, 'nicht im Mobilfunknetz'), ({'stand': 3}, 'meldet sich gerade')):
            self.bus(**a)
            with self.assertRaisesRegex(g.Fehler, text) as e:
                g.senden(self.einst(), NR, 'x')
            self.assertTrue(e.exception.sicher)

    def test_empfang(self):
        b, c, j = self.bus(), self.einst(empfang='antwort', antwort='Nicht gelesen'), self.jetzt
        zeit = datetime.fromtimestamp(j, timezone.utc).strftime('%Y-%m-%dT%H:%M:%S+00')
        b.sms = {'/s/8': {'State': 3, 'PduType': 1, 'Number': NR2, 'Text': 'Hallo', 'Timestamp': zeit},
                 '/s/9': {'State': 3, 'PduType': 1, 'Number': 'Anbieter', 'Text': 'Tarifhinweis', 'Timestamp': zeit},
                 '/s/10': {'State': 2, 'PduType': 1, 'Number': NR2, 'Text': 'halb', 'Timestamp': zeit}}
        for dt in (1, 50):
            g.lauf(c, j + dt)
        self.assertEqual((b.weg, list(b.sms)), ([(NR2, 'Nicht gelesen')], ['/s/10']))
        self.assertEqual(json.loads((g.DIENST / 'liste.json').read_text())['liste'][0]['text'], 'Tarifhinweis')
        s = json.loads((g.STATE / 'geraet.json').read_text())
        self.assertEqual((s['ok'], s['netz'], s['signal']), (True, 'Beispielnetz', 61))

    def test_einrichten(self):
        for k, w in {'STAND': self.t / 'v/sms-stick.json', 'AUFTRAG': self.t / 'v/a.json', 'REGEL': self.t / 'regel.rules', 'WURZEL_ETC': self.t / 'etc', 'TROCKEN': True}.items():
            p = mock.patch.object(st, k, w)
            p.start()
            self.addCleanup(p.stop)
        st.auftrag(False)
        with self.assertRaises(g.Fehler):
            st.auftrag(False)
        with mock.patch.object(v, 'view'), mock.patch.object(v, 'load', return_value={}):
            st.ausfuehren()
            self.assertEqual(st.stand()['zustand'], 'bereit')
            self.assertIn("subject.user === 'ph-nachrichten'", (self.t / 'regel.rules').read_text())
            log = (self.t / 'v/sms-stick-befehle.log').read_text()
            for x in ('modemmanager python3-dbus usb-modeswitch', 'networkctl reload', 'udevadm control --reload', 'systemctl daemon-reload'):
                self.assertIn(x, log)
            netz = (self.t / 'etc/systemd/network/05-praxisherz-sms-stick-3566.network').read_text()
            for x in ('Property=ID_VENDOR_ID=3566', 'UseRoutes=no', 'UseGateway=no', 'UseDNS=no', 'IPv6AcceptRA=no', 'RequiredForOnline=no'):
                self.assertIn(x, netz)
            regel = (self.t / 'etc/udev/rules.d/40-praxisherz-sms-stick.rules').read_text()
            self.assertIn('ENV{SYSTEMD_WANTS}+="praxisherz-sms-stick-umschalten.service"', regel)
            self.assertIn('sms-stick-umschalten', (self.t / 'etc/systemd/system/praxisherz-sms-stick-umschalten.service').read_text())
            st.auftrag(True)
            st.ausfuehren()
        self.assertEqual((st.stand()['zustand'], (self.t / 'regel.rules').exists(), [x for x in (self.t / 'etc').rglob('*') if x.is_file()]), ('aus', False, []))


class HuaweiStick:
    """Schnittstelle des Sticks, soweit benutzt: Sitzung mit einmaligen Marken, Ordner für SMS, Anmeldung mit Beweis statt Passwort."""

    def __init__(self, passwort=''):
        self.passwort, self.sitzung, self.marken, self.erlaubt = passwort, '', set(), False
        self.ordner, self.nr, self.weg, self.stand, self.anfragen, self.nonce = {1: [], 2: [], 3: []}, 40000, [], ('', '', ''), [], None
        self.dienst, self.sim, self.daten, self.lahm, self.scheitert, self.stumm, self.fehlanmeldungen, self.behalten = '2', '257', '1', False, False, False, 0, True
        stick = self

        class Anfrage(BaseHTTPRequestHandler):
            def log_message(self, *a):
                pass

            def ab(self, xml, **kopf):
                roh = b'<?xml version="1.0" encoding="UTF-8"?>\r\n' + (xml if isinstance(xml, bytes) else xml.encode())
                self.send_response(200)
                for k, w in kopf.items():
                    self.send_header(k.replace('SetCookie', 'Set-Cookie'), w)
                self.send_header('Content-Length', str(len(roh)))
                self.end_headers()
                self.wfile.write(roh)

            def do_GET(self):
                self.ab(stick.lesen(self.path, self.headers))

            def do_POST(self):
                stick.schreiben(self, self.path, self.rfile.read(int(self.headers['Content-Length'])))
        self.server = ThreadingHTTPServer(('127.0.0.1', 0), Anfrage)
        self.port = self.server.server_address[1]
        threading.Thread(target=self.server.serve_forever, daemon=True).start()

    def neue(self):
        m = os.urandom(12).hex()
        self.marken.add(m)
        return m

    @staticmethod
    def fehler(nr):
        return f'<error><code>{nr}</code><message></message></error>'

    def rein(self, von, text, wann, art=1):
        self.nr += 1
        self.ordner[1].insert(0, (self.nr, von, text, wann, art))

    def lesen(self, pfad, kopf):
        self.anfragen.append(pfad)
        if pfad == '/api/webserver/SesTokInfo':
            if not self.erlaubt:
                self.sitzung = os.urandom(8).hex()
            return f'<response><SesInfo>SessionID={self.sitzung}</SesInfo><TokInfo>{self.neue()}</TokInfo></response>'
        if kopf.get('Cookie') != f'SessionID={self.sitzung}':
            return self.fehler(125002)
        return {'/api/pin/status': f'<response><SimState>{self.sim}</SimState></response>',
                '/api/monitoring/status': f'<response><ServiceStatus>{self.dienst}</ServiceStatus><SignalStrength></SignalStrength><SignalIcon>4</SignalIcon></response>',
                '/api/net/current-plmn': '<response><FullName>Beispielnetz</FullName></response>',
                '/api/device/basic_information': '<response><devicename>E3372-325</devicename></response>',
                '/api/dialup/mobile-dataswitch': f'<response><dataswitch>{self.daten}</dataswitch></response>',
                '/api/user/state-login': '<response><State>-1</State><password_type>4</password_type></response>',
                '/api/sms/send-status': '<response><Phone>{}</Phone><SucPhone>{}</SucPhone><FailPhone>{}</FailPhone></response>'.format(*self.stand),
                }.get(pfad, self.fehler(100002))

    def schreiben(self, a, pfad, roh):
        self.anfragen.append(pfad)
        marke = a.headers.get('__RequestVerificationToken')
        if a.headers.get('Cookie') != f'SessionID={self.sitzung}' or marke not in self.marken:
            return a.ab(self.fehler(125003))
        self.marken.discard(marke)
        neu = {'__RequestVerificationToken': self.neue()}
        d = hl.lesen(roh)
        if pfad.startswith('/api/user/'):
            return self.anmelden(a, pfad, d, neu)
        if self.passwort and not self.erlaubt:
            return a.ab(self.fehler(100003), **neu)
        if pfad == '/api/sms/sms-list':
            alle, seite = self.ordner[int(d.findtext('BoxType'))], int(d.findtext('PageIndex'))
            teil = alle[(seite - 1) * 20:seite * 20]
            return a.ab(b'<response><Count>%d</Count><Messages>' % len(teil) + b''.join(
                f'<Message><Smstat>0</Smstat><Index>{n}</Index><Phone>{p}</Phone><Content>'.encode() + (t if isinstance(t, bytes) else hl._raus(hl.escape(t))) +
                f'</Content><Date>{w}</Date><SmsType>{s}</SmsType></Message>'.encode() for n, p, t, w, s in teil) + b'</Messages></response>', **neu)
        if pfad == '/api/sms/delete-sms':
            for k in self.ordner:
                self.ordner[k] = [x for x in self.ordner[k] if str(x[0]) != d.findtext('Index')]
        elif pfad == '/api/dialup/mobile-dataswitch':
            self.daten = d.findtext('dataswitch')
        elif pfad == '/api/sms/send-sms':
            an, text = d.findtext('Phones/Phone'), d.findtext('Content')
            assert int(d.findtext('Length')) == len(text)
            self.weg.append((an, text, d.findtext('Reserved')))
            self.nr += 1
            if self.behalten or self.scheitert:
                self.ordner[3 if self.scheitert else 2].insert(0, (self.nr, an, text, d.findtext('Date'), 1))
            self.stand = (an, '', '') if self.lahm else ('', '', an) if self.scheitert else ('', an, '')
            if self.stumm:
                a.connection.shutdown(socket.SHUT_RDWR)
                return None
        else:
            return a.ab(self.fehler(100002), **neu)
        return a.ab('<response>OK</response>', **neu)

    def anmelden(self, a, pfad, d, neu):
        if pfad == '/api/user/challenge_login':
            self.nonce = (d.findtext('firstnonce'), d.findtext('firstnonce') + 'abc123')
            return a.ab(f'<response><salt>{"5a" * 32}</salt><iterations>100</iterations><servernonce>{self.nonce[1]}</servernonce></response>', **neu)
        if pfad == '/api/user/logout':
            self.erlaubt = False
            return a.ab('<response>OK</response>')
        def h2(k, t):
            return hmac.new(k, t, hashlib.sha256).digest()
        n = f'{self.nonce[0]},{self.nonce[1]},{self.nonce[1]}'.encode()
        grund = hashlib.pbkdf2_hmac('sha256', self.passwort.encode(), b'\x5a' * 32, 100)
        soll = hashlib.sha256(h2(b'Client Key', grund)).digest()
        ist = bytes(x ^ y for x, y in zip(bytes.fromhex(d.findtext('clientproof')), h2(n, soll), strict=True))
        if hashlib.sha256(ist).digest() != soll:
            self.fehlanmeldungen += 1
            return a.ab(self.fehler(108006), **neu)
        self.erlaubt, self.sitzung = True, os.urandom(8).hex()
        return a.ab(f'<response><serversignature>{h2(n, h2(b"Server Key", grund)).hex()}</serversignature></response>',
                    **neu | {'SetCookie': f'SessionID={self.sitzung};path=/;HttpOnly;'})


class MitHuawei(Grund):
    def stick(self, passwort=''):
        self.s = s = HuaweiStick(passwort)
        self.addCleanup(s.server.server_close)
        self.addCleanup(s.server.shutdown)
        self.addCleanup(hl._offen.clear)
        hl._offen.clear()
        for k, w in {'schnittstelle': lambda: 'enx0',
                     '_verbinden': lambda name: socket.create_connection(('127.0.0.1', s.port), 5), 'PAUSE': 0.01, 'WARTEN': 0.1, 'ALT': 0.03}.items():
            p = mock.patch.object(hl, k, w)
            p.start()
            self.addCleanup(p.stop)
        return s

    def einst(self, **neu):
        return g.einstellen(None, {'art': 'stick', 'an': True, 'empfang': 'aus'} | neu, int(self.jetzt) - 60)

    def test_verschicken_und_aufraeumen(self):
        s, c, m = self.stick(), self.einst(), g.Merkzettel(g.STATE)
        text = 'Grüße <Praxis> & „Müller“ 😀'
        g.senden(c, NR, 'Termin am 3. März, 10 Uhr – ö', 'k1', m=m)
        g.senden(c, NR, 'Rezept fertig: äöüß [€]', 'k2', m=m)
        g.senden(c, NR, text, 'k3', m=m)
        self.assertEqual([x[2] for x in s.weg], ['0', '1', '0'])                     # nur reine SMS-Zeichen gehen als 160er-SMS
        self.assertEqual((s.weg[2][:2], s.ordner), ((NR, text), {1: [], 2: [], 3: []}))
        self.assertIn('Huawei E3372-325', g.pruefen(c))
        self.assertIn('Beispielnetz, Empfang 80 %', g.pruefen(c))
        self.assertEqual(s.daten, '0')                                              # keine mobile Datenverbindung

    def test_nie_doppelt(self):
        s, c, m = self.stick(), self.einst(), g.Merkzettel(g.STATE)
        s.stumm = True                                                              # angenommen, aber die Antwort geht verloren
        with self.assertRaises(g.Fehler) as e:
            g.senden(c, NR, 'Eins', 'k1', m=m)
        self.assertFalse(e.exception.sicher)
        s.stumm = False
        g.senden(c, NR, 'Eins', 'k1', m=m)
        self.assertEqual(len(s.weg), 1)
        s.lahm, s.behalten = True, False                                            # der Stick ist noch dabei
        for _ in (1, 2):
            with self.assertRaises(g.Unterwegs):
                g.senden(c, NR, 'Zwei', 'k2', m=m)
        s.stand = ('', '', '')
        with self.assertRaisesRegex(g.Fehler, 'unklar') as e:
            g.senden(c, NR, 'Zwei', 'k2', m=m)
        self.assertEqual((len(s.weg), e.exception.sicher), (2, False))
        s.lahm, s.scheitert = False, True
        with self.assertRaisesRegex(g.Fehler, 'nicht verschicken') as e:
            g.senden(c, NR2, 'Drei', 'k3', m=m)
        self.assertEqual((e.exception.sicher, s.ordner[3]), (True, []))

    def test_gleicher_text_zweimal(self):
        """Eine frühere, gleiche SMS im Ordner „Gesendet“ zählt nicht als die neue."""
        s, c, m = self.stick(), self.einst(), g.Merkzettel(g.STATE)
        s.ordner[2].append((7, NR, 'Rezept fertig', '2026-01-02 10:00:00', 1))
        s.scheitert = True
        with self.assertRaises(g.Fehler):
            g.senden(c, NR, 'Rezept fertig', 'k1', m=m)
        s.scheitert = False
        g.senden(c, NR, 'Rezept fertig', 'k4', m=m)
        g.senden(c, NR, 'Rezept fertig', 'k5', m=m)
        self.assertEqual(len(s.weg), 3)

    def test_hindernisse(self):
        for feld, wert, text in (('sim', '260', 'PIN'), ('sim', '261', 'PUK'), ('sim', '255', 'keine SIM-Karte'), ('dienst', '0', 'nicht im Mobilfunknetz')):
            s = self.stick()
            setattr(s, feld, wert)
            with self.assertRaisesRegex(g.Fehler, text) as e:
                g.senden(self.einst(), NR, 'x')
            self.assertEqual((e.exception.sicher, s.weg), (True, []))
        s = self.stick()
        s.server.shutdown()
        s.server.server_close()
        with self.assertRaisesRegex(g.Fehler, 'antwortet aber nicht') as e:
            g.senden(self.einst(), NR, 'x')
        self.assertTrue(e.exception.sicher)
        with mock.patch.object(hl, 'schnittstelle', lambda: ''), mock.patch.object(hl, 'steckt', lambda: True), self.assertRaisesRegex(g.Fehler, 'noch nicht bereit'):
            g.pruefen(self.einst())

    def test_passwort(self):
        s = self.stick('Geheim#1')
        with self.assertRaisesRegex(g.Fehler, 'verlangt sein Passwort') as e:
            g.senden(self.einst(), NR, 'x')
        self.assertTrue(e.exception.sicher)
        falsch = self.einst(stick_passwort='falsch')
        for _ in range(4):
            hl._offen.clear()
            with self.assertRaisesRegex(g.Fehler, 'lehnt das Passwort ab') as e:
                g.pruefen(falsch)
        self.assertEqual(s.fehlanmeldungen, 1)                                       # nie wiederholt, sonst sperrt sich der Stick
        self.assertNotIn('falsch', str(e.exception) + (g.STATE / 'stick-abgelehnt.json').read_text())
        c = g.einstellen(falsch, {'art': 'stick', 'an': True, 'empfang': 'aus', 'stick_passwort': 'Geheim#1'}, int(self.jetzt) + 5) | {'passwort_zeit': 5}
        g.senden(c, NR, 'x')
        self.assertEqual(len(s.weg), 1)
        self.assertEqual(g.einstellen(c, {'art': 'stick', 'empfang': 'aus'})['passwort'], 'Geheim#1')     # leer = unverändert
        self.assertNotIn('Geheim#1', json.dumps(g.ansicht(c)))
        hl._sitzung(c).abmelden()
        self.assertFalse(s.erlaubt)

    def test_empfang(self):
        s, c, j = self.stick(), self.einst(empfang='antwort', antwort='Nicht gelesen'), self.jetzt

        def wann(dt=0):
            return time.strftime('%Y-%m-%d %H:%M:%S', time.localtime(j + dt))
        s.rein(NR2, b'Hallo &#x1;\x02&amp; &#xD83D;&#xDE00; \xed\xa0\xbd\xed\xb8\x80 &lt;b&gt;', wann(-30))
        s.rein('Anbieter', 'Tarifhinweis', wann(-30))
        s.rein(NR2, 'noch nicht ganz', wann(-5), 2)
        s.rein(NR, 'Zustellbericht', wann(-5), 7)
        e = hl.eingang(c, 0)
        self.assertEqual([x['text'] for x in e if x['von'] == NR2], ['Hallo & 😀 😀 <b>'])
        for dt in (1, 50):
            g.lauf(c, j + dt)
        self.assertEqual(([x[:2] for x in s.weg], [x[2] for x in s.ordner[1]]), ([(NR2, 'Nicht gelesen')], ['noch nicht ganz']))
        self.assertEqual(json.loads((g.DIENST / 'liste.json').read_text())['liste'][0]['text'], 'Tarifhinweis')
        self.assertTrue(json.loads((g.STATE / 'geraet.json').read_text())['ok'])
        for i in range(45):
            s.rein(NR2, f'Nr. {i}', wann(-20))
        self.assertEqual(len(hl.eingang(c, 0)), 45)

    def test_wahl_des_treibers(self):
        c = {'art': 'stick'}
        with mock.patch.object(hl, 'schnittstelle', lambda: ''), mock.patch.object(hl, 'steckt', lambda: False):
            self.assertIs(g.treiber(c), st)
        with mock.patch.object(hl, 'schnittstelle', lambda: 'enx0'):
            self.assertIs(g.treiber(c), hl)
            self.assertIs(g.treiber({'art': 'handy'}), h)

    def test_erkennen(self):
        def karte(name, vid, treiber):
            usb = self.t / 'usb' / name
            (usb / '1-1:1.0').mkdir(parents=True)
            (usb / 'idVendor').write_text(vid + '\n')
            (self.t / 'treiber' / treiber).mkdir(parents=True, exist_ok=True)
            (usb / '1-1:1.0' / 'driver').symlink_to(self.t / 'treiber' / treiber)
            (self.t / 'net' / name).mkdir(parents=True)
            (self.t / 'net' / name / 'device').symlink_to(usb / '1-1:1.0')
        with mock.patch.object(hl, 'NETZ', self.t / 'net'), mock.patch.object(hl, 'USB', self.t / 'usb'):
            self.assertEqual((hl.schnittstelle(), hl.steckt()), ('', False))
            karte('eth0', '1af4', 'virtio_net')
            karte('wwan0', '12d1', 'huawei_cdc_ncm')                                # Huawei als Modem: Sache des ModemManagers
            self.assertEqual((hl.schnittstelle(), hl.steckt()), ('', False))
            karte('enx1', '3566', 'rndis_host')
            self.assertEqual((hl.schnittstelle(), hl.steckt()), ('enx1', True))

    def test_nur_ueber_den_stick(self):
        """Ohne die Netzwerkkarte des Sticks kommt nie eine Verbindung zustande, auch wenn die Adresse sonst erreichbar wäre."""
        s = self.stick()
        mock.patch.stopall()
        self.addCleanup(mock.patch.stopall)
        with mock.patch.object(hl, 'ADRESSE', '127.0.0.1'), mock.patch.object(hl, 'PORT', s.port):
            with self.assertRaises(OSError):
                hl._verbinden('gibtsnicht0')
            hl._verbinden('lo').close()

    def test_umschalten(self):
        gerufen, da = [], []

        def system(b, *a, **k):
            gerufen.append(b)
            if b[-1] == '-R':
                da.append(1)
            return True
        with mock.patch.object(st, '_system', system), mock.patch.object(hl, 'schnittstelle', lambda: 'enx1' if da else ''), mock.patch.object(hl, 'steckt', lambda: True):
            self.assertTrue(st.umschalten(0))
        self.assertEqual([b[-1] for b in gerufen], ['-J', '-R', 'enx1'])
        with mock.patch.object(st, '_system', system), mock.patch.object(hl, 'schnittstelle', lambda: ''), mock.patch.object(hl, 'steckt', lambda: False):
            self.assertFalse(st.umschalten(0))


if __name__ == '__main__':
    unittest.main()
