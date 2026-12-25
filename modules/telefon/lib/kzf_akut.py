"""Akuttermin im Telefonmenü buchen (Wunsch des Nutzers 25.12.2026: „erstmal nur akuttermine übers menu, die anderen als anliegen“; Vorgabe aus).

Nach der Taste für „Termin“ (lib/kzf_einfach.py) fragt das Telefon, ob es um einen Akuttermin geht. Alles andere bleibt eine Aufnahme wie bisher.
Die Zeiten gehören dem Modul Kalender, er allein vergibt sie: Er hält bis zu drei freie Zeiten für diesen Anruf und bucht die gewählte. „Gebucht“
sagt das Telefon nur nach seiner Antwort. Fällt irgendetwas aus, geht der Anruf weiter wie ohne diese Funktion: Aufnahme → Anliegen.

Austausch (Ordner kalender_telefon/menue, siehe docs/MODUL-SCHNITTSTELLE.md):
  bereit.json, schluessel.json   schreibt der Kalender: eingeschaltet, nötige Uhrzeiten, öffentlicher Schlüssel
  auftraege/<32 Hex>.json        schreibt das Telefon: halten, buchen, loslassen – versiegelt, denn darin steht die Rufnummer
  antworten/<32 Hex>.json        schreibt der Kalender, ohne Angaben zur Person
Im Datenordner (<daten>/kienzlefon):
  akut.json                      geänderte Texte (aus anlage.json, lib/anlage.py)
  akut/<name>.*                  feste Ansagen, z-<Tag>-<Minute>.* = Uhrzeiten („Heute um 10 Uhr 20.“), stand.json = Prüfwerte
  run/akut-pause, akut-ordner    Marken: Der Kalender hat nicht geantwortet bzw. der Austauschordner ist für die Anlage nicht beschreibbar
Der Anrufer hört bei bekannter und unbekannter Nummer, bei schon vorhandenem Termin und bei erreichter Grenze dasselbe. Nichts davon kommt ins Protokoll.
"""
from __future__ import annotations

import array
import base64
import fcntl
import json
import os
import re
import sys
import time
import wave
from datetime import date, datetime
from pathlib import Path

import kzf_einfach

ORDNER = 'akut'
MAX_TEXT = 300
# Name → (Titel im Modul, Vorgabetext); gleich Akut::TEXTE in src/Akut.php (Test).
TEXTE = {
    'akut_frage': ('Frage: akut krank?', 'Sind Sie akut krank? Nur dann drücken Sie die 1. Für alle anderen Termine die 2.'),
    'akut_notfall': ('Hinweis auf den Notruf', 'Bei Brustschmerzen oder plötzlicher starker Luftnot legen Sie bitte auf und wählen Sie die 1 1 2.'),
    'akut_frei': ('Vor den freien Zeiten', 'Frei ist:'),
    'akut_t1': ('Nach der ersten Zeit', 'Dafür drücken Sie die 1.'),
    'akut_t2': ('Nach der zweiten Zeit', 'Dafür die 2.'),
    'akut_t3': ('Nach der dritten Zeit', 'Dafür die 3.'),
    'akut_sonst': ('Nach allen Zeiten', 'Passt nichts davon: die 4. Noch einmal hören: die 0.'),
    'akut_erst': ('Nach der Wahl', 'Noch ist der Termin nicht gebucht.'),
    'akut_name': ('Name war nicht zu hören', 'Wir haben nichts gehört. Bitte sagen Sie Ihren Vor- und Nachnamen.'),
    'akut_moment': ('Während der Kalender bucht', 'Einen Moment bitte.'),
    'akut_gebucht': ('Gebucht, danach die Uhrzeit', 'Ihr Akuttermin ist gebucht.'),
    'akut_sms': ('Bestätigung bei einer Handynummer', 'Die Bestätigung kommt per SMS.'),
    'akut_ohne_sms': ('Statt der SMS bei einer Festnetznummer', 'Bitte merken Sie sich die Zeit.'),
    'akut_beschwerden': ('Frage: Beschwerden', 'Zum Schluss: Welche Beschwerden haben Sie?'),
    'akut_ende': ('Am Ende, danach noch einmal die Uhrzeit', 'Zur Erinnerung:'),
    'akut_tschuess': ('Abschied', 'Auf Wiederhören.'),
    'akut_voll': ('Keine Zeit frei', 'Zurzeit können wir keinen Akuttermin vergeben. Wir nehmen Ihr Anliegen auf und melden uns.'),
    'akut_aufnahme': ('Keine Zeit gewählt', 'Dann nehmen wir Ihr Anliegen auf und melden uns.'),
    'akut_weg': ('Zeit inzwischen vergeben', 'Diese Zeit konnten wir leider nicht buchen. Wir melden uns bei Ihnen.'),
    'akut_unklar': ('Der Kalender antwortet nicht', 'Ihr Terminwunsch ist aufgenommen. Wir melden uns bei Ihnen.'),
}
# Diese Ziffern muss der Text nennen, sonst weiß niemand, was zu drücken ist (gleich Akut::ZIFFERN).
ZIFFERN = {'akut_frage': '12', 'akut_t1': '1', 'akut_t2': '2', 'akut_t3': '3', 'akut_sonst': '4'}
# Uhrzeiten nur für die Hörprobe in den Einstellungen: immer da, auch bevor eingeschaltet ist.
BEISPIELE = {'beispiel1': 'Heute um 10 Uhr 20.', 'beispiel2': 'Heute um 10 Uhr 40.'}
MAX_UHRZEITEN = 600                # so viele Uhrzeit-Ansagen höchstens; darüber keine (der Kalender zeigt es an)
Z_BEHALTEN = 7 * 86400             # nicht mehr gebrauchte Uhrzeiten erst nach einer Woche löschen
ZEITPUNKT = re.compile(r'[1-7]-(0\d|1[0-3])\d\d|[1-7]-14[0-3]\d')      # Wochentag 1–7, Minute des Tages 0000–1439

