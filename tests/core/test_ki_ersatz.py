"""Ersatz je KI-Anbieter (Wunsch des Nutzers 22.12.2026): Fällt ein Anbieter aus, übernimmt ein anderer – wartende Aufträge nach der eingestellten
Zeit, eilige sofort, an externe nur mit Zustimmung. Anbieter und Rechner sind nachgestellt, es geht nichts ins Netz."""
import json
import os
import sys
import tempfile
import threading
import time
import unittest
from datetime import datetime
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'core/lib'))
from praxisherz import ki, ki_zeiten  # noqa: E402

A = {'id': 'a1b2c3d4', 'name': 'KI-Server', 'art': 'lokal', 'url': 'http://192.0.2.20:11434/v1', 'modell': 'gemma',
     'modell_ton': 'whisper', 'plaetze': 4, 'ersatz': '0a0a0a0a', 'ersatz_nach': 5}
B = {'id': '0a0a0a0a', 'name': 'IONOS', 'art': 'ionos', 'schluessel': 'erfunden-123', 'modell': 'vorgabe', 'modell_ton': 'ohr', 'plaetze': 4, 'bestaetigt': {'zeit': 1}}
C = {'id': 'c0c0c0c0', 'name': 'Zweiter Server', 'art': 'lokal', 'url': 'http://192.0.2.30:11434/v1', 'modell': 'klein', 'plaetze': 4}
JA = {'anbieter': B['id'], 'extern': True, 'modell': 'empfohlen'}
Z = {'woche': {'sprech': {t: ['08:00-18:00'] for t in ('mo', 'di', 'mi', 'do', 'fr')}}, 'ereignisse': [], 'feiertage': {}}


