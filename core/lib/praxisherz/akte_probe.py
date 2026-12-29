"""„Akte probelesen“ (Einrichtung → T2med, nur Admin): die eAkte eines Testpatienten einmal lesen und nur ihren Aufbau ansehen.

Zweck: Die Anleitung von T2med sagt nicht, ob der Medikationsplan und die Impfungen in der gelesenen Akte stehen und wie. Erst danach
wird entschieden, ob Praxisherz sie verwendet. Grundlage (gelesen am 24.12.2026): fhir.t2med.de, Funktionsumfang vom 28.10.2026,
Leitfaden „eAkte lesen“ und API-Referenz: GET /Patient/{id}/$eakte?start=&end= ab T2med 26.11; Antwort = Bundle „searchset“ mit einer
Composition je Eintrag (title, date, section.text.div), Dokumente nur als Verweis (DocumentReference). Dazu die dokumentierte
Patientensuche mit family, given und birthdate. Kein anderer Aufruf; Dokumente werden nicht geladen.

Ablauf: Das Webinterface (ph-core, ohne Netz) legt auftrag-<Kennung>.json in ORDNER, praxisherz-akte-probe.path startet diesen Dienst (root).
Der Zugang (Device Flow, t2med_geraet) und der API-Schlüssel bleiben hier; zurück geht nur ergebnis-<Kennung>.json, lesbar nur für ph-core.

Flüchtig: ORDNER liegt unter /run (nur im Arbeitsspeicher, nie in der Sicherung). Der Auftrag wird vor dem Lesen gelöscht, das Ergebnis
vom Webinterface beim ersten Anzeigen, sonst spätestens nach 10 Minuten durch den minütlichen Lauf (praxisherz-t2med-geraet.timer).
Nichts davon geht ins Protokoll: keine Ausgaben, Fehlermeldungen ohne Angaben aus der Antwort (nur der HTTP-Status).

Nicht gegen echtes T2med geprüft.
"""
from __future__ import annotations

import collections
import datetime
import hashlib
import html.parser
import http.client
import json
import os
import pwd
import re
import secrets
import ssl
import stat
import time
import unicodedata
import urllib.parse
from pathlib import Path

from . import t2med_api, t2med_geraet

ORDNER = Path(os.environ.get('PRAXISHERZ_AKTE_PROBE', '/run/praxisherz/probelesen'))
LEBEN = 480                       # Sekunden; mit dem Takt des Zeitgebers (1 min) und seiner Laufzeit sicher unter den zugesagten 10 Minuten
ZEIT = 60                         # Sekunden für eine ganze Antwort von T2med
VERBINDEN = 10                    # Sekunden, bis die Verbindung steht; danach gilt T2med als nicht erreichbar
GRENZE = 20 * 1024 * 1024         # Bytes je Antwort
GRENZE_SUCHE = 1024 * 1024
MAX_EINTRAEGE = 50                # so viele Texte gehen an die Seite …
MAX_TEXT = 4000                   # … je höchstens so viele Zeichen
MAX_GRUPPEN = 200
MAX_TITEL = 200
MAX_PFADE = 150
MAX_AUFTRAEGE = 20
LAUF = 300                        # Sekunden, danach beginnt ein Lauf nichts Neues (TimeoutStartSec=600); für Wartende startet die .path-Einheit ihn neu
AUFTRAG_MAX = 4096
PATIENT = 'https://fhir.t2med.de/StructureDefinition/FhirApiPatient|1.0.0'
AUFTRAG = re.compile(r'^auftrag-([0-9a-f]{32})\.json$')
ID = re.compile(r'^[A-Za-z0-9._-]{1,128}$')
CONTROL = re.compile(r'[\x00-\x1f\x7f\ud800-\udfff]')
WERT = re.compile(r'^[A-Za-z0-9:/._|#-]{1,160}$')
NAME = re.compile(r'^[A-Za-z_][A-Za-z0-9_-]{0,63}$')

# Feste Wörter je Frage, dazu höchstens ein Nebenwort. Gesucht wird in Titel und Text aller Einträge und in den Namen der Dokumente; ein Fund
# heißt nur „kommt vor“ und wird nie gedeutet. Das Nebenwort zählt nicht als Fund („Medikation“ steht in fast jeder Akte), es wird nur genannt.
FRAGEN = [
    ('Medikationsplan', [('Medikationsplan', re.compile(r'medikationspl[aä]n', re.I)), ('Medikamentenplan', re.compile(r'medikamentenpl[aä]n', re.I)),
                         ('BMP', re.compile(r'\bBMP\b'))], ('Medikation', re.compile(r'medikation(?!spl[aä]n)', re.I))),
    ('Impfungen', [('Impf…', re.compile(r'(?<!sch)impf', re.I)), ('Vakzin…', re.compile(r'vakzin', re.I)), ('Immunisierung', re.compile(r'immunisierung', re.I))], None),
]

