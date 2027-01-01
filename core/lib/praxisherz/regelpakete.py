"""Zusatzinhalte vom Lizenzserver holen (root-Dienst praxisherz-lizenz): Regelpakete für die Auswertung, Scores und Bögen für den Fragebogen.
Beschreibung: docs/LIZENZ.md, docs/REGELPAKETE.md.

Geholt wird auf Klick eines Admins und einmal nach dem Code der Freischaltung; der tägliche Lauf sieht nur nach. Abgelegt werden nur Daten: je Paket die Datei, wie der Lizenzserver
sie unterschrieben hat, und ihre Unterschrift, unter /var/lib/praxisherz/lizenz/regelpakete/<pfad>.json und .json.sig. Nichts davon wird je ausgeführt.

Hier wird geprüft, was ein Paket überhaupt ist (Unterschrift, Größe, Kopf, Ort, nur Texte und Zahlen). Die ganze Prüfung gegen das Schema macht das Modul
(Pakete::lesen); besteht ein Paket sie nicht, gilt dort die neueste frühere Fassung, die sie besteht (<pfad>.<fassung>.vorher), oder das mitgelieferte.
Gelöscht werden hier nur Reserven, die älter sind als die letzten fünf.

Die Dateien für den Fragebogen und für die Hausbesuche der Basis (Feld „zusatz“) liegen genauso unter
/var/lib/praxisherz/lizenz/zusatz/fragebogen/scores|muster/<name>.json und …/zusatz/basis/ziffern/<gültig ab>.json mit .json.sig, immer nur die zuletzt geladene."""
import base64
import contextlib
import fcntl
import hashlib
import json
import os
import re
import time
from pathlib import Path

from . import lizenz, release, zuordnung
from .zuordnung import Nein

FORMAT = 'praxisherz-regelpakete-1'
FORMAT_STAND = 'praxisherz-regelpakete-stand-1'
ZWECK = 'regelpakete'
MODUL = Path(os.environ.get('PRAXISHERZ_LIZENZ_AUSWERTUNG', '/opt/praxisherz/auswertung/current/VERSION'))
MAX = 512 * 1024
MAX_ANZAHL = 200
MAX_ALLE = 8 * 1024 * 1024
BUENDEL_MAX = 16 * 1024 * 1024
TIEFE = 32
RESERVEN = 5
KEIN_CODE = re.compile(r'<\?|</?script|[\x00-\x08\x0b\x0c\x0e-\x1f]', re.IGNORECASE)
LAND = re.compile(r'[A-Z]{2}(-[A-Z]{2})?')
VERTRAG = re.compile(r'[A-Z0-9][A-Z0-9_]{2,40}')
FACH = re.compile(r'[a-z]{3,30}')
QUARTAL = re.compile(r'20\d\d-[1-4]', re.ASCII)
ZUSATZ = re.compile(r'(fragebogen/(?:scores|muster)|basis/ziffern)/[a-z0-9-]{1,60}')
# Je Ort: Format und alle erlaubten Namen auf oberster Ebene (gleich mit Regelpakete::ZUSATZ im Lizenzserver, Test)
ZUSATZ_FORM = {'fragebogen/scores': ('praxisherz-score', ('format', 'version', 'hinweis', 'scores')),
               'fragebogen/muster': ('praxisherz-fragebogen', ('format', 'version', 'titel', 'kurz', 'daten')),
               'basis/ziffern': ('praxisherz-ziffern', ('format', 'version', 'gueltig_ab', 'geprueft', 'stand', 'quellen', 'nie', 'zonen', 'regeln'))}


def ordner() -> Path:
    return lizenz.STATE / 'regelpakete'


def zusatz_ordner() -> Path:
    return lizenz.STATE / 'zusatz'


