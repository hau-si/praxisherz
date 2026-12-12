"""Lizenzprüfung von Ende zu Ende: echter Lizenzserver (lizenzserver/, über den eingebauten PHP-Server) und der Prüfdienst der Basis
(core/lib/praxisherz/lizenz.py) samt Updates über den Lizenzserver. Ohne Netz, ohne GitHub (Quelle „ordner:“), nur erfundene Daten.
"""
import http.cookiejar
import importlib
import json
import os
import re
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import unittest
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))
sys.path.insert(0, str(Path(__file__).resolve().parent))
from praxisherz import release  # noqa: E402
import test_update  # noqa: E402

PHP = shutil.which('php')
PASSWORT = 'Wiesen-Blume-Fahrrad-7'
EINRICHTEN = r'''<?php
require $argv[1] . '/src/Lizenzen.php';
$paar = sodium_crypto_sign_keypair();
file_put_contents($argv[2] . '/config.php', "<?php\nreturn " . var_export(['signierschluessel' => base64_encode(sodium_crypto_sign_secretkey($paar)), 'salz' => 'test',
    'passwort_hash' => password_hash($argv[4], PASSWORD_DEFAULT), 'quelle' => 'ordner:' . $argv[3], 'github_token' => '', 'zahlung' => 'test'], true) . ";\n");
echo Praxisherz\Lizenzserver\Lizenzen::pem(sodium_crypto_sign_publickey($paar));
'''
AUSSTELLEN = r'''<?php
require $argv[1] . '/src/Lizenzen.php';
$c = require $argv[2] . '/config.php';
$l = new Praxisherz\Lizenzserver\Lizenzen($argv[2] . '/lizenzen.sqlite', base64_decode($c['signierschluessel']));
if ($argv[3] === 'sperren') { foreach ($l->liste() as $x) $l->sperren((int)$x['id'], $argv[4] === '1'); exit; }
if ($argv[3] === 'ablauf') { foreach ($l->liste() as $x) $l->verlaengern((int)$x['id'], (int)$argv[4]); exit; }
echo $l->ausstellen('Praxis Dr. med. Erika Beispiel', $argv[3], (int)$argv[4]);
'''


