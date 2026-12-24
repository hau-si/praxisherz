"""SMS über ein eigenes Gerät (core/lib/praxisherz/sms_geraet.py, sms_handy.py, sms_stick.py): nachgestelltes Handy (http) und nachgestellter Stick.
Nur erfundene Nummern. Weder ein echtes Handy noch ein echter Stick."""
import base64
import json
import os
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
        for m, a in ((g, {'STATE': self.t / 'state', 'SPOOL': self.t / 'spool'}), (h, {'PAUSE': 0.01, 'WARTEN': 0.05}),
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
        self.assertNotIn('170', (g.STATE / 'geraet-intern.json').read_text())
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
        self.assertEqual(json.loads((g.STATE / 'sms-dienst.json').read_text())['liste'][0]['text'], 'Tarifhinweis')
        s = json.loads((g.STATE / 'geraet.json').read_text())
        self.assertEqual((s['ok'], s['netz'], s['signal']), (True, 'Beispielnetz', 61))

    def test_einrichten(self):
        for k, w in {'STAND': self.t / 'v/sms-stick.json', 'AUFTRAG': self.t / 'v/a.json', 'REGEL': self.t / 'regel.rules', 'TROCKEN': True}.items():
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
            self.assertIn('modemmanager python3-dbus', (self.t / 'v/sms-stick-befehle.log').read_text())
            st.auftrag(True)
            st.ausfuehren()
        self.assertEqual((st.stand()['zustand'], (self.t / 'regel.rules').exists()), ('aus', False))


if __name__ == '__main__':
    unittest.main()
