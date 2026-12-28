"""holen.py gegen einen lokalen Schein-GitHub-Server: signiert, unsigniert, manipuliert, Zweig-Rückfall."""
import contextlib
import hashlib
import http.server
import importlib.util
import io
import json
import os
import subprocess
import tarfile
import tempfile
import threading
import unittest
from unittest import mock
from pathlib import Path

os.environ['PRAXISHERZ_TEST_HTTP'] = '1'
spec = importlib.util.spec_from_file_location('holen', Path(__file__).resolve().parents[1] / 'holen.py')
holen = importlib.util.module_from_spec(spec)
spec.loader.exec_module(holen)


def archiv(dateien: dict, prefix: str = '') -> bytes:
    buf = io.BytesIO()
    with tarfile.open(fileobj=buf, mode='w:gz') as t:
        for name, inhalt in dateien.items():
            i = tarfile.TarInfo(prefix + name)
            i.size = len(inhalt)
            i.mode = 0o755 if name.endswith('.sh') else 0o644
            t.addfile(i, io.BytesIO(inhalt))
    return buf.getvalue()


class Schein(http.server.BaseHTTPRequestHandler):
    routen: dict = {}

    def do_GET(self):
        d = self.routen.get(self.path.split('?')[0])
        self.send_response(200 if d is not None else 404)
        self.end_headers()
        self.wfile.write(d or b'')

    def log_message(self, *a):
        pass


