"""Sparsam schreiben (docs/SPARSAM-SCHREIBEN.md): Zeitgeber und Dienste aller Module und der Basis, dazu der Leerlauf jedes Moduls mit Webseite.
Neue Module und Einheiten werden gefunden, nicht aufgezählt; nur eigene Hintergrundabfragen trägt ein Modul in ABFRAGEN ein."""
import contextlib
import http.cookiejar
import json
import os
import re
import shutil
import socket
import sqlite3
import subprocess
import sys
import tempfile
import time
import tomllib
import unittest
import urllib.error
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))
from praxisherz import module, protokoll  # noqa: E402

KASSE = ('open_inbox', 'processed', 'day_stats')
# Was die Seiten eines Moduls von selbst wiederholt abfragen: Zahl der Stellen mit „X-Praxisherz-Hintergrund“ in public/assets, dann die Adressen
# (mit Körper = POST). Stellen, die nur nach einem Klick oder zu einem gewählten Patienten fragen, zählen mit, brauchen aber keine Adresse.
ABFRAGEN = {
    'auswertung': (1, ['/sicherung/stand', '/patienten/stand', '/patienten', '/patienten/suche?g=geriatrie']),
    'dokumente': (1, ['/stand', '/ausgang/stand']),
    'doku': (2, [('/nachsehen', {'s': '00000000000000000000000000004711'})]),
    'fragebogen': (4, []),      # nur zum gewählten Patienten und solange ein Koppel-Code angezeigt wird
    'kalender': (2, ['/stand', '/telefonliste/stand']),
    'kasse': (4, ['/eingang-stand', *(('/api.php', {'action': a}) for a in KASSE)]),
    'qm': (1, ['/besprechung/stand?b=2']),
    'signatur': (1, ['/pad-vorschau/1.json']),
    'sono': (2, ['/bilder-zahl?id=3', '/bilder-stand?id=3', ('/holen-stand?id=3', {})]),
    'tasks': (1, ['/team']),
    'telefon': (6, ['/vorgaenge/live?bereich=offen&offen=0', '/leiste', '/anrufe/stand', '/anrufe/liste', '/anrufe/marke', ('/fenster/letzte', {})]),
}
PAUSE = 10      # Sekunden zwischen den beiden Durchgängen: länger als die üblichen Zwischenspeicher, damit auch deren Erneuern auffällt


def einheiten(endung: str) -> list[Path]:
    return sorted(f for o in ('installer/vorlagen', *(f'modules/{m}/systemd' for m in os.listdir(ROOT / 'modules'))) for f in (ROOT / o).glob(f'praxisherz-*.{endung}'))


def takt(text: str) -> int:
    """Kürzester Abstand in Sekunden; alles ab einer Stunde zählt als eine Stunde."""
    einheit = {'s': 1, 'sec': 1, '': 1, 'min': 60, 'h': 3600}
    werte = [int(z) * einheit.get(e, 3600) for z, e in re.findall(r'^OnUnit(?:Active|Inactive)Sec=(\d+)\s*([a-z]*)$', text, re.M)]
    for k in re.findall(r'^OnCalendar=(.*)$', text, re.M):
        stunde, minute, sekunde = (k.split()[-1].split(':') + ['00'])[:3] if ':' in k else ('0', '0', '0')
        for feld, laenge in ((sekunde, 1), (minute, 60)):
            schritt = re.search(r'/(\d+)', feld)
            if '*' in feld or schritt or ',' in feld:
                werte.append(laenge * int(schritt[1]) if schritt else laenge)
    if re.search(r'^OnCalendar=minutely', text, re.M):
        werte.append(60)
    return min([3600, *werte])


