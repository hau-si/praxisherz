"""Zentrale Löschfristen: Verteilen (verbindungen.py), Auskunft und Zählen (ueberblick.py), Ruhen nach dem Zurückspielen, gleiche Regeln in PHP und Python,
und Wächter über die fristen.json der Module. Oberste Regel: Ohne Zutun ändert sich keine Frist, im Zweifel wird nichts gelöscht."""
import importlib.util
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import time
import unittest
from datetime import datetime
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
sys.path[:0] = [str(ROOT / 'core' / 'lib'), str(ROOT / 'tests')]
from fristen_attrappe import attrappe  # noqa: E402
from praxisherz import sicherung, ueberblick, verbindungen as v  # noqa: E402

VORLAGE = ROOT / 'modules/beispiel/lib/fristen.py'
_spec = importlib.util.spec_from_file_location('ph_fristen', VORLAGE)
F = importlib.util.module_from_spec(_spec)
_spec.loader.exec_module(F)

TAG = 86400
STAND = 'ab' * 16
EINHEITEN = ('tage', 'monate', 'jahre', 'quartale')
# Was vor den zentralen Fristen galt (0 = nie gelöscht). Ein Update ohne Zutun darf keine Frist ändern: Diese Zahlen ändern sich nur mit Auftrag des Herausgebers.
VORGABEN = {
    'basis': {'hausbesuche': (90, 'tage'), 'ausdruck': (12, 'monate'), 'ausdruck-ersetzt': (14, 'tage'), 'ausdruck-wartend': (14, 'tage'), 'besuchsdoku': (30, 'tage'),
              'kontaktliste': (90, 'tage'), 'notruf': (30, 'tage'), 'ziffern': (9, 'quartale'), 'unterwegs-touren': (90, 'tage'), 'kartenprotokoll': (7, 'tage'),
              'schliessungen': (60, 'tage'), 'vertretungsanfragen': (60, 'tage')},
    'telefon': {'erledigt': (7, 'tage'), 'papierkorb': (7, 'tage'), 'ton': (14, 'tage'), 'statistik': (24, 'monate'), 'kurzverlauf': (12, 'monate'), 'wahlprotokoll': (30, 'tage')},
    'dokumente': {'akte': (14, 'tage'), 'erledigt': (30, 'tage'), 'papierkorb': (7, 'tage'), 'entwuerfe': (30, 'tage'), 'werbung': (30, 'tage'), 'absender': (730, 'tage'),
                  'faxe': (90, 'tage'), 'mailanhaenge': (30, 'tage')},
    'doku': {'uebertragen': (7, 'tage'), 'aufgaben': (7, 'tage'), 'offen': (30, 'tage')},
    'kalender': {'termine': (14, 'tage'), 'warteliste': (7, 'tage'), 'wochenzahlen': (24, 'monate'), 'zaehler': (12, 'monate'),
                 'sperren': (12, 'monate'), 'terminlinks': (45, 'tage')},
    'kasse': {'rechnungen': (14, 'tage'), 'nicht_erkannt': (7, 'tage'), 'besuche': (90, 'tage'), 'buchhaltung_pdf': (100, 'tage'), 'laborauftraege': (90, 'tage'),
              'vertraege': (730, 'tage')},
    'signatur': {'vorgaenge': (30, 'tage'), 'einwilligungen': (1, 'jahre')},
    'fragebogen': {'abgelegt': (30, 'tage'), 'abgelaufen': (30, 'tage'), 'zurueckgezogen': (7, 'tage'), 'ohne_patient': (90, 'tage'), 'scores_verlauf': (730, 'tage'),
                   'scores_angaben': (730, 'tage')},
    'sono': {'bilder': (0, 'monate'), 'geholt': (7, 'tage'), 'fehler': (30, 'tage')},
    'qm': {'kuehl_werte': (5, 'jahre'), 'brett': (1, 'jahre'), 'teamecke': (1, 'jahre'), 'diskussionen': (2, 'jahre'), 'nachweise': (10, 'jahre')},
    'tasks': {'notizen': (30, 'tage'), 'nachrichten': (90, 'tage'), 'wahl': (400, 'tage'), 'auftraege': (30, 'tage'), 'bestellungen': (180, 'tage'), 'erledigt': (3, 'jahre')},
    'personal': {'antraege': (1, 'jahre'), 'zeiten': (0, 'jahre'), 'verbandbuch': (5, 'jahre'), 'lehrpraxis': (10, 'jahre'), 'bewerbungen': (183, 'tage'),
                 'verdacht': (30, 'tage')},
    'auswertung': {'quartale': (0, 'jahre'), 'bogenangaben': (10, 'jahre')},
}


