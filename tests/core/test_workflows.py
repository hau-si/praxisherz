"""Prüft die GitHub-Workflows (.github/workflows): Schreibrecht nur im Veröffentlichungs-Job, dieselbe Prüfung (mit shellcheck
und ruff) vor jeder Veröffentlichung, kein Zugriffstoken im ausgecheckten Arbeitsordner."""
import re
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

try:
    import yaml
except ImportError:      # python3-yaml fehlt: am eigenen Rechner überspringen, auf GitHub ist es installiert
    yaml = None

ROOT = Path(__file__).resolve().parents[2]
WF = ROOT / '.github' / 'workflows'


def laden(name: str) -> dict:
    return yaml.safe_load((WF / name).read_text(encoding='utf-8'))


@unittest.skipIf(yaml is None, 'python3-yaml nicht installiert')
class Workflows(unittest.TestCase):
    def test_schreibrecht_nur_zum_veroeffentlichen(self):
        for name in ('beta.yml', 'release.yml'):
            w = laden(name)
            self.assertEqual(w['permissions'], {'contents': 'read'}, name)
            schreibend = [j for j, d in w['jobs'].items() if (d.get('permissions') or {}).get('contents') == 'write']
            self.assertEqual(schreibend, ['veroeffentlichen'], name)
            v = w['jobs']['veroeffentlichen']
            # Der Job mit Schreibrecht führt keinen Code aus dem Repository aus: kein Auschecken, keine Tests, kein Bauen.
            self.assertEqual([s.get('uses', '').split('@')[0] for s in v['steps'] if 'uses' in s], ['actions/download-artifact'], name)
            text = '\n'.join(s.get('run', '') for s in v['steps'])
            for verboten in ('run-all.sh', 'starter-bauen', 'release-bauen', 'python3', 'bash '):
                self.assertNotIn(verboten, text, name)
            self.assertIn('gh release create', text)
            self.assertIn('bauen', v['needs'])
            # Gebaut wird erst nach der Prüfung, und die Prüfung ist dieselbe wie bei jedem Push.
            self.assertIn('pruefung', w['jobs']['bauen']['needs'], name)
            self.assertEqual(w['jobs']['pruefung']['uses'], './.github/workflows/pruefung.yml', name)
            self.assertEqual(w['jobs']['pruefung'].get('permissions'), {'contents': 'read'}, name)

    def test_pruefung_ist_aufrufbar_und_hat_die_werkzeuge(self):
        w = laden('pruefung.yml')
        on = w.get('on', w.get(True))           # YAML liest „on“ als Wahrheitswert
        self.assertIn('workflow_call', on)
        self.assertEqual(w['permissions'], {'contents': 'read'})
        tests = w['jobs']['tests']
        self.assertEqual(tests['env']['PRUEFWERKZEUGE'], 'pflicht')
        text = '\n'.join(s.get('run', '') for s in tests['steps'])
        self.assertRegex(text, r'integration/pakete\.sh [^\n]*shellcheck')
        self.assertIn('ruff', text)
        self.assertIn('bash tests/run-all.sh "$GRUPPE"', text)
        # Ohne MariaDB überspringen sich die Tests der Akuttermine still
        db = [s for s in tests['steps'] if 'mariadb-server-core' in s.get('run', '')]
        self.assertEqual(len(db), 1)
        self.assertIn('php-mysql', db[0]['run'])
        lauf = (ROOT / 'tests' / 'run-all.sh').read_text(encoding='utf-8')
        for datei in ('modules/homepage/tests/termin-plugin.php', 'modules/homepage/tests/termin.php',
                      'tests/browser/test_termin_homepage.py', 'tests/browser/test_termin_link.py', 'tests/browser/test_termin_ablauf.py'):
            gruppe = re.findall(r'^if gruppe (\w+); then$', lauf[:lauf.index(datei)], re.M)[-1]
            self.assertIn(f"matrix.gruppe == '{gruppe}'", db[0]['if'], datei)

    def test_jede_gruppe_laeuft(self):
        """Die Gruppen aus tests/run-all.sh laufen auf GitHub alle, auf beiden Systemen und je genau einmal."""
        text = (ROOT / 'tests' / 'run-all.sh').read_text(encoding='utf-8')
        gruppen = re.search(r"^GRUPPEN='([^']+)'$", text, re.M).group(1).split()
        jobs = laden('pruefung.yml')['jobs']
        teile = 0
        for name, mehr in (('tests', []), ('ubuntu-26-04', ['nginx'])):
            s = jobs[name]['strategy']
            self.assertIs(s['fail-fast'], False, name)
            self.assertEqual(sorted(' '.join(s['matrix']['gruppe']).split()), sorted(gruppen + mehr), name)
            self.assertEqual(jobs[name]['env']['GRUPPE'], '${{ matrix.gruppe }}', name)
            teile += len(s['matrix']['gruppe'])
        self.assertLessEqual(teile, 10)          # Prüfung und Beta-Release laufen zugleich, GitHub erlaubt 20 Jobs
        self.assertIn('bash tests/integration/ubuntu-26-04.sh "${gruppen[@]}"', '\n'.join(x.get('run', '') for x in jobs['ubuntu-26-04']['steps']))
        self.assertIn('go test -v -run "Ton|Kanal|Gleiches|T2med" .', '\n'.join(x.get('run', '') for x in jobs['windows']['steps']))
        innen = (ROOT / 'tests' / 'integration' / 'ubuntu-26-04.sh').read_text(encoding='utf-8')
        self.assertIn('then bash tests/integration/nginx.sh < /dev/null; else bash tests/run-all.sh "$@" < /dev/null; fi', innen)

    def test_kein_token_im_arbeitsordner(self):
        for datei in sorted(WF.glob('*.yml')):
            w = yaml.safe_load(datei.read_text(encoding='utf-8'))
            for job, d in w['jobs'].items():
                for s in d.get('steps') or []:
                    if s.get('uses', '').startswith('actions/checkout@'):
                        self.assertIs((s.get('with') or {}).get('persist-credentials'), False, f'{datei.name}: {job}')

    def test_werte_aus_dem_lauf_nur_ueber_umgebungsvariablen(self):
        """Ausdrücke ${{ … }} nie direkt in Shell-Zeilen (Einschleusen über Tag- oder Dateinamen)."""
        for name in ('beta.yml', 'release.yml'):
            for job, d in laden(name)['jobs'].items():
                for s in d.get('steps') or []:
                    self.assertNotIn('${{', s.get('run', ''), f'{name}: {job}')


