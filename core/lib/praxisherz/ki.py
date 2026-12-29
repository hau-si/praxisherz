"""KI-Verbindungen der Basis: mehrere Anbieter, Aufträge der Module, ohne dass ein Modul Adresse oder Schlüssel kennt.

Zwei Teile:
  * Prüfen und Speichern der Anbieter (ruft verbindungen.py als root; Konfiguration config['ki'] = {anbieter: [...], vorrang: [...]}).
  * Dienst praxisherz-ki (Dienstbenutzer ph-ki, läuft dauernd): arbeitet die Ausgänge der Module ab. Die Zugänge bekommt nur er:
    /etc/praxisherz/verbindungen/ki.json (root:ph-ki, 0640) mit Anbietern, Reihenfolge und der Liste der angemeldeten Module.

Ein Modul mit der Verbindung „ki“ legt in seinen Ausgang /var/spool/praxisherz/ki/<modul>/ (Besitzer ph-<modul>, Gruppe ph-ki, 2770):
  <auftrag>.json   {"art": "text", "anbieter": "<id>", "anweisung": "…", "text": "…", "modell": ""}
                   {"art": "ton", "anbieter": "<id>", "modell": "", "sprache": "de"}   + Aufnahme <auftrag>.ton (vorher ablegen)
                   dazu freiwillig "sprecher": true – Zeilen „[Sprecher 1] …“, wenn der Anbieter Sprecher trennt, sonst der Text wie gewohnt
Der Dienst fragt den Anbieter (OpenAI-kompatible Schnittstelle), löscht Auftrag und Aufnahme und schreibt <auftrag>.ergebnis
({"stand": "fertig"|"fehler", "text", "meldung", "zeit", "dauer"}). Je Anbieter laufen höchstens so viele Anfragen gleichzeitig, wie bei
ihm eingestellt ist („plaetze“, Vorgabe 1 – ein eigener Server schafft oft nur eine, externe Dienste mehrere); steht mehr an, kommt
zuerst das Modul, das in der Reihenfolge weiter vorn steht (Vorgabe: Telefon zuerst), dann der ältere Auftrag.
Eilige Aufträge (Name beginnt mit „eil-“; für Gespräche in Echtzeit, z. B. am Telefon) kommen vor allen anderen, warten höchstens
EIL_ALTER Sekunden und haben eine kurze Frist; solange ein Gespräch läuft, bleibt bei dem Anbieter ein Platz dafür frei.
Wartende Aufträge (Name „w-“ + 40 Hex; Wunsch des Nutzers 21.12.2026) bleiben liegen, bis die KI wieder da ist – Rechner aus, nur zu den
Praxiszeiten an, ausgelastet, Stunden- oder Monatsgrenze erreicht – und laufen dann in der gewohnten Reihenfolge. Näheres bei „Schlange“.
Legt das Modul <auftrag>.vor daneben, wartet jemand am Bildschirm darauf: dann kommt er vor den übrigen wartenden Aufträgen des Moduls.
Ersatz bei Ausfall (Wunsch des Nutzers 22.12.2026): Je Anbieter kann ein anderer einspringen („ersatz“, „ersatz_nach“ Minuten seit Beginn der
Störung). Näheres bei „Ersatz“ und Schlange.ausweichen. An einen externen Ersatz geht ein Auftrag nur, wenn er es selbst erlaubt.
Ins Protokoll und in den Stand (STATE/stand.json, 0644) kommen nie Inhalte, nur Modul, Anbieter-Kennung, Art, Ergebnis und Dauer.
"""
from __future__ import annotations

import hashlib
import http.client
import ipaddress
import json
import os
import re
import secrets
import signal
import stat
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
from datetime import datetime, timedelta
from pathlib import Path

from . import grenzen as grenzen_mod
from . import dateien, ki_rechner, ki_zeiten, protokoll

E = os.environ.get
CONFIG = Path(E('PRAXISHERZ_KI_KONFIG', '/etc/praxisherz/verbindungen/ki.json'))
SPOOL = Path(E('PRAXISHERZ_KI_SPOOL', '/var/spool/praxisherz/ki'))
STATE = Path(E('PRAXISHERZ_KI_STATE', '/var/lib/praxisherz/ki'))
PRUEFUNGEN = Path(E('PRAXISHERZ_VERB_STATE', '/var/lib/praxisherz/verbindungen')) / 'status.json'   # Ergebnisse von „Verbindung prüfen“, nur lesen

ARTEN = {'lokal': 'Eigener oder anderer Server (OpenAI-kompatibel)', 'ionos': 'IONOS AI Model Hub', 'stackit': 'STACKIT AI Model Serving', 'noirdoc': 'noirdoc',
         'openai': 'OpenAI'}
FEST = {'openai': 'https://api.openai.com/v1', 'ionos': 'https://openai.inference.de-txl.ionos.com/v1',
        'stackit': 'https://api.openai-compat.model-serving.eu01.onstackit.cloud/v1', 'noirdoc': 'https://api.noirdoc.de/v1'}
MAX_ANBIETER = 8
ID = re.compile(r'^[a-f0-9]{8}$')
JOB = re.compile(r'^[A-Za-z0-9_-]{8,64}$')
MID = re.compile(r'^[a-z][a-z0-9-]{1,30}$')
MODELL = re.compile(r'^[A-Za-z0-9._:/@-]{1,80}$')
SCHLUESSEL = re.compile(r'^[A-Za-z0-9_.+/=-]{8,4096}$')     # IONOS-Tokens (JWT) sind oft über 1000 Zeichen lang
CONTROL = re.compile(r'[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]')
INTERN = re.compile(r'\.(internal|lan|local|home\.arpa|intern)$', re.I)
MAX_AUFTRAG = 600 * 1024          # Auftragsdatei (Anweisung und Text)
MAX_TEXT = 400_000                # Zeichen des Textes
MAX_ANWEISUNG = 8000
MAX_TON = 25 * 1024 * 1024
MAX_ANTWORT = 2 * 1024 * 1024
MAX_ALTER = 15 * 60               # so lange darf ein Auftrag warten; danach Fehler
ERGEBNIS_ALTER = 24 * 3600        # nicht abgeholte Ergebnisse (enthalten Inhalte) löscht der Dienst nach einem Tag
GRENZE = 600                      # Aufträge je Modul und Stunde
ZEIT = {'text': 120, 'ton': 300}
MAX_PLAETZE = 8                   # gleichzeitige Anfragen je Anbieter
EIL = 'eil-'                      # so beginnt der Name eines eiligen Auftrags
EIL_ALTER = 20                    # so lange darf ein eiliger Auftrag warten
EIL_ZEIT = {'text': 25, 'ton': 20}
EIL_GRENZE = 3000                 # eilige Aufträge je Modul und Stunde (ein Gespräch braucht je Wortwechsel zwei)
EIL_RESERVE = 20                  # Sekunden nach dem letzten eiligen Auftrag, in denen ein Platz des Anbieters frei bleibt
VORN = ('doku',)                  # Am eigenen KI-Rechner immer vor allen anderen Modulen: Im Sprechzimmer wartet jemand auf den Text des Gesprächs
VORN_RESERVE = 20                 # Sekunden nach einem solchen Auftrag, in denen der Rechner einen Platz frei hält (nach dem Ton kommt gleich der Entwurf)
WARTE = re.compile(r'^w-[a-f0-9]{40}$')      # Name eines Auftrags, der warten darf, bis die KI wieder da ist
WARTE_TAGE = 3                    # Höchstwartezeit; Tage, an denen ein zeitgebundener Server gar nicht läuft (Feiertage, Urlaub), zählen nicht
WARTE_HOECHSTENS = 30             # … aber nie länger als so viele Tage (Inhalte sollen nicht ewig im Ausgang liegen)
WARTE_ZEIT = {'text': 240, 'ton': 300}
WARTE_GRENZE = GRENZE - 100       # wartende Aufträge je Modul und Stunde: für Knöpfe im Browser bleibt etwas übrig
SPERRE = 60                       # Sekunden Pause, nachdem ein Anbieter nicht erreichbar oder ausgelastet war …
SPERRE_FOLGE = (1, 2, 5, 10)      # … bei anhaltender Störung das Zwei-, Fünf- und Zehnfache davon
NACHPRUEFEN = 600                 # so oft fragt der Dienst nach, ob ein gemeldeter Fehler noch besteht
NACHSEHEN = 20                    # so viele Sekunden nach dem Ende einer Pause sieht der Dienst selbst nach, wenn kein Auftrag es getan hat
SPERRE_NEU = 600                  # so lange nach dem Ende einer Pause beginnt die Folge wieder von vorn
ERSATZ_NACH = (0, 2, 5, 15, 60)   # Minuten seit Beginn der Störung, nach denen wartende Aufträge an den Ersatz gehen …
ERSATZ_VORGABE = 5                # … Vorgabe
EIL_HAUPT = {'text': 10, 'ton': 8}     # so lange hat bei eiligen Aufträgen der Hauptanbieter Zeit, wenn ein Ersatz bereitsteht (das Telefon wartet 20 bzw. 15 s)
HAUPT = {'text': 30, 'ton': 60}   # … bei allem anderen, worauf jemand wartet (nicht im Denkmodus: der braucht seine Zeit)
GEDULD = {True: 2, False: 30}     # Sekunden, die jemand auf einen freien Platz beim Hauptanbieter wartet, bevor der Ersatz einspringt (True = eilig)
OHNE_ERSATZ = 6 * 3600            # so lange bekommt der Ersatz einen Auftrag nicht wieder, den er abgelehnt hat (früher, wenn der Admin ihn ändert)
ERINNERN = 3600                   # nach einem Neustart gilt der Beginn einer Störung weiter, wenn der Dienst nicht länger als so aus war
ERSATZ_REST = 4                   # weniger Sekunden als diese lohnen für den Ersatz nicht mehr
ERSATZ_PLATZ = 30                 # so lange wartet ein gewöhnlicher Auftrag auf einen freien Platz beim Ersatz
ANLAEUFE = 8                      # so oft darf ein Auftrag scheitern, während der Anbieter andere erledigt (oder der Dienst daran abstürzt)
ANLAEUFE_ALLEIN = 24              # so oft ohne Antwort bleiben (Zeitablauf, Abbruch), wenn kein anderer zum Vergleich da ist: knapp ein Tag
ANLAUF_PAUSE = (120, 300, 900, 3600)   # eigene Pause des Auftrags nach dem 1., 2., 3. und jedem weiteren Anlauf; andere kommen vorher dran
WACH_ALTER = 600                  # so lange hält ein gestörter Anbieter den KI-Rechner nach Praxisende noch wach
TAKT = 0.2                        # so oft sieht der Dienst nach
_SPERRE = threading.Lock()        # Zähler und Stand (mehrere Anfragen laufen gleichzeitig)
JSON_HINWEIS = 'Antworten Sie mit einem JSON-Objekt.'
AGENT = 'Praxisherz/1'


class Fehler(Exception):
    pass


class Weg(Fehler):
    """Vorübergehend: Der Anbieter ist nicht erreichbar, ausgelastet oder gestört. Wartende Aufträge bleiben dann liegen.
    grund „aus“ = es kam keine Verbindung zustande; zaehlt = der Anbieter hat die Anfrage angenommen und ist daran gescheitert (das kann auch
    am Auftrag liegen). Ohne zaehlt kostet der Versuch nichts und steht in keinem Zähler."""

    def __init__(self, text: str, grund: str = 'aus', zaehlt: bool = False, warten: float = 0.0):
        super().__init__(text)
        self.grund = grund
        self.zaehlt = zaehlt
        self.warten = warten


def log(text: str) -> None:
    print(f'ki: {text}', flush=True)


def einzelheit(text: str) -> None:
    """Nur mit ausführlichem Protokoll (protokoll.py): Der Dienst läuft dauernd, sieht deshalb selbst nach."""
    if protokoll.bis():
        log(text)


# ---- Anbieter prüfen und speichern (als root über verbindungen.py) -----------------------------------------------
def basis(a: dict) -> str:
    """Adresse der Schnittstelle ohne Schrägstrich am Ende."""
    return FEST.get(a.get('art', ''), str(a.get('url', '')).rstrip('/'))


def extern(a: dict) -> bool:
    """Verlassen Daten die Praxis? IONOS, STACKIT, noirdoc und OpenAI immer; ein eigener Server nur, wenn seine Adresse kein privates Netz ist."""
    if a.get('art') in FEST:
        return True
    host = (urllib.parse.urlsplit(str(a.get('url', ''))).hostname or '').lower()
    if host == 'localhost':
        return False
    try:
        ip = ipaddress.ip_address(host)
        return not (ip.is_private or ip.is_loopback or ip.is_link_local)
    except ValueError:
        return not INTERN.search(host)


def plaetze(a: dict | None) -> int:
    """Gleichzeitige Anfragen an diesen Anbieter (1 bis MAX_PLAETZE; ältere Einträge ohne Angabe: 1)."""
    try:
        return min(MAX_PLAETZE, max(1, int((a or {}).get('plaetze') or 1)))
    except (TypeError, ValueError):
        return 1


def bestaetigt(a: dict) -> bool:
    """Darf überhaupt etwas dorthin? Externe erst nach der Bestätigung der Datenschutz-Hinweise in der Basis."""
    return not extern(a) or isinstance(a.get('bestaetigt'), dict)


# ---- Ersatz bei Ausfall -----------------------------------------------------------------------------------------
def ersatz(anbieter: dict, a: dict) -> dict | None:
    """Der eingetragene Ersatz eines Anbieters. Keine Kette: Der Ersatz des Ersatzes gilt nicht."""
    e = anbieter.get(a.get('ersatz') or '')
    return e if e is not None and e['id'] != a['id'] else None


