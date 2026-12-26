"""Lizenzprüfung Praxisherz (root-Dienst, Aufruf über core/bin/praxisherz-lizenz). Beschreibung: docs/LIZENZ.md.

Der Lizenzserver (Ordner lizenzserver/ im Repository, läuft beim Herausgeber) prüft den Lizenzschlüssel dieser Praxis und liefert
die Updates aus dem privaten Repository. Seine Antworten sind mit Ed25519 signiert; vertraut wird nur den Schlüsseln aus
/etc/praxisherz/lizenz/keys. Ohne Adresse (server.json) oder ohne Schlüssel ist die Lizenzprüfung aus – dann bleibt alles wie bisher.

  - Geprüft wird monatlich (spätestens alle 30 Tage, täglich versucht der Dienst es nur, wenn die letzte Prüfung älter ist oder
    die Lizenz nicht gültig war). Eine gültige Antwort gilt 31 Tage.
  - „ablauf“ in status.json ist der Zeitpunkt, ab dem die Lizenz nicht mehr als gültig zählt. 21 Tage danach (FRIST) sperrt die
    Basis die Module außer Telefon und Dokumente (core/php/Lizenz.php).
  - Der Schlüssel liegt nur in /etc/praxisherz/lizenz/schluessel (root, 0600) und steht nie im Protokoll oder im Status.
"""
from __future__ import annotations

import base64
import fcntl
import json
import os
import re
import secrets
import stat
import time
import urllib.error
import urllib.request
from pathlib import Path

from . import release

E = os.environ.get
ETC = Path(E('PRAXISHERZ_LIZENZ_ETC', '/etc/praxisherz/lizenz'))
STATE = Path(E('PRAXISHERZ_LIZENZ_STATE', '/var/lib/praxisherz/lizenz'))
REQUEST = Path(E('PRAXISHERZ_LIZENZ_REQUEST', '/var/lib/praxisherz/core/anfragen/lizenz.json'))
VERSION_FILE = Path(E('PRAXISHERZ_LIZENZ_VERSION', '/opt/praxisherz/core/current/VERSION'))
FORMAT = 'praxisherz-lizenz-1'
MUSTER = re.compile(r'PH(-[A-HJ-NP-Z2-9]{5}){5}')
STATUS = ('gueltig', 'abgelaufen', 'gesperrt', 'anderer-server', 'unbekannt', 'pausiert')
ABO_ARTEN = ('start', 'aendern', 'pause', 'portal')
ANTEILE = ('voll', 'dreiviertel', 'halb', 'weiterbildung')
TAG = 86400
GUELTIGKEIT = 31 * TAG      # so lange zählt eine gültige Antwort
ABSTAND = 30 * TAG          # so oft wird im Normalfall geprüft
FRIST = 21 * TAG            # nur zur Auskunft; durchgesetzt wird sie in core/php/Lizenz.php


class Fehler(Exception):
    def __init__(self, text: str, code: int = 0):
        super().__init__(text)
        self.code = code        # Antwort des Lizenzservers (403 …), 0 = keine


def adressen() -> list[str]:
    """Adressen des Lizenzservers aus server.json ("adressen": [...], ersatzweise "adresse"), in der Reihenfolge, in der sie versucht werden.
    Mehrere Adressen erlauben den Umzug des Lizenzservers: Die neue kommt mit einem Update dazu, die alte bleibt, bis alle Server sie kennen."""
    try:
        d = json.loads((ETC / 'server.json').read_text(encoding='utf-8'))
        roh = d.get('adressen') or [d.get('adresse', '')]
    except (OSError, ValueError, AttributeError):
        return []
    out = []
    for a in roh if isinstance(roh, list) else []:
        ok = isinstance(a, str) and re.fullmatch(r'https://[A-Za-z0-9.-]+(:\d{1,5})?(/[A-Za-z0-9._/-]*)?', a)
        if not ok and E('PRAXISHERZ_LIZENZ_TEST_HTTP') and isinstance(a, str) and a.startswith('http://127.0.0.1:'):
            ok = True
        if ok and a.rstrip('/') not in out:
            out.append(a.rstrip('/'))
    return out[:5]