ANMELDEN = 'Praxisherz ist bei T2med nicht angemeldet. Bitte zuerst anmelden: Einrichtung → T2med → Anmeldung ohne Aufruf aus der Akte.'
NICHT_ERREICHBAR = 'T2med ist nicht erreichbar. Bitte die Adresse und die Verbindung prüfen: Einrichtung → T2med → FHIR-Adresse.'
ZU_ALT = 'T2med kennt das Lesen der Akte nicht. Es geht erst ab T2med 26.11; bitte die Version von T2med prüfen.'


class Fehler(Exception):
    pass


# ---- Text aus der Antwort ----------------------------------------------------------------------------------------
class _Text(html.parser.HTMLParser):
    """XHTML eines Eintrags als reiner Text; merkt sich nur die Namen der Elemente (für den Aufbau)."""
    BLOCK = {'p', 'div', 'br', 'li', 'tr', 'ul', 'ol', 'table', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'pre', 'dt', 'dd', 'hr'}
    WEG = {'script', 'style'}

    def __init__(self) -> None:
        super().__init__(convert_charrefs=True)
        self.teile: list[str] = []
        self.elemente: set[str] = set()
        self.weg = 0

    def handle_starttag(self, tag: str, attrs: list) -> None:
        if NAME.match(tag):
            self.elemente.add(tag)
        if tag in self.WEG:
            self.weg += 1
        elif tag in self.BLOCK:
            self.teile.append('\n')
        elif tag in ('td', 'th'):
            self.teile.append('\t')

    def handle_startendtag(self, tag: str, attrs: list) -> None:
        if tag not in self.WEG:
            self.handle_starttag(tag, attrs)

    def handle_endtag(self, tag: str) -> None:
        if tag in self.WEG:
            self.weg = max(0, self.weg - 1)
        elif tag in self.BLOCK:
            self.teile.append('\n')

    def handle_data(self, data: str) -> None:
        if not self.weg:
            self.teile.append(data)


def reiner_text(div: str) -> tuple[str, set[str]]:
    p = _Text()
    p.feed(div)
    p.close()
    text = re.sub(r'[\x00-\x08\x0b-\x1f\x7f\ud800-\udfff]', '', ''.join(p.teile).replace('\r', '\n').replace('\xa0', ' '))
    zeilen = [re.sub(r'[ \t]*\t[ \t]*', '\t', re.sub(r' {2,}', ' ', z)).strip() for z in text.split('\n')]
    return '\n'.join(z for z in zeilen if z), p.elemente


def _zeile(wert: object, laenge: int) -> str:
    return re.sub(r'\s+', ' ', CONTROL.sub(' ', wert)).strip()[:laenge] if isinstance(wert, str) else ''


def _zeit(wert: object) -> tuple[float, str]:
    """(Sekunden zum Sortieren, Angabe wie geliefert); unbrauchbar = (0, '')."""
    if not isinstance(wert, str) or not re.match(r'^\d{4}(-\d{2}){0,2}(T[0-9:.]{5,18}(Z|[+-]\d{2}:\d{2})?)?$', wert):
        return 0.0, ''
    voll = wert + '-01-01'[len(wert) - 4:] if len(wert) < 10 else wert
    try:
        return datetime.datetime.fromisoformat(voll.replace('Z', '+00:00')).timestamp(), wert
    except (ValueError, OverflowError, OSError):
        return 0.0, ''


# ---- Auswerten ---------------------------------------------------------------------------------------------------
def _abschnitte(c: dict, tiefe: int = 0) -> list[tuple[bool, str]]:
    """Alle div-Texte einer Composition (auch in verschachtelten Abschnitten), davor je Abschnitt sein Titel: (ist Titel, Inhalt)."""
    out = []
    if tiefe and isinstance(c.get('title'), str):
        out.append((True, c['title']))
    text = c.get('text')
    if isinstance(text, dict) and isinstance(text.get('div'), str):
        out.append((False, text['div']))
    if tiefe < 6 and isinstance(c.get('section'), list):
        for s in c['section']:
            if isinstance(s, dict):
                out += _abschnitte(s, tiefe + 1)
    return out


