"""Prüft die GitHub-Workflows (.github/workflows): Schreibrecht nur im Veröffentlichungs-Job, dieselbe Prüfung (mit shellcheck
und ruff) vor jeder Veröffentlichung und je Stand nur einmal, kein Zugriffstoken im ausgecheckten Arbeitsordner. Dazu der Testlauf selbst
(tests/run-all.sh, aufgaben.py, laeufer.py, einheit.py): Es geht kein Test verloren, und jeder rote fällt auf."""
import base64
import contextlib
import hashlib
import io
import os
import re
import shutil
import subprocess
import sys
import tempfile
import time
import unittest
from pathlib import Path
from unittest import mock

try:
    import yaml
except ImportError:      # python3-yaml fehlt: am eigenen Rechner überspringen, auf GitHub ist es installiert
    yaml = None

ROOT = Path(__file__).resolve().parents[2]
WF = ROOT / '.github' / 'workflows'
sys.path.insert(0, str(ROOT / 'tests'))
import aufgaben  # noqa: E402
import laeufer  # noqa: E402
from aufgaben import Aufgabe  # noqa: E402


def laden(name: str) -> dict:
    return yaml.safe_load((WF / name).read_text(encoding='utf-8'))


def vorher(jobs: dict, job: str) -> set[str]:
    """Alle Jobs, die grün sein müssen, bevor $job beginnt."""
    n = jobs[job].get('needs') or []
    alle = {n} if isinstance(n, str) else set(n)
    return alle.union(*(vorher(jobs, x) for x in alle))


