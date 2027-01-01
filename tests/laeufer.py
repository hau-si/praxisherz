#!/usr/bin/env python3
"""Führt die Tests aus tests/aufgaben.py aus, mehrere zugleich. Aufruf über tests/run-all.sh:

    bash tests/run-all.sh                       alles
    bash tests/run-all.sh kern telefon          nur diese Gruppen
    bash tests/run-all.sh --nur kalender        nur Aufgaben, deren Name „kalender“ enthält (mehrfach möglich)
    bash tests/run-all.sh --liste [gruppe …]    nur zeigen, was laufen würde
    bash tests/run-all.sh --dauer [gruppe …]    danach die gemessenen Zeiten nach tests/dauer.txt schreiben
    PLAETZE=2 bash tests/run-all.sh             höchstens zwei Aufgaben zugleich (sonst anderthalbmal so viele wie Prozessorkerne, höchstens acht; auf GitHub so viele wie Kerne)

Regeln:
- Die Ausgabe jeder Aufgabe wird gesammelt und am Stück gedruckt, nie vermischt; rote Aufgaben stehen am Ende noch einmal vollständig.
- Eine rote Aufgabe hält die anderen nicht auf; am Ende ist der ganze Lauf rot (Ende 1).
- Nachgezählt wird zweimal: Jede Aufgabe muss gelaufen sein, und in jeder Python-Datei müssen so viele Tests laufen, wie sie enthält (tests/einheit.py).
  Ein PHP-Test, der ohne jede Ausgabe endet, gilt als nicht gelaufen.
- Übersprungenes steht am Ende mit Grund. Mit PRUEFWERKZEUGE=pflicht (GitHub) ist es rot, außer in den Fällen aus DARF_FEHLEN.
- Jede Aufgabe hat ihren eigenen Ordner für Zwischendateien (TMPDIR), ihre eigene Prozessgruppe und eine Zeitgrenze."""
import contextlib
import json
import os
import re
import shutil
import signal
import socket
import subprocess
import sys
import tempfile
import threading
import time
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import aufgaben  # noqa: E402
from aufgaben import DAUER, GRUPPEN, JE_KLASSE, ROOT, Aufgabe  # noqa: E402

GRENZE = 20 * 60        # Sekunden je Aufgabe
# Was auf GitHub fehlen darf (Teil des Grundes). Alles andere, was sich dort überspringt, macht den Lauf rot.
DARF_FEHLEN = {
    'nft oder root-Rechte fehlen': 'läuft dort in einem eigenen Schritt mit sudo', 'nft ohne Rechte': 'läuft dort in einem eigenen Schritt mit sudo',
    'nur als root mit systemd-creds': 'läuft dort in einem eigenen Schritt mit sudo', 'darf nichts einhängen': 'läuft dort in einem eigenen Schritt mit sudo',
    'braucht root': 'läuft im Container mit Ubuntu 26.04 als root', 'GTK oder Xvfb fehlt': 'Symbol unter Linux, nur am eigenen Rechner',
    'zxing-cpp': 'nur für die Entwicklung', 'icalendar fehlt': 'nur für die Entwicklung',
    'cryptography ohne ML-KEM': 'je nach Fassung der Bibliothek; der Python-Weg läuft immer', 'nur mit nachgebautem restic': 'mit echtem restic läuft der Rest der Datei',
    'Der Kalender zieht den Kopf noch nach': 'noch nicht gebaut',
    'PRAXISHERZ_ZUSATZ': 'echte Zusatzinhalte liegen nicht im Repository; erfundene prüfen beispielpakete.php und zusatzinhalte.php',
    'Asterisk, nginx, PHP oder Chromium fehlt': 'Gespräche im Browser: brauchen den Chromium von Playwright, bisher nur am eigenen Rechner',
}


class Lauf:
    """Ergebnis einer Aufgabe."""

    def __init__(self, a: Aufgabe):
        self.a, self.sekunden, self.ausgabe, self.gruende, self.tests, self.uebersprungen = a, 0.0, '', [], 0, []


