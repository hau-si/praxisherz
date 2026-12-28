"""Messwerte für „Schutz prüfen“ (core/lib/praxisherz/schutz.py): alle Programme sind ersetzt, am System wird nichts gelesen."""
import json
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'core' / 'lib'))
from praxisherz import neustart, schutz  # noqa: E402

PLAN = '''Inst libssl3t64 [3.5.0-1] (3.5.0-1ubuntu1 Ubuntu:26.04/resolute-updates, Ubuntu:26.04/resolute-security [amd64])
Inst bash [5.3-1] (5.3-2 Ubuntu:26.04/resolute-updates [amd64])
Conf bash (5.3-2 Ubuntu:26.04/resolute-updates [amd64])
'''


class Schutz(unittest.TestCase):
    def setUp(self):
        d = tempfile.TemporaryDirectory()
        self.addCleanup(d.cleanup)
        self.t = Path(d.name)
        self.antwort = {'findmnt': '/dev/mapper/system\n', 'lsblk': 'lvm\ncrypt\npart\ndisk\n', 'apt-config': 'APT::Periodic::Unattended-Upgrade "1";\n', 'apt-get': PLAN,
                        'needrestart': 'NEEDRESTART-VER: 3.8\nNEEDRESTART-KSTA: 1\n'}
        self.befehle = []
        (self.t / 'uu').touch()
        self.gemeldet = []
        for ziel, name, wert in ((schutz, '_aus', self.aus), (schutz, 'STEMPEL', self.t / 'uu'), (schutz, 'UNATTENDED', self.t / 'uu'), (neustart, 'STATE', self.t / 'stand'),
                                 (neustart, 'kernel_melden', self.gemeldet.append), (neustart, 'nachpruefen', lambda: None)):
            p = mock.patch.object(ziel, name, wert)
            p.start()
            self.addCleanup(p.stop)

    def aus(self, cmd, timeout=60):
        self.befehle.append(cmd)
        return self.antwort.get(Path(cmd[0]).name)

    def werte(self):
        return json.loads((self.t / 'stand' / 'schutz.json').read_text())

    def test_werte(self):
        self.assertTrue(schutz.messen())
        w = self.werte()
        self.assertEqual((w['verschluesselt'], w['ubuntu']['an'], w['ubuntu']['offen'], self.gemeldet), (True, True, 1, []))
        self.assertIn('-s', next(c for c in self.befehle if c[0].endswith('apt-get')))      # nur rechnen, nie installieren

    def test_unbekannt_ist_nie_gut(self):
        self.antwort = {}
        schutz.messen()
        w = self.werte()
        self.assertEqual((w['verschluesselt'], w['ubuntu']['an'], w['ubuntu']['offen']), (None, None, None))

    def test_unverschluesselt_und_alter_kernel(self):
        self.antwort |= {'lsblk': 'part\ndisk\n', 'needrestart': 'NEEDRESTART-KSTA: 3\n', 'apt-config': 'APT::Periodic::Unattended-Upgrade "0";'}
        schutz.messen()
        self.assertEqual((self.werte()['verschluesselt'], self.werte()['ubuntu']['an'], self.gemeldet), (False, False, [True]))

    def test_hoechstens_alle_sechs_stunden(self):
        self.assertEqual([schutz.messen(jetzt=t) for t in (1000, 2000, 1000 + schutz.ALLE)], [True, False, True])
        self.assertTrue(schutz.messen(sofort=True, jetzt=1001 + schutz.ALLE))


if __name__ == '__main__':
    unittest.main()
