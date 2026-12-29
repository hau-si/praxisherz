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


# Hier ist die T2med-API freigeschaltet; die Sperre prüft test_t2med_api.py
FREI = mock.patch('praxisherz.t2med_api.frei', return_value=True)


def setUpModule():
    FREI.start()


def tearDownModule():
    FREI.stop()


class Pruefen(unittest.TestCase):
    def setUp(self):
        p = mock.patch.object(v, 'registry', return_value=MODS)
        p.start()
        self.addCleanup(p.stop)

    def test_vorgabe_nur_gdt(self):
        z = v.zugang_von({}, 'kasse')
        self.assertEqual(z, {'weg': 'gdt', 'gdt': True, 'aufruf': False, 'ohne': False, 'freigabe': ''})
        # Eine gespeicherte Wahl bleibt, wie sie ist
        c = {}
        v.set_zugang(c, {'kasse': {'gdt': False, 'aufruf': True}})
        self.assertEqual((v.zugang_von(c, 'kasse')['gdt'], v.zugang_von(c, 'kasse')['aufruf']), (False, True))

    def test_auswertung_ab_werk_ohne_aufruf(self):
        # Fenster „Offene Ziffern“: Gesundheitsdaten auf dem Bildschirm nur nach eigener Wahl, gleich in PHP
        z = v.zugang_von({}, 'auswertung')
        self.assertEqual((z['gdt'], z['aufruf'], z['ohne']), (False, False, False))
        self.assertTrue(v.zugang_von({'t2med_zugang': {'auswertung': {'gdt': True, 'aufruf': False}}}, 'auswertung')['gdt'])
        php = (Path(__file__).resolve().parents[2] / 'core/php/T2medZugang.php').read_text()
        self.assertIn("AUS = [" + ', '.join(f"'{x}'" for x in v.ZUGANG_AUS) + "];", php)

    def test_speichern(self):
        c = {}
        v.set_zugang(c, {'kasse': {'weg': 'gdt'}, 'sono': {'weg': 'fhir', 'aufruf': True, 'ohne': True, 'freigabe': '2027-01-15'}})
        self.assertEqual(c['t2med_zugang']['kasse'], {'weg': 'gdt', 'gdt': True, 'aufruf': False, 'ohne': False, 'freigabe': ''})
        self.assertTrue(v.zugang_von(c, 'sono')['ohne'])
        self.assertTrue(v.zugang_von(c, 'sono')['aufruf'])
        self.assertFalse(v.zugang_von(c, 'kasse')['aufruf'])          # GDT: kein Aufruf über FHIR

    def test_ablehnungen(self):
        for d in ({'sono': {'weg': 'fhir', 'ohne': True}},              # ohne Freigabe
                  {'sono': {'weg': 'hl7'}},                              # unbekannter Weg
                  {'sono': {'gdt': 'ja'}},                               # Haken ist kein Text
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

    def test_acht_kombinationen(self):
        # Drei unabhängige Haken: jeder gilt für sich; „weg“ nur abgeleitet (gdt = ausschließlich GDT) für ältere Module
        for gdt in (False, True):
            for aufruf in (False, True):
                for ohne in (False, True):
                    with self.subTest(gdt=gdt, aufruf=aufruf, ohne=ohne):
                        c = {}
                        v.set_zugang(c, {'sono': {'gdt': gdt, 'aufruf': aufruf, 'ohne': ohne, 'freigabe': '2027-01-15'}})
                        z = v.zugang_von(c, 'sono')
                        self.assertEqual((z['gdt'], z['aufruf'], z['ohne']), (gdt, aufruf, ohne))
                        self.assertEqual(z['weg'], 'gdt' if gdt and not aufruf else 'fhir')

    def test_alte_einstellung_nur_gdt(self):
        # Vor den unabhängigen Haken gespeichert (Feld „gdt“ fehlt): weg = gdt heißt NUR GDT, auch mit übrig gebliebenem aufruf = true
        c = {'t2med_zugang': {'sono': {'weg': 'gdt', 'aufruf': True, 'ohne': False, 'freigabe': ''},
                               'kasse': {'weg': 'fhir', 'aufruf': True, 'ohne': True, 'freigabe': '2027-01-15'},
                              'signatur': {'weg': 'fhir', 'aufruf': False, 'ohne': False, 'freigabe': ''}}}
        z = v.zugang_von(c, 'sono')
        self.assertEqual((z['weg'], z['gdt'], z['aufruf'], z['ohne']), ('gdt', True, False, False))
        z = v.zugang_von(c, 'kasse')
        self.assertEqual((z['gdt'], z['aufruf'], z['ohne']), (False, True, True))
        z = v.zugang_von(c, 'signatur')
        self.assertEqual((z['gdt'], z['aufruf'], z['ohne']), (False, False, False))


class Kontakt(unittest.TestCase):
    """Rückfrage vor neuen Kontaktdaten ohne Versionsnummer: eine Einstellung für alle Module, Vorgabe an."""

    def test_vorgabe_und_vermerk(self):
        self.assertEqual(v.kontakt_einstellung({}), {'rueckfrage': True, 'wer': '', 'wann': 0})
        for e in ({'rueckfrage': None}, {'rueckfrage': 0}, {'rueckfrage': 'nein'}, {}):
            self.assertTrue(v.kontakt_einstellung({'t2med_kontakt': e})['rueckfrage'], e)
        c = {}
        with mock.patch.object(v.time, 'time', return_value=1000):
            v.set_kontakt(c, {'rueckfrage': False, 'wer': 'anna'})
        self.assertEqual(v.kontakt_einstellung(c), {'rueckfrage': False, 'wer': 'anna', 'wann': 1000})
        v.set_kontakt(c, {'rueckfrage': False, 'wer': 'berta'})         # nichts geändert: der Vermerk bleibt
        self.assertEqual(c['t2med_kontakt']['wer'], 'anna')
        v.set_kontakt(c, {'rueckfrage': True, 'wer': 'berta'})
        self.assertEqual((c['t2med_kontakt']['rueckfrage'], c['t2med_kontakt']['wer']), (True, 'berta'))

    def test_ablehnungen(self):
        for d in ({}, {'rueckfrage': False}, {'rueckfrage': 0, 'wer': 'anna'}, {'rueckfrage': False, 'wer': ''}, {'rueckfrage': False, 'wer': 'a\nb'},
                  {'rueckfrage': False, 'wer': 'x' * 81}, {'rueckfrage': False, 'wer': 'anna', 'wann': 1}, 'x'):
            c = {}
            with self.subTest(d=d), self.assertRaises(v.Fehler):
                v.set_kontakt(c, d)
            self.assertEqual(c, {})

    def test_speichern_verteilen_und_ueberleben(self):
        with tempfile.TemporaryDirectory() as t:
            t = Path(t)
            mods = [{'module': {'id': m, 'name': m}, 'connections': [{'id': 't2med', 'purpose': 'x', 'required': False}]} for m in ('signatur', 'fragebogen')]
            with mock.patch.object(v, 'ETC', t / 'etc'), mock.patch.object(v, 'STATE', t / 'state'), mock.patch.object(v, 'KEYS', t / 'keys'), \
                    mock.patch.object(v, 'CHOWN', False), mock.patch.object(v, 'registry', return_value=mods), mock.patch.object(v, '_group_exists', return_value=True):
                lies = {}

                def pruefen(erwartet):
                    for m in ('signatur', 'fragebogen'):
                        lies[m] = v.json.loads((t / 'etc' / 'module' / f'{m}.json').read_text(encoding='utf-8'))['t2med']['kontakt_rueckfrage']
                        self.assertIs(lies[m], erwartet)
                v.dispatch(v.load(), {'action': 't2med', 'daten': {'base_url': T2['base_url'], 'api_key': 'erfunden'}})
                v.dispatch(v.load(), {'action': 't2med-zugang', 'daten': {m: {'gdt': False, 'aufruf': True} for m in ('signatur', 'fragebogen')}})
                pruefen(True)
                v.dispatch(v.load(), {'action': 't2med-kontakt', 'daten': {'rueckfrage': False, 'wer': 'anna'}})
                pruefen(False)
                v.dispatch(v.load(), {'action': 't2med', 'daten': {'base_url': T2['base_url'] + '/', 'api_key': ''}})     # FHIR-Verbindung neu gespeichert
                pruefen(False)
                self.assertEqual(v.json.loads((t / 'state' / 'status.json').read_text(encoding='utf-8'))['t2med_kontakt']['wer'], 'anna')
                with self.assertRaises(v.Fehler):
                    v.dispatch(v.load(), {'action': 't2med-kontakt', 'daten': {'rueckfrage': 'aus', 'wer': 'anna'}})
                pruefen(False)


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
        self.assertEqual({k: x for k, x in out['kasse.json']['t2med_zugang'].items() if k != 'ordner'}, {'weg': 'gdt', 'gdt': True, 'aufruf': False, 'ohne': False})
        self.assertEqual(Path(out['kasse.json']['t2med_zugang']['ordner']).name, 'kasse')   # Ergebnisordner des GDT-Wegs
        self.assertNotIn('ordner', out['sono.json']['t2med_zugang'])
        # FHIR ohne Aufruf mit Freigabe: Verbindung und Zugangstoken
        self.assertIn('t2med', out['sono.json'])
        self.assertIn('t2med_geraet', out['sono.json'])
        self.assertEqual(out['sono.json']['t2med_zugang'], {'weg': 'fhir', 'gdt': False, 'aufruf': False, 'ohne': True})
        # Vorgabe ohne eigene Wahl: nur GDT ⇒ weder Zugangsdaten noch Zugangstoken
        self.assertNotIn('t2med', out['signatur.json'])
        self.assertEqual(out['signatur.json']['t2med_zugang']['weg'], 'gdt')
        self.assertNotIn('t2med_geraet', out['signatur.json'])
        self.assertNotIn('t2med_zugang', out['andere.json'])
        self.assertEqual(self.geraet_module, ['sono'])
        # GDT mit „ohne Aufruf“ und Freigabe: Verbindung und Zugangstoken für den Vorrang des Device Flow, dazu der Ergebnisordner
        out2 = self.verteilen({'kasse': {'weg': 'gdt', 'aufruf': False, 'ohne': True, 'freigabe': '2027-01-15'}})
        self.assertIn('t2med', out2['kasse.json'])
        self.assertIn('t2med_geraet', out2['kasse.json'])
        self.assertTrue(out2['kasse.json']['t2med_zugang']['ohne'] and out2['kasse.json']['t2med_zugang']['weg'] == 'gdt' and 'ordner' in out2['kasse.json']['t2med_zugang'])
        self.assertEqual(self.geraet_module, ['kasse'])
        # Alle drei Haken: FHIR-Verbindung, Zugangstoken und Ergebnisordner zugleich; ältere Module lesen weiter weg = fhir
        out3 = self.verteilen({'kasse': {'weg': 'fhir', 'gdt': True, 'aufruf': True, 'ohne': True, 'freigabe': '2027-01-15'}})['kasse.json']
        self.assertTrue('t2med' in out3 and 't2med_geraet' in out3)
        self.assertEqual({k: x for k, x in out3['t2med_zugang'].items() if k != 'ordner'}, {'weg': 'fhir', 'gdt': True, 'aufruf': True, 'ohne': True})
        self.assertIn('ordner', out3['t2med_zugang'])
        # Alte Einstellung des Nutzers: nur GDT, keine FHIR-Zugangsdaten
        out4 = self.verteilen({'kasse': {'weg': 'gdt', 'aufruf': True, 'ohne': False, 'freigabe': ''}})['kasse.json']
        self.assertTrue('t2med' not in out4 and out4['t2med_zugang']['gdt'] and not out4['t2med_zugang']['aufruf'])


if __name__ == '__main__':
    unittest.main()
