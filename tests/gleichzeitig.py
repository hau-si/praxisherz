#!/usr/bin/env python3
"""Python-Tests eines Ordners auf mehrere Prozesse verteilt: python3 -B tests/gleichzeitig.py tests/core [große_datei …]

Je Testdatei ein Prozess, genannte große Dateien je Klasse einer; so viele zugleich wie Prozessorkerne, höchstens vier. Am Ende wird
nachgezählt: Es müssen genau so viele Tests gelaufen sein, wie „unittest discover“ in dem Ordner findet."""
import concurrent.futures
import os
import re
import subprocess
import sys
import unittest
from pathlib import Path


def klassen(suite, gefunden: dict) -> dict:
    """Anzahl der Tests je (Datei, Klasse)."""
    for t in suite:
        if isinstance(t, unittest.TestSuite):
            klassen(t, gefunden)
        else:
            name = (type(t).__module__, type(t).__name__)
            gefunden[name] = gefunden.get(name, 0) + 1
    return gefunden


def main(ordner: str, gross: list[str]) -> int:
    ordner = str(Path(ordner).resolve())
    os.chdir(ordner)
    lader = unittest.TestLoader()
    gefunden = klassen(lader.discover('.'), {})
    if lader.errors:
        print('\n'.join(lader.errors))
        return 1
    dateien = {d for d, _ in gefunden}
    if unbekannt := set(gross) - dateien:
        print('Unbekannte Testdatei:', *sorted(unbekannt))
        return 1
    teile: dict[str, int] = {}
    for (datei, klasse), n in gefunden.items():
        teil = f'{datei}.{klasse}' if datei in gross else datei
        teile[teil] = teile.get(teil, 0) + n
    # Das Größte zuerst, dann füllen die kleinen die Lücken.
    reihenfolge = sorted(teile, key=lambda t: (t.split('.')[0] not in gross, -teile[t], t))

    def lauf(teil: str):
        return teil, subprocess.run([sys.executable, '-B', '-m', 'unittest', teil], stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True, errors='replace')

    rot, gelaufen = [], 0
    with concurrent.futures.ThreadPoolExecutor(min(4, os.cpu_count() or 1)) as pool:
        for teil, r in pool.map(lauf, reihenfolge):
            print(f'-- {teil}\n{r.stdout.rstrip()}', flush=True)
            m = re.findall(r'^Ran (\d+) tests? in ', r.stdout, re.M)
            n = int(m[-1]) if m else 0
            gelaufen += n
            if r.returncode or n != teile[teil]:
                rot.append(f'{teil} (Ende {r.returncode}, {n} von {teile[teil]} Tests)')
    print(f'\n{gelaufen} von {sum(teile.values())} Tests in {len(teile)} Teilen gelaufen.')
    if rot:
        print('FEHLGESCHLAGEN:', *rot, sep='\n  ')
    return 1 if rot else 0


if __name__ == '__main__':
    if len(sys.argv) < 2:
        sys.exit(__doc__)
    sys.exit(main(sys.argv[1], sys.argv[2:]))