@unittest.skipIf(yaml is None, 'python3-yaml nicht installiert')
class Workflows(unittest.TestCase):
    def test_taegliche_pruefung_liest_nur(self):
        w = laden('sicherheit.yml')
        an = w.get('on', w.get(True))                    # YAML 1.1 liest „on“ als true
        self.assertEqual(set(an), {'schedule', 'workflow_dispatch'})
        self.assertEqual(w['permissions'], {'contents': 'read'})
        self.assertNotIn('permissions', w['jobs']['pruefen'])
        melden = w['jobs']['melden']
        self.assertEqual(melden['permissions'], {'issues': 'write'})
        self.assertFalse([s for s in melden['steps'] if 'uses' in s])      # der Job mit Schreibrecht führt nichts aus dem Repository aus
        roh = (WF / 'sicherheit.yml').read_text(encoding='utf-8')
        for u in re.findall(r'uses: (\S+)', roh):
            self.assertRegex(u, r'^actions/[a-z-]+@[0-9a-f]{40}$')
        self.assertNotRegex(roh, r'git (push|commit)|gh (release|pr)|contents: write')
        self.assertNotIn('secrets.', roh)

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
            # Veröffentlicht wird erst nach dem Bauen und der ganz grünen Prüfung; nichts davon darf scheitern (kein always() o. Ä.).
            self.assertLessEqual({'bauen', 'pruefung'}, vorher(w['jobs'], 'veroeffentlichen'), name)
            for job, d in w['jobs'].items():
                self.assertNotRegex(str(d.get('if', '')), r'always|failure|cancelled|success', f'{name}: {job}')
                self.assertNotIn('continue-on-error', str(d), f'{name}: {job}')
            self.assertEqual(w['jobs']['pruefung']['uses'], './.github/workflows/pruefung.yml', name)
            self.assertEqual(w['jobs']['pruefung'].get('permissions'), {'contents': 'read'}, name)

    def test_signaturen(self):
        """Hochgeladene Signaturen: geprüft mit Leserechten, angehängt von einem Job ohne Code aus dem Repository; dieser Lauf kennt keinen Schlüssel."""
        w = laden('signaturen.yml')
        self.assertEqual(w.get('on', w.get(True)), {'push': {'branches': ['beta'], 'paths': ['signaturen/**', '!signaturen/README.md']}, 'workflow_dispatch': None})
        self.assertEqual(w['permissions'], {'contents': 'read'})
        self.assertEqual([j for j, d in w['jobs'].items() if 'permissions' in d], ['anhaengen'])
        v = w['jobs']['anhaengen']
        self.assertEqual([s['uses'].split('@')[0] for s in v['steps'] if 'uses' in s], ['actions/download-artifact'])
        text = '\n'.join(s.get('run', '') for s in v['steps'])
        self.assertNotRegex(text, r'python3|bash |scripts/')
        self.assertIn('gh release upload', text)
        self.assertNotIn('secrets.', (WF / 'signaturen.yml').read_text(encoding='utf-8'))
        self.assertEqual(laden('beta.yml').get(True, laden('beta.yml').get('on'))['push']['paths-ignore'], ['signaturen/**'])

    def test_signieren(self):
        """Der Schlüssel nur in einem Job: mit Freigabe (Environment), ohne Schreibrecht, ohne Code aus dem Repository."""
        w = laden('signieren.yml')
        self.assertEqual(w['permissions'], {'contents': 'read'})
        j = w['jobs']
        self.assertEqual((j['signieren']['environment'], j['signieren']['permissions']), ('signieren', {}))
        self.assertEqual({n: d.get('permissions') for n, d in j.items() if n != 'signieren'},
                         {'vorbereiten': None, 'anhaengen': {'contents': 'write'}})
        for name in ('signieren', 'anhaengen'):
            self.assertFalse([s for s in j[name]['steps'] if 'checkout' in s.get('uses', '')], name)
        for name, d in j.items():
            self.assertEqual('secrets.' in str(d), name == 'signieren', name)
        for p in WF.glob('*.yml'):                                                  # nirgends sonst
            if p.name != 'signieren.yml':
                self.assertNotRegex(p.read_text(encoding='utf-8'), r'RELEASE_SCHLUESSEL|environment:\s*signieren', p.name)
        bekannt = next(s for s in j['signieren']['steps'] if 'env' in s)['env']['BEKANNT'].split()
        self.assertEqual(sorted(bekannt), sorted(hashlib.sha256(base64.b64decode(''.join(p.read_text(encoding='utf-8').split('\n')[1:-2]))).hexdigest()
                                                 for p in (ROOT / 'installer' / 'release-keys').glob('*.pub.pem')))

    @unittest.skipUnless(shutil.which('openssl'), 'openssl fehlt')
    def test_signieren_mit_wegwerfschluessel(self):
        schritt = next(s for s in laden('signieren.yml')['jobs']['signieren']['steps'] if s.get('name') == 'Signieren')
        with tempfile.TemporaryDirectory() as t:
            o = Path(t)
            subprocess.run(['openssl', 'genpkey', '-algorithm', 'ed25519', '-aes256', '-pass', 'pass:Probe-1', '-out', o / 'k.pem'], check=True, capture_output=True)
            subprocess.run(['openssl', 'pkey', '-in', o / 'k.pem', '-passin', 'pass:Probe-1', '-pubout', '-out', o / 'k.pub'], check=True, capture_output=True)
            der = subprocess.run(['openssl', 'pkey', '-pubin', '-in', o / 'k.pub', '-outform', 'DER'], check=True, capture_output=True).stdout
            (o / 'manifeste').mkdir()
            (o / 'manifeste' / 'core-1.2.3-beta.4.manifest.json').write_text('{}', encoding='utf-8')

            def lauf(**mehr):
                pem = (o / 'k.pem').read_text(encoding='utf-8').replace('\n', '\r\n')       # wie unter Windows eingefügt
                env = {'PATH': os.environ['PATH'], 'SCHLUESSEL': pem, 'PASSWORT': 'Probe-1', 'BEKANNT': hashlib.sha256(der).hexdigest(), **mehr}
                return subprocess.run(['bash', '-eo', 'pipefail', '-c', schritt['run']], cwd=o, env=env, capture_output=True, text=True)
            for mehr, text in (({'PASSWORT': 'falsch'}, 'passen nicht zusammen'), ({'BEKANNT': '0' * 64}, 'vertrauen'), ({'SCHLUESSEL': ''}, 'fehlt')):
                r = lauf(**mehr)
                self.assertEqual((r.returncode, text in r.stdout), (1, True), r.stdout + r.stderr)
                self.assertFalse((o / 'signaturen').exists())
            r = lauf()
            self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
            self.assertNotIn('PRIVATE', r.stdout + r.stderr)
            self.assertEqual((o / 'signaturen' / 'core-1.2.3-beta.4.manifest.json.sig').stat().st_size, 64)
        self.assertFalse(list(Path('/dev/shm').glob('signieren.*/schluessel.pem')))

    def test_signierprogramm(self):
        """Zum Herunterladen abgelegt von einem Job ohne Code aus dem Repository; der Updater übergeht das Release."""
        w = laden('signierprogramm.yml')
        self.assertEqual(w['permissions'], {'contents': 'read'})
        self.assertEqual([j for j, d in w['jobs'].items() if 'permissions' in d], ['veroeffentlichen'])
        self.assertEqual(w['jobs']['veroeffentlichen']['needs'], 'bauen')
        # Die öffentlichen Schlüssel liegen im Repository (.gitignore schließt sonst jede .pem aus), sonst scheitert der Bau bei GitHub.
        eingebaut = {p.name: p.read_bytes() for p in (ROOT / 'werkzeuge' / 'signieren' / 'schluessel').glob('*.pub.pem')}
        self.assertEqual(eingebaut, {p.name: p.read_bytes() for p in (ROOT / 'installer' / 'release-keys').glob('*.pub.pem')})
        v = w['jobs']['veroeffentlichen']['steps']
        self.assertEqual([s['uses'].split('@')[0] for s in v if 'uses' in s], ['actions/download-artifact'])
        text = '\n'.join(s.get('run', '') for s in v)
        self.assertNotRegex(text, r'python3|bash |scripts/')
        self.assertIn('gh release create signierprogramm ', text)
        self.assertNotIn('secrets.', (WF / 'signierprogramm.yml').read_text(encoding='utf-8'))

    def test_endversionen_gemeinsam(self):
        """Release von Hand: nur main; nimmt alle Endversionen ohne Release, nie eine Vorabversion. Ein Tag gilt weiter für genau einen Teil."""
        w = laden('release.yml')
        self.assertEqual(w.get('on', w.get(True)), {'workflow_dispatch': None, 'push': {'tags': ['*-v*']}})
        self.assertEqual(w['jobs']['suchen']['if'], "github.event_name == 'push' || github.ref == 'refs/heads/main'")
        self.assertIn("workflow_run.name == 'Release' && github.event.workflow_run.event == 'workflow_dispatch' && github.event.workflow_run.head_branch == 'main'",
                      laden('signieren.yml')['jobs']['vorbereiten']['if'])
        schritt = next(s for s in w['jobs']['suchen']['steps'] if s.get('id') == 'suche')['run']
        ablegen = next(s for s in w['jobs']['veroeffentlichen']['steps'] if s.get('name') == 'Veröffentlichen')['run']
        with tempfile.TemporaryDirectory() as t:
            o = Path(t)
            (o / 'core').mkdir()
            (o / 'core' / 'VERSION').write_text('1.2.0\n')
            for mid, v in (('kasse', '2.3.4'), ('neues', '0.2.0-beta.1'), ('alt', '0.1.0'), ('beispiel', '9.9.9')):
                (o / 'modules' / mid).mkdir(parents=True)
                (o / 'modules' / mid / 'module.toml').write_text(f'[module]\nversion = "{v}"\n')
            (o / 'bin').mkdir()
            # Nachgebautes gh: „alt-v0.1.0“ gibt es schon, Neues wird mitgeschrieben
            (o / 'bin' / 'gh').write_text('#!/bin/sh\n[ "$2" != view ] || { [ "$3" = alt-v0.1.0 ]; exit; }\necho "$*" >> angelegt.txt\n')
            (o / 'bin' / 'gh').chmod(0o755)

            def lauf(run, art, name):
                (o / 'aus').write_text('')
                env = {'PATH': f'{o}/bin:' + os.environ['PATH'], 'GITHUB_OUTPUT': str(o / 'aus'), 'GITHUB_REF_TYPE': art, 'GITHUB_REF_NAME': name,
                       'GITHUB_REPOSITORY': 'a/b', 'GITHUB_SHA': 'c' * 40}
                r = subprocess.run(['bash', '-eo', 'pipefail', '-c', run], cwd=o, env=env, capture_output=True, text=True)
                return r.returncode, (o / 'aus').read_text()
            rc, aus = lauf(schritt, 'branch', 'main')
            self.assertEqual((rc, aus), (0, 'neu=ja\nteile<<TEILE_ENDE\ncore 1.2.0 docs/RELEASE.md\nkasse 2.3.4 modules/kasse/RELEASE.md\nTEILE_ENDE\n'))
            rc, aus = lauf(schritt, 'tag', 'kasse-v2.3.4')
            self.assertEqual((rc, aus), (0, 'neu=ja\nteile<<TEILE_ENDE\nkasse 2.3.4 modules/kasse/RELEASE.md\nTEILE_ENDE\n'))
            for tag in ('kasse-v2.3.5', 'beispiel-v9.9.9', 'fehlt-v1.0.0', 'core-v1.2'):
                self.assertEqual(lauf(schritt, 'tag', tag)[0], 1, tag)
            (o / 'ausgabe').mkdir()
            (o / 'ausgabe' / 'teile.txt').write_text('core 1.2.0 x\nkasse 2.3.4 x\nalt 0.1.0 x\nneues 0.2.0-beta.1 x\n')
            self.assertEqual(lauf(ablegen, 'branch', 'main')[0], 0)
            neu = (o / 'angelegt.txt').read_text().splitlines()
            self.assertEqual([(z.split()[2], z.split()[-1]) for z in neu],
                             [('core-v1.2.0', '--latest=true'), ('kasse-v2.3.4', '--latest=false'), ('neues-v0.2.0-beta.1', '--prerelease')])

    def test_nachbau_moeglich(self):
        """Beide Release-Abläufe bauen die Starterprogramme mit derselben festen Go-Version und ohne Stand von git."""
        go = {s['env']['GOTOOLCHAIN'] for n in ('beta.yml', 'release.yml') for s in laden(n)['jobs']['bauen']['steps'] if 'starter-bauen' in s.get('run', '')}
        self.assertEqual(len(go), 1)
        self.assertRegex(go.pop(), r'^go1\.\d+\.\d+$')
        self.assertIn('-buildvcs=false', (ROOT / 'scripts' / 'starter-bauen').read_text(encoding='utf-8'))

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
        # Ohne MariaDB überspringen sich die Tests der Akuttermine: in jeder Gruppe, die eine solche Datei hat
        db = [s for s in tests['steps'] if 'mariadb-server-core' in s.get('run', '')]
        self.assertEqual(len(db), 1)
        self.assertIn('php-mysql', db[0]['run'])
        self.assertEqual(db[0]['if'], "matrix.gruppe == 'module' || startsWith(matrix.gruppe, 'browser')")
        mit = {a.gruppe for a in aufgaben.alle_aufgaben() if (ROOT / a.name).is_file() and re.search(r'mariadb|MariaDB', (ROOT / a.name).read_text(encoding='utf-8'))
               and a.name != 'tests/core/test_workflows.py'}
        self.assertTrue(mit)
        self.assertLessEqual(mit, {'module', *aufgaben.BROWSER})

    def test_beta_wird_genau_einmal_geprueft(self):
        """Ein Push auf „beta“: eine vollständige Prüfung, immer, auch ohne neue Version, und kein Lauf wird von einem neueren verdrängt."""
        def bei(name):
            w = laden(name)
            return w.get('on', w.get(True))
        self.assertEqual(bei('pruefung.yml')['push']['branches'], ['main', 'pruefung'])
        self.assertEqual(bei('beta.yml')['push']['branches'], ['beta'])
        w = laden('beta.yml')
        self.assertEqual(set(w['jobs']['pruefung']), {'uses', 'permissions', 'if'})      # kein „needs“
        for j in ('pruefung', 'suchen'):                            # von Hand gestartet zählt nur der Zweig „beta“; bei einem Push gilt das immer
            self.assertEqual(w['jobs'][j]['if'], "github.ref == 'refs/heads/beta'")
        self.assertEqual(w['jobs']['bauen']['needs'], 'suchen')
        self.assertIn('suchen', w['jobs']['veroeffentlichen']['needs'])
        self.assertNotIn('concurrency', w)
        self.assertNotIn('concurrency', laden('pruefung.yml'))
        self.assertEqual([j for j, d in w['jobs'].items() if 'concurrency' in d], ['veroeffentlichen'])
        for datei in WF.glob('*.yml'):
            if datei.name not in ('beta.yml', 'release.yml', 'pruefung.yml'):
                self.assertNotIn('run-all.sh', datei.read_text(encoding='utf-8'), datei.name)

    def test_abbilder_nicht_nach_jedem_lauf(self):
        """Start-ISO und fertige VM: nach einem anderen Lauf nur bei einem Release der Basis (github.ref ist dort immer main) und nie ohne Basis."""
        for name, job in (('iso.yml', 'iso'), ('vm.yml', 'vm')):
            w = laden(name)
            self.assertEqual(w.get('on', w.get(True))['workflow_run']['workflows'], ['Release'], name)
            j = w['jobs'][job]
            self.assertIn("github.event_name != 'workflow_run' && github.ref == 'refs/heads/main'", j['if'], name)
            self.assertIn("startsWith(github.event.workflow_run.head_branch, 'core-v')", j['if'], name)
            self.assertIn("github.event.workflow_run.event == 'workflow_dispatch' && github.event.workflow_run.head_branch == 'main'", j['if'], name)
            basis = next(i for i, s in enumerate(j['steps']) if s.get('id') == 'basis')
            self.assertIn("!= 'workflow_dispatch' && '--fehlt-erlaubt'", j['steps'][basis]['env']['FEHLT_ERLAUBT'], name)
            danach = j['steps'][basis + 1:]
            self.assertTrue(danach, name)
            for s in danach:
                self.assertEqual(s['if'], "steps.basis.outputs.da == 'ja'", s['name'])
        self.assertIn('gh release create vm-abbild', (WF / 'vm.yml').read_text(encoding='utf-8'))
        self.assertIn('--latest=false', (WF / 'vm.yml').read_text(encoding='utf-8'))

    def test_jede_gruppe_laeuft(self):
        """Die Gruppen aus tests/aufgaben.py laufen auf GitHub alle, auf beiden Systemen und je genau einmal."""
        jobs = laden('pruefung.yml')['jobs']
        teile = 0
        for name, mehr in (('tests', []), ('ubuntu-26-04', ['nginx'])):
            s = jobs[name]['strategy']
            self.assertIs(s['fail-fast'], False, name)
            self.assertEqual(sorted(' '.join(s['matrix']['gruppe']).split()), sorted([*aufgaben.GRUPPEN, *mehr]), name)
            self.assertEqual(jobs[name]['env']['GRUPPE'], '${{ matrix.gruppe }}', name)
            teile += len(s['matrix']['gruppe'])
        self.assertLessEqual(teile + len(jobs) - 2 + len(laden('beta.yml')['jobs']) - 1, 20)          # GitHub erlaubt 20 Jobs gleichzeitig
        self.assertIn('bash tests/integration/ubuntu-26-04.sh "${gruppen[@]}"', '\n'.join(x.get('run', '') for x in jobs['ubuntu-26-04']['steps']))
        self.assertIn('go test -v -run "Ton|Kanal|Gleiches|T2med" .', '\n'.join(x.get('run', '') for x in jobs['windows']['steps']))
        innen = (ROOT / 'tests' / 'integration' / 'ubuntu-26-04.sh').read_text(encoding='utf-8')
        self.assertIn('then bash tests/integration/nginx.sh < /dev/null; else PLAETZE=$(nproc) bash tests/run-all.sh "$@" < /dev/null; fi', innen)

    def test_kein_token_im_arbeitsordner(self):
        for datei in sorted(WF.glob('*.yml')):
            w = yaml.safe_load(datei.read_text(encoding='utf-8'))
            for job, d in w['jobs'].items():
                for s in d.get('steps') or []:
                    if s.get('uses', '').startswith('actions/checkout@'):
                        self.assertIs((s.get('with') or {}).get('persist-credentials'), False, f'{datei.name}: {job}')

    def test_werte_aus_dem_lauf_nur_ueber_umgebungsvariablen(self):
        """Ausdrücke ${{ … }} nie direkt in Shell-Zeilen (Einschleusen über Tag- oder Dateinamen)."""
        for name in ('beta.yml', 'release.yml', 'signaturen.yml', 'signierprogramm.yml'):
            for job, d in laden(name)['jobs'].items():
                for s in d.get('steps') or []:
                    self.assertNotIn('${{', s.get('run', ''), f'{name}: {job}')


