"""SMS über den USB-Stick Huawei/Brovi E3372-325 am Server (Wunsch des Nutzers 24.12.2026: günstig, weit verbreitet, zusätzlich zum Quectel EC25).

Der Stick ist ein kleiner Router: Er meldet sich als Netzwerkkarte und bietet unter 192.168.8.1 eine Schnittstelle über http mit XML („HiLink“), über
die auch seine eigene Webseite SMS verschickt. Benutzt werden nur Verbindungen, die fest an seine Netzwerkkarte gebunden sind: Weder im Praxisnetz
noch im Internet kann ein anderes Gerät mit derselben Adresse antworten. Den Internetzugang des Sticks benutzt der Server nie; die mobile
Datenverbindung wird am Stick ausgeschaltet, damit bei einer reinen SMS-Karte keine Kosten entstehen.

Ältere Huawei-Sticks mit derselben Schnittstelle (Kennung 12d1) gehen ebenso, sind aber nicht vorgesehen. Einrichten und Umschalten: sms_stick.py.
Gemeinsames steht in sms_geraet.py. Nummern und Texte kommen nie in Meldungen oder ins Protokoll.
"""
from __future__ import annotations

import atexit
import base64
import hashlib
import hmac
import http.client
import os
import re
import secrets
import socket
import time
import xml.etree.ElementTree as ET
from datetime import datetime
from pathlib import Path
from xml.sax.saxutils import escape

from . import sms_geraet
from .sms_geraet import STEUER, Fehler, Unterwegs

HERSTELLER = '3566'             # Brovi/ZOWEE, so meldet sich der E3372-325
AELTER = '12d1'                 # Huawei; nur mit Netzwerkkarte, im Modem-Betrieb kümmert sich der ModemManager darum
TREIBER = ('cdc_ether', 'rndis_host', 'cdc_ncm')
NETZ = Path('/sys/class/net')
USB = Path('/sys/bus/usb/devices')
ADRESSE, PORT = '192.168.8.1', 80
FRIST = 10                      # Sekunden je Anfrage
WARTEN = 25                     # so lange wird auf „verschickt“ gewartet, danach fragt der nächste Lauf nach
PAUSE = 1.0
ALT = 6                         # so lange kann der Stick noch das Ergebnis der SMS davor zeigen
TEILE = 60                      # lange SMS: so lange können noch Teile fehlen
SEITEN = 10
EIN, AUS, ENTWURF = 1, 2, 3     # Ordner für SMS auf dem Stick
KEIN_RECHT, SITZUNG = 100003, (125001, 125002, 125003)
FALSCH = (108001, 108002, 108006, 108007)
BESCHAEFTIGT = (100004, 113018)
ANFANG = b'<?xml version="1.0" encoding="UTF-8"?><request>'
GSM7 = set('@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà^{}\\[~]|€')


# ---- Finden ---------------------------------------------------------------------------------------------------------------------------------

def _wert(datei: Path) -> str:
    try:
        return datei.read_text(encoding='ascii', errors='replace').strip()
    except OSError:
        return ''


def schnittstelle() -> str:
    """Name der Netzwerkkarte des Sticks, '' ohne."""
    try:
        namen = sorted(os.listdir(NETZ))
    except OSError:
        return ''
    for name in namen:
        teil = NETZ / name / 'device'
        if not teil.exists():
            continue
        if _wert(teil.resolve().parent / 'idVendor') in (HERSTELLER, AELTER) and os.path.basename(os.path.realpath(teil / 'driver')) in TREIBER:
            return name
    return ''


def steckt() -> bool:
    """Steckt der E3372-325, auch wenn er sich noch nicht als Netzwerkkarte gemeldet hat?"""
    try:
        return any(_wert(USB / x / 'idVendor') == HERSTELLER for x in os.listdir(USB))
    except OSError:
        return False


# ---- Einstellungen -----------------------------------------------------------------------------------------------------------------------------

def einstellen(alt: dict, d: dict, jetzt: int | None = None) -> dict:
    """Nur das Passwort des Sticks (freiwillig); leer = unverändert. passwort_zeit unterscheidet ein neu eingetragenes von einem schon abgelehnten."""
    neu = str(d.get('stick_passwort') or '')
    if len(neu) > 200 or STEUER.search(neu):
        raise Fehler('Passwort des Sticks ungültig.')
    if neu:
        return {'passwort': neu, 'passwort_zeit': int(jetzt or time.time())}
    return {k: alt[k] for k in ('passwort', 'passwort_zeit') if alt.get(k)}


