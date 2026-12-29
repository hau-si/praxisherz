"""Tests für die erzeugte nginx-Konfiguration (core/lib/praxisherz/nginx.py) und den Befehl praxisherz-web.

Die Konfiguration mit echtem nginx prüfen `EchtesNginx` (nginx -t, wenn installiert) und tests/integration/nginx.sh (GitHub Actions, Ubuntu 26.04).
"""
import copy
import json
import os
import re
import socket
import socketserver
import subprocess
import sys
import tempfile
import threading
import time
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))
from praxisherz import manifest, nginx  # noqa: E402

HOSTS = ['praxisherz.example.org', '192.0.2.5']


def registry():
    reg = manifest.check_list([ROOT / 'modules' / 'beispiel'])
    php = copy.deepcopy(reg['modules'][0])
    php['module']['id'] = 'kasse'
    php['web'] = {'path': '/kasse', 'upstream': 'unix:/run/praxisherz/kasse/web.sock', 'protocol': 'fastcgi', 'entry': 'public/index.php'}
    reg['modules'].append(php)
    return reg


def block(conf: str, start: str) -> str:
    i = conf.index(start)
    return conf[i:conf.index('\n    }', i)]


def fcgi(tmp, antwort):
    """Kleiner FastCGI-Ersatz für Basis und Modul am Socket <tmp>/f.sock: antwort(params) liefert Kopf und Inhalt."""
    class Fcgi(socketserver.StreamRequestHandler):
        def handle(self):
            param, ende = b'', False
            while not ende:
                k = self.rfile.read(8)
                if len(k) < 8:
                    return
                art, laenge, rest = k[1], int.from_bytes(k[4:6], 'big'), k[6]
                inhalt = self.rfile.read(laenge)
                self.rfile.read(rest)
                if art == 4:
                    param += inhalt
                ende = art == 5 and laenge == 0
            p, i = {}, 0
            while i < len(param):
                teile = []
                for _ in range(2):
                    n = param[i]
                    if n & 128:
                        n = int.from_bytes(param[i:i + 4], 'big') & 0x7fffffff
                        i += 3
                    i += 1
                    teile.append(n)
                name = param[i:i + teile[0]].decode()
                p[name] = param[i + teile[0]:i + sum(teile)].decode()
                i += sum(teile)
            out = antwort(p)
            self.wfile.write(b'\x01\x06\x00\x01' + len(out).to_bytes(2, 'big') + b'\0\0' + out + b'\x01\x03\x00\x01\x00\x08\0\0' + bytes(8))

    class Server(socketserver.ThreadingMixIn, socketserver.UnixStreamServer):
        daemon_threads = True
    f = Server(f'{tmp}/f.sock', Fcgi)
    os.chmod(tmp, 0o755)
    os.chmod(f'{tmp}/f.sock', 0o777)
    threading.Thread(target=f.serve_forever, daemon=True).start()
    return f