class Einheiten(unittest.TestCase):
    def test_journal(self):
        """Der Zusatz der Basis nimmt allen Diensten die Startzeilen ab; keine Einheit hebt das wieder auf, und wer oft läuft, bringt es selbst mit."""
        self.assertIn('LogLevelMax=notice', protokoll.DIENSTE)
        oft = {f.with_suffix('.service').name for f in einheiten('timer') if takt(f.read_text()) < 300}
        for f in einheiten('service'):
            with self.subTest(dienst=f.name):
                text = f.read_text()
                self.assertNotRegex(text, r'(?m)^LogLevelMax=(info|debug|[67])$', 'schreibt Startzeilen ins Journal')
                if f.name in oft:
                    self.assertRegex(text, r'(?m)^LogLevelMax=(notice|warning|err)$', 'läuft öfter als alle fünf Minuten: „LogLevelMax=notice“ fehlt')

    def test_takt(self):
        """Öfter als stündlich nur mit Begründung („# Takt: …“) und mit einer Bedingung, die den Lauf erspart, oder „# Ohne Bedingung: …“."""
        for f in einheiten('timer'):
            text = f.read_text()
            if takt(text) >= 3600:
                continue
            with self.subTest(zeitgeber=f.name):
                self.assertRegex(text, r'(?m)^# Takt: .{20,}', 'Begründung fehlt')
                ziel = re.search(r'^Unit=(\S+)', text, re.M)
                dienst = f.with_name(ziel[1]) if ziel else f.with_suffix('.service')
                if not re.search(r'^Condition\w+=', dienst.read_text(), re.M):
                    self.assertRegex(text, r'(?m)^# Ohne Bedingung: .{20,}', f'{dienst.name} hat keine Condition…=')

    def test_vorhanden(self):
        for f in (ROOT / 'modules').glob('*/module.toml'):
            for name in tomllib.loads(f.read_text(encoding='utf-8'))['system'].get('services', []):
                self.assertTrue((f.parent / 'systemd' / name).is_file(), f'{name} steht in module.toml, die Datei fehlt')

    def test_arbeitsspeicher_erreichbar(self):
        self.assertIn(':/run/praxisherz/probe/:', module.fpm_conf({'module': {'id': 'probe'}}), 'PraxisherzModul::fluechtig() fiele sonst still auf die Platte zurück')

    def test_takt_lesen(self):
        for zeile, soll in (('OnUnitActiveSec=60s', 60), ('OnUnitInactiveSec=15s', 15), ('OnUnitActiveSec=10min', 600), ('OnCalendar=*:0/5', 300), ('OnCalendar=*-*-* *:*:00', 60),
                            ('OnCalendar=*-*-* *:07', 3600), ('OnCalendar=hourly', 3600), ('OnCalendar=*-*-* 02:10:00', 3600), ('OnCalendar=*:0,30', 60)):
            self.assertEqual(takt(zeile), soll, zeile)


