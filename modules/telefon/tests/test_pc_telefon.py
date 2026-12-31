"""PC oder Mac als Telefon: Einstellungen (lib/anlage.py), dann der ganze Weg mit echtem Asterisk, echtem nginx (Abschnitt aus der Basis) und Chromium:
Zuordnung der Basis → Nebenstelle → Anmeldung über den WebSocket nur mit Sitzung → Gespräch mit Ton in beide Richtungen, Halten, Stumm, Weiterverbinden.
Dazu der Platz mit Tischtelefon (nachgestellt in sip_telefon.py): Probe, Annehmen, Ablehnen und Auflegen am PC, Liste mit Suchfeld.
Jeder Browser spricht mit einem eigenen Ton als Mikrofon; gemessen wird, was beim anderen ankommt. Leitung: sip.example.invalid, alles erfunden."""
import json
import math
import os
import re
import shutil
import signal
import socket
import ssl
import struct
import subprocess
import sys
import tempfile
import time
import unittest
import urllib.error
import urllib.request
import wave
from pathlib import Path

MODUL = Path(__file__).resolve().parent.parent
ROOT = MODUL.parent.parent
ASTERISK = '/usr/sbin/asterisk'
NGINX = '/usr/sbin/nginx'
sys.path[:0] = [str(MODUL / 'lib'), str(ROOT / 'core/lib'), str(MODUL / 'tests')]
import anlage  # noqa: E402
from sip_telefon import Telefon  # noqa: E402

LEITUNG = {'id': 'l1', 'name': 'Test', 'anbieter': 'andere', 'benutzer': '4930123456', 'passwort': 'nurtest', 'domain': 'sip.example.invalid'}
CFG = {'leitungen': [LEITUNG], 'telefon': {'leitung_ein': 'l1', 'nummer_ein': '4930123456'}, 'netz': {'lokal': '192.0.2.0/24'},
       'nebenstellen': [{'nummer': '201', 'name': 'Tisch', 'passwort': 'A' * 24}]}
PC = {'nummer': '202', 'name': 'Empfang', 'passwort': 'B' * 24, 'pc': 'pc-a', 'mac': '00:04:13:00:00:01', 'geraete': 2}
BILDER = os.environ.get('TF_BILDER', '')


def anwenden(t: Path, cfg: dict) -> dict:
    env = {'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(t), 'PRAXISHERZ_PROGRAMM': str(MODUL), 'PRAXISHERZ_ASTERISK': '/bin/false', 'LANG': 'C.UTF-8'}
    r = subprocess.run(['/usr/bin/python3', '-B', str(MODUL / 'lib/anlage.py'), 'anwenden'], input=json.dumps(cfg), capture_output=True, text=True, env=env)
    return json.loads(r.stdout)


@unittest.skipUnless(Path(ASTERISK).exists(), 'Asterisk fehlt')
class Einstellung(unittest.TestCase):
    def setUp(self):
        self.t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, self.t, True)
        self.etc = self.t / 'asterisk/etc'

    def lies(self, name: str) -> str:
        return (self.etc / name).read_text()

    def test_ohne_bleibt_alles_wie_bisher(self):
        self.assertTrue(anwenden(self.t, CFG)['ok'])
        self.assertIn('enabled=no', self.lies('http.conf'))
        self.assertIn('icesupport=no', self.lies('rtp.conf'))
        self.assertNotIn('websocket', self.lies('modules.conf'))
        self.assertNotIn('*43', self.lies('extensions-kfx-telefonie.conf'))

    def test_nur_ueber_diesen_rechner(self):
        self.assertTrue(anwenden(self.t, {**CFG, 'nebenstellen': [*CFG['nebenstellen'], PC]})['ok'])
        http = self.lies('http.conf')
        self.assertIn('bindaddr=127.0.0.1\n', http)
        self.assertIn(f'bindport={anlage.PC_PORT}\n', http)
        self.assertIn('enable_static=no', http)
        sip = ''.join(f.read_text() for f in self.etc.glob('pjsip*.conf'))
        teil = sip[sip.index('[202]\ntype=endpoint'):]
        for z in ('webrtc=yes', 'deny=0.0.0.0/0.0.0.0', 'permit=127.0.0.1/255.255.255.255', 'direct_media=no'):
            self.assertIn(z + '\n', teil)
        self.assertIn('[202]\ntype=aor\nmax_contacts=1\n', sip)       # „zwei Geräte“ gilt für PCs nicht
        self.assertFalse(list(self.t.glob('prov/*/000413000001.xml')))
        # wieder aus: keine Spuren
        self.assertTrue(anwenden(self.t, CFG)['ok'])
        self.assertIn('enabled=no', self.lies('http.conf'))

    def test_port_passt_zu_nginx(self):
        from praxisherz import manifest
        self.assertEqual(manifest.check_file(MODUL / 'module.toml')['web']['websocket'] if hasattr(manifest, 'check_file')
                         else manifest.check_text((MODUL / 'module.toml').read_text())['web']['websocket'], anlage.PC_PORT)

    def test_rechner_neben_tischtelefon(self):
        """Feste Anrufe an das Tischtelefon gehen zum angemeldeten Rechner; ohne Tischtelefon bleibt die Angabe ohne Wirkung."""
        c = {'nebenstellen': [{'nummer': '201', 'pc': '', 'geraete': 2}, {'nummer': '205', 'pc': 'pc-a', 'tisch': '201', 'geraete': 1}, {'nummer': '2011', 'pc': '', 'geraete': 1}]}
        f = anlage.geraete_anwenden(anlage.rechner_anwenden({'x.conf': 'Dial(PJSIP/201,20)\nDial(PJSIP/2011,20)\nDial(PJSIP/205,20)\n', 'x.py': 'Dial(PJSIP/201,20)'}, c), c)
        z = f['x.conf'].splitlines()
        self.assertRegex(z[0], r'^Dial\(\$\{IF\(\$\[.*DEVICE_STATE\(PJSIP/205\).*\]\?PJSIP/205:.*201.*\)\},20\)$')
        self.assertEqual(z[1:] + [f['x.py']], ['Dial(PJSIP/2011,20)', 'Dial(PJSIP/205,20)', 'Dial(PJSIP/201,20)'])
        self.assertEqual(z[0].count('('), z[0].count(')'))

    def test_nur_pcs_ohne_netz(self):
        c = anlage.check({**CFG, 'netz': {}, 'nebenstellen': [PC]})
        self.assertEqual((c['nebenstellen'][0]['pc'], c['nebenstellen'][0]['mac'], c['nebenstellen'][0]['tasten']), ('pc-a', '', []))
        with self.assertRaises(anlage.Fehler):
            anlage.check({**CFG, 'nebenstellen': [{**PC, 'pc': 'pc a'}]})


def chromium() -> str | None:
    p = Path('/opt/pw-browsers/chromium')
    return str(p) if p.is_file() else None


def ok() -> bool:
    if not (Path(ASTERISK).exists() and Path(NGINX).exists() and shutil.which('php') and shutil.which('openssl')):
        return False
    for port in (5038, anlage.PC_PORT):
        with socket.socket() as s:
            if s.connect_ex(('127.0.0.1', port)) == 0:
                return False
    try:
        from playwright.sync_api import sync_playwright
        with sync_playwright() as p:
            return bool(chromium()) or Path(p.chromium.executable_path).exists()
    except Exception:
        return False


def frei() -> int:
    with socket.socket() as s:
        s.bind(('127.0.0.1', 0))
        return s.getsockname()[1]


def tonspur(datei: Path, hz: int) -> None:
    """Kurze Töne mit Pausen (ein Dauerton gälte dem Browser als Rauschen und würde unterdrückt)."""
    with wave.open(str(datei), 'wb') as w:
        w.setnchannels(1)
        w.setsampwidth(2)
        w.setframerate(48000)
        w.writeframes(b''.join(struct.pack('<h', int(12000 * math.sin(2 * math.pi * hz * i / 48000)) if i % 24000 < 12000 else 0) for i in range(48000)))


HOEREN = '''async (sekunden) => {
  const a = document.querySelector('[data-ff-audio]'); const c = new AudioContext(); await c.resume();
  for (let i = 0; i < 100 && !a.srcObject; i++) await new Promise(r => setTimeout(r, 100));      // auf einem langsamen Rechner nach dem Neuverbinden
  const q = c.createMediaStreamSource(a.srcObject), n = c.createAnalyser(); n.fftSize = 8192; q.connect(n);
  const f = new Float32Array(n.frequencyBinCount); let best = [-200, 0];
  for (let i = 0; i < sekunden * 10; i++) { await new Promise(r => setTimeout(r, 100)); n.getFloatFrequencyData(f);
    f.forEach((v, k) => { const hz = k * c.sampleRate / n.fftSize; if (hz > 200 && v > best[0]) best = [v, hz]; }); }
  await c.close(); return {hz: Math.round(best[1]), db: Math.round(best[0]), stumm: a.muted || a.paused}; }'''


# Nachgestellte Geräteliste und Ausgänge; das Mikrofon selbst bleibt das von Chromium
GERAETE = '''
          const d = (kind, id, label, g) => ({kind, deviceId: id, label, groupId: g});
          window.HS = [d('audioinput', 'hm1', 'Headset Beispiel', 'g1'), d('audiooutput', 'ho1', 'Headset Beispiel', 'g1')];
          window.FEST = [
            d('audioinput', 'default', 'Standard', 'g0'), d('audioinput', 'im', 'Eingebautes Mikrofon', 'g0'),
            d('audiooutput', 'default', 'Standard', 'g0'), d('audiooutput', 'il', 'Lautsprecher', 'g0')];
          window.LISTE = [...FEST, ...HS]; window.GUM = [];
          navigator.mediaDevices.enumerateDevices = async () => LISTE;
          const echt = navigator.mediaDevices.getUserMedia.bind(navigator.mediaDevices);
          navigator.mediaDevices.getUserMedia = async (c) => {
            const id = c.audio.deviceId && c.audio.deviceId.exact || ''; GUM.push(id);
            if (id && !LISTE.some(x => x.deviceId === id)) throw new DOMException('weg', 'NotFoundError'); return echt({audio: true}); };
          Object.defineProperty(HTMLMediaElement.prototype, 'sinkId', {get() { return this._s || ''; }});
          HTMLMediaElement.prototype.setSinkId = async function (id) { this._s = id; };
          window.stecken = (an, neu) => { if (neu) { HS[0].deviceId = 'hm' + neu; HS[1].deviceId = 'ho' + neu; }
            LISTE = an ? [...FEST, ...HS] : [...FEST]; navigator.mediaDevices.dispatchEvent(new Event('devicechange')); };
          localStorage.setItem('ph-telefon-ton', JSON.stringify({geprueft: true,
            mik: {id: 'hm1', name: 'Headset Beispiel'}, hoer: {id: 'ho1', name: 'Headset Beispiel'}, kling: {id: 'il', name: 'Lautsprecher'}}));'''


