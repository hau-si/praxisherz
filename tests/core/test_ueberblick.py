"""Tests für das Einsammeln der Einrichtungs-Überblicke (core/lib/praxisherz/ueberblick.py)."""
import importlib
import json
import os
import shutil
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))


class Ueberblick(unittest.TestCase):
    def setUp(self):
        self.t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, self.t)
        env = {'PRAXISHERZ_UEBERBLICK_STATE': self.t / 'state', 'PRAXISHERZ_UEBERBLICK_MODULES': self.t / 'modules.json', 'PRAXISHERZ_UEBERBLICK_PROGRAMME': self.t / 'opt',
               'PRAXISHERZ_UEBERBLICK_REQUEST': self.t / 'anfrage.json', 'PRAXISHERZ_UEBERBLICK_RUNAS': '0'}
        p = mock.patch.dict(os.environ, {k: str(v) for k, v in env.items()})
        p.start()
        self.addCleanup(p.stop)
        import praxisherz.ueberblick
        self.u = importlib.reload(praxisherz.ueberblick)

    def module(self, mid, script):
        d = self.t / 'opt' / mid / 'current' / 'bin'
        d.mkdir(parents=True)
        (d / 'setup-overview').write_text('#!/bin/sh\n' + script)
        (d / 'setup-overview').chmod(0o755)
        return {'module': {'id': mid, 'name': mid.title()}, 'web': {'path': f'/{mid}'}, 'setup': {'overview': 'bin/setup-overview'}}

    def test_sammeln(self):
        ok = self.module('kasse', """echo '{"items": [{"title": "Schlüssel", "state": "done", "link": "/kasse/einstellungen"}]}'\n""")
        bad = self.module('fax', """echo '{"items": [{"title": "x", "state": "done", "link": "/verwaltung"}], "auskunft": {"fristen": [{"was": "Papierkorb"}]}}'\n""")
        punkte = self.module('punkte', """echo '{"items": 1, "auskunft": {"fristen": [{"was": "Papierkorb"}]}}'\n""")
        broken = self.module('zeit', 'exit 3\n')
        (self.t / 'modules.json').write_text(json.dumps({'modules': [ok, bad, punkte, broken, {'module': {'id': 'ohne'}, 'setup': {'overview': None}}]}))
        (self.t / 'state').mkdir()
        (self.t / 'state' / 'alt.json').write_text('{}')
        (self.t / 'anfrage.json').write_text('{}')
        self.assertEqual(self.u.collect(), 4)
        k = json.loads((self.t / 'state' / 'kasse.json').read_text())
        self.assertEqual(k['items'], [{'title': 'Schlüssel', 'state': 'done', 'hint': '', 'link': '/kasse/einstellungen', 'optional': False}])
        f = json.loads((self.t / 'state' / 'fax.json').read_text())
        self.assertEqual((f['fehler'], f['items'][0]['link'], f['auskunft']['fristen'][0]['was']), ('', '', 'Papierkorb'), 'ein fremder Link kostet nur diesen Link')
        z = json.loads((self.t / 'state' / 'punkte.json').read_text())
        self.assertTrue(z['fehler'] and z['auskunft'], 'Auskunft gilt auch, wenn die Punkte ungültig sind')
        self.assertIn('Fehler 3', json.loads((self.t / 'state' / 'zeit.json').read_text())['fehler'])
        self.assertFalse((self.t / 'state' / 'alt.json').exists(), 'Überblick eines entfernten Moduls bleibt liegen')
        self.assertFalse((self.t / 'anfrage.json').exists())

    def test_format(self):
        for bad in ('[]', '{"items": 1}', '{"items": [{"title": "x", "state": "fertig"}]}', '{"items": [{"state": "done"}]}',
                    json.dumps({'items': [{'title': 'x', 'state': 'done'}] * 31})):
            with self.subTest(bad), self.assertRaises(ValueError):
                self.u.check_output(bad, '/kasse')
        out = self.u.check_output('{"items": [{"title": "  a\\u0007b ", "state": "open", "hint": "h"}]}', '/kasse')
        self.assertEqual(out[0]['title'], 'ab')
        for link in ('/verwaltung/verbindungen?v=ki', '/kasse/../verwaltung', 'https://example.org', '/kasse2'):
            self.assertEqual(self.u.check_output(json.dumps({'items': [{'title': 'x', 'state': 'open', 'link': link}]}), '/kasse')[0]['link'], '')
        self.assertIs(out[0]['optional'], False)
        out = self.u.check_output('{"items": [{"title": "x", "state": "open", "optional": true}, {"title": "y", "state": "open", "optional": "ja"}]}', '/kasse')
        self.assertEqual([i['optional'] for i in out], [True, False])   # freiwillige Punkte bleiben freiwillig (blaue Zahl an der Kasse)


    def test_auskunft(self):
        d = {'items': [], 'auskunft': {'fristen': [{'was': 'Papierkorb', 'nach': '7 Tagen', 'link': '/kasse/a#b'}, {'was': '', 'nach': 'x'},
                                                     'kein Objekt', {'was': 'Fremd', 'link': '/verwaltung/module'}],
             'ki': [{'aufgabe': 'Lesen', 'anbieter': 'Rechner', 'extern': 'ja', 'an': 1}],
             'mails': [{'was': 'Warnung', 'an': ['praxis@example.org', 'kein-mail', 5], 'noetig': True}]}}
        a = self.u.check_auskunft(json.dumps(d), '/kasse')
        self.assertEqual(a['fristen'], [{'was': 'Papierkorb', 'nach': '7 Tagen', 'link': '/kasse/a#b'}, {'was': 'Fremd', 'nach': '', 'link': ''}])
        self.assertEqual((a['ki'][0]['extern'], a['ki'][0]['an']), (None, False))
        self.assertEqual(a['mails'], [{'was': 'Warnung', 'an': ['praxis@example.org'], 'noetig': True, 'hinweis': '', 'link': ''}])
        self.assertIsNone(self.u.check_auskunft('{"items": []}', '/kasse'))


if __name__ == '__main__':
    unittest.main()
