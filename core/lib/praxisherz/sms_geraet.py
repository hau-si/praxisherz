"""SMS über ein eigenes Gerät mit SIM-Karte (Wunsch des Nutzers 24.12.2026: SMS-Flat statt Preis je SMS).

Zwei Arten, eine davon ist eingestellt: sms_handy.py (Android-Handy im WLAN mit einer App) oder ein USB-Stick am Server. Welcher Stick steckt, erkennt
Praxisherz selbst: sms_hilink.py (Huawei/Brovi E3372-325) oder sms_stick.py (Quectel EC25 über ModemManager).
Dieser Teil ist für alle gleich: Einstellungen, Bremse, „nie doppelt“, Empfang, Stand für die Oberfläche.

Einstellungen (verbindungen.py, config['sms_geraet']): {art handy|stick, an, ersatz, empfang aus|antwort|anliegen, antwort, seit, je_stunde, je_tag}
beim Handy {adresse, port, nutzer, passwort, sim}, beim Stick freiwillig {passwort, passwort_zeit}. Verschickt wird aus dem Nachrichten-Dienst
(ph-nachrichten) und für Anmeldecodes aus dem root-Dienst.

Nie doppelt: Jede SMS hat eine feste Kennung. Ob sie schon beim Gerät liegt, steht in STATE/geraet-intern.json (0600, ohne Nummern und Texte).
Nur wenn sie dort sicher nicht hinausging (Fehler.sicher), darf der Ersatz (seven.io) sie verschicken.

Empfang: „antwort“ schickt nur den Standardtext zurück, der Inhalt wird nirgends gespeichert; „anliegen“ legt die SMS verschlüsselt (öffentlicher
Schlüssel des Moduls Telefon, Format 2 der Anliegen) in dessen Ausgang/eingang/. Beschreibung: docs/MODUL-SCHNITTSTELLE.md.
Ins Protokoll kommen nie Nummern oder Texte. Dieser Teil lädt die Verbindungsverwaltung nicht (er läuft alle 20 Sekunden).
"""
from __future__ import annotations

import base64
import hashlib
import hmac
import json
import os
import re
import secrets
import time
from datetime import datetime
from pathlib import Path

E = os.environ.get
STATE = Path(E('PRAXISHERZ_NACHRICHTEN_STATE', '/var/lib/praxisherz/nachrichten'))
DIENST = Path(E('PRAXISHERZ_SMS_DIENST', '/var/lib/praxisherz/sms-dienst'))      # 2750 ph-nachrichten:ph-core: nur die Basis liest mit
SPOOL = Path(E('PRAXISHERZ_NACHRICHTEN_SPOOL', '/var/spool/praxisherz/nachrichten'))
ARTEN = ('handy', 'stick')
EMPFANG = ('aus', 'antwort', 'anliegen')
JE_STUNDE, JE_TAG = 20, 100     # Vorgaben der Bremse
ANTWORT_MAX = 320
TEXT_MAX = 2000                 # empfangene SMS eines Absenders, zusammengefasst
GEDULD = 120                    # so lange wird das Gerät erneut versucht, bevor der Ersatz einspringt
HAENGT = 600                    # liegt eine SMS so lange unversandt im Gerät, wird sie dort zurückgenommen
ERNEUT = 120                    # Abstand zwischen zwei Versuchen derselben SMS nach einem Fehlschlag am Gerät …
VERSUCHE = 15                   # … und höchstens so viele
FENSTER = 2 * 86400             # so weit zurück wird der Eingang gelesen
RUHE = 40                       # mehrere SMS desselben Absenders: erst nach dieser Pause übernehmen …
RUHE_MAX = 180                  # … spätestens nach dieser Zeit
ANTWORT_PAUSE = 86400           # je Nummer höchstens eine Standardantwort am Tag (sonst schrieben sich zwei Automaten endlos)
ANTWORT_ALT = 2 * 3600          # auf ältere SMS antwortet niemand mehr von selbst
ANTWORT_TAG = 50                # Standardantworten am Tag
EINGANG_TAG = 200               # übernommene Anliegen am Tag
MERKEN = 14 * 86400
DIENST_ZAHL = 10                # so viele SMS des Mobilfunkanbieters zeigt die Oberfläche (nur Stick, er hat keinen Bildschirm)
NUMMER = re.compile(r'^\+[1-9][0-9]{7,14}$')
MOBIL = re.compile(r'^\+491[567][0-9]{7,9}$')
STEUER = re.compile(r'[\x00-\x08\x0b-\x1f\x7f\u202a-\u202e\u2066-\u2069]')
ZUVIEL = 'Die eingestellte Höchstzahl an SMS über das eigene Gerät ist erreicht; die übrigen gehen später hinaus.'