@unittest.skipUnless(ok(), 'Asterisk, nginx, PHP oder Chromium fehlt (oder Port 5038 belegt)')
class Gespraech(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.t = t = Path(tempfile.mkdtemp())
        cls.addClassCleanup(shutil.rmtree, t, True)
        for d in ('daten', 'schluessel', 'verbindungen', 'arbeitsplatz', 'patienten', 'tmp', 'dokumente'):
            (t / d).mkdir()
        (t / 'schluessel/telefon.key').write_text('0123456789abcdef' * 4)
        (t / 'verbindungen/telefon.json').write_text(json.dumps({'arbeitsplatz': {'ordner': str(t / 'arbeitsplatz')}}))
        env = {'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(t / 'daten'), 'PRAXISHERZ_PROGRAMM': str(MODUL), 'PRAXISHERZ_ASTERISK': ASTERISK,
               'LANG': 'C.UTF-8', 'TMPDIR': str(t / 'tmp'),
               'TF_TEST': str(t), 'PRAXISHERZ_PATIENTEN_ORDNER': str(t / 'patienten'),
               'PRAXISHERZ_AUSTAUSCH': str(t / 'dokumente'), 'PRAXISHERZ_ARBEITSPLATZ_ORDNER': str(t / 'arbeitsplatz'),
               'PHP_CLI_SERVER_WORKERS': '6'}
        cls.env = env
        # Einstellungen wie über die Seiten gespeichert, dazu ein erfundenes Verzeichnis: 0301234567 gehört vier, 0301234568 einem Patienten
        php = ('require "modules/telefon/tests/zentral.php"; require "core/php/modul/Praxisherz.php"; require "modules/telefon/src/bootstrap.php"; $t = getenv("TF_TEST");'
               '$k = new PraxisherzModul("telefon", [], "$t/verbindungen", "$t/schluessel");'
               '$GLOBALS["tf_test_modul"] = $k; $c = json_decode(getenv("TF_CFG"), true) + PraxisherzTelefon\\Anlage::laden();'
               'foreach ($c["nebenstellen"] as &$n) $n["passwort"] = $k->verschluesseln($n["passwort"], "nebenstelle");'
               'foreach ($c["leitungen"] as &$l) $l["passwort"] = $k->verschluesseln($l["passwort"], "leitung");'
               'unset($n, $l);'
               'zentral("$t/patienten", function ($v) { foreach ([["Muster","Max","1961-05-04","1"],["Muster","Erna","1963-02-11","2"],'
               '["Muster","Lena","1990-08-30","3"],["Muster","Paul","1994-01-09","4"]] as $p)'
               ' $v::speichern(0, ["nachname" => $p[0], "vorname" => $p[1], "geburt" => $p[2], "nummer" => "100" . $p[3],'
               ' "tel" => ["0301234567"], "tel_art" => [""]], "patient");'
               ' $v::speichern(0, ["nachname" => "Beispiel", "vorname" => "Jonas", "geburt" => "1978-03-12", "nummer" => "2001",'
               ' "tel" => ["0301234568"], "tel_art" => [""]], "patient"); });'
               'PraxisherzTelefon\\Anlage::speichern($c, $k); PraxisherzTelefon\\Vorgaenge::anlegen($k, ["art" => "rezept", "text" => "Dauermedikament", "telefon" => "0301234568", "nummer" => "2001"]);')  # noqa: E501
        r = subprocess.run(['php', '-r', php], cwd=ROOT, env={**env, 'TF_CFG': json.dumps({**CFG, 'netz': {'lokal': '192.0.2.0/24,127.0.0.0/8'}})}, capture_output=True, text=True)
        assert r.returncode == 0 and not r.stderr, r.stdout + r.stderr
        cls.etc = etc = t / 'daten/asterisk/etc'
        cls.starten([ASTERISK, '-f', '-n', '-vvvv', '-C', str(etc / 'asterisk.conf')])
        for _ in range(60):
            time.sleep(0.5)
            if 'Asterisk' in cls.rx('core show version'):
                break
        cls.port, php_port = frei(), frei()
        # nginx: der WebSocket-Abschnitt kommt unverändert aus der Basis (core/lib/praxisherz/nginx.py), die Anmeldeprüfung ist nachgestellt
        from praxisherz import manifest, nginx
        zeilen = nginx._module(manifest.check_text((MODUL / 'module.toml').read_text()))
        # „Fenster zu“ läuft in echt über PHP-FPM, hier über php -S; Regeln (POST, eigene Seite, ohne Anmeldung) bleiben die der Basis
        php_ort = f'        proxy_pass http://127.0.0.1:{php_port}/telefon/ws/zu;'
        zeilen = [php_ort if 'fastcgi_pass' in z and 'ws-zu' in ''.join(zeilen[max(0, i - 3):i]) else z for i, z in enumerate(zeilen)]
        ws = '\n'.join(zeilen[next(i for i, z in enumerate(zeilen) if z.strip() == 'location = /telefon/ws {'):])
        # Telefon im Agent (/agent/telefon und /agent/telefon/ws): ebenso aus der Basis; der Zugang „probe“ steht für den Rechner pc-a
        agent = [f'proxy_pass http://127.0.0.1:{php_port}; proxy_set_header X-Praxisherz-Platz pc-a;' if 'fastcgi_pass' in z else z
                 for z in nginx._agent_modul(manifest.check_text((MODUL / 'module.toml').read_text())) if 'fastcgi_' not in z or 'fastcgi_pass' in z]
        agent = '\n'.join(agent)
        subprocess.run(['openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-keyout', str(t / 'k.pem'), '-out', str(t / 'c.pem'),
                        '-days', '2', '-subj', '/CN=localhost', '-addext', 'subjectAltName=DNS:localhost'], check=True, capture_output=True)
        (t / 'fastcgi_params').write_text('')
        (t / 'nginx.conf').write_text(f'''pid {t}/nginx.pid; error_log {t}/nginx.log; daemon off; events {{}}
http {{ access_log off; client_body_temp_path {t}/tmp; proxy_temp_path {t}/tmp; fastcgi_temp_path {t}/tmp; uwsgi_temp_path {t}/tmp; scgi_temp_path {t}/tmp;
 server {{ listen 127.0.0.1:{cls.port} ssl; ssl_certificate {t}/c.pem; ssl_certificate_key {t}/k.pem;
  location ^~ /_auth/ {{ internal; if ($cookie_sitzung != "an") {{ return 401; }} return 204; }}
{ws}
{agent}
  location ^~ /_agent-pruefen/ {{ internal; if ($http_authorization != "Bearer probe") {{ return 403; }} return 204; }}
  location / {{ auth_request /_auth/telefon; proxy_pass http://127.0.0.1:{php_port}; proxy_set_header Host $http_host; }} }} }}
''')
        cls.starten(['php', '-S', f'127.0.0.1:{php_port}', str(Path(__file__).with_name('fenster-router.php'))])
        cls.starten([NGINX, '-p', str(t), '-c', str(t / 'nginx.conf')])
        # Browser mit eigenem Ton je Rechner
        from playwright.sync_api import sync_playwright
        cls.pw = sync_playwright().start()
        cls.addClassCleanup(cls.pw.stop)
        cls.browser = {}
        for pc, hz in (('pc-a', 440), ('pc-b', 1000), ('pc-c', 1800)):
            tonspur(t / f'{pc}.wav', hz)
            cls.browser[pc] = b = cls.pw.chromium.launch(executable_path=chromium(), args=[
                '--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream', f'--use-file-for-fake-audio-capture={t}/{pc}.wav', '--no-sandbox'])
            cls.addClassCleanup(b.close)
        time.sleep(1)

    @classmethod
    def starten(cls, befehl: list) -> None:
        log = (cls.t / f'{Path(befehl[0]).name}.log').open('wb')
        cls.addClassCleanup(log.close)
        p = subprocess.Popen(befehl, env=cls.env, cwd=ROOT, stdout=log, stderr=log)
        cls.addClassCleanup(lambda: (p.poll() is None and p.send_signal(signal.SIGTERM), p.wait(20)))

    @classmethod
    def rx(cls, cmd: str) -> str:
        return subprocess.run([ASTERISK, '-C', str(cls.etc / 'asterisk.conf'), '-rx', cmd], capture_output=True, text=True, timeout=20).stdout

    def setUp(self):
        # Fenster des vorigen Tests gelten sonst noch bis zu 50 s als offen (der Browser wird dort hart geschlossen)
        (self.t / 'daten/pc-fenster.json').unlink(missing_ok=True)

    def fenster(self, pc: str, breit=(900, 640), sitzung='an', vorher=''):
        c = self.browser[pc].new_context(ignore_https_errors=True, viewport={'width': breit[0], 'height': breit[1]}, locale='de-DE')
        self.addCleanup(c.close)
        url = f'https://127.0.0.1:{self.port}'
        c.add_cookies([{'name': 'sitzung', 'value': sitzung, 'url': url}, {'name': 'ph_platz', 'value': pc, 'url': url}])
        c.add_init_script("localStorage.getItem('ph-telefon-ton') || localStorage.setItem('ph-telefon-ton', '{\"geprueft\":true}')")
        if vorher:
            c.add_init_script(vorher)
        s = c.new_page()
        s.fehler = []
        s.on('console', lambda m: s.fehler.append(m.text) if m.type == 'error' and 'Failed to load' not in m.text else None)
        s.on('response', lambda r: s.fehler.append(f'{r.status} {r.url} {r.request.method}') if r.status >= 400 else None)
        s.on('pageerror', lambda e: s.fehler.append(str(e)))
        try:
            self.antwort = s.goto(url + '/telefon/fenster')
        except Exception:
            self.fail(''.join(f'== {f.name} ==\n{f.read_text(errors="replace")[-1500:]}\n' for f in (self.t / 'php.log', self.t / 'nginx.log')))
        return s

    def zuordnen(self, **pcs) -> None:
        (self.t / 'arbeitsplatz/pc-telefon.json').write_text(json.dumps({'format': 1, 'telefone': {}, 'pc_telefone': {k.replace('_', '-'): v for k, v in pcs.items()}}))

    def bild(self, s, name: str) -> None:
        if BILDER:
            s.wait_for_timeout(300)
            s.screenshot(path=f'{BILDER}/bau-telefon-{name}.png', full_page=True)

    def lage(self, s, art: str, zeit: int = 10000) -> None:
        s.locator(f'body[data-lage="{art}"]').wait_for(timeout=zeit)

    def hoert(self, s, hz: int, sekunden: int = 3) -> None:
        r = s.evaluate(HOEREN, sekunden)
        self.assertFalse(r['stumm'], r)
        self.assertGreater(r['db'], -70, r)
        self.assertLess(abs(r['hz'] - hz), 40, f'erwartet {hz} Hz, gehört {r}')

    def test_ablauf(self):
        self.zuordnen(pc_a='Empfang', pc_b='Labor', pc_c='Homeoffice')
        a = self.fenster('pc-a')
        self.assertIn('microphone=(self)', self.antwort.headers['permissions-policy'])
        self.assertNotIn('B' * 24, a.content())
        b, c = self.fenster('pc-b'), self.fenster('pc-c')
        for s in (a, b, c):
            try:
                s.locator('body[data-stand="bereit"]').wait_for(timeout=15000)
            except Exception:
                self.fail(f"{s.locator('body').inner_text()[:500]} {s.fehler} {self.rx('http show status')} {self.rx('module show like websocket')}")
        nr = {n['pc']: n['nummer'] for n in json.loads((self.t / 'daten/anlage.json').read_text())['nebenstellen'] if n.get('pc')}
        self.assertEqual(nr, {'pc-a': '202', 'pc-b': '203', 'pc-c': '204'})
        self.assertEqual({x['nummer']: x.get('pc') for x in json.loads((self.t / 'arbeitsplatz/telefone.json').read_text())['telefone']},
                         {'201': None, '202': 'pc-a', '203': 'pc-b', '204': 'pc-c'})
        self.bild(a, 'ruhe')

        # A ruft B an: klingeln, annehmen, Ton in beide Richtungen
        a.locator('[data-ff-waehlen] input').fill(nr['pc-b'])
        a.locator('[data-ff-waehlen] button').click()
        self.lage(b, 'klingelt')
        self.lage(a, 'waehlt')
        self.bild(b, 'klingelt')
        b.locator('[data-ff="annehmen"]').click()
        self.lage(a, 'gespraech')
        self.lage(b, 'gespraech')
        self.hoert(b, 440)
        self.hoert(a, 1000)
        # verschlüsselt
        self.assertRegex(self.rx('pjsip show channelstats'), r'20[23]')
        # Stumm: B hört nichts mehr, danach wieder
        a.locator('[data-ff="stumm"]').click()
        time.sleep(1)
        r = b.evaluate(HOEREN, 2)
        self.assertLess(r['db'], -70, f'stumm, aber hörbar: {r}')
        a.locator('[data-ff="stumm"]').click()
        self.hoert(b, 440)
        # Halten und zurück
        a.locator('[data-ff="halten"]').click()
        self.lage(a, 'gehalten')
        time.sleep(1)
        a.locator('[data-ff="halten"]').click()
        self.lage(a, 'gespraech')
        time.sleep(1)
        self.hoert(a, 1000)
        self.hoert(b, 440)
        # Weiterverbinden mit Ankündigung: B spricht am Ende mit C
        a.locator('[data-ff="weiter"]').click()
        a.locator('.ff-ziele .tf-wvchip', has_text='Homeoffice').click()
        self.bild(a, 'weiter')
        a.locator('[data-ff="ankuendigen"]').click()
        self.lage(c, 'klingelt')
        c.locator('[data-ff="annehmen"]').click()
        a.locator('[data-ff="verbinden"]:enabled').wait_for(timeout=10000)
        self.hoert(c, 440)
        self.bild(a, 'rueckfrage')
        a.locator('[data-ff="verbinden"]').click()
        self.lage(a, '')
        time.sleep(1)
        self.hoert(c, 1000)
        self.hoert(b, 1800)
        # Direkt weiterverbinden: C gibt B an A
        c.locator('[data-ff="weiter"]').click()
        c.locator('[data-ff-ziel-nummer]').fill(nr['pc-a'])
        c.locator('[data-ff="direkt"]').click()
        self.lage(a, 'klingelt')
        a.locator('[data-ff="annehmen"]').click()
        self.lage(a, 'gespraech')
        self.lage(c, '')
        self.hoert(a, 1000)
        b.locator('[data-ff-knoepfe="gespraech"] [data-ff="auflegen"]').click()
        self.lage(a, '')
        self.lage(b, '')

        # Probeanruf: man hört sich selbst
        a.locator('.ff-kopf [data-ff="ton"]').click()
        a.locator('[data-ff-geraet="mik"] option').nth(1).wait_for(state='attached')
        self.bild(a, 'ton')
        a.locator('[data-ff="probe"]').click()
        self.lage(a, 'gespraech')
        self.hoert(a, 440)
        a.locator('[data-ff-knoepfe="gespraech"] [data-ff="auflegen"]').click()
        self.lage(a, '')
        a.locator('#ff-ton [data-ff="ton"]').click()

        # Anruf von außen (nachgestellt): ein Patient, offenes Anliegen, Notiz
        self.rx('dialplan set global X 1')
        self.anruf_aussen('0301234568', nr['pc-a'])
        self.lage(a, 'klingelt')
        self.assertFalse(a.locator('[data-ff-karte] .patient-karte').count())
        a.locator('[data-ff="annehmen"]').click()
        a.locator('.patient-karte', has_text='Beispiel, Jonas').wait_for(timeout=10000)
        a.locator('.ff-anliegen', has_text='Rezept').wait_for()
        a.locator('[data-ff-notiz]').fill('Bittet um Rückruf am Nachmittag.')
        a.locator('.ff-notiz .tf-wvchip', has_text='Rückruf').click()
        self.bild(a, 'gespraech')
        a.locator('[data-ff="speichern"]').click()
        a.locator('.ff-anliegen li', has_text='Rückruf').wait_for(timeout=10000)
        a.set_viewport_size({'width': 390, 'height': 800})
        self.assertLessEqual(a.evaluate('document.documentElement.scrollWidth'), 390)
        self.bild(a, 'gespraech-390')
        a.set_viewport_size({'width': 900, 'height': 640})
        a.locator('[data-ff-knoepfe="gespraech"] [data-ff="auflegen"]').click()
        self.lage(a, '')
        # Mehrere Patienten mit derselben Nummer: drei gleich, der Rest hinter „Alle anzeigen“, dazu das Suchfeld
        self.anruf_aussen('0301234567', nr['pc-a'])
        self.lage(a, 'klingelt')
        a.locator('[data-ff="annehmen"]').click()
        a.locator('[data-ff="alle"]', has_text='Alle anzeigen (4)').wait_for(timeout=10000)
        self.assertEqual(a.locator('#ff-namen li:not([hidden]) .ff-patient').count(), 3)
        self.bild(a, 'auswahl')
        a.locator('#ff-namen .ff-patient').first.click()
        a.locator('.patient-karte', has_text='Muster').wait_for()
        # Links der Karte (z. B. „Übersicht“) öffnen einen eigenen Tab, das Gespräch bleibt hier
        a.evaluate("() => { const l = document.createElement('a'); l.id = 'probe-link'; l.href = '/telefon/anrufe';"
                   " l.textContent = 'Übersicht'; document.querySelector('.patient-karte').append(l); }")
        with a.context.expect_page() as neu:
            a.locator('#probe-link').click()
        neu.value.close()
        self.assertTrue(a.url.endswith('/telefon/fenster'), a.url)
        self.assertTrue(a.locator('[data-ff-anruf]').is_visible())
        a.locator('[data-ff-knoepfe="gespraech"] [data-ff="auflegen"]').click()
        self.lage(a, '')
        self.assertEqual([f for f in a.fehler + b.fehler + c.fehler if 'autoplay' not in f.lower()], [])

        # Zweites Fenster am selben Rechner: erst Hinweis, dann übernehmen
        s2 = a.context.new_page()
        s2.goto(a.url)
        s2.get_by_role('button', name='Hier übernehmen').click(timeout=5000)
        s2.locator('body[data-stand="bereit"]').wait_for(timeout=15000)
        a.locator('body[data-stand="fremd"]').wait_for(timeout=5000)

        # Zuordnung weg: Nebenstelle weg, Anlage ohne WebSocket-Dienst
        self.zuordnen()
        self.assertIn('gehört noch kein Telefon', self.fenster('pc-a').locator('main').inner_text())
        self.assertNotIn('"pc"', (self.t / 'daten/anlage.json').read_text())
        self.bis(lambda: 'enabled=no' in (self.etc / 'http.conf').read_text(), 20)      # eine andere Anfrage wendet es gerade an

    def test_headset(self):
        """Geräte nachgestellt (Liste und Ausgang), Gespräch echt: abziehen, über Lautsprecher weiter, wieder einstecken; Kennung wechselt."""
        self.zuordnen(pc_a='Empfang', pc_b='Labor')
        a, b = self.fenster('pc-a', vorher=GERAETE), self.fenster('pc-b')
        for s in (a, b):
            s.locator('body[data-stand="bereit"]').wait_for(timeout=15000)
        ton = '[document.querySelector("[data-ff-audio]").sinkId, document.querySelector("[data-ff-audio]").muted, document.querySelector("[data-ff-klingel]").sinkId]'
        # Fehlt das Headset vor dem Anruf: gelber Hinweis, Klingeln und Annehmen gehen trotzdem; danach (mit neuer Kennung) wieder über den Namen
        a.evaluate('stecken(false)')
        a.locator('[data-ff-h="fehlt"]', has_text='Headset Beispiel').wait_for()
        a.evaluate('stecken(true, 2)')
        a.locator('[data-ff-h="fehlt"]').wait_for(state='detached')
        b.locator('[data-ff-waehlen] input').fill('202')
        b.locator('[data-ff-waehlen] button').click()
        self.lage(a, 'klingelt')
        self.assertEqual(a.evaluate(ton)[2], 'il')
        a.locator('[data-ff="annehmen"]').click()
        self.lage(a, 'gespraech')
        a.wait_for_timeout(500)
        self.assertEqual(a.evaluate(ton), ['ho2', False, 'il'])
        self.assertEqual(a.evaluate('GUM[GUM.length - 1]'), 'hm2')
        # Abgezogen im Gespräch: still, bis jemand „weiter“ antippt
        a.evaluate('stecken(false)')
        a.locator('[data-ff-h="getrennt"]').wait_for()
        self.assertTrue(a.evaluate(ton)[1])
        self.bild(a, 'headset')
        # wieder eingesteckt: von selbst zurück, auch das Mikrofon
        a.evaluate('stecken(true, 3)')
        a.locator('[data-ff-h="getrennt"]').wait_for(state='detached')
        a.wait_for_timeout(500)
        self.assertEqual(a.evaluate(ton)[:2], ['ho3', False])
        self.assertEqual(a.evaluate('GUM[GUM.length - 1]'), 'hm3')
        self.hoert(b, 440)
        # noch einmal ab, diesmal über den Lautsprecher weiter – und nach dem Einstecken trotzdem zurück
        a.evaluate('stecken(false)')
        a.get_by_role('button', name='Über Lautsprecher weiter').click()
        a.wait_for_timeout(500)
        self.assertEqual(a.evaluate(ton)[:2], ['', False])
        self.hoert(a, 1000)
        self.hoert(b, 440)
        a.evaluate('stecken(true, 3)')
        a.wait_for_timeout(700)
        self.assertEqual(a.evaluate(ton)[:2], ['ho3', False])
        self.assertEqual(a.evaluate('JSON.parse(localStorage.getItem("ph-telefon-ton")).mik.id'), 'hm3')
        a.locator('[data-ff-knoepfe="gespraech"] [data-ff="auflegen"]').click()
        self.lage(b, '')
        self.assertEqual(a.fehler + b.fehler, [])

    def anruf_aussen(self, nummer: str, ziel: str) -> None:
        with (self.etc / 'extensions-test.conf').open('w') as f:
            f.write('[ph-test]\nexten => s,1,Answer()\n same => n,Wait(60)\n'
                    f'[ph-test-an]\nexten => s,1,Set(CALLERID(all)={nummer} <{nummer}>)\n same => n,Dial(PJSIP/{ziel},40)\n')
        haupt = self.etc / 'extensions.conf'
        if 'extensions-test' not in haupt.read_text():
            haupt.write_text(haupt.read_text() + f'\n#include "{self.etc}/extensions-test.conf"\n')
        self.rx('dialplan reload')
        self.rx('channel originate Local/s@ph-test-an extension s@ph-test')

    # ---- Telefon im Agent: dasselbe ohne Fenster (core/client/starter/ton.go, ton/ton.js) ----
    def agent(self):
        """Dienst und Programm am Symbol (Go) mit unsichtbarem Browser am Rechner pc-a; liefert frage(pfad, körper) wie die Fenster des Agents."""
        d = Path(tempfile.mkdtemp(dir=self.t))
        prog = self.t / 'ton.test'
        if not prog.exists():
            subprocess.run(['go', 'test', '-c', '-o', str(prog), '.'], cwd=ROOT / 'core/client/starter', check=True, capture_output=True)
        log = (d / 'log').open('wb')
        self.addCleanup(log.close)
        p = subprocess.Popen([str(prog), '-test.run', 'TestTonEcht', '-test.v'], cwd=d, stdin=subprocess.PIPE, stdout=log, stderr=log, env={
            **os.environ, 'PRAXISHERZ_TON_ECHT': str(d), 'TON_SERVER': f'https://127.0.0.1:{self.port}',
            'TON_BROWSER': chromium() or self.pw.chromium.executable_path, 'TON_WAV': str(self.t / 'pc-a.wav')})
        self.addCleanup(lambda: (p.stdin.close(), p.wait(20)))

        def frage(pfad: str, was=None) -> dict:
            r = subprocess.run(['curl', '-s', '--max-time', '15', '--unix-socket', str(d / 'eigen/ton.sock'), '-d', was if isinstance(was, str) else json.dumps(was or {}), f'http://x/{pfad}'],
                               capture_output=True, text=True).stdout
            return json.loads(r or '{}')
        frage.ordner = d
        return frage

    def stand(self, frage, passt, sekunden: float = 20) -> dict:
        ende = time.time() + sekunden
        while time.time() < ende:
            s = frage('stand')
            if s and passt(s):
                return s
            time.sleep(0.1)
        self.fail(f'{s} {(frage.ordner / "log").read_text()[-600:]} {(self.t / "nginx.log").read_text()[-600:]}')

    @unittest.skipUnless(shutil.which('go'), 'Go fehlt')
    def test_im_agent(self):
        self.zuordnen(pc_b='Labor')
        (self.t / 'daten/pc-selbst.json').unlink(missing_ok=True)
        b = self.fenster('pc-b')
        b.locator('body[data-stand="bereit"]').wait_for(timeout=20000)
        self.addCleanup(self.rx, 'channel request hangup all')
        f = self.agent()
        s = self.stand(f, lambda s: s['moeglich'])
        self.assertEqual((s['aktiv'], s['lage']), ('', 'aus'))             # niemand hat es eingeschaltet: nichts läuft von selbst
        self.assertTrue(f('geraet', 'rechner')['ok'])
        s = self.stand(f, lambda s: s['lage'] == 'bereit' and len((s.get('geraete') or {}).get('hoer') or []) and len(s['geraete']['mik']))
        # Headset fest wählen: der Browser nennt die Geräte, die Wahl gilt gleich
        for was in ('mik', 'hoer'):
            self.assertTrue(f('tun', {'was': 'geraete', 'wie': was, 'name': s['geraete'][was][-1]})['ok'], s)
        self.assertEqual(self.stand(f, lambda s: s['geraete']['wahl']['hoer'])['grund'], '')
        self.assertFalse(f('tun', {'was': 'geraete', 'wie': 'hoer', 'name': 'gibt es nicht'})['ok'])
        nr = {n['pc']: n['nummer'] for n in json.loads((self.t / 'daten/anlage.json').read_text())['nebenstellen'] if n.get('pc')}
        # Ankommender Anruf: klingelt nur, bis jemand annimmt; eine fremde Gesprächskennung bewirkt nichts
        self.ruf(b, nr['pc-a'])
        s = self.stand(f, lambda s: s['lage'] == 'klingelt')
        g = s['gespraech']
        self.assertEqual((g['nummer'], g['name']), (nr['pc-b'], 'Labor'))
        self.assertFalse(f('tun', {'was': 'annehmen', 'gespraech': '0' * 16})['ok'])
        time.sleep(1.5)
        self.assertEqual(f('stand')['lage'], 'klingelt')
        self.assertTrue(f('tun', {'was': 'annehmen', 'gespraech': g['id']})['ok'])
        self.lage(b, 'gespraech')
        self.stand(f, lambda s: s['lage'] == 'gespraech' and s['gespraech']['seit'] > 0)
        self.hoert(b, 440)
        # Stumm, Halten, Tasten, Auflegen
        f('tun', {'was': 'halten', 'gespraech': g['id'], 'an': True})
        self.stand(f, lambda s: s['gespraech']['gehalten'])
        f('tun', {'was': 'halten', 'gespraech': g['id'], 'an': False})
        self.stand(f, lambda s: not s['gespraech']['gehalten'])
        f('tun', {'was': 'stumm', 'gespraech': g['id'], 'an': True})
        self.stand(f, lambda s: s['gespraech']['stumm'])
        self.assertTrue(f('tun', {'was': 'taste', 'gespraech': g['id'], 'taste': '5'})['ok'])
        self.assertFalse(f('tun', {'was': 'taste', 'gespraech': g['id'], 'taste': '55'})['ok'])
        f('tun', {'was': 'auflegen', 'gespraech': g['id']})
        self.lage(b, '')
        self.stand(f, lambda s: s['lage'] == 'bereit')
        # Selbst wählen
        self.assertTrue(f('tun', {'was': 'waehlen', 'nummer': nr['pc-b']})['ok'])
        self.lage(b, 'klingelt')
        b.locator('[data-ff="annehmen"]').click()
        s = self.stand(f, lambda s: s['lage'] == 'gespraech')
        self.hoert(b, 440)
        # Verbinden erst mit Ankündigung: Rückfrage zum dritten Rechner, dann zusammenlegen
        self.zuordnen(pc_b='Labor', pc_c='Homeoffice')
        c = self.fenster('pc-c')
        c.locator('body[data-stand="bereit"]').wait_for(timeout=20000)
        nr['pc-c'] = {n['pc']: n['nummer'] for n in json.loads((self.t / 'daten/anlage.json').read_text())['nebenstellen'] if n.get('pc')}['pc-c']
        ziele = {z['nummer']: z for z in f('telefone')['telefone']}
        self.assertTrue(ziele[nr['pc-c']]['frei'] and nr['pc-a'] not in ziele and not ziele['201']['frei'], ziele)
        g = s['gespraech']['id']
        self.assertFalse(f('tun', {'was': 'verbinden', 'gespraech': g, 'wie': 'direkt', 'nummer': '201'})['ok'])
        f('tun', {'was': 'verbinden', 'gespraech': g, 'wie': 'ankuendigen', 'nummer': nr['pc-c']})
        self.lage(c, 'klingelt')
        c.locator('[data-ff="annehmen"]').click()
        self.stand(f, lambda s: s['gespraech']['rueckfrage'] == 'gespraech')
        f('tun', {'was': 'verbinden', 'gespraech': g, 'wie': 'fertig'})
        self.stand(f, lambda s: s['lage'] == 'bereit')
        self.hoert(c, 1000)
        self.auf(c)
        self.lage(b, '')
        # Nichts Persönliches in Dateien; aus: abgemeldet, Browser weg
        for datei in [f.ordner / 'eigen/lage', f.ordner / 'eigen/wahl']:
            self.assertNotRegex(datei.read_text(), 'Labor|' + nr['pc-b'])
        f('geraet', 'tisch')
        self.stand(f, lambda s: s['lage'] == 'aus')
        for _ in range(50):
            if 'Avail' not in (x := self.rx(f"pjsip show aor {nr['pc-a']}")):
                break
            time.sleep(0.2)
        self.assertNotIn('Avail', x)
        for _ in range(50):
            rest = [z for z in subprocess.run(['ps', '-eo', 'args'], capture_output=True, text=True).stdout.splitlines() if f'--user-data-dir={f.ordner}' in z]
            if not rest:
                break
            time.sleep(0.2)
        self.assertEqual(rest, [])

    def nebenstellen(self, liste: list) -> None:
        php = ('require "core/php/modul/Praxisherz.php"; require "modules/telefon/src/bootstrap.php"; $t = getenv("TF_TEST");'
               '$k = new PraxisherzModul("telefon", [], "$t/verbindungen", "$t/schluessel"); $GLOBALS["tf_test_modul"] = $k;'
               'PraxisherzTelefon\\Anlage::speichern(["nebenstellen" => json_decode(getenv("TF_CFG"), true)] + PraxisherzTelefon\\Anlage::laden(), $k);')
        r = subprocess.run(['php', '-r', php], cwd=ROOT, env={**self.env, 'TF_CFG': json.dumps(liste)}, capture_output=True, text=True)
        self.assertEqual((r.returncode, r.stderr), (0, ''), r.stdout)

    def pausen(self) -> dict:
        """Mitglieder der Warteschlange: Nummer → Grund der Pause ('' = angemeldet)."""
        aus = {}
        for z in self.rx('queue show praxis').splitlines():
            if m := re.search(r'PJSIP/(\d+)|Local/(\d+)@', z):
                g = re.search(r'\(paused(?::([^ )]*))?', z)
                aus[m.group(1) or m.group(2)] = (g.group(1) or '?') if g else ''
        return aus

    @unittest.skipUnless(shutil.which('go'), 'Go fehlt')
    def test_neben_tischtelefon(self):
        """Am Platz steht das Tischtelefon 201; der Rechner daneben klingelt nur, solange die Person ihn gewählt hat."""
        def zuordnung(**pcs):
            pcs = {k.replace('_', '-'): v for k, v in pcs.items()}
            (self.t / 'arbeitsplatz/pc-telefon.json').write_text(json.dumps({'format': 1, 'telefone': {'pc-a': '201'}, 'pc_telefone': pcs}))
        zuordnung(pc_b='Labor')
        self.addCleanup(self.zuordnen)
        for name in ('pc-selbst.json', 'warteschlange-ab.json'):
            (self.t / 'daten' / name).unlink(missing_ok=True)
        # Tischtelefon in der Warteschlange, Rechner früherer Tests weg: gilt mit dem Anlegen der neuen Nebenstellen
        cfg = json.loads((self.t / 'daten/anlage.json').read_text())
        davor = cfg['nebenstellen']
        self.addCleanup(lambda: self.nebenstellen(davor))
        self.nebenstellen([{**n, 'warteschlange': True} for n in davor if n['nummer'] == '201'])
        b = self.fenster('pc-b')
        b.locator('body[data-stand="bereit"]').wait_for(timeout=20000)
        self.addCleanup(self.rx, 'channel request hangup all')
        self.starten(['/usr/bin/python3', '-B', str(MODUL / 'lib/telefon-ereignisse')])
        tisch = Telefon('201', 'A' * 24, 5060, 'dialog')
        self.addCleanup(tisch.zu)
        self.bis(lambda: self.pausen().get('201') == '')
        f = self.agent()
        s = self.stand(f, lambda s: s['moeglich'])
        self.assertEqual((s['aktiv'], s['lage']), ('tisch', 'aus'), s)
        self.ruf(b, '201')
        self.bis(lambda: tisch.stand() == ['klingelt'])
        b.locator('[data-ff="auflegen"]:visible').first.click(timeout=5000)
        self.bis(lambda: tisch.stand() == [])
        # Umschalten auf den Rechner: intern und in der Warteschlange klingelt nur noch er
        self.assertTrue(f('geraet', 'rechner')['ok'])
        self.stand(f, lambda s: s['lage'] == 'bereit')
        eigen = next(n for n in json.loads((self.t / 'daten/anlage.json').read_text())['nebenstellen'] if n.get('pc') == 'pc-a')
        self.assertEqual(eigen['tisch'], '201')
        self.bis(lambda: self.pausen().get('201') == 'PraxisherzPC' and self.pausen().get(eigen['nummer']) == '')
        self.ruf(b, '201')
        s = self.stand(f, lambda s: s['lage'] == 'klingelt')
        self.assertEqual(s['gespraech']['nummer'], next(n['nummer'] for n in json.loads((self.t / 'daten/anlage.json').read_text())['nebenstellen'] if n.get('pc') == 'pc-b'))
        self.assertEqual(tisch.stand(), [])
        self.assertTrue(f('tun', {'was': 'annehmen', 'gespraech': s['gespraech']['id']})['ok'])
        self.lage(b, 'gespraech')
        # Mitten im Gespräch zurückschalten: Es läuft hier zu Ende
        self.assertTrue(f('geraet', 'tisch')['ok'])
        time.sleep(3)
        self.assertEqual(f('stand')['lage'], 'gespraech')
        b.locator('[data-ff="auflegen"]:visible').first.click(timeout=5000)
        self.stand(f, lambda s: s['lage'] == 'aus' and s['aktiv'] == 'tisch')
        self.bis(lambda: self.pausen().get('201') == '')
        self.ruf(b, '201')
        self.bis(lambda: tisch.stand() == ['klingelt'])
        b.locator('[data-ff="auflegen"]:visible').first.click(timeout=5000)

    def test_keine_verbindung(self):
        # „nicht verbunden“ nennt den Grund: die Telefonverbindung kommt im Browser nicht zustande, der Server antwortet aber
        self.zuordnen(pc_a='Empfang')
        zu = '''window.WebSocket = class { close() {} send() {}
          constructor() { setTimeout(() => { this.onclose && this.onclose({wasClean: false, code: 1006, reason: ''}); }, 50); } };'''
        s = self.fenster('pc-a', vorher=zu)
        s.locator('[data-ff-h="netz"]', has_text='dieser Browser baut die Telefonverbindung nicht auf').wait_for(timeout=15000)
        self.assertEqual(s.locator('body').get_attribute('data-stand'), 'weg')
        # Sitzung abgelaufen, danach Anlage weg
        codes = []
        s.route('**/telefon/ws', lambda r: r.fulfill(status=codes[-1], body=''))
        for code, text in ((401, 'Anmeldung an Praxisherz ist abgelaufen'), (502, 'Telefonanlage antwortet nicht')):
            codes.append(code)
            s.locator('[data-ff-h="netz"]', has_text=text).wait_for(timeout=25000)

    # ---- Mehrere Anrufe, Störungen, Abmelden ----
    def paar(self, vor: str = '', drei: bool = False) -> list:
        self.zuordnen(pc_a='Empfang', pc_b='Labor', pc_c='Homeoffice')
        r = [self.fenster('pc-a', vorher=vor), self.fenster('pc-b')] + ([self.fenster('pc-c')] if drei else [])
        self.addCleanup(self.rx, 'channel request hangup all')
        for s in r:
            s.locator('body[data-stand="bereit"]').wait_for(timeout=20000)
            s.on('dialog', lambda d: d.accept())
        return r

    def ruf(self, s, nr: str) -> None:
        s.locator('[data-ff-waehlen] input').fill(nr)
        s.locator('[data-ff-waehlen] button').click()

    def verbinde(self, a, b) -> None:
        self.ruf(b, '202')
        self.lage(a, 'klingelt')
        a.locator('[data-ff="annehmen"]').click()
        self.lage(a, 'gespraech')

    def auf(self, s) -> None:
        s.locator('[data-ff-knoepfe="gespraech"] [data-ff="auflegen"]').click()

    def zweiter(self, s, nummer: str = '0305550000') -> None:
        self.anruf_aussen(nummer, '202')
        s.locator('[data-ff-zweiter]').wait_for(state='visible')

    def kanaele(self) -> int:
        return sum(z.startswith('PJSIP/') for z in self.rx('core show channels concise').splitlines())

    def text(self, s) -> str:
        return s.locator('body').inner_text()

    KLINGELT = '(() => { const k = document.querySelector("[data-ff-klingel]"); return !k.paused && !!k.srcObject; })()'
    PEGEL = """async () => { const k = document.querySelector("[data-ff-klingel]"), c = new AudioContext(); await c.resume();
        const q = c.createMediaStreamSource(k.srcObject), n = c.createAnalyser(); q.connect(n); const f = new Float32Array(2048); let m = 0;
        for (let i = 0; i < 40; i++) { await new Promise(r => setTimeout(r, 100)); n.getFloatTimeDomainData(f); for (const x of f) m = Math.max(m, Math.abs(x)); }
        await c.close(); return m; }"""

    def test_doppelklick(self):
        a, b, c = self.paar(drei=True)
        a.locator('[data-ff-waehlen] input').fill('203')
        a.locator('[data-ff-waehlen] button').dblclick()
        self.lage(b, 'klingelt')
        time.sleep(1.5)
        self.assertEqual(self.kanaele(), 2, 'ein Anruf, nicht zwei')
        self.assertTrue(b.locator('[data-ff-zweiter]').is_hidden())
        b.locator('[data-ff="annehmen"]').dblclick()
        self.lage(b, 'gespraech')
        time.sleep(1)
        self.assertFalse(b.evaluate(self.KLINGELT), 'klingelt nicht weiter')
        self.assertEqual(b.locator('[data-ff-h]').count(), 0)
        # Erst ankündigen: auch nur ein Anruf
        a.locator('[data-ff="weiter"]').click()
        a.locator('.ff-ziele .tf-wvchip', has_text='Homeoffice').click()
        a.locator('[data-ff="ankuendigen"]').dblclick()
        self.lage(c, 'klingelt')
        time.sleep(1.5)
        self.assertEqual(self.kanaele(), 4)
        self.assertTrue(c.locator('[data-ff-zweiter]').is_hidden())
        # abgelehnt: gleicher Text wie beim Wählen, der Anrufer kommt zurück
        c.locator('[data-ff="ablehnen"]').first.click()
        a.locator('body', has_text='Besetzt oder nicht erreichbar').wait_for()
        self.lage(a, 'gespraech')
        self.hoert(a, 1000)
        self.assertEqual(a.fehler + b.fehler + c.fehler, [])

    def test_zweiter_anruf(self):
        a, b = self.paar()
        # erstes Gespräch endet, während der zweite anklopft: der zweite klingelt ganz normal und lässt sich annehmen
        self.verbinde(a, b)
        self.zweiter(a)
        self.auf(b)
        self.lage(a, 'klingelt')
        self.assertTrue(a.locator('[data-ff-zweiter]').is_hidden())
        self.assertTrue(a.evaluate(self.KLINGELT))
        a.locator('[data-ff="annehmen"]').click()
        self.lage(a, 'gespraech')
        self.auf(a)
        self.lage(a, '')
        # beide klingeln: der erste klingelt weiter hörbar, auch wenn der zweite abgelehnt wird
        self.anruf_aussen('0301234568', '202')
        self.lage(a, 'klingelt')
        self.zweiter(a)
        a.locator('[data-ff="zw-ablehnen"]').click()
        a.locator('[data-ff-zweiter]').wait_for(state='hidden')
        self.assertGreater(a.evaluate(self.PEGEL), 0.01, 'der erste klingelt hörbar weiter')
        # den zweiten zuerst annehmen, solange der erste noch klingelt
        self.zweiter(a)
        a.locator('[data-ff="zw-annehmen"]').click()
        self.lage(a, 'gespraech')
        self.assertIn('0305550000', a.locator('.ff-anruf').inner_text())
        self.assertTrue(a.locator('[data-ff-zweiter]').is_visible(), 'der erste klopft jetzt an')
        self.auf(a)
        self.lage(a, 'klingelt')
        # Karte gehört zum Gespräch, das links steht
        a.locator('[data-ff="annehmen"]').click()
        a.locator('.patient-karte', has_text='Beispiel, Jonas').wait_for()
        self.zweiter(a)
        a.locator('[data-ff="zw-annehmen"]').click()
        a.locator('.patient-karte').wait_for(state='detached')
        self.auf(a)
        a.locator('.patient-karte', has_text='Beispiel, Jonas').wait_for()
        self.assertEqual(a.fehler + b.fehler, [])

    def test_headset_getrennt(self):
        a, b = self.paar(GERAETE)
        self.verbinde(a, b)
        stumm = 'document.querySelector("[data-ff-audio]").muted'
        a.evaluate('stecken(false)')
        a.locator('[data-ff-h="getrennt"]').wait_for()
        # Halten und Zurückholen macht den Ton nicht heimlich über den Lautsprecher an
        for lage in ('gehalten', 'gespraech'):
            a.locator('[data-ff="halten"]').click()
            self.lage(a, lage)
        a.evaluate('stecken(false)')
        a.wait_for_timeout(700)
        self.assertTrue(a.evaluate(stumm))
        self.assertTrue(a.locator('[data-ff-h="getrennt"]').is_visible())
        # Lautsprecher selbst ausgewählt = Ja
        a.locator('.ff-kopf [data-ff="ton"]').click()
        a.locator('[data-ff-geraet="hoer"]').select_option('il')
        a.locator('[data-ff-h="getrennt"]').wait_for(state='detached')
        a.wait_for_timeout(700)
        self.assertFalse(a.evaluate(stumm))
        self.hoert(a, 1000)
        self.hoert(b, 440)

    def test_weiterverbinden_geprueft(self):
        a, b, c = self.paar(drei=True)
        c.close(run_before_unload=True)
        a.wait_for_timeout(1500)        # Rückfrage „Seite verlassen?“ beantworten lassen
        self.bis(lambda: 'Unavailable' in self.rx('pjsip show endpoint 204'), 20)
        self.verbinde(a, b)
        a.locator('[data-ff="weiter"]').click()
        a.locator('.ff-ziele label', has_text='nicht erreichbar').filter(has_text='Homeoffice').wait_for()
        self.assertTrue(a.locator('[data-ff-ziel][value="204"]').is_disabled())
        a.locator('[data-ff-ziel-nummer]').fill('204')
        a.locator('[data-ff="direkt"]').click()
        a.locator('body', has_text='Der Anrufer bleibt hier').wait_for()
        time.sleep(1)
        self.assertEqual(self.kanaele(), 2)
        self.hoert(a, 1000)
        self.bild(a, 'weiter-aus')
        a.set_viewport_size({'width': 390, 'height': 800})
        self.assertLessEqual(a.evaluate('document.documentElement.scrollWidth'), 390)

    def test_nummer_mit_plus(self):
        a, _ = self.paar()
        gewaehlt = []
        a.expose_function('merk', gewaehlt.append)
        a.evaluate('() => { const alt = WebSocket.prototype.send;'
                   ' WebSocket.prototype.send = function (d) { if (String(d).startsWith("INVITE")) merk(String(d).split(" ")[1]); return alt.call(this, d); }; }')
        for ein, soll in (('+49 30 1234568', 'sip:0301234568@'), ('+43 1 234567', 'sip:00431234567@')):
            gewaehlt.clear()
            self.ruf(a, ein)
            for _ in range(50):
                a.wait_for_timeout(100)
                if gewaehlt:
                    break
            self.assertTrue(gewaehlt and gewaehlt[0].startswith(soll), f'{ein}: {gewaehlt} {self.text(a)[:300]}')
            # Ohne Leitung beendet die Anlage den Ruf oft selbst, gerade während hier geklickt wird: sofort klicken, wenn der Knopf noch da ist.
            a.evaluate('() => { const k = document.querySelector(\'[data-ff-knoepfe="waehlt"] [data-ff="auflegen"]\'); if (k && k.offsetParent) k.click(); }')
            self.lage(a, '')

    def test_uebernehmen_im_gespraech(self):
        a, b = self.paar()
        self.verbinde(a, b)
        s2 = a.context.new_page()
        s2.goto(a.url)
        s2.get_by_role('button', name='Hier übernehmen').click(timeout=5000)
        s2.locator('body[data-stand="bereit"]').wait_for(timeout=15000)
        a.locator('[data-ff-h="fremd"]', has_text='zu Ende führen').wait_for()
        self.hoert(a, 1000)
        self.hoert(b, 440)
        time.sleep(1)
        self.assertIn('Avail', self.rx('pjsip show contacts'), 'das neue Fenster bleibt angemeldet')
        self.auf(a)
        self.lage(b, '')
        a.get_by_role('button', name='Hier übernehmen').wait_for()
        self.ruf(b, '202')
        self.lage(s2, 'klingelt')
        b.locator('[data-ff-knoepfe="waehlt"] [data-ff="auflegen"]').click()
        self.lage(s2, '')
        # anderer Browser am selben Rechner: erst fragen, dann verliert das alte
        s3 = self.fenster('pc-a')
        s3.get_by_role('button', name='Hier übernehmen').click(timeout=10000)
        s3.locator('body[data-stand="bereit"]').wait_for(timeout=15000)
        s2.locator('body[data-stand="fremd"]').wait_for(timeout=25000)
        # nur als Arbeitsplatz gewählt, nicht erkannt
        s4 = self.fenster('pc-a')
        s4.get_by_role('button', name='Hier übernehmen').wait_for(timeout=10000)
        s4.context.add_cookies([{'name': 'fremd', 'value': '1', 'url': f'https://127.0.0.1:{self.port}'}])
        s4.get_by_role('button', name='Hier übernehmen').click(timeout=10000)
        s4.locator('body', has_text='erkennt diesen Rechner gerade nicht').wait_for()

    def test_neuladen(self):
        a, b = self.paar()
        self.verbinde(a, b)
        a.reload()
        self.lage(b, '', 6000)
        a.locator('[data-ff-h="lief"]', has_text='beendet').wait_for()
        a.locator('body[data-stand="bereit"]').wait_for(timeout=15000)
        self.bis(lambda: self.kanaele() == 0)

    def test_netz_unterbrochen(self):
        a, b = self.paar()
        self.verbinde(a, b)
        with self.subTest('Gespräch bleibt, Auflegen kommt an'):
            self.nginx_neu()
            for s in (a, b):
                s.locator('body[data-stand="bereit"]').wait_for(timeout=40000)
            time.sleep(3)
            self.hoert(a, 1000)
            self.auf(a)
            self.lage(b, '', 8000)
        self.verbinde(a, b)
        with self.subTest('Während der Unterbrechung beendet: niemand hängt'):
            self.nginx_neu(lambda: self.rx('channel request hangup all'))
            self.lage(a, '', 60000)
            self.lage(b, '', 60000)

    def nginx_neu(self, dazwischen=lambda: None) -> None:
        pid = int((self.t / 'nginx.pid').read_text())
        os.kill(pid, signal.SIGTERM)
        self.bis(lambda: not (self.t / 'nginx.pid').exists())
        time.sleep(2)
        dazwischen()
        self.starten([NGINX, '-p', str(self.t), '-c', str(self.t / 'nginx.conf')])

    def test_anmeldung_abgelehnt(self):
        """Die Anlage lehnt die Anmeldung ab: Das Fenster versucht es von selbst weiter, ab dem dritten Mal mit frischem Zugang."""
        ablehnen = '''const senden = WebSocket.prototype.send; window.abgelehnt = 0; window.grenze = 4;
WebSocket.prototype.send = function (d) {
  if (!/^REGISTER /.test(d) || window.abgelehnt >= window.grenze) return senden.call(this, d);
  window.abgelehnt++;
  const kopf = d.split('\\r\\n').filter(z => /^(Via|From|To|Call-ID|CSeq):/i.test(z)).map(z => /^To:/i.test(z) ? z + ';tag=x' : z);
  setTimeout(() => this.dispatchEvent(new MessageEvent('message', { data: ['SIP/2.0 503 Service Unavailable', ...kopf, 'Content-Length: 0', '', ''].join('\\r\\n') })), 20);
};'''
        self.zuordnen(pc_a='Empfang', pc_b='Labor')
        a, zugang = self.fenster('pc-a', vorher=ablehnen), []
        a.on('request', lambda r: zugang.append(r.url) if r.url.endswith('/fenster/zugang') else None)
        a.locator('body[data-stand="weg"]').wait_for(timeout=15000)
        a.locator('[data-ff-h="netz"]', has_text='nicht angemeldet').wait_for(timeout=15000)
        a.locator('body[data-stand="bereit"]').wait_for(timeout=45000)
        self.assertEqual(a.evaluate('window.abgelehnt'), 4)
        self.assertTrue(zugang, 'frischer Zugang')
        self.assertEqual(a.locator('[data-ff-h="netz"]').count(), 0)
        b = self.fenster('pc-b')
        b.locator('body[data-stand="bereit"]').wait_for(timeout=15000)
        self.addCleanup(self.rx, 'channel request hangup all')
        self.ruf(b, '202')
        self.lage(a, 'klingelt')

    def test_anderes_fenster_abgestuerzt(self):
        """Offen in einem anderen Browser, der abgestürzt ist: Dieses Fenster übernimmt von selbst, sobald kein Lebenszeichen mehr kommt."""
        self.zuordnen(pc_a='Empfang', pc_b='Labor')
        b = self.fenster('pc-b')
        b.locator('body[data-stand="bereit"]').wait_for(timeout=15000)
        (self.t / 'daten/pc-fenster.json').write_text(json.dumps({'202': {'id': 'f' * 32, 'zeit': int(time.time()) - 35}}))
        a = self.fenster('pc-a')
        a.locator('body[data-stand="fremd"]').wait_for(timeout=10000)
        a.locator('body[data-stand="bereit"]').wait_for(timeout=40000)
        self.assertEqual(a.locator('[data-ff-h="fremd"]').count(), 0)
        self.addCleanup(self.rx, 'channel request hangup all')
        self.ruf(b, '202')
        self.lage(a, 'klingelt')

    def test_abgemeldet(self):
        a, b = self.paar()
        self.anruf_aussen('0301234568', '202')
        self.lage(a, 'klingelt')
        a.locator('[data-ff="annehmen"]').click()
        a.locator('.patient-karte', has_text='Jonas').wait_for()
        a.locator('[data-ff-notiz]').fill('Bitte zurückrufen')
        keks = {'name': 'sitzung', 'value': 'an', 'url': f'https://127.0.0.1:{self.port}'}
        a.context.clear_cookies(name='sitzung')
        # auch im Gespräch, das weiterläuft: keine Patientendaten mehr
        a.locator('.patient-karte').wait_for(state='detached', timeout=40000)
        self.assertNotIn('Jonas', self.text(a).replace(a.locator('.ff-anruf').inner_text(), ''))
        self.assertTrue(a.locator('[data-ff-notiz]').is_hidden())
        self.lage(a, 'gespraech')
        self.bild(a, 'abgemeldet')
        a.context.add_cookies([keks])
        a.locator('.patient-karte', has_text='Jonas').wait_for(timeout=40000)
        self.assertEqual(a.locator('[data-ff-notiz]').input_value(), 'Bitte zurückrufen')
        self.auf(a)
        # Feierabend: abgemeldet und Fenster zu – trotzdem nicht mehr an der Warteschlange
        offen = lambda: json.loads((self.t / 'daten/pc-fenster.json').read_text()).get('202', {}).get('id')      # noqa: E731
        self.assertTrue(offen())
        a.context.clear_cookies(name='sitzung')
        a.close(run_before_unload=True)
        b.wait_for_timeout(1500)
        self.bis(lambda: not offen())

    def test_viele_patienten(self):
        php = ('require "modules/telefon/tests/zentral.php"; require "core/php/modul/Praxisherz.php"; require "modules/telefon/src/bootstrap.php"; $t = getenv("TF_TEST");'
               'zentral("$t/patienten", function ($v) { for ($i = 1; $i <= 60; $i++) $v::speichern(0, ["nachname" => "Heim" . chr(65 + $i % 26), "vorname" => "Bewohner" . $i,'
               ' "geburt" => sprintf("19%02d-03-1%d", 30 + $i % 20, $i % 9), "nummer" => (string)(5000 + $i), "tel" => ["0307777777"], "tel_art" => [""]], "patient"); });')
        r = subprocess.run(['php', '-r', php], cwd=ROOT, env=self.env, capture_output=True, text=True)
        self.assertEqual((r.returncode, r.stderr), (0, ''))
        a, _ = self.paar()
        self.anruf_aussen('0307777777', '202')
        self.lage(a, 'klingelt')
        a.locator('[data-ff="annehmen"]').click()
        a.locator('[data-ff="alle"]', has_text='Die ersten 50 anzeigen').click()
        da = a.locator('#ff-namen strong').all_inner_texts()
        fehlt = next(i for i in range(1, 61) if not any(x.endswith(f'Bewohner{i}') for x in da))
        a.locator('[data-ff-filter]').fill(f'Bewohner{fehlt}')
        self.assertIn('Nicht unter den ersten 50', self.text(a))
        self.bild(a, 'viele')
        a.locator('[data-ff="verzeichnis"]').click()
        self.assertEqual(a.locator('[data-ff-suchfeld]').input_value(), f'Bewohner{fehlt}')
        a.get_by_text(f'Bewohner{fehlt}', exact=False).last.wait_for()

    def test_leitung_nicht_vorzutaeuschen(self):
        """Ein Anruf „von der Leitung“ gilt nur von der Adresse des Anbieters, nicht wegen des Namens im Absender."""
        name = re.search(r'\[(kfx-leitung-[^\]]+)\]\ntype=endpoint\nidentify_by=ip\n', ''.join(f.read_text() for f in self.etc.glob('pjsip*.conf')))[1]
        for port in (5060, 5070):
            with socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as s:
                s.bind(('127.0.0.1', 0))
                s.settimeout(4)
                ich = f'127.0.0.1:{s.getsockname()[1]}'
                kopf = (f'INVITE sip:4930123456@127.0.0.1:{port} SIP/2.0', f'Via: SIP/2.0/UDP {ich};branch=z9hG4bKx{port}', 'Max-Forwards: 70',
                        f'From: <sip:{name}@127.0.0.1>;tag=a',
                        'To: <sip:4930123456@127.0.0.1>', f'Call-ID: x{port}', 'CSeq: 1 INVITE', f'Contact: <sip:x@{ich}>', 'Content-Length: 0', '', '')
                s.sendto('\r\n'.join(kopf).encode(), ('127.0.0.1', port))
                self.assertRegex(s.recv(4096).decode(errors='replace'), r'^SIP/2\.0 (401|403) ')

    def test_tisch_abgemeldet(self):
        self.tisch('')
        s = self.fenster('pc-b')
        s.locator('body[data-stand="bereit"]').wait_for(timeout=10000)
        self.anruf_aussen('0301234568', '201')
        self.lage(s, 'klingelt')
        s.context.clear_cookies(name='sitzung')
        s.locator('body[data-stand="ohne"]').wait_for(timeout=10000)
        self.lage(s, '')
        self.assertNotIn('Jonas', self.text(s))
        self.assertIn('nicht angemeldet', self.text(s))
        self.bild(s, 'tisch-abgemeldet')
        s.context.add_cookies([{'name': 'sitzung', 'value': 'an', 'url': f'https://127.0.0.1:{self.port}'}])
        self.lage(s, 'klingelt', 15000)

    # ---- Festes IP-Telefon am Platz ----
    def tisch(self, kennt: str) -> Telefon:
        (self.t / 'arbeitsplatz/pc-telefon.json').write_text(json.dumps({'format': 1, 'telefone': {'pc-b': '201'}, 'pc_telefone': {}}))
        cfg = json.loads((self.t / 'daten/anlage.json').read_text())
        for n in cfg['nebenstellen']:
            n.pop('annehmen', None)
        (self.t / 'daten/anlage.json').write_text(json.dumps(cfg))
        t = Telefon('201', 'A' * 24, 5060, kennt)
        self.addCleanup(t.zu)
        self.addCleanup(self.rx, 'channel request hangup all')
        return t

    def bis(self, was, zeit: float = 8) -> None:
        ende = time.time() + zeit
        while not was():
            self.assertLess(time.time(), ende, 'nicht eingetreten')
            time.sleep(0.1)

    def einstellung(self, knopf: str, name: str = ''):
        c = self.browser['pc-b'].new_context(ignore_https_errors=True, viewport={'width': 1200, 'height': 900}, locale='de-DE')
        self.addCleanup(c.close)
        url = f'https://127.0.0.1:{self.port}'
        c.add_cookies([{'name': n, 'value': w, 'url': url} for n, w in (('sitzung', 'an'), ('ph_platz', 'pc-b'), ('rolle', 'admin'))])
        s = c.new_page()
        s.goto(url + '/telefon/einstellungen?b=telefone&tel=201')
        s.get_by_role('button', name=knopf).click(timeout=30000)
        s.locator('p.notice, p.error').first.wait_for(timeout=30000)
        if name:
            self.bild(s, name)
        return s.locator('p.notice, p.error').first.inner_text()

    def test_tisch_annehmen(self):
        tel = self.tisch('dialog')
        self.assertIn('hat abgenommen', self.einstellung('Ausprobieren und einschalten', 'tisch-schalter'))
        self.bis(lambda: tel.stand() == [])
        self.assertEqual(tel.talk, ['dialog'])
        s = self.fenster('pc-b')
        s.locator('body[data-stand="bereit"]').wait_for(timeout=10000)
        self.anruf_aussen('0301234567', '201')
        self.lage(s, 'klingelt')
        self.assertEqual(tel.stand(), ['klingelt'])
        self.bild(s, 'tisch-klingelt')
        s.locator('[data-ff="annehmen"]').click()
        self.lage(s, 'gespraech')
        self.assertEqual(tel.stand(), ['spricht'])
        # vier Patienten: drei gleich, dann alle mit Suchfeld
        zeilen = s.locator('#ff-namen li:not([hidden])')
        s.locator('[data-ff="alle"]').wait_for()
        self.assertEqual(zeilen.count(), 3)
        self.bild(s, 'tisch-gespraech')
        s.locator('[data-ff="alle"]').click()
        self.assertEqual(zeilen.count(), 4)
        f = s.locator('[data-ff-filter]')
        for text, namen in (('mus len', ['Muster, Lena']), ('1994', ['Muster, Paul']), ('4.5.61', ['Muster, Max']), ('63 erna', ['Muster, Erna']), ('xyz', []), ('mus', 4)):
            f.fill(text)
            self.assertEqual(zeilen.count() if isinstance(namen, int) else [x.split('\n')[0].split('geb.')[0].strip() for x in zeilen.all_inner_texts()], namen, text)
        self.bild(s, 'tisch-liste')
        s.set_viewport_size({'width': 390, 'height': 780})
        self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth'), 390)
        self.bild(s, 'tisch-liste-390')
        gewaehlt = s.locator('#ff-namen .ff-patient').nth(1).locator('strong').inner_text()
        f.press('ArrowDown')
        f.press('Enter')
        s.locator('.patient-karte').wait_for()
        self.assertIn(gewaehlt.split(', ')[1], s.locator('.patient-karte').inner_text())
        s.locator('[data-ff-knoepfe="gespraech"] [data-ff="auflegen"]').click()
        self.lage(s, '')
        self.bis(lambda: tel.stand() == [])
        # der gewählte steht beim nächsten Anruf oben
        self.anruf_aussen('0301234567', '201')
        self.lage(s, 'klingelt')
        s.locator('[data-ff="annehmen"]').click()
        self.lage(s, 'gespraech')
        self.assertEqual(s.locator('#ff-namen .ff-patient strong').first.inner_text(), gewaehlt)
        # der Anrufer legt auf
        self.rx('channel request hangup all')
        self.lage(s, '')
        # Wählen: das Tischtelefon geht von selbst an
        n = len(tel.anrufe)
        s.locator('[name="nummer"]').fill('0301234568')
        s.locator('[data-ff-waehlen] button').click()
        self.bis(lambda: len(tel.anrufe) == n + 1)
        self.assertEqual(s.fehler, [])

    def test_tisch_ohne_annehmen(self):
        tel = self.tisch('')
        self.assertIn('nicht von selbst abgenommen', self.einstellung('Ausprobieren und einschalten'))
        self.assertEqual(tel.talk, ['dialog', 'endpunkt'])
        self.bis(lambda: tel.stand() == [])
        s = self.fenster('pc-b', breit=(390, 780))
        # Anruf in der Warteschlange: Ablehnen gilt nur für dieses Telefon, der Anrufer wartet weiter
        self.anruf_aussen('0301234568', '201')
        self.rx('channel request hangup all')
        (self.etc / 'extensions-test.conf').write_text('[ph-test]\nexten => s,1,Answer()\n same => n,Wait(60)\n'
                                                       '[ph-test-an]\nexten => s,1,Set(CALLERID(all)=0301234568 <0301234568>)\n same => n,Queue(praxis)\n')
        self.rx('dialplan reload')
        self.lage(s, '')
        self.rx('channel originate Local/s@ph-test-an extension s@ph-test')
        self.lage(s, 'klingelt', 5000)    # ohne Ansage davor
        self.assertTrue(s.locator('[data-ff="annehmen"]').is_hidden())
        self.assertIn('Bitte am Telefon abheben', s.locator('.ff-anruf').inner_text())
        self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth'), 390)
        self.bild(s, 'tisch-ohne-390')
        erster = len(tel.anrufe)
        s.locator('[data-ff="ablehnen"]').first.click()
        self.bis(lambda: list(tel.anrufe.values())[erster - 1]['stand'] == 'weg')
        self.assertRegex(self.rx('queue show praxis'), r'has 1 calls')
        self.assertEqual(s.fehler, [])

    def tun(self, pc: str, was: str, kennung: str) -> dict:
        """Knopf im Fenster „Anruf“ des Agenten."""
        v = ssl.create_default_context(cafile=str(self.t / 'c.pem'))
        daten = {'action': 'telefon', 'was': was, 'id': kennung, 'arbeitsplatz': pc}
        r = urllib.request.Request(f'https://localhost:{self.port}/starter/telefon', json.dumps(daten).encode(),
                                   {'Cookie': 'sitzung=an', 'Content-Type': 'application/json', 'X-Praxisherz-Weg': 'tel'})
        try:
            with urllib.request.urlopen(r, context=v, timeout=20) as a:
                return json.loads(a.read())
        except urllib.error.HTTPError as e:
            return json.loads(e.read())

    def test_tisch_agent(self):
        tel = self.tisch('endpunkt')
        self.assertIn('hat abgenommen', self.einstellung('Ausprobieren und einschalten'))
        self.starten(['/usr/bin/python3', '-B', str(MODUL / 'lib/telefon-ereignisse')])
        time.sleep(2)
        datei = self.t / 'arbeitsplatz/pc-b.json'

        def tun(was: str, kennung: str) -> dict:
            return self.tun('pc-b', was, kennung)
        self.anruf_aussen('0305550000', '201')      # unbekannte Nummer: mit „Annehmen“ trotzdem ein Fenster
        self.bis(datei.exists)
        d = json.loads(datei.read_text())
        self.assertEqual((d['patienten'], d['telefon']), ([], {'lage': 'klingelt', 'annehmen': True}))
        self.assertIn('vorbei', tun('annehmen', 'a' * 16)['error'])
        self.assertEqual(tun('annehmen', d['kennung']), {'ok': True})
        self.assertEqual(tel.stand(), ['spricht'])
        self.bis(lambda: json.loads(datei.read_text())['telefon']['lage'] == 'gespraech')
        self.assertIn('schon angenommen', tun('ablehnen', d['kennung'])['error'])
        self.assertEqual(tun('auflegen', d['kennung']), {'ok': True})
        self.bis(lambda: tel.stand() == [] and not datei.exists())

    def test_pc_agent(self):
        """Rechner als Telefon: Das Fenster „Anruf“ des Agenten nimmt den Anruf im Telefonfenster an, auch bei unbekannter Nummer und im Hintergrund."""
        self.zuordnen(pc_a='Empfang')
        s = self.fenster('pc-a')
        s.locator('body[data-stand="bereit"]').wait_for(timeout=20000)
        self.starten(['/usr/bin/python3', '-B', str(MODUL / 'lib/telefon-ereignisse')])
        time.sleep(2)
        datei = self.t / 'arbeitsplatz/pc-a.json'
        for was, nummer in (('annehmen', '0305550000'), ('ablehnen', '0305550001')):
            self.anruf_aussen(nummer, '202')
            self.bis(datei.exists)
            d = json.loads(datei.read_text())
            self.assertEqual((d['nummer'], d['telefon']), (nummer, {'lage': 'klingelt', 'annehmen': True}))
            self.lage(s, 'klingelt')
            self.assertEqual(self.tun('pc-a', was, d['kennung']), {'ok': True})
            if was == 'annehmen':
                self.lage(s, 'gespraech')
                self.bis(lambda: json.loads(datei.read_text())['telefon']['lage'] == 'gespraech')
                self.assertEqual(self.tun('pc-a', 'auflegen', d['kennung']), {'ok': True})
            self.lage(s, '')
            self.bis(lambda: not datei.exists())
            self.rx('channel request hangup all')
        # Zwei Anrufe klingeln: „Annehmen“ meint den, den der Agent zeigt (den jüngeren), nicht den ersten
        self.anruf_aussen('0305550002', '202')
        self.bis(datei.exists)
        self.lage(s, 'klingelt')
        self.zweiter(s, '0305550003')
        self.bis(lambda: json.loads(datei.read_text())['nummer'] == '0305550003')
        self.assertEqual(self.tun('pc-a', 'annehmen', json.loads(datei.read_text())['kennung']), {'ok': True})
        self.lage(s, 'gespraech')
        self.assertIn('0305550003', s.locator('.ff-anruf').inner_text())
        self.assertIn('0305550002', s.locator('[data-ff-zweiter]').inner_text())
        self.rx('channel request hangup all')
        self.lage(s, '')
        self.assertEqual(s.fehler, [])

    def test_nur_mit_anmeldung(self):
        kopf = ('GET /telefon/ws HTTP/1.1\r\nHost: 127.0.0.1:{p}\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Version: 13\r\n'
                'Sec-WebSocket-Protocol: sip\r\nSec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==\r\n{x}\r\n')
        for x, code in (('Origin: https://127.0.0.1:{p}\r\n', '401'), ('Origin: https://boese.example.org\r\nCookie: sitzung=an\r\n', '403'), ('Cookie: sitzung=an\r\n', '403')):
            tls = ssl.create_default_context(cafile=str(self.t / 'c.pem'))
            tls.minimum_version = ssl.TLSVersion.TLSv1_2
            with socket.create_connection(('127.0.0.1', self.port), 10) as roh, tls.wrap_socket(roh, server_hostname='localhost') as v:
                v.sendall(kopf.format(p=self.port, x=x.format(p=self.port)).encode())
                self.assertRegex(v.recv(4096).decode(errors='replace').split('\r\n')[0], rf' {code}\b')



@unittest.skipUnless(ok(), 'Asterisk, nginx, PHP oder Chromium fehlt (oder Port 5038 belegt)')
class Leitung(unittest.TestCase):
    def test_anruf_nur_mit_kennzeichen(self):
        """Anbieter ohne feste Adresse (line=yes, z. B. Fonial): Anrufe mit dem Kennzeichen der Anmeldung kommen an, ohne nicht. Der Anbieter ist nachgestellt."""
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        with socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as s:
            s.bind(('127.0.0.1', 0))
            s.settimeout(0.5)
            ich = f'127.0.0.1:{s.getsockname()[1]}'
            self.assertTrue(anwenden(t, {**CFG, 'leitungen': [{**CFG['leitungen'][0], 'anbieter': 'andere', 'domain': ich, 'identify': '-'}]})['ok'])
            etc = t / 'asterisk/etc'
            for f in etc.glob('pjsip*.conf'):
                x = f.read_text()
                f.write_text(re.sub(r'\[(\S+)-registration\]\ntype=registration\n', r'\g<0>line=yes\nendpoint=\1\n', x))
            p = subprocess.Popen([ASTERISK, '-f', '-n', '-C', str(etc / 'asterisk.conf')], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            self.addCleanup(lambda: (p.terminate(), p.wait(20)))
            kontakt, antwort = [], []

            def hoeren(zeit: float, bis) -> None:
                ende = time.time() + zeit
                while time.time() < ende and not bis():
                    try:
                        d, von = s.recvfrom(65535)
                    except TimeoutError:
                        continue
                    zeilen = d.decode(errors='replace').split('\r\n')
                    if zeilen[0].startswith('SIP/2.0'):
                        antwort.append(zeilen[0])
                        continue
                    if zeilen[0].startswith('REGISTER'):
                        kontakt.append(re.search(r'(?im)^(?:m|contact)\s*:\s*<([^>]+)>', '\n'.join(zeilen))[1])
                    kopf = [z for z in zeilen[1:] if re.match(r'(?i)(v|via|f|from|t|to|i|call-id|cseq|m|contact)\s*:', z)]
                    s.sendto('\r\n'.join(['SIP/2.0 200 OK', *kopf, 'Content-Length: 0', '', '']).encode(), von)

            hoeren(25, lambda: kontakt)
            self.assertIn(';line=', kontakt[0])
            for nr, (ziel, muster) in enumerate(((kontakt[0], r' (100|180|183|200) '), (kontakt[0].split(';')[0], r' 401 '))):
                antwort.clear()
                s.sendto('\r\n'.join((f'INVITE {ziel} SIP/2.0', f'Via: SIP/2.0/UDP {ich};branch=z9hG4bKl{nr}', 'Max-Forwards: 70', 'From: <sip:0301234567@example.org>;tag=q',
                                      f'To: <{ziel}>', f'Call-ID: l{nr}', 'CSeq: 1 INVITE', f'Contact: <sip:x@{ich}>', 'Content-Length: 0', '', '')).encode(), ('127.0.0.1', 5070))
                hoeren(5, lambda: antwort)
                self.assertRegex((antwort or ['keine Antwort'])[0], muster)


if __name__ == '__main__':
    unittest.main()
