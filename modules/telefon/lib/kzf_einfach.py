"""Einfacher Sprachablauf des Moduls telefon (Wunsch des Nutzers 10.12.2026), aufgesetzt auf das IVR von Kienzlefon.

Tasten (in den Einstellungen änderbar, Vorgabe):
  1 = Rezept oder Überweisung, 2 = Terminwunsch – beide auch bei geschlossener Praxis. Gefragt werden Name und je nach Nummer das
      Geburtsdatum (geburtsdatum_fragen: bei bekannter Nummer meistens nicht, sonst meistens schon). Danach das Anliegen in einer
      Aufnahme. Es erscheint wie bisher unter „Anliegen“ (Whisper wandelt im Hintergrund in Text um).
      Akuttermine lassen sich dort selbst buchen, wenn der Kalender das erlaubt (lib/kzf_akut.py, Vorgabe aus).
  3 = Warteschlange der Praxis (nur zu Telefonzeiten).
  9 = medizinisches Fachpersonal (rotes Telefon bzw. Sonderwarteschlange von Kienzlefon).
Ist die Praxis geschlossen, sagt der Ablauf aus Praxis → Öffnungszeiten der Basis an, wer vertritt (Vertretungspraxis, Bereitschaftsdienst)
und wann die Praxis wieder öffnet. Die Ansagen dafür entstehen vorab (lib/zeiten-abgleich, Auftrag „erzeugen“) je Zeitabschnitt.

Dateien im Datenordner (<daten>/kienzlefon):
  einfach.json        Einstellungen (an, tasten, texte) – schreibt lib/anlage.py aus anlage.json
  einfach/<name>.*    feste Ansagen (sln16, alaw, ulaw, wav) mit einfach/stand.json (Prüfwerte der Texte)
  einfach/zu/<h>.*    Ansagen „geschlossen“ je Text, einfach/zu.json = Zeitabschnitte [{von, bis, datei}]
  geburtsdatum-frage.key|json  eigener Schlüssel und die im laufenden Quartal getroffenen Entscheidungen (nur Prüfwerte, keine Nummern)
Nichts davon enthält Patientendaten.
"""
from __future__ import annotations

import fcntl
import hashlib
import hmac
import json
import os
import re
import subprocess
from datetime import date, datetime, timedelta
from pathlib import Path

# ---- Einstellungen --------------------------------------------------------------------------------------------------
FUNKTIONEN = {'rezept': 'Rezept oder Überweisung', 'termin': 'Terminwunsch', 'praxis': 'Mit der Praxis sprechen', 'fach': 'Medizinisches Fachpersonal'}
TASTEN = {'rezept': '1', 'termin': '2', 'praxis': '3', 'fach': '9'}
# Name → (Titel im Modul, Vorgabetext). {taste} = Taste der Funktion.
TEXTE = {
    'rezept_menue': ('Menü: Rezept oder Überweisung', 'Rezept oder Überweisung: die {taste}.'),
    'termin_menue': ('Menü: Terminwunsch', 'Termin: die {taste}.'),
    'praxis_menue': ('Menü: Mit der Praxis sprechen', 'Persönlich sprechen: die {taste}.'),
    'fach_menue': ('Menü: Medizinisches Fachpersonal', 'Fachpersonal und Rettungsdienst: die {taste}.'),
    'fach_hinweis': ('Ansage nach der Taste, bevor das rote Telefon klingelt',
                     'Diese Leitung ist nur für Arztpraxen, Kliniken, Apotheken, Pflege und Rettungsdienst. Missbräuchliche Nutzung wird nicht bearbeitet.'),
    'hinweis': ('Hinweis auf die Aufnahme (vor den Fragen)',
                'Ihre Angaben werden aufgezeichnet, sonst bitte auflegen. Sprechen Sie jeweils nach der Frage.'),
    'name': ('Frage: Name', 'Ihr Vor- und Nachname?'),
    'geburtsdatum': ('Frage: Geburtsdatum (bei bekannter Nummer meistens nicht)', 'Ihr Geburtsdatum?'),
    'rueckrufnummer': ('Frage: Rückrufnummer (nur ohne übertragene Nummer)', 'Bitte nennen Sie eine Rückrufnummer.'),
    'rezept_frage': ('Frage: Rezept oder Überweisung', 'Welches Rezept oder welche Überweisung brauchen Sie?'),
    'termin_frage': ('Frage: Terminwunsch', 'Worum geht es, und wann passt es Ihnen?'),
    'praxis_zu': ('Taste „Praxis“ außerhalb der Telefonzeit', 'Leider sind wir gerade telefonisch nicht erreichbar.'),
    'danke': ('Abschluss', 'Vielen Dank, auf Wiederhören.'),
    'ungueltig': ('Falsche Taste', 'Diese Taste ist nicht belegt.'),
    'zu_notruf': ('Geschlossen: Notfälle', 'In dringenden Fällen erreichen Sie den ärztlichen Bereitschaftsdienst unter 1 1 6, 1 1 7. Bei Lebensgefahr wählen Sie 1 1 2.'),
}
MAX_TEXT = 600
ORDNER = 'einfach'
TAGE_VORAUS = 8
WOCHE = ('mo', 'di', 'mi', 'do', 'fr', 'sa', 'so')
WOCHENTAGE = ('Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag')
MONATE = ('Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember')
STEUER = re.compile(r'[\x00-\x1f\x7f]')


