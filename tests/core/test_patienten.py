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

    def test_rechte_nie_durch_verweise(self):
        self.p.ordner()
        fremd = self.t / 'fremd'
        fremd.write_text('x')
        fremd.chmod(0o600)
        (self.t / 'patienten' / 'patienten.sqlite').symlink_to(fremd)
        os.link(fremd, self.t / 'patienten' / 'patienten.sqlite-wal')
        os.mkfifo(self.t / 'patienten' / 'patienten.sqlite-shm')
        self.p.ordner()
        self.assertEqual(fremd.stat().st_mode & 0o777, 0o600)


class Dateien(unittest.TestCase):
    def test_schreiben_und_rechte(self):
        from praxisherz import dateien
        with tempfile.TemporaryDirectory() as d:
            t = Path(d)
            fremd = t / 'fremd'
            fremd.write_text('fremd')
            fremd.chmod(0o600)
            o = t / 'ordner'
            o.mkdir()
            for n in ('.a.neu', 'a'):
                (o / n).symlink_to(fremd)
            with open(fremd, 'rb') as q:
                dateien.schreiben(o, 'a', q, 0o640, (os.geteuid(), os.getegid()))
            self.assertFalse((o / 'a').is_symlink())
            self.assertEqual(((o / 'a').read_text(), (o / 'a').stat().st_mode & 0o777), ('fremd', 0o640))
            self.assertEqual(fremd.stat().st_mode & 0o777, 0o600)
            with self.assertRaises(LookupError):
                class Kaputt:
                    def read(self, n):
                        raise LookupError
                dateien.schreiben(o, 'b', Kaputt(), 0o600)
            self.assertEqual(sorted(x.name for x in o.iterdir()), ['.a.neu', 'a'])        # keine Reste
            (t / 'weg').symlink_to(o)
            self.assertFalse(dateien.rechte(t / 'weg', 0o700, None, True))
            self.assertTrue(dateien.rechte(o, 0o2750, None, True))
            self.assertEqual(o.stat().st_mode & 0o7777, 0o2750)


if __name__ == '__main__':
    unittest.main()
