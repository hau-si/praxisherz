"""KIM-Adressen im Verzeichnisdienst der Telematikinfrastruktur (VZD) suchen, über den LDAP-Proxy des Konnektors im Praxisnetz.

Grundlage: gemSpec_Kon 4.1.12 (LDAP-Proxy: nur Bind, Search, Unbind, Abandon) und 3.5 (Anmeldung höchstens mit Client-Zertifikat, nie mit
Name und Kennwort), gemSpec_VZD 4.1.1 (Basis dc=data,dc=vzd, höchstens 100 Treffer) und A_27744 bis A_27753 (Regeln für Clients):
- Verbunden wird nur für eine Suche, die gerade jemand ausgelöst hat; nie zur Überwachung, nie von selbst, nie eine Gesamtauslese.
- Höchstens eine Verbindung zugleich (Sperre in DIENST), danach sofort schließen.
- Nach Fehlversuchen eine steigende Wartezeit von 5 Sekunden bis 5 Minuten; eine Abfrage dauert höchstens 30 Sekunden.
- Antworten werden höchstens 5 Minuten aufgehoben, nur im Arbeitsspeicher (/run).

Ablauf: Das Webinterface (KimSuche.php als ph-core, ohne Netz) legt auftrag-<Sitzung>-<Nummer>.json in ORDNER, praxisherz-kim-suche.path startet
diesen Dienst (root). Zugang und Schlüssel bleiben bei root. Suchwörter und Treffer stehen nie in Protokoll, Journal oder Datenbank.

An einem echten Konnektor ist das noch nicht geprüft.
"""
from __future__ import annotations

import base64
import binascii
import contextlib
import fcntl
import hashlib
import ipaddress
import json
import os
import pwd
import re
import secrets
import socket
import ssl
import stat
import subprocess
import time
from pathlib import Path

from . import postfach

ORDNER = Path(os.environ.get('PRAXISHERZ_KIM_SUCHE', '/run/praxisherz/kimsuche'))                  # gehört ph-core: Aufträge und Ergebnisse
DIENST = Path(os.environ.get('PRAXISHERZ_KIM_SUCHE_DIENST', '/run/praxisherz/kimsuche-dienst'))    # nur root: Sperre, Wartezeit, Gemerktes
OPENSSL = os.environ.get('PRAXISHERZ_OPENSSL', '/usr/bin/openssl')
BASIS = 'dc=data,dc=vzd'
LEBEN = 300                      # Sekunden, so lange gelten Ergebnis und Gemerktes höchstens
FRIST = 28                       # Sekunden für eine ganze Abfrage samt Verbindung
VERBINDEN = 8
WARTEN = (5, 300)                # Wartezeit nach Fehlversuchen: kleinste und größte
VERALTET = 90                    # so lange wartet die Seite; ein älterer Auftrag wird nicht mehr ausgeführt
TREFFER = 100
MAX_NACHRICHT = 1 << 20          # Bytes je LDAP-Nachricht
MAX_GESAMT = 8 << 20
MAX_WERTE = 2000                 # Werte je Attribut
MAX_KIM = 20                     # KIM-Adressen je Treffer
P12_MAX = 65536
AUFTRAG = re.compile(r'^auftrag-([0-9a-f]{32}-[0-9a-f]{32})\.json$')
ATTRIBUTE = ('displayName', 'cn', 'sn', 'givenName', 'organization', 'streetAddress', 'postalCode', 'l', 'specialization', 'entryType', 'professionOID', 'mail', 'kimData')
ZUSATZ = 'nur für bestimmte Anwendungen'
# Anreden, Titel und „Praxis“ stehen im Verzeichnis mal so, mal so; sie zählen nur, wenn sonst nichts dasteht.
FUELL = {'dr', 'dr.', 'med', 'med.', 'dent', 'dent.', 'prof', 'prof.', 'dipl', 'dipl.', 'herr', 'frau', 'praxis', 'und', 'u.', '&', '-', 'der', 'die', 'für'}


class Fehler(Exception):
    """Meldung für die Oberfläche."""


class Gestoert(Fehler):
    """Die Verbindung kam nicht zustande oder brach ab: zählt für die Wartezeit."""


# ---- Einstellung (Einrichtung → Verbindungen → KIM → Konnektor) ------------------------------------------------------
def setzen(alt: dict | None, d: dict) -> dict:
    alt = alt or {}
    host = str(d.get('host') or '').strip().lower()
    if not postfach.HOST.match(host):
        raise Fehler('Adresse des Konnektors fehlt oder ist ungültig (IP-Adresse oder Name).')
    sicher = d.get('sicher')
    if sicher not in ('tls', 'ohne'):
        raise Fehler('Verschlüsselung bitte wählen.')
    port = str(d.get('port') or '').strip() or ('636' if sicher == 'tls' else '389')
    if not re.fullmatch(r'[0-9]{1,5}', port) or not 1 <= int(port) <= 65535:
        raise Fehler('Port bitte als Zahl von 1 bis 65535.')
    if sicher == 'ohne' and int(port) != 389:
        raise Fehler('Unverschlüsselt geht es nur über Port 389.')
    if sicher == 'tls' and int(port) == 389:
        raise Fehler('Port 389 ist unverschlüsselt. Mit Verschlüsselung ist es meist Port 636.')
    neu = {'host': host, 'port': int(port), 'sicher': sicher, 'abdruck': '', 'client_pem': '', 'client_bis': 0}
    if sicher == 'tls':
        if (alt.get('host'), alt.get('port')) == (host, int(port)):
            neu['abdruck'] = alt.get('abdruck', '')
        if d.get('p12'):
            neu['client_pem'], neu['client_bis'] = client_zertifikat(d.get('p12'), d.get('kennwort', ''))
        elif d.get('client_entfernen') is not True:
            neu['client_pem'], neu['client_bis'] = alt.get('client_pem', ''), alt.get('client_bis', 0)
    return neu