class Vorlage(unittest.TestCase):
    def setUp(self):
        self.conf = nginx.render(HOSTS, registry())

    def test_wartungsseite_statt_502(self):
        self.assertIn('error_page 502 503 504 @wartung;', self.conf)
        self.assertIn('location @wartung', self.conf)
        self.assertIn('http-equiv="refresh" content="3"', self.conf)
        self.assertIn('error_page 500 502 503 504 @wartung;', self.conf)   # auch in den Modulpfaden

    def test_nur_443_und_eigene_namen(self):
        # Port 80 leitet nur weiter: keine Inhalte, keine Module, unbekannte Namen ohne Antwort.
        port80 = self.conf.split('listen 443 ssl default_server;')[0]
        self.assertIn('    listen 80 default_server;\n    listen [::]:80 default_server;\n    server_tokens off;\n    access_log off;\n    return 444;\n}', port80)
        self.assertIn('    listen 80;\n    listen [::]:80;\n    server_name praxisherz.example.org 192.0.2.5;\n    server_tokens off;\n    access_log off;\n'
                      '    return 301 https://$host$request_uri;\n}', port80)
        self.assertNotIn('location', port80)
        self.assertNotIn('fastcgi_pass', port80)
        self.assertEqual(self.conf.count('listen 80'), 2)
        self.assertIn('server_name praxisherz.example.org 192.0.2.5;', self.conf)
        self.assertNotIn('ssl_reject_handshake', self.conf)       # sonst ginge der Aufruf über die IP (ohne SNI) nicht
        self.assertIn('    return 421;\n}', self.conf)              # fremde Namen: keine Seite
        self.assertIn('ssl_protocols TLSv1.2 TLSv1.3;', self.conf)
        self.assertIn('access_log off;', self.conf)
        # Ubuntu 26.04 setzt server_tokens schon in nginx.conf (http-Ebene); hier nur in den server-Blöcken.
        self.assertFalse(re.search(r'^server_tokens', self.conf, re.M))
        self.assertEqual(self.conf.count('    server_tokens off;'), 5)   # zwei Server auf 443, zwei auf 80, einer für Agents

    def test_agent_port_mit_zertifikat(self):
        # Eigener Port für Agents: nur deren Pfade, Zertifikat des Gegenübers geht als PRAXISHERZ_AGENT_ZERT an die Basis; auf 443 nie.
        teile = self.conf.split('listen 8444 ssl;')
        self.assertEqual(len(teile), 2)
        agent = teile[1]
        self.assertNotIn('ssl_verify_client', teile[0])
        self.assertNotIn('PRAXISHERZ_AGENT_ZERT', teile[0])
        for zeile in ('ssl_verify_client optional_no_ca;', 'ssl_protocols TLSv1.3;', 'ssl_session_cache off;', 'ssl_session_tickets off;',
                      'fastcgi_param PRAXISHERZ_AGENT_ZERT $ssl_client_escaped_cert;', 'location / { return 404; }'):
            self.assertIn(zeile, agent)
        self.assertNotIn('/anmelden', agent)
        self.assertNotIn('auth_request', agent)      # ohne Modul mit WebSocket (siehe test_telefonieren_im_agent)
        # Programm gepackt (langsame Leitungen), nur Binärdaten – nie JSON mit Zugangsdaten, nie auf 443.
        self.assertIn('gzip_types application/octet-stream;', agent)
        self.assertNotIn('json', agent.split('gzip_types', 1)[1].split(';', 1)[0])
        # Auf 443 nur die festen Dateien der Basis gepackt (CSS, Skripte, Symbole), nie Seiten oder JSON mit Sitzungsmarken.
        assets = teile[0].split('location ^~ /assets/ {', 1)[1].split('\n    }', 1)[0]
        self.assertNotIn('gzip', teile[0].replace(assets, ''))
        # Dateien mit ?v=<Prüfsumme> bleiben im Browser; HSTS gilt trotz eigener Kopfzeilen weiter
        self.assertIn('add_header Cache-Control $praxisherz_feste_dateien;', assets)
        self.assertIn('Strict-Transport-Security', assets)
        self.assertIn('map $arg_v $praxisherz_feste_dateien {', self.conf)
        arten = assets.split('gzip_types', 1)[1].split(';', 1)[0]
        self.assertEqual(arten.split(), ['text/css', 'application/javascript', 'text/javascript', 'image/svg+xml'])
        self.assertEqual(nginx.AGENT_PORT, 8444)
        wurzel = Path(__file__).resolve().parents[2]
        self.assertIn(f'public const AGENT_PORT = {nginx.AGENT_PORT};', (wurzel / 'core/php/Web.php').read_text())
        self.assertIn(f'var AgentPort = "{nginx.AGENT_PORT}"', (wurzel / 'core/client/starter/zertifikat.go').read_text())
        from praxisherz import firewall
        self.assertEqual(firewall.AGENT_PORT, nginx.AGENT_PORT)
        pfad = re.compile(nginx.AGENT_PFADE)
        for gut in ('/agent/abholen', '/agent/zertifikat', '/agent/karte', '/agent/ergebnis', '/agent/verzeichnis', '/agent/zuordnung',
                    '/agent/programm/praxisherz-starter-windows-amd64.exe'):
            self.assertTrue(pfad.match(gut), gut)
        for schlecht in ('/agent/anmelden', '/agent/sichtschutz', '/verwaltung', '/agent/programm/../x', '/agent/abholen/x'):
            self.assertFalse(pfad.match(schlecht), schlecht)

    def test_telefonieren_im_agent(self):
        conf = nginx.render(HOSTS, manifest.check_all(ROOT / 'modules'))
        vorn, agent = conf.split('listen 8444 ssl;')
        self.assertNotIn('/agent/telefon', vorn)
        self.assertNotIn('_agent-pruefen', vorn)
        self.assertEqual(agent.count('auth_request /_agent-pruefen/telefon'), 2)
        rein = agent.split('location = /agent/telefon {', 1)[1].split('\n    }', 1)[0]
        for z in ('limit_except POST { deny all; }', 'fastcgi_param PRAXISHERZ_OEFFENTLICH agent;', 'fastcgi_param PRAXISHERZ_ARBEITSPLATZ $praxisherz_platz;',
                  'fastcgi_param HTTP_COOKIE "";'):
            self.assertIn(z, rein)
        ws = agent.split('location = /agent/telefon/ws {', 1)[1].split('\n    }', 1)[0]
        for z in ('auth_request /_agent-pruefen/telefon-ws;', 'proxy_set_header Authorization "";', 'proxy_set_header Cookie "";', 'proxy_set_header Origin "";'):
            self.assertIn(z, ws)
        pruef = agent.split('location ^~ /_agent-pruefen/ {', 1)[1].split('\n    }', 1)[0]
        for z in ('internal;', 'REQUEST_URI $uri;', 'PRAXISHERZ_AGENT_ZERT $ssl_client_escaped_cert;', 'fastcgi_pass_request_body off;'):
            self.assertIn(z, pruef)

    def test_summen_des_agents(self):
        """[web] agent: eigener Weg nur am Zertifikats-Port, 1 MB, ohne WebSocket; Telefon behält seine 16 KB."""
        vorn, agent = nginx.render(HOSTS, manifest.check_all(ROOT / 'modules')).split('listen 8444 ssl;')
        self.assertNotIn('/agent/auswertung', vorn)
        self.assertNotIn('/agent/auswertung/ws', agent)
        rein = agent.split('location = /agent/auswertung {', 1)[1].split('\n    }', 1)[0]
        for z in ('limit_except POST { deny all; }', 'client_max_body_size 1m;', 'auth_request /_agent-pruefen/auswertung;', 'fastcgi_param PRAXISHERZ_OEFFENTLICH agent;',
                  'fastcgi_param PRAXISHERZ_ARBEITSPLATZ $praxisherz_platz;', 'fastcgi_param HTTP_COOKIE "";', 'fastcgi_param HTTP_AUTHORIZATION "";'):
            self.assertIn(z, rein)
        self.assertIn('client_max_body_size 16k;', agent.split('location = /agent/telefon {', 1)[1].split('\n    }', 1)[0])

    def test_fenster_des_agents(self):
        """[web] agent_fenster: nur am Zertifikats-Port, mit eigener Prüfung (jeder PC, Person sagt die Basis), kleiner Körper, nie Cookie oder Zugang an das Modul."""
        vorn, agent = nginx.render(HOSTS, manifest.check_all(ROOT / 'modules')).split('listen 8444 ssl;')
        self.assertNotIn('/fenster', vorn)
        self.assertEqual(agent.count('/fenster {'), 1)
        rein = agent.split('location = /agent/auswertung/fenster {', 1)[1].split('\n    }', 1)[0]
        for z in ('limit_except POST { deny all; }', 'client_max_body_size 64k;', 'auth_request /_agent-pruefen/auswertung-fenster;', 'fastcgi_param PRAXISHERZ_OEFFENTLICH agent;',
                  'fastcgi_param PRAXISHERZ_ARBEITSPLATZ $praxisherz_platz;', 'fastcgi_param HTTP_COOKIE "";', 'fastcgi_param HTTP_AUTHORIZATION "";'):
            self.assertIn(z, rein)

    def test_jedes_modul_wird_geprueft(self):
        for mid, path in (('beispiel', '/beispiel'), ('kasse', '/kasse')):
            b = block(self.conf, f'location ^~ {path}/ {{')
            self.assertIn(f'auth_request /_auth/{mid};', b)
            self.assertIn('error_page 401 = @anmelden;', b)

    def test_websocket_nur_mit_anmeldung_und_eigener_seite(self):
        from praxisherz import manifest
        m = manifest.check_text((Path(__file__).resolve().parents[2] / 'modules/telefon/module.toml').read_text())
        b = block('\n'.join(nginx._module(m)), 'location = /telefon/ws {')
        self.assertIn('auth_request /_auth/telefon;', b)
        self.assertIn('proxy_pass http://127.0.0.1:8768/ws;', b)
        self.assertIn('return 403;', b)
        self.assertIn('$http_origin', b)
        for kopf in ('Cookie', 'Authorization', 'Origin'):
            self.assertIn(f'proxy_set_header {kopf} "";', b)
        self.assertNotIn('/ws {', self.conf)
        # Schließen des Fensters ohne Sitzung: nur POST von eigenen Seiten, das Modul weiß, dass niemand angemeldet ist
        b = block('\n'.join(nginx._module(m)), 'location = /telefon/ws/zu {')
        for z in ('limit_except POST', '$http_origin', 'return 403;', 'PRAXISHERZ_OEFFENTLICH ws-zu;', 'client_max_body_size 1k;'):
            self.assertIn(z, b)
        self.assertNotIn('PRAXISHERZ_BENUTZER', b)

    def test_http_modul_kopfzeilen_ersetzt(self):
        b = block(self.conf, 'location ^~ /beispiel/ {')
        for header in ('Benutzer', 'Name', 'Rolle', 'Rechte', 'Csrf', 'Bestaetigt'):
            self.assertIn(f'proxy_set_header X-Praxisherz-{header} $praxisherz_', b)
        self.assertIn('proxy_pass http://unix:/run/praxisherz/beispiel/web.sock:;', b)

    def test_fastcgi_modul_ohne_http_vorsilbe(self):
        b = block(self.conf, 'location ^~ /kasse/ {')
        self.assertIn('fastcgi_param PRAXISHERZ_BENUTZER $praxisherz_benutzer;', b)
        self.assertIn('fastcgi_param PRAXISHERZ_PERSONEN $praxisherz_personen;', b)
        self.assertIn('fastcgi_param SCRIPT_FILENAME /opt/praxisherz/kasse/current/public/index.php;', b)
        self.assertNotIn('HTTP_X_PRAXISHERZ', self.conf)

    def test_kein_alter_starter_zugang(self):
        self.assertNotIn('location = /api.php', self.conf)

    def test_startkontexte_pruefung_durch_die_basis(self):
        reg = registry()
        reg['modules'][1]['starters'] = [{'aktion': 'kasse', 'label': 'Kasse'}]
        conf = nginx.render(HOSTS, reg)
        b = block(conf, 'location = /starter/kasse {')
        self.assertIn('auth_request /_starter-pruefen/', b)
        self.assertIn('limit_except POST { deny all; }', b)
        self.assertIn('fastcgi_param PRAXISHERZ_STARTER_GEPRUEFT 1;', b)
        self.assertIn('fastcgi_param PRAXISHERZ_OEFFENTLICH starter;', b)
        self.assertIn('auth_request_set $praxisherz_starter_plaetze $upstream_http_x_praxisherz_plaetze;', b)   # nennt allein die Prüfung
        self.assertIn('fastcgi_param PRAXISHERZ_STARTER_PLAETZE $praxisherz_starter_plaetze;', b)
        self.assertNotIn('PRAXISHERZ_BENUTZER', b)
        p = block(conf, 'location ^~ /_starter-pruefen/ {')
        self.assertIn('internal;', p)
        self.assertIn('fastcgi_param REQUEST_URI $uri;', p)
        self.assertNotIn('location = /starter/', nginx.render(HOSTS, registry()))      # ohne Startkontexte kein Ort
        reg['modules'][0]['starters'] = [{'aktion': 'b', 'label': 'B'}]   # HTTP-Modul
        with self.assertRaises(nginx.Fehler):
            nginx.render(HOSTS, reg)

    def test_interne_pfade(self):
        auth = block(self.conf, 'location ^~ /_auth/ {')
        self.assertIn('client_max_body_size 25m;', auth)  # sonst 413 schon bei der Anmeldeprüfung großer Uploads
        self.assertIn('internal;', auth)
        self.assertIn('fastcgi_buffer_size 32k;', auth)  # Menü und Personenliste passen sonst nicht in die Kopfzeilen der Prüfung
        self.assertIn('fastcgi_buffers 8 32k;', auth)  # ohne passende Puffer: nginx -t scheitert an fastcgi_busy_buffers_size
        self.assertGreater(auth.index('fastcgi_param REQUEST_URI $uri;'), auth.index('include fastcgi_params;'))   # überschreibt den Vorgabewert
        h = block(self.conf, 'location = /_health {')
        self.assertIn('allow 127.0.0.1;', h)
        self.assertIn('deny all;', h)

    def test_seitenbilder_nie_als_zwischendatei(self):
        text = self.conf
        for ort in ('location ^~ /patienten/ausdruck/ {', 'location = /unterwegs/api/seite {'):
            self.assertEqual(text.count(ort), 1)
            teil = text.split(ort)[1].split('    }')[0]
            self.assertIn('fastcgi_max_temp_file_size 0;', teil)
            self.assertIn('fastcgi_pass', teil)

    def test_module_ohne_web_fehlen(self):
        reg = registry()
        reg['modules'][0]['web'] = None
        self.assertNotIn('/_auth/beispiel', nginx.render(HOSTS, reg))

    def test_unzulaessige_werte(self):
        for change in ({'path': '/x;deny'}, {'upstream': 'unix:/run/praxisherz/x/web.sock'}, {'upstream': 'unix:/tmp/a b'},
                       {'protocol': 'fastcgi', 'entry': '../../etc/passwd'}):
            reg = registry()
            reg['modules'][0]['web'].update(change)
            with self.subTest(change), self.assertRaises(nginx.Fehler):
                nginx.render(HOSTS, reg)
        for hosts in ([], ['bad host'], ['x;y']):
            with self.subTest(hosts), self.assertRaises(nginx.Fehler):
                nginx.render(hosts, registry())

    def test_klammern_und_variablen(self):
        self.assertEqual(self.conf.count('{'), self.conf.count('}'))
        for path in ('/beispiel', '/kasse'):
            b = block(self.conf, f'location ^~ {path}/ {{')
            defined = set(re.findall(r'auth_request_set (\$praxisherz_[a-z]+) ', b))
            used = set(re.findall(r'(\$praxisherz_[a-z]+);', b))
            self.assertEqual(used, defined, path)
            self.assertIn('error_page 403 = @verboten;', b)
        self.assertIn('location @verboten { return 403; }', self.conf)