class Fehler(ValueError):
    pass


def pruefen(e) -> dict:
    """Einstellungen des einfachen Ablaufs prüfen (aus anlage.json). Leere Texte = Vorgabe."""
    e = e if isinstance(e, dict) else {}
    tasten = e.get('tasten') if isinstance(e.get('tasten'), dict) else {}
    out_t = {}
    for f, vorgabe in TASTEN.items():
        t = str(tasten.get(f, vorgabe) if tasten.get(f) is not None else vorgabe).strip()
        if t != '' and not re.fullmatch(r'[0-9]', t):
            raise Fehler(f'Taste für „{FUNKTIONEN[f]}“: eine Ziffer von 0 bis 9 oder leer (= aus).')
        out_t[f] = t
    belegt = [t for t in out_t.values() if t]
    if len(belegt) != len(set(belegt)):
        raise Fehler('Jede Taste darf im Menü nur einmal vorkommen.')
    if not out_t['rezept'] and not out_t['termin']:
        raise Fehler('Mindestens „Rezept oder Überweisung“ oder „Terminwunsch“ braucht eine Taste.')
    texte = e.get('texte') if isinstance(e.get('texte'), dict) else {}
    out_x = {}
    for name in TEXTE:
        v = texte.get(name)
        if v is None or str(v).strip() == '':
            continue
        v = STEUER.sub(' ', str(v)).strip()
        if len(v) > MAX_TEXT:
            raise Fehler(f'{TEXTE[name][0]}: höchstens {MAX_TEXT} Zeichen.')
        out_x[name] = v
    return {'an': e.get('an') is not False, 'tasten': out_t, 'texte': out_x}


def text(e: dict, name: str) -> str:
    return (e.get('texte') or {}).get(name) or TEXTE[name][1]


def ansagen(e: dict) -> dict[str, str]:
    """Alle festen Ansagen mit eingesetzten Tasten (Name → Text). Menüzeilen ohne Taste fehlen."""
    out = {}
    for name in TEXTE:
        f = name[:-6] if name.endswith('_menue') else ''
        if (f and not e['tasten'].get(f)) or (name == 'fach_hinweis' and not e['tasten'].get('fach')):
            continue
        out[name] = text(e, name).replace('{taste}', e['tasten'].get(f, '')) if f else text(e, name)
    return out


def lesen(kzf_daten: Path) -> dict | None:
    try:
        return pruefen(json.loads((kzf_daten / 'einfach.json').read_text(encoding='utf-8')))
    except (OSError, ValueError):
        return None


# ---- Zeiten: Abschnitte, in denen die Praxis geschlossen ist ---------------------------------------------------------
def _min(hm: str) -> int:
    h, m = hm.split(':')
    return int(h) * 60 + int(m)


def _fenster(liste) -> list[tuple[int, int]]:
    out = []
    for x in liste if isinstance(liste, list) else []:
        if isinstance(x, str) and re.fullmatch(r'\d{2}:\d{2}-\d{2}:\d{2}', x):
            a, b = _min(x[:5]), _min(x[6:])
            if b > a:
                out.append((a, b))
    return sorted(out)


def _ohne(fenster: list[tuple[int, int]], weg: list[tuple[int, int]]) -> list[tuple[int, int]]:
    for wa, wb in weg:
        neu = []
        for a, b in fenster:
            if wb <= a or wa >= b:
                neu.append((a, b))
                continue
            if a < wa:
                neu.append((a, wa))
            if wb < b:
                neu.append((wb, b))
        fenster = neu
    return fenster


def _datum(x) -> date | None:
    try:
        return date.fromisoformat(str(x))
    except ValueError:
        return None


def _ereignisse(p: dict, tag: date) -> list[dict]:
    out = []
    for e in p.get('ereignisse') or []:
        if isinstance(e, dict) and (v := _datum(e.get('von'))) and (b := _datum(e.get('bis'))) and v <= tag <= b:
            out.append(e)
    return out


def feiertage(p: dict) -> set[date]:
    f = p.get('feiertage') if isinstance(p.get('feiertage'), dict) else {}
    tage = {d for t in f.get('tage') or [] if isinstance(t, dict) and (d := _datum(t.get('datum')))}
    tage |= {d for e in p.get('ereignisse') or [] if isinstance(e, dict) and e.get('art') == 'feiertag' and (d := _datum(e.get('von')))}
    return tage


