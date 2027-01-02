#!/usr/bin/python3
"""KIM-Filter: steht zwischen der Praxissoftware (T2med) und dem KIM-Clientmodul. Dienst praxisherz-dokumente-kimfilter, nur Standardbibliothek.

Die Praxissoftware holt ihre KIM-Nachrichten über den Port 11995 (POP3 mit TLS). Die Sitzung läuft live zum Clientmodul; was Praxisherz übernimmt
(Arztbriefe, je nach Stufe auch freie KIM-Mails), ist für sie nicht vorhanden, alles andere geht unverändert durch. Gelöscht wird nur, was die
Praxissoftware selbst löscht und mit QUIT abschließt. Port 11465 reicht den Versand (SMTP) ungelesen weiter: bei TLS mit dem eigenen Zertifikat wie
beim Abholen, sonst samt Verschlüsselung des Clientmoduls.

Einstellung <daten>/kimfilter.json (schreibt KimFilter.php, ohne Passwörter): {"format":1,"modus":"durchreichen|briefe|alles","quellen":[IP …],
  "konten":[{"id","adresse","host","port","sicher":"tls|starttls|ohne","abdruck","smtp_port","sperre","rest","modus"}],"namen":[freiwillig: Namen und Adressen fürs Zertifikat]}.
  rest (freiwillig): Übernommenes löscht Praxisherz noch vom Server, es bleibt auch beim Durchreichen verborgen. modus (freiwillig): Stufe nur für dieses Konto.
  Fehlt sie, ist der Filter aus und der Dienst endet; geändert, wird sie neu gelesen.
Stand für die Oberfläche: kimfilter.json im flüchtigen Ordner (/run). Dort auch kimfilter-merk.json (seit wann eine Nachricht gesehen wurde) und
  kimfilter.lock (gesperrt, solange eine Sitzung läuft; fragt der Haken „busy“).

Regeln: Nachrichten liegen nie auf der Platte, Passwörter nur im Speicher der laufenden Anmeldung. Journal: feste Sätze, nie Adressen, Benutzernamen oder
Kopfzeilen. Einmal wegen der Frist gezeigt, gehört eine Nachricht der Praxissoftware (Tabelle kim_frei), der Abruf übernimmt sie dann nicht mehr. Hat die
Praxissoftware eine freigegebene geholt, steht es dort (geholt): Danach lässt sich „An T2med geben“ nicht mehr zurücknehmen."""
import base64
import binascii
import contextlib
import email.parser
import email.policy
import email.utils
import fcntl
import hashlib
import hmac
import ipaddress
import json
import os
import re
import secrets
import select
import signal
import socket
import sqlite3
import ssl
import subprocess
import sys
import threading
import time
from pathlib import Path

from postabruf import BELEGT, dienst_normal, kim_kopf_schlecht, kontext

GRENZEN = {
    'zeile': 2048,            # Befehlszeile der Praxissoftware (KIM-Benutzernamen sind lang)
    'kopf': 65536,            # so viel Kopf je TOP wird gelesen
    'liste': 20000,           # Nachrichten je Postfach
    'gesamt': 24, 'je_adresse': 12,                          # Verbindungen zugleich
    'handschlag': 15, 'anmeldung': 60, 'verbinden': 20,
    'stille': 600,            # mindestens 10 Minuten (RFC 1939): Die Praxissoftware darf zwischen zwei Befehlen lange rechnen
    'server': 300,            # je Antwort des Clientmoduls: Entschlüsseln großer Nachrichten dauert
    'sitzung': 14400,
    'top_gesamt': 20,         # Sekunden für alle TOP einer Anmeldung zusammen; der Rest wartet auf das Urteil des Abrufs oder die nächste Anmeldung
    'top_einzeln': 20,        # antwortet ein TOP so lange nicht, gilt es als hängend
    'top_fehler': 3,          # so oft hintereinander -ERR auf TOP: in dieser Sitzung nicht mehr fragen
    'top_pause': 86400,       # nach hängendem TOP so lange ohne
    'satzende': 3,            # Sekunden Ruhe, nach denen auch ein Ende mit bloßem LF gilt
    'sperre': 15,             # Sekunden auf die gemeinsame Sperre des KIM-Kontos warten
    'passwort': 3600, 'passwort_oft': 21600,                 # abgelehnte Anmeldung: so lange nicht noch einmal mit demselben Passwort fragen, ab dem zweiten Mal länger
    'auslauf': 60,            # Sekunden, die laufende Sitzungen beim Anhalten noch haben
    'takt': 5, 'stand': 10, 'port': 30,                      # Einstellung nachsehen, Stand schreiben, belegten Port neu versuchen
    'frist': 7200,            # so lange ab dem ersten Blick hat Praxisherz Zeit, danach bekommt die Praxissoftware die Nachricht
    'datenbank': 1800,        # so lange ohne Datenbank nur Systemnachrichten, danach alles
}
MODI = {'durchreichen': (), 'briefe': ('brief',), 'alles': ('brief', 'mail')}
ARTEN = {'arztbrief;vhitg-versand': 'brief', 'kim-mail;default': 'mail'}
VERBORGEN = ('ok', 'warten', 'virus', 'versuch')             # Stand des Abrufs (post_gesehen): bleibt zu, bis er sich ändert oder jemand „An T2med geben“ wählt
ZERT_TAGE = 7300
BLOCK = 65536

KEIN_CLIENTMODUL = 'Das KIM-Clientmodul antwortet nicht.'
ZERTIFIKAT = 'Das Zertifikat des KIM-Clientmoduls hat sich geändert oder ist nicht gültig.'
ABGELEHNT = 'Das KIM-Clientmodul hat die Anmeldung von T2med abgelehnt.'
PASSWORT = ('Das KIM-Clientmodul hat die Anmeldung von T2med abgelehnt (Benutzername, Passwort oder Karte). Damit das KIM-Konto nicht gesperrt wird, fragt der KIM-Filter mit '
            'demselben Passwort erst nach einer Stunde wieder, danach alle sechs Stunden.')
BELEGT_TEXT = 'Das KIM-Postfach war gerade belegt.'
ABBRUCH = 'Die Verbindung brach ab, bevor T2med fertig war. Es wurde nichts gelöscht.'
DATENBANK = 'Der Stand des Abrufs ist nicht lesbar.'
OHNE_TOP = 'Das KIM-Clientmodul zeigt keine Kopfzeilen vorab (ohne TOP). Nachrichten warten auf den Abruf von Praxisherz.'
OHNE_UIDL = 'Das KIM-Clientmodul nennt keine Kennungen (UIDL). Es wird nichts zurückgehalten.'
ZU_TEXT = 'Nicht entschlüsselte Nachrichten warten seit über zwei Stunden.'


class Ende(Exception):
    """Sitzung zu Ende, ohne weitere Antwort."""


class ServerWeg(Exception):
    """Clientmodul nicht erreichbar, abgebrochen oder Antwort unverständlich. args[0] = fester Satz für die Oberfläche."""

    @property
    def satz(self) -> str:
        return str(self.args[0]) if self.args else KEIN_CLIENTMODUL


class TopHaengt(Exception):
    pass


class Zulang(Exception):
    pass


_gemeldet: dict[str, float] = {}


def melde(text: str) -> None:
    """Journal: nur feste Sätze, derselbe höchstens einmal in der Stunde."""
    jetzt = time.monotonic()
    if jetzt - _gemeldet.get(text, -3600) >= 3600:
        _gemeldet[text] = jetzt
        print('KIM-Filter: ' + text, file=sys.stderr, flush=True)


