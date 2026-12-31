"""„Akte probelesen“ (core/lib/praxisherz/akte_probe.py): Lesen der eAkte eines Testpatienten über den Zugang der Praxis (Device Flow).

Nachgebauter FHIR- und Anmeldeserver (HTTPS auf localhost, eigenes Testzertifikat) nach Leitfaden und API-Referenz von T2med (eAkte lesen,
ab 26.11). Nur erfundene Personen und Zugangsdaten.
"""
import contextlib
import http.server
import importlib
import io
import json
import os
import re
import socket
import ssl
import sys
import threading
import time
import unittest
import urllib.parse
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).resolve().parent))
import test_ablage as ta  # noqa: E402

ROOT = Path(__file__).resolve().parents[2]
VORLAGEN = ROOT / 'installer' / 'vorlagen'
K = '0123456789abcdef0123456789abcdef'
AUFTRAG = {'nachname': 'Müller-Test', 'vorname': 'Max', 'geburtsdatum': '1970-04-01', 'von': '2026-01-01', 'bis': '2026-12-31', 'testpatient': True}
GEHEIM = 'Ramipril-Geheimtext'


def patient(pid='pat-1', nach='Mueller-Test', vor=('Max', 'Peter'), geb='1970-04-01'):
    return {'resourceType': 'Patient', 'id': pid, 'birthDate': geb, 'name': [{'family': nach, 'given': list(vor)}]}


def bundle(*ressourcen, **mehr):
    return {'resourceType': 'Bundle', 'type': 'searchset', 'entry': [{'resource': r} for r in ressourcen], **mehr}


def eintrag(titel, tag, text, **mehr):
    return {'resourceType': 'Composition', 'meta': {'profile': ['https://fhir.t2med.de/StructureDefinition/FhirApiCompositionEAkte|1.0.0']}, 'status': 'final',
            'type': {'coding': [{'system': 'http://hl7.org/fhir/ValueSet/doc-typecodes', 'code': '11503-0'}]}, 'subject': {'reference': 'Patient/pat-1'},
            'date': f'{tag}T08:36:00+01:00', 'author': [{'reference': 'Practitioner/arzt-77'}], 'title': titel,
            'section': [{'title': titel, 'text': {'status': 'generated', 'div': f'<div xmlns="http://www.w3.org/1999/xhtml">{text}</div>'}}], **mehr}


# Hier ist die T2med-API freigeschaltet; die Sperre prüft test_t2med_api.py
FREI = mock.patch('praxisherz.t2med_api.frei', return_value=True)


def setUpModule():
    FREI.start()


def tearDownModule():
    FREI.stop()


class T2med(http.server.BaseHTTPRequestHandler):
    """GET = FHIR (antworten: Anfang des Pfads → (Status, Inhalt)), POST = Anmeldeserver."""
    antworten: dict = {}
    anfragen: list = []
    token: tuple = (500, {})
    warten = 0.0
    warten_suche = 0.0

    def _senden(self, status, daten):
        roh = daten if isinstance(daten, bytes) else json.dumps(daten).encode()
        self.send_response(status)
        self.send_header('Content-Type', 'application/fhir+json')
        self.send_header('Content-Length', str(len(roh)))
        self.end_headers()
        with contextlib.suppress(OSError):
            self.wfile.write(roh)

    def do_GET(self):
        pfad = self.path.removeprefix('/fhir')
        T2med.anfragen.append((pfad, dict(self.headers)))
        akte = '$eakte' in pfad
        time.sleep(T2med.warten if akte else T2med.warten_suche)
        self._senden(*T2med.antworten['akte' if akte else 'suche'])

    def do_POST(self):
        self.rfile.read(int(self.headers.get('Content-Length', 0)))
        T2med.anfragen.append((self.path, dict(self.headers)))
        self._senden(*T2med.token)

    def log_message(self, *a):
        pass