# ---- Schnittstelle des Sticks --------------------------------------------------------------------------------------------------------------------

class Code(Exception):
    """Der Stick hat die Anfrage mit einer Fehlernummer abgelehnt (sie wurde also nicht ausgeführt)."""

    def __init__(self, nr: int) -> None:
        super().__init__(f'Fehler {nr}')
        self.nr = nr


def _raus(text: str) -> bytes:
    """Zeichen außerhalb der Grundebene (Emojis) erwartet der Stick als Ersatzpaar."""
    return ''.join(c if ord(c) < 0x10000 else ''.join(chr(0xd800 + (ord(c) - 0x10000 >> 10)) if h else chr(0xdc00 + (ord(c) - 0x10000 & 0x3ff)) for h in (1, 0))
                   for c in text).encode('utf-8', 'surrogatepass')


def _zeichen(m: re.Match) -> str:
    n = int(m[1][1:], 16) if m[1][0] in 'xX' else int(m[1])
    if n in (38, 60, 62):
        return m[0]
    return chr(n) if n <= 0x10ffff else ''


VERBOTEN = dict.fromkeys([z for z in range(32) if z not in (9, 10, 13)] + [0xfffe, 0xffff])   # in XML nicht erlaubte Zeichen


def lesen(roh: bytes) -> ET.Element:
    """Antwort als XML. Eine empfangene SMS darf den Empfang nie lahmlegen: Verbotene Zeichen fallen weg, Ersatzpaare werden ein Zeichen."""
    try:
        t = roh.decode('utf-8', 'surrogatepass')
    except UnicodeDecodeError:
        t = roh.decode('utf-8', 'replace')
    t = re.sub(r'&#([xX][0-9a-fA-F]{1,8}|[0-9]{1,8});', _zeichen, t.lstrip('\ufeff').strip())
    t = t.encode('utf-16', 'surrogatepass').decode('utf-16', 'replace')
    t = t.translate(VERBOTEN)
    if '<!DOCTYPE' in t or '<!ENTITY' in t:
        raise Fehler('Der Stick hat etwas Unerwartetes geantwortet.')
    try:
        return ET.fromstring(t.encode('utf-8'))
    except ET.ParseError:
        raise Fehler('Der Stick hat etwas Unerwartetes geantwortet.') from None


def _text(e: ET.Element | None, name: str) -> str:
    return (e.findtext(name) or '').strip() if e is not None else ''


def _verbinden(name: str) -> socket.socket:
    """Verbindung, die nur über die Netzwerkkarte des Sticks gehen kann."""
    s = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
    try:
        s.settimeout(FRIST)
        s.setsockopt(socket.SOL_SOCKET, socket.SO_BINDTODEVICE, name.encode() + b'\0')
        s.connect((ADRESSE, PORT))
    except OSError:
        s.close()
        raise
    return s