def offen_am(p: dict, tag: date, frei: set[date]) -> list[tuple[int, int]]:
    """Sprechzeiten eines Tages in Minuten: Sonderöffnung > Feiertag/Schließung > stundenweise Schließung > Wochenplan."""
    ev = _ereignisse(p, tag)
    for e in ev:
        if e.get('art') == 'sonder':
            return _fenster(e.get('zeiten'))
    if tag in frei:
        return []
    woche = (p.get('woche') or {}).get('sprech') or {}
    f = _fenster(woche.get(WOCHE[tag.weekday()]))
    for e in ev:
        if e.get('art') == 'feiertag':
            return []
        stunden = _fenster(e.get('stunden'))
        if not stunden:
            return []
        f = _ohne(f, stunden)
    return f


def _praxen(p: dict) -> dict[str, dict]:
    return {str(x.get('id')): x for x in p.get('praxen') or [] if isinstance(x, dict)}


def dienste(p: dict, tag: date, frei: set[date]) -> list[tuple[datetime, datetime, dict]]:
    """Bereitschaftsdienste, die an diesem Tag beginnen (bis vor von = über Nacht). Ein Eintrag mit Datum geht vor Feiertag, Feiertag vor
    Wochentag; ohne Eintrag „an Feiertagen“ gilt der Wochentag (gleiche Regel wie Zeiten::diensteAm der Basis und oeffnung.js der Homepage).
    Der 24.12. und der 31.12. zählen hier nie als Feiertag: Gilt dort der Feiertagsdienst (Bayern) oder ein Eintrag „jedes Jahr“,
    stehen sie als fertiger Eintrag mit Datum im Paket."""
    praxen = _praxen(p)
    alle = [d for d in p.get('dienste') or [] if isinstance(d, dict) and str(d.get('praxis')) in praxen]
    f = p.get('feiertage') if isinstance(p.get('feiertage'), dict) else {}
    ohne = {_datum(t.get('datum')) for t in f.get('tage') or [] if isinstance(t, dict) and t.get('dienst') is False}   # Rosenmontag, Brückentage
    feiertag = tag in frei and tag not in ohne and (tag.month, tag.day) not in ((12, 24), (12, 31))
    gilt = ([d for d in alle if d.get('wann') == 'datum' and _datum(d.get('datum')) == tag]
            or (feiertag and [d for d in alle if d.get('wann') == 'feiertag'])
            or [d for d in alle if d.get('wann') == WOCHE[tag.weekday()]])
    out = []
    for d in gilt:
        if not re.fullmatch(r'\d{2}:\d{2}', str(d.get('von'))) or not re.fullmatch(r'\d{2}:\d{2}', str(d.get('bis'))):
            continue
        a = datetime.combine(tag, datetime.min.time()) + timedelta(minutes=_min(d['von']))
        b = datetime.combine(tag, datetime.min.time()) + timedelta(minutes=_min(d['bis']))
        if b <= a:
            b += timedelta(days=1)
        out.append((a, b, praxen[str(d['praxis'])]))
    return out


def nummer_sprechen(nr: str) -> str:
    """Wie Zeiten::nummerSprechen der Basis: Ziffern einzeln, Gruppen durch Komma."""
    gruppen = [re.sub(r'\D', '', g) for g in re.split(r'[\s/()-]+', str(nr).strip().replace('+49', '0'))]
    return ', '.join(' '.join(g) for g in gruppen if g)


def uhr(t: datetime) -> str:
    return f'{t.hour} Uhr' + (f' {t.minute}' if t.minute else '')


def wann(tag: date, bezug: date) -> str:
    if tag == bezug:
        return 'heute'
    if tag == bezug + timedelta(days=1):
        return 'morgen'
    s = f'am {WOCHENTAGE[tag.weekday()]}'
    return s if (tag - bezug).days < 7 else f'{s}, den {tag.day}. {MONATE[tag.month - 1]},'


def plz_sprechen(text: str) -> str:
    """Postleitzahl Ziffer für Ziffer („8 3 4 1 1 Beispielstadt“), sonst liest die Sprachausgabe „dreiundachtzigtausend…“ (Meldung des Nutzers 16.12.2026)."""
    return re.sub(r'(?<!\d)(\d{5})(?!\d)', lambda m: ' '.join(m.group(1)), text)


def _praxis_text(x: dict, mit_ort: bool) -> str:
    teile = [str(x.get('name') or '').strip()]
    if mit_ort:
        teile += [str(x.get('strasse') or '').strip(), plz_sprechen(str(x.get('ort') or '').strip())]
    s = ', '.join(t for t in teile if t)
    if str(x.get('telefon') or '').strip():
        s += f', Telefon {nummer_sprechen(x["telefon"])}'
    return s


