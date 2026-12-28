"""Zuordnungsdatei für „Zahlen aus T2med“ vom Lizenzserver holen (root-Dienst praxisherz-lizenz). Beschreibung: docs/LIZENZ.md.

Geholt wird auf Klick eines Admins. Der tägliche Lauf von praxisherz-lizenz fragt nur nach, ob es eine neue gibt, und das nur, wenn schon einmal eine
geladen wurde. Hat jemand am T2med-Server eingeschaltet, dass er neue Zuordnungen von selbst einspielt, bittet das Webinterface danach um sie
(nachladen). Der Lizenzserver unterschreibt mit seinem Schlüssel; geprüft wird hier und noch einmal vom Agent auf dem T2med-Server, der diesem Server
nicht vertrauen muss. Deshalb bleibt das Paket mit seiner Unterschrift unverändert liegen.

Dateien in /var/lib/praxisherz/lizenz: zuordnung.json (Paket, nur root und das Webinterface) und zuordnung-stand.json (ohne Inhalt, für die Seite)."""
import base64
import contextlib
import fcntl
import hashlib
import json
import os
import re
import shutil
import time

from . import lizenz, release

FORMAT = 'praxisherz-zuordnung-1'
FORMAT_STAND = 'praxisherz-zuordnung-stand-1'
ZWECK = 't2med-zahlen'
MAX = 256 * 1024
PAKET_MAX = 1024 * 1024
FASSUNG = re.compile(r'20\d\d-[01]\d-[0-3]\d', re.ASCII)
PRUEF = re.compile(r'[0-9a-f]{64}')


class Nein(Exception):
    """Warum es nicht ging; die Wörter dazu stehen in core/php/T2medZuordnung.php.
    lizenz | server-alt | keine | aelter | netz | zuviele | unterschrift | antwort"""


def paket_datei():
    return lizenz.STATE / 'zuordnung.json'


