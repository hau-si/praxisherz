"""Karte „Medikamente und Impfungen“ (core/lib/praxisherz/akte_lesen.py): Medikationsplan und Impfungen eines Patienten aus der eAkte.

Nachgebautes T2med wie beim Probelesen (test_akte_probe). Texte nach dem Muster des Testpatienten vom 25.12.2026, nur erfundene Personen und Chargen.
"""
import contextlib
import datetime
import io
import json
import os
import re
import sys
import time
import unittest
import urllib.parse
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).resolve().parent))
import test_akte_probe as tp  # noqa: E402

K = tp.K
AUFTRAG = {'art': 'patient', 'nummer': '4711', 'nachname': 'Müller-Test', 'vorname': 'Max', 'geburtsdatum': '1970-04-01', 'nur_neues': False}
PLAN = 'Paracetamol AL 500 Tabletten (1-0-0-0)<br/>Ibuprofen AbZ 600 mg Filmtabletten (bis zu 4x/Tag)'
GEHEIM = 'Geheimtext-Befund'


def person(pid='pat-1', nummer='4711', **mehr):
    return {**tp.patient(pid, **mehr), 'identifier': [{'system': 'https://fhir.t2med.de/identifier/patientennummer', 'value': nummer}, {'system': 'x', 'value': '1'}]}


def impfung(tag, stoff='Flucelvax', gegen='Influenza', charge='TST101A', **mehr):
    return tp.eintrag('Impfung', tag, f'Impfung mit {stoff} gegen {gegen} (Ch.B. {charge}) Injektionsort: Unbekannt', id=f'i-{tag}-{gegen}', **mehr)


def vor(jahre, tage=0):
    h = datetime.date.today() - datetime.timedelta(days=tage)
    return h.replace(year=h.year - jahre, day=min(h.day, 28)).isoformat()


# Hier ist die T2med-API freigeschaltet; die Sperre prüft test_t2med_api.py
FREI = mock.patch('praxisherz.t2med_api.frei', return_value=True)


def setUpModule():
    FREI.start()


def tearDownModule():
    FREI.stop()


