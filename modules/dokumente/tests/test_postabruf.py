"""Abrufprogramm der Postfächer (lib/postabruf.py) gegen nachgebaute POP3- und IMAP-Server auf 127.0.0.1. Nur erfundene Nachrichten."""
import base64
import email
import email.policy
import hashlib
import json
import os
import re
import shutil
import socket
import socketserver
import ssl
import subprocess
import sys
import tempfile
import threading
import unittest
from email.message import EmailMessage
from pathlib import Path

SKRIPT = Path(__file__).resolve().parents[1] / 'lib' / 'postabruf.py'
PDF = b'%PDF-1.4\n1 0 obj\n<< >>\nendobj\ntrailer\n<< >>\n%%EOF\n'
JPEG = b'\xff\xd8\xff\xe0' + b'x' * 40000


def nachricht(betreff: str, anhaenge: list, kopf: dict | None = None) -> bytes:
    m = EmailMessage()
    m['From'] = 'Dr. Erika Beispiel <erika.beispiel@example.org>'
    m['To'] = 'eingang@example.org'
    m['Subject'] = betreff
    m['Date'] = 'Fri, 11 Dec 2026 10:15:00 +0100'
    for k, v in (kopf or {}).items():
        m[k] = v
    m.set_content('Sehr geehrte Damen und Herren,\nanbei der Bericht.\n')
    for name, inhalt, typ in anhaenge:
        haupt, unter = typ.split('/')
        m.add_attachment(inhalt, maintype=haupt, subtype=unter, filename=name)
    return m.as_bytes().replace(b'\r\n', b'\n').replace(b'\n', b'\r\n')


MAX_DATEIEN_TEST = 10   # = MAX_DATEIEN in lib/postabruf.py (Test prüft das)


class Postfach:
    def __init__(self, nachrichten: dict):
        self.nachrichten = dict(nachrichten)   # kennung -> bytes
        self.nutzer = 'eingang@example.org'
        self.passwort = 'geheim-nur-im-test'
        self.gesehen_nutzer = ''
        # Störungen: Anmeldung „belegt“, Abmelden scheitert (nichts wird gelöscht), Nachricht wird verweigert bzw. die Verbindung bricht darin ab
        self.belegt, self.quit_fehler, self.verweigert, self.abbruch = '', False, set(), set()
        self.geholt: list = []


class Pop3(socketserver.StreamRequestHandler):
    def sende(self, text: str) -> None:
        self.wfile.write(text.encode('latin-1') + b'\r\n')

    def handle(self) -> None:
        box = self.server.box
        if self.server.tls:
            try:
                self.request = self.server.tls.wrap_socket(self.request, server_side=True)
            except (ssl.SSLError, OSError):
                return
            self.rfile, self.wfile = self.request.makefile('rb'), self.request.makefile('wb', 0)
        self.sende('+OK bereit')
        liste = list(box.nachrichten.items())
        weg, angemeldet, nutzer = set(), False, ''
        while True:
            zeile = self.rfile.readline()
            if not zeile:
                return
            teile = zeile.decode('latin-1').strip().split(' ', 1)
            befehl, rest = teile[0].upper(), teile[1] if len(teile) > 1 else ''
            if befehl == 'USER':
                nutzer = rest
                box.gesehen_nutzer = rest
                self.sende('+OK')
            elif befehl == 'PASS':
                if box.belegt:
                    self.sende('-ERR ' + box.belegt)
                    continue
                angemeldet = nutzer == box.nutzer and rest == box.passwort
                self.sende('+OK' if angemeldet else '-ERR abgelehnt')
            elif befehl == 'QUIT':
                if box.quit_fehler:
                    self.sende('-ERR Löschen gescheitert')
                    return
                for nr in weg:
                    box.nachrichten.pop(liste[nr - 1][0], None)
                self.sende('+OK')
                return
            elif not angemeldet:
                self.sende('-ERR erst anmelden')
            elif befehl == 'UIDL':
                self.sende('+OK')
                for nr, (uid, _) in enumerate(liste, 1):
                    self.sende(f'{nr} {uid}')
                self.sende('.')
            elif befehl == 'LIST':
                self.sende('+OK')
                for nr, (_, roh) in enumerate(liste, 1):
                    self.sende(f'{nr} {len(roh)}')
                self.sende('.')
            elif befehl == 'RETR':
                uid = liste[int(rest) - 1][0]
                box.geholt.append(uid)
                if uid in box.verweigert:
                    self.sende('-ERR gerade nicht')
                    continue
                self.sende('+OK')
                if uid in box.abbruch:
                    self.wfile.write(b'From: x@example.org\r\nSubj')
                    return
                for z in liste[int(rest) - 1][1].split(b'\r\n'):
                    self.wfile.write((b'.' + z if z.startswith(b'.') else z) + b'\r\n')
                self.sende('.')
            elif befehl == 'DELE':
                weg.add(int(rest))
                self.sende('+OK')
            else:
                self.sende('-ERR unbekannt')


class Imap(socketserver.StreamRequestHandler):
    def sende(self, roh: bytes) -> None:
        self.wfile.write(roh + b'\r\n')

    def handle(self) -> None:
        box = self.server.box
        self.sende(b'* OK bereit')
        geloescht = set()
        while True:
            zeile = self.rfile.readline()
            if not zeile:
                return
            marke, _, rest = zeile.decode('latin-1').strip().partition(' ')
            t = marke.encode()
            gross = rest.upper()
            uids = sorted(int(u) for u in box.nachrichten)
            if gross.startswith('CAPABILITY'):
                self.sende(b'* CAPABILITY IMAP4rev1')
                self.sende(t + b' OK fertig')
            elif gross.startswith('LOGIN'):
                ok = box.nutzer in rest and box.passwort in rest
                self.sende(t + (b' OK fertig' if ok else b' NO abgelehnt'))
            elif gross.startswith(('SELECT', 'EXAMINE')):
                if 'INBOX' not in gross:
                    self.sende(t + b' NO kein Ordner')
                    continue
                self.sende(f'* {len(uids)} EXISTS'.encode())
                self.sende(b'* OK [UIDVALIDITY 77] gilt')
                self.sende(t + b' OK [READ-WRITE] fertig')
            elif gross.startswith('UID SEARCH'):
                self.sende(b'* SEARCH ' + ' '.join(map(str, uids)).encode())
                self.sende(t + b' OK fertig')
            elif gross.startswith('UID STORE'):
                geloescht.add(rest.split()[2])
                self.sende(t + b' OK fertig')
            elif gross.startswith('EXPUNGE'):
                for u in geloescht:
                    box.nachrichten.pop(u, None)
                self.sende(t + b' OK fertig')
            elif gross.startswith('UID FETCH'):
                u = rest.split()[2]
                roh = box.nachrichten[u]
                if 'RFC822.SIZE' in gross:
                    self.sende(f'* 1 FETCH (UID {u} RFC822.SIZE {len(roh)})'.encode())
                else:
                    self.sende(f'* 1 FETCH (UID {u} BODY[] {{{len(roh)}}}'.encode())
                    self.wfile.write(roh)
                    self.sende(b')')
                self.sende(t + b' OK fertig')
            elif gross.startswith('LOGOUT'):
                self.sende(b'* BYE')
                self.sende(t + b' OK fertig')
                return
            else:
                self.sende(t + b' BAD')


class ImapOrdner(socketserver.StreamRequestHandler):
    """IMAP mit mehreren Ordnern (box.ordner: Name -> {uid: bytes}), LIST mit \\Junk, Suche nach Message-ID, UID MOVE (wenn box.move)."""
    def sende(self, roh: bytes) -> None:
        self.wfile.write(roh + b'\r\n')

    def handle(self) -> None:
        box = self.server.box
        self.sende(b'* OK bereit')
        gewaehlt = None
        while True:
            zeile = self.rfile.readline()
            if not zeile:
                return
            marke, _, rest = zeile.decode('latin-1').strip().partition(' ')
            t = marke.encode()
            gross = rest.upper()
            if gross.startswith('CAPABILITY'):
                self.sende(b'* CAPABILITY IMAP4rev1' + (b' MOVE' if box.move else b''))
                self.sende(t + b' OK fertig')
            elif gross.startswith('LOGIN'):
                self.sende(t + (b' OK fertig' if box.passwort in rest else b' NO abgelehnt'))
            elif gross.startswith('LIST'):
                for name in box.ordner:
                    merk = '\\HasNoChildren' + (' \\Junk' if name == box.junk else '')
                    self.sende(f'* LIST ({merk}) "/" "{name}"'.encode())
                self.sende(t + b' OK fertig')
            elif gross.startswith(('SELECT', 'EXAMINE')):
                name = re.search(r'"(.*)"', rest).group(1)
                if name not in box.ordner:
                    self.sende(t + b' NO kein Ordner')
                    continue
                gewaehlt = name
                self.sende(f'* {len(box.ordner[name])} EXISTS'.encode())
                self.sende(f'* OK [UIDVALIDITY {box.gueltig[name]}] gilt'.encode())
                self.sende(t + b' OK fertig')
            elif gross.startswith('UID SEARCH'):
                inhalt = box.ordner[gewaehlt]
                if 'MESSAGE-ID' in gross:
                    mid = re.search(r'"(<[^"]*>)"', rest).group(1).encode()
                    treffer = [u for u, roh in inhalt.items() if b'Message-ID: ' + mid in roh]
                elif gross.startswith('UID SEARCH UID'):
                    treffer = [u for u in inhalt if u == rest.split()[-1]]
                else:
                    treffer = list(inhalt)
                self.sende(b'* SEARCH ' + ' '.join(sorted(treffer, key=int)).encode())
                self.sende(t + b' OK fertig')
            elif gross.startswith(('UID MOVE', 'UID COPY')):
                teile = rest.split(None, 3)
                u, ziel = teile[2], re.search(r'"(.*)"', teile[3]).group(1)
                if ziel not in box.ordner or (gross.startswith('UID MOVE') and not box.move):
                    self.sende(t + b' NO nicht moeglich')
                    continue
                box.naechste += 1
                box.ordner[ziel][str(box.naechste)] = box.ordner[gewaehlt][u]
                if gross.startswith('UID MOVE'):
                    del box.ordner[gewaehlt][u]
                box.bewegt.append((gewaehlt, ziel))
                self.sende(t + b' OK fertig')
            elif gross.startswith('UID STORE'):
                box.weg.add((gewaehlt, rest.split()[2]))
                self.sende(t + b' OK fertig')
            elif gross.startswith('EXPUNGE'):
                for o, u in list(box.weg):
                    if o == gewaehlt:
                        box.ordner[o].pop(u, None)
                        box.weg.discard((o, u))
                self.sende(t + b' OK fertig')
            elif gross.startswith('UID FETCH'):
                u = rest.split()[2]
                roh = box.ordner[gewaehlt][u]
                if 'RFC822.SIZE' in gross:
                    self.sende(f'* 1 FETCH (UID {u} RFC822.SIZE {len(roh)})'.encode())
                else:
                    self.sende(f'* 1 FETCH (UID {u} BODY[] {{{len(roh)}}}'.encode())
                    self.wfile.write(roh)
                    self.sende(b')')
                self.sende(t + b' OK fertig')
            elif gross.startswith('LOGOUT'):
                self.sende(b'* BYE')
                self.sende(t + b' OK fertig')
                return
            else:
                self.sende(t + b' BAD')


