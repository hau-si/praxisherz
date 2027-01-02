"""Suche im KIM-Verzeichnis (core/lib/praxisherz/kim_suche.py) gegen einen nachgebauten LDAP-Proxy. Nur erfundene Daten; ein echter Konnektor ist nicht geprüft."""
import base64
import contextlib
import importlib
import json
import os
import re
import socket
import ssl
import stat
import subprocess
import sys
import tempfile
import threading
import time
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
VORLAGEN = ROOT / 'installer/vorlagen'
sys.path[:0] = [str(ROOT / 'core/lib'), str(ROOT / 'tests/core')]
from praxisherz import kim_suche as ks  # noqa: E402
from praxisherz import postfach  # noqa: E402

KENNUNG = 'a' * 32 + '-' + 'b' * 32


def openssl(*a, ein=None):
    return subprocess.run(['openssl', *a], input=ein, capture_output=True, check=True).stdout


def paar(ordner: Path, name: str) -> tuple[Path, Path]:
    key, crt = ordner / f'{name}.key', ordner / f'{name}.crt'
    openssl('req', '-x509', '-newkey', 'ec', '-pkeyopt', 'ec_paramgen_curve:prime256v1', '-nodes', '-keyout', str(key), '-out', str(crt), '-days', '30', '-subj', f'/CN={name}')
    return key, crt


def ergebnis(art: int, code: int) -> bytes:
    return ks._ber(art, ks._zahl(code, 0x0a) + ks._text('') + ks._text('Diagnose mit Suchwort'))


def eintrag(**felder) -> bytes:
    return ks._ber(0x64, ks._text('uid=x,dc=data,dc=vzd') + ks._ber(0x30, b''.join(
        ks._ber(0x30, ks._text(k) + ks._ber(0x31, b''.join(ks._text(w) for w in (v if isinstance(v, list) else [v])))) for k, v in felder.items())))


PRAXIS = dict(displayName='Praxis Dr. Beispiel', streetAddress='Musterweg 1', postalCode='12345', l='Musterstadt', entryType='3', professionOID='1.2.276.0.76.4.50',
              specialization='urn:psc:1.3.6.1.4.1.19376.3.276.1.5.4:KARD', mail=['tags@beispiel.kim.telematik', 'Praxis@beispiel.kim.telematik'],
              kimData=['tags@beispiel.kim.telematik,1.5+,eEB|DALE-UV', 'praxis@beispiel.kim.telematik,1.5'])


class Proxy:
    """LDAP-Proxy eines Konnektors: antwortet auf Bind und Search, zählt Verbindungen."""

    def __init__(self, tls: ssl.SSLContext | None = None):
        self.tls, self.verbindungen, self.offen, self.zugleich, self.gesehen = tls, 0, 0, 0, []
        self.treffer, self.code, self.bind, self.roh, self.warten, self.schloss = [], 0, 0, None, 0.0, threading.Lock()
        self.s = socket.create_server(('127.0.0.1', 0))
        self.port = self.s.getsockname()[1]
        threading.Thread(target=self._lauf, daemon=True).start()

    def zu(self):
        with contextlib.suppress(OSError):            # schon zu
            self.s.shutdown(socket.SHUT_RDWR)         # sonst nimmt der wartende Faden noch eine Verbindung an
        self.s.close()

    def _lauf(self):
        while True:
            try:
                c, _ = self.s.accept()
            except OSError:
                return
            threading.Thread(target=self._eine, args=(c,), daemon=True).start()

    def _eine(self, c):
        with self.schloss:
            self.verbindungen += 1
            self.offen += 1
            self.zugleich = max(self.zugleich, self.offen)
        try:
            c.settimeout(10)
            if self.tls:
                c = self.tls.wrap_socket(c, server_side=True)
            puffer = b''
            while True:
                k = ks._kopf(puffer, 0)
                if not k or len(puffer) < k[1] + k[2]:
                    neu = c.recv(65536)
                    if not neu:
                        return
                    puffer += neu
                    continue
                teile, puffer = ks._teile(puffer[k[1]:k[1] + k[2]]), puffer[k[1] + k[2]:]
                nummer, (art, inhalt) = ks._ber(*teile[0]), teile[1]
                self.gesehen.append((art, inhalt))
                if art == 0x60:
                    c.sendall(ks._ber(0x30, nummer + ergebnis(0x61, self.bind)))
                elif art == 0x63:
                    time.sleep(self.warten)
                    if self.roh is not None:
                        c.sendall(self.roh)
                        return
                    for e in self.treffer:
                        c.sendall(ks._ber(0x30, nummer + e))
                    c.sendall(ks._ber(0x30, nummer + ergebnis(0x65, self.code)))
                elif art == 0x42:
                    return
        except (OSError, ks.Fehler):
            pass
        finally:
            with self.schloss:
                self.offen -= 1
            c.close()