def schluessel_dateien() -> list[Path]:
    d = ETC / 'keys'
    return sorted(p for p in d.glob('*.pem') if p.is_file() and not p.is_symlink()) if d.is_dir() else []


def eingerichtet() -> bool:
    """Lizenzprüfung aktiv: Adresse des Lizenzservers und mindestens ein vertrauter Schlüssel sind mit dem Installer gekommen."""
    return bool(adressen()) and bool(schluessel_dateien())


def schluessel() -> str:
    try:
        s = (ETC / 'schluessel').read_text(encoding='ascii').strip()
    except (OSError, ValueError):
        return ''
    return s if MUSTER.fullmatch(s) else ''


def server_id() -> str:
    p = ETC / 'server-id'
    try:
        s = p.read_text(encoding='ascii').strip()
        if re.fullmatch(r'[0-9a-f]{32}', s):
            return s
    except (OSError, ValueError):
        pass
    s = secrets.token_hex(16)
    _schreiben(p, s + '\n', 0o600)
    return s


def _schreiben(path: Path, text: str, mode: int) -> None:
    path.parent.mkdir(mode=0o755, parents=True, exist_ok=True)
    tmp = path.with_name('.' + path.name + '.neu')
    with open(os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, mode), 'w', encoding='utf-8') as f:
        f.write(text)
    os.chmod(tmp, mode)
    os.replace(tmp, path)


