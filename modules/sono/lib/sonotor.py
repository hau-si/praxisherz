"""Eingang für die Sonogeräte: nimmt die Verbindungen auf den beiden DICOM-Ports an, bevor die Programme aus dcmtk sie sehen.

Geprüft wird die erste Nachricht des Geräts (A-ASSOCIATE-RQ, DICOM PS3.8): sein eigener Name, der Name, unter dem es den Server anspricht, und die
Adresse, von der es kommt. Ist in Praxisherz eine IP-Adresse am Gerät eingetragen, gilt das Gerät nur von dort; ohne Adresse gelten wie früher die Namen.

- Bilder: Die geprüfte Verbindung geht unverändert an einen eigenen storescp (--inetd).
- Warteliste: wlmscpfs kann das nicht. Er lauscht auf einem wechselnden Port und kennt die Geräte nur unter Zufallsnamen, die je Start neu vergeben werden;
  hier wird der Servername dagegen getauscht. Wer den inneren Port direkt anspricht, bekommt nichts.

Ins Protokoll kommen nur Gerätenamen und Adressen, nie Patientendaten."""
from __future__ import annotations

import select
import socket
import struct
import subprocess
import threading
import time

ANFRAGE = 74                  # feste Länge vor den Einzelteilen: Kopf 6, Fassung 2, frei 2, Servername 16, Gerätename 16, frei 32
KOPF_ZEIT = 10                # Sekunden bis zur vollständigen ersten Nachricht
RUHE_ZEIT = 600               # so lange darf eine Verbindung ohne Daten offen bleiben
VERBINDUNGEN = 20             # gleichzeitig je Port …
JE_ADRESSE = 8                # … und je Adresse, damit ein einzelner Rechner die anderen nicht aussperrt
FEHLER_MAX, FEHLER_ZEIT = 20, 600       # so viele abgewiesene Anfragen je Adresse in dieser Zeit, danach wird sie eine Weile nicht mehr angehört


def _name(roh: bytes) -> str:
    return roh.decode('latin-1').strip(' \0')


def ablehnung(grund: int, dauerhaft: bool = True) -> bytes:
    """A-ASSOCIATE-RJ: 3 = Gerät unbekannt, 7 = Servername unbekannt; nicht dauerhaft = Server gerade ausgelastet oder voll."""
    return struct.pack('>BBIBBBB', 3, 0, 4, 0, 1 if dauerhaft else 2, 1 if dauerhaft else 3, grund if dauerhaft else 2)


def anfrage_lesen(s: socket.socket) -> tuple[str, str] | None:
    """(Servername, Gerätename) aus der ersten Nachricht oder None. Die Bytes bleiben in der Verbindung liegen."""
    ende = time.monotonic() + KOPF_ZEIT
    while True:
        rest = ende - time.monotonic()
        if rest <= 0 or not select.select([s], [], [], rest)[0]:
            return None
        b = s.recv(ANFRAGE, socket.MSG_PEEK)
        if len(b) >= ANFRAGE:
            break
        if not b or b[0] != 1:
            return None
        time.sleep(0.05)
    return (_name(b[10:26]), _name(b[26:42])) if b[0] == 1 else None


