#!/usr/bin/env python3
"""Praxisherz: neueste Basis für fertige VM und Start-ISO holen (läuft in den Workflows vm.yml und iso.yml mit deren Zugriffstoken).

  basis_holen.py ZIELORDNER [--kanal stabil|beta] [--fehlt-erlaubt]

Legt core-<version>.tar.gz, .manifest.json und (falls vorhanden) .manifest.json.sig in den Zielordner. Die Auswahl ist dieselbe wie beim
ersten Start (iso/holen.py): Kanal stabil = neueste Endversion, ohne Endversion die neueste Vorabversion. vm/bauen.sh legt den Ordner
unter /usr/share/praxisherz-iso/basis ins Abbild; der erste Start installiert daraus ohne Download.
Mit --fehlt-erlaubt ist ein fehlendes Release kein Fehler: Der Zielordner entsteht dann nicht, und der Workflow überspringt den Bau.
"""
from __future__ import annotations

import argparse
import json
import os
import sys
import urllib.request
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'iso'))
import holen  # noqa: E402

API = os.environ.get('PRAXISHERZ_API', 'https://api.github.com')
REPO = os.environ.get('GITHUB_REPOSITORY', 'hau-si/praxisherz')


def anfrage(url: str, accept: str) -> bytes:
    kopf = {'Accept': accept, 'User-Agent': 'praxisherz-vm'}
    token = os.environ.get('GH_TOKEN', '')
    if token:
        kopf['Authorization'] = f'Bearer {token}'
    with urllib.request.urlopen(urllib.request.Request(url, headers=kopf), timeout=120) as r:
        return r.read(holen.MAX_ARCHIV + 1)


def waehlen(releases: list, kanal: str) -> dict:
    rel = holen.neuestes_release(releases, kanal) or (holen.neuestes_release(releases, 'beta') if kanal == 'stabil' else None)
    if rel is None:
        raise SystemExit(f'Kein Release der Basis im Kanal „{kanal}“.')
    return rel


def main(argv: list[str]) -> int:
    p = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    p.add_argument('ziel')
    p.add_argument('--kanal', choices=('stabil', 'beta'), default='stabil')
    p.add_argument('--fehlt-erlaubt', action='store_true')
    a = p.parse_args(argv)
    releases = json.loads(anfrage(f'{API}/repos/{REPO}/releases?per_page=100', 'application/vnd.github+json'))
    if a.fehlt_erlaubt and holen.neuestes_release(releases, 'beta') is None and holen.neuestes_release(releases, a.kanal) is None:
        print('::notice::Noch kein Release der Basis vorhanden: Es wird nichts gebaut. Nach dem ersten Release bitte diesen Workflow von Hand starten.')
        return 0
    rel = waehlen(releases, a.kanal)
    version = str(rel['tag_name'])[len('core-v'):]
    ziel = Path(a.ziel)
    ziel.mkdir(parents=True, exist_ok=True)
    namen = {f'core-{version}.tar.gz', f'core-{version}.manifest.json', f'core-{version}.manifest.json.sig'}
    for asset in rel.get('assets', []):
        if asset.get('name') in namen:
            # Über die API-Adresse des Assets mit Token: ohne die engen Grenzen für Abfragen ohne Anmeldung.
            (ziel / asset['name']).write_bytes(anfrage(asset['url'], 'application/octet-stream'))
    if not (ziel / f'core-{version}.tar.gz').is_file() or not (ziel / f'core-{version}.manifest.json').is_file():
        raise SystemExit(f'Release {version} ist unvollständig.')
    print(f'Basis {version} für das Abbild geholt.')
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