def lesen() -> dict:
    try:
        s = json.loads((lizenz.STATE / 'zuordnung-stand.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        s = {}
    return s if isinstance(s, dict) else {}


def _merken(alt: dict, neu: dict) -> None:
    if neu != alt:
        lizenz._schreiben(lizenz.STATE / 'zuordnung-stand.json', json.dumps(neu, ensure_ascii=False), 0o644)


@contextlib.contextmanager
def _sperre():
    lizenz.STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    with open(lizenz.STATE / '.zuordnung-sperre', 'w') as f:
        fcntl.flock(f, fcntl.LOCK_EX)
        yield


def unterschrieben(roh: bytes, fmt: str, zweck: str) -> dict:
    """Unterschrift prüfen, dann erst lesen. Nur dieses Format und dieser Zweck: Andere Antworten des Lizenzservers tragen denselben Schlüssel."""
    try:
        a = json.loads(roh)
        daten = base64.b64decode(a['daten'], validate=True)
        signatur = base64.b64decode(a['signatur'], validate=True)
    except (ValueError, KeyError, TypeError, RecursionError):
        raise Nein('antwort') from None
    try:
        release.verify_signature(daten, signatur, lizenz.schluessel_dateien())
    except release.Fehler:
        raise Nein('unterschrift') from None
    try:
        d = json.loads(daten)
    except (ValueError, RecursionError):
        raise Nein('antwort') from None
    if not isinstance(d, dict) or d.get('format') != fmt or d.get('zweck') != zweck:
        raise Nein('unterschrift')
    return d


def oeffnen(roh: bytes, fmt: str) -> dict:
    d = unterschrieben(roh, fmt, ZWECK)
    nr = d.get('nummer')
    if type(nr) is not int or not 0 <= nr < 2 ** 31:
        raise Nein('antwort')
    if nr > 0 and not (isinstance(d.get('fassung'), str) and FASSUNG.fullmatch(d['fassung']) and isinstance(d.get('pruef'), str) and PRUEF.fullmatch(d['pruef'])):
        raise Nein('antwort')
    return d


def _fragen(pfad: str, limit: int) -> bytes:
    try:
        return lizenz._anfrage(pfad, None, limit)
    except lizenz.Fehler as e:
        raise Nein({403: 'lizenz', 400: 'lizenz', 404: 'server-alt', 410: 'keine', 429: 'zuviele', 413: 'antwort'}.get(e.code, 'netz')) from None


def _stand() -> dict:
    """Welche Datei gilt beim Lizenzserver? Nur eine frische Antwort für genau diesen Server zählt."""
    d = oeffnen(_fragen('/v1/zuordnung/stand', 16384), FORMAT_STAND)
    if d.get('server') != lizenz.server_id() or type(d.get('zeit')) is not int or abs(d['zeit'] - time.time()) > 2 * lizenz.TAG:
        raise Nein('antwort')
    return {'nummer': d['nummer'], 'fassung': d.get('fassung', ''), 'pruef': d.get('pruef', ''), 'notiz': str(d.get('notiz', ''))[:120]}


def _paket() -> tuple[dict, bytes]:
    roh = _fragen('/v1/zuordnung', PAKET_MAX)
    d = oeffnen(roh, FORMAT)
    try:
        inhalt = base64.b64decode(d['inhalt'], validate=True)
    except (ValueError, KeyError, TypeError):
        raise Nein('antwort') from None
    if d['nummer'] < 1 or not 0 < len(inhalt) <= MAX or hashlib.sha256(inhalt).hexdigest() != d['pruef']:
        raise Nein('antwort')
    return d, roh


def _bereit() -> None:
    """Gibt es etwas vorzuzeigen? Ob es reicht (gültige Lizenz oder aktive Freischaltung), entscheidet nur der Lizenzserver."""
    if not lizenz.eingerichtet() or not (lizenz.schluessel() or lizenz.zugang()):
        raise Nein('lizenz')


def _gilt(neu: dict, da: dict) -> None:
    """Antwort des Lizenzservers übernehmen. Zurückgezogen (Nummer 0): Das Paket geht nicht mehr an den Agent; Eingespieltes bleibt dort."""
    neu['da'] = da if da['nummer'] else None
    if not da['nummer'] and neu.get('geladen'):
        neu.setdefault('zuletzt', neu['geladen'].get('zeit', 0))
        neu['geladen'] = None
        neu['zurueckgezogen'] = True
        with contextlib.suppress(OSError):
            paket_datei().unlink()


def abgleichen(immer: bool = False) -> dict:
    """Gibt es eine neue Fassung? Lädt nichts."""
    with _sperre():
        alt = lesen()
        if not immer and not alt.get('hoechste'):
            return alt
        neu = {**alt, 'fehler': ''}
        try:
            _bereit()
            _gilt(neu, _stand())
            neu['geprueft'] = int(time.time())
            if not neu['da']:
                neu['fehler'] = 'keine'
        except Nein as e:
            neu['fehler'] = str(e)
        _merken(alt, neu)
        return neu


def nachladen() -> dict:
    """Ohne Klick: nur, wenn schon einmal geladen wurde und die letzte Nachfrage eine höhere Nummer genannt hat."""
    alt = lesen()
    da = alt.get('da')
    if not alt.get('hoechste') or not isinstance(da, dict) or da.get('nummer', 0) <= alt['hoechste']:
        return alt
    return laden(selbst=True)


def laden(aelter: bool = False, selbst: bool = False) -> dict:
    """Die geltende Datei holen und ablegen. Eine ältere als die zuletzt geladene nur mit $aelter (eigener, bestätigter Knopf). $selbst = ohne Klick, nur für die Anzeige."""
    with _sperre():
        alt = lesen()
        neu = {**alt, 'fehler': ''}
        try:
            _bereit()
            da = _stand()
            _gilt(neu, da)
            neu['geprueft'] = int(time.time())
            if not da['nummer']:
                raise Nein('keine')
            if da['nummer'] < alt.get('hoechste', 0) and not aelter:
                raise Nein('aelter')
            d, roh = _paket()
            if (d['nummer'], d['pruef'], d['fassung']) != (da['nummer'], da['pruef'], da['fassung']):      # gerade umgestellt: noch einmal klicken
                raise Nein('antwort')
            _ablegen(roh)
            jetzt = int(time.time())
            # „zuletzt“ bleibt auch nach dem Zurückziehen: Daran sieht das Webinterface, ob eine selbst hochgeladene Datei noch gilt (T2medZuordnung::hochgeladen)
            neu.update(geladen={'nummer': d['nummer'], 'fassung': d['fassung'], 'pruef': d['pruef'], 'zeit': jetzt}, hoechste=d['nummer'], zuletzt=jetzt)
            if selbst:
                neu['geladen']['selbst'] = True
            neu.pop('zurueckgezogen', None)
        except Nein as e:
            neu['fehler'] = str(e)
        _merken(alt, neu)
        return neu


def _ablegen(roh: bytes) -> None:
    """Lesbar für root und das Webinterface (es gibt das Paket an den Agent weiter), sonst für niemanden."""
    ziel = paket_datei()
    tmp = ziel.with_name('.zuordnung.neu')
    with open(os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, 0o600), 'wb') as f:
        f.write(roh)
    if not os.environ.get('PRAXISHERZ_LIZENZ_UID'):      # Tests ohne Benutzer ph-core
        shutil.chown(tmp, 'root', 'ph-core')
    os.chmod(tmp, 0o640)
    os.replace(tmp, ziel)