# ---- Zeiten im Ablauf (Sekunden) ---------------------------------------------------------------------------------------
BEREIT_ALT, BEREIT_VOR = 45, 45    # so alt darf das Lebenszeichen des Kalenders sein; so weit darf es in der Zukunft liegen
HALTEN_BIS, HALTEN_WARTEN = 12, 4  # Frist des Auftrags; so lange wird nach dem Hinweis auf den Notruf noch gewartet
BUCHEN_BIS, BUCHEN_NACH = 8, 2
LOSLASSEN_BIS = 300
PAUSE = 60                         # nach einer ausgebliebenen Antwort: so lange für alle wie ohne diese Funktion
STILLE = 3.0                       # länger ist es beim Warten nie still
BLICK = 0.1
BEDENKZEIT_MS = 8000
DURCHGAENGE, NOCHMAL = 2, 3
ALLE = '0123456789'                # „*“ und „#“ zählen nicht, sie werden oft versehentlich gedrückt
MAX_DATEI = 4096
INFO = b'praxisherz-menue-v1'


class Fehler(ValueError):
    pass


def austausch() -> Path:
    """Austauschordner mit dem Modul Kalender (Umgebung nur für Tests und die Vorschau)."""
    return Path(os.environ.get('PRAXISHERZ_TELEFON_KALENDER') or '/var/spool/praxisherz/austausch/kalender_telefon') / 'menue'


# ---- Texte ---------------------------------------------------------------------------------------------------------------
def pruefen(roh) -> dict:
    """Geänderte Texte prüfen (anlage.json: kienzlefon.akut). Leer oder gleich der Vorgabe = Vorgabe."""
    texte = roh.get('texte') if isinstance(roh, dict) and isinstance(roh.get('texte'), dict) else {}
    out = {}
    for name, (titel, vorgabe) in TEXTE.items():
        v = kzf_einfach.STEUER.sub(' ', str(texte.get(name) or '')).strip()
        if v in ('', vorgabe):
            continue
        if len(v) > MAX_TEXT:
            raise Fehler(f'{titel}: höchstens {MAX_TEXT} Zeichen.')
        fehlt = [z for z in ZIFFERN.get(name, '') if not re.search(rf'(?<!\d){z}(?!\d)', v)]
        if fehlt:
            raise Fehler(f'{titel}: Der Text muss die {" und die ".join(fehlt)} nennen.')
        if name == 'akut_notfall' and not re.search(r'1\s?1\s?2', v):
            raise Fehler(f'{titel}: Der Text muss die 1 1 2 nennen.')
        out[name] = v
    return {'texte': out}


def lesen(kzf_daten: Path) -> dict:
    try:
        return pruefen(json.loads((kzf_daten / 'akut.json').read_text(encoding='utf-8')))
    except (OSError, ValueError):
        return {'texte': {}}


def ansagen(e: dict) -> dict[str, str]:
    return {name: e['texte'].get(name) or vorgabe for name, (_, vorgabe) in TEXTE.items()}


# ---- Uhrzeiten -----------------------------------------------------------------------------------------------------------
def uhrzeiten(liste) -> dict[str, str] | None:
    """Ansagen zu den Uhrzeiten aus bereit.json („1-0620“ = Montag, Minute 620): Name → Text. None = zu viele oder unbrauchbar."""
    if not isinstance(liste, list) or not all(isinstance(x, str) and ZEITPUNKT.fullmatch(x) for x in liste):
        return None
    out = {}
    for x in sorted(set(liste)):
        tag, minute = int(x[0]), x[2:]
        uhr = kzf_einfach.uhr(datetime(2000, 1, 1, *divmod(int(minute), 60)))
        out[f'z-heute-{minute}'] = f'Heute um {uhr}.'
        out[f'z-morgen-{minute}'] = f'Morgen um {uhr}.'
        out[f'z-{tag}-{minute}'] = f'Am {kzf_einfach.WOCHENTAGE[tag - 1]} um {uhr}.'
        if len(out) > MAX_UHRZEITEN:
            return None
    return out


