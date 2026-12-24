"""SMS über ein Android-Handy im Praxisnetz mit der freien App „SMS Gateway for Android“ (Apache 2.0), Betrieb „Local Server“.

Die App bietet eine kleine Schnittstelle über http mit Benutzername und Passwort (Port 8080). Praxisherz fragt immer selbst an, das Handy muss
nichts erreichen. Benutzt werden nur: POST /message, GET und DELETE /message/<Kennung>, GET /inbox, GET /health, GET /.
Unter derselben Kennung nimmt die App eine SMS nur einmal an (409 bei Wiederholung). Gemeinsames steht in sms_geraet.py.
"""
from __future__ import annotations

import base64
import http.client
import ipaddress
import json
import re
import socket
import time
import urllib.parse
from datetime import datetime, timezone

from .sms_geraet import HAENGT, STEUER, Fehler, Unterwegs, als_zeit, zahl

PORT = 8080
FRIST = 8                       # Sekunden je Anfrage
WARTEN = 12                     # so lange wird auf „verschickt“ gewartet, danach fragt der nächste Lauf nach
GUELTIG = 1800                  # danach verschickt das Handy sie nicht mehr
PAUSE = 1.0                     # Sekunden zwischen zwei Nachfragen
HOST = re.compile(r'^[A-Za-z0-9]([A-Za-z0-9-]{0,62}[A-Za-z0-9])?(\.[A-Za-z0-9-]{1,63}){0,5}$')


def einstellen(alt: dict, d: dict) -> dict:
    """Angaben aus dem Formular; ein leeres Passwort behält das gespeicherte (nur bei gleicher Adresse und gleichem Benutzer)."""
    adresse = re.sub(r'^http://', '', str(d.get('adresse') or '').strip(), flags=re.IGNORECASE).rstrip('/')
    if adresse.lower().startswith('https:'):
        raise Fehler('Bitte die Adresse ohne „https“ eintragen, so wie die App sie unter „Local Server“ zeigt, z. B. 192.0.2.20:8080.')
    host, _, port = adresse.partition(':')
    if not HOST.match(host):
        raise Fehler('Adresse des Handys: bitte so eintragen, wie die App sie unter „Local Server“ zeigt, z. B. 192.0.2.20:8080.')
    nr = zahl(port, 'Port', 1, 65535, PORT)
    privat(host, nur_ip=True)
    nutzer, passwort = str(d.get('nutzer') or '').strip(), str(d.get('passwort') or '')
    if not nutzer or len(nutzer) > 100 or ':' in nutzer or STEUER.search(nutzer):
        raise Fehler('Bitte den Benutzernamen aus der App eintragen.')
    if len(passwort) > 200 or STEUER.search(passwort):
        raise Fehler('Passwort ungültig.')
    if not passwort and (alt.get('adresse'), alt.get('port'), alt.get('nutzer')) == (host, nr, nutzer):
        passwort = str(alt.get('passwort') or '')
    if not passwort:
        raise Fehler('Bitte das Passwort aus der App eintragen.')
    return {'adresse': host, 'port': nr, 'nutzer': nutzer, 'passwort': passwort, 'sim': zahl(d.get('sim'), 'SIM-Karte', 0, 2, 0)}


def privat(host: str, nur_ip: bool = False) -> str:
    """Nur Adressen im eigenen Netz: Benutzername, Passwort und Texte gehen unverschlüsselt durchs Netz. Liefert die IP-Adresse."""
    try:
        ip = ipaddress.ip_address(host)
    except ValueError:
        if nur_ip:
            return ''
        try:
            ip = ipaddress.ip_address(socket.getaddrinfo(host, None, socket.AF_INET, socket.SOCK_STREAM)[0][4][0])
        except (OSError, IndexError, ValueError):
            raise Fehler('Das Handy ist unter diesem Namen nicht zu finden. Bitte die IP-Adresse eintragen.', True) from None
    if not ip.is_private:
        raise Fehler('Das Handy muss im Praxisnetz stehen; Adressen im Internet gehen nicht.', True)
    return str(ip)