def eintrag(c: dict) -> tuple[dict, set[str]]:
    """Ein Eintrag der Akte (Composition) als Titel, Zeitpunkt und reiner Text; dazu die Namen der Elemente im Text."""
    titel = _zeile(c.get('title'), MAX_TITEL)
    texte, tags = [], set()
    for ist_titel, inhalt in _abschnitte(c):
        if ist_titel:                                    # nur, wenn er mehr sagt als der Titel des Eintrags
            t = _zeile(inhalt, MAX_TITEL)
            if t == titel:
                continue
        else:
            t, e = reiner_text(inhalt)
            tags |= e
        if t:
            texte.append(t)
    wann, angabe = _zeit(c.get('date'))
    return {'titel': titel, 'wann': wann, 'zeit': angabe, 'text': '\n'.join(texte)}, tags


def ressourcen_von(bundle: object) -> tuple[list[dict], bool]:
    """Ressourcen der Antwort und ob T2med weitere Seiten nennt (gelesen wird nur die erste)."""
    if not isinstance(bundle, dict) or bundle.get('resourceType') != 'Bundle':
        raise Fehler('T2med hat etwas anderes als eine Akte geliefert. Bitte die FHIR-Adresse prüfen: Einrichtung → T2med → FHIR-Adresse.')
    return ([e['resource'] for e in (bundle.get('entry') if isinstance(bundle.get('entry'), list) else []) if isinstance(e, dict) and isinstance(e.get('resource'), dict)],
            any(isinstance(x, dict) and x.get('relation') == 'next' for x in (bundle.get('link') if isinstance(bundle.get('link'), list) else [])))


def _aufbau(wert: object, pfad: str, tiefe: int, pfade: set[str], kennungen: set[str], dokumente: dict[str, set[str]]) -> None:
    """Namen der Felder, technische Kennungen (Profile, Code-Systeme mit Code) und Ziele der Verweise; nie freie Texte oder Kennungen von Personen.
    dokumente sammelt je Dokumentverweis seine Namen (nur für die Suche und die Anzeige, nie für den Aufbau)."""
    if tiefe > 12:
        return
    if isinstance(wert, list):
        for w in wert:
            _aufbau(w, pfad + '[]' if not pfad.endswith('[]') else pfad, tiefe + 1, pfade, kennungen, dokumente)
        return
    if not isinstance(wert, dict):
        if pfad:
            pfade.add(pfad)
        return
    if wert.get('resourceType') == 'DocumentReference':
        inhalt = [i.get('attachment') for i in (wert['content'] if isinstance(wert.get('content'), list) else []) if isinstance(i, dict)]
        namen = [wert.get('description')] + [a.get('title') for a in inhalt if isinstance(a, dict)]
        dokumente.setdefault(wert['id'] if isinstance(wert.get('id'), str) else f'#{id(wert)}', set()).update(n for n in (_zeile(x, MAX_TITEL) for x in namen) if n)
    if isinstance(wert.get('code'), str) and pfad in ('type.coding[]', 'category[].coding[]'):     # Art des Eintrags; Codes im Inhalt (ICD) nie
        k = f"{wert.get('system') or ''}|{wert['code']}"
        if WERT.match(k):
            kennungen.add(k)
    for k, w in wert.items():
        if not NAME.match(k):
            continue
        if k == 'reference' and isinstance(w, str):
            ziel = re.search(r'(?:^|/)([A-Z][A-Za-z]{2,40})/([^/?#]{1,200})(?:/_history/[^/]*)?$', w)
            if ziel and ziel.group(1) == 'DocumentReference':
                name = _zeile(wert.get('display'), MAX_TITEL)
                dokumente.setdefault(ziel.group(2), set()).update({name} if name else ())
            pfade.add(f'{pfad}.reference → {ziel.group(1) if ziel else "?"}'.lstrip('.'))
            continue
        if k in ('profile', 'url') and pfad.rsplit('.', 1)[-1] in ('meta', 'extension[]'):
            kennungen.update(x for x in (w if isinstance(w, list) else [w]) if isinstance(x, str) and WERT.match(x) and '/StructureDefinition/' in x)
        _aufbau(w, f'{pfad}.{k}'.lstrip('.'), tiefe + 1, pfade, kennungen, dokumente)