def normal(k) -> dict | None:
    if not isinstance(k, dict) or not isinstance(k.get('host'), str) or not isinstance(k.get('port'), int) or k.get('sicher') not in ('tls', 'ohne'):
        return None
    return k


def bereit(k: dict | None) -> bool:
    """Kann gesucht werden? Mit Verschlüsselung erst, wenn das Zertifikat des Konnektors bestätigt ist."""
    return bool(k) and (k['sicher'] == 'ohne' or bool(postfach.ABDRUCK.match(str(k.get('abdruck') or ''))))


def ansicht(k: dict | None) -> dict | None:
    """Für den Status: nie Schlüssel oder Zertifikat."""
    return {**{f: k.get(f) for f in ('host', 'port', 'sicher', 'abdruck')}, 'client_gesetzt': bool(k.get('client_pem')), 'client_bis': int(k.get('client_bis') or 0)} if k else None


def client_zertifikat(p12, kennwort) -> tuple[str, int]:
    """PKCS#12-Datei (base64) in Schlüssel und Zertifikat wandeln, ohne etwas auf die Platte zu legen. Liefert (PEM, gültig bis)."""
    try:
        roh = base64.b64decode(p12, validate=True) if isinstance(p12, str) and len(p12) <= P12_MAX * 4 // 3 + 4 else b''
    except (binascii.Error, ValueError):
        roh = b''
    if not roh or len(roh) > P12_MAX:
        raise Fehler('Client-Zertifikat: bitte die .p12-Datei aus dem Konnektor wählen (höchstens 64 KB).')
    if not isinstance(kennwort, str) or len(kennwort) > 300 or postfach.STEUER.search(kennwort):
        raise Fehler('Kennwort des Client-Zertifikats ungültig.')
    aus = None
    for alt in ([], ['-legacy']):                     # ältere Konnektoren verschlüsseln die Datei mit RC2 oder 3DES
        lesen, schreiben = os.pipe()
        try:
            os.write(schreiben, kennwort.encode() + b'\n')
            os.close(schreiben)
            aus = subprocess.run([OPENSSL, 'pkcs12', '-nodes', '-passin', f'fd:{lesen}', *alt], input=roh, capture_output=True, timeout=20, pass_fds=(lesen,))
        except (OSError, subprocess.SubprocessError) as e:
            raise Fehler('Das Client-Zertifikat ließ sich nicht lesen.') from e
        finally:
            os.close(lesen)
        if aus.returncode == 0:
            break
        if b'invalid password' in aus.stderr:
            raise Fehler('Das Kennwort passt nicht zum Client-Zertifikat.')
    if aus.returncode != 0:
        raise Fehler('Das Client-Zertifikat ließ sich nicht lesen. Bitte Datei und Kennwort prüfen.')
    text = aus.stdout.decode('ascii', 'replace')
    schluessel = re.findall(r'-----BEGIN (?:[A-Z]+ )?PRIVATE KEY-----[A-Za-z0-9+/=\s]+-----END (?:[A-Z]+ )?PRIVATE KEY-----', text)
    karten = re.findall(r'-----BEGIN CERTIFICATE-----[A-Za-z0-9+/=\s]+-----END CERTIFICATE-----', text)
    if len(schluessel) != 1 or not karten:
        raise Fehler('In der Datei fehlt der Schlüssel oder das Zertifikat. Bitte im Konnektor als PKCS#12 (.p12) exportieren.')
    for karte in karten[:10]:
        pem = karte + '\n' + schluessel[0] + '\n'
        try:
            _laden(ssl.SSLContext(ssl.PROTOCOL_TLS_CLIENT), pem)
        except (ssl.SSLError, OSError):
            continue                                  # Zertifikat des Ausstellers
        r = subprocess.run([OPENSSL, 'x509', '-noout', '-enddate'], input=karte.encode(), capture_output=True, timeout=10)
        try:
            bis = int(ssl.cert_time_to_seconds(r.stdout.decode('ascii', 'replace').strip().partition('=')[2]))
        except ValueError:
            bis = 0
        if 0 < bis < time.time():
            raise Fehler('Dieses Client-Zertifikat ist abgelaufen. Bitte im Konnektor ein neues erzeugen.')
        return pem, bis
    raise Fehler('Schlüssel und Zertifikat in der Datei passen nicht zusammen.')


