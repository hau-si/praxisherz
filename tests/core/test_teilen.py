"""Neue und vorige Programmfassung teilen sich unveränderte Dateien (core/lib/praxisherz/teilen.py): nur genau Gleiches, und keine Installation, kein
Rückweg und kein Aufräumen ändert je eine Datei der anderen Fassung. Der Abschnitt aus installer/install.sh läuft hier wirklich, nur mit anderem Ordner."""
import hashlib
import os
import re
import shutil
import stat
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))
from praxisherz import module, release, teilen, update  # noqa: E402


def abdruck(ordner: Path) -> dict:
    """Alles, was ein Schreibzugriff an Ort und Stelle ändern würde: Inhalt, Zeit der letzten Änderung, Rechte, Besitzer."""
    out = {}
    for p in sorted(ordner.rglob('*')):
        st = p.lstat()
        mehr = (os.readlink(p),) if p.is_symlink() else (st.st_mtime_ns, hashlib.sha256(p.read_bytes()).hexdigest()) if p.is_file() else ()
        out[str(p.relative_to(ordner))] = (stat.S_IMODE(st.st_mode), st.st_uid, st.st_gid, *mehr)
    return out


def gleich(a: Path, b: Path) -> bool:
    return a.stat().st_ino == b.stat().st_ino


class Grund(unittest.TestCase):
    def setUp(self):
        d = tempfile.TemporaryDirectory()
        self.addCleanup(d.cleanup)
        self.t = Path(os.path.realpath(d.name))

    def datei(self, rel, inhalt='x', rechte=0o644):
        p = self.t / rel
        p.parent.mkdir(parents=True, exist_ok=True)
        p.write_text(inhalt)
        p.chmod(rechte)
        return p


class Verweisen(Grund):
    def pruefe(self, alt, inhalt='gleich', groesse=None, rechte=0o644):
        ziel = self.t / 'neu'
        ok = teilen.verweisen(alt, ziel, hashlib.sha256(inhalt.encode()).hexdigest(), len(inhalt) if groesse is None else groesse, rechte)
        self.assertEqual(ziel.exists() or ziel.is_symlink(), ok, 'nichts halb angelegt')
        ziel.unlink(missing_ok=True)
        return ok

    def test_nur_genau_gleiches(self):
        alt = self.datei('alt', 'gleich')
        self.assertTrue(self.pruefe(alt))
        self.assertFalse(self.pruefe(alt, 'anders'))                      # Prüfsumme
        self.assertFalse(self.pruefe(alt, groesse=5))
        self.assertFalse(self.pruefe(alt, rechte=0o755))
        self.assertFalse(self.pruefe(self.t / 'fehlt'))
        self.assertFalse(self.pruefe(self.datei('offen', 'gleich', 0o666)))
        (self.t / 'verweis').symlink_to(alt)
        self.assertFalse(self.pruefe(self.t / 'verweis'))
        os.mkfifo(self.t / 'rohr')
        self.assertFalse(self.pruefe(self.t / 'rohr'))
        with mock.patch.object(teilen.os, 'geteuid', return_value=os.geteuid() + 1):
            self.assertFalse(self.pruefe(alt), 'anderer Besitzer')
        with mock.patch.object(teilen.os, 'link', side_effect=OSError(18, 'Invalid cross-device link')):
            self.assertFalse(self.pruefe(alt), 'anderer Datenträger')

    def test_ordner_auf_dem_weg_ist_kein_verweis(self):
        self.datei('fassung/a/x')
        (self.t / 'fassung/b').symlink_to('a')
        self.assertIsNotNone(teilen.stelle(self.t / 'fassung', 'a/x'))
        self.assertIsNone(teilen.stelle(self.t / 'fassung', 'b/x'))
        self.assertIsNone(teilen.stelle(None, 'a/x'))

    def test_nie_in_einen_gefuellten_ordner(self):
        self.datei('q/a')
        self.datei('z/a')
        with self.assertRaises(OSError):
            teilen.kopieren(self.t / 'q', self.t / 'z', None)


