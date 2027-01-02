"""Nachgestelltes KIM-Clientmodul (POP3 über TLS) für test_kimfilter.py. Nur erfundene Nachrichten; Verhalten nach Unterlagen, nicht an einem echten gemessen.

Bildet ab: Postfachsperre (abschaltbar), UPDATE erst bei QUIT, UIDL/LIST/TOP/RETR/DELE/RSET/CAPA/AUTH PLAIN, TOP immer mit 0 Zeilen.
Störungen über Felder von Postfach: top (ok|fehlt|haengt|ganz), uidl_geht, sperren, latenz (je Befehl), dauer (Befehl → Sekunden), quit_fehler,
abbruch_nach, ablehnung (Wortlaut bei falschem Passwort), lf (Zeilenende nur LF)."""
import base64
import socket
import socketserver
import ssl
import threading
import time


class Nachricht:
    def __init__(self, uid: str, dienst=None, rumpf: bytes = b'Text\r\n', kopf: str = '', strom=None, groesse: int = 0):
        """dienst: None = keine Kennung, Liste = mehrere. strom: Funktion, die CRLF-Blöcke liefert (für sehr große Nachrichten)."""
        self.uid = uid
        dienste = [] if dienst is None else [dienst] if isinstance(dienst, str) else dienst
        zeilen = ['From: absender@example.org', 'To: praxis@example.org', 'Subject: KOM-LE-Nachricht'] + [f'X-KIM-Dienstkennung: {d}' for d in dienste]
        self.kopf = ('\r\n'.join(zeilen) + '\r\n' + kopf).encode()
        self.rumpf, self.strom = rumpf, strom
        self.groesse = groesse or len(self.kopf) + 2 + len(rumpf)

    @classmethod
    def aus(cls, uid: str, roh: bytes):
        m = cls(uid)
        k, _, m.rumpf = roh.partition(b'\r\n\r\n')
        m.kopf, m.groesse = k + b'\r\n', len(roh)
        return m

    def bloecke(self):
        yield self.kopf + b'\r\n'
        if self.strom:
            yield from self.strom()
        else:
            yield self.rumpf


class Postfach:
    def __init__(self, nachrichten=(), passwort='geheim-Beispiel'):
        self.n, self.passwort = list(nachrichten), passwort
        self.top, self.uidl_geht, self.sperren, self.latenz = 'ok', True, True, 0.0
        self.quit_fehler, self.abbruch_nach, self.dauer, self.lf = False, 0, {}, False
        self.ablehnung = '-ERR [AUTH] Benutzer oder Passwort falsch'
        self.belegt, self.riegel, self.log, self.falsch = 0, threading.Lock(), [], 0
        self.abgewiesen, self.gleichzeitig_max = 0, 0

    def uids(self):
        with self.riegel:
            return [m.uid for m in self.n]

    def dazu(self, *m):
        with self.riegel:
            self.n.extend(m)


def punkte(block: bytes, anfang: bool) -> bytes:
    block = block.replace(b'\n.', b'\n..')
    return b'.' + block if anfang and block.startswith(b'.') else block