class Fehler(Exception):
    """sicher = True: Diese SMS ist bestimmt nicht hinausgegangen (dann darf ein anderer Weg sie verschicken)."""

    def __init__(self, text: str, sicher: bool = False, bremse: bool = False) -> None:
        super().__init__(text)
        self.sicher, self.bremse = sicher, bremse


class Unterwegs(Exception):
    """Das Gerät hat die SMS angenommen, aber noch nicht verschickt: beim nächsten Lauf nachsehen."""


# ---- Einstellungen ------------------------------------------------------------------------------------------------------------------------

def zahl(wert: object, name: str, von: int, bis: int, vorgabe: int) -> int:
    if wert in (None, ''):
        return vorgabe
    if isinstance(wert, bool) or not re.fullmatch(r'[0-9]{1,6}', str(wert)) or not von <= int(str(wert)) <= bis:
        raise Fehler(f'{name}: bitte eine Zahl von {von} bis {bis}.')
    return int(str(wert))


def treiber(c: dict):
    """Der Teil für das eingestellte Gerät (erst bei Bedarf geladen)."""
    from . import sms_handy, sms_hilink, sms_stick
    if c.get('art') != 'stick':
        return sms_handy
    return sms_hilink if sms_hilink.schnittstelle() or sms_hilink.steckt() else sms_stick


def einstellen(alt: dict | None, d: dict, jetzt: int | None = None) -> dict:
    """Angaben aus dem Formular prüfen."""
    alt = alt or {}
    art = str(d.get('art') or 'handy')
    if art not in ARTEN:
        raise Fehler('Bitte auswählen, ob ein Handy oder ein USB-Stick benutzt wird.')
    gleich = alt.get('art') == art
    from . import sms_handy, sms_hilink
    eigen = (sms_hilink if art == 'stick' else sms_handy).einstellen(alt if gleich else {}, d)
    empfang = str(d.get('empfang') or 'aus')
    if empfang not in EMPFANG:
        raise Fehler('Bitte auswählen, was mit Antworten geschieht.')
    antwort = str(d.get('antwort') or '').replace('\r', '').strip()
    if len(antwort) > ANTWORT_MAX or STEUER.search(antwort):
        raise Fehler(f'Standardantwort: höchstens {ANTWORT_MAX} Zeichen.')
    if empfang == 'antwort' and not antwort:
        raise Fehler('Bitte den Text der Standardantwort eintragen.')
    # Was vor dem Einschalten (oder vor einem Wechsel der Art oder des Geräts) ankam, bleibt unberührt.
    seit = int(alt.get('seit') or 0) if gleich and alt.get('empfang') == empfang and alt.get('adresse') == eigen.get('adresse') else 0
    return {'art': art, **eigen, 'an': d.get('an') is True, 'ersatz': d.get('ersatz') is True, 'empfang': empfang, 'antwort': antwort,
            'seit': seit or int(jetzt or time.time()), 'je_stunde': zahl(d.get('je_stunde'), 'SMS je Stunde', 1, 500, JE_STUNDE),
            'je_tag': zahl(d.get('je_tag'), 'SMS am Tag', 1, 5000, JE_TAG)}