class Auspacken(Grund):
    def test_pruefsumme_aus_dem_manifest_entscheidet(self):
        q = {n: self.datei('q/' + n, i) for n, i in (('core/a', 'unverändert'), ('core/b', 'neu'), ('core/c', 'heil'), ('installer/i', 'i'))}
        archiv, roh = release.build('core', '1.0.1', 'stabil', q, {'core_api': ['1']})
        manifest = release.parse_manifest(roh, 'core')
        alt = {n: self.datei('opt/core/releases/1.0.0/' + n, i) for n, i in (('a', 'unverändert'), ('b', 'alt'), ('c', 'heiL'), ('installer/i', 'i'))}      # c: kaputt
        (self.t / 'opt/core/current').symlink_to('releases/1.0.0')
        vorher = abdruck(self.t / 'opt/core/releases/1.0.0')
        with mock.patch.object(update, 'CORE', self.t / 'opt/core'):
            release.extract(archiv, manifest, self.t / 'aus', lambda n: update._in_voriger('core', n))
        aus = self.t / 'aus'
        self.assertEqual({n: (aus / n).read_text() for n in q}, {'core/a': 'unverändert', 'core/b': 'neu', 'core/c': 'heil', 'installer/i': 'i'})
        self.assertEqual([gleich(aus / 'core' / n, alt[n]) for n in 'abc'], [True, False, False])
        self.assertTrue(gleich(aus / 'installer/i', alt['installer/i']))
        shutil.rmtree(aus)                                               # der Updater löscht den Arbeitsordner
        self.assertEqual(abdruck(self.t / 'opt/core/releases/1.0.0'), vorher)

    def test_modul_findet_seine_vorige_fassung(self):
        self.datei('opt/kasse/releases/1/kasse/src/x.php')
        (self.t / 'opt/kasse/current').symlink_to('releases/1/kasse')
        with mock.patch.object(update, 'CORE', self.t / 'opt/core'):
            self.assertEqual(update._in_voriger('kasse', 'modules/kasse/src/x.php'), self.t / 'opt/kasse/releases/1/kasse/src/x.php')
            self.assertIsNone(update._in_voriger('kasse', 'modules/anderes/x'))
            self.assertIsNone(update._in_voriger('fehlt', 'modules/fehlt/x'))