def schreiben(pfad: Path, inhalt: str) -> None:
    """Flüchtige Datei ganz oder gar nicht ersetzen (0600)."""
    neu = pfad.with_name(pfad.name + '.neu')
    with open(os.open(neu, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, 0o600), 'w', encoding='utf-8') as f:
        f.write(inhalt)
    os.replace(neu, pfad)


def sauber(b: bytes) -> bool:
    """Keine Steuerzeichen: sonst ließen sich über AUTH PLAIN Befehle einschleusen."""
    return 0 < len(b) <= 1000 and not re.search(rb'[\x00-\x1f\x7f]', b)


# ---- Einstellung -------------------------------------------------------------------------------------------------------
def einstellung(roh: str, daten: Path) -> dict:
    """Einstellung prüfen; wirft ValueError, wenn sie nicht zu gebrauchen ist."""
    e = json.loads(roh)
    if not isinstance(e, dict) or e.get('format') != 1 or e.get('modus') not in MODI or not isinstance(e.get('konten'), list) or not isinstance(e.get('quellen'), list):
        raise ValueError
    konten = []
    for k in e['konten']:
        sperre = Path(str(k['sperre']))
        if not re.fullmatch(r'[0-9a-f]{8}', str(k['id'])) or not k['adresse'] or not k['host'] or k['sicher'] not in ('tls', 'starttls', 'ohne') \
                or not 1 <= int(k['port']) <= 65535 or not 0 <= int(k.get('smtp_port') or 0) <= 65535 \
                or k.get('modus') not in (None, *MODI) or sperre.parent != daten or not re.fullmatch(r'\.kim-[0-9a-f]{1,64}\.lock', sperre.name):
            raise ValueError
        konten.append({'id': str(k['id']), 'adresse': str(k['adresse']).strip().lower(), 'host': str(k['host']), 'port': int(k['port']), 'sicher': k['sicher'],
                       'abdruck': str(k.get('abdruck') or '').replace(':', '').lower(), 'smtp_port': int(k.get('smtp_port') or 0), 'sperre': str(sperre),
                       'rest': k.get('rest') is True, 'modus': k.get('modus') or e['modus']})
    namen = e.get('namen')
    return {'modus': e['modus'], 'quellen': {ipaddress.ip_address(str(q)) for q in e['quellen']}, 'konten': konten, 'namen': namen if isinstance(namen, list) else []}


def eigene_adressen(ziele: list) -> list:
    """Adressen dieses Servers in Richtung der Ziele (ein UDP-Socket sendet beim Verbinden nichts)."""
    aus = []
    for z in ziele:
        with contextlib.suppress(OSError, ValueError):
            for art, typ, _, _, adresse in socket.getaddrinfo(str(z), 9, type=socket.SOCK_DGRAM)[:1]:
                with socket.socket(art, typ) as s:
                    s.connect(adresse)
                    ip = str(ipaddress.ip_address(s.getsockname()[0].split('%')[0]))
                    if ip not in aus:
                        aus.append(ip)
    return aus


def zertifikat(ordner: Path, namen: list) -> tuple[ssl.SSLContext, str]:
    """TLS-Kontext und Abdruck des eigenen Zertifikats. Es entsteht einmal und bleibt, damit es in T2med nur einmal zu bestätigen ist."""
    zert, schluessel = ordner / 'zert.pem', ordner / 'schluessel.pem'

    def laden() -> tuple[ssl.SSLContext, str]:
        ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        ctx.minimum_version = ssl.TLSVersion.TLSv1_2
        ctx.load_cert_chain(zert, schluessel)
        return ctx, hashlib.sha256(ssl.PEM_cert_to_DER_cert(zert.read_text(encoding='ascii'))).hexdigest()
    try:
        return laden()
    except FileNotFoundError:
        pass
    except (ssl.SSLError, ValueError):
        melde('Zertifikat nicht lesbar, es wird neu erzeugt und muss in T2med neu bestätigt werden')
    ordner.mkdir(mode=0o700, exist_ok=True)
    dns, ips = [], []
    for n in [*namen, socket.gethostname().lower()]:
        try:
            ips.append(str(ipaddress.ip_address(str(n))))
        except ValueError:
            if re.fullmatch(r'[A-Za-z0-9](?:[A-Za-z0-9.-]{0,251}[A-Za-z0-9])?', str(n)):
                dns.append(str(n).lower())
    alle = [f'DNS:{n}' for n in dict.fromkeys(dns)] + [f'IP:{i}' for i in dict.fromkeys(ips)]
    vorlage = ordner / 'vorlage.cnf'
    vorlage.write_text('[req]\ndistinguished_name=dn\nx509_extensions=v3\nprompt=no\n[dn]\nO=Praxisherz\nCN=Praxisherz KIM-Filter\n[v3]\nbasicConstraints=critical,CA:FALSE\n'
                       'keyUsage=critical,digitalSignature\nextendedKeyUsage=serverAuth\nsubjectAltName=' + (','.join(alle) or 'DNS:praxisherz') + '\n', encoding='ascii')
    try:
        subprocess.run(['/usr/bin/openssl', 'req', '-x509', '-newkey', 'ec', '-pkeyopt', 'ec_paramgen_curve:P-256', '-nodes', '-sha256', '-days', str(ZERT_TAGE),
                        '-set_serial', '0x' + secrets.token_hex(15), '-config', str(vorlage), '-keyout', f'{schluessel}.neu', '-out', f'{zert}.neu'],
                       check=True, capture_output=True, timeout=60)
        for d in (schluessel, zert):
            with open(f'{d}.neu', 'rb') as f:
                os.fsync(f.fileno())
            os.chmod(f'{d}.neu', 0o600)
            os.replace(f'{d}.neu', d)
    finally:
        vorlage.unlink(missing_ok=True)
    return laden()


def handschlag_grund(e: BaseException) -> str:
    """Warum kam vor der Anmeldung keine verschlüsselte Verbindung zustande? Nur die Art, für die Oberfläche."""
    if isinstance(e, TimeoutError):
        return 'ohne_tls'                                    # wartet auf die Begrüßung im Klartext (keine Verschlüsselung oder STARTTLS)
    grund = str(getattr(e, 'reason', '') or '').upper() if isinstance(e, ssl.SSLError) else ''
    if 'ALERT' in grund and ('CERT' in grund or 'UNKNOWN_CA' in grund):
        return 'zertifikat'
    if any(w in grund for w in ('WRONG_VERSION_NUMBER', 'HTTP_REQUEST', 'UNKNOWN_PROTOCOL', 'PACKET_LENGTH', 'NOT_SSL')):
        return 'ohne_tls'
    if any(w in grund for w in ('PROTOCOL', 'CIPHER', 'HANDSHAKE_FAILURE', 'NO_SUITABLE')):
        return 'version'
    return 'abbruch'


def tls_zum_clientmodul(sock, konto: dict) -> ssl.SSLSocket:
    """Verschlüsseln und prüfen, dass es das Clientmodul ist, dem die Praxis unter Einrichtung → Verbindungen vertraut."""
    neu = kontext(konto['abdruck']).wrap_socket(sock, server_hostname=konto['host'])
    if konto['abdruck'] and not hmac.compare_digest(hashlib.sha256(neu.getpeercert(True)).hexdigest(), konto['abdruck']):
        neu.close()
        raise ServerWeg(ZERTIFIKAT)
    return neu