@unittest.skipUnless(shutil.which('php'), 'php fehlt')
class Leerlauf(unittest.TestCase):
    """Zweimal dieselben Abfragen, ohne dass etwas geschieht: Beim zweiten Mal wird keine Datei angefasst und in keiner Datenbank etwas geschrieben."""
    @classmethod
    def setUpClass(cls):
        d = tempfile.TemporaryDirectory(prefix='ph-sparsam-')
        cls.addClassCleanup(d.cleanup)
        cls.daten = Path(d.name)
        fluechtig = tempfile.TemporaryDirectory(prefix='ph-sparsam-run-')      # steht für /run: wird nicht verglichen
        cls.addClassCleanup(fluechtig.cleanup)
        for m in os.listdir(ROOT / 'modules'):
            os.mkdir(f'{fluechtig.name}/{m}')
        env = dict(os.environ, PRAXISHERZ_FLUECHTIG=fluechtig.name, VORSCHAU_DATEN=d.name, VORSCHAU_KASSE=f'{d.name}/kasse', OMP_THREAD_LIMIT='1')
        for ordner, ziel in (('modul-vorschau', d.name), ('kasse-vorschau', f'{d.name}/kasse')):
            subprocess.run(['php', f'scripts/{ordner}/init.php'], cwd=ROOT, env=env | {'VORSCHAU_DATEN': ziel}, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0))
            port = s.getsockname()[1]
        cls.url = f'http://127.0.0.1:{port}'
        server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        cls.addClassCleanup(server.wait)
        cls.addClassCleanup(server.kill)
        for _ in range(100):
            with contextlib.suppress(OSError):
                socket.create_connection(('127.0.0.1', port), timeout=0.2).close()
                break
            time.sleep(0.1)
        cls.browser = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

    def hole(self, pfad: str, koerper: dict | None = None) -> int:
        kopf = {'X-Praxisherz-Hintergrund': '1', 'X-Praxisherz-Csrf': 'x', 'Accept': 'application/json'}
        if koerper is not None:
            kopf['Content-Type'] = 'application/json'
        try:
            with self.browser.open(urllib.request.Request(self.url + pfad, headers=kopf, data=None if koerper is None else json.dumps(koerper).encode()), timeout=60) as a:
                a.read()
                return a.status
        except urllib.error.HTTPError as e:
            return e.code

    def stand(self, offen: dict) -> dict:
        """Je Datei Nummer, Zeit und Größe (auch gleicher Inhalt neu geschrieben zählt); je Datenbank data_version, gelesen über eine offen gehaltene Verbindung."""
        s = {}
        for ordner, _, namen in os.walk(self.daten):
            for name in namen:
                p = f'{ordner}/{name}'
                if name.endswith(('-wal', '-shm', '-journal')):
                    continue
                with contextlib.suppress(FileNotFoundError):
                    st = os.stat(p)
                    if p not in offen:
                        with open(p, 'rb') as f:
                            offen[p] = sqlite3.connect(p) if f.read(15) == b'SQLite format 3' else None
                    s[p] = offen[p].execute('PRAGMA data_version').fetchone()[0] if offen[p] else (st.st_ino, st.st_mtime_ns, st.st_size)
        return s

    def test_module(self):
        alle = {}
        for f in sorted((ROOT / 'modules').glob('*/module.toml')):
            if (web := tomllib.loads(f.read_text(encoding='utf-8')).get('web')) and (f.parent / 'public').is_dir():
                stellen = sum(j.read_text(encoding='utf-8').count('X-Praxisherz-Hintergrund\'') for j in (f.parent / 'public' / 'assets').glob('*.js'))
                zahl, adressen = ABFRAGEN.get(f.parent.name, (0, []))
                with self.subTest(modul=f.parent.name):
                    self.assertEqual(stellen, zahl, 'Hintergrundabfrage dazugekommen oder entfallen: ABFRAGEN in tests/core/test_sparsam.py nachziehen')
                alle[f.parent.name] = [(web['path'].rstrip('/') + p, k) for p, k in
                                         (a if isinstance(a, tuple) else (a, None) for a in ('/', *(['/hinweise'] if web.get('hinweise') else []), *adressen))]
        time.sleep(3)           # Verzeichnis::fassung() merkt sich nichts, solange die eben angelegte Datei jünger als zwei Sekunden ist
        for _ in range(2):      # Der erste Aufruf darf einrichten, der zweite dessen Folgen nachziehen
            for name, abfragen in alle.items():
                for pfad, koerper in abfragen:
                    with self.subTest(modul=name, pfad=pfad):
                        self.assertEqual(self.hole(pfad, koerper), 200, 'Vorschau (scripts/modul-vorschau) oder ABFRAGEN passen nicht')
        time.sleep(PAUSE)
        offen: dict = {}
        self.addCleanup(lambda: [v.close() for v in offen.values() if v])
        vorher = self.stand(offen)
        for name, abfragen in alle.items():
            for pfad, koerper in abfragen:
                self.hole(pfad, koerper)
                nachher = self.stand(offen)
                with self.subTest(modul=name, pfad=pfad):
                    anders = [p.removeprefix(f'{self.daten}/') for p in sorted(vorher.keys() | nachher.keys()) if vorher.get(p) != nachher.get(p)]
                    self.assertEqual(anders, [], 'schreibt, obwohl nichts geschah')
                vorher = nachher


if __name__ == '__main__':
    unittest.main()