class Befehl(unittest.TestCase):
    def run_cli(self, tmp, *args, nginx_ok=True, ohne_mlkem=False):
        cfg = Path(tmp) / 'core.json'
        cfg.write_text(json.dumps({'hostnames': HOSTS}))
        fake = Path(tmp) / 'nginx'
        site = Path(tmp) / 'praxisherz.conf'
        pruef = f'grep -q X25519MLKEM768 {site} && exit 1\n' if ohne_mlkem else ''
        fake.write_text('#!/bin/sh\n' + pruef + 'exit %d\n' % (0 if nginx_ok else 1))
        fake.chmod(0o755)
        env = dict(os.environ, PRAXISHERZ_CORE_CONFIG=str(cfg), PRAXISHERZ_MODULES_JSON=str(Path(tmp) / 'modules.json'),
                   PRAXISHERZ_NGINX_SITE=str(Path(tmp) / 'praxisherz.conf'), PRAXISHERZ_NGINX=str(fake),
                   PRAXISHERZ_NGINX_RELOAD='', PRAXISHERZ_CORE_USER='', PRAXISHERZ_VERTEILEN='',
                   PRAXISHERZ_DRUCKER_ABGLEICH='', PRAXISHERZ_APPARMOR_DIR=str(Path(tmp) / 'apparmor'),
                   PRAXISHERZ_TLS_STAND=str(Path(tmp) / 'tls.json'))
        return subprocess.run([sys.executable, '-IB', str(ROOT / 'core' / 'bin' / 'praxisherz-web'), *args], capture_output=True, text=True, env=env, timeout=60)

    def test_tls_hybrid_und_ersatz(self):
        with tempfile.TemporaryDirectory() as tmp:
            r = self.run_cli(tmp, 'schreiben', str(ROOT / 'modules'))
            self.assertEqual(r.returncode, 0, r.stderr)
            self.assertIn(f'ssl_ecdh_curve {nginx.PQ_GRUPPEN};', (Path(tmp) / 'praxisherz.conf').read_text())
            self.assertEqual(json.loads((Path(tmp) / 'tls.json').read_text()), {'pq': True})
        with tempfile.TemporaryDirectory() as tmp:
            r = self.run_cli(tmp, 'schreiben', str(ROOT / 'modules'), ohne_mlkem=True)
            self.assertEqual(r.returncode, 0, r.stderr)
            conf = (Path(tmp) / 'praxisherz.conf').read_text()
            self.assertIn(f'ssl_ecdh_curve {nginx.ERSATZ_GRUPPEN};', conf)
            self.assertNotIn('MLKEM', conf)
            self.assertEqual(json.loads((Path(tmp) / 'tls.json').read_text()), {'pq': False})
            self.assertIn('OpenSSL zu alt', r.stdout)

    def test_schreiben(self):
        with tempfile.TemporaryDirectory() as tmp:
            r = self.run_cli(tmp, 'schreiben', str(ROOT / 'modules'))
            self.assertEqual(r.returncode, 0, r.stderr)
            reg = json.loads((Path(tmp) / 'modules.json').read_text())
            self.assertEqual([m['module']['id'] for m in reg['modules']],
                         ['auswertung', 'beispiel', 'doku', 'dokumente', 'fragebogen', 'homepage', 'kalender', 'kasse', 'personal',
                          'qm', 'signatur', 'sono', 'tasks', 'telefon', 'terminzettel'])
            self.assertIn('/_auth/beispiel', (Path(tmp) / 'praxisherz.conf').read_text())
            self.assertEqual(oct((Path(tmp) / 'modules.json').stat().st_mode & 0o777), '0o640')

    def test_installierte_module(self):
        """praxisherz-web module: Modulverzeichnis aus /opt/praxisherz/<id>/current (ohne Basis, ohne lose Ordner)."""
        import shutil
        with tempfile.TemporaryDirectory() as tmp:
            opt = Path(tmp) / 'opt'
            shutil.copytree(ROOT / 'modules' / 'kasse', opt / 'kasse' / 'releases' / '2.0.0' / 'kasse')
            os.symlink('releases/2.0.0/kasse', opt / 'kasse' / 'current')
            (opt / 'core' / 'current').mkdir(parents=True)
            (opt / 'leer').mkdir()
            os.environ['PRAXISHERZ_MODULE_PROGRAMME'] = str(opt)
            try:
                r = self.run_cli(tmp, 'module')
            finally:
                del os.environ['PRAXISHERZ_MODULE_PROGRAMME']
            self.assertEqual(r.returncode, 0, r.stderr)
            reg = json.loads((Path(tmp) / 'modules.json').read_text())
            self.assertEqual([m['module']['id'] for m in reg['modules']], ['kasse'])
            conf = (Path(tmp) / 'praxisherz.conf').read_text()
            self.assertNotIn('location = /api.php', conf)
            self.assertIn('location ^~ /kasse/ {', conf)

    def test_abgelehnte_konfiguration_bleibt_alt(self):
        with tempfile.TemporaryDirectory() as tmp:
            self.assertEqual(self.run_cli(tmp, 'schreiben').returncode, 0)
            before = (Path(tmp) / 'praxisherz.conf').read_text()
            r = self.run_cli(tmp, 'schreiben', str(ROOT / 'modules'), nginx_ok=False)
            self.assertEqual(r.returncode, 1)
            self.assertEqual((Path(tmp) / 'praxisherz.conf').read_text(), before)
            self.assertEqual(json.loads((Path(tmp) / 'modules.json').read_text())['modules'], [])

    def test_ungueltige_module_aendern_nichts(self):
        with tempfile.TemporaryDirectory() as tmp:
            (Path(tmp) / 'mods' / 'kaputt').mkdir(parents=True)
            self.assertEqual(self.run_cli(tmp, 'schreiben', str(Path(tmp) / 'mods')).returncode, 1)
            self.assertFalse((Path(tmp) / 'praxisherz.conf').exists())

    def test_falscher_aufruf(self):
        with tempfile.TemporaryDirectory() as tmp:
            self.assertEqual(self.run_cli(tmp).returncode, 2)
            self.assertEqual(self.run_cli(tmp, 'loeschen').returncode, 2)