def _anfrage(c: dict, art: str, pfad: str, daten: dict | None = None, frist: float = FRIST) -> tuple[int, object]:
    """(Statuszahl, Antwort). Fehler.sicher nur, wenn die Verbindung gar nicht zustande kam."""
    v = http.client.HTTPConnection(privat(c['adresse']), int(c['port']), timeout=frist)
    try:
        try:
            v.connect()
        except OSError:
            raise Fehler('Das Handy ist nicht erreichbar. Bitte prüfen: Ist es an, im WLAN der Praxis und läuft in der App der „Local Server“?', True) from None
        kopf = {'Authorization': 'Basic ' + base64.b64encode(f'{c["nutzer"]}:{c["passwort"]}'.encode()).decode(), 'Accept': 'application/json', 'Connection': 'close'}
        koerper = None
        if daten is not None:
            koerper = json.dumps(daten, ensure_ascii=False).encode()
            kopf['Content-Type'] = 'application/json; charset=utf-8'
        try:
            v.request(art, pfad, body=koerper, headers=kopf)
            r = v.getresponse()
            roh = r.read(2 * 1024 * 1024)
        except (OSError, http.client.HTTPException):
            raise Fehler('Das Handy hat nicht geantwortet.') from None
    finally:
        v.close()
    if r.status == 401:
        raise Fehler('Das Handy lehnt Benutzername oder Passwort ab. Beides steht in der App unter „Local Server“.', True)
    try:
        return r.status, json.loads(roh.decode('utf-8', 'replace') or 'null')
    except ValueError:
        return r.status, None


GRUENDE = {'LIMIT_EXCEEDED': 'Das Handy lässt gerade keine weiteren SMS zu (zu viele in kurzer Zeit).', 'NO_SERVICE': 'Das Handy hat kein Mobilfunknetz.',
           'RADIO_OFF': 'Am Handy ist der Mobilfunk aus (Flugmodus?).', 'NO_DEFAULT_SMS_APP': 'Am Handy ist keine Standard-App oder keine SIM-Karte für SMS gewählt.',
           'SEND_SMS': 'Der App fehlt am Handy die Berechtigung „SMS“.', 'permission': 'Der App fehlt am Handy die Berechtigung „SMS“.'}


def _grund(m: object) -> str:
    """Fehlschlag laut App in Worten; der Wortlaut der App kann Nummern enthalten und wird nie weitergegeben."""
    roh = json.dumps([r.get('error') for r in (m.get('recipients') or []) if isinstance(r, dict)]) if isinstance(m, dict) else ''
    return next((t for k, t in GRUENDE.items() if k in roh), 'Das Handy konnte die SMS nicht verschicken. Bitte SIM-Karte, Netz und Guthaben oder Tarif prüfen.')


def zustand(c: dict) -> dict:
    """Erreichbar, Zugang richtig, Akku: {'akku': 0–100|None, 'laedt': bool}. Wirft Fehler."""
    status, _ = _anfrage(c, 'GET', '/')
    if status != 200:
        raise Fehler(f'Unter dieser Adresse antwortet etwas anderes als die App (Antwort {status}).')
    try:
        _, h = _anfrage(c, 'GET', '/health')
    except Fehler:
        h = None
    h = h if isinstance(h, dict) else {}
    teile = h.get('checks') if isinstance(h.get('checks'), dict) else {}

    def wert(name: str) -> int | None:
        x = teile.get(name)
        x = x.get('observedValue') if isinstance(x, dict) else None
        return x if isinstance(x, int) and not isinstance(x, bool) else None
    akku = wert('battery:level')
    return {'akku': akku if akku is not None and 0 <= akku <= 100 else None, 'laedt': bool(wert('battery:charging') or 0)}