def ansicht(c: dict | None) -> dict | None:
    """Für die Oberfläche, ohne Passwort."""
    return {**{k: v for k, v in c.items() if k != 'passwort'}, 'passwort_gesetzt': bool(c.get('passwort'))} if c else None


def pruefen(c: dict | None) -> str:
    """„Verbindung prüfen“: verschickt nichts."""
    if not c:
        raise Fehler('Das Gerät ist noch nicht eingerichtet.')
    t = treiber(c)
    z = t.zustand(c)
    if c.get('empfang') != 'aus':
        t.eingang(c, int(time.time()) - 3600)
    if c['art'] == 'stick':
        return f'Stick gefunden{" (" + z["name"] + ")" if z.get("name") else ""}, Netz: {z.get("netz") or "angemeldet"}, Empfang {z.get("signal", 0)} % (keine SMS gesendet).'
    return 'Handy erreichbar, Zugang stimmt (keine SMS gesendet).' + (f' Akku {z["akku"]} %{", lädt" if z["laedt"] else ""}.' if z['akku'] is not None else '')


# ---- Merkzettel des Dienstes (ohne Nummern und Texte) ----------------------------------------------------------------------------------------

def _lesen(datei: Path) -> dict:
    try:
        d = json.loads(datei.read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return {}
    return d if isinstance(d, dict) else {}


def _schreiben(datei: Path, daten: dict, modus: int) -> None:
    tmp = datei.with_name(f'.{datei.name}.{secrets.token_hex(4)}')
    fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, modus)
    try:
        with os.fdopen(fd, 'w', encoding='utf-8') as f:
            f.write(json.dumps(daten, ensure_ascii=False) + '\n')
        os.chmod(tmp, modus)
        os.replace(tmp, datei)
    except OSError:
        tmp.unlink(missing_ok=True)
        raise


class Merkzettel:
    """STATE/geraet-intern.json: salz, liegt {Kennung: Zeit der Übergabe}, fehl {Kennung: [Zeit, Versuche, Grund]}, weg [Zeiten],
    gesehen {Prüfwert: Zeit}, warte, geantwortet, letzte, zahl."""

    def __init__(self, ordner: Path | None = None) -> None:
        self.datei = (ordner or STATE) / 'geraet-intern.json'
        d = _lesen(self.datei)
        self.d = {k: d[k] if isinstance(d.get(k), dict) else {} for k in ('liegt', 'fehl', 'gesehen', 'warte', 'geantwortet', 'letzte', 'zahl')}
        self.d['fehl'] = {a: x for a, x in self.d['fehl'].items() if isinstance(x, list) and len(x) == 3}
        self.d['weg'] = [int(x) for x in d.get('weg', []) if isinstance(x, (int, float))] if isinstance(d.get('weg'), list) else []
        self.d['salz'] = d['salz'] if isinstance(d.get('salz'), str) and len(d['salz']) == 64 else secrets.token_hex(32)

    def pruefwert(self, text: str) -> str:
        return hmac.new(bytes.fromhex(self.d['salz']), text.encode(), hashlib.sha256).hexdigest()[:24]

    def sichern(self, jetzt: float) -> None:
        self.d['weg'] = [x for x in self.d['weg'] if x > jetzt - 86400]
        for k, frist in (('liegt', 86400), ('gesehen', MERKEN), ('geantwortet', MERKEN)):
            self.d[k] = {a: z for a, z in self.d[k].items() if isinstance(z, (int, float)) and z > jetzt - frist}
        self.d['fehl'] = {a: z for a, z in self.d['fehl'].items() if z[0] > jetzt - 86400}
        self.d['letzte'] = {a: z for a, z in self.d['letzte'].items() if isinstance(z, list) and len(z) == 3 and z[0] > jetzt - MERKEN}
        self.d['warte'] = {a: z for a, z in self.d['warte'].items() if isinstance(z, list) and len(z) == 3 and z[2] > jetzt - 86400}
        _schreiben(self.datei, self.d, 0o600)

    def frei(self, c: dict, jetzt: float) -> bool:
        """Bremse: höchstens je_stunde SMS in 60 Minuten und je_tag in 24 Stunden."""
        return sum(x > jetzt - 3600 for x in self.d['weg']) < int(c.get('je_stunde') or JE_STUNDE) and \
            sum(x > jetzt - 86400 for x in self.d['weg']) < int(c.get('je_tag') or JE_TAG)

    def uebergeben(self, kennung: str) -> bool:
        """Hat das Gerät diese SMS schon, ohne dass ihr Ausgang bekannt ist?"""
        return _basis(kennung) in self.d['liegt']

    def heute(self, was: str, jetzt: float, dazu: int = 0) -> int:
        tag = time.strftime('%Y-%m-%d', time.localtime(jetzt))
        x = self.d['zahl'].get(was)
        n = (x[1] if isinstance(x, list) and len(x) == 2 and x[0] == tag else 0) + dazu
        if dazu:
            self.d['zahl'][was] = [tag, n]
        return n