if __name__ == '__main__':
    unittest.main()


@unittest.skipUnless(Path('/usr/sbin/nginx').exists() and Path('/etc/nginx/fastcgi_params').exists(), 'nginx nicht installiert')
class AgentTelefonEcht(unittest.TestCase):
    """Port 8444 mit echtem nginx: Was kommt bei der Prüfung und beim Modul an? Basis und Modul sind hier ein kleiner FastCGI-Ersatz."""

    def test_pruefung_und_weitergabe(self):
        with tempfile.TemporaryDirectory() as tmp:
            t = Path(tmp)
            for name in ('server', 'agent'):
                subprocess.run(['openssl', 'req', '-x509', '-newkey', 'ec', '-pkeyopt', 'ec_paramgen_curve:P-256', '-nodes',
                                '-keyout', f'{tmp}/{name}.key', '-out', f'{tmp}/{name}.crt',
                                '-days', '1', '-subj', '/CN=praxisherz.example.org'], check=True, capture_output=True)
            with socket.socket() as s:
                s.bind(('127.0.0.1', 0))
                port = s.getsockname()[1]
            gesehen = []

            def antwort(p):
                gesehen.append(p)
                if not p['REQUEST_URI'].startswith('/_agent-pruefen/'):
                    return b'Status: 200\r\nContent-Type: application/json\r\n\r\n{"ok":true}'
                gut = p.get('PRAXISHERZ_AGENT_ZERT', '') and p.get('HTTP_AUTHORIZATION') == 'Bearer gut'
                return b'Status: 204\r\nX-Praxisherz-Arbeitsplatz: PLATZ\r\n\r\n' if gut else b'Status: 403\r\n\r\n'
            conf = nginx.render(HOSTS, manifest.check_all(ROOT / 'modules'), pq=False).replace(nginx.CA_DIR + '/', tmp + '/')
            conf = re.sub(r'unix:/run/[a-z/-]+\.sock', f'unix:{tmp}/f.sock', re.sub(r'\n\s*listen \[::\]:[^\n]*', '', conf))
            conf = 'server {' + conf.split('# Agents mit eigenem Zertifikat', 1)[1].split('server {', 1)[1].replace('listen 8444', f'listen 127.0.0.1:{port}')
            (t / 'site.conf').write_text(conf.replace('include fastcgi_params;', 'include /etc/nginx/fastcgi_params;'))
            (t / 'nginx.conf').write_text(f'daemon off; pid {tmp}/nginx.pid; error_log stderr; events {{}} http {{ access_log off; client_body_temp_path {tmp}; '
                                          f'fastcgi_temp_path {tmp}; proxy_temp_path {tmp}; include {tmp}/site.conf; }}\n')
            f = fcgi(tmp, antwort)
            n = subprocess.Popen(['/usr/sbin/nginx', '-p', tmp, '-c', f'{tmp}/nginx.conf'], stderr=subprocess.PIPE, text=True)
            try:
                for _ in range(50):
                    with socket.socket() as s:
                        if s.connect_ex(('127.0.0.1', port)) == 0:
                            break
                    time.sleep(0.1)

                def ruf(pfad, *mehr, zert=True, token='gut'):
                    return subprocess.run(['curl', '-sk', '--noproxy', '*', '--max-time', '5', '--resolve', f'praxisherz.example.org:{port}:127.0.0.1',
                                           '-o', '/dev/null', '-w', '%{http_code}',
                                           *(['--cert', f'{tmp}/agent.crt', '--key', f'{tmp}/agent.key'] if zert else []),
                                           '-H', f'Authorization: Bearer {token}', '-H', 'Cookie: ph_platz=fremd',
                                           '-H', 'X-Praxisherz-Arbeitsplatz: FREMD', *mehr, f'https://praxisherz.example.org:{port}{pfad}'], capture_output=True, text=True).stdout
                self.assertEqual(ruf('/agent/telefon', '-d', '{"action":"stand"}'), '200')
                pruef, modul = gesehen[-2:]
                self.assertEqual((pruef['REQUEST_URI'], pruef['REQUEST_METHOD'], pruef['CONTENT_LENGTH']), ('/_agent-pruefen/telefon', 'POST', ''))
                self.assertEqual((modul['PRAXISHERZ_OEFFENTLICH'], modul['PRAXISHERZ_ARBEITSPLATZ'], modul['CONTENT_LENGTH']), ('agent', 'PLATZ', '18'))
                self.assertFalse(modul.get('HTTP_COOKIE') or modul.get('HTTP_AUTHORIZATION') or modul.get('PRAXISHERZ_AGENT_ZERT'))
                self.assertEqual(ruf('/agent/telefon', '-d', '{}', zert=False), '403')
                self.assertEqual(ruf('/agent/telefon', '-d', '{}', token='falsch'), '403')
                self.assertEqual(ruf('/agent/telefon'), '403')                      # nur POST
                self.assertEqual(ruf('/_agent-pruefen/telefon'), '404')             # nie von außen
                self.assertEqual(ruf('/agent/telefon/ws', zert=False), '403')
                self.assertEqual(ruf('/agent/telefon/ws'), '502')                   # erlaubt; die Anlage läuft hier nicht
                self.assertEqual(gesehen[-1]['REQUEST_URI'], '/_agent-pruefen/telefon-ws')
            finally:
                n.terminate()
                n.communicate()
                f.shutdown()
                f.server_close()