def _abwarten(c: dict, kid: str, a: dict, bis: float, alter: float) -> tuple[bool, str]:
    """Auf das Ergebnis des Handys warten: (verschickt, Grund). Wirft Unterwegs, wenn es noch offen ist."""
    while True:
        stand = a.get('state')
        if stand in ('Sent', 'Delivered'):
            return True, ''
        if stand in ('Failed', 'Cancelled'):
            return False, _grund(a)
        if time.monotonic() >= bis:
            break
        time.sleep(PAUSE)
        status, neu = _anfrage(c, 'GET', f'/message/{kid}')
        a = neu if status == 200 and isinstance(neu, dict) else a
    if stand == 'Processed' and alter > HAENGT / 2:
        return True, ''                 # an das Mobilfunknetz übergeben, das Handy meldet nur nichts zurück: nie ein zweites Mal verschicken
    if stand == 'Pending' and alter > HAENGT and _anfrage(c, 'DELETE', f'/message/{kid}')[0] == 200:
        return False, 'Die SMS lag im Handy fest und wurde zurückgenommen.'
    raise Unterwegs


def senden(c: dict, kid: str, an: str, text: str, *, offen: bool, alter: float, eilig: bool, warten: float | None = None) -> tuple[bool, str]:
    """Eine SMS verschicken: (verschickt, Grund). offen = ein früherer Lauf hat sie schon übergeben. Fehler.sicher nur ohne jede Verbindung."""
    auftrag = {'id': kid, 'textMessage': {'text': text}, 'phoneNumbers': [an], 'withDeliveryReport': False, 'ttl': GUELTIG, 'priority': 100 if eilig else 0}
    if c.get('sim'):
        auftrag['simNumber'] = int(c['sim'])
    status, a = _anfrage(c, 'POST', '/message', auftrag)
    if status == 409:
        status, a = _anfrage_danach(c, f'/message/{kid}')
        if status != 200 or not isinstance(a, dict):
            raise Fehler('Das Handy kennt diese SMS, nennt aber ihren Stand nicht.')
    elif status not in (200, 201, 202) or not isinstance(a, dict):
        return False, f'Das Handy hat die SMS nicht angenommen (Antwort {status}).'
    try:
        return _abwarten(c, kid, a, time.monotonic() + (WARTEN if warten is None else warten), alter)
    except Fehler as e:                 # nach der Übergabe abgebrochen: nie „sicher nicht verschickt“
        raise Fehler(str(e)) from None


def _anfrage_danach(c: dict, pfad: str) -> tuple[int, object]:
    try:
        return _anfrage(c, 'GET', pfad)
    except Fehler as e:
        raise Fehler(str(e)) from None


def eingang(c: dict, von: float, hoechstens: int = 500) -> list[dict]:
    """Empfangene SMS seit „von“, älteste zuerst: [{'von', 'text', 'zeit', 'schluessel'}]."""
    ab = datetime.fromtimestamp(int(von), timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')
    out: list[dict] = []
    for seite in range(5):
        groesse = min(200, hoechstens)
        status, d = _anfrage(c, 'GET', '/inbox?' + urllib.parse.urlencode({'type': 'SMS', 'from': ab, 'limit': groesse, 'offset': seite * groesse}))
        if status == 404:
            raise Fehler('Die App auf dem Handy ist zu alt, um SMS zu empfangen. Bitte die App aktualisieren.')
        if status != 200 or not isinstance(d, list):
            raise Fehler(f'Die empfangenen SMS ließen sich nicht abrufen (Antwort {status}).')
        for x in d:
            if not isinstance(x, dict) or not isinstance(x.get('contentPreview'), str):
                continue
            z = als_zeit(x.get('createdAt'))
            if z:
                out.append({'von': x.get('sender'), 'text': x['contentPreview'], 'zeit': z, 'schluessel': f'{x.get("id")}|{int(z)}|{x.get("sender")}'})
        if len(d) < groesse or len(out) >= hoechstens:
            break
    return sorted(out, key=lambda x: x['zeit'])


def loeschen(c: dict, x: dict) -> None:
    """Auf dem Handy bleibt alles liegen (dort löscht die App nach ihrer Einstellung)."""