def anzahl(n: int, eins: str, viele: str) -> str:
    return f'{n} {eins if n == 1 else viele}'


def zeit(s: float) -> str:
    return f'{int(s) // 60} min {int(s) % 60:02d} s' if s >= 60 else f'{s:.1f} s'.replace('.', ',')


def je_klasse(liste: list[Aufgabe]) -> list[Aufgabe]:
    """Große Dateien in Aufgaben je Klasse zerlegen; zusammen sind es wieder alle Tests der Datei."""
    neu = []
    for a in liste:
        if a.name not in JE_KLASSE:
            neu.append(a)
            continue
        r = subprocess.run([sys.executable, '-B', str(ROOT / 'tests/einheit.py'), '--zaehlen', a.modul], cwd=ROOT / a.ordner, capture_output=True, text=True)
        if r.returncode:        # lässt sich nicht laden: als Ganzes laufen lassen, dann steht der Fehler im Protokoll
            neu.append(a)
            continue
        klassen = json.loads(r.stdout.splitlines()[-1])
        gemessen = aufgaben.dauern()
        for k, n in klassen.items():
            name = f'{a.name} {k}'
            neu.append(Aufgabe(name, a.gruppe, [], a.ordner, a.umgebung, a.modul, k, a.sperre, a.allein, a.fehlt, gemessen.get(name, a.dauer * n / sum(klassen.values()))))
    return neu


def node_playwright(ordner: Path) -> str:
    """Einige Browser-Tests steuern den Browser aus Node. Fehlt dort Playwright, nimmt dieser Ordner (für NODE_PATH) das Paket, das Playwright für Python
    mitbringt, mit dem installierten Chrome. Sonst übersprangen sich diese Tests auf GitHub still. '' = nicht nötig oder nicht möglich."""
    if not shutil.which('node') or not subprocess.run(['node', '-e', "require('playwright')"], capture_output=True, cwd=ROOT / 'tests/browser').returncode:
        return ''
    r = subprocess.run([sys.executable, '-c', 'import os, playwright; print(os.path.dirname(playwright.__file__))'], capture_output=True, text=True)
    paket = Path(r.stdout.strip() or '/gibt-es-nicht') / 'driver' / 'package'
    if not (paket / 'index.js').is_file():
        return ''
    browser = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)
    ziel = ordner / 'node' / 'playwright'
    ziel.mkdir(parents=True)
    (ziel / 'index.js').write_text(f'const p = require({json.dumps(str(paket))}); const start = p.chromium.launch.bind(p.chromium);\n'
                                   f'p.chromium.launch = (o) => start({{...{json.dumps({"executablePath": browser} if browser else {})}, ...o}});\nmodule.exports = p;\n')
    return str(ziel.parent)


def port_frei(port: int, warten: float = 30) -> bool:
    ende = time.monotonic() + warten
    while True:
        with socket.socket() as s:
            if s.connect_ex(('127.0.0.1', port)):
                return True
        if time.monotonic() > ende:
            return False
        time.sleep(0.5)