def auswerten(bundle: object, von: str, bis: str) -> dict:
    ressourcen, weitere = ressourcen_von(bundle)
    eintraege: list[dict] = []
    felder: dict[str, int] = {}
    elemente: dict[str, int] = {}
    kennungen: set[str] = set()
    dokumente: dict[str, set[str]] = {}
    andere: dict[str, int] = {}
    for r in ressourcen:
        if r.get('resourceType') != 'Composition':
            art = r['resourceType'] if isinstance(r.get('resourceType'), str) and NAME.match(r['resourceType']) else '?'
            andere[art] = andere.get(art, 0) + 1
            _aufbau(r, '', 0, set(), set(), dokumente)
            continue
        pfade: set[str] = set()
        _aufbau(r, '', 0, pfade, kennungen, dokumente)
        for p in pfade:
            felder[p] = felder.get(p, 0) + 1
        e, tags = eintrag(r)
        for t in tags:
            elemente[t] = elemente.get(t, 0) + 1
        eintraege.append({**e, 'titel': e['titel'] or '(ohne Titel)'})
    eintraege.sort(key=lambda e: -e['wann'])

    def suchen(*muster: re.Pattern) -> tuple[list[int], list[str]]:
        """Einträge (Titel, Text) und Dokumente (Name) mit einem der Wörter."""
        return ([n for n, e in enumerate(eintraege) if any(m.search(e['titel']) or m.search(e['text']) for m in muster)],
                [min(treffer) for namen in dokumente.values() if (treffer := [x for x in namen if any(m.search(x) for m in muster)])])

    def haeufig(namen: list[str]) -> list[tuple[str, int]]:
        return sorted(collections.Counter(namen).items(), key=lambda x: (-x[1], x[0]))[:8]

    fragen, zuerst, auch = [], [], []
    for frage, woerter, nebenwort in FRAGEN:
        funde, doks = suchen(*(m for _, m in woerter))
        zuerst += funde[:5]                              # die jüngsten Funde sind unter den gezeigten Texten
        f = {'frage': frage, 'zahl': len(funde), 'zeit': eintraege[funde[0]]['zeit'] if funde else '',
             'woerter': [[wort, zahl] for wort, m in woerter if (zahl := len(suchen(m)[0]))], 'titel': haeufig([eintraege[n]['titel'] for n in funde]),
             'dokumente': len(doks), 'dokumentnamen': haeufig(doks), 'neben': None}
        if nebenwort:
            funde, doks = suchen(nebenwort[1])
            auch += funde[:5]
            if funde or doks:
                f['neben'] = {'wort': nebenwort[0], 'zahl': len(funde), 'dokumente': len(doks), 'titel': haeufig([eintraege[n]['titel'] for n in funde] + doks)}
        fragen.append(f)

    gruppen: dict[str, list[int]] = {}
    for n, e in enumerate(eintraege):
        gruppen.setdefault(e['titel'], []).append(n)
    reihe = sorted(gruppen.items(), key=lambda g: (-len(g[1]), g[0].casefold()))
    sichtbar = reihe[:MAX_GRUPPEN]
    # Gezeigte Texte: zuerst die Funde, dann reihum aus jeder Gruppe der jüngste, der nächste … (sonst verdrängt eine große Gruppe alle anderen)
    wahl = list(dict.fromkeys(zuerst + auch))
    runde = 0
    while len(wahl) < MAX_EINTRAEGE and any(runde < len(ns) for _, ns in sichtbar):
        wahl += [ns[runde] for _, ns in sichtbar if runde < len(ns) and ns[runde] not in wahl]
        runde += 1
    gezeigt = set(wahl[:MAX_EINTRAEGE])
    aus = [{'titel': t, 'zahl': len(ns), 'zeit': eintraege[ns[0]]['zeit'],
            'texte': [{'zeit': eintraege[n]['zeit'], 'text': eintraege[n]['text'][:MAX_TEXT], 'laenge': len(eintraege[n]['text'])} for n in ns if n in gezeigt]}
           for t, ns in sichtbar]

    def wieviel(eintr: int, doks: int) -> str:
        teile = [f'in {eintr} ' + ('Eintrag' if eintr == 1 else 'Einträgen')] if eintr else []
        if doks:
            teile.append(f'im Namen von {doks} ' + ('Dokument' if doks == 1 else 'Dokumenten'))
        return ' und '.join(teile)

    def antwort(f: dict) -> str:
        nb = f['neben']
        t = 'nicht gefunden'
        if f['zahl']:
            t = f'kommt vor {wieviel(f["zahl"], f["dokumente"])} (' + ', '.join(f'{w}: {k}' for w, k in f['woerter']) + ')'
        elif f['dokumente']:
            t = 'nur ' + wieviel(0, f['dokumente'])
        return t + (f'; das Wort „{nb["wort"]}“ allein {wieviel(nb["zahl"], nb["dokumente"])}' if nb else '')

    n = len(eintraege)
    ohne_namen = sum(1 for namen in dokumente.values() if not namen)
    z = ['Aufbau der eAkte aus T2med (nur Titel, Zahl und Aufbau, keine Texte)', f'Zeitraum: {von} bis {bis}',
         f'Einträge: {n}', f'Dokumentverweise: {len(dokumente)}' + (f' ({ohne_namen} ohne Namen)' if ohne_namen else '')]
    z += [f'{f["frage"]}: {antwort(f)}' for f in fragen]
    if weitere:
        z.append('T2med nennt weitere Seiten (nicht gelesen).')
    z += ['', 'Titel (Zahl):'] + [f'- {t} ({len(ns)})' for t, ns in sichtbar]
    if len(reihe) > len(sichtbar):
        z.append(f'- … und {len(reihe) - len(sichtbar)} weitere Titel')
    z += ['', f'Felder je Eintrag (von {n}):'] + [f'- {p}: {k}' for p, k in sorted(felder.items())[:MAX_PFADE]]
    if elemente:
        z += ['', 'Elemente im Text: ' + ', '.join(f'{t} ({k})' for t, k in sorted(elemente.items())[:40])]
    if kennungen:
        z += ['', 'Profile und Codes:'] + [f'- {k}' for k in sorted(kennungen)[:40]]
    if andere:
        z += ['', 'Andere Ressourcen: ' + ', '.join(f'{a} ({k})' for a, k in sorted(andere.items()))]
    return {'stand': 'fertig', 'von': von, 'bis': bis, 'eintraege': n, 'gezeigt': len(gezeigt), 'dokumente': len(dokumente), 'ohne_namen': ohne_namen, 'weitere_seiten': weitere,
            'weitere_titel': len(reihe) - len(sichtbar), 'fragen': fragen, 'gruppen': aus, 'aufbau': '\n'.join(z)}