class OrdnerBox:
    def __init__(self, junk: str, move: bool = True):
        self.passwort = 'geheim-nur-im-test'
        self.junk, self.move = junk, move
        self.ordner = {'INBOX': {}, 'Entw&APw-rfe': {}, junk: {}}
        self.gueltig = {'INBOX': 77, 'Entw&APw-rfe': 78, junk: 79}
        self.naechste, self.bewegt, self.weg = 100, [], set()


class Smtp(socketserver.StreamRequestHandler):
    """Nachgebautes KIM-Clientmodul zum Senden: nimmt eine Nachricht an und merkt sie in server.box (dict)."""

    def sende(self, text: str) -> None:
        self.wfile.write(text.encode('latin-1') + b'\r\n')

    def handle(self) -> None:
        box = self.server.box
        self.sende('220 clientmodul bereit')
        daten = False
        roh = b''
        while True:
            zeile = self.rfile.readline()
            if not zeile:
                return
            if daten:
                if zeile in (b'.\r\n', b'.\n'):
                    daten = False
                    box['nachricht'] = roh
                    box['zahl'] = box.get('zahl', 0) + 1
                    if box.get('ablehnen') == 'abbruch':      # angenommen, aber die Bestätigung kommt nie an
                        return
                    self.sende('250 angenommen')
                else:
                    roh += zeile
                continue
            befehl = zeile.decode('latin-1').strip()
            oben = befehl.upper()
            if oben.startswith('EHLO'):
                self.wfile.write(b'250-clientmodul\r\n250 AUTH PLAIN LOGIN\r\n')
            elif oben.startswith('AUTH PLAIN'):
                teile = base64.b64decode(befehl.split(' ', 2)[2]).split(b'\x00')
                box['nutzer'] = teile[1].decode()
                self.sende('535 abgelehnt' if box.get('ablehnen') == 'anmeldung' else '235 ok')
            elif oben.startswith('MAIL FROM'):
                box['von'] = befehl
                self.sende('250 ok')
            elif oben.startswith('RCPT TO'):
                box['an'] = befehl
                self.sende('550 unbekannt' if box.get('ablehnen') == 'empfaenger' else '250 ok')
            elif oben == 'DATA':
                daten = True
                self.sende('354 weiter')
            elif oben == 'QUIT':
                self.sende('221 bis bald')
                return
            else:
                self.sende('250 ok')


class Server(socketserver.ThreadingTCPServer):
    allow_reuse_address = True
    daemon_threads = True

    def handle_error(self, request, client_address) -> None:   # abgebrochene Verbindungen (abgelehntes Zertifikat) sind hier gewollt
        pass


class Echtheit(unittest.TestCase):
    def test_nur_die_angabe_des_eigenen_servers(self):
        sys.path.insert(0, str(SKRIPT.parent))
        import postabruf

        def echt(*angaben: str) -> str:
            m = EmailMessage(policy=email.policy.default)
            for a in angaben:
                m['Authentication-Results'] = a
            return postabruf.echtheit(m)
        self.assertEqual(echt(), '')
        self.assertEqual(echt('mx.example.org; spf=pass; dkim=pass'), 'ja')
        self.assertEqual(echt('mx.example.org; spf=fail'), 'nein')
        self.assertEqual(echt('mx.example.org; none', 'mx.example.net; dkim=pass'), '')          # weiter unten: nicht vom eigenen Server
        self.assertEqual(echt('mx.example.org; none', 'mx.example.org; dkim=pass'), '')
        self.assertEqual(echt('mx.example.org; dkim=fail', 'mx.example.net; dkim=pass'), 'nein')
        self.assertEqual(echt('mx.example.org; dkim=pass', 'mx.example.org; spf=fail'), 'nein')    # ein Server, zwei Angaben