def z_name(t: datetime, heute: date) -> str | None:
    """Ansage zu einer Zeit, in dem Augenblick bestimmt, in dem sie gesprochen wird. None = vorbei oder mehr als sechs Tage weg („am Montag“ wäre zweideutig)."""
    tage = (t.date() - heute).days
    if not 0 <= tage <= 6:
        return None
    return f'z-{("heute", "morgen")[tage] if tage < 2 else t.isoweekday()}-{t.hour * 60 + t.minute:04d}'


# ---- Bereit? ---------------------------------------------------------------------------------------------------------------
def _json_lesen(pfad: Path, hoechstens: int = MAX_DATEI) -> dict | None:
    try:
        if pfad.is_symlink() or pfad.stat().st_size > hoechstens:
            return None
        d = json.loads(pfad.read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return None
    return d if isinstance(d, dict) and d.get('format') == 1 else None


def bereit_lesen() -> dict | None:
    """bereit.json des Kalenders, ohne Rücksicht auf ihr Alter (für die Ansagen)."""
    return _json_lesen(austausch() / 'bereit.json', 20000)


def _b64(roh: bytes) -> str:
    return base64.urlsafe_b64encode(roh).rstrip(b'=').decode()


def _roh(s, laenge: int) -> bytes | None:
    try:
        r = base64.urlsafe_b64decode(str(s) + '=' * (-len(str(s)) % 4))
    except ValueError:
        return None
    return r if len(r) == laenge else None


def schluessel() -> bytes | None:
    return _roh((_json_lesen(austausch() / 'schluessel.json') or {}).get('pk'), 32)


def fehlende(kzf_daten: Path, bereit: dict | None) -> list[str]:
    """Welche Ansagen fehlen noch? Es zählt alles oder nichts."""
    namen = [*TEXTE, *(uhrzeiten((bereit or {}).get('ansagen')) or {})]
    return [n for n in namen if not (kzf_daten / ORDNER / f'{n}.ulaw').is_file()]


def _marke(pfad: Path, an: bool) -> None:
    try:
        if an:
            pfad.touch()
        else:
            pfad.unlink(missing_ok=True)
    except OSError:
        pass


def moeglich(kzf_daten: Path, runtime: Path) -> bool:
    """Lässt sich gerade buchen? Nur ein Blick auf Dateien dieses Servers, damit die Taste „Termin“ für niemanden langsamer wird."""
    m = austausch()
    try:
        alter = time.time() - (m / 'bereit.json').stat().st_mtime
    except OSError:
        return False
    b = bereit_lesen()
    if b is None or b.get('an') is not True or b.get('termintage') is not True or not -BEREIT_VOR <= alter <= BEREIT_ALT:
        return False
    if not uhrzeiten(b.get('ansagen')) or fehlende(kzf_daten, b) or schluessel() is None:
        return False
    schreibbar = (m / 'auftraege').is_dir() and not (m / 'auftraege').is_symlink() and os.access(m / 'auftraege', os.W_OK | os.X_OK)
    _marke(runtime / 'akut-ordner', not schreibbar)
    if not schreibbar:
        return False
    try:
        # abs: Wurde die Uhr des Servers zurückgestellt, liegt die Marke in der Zukunft und gilt nicht mehr
        return abs(time.time() - (runtime / 'akut-pause').stat().st_mtime) > PAUSE
    except OSError:
        return True


def nummer(config, umgebung: dict) -> str | None:
    """Rufnummer des Anrufers als +49…; None = unterdrückt, nicht wählbar, gesperrt oder die Praxis selbst (gleiche Regeln wie kzf_rueckruf.nummer_regeln)."""
    from kienzlefon.config import caller_id_or_none
    from kienzlefon.dialing import canonical_practice_number, decide_number
    pres = str(umgebung.get('agi_callingpres') or '0')
    nr = re.sub(r'[\s()/-]', '', caller_id_or_none(umgebung.get('agi_callerid')) or '')
    if not pres.isdigit() or int(pres) & 0x60 or nr in config.local_extensions:
        return None
    if not re.fullmatch(r'(0|0049|\+49|49)[1-9]\d{5,13}', nr) and not re.fullmatch(r'(\+|00)[1-9]\d{6,14}', nr):
        return None
    regeln = config.dial_rules
    e = decide_number(regeln, nr)
    if not e.allowed or re.match(r'4919', e.normalized):
        return None
    try:
        if e.normalized == canonical_practice_number(regeln):
            return None
    except (AttributeError, ValueError):
        pass
    return '+' + e.normalized.removeprefix('00')


# ---- Aufträge an den Kalender ------------------------------------------------------------------------------------------------
def versiegeln(klar: dict, pk: bytes, art: str, name: str, *, esk: bytes | None = None, nonce: bytes | None = None) -> dict:
    """Hülle für den Kalender (X25519, HKDF-SHA-256, ChaCha20-Poly1305). esk und nonce nur für die gemeinsame Prüfdatei."""
    from cryptography.hazmat.primitives import hashes, serialization
    from cryptography.hazmat.primitives.asymmetric.x25519 import X25519PrivateKey, X25519PublicKey
    from cryptography.hazmat.primitives.ciphers.aead import ChaCha20Poly1305
    from cryptography.hazmat.primitives.kdf.hkdf import HKDF
    geheim = X25519PrivateKey.from_private_bytes(esk) if esk else X25519PrivateKey.generate()
    epk = geheim.public_key().public_bytes(serialization.Encoding.Raw, serialization.PublicFormat.Raw)
    nonce = nonce or os.urandom(12)
    k = HKDF(algorithm=hashes.SHA256(), length=32, salt=epk + pk, info=INFO).derive(geheim.exchange(X25519PublicKey.from_public_bytes(pk)))
    ct = ChaCha20Poly1305(k).encrypt(nonce, json.dumps(klar, ensure_ascii=False, separators=(',', ':')).encode(), INFO + f'|{art}|{name}'.encode())
    return {'format': 1, 'epk': _b64(epk), 'nonce': _b64(nonce), 'ct': _b64(ct)}


class Auftraege:
    """Ein Anruf gegenüber dem Kalender. Nichts hier spricht; jede Datei wird erst fertig geschrieben und dann umbenannt."""

    def __init__(self):
        self.pk = schluessel()
        self.anruf = os.urandom(16).hex()

    def ablegen(self, art: str, frist: int, **mehr) -> tuple[str, float] | None:
        """@return (Kennung, Ende der Frist nach time.monotonic) oder None, wenn nichts abgelegt werden konnte. Gewartet wird nie nach der Uhr: Wird sie zurückgestellt,
        hinge der Anrufer sonst stundenlang in „Einen Moment bitte“."""
        name, jetzt = os.urandom(16).hex(), int(time.time())
        o = austausch() / 'auftraege'
        tmp = o / f'.{os.urandom(8).hex()}.tmp'
        try:
            huelle = versiegeln({'format': 1, 'art': art, 'anruf': self.anruf, 'zeit': jetzt, 'bis': jetzt + frist, **mehr}, self.pk, 'auftrag', name)
            tmp.write_text(json.dumps(huelle), encoding='utf-8')
            os.chmod(tmp, 0o660)       # der Dienst der Anlage läuft mit UMask 0077, der Kalender ist ein anderer Benutzer
            os.replace(tmp, o / f'{name}.json')
        except Exception:  # noqa: BLE001 – Platte voll, Ordner weg, Schlüssel unbrauchbar: kein Auftrag
            try:
                tmp.unlink(missing_ok=True)
            except OSError:
                pass
            return None
        return name, time.monotonic() + frist

    @staticmethod
    def zurueckziehen(name: str) -> bool:
        """True = Der Kalender hatte den Auftrag noch nicht, es ist sicher nichts geschehen."""
        try:
            (austausch() / 'auftraege' / f'{name}.json').unlink()
            return True
        except OSError:
            return False

    @staticmethod
    def antwort(name: str) -> dict | None:
        f = austausch() / 'antworten' / f'{name}.json'
        d = _json_lesen(f)
        if d is None or d.get('auftrag') != name or not isinstance(d.get('stand'), str):
            return None
        try:
            f.unlink()
        except OSError:
            pass
        return d

    def loslassen(self) -> None:
        self.ablegen('loslassen', LOSLASSEN_BIS)


def zeiten_lesen(antwort: dict | None, jetzt: float) -> list[tuple[int, int]]:
    """Gehaltene Zeiten [(Nummer, Beginn)]; bei allem Unerwarteten keine."""
    z = (antwort or {}).get('zeiten')
    if (antwort or {}).get('stand') != 'frei' or not isinstance(z, list) or not 1 <= len(z) <= 3:
        return []
    out = []
    for n, x in enumerate(z, 1):
        if not isinstance(x, dict) or x.get('nr') != n or type(x.get('beginn')) is not int or not jetzt < x['beginn'] < jetzt + 8 * 86400:
            return []
        out.append((n, x['beginn']))
    return out


# ---- Aufnahme ------------------------------------------------------------------------------------------------------------------
LAUT, LAUT_SEKUNDEN = 300, 0.3     # Effektivwert eines Stücks von 20 ms (von 32 767); so lange muss zusammen etwas zu hören sein


def zu_hoeren(pfad: Path) -> bool:
    """Hat jemand gesprochen? Eine stille Aufnahme ist auch eine Datei. Lässt sie sich nicht lesen, gilt sie als gesprochen."""
    try:
        if pfad.stat().st_size <= 44:
            return False
    except OSError:
        return False
    try:
        with wave.open(str(pfad), 'rb') as w:
            if w.getsampwidth() != 2:
                return True
            kanaele, rate = w.getnchannels(), w.getframerate()
            werte = array.array('h', w.readframes(w.getnframes()))
    except (OSError, EOFError, ValueError, wave.Error):
        return True
    if sys.byteorder == 'big':
        werte.byteswap()
    stueck = max(1, rate * kanaele // 50)
    laut = sum(1 for i in range(0, len(werte) - stueck + 1, stueck) if sum(x * x for x in werte[i:i + stueck]) >= LAUT * LAUT * stueck)
    return laut * 0.02 >= LAUT_SEKUNDEN - 1e-9


# ---- Der Ablauf am Telefon --------------------------------------------------------------------------------------------------------
# Ergebnis: normal = heutige Aufnahme, akut = heutige Aufnahme mit der Marke „Akut“, fertig = der Anruf ist zu Ende geführt
NORMAL, AKUT, FERTIG = 'normal', 'akut', 'fertig'


class Akut:
    def __init__(self, ablauf, nr: str):
        self.a = ablauf
        self.k = ablauf.channel
        self.nr = nr
        self.auftraege: Auftraege | None = None
        self.haelt = False                                   # der Kalender hält (vielleicht) Zeiten für diesen Anruf
        self.gefragt = ''                                    # Auftrag „halten“
        self.auftrag: tuple[str, float] | None = None        # laufende Buchung, deren Ausgang noch offen ist
        self.beginn = 0
        self.stand = ''                                      # wunsch, abgebrochen, unklar, weg, gebucht – so steht es auch am Anruf
        self.sms = False
        self.grund = False

    # ---- Kleinteile
    def _datei(self, name: str) -> Path:
        return self.a.kzf / ORDNER / name

    def _da(self, name: str | None) -> bool:
        return name is not None and self._datei(name).with_suffix('.ulaw').is_file()

    def _sage(self, name: str, ziffern: str = '') -> str | None:
        return self.k.stream_file(self._datei(name), ziffern) or None

    def _z(self, beginn: int) -> str | None:
        t = datetime.fromtimestamp(beginn, self.a.config.practice.timezone).replace(tzinfo=None)
        return z_name(t, self.a._jetzt().date())

    def _uhrzeit(self, beginn: int):
        """Erst beim Sprechen bestimmt: Wer kurz vor Mitternacht noch einmal hört, darf danach nicht mehr „morgen“ hören."""
        erst = self._z(beginn)
        return lambda: neu if self._da(neu := self._z(beginn)) else erst

    def _sage_zeit(self, ziffern: str = '') -> bool:
        """Die gewählte Zeit noch einmal; False = Die Ansage dazu gibt es nicht."""
        name = self._z(self.beginn)
        if not self._da(name):
            return False
        self._sage(name, ziffern)
        return True

    def _ziffer(self) -> str | None:
        """Auf eine Ziffer warten; „*“ und „#“ verlängern die Bedenkzeit nicht und zählen nicht."""
        ende = time.monotonic() + BEDENKZEIT_MS / 1000
        while (rest := int((ende - time.monotonic()) * 1000)) > 0:
            r = self.k.command(f'WAIT FOR DIGIT {rest}')
            if r.result <= 0:
                return None
            if chr(r.result) in ALLE:
                return chr(r.result)
        return None

    def _frage(self, folge: list, gueltig: str) -> str | None:
        """Ansagen mit Tasten: höchstens zwei Durchgänge, „0“ (noch einmal hören) zählt bis zu dreimal nicht. None = keine gültige Taste."""
        durchgang = nochmal = 0
        while durchgang < DURCHGAENGE:
            z = None
            for name, tasten in folge:
                z = self._sage(name() if callable(name) else name, ALLE if tasten else '')
                if z:
                    break
            z = z or self._ziffer()
            if z == '0' and '0' in gueltig:
                nochmal += 1
                if nochmal <= NOCHMAL:
                    continue
            elif z is not None and z in gueltig:
                return z
            elif z is not None:
                self.a._sage('ungueltig')
            durchgang += 1
        return None

    def _merken(self, **werte) -> None:
        """Marke am Anruf (call.json): nur Stand und Zeit, nichts zur Person."""
        call = self.a.call
        if call is None or self.a.call_queued:
            return
        d = call.load()
        d['_kienzlefon']['akut'] = {'stand': 'wunsch', 'beginn': 0, 'gesagt': False, 'sms': False, **d['_kienzlefon'].get('akut', {}), **werte}
        call.save(d)

    def _loslassen(self) -> None:
        if self.haelt and self.auftraege is not None:
            self.auftraege.zurueckziehen(self.gefragt)       # liegt er noch da, sucht der Kalender gar nicht erst
            self.auftraege.loslassen()
        self.haelt = False

    def _warten(self, name: str, bis: float) -> dict | None:
        """Auf die Antwort warten, höchstens bis dahin (time.monotonic); nach drei Sekunden Stille kommt „Einen Moment bitte“."""
        still = time.monotonic()
        while True:
            if (d := self.auftraege.antwort(name)) is not None:
                return d
            if time.monotonic() >= bis:
                return None
            if time.monotonic() - still >= STILLE - 2 * BLICK:
                self._sage('akut_moment')
                still = time.monotonic()
            time.sleep(BLICK)

    # ---- Ablauf
    def fuehren(self) -> str:
        """Störungen enden immer in einer Aufnahme; nur das Auflegen geht nach oben durch, nachdem aufgeräumt ist."""
        from kienzlefon.agi import AgiHangup
        try:
            return self._fuehren()
        except AgiHangup:
            self._aufgelegt()
            raise
        except Exception:  # noqa: BLE001
            return self._gestoert()

    def _fuehren(self) -> str:
        wahl = self._frage([('akut_frage', True)], '12')
        if wahl != '1':
            return NORMAL
        zeiten = self._halten()
        zeiten = [(n, b) for n, b in zeiten if self._da(self._z(b))]
        if not zeiten:
            self._loslassen()
            self._sage('akut_voll')
            return AKUT
        folge = [('akut_frei', False)]
        for n, b in zeiten:
            folge += [(self._uhrzeit(b), True), (f'akut_t{n}', True)]
        wahl = self._frage([*folge, ('akut_sonst', True)], '04' + ''.join(str(n) for n, _ in zeiten))
        if wahl is None or wahl == '4':
            self._loslassen()
            self._sage('akut_aufnahme')
            return AKUT
        self.beginn = dict(zeiten)[int(wahl)]
        if not self._person():
            return AKUT if self.a.call is None else self._ohne_termin()
        return self._buchen(int(wahl))

    def _halten(self) -> list[tuple[int, int]]:
        """Der Hinweis auf den Notruf läuft immer ganz; derweil sucht der Kalender die Zeiten heraus."""
        self.auftraege = Auftraege()
        x = self.auftraege.ablegen('halten', HALTEN_BIS, nummer=self.nr)
        if x is not None:
            self.gefragt, self.haelt = x[0], True
        self._sage('akut_notfall')
        if x is None:
            return []
        d = self.auftraege.antwort(x[0])
        if d is None:
            ende = time.monotonic() + HALTEN_WARTEN
            self._sage('akut_moment')
            d = self._warten(x[0], ende)
        if d is None:
            _marke(self.a.config.paths.runtime / 'akut-pause', True)
        elif d['stand'] == 'voll':
            self.haelt = False
        return zeiten_lesen(d, time.time())

    def _person(self) -> bool:
        """Name und je nach Nummer das Geburtsdatum aufnehmen. False = ohne Namen kein Termin."""
        from kienzlefon.models import CallType, FieldName
        self._sage_zeit()
        self._sage('akut_erst')
        self.a.call = self.a._create_call_if_admitted(CallType.APPOINTMENT, 'termin')
        if self.a.call is None:
            self._loslassen()
            return False
        self.a._stat_route('appointment')
        self.stand = 'abgebrochen'
        self._merken(stand=self.stand, beginn=self.beginn)
        fragen = self.a._geburtsdatum_fragen()
        self.a._sage('hinweis')
        self.a._feld(FieldName.LAST_NAME, 'name', 'name.wav', lang=False)
        name = self.a.call.audio_directory / 'name.wav'
        if not zu_hoeren(name):
            self._name_nochmal(name)
        if not zu_hoeren(name):
            return False
        if fragen:
            self.a._feld(FieldName.BIRTH_DATE, 'geburtsdatum', 'geburtsdatum.wav', lang=False)
        return True

    def _name_nochmal(self, pfad: Path) -> None:
        self._sage('akut_name')
        call = self.a.call
        d = call.load()
        call._audio_entry(d, pfad.name).update(status='recorded', transkribieren=True)
        call.save(d)
        r = self.k.record(pfad, silence_seconds=self.a.config.recording.short_silence_seconds, max_seconds=self.a.config.recording.short_max_seconds)
        call.set_audio_record_status(pfad.name, r.status, r.present)

    def _ohne_termin(self) -> str:
        """Kein Name zu hören: Aufnahme wie bisher, ohne noch einmal nach dem Namen zu fragen."""
        self._loslassen()
        self.stand = 'wunsch'
        self._merken(stand=self.stand, beginn=0)
        self._sage('akut_aufnahme')
        return self._rest(lambda: self.a._sage('termin_frage'))

    def _buchen(self, wahl: int) -> str:
        # Erst „unklar“ vermerken: Bricht alles ab, sieht das Team im Kalender nach
        self.stand = 'unklar'
        self._merken(stand=self.stand)
        self.auftrag = self.auftraege.ablegen('buchen', BUCHEN_BIS, nr=wahl, nummer=self.nr, vorgang=self.a.call.call_id)
        if self.auftrag is not None:
            self._sage('akut_moment')
            self._ausgang(self._warten)
        else:
            self._nicht_gebucht()
        if self.stand != 'gebucht':
            self._sage('akut_weg' if self.stand == 'weg' else 'akut_unklar')
            return self._rest(lambda: self._sage('akut_beschwerden'))
        self._sage('akut_gebucht')
        if self._sage_zeit():
            self._merken(gesagt=True)
        self._sage('akut_sms' if self.sms else 'akut_ohne_sms')
        return self._rest(lambda: self._sage('akut_beschwerden'), self._erinnerung)

    def _ausgang(self, warten) -> None:
        """Antwort auf „buchen“ abwarten und den Ausgang festhalten. Nur eine gelesene Antwort mit derselben Zeit heißt „gebucht“."""
        name, bis = self.auftrag
        d = warten(name, bis + BUCHEN_NACH)
        if d is None and self.auftraege.zurueckziehen(name):
            self.auftrag = None
            _marke(self.a.config.paths.runtime / 'akut-pause', True)
            return self._nicht_gebucht()
        d = d or self.auftraege.antwort(name)
        self.auftrag = None
        if d is not None and d['stand'] == 'gebucht' and d.get('beginn') == self.beginn:
            self.haelt = False
            self.stand, self.sms = 'gebucht', d.get('sms') is True
            self._merken(stand=self.stand, sms=self.sms)
        elif d is not None and d['stand'] == 'weg':
            self.haelt = False
            self.stand = 'weg'
            self._merken(stand=self.stand)
        else:
            self._loslassen()
            _marke(self.a.config.paths.runtime / 'akut-pause', True)
        return None

    def _nicht_gebucht(self) -> None:
        self._loslassen()
        self.stand = 'weg'
        self._merken(stand=self.stand)

    def _erinnerung(self) -> None:
        if self._da(self._z(self.beginn)):
            self._sage('akut_ende')
            self._sage_zeit()
            self._merken(gesagt=True)
        self._sage('akut_tschuess')

    def _rest(self, frage, ende=None) -> str:
        """Frage, eine Aufnahme, Abschied. Scheitert die Aufnahme, bleiben Name und Stand am Anliegen."""
        from kienzlefon.agi import AgiHangup
        from kienzlefon.models import FieldName
        try:
            if not self.grund:
                self.grund = True
                try:
                    frage()
                except AgiHangup:
                    raise
                except Exception:  # noqa: BLE001 – die Frage ist nicht zu hören, der Signalton der Aufnahme schon
                    pass
                r = self.a.config.recording
                pfad = self.a.call.begin_audio(FieldName.REASON, 'grund.wav')
                x = self.k.record(pfad, silence_seconds=r.long_silence_seconds, max_seconds=r.long_max_seconds)
                self.a.call.set_audio_record_status('grund.wav', x.status, x.present)
                if x.status == 'ERROR' and self.stand not in ('gebucht', 'unklar'):
                    self.a.call.add_error('RECORDING_FAILED', 'aufnahme', 'Aufnahme fehlgeschlagen: grund.wav')
        except AgiHangup:
            raise
        except Exception:  # noqa: BLE001
            pass
        if ende is not None:
            ende()
        else:
            self.a._sage('danke')
        self.a._finish_call('abgeschlossen')
        return FERTIG

    # ---- Wenn etwas dazwischenkommt
    def _aufgelegt(self) -> None:
        """Aufgelegt: Eine laufende Buchung zurückziehen; hat der Kalender sie schon, die Antwort abwarten (gesprochen wird nichts mehr)."""
        try:
            if self.auftrag is not None:
                name = self.auftrag[0]
                if self.auftraege.zurueckziehen(name):
                    self.auftrag = None
                    self._loslassen()
                    self.stand = 'abgebrochen'
                    self._merken(stand=self.stand)
                else:
                    self._ausgang(self._still_warten)
            self._loslassen()
        except Exception:  # noqa: BLE001 – am Anruf steht dann noch „unklar“ oder „abgebrochen“
            pass

    def _still_warten(self, name: str, bis: float) -> dict | None:
        while (d := self.auftraege.antwort(name)) is None and time.monotonic() < bis:
            time.sleep(BLICK)
        return d

    def _gestoert(self) -> str:
        """Technischer Fehler: Buchung klären, Zeiten freigeben und mit der Aufnahme weitermachen."""
        from kienzlefon.agi import AgiHangup
        try:
            if self.auftrag is not None:
                self._ausgang(self._warten)
            self._loslassen()
        except AgiHangup:
            self._aufgelegt()
            raise
        except Exception:  # noqa: BLE001 – auch das Warten mit Ansage geht nicht: still abwarten, was der Kalender sagt
            self._aufgelegt()
        if self.a.call is None:
            return NORMAL if self.auftraege is None else AKUT
        if self.a.call_queued:
            return FERTIG
        try:
            if self.stand in ('', 'abgebrochen'):
                self.stand = 'wunsch'
                self._merken(stand=self.stand, beginn=0)
            if self.stand in ('weg', 'unklar'):
                self._sage(f'akut_{self.stand}')
            return self._rest(lambda: (self._sage('akut_aufnahme'), self.a._sage('termin_frage')) if self.stand == 'wunsch' else self._sage('akut_beschwerden'),
                              self._erinnerung if self.stand == 'gebucht' else None)
        except AgiHangup:
            raise
        except Exception:  # noqa: BLE001 – den Rest übernimmt der einfache Ablauf (_queue_partial_call)
            return FERTIG


def beginnen(ablauf) -> str:
    """Nach der Taste „Termin“: normal, akut oder fertig. Ohne eingeschalteten, erreichbaren Kalender sofort „normal“, ohne ein Wort."""
    if not moeglich(ablauf.kzf, Path(ablauf.config.paths.runtime)):
        return NORMAL
    nr = nummer(ablauf.config, ablauf.channel.environment)
    return Akut(ablauf, nr).fuehren() if nr is not None else NORMAL


# ---- Ansagen erzeugen (aus lib/einfach-erzeugen) ----------------------------------------------------------------------
def erzeugen(config, kzf_daten: Path) -> str:
    """Feste Ansagen, sobald es den Kalender gibt (für die Hörprobe auch vor dem Einschalten); Uhrzeiten nur, wenn eingeschaltet ist."""
    if not austausch().parent.is_dir():
        return 'Akuttermin am Telefon: kein Kalender'
    b = bereit_lesen() or {}
    zeiten = uhrzeiten(b.get('ansagen')) if b.get('an') is True else {}
    from kienzlefon.prompts import PromptGenerator
    gen = PromptGenerator(config)
    stimme = kzf_einfach.stimme_kennung(config)
    ordner = kzf_daten / ORDNER
    ordner.mkdir(mode=0o750, exist_ok=True)
    alle = os.environ.get('PRAXISHERZ_ALLE_NEU') == '1'
    # Hunderte Ansagen dauern: Kommt der tägliche Abgleich dazwischen, spricht nur einer. „Alle neu“ wartet, bis der andere fertig ist.
    with open(ordner / '.sperre', 'a', encoding='utf-8') as sperre:
        try:
            fcntl.flock(sperre, fcntl.LOCK_EX | (0 if alle else fcntl.LOCK_NB))
        except BlockingIOError:
            return 'Ansagen für den Akuttermin entstehen schon'
        neu = sprechen(gen, stimme, ordner, {**ansagen(lesen(kzf_daten)), **BEISPIELE, **(zeiten or {})}, alle)
    return (f'{neu} Ansagen für den Akuttermin neu' if neu else 'Ansagen für den Akuttermin aktuell') + ('' if zeiten is not None else ', zu viele Uhrzeiten')


def sprechen(gen, stimme: str, ordner: Path, soll: dict[str, str], alle: bool, vorsatz: str = 'akut', wechselnd: tuple[str, ...] = ('z-',)) -> int:
    """Fehlende und geänderte Ansagen erzeugen (Name → Satz); wechselnd = Anfänge der Namen, die wieder verschwinden dürfen. Auch für lib/kzf_terminanruf.py."""
    try:
        stand = json.loads((ordner / 'stand.json').read_text(encoding='utf-8'))
        stand = {'da': dict(stand['da']), 'weg': dict(stand['weg'])}
    except (OSError, ValueError, KeyError, TypeError):
        stand = {'da': {}, 'weg': {}}
    neu, jetzt = 0, int(time.time())
    for name, satz in soll.items():
        pw = kzf_einfach._pruef(satz, stimme)
        if not alle and stand['da'].get(name) == pw and (ordner / f'{name}.ulaw').is_file():
            continue
        kzf_einfach._ton(gen, satz, ordner / name, f'{vorsatz}-{name}')
        stand['da'][name] = pw
        neu += 1
        kzf_einfach._json(ordner / 'stand.json', stand)
    # Nicht mehr gebrauchte Uhrzeiten: erst nach einer Woche weg, ein laufender Anruf kann sie noch brauchen
    da = {f.name.split('.')[0] for f in ordner.iterdir() if f.name.startswith(wechselnd)}
    stand['weg'] = {n: stand['weg'].get(n, jetzt) for n in da - soll.keys()}
    for n in [n for n, seit in stand['weg'].items() if jetzt - int(seit) > Z_BEHALTEN]:
        for f in ordner.glob(f'{n}.*'):
            f.unlink(missing_ok=True)
        stand['da'].pop(n, None)
        del stand['weg'][n]
    kzf_einfach._json(ordner / 'stand.json', stand)
    return neu