# ---- Aufruf von T2med --------------------------------------------------------------------------------------------
def _holen(t2: dict, token: str, pfad: str, kopf: dict, akte: bool) -> tuple[int, object]:
    """GET an die FHIR-Adresse der Praxis (akte = Lesen der Akte, sonst Suche). Liefert Status und JSON (None, wenn keins). Keine Weiterleitungen,
    Zertifikat wie bei der FHIR-Verbindung."""
    frist, grenze = time.monotonic() + ZEIT, GRENZE if akte else GRENZE_SUCHE
    u = urllib.parse.urlparse(t2['base_url'].rstrip('/') + pfad)
    if u.scheme != 'https' or not u.hostname:
        raise Fehler('Die FHIR-Adresse ist ungültig: Einrichtung → T2med → FHIR-Adresse.')
    pem = t2med_geraet._pem(t2, None)
    conn = http.client.HTTPSConnection(u.hostname, u.port or 443, timeout=VERBINDEN, context=t2med_geraet._kontext(t2))
    roh, groesse = [], 0
    try:
        try:
            conn.connect()
        except TimeoutError:                             # Rechner aus, Firewall oder stummer Port: kein Fall von „zu langsam“
            raise Fehler(NICHT_ERREICHBAR) from None
        s = conn.sock
        if pem and hashlib.sha256(s.getpeercert(binary_form=True)).hexdigest() != t2med_geraet.fingerabdruck(pem):
            raise Fehler('T2med zeigt ein anderes Zertifikat als hinterlegt. Bitte prüfen: Einrichtung → T2med → Zertifikat.')

        def rest() -> None:
            uebrig = frist - time.monotonic()
            if uebrig <= 0:
                raise TimeoutError
            s.settimeout(uebrig)
        rest()
        conn.request('GET', u.path + ('?' + u.query if u.query else ''),
                     headers={'Accept': 'application/fhir+json', 'Authorization': 'Bearer ' + token, 'X-API-Key': t2['api_key'], 'X-TreatWarningAsError': 'true',
                              'User-Agent': 'praxisherz', **kopf})
        r = conn.getresponse()
        while not r.isclosed():                          # nach dem letzten Stück ist die Verbindung zu, dann gibt es keine Frist mehr zu setzen
            rest()
            stueck = r.read1(65536)
            if not stueck:
                break
            groesse += len(stueck)
            if groesse > grenze:
                raise Fehler(f'Die Antwort von T2med ist zu groß (über {grenze // 1024 // 1024} MB). Bitte '
                             + ('einen kürzeren Zeitraum wählen.' if akte else 'Name und Geburtsdatum prüfen.'))
            roh.append(stueck)
    except TimeoutError:
        raise Fehler(f'T2med hat nicht rechtzeitig geantwortet ({ZEIT} Sekunden). Bitte ' + ('einen kürzeren Zeitraum wählen oder ' if akte else '')
                     + 'es später erneut versuchen.') from None
    except ssl.SSLCertVerificationError:
        raise Fehler('Das Zertifikat von T2med passt nicht. Bitte prüfen: Einrichtung → T2med → Zertifikat.') from None
    except (OSError, http.client.HTTPException):
        raise Fehler(NICHT_ERREICHBAR) from None
    finally:
        conn.close()
    try:
        return r.status, json.loads(b''.join(roh))
    except (ValueError, RecursionError):
        return r.status, None