class Umgebung(unittest.TestCase):
    def setUp(self):
        t = tempfile.TemporaryDirectory()
        self.addCleanup(t.cleanup)
        self.t = Path(t.name)
        for n in ('kimsuche', 'dienst'):
            (self.t / n).mkdir(mode=0o700)
        for name, wert in (('ORDNER', self.t / 'kimsuche'), ('DIENST', self.t / 'dienst'), ('WARTEN', (0.05, 300))):
            p = mock.patch.object(ks, name, wert)
            p.start()
            self.addCleanup(p.stop)

    def proxy(self, tls=None):
        p = Proxy(tls)
        self.addCleanup(p.zu)
        return p, {'host': '127.0.0.1', 'port': p.port, 'sicher': 'tls' if tls else 'ohne', 'abdruck': '', 'client_pem': '', 'client_bis': 0}

    def server_tls(self, ca: Path | None = None):
        key, crt = paar(self.t, 'konnektor')
        ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        ctx.load_cert_chain(crt, key)
        if ca:
            ctx.verify_mode = ssl.CERT_REQUIRED
            ctx.load_verify_locations(ca)
        import hashlib
        return ctx, hashlib.sha256(ssl.PEM_cert_to_DER_cert(crt.read_text())).hexdigest()

    def scheitert(self, k, wort, frage=None):
        with self.assertRaisesRegex(ks.Fehler, wort):
            ks.suchen(k, frage or {'name': 'Beispiel'})