class Aufgabenliste(unittest.TestCase):
    """tests/aufgaben.py: Jede Testdatei läuft, in genau einer Gruppe."""

    def test_alles_zugeordnet(self):
        self.assertEqual(aufgaben.luecken(), [])
        alle = aufgaben.alle_aufgaben()
        namen = [a.name for a in alle]
        self.assertEqual(len(namen), len(set(namen)))
        self.assertEqual({a.gruppe for a in alle}, set(aufgaben.GRUPPEN))
        # Unabhängig nachgesehen, was git kennt: alles, was nach Test aussieht, ist eine Aufgabe oder eine benannte Hilfsdatei
        r = subprocess.run(['git', 'ls-files', '-co', '--exclude-standard'], cwd=ROOT, capture_output=True, text=True)
        if r.returncode == 0 and r.stdout:
            sieht_so_aus = {d for d in r.stdout.splitlines() if re.search(r'(^|/)tests/(.*/)?(test_[^/]+\.py|[^/]+\.php|[^/]+\.test\.js)$', d) and '/fixtures/' not in d
                            and not d.startswith(aufgaben.EIGENE_LAEUFE) and (ROOT / d).is_file()}
            self.assertGreater(len(sieht_so_aus), 300)
            self.assertEqual(sieht_so_aus - set(namen) - set(aufgaben.HILFSDATEIEN), set())

    def test_neue_datei_laeuft_von_selbst(self):
        with tempfile.TemporaryDirectory() as d:
            w = Path(d)
            for f in ('tests/browser/test_neu.py', 'tests/core/test_neu.py', 'tests/php/neu.php', 'modules/neu/tests/neu.php', 'modules/neu/tests/test_neu.py',
                      'modules/telefon/tests/test_neu.py', 'modules/telefon/tests/test_zeiten.py', 'modules/kasse/tests/neu.test.js', 'modules/neu/tests/fixtures/x.php'):
                (w / f).parent.mkdir(parents=True, exist_ok=True)
                (w / f).write_text('')
            with mock.patch.object(aufgaben, 'ROOT', w):
                je = {a.name: a.gruppe for a in aufgaben.alle_aufgaben() if '/tests/' in a.name or a.name.startswith('tests/')}
                self.assertIn('steht in HILFSDATEIEN, ist aber nicht da', ' '.join(aufgaben.luecken()))
        self.assertIn(je.pop('tests/browser/test_neu.py'), aufgaben.BROWSER)
        for n in [n for n in je if n.endswith('Python)')]:
            je.pop(n)
        self.assertEqual(je, {'tests/core/test_neu.py': 'kern', 'tests/php/neu.php': 'module', 'modules/neu/tests/neu.php': 'module', 'modules/neu/tests/test_neu.py': 'module',
                              'modules/telefon/tests/test_neu.py': 'telefon', 'modules/telefon/tests/test_zeiten.py': 'anlage', 'modules/kasse/tests/neu.test.js': 'kern'})

    def test_browser_gleichmaessig(self):
        """Die Gruppen unterscheiden sich höchstens um die längste Datei."""
        b = [a for a in aufgaben.alle_aufgaben() if a.gruppe in aufgaben.BROWSER]
        last = {g: sum(a.dauer for a in b if a.gruppe == g) for g in aufgaben.BROWSER}
        self.assertLessEqual(max(last.values()) - min(last.values()), max(a.dauer for a in b), last)

    def test_unbekannte_gruppe(self):
        r = subprocess.run(['bash', 'tests/run-all.sh', 'gibtesnicht'], cwd=ROOT, capture_output=True, text=True)
        self.assertEqual(r.returncode, 2)
        self.assertIn('Unbekannte Gruppe', r.stdout)