def lesen() -> dict:
    try:
        s = json.loads((STATE / 'status.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        s = {}
    return s if isinstance(s, dict) else {}


def kopf() -> dict:
    """Kopfzeilen für Anfragen an den Lizenzserver (auch für den Updater)."""
    return {'User-Agent': 'praxisherz-lizenz', 'X-Praxisherz-Lizenz': schluessel(), 'X-Praxisherz-Server': server_id()}


def _anfrage(pfad: str, body: bytes | None, limit: int) -> bytes:
    """Anfrage an den Lizenzserver (Pfad wie /v1/pruefen). Ist eine Adresse nicht erreichbar, wird die nächste versucht; eine Antwort
    des Servers (auch eine Ablehnung) gilt und beendet die Suche."""
    fehler = Fehler('Kein Lizenzserver eingetragen.')
    for basis in adressen():
        req = urllib.request.Request(basis + pfad, data=body, headers={**kopf(), 'Content-Type': 'application/json', 'Accept': 'application/json'})
        try:
            with urllib.request.urlopen(req, timeout=30) as r:
                data = r.read(limit + 1)
        except urllib.error.HTTPError as e:
            try:
                text = str(json.loads(e.read(2000)).get('fehler', ''))[:200]
            except (ValueError, AttributeError, OSError):
                text = ''
            if e.code in (502, 503, 504) or (e.code == 404 and not text):     # Server gestört oder dort (noch) kein Lizenzserver
                fehler = Fehler(f'Lizenzserver meldet {e.code}.')
                continue
            raise Fehler(f'Lizenzserver meldet {e.code}' + (f': {text}' if text else '.'), e.code) from None
        except OSError as e:
            fehler = Fehler(f'Lizenzserver nicht erreichbar: {str(e)[:120]}')
            continue
        if len(data) > limit:
            raise Fehler('Antwort des Lizenzservers zu groß.', 413)
        return data
    raise fehler


def abfragen() -> dict:
    """Lizenzserver fragen und die signierte Antwort prüfen. Liefert status, praxis, typ, gueltig_bis, geprueft."""
    nonce = secrets.token_hex(16)
    try:
        version = VERSION_FILE.read_text(encoding='utf-8').strip()[:40]
    except OSError:
        version = ''
    raw = _anfrage('/v1/pruefen', json.dumps({'nonce': nonce, 'version': version}).encode(), 16384)
    try:
        antwort = json.loads(raw)
        daten = base64.b64decode(antwort['daten'], validate=True)
        signatur = base64.b64decode(antwort['signatur'], validate=True)
    except (ValueError, KeyError, TypeError):
        raise Fehler('Antwort des Lizenzservers nicht lesbar.') from None
    try:
        release.verify_signature(daten, signatur, schluessel_dateien())
    except release.Fehler:
        raise Fehler('Antwort des Lizenzservers ist nicht richtig signiert.') from None
    try:
        d = json.loads(daten.decode('utf-8'))
    except ValueError:
        raise Fehler('Antwort des Lizenzservers nicht lesbar.') from None
    if not isinstance(d, dict) or d.get('format') != FORMAT or d.get('nonce') != nonce or d.get('server') != server_id() or d.get('status') not in STATUS \
            or not isinstance(d.get('geprueft'), int) or not isinstance(d.get('gueltig_bis'), int):
        raise Fehler('Antwort des Lizenzservers passt nicht zur Anfrage.')
    if abs(d['geprueft'] - time.time()) > 2 * TAG:
        raise Fehler('Uhrzeit dieses Servers weicht stark von der des Lizenzservers ab.')
    typ = d.get('typ') if d.get('typ') in ('demo', 'voll') else ''
    return {'status': d['status'], 'praxis': str(d.get('praxis', ''))[:120], 'typ': typ, 'gueltig_bis': max(0, d['gueltig_bis']), 'abo': _abo(d.get('abo'))}


def _abo(a) -> dict:
    """Abo-Auskunft aus der signierten Antwort, auf bekannte Felder und Formen beschränkt (docs/ABO.md)."""
    if not isinstance(a, dict):
        return {}
    stellen = a.get('stellen') if isinstance(a.get('stellen'), dict) else {}

    def zahl(v, hoch):
        return v if isinstance(v, int) and not isinstance(v, bool) and 0 <= v <= hoch else 0
    return {'stand': a.get('stand') if a.get('stand') in ('offen', 'aktiv', 'pausiert', 'gekuendigt') else '', 'bezahlung': a.get('bezahlung') is True,
            'stellen': {k: zahl(stellen.get(k), 99) for k in ANTEILE} if stellen else {},
            'zahlweise': 'jahr' if a.get('zahlweise') == 'jahr' else 'monat', 'bezahlt_bis': zahl(a.get('bezahlt_bis'), 2 ** 40), 'preis_cent': zahl(a.get('preis_cent'), 10 ** 8),
            'code': a.get('code') if isinstance(a.get('code'), str) and re.fullmatch(r'[A-Z0-9]{4,16}', a['code']) else '',
            'gutschrift_monate': zahl(a.get('gutschrift_monate'), 999), 'tarif': _tarif(a.get('tarif'))}


def _tarif(t) -> dict:
    """Preisangaben des Tarifs (Lizenzserver ab 0.1.0-beta.12) für den Rechner der Lizenzseite; fehlt etwas, rechnet die Basis mit ihren festen Werten."""
    if not isinstance(t, dict):
        return {}
    werte = {'grund_cent': (0, 10 ** 6), 'viertel_cent': (0, 10 ** 6), 'nachlass': (0, 50)}
    out = {k: t.get(k) for k in werte}
    if not all(isinstance(v, int) and not isinstance(v, bool) and werte[k][0] <= v <= werte[k][1] for k, v in out.items()):
        return {}
    return out


def _ablauf(s: dict) -> int:
    """Ab wann die Lizenz nicht mehr als gültig zählt (siehe Kopf der Datei)."""
    if s.get('status') == 'gueltig' and s.get('geprueft'):
        a = int(s['geprueft']) + GUELTIGKEIT
        return min(a, int(s['gueltig_bis'])) if s.get('gueltig_bis') else a
    if s.get('status') == 'keiner':
        return int(s.get('beginn') or time.time())
    return int(s.get('seit') or s.get('beginn') or time.time())


def pruefen(erzwingen: bool = False) -> dict:
    """Stand der Lizenz feststellen und in status.json ablegen (lesbar für das Webinterface, ohne Schlüssel)."""
    now = int(time.time())
    alt = lesen()
    if not eingerichtet():
        s = {'eingerichtet': False, 'zeit': now}
        _schreiben(STATE / 'status.json', json.dumps(s), 0o644)
        return s
    s = {k: alt[k] for k in ('status', 'praxis', 'typ', 'gueltig_bis', 'geprueft', 'seit', 'beginn', 'versucht', 'fehler', 'abo') if k in alt}
    s.update(eingerichtet=True, frist_tage=FRIST // TAG)
    s.setdefault('beginn', now)          # ab hier läuft die Frist, solange kein Schlüssel eingetragen ist
    key = schluessel()
    s['schluessel'] = 'PH-…-' + key[-5:] if key else ''
    if not key:
        # „seit“ bleibt: Wird der Schlüssel entfernt und wieder eingetragen, läuft die Frist weiter und beginnt nicht neu.
        for k in ('status', 'praxis', 'typ', 'gueltig_bis', 'geprueft', 'fehler', 'abo'):
            s.pop(k, None)
        s['status'] = 'keiner'
    else:
        faellig = s.get('status') != 'gueltig' or now - int(s.get('geprueft', 0)) >= ABSTAND or now >= _ablauf(s) - TAG
        if erzwingen or faellig:
            s['versucht'] = now
            try:
                s.update(abfragen(), geprueft=now, fehler='')
                if s['status'] == 'gueltig':
                    s.pop('seit', None)
                else:
                    s.setdefault('seit', now)
            except Fehler as e:
                s['fehler'] = str(e)[:300]
                if s.get('status') not in STATUS:      # noch nie eine Antwort bekommen
                    s['status'] = 'ungeprueft'
                    s.setdefault('seit', now)
    s['ablauf'] = _ablauf(s)
    s['zeit'] = now
    _schreiben(STATE / 'status.json', json.dumps(s, ensure_ascii=False, indent=1), 0o644)
    return s


def schluessel_setzen(key: str) -> None:
    if key == '':
        try:
            (ETC / 'schluessel').unlink()
        except OSError:
            pass
    elif MUSTER.fullmatch(key):
        _schreiben(ETC / 'schluessel', key + '\n', 0o600)
    else:
        raise Fehler('Lizenzschlüssel hat nicht die richtige Form.')
    # Neuer Schlüssel: Der alte Stand zählt nicht mehr, eine schon laufende Frist aber läuft weiter. Sonst ließe sie sich
    # durch erneutes Eintragen (auch desselben, abgelaufenen Schlüssels) beliebig oft neu beginnen. Erst eine gültige
    # Antwort des Lizenzservers beendet sie (pruefen).
    alt = lesen()
    neu = {k: alt[k] for k in ('beginn',) if k in alt}
    now = int(time.time())
    if alt.get('status') == 'gueltig' and alt.get('geprueft'):
        if _ablauf(alt) < now:
            neu['seit'] = _ablauf(alt)
    elif alt.get('seit') or alt.get('beginn'):
        neu['seit'] = int(alt.get('seit') or alt['beginn'])
    _schreiben(STATE / 'status.json', json.dumps(neu), 0o644)


def handle() -> None:
    """Anfrage des Webinterfaces (ph-core): {"action": "pruefen"} oder {"action": "schluessel", "schluessel": "PH-…"}."""
    uid = int(E('PRAXISHERZ_LIZENZ_UID', '-1'))
    if uid < 0:
        import pwd
        uid = pwd.getpwnam('ph-core').pw_uid
    try:
        fd = os.open(REQUEST, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    except OSError:
        return
    try:
        info = os.fstat(fd)
        raw = os.read(fd, 1025) if stat.S_ISREG(info.st_mode) and info.st_size <= 1024 and info.st_uid == uid else None
    finally:
        os.close(fd)
        try:
            os.unlink(REQUEST)
        except OSError:
            pass
    from . import zuordnung
    try:
        req = json.loads(raw) if raw else None
    except ValueError:
        req = None
    if not isinstance(req, dict):
        return
    STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    with open(STATE / '.sperre', 'w') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        if req.get('action') == 'schluessel' and isinstance(req.get('schluessel'), str):
            try:
                schluessel_setzen(req['schluessel'].strip().upper())
            except Fehler:
                return
            pruefen(erzwingen=True)
        elif req.get('action') == 'pruefen':
            pruefen(erzwingen=True)
            zuordnung.abgleichen()
        elif req.get('action') == 'zuordnung':
            if req.get('art') == 'laden':
                zuordnung.laden(req.get('aelter') is True)
            else:
                zuordnung.abgleichen(immer=True)
        elif req.get('action') == 'abo' and req.get('art') in ABO_ARTEN and isinstance(req.get('daten'), dict):
            abo(req['art'], req['daten'])


def abo(art: str, daten: dict) -> dict:
    """Abo-Auftrag der Lizenzseite an den Lizenzserver geben (docs/ABO.md): start | aendern | pause | portal. Das Ergebnis (bei start und portal die
    Adresse der Bezahlseite bzw. des Kundenportals, sonst nur ok oder die Fehlermeldung) steht danach in abo.json; anschließend wird die Lizenz neu geprüft."""
    ergebnis = {'art': art, 'zeit': int(time.time()), 'ok': False, 'url': '', 'fehler': ''}
    try:
        if not eingerichtet() or not schluessel():
            raise Fehler('Kein Lizenzschlüssel eingetragen.')
        antwort = json.loads(_anfrage(f'/v1/abo/{art}', json.dumps(daten).encode(), 16384))
        url = antwort.get('url', '') if isinstance(antwort, dict) else ''
        # Nur https-Adressen des Lizenzservers oder eines Zahlungsdienstes weiterreichen; die Seite zeigt sie als Link.
        test = bool(E('PRAXISHERZ_LIZENZ_TEST_HTTP')) and isinstance(url, str) and url.startswith('http://127.0.0.1:')
        if url and not (isinstance(url, str) and len(url) < 2000 and (url.startswith('https://') or test)):
            raise Fehler('Der Lizenzserver hat eine ungültige Adresse geliefert.')
        ergebnis.update(ok=True, url=url or '')
    except (Fehler, ValueError) as e:
        ergebnis['fehler'] = str(e)[:300] if isinstance(e, Fehler) else 'Antwort des Lizenzservers nicht lesbar.'
    _schreiben(STATE / 'abo.json', json.dumps(ergebnis, ensure_ascii=False), 0o644)
    pruefen(erzwingen=True)
    return ergebnis


class Quelle:
    """Update-Quelle „Lizenzserver“ für update.py und module.py: Release-Liste und Dateien nur mit gültigem Schlüssel."""

    def __init__(self):
        if not schluessel():
            raise Fehler('Kein Lizenzschlüssel eingetragen (Einrichtung → Updates → Lizenz). Ohne Schlüssel gibt es keine Updates.')

    def releases(self) -> list[dict]:
        data = json.loads(_anfrage('/v1/releases', None, 4 * 1024 * 1024))
        if not isinstance(data, list):
            raise Fehler('Release-Liste des Lizenzservers nicht lesbar.')
        return [r for r in data if isinstance(r, dict) and isinstance(r.get('assets'), dict)]

    def fetch(self, url: str, limit: int) -> bytes:
        """Datei eines Releases. Von der Adresse aus der Liste zählt nur der Pfad /v1/datei/<tag>/<name>; geladen wird immer von einem der
        hier eingetragenen Lizenzserver (eine fremde Adresse in der Liste führt also nirgendwo anders hin)."""
        m = re.search(r'/v1/datei/[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$', url)
        if not m:
            raise Fehler('Datei liegt nicht beim Lizenzserver.')
        return _anfrage(m.group(0), None, limit)
