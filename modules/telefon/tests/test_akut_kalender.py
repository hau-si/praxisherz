"""Akuttermin im Telefonmenü, der ganze Weg mit beiden Modulen: Anruf durch echtes Asterisk mit Tastentönen und echten Aufnahmen → lib/kzf_akut.py → echter Dienst und
echte Datenbank des Kalenders → Anliegen im Telefon → Patient zuordnen → Bestätigung per SMS im Ausgang. Dazu ein Dauertest: viele Anrufer, die Homepage und das Team
gleichzeitig auf dieselben Zeiten, Auflegen an jeder Stelle, harter Abbruch von Anruf und Dienst. Danach muss der Bestand stimmen.
Nachgestellt sind nur der Mensch am Telefon, WordPress und der Versand der SMS. Nur erfundene Daten (Praxis Dr. Beispiel). Gehilfe: akut_kalender_hilfe.php."""
import json
import os
import random
import re
import shutil
import signal
import socket
import subprocess
import sys
import tempfile
import threading
import time
import tomllib
import unittest
from datetime import datetime
from pathlib import Path
from unittest import mock

HERE = Path(__file__).resolve().parent
MODUL = HERE.parent
sys.path.insert(0, str(HERE))
import test_akut as ta  # noqa: E402

import kzf_termin as kt  # noqa: E402

ka, ke, BERLIN = ta.ka, ta.ke, ta.BERLIN
# Genug Zeiten an jedem Wochentag und zu jeder Uhrzeit: buchbar sind heute und der nächste Tag mit Terminzeiten
WOCHE = dict.fromkeys(('mo', 'di', 'mi', 'do', 'fr'), '8-12')
LANG = dict.fromkeys(WOCHE, '8-14')
PHP = shutil.which('php')
KETTE = ta.KRYPTO and PHP is not None


def bis(bedingung, sekunden: float = 20.0, takt: float = 0.05):
    ende = time.monotonic() + sekunden
    while not (x := bedingung()) and time.monotonic() < ende:
        time.sleep(takt)
    return x


