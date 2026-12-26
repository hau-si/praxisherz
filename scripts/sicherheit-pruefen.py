#!/usr/bin/env python3
"""Tägliche Prüfung auf bekannte Sicherheitslücken in Fremdpaketen (.github/workflows/sicherheit.yml). Liest nur, ändert nie Code.

  python3 scripts/sicherheit-pruefen.py [--go] [--bericht datei.md] [--ausgabe datei]

Geprüft werden die festgeschriebenen Python-Pakete (*.lock, requirements*.txt) und die eingecheckten JavaScript-Bibliotheken gegen die freie
Datenbank osv.dev (Ecosystems PyPI und npm) und mit --go der Agent samt vendor mit govulncheck (nur Lücken, die der Code wirklich erreicht).
Bekannte, bewusst angenommene Meldungen stehen mit Grund und Ablaufdatum in .github/sicherheit-ausnahmen.json:
  [{"id": "GHSA-…", "paket": "name", "grund": "warum es uns nicht betrifft", "bis": "2027-03-31"}]
Nach dem Ablaufdatum zählt die Meldung wieder. --ausgabe hängt „funde=<Zahl>“ an (GITHUB_OUTPUT).
"""
import argparse
import datetime
import json
import os
import re
import subprocess
import sys
import tempfile
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
OSV = 'https://api.osv.dev/v1/'
AUSNAHMEN = ROOT / '.github' / 'sicherheit-ausnahmen.json'
# Unverändert übernommenes Verzeichnis: Diese beiden Listen benutzt Praxisherz nicht (eigene Listen unter modules/telefon/lib).
AUSGENOMMEN = ('modules/telefon/kienzlefon/',)
# Eingecheckte Bibliotheken: Datei → Muster für „Paket Version“ im Kopf der Datei. Eine neue Bibliothek hier eintragen (Test).
JS = {'briefkasten/public/pq.js': r'(@noble/[a-z-]+)\s+(\d+\.\d+\.\d+)'}
GO = ROOT / 'core' / 'client' / 'starter'
GOVULNCHECK = 'golang.org/x/vuln/cmd/govulncheck@v1.1.4'


def python_listen(wurzel: Path = ROOT) -> list[Path]:
    alle = {p for muster in ('*.lock', 'requirements*.txt', '*.lock.txt') for p in wurzel.rglob(muster)}
    return sorted(p for p in alle if '.git' not in p.parts and not str(p.relative_to(wurzel)).startswith(AUSGENOMMEN))


def python_pakete(text: str) -> list[tuple[str, str]]:
    """„name==1.2.3+cpu ; …“ → (name, 1.2.3): Der Zusatz des Baus (+cpu) steht in keiner Datenbank."""
    return [(m.group(1).lower(), m.group(2)) for m in re.finditer(r'(?m)^([A-Za-z0-9][A-Za-z0-9._-]*)(?:\[[^\]]*\])?==([0-9][0-9A-Za-z.!-]*)', text)]


def js_pakete(datei: str, wurzel: Path = ROOT) -> list[tuple[str, str]]:
    return sorted(set(re.findall(JS[datei], (wurzel / datei).read_text(encoding='utf-8')[:4000])))


def bestand(wurzel: Path = ROOT) -> dict[tuple[str, str, str], list[str]]:
    """(Ecosystem, Paket, Version) → Dateien. Eine Liste ohne lesbares Paket ist ein Fehler, nie still „nichts gefunden“."""
    out: dict[tuple[str, str, str], list[str]] = {}
    for p in python_listen(wurzel):
        pakete = python_pakete(p.read_text(encoding='utf-8'))
        if not pakete:
            raise SystemExit(f'{p.relative_to(wurzel)}: keine festen Versionen gefunden.')
        for n, v in pakete:
            out.setdefault(('PyPI', n, v), []).append(str(p.relative_to(wurzel)))
    for datei in JS:
        pakete = js_pakete(datei, wurzel)
        if not pakete:
            raise SystemExit(f'{datei}: Version der Bibliothek nicht gefunden.')
        for n, v in pakete:
            out.setdefault(('npm', n, v), []).append(datei)
    return out


def _json(pfad: str, daten: dict | None = None) -> dict:
    req = urllib.request.Request(OSV + pfad, data=json.dumps(daten).encode() if daten is not None else None,
                                 headers={'Content-Type': 'application/json', 'User-Agent': 'abhaengigkeiten-pruefen'})
    with urllib.request.urlopen(req, timeout=60) as r:
        return json.load(r)


