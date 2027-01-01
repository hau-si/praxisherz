"""Freischaltung beim Herausgeber (root-Dienst praxisherz-lizenz): anfragen, Code einlösen, von Zeit zu Zeit bestätigen, löschen. Beschreibung: docs/LIZENZ.md.

Die Freischaltung gilt nur für die Zuordnungsdatei und die Zusatzinhalte (Regelpakete, Scores, Musterbögen), nie für Module oder Updates.
Wer was bekommt, entscheidet der Lizenzserver; hier liegt nur der
Zugangswert (lizenz.zugang, root, 0600), mit dem sich dieser Server ausweist. Er entsteht bei der ersten Anfrage und verschwindet mit „löschen“.

/var/lib/praxisherz/lizenz/freischaltung-stand.json ist für die Seite (core/php/Freischaltung.php): nur der Stand, nie Angaben der Praxis und nie der Code."""
import contextlib
import fcntl
import json
import re
import secrets
import time

from . import lizenz, regelpakete, zuordnung
from .zuordnung import Nein

FORMAT = 'praxisherz-freischaltung-1'
ZWECK = 'freischaltung'
STAENDE = ('keine', 'offen', 'code', 'aktiv', 'abgelehnt', 'beendet')
NEU = ('', 'offen', 'code', 'abgelehnt')
ARTEN = ('anfrage', 'code', 'stand', 'bestaetigen', 'loeschen')
FELDER = ('praxis', 'anschrift', 'name', 'aufgabe', 'email', 'internet')
MAX = 8192


class Meldung(Exception):
    """Text des Lizenzservers, der so auf der Seite steht (Angaben, Code, Bremse)."""