class Akte(tp.Nachbau):
    def setUp(self):
        super().setUp()
        import praxisherz.akte_lesen
        self.al = praxisherz.akte_lesen
        patch = mock.patch.object(self.al, 'ap', self.ap)       # das neu geladene Modul mit dem Ordner dieses Tests
        patch.start()
        self.addCleanup(patch.stop)
        self.eintraege = []
        self.schalten()
        tp.T2med.antworten['suche'] = (200, tp.bundle(person(), total=1))
        # Antwort je Zeitraum, wie T2med filtert (Anfang und Ende eingeschlossen)
        fall = self

        def do_get(h):
            pfad = h.path.removeprefix('/fhir')
            tp.T2med.anfragen.append((pfad, dict(h.headers)))
            if '$eakte' not in pfad:
                return h._senden(*tp.T2med.antworten['suche'])
            q = {k: v[0] for k, v in urllib.parse.parse_qs(pfad.split('?')[1]).items()}
            fertig = fall.antwort(q) if fall.antwort else None
            return h._senden(*(fertig or (200, tp.bundle(*[e for e in fall.eintraege if q['start'] <= e['date'][:10] <= q['end']]))))
        self.antwort = None
        p2 = mock.patch.object(tp.T2med, 'do_GET', do_get)
        p2.start()
        self.addCleanup(p2.stop)

    def schalten(self, **mehr):
        c = self.vb.load()
        self.vb.dispatch(c, {'action': 't2med-akte', 'daten': {'an': False, 'freigabe': '', 'test': ['4711'], **mehr}})

    def lesen(self, **mehr):
        """Auftrag ausführen; liefert Ergebnis und Zwischenstände, prüft dabei: keine Ausgabe, kein Auftrag bleibt."""
        self.teile = []
        echt = self.ap._ablegen

        def ablegen(kennung, daten, uid, chown, art='ergebnis'):
            if art == 'teil':
                self.teile.append(json.loads(json.dumps(daten)))
            echt(kennung, daten, uid, chown, art)
        (self.d / f'auftrag-{K}.json').write_text(json.dumps({**AUFTRAG, **mehr}))
        aus = io.StringIO()
        with mock.patch.object(self.ap, '_ablegen', ablegen), contextlib.redirect_stdout(aus), contextlib.redirect_stderr(aus):
            self.assertEqual(self.ap.lauf(), 1)
        self.assertEqual(aus.getvalue(), '', 'nichts ins Protokoll')
        self.assertFalse((self.d / f'auftrag-{K}.json').exists())
        return json.loads((self.d / f'ergebnis-{K}.json').read_text())

    def zeitraeume(self):
        return [tuple(re.search(r'start=([0-9-]+)&end=([0-9-]+)', p).groups()) for p, _ in tp.T2med.anfragen if '$eakte' in p]

    def test_plan_und_impfungen_sonst_nichts(self):
        self.eintraege = [tp.eintrag('Medikationsplan', vor(0, 40), 'Alt 5 mg (1-0-0-0)', id='p1'), tp.eintrag('Medikationsplan', vor(0, 2), PLAN, id='p2'),
                          impfung(vor(0, 30)), impfung(vor(2), 'Encepur Erwachsene', 'FSME', 'TST204'), impfung(vor(9), 'Boostrix Polio', 'TdaP-IPV', 'TST330'),
                          tp.eintrag('Befund', vor(0, 1), f'{GEHEIM} Impfung und Medikationsplan besprochen', id='b1'),
                          impfung(vor(0, 5), charge='FALSCH', status='entered-in-error')]
        e = self.lesen()
        self.assertEqual((e['stand'], e['rest'], e['weitere']), ('fertig', '', False))
        self.assertEqual([p['text'] for p in e['plan']], ['Paracetamol AL 500 Tabletten (1-0-0-0)\nIbuprofen AbZ 600 mg Filmtabletten (bis zu 4x/Tag)'],
                         'nur der jüngste Plan, wörtlich')
        self.assertEqual([i['text'] for i in e['impfungen']], [f'Impfung mit {s} gegen {g} (Ch.B. {c}) Injektionsort: Unbekannt' for s, g, c in (
            ('Flucelvax', 'Influenza', 'TST101A'), ('Encepur Erwachsene', 'FSME', 'TST204'), ('Boostrix Polio', 'TdaP-IPV', 'TST330'))])
        self.assertNotIn(GEHEIM, json.dumps(e), 'andere Einträge verlassen den Dienst nicht')
        # Vier Abschnitte rückwärts, ohne Lücke und ohne Überschneidung (nur der Grenztag)
        z = self.zeitraeume()
        self.assertEqual(len(z), 4)
        self.assertEqual(z[0][1], datetime.date.today().isoformat())
        self.assertEqual([a for a, _ in z[:-1]], [b for _, b in z[1:]])
        self.assertEqual((e['ab'], e['bis']), (z[-1][0], z[0][1]))
        self.assertEqual([len(t['impfungen']) for t in self.teile], [1, 2, 2], 'nach jedem Abschnitt steht das Gefundene schon da')
        # Nur auf dem Weg im Arbeitsspeicher; nichts in Einstellungen oder Stand
        self.assertEqual(oct((self.d / f'ergebnis-{K}.json').stat().st_mode & 0o777), '0o600')
        for f in (self.t / 'state-verb', self.t / 'etc'):
            for p in f.rglob('*'):
                if p.is_file():
                    for wort in ('Paracetamol', 'TST101A', 'Müller', GEHEIM):
                        self.assertNotIn(wort, p.read_text(errors='replace'), p.name)

    def test_aelterer_plan_wird_gefunden_und_grenztag_nicht_doppelt(self):
        grenze = self.al._zurueck(datetime.date.today(), 1)
        self.eintraege = [tp.eintrag('Medikationsplan', vor(5), PLAN, id='p1'), impfung(grenze)]
        e = self.lesen()
        self.assertEqual((e['plan'][0]['zeit'][:10], len(e['impfungen'])), (vor(5), 1))
        self.assertEqual(self.teile[0]['plan'], [])
        self.assertEqual(self.al._zurueck(datetime.date(2028, 2, 29), 1), '2027-02-28')

    def test_neu_laden_liest_nur_das_letzte_jahr(self):
        self.lesen(nur_neues=True)
        self.assertEqual(len(self.zeitraeume()), 1)

    def test_nichts_gefunden(self):
        e = self.lesen()
        self.assertEqual((e['stand'], e['plan'], e['impfungen']), ('fertig', [], []))

    def test_nur_mit_freigabe_oder_testpatient(self):
        self.schalten(test=['99'])
        e = self.lesen()
        self.assertEqual((e['stand'], tp.T2med.anfragen), ('fehler', []), 'der Dienst prüft selbst, nicht nur die Seite')
        self.assertIn('nicht eingeschaltet', e['meldung'])
        self.schalten(test=[], an=True, freigabe='2026-01-05')
        self.assertEqual(self.lesen()['stand'], 'fertig')
        morgen = (datetime.date.today() + datetime.timedelta(days=1)).isoformat()
        for falsch in ({'an': True}, {'an': True, 'freigabe': 'bald'}, {'an': True, 'freigabe': morgen},
                       {'test': ['0815']}, {'test': [str(n) for n in range(1, 8)]}, {'test': '4711'}):
            with self.subTest(falsch), self.assertRaises(self.vb.Fehler):
                self.schalten(**falsch)
        self.assertEqual(json.loads((self.vb.STATE / 'status.json').read_text())['t2med_akte'], {'an': True, 'freigabe': '2026-01-05', 'test': []})

    def test_zuordnung_ueber_die_patientennummer(self):
        ohne = tp.patient()
        for treffer in ([], [person(nummer='4712')], [ohne], [person(geb='1970-04-02')], [person(), person('pat-2')], [person(pid='../x')]):
            with self.subTest(treffer=treffer):
                tp.T2med.anfragen = []
                tp.T2med.antworten['suche'] = (200, tp.bundle(*treffer))
                e = self.lesen()
                self.assertIn('findet keinen Patienten', e['meldung'])
                self.assertNotIn('Müller', e['meldung'])
                self.assertEqual(self.zeitraeume(), [], 'keine Akte gelesen')
        # Im Verzeichnis steht die Nummer des Zwillings (T2med sucht „Max“ und findet auch „Maximilian“): nichts lesen
        tp.T2med.anfragen = []
        tp.T2med.antworten['suche'] = (200, tp.bundle(person('pat-8', '4712'), person('pat-9', '4711', vor=('Maximilian',)), total=2))
        self.assertIn('findet keinen Patienten', self.lesen()['meldung'])
        self.assertEqual(self.zeitraeume(), [])
        # Zwei mit gleichem Namen und Geburtsdatum: die Nummer entscheidet
        tp.T2med.antworten['suche'] = (200, tp.bundle(person('pat-9', '99'), person(), total=2))
        self.assertEqual(self.lesen()['stand'], 'fertig')
        self.assertTrue(all('/Patient/pat-1/' in p for p, _ in tp.T2med.anfragen if '$eakte' in p))
        for falsch in ({'nummer': ''}, {'geburtsdatum': ''}, {'nachname': ' '}, {'vorname': 'a\nb'}):
            with self.subTest(falsch):
                tp.T2med.anfragen = []
                self.assertEqual((self.lesen(**falsch)['stand'], tp.T2med.anfragen), ('fehler', []))

    def test_aeltere_abschnitte_scheitern(self):
        self.eintraege = [tp.eintrag('Medikationsplan', vor(0, 2), PLAN, id='p1')]
        self.antwort = lambda q: (413, {}) if q['end'] < vor(1, -40) else None
        e = self.lesen()
        self.assertEqual((e['stand'], len(e['plan']), e['ab']), ('fertig', 1, self.zeitraeume()[0][0]), 'das Gelesene bleibt, der Zeitraum stimmt')
        self.assertIn('HTTP 413', e['rest'])
        self.assertNotIn('Zeitraum wählen', e['rest'])
        self.antwort = lambda q: (413, {})
        self.assertEqual(self.lesen()['stand'], 'fehler', 'ohne die jüngsten Einträge keine Anzeige')
        self.antwort = None
        with mock.patch.object(self.al, 'ZEIT_ALLES', -1):
            e = self.lesen()
        self.assertEqual((e['stand'], 'zu lange' in e['rest']), ('fertig', True))

    def test_weitere_seiten_und_lange_texte(self):
        self.antwort = lambda q: (200, tp.bundle(tp.eintrag('Medikationsplan', vor(0, 1), 'x' * 30000, id='p1'), link=[{'relation': 'next', 'url': 'https://example.org/x'}]))
        e = self.lesen(nur_neues=True)
        self.assertEqual((e['weitere'], e['plan'][0]['gekuerzt'], len(e['plan'][0]['text'])), (True, True, 20000))

    def test_zwei_plaene_zur_selben_zeit_stehen_beide_da(self):
        self.eintraege = [tp.eintrag('Medikationsplan', vor(0, 1), 'A (1-0-0-0)', id='p1'), tp.eintrag('Medikationsplan', vor(0, 1), 'B (1-0-0-0)', id='p2')]
        self.assertEqual(sorted(p['text'][0] for p in self.lesen()['plan']), ['A', 'B'])

    def test_eintrag_eines_anderen_patienten(self):
        for ref in ('Patient/pat-2', 'https://t2med.example.org/fhir/Patient/pat-2/_history/1'):
            self.eintraege = [tp.eintrag('Medikationsplan', vor(0, 1), PLAN, id='p1'), tp.eintrag('Befund', vor(0, 1), 'x', id='b', subject={'reference': ref})]
            e = self.lesen()
            self.assertEqual((e['stand'], 'plan' in e), ('fehler', False))
            self.assertIn('eines anderen Patienten', e['meldung'])
        for ref in ({'reference': 'https://t2med.example.org/fhir/Patient/PAT-1/_history/1'}, None, {'display': 'x'}):
            self.eintraege = [tp.eintrag('Medikationsplan', vor(0, 1), PLAN, id='p1', subject=ref)]
            self.assertEqual(len(self.lesen()['plan']), 1)

    def test_welcher_plan_gilt_ist_unklar(self):
        def plan(zeit, text, n):
            return tp.eintrag('Medikationsplan', vor(0, 1), text, id=f'p{n}', date=zeit)
        self.antwort = lambda q: (200, tp.bundle(*self.eintraege))
        gestern = vor(0, 1)
        for name, eintraege, soll in (
                ('gleicher Tag, andere Uhrzeit: beide, jüngster zuerst',
                 [plan(f'{gestern}T08:00:00+01:00', 'A', 1), plan(f'{gestern}T17:00:00+01:00', 'B', 2), plan(f'{vor(0, 9)}T08:00:00+01:00', 'C', 3)], ['B', 'A']),
                ('ohne Datum kann der jüngste sein', [plan(None, 'A', 1), plan(f'{gestern}T08:00:00+01:00', 'B', 2)], ['B', 'A']),
                ('gleicher Text nur einmal', [plan(gestern, 'A', 1), plan(f'{gestern}T17:00:00+01:00', 'A', 2)], ['A']),
                ('Antwort ungeordnet', [plan(f'{vor(0, 9)}T08:00:00+01:00', 'A', 1), plan(f'{gestern}T08:00:00+01:00', 'B', 2), plan(vor(2), 'C', 3)], ['B'])):
            with self.subTest(name):
                self.eintraege = eintraege
                self.assertEqual([p['text'] for p in self.lesen(nur_neues=True)['plan']], soll)

    def test_gekuerzt_ohne_halbe_zeile_und_zu_viele_impfungen(self):
        self.eintraege = [tp.eintrag('Medikationsplan', vor(0, 1), '<br/>'.join(f'Mittel {n} 50 mg (1-0-0-0)' for n in range(2000)), id='p1')]
        p = self.lesen(nur_neues=True)['plan'][0]
        self.assertTrue(p['gekuerzt'] and p['text'].endswith(' 50 mg (1-0-0-0)'))
        with mock.patch.object(self.al, 'MAX_IMPFUNGEN', 1):
            self.eintraege = [impfung(vor(0, 5)), impfung(vor(0, 6), gegen='FSME')]
            e = self.lesen(nur_neues=True)
        self.assertEqual((e['weitere'], len(e['impfungen'])), (True, 1), 'die Seite sagt, dass etwas fehlt')

    def test_alter_zwischenstand_verschwindet(self):
        (self.d / f'teil-{K}.json').write_text('{"stand": "teil"}')
        self.antwort = lambda q: (503, {})
        self.assertEqual(self.lesen()['stand'], 'fehler')
        self.assertFalse((self.d / f'teil-{K}.json').exists())

    def test_zu_alt_und_nicht_erreichbar(self):
        self.antwort = lambda q: (404, {})
        self.assertIn('26.11', self.lesen()['meldung'])
        with mock.patch.object(self.ap, '_holen', side_effect=self.ap.Fehler(self.ap.NICHT_ERREICHBAR)):
            self.assertIn('nicht erreichbar', self.lesen()['meldung'])

    def test_zwischenspeicher_nur_heute(self):
        heute, gestern = self.d / f'heute-{K}.json', self.d / f'heute-{K[::-1]}.json'
        for p, alter in ((heute, 0), (gestern, 86400)):
            p.write_text('v1:x')
            os.utime(p, (time.time() - alter,) * 2)
        with mock.patch.object(self.ap.time, 'time', return_value=time.time() + 1):
            self.vb.geraet_lauf()
        self.assertEqual([p.name for p in self.d.iterdir()], [heute.name])


if __name__ == '__main__':
    unittest.main()