def _unbekannt(daten: object) -> bool:
    """Manche FHIR-Server melden eine unbekannte Funktion mit HTTP 400 statt 404 oder 501 (OperationOutcome „not-supported“)."""
    for i in (daten.get('issue') if isinstance(daten, dict) and isinstance(daten.get('issue'), list) else []):
        if isinstance(i, dict) and (i.get('code') == 'not-supported' or re.search(r'does not know how to handle|unknown operation', str(i.get('diagnostics') or ''), re.I)):
            return True
    return False


def _ablehnung(status: int, daten: object, akte: bool) -> Fehler:
    if akte and (status in (404, 405, 501) or (status == 400 and _unbekannt(daten))):
        return Fehler(ZU_ALT)
    if status == 401:
        return Fehler('T2med nimmt die Anmeldung nicht an (HTTP 401). Bitte neu anmelden: Einrichtung → T2med → Anmeldung ohne Aufruf aus der Akte.')
    if status == 403:
        return Fehler('T2med hat das Lesen der Akte für Praxisherz nicht freigegeben (HTTP 403).' if akte else
                      'T2med lehnt den Zugriff ab (HTTP 403). Bitte den Schlüssel prüfen: Einrichtung → T2med → API-Schlüssel.')
    if status == 503:
        return Fehler('Die FHIR-Schnittstelle ist in T2med nicht eingeschaltet oder gerade nicht verfügbar (HTTP 503).')
    if status == 413:
        return Fehler('Die Akte ist T2med für eine Antwort zu groß (HTTP 413). Bitte einen kürzeren Zeitraum wählen.')
    return Fehler(f'T2med hat {"das Lesen der Akte" if akte else "die Suche nach dem Patienten"} abgelehnt (HTTP {status}).')


def _namen(wert: object) -> list[str]:
    """Namensteile zum Vergleichen: Groß/klein, Bindestrich und ae/ä sind gleich."""
    teile = wert if isinstance(wert, list) else [wert]
    text = unicodedata.normalize('NFC', ' '.join(t for t in teile if isinstance(t, str))).casefold()
    for a, b in (('ä', 'ae'), ('ö', 'oe'), ('ü', 'ue')):
        text = text.replace(a, b)
    return re.findall(r'\w+', text)


def _passt(p: dict, a: dict) -> bool:
    if p.get('birthDate') != a['geburtsdatum']:
        return False
    vor = _namen(a['vorname'])
    return any(isinstance(n, dict) and _namen(n.get('family')) == _namen(a['nachname']) and _namen(n.get('given'))[:len(vor)] == vor
               for n in (p.get('name') if isinstance(p.get('name'), list) else []))


def suchen(t2: dict, token: str, a: dict) -> tuple[list[dict], int]:
    """Dokumentierte Patientensuche (family, given, birthdate): Treffer und ihre Zahl laut T2med."""
    suche = '/Patient?' + urllib.parse.urlencode({'family': a['nachname'], 'given': a['vorname'], 'birthdate': a['geburtsdatum']}, quote_via=urllib.parse.quote)
    status, d = _holen(t2, token, suche, {'X-FHIR-Profile': PATIENT}, False)
    if status != 200:
        raise _ablehnung(status, d, False)
    treffer = []
    if isinstance(d, dict) and d.get('resourceType') == 'Patient':
        treffer = [d]
    elif isinstance(d, dict) and isinstance(d.get('entry'), list):
        treffer = [e['resource'] for e in d['entry'] if isinstance(e, dict) and isinstance(e.get('resource'), dict) and e['resource'].get('resourceType') == 'Patient']
    return treffer, max(len(treffer), d['total'] if isinstance(d, dict) and isinstance(d.get('total'), int) else 0)


