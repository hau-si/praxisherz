"""Zugang je Modul zu T2med (core/lib/praxisherz/verbindungen.py): FHIR mit/ohne Aufruf oder GDT, „ohne Aufruf“ nur mit Freigabe."""
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'core' / 'lib'))
from praxisherz import verbindungen as v  # noqa: E402

MODS = [{'module': {'id': 'kasse'}, 'connections': [{'id': 't2med'}, {'id': 't2med_geraet'}]},
        {'module': {'id': 'sono'}, 'connections': [{'id': 't2med'}, {'id': 't2med_geraet'}]},
        {'module': {'id': 'signatur'}, 'connections': [{'id': 't2med'}, {'id': 't2med_geraet'}]},
        {'module': {'id': 'andere'}, 'connections': [{'id': 'mail'}]}]
T2 = {'base_url': 'https://t2med.example.org:16567/aps/fhir/api/r4', 'api_key': 'erfunden'}


class Pruefen(unittest.TestCase):
    def setUp(self):
        p = mock.patch.object(v, 'registry', return_value=MODS)
        p.start()
        self.addCleanup(p.stop)

    def test_vorgabe_fhir_mit_aufruf_ohne_nicht(self):
        z = v.zugang_von({}, 'kasse')
        self.assertEqual(z, {'weg': 'fhir', 'aufruf': True, 'ohne': False, 'freigabe': ''})

    def test_speichern(self):
        c = {}
        v.set_zugang(c, {'kasse': {'weg': 'gdt'}, 'sono': {'weg': 'fhir', 'aufruf': True, 'ohne': True, 'freigabe': '2027-01-15'}})
        self.assertEqual(c['t2med_zugang']['kasse'], {'weg': 'gdt', 'aufruf': False, 'ohne': False, 'freigabe': ''})
        self.assertTrue(v.zugang_von(c, 'sono')['ohne'])
        self.assertTrue(v.zugang_von(c, 'sono')['aufruf'])
        self.assertFalse(v.zugang_von(c, 'kasse')['aufruf'])          # GDT: kein Aufruf über FHIR

    def test_ablehnungen(self):
        for d in ({'sono': {'weg': 'fhir', 'ohne': True}},              # ohne Freigabe
                  {'sono': {'weg': 'hl7'}},                              # unbekannter Weg
                  {'sono': {'freigabe': '15.01.2027'}},                  # Datum falsch
                  {'sono': {'weg': 'fhir', 'mehr': 1}},                  # unbekannter Schlüssel
                  {'andere': {'weg': 'fhir'}},                           # Modul ohne T2med
                  'kein dict'):
            with self.subTest(d=d), self.assertRaises(v.Fehler):
                v.set_zugang({}, d)

    def test_ohne_bei_gdt_als_zusatz(self):
        # Seit Basis beta.361: „ohne Aufruf“ mit Freigabe auch bei GDT (Rückschrieb zuerst über den Device Flow, GDT als Grundstufe)
        c = {'t2med_zugang': {'sono': {'weg': 'gdt', 'aufruf': True, 'ohne': True, 'freigabe': '2027-01-15'}}}
        self.assertTrue(v.zugang_von(c, 'sono')['ohne'])
        self.assertFalse(v.zugang_von(c, 'sono')['aufruf'])
        c['t2med_zugang']['sono']['freigabe'] = ''
        self.assertFalse(v.zugang_von(c, 'sono')['ohne'], 'nur mit Freigabe')


class Verteilen(unittest.TestCase):
    def verteilen(self, zugang: dict) -> dict:
        config = {'t2med': T2, 'mail': None, 'ablage': [], 't2med_geraet': {'client_id': 't2demo'}, 't2med_zugang': zugang}
        with tempfile.TemporaryDirectory() as t:
            t = Path(t)
            with mock.patch.object(v, '_write') as w, mock.patch.object(v, 'registry', return_value=MODS), mock.patch.object(v, '_group_exists', return_value=True), \
                    mock.patch.object(v, 'CHOWN', False), mock.patch.object(v, 'KEYS', Path('/nonexistent-keys')), mock.patch.object(v, 'ETC', t / 'etc'), \
                    mock.patch.object(v, 'ARBEITSPLATZ_SPOOL', t / 'spool'), \
                    mock.patch.object(v, 'save'), mock.patch.object(Path, 'exists', return_value=True), mock.patch.object(v, 'geraet_verteilen'):
                v.distribute(config)
                self.geraet_module = v._geraet_module(config)
        return {Path(call.args[0]).name: call.args[1] for call in w.call_args_list}

    def test_verteilung_nach_wahl(self):
        out = self.verteilen({'kasse': {'weg': 'gdt', 'aufruf': False, 'ohne': False, 'freigabe': ''},
                              'sono': {'weg': 'fhir', 'aufruf': False, 'ohne': True, 'freigabe': '2027-01-15'}})
        # GDT: keine FHIR-Zugangsdaten, nur die Wahl
        self.assertNotIn('t2med', out['kasse.json'])
        self.assertNotIn('t2med_geraet', out['kasse.json'])
        self.assertEqual({k: x for k, x in out['kasse.json']['t2med_zugang'].items() if k != 'ordner'}, {'weg': 'gdt', 'aufruf': False, 'ohne': False})
        self.assertEqual(Path(out['kasse.json']['t2med_zugang']['ordner']).name, 'kasse')   # Ergebnisordner des GDT-Wegs
        self.assertNotIn('ordner', out['sono.json']['t2med_zugang'])
        # FHIR ohne Aufruf mit Freigabe: Verbindung und Zugangstoken
        self.assertIn('t2med', out['sono.json'])
        self.assertIn('t2med_geraet', out['sono.json'])
        self.assertEqual(out['sono.json']['t2med_zugang'], {'weg': 'fhir', 'aufruf': False, 'ohne': True})
        # Vorgabe: FHIR mit Aufruf, ohne Aufruf nicht freigegeben ⇒ kein Zugangstoken
        self.assertIn('t2med', out['signatur.json'])
        self.assertNotIn('t2med_geraet', out['signatur.json'])
        self.assertNotIn('t2med_zugang', out['andere.json'])
        self.assertEqual(self.geraet_module, ['sono'])
        # GDT mit „ohne Aufruf“ und Freigabe: Verbindung und Zugangstoken für den Vorrang des Device Flow, dazu der Ergebnisordner
        out2 = self.verteilen({'kasse': {'weg': 'gdt', 'aufruf': False, 'ohne': True, 'freigabe': '2027-01-15'}})
        self.assertIn('t2med', out2['kasse.json'])
        self.assertIn('t2med_geraet', out2['kasse.json'])
        self.assertTrue(out2['kasse.json']['t2med_zugang']['ohne'] and out2['kasse.json']['t2med_zugang']['weg'] == 'gdt' and 'ordner' in out2['kasse.json']['t2med_zugang'])
        self.assertEqual(self.geraet_module, ['kasse'])


if __name__ == '__main__':
    unittest.main()
