"""Lage von Anschriften für Luftlinie und Wegegeldzone (core/php/Entfernung.php) bei der Adresssuche Photon (komoot) erfragen.

Läuft als ph-core, geweckt von praxisherz-entfernung.path, sobald jemand eine Anschrift ohne Lage ansieht; der Zeitgeber holt nach, was liegen blieb.
Es gehen nur Straße, Hausnummer, PLZ und Ort hinaus: kein Name, keine Kennung, kein Hinweis auf Praxis oder Programm. Eine Anfrage nach der anderen,
höchstens eine je Sekunde, nur an HOST, mit Zertifikatsprüfung und ohne Weiterleitungen. Nie Anschrift oder Lage ausgeben – auch nicht in Fehlern.
"""
import http.client
import json
import math
import re
import sqlite3
import ssl
import time
from pathlib import Path
from urllib.parse import urlencode

ORDNER = Path('/var/lib/praxisherz/core')
HOST = 'photon.komoot.io'
AGENT = 'Adresssuche/1.0'
ZEIT = 8                 # Sekunden je Anfrage
GRENZE = 256 * 1024      # Byte der Antwort
PAUSE = 1.0              # Sekunden zwischen zwei Anfragen
JE_LAUF = 60
GETRENNT = 100           # Meter: weiter auseinander = verschiedene Orte, also nicht eindeutig


class Spaeter(Exception):
    """Dienst nicht erreichbar, überlastet oder Antwort unbrauchbar: später noch einmal."""


def verbindung():
    ctx = ssl.create_default_context()
    ctx.minimum_version = ssl.TLSVersion.TLSv1_2
    return http.client.HTTPSConnection(HOST, timeout=ZEIT, context=ctx)


def fragen(teile):
    """Ergebnisliste zu (Straße, Hausnummer, PLZ, Ort); None = Anfrage abgelehnt (400)."""
    strasse, nummer, plz, ort = teile
    pfad = '/api/?' + urlencode({'q': f'{strasse} {nummer}, {plz} {ort}', 'lang': 'de', 'limit': 5, 'layer': 'house'})
    c = verbindung()
    try:
        c.request('GET', pfad, headers={'Accept': 'application/json', 'User-Agent': AGENT, 'Connection': 'close'})
        r = c.getresponse()
        if r.status == 400:
            return None
        if r.status != 200:
            raise Spaeter
        roh = r.read(GRENZE + 1)
        if len(roh) > GRENZE:
            raise Spaeter
        liste = json.loads(roh.decode('utf-8'))['features']
        if not isinstance(liste, list):
            raise Spaeter
        return liste
    except (OSError, http.client.HTTPException, ValueError, KeyError, TypeError, RecursionError):
        raise Spaeter from None          # ohne Ursache: dort stünde die Adresse der Anfrage
    finally:
        c.close()


def klein(text):
    t = str(text or '').casefold()
    for a, b in (('ä', 'ae'), ('ö', 'oe'), ('ü', 'ue')):
        t = t.replace(a, b)
    return t


def norm(text):
    """„Münchner Straße“, „Muenchner Str.“ und „münchner-straße“ sind gleich."""
    return re.sub(r'[\W_]+', '', klein(text).replace('strasse', 'str'))


def hausnummer(text):
    """„12 A“ = „12a“, „3 – 5“ = „3-5“; „1-3“ bleibt verschieden von „13“ und „5 1/2“ von „51/2“."""
    t = re.sub(r'(?<=\d)(?:\s+1/2|\s*½)', 'h', str(text or '').casefold())
    return re.sub(r'\s+', '', t).replace('–', '-')


def im_ort(ort, orte):
    """Genannter Ort und einer aus der Antwort gleich, auch mit Zusatz oder abgekürzt („Musterstadt OT Beispiel“, „Neustadt a. d. Beispiel“ = „Neustadt an der Beispiel“),
    aber nur in ganzen Wörtern: „Au“ steckt nicht in „Bergau“."""
    def worte(x):
        return re.findall(r'\w+', klein(x))
    a = worte(ort)
    lang = {w for w in a if len(w) > 3} - {'markt', 'sankt'}
    return any(b == a or b[:len(a)] == a or a[:len(b)] == b or lang & set(b) for b in map(worte, orte) if a and b)


def abstand(a, b):
    """Grobe Entfernung zweier naher Punkte in Metern."""
    return math.hypot((a[0] - b[0]) * 111200, (a[1] - b[1]) * 111320 * math.cos(math.radians(a[0])))