class Suche(Umgebung):
    def test_treffer(self):
        p, k = self.proxy()
        p.treffer = [eintrag(displayName='Ohne KIM', mail='-', entryType='3'), eintrag(displayName='Versicherter', mail='v@beispiel.kim.telematik', entryType='2'),
                     eintrag(displayName='Nur Abrechnung', mail='abr@beispiel.kim.telematik', kimData='abr@beispiel.kim.telematik,1.0,eEB', entryType='3', l='-'),
                     eintrag(displayName='Beispiel, Erika\u202e\x07', mail='e@beispiel.kim.telematik', entryType='1', professionOID='1.2.276.0.76.4.30'), eintrag(**PRAXIS)]
        e = ks.suchen(k, {'name': 'Praxis Beispiel', 'ort': 'Musterstadt'})
        self.assertEqual([t['name'] for t in e['treffer']], ['Praxis Dr. Beispiel', 'Beispiel, Erika', 'Nur Abrechnung'])
        self.assertEqual(e['treffer'][0], {'name': 'Praxis Dr. Beispiel', 'strasse': 'Musterweg 1', 'plz': '12345', 'ort': 'Musterstadt',
                                           'art': 'einrichtung', 'fach': 'Kardiologie', 'beruf': 'Arztpraxis',
                                           'kim': [{'adresse': 'praxis@beispiel.kim.telematik', 'zusatz': ''}, {'adresse': 'tags@beispiel.kim.telematik', 'zusatz': ks.ZUSATZ}]})
        self.assertEqual((e['treffer'][1]['art'], e['treffer'][1]['fach'], e['treffer'][2]['ort']), ('person', 'Ärztin/Arzt', ''))
        self.assertEqual((e['mehr'], e['satz']), (False, ''))
        bind, suche = p.gesehen[0], p.gesehen[1]
        self.assertEqual(bind, (0x60, ks._zahl(3) + b'\x04\x00\x80\x00'), 'anonym, nie Name oder Kennwort')
        teile = ks._teile(suche[1])
        self.assertEqual((teile[0][1], teile[3][1], [a for _, a in ks._teile(teile[7][1])]), (b'dc=data,dc=vzd', b'\x64', [a.encode() for a in ks.ATTRIBUTE]))
        time.sleep(0.05)
        self.assertEqual(p.gesehen[-1][0], 0x42, 'sofort abgemeldet')

    def test_filter(self):
        f = ks.filter_bauen(ks.frage_pruefen({'name': 'Dr. Müller)(mail=*', 'ort': 'Bad Muster', 'plz': '123'}))
        self.assertEqual(f[0], 0xa0)
        teile = ks._teile(ks._teile(f)[0][1])
        self.assertEqual([t for t, _ in teile], [0x87, 0xa1, 0xa1, 0xa4, 0xa4, 0xa4], 'vorhandene KIM-Adresse und jedes Wort')
        self.assertIn(b'\x81\x07M\xc3\xbcller', teile[1][1])
        self.assertIn(b'\x81\x07Mueller', teile[1][1])
        self.assertNotIn(b'Dr.', f)
        self.assertEqual(teile[5][1], ks._text('postalCode') + ks._ber(0x30, b'\x80\x03123'))
        self.assertEqual(ks.filter_bauen({'kim': 'a@beispiel.kim.telematik'}), ks._ber(0xa3, ks._text('mail') + ks._text('a@beispiel.kim.telematik')))
        for d, wort in (({'name': 'ab'}, '3 Zeichen'), ({'plz': '1234'}, '3 Zeichen'), ({'plz': '1a'}, 'Postleitzahl'), ({'kim': 'a@example.org'}, 'KIM-Adresse'), ([], 'ungültig'),
                        ({'name': '***'}, '3 Zeichen')):
            with self.subTest(d), self.assertRaisesRegex(ks.Fehler, wort):
                ks.filter_bauen(ks.frage_pruefen(d))

    def test_mehr_und_ablehnung(self):
        p, k = self.proxy()
        p.treffer, p.code = [eintrag(**PRAXIS)], 4
        e = ks.suchen(k, {'name': 'Beispiel'})
        self.assertTrue(e['mehr'] and 'genauer' in e['satz'])
        p.treffer, p.code = [eintrag(**PRAXIS)] * 150, 0
        e = ks.suchen(k, {'name': 'Muster'})
        self.assertEqual((len(e['treffer']), e['mehr']), (100, True))
        p.treffer = []
        self.assertIn('nichts gefunden', ks.suchen(k, {'name': 'Nirgends'})['satz'])
        self.assertIn('steht nicht', ks.suchen(k, {'kim': 'Weg@beispiel.kim.telematik'})['satz'])
        for code, wort in ((52, 'online'), (50, 'lehnt den Zugriff'), (1, 'Meldung 1')):
            p.code = code
            (self.t / 'dienst' / 'warten.json').unlink(missing_ok=True)
            with self.subTest(code), self.assertRaisesRegex(ks.Fehler, wort) as f:
                ks.suchen(k, {'name': f'Code{code}'})
            self.assertNotIn('Diagnose', str(f.exception))
        p.bind = 49
        (self.t / 'dienst' / 'warten.json').unlink()
        self.scheitert(k, 'lehnt den Zugriff', {'name': 'Anmeldung'})

    def test_boesartige_antworten(self):
        """Kaputte oder übergroße Antworten enden schnell in einer Meldung, nie in einem Absturz."""
        gut = eintrag(**PRAXIS)
        nummer = ks._zahl(2)
        for name, roh in (('Länge zu groß', b'\x30\x84\x7f\xff\xff\xff'), ('unbestimmte Länge', b'\x30\x80\x02\x01'), ('Länge mit 9 Bytes', b'\x30\x89' + b'\xff' * 9),
                          ('kein LDAP', b'HTTP/1.1 400 Bad Request\r\n\r\n'), ('innen zu lang', ks._ber(0x30, nummer + gut[:-5])), ('langer Tag', b'\x30\x04\x1f\xff\xff\xff'),
                          ('abgeschnitten', ks._ber(0x30, nummer + gut)[:-3]), ('leer', b''), ('fremde Art', ks._ber(0x30, nummer + b'\x66\x00')),
                          ('Abbruch', ks._ber(0x30, ks._zahl(0) + ks._ber(0x78, b''))), ('Nummer fehlt', ks._ber(0x30, b'\x02\x00' + gut)),
                          ('Ende ohne Code', ks._ber(0x30, nummer + b'\x65\x00')),
                          ('verschachtelt', ks._ber(0x30, nummer + ks._ber(0x64, b'\x30' * 5000)))):
            p, k = self.proxy()
            p.roh = roh
            with self.subTest(name), mock.patch.object(ks, 'FRIST', 5), self.assertRaises(ks.Gestoert):
                ks.suchen(k, {'name': 'Beispiel'})
        p, k = self.proxy()
        p.treffer = [eintrag(displayName='x' * 900, mail=[f'{i}@beispiel.kim.telematik' for i in range(1500)])] * 90
        with mock.patch.object(ks, 'MAX_GESAMT', 1 << 20):
            self.scheitert(k, 'zu viel')
        p.treffer = [eintrag(displayName='x' * 900, mail=[f'{i}@beispiel.kim.telematik' for i in range(1500)])]
        t = ks.suchen(k, {'name': 'Lang'})['treffer'][0]
        self.assertEqual((len(t['name']), len(t['kim'])), (200, 20))

    def test_haengt(self):
        p, k = self.proxy()
        p.warten = 3
        t = time.monotonic()
        with mock.patch.object(ks, 'FRIST', 0.5):
            self.scheitert(k, 'zu lange')
        self.assertLess(time.monotonic() - t, 2.5)

    def test_merken(self):
        """Dieselbe Frage geht innerhalb von 5 Minuten nicht noch einmal hinaus; danach schon. Im Dateinamen steht kein Suchwort."""
        p, k = self.proxy()
        p.treffer = [eintrag(**PRAXIS)]
        eins = ks.suchen(k, {'name': 'Beispiel'})
        self.assertEqual(ks.suchen(k, {'name': ' Beispiel '}), eins)
        self.assertEqual(p.verbindungen, 1)
        merk = next((self.t / 'dienst').glob('merk-*.json'))
        self.assertEqual(stat.S_IMODE(merk.stat().st_mode), 0o600)
        d = json.loads(merk.read_text())
        merk.write_text(json.dumps({**d, 'zeit': d['zeit'] - 300}))
        ks.suchen(k, {'name': 'Beispiel'})
        self.assertEqual(p.verbindungen, 2)
        alt = time.time() - 301
        for f in [*(self.t / 'dienst').iterdir()]:
            os.utime(f, (alt, alt))
        (self.t / 'kimsuche' / 'ergebnis-x.json').write_text('{}')
        os.utime(self.t / 'kimsuche' / 'ergebnis-x.json', (alt, alt))
        self.assertEqual(ks.aufraeumen(), 2)
        self.assertEqual([f.name for f in (self.t / 'dienst').iterdir()], ['sperre'])

    def test_eine_verbindung_zugleich(self):
        p, k = self.proxy()
        p.warten, fehler = 0.15, []

        def eins(i):
            try:
                ks.suchen(k, {'name': f'Beispiel{i}'})
            except Exception as e:
                fehler.append(e)
        faeden = [threading.Thread(target=eins, args=(i,)) for i in range(4)]
        for f in faeden:
            f.start()
        for f in faeden:
            f.join()
        self.assertEqual((fehler, p.verbindungen, p.zugleich), ([], 4, 1))

    def test_wartezeit(self):
        with mock.patch.object(ks, 'WARTEN', (5, 300)):
            self.assertEqual([ks.wartezeit(n) for n in (1, 2, 3, 4, 7, 8, 99)], [5, 5, 10, 20, 160, 300, 300])
        p, k = self.proxy()
        p.zu()
        with mock.patch.object(ks, 'WARTEN', (0, 300)), mock.patch.object(ks, 'wartezeit', return_value=200) as w:
            self.scheitert(k, 'nicht erreichbar')
            w.assert_called_with(1)
            self.scheitert(k, r'Nächster Versuch in 3 Minuten')
            self.assertEqual(w.call_count, 1, 'während der Wartezeit kein Versuch')
            # andere Angaben gelten sofort
            q, neu = self.proxy()
            ks.suchen(neu, {'name': 'Beispiel'})
            self.assertFalse((self.t / 'dienst' / 'warten.json').exists())
            warten = self.t / 'dienst' / 'warten.json'
            warten.write_text(json.dumps({'ziel': ks._ziel(k), 'zahl': 3, 'bis': time.time() - 1}))
            self.scheitert(k, 'nicht erreichbar')
            w.assert_called_with(4)

    def test_nur_praxisnetz(self):
        k = {'host': 'konnektor.example.org', 'port': 389, 'sicher': 'ohne'}
        with mock.patch.object(socket, 'getaddrinfo', return_value=[(2, 1, 6, '', ('8.8.8.8', 389))]), mock.patch.object(socket, 'create_connection') as c:
            self.scheitert(k, 'im Praxisnetz')
            c.assert_not_called()
        self.scheitert(None, 'nicht eingerichtet')
        self.scheitert({**k, 'sicher': 'tls', 'abdruck': ''}, 'nicht eingerichtet')