class Nachbau(ta.Umgebung):
    """Umgebung mit nachgebautem T2med, auch für test_akte_lesen."""

    def setUp(self):
        super().setUp()
        self.d = self.t / 'probelesen'
        self.d.mkdir(mode=0o700)
        with mock.patch.dict(os.environ, {'PRAXISHERZ_AKTE_PROBE': str(self.d)}):
            import praxisherz.akte_probe
            self.ap = importlib.reload(praxisherz.akte_probe)
        key, crt = ta.make_cert(self.t)
        srv = http.server.ThreadingHTTPServer(('127.0.0.1', 0), T2med)
        srv.daemon_threads = True
        srv.handle_error = lambda *a: None            # abgebrochene Verbindungen (fremdes Zertifikat, Frist) nicht ausgeben
        ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        ctx.minimum_version = ssl.TLSVersion.TLSv1_2
        ctx.load_cert_chain(crt, key)
        srv.socket = ctx.wrap_socket(srv.socket, server_side=True)
        threading.Thread(target=srv.serve_forever, daemon=True).start()
        self.addCleanup(srv.server_close)
        self.addCleanup(srv.shutdown)
        self.adresse_t2 = f'https://localhost:{srv.server_address[1]}'
        self.pem = crt.read_text()
        T2med.anfragen, T2med.warten, T2med.warten_suche, T2med.token = [], 0.0, 0.0, (500, {})
        T2med.antworten = {'suche': (200, bundle(patient(), total=1)), 'akte': (200, bundle())}
        self.einrichten()

    def einrichten(self, t2=None, g=None, token='zugang-token-0001', bis=3600):
        self.vb.save({**self.vb.load(), 't2med': {'base_url': self.adresse_t2 + '/fhir', 'launch_urls': [], 'api_key': 'schluessel-1', 'ca_pem': self.pem,
                                                   'pin': True, **(t2 or {})},
                      't2med_geraet': {'client_id': 'test', 'client_secret': 'geheim-secret', 'auth_url': self.adresse_t2, 'refresh_token': 'erneuer-0001',
                                       'zugang_bis': int(time.time()) + bis, **(g or {})}})
        self.vb._write(self.vb.ETC / 't2med-zugang.json', {'token': token, 'bis': int(time.time()) + bis}, 0o600)