def _laden(ctx: ssl.SSLContext, pem: str) -> None:
    """Python liest Client-Zertifikate nur aus Dateien: eine namenlose im Arbeitsspeicher, nie auf der Platte."""
    fd = os.memfd_create('kim-client', os.MFD_CLOEXEC)
    try:
        os.write(fd, pem.encode())
        ctx.load_cert_chain(f'/proc/self/fd/{fd}')
    finally:
        os.close(fd)


# ---- BER (X.690): nur, was LDAP braucht; feste Längen, harte Grenzen ---------------------------------------------------
def _ber(tag: int, inhalt: bytes) -> bytes:
    n = len(inhalt)
    if n < 128:
        return bytes((tag, n)) + inhalt
    laenge = n.to_bytes((n.bit_length() + 7) // 8, 'big')
    return bytes((tag, 128 | len(laenge))) + laenge + inhalt


def _text(s: str, tag: int = 0x04) -> bytes:
    return _ber(tag, s.encode('utf-8'))


def _zahl(n: int, tag: int = 0x02) -> bytes:
    return _ber(tag, n.to_bytes(n.bit_length() // 8 + 1, 'big'))


def _kopf(b: bytes, i: int) -> tuple[int, int, int] | None:
    """(Tag, Beginn des Inhalts, Länge) an der Stelle i; None = es fehlen noch Bytes."""
    if len(b) < i + 2:
        return None
    tag, n = b[i], b[i + 1]
    if tag & 0x1f == 0x1f:
        raise Gestoert('Der Konnektor hat unverständlich geantwortet.')
    if n < 128:
        return tag, i + 2, n
    n &= 127
    if not 1 <= n <= 4:                               # unbestimmte und übergroße Längen erlaubt LDAP nicht
        raise Gestoert('Der Konnektor hat unverständlich geantwortet.')
    if len(b) < i + 2 + n:
        return None
    return tag, i + 2 + n, int.from_bytes(b[i + 2:i + 2 + n], 'big')


def _teile(b: bytes, hoechstens: int = MAX_WERTE) -> list[tuple[int, bytes]]:
    """Alle Elemente eines Inhalts nebeneinander (nicht verschachtelt)."""
    aus, i = [], 0
    while i < len(b):
        k = _kopf(b, i)
        if k is None or k[1] + k[2] > len(b) or len(aus) >= hoechstens:
            raise Gestoert('Der Konnektor hat unverständlich geantwortet.')
        aus.append((k[0], b[k[1]:k[1] + k[2]]))
        i = k[1] + k[2]
    return aus


# ---- Filter (binär, deshalb ohne Sonderzeichen-Fallen) -----------------------------------------------------------------
def _und(*f: bytes) -> bytes:
    return _ber(0xa0, b''.join(f))


def _oder(*f: bytes) -> bytes:
    return f[0] if len(f) == 1 else _ber(0xa1, b''.join(f))


def _gleich(feld: str, wert: str) -> bytes:
    return _ber(0xa3, _text(feld) + _text(wert))


def _teilwort(feld: str, wert: str, tag: int = 0x81) -> bytes:
    """tag 0x80 = beginnt mit, 0x81 = enthält."""
    return _ber(0xa4, _text(feld) + _ber(0x30, _text(wert, tag)))


def _schreibweisen(wort: str) -> list[str]:
    ohne = wort.translate(str.maketrans({'ä': 'ae', 'ö': 'oe', 'ü': 'ue', 'ß': 'ss', 'Ä': 'Ae', 'Ö': 'Oe', 'Ü': 'Ue'}))
    return [wort] if ohne == wort else [wort, ohne]


def frage_pruefen(d) -> dict:
    """{'kim': Adresse} oder {'name', 'ort', 'plz'}; wirft Fehler. Dieselben Regeln stehen in KimSuche.php."""
    if not isinstance(d, dict):
        raise Fehler('Anfrage ungültig.')
    if d.get('kim'):
        kim = str(d['kim']).strip().lower()
        if len(kim) > 200 or not postfach.KIM_ADRESSE.match(kim):
            raise Fehler('Das ist keine vollständige KIM-Adresse.')
        return {'kim': kim}
    w = {k: ' '.join(postfach.STEUER.sub(' ', str(d.get(k) or '')).split())[:100] for k in ('name', 'ort', 'plz')}
    if w['plz'] and not re.fullmatch(r'[0-9]{2,5}', w['plz']):
        raise Fehler('Die Postleitzahl besteht aus 2 bis 5 Ziffern.')
    if max(len(w['name']), len(w['ort'])) < 3 and len(w['plz']) < 5:
        raise Fehler('Bitte mindestens 3 Zeichen eingeben.')
    return w


def _woerter(text: str) -> list[str]:
    alle = [x for x in re.split(r'[\s,;/()"*]+', text) if x]
    gut = [x for x in alle if x.lower() not in FUELL and len(x) >= 2]
    return (gut or alle)[:6]


def filter_bauen(frage: dict) -> bytes:
    if 'kim' in frage:
        # gemSpec_VZD A_23819: „mail“ ist das Feld für die Suche nach der Adresse, komLeData ausdrücklich nicht
        return _gleich('mail', frage['kim'])
    teile = [_ber(0x87, b'mail')]                     # nur Einträge mit KIM-Adresse, damit die 100 Treffer nicht an andere gehen
    for wort in _woerter(frage['name']):
        teile.append(_oder(*(_teilwort(feld, s) for s in _schreibweisen(wort) for feld in ('displayName', 'cn', 'organization'))))
    for wort in _woerter(frage['ort']):
        teile.append(_oder(*(_teilwort('l', s) for s in _schreibweisen(wort))))
    if frage['plz']:
        teile.append(_gleich('postalCode', frage['plz']) if len(frage['plz']) == 5 else _teilwort('postalCode', frage['plz'], 0x80))
    if len(teile) < 2:
        raise Fehler('Bitte mindestens 3 Zeichen eingeben.')
    return _und(*teile)


# ---- LDAP --------------------------------------------------------------------------------------------------------------
class Verbindung:
    """Eine LDAP-Verbindung für genau eine Suche."""

    def __init__(self, k: dict, ende: float):
        self.ende, self.puffer, self.gesamt, self.sock = ende, b'', 0, None
        host, port, tls = k['host'], int(k['port']), k['sicher'] == 'tls'
        ziel = self._im_praxisnetz(host, port)
        try:
            self.sock = socket.create_connection((ziel, port), timeout=min(VERBINDEN, self._rest()))
            if tls:
                ctx = postfach.kontext('x')           # geprüft wird unten der bestätigte Abdruck: Konnektoren sind nie öffentlich beglaubigt
                if k.get('client_pem'):
                    _laden(ctx, k['client_pem'])
                self.sock = ctx.wrap_socket(self.sock, server_hostname=host)
                abdruck = str(k.get('abdruck') or '')
                if not abdruck:
                    raise postfach.Zertifikat(hashlib.sha256(self.sock.getpeercert(True)).hexdigest())
                postfach.abdruck_pruefen(self.sock, abdruck)
        except ssl.SSLError as e:
            self.zu()
            raise _tls_fehler(e, bool(k.get('client_pem'))) from None
        except OSError:
            self.zu()
            raise Gestoert('Der Konnektor ist nicht erreichbar (Adresse und Port prüfen).') from None
        except BaseException:
            self.zu()
            raise
        self.client, self.tls = bool(k.get('client_pem')), tls

    @staticmethod
    def _im_praxisnetz(host: str, port: int) -> str:
        """Nur zu Adressen im eigenen Netz, auch verschlüsselt. Verbunden wird mit der geprüften Adresse."""
        try:
            adressen = [a[4][0] for a in socket.getaddrinfo(host, port, type=socket.SOCK_STREAM)]
        except (OSError, UnicodeError):
            raise Gestoert('Der Name des Konnektors lässt sich nicht auflösen.') from None
        for a in adressen:
            ip = ipaddress.ip_address(a.split('%')[0])
            if not (ip.is_private or ip.is_loopback or ip.is_link_local) or ip.is_unspecified:
                raise Fehler('Der Konnektor muss eine Adresse im Praxisnetz haben.')
        return adressen[0]

    def _rest(self) -> float:
        rest = self.ende - time.monotonic()
        if rest <= 0:
            raise Gestoert('Das KIM-Verzeichnis hat zu lange nicht geantwortet.')
        return rest

    def _abbruch(self) -> Gestoert:
        """Bei TLS 1.3 lehnt der Konnektor das Client-Zertifikat erst nach dem Aufbau ab, und die Begründung geht dabei manchmal verloren."""
        if self.tls and not self.gesamt:
            return Gestoert('Der Konnektor hat die Verbindung sofort beendet. Wahrscheinlich ' + ('nimmt er das Client-Zertifikat nicht an.' if self.client
                            else 'verlangt er eine Anmeldung mit Client-Zertifikat.'))
        return Gestoert('Die Verbindung zum Konnektor brach ab.')

    def senden(self, nummer: int, was: bytes) -> None:
        try:
            self.sock.settimeout(self._rest())
            self.sock.sendall(_ber(0x30, _zahl(nummer) + was))
        except ssl.SSLError as e:
            raise _tls_fehler(e, self.client) from None
        except OSError:
            raise self._abbruch() from None

    def empfangen(self, nummer: int) -> tuple[int, bytes]:
        """Nächste Nachricht zu dieser Nummer: (Art, Inhalt)."""
        for _ in range(1000):
            teile = _teile(self._nachricht(), 3)
            if len(teile) < 2 or teile[0][0] != 0x02 or not 1 <= len(teile[0][1]) <= 4:
                raise Gestoert('Der Konnektor hat unverständlich geantwortet.')
            n, (art, inhalt) = int.from_bytes(teile[0][1], 'big'), teile[1]
            if n == 0 and art == 0x78:                # „Notice of Disconnection“
                raise Gestoert('Der Konnektor hat die Verbindung beendet. Ist er online?')
            if n == nummer:
                return art, inhalt
        raise Gestoert('Der Konnektor hat unverständlich geantwortet.')

    def _nachricht(self) -> bytes:
        while True:
            k = _kopf(self.puffer, 0)
            if k:
                if k[0] != 0x30 or k[2] > MAX_NACHRICHT:
                    raise Gestoert('Der Konnektor hat unverständlich geantwortet.')
                if len(self.puffer) >= k[1] + k[2]:
                    aus, self.puffer = self.puffer[k[1]:k[1] + k[2]], self.puffer[k[1] + k[2]:]
                    return aus
            try:
                self.sock.settimeout(self._rest())
                neu = self.sock.recv(65536)
            except TimeoutError:
                raise Gestoert('Das KIM-Verzeichnis hat zu lange nicht geantwortet.') from None
            except ssl.SSLError as e:
                raise _tls_fehler(e, self.client) from None
            except OSError:
                raise self._abbruch() from None
            self.gesamt += len(neu)
            if not neu:
                raise self._abbruch()
            if self.gesamt > MAX_GESAMT:
                raise Gestoert('Der Konnektor hat zu viel geantwortet.')
            self.puffer += neu

    def zu(self, abmelden: bool = False, abbrechen: int = 0) -> None:
        if not self.sock:
            return
        with contextlib.suppress(OSError, ValueError):
            self.sock.settimeout(2)
            if abbrechen:
                self.sock.sendall(_ber(0x30, _zahl(abbrechen + 1) + _zahl(abbrechen, 0x50)))      # Abandon
            if abmelden:
                self.sock.sendall(_ber(0x30, _zahl(9) + b'\x42\x00'))                             # Unbind
        with contextlib.suppress(OSError):
            self.sock.close()
        self.sock = None


def _tls_fehler(e: ssl.SSLError, client: bool) -> Gestoert:
    grund = str(getattr(e, 'reason', '') or '').upper()
    if any(w in grund for w in ('CERTIFICATE_REQUIRED', 'HANDSHAKE_FAILURE', 'BAD_CERTIFICATE', 'UNKNOWN_CA', 'CERTIFICATE_UNKNOWN', 'ACCESS_DENIED', 'CERTIFICATE_EXPIRED')):
        return Gestoert('Der Konnektor nimmt das Client-Zertifikat nicht an. Bitte ein im Konnektor erzeugtes eintragen.' if client
                        else 'Der Konnektor verlangt eine Anmeldung mit Client-Zertifikat.')
    return Gestoert('Die verschlüsselte Verbindung zum Konnektor kam nicht zustande (Port und Verschlüsselung prüfen).')


def _ergebnis(inhalt: bytes) -> int:
    teile = _teile(inhalt, 20)
    if not teile or teile[0][0] != 0x0a or not 1 <= len(teile[0][1]) <= 4:
        raise Gestoert('Der Konnektor hat unverständlich geantwortet.')
    return int.from_bytes(teile[0][1], 'big')


def _ablehnung(code: int) -> Fehler:
    if code in (51, 52):
        return Gestoert('Das KIM-Verzeichnis ist gerade nicht erreichbar. Ist der Konnektor online?')
    if code in (8, 13, 48, 49, 50):
        return Gestoert('Der Konnektor lehnt den Zugriff auf das KIM-Verzeichnis ab (Einstellungen für Clientsysteme prüfen).')
    return Gestoert(f'Das KIM-Verzeichnis hat die Suche abgelehnt (Meldung {code}).')


def _abfragen(k: dict, filterteil: bytes) -> tuple[list[dict], bool]:
    """Verbinden, anonym anmelden, einmal suchen, abmelden. Liefert (Einträge, gibt es mehr?)."""
    v = Verbindung(k, time.monotonic() + FRIST)
    offen = 0
    gut = False
    try:
        v.senden(1, _ber(0x60, _zahl(3) + _text('') + _text('', 0x80)))
        art, inhalt = v.empfangen(1)
        code = _ergebnis(inhalt) if art == 0x61 else -1
        if code != 0:
            raise _ablehnung(code)
        v.senden(2, _ber(0x63, _text(BASIS) + _zahl(2, 0x0a) + _zahl(0, 0x0a) + _zahl(TREFFER) + _zahl(25) + _ber(0x01, b'\x00') + filterteil
                         + _ber(0x30, b''.join(_text(a) for a in ATTRIBUTE))))
        offen = 2
        eintraege: list[dict] = []
        for _ in range(TREFFER + 200):
            art, inhalt = v.empfangen(2)
            if art == 0x64:
                if len(eintraege) >= TREFFER:
                    gut = True
                    return eintraege, True
                eintraege.append(_eintrag(inhalt))
            elif art == 0x65:
                offen = 0
                code = _ergebnis(inhalt)
                if code in (0, 4) or (code in (3, 11) and eintraege):
                    gut = True
                    return eintraege, code != 0
                if code == 32:
                    gut = True
                    return [], False
                raise _ablehnung(code)
            elif art != 0x73:                         # Verweise auf andere Server werden nie verfolgt
                raise Gestoert('Der Konnektor hat unverständlich geantwortet.')
        raise Gestoert('Der Konnektor hat unverständlich geantwortet.')
    finally:
        v.zu(abmelden=gut, abbrechen=offen)


def _eintrag(inhalt: bytes) -> dict:
    """SearchResultEntry → {Attribut klein: [Werte]}; „-“ steht im Verzeichnis für leer."""
    teile = _teile(inhalt, 3)
    if len(teile) != 2 or teile[1][0] != 0x30:
        raise Gestoert('Der Konnektor hat unverständlich geantwortet.')
    aus: dict = {}
    for tag, a in _teile(teile[1][1], 200):
        paar = _teile(a, 3) if tag == 0x30 else []
        if len(paar) != 2 or paar[0][0] != 0x04 or paar[1][0] != 0x31:
            raise Gestoert('Der Konnektor hat unverständlich geantwortet.')
        name = paar[0][1][:80].decode('ascii', 'replace').partition(';')[0].lower()
        werte = [_sauber(w[:1000].decode('utf-8', 'replace')) for t, w in _teile(paar[1][1]) if t == 0x04]
        aus.setdefault(name, []).extend(w for w in werte if w not in ('', '-'))
    return aus


def _sauber(s: str) -> str:
    """Ohne Steuer-, Richtungs- und Nullbreitenzeichen, höchstens 200 Zeichen."""
    return ' '.join(re.sub(r'[\x00-\x1f\x7f-\x9f\u200b-\u200f\u2028-\u202e\u2060-\u2069\ufeff]', ' ', s).split())[:200]


# ---- Treffer -----------------------------------------------------------------------------------------------------------
# Fachgebiet der Einrichtung (gemSpec_VZD „specialization“, urn:psc:1.3.6.1.4.1.19376.3.276.1.5.4:<Kürzel>); nur eindeutige Kürzel
FACH = {'ALLG': 'Allgemeinmedizin', 'ANAE': 'Anästhesiologie', 'ARBE': 'Arbeitsmedizin', 'AUGE': 'Augenheilkunde', 'CHIR': 'Chirurgie', 'FRAU': 'Frauenheilkunde',
        'HAUT': 'Haut- und Geschlechtskrankheiten', 'HNOH': 'Hals-Nasen-Ohrenheilkunde', 'INNE': 'Innere Medizin', 'KARD': 'Kardiologie', 'KIJU': 'Kinder- und Jugendmedizin',
        'LABO': 'Labormedizin', 'MKZH': 'Zahnmedizin', 'NEPH': 'Nephrologie', 'NEUR': 'Neurologie', 'NUKL': 'Nuklearmedizin', 'ORTH': 'Orthopädie', 'PATH': 'Pathologie',
        'PNEU': 'Pneumologie', 'RADI': 'Radiologie', 'RHEU': 'Rheumatologie', 'UROL': 'Urologie'}
# Berufsgruppen und Einrichtungen (gemSpec_VZD Tab_VZD_Mapping_Eintragstyp_und_ProfessionOID), 1.2.276.0.76.4.<Nummer>
BERUF = {30: 'Ärztin/Arzt', 31: 'Zahnärztin/Zahnarzt', 32: 'Apotheker/-in', 45: 'Psychotherapeut/-in', 46: 'Psychologische/-r Psychotherapeut/-in',
         47: 'Kinder- und Jugendlichenpsychotherapeut/-in', 235: 'Hebamme', 236: 'Physiotherapeut/-in', 274: 'Ergotherapeut/-in', 275: 'Logopäde/Logopädin',
         276: 'Podologe/Podologin',
         50: 'Arztpraxis', 51: 'Zahnarztpraxis', 52: 'Psychotherapiepraxis', 53: 'Krankenhaus', 54: 'Apotheke', 55: 'Krankenhausapotheke', 245: 'Pflege', 246: 'Geburtshilfe',
         247: 'Physiotherapie', 255: 'Öffentlicher Gesundheitsdienst', 256: 'Arbeitsmedizin', 257: 'Vorsorge und Rehabilitation', 278: 'Ergotherapie', 279: 'Logopädie',
         280: 'Podologie', 281: 'Ernährungstherapie', 210: 'Kassenärztliche Vereinigung', 59: 'Krankenkasse'}


def _fach(e: dict) -> str:
    for s in e.get('specialization', []):
        m = re.fullmatch(r'urn:psc:1\.3\.6\.1\.4\.1\.19376\.3\.276\.1\.5\.4: ?([A-Z]{3,4})', s)
        if m and m[1] in FACH:
            return FACH[m[1]]
        if s == 'urn:as:1.2.276.0.76.5.514:011001':
            return 'Allgemeinmedizin'
    return _beruf(e)


def _beruf(e: dict) -> str:
    for o in e.get('professionoid', []):
        m = re.fullmatch(r'1\.2\.276\.0\.76\.4\.([0-9]{1,4})', o)
        if m and int(m[1]) in BERUF:
            return BERUF[int(m[1])]
    return ''


def _kim(e: dict) -> list[dict]:
    """KIM-Adressen; was nur bestimmte Anwendungen versteht (Kennzeichen in kimData), steht hinten und trägt einen Zusatz."""
    adressen: dict = {}
    for m in e.get('mail', []):
        adressen.setdefault(m.lower(), '')
    for d in e.get('kimdata', []):
        teile = [x.strip() for x in d.split(',')]
        adressen[teile[0].lower()] = ZUSATZ if len(teile) > 2 and teile[2] else ''
    gut = [{'adresse': a, 'zusatz': z} for a, z in adressen.items() if postfach.KIM_ADRESSE.match(a)]
    return sorted(gut, key=lambda x: x['zusatz'] != '')[:MAX_KIM]


def treffer(eintraege: list[dict]) -> list[dict]:
    aus = []
    for e in eintraege:
        eins = lambda *felder, e=e: next((w for f in felder for w in e.get(f, [])), '')      # noqa: E731
        typ, kim = eins('entrytype'), _kim(e)
        name = eins('displayname', 'cn', 'organization') or ', '.join(x for x in (eins('sn'), eins('givenname')) if x)
        if typ == '2' or not kim or not name:         # 2 = Versicherte: nie
            continue
        aus.append({'name': name, 'strasse': eins('streetaddress', 'street'), 'plz': eins('postalcode'), 'ort': eins('l', 'localityname'),
                    'art': 'person' if typ == '1' else 'einrichtung', 'fach': _fach(e), 'beruf': _beruf(e), 'kim': kim})
    return sorted(aus, key=lambda t: (t['kim'][0]['zusatz'] != '', t['art'] == 'person', t['name'].lower(), t['ort'].lower()))


# ---- Regeln für Clients: eine Verbindung, Wartezeit, kurz merken -------------------------------------------------------
@contextlib.contextmanager
def _einzeln():
    """Höchstens eine Verbindung zugleich, auch zwischen Suche und „Verbindung prüfen“."""
    fd = os.open(DIENST / 'sperre', os.O_RDWR | os.O_CREAT | os.O_NOFOLLOW | os.O_CLOEXEC, 0o600)
    try:
        ende = time.monotonic() + FRIST + 15
        while True:
            try:
                fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
                break
            except BlockingIOError:
                if time.monotonic() > ende:
                    raise Fehler('Es läuft noch eine andere Suche. Bitte gleich noch einmal versuchen.') from None
                time.sleep(0.2)
        yield
    finally:
        os.close(fd)


def _json(pfad: Path) -> dict:
    try:
        d = json.loads(pfad.read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return {}
    return d if isinstance(d, dict) else {}


def _schreiben(pfad: Path, d: dict) -> None:
    tmp = pfad.with_name('.neu-' + secrets.token_hex(8))
    fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
    with os.fdopen(fd, 'w', encoding='utf-8') as f:
        json.dump(d, f, ensure_ascii=False)
    os.replace(tmp, pfad)


def _ziel(k: dict) -> str:
    return hashlib.sha256(json.dumps([k['host'], k['port'], k['sicher'], k.get('abdruck'), k.get('client_pem')]).encode()).hexdigest()[:32]


def wartezeit(fehlversuche: int) -> int:
    """Nach den ersten beiden Fehlversuchen die kleinste, danach jeweils doppelt so lang bis zur größten."""
    return min(WARTEN[1], WARTEN[0] * 2 ** max(0, min(fehlversuche, 12) - 2))


def _mit_regeln(k: dict, filterteil: bytes) -> tuple[list[dict], bool]:
    """Nur unter _einzeln(): Wartezeit einhalten, abfragen, Fehlversuche zählen."""
    datei, ziel = DIENST / 'warten.json', _ziel(k)
    w = _json(datei)
    if w.get('ziel') != ziel:
        w = {}
    rest = min(float(w.get('bis') or 0) - time.time(), WARTEN[1])
    if rest > WARTEN[0]:
        raise Fehler(f'Der Konnektor war zuletzt nicht erreichbar. Nächster Versuch in {_dauer(rest)}.')
    if rest > 0:
        time.sleep(rest)
    try:
        aus = _abfragen(k, filterteil)
    except Gestoert:
        n = int(w.get('zahl') or 0) + 1
        _schreiben(datei, {'ziel': ziel, 'zahl': n, 'bis': time.time() + wartezeit(n)})
        raise
    datei.unlink(missing_ok=True)
    return aus


def _dauer(sekunden: float) -> str:
    return f'{max(2, int(sekunden) + 1)} Sekunden' if sekunden < 90 else f'{round(sekunden / 60)} Minuten'


def suchen(k: dict | None, d) -> dict:
    """Eine Suche ausführen. Liefert {'stand': 'fertig', 'treffer', 'mehr', 'satz'}; wirft Fehler."""
    frage = frage_pruefen(d)
    if not bereit(k):
        raise Fehler('Die Suche im KIM-Verzeichnis ist nicht eingerichtet (Einrichtung → Verbindungen → KIM → Konnektor).')
    filterteil = filter_bauen(frage)
    merk = DIENST / ('merk-' + hashlib.sha256(_ziel(k).encode() + filterteil).hexdigest() + '.json')
    with _einzeln():
        alt = _json(merk)
        if 0 <= time.time() - float(alt.get('zeit') or 0) < LEBEN - 5 and isinstance(alt.get('treffer'), list):
            liste, mehr = alt['treffer'], alt.get('mehr') is True
        else:
            try:
                eintraege, mehr = _mit_regeln(k, filterteil)
            except postfach.Zertifikat:
                raise Fehler('Der Konnektor zeigt ein anderes Zertifikat als das bestätigte. '
                             'Ein Admin muss es unter Einrichtung → Verbindungen → KIM → Konnektor prüfen.') from None
            liste = treffer(eintraege)
            _schreiben(merk, {'zeit': int(time.time()), 'treffer': liste, 'mehr': mehr})
    satz = ('Es gibt noch mehr Treffer. Bitte genauer suchen, zum Beispiel mit Ort.' if mehr else
            '' if liste else 'Diese KIM-Adresse steht nicht im KIM-Verzeichnis.' if 'kim' in frage else
            'Im KIM-Verzeichnis wurde nichts gefunden. Versuchen Sie es mit weniger Wörtern.')
    return {'stand': 'fertig', 'treffer': liste, 'mehr': mehr, 'satz': satz}


def pruefen(k: dict, eigene: str = '') -> str:
    """„Verbindung prüfen“, nur auf Klick: eine echte Suche nach der eigenen KIM-Adresse. Wirft Fehler oder postfach.Zertifikat."""
    adresse = eigene or 'praxis@beispiel.kim.telematik'
    with _einzeln():
        eintraege, _ = _mit_regeln(k, _gleich('mail', adresse))
    if not eigene:
        return 'Verbindung in Ordnung. Das KIM-Verzeichnis antwortet.'
    return 'Verbindung in Ordnung. ' + ('Ihre KIM-Adresse steht im KIM-Verzeichnis.' if treffer(eintraege)
                                            else 'Ihre eigene KIM-Adresse wurde im KIM-Verzeichnis aber nicht gefunden.')


# ---- Dienst praxisherz-kim-suche.service ---------------------------------------------------------------------------------
def _auftrag(pfad: Path, uid: int) -> tuple[bytes, float] | None:
    """Auftrag lesen und in jedem Fall löschen, bevor gesucht wird."""
    aus = None
    try:
        fd = os.open(pfad, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
        try:
            info = os.fstat(fd)
            if stat.S_ISREG(info.st_mode) and info.st_uid == uid and info.st_size <= 4096:
                aus = os.read(fd, 4096), info.st_mtime
        finally:
            os.close(fd)
    except OSError:
        pass
    try:
        pfad.unlink(missing_ok=True)
    except IsADirectoryError:
        os.rename(pfad, pfad.with_name('.weg-' + secrets.token_hex(8)))      # sonst liefe die Pfad-Einheit im Kreis
    return aus


def _ablegen(kennung: str, daten: dict, uid: int, chown: bool) -> None:
    """Ergebnis nur für ph-core. Der Ordner gehört ph-core: neue Datei mit zufälligem Namen, nie einem Verweis folgen."""
    tmp = ORDNER / f'.neu-{secrets.token_hex(8)}'
    fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
    try:
        with os.fdopen(fd, 'w', encoding='utf-8', errors='replace') as f:
            json.dump({'zeit': int(time.time()), **daten}, f, ensure_ascii=False)
            f.flush()
            if chown:
                os.fchown(f.fileno(), uid, pwd.getpwuid(uid).pw_gid)
        os.replace(tmp, ORDNER / f'ergebnis-{kennung}.json')
    except BaseException:
        tmp.unlink(missing_ok=True)
        raise


def aufraeumen(alter: int = LEBEN) -> int:
    """Alles löschen, was zu lange liegt (Aufträge, Ergebnisse, Gemerktes, halbe Dateien); Sperre und Wartezeit bleiben."""
    zahl, jetzt = 0, time.time()
    for ordner in (ORDNER, DIENST):
        try:
            namen = os.listdir(ordner)
        except OSError:
            continue
        for n in namen:
            if ordner == DIENST and n in ('sperre', 'warten.json'):
                continue
            with contextlib.suppress(OSError):
                zeit = (ordner / n).lstat().st_mtime
                if jetzt - zeit >= alter or zeit > jetzt + 60:
                    (ordner / n).unlink()
                    zahl += 1
    return zahl


def lauf() -> int:
    """Wartende Aufträge der Reihe nach abarbeiten. Liefert ihre Zahl."""
    from . import verbindungen as v
    aufraeumen()
    uid, zahl = v.app_uid(), 0
    while zahl < 100:
        try:
            namen = [n for n in os.listdir(ORDNER) if AUFTRAG.match(n)]
        except OSError:
            return zahl
        if not namen:
            return zahl
        name = min(namen, key=lambda n: (_zeit(ORDNER / n), n))
        zahl += 1
        kennung = AUFTRAG.match(name).group(1)
        try:
            _ablegen(kennung, {'stand': 'laeuft'}, uid, v.CHOWN)      # vor dem Löschen des Auftrags: die Seite findet immer eins von beiden
        finally:
            a = _auftrag(ORDNER / name, uid)
        try:
            if a is None:
                raise Fehler('Anfrage ungültig.')
            if time.time() - a[1] > VERALTET:
                raise Fehler('Die Suche hat zu lange gewartet. Bitte noch einmal suchen.')
            ergebnis = suchen(normal(_json(v.ETC / 'konfiguration.json').get('kim_konnektor')), json.loads(a[0]))
        except Fehler as e:
            ergebnis = {'stand': 'fehler', 'satz': str(e)[:300]}
        except Exception as e:                        # nie ein Traceback ins Protokoll: er könnte Suchwörter enthalten
            ergebnis = {'stand': 'fehler', 'satz': f'Die Suche im KIM-Verzeichnis ging nicht ({type(e).__name__}).'}
        _ablegen(kennung, ergebnis, uid, v.CHOWN)
    return zahl


def _zeit(pfad: Path) -> float:
    try:
        return pfad.lstat().st_mtime
    except OSError:
        return 0.0