class Praxis:
    """Ein Testordner mit eingerichteter Telefonanlage und eingerichtetem Kalender."""

    def __init__(self, probe: unittest.TestCase, zeiten: dict, online: str = ''):
        self.t = Path(tempfile.mkdtemp(prefix='tf-kette-'))
        probe.addCleanup(shutil.rmtree, self.t, True)
        self.telefon, self.kzf, self.menue = self.t / 'telefon', self.t / 'telefon/kienzlefon', self.t / 'austausch/menue'
        self.telefon.mkdir()
        self.env = {'PATH': '/usr/bin:/bin', 'LANG': 'C.UTF-8', 'TZ': 'Europe/Berlin', 'PRAXISHERZ_DATEN': str(self.telefon), 'PRAXISHERZ_PROGRAMM': str(MODUL),
                    'PRAXISHERZ_ASTERISK': '/bin/false', 'PRAXISHERZ_TELEFON_KALENDER': str(self.t / 'austausch'), 'PRAXISHERZ_PATIENTEN_ORDNER': str(self.t / 'patienten')}
        self.laufend: list[subprocess.Popen] = []
        probe.addCleanup(self.ende)
        cfg = {'leitungen': [{'id': 'l1', 'name': 'Test', 'anbieter': 'andere', 'benutzer': '4930123456', 'passwort': 'nurtest', 'domain': 'sip.example.invalid'}],
               'telefon': {'leitung_ein': 'l1', 'nummer_ein': '4930123456'}, 'netz': {'lokal': '192.0.2.0/24'}, 'kanaele': {'gesamt': 10, 'telefon': 8, 'fax': 2},
               'nebenstellen': [{'nummer': '201', 'name': 'Empfang', 'passwort': 'A' * 24}], 'kienzlefon': {'aktiv': True, 'tts': 'piper', 'einfach': {'an': True}}}
        r = subprocess.run(['/usr/bin/python3', '-B', str(MODUL / 'lib/anlage.py'), 'anwenden'], input=json.dumps(cfg), capture_output=True, text=True, env=self.env)
        probe.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        (self.telefon / 'anlage.json').write_text(json.dumps(cfg))
        # Umwandlung „ohne“, eine Stimme und ein Herzschlag des Workers: Mehr will der Zustand für den Kalender nicht sehen
        for d in ('whisper', 'piper/venv/bin', 'kienzlefon/run', 'asterisk/run'):
            (self.telefon / d).mkdir(parents=True, exist_ok=True)
        (self.telefon / 'whisper/ohne.json').write_text('{}')
        (self.telefon / 'piper/bereit.json').write_text('{}')
        self.php('einrichten', json.dumps(zeiten), online)

    def starten(self, was: str, *mehr) -> subprocess.Popen:
        p = subprocess.Popen([PHP, '-d', 'date.timezone=Europe/Berlin', '-d', 'display_errors=stderr', str(HERE / 'akut_kalender_hilfe.php'), str(self.t), was, *map(str, mehr)],
                             stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True, env={'PATH': '/usr/bin:/bin'})
        self.laufend.append(p)
        return p

    def lesen(self, p: subprocess.Popen, frist: float = 60):
        aus, fehler = p.communicate(timeout=frist)
        self.laufend.remove(p)
        if p.returncode != 0 or fehler:
            raise AssertionError(f'{p.args[-3:]}: {aus}{fehler}')
        return json.loads(aus.splitlines()[-1]) if aus.strip() else None

    def php(self, was: str, *mehr):
        return self.lesen(self.starten(was, *mehr))

    def dienst(self) -> subprocess.Popen:
        """Dienst des Kalenders, wie ihn systemd startet; zurück, sobald er sich meldet."""
        b = self.menue / 'bereit.json'
        b.unlink(missing_ok=True)
        p = self.starten('dienst')
        if not bis(b.is_file):
            raise AssertionError('Der Dienst des Kalenders meldet sich nicht')
        return p

    def beenden(self, p: subprocess.Popen, wie=signal.SIGKILL) -> None:
        p.send_signal(wie)
        p.communicate()
        self.laufend.remove(p)

    def ende(self) -> None:
        for p in list(self.laufend):
            p.kill()
            p.communicate()

    def ansagen(self) -> None:
        """Je Ansage eine halbe Sekunde Stille; welche nötig sind, sagt der Kalender."""
        with (self.kzf / 'kienzlefon.toml').open('rb') as f:
            namen = {self.kzf / 'ansagen' / n for n in tomllib.load(f)['ansagen']}
        b = json.loads((self.menue / 'bereit.json').read_text())
        namen |= {self.kzf / ke.ORDNER / n for n in ke.TEXTE} | {self.kzf / ka.ORDNER / n for n in (*ka.TEXTE, *ka.KRANK, *(ka.uhrzeiten(b['ansagen']) or {}))}
        for n in namen:
            n.parent.mkdir(parents=True, exist_ok=True)
            n.with_name(n.name + '.ulaw').write_bytes(b'\xff' * 4000)
        # Bausteine der weiteren Terminarten, mit ihrem Wortlaut wie nach lib/kzf_termin.py
        with mock.patch.dict(os.environ, self.env):
            soll = kt.ansagen(kt.arten_lesen())
        if soll:
            (self.kzf / kt.ORDNER).mkdir(exist_ok=True)
            for n in soll:
                (self.kzf / kt.ORDNER / f'{n}.ulaw').write_bytes(b'\xff' * 4000)
            (self.kzf / kt.ORDNER / 'stand.json').write_text(json.dumps({'da': {}, 'weg': {}, 'satz': {n: ka.satz_kennung(s) for n, s in soll.items()}}))

    def anrufe(self) -> dict[str, dict]:
        """Alle Anrufe im Spool: Kennung → {ort, akut, nummer, ton, audio}."""
        for _ in range(50):
            try:
                return self._anrufe()
            except FileNotFoundError:  # der Ordner ist während des Lesens weitergewandert (recording → ready → …): neu lesen
                time.sleep(0.02)
        return self._anrufe()

    def _anrufe(self) -> dict[str, dict]:
        out = {}
        for f in (self.kzf / 'spool').glob('*/*/call.json'):
            d = json.loads(f.read_text())
            out[f.parent.name] = {'ort': f.parent.parent.name, 'nummer': d['telefon'], 'akut': d['_kienzlefon'].get('akut'),
                                  'ton': sum(x.stat().st_size - 44 for x in f.parent.glob('audio/*.wav')) / 16000 >= 0.5,
                                  'audio': d['_kienzlefon']['audio']}
        return out