class Tls(Umgebung):
    def test_abdruck(self):
        ctx, abdruck = self.server_tls()
        p, k = self.proxy(ctx)
        with self.assertRaises(postfach.Zertifikat) as e:
            ks.pruefen(k)
        self.assertEqual((e.exception.args[0], p.gesehen), (abdruck, []), 'vor dem Bestätigen geht nichts hinaus')
        self.assertFalse((self.t / 'dienst' / 'warten.json').exists())
        k['abdruck'] = abdruck
        self.assertIn('antwortet', ks.pruefen(k))
        self.assertIn('nicht gefunden', ks.pruefen(k, 'praxis@beispiel.kim.telematik'))
        p.treffer = [eintrag(**PRAXIS)]
        self.assertIn('steht im KIM-Verzeichnis', ks.pruefen(k, 'praxis@beispiel.kim.telematik'))
        self.scheitert({**k, 'abdruck': 'ab' * 32}, 'anderes Zertifikat')

    def test_client_zertifikat(self):
        key, crt = paar(self.t, 'client')
        ctx, abdruck = self.server_tls(crt)
        for version in (ssl.TLSVersion.TLSv1_2, ssl.TLSVersion.TLSv1_3):
            ctx.minimum_version = ctx.maximum_version = version
            p, k = self.proxy(ctx)
            k['abdruck'] = abdruck
            with self.subTest(version):
                self.scheitert(k, 'verlangt (er )?eine Anmeldung mit Client-Zertifikat')
                p.treffer = [eintrag(**PRAXIS)]
                self.assertEqual(len(ks.suchen({**k, 'client_pem': crt.read_text() + key.read_text()}, {'name': 'Beispiel'})['treffer']), 1)
                fremd = paar(self.t, 'fremd')
                self.scheitert({**k, 'client_pem': fremd[1].read_text() + fremd[0].read_text()}, 'nimmt (er )?das Client-Zertifikat nicht an')

    def test_p12(self):
        """Kette, Umlaut im Kennwort und alte Verschlüsselung; falsches Kennwort und Unbrauchbares werden benannt. Nichts landet auf der Platte."""
        key, crt = paar(self.t, 'client')
        andere = paar(self.t, 'aussteller')[1]
        p12 = self.t / 'c.p12'

        def bauen(*mehr, pw='geheim ä'):
            openssl('pkcs12', '-export', '-inkey', str(key), '-in', str(crt), '-out', str(p12), '-passout', 'pass:' + pw, *mehr)
            return base64.b64encode(p12.read_bytes()).decode()
        vorher = set(os.listdir(self.t)) | {'c.p12'}
        pem, bis = ks.client_zertifikat(bauen('-certfile', str(andere)), 'geheim ä')
        self.assertEqual(pem.count('BEGIN CERTIFICATE'), 1)
        self.assertEqual(ssl.PEM_cert_to_DER_cert(pem[:pem.index('-----END CERT')] + '-----END CERTIFICATE-----'), ssl.PEM_cert_to_DER_cert(crt.read_text()))
        self.assertTrue(29 * 86400 < bis - time.time() < 31 * 86400)
        self.assertTrue(ks.client_zertifikat(bauen(pw=''), '')[0])
        try:
            alt = bauen('-legacy')
        except subprocess.CalledProcessError:
            alt = None                                # OpenSSL ohne die alten Verfahren
        if alt:
            self.assertTrue(ks.client_zertifikat(alt, 'geheim ä')[0])
        with self.assertRaisesRegex(ks.Fehler, 'Kennwort passt nicht'):
            ks.client_zertifikat(bauen(), 'falsch')
        for kaputt in ('', 'kein base64!', base64.b64encode(b'x' * 50).decode(), base64.b64encode(b'x' * (ks.P12_MAX + 1)).decode(), None):
            with self.assertRaises(ks.Fehler):
                ks.client_zertifikat(kaputt, '')
        openssl('pkcs12', '-export', '-nokeys', '-in', str(crt), '-out', str(p12), '-passout', 'pass:x')
        with self.assertRaisesRegex(ks.Fehler, 'fehlt der Schlüssel'):
            ks.client_zertifikat(base64.b64encode(p12.read_bytes()).decode(), 'x')
        self.assertEqual(set(os.listdir(self.t)), vorher)


