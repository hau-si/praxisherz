"""Patientenverzeichnis der Basis: Ordner und Rechte (core/lib/praxisherz/patienten.py)."""
import importlib
import os
import shutil
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))


class Ordner(unittest.TestCase):
    def setUp(self):
        self.t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, self.t, True)
        env = {'PRAXISHERZ_PATIENTEN_DATA': str(self.t / 'patienten'), 'PRAXISHERZ_PATIENTEN_SPOOL': str(self.t / 'spool'),
               'PRAXISHERZ_PATIENTEN_CHOWN': '0'}
        p = mock.patch.dict(os.environ, env)
        p.start()
        self.addCleanup(p.stop)
        import praxisherz.patienten as pat
        self.p = importlib.reload(pat)

    def test_ordner(self):
        self.p.ordner()
        self.assertEqual(oct((self.t / 'patienten').stat().st_mode & 0o7777), oct(0o2750))
        self.assertEqual(oct((self.t / 'spool').stat().st_mode & 0o7777), oct(0o3770))
        (self.t / 'patienten').rmdir()
        (self.t / 'patienten').symlink_to(self.t / 'spool')
        with self.assertRaises(RuntimeError):
            self.p.ordner()

    def test_einrichten_setzt_rechte(self):
        self.p.ordner()
        datei = self.t / 'patienten' / 'patienten.sqlite'
        datei.write_bytes(b'')
        datei.chmod(0o600)
        self.p.einrichten()
        self.assertEqual(datei.stat().st_mode & 0o777, 0o640)


if __name__ == '__main__':
    unittest.main()
