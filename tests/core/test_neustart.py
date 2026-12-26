"""Test des Neustart-Dienstes (core/bin/praxisherz-neustart) im Probelauf: es wird nichts wirklich neu gestartet."""
import datetime
import fcntl
import json
import os
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))
from praxisherz import neustart  # noqa: E402

BIN = ROOT / 'core' / 'bin' / 'praxisherz-neustart'


class Neustart(unittest.TestCase):
    def lauf(self, art):
        with tempfile.TemporaryDirectory() as d:
            f = Path(d) / 'neustart.json'
            f.write_text(json.dumps({'art': art}))
            r = subprocess.run([str(BIN), 'anwenden'], capture_output=True, text=True,
                               env={**os.environ, 'PRAXISHERZ_NEUSTART_ANFRAGE': str(f), 'PRAXISHERZ_NEUSTART_PROBE': '1', 'PRAXISHERZ_NEUSTART_STATE': str(Path(d) / 'stand')})
            return r, f.exists()

    def test_dienste(self):
        r, bleibt = self.lauf('dienste')
        self.assertEqual(r.returncode, 0)
        self.assertIn('systemctl restart praxisherz-core-php.service', r.stdout)
        self.assertNotIn('reboot', r.stdout)
        self.assertFalse(bleibt)

    def test_server(self):
        r, bleibt = self.lauf('server')
        self.assertEqual((r.returncode, bleibt), (0, False))
        self.assertIn('reboot', r.stdout)

    def test_neue_anfragen_ohne_neustart(self):
        for art in ('verschieben', 'einstellung'):
            r, bleibt = self.lauf(art)
            self.assertEqual((r.returncode, bleibt, r.stdout), (0, False, ''))

    def test_unbekannt(self):
        r, bleibt = self.lauf('alles')
        self.assertEqual((r.returncode, bleibt), (1, False))
        self.assertEqual(r.stdout, '')


SICHER = """libc6:
  Installed: 2.41-1ubuntu1.2
  Candidate: 2.41-1ubuntu1.2
  Version table:
 *** 2.41-1ubuntu1.2 500
        500 http://archive.example.org/ubuntu resolute-updates/main amd64 Packages
        500 http://security.example.org/ubuntu resolute-security/main amd64 Packages
        100 /var/lib/dpkg/status
     2.41-1ubuntu1 500
        500 http://archive.example.org/ubuntu resolute/main amd64 Packages
"""


def uhr(h, m=0):
    return datetime.datetime(2026, 12, 21, h, m, 20).timestamp()


