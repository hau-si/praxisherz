"""Beiträge im Google-Unternehmensprofil (root, gestartet jede Minute von praxisherz-google-beitraege.timer, alle 30 Minuten zum Auffrischen).

Module mit der Verbindung „google_beitraege“ (z. B. Homepage) legen in /var/spool/praxisherz/google/<id>/auftrag.json die Beiträge ab,
die gerade im Profil stehen sollen (vollständige Liste, nur Text und Link). Dieser Lauf übernimmt den Auftrag, legt fehlende Beiträge
an, ändert geänderte, löscht nicht mehr gewünschte und liest den Zustand bei Google (sichtbar, in Prüfung, abgelehnt).
Zugang und Standort kommen aus Einrichtung → Verbindungen → Google-Unternehmensprofil; das Modul sieht nie ein Token.

- Merkliste (welcher Beitrag bei Google zu welchem Schlüssel gehört) root-eigen in /var/lib/praxisherz/verbindungen/google-beitraege/<id>.json.
- Stand für das Modul (ohne Inhalte) in /etc/praxisherz/verbindungen/google/<id>.json (root:ph-<id>, 0640).
"""
from __future__ import annotations

import hashlib
import json
import os
import pwd
import re
import stat
import time
import urllib.parse

from . import verbindungen as v

GBP_V4 = 'https://mybusiness.googleapis.com/v4/'
MAX_BEITRAEGE = 20
MAX_TEXT = 1500                 # Google: summary höchstens 1500 Zeichen
MAX_DATEI = 200_000
SCHLUESSEL = re.compile(r'^[a-z0-9_-]{1,40}$')
POST_NAME = re.compile(r'^accounts/[0-9]{1,30}/locations/[0-9]{1,30}/localPosts/[A-Za-z0-9_-]{1,100}$')
ZUSTAND = {'LIVE': 'sichtbar', 'PROCESSING': 'pruefung', 'REJECTED': 'abgelehnt'}


def _merkliste_pfad(mid: str):
    return v.STATE / 'google-beitraege' / f'{mid}.json'