class Abruf(unittest.TestCase):
    def setUp(self) -> None:
        self.ordner = tempfile.mkdtemp(prefix='dk-post-')
        self.server = []

    def tearDown(self) -> None:
        for s in self.server:
            s.shutdown()
            s.server_close()
        shutil.rmtree(self.ordner, ignore_errors=True)

    def starten(self, art, box: Postfach, tls=None) -> int:
        s = Server(('127.0.0.1', 0), art)
        s.box, s.tls = box, tls
        threading.Thread(target=s.serve_forever, daemon=True).start()
        self.server.append(s)
        return s.server_address[1]

    def rufen(self, auftrag: dict) -> dict:
        p = subprocess.run([sys.executable, '-I', '-B', str(SKRIPT)], input=json.dumps(auftrag).encode(), capture_output=True, timeout=60)
        self.assertNotIn(b'geheim-nur-im-test', p.stdout + p.stderr)
        return json.loads(p.stdout)

    def auftrag(self, port: int, **mehr) -> dict:
        return {'modus': 'abruf', 'protokoll': 'pop3', 'host': '127.0.0.1', 'port': port, 'sicher': 'ohne', 'abdruck': '', 'nutzer': 'eingang@example.org',
                'passwort': 'geheim-nur-im-test', 'ordner': 'INBOX', 'kennt': [], 'weg': [], 'ziel': self.ordner, 'max': 20, 'ohne_dienste': ['eAU'], **mehr}

    def test_earztbrief(self) -> None:
        cda = ('<?xml version="1.0" encoding="UTF-8"?><ClinicalDocument xmlns="urn:hl7-org:v3"><title>Arztbrief</title><effectiveTime value="20261210"/>'
               '<recordTarget><patientRole><patient><name><given>Max</given><family>Mustermann</family></name><birthTime value="19500201"/></patient></patientRole></recordTarget>'
               '<author><assignedAuthor><representedOrganization><name>Neurologische Praxis Beispielstadt</name></representedOrganization></assignedAuthor></author></ClinicalDocument>').encode()
        boese = cda.replace(b'<ClinicalDocument', b'<!DOCTYPE x [<!ENTITY a SYSTEM "file:///etc/hostname">]><ClinicalDocument')
        box = Postfach({'b1': nachricht('Arztbrief', [('arztbrief.pdf', PDF, 'application/pdf'), ('arztbrief.xml', cda, 'application/xml')], {'X-KIM-Dienstkennung': 'Arztbrief;VHitG-Versand;V1.2'}),
                        'b2': nachricht('Arztbrief', [('brief.pdf', PDF + b'%b2', 'application/pdf'), ('brief.xml', boese, 'application/xml')]),
                        'b3': nachricht('Anderes', [('x.pdf', PDF + b'%b3', 'application/pdf'), ('x.xml', b'<liste><eintrag/></liste>', 'application/xml')])})
        port = self.starten(Pop3, box)
        a = self.rufen(self.auftrag(port, kim=True))
        n = {x['kennung']: x for x in a['nachrichten']}
        self.assertEqual(n['b1']['brief'], {'absender': 'Neurologische Praxis Beispielstadt', 'datum': '2026-12-10', 'betreff': 'Arztbrief',
                                            'patient': {'vorname': 'Max', 'nachname': 'Mustermann', 'geburtsdatum': '1950-02-01'}})
        self.assertEqual([(d['name'], d['beiwerk']) for d in n['b1']['dateien']], [('arztbrief.pdf', False), ('arztbrief.xml', True)])
        self.assertNotIn('brief', n['b2'])   # Dateien mit DOCTYPE oder ENTITY werden nie gelesen
        self.assertNotIn('brief', n['b3'])
        # Ohne KIM (gewöhnliche E-Mail) wird die Datei nicht ausgewertet.
        b = self.rufen(self.auftrag(port))
        self.assertNotIn('brief', b['nachrichten'][0])

    def test_messdaten_nur_genannter_absender(self) -> None:
        """CSV wird nur für die vom Modul QM genannten Adressen geöffnet; für alle anderen bleibt jede Nachricht genau wie bisher."""
        quelle = SKRIPT.read_text(encoding='utf-8')
        grenze = int(re.search(r'^MESSDATEN_MAX = (\d+)', quelle, re.M).group(1))
        php = (SKRIPT.parents[1] / 'src/Messdaten.php').read_text(encoding='utf-8')
        self.assertEqual(int(re.search(r'MAX = ([\d_]+);', php).group(1).replace('_', '')), grenze)
        csv = 'Datum;Fühler °C\r\n11.12.2026 10:00;5,1\r\n'.encode('cp1252')
        geraet = 'bericht@example.org'
        echt = {'Authentication-Results': 'mx.example.org; spf=pass; dkim=pass'}

        def von(roh: bytes) -> bytes:
            return roh.replace(b'Dr. Erika Beispiel <erika.beispiel@example.org>', b'Messportal <Bericht@Example.org>')
        box = Postfach({
            'm1': von(nachricht('Export', [('werte.csv', csv, 'text/csv'), ('bericht.pdf', PDF, 'application/pdf'), ('logo.jpg', JPEG, 'image/jpeg')], echt)),
            'm2': von(nachricht('Export', [('Werte.CSV', csv, 'application/octet-stream')])),
            'm3': von(nachricht('Warnung', [])),
            'm4': von(nachricht('Export', [('gross.csv', b'1;2\r\n' * (grenze // 5 + 10), 'text/csv')])),
            'm5': von(nachricht('Export', [('werte.xlsx', b'PK\x03\x04' + b'x' * 100, 'application/octet-stream')])),
            'f1': nachricht('Fremde Werte', [('werte.csv', csv, 'text/csv'), ('brief.pdf', PDF + b'%f1', 'application/pdf')]),
            'f2': nachricht('Fremde Werte', [('werte.csv', csv, 'text/csv')]),
        })
        port = self.starten(Pop3, box)
        n = {x['kennung']: x for x in self.rufen(self.auftrag(port, messdaten=[geraet]))['nachrichten']}
        w = n['m1']['messdaten']
        self.assertEqual((n['m1']['stand'], n['m1']['dateien'], [d['name'] for d in w['dateien']], w['echt']), ('ok', [], ['werte.csv', 'bericht.pdf'], 'ja'))
        self.assertEqual([d['datei'][-4:] for d in w['dateien']], ['.csv', '.pdf'])
        self.assertEqual((Path(self.ordner) / w['dateien'][0]['datei']).read_bytes(), csv)
        self.assertEqual(os.stat(Path(self.ordner) / w['dateien'][0]['datei']).st_mode & 0o777, 0o600)
        self.assertEqual([d['name'] for d in n['m2']['messdaten']['dateien']], ['Werte.CSV'])
        self.assertEqual(n['m2']['messdaten']['echt'], '')
        self.assertNotIn('messdaten', n['m3'])   # nur Text: wie jede andere Nachricht
        self.assertEqual((n['m4']['messdaten']['dateien'], n['m4']['messdaten']['zu_gross']), ([], ['gross.csv']))
        self.assertEqual((n['m5']['messdaten']['dateien'], n['m5']['messdaten']['andere']), ([], ['werte.xlsx']))
        self.assertEqual((n['f1']['stand'], [d['name'] for d in n['f1']['dateien']], 'messdaten' in n['f1']), ('ok', ['brief.pdf'], False))
        self.assertEqual((n['f2']['stand'], n['f2']['dateien'], 'messdaten' in n['f2']), ('leer', [], False))
        # Ohne genannte Absender kommt genau dasselbe heraus wie bisher (mit und ohne Text für Anliegen)
        for mit_text in (False, True):
            a = {x['kennung']: x for x in self.rufen(self.auftrag(port, mit_text=mit_text))['nachrichten']}
            self.assertFalse(any('messdaten' in x for x in a.values()))
            self.assertEqual([d['name'] for d in a['m1']['dateien']], ['bericht.pdf', 'logo.jpg'])
        # Mit Anliegen im Telefon gehen die Dateien des Geräts trotzdem an QM, seine reine Textnachricht wird ein Anliegen
        a = {x['kennung']: x for x in self.rufen(self.auftrag(port, mit_text=True, messdaten=[geraet]))['nachrichten']}
        self.assertTrue('messdaten' in a['m1'] and 'text' not in a['m1'] and 'anbei der Bericht' in a['m3']['text'])
        # Ein nicht bestätigter Absender ist gekennzeichnet (QM fragt dann nach)
        box.nachrichten = {'x1': von(nachricht('Export', [('werte.csv', csv, 'text/csv')], {'Authentication-Results': 'mx.example.org; spf=fail'}))}
        self.assertEqual(self.rufen(self.auftrag(port, messdaten=[geraet]))['nachrichten'][0]['messdaten']['echt'], 'nein')

    def test_zu_viele_anhaenge(self) -> None:
        # Mehr Anhänge als MAX_DATEIEN: die ersten werden übernommen, die Nachricht gilt als „teil“ (nie löschen, Hinweis an die Praxis).
        quelle = SKRIPT.read_text(encoding='utf-8')
        self.assertIn(f'MAX_DATEIEN = {MAX_DATEIEN_TEST}\n', quelle)
        anhaenge = [(f'teil{i}.pdf', PDF + b'%' + str(i).encode(), 'application/pdf') for i in range(MAX_DATEIEN_TEST + 2)]
        box = Postfach({'v1': nachricht('Befundpaket', anhaenge), 'v2': nachricht('Zwei', anhaenge[:2])})
        port = self.starten(Pop3, box)
        a = self.rufen(self.auftrag(port))
        n = {x['kennung']: x for x in a['nachrichten']}
        self.assertEqual((n['v1']['stand'], n['v1']['ausgelassen'], len(n['v1']['dateien'])), ('teil', 2, MAX_DATEIEN_TEST))
        self.assertEqual((n['v2']['stand'], len(n['v2']['dateien'])), ('ok', 2))
        self.assertNotIn('ausgelassen', n['v2'])

    def test_pop3(self) -> None:
        box = Postfach({
            'a1': nachricht('Entlassbrief', [('brief.pdf', PDF, 'application/pdf'), ('logo.png', b'\x89PNG\r\n\x1a\n' + b'k' * 500, 'image/png'), ('foto.jpg', JPEG, 'image/jpeg')]),
            'a2': nachricht('Nur Text', []),
            'a3': nachricht('Rückmeldung', [('au.pdf', PDF, 'application/pdf')], {'X-KIM-Dienstkennung': 'eAU;Rueckmeldung;V1.0'}),
            'a4': nachricht('Nicht entschlüsselt', [], {'X-KIM-DecryptionResult': '04'}),
            'a5': nachricht('Arztbrief', [('arztbrief.pdf', PDF + b'%zwei', 'application/pdf')], {'X-KIM-Dienstkennung': 'Arztbrief;VHitG-Versand;V1.2', 'X-KIM-DecryptionResult': '00'}),
        })
        port = self.starten(Pop3, box)
        a = self.rufen(self.auftrag(port, kim=True))
        self.assertTrue(a['ok'], a)
        self.assertEqual(a['alle'], ['a1', 'a2', 'a3', 'a4', 'a5'])
        stand = {n['kennung']: n['stand'] for n in a['nachrichten']}
        self.assertEqual(stand, {'a1': 'ok', 'a2': 'leer', 'a3': 'dienst', 'a4': 'warten', 'a5': 'ok'})
        eins = a['nachrichten'][0]
        self.assertEqual(eins['von'], 'erika.beispiel@example.org')
        self.assertEqual(eins['betreff'], 'Entlassbrief')
        self.assertGreater(eins['zeit'], 1_700_000_000)
        self.assertEqual([d['name'] for d in eins['dateien']], ['brief.pdf', 'logo.png', 'foto.jpg'])   # KIM: auch ein kleines angehängtes Bild
        for d in eins['dateien']:
            self.assertRegex(d['datei'], r'^[0-9a-f]{16}\.(pdf|jpg|png)$')
            self.assertEqual(os.stat(os.path.join(self.ordner, d['datei'])).st_mode & 0o777, 0o600)
        self.assertEqual(Path(self.ordner, eins['dateien'][0]['datei']).read_bytes(), PDF)
        self.assertEqual(a['nachrichten'][4]['dienst'], 'Arztbrief;VHitG-Versand;V1.2')
        self.assertEqual(len(box.nachrichten), 5)   # nichts gelöscht
        # Bekanntes bleibt liegen, „weg“ wird gelöscht – sonst nichts.
        b = self.rufen(self.auftrag(port, kennt=['a1', 'a2', 'a3', 'a4', 'a5'], weg=['a1']))
        self.assertEqual((b['nachrichten'], b['geloescht']), ([], ['a1']))
        self.assertEqual(sorted(box.nachrichten), ['a2', 'a3', 'a4', 'a5'])
        # Liste und Test holen nichts ab.
        c = self.rufen(self.auftrag(port, modus='liste'))
        self.assertEqual((c['alle'], c['nachrichten']), (['a2', 'a3', 'a4', 'a5'], []))

    def test_kim_nur_befunde(self) -> None:
        ldt = b'01380008220\r\n014810000123\r\n'
        box = Postfach({
            'k1': nachricht('Befund', [('befund.pdf', PDF, 'application/pdf')], {'X-KIM-Dienstkennung': 'KIM-Mail;Default;V1.0'}),
            'k2': nachricht('Ohne Kennung', [('befund.pdf', PDF + b'%k2', 'application/pdf')]),
            'k3': nachricht('DMP', [('quittung.pdf', PDF + b'%k3', 'application/pdf')], {'X-KIM-Dienstkennung': 'DMP;Rueckmeldung;V1.0'}),
            'k4': nachricht('Labor', [('befund.pdf', PDF + b'%k4', 'application/pdf'), ('daten.ldt', ldt, 'application/octet-stream')], {'X-KIM-Dienstkennung': 'KIM-Mail;Default;V1.0'}),
            'k5': nachricht('Labor ohne Namen', [('befund.pdf', PDF + b'%k5', 'application/pdf'), ('anhang', ldt, 'text/plain')]),
            'k6': nachricht('Arztbrief', [('brief.pdf', PDF + b'%k6', 'application/pdf')], {'X-KIM-Dienstkennung': 'Arztbrief;VHitG-Versand;V1.2'}),
        })
        port = self.starten(Pop3, box)
        a = self.rufen(self.auftrag(port, kim=True, nur_dienste=['Arztbrief', 'eArztbrief', 'KIM-Mail']))
        stand = {n['kennung']: n['stand'] for n in a['nachrichten']}
        self.assertEqual(stand, {'k1': 'ok', 'k2': 'ok', 'k3': 'dienst', 'k4': 'dienst', 'k5': 'dienst', 'k6': 'ok'})
        self.assertEqual(len(os.listdir(self.ordner)), 3)   # nur die Befunde liegen als Dateien bereit
        # Gewöhnliche E-Mail: keine Prüfung auf Dienste oder Labordaten
        b = self.rufen(self.auftrag(port, kennt=['k1', 'k2', 'k3', 'k5', 'k6']))
        self.assertEqual([(n['kennung'], n['stand']) for n in b['nachrichten']], [('k4', 'ok')])

    KIM = {'kim': True, 'ohne_dienste': ['eAU', 'Arztbrief;Eingangsbest', 'KIM-Mail;Abwesen'], 'nur_dienste': ['Arztbrief', 'eArztbrief', 'KIM-Mail'],
           'sichere_dienste': ['Arztbrief;VHitG', 'eArztbrief;VHitG', 'KIM-Mail;Default']}

    def test_kim_meldungen_sind_kein_befund(self) -> None:
        """Fehlermeldungen des Clientmoduls, Berichte, Nichtentschlüsseltes und Eingangsbestätigungen: nie übernehmen, auch nicht mit angehängter PDF."""
        pdf = [('befund.pdf', PDF, 'application/pdf')]
        default = {'X-KIM-Dienstkennung': 'KIM-Mail;Default;V1.0'}

        def bericht(art: str, status: str = '') -> bytes:
            return (f'From: MAILER-DAEMON@kim.example.org\r\nSubject: Bericht\r\nMIME-Version: 1.0\r\nContent-Type: multipart/report; report-type={art}; boundary="g"\r\n\r\n'
                    f'--g\r\nContent-Type: text/plain\r\n\r\nBericht\r\n--g\r\nContent-Type: message/delivery-status\r\n\r\nReporting-MTA: dns; x\r\n\r\n{status}\r\n'
                    '--g\r\nContent-Type: message/rfc822\r\n\r\n').encode() + nachricht('Eigene', pdf) + b'\r\n--g--\r\n'
        box = Postfach({
            'f1': nachricht('Fehler', pdf, {**default, 'X-KIM-Fehlermeldung': '4003'}),
            'f2': nachricht('Fehler ohne Wert', pdf, {'X-KIM-Fehlermeldung': ''}),
            'f3': bericht('delivery-status', 'Final-Recipient: rfc822; weg@heim.kim.telematik\r\nAction: failed\r\nStatus: 5.1.1'),
            'f4': bericht('delivery-status', 'Action: delayed\r\nStatus: 4.4.1'),
            'f5': bericht('disposition-notification'),
            'e1': nachricht('Nicht entschlüsselt', pdf, {**default, 'X-KIM-DecryptionResult': '04'}),
            'd1': nachricht('Eingang', pdf, {'X-KIM-Dienstkennung': 'Arztbrief; Eingangsbestätigung;V1.2'}),
            'd2': nachricht('Abwesend', pdf, {'X-KIM-Dienstkennung': 'KIM-Mail;Abwesend;V1.0'}),
            'd3': nachricht('Unbekannte Art', pdf, {'X-KIM-Dienstkennung': 'Arztbrief;Neues;V2.0'}),
            'd4': nachricht('Automatisch', pdf, {**default, 'Auto-Submitted': 'auto-replied'}),
            'g1': nachricht('Gut', pdf, {**default, 'X-KIM-DecryptionResult': '00', 'X-KIM-IntegrityCheckResult': '01'}),
            'g2': nachricht('Automatisch erzeugter Befund', pdf, {**default, 'Auto-Submitted': 'auto-generated'}),
        })
        # doppelte Kopfzeile mit verschiedenen Werten: gilt als Fehler
        box.nachrichten['e2'] = b'X-KIM-DecryptionResult: 04\r\n' + box.nachrichten['g1']
        box.nachrichten['s1'] = b'X-KIM-IntegrityCheckResult: 02\r\n' + box.nachrichten['g1']
        port = self.starten(Pop3, box)
        n = {x['kennung']: x for x in self.rufen(self.auftrag(port, **self.KIM))['nachrichten']}
        self.assertEqual({k: x['stand'] for k, x in n.items()}, {'f1': 'fehler', 'f2': 'fehler', 'f3': 'fehler', 'f4': 'leer', 'f5': 'leer', 'e1': 'warten', 'e2': 'warten',
                                                                'd1': 'dienst', 'd2': 'dienst', 'd3': 'ok', 'd4': 'ok', 'g1': 'ok', 'g2': 'ok', 's1': 'ok'})
        self.assertEqual({k: x['bleibt'] for k, x in n.items() if x.get('bleibt')}, {'d3': ['dienst'], 'd4': ['antwort'], 's1': ['signatur']})
        self.assertEqual({k for k, x in n.items() if x['dateien']}, {'d3', 'd4', 'g1', 'g2', 's1'})
        # eigene Nachricht: Die Fehlermeldung des Clientmoduls wird ihr zugeordnet, auch wenn sie kein genormter Bericht ist
        eigen = '<176.0a1b@beispiel.kim.telematik>'
        box.nachrichten = {'u1': nachricht('Fehler', [('original.txt', f'Message-ID: {eigen}'.encode(), 'application/octet-stream')], {'X-KIM-Fehlermeldung': 'X99'})}
        u = self.rufen(self.auftrag(port, **self.KIM, gesendet=[eigen]))['nachrichten'][0]
        self.assertEqual((u['unzustellbar'], u['fremd']), ({'kennung': eigen, 'an': '', 'code': ''}, False))

    def test_rest_verhindert_das_loeschen(self) -> None:
        """KIM: jeder Anhang kommt mit. Was niemand öffnen kann, steht in „rest“. Bei E-Mails steht dort alles außer PDF und Bildern."""
        pdf = ('befund.pdf', PDF, 'application/pdf')
        docx = ('bericht.docx', b'PK\x03\x04' + b'x' * 50, 'application/octet-stream')
        box = Postfach({
            'x1': nachricht('eEB', [pdf, ('eeb.xml', b'<Bundle xmlns="http://hl7.org/fhir"/>', 'application/xml')]),
            'x2': nachricht('Signiert', [pdf, ('befund.pdf.p7s', b'\x30\x82sig', 'application/pkcs7-signature')]),
            'x3': nachricht('Word', [pdf, docx]),
            'x4': nachricht('Nur TIFF', [('scan.tif', b'II*\x00' + b'y' * 50, 'image/tiff')]),
            'x5': nachricht('Kleines Bild', [pdf, ('klein.png', b'\x89PNG\r\n\x1a\n' + b'k' * 500, 'image/png')]),
            'x6': nachricht('Nur PDF', [pdf]),
            'x8': nachricht('Verschlüsselt', [pdf, ('geheim.p7m', b'0\x82xx', 'application/pkcs7-mime')]),
        })
        lang = EmailMessage()
        lang['From'], lang['Subject'] = 'erika.beispiel@example.org', 'Lang'
        lang.set_content('Zeile mit Text.\n' * 2000)
        lang.add_attachment(PDF, maintype='application', subtype='pdf', filename='a.pdf')
        box.nachrichten['x7'] = lang.as_bytes()
        port = self.starten(Pop3, box)
        n = {x['kennung']: x for x in self.rufen(self.auftrag(port, **self.KIM))['nachrichten']}
        self.assertEqual({k: (x['stand'], x.get('rest'), x.get('bleibt')) for k, x in n.items()}, {
            'x1': ('ok', None, ['daten']), 'x2': ('ok', None, None), 'x3': ('ok', None, None), 'x4': ('ok', None, None), 'x5': ('ok', None, None), 'x6': ('ok', None, None),
            'x7': ('ok', None, None), 'x8': ('teil', ['geheim.p7m'], ['rest'])})
        self.assertEqual({k: [(d['name'], d['datei'][-3:], d['beiwerk']) for d in x['dateien']] for k, x in n.items()}, {
            'x1': [('befund.pdf', 'pdf', False), ('eeb.xml', 'bin', True)], 'x2': [('befund.pdf', 'pdf', False), ('befund.pdf.p7s', 'bin', True)],
            'x3': [('befund.pdf', 'pdf', False), ('bericht.docx', 'bin', False)], 'x4': [('scan.tif', 'bin', False)],
            'x5': [('befund.pdf', 'pdf', False), ('klein.png', 'png', False)],
            'x6': [('befund.pdf', 'pdf', False)], 'x7': [('a.pdf', 'pdf', False), ('Text der Nachricht.txt', 'bin', False)], 'x8': [('befund.pdf', 'pdf', False)]})
        self.assertEqual(n['x3']['dateien'][1]['typ'], 'application/octet-stream')
        self.assertEqual(n['x6']['nachricht'], 'Sehr geehrte Damen und Herren,\nanbei der Bericht.')
        # gewöhnliche E-Mail: kein Alarm, aber ebenso gekennzeichnet
        n = {x['kennung']: x for x in self.rufen(self.auftrag(port))['nachrichten']}
        self.assertEqual((n['x3']['stand'], n['x3']['bleibt'], n['x4']['stand']), ('ok', ['rest'], 'leer'))

    def test_kim_alle_anhaenge(self) -> None:
        def cda(nachname: str) -> bytes:
            return ('<?xml version="1.0"?><ClinicalDocument xmlns="urn:hl7-org:v3"><title>Arztbrief</title><recordTarget><patientRole><patient><name>'
                    '<given>Max</given><family>' + nachname + '</family></name></patient></patientRole></recordTarget></ClinicalDocument>').encode()
        pdf = ('befund.pdf', PDF, 'application/pdf')
        p7s, ics = ('a.p7s', b'0\x82sig', 'application/pkcs7-signature'), ('termin.ics', b'BEGIN:VCALENDAR', 'text/calendar')
        weiter = EmailMessage()
        weiter['From'], weiter['Subject'] = 'erika.beispiel@example.org', 'WG'
        weiter.set_content('Erster Text.')
        innen = email.message_from_bytes(nachricht('Innen', [('innen.pdf', PDF + b'%i', 'application/pdf')]), policy=email.policy.default)
        weiter.add_attachment(innen)
        seite = EmailMessage()
        seite['From'], seite['Subject'] = 'erika.beispiel@example.org', 'HTML'
        seite.set_content('<p>Guten Tag</p><img src="cid:logo@x">', subtype='html')
        seite.add_related(b'\x89PNG\r\n\x1a\n' + b'l' * 300, maintype='image', subtype='png', cid='<logo@x>')
        seite.make_mixed()
        seite.add_attachment(b'\x89PNG\r\n\x1a\n' + b'k' * 300, maintype='image', subtype='png', filename='ekg.png')
        box = Postfach({
            'nur_cda': nachricht('Brief', [('brief.xml', cda('Mustermann'), 'application/xml')]),
            'zwei_cda': nachricht('Briefe', [('eins.pdf', PDF, 'application/pdf'), ('eins.xml', cda('Mustermann'), 'application/xml'),
                                              ('zwei.xml', cda('Beispiel'), 'application/xml')]),
            'signatur': nachricht('Nur unterschrieben', [p7s]), 'termin': nachricht('Nur Beiwerk', [p7s, ics]),
            'weiter': weiter.as_bytes(), 'html': seite.as_bytes(),
            'viele': nachricht('Viele', [(f't{i}.pdf', PDF + b'%' + str(i).encode(), 'application/pdf') for i in range(41)]),
            'zehn': nachricht('Zwölf', [pdf] + [(f't{i}.zip', b'PK' + str(i).encode(), 'application/zip') for i in range(11)]),
        })
        port = self.starten(Pop3, box)
        n = {x['kennung']: x for x in self.rufen(self.auftrag(port, **self.KIM))['nachrichten']}

        def dateien(k: str) -> list:
            return [(d['name'], d['beiwerk']) for d in n[k]['dateien']]
        self.assertEqual((n['nur_cda']['stand'], dateien('nur_cda'), n['nur_cda']['brief']['patient']['nachname']), ('ok', [('brief.xml', False)], 'Mustermann'))
        # zwei Briefe, eine PDF: der zweite ist ein eigenes Dokument; die Angaben gelten für keinen, denn sie nennen verschiedene Patienten
        self.assertEqual((dateien('zwei_cda'), 'brief' in n['zwei_cda']), ([('eins.pdf', False), ('eins.xml', True), ('zwei.xml', False)], False))
        self.assertEqual((n['signatur']['stand'], dateien('signatur')), ('leer', []))
        self.assertEqual((n['termin']['stand'], dateien('termin')), ('ok', [('a.p7s', True), ('termin.ics', False)]))
        self.assertEqual((n['weiter']['stand'], dateien('weiter')), ('ok', [('Weitergeleitete Nachricht.eml', True), ('innen.pdf', False)]))
        self.assertTrue(n['weiter']['nachricht'].startswith('Erster Text.') and 'anbei der Bericht' in n['weiter']['nachricht'])
        self.assertEqual((n['html']['stand'], dateien('html'), n['html']['nachricht']), ('ok', [('ekg.png', False)], 'Guten Tag'))
        self.assertEqual((n['viele']['stand'], n['viele']['ausgelassen'], len(n['viele']['dateien'])), ('teil', 1, 40))
        self.assertEqual((n['zehn']['stand'], len(n['zehn']['dateien'])), ('ok', 12))

    def test_kim_nichts_still_verlieren(self) -> None:
        def roh(text_kopf: bytes, text: bytes, anhang: bytes = base64.b64encode(PDF), ende: bytes = b'--g--\r\n', mehr: bytes = b'') -> bytes:
            return (b'From: erika.beispiel@example.org\r\nSubject: Befund\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=g\r\n\r\n--g\r\n'
                    + text_kopf + b'\r\n\r\n' + text
                    + b'\r\n--g\r\nContent-Type: application/pdf; name=a.pdf\r\nContent-Disposition: attachment; filename=a.pdf\r\nContent-Transfer-Encoding: base64\r\n\r\n'
                    + anhang + b'\r\n' + mehr + ende)
        klar, seite = b'Content-Type: text/plain; charset=utf-8', b'Content-Type: text/html; charset=utf-8'

        def teil(inhalt: bytes) -> bytes:
            return b'--g\r\nContent-Type: image/jpeg\r\nContent-Disposition: attachment; filename=befund.jpg\r\nContent-Transfer-Encoding: base64\r\n\r\n' + inhalt + b'\r\n'

        def beides(einfach: str, html: str) -> bytes:
            return ('\r\n--a\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n' + einfach
                    + '\r\n--a\r\nContent-Type: text/html; charset=utf-8\r\n\r\n' + html + '\r\n--a--\r\n').encode()
        alt = b'Content-Type: multipart/alternative; boundary=a'
        box = Postfach({
            'gut': roh(klar, b'Anbei.', anhang=base64.b64encode(PDF)[:60] + b' \r\n' + base64.b64encode(PDF)[60:]),      # Leerzeichen am Zeilenende schadet nicht
            'leer': roh(klar, b'Anbei.', mehr=teil(b'')), 'muell': roh(klar, b'Anbei.', mehr=teil(b'!!!!')),
            'kurz': roh(klar, b'Anbei.', mehr=teil(base64.b64encode(JPEG)[:4001])), 'ohne_ende': roh(klar, b'Anbei.', ende=b''),
            'kopf': roh(seite, b'<html><head><title>x</title><body><p>Bitte Marcumar sofort absetzen</p>'),
            'nichts': roh(seite, b'<html><head><p>Bitte Marcumar sofort absetzen</p>'), 'htmlleer': roh(seite, b'<html><body><style>p { x: y }</style>&nbsp;</body></html>'),
            'platzhalter': roh(alt, beides('Ihr Programm kann kein HTML anzeigen.', '<p>Marcumar absetzen</p>')),
            'doppelt': roh(alt, beides('Guten Tag, anbei der Befund von heute.', '<p>Guten Tag,</p><p>anbei der <b>Befund</b> von heute.</p>')),
            'latin': roh(b'Content-Type: text/plain', 'Dosis 50 µg täglich'.encode('latin-1')),
            'satz': roh(b'Content-Type: text/plain; charset=x-unbekannt', 'Dosis 50 µg täglich'.encode('latin-1')),
            'falsch': roh(klar, 'Dosis 50 µg täglich'.encode('latin-1')), 'utf8': roh(b'Content-Type: text/plain', 'Dosis 50 µg täglich'.encode()),
        })
        n = {x['kennung']: x for x in self.rufen(self.auftrag(self.starten(Pop3, box), **self.KIM))['nachrichten']}
        self.assertEqual({k: (n[k]['stand'], n[k].get('rest', [])) for k in ('gut', 'leer', 'muell', 'kurz', 'ohne_ende')},
                         {'gut': ('ok', []), 'leer': ('teil', ['befund.jpg']),
                          'muell': ('teil', ['befund.jpg']), 'kurz': ('teil', ['befund.jpg']), 'ohne_ende': ('teil', ['Ende der Nachricht'])})
        self.assertEqual(n['kopf']['nachricht'], 'Bitte Marcumar sofort absetzen')
        self.assertEqual((n['nichts']['bleibt'], n['htmlleer'].get('bleibt')), (['text'], None))
        self.assertIn('Marcumar absetzen', n['platzhalter']['nachricht'])
        self.assertEqual(n['doppelt']['nachricht'], 'Guten Tag, anbei der Befund von heute.')
        for k in ('latin', 'satz', 'falsch', 'utf8'):
            self.assertEqual((n[k]['nachricht'], n[k].get('bleibt')), ('Dosis 50 µg täglich', None), k)

    def test_belegt_ist_keine_falsche_anmeldung(self) -> None:
        box = Postfach({})
        port = self.starten(Pop3, box)
        for wort in ('[IN-USE] Postfach gesperrt', 'maildrop already locked', '[LOGIN-DELAY] zu oft'):
            box.belegt = wort
            a = self.rufen(self.auftrag(port))
            self.assertEqual((a['ok'], a.get('belegt')), (False, True), wort)
            self.assertIn('gerade belegt', a['fehler'])
        for wort in ('[AUTH] falsches Passwort', 'Konto gesperrt'):
            box.belegt = wort
            a = self.rufen(self.auftrag(port))
            self.assertNotIn('belegt', a)
            self.assertIn('Anmeldung', a['fehler'])

    def test_geloescht_erst_nach_dem_abmelden(self) -> None:
        box = Postfach({'a': nachricht('A', []), 'b': nachricht('B', [])})
        box.quit_fehler = True
        port = self.starten(Pop3, box)
        a = self.rufen(self.auftrag(port, kennt=['a', 'b'], weg=['a']))
        self.assertEqual((a['ok'], a['geloescht'], sorted(box.nachrichten)), (True, [], ['a', 'b']))
        box.quit_fehler = False
        self.assertEqual(self.rufen(self.auftrag(port, kennt=['a', 'b'], weg=['a']))['geloescht'], ['a'])

    def test_zeilen_und_einzelne_stoerung(self) -> None:
        """Jede Nachricht kommt sofort als eigene Zeile; an einer gescheiterten sieht man, welche es war, und sie hält die übrigen nicht auf."""
        def zeilen(**mehr) -> tuple[list, list, dict]:
            p = subprocess.run([sys.executable, '-I', '-B', str(SKRIPT)], input=json.dumps(self.auftrag(port, zeilen=True, **mehr)), capture_output=True, text=True, timeout=60)
            self.assertEqual(p.stderr, '')
            z = [json.loads(x) for x in p.stdout.splitlines()]
            return [x['beginnt'] for x in z if 'beginnt' in x], [x['nachricht']['kennung'] for x in z if 'nachricht' in x], z[-1]
        box = Postfach({k: nachricht(k, []) for k in ('a', 'b', 'c')})
        port = self.starten(Pop3, box)
        box.verweigert = {'a'}
        begonnen, da, ende = zeilen()
        self.assertEqual((begonnen, da, ende['ok'], ende['nachrichten'], ende['alle']), (['a', 'b', 'c'], ['b', 'c'], True, [], ['a', 'b', 'c']))
        box.verweigert, box.abbruch = set(), {'b'}
        begonnen, da, ende = zeilen()
        self.assertEqual((begonnen, da, ende['ok']), (['a', 'b'], ['a'], False))
        begonnen, da, ende = zeilen(zuletzt=['b'])
        self.assertEqual((begonnen, da), (['a', 'c', 'b'], ['a', 'c']))
        box.abbruch = set()
        self.assertEqual(zeilen(frist=0.000001)[1], ['a'])          # Zeit um: nach der ersten Nachricht ist Schluss, der Rest folgt beim nächsten Abruf

    def test_kim_benutzername_und_falsches_passwort(self) -> None:
        box = Postfach({})
        box.nutzer = 'praxis.beispiel@kv.dox.kim.telematik#mail.kv.dox.kim.telematik:995#Mandant1#Praxisherz#Platz1'
        port = self.starten(Pop3, box)
        a = self.rufen(self.auftrag(port, modus='test', nutzer=box.nutzer, kim=True))
        self.assertTrue(a['ok'], a)
        self.assertEqual(box.gesehen_nutzer, box.nutzer)
        b = self.rufen(self.auftrag(port, modus='test', nutzer=box.nutzer, passwort='falsch', kim=True))
        self.assertFalse(b['ok'])
        self.assertIn('Anmeldung', b['fehler'])
        self.assertIn('Mandant', b['fehler'])
        box.passwort = ''   # KIM-Konto ohne Passwort (bei kv.dox freiwillig)
        c = self.rufen(self.auftrag(port, modus='test', nutzer=box.nutzer, passwort='', kim=True))
        self.assertTrue(c['ok'], c)

    def test_imap(self) -> None:
        box = Postfach({'4': nachricht('Befund', [('befund.pdf', PDF, 'application/pdf')]), '7': nachricht('Ohne Anhang', [])})
        port = self.starten(Imap, box)
        a = self.rufen(self.auftrag(port, protokoll='imap'))
        self.assertTrue(a['ok'], a)
        self.assertEqual(a['alle'], ['77.4', '77.7'])
        self.assertEqual([(n['kennung'], n['stand']) for n in a['nachrichten']], [('77.4', 'ok'), ('77.7', 'leer')])
        self.assertEqual(Path(self.ordner, a['nachrichten'][0]['dateien'][0]['datei']).read_bytes(), PDF)
        self.assertEqual(len(box.nachrichten), 2)
        b = self.rufen(self.auftrag(port, protokoll='imap', kennt=['77.4', '77.7'], weg=['77.4']))
        self.assertEqual((b['nachrichten'], b['geloescht']), ([], ['77.4']))
        self.assertEqual(list(box.nachrichten), ['7'])
        c = self.rufen(self.auftrag(port, protokoll='imap', ordner='Gibtsnicht'))
        self.assertFalse(c['ok'])

    def test_unverschluesselt_nur_im_praxisnetz(self) -> None:
        a = self.rufen(self.auftrag(995, host='8.8.8.8', modus='test'))
        self.assertFalse(a['ok'])
        self.assertIn('Praxisnetz', a['fehler'])

    def test_nicht_erreichbar(self) -> None:
        s = socket.socket()
        s.bind(('127.0.0.1', 0))
        port = s.getsockname()[1]
        s.close()
        a = self.rufen(self.auftrag(port, modus='test'))
        self.assertFalse(a['ok'])
        self.assertIn('nicht erreichbar', a['fehler'])

    @unittest.skipUnless(shutil.which('openssl'), 'openssl fehlt')
    def test_zertifikat_merken(self) -> None:
        cert, key = os.path.join(self.ordner, 'c.pem'), os.path.join(self.ordner, 'k.pem')
        subprocess.run(['openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '2', '-subj', '/CN=clientmodul.example.org', '-keyout', key, '-out', cert],
                       check=True, capture_output=True)
        ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        ctx.load_cert_chain(cert, key)
        der = ssl.PEM_cert_to_DER_cert(re.search(r'-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----', Path(cert).read_text(), re.S).group(0))
        abdruck = hashlib.sha256(der).hexdigest()
        box = Postfach({'k1': nachricht('Brief', [('b.pdf', PDF, 'application/pdf')])})
        port = self.starten(Pop3, box, ctx)
        os.remove(key)
        os.remove(cert)
        # Unbekanntes Zertifikat: nichts abholen, Abdruck melden.
        a = self.rufen(self.auftrag(port, sicher='tls'))
        self.assertFalse(a['ok'])
        self.assertEqual(a['zertifikat'], abdruck)
        # Gemerkter Abdruck: Abruf geht.
        b = self.rufen(self.auftrag(port, sicher='tls', abdruck=abdruck))
        self.assertTrue(b['ok'], b)
        self.assertEqual(b['nachrichten'][0]['stand'], 'ok')
        # Anderes Zertifikat als gemerkt: abgelehnt, bevor das Passwort gesendet wird.
        box.gesehen_nutzer = ''
        c = self.rufen(self.auftrag(port, sicher='tls', abdruck='ab' * 32))
        self.assertFalse(c['ok'])
        self.assertEqual(c['zertifikat'], abdruck)
        self.assertEqual(box.gesehen_nutzer, '')


    def test_kim_senden(self) -> None:
        """Senden per KIM: eine PDF geht per SMTP an das Clientmodul, mit Dienstkennung und dem Aufrufkontext im Benutzernamen."""
        pdf = os.path.join(self.ordner, 'brief.pdf')
        with open(pdf, 'wb') as f:
            f.write(PDF)
        zwei = os.path.join(self.ordner, 'zwei.pdf')
        with open(zwei, 'wb') as f:
            f.write(PDF + b'\n% zwei')
        box: dict = {}
        port = self.starten(Smtp, box)
        nutzer = 'praxis@beispiel.kim.telematik#smtp.beispiel.kim.telematik:465#M1#C1#A1'
        a = {'modus': 'senden', 'host': '127.0.0.1', 'port': port, 'sicher': 'ohne', 'abdruck': '', 'nutzer': nutzer, 'passwort': 'geheim-nur-im-test',
             'von': 'praxis@beispiel.kim.telematik', 'an': 'heim@anbieter.kim.telematik', 'betreff': 'Dokument von Praxis Beispiel', 'text': 'Guten Tag,\n\nanbei ein Dokument.',
             'dateien': [{'datei': pdf, 'name': 'Dokument.pdf'}, {'datei': zwei, 'name': 'Plan für Müller'}], 'dienst': 'KIM-Mail;Default;V1.0'}
        r = self.rufen(a)
        self.assertTrue(r['ok'], r)
        self.assertRegex(r['kennung'], r'^<[^@>]+@beispiel\.kim\.telematik>$')
        self.assertEqual(box['nutzer'], nutzer)
        self.assertIn('praxis@beispiel.kim.telematik', box['von'])
        self.assertIn('heim@anbieter.kim.telematik', box['an'])
        m = email.message_from_bytes(box['nachricht'], policy=email.policy.default)
        self.assertEqual(m['X-KIM-Dienstkennung'], 'KIM-Mail;Default;V1.0')
        self.assertEqual(m['Subject'], 'Dokument von Praxis Beispiel')
        anhang = [t for t in m.iter_attachments()]
        self.assertEqual([(t.get_content_type(), t.get_filename()) for t in anhang], [('application/pdf', 'Dokument.pdf'), ('application/pdf', 'Plan_f_r_M_ller.pdf')])
        self.assertEqual([t.get_content() for t in anhang], [PDF, PDF + b'\n% zwei'])
        self.assertIn('anbei ein Dokument', m.get_body(('plain',)).get_content())
        # Ablehnungen kommen als verständliche Meldung zurück
        box['ablehnen'] = 'empfaenger'
        self.assertIn('Empfänger wurde abgelehnt', self.rufen(a)['fehler'])
        box['ablehnen'] = 'anmeldung'
        self.assertIn('Anmeldung zum Senden', self.rufen(a)['fehler'])
        box['ablehnen'] = ''
        self.assertIn('unvollständig', self.rufen({**a, 'an': 'keine adresse'})['fehler'])
        zahl = box['zahl']
        self.assertIn('unvollständig', self.rufen({**a, 'dateien': a['dateien'] * 3})['fehler'])          # mehr als fünf
        with open(zwei, 'wb') as f:
            f.write(b'%PDF-' + b'x' * (11 * 1024 * 1024))
        self.assertIn('alle Anhänge zusammen', self.rufen({**a, 'dateien': [a['dateien'][0], a['dateien'][1]]})['fehler'])
        os.unlink(zwei)
        self.assertIn('nicht lesen', self.rufen(a)['fehler'])
        self.assertEqual(box['zahl'], zahl)
        with open(pdf, 'wb') as f:
            f.write(b'kein pdf')
        self.assertIn('keine PDF-Datei', self.rufen(a)['fehler'])


    def test_kim_antwort(self) -> None:
        """Antwort per KIM: nur Text, im Verlauf der Nachricht (In-Reply-To, References). Bricht die Verbindung nach dem Übertragen ab, ist der Ausgang ungeklärt."""
        box: dict = {}
        port = self.starten(Smtp, box)
        lang = '<' + 'a' * 120 + '@beispiel.kim.telematik>'
        a = {'modus': 'senden', 'host': '127.0.0.1', 'port': port, 'sicher': 'ohne', 'abdruck': '',
             'nutzer': 'x', 'passwort': 'geheim-nur-im-test', 'von': 'praxis@beispiel.kim.telematik',
             'an': 'heim@anbieter.kim.telematik', 'betreff': 'Re: Rückfrage', 'text': 'Guten Tag,\n\nja, bitte.\n.\nGrüße', 'dateien': [], 'dienst': 'KIM-Mail;Default;V1.0',
             'antwort_auf': lang, 'bezuege': '<erste@x.example> unfug <zweite@x.example>\r\nBcc: boese@example.org', 'kennung': '<eigene@beispiel.kim.telematik>'}
        r = self.rufen(a)
        self.assertEqual((r['ok'], r['kennung']), (True, '<eigene@beispiel.kim.telematik>'), r)
        roh = box['nachricht']
        self.assertIn(b'In-Reply-To: ' + lang.encode(), roh.replace(b'\r\n ', b' '))      # nicht umbrochen und nicht kodiert
        m = email.message_from_bytes(roh, policy=email.policy.default)
        self.assertEqual(str(m['References']).split(), ['<erste@x.example>', '<zweite@x.example>', lang])
        self.assertEqual((m['Subject'], m['Message-ID'], m['Bcc'], m['X-KIM-Dienstkennung']), ('Re: Rückfrage', '<eigene@beispiel.kim.telematik>', None, 'KIM-Mail;Default;V1.0'))
        self.assertFalse(m.is_multipart())
        self.assertIn('ja, bitte.', m.get_content())
        self.assertIn('Grüße', m.get_content())
        self.assertIn('keinen Text', self.rufen({**a, 'text': ' '})['fehler'])
        box['ablehnen'] = 'empfaenger'
        r = self.rufen(a)
        self.assertEqual((r['ok'], r.get('unklar')), (False, None))
        box['ablehnen'] = 'abbruch'
        r = self.rufen(a)
        self.assertEqual((r['ok'], r['unklar']), (False, True))
        self.assertIn('ungeklärt', r['fehler'])

    def test_kim_nurtext(self) -> None:
        """Nur Text eines Menschen ohne Anhang (freie KIM-Mail, ohne Kennung oder als Arztbrief gekennzeichnet) gilt als reine Textnachricht; alles andere bleibt liegen."""
        d = {'X-KIM-Dienstkennung': 'KIM-Mail;Default;V1.0', 'X-KIM-DecryptionResult': '00', 'X-KIM-IntegrityCheckResult': '01',
             'Message-ID': '<k1@x.example>', 'References': '<k0@x.example>'}
        innen = EmailMessage()
        innen['From'], innen['Subject'], innen['Date'] = 'Labor Beispiel <labor@example.org>', 'Ursprung', 'Thu, 10 Dec 2026 10:00:00 +0100'
        innen.set_content('Der ursprüngliche Text.')
        weiter = EmailMessage()
        weiter['From'], weiter['Subject'] = 'erika@example.org', 'Fwd'
        for k, v in d.items():
            weiter[k] = v
        weiter.set_content('Siehe unten.')
        weiter.add_attachment(innen)
        bild = EmailMessage()
        bild['From'], bild['Subject'] = 'erika@example.org', 'Logo'
        for k, v in d.items():
            bild[k] = v
        bild.set_content('<p>Text mit Logo</p><img src="cid:l1">', subtype='html')
        bild.add_related(b'\x89PNG\r\n\x1a\n' + b'x' * 200, 'image', 'png', cid='<l1>')
        leer = EmailMessage()
        leer['From'] = 'erika@example.org'
        for k, v in d.items():
            leer[k] = v
        leer.set_content(' \n')
        anlage = [('b.pdf', PDF, 'application/pdf')]
        box = Postfach({
            'gut': nachricht('Rückfrage', [], d), 'weiter': weiter.as_bytes(policy=email.policy.SMTP),
            'logo': bild.as_bytes(policy=email.policy.SMTP), 'leer': leer.as_bytes(policy=email.policy.SMTP),
            'pdf': nachricht('Befund', anlage, d), 'auto': nachricht('Abwesend', [], {**d, 'Auto-Submitted': 'auto-replied'}),
            'eau': nachricht('AU', [], {**d, 'X-KIM-Dienstkennung': 'eAU;Rueckmeldung;V1.0'}),
            'brief': nachricht('Brief', [], {**d, 'X-KIM-Dienstkennung': 'Arztbrief;VHitG-Versand;V1.2'}),
            'ohne': nachricht('Ohne Dienst', [], {'Message-ID': '<k2@x.example>'}), 'ohnepdf': nachricht('Ohne Dienst', anlage, {}),
            'ohneauto': nachricht('Abwesend', [], {'Auto-Submitted': 'auto-replied'}), 'fremd': nachricht('Fremd', [], {**d, 'X-KIM-Dienstkennung': 'Neu;Art;V1.0'}),
            'gelesen': nachricht('Gelesen: Arztbrief', [], d), 'empfang': nachricht('Empfangsbestätigung zu Ihrer Nachricht', [], {}),
            'zwei': nachricht('Zwei', [], {**d, 'X-KIM-Dienstkennung': 'KIM-Mail;Eingangsbestaetigung;V1.0'}),
            'sig': nachricht('Signatur', [], {**d, 'X-KIM-IntegrityCheckResult': '02'}), 'zu': nachricht('Zu', [], {**d, 'X-KIM-DecryptionResult': '04'}),
            'fehl': nachricht('Fehler', [], {**d, 'X-KIM-Fehlermeldung': '4003'}), 'lang': nachricht('B' * 300, [], d)})
        port = self.starten(Pop3, box)
        n = {x['kennung']: x for x in self.rufen(self.auftrag(port, kim=True, max=50))['nachrichten']}
        self.assertEqual(sorted(k for k, x in n.items() if 'nurtext' in x), ['brief', 'gut', 'lang', 'logo', 'ohne', 'weiter'], n)
        self.assertTrue(all('bleibt' not in n[k] for k in ('brief', 'ohne')))
        self.assertEqual((n['gelesen']['stand'], n['empfang']['stand']), ('leer', 'leer'))          # Lesebestätigungen bekommt T2med
        self.assertEqual((n['gut']['stand'], n['gut']['nurtext'], n['gut']['name'], n['gut']['antwort_id'], n['gut']['bezuege']),
                         ('leer', 'Sehr geehrte Damen und Herren,\nanbei der Bericht.', 'Dr. Erika Beispiel', '<k1@x.example>', '<k0@x.example>'))
        for teil in ('Siehe unten.', 'Weitergeleitete Nachricht', 'Von: Labor Beispiel', 'Betreff: Ursprung', 'Der ursprüngliche Text.'):
            self.assertIn(teil, n['weiter']['nurtext'])
        self.assertEqual(n['logo'].get('bleibt'), ['bild'])          # das Bild fehlt im Anliegen: nicht löschen
        self.assertTrue(n['lang']['nurtext'].startswith('Betreff: ' + 'B' * 300))
        self.assertIn('antwort_id', n['pdf'])

    def test_anliegen_text_und_spam(self) -> None:
        """Für Anliegen: reiner Text (HTML ohne Skripte), gesperrte Anhänge nur mit Namen, Echtheit des Absenders und Bewertung als Spam."""
        def mail(betreff: str, klar: str = '', seite: str = '', kopf: dict | None = None, von: str = 'Max Mustermann <max@example.org>', anhang: list | None = None) -> bytes:
            m = EmailMessage()
            m['From'], m['To'], m['Subject'], m['Date'] = von, 'praxis@example.org', betreff, 'Mon, 14 Dec 2026 08:12:00 +0100'
            m['Message-ID'] = '<a1@example.org>'
            for k, v in (kopf or {}).items():
                m[k] = v
            if klar or not seite:
                m.set_content(klar or ' ')
            if seite:
                (m.add_alternative if klar else m.set_content)(seite, subtype='html')
            for name, daten, art in anhang or []:
                m.add_attachment(daten, maintype=art.split('/')[0], subtype=art.split('/')[1], filename=name)
            return m.as_bytes()
        box = Postfach({
            'm1': mail('Rezept', 'Guten Morgen,\r\n\r\nich bräuchte bitte wieder mein Blutdruckmittel.\r\n\r\n\r\n\r\nDanke', kopf={'Authentication-Results': 'mx.example.org; spf=pass; dkim=pass; dmarc=pass', 'Cc': 'Rezepte <Rezept@example.org>', 'Delivered-To': 'rezept@example.org'}),
            'm2': mail('Hallo', seite='<html><head><style>p{color:red}</style></head><body><script>alert(1)</script><p>Bitte um <b>Rückruf</b></p><p>Danke</p></body></html>'),
            'm3': mail('Sie haben gewonnen', 'Lotterie Gewinn! ' + ' '.join(f'https://bit.ly/x{i}' for i in range(8)),
                       kopf={'Authentication-Results': 'mx.example.org; spf=fail; dmarc=fail', 'Reply-To': 'geld@example.net'}, von='"service@bank.example" <x9@example.com>'),
            'm4': mail('Unterlagen', 'Anbei.', anhang=[('befund.pdf', PDF, 'application/pdf'), ('makro.docm', b'PK-kein-pdf', 'application/octet-stream'), ('start.exe', b'MZ' + b'x' * 50, 'application/octet-stream')]),
            'm5': mail('Praxis-Newsletter', 'Neuigkeiten für Sie.', kopf={'List-Unsubscribe': '<mailto:ab@example.org>', 'X-Spam-Flag': 'YES'})})
        port = self.starten(Pop3, box)
        a = self.rufen(self.auftrag(port, mit_text=True))
        n = {x['kennung']: x for x in a['nachrichten']}
        self.assertEqual(n['m1']['text'], 'Guten Morgen,\n\nich bräuchte bitte wieder mein Blutdruckmittel.\n\nDanke')
        self.assertEqual((n['m1']['stand'], n['m1']['echt'], n['m1']['spam']['spam'], n['m1']['name'], n['m1']['von'], n['m1']['antwort_id']), ('ok', 'ja', False, 'Max Mustermann', 'max@example.org', '<a1@example.org>'))
        self.assertEqual(n['m1']['an'], ['rezept@example.org', 'praxis@example.org'])   # Adressen, an die geschrieben wurde (für die Antwort von derselben Adresse)
        self.assertEqual(n['m2']['text'], 'Bitte um Rückruf\n\nDanke')
        self.assertNotIn('alert', n['m2']['text'])
        self.assertTrue(n['m3']['spam']['spam'])
        self.assertEqual(n['m3']['echt'], 'nein')
        for grund in ('Absender nicht bestätigt', 'Absendername nennt eine andere Adresse', 'Antwort soll an eine andere Adresse gehen', 'typische Spam-Begriffe', 'verkürzte Links'):
            self.assertIn(grund, n['m3']['spam']['gruende'])
        self.assertEqual([d['name'] for d in n['m4']['dateien']], ['befund.pdf'])
        self.assertEqual(n['m4']['gesperrt'], ['makro.docm', 'start.exe'])
        self.assertIn('gefährlicher Anhang', n['m4']['spam']['gruende'])
        self.assertFalse(n['m4']['spam']['spam'])
        self.assertTrue(n['m5']['spam']['spam'])
        self.assertIn('vom Mailanbieter als Spam markiert', n['m5']['spam']['gruende'])
        # Ohne den Schalter bleibt alles wie bisher: kein Text, Nachricht ohne Anhang gilt als leer
        b = {x['kennung']: x for x in self.rufen(self.auftrag(port))['nachrichten']}
        self.assertNotIn('text', b['m1'])
        self.assertEqual(b['m1']['stand'], 'leer')

    def test_zustellfehler_und_bezug(self) -> None:
        """Unzustellbar-Meldung zu einer eigenen Antwort: kein Anliegen, sondern Marke und Statuscode. Antwort des Patienten: Marke als Bezug."""
        marke = '0a1b2c3d4e5f6a7b'

        def bericht(status: str, aktion: str, mit_marke: bool = True) -> bytes:
            kopf = f'Message-ID: <ph.{marke}.0a1b2c3d@example.org>\r\n' if mit_marke else 'Message-ID: <x@example.org>\r\n'
            return ('From: Mail Delivery System <MAILER-DAEMON@mx.example.org>\r\nTo: praxis@example.org\r\nSubject: Undelivered Mail Returned to Sender\r\n'
                    'Date: Mon, 14 Dec 2026 08:12:00 +0100\r\nMIME-Version: 1.0\r\nContent-Type: multipart/report; report-type=delivery-status; boundary="g"\r\n\r\n'
                    '--g\r\nContent-Type: text/plain\r\n\r\nDie Nachricht konnte nicht zugestellt werden.\r\n'
                    f'--g\r\nContent-Type: message/delivery-status\r\n\r\nReporting-MTA: dns; mx.example.org\r\n\r\nFinal-Recipient: rfc822; weg@example.org\r\nAction: {aktion}\r\nStatus: {status}\r\n'
                    f'--g\r\nContent-Type: text/rfc822-headers\r\n\r\n{kopf}Subject: Re: Rezept\r\n--g--\r\n').encode()
        antwort = EmailMessage()
        antwort['From'], antwort['To'], antwort['Subject'], antwort['Date'] = 'Max Mustermann <max@example.org>', 'praxis@example.org', 'Re: Rezept', 'Mon, 14 Dec 2026 09:00:00 +0100'
        antwort['In-Reply-To'] = f'<ph.{marke}.0a1b2c3d@example.org>'
        antwort.set_content('Vielen Dank.')
        box = Postfach({'f1': bericht('5.1.1', 'failed'), 'f2': bericht('4.4.1', 'delayed'), 'f3': bericht('5.1.1', 'failed', False), 'a1': antwort.as_bytes()})
        port = self.starten(Pop3, box)
        n = {x['kennung']: x for x in self.rufen(self.auftrag(port, mit_text=True))['nachrichten']}
        self.assertEqual((n['f1']['fehler'], n['f1']['stand']), ({'marke': marke, 'code': '5.1.1'}, 'ok'))
        self.assertNotIn('text', n['f1'])
        self.assertNotIn('fehler', n['f2'])       # nur verzögert: kein Fehler
        self.assertNotIn('fehler', n['f3'])       # fremde Meldung ohne Marke: bleibt ein gewöhnliches Anliegen
        self.assertEqual((n['a1']['bezug'], n['a1']['text']), (marke, 'Vielen Dank.'))
        self.assertEqual(n['f3']['bezug'], '')
        # ohne „mit_text“ (gewöhnliches Postfach) ändert sich nichts
        n = {x['kennung']: x for x in self.rufen(self.auftrag(self.starten(Pop3, Postfach({'f1': bericht('5.1.1', 'failed')}))))['nachrichten']}
        self.assertNotIn('fehler', n['f1'])


    def test_kim_unzustellbar(self) -> None:
        """Unzustellbar-Meldung zu einer eigenen KIM-Nachricht: über die Message-ID, sonst über den Empfänger; vor der Prüfung auf Dienstkennungen."""
        eigen = '<176.0a1b@beispiel.kim.telematik>'

        def bericht(status: str, aktion: str, kennung: str = '', dienst: str = '', kodiert: bool = False, von: str = 'MAILER-DAEMON@kim.example.org') -> bytes:
            kopf = f'Message-ID: {kennung}\r\nSubject: Dokument\r\n'
            teil = ('Content-Transfer-Encoding: base64\r\n\r\n' + base64.b64encode(kopf.encode()).decode()) if kodiert else '\r\n' + kopf
            return (f'From: {von}\r\nTo: praxis@beispiel.kim.telematik\r\nSubject: Unzustellbar\r\nDate: Mon, 14 Dec 2026 08:12:00 +0100\r\n' + (f'X-KIM-Dienstkennung: {dienst}\r\n' if dienst else '')
                    + 'MIME-Version: 1.0\r\nContent-Type: multipart/report; report-type=delivery-status; boundary="g"\r\n\r\n--g\r\nContent-Type: text/plain\r\n\r\nNicht zugestellt.\r\n'
                    f'--g\r\nContent-Type: message/delivery-status\r\n\r\nReporting-MTA: dns; kim.example.org\r\n\r\nFinal-Recipient: rfc822; Weg@Heim.kim.telematik\r\nAction: {aktion}\r\nStatus: {status}\r\n'
                    f'--g\r\nContent-Type: text/rfc822-headers\r\n{teil}\r\n--g--\r\n').encode()
        box = Postfach({'k1': bericht('5.1.1', 'failed', eigen), 'k2': bericht('4.4.7', 'failed', eigen, 'eAU;Fehler;V1.0', True), 'k3': bericht('5.2.2', 'failed', '<neu@kim.example.org>'),
                        'k4': bericht('4.4.1', 'delayed', eigen), 'k5': nachricht('Befund', [('befund.pdf', PDF, 'application/pdf')])})
        port = self.starten(Pop3, box)
        n = {x['kennung']: x for x in self.rufen(self.auftrag(port, kim=True, ohne_dienste=['eAU'], gesendet=[eigen]))['nachrichten']}
        self.assertEqual((n['k1']['unzustellbar'], n['k1']['stand']), ({'kennung': eigen, 'an': 'weg@heim.kim.telematik', 'code': '5.1.1'}, 'leer'))
        self.assertEqual(n['k2']['unzustellbar'], {'kennung': eigen, 'an': 'weg@heim.kim.telematik', 'code': ''})
        self.assertEqual(n['k3']['unzustellbar'], {'kennung': '', 'an': 'weg@heim.kim.telematik', 'code': '5.2.2'})
        self.assertNotIn('unzustellbar', n['k4'])
        self.assertNotIn('unzustellbar', n['k5'])
        # nichts gesendet: alles wie bisher
        n = {x['kennung']: x for x in self.rufen(self.auftrag(self.starten(Pop3, Postfach({'k1': bericht('5.1.1', 'failed', eigen)})), kim=True))['nachrichten']}
        self.assertNotIn('unzustellbar', n['k1'])

    def test_spamordner_lesen(self) -> None:
        box = OrdnerBox('Junk-E-Mail')
        box.ordner['Junk-E-Mail']['5'] = nachricht('Gewinn!', [], {'Message-ID': '<spam1@example.org>'})
        port = self.starten(ImapOrdner, box)
        a = self.rufen(self.auftrag(port, protokoll='imap', ordner='', spam_suchen=True, mit_text=True))
        self.assertTrue(a['ok'], a)
        self.assertEqual((a['ordner'], a['alle']), ('Junk-E-Mail', ['79.5']))
        self.assertEqual(a['nachrichten'][0]['antwort_id'], '<spam1@example.org>')
        self.assertEqual(box.ordner['Junk-E-Mail'].keys(), {'5'})      # nur gelesen
        # ohne Markierung \Junk: üblicher Name; gar keiner: verständlicher Fehler
        box.junk = None
        self.assertEqual(self.rufen(self.auftrag(port, protokoll='imap', ordner='', spam_suchen=True))['ordner'], 'Junk-E-Mail')
        box.ordner = {'INBOX': {}}
        b = self.rufen(self.auftrag(port, protokoll='imap', ordner='', spam_suchen=True))
        self.assertFalse(b['ok'])
        self.assertIn('Spamordner', b['fehler'])

    def test_verschieben(self) -> None:
        for move in (True, False):
            box = OrdnerBox('Spam', move)
            box.ordner['INBOX']['3'] = nachricht('Angebot', [], {'Message-ID': '<a1@example.org>'})
            box.ordner['INBOX']['4'] = nachricht('Termin', [], {'Message-ID': '<a2@example.org>'})
            port = self.starten(ImapOrdner, box)
            a = self.rufen(self.auftrag(port, protokoll='imap', modus='verschieben', auftraege=[
                {'id': '11', 'msgid': '<a1@example.org>', 'kennung': '', 'von': 'INBOX', 'nach': '', 'nach_spam': True},
                {'id': '12', 'msgid': '<weg@example.org>', 'kennung': '77.9', 'von': 'INBOX', 'nach': 'Spam'},
                {'id': '13', 'msgid': '', 'kennung': '77.4', 'von': 'INBOX', 'nach': 'INBOX'}]))
            self.assertTrue(a['ok'], a)
            self.assertEqual((a['erledigt'], a['fehlt'], a['ziel']), (['11', '13'], ['12'], {'11': 'Spam', '12': 'Spam', '13': 'INBOX'}))
            self.assertEqual((sorted(box.ordner['INBOX']), list(box.ordner['Spam'])), (['4'], ['101']))
            # zurück („Kein Spam“) über die Kennung, wenn die Message-ID fehlt
            b = self.rufen(self.auftrag(port, protokoll='imap', modus='verschieben', auftraege=[{'id': '11', 'msgid': '', 'kennung': '79.101', 'von': 'Spam', 'nach': 'INBOX'}]))
            self.assertEqual(b['erledigt'], ['11'])
            self.assertEqual(sorted(box.ordner['INBOX']), ['102', '4'])
        c = self.rufen(self.auftrag(port, protokoll='pop3', modus='verschieben', auftraege=[]))
        self.assertFalse(c['ok'])

if __name__ == '__main__':
    unittest.main()
