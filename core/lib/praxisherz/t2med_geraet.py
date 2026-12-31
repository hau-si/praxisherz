"""Anmeldung bei T2med ohne Aufruf aus der Akte: OAuth 2.0 Device Flow (RFC 8628), vorbereitet.

Grundlage: Integrationsleitfaden FHIR-API von T2med, Abschnitte 1a, 5.1a, 10, 11 und 12 (Variante B); auf
fhir.t2med.de/funktionsumfang als unterstützt geführt (ab T2med 26.10). Die Basis meldet die Praxis einmal an, hält den
Refresh-Token verschlüsselt (t2med_geheim.py) und verteilt nur ein kurzlebiges Zugangstoken an Module, die die Verbindung „t2med_geraet“
anmelden (Datei /etc/praxisherz/verbindungen/zugang/<modul>.json, root:ph-<modul>, 0640).

- Client-Authentifizierung bei allen Aufrufen nur im Kopf Authorization: Basic base64(client_id:client_secret),
  nie im Körper (sonst „invalid_client“).
- Anmeldeserver: gleicher Rechner wie die FHIR-Adresse, Port 16596, Pfade /oauth2/device_authorization und /oauth2/token;
  Scope t2med/aps/fhir. Abweichende Adresse in der Einrichtung möglich.
- Zertifikat: dieselbe Prüfung wie bei der FHIR-Verbindung (eigene CA bzw. fester Fingerabdruck).

Vorbereitet, aber standardmäßig aus: erst nutzen, wenn T2med die Erweiterung in der Anlage 2 freigegeben hat.
Nicht gegen echtes T2med geprüft.
"""
from __future__ import annotations

import base64
import hashlib
import http.client
import json
import re
import ssl
import time
import urllib.parse
from pathlib import Path

PORT = 16596
PFAD_GERAET = '/oauth2/device_authorization'
PFAD_TOKEN = '/oauth2/token'
SCOPE = 't2med/aps/fhir'
GRANT_GERAET = 'urn:ietf:params:oauth:grant-type:device_code'
VORLAUF = 180                     # Sekunden: so lange vor Ablauf wird das Zugangstoken erneuert
CLIENT_ID = re.compile(r'^[A-Za-z0-9._-]{1,200}$')
TOKEN = re.compile(r'^[\x21-\x7e]{8,8192}$')
CONTROL = re.compile(r'[\x00-\x1f\x7f]')


class Fehler(Exception):
    pass


# ---- Einstellungen -----------------------------------------------------------------------------------------------
def setzen(alt: dict | None, d: dict, pruefe_url) -> dict:
    """Client-ID, Client-Secret und (freiwillig) die Adresse des Anmeldeservers prüfen. Leeres Secret = unverändert.
    Eine neue Client-ID oder Adresse beendet eine bestehende Anmeldung."""
    alt = alt or {}
    cid = d.get('client_id', '')
    if not isinstance(cid, str) or not CLIENT_ID.match(cid.strip()):
        raise Fehler('Client-ID: nur Buchstaben, Ziffern, Punkt, Binde- und Unterstrich (höchstens 200).')
    cid = cid.strip()
    secret = d.get('client_secret', '')
    if not isinstance(secret, str) or len(secret) > 500 or CONTROL.search(secret):
        raise Fehler('Client-Secret ungültig.')
    secret = secret.strip()
    if d.get('client_secret_entfernen') is True:
        secret = ''
    elif not secret:
        secret = alt.get('client_secret', '')
    url = d.get('auth_url', '')
    url = pruefe_url(url, 'Adresse des Anmeldeservers') if isinstance(url, str) and url.strip() else ''
    lanr = str(d.get('lanr', '') or '').strip()
    if lanr and not re.fullmatch(r'\d{9}', lanr):
        raise Fehler('LANR: neun Ziffern.')
    bsnr = str(d.get('bsnr', '') or '').strip()
    if bsnr and not re.fullmatch(r'\d{9}', bsnr):
        raise Fehler('BSNR: neun Ziffern.')
    neu = {'client_id': cid, 'client_secret': secret, 'auth_url': url, 'lanr': lanr, 'bsnr': bsnr}
    gleich = alt.get('client_id') == cid and alt.get('auth_url', '') == url and alt.get('client_secret') == secret
    for k in ('refresh_token', 'verbunden_seit', 'zugang_bis', 'vorgang', 'fehler'):
        if gleich and k in alt:
            neu[k] = alt[k]
    if alt.get('ca_pem') and alt.get('auth_url', '') == url:
        neu['ca_pem'] = alt['ca_pem']                 # eigenes Zertifikat des Anmeldeservers bleibt, solange die Adresse gleich ist
    return neu