class Tor:
    """Ein Port. pruefen(Adresse, Servername, Gerätename) → '' = nicht erlaubt, sonst beliebiger Wert für weiter(); weiter(Verbindung, Wert) führt sie."""

    def __init__(self, port: int, pruefen, weiter, frei=lambda: True, log=print):
        self.port, self.pruefen, self.weiter, self.frei, self.log = port, pruefen, weiter, frei, log
        self.plaetze = threading.BoundedSemaphore(VERBINDUNGEN)
        self.fehler: dict[str, list[float]] = {}
        self.offen: dict[str, int] = {}
        self.sperre = threading.Lock()
        self.s: socket.socket | None = None

    def oeffnen(self) -> bool:
        """Port öffnen (mehrfach aufrufbar); False, wenn er belegt ist."""
        if self.s is not None:
            return True
        s = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
        try:
            s.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
            s.bind(('0.0.0.0', self.port))
            s.listen(20)
        except OSError:
            s.close()
            return False
        self.s = s
        threading.Thread(target=self._annehmen, args=(s,), daemon=True).start()
        return True

    def schliessen(self) -> None:
        s, self.s = self.s, None
        if s is not None:
            try:
                s.shutdown(socket.SHUT_RDWR)
            except OSError:
                pass
            s.close()

    def _annehmen(self, s: socket.socket) -> None:
        while self.s is s:
            try:
                c, wer = s.accept()
            except OSError:
                if self.s is s:
                    time.sleep(1)
                continue
            if not self._platz(wer[0]):
                c.close()
                continue
            try:
                c.setsockopt(socket.SOL_SOCKET, socket.SO_KEEPALIVE, 1)
                threading.Thread(target=self._fuehren, args=(c, wer[0]), daemon=True).start()
            except (OSError, RuntimeError):
                c.close()
                self._frei(wer[0])

    def _platz(self, ip: str) -> bool:
        with self.sperre:
            if self.offen.get(ip, 0) >= JE_ADRESSE or not self.plaetze.acquire(blocking=False):
                return False
            self.offen[ip] = self.offen.get(ip, 0) + 1
            return True

    def _frei(self, ip: str) -> None:
        with self.sperre:
            self.offen[ip] -= 1
            if not self.offen[ip]:
                del self.offen[ip]
            self.plaetze.release()

    def _fuehren(self, c: socket.socket, ip: str) -> None:
        try:
            jetzt = time.monotonic()
            alt = [t for t in self.fehler.get(ip, []) if jetzt - t < FEHLER_ZEIT]
            if len(alt) >= FEHLER_MAX:
                return
            namen = anfrage_lesen(c)
            if namen is None:
                return
            wert = self.pruefen(ip, *namen)
            if not wert:
                if len(self.fehler) > 1000:
                    self.fehler.clear()
                self.fehler[ip] = [*alt, jetzt]
                self._ablehnen(c, ablehnung(3))
            elif not self.frei():
                self._ablehnen(c, ablehnung(2, False))
            else:
                self.weiter(c, wert)
        except Exception as exc:                 # noqa: BLE001  eine Verbindung stört nie die anderen
            self.log(f'Verbindung eines Sonogeräts abgebrochen: {type(exc).__name__}')
        finally:
            c.close()
            self._frei(ip)

    @staticmethod
    def _ablehnen(c: socket.socket, antwort: bytes) -> None:
        c.settimeout(5)
        c.recv(65536)                            # die Anfrage abholen, sonst käme statt der Antwort nur ein Verbindungsabbruch an
        c.sendall(antwort)
        c.shutdown(socket.SHUT_WR)
        c.recv(1)


def stille(c: socket.socket) -> float:
    """Sekunden, seit denen auf dieser Verbindung in keiner Richtung Daten flossen (Linux: tcpi_last_data_sent, tcpi_last_data_recv)."""
    info = c.getsockopt(socket.IPPROTO_TCP, socket.TCP_INFO, 56)
    return min(struct.unpack_from('=I', info, 44)[0], struct.unpack_from('=I', info, 52)[0]) / 1000


def an_programm(befehl: list[str]):
    """weiter() für den Bildempfang: ein eigenes Programm je Verbindung, die Verbindung ist seine Standardeingabe."""
    def weiter(c: socket.socket, _wert) -> None:
        p = subprocess.Popen(befehl, stdin=c, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        try:
            while True:
                try:
                    p.wait(min(5, RUHE_ZEIT))
                    return
                except subprocess.TimeoutExpired:
                    if stille(c) >= RUHE_ZEIT:       # Gerät ausgeschaltet oder Kabel gezogen: storescp wartete ewig und belegte seinen Platz
                        return
        finally:
            if p.poll() is None:
                p.kill()
                p.wait()
    return weiter


def an_warteliste(port):
    """weiter() für die Warteliste: durchreichen an wlmscpfs (port() = sein Port), der Servername wird gegen den Wert von pruefen() getauscht."""
    def weiter(c: socket.socket, geheim: str) -> None:
        name = geheim.encode('ascii').ljust(16)
        with socket.create_connection(('127.0.0.1', port()), 5) as innen:
            c.settimeout(KOPF_ZEIT)
            kopf = b''
            while len(kopf) < ANFRAGE:
                teil = c.recv(ANFRAGE - len(kopf))
                if not teil:
                    return
                kopf += teil
            aussen_name = kopf[10:26]
            innen.sendall(kopf[:10] + name + kopf[26:])
            erste = True
            c.settimeout(60)
            innen.settimeout(60)
            while True:
                bereit = select.select([c, innen], [], [], RUHE_ZEIT)[0]
                if not bereit:
                    return
                for von, nach in ((c, innen), (innen, c)):
                    if von not in bereit:
                        continue
                    b = von.recv(65536)
                    if not b:
                        return
                    if von is innen and erste:   # Zusage nennt den Namen, den das Gerät kennt
                        b = b.replace(name, aussen_name, 1) if b[0] == 2 else b
                        erste = False
                    nach.sendall(b)
    return weiter