def abschnitte(p: dict, jetzt: datetime, e: dict, tage: int = TAGE_VORAUS) -> list[dict]:
    """Zeitabschnitte (ohne Zeitzone, Ortszeit der Praxis), in denen die Praxis geschlossen ist, je mit fertigem Ansagetext.
    Grenzen: Öffnen/Schließen, Mitternacht (heute/morgen), Beginn und Ende eines Bereitschaftsdienstes."""
    frei = feiertage(p)
    start = jetzt.replace(hour=0, minute=0, second=0, microsecond=0)
    ende = start + timedelta(days=tage)
    offen = []
    alle_dienste = []
    for n in range(-1, tage + 1):
        tag = (start + timedelta(days=n)).date()
        null = datetime.combine(tag, datetime.min.time())
        offen += [(null + timedelta(minutes=a), null + timedelta(minutes=b)) for a, b in offen_am(p, tag, frei)]
        alle_dienste += dienste(p, tag, frei)
    offen.sort()
    # Lücken zwischen den Öffnungen = geschlossen; bekannt ist das nächste Öffnen nur innerhalb des Zeitraums.
    luecken, t = [], start
    for a, b in offen:
        if b <= t:
            continue
        if a > t:
            luecken.append((t, min(a, ende), a if a <= ende + timedelta(days=1) else None))
        t = max(t, b)
        if t >= ende:
            break
    if t < ende:
        luecken.append((t, ende, None))
    out = []
    for la, lb, wieder in luecken:
        grenzen = {la, lb}
        tag = la.date()
        while (m := datetime.combine(tag + timedelta(days=1), datetime.min.time())) < lb:
            grenzen.add(m)
            tag += timedelta(days=1)
        for a, b, _ in alle_dienste:
            for g in (a, b):
                if la < g < lb:
                    grenzen.add(g)
        g = sorted(grenzen)
        for s, s_ende in zip(g, g[1:], strict=False):
            out.append({'von': s, 'bis': s_ende, 'text': _zu_text(p, s, lb, wieder, alle_dienste, e)})
    # Benachbarte Abschnitte mit gleichem Text zusammenlegen
    zusammen = []
    for x in out:
        if zusammen and zusammen[-1]['bis'] == x['von'] and zusammen[-1]['text'] == x['text']:
            zusammen[-1]['bis'] = x['bis']
        else:
            zusammen.append(dict(x))
    return zusammen


def _zu_text(p: dict, s: datetime, luecke_ende: datetime, wieder: datetime | None, alle_dienste: list, e: dict) -> str:
    saetze = []
    heute = s.date()
    for ev in _ereignisse(p, heute):
        if ev.get('art') == 'sonder':
            continue
        for v in ev.get('vertretung') or []:
            if not isinstance(v, dict) or not ((vv := _datum(v.get('von'))) and (vb := _datum(v.get('bis'))) and vv <= heute <= vb):
                continue
            namen = [_praxis_text(x, False) for x in v.get('praxen') or [] if isinstance(x, dict) and x.get('name')]
            if namen:
                saetze.append(f'Heute vertritt uns {" oder ".join(namen)}.')
    jetzt_dienst = [d for d in alle_dienste if d[0] <= s < d[1]]
    if jetzt_dienst:
        a, b, x = jetzt_dienst[0]
        saetze.append(f'Den ärztlichen Bereitschaftsdienst übernimmt {wann(b.date(), heute) + " " if b.date() != heute else ""}bis {uhr(b)}: {_praxis_text(x, True)}.')
    else:
        spaeter = sorted(d for d in alle_dienste if s < d[0] < luecke_ende)
        if spaeter:
            a, b, x = spaeter[0]
            saetze.append(f'{wann(a.date(), heute).capitalize()} ab {uhr(a)} übernimmt den ärztlichen Bereitschaftsdienst: {_praxis_text(x, True)}.')
    if wieder is not None:
        saetze.append(f'Wir sind {wann(wieder.date(), heute)} ab {uhr(wieder)} wieder für Sie da.')
    saetze.append(text(e, 'zu_notruf'))
    return ' '.join(saetze)