def ausfuehren(a: Aufgabe, tmp: Path, grundlage: dict[str, str]) -> Lauf:
    lauf = Lauf(a)
    if a.fehlt:
        lauf.uebersprungen = [[a.name, f'{a.fehlt} fehlt']]
        lauf.ausgabe = f'{a.fehlt} fehlt – übersprungen.\n'
        return lauf
    start = time.monotonic()
    if a.sperre == 'asterisk' and not port_frei(5038):
        lauf.ausgabe = 'Port 5038 (Steuerung von Asterisk) ist auf diesem Rechner belegt, die Tests würden sich still überspringen.\n'
        lauf.gruende = ['Port 5038 belegt']
        return lauf
    tmp.mkdir(0o711)             # wie /tmp für andere betretbar: nginx arbeitet als eigener Benutzer in den Ordnern der Tests
    ergebnis = tmp / 'ergebnis.json'
    befehl = [sys.executable, '-B', str(ROOT / 'tests/einheit.py'), '--ergebnis', str(ergebnis), a.modul, *([a.klasse] if a.klasse else [])] if a.modul else a.befehl
    (tmp / 't').mkdir()
    env = {**grundlage, 'TMPDIR': str(tmp / 't'), **a.umgebung}
    with open(tmp / 'ausgabe', 'w+b') as f:
        p = subprocess.Popen(befehl, cwd=ROOT / a.ordner, env=env, stdin=subprocess.DEVNULL, stdout=f, stderr=subprocess.STDOUT, start_new_session=True)
        try:
            code = p.wait(GRENZE)
        except subprocess.TimeoutExpired:
            code = None
            lauf.gruende.append(f'nach {zeit(GRENZE)} abgebrochen')
        finally:
            gruppe_beenden(p, sofort=code is not None)
            reste_beenden(tmp)
        f.seek(0)
        lauf.ausgabe = f.read().decode('utf-8', 'replace')
    lauf.sekunden = time.monotonic() - start
    if code:
        lauf.gruende.append(f'Ende {code}')
    if a.modul:
        try:
            e = json.loads(ergebnis.read_text(encoding='utf-8'))
            lauf.tests, lauf.uebersprungen = e['gelaufen'], e['uebersprungen']
            if not e['gut'] and not code:
                lauf.gruende.append('nicht alle Tests gelaufen')
        except (OSError, ValueError):
            lauf.gruende.append('vorzeitig beendet, Ergebnis fehlt')
    else:
        lauf.uebersprungen = [[a.name, z.strip()] for z in lauf.ausgabe.splitlines() if re.search(r'übersprungen\b', z)]
        if not lauf.ausgabe.strip() and a.befehl[0] in ('php', 'node'):
            lauf.gruende.append('ohne jede Ausgabe beendet')
    shutil.rmtree(tmp, ignore_errors=True)
    return lauf


def gruppe_beenden(p: subprocess.Popen, sofort: bool) -> None:
    """Was der Test an eigenen Prozessen übrig gelassen hat, beenden (nur seine eigene Prozessgruppe)."""
    for zeichen in ((signal.SIGKILL,) if sofort else (signal.SIGTERM, signal.SIGKILL)):
        try:
            os.killpg(p.pid, zeichen)
        except ProcessLookupError:
            break
        if zeichen == signal.SIGTERM:
            time.sleep(3)
    p.wait()


def reste_beenden(tmp: Path) -> None:
    """Server, die ein Test in eigener Prozessgruppe gestartet und nicht beendet hat: Man erkennt sie am Ordner dieser Aufgabe (TMPDIR)."""
    marke = f'\0TMPDIR={tmp}/'.encode()
    for d in Path('/proc').glob('[0-9]*/environ'):
        with contextlib.suppress(OSError):          # schon zu Ende oder nicht unserer
            if marke in b'\0' + d.read_bytes():
                os.kill(int(d.parent.name), signal.SIGKILL)


def verteilen(liste: list[Aufgabe], plaetze: int, tmp: Path, env: dict[str, str], fertig) -> None:
    """Langes zuerst; gesperrte Aufgaben warten aufeinander; „allein“ läuft, wenn sonst nichts mehr läuft."""
    offen = sorted(liste, key=lambda a: (bool(a.allein), -a.dauer, a.name))
    # Eine Kette gesperrter Aufgaben dauert zusammen so lange wie ihre Summe und beginnt deshalb zuerst.
    ketten = {s: sum(a.dauer for a in liste if a.sperre == s) for s in {a.sperre for a in liste if a.sperre}}
    offen.sort(key=lambda a: (bool(a.allein), -max(a.dauer, ketten.get(a.sperre, 0))))
    lage, belegt, laufend, fehler = threading.Condition(), set(), [0], []

    def arbeiter(platz: int) -> None:
        while True:
            with lage:
                while True:
                    if not offen or fehler:
                        return
                    a = next((a for a in offen if a.sperre not in belegt and (not a.allein or not laufend[0])), None)
                    if a and not (a.allein and any(not b.allein for b in offen)):
                        break
                    lage.wait()
                offen.remove(a)
                laufend[0] += plaetze if a.allein else 1
                if a.sperre:
                    belegt.add(a.sperre)
            try:
                fertig(ausfuehren(a, tmp / str(nummer(a)), env))
            except BaseException as e:
                fehler.append(e)
                raise
            finally:
                with lage:
                    laufend[0] -= plaetze if a.allein else 1
                    belegt.discard(a.sperre)
                    lage.notify_all()

    def nummer(a: Aufgabe) -> int:
        return liste.index(a)

    faeden = [threading.Thread(target=arbeiter, args=(i,)) for i in range(plaetze)]
    try:
        for f in faeden:
            f.start()
        for f in faeden:
            f.join()
    except KeyboardInterrupt as e:              # abgebrochen: nichts Neues beginnen, Laufendes beenden
        fehler.append(e)
        while any(f.is_alive() for f in faeden):
            reste_beenden(tmp)
            time.sleep(0.2)
    if fehler:
        raise fehler[0]


