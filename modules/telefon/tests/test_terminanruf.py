"""Automatischer Anruf vor dem Termin: Ansagen, Wählregeln, Gespräch an einer nachgestellten Leitung und der ganze Weg mit echtem Asterisk (Local-Kanäle mit Tastentönen)
und echtem Kalender: fälliger Anruf → src/Terminanruf.php → anlage.py → lib/terminanruf.agi → Dienst des Kalenders. Nur erfundene Daten (Praxis Dr. Beispiel)."""
import json
import os
import re
import subprocess
import sys
import tempfile
import threading
import time
import unittest
from pathlib import Path
from types import SimpleNamespace
from unittest import mock

HERE = Path(__file__).resolve().parent
MODUL = HERE.parent
sys.path.insert(0, str(HERE))
import test_akut_kalender as tk  # noqa: E402

import kzf_terminanruf as ta  # noqa: E402
from kienzlefon.agi import AgiHangup  # noqa: E402

RUF = 'ab' * 16


class Leitung:
    """Kanal mit vorbereiteten Tasten je Ansage; „!“ = aufgelegt. Hört mit, was gesagt wird."""

    def __init__(self, **tasten):
        self.tasten = {n: list(t) for n, t in tasten.items()}
        self.gehoert, self.offen = [], []

    def stream_file(self, pfad, ziffern=''):
        n = Path(pfad).name
        self.gehoert.append(n)
        folge = self.tasten.get(n) or []
        self.offen = list(folge.pop(0)) if folge else []
        if self.offen[:1] == ['!']:
            raise AgiHangup('aufgelegt')
        return self.offen.pop(0) if self.offen and self.offen[0] in ziffern else None

    def command(self, befehl):
        return SimpleNamespace(result=ord(self.offen.pop(0)) if self.offen and not befehl.endswith(' 600') else 0)


class Kal:
    def __init__(self, geburt='09031958', stumm=''):
        self.geburt, self.stumm, self.fragen_, self.falsch = geburt, stumm, [], 0

    def fragen(self, art, warten=None, **mehr):
        self.fragen_.append((art, *mehr.values()))
        if art == self.stumm:
            return {'stand': 'stumm'}
        if art == 'geburt' and mehr['geburt'] != self.geburt:
            self.falsch += 1
            return {'stand': 'schluss' if self.falsch >= 3 else 'falsch'}
        return {'stand': 'ok', 'ansage': 'morgen-0480', 'art': 'blut'} if art == 'geburt' else {'stand': 'ok'}