class Testlauf(unittest.TestCase):
    """tests/run-all.sh: Mit PRUEFWERKZEUGE=pflicht ist ein fehlendes Prüfwerkzeug ein Fehler, sonst nur ein Hinweis."""

    def funktion(self) -> str:
        text = (ROOT / 'tests' / 'run-all.sh').read_text(encoding='utf-8')
        m = re.search(r'^werkzeug_fehlt\(\) \{\n.*?^\}\n', text, re.M | re.S)
        self.assertIsNotNone(m)
        self.assertIn('ruff check --no-cache --select E,F,W,B --line-length 180', text)
        self.assertIn('werkzeug_fehlt ruff', text)
        self.assertIn('werkzeug_fehlt shellcheck', text)
        self.assertNotIn('Stilprüfung übersprungen', text)
        return m.group(0)

    def test_jeder_abschnitt_gehoert_zu_einer_gruppe(self):
        """Kein Abschnitt außerhalb eines Blocks „if gruppe …“, nur bekannte Gruppen, jede wird benutzt."""
        text = (ROOT / 'tests' / 'run-all.sh').read_text(encoding='utf-8')
        gruppen = re.search(r"^GRUPPEN='([^']+)'$", text, re.M).group(1).split()
        rumpf = text[text.index('\nif gruppe '):]
        bloecke = re.findall(r'^if gruppe ([a-z0-9 ]+); then\n(.*?)^fi$(?=\n\n)', rumpf, re.M | re.S)
        self.assertEqual({g for b in bloecke for g in b[0].split()}, set(gruppen))
        self.assertEqual(sum(len(re.findall(r"^ *step '", b[1], re.M)) for b in bloecke), len(re.findall(r"^ *step '", text, re.M)))
        rest = re.sub(r'^if gruppe [a-z0-9 ]+; then\n.*?^fi$(?=\n\n)', '', rumpf, flags=re.M | re.S).split()
        self.assertEqual(rest[:3], ['if', '[', '"$GEWAEHLT"'])          # übrig bleibt nur die Schlusszeile

    def test_gleichzeitig_zaehlt_nach(self):
        """tests/gleichzeitig.py: alles läuft, ein roter Test, eine kaputte Datei und eine Datei, die vorzeitig endet, fallen auf."""
        gut = 'import unittest\nclass A(unittest.TestCase):\n    def test_1(self): pass\nclass B(unittest.TestCase):\n    def test_2(self): %s\n'
        faelle = {'gut': ('pass', 0, '3 von 3 Tests in 3 Teilen'), 'rot': ('self.fail("x")', 1, 'test_a.B (Ende 1'),
                  'weg': ('import os; os._exit(0)', 1, '(Ende 0, 0 von 1 Tests)'), 'kaputt': ('((', 1, 'SyntaxError')}
        for name, (rumpf, code, text) in faelle.items():
            with self.subTest(name), tempfile.TemporaryDirectory() as d:
                (Path(d) / 'test_a.py').write_text(gut % rumpf)
                (Path(d) / 'test_b.py').write_text('import unittest\nclass C(unittest.TestCase):\n    def test_3(self): pass\n')
                r = subprocess.run([sys.executable, '-B', str(ROOT / 'tests' / 'gleichzeitig.py'), d, 'test_a'], capture_output=True, text=True)
                self.assertEqual(r.returncode, code, r.stdout + r.stderr)
                self.assertIn(text, r.stdout)

    def test_unbekannte_gruppe(self):
        r = subprocess.run(['bash', 'tests/run-all.sh', 'gibtesnicht'], cwd=ROOT, capture_output=True, text=True)
        self.assertEqual(r.returncode, 2)
        self.assertIn('Unbekannte Gruppe', r.stdout)

    def test_telefon_vollstaendig(self):
        """Jede Testdatei des Telefon-Moduls läuft in genau einer der beiden Gruppen."""
        text = (ROOT / 'tests' / 'run-all.sh').read_text(encoding='utf-8')
        kopf = text[text.index("GRUPPEN='"):text.index('# Wie auf dem Server: ohne Xdebug')]
        je = {g: subprocess.run(['bash', '-c', kopf + '\ntelefon_tests', 'x', *g.split()], cwd=ROOT, capture_output=True, text=True, check=True).stdout.split()
              for g in ('telefon', 'anlage', 'kern', '')}
        alle = sorted(p.stem for p in (ROOT / 'modules' / 'telefon' / 'tests').glob('test_*.py'))
        self.assertTrue(je['telefon'] and je['anlage'])
        self.assertEqual(sorted(je['telefon'] + je['anlage']), alle)
        self.assertEqual((sorted(je['']), je['kern']), (alle, []))

    def test_pflicht_oder_hinweis(self):
        f = self.funktion()
        frei = subprocess.run(['bash', '-c', f + 'werkzeug_fehlt ruff; echo weiter'], capture_output=True, text=True, env={'PATH': '/usr/bin:/bin'})
        self.assertEqual(frei.returncode, 0)
        self.assertIn('weiter', frei.stdout)
        pflicht = subprocess.run(['bash', '-c', f + 'werkzeug_fehlt ruff; echo weiter'], capture_output=True, text=True, env={'PATH': '/usr/bin:/bin', 'PRUEFWERKZEUGE': 'pflicht'})
        self.assertEqual(pflicht.returncode, 1)
        self.assertNotIn('weiter', pflicht.stdout)
        self.assertIn('ruff fehlt', pflicht.stdout)


if __name__ == '__main__':
    unittest.main()