# ---- Leitungen ---------------------------------------------------------------------------------------------------------
class Leitung:
    """Ein Socket mit eigenem, begrenztem Puffer."""

    def __init__(self, sock, zeit: float):
        self.sock, self.zeit, self.puffer, self.nur_lf = sock, zeit, b'', False

    def _lesen(self, bis: float) -> bytes:
        rest = bis - time.monotonic()
        if rest <= 0:
            raise TimeoutError
        self.sock.settimeout(rest)
        d = self.sock.recv(BLOCK)
        if not d:
            raise ConnectionError('Ende')
        return d

    def zeile(self, grenze: int, zeit: float = 0) -> bytes:
        """Eine Zeile ohne Zeilenende. Die Zeit gilt für die ganze Zeile, nicht je Byte."""
        bis = time.monotonic() + (zeit or self.zeit)
        while (i := self.puffer.find(b'\n')) < 0:
            if len(self.puffer) > grenze:
                raise Zulang
            self.puffer += self._lesen(bis)
        if i > grenze:
            raise Zulang
        z, self.puffer = self.puffer[:i], self.puffer[i + 1:]
        self.nur_lf = not z.endswith(b'\r')
        return z.rstrip(b'\r')

    def strom(self, zeit: float = 0, ruhe: float = 3):
        """Mehrzeilige Antwort roh bis einschließlich der Zeile mit dem Punkt, in Blöcken. Zeilenlänge beliebig, Speicher höchstens zwei Blöcke.

        Server mit bloßem LF erkennt die Statuszeile davor. Endet der Text selbst mit LF und folgt „.CRLF“, gilt das erst, wenn danach Ruhe ist: Sonst
        bräche eine Nachricht mitten im Text ab."""
        ende = re.compile(rb'\n\.\r?\n' if self.nur_lf else rb'\r\n\.\r\n')
        rand = b'\r\n'                                       # vor dem ersten Byte stand ein Zeilenende
        while True:
            d, self.puffer = self.puffer, b''
            if not d:
                lose = re.search(rb'\n\.\r?\n\Z', rand) is not None
                try:
                    d = self._lesen(time.monotonic() + (ruhe if lose else zeit or self.zeit))
                except TimeoutError:
                    if lose:
                        return
                    raise
            zusammen = rand + d
            m = ende.search(zusammen)
            if m:
                fertig = m.end() - len(rand)
                self.puffer = d[fertig:]
                yield d[:fertig]
                return
            rand = zusammen[-4:]
            yield d

    def sende(self, roh: bytes) -> None:
        self.sock.settimeout(self.zeit)
        self.sock.sendall(roh)

    def zu(self) -> None:
        with contextlib.suppress(OSError):
            self.sock.close()


def praxisnetz(sock) -> bool:
    ip = ipaddress.ip_address(sock.getpeername()[0].split('%')[0])
    return ip.is_private or ip.is_loopback or ip.is_link_local


class Oben:
    """Verbindung zum Clientmodul."""

    def __init__(self, konto: dict, g: dict):
        self.g, sicher, host = g, konto['sicher'], konto['host']
        try:
            s = socket.create_connection((host, konto['port']), timeout=g['verbinden'])
        except OSError as e:
            raise ServerWeg(KEIN_CLIENTMODUL) from e
        self.l = Leitung(s, g['server'])
        try:
            s.setsockopt(socket.IPPROTO_TCP, socket.TCP_NODELAY, 1)
            if sicher == 'ohne' and not praxisnetz(s):
                raise ServerWeg('Ohne Verschlüsselung geht es nur zu einer Adresse im Praxisnetz.')
            if sicher == 'tls':
                self._tls(konto)
            self._begruessung()
            if sicher == 'starttls':
                if not self.frage(b'STLS').startswith(b'+OK') or self.l.puffer:
                    raise ServerWeg(KEIN_CLIENTMODUL)
                self._tls(konto)
        except BaseException as e:
            self.l.zu()
            if isinstance(e, OSError):
                raise ServerWeg(ZERTIFIKAT if isinstance(e, ssl.SSLCertVerificationError) else KEIN_CLIENTMODUL) from e
            raise

    def _tls(self, konto: dict) -> None:
        self.l.sock.settimeout(self.g['verbinden'])
        self.l.sock = tls_zum_clientmodul(self.l.sock, konto)

    def _begruessung(self) -> None:
        if not self.antwort().startswith(b'+OK'):
            raise ServerWeg(KEIN_CLIENTMODUL)

    def antwort(self, zeit: float = 0) -> bytes:
        try:
            z = self.l.zeile(4096, zeit)
        except (OSError, Zulang) as e:
            raise ServerWeg(KEIN_CLIENTMODUL) from e
        if not z.startswith((b'+OK', b'-ERR')):
            raise ServerWeg(KEIN_CLIENTMODUL)
        return z

    def frage(self, befehl: bytes, zeit: float = 0) -> bytes:
        try:
            self.l.sende(befehl + b'\r\n')
        except OSError as e:
            raise ServerWeg(KEIN_CLIENTMODUL) from e
        return self.antwort(zeit)

    def paare(self, befehl: bytes) -> dict | None:
        """LIST oder UIDL: {Nummer: Wert}; None, wenn abgelehnt."""
        if not self.frage(befehl).startswith(b'+OK'):
            return None
        aus = {}
        while True:
            try:
                z = self.l.zeile(1024)
            except (OSError, Zulang) as e:
                raise ServerWeg(KEIN_CLIENTMODUL) from e
            if z == b'.':
                return aus
            nr, _, wert = z.strip().partition(b' ')
            if not nr.isdigit() or len(aus) >= self.g['liste']:
                raise ServerWeg(KEIN_CLIENTMODUL)
            aus[int(nr)] = wert.strip()

    def kopf(self, nr: int) -> bytes | None:
        """Nur die Kopfzeilen (TOP n 0). None = abgelehnt; TopHaengt, wenn nichts mehr kommt (die Verbindung ist dann nicht mehr zu gebrauchen)."""
        zeit = self.g['top_einzeln']
        try:
            if not self.frage(b'TOP %d 0' % nr, zeit).startswith(b'+OK'):
                return None
            kopf = b''
            for d in self.l.strom(zeit, self.g['satzende']):  # liefert ein Server doch den Rumpf, wird er nur überlesen
                if len(kopf) < self.g['kopf']:
                    kopf += d
        except TimeoutError as e:
            raise TopHaengt from e
        except OSError as e:
            raise ServerWeg(KEIN_CLIENTMODUL) from e
        except ServerWeg as e:
            if isinstance(e.__cause__, TimeoutError):
                raise TopHaengt from e
            raise
        return re.split(rb'\r?\n\r?\n', kopf[:self.g['kopf']], maxsplit=1)[0] + b'\r\n\r\n'


# ---- Urteil ------------------------------------------------------------------------------------------------------------
def kennung_lesbar(kopf: bytes) -> str:
    """Dienstkennung für die Oberfläche („eAU;Rueckmeldung;V1.0“); '' = keine. Nur Zeichen, aus denen Kennungen bestehen."""
    m = email.parser.BytesHeaderParser(policy=email.policy.compat32).parsebytes(kopf)
    return re.sub(r'[^A-Za-z0-9;._ -]', '', str(m.get('X-KIM-Dienstkennung') or ''))[:80].strip()