class Anlage:
    """Echtes Asterisk; „hört“ über die AGI-Befehle mit, welche Ansage welchem Anrufer gerade vorgespielt wird, und drückt dann dessen Tasten."""

    def __init__(self, probe: unittest.TestCase, praxis: Praxis):
        self.p, self.anrufer, self.gehoert, self.schloss = praxis, {}, {}, threading.Lock()
        self.conf = str(praxis.telefon / 'asterisk/etc/asterisk.conf')
        self.log = praxis.t / 'agi.log'
        self.prozess = subprocess.Popen(['/usr/sbin/asterisk', '-f', '-n', '-C', self.conf], env=praxis.env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        probe.addCleanup(self.zu)
        if not bis(lambda: 'Asterisk' in self.rx('core show version'), 30, 0.4):
            raise AssertionError('Asterisk startet nicht')
        self.rx('core waitfullybooted')
        for b in ('module load app_senddtmf.so', 'module load app_milliwatt.so', f'logger add channel {self.log} verbose(9)', 'core set verbose 9', 'agi set debug on'):
            self.rx(b)
        z = json.loads((praxis.telefon / 'ami-web.json').read_text())
        self.s = socket.create_connection(('127.0.0.1', int(z.get('port', 5038))), 30)
        self.f = self.s.makefile('r', encoding='utf-8', newline='\r\n')
        self.f.readline()
        self.ami('Login', Username=z['user'], Secret=z['secret'], Events='off')
        self.aus = threading.Event()
        self.faden = threading.Thread(target=self._hoeren, daemon=True)
        self.faden.start()

    def rx(self, befehl: str) -> str:
        return subprocess.run(['/usr/sbin/asterisk', '-C', self.conf, '-rx', befehl], capture_output=True, text=True, timeout=30).stdout

    def ami(self, aktion: str, **felder) -> bool:
        with self.schloss:
            self.s.sendall((f'Action: {aktion}\r\n' + ''.join(f'{k}: {v}\r\n' for k, v in felder.items()) + '\r\n').encode())
            m = {}
            while 'Response' not in m:                       # dazwischen kann ein Ereignis liegen, z. B. „FullyBooted“
                m = {}
                while (roh := self.f.readline()).rstrip('\r\n') or not m:
                    if not roh:
                        raise AssertionError('Verbindung zur Anlage abgerissen (läuft eine zweite auf Port 5038?)')
                    z = roh.rstrip('\r\n')
                    k, _, v = z.partition(':')
                    m[k] = v.strip()
        return m.get('Response') == 'Success'

    def _hoeren(self) -> None:
        bis(self.log.is_file)
        with self.log.open(encoding='utf-8', errors='replace') as f:
            while not self.aus.is_set():
                z = f.readline()
                if not z:
                    time.sleep(0.02)
                    continue
                if m := re.search(r'<Local/([^>;]+);2>AGI Tx >> agi_callerid: (\d+)', z):
                    self.gehoert.setdefault(m[2], [])
                    self.anrufer.setdefault(m[2], {})['kanal'] = m[1]
                    self.anrufer[m[2]]['auf'] = True
                elif m := re.search(r'<Local/([^>;]+);2>AGI Rx << (?:STREAM FILE|EXEC Record) "?([^", ]+)', z):
                    self._ansage(m[1], Path(m[2]).name)

    def _ansage(self, kanal: str, name: str) -> None:
        nr = next((n for n, a in self.anrufer.items() if a.get('kanal') == kanal), None)
        if nr is None:
            return
        self.gehoert[nr].append(name)
        a = self.anrufer[nr]
        if name == a.get('dann', (None,))[0]:
            threading.Thread(target=a.pop('dann')[1], daemon=True).start()
        if name == a.get('auflegen'):
            self.ami('Hangup', Channel=f'Local/{kanal};1')
        elif t := a['tasten'].get(name) or ('5' if name.endswith('.wav') else ''):                       # Aufnahmen beendet jede Taste
            threading.Timer(1.0 if name.endswith('.wav') else 0.12, self.ami, ('PlayDTMF',), {'Channel': f'Local/{kanal};1', 'Digit': t}).start()

    def anruf(self, nummer: str, auflegen: str = '', dann=None, **tasten) -> None:
        """Jemand ruft an und hält einen Dauerton in die Leitung. auflegen = bei dieser Ansage; dann = (Ansage, was dabei geschieht)."""
        self.gehoert[nummer] = []
        self.anrufer[nummer] = {'auflegen': auflegen, **({'dann': dann} if dann else {}),
                                'tasten': {'rezept_menue': '2', 'menue': '2', 'akut_frage': '1', 'akut_t1': '1', **tasten}}
        if not self.ami('Originate', Channel='Local/s@kfx-phone-in', Application='Milliwatt', CallerID=f'<{nummer}>', Async='true', Timeout='30000'):
            raise AssertionError(f'Anruf nicht möglich: {self.rx("core show channels")}')

    def fertig(self, *nummern: str, frist: float = 90) -> None:
        """Warten, bis alle diese Anrufe ihren Ordner in der Warteschlange haben (oder ohne Aufnahme zu Ende sind)."""
        def alle():
            da = {v['nummer'] for v in self.p.anrufe().values() if v['ort'] != 'recording'}
            return set(nummern) <= da
        if not bis(alle, frist, 0.2):
            raise AssertionError(f'{nummern}: {self.gehoert} {self.p.anrufe()}\n{(self.p.telefon / "asterisk/log/messages.log").read_text()[-1500:]}')
        bis(lambda: 'Milliwatt' not in self.rx('core show channels concise'), 15, 0.3)

    def zu(self) -> None:
        if hasattr(self, 'aus'):
            self.aus.set()
            self.faden.join(5)
            self.s.close()
        self.prozess.terminate()
        self.prozess.wait(15)


def anrufer(ordner: str, bis_: str) -> None:
    """Eigener Prozess (test_akut_kalender.py anrufer <Ordner> <Uhrzeit>): ruft bis zu dieser Uhrzeit immer wieder an, jedes Mal mit einer
    anderen Nummer; oft wird irgendwo aufgelegt. Der Ablauf des Menüs ist der echte, nur die Leitung ist nachgestellt und spricht schneller.
    Was jemand gehört hat, steht je Ansage sofort in gehoert.txt."""
    kzf = Path(ordner) / 'telefon/kienzlefon'
    from kienzlefon.config import load_config
    config, klasse = load_config(kzf / 'kienzlefon.toml'), ke.ablauf_klasse()
    journal = os.open(Path(ordner) / 'gehoert.txt', os.O_WRONLY | os.O_APPEND | os.O_CREAT)

    class Uhr:
        dann = ()
        t = property(lambda _: time.time())

        def sleep(self, s):
            time.sleep(min(s, 0.12))

    class Leitung(ta.Kanal):
        def get_variable(self, _name):
            return ''

        def stream_file(self, pfad, digits=''):
            z = super().stream_file(pfad, digits)
            os.write(journal, f'{self.environment["agi_callerid"]} {Path(pfad).name}\n'.encode())
            return z

    class Ablauf(klasse):
        def _worker_healthy(self):
            return True
    zu = {n: mock.patch.object(type(config), n, return_value=w) for n, w in
          {'practice_is_open': False, 'phone_is_open': False, 'specialist_is_available': False, 'current_override': None}.items()}
    for x in zu.values():
        x.start()
    while time.time() < float(bis_):
        t = random.choice('112234')
        tasten = {'rezept_menue': ['2'], 'menue': ['2'], 'akut_frage': [random.choice('11111112')], 'akut_sonst' if t == '4' else f'akut_t{t}': [t]}
        k = Leitung(Uhr(), f'0171{random.randrange(10 ** 7):07d}', tasten, {}, {}, random.choice([None, None, random.randint(1, 45)]))
        Ablauf(config, k, kzf).run()
        time.sleep(random.random() / 3)


@unittest.skipUnless(KETTE, 'php oder python3-cryptography fehlt')
class Zusammen(unittest.TestCase):
    maxDiff = None

    def stimmt(self, p: Praxis, zugeordnet: tuple = ()) -> tuple[dict, dict, dict]:
        """Bestand nach Ablauf aller Fristen: Jede Zeit höchstens einmal, jeder Termin im Kalender und im Telefon zu sehen, kein Anruf verloren, nichts bleibt gehalten."""
        b, anrufe = p.php('bestand', 'spaeter'), p.anrufe()
        # Abgebrochene Aufnahmen holt das Telefon nach einer halben Stunde
        for i, a in anrufe.items():
            if a['ort'] == 'recording':
                os.utime(p.kzf / 'spool/recording' / i, (time.time() - 2000,) * 2)
        o = p.php('anliegen')
        gilt = [t for t in b['termine'] if t['stand'] == 'gebucht']
        fest = sorted((t['beginn'], t['ende']) for t in gilt if not t['eingeschoben'])
        self.assertFalse([(a, b) for a, b in zip(fest, fest[1:], strict=False) if a[1] > b[0]], f'Eine Zeit ist doppelt vergeben: {fest}')
        self.assertEqual((b['ohne_kaestchen'], b['gehalten'], b['gesperrt'], b['pruefung']), (0, 0, 0, {'integrity_check': 'ok'}))
        vom_menue = {t['vorgang']: t for t in b['termine'] if t['menue']}
        self.assertEqual(len(vom_menue), sum(t['menue'] for t in b['termine']), 'Zwei Termine zu einem Anruf')
        self.assertFalse([t for t in vom_menue.values() if t['eingeschoben']])
        for i, t in vom_menue.items():
            self.assertIn(t['id'], b['sicht'][t['tag']], 'Der Termin steht nicht im Kalender')
            self.assertEqual(t['id'] in b['klaeren'], i not in zugeordnet, 'Der Kalender bittet um den Patienten, bis er zugeordnet ist')
            self.assertIn(i, o, 'Kein Anliegen zum Termin')
            self.assertEqual((o[i]['termin']['termin'], o[i]['termin']['beginn'], o[i]['akut']['beginn']), (t['id'], t['beginn'], t['beginn']), o[i])
            self.assertIn(o[i]['akut']['stand'], ('gebucht', 'unklar'), 'Ein Termin, obwohl der Anruf „nicht gebucht“ sagt')
        for i, a in anrufe.items():
            # Wer auflegt, ohne etwas gesagt zu haben (zusammen unter einer halben Sekunde Aufnahme), steht wie bisher nur in der Anrufliste
            self.assertTrue(i in o or not a['ton'] and (a['akut'] or {}).get('stand') not in ('gebucht', 'unklar'), f'Anruf ohne Anliegen: {i} {a}')
            if (a['akut'] or {}).get('stand') == 'gebucht':
                self.assertIn(i, vom_menue, 'Das Telefon hält einen Termin für gebucht, den es nicht gibt')
        return b, anrufe, o

    @unittest.skipUnless(ta._asterisk(), 'Asterisk fehlt oder Port 5038 ist belegt')
    def test_ganzer_weg(self):
        p = Praxis(self, WOCHE)
        vorher = p.php('angebot')
        self.assertIn('Eingeschaltet', p.php('schalter', 'an'))
        d = p.dienst()
        p.ansagen()
        # Der echte Worker der Anlage, ohne Umwandlung: Er macht aus jedem Anruf ein Anliegen
        w = subprocess.Popen(['/usr/bin/python3', '-B', str(MODUL / 'lib/kzf-bin/kienzlefon-worker'), '--config', str(p.kzf / 'kienzlefon.toml')], env=p.env,
                             stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
        p.laufend.append(w)
        self.assertTrue(bis((p.kzf / 'run/whisper-health.json').is_file))
        self.assertEqual(p.php('zustand')[0], 'ok')
        a = Anlage(self, p)

        # 1. Bekannte Nummer: früheste Zeit, Bestätigung per SMS
        a.anruf('01701234567', akut_krank='1')
        a.fertig('01701234567')
        h1 = a.gehoert['01701234567']
        for n in ('akut_notfall', 'akut_gebucht', 'akut_sms', 'akut_krank', 'akut_beschwerden', 'akut_tschuess'):
            self.assertIn(n, h1)
        b = p.php('bestand')
        self.assertTrue(bis(lambda: p.php('termin', b['termine'][0]['id'])['au_fragen'], 10, 0.3), 'Krankschreibung gewünscht steht nicht am Termin')
        self.assertEqual([(t['quelle'], t['menue'], t['eingeschoben']) for t in b['termine']], [('telefon', 1, 0)])
        t1 = b['termine'][0]
        uhr = datetime.fromtimestamp(t1['beginn'], BERLIN)
        self.assertIn(uhr.strftime('%H:%M'), vorher['frei'][f'{uhr.date()}'], 'nicht unter den freien Zeiten des Teams')
        ansage = f'{uhr.hour * 60 + uhr.minute:04d}'
        self.assertGreaterEqual(sum(n.startswith('z-') and n.endswith(ansage) for n in h1), 3, h1)          # Angebot, „gebucht“, Erinnerung am Ende
        self.assertTrue(bis(lambda: t1['vorgang'] in p.php('anliegen'), 30, 0.5), 'kein Anliegen')
        self.assertTrue(bis(lambda: not list((p.kzf / 'spool').glob('queue/*')) and not list((p.kzf / 'spool').glob('processing/*'))), 'Der Worker übernimmt den Anruf nicht')
        x = p.php('anliegen')[t1['vorgang']]
        self.assertEqual((x['akut']['stand'], x['akut']['gesagt'], x['ohne_namen'], x['ort']), ('gebucht', True, True, 'offen'))
        self.assertTrue({'nachname', 'grund'} <= set(x['aufnahmen']), x)
        self.assertIn(uhr.strftime('%H:%M'), x['kasten'])
        self.assertIn('Braucht nach eigener Angabe eine Krankschreibung.', x['kasten'])
        # Ohne Zuordnung steht kein Name im Kalender; danach schon, und die SMS geht an die Nummer des Anrufs
        self.assertNotIn('Mustermann', json.dumps(p.php('termin', t1['id'])))
        p.php('zuordnen', t1['vorgang'], '4711')
        self.assertTrue(bis(lambda: 'Mustermann' in json.dumps(p.php('termin', t1['id'])), 20, 0.5), p.php('termin', t1['id']))
        p.php('sms')
        sms = bis(lambda: p.php('ausgang'), 20, 0.5)
        self.assertEqual(len(sms), 1, p.php('bestand')['sms'])
        text = json.dumps(sms[0], ensure_ascii=False)
        self.assertIn('+491701234567', text)
        self.assertIn(uhr.strftime('%H:%M').lstrip('0'), text)
        self.assertNotRegex(text, r'(?i)akut|beschwerden|schmerz')
        self.assertEqual(p.php('anliegen')[t1['vorgang']]['ort'], 'offen', 'Das Anliegen bleibt offen, bis jemand die Beschwerden angehört hat')

        # 2. Fünf auf einmal: mehr als drei bekommen nie zugleich Zeiten, die anderen sprechen auf; einer legt beim Wählen auf, einer beim Buchen
        nr = [f'0170123460{i}' for i in range(5)]
        a.anruf(nr[0], auflegen='akut_t1')
        a.anruf(nr[1])
        a.anruf(nr[2])
        self.assertTrue(bis(lambda: all('akut_frei' in a.gehoert[n] for n in nr[:3]), 40), a.gehoert)
        a.anruf(nr[3], auflegen='akut_moment')
        a.anruf(nr[4])
        a.fertig(*nr[1:])
        # Das Programm der Anlage stirbt, kurz bevor es die gebuchte Zeit nennt: Der Termin steht im Kalender, das Anliegen kommt nach einer halben Stunde
        weg = []

        def agi_weg():
            # über die Abstammung von dieser Anlage, nicht über die Umgebung: Die darf im Container auch root nicht immer lesen
            eltern, namen = {}, {}
            for n in filter(str.isdigit, os.listdir('/proc')):
                try:
                    eltern[int(n)] = int(Path(f'/proc/{n}/stat').read_text().rpartition(')')[2].split()[1])
                    namen[int(n)] = Path(f'/proc/{n}/cmdline').read_bytes()
                except OSError:
                    continue
            for n, name in namen.items():
                v = n
                while v > 1 and v != a.prozess.pid:
                    v = eltern.get(v, 0)
                if v == a.prozess.pid and b'kienzlefon-agi' in name:
                    os.kill(n, signal.SIGKILL)
                    weg.append(n)
        a.anruf('01701234609', dann=('akut_gebucht', agi_weg))
        self.assertTrue(bis(lambda: weg, 90), a.gehoert)
        self.assertTrue(bis(lambda: 'Milliwatt' not in a.rx('core show channels concise'), 40, 0.3), 'Nach dem Abbruch bleibt die Leitung belegt')
        self.assertIn('recording', [v['ort'] for v in p.anrufe().values() if v['nummer'] == '01701234609'])
        p.beenden(d)
        d = p.dienst()
        # 3. Der Dienst stirbt, während jemand seinen Namen aufspricht: „unklar“ oder Aufnahme, nie „gebucht“ ohne Termin
        (p.kzf / 'run/akut-pause').unlink(missing_ok=True)
        a.anruf('01701234610', dann=('name', lambda: p.beenden(d)))
        a.fertig('01701234610')
        self.assertNotIn('akut_gebucht', a.gehoert['01701234610'])
        # Danach geht jeder Anruf weiter wie ohne diese Funktion
        a.anruf('01701234611', termin_frage='5')
        a.fertig('01701234611')
        self.assertNotIn('akut_frage', a.gehoert['01701234611'])
        d = p.dienst()
        time.sleep(1)
        b, anrufe, o = self.stimmt(p, (t1['vorgang'],))
        for n, h in a.gehoert.items():
            i = next((x for x, v in anrufe.items() if v['nummer'] == n), None)
            if 'akut_gebucht' in h:
                self.assertIn(i, [t['vorgang'] for t in b['termine']], f'„gebucht“ gehört, aber kein Termin: {n} {h}')
        self.assertGreaterEqual(len(b['termine']), 2)
        self.assertNotRegex((p.telefon / 'asterisk/log/messages.log').read_text(), r'1701234|Mustermann')
        for f in p.menue.rglob('*'):
            self.assertNotRegex(f.name, r'1701234')
        self.assertFalse((p.t / 'fehler.log').exists() and (p.t / 'fehler.log').read_text())

    @unittest.skipUnless(ta._asterisk(), 'Asterisk fehlt oder Port 5038 ist belegt')
    def test_weitere_terminart(self):
        """Zwei Terminarten: Auswahl, Datum aus Bausteinen, Termin mit der richtigen Terminart; danach nur noch die andere, der Akuttermin ist aus."""
        p = Praxis(self, WOCHE)
        p.php('schalter', 'an')
        nr = p.php('weitere', json.dumps(dict.fromkeys(WOCHE, '14-16')))
        d = p.dienst()
        self.assertTrue(bis((p.menue / 'arten.json').is_file))
        p.ansagen()
        menue, gesprochen = p.php('arten')
        self.assertEqual((menue['fehlt'], len(menue['arten']), nr in menue['arten'], gesprochen), ([], 2, True, [True, True]))
        a = Anlage(self, p)
        a.anruf('01701234567', **{f'm-{nr}': '2'})
        a.fertig('01701234567')
        h = a.gehoert['01701234567']
        for n in ('m_frage', 'm_akut', 'akut_frei', 'akut_t1', 'm_gebucht', 'akut_sms', 'm_dazu', 'akut_tschuess'):
            self.assertIn(n, h)
        self.assertFalse({'akut_frage', 'akut_notfall', 'akut_gebucht', 'akut_beschwerden'} & set(h), h)
        a.anruf('01701234568', m_akut='1')
        a.fertig('01701234568')
        self.assertIn('akut_notfall', a.gehoert['01701234568'])
        self.assertIn('akut_gebucht', a.gehoert['01701234568'])
        b, anrufe, o = self.stimmt(p)
        wer = {v['nummer']: i for i, v in anrufe.items()}
        eins, zwei = (next(t for t in b['termine'] if t['vorgang'] == wer[n]) for n in ('01701234567', '01701234568'))
        uhr = datetime.fromtimestamp(eins['beginn'], BERLIN)
        self.assertGreater(uhr.date(), datetime.now(BERLIN).date(), 'am Telefon nur bis zum Vortag')
        self.assertTrue(14 <= uhr.hour < 16)
        self.assertGreaterEqual(h.count(f'u-{uhr.hour * 60 + uhr.minute:04d}'), 3, h)
        self.assertEqual((o[wer['01701234567']]['art'], o[wer['01701234568']]['art'], zwei['terminart']), ('Termin · Blutabnahme', 'Termin · Akut', 'akut'))
        self.assertNotEqual(eins['terminart'], 'akut')
        self.assertIn('Blutabnahme', o[wer['01701234567']]['kasten'])
        # Akuttermin aus: Jetzt fragt das Telefon nur noch nach der einen
        p.php('schalter', 'aus')
        self.assertTrue(bis(lambda: json.loads((p.menue / 'bereit.json').read_text())['an'] is False and len(json.loads((p.menue / 'arten.json').read_text())['arten']) == 1))
        a.anruf('01701234569', m_eine_tasten='1')
        a.fertig('01701234569')
        self.assertIn('m_gebucht', a.gehoert['01701234569'])
        self.assertNotIn('m_frage', a.gehoert['01701234569'])
        p.beenden(d)
        self.assertFalse((p.t / 'fehler.log').exists() and (p.t / 'fehler.log').read_text())

    def test_dauertest(self):
        """Etwa eine halbe Minute: sechs Anrufer ohne Pause, die Homepage und zwei Mitarbeiterinnen wollen dieselben Zeiten; Anrufer und Dienst werden immer wieder hart beendet."""
        p = Praxis(self, LANG, '50')
        p.php('schalter', 'an')
        d = p.dienst()
        p.ansagen()
        ende = time.time() + float(os.environ.get('PRAXISHERZ_DAUERTEST', '25'))
        web, team = p.starten('homepage', ende), [p.starten('team', ende) for _ in range(2)]

        def neu():
            q = subprocess.Popen([sys.executable, '-B', str(HERE / 'test_akut_kalender.py'), 'anrufer', str(p.t), str(ende)], env={**os.environ, **p.env},
                                 stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
            p.laufend.append(q)
            return q
        rufer, mal = [neu() for _ in range(6)], 0
        while time.time() < ende:
            time.sleep(0.5)
            mal += 1
            # Fällt eine Antwort aus, fragt die Anlage eine Minute lang niemanden mehr; hier soll es gleich weitergehen
            (p.kzf / 'run/akut-pause').unlink(missing_ok=True)
            if mal % 5 == 0:
                i = random.randrange(len(rufer))
                p.beenden(rufer[i])
                rufer[i] = neu()
            if mal % 7 == 0:
                p.beenden(d)
                d = p.dienst()
        for q in rufer:
            aus, fehler = q.communicate(timeout=60)
            p.laufend.remove(q)
            self.assertEqual((q.returncode, fehler), (0, ''), aus)
        n_web, n_team = p.lesen(web), [p.lesen(q) for q in team]
        bis(lambda: not list((p.menue / 'auftraege').glob('*.json')) and not list((p.menue / 'arbeit').glob('*.json')), 15)
        p.beenden(d, signal.SIGTERM)
        b, anrufe, o = self.stimmt(p)
        gehoert: dict[str, list[str]] = {}
        for z in (p.t / 'gehoert.txt').read_text().splitlines():
            gehoert.setdefault(z.split()[0], []).append(z.split()[1])
        nummern = {v['nummer']: i for i, v in anrufe.items()}
        termine = {t['vorgang']: t for t in b['termine'] if t['menue']}
        for n, h in gehoert.items():
            if 'akut_gebucht' in h:
                self.assertIn(nummern.get(n), termine, f'„gebucht“ gehört, aber kein Termin: {h}')
        lage = {'anrufe': len(gehoert), 'termine': len(termine), 'web': n_web, 'team': n_team, 'anliegen': len(o),
                'stände': sorted({a['akut']['stand'] for a in anrufe.values() if a['akut']})}
        if os.environ.get('PRAXISHERZ_DAUERTEST'):
            print(lage, file=sys.stderr)
        self.assertTrue(termine and n_web and sum(x[0] for x in n_team), f'Nicht alle drei Wege haben gebucht: {lage}')
        self.assertFalse((p.t / 'fehler.log').exists() and (p.t / 'fehler.log').read_text())

    def test_gleiche_obergrenze(self):
        """Mehr Uhrzeiten, als das Telefon spricht: Beide Module müssen es gleich sehen, sonst stünde im Kalender „läuft“ und am Telefon fragte niemand."""
        p = Praxis(self, WOCHE)
        listen = [[f'{t}-{m:04d}' for t in range(1, tage + 1) for m in range(480, 480 + 5 * n, 5)] for tage in (1, 4, 5, 7) for n in (30, 66, 67, 85, 86, 87, 100, 101, 180, 190)]
        (p.t / 'listen.json').write_text(json.dumps(listen))
        self.assertEqual(p.php('viele'), [ka.uhrzeiten(x) is None for x in listen])

    def test_ausgeschaltet_wie_vorher(self):
        """Nie eingeschaltet, eingeschaltet und wieder ausgeschaltet: dieselben freien Zeiten, dasselbe Angebot auf der Homepage, kein Dienst, keine Frage am Telefon."""
        p = Praxis(self, LANG, '50')
        vorher = p.php('angebot')
        self.assertTrue(vorher['soll'] and any(vorher['frei'].values()))
        self.assertFalse((p.t / 'kalender/menue.an').exists() or p.menue.exists())
        p.lesen(p.starten('dienst'))                         # ohne Marke gleich zu Ende
        p.php('schalter', 'an')
        d = p.dienst()
        p.ansagen()
        with mock.patch.dict(os.environ, {'PRAXISHERZ_TELEFON_KALENDER': str(p.t / 'austausch')}):
            self.assertTrue(ka.moeglich(p.kzf, p.kzf / 'run'))
            p.php('schalter', 'aus')
            p.lesen(d)
            self.assertFalse(ka.moeglich(p.kzf, p.kzf / 'run'))
        jetzt = p.php('angebot')
        # Zwischen den beiden Blicken darf nur die Uhr weitergelaufen sein
        heute = f'{datetime.now(BERLIN).date()}'
        self.assertEqual(*([x for x in a['soll'] if f'{datetime.fromtimestamp(x, BERLIN).date()}' > heute] for a in (vorher, jetzt)))
        spaeter = [tag for tag in vorher['frei'] if tag > heute]
        self.assertTrue(spaeter)
        self.assertEqual(*({tag: a['frei'][tag] for tag in spaeter} for a in (vorher, jetzt)))


if __name__ == '__main__':
    if sys.argv[1:2] == ['anrufer']:
        anrufer(*sys.argv[2:])
    else:
        unittest.main()