def akte(t2: dict, token: str, pid: str, von: str, bis: str) -> object:
    """eAkte eines Patienten in einem Zeitraum (GET /Patient/{id}/$eakte); einzige Stelle, an der Praxisherz die Akte liest."""
    status, d = _holen(t2, token, f'/Patient/{pid}/$eakte?' + urllib.parse.urlencode({'start': von, 'end': bis, 'embedEncounter': 'false'}), {}, True)
    if status != 200:
        raise _ablehnung(status, d, True)
    return d


def lesen(t2: dict, token: str, a: dict) -> dict:
    """Patient suchen (nur bei genau einem Treffer weiter), eAkte lesen, auswerten."""
    treffer, zahl = suchen(t2, token, a)
    if zahl > 1:
        raise Fehler('T2med findet mehrere Patienten mit diesen Angaben. Nichts gelesen. Bitte einen eindeutigen Testpatienten nehmen.')
    if not treffer or not _passt(treffer[0], a) or not isinstance(treffer[0].get('id'), str) or not ID.match(treffer[0]['id']):
        raise Fehler('T2med findet keinen Patienten mit genau diesem Namen und Geburtsdatum. Nichts gelesen. Bitte so schreiben wie in T2med.')
    return auswerten(akte(t2, token, treffer[0]['id'], a['von'], a['bis']), a['von'], a['bis'])


def _zugang(v) -> tuple[dict, str]:
    """Verbindung und gültiges Zugangstoken der Praxis (Device Flow); erneuert es, wenn es bald abläuft. Bleibt in diesem Dienst."""
    with v.sperre():
        config = v.load()
        if not t2med_api.frei(config):
            raise Fehler(t2med_api.GESPERRT)
        t2, g = config.get('t2med'), config.get('t2med_geraet')
        if not t2:
            raise Fehler('T2med ist noch nicht eingerichtet: Einrichtung → T2med → FHIR-Adresse.')
        if not t2.get('api_key'):
            raise Fehler('Der API-Schlüssel der Praxis fehlt: Einrichtung → T2med → API-Schlüssel.')
        if not g or not g.get('refresh_token'):
            raise Fehler(ANMELDEN)
        try:
            alt = json.loads((v.ETC / 't2med-zugang.json').read_text(encoding='utf-8'))
            if int(alt['bis']) > time.time() + 2 * ZEIT:
                return t2, alt['token']
        except (OSError, ValueError, KeyError, TypeError):
            pass
        token = t2med_geraet.erneuern(t2, g, immer=True)
        v.save(config)
        v.geraet_verteilen(config, token)
        v.view(config)
        if not token:
            raise Fehler('Die Anmeldung bei T2med ließ sich nicht erneuern. ' + (str(g.get('fehler') or '')[:200] if g.get('refresh_token') else ANMELDEN))
        return t2, token


# ---- Aufträge ----------------------------------------------------------------------------------------------------
def _pruefen(d: object) -> dict:
    if not isinstance(d, dict) or d.get('testpatient') is not True:
        raise Fehler('Der Auftrag ist ungültig.')
    out = {}
    for k in ('nachname', 'vorname'):
        w = d.get(k)
        if not isinstance(w, str) or not w.strip() or len(w) > 100 or CONTROL.search(w) or not _namen(w):
            raise Fehler('Bitte Nachname und Vorname angeben.')
        out[k] = w.strip()
    for k in ('geburtsdatum', 'von', 'bis'):
        try:
            if not re.fullmatch(r'\d{4}-\d{2}-\d{2}', str(d.get(k))):
                raise ValueError
            datetime.date.fromisoformat(d[k])
        except ValueError:
            raise Fehler('Bitte Geburtsdatum und Zeitraum prüfen.') from None
        out[k] = d[k]
    if out['von'] > out['bis']:
        raise Fehler('Der Zeitraum endet vor seinem Beginn.')
    return out