class Gespraech(unittest.TestCase):
    def setUp(self):
        t = tempfile.TemporaryDirectory()
        self.addCleanup(t.cleanup)
        self.kzf = Path(t.name)
        (self.kzf / ta.ORDNER).mkdir()
        for n in (*ta.TEXTE, 'z-morgen-0480', 'art-blut'):
            (self.kzf / ta.ORDNER / f'{n}.ulaw').write_bytes(b'x')
        (self.kzf / ta.ORDNER / 'stand.json').write_text(json.dumps({'da': {}, 'weg': {}, 'satz': {'art-blut': ta.kzf_akut.satz_kennung('Terminart: Blutabnahme.')}}))
        p = mock.patch.dict(os.environ, {'PRAXISHERZ_TELEFON_KALENDER': str(self.kzf)})
        p.start()
        self.addCleanup(p.stop)
        (self.kzf / 'ansage').mkdir()
        self.namen(blut='Blutabnahme')

    def namen(self, **arten):
        (self.kzf / 'ansage/bereit.json').write_text(json.dumps({'format': 1, 'an': True, 'ansagen': [], 'arten': arten}))

    def fuehren(self, kal=None, **tasten):
        k, kal = Leitung(**tasten), kal or Kal()
        return ta.Gespraech(k, kal, self.kzf).fuehren(), k.gehoert, kal.fragen_

    def test_bestaetigen(self):
        ausgang, gehoert, fragen = self.fuehren(geburt=['09031958'], wahl=['1'])
        self.assertEqual((ausgang, gehoert), ('still', ['gruss', 'geburt', 'termin', 'z-morgen-0480', 'art-blut', 'wahl', 'ende_1']))
        self.assertEqual(fragen, [('geburt', '09031958'), ('wahl', 1)])

    def test_anderer_termin_und_keine_anrufe(self):
        for taste in '29':
            _, gehoert, fragen = self.fuehren(geburt=['09031958'], wahl=[taste])
            self.assertEqual((gehoert[-1], fragen[-1]), (f'ende_{taste}', ('wahl', int(taste))))

    def test_absagen_nur_nach_nachfrage(self):
        _, gehoert, fragen = self.fuehren(geburt=['09031958'], wahl=['3'], sicher=['3'])
        self.assertEqual((gehoert[-2:], fragen[-1]), (['sicher', 'ende_3'], ('wahl', 3)))
        _, gehoert, fragen = self.fuehren(geburt=['09031958'], wahl=['3'], sicher=['1'])
        self.assertEqual((gehoert[-1], fragen[-1]), ('ende_1', ('wahl', 1)))
        _, gehoert, fragen = self.fuehren(geburt=['09031958'], wahl=['3', '', ''])      # nach „sicher?“ nichts mehr: bleibt bestehen
        self.assertEqual((gehoert[-1], len(fragen)), ('offen', 1))

    def test_anrufbeantworter_hoert_nichts(self):
        ausgang, gehoert, fragen = self.fuehren()
        self.assertEqual((ausgang, gehoert, fragen), ('still', ['gruss', 'geburt', 'geburt_nochmal'], []))

    def test_falsches_geburtsdatum(self):
        ausgang, gehoert, fragen = self.fuehren(geburt=['01011900'], geburt_nochmal=['02021900', '03031900'])
        self.assertEqual((ausgang, gehoert[-1], len(fragen)), ('falsch', 'schluss', 3))
        self.assertFalse({'termin', 'z-morgen-0480', 'art-blut', 'wahl'} & set(gehoert))
        ausgang, gehoert, _ = self.fuehren(geburt=['0101#'], geburt_nochmal=['99*09031958'], wahl=['1'])      # zu kurz, dann neu angefangen
        self.assertEqual((ausgang, gehoert[-1]), ('still', 'ende_1'))

    def test_noch_einmal_und_nichts(self):
        _, gehoert, _ = self.fuehren(geburt=['09031958'], wahl=['0', '7', '', ''])
        self.assertEqual((gehoert.count('z-morgen-0480'), gehoert.count('ungueltig'), gehoert[-1]), (4, 1, 'offen'))

    def test_kalender_stumm_und_aufgelegt(self):
        ausgang, gehoert, _ = self.fuehren(Kal(stumm='geburt'), geburt=['09031958'])
        self.assertEqual((ausgang, gehoert[-1]), ('fehler', 'schluss'))
        _, gehoert, _ = self.fuehren(Kal(stumm='wahl'), geburt=['09031958'], wahl=['1'])
        self.assertEqual(gehoert[-1], 'schluss', 'nie „notiert“ ohne die Antwort des Kalenders')
        self.assertEqual(self.fuehren(geburt=['!'])[0], 'still')
        self.assertEqual(self.fuehren(geburt=['01011900'], geburt_nochmal=['!'])[0], 'falsch')

    def test_alter_name_wird_nie_angesagt(self):
        self.namen(blut='Labor')
        _, gehoert, _ = self.fuehren(geburt=['09031958'], wahl=['1'])
        self.assertEqual(gehoert, ['gruss', 'geburt', 'termin', 'z-morgen-0480', 'wahl', 'ende_1'])

    def test_texte(self):
        with mock.patch.dict(os.environ):
            a = ta.ansagen('Praxis Dr. Beispiel', {'ansagen': ['morgen-0630', '1-0480', '6-0480', 'heute-0480', '1-1440', 5],
                                                    'arten': {'blut': 'Blutabnahme', '../x': 'weg', 'leer': ' '}})
        self.assertEqual((a['gruss'], a['z-morgen-0630'], a['z-1-0480'], a['art-blut']),
                             ('Guten Tag, hier ist Praxis Dr. Beispiel. Dies ist ein automatischer Anruf.', 'Morgen um 10 Uhr 30.',
                              'Am Montag um 8 Uhr.', 'Terminart: Blutabnahme.'))
        self.assertEqual(len(a), len(ta.TEXTE) + 3)
        for z in '01239':
            self.assertRegex(ta.TEXTE['wahl'], rf'\b{z}\b')
        php = (MODUL / 'src/Terminanruf.php').read_text(encoding='utf-8')
        self.assertEqual(re.findall(r"'([a-z_0-9]+)'", re.search(r'const ANSAGEN = \[(.*?)\]', php)[1]), list(ta.TEXTE), 'src/Terminanruf.php nennt dieselben Ansagen')
        self.assertIn(str(MODUL / 'lib/terminanruf.agi'), ta.dialplan({'telefon': {}, 'kanaele': {'gesamt': 2, 'telefon': 1}}, MODUL / 'lib/terminanruf.agi', self.kzf))
        self.assertTrue(os.access(MODUL / 'lib/terminanruf.agi', os.X_OK))


