"""Rückruf aus der Warteschlange (lib/kzf_rueckruf.py): Einstellung und Nummernregeln, dann mit echtem Asterisk über Local-Kanäle:
Angebot erst nach der Zeit und nur mit wählbarer Nummer, der Platz bleibt, die Taste legt genau einen Eintrag an, gleichzeitiges Abheben.
Leitungen zeigen auf sip.example.invalid, Nummern sind erfunden. Die Zeiten sind im Test verkürzt (Minuten → Sekunden)."""
import base64
import json
import re
import shutil
import signal
import socket
import sqlite3
import subprocess
import sys
import tempfile
import time
import unittest
from pathlib import Path

MODUL = Path(__file__).resolve().parent.parent
ASTERISK = '/usr/sbin/asterisk'
sys.path.insert(0, str(MODUL / 'lib'))
import kzf_rueckruf as rr  # noqa: E402

CFG = {'leitungen': [{'id': 'l1', 'name': 'Test', 'anbieter': 'andere', 'benutzer': '4930123456', 'passwort': 'nurtest', 'domain': 'sip.example.invalid'}],
       'telefon': {'leitung_ein': 'l1', 'nummer_ein': '4930123456'}, 'netz': {'lokal': '192.0.2.0/24'},
       'nebenstellen': [{'nummer': '201', 'name': 'Empfang', 'passwort': 'A' * 24}, {'nummer': '202', 'name': 'Labor', 'passwort': 'B' * 24}],
       'warteschlange': {'max_wartend': 9, 'rueckruf': {'an': True, 'minuten': 1}}, 'kienzlefon': {'aktiv': True, 'tts': 'piper'}}


def ok() -> bool:
    if not Path(ASTERISK).exists():
        return False
    with socket.socket() as s:
        if s.connect_ex(('127.0.0.1', 5038)) == 0:
            return False
    return subprocess.run(['/usr/bin/python3', '-c', 'import cryptography'], capture_output=True).returncode == 0