def urteil(kopf: bytes) -> str:
    """Art einer Nachricht nach ihren Kopfzeilen, mit denselben Regeln wie der Abruf (postabruf.auswerten):
    brief | mail (auch ohne Kennung: dann entscheidet der Abruf) | zu (nicht entschlüsselt, der Abruf wartet) | system (gehört der Praxissoftware, auch alles Unklare)."""
    m = email.parser.BytesHeaderParser(policy=email.policy.compat32).parsebytes(kopf)
    dienste = [dienst_normal(w) for w in m.get_all('X-KIM-Dienstkennung') or [] if dienst_normal(w)]
    arten = [ARTEN.get(';'.join(d.split(';')[:2]), 'system') for d in dienste]
    if 'system' not in arten and kim_kopf_schlecht(m, 'X-KIM-DecryptionResult', '00'):
        return 'zu'
    absender = email.utils.parseaddr(str(m.get('From', '')))[1].lower().partition('@')[0]
    if len(arten) > 1 or m.get_all('X-KIM-Fehlermeldung') or absender in ('mailer-daemon', 'postmaster') \
            or str(m.get('Content-Type', '')).lower().lstrip().startswith('multipart/report') \
            or str(m.get('Auto-Submitted', '')).strip().lower().startswith('auto-replied') or m.get('X-Autoreply') or m.get('X-Autorespond'):
        return 'system'
    return arten[0] if arten else 'mail'


def zeigen(stand: str | None, was: str, frist_um: bool, halten: tuple) -> str:
    """Die eine Entscheidung bei lesbarer Datenbank und ohne Freigabe: „ja“, „nein“ oder „frist“ (zeigen und vorher in kim_frei schreiben).

    stand = Urteil des Abrufs oder None; was = urteil() oder '' (TOP ging nicht); halten = Arten, die diese Stufe zurückhält."""
    if stand is not None:
        return 'nein' if stand in VERBORGEN else 'ja'
    if was == 'zu':
        return 'nein'                                        # nicht entschlüsselt: nie von selbst weitergeben
    if was and was not in halten:
        return 'ja'
    return 'frist' if frist_um else 'nein'


class Merker:
    """Je Konto und Kennung: zuerst gesehen (0 = der Abruf kennt sie), Art, ohne Datenbank gezeigt. Liegt in /run und wird nur geschrieben, wenn sich etwas ändert."""

    def __init__(self, datei: Path):
        self.datei, self.riegel, self.konten, self.ohne_top = datei, threading.Lock(), {}, {}
        try:
            roh = json.loads(datei.read_text(encoding='utf-8'))
            self.konten = {str(k): {str(u): (float(z), str(w), bool(g)) for u, (z, w, g) in v.items()} for k, v in roh['konten'].items()}
            self.ohne_top = {str(k): float(z) for k, z in roh['ohne_top'].items()}
        except (OSError, ValueError, TypeError, AttributeError, KeyError):
            self.konten, self.ohne_top = {}, {}

    def holen(self, konto: str) -> dict:
        with self.riegel:
            return dict(self.konten.get(konto, {}))

    def setzen(self, konto: str, neu: dict, haengt: bool = False) -> None:
        with self.riegel:
            if self.konten.get(konto, {}) == neu and not haengt:
                return
            self.konten[konto] = neu
            if haengt:
                self.ohne_top[konto] = time.time()
            try:
                schreiben(self.datei, json.dumps({'konten': self.konten, 'ohne_top': self.ohne_top}))
            except OSError:
                melde('Merkdatei nicht schreibbar, nach einem Neustart beginnen die Fristen neu')


class Stand:
    """Stand für die Oberfläche: nur Zahlen, Zeiten und feste Sätze. Geschrieben bei Änderung, höchstens alle 10 Sekunden."""

    def __init__(self, datei: Path, abstand: float):
        self.datei, self.abstand, self.riegel, self.neu, self.zuletzt = datei, abstand, threading.Lock(), True, float('-inf')
        self.d = {'laeuft_seit': int(time.time()), 'abdruck': '', 'zuletzt': {}, 'abgewiesen': None, 'unbekanntes_konto': 0, 'smtp': 0, 'handschlag': None, 'dienst': None}
        with contextlib.suppress(OSError, ValueError, TypeError, AttributeError):
            alt = json.loads(datei.read_text(encoding='utf-8'))
            self.d.update({k: alt[k] for k in ('zuletzt', 'abgewiesen', 'unbekanntes_konto', 'smtp', 'handschlag', 'dienst') if k in alt and isinstance(alt.get('zuletzt'), dict)})

    def setzen(self, **werte) -> None:
        with self.riegel:
            self.d.update(werte)
            self.neu = True
        self.pflege()

    def sitzung(self, konto: str, **werte) -> None:
        """„gut“ = letzte gelungene Anmeldung, „seit“ = erste gescheiterte danach. Ein belegtes Postfach ist kein Fehler."""
        jetzt = int(time.time())
        with self.riegel:
            alt = self.d['zuletzt'].get(konto)
            alt = alt if isinstance(alt, dict) else {}
            gut, seit = (jetzt, 0) if werte.get('ok') else (alt.get('gut', 0), alt.get('seit', 0) or (0 if werte.get('meldung') == BELEGT_TEXT else jetzt))
            self.d['zuletzt'] = self.d['zuletzt'] | {konto: {'zeit': jetzt, 'gut': gut, 'seit': seit, **werte}}
            self.neu = True
        self.pflege()

    def doch_nicht(self, konto: str, vorher: dict) -> None:
        """Das Clientmodul brach nach der Anmeldung ab: Die Sitzung zählt nicht als gelungen."""
        with self.riegel:
            z = self.d['zuletzt'].get(konto)
            if z:
                self.d['zuletzt'] = self.d['zuletzt'] | {konto: z | {'gut': vorher.get('gut', 0), 'seit': vorher.get('seit', 0) or z['zeit']}}
                self.neu = True

    def nur(self, konten: list) -> None:
        """Konten vergessen, die es nicht mehr gibt."""
        rest = {k: v for k, v in self.d['zuletzt'].items() if k in konten}
        if rest != self.d['zuletzt']:
            self.setzen(zuletzt=rest)

    def pflege(self, sofort: bool = False) -> None:
        with self.riegel:
            if not self.neu or (time.monotonic() - self.zuletzt < self.abstand and not sofort):
                return
            self.neu, self.zuletzt = False, time.monotonic()
            try:
                schreiben(self.datei, json.dumps(self.d, ensure_ascii=False))
            except OSError:
                melde('Stand für die Oberfläche nicht schreibbar')


