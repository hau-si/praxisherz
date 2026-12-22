"""Nachgestelltes Tischtelefon für Tests (SIP über UDP, nur Python): meldet sich an, klingelt, legt auf und nimmt nach „Event: talk“ ab wie ein
Telefon, das den Auftrag kennt. `kennt` legt fest, welchen Weg es versteht: 'dialog' (nur im laufenden Anruf), 'endpunkt' (auch ohne Bezug) oder '' (gar nicht).
Ersetzt kein echtes Gerät: Ob ein bestimmtes Snom-Telefon „talk“ versteht, zeigt nur die Probe an diesem Telefon."""
import hashlib
import re
import secrets
import socket
import threading

KURZ = {'t': 'to', 'f': 'from', 'i': 'call-id', 'v': 'via', 'm': 'contact', 'o': 'event', 'l': 'content-length', 'c': 'content-type', 'k': 'supported'}


class Telefon:
    def __init__(self, nummer: str, passwort: str, port: int = 5060, kennt: str = 'dialog'):
        self.nummer, self.passwort, self.server, self.kennt = nummer, passwort, ('127.0.0.1', port), kennt
        self.s = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
        self.s.bind(('127.0.0.1', 0))
        self.s.settimeout(0.2)
        self.port = self.s.getsockname()[1]
        self.anrufe: dict[str, dict] = {}       # Call-ID → {invite, stand: klingelt|spricht|weg}
        self.talk: list[str] = []                # je Auftrag „talk“: 'dialog' | 'endpunkt'
        self.angemeldet = threading.Event()
        self.ende = False
        self.faden = threading.Thread(target=self._lauf, daemon=True)
        self.faden.start()
        self._register()
        if not self.angemeldet.wait(8):
            raise RuntimeError('Anmeldung des nachgestellten Telefons gescheitert')

    def zu(self) -> None:
        self.ende = True
        self.faden.join(3)
        self.s.close()

    def stand(self) -> list[str]:
        return [a['stand'] for a in self.anrufe.values() if a['stand'] != 'weg']

    # ---- SIP ----
    def _senden(self, zeilen: list[str], inhalt: str = '', typ: str = '') -> None:
        z = zeilen + ([f'Content-Type: {typ}'] if typ else []) + [f'Content-Length: {len(inhalt)}', '', '']
        self.s.sendto(('\r\n'.join(z) + inhalt).encode(), self.server)

    def _register(self, auth: str = '', cseq: int = 1) -> None:
        self.reg = getattr(self, 'reg', secrets.token_hex(8))
        self._senden([f'REGISTER sip:127.0.0.1:{self.server[1]} SIP/2.0', f'Via: SIP/2.0/UDP 127.0.0.1:{self.port};branch=z9hG4bK{secrets.token_hex(8)};rport',
                      f'From: <sip:{self.nummer}@127.0.0.1>;tag={self.reg}', f'To: <sip:{self.nummer}@127.0.0.1>', f'Call-ID: {self.reg}', f'CSeq: {cseq} REGISTER',
                      f'Contact: <sip:{self.nummer}@127.0.0.1:{self.port}>', 'Expires: 600', 'Max-Forwards: 70'] + ([auth] if auth else []))

    def _antwort(self, k: dict, code: str, tag: str = '', inhalt: str = '') -> None:
        self._senden([f'SIP/2.0 {code}'] + [f'Via: {v}' for v in k['via']] + [f'From: {k["from"]}', 'To: ' + k['to'] + (f';tag={tag}' if tag and 'tag=' not in k['to'] else ''),
                     f'Call-ID: {k["call-id"]}', f'CSeq: {k["cseq"]}', f'Contact: <sip:{self.nummer}@127.0.0.1:{self.port}>'], inhalt, 'application/sdp' if inhalt else '')

    def _abheben(self, a: dict) -> None:
        if a['stand'] != 'klingelt':
            return
        a['stand'] = 'spricht'
        self._antwort(a['invite'], '200 OK', a['tag'], 'v=0\r\no=- 1 1 IN IP4 127.0.0.1\r\ns=-\r\nc=IN IP4 127.0.0.1\r\nt=0 0\r\n'
                      f'm=audio {self.port + 1 if self.port < 65000 else 40000} RTP/AVP 8\r\na=rtpmap:8 PCMA/8000\r\n')

    def _lauf(self) -> None:
        while not self.ende:
            try:
                roh, _ = self.s.recvfrom(65535)
            except TimeoutError:
                continue
            except OSError:
                return
            zeilen = roh.decode(errors='replace').split('\r\n\r\n', 1)[0].split('\r\n')
            k: dict = {'via': []}
            for z in zeilen[1:]:
                n, _, w = z.partition(':')
                n = KURZ.get(n.strip().lower(), n.strip().lower())
                if n == 'via':
                    k['via'].append(w.strip())
                else:
                    k[n] = w.strip()
            if zeilen[0].startswith('SIP/2.0'):
                if 'REGISTER' in k.get('cseq', ''):
                    self._registriert(zeilen[0], k)
                continue
            self._anfrage(zeilen[0].split(' ')[0], k)

    def _registriert(self, status: str, k: dict) -> None:
        if ' 200 ' in status:
            self.angemeldet.set()
        elif ' 401 ' in status and k['cseq'].startswith('1 '):
            w = dict(re.findall(r'(\w+)="?([^",]+)"?', k['www-authenticate']))
            h = lambda t: hashlib.md5(t.encode()).hexdigest()  # noqa: E731, S324 - Anmeldung nach SIP
            uri, cn = f'sip:127.0.0.1:{self.server[1]}', secrets.token_hex(8)
            r = h(f'{h(self.nummer + ":" + w["realm"] + ":" + self.passwort)}:{w["nonce"]}:00000001:{cn}:auth:{h("REGISTER:" + uri)}')
            self._register(f'Authorization: Digest username="{self.nummer}", realm="{w["realm"]}", nonce="{w["nonce"]}", uri="{uri}", response="{r}", algorithm=MD5, '
                           f'cnonce="{cn}", qop=auth, nc=00000001' + (f', opaque="{w["opaque"]}"' if 'opaque' in w else ''), 2)

    def _anfrage(self, art: str, k: dict) -> None:
        cid = k.get('call-id', '')
        a = self.anrufe.get(cid)
        if art == 'INVITE':
            if a:
                self._antwort(k, '200 OK' if a['stand'] == 'spricht' else '180 Ringing', a['tag'])
                return
            a = self.anrufe[cid] = {'invite': k, 'stand': 'klingelt', 'tag': secrets.token_hex(6)}
            self._antwort(k, '180 Ringing', a['tag'])
            if 'answer-after=0' in k.get('call-info', ''):
                self._abheben(a)
        elif art == 'NOTIFY' and k.get('event', '').lower() == 'talk':
            weg = 'dialog' if a else 'endpunkt'
            self.talk.append(weg)
            if self.kennt == weg or self.kennt == 'endpunkt':
                self._antwort(k, '200 OK', a['tag'] if a else 'x1')
                for x in [a] if a else list(self.anrufe.values()):
                    self._abheben(x)
            else:
                self._antwort(k, '489 Bad Event', a['tag'] if a else 'x1')
        elif art == 'CANCEL':
            self._antwort(k, '200 OK', a['tag'] if a else 'x1')
            if a and a['stand'] == 'klingelt':
                a['stand'] = 'weg'
                self._antwort(a['invite'], '487 Request Terminated', a['tag'])
        elif art == 'BYE':
            if a:
                a['stand'] = 'weg'
            self._antwort(k, '200 OK')
        elif art != 'ACK':
            self._antwort(k, '200 OK', 'x1')