class Probe(Nachbau):
    def lauf(self, auftrag=None, **mehr):
        """Auftrag ablegen und den Dienst laufen lassen; prüft dabei, dass nichts ausgegeben wird und kein Auftrag liegen bleibt."""
        p = self.d / f'auftrag-{K}.json'
        p.write_text(json.dumps({**AUFTRAG, **mehr} if auftrag is None else auftrag))
        aus = io.StringIO()
        with contextlib.redirect_stdout(aus), contextlib.redirect_stderr(aus):
            self.assertEqual(self.ap.lauf(), 1)
        self.assertEqual(aus.getvalue(), '', 'nichts ins Protokoll')
        self.assertEqual([x.name for x in self.d.iterdir()], [f'ergebnis-{K}.json'], 'nur das Ergebnis liegt da')
        return json.loads((self.d / f'ergebnis-{K}.json').read_text())

    def meldung(self, **mehr):
        e = self.lauf(**mehr)
        self.assertEqual(e['stand'], 'fehler', e)
        self.assertNotIn('Müller', e['meldung'])
        return e['meldung']

    def test_lesen_und_auswerten(self):
        T2med.antworten['akte'] = (200, bundle(
            eintrag('Medikationsplan', '2026-03-02', f'<table><tr><td>{GEHEIM}</td><td>1-0-0</td></tr></table><script>alert(1)</script>&lt;b&gt;Text&lt;/b&gt;'),
            eintrag('Befund', '2026-01-10', 'Der Patient schimpft.'),
            eintrag('Befund', '2026-05-11', 'Grippeimpfung<br/>links', section=[
                {'code': {'coding': [{'system': 'http://fhir.de/CodeSystem/bfarm/icd-10-gm', 'code': 'Z99.9'}]}, 'text': {'div': '<div>Grippeimpfung<br/>links</div>'},
                  'entry': [{'reference': 'DocumentReference/dok-1'}, {'reference': 'DocumentReference/dok-1/_history/1'}],
                 'section': [{'text': {'div': '<p>Unterabschnitt</p>'}}]}]),
            {'resourceType': 'DocumentReference', 'id': 'dok-2', 'description': 'x'}, {'resourceType': 'OperationOutcome'}))
        e = self.lauf()
        self.assertEqual((e['stand'], e['eintraege'], e['gezeigt'], e['dokumente'], e['weitere_seiten']), ('fertig', 3, 3, 2, False), e)
        # Aufrufe: genau zwei, beide dokumentiert, mit Schlüssel und Token
        self.assertEqual(len(T2med.anfragen), 2)
        self.assertEqual(urllib.parse.parse_qs(T2med.anfragen[0][0].split('?')[1]), {'family': ['Müller-Test'], 'given': ['Max'], 'birthdate': ['1970-04-01']})
        self.assertEqual(T2med.anfragen[1][0], '/Patient/pat-1/$eakte?start=2026-01-01&end=2026-12-31&embedEncounter=false')
        for _, kopf in T2med.anfragen:
            self.assertEqual((kopf['Authorization'], kopf['X-API-Key']), ('Bearer zugang-token-0001', 'schluessel-1'))
        # Fragen: nur „kommt vor“; „schimpft“ ist keine Impfung
        plan, impf = e['fragen']
        self.assertEqual((plan['frage'], plan['zahl'], plan['woerter'], plan['zeit'][:10]), ('Medikationsplan', 1, [['Medikationsplan', 1]], '2026-03-02'))
        self.assertEqual((impf['frage'], impf['zahl'], impf['titel'], impf['zeit'][:10]), ('Impfungen', 1, [['Befund', 1]], '2026-05-11'))
        # Gruppen: Zahl und jüngstes Datum; Text ohne Elemente und ohne Skript, Zeilen und Spalten bleiben erkennbar
        self.assertEqual([(g['titel'], g['zahl'], g['zeit'][:10]) for g in e['gruppen']], [('Befund', 2, '2026-05-11'), ('Medikationsplan', 1, '2026-03-02')])
        self.assertEqual(e['gruppen'][1]['texte'][0]['text'], f'{GEHEIM}\t1-0-0\n<b>Text</b>')
        self.assertEqual(e['gruppen'][0]['texte'][0]['text'], 'Grippeimpfung\nlinks\nUnterabschnitt')
        # Aufbau: Titel, Zahl, Felder – kein Text, keine Kennungen von Personen
        a = e['aufbau']
        for teil in ('- Befund (2)', '- Medikationsplan (1)', '- section[].text.div: 3', '- author[].reference → Practitioner: 3', 'http://hl7.org/fhir/ValueSet/doc-typecodes|11503-0',
                     'FhirApiCompositionEAkte|1.0.0', 'Elemente im Text: ', 'Medikationsplan: kommt vor in 1 Eintrag'):
            self.assertIn(teil, a)
        for weg in (GEHEIM, 'schimpft', 'Unterabschnitt', 'arzt-77', 'Z99.9', 'pat-1', 'dok-1', 'Müller', '1970'):
            self.assertNotIn(weg, a)
        # Zugang bleibt beim Dienst; Datei nur für ph-core
        roh = (self.d / f'ergebnis-{K}.json')
        self.assertEqual(oct(roh.stat().st_mode & 0o777), '0o600')
        for geheim in ('zugang-token-0001', 'erneuer-0001', 'schluessel-1', 'geheim-secret', 'pat-1'):
            self.assertNotIn(geheim, roh.read_text())
        self.assertEqual(e['eingabe']['nachname'], 'Müller-Test', 'Eingabe für „Noch einmal lesen“')
        for f in (self.t / 'state-verb', self.t / 'etc'):
            for p in f.rglob('*'):
                if p.is_file():
                    self.assertNotIn(GEHEIM, p.read_text(errors='replace'), f'{p.name}: nichts aus der Akte')

    def test_nichts_gefunden_und_leere_akte(self):
        T2med.antworten['akte'] = (200, bundle(eintrag('Befund', '2026-01-10', 'unauffällig')))
        e = self.lauf()
        self.assertEqual([f['zahl'] for f in e['fragen']], [0, 0])
        self.assertIn('Impfungen: nicht gefunden', e['aufbau'])
        T2med.antworten['akte'] = (200, {'resourceType': 'Bundle', 'type': 'searchset', 'total': 0})
        self.assertEqual(self.lauf()['eintraege'], 0)

    def test_grenzen_der_anzeige(self):
        viele = [eintrag('Notiz', f'2026-02-{1 + i % 28:02d}', f'Nr {i} ' + 'x' * 5000) for i in range(120)]
        T2med.antworten['akte'] = (200, bundle(*viele, eintrag('Alt', '2026-01-01', 'Medikation unverändert'), link=[{'relation': 'next', 'url': 'https://example.org/x'}]))
        e = self.lauf()
        self.assertEqual((e['eintraege'], e['gezeigt'], e['weitere_seiten']), (121, 50, True))
        texte = [t for g in e['gruppen'] for t in g['texte']]
        self.assertEqual(len(texte), 50)
        self.assertLessEqual(max(len(t['text']) for t in texte), 4000)
        self.assertGreater(texte[0]['laenge'], 5000, 'wahre Länge für den Hinweis „gekürzt“')
        self.assertEqual([len(g['texte']) for g in e['gruppen'] if g['titel'] == 'Alt'], [1], 'ein seltener, alter Titel wird nicht verdrängt')
        self.assertEqual(e['fragen'][0]['neben']['zahl'], 1, 'gesucht wird in allen Einträgen')
        self.assertEqual(len(T2med.anfragen), 2, 'weitere Seiten werden nicht geladen')

    def test_medikation_allein_ist_kein_plan(self):
        T2med.antworten['akte'] = (200, bundle(eintrag('Notiz', '2026-02-01', 'Keine Medikation, Medikation unverändert.')))
        e = self.lauf()
        plan = e['fragen'][0]
        self.assertEqual((plan['zahl'], plan['woerter'], plan['dokumente']), (0, [], 0), 'kein Fund')
        self.assertEqual(plan['neben'], {'wort': 'Medikation', 'zahl': 1, 'dokumente': 0, 'titel': [['Notiz', 1]]})
        self.assertIn('Medikationsplan: nicht gefunden; das Wort „Medikation“ allein in 1 Eintrag', e['aufbau'])
        self.assertIsNone(e['fragen'][1]['neben'])
        for wort in ('Medikationsplan', 'Bundeseinheitliche Medikationspläne', 'Medikamentenplan', 'BMP'):
            with self.subTest(wort):
                T2med.antworten['akte'] = (200, bundle(eintrag('Notiz', '2026-02-01', f'{wort} ausgedruckt')))
                plan = self.lauf()['fragen'][0]
                self.assertEqual((plan['zahl'], plan['neben']), (1, None))

    def test_wort_im_abschnitt_oder_im_namen_eines_dokuments(self):
        T2med.antworten['akte'] = (200, bundle(
            eintrag('Dokument', '2026-02-01', '', section=[{'title': 'Impfausweis', 'text': {'div': '<div>Seite 1</div>'}}]),
            eintrag('Dokument', '2026-02-02', '', section=[{'title': 'Dokument', 'entry': [{'reference': 'DocumentReference/dok-1', 'display': 'Medikationsplan.pdf'},
                                                                                          {'reference': 'DocumentReference/dok-3'}]}]),
            {'resourceType': 'DocumentReference', 'id': 'dok-1', 'description': 'Medikationsplan vom Mai'},
            {'resourceType': 'DocumentReference', 'id': 'dok-2', 'content': [{'attachment': {'title': 'Impfpass'}}, 7]}))
        e = self.lauf()
        plan, impf = e['fragen']
        self.assertEqual((plan['zahl'], plan['dokumente'], plan['dokumentnamen']), (0, 1, [['Medikationsplan vom Mai', 1]]), 'ein Dokument, auch wenn es zweimal genannt ist')
        self.assertEqual((impf['zahl'], impf['dokumente'], impf['dokumentnamen']), (1, 1, [['Impfpass', 1]]))
        self.assertEqual((e['dokumente'], e['ohne_namen']), (3, 1))
        self.assertEqual([t['text'] for t in e['gruppen'][0]['texte']], ['', 'Impfausweis\nSeite 1'],
                         'Titel des Abschnitts im Text, außer er wiederholt den Titel des Eintrags')
        for teil in ('Mai', 'Impfpass', 'Impfausweis'):
            self.assertNotIn(teil, e['aufbau'])
        self.assertIn('Medikationsplan: nur im Namen von 1 Dokument', e['aufbau'])
        self.assertIn('Impfungen: kommt vor in 1 Eintrag und im Namen von 1 Dokument (Impf…: 1)', e['aufbau'])
        self.assertIn('Dokumentverweise: 3 (1 ohne Namen)', e['aufbau'])

    def test_patient_nur_bei_genau_einem_treffer(self):
        for antwort, wort in ((bundle(), 'keinen Patienten'), (bundle(patient(), patient('pat-2')), 'mehrere Patienten'), (bundle(patient(), total=7), 'mehrere Patienten'),
                              (bundle(patient(geb='1970-04-02')), 'keinen Patienten'), (bundle(patient(nach='Müller')), 'keinen Patienten'),
                              (bundle(patient(vor=('Moritz',))), 'keinen Patienten'), (bundle(patient(pid='../x')), 'keinen Patienten')):
            with self.subTest(wort, antwort=antwort):
                T2med.anfragen = []
                T2med.antworten['suche'] = (200, antwort)
                self.assertIn(wort, self.meldung())
                self.assertEqual(len(T2med.anfragen), 1, 'keine Akte gelesen')

    def test_ablehnungen_von_t2med(self):
        alt = {'resourceType': 'OperationOutcome', 'issue': [{'severity': 'error', 'code': 'processing', 'diagnostics': f'does not know how to handle GET operation {GEHEIM}'}]}
        for status, daten, wort in ((404, {}, '26.11'), (501, {}, '26.11'), (400, alt, '26.11'), (400, {}, 'HTTP 400'), (401, {}, 'neu anmelden'), (403, {}, 'nicht freigegeben'),
                                    (413, {}, 'kürzeren Zeitraum'), (500, {'issue': [{'diagnostics': GEHEIM}]}, 'HTTP 500'), (503, {}, 'nicht eingeschaltet'),
                                    (200, b'<html>', 'etwas anderes'), (200, {'resourceType': 'Patient'}, 'etwas anderes')):
            with self.subTest(status=status, wort=wort):
                T2med.antworten['akte'] = (status, daten)
                m = self.meldung()
                self.assertIn(wort, m)
                self.assertNotIn(GEHEIM, m, 'nie Text aus der Antwort')
        T2med.antworten['suche'] = (403, {})
        self.assertIn('API-Schlüssel', self.meldung())
        T2med.antworten['suche'] = (404, {})
        self.assertNotIn('26.11', self.meldung(), 'eine gescheiterte Suche sagt nichts über die Version')

    def test_zeit_und_groesse(self):
        T2med.antworten['akte'] = (200, bundle(eintrag('Notiz', '2026-01-01', 'x' * 50000)))
        with mock.patch.object(self.ap, 'GRENZE', 20000):
            self.assertIn('zu groß', self.meldung())
        T2med.warten = 1.5
        with mock.patch.object(self.ap, 'ZEIT', 0.7):
            m = self.meldung()
            self.assertIn('nicht rechtzeitig', m)
            self.assertIn('kürzeren Zeitraum', m)
            T2med.warten_suche = 1.5
            m = self.meldung()
            self.assertIn('nicht rechtzeitig', m)
            self.assertNotIn('Zeitraum', m, 'bei der Suche nach dem Patienten hilft kein kürzerer Zeitraum')

    def test_server_aus_oder_stumm(self):
        stumm = socket.create_server(('127.0.0.1', 0))              # nimmt Verbindungen an, antwortet nie
        self.addCleanup(stumm.close)
        self.einrichten(t2={'base_url': f'https://localhost:{stumm.getsockname()[1]}'})
        with mock.patch.object(self.ap, 'VERBINDEN', 0.5):
            m = self.meldung()
        self.assertIn('nicht erreichbar', m)
        self.assertNotIn('Sekunden', m)
        self.assertNotIn('Zeitraum', m)

    def test_zwischen_auftrag_und_ergebnis_ist_immer_etwas_da(self):
        # Die Seite sieht zu jeder Zeit den Auftrag oder die Marke „läuft“, sonst hört sie auf nachzuladen
        echt, stand = Path.unlink, []

        def unlink(p, *a, **k):
            echt(p, *a, **k)
            if p.name.startswith('auftrag-'):
                e = self.d / f'ergebnis-{K}.json'
                stand.append(json.loads(e.read_text())['stand'] if e.is_file() else 'leer')
        with mock.patch.object(Path, 'unlink', unlink):
            self.assertEqual(self.lauf()['stand'], 'fertig')
        self.assertEqual(stand, ['laeuft'])

    def test_zugang_fehlt(self):
        self.einrichten(g={'refresh_token': ''})
        self.assertIn('nicht angemeldet', self.meldung())
        self.einrichten(t2={'api_key': ''})
        self.assertIn('API-Schlüssel', self.meldung())
        self.einrichten(t2={'base_url': 'https://localhost:9'})
        self.assertIn('nicht erreichbar', self.meldung())
        (self.t / 'fremd').mkdir()
        self.einrichten(t2={'ca_pem': ta.make_cert(self.t / 'fremd')[1].read_text()})
        self.assertIn('anderes Zertifikat', self.meldung())
        self.assertEqual(T2med.anfragen, [], 'kein Schlüssel an einen Server mit fremdem Zertifikat')

    def test_token_wird_erneuert_und_bleibt_bei_root(self):
        self.einrichten(bis=30)
        T2med.token = (200, {'access_token': 'zugang-token-0002', 'expires_in': 300, 'refresh_token': 'erneuer-0002'})
        self.assertEqual(self.lauf()['stand'], 'fertig')
        self.assertEqual(T2med.anfragen[-1][1]['Authorization'], 'Bearer zugang-token-0002')
        self.assertEqual(self.vb.load()['t2med_geraet']['refresh_token'], 'erneuer-0002', 'ein getauschter Refresh-Token geht nicht verloren')
        self.einrichten(bis=30)
        T2med.token = (400, {'error': 'invalid_grant'})
        self.assertIn('nicht angemeldet', self.meldung())

    def test_auftrag_wird_geprueft(self):
        for mehr in ({'testpatient': False}, {'nachname': ''}, {'vorname': 'a\nb'}, {'geburtsdatum': '1970-02-31'}, {'von': '2027-01-01'}, {'bis': '2026'}):
            with self.subTest(mehr):
                self.meldung(**mehr)
        self.assertIn('ungültig', self.meldung(auftrag=['x']))
        self.assertEqual(T2med.anfragen, [])
        # Verweis statt Datei: nie folgen, nur entfernen
        ziel = self.t / 'ziel.json'
        ziel.write_text(json.dumps(AUFTRAG))
        (self.d / f'ergebnis-{K}.json').unlink()
        (self.d / f'auftrag-{K}.json').symlink_to(ziel)
        self.assertEqual(self.ap.lauf(), 1)
        self.assertEqual((list(self.d.iterdir()), ziel.exists(), T2med.anfragen), ([], True, []))

    def test_unerwartete_antwort_haelt_den_dienst_nicht_auf(self):
        with mock.patch.object(self.ap, 'auswerten', side_effect=RuntimeError(GEHEIM)):
            m = self.meldung()
        self.assertIn('RuntimeError', m)
        self.assertNotIn(GEHEIM, m)
        T2med.antworten['akte'] = (200, b'{"resourceType":"Bundle","entry":['
                                         b'{"resource":{"resourceType":"Composition","title":"A\\ud800","date":5,"section":{"x":1}}},7,{"resource":[]}]}')
        e = self.lauf()
        self.assertEqual([(g['titel'], g['zeit']) for g in e['gruppen']], [('A', '')])

    def test_minuetlicher_lauf_loescht_spaetestens_nach_zehn_minuten(self):
        jung, alt, halb = (self.d / n for n in (f'ergebnis-{K}.json', f'ergebnis-{K[::-1]}.json', '.neu-0011'))
        for p, alter in ((jung, 60), (alt, 500), (halb, 500)):
            p.write_text('{}')
            os.utime(p, (time.time() - alter,) * 2)
        self.vb.geraet_lauf()                       # auch wenn niemand die Seite öffnet; hier ohne fällige Erneuerung
        self.assertEqual(sorted(p.name for p in self.d.iterdir()), [jung.name])
        self.assertLessEqual(self.ap.LEBEN + 120, 600, 'mit Takt und Laufzeit des Zeitgebers unter 10 Minuten')
        c = self.vb.load()
        c['t2med'] = c['t2med_geraet'] = None
        self.vb.save(c)
        os.utime(jung, (time.time() - 500,) * 2)
        self.vb.geraet_lauf()
        self.assertEqual(list(self.d.iterdir()), [], 'auch ohne eingerichtetes T2med')