def lesen() -> dict:
    try:
        s = json.loads((lizenz.STATE / 'regelpakete-stand.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        s = {}
    return s if isinstance(s, dict) else {}


def _merken(alt: dict, neu: dict) -> None:
    if neu != alt:
        lizenz._schreiben(lizenz.STATE / 'regelpakete-stand.json', json.dumps(neu, ensure_ascii=False), 0o644)


@contextlib.contextmanager
def _sperre():
    lizenz.STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    with open(lizenz.STATE / '.regelpakete-sperre', 'w') as f:
        fcntl.flock(f, fcntl.LOCK_EX)
        yield


def modul(datei: Path | None = None) -> str:
    """Version des Moduls Auswertung (oder des Moduls mit dieser Datei VERSION), leer = nicht installiert."""
    try:
        v = (datei or MODUL).read_text(encoding='utf-8').strip()
        release.parse_version(v)
    except (OSError, ValueError, release.Fehler):
        return ''
    return v


def _nummer(d: dict) -> int:
    if type(d.get('nummer')) is not int or not 0 <= d['nummer'] < 2 ** 31:
        raise Nein('antwort')
    return d['nummer']


def _nachsehen(neu: dict, land: str) -> int:
    """Was verteilt der Lizenzserver? Nur eine frische Antwort für genau diesen Server zählt. Nach einem anderen Bundesland lohnt das Laden auch."""
    d = zuordnung.unterschrieben(zuordnung._fragen('/v1/regelpakete/stand', 16384), FORMAT_STAND, ZWECK)
    nr = _nummer(d)
    if d.get('server') != lizenz.server_id() or type(d.get('zeit')) is not int or abs(d['zeit'] - time.time()) > 2 * lizenz.TAG or type(d.get('anzahl')) is not int:
        raise Nein('antwort')
    g = neu.get('geladen') or {}
    # Noch einmal laden lohnt auch: ältere Basis hat die Zusatzinhalte liegen lassen; Auswertung seitdem installiert, oder aktualisiert und Dateien warten darauf
    v = modul()
    nochmal = 'zusatz' not in g or (v != '' and g.get('modul') != v and (g.get('wartet', 0) > 0 or not g.get('modul')))
    neu.update(nummer=nr, anzahl=max(0, d['anzahl']), geprueft=int(time.time()), neu=nr > 0 and (nr != g.get('nummer') or nochmal or land not in ('', g.get('land', ''))))
    return nr


def _land(land) -> str:
    """Bundesland der Praxis aus dem Auftrag der Seite, leer = keins eingetragen. Nur damit wählt der Lizenzserver aus, was er schickt."""
    return land if isinstance(land, str) and re.fullmatch('[A-Z]{2}', land) else ''


def abgleichen(immer: bool = False, land='') -> dict:
    """Gibt es neue Fassungen? Lädt nichts. Fragt nur, wenn schon einmal geladen wurde oder die Praxis freigeschaltet ist."""
    with _sperre():
        alt = lesen()
        if not (immer or alt.get('geladen')):
            return alt
        neu = {**alt, 'fehler': ''}
        try:
            zuordnung._bereit()
            _nachsehen(neu, _land(land))
        except Nein as e:
            neu['fehler'] = str(e)
        _merken(alt, neu)
        return neu


def laden(land='') -> dict:
    """Die gemeinsamen Dateien und die für dieses Bundesland; ohne Bundesland, was der Lizenzserver für alle hat. Was von einem anderen Land schon da ist, bleibt."""
    land = _land(land)
    with _sperre():
        alt = lesen()
        neu = {**alt, 'fehler': ''}
        try:
            zuordnung._bereit()
            v = modul()
            nr = _nachsehen(neu, land)
            if nr == 0:
                raise Nein('keine')
            d = zuordnung.unterschrieben(zuordnung._fragen('/v1/regelpakete' + (f'?land={land}' if land else ''), BUENDEL_MAX), FORMAT, ZWECK)
            if _nummer(d) != nr:      # gerade geändert: noch einmal klicken
                raise Nein('antwort')
            neu['geladen'] = {'nummer': nr, 'zeit': int(time.time()), 'modul': v, 'land': land, **_uebernehmen(d.get('pakete'), d.get('zusatz', []), v)}
            neu['neu'] = False
        except Nein as e:
            neu['fehler'] = str(e)
        _merken(alt, neu)
        return neu


def auftrag(req: dict) -> dict:
    """Auftrag der Seite: {"art": "laden" | "stand", "id": 16 Hex, "land": "HE"}."""
    kennung = req.get('id')
    if req.get('art') not in ('laden', 'stand') or not isinstance(kennung, str) or not re.fullmatch(r'[0-9a-f]{16}', kennung):
        return {}
    try:
        laden(req.get('land')) if req['art'] == 'laden' else abgleichen(immer=True, land=req.get('land'))
    finally:
        with _sperre():
            alt = lesen()
            neu = {**alt, 'auftrag': {'id': kennung, 'art': 'regelpakete'}}
            _merken(alt, neu)
    return neu


# ---- Prüfen
def _nur_daten(x, tiefe: int = 0) -> bool:
    if tiefe > TIEFE:
        return False
    if isinstance(x, dict):
        return all(_nur_daten(k, tiefe) and _nur_daten(v, tiefe + 1) for k, v in x.items())
    if isinstance(x, list):
        return all(_nur_daten(v, tiefe + 1) for v in x)
    return not isinstance(x, str) or not KEIN_CODE.search(x)


def _ort(d: dict) -> str:
    """Ort der Datei aus ihrem Kopf, wie Pakete::kopf im Modul und Regelpakete::pruefen im Lizenzserver. Leer = kein Regelpaket."""
    def text(k, muster):
        return isinstance(d.get(k), str) and muster.fullmatch(d[k]) is not None
    art, vertrag, kranz = d.get('art'), d.get('art') in ('hzv', 'kranz'), d.get('art') == 'kranz'
    if type(d.get('format')) is not int or d['format'] != 2 or art not in ('bund', 'kv', 'hzv', 'kranz') or not text('von', QUARTAL):
        return ''
    if (d.get('land') is not None if art == 'bund' else not text('land', LAND)) or (not text('vertrag', VERTRAG) if vertrag else d.get('vertrag') is not None):
        return ''
    fach = d.get('fach')
    if fach is not None if kranz else not (isinstance(fach, list) and fach and all(isinstance(f, str) and FACH.fullmatch(f) for f in fach)):
        return ''
    return '/'.join([art, *([d['land']] if art != 'bund' else []), *([d['vertrag']] if vertrag else []), *([] if kranz else [fach[0]]), d['von']])


def _lesen(inhalt: bytes, sig: str) -> dict | None:
    """Unterschriebene Datei, nur Daten; None = passt nicht."""
    try:
        if not 0 < len(inhalt) <= MAX:
            return None
        release.verify_signature(inhalt, base64.b64decode(sig, validate=True), lizenz.schluessel_dateien())
        d = json.loads(inhalt)
    except (ValueError, TypeError, RecursionError, release.Fehler):
        return None
    return d if isinstance(d, dict) and _nur_daten(d) else None


def _gueltig(inhalt: bytes, sig: str) -> dict | None:
    """Ein unterschriebenes Regelpaket lesen; None = keines."""
    d = _lesen(inhalt, sig)
    ok = d is not None and type(d.get('fassung')) is int and d['fassung'] > 0 and isinstance(d.get('modul_ab'), str) and _ort(d) != ''
    return d if ok else None


def zusatz_passt(ort, d) -> bool:
    """Ist das ein Zusatzinhalt, wie er an diesen Ort gehört? Den Inhalt prüft, wer ihn liest, noch einmal."""
    m = ZUSATZ.fullmatch(ort) if isinstance(ort, str) else None
    if m is None or not isinstance(d, dict) or type(d.get('version')) is not int:
        return False
    form, namen = ZUSATZ_FORM[m[1]]
    if d.get('format') != form or not set(d) <= set(namen):
        return False
    if m[1] == 'fragebogen/muster':
        return isinstance(d.get('titel'), str) and isinstance(d.get('daten'), dict)
    if m[1] == 'basis/ziffern':
        return (d.get('gueltig_ab') == ort.rsplit('/', 1)[1] and isinstance(d.get('quellen'), dict) and isinstance(d.get('regeln'), list) and d['regeln'] != []
                and all(isinstance(d.get(k, {}), dict) for k in ('nie', 'zonen')))
    s = d.get('scores')
    return isinstance(s, list) and s != [] and all(isinstance(x, dict) and isinstance(x.get('titel'), str) for x in s)


def _uebernehmen(pakete, zusatz, version: str) -> dict:
    """Jede Datei für sich: Was nicht passt, bleibt draußen und ändert nichts. Eine ältere Fassung ersetzt nie eine neuere.
    Ohne Auswertung (version leer) bleiben die Regelpakete liegen."""
    if not isinstance(pakete, list) or not isinstance(zusatz, list) or not 0 < len(pakete) + len(zusatz) <= MAX_ANZAHL:
        raise Nein('antwort')
    zahl = {'anzahl': 0, 'zusatz': 0, 'wartet': 0, 'abgelehnt': 0}
    summe = 0
    for p in zusatz:
        try:
            inhalt, sig = base64.b64decode(p['inhalt'], validate=True), p['signatur']
            summe += len(inhalt)
            if summe > MAX_ALLE or hashlib.sha256(inhalt).hexdigest() != p['pruef'] or not zusatz_passt(p['pfad'], _lesen(inhalt, sig)):
                raise ValueError
        except (ValueError, KeyError, TypeError):
            zahl['abgelehnt'] += 1
            continue
        ziel = zusatz_ordner() / f'{p["pfad"]}.json'
        _ordner(ziel, p['pfad'])
        _paar(ziel, inhalt, sig)
        zahl['zusatz'] += 1
    for p in pakete if version else []:
        try:
            inhalt, sig = base64.b64decode(p['inhalt'], validate=True), p['signatur']
            summe += len(inhalt)
            d = _gueltig(inhalt, sig) if summe <= MAX_ALLE and hashlib.sha256(inhalt).hexdigest() == p['pruef'] else None
            if d is None or (_ort(d), d['fassung'], d['modul_ab']) != (p['pfad'], p['fassung'], p['modul_ab']):
                raise ValueError
            if release.newer(d['modul_ab'], version):      # sonst verdrängte eine Datei, die das Modul noch nicht lesen kann, eine brauchbare
                zahl['wartet'] += 1
                continue
        except (ValueError, KeyError, TypeError, release.Fehler):
            zahl['abgelehnt'] += 1
            continue
        _ablegen(_ort(d), inhalt, sig, d['fassung'])
        zahl['anzahl'] += 1
    return zahl


def reserven(ziel: Path) -> list[Path]:
    """Frühere Fassungen dieser Datei, die neueste zuerst"""
    da = [(int(m[1]), p) for p in ziel.parent.glob(ziel.stem + '.*.vorher') if (m := re.fullmatch(re.escape(ziel.stem) + r'\.([0-9]{1,10})\.vorher', p.name))]
    return [p for _, p in sorted(da, reverse=True)]


def _ablegen(ort: str, inhalt: bytes, sig: str, fassung: int) -> None:
    ziel = ordner() / f'{ort}.json'
    _ordner(ziel, ort)
    da, da_sig = _da(ziel)
    if (da, da_sig) == (inhalt, sig):
        return
    alt = _gueltig(da, da_sig)
    if alt is not None and alt['fassung'] > fassung:
        return
    if alt is not None and alt['fassung'] < fassung:      # Reserve, falls die neue die Prüfung im Modul nicht besteht. Mehrere: Auch die vorige kann schon fehlerhaft gewesen sein
        v = ziel.with_name(f'{ziel.stem}.{alt["fassung"]}.vorher')
        _datei(v.with_name(v.name + '.sig'), da_sig.encode())
        _datei(v, da)
        for x in reserven(ziel)[RESERVEN:]:
            x.unlink(missing_ok=True)
            x.with_name(x.name + '.sig').unlink(missing_ok=True)
    _paar(ziel, inhalt, sig)


def _ordner(ziel: Path, ort: str) -> None:
    for o in reversed([ziel.parent, *ziel.parent.parents][:len(ort.split('/'))]):
        o.mkdir(mode=0o755, exist_ok=True)
        o.chmod(0o755)


def _da(ziel: Path) -> tuple[bytes, str]:
    try:
        return ziel.read_bytes(), ziel.with_name(ziel.name + '.sig').read_text(encoding='ascii').strip()
    except (OSError, ValueError):
        return b'', ''


def _paar(ziel: Path, inhalt: bytes, sig: str) -> None:
    """Erst die Unterschrift: Passt beides kurz nicht zusammen, gilt so lange, was das Modul sonst hat (Reserve, mitgeliefert)."""
    if _da(ziel) != (inhalt, sig):
        _datei(ziel.with_name(ziel.name + '.sig'), sig.encode())
        _datei(ziel, inhalt)


def _datei(ziel: Path, inhalt: bytes) -> None:
    tmp = ziel.with_name('.neu')
    with open(os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, 0o644), 'wb') as f:
        f.write(inhalt)
    os.chmod(tmp, 0o644)
    os.replace(tmp, ziel)


# ---- Hausbesuche der Basis
KV_QUELLEN = {'WEGE', 'PSEUDO', 'KVB2012'}      # Quellen der KV-Regeln in den früheren Dateien; dort stand noch kein „land“


def _kv_regel(r: dict) -> dict | None:
    """Regel der KV Bayern aus einer früheren Datei, mit „land“ und dem Rang, der ihre Stelle auf der Karte erhält"""
    if r['system'] != 'ebm' or not KV_QUELLEN & {q.strip().split(' ')[0] for q in r['quelle'].split(';')}:
        return None
    return {**r, 'land': 'BY', 'rang': r.get('rang', 49 if r.get('ziffer') == '99011' else 47)}


def _zonen(php: Path) -> dict:
    """Kilometergrenzen standen bis Basis 0.22.0-beta.516 als Konstanten in Entfernung.php"""
    try:
        text = php.read_text(encoding='utf-8')
        je = {k: json.loads(re.search(rf"const {k.upper()} = (\[\[.*\]\]);", text)[1].replace("'", '"')) for k in ('kvb', 'hzv')}
        return {'zonen': {'land': 'BY', 'stand': re.search(r"const STAND = '([0-9.]{10})';", text)[1], 'quelle': 'KV Bayern und Hausarztverträge in Bayern', **je}}
    except (OSError, ValueError, TypeError):
        return {}


def _bestand_teile(q: Path, d: dict) -> dict[str, dict]:
    """Je Ordner im Bestand, was aus dieser früheren Datei dorthin gehört"""
    kopf = {'format': 'praxisherz-ziffern', 'version': 1, **{k: d[k] for k in ('gueltig_ab', 'geprueft', 'stand', 'quellen')}}
    hzv = [r for r in d['regeln'] if all(s.startswith('hzv-') for s in (r['system'] if isinstance(r['system'], list) else [r['system']]))]
    kv = [x for r in d['regeln'] if (x := _kv_regel({'quelle': '', **r}))]
    nie = {z: g for z, g in d.get('nie', {}).items() if 'KVB' in g}
    return {'ziffern': {**kopf, 'regeln': hzv}, 'ziffern-kv': {**kopf, **({'nie': nie} if nie else {}), **_zonen(q.parent.parent / 'php' / 'Entfernung.php'), 'regeln': kv}}


def bestand_basis(programme: Path = Path('/opt/praxisherz/core/releases')) -> int:
    """Bis Basis 0.22.0-beta.515 standen die Regeln der Hausarztverträge mit in core/ziffern, bis 516 die der KV Bayern. install.sh hebt sie aus den noch vorhandenen
    Versionsordnern auf, den neuesten zuerst; Ziffern.php liest sie weiter, bis Zusatzinhalte geladen sind. Vorhandenes bleibt, wie es ist, und die KV hat ihren eigenen
    Ordner: Springt das Update auf 516 zurück, liest jene Basis zusatz-bestand/basis/ziffern weiter und lehnte eine Datei mit „land“ oder „zonen“ ganz ab."""
    n = 0
    for q in sorted(programme.glob('*/ziffern/20*.json'), key=lambda p: [int(x) for x in re.findall(r'[0-9]+', p.parts[-3])], reverse=True):
        if q.is_symlink():
            continue
        try:
            teile = _bestand_teile(q, json.loads(q.read_bytes()))
        except (OSError, ValueError, KeyError, TypeError, AttributeError, RecursionError):
            continue
        for name, d in teile.items():
            ziel = lizenz.STATE / 'zusatz-bestand' / 'basis' / name / q.name
            if ziel.exists() or not zusatz_passt(f'basis/ziffern/{q.stem}', d):
                continue
            lizenz.STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
            _ordner(ziel, f'basis/{name}/{q.stem}')
            lizenz._schreiben(ziel, json.dumps(d, ensure_ascii=False), 0o644)
            n += 1
    return n