class Installer(Grund):
    """Der Abschnitt „Programm in den Versionsordner kopieren“ aus install.sh, von der Kopie bis „current“."""

    def setUp(self):
        super().setUp()
        t = (ROOT / 'installer/install.sh').read_text(encoding='utf-8')
        teil = t[t.index('# Programm in den Versionsordner kopieren'):]
        teil = teil[:teil.index('\n', teil.index('/core/.current.neu /opt/praxisherz/core/current')) + 1]
        self.assertIn('kopiere "$src" "$tmp"', teil)
        kopf = 'set -Eeuo pipefail\nhere=$1; if [ -f "$here/core/VERSION" ]; then src=$here/core; else src=$here; fi\nversion=$(cat "$src/VERSION"); wait_apt() { :; }\n'
        self.skript = self.datei('teil.sh', kopf + teil.replace('/opt/praxisherz', str(self.t / 'opt')).replace('root:root', f'{os.geteuid()}:{os.getegid()}'))
        self.rel = self.t / 'opt/core/releases'
        self.rel.mkdir(parents=True)
        self.datei('bin/go', '#!/bin/sh\necho go1\n', 0o755)

    def quelle(self, name, version, client='client', klon=False, **mehr):
        q = f'{name}/'
        lib = q + 'core/lib/praxisherz/'
        for n, i in {q + 'core/VERSION': version, lib + 'teilen.py': (ROOT / 'core/lib/praxisherz/teilen.py').read_text(), lib + 'eins.py': 'x = 1\n',
                     q + 'core/public/a.css': 'a',
                     q + 'installer/vorlagen/v': 'v', q + 'installer/install.sh': '#', q + 'modules/kasse/module.toml': 'k',
                     q + 'modules/kasse/x.php': 'php', q + 'modules/beispiel/module.toml': 'b'}.items():
            self.datei(n, i)
        self.datei(q + 'core/bin/tu', '#!/bin/sh\n', 0o755)
        (self.t / q / 'core/lib/verweis').symlink_to('praxisherz/eins.py')
        if klon:
            self.datei(q + 'core/client/starter/main.go', client)
            self.datei(q + 'scripts/starter-bauen', 'set -e; rm -rf -- "$STARTER_ZIEL"; mkdir -p "$STARTER_ZIEL"; cd "$STARTER_ZIEL"\n'
                                                    f'echo {client} > prog; sha256sum prog > SHA256SUMS')
        else:
            self.datei(q + 'core/client-dist/prog', client)
            self.datei(q + 'core/client-dist/SHA256SUMS', 'summe ' + client)
        for n, i in mehr.items():
            self.datei(q + 'core/' + n, i)
        return self.t / name

    def installieren(self, quelle, **env):
        r = subprocess.run(['bash', str(self.skript), str(quelle)], capture_output=True, text=True, env={**os.environ, 'PATH': f'{self.t / "bin"}:{os.environ["PATH"]}', **env})
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        self.assertEqual([p.name for p in self.rel.iterdir() if p.name.startswith('.') or p.name.endswith('.alt')], [], 'keine Reste')
        return r.stdout + r.stderr

    def test_update_rueckweg_und_noch_einmal(self):
        self.installieren(self.quelle('eins', '1.0.0'))
        a = self.rel / '1.0.0'
        vor_a = abdruck(a)
        self.installieren(self.quelle('zwei', '1.0.1', neu='neu', **{'public/a.css': 'b'}))
        b = self.rel / '1.0.1'
        for n in ('client-dist/prog', 'bin/tu', 'installer/vorlagen/v', 'modules/kasse/x.php', 'lib/praxisherz/eins.py'):
            self.assertTrue(gleich(a / n, b / n), n)
        for n in ('VERSION', 'public/a.css'):
            self.assertFalse(gleich(a / n, b / n), n)
        self.assertEqual((b / 'public/a.css').read_text(), 'b')
        self.assertEqual(abdruck(a), vor_a, 'die vorige Fassung bleibt, wie sie war')
        self.assertTrue((b / 'lib/verweis').is_symlink())
        self.assertFalse((b / 'modules/beispiel').exists())
        self.assertEqual({stat.S_IMODE(p.stat().st_mode) for p in b.rglob('*')}, {0o644, 0o755})
        # Vorab Übersetztes passt zu den geteilten Quelltexten (Zeit und Größe), sonst übersetzte es jeder Start neu
        for pyc in (b / 'lib/praxisherz/__pycache__').glob('eins*.pyc'):
            self.assertEqual(int.from_bytes(pyc.read_bytes()[8:12], 'little'), int((b / 'lib/praxisherz/eins.py').stat().st_mtime))
        vor_b = abdruck(b)
        # Rückweg: der Installer der vorigen Fassung legt sie aus sich selbst neu an, während „current“ noch die neue ist
        self.installieren(a)
        self.assertEqual(os.readlink(self.t / 'opt/core/current'), 'releases/1.0.0')
        self.assertEqual({k: v[:3] + v[4:] for k, v in abdruck(a).items()}, {k: v[:3] + v[4:] for k, v in vor_a.items()}, 'gleicher Inhalt, gleiche Rechte')
        self.assertEqual(abdruck(b), vor_b)
        self.assertTrue(gleich(a / 'client-dist/prog', b / 'client-dist/prog'))
        # dieselbe Fassung noch einmal, und zweimal aus sich selbst
        self.installieren(self.t / 'zwei')
        self.installieren(b)
        self.installieren(b)
        self.assertEqual({k: v[4:] for k, v in abdruck(b).items()}, {k: v[4:] for k, v in vor_b.items()})
        # Quelle danach ändern (git pull schreibt im Klon): nie mit ihr geteilt
        (self.t / 'zwei/core/public/a.css').write_text('später')
        self.assertEqual((b / 'public/a.css').read_text(), 'b')
        inhalt = {k: v[4:] for k, v in abdruck(a).items()}
        shutil.rmtree(b)                                                 # Aufräumen alter Fassungen
        self.assertEqual({k: v[4:] for k, v in abdruck(a).items()}, inhalt)

    def test_ohne_teilen_eine_gewoehnliche_kopie(self):
        self.installieren(self.quelle('eins', '1.0.0'))
        vorher = abdruck(self.rel / '1.0.0')
        q = self.quelle('zwei', '1.0.1')
        # bricht mittendrin ab, nachdem schon geteilt wurde: von vorn kopieren, nie über geteilte Dateien
        (q / 'core/lib/praxisherz/teilen.py').write_text('import os, sys\nos.makedirs(sys.argv[2], exist_ok=True)\n'
                                                         'os.link(sys.argv[3] + "/VERSION", sys.argv[2] + "/VERSION") if sys.argv[3] else None\nsys.exit(1)\n')
        self.installieren(q)
        self.assertEqual((self.rel / '1.0.1/VERSION').read_text(), '1.0.1')
        self.assertEqual((self.rel / '1.0.0/VERSION').read_text(), '1.0.0')
        self.assertEqual(abdruck(self.rel / '1.0.0'), vorher)
        self.assertFalse(gleich(self.rel / '1.0.0/client-dist/prog', self.rel / '1.0.1/client-dist/prog'))

    def test_klon_baut_und_uebernimmt(self):
        self.installieren(self.quelle('eins', '1.0.0', 'v1', klon=True))
        a = self.rel / '1.0.0'
        vorher = abdruck(a)
        self.assertIn('Unverändert, übernommen', self.installieren(self.quelle('zwei', '1.0.1', 'v1', klon=True)))
        self.assertTrue(gleich(a / 'client-dist/prog', self.rel / '1.0.1/client-dist/prog'))
        self.installieren(self.quelle('drei', '1.0.2', 'v2', klon=True))
        self.assertEqual((self.rel / '1.0.2/client-dist/prog').read_text(), 'v2\n')
        self.assertNotEqual((self.rel / '1.0.2/client-dist.quelle').read_text(), (a / 'client-dist.quelle').read_text())
        self.assertEqual(abdruck(a), vorher)