def ersatz_nach(a: dict) -> int:
    n = a.get('ersatz_nach')
    return n if isinstance(n, int) and n in ERSATZ_NACH else ERSATZ_VORGABE


def ersatz_fuer(anbieter: dict, a: dict, job: dict, zeiten: dict | None, now: float) -> dict | None:
    """Der Ersatz, an den genau dieser Auftrag gehen darf, sonst None. Im Auftrag steht „ersatz“: false = nie; {anbieter, extern, modell} = das Modul
    hat diesem Anbieter zugestimmt; ohne Angabe darf nur ein Ersatz im Praxisnetz ran. Läuft der Hauptanbieter planmäßig nicht, gibt es keinen Ersatz."""
    e = ersatz(anbieter, a)
    x = job.get('ersatz')
    if e is None or x is False or not bestaetigt(e) or not ki_zeiten.wach(a, zeiten, now) or not ki_zeiten.wach(e, zeiten, now):
        return None
    if extern(e) and not (isinstance(x, dict) and x.get('anbieter') == e['id'] and x.get('extern') is True):
        return None
    if job.get('art') == 'ton' and not (ersatz_modell(e, job) or e.get('modell_ton')):
        return None
    return e


def ersatz_modell(e: dict, job: dict) -> str:
    """Modell beim Ersatz: die Empfehlung, die das Modul für ihn mitgibt, sonst '' = seine Vorgabe. Ein im Modul fest gewähltes gilt nur beim Hauptanbieter."""
    x = job.get('ersatz')
    return x.get('modell') or '' if isinstance(x, dict) and x.get('anbieter') == e['id'] else ''


def wartet_jemand(ordner: Path, name: str) -> bool:
    """Wartet jemand am Telefon oder am Bildschirm auf diesen Auftrag?"""
    return WARTE.match(name) is None or (ordner / f'{name}.vor').exists()


def _fassung(e: dict) -> str:
    """Prüfwert über die Einstellungen eines Anbieters: Hat der Admin ihn geändert?"""
    return hashlib.sha256(json.dumps(e, sort_keys=True).encode()).hexdigest()[:16]


def leer() -> dict:
    return {'anbieter': [], 'vorrang': []}


def normal(ki: dict | None) -> dict:
    ki = ki if isinstance(ki, dict) else {}
    anbieter = [a for a in ki.get('anbieter', []) if isinstance(a, dict) and ID.match(str(a.get('id', '')))]
    hosts = set(ki_rechner.gruppen(anbieter))
    rechner = ki.get('rechner') if isinstance(ki.get('rechner'), dict) else {}
    return {'anbieter': anbieter, 'vorrang': [m for m in ki.get('vorrang', []) if isinstance(m, str) and MID.match(m)],
            'rechner': {h: {'aus': v.get('aus') is True} for h, v in rechner.items() if h in hosts and isinstance(v, dict)}}


def rechner_setzen(ki: dict | None, host: object, aus: object) -> dict:
    """Einstellung je KI-Rechner (Adresse der eigenen Server): nach Praxisende automatisch ausschalten."""
    ki = normal(ki)
    if not isinstance(host, str) or host not in ki_rechner.gruppen(ki['anbieter']):
        raise Fehler('Diesen KI-Rechner gibt es nicht.')
    ki['rechner'][host] = {'aus': aus is True}
    return ki


def _modell(wert: object, was: str, pflicht: bool) -> str:
    v = str(wert or '').strip()
    if v == '' and pflicht:
        raise Fehler(f'{was} fehlt.')
    if v != '' and not MODELL.match(v):
        raise Fehler(f'{was}: nur Buchstaben, Ziffern und . _ : / - @ (höchstens 80 Zeichen).')
    return v


def anbieter_setzen(ki: dict | None, d: dict, wer: dict | None = None, now: float | None = None) -> tuple[dict, str]:
    """Anbieter anlegen (ohne id) oder ändern. Ein leerer Schlüssel behält den gespeicherten. Liefert (ki, Meldung)."""
    ki = normal(ki)
    if not isinstance(d, dict):
        raise Fehler('Angaben fehlen.')
    aid = str(d.get('id') or '')
    alt = next((a for a in ki['anbieter'] if a['id'] == aid), None)
    if aid and not alt:
        raise Fehler('Diesen KI-Anbieter gibt es nicht mehr.')
    if not alt and len(ki['anbieter']) >= MAX_ANBIETER:
        raise Fehler(f'Höchstens {MAX_ANBIETER} KI-Anbieter.')
    art = str(d.get('art') or '')
    if art not in ARTEN:
        raise Fehler('Bitte die Art des Anbieters wählen.')
    name = str(d.get('name') or '').strip()
    if not name:
        name = {'lokal': 'Eigener KI-Server', 'ionos': 'IONOS', 'stackit': 'STACKIT', 'noirdoc': 'noirdoc', 'openai': 'OpenAI'}[art]
    if len(name) > 40 or CONTROL.search(name) or '\n' in name:
        raise Fehler('Name: höchstens 40 Zeichen.')
    if any(a['name'].lower() == name.lower() and a['id'] != aid for a in ki['anbieter']):
        raise Fehler('Diesen Namen trägt schon ein anderer KI-Anbieter.')
    url = ''
    if art == 'lokal':
        url = str(d.get('url') or '').strip().rstrip('/')
        u = urllib.parse.urlsplit(url)
        try:
            ok = u.scheme in ('http', 'https') and bool(u.hostname) and not u.username and not u.query and not u.fragment and len(url) <= 200 and not CONTROL.search(url)
            _ = u.port      # ungültige Portangabe wirft ValueError
        except ValueError:
            ok = False
        if not ok or ' ' in url:
            raise Fehler('Adresse des KI-Servers wie http://192.0.2.20:11434/v1 eingeben.')
    neu = {'id': aid or secrets.token_hex(4), 'name': name, 'art': art, 'url': url,
           'modell': _modell(d.get('modell'), 'Modell für Texte', True), 'modell_ton': _modell(d.get('modell_ton'), 'Modell für Aufnahmen', False),
           'schluessel': (alt or {}).get('schluessel', ''), 'bestaetigt': (alt or {}).get('bestaetigt'), 'plaetze': plaetze(alt)}
    # Eigener Server nur zu den Praxiszeiten (Wunsch des Nutzers 17.12.2026): zeiten 'praxis', vorlauf = Minuten vor Praxisbeginn, wol = MAC zum Wecken.
    if art == 'lokal' and str(d.get('zeiten') or '') == 'praxis':
        try:
            v = int(str(d.get('vorlauf') if d.get('vorlauf') not in (None, '') else ki_zeiten.VORLAUF))
        except ValueError:
            v = -1
        if not 0 <= v <= ki_zeiten.VORLAUF_MAX:
            raise Fehler(f'Minuten vor Praxisbeginn: eine Zahl von 0 bis {ki_zeiten.VORLAUF_MAX}.')
        neu.update({'zeiten': 'praxis', 'vorlauf': v})
    # MAC zum Wecken auch bei „Immer“: Knopf „Einschalten“ der Rechner-Karte (Meldung des Nutzers 21.12.2026: ging beim Umschalten verloren)
    if art == 'lokal':
        try:
            mac = ki_zeiten.mac_normal(d.get('wol'))
        except ValueError as e:
            raise Fehler(str(e)) from None
        if mac:
            neu['wol'] = mac
    if art == 'lokal' and d.get('denken') is True:
        neu['denken'] = True        # Denkmodus an (gründlicher, etwa zehnmal langsamer), z. B. als zweiter Eintrag nur für Dokumente
    if d.get('plaetze') not in (None, ''):
        try:
            n = int(d['plaetze'])
        except (TypeError, ValueError):
            n = 0
        if not 1 <= n <= MAX_PLAETZE:
            raise Fehler(f'Gleichzeitige Anfragen: eine Zahl von 1 bis {MAX_PLAETZE}.')
        neu['plaetze'] = n
    eid = str(d.get('ersatz') or '')
    if eid:
        if eid == neu['id']:
            raise Fehler('Ein KI-Anbieter kann nicht sein eigener Ersatz sein.')
        if not any(a['id'] == eid for a in ki['anbieter']):
            raise Fehler('Den als Ersatz gewählten KI-Anbieter gibt es nicht mehr.')
        try:
            nach = int(d['ersatz_nach']) if d.get('ersatz_nach') not in (None, '') else ERSATZ_VORGABE
        except (TypeError, ValueError):
            nach = -1
        if nach not in ERSATZ_NACH:
            raise Fehler('Ersatz nehmen nach: bitte eine der angebotenen Zeiten wählen.')
        neu.update({'ersatz': eid, 'ersatz_nach': nach})
    if art == 'lokal' and url.startswith('http://') and extern(neu):
        raise Fehler('Server außerhalb des Praxisnetzes nur mit https.')
    s = re.sub(r'\s+', '', str(d.get('schluessel') or ''))      # beim Kopieren mitgenommene Umbrüche und Leerzeichen
    if s.lower().startswith('bearer') and len(s) > 6:
        s = s[6:]                                                  # „Bearer …“ mitkopiert
    if d.get('schluessel_entfernen') is True:
        neu['schluessel'] = ''
    elif s:
        if not SCHLUESSEL.match(s):
            raise Fehler('API-Schlüssel: 8 bis 4096 Zeichen, nur Buchstaben, Ziffern und - _ . + / =' if len(s) <= 4096 else
                         f'API-Schlüssel zu lang ({len(s)} Zeichen, höchstens 4096).')
        neu['schluessel'] = s
    if art in FEST and not neu['schluessel']:
        raise Fehler(f'Für {ARTEN[art]} bitte den API-Schlüssel eingeben.')
    meldung = 'KI-Anbieter gespeichert und an die Module verteilt.'
    if extern(neu):
        b = neu['bestaetigt'] if isinstance(neu['bestaetigt'], dict) else None
        if not b or b.get('ziel') != basis(neu):
            if d.get('datenschutz') is not True:
                raise Fehler('Externer KI-Dienst: Bitte zuerst die Datenschutz-Hinweise lesen und bestätigen (Auftragsverarbeitung, Rechtsgrundlage, Schweigepflicht).')
            wer = wer if isinstance(wer, dict) else {}
            neu['bestaetigt'] = {'von': str(wer.get('login') or '')[:60], 'name': str(wer.get('name') or wer.get('login') or '')[:80],
                                 'zeit': int(now or time.time()), 'ziel': basis(neu)}
            meldung = 'KI-Anbieter gespeichert. Ihre Bestätigung der Datenschutz-Hinweise ist mit Name und Zeit vermerkt.'
    else:
        neu['bestaetigt'] = None
    ki['anbieter'] = [neu if a['id'] == neu['id'] else a for a in ki['anbieter']] if alt else [*ki['anbieter'], neu]
    return ki, meldung


def anbieter_entfernen(ki: dict | None, aid: object) -> dict:
    ki = normal(ki)
    if not any(a['id'] == aid for a in ki['anbieter']):
        raise Fehler('Diesen KI-Anbieter gibt es nicht mehr.')
    ki['anbieter'] = [{k: v for k, v in a.items() if k not in ('ersatz', 'ersatz_nach')} if a.get('ersatz') == aid else a for a in ki['anbieter'] if a['id'] != aid]
    return ki


def vorrang_setzen(ki: dict | None, liste: object) -> dict:
    """Reihenfolge der Module (wer zuerst bedient wird). Unbekanntes fällt weg; Fehlendes kommt beim Abarbeiten hinten an."""
    ki = normal(ki)
    if not isinstance(liste, list) or len(liste) > 40:
        raise Fehler('Reihenfolge ungültig.')
    out = []
    for m in liste:
        if isinstance(m, str) and MID.match(m) and m not in out:
            out.append(m)
    ki['vorrang'] = out
    return ki


def reihenfolge(vorrang: list, module: list) -> list:
    """Module in der Reihenfolge, in der sie bedient werden: erst die eingestellten, dann Telefon, dann nach dem Namen."""
    rest = sorted((m for m in module if m not in vorrang), key=lambda m: (m != 'telefon', m))
    return [m for m in vorrang if m in module] + rest


def fuer_modul(ki: dict | None) -> list:
    """Was ein Modul über die Anbieter erfährt: nie Adresse oder Schlüssel."""
    alle = _anbieter(normal(ki))
    return [{'id': a['id'], 'name': a['name'], 'art': a['art'], 'extern': extern(a), 'modell': a.get('modell', ''), 'modell_ton': a.get('modell_ton', ''),
             'bereit': bestaetigt(a), 'plaetze': plaetze(a),
             'ersatz': {'id': e['id'], 'name': e['name'], 'extern': extern(e)} if (e := ersatz(alle, a)) else None} for a in normal(ki)['anbieter']]


def fuer_ansicht(ki: dict | None) -> dict:
    """Für die Seite der Basis: alles außer dem Schlüssel."""
    ki = normal(ki)
    return {'anbieter': [{**{k: a.get(k) for k in ('id', 'name', 'art', 'url', 'modell', 'modell_ton', 'bestaetigt')}, 'ziel': basis(a), 'extern': extern(a),
                          'zeiten': a.get('zeiten') or '', 'vorlauf': ki_zeiten.vorlauf(a), 'wol': a.get('wol') or '', 'denken': a.get('denken') is True,
                          'schluessel_gesetzt': bool(a.get('schluessel')), 'plaetze': plaetze(a),
                          'ersatz': a.get('ersatz') or '', 'ersatz_nach': ersatz_nach(a)} for a in ki['anbieter']], 'vorrang': ki['vorrang'],
            'rechner': ki['rechner']}