def berlin(text: str) -> int:
    return int(datetime.fromisoformat(text).replace(tzinfo=F.ZONE).timestamp())


def php(code: str, *arg: str, eingabe: str = '') -> str:
    cmd = ['php', '-d', 'date.timezone=UTC', '-r', "require 'core/php/modul/Praxisherz.php'; " + code, '--', *arg]
    r = subprocess.run(cmd, cwd=ROOT, input=eingabe, capture_output=True, text=True, timeout=60)
    assert r.returncode == 0, r.stdout + r.stderr
    return r.stdout


def beschreibungen() -> dict:
    aus = {m.parent.name: json.loads(m.read_text(encoding='utf-8')) for m in sorted((ROOT / 'modules').glob('*/fristen.json'))}
    if shutil.which('php'):
        aus['basis'] = json.loads(php("require 'core/php/Fristen.php'; echo json_encode(Praxisherz\\Core\\Fristen::BASIS);"))
    return aus


class Verteilen(unittest.TestCase):
    def setUp(self):
        self.t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, self.t)
        for name, wert in {'ETC': self.t, 'STATE': self.t / 'stand', 'KEYS': self.t / 'keys', 'FRISTEN': self.t / 'fristen.json', 'FRISTEN_RUHEN': self.t / 'fristen-ruhen',
                           'CHOWN': False, '_group_exists': lambda g: True,
                           'registry': lambda: [{'module': {'id': 'ohne', 'name': 'Ohne'}},
                                                {'module': {'id': 'sono', 'name': 'Sono'}, 'connections': [{'id': 'zeiten', 'purpose': '', 'required': False}]}]}.items():
            p = mock.patch.object(v, name, wert)
            p.start()
            self.addCleanup(p.stop)

    def config(self):
        return {'t2med': None, 'mail': None, 'ablage': []}

    def paket(self, **werte):
        return {'format': 1, 'stand': STAND, 'werte': {k.replace('__', '.'): w for k, w in werte.items()}}

    def modul(self, mid: str) -> dict:
        return json.loads((self.t / 'module' / f'{mid}.json').read_text())

    def test_pruefen(self):
        gut = {'wert': 30, 'ab': 0, 'vorher': None}
        v.fristen_pruefen(self.paket(kalender__termine=gut, telefon__ton={'wert': 0, 'ab': 1_800_000_000, 'vorher': 14}))
        for werte in ({'termine': gut}, {'Kalender.termine': gut}, {'kalender.termine\n': gut}, {'a.b.c': gut}, {'kalender.termine': 30}, {'kalender.termine': {'wert': 30}},
                      {'kalender.termine': {**gut, 'mehr': 1}}, *({'kalender.termine': {**gut, 'wert': w}} for w in (-1, 1_000_000_000, 36501, True, 7.5, '7', None)),
                      {'kalender.termine': {**gut, 'ab': -1}}, {'kalender.termine': {**gut, 'ab': True}}, {'kalender.termine': {**gut, 'vorher': -1}},
                      {'kalender.termine': {**gut, 'vorher': False}}, {f'kalender.t{i}': gut for i in range(301)}, [], None):
            with self.subTest(str(werte)[:80]), self.assertRaises(v.Fehler):
                v.fristen_pruefen({'format': 1, 'stand': STAND, 'werte': werte})
        for d in (None, [], {}, {**self.paket(), 'format': 2}, {**self.paket(), 'format': True}, {**self.paket(), 'stand': ''}, {**self.paket(), 'fremd': 1}):
            with self.subTest(str(d)[:80]), self.assertRaises(v.Fehler):
                v.fristen_pruefen(d)

    def test_auftrag(self):
        d = self.paket(kalender__termine={'wert': 30, 'ab': 0, 'vorher': None})
        v._handle(json.dumps({'action': 'fristen', 'daten': d}).encode())
        for mid in ('ohne', 'sono'):                    # auch ein Modul ohne Verbindungen, und jedes bekommt alle Werte
            self.assertEqual(self.modul(mid)['fristen'], {**d, 'ruht': False})
        status = json.loads((v.STATE / 'status.json').read_text())
        self.assertEqual((status['fristen'], status['fristen_fehler'], status['letzte']['ok']), ({'stand': STAND, 'ruht': False}, None, True))
        self.assertEqual(v.FRISTEN.stat().st_mode & 0o777, 0o600)
        # Unveränderte Werte schreiben nichts
        with mock.patch.object(v.os, 'replace') as r:
            v.distribute(self.config())
        r.assert_not_called()
        # Ein falscher Auftrag ändert nichts und wird gemeldet
        v._handle(json.dumps({'action': 'fristen', 'daten': self.paket(x={'wert': 1, 'ab': 0, 'vorher': None})}).encode())
        self.assertEqual(self.modul('sono')['fristen']['werte'], d['werte'])
        self.assertIn('Aufbau', json.loads((v.STATE / 'status.json').read_text())['fristen_fehler']['meldung'])

    def test_ohne_zutun(self):
        v.distribute(self.config())
        self.assertEqual(self.modul('ohne')['fristen'], {'format': 1, 'stand': '', 'werte': {}, 'ruht': False})

    def test_im_zweifel_ruht(self):
        for inhalt in ('{', '[]', '{"format": 1, "stand": "x", "werte": {}}'):
            v.FRISTEN.write_text(inhalt)
            self.assertTrue(v.fristen_fuer_module()['ruht'], inhalt)
        v.set_fristen(self.paket())
        self.assertFalse(v.fristen_fuer_module()['ruht'])
        v.FRISTEN_RUHEN.write_text('1\n')
        v.distribute(self.config())
        self.assertTrue(self.modul('sono')['fristen']['ruht'])

    def test_aeltere_basis_verliert_nichts(self):
        # Eine ältere Basis schreibt konfiguration.json ohne die Fristen neu: Sie stehen deshalb in einer eigenen Datei.
        d = self.paket(telefon__ton={'wert': 0, 'ab': 0, 'vorher': None})
        v.set_fristen(d)
        with mock.patch.object(v.t2med_geheim, 'sichern', side_effect=lambda etc, c: c):
            v.save(self.config())
        self.assertNotIn('fristen', json.loads((self.t / 'konfiguration.json').read_text()))
        self.assertEqual(v.fristen_fuer_module()['werte'], d['werte'])


