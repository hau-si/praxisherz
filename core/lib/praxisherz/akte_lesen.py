"""Karte „Medikamente und Impfungen“ (Hausbesuch, Patientenübersicht): Medikationsplan und Impfungen eines Patienten aus der eAkte von T2med.

Gleicher Dienst, Ordner und Lesekern wie „Akte probelesen“ (akte_probe): dokumentierte Patientensuche und GET /Patient/{id}/$eakte, sonst nichts.
Das Webinterface (core/php/AkteLesen.php) legt auftrag-<Kennung>.json mit art = patient ab. Zurück gehen nur der jüngste Eintrag „Medikationsplan“
und die Einträge „Impfung“, wörtlich mit ihrem Datum; alles andere aus der Antwort wird verworfen. Nichts geht ins Protokoll oder auf die Platte.

Erlaubt ist das nur mit Schalter und Datum der Freigabe durch T2med (Anlage 2), sonst nur für die eingetragenen Testpatienten (config t2med_akte);
geprüft wird hier, nicht nur im Webinterface.

Zeitraum: T2med filtert nur nach Datum, nicht nach Art. Gelesen wird deshalb in Abschnitten rückwärts (STUFEN), jeder für sich mit den Grenzen des
Probelesens (60 s, 20 MB); nichts wird doppelt geladen und nach jedem Abschnitt steht das Gefundene schon auf der Seite. Zehn Jahre, weil viele
Auffrischungen so weit zurückliegen und auch ein alter Medikationsplan gefunden werden soll. Am selben Tag liest jedes weitere Öffnen nur noch den
jüngsten Abschnitt (nur_neues) und ersetzt ihn ganz, denn T2med ändert den Plan eines Tages unter demselben Datum; Älteres ändert sich an einem Tag
praktisch nicht. Dauerhaft merkt sich Praxisherz nichts aus der Akte. Von außen nachgetragene Impfungen stehen nicht in der eAkte.
"""
from __future__ import annotations

import datetime
import re
import time

from . import akte_probe as ap

STUFEN = (1, 3, 6, 10)            # Jahre zurück
ZEIT_ALLES = 90                   # Sekunden, danach beginnt kein weiterer Abschnitt (die Seite wartet höchstens AkteProbe::LAEUFT)
MAX_TEXT = 20000                  # Zeichen je Eintrag; mehr wird gekürzt und so gemeldet
MAX_IMPFUNGEN = 300
MAX_TEST = 5
NUMMER = 'https://fhir.t2med.de/identifier/patientennummer'
NUMMER_WERT = re.compile(r'^[1-9][0-9]{0,11}$')
TITEL = {'medikationsplan': 'plan', 'impfung': 'impfungen'}       # Titel des Eintrags; eine andere Kennung der Art liefert T2med nicht


# ---- Einstellung (Einrichtung → T2med) -----------------------------------------------------------------------------
def einstellung(config: dict) -> dict:
    e = config.get('t2med_akte') or {}
    freigabe = e.get('freigabe') or ''
    return {'an': bool(e.get('an') and freigabe), 'freigabe': freigabe, 'test': list(e.get('test') or [])}


def setzen(config: dict, d: dict) -> None:
    from . import verbindungen as v
    freigabe, test = d.get('freigabe', ''), d.get('test', [])
    if not isinstance(freigabe, str) or (freigabe and not v.ZUGANG_DATUM.match(freigabe)):
        raise v.Fehler('Akte: Datum der Freigabe im Format JJJJ-MM-TT.')
    if d.get('an') is True and (not freigabe or freigabe > datetime.date.today().isoformat()):
        raise v.Fehler('Akte: Einschalten geht erst mit dem Datum der Freigabe durch T2med.')
    if not isinstance(test, list) or len(test) > MAX_TEST or not all(isinstance(n, str) and NUMMER_WERT.match(n) for n in test):
        raise v.Fehler(f'Akte: höchstens {MAX_TEST} Testpatienten, jeweils die Patientennummer.')
    config['t2med_akte'] = {'an': d.get('an') is True, 'freigabe': freigabe, 'test': test}


# ---- Lesen -------------------------------------------------------------------------------------------------------
def _pruefen(d: dict) -> dict:
    out = {}
    for k in ('nachname', 'vorname'):
        w = d.get(k)
        if not isinstance(w, str) or not w.strip() or len(w) > 100 or ap.CONTROL.search(w):
            raise ap.Fehler('Name oder Geburtsdatum fehlt im Verzeichnis. Nichts gelesen.')
        out[k] = w.strip()
    if not isinstance(d.get('nummer'), str) or not NUMMER_WERT.match(d['nummer']):
        raise ap.Fehler('Ohne Patientennummer lässt sich die Akte in T2med nicht sicher zuordnen. Nichts gelesen.')
    try:
        datetime.date.fromisoformat(d.get('geburtsdatum') if re.fullmatch(r'\d{4}-\d{2}-\d{2}', str(d.get('geburtsdatum'))) else '')
    except ValueError:
        raise ap.Fehler('Name oder Geburtsdatum fehlt im Verzeichnis. Nichts gelesen.') from None
    return {**out, 'nummer': d['nummer'], 'geburtsdatum': d['geburtsdatum'], 'nur_neues': d.get('nur_neues') is True}


def _nummern(p: dict) -> set[str]:
    return {i['value'] for i in (p.get('identifier') if isinstance(p.get('identifier'), list) else [])
            if isinstance(i, dict) and i.get('system') == NUMMER and isinstance(i.get('value'), str)}


