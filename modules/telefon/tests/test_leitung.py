"""Leitung beim Anbieter mit echtem Asterisk (nur wenn installiert, sonst übersprungen) und einem nachgestellten Anbieter auf 127.0.0.x:
Die Anlage meldet sich nach jeder Störung von selbst wieder an, nennt den Grund, und „Neu verbinden“ meldet sofort neu an. Nur erfundene Daten."""
import json
import os
import signal
import shutil
import socket
import subprocess
import sys
import tempfile
import threading
import time
import unittest
from pathlib import Path
from unittest import mock

MODUL = Path(__file__).resolve().parent.parent
ASTERISK = '/usr/sbin/asterisk'
sys.path.insert(0, str(MODUL / 'lib'))
import anlage  # noqa: E402

KURZ = {'v': 'via', 'f': 'from', 't': 'to', 'i': 'call-id', 'm': 'contact'}
ANTWORT = {'200': 'OK', '403': 'Forbidden', '404': 'Not Found', '503': 'Service Unavailable'}


def frei(port: int) -> bool:
    with socket.socket() as s:
        return s.connect_ex(('127.0.0.1', port)) != 0


class Anbieter(threading.Thread):
    """Nimmt Anmeldungen (REGISTER) an und antwortet mit self.art; „still“ = gar nicht."""

    def __init__(self, ip: str, art: str):
        super().__init__(daemon=True)
        self.s = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
        self.s.bind((ip, 5060))
        self.art, self.zahl = art, 0
        self.start()

    def run(self):
        while True:
            try:
                roh, wer = self.s.recvfrom(65535)
            except OSError:
                return
            if not roh.startswith(b'REGISTER'):
                continue
            self.zahl += 1
            k = {}
            for z in roh.decode('utf-8', 'replace').split('\r\n')[1:]:
                n, _, w = z.partition(':')
                k.setdefault(KURZ.get(n.strip().lower(), n.strip().lower()), w.strip())
            if self.art != 'still':
                gueltig = f'Contact: {k["contact"]};expires=60\r\n' if self.art == '200' else ''
                self.s.sendto((f'SIP/2.0 {self.art} {ANTWORT[self.art]}\r\nVia: {k["via"]}\r\nFrom: {k["from"]}\r\nTo: {k["to"]};tag=x\r\nCall-ID: {k["call-id"]}\r\n'
                               f'CSeq: {k["cseq"]}\r\n{gueltig}Content-Length: 0\r\n\r\n').encode(), wer)