class Einbau(unittest.TestCase):
    """Nur im Arbeitsspeicher, nur für ph-core, nicht in der Sicherung; Dienste dürfen den Ordner beschreiben."""
    ORDNER = '/run/praxisherz/probelesen'

    def test_dienste_und_ordner(self):
        self.assertIn(f'd {self.ORDNER} 0700 ph-core ph-core -', (VORLAGEN / 'tmpfiles-praxisherz.conf').read_text())
        for unit in ('praxisherz-core-php', 'praxisherz-akte-probe', 'praxisherz-t2med-geraet'):
            rw = re.search(r'^ReadWritePaths=(.*)$', (VORLAGEN / f'{unit}.service').read_text(), re.M).group(1).split()
            self.assertIn('-' + self.ORDNER, rw, unit)
        basedir = re.search(r'^php_admin_value\[open_basedir\] = (.*)$', (VORLAGEN / 'php-fpm-core.conf').read_text(), re.M).group(1).split(':')
        self.assertIn(self.ORDNER + '/', basedir)
        self.assertIn(f'PathExistsGlob={self.ORDNER}/auftrag-*.json', (VORLAGEN / 'praxisherz-akte-probe.path').read_text())
        inst = (ROOT / 'installer' / 'install.sh').read_text()
        for teil in ('"$vorlagen/praxisherz-akte-probe.path"', '"$vorlagen/praxisherz-akte-probe.service"', f'-o ph-core -g ph-core {self.ORDNER}'):
            self.assertIn(teil, inst)
        self.assertRegex(inst, r'systemctl enable --now [^\n]* praxisherz-akte-probe\.path ')
        self.assertIn("ordner = '/run/praxisherz/probelesen'", (ROOT / 'core' / 'php' / 'AkteProbe.php').read_text())
        self.assertNotIn('probelesen', (ROOT / 'core' / 'lib' / 'praxisherz' / 'sicherung.py').read_text())

    def test_module_bekommen_nichts(self):
        for p in [*(ROOT / 'modules').glob('*/src/*.php'), *(ROOT / 'core' / 'php' / 'modul').glob('*.php')]:
            self.assertNotIn('$eakte', p.read_text(encoding='utf-8'), p.name)


if __name__ == '__main__':
    unittest.main()