def _basis(kennung: str) -> str:
    return 'ph' + hashlib.sha256((kennung or secrets.token_hex(16)).encode()).hexdigest()[:26]


# ---- Verschicken ----------------------------------------------------------------------------------------------------------------------------

def senden(c: dict, an: str, text: str, kennung: str = '', *, m: Merkzettel | None = None, jetzt: float | None = None, eilig: bool = False, warten: float | None = None) -> None:
    """Eine SMS verschicken; kehrt erst zurück, wenn sie draußen ist. Dieselbe kennung geht nur einmal hinaus.

    Wirft Unterwegs (angenommen, noch nicht draußen) oder Fehler. Ohne Merkzettel (Anmeldecodes, Test) gibt es weder Bremse noch Wiederholung."""
    jetzt = jetzt or time.time()
    t = treiber(c)
    basis = _basis(kennung)
    if m is None:
        try:
            weg, grund = t.senden(c, f'{basis}-0', an, text, offen=False, alter=0, eilig=eilig, warten=warten)
        except Unterwegs:
            return
        if not weg:
            raise Fehler(grund, True)
        return
    offen = basis in m.d['liegt']                           # ein früherer Lauf hat sie übergeben, der Ausgang ist unbekannt
    fehl = m.d['fehl'].get(basis)
    if fehl and not offen and (jetzt - fehl[0] < ERNEUT or fehl[1] >= VERSUCHE):
        raise Fehler(fehl[2], True)
    if not offen and not eilig and not m.frei(c, jetzt):
        raise Fehler(ZUVIEL, True, True)
    n = fehl[1] if fehl else 0
    if not offen:                                           # vor der Anfrage merken: Bricht sie ab, gilt die SMS als vielleicht verschickt
        m.d['liegt'][basis] = int(jetzt)
        m.sichern(jetzt)
    try:
        weg, grund = t.senden(c, f'{basis}-{n}', an, text, offen=offen, alter=jetzt - m.d['liegt'][basis], eilig=eilig, warten=warten)
    except Fehler as e:
        if e.sicher and not offen:
            m.d['liegt'].pop(basis, None)
            m.sichern(jetzt)
            raise
        raise Fehler(str(e)) from None
    m.d['liegt'].pop(basis, None)
    if weg:
        m.d['fehl'].pop(basis, None)
        m.d['weg'].append(int(jetzt))
    else:
        m.d['fehl'][basis] = [int(jetzt), n + 1, grund]
    m.sichern(jetzt)
    if not weg:
        raise Fehler(grund, True)


def gesendet_merken(m: Merkzettel, an: str, modul: str, job: str, jetzt: float) -> None:
    """Welche SMS zuletzt an eine Nummer ging (nur Prüfwert): Eine Antwort verweist dann auf das Anliegen, zu dem sie gehört."""
    m.d['letzte'][m.pruefwert('nr:' + an)] = [int(jetzt), modul, job]
    m.sichern(jetzt)