@unittest.skipUnless(Path(ASTERISK).exists() and frei(5038), 'Asterisk fehlt (oder Port 5038 belegt)')
class Leitung(unittest.TestCase):
    ARTEN = {'l1': '503', 'l2': '404', 'l3': '403'}

    def setUp(self):
        self.t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, self.t, True)
        self.daten = self.t / 'daten'
        self.daten.mkdir()
        (self.t / 'austausch').mkdir()
        self.env = {**os.environ, 'PRAXISHERZ_DATEN': str(self.daten), 'PRAXISHERZ_PROGRAMM': str(MODUL), 'PRAXISHERZ_AUSTAUSCH': str(self.t / 'austausch')}
        self.anbieter = {}
        for n, (lid, art) in enumerate(self.ARTEN.items(), 11):
            self.anbieter[lid] = Anbieter(f'127.0.0.{n}', art)
            self.addCleanup(self.anbieter[lid].s.close)

    def aufruf(self, aktion, eingabe=None):
        r = subprocess.run([sys.executable, '-B', str(MODUL / 'lib/anlage.py'), aktion], input=json.dumps(eingabe) if eingabe else '',
                           capture_output=True, text=True, env=self.env, timeout=60)
        return json.loads(r.stdout)

    def rx(self, befehl):
        return subprocess.run([ASTERISK, '-C', str(self.daten / 'asterisk/etc/asterisk.conf'), '-rx', befehl], capture_output=True, text=True, timeout=20).stdout

    def warten(self, was, sekunden=20):
        ende = time.monotonic() + sekunden
        while time.monotonic() < ende:
            if was():
                return True
            time.sleep(0.3)
        return False

    def test_kommt_von_selbst_wieder(self):
        leitung = [{'id': lid, 'name': lid, 'anbieter': 'andere', 'benutzer': f'493012345{n}',
                    'passwort': 'nurtest', 'domain': f'127.0.0.{n}'} for n, lid in enumerate(self.ARTEN, 11)]
        leitung.append({'id': 'l4', 'name': 'ohne Internet', 'anbieter': 'andere', 'benutzer': '4930123459',
                        'passwort': 'nurtest', 'domain': 'sip.example.invalid'})
        self.assertTrue(self.aufruf('anwenden', {'leitungen': leitung, 'telefon': {'leitung_ein': 'l1', 'nummer_ein': '4930123459'},
            'netz': {'lokal': '192.0.2.0/24', 'extern': 'localhost'},
                                                 'praxis': 'Praxis Dr. med. Erika Beispiel'})['ok'])
        conf = self.daten / 'asterisk/etc/pjsip.conf'
        text = conf.read_text()
        self.assertEqual(text.count(anlage.ANMELDEN), 4)
        for alt, neu in (('forbidden_retry_interval=300', 'forbidden_retry_interval=1'), ('fatal_retry_interval=300', 'fatal_retry_interval=1'),
                         ('retry_interval=30\n', 'retry_interval=1\n')):
            text = text.replace(alt, neu)              # Abstände gerafft, alles andere wie im Betrieb
        conf.write_text(text)
        p = subprocess.Popen([ASTERISK, '-f', '-n', '-C', str(self.daten / 'asterisk/etc/asterisk.conf')], env=self.env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        self.addCleanup(p.wait, 15)
        self.addCleanup(p.send_signal, signal.SIGTERM)
        self.assertTrue(self.warten(lambda: 'Asterisk' in self.rx('core show version')))
        self.assertRegex(self.rx('dnsmgr status'), r'(?s)enabled.*Refresh Interval: 60.*Number of entries: [1-9]')     # DynDNS-Name wird laufend aufgelöst
        # Mehr als zehn Fehlversuche: Früher gab die Anlage danach für immer auf, nach 404 sofort
        self.assertTrue(self.warten(lambda: self.anbieter['l1'].zahl > 13 and self.anbieter['l2'].zahl > 3, 50), {k: a.zahl for k, a in self.anbieter.items()})
        s = self.aufruf('status')
        self.assertEqual(s['gruende'], {'l1': '503', 'l2': '404', 'l3': '403', 'l4': 'still'}, s)
        self.anbieter['l1'].art = self.anbieter['l2'].art = '200'
        self.assertTrue(self.warten(lambda: all(self.aufruf('status')['leitungen'][x] == 'Registered' for x in ('l1', 'l2'))))
        self.assertEqual(set(self.aufruf('status')['gruende']), {'l3', 'l4'})
        # „Neu verbinden“ an einer angemeldeten Leitung (steht nach neuer Internetadresse noch als angemeldet da): meldet wirklich neu an
        vorher = self.anbieter['l1'].zahl
        self.assertEqual(self.aufruf('leitung-verbinden', {'id': 'l1'}), {'ok': True, 'angemeldet': True, 'grund': '', 'neustart': False})
        self.assertGreater(self.anbieter['l1'].zahl, vorher)
        self.assertFalse(self.aufruf('leitung-verbinden', {'id': 'gibtsnicht'})['ok'])


class Neustart(unittest.TestCase):
    """Verschlüsselte Leitung, die an der alten Verbindung hängt: Neustart nur dort, von selbst nur ohne Gespräch und ohne Antwort des Anbieters."""

    def verbinden(self, stand, grund, transport='transport-1und1-tls', automatisch=True, gespraech=False):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        (t / 'pjsip.conf').write_text(f'[kfx-leitung-l1-registration]\ntype=registration\ntransport={transport}\nclient_uri=sip:a@b\n')
        befehle = []

        def rx(befehl, timeout=8):
            befehle.append(befehl)
            return 0, f' kfx-leitung-l1-registration/sip:b   kfx-leitung-l1-auth   {stand}\n' if 'registrations' in befehl else ''
        with mock.patch.multiple(anlage, ETC=t, rx=rx, VERBINDEN_WARTEN=0, anmelde_gruende=lambda x: {'l1': grund} if grund else {}, kanaele=lambda: [{}] if gespraech else []):
            r = anlage.leitung_verbinden({'id': 'l1', 'automatisch': automatisch})
        self.assertEqual(r['neustart'], 'core restart when convenient' in befehle)
        self.assertEqual(automatisch, 'pjsip send register kfx-leitung-l1-registration' not in befehle)
        return r['neustart']

    def test_neustart(self):
        self.assertTrue(self.verbinden('Rejected', 'still'))
        self.assertTrue(self.verbinden('Rejected', 'still', automatisch=False, gespraech=True))   # wartet selbst, bis niemand spricht
        self.assertFalse(self.verbinden('Rejected', 'still', gespraech=True))
        self.assertFalse(self.verbinden('Rejected', '403'))
        self.assertFalse(self.verbinden('Rejected', '403', automatisch=False))
        self.assertFalse(self.verbinden('Registered', ''))
        self.assertFalse(self.verbinden('Rejected', 'still', transport='transport-udp', automatisch=False))


if __name__ == '__main__':
    unittest.main()