def osv(pakete: dict, holen=_json) -> list[dict]:
    schluessel = list(pakete)
    funde = []
    for i in range(0, len(schluessel), 500):
        teil = schluessel[i:i + 500]
        antwort = holen('querybatch', {'queries': [{'package': {'ecosystem': e, 'name': n}, 'version': v} for e, n, v in teil]})['results']
        if len(antwort) != len(teil):
            raise SystemExit('Unvollständige Antwort der Datenbank.')
        for (e, n, v), a in zip(teil, antwort, strict=True):
            for x in a.get('vulns') or []:
                d = holen('vulns/' + x['id'])
                if not d.get('withdrawn'):
                    funde.append({'id': x['id'], 'auch': d.get('aliases') or [], 'paket': n, 'version': v, 'dateien': pakete[(e, n, v)]})
    return funde


def go_funde(ausgabe: str) -> list[dict]:
    """Ausgabe von govulncheck -format json: nur Lücken, deren Funktion der Agent tatsächlich aufruft."""
    funde, lesen, stelle = {}, json.JSONDecoder(), 0
    while stelle < len(ausgabe):
        while stelle < len(ausgabe) and ausgabe[stelle].isspace():
            stelle += 1
        if stelle >= len(ausgabe):
            break
        d, stelle = lesen.raw_decode(ausgabe, stelle)
        f = d.get('finding')
        spur = (f or {}).get('trace') or [{}]
        if f and spur[0].get('function'):
            funde[f['osv']] = {'id': f['osv'], 'auch': [], 'paket': spur[0].get('module', '?'), 'version': spur[0].get('version', ''), 'dateien': ['core/client/starter/go.mod']}
    return list(funde.values())


def go_pruefen() -> list[dict]:
    """Für alle drei Systeme: Das Prüfprogramm läuft hier, nur der geprüfte Code gilt als Code für das andere System."""
    alle: dict[str, dict] = {}
    with tempfile.TemporaryDirectory() as d:
        subprocess.run(['go', 'install', GOVULNCHECK], check=True, env={**os.environ, 'GOBIN': d}, timeout=1200)
        for system in ('windows', 'linux', 'darwin'):
            r = subprocess.run([d + '/govulncheck', '-C', str(GO), '-format', 'json', './...'], capture_output=True, text=True, timeout=1200,
                               env={**os.environ, 'GOOS': system, 'CGO_ENABLED': '0'})
            if r.returncode != 0:
                raise SystemExit(f'govulncheck ({system}) gescheitert: ' + r.stderr.strip()[-300:])
            alle |= {f['id']: f for f in go_funde(r.stdout)}
    return list(alle.values())


def ausnahmen(liste: list, heute: datetime.date) -> dict[tuple[str, str], str]:
    out = {}
    for a in liste:
        if set(a) != {'id', 'paket', 'grund', 'bis'} or len(a['grund']) < 20:
            raise SystemExit('Ausnahme braucht id, paket, grund (ein Satz) und bis.')
        bis = datetime.date.fromisoformat(a['bis'])
        if bis > heute + datetime.timedelta(days=190):
            raise SystemExit(f'Ausnahme {a["id"]}: höchstens ein halbes Jahr.')
        if bis >= heute:
            out[(a['id'], a['paket'])] = a['grund']
    return out


def offen(funde: list[dict], aus: dict) -> list[dict]:
    return [f for f in funde if not any((i, f['paket']) in aus for i in [f['id'], *f['auch']])]


def bericht(funde: list[dict], angenommen: int, geprueft: int) -> str:
    z = [f'{geprueft} Fremdpakete geprüft, {len(funde)} Meldungen offen, {angenommen} bewusst angenommen.', '']
    if funde:
        z += ['| Paket | Version | Meldung | Datei |', '| --- | --- | --- | --- |']
        z += [f'| {f["paket"]} | {f["version"]} | {f["id"]} | {", ".join(f["dateien"])} |' for f in sorted(funde, key=lambda f: (f['paket'], f['id']))]
    return '\n'.join(z) + '\n'


def main(argv: list[str]) -> int:
    p = argparse.ArgumentParser(description='Fremdpakete auf bekannte Sicherheitslücken prüfen')
    p.add_argument('--go', action='store_true')
    p.add_argument('--bericht')
    p.add_argument('--ausgabe')
    a = p.parse_args(argv)
    pakete = bestand()
    funde = osv(pakete) + (go_pruefen() if a.go else [])
    rest = offen(funde, ausnahmen(json.loads(AUSNAHMEN.read_text(encoding='utf-8')), datetime.date.today()))
    text = bericht(rest, len(funde) - len(rest), len(pakete))
    print(text)
    if a.bericht:
        with open(a.bericht, 'a', encoding='utf-8') as f:
            f.write(text)
    if a.ausgabe:
        with open(a.ausgabe, 'a', encoding='utf-8') as f:
            f.write(f'funde={len(rest)}\n')
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