# ---- Empfangen ------------------------------------------------------------------------------------------------------------------------------

def nummer(roh: object) -> str:
    """Absender in der Form +49…; '' bei Kurzwahlen und Namen (Mobilfunkanbieter, Dienste)."""
    t = re.sub(r'[\s()/.-]', '', roh) if isinstance(roh, str) else ''
    if t.startswith('00'):
        t = '+' + t[2:]
    elif re.fullmatch(r'0[1-9][0-9]{6,12}', t):
        t = '+49' + t[1:]
    return t if NUMMER.match(t) else ''


def als_zeit(roh: object) -> float:
    try:
        d = datetime.fromisoformat(str(roh).replace('Z', '+00:00'))
    except ValueError:
        return 0.0
    return d.timestamp() if d.tzinfo else 0.0


def _verschluesselt(daten: dict, oeffentlich: bytes) -> str:
    """Format 2 der Anliegen: Nur das Modul Telefon kann es öffnen (Vorgaenge::entschluesseln)."""
    from cryptography.hazmat.primitives import hashes, serialization
    from cryptography.hazmat.primitives.asymmetric import padding
    from cryptography.hazmat.primitives.ciphers.aead import AESGCM
    pub = serialization.load_pem_public_key(oeffentlich)
    key, iv = os.urandom(32), os.urandom(12)
    ct = AESGCM(key).encrypt(iv, json.dumps(daten, ensure_ascii=False).encode(), b'praxisherz-vorgang-v2')
    ek = pub.encrypt(key, padding.OAEP(mgf=padding.MGF1(hashes.SHA1()), algorithm=hashes.SHA1(), label=None))
    teile = {'ek': ek, 'iv': iv, 'ct': ct[:-16], 'tag': ct[-16:]}
    return json.dumps({'v': 2, 'cipher': 'AES-256-GCM', **{n: base64.b64encode(x).decode() for n, x in teile.items()}})


def _anliegen(gruppe: list[dict], an: str, m: Merkzettel) -> None:
    """Eine oder mehrere SMS desselben Absenders als ein Anliegen ablegen (nachrichten/telefon/eingang/<Kennung>.json.enc)."""
    ordner = SPOOL / 'telefon' / 'eingang'
    try:
        fd = os.open(ordner / 'telefon-schluessel.pem', os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
        with os.fdopen(fd, 'rb') as f:
            pub = f.read(10000)
    except OSError:
        raise Fehler('Empfangene SMS können noch nicht übergeben werden: Das Modul Telefon ist nicht installiert oder noch nicht aktuell. Sie bleiben so lange im Gerät.') from None
    letzte = m.d['letzte'].get(m.pruefwert('nr:' + an))
    text = STEUER.sub('', '\n'.join(x['text'].strip() for x in gruppe).replace('\r', ''))[:TEXT_MAX].strip()
    wann = datetime.fromtimestamp(gruppe[-1]['zeit']).astimezone()
    daten = {'typ': 'sms', 'received_at': wann.isoformat(timespec='seconds'), 'payload': {
        'quelle': 'sms', 'vorname': '', 'nachname': '', 'geburtsdatum': '', 'telefon': an, 'anliegen': text or '(SMS ohne Text)',
        'bezug': letzte[2] if letzte and letzte[1] == 'telefon' else '', '_kienzlefon': {'erstellt_am': wann.isoformat(timespec='seconds')}}}
    kennung = wann.strftime('%Y%m%d_%H%M%S') + '_sms-' + hashlib.sha256('\n'.join(x['schluessel'] for x in gruppe).encode()).hexdigest()[:12]
    ziel = ordner / f'{kennung}.json.enc'
    tmp = ordner / f'.{kennung}.{secrets.token_hex(4)}'
    try:
        inhalt = _verschluesselt(daten, pub)
    except (ImportError, ValueError):
        raise Fehler('Empfangene SMS ließen sich nicht verschlüsseln; sie bleiben im Gerät.') from None
    try:
        fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o644)
        with os.fdopen(fd, 'w', encoding='utf-8') as f:
            f.write(inhalt)
            os.fchmod(f.fileno(), 0o644)            # der Dienst läuft mit UMask 0077; der Ordner ist nur für Telefon und diesen Dienst offen
        os.replace(tmp, ziel)
    except OSError:
        tmp.unlink(missing_ok=True)
        raise Fehler('Empfangene SMS ließen sich nicht ablegen (Speicherplatz?); sie bleiben im Gerät.') from None