def _patient(t2: dict, token: str, a: dict) -> str:
    """Kennung in T2med: gesucht wird mit Name und Geburtsdatum, entschieden mit der Patientennummer. Passt nicht genau einer, wird nichts gelesen."""
    treffer, _ = ap.suchen(t2, token, a)
    # _passt vergleicht Name und Geburtsdatum genau: Bei Zwillingen führte eine vertauschte Nummer im Verzeichnis sonst zur falschen Akte
    ids = {p['id'] for p in treffer if _nummern(p) == {a['nummer']} and ap._passt(p, a) and isinstance(p.get('id'), str) and ap.ID.match(p['id'])}
    if len(ids) != 1:
        raise ap.Fehler('T2med findet keinen Patienten, bei dem Patientennummer, Name und Geburtsdatum zum Verzeichnis passen. Nichts gelesen. '
                        'Bitte den Eintrag im Verzeichnis mit T2med vergleichen.')
    return ids.pop()


def _zurueck(tag: datetime.date, jahre: int) -> str:
    try:
        return tag.replace(year=tag.year - jahre).isoformat()
    except ValueError:                                   # 29. Februar
        return tag.replace(year=tag.year - jahre, day=28).isoformat()


def _fremd(r: dict, pid: str) -> bool:
    """Nennt der Eintrag ausdrücklich einen anderen Patienten (subject, laut Leitfaden Patient/{id})?"""
    s = r.get('subject')
    ziel = re.search(r'(?:^|/)Patient/([^/?#]+)', s['reference']) if isinstance(s, dict) and isinstance(s.get('reference'), str) else None
    return bool(ziel) and ziel.group(1).casefold() != pid.casefold()


def _sammeln(bundle: object, funde: dict[str, dict[str, dict]], pid: str) -> bool:
    """Einträge „Medikationsplan“ und „Impfung“ dazulegen (je Kennung einmal: Die Grenztage der Abschnitte überlappen). Liefert, ob T2med weitere Seiten nennt."""
    ressourcen, weitere = ap.ressourcen_von(bundle)
    for r in ressourcen:
        if _fremd(r, pid):
            raise ap.Fehler('T2med hat Einträge eines anderen Patienten geliefert. Nichts gezeigt. Bitte in T2med nachsehen.')
        if r.get('resourceType') != 'Composition' or r.get('status') == 'entered-in-error' or not isinstance(r.get('title'), str):
            continue
        art = TITEL.get(r['title'].strip().casefold())
        if not art:
            continue
        e, _ = ap.eintrag(r)
        funde[art][r['id'] if isinstance(r.get('id'), str) else f'{e["zeit"]}|{e["text"]}'] = e
    return weitere


def _auswahl(funde: dict[str, dict[str, dict]]) -> dict:
    def kurz(e: dict) -> dict:
        text = e['text'][:MAX_TEXT]
        if len(e['text']) > MAX_TEXT and '\n' in text:    # keine halbe Zeile: „50 mg“ darf nicht als „5“ enden
            text = text[:text.rindex('\n')]
        return {'zeit': e['zeit'], 'text': text, 'gekuerzt': len(e['text']) > MAX_TEXT}

    def tag(e: dict) -> str:
        return datetime.date.fromtimestamp(e['wann']).isoformat() if e['zeit'] else ''
    # T2med legt höchstens einen Plan je Tag an. Stehen doch zwei am jüngsten Tag oder fehlt ein Datum, ist unklar, welcher gilt: alle zeigen, die Seite sagt es dazu.
    plaene = sorted(funde['plan'].values(), key=lambda e: -e['wann'])
    juengster = max(map(tag, plaene), default='')
    gilt = sorted({e['text']: e for e in reversed(plaene) if tag(e) in ('', juengster)}.values(), key=lambda e: -e['wann'])     # gleicher Text nur einmal
    impfungen = sorted(funde['impfungen'].values(), key=lambda e: -e['wann'])
    return {'plan': [kurz(e) for e in gilt], 'impfungen': [kurz(e) for e in impfungen[:MAX_IMPFUNGEN]]}


def auftrag(v, d: dict, melden) -> dict:
    """Einen Auftrag der Karte ausführen; melden(teil) zeigt schon Gelesenes, solange ältere Abschnitte noch fehlen."""
    ende = time.monotonic() + ZEIT_ALLES
    a = _pruefen(d)
    e = einstellung(v.load())
    if not e['an'] and a['nummer'] not in e['test']:
        raise ap.Fehler('Das Lesen der Akte ist für diesen Patienten nicht eingeschaltet: Einrichtung → T2med.')
    t2, token = ap._zugang(v)
    pid = _patient(t2, token, a)
    heute = datetime.date.today()
    funde: dict[str, dict[str, dict]] = {'plan': {}, 'impfungen': {}}
    stufen = STUFEN[:1] if a['nur_neues'] else STUFEN
    aus: dict = {'gelesen': int(time.time()), 'bis': heute.isoformat(), 'rest': '', 'weitere': False}
    bis = heute.isoformat()
    for n, jahre in enumerate(stufen):
        von = _zurueck(heute, jahre)
        if n and time.monotonic() > ende:
            aus['rest'] = 'T2med hat zu lange gebraucht.'
            break
        try:
            aus['weitere'] |= _sammeln(ap.akte(t2, token, pid, von, bis), funde, pid) or len(funde['impfungen']) > MAX_IMPFUNGEN
        except ap.Fehler as f:
            grund = re.sub(r' Bitte einen kürzeren Zeitraum.*', '', str(f))[:300]      # den Zeitraum wählt hier niemand
            if not n:                                    # ohne die jüngsten Einträge wäre jede Anzeige irreführend
                raise ap.Fehler(grund) from None
            aus['rest'] = grund
            break
        aus = {**aus, 'ab': von, **_auswahl(funde)}
        bis = von
        if jahre != stufen[-1]:
            melden({'stand': 'teil', **aus})
    return {'stand': 'fertig', **aus}
