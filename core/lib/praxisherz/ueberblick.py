"""Einrichtungs-Überblicke der Module einsammeln (root-Dienst, Aufruf über core/bin/praxisherz-ueberblick).

Der Haken `[setup] overview` läuft als Modul-Benutzer (`ph-<id>`), nie als root und nie im Webinterface. Seine Ausgabe
wird geprüft (Format: docs/MODULE-TOML.md) und als /var/lib/praxisherz/ueberblick/<id>.json abgelegt; die Seite
Startseite → Einrichtung liest nur diese Dateien.
"""
from __future__ import annotations

import grp
import json
import os
import re
import subprocess
import time

from . import dateien
from . import manifest
from . import schutz
from pathlib import Path

# runuser liegt in /usr/sbin; der Dienst hat nicht immer sbin im PATH: absoluten Pfad bestimmen.
RUNUSER_BIN = next((c for c in ('/usr/sbin/runuser', '/usr/bin/runuser', '/sbin/runuser') if os.path.exists(c)), 'runuser')

E = os.environ.get
STATE = Path(E('PRAXISHERZ_UEBERBLICK_STATE', '/var/lib/praxisherz/ueberblick'))
MODULES = Path(E('PRAXISHERZ_UEBERBLICK_MODULES', '/var/lib/praxisherz/core/modules.json'))
PROGRAMS = Path(E('PRAXISHERZ_UEBERBLICK_PROGRAMME', '/opt/praxisherz'))
REQUEST = Path(E('PRAXISHERZ_UEBERBLICK_REQUEST', '/var/lib/praxisherz/core/anfragen/ueberblick.json'))
RUNAS = E('PRAXISHERZ_UEBERBLICK_RUNAS', '1') == '1'
STATES = {'done', 'open', 'error'}
MAX_ITEMS = 30
MAX_FRISTEN = 60
MAX_AUSGABE = 200_000
FRIST_TEXTE = {'fest': 300, 'hinweis': 300, 'wie': 71}
FRIST_KENNUNG = re.compile(r'([a-z0-9-]{1,30})\.[a-z0-9_-]{1,40}')
ZAHLEN_TAG = 86400                         # so oft zählt ein Modul von selbst, wie viel Platz seine Daten brauchen
ZAHLEN_STUNDE = 3600                       # … und höchstens so oft, wenn jemand die Seite offen hat


def check_output(raw: str, web_path: str | None) -> list[dict]:
    """Ausgabe eines Hakens prüfen; liefert die bereinigten Punkte oder wirft ValueError."""
    data = json.loads(raw)
    if not isinstance(data, dict) or not isinstance(data.get('items'), list) or len(data['items']) > MAX_ITEMS:
        raise ValueError('Format: {"items": [...]}, höchstens 30 Punkte.')
    out = []
    for item in data['items']:
        if not isinstance(item, dict) or item.get('state') not in STATES or not isinstance(item.get('title'), str):
            raise ValueError('Jeder Punkt braucht title und state (done, open, error).')
        title = re.sub(r'[\x00-\x1f\x7f]', '', item['title']).strip()[:120]
        hint = re.sub(r'[\x00-\x1f\x7f]', '', str(item.get('hint', ''))).strip()[:300]
        link = str(item.get('link', ''))
        if link and (not web_path or not (link == web_path or link.startswith(web_path.rstrip('/') + '/') or link.startswith(web_path.rstrip('/') + '#'))
                     or not re.fullmatch(r'/[A-Za-z0-9/_.#?=&%-]{0,300}', link) or '..' in link):
            link = ''                       # nur Links ins eigene Modul; ein falscher kostet nur diesen Link, nicht den ganzen Überblick
        if not title:
            raise ValueError('title leer.')
        # „optional“ muss erhalten bleiben: sonst zählen freiwillige Punkte als offen (blaue Zahl am Modul trotz fertiger Einrichtung).
        out.append({'title': title, 'state': item['state'], 'hint': hint, 'link': link, 'optional': item.get('optional') is True})
    return out


def check_zahlen(w) -> dict | None:
    """Platzbedarf einer Frist (PraxisherzFristen::zahlen). Stimmt etwas nicht, gilt alles als unbekannt: nie 0."""
    def zahl(x) -> bool:
        return type(x) is int and 0 <= x < 1 << 53

    if not isinstance(w, dict) or not zahl(w.get('anzahl')) or not isinstance(w.get('weg'), dict) or len(w['weg']) > 20:
        return None
    if any(w.get(k) is not None and not zahl(w[k]) for k in ('bytes', 'je_tag', 'alter')):
        return None
    if any(not re.fullmatch(r'[1-9]\d{0,4}', str(k)) or not zahl(n) for k, n in w['weg'].items()):
        return None
    return {'anzahl': w['anzahl'], 'bytes': w.get('bytes'), 'je_tag': w.get('je_tag'), 'alter': w.get('alter'), 'weg': dict(w['weg'])}