def holen(c: dict, m: Merkzettel, jetzt: float | None = None) -> dict:
    """Empfangene SMS abholen und je nach Einstellung beantworten oder übergeben. Liefert {'anliegen', 'antworten', 'ohne'}."""
    jetzt = jetzt or time.time()
    out = {'anliegen': 0, 'antworten': 0, 'ohne': 0}
    if c.get('empfang') not in ('antwort', 'anliegen'):
        return out
    t = treiber(c)
    gruppen: dict[str, list[dict]] = {}
    for x in t.eingang(c, max(jetzt - FENSTER, float(c.get('seit') or 0))):
        x['pw'] = m.pruefwert('sms:' + x['schluessel'])
        if x['zeit'] < float(c.get('seit') or 0) or x['pw'] in m.d['gesehen']:
            t.loeschen(c, x)                                # nur der Stick löscht: Sein Speicher fasst wenige SMS
            continue
        an = nummer(x['von'])
        if an == '':                                        # Mobilfunkanbieter, Dienste mit Namen oder Kurzwahl: nie ein Anliegen
            if c['art'] == 'stick':
                dienst_merken(x)                            # der Stick hat keinen Bildschirm: Die Oberfläche zeigt sie dem Admin
            m.d['gesehen'][x['pw']] = int(jetzt)
            m.sichern(jetzt)
            t.loeschen(c, x)
            out['ohne'] += 1
            continue
        gruppen.setdefault(an, []).append(x)
    fehler: Fehler | None = None
    for an, gruppe in gruppen.items():
        w = m.pruefwert('nr:' + an)
        bisher = m.d['warte'].get(w)
        if not bisher or bisher[0] != len(gruppe):
            m.d['warte'][w] = [len(gruppe), int(jetzt), int(bisher[2]) if bisher else int(jetzt)]
            if not bisher or jetzt - bisher[2] < RUHE_MAX:
                continue
        elif jetzt - bisher[1] < RUHE and jetzt - bisher[2] < RUHE_MAX:
            continue
        try:
            if c['empfang'] == 'anliegen':
                if m.heute('anliegen', jetzt) >= EINGANG_TAG:
                    raise Fehler('Heute kamen ungewöhnlich viele SMS an; weitere bleiben im Gerät und werden nicht übernommen.')
                _anliegen(gruppe, an, m)
                m.heute('anliegen', jetzt, 1)
                out['anliegen'] += 1
            elif MOBIL.match(an) and jetzt - gruppe[-1]['zeit'] < ANTWORT_ALT and w not in _frisch(m, jetzt) and m.heute('antwort', jetzt) < ANTWORT_TAG:
                try:
                    senden(c, an, str(c['antwort']), 'antwort:' + gruppe[-1]['pw'], m=m, jetzt=jetzt)
                except Unterwegs:
                    m.d['weg'].append(int(jetzt))
                m.d['geantwortet'][w] = int(jetzt)
                m.heute('antwort', jetzt, 1)
                out['antworten'] += 1
        except Fehler as e:
            fehler = fehler or e
            continue
        m.d['warte'].pop(w, None)
        for x in gruppe:
            m.d['gesehen'][x['pw']] = int(jetzt)
        m.sichern(jetzt)
        for x in gruppe:                                    # erst nach dem Merken: Ein Abbruch dazwischen übernimmt sie nicht doppelt
            t.loeschen(c, x)
    m.sichern(jetzt)
    if fehler is not None and not fehler.bremse:
        raise fehler
    return out