class Sitzung:
    """Jede Änderung braucht eine frische Marke; die Anmeldung mit Passwort nur, wenn der Stick sie verlangt."""

    def __init__(self, c: dict) -> None:
        self.c, self.cookie, self.marken, self.angemeldet = c, '', [], False
        self.name = schnittstelle()
        if not self.name:
            raise Fehler('Der Huawei-Stick ist noch nicht bereit. Dauert das länger als zwei Minuten: „Stick einrichten“ drücken, sonst einmal aus- und wieder einstecken.', True)

    def _roh(self, pfad: str, koerper: bytes | None = None, marke: str = '') -> ET.Element:
        v = http.client.HTTPConnection(ADRESSE, PORT, timeout=FRIST)
        try:
            try:
                v.sock = _verbinden(self.name)
            except OSError:
                raise Fehler('Der Huawei-Stick ist angeschlossen, antwortet aber nicht. Bitte „Stick einrichten“ drücken, sonst einmal aus- und wieder einstecken.', True) from None
            kopf = {'Connection': 'close', 'X-Requested-With': 'XMLHttpRequest'}
            if self.cookie:
                kopf['Cookie'] = self.cookie
            if marke:
                kopf['__RequestVerificationToken'] = marke
            if koerper is not None:
                kopf['Content-Type'] = 'application/x-www-form-urlencoded; charset=UTF-8'
            try:
                v.request('GET' if koerper is None else 'POST', f'/api/{pfad}', body=koerper, headers=kopf)
                r = v.getresponse()
                roh = r.read(2 * 1024 * 1024)
            except (OSError, http.client.HTTPException):
                raise Fehler('Der Huawei-Stick hat nicht geantwortet.') from None
        finally:
            v.close()
        if r.status != 200:
            raise Fehler(f'Der Huawei-Stick antwortet nicht wie erwartet (Antwort {r.status}).')
        for x in r.headers.get_all('Set-Cookie') or []:
            if x.startswith('SessionID='):
                self.cookie = x.split(';')[0]
        if koerper is not None:
            neu = [r.headers.get('__RequestVerificationTokenone'), r.headers.get('__RequestVerificationTokentwo')]
            neu = [x for x in neu if x] or [x for x in (r.headers.get('__RequestVerificationToken') or '').split('#') if x]
            self.marken += neu
        e = lesen(roh)
        if e.tag == 'error':
            nr = _text(e, 'code')
            raise Code(int(nr) if nr.isdigit() else 0)
        return e

    def _marke(self) -> str:
        if not self.marken:
            e = self._roh('webserver/SesTokInfo')
            ses = _text(e, 'SesInfo')
            if ses and not self.angemeldet:
                self.cookie = ses if ses.startswith('SessionID=') else f'SessionID={ses}'
            self.marken = [_text(e, 'TokInfo')]
        return self.marken.pop(0)

    def holen(self, pfad: str, noetig: bool = True) -> ET.Element:
        return self._versuchen(pfad, None, noetig)

    def senden(self, pfad: str, inhalt: str, noetig: bool = True) -> ET.Element:
        return self._versuchen(pfad, ANFANG + _raus(inhalt) + b'</request>', noetig)

    def _versuchen(self, pfad: str, koerper: bytes | None, noetig: bool) -> ET.Element:
        """Abgelehntes wurde nicht ausgeführt und darf deshalb wiederholt werden; ohne Antwort wird nie wiederholt."""
        for versuch in range(3):
            if koerper is None and not self.cookie:
                self.marken = [self._marke()]
            try:
                return self._roh(pfad, koerper, self._marke() if koerper is not None else '')
            except Code as e:
                if versuch == 2 or not (e.nr in SITZUNG or (e.nr == KEIN_RECHT and noetig and not self.angemeldet)):
                    if e.nr == KEIN_RECHT and noetig:
                        raise Fehler('Der Huawei-Stick lässt SMS nicht zu, obwohl die Anmeldung gelang.', True) from None
                    raise
                self.marken = []
                if e.nr == KEIN_RECHT:
                    self.anmelden()
                elif not self.angemeldet:
                    self.cookie = ''
        raise Fehler('Der Huawei-Stick lehnt die Anfrage ab.', True)

    def anmelden(self) -> None:
        """Nur wenn verlangt. Ein abgelehntes Passwort wird nicht noch einmal geschickt: Nach wenigen Fehlversuchen sperrt sich der Stick."""
        pw, merker = str(self.c.get('passwort') or ''), sms_geraet.STATE / 'stick-abgelehnt.json'
        if not pw:
            raise Fehler('Der Huawei-Stick verlangt sein Passwort. Bitte unter Einrichtung → Verbindungen → SMS eintragen (auf dem Stick oder in der Anleitung).', True)
        zeit = int(self.c.get('passwort_zeit') or 0)
        falsch = Fehler('Der Huawei-Stick lehnt das Passwort ab. Bitte unter Einrichtung → Verbindungen → SMS das richtige eintragen; '
                        'nach mehreren Versuchen sperrt sich der Stick einige Minuten.', True)
        if sms_geraet._lesen(merker).get('zeit') == zeit:
            raise falsch
        try:
            stand = self._roh('user/state-login')
            try:
                neu = (_text(stand, 'extern_password_type') or ('1' if _text(stand, 'password_type') == '4' else '0')) == '1'
                self._anmelden_neu(pw) if neu else self._anmelden_alt(pw, stand)
            except Code as e:
                if e.nr not in (100002, KEIN_RECHT):
                    raise
                self.marken = []
                self._anmelden_alt(pw, stand)
        except Code as e:
            if e.nr in FALSCH:
                sms_geraet._schreiben(merker, {'zeit': zeit}, 0o644)
                raise falsch from None
            raise Fehler('Die Anmeldung am Huawei-Stick gelang nicht. Bitte in einigen Minuten noch einmal versuchen.', True) from None
        self.angemeldet = True
        atexit.register(self.abmelden)

    def _anmelden_neu(self, pw: str) -> None:
        """Beweis statt Passwort (challenge_login). Der Stick vertauscht dabei Schlüssel und Nachricht gegenüber der üblichen Norm."""
        eins = secrets.token_hex(32)
        marke = self._marke()
        self.marken = []
        e = self._roh('user/challenge_login', ANFANG + f'<username>admin</username><firstnonce>{eins}</firstnonce><mode>1</mode></request>'.encode(), marke)
        zwei, salz, runden = _text(e, 'servernonce'), _text(e, 'salt'), _text(e, 'iterations')
        if not zwei or not re.fullmatch(r'(?:[0-9a-fA-F]{2}){1,128}', salz) or not re.fullmatch(r'[1-9][0-9]{0,6}', runden):
            raise Code(100002)
        beweis, erwartet = beweise(pw, bytes.fromhex(salz), int(runden), eins, zwei)
        marke = self._marke()
        self.marken = []
        e = self._roh('user/authentication_login',
                      ANFANG + f'<clientproof>{beweis}</clientproof><finalnonce>{escape(zwei)}</finalnonce></request>'.encode(), marke)
        if not hmac.compare_digest(_text(e, 'serversignature').lower(), erwartet):
            raise Code(0)

    def _anmelden_alt(self, pw: str, stand: ET.Element) -> None:
        marke = self._marke()
        self.marken = []
        art = _text(stand, 'password_type') or '0'

        def b64(x: bytes) -> str:
            return base64.b64encode(x).decode()
        wort = b64(hashlib.sha256(f'admin{b64(hashlib.sha256(pw.encode()).hexdigest().encode())}{marke}'.encode()).hexdigest().encode()) if art == '4' else b64(pw.encode())
        self._roh('user/login', ANFANG + f'<Username>admin</Username><Password>{wort}</Password><password_type>{escape(art)}</password_type></request>'.encode(), marke)

    def abmelden(self) -> None:
        if self.angemeldet:
            try:
                self._roh('user/logout', ANFANG + b'<Logout>1</Logout></request>', self._marke())
            except (Fehler, Code, OSError):
                pass
            self.angemeldet, self.cookie, self.marken = False, '', []