class Ablauf(unittest.TestCase):
    """Zustände nacheinander; Uhr, Sperren, Paketquellen und der Neustart selbst sind ersetzt."""

    def setUp(self):
        d = tempfile.TemporaryDirectory()
        self.addCleanup(d.cleanup)
        self.t = Path(d.name)
        self.neustarts, self.mails, self.hart, self.weich, self.fehler, self.relevant = 0, [], [], [], [], True
        (self.t / 'boot').write_text('start-1')
        (self.t / 'uptime').write_text('99999 1')
        self.setzen(STATE=self.t / 'stand', NOETIG=self.t / 'reboot-required', BOOT=self.t / 'boot', UPTIME=self.t / 'uptime', DPKG=self.t / 'dpkg',
                    harte_sperren=lambda: list(self.hart), weiche_sperren=lambda: list(self.weich), nicht_gestartet=lambda: list(self.fehler),
                    sicherheitsrelevant=lambda n: self.relevant)
        for ziel, wert in (('praxisherz.meldung.senden', lambda b, t, mail=None: self.mails.append(b) or True),
                           ('praxisherz.module.installed', lambda: {'telefon': {'module': {'id': 'telefon', 'name': 'Telefon'}}})):
            p = mock.patch(ziel, wert)
            p.start()
            self.addCleanup(p.stop)
        self.noetig()

    def setzen(self, **k):
        for n, w in k.items():
            p = mock.patch.object(neustart, n, w)
            p.start()
            self.addCleanup(p.stop)

    def noetig(self, *pakete):
        (self.t / 'reboot-required').write_text('*** System restart required ***')
        (self.t / 'reboot-required.pkgs').write_text('\n'.join(pakete or ('linux-image-7.0.0-12-generic', 'libc6')))

    def starten(self):
        self.neustarts += 1

    def lauf(self, jetzt):
        return neustart.lauf(jetzt, self.starten)

    def hochgefahren(self, n=2, seit=600):
        (self.t / 'boot').write_text(f'start-{n}')
        (self.t / 'uptime').write_text(f'{seit} 1')
        (self.t / 'reboot-required').unlink(missing_ok=True)

    def marke(self):
        return (self.t / 'stand' / neustart.MARKE).exists()

    def test_ankuendigung_dann_neustart_und_pruefung(self):
        s = self.lauf(uhr(14, 9))
        self.assertEqual((s['phase'], s['um'] % 60, self.neustarts, self.marke()), ('angekuendigt', 0, 0, True))
        self.assertTrue(600 <= s['um'] - uhr(14, 9) <= 660)
        self.lauf(s['um'] - 1)
        self.assertEqual(self.neustarts, 0)
        s = self.lauf(s['um'] + 5)
        self.assertEqual((s['phase'], self.neustarts), ('laeuft', 1))
        self.lauf(uhr(14, 21))
        self.assertEqual(self.neustarts, 1)                       # fährt gerade herunter: nicht noch einmal
        self.hochgefahren(seit=60)
        self.assertEqual(self.lauf(uhr(14, 23))['phase'], 'laeuft')      # erst nach vier Minuten urteilen
        self.hochgefahren()
        s = self.lauf(uhr(14, 27))
        self.assertEqual((s['nach']['ok'], 'phase' in s, self.marke(), self.mails), (True, False, False, ['Server neu gestartet']))

    def test_nach_dem_start_fehlt_etwas(self):
        s = self.lauf(uhr(14))
        self.lauf(s['um'])
        self.hochgefahren()
        self.fehler = ['praxisherz-telefon-asterisk.service']
        s = self.lauf(uhr(14, 20))
        self.assertEqual((s['nach']['fehler'], self.mails), (['Modul Telefon'], ['Nach dem Neustart läuft etwas nicht']))

    def test_neustart_kommt_nicht(self):
        s = self.lauf(uhr(14))
        self.lauf(s['um'])
        s = self.lauf(s['um'] + 1900)
        self.assertEqual((s['nach']['ok'], self.mails), (False, ['Neustart des Servers nicht gelungen']))
        self.lauf(uhr(15, 30))
        self.assertEqual(self.neustarts, 1)

    def test_telefonat_haelt_hoechstens_eine_stunde_auf(self):
        s = self.lauf(uhr(14))
        um = s['um']
        self.weich = ['ein Telefonat']
        s = self.lauf(um + 30)
        self.assertEqual((s['phase'], s['wartet_auf'], self.neustarts), ('angekuendigt', 'ein Telefonat', 0))
        self.assertEqual(self.lauf(um + 3500)['phase'], 'angekuendigt')
        self.assertEqual(self.lauf(um + 3600)['phase'], 'ruhig')          # Ankündigung verschwindet
        self.assertEqual(self.lauf(um + 5000)['phase'], 'ruhig')
        self.weich = []
        s = self.lauf(um + 5060)
        self.assertEqual((s['phase'], self.neustarts), ('angekuendigt', 0))      # wieder mit 10 Minuten Vorlauf
        self.lauf(s['um'])
        self.assertEqual(self.neustarts, 1)

    def test_auch_nachts_erst_nach_einer_stunde(self):
        self.weich = ['ein Telefonat']
        um = self.lauf(uhr(3))['um']
        self.assertEqual((self.lauf(um)['wartet_auf'], self.neustarts), ('ein Telefonat', 0))
        self.lauf(um + 3500)
        self.assertEqual(self.neustarts, 0)
        self.hart = ['die Sicherung']                                     # die wird auch dann nicht abgebrochen
        self.assertEqual((self.lauf(um + 3600)['phase'], self.neustarts), ('ruhig', 0))
        self.hart = []
        s = self.lauf(um + 3660)                                          # 4:12 Uhr: nur die Ankündigung wartet nicht mehr auf das Telefonat
        self.assertEqual(s['phase'], 'angekuendigt')
        self.weich = []
        self.lauf(s['um'])
        self.assertEqual(self.neustarts, 1)

    def test_nachts_nach_einer_stunde_trotz_telefonat(self):
        self.weich = ['ein Telefonat']
        um = self.lauf(uhr(3))['um']
        self.lauf(um)
        self.lauf(um + 3600)
        self.assertEqual(self.neustarts, 1)

    def test_sofort_fragt_bei_telefonat_nach(self):
        self.weich = ['ein Telefonat']
        self.assertFalse(neustart.anfrage({'art': 'sofort'}, uhr(14), self.starten))
        s = neustart.laden()
        self.assertEqual((self.neustarts, s['abgelehnt']['grund'], s['abgelehnt']['trotzdem'], 'prueft' in s), (0, 'ein Telefonat', True, False))
        self.hart = ['die Sicherung']
        self.assertFalse(neustart.anfrage({'art': 'sofort', 'trotzdem': True}, uhr(14), self.starten))
        self.assertFalse(neustart.laden()['abgelehnt']['trotzdem'])
        self.hart = []
        self.assertTrue(neustart.anfrage({'art': 'sofort', 'trotzdem': True}, uhr(14), self.starten))
        self.assertEqual(self.neustarts, 1)

    def test_fehler_verschwindet_wenn_alles_wieder_laeuft(self):
        um = self.lauf(uhr(14))['um']
        self.lauf(um)
        self.hochgefahren()
        self.fehler = ['nginx.service']
        self.lauf(uhr(14, 20))
        neustart.nachpruefen()
        self.assertEqual((neustart.laden()['nach']['ok'], neustart.laden()['nach']['fehler']), (False, ['Webserver']))
        self.fehler = []
        self.assertTrue(neustart.anfrage({'art': 'pruefen'}, uhr(15), self.starten))
        self.assertEqual((neustart.laden()['nach']['ok'], len(self.mails)), (True, 1))

    def test_ausgebliebener_neustart_bleibt_rot(self):
        um = self.lauf(uhr(14))['um']
        self.lauf(um)
        self.lauf(um + 1900)
        self.lauf(um + 1960)
        neustart.nachpruefen()
        self.assertFalse(neustart.laden()['nach']['ok'])
        self.hochgefahren()
        neustart.nachpruefen()
        self.assertTrue(neustart.laden()['nach']['ok'])

    def test_verschieben_hoechstens_dreimal(self):
        self.assertFalse(neustart.anfrage({'art': 'verschieben'}, uhr(14), self.starten))
        um = self.lauf(uhr(14))['um']
        for n in range(1, 4):
            self.assertTrue(neustart.anfrage({'art': 'verschieben'}, uhr(14, 1), self.starten))
            self.assertEqual((neustart.laden()['um'], neustart.laden()['verschoben']), (um + n * 3600, n))
        self.assertFalse(neustart.anfrage({'art': 'verschieben'}, uhr(14, 2), self.starten))
        self.lauf(um + 3 * 3600)
        self.assertEqual(self.neustarts, 1)

    def test_nie_schleife(self):
        s = self.lauf(uhr(4))
        self.lauf(s['um'])
        self.hochgefahren()
        self.noetig()
        self.lauf(uhr(5))
        for h in range(5, 16):
            self.assertNotIn('phase', self.lauf(uhr(h, 30)) if h > 5 else {})
        self.assertEqual(self.neustarts, 1)
        self.assertEqual(self.lauf(uhr(16, 30))['phase'], 'angekuendigt')

    def test_einstellung(self):
        neustart.anfrage({'art': 'einstellung', 'wert': 'nachts'}, uhr(14), self.starten)
        self.assertNotIn('phase', self.lauf(uhr(14)))
        self.assertEqual(self.lauf(uhr(2))['phase'], 'angekuendigt')
        neustart.anfrage({'art': 'einstellung', 'wert': 'nie'}, uhr(2, 1), self.starten)
        for m in range(3):
            self.assertNotIn('phase', self.lauf(uhr(4, m)))
        self.assertEqual((self.neustarts, self.mails), (0, ['Neustart des Servers nötig']))
        self.assertFalse(neustart.anfrage({'art': 'einstellung', 'wert': 'immer'}, uhr(3), self.starten))
        self.assertEqual(neustart.laden()['einstellung'], 'nie')

    def test_nicht_sicherheitsrelevant_nur_melden(self):
        self.relevant = False
        s = self.lauf(uhr(14))
        self.assertEqual((s['noetig'], s['sicherheit'], 'phase' in s, self.marke()), (True, False, False, False))
        self.relevant = True
        self.noetig('libssl3t64')
        self.assertEqual(self.lauf(uhr(15))['phase'], 'angekuendigt')

    def test_sofort_nie_mitten_in_der_sicherung(self):
        self.hart = ['die Sicherung']
        self.assertFalse(neustart.anfrage({'art': 'sofort'}, uhr(14), self.starten))
        self.assertEqual((self.neustarts, neustart.laden()['abgelehnt']['grund']), (0, 'die Sicherung'))
        self.hart = []
        self.assertTrue(neustart.anfrage({'art': 'sofort'}, uhr(14), self.starten))
        self.hochgefahren()
        self.lauf(uhr(14, 10))
        self.assertEqual((self.neustarts, self.mails), (1, []))      # von Hand und alles läuft: keine E-Mail

    def test_neuer_kernel_ohne_vermerk_nur_einmal(self):
        (self.t / 'reboot-required').unlink()
        self.assertEqual(self.lauf(uhr(14)), {})
        neustart.kernel_melden(True)
        s = self.lauf(uhr(14))
        self.assertEqual(s['phase'], 'angekuendigt')
        s['um'] = int(__import__('time').time())
        neustart.speichern(s)
        self.lauf(s['um'])
        self.hochgefahren()
        self.lauf(s['um'] + 600)
        neustart.kernel_melden(True)                              # läuft weiter mit dem alten Kernel
        self.assertNotIn('phase', self.lauf(s['um'] + 86400))
        self.assertEqual(self.neustarts, 1)

    def test_gescheiterte_mail_hoechstens_stuendlich(self):
        versuche = []
        with mock.patch('praxisherz.meldung.senden', lambda b, t, mail=None: versuche.append(b)):
            neustart.anfrage({'art': 'einstellung', 'wert': 'nie'}, uhr(2), self.starten)
            for m in range(5):
                self.lauf(uhr(9, m))
        self.assertEqual((len(versuche), self.marke()), (1, True))

    def test_schreibt_nur_bei_aenderung(self):
        self.lauf(uhr(14))
        f = self.t / 'stand' / 'neustart.json'
        os.utime(f, (1, 1))
        self.lauf(uhr(14, 1))
        self.assertEqual(f.stat().st_mtime, 1)