def _json_lesen(pfad) -> dict:
    try:
        d = json.loads(pfad.read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return {}
    return d if isinstance(d, dict) else {}


def auftrag_lesen(pfad, uid: int) -> bytes | None:
    """Auftrag des Moduls lesen (nur gewöhnliche Datei des Modul-Benutzers, ohne Verweis) und danach entfernen."""
    raw = None
    try:
        fd = os.open(pfad, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    except OSError:
        return None
    try:
        info = os.fstat(fd)
        if stat.S_ISREG(info.st_mode) and info.st_size <= MAX_DATEI and (uid < 0 or info.st_uid == uid):
            raw = os.read(fd, MAX_DATEI + 1)
    finally:
        os.close(fd)
    try:
        os.unlink(pfad)
    except OSError:
        pass
    return raw


def pruefen(raw: bytes | None) -> list[dict]:
    """Auftrag prüfen: {"format": 1, "beitraege": [{"schluessel", "text", "url"}]}; alles andere wird abgelehnt."""
    try:
        d = json.loads(raw or b'')
    except ValueError:
        raise v.Fehler('Auftrag des Moduls unlesbar.') from None
    if not isinstance(d, dict) or d.get('format') != 1 or not isinstance(d.get('beitraege'), list) or len(d['beitraege']) > MAX_BEITRAEGE:
        raise v.Fehler('Auftrag des Moduls hat einen ungültigen Aufbau.')
    out, gesehen = [], set()
    for b in d['beitraege']:
        if not isinstance(b, dict) or set(b) - {'schluessel', 'text', 'url'}:
            raise v.Fehler('Auftrag des Moduls hat einen ungültigen Aufbau.')
        k, text, url = b.get('schluessel'), b.get('text'), b.get('url', '')
        if not isinstance(k, str) or not SCHLUESSEL.match(k) or k in gesehen:
            raise v.Fehler('Beitrag mit ungültigem Schlüssel.')
        if not isinstance(text, str) or not text.strip() or len(text) > MAX_TEXT or re.search(r'[\x00-\x09\x0b-\x1f\x7f]', text):
            raise v.Fehler('Beitrag ohne Text, mit Steuerzeichen oder länger als 1500 Zeichen.')
        if not isinstance(url, str) or (url and (len(url) > 300 or not v.URL.match(url))):
            raise v.Fehler('Link des Beitrags ungültig (nur https).')
        gesehen.add(k)
        out.append({'schluessel': k, 'text': text, 'url': url})
    return out


def koerper(b: dict) -> dict:
    out = {'languageCode': 'de', 'summary': b['text'], 'topicType': 'STANDARD'}
    if b['url']:
        out['callToAction'] = {'actionType': 'LEARN_MORE', 'url': b['url']}
    return out


def _pruef(b: dict) -> str:
    return hashlib.sha256(json.dumps(koerper(b), sort_keys=True, ensure_ascii=False).encode()).hexdigest()[:32]


def _konto(config: dict) -> str:
    """Konto des gewählten Standorts (ältere Einrichtungen kennen es noch nicht: dann die Standorte neu lesen)."""
    g = config['google']
    if not v.GBP_KONTO.match(str(g.get('konto', ''))):
        v.google_orte(config)
        v.save(config)
    konto = str(g.get('konto', ''))
    if not v.GBP_KONTO.match(konto):
        raise v.Fehler('Der gewählte Standort wurde im Google-Konto nicht gefunden. Bitte den Standort neu wählen (Einrichtung → Verbindungen → Google).')
    return konto


def abgleichen(config: dict, mid: str, wunsch: list[dict] | None) -> dict:
    """Beiträge eines Moduls mit Google abgleichen. wunsch = None: keine neue Liste, nur Zustand auffrischen bzw. Fehlgeschlagenes nachholen.
    Liefert den Stand für das Modul (ohne Inhalte)."""
    merk = _json_lesen(_merkliste_pfad(mid))
    posts = merk.get('posts') if isinstance(merk.get('posts'), dict) else {}
    if wunsch is not None:
        merk['wunsch'] = wunsch
    wunsch = merk.get('wunsch') if isinstance(merk.get('wunsch'), list) else []
    g = config.get('google') or {}
    stand = {'zeit': int(time.time()), 'ok': True, 'meldung': '', 'titel': g.get('titel', ''), 'beitraege': {}}
    try:
        if not g.get('ort'):
            raise v.Fehler('Das Google-Unternehmensprofil ist nicht verbunden (Einrichtung → Verbindungen → Google).')
        token = v._google_access(g)
        basis = _konto(config) + '/' + g['ort']
        # Standort gewechselt: Beiträge am bisherigen Standort entfernen (Fehler dabei nicht weiter beachten).
        if merk.get('ort') and merk['ort'] != basis:
            for p in posts.values():
                if POST_NAME.match(str(p.get('name', ''))):
                    try:
                        v._google_json('DELETE', GBP_V4 + p['name'], token)
                    except v.Fehler:
                        pass
            posts = {}
        merk['ort'] = basis
        bei_google = {}
        if posts:
            for p in v._google_json('GET', GBP_V4 + basis + '/localPosts?' + urllib.parse.urlencode({'pageSize': 100}), token).get('localPosts', [])[:300]:
                if isinstance(p, dict) and POST_NAME.match(str(p.get('name', ''))):
                    bei_google[p['name']] = p
        gewuenscht = {b['schluessel']: b for b in wunsch}
        fehler = []
        for k in list(posts):
            p = posts[k]
            if k not in gewuenscht or p.get('name') not in bei_google:
                if k in gewuenscht:          # bei Google von Hand gelöscht: neu anlegen
                    del posts[k]
                    continue
                try:
                    if POST_NAME.match(str(p.get('name', ''))):
                        v._google_json('DELETE', GBP_V4 + p['name'], token)
                    del posts[k]
                except v.Fehler as e:
                    fehler.append(str(e))
        for k, b in gewuenscht.items():
            pruef = _pruef(b)
            try:
                if k in posts and posts[k].get('pruef') == pruef:
                    continue
                if k in posts:
                    antwort = v._google_json('PATCH', GBP_V4 + posts[k]['name'] + '?' + urllib.parse.urlencode({'updateMask': 'summary,callToAction'}), token, koerper(b))
                else:
                    antwort = v._google_json('POST', GBP_V4 + basis + '/localPosts', token, koerper(b))
                name = str(antwort.get('name', '') or posts.get(k, {}).get('name', ''))
                if not POST_NAME.match(name):
                    raise v.Fehler('Google hat den Beitrag nicht bestätigt.')
                posts[k] = {'name': name, 'pruef': pruef, 'seit': int(time.time())}
                bei_google[name] = antwort
            except v.Fehler as e:
                fehler.append(str(e))
                stand['beitraege'][k] = {'status': 'fehler', 'meldung': str(e)[:200]}
        for k, p in posts.items():
            if k in stand['beitraege']:
                continue
            z = str((bei_google.get(p['name']) or {}).get('state', 'PROCESSING'))
            stand['beitraege'][k] = {'status': ZUSTAND.get(z, 'pruefung'), 'seit': int(p.get('seit', 0))}
        if fehler:
            stand['ok'], stand['meldung'] = False, fehler[0][:300]
    except v.Fehler as e:
        stand['ok'], stand['meldung'] = False, str(e)[:300]
    merk['posts'] = posts
    merk['ok'] = stand['ok']
    v._write(_merkliste_pfad(mid), merk, 0o600)
    v._write(v.GOOGLE_STAND / f'{mid}.json', stand, 0o640, f'ph-{mid}' if v._group_exists(f'ph-{mid}') else None)
    return stand


def module() -> list[str]:
    try:
        return [m['module']['id'] for m in v.registry() if any(c.get('id') == 'google_beitraege' for c in m.get('connections', []))]
    except (v.Fehler, OSError, ValueError):
        return []


def _uid(mid: str) -> int:
    if 'PRAXISHERZ_GOOGLE_UID' in os.environ:
        return int(os.environ['PRAXISHERZ_GOOGLE_UID'])
    try:
        return pwd.getpwnam(f'ph-{mid}').pw_uid
    except KeyError:
        return -2                    # kein Benutzer: keine Datei passt


def _fehler_stand(mid: str, meldung: str) -> None:
    v._write(v.GOOGLE_STAND / f'{mid}.json', {'zeit': int(time.time()), 'ok': False, 'meldung': meldung[:300], 'beitraege': {}}, 0o640,
             f'ph-{mid}' if v._group_exists(f'ph-{mid}') else None)


def lauf(auffrischen: bool = False) -> None:
    """Je Modul: neuen Auftrag übernehmen und abgleichen. Ohne Auftrag nur, wenn auffrischen (Zeitgeber) und es Beiträge gibt oder der
    letzte Abgleich scheiterte – so bleibt der Lauf ohne Google-Beiträge ohne Netzverkehr."""
    mods = module()
    if not auffrischen and not any(os.path.lexists(v.GOOGLE_SPOOL / mid / 'auftrag.json') for mid in mods):
        return                       # minütlicher Lauf ohne Auftrag: nichts sperren, nichts laden
    with v.sperre():
        config = v.load()
        for mid in mods:
            pfad = v.GOOGLE_SPOOL / mid / 'auftrag.json'
            da = os.path.lexists(pfad)
            raw = auftrag_lesen(pfad, _uid(mid))
            wunsch = None
            if da and raw is None:   # Verweis, fremder Besitzer oder zu groß: abgelehnt – das Modul soll nicht endlos warten
                _fehler_stand(mid, 'Der Auftrag des Moduls wurde nicht angenommen (keine gewöhnliche Datei des Moduls).')
                continue
            if raw is not None:
                try:
                    wunsch = pruefen(raw)
                except v.Fehler as e:
                    _fehler_stand(mid, str(e))
                    continue
            elif not auffrischen:
                continue
            else:
                merk = _json_lesen(_merkliste_pfad(mid))
                if not merk.get('posts') and not merk.get('wunsch') and merk.get('ok', True):
                    continue
            if wunsch is not None and not wunsch and not _json_lesen(_merkliste_pfad(mid)).get('posts'):
                # nichts gewünscht und nichts bei Google: ohne Netzverkehr bestätigen
                v._write(_merkliste_pfad(mid), {'wunsch': [], 'posts': {}, 'ok': True}, 0o600)
                v._write(v.GOOGLE_STAND / f'{mid}.json', {'zeit': int(time.time()), 'ok': True, 'meldung': '', 'beitraege': {}}, 0o640,
                         f'ph-{mid}' if v._group_exists(f'ph-{mid}') else None)
                continue
            try:
                abgleichen(config, mid, wunsch)
            except Exception as e:   # noqa: BLE001 – der Auftrag ist schon übernommen: ohne Stand wartete das Modul für immer
                merk = _json_lesen(_merkliste_pfad(mid))
                if wunsch is not None:
                    merk['wunsch'] = wunsch
                merk['ok'] = False   # der Zeitgeber zum Auffrischen holt es nach
                v._write(_merkliste_pfad(mid), merk, 0o600)
                _fehler_stand(mid, 'Übertragung an Google abgebrochen (' + type(e).__name__ + '). Praxisherz versucht es in 30 Minuten erneut.')
