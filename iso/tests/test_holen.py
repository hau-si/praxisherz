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
    lizenz: dict = {}       # gültiger Schlüssel -> gebundene Server-Kennung ('' = noch frei)

    def do_GET(self):
        if self.path.startswith('/v1/'):       # nachgestellter Lizenzserver: nur mit gültigem Schlüssel und derselben Server-Kennung
            key, sid = self.headers.get('X-Praxisherz-Lizenz', ''), self.headers.get('X-Praxisherz-Server', '')
            if key not in self.lizenz or self.lizenz[key] not in ('', sid):
                self.send_response(403)
                self.end_headers()
                self.wfile.write(json.dumps({'fehler': 'Lizenz nicht gültig (unbekannt).'}).encode())
                return
            self.lizenz[key] = sid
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

    def test_mitgelieferte_basis_ohne_lizenzschluessel(self):
        # Fertige VM: Basis liegt im Abbild; kein Download, kein Lizenzserver, keine Frage nach dem Schlüssel.
        rel = self.release('0.22.0', True)
        lokal = Path(self.tmp.name) / 'basis'
        lokal.mkdir()
        for x in rel['assets']:
            (lokal / x['name']).write_bytes(Schein.routen['/dl/' + x['name']])
        self.setze([])                                    # GitHub hat nichts: es zählt nur der Ordner
        server = Path(self.tmp.name) / 'server.json'
        server.write_text(json.dumps(['https://lizenz.example.org']))
        with mock.patch.object(holen, 'LIZENZ_SERVER', server), mock.patch('builtins.input', side_effect=AssertionError('Schlüssel abgefragt')):
            rc, ziel = self.lauf('--kanal', 'stabil', '--lokal', str(lokal))
        self.assertEqual((rc, (ziel / 'core' / 'VERSION').read_text()), (0, '0.22.0'))
        # Leerer oder fehlender Ordner: wie ohne Angabe (hier ohne Lizenzserver von GitHub)
        self.setze([self.release('0.21.4', True)])
        rc, ziel = self.lauf('--kanal', 'stabil', '--ohne-lizenz', '--lokal', str(Path(self.tmp.name) / 'gibtsnicht'))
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
            rc, ziel = self.lauf('--kanal', 'stabil', '--ohne-lizenz', '--unsigniert-erlauben', '--vorabversion-erlauben', '--ohne-rueckfrage')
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

    def test_lizenzserver_mit_schluessel_am_bildschirm(self):
        """Privates Repository: Abfrage am Bildschirm, bis der Schlüssel passt; Schlüssel und Server-Kennung landen in /etc/praxisherz/lizenz."""
        gut, falsch = 'PH-ABCDE-FGHJK-LMNPQ-RSTUV-WXYZ2', 'PH-AAAAA-AAAAA-AAAAA-AAAAA-AAAAA'
        Schein.lizenz = {gut: ''}
        rel = self.release('1.5.0', signiert=True)
        liste = [{'part': 'core', 'version': '1.5.0', 'prerelease': False, 'assets': {a['name']: 'https://lizenz.example.org/v1/datei/core-v1.5.0/' + a['name'] for a in rel['assets']}},
                 {'part': 'kasse', 'version': '9.9.9', 'prerelease': False, 'assets': {}}]
        Schein.routen['/v1/releases'] = json.dumps(liste).encode()
        for a in rel['assets']:
            Schein.routen['/v1/datei/core-v1.5.0/' + a['name']] = Schein.routen['/dl/' + a['name']]
        etc = Path(self.tmp.name) / 'etc-lizenz'
        eingaben, meldungen = iter(['unsinn', falsch, ' ph-abcde-fghjk-lmnpq-rstuv-wxyz2 ']), []
        quelle = holen.schluessel_fragen([self.base], eingabe=lambda _: next(eingaben), ausgabe=meldungen.append, ordner=etc)
        self.assertEqual(quelle.schluessel, gut)
        self.assertIn('nicht die richtige Form', ' '.join(meldungen))
        self.assertIn('Lizenz nicht gültig', ' '.join(meldungen))
        self.assertEqual((etc / 'schluessel').read_text().strip(), gut)
        self.assertEqual((etc / 'schluessel').stat().st_mode & 0o777, 0o600)
        kennung = (etc / 'server-id').read_text().strip()
        self.assertRegex(kennung, r'^[0-9a-f]{32}$')
        self.assertEqual(Schein.lizenz[gut], kennung, 'der Schlüssel muss an diese Server-Kennung gebunden sein')
        ziel = Path(self.tmp.name) / 'lz'
        info = holen.release_holen('stabil', False, self.keys, ziel, quelle)
        self.assertIn('Basis 1.5.0, signiert, über den Lizenzserver', info)
        self.assertEqual((ziel / 'core' / 'VERSION').read_text(), '1.5.0')
        # Zweiter Start: Schlüssel ist gespeichert, keine Frage mehr; Kennung bleibt dieselbe.
        q2 = holen.schluessel_fragen([self.base], eingabe=lambda _: self.fail('darf nicht fragen'), ausgabe=meldungen.append, ordner=etc)
        self.assertEqual((q2.schluessel, q2.kennung), (gut, kennung))
        # Fremde Adresse in der Liste führt nirgendwo anders hin; Adressen außerhalb des Musters werden abgelehnt.
        with self.assertRaises(holen.Fehler):
            quelle.datei('https://example.org/etc/passwd')
        # Erste Adresse nicht erreichbar: die zweite antwortet.
        self.assertEqual(len(holen.Lizenzserver(['http://127.0.0.1:9', self.base], gut, kennung).releases()), 2)
        # Mit --lizenz (ohne Bildschirm) gibt es genau einen Versuch.
        with self.assertRaises(holen.Fehler):
            holen.schluessel_fragen([self.base], falsch, ordner=Path(self.tmp.name) / 'etc2')
        with self.assertRaises(holen.Fehler):
            holen.schluessel_fragen([self.base], eingabe=lambda _: (_ for _ in ()).throw(EOFError()), ausgabe=meldungen.append, ordner=Path(self.tmp.name) / 'etc3')

    def test_lizenzserver_ueber_die_befehlszeile(self):
        gut = 'PH-BBBBB-CCCCC-DDDDD-EEEEE-FFFFF'
        Schein.lizenz = {gut: ''}
        rel = self.release('1.6.0', signiert=False, vorab=True)
        Schein.routen['/v1/releases'] = json.dumps([{'part': 'core', 'version': '1.6.0', 'prerelease': True, 'assets': {a['name']: self.base + '/v1/datei/core-v1.6.0/' + a['name'] for a in rel['assets']}}]).encode()
        for a in rel['assets']:
            Schein.routen['/v1/datei/core-v1.6.0/' + a['name']] = Schein.routen['/dl/' + a['name']]
        etc = Path(self.tmp.name) / 'etc-cli'
        alt, holen.LIZENZ_ETC = holen.LIZENZ_ETC, etc
        try:
            # holen.schluessel_fragen nimmt den Ordner als Vorgabe beim Laden des Moduls; für den Aufruf über main() zeitweise ersetzen.
            fragen = holen.schluessel_fragen
            holen.schluessel_fragen = lambda adressen, vorgabe='', **kw: fragen(adressen, vorgabe, ordner=etc, **{k: v for k, v in kw.items() if k != 'ordner'})
            rc, ziel = self.lauf('--kanal', 'beta', '--unsigniert-erlauben', '--lizenz-server', self.base, '--lizenz', gut)
            self.assertEqual(rc, 0)
            self.assertEqual((ziel / 'core' / 'VERSION').read_text(), '1.6.0')
            self.assertEqual(self.lauf('--kanal', 'beta', '--unsigniert-erlauben', '--lizenz-server', self.base, '--lizenz', 'PH-FALSCH')[0], 1)
            self.assertEqual(self.lauf('--lizenz-server', 'ftp://x', '--lizenz', gut)[0], 1)
        finally:
            holen.schluessel_fragen, holen.LIZENZ_ETC = fragen, alt

    def test_adressen_des_lizenzservers(self):
        d = Path(self.tmp.name) / 'server.json'
        d.write_text(json.dumps({'adressen': ['https://lizenz.example.org/', 'http://unsicher.example.org', 'https://b.example.org/pfad', 5]}))
        self.assertEqual(holen.lizenz_adressen(d), ['https://lizenz.example.org', 'https://b.example.org/pfad'])
        self.assertEqual(holen.lizenz_adressen(Path(self.tmp.name) / 'fehlt.json'), [])
        echte = holen.lizenz_adressen(Path(__file__).resolve().parents[2] / 'installer' / 'lizenz' / 'server.json')
        self.assertIn('https://lizenz.praxisherz.de', echte)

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
        self.assertEqual(holen.ipv4_adressen('192.168.111.89 10.0.0.5 127.0.0.1 169.254.1.2 fe80::1 2001:db8::1 192.168.111.89 x\n'),
                         ['192.168.111.89', '10.0.0.5'])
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
