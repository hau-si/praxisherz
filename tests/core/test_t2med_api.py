"""Sperre der T2med-API (core/lib/praxisherz/t2med_api.py): ab Werk nur GDT, FHIR und Device Flow erst nach dem Code des Herausgebers."""
import json
import sys
import tempfile
import time
import unittest
from pathlib import Path
from unittest import mock

BASIS = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(BASIS / 'core' / 'lib'))
from praxisherz import akte_probe, t2med_api, t2med_geraet  # noqa: E402
from praxisherz import verbindungen as v  # noqa: E402

CODE = 'Nur-fuer-den-Test!'
MODS = [{'module': {'id': m, 'name': m}, 'connections': [{'id': x, 'purpose': 'x', 'required': False} for x in ('t2med', 't2med_geraet')]} for m in ('kasse', 'sono')]
WAHL = {'kasse': {'weg': 'fhir', 'gdt': True, 'aufruf': True, 'ohne': True, 'freigabe': '2027-01-15'}}
T2 = {'base_url': 'https://t2med.example.org:16567/fhir', 'launch_urls': [], 'api_key': 'erfunden', 'ca_pem': '', 'pin': False}


class Sperre(unittest.TestCase):
    def setUp(self):
        t = tempfile.TemporaryDirectory()
        self.addCleanup(t.cleanup)
        d = Path(t.name)
        self.zugang = d / 'zugang'
        self.zugang.mkdir()
        for p in (mock.patch.object(v, 'registry', return_value=MODS), mock.patch.object(v, 'ETC', d / 'etc'), mock.patch.object(v, 'STATE', d / 'stand'),
                  mock.patch.object(v, 'ZUGANG', self.zugang), mock.patch.object(v, 'ABLAGE_PUB', d / 'fehlt.pub'),
                  mock.patch.object(v, 'CHOWN', False), mock.patch.object(v, 'distribute', return_value=[]),
                  mock.patch.object(v, '_group_exists', return_value=True), mock.patch.object(t2med_api, 'PRUEFWERT', t2med_api.pruefwert(CODE))):
            p.start()
            self.addCleanup(p.stop)
        (d / 'etc').mkdir()
        (d / 'stand').mkdir()

    def config(self, **mehr):
        return {**v.load(), 't2med': dict(T2), 't2med_geraet': {'client_id': 'x', 'client_secret': 'y', 'refresh_token': 'z', 'zugang_bis': int(time.time()) + 900},
                't2med_zugang': json.loads(json.dumps(WAHL)), **mehr}

    def test_ab_werk_gesperrt_nur_gdt(self):
        z = v.zugang_von(self.config(), 'kasse')
        self.assertEqual((z['weg'], z['gdt'], z['aufruf'], z['ohne']), ('gdt', True, False, False))
        for unklar in (None, True, 'ja', {'frei': 'ja'}, {'frei': 1}, {}):
            self.assertFalse(t2med_api.frei({'t2med_api': unklar}), unklar)

    def test_code(self):
        for falsch in ('', ' ', CODE.lower(), CODE + 'x', None, 5, 'x' * 5000):
            c = self.config()
            with self.assertRaises(v.Fehler) as e:
                v.dispatch(c, {'action': 't2med-api', 'code': falsch})
            self.assertEqual(str(e.exception), t2med_api.FALSCH)
            self.assertFalse(t2med_api.frei(c))
        c = self.config()
        v.dispatch(c, {'action': 't2med-api', 'code': f' {CODE} '})
        self.assertTrue(t2med_api.frei(v.load()), 'bleibt gespeichert')
        z = v.zugang_von(c, 'kasse')
        self.assertTrue(z['aufruf'] and z['ohne'], 'die frühere Wahl gilt wieder')
        alles = ''.join(p.read_text() for p in (v.ETC / 'konfiguration.json', v.STATE / 'status.json'))
        self.assertNotIn(CODE, alles)
        v.dispatch(c, {'action': 't2med-api', 'sperren': True})
        self.assertFalse(t2med_api.frei(v.load()))

    def test_code_nie_im_quelltext(self):
        text = (BASIS / 'core/lib/praxisherz/t2med_api.py').read_text(encoding='utf-8')
        self.assertRegex(text, r"PRUEFWERT = '[0-9a-f]{64}'")
        self.assertRegex(text, r"SALZ = '[0-9a-f]{32}'")

    def test_auftraege_gesperrt_entfernen_geht(self):
        mehr = [{'action': 't2med-geraet-starten', 'loeschen': True}, {'action': 'pruefen', 'art': 't2med', 'loeschen': True}, {'action': 'pruefen', 'art': 't2med'}]
        for a in [{'action': x} for x in v.NUR_API] + mehr:
            with self.subTest(a=a), self.assertRaises(v.Fehler) as e:
                v.dispatch(self.config(), a)
            self.assertEqual(str(e.exception), t2med_api.GESPERRT)
        c = self.config()
        v.dispatch(c, {'action': 't2med', 'loeschen': True})
        self.assertIsNone(c['t2med'])
        v.dispatch(c, {'action': 't2med-geraet-trennen'})
        self.assertNotIn('refresh_token', c['t2med_geraet'])

    def test_gdt_waehlen_behaelt_fhir_wahl(self):
        c = self.config()
        v.set_zugang(c, {'kasse': {'gdt': True, 'aufruf': False}, 'sono': {'gdt': True, 'aufruf': True, 'ohne': True, 'freigabe': '2027-01-15'}})
        self.assertEqual(c['t2med_zugang']['kasse'], {'weg': 'fhir', 'gdt': True, 'aufruf': True, 'ohne': True, 'freigabe': '2027-01-15'})
        self.assertEqual((c['t2med_zugang']['sono']['aufruf'], c['t2med_zugang']['sono']['ohne']), (False, False), 'gesperrt nichts Neues einschalten')
        v.set_zugang(c, {'kasse': {'gdt': False, 'aufruf': False}})
        self.assertFalse(v.zugang_von(c, 'kasse')['gdt'], 'ganz aus geht auch')

    def test_nur_fhir_bekommt_gdt_als_ersatz(self):
        for roh in ({'weg': 'fhir'}, {'gdt': False, 'aufruf': True}, {'gdt': False, 'aufruf': False, 'ohne': True, 'freigabe': '2027-01-15'}):
            z = v.zugang_von({'t2med_zugang': {'kasse': roh}}, 'kasse')
            self.assertEqual((z['weg'], z['gdt'], z['aufruf'], z['ohne']), ('gdt', True, False, False), roh)
        self.assertFalse(v.zugang_von({'t2med_zugang': {'kasse': {'gdt': False, 'aufruf': False}}}, 'kasse')['gdt'])

    def test_grau_gezeigtes_formular_nach_dem_freischalten(self):
        c = self.config(t2med_api={'frei': True, 'wann': 1})
        v.dispatch(c, {'action': 't2med-zugang', 'grau': True, 'daten': {'kasse': {'gdt': True, 'aufruf': False, 'ohne': False}}})
        self.assertTrue(v.zugang_von(c, 'kasse')['aufruf'] and v.zugang_von(c, 'kasse')['ohne'])
        v.dispatch(c, {'action': 't2med-zugang', 'daten': {'kasse': {'gdt': True, 'aufruf': False, 'ohne': False}}})
        self.assertFalse(v.zugang_von(c, 'kasse')['aufruf'])

    def test_alte_moduldatei_wird_eingezogen(self):
        v.save(self.config())
        (v.ETC / 'module').mkdir()
        (v.ETC / 'module' / 'kasse.json').write_text('{"t2med": {"api_key": "alt"}}')
        with mock.patch.object(akte_probe, 'aufraeumen'):
            v.geraet_lauf()
            v.distribute.assert_called_once()
            (v.ETC / 'module' / 'kasse.json').write_text('{}')
            v.geraet_lauf()
            v.distribute.assert_called_once()

    def test_kein_token_und_keine_anfrage(self):
        c = self.config()
        v.save(c)
        (v.ETC / 't2med-zugang.json').write_text(json.dumps({'token': 'alt', 'bis': int(time.time()) + 900}))
        (self.zugang / 'kasse.json').write_text('{"token": "alt"}')
        with mock.patch.object(t2med_geraet, 'erneuern') as erneuern, mock.patch.object(t2med_geraet, 'abfragen') as abfragen, mock.patch.object(akte_probe, 'aufraeumen'):
            v.geraet_lauf()
            with self.assertRaises(akte_probe.Fehler) as e:
                akte_probe._zugang(v)
        self.assertEqual(str(e.exception), t2med_api.GESPERRT)
        erneuern.assert_not_called()
        abfragen.assert_not_called()
        self.assertFalse((v.ETC / 't2med-zugang.json').exists())
        self.assertNotIn('alt', ''.join(p.read_text() for p in self.zugang.glob('*')))
        self.assertEqual(v.load()['t2med_geraet'].get('refresh_token'), 'z', 'die Anmeldung selbst bleibt gespeichert')


class Verteilen(unittest.TestCase):
    def test_module_bekommen_keine_zugangsdaten(self):
        with tempfile.TemporaryDirectory() as t, mock.patch.object(v, 'registry', return_value=MODS), mock.patch.object(v, 'ETC', Path(t)), mock.patch.object(v, 'CHOWN', False), \
                mock.patch.object(v, '_group_exists', return_value=True), mock.patch.object(v, 'KEYS', Path(t) / 'schluessel'):
            for frei in (False, True):
                c = {**v.load(), 't2med': dict(T2), 't2med_zugang': WAHL, 't2med_api': {'frei': True, 'wann': 1} if frei else {}}
                v.distribute(c)
                d = json.loads((Path(t) / 'module' / 'kasse.json').read_text())
                self.assertEqual('t2med' in d, frei)
                self.assertEqual('erfunden' in json.dumps(d), frei)


if __name__ == '__main__':
    unittest.main()