def dauer_schreiben(laeufe: list[Lauf]) -> None:
    werte = aufgaben.dauern() | {x.a.name: round(x.sekunden, 1) for x in laeufe if not x.gruende and not x.a.fehlt}
    for d in JE_KLASSE:
        teile = [x.sekunden for x in laeufe if x.a.name.startswith(d + ' ')]
        if teile:
            werte[d] = round(sum(teile), 1)
    bekannt = {a.name for a in aufgaben.alle_aufgaben()}
    werte = {n: w for n, w in werte.items() if n in bekannt or n.split(' ')[0] in JE_KLASSE}
    DAUER.write_text('# Gemessene Sekunden je Aufgabe (bash tests/run-all.sh --dauer); nur für Reihenfolge und Aufteilung, siehe tests/aufgaben.py\n'
                     + ''.join(f'{w:.1f} {n}\n' for n, w in sorted(werte.items(), key=lambda t: (-t[1], t[0]))), encoding='utf-8')


def signale() -> None:
    """Abbruch (Strg+C, kill) beendet auch die laufenden Tests. Im Hintergrund gestartet ist SIGINT sonst abgeschaltet, das erbten die Tests:
    Der Test, der restic mit SIGINT freundlich beendet, war dann rot."""
    def abbruch(*_: object) -> None:
        raise KeyboardInterrupt
    signal.signal(signal.SIGINT, abbruch)
    signal.signal(signal.SIGTERM, abbruch)