@unittest.skipUnless(Path('/usr/sbin/nginx').exists() and Path('/etc/nginx/fastcgi_params').exists(), 'nginx nicht installiert')
class AnmeldungEcht(unittest.TestCase):
    """Rückweg nach der Anmeldung mit echtem nginx: nur einfache Pfade, nie entschlüsselte Zeichen in der Antwort."""

    def test_rueckweg(self):
        conf = nginx.render(HOSTS, registry(), pq=False)
        self.assertNotRegex(conf, r'return 30[0-9] [^;]*\$uri')
        karte = re.search(r'map \$request_uri \$praxisherz_weiter \{.*?\n\}', conf, re.S).group(0)
        ort = re.search(r'location @anmelden \{[^}]*\}', conf).group(0)
        with tempfile.TemporaryDirectory() as tmp:
            with socket.socket() as s:
                s.bind(('127.0.0.1', 0))
                port = s.getsockname()[1]
            Path(tmp, 'nginx.conf').write_text(f'daemon off; pid {tmp}/nginx.pid; error_log stderr; events {{}} http {{ access_log off; client_body_temp_path {tmp}; '
                                               f'fastcgi_temp_path {tmp}; proxy_temp_path {tmp}; {karte}\nserver {{ listen 127.0.0.1:{port}; {ort} '
                                               'location / { error_page 401 = @anmelden; return 401; } } }\n')
            n = subprocess.Popen(['/usr/sbin/nginx', '-p', tmp, '-c', f'{tmp}/nginx.conf'], stderr=subprocess.PIPE, text=True)
            try:
                for _ in range(50):
                    with socket.socket() as s:
                        if s.connect_ex(('127.0.0.1', port)) == 0:
                            break
                    time.sleep(0.1)

                def antwort(pfad):
                    return subprocess.run(['curl', '-si', '--noproxy', '*', '--max-time', '5', '--path-as-is', f'http://127.0.0.1:{port}{pfad}'],
                                          capture_output=True, text=True).stdout
                self.assertIn('/anmelden?weiter=/kasse/kassieren\n', antwort('/kasse/kassieren?rechnung=1').replace('\r', ''))
                self.assertIn('/anmelden?weiter=/kasse/\n', antwort('/kasse/').replace('\r', ''))
                for pfad in ('/kasse/%0d%0aX-Fremd:%201', '/kasse/%0aX-Fremd:%201', '/kasse/%41', '/kasse/a%20b'):
                    a = antwort(pfad).replace('\r', '')
                    self.assertIn('/anmelden?weiter=/\n', a, pfad)
                    self.assertNotIn('\nX-Fremd', a, pfad)
            finally:
                n.terminate()
                n.communicate()