class Einstellung(Umgebung):
    def test_setzen(self):
        k = ks.setzen(None, {'host': ' Konnektor.example.org ', 'sicher': 'tls'})
        self.assertEqual((k['host'], k['port'], ks.bereit(k)), ('konnektor.example.org', 636, False))
        k.update(abdruck='ab' * 32, client_pem='geheimer schlüssel', client_bis=5)
        self.assertTrue(ks.bereit(k))
        self.assertEqual(ks.setzen(k, {'host': 'konnektor.example.org', 'port': '636', 'sicher': 'tls'}), k, 'nichts geändert, nichts verloren')
        anders = ks.setzen(k, {'host': '192.0.2.20', 'port': '636', 'sicher': 'tls', 'client_entfernen': True})
        self.assertEqual((anders['abdruck'], anders['client_pem']), ('', ''))
        ohne = ks.setzen(k, {'host': '192.0.2.20', 'port': '', 'sicher': 'ohne'})
        self.assertEqual((ohne['port'], ohne['client_pem'], ks.bereit(ohne)), (389, '', True))
        self.assertNotIn('geheimer', json.dumps(ks.ansicht(k), ensure_ascii=False))
        self.assertEqual((ks.ansicht(k)['client_gesetzt'], ks.ansicht(None)), (True, None))
        for d, wort in (({'host': 'a b'}, 'Adresse'), ({'sicher': 'starttls'}, 'Verschlüsselung'), ({'port': '0'}, 'Port'),
                        ({'sicher': 'ohne', 'port': '636'}, '389'), ({'port': '389'}, '636')):
            with self.subTest(wort), self.assertRaisesRegex(ks.Fehler, wort):
                ks.setzen(None, {'host': '192.0.2.20', 'port': '636', 'sicher': 'tls', **d})