def umgebung(t: Path) -> dict:
    return {'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(t), 'PRAXISHERZ_PROGRAMM': str(MODUL), 'PRAXISHERZ_ASTERISK': '/bin/false', 'LANG': 'C.UTF-8'}


def anwenden(t: Path, cfg: dict) -> subprocess.CompletedProcess:
    return subprocess.run(['/usr/bin/python3', '-B', str(MODUL / 'lib/anlage.py'), 'anwenden'], input=json.dumps(cfg), capture_output=True, text=True, env=umgebung(t))


class Einstellung(unittest.TestCase):
    def test_pruefen(self):
        self.assertEqual(rr.pruefen(None), {'an': False, 'minuten': 2, 'texte': {}})
        texte = {'angebot': 'Rückruf: {taste}.', 'zusage': rr.TEXTE['zusage'][1]}
        self.assertEqual(rr.pruefen({'an': True, 'minuten': '15', 'texte': texte})['texte'], {'angebot': 'Rückruf: {taste}.'})
        for falsch in ({'minuten': 16}, {'minuten': -1}, {'minuten': 'x'}, {'texte': {'angebot': 'ohne Ziffer'}}, {'texte': {'zusage': 'x' * 301}}):
            with self.assertRaises(rr.Fehler):
                rr.pruefen(falsch)
        self.assertIn('Drücken Sie die 5', rr.ansagen(rr.pruefen(None))['angebot'])
        self.assertNotIn('heute', ' '.join(t for _, t in rr.TEXTE.values()))

    @unittest.skipUnless(shutil.which('php'), 'php fehlt')
    def test_texte_wie_php(self):
        code = "require 'src/Anlage.php'; echo json_encode([PraxisherzTelefon\\Anlage::RUECKRUF_TEXTE, PraxisherzTelefon\\Anlage::RUECKRUF_MINUTEN]);"
        texte, minuten = json.loads(subprocess.run(['php', '-r', code], cwd=MODUL, capture_output=True, text=True, check=True).stdout)
        self.assertEqual({k: v[1] for k, v in texte.items()}, {k: v[1] for k, v in rr.TEXTE.items()})
        self.assertEqual(tuple(minuten), rr.MINUTEN)

    def test_rufversuch_geht_auf(self):
        for minuten, sekunden, soll in ((2, 120, 120), (1, 120, 60), (3, 120, 90), (5, 120, 100), (2, 600, 120), (2, 10, 10), (15, 600, 450)):
            self.assertEqual(rr.rufversuch({'warteschlange': {'rueckruf': {'minuten': minuten}}}, sekunden), soll)

    def test_nummern(self):
        def darf(nummer, **tel):
            return all(bool(re.search(m, nummer)) is soll for m, soll in rr.nummer_regeln({'telefon': tel}, '030123456'))
        for gut in ('01701234567', '+491701234567', '00491701234567', '4930555123', '030555123'):
            self.assertTrue(darf(gut), gut)
        for schlecht in ('', '201', 'anonymous', '110', '0900123456', '+49900123456', '0137123456', '11833',
                         '019412345', '030123456', '+4930123456', '+43155512345', '0043155512345'):
            self.assertFalse(darf(schlecht), schlecht)
        self.assertTrue(darf('+43155512345', ausland=True))
        self.assertTrue(darf('0900123456', sonderrufnummern=True))
        self.assertFalse(darf('+49900123456', ausland=True))

    def test_aus_aendert_nichts(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        for cfg in ({**CFG, 'warteschlange': {}}, {**CFG, 'kienzlefon': {'aktiv': False}}):
            self.assertEqual(anwenden(t, cfg).returncode, 0)
            text = ''.join(f.read_text() for f in (t / 'asterisk/etc').glob('*.conf') if f.name.startswith(('ext', 'queue')))
            self.assertNotIn('rueckruf', text)
            self.assertIn('timeout=120', text)

    def test_nur_die_warteschlange_der_praxis(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        self.assertEqual(anwenden(t, {**CFG, 'klingelton': {'normal': 'Ringer2'}}).returncode, 0)
        etc = t / 'asterisk/etc'
        self.assertNotIn('periodic-announce', (etc / 'queues-kienzlefon.conf').read_text())
        zeilen = ''.join((etc / f'extensions-{n}.conf').read_text() for n in ('kfx-telefonie', 'kienzlefon')).splitlines()
        for i, z in enumerate(zeilen):
            if z.startswith(' same => n,Queue(') and 'QUEUE_PRIO=1000' not in zeilen[i - 1]:
                self.assertEqual('Gosub(ph-rueckruf,s,1)' in zeilen[i - 1], z.startswith(' same => n,Queue(praxis'), z)


class Ami:
    def __init__(self, zugang: Path, ereignisse: str):
        z = json.loads(zugang.read_text())
        self.s = socket.create_connection(('127.0.0.1', 5038), 10)
        self.puffer, self.alle = b'', []
        self.s.sendall(f"Action: Login\r\nUsername: {z['user']}\r\nSecret: {z['secret']}\r\nEvents: {ereignisse}\r\n\r\n".encode())

    def senden(self, *aktionen: dict) -> None:
        self.s.sendall(''.join(''.join(f'{k}: {v}\r\n' for k, v in a.items()) + '\r\n' for a in aktionen).encode())

    def lesen(self, sekunden: float) -> list[dict]:
        ende = time.time() + sekunden
        while (rest := ende - time.time()) > 0:
            self.s.settimeout(rest)
            try:
                teil = self.s.recv(65536)
            except TimeoutError:
                break
            if not teil:
                break
            self.puffer += teil
            while b'\r\n\r\n' in self.puffer:
                roh, self.puffer = self.puffer.split(b'\r\n\r\n', 1)
                self.alle.append({k.strip().lower(): v.strip() for z in roh.decode('utf-8', 'replace').split('\r\n') for k, sep, v in [z.partition(':')] if sep})
        return self.alle


@unittest.skipUnless(ok(), 'Asterisk oder python3-cryptography fehlt (oder Port 5038 belegt)')
class EchteAnlage(unittest.TestCase):
    FREI = 4        # Sekunden bis zum Angebot im Test

    @classmethod
    def setUpClass(cls):
        cls.t = t = Path(tempfile.mkdtemp())
        cls.addClassCleanup(shutil.rmtree, t, True)
        r = anwenden(t, CFG)
        assert r.returncode == 0, r.stdout + r.stderr
        kzf, etc = t / 'kienzlefon', t / 'asterisk/etc'
        cls.pem = kzf / 'telepraxis-public.pem'
        subprocess.run(['openssl', 'genrsa', '-out', str(t / 'geheim.pem'), '2048'], check=True, capture_output=True)
        subprocess.run(['openssl', 'rsa', '-in', str(t / 'geheim.pem'), '-pubout', '-out', str(cls.pem)], check=True, capture_output=True)
        for name in rr.TEXTE:       # erfundener Ton (Stille), 1 Sekunde
            f = rr.datei(kzf, name).with_suffix('.ulaw')
            f.parent.mkdir(parents=True, exist_ok=True)
            f.write_bytes(b'\xff' * 8000)

        def ersetzen(datei: str, *paare):
            text = (etc / datei).read_text()
            for alt, neu in paare:
                assert alt in text, (datei, alt)
                text = text.replace(alt, neu)
            (etc / datei).write_text(text)
        ersetzen('queues-kfx.conf', ('periodic-announce-frequency=60', f'periodic-announce-frequency={cls.FREI}'), ('timeout=60', 'timeout=30'),
                 (',PJSIP/201,no\n; kienz', ',Custom:t201,no\n; kienz'), (',PJSIP/202,no\n; kienz', ',Custom:t202,no\n; kienz'))
        ersetzen('extensions-kfx-telefonie.conf', ('$[${EPOCH}+59]', f'$[${{EPOCH}}+{cls.FREI - 1}]'))
        # Telefone sind Local-Kanäle, ihre Lampe geht mit wie bei echten (ohne Wechsel hält app_queue ein Telefon nach einem Auflegen für vergeben).
        # Sie klingeln (KLINGELN=1), bis der Test sie abheben lässt, oder sind besetzt.
        ersetzen('extensions-kienzlefon.conf', ('Dial(PJSIP/${EXTEN},', 'Dial(Local/${EXTEN}@ph-test-telefon/n,'))
        with (etc / 'extensions-kienzlefon.conf').open('a') as f:
            f.write('\n[ph-test-telefon]\nexten => _2XX,1,GotoIf($["${GLOBAL(KLINGELN)}"="1" & "${EXTEN}"="201"]?:weg)\n'
                    ' same => n,Set(DEVICE_STATE(Custom:t${EXTEN})=RINGING)\n same => n,Ringing()\n same => n,Wait(60)\n'
                    ' same => n(weg),Hangup(17)\nexten => abheben,1,Answer()\n same => n,Set(DEVICE_STATE(Custom:t201)=INUSE)\n same => n,Wait(60)\n'
                    'exten => h,1,Set(DEVICE_STATE(Custom:t201)=NOT_INUSE)\n'
                    '[ph-test-ein]\nexten => mit,1,Goto(kfx-phone-queue,s,1)\nexten => ohne,1,Set(CALLERID(num-pres)=prohib)\n same => n,Goto(kfx-phone-queue,s,1)\n'
                    '[ph-test-anrufer]\nexten => _X,1,Wait(${EXTEN})\n same => n,SendDTMF(${TASTEN})\n same => n,Wait(90)\n'
                    'exten => warten,1,Wait(90)\nexten => taste,1,SendDTMF(5)\n same => n,Wait(90)\n')
        ersetzen('logger.conf', ('dateformat=%F %T', 'dateformat=%s.%3q'))      # Zeiten auf Tausendstel genau (protokollzeit)
        with (etc / 'logger.conf').open('a') as f:
            f.write('voll.log => verbose\n')
        env = umgebung(t)
        p = subprocess.Popen([ASTERISK, '-f', '-n', '-vvvv', '-C', str(etc / 'asterisk.conf')], env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        cls.addClassCleanup(lambda: (p.poll() is None and p.send_signal(signal.SIGTERM), p.wait(15)))
        for _ in range(40):
            time.sleep(0.5)
            if 'Asterisk' in cls.rx('core show version'):
                break
        d = subprocess.Popen(['/usr/bin/python3', '-B', str(MODUL / 'lib/telefon-ereignisse')], env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        cls.addClassCleanup(lambda: (d.poll() is None and d.terminate(), d.wait(10)))
        time.sleep(1)

    @classmethod
    def rx(cls, cmd: str) -> str:
        return subprocess.run([ASTERISK, '-C', str(cls.t / 'asterisk/etc/asterisk.conf'), '-rx', cmd], capture_output=True, text=True, timeout=20).stdout

    def setUp(self):
        self.rx('channel request hangup all')
        self.rx('dialplan set global KLINGELN 0')
        for _ in range(40):
            if '0 active channels' in self.rx('core show channels'):
                break
            time.sleep(0.25)
        self.ami = Ami(self.t / 'ami-web.json', 'off')
        self.ohr = Ami(self.t / 'ami-ereignisse.json', 'user,agent,call')
        self.ohr.lesen(0.2)
        self.log = self.t / 'asterisk/log/voll.log'
        self.ab = self.log.stat().st_size
        shutil.rmtree(self.t / 'anrufliste', True)

    def tearDown(self):
        self.ami.s.close()
        self.ohr.s.close()

    def anruf(self, nummer: str, exten: str = 'warten', tasten: str = '5', weg: str = 'mit') -> str:
        """Anrufer von außen: die eine Hälfte des Local-Kanals drückt Tasten, die andere wartet. Rückgabe: Kanal in der Warteschlange."""
        vorher = len(self.ohr.alle)
        self.ami.senden({'Action': 'Originate', 'Channel': f'Local/{weg}@ph-test-ein/n', 'Context': 'ph-test-anrufer', 'Exten': exten, 'Priority': 1,
                         'CallerID': f'<{nummer}>', 'Variable': f'TASTEN={tasten}', 'Async': 'true', 'Timeout': 20000})
        for _ in range(60):
            for e in self.ohr.lesen(0.1)[vorher:]:
                if e.get('event') == 'QueueCallerJoin':
                    return e['channel']
        self.fail('Anruf nicht in der Warteschlange')

    def wartende(self) -> list[str]:
        return re.findall(r'^\s+\d+\. (\S+) \(wait', self.rx('queue show praxis'), re.M)

    def protokoll(self) -> str:
        with self.log.open(encoding='utf-8', errors='replace') as f:
            f.seek(self.ab)
            return f.read()

    def gespielt(self, kanal: str, name: str) -> list[str]:
        return re.findall(rf"<{re.escape(kanal)}> Playing '[^']*{name}[^']*' \(language '([^']*)'\)", self.protokoll())

    def protokollzeit(self, muster: str) -> float:
        """Zeit (Sekunden mit Tausendsteln) der ersten passenden Zeile im Protokoll der Anlage."""
        m = re.search(rf'^\[([\d.]+)\][^\n]*{muster}', self.protokoll(), re.M)
        self.assertIsNotNone(m, muster)
        return float(m[1])

    def eintraege(self) -> list[dict]:
        from cryptography.hazmat.primitives import hashes, serialization
        from cryptography.hazmat.primitives.asymmetric import padding
        from cryptography.hazmat.primitives.ciphers.aead import AESGCM
        geheim = serialization.load_pem_private_key((self.t / 'geheim.pem').read_bytes(), None)
        out = []
        for f in sorted((self.t / 'anrufliste').glob('*')) if (self.t / 'anrufliste').is_dir() else []:
            d = {k: base64.b64decode(v) if k in ('ek', 'iv', 'ct', 'tag') else v for k, v in json.loads(f.read_text()).items()}
            key = geheim.decrypt(d['ek'], padding.OAEP(mgf=padding.MGF1(hashes.SHA1()), algorithm=hashes.SHA1(), label=None))
            out.append(json.loads(AESGCM(key).decrypt(d['iv'], d['ct'] + d['tag'], b'praxisherz-vorgang-v2')))
        return out

    def ergebnisse(self) -> list[str]:
        con = sqlite3.connect(self.t / 'statistik/statistik.sqlite')
        try:
            return [x for x, in con.execute('SELECT ergebnis FROM warten ORDER BY rowid')]
        finally:
            con.close()

    def test_angebot_erst_nach_der_zeit_nur_mit_nummer_platz_bleibt(self):
        beginn = time.time()
        a = self.anruf('01701234567', '1', '5')          # drückt nach 1 Sekunde: noch kein Angebot, zählt nicht
        ohne = self.anruf('01707654321', '7', '5', 'ohne')      # Nummer unterdrückt: hört nichts, Taste zählt nie
        gesperrt = self.anruf('0900123456', '7', '5')
        andere = self.anruf('0305550100', '7', '1')      # hat das Angebot gehört, drückt eine andere Taste
        reihe = [a, ohne, gesperrt, andere]
        self.assertEqual(self.wartende(), reihe)
        self.assertEqual(self.eintraege(), [])
        self.ohr.lesen(max(12 - (time.time() - beginn), 8.5))       # auf einem langsamen Rechner ab dem letzten Anrufer gerechnet
        # Zeiten aus dem Protokoll der Anlage, nicht vom Test aus gemessen (der ist unter Last selbst zu spät dran)
        dauer = self.protokollzeit(rf"<{re.escape(a)}> Playing '[^']*angebot") - self.protokollzeit(rf'Executing [^\n]* Queue\("{re.escape(a)}"')
        self.assertGreaterEqual(dauer, self.FREI - 1.5, 'Angebot zu früh')
        self.assertGreaterEqual(len(self.gespielt(a, 'angebot')), 2, 'Angebot kommt nach der Zeit und wiederholt sich')
        self.assertEqual(set(self.gespielt(a, 'angebot')), {'de_kienzlefon_rr'})
        self.assertGreaterEqual(len(self.gespielt(andere, 'angebot')), 1)
        self.assertEqual(self.gespielt(ohne, 'angebot') + self.gespielt(gesperrt, 'angebot'), [], 'Angebot ohne wählbare Nummer')
        self.assertEqual(self.wartende(), reihe, 'Platz verloren')
        self.assertEqual(self.eintraege(), [])
        # alle vier haben gedrückt (die Ziffern kamen an) – trotzdem ist niemand aus der Warteschlange gefallen
        self.assertEqual([e for e in self.ohr.alle if e.get('event') in ('QueueCallerLeave', 'QueueCallerAbandon')], [])

    def ereignis(self, name: str, ab: int, sekunden: float) -> float | None:
        """Sekunden bis zum Ereignis (ab Stelle $ab der Liste), None = kam nicht."""
        beginn = time.time()
        while time.time() < beginn + sekunden:
            if any(e.get('event') == name for e in self.ohr.lesen(0.05)[ab:]):
                return time.time() - beginn
        return None

    def test_freies_telefon_klingelt_sofort(self):
        """Der Platz wird erst angesagt, wenn wirklich gewartet wird: Ist ein Telefon frei, klingelt es ohne Ansage davor."""
        def platz(k: str) -> list[str]:
            return re.findall(rf'Told {re.escape(k)} in praxis their queue position \(which was (\d+)\)', self.protokoll())
        self.rx('dialplan set global KLINGELN 1')
        a = self.anruf('01701234567')
        self.assertIsNotNone(self.ereignis('AgentCalled', 0, 2.5), 'klingelt nicht sofort')
        self.ohr.lesen(1)
        self.assertEqual(platz(a), [], 'Ansage trotz freiem Telefon')
        self.rx('channel request hangup all')
        self.ohr.lesen(1)
        # alle besetzt: beide Wartenden hören gleich ihren Platz, und sobald ein Telefon frei wird, klingelt es dort
        for n in ('201', '202'):
            self.rx(f'devstate change Custom:t{n} INUSE')
        try:
            self.ohr.lesen(0.5)
            ab = len(self.ohr.alle)
            b, c = self.anruf('01701112223'), self.anruf('01701112224')
            self.ohr.lesen(2)
            self.assertEqual((platz(b), platz(c)), (['1'], ['2']), 'ohne freies Telefon wird der Platz angesagt')
            self.assertFalse(any(e.get('event') == 'AgentCalled' for e in self.ohr.alle[ab:]))
            self.assertEqual(self.wartende(), [b, c])
            self.rx('devstate change Custom:t201 NOT_INUSE')
            self.assertIsNotNone(self.ereignis('AgentCalled', ab, 10), 'klingelt nicht, sobald ein Telefon frei ist')
        finally:
            for n in ('201', '202'):
                self.rx(f'devstate change Custom:t{n} NOT_INUSE')

    def test_taste_legt_genau_einen_eintrag_an(self):
        self.rx('dialplan set global KLINGELN 1')        # auch während die Telefone klingeln
        a = self.anruf('01701234567', '6', '55')         # drückt zweimal
        b = self.anruf('01701112223')
        self.ohr.lesen(9)
        eintraege = self.eintraege()
        self.assertEqual([(e['art'], e['nummer']) for e in eintraege], [('rueckruf', '01701234567')])
        self.assertTrue(4 <= eintraege[0]['ende'] - eintraege[0]['zeit'] <= 9, eintraege)
        self.assertEqual(self.gespielt(a, 'zusage'), ['de_kienzlefon'])
        self.assertEqual(self.wartende(), [b], 'der Nächste rückt auf')
        tasten = [e.get('schritt') for e in self.ohr.alle if e.get('userevent') == 'PraxisherzRueckruf']
        self.assertEqual(tasten, ['taste'])
        self.assertEqual([e for e in self.ohr.alle if e.get('event') == 'QueueCallerAbandon'], [], 'zählt nicht als aufgelegt')
        self.assertEqual(self.ergebnisse()[-1], 'rueckruf')

    def test_taste_und_gleich_auflegen(self):
        """Aufgelegt sofort nach der Taste: entweder liegt der Eintrag (und „taste“ ist gemeldet) oder der Anruf zählt als aufgelegt – nie spurlos."""
        da = 0
        for i, pause in enumerate((0, 0, 0.02, 0.05, 0.1, 0.3)):
            shutil.rmtree(self.t / 'anrufliste', True)
            marke = len(self.ohr.alle)
            nummer = f'0170123460{i}'
            k = self.anruf(nummer, '5', '5')
            ende = time.time() + 9
            while time.time() < ende and k in self.wartende():
                self.ohr.lesen(0.005)
            time.sleep(pause)
            self.ami.senden({'Action': 'Hangup', 'Channel': k})
            neu = self.ohr.lesen(2)[marke:]
            taste = [e for e in neu if e.get('userevent') == 'PraxisherzRueckruf']
            self.assertEqual([e['nummer'] for e in self.eintraege()], [nummer] * len(taste), f'{pause} s: Eintrag und Meldung gehören zusammen')
            da += len(taste)
            self.rx('channel request hangup all')
            time.sleep(0.3)
        self.assertGreaterEqual(da, 4, 'auflegen bricht den Eintrag nicht ab')

    def test_ohne_eintrag_keine_zusage(self):
        a = self.anruf('01701234567', '5', '5')
        b = self.anruf('01701112223')
        weg = self.pem.read_bytes()
        self.pem.unlink()
        try:
            self.ohr.lesen(8)
            self.assertEqual(self.wartende(), [a, b], 'zurück auf dem alten Platz')
            self.assertEqual((self.eintraege(), self.gespielt(a, 'zusage')), ([], []))
            self.assertEqual([e.get('schritt') for e in self.ohr.alle if e.get('userevent') == 'PraxisherzRueckruf'], [], 'ohne Eintrag kein „taste“')
        finally:
            self.pem.write_bytes(weg)

    def test_ohne_ansage_kein_angebot(self):
        f = rr.datei(self.t / 'kienzlefon', 'zusage').with_suffix('.ulaw')
        ton = f.read_bytes()
        f.unlink()
        try:
            a = self.anruf('01701234567', '6', '5')
            self.ohr.lesen(8)
            self.assertEqual((self.gespielt(a, 'angebot'), self.eintraege(), self.wartende()), ([], [], [a]))
        finally:
            f.write_bytes(ton)

    def test_gleichzeitig_abheben(self):
        """Taste und Abheben im selben Augenblick (ein Tastenton dauert 0,1 s): genau eines gilt, nie beides und nie keines."""
        self.rx('dialplan set global KLINGELN 1')
        sieger = []
        for versuch, versatz in enumerate((0, 0.1, 0.17, 0.19, 0.21, 0.23, 0.25, 0.35, 0.5)):
            shutil.rmtree(self.t / 'anrufliste', True)
            nummer = f'0170123450{versuch}'
            kanal = self.anruf(nummer)
            marke = len(self.ohr.alle)
            time.sleep(self.FREI - 0.5)                  # die Taste gilt
            telefon = ''
            for _ in range(80):
                m = re.search(r'^(Local/201@ph-test-telefon-\S+;2)!', self.rx('core show channels concise'), re.M)
                if m:
                    telefon = m[1]
                    break
                time.sleep(0.1)
            self.assertTrue(telefon, 'Telefon klingelt nicht')
            druecken = {'Action': 'Redirect', 'Channel': kanal[:-1] + '1', 'Context': 'ph-test-anrufer', 'Exten': 'taste', 'Priority': 1}
            abheben = {'Action': 'Redirect', 'Channel': telefon, 'Context': 'ph-test-telefon', 'Exten': 'abheben', 'Priority': 1}
            erst, dann = (druecken, abheben) if versatz >= 0 else (abheben, druecken)
            self.ami.senden(erst)
            time.sleep(abs(versatz))
            self.ami.senden(dann)
            neu = self.ohr.lesen(2.5)[marke:]
            verbunden = [e for e in neu if e.get('event') == 'AgentConnect' and e.get('channel') == kanal]
            taste = [e for e in neu if e.get('userevent') == 'PraxisherzRueckruf']
            self.assertEqual(len(verbunden) + len(taste), 1, f'Versatz {versatz}: {len(verbunden)} Gespräch, {len(taste)} Rückruf')
            self.assertEqual([e['nummer'] for e in self.eintraege()], [nummer] if taste else [])
            sieger.append('taste' if taste else 'telefon')
            self.rx('channel request hangup all')
            time.sleep(0.7)
        self.assertEqual(set(sieger), {'taste', 'telefon'}, f'beide Ausgänge sollen vorkommen: {sieger}')
        print('gleichzeitig:', sieger, file=sys.stderr)


if __name__ == '__main__':
    unittest.main()