def _auftrag(pfad: Path, uid: int) -> bytes | None:
    """Auftrag lesen und in jedem Fall löschen (vor dem Aufruf von T2med)."""
    roh = None
    try:
        fd = os.open(pfad, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
        try:
            info = os.fstat(fd)
            if stat.S_ISREG(info.st_mode) and info.st_uid == uid and info.st_size <= AUFTRAG_MAX:
                roh = os.read(fd, AUFTRAG_MAX)
        finally:
            os.close(fd)
    except OSError:
        pass
    pfad.unlink(missing_ok=True)
    return roh


def _ablegen(kennung: str, daten: dict, uid: int, chown: bool, art: str = 'ergebnis') -> None:
    """Ergebnis nur für ph-core. Der Ordner gehört ph-core: neue Datei mit zufälligem Namen, nie einem Verweis folgen."""
    tmp = ORDNER / f'.neu-{secrets.token_hex(8)}'
    fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
    try:
        with os.fdopen(fd, 'w', encoding='utf-8', errors='replace') as f:
            json.dump({'zeit': int(time.time()), **daten}, f, ensure_ascii=False)
            f.flush()
            if chown:
                os.fchown(f.fileno(), uid, pwd.getpwuid(uid).pw_gid)
        os.replace(tmp, ORDNER / f'{art}-{kennung}.json')
    except BaseException:
        tmp.unlink(missing_ok=True)
        raise


def aufraeumen(alter: int = LEBEN) -> int:
    """Alles löschen, was zu lange liegt: nicht abgeholte Ergebnisse, liegen gebliebene Aufträge und halbe Dateien. Der verschlüsselte
    Zwischenspeicher der Karte „Medikamente und Impfungen“ (heute-…, AkteLesen.php) bleibt bis zum Ende des Tages."""
    zahl = 0
    try:
        namen = os.listdir(ORDNER)
    except OSError:
        return 0
    jetzt = time.time()
    for n in namen:
        p = ORDNER / n
        try:
            zeit = p.lstat().st_mtime
            if n.startswith('heute-') and datetime.date.fromtimestamp(zeit) == datetime.date.fromtimestamp(jetzt):
                continue
            if jetzt - zeit >= alter or zeit > jetzt + 60:      # „in der Zukunft“: die Uhr wurde gestellt
                p.unlink()
                zahl += 1
        except OSError:
            continue
    return zahl


def lauf() -> int:
    """Wartende Aufträge abarbeiten (praxisherz-akte-probe.service). Liefert ihre Zahl."""
    from . import akte_lesen
    from . import verbindungen as v
    aufraeumen()
    ende = time.monotonic() + LAUF
    uid = v.app_uid()
    zahl = 0
    while zahl < MAX_AUFTRAEGE and time.monotonic() < ende:
        try:
            namen = sorted(n for n in os.listdir(ORDNER) if AUFTRAG.match(n))
        except OSError:
            return zahl
        if not namen:
            return zahl
        zahl += 1
        kennung = AUFTRAG.match(namen[0]).group(1)
        try:
            _ablegen(kennung, {'stand': 'laeuft'}, uid, v.CHOWN)      # vor dem Löschen des Auftrags: die Seite findet immer eins von beiden
        finally:
            roh = _auftrag(ORDNER / namen[0], uid)
        if roh is None:
            (ORDNER / f'ergebnis-{kennung}.json').unlink(missing_ok=True)
            continue
        (ORDNER / f'teil-{kennung}.json').unlink(missing_ok=True)     # Zwischenstand eines früheren Lesens, den niemand abgeholt hat
        a: dict = {}
        try:
            try:
                d = json.loads(roh)
            except ValueError:
                d = None
            if isinstance(d, dict) and d.get('art') == 'patient':
                ergebnis = akte_lesen.auftrag(v, d, lambda teil, k=kennung: _ablegen(k, teil, uid, v.CHOWN, 'teil'))
            else:
                a = _pruefen(d)
                t2, token = _zugang(v)
                ergebnis = lesen(t2, token, a)
        except (Fehler, v.Fehler, t2med_geraet.Fehler) as e:
            ergebnis = {'stand': 'fehler', 'meldung': str(e)[:400]}
        except Exception as e:                           # nie ein Traceback ins Protokoll: er könnte Angaben aus der Akte enthalten
            ergebnis = {'stand': 'fehler', 'meldung': f'Die Antwort von T2med ließ sich nicht auswerten ({type(e).__name__}).'}
        _ablegen(kennung, {**ergebnis, 'eingabe': a} if a else ergebnis, uid, v.CHOWN)
    return zahl