def check_frist(z: dict, modul: str | None) -> dict:
    """Angaben einer einstellbaren oder festen Frist (fristen.json des Moduls). Passt etwas nicht, bleibt nur die schlichte Zeile wie bei älteren Modulen."""
    def zahl(x) -> bool:
        return type(x) is int and 0 <= x <= 36500

    k = z.get('kennung')
    m = FRIST_KENNUNG.fullmatch(k) if isinstance(k, str) else None
    if not m or m.group(1) != modul or z.get('einheit') not in ('tage', 'monate', 'jahre', 'quartale'):
        return {}
    if not all(zahl(z.get(n)) for n in ('vorgabe', 'min', 'max')) or not (z.get('wert') is None or (zahl(z['wert']) and z['wert'] > 0)):
        return {}
    out = {n: z[n] for n in ('kennung', 'einheit', 'wert', 'vorgabe', 'min', 'max')}
    out.update(unbegrenzt=z.get('unbegrenzt') is True, sicherung=z.get('sicherung') is not False)
    for n, laenge in FRIST_TEXTE.items():
        out[n] = re.sub(r'[\x00-\x1f\x7f]', '', z[n]).strip()[:laenge] if isinstance(z.get(n), str) else ''
    for n in ('nicht_kuerzer_als', 'nicht_laenger_als'):
        w = z.get(n)
        out[n] = [x for x in w[:10] if isinstance(x, str) and FRIST_KENNUNG.fullmatch(x)] if isinstance(w, list) else []
    return {**out, 'zahlen': check_zahlen(z.get('zahlen'))}


def check_auskunft(raw: str, web_path: str | None, modul: str | None = None) -> dict | None:
    """Freiwilliger Schlüssel „auskunft“ (Einrichtung → Übersichten: Löschfristen, KI, automatische E-Mails). Ungültige Zeilen fallen weg; None = keine Auskunft."""
    data = json.loads(raw)
    d = data.get('auskunft') if isinstance(data, dict) else None
    if not isinstance(d, dict):
        return None

    def text(z: dict, name: str, laenge: int) -> str:
        w = z.get(name)
        return re.sub(r'[\x00-\x1f\x7f]', '', w).strip()[:laenge] if isinstance(w, str) else ''

    def link(z: dict) -> str:
        w, pfad = text(z, 'link', 300), (web_path or '').rstrip('/')
        gut = pfad and w.startswith((pfad + '/', pfad + '#')) and '..' not in w and re.fullmatch(r'/[A-Za-z0-9/_.#?=&%-]+', w)
        return w if gut else ''

    def zeilen(name: str, hoechstens: int = MAX_ITEMS) -> list[dict]:
        w = d.get(name)
        return [z for z in w[:hoechstens] if isinstance(z, dict)] if isinstance(w, list) else []

    fristen = [{'was': text(z, 'was', 120), 'nach': text(z, 'nach', 60), 'link': link(z), **check_frist(z, modul)} for z in zeilen('fristen', MAX_FRISTEN)]
    ki = [{'aufgabe': text(z, 'aufgabe', 120), 'anbieter': text(z, 'anbieter', 120), 'modell': text(z, 'modell', 120),
           'extern': z.get('extern') if isinstance(z.get('extern'), bool) else None,
           'an': z.get('an') is True, 'grund': text(z, 'grund', 250), 'link': link(z)} for z in zeilen('ki')]
    def adressen(z: dict) -> list[str]:
        w = z.get('an')
        return [a[:200] for a in (w if isinstance(w, list) else [])[:10] if isinstance(a, str) and re.fullmatch(r'[^\s<>"@]+@[^\s<>"@]+', a)]

    mails = [{'was': text(z, 'was', 120), 'an': adressen(z),
              'noetig': z.get('noetig') is True, 'hinweis': text(z, 'hinweis', 160), 'link': link(z)} for z in zeilen('mails')]
    roh = d.get('internet') if isinstance(d.get('internet'), dict) else {}
    internet = {k: roh[k] for k in ('homepage', 'impressum', 'datenschutz', 'termin')
                if isinstance(roh.get(k), str) and len(roh[k]) <= 300 and re.fullmatch(r'https://[^\s"\'<>\\]+', roh[k])}
    out = {'internet': internet, 'fristen': [z for z in fristen if z['was']], 'ki': [z for z in ki if z['aufgabe']], 'mails': [z for z in mails if z['was']]}
    # Bisher im Modul geführte Texte und Signatur (einmalige Übernahme nach Praxis → Texte und Signatur); die Basis prüft jeden Text noch einmal.
    if isinstance(d.get('texte'), dict):
        liste, signatur = d['texte'].get('liste'), d['texte'].get('signatur')
        out['texte'] = {'liste': [t for t in liste[:200] if isinstance(t, dict)] if isinstance(liste, list) else None,
                        'signatur': signatur[:1000] if isinstance(signatur, str) else ''}
    return out