def basis(t2: dict, g: dict) -> str:
    """https://<Rechner>:<Port> des Anmeldeservers (für das Abrufen seines Zertifikats)."""
    return adressen(t2['base_url'], g.get('auth_url', ''))[0][:-len(PFAD_GERAET)]


def fingerabdruck(pem: str) -> str:
    return hashlib.sha256(ssl.PEM_cert_to_DER_cert(pem)).hexdigest()


def adressen(base_url: str, auth_url: str = '') -> tuple[str, str]:
    """Adressen von Geräte-Anmeldung und Token-Endpunkt (Vorgabe: Rechner der FHIR-Adresse, Port 16596)."""
    if auth_url:
        basis = auth_url.rstrip('/')
    else:
        u = urllib.parse.urlparse(base_url)
        host = u.hostname or ''
        basis = f'https://{"[" + host + "]" if ":" in host else host}:{PORT}'
    return basis + PFAD_GERAET, basis + PFAD_TOKEN


def ansicht(g: dict | None, jetzt: int | None = None) -> dict | None:
    """Fassung ohne Geheimnisse für das Webinterface."""
    if not g:
        return None
    jetzt = int(time.time()) if jetzt is None else jetzt
    v = g.get('vorgang') or None
    return {'client_id': g.get('client_id', ''), 'secret_gesetzt': bool(g.get('client_secret')), 'auth_url': g.get('auth_url', ''),
            'lanr': g.get('lanr', ''), 'bsnr': g.get('bsnr', ''),
            'verbunden': bool(g.get('refresh_token')), 'seit': int(g.get('verbunden_seit') or 0), 'zugang_bis': int(g.get('zugang_bis') or 0),
            'vorgang': {'user_code': v['user_code'], 'uri': v['uri'], 'bis': int(v['bis'])} if v and int(v.get('bis', 0)) > jetzt else None,
            'fehler': str(g.get('fehler') or '')[:300], 'zertifikat': fingerabdruck(g['ca_pem']) if g.get('ca_pem') else ''}


# ---- HTTP --------------------------------------------------------------------------------------------------------
def _pem(t2: dict, g: dict | None) -> str:
    """Fest hinterlegtes Zertifikat: das eigene des Anmeldeservers, sonst das der FHIR-Verbindung (nur wenn dort fest hinterlegt)."""
    if g and g.get('ca_pem'):
        return g['ca_pem']
    return t2['ca_pem'] if t2.get('pin') and t2.get('ca_pem') else ''


def _kontext(t2: dict, g: dict | None = None) -> ssl.SSLContext:
    if _pem(t2, g):
        ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_CLIENT)
        ctx.minimum_version = ssl.TLSVersion.TLSv1_2
        ctx.check_hostname = False
        ctx.verify_mode = ssl.CERT_NONE                  # nur der Fingerabdruck zählt (unten geprüft)
        return ctx
    ctx = ssl.create_default_context(cadata=t2['ca_pem']) if t2.get('ca_pem') else ssl.create_default_context()
    ctx.minimum_version = ssl.TLSVersion.TLSv1_2
    return ctx