def fuer_dienst(ki: dict | None, module: list, zeiten: dict | None = None) -> dict:
    """Für den KI-Dienst; mit den Öffnungszeiten, wenn ein Anbieter nur zu Praxiszeiten läuft (ki_zeiten)."""
    ki = normal(ki)
    out = {'anbieter': ki['anbieter'], 'vorrang': ki['vorrang'], 'module': sorted(module), 'rechner': ki['rechner']}
    if any(a.get('zeiten') == 'praxis' for a in ki['anbieter']) and isinstance(zeiten, dict):
        out['zeiten'] = {k: zeiten.get(k) for k in ('woche', 'ereignisse', 'feiertage') if k in zeiten}
    return out


# ---- Anfragen an den Anbieter -----------------------------------------------------------------------------------
class _OhneUmleitung(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k):      # nie einer Umleitung folgen (Schlüssel im Kopf)
        return None


def _warten_kopf(wert: object) -> float | None:
    """Kopf „Retry-After“ in Sekunden (nur Zahlen; ein Datum nimmt kein KI-Dienst, den Praxisherz kennt)."""
    try:
        w = float(str(wert).strip())
    except (TypeError, ValueError):
        return None
    return w if 0 <= w <= 3600 else None


class _KeineVerbindung(OSError):
    """Der Verbindungsaufbau scheiterte: Rechner aus, Dienst nicht gestartet, Name unbekannt, Netz weg."""


class _Verbindung:
    """Trennt „keine Verbindung“ von „Verbindung beim Senden abgebrochen“ (urllib meldet beides gleich). Bricht der Server das Hochladen ab, hat er
    meist schon geantwortet, z. B. 413 „zu groß“ von einem Vorschaltserver: dann diese Antwort lesen."""

    def connect(self):
        try:
            super().connect()
        except OSError as e:
            raise _KeineVerbindung(str(e)) from e

    def request(self, *a, **k):
        try:
            super().request(*a, **k)
        except (BrokenPipeError, ConnectionResetError):
            pass


class _HttpVerbindung(_Verbindung, http.client.HTTPConnection):
    pass


class _HttpsVerbindung(_Verbindung, http.client.HTTPSConnection):
    pass


class _Http(urllib.request.HTTPHandler):
    def http_open(self, req):
        return self.do_open(_HttpVerbindung, req)


class _Https(urllib.request.HTTPSHandler):
    def https_open(self, req):
        return self.do_open(_HttpsVerbindung, req)


def _http(url: str, kopf: dict, koerper: bytes, zeit: int) -> tuple:
    """Liefert (HTTP-Status, Körper, Wartezeit aus „Retry-After“ oder None)."""
    req = urllib.request.Request(url, data=koerper, method='POST', headers={**kopf, 'User-Agent': AGENT, 'Accept': 'application/json'})
    try:
        with urllib.request.build_opener(_OhneUmleitung, _Http, _Https).open(req, timeout=zeit) as r:
            return r.status, r.read(MAX_ANTWORT + 1)[:MAX_ANTWORT], None
    except urllib.error.HTTPError as e:
        try:
            roh = e.read(MAX_ANTWORT)
        except (OSError, http.client.HTTPException):
            roh = b''
        return e.code, roh, _warten_kopf(e.headers.get('Retry-After') if e.headers else None)
    except urllib.error.URLError as e:
        if isinstance(e.reason, _KeineVerbindung):
            raise Weg(f'KI-Dienst nicht erreichbar: {str(e.reason)[:150]}') from None
        raise Weg(f'KI-Dienst nicht erreichbar: Übertragung abgebrochen ({str(e.reason)[:120]})', 'fehler', True) from None
    except (ValueError, http.client.InvalidURL) as e:
        raise Fehler(f'KI-Dienst nicht erreichbar: {str(e)[:150]}') from None
    except (OSError, http.client.HTTPException) as e:        # angenommen, aber keine (vollständige) Antwort
        raise Weg(f'KI-Dienst nicht erreichbar: {str(e)[:150] or type(e).__name__}', 'fehler', True) from None


def _fehlertext(d: object) -> str:
    """Fehlermeldung der Schnittstelle (Inhalte des Auftrags stehen dort nie)."""
    m = ''
    if isinstance(d, dict):
        f = d.get('error')
        m = f.get('message', '') if isinstance(f, dict) else f if isinstance(f, str) else ''
    return ': ' + re.sub(r'\s+', ' ', m)[:200] if isinstance(m, str) and m else '.'


def antwort_text(d: object) -> str:
    """Text einer Antwort von /v1/responses: Teile „output_text“ der Nachrichten in „output“."""
    if not isinstance(d, dict):
        return ''
    if isinstance(d.get('output_text'), str):
        return d['output_text']
    teile = []
    for o in d.get('output') or []:
        if isinstance(o, dict) and o.get('type') == 'message':
            teile += [c['text'] for c in o.get('content') or [] if isinstance(c, dict) and c.get('type') == 'output_text' and isinstance(c.get('text'), str)]
    return '\n'.join(teile)


def _json(roh: bytes) -> object:
    try:
        return json.loads(roh.decode('utf-8', 'replace'))
    except ValueError:
        return None


# Ausgelastet: 429 = eigene Grenze beim Anbieter (z. B. IONOS 5 Anfragen je Sekunde und Modell), 529 = Dienst überlastet.
# Dann so lange warten, wie der Anbieter in „Retry-After“ sagt, und erneut fragen – höchstens WIEDERHOLEN-mal und nie länger als
# WARTEN_MAX Sekunden insgesamt (bzw. ein Drittel der Frist eines eiligen Auftrags, damit ein Anrufer nicht zu lange wartet).
AUSGELASTET = (429, 529)
WIEDERHOLEN = 3
WARTEN_MAX = 20
_schlafen = time.sleep


def _rufen(http, url: str, kopf: dict, koerper: bytes, zeit: int) -> tuple[int, bytes]:
    gewartet, grenze = 0.0, min(WARTEN_MAX, zeit / 3)
    for versuch in range(WIEDERHOLEN + 1):
        r = http(url, kopf, koerper, zeit)
        code, roh = r[0], r[1]
        if code not in AUSGELASTET or versuch == WIEDERHOLEN:
            break
        warten = r[2] if len(r) > 2 and r[2] is not None else 1.0
        if gewartet + warten > grenze:
            break
        _schlafen(warten)
        gewartet += warten
    if code == 402:
        raise Weg('Das Guthaben beim KI-Dienst ist aufgebraucht (HTTP 402); die KI ist bis dahin beschäftigt.', 'beschaeftigt')
    if code in AUSGELASTET:
        raise Weg(f'Der KI-Dienst ist gerade ausgelastet und damit beschäftigt (HTTP {code}); bitte später erneut versuchen.', 'beschaeftigt',
                  warten=r[2] if len(r) > 2 and r[2] is not None else 0.0)
    if code in (401, 403):                 # Schlüssel abgelaufen, gesperrt oder falsch: trifft alle Aufträge, nicht nur diesen
        raise Weg(f'Der KI-Dienst lehnt den Zugang ab, bitte den API-Schlüssel prüfen (HTTP {code}){_fehlertext(_json(roh))}', 'fehler')
    if code >= 500 or code == 408:
        # 502, 503, 504: Der Dienst dahinter ist nicht da (z. B. Vorschaltserver an, KI aus). Alles andere kann auch am Auftrag liegen.
        raise Weg(f'Der KI-Dienst ist gestört (HTTP {code}){_fehlertext(_json(roh))}', 'fehler', code not in (502, 503, 504))
    return code, roh


def _kopf(a: dict) -> dict:
    return {'Authorization': 'Bearer ' + a['schluessel']} if a.get('schluessel') else {}


def _ton_datei(ton: bytes) -> tuple[str, str]:
    """Dateiname und Typ nach dem Anfang der Aufnahme: WAV (Telefon) oder was Browser aufnehmen (WebM, Ogg, MP4)."""
    if ton[:4] == b'\x1aE\xdf\xa3':
        return 'aufnahme.webm', 'audio/webm'
    if ton[:4] == b'OggS':
        return 'aufnahme.ogg', 'audio/ogg'
    if ton[4:8] == b'ftyp':
        return 'aufnahme.mp4', 'audio/mp4'
    return 'aufnahme.wav', 'audio/wav'


def sprecher_text(d: dict) -> str:
    """Abschnitte mit Sprecher ([{speaker, text}]) als Zeilen „[Sprecher 1] …“, nummeriert nach dem ersten Auftreten; '' ohne solche Angaben.
    Die Nummern gelten nur innerhalb dieser Aufnahme und sagen nicht, wer gesprochen hat."""
    nummern: dict[str, int] = {}
    zeilen: list[list[str]] = []
    abschnitte = d.get('segments')
    for s in abschnitte if isinstance(abschnitte, list) else []:
        if not isinstance(s, dict) or not isinstance(s.get('text'), str) or not s['text'].strip():
            continue
        wer = next((s[k] for k in ('speaker', 'speaker_id') if isinstance(s.get(k), (str, int)) and str(s[k]).strip()), None)
        marke = '[Sprecher unklar]' if wer is None else f'[Sprecher {nummern.setdefault(str(wer), len(nummern) + 1)}]'
        text = re.sub(r'\s+', ' ', s['text']).strip()
        if zeilen and zeilen[-1][0] == marke:
            zeilen[-1][1] += ' ' + text
        else:
            zeilen.append([marke, text])
    return '\n'.join(f'{m} {t}' for m, t in zeilen) if nummern else ''


def _formular(felder: dict, datei: str, name: str, typ: str, ton: bytes) -> tuple[dict, bytes]:
    """Formular mit der Aufnahme: (Kopf, Körper)."""
    grenze = '----praxisherz' + secrets.token_hex(12)
    teile = b''.join(f'--{grenze}\r\nContent-Disposition: form-data; name="{f}"\r\n\r\n{w}\r\n'.encode() for f, w in felder.items())
    teile += f'--{grenze}\r\nContent-Disposition: form-data; name="{datei}"; filename="{name}"\r\nContent-Type: {typ}\r\n\r\n'.encode()
    return {'Content-Type': 'multipart/form-data; boundary=' + grenze}, teile + ton + f'\r\n--{grenze}--\r\n'.encode()


def tabelle_lesen(t: str) -> list[dict]:
    """Antwort von /asr mit output_format=tsv: Zeilen „Anfang, Ende, Text, Sprecher“ nach einer Kopfzeile, durch Tabulator getrennt."""
    aus = []
    for zeile in t.split('\n')[1:]:
        f = zeile.split('\t')
        if len(f) >= 4 and f[2].strip():
            aus.append({'text': ' '.join(f[2:-1]), 'speaker': f[-1].strip()})
    return aus


def _ton_asr(http, a: dict, job: dict, modell: str, ton: bytes, zeit: int) -> dict | None:
    """Eigener Server mit WhisperX-Dienst: Er trennt Sprecher nur unter /asr, neben der Schnittstelle /v1. None = gibt es dort nicht oder abgelehnt.
    Vorher fragt eine leere Anfrage nach der Adresse (422 = da, es fehlt nur die Aufnahme), damit die Aufnahme nicht umsonst übertragen wird."""
    wurzel = basis(a)
    if a.get('art') != 'lokal' or not wurzel.endswith('/v1'):
        return None
    ziel = wurzel[:-3] + '/asr'
    try:
        if http(ziel, _kopf(a), b'', min(zeit, 10))[0] != 422:
            return None
    except Fehler:
        return None
    # Tabelle statt JSON: ohne die Zeiten jedes Wortes, sonst wäre die Antwort bei langen Gesprächen zu groß
    frage = urllib.parse.urlencode({'task': 'transcribe', 'language': job.get('sprache') or 'de', 'model': modell, 'diarize': 'true', 'output_format': 'tsv'})
    name, typ = _ton_datei(ton)
    kopf, koerper = _formular({}, 'audio_file', name, typ, ton)
    code, roh = _rufen(http, ziel + '?' + frage, {**_kopf(a), **kopf}, koerper, zeit)
    d = _json(roh)
    if code != 200 or not isinstance(d, dict) or not isinstance(d.get('tsv'), str):
        return None
    teile = tabelle_lesen(d['tsv'])
    return {'text': ' '.join(re.sub(r'\s+', ' ', x['text']).strip() for x in teile), 'segments': teile}


def _ton_fragen(http, a: dict, job: dict, modell: str, ton: bytes, zeit: int) -> tuple[int, object]:
    """Aufnahme an /audio/transcriptions. Mit „sprecher“ zuerst nach Sprechern getrennt; lehnt der Dienst das ab, am eigenen Server über /asr, sonst ohne."""
    name, typ = _ton_datei(ton)
    # chunking_strategy: OpenAI verlangt sie beim Modell mit Sprechertrennung
    formen = [{'response_format': 'diarized_json', 'chunking_strategy': 'auto'}] if job.get('sprecher') else []
    code, d = 0, None
    for form in [*formen, {'response_format': 'json'}]:
        kopf, koerper = _formular({'model': modell, 'language': job.get('sprache') or 'de', **form}, 'file', name, typ, ton)
        code, roh = _rufen(http, basis(a) + '/audio/transcriptions', {**_kopf(a), **kopf}, koerper, zeit)
        d = _json(roh)
        if code not in (400, 422):
            break
        if form in formen and (mit := _ton_asr(http, a, job, modell, ton, zeit)) is not None:
            return 200, mit
    return code, d