class Herkunft(unittest.TestCase):
    def test_paketquelle(self):
        self.assertIs(neustart.aus_sicherheitsquelle(SICHER), True)
        ohne = '\n'.join(z for z in SICHER.splitlines() if '-security' not in z)
        self.assertIs(neustart.aus_sicherheitsquelle(ohne), False)
        self.assertIsNone(neustart.aus_sicherheitsquelle('\n'.join(z for z in ohne.splitlines() if 'archive' not in z)))
        self.assertIsNone(neustart.aus_sicherheitsquelle(''))

    def test_im_zweifel_ja(self):
        ohne = '\n'.join(z for z in SICHER.splitlines() if '-security' not in z)
        antworten = {'libc6': SICHER, 'bash': ohne, 'fremd': ''}

        def run(cmd, timeout=30):
            return subprocess.CompletedProcess(cmd, 0, antworten[cmd[-1]], '')
        with mock.patch.object(neustart, '_run', run):
            self.assertTrue(neustart.sicherheitsrelevant([]))
            self.assertTrue(neustart.sicherheitsrelevant(['bash', 'libc6']))
            self.assertTrue(neustart.sicherheitsrelevant(['bash', 'fremd']))
            self.assertFalse(neustart.sicherheitsrelevant(['bash']))

    def test_laufende_vorgaenge(self):
        zustand = {'praxisherz-sicherung.service': 'activating', 'apt-daily-upgrade.service': 'activating'}
        with mock.patch.object(neustart, '_run', lambda cmd, timeout=30: subprocess.CompletedProcess(cmd, 3, '\n'.join(zustand.get(n, 'inactive') for n in cmd[2:]), '')), \
                mock.patch.object(neustart, 'DPKG', Path('/gibt/es/nicht')), mock.patch('praxisherz.aufraeumen._restic', lambda: False):
            self.assertEqual(neustart.harte_sperren(), ['die Sicherung', 'ein Update von Ubuntu'])

    def test_vorgaenge_ohne_dienst(self):
        """Installer von Hand und die Wiederherstellung eines ganzen Servers laufen nicht als Dienst: Sperren, Prozessnummer, restic."""
        from praxisherz import module, update
        with tempfile.TemporaryDirectory() as d, mock.patch.object(neustart, '_run', lambda cmd, timeout=30: subprocess.CompletedProcess(cmd, 3, '', '')), \
                mock.patch.object(neustart, 'DPKG', Path('/gibt/es/nicht')), mock.patch.object(update, 'STATE', Path(d) / 'u'), mock.patch.object(module, 'STATE', Path(d) / 'm'), \
                mock.patch.object(update, 'installer_laeuft', lambda: True), mock.patch('praxisherz.aufraeumen._restic', lambda: True):
            (Path(d) / 'm').mkdir()
            with open(Path(d) / 'm' / '.sperre', 'w') as f:
                fcntl.flock(f, fcntl.LOCK_EX)
                self.assertEqual(neustart.harte_sperren(), ['die Installation von Praxisherz', 'die Sicherung', 'ein Update der Module'])
            self.assertNotIn('ein Update der Module', neustart.harte_sperren())
        self.assertIn('> /run/praxisherz-installer.pid', (ROOT / 'installer/install.sh').read_text(encoding='utf-8'))
        self.assertIn("'/run/praxisherz-installer.pid'", (ROOT / 'core/lib/praxisherz/update.py').read_text(encoding='utf-8'))

    def test_vorgaenge_sind_echte_einheiten(self):
        vorlagen = {p.name for p in (ROOT / 'installer' / 'vorlagen').glob('*.service')}
        self.assertLessEqual({n for n in neustart.VORGAENGE if n.startswith('praxisherz-')} - {'praxisherz-virenschutz.service'}, vorlagen)


if __name__ == '__main__':
    unittest.main()
