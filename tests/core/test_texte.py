"""Verbindung „texte“ (Praxis → Texte und Signatur) in core/lib/praxisherz/verbindungen.py: Aufbau prüfen, nur an anmeldende Module verteilen;
Meldung der bisherigen Texte über die Auskunft der Module."""
import json
import re
import sys
import tomllib
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))
from praxisherz import manifest, ueberblick, verbindungen as v  # noqa: E402

TEXT = {'id': 'm0000001', 'titel': 'E-Rezept', 'text': 'Guten Tag', 'art': 'rezept', 'wege': ['sms'], 'orte': ['telefon']}
PAKET = {'format': 1, 'stand': 'ab' * 16, 'praxis': {'name': 'Praxis Beispiel', 'telefon': '030 000000'}, 'liste': [TEXT], 'signatur': 'Ihr Team',
         'fest': {'rechnung_mail': {'betreff': 'Ihre Rechnung', 'text': 'Anbei'}}, 'rueck': 5, 'nennen': ['name'], 'uebernommen': ['telefon']}


class Texte(unittest.TestCase):
    def test_pruefen(self):
        c = {}
        v.set_texte(c, dict(PAKET))
        self.assertEqual(c['texte']['liste'], [TEXT])
        for bad in ({**PAKET, 'format': 2}, {**PAKET, 'stand': 'x'}, {**PAKET, 'fremd': 1}, {**PAKET, 'liste': 'nein'}, {**PAKET, 'liste': [1]},
                    {**PAKET, 'rueck': 31}, {**PAKET, 'rueck': '5'}, {**PAKET, 'rueck': True}, {**PAKET, 'nennen': ['alles']}, {**PAKET, 'nennen': 'name'}, 'nein'):
            with self.assertRaises(v.Fehler):
                v.set_texte({}, bad)

    def test_auftrag_von_vor_dem_update(self):
        c = {}
        v.set_texte(c, {k: w for k, w in PAKET.items() if k != 'nennen'})
        self.assertEqual(c['texte']['nennen'], [])

    def test_felder_wie_php(self):
        php = (ROOT / 'core' / 'php' / 'Texte.php').read_text(encoding='utf-8')
        m = re.search(r'function paket\(.*?\n    \}\n', php, re.S)
        self.assertIsNotNone(m)
        felder = {f for f in v.TEXTE_FELDER if f"'{f}'" in m.group(0)}
        self.assertEqual(felder, set(v.TEXTE_FELDER))
        self.assertEqual(set(PAKET), set(v.TEXTE_FELDER))
        block = re.search(r"const NENNEN = \[\n(.*?)\n    \];", php, re.S)
        self.assertEqual(set(re.findall(r"^        '([a-z]+)' => \[", block.group(1), re.M)), v.TEXTE_NENNEN)

    def test_verteilen(self):
        c = {'t2med': None, 'mail': None, 'ablage': []}
        v.set_texte(c, dict(PAKET))
        mods = [{'module': {'id': 'telefon'}, 'connections': [{'id': 'texte'}]}, {'module': {'id': 'andere'}, 'connections': [{'id': 'mail'}]}]
        with mock.patch.object(v, '_write') as w, mock.patch.object(v, 'registry', return_value=mods), mock.patch.object(v, '_group_exists', return_value=True), \
                mock.patch.object(v, 'KEYS', Path('/nonexistent-keys')), mock.patch.object(Path, 'exists', return_value=True), \
                mock.patch.object(Path, 'is_dir', return_value=False):
            v.distribute(c)
        written = {Path(call.args[0]).name: call.args[1] for call in w.call_args_list}
        self.assertEqual(written['telefon.json']['texte']['signatur'], 'Ihr Team')
        self.assertNotIn('texte', written['andere.json'])
        self.assertIn('texte', manifest.CONNECTIONS)

    def test_module_melden_sich_an(self):
        # Wer die Texte der Praxis nutzt, meldet die Verbindung an und verlangt die passende Schnittstelle.
        for mid in ('telefon', 'dokumente', 'kasse', 'fragebogen'):
            m = tomllib.loads((ROOT / 'modules' / mid / 'module.toml').read_text(encoding='utf-8'))
            self.assertIn('texte', [c['id'] for c in m['connections']], mid)
            self.assertGreaterEqual(int(m['module']['core_api']), 18, mid)

    def test_auskunft(self):
        gut = {'texte': {'liste': [TEXT], 'signatur': 'x'}}
        self.assertEqual(ueberblick.check_auskunft(json.dumps({'auskunft': gut}), '/telefon')['texte'], gut['texte'])
        self.assertEqual(ueberblick.check_auskunft(json.dumps({'auskunft': {'texte': {'liste': None, 'signatur': ''}}}), '/telefon')['texte'], {'liste': None, 'signatur': ''})


if __name__ == '__main__':
    unittest.main()