class Holen(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.TemporaryDirectory()
        t = Path(cls.tmp.name)
        cls.key = t / 'priv.pem'
        subprocess.run(['openssl', 'genpkey', '-algorithm', 'ed25519', '-out', str(cls.key)], check=True, capture_output=True)
        cls.keys = t / 'keys'
        cls.keys.mkdir()
        subprocess.run(['openssl', 'pkey', '-in', str(cls.key), '-pubout', '-out', str(cls.keys / 'a.pem')], check=True, capture_output=True)
        cls.server = http.server.ThreadingHTTPServer(('127.0.0.1', 0), Schein)
        threading.Thread(target=cls.server.serve_forever, daemon=True).start()
        cls.base = f'http://127.0.0.1:{cls.server.server_port}'
        holen.API = cls.base

    @classmethod
    def tearDownClass(cls):
        cls.server.shutdown()
        cls.tmp.cleanup()

    def release(self, version, signiert, vorab=False, kaputt=False):
        tar = archiv({'installer/install.sh': b'#!/bin/bash\n', 'core/VERSION': version.encode()})
        manifest = json.dumps({'archive': {'name': f'core-{version}.tar.gz', 'sha256': hashlib.sha256(tar).hexdigest(), 'size': len(tar)}}).encode()
        if kaputt:
            tar = tar + b'x'
        R = Schein.routen
        R[f'/dl/core-{version}.tar.gz'], R[f'/dl/core-{version}.manifest.json'] = tar, manifest
        assets = [{'name': f'core-{version}.tar.gz', 'browser_download_url': f'{self.base}/dl/core-{version}.tar.gz'},
                  {'name': f'core-{version}.manifest.json', 'browser_download_url': f'{self.base}/dl/core-{version}.manifest.json'}]
        if signiert:
            m = Path(self.tmp.name) / 'm'
            m.write_bytes(manifest)
            sig = subprocess.run(['openssl', 'pkeyutl', '-sign', '-inkey', str(self.key), '-rawin', '-in', str(m)], capture_output=True, check=True).stdout
            R[f'/dl/core-{version}.manifest.json.sig'] = sig
            assets.append({'name': f'core-{version}.manifest.json.sig', 'browser_download_url': f'{self.base}/dl/core-{version}.manifest.json.sig'})
        return {'tag_name': f'core-v{version}', 'prerelease': vorab, 'draft': False, 'assets': assets}

    def setze(self, releases):
        Schein.routen['/repos/hau-si/praxisherz/releases'] = json.dumps(releases).encode()

    def lauf(self, *args):
        ziel = Path(self.tmp.name) / ('z' + str(len(os.listdir(self.tmp.name))))
        rc = holen.main(['--ziel', str(ziel), '--schluessel', str(self.keys), '--ohne-installer', *args])
        return rc, ziel

    def test_signiertes_stabiles_release(self):
        self.setze([self.release('0.21.4', True), self.release('0.21.5-beta.1', False, vorab=True)])
        rc, ziel = self.lauf('--kanal', 'stabil')
        self.assertEqual(rc, 0)
        self.assertEqual((ziel / 'core' / 'VERSION').read_text(), '0.21.4')
        self.assertTrue(os.access(ziel / 'installer' / 'install.sh', os.X_OK))

    def test_beta_ohne_signatur_nur_mit_erlaubnis(self):
        self.setze([self.release('0.21.4', True), self.release('0.21.5-beta.1', False, vorab=True)])
        self.assertEqual(self.lauf('--kanal', 'beta')[0], 1)
        rc, ziel = self.lauf('--kanal', 'beta', '--unsigniert-erlauben')
        self.assertEqual(rc, 0)
        self.assertEqual((ziel / 'core' / 'VERSION').read_text(), '0.21.5-beta.1')

    def test_stabil_ohne_endversion_nimmt_vorabversion_mit_warnung(self):
        self.setze([self.release('0.22.0-beta.9', False, vorab=True)])
        self.assertEqual(self.lauf('--kanal', 'stabil', '--unsigniert-erlauben')[0], 1)          # ohne Erlaubnis kein Rückgriff
        self.assertEqual(self.lauf('--kanal', 'stabil', '--vorabversion-erlauben')[0], 1)        # nur zusammen mit --unsigniert-erlauben
        fehler = io.StringIO()
        with contextlib.redirect_stderr(fehler):
            rc, ziel = self.lauf('--kanal', 'stabil', '--unsigniert-erlauben', '--vorabversion-erlauben')
        self.assertEqual(rc, 0)
        self.assertEqual((ziel / 'core' / 'VERSION').read_text(), '0.22.0-beta.9')
        self.assertIn('WARNUNG: Es gibt noch keine Endversion', fehler.getvalue())
        # Gibt es eine signierte Endversion, bleibt es bei ihr (ohne Warnung).
        self.setze([self.release('0.22.0', True), self.release('0.22.1-beta.1', False, vorab=True)])
        fehler = io.StringIO()
        with contextlib.redirect_stderr(fehler):
            rc, ziel = self.lauf('--kanal', 'stabil', '--unsigniert-erlauben', '--vorabversion-erlauben')
        self.assertEqual((rc, (ziel / 'core' / 'VERSION').read_text()), (0, '0.22.0'))
        self.assertNotIn('WARNUNG', fehler.getvalue())

    def test_mitgelieferte_basis_ohne_download(self):
        # Fertige VM: Basis liegt im Abbild; kein Download, keine Frage am Bildschirm.
        rel = self.release('0.22.0', True)
        lokal = Path(self.tmp.name) / 'basis'
        lokal.mkdir()
        for x in rel['assets']:
            (lokal / x['name']).write_bytes(Schein.routen['/dl/' + x['name']])
        self.setze([])                                    # GitHub hat nichts: es zählt nur der Ordner
        with mock.patch('builtins.input', side_effect=AssertionError('Frage gestellt')):
            rc, ziel = self.lauf('--kanal', 'stabil', '--lokal', str(lokal))
        self.assertEqual((rc, (ziel / 'core' / 'VERSION').read_text()), (0, '0.22.0'))
        # Leerer oder fehlender Ordner: wie ohne Angabe von GitHub
        self.setze([self.release('0.21.4', True)])
        rc, ziel = self.lauf('--kanal', 'stabil', '--lokal', str(Path(self.tmp.name) / 'gibtsnicht'))
        self.assertEqual((rc, (ziel / 'core' / 'VERSION').read_text()), (0, '0.21.4'))
        # Manipuliertes Archiv im Ordner wird abgelehnt.
        (lokal / 'core-0.22.0.tar.gz').write_bytes(b'kaputt')
        with contextlib.redirect_stderr(io.StringIO()):
            self.assertEqual(self.lauf('--kanal', 'stabil', '--lokal', str(lokal))[0], 1)

    def test_rueckfrage_am_bildschirm(self):
        self.setze([self.release('0.22.0-beta.9', False, vorab=True)])
        ziel = Path(self.tmp.name) / 'rueckfrage'
        with contextlib.redirect_stderr(io.StringIO()):
            with self.assertRaises(holen.Fehler):
                holen.release_holen('beta', True, self.keys, ziel, bestaetigen=lambda: False)
        self.assertFalse(ziel.exists())   # abgelehnt: nichts ausgepackt
        with contextlib.redirect_stderr(io.StringIO()):
            self.assertIn('UNSIGNIERT', holen.release_holen('beta', True, self.keys, ziel, bestaetigen=lambda: True))
        self.assertTrue(holen.am_bildschirm_bestaetigen(lambda _t: ' Ja '))
        self.assertFalse(holen.am_bildschirm_bestaetigen(lambda _t: ''))
        self.assertFalse(holen.am_bildschirm_bestaetigen(lambda _t: (_ for _ in ()).throw(EOFError())))

    def test_fertige_vm_ohne_rueckfrage(self):
        # Fertige VM: auch am Bildschirm nur Warnung, keine Frage (Wunsch des Nutzers 16.12.2026: Erststart ohne Eingabe).
        self.setze([self.release('0.22.0-beta.9', False, vorab=True)])
        fehler = io.StringIO()
        with mock.patch.object(holen.sys.stdin, 'isatty', return_value=True), \
                mock.patch.object(holen, 'am_bildschirm_bestaetigen', side_effect=AssertionError('Rückfrage gestellt')), contextlib.redirect_stderr(fehler):
            rc, ziel = self.lauf('--kanal', 'stabil', '--unsigniert-erlauben', '--vorabversion-erlauben', '--ohne-rueckfrage')
        self.assertEqual((rc, (ziel / 'core' / 'VERSION').read_text()), (0, '0.22.0-beta.9'))
        self.assertIn('WARNUNG', fehler.getvalue())

    def test_falscher_schluessel_wird_abgelehnt(self):
        self.setze([self.release('0.21.4', True)])
        fremd = Path(self.tmp.name) / 'fremd'
        fremd.mkdir(exist_ok=True)
        k = fremd / 'k.pem'
        subprocess.run(['openssl', 'genpkey', '-algorithm', 'ed25519', '-out', str(k)], check=True, capture_output=True)
        subprocess.run(['openssl', 'pkey', '-in', str(k), '-pubout', '-out', str(fremd / 'p.pem')], check=True, capture_output=True)
        (fremd / 'k.pem').unlink()
        ziel = Path(self.tmp.name) / 'zf'
        self.assertEqual(holen.main(['--ziel', str(ziel), '--schluessel', str(fremd), '--ohne-installer']), 1)
        self.assertFalse(ziel.exists())

    def test_manipuliertes_archiv(self):
        self.setze([self.release('0.21.6', True, kaputt=True)])
        self.assertEqual(self.lauf('--kanal', 'stabil')[0], 1)

    def test_auspacken_lehnt_ausbrecher_ab(self):
        schlecht = archiv({'../evil': b'x'})
        with self.assertRaises(holen.Fehler):
            holen.auspacken(schlecht, Path(self.tmp.name) / 'a')
        buf = io.BytesIO()
        with tarfile.open(fileobj=buf, mode='w:gz') as t:
            i = tarfile.TarInfo('link')
            i.type = tarfile.SYMTYPE
            i.linkname = '/etc/passwd'
            t.addfile(i)
        with self.assertRaises(holen.Fehler):
            holen.auspacken(buf.getvalue(), Path(self.tmp.name) / 'b')

    def test_kein_release_dann_zweig(self):
        self.setze([])
        inhalt = {'installer/install.sh': b'#!/bin/bash\n', 'core/VERSION': b'x'}
        Schein.routen['/hau-si/praxisherz/archive/refs/heads/beta.tar.gz'] = archiv(inhalt, 'praxisherz-beta/')
        orig = holen.holen
        holen.holen = lambda url, g=holen.MAX_ARCHIV: orig(url.replace('https://github.com', self.base), g)
        try:
            self.assertEqual(self.lauf('--kanal', 'stabil')[0], 1)
            rc, ziel = self.lauf('--kanal', 'stabil', '--unsigniert-erlauben', '--zweig', 'beta')
        finally:
            holen.holen = orig
        self.assertEqual(rc, 0)
        self.assertTrue((ziel / 'installer' / 'install.sh').is_file())

    def test_nur_https(self):
        os.environ.pop('PRAXISHERZ_TEST_HTTP')
        try:
            with self.assertRaises(holen.Fehler):
                holen.holen('http://example.org/x')
        finally:
            os.environ['PRAXISHERZ_TEST_HTTP'] = '1'


class Servernamen(unittest.TestCase):
    """Die Einrichtungsseite steht am Bildschirm als https://<IP>; die IP muss deshalb unter den Servernamen sein (sonst nginx 421)."""

    def test_ipv4_adressen(self):
        self.assertEqual(holen.ipv4_adressen('192.0.2.89 10.0.0.5 127.0.0.1 169.254.1.2 fe80::1 2001:db8::1 192.0.2.89 x\n'),
                         ['192.0.2.89', '10.0.0.5'])
        self.assertEqual(holen.ipv4_adressen(''), [])

    def test_installer_mit_ip_und_name(self):
        with tempfile.TemporaryDirectory() as d:
            (Path(d) / 'installer').mkdir()
            (Path(d) / 'installer' / 'install.sh').write_text('exit 0\n')
            with mock.patch.object(holen, 'ipv4_adressen', return_value=['192.0.2.10']), mock.patch.object(holen.subprocess, 'call', return_value=0) as c, \
                    contextlib.redirect_stdout(io.StringIO()):
                self.assertEqual(holen.installer_starten(Path(d), 'praxisherz', 'Praxis Beispiel'), 0)
        self.assertEqual(c.call_args.args[0][2:], ['--name', '192.0.2.10', '--name', 'praxisherz', '--praxis', 'Praxis Beispiel'])


if __name__ == '__main__':
    unittest.main()
