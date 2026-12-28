"""Durchgehender Test mit echtem Asterisk (nur wenn installiert): Ein Anruf in den Praxiseingang (kfx-phone-in) landet im
Sprachmenü von Kienzlefon 2.7; dessen AGI läuft mit der Konfiguration des Moduls und spielt Ansagen aus dem Ordner des Moduls.
Leitungen zeigen auf sip.example.invalid (keine echten Anbieter). Ansagen gibt es im Test nicht: Asterisk meldet die
fehlende Datei – genau daran erkennt der Test, dass das AGI gelaufen ist."""
import json
import shutil
import signal
import socket
import ssl
import subprocess
import sys
import tempfile
import time
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from sip_telefon import Telefon  # noqa: E402

HERE = Path(__file__).resolve().parent
MODUL = HERE.parent
ASTERISK = '/usr/sbin/asterisk'


def ok() -> bool:
    if not Path(ASTERISK).exists():
        return False
    with socket.socket() as s:
        if s.connect_ex(('127.0.0.1', 5038)) == 0:
            return False
    return subprocess.run(['/usr/bin/python3', '-c', 'import cryptography'], capture_output=True).returncode == 0


@unittest.skipUnless(ok(), 'Asterisk oder python3-cryptography fehlt (oder Port 5038 belegt)')
class Sprachmenue(unittest.TestCase):
    def test_anruf_erreicht_das_sprachmenue(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        env = {'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(t), 'PRAXISHERZ_PROGRAMM': str(MODUL), 'PRAXISHERZ_ASTERISK': '/bin/false', 'LANG': 'C.UTF-8'}
        cfg = {'leitungen': [{'id': 'l1', 'name': 'Test', 'anbieter': 'andere', 'benutzer': '4930123456', 'passwort': 'nurtest', 'domain': 'sip.example.invalid'}],
               'telefon': {'leitung_ein': 'l1', 'nummer_ein': '4930123456'}, 'netz': {'lokal': '192.0.2.0/24'},
               'nebenstellen': [{'nummer': '201', 'name': 'Empfang', 'passwort': 'A' * 24, 'geraete': 2},
                                {'nummer': '202', 'name': 'Labor', 'passwort': 'B' * 24, 'port': 5063}], 'kienzlefon': {'aktiv': True, 'tts': 'piper'},
               'durchwahlen': [{'leitung': 'l1', 'nummer': '4930123458', 'ziel': '201'}]}
        r = subprocess.run(['/usr/bin/python3', '-B', str(MODUL / 'lib/anlage.py'), 'anwenden'], input=json.dumps(cfg), capture_output=True, text=True, env=env)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        conf = str(t / 'asterisk/etc/asterisk.conf')
        p = subprocess.Popen([ASTERISK, '-f', '-n', '-C', conf], env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        self.addCleanup(lambda: (p.poll() is None and p.send_signal(signal.SIGTERM), p.wait(10)))

        def rx(cmd):
            return subprocess.run([ASTERISK, '-C', conf, '-rx', cmd], capture_output=True, text=True, timeout=20).stdout
        for _ in range(40):
            time.sleep(0.5)
            if 'Asterisk' in rx('core show version'):
                break
        self.assertIn('kienzlefon-entry', rx('dialplan show kienzlefon-entry'))
        # Direktdurchwahl auch mit Sprachmenü: Rufnummer → ph-durchwahl → Telefon 201
        self.assertIn('Goto(ph-durchwahl,201,1)', rx('dialplan show 4930123458@kfx-leitung-l1-in'))
        self.assertIn('PJSIP_DIAL_CONTACTS(201)', rx('dialplan show 201@ph-durchwahl'))
        # Zwei Geräte: die Nebenstelle nimmt zwei Anmeldungen an; ohne Anmeldung fällt der Ruf auf PJSIP/201 zurück
        self.assertRegex(rx('pjsip show aor 201'), r'max_contacts\s*:\s*2')
        # Verschlüsselt (Port 5063): TLS-Transport mit dem Zertifikat der Anlage, SRTP Pflicht am Telefon 202
        ep = rx('pjsip show endpoint 202')
        self.assertRegex(ep, r'media_encryption\s*:\s*sdes')
        self.assertRegex(ep, r'transport\s*:\s*transport-kfx-phone-tls')
        self.assertRegex(rx('pjsip show transport transport-kfx-phone-tls'), r'protocol\s*:\s*tls')
        # Die Gegenseite prüft das Zertifikat mit der Stelle, die ein Snom mit seiner Einrichtung bekommt
        stelle = t / 'stelle.pem'
        stelle.write_text(ssl.DER_cert_to_PEM_cert((t / 'tls/anlage-ca.der').read_bytes()))
        hs = subprocess.run(['openssl', 's_client', '-connect', '127.0.0.1:5063', '-brief', '-CAfile', str(stelle), '-verify_return_error'], input='',
                            capture_output=True, text=True, timeout=20)
        self.assertIn('Verification: OK', hs.stdout + hs.stderr)
        log = t / 'asterisk/log/messages.log'
        rx('channel originate Local/s@kfx-phone-in application Wait 20')
        deadline = time.time() + 30
        while time.time() < deadline and f'{t}/kienzlefon/ansagen/' not in (log.read_text() if log.exists() else ''):
            time.sleep(0.5)
        self.assertIn(f'{t}/kienzlefon/ansagen/', log.read_text(), 'Das Sprachmenü hat keine Ansage aus dem Modul angefordert.')
        self.assertNotIn('ERROR', ''.join(line for line in log.read_text().splitlines(True) if 'res_pjsip_outbound_registration' not in line
                                         and 'SSL_ERROR_ZERO_RETURN' not in line))   # Probe-Verbindung oben schließt ohne Anmeldung
        # Telefon mit zwei Geräten, keines angemeldet: der Ruf fällt auf PJSIP/201 zurück (Asterisk meldet das nicht erreichbare Gerät),
        # nie ein leeres Dial
        rx('channel originate Local/201@ph-durchwahl application Wait 1')
        deadline = time.time() + 15
        while time.time() < deadline and "Endpoint '201'" not in log.read_text():
            time.sleep(0.5)
        self.assertIn("Endpoint '201'", log.read_text())
        self.assertNotIn('requires an argument', log.read_text())
        rx('core stop now')


@unittest.skipUnless(ok(), 'Asterisk oder python3-cryptography fehlt (oder Port 5038 belegt)')
class Rufgruppen(unittest.TestCase):
    """Rufgruppen mit dem Steuerungsdienst von Kienzlefon: Er trägt die Telefone über AMI in die Warteschlange ein; ein Telefon
    lässt sich live abmelden; die Standards gelten nach jedem Neustart der Anlage."""

    def test_steuerung(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        env = {'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(t), 'PRAXISHERZ_PROGRAMM': str(MODUL), 'PRAXISHERZ_ASTERISK': '/bin/false', 'LANG': 'C.UTF-8'}
        cfg = {'leitungen': [{'id': 'l1', 'name': 'Test', 'anbieter': 'andere', 'benutzer': '4930123456', 'passwort': 'nurtest', 'domain': 'sip.example.invalid'}],
               'telefon': {'leitung_ein': 'l1', 'nummer_ein': '4930123456'}, 'netz': {'lokal': '192.0.2.0/24'},
               'nebenstellen': [{'nummer': n, 'name': f'Telefon {n}', 'passwort': 'A' * 24, 'warteschlange': True} for n in ('201', '202', '203')],
               'kienzlefon': {'aktiv': True, 'tts': 'piper', 'rufgruppen': True}}

        def anlage(aktion, eingabe=None):
            r = subprocess.run(['/usr/bin/python3', '-B', str(MODUL / 'lib/anlage.py'), aktion], input=json.dumps(eingabe or {}), capture_output=True, text=True, env=env)
            self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
            return json.loads(r.stdout)
        anlage('anwenden', cfg)
        etc = t / 'asterisk' / 'etc'
        self.assertIn('[kienzlefon-control]', (etc / 'manager_kienzlefon_control.conf').read_text())
        self.assertIn('Mitgliedschaft verwaltet durch Kienzlefon Control API', (etc / 'queues-kienzlefon.conf').read_text())
        self.assertEqual(oct((t / 'kienzlefon' / 'control-ami.json').stat().st_mode & 0o777), '0o600')
        # Vorrang-Warteschlange (Taste 9) klopft an, die normale nicht
        sonder = (etc / 'queues-kienzlefon.conf').read_text()
        self.assertIn('[kienzlefon-sonder]', sonder)
        self.assertIn('ringinuse=yes', sonder)
        self.assertNotIn('ringinuse=no', sonder)
        self.assertNotIn('ringinuse=yes', (etc / 'queues-kfx.conf').read_text())
        conf = str(etc / 'asterisk.conf')
        p = subprocess.Popen([ASTERISK, '-f', '-n', '-C', conf], env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        self.addCleanup(lambda: (p.poll() is None and p.send_signal(signal.SIGTERM), p.wait(10)))

        def rx(cmd):
            return subprocess.run([ASTERISK, '-C', conf, '-rx', cmd], capture_output=True, text=True, timeout=20).stdout
        for _ in range(40):
            time.sleep(0.5)
            if 'Asterisk' in rx('core show version'):
                break
        dienst = subprocess.Popen([str(MODUL / 'lib/kzf-bin/kienzlefon-control'), '--config', str(t / 'kienzlefon/kienzlefon.toml')], env=env,
                                  stdout=subprocess.DEVNULL, stderr=subprocess.PIPE, text=True)
        self.addCleanup(lambda: (dienst.poll() is None and dienst.terminate(), dienst.wait(10)))
        bestaetigt = t / 'kienzlefon' / 'control' / 'members-confirmed.json'
        for _ in range(60):
            time.sleep(0.5)
            if bestaetigt.exists():
                break
        self.assertTrue(bestaetigt.exists(), 'Der Steuerungsdienst hat die Rufgruppen nicht bestätigt.')
        queue = rx('queue show praxis')
        for n in ('201', '202', '203'):
            self.assertIn(f'PJSIP/{n}', queue)
        self.assertIn('ringinuse disabled', queue)                    # Normal klopft nicht an
        rot = rx('queue show kienzlefon-sonder')
        self.assertIn('PJSIP/', rot, rot)
        self.assertNotIn('ringinuse disabled', rot)                   # ROT (Taste 9) klingelt auch an besetzten Telefonen
        # Warteschlange an/ab (Meldung des Nutzers 14.12.2026): Die Mitglieder sind Local-Kanäle; Browser (Anrufe::mitglied) und Taste *40 treffen sie.
        php = ('require $argv[1] . "/src/bootstrap.php"; use PraxisherzTelefon\\{Ami, Anrufe}; $ami = Ami::verbinden(); $ort = Anrufe::mitglied($ami, "202");'
               ' $r = $ami->aktion("QueuePause", ["Interface" => (string)$ort, "Paused" => "true", "Reason" => "Praxisherz"]); echo $ort, "|", $r[0]["response"] ?? "";')
        r = subprocess.run(['php', '-r', php, str(MODUL)], capture_output=True, text=True, env=env, timeout=30)
        self.assertEqual(r.stdout, 'Local/202@kienzlefon-queue-member|Success', r.stderr)
        self.assertIn('paused:Praxisherz', next(z for z in rx('queue show praxis').splitlines() if 'Telefon 202' in z))
        # Die Pause bleibt: der Steuerungsdienst zählt pausierte Telefone als Mitglieder und schaltet weiter (Meldung des Nutzers 20.12.2026:
        # „Asterisk meldet abweichende Mitgliedschaften“, vorher hob der Dienst jede Pause wieder auf).
        time.sleep(5)
        self.assertIn('paused:Praxisherz', next(z for z in rx('queue show praxis').splitlines() if 'Telefon 202' in z), 'Steuerungsdienst hat die Pause aufgehoben')
        d = anlage('rufgruppen-lesen')
        self.assertTrue(d['bestaetigt'] and d['grund'] == '', d)
        anlage('rufgruppen-schalten', {'revision': d['revision'], 'gruppe': 'normal', 'nummer': '203', 'an': False})
        self.assertNotIn('PJSIP/203', rx('queue show praxis'))
        anlage('rufgruppen-schalten', {'revision': anlage('rufgruppen-lesen')['revision'], 'gruppe': 'normal', 'nummer': '203', 'an': True})
        self.assertIn('PJSIP/203', rx('queue show praxis'))
        self.assertIn('InUse', rx('core show hint *40202'), 'Lampe der Taste zeigt die Abmeldung nicht')
        taste = ('require $argv[1] . "/src/bootstrap.php"; use PraxisherzTelefon\\Ami; $o = Ami::verbinden()->aktion("Originate", ["Channel" => "Local/*40@kfx-phone-local",'
                 ' "Application" => "Wait", "Data" => "1", "CallerID" => "<202>", "Async" => "false", "Timeout" => "10000"]); echo $o[0]["response"] ?? "";')
        r = subprocess.run(['php', '-r', taste, str(MODUL)], capture_output=True, text=True, env=env, timeout=30)
        for _ in range(20):
            time.sleep(0.25)
            if 'paused' not in next(z for z in rx('queue show praxis').splitlines() if 'Telefon 202' in z):
                break
        self.assertNotIn('paused', next(z for z in rx('queue show praxis').splitlines() if 'Telefon 202' in z), 'Taste *40 hat 202 nicht wieder angemeldet: ' + r.stdout + r.stderr)
        d = anlage('rufgruppen-lesen')
        self.assertTrue(d['bereit'] and d['bestaetigt'])
        self.assertEqual([x['nummer'] for x in d['telefone']], ['201', '202', '203', '299'])   # 299 = rotes Telefon von Kienzlefon
        self.assertTrue(all(x['normal']['jetzt'] and x['normal']['standard'] for x in d['telefone'][:3]))
        anlage('rufgruppen-schalten', {'revision': d['revision'], 'gruppe': 'normal', 'nummer': '202', 'an': False})
        self.assertNotIn('PJSIP/202', rx('queue show praxis'))
        d = anlage('rufgruppen-lesen')
        self.assertFalse(d['telefone'][1]['normal']['jetzt'])
        self.assertTrue(d['telefone'][1]['normal']['standard'])               # Standard bleibt: nach dem Neustart klingelt 202 wieder
        # Mit „merken“ (Klick auf der Seite Rufgruppen) folgt der Standard: Die Wahl bleibt nach einem Neustart der Anlage.
        self.assertFalse(anlage('rufgruppen-schalten', {'revision': d['revision'], 'gruppe': 'normal', 'nummer': '202', 'an': True}).get('gemerkt'))
        d = anlage('rufgruppen-lesen')
        self.assertTrue(anlage('rufgruppen-schalten', {'revision': d['revision'], 'gruppe': 'normal', 'nummer': '202', 'an': False, 'merken': True})['gemerkt'])
        for _ in range(20):
            time.sleep(0.5)
            d = anlage('rufgruppen-lesen')
            if d['bestaetigt'] and not d['telefone'][1]['normal']['standard']:
                break
        self.assertFalse(d['telefone'][1]['normal']['standard'] or d['telefone'][1]['normal']['jetzt'])
        self.assertNotIn('PJSIP/202', rx('queue show praxis'))
        # Veralteter Stand der Seite (Meldung des Nutzers 20.12.2026): Der Klick ist eindeutig und gilt mit dem aktuellen Stand des Dienstes.
        self.assertTrue(anlage('rufgruppen-schalten', {'revision': 'r1:alt:1', 'gruppe': 'normal', 'nummer': '202', 'an': False})['ok'])
        self.assertNotIn('PJSIP/202', rx('queue show praxis'))
        d = anlage('rufgruppen-lesen')
        self.assertTrue(d['bestaetigt'] and d['grund'] == '', d)
        # Standard ändern: 203 klingelt nach Neustarts nicht mehr in Normal; der Dienst übernimmt das sofort.
        anlage('rufgruppen-speichern', {'stand': d['stand'], 'telefone': {'203': {'normal': {'standard': False, 'zugelassen': True, 'stufe': 2}}}})
        for _ in range(20):
            time.sleep(0.5)
            if 'PJSIP/203' not in rx('queue show praxis'):
                break
        self.assertNotIn('PJSIP/203', rx('queue show praxis'))
        self.assertIn('PJSIP/201', rx('queue show praxis'))
        d = anlage('rufgruppen-lesen')
        self.assertFalse(d['telefone'][2]['normal']['standard'])
        # Nacheinander (Rufgruppen → Klingeln): Wählplan lädt, Rufstufen werden 0, Rufversuch über die ganze Reihe.
        anlage('anwenden', {**cfg, 'kienzlefon': {**cfg['kienzlefon'], 'klingeln': {'art': 'nacheinander', 'reihe': [
            {'nummer': '202', 'sekunden': 10}, {'nummer': '201', 'sekunden': 15}, {'nummer': '203', 'sekunden': 5}]}}})
        rx('dialplan reload')
        rx('module reload app_queue.so')
        plan = rx('dialplan show ph-klingeln')
        self.assertIn("'202' =>", plan)
        self.assertIn('Gosub(ph-klingeln-fenster,s,1(0,10))', plan)
        self.assertIn('Wait(${warte})', rx('dialplan show ph-klingeln-fenster'))
        self.assertIn('Gosub(ph-klingeln,${EXTEN},1)', rx('dialplan show kienzlefon-queue-member'))
        self.assertTrue(all(x['normal']['stufe'] == 0 for x in anlage('rufgruppen-lesen')['telefone']))
        # Neu anwenden (z. B. nach einer Änderung der Anlage) behält die Rufgruppen.
        anlage('anwenden', cfg)
        self.assertFalse(anlage('rufgruppen-lesen')['telefone'][2]['normal']['standard'])
        # Neustart von Asterisk: die Warteschlange ist danach leer, der Dienst trägt die Standardtelefone wieder ein.
        rx('core restart now')
        for _ in range(60):
            time.sleep(0.5)
            if 'PJSIP/201' in rx('queue show praxis'):
                break
        queue = rx('queue show praxis')
        self.assertIn('PJSIP/201', queue)
        self.assertNotIn('PJSIP/203', queue)
        self.assertIsNone(dienst.poll(), 'Der Steuerungsdienst ist beim Neustart von Asterisk ausgestiegen.')
        rx('core stop now')


@unittest.skipUnless(ok(), 'Asterisk oder python3-cryptography fehlt (oder Port 5038 belegt)')
class Anrufe(unittest.TestCase):
    """Seite „Anrufe“: Der Zugang praxisherz-web liest den Live-Stand (ein Anrufer in der Warteschlange) und darf wählen."""

    def test_live_und_waehlen(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        env = {'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(t), 'PRAXISHERZ_PROGRAMM': str(MODUL), 'PRAXISHERZ_ASTERISK': '/bin/false', 'LANG': 'C.UTF-8'}
        cfg = {'leitungen': [{'id': 'l1', 'name': 'Test', 'anbieter': 'andere', 'benutzer': '4930123456', 'passwort': 'nurtest', 'domain': 'sip.example.invalid'}],
               'telefon': {'leitung_ein': 'l1', 'nummer_ein': '4930123456', 'leitung_aus': 'l1'}, 'netz': {'lokal': '192.0.2.0/24'},
               'nebenstellen': [{'nummer': n, 'name': f'Telefon {n}', 'passwort': 'A' * 24, 'warteschlange': True} for n in ('201', '202')]}
        r = subprocess.run(['/usr/bin/python3', '-B', str(MODUL / 'lib/anlage.py'), 'anwenden'], input=json.dumps(cfg), capture_output=True, text=True, env=env)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        conf = str(t / 'asterisk/etc/asterisk.conf')
        p = subprocess.Popen([ASTERISK, '-f', '-n', '-C', conf], env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        self.addCleanup(lambda: (p.poll() is None and p.send_signal(signal.SIGTERM), p.wait(10)))

        def rx(cmd):
            return subprocess.run([ASTERISK, '-C', conf, '-rx', cmd], capture_output=True, text=True, timeout=20).stdout
        for _ in range(40):
            time.sleep(0.5)
            if 'Asterisk' in rx('core show version'):
                break
        rx('channel originate Local/s@kfx-phone-in application Wait 30')
        php = ('require $argv[1] . "/src/bootstrap.php"; use PraxisherzTelefon\\{Anlage, Anrufe, Ami};'
               ' $cfg = ["nebenstellen" => [["nummer" => "201", "name" => "Empfang"], ["nummer" => "202", "name" => "Labor"]]];'
               ' for ($i = 0; $i < 20; $i++) { $s = Anrufe::stand($cfg); if ($s["warteschlange"]) break; usleep(500000); }'
               ' $o = Ami::verbinden()->aktion("Originate", ["Channel" => "PJSIP/201", "Context" => "kfx-phone-local", "Exten" => "202", "Priority" => 1, "Async" => "true"]);'
               ' $g = Ami::verbinden()->aktion("DeviceStateList");'
               ' echo json_encode(["stand" => $s, "originate" => $o[0]["response"] ?? "", "geraete" => $g]);')
        r = subprocess.run(['php', '-r', php, str(MODUL)], capture_output=True, text=True, env=env, timeout=60)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        d = json.loads(r.stdout)
        self.assertTrue(d['stand']['laeuft'], d)
        self.assertEqual(len(d['stand']['warteschlange']), 1, d)
        self.assertEqual([x['art'] for x in d['stand']['telefone']], ['aus', 'aus'])      # Telefone nicht angemeldet
        self.assertEqual(d['originate'], 'Success')
        # DeviceStateList braucht res_manager_devicestate (fehlte: jedes Telefon stand auf „nicht angemeldet“, auch registrierte).
        self.assertEqual(d['geraete'][0].get('response'), 'Success', d['geraete'])
        self.assertIn('PJSIP/201', [x.get('device') for x in d['geraete']])
        self.assertIn('praxisherz-web', rx('manager show user praxisherz-web'))
        # Leiste: gleiche Zahl der Wartenden wie die genaue Auskunft; danach steht die Anlage, und beide sagen es.
        rx('dialplan add extension s,1,Answer, into ph-warten')
        rx('dialplan add extension s,2,Wait,300 into ph-warten')
        for _ in range(2):
            rx('channel originate Local/s@ph-warten application Queue praxis')
        (t / 'schluessel').mkdir()
        (t / 'schluessel/telefon.key').write_text('c' * 64)
        php = ('require $argv[2]; require $argv[1] . "/src/bootstrap.php"; use PraxisherzTelefon\\{Anlage, Anrufe};'
               ' $k = new PraxisherzModul("telefon", $_SERVER, $argv[3], $argv[3] . "/schluessel");'
               ' for ($i = 0; $i < 40; $i++) { $ein = Anlage::status(0); Anrufe::standVergessen(); $l = Anrufe::leiste($k, Anlage::laden());'
               '   $aus = Anlage::status(0); if ($ein === $aus && ($argv[4] === "steht" ? !$l["laeuft"] : ($l["wartend"] ?? 0) > 1)) break; usleep(250000); }'
               ' echo json_encode([$l["laeuft"], $l["wartend"] ?? null, $aus["laeuft"], $aus["wartend"] ?? null]);')

        def leiste(was):
            r = subprocess.run(['php', '-r', php, str(MODUL), str(MODUL.parent.parent / 'core/php/modul/Praxisherz.php'), str(t), was], capture_output=True, text=True,
                               env={**env, 'PRAXISHERZ_ASTERISK': ASTERISK}, timeout=120)
            self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
            return json.loads(r.stdout)
        zahl = leiste('laeuft')
        self.assertGreaterEqual(zahl[1], 2, zahl)
        self.assertEqual(zahl[:2], zahl[2:])
        rx('core stop now')
        p.wait(30)
        self.assertEqual(leiste('steht'), [False, None, False, None])

    def test_fenster_am_pc(self):
        """Ein Anruf kommt in die Warteschlange: Klingelt ein (nachgestelltes) Tischtelefon, liegt der Hinweis für den Agent des PCs da – lesbar für die Basis,
        auch bei unbekannter Nummer; nach dem Auflegen ist er weg. Ohne Sprachmenü und mit Rufgruppen (Mitglieder sind dann Local-Kanäle)."""
        for rufgruppen in (False, True):
            with self.subTest(rufgruppen=rufgruppen):
                self.fenster(rufgruppen)

    def fenster(self, rufgruppen):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        platz = t / 'arbeitsplatz'
        platz.mkdir()
        (platz / 'pc-telefon.json').write_text(json.dumps({'format': 1, 'telefone': {'pc-empfang': '201'}}))
        env = {'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(t), 'PRAXISHERZ_PROGRAMM': str(MODUL), 'PRAXISHERZ_ASTERISK': '/bin/false', 'LANG': 'C.UTF-8',
               'PRAXISHERZ_ARBEITSPLATZ_ORDNER': str(platz)}
        cfg = {'leitungen': [{'id': 'l1', 'name': 'Test', 'anbieter': 'andere', 'benutzer': '4930123456', 'passwort': 'nurtest', 'domain': 'sip.example.invalid'}],
               'telefon': {'leitung_ein': 'l1', 'nummer_ein': '4930123456'}, 'netz': {'lokal': '127.0.0.0/8'},
               'nebenstellen': [{'nummer': '201', 'name': 'Empfang', 'passwort': 'A' * 24, 'warteschlange': True}],
               **({'kienzlefon': {'aktiv': True, 'tts': 'piper', 'rufgruppen': True}} if rufgruppen else {})}
        (t / 'anlage.json').write_text(json.dumps({'nebenstellen': [{'nummer': '201', 'name': 'Empfang'}]}))
        r = subprocess.run(['/usr/bin/python3', '-B', str(MODUL / 'lib/anlage.py'), 'anwenden'], input=json.dumps(cfg), capture_output=True, text=True, env=env)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        with open(t / 'asterisk/etc/extensions.conf', 'a', encoding='utf-8') as f:
            f.write('\n[ph-probe]\nexten => anrufer,1,Set(CALLERID(num)=0309999999)\n same => n,Answer()\n'
                    + ''.join(f' same => n,Set(__{n}={w})\n' for n, w in (('KF_QUEUE_NAME', 'praxis'), ('KF_QUEUE_CALLER', '${CHANNEL}'), ('KF_QUEUE_ENTERED', '${EPOCH}'),
                                                                          ('KF_QUEUE_RING', '30'), ('KF_QUEUE_RETRY', '1')))      # wie queue_dispatch.enter
                    + ' same => n,Queue(praxis)\n')
        conf = str(t / 'asterisk/etc/asterisk.conf')
        laufend = []

        def starten(*befehl, **mehr):
            laufend.append(subprocess.Popen(befehl, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, **mehr))

        def rx(cmd):
            return subprocess.run([ASTERISK, '-C', conf, '-rx', cmd], capture_output=True, text=True, timeout=20).stdout

        def bis(was, zeit=20.0):
            ende = time.monotonic() + zeit
            while time.monotonic() < ende:
                if was():
                    return True
                time.sleep(0.2)
            return False
        telefon = None
        try:
            starten(ASTERISK, '-f', '-n', '-C', conf)
            self.assertTrue(bis(lambda: 'Asterisk' in rx('core show version')))
            if rufgruppen:
                starten(str(MODUL / 'lib/kzf-bin/kienzlefon-control'), '--config', str(t / 'kienzlefon/kienzlefon.toml'))
            self.assertTrue(bis(lambda: 'PJSIP/201' in rx('queue show praxis'), 40), 'Telefon nicht in der Warteschlange')
            telefon = Telefon('201', 'A' * 24)
            starten('/usr/bin/python3', '-B', str(MODUL / 'lib/telefon-ereignisse'), umask=0o077)       # wie der Dienst
            self.assertTrue(bis(lambda: 'praxisherz-erei' in rx('manager show connected')))
            rx('channel originate Local/anrufer@ph-probe application Wait 60')
            datei = platz / 'pc-empfang.json'
            self.assertTrue(bis(datei.exists), 'kein Hinweis für den PC: ' + rx('core show channels verbose') + rx('queue show praxis'))
            d = json.loads(datei.read_text())
            self.assertEqual((d['nummer'], d['patienten'], d['telefon']), ('0309999999', [], {'lage': 'klingelt', 'annehmen': False}))
            self.assertEqual(datei.stat().st_mode & 0o777, 0o640)
            self.assertEqual(telefon.stand(), ['klingelt'])
            rx('channel request hangup all')
            self.assertTrue(bis(lambda: not datei.exists()), 'Hinweis bleibt nach dem Auflegen')
            # Selbst gewählt: Die Anlage ruft zuerst das eigene Telefon an – kein Anruf von außen, kein Fenster
            rx('channel originate PJSIP/201 application Wait 10')
            self.assertTrue(bis(lambda: telefon.stand() == ['klingelt']))
            time.sleep(1)
            self.assertFalse(datei.exists(), 'Fenster beim eigenen Wählen')
            rx('channel request hangup all')
        finally:
            if telefon:
                telefon.zu()
            for p in reversed(laufend):
                p.terminate()
                p.wait(10)


@unittest.skipUnless(ok(), 'Asterisk oder python3-cryptography fehlt (oder Port 5038 belegt)')
class T2med(unittest.TestCase):
    """Anrufername aus dem Telefonverzeichnis (lib/anrufername.agi) und Anrufstatistik (lib/telefon-ereignisse) mit echtem Asterisk.
    Erfundener Patient Max Mustermann, 030 1234567."""

    def test_anrufername_und_statistik(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        env = {'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(t), 'PRAXISHERZ_PROGRAMM': str(MODUL), 'PRAXISHERZ_ASTERISK': '/bin/false', 'LANG': 'C.UTF-8'}
        cfg = {'leitungen': [{'id': 'l1', 'name': 'Test', 'anbieter': 'andere', 'benutzer': '4930123456', 'passwort': 'nurtest', 'domain': 'sip.example.invalid'}],
               'telefon': {'leitung_ein': 'l1', 'nummer_ein': '4930123456'}, 'netz': {'lokal': '192.0.2.0/24'},
               'nebenstellen': [{'nummer': '201', 'name': 'Empfang', 'passwort': 'A' * 24, 'warteschlange': True}], 'kienzlefon': {'aktiv': True, 'tts': 'piper'}}
        r = subprocess.run(['/usr/bin/python3', '-B', str(MODUL / 'lib/anlage.py'), 'anwenden'], input=json.dumps(cfg), capture_output=True, text=True, env=env)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        # Patient im Verzeichnis der Basis (Praxis → Patienten); Anrufername und Ereignisdienst lesen es über PRAXISHERZ_PATIENTEN_ORDNER.
        env['PRAXISHERZ_PATIENTEN_ORDNER'] = str(t / 'zentral')
        php = ('require $argv[1] . "/core/php/Verzeichnis.php"; $v = Praxisherz\\Core\\Verzeichnis::class; $v::$ordner = $argv[2]; $v::$nurLesen = false;'
               ' $v::speichern(0, ["vorname" => "Max", "nachname" => "Mustermann", "geburt" => "01.01.1970", "nummer" => "4711", "tel" => ["030 1234567"]], "patient");'
               ' echo "ok";')
        r = subprocess.run(['php', '-r', php, str(MODUL.parents[1]), str(t / 'zentral')], capture_output=True, text=True, env=env, timeout=30)
        self.assertEqual(r.stdout, 'ok', r.stderr)
        conf = str(t / 'asterisk/etc/asterisk.conf')
        p = subprocess.Popen([ASTERISK, '-f', '-n', '-C', conf], env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        self.addCleanup(lambda: (p.poll() is None and p.send_signal(signal.SIGTERM), p.wait(10)))

        def rx(cmd):
            return subprocess.run([ASTERISK, '-C', conf, '-rx', cmd], capture_output=True, text=True, timeout=20).stdout
        for _ in range(40):
            time.sleep(0.5)
            if 'Asterisk' in rx('core show version'):
                break
        ev = subprocess.Popen(['/usr/bin/python3', '-B', str(MODUL / 'lib/telefon-ereignisse')], env=env, stdout=subprocess.DEVNULL, stderr=subprocess.PIPE, text=True)
        self.addCleanup(lambda: (ev.poll() is None and ev.terminate(), ev.wait(10)))
        time.sleep(1.5)
        # Anruf von 030 1234567 in den Praxiseingang (AMI Originate mit Absendernummer)
        php = ('require $argv[1] . "/src/bootstrap.php"; use PraxisherzTelefon\\Ami;'
               ' $o = Ami::verbinden()->aktion("Originate", ["Channel" => "Local/s@kfx-phone-in", "Application" => "Wait", "Data" => "20", '
               '"CallerID" => "<0301234567>", "Async" => "true"]);'
               ' echo $o[0]["response"] ?? "";')
        r = subprocess.run(['php', '-r', php, str(MODUL)], capture_output=True, text=True, env=env, timeout=30)
        self.assertEqual(r.stdout, 'Success', r.stderr)
        name = ''
        for _ in range(30):
            time.sleep(0.5)
            kanaele = [z.split('!')[0] for z in rx('core show channels concise').splitlines() if z.startswith('Local/s@kfx-phone-in') and z.split('!')[0].endswith(';2')]
            if kanaele:
                name = rx(f'core show channel {kanaele[0]}')
                if 'Mustermann, Max' in name:
                    break
        self.assertIn('Mustermann, Max', name, 'Anrufername nicht gesetzt')
        db = t / 'statistik' / 'statistik.sqlite'
        zeilen = []
        for _ in range(20):
            time.sleep(0.5)
            if db.exists():
                import sqlite3
                con = sqlite3.connect(db)
                zeilen = con.execute('SELECT id, tag FROM anrufe').fetchall()
                con.close()
                if zeilen:
                    break
        self.assertEqual(len(zeilen), 1, 'Statistik hat den Anruf nicht erfasst')
        self.assertRegex(zeilen[0][0], r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-8[0-9a-f]{3}-[0-9a-f]{12}$')
        roh = db.read_bytes()
        self.assertNotIn(b'1234567', roh, 'Nummer in der Statistik gespeichert')
        # Warteschlange an/ab: Abmeldung mit dem Grund „Praxisherz“ wird gemerkt; ein fremdes Anmelden (Wechsel der Rufgruppe) nimmt der Dienst zurück.
        def pausiert():
            return '(paused' in rx('queue show praxis')
        # Mit Sprachmenü trägt der Steuerungsdienst die Telefone als Local-Kanal ein (Gerät PJSIP/201); nur mit dieser Schnittstelle greift die Pause.
        lokal = 'Local/201@kienzlefon-queue-member'
        rx(f'queue add member {lokal} to praxis state_interface PJSIP/201')
        self.assertIn('Unable', rx('queue pause member PJSIP/201 queue praxis reason Praxisherz'))
        rx(f'queue pause member {lokal} queue praxis reason Praxisherz')
        merk = t / 'warteschlange-ab.json'
        for _ in range(20):
            time.sleep(0.25)
            if merk.exists():
                break
        self.assertEqual(json.loads(merk.read_text()), ['201'], 'Abmeldung nicht gemerkt')
        self.assertIn('InUse', rx('core show hint *40201'), 'Lampe der Taste zeigt die Abmeldung nicht')
        rx(f'queue unpause member {lokal} queue praxis')
        for _ in range(20):
            time.sleep(0.25)
            if pausiert():
                break
        self.assertTrue(pausiert(), 'Telefon nach fremdem Anmelden nicht wieder abgemeldet')
        rx(f'queue unpause member {lokal} queue praxis reason Praxisherz')
        for _ in range(20):
            time.sleep(0.25)
            if json.loads(merk.read_text()) == []:
                break
        self.assertEqual(json.loads(merk.read_text()), [])
        self.assertFalse(pausiert(), 'Anmelden durch die Person bleibt')
        # Weitere Tasten: Lampe für „Bitte nicht stören“ ist da, Parken und Heranholen sind geladen
        self.assertIn('*41201', rx('core show hints'))
        self.assertIn('Running', rx('module show like res_parking'))
        self.assertIn('Running', rx('module show like app_directed_pickup'))
        rx('core stop now')


if __name__ == '__main__':
    unittest.main()