@unittest.skipUnless(Path('/usr/sbin/nginx').exists() and Path('/etc/nginx/fastcgi_params').exists(), 'nginx nicht installiert')
class NotrufStandEcht(unittest.TestCase):
    """Stand des Notfallrufs mit echtem nginx: kommt aus der Datei, ohne die Basis; nur ohne Datei antwortet sie (und legt sie im Betrieb neu an)."""

    def test_datei_ohne_php(self):
        with tempfile.TemporaryDirectory() as tmp:
            t = Path(tmp)
            subprocess.run(['openssl', 'req', '-x509', '-newkey', 'ec', '-pkeyopt', 'ec_paramgen_curve:P-256', '-nodes', '-keyout', f'{tmp}/server.key',
                            '-out', f'{tmp}/server.crt', '-days', '1', '-subj', '/CN=praxisherz.example.org'], check=True, capture_output=True)
            with socket.socket() as s:
                s.bind(('127.0.0.1', 0))
                port = s.getsockname()[1]
            gesehen = []

            def antwort(p):
                gesehen.append(p['REQUEST_URI'])
                return b'Status: 200\r\nContent-Type: text/plain\r\n\r\nPHP'
            conf = nginx.render(HOSTS, {'modules': []}, pq=False).replace(nginx.CA_DIR + '/', tmp + '/').replace(nginx.NOTRUF_ORDNER, tmp + '/notruf')
            conf = re.sub(r'unix:/run/[a-z/-]+\.sock', f'unix:{tmp}/f.sock', re.sub(r'\n\s*listen \[::\]:[^\n]*', '', conf)).replace('    http2 on;\n', '')
            conf = conf.split('# Agents mit eigenem Zertifikat', 1)[0]
            conf = conf[:conf.index('# Port 80:')] + '\nserver {\n    listen ' + f'127.0.0.1:{port} ssl;' + conf.split('    listen 443 ssl;', 1)[1]
            (t / 'site.conf').write_text(conf.replace('include fastcgi_params;', 'include /etc/nginx/fastcgi_params;'))
            (t / 'nginx.conf').write_text(f'daemon off; pid {tmp}/nginx.pid; error_log stderr; events {{}} http {{ access_log off; client_body_temp_path {tmp}; '
                                          f'fastcgi_temp_path {tmp}; proxy_temp_path {tmp}; include {tmp}/site.conf; }}\n')
            schluessel = '0123456789abcdef' * 2
            (t / 'notruf').mkdir(mode=0o755)
            (t / 'notruf' / schluessel).write_text('a1b2c3')
            f = fcgi(tmp, antwort)
            n = subprocess.Popen(['/usr/sbin/nginx', '-p', tmp, '-c', f'{tmp}/nginx.conf'], stderr=subprocess.PIPE, text=True)
            try:
                for _ in range(50):
                    with socket.socket() as s:
                        if s.connect_ex(('127.0.0.1', port)) == 0:
                            break
                    time.sleep(0.1)

                def ruf(pfad, *mehr):
                    return subprocess.run(['curl', '-sk', '--noproxy', '*', '--max-time', '5', '--resolve', f'praxisherz.example.org:{port}:127.0.0.1', '-i', *mehr,
                                           f'https://praxisherz.example.org:{port}{pfad}'], capture_output=True, text=True).stdout
                a = ruf('/notruf-stand/' + schluessel)
                self.assertTrue(a.startswith('HTTP/1.1 200') and a.endswith('a1b2c3'), a)
                self.assertIn('Cache-Control: no-store', a)
                self.assertEqual(gesehen, [], 'die Basis wird nicht gefragt')
                self.assertTrue(ruf('/notruf-stand/' + 'f' * 32).endswith('PHP'))
                self.assertEqual(gesehen, ['/notruf-stand/' + 'f' * 32])
                self.assertNotIn('a1b2c3', ruf('/notruf-stand/' + schluessel, '-X', 'POST'))
                self.assertNotIn('a1b2c3', ruf('/notruf-stand/'))
            finally:
                n.terminate()
                n.communicate()
                f.shutdown()
                f.server_close()


