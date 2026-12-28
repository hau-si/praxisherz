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


def check_auskunft(raw: str, web_path: str | None) -> dict | None:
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

    def zeilen(name: str) -> list[dict]:
        w = d.get(name)
        return [z for z in w[:MAX_ITEMS] if isinstance(z, dict)] if isinstance(w, list) else []

    fristen = [{'was': text(z, 'was', 120), 'nach': text(z, 'nach', 60), 'link': link(z)} for z in zeilen('fristen')]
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
    tmp = path.with_name('.' + path.name + '.neu')
    tmp.write_text(json.dumps(data, ensure_ascii=False), encoding='utf-8')
    # Die Auskunft nennt Empfänger von E-Mails: nur die Basis (ph-core) liest die Datei, nicht jedes Modul.
    try:
        os.chown(tmp, 0, grp.getgrnam('ph-core').gr_gid)
        os.chmod(tmp, 0o640)
    except (KeyError, PermissionError):
        os.chmod(tmp, 0o644 if not RUNAS else 0o600)
    os.replace(tmp, path)


def collect() -> int:
    verlangt = REQUEST.exists()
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
        path = PROGRAMS / mid / 'current' / hook
        try:
            if not path.is_file():
                raise ValueError('Haken fehlt.')
            cmd = [RUNUSER_BIN, '-u', f'ph-{mid}', '--', str(path)] if RUNAS else [str(path)]
            r = subprocess.run(cmd, capture_output=True, text=True, timeout=20, env={'PATH': '/usr/bin:/bin', 'LANG': 'C.UTF-8'})
            if r.returncode != 0:
                raise ValueError(f'Haken endete mit Fehler {r.returncode}.')
            if len(r.stdout) > 65536:
                raise ValueError('Ausgabe zu groß.')
            pfad = (m.get('web') or {}).get('path')
            # Auskunft unabhängig von den Punkten: An ihr hängt auch die einmalige Übernahme der Texte (Praxis → Texte und Signatur).
            result['auskunft'] = check_auskunft(r.stdout, pfad)
            result['items'] = check_output(r.stdout, pfad)
        except (ValueError, OSError, subprocess.SubprocessError) as e:
            result['fehler'] = str(e)[:200]
        _write(STATE / f'{mid}.json', result)
    for f in STATE.glob('*.json') if STATE.is_dir() else []:
        if f.stem not in known:
            f.unlink()
    return len(known)


def handle() -> None:
    collect()