def dienst_merken(x: dict) -> None:
    """SMS des Mobilfunkanbieters (z. B. zum Tarif) für die Seite Verbindungen: DIENST/liste.json (0640), höchstens DIENST_ZAHL."""
    alt = _lesen(DIENST / 'liste.json').get('liste')
    neu = {'von': STEUER.sub('', str(x['von'] or ''))[:30], 'text': STEUER.sub('', x['text'])[:500], 'zeit': int(x['zeit'])}
    try:
        _schreiben(DIENST / 'liste.json', {'liste': [neu, *(alt if isinstance(alt, list) else [])][:DIENST_ZAHL]}, 0o640)
    except OSError:                                         # Ordner fehlt noch (legt install.sh an): die übrigen SMS nicht aufhalten
        print('nachrichten: SMS des Mobilfunkanbieters ließ sich nicht merken.', flush=True)


def _frisch(m: Merkzettel, jetzt: float) -> set:
    return {w for w, z in m.d['geantwortet'].items() if z > jetzt - ANTWORT_PAUSE}


# ---- Lauf des Dienstes ------------------------------------------------------------------------------------------------------------------------

STAND_FELDER = ('akku', 'laedt', 'name', 'netz', 'signal')


def stand_merken(ok: bool, meldung: str = '', jetzt: float | None = None, z: dict | None = None) -> None:
    """STATE/geraet.json (0644) für die Oberfläche: erreichbar, Akku bzw. Netz; ohne Nummern und Texte."""
    jetzt = int(jetzt or time.time())
    alt = _lesen(STATE / 'geraet.json')
    neu = {'ok': ok, 'meldung': '' if ok else meldung[:300], 'seit': 0 if ok else int(alt.get('seit') or jetzt) if alt.get('ok') is False else jetzt,
           **{k: alt.get(k) for k in STAND_FELDER}, 'geprueft': int(alt.get('geprueft') or 0), 'zeit': jetzt}
    if z is not None:
        neu |= {**{k: z.get(k) for k in STAND_FELDER}, 'geprueft': jetzt}
    if {k: v for k, v in alt.items() if k != 'zeit'} == {k: v for k, v in neu.items() if k != 'zeit'} and jetzt - int(alt.get('zeit') or 0) < 600:
        return
    _schreiben(STATE / 'geraet.json', neu, 0o644)


def lauf(c: dict | None, jetzt: float | None = None) -> None:
    """Alle 20 Sekunden: SMS abholen (wenn eingeschaltet), alle fünf Minuten Akku und Erreichbarkeit prüfen."""
    jetzt = jetzt or time.time()
    if not c or not (c.get('an') or c.get('empfang') in ('antwort', 'anliegen')):
        (STATE / 'geraet.json').unlink(missing_ok=True)
        return
    z = None
    try:
        if jetzt - int(_lesen(STATE / 'geraet.json').get('geprueft') or 0) >= 300:
            z = treiber(c).zustand(c)
        r = holen(c, Merkzettel(STATE), jetzt)
    except Fehler as e:
        stand_merken(False, str(e), jetzt, z)
        return
    except Exception as e:                  # nie den Versand der übrigen Nachrichten aufhalten  # noqa: BLE001
        print(f'nachrichten: SMS-Gerät: unerwarteter Fehler ({type(e).__name__}).', flush=True)
        stand_merken(False, 'Beim Abholen der SMS trat ein unerwarteter Fehler auf.', jetzt, z)
        return
    stand_merken(True, '', jetzt, z)
    if r['anliegen'] or r['antworten']:
        print(f'nachrichten: SMS-Gerät: {r["anliegen"]} SMS als Anliegen übernommen, {r["antworten"]} beantwortet.', flush=True)
