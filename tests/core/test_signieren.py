"""Signieren der Releases: Prüfcode, Prüfung hochgeladener Signaturen (scripts/signaturen-pruefen) mit nachgestelltem GitHub, Workflow."""
import http.server
import importlib.machinery
import importlib.util
import json
import os
import subprocess
import sys
import tempfile
import threading
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))
from praxisherz import release  # noqa: E402


def skript(name):
    lader = importlib.machinery.SourceFileLoader(name.replace('-', '_'), str(ROOT / 'scripts' / name))
    spec = importlib.util.spec_from_loader(lader.name, lader)
    m = importlib.util.module_from_spec(spec)
    alt, sys.dont_write_bytecode = sys.dont_write_bytecode, True
    try:
        lader.exec_module(m)
    finally:
        sys.dont_write_bytecode = alt
    return m


class Pruefcode(unittest.TestCase):
    def test_wie_im_programm(self):
        # dieselben Werte wie TestPruefcode in werkzeuge/signieren/signieren_test.go
        c = skript('release-pruefcode').pruefcode
        self.assertEqual(c({'qm-2.0.0-beta.1.manifest.json': b'zwei', 'core-1.0.0.manifest.json': b'eins'}), '03b8-9fb4-de0c-e9c0-83c2')


class Signaturen(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.t = Path(tmp.name)
        for o in ('keys', 'signaturen'):
            (self.t / o).mkdir()
        self.schluessel = self.t / 'privat.pem'
        self.fremd = self.t / 'fremd.pem'
        for p in (self.schluessel, self.fremd):
            subprocess.run([release.OPENSSL, 'genpkey', '-algorithm', 'ed25519', '-out', str(p)], check=True, capture_output=True)
        subprocess.run([release.OPENSSL, 'pkey', '-in', str(self.schluessel), '-pubout', '-out', str(self.t / 'keys/probe.pub.pem')], check=True, capture_output=True)
        (self.t / 'inhalt').write_text('x')
        self.dateien, self.releases, test = {}, {}, self

        class Github(http.server.BaseHTTPRequestHandler):
            def do_GET(self):
                if self.path.startswith('/releases/tags/'):
                    r = test.releases.get(self.path.rsplit('/', 1)[1])
                    b = None if r is None else json.dumps({'assets': [{'name': n, 'url': f'http://127.0.0.1:{test.port}/datei/{n}'} for n in r]}).encode()
                else:
                    b = test.dateien.get(self.path.rsplit('/', 1)[1])
                self.send_response(404 if b is None else 200)
                self.end_headers()
                self.wfile.write(b or b'')

            def log_message(self, *a):
                pass
        s = http.server.ThreadingHTTPServer(('127.0.0.1', 0), Github)
        self.port = s.server_port
        threading.Thread(target=s.serve_forever, daemon=True).start()
        self.addCleanup(s.server_close)
        self.addCleanup(s.shutdown)

    def neu(self, teil, version):
        n = release.names(teil, version)
        self.dateien[n['manifest']] = release.build(teil, version, 'beta', {f'{teil}/x': self.t / 'inhalt'}, {})[1]
        self.releases[f'{teil}-v{version}'] = [n['archive'], n['manifest']]
        return n

    def sig(self, name, schluessel=None):
        (self.t / 'm').write_bytes(self.dateien[name])
        return release.sign(self.t / 'm', schluessel or self.schluessel)

    def lauf(self):
        ziel = self.t / f'aus{len(list(self.t.glob("aus*")))}'
        r = subprocess.run([sys.executable, '-B', str(ROOT / 'scripts/signaturen-pruefen'), str(ziel)], capture_output=True, text=True, timeout=60, env={
            **os.environ, 'SIGNATUREN_API': f'http://127.0.0.1:{self.port}', 'SIGNATUREN_ORDNER': str(self.t / 'signaturen'), 'SIGNATUREN_SCHLUESSEL': str(self.t / 'keys')})
        return r.returncode, r.stdout + r.stderr, (ziel / 'liste.txt').read_text(), {p.name for p in ziel.glob('*.sig')}

    def test_nur_gueltige(self):
        a, b, c = self.neu('core', '1.0.0-beta.1'), self.neu('kalender', '0.1.0'), self.neu('qm', '0.2.0')
        o = self.t / 'signaturen'
        (o / 'README.md').write_text('Text')
        self.assertEqual(self.lauf()[::2], (0, ''))
        for n in (a, b):
            (o / n['signature']).write_bytes(self.sig(n['manifest']))
        code, text, liste, da = self.lauf()
        self.assertEqual((code, liste, da), (0, f'core-v1.0.0-beta.1 {a["signature"]}\nkalender-v0.1.0 {b["signature"]}\n', {a['signature'], b['signature']}), text)
        # Eine falsche hält die richtigen nicht auf, der Lauf ist aber rot
        (o / c['signature']).write_bytes(self.sig(c['manifest'], self.fremd))
        for name, inhalt in (('core-9.9.9.manifest.json', b'x' * 64), ('geheim.pem', b'x' * 64), ('kalender-0.1.0.tar.gz', b'x' * 64), ('qm-0.2.1.manifest.json.sig', b'x')):
            (o / name).write_bytes(inhalt)
        code, text, liste, da = self.lauf()
        self.assertEqual((code, da), (1, {a['signature'], b['signature']}), text)
        self.assertEqual(text.count('::error::'), 5, text)
        self.assertIn('muss er gewechselt werden', text)

    def test_ganzer_ordner_und_altes(self):
        n = self.neu('core', '1.0.0')
        o = self.t / 'signaturen/Praxisherz-Signaturen'
        o.mkdir()
        (o / n['signature']).write_bytes(self.sig(n['manifest']))
        (self.t / 'signaturen/fax-0.1.0.manifest.json.sig').write_bytes(b'x' * 64)      # Release gelöscht: nur ein Hinweis
        code, text, liste, da = self.lauf()
        self.assertEqual((code, da), (0, {n['signature']}), text)
        self.assertIn('::warning::Release fax-v0.1.0', text)

    def test_vorhandene(self):
        n = self.neu('core', '1.0.0')
        (self.t / 'signaturen' / n['signature']).write_bytes(self.sig(n['manifest']))
        self.releases['core-v1.0.0'].append(n['signature'])
        self.dateien[n['signature']] = b'x' * 64                                     # falsche am Release: ersetzen
        self.assertEqual(self.lauf()[3], {n['signature']})
        self.dateien[n['signature']] = self.sig(n['manifest'])                       # gültige bleibt
        code, text, liste, da = self.lauf()
        self.assertEqual((code, liste, da), (0, '', set()), text)

    def test_ordner_im_repository_sauber(self):
        for p in (ROOT / 'signaturen').iterdir():
            self.assertTrue(p.name == 'README.md' or p.name.endswith('.manifest.json.sig'), p.name)


if __name__ == '__main__':
    unittest.main()