@unittest.skipUnless(Path('/usr/sbin/nginx').exists() and Path('/etc/nginx/fastcgi_params').exists(), 'nginx nicht installiert')
class EchtesNginx(unittest.TestCase):
    """Die erzeugte Konfiguration aller Module im Repository mit `nginx -t` (fing z. B. zu kleine fastcgi_buffers ab, beta.47)."""

    def test_nginx_nimmt_die_konfiguration_an(self):
        with tempfile.TemporaryDirectory() as tmp:
            t = Path(tmp)
            subprocess.run(['openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-keyout', str(t / 'server.key'), '-out', str(t / 'server.crt'),
                            '-days', '1', '-subj', '/CN=praxisherz.example.org'], check=True, capture_output=True)
            # Wie praxisherz-web: zuerst hybrid (OpenSSL ab 3.5), sonst klassisch.
            conf = nginx.render(HOSTS, manifest.check_all(ROOT / 'modules')).replace(nginx.CA_DIR + '/', tmp + '/')
            if 'MLKEM' not in subprocess.run(['openssl', 'list', '-kem-algorithms'], capture_output=True, text=True).stdout.upper():
                conf = conf.replace(nginx.PQ_GRUPPEN, nginx.ERSATZ_GRUPPEN)
            # Nur für die Prüfung: hoher Port ohne IPv6 (Testumgebung), http2-Schalter erst ab nginx 1.25
            conf = re.sub(r'\n\s*listen \[::\]:(443|80|8444)[^\n]*', '', conf).replace('listen 443', 'listen 127.0.0.1:18443')
            conf = conf.replace('listen 80', 'listen 127.0.0.1:18080').replace('    http2 on;\n', '')
            (t / 'site.conf').write_text(conf.replace('include fastcgi_params;', 'include /etc/nginx/fastcgi_params;'))
            (t / 'nginx.conf').write_text(f'pid {tmp}/nginx.pid; error_log stderr; events {{}} http {{ access_log off; client_body_temp_path {tmp}; '
                                          f'fastcgi_temp_path {tmp}; proxy_temp_path {tmp}; include /etc/nginx/mime.types; include {tmp}/site.conf; }}\n')
            r = subprocess.run(['/usr/sbin/nginx', '-t', '-q', '-p', tmp, '-c', str(t / 'nginx.conf')], capture_output=True, text=True)
            self.assertEqual(r.returncode, 0, r.stderr)