def beweise(pw: str, salz: bytes, runden: int, eins: str, zwei: str) -> tuple[str, str]:
    """(Beweis des Servers Praxisherz, erwartete Antwort des Sticks)."""
    nachricht = f'{eins},{zwei},{zwei}'.encode()
    grund = hashlib.pbkdf2_hmac('sha256', pw.encode(), salz, runden, 32)

    def h(schluessel: bytes, text: bytes) -> bytes:
        return hmac.new(schluessel, text, hashlib.sha256).digest()
    mein = h(b'Client Key', grund)
    unterschrift = h(nachricht, hashlib.sha256(mein).digest())
    return bytes(a ^ b for a, b in zip(mein, unterschrift, strict=True)).hex(), h(nachricht, h(b'Server Key', grund)).hex()


_offen: dict[str, Sitzung] = {}


def _sitzung(c: dict) -> Sitzung:
    """Eine Sitzung je Lauf: Der Stick erlaubt nur wenige Anmeldungen gleichzeitig."""
    schluessel = f'{schnittstelle()}|{c.get("passwort_zeit") or 0}'
    if schluessel not in _offen:
        _offen.clear()
        _offen[schluessel] = Sitzung(c)
    return _offen[schluessel]


def _still(s: Sitzung, pfad: str, inhalt: str | None = None) -> ET.Element | None:
    """Nebensächliche Anfrage: Lehnt der Stick sie ab, geht es ohne sie weiter (und ohne nach dem Passwort zu fragen)."""
    try:
        return s.holen(pfad, False) if inhalt is None else s.senden(pfad, inhalt, False)
    except Code:
        return None