def _post(t2: dict, url: str, felder: dict, client_id: str, secret: str, g: dict | None = None) -> tuple[int, dict]:
    """POST (Form) an den Anmeldeserver; Client-Authentifizierung nur im Kopf. Liefert Status und JSON (ohne Body: {})."""
    u = urllib.parse.urlparse(url)
    if u.scheme != 'https' or not u.hostname:
        raise Fehler('Adresse des Anmeldeservers ungültig.')
    basic = base64.b64encode(f'{urllib.parse.quote(client_id, safe="")}:{urllib.parse.quote(secret, safe="")}'.encode()).decode()
    body = urllib.parse.urlencode(felder).encode()
    conn = http.client.HTTPSConnection(u.hostname, u.port or 443, timeout=15, context=_kontext(t2, g))
    pem = _pem(t2, g)
    try:
        conn.connect()
        if pem and hashlib.sha256(conn.sock.getpeercert(binary_form=True)).hexdigest() != fingerabdruck(pem):
            if g and g.get('ca_pem'):
                raise Fehler('Der Anmeldeserver von T2med zeigt ein anderes Zertifikat als hinterlegt. Bitte das Zertifikat des Anmeldeservers neu abrufen und prüfen.')
            raise Fehler('Der Anmeldeserver von T2med hat ein eigenes Zertifikat (nicht das der FHIR-Verbindung). Bitte unten „Zertifikat des '
                         'Anmeldeservers abrufen“, den Fingerabdruck prüfen und übernehmen.')
        conn.request('POST', u.path or '/', body, {'Authorization': 'Basic ' + basic, 'Content-Type': 'application/x-www-form-urlencoded',
                                                   'Accept': 'application/json'})
        r = conn.getresponse()
        roh = r.read(65537)
    except (OSError, ssl.SSLError, http.client.HTTPException) as e:
        raise Fehler(f'Anmeldeserver von T2med nicht erreichbar: {str(e)[:120]}') from None
    finally:
        conn.close()
    try:
        daten = json.loads(roh) if roh else {}
    except ValueError:
        daten = {}
    return r.status, daten if isinstance(daten, dict) else {}


def _meldung(daten: dict) -> str:
    fehler = str(daten.get('error') or '')[:60]
    texte = {'invalid_client': 'Client-ID oder Client-Secret passen nicht (Secret in T2med neu erzeugen und eintragen).',
             'invalid_scope': 'T2med lehnt den Zugriffsbereich ab.', 'unauthorized_client': 'Dieser Drittanbieter darf sich nicht so anmelden (in T2med freischalten).',
             'invalid_grant': 'Die Anmeldung ist abgelaufen oder wurde widerrufen. Bitte neu anmelden.'}
    return texte.get(fehler, f'T2med lehnt die Anmeldung ab ({fehler or "ohne Angabe"}).')


# ---- Ablauf ------------------------------------------------------------------------------------------------------
def starten(t2: dict | None, g: dict | None, jetzt: int | None = None) -> dict:
    """Schritt 1: Gerätecode anfordern. Liefert den Vorgang (device_code bleibt root-eigen; user_code und Adresse fürs Webinterface)."""
    if not t2:
        raise Fehler('Bitte zuerst die FHIR-Verbindung zu T2med einrichten.')
    if not g or not g.get('client_id') or not g.get('client_secret'):
        raise Fehler('Bitte zuerst Client-ID und Client-Secret eintragen.')
    jetzt = int(time.time()) if jetzt is None else jetzt
    url, _ = adressen(t2['base_url'], g.get('auth_url', ''))
    status, d = _post(t2, url, {'client_id': g['client_id'], 'scope': SCOPE}, g['client_id'], g['client_secret'], g)
    if status != 200:
        raise Fehler(_meldung(d))
    code, nutzer = d.get('device_code'), d.get('user_code')
    uri = d.get('verification_uri_complete') or d.get('verification_uri')
    if not isinstance(code, str) or not TOKEN.match(code) or not isinstance(nutzer, str) or not re.match(r'^[A-Za-z0-9 -]{4,40}$', nutzer) \
            or not isinstance(uri, str) or not uri.startswith('https://') or len(uri) > 500 or CONTROL.search(uri):
        raise Fehler('T2med hat keinen gültigen Gerätecode geliefert.')
    dauer = d.get('expires_in') if isinstance(d.get('expires_in'), int) and 30 <= d['expires_in'] <= 3600 else 600
    takt = d.get('interval') if isinstance(d.get('interval'), int) and 1 <= d['interval'] <= 120 else 5
    return {'device_code': code, 'user_code': nutzer, 'uri': uri, 'bis': jetzt + dauer, 'intervall': takt, 'naechste': jetzt + takt}


def _tokens_uebernehmen(g: dict, d: dict, jetzt: int) -> str:
    tok = d.get('access_token')
    if not isinstance(tok, str) or not TOKEN.match(tok):
        raise Fehler('T2med hat kein gültiges Zugangstoken geliefert.')
    neu = d.get('refresh_token')
    if isinstance(neu, str) and TOKEN.match(neu):
        g['refresh_token'] = neu                      # T2med darf den Refresh-Token bei jeder Erneuerung tauschen
    dauer = d.get('expires_in') if isinstance(d.get('expires_in'), int) and 30 <= d['expires_in'] <= 86400 else 300
    g['zugang_bis'] = jetzt + dauer
    g['fehler'] = ''
    return tok