# ---- Sitzung -----------------------------------------------------------------------------------------------------------
class Sitzung:
    def __init__(self, dienst, sock):
        self.d, self.g, self.e = dienst, dienst.g, dienst.e
        self.v = Leitung(sock, self.g['stille'])
        self.oben: Oben | None = None
        self.sperre, self.konto = None, None
        self.zahlen: dict = {}
        self.begonnen = False                                # T2med hat eine Zeile geschickt: Verschlüsselung und Zertifikat passen
        self.modus, self.rest, self.frei = self.e['modus'], set(), set()     # rest: nur beim Durchreichen verborgen; frei: an die Praxissoftware gegeben

    def sag(self, t: bytes) -> None:
        self.v.sende(t + b'\r\n')

    def melden(self, ok: bool, satz: str = '') -> None:
        if self.konto:
            self.d.stand.sitzung(self.konto['id'], **({'gezeigt': 0, 'verborgen': 0} | self.zahlen), ok=ok, meldung=satz)

    def anmeldung(self) -> tuple[bytes, bytes]:
        bis, nutzer = time.monotonic() + self.g['anmeldung'], b''
        self.sag(b'+OK Praxisherz')
        for _ in range(20):
            z = self.v.zeile(self.g['zeile'], max(0.01, bis - time.monotonic()))
            if not self.begonnen:
                self.begonnen = True
                if self.d.stand.d['handschlag']:
                    self.d.stand.setzen(handschlag=None)
            k, _, a = z.partition(b' ')
            k = k.upper()
            if k == b'CAPA':
                self.capa()
            elif k == b'USER' and sauber(a):
                nutzer = a
                self.sag(b'+OK')
            elif k == b'PASS' and nutzer and sauber(a):
                return nutzer, a
            elif k == b'AUTH' and a.upper().split(b' ')[0] == b'PLAIN':
                wert = a[6:].strip()
                if not wert:
                    self.sag(b'+ ')
                    wert = self.v.zeile(self.g['zeile'], max(0.01, bis - time.monotonic())).strip()
                try:
                    fuer, n, p = base64.b64decode(wert, validate=True).split(b'\0')
                except (ValueError, binascii.Error):
                    fuer, n, p = b'', b'', b''
                if fuer in (b'', n) and sauber(n) and sauber(p):
                    return n, p
                self.sag(b'-ERR Anmeldung nicht lesbar')
            elif k == b'QUIT':
                self.sag(b'+OK')
                raise Ende
            else:
                self.sag(b'-ERR erst anmelden')
        raise Ende

    def capa(self) -> None:
        self.sag(b'+OK\r\nTOP\r\nUIDL\r\nUSER\r\nSASL PLAIN\r\nRESP-CODES\r\n.')

    def sperren(self, pfad: str) -> bool:
        """Dieselbe Sperre wie Post::sperre: Abruf, Senden und Praxissoftware greifen nie zugleich auf ein KIM-Konto zu."""
        self.sperre = os.open(pfad, os.O_RDWR | os.O_CREAT | os.O_CLOEXEC | os.O_NOFOLLOW, 0o600)
        bis = time.monotonic() + self.g['sperre']
        while True:
            try:
                fcntl.flock(self.sperre, fcntl.LOCK_EX | fcntl.LOCK_NB)
                return True
            except BlockingIOError:
                if time.monotonic() >= bis:
                    return False
                time.sleep(0.05)

    def verbinden(self, ziel: dict, nutzer: bytes, passwort: bytes) -> bytes:
        """Beim Clientmodul anmelden; liefert seine Antwort."""
        if self.oben:
            self.oben.l.zu()
        self.oben = Oben(ziel, self.g)
        r = self.oben.frage(b'USER ' + nutzer)
        return self.oben.frage(b'PASS ' + passwort) if r.startswith(b'+OK') else r

    def lauf(self) -> None:
        nutzer, passwort = self.anmeldung()
        adresse = nutzer.split(b'#')[0].decode('utf-8', 'replace').strip().lower()
        self.konto = next((k for k in self.e['konten'] if k['adresse'] == adresse), None)
        self.modus = self.konto['modus'] if self.konto else self.e['modus']
        if not self.konto:
            self.d.stand.setzen(unbekanntes_konto=int(time.time()))
            if not self.e['konten']:
                return self.sag(b'-ERR [SYS/PERM] In Praxisherz ist kein KIM-Konto eingeschaltet')
        elif not self.sperren(self.konto['sperre']):
            self.melden(False, BELEGT_TEXT)
            return self.sag(b'-ERR [IN-USE] Postfach wird gerade von Praxisherz abgerufen')
        ziel = self.konto or self.e['konten'][0]
        wert = hmac.digest(self.d.salz, nutzer + b'\0' + passwort, 'sha256')
        if self.d.schon_abgelehnt(wert):
            self.melden(False, PASSWORT)
            return self.sag(b'-ERR [AUTH] Anmeldung wurde vom KIM-Clientmodul abgelehnt, naechster Versuch spaeter (siehe Praxisherz)')
        try:
            r = self.verbinden(ziel, nutzer, passwort)
            if r.startswith(b'+OK'):
                try:
                    satz = self.bestand()
                except TopHaengt:
                    # Die Verbindung wartet noch auf TOP: neu anmelden (das Passwort stimmt ja) und diesmal ohne
                    r = self.verbinden(ziel, nutzer, passwort)
                    satz = self.bestand() if r.startswith(b'+OK') else ''
        except ServerWeg as e:
            self.melden(False, e.satz)
            return self.sag(b'-ERR [SYS/TEMP] KIM-Clientmodul antwortet nicht')
        del passwort
        if not r.startswith(b'+OK'):
            belegt = BELEGT.search(r.decode('utf-8', 'replace'))
            falsch = not belegt and self.d.ablehnen(wert, r)
            self.melden(False, BELEGT_TEXT if belegt else PASSWORT if falsch else ABGELEHNT)
            return self.sag(r[:500])                         # Ablehnung im Wortlaut
        self.d.angenommen(wert)
        vorher = dict(self.d.stand.d['zuletzt'].get(self.konto['id'], {})) if self.konto else {}
        self.melden(True, satz)
        self.sag(b'+OK')
        try:
            self.befehle()
        except ServerWeg:                                    # ohne Antwort trennen: nie ein Erfolg, der keiner war
            self.melden(False, ABBRUCH)
            if self.konto:
                self.d.stand.doch_nicht(self.konto['id'], vorher)
        except (OSError, Zulang):
            self.melden(False, ABBRUCH)
            raise

    # ---- Was ist sichtbar? ---------------------------------------------------------------------------------------------
    def bestand(self) -> str:
        """Einmal je Sitzung, unter der Sperre. Danach steht die Nummerierung fest. Liefert einen festen Satz für die Oberfläche oder ''."""
        groesse = self.oben.paare(b'LIST')
        uid = self.oben.paare(b'UIDL')
        if groesse is None or any(not w.split(b' ')[0].isdigit() for w in groesse.values()):
            raise ServerWeg(KEIN_CLIENTMODUL)
        self.mit_uidl, zu, satz = uid is not None, set(), ''
        uid = uid or {}
        if self.konto and self.mit_uidl:
            zu, satz = self.verborgen({nr: uid[nr].decode('latin-1')[:200] for nr in groesse if uid.get(nr)})
        elif self.konto and groesse:
            # Ging es schon einmal, ist es nur eine Störung: dann lieber nichts als Übernommenes noch einmal
            if (self.modus != 'durchreichen' or self.konto['rest']) and self.d.merker.holen(self.konto['id']):
                raise ServerWeg(KEIN_CLIENTMODUL)
            satz = OHNE_UIDL
        probe = self.modus == 'durchreichen'
        fort = self.rest if probe else zu
        self.zahlen = {'gezeigt': len(groesse) - len(fort), 'verborgen': len(zu)} | ({'probe': True} if probe else {})
        # eigene Nummer → (Nummer beim Clientmodul, Größe, Kennung)
        self.n = dict(enumerate(((nr, int(groesse[nr].split(b' ')[0]), uid.get(nr, b'')) for nr in sorted(groesse) if nr not in fort), 1))
        self.weg: set[int] = set()
        return satz

    def verborgen(self, uid: dict) -> tuple[set, str]:
        """(Nummern, die die Praxissoftware nicht sieht, fester Satz). Stufe „durchreichen“ rechnet wie „briefe“, verbirgt aber nichts und gibt nichts frei."""
        k, m, g, jetzt = self.konto['id'], self.d.merker, self.g, time.time()
        probe = self.modus == 'durchreichen'
        halten = MODI['briefe' if probe else self.modus]
        alt, neu = m.holen(k), {}
        stand, frei = self.d.abrufstand(k) or (None, set())
        self.frei = frei
        db_gut = stand is not None
        zahl: dict[str, int] = {}
        for u in uid.values():
            zahl[u] = zahl.get(u, 0) + 1
        if probe and self.konto['rest'] and stand:
            self.rest = {nr for nr, u in uid.items() if stand.get(u) == 'ok' and u not in frei and zahl[u] == 1}
        ohne_top = 0 <= jetzt - m.ohne_top.get(k, 0) < g['top_pause']
        fehler, schluss = g['top_fehler'] if ohne_top else 0, time.monotonic() + g['top_gesamt']
        for nr, u in uid.items():
            seit, was, gegeben = alt.get(u, (jetzt, '', False))
            # 0 = Praxisherz kennt sie. Kennt es sie nicht mehr (Sicherung zurückgespielt), beginnt die Frist von vorn
            seit = 0.0 if db_gut and (u in stand or u in frei) else min(seit or jetzt, jetzt)      # min: Uhr zurückgestellt
            um = jetzt - seit >= g['frist']
            offen = not db_gut or (u not in stand and u not in frei)
            if (not was or (was == 'zu' and um)) and offen and zahl[u] == 1 and fehler < g['top_fehler'] and time.monotonic() < schluss:
                try:
                    kopf = self.oben.kopf(nr)
                except TopHaengt:
                    melde('Clientmodul hängt bei TOP, einen Tag lang weiter ohne')
                    m.setzen(k, {**alt, **neu}, haengt=True)
                    raise
                fehler = fehler + 1 if kopf is None else 0
                was = was if kopf is None else urteil(kopf)
                if kopf is not None and was == 'system':
                    self.d.stand.setzen(dienst={'name': kennung_lesbar(kopf), 'zeit': int(jetzt)})
            neu[u] = (seit, was, gegeben)
        aus, geben = self.entscheiden(uid, neu, zahl, stand, frei, halten, jetzt)
        if probe:
            self.d.db_gut[k] = jetzt
        elif db_gut:
            if not geben or self.d.freigeben(k, geben):
                self.d.db_gut[k] = jetzt
                neu = {u: (s, w, False) for u, (s, w, _) in neu.items()}
            else:
                db_gut = False
                if self.kulanz(jetzt):                       # noch nicht festgehalten: erst einmal verborgen lassen
                    aus |= {nr for nr, u in uid.items() if u in geben}
                    geben = set()
        if not db_gut and not probe:
            melde('Stand des Abrufs nicht lesbar oder nicht schreibbar')
            neu = {u: (s, w, gegeben or u in geben) for u, (s, w, gegeben) in neu.items()}
        m.setzen(k, neu)
        offen = [u for u in neu if zahl[u] == 1 and (stand is None or (u not in stand and u not in frei))]
        if not db_gut:
            return aus, DATENBANK
        if any(neu[u][1] == 'zu' and jetzt - neu[u][0] >= g['frist'] for u in offen):
            return aus, ZU_TEXT
        return aus, OHNE_TOP if fehler >= g['top_fehler'] and any(not neu[u][1] for u in offen) else ''

    def kulanz(self, jetzt: float) -> bool:
        """Ist die Datenbank erst seit Kurzem nicht zu gebrauchen?"""
        return jetzt - self.d.db_gut.get(self.konto['id'], self.d.start) < self.g['datenbank']

    def entscheiden(self, uid: dict, neu: dict, zahl: dict, stand: dict | None, frei: set, halten: tuple, jetzt: float) -> tuple[set, set]:
        """(verborgene Nummern, Kennungen, die erst jetzt freigegeben werden). stand None = Datenbank nicht zu gebrauchen."""
        aus, geben, kulanz = set(), set(), self.kulanz(jetzt)
        for nr, u in uid.items():
            seit, was, gegeben = neu[u]
            if u in frei:
                continue
            if stand is None:                                # erst nur Systemnachrichten, dann alles
                if was and was != 'zu' and was not in halten:
                    continue
                aus.add(nr) if kulanz else geben.add(u)
            elif gegeben and u not in stand:                 # ohne Datenbank schon gezeigt: nachtragen, sonst übernähme der Abruf sie zusätzlich
                geben.add(u)
            elif zahl[u] > 1:                                # zwei Nachrichten mit einer Kennung: Der Abruf übernimmt nur eine davon
                if stand.get(u) in ('virus', 'warten', 'versuch'):
                    aus.add(nr)
            elif (z := zeigen(stand.get(u), was, jetzt - seit >= self.g['frist'], halten)) == 'nein':
                aus.add(nr)
            elif z == 'frist':
                geben.add(u)
        return aus, geben

    # ---- Befehle -------------------------------------------------------------------------------------------------------
    def befehle(self) -> None:
        bis = time.monotonic() + self.g['sitzung']
        while time.monotonic() < bis:
            teile = self.v.zeile(self.g['zeile']).split()
            k, a = (teile[0].upper() if teile else b''), teile[1:]
            if k == b'QUIT':
                r = self.oben.frage(b'QUIT')                 # erst die echte Antwort: Nur dann ist wirklich gelöscht
                if not r.startswith(b'+OK'):
                    self.melden(False, 'Das KIM-Clientmodul hat das Löschen abgelehnt.')
                return self.sag(r[:500])
            self.befehl(k, a)
        self.melden(False, ABBRUCH)

    def befehl(self, k: bytes, a: list) -> None:
        da = {i: x for i, x in self.n.items() if i not in self.weg}
        i = int(a[0]) if a and re.fullmatch(rb'[0-9]{1,9}', a[0]) else 0
        fehlt = b'-ERR keine solche Nachricht'
        if k == b'STAT':
            self.sag(b'+OK %d %d' % (len(da), sum(x[1] for x in da.values())))
        elif k == b'LIST' or (k == b'UIDL' and self.mit_uidl):
            def wert(x):
                return b'%d' % x[1] if k == b'LIST' else x[2]
            if a:
                self.sag(b'+OK %d %s' % (i, wert(da[i])) if i in da else fehlt)
            else:
                self.sag(b'\r\n'.join([b'+OK'] + [b'%d %s' % (j, wert(x)) for j, x in da.items()] + [b'.']))
        elif k in (b'RETR', b'TOP'):
            if i not in da or (k == b'TOP' and (len(a) != 2 or not re.fullmatch(rb'[0-9]{1,9}', a[1]))):
                return self.sag(fehlt)
            u = da[i][2].decode('latin-1')[:200]
            if u in self.frei and (k == b'RETR' or int(a[1]) > 0):
                self.frei.discard(u)
                self.d.geholt(self.konto['id'], u)           # vorher: Abgeholtes lässt sich nicht mehr zurücknehmen
            r = self.oben.frage(b'%s %d' % (k, da[i][0]) + (b' ' + a[1] if k == b'TOP' else b''))
            self.sag(r[:500])
            if r.startswith(b'+OK'):
                self.durchreichen()
        elif k == b'DELE':
            if i not in da:
                return self.sag(fehlt)
            r = self.oben.frage(b'DELE %d' % da[i][0])
            if r.startswith(b'+OK'):
                self.weg.add(i)
            self.sag(r[:500])
        elif k in (b'NOOP', b'RSET'):
            r = self.oben.frage(k)
            if k == b'RSET' and r.startswith(b'+OK'):
                self.weg.clear()
            self.sag(r[:500])
        elif k == b'CAPA':
            self.capa()
        else:
            self.sag(b'-ERR unbekannt')

    def durchreichen(self) -> None:
        strom = self.oben.l.strom(ruhe=self.g['satzende'])
        while True:
            try:
                d = next(strom, None)
            except OSError as e:
                raise ServerWeg(ABBRUCH) from e
            if d is None:
                return
            self.v.sende(d)                                  # bricht die Praxissoftware ab, endet die Sitzung ohne QUIT

    def zu(self) -> None:
        if self.oben:
            self.oben.l.zu()                                 # ohne QUIT: Das Clientmodul löscht nichts
        self.v.zu()
        if self.sperre is not None:
            os.close(self.sperre)


