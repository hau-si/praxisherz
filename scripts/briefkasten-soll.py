#!/usr/bin/env python3
"""Prüfsummen der öffentlichen Dateien des Briefkastens (briefkasten/public) in modules/fragebogen/briefkasten-soll.json.

Ohne Argument: Eintrag für die aktuelle Version von briefkasten/VERSION anlegen oder erneuern (ältere Versionen bleiben stehen).
Dazu die Kopien der Patientenseite für die Vorschau im Editor (modules/fragebogen/public/assets/patient.js|css, wortgleich mit formular.js|css).
Mit --pruefen: nur vergleichen (Exit 1 bei Abweichung); läuft in tests/run-all.sh.
"""
import hashlib
import json
import sys
from pathlib import Path

REPO = Path(__file__).resolve().parent.parent
DATEIEN = ['pq.js', 'formular.js', 'formular.css', 'bewertung.js', 'tablet.js', 'tablet.css', 'daten.js', 'daten.css', 'abmelden.js']
SOLL = REPO / 'modules' / 'fragebogen' / 'briefkasten-soll.json'

KOPIEN = {'formular.js': 'patient.js', 'formular.css': 'patient.css'}
ASSETS = REPO / 'modules' / 'fragebogen' / 'public' / 'assets'


def aktuell():
    version = (REPO / 'briefkasten' / 'VERSION').read_text(encoding='utf-8').strip()
    return version, {n: hashlib.sha256((REPO / 'briefkasten' / 'public' / n).read_bytes()).hexdigest() for n in DATEIEN}


def main() -> int:
    version, summen = aktuell()
    vorhanden = json.loads(SOLL.read_text(encoding='utf-8')) if SOLL.exists() else {}
    if '--pruefen' in sys.argv:
        if vorhanden.get(version) != summen:
            print(f'briefkasten-soll.json passt nicht zu briefkasten/public (Version {version}): python3 scripts/briefkasten-soll.py ausführen')
            return 1
        for quelle, ziel in KOPIEN.items():
            if not (ASSETS / ziel).exists() or (ASSETS / ziel).read_bytes() != (REPO / 'briefkasten' / 'public' / quelle).read_bytes():
                print(f'{ziel} (Vorschau im Editor) ist nicht gleich briefkasten/public/{quelle}: python3 scripts/briefkasten-soll.py ausführen')
                return 1
        return 0
    for quelle, ziel in KOPIEN.items():
        (ASSETS / ziel).write_bytes((REPO / 'briefkasten' / 'public' / quelle).read_bytes())
    vorhanden[version] = summen
    SOLL.write_text(json.dumps(vorhanden, indent=1, sort_keys=True) + '\n', encoding='utf-8')
    print(f'Prüfsummen für {version} eingetragen.')
    return 0


if __name__ == '__main__':
    sys.exit(main())
