"""Verbindung „arbeitsplatz“ (core/lib/praxisherz/verbindungen.py): Ordner je Modul für Hinweise an einzelne Arbeitsplätze."""
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'core' / 'lib'))
from praxisherz import manifest, verbindungen as v  # noqa: E402


class Verbindung(unittest.TestCase):
    def test_verteilen(self):
        self.assertIn('arbeitsplatz', manifest.CONNECTIONS)
        with tempfile.TemporaryDirectory() as t:
            t = Path(t)
            mods = [{'module': {'id': 'telefon'}, 'connections': [{'id': 'arbeitsplatz'}]}, {'module': {'id': 'andere'}, 'connections': [{'id': 'mail'}]}]
            with mock.patch.object(v, '_write') as w, mock.patch.object(v, 'registry', return_value=mods), mock.patch.object(v, '_group_exists', return_value=True), \
                    mock.patch.object(v, 'CHOWN', False), mock.patch.object(v, 'KEYS', Path('/nonexistent-keys')), mock.patch.object(v, 'ETC', t / 'etc'), \
                    mock.patch.object(v, 'ARBEITSPLATZ_SPOOL', t / 'arbeitsplatz'), mock.patch.object(v, 'save'), mock.patch.object(Path, 'exists', return_value=True):
                v.distribute({'t2med': None, 'mail': None, 'ablage': []})
            written = {Path(call.args[0]).name: call.args[1] for call in w.call_args_list}
            self.assertEqual(written['telefon.json']['arbeitsplatz'], {'ordner': str(t / 'arbeitsplatz' / 'telefon')})
            self.assertTrue((t / 'arbeitsplatz' / 'telefon').is_dir())
            self.assertEqual((t / 'arbeitsplatz' / 'telefon').stat().st_mode & 0o7777, 0o2770)
            self.assertNotIn('arbeitsplatz', written['andere.json'])


if __name__ == '__main__':
    unittest.main()