def main(args: list[str]) -> int:
    gruppen, nur, liste_nur, dauer = [], [], False, False
    while args:
        x = args.pop(0)
        if x == '--nur' and args:
            nur.append(args.pop(0))
        elif x == '--liste':
            liste_nur = True
        elif x == '--dauer':
            dauer = True
        elif x in GRUPPEN:
            gruppen.append(x)
        else:
            print(f'Unbekannte Gruppe: {x} (möglich: {" ".join(GRUPPEN)})')
            return 2
    alle = aufgaben.alle_aufgaben()
    gewaehlt = [a for a in alle if (not gruppen or a.gruppe in gruppen) and (not nur or any(n in a.name for n in nur))]
    if liste_nur:
        for a in sorted(gewaehlt, key=lambda a: (a.gruppe, -a.dauer)):
            print(f'{a.gruppe:9}{a.dauer:7.1f} s  {a.name}{"  (allein: " + a.allein + ")" if a.allein else ""}')
        return 0
    luecken = aufgaben.luecken()
    if luecken:
        print('Testdateien und tests/aufgaben.py passen nicht zusammen:', *luecken, sep='\n  ')
    if not gewaehlt:
        print('Keine Aufgabe passt.')
        return 1
    pflicht, kerne = os.environ.get('PRUEFWERKZEUGE') == 'pflicht', os.cpu_count() or 1
    # Viele Tests warten mehr, als sie rechnen. Auf GitHub sind die Gruppen klein und die Rechner langsam: dort lieber verlässlich als noch schneller.
    plaetze = max(1, int(os.environ.get('PLAETZE') or (kerne if pflicht else min(8, kerne * 3 // 2))))
    gut, laeufe = laufen(gewaehlt, plaetze, pflicht)
    if dauer:
        dauer_schreiben(laeufe)
    if luecken:
        print('\nTestdateien und tests/aufgaben.py passen nicht zusammen:', *luecken, sep='\n  ')
    if not gut or luecken:
        return 1
    print('Alle Tests grün.' if not gruppen and not nur else 'Grün: ' + ' '.join(gruppen or nur))
    return 0


def laufen(liste: list[Aufgabe], plaetze: int, pflicht: bool) -> tuple[bool, list[Lauf]]:
    """Alles ausführen und berichten; gut = jede Aufgabe gelaufen und keine rot."""
    gewaehlt = je_klasse(liste)
    laeufe: list[Lauf] = []
    drucken = threading.Lock()
    start = time.monotonic()

    def fertig(x: Lauf) -> None:
        if pflicht:
            fremd = sorted({g for _, g in x.uebersprungen if not any(d in g for d in DARF_FEHLEN)})
            x.gruende += [f'übersprungen, muss hier aber laufen: {g}' for g in fremd]
        with drucken:
            laeufe.append(x)
            print(f'\n== {"ROT: " if x.gruende else ""}{x.a.name} ({zeit(x.sekunden)}; {len(laeufe)} von {len(gewaehlt)})')
            print(x.ausgabe.rstrip() or '(keine Ausgabe)')
            if x.gruende:
                print('ROT:', '; '.join(x.gruende))
                text = (x.a.name + ' | ' + '; '.join(x.gruende) + '\n' + x.ausgabe[-3000:]).replace('%', '%25').replace('\r', '%0D').replace('\n', '%0A')
                print('::error title=Test::' + text)
            sys.stdout.flush()

    print(f'{anzahl(len(gewaehlt), "Aufgabe", "Aufgaben")}, {plaetze} zugleich.', flush=True)
    with tempfile.TemporaryDirectory(prefix='ph-', ignore_cleanup_errors=True) as t:
        os.chmod(t, 0o711)
        env = dict(os.environ)
        if any(a.gruppe.startswith('browser') for a in gewaehlt) and (node := node_playwright(Path(t))):
            env['NODE_PATH'] = ':'.join(filter(None, (node, env.get('NODE_PATH'))))
        verteilen(gewaehlt, plaetze, Path(t), env, fertig)
    gesamt = time.monotonic() - start

    print(f'\n== Ergebnis nach {zeit(gesamt)} (nacheinander wären es {zeit(sum(x.sekunden for x in laeufe))})')
    print('Am längsten: ' + ', '.join(f'{x.a.name} {zeit(x.sekunden)}' for x in sorted(laeufe, key=lambda x: -x.sekunden)[:8]))
    ueber: dict[str, int] = {}
    for x in laeufe:
        for _, g in x.uebersprungen:
            ueber[g] = ueber.get(g, 0) + 1
    if ueber:
        print('Übersprungen:', *(f'{n} × {g}' for g, n in sorted(ueber.items())), sep='\n  ')
    rot = [x for x in laeufe if x.gruende]
    fehlt = {a.name for a in gewaehlt} - {x.a.name for x in laeufe}
    print(f'{len(laeufe)} von {anzahl(len(gewaehlt), "Aufgabe", "Aufgaben")} gelaufen, darin {sum(x.tests for x in laeufe)} einzelne Python-Tests.')
    if rot:
        for x in rot:
            print(f'\n== ROT: {x.a.name}\n{x.ausgabe.rstrip()}')
        print('\nFEHLGESCHLAGEN:', *(f'{x.a.name} ({"; ".join(x.gruende)})' for x in rot), sep='\n  ')
    if fehlt:
        print('NICHT GELAUFEN:', *sorted(fehlt), sep='\n  ')
    return not rot and not fehlt, laeufe


if __name__ == '__main__':
    signale()
    try:
        sys.exit(main(sys.argv[1:]))
    except KeyboardInterrupt:
        print('\nAbgebrochen – kein Ergebnis.')
        sys.exit(130)