# ---- Für sms_geraet.py ----------------------------------------------------------------------------------------------------------------------------

def _bereit(s: Sitzung) -> ET.Element | None:
    pin = _text(_still(s, 'pin/status'), 'SimState')
    if pin in ('259', '260'):
        raise Fehler('Die SIM-Karte im Stick verlangt eine PIN. Bitte die Karte in ein Handy stecken und dort die PIN-Abfrage ausschalten.', True)
    if pin == '261':
        raise Fehler('Die SIM-Karte im Stick ist gesperrt (PUK nötig). Bitte die Karte in ein Handy stecken und dort entsperren.', True)
    if pin == '255':
        raise Fehler('Der USB-Stick findet keine SIM-Karte.', True)
    stand = _still(s, 'monitoring/status')
    if _text(stand, 'ServiceStatus') not in ('', '2'):
        raise Fehler('Der USB-Stick ist nicht im Mobilfunknetz angemeldet (Empfang, SIM-Karte und Vertrag prüfen).', True)
    return stand


def zustand(c: dict) -> dict:
    s = _sitzung(c)
    try:
        s.senden('sms/sms-list', _liste(EIN, 1))            # verlangt der Stick für SMS sein Passwort, zeigt es sich hier
        sms = True
    except Code:
        sms = False
    stand = _bereit(s)
    if stand is None or not sms:
        raise Fehler('Der Huawei-Stick gibt seine SMS nicht frei. Bitte einmal aus- und wieder einstecken.')
    if _text(_still(s, 'dialup/mobile-dataswitch'), 'dataswitch') == '1':
        _still(s, 'dialup/mobile-dataswitch', '<dataswitch>0</dataswitch>')
    netz, geraet = _still(s, 'net/current-plmn'), _still(s, 'device/basic_information')
    staerke, balken = _text(stand, 'SignalStrength'), _text(stand, 'SignalIcon')
    signal = int(staerke) if staerke.isdigit() and 0 < int(staerke) <= 100 else min(100, int(balken) * 20) if balken.isdigit() else 0
    return {'name': ('Huawei ' + (_text(geraet, 'devicename') or 'E3372'))[:60], 'netz': (_text(netz, 'FullName') or _text(netz, 'ShortName'))[:40], 'signal': signal}


def _liste(ordner: int, seite: int) -> str:
    return (f'<PageIndex>{seite}</PageIndex><ReadCount>20</ReadCount><BoxType>{ordner}</BoxType><SortType>0</SortType><Ascending>0</Ascending>'
            '<UnreadPreferred>0</UnreadPreferred>')


def _alle(s: Sitzung, ordner: int) -> list[ET.Element]:
    aus: list[ET.Element] = []
    for seite in range(1, SEITEN + 1):
        neu = s.senden('sms/sms-list', _liste(ordner, seite)).findall('./Messages/Message')
        aus += neu
        if len(neu) < 20:
            break
    return aus


def _gleich(a: str, b: str) -> bool:
    a, b = re.sub(r'\D', '', a), re.sub(r'\D', '', b)
    return bool(a) and a[-9:] == b[-9:]


def _ablage(s: Sitzung, ordner: int, an: str, text: str) -> list[str]:
    """Nummern der Einträge mit genau dieser SMS."""
    norm = ' '.join(text.split())
    return [_text(x, 'Index') for x in _alle(s, ordner) if _gleich(_text(x, 'Phone'), an) and ' '.join((x.findtext('Content') or '').split()) == norm]


def _weg(s: Sitzung, nummern: list[str]) -> None:
    for n in nummern:
        if n.isdigit():
            _still(s, 'sms/delete-sms', f'<Index>{n}</Index>')


def _stand(s: Sitzung) -> tuple[str, str, str]:
    e = _still(s, 'sms/send-status')
    return _text(e, 'Phone'), _text(e, 'SucPhone'), _text(e, 'FailPhone')


GESCHEITERT = 'Der USB-Stick konnte die SMS nicht verschicken. Bitte SIM-Karte, Netz und Tarif prüfen.'