def treffer(teile, liste):
    """→ (stand, Breite, Länge, gefundene Anschrift); stand ok | ungefaehr | nicht."""
    strasse, nummer, plz, ort = teile
    gut = []
    for f in (liste or [])[:20]:
        try:
            p = f['properties']
            laenge, breite = (float(x) for x in f['geometry']['coordinates'][:2])
            if p.get('countrycode') != 'DE' or not (47 <= breite <= 55.2 and 5.5 <= laenge <= 15.5):
                continue
            orte = [p[k] for k in ('city', 'district', 'locality') if p.get(k)]
            gleich = norm(p['street']) == norm(strasse) if p.get('street') else norm(strasse) in map(norm, orte)
            h, n = hausnummer(p.get('housenumber')), hausnummer(nummer)
            # „1-3“ gesucht, „1“ oder „3“ gefunden (oder umgekehrt): dasselbe Haus oder das daneben, also ungefähr
            daneben = h != n and (h in re.split(r'[-,;+/]', n) or n in re.split(r'[-,;+/]', h))
            if not gleich or not h or (h != n and not daneben) or str(p.get('postcode') or '') != plz:
                continue
            geschaetzt = daneben or (p.get('osm_key') == 'place' and p.get('osm_value') == 'house_number')
            name = f"{p.get('street') or strasse} {p.get('housenumber')}, {plz} {p.get('city') or p.get('locality') or ort}"
        except (KeyError, TypeError, ValueError, AttributeError):
            continue
        gut.append((im_ort(ort, orte), geschaetzt, (breite, laenge), name[:200]))
    # Gleiche Straße in zwei Orten mit derselben PLZ: der genannte Ort entscheidet
    gut = [g for g in gut if g[0]] or gut
    if not gut or any(abstand(gut[0][2], g[2]) > GETRENNT for g in gut):
        return 'nicht', None, None, ''
    passt, geschaetzt, (breite, laenge), name = min(gut, key=lambda g: g[1])
    return ('ok' if passt and not geschaetzt else 'ungefaehr'), breite, laenge, name


def wieder_ab(db):
    """Nach einem Fehlschlag wartet alles: 10 Minuten, dann doppelt so lang, höchstens 6 Stunden."""
    r = db.execute("SELECT gefragt, versuche FROM orte WHERE stand = 'wartet' AND versuche > 0 ORDER BY gefragt DESC LIMIT 1").fetchone()
    return r[0] + min(600 * 2 ** min(r[1] - 1, 10), 21600) if r else 0


def lauf(ordner=ORDNER, schlafen=time.sleep):
    """Offene Anschriften fragen, die der Praxis zuerst. → (gefragt, Dienst erreichbar)"""
    (ordner / 'entfernung.anstoss').unlink(missing_ok=True)
    datei = ordner / 'hausbesuche.sqlite'
    if not datei.is_file():
        return 0, True
    db = sqlite3.connect(datei, timeout=10, isolation_level=None)
    try:
        if db.execute('PRAGMA user_version').fetchone()[0] < 2 or wieder_ab(db) > time.time():
            return 0, True
        n = 0
        while n < JE_LAUF:
            # Jedes Mal frisch: Wer inzwischen ausschaltet, löscht die wartenden Zeilen
            z = db.execute("SELECT schluessel, adresse FROM orte WHERE stand = 'wartet' ORDER BY schluessel <> 'praxis', versuche, seit LIMIT 1").fetchone()
            if not z:
                break
            n += 1
            teile = z[1].split('\t')
            try:
                stand, breite, laenge, name = treffer(teile, fragen(teile)) if len(teile) == 4 else ('nicht', None, None, '')
            except Spaeter:
                db.execute("UPDATE orte SET versuche = versuche + 1, gefragt = ? WHERE schluessel = ? AND stand = 'wartet'", (int(time.time()), z[0]))
                return n, False
            praxis = z[0] == 'praxis'
            db.execute("UPDATE orte SET stand = ?, breite = ?, laenge = ?, gefunden = ?, adresse = ?, gefragt = ? WHERE schluessel = ? AND stand = 'wartet' AND adresse = ?",
                       (stand, breite, laenge, name if praxis else '', z[1] if praxis else '', int(time.time()), z[0], z[1]))
            schlafen(PAUSE)          # auch nach der letzten: Der nächste Lauf kann gleich beginnen
        return n, True
    finally:
        db.close()