def fragen(a: dict, job: dict, ton: bytes | None = None, http=None, zeit: dict | None = None) -> str:
    """Eine Anfrage an den Anbieter; liefert den Text. OpenAI über /responses (store=false), alle anderen über /chat/completions."""
    http = http or _http
    frist = zeit or ZEIT        # eilige Aufträge haben eine kürzere Frist
    if job['art'] == 'ton':
        modell = job.get('modell') or a.get('modell_ton') or ''
        if not modell:
            raise Fehler('Für diesen KI-Anbieter ist kein Modell für Aufnahmen eingetragen (Einrichtung → Verbindungen → KI).')
        code, d = _ton_fragen(http, a, job, modell, ton or b'', frist['ton'])
        if code == 200 and job.get('sprecher') and isinstance(d, dict) and (t := sprecher_text(d)):
            return t
        if code != 200 or not isinstance(d, dict) or not isinstance(d.get('text'), str):
            raise Fehler(f'Umwandeln in Text fehlgeschlagen (HTTP {code}){_fehlertext(d)}')
        return d['text'].strip()
    modell = job.get('modell') or a.get('modell') or ''
    kopf = {**_kopf(a), 'Content-Type': 'application/json'}
    if a.get('art') == 'openai':
        body = {'model': modell, 'instructions': job['anweisung'], 'input': job['text'], 'store': False}
        if job.get('json'):
            # OpenAI nimmt die Vorgabe nur an, wenn das Wort „JSON“ im Text der Anfrage steht – die Anweisung allein zählt dafür nicht.
            body['input'] = JSON_HINWEIS + '\n\n' + job['text']
            body['text'] = {'format': {'type': 'json_object'}}
        code, roh = _rufen(http, basis(a) + '/responses', kopf, json.dumps(body, ensure_ascii=False).encode(), frist['text'])
        if code == 400 and job.get('json'):     # Vorgabe abgelehnt: noch einmal ohne, die Anweisung verlangt das JSON-Objekt ohnehin
            del body['text']
            code, roh = _rufen(http, basis(a) + '/responses', kopf, json.dumps(body, ensure_ascii=False).encode(), frist['text'])
        d = _json(roh)
        t = antwort_text(d)
    else:
        body = {'model': modell, 'messages': [{'role': 'system', 'content': job['anweisung']}, {'role': 'user', 'content': job['text']}]}
        if job.get('json'):
            body['response_format'] = {'type': 'json_object'}
            body['temperature'] = 0
        if a.get('art') == 'lokal' and a.get('denken') is not True:
            # Eigener Server ohne „Denkmodus“: Gemma 4 unter Ollama dachte sonst vor jeder Antwort nach – 747 statt 28 Wörter, 18 statt 0,8 s
            # (Messung des Nutzers 19.12.2026). Zusammenfassen und Erfassen brauchen das nicht, das Gespräch am Telefon verträgt es nicht.
            body['reasoning_effort'] = 'none'
        code, roh = _rufen(http, basis(a) + '/chat/completions', kopf, json.dumps(body, ensure_ascii=False).encode(), frist['text'])
        if code == 400 and 'reasoning_effort' in body:     # Server kennt die Angabe nicht: noch einmal ohne
            del body['reasoning_effort']
            code, roh = _rufen(http, basis(a) + '/chat/completions', kopf, json.dumps(body, ensure_ascii=False).encode(), frist['text'])
        if code == 400 and job.get('json'):     # manche Server kennen die Vorgabe „JSON“ nicht: noch einmal ohne
            del body['response_format']
            code, roh = _rufen(http, basis(a) + '/chat/completions', kopf, json.dumps(body, ensure_ascii=False).encode(), frist['text'])
        d = _json(roh)
        try:
            t = d['choices'][0]['message']['content']
        except (KeyError, IndexError, TypeError):
            t = ''
    if code != 200 or not isinstance(t, str) or not t.strip():
        raise Fehler(f'Die KI hat nicht geantwortet (HTTP {code}){_fehlertext(d)}')
    return t.strip()


def pruefen_anbieter(a: dict | None, http=None, zeit: dict | None = None, art: str = '') -> str:
    """„Verbindung prüfen“: eine winzige Anfrage ohne Praxisdaten. art = text oder ton prüft nur das, woran es zuletzt lag."""
    if not a:
        raise Fehler('Diesen KI-Anbieter gibt es nicht mehr.')
    if extern(a) and not isinstance(a.get('bestaetigt'), dict):
        raise Fehler('Die Datenschutz-Hinweise für diesen Anbieter sind noch nicht bestätigt.')

    def ton() -> str:
        start = time.time()
        fragen(a, {'art': 'ton'}, ton=stille(), http=http, zeit={**ZEIT, **(zeit or {})})
        return f'{a["name"]} wandelt Aufnahmen in Text um (Modell {a["modell_ton"]}, {time.time() - start:.1f} s).'

    if art == 'ton' and a.get('modell_ton'):
        return ton()
    start = time.time()
    try:
        fragen(a, {'art': 'text', 'anweisung': 'Antworten Sie nur mit dem Wort: bereit', 'text': 'Test der Verbindung.'}, http=http, zeit=zeit)
    except Fehler as erster:
        # Ein reiner Sprache-zu-Text-Dienst kann die Text-Frage nicht beantworten: HTTP 404/422 oder, wenn er sie an ein Textmodell weiterreicht,
        # das er nicht erreicht, HTTP 500 (Meldung des Nutzers 24.12.2026: Kachel dauerhaft „Fehler“, obwohl Aufnahmen gingen). Dann zählt die Ton-Probe.
        if not a.get('modell_ton') or art == 'text' or (isinstance(erster, Weg) and erster.grund != 'fehler'):
            raise
        try:
            return ton() + ' Texte beantwortet dieser Dienst nicht.'
        except Fehler:
            raise erster from None      # auch die Ton-Probe scheitert: Es gilt die Meldung der Text-Frage
    return f'{a["name"]} antwortet (Modell {a.get("modell", "")}, {time.time() - start:.1f} s).'


def stille(sekunden: float = 0.5) -> bytes:
    """Eine kurze stille Aufnahme (WAV, 16 kHz, mono) für die Ton-Probe von „Verbindung prüfen“."""
    daten = b'\x00\x00' * int(16000 * sekunden)
    return (b'RIFF' + (36 + len(daten)).to_bytes(4, 'little') + b'WAVEfmt ' + (16).to_bytes(4, 'little') + (1).to_bytes(2, 'little')
            + (1).to_bytes(2, 'little') + (16000).to_bytes(4, 'little') + (32000).to_bytes(4, 'little') + (2).to_bytes(2, 'little')
            + (16).to_bytes(2, 'little') + b'data' + len(daten).to_bytes(4, 'little') + daten)


# ---- Dienst: Aufträge der Module --------------------------------------------------------------------------------
def _ersatz_angabe(x: object) -> dict | bool | None:
    """Angabe „ersatz“ im Auftrag: None = keine, False = nicht erlaubt (auch bei allem, was sich nicht lesen lässt)."""
    if x is None:
        return None
    if not isinstance(x, dict) or not isinstance(x.get('anbieter'), str) or not ID.match(x['anbieter']):
        return False
    modell = x.get('modell') or ''
    return {'anbieter': x['anbieter'], 'extern': x.get('extern') is True, 'modell': modell if isinstance(modell, str) and MODELL.match(modell) else ''}


def auftrag_pruefen(job: object) -> dict:
    if not isinstance(job, dict):
        raise Fehler('Auftrag ungültig.')
    art = job.get('art')
    aid = job.get('anbieter')
    if not isinstance(aid, str) or not ID.match(aid):
        raise Fehler('KI-Anbieter fehlt.')
    modell = job.get('modell') or ''
    if not isinstance(modell, str) or (modell and not MODELL.match(modell)):
        raise Fehler('Modell ungültig.')
    if art == 'ton':
        sprache = job.get('sprache') or 'de'
        if not isinstance(sprache, str) or not re.fullmatch(r'[a-z]{2}', sprache):
            raise Fehler('Sprache ungültig.')
        return {'art': 'ton', 'anbieter': aid, 'modell': modell, 'sprache': sprache, 'sprecher': job.get('sprecher') is True, 'ersatz': _ersatz_angabe(job.get('ersatz'))}
    if art == 'text':
        anweisung, text = job.get('anweisung'), job.get('text')
        if not isinstance(anweisung, str) or not anweisung.strip() or len(anweisung) > MAX_ANWEISUNG or CONTROL.search(anweisung):
            raise Fehler('Anweisung fehlt oder ist zu lang.')
        if not isinstance(text, str) or not text.strip() or len(text) > MAX_TEXT:
            raise Fehler('Text fehlt oder ist zu lang.')
        return {'art': 'text', 'anbieter': aid, 'modell': modell, 'anweisung': anweisung, 'text': CONTROL.sub(' ', text), 'json': job.get('json') is True,
                'ersatz': _ersatz_angabe(job.get('ersatz'))}
    raise Fehler('Art muss „text“ oder „ton“ sein.')


def _schreiben(path: Path, data: dict, mode: int) -> None:
    tmp = path.with_name('.' + path.name + '.neu')
    fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, mode)
    with os.fdopen(fd, 'w', encoding='utf-8') as f:
        f.write(json.dumps(data, ensure_ascii=False) + '\n')
    os.chmod(tmp, mode)
    os.replace(tmp, path)


def _lesen(path: Path, grenze: int) -> bytes:
    raw = dateien.lesen(path, grenze)
    if len(raw) > grenze:
        raise Fehler('Auftrag zu groß.')
    return raw


def _ergebnis(ordner: Path, name: str, stand: str, text: str = '', meldung: str = '', dauer: float = 0.0) -> None:
    # 0644 genügt: In den Ordner (2770) kommen nur das Modul und dieser Dienst.
    antwort = {'stand': stand, 'text': text, 'meldung': meldung[:300], 'zeit': int(time.time()), 'dauer': round(dauer, 1)}
    dateien.schreiben(ordner, f'{name}.ergebnis', (json.dumps(antwort, ensure_ascii=False) + '\n').encode('utf-8'), 0o644)


def _weg(ordner: Path, name: str) -> None:
    for endung in ('.json', '.ton', '.vor'):
        (ordner / (name + endung)).unlink(missing_ok=True)


def _fertig(ordner: Path, name: str, stand: str, text: str = '', meldung: str = '', dauer: float = 0.0) -> None:
    """Ergebnis schreiben und Auftrag entfernen – entfernt wird immer, damit eine Anfrage (z. B. bei voller Platte) nie endlos wiederholt wird.
    Hat das Modul den Auftrag inzwischen zurückgezogen, entsteht kein Ergebnis (es enthielte Inhalte, die niemand mehr abholt)."""
    if not (ordner / f'{name}.json').exists():
        _weg(ordner, name)
        return
    try:
        _ergebnis(ordner, name, stand, text, meldung, dauer)
    finally:
        _weg(ordner, name)