class Zurueckspielen(unittest.TestCase):
    def test_ruhen(self):
        with tempfile.TemporaryDirectory() as t:
            sicherung._fristen_ruhen(Path(t))                       # ohne Ordner der Basis: nichts
            self.assertEqual(os.listdir(t), [])
            (Path(t) / 'core').mkdir()
            sicherung._fristen_ruhen(Path(t))
            self.assertRegex((Path(t) / 'core/fristen-ruhen').read_text(), r'^\d+\n$')
        self.assertEqual(v.FRISTEN_RUHEN, v.DATEN / 'core' / sicherung.FRISTEN_RUHEN)
        self.assertIn(f"RUHEN = '{sicherung.FRISTEN_RUHEN}'", (ROOT / 'core/php/Fristen.php').read_text())


class Zaehlen(unittest.TestCase):
    """ueberblick.py: Zusatzfelder der Auskunft und wann gezählt wird."""
    ZEILE = {'was': 'Termine', 'nach': '14 Tagen', 'link': '', 'kennung': 'kalender.termine', 'einheit': 'tage', 'wert': 14, 'vorgabe': 14, 'min': 1, 'max': 0, 'unbegrenzt': True,
             'sicherung': True, 'fest': '', 'hinweis': '', 'wie': '', 'nicht_kuerzer_als': [], 'nicht_laenger_als': ['kalender.sperren'],
             'zahlen': {'anzahl': 3, 'bytes': 900, 'je_tag': 20, 'alter': 13, 'weg': {'7': 2}}}

    def pruefen(self, **anders):
        return ueberblick.check_auskunft(json.dumps({'auskunft': {'fristen': [{**self.ZEILE, **anders}]}}), '/kalender', 'kalender')['fristen'][0]

    def test_zeile(self):
        self.assertEqual(self.pruefen(), self.ZEILE)
        self.assertIsNone(self.pruefen(wert=None)['wert'])
        schlicht = {'was': 'Termine', 'nach': '14 Tagen', 'link': ''}
        for anders in ({'kennung': 'kasse.termine'}, {'kennung': 'termine'}, {'kennung': 5}, {'einheit': 'wochen'}, {'wert': 0}, {'wert': -1}, {'wert': True},
                       {'vorgabe': '14'}, {'min': None}):
            with self.subTest(anders):
                self.assertEqual(self.pruefen(**anders), schlicht)
        z = self.ZEILE['zahlen']
        for zahlen in ({**z, 'anzahl': -1}, {**z, 'anzahl': None}, {**z, 'bytes': 1.5}, {**z, 'je_tag': True}, {**z, 'weg': {'x': 1}}, {**z, 'weg': {'7': -1}},
                       {**z, 'weg': []}, 7):
            with self.subTest(zahlen):
                self.assertIsNone(self.pruefen(zahlen=zahlen)['zahlen'])
        self.assertIsNone(self.pruefen(zahlen={**z, 'je_tag': None})['zahlen']['je_tag'])

    def test_php_prueft_gleich(self):
        if not shutil.which('php'):
            self.skipTest('php fehlt')
        for anders in ({}, {'wert': None}, {'kennung': 'kasse.termine'}, {'wert': 0}, {'vorgabe': '14'}, {'zahlen': {'anzahl': -1, 'weg': {}}},
                       {'zahlen': {'anzahl': 0, 'weg': {}}}):
            z = {**self.ZEILE, **anders}
            aus = php("require 'core/php/Fristen.php'; "
                      "echo json_encode(Praxisherz\\Core\\Fristen::zeile(json_decode($argv[1], true), 'kalender'), JSON_FORCE_OBJECT);", json.dumps(z))
            erwartet = {k: x for k, x in self.pruefen(**anders).items() if k not in ('was', 'nach', 'link')}
            listen = {k: {str(i): e for i, e in enumerate(x)} if isinstance(x, list) else x for k, x in erwartet.items()}
            self.assertEqual(json.loads(aus), listen, anders)

    def test_takt(self):
        with tempfile.TemporaryDirectory() as o:
            t = Path(o)
            haken = t / 'opt/kalender/current/haken'
            haken.parent.mkdir(parents=True)
            zeile = json.dumps({**self.ZEILE, 'zahlen': 'ZAHLEN'}).replace('"ZAHLEN"', '%s')
            haken.write_text('#!/bin/sh\necho x >> "' + str(t / 'laeufe') + '"\n[ -n "$PRAXISHERZ_ZAHLEN" ] && echo z >> "' + str(t / 'gezaehlt') + '"\n'
                             '[ -n "$PRAXISHERZ_ZAHLEN" ] && [ -f "' + str(t / 'kaputt') + '" ] && exit 1\n'
                             'Z=null; [ -n "$PRAXISHERZ_ZAHLEN" ] && Z=\'{"anzahl": 5, "weg": {}}\'\n'
                             "printf '{\"items\": [], \"auskunft\": {\"fristen\": [" + zeile.replace("'", '') + "]}}' \"$Z\"\n")
            haken.chmod(0o755)
            (t / 'modules.json').write_text(json.dumps({'modules': [{'module': {'id': 'kalender'}, 'web': {'path': '/kalender'}, 'setup': {'overview': 'haken'}}]}))
            uhr = [1_800_000_000.0]

            def lauf(zahlen: bool | None = None) -> dict:
                if zahlen is not None:
                    (t / 'anfrage.json').write_text(json.dumps({'zahlen': zahlen}))
                ueberblick.collect()
                return json.loads((t / 'state/kalender.json').read_text())

            def gezaehlt() -> int:
                return (t / 'gezaehlt').read_text().count('z')
            with mock.patch.multiple(ueberblick, STATE=t / 'state', MODULES=t / 'modules.json', PROGRAMS=t / 'opt', REQUEST=t / 'anfrage.json', RUNAS=False), \
                    mock.patch.object(ueberblick.time, 'time', lambda: uhr[0]):
                self.assertEqual(lauf()['auskunft']['fristen'][0]['zahlen']['anzahl'], 5)
                uhr[0] += 7200
                self.assertEqual(lauf()['auskunft']['fristen'][0]['zahlen']['anzahl'], 5, 'die letzten Zahlen bleiben stehen')
                lauf(False)
                self.assertEqual(gezaehlt(), 1, 'ohne offene Seite nur täglich')
                lauf(True)
                self.assertEqual(gezaehlt(), 2)
                uhr[0] += 600
                lauf(True)
                self.assertEqual(gezaehlt(), 2, 'höchstens einmal je Stunde')
                uhr[0] += TAG
                lauf()
                self.assertEqual(gezaehlt(), 3)
                (t / 'kaputt').write_text('')
                uhr[0] += TAG
                d = lauf()
                self.assertEqual((d['fehler'], d['auskunft']['fristen'][0]['zahlen']['anzahl']), ('', 5), 'am Zählen scheitert der Überblick nicht')
                uhr[0] += 900
                lauf()
                self.assertEqual(gezaehlt(), 4, 'kein neuer Versuch alle 15 Minuten')