def smtp_durchreichen(sock, ziel: dict, g: dict) -> None:
    """Bytes in beide Richtungen, ungelesen. Spricht das Clientmodul TLS, zeigt der KIM-Filter T2med schon sein eigenes Zertifikat (einer) und
    verschlüsselt zum Clientmodul neu: T2med merkt sich nur einen Fingerprint für Abholen und Senden. Sonst reicht er die Verschlüsselung unberührt durch."""
    with contextlib.ExitStack() as zu:
        oben = zu.enter_context(socket.create_connection((ziel['host'], ziel['smtp_port']), timeout=g['verbinden']))
        oben.setsockopt(socket.IPPROTO_TCP, socket.TCP_NODELAY, 1)
        if ziel['sicher'] == 'tls':
            oben = zu.enter_context(tls_zum_clientmodul(oben, ziel))
        for s in (sock, oben):
            s.settimeout(g['stille'])
        gegen = {sock: oben, oben: sock}
        offen = [sock, oben]
        while offen:
            da = select.select(offen, [], [], g['stille'])[0]
            if not da:
                return
            for s in da:
                d = s.recv(BLOCK)
                while d and isinstance(s, ssl.SSLSocket) and s.pending():        # schon entschlüsselt: Darauf weckt select nicht noch einmal
                    d += s.recv(s.pending())
                if d:
                    gegen[s].sendall(d)
                elif isinstance(s, ssl.SSLSocket):
                    return                                   # TLS kennt kein halbes Ende
                else:
                    offen.remove(s)
                    with contextlib.suppress(OSError):
                        gegen[s].shutdown(socket.SHUT_WR)