class Modul(Grund):
    def test_deploy_teilt_und_aendert_die_vorige_nicht(self):
        with mock.patch.object(module, 'PROGRAMS', self.t / 'opt'):
            for v, neu in (('1.0.0', 'a'), ('1.0.1', 'b')):
                for n, i in (('gross', 'g' * 9000), ('x.php', neu), ('bin/update', '#!/bin/sh\n')):
                    self.datei(f'q{v}/{n}', i, 0o755 if n == 'bin/update' else 0o664)
                vorher = abdruck(self.t / 'opt/kasse/releases/1.0.0') if v == '1.0.1' else {}
                module.deploy(self.t / f'q{v}', {'module': {'id': 'kasse', 'version': v}})
            a, b = (self.t / f'opt/kasse/releases/{v}/kasse' for v in ('1.0.0', '1.0.1'))
            self.assertEqual([gleich(a / n, b / n) for n in ('gross', 'bin/update', 'x.php')], [True, True, False])
            self.assertEqual(abdruck(a.parent), vorher)
            shutil.rmtree(a.parent)
            self.assertEqual((b / 'gross').read_text(), 'g' * 9000)


class NiemandSchreibtHinein(unittest.TestCase):
    """Programmordner gehören root; Dienste dürfen dort nie schreiben, und root-Programme legen nur neu an."""

    def test_kein_dienst_mit_schreibrecht(self):
        for f in [*ROOT.glob('installer/vorlagen/*'), *ROOT.glob('modules/*/systemd/*')]:
            if f.is_file():
                self.assertNotRegex(f.read_text(encoding='utf-8'), r'(?m)^(ReadWritePaths|BindPaths|StateDirectory)=.*/opt', str(f))

    def test_installer_schreibt_nur_in_die_neue_fassung(self):
        t = (ROOT / 'installer/install.sh').read_text(encoding='utf-8')
        self.assertNotRegex(t, r'(?m)(>|\btee|sed -i\S*.*)\s*"?/opt/praxisherz/core/(current|releases)')
        for ziel in re.findall(r'(?m)^\s*(?:install|cp)\b[^#\n]*\s("?/opt/praxisherz/[^\s;]+)$', t):
            self.assertRegex(ziel, r'^"?/opt/praxisherz(/core(/releases)?)?"?$', 'nur Ordner anlegen')
        # In der neuen Fassung wird eine vorhandene Datei erst gelöscht: Sie könnte schon geteilt sein
        for z in re.findall(r'(?m)^.*>\s*"\$tmp/.*$', t):
            self.assertRegex(z, r'rm -f -- "\$tmp/client-dist\.quelle";', z)
        self.assertNotRegex(t, r'(?m)^[^#\n]*cp -r -- [^\n]*"\$tmp')


if __name__ == '__main__':
    unittest.main()