def lesen() -> dict:
    try:
        s = json.loads((lizenz.STATE / 'freischaltung-stand.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        s = {}
    return s if isinstance(s, dict) else {}


def _merken(alt: dict, neu: dict) -> None:
    if neu != alt:
        lizenz._schreiben(lizenz.STATE / 'freischaltung-stand.json', json.dumps(neu, ensure_ascii=False), 0o644)


@contextlib.contextmanager
def _sperre():
    lizenz.STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    with open(lizenz.STATE / '.freischaltung-sperre', 'w') as f:
        fcntl.flock(f, fcntl.LOCK_EX)
        yield


def _senden(art: str, **dazu) -> dict:
    """Eine Anfrage an den Lizenzserver. Nur eine frische, unterschriebene Antwort auf genau diese Anfrage zählt."""
    if not lizenz.eingerichtet():
        raise Nein('netz')
    if not lizenz.zugang():
        if art != 'anfrage':
            raise Nein('keine')
        lizenz._schreiben(lizenz.ETC / 'freischaltung', secrets.token_hex(32) + '\n', 0o600)
    nonce = secrets.token_hex(16)
    body = json.dumps({'art': art, 'nonce': nonce, **dazu}, ensure_ascii=False).encode()
    if len(body) > MAX:
        raise Meldung('Die Angaben sind zu lang.')
    try:
        roh = lizenz._anfrage('/v1/freischaltung', body, 16384)
    except lizenz.Fehler as e:
        if e.code in (409, 422, 429) and e.meldung:
            raise Meldung(e.meldung) from None
        # Ein älterer Lizenzserver kennt die Adresse nicht: Er fragt nach dem Lizenzschlüssel (400, 403) oder findet nichts (404). „forum“ kennt er erst ab 0.1.2
        if e.code in (403, 404) or (e.code == 400 and (art == 'forum' or e.meldung != 'Anfrage ungültig.')):
            raise Nein('server-alt') from None
        raise Nein({400: 'antwort', 413: 'antwort', 429: 'zuviele'}.get(e.code, 'netz')) from None
    d = zuordnung.unterschrieben(roh, FORMAT, ZWECK)

    def zeit(k):
        return type(d.get(k)) is int and 0 <= d[k] < 2 ** 40
    if d.get('nonce') != nonce or d.get('server') != lizenz.server_id() or d.get('stand') not in STAENDE or d.get('neu') not in NEU or type(d.get('darf')) is not bool \
            or not all(isinstance(d.get(k), str) and re.fullmatch(r'([0-9a-f]{16})?', d[k]) for k in ('angaben', 'neu_angaben')) \
            or not all(zeit(k) for k in ('zeit', 'code_bis', 'faellig', 'frist_bis')) or abs(d['zeit'] - time.time()) > 2 * lizenz.TAG:
        raise Nein('antwort')
    return {k: d[k] for k in ('stand', 'neu', 'angaben', 'neu_angaben', 'code_bis', 'faellig', 'frist_bis', 'darf')} | {'geprueft': int(time.time())}


def abgleichen() -> dict:
    """Täglicher Lauf: Stand nachsehen, wenn schon einmal angefragt wurde. Der Lizenzserver erinnert dabei an die Bestätigung. Ein Fehler ändert nichts."""
    if not lizenz.eingerichtet() or not lizenz.zugang():
        return {}
    with _sperre():
        alt = lesen()
        try:
            neu = {**alt, 'fehler': '', 'text': '', **_senden('stand')}      # die Meldung zum letzten Klick ist damit überholt
        except (Nein, Meldung):
            return alt
        _merken(alt, neu)
        return neu


def _sicher(alt: dict, art: str, kennung: str, dazu: dict, neu: dict) -> dict:
    """Anfrage oder Code schicken. Geht das schief, einmal den Stand holen: Vielleicht kam nur die Antwort nicht an, und sonst sieht die Praxis wenigstens, woran sie ist."""
    try:
        return _senden(art, **dazu)
    except (Nein, Meldung) as e:
        try:
            if isinstance(e, Nein) and str(e) not in ('netz', 'antwort'):
                raise
            s = _senden('stand')
        except (Nein, Meldung):
            raise e from None
        if art == 'anfrage':
            geklappt = kennung in (s['angaben'], s['neu_angaben'])
        else:      # freigeschaltet und vorher nicht, oder es gelten jetzt andere Angaben
            geklappt = s['stand'] == 'aktiv' and (alt.get('stand') != 'aktiv' or s['angaben'] != alt.get('angaben'))
        if not geklappt:
            neu.update(fehler='text', text=str(e)[:200]) if isinstance(e, Meldung) else neu.update(fehler=str(e))
        return s


def auftrag(req: dict) -> dict:
    """Auftrag der Seite: {"art": …, "id": 16 Hex, "angaben": {…}, "code": "…"}. Die Kennung steht erst am Ende im Stand, daran sieht die Seite, dass alles erledigt ist."""
    art, kennung = req.get('art'), req.get('id')
    if art not in ARTEN or not isinstance(kennung, str) or not re.fullmatch(r'[0-9a-f]{16}', kennung):
        return {}
    dazu = {}
    if art == 'anfrage':
        a = req.get('angaben') if isinstance(req.get('angaben'), dict) else {}
        dazu['kennung'] = kennung      # daran erkennt die Seite später, welche ihrer Angaben gelten
        dazu['angaben'] = {**{k: a[k] if isinstance(a.get(k), str) else '' for k in FELDER}, **{k: a.get(k) is True for k in ('gehoert', 'melden')}}
    elif art == 'code':
        dazu['code'] = str(req.get('code', ''))[:40]
    with _sperre():
        alt = lesen()
        neu = {**alt, 'fehler': '', 'text': ''}
        try:
            neu.update(_senden(art, **dazu) if art in ('stand', 'bestaetigen', 'loeschen') else _sicher(alt, art, kennung, dazu, neu))
            if art == 'loeschen':      # der nächste Anlauf beginnt mit einem neuen Zugangswert
                (lizenz.ETC / 'freischaltung').unlink(missing_ok=True)
            _merken(alt, neu)
            # Nach dem Code gleich beide Dateien holen. Scheitert das, bleibt die Freischaltung, und die Seite bietet das Laden noch einmal an.
            if art == 'code' and neu['darf'] and not neu['fehler']:
                if alt.get('darf') is True:      # nur neue Angaben: nichts ungefragt laden
                    zuordnung.abgleichen(immer=True)
                    regelpakete.abgleichen(immer=True, land=req.get('land'))
                else:
                    zuordnung.laden()
                    regelpakete.laden(req.get('land'))
        except Nein as e:
            neu['fehler'] = str(e)
        except Meldung as e:
            neu.update(fehler='text', text=str(e)[:200])
        finally:
            neu['auftrag'] = {'id': kennung, 'art': art}
            _merken({}, neu)
        return neu


def forum(req: dict) -> dict:
    """Einsprung ins Forum (core/php/Freischaltung.php, „Forum öffnen“): {"id": 16 Hex, "marke": SHA-256 der Marke, "nutzer": 64 Hex}.
    Die Marke selbst bleibt bei der Seite; der Lizenzserver legt mit ihrem Prüfwert einen Einsprung an, der 60 Sekunden gilt.
    forum-stand.json sagt der Seite nur, ob es geklappt hat, mit der Kennung des Auftrags."""
    kennung = req.get('id')
    if not isinstance(kennung, str) or not re.fullmatch(r'[0-9a-f]{16}', kennung):
        return {}
    aus = {'id': kennung, 'ok': False, 'fehler': '', 'text': ''}
    if not all(isinstance(req.get(k), str) and re.fullmatch(r'[0-9a-f]{64}', req[k]) for k in ('marke', 'nutzer')):
        aus['fehler'] = 'antwort'
    else:
        with _sperre():
            try:
                aus['ok'] = _senden('forum', marke=req['marke'], nutzer=req['nutzer'])['stand'] == 'aktiv'
            except Nein as e:
                aus['fehler'] = str(e)
            except Meldung as e:
                aus.update(fehler='text', text=str(e)[:200])
    lizenz._schreiben(lizenz.STATE / 'forum-stand.json', json.dumps(aus, ensure_ascii=False), 0o644)
    return aus