class Sitzung(socketserver.StreamRequestHandler):
    timeout = 60

    def sag(self, t):
        self.raus(t.encode('utf-8') + b'\r\n')

    def raus(self, roh: bytes):
        box = getattr(self, 'box', None)
        self.wfile.write(roh.replace(b'\r\n', b'\n') if box is not None and box.lf else roh)

    def handle(self):
        s = self.server
        try:
            self.request.setsockopt(socket.IPPROTO_TCP, socket.TCP_NODELAY, 1)
            self.request.settimeout(10)
            if s.ctx:
                self.request = s.ctx.wrap_socket(self.request, server_side=True)
            self.rfile, self.wfile = self.request.makefile('rb'), self.request.makefile('wb', 0)
            self.request.settimeout(60)
            self.reden()
        except OSError:
            pass
        finally:
            if getattr(self, 'box', None) is not None:
                with self.box.riegel:
                    self.box.belegt -= 1

    def finish(self):
        pass

    def anmelden(self, nutzer: str, pw: str) -> bool:
        box = self.server.boxen.get(nutzer.split('#')[0].strip())
        if box is None or pw != box.passwort:
            if box:
                box.falsch += 1
            self.sag(box.ablehnung if box else '-ERR [AUTH] Benutzer oder Passwort falsch')
            return False
        with box.riegel:
            if box.belegt and box.sperren:
                box.abgewiesen += 1
                belegt = True
            else:
                belegt = False
                box.belegt += 1
                box.gleichzeitig_max = max(box.gleichzeitig_max, box.belegt)
                self.stand = list(box.n)
        if belegt:
            self.sag('-ERR [IN-USE] Postfach gesperrt')
            return False
        self.box, self.weg = box, set()
        self.sag('+OK angemeldet')
        return True

    def reden(self):
        self.box = None
        self.sag('+OK Clientmodul Beispiel')
        nutzer = ''
        while True:
            z = self.rfile.readline(4096)
            if not z:
                return
            teile = z.decode('utf-8', 'replace').rstrip('\r\n').split(' ')
            k, a = teile[0].upper(), teile[1:]
            if k == 'CAPA':
                self.sag('+OK\r\nTOP\r\nUSER\r\nSASL PLAIN\r\nUIDL\r\n.')
            elif self.box is None:
                if k == 'USER':
                    nutzer = ' '.join(a)
                    self.sag('+OK')
                elif k == 'PASS':
                    self.anmelden(nutzer, ' '.join(a))
                elif k == 'AUTH' and a and a[0].upper() == 'PLAIN':
                    if len(a) < 2:
                        self.sag('+ ')
                        a.append(self.rfile.readline(4096).decode().strip())
                    _, n, p = base64.b64decode(a[1]).decode().split('\0')
                    self.anmelden(n, p)
                elif k == 'QUIT':
                    return self.sag('+OK')
                else:
                    self.sag('-ERR erst anmelden')
            elif self.befehl(k, a):
                return

    def befehl(self, k, a):
        box = self.box
        if box.latenz or k in box.dauer:
            time.sleep(box.latenz + box.dauer.get(k, 0))
        m = None
        if a and k in ('LIST', 'UIDL', 'TOP', 'RETR', 'DELE'):
            i = int(a[0]) if a[0].isdigit() else 0
            if not 1 <= i <= len(self.stand) or i in self.weg:
                box.log.append((k, None))
                self.sag('-ERR keine solche Nachricht')
                return False
            m = self.stand[i - 1]
        box.log.append((k, m.uid if m else ''))
        da = [(i, x) for i, x in enumerate(self.stand, 1) if i not in self.weg]
        if k == 'STAT':
            self.sag(f'+OK {len(da)} {sum(x.groesse for _, x in da)}')
        elif k == 'LIST':
            self.sag(f'+OK {a[0]} {m.groesse}' if m else '\r\n'.join(['+OK'] + [f'{i} {x.groesse}' for i, x in da] + ['.']))
        elif k == 'UIDL':
            if not box.uidl_geht:
                self.sag('-ERR unbekannt')
            else:
                self.sag(f'+OK {a[0]} {m.uid}' if m else '\r\n'.join(['+OK'] + [f'{i} {x.uid}' for i, x in da] + ['.']))
        elif k == 'TOP' and box.top == 'fehlt':
            self.sag('-ERR unbekannt')
        elif k == 'TOP' and box.top == 'haengt':
            time.sleep(3)
            return True
        elif k == 'TOP' and box.top != 'ganz':
            self.sag('+OK')
            self.raus(m.kopf + b'\r\n.\r\n')
        elif k in ('RETR', 'TOP'):
            self.sag('+OK')
            gesendet = 0
            for b in m.bloecke():
                self.raus(punkte(b, True))
                gesendet += len(b)
                if box.abbruch_nach and gesendet >= box.abbruch_nach:
                    return True
            self.raus(b'.\r\n')
        elif k == 'DELE':
            self.weg.add(int(a[0]))
            self.sag('+OK')
        elif k == 'RSET':
            self.weg.clear()
            self.sag('+OK')
        elif k == 'NOOP':
            self.sag('+OK')
        elif k == 'QUIT':
            if box.quit_fehler:
                self.sag('-ERR Löschen gescheitert')
                return True
            fort = [self.stand[i - 1] for i in self.weg]
            with box.riegel:
                box.n = [x for x in box.n if not any(x is f for f in fort)]
            self.sag('+OK')
            return True
        else:
            self.sag('-ERR unbekannt')
        return False


class Clientmodul(socketserver.ThreadingTCPServer):
    daemon_threads, allow_reuse_address, block_on_close = True, True, False

    def __init__(self, boxen: dict, zert='', schluessel=''):
        super().__init__(('127.0.0.1', 0), Sitzung)
        self.boxen, self.ctx = boxen, None
        if zert:
            self.ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
            self.ctx.load_cert_chain(zert, schluessel)
        self.port = self.server_address[1]
        threading.Thread(target=self.serve_forever, args=(0.05,), daemon=True).start()

    def handle_error(self, request, client_address):
        pass