@unittest.skipUnless(tk.KETTE, 'braucht python3-cryptography und PHP')
class Kette(unittest.TestCase):
    """Beide Module; die Anlage ist echt, wenn Asterisk da ist."""

    def setUp(self):
        self.p = tk.Praxis(self, tk.WOCHE)
        self.termin = self.p.php('anruf-einrichten')
        self.ansage = self.p.t / 'austausch/ansage'

    def ansagen(self):
        b = json.loads((self.ansage / 'bereit.json').read_text())
        o = self.p.kzf / ta.ORDNER
        o.mkdir(parents=True, exist_ok=True)
        for n in ta.ansagen('Praxis', b):
            (o / f'{n}.ulaw').write_bytes(b'\xff' * 1600)

    def test_ziel(self):
        from kienzlefon.config import load_config
        c = load_config(self.p.kzf / 'kienzlefon.toml')
        e = c.asterisk.main_outbound_endpoint
        self.assertRegex(ta.ziel(c, e, '03023125200', False), rf'^PJSIP/(\+?49|0)3023125200@{e}$')
        self.assertEqual(ta.ziel(c, e, '201', True), 'PJSIP/201')
        for nr, intern in (('110', False), ('112', False), ('0900123456', False), ('201', False), ('999', True), ('03023125200', True),
                            ('116117', False), ('x', False), ('', False)):
            self.assertEqual(ta.ziel(c, e, nr, intern), '', nr)
        plan = (self.p.telefon / 'asterisk/etc/extensions-kfx-telefonie.conf').read_text()
        self.assertEqual((plan.count('[ph-terminanruf]'), plan.count('[ph-terminanruf-gespraech]')), (1, 1))
        self.assertNotIn(str(self.p.kzf / 'terminanruf'), plan)

    def test_zustand_fuer_den_kalender(self):
        x = self.p.php('anruf-melden')
        self.assertEqual((x['stand'], x['fehlt'], x['telefone']), ('ansagen', [], [{'nummer': '201', 'name': 'Empfang'}]))
        self.ansagen()
        self.assertEqual(self.p.php('anruf-melden')['stand'], 'ok')
        next((self.p.kzf / ta.ORDNER).glob('z-morgen-0630.*')).unlink()
        self.assertEqual(self.p.php('anruf-melden')['fehlt'], ['morgen-0630'])

    @unittest.skipUnless(tk.ta._asterisk(), 'Asterisk fehlt oder Port 5038 ist belegt')
    def test_ganzer_weg(self):
        self.ansagen()
        etc = self.p.telefon / 'asterisk/etc/extensions-kfx-telefonie.conf'
        text = etc.read_text()
        # Statt der Leitung nimmt ein Local-Kanal ab; das Ziel, das gewählt worden wäre, steht im Protokoll des Tests
        self.assertEqual(text.count('Dial(${TA_ZIEL},'), 1)
        etc.write_text(text.replace('Dial(${TA_ZIEL},', 'Dial(Local/${GLOBAL(TA_WER)}@ta-test/n,') +
                       '\n[ta-test]\nexten => mensch,1,Answer()\n same => n,Wait(60)\nexten => band,1,Answer()\n same => n,Wait(60)\nexten => besetzt,1,Busy()\n'
                       'exten => voll,1,Answer()\n same => n,Set(GROUP(kfx_primary_phone)=active)\n same => n,Wait(60)\n')
        self.p.env['PRAXISHERZ_ASTERISK'] = '/usr/sbin/asterisk'
        a = AnlageHoert(self, self.p)
        # 0. Fast alle Leitungen belegt: Es klingelt bei niemandem, eine Leitung bleibt für Patienten frei
        for _ in range(7):
            a.rx('channel originate Local/voll@ta-test/n application Wait 60')
        self.assertTrue(tk.bis(lambda: a.rx('group show channels').count('kfx_primary_phone') >= 7, 15), 'sieben belegte Leitungen')
        self.assertEqual(self.anruf(a, 'mensch', {}), [])
        self.assertEqual(self.p.php('anruf-stand')['anrufe'][0]['ausgang'], 'belegt')
        a.rx('channel request hangup all')
        self.assertTrue(tk.bis(lambda: '0 active channels' in a.rx('core show channels'), 10))
        self.p.php('anruf-vergessen')
        # 1. Der Patient: Geburtsdatum, dann 3 und noch einmal 3
        g = self.anruf(a, 'mensch', {'geburt': '09031958', 'wahl': '3', 'sicher': '3'})
        self.assertEqual(g, ['gruss', 'geburt', 'termin', 'z-morgen-0480', 'wahl', 'sicher', 'ende_3'])
        s = self.p.php('anruf-stand')
        self.assertEqual((s['anrufe'], s['termine']), ([{'termin': self.termin, 'stand': 'fertig', 'ausgang': 'abgesagt', 'falsch': 0, 'gehoert': 1}], ['abgesagt']))
        self.assertRegex(a.log.read_text(errors='replace'), r'TA_ZIEL "PJSIP/\+?493023125200@kfx-leitung-l1"')
        # 2. Probeanruf ans eigene Telefon: Anrufbeantworter, besetzt, bestätigt; Termine bleiben unberührt
        for wer, tasten, ausgang, letzte in (('band', {}, 'still', 'geburt_nochmal'), ('besetzt', {}, 'nicht_da', None),
                                             ('mensch', {'geburt': '01041950', 'wahl': '1'}, 'bestaetigt', 'ende_1')):
            with self.subTest(wer=wer):
                self.p.php('anruf-probe', '201')
                g = self.anruf(a, wer, tasten)
                self.assertEqual(self.p.php('anruf-stand')['anrufe'][-1]['ausgang'], ausgang)
                self.assertEqual(g[-1] if g else None, letzte)
        self.assertIn('TA_ZIEL "PJSIP/201"', a.log.read_text(errors='replace'))
        self.assertTrue(tk.bis(lambda: '0 active channels' in a.rx('core show channels'), 10), a.rx('core show channels'))
        # 3. Derselbe Anstoß noch einmal: kein zweiter Anruf
        (self.ansage / 'ruf.json').write_text(json.dumps({'format': 1, 'ruf': json.loads((self.p.telefon / 'terminanruf.json').read_text())['ruf'], 'bis': int(time.time()) + 100}))
        self.p.php('anruf-melden')
        time.sleep(1)
        self.assertIn('0 active channels', a.rx('core show channels'))
        # Nichts zur Person im Protokoll der Anlage selbst
        for f in (self.p.telefon / 'asterisk/log').glob('messages*'):
            self.assertNotRegex(f.read_text(errors='replace'), r'23125200|09031958')
        self.assertEqual(list((self.ansage / 'antworten').iterdir()), [])

    def anruf(self, a, wer: str, tasten: dict) -> list[str]:
        a.rx(f'dialplan set global TA_WER {wer}')
        a.tasten, a.gehoert = dict(tasten), []
        self.p.php('anruf-bereit')                           # wie die stündliche Pflege: neue Uhrzeiten nennen
        self.ansagen()
        self.assertEqual(self.p.php('anruf-melden')['stand'], 'ok')
        lauf = self.p.starten('anruf-lauf')
        self.assertTrue(tk.bis((self.ansage / 'ruf.json').is_file, 15), 'kein Anruf fällig')
        self.p.php('anruf-melden')                           # wie der Dienst des Telefons jede Minute
        self.p.lesen(lauf, 90)
        return a.gehoert


