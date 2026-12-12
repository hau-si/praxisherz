"""Test: gestoppte Modul-Dienste werden wieder gestartet (core/lib/praxisherz/module.py, ensure_running)."""
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'core' / 'lib'))
from praxisherz import module as m  # noqa: E402


class Wiederstart(unittest.TestCase):
    def setUp(self):
        self.t = Path(tempfile.mkdtemp())
        (self.t / 'praxisherz-demo-php.service').write_text('[Service]\nType=notify\n')
        (self.t / 'praxisherz-demo-einmal.service').write_text('[Service]\nType=oneshot\n')
        self.calls = []

    def systemctl(self, *args):
        self.calls.append(args)
        code = 3 if args[0] == 'is-active' else 0   # eingeschaltet, aber nicht aktiv
        return subprocess.CompletedProcess(args, code)

    def lauf(self, running=None):
        with mock.patch.object(m, 'UNITS', self.t), mock.patch.object(m, 'installed', return_value={'demo': {}}), \
                mock.patch.object(m, 'read_status', return_value={'running': running}), mock.patch.object(m, '_systemctl', side_effect=self.systemctl), \
                mock.patch.object(m, 'log'):
            return m.ensure_running()

    def test_gestoppten_dienst_starten_einmaldienst_nicht(self):
        self.assertEqual(self.lauf(), ['praxisherz-demo-php.service'])
        self.assertIn(('start', 'praxisherz-demo-php.service'), self.calls)
        self.assertNotIn(('start', 'praxisherz-demo-einmal.service'), self.calls)

    def test_dienstzustaende_und_start(self):
        def antwort(*args):
            self.calls.append(args)
            return subprocess.CompletedProcess(args, 3 if args[0] == 'is-active' else 0)
        with mock.patch.object(m, 'UNITS', self.t), mock.patch.object(m, 'installed', return_value={'demo': {}}), \
                mock.patch.object(m, '_systemctl', side_effect=antwort), mock.patch.object(m, 'log'), \
                mock.patch.object(m, 'read_status', return_value={'installed': [{'id': 'demo'}]}), mock.patch.object(m, 'set_status') as st:
            self.assertEqual(m.service_states(), {'demo': [{'name': 'praxisherz-demo-php.service', 'aktiv': False}]})
            msg = m.service_action('demo', restart=True)
            self.assertIn(('restart', 'praxisherz-demo-php.service'), self.calls)
            self.assertNotIn(('restart', 'praxisherz-demo-einmal.service'), self.calls)
            self.assertIn('neu gestartet', msg)
            self.assertEqual(st.call_args.kwargs['installed'][0]['dienste'][0]['aktiv'], False)
            with self.assertRaises(m.Fehler):
                m.service_action('unbekannt', restart=False)

    def test_dienst_mit_offener_bedingung_zaehlt_nicht(self):
        """Freiwilliger Teil nicht eingerichtet (ConditionPathExists fehlt): kein „teilweise gestoppt“, kein Startversuch."""
        marke = self.t / 'bereit.json'
        (self.t / 'praxisherz-demo-zusatz.service').write_text(f'[Unit]\nConditionPathExists={marke}\n[Service]\nType=simple\n')
        with mock.patch.object(m, 'UNITS', self.t), mock.patch.object(m, 'installed', return_value={'demo': {}}), \
                mock.patch.object(m, '_systemctl', side_effect=self.systemctl):
            self.assertEqual([d['name'] for d in m.service_states()['demo']], ['praxisherz-demo-php.service'])
        self.assertEqual(self.lauf(), ['praxisherz-demo-php.service'])
        self.assertNotIn(('start', 'praxisherz-demo-zusatz.service'), self.calls)
        marke.write_text('{}')
        with mock.patch.object(m, 'UNITS', self.t), mock.patch.object(m, 'installed', return_value={'demo': {}}), \
                mock.patch.object(m, '_systemctl', side_effect=self.systemctl):
            self.assertEqual(len(m.service_states()['demo']), 2)

    def test_oder_bedingungen(self):
        """„|“ = eine der Bedingungen genügt (Whisper eingerichtet oder ohne Whisper); Bedingungen ohne „|“ gelten weiter alle."""
        a, b, c = self.t / 'bereit.json', self.t / 'ohne.json', self.t / 'konfig.toml'
        n = 'praxisherz-demo-oder.service'
        (self.t / n).write_text(f'[Unit]\nConditionPathExists=|{a}\nConditionPathExists=|{b}\nConditionPathExists={c}\n[Service]\nType=simple\n')
        with mock.patch.object(m, 'UNITS', self.t):
            self.assertTrue(m._bedingung_offen(n))
            b.write_text('{}')
            self.assertTrue(m._bedingung_offen(n))      # konfig.toml fehlt noch
            c.write_text('')
            self.assertFalse(m._bedingung_offen(n))
            b.unlink()
            a.write_text('{}')
            self.assertFalse(m._bedingung_offen(n))
            a.unlink()
            self.assertTrue(m._bedingung_offen(n))

    def test_nichts_waehrend_update(self):
        self.assertEqual(self.lauf({'action': 'aktualisieren', 'id': 'demo'}), [])
        self.assertEqual(self.calls, [])


if __name__ == '__main__':
    unittest.main()