def wartezeit(g: dict, jetzt: int | None = None) -> int:
    """Sekunden, bis T2med die nächste Abfrage erlaubt (0 = jetzt)."""
    jetzt = int(time.time()) if jetzt is None else jetzt
    return max(0, int((g.get('vorgang') or {}).get('naechste') or 0) - jetzt)


def abfragen(t2: dict, g: dict, jetzt: int | None = None) -> str | None:
    """Schritt 2: Token abholen (Polling). Liefert das Zugangstoken, sonst None (Vorgang läuft noch oder ist beendet; Stand in g).
    Nie öfter, als T2med vorgibt – auch nicht über den Knopf „Prüfen“ und nicht nach einem Netzfehler."""
    v = g.get('vorgang')
    if not v or not g.get('client_secret'):          # gerade nicht zu entschlüsseln: ohne Secret lehnt T2med ab und die Anmeldung wäre verloren
        return None
    jetzt = int(time.time()) if jetzt is None else jetzt
    if jetzt >= int(v['bis']):
        g['vorgang'] = None
        g['fehler'] = 'Der Code ist abgelaufen, bevor die Anmeldung bestätigt wurde. Bitte erneut anmelden.'
        return None
    if wartezeit(g, jetzt):
        return None
    v['naechste'] = jetzt + int(v['intervall'])
    _, url = adressen(t2['base_url'], g.get('auth_url', ''))
    status, d = _post(t2, url, {'grant_type': GRANT_GERAET, 'device_code': v['device_code'], 'client_id': g['client_id']}, g['client_id'], g['client_secret'], g)
    if status == 200:
        tok = _tokens_uebernehmen(g, d, jetzt)
        if not g.get('refresh_token'):
            g['fehler'] = 'T2med hat keinen Refresh-Token geliefert; nach Ablauf des Zugangs ist eine neue Anmeldung nötig.'
        g['vorgang'] = None
        g['verbunden_seit'] = jetzt
        return tok
    fehler = d.get('error')
    if fehler == 'authorization_pending':
        return None
    if fehler == 'slow_down':
        v['intervall'] = min(int(v['intervall']) + 5, 120)          # Leitfaden: mindestens 5 Sekunden länger warten
        v['naechste'] = jetzt + v['intervall']
        return None
    g['vorgang'] = None
    g['fehler'] = {'expired_token': 'Der Code ist abgelaufen. Bitte erneut anmelden.', 'access_denied': 'Die Anmeldung wurde in T2med abgelehnt.'}.get(str(fehler), _meldung(d))
    return None


def erneuern(t2: dict, g: dict, jetzt: int | None = None, immer: bool = False) -> str | None:
    """Neues Zugangstoken über den Refresh-Token, wenn das bisherige bald abläuft. None = nichts zu tun oder gescheitert (Stand in g)."""
    jetzt = int(time.time()) if jetzt is None else jetzt
    if not g.get('refresh_token') or not g.get('client_secret') or (not immer and int(g.get('zugang_bis') or 0) - jetzt > VORLAUF):
        return None
    _, url = adressen(t2['base_url'], g.get('auth_url', ''))
    try:
        status, d = _post(t2, url, {'grant_type': 'refresh_token', 'refresh_token': g['refresh_token'], 'client_id': g['client_id']}, g['client_id'], g['client_secret'], g)
    except Fehler as e:
        g['fehler'] = str(e)                          # Netz weg: Anmeldung bleibt, nächster Versuch beim nächsten Lauf
        return None
    if status == 200:
        return _tokens_uebernehmen(g, d, jetzt)
    if d.get('error') in ('invalid_grant', 'invalid_client', 'unauthorized_client'):
        g['refresh_token'] = ''
        g['zugang_bis'] = 0
    g['fehler'] = _meldung(d)
    return None


def zugang_schreiben(ordner: Path, module: list[str], token: str | None, bis: int, base_url: str, schreiben) -> None:
    """Zugangstoken an die Module verteilen, die „t2med_geraet“ anmelden; alle anderen Dateien entfernen. token None = alle entfernen."""
    gewollt = set()
    if token:
        for mid in module:
            schreiben(ordner / f'{mid}.json', {'token': token, 'bis': int(bis), 'base_url': base_url}, 0o640, f'ph-{mid}')
            gewollt.add(f'{mid}.json')
    if ordner.is_dir():
        for alt in ordner.glob('*.json'):
            if alt.name not in gewollt:
                alt.unlink()