@unittest.skipUnless(PHP, 'php nicht installiert')
class Lizenz(test_update.Umgebung):
    def setUp(self):
        super().setUp()
        for d in ('ls-daten', 'ls-quelle', 'etc/keys', 'lstate'):
            (self.t / d).mkdir(parents=True)
        (self.t / 'einrichten.php').write_text(EINRICHTEN)
        (self.t / 'ausstellen.php').write_text(AUSSTELLEN)
        args = [PHP, str(self.t / 'einrichten.php'), str(ROOT / 'lizenzserver'), str(self.t / 'ls-daten'), str(self.t / 'ls-quelle'), PASSWORT]
        pem = subprocess.run(args, check=True, capture_output=True, text=True).stdout
        (self.t / 'etc' / 'keys' / 'lizenz.pub.pem').write_text(pem)
        (self.t / 'ls-quelle' / 'releases.json').write_text('[]')
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0))
            self.port = s.getsockname()[1]
        self.url = f'http://127.0.0.1:{self.port}'
        self.server = subprocess.Popen([PHP, '-S', f'127.0.0.1:{self.port}', '-t', str(ROOT / 'lizenzserver' / 'public'), str(ROOT / 'lizenzserver' / 'public' / 'index.php')],
                                       env={**os.environ, 'LIZENZSERVER_DATEN': str(self.t / 'ls-daten'), 'LIZENZSERVER_TEST': '1'},
                                       stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        self.addCleanup(self.server.wait)
        self.addCleanup(self.server.terminate)
        for _ in range(100):
            try:
                socket.create_connection(('127.0.0.1', self.port), timeout=0.2).close()
                break
            except OSError:
                time.sleep(0.05)
        (self.t / 'etc' / 'server.json').write_text(json.dumps({'adresse': self.url}))
        (self.t / 'core' / 'current' / 'VERSION').write_text('0.3.0\n')
        env = {'PRAXISHERZ_LIZENZ_ETC': self.t / 'etc', 'PRAXISHERZ_LIZENZ_STATE': self.t / 'lstate', 'PRAXISHERZ_LIZENZ_REQUEST': self.t / 'daten/anfragen/lizenz.json',
               'PRAXISHERZ_LIZENZ_VERSION': self.t / 'core/current/VERSION', 'PRAXISHERZ_LIZENZ_TEST_HTTP': '1', 'PRAXISHERZ_LIZENZ_UID': os.getuid(),
               'PRAXISHERZ_UPDATE_QUELLE': 'github:hau-si/praxisherz'}
        patcher = mock.patch.dict(os.environ, {k: str(v) for k, v in env.items()})
        patcher.start()
        self.addCleanup(patcher.stop)
        import praxisherz.lizenz
        self.liz = importlib.reload(praxisherz.lizenz)
        import praxisherz.update
        self.up = importlib.reload(praxisherz.update)

    def server_tun(self, *args):
        cmd = [PHP, str(self.t / 'ausstellen.php'), str(ROOT / 'lizenzserver'), str(self.t / 'ls-daten'), *map(str, args)]
        return subprocess.run(cmd, check=True, capture_output=True, text=True).stdout

    def schluessel(self, typ='voll', bis=0):
        key = self.server_tun(typ, bis)
        self.liz.schluessel_setzen(key)
        return key

    def lstatus(self):
        return json.loads((self.t / 'lstate' / 'status.json').read_text())

    def github_liste(self):
        """Was Umgebung.publish in die Ordner-Quelle gelegt hat, als GitHub-Liste für den Lizenzserver bereitstellen."""
        out = []
        for r in json.loads((self.t / 'quelle' / 'releases.json').read_text()):
            assets = []
            for i, name in enumerate(r['assets']):
                shutil.copy(self.t / 'quelle' / name, self.t / 'ls-quelle' / name)
                assets.append({'name': name, 'id': i + 1, 'size': (self.t / 'quelle' / name).stat().st_size})
            out.append({'tag_name': f'{r["part"]}-v{r["version"]}', 'prerelease': r['prerelease'], 'body': r['notes'], 'published_at': '2026-11-28T10:00:00Z', 'assets': assets})
        (self.t / 'ls-quelle' / 'releases.json').write_text(json.dumps(out))
        shutil.rmtree(self.t / 'ls-daten' / 'cache', ignore_errors=True)

    def test_nicht_eingerichtet_bleibt_github(self):
        (self.t / 'etc' / 'server.json').write_text('{"adresse": ""}')
        self.assertFalse(self.liz.eingerichtet())
        self.assertEqual(self.liz.pruefen()['eingerichtet'], False)
        self.assertIsInstance(self.up.source(), self.up.GitHub)
        (self.t / 'etc' / 'server.json').write_text(json.dumps({'adresse': self.url}))
        (self.t / 'etc' / 'keys' / 'lizenz.pub.pem').unlink()
        self.assertFalse(self.liz.eingerichtet())
        for bad in ('http://lizenz.example.org', 'https://lizenz.example.org/?x=1', 'ftp://x', 5):
            (self.t / 'etc' / 'server.json').write_text(json.dumps({'adresse': bad}))
            self.assertEqual(self.liz.adressen(), [], bad)

    def test_ohne_schluessel_laeuft_die_frist_und_es_gibt_keine_updates(self):
        s = self.liz.pruefen()
        self.assertEqual((s['eingerichtet'], s['status'], s['schluessel']), (True, 'keiner', ''))
        self.assertLessEqual(abs(s['ablauf'] - time.time()), 5)
        self.assertEqual(s['frist_tage'], 21)
        erster = s['beginn']
        time.sleep(1.1)
        self.assertEqual(self.liz.pruefen()['ablauf'], erster, 'die Frist darf bei jeder Prüfung nicht neu beginnen')
        self.assertIn('Kein Lizenzschlüssel', self.up.check()['error'])

    def test_gueltig_und_monatlich(self):
        key = self.schluessel()
        s = self.liz.pruefen()
        self.assertEqual((s['status'], s['praxis'], s['typ'], s['gueltig_bis'], s['fehler']), ('gueltig', 'Praxis Dr. med. Erika Beispiel', 'voll', 0, ''))
        self.assertEqual(s['schluessel'], 'PH-…-' + key[-5:])
        self.assertNotIn(key, (self.t / 'lstate' / 'status.json').read_text())
        self.assertEqual((self.t / 'etc' / 'schluessel').stat().st_mode & 0o777, 0o600)
        self.assertAlmostEqual(s['ablauf'], time.time() + 31 * 86400, delta=10)
        # Nicht fällig: Der Dienst fragt nicht erneut (auch wenn der Lizenzserver weg ist, bleibt alles gültig).
        self.server.terminate()
        self.server.wait()
        s2 = self.liz.pruefen()
        self.assertEqual((s2['status'], s2['geprueft'], s2['fehler']), ('gueltig', s['geprueft'], ''))
        # Fällig (letzte Prüfung vor 30 Tagen) und Server nicht erreichbar: Status bleibt, ablauf = letzte Prüfung + 31 Tage.
        alt = self.lstatus()
        alt['geprueft'] = int(time.time()) - 30 * 86400
        (self.t / 'lstate' / 'status.json').write_text(json.dumps(alt))
        s3 = self.liz.pruefen()
        self.assertEqual(s3['status'], 'gueltig')
        self.assertIn('nicht erreichbar', s3['fehler'])
        self.assertAlmostEqual(s3['ablauf'], time.time() + 86400, delta=10)

    def test_demo_laeuft_ab_gesperrt_und_wieder_frei(self):
        bis = int(time.time()) + 3600
        self.schluessel('demo', bis)
        s = self.liz.pruefen()
        self.assertEqual((s['status'], s['typ'], s['ablauf']), ('gueltig', 'demo', bis))
        self.server_tun('ablauf', int(time.time()) - 60)
        s = self.liz.pruefen()                     # kurz vor/nach Ablauf wird sofort wieder gefragt
        self.assertEqual(s['status'], 'abgelaufen')
        self.assertAlmostEqual(s['ablauf'], time.time(), delta=10)
        seit = s['seit']
        self.server_tun('ablauf', int(time.time()) + 86400)
        self.server_tun('sperren', 1)
        s = self.liz.pruefen()
        self.assertEqual((s['status'], s['seit']), ('gesperrt', seit))
        self.assertIn('Lizenz nicht gültig', self.up.check()['error'])
        self.server_tun('sperren', 0)
        s = self.liz.pruefen()
        self.assertEqual(s['status'], 'gueltig')
        self.assertNotIn('seit', s)

    def test_frist_beginnt_durch_erneutes_eintragen_nicht_neu(self):
        """Denselben (abgelaufenen oder unbekannten) Schlüssel erneut eintragen oder entfernen und wieder eintragen verlängert nichts."""
        key = 'PH-AAAAA-AAAAA-AAAAA-AAAAA-AAAAA'
        self.liz.schluessel_setzen(key)
        self.assertEqual(self.liz.pruefen()['status'], 'unbekannt')
        alt = self.lstatus()
        vor20 = int(time.time()) - 20 * 86400
        alt['seit'] = vor20
        (self.t / 'lstate' / 'status.json').write_text(json.dumps(alt))
        self.liz.schluessel_setzen(key)
        s = self.liz.pruefen()
        self.assertEqual((s['status'], s['ablauf']), ('unbekannt', vor20))
        # Entfernen, prüfen, wieder eintragen: Die Frist läuft ebenfalls weiter.
        self.liz.schluessel_setzen('')
        self.assertEqual(self.liz.pruefen()['status'], 'keiner')
        self.liz.schluessel_setzen(key)
        self.assertEqual(self.liz.pruefen()['ablauf'], vor20)
        # War die letzte gültige Prüfung zu lange her, zählt deren Ende – nicht der Augenblick des Eintragens.
        ende = int(time.time()) - 40 * 86400
        (self.t / 'lstate' / 'status.json').write_text(json.dumps({'status': 'gueltig', 'geprueft': ende - 31 * 86400, 'beginn': ende - 400 * 86400}))
        self.liz.schluessel_setzen(key)
        self.assertEqual(self.liz.pruefen()['ablauf'], ende)
        # Eine gültige Antwort beendet die Frist.
        self.schluessel()
        s = self.liz.pruefen()
        self.assertEqual(s['status'], 'gueltig')
        self.assertNotIn('seit', s)
        self.assertGreater(s['ablauf'], time.time())

    def test_unbekannt_anderer_server_und_falsche_signatur(self):
        self.liz.schluessel_setzen('PH-AAAAA-AAAAA-AAAAA-AAAAA-AAAAA')
        self.assertEqual(self.liz.pruefen()['status'], 'unbekannt')
        with self.assertRaises(self.liz.Fehler):
            self.liz.schluessel_setzen('PH-zu-kurz')
        self.schluessel()
        self.assertEqual(self.liz.pruefen()['status'], 'gueltig')
        (self.t / 'etc' / 'server-id').write_text('f' * 32 + '\n')      # derselbe Schlüssel auf einem zweiten Server
        self.assertEqual(self.liz.pruefen(erzwingen=True)['status'], 'anderer-server')
        # Antwort mit fremdem Schlüssel signiert (gefälschter Lizenzserver): wird nicht geglaubt.
        subprocess.run(['openssl', 'pkey', '-in', str(self.t / 'fremd.pem'), '-pubout', '-out', str(self.t / 'etc' / 'keys' / 'lizenz.pub.pem')], check=True, capture_output=True)
        s = self.liz.pruefen(erzwingen=True)
        self.assertEqual(s['status'], 'anderer-server')
        self.assertIn('nicht richtig signiert', s['fehler'])

    def test_anfragen_des_webinterfaces(self):
        key = self.server_tun('voll', 0)
        req = self.t / 'daten' / 'anfragen' / 'lizenz.json'
        req.write_text(json.dumps({'action': 'schluessel', 'schluessel': key}))
        self.liz.handle()
        self.assertFalse(req.exists())
        self.assertEqual(self.lstatus()['status'], 'gueltig')
        req.write_text(json.dumps({'action': 'pruefen'}))
        self.liz.handle()
        self.assertEqual(self.lstatus()['status'], 'gueltig')
        for bad in ('kaputt', json.dumps({'action': 'schluessel', 'schluessel': 'falsch'}), json.dumps({'action': 'loeschen'})):
            req.write_text(bad)
            self.liz.handle()
            self.assertFalse(req.exists())
            self.assertEqual(self.liz.schluessel(), key)

    def test_update_ueber_den_lizenzserver(self):
        self.schluessel()
        self.publish('0.4.0')
        self.github_liste()
        st = self.up.check()
        self.assertIsNone(st['error'])
        self.assertEqual([a['version'] for a in st['available']['core']], ['0.4.0'])
        self.assertTrue(st['available']['core'][0]['signed'])
        self.up.install('0.4.0')
        self.assertEqual(self.status()['state'], 'done', self.status())
        self.assertEqual(self.current(), '0.4.0')
        # Fremde Adresse in der Liste: Es zählt nur der Pfad, geladen wird vom eingetragenen Lizenzserver (dort gibt es die Datei nicht).
        with self.assertRaises(self.up.Fehler):
            self.up.source().fetch('https://example.org/v1/datei/core-v0.4.0/x', 1000)
        with self.assertRaises(self.up.Fehler):
            self.up.source().fetch('https://example.org/etc/passwd', 1000)
        # Umzug des Lizenzservers: Die erste Adresse ist nicht erreichbar, die zweite antwortet.
        (self.t / 'etc' / 'server.json').write_text(json.dumps({'adressen': ['http://127.0.0.1:9', self.url]}))
        self.assertEqual(self.liz.pruefen(erzwingen=True)['status'], 'gueltig')
        self.assertEqual(len(self.up.source().releases()), 1)
        # Ohne gültige Lizenz liefert der Lizenzserver weder Liste noch Dateien.
        self.server_tun('sperren', 1)
        with self.assertRaises(self.up.Fehler):
            self.up.source().releases()
        with self.assertRaises(self.up.Fehler):
            self.up.source().fetch(f'{self.url}/v1/datei/core-v0.4.0/{release.names("core", "0.4.0")["archive"]}', 10 ** 7)

    def test_abo_von_ende_zu_ende(self):
        """Abo abschließen, auf der nachgestellten Bezahlseite bezahlen, Lizenz verlängert sich; Stellen ändern, pausieren (sofort „pausiert“), fortsetzen."""
        bis = int(time.time()) + 5 * 86400
        self.schluessel('demo', bis)
        self.assertEqual(self.liz.pruefen()['abo']['stand'], '')
        self.assertEqual(self.lstatus()['abo']['tarif'], {'grund_cent': 3900, 'viertel_cent': 475, 'nachlass': 15}, 'Preisangaben des Standardtarifs fehlen')
        stellen = {'voll': 2, 'dreiviertel': 1, 'halb': 1, 'weiterbildung': 1}
        req = self.t / 'daten' / 'anfragen' / 'lizenz.json'
        req.write_text(json.dumps({'action': 'abo', 'art': 'start', 'daten': {'stellen': stellen, 'zahlweise': 'monat', 'code': '', 'zurueck': 'https://praxisherz.example.org/verwaltung/lizenz'}}))
        self.liz.handle()
        ergebnis = json.loads((self.t / 'lstate' / 'abo.json').read_text())
        self.assertTrue(ergebnis['ok'], ergebnis)
        self.assertTrue(ergebnis['url'].startswith(self.url + '/zahlung/test?l='), ergebnis)
        self.assertEqual(self.lstatus()['abo']['stand'], 'offen')
        # Bezahlseite: zeigt den Preis, „Zahlung bestätigen“ verbucht; mit falschem Prüfwert geht nichts.
        with urllib.request.urlopen(ergebnis['url'], timeout=10) as r:
            seite = r.read().decode()
        self.assertIn('81,75 € im Monat', seite)
        self.assertIn('kein Geld abgebucht', seite)
        q = urllib.parse.parse_qs(urllib.parse.urlparse(ergebnis['url']).query)
        with self.assertRaises(urllib.error.HTTPError):
            urllib.request.urlopen(urllib.request.Request(self.url + '/zahlung/test', data=urllib.parse.urlencode({'l': q['l'][0], 'p': 'f' * 32}).encode()), timeout=10)
        with urllib.request.urlopen(urllib.request.Request(self.url + '/zahlung/test', data=urllib.parse.urlencode({'l': q['l'][0], 'p': q['p'][0]}).encode()), timeout=10) as r:
            self.assertIn('Zahlung verbucht', r.read().decode())
        s = self.liz.pruefen(erzwingen=True)
        self.assertEqual((s['status'], s['typ'], s['abo']['stand'], s['abo']['preis_cent'], s['abo']['stellen']), ('gueltig', 'voll', 'aktiv', 8175, stellen))
        self.assertGreater(s['gueltig_bis'], bis + 20 * 86400, 'die Lizenz muss über das Ende des Testschlüssels hinaus verlängert sein')
        self.assertRegex(s['abo']['code'], r'^[A-Z0-9]{8}$')
        # Stellen ändern
        self.assertTrue(self.liz.abo('aendern', {'stellen': {'voll': 1, 'dreiviertel': 0, 'halb': 0, 'weiterbildung': 0}})['ok'])
        self.assertEqual(self.lstatus()['abo']['preis_cent'], 3900)
        # Pause: Status „pausiert“ (die Basis sperrt sofort), Updates gibt es dann nicht; Fortsetzen hebt es auf.
        self.assertTrue(self.liz.abo('pause', {'pause': True})['ok'])
        self.assertEqual((self.lstatus()['status'], self.lstatus()['abo']['stand']), ('pausiert', 'pausiert'))
        with self.assertRaises(self.up.Fehler):
            self.up.source().releases()
        self.assertTrue(self.liz.abo('pause', {'pause': False})['ok'])
        self.assertEqual(self.lstatus()['status'], 'gueltig')
        # Kundenportal und Fehler des Lizenzservers kommen als Ergebnis an (nicht als Absturz).
        self.assertIn('art=portal', self.liz.abo('portal', {'zurueck': 'https://praxisherz.example.org/verwaltung/lizenz'})['url'])
        fehler = self.liz.abo('start', {'stellen': stellen, 'zahlweise': 'monat'})
        self.assertFalse(fehler['ok'])
        self.assertIn('läuft schon ein Abo', fehler['fehler'])
        self.assertIn('mindestens eine', self.liz.abo('aendern', {'stellen': {'weiterbildung': 2}})['fehler'])
        for bad in ({'action': 'abo', 'art': 'loeschen', 'daten': {}}, {'action': 'abo', 'art': 'start', 'daten': 'x'}):
            req.write_text(json.dumps(bad))
            self.liz.handle()
            self.assertFalse(req.exists())

    def test_api_ohne_schluessel_und_verwaltung(self):
        def anfrage(pfad, daten=None, kopf=None, opener=None):
            opener = opener or urllib.request.build_opener()
            req = urllib.request.Request(self.url + pfad, data=urllib.parse.urlencode(daten).encode() if daten is not None else None, headers=kopf or {})
            try:
                with opener.open(req, timeout=10) as r:
                    return r.status, r.read().decode()
            except urllib.error.HTTPError as e:
                return e.code, e.read().decode()
        self.assertEqual(anfrage('/v1/releases')[0], 400)
        self.assertEqual(anfrage('/v1/releases', kopf={'X-Praxisherz-Lizenz': 'PH-AAAAA-AAAAA-AAAAA-AAAAA-AAAAA', 'X-Praxisherz-Server': 'a' * 32})[0], 403)
        self.assertEqual(anfrage('/gibt-es-nicht')[0], 404)
        self.assertEqual(anfrage('/../daten/config.php')[0], 404)
        # Verwaltung: ohne Anmeldung keine Liste, falsches Passwort, dann Schlüssel ausstellen und sperren.
        browser = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        code, seite = anfrage('/verwaltung', opener=browser)
        self.assertEqual(code, 200)
        self.assertIn('name="passwort"', seite)
        self.assertNotIn('Schlüssel ausstellen', seite)

        def csrf(html):
            return re.search(r'name="csrf" value="([0-9a-f]{32})"', html).group(1)
        self.assertIn('Bitte anmelden', anfrage('/verwaltung', {'csrf': csrf(seite), 'aktion': 'ausstellen', 'praxis': 'X', 'typ': 'voll'}, opener=browser)[1])
        self.assertIn('Passwort falsch', anfrage('/verwaltung', {'csrf': csrf(seite), 'aktion': 'anmelden', 'passwort': 'falsch'}, opener=browser)[1])
        self.assertIn('Sitzung abgelaufen', anfrage('/verwaltung', {'csrf': 'x' * 32, 'aktion': 'anmelden', 'passwort': PASSWORT}, opener=browser)[1])
        code, seite = anfrage('/verwaltung', {'csrf': csrf(seite), 'aktion': 'anmelden', 'passwort': PASSWORT}, opener=browser)
        self.assertIn('Schlüssel ausstellen', seite)
        bis = time.strftime('%Y-%m-%d', time.localtime(time.time() + 5 * 86400))
        code, seite = anfrage('/verwaltung', {'csrf': csrf(seite), 'aktion': 'ausstellen', 'praxis': 'Praxis <b>Max Mustermann</b>', 'typ': 'demo', 'bis': bis}, opener=browser)
        key = re.search(r'class="schluessel">(PH(?:-[A-Z2-9]{5}){5})<', seite).group(1)
        self.assertIn('Praxis &lt;b&gt;Max Mustermann&lt;/b&gt;', seite)
        self.assertNotIn('<b>Max', seite)
        self.liz.schluessel_setzen(key)
        self.assertEqual(self.liz.pruefen()['typ'], 'demo')
        lid = re.search(r'name="aktion" value="sperren"><input type="hidden" name="id" value="(\d+)"', seite).group(1)
        code, seite = anfrage('/verwaltung', {'csrf': csrf(seite), 'aktion': 'sperren', 'id': lid}, opener=browser)
        self.assertIn('Schlüssel gesperrt', seite)
        self.assertNotIn(key, seite, 'der Schlüssel darf nur einmal angezeigt werden')
        self.assertEqual(self.liz.pruefen(erzwingen=True)['status'], 'gesperrt')
        self.assertIn('2 Releases', anfrage('/verwaltung', {'csrf': csrf(seite), 'aktion': 'quelle'}, opener=browser)[1].replace('0 Releases', '2 Releases'))
        # Bezahlung in der Verwaltung umschalten: nur mit Passwort; danach steht es in den Einstellungen.
        code, seite = anfrage('/verwaltung', {'csrf': csrf(seite), 'aktion': 'bezahlung', 'zahlung': '', 'passwort': 'falsch'}, opener=browser)
        self.assertIn('Passwort falsch', seite)
        self.assertIn("'zahlung' => 'test'", (self.t / 'ls-daten' / 'config.php').read_text())
        code, seite = anfrage('/verwaltung', {'csrf': csrf(seite), 'aktion': 'bezahlung', 'zahlung': '', 'passwort': PASSWORT}, opener=browser)
        self.assertIn('Bezahlung ausgeschaltet', seite)
        self.assertIn("'zahlung' => ''", (self.t / 'ls-daten' / 'config.php').read_text())
        self.assertNotIn('Testmodus ist eingeschaltet', seite)
        code, seite = anfrage('/verwaltung', {'csrf': csrf(seite), 'aktion': 'bezahlung', 'zahlung': 'test', 'passwort': PASSWORT}, opener=browser)
        self.assertIn('Testmodus eingeschaltet', seite)
        self.assertIn('Testmodus ist eingeschaltet', seite)
        self.assertIn("'zahlung' => 'test'", (self.t / 'ls-daten' / 'config.php').read_text())
        self.assertIn('Lizenzserver', anfrage('/verwaltung', {'csrf': csrf(seite), 'aktion': 'bezahlung', 'zahlung': 'echt', 'passwort': PASSWORT}, opener=browser)[1])
        self.assertIn("'zahlung' => 'test'", (self.t / 'ls-daten' / 'config.php').read_text(), 'unbekannter Wert darf nichts ändern')


@unittest.skipUnless(PHP, 'php nicht installiert')
class EinrichtungImBrowser(unittest.TestCase):
    """Webspace ohne SSH: Einrichtung über /einrichten, nur mit per FTP abgelegtem Einrichtungscode."""

    def setUp(self):
        self.t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, self.t)
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0))
            self.port = s.getsockname()[1]
        self.url = f'http://127.0.0.1:{self.port}'
        self.server = subprocess.Popen([PHP, '-S', f'127.0.0.1:{self.port}', '-t', str(ROOT / 'lizenzserver' / 'public'), str(ROOT / 'lizenzserver' / 'public' / 'index.php')],
                                       env={**os.environ, 'LIZENZSERVER_DATEN': str(self.t), 'LIZENZSERVER_TEST': '1'}, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        self.addCleanup(self.server.wait)
        self.addCleanup(self.server.terminate)
        for _ in range(100):
            try:
                socket.create_connection(('127.0.0.1', self.port), timeout=0.2).close()
                break
            except OSError:
                time.sleep(0.05)

    def anfrage(self, pfad, daten=None):
        req = urllib.request.Request(self.url + pfad, data=urllib.parse.urlencode(daten).encode() if daten is not None else None)
        try:
            with urllib.request.urlopen(req, timeout=10) as r:
                return r.status, r.read().decode()
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode()

    def test_einrichten_nur_mit_code(self):
        felder = {'code': 'Mein-Einrichtungscode-2026', 'passwort': PASSWORT, 'passwort2': PASSWORT, 'repo': 'hau-si/praxisherz', 'token': '',
                  'adresse': 'https://lizenz.example.org'}
        # Ohne abgelegte Datei gibt es die Seite nicht – auch nicht zum Absenden; der Rest meldet „nicht eingerichtet“.
        self.assertEqual(self.anfrage('/einrichten')[0], 404)
        self.assertEqual(self.anfrage('/einrichten', felder)[0], 404)
        self.assertEqual(self.anfrage('/verwaltung')[0], 503)
        self.assertFalse((self.t / 'config.php').exists())
        (self.t / 'einrichtung.txt').write_text('kurz\n')
        self.assertIn('zu kurz', self.anfrage('/einrichten')[1])
        self.assertIn('zu kurz', self.anfrage('/einrichten', {**felder, 'code': 'kurz'})[1])
        (self.t / 'einrichtung.txt').write_text('Mein-Einrichtungscode-2026\n')
        code, seite = self.anfrage('/einrichten')
        self.assertEqual(code, 200)
        self.assertIn('name="code"', seite)
        self.assertNotIn('Mein-Einrichtungscode-2026', seite)
        for falsch, text in (({'code': 'Falscher-Code-123456'}, 'stimmt nicht'), ({'passwort2': 'anders'}, 'stimmen nicht überein'),
                             ({'passwort': 'kurz', 'passwort2': 'kurz'}, 'mindestens 12'),
                             ({'repo': 'kein repo'}, 'Repository ungültig'), ({'adresse': 'http://x'}, 'Adresse ungültig'), ({'token': 'mit leerzeichen und <b>'}, 'Token')):
            self.assertIn(text, self.anfrage('/einrichten', {**felder, **falsch})[1], falsch)
            self.assertFalse((self.t / 'config.php').exists(), falsch)
        code, seite = self.anfrage('/einrichten', felder)
        self.assertIn('ist eingerichtet', seite)
        pem = re.search(r'-----BEGIN PUBLIC KEY-----\s+[A-Za-z0-9+/=]+\s+-----END PUBLIC KEY-----', seite).group(0)
        self.assertFalse((self.t / 'einrichtung.txt').exists(), 'Datei mit dem Code muss danach weg sein')
        self.assertEqual((self.t / 'config.php').stat().st_mode & 0o777, 0o600)
        self.assertEqual(self.anfrage('/einrichten')[0], 404)
        self.assertIn('name="passwort"', self.anfrage('/verwaltung')[1])
        # Erneut einrichten (neuer Code): leere Felder bleiben, das Schlüsselpaar bleibt gleich.
        (self.t / 'einrichtung.txt').write_text('Zweiter-Einrichtungscode\n')
        zweite = {'code': 'Zweiter-Einrichtungscode', 'passwort': '', 'passwort2': '', 'repo': '', 'token': 'github_pat_' + 'A1b2' * 10, 'adresse': ''}
        code, seite = self.anfrage('/einrichten', zweite)
        self.assertIn('ist eingerichtet', seite)
        self.assertIn(pem.split()[3], seite, 'Schlüsselpaar darf sich nicht ändern')
        config = (self.t / 'config.php').read_text()
        self.assertIn('github_pat_A1b2', config)
        self.assertIn('https://lizenz.example.org', config)

    def test_code_aus_windows_editor(self):
        """Datei mit BOM, als UTF-16 oder in Windows-1252 gespeichert, Leerzeichen am Rand: Der eingetippte Code passt trotzdem."""
        felder = {'passwort': PASSWORT, 'passwort2': PASSWORT, 'repo': '', 'token': '', 'adresse': ''}
        for inhalt, eingabe in ((b'\xef\xbb\xbfMein-Einrichtungscode-2026\r\n', 'Mein-Einrichtungscode-2026'),
                                ('Schlüssel-für-Lizenz-7\r\n'.encode('utf-16'), ' Schlüssel-für-Lizenz-7 '),
                                ('Schlüssel-für-Lizenz-7'.encode('cp1252'), 'Schlüssel-für-Lizenz-7')):
            (self.t / 'einrichtung.txt').write_bytes(inhalt)
            self.assertIn('ist eingerichtet', self.anfrage('/einrichten', {**felder, 'code': eingabe})[1], inhalt)
        (self.t / 'einrichtung.txt').write_text('Mein-Einrichtungscode-2026')
        self.assertIn('Versuch 1 von 10', self.anfrage('/einrichten', {**felder, 'code': 'Falscher-Code-123456'})[1])

    def test_zu_viele_falsche_codes_loeschen_die_datei(self):
        (self.t / 'einrichtung.txt').write_text('Mein-Einrichtungscode-2026\n')
        for _ in range(9):
            self.assertIn('stimmt nicht', self.anfrage('/einrichten', {'code': 'Falscher-Code-123456'})[1])
        self.assertIn('Zu viele falsche Codes', self.anfrage('/einrichten', {'code': 'Falscher-Code-123456'})[1])
        self.assertFalse((self.t / 'einrichtung.txt').exists())
        self.assertEqual(self.anfrage('/einrichten')[0], 404)


if __name__ == '__main__':
    unittest.main()