# ---- Dienst ------------------------------------------------------------------------------------------------------------
class Dienst:
    def __init__(self, daten: Path, fluechtig: Path, ports: tuple = (11995, 11465), grenzen: dict | None = None, host: str = ''):
        self.daten, self.fluechtig, self.host, self.wunsch = daten, fluechtig, host, dict(zip(('pop', 'smtp'), ports, strict=True))
        self.g, self.start, self.salz = GRENZEN | (grenzen or {}), time.time(), secrets.token_bytes(32)
        self.datei = daten / 'kimfilter.json'
        self.merker = Merker(fluechtig / 'kimfilter-merk.json')
        self.stand = Stand(fluechtig / 'kimfilter.json', self.g['stand'])
        self.e: dict | None = None
        self.marke, self.ctx = None, None
        self.db_gut: dict[str, float] = {}
        self.abgelehnt: dict[bytes, tuple[float, int]] = {}    # Prüfwert → (gesperrt bis, wie oft abgelehnt)
        self.hoerer: dict[str, socket.socket] = {}
        self.port_zeit = {'pop': float('-inf'), 'smtp': float('-inf')}
        self.riegel, self.offen, self.halt = threading.Lock(), {}, threading.Event()
        self.wecker = socket.socketpair()
        self.beschaeftigt = os.open(fluechtig / 'kimfilter.lock', os.O_RDWR | os.O_CREAT | os.O_CLOEXEC | os.O_NOFOLLOW, 0o600)

    def anhalten(self, *_) -> None:
        self.halt.set()
        with contextlib.suppress(OSError):
            self.wecker[1].send(b'x')

    # ---- Abgelehnte Passwörter -----------------------------------------------------------------------------------------
    def schon_abgelehnt(self, wert: bytes) -> bool:
        with self.riegel:
            return self.abgelehnt.get(wert, (float('-inf'), 0))[0] > time.monotonic()

    def ablehnen(self, wert: bytes, antwort: bytes) -> bool:
        """Abgelehnte Anmeldung merken (nur als Prüfwert im Speicher): Fragte T2med damit alle paar Minuten weiter, sperrte der Anbieter das KIM-Konto.

        Immer nur auf Zeit: Auch eine nicht freigeschaltete Karte kann so klingen wie ein falsches Passwort, und danach stimmt dasselbe Passwort wieder.
        Ein anderes Passwort oder eine geänderte Einstellung gilt sofort. Technische Fehler werden nicht gemerkt."""
        if re.search(rb'\[SYS/', antwort, re.I) or not re.search(rb'\[AUTH\]|passw|kennwort|authenti|credential', antwort, re.I):
            return False
        with self.riegel:
            oft = self.abgelehnt.pop(wert, (0, 0))[1] + 1
            if len(self.abgelehnt) >= 200:
                self.abgelehnt.pop(next(iter(self.abgelehnt)))
            self.abgelehnt[wert] = (time.monotonic() + self.g['passwort' if oft == 1 else 'passwort_oft'], oft)
        return True

    def angenommen(self, wert: bytes) -> None:
        with self.riegel:
            self.abgelehnt.pop(wert, None)

    # ---- Datenbank des Moduls ------------------------------------------------------------------------------------------
    def _db(self, modus: str):
        db = sqlite3.connect(f'file:{self.daten / "dokumente.db"}?mode={modus}', uri=True, timeout=5)
        return contextlib.closing(db)

    def abrufstand(self, konto: str) -> tuple[dict, set] | None:
        """(Kennung → Stand des Abrufs, freigegebene Kennungen), nur lesend. None = nicht lesbar."""
        try:
            with self._db('ro') as db:
                return (dict(db.execute('SELECT kennung, stand FROM post_gesehen WHERE postfach = ?', (konto,))),
                        {z[0] for z in db.execute('SELECT kennung FROM kim_frei WHERE postfach = ?', (konto,))})
        except (sqlite3.Error, ValueError, TypeError):
            return None

    def freigeben(self, konto: str, kennungen: set) -> bool:
        """Gehört ab jetzt der Praxissoftware; der Abruf lässt sie aus. Muss stehen, bevor sie die Nachricht sieht."""
        try:
            with self._db('rw') as db, db:
                db.executemany("INSERT OR IGNORE INTO kim_frei (postfach, kennung, grund, zeit) VALUES (?, ?, 'frist', ?)",
                               [(konto, u, int(time.time())) for u in sorted(kennungen)])
            return True
        except sqlite3.Error:
            return False

    def geholt(self, konto: str, kennung: str) -> None:
        try:
            with self._db('rw') as db, db:
                db.execute('UPDATE kim_frei SET geholt = ? WHERE postfach = ? AND kennung = ? AND geholt = 0', (int(time.time()), konto, kennung))
        except sqlite3.Error:
            melde('Abholung nicht vermerkt')                 # die Praxissoftware bekommt ihre Nachricht trotzdem

    # ---- Einstellung und Ports -----------------------------------------------------------------------------------------
    def nachsehen(self) -> bool:
        """Einstellung lesen, wenn sie neu ist. False = sie fehlt, der Filter ist aus."""
        try:
            st = os.stat(self.datei)
            marke = (st.st_ino, st.st_mtime_ns, st.st_size)
            if marke == self.marke:
                return True
            self.marke, e = marke, einstellung(self.datei.read_text(encoding='utf-8'), self.daten)
        except FileNotFoundError:
            return False
        except (OSError, ValueError, KeyError, TypeError, AttributeError):
            melde('Einstellung nicht lesbar' + (', es gilt die bisherige' if self.e else ''))
            return True
        self.e = e
        with self.riegel:
            self.abgelehnt.clear()
        self.stand.nur([k['id'] for k in e['konten']])
        return True

    def oeffnen(self) -> None:
        """Ports öffnen, die zur Einstellung gehören; ist einer belegt, später noch einmal."""
        if self.e and not self.ctx:
            if time.monotonic() - self.port_zeit['pop'] < self.g['port']:
                return
            try:
                namen = [*self.e['namen'], *eigene_adressen([*self.e['quellen'], *(k['host'] for k in self.e['konten'])])]
                self.ctx, abdruck = zertifikat(self.daten / 'kimfilter', namen)
                self.stand.setzen(abdruck=abdruck)
            except (OSError, ValueError, subprocess.SubprocessError):
                melde('Zertifikat nicht erzeugt oder nicht lesbar')
                self.port_zeit['pop'] = time.monotonic()
                return
        soll = {'pop': self.e is not None, 'smtp': self.e is not None and any(k['smtp_port'] for k in self.e['konten'])}
        for art, an in soll.items():
            if not an and art in self.hoerer:
                self.hoerer.pop(art).close()
            if an and art not in self.hoerer and time.monotonic() - self.port_zeit[art] >= self.g['port']:
                self.port_zeit[art] = time.monotonic()
                try:
                    self.hoerer[art] = self._hoerer(self.wunsch[art])
                except OSError:
                    melde(f'Port {self.wunsch[art]} ist belegt, nächster Versuch in Kürze')

    def _hoerer(self, port: int) -> socket.socket:
        if self.host:
            s = socket.create_server((self.host, port), backlog=16)
        elif socket.has_dualstack_ipv6():
            s = socket.create_server(('', port), family=socket.AF_INET6, backlog=16, dualstack_ipv6=True)
        else:
            s = socket.create_server(('', port), backlog=16)
        s.setblocking(False)
        return s

    def port(self, art: str) -> int:
        return self.hoerer[art].getsockname()[1]

    # ---- Laufen --------------------------------------------------------------------------------------------------------
    def laufen(self) -> None:
        """Bis zum Anhalten oder bis die Einstellung fehlt; danach dürfen laufende Sitzungen noch zu Ende kommen."""
        while not self.halt.is_set() and self.nachsehen():
            self.oeffnen()
            self.stand.pflege()
            da = select.select([self.wecker[0], *self.hoerer.values()], [], [], self.g['takt'])[0]
            for art, s in self.hoerer.items():
                if s in da:
                    try:
                        sock, adresse = s.accept()
                    except OSError:
                        self.halt.wait(0.1)
                        continue
                    self.annehmen(art, sock, adresse[0])
        for s in self.hoerer.values():
            s.close()
        self.hoerer = {}
        ende = time.monotonic() + self.g['auslauf']
        while self.offen and time.monotonic() < ende:
            time.sleep(0.05)
        self.stand.setzen(laeuft_seit=0)
        self.stand.pflege(sofort=True)

    def annehmen(self, art: str, sock, roh: str) -> None:
        ip = ipaddress.ip_address(roh.split('%')[0])
        ip = getattr(ip, 'ipv4_mapped', None) or ip
        if ip not in self.e['quellen']:
            self.stand.setzen(abgewiesen={'adresse': str(ip), 'zeit': int(time.time())})
            sock.close()
            return
        with self.riegel:
            darf = sum(self.offen.values()) < self.g['gesamt'] and self.offen.get(ip, 0) < self.g['je_adresse']
            if darf:
                if not self.offen:
                    fcntl.flock(self.beschaeftigt, fcntl.LOCK_SH)
                self.offen[ip] = self.offen.get(ip, 0) + 1
        if not darf:
            sock.close()
            return
        threading.Thread(target=self.einer, args=(art, sock, ip), daemon=True).start()

    def einer(self, art: str, sock, ip) -> None:
        sitzung, unten = None, art == 'pop'                  # unten: Was jetzt scheitert, liegt zwischen T2med und hier
        try:
            sock.setsockopt(socket.IPPROTO_TCP, socket.TCP_NODELAY, 1)   # sonst 40 ms Pause je Antwort
            if art == 'smtp':
                ziel = next((k for k in self.e['konten'] if k['smtp_port']), None)
                if ziel:
                    if ziel['sicher'] == 'tls':
                        sock.settimeout(self.g['handschlag'])
                        unten = True
                        sock = self.ctx.wrap_socket(sock, server_side=True)
                        unten = False
                    self.stand.setzen(smtp=int(time.time()))
                    smtp_durchreichen(sock, ziel, self.g)
                return
            sock.settimeout(self.g['handschlag'])
            sock = self.ctx.wrap_socket(sock, server_side=True)
            sitzung = Sitzung(self, sock)
            sitzung.lauf()
        except (Ende, OSError, ServerWeg) as e:
            if unten and not (sitzung and sitzung.begonnen) and not isinstance(e, ServerWeg):
                self.stand.setzen(handschlag={'grund': handschlag_grund(e), 'zeit': int(time.time())})
        except Zulang:
            with contextlib.suppress(OSError):
                sitzung.sag(b'-ERR Zeile zu lang')
        except Exception as e:  # noqa: BLE001 – nur die Art des Fehlers, nie Inhalte
            melde('unerwarteter Fehler ' + type(e).__name__)
        finally:
            sitzung.zu() if sitzung else sock.close()
            with self.riegel:
                self.offen[ip] -= 1
                if not self.offen[ip]:
                    del self.offen[ip]
                if not self.offen:
                    fcntl.flock(self.beschaeftigt, fcntl.LOCK_UN)


def main() -> int:
    if sys.argv[1:] == ['--pruefen']:                        # Haken „health“: Programm und Bibliotheken lassen sich laden
        return 0
    os.umask(0o077)
    daten = Path(os.environ.get('PRAXISHERZ_DATEN', '/var/lib/praxisherz/dokumente'))
    fluechtig = Path(os.environ.get('PRAXISHERZ_FLUECHTIG', '/run/praxisherz')) / daten.name
    if not os.access(fluechtig, os.W_OK):
        melde('Ordner für flüchtige Daten fehlt')
        return 1
    dienst = Dienst(daten, fluechtig, (int(os.environ.get('KIMFILTER_PORT', '11995')), int(os.environ.get('KIMFILTER_SMTP', '11465'))))
    signal.signal(signal.SIGTERM, dienst.anhalten)
    dienst.laufen()
    return 0


if __name__ == '__main__':
    sys.exit(main())