def _write(path: Path, data: dict) -> None:
    STATE.mkdir(mode=0o755, parents=True, exist_ok=True)
    if dateien.unveraendert(path, data):
        return
    # Die Auskunft nennt Empfänger von E-Mails: nur die Basis (ph-core) liest die Datei, nicht jedes Modul.
    text = json.dumps(data, ensure_ascii=False).encode('utf-8')
    try:
        dateien.schreiben(path.parent, path.name, text, 0o640, (0, grp.getgrnam('ph-core').gr_gid))
    except (KeyError, PermissionError):
        dateien.schreiben(path.parent, path.name, text, 0o644 if not RUNAS else 0o600)


def _zahlen_gewuenscht() -> bool:
    """Hat jemand die Seite mit den Löschfristen offen? Dann steht {"zahlen": true} in der Anfrage."""
    try:
        d = json.loads(dateien.lesen(REQUEST, 1000))
    except (OSError, ValueError):
        return False
    return isinstance(d, dict) and d.get('zahlen') is True


def _bisher(mid: str) -> tuple[int, dict]:
    """Wann zuletzt gezählt wurde, und die Zahlen je Kennung."""
    try:
        d = json.loads((STATE / f'{mid}.json').read_text(encoding='utf-8'))
        zeilen = ((d.get('auskunft') or {}).get('fristen') or [])
        return int(d.get('zahlen_zeit') or 0), {z['kennung']: z['zahlen'] for z in zeilen if z.get('kennung') and z.get('zahlen')}
    except (OSError, ValueError, TypeError, AttributeError, KeyError):
        return 0, {}


def _haken(cmd: list[str], zahlen: bool) -> str:
    env = {'PATH': '/usr/bin:/bin', 'LANG': 'C.UTF-8', **({'PRAXISHERZ_ZAHLEN': '1'} if zahlen else {})}
    r = subprocess.run(cmd, capture_output=True, text=True, timeout=20, env=env)
    if r.returncode != 0:
        raise ValueError(f'Haken endete mit Fehler {r.returncode}.')
    if len(r.stdout) > MAX_AUSGABE:
        raise ValueError('Ausgabe zu groß.')
    return r.stdout


def collect() -> int:
    verlangt = REQUEST.exists()
    offen = verlangt and _zahlen_gewuenscht()
    REQUEST.unlink(missing_ok=True)
    if RUNAS:                            # Messwerte für „Schutz prüfen“ (nicht in Tests der Haken)
        schutz.messen(sofort=verlangt)
    try:
        registry = manifest.registry_lesen(MODULES)['modules']
    except manifest.Unsicher:
        registry = []
    known = set()
    for m in registry:
        mid = m['module']['id']
        hook = (m.get('setup') or {}).get('overview')
        if not hook:
            continue
        known.add(mid)
        result = {'modul': mid, 'name': m['module'].get('name', mid), 'zeit': int(time.time()), 'items': [], 'auskunft': None, 'fehler': ''}
        gezaehlt, frueher = _bisher(mid)
        zaehlen = not 0 <= result['zeit'] - gezaehlt < (ZAHLEN_STUNDE if offen else ZAHLEN_TAG)
        result['zahlen_zeit'] = result['zeit'] if zaehlen else gezaehlt
        path = PROGRAMS / mid / 'current' / hook
        try:
            if not path.is_file():
                raise ValueError('Haken fehlt.')
            cmd = [RUNUSER_BIN, '-u', f'ph-{mid}', '--', str(path)] if RUNAS else [str(path)]
            try:
                roh = _haken(cmd, zaehlen)
            except (ValueError, OSError, subprocess.SubprocessError):
                if not zaehlen:
                    raise
                roh = _haken(cmd, False)        # am Zählen darf der Überblick nicht scheitern; der nächste Versuch ist morgen
            pfad = (m.get('web') or {}).get('path')
            # Auskunft unabhängig von den Punkten: An ihr hängt auch die einmalige Übernahme der Texte (Praxis → Texte und Signatur).
            result['auskunft'] = check_auskunft(roh, pfad, mid)
            for z in (result['auskunft'] or {}).get('fristen', []):
                if z.get('kennung') and z['zahlen'] is None:
                    z['zahlen'] = frueher.get(z['kennung'])
            result['items'] = check_output(roh, pfad)
        except (ValueError, OSError, subprocess.SubprocessError) as e:
            result['fehler'] = str(e)[:200]
            if result['auskunft'] is None and not zaehlen:
                result['zahlen_zeit'] = 0           # die bisherigen Zahlen sind mit weg: beim nächsten Lauf neu zählen
        _write(STATE / f'{mid}.json', result)
    for f in STATE.glob('*.json') if STATE.is_dir() else []:
        if f.stem not in known:
            f.unlink()
    return len(known)


def handle() -> None:
    collect()