def _zaehler() -> dict:
    try:
        d = json.loads((STATE / 'zaehler.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        d = {}
    stunde = int(time.time() // 3600)
    return d if isinstance(d, dict) and d.get('stunde') == stunde else {'stunde': stunde, 'anzahl': {}}


def _stand() -> dict:
    try:
        d = json.loads((STATE / 'stand.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return {}
    return {k: v for k, v in d.items() if isinstance(v, dict)} if isinstance(d, dict) else {}


def stand_merken(aid: str, ok: bool, meldung: str = '', now: float | None = None, art: str = '', grund: str = 'fehler') -> None:
    """Zustand je Anbieter für die Basis (ohne Inhalte): ok, Meldung, seit wann es scheitert, wobei (text | ton) und warum. Die Zeit bleibt auf
    etwa eine Minute genau: Die Basis zeigt immer das neueste Ergebnis, ob aus den Aufträgen oder aus „Verbindung prüfen“."""
    now = int(now or time.time())
    d = _stand()
    alt = d.get(aid) or {}
    neu = {'ok': True, 'meldung': '', 'seit': 0, 'zeit': now} if ok else \
        {'ok': False, 'meldung': meldung[:300], 'seit': int(alt.get('seit') or now) if alt.get('ok') is False else now, 'zeit': now, 'art': art, 'grund': grund}
    if {k: v for k, v in alt.items() if k != 'zeit'} == {k: v for k, v in neu.items() if k != 'zeit'} and 0 <= now - int(alt.get('zeit') or 0) < 60:
        return
    d[aid] = neu
    _schreiben(STATE / 'stand.json', d, 0o644)


def stand_vergessen(aid: str) -> None:
    """Der Rechner ist planmäßig aus: „nicht erreichbar“ ist dann kein Fehler mehr."""
    d = _stand()
    if d.pop(aid, None) is not None:
        _schreiben(STATE / 'stand.json', d, 0o644)


def wartend(cfg: dict) -> list:
    """Alle Aufträge in der Reihenfolge, in der sie bedient werden: [(modul, ordner, name, alter)]. Eilige (Name „eil-…“) zuerst, dann nach
    dem Rang der Module; innerhalb eines Moduls erst, worauf jemand am Bildschirm wartet, dann die ältesten."""
    module = [m for m in cfg.get('module', []) if isinstance(m, str) and MID.match(m)]
    out = []
    now = time.time()
    for rang, mid in enumerate(reihenfolge(cfg.get('vorrang', []), module)):
        ordner = SPOOL / mid
        if not ordner.is_dir() or ordner.is_symlink():
            continue
        try:
            namen = set(os.listdir(ordner))
        except OSError:
            continue
        for datei in namen:
            name = datei[:-5]
            if not datei.endswith('.json') or not JOB.match(name):
                continue
            try:
                st = (ordner / datei).lstat()
                if stat.S_ISLNK(st.st_mode) or stat.S_ISDIR(st.st_mode):
                    continue
                spaeter = WARTE.match(name) is not None and f'{name}.vor' not in namen
                out.append((not name.startswith(EIL), rang, spaeter, st.st_mtime, mid, ordner, name))
            except OSError:
                pass
    return [(mid, ordner, name, now - zeit) for _, _, _, zeit, mid, ordner, name in sorted(out, key=lambda x: (*x[:4], x[6]))]


def aufraeumen(cfg: dict, now: float | None = None) -> None:
    now = now or time.time()
    for mid in cfg.get('module', []):
        ordner = SPOOL / str(mid)
        if not MID.match(str(mid)) or not ordner.is_dir() or ordner.is_symlink():
            continue
        for p in [*ordner.glob('*.ergebnis'), *ordner.glob('*.ton'), *ordner.glob('*.vor'), *ordner.glob('.*.neu')]:
            try:
                if p.is_symlink() or p.stat().st_mtime >= now - ERGEBNIS_ALTER:
                    continue
                if p.suffix in ('.ton', '.vor') and (ordner / (p.stem + '.json')).exists():
                    continue
                p.unlink()
            except OSError:
                pass


def _konfig() -> dict | None:
    try:
        cfg = json.loads(CONFIG.read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return None
    return cfg if isinstance(cfg, dict) else None


def _grenze(cfg: dict) -> int:
    g = cfg.get('grenze')
    return g if isinstance(g, int) and g > 0 else 0


def _anbieter(cfg: dict) -> dict:
    return {a['id']: a for a in cfg.get('anbieter', []) if isinstance(a, dict) and 'id' in a}


def _zaehlen(mid: str, eilig: bool, hoechstens: int = GRENZE) -> bool:
    """Auftrag zählen; False, wenn das Modul in dieser Stunde schon zu viele gestellt hat. Eilige zählen für sich."""
    kennung, grenze = (mid + '!', EIL_GRENZE) if eilig else (mid, hoechstens)
    with _SPERRE:
        z = _zaehler()
        if z['anzahl'].get(kennung, 0) >= grenze:
            return False
        z['anzahl'][kennung] = z['anzahl'].get(kennung, 0) + 1
        _schreiben(STATE / 'zaehler.json', z, 0o600)
    return True


def _im_monat(m: str) -> int:
    try:
        d = json.loads((STATE / 'monat.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        d = {}
    return int(d.get('anzahl') or 0) if isinstance(d, dict) and d.get('monat') == m else 0


def monat_voll(grenze: int, now: float | None = None) -> bool:
    return grenze > 0 and _im_monat(grenzen_mod.monat(now)) >= grenze


def monat_zaehlen(grenze: int, now: float | None = None) -> bool:
    """KI-Anfrage im Monat zählen (STATE/monat.json, 0644, nur die Zahl; der Nachrichten-Dienst liest sie für die Warn-E-Mail).
    False, wenn die Monatsgrenze erreicht ist (0 = ohne Grenze)."""
    m = grenzen_mod.monat(now)
    with _SPERRE:
        n = _im_monat(m)
        if grenze > 0 and n >= grenze:
            return False
        _schreiben(STATE / 'monat.json', {'monat': m, 'anzahl': n + 1}, 0o644)
    return True


def _zurueckbuchen(mid: str, monat: str) -> None:
    """Eine Anfrage, die der Anbieter nie angenommen hat, aus Stunden- und Monatszähler nehmen (sonst verbrauchte eine lange Störung die Grenze)."""
    with _SPERRE:
        z = _zaehler()
        if z['anzahl'].get(mid, 0) > 0:
            z['anzahl'][mid] -= 1
            _schreiben(STATE / 'zaehler.json', z, 0o600)
        n = _im_monat(monat)
        if n > 0:
            _schreiben(STATE / 'monat.json', {'monat': monat, 'anzahl': n - 1}, 0o644)


class Schlange:
    """Gedächtnis des Dienstes für wartende Aufträge.

    Anbieter: War einer nicht erreichbar oder ausgelastet, ruhen seine wartenden Aufträge SPERRE Sekunden, bei anhaltender Störung länger
    (SPERRE_FOLGE); danach geht genau einer als Versuch hinaus. Klappt er, laufen alle weiter. Ob ein eigener Server an ist, prüft vorher ein
    kurzer Verbindungsversuch (ERREICHBAR).
    Auftrag: Scheitert er, obwohl der Anbieter da ist, pausiert er selbst immer länger (ANLAUF_PAUSE), damit andere drankommen – immer, auch bei
    429 oder 503. Gegen ihn gezählt wird das nur, wenn der Anbieter seit seinem letzten Anlauf einen anderen Auftrag derselben Art erledigt hat;
    nach ANLAEUFE endet er als Fehler. Ein Ausfall des Dienstes kostet also keine Aufträge. Bleibt er ohne Antwort (Zeitablauf) und ist kein
    anderer zum Vergleich da, ist nach ANLAEUFE_ALLEIN Schluss. War der Anbieter gar nicht da, gibt es weder Pause noch Anlauf.
    Die Anläufe stehen in STATE/anlaeufe.json (0600, ohne Inhalte): n = gezählt, z = ohne Antwort, v = alle, ab = Pause bis, t = letzter,
    lief = in Arbeit, bei = Anbieter des letzten Anlaufs (die Pause gilt nur für ihn), ohne = der Ersatz lehnt den Auftrag ab (k = Prüfwert
    seiner Einstellungen, bis = dann darf er es wieder versuchen).
    Steht „lief“ beim Start noch da, ist der Dienst dabei abgestürzt: auch das zählt.
    Ein ordentliches Beenden nimmt es zurück."""

    def __init__(self):
        self.schloss = threading.RLock()
        self.gestoert: dict = {}      # Anbieter → {'bis', 'seit', 'grund': aus|schlaeft|beschaeftigt|fehler}
        self.modul: dict = {}         # Modul → Zeit, bis zu der seine wartenden Aufträge ruhen (Stundengrenze)
        self.monat = 0.0              # bis dahin ruht alles (Monatsgrenze; danach wird neu nachgesehen)
        self.ausfall: dict = {}       # Anbieter → seit wann er ausgefallen ist (aus oder gestört; ausgelastet und planmäßig aus zählen nicht)
        self.ersatz: dict = {}        # Hauptanbieter → {'id', 'seit'}: Sein Ersatz arbeitet
        self.erfolge: dict = {}       # (Anbieter, Art) → wann zuletzt ein Auftrag gelang
        self.beendet = False
        self._anlaeufe: dict | None = None

    @property
    def anlaeufe(self) -> dict:
        if self._anlaeufe is None:
            try:
                d = json.loads((STATE / 'anlaeufe.json').read_text(encoding='utf-8'))
            except (OSError, ValueError):
                d = {}
            self._anlaeufe = {k: v for k, v in d.items() if isinstance(v, dict) and isinstance(v.get('n'), int) and isinstance(v.get('ab'), (int, float))} \
                if isinstance(d, dict) else {}
            abgebrochen = [x for x in self._anlaeufe.values() if x.pop('lief', False)]
            for x in abgebrochen:
                x['n'] += 1
                self._pause(x, time.time())
            if abgebrochen:
                self._merken()
        return self._anlaeufe

    @staticmethod
    def _pause(x: dict, now: float) -> None:
        x['v'] = x.get('v', 0) + 1
        x['ab'] = now + ANLAUF_PAUSE[min(x['v'], len(ANLAUF_PAUSE)) - 1]
        x['t'] = now

    def _merken(self) -> None:
        _schreiben(STATE / 'anlaeufe.json', self.anlaeufe, 0o600)

    def frei(self, mid: str, name: str, aid: str, now: float) -> bool:
        with self.schloss:
            return max(self.monat, self.modul.get(mid, 0.0), self.gestoert.get(aid, {}).get('bis', 0.0), self._eigene_pause(mid, name, aid)) <= now

    def _eigene_pause(self, mid: str, name: str, aid: str) -> float:
        x = self.anlaeufe.get(f'{mid}/{name}', {})
        return x.get('ab', 0.0) if x.get('bei', aid) == aid else 0.0

    def pausiert(self, aid: str, now: float) -> bool:
        with self.schloss:
            return self.gestoert.get(aid, {}).get('bis', 0.0) > now

    def abgelehnt(self, mid: str, name: str, e: dict, now: float) -> bool:
        """Hat der Ersatz diesen Auftrag schon abgelehnt? Gilt nicht mehr, wenn er seither geändert wurde."""
        with self.schloss:
            x = self.anlaeufe.get(f'{mid}/{name}', {}).get('ohne')
            return isinstance(x, dict) and x.get('bis', 0) > now and x.get('k') == _fassung(e)

    def ausweichen(self, mid: str, name: str, aid: str, e: dict, nach: int, sofort: bool, now: float, versuch: bool) -> bool:
        """Soll der Auftrag jetzt an den Ersatz e? sofort = jemand wartet darauf; dann zählt auch „ausgelastet“. Sonst erst, wenn der Ausfall so
        viele Minuten dauert wie eingestellt. Ist die Pause des Hauptanbieters um, sieht zuerst ein Auftrag dort nach (versuch = läuft schon).
        Ist auch der Ersatz gestört, bleibt es beim Hauptanbieter."""
        with self.schloss:
            s = self.gestoert.get(aid)
            if not s or s['grund'] == 'schlaeft' or self.pausiert(e['id'], now) or self.abgelehnt(mid, name, e, now):
                return False
            if s['bis'] <= now and not versuch and self._eigene_pause(mid, name, aid) <= now:
                return False
            return sofort or (aid in self.ausfall and now - self.ausfall[aid] >= nach * 60)

    def ohne_ersatz(self, mid: str, name: str, e: dict, now: float) -> None:
        """Der Ersatz lehnt diesen Auftrag ab: Er wartet erst einmal nur noch auf den Hauptanbieter."""
        with self.schloss:
            x = self.anlaeufe.setdefault(f'{mid}/{name}', {'n': 0, 'ab': 0.0})
            x.pop('lief', None)
            x['ohne'] = {'k': _fassung(e), 'bis': now + OHNE_ERSATZ}
            self._merken()

    def neu(self, mid: str, name: str) -> bool:
        """Noch kein Anlauf dieses Auftrags gescheitert?"""
        with self.schloss:
            return not self.anlaeufe.get(f'{mid}/{name}', {}).get('v')

    def aufgewacht(self, a: dict, zeiten: dict | None, now: float) -> None:
        """Die Praxiszeit hat begonnen: Die Pause aus der Nacht gilt nicht mehr."""
        with self.schloss:
            if self.gestoert.get(a['id'], {}).get('grund') == 'schlaeft' and ki_zeiten.wach(a, zeiten, now):
                del self.gestoert[a['id']]

    def merken(self) -> dict:
        """Laufende Ausfälle für den nächsten Start des Dienstes (ohne Inhalte, steht in STATE/schlange.json)."""
        with self.schloss:
            return {aid: {'seit': int(seit), 'grund': self.gestoert[aid]['grund'] if aid in self.gestoert else ''} for aid, seit in self.ausfall.items()}

    def erinnern(self, now: float) -> None:
        """Nach einem Neustart: Der Beginn einer Störung gilt weiter, damit die eingestellte Zeit bis zum Ersatz nicht von vorn beginnt."""
        try:
            d = json.loads((STATE / 'schlange.json').read_text(encoding='utf-8'))
        except (OSError, ValueError):
            return
        if not isinstance(d, dict) or not isinstance(d.get('zeit'), int) or not 0 <= now - d['zeit'] <= ERINNERN:
            return
        with self.schloss:
            for aid, x in (d.get('ausfall') if isinstance(d.get('ausfall'), dict) else {}).items():
                if not ID.match(aid) or not isinstance(x, dict) or not isinstance(x.get('seit'), int):
                    continue
                self.ausfall[aid] = float(x['seit'])
                if x.get('grund') in ('aus', 'fehler'):
                    self.gestoert[aid] = {'bis': now, 'seit': float(x['seit']), 'grund': x['grund'], 'n': 1}
                    e = (d.get('ersatz') if isinstance(d.get('ersatz'), dict) else {}).get(aid)
                    if isinstance(e, dict) and isinstance(e.get('id'), str) and isinstance(e.get('seit'), int):
                        self.ersatz[aid] = {'id': e['id'], 'seit': e['seit']}

    def ausgefallen(self, aid: str, now: float, ja: bool = True) -> None:
        with self.schloss:
            if ja:
                self.ausfall.setdefault(aid, now)
            else:
                self.ausfall.pop(aid, None)

    def eingesprungen(self, aid: str, eid: str, now: float) -> None:
        with self.schloss:
            if aid in self.gestoert and self.ersatz.get(aid, {}).get('id') != eid:
                self.ersatz[aid] = {'id': eid, 'seit': int(now)}

    def stoerung(self, aid: str, grund: str, now: float, warten: float = 0.0) -> None:
        with self.schloss:
            self.ausgefallen(aid, now, grund in ('aus', 'fehler'))
            x = self.gestoert.get(aid, {'bis': 0.0, 'seit': now, 'n': 0})
            n = x['n']
            if now >= x['bis']:              # mehrere Anfragen, die zugleich scheitern, sind eine Störung
                n = n + 1 if now < x['bis'] + SPERRE_NEU else 1
            pause = SPERRE * SPERRE_FOLGE[min(n, len(SPERRE_FOLGE)) - 1]
            self.gestoert[aid] = {'bis': max(x['bis'], now + max(pause, warten)), 'seit': x['seit'], 'grund': grund, 'n': n}

    def da(self, aid: str) -> None:
        with self.schloss:
            for d in (self.gestoert, self.ausfall, self.ersatz):
                d.pop(aid, None)

    def gelungen(self, aid: str, art: str, now: float) -> None:
        with self.schloss:
            self.da(aid)
            self.erfolge[(aid, art)] = now

    def beginnt(self, mid: str, name: str, aid: str = '') -> None:
        with self.schloss:
            x = self.anlaeufe.setdefault(f'{mid}/{name}', {'n': 0, 'ab': 0.0})
            if aid:
                x['bei'] = aid
            if not self.beendet:
                x['lief'] = True
                self._merken()

    def zurueck(self, mid: str, name: str) -> None:
        """Der Anlauf zählt nicht (Anbieter war gar nicht da)."""
        with self.schloss:
            x = self.anlaeufe.get(f'{mid}/{name}')
            if x and x.pop('lief', False):
                self._merken()

    def beenden(self) -> None:
        """Der Dienst wird ordentlich beendet: Was gerade läuft, läuft beim nächsten Start einfach noch einmal."""
        with self.schloss:
            self.beendet = True
            if [x for x in self.anlaeufe.values() if x.pop('lief', False)]:
                self._merken()

    def erschoepft(self, mid: str, name: str) -> bool:
        with self.schloss:
            x = self.anlaeufe.get(f'{mid}/{name}', {})
            return x.get('n', 0) >= ANLAEUFE or x.get('z', 0) >= ANLAEUFE_ALLEIN

    def gescheitert(self, mid: str, name: str, now: float, wer: tuple | None = None, ohne_antwort: bool = False) -> bool:
        """Pause bis zum nächsten Anlauf setzen; True = zu oft gescheitert. wer = (Anbieter, Art): Nur wenn dort seit dem letzten Anlauf ein
        anderer gelang, liegt es am Auftrag. Ohne wer (Fehler im Dienst selbst) zählt es immer."""
        with self.schloss:
            x = self.anlaeufe.setdefault(f'{mid}/{name}', {'n': 0, 'ab': 0.0})
            x.pop('lief', None)
            if wer is None or 0 < x.get('t', 0) <= self.erfolge.get(wer, 0):
                x['n'] += 1
            if ohne_antwort:
                x['z'] = x.get('z', 0) + 1
            self._pause(x, now)
            self._merken()
            return self.erschoepft(mid, name)

    def fertig(self, mid: str, name: str) -> None:
        with self.schloss:
            if self.anlaeufe.pop(f'{mid}/{name}', None) is not None:
                self._merken()

    def nur(self, da: set) -> None:
        """Einträge zu Aufträgen vergessen, die es nicht mehr gibt."""
        with self.schloss:
            weg = [k for k in self.anlaeufe if k not in da]
            for k in weg:
                del self.anlaeufe[k]
            if weg:
                self._merken()


SCHLANGE = Schlange()
ERREICHBAR = ki_rechner.erreichbar


def _an(a: dict) -> bool:
    """Eigener Server: nimmt er Verbindungen an? Externe Dienste zeigen es erst bei der Anfrage."""
    return a.get('art') != 'lokal' or ERREICHBAR(*ki_rechner.host_port(a))


def verfallen(a: dict, zeiten: dict | None, alter: float, now: float) -> bool:
    """Hat ein wartender Auftrag die Höchstwartezeit hinter sich? Ganze Tage, an denen der Server planmäßig aus ist, zählen nicht mit."""
    tage = alter / 86400
    if tage <= WARTE_TAGE or tage > WARTE_HOECHSTENS:
        return tage > WARTE_TAGE
    zu = 0
    if ki_zeiten.zeitgebunden(a, zeiten):
        von, bis = (datetime.fromtimestamp(t, ki_zeiten.ZONE).date() for t in (now - alter, now))
        zu = sum(1 for i in range((bis - von).days + 1) if ki_zeiten.fenster(a, zeiten, von + timedelta(days=i)) is None)
    return tage > WARTE_TAGE + zu


def _wartender(a: dict, mid: str, ordner: Path, name: str, job: dict, ton: bytes | None, alter: float, frage, grenze: int, zeiten: dict | None, now: float,
               haupt: dict, frist: dict) -> None:
    """Einen Auftrag bearbeiten, der warten darf: Ist die KI nicht da oder eine Grenze erreicht, bleibt er einfach liegen. a = wer ihn bekommt
    (haupt oder dessen Ersatz), frist = so lange hat er dafür Zeit."""
    aid = a['id']
    if verfallen(haupt, zeiten, alter, now):
        SCHLANGE.fertig(mid, name)
        _fertig(ordner, name, 'fehler', meldung=grenzen_mod.voll_text('ki', grenze) if monat_voll(grenze, now)
                else f'Die KI war mehr als {WARTE_TAGE} Tage nicht verfügbar; der Auftrag wurde verworfen.')
        log(f'{mid}: {job["art"]} nach langem Warten verworfen.')
        return
    if SCHLANGE.erschoepft(mid, name):         # z. B. ist der Dienst mehrfach daran abgestürzt: gar nicht erst wieder anfangen
        SCHLANGE.fertig(mid, name)
        _fertig(ordner, name, 'fehler', meldung='Der KI-Dienst ist an diesem Auftrag mehrfach gescheitert.')
        log(f'{mid}: {job["art"]} nach mehreren Anläufen beendet.')
        return
    if not _an(a):
        # Außerhalb der Praxiszeiten ist „aus“ richtig: keine Störung melden und nicht wecken. Ist der Rechner trotzdem an, läuft die Schlange.
        wach = ki_zeiten.wach(a, zeiten, now)
        SCHLANGE.stoerung(aid, 'aus' if wach else 'schlaeft', now)
        if wach:
            with _SPERRE:
                stand_merken(aid, False, 'KI-Server nicht erreichbar (ausgeschaltet?). Aufträge warten.', art=job['art'], grund='aus')
            WECKER.melden(aid, False)
        return
    if monat_voll(grenze, now):
        SCHLANGE.monat = now + SPERRE
        return
    if not _zaehlen(mid, False, WARTE_GRENZE):
        SCHLANGE.modul[mid] = now + SPERRE
        return
    monat = grenzen_mod.monat(None)
    monat_zaehlen(grenze)
    SCHLANGE.beginnt(mid, name, aid)
    start = time.time()
    fertig, text, meldung = False, '', ''
    try:
        text = frage(a, job, ton, frist)
        fertig = True
    except Weg as e:
        ende = now + time.time() - start
        grund, zaehlt = e.grund, e.zaehlt
        eigener = a.get('art') == 'lokal'
        if eigener and grund != 'beschaeftigt':
            if not _an(a):                     # aus oder während der Anfrage ausgeschaltet
                grund, zaehlt = 'aus', False
            elif grund == 'aus':               # der Rechner ist an, nur dieser Versuch kam nicht an: andere vorlassen
                grund = 'fehler'
        SCHLANGE.stoerung(aid, grund, ende, e.warten)
        with _SPERRE:
            stand_merken(aid, False, str(e), art=job['art'], grund=grund)
        WECKER.melden(aid, False)
        if not zaehlt:
            _zurueckbuchen(mid, monat)
        if grund == 'aus':
            SCHLANGE.zurueck(mid, name)
        if grund == 'aus' or not SCHLANGE.gescheitert(mid, name, ende, (aid, job['art']), zaehlt):
            einzelheit(f'{mid}: {job["art"]} über {aid} wartet weiter ({grund}).')
            return
        meldung = str(e)
    except Fehler as e:                    # der Anbieter hat geantwortet und lehnt ab: Warten hilft nicht
        SCHLANGE.da(aid)
        with _SPERRE:
            stand_merken(aid, False, str(e), art=job['art'])
        if a is not haupt:                 # nur der Ersatz lehnt ab (z. B. falsches Modell): weiter auf den Hauptanbieter warten
            SCHLANGE.ohne_ersatz(mid, name, a, now)
            log(f'{mid}: {job["art"]} vom Ersatz {aid} abgelehnt, wartet weiter.')
            return
        meldung = str(e)
    dauer = time.time() - start
    SCHLANGE.fertig(mid, name)
    if fertig:
        SCHLANGE.gelungen(aid, job['art'], now + dauer)
        if a is not haupt:
            SCHLANGE.eingesprungen(haupt['id'], aid, now + dauer)
        with _SPERRE:
            stand_merken(aid, True)
        WECKER.melden(aid, True)
    _fertig(ordner, name, 'fertig' if fertig else 'fehler', text=text, meldung=meldung, dauer=dauer)
    (einzelheit if fertig else log)(f'{mid}: {job["art"]} über {aid} {"fertig" if fertig else "fehlgeschlagen"} ({dauer:.1f} s).')


def _einer(anbieter: dict, mid: str, ordner: Path, name: str, alter: float, http=None, grenze: int = 0, zeiten: dict | None = None, now: float | None = None,
           ziel: str = '', umbuchen=None) -> None:
    """Einen Auftrag bearbeiten. Unerwartete Fehler beenden ihn (wartende nach mehreren Anläufen), damit er nie ohne Pause wiederholt wird."""
    try:
        _bearbeiten(anbieter, mid, ordner, name, alter, http, grenze, zeiten, now, ziel, umbuchen)
    except Exception as e:  # noqa: BLE001
        log(f'{mid}: unerwarteter Fehler ({type(e).__name__}).')
        if WARTE.match(name) and not SCHLANGE.gescheitert(mid, name, now or time.time()):
            return
        SCHLANGE.fertig(mid, name)
        _fertig(ordner, name, 'fehler', meldung='Der KI-Dienst konnte den Auftrag nicht bearbeiten.')


def _bearbeiten(anbieter: dict, mid: str, ordner: Path, name: str, alter: float, http=None, grenze: int = 0, zeiten: dict | None = None, now: float | None = None,
                ziel: str = '', umbuchen=None) -> None:
    """Einen Auftrag bearbeiten: prüfen, den Anbieter fragen, Ergebnis schreiben, Auftrag löschen. ziel = Kennung dessen, der ihn bekommen soll (der
    Ersatz nur, wenn der Auftrag ihn wirklich erlaubt); umbuchen(Ersatz, Sekunden) = dort einen freien Platz belegen."""
    eilig = name.startswith(EIL)
    try:
        job = auftrag_pruefen(json.loads(_lesen(ordner / f'{name}.json', MAX_AUFTRAG).decode('utf-8')))
        ton = _lesen(ordner / f'{name}.ton', MAX_TON) if job['art'] == 'ton' else None
        if job['art'] == 'ton' and not ton:
            raise Fehler('Aufnahme fehlt.')
    except FileNotFoundError:
        if not (ordner / f'{name}.json').exists():      # das Modul hat den Auftrag zurückgezogen
            (ordner / f'{name}.ton').unlink(missing_ok=True)
            return
        _fertig(ordner, name, 'fehler', meldung='Aufnahme fehlt.')
        return
    except (Fehler, OSError, ValueError) as e:
        _fertig(ordner, name, 'fehler', meldung=str(e) if isinstance(e, Fehler) else 'Auftrag unlesbar.')
        log(f'{mid}: Auftrag abgelehnt.')
        return
    a = anbieter.get(job['anbieter'])
    e = ersatz_fuer(anbieter, a, job, zeiten, now or time.time()) if a else None
    if ziel and ziel != job['anbieter'] and (e is None or ziel != e['id']):
        return              # die Lage hat sich seit der Auswahl geändert (z. B. Praxisende): beim nächsten Nachsehen neu entscheiden
    if not a:
        grund = 'Den gewählten KI-Anbieter gibt es nicht mehr (Einrichtung → Verbindungen → KI).'
    elif extern(a) and not isinstance(a.get('bestaetigt'), dict):
        grund = 'Die Datenschutz-Hinweise für diesen KI-Anbieter sind noch nicht bestätigt (Einrichtung → Verbindungen → KI).'
    elif WARTE.match(name):
        an = e if e and ziel == e['id'] else a
        kurz = an is a and wartet_jemand(ordner, name) and SCHLANGE.neu(mid, name) and _knapp(a, e, now or time.time())
        _wartender(an, mid, ordner, name, {**job, 'modell': ersatz_modell(e, job)} if an is e else job, ton, alter,
                   lambda a, job, ton, zeit: fragen(a, job, ton, http=http, zeit=zeit), grenze, zeiten, now or time.time(), a, HAUPT if kurz else WARTE_ZEIT)
        return
    elif not ki_zeiten.wach(a, zeiten, now or time.time()):
        grund = ki_zeiten.schlaf_text(a, zeiten, now or time.time())     # enthält „beschäftigt“: die Module versuchen es später erneut
    elif alter > (EIL_ALTER if eilig else MAX_ALTER):
        grund = 'Der KI-Dienst war zu lange beschäftigt; bitte später erneut versuchen.'
    elif not _zaehlen(mid, eilig):
        grund = 'Zu viele KI-Anfragen in kurzer Zeit; bitte später erneut versuchen.'
    elif not monat_zaehlen(grenze):
        grund = grenzen_mod.voll_text('ki', grenze)
    else:
        grund = ''
    if grund:
        _fertig(ordner, name, 'fehler', meldung=grund)
        log(f'{mid}: {job["art"]} nicht bearbeitet.')
        return
    start = time.time()
    art = job['art']
    frist = (EIL_ZEIT if eilig else ZEIT)[art]
    an, dann = (e, a) if e and ziel == e['id'] else (a, e)        # wer zuerst gefragt wird und wer danach, falls es nicht klappt
    rest = frist
    try:
        while True:
            try:
                if e and not _an(an):          # nicht erst die ganze Frist auf einen ausgeschalteten Rechner warten
                    raise Weg('KI-Server nicht erreichbar (ausgeschaltet?).')
                if an is a and dann and _knapp(a, e, time.time()):
                    rest = min(rest, (EIL_HAUPT if eilig else HAUPT)[art])
                text = fragen(an, job if an is a else {**job, 'modell': ersatz_modell(e, job)}, ton, http=http, zeit={art: rest})
                break
            except Fehler as x:
                # Jemand wartet darauf: gleich zum anderen, wenn die Zeit reicht, der Auftrag noch gebraucht wird und dort ein Platz frei ist.
                # Lehnt der Hauptanbieter inhaltlich ab, ist Schluss; scheitert der Ersatz, bleibt immer noch der Hauptanbieter.
                rest = frist - (time.time() - start)
                if dann is None or (an is a and not isinstance(x, Weg)) or rest < ERSATZ_REST or not (ordner / f'{name}.json').exists():
                    raise
                if dann is e:                  # Einstellungen neu lesen: Vielleicht gibt es den Ersatz oder seine Bestätigung nicht mehr
                    cfg = _konfig() or {}
                    alle = _anbieter(cfg)
                    neu = ersatz_fuer(alle, alle[a['id']], job, cfg.get('zeiten'), time.time()) if a['id'] in alle else None
                    if neu is None or neu['id'] != e['id']:
                        raise
                    dann = e = neu
                _scheitern(an, x, art)
                if umbuchen and not umbuchen(dann['id'], plaetze(dann), min(rest - ERSATZ_REST, ERSATZ_PLATZ)):
                    raise
                if getattr(x, 'zaehlt', True) and not monat_zaehlen(grenze):      # die erste Anfrage war angenommen, dies ist eine zweite
                    raise Weg(grenzen_mod.voll_text('ki', grenze), 'grenze') from None
                an, dann, rest = dann, None, max(ERSATZ_REST, frist - (time.time() - start))
    except Fehler as x:
        dauer = time.time() - start
        if not (isinstance(x, Weg) and x.grund == 'grenze'):
            _scheitern(an, x, art)
        _fertig(ordner, name, 'fehler', meldung=str(x), dauer=dauer)
        log(f'{mid}: {job["art"]} über {an["id"]} fehlgeschlagen ({dauer:.1f} s).')
        return
    dauer = time.time() - start
    with _SPERRE:
        stand_merken(an['id'], True)
    WECKER.melden(an['id'], True)
    SCHLANGE.gelungen(an['id'], job['art'], time.time())
    if an is e:
        SCHLANGE.eingesprungen(a['id'], e['id'], time.time())
    _fertig(ordner, name, 'fertig', text=text, dauer=dauer)
    einzelheit(f'{mid}: {job["art"]} über {an["id"]} fertig ({dauer:.1f} s).')


def _knapp(a: dict, e: dict | None, now: float) -> bool:
    """Bekommt der Hauptanbieter nur einen Teil der Zeit, damit noch etwas für den Ersatz bleibt? Nicht, wenn der gerade selbst gestört ist."""
    return e is not None and a.get('denken') is not True and not SCHLANGE.pausiert(e['id'], now)


def _scheitern(a: dict, e: Fehler, art: str = '') -> None:
    """Fehlschlag eines Anbieters vermerken; ist er nicht da, ruhen auch seine wartenden Aufträge."""
    with _SPERRE:
        stand_merken(a['id'], False, str(e), art=art, grund=e.grund if isinstance(e, Weg) else 'fehler')
    WECKER.melden(a['id'], False)
    if isinstance(e, Weg):
        SCHLANGE.stoerung(a['id'], e.grund, time.time(), e.warten)


def waehlen(anbieter: dict, mid: str, ordner: Path, name: str, k: dict, zeiten: dict | None, now: float, versuch: bool = False) -> str:
    """Wer diesen Auftrag jetzt bekommen soll: der gewählte Anbieter oder bei dessen Ausfall der Ersatz (Kennung). k = kopf() des Auftrags,
    versuch = Bei dem gestörten Hauptanbieter läuft schon ein Auftrag."""
    a = anbieter.get(k['anbieter'])
    e = ersatz_fuer(anbieter, a, k, zeiten, now) if a else None
    if e is None:
        return k['anbieter']
    return e['id'] if SCHLANGE.ausweichen(mid, name, a['id'], e, ersatz_nach(a), wartet_jemand(ordner, name), now, versuch) else a['id']


def abarbeiten(hoechstens: int = 1, http=None) -> int:
    """Die nächsten Aufträge nacheinander bearbeiten (Eilige, dann Reihenfolge der Module, dann Alter). Liefert, wie viele bearbeitet wurden.
    Der Dienst selbst nutzt den Verteiler (mehrere Anfragen gleichzeitig, je Anbieter begrenzt)."""
    cfg = _konfig()
    if cfg is None:
        return 0
    STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    anbieter = _anbieter(cfg)
    for a in anbieter.values():
        SCHLANGE.aufgewacht(a, cfg.get('zeiten'), time.time())
    n = 0
    for mid, ordner, name, alter in wartend(cfg):
        if n >= hoechstens:
            break
        ziel = waehlen(anbieter, mid, ordner, name, kopf(ordner, name), cfg.get('zeiten'), time.time())
        if WARTE.match(name) and not SCHLANGE.frei(mid, name, ziel, time.time()):
            continue
        n += 1
        _einer(anbieter, mid, ordner, name, alter, http, _grenze(cfg), cfg.get('zeiten'), ziel=ziel)
    return n


def kopf(ordner: Path, name: str) -> dict:
    """Anbieter, Art und Angabe zum Ersatz aus einem Auftrag (anbieter '' = unlesbar)."""
    try:
        d = json.loads(_lesen(ordner / f'{name}.json', MAX_AUFTRAG).decode('utf-8'))
    except (Fehler, OSError, ValueError):
        d = None
    d = d if isinstance(d, dict) else {}
    return {'anbieter': d['anbieter'] if isinstance(d.get('anbieter'), str) else '', 'art': d.get('art'), 'ersatz': _ersatz_angabe(d.get('ersatz'))}


def kennung(ordner: Path, name: str) -> str:
    """Kennung des gewählten Anbieters aus einem Auftrag ('' = unlesbar)."""
    return kopf(ordner, name)['anbieter']


def geht_vor(anbieter: dict, mid: str, aid: str) -> bool:
    """Auftrag eines Moduls aus VORN an einen eigenen Rechner in der Praxis? Bei externen Diensten gilt die eingestellte Reihenfolge."""
    a = anbieter.get(aid)
    return mid in VORN and a is not None and a.get('art') == 'lokal' and not extern(a)


class Verteiler:
    """Startet wartende Aufträge, je Anbieter höchstens so viele gleichzeitig wie eingestellt („plaetze“). Die Reihenfolge bleibt:
    Eilige zuerst, am eigenen Rechner dann VORN, dann nach Modul und Alter. Was schon läuft, wird nie abgebrochen.
    Kurz nach einem eiligen Auftrag (ein Gespräch läuft) bleibt bei dem Anbieter ein Platz für den nächsten eiligen frei, nach einem aus
    VORN ebenso für den nächsten aus VORN – bei nur einem Platz warten die übrigen Aufträge so lange."""

    def __init__(self, http=None):
        self.http = http
        self.laufend: dict = {}       # (modul, name) → (Kennung des Anbieters, Thread)
        self.kennung: dict = {}       # (modul, name) → Kennung des gewählten Anbieters (aus dem Auftrag gelesen)
        self.kopf: dict = {}          # (modul, name) → kopf()
        self.schloss = threading.RLock()      # Plätze vergeben: der Dienst beim Starten, ein laufender Auftrag beim Wechsel zum Ersatz
        self.eil_zuletzt: dict = {}   # Kennung → Zeit des letzten eiligen Auftrags
        self.rechner: dict = {}       # Kennung → Adresse des eigenen Rechners (zwei Anbieter können derselbe sein: einer für Ton, einer für Text)
        self.vorn_zuletzt: dict = {}  # Adresse → wann dort zuletzt ein Auftrag aus VORN lief
        self.ohne_platz: dict = {}    # (modul, name) → seit wann der Auftrag auf einen freien Platz beim Hauptanbieter wartet

    def _kopf(self, ordner: Path, mid: str, name: str) -> dict:
        k = (mid, name)
        if k not in self.kopf:
            self.kopf[k] = kopf(ordner, name)
            self.kennung[k] = self.kopf[k]['anbieter']
        return self.kopf[k]

    def frei(self, aid: str, zahl: int, eilig: bool, now: float, vorn: bool = False) -> bool:
        halten = not eilig and (now - self.eil_zuletzt.get(aid, 0) < EIL_RESERVE or (not vorn and self.haelt_vorn(aid, now)))
        return zahl - self.belegt(aid) - (1 if halten else 0) >= 1

    def haelt_vorn(self, aid: str, now: float) -> bool:
        """Bleibt an diesem Rechner ein Platz für den nächsten Auftrag aus VORN frei? Nicht, solange einer davon hier schon läuft: Er macht seinen Platz selbst frei."""
        return now - self.vorn_zuletzt.get(self.rechner.get(aid, ''), 0) < VORN_RESERVE and not any(a == aid and k[0] in VORN for k, (a, _) in self.laufend.items())

    def _vorn_merken(self, anbieter: dict, now: float) -> None:
        self.rechner = {aid: ki_rechner.host_port(a)[0] for aid, a in anbieter.items() if a.get('art') == 'lokal'}
        for (mid, _), (aid, _t) in self.laufend.items():
            if geht_vor(anbieter, mid, aid):
                self.vorn_zuletzt[self.rechner[aid]] = now

    def umbuchen(self, k: tuple, aid: str, zahl: int, sekunden: float) -> bool:
        """Ein laufender Auftrag wechselt zum Ersatz: dort einen Platz belegen, höchstens so lange darauf warten."""
        eilig = k[1].startswith(EIL)
        ende = time.monotonic() + sekunden
        while True:
            with self.schloss:
                if self.frei(aid, zahl, eilig, time.time(), k[0] in VORN):
                    self.laufend[k] = (aid, threading.current_thread())
                    if eilig:
                        self.eil_zuletzt[aid] = time.time()
                    return True
            if time.monotonic() >= ende:
                return False
            time.sleep(TAKT)

    def belegt(self, aid: str) -> int:
        return sum(1 for a, _ in self.laufend.values() if a == aid)

    def besetzt_ersatz(self, anbieter: dict, mid: str, ordner: Path, name: str, x: dict, zeiten: dict | None, now: float) -> str:
        """Alle Plätze beim Hauptanbieter sind belegt (vielleicht hängt er gerade): Wartet jemand schon länger als GEDULD, springt der Ersatz ein,
        wenn dort etwas frei ist; bei bekannter Störung sofort. Liefert dessen Kennung oder ''."""
        seit = self.ohne_platz.setdefault((mid, name), now)
        eilig = name.startswith(EIL)
        a = anbieter[x['anbieter']]
        if not wartet_jemand(ordner, name) or (a['id'] not in SCHLANGE.gestoert and now - seit < GEDULD[eilig]):
            return ''
        e = ersatz_fuer(anbieter, a, x, zeiten, now)
        if e is None or SCHLANGE.pausiert(e['id'], now) or SCHLANGE.abgelehnt(mid, name, e, now):
            return ''
        return e['id'] if self.frei(e['id'], plaetze(e), eilig, now, mid in VORN) else ''

    def schritt(self, now: float | None = None) -> int:
        """Einmal nachsehen und starten, was Platz hat. Liefert, wie viele Aufträge gestartet wurden."""
        with self.schloss:
            return self._schritt(now or time.time())

    def _schritt(self, now: float) -> int:
        vorher = self.laufend
        cfg = _konfig()
        if cfg is None:
            self.laufend = {k: v for k, v in vorher.items() if v[1].is_alive()}
            return 0
        STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
        anbieter = _anbieter(cfg)
        self._vorn_merken(anbieter, now)      # auch, was seit dem letzten Mal fertig wurde
        self.laufend = {k: v for k, v in vorher.items() if v[1].is_alive()}
        liste = wartend(cfg)
        liste.sort(key=lambda z: 0 if z[2].startswith(EIL) else 1 if z[0] in VORN and geht_vor(anbieter, z[0], self._kopf(z[1], z[0], z[2])['anbieter']) else 2)
        da = {(mid, name) for mid, _, name, _ in liste}
        self.kennung = {k: v for k, v in self.kennung.items() if k in da}
        self.kopf = {k: v for k, v in self.kopf.items() if k in da}
        self.ohne_platz = {k: v for k, v in self.ohne_platz.items() if k in da and k not in self.laufend}
        for a in anbieter.values():
            SCHLANGE.aufgewacht(a, cfg.get('zeiten'), now)
        SCHLANGE.nur({f'{mid}/{name}' for mid, name in da})
        n = 0
        for mid, ordner, name, alter in liste:
            k = (mid, name)
            if k in self.laufend:
                continue
            x = self._kopf(ordner, mid, name)
            aid = waehlen(anbieter, mid, ordner, name, x, cfg.get('zeiten'), now, self.belegt(x['anbieter']) > 0)
            eilig = name.startswith(EIL)
            a = anbieter.get(aid)
            if a is not None and not (eilig and alter > EIL_ALTER):      # Unbekanntes und Überfälliges gleich ablehnen lassen
                if not self.frei(aid, plaetze(a), eilig, now, mid in VORN):
                    aid = self.besetzt_ersatz(anbieter, mid, ordner, name, x, cfg.get('zeiten'), now) if aid == x['anbieter'] else ''
                    if not aid:
                        continue
                if WARTE.match(name) and (not SCHLANGE.frei(mid, name, aid, now) or (aid in SCHLANGE.gestoert and self.belegt(aid))):
                    continue       # ruht noch, oder nach einer Störung läuft schon ein Versuch
            if eilig and a is not None:
                self.eil_zuletzt[aid] = now
            if geht_vor(anbieter, mid, aid):
                self.vorn_zuletzt[self.rechner[aid]] = now      # gleich, damit im selben Durchgang niemand den Platz für den Entwurf nimmt
            t = threading.Thread(target=_einer, args=(anbieter, mid, ordner, name, alter, self.http, _grenze(cfg), cfg.get('zeiten')), daemon=True,
                                 kwargs={'ziel': aid, 'umbuchen': lambda e, zahl, sekunden, k=k: self.umbuchen(k, e, zahl, sekunden)})
            self.laufend[k] = (aid, t)
            t.start()
            n += 1
        return n

    def warten(self, sekunden: float = 30) -> None:
        """Auf alle laufenden Anfragen warten (Tests, Beenden)."""
        ende = time.time() + sekunden
        for _, t in list(self.laufend.values()):
            t.join(max(0.0, ende - time.time()))
        self.laufend = {k: v for k, v in self.laufend.items() if v[1].is_alive()}


WECKER = ki_zeiten.Wecker()


def _grund(a: dict, module: set, zeiten: dict | None, voll: bool, an: bool, now: float) -> dict:
    """Warum die Aufträge eines Anbieters warten: aus | schlaeft (mit „ab“) | grenze | stunde | fehler | beschaeftigt."""
    if not an:
        if ki_zeiten.wach(a, zeiten, now):
            return {'grund': 'aus', 'ab': 0}
        start = ki_zeiten.naechster_start(a, zeiten, now)
        return {'grund': 'schlaeft', 'ab': int(start.timestamp()) if start else 0}
    s = SCHLANGE.gestoert.get(a['id'])
    grund = s['grund'] if s else 'grenze' if voll else 'stunde' if module and all(SCHLANGE.modul.get(m, 0.0) > now for m in module) else 'beschaeftigt'
    return {'grund': grund, 'ab': 0}


STAND_ALTER = 240                 # Sekunden: Unverändertes höchstens so selten neu schreiben (Module und Basis glauben einem Stand 600 s lang)
GEMERKT: dict = {}                # Datei → (Inhalt ohne Zeit, wann geschrieben)


def _unveraendert(ziel: Path, inhalt: dict, now: float) -> bool:
    """Steht genau das schon dort und ist noch frisch? Sonst merken, dass es jetzt geschrieben wird."""
    alt = GEMERKT.get(ziel)
    if alt and alt[0] == inhalt and 0 <= now - alt[1] < STAND_ALTER and ziel.is_file():
        return True
    GEMERKT[ziel] = (json.loads(json.dumps(inhalt)), now)
    return False


def schlange_schritt(v: Verteiler, cfg: dict, now: float) -> tuple[dict, dict]:
    """Stand der Schlange schreiben, ohne Inhalte: STATE/schlange.json für die Basis ({Anbieter: {n, seit, grund, ab}}) und je Modul
    schlange.stand in dessen Ausgang ({Anbieter: {grund, ab, seit, ersatz}}; das Modul sagt damit, wann die KI weitermacht; seit = Beginn eines
    Ausfalls oder 0, ersatz = Kennung des Ersatzes, der jetzt einspringen kann, oder ''). Für die Basis zusätzlich, welcher Ersatz arbeitet.
    Liefert (alle wartenden je Anbieter, die davon, die den KI-Rechner nach Praxisende noch wach halten)."""
    anbieter = _anbieter(cfg)
    zeiten = cfg.get('zeiten')
    voll = monat_voll(_grenze(cfg), now)
    alle: dict = {}
    wach: dict = {}
    stand: dict = {}
    module: dict = {}
    an = {aid: _an(a) for aid, a in anbieter.items()}
    for aid, da in an.items():
        if not da:                           # eigener Rechner aus: zu den Praxiszeiten ein Ausfall, auch wenn noch kein Auftrag daran gescheitert ist
            SCHLANGE.ausgefallen(aid, now, ki_zeiten.wach(anbieter[aid], zeiten, now))
        elif aid not in SCHLANGE.gestoert:
            SCHLANGE.ausgefallen(aid, now, False)
        if da and SCHLANGE.gestoert.get(aid, {}).get('grund') in ('aus', 'schlaeft') and anbieter[aid].get('art') == 'lokal':
            SCHLANGE.da(aid)                 # wieder an: gleich weitermachen
    for mid, ordner, name, alter in wartend(cfg):
        aid = v.kennung.get((mid, name)) or kennung(ordner, name)
        alle[aid] = alle.get(aid, 0) + 1
        warte = WARTE.match(name) is not None
        # Was heute ohnehin nicht mehr geht (Anbieter länger gestört, Monatsgrenze, Auftrag scheitert immer wieder), hält den Rechner nicht an.
        s = SCHLANGE.gestoert.get(aid)
        if not warte or not (voll or (s and now - s['seit'] > WACH_ALTER) or SCHLANGE.anlaeufe.get(f'{mid}/{name}', {}).get('v', 0) >= 3):
            wach[aid] = wach.get(aid, 0) + 1
        if warte and aid in anbieter:
            x = stand.setdefault(aid, {'n': 0, 'seit': int(now)})
            x['n'] += 1
            x['seit'] = min(x['seit'], int(now - alter))
            module.setdefault(aid, set()).add(mid)
    for aid, x in stand.items():
        x.update(_grund(anbieter[aid], module[aid], zeiten, voll, an[aid], now))
    arbeitet = {aid: x for aid, x in dict(SCHLANGE.ersatz).items() if aid in anbieter and (e := ersatz(anbieter, anbieter[aid])) and e['id'] == x['id']
                and an[e['id']] and e['id'] not in SCHLANGE.ausfall}      # ist er selbst ausgefallen, arbeitet er nicht
    gesamt = {'anbieter': stand, 'ersatz': arbeitet, 'ausfall': SCHLANGE.merken()}
    if not _unveraendert(STATE / 'schlange.json', gesamt, now):
        _schreiben(STATE / 'schlange.json', {'zeit': int(now), **gesamt}, 0o644)

    def springt_ein(a: dict) -> str:
        e = ersatz(anbieter, a)
        if not e or voll or not bestaetigt(e) or not an[e['id']] or e['id'] in SCHLANGE.ausfall:
            return ''
        return e['id'] if ki_zeiten.wach(a, zeiten, now) and ki_zeiten.wach(e, zeiten, now) else ''

    mehr = {aid: {'seit': int(SCHLANGE.ausfall.get(aid, 0)), 'ersatz': springt_ein(a),
                  'ersatz_ab': int(SCHLANGE.ausfall[aid]) + 60 * ersatz_nach(a) if aid in SCHLANGE.ausfall else 0} for aid, a in anbieter.items()}
    for mid in cfg.get('module', []):
        ordner = SPOOL / str(mid)
        if not MID.match(str(mid)) or not ordner.is_dir() or ordner.is_symlink():
            continue
        # Auch ohne wartende Aufträge: Ein Knopf im Browser soll gleich sagen können, dass der Rechner aus ist, statt darauf zu warten.
        d = {aid: {**_grund(a, {str(mid)}, zeiten, voll, an[aid], now), **mehr[aid]} for aid, a in anbieter.items()}
        if _unveraendert(ordner / 'schlange.stand', d, now):
            continue
        try:
            dateien.schreiben(ordner, 'schlange.stand', json.dumps({'zeit': int(now), 'anbieter': d}).encode('utf-8'), 0o644)
        except OSError as e:
            GEMERKT.pop(ordner / 'schlange.stand', None)
            log(f'{mid}: Stand der Schlange nicht geschrieben ({e.strerror or e}).')
    return alle, wach


def rechner_schritt(v: Verteiler, steuerung: ki_rechner.Steuerung, cfg: dict, now: float) -> dict:
    """Schlange melden, KI-Rechner wecken, solange etwas auf sie wartet, bzw. nach Praxisende ausschalten."""
    alle, wach = schlange_schritt(v, cfg, now)
    anbieter = _anbieter(cfg)
    vertretung = {e['id'] for aid in alle if aid in SCHLANGE.ausfall and aid in anbieter and (e := ersatz(anbieter, anbieter[aid]))}
    # auch wecken, wen gerade sein Ersatz vertritt, und den Ersatz, auf den die Aufträge jetzt warten
    WECKER.schritt(cfg.get('anbieter') or [], cfg.get('zeiten'), now, log, {*alle, *SCHLANGE.ersatz, *vertretung}, steuerung.ruhe(cfg))
    laufend = {a for a, t in list(v.laufend.values()) if t.is_alive()}
    return steuerung.schritt(cfg, alle, laufend, now, log, wach)


NAECHSTE: dict = {}               # (Anbieter, Prüfwert seiner Einstellungen) → wann wieder nachgefragt wird, ob sein Fehler noch besteht


VERSUCHE: dict = {}               # (Anbieter, Prüfwert) → wie oft in Folge vergeblich nachgefragt wurde
_GELESEN: dict = {}               # Ergebnisse von „Verbindung prüfen“, nur nach einer Änderung der Datei neu gelesen


def _pruefungen() -> dict:
    try:
        st = PRUEFUNGEN.stat()
        marke = (st.st_ino, st.st_mtime_ns, st.st_size)
        if _GELESEN.get('marke') != marke:
            t = json.loads(PRUEFUNGEN.read_text(encoding='utf-8')).get('tests')
            _GELESEN.update(marke=marke, tests=t if isinstance(t, dict) else {})
        return _GELESEN['tests']
    except (OSError, ValueError, AttributeError):
        return {}


def _pruefung_offen(aid: str, seit: float) -> bool:
    """Ist „Verbindung prüfen“ nach dem letzten Ergebnis der Aufträge gescheitert? Dann sieht der Dienst auch danach (sonst bliebe die Meldung stehen,
    bis jemand noch einmal prüft oder ein Auftrag kommt)."""
    try:
        t = _pruefungen()['ki:' + aid]
        return t.get('ok') is False and float(t.get('zeit') or 0) > seit
    except (ValueError, KeyError, TypeError, AttributeError):
        return False


def nachsehen(v: Verteiler, cfg: dict, now: float) -> None:
    """Geht ein gestörter Anbieter wieder? Kommt gerade kein Auftrag, der es zeigen würde, fragt der Dienst selbst (winzige Anfrage ohne Praxisdaten
    wie „Verbindung prüfen“, zählt nicht im Monat): nach einem Ausfall am Ende der Pause, nach jedem anderen Fehler (z. B. falsches Modell) nach einer
    Minute und dann alle NACHPRUEFEN Sekunden. Sonst gälte ein einzelner Fehlschlag bis zum nächsten Auftrag, und die Basis zeigte weiter „Fehler“."""
    stand = _stand()
    for aid, a in _anbieter(cfg).items():
        x = stand.get(aid) or {}
        offen = x.get('ok') is False
        if not ki_zeiten.wach(a, cfg.get('zeiten'), now):
            if offen and x.get('grund') != 'fehler':
                with _SPERRE:
                    stand_vergessen(aid)
            continue
        s = SCHLANGE.gestoert.get(aid)
        k = (aid, _fassung(a))
        if s and aid in SCHLANGE.ausfall:
            if now < s['bis'] + NACHSEHEN:
                continue
        elif now < NAECHSTE.get(k, int(x.get('zeit') or 0) + SPERRE if offen else 0) or not (offen or _pruefung_offen(aid, float(x.get('zeit') or 0))):
            continue
        if v.belegt(aid) or not _an(a):
            continue
        # Bleibt es dabei, wird immer seltener gefragt (10, 20, 40 Minuten, dann stündlich): schont Server und Netz und kostet beim externen Anbieter kaum etwas.
        VERSUCHE[k] = n = VERSUCHE.get(k, -1) + 1
        NAECHSTE[k] = now + min(NACHPRUEFEN * 2 ** min(n, 6), 3600)
        art = str(x.get('art') or '')
        try:
            pruefen_anbieter(a, v.http, {'text': EIL_ZEIT['text']}, art)
        except Weg as e:
            _scheitern(a, e, art)
            continue
        except Fehler as e:                # er antwortet, nur nicht wie gewünscht: kein Ausfall, aber der Fehler besteht
            SCHLANGE.da(aid)
            if offen:
                with _SPERRE:
                    stand_merken(aid, False, str(e), art=art)
            continue
        NAECHSTE.pop(k, None)
        VERSUCHE.pop(k, None)
        SCHLANGE.da(aid)
        with _SPERRE:
            stand_merken(aid, True)
        WECKER.melden(aid, True)
        log(f'{aid} antwortet wieder.')


def _im_hintergrund(v: Verteiler, steuerung: ki_rechner.Steuerung, cfg: dict, now: float) -> None:
    try:
        nachsehen(v, cfg, now)
        rechner_schritt(v, steuerung, cfg, now)
    except (OSError, ValueError, RuntimeError) as e:
        log(f'Fehler beim Prüfen der KI-Rechner: {type(e).__name__}')


def dienst() -> None:
    """Dauerlauf: mehrmals in der Sekunde nachsehen (eilige Aufträge aus Gesprächen sollen nicht warten)."""
    zuletzt = geweckt = 0.0
    nebenher: threading.Thread | None = None      # Schlange melden, wecken, ausschalten: wartet auf ausgeschaltete Rechner, das darf ein Gespräch nicht aufhalten
    v = Verteiler()
    SCHLANGE.erinnern(time.time())
    steuerung = ki_rechner.Steuerung(STATE, SPOOL / '_rechner')
    ende = threading.Event()
    signal.signal(signal.SIGTERM, lambda *_: ende.set())       # Neustart des Dienstes oder Servers: die Schleife endet ordentlich
    while not ende.is_set():
        try:
            v.schritt()
            ende.wait(TAKT)
            if time.time() - geweckt > 30 and not (nebenher and nebenher.is_alive()):        # KI-Server, die nur zu Praxiszeiten laufen, rechtzeitig wecken
                geweckt = time.time()
                cfg = _konfig()
                if cfg is not None:
                    nebenher = threading.Thread(target=_im_hintergrund, args=(v, steuerung, cfg, geweckt), daemon=True)
                    nebenher.start()
            if (SPOOL / '_rechner' / 'befehl.json').exists():      # Knopf „Einschalten“/„Herunterfahren“ auf der Seite der Basis
                cfg = _konfig()
                if cfg is not None:
                    steuerung.befehl(cfg, time.time(), log)
            if time.time() - zuletzt > 600:
                zuletzt = time.time()
                cfg = _konfig()
                if cfg is not None:
                    aufraeumen(cfg)
        except OSError as e:       # z. B. Ordner eines gerade entfernten Moduls
            log(f'Fehler im Lauf: {e.strerror or e}')
            ende.wait(5)
    SCHLANGE.beenden()