def aktueller_abschnitt(kzf_daten: Path, jetzt: datetime) -> Path | None:
    """Ansage „geschlossen“ für jetzt (ohne Endung, für STREAM FILE) oder None."""
    try:
        d = json.loads((kzf_daten / ORDNER / 'zu.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        return None
    for x in d.get('abschnitte') or []:
        try:
            if datetime.fromisoformat(x['von']) <= jetzt < datetime.fromisoformat(x['bis']) and re.fullmatch(r'[0-9a-f]{16}', x['datei']):
                pfad = kzf_daten / ORDNER / 'zu' / x['datei']
                return pfad if pfad.with_suffix('.ulaw').is_file() else None
        except (KeyError, TypeError, ValueError):
            continue
    return None


def eigene_sonderansagen(kzf_daten: Path) -> set[str]:
    try:
        return {str(x) for x in json.loads((kzf_daten / ORDNER / 'zu.json').read_text(encoding='utf-8')).get('eigene') or []}
    except (OSError, ValueError, AttributeError):
        return set()


# ---- Ansagen erzeugen ------------------------------------------------------------------------------------------------
FORMATE = {'sln16': ['-ar', '16000', '-ac', '1', '-f', 's16le', '-c:a', 'pcm_s16le'], 'alaw': ['-ar', '8000', '-ac', '1', '-c:a', 'pcm_alaw', '-f', 'alaw'],
           'ulaw': ['-ar', '8000', '-ac', '1', '-c:a', 'pcm_mulaw', '-f', 'mulaw']}


def _ton(generator, satz: str, ziel: Path, name: str) -> None:
    ziel.parent.mkdir(mode=0o750, parents=True, exist_ok=True)
    wav = ziel.with_name(f'.{ziel.name}.neu.wav')
    generator.synthesize_text_file(satz, wav, name)
    for endung, opt in FORMATE.items():
        neu = ziel.with_name(f'.{ziel.name}.neu.{endung}')
        subprocess.run(['ffmpeg', '-nostdin', '-hide_banner', '-loglevel', 'error', '-y', '-i', str(wav), *opt, str(neu)], check=True, capture_output=True, timeout=300)
        os.chmod(neu, 0o640)
        os.replace(neu, ziel.with_suffix('.' + endung))
    os.chmod(wav, 0o640)
    os.replace(wav, ziel.with_suffix('.wav'))


def stimme_kennung(config) -> str:
    """Sprachausgabe samt Stimme und Tempo (Google: aus google-tts.conf; sonst die Stimme aus kienzlefon.toml). Ändert sie sich, werden alle
    Ansagen neu erzeugt, auch die aus den Öffnungszeiten (Urlaub, Vertretung) – sonst sprächen sie mit der alten Stimme (Hinweis des Nutzers 19.12.2026)."""
    engine = str(config.tts.engine)
    teile = [engine, str(getattr(config.tts, 'voice', ''))]
    if engine == 'google':
        try:
            text = Path(config.tts.google_config).read_text(encoding='utf-8')
        except OSError:
            text = ''
        teile += re.findall(r'^(?:VOICE|RATE|LANG)=(.*)$', text, flags=re.M)
    return '|'.join(teile)


def _pruef(satz: str, engine: str) -> str:
    return hashlib.sha256(f'{engine}\n{satz}'.encode()).hexdigest()[:16]


def _json(pfad: Path, d: dict) -> None:
    tmp = pfad.with_name(f'.{pfad.name}.neu')
    tmp.write_text(json.dumps(d, ensure_ascii=False, indent=1), encoding='utf-8')
    os.chmod(tmp, 0o640)
    os.replace(tmp, pfad)


def erzeugen(config, kzf_daten: Path, paket: dict | None, jetzt: datetime | None = None, eigene: set[str] | None = None) -> str:
    """Feste Ansagen und Ansagen „geschlossen“ erzeugen (nur geänderte). Ohne einfach.json nichts."""
    e = lesen(kzf_daten)
    if e is None or not e['an']:
        return 'einfacher Ablauf aus'
    from kienzlefon.prompts import PromptGenerator
    gen = PromptGenerator(config)
    engine = stimme_kennung(config)
    ordner = kzf_daten / ORDNER
    ordner.mkdir(mode=0o750, exist_ok=True)
    alle = os.environ.get('PRAXISHERZ_ALLE_NEU') == '1'   # „Alle neu erzeugen“: nichts wiederverwenden
    try:
        stand = {} if alle else json.loads((ordner / 'stand.json').read_text(encoding='utf-8'))
    except (OSError, ValueError):
        stand = {}
    neu = 0
    for name, satz in ansagen(e).items():
        pw = _pruef(satz.replace('{praxisname}', config.practice.name), engine)
        if stand.get(name) == pw and (ordner / f'{name}.ulaw').is_file():
            continue
        _ton(gen, satz.replace('{praxisname}', config.practice.name), ordner / name, f'einfach-{name}')
        stand[name] = pw
        neu += 1
        _json(ordner / 'stand.json', stand)
    meldung = [f'{neu} Ansagen des einfachen Ablaufs neu' if neu else 'Ansagen des einfachen Ablaufs aktuell']
    if paket:
        jetzt = jetzt or datetime.now()
        liste = abschnitte(paket, jetzt, e)
        zu = ordner / 'zu'
        zu.mkdir(mode=0o750, exist_ok=True)
        dateien = set()
        for x in liste:
            pw = _pruef(x['text'], engine)
            x['datei'] = pw
            dateien.add(pw)
            if alle or not (zu / f'{pw}.ulaw').is_file():
                _ton(gen, x['text'], zu / pw, f'zu-{pw[:8]}')
        for f in zu.iterdir():
            if f.is_file() and f.name.split('.')[0] not in dateien and not f.name.startswith('.'):
                f.unlink()
        _json(ordner / 'zu.json', {'stand': jetzt.isoformat(timespec='seconds'), 'eigene': sorted(eigene or set()),
                                   'abschnitte': [{'von': x['von'].isoformat(timespec='minutes'), 'bis': x['bis'].isoformat(timespec='minutes'),
                                                   'datei': x['datei'], 'text': x['text']} for x in liste]})
        meldung.append(f'{len(liste)} Zeitabschnitte „geschlossen“')
    return ', '.join(meldung)


def bereit(kzf_daten: Path) -> bool:
    """Alle festen Ansagen vorhanden? Sonst läuft das bisherige Menü von Kienzlefon."""
    e = lesen(kzf_daten)
    return e is not None and e['an'] and all((kzf_daten / ORDNER / f'{n}.ulaw').is_file() for n in ansagen(e) if n != 'fach_hinweis')


# ---- Telefonbuch -------------------------------------------------------------------------------------------------------
def nummer_bekannt(daten: Path, nummer: str | None) -> bool:
    """Steht die Nummer des Anrufers im Telefonbuch (Patienten)? Nur lesen, nie protokollieren. Ist das Verzeichnis nicht lesbar: Ausnahme."""
    if not nummer:
        return False
    mod = _anrufername()
    if not mod.verzeichnis().is_file():
        raise FileNotFoundError('Verzeichnis nicht lesbar')
    return bool(mod.treffer(nummer, grenze=1, nur_patienten=True))


def _anrufername():
    import importlib.machinery
    import importlib.util
    pfad = Path(__file__).resolve().parent / 'anrufername.agi'
    loader = importlib.machinery.SourceFileLoader('anrufername', str(pfad))
    spec = importlib.util.spec_from_loader('anrufername', loader)
    mod = importlib.util.module_from_spec(spec)
    loader.exec_module(mod)
    return mod


# Datenschutz (Wunsch des Nutzers 24.12.2026): Das Menü soll nicht verraten, ob eine Nummer im Verzeichnis steht. Der Zufall gilt je Nummer und
# Quartal, nicht je Anruf. Das macht den Rückschluss unsicher, schließt ihn aber nicht aus.
OHNE_FRAGE = {True: 80, False: 20}      # Prozent der Nummern ohne Frage: bekannt, unbekannt
FRAGE_MERKEN = 50_000                   # so viele Entscheidungen je Quartal; darüber gilt weiter der gleiche gerechnete Wert


def geburtsdatum_fragen(kzf: Path, nummer: str | None, bekannt: bool, heute: date) -> bool:
    """Nach dem Geburtsdatum fragen? Die erste Entscheidung gilt für diese Nummer bis zum Ende des Quartals, auch wenn sie inzwischen
    ins Verzeichnis kam. Ohne brauchbare Nummer immer."""
    mod = _anrufername()
    k = mod.schluessel(nummer or '', mod.ortsvorwahl())
    if k is None:
        return True
    quartal = f'{heute.year}-{(heute.month + 2) // 3}'
    datei = kzf / 'geburtsdatum-frage.json'
    with os.fdopen(os.open(kzf / 'geburtsdatum-frage.key', os.O_RDWR | os.O_CREAT, 0o600), 'r+b') as f:
        fcntl.flock(f.fileno(), fcntl.LOCK_EX)      # zwei Anrufe zugleich: ein Schlüssel, keine verlorene Entscheidung
        geheim = f.read()
        if len(geheim) != 32:
            geheim = os.urandom(32)
            f.seek(0)
            f.truncate()
            f.write(geheim)
            f.flush()
        wert = hmac.new(geheim, f'{quartal}|{k}'.encode(), hashlib.sha256).digest()
        marke = wert[8:16].hex()
        try:
            d = json.loads(datei.read_text(encoding='utf-8'))
            werte = d['werte'] if d['quartal'] == quartal and isinstance(d['werte'], dict) else {}
        except (OSError, ValueError, KeyError, TypeError):
            werte = {}
        if marke in werte:
            return werte[marke] != 0
        fragen = int.from_bytes(wert[:8], 'big') % 100 >= OHNE_FRAGE[bekannt]
        if len(werte) < FRAGE_MERKEN:
            werte[marke] = int(fragen)
            tmp = datei.with_name('.' + datei.name + '.neu')
            with os.fdopen(os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600), 'w', encoding='utf-8') as aus:
                json.dump({'quartal': quartal, 'werte': werte}, aus)
            os.replace(tmp, datei)
        return fragen


# ---- Der Ablauf am Telefon -----------------------------------------------------------------------------------------------
def ablauf_klasse():
    from kienzlefon.agi import AgiHangup  # noqa: F401 – Fehler beim Auflegen fängt das IVR von Kienzlefon
    from kienzlefon.ivr import IVR
    from kienzlefon.models import CallType, FieldName

    class EinfacherAblauf(IVR):
        """Tasten 1/2/3/9 statt des Menüs von Kienzlefon; Aufnahme, Spool und Whisper bleiben die von Kienzlefon."""

        def __init__(self, config, channel, kzf_daten: Path | None = None):
            super().__init__(config, channel)
            self.kzf = kzf_daten or Path(config.paths.spool).parent
            self.daten = self.kzf.parent
            self.e = lesen(self.kzf) or pruefen({})

        # Ansagen des Moduls
        def _datei(self, name: str) -> Path:
            return self.kzf / ORDNER / name

        def _sage(self, name: str, ziffern: str = '') -> str | None:
            return self.channel.stream_file(self._datei(name), ziffern) or None

        def _jetzt(self) -> datetime:
            n = self.config.now()
            return (n.astimezone(self.config.practice.timezone) if n.tzinfo else n).replace(tzinfo=None)

        def _fach_moeglich(self) -> bool:
            return bool(self.e['tasten']['fach']) and (self.config.specialist_is_available() or self.config.phone_is_open())

        def _tasten(self) -> dict[str, str]:
            t = {f: k for f, k in self.e['tasten'].items() if k}
            if not self.config.phone_is_open():
                t.pop('praxis', None)
            if 'fach' in t and not self._fach_moeglich():
                t.pop('fach')
            return {k: f for f, k in t.items()}

        def _opening_sequence(self) -> str | None:
            override = self.config.current_override()
            zu_ansage = None
            offen = self.config.practice_is_open() and not (override and override.block_phone_hours)
            if not offen:
                zu_ansage = aktueller_abschnitt(self.kzf, self._jetzt())
            if override is not None and zu_ansage is not None and override.identifier in eigene_sonderansagen(self.kzf):
                override = None        # Schließung aus Praxis → Öffnungszeiten: die eigene Ansage nennt Vertretung und Wiederöffnung schon
            gruss = 'greeting_open' if offen else 'greeting_closed'
            folge: list = [gruss]
            if override is not None:
                folge = {'statt_begruessung': [override.prompt_name], 'vor_begruessung': [override.prompt_name, gruss]}.get(override.position, [gruss, override.prompt_name])
            alle = '0123456789*#'
            for name in folge:
                ziffer = self._stream(name, alle, practice_open=offen if name in ('greeting_open', 'greeting_closed') else None)
                if ziffer:
                    return ziffer
            if zu_ansage is not None:
                return self.channel.stream_file(zu_ansage, alle) or None
            ziffer = self._stream('emergency', alle)
            if ziffer or offen:
                return ziffer
            return self._stream('urgent_help', alle)

        def _main_menu(self) -> str | None:
            tasten = self._tasten()
            reihe = sorted(tasten.items())
            for _, f in reihe:
                ziffer = self._sage(f'{f}_menue', '0123456789*#')
                if ziffer:
                    return ziffer
            return self._wait_for_digit()

        def _run_menu_flow(self, *, include_opening: bool, initial_digit: str | None = None) -> None:
            live = None
            try:
                self._prepare_caller_id()
                if include_opening or initial_digit is None:
                    # Gespräch mit der KI (lib/kzf_live.py): Platz belegen und Probefrage stellen, solange die Begrüßung läuft
                    import kzf_live
                    live = kzf_live.starten(self, self.daten, self.kzf)
                ziffer = self._opening_sequence() if include_opening else initial_digit
                if not self._worker_healthy():
                    if self.config.phone_is_open():
                        self._play('whisper_failure')
                        self._goto_queue()
                    else:
                        self._sage('praxis_zu')
                    return
                if live is not None and ziffer is None:
                    # kein Platz frei, KI nicht bereit oder eine Taste: („menue“) weiter wie bisher
                    ergebnis, ziffer = live.fuehren()
                    if ergebnis == 'fertig':
                        return
                for _ in range(max(1, self.config.ivr.attempts)):
                    ziffer = ziffer or self._main_menu()
                    if ziffer is None:
                        continue
                    if self._handle_menu_digit(ziffer):
                        return
                    if ziffer == self.e['tasten']['praxis']:
                        self._sage('praxis_zu')
                    else:
                        self._sage('ungueltig')
                    ziffer = None
                if self.config.phone_is_open():
                    self._play('no_selection_open')
                    self._goto_queue()
                else:
                    # geschlossen ohne Tastenwahl nimmt Kienzlefon das Anliegen auf: vorher der Hinweis auf die Aufnahme
                    self._sage('hinweis')
                    self._record_closed_fallback()
            except AgiHangup:
                pass
            except Exception as exc:  # noqa: BLE001 – wie Kienzlefon: Fehler am Vorgang vermerken
                if self.call is not None:
                    self.call.add_error('IVR_ERROR', 'ivr', str(exc))
                else:
                    from kienzlefon.errors import record_system_error
                    record_system_error(self.config, code='IVR_ERROR', phase='ivr', message=str(exc), caller_id=self.caller_id)
            finally:
                if live is not None:
                    live.ende()
                self._queue_partial_call()

        def _handle_menu_digit(self, digit: str) -> bool:
            f = self._tasten().get(digit)
            if f == 'praxis':
                self._goto_queue()
                return True
            if f == 'fach':
                # Warnung (Wunsch des Nutzers 22.12.2026); jede Taste überspringt sie. Fehlt sie noch (gleich nach einem Update), geht es ohne weiter.
                if (self.kzf / ORDNER / 'fach_hinweis.ulaw').is_file():
                    self._sage('fach_hinweis', '0123456789*#')
                self.channel.goto('kienzlefon-specialist,s,1')
                return True
            if f == 'rezept':
                self._aufnehmen(CallType.OTHER, 'rezept_ueberweisung', 'rezept_frage', FieldName.CONCERN, 'anliegen.wav', 'other')
                return True
            if f == 'termin':
                # Akuttermin selbst buchen (lib/kzf_akut.py), wenn der Kalender das gerade anbietet; sonst ändert sich hier nichts
                try:
                    import kzf_akut
                    ergebnis = kzf_akut.beginnen(self)
                except AgiHangup:
                    raise
                except Exception:  # noqa: BLE001 – der Terminwunsch geht immer
                    ergebnis = 'normal'
                if ergebnis != 'fertig':
                    self._aufnehmen(CallType.APPOINTMENT, 'termin', 'termin_frage', FieldName.REASON, 'grund.wav', 'appointment', akut=ergebnis == 'akut')
                return True
            return False

        def _aufnehmen(self, typ, kategorie: str, frage: str, feld, datei: str, route: str, akut: bool = False) -> None:
            self._stat_route(route)
            self.call = self._create_call_if_admitted(typ, kategorie)
            if self.call is None:
                if self.config.phone_is_open():
                    self._play('whisper_failure')
                    self._goto_queue()
                else:
                    self._sage('praxis_zu')
                return
            if akut:
                record = self.call.load()
                record['_kienzlefon']['akut'] = {'stand': 'wunsch', 'beginn': 0, 'gesagt': False, 'sms': False, **getattr(self, 'terminmarke', {})}
                self.call.save(record)
            self._sage('hinweis')
            self._person()
            self._feld(feld, frage, datei, lang=True)
            self._sage('danke')
            self._finish_call('abgeschlossen')

        def _geburtsdatum_fragen(self) -> bool:
            try:
                return geburtsdatum_fragen(self.kzf, self.caller_id, nummer_bekannt(self.daten, self.caller_id), self._jetzt().date())
            except Exception:  # noqa: BLE001 – Verzeichnis oder Schlüssel nicht lesbar: immer fragen
                return True

        def _person(self) -> None:
            """Fragen zur Person mit den festen Ansagen (auch nach dem Gespräch mit der KI; diese Aufnahmen gehen nie an die KI)."""
            fragen = self._geburtsdatum_fragen()
            # Vor- und Nachname in einer Aufnahme (Wunsch des Nutzers 10.12.2026); Feld nachname, die Basis teilt beim Anzeigen (Vorgaenge::nameTeilen)
            self._feld(FieldName.LAST_NAME, 'name', 'name.wav', lang=False)
            if fragen:
                self._feld(FieldName.BIRTH_DATE, 'geburtsdatum', 'geburtsdatum.wav', lang=False)
            if self.caller_id is None:
                self._feld(FieldName.CALLBACK_NUMBER, 'rueckrufnummer', 'telefon.wav', lang=False)

        def _feld(self, feld, ansage: str, datei: str, *, lang: bool) -> bool:
            self._sage(ansage)
            pfad = self.call.begin_audio(feld, datei)
            r = self.channel.record(pfad, silence_seconds=self.config.recording.long_silence_seconds if lang else self.config.recording.short_silence_seconds,
                                    max_seconds=self.config.recording.long_max_seconds if lang else self.config.recording.short_max_seconds)
            self.call.set_audio_record_status(datei, r.status, r.present)
            if r.status == 'ERROR':
                self.call.add_error('RECORDING_FAILED', 'aufnahme', f'Aufnahme fehlgeschlagen: {datei}')
                return False
            return r.present

        def _record_more_concerns(self, *, needs_person_details: bool = False) -> None:
            return    # einfacher Ablauf: ein Anliegen je Anruf

    return EinfacherAblauf