class Ersatz(unittest.TestCase):
    def setUp(self):
        ordner = tempfile.TemporaryDirectory()
        self.addCleanup(ordner.cleanup)
        self.t = Path(ordner.name)
        self.zeilen = []
        for was, wert in (('CONFIG', self.t / 'ki.json'), ('SPOOL', self.t / 'spool'), ('STATE', self.t / 'state'), ('log', self.zeilen.append),
                          ('ERREICHBAR', lambda h, p: h not in self.aus), ('SCHLANGE', ki.Schlange()),
                          ('WECKER', ki_zeiten.Wecker(sende=lambda p: None)), ('_schlafen', lambda s: None)):
            p = mock.patch.object(ki, was, wert)
            p.start()
            self.addCleanup(p.stop)
        self.aus = {'192.0.2.20'}
        self.gefragt = []
        self.antwort = {}          # Anbieter → HTTP-Status oder Ausnahme
        (self.t / 'spool/telefon').mkdir(parents=True)
        (self.t / 'state').mkdir()
        self.konfig()
        self.v = ki.Verteiler(http=self.http)

    def konfig(self, a=None, b=None, c=None, **mehr):
        alle = [{**A, **(a or {})}, {**B, **(b or {})}, {**C, **(c or {})}]
        (self.t / 'ki.json').write_text(json.dumps({'anbieter': alle, 'vorrang': [], 'module': ['telefon'], 'rechner': {}, **mehr}))
        return json.loads((self.t / 'ki.json').read_text())

    def http(self, url, kopf, koerper, zeit):
        wer = 'A' if '192.0.2.20' in url else 'C' if '192.0.2.30' in url else 'B'
        if any(h in url for h in self.aus):
            raise ki.Weg('KI-Dienst nicht erreichbar')
        modell = json.loads(koerper)['model'] if koerper[:1] == b'{' else 'ton:' + koerper.split(b'name="model"\r\n\r\n')[1].split(b'\r\n')[0].decode()
        self.gefragt.append((wer, modell))
        x = self.antwort.get(wer, 200)
        if isinstance(x, Exception):
            raise x
        return x, json.dumps({'choices': [{'message': {'content': 'Antwort ' + wer}}], 'text': 'Antwort ' + wer}).encode()

    def auftrag(self, name, ersatz=JA, art='text', modell='fest', **mehr):
        p = self.t / 'spool/telefon' / name
        d = {'art': art, 'anbieter': A['id'], 'modell': modell, **({'ersatz': ersatz} if ersatz is not None else {}), **mehr}
        if art == 'ton':
            p.with_suffix('.ton').write_bytes(b'RIFF')
        else:
            d |= {'anweisung': 'x', 'text': 'geheimer Inhalt'}
        p.with_suffix('.json').write_text(json.dumps(d))
        return name

    def w(self, n, **k):
        return self.auftrag(f'w-{n:040x}', **k)

    def ergebnis(self, name):
        p = self.t / 'spool/telefon' / f'{name}.ergebnis'
        return json.loads(p.read_text()) if p.exists() else None

    def lauf(self, vor=0.0):
        with mock.patch.object(ki.time, 'time', lambda echt=time.time: echt() + vor):
            for _ in range(60):
                if not self.v.schritt():
                    break
                self.v.warten(20)

    def monat(self):
        p = self.t / 'state/monat.json'
        return json.loads(p.read_text())['anzahl'] if p.exists() else 0

    def stand(self, vor=0.0):
        cfg = json.loads((self.t / 'ki.json').read_text())
        ki.schlange_schritt(self.v, cfg, time.time() + vor)
        return json.loads((self.t / 'spool/telefon/schlange.stand').read_text())['anbieter'], json.loads((self.t / 'state/schlange.json').read_text())

    # ---- wartende Aufträge
    def test_wartende_erst_nach_der_zeit(self):
        x = self.w(1)
        self.lauf()
        self.lauf(4 * 60)
        self.assertEqual((self.gefragt, self.ergebnis(x)), ([], None))
        s = self.stand()[0][A['id']]
        self.assertEqual((s['ersatz'], s['ersatz_ab'] - s['seit']), (B['id'], 300))
        self.lauf(5 * 60 + 2)
        self.assertEqual(self.gefragt, [('B', 'empfohlen')])          # nie das im Modul fest gewählte Modell
        self.assertEqual(self.ergebnis(x)['text'], 'Antwort B')
        self.assertEqual(self.monat(), 1)
        # ein neuer Auftrag während des Ausfalls muss nicht noch einmal warten (die Störung läuft schon länger)
        y = self.w(2)
        self.lauf(5 * 60 + 4)
        self.assertEqual(self.ergebnis(y)['text'], 'Antwort B')
        modul, basis = self.stand(5 * 60 + 5)
        self.assertEqual((modul[A['id']]['ersatz'], modul[A['id']]['seit'] > 0, modul[A['id']]['grund']), (B['id'], True, 'aus'))
        self.assertEqual(basis['ersatz'][A['id']]['id'], B['id'])
        # Hauptanbieter wieder da: neue Aufträge wieder dort
        self.aus = set()
        modul, basis = self.stand(5 * 60 + 40)
        self.assertEqual((modul[A['id']]['seit'], basis['ersatz']), (0, {}))
        z = self.w(3)
        self.lauf(5 * 60 + 41)
        self.assertEqual((self.gefragt[-1], self.ergebnis(z)['text']), (('A', 'fest'), 'Antwort A'))
        self.assertEqual(len(self.gefragt), 3)
        self.assertFalse(any('geheim' in t or '192.0.2' in t or 'erfunden' in t for t in self.zeilen))

    def test_sofort_und_jemand_wartet(self):
        self.konfig(a={'ersatz_nach': 0})
        x = self.w(1)
        self.lauf()
        self.assertEqual(self.ergebnis(x)['text'], 'Antwort B')
        self.konfig()
        ki.SCHLANGE.da(A['id'])
        y, z = self.w(2), self.w(3)
        (self.t / 'spool/telefon' / f'{y}.vor').touch()
        self.lauf()
        self.assertEqual((self.ergebnis(y)['text'], self.ergebnis(z)), ('Antwort B', None))

    def test_ausgelastet_ist_kein_ausfall(self):
        self.aus = set()
        self.antwort['A'] = 429
        x = self.w(1)
        for minute in range(0, 60, 2):
            self.lauf(minute * 60)
        self.assertEqual({wer for wer, _ in self.gefragt}, {'A'})
        self.assertIsNone(self.ergebnis(x))
        for code in (429, 402):               # ausgelastet, Guthaben aufgebraucht: eilige gehen trotzdem
            ki.SCHLANGE.da(A['id'])
            self.antwort['A'] = code
            e = self.auftrag(f'eil-auftrag-{code}')
            self.lauf()
            self.assertEqual(self.ergebnis(e)['text'], 'Antwort B')

    def test_gestoerter_dienst_wird_weiter_geprueft(self):
        self.aus = set()
        self.antwort['A'] = 503
        for n in range(4):
            self.w(n)
        self.lauf()
        self.assertEqual({wer for wer, _ in self.gefragt}, {'A'})
        self.lauf(301)
        self.assertEqual([self.ergebnis(f'w-{n:040x}')['text'] for n in range(4)], ['Antwort B'] * 4)
        self.assertEqual(self.monat(), 4)          # was der gestörte nicht angenommen hat, zählt nicht
        self.antwort['A'] = 200
        y = self.w(9)
        self.lauf(301 + 700)                       # Pause um: ein Auftrag sieht beim Hauptanbieter nach
        self.assertEqual(self.ergebnis(y)['text'], 'Antwort A')

    def test_ablehnung_geht_nicht_zum_ersatz(self):
        self.aus = set()
        self.antwort['A'] = 400
        x, e, g = self.w(1), self.auftrag('eil-abgelehnt'), self.auftrag('gewoehnlich')
        self.lauf()
        self.assertEqual([self.ergebnis(n)['stand'] for n in (x, e, g)], ['fehler'] * 3)
        self.assertEqual({wer for wer, _ in self.gefragt}, {'A'})

    def test_falsch_eingerichteter_ersatz_verwirft_nichts(self):
        self.antwort['B'] = 404
        x = self.w(1)
        self.lauf()
        self.lauf(301)
        self.assertIsNone(self.ergebnis(x))
        self.assertEqual(len([1 for wer, _ in self.gefragt if wer == 'B']), 1)
        self.aus = set()
        self.stand(330)
        self.lauf(331)
        self.assertEqual(self.ergebnis(x)['text'], 'Antwort A')

    def test_planmaessig_aus(self):
        self.konfig(a={'zeiten': 'praxis', 'vorlauf': 0, 'ersatz_nach': 0}, zeiten=Z)
        nachts = datetime(2026, 12, 22, 22, 0, tzinfo=ki_zeiten.ZONE).timestamp()
        x, e = self.w(1), self.auftrag('eil-nachts')
        for n in (x, e):
            os.utime(self.t / 'spool/telefon' / f'{n}.json', (nachts, nachts))
        with mock.patch.object(ki.time, 'time', lambda: nachts + 1):
            for _ in range(5):
                self.v.schritt()
                self.v.warten(5)
            ki.schlange_schritt(self.v, json.loads((self.t / 'ki.json').read_text()), nachts + 1)
        self.assertEqual((self.gefragt, self.ergebnis(x)), ([], None))
        self.assertIn('beschäftigt', self.ergebnis(e)['meldung'])
        stand = json.loads((self.t / 'spool/telefon/schlange.stand').read_text())['anbieter'][A['id']]
        self.assertEqual((stand['grund'], stand['seit'], stand['ersatz']), ('schlaeft', 0, ''))

    # ---- eilige und gewöhnliche Aufträge
    def test_eilig_im_selben_auftrag(self):
        for name in ('eil-gespraech', 'gewoehnlich'):
            x = self.auftrag(name)
            self.lauf()
            self.assertEqual(self.ergebnis(x)['text'], 'Antwort B')
        self.assertEqual((self.gefragt, self.monat()), ([('B', 'empfohlen')] * 2, 2))

    def test_angenommen_und_gescheitert_zaehlt_zweimal(self):
        self.aus = set()
        self.antwort['A'] = 500
        x = self.auftrag('eil-gespraech')
        self.lauf()
        self.assertEqual((self.gefragt, self.ergebnis(x)['text'], self.monat()), ([('A', 'fest'), ('B', 'empfohlen')], 'Antwort B', 2))
        ki.SCHLANGE.da(A['id'])
        self.konfig(grenze=3)
        y = self.auftrag('eil-grenze-erreicht')
        self.lauf()
        self.assertEqual((self.gefragt[-1][0], self.ergebnis(y)['stand'], self.monat()), ('A', 'fehler', 3))

    def test_frist_reicht_nicht_oder_zurueckgezogen(self):
        self.aus = set()
        self.antwort['A'] = 500
        self.auftrag('eil-zu-spaet')
        with mock.patch.object(ki, 'EIL_ZEIT', {'text': ki.ERSATZ_REST - 1, 'ton': 1}):
            self.lauf()
        self.assertEqual(self.gefragt, [('A', 'fest')])
        ki.SCHLANGE.da(A['id'])
        name = self.auftrag('eil-weg')

        def http(url, *rest):
            (self.t / 'spool/telefon' / f'{name}.json').unlink()       # das Telefon wartet nicht mehr
            return self.http(url, *rest)
        self.v.http = http
        self.lauf()
        self.assertEqual((self.gefragt[-1][0], self.ergebnis(name)), ('A', None))

    def test_plaetze_des_ersatzes(self):
        self.konfig(a={'ersatz_nach': 0}, b={'plaetze': 1})
        gleichzeitig, hoechstens = [0], [0]

        def http(url, *rest):
            gleichzeitig[0] += 1
            hoechstens[0] = max(hoechstens[0], gleichzeitig[0])
            time.sleep(0.05)
            gleichzeitig[0] -= 1
            return self.http(url, *rest)
        self.v.http = http
        namen = [self.auftrag(f'gewoehnlich-{n}') for n in range(3)] + [self.w(n) for n in range(3)]
        ende = time.time() + 20
        while time.time() < ende and not all(self.ergebnis(n) for n in namen):
            self.v.schritt()
            time.sleep(0.02)
        self.assertEqual([self.ergebnis(n)['text'] for n in namen], ['Antwort B'] * 6)
        self.assertEqual((hoechstens[0], len(self.gefragt), self.monat()), (1, 6, 6))

    def test_aufnahmen_nur_mit_modell(self):
        self.konfig(b={'modell_ton': ''})
        x = self.w(1, art='ton', ersatz={**JA, 'modell': ''})
        e = self.auftrag('eil-aufnahme', art='ton', ersatz={**JA, 'modell': ''})
        self.lauf()
        self.lauf(20 * 60)
        self.assertEqual((self.ergebnis(x), self.ergebnis(e)['stand'], [wer for wer, _ in self.gefragt if wer == 'B']), (None, 'fehler', []))
        self.konfig()
        self.lauf(40 * 60)
        self.assertEqual((self.ergebnis(x)['text'], self.gefragt[-1]), ('Antwort B', ('B', 'ton:ohr')))

    # ---- Hauptanbieter hängt, Ersatz kaputt, Rückkehr (Durchsicht 22.12.2026)
    def haengen(self):
        """A nimmt Anfragen an und antwortet erst nach weiter.set()."""
        weiter = threading.Event()
        self.addCleanup(self.v.warten, 5)       # läuft nach weiter.set
        self.addCleanup(weiter.set)

        def http(url, kopf, koerper, zeit):
            if '192.0.2.20' in url and not weiter.wait(15):
                raise ki.Weg('timed out', 'fehler', True)
            return self.http(url, kopf, koerper, zeit)
        self.v.http = http
        return weiter

    def bis(self, name, sekunden=8.0):
        ende = time.time() + sekunden
        while time.time() < ende and not self.ergebnis(name):
            self.v.schritt()
            time.sleep(0.02)
        return self.ergebnis(name)

    def test_haengender_hauptanbieter_haelt_niemanden_auf(self):
        self.aus = set()
        self.konfig(a={'plaetze': 1})
        weiter = self.haengen()
        self.w(1)
        self.v.schritt()
        start = time.time()
        self.assertEqual(self.bis(self.auftrag('eil-gespraech'))['text'], 'Antwort B')
        self.assertGreaterEqual(time.time() - start, 1.5)              # ein kurz belegter Platz ist noch kein Grund, nach außen zu gehen
        # Wer am Bildschirm wartet, hat mehr Geduld; was nur wartet, geht deswegen nie zum Ersatz
        g, w = self.auftrag('gewoehnlich'), self.w(2)
        for _ in range(5):
            self.v.schritt()
        self.assertEqual((self.ergebnis(g), self.ergebnis(w)), (None, None))
        with mock.patch.object(ki, 'GEDULD', {True: 0, False: 0}):
            self.assertEqual(self.bis(g)['text'], 'Antwort B')
            self.assertIsNone(self.ergebnis(w))
        weiter.set()
        self.v.warten(5)
        self.assertEqual(self.bis(w)['text'], 'Antwort A')

    def test_bekannte_stoerung_sofort(self):
        self.aus = set()
        self.konfig(a={'plaetze': 1})
        self.haengen()
        ki.SCHLANGE.stoerung(A['id'], 'fehler', time.time() - 61)
        self.auftrag('gewoehnlich')                                    # sieht beim Hauptanbieter nach und hängt dort
        self.v.schritt()
        start = time.time()
        self.assertEqual(self.bis(self.auftrag('eil-gespraech'))['text'], 'Antwort B')
        self.assertLess(time.time() - start, 1.5)

    def test_zeit_bleibt_fuer_den_ersatz(self):
        self.aus = set()
        fristen = []

        def http(url, kopf, koerper, zeit):
            fristen.append(('A' if '192.0.2.20' in url else 'B', round(zeit)))
            if '192.0.2.20' in url:
                raise ki.Weg('timed out', 'fehler', True)
            return self.http(url, kopf, koerper, zeit)
        self.v.http = http
        self.assertEqual(self.bis(self.auftrag('gewoehnlich'))['text'], 'Antwort B')
        ki.SCHLANGE.da(A['id'])
        (self.t / f'spool/telefon/w-{1:040x}.vor').touch()
        self.assertEqual(self.bis(self.w(1))['text'], 'Antwort B')
        self.assertIn(('A', ki.HAUPT['text']), fristen)
        self.assertNotIn(('A', ki.ZEIT['text']), fristen)
        # Denkmodus oder gestörter Ersatz: Der Hauptanbieter behält seine ganze Zeit
        for a, gestoert in (({'denken': True}, False), ({}, True)):
            ki.SCHLANGE.da(A['id'])
            self.konfig(a=a)
            if gestoert:
                ki.SCHLANGE.stoerung(B['id'], 'fehler', time.time())
            fristen.clear()
            self.bis(self.auftrag(f'gewoehnlich-{gestoert}'))
            self.assertEqual(fristen[0], ('A', ki.ZEIT['text']))

    def test_kaputter_ersatz_schadet_nicht(self):
        self.aus = set()
        self.antwort = {'A': 429, 'B': 500}
        e = self.auftrag('eil-eins')
        self.lauf()
        self.assertEqual(self.ergebnis(e)['stand'], 'fehler')
        self.antwort['A'] = 200
        for vor in (15, 30, 45):
            e = self.auftrag(f'eil-nach-{vor}')
            os.utime(self.t / 'spool/telefon' / f'{e}.json', (time.time() + vor,) * 2)
            self.lauf(vor)
            self.assertEqual(self.ergebnis(e)['text'], 'Antwort A')
            ki.SCHLANGE.stoerung(A['id'], 'beschaeftigt', time.time() + vor)
        # auch wenn von der Störung des Ersatzes noch nichts bekannt ist
        for code in (500, 404):
            self.antwort['B'] = code
            ki.SCHLANGE.da(B['id'])
            e = self.auftrag(f'eil-unbekannt-{code}')
            os.utime(self.t / 'spool/telefon' / f'{e}.json', (time.time() + 50,) * 2)
            self.lauf(50)
            self.assertEqual((self.ergebnis(e)['text'], [w for w, _ in self.gefragt[-2:]]), ('Antwort A', ['B', 'A']))
            ki.SCHLANGE.stoerung(A['id'], 'beschaeftigt', time.time() + 50)

    def test_einzelner_fehlschlag_ist_kein_dauernder_ausfall(self):
        self.aus = set()
        self.antwort['A'] = 500
        self.auftrag('eil-eins')
        self.lauf()
        modul, basis = self.stand(30)
        self.assertTrue(modul[A['id']]['seit'] and basis['ersatz'])
        cfg = json.loads((self.t / 'ki.json').read_text())
        n = len(self.gefragt)
        ki.nachsehen(self.v, cfg, time.time() + 30)                    # noch in der Pause
        self.assertEqual(len(self.gefragt), n)
        ki.nachsehen(self.v, cfg, time.time() + 90)                    # immer noch gestört: bleibt ein Ausfall mit demselben Beginn
        self.assertEqual((len(self.gefragt), self.stand(91)[0][A['id']]['seit']), (n + 1, modul[A['id']]['seit']))
        self.antwort['A'] = 200
        monat = self.monat()
        ki.nachsehen(self.v, cfg, time.time() + 1000)
        modul, basis = self.stand(1001)
        self.assertEqual((modul[A['id']]['seit'], basis['ersatz'], basis['ausfall'], self.monat()), (0, {}, {}, monat))
        self.assertTrue(json.loads((self.t / 'state/stand.json').read_text())[A['id']]['ok'])
        ki.nachsehen(self.v, cfg, time.time() + 2000)                  # nichts gestört: keine Anfrage
        self.assertEqual(len(self.gefragt), n + 2)

    def test_ablehnung_wird_nachgeprueft(self):
        """Meldung des Nutzers 24.12.2026: Nach einer Ablehnung (kein Ausfall) blieb „Fehler“ stehen, obwohl die KI wieder ging."""
        self.konfig()
        cfg = json.loads((self.t / 'ki.json').read_text())
        stand = lambda: json.loads((self.t / 'state/stand.json').read_text()).get(A['id'])      # noqa: E731
        self.aus = set()
        ki.NAECHSTE.clear()
        ki.VERSUCHE.clear()
        jetzt = time.time()
        ki.stand_merken(A['id'], False, 'Modell fehlt', now=jetzt, art='text')
        self.antwort['A'] = 400
        n = len(self.gefragt)
        ki.nachsehen(self.v, cfg, jetzt + 30)
        self.assertEqual(len(self.gefragt), n)                         # erst nach einer Minute
        ki.nachsehen(self.v, cfg, jetzt + 90)
        self.assertGreater(len(self.gefragt), n)
        self.assertEqual((stand()['ok'], stand()['seit']), (False, int(jetzt)))
        self.antwort['A'] = 200
        n = len(self.gefragt)
        ki.nachsehen(self.v, cfg, jetzt + 200)                         # nicht dauernd fragen
        self.assertEqual(len(self.gefragt), n)
        ki.nachsehen(self.v, cfg, jetzt + 90 + ki.NACHPRUEFEN)
        self.assertTrue(stand()['ok'])
        ki.stand_merken(A['id'], False, 'Modell fehlt', now=jetzt, art='text')
        self.antwort['A'] = 400
        ki.nachsehen(self.v, cfg, jetzt + 5000)
        self.antwort['A'] = 200
        cfg['anbieter'][0]['modell'] = 'anderes'                       # Einstellung geändert: gleich nachsehen
        ki.nachsehen(self.v, cfg, jetzt + 5070)
        self.assertTrue(stand()['ok'])

    def test_gescheiterte_pruefung_wird_nachgeprueft(self):
        """Meldung des Nutzers 25.12.2026: „Verbindung prüfen“ scheiterte einmal, danach blieb „Fehler“ stehen, obwohl die KI wieder ging und kein Auftrag kam."""
        self.konfig()
        cfg = json.loads((self.t / 'ki.json').read_text())
        stand = lambda: json.loads((self.t / 'state/stand.json').read_text()).get(A['id'])      # noqa: E731
        self.aus = set()
        ki.NAECHSTE.clear()
        ki.VERSUCHE.clear()
        jetzt = time.time()
        ki.stand_merken(A['id'], True, now=jetzt - 500)
        pruefungen = self.t / 'status.json'
        with mock.patch.object(ki, 'PRUEFUNGEN', pruefungen):
            n = len(self.gefragt)
            ki.nachsehen(self.v, cfg, jetzt)                           # keine Datei: nichts zu tun
            pruefungen.write_text(json.dumps({'tests': {'ki:' + A['id']: {'ok': False, 'zeit': jetzt - 900}}}))
            ki.nachsehen(self.v, cfg, jetzt)                           # danach ging schon ein Auftrag
            self.assertEqual(len(self.gefragt), n)
            pruefungen.write_text(json.dumps({'tests': {'ki:' + A['id']: {'ok': False, 'zeit': jetzt - 60}}}))
            self.antwort['A'] = 400
            ki.nachsehen(self.v, cfg, jetzt)
            self.assertGreater(len(self.gefragt), n)
            n = len(self.gefragt)
            ki.nachsehen(self.v, cfg, jetzt + 100)                     # nicht dauernd fragen
            self.assertEqual(len(self.gefragt), n)
            self.assertTrue(stand()['ok'], 'die Aufträge der Module scheitern deshalb nicht')
            self.antwort['A'] = 200
            ki.nachsehen(self.v, cfg, jetzt + ki.NACHPRUEFEN + 1)
            self.assertGreaterEqual(stand()['zeit'], int(jetzt) - 60)

    def test_planmaessig_aus_ist_kein_fehler(self):
        self.konfig(a={'zeiten': 'praxis', 'vorlauf': 0}, zeiten=Z)
        cfg = json.loads((self.t / 'ki.json').read_text())
        nachts = datetime(2026, 12, 22, 23, 0, tzinfo=ki_zeiten.ZONE).timestamp()
        ki.stand_merken(A['id'], False, 'Der KI-Dienst lehnt den Zugang ab', now=nachts - 9000)
        ki.nachsehen(self.v, cfg, nachts)
        self.assertIn(A['id'], json.loads((self.t / 'state/stand.json').read_text()))
        ki.stand_merken(A['id'], False, 'nicht erreichbar', now=nachts - 8000, grund='aus')
        ki.nachsehen(self.v, cfg, nachts)
        self.assertNotIn(A['id'], json.loads((self.t / 'state/stand.json').read_text()))

    def test_praxisbeginn_ohne_pause_aus_der_nacht(self):
        self.konfig(a={'zeiten': 'praxis', 'vorlauf': 0, 'ersatz_nach': 2}, zeiten=Z)
        def um(h, m, s=0):
            return datetime(2026, 12, 22, h, m, s, tzinfo=ki_zeiten.ZONE).timestamp()
        jetzt = [um(6, 0)]
        with mock.patch.object(ki.time, 'time', lambda: jetzt[0]):
            def lauf(t):
                jetzt[0] = t
                for _ in range(6):
                    self.v.schritt()
                    self.v.warten(5)
                ki.schlange_schritt(self.v, json.loads((self.t / 'ki.json').read_text()), t)
            x = self.w(1)
            os.utime(self.t / 'spool/telefon' / f'{x}.json', (um(6, 0),) * 2)
            for t in range(int(um(6, 0)), int(um(8, 0)), 300):
                lauf(t)
            self.assertGreater(ki.SCHLANGE.gestoert[A['id']]['bis'], um(8, 0))
            lauf(um(8, 0, 30))
            y = self.w(2)
            os.utime(self.t / 'spool/telefon' / f'{y}.json', (um(8, 0, 40),) * 2)
            (self.t / 'spool/telefon' / f'{y}.vor').touch()
            lauf(um(8, 0, 45))
            self.assertEqual((self.ergebnis(y)['text'], self.ergebnis(x)), ('Antwort B', None))
            lauf(um(8, 2, 45))
            self.assertEqual(self.ergebnis(x)['text'], 'Antwort B')

    def test_neustart_behaelt_den_beginn(self):
        self.konfig(a={'ersatz_nach': 60})
        x = self.w(1)
        self.lauf()
        seit = self.stand(59 * 60)[0][A['id']]['seit']
        with mock.patch.object(ki, 'SCHLANGE', ki.Schlange()):
            ki.SCHLANGE.erinnern(time.time() + 59 * 60 + 20)
            self.assertEqual(self.stand(59 * 60 + 21)[0][A['id']]['seit'], seit)
            self.lauf(59 * 60 + 25)
            self.assertIsNone(self.ergebnis(x))
            self.lauf(60 * 60 + 5)
            self.assertEqual(self.ergebnis(x)['text'], 'Antwort B')
        with mock.patch.object(ki, 'SCHLANGE', ki.Schlange()):         # der Dienst war lange aus oder der Stand ist unbrauchbar: von vorn
            ki.SCHLANGE.erinnern(time.time() + 86400)
            self.assertEqual(ki.SCHLANGE.ausfall, {})
            (self.t / 'state/schlange.json').write_text(json.dumps({'zeit': int(time.time()), 'ausfall': [1], 'ersatz': 3}))
            ki.SCHLANGE.erinnern(time.time() + 1)
            self.assertEqual(ki.SCHLANGE.ausfall, {})

    def test_ersatz_wird_geweckt(self):
        geweckt = []
        self.aus |= {'192.0.2.30'}
        cfg = self.konfig(a={'ersatz': C['id'], 'ersatz_nach': 0, 'wol': '02:00:00:00:00:0a'}, c={'wol': '02:00:00:00:00:0b'})
        with mock.patch.object(ki, 'WECKER', ki_zeiten.Wecker(sende=lambda p: geweckt.append(p[-1]))):
            self.w(1, ersatz=None)
            steuerung = mock.Mock(ruhe=lambda cfg: ())
            for minute in range(0, 60, 3):
                self.lauf(minute * 60)
                ki.rechner_schritt(self.v, steuerung, cfg, time.time() + minute * 60)
        self.assertEqual({0x0a, 0x0b}, set(geweckt))

    def test_ersatz_berichtigt(self):
        self.konfig(a={'ersatz_nach': 0})
        self.antwort['B'] = 404
        x = self.w(1)
        self.lauf()
        self.lauf(3600)
        self.assertEqual((self.ergebnis(x), len(self.gefragt)), (None, 1))
        self.antwort['B'] = 200
        self.konfig(a={'ersatz_nach': 0}, b={'modell': 'berichtigt'})  # der Admin ändert den Anbieter
        self.lauf(3700)
        self.assertEqual(self.ergebnis(x)['text'], 'Antwort B')
        self.antwort['B'] = 404                                        # ohne Änderung nach einigen Stunden erneut
        y = self.w(2)
        self.lauf(3800)
        self.antwort['B'] = 200
        self.lauf(3800 + ki.OHNE_ERSATZ + 60)
        self.assertEqual(self.ergebnis(y)['text'], 'Antwort B')

    def test_schluessel_abgelaufen_ist_ein_ausfall(self):
        self.aus = set()
        for code in (401, 403):
            ki.SCHLANGE.da(A['id'])
            self.antwort['A'] = code
            e, w = self.auftrag(f'eil-schluessel-{code}'), self.w(code)
            self.lauf()
            self.assertEqual((self.ergebnis(e)['text'], self.ergebnis(w)), ('Antwort B', None))
            self.lauf(301)
            self.assertEqual(self.ergebnis(w)['text'], 'Antwort B')
        self.assertIn('Schlüssel', json.loads((self.t / 'state/stand.json').read_text())[A['id']]['meldung'])
        # beim Ersatz: Der Auftrag wartet und läuft, sobald der Schlüssel stimmt
        self.konfig(a={'ersatz_nach': 0})
        self.antwort = {'A': 503, 'B': 401}
        x = self.w(9)
        self.lauf(400)
        self.antwort['B'] = 200
        self.lauf(800)
        self.assertEqual(self.ergebnis(x)['text'], 'Antwort B')

    def test_ersatz_ausgefallen_arbeitet_nicht(self):
        self.lauf()
        self.auftrag('eil-eins')
        self.lauf()
        self.assertEqual(self.stand()[1]['ersatz'][A['id']]['id'], B['id'])
        self.antwort['B'] = 500
        self.auftrag('eil-zwei')
        self.lauf()
        modul, basis = self.stand()
        self.assertEqual((basis['ersatz'], modul[A['id']]['ersatz']), ({}, ''))

    # ---- Datenschutz
    def test_ersatz_waehrend_der_anfrage_entzogen(self):
        self.aus = set()
        for i, neu in enumerate(({'a': {'ersatz': ''}}, {'b': {'bestaetigt': None}})):
            ki.SCHLANGE.da(A['id'])
            self.konfig()
            self.gefragt.clear()

            def http(url, *rest, neu=neu):
                self.konfig(**neu)
                self.http(url, *rest)
                raise ki.Weg('timed out', 'fehler', True)
            self.v.http = http
            e = self.auftrag(f'eil-entzogen-{i}')
            self.lauf()
            self.assertEqual((self.ergebnis(e)['stand'], [wer for wer, _ in self.gefragt]), ('fehler', ['A']))

    def test_extern_nur_mit_zustimmung(self):
        self.konfig(a={'ersatz_nach': 0})
        nein = [None, False, 'ja', {'anbieter': C['id'], 'extern': True}, {'anbieter': B['id']}, {'anbieter': B['id'], 'extern': 'true'}]
        for i, x in enumerate(nein):
            self.w(i, ersatz=x)
            self.auftrag(f'eil-ohne-zustimmung-{i}', ersatz=x)
        self.lauf()
        self.lauf(3600)
        self.assertEqual(self.gefragt, [])
        self.assertIsNone(self.ergebnis(f'w-{0:040x}'))
        # ohne Bestätigung in der Basis auch dann nicht, wenn das Modul zugestimmt hat
        self.konfig(a={'ersatz_nach': 0}, b={'bestaetigt': None})
        self.w(50)
        self.auftrag('eil-unbestaetigt')
        self.lauf(3700)
        self.assertEqual(self.gefragt, [])

    def test_lokaler_ersatz_ohne_angabe_und_keine_kette(self):
        self.konfig(a={'ersatz': C['id'], 'ersatz_nach': 0}, c={'ersatz': B['id'], 'ersatz_nach': 0})
        x, y = self.w(1, ersatz=None), self.w(2, ersatz=False)
        self.lauf()
        self.assertEqual((self.gefragt, self.ergebnis(x)['text'], self.ergebnis(y)), ([('C', 'klein')], 'Antwort C', None))
        self.aus.add('192.0.2.30')            # der Ersatz fällt auch aus: sein eigener Ersatz gilt nicht
        self.w(3, ersatz=JA)
        self.auftrag('eil-kette', ersatz=JA)
        self.lauf(1)
        self.lauf(3600)
        self.assertEqual(self.gefragt, [('C', 'klein')])

    # ---- Einstellung
    def test_speichern_und_entfernen(self):
        a = {k: v for k, v in A.items() if k not in ('ersatz', 'ersatz_nach')}
        cfg = {'anbieter': [a, B, C], 'vorrang': []}
        neu, _ = ki.anbieter_setzen(cfg, {**a, 'ersatz': B['id'], 'ersatz_nach': ''})
        self.assertEqual((neu['anbieter'][0]['ersatz'], neu['anbieter'][0]['ersatz_nach']), (B['id'], 5))
        neu, _ = ki.anbieter_setzen(cfg, {**a, 'ersatz': B['id'], 'ersatz_nach': '0'})
        self.assertEqual(neu['anbieter'][0]['ersatz_nach'], 0)
        for falsch in ({'ersatz': a['id']}, {'ersatz': 'ffffffff'}, {'ersatz': B['id'], 'ersatz_nach': '7'}, {'ersatz': B['id'], 'ersatz_nach': 'x'}):
            with self.assertRaises(ki.Fehler):
                ki.anbieter_setzen(cfg, {**a, **falsch})
        m = ki.fuer_modul(neu)
        self.assertEqual((m[0]['ersatz'], m[1]['ersatz']), ({'id': B['id'], 'name': 'IONOS', 'extern': True}, None))
        self.assertNotIn('192.0.2', json.dumps(m))
        self.assertNotIn('erfunden', json.dumps(m))
        self.assertEqual((ki.fuer_ansicht(neu)['anbieter'][0]['ersatz'], ki.fuer_ansicht(neu)['anbieter'][1]['ersatz']), (B['id'], ''))
        weg = ki.anbieter_entfernen(neu, B['id'])
        self.assertFalse({'ersatz', 'ersatz_nach'} & set(weg['anbieter'][0]))
        self.assertNotIn('ersatz', ki.anbieter_setzen(neu, {**a, 'ersatz': ''})[0]['anbieter'][0])


if __name__ == '__main__':
    unittest.main()