class Dienst(Umgebung):
    """Über die Aufträge der Weboberfläche und den Dienst."""

    def setUp(self):
        super().setUp()
        umgebung = {'PRAXISHERZ_VERB_' + n: str(self.t / w) for n, w in (
            ('ETC', 'etc'), ('STATE', 'state'), ('SCHLUESSEL', 'key'), ('MODULES', 'modules.json'), ('REQUEST', 'anfragen/verbindungen.json'))}
        p = mock.patch.dict(os.environ, {**umgebung, 'PRAXISHERZ_VERB_CHOWN': '0', 'PRAXISHERZ_VERB_UID': str(os.getuid())})
        p.start()
        import praxisherz.verbindungen
        self.addCleanup(importlib.reload, praxisherz.verbindungen)
        self.addCleanup(p.stop)
        self.vb = importlib.reload(praxisherz.verbindungen)
        (self.t / 'state').mkdir()
        (self.t / 'etc').mkdir()

    def tu(self, action, **mehr):
        config = self.vb.load()
        try:
            return self.vb.dispatch(config, {'action': action, **mehr})
        except self.vb.Fehler as e:
            return 'FEHLER ' + str(e)

    def status(self):
        return json.loads((self.t / 'state/status.json').read_text())

    def test_einrichten(self):
        key, crt = paar(self.t, 'client')
        openssl('pkcs12', '-export', '-inkey', str(key), '-in', str(crt), '-out', str(self.t / 'c.p12'), '-passout', 'pass:geheim-nur-im-test')
        ctx, abdruck = self.server_tls(crt)
        ctx.maximum_version = ssl.TLSVersion.TLSv1_2
        p, _ = self.proxy(ctx)
        daten = {'host': '127.0.0.1', 'port': str(p.port), 'sicher': 'tls'}
        self.vb.view(self.vb.load())
        self.assertEqual((self.status()['kim_suche'], self.status()['kim_konnektor']), (False, None), 'ab Werk aus')
        self.assertIn('verlangt eine Anmeldung', self.tu('kim-konnektor', daten=daten))
        self.assertEqual(self.status()['kim_konnektor']['host'], '127.0.0.1', 'gescheiterte Prüfung: Angaben bleiben')
        p12 = base64.b64encode((self.t / 'c.p12').read_bytes()).decode()
        self.assertIn('Kennwort passt nicht', self.tu('kim-konnektor', daten={**daten, 'p12': p12, 'kennwort': 'x'}))
        self.assertIn('Zertifikat des Konnektors vergleichen', self.tu('kim-konnektor', daten={**daten, 'p12': p12, 'kennwort': 'geheim-nur-im-test'}))
        s = self.status()
        self.assertEqual((s['tests']['kim-konnektor']['zertifikat'], s['kim_suche'], s['kim_konnektor']['client_gesetzt']), (abdruck, False, True))
        self.assertIn('noch einmal prüfen', self.tu('kim-konnektor-zertifikat', abdruck='cd' * 32))
        self.assertIn('Verbindung in Ordnung', self.tu('kim-konnektor-zertifikat', abdruck=abdruck))
        s = self.status()
        self.assertEqual((s['kim_suche'], s['tests']['kim-konnektor']['ok'], s['kim_konnektor']['abdruck']), (True, True, abdruck))
        for wort in ('PRIVATE', 'BEGIN', 'geheim-nur-im-test', 'client_pem'):
            self.assertNotIn(wort, json.dumps(s))
        self.assertNotIn('geheim-nur-im-test', (self.t / 'etc/konfiguration.json').read_text(), 'das Kennwort wird nicht gebraucht und nicht behalten')
        self.assertEqual(stat.S_IMODE((self.t / 'etc/konfiguration.json').stat().st_mode), 0o600)
        self.vb.save(self.vb.load())
        self.assertTrue(self.vb.load()['kim_konnektor']['client_pem'], 'andere Aufträge lassen den Konnektor stehen')
        self.assertIn('Verbindung in Ordnung', self.tu('kim-konnektor-pruefen'))
        self.assertIn('vergessen', self.tu('kim-konnektor-zertifikat', abdruck=''))
        self.assertFalse(self.status()['kim_suche'])
        self.assertIn('entfernt', self.tu('kim-konnektor-entfernen'))
        self.assertEqual((self.status()['kim_konnektor'], 'kim-konnektor' in self.status()['tests']), (None, False))
        self.assertIn('nicht eingetragen', self.tu('kim-konnektor-pruefen'))

    def lauf(self, roh, kennung=KENNUNG, alter=0):
        f = self.t / 'kimsuche' / f'auftrag-{kennung}.json'
        f.write_text(roh if isinstance(roh, str) else json.dumps(roh))
        os.utime(f, (time.time() - alter,) * 2)
        aus = subprocess.run([sys.executable, '-B', str(ROOT / 'core/bin/praxisherz-verbindungen'), 'kim-suche'], capture_output=True, text=True, timeout=60,
                             env={**os.environ, 'PRAXISHERZ_KIM_SUCHE': str(self.t / 'kimsuche'), 'PRAXISHERZ_KIM_SUCHE_DIENST': str(self.t / 'dienst')})
        self.assertEqual((aus.returncode, aus.stdout, aus.stderr), (0, '', ''), 'nichts im Journal')
        self.assertFalse(f.exists())
        e = self.t / 'kimsuche' / f'ergebnis-{kennung}.json'
        self.assertEqual(stat.S_IMODE(e.stat().st_mode), 0o600)
        return json.loads(e.read_text())

    def test_dienst(self):
        self.assertIn('nicht eingerichtet', self.lauf({'name': 'Beispiel'})['satz'])
        p, k = self.proxy()
        p.treffer = [eintrag(**PRAXIS)]
        self.vb._write(self.t / 'etc/konfiguration.json', {'kim_konnektor': k}, 0o600)
        e = self.lauf({'name': 'Beispiel'})
        self.assertEqual((e['stand'], e['treffer'][0]['ort'], e['mehr']), ('fertig', 'Musterstadt', False))
        self.assertEqual(self.lauf('kein json')['stand'], 'fehler')
        self.assertIn('ungültig', self.lauf('[1]')['satz'])
        self.assertIn('zu lange gewartet', self.lauf({'name': 'Muster'}, alter=ks.VERALTET + 5)['satz'])
        self.assertEqual(p.verbindungen, 1)
        namen = ' '.join(x.name for o in ('kimsuche', 'dienst') for x in (self.t / o).iterdir())
        self.assertNotIn('Beispiel', namen)

    def test_einbau(self):
        ordner, dienst = '/run/praxisherz/kimsuche', '/run/praxisherz/kimsuche-dienst'
        tmp = (VORLAGEN / 'tmpfiles-praxisherz.conf').read_text()
        self.assertIn(f'd {ordner} 0700 ph-core ph-core -', tmp)
        self.assertIn(f'd {dienst} 0700 root root -', tmp)
        for unit, was in (('core-php', {ordner}), ('kim-suche', {ordner, dienst}), ('t2med-geraet', {ordner, dienst}), ('verbindungen-anwenden', {dienst})):
            rw = re.search(r'^ReadWritePaths=(.*)$', (VORLAGEN / f'praxisherz-{unit}.service').read_text(), re.M).group(1).split()
            self.assertEqual({x[1:] for x in rw if 'kimsuche' in x}, was, unit)
        fpm = (VORLAGEN / 'php-fpm-core.conf').read_text()
        self.assertIn(f':{ordner}/:', fpm)
        self.assertNotIn(dienst, fpm, 'Gemerktes und Sperre gehören nur root')
        self.assertIn(f'PathExistsGlob={ordner}/auftrag-*.json', (VORLAGEN / 'praxisherz-kim-suche.path').read_text())
        inst = (ROOT / 'installer/install.sh').read_text()
        for teil in ('"$vorlagen/praxisherz-kim-suche.path" "$vorlagen/praxisherz-kim-suche.service"', f'-o root -g root {dienst}', f' {ordner} '):
            self.assertIn(teil, inst)
        self.assertRegex(inst, r'systemctl enable --now [^\n]* praxisherz-kim-suche\.path ')
        self.assertIn(f"ordner = '{ordner}'", (ROOT / 'core/php/KimSuche.php').read_text())
        self.assertNotIn('kimsuche', (ROOT / 'core/lib/praxisherz/sicherung.py').read_text())


if __name__ == '__main__':
    unittest.main()