GUT = 'import unittest\nclass A(unittest.TestCase):\n    def test_1(self): pass\nclass B(unittest.TestCase):\n    def test_2(self): %s\n'


class Testlauf(unittest.TestCase):
    """tests/laeufer.py und tests/einheit.py mit kleinen Beispieldateien."""

    def setUp(self):
        d = tempfile.TemporaryDirectory()
        self.addCleanup(d.cleanup)
        self.d = Path(d.name)

    def laufen(self, *liste: Aufgabe, plaetze: int = 3, pflicht: bool = False):
        for a in liste:
            a.ordner = str(self.d)
        aus = io.StringIO()
        with contextlib.redirect_stdout(aus):
            gut, laeufe = laeufer.laufen(list(liste), plaetze, pflicht)
        return gut, {x.a.name: x for x in laeufe}, aus.getvalue()

    def py(self, name: str, text: str, **k) -> Aufgabe:
        (self.d / f'{name}.py').write_text(text)
        return Aufgabe(name, 'kern', [], modul=name, **k)

    def sh(self, name: str, text: str, **k) -> Aufgabe:
        return Aufgabe(name, 'kern', ['sh', '-c', text], **k)

    def test_jeder_rote_faellt_auf(self):
        faelle = {'rot': ('self.fail("x")', 'Ende 1'), 'weg': ('import os; os._exit(0)', 'vorzeitig beendet'), 'kaputt': ('((', 'Ende 1'), 'fehler': ('1/0', 'Ende 1')}
        gut, je, aus = self.laufen(self.py('test_gut', GUT % 'pass'), *(self.py(f'test_{n}', GUT % r) for n, (r, _) in faelle.items()),
                                   self.py('test_leer', 'import unittest\n'), self.sh('ende3', 'echo vorher; exit 3'), self.sh('danach', 'echo ok'))
        self.assertFalse(gut)
        self.assertEqual(len(je), 8)            # nach einem roten laufen alle übrigen weiter
        self.assertEqual((je['test_gut'].gruende, je['danach'].gruende, je['test_gut'].tests), ([], [], 2))
        for n, (_, grund) in faelle.items():
            self.assertIn(grund, '; '.join(je[f'test_{n}'].gruende), n)
        self.assertTrue(je['test_leer'].gruende)
        self.assertEqual(je['ende3'].gruende, ['Ende 3'])
        self.assertIn('SyntaxError', aus)
        schluss = aus[aus.index('FEHLGESCHLAGEN:'):]
        self.assertEqual(sorted(re.findall(r'^  (\w+)', schluss, re.M)), ['ende3', 'test_fehler', 'test_kaputt', 'test_leer', 'test_rot', 'test_weg'])
        self.assertEqual(aus.count('AssertionError: x'), 2)      # einmal gleich, einmal am Ende

    def test_ende_des_ganzen_laufs(self):
        for text, code in (('exit 0', 0), ('exit 1', 1)):
            with mock.patch.object(aufgaben, 'alle_aufgaben', lambda t=text: [self.sh('a', t)]), contextlib.redirect_stdout(io.StringIO()):
                self.assertEqual(laeufer.main([]), code)
        with mock.patch.object(aufgaben, 'alle_aufgaben', lambda: [self.sh('a', 'exit 0')]), mock.patch.object(aufgaben, 'luecken', lambda: ['x fehlt']), \
                contextlib.redirect_stdout(io.StringIO()) as aus:
            self.assertEqual(laeufer.main([]), 1)
        self.assertIn('x fehlt', aus.getvalue())

    def test_verlorene_tests(self):
        """Endet eine Klasse, bevor ihre Tests begonnen haben, stimmt die Zahl nicht mehr."""
        text = GUT % 'pass' + ('def load_tests(l, t, p):\n    class S(unittest.TestSuite):\n        def run(self, r, d=False):\n'
                               '            for x in list(self)[:1]: x(r)\n            return r\n    return S(t)\n')
        gut, je, aus = self.laufen(self.py('test_halb', text))
        self.assertFalse(gut)
        self.assertIn('Nur 1 von 2 Tests gelaufen', aus)

    def test_uebersprungen_steht_da(self):
        text = ('import unittest\n@unittest.skip("Grund eins")\nclass A(unittest.TestCase):\n    def test_1(self): pass\n    def test_2(self): pass\n'
                'class B(unittest.TestCase):\n    @classmethod\n    def setUpClass(cls): raise unittest.SkipTest("nur mit nachgebautem restic")\n    def test_3(self): pass\n')
        aufgabe = [self.py('test_s', text), self.sh('p', 'echo "Etwas übersprungen (Beispiel fehlt)."'), Aufgabe('n', 'kern', ['false'], fehlt='node')]
        gut, _, aus = self.laufen(*aufgabe)
        self.assertTrue(gut, aus)
        self.assertIn('  2 × Grund eins', aus)
        self.assertIn('  1 × nur mit nachgebautem restic', aus)
        self.assertIn('Beispiel fehlt', aus[aus.index('== Ergebnis'):])
        self.assertIn('  1 × node fehlt', aus)
        gut, je, aus = self.laufen(*aufgabe, pflicht=True)
        self.assertFalse(gut)
        self.assertEqual(je['test_s'].gruende, ['übersprungen, muss hier aber laufen: Grund eins'])
        self.assertTrue(je['p'].gruende and je['n'].gruende)

    def test_ausgabe_nie_vermischt(self):
        zeilen = 'for i in 1 2 3 4 5 6; do echo "$0 $i"; sleep 0.02; echo "$0 fehler $i" >&2; done'
        _, _, aus = self.laufen(*(Aufgabe(f'a{n}', 'kern', ['sh', '-c', zeilen, f'a{n}']) for n in range(6)), plaetze=6)
        for n in range(6):
            self.assertIn(''.join(f'a{n} {i}\na{n} fehler {i}\n' for i in range(1, 7)), aus)

    def test_sperre_und_allein(self):
        """Gleiche Sperre nie zugleich, „allein“ ohne jeden Nachbarn – alles andere sehr wohl zugleich."""
        spur = self.d / 'spur'
        spur.write_text('')
        schritt = 'echo "+$0" >> spur; sleep 0.3; echo "-$0" >> spur; echo ok'
        gut, je, _ = self.laufen(*(Aufgabe(n, 'kern', ['sh', '-c', schritt, n], sperre='x' if n[0] == 's' else '', allein='Zeitmessung' if n[0] == 'z' else '')
                                   for n in ('s1', 's2', 's3', 'z1', 'z2', 'f1', 'f2', 'f3')), plaetze=4)
        self.assertTrue(gut)
        da, zugleich = set(), 0
        for z in spur.read_text().split():
            (da.add if z[0] == '+' else da.discard)(z[1:])
            zugleich = max(zugleich, len(da))
            self.assertLessEqual(sum(n[0] == 's' for n in da), 1)
            if any(n[0] == 'z' for n in da):
                self.assertEqual(len(da), 1)
        self.assertGreater(zugleich, 1)
        self.assertEqual(len(je), 8)

    def test_eigener_ordner_und_nichts_bleibt_laufen(self):
        # „setsid“: auch ein Server in eigener Prozessgruppe
        gut, je, aus = self.laufen(self.sh('a', 'echo "[$TMPDIR]"; touch "$TMPDIR/x"; setsid sleep 300 & echo "kind=$!"; sleep 0.3'),
                                   self.sh('b', 'ls "$TMPDIR"; echo "[$TMPDIR]"'))
        self.assertTrue(gut)
        ordner = re.findall(r'^\[(.+)\]$', aus, re.M)
        _, _, rechte = self.laufen(self.sh('c', 'd=$TMPDIR; while [ "$d" != / ] && [ "$d" != /tmp ]; do stat -c "recht %A" "$d"; d=$(dirname "$d"); done'))
        self.assertNotRegex(rechte, r'recht .{9}-', 'ein Dienst mit eigenem Benutzer (nginx) muss den Ordner betreten können')
        self.assertEqual(len(set(ordner)), 2)
        self.assertFalse(any(os.path.exists(o) for o in ordner))
        self.assertNotIn('x\n', je['b'].ausgabe)
        self.zu_ende(int(re.search(r'kind=(\d+)', aus).group(1)))

    def zu_ende(self, kind: int) -> None:
        for _ in range(50):
            try:
                if Path(f'/proc/{kind}/stat').read_text().rsplit(')', 1)[1].split()[0] == 'Z':
                    break
            except OSError:
                break
            time.sleep(0.1)
        else:
            self.fail('Kindprozess läuft weiter')

    def test_zeitgrenze(self):
        with mock.patch.object(laeufer, 'GRENZE', 0.5):
            gut, je, _ = self.laufen(self.sh('a', 'echo da; sleep 60'), self.sh('b', 'echo ok'))
        self.assertFalse(gut)
        self.assertIn('abgebrochen', je['a'].gruende[0])
        self.assertIn('da', je['a'].ausgabe)
        self.assertEqual(je['b'].gruende, [])

    def test_abbruch_und_signale(self):
        """Im Hintergrund gestartet (SIGINT abgeschaltet) bekommen die Tests trotzdem ihre Signale; „kill“ beendet auch laufende Tests, das Ende ist nie grün."""
        (self.d / 'a.sh').write_text('echo "kind=$$" > lebt; exec sleep 300')
        code = ('import signal, sys; sys.path.insert(0, sys.argv[1]); import aufgaben, laeufer; from aufgaben import Aufgabe\n'
                'aufgaben.alle_aufgaben = lambda: [Aufgabe("a", "kern", ["sh", "a.sh"], ordner=sys.argv[2])]\n'
                'laeufer.signale(); laeufer.main([])\n')
        p = subprocess.Popen(['sh', '-c', "trap '' INT; exec \"$@\"", 'sh', sys.executable, '-B', '-c', code, str(ROOT / 'tests'), str(self.d)],
                             stdout=subprocess.PIPE, stderr=subprocess.DEVNULL)
        lebt = self.d / 'lebt'
        for _ in range(100):
            if lebt.is_file() and lebt.read_text():
                break
            time.sleep(0.1)
        kind = int(lebt.read_text().split('=')[1])
        ignoriert = int(re.search(r'^SigIgn:\s+(\w+)', Path(f'/proc/{kind}/status').read_text(), re.M).group(1), 16)
        self.assertEqual(ignoriert & 2, 0, 'SIGINT ist für die Tests abgeschaltet')
        p.terminate()
        p.communicate(timeout=30)
        self.assertNotEqual(p.returncode, 0)
        self.zu_ende(kind)

    def test_je_klasse_sind_alle(self):
        a = self.py('test_k', GUT % 'pass')
        a.ordner, a.name = str(self.d), 'x/test_k.py'
        with mock.patch.object(laeufer, 'JE_KLASSE', ('x/test_k.py',)):
            teile = laeufer.je_klasse([a])
            gut, je, _ = self.laufen(a)
        self.assertEqual([t.klasse for t in teile], ['A', 'B'])
        self.assertEqual((gut, sum(x.tests for x in je.values())), (True, 2))

    def test_php_ohne_ausgabe(self):
        gut, je, _ = self.laufen(Aufgabe('leer.php', 'kern', ['php', '-r', '']), Aufgabe('gut.php', 'kern', ['php', '-r', 'echo "ok";']))
        self.assertFalse(gut)
        self.assertEqual((je['leer.php'].gruende, je['gut.php'].gruende), (['ohne jede Ausgabe beendet'], []))


