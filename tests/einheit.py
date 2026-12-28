#!/usr/bin/env python3
"""Eine Python-Testdatei ausführen und nachzählen (aufgerufen von tests/laeufer.py).

    python3 -B tests/einheit.py [--ergebnis <datei>] <modul> [<Klasse> …]    <modul> wie bei „python3 -m unittest“, bezogen auf den Arbeitsordner
    python3 -B tests/einheit.py --zaehlen <modul>                            {Klasse: Anzahl der Tests} als JSON

Ausgabe wie bei unittest, dazu je übersprungenem Test der Grund. Das Ergebnis (gefunden, gelaufen, übersprungen, rot) wird erst ganz am Ende
geschrieben: Endet der Prozess vorzeitig, fehlt es, und der Läufer meldet die Datei als rot."""
import json
import os
import sys
import unittest

sys.path[0] = os.getcwd()      # nicht tests/, sondern der Arbeitsordner – wie bei „python3 -m unittest“


def tests(suite):
    for t in suite:
        if isinstance(t, unittest.TestSuite):
            yield from tests(t)
        else:
            yield t


class Ergebnis(unittest.TextTestResult):
    """Merkt sich jeden Test, der begonnen hat."""

    def __init__(self, *a, **k):
        super().__init__(*a, **k)
        self.begonnen = 0

    def startTest(self, test):
        self.begonnen += 1
        super().startTest(test)


def main(args: list[str]) -> int:
    ziel = ''
    zaehlen = args[:1] == ['--zaehlen']
    if zaehlen:
        args = args[1:]
    if args[:1] == ['--ergebnis']:
        ziel, args = args[1], args[2:]
    if not args:
        sys.exit(__doc__)
    lader = unittest.TestLoader()
    namen = [f'{args[0]}.{k}' for k in args[1:]] or args[:1]
    suite = lader.loadTestsFromNames(namen)
    alle = list(tests(suite))
    if zaehlen:
        if lader.errors:
            print('\n'.join(lader.errors), file=sys.stderr)
            return 1
        je: dict[str, int] = {}
        for t in alle:
            je[type(t).__name__] = je.get(type(t).__name__, 0) + 1
        print(json.dumps(je))
        return 0
    r = unittest.TextTestRunner(resultclass=Ergebnis, warnings=None if sys.warnoptions else 'default').run(suite)
    ueber = [[str(t), grund] for t, grund in r.skipped]
    # Überspringt sich eine ganze Klasse (setUpClass), beginnt keiner ihrer Tests; sie zählen dann als übersprungen, nicht als verloren.
    klassen: dict[str, int] = {}
    for t in alle:
        name = f'{type(t).__module__}.{type(t).__qualname__}'
        klassen[name] = klassen.get(name, 0) + 1
    ohne = 0
    for name, _ in ueber:
        if name.startswith('setUpModule'):
            ohne += len(alle)
        elif name.startswith('setUpClass'):
            ohne += klassen.get(name.partition('(')[2].rstrip(')'), 0)
    for grund in sorted({g for _, g in ueber}):
        print(f'übersprungen ({sum(1 for _, g in ueber if g == grund)}): {grund}', file=sys.stderr)
    fehlt = len(alle) - r.begonnen - ohne
    gut = r.wasSuccessful() and alle and not fehlt
    if not alle:
        print('Kein Test in dieser Datei.', file=sys.stderr)
    if fehlt and r.wasSuccessful():
        print(f'Nur {r.begonnen + ohne} von {len(alle)} Tests gelaufen.', file=sys.stderr)
    if ziel:
        with open(ziel, 'w', encoding='utf-8') as f:
            json.dump({'gefunden': len(alle), 'gelaufen': r.begonnen, 'uebersprungen': ueber, 'gut': bool(gut)}, f)
    return 0 if gut else 1


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