class AnlageHoert:
    """Echtes Asterisk, das über die AGI-Befehle mithört und auf der anderen Seite Tasten drückt"""

    def __init__(self, probe, praxis):
        self.tasten, self.gehoert = {}, []
        self.conf, self.log = str(praxis.telefon / 'asterisk/etc/asterisk.conf'), praxis.t / 'agi.log'
        self.prozess = subprocess.Popen(['/usr/sbin/asterisk', '-f', '-n', '-C', self.conf], env=praxis.env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        probe.addCleanup(self.zu)
        if not tk.bis(lambda: 'Asterisk' in self.rx('core show version'), 30, 0.4):
            raise AssertionError('Asterisk startet nicht')
        self.rx('core waitfullybooted')
        for b in (f'logger add channel {self.log} verbose(9)', 'core set verbose 9', 'agi set debug on'):
            self.rx(b)
        z = json.loads((praxis.telefon / 'ami-web.json').read_text())
        self.schloss, self.aus = threading.Lock(), threading.Event()
        import socket
        self.s = socket.create_connection(('127.0.0.1', int(z.get('port', 5038))), 30)
        self.s.sendall(f'Action: Login\r\nUsername: {z["user"]}\r\nSecret: {z["secret"]}\r\nEvents: off\r\n\r\n'.encode())
        self.faden = threading.Thread(target=self._hoeren, daemon=True)
        self.faden.start()

    def rx(self, befehl: str) -> str:
        return subprocess.run(['/usr/sbin/asterisk', '-C', self.conf, '-rx', befehl], capture_output=True, text=True, timeout=30).stdout

    def _hoeren(self) -> None:
        tk.bis(self.log.is_file)
        with self.log.open(encoding='utf-8', errors='replace') as f:
            while not self.aus.is_set():
                z = f.readline()
                if not z:
                    time.sleep(0.02)
                elif m := re.search(r'<Local/([^>;]+@ta-test[^>;]*);1>AGI Rx << STREAM FILE "?([^", ]+)', z):
                    n = Path(m[2]).name
                    self.gehoert.append(n)
                    if t := self.tasten.pop(n, ''):
                        threading.Thread(target=self._druecken, args=(m[1], t), daemon=True).start()

    def _druecken(self, kanal: str, tasten: str) -> None:
        time.sleep(0.4)
        for t in tasten:
            with self.schloss:
                self.s.sendall(f'Action: PlayDTMF\r\nChannel: Local/{kanal};2\r\nDigit: {t}\r\n\r\n'.encode())
            time.sleep(0.35)

    def zu(self) -> None:
        self.aus.set()
        if hasattr(self, 's'):
            self.s.close()
        self.prozess.terminate()
        self.prozess.wait(15)


if __name__ == '__main__':
    unittest.main()