def _fertig(s: Sitzung, an: str, text: str) -> tuple[bool, str] | None:
    """Was der Stick in „Gesendet“ und „Entwürfe“ über diese SMS weiß; danach räumt Praxisherz sie dort weg."""
    weg, liegt = _ablage(s, AUS, an, text), _ablage(s, ENTWURF, an, text)
    _weg(s, weg + liegt)
    return (True, '') if weg else (False, GESCHEITERT) if liegt else None


def senden(c: dict, kid: str, an: str, text: str, *, offen: bool, alter: float, eilig: bool, warten: float | None = None) -> tuple[bool, str]:
    """Eine SMS verschicken: (verschickt, Grund). offen = ein früherer Lauf brach ab: Dann entscheidet, was der Stick noch über sie weiß."""
    try:
        s = _sitzung(c)
        if offen:
            e = _fertig(s, an, text)
            if e is not None:
                return e
            if _gleich(_stand(s)[0], an):
                raise Unterwegs
            raise Fehler('Der USB-Stick wurde während des Versands unterbrochen; ob die SMS hinausging, ist unklar.')
        _weg(s, _ablage(s, AUS, an, text) + _ablage(s, ENTWURF, an, text))      # sonst gälte eine frühere, gleiche SMS als diese
        _bereit(s)
        vorher = _stand(s)
    except Code:
        raise Fehler('Der Huawei-Stick lehnt die Anfrage ab.', not offen) from None
    except Fehler as e:                 # vor der Übergabe: bestimmt nicht hinausgegangen
        raise Fehler(str(e), not offen) from None
    try:
        s.senden('sms/send-sms', f'<Index>-1</Index><Phones><Phone>{escape(an)}</Phone></Phones><Sca></Sca><Content>{escape(text)}</Content><Length>{len(text)}</Length>'
                 f'<Reserved>{1 if set(text) <= GSM7 else 0}</Reserved><Date>{time.strftime("%Y-%m-%d %H:%M:%S")}</Date>')
    except Code as e:
        return False, 'Der USB-Stick ist gerade beschäftigt.' if e.nr in BESCHAEFTIGT else GESCHEITERT
    try:
        beginn = time.monotonic()
        while True:
            time.sleep(PAUSE)
            jetzt = _stand(s)
            seit = time.monotonic() - beginn
            if jetzt[0] == '' and (jetzt != vorher or seit >= ALT):
                if _gleich(jetzt[1], an):
                    _weg(s, _ablage(s, AUS, an, text))
                    return True, ''
                if _gleich(jetzt[2], an):
                    _weg(s, _ablage(s, ENTWURF, an, text))
                    return False, GESCHEITERT
            if seit >= (WARTEN if warten is None else warten):
                break
        e = _fertig(s, an, text)
    except (Code, Fehler):              # nach der Übergabe abgebrochen: der nächste Lauf sieht auf dem Stick nach
        raise Unterwegs from None
    if e is None:
        raise Unterwegs
    return e


def eingang(c: dict, von: float) -> list[dict]:
    """Empfangene SMS auf dem Stick, älteste zuerst (lange SMS erst, wenn alle Teile da sein müssten)."""
    aus = []
    try:
        s = _sitzung(c)
        for x in _alle(s, EIN):
            nr, art, wann = _text(x, 'Index'), _text(x, 'SmsType'), _text(x, 'Date')
            if art in ('7', '8'):       # Zustellberichte
                _weg(s, [nr])
                continue
            try:
                z = datetime.strptime(wann, '%Y-%m-%d %H:%M:%S').timestamp()        # Ortszeit
            except ValueError:
                z = time.time()
            if art == '2' and 0 <= time.time() - z < TEILE:
                continue
            text = x.findtext('Content') or ''
            aus.append({'von': _text(x, 'Phone'), 'text': text, 'zeit': z, 'nr': nr,
                        'schluessel': f'{wann}|{_text(x, "Phone")}|{hashlib.sha256(text.encode()).hexdigest()}'})
    except Code:
        raise Fehler('Die empfangenen SMS ließen sich nicht vom Stick lesen.') from None
    return sorted(aus, key=lambda x: x['zeit'])


def loeschen(c: dict, x: dict) -> None:
    try:
        _weg(_sitzung(c), [x['nr']])
    except Fehler:
        pass