class Regeln(unittest.TestCase):
    """Dieselben Beispiele in PHP und Python."""
    BESCHREIBUNG = {'t': {'was': 'x', 'einheit': 'tage', 'vorgabe': 14, 'min': 7}, 'm': {'was': 'x', 'einheit': 'monate', 'vorgabe': 12},
                    'j': {'was': 'x', 'einheit': 'jahre', 'vorgabe': 3},
                    'q': {'was': 'x', 'einheit': 'quartale', 'vorgabe': 9}, 'nie': {'was': 'x', 'einheit': 'monate', 'vorgabe': 0},
                    'fest': {'was': 'x', 'einheit': 'tage', 'vorgabe': 2, 'fest': 'Grund'}, 'wie': {'was': 'x', 'einheit': 'tage', 'vorgabe': 30, 'wie': 'fremd.frist'},
                    'krumm': {'vorgabe': 3}}

    def faelle(self):
        jetzt = berlin('2027-03-31 10:00:00')
        e = lambda w, ab=0, vorher=None: {'wert': w, 'ab': ab, 'vorher': vorher}    # noqa: E731
        gut = lambda **w: {'format': 1, 'werte': w, 'ruht': False}                   # noqa: E731
        staende = [gut(), {**gut(), 'ruht': True}, None, {**gut(), 'format': 2}, {**gut(), 'werte': 5}, {'format': 1, 'werte': {}}]
        staende += [{**gut(), 'werte': {**{f'x.{k}': w for k in 'tmjq'}, 'x.fest': w, 'fremd.frist': w}}
                    for w in (e(30), e(0), e(3), e(9, jetzt + 5, 40), e(9, jetzt, 40), e(9, jetzt + 5), e(9, jetzt + 5, 0), {'wert': 9}, e(-1), e(True), e('9'), None)]
        for stand in staende:
            for name in [*self.BESCHREIBUNG, 'fehlt']:
                for bisher in (None, 0, 5, 60):
                    yield [stand, name, bisher, jetzt]
        for zeit in ('2028-02-29 00:10:00', '2027-01-01 00:00:00', '2027-10-31 23:30:00', '2027-03-28 03:30:00', '2027-05-31 12:00:00', '2026-12-31 23:59:59'):
            for name, bisher in (('t', None), ('t', 155), ('m', 1), ('m', 24), ('j', None), ('q', None), ('q', 1)):
                yield [gut(), name, bisher, berlin(zeit)]

    def test_gleich(self):
        if not shutil.which('php'):
            self.skipTest('php fehlt')
        faelle = list(self.faelle())
        aus = json.loads(php("""[$b, $f] = json_decode(file_get_contents('php://stdin'), true); ini_set('error_log', '/dev/null');
            echo json_encode(array_map(function ($x) use ($b) { [$s, $n, $bis, $jetzt] = $x; $r = new PraxisherzFristen('x', $b, $s);
                try { $w = $r->wert($n, $bis, $jetzt); } catch (InvalidArgumentException) { $w = 'fehlt'; }
                return [$w, $r->grenze($n, $bis, $jetzt), $r->tag($n, $bis, $jetzt)]; }, $f));""", eingabe=json.dumps([self.BESCHREIBUNG, faelle])))
        with mock.patch.object(F.sys, 'stderr'):
            for fall, erwartet in zip(faelle, aus, strict=True):
                stand, name, bisher, jetzt = fall
                r = F.Fristen('x', self.BESCHREIBUNG, stand)
                try:
                    w = r.wert(name, bisher, jetzt)
                except KeyError:
                    w = 'fehlt'
                self.assertEqual([w, r.grenze(name, bisher, jetzt), r.tag(name, bisher, jetzt)], erwartet, fall)

    def test_lesen(self):
        jetzt = berlin('2027-03-31 10:00:00')
        with mock.patch.object(F.sys, 'stderr'), tempfile.TemporaryDirectory() as o:
            datei = Path(o) / 'fristen.json'
            datei.write_text(json.dumps(self.BESCHREIBUNG))
            for werte, grenze in (({}, 14), ({'telefon.t': 30}, 30), ({'telefon.t': 0}, None), (None, None), ('{', None), ('{"fristen": []}', None), ('{"zeiten": {}}', None)):
                with attrappe(werte):
                    self.assertEqual(F.fuer('telefon', datei).grenze('t', jetzt=jetzt), None if grenze is None else jetzt - grenze * TAG, werte)
            with attrappe({}, ruht=True):
                self.assertIsNone(F.fuer('telefon', datei).grenze('t'))
                self.assertEqual(F.fuer('telefon', datei).text('t'), '14 Tage')

    def test_warnt_einmal_am_tag(self):
        with tempfile.TemporaryDirectory() as o, mock.patch.object(F.sys, 'stderr') as e:
            for _ in range(3):
                F._gewarnt.clear()                       # jedes Mal wie ein neuer Prozess
                self.assertIsNone(F.Fristen('x', self.BESCHREIBUNG, None, Path(o) / 'merker').grenze('t'))
            self.assertEqual(sum('fehlen' in str(c) for c in e.write.call_args_list), 1)
        self.assertLess(time.time() - 60, time.time())


