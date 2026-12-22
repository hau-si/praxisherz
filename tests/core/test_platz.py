"""Warnung vor voller Festplatte (core/lib/praxisherz/platz.py): Schwelle wie in PHP, eine E-Mail je Unterschreitung."""
import importlib
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))
GB = 1 << 30
FAELLE = [(9.9, 50), (10, 50), (10, 101), (15, 200), (20, 200), (99, 1000), (100, 1001), (99, 990), (300, 8000), (3, 3)]


class Platz(unittest.TestCase):
    def setUp(self):
        d = tempfile.TemporaryDirectory()
        self.addCleanup(d.cleanup)
        self.t = Path(d.name)
        env = {'PRAXISHERZ_VERB_ETC': self.t / 'etc', 'PRAXISHERZ_VERB_STATE': self.t / 'state', 'PRAXISHERZ_VERB_CHOWN': '0'}
        p = mock.patch.dict(os.environ, {k: str(v) for k, v in env.items()})
        p.start()
        self.addCleanup(p.stop)
        import praxisherz.platz
        import praxisherz.sicherung
        import praxisherz.verbindungen
        self.vb = importlib.reload(praxisherz.verbindungen)
        self.p = importlib.reload(praxisherz.platz)
        for n in ('etc', 'state'):
            (self.t / n).mkdir()
        self.config = {'mail': {'art': 'smtp', 'absender': 'praxis@example.org'}, 'grenzen': {'mail': 'leitung@example.org'}}
        for ziel, ersatz in ((self.vb, {'load': lambda: self.config}), (praxisherz.sicherung, {'settings': lambda: self.einst, 'PRAXISHERZ_ETC': self.t / 'nix'})):
            for name, wert in ersatz.items():
                q = mock.patch.object(ziel, name, wert)
                q.start()
                self.addCleanup(q.stop)
        self.einst = {'mail_an': ['technik@example.org']}
        self.weg = []

    def mail(self, zugang, an, betreff, text):
        self.weg.append((an, betreff, text))

    def test_je_unterschreitung_eine_mail(self):
        knapp, gut = (4 * GB, 100 * GB), (40 * GB, 100 * GB)
        self.assertEqual(self.p.lauf(self.mail, gut), '')
        self.assertEqual([self.p.lauf(self.mail, knapp) for _ in range(3)], ['gewarnt', 'knapp', 'knapp'])
        self.p.lauf(self.mail, gut)
        self.einst = {}
        self.assertEqual(self.p.lauf(self.mail, knapp), 'gewarnt')
        self.assertEqual([a for a, _, _ in self.weg], [['technik@example.org'], ['leitung@example.org']])
        self.assertIn('4', self.weg[0][2])

    def test_schwankung_um_die_schwelle_eine_mail(self):
        for frei in (9.9, 10.1, 9.9, 11.9, 9.5):
            self.p.lauf(self.mail, (int(frei * GB), 100 * GB))
        self.assertEqual(len(self.weg), 1)
        self.p.lauf(self.mail, (int(12.1 * GB), 100 * GB))
        self.assertEqual(self.p.lauf(self.mail, (9 * GB, 100 * GB)), 'gewarnt')

    def test_ohne_empfaenger_oder_versand_spaeter_erneut(self):
        def kaputt(*a):
            raise self.vb.Fehler('x')
        self.assertEqual(self.p.lauf(kaputt, (GB, 100 * GB)), 'knapp')
        self.assertEqual(self.p.lauf(self.mail, (GB, 100 * GB)), 'gewarnt')
        (self.t / 'state' / 'platz-gewarnt').unlink()
        self.config['mail'] = None
        self.assertEqual(self.p.lauf(self.mail, (GB, 100 * GB)), 'knapp')

    @unittest.skipUnless(shutil.which('php'), 'php fehlt')
    def test_schwelle_wie_in_php(self):
        code = ('require $argv[1]; echo json_encode(array_map(fn($x) => \\Praxisherz\\Core\\SystemStatus::knapp($x[0] * 1073741824, $x[1] * 1073741824), json_decode($argv[2])));')
        aus = subprocess.run(['php', '-r', code, str(ROOT / 'core/php/SystemStatus.php'), json.dumps(FAELLE)], capture_output=True, text=True, check=True).stdout
        self.assertEqual(json.loads(aus), [self.p.knapp(f * GB, g * GB) for f, g in FAELLE])

    def test_einheit_wird_eingerichtet(self):
        text = (ROOT / 'installer/install.sh').read_text()
        self.assertIn('"$vorlagen/praxisherz-platz.service" "$vorlagen/praxisherz-platz.timer"', text)
        self.assertTrue(re.search(r'systemctl enable --now .*praxisherz-platz\.timer', text))


if __name__ == '__main__':
    unittest.main()