class Schritte(unittest.TestCase):
    """tests/schritte.sh: Mit PRUEFWERKZEUGE=pflicht ist ein fehlendes Prüfwerkzeug ein Fehler, sonst nur ein Hinweis."""

    def funktion(self) -> str:
        text = (ROOT / 'tests' / 'schritte.sh').read_text(encoding='utf-8')
        m = re.search(r'^werkzeug_fehlt\(\) \{\n.*?^\}\n', text, re.M | re.S)
        self.assertIsNotNone(m)
        self.assertIn('ruff check --no-cache --select E,F,W,B --line-length 180', text)
        self.assertIn('werkzeug_fehlt ruff', text)
        self.assertIn('werkzeug_fehlt shellcheck', text)
        return m.group(0)

    def test_jeder_schritt_wird_benutzt(self):
        text = (ROOT / 'tests' / 'schritte.sh').read_text(encoding='utf-8')
        schritte = set(re.findall(r'^schritt_(\w+)\(\)', text, re.M))
        self.assertEqual(schritte, set(re.search(r'^  ([a-z|]+)\) "schritt_\$1"', text, re.M).group(1).split('|')))
        self.assertEqual(schritte, {a.befehl[2] for a in aufgaben.alle_aufgaben() if a.befehl[1:2] == ['tests/schritte.sh']})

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