class Beschreibungen(unittest.TestCase):
    """Wächter über core/php/Fristen.php und modules/<id>/fristen.json."""

    def setUp(self):
        self.alle = beschreibungen()

    def test_aufbau(self):
        felder = {'was': str, 'nach': str, 'einheit': str, 'vorgabe': int, 'min': int, 'max': int, 'unbegrenzt': bool, 'nicht_kuerzer_als': list, 'nicht_laenger_als': list,
                  'wie': str, 'fest': str, 'hinweis': str, 'sicherung': bool}
        for mid, d in self.alle.items():
            for name, r in d.items():
                with self.subTest(f'{mid}.{name}'):
                    self.assertRegex(f'{mid}.{name}', r'^[a-z0-9-]{1,30}\.[a-z0-9_-]{1,40}$')
                    self.assertEqual(set(r) - set(felder), set(), 'unbekanntes Feld')
                    for f, art in felder.items():
                        self.assertIs(type(r.get(f, art())), art, f)
                    self.assertTrue(r.get('was') and len(r['was']) <= 120)
                    self.assertIn(r.get('einheit'), EINHEITEN)
                    for f in ('hinweis', 'fest'):
                        self.assertLessEqual(len(r.get(f, '')), 300)
                    vorgabe, unten, oben = r['vorgabe'], r.get('min', 1), r.get('max', 0)
                    self.assertGreaterEqual(unten, 1)
                    self.assertTrue(vorgabe == 0 or vorgabe >= unten, 'Vorgabe unter der Untergrenze')
                    self.assertTrue(oben == 0 or 0 < vorgabe <= oben, 'Vorgabe über der Obergrenze')
                    if r.get('unbegrenzt'):
                        self.assertEqual(oben, 0, 'unbegrenzt und eine Obergrenze zugleich')
                    elif not r.get('fest') and not r.get('wie'):
                        self.assertTrue(oben and r.get('hinweis'), 'nicht unbegrenzt: Obergrenze und Grund (hinweis) nennen')
                    for k in [*r.get('nicht_kuerzer_als', []), *r.get('nicht_laenger_als', []), *([r['wie']] if r.get('wie') else [])]:
                        m, n = k.split('.')
                        if m in self.alle:                   # das andere Modul beschreibt seine Fristen vielleicht noch nicht
                            self.assertIn(n, self.alle[m], f'Verweis auf {k}')
                            if k == r.get('wie'):
                                self.assertEqual(self.alle[m][n]['einheit'], r['einheit'])

    def test_vorgaben_unveraendert(self):
        for mid, d in self.alle.items():
            if mid == 'beispiel':
                continue
            for name, r in d.items():
                with self.subTest(f'{mid}.{name}'):
                    if name in VORGABEN.get(mid, {}):
                        self.assertEqual((r['vorgabe'], r['einheit']), VORGABEN[mid][name], 'Ein Update darf keine Frist ändern')
                    elif not r.get('fest') and not r.get('wie'):
                        self.fail('neue Frist: bisherigen Wert in VORGABEN eintragen')

    def test_im_code_benutzt(self):
        for mid, d in self.alle.items():
            ordner = ROOT / 'core/php' if mid == 'basis' else ROOT / 'modules' / mid
            quellen = [p for p in ordner.rglob('*') if p.is_file() and not p.is_symlink() and p.stat().st_size < 2_000_000 and p.suffix in ('.php', '.py', '')
                       and not {'tests', 'vendor', '__pycache__', 'kienzlefon', 'node_modules', 'public'} & set(p.relative_to(ordner).parts[:-1])
                       and p.name not in ('Auskunft.php', 'Fristen.php', 'fristen.py', 'Praxisherz.php', 'UebersichtSeite.php')]
            text = '\n'.join(t for t in (p.read_text(encoding='utf-8', errors='replace') for p in quellen) if re.search('fristen', t, re.I))
            if mid == 'beispiel' or (mid == 'basis' and not re.search(r'\bnew Fristen\(', text)):
                continue                                     # das Beispiel löscht nichts; die Basis ist noch nicht angebunden
            for name, r in d.items():
                if not r.get('fest'):
                    with self.subTest(f'{mid}.{name}'):
                        self.assertTrue(re.search(rf"['\"]{re.escape(name)}['\"]", text), 'beschrieben, aber nirgends zum Löschen benutzt')
            for name in re.findall(r"fristen\([^()]*\)->(?:grenze|tag|wert|text|endet|sicher)\('([a-z0-9_-]+)'", text):
                self.assertIn(name, d, f'{mid}: im Code benutzt, aber nicht beschrieben')

    def test_gleiche_kopie(self):
        for p in (ROOT / 'modules').glob('*/lib/fristen.py'):
            self.assertEqual(p.read_bytes(), VORLAGE.read_bytes(), f'{p}: gleich halten mit modules/beispiel/lib/fristen.py')


if __name__ == '__main__':
    unittest.main()
