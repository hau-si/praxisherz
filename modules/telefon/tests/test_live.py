"""Live-Gespräch mit der KI am Telefon (lib/kzf_live.py): Einstellungen, Platz, Probefrage, Wortwechsel, Ausfall, Notfall, Auflegen.
Der KI-Dienst der Basis läuft echt (core/lib/praxisherz/ki.py, Verteiler) mit nachgestelltem Anbieter; Kanal und Sprachausgabe sind
nachgestellt. Nur erfundene Daten."""
import fcntl
import json
import os
import shutil
import subprocess
import sys
import tempfile
import threading
import time
import unittest
import wave
from pathlib import Path
from types import SimpleNamespace
from unittest import mock

HERE = Path(__file__).resolve().parent
MODUL = HERE.parent
sys.path.insert(0, str(MODUL / 'lib'))
sys.path.insert(0, str(MODUL / 'kienzlefon'))
sys.path.insert(0, str(MODUL.parents[1] / 'core' / 'lib'))
sys.path.insert(0, str(HERE))
import kzf_einfach as ke  # noqa: E402
import kzf_live as kl  # noqa: E402
from test_einfach import _config  # noqa: E402

AID = 'a1b2c3d4'


class Einstellungen(unittest.TestCase):
    def test_pruefen(self):
        e = kl.pruefen({})
        self.assertFalse(e['an'])
        self.assertEqual((e['wann'], e['runden']), ('immer', 8))
        e = kl.pruefen({'an': True, 'anbieter': AID, 'anbieter_ton': AID, 'runden': 99, 'wann': 'zu', 'texte': {'nochmal': ' Bitte\nnoch einmal. ', 'fremd': 'x'},
                        'anweisung': 'Rezepte dauern zwei Werktage.',
                        'zugestimmt': {'ziele': ['t:google', 'a:' + AID], 'von': 'anna', 'name': 'Dr. med. Erika Beispiel', 'zeit': 5}})
        self.assertEqual(e['runden'], 12)
        self.assertEqual(e['texte'], {'nochmal': 'Bitte noch einmal.'})
        self.assertEqual(e['zugestimmt']['ziele'], ['a:' + AID, 't:google'])
        self.assertEqual(kl.text(e, 'nochmal'), 'Bitte noch einmal.')
        self.assertIn('KI-Assistenten', kl.text(e, 'begruessung'))
        for falsch in ({'an': True}, {'anbieter': 'x'}, {'modell': 'a b'}, {'texte': {'menue': 'x' * 601}}, {'anweisung': 'x' * 2001}):
            with self.subTest(falsch), self.assertRaises(kl.Fehler):
                kl.pruefen(falsch)

    def test_antwort_lesen(self):
        a = kl.antwort_lesen('Gern. {"antwort": "Welche **Stärke** brauchen Sie?", "fertig": false, "art": "Rezept", "zusammenfassung": "Rezept\\nRamipril", "weiter": ""}')
        self.assertEqual(a, {'antwort': 'Welche Stärke brauchen Sie?', 'fertig': False, 'art': 'rezept', 'zusammenfassung': 'Rezept Ramipril', 'weiter': ''})
        a = kl.antwort_lesen('Das habe ich notiert.')                      # kein JSON: der Text wird gesprochen
        self.assertEqual((a['antwort'], a['fertig'], a['art']), ('Das habe ich notiert.', False, 'sonstiges'))
        self.assertEqual(kl.antwort_lesen('{"antwort": "x", "weiter": "NOTFALL", "art": "erfunden", "fertig": "ja"}')['weiter'], 'notfall')
        lang = kl.vorlesbar('Erster Satz mit etwas Inhalt, der lang genug ist, damit hier gekürzt wird und nicht mitten im Wort. ' + 'Noch ein Satz. ' * 40)
        self.assertLessEqual(len(lang), kl.MAX_ANTWORT)
        self.assertTrue(lang.endswith('.'))

    def test_externe_und_plaetze(self):
        verb = {'anbieter': [{'id': AID, 'extern': False, 'plaetze': 3}, {'id': 'ffffffff', 'extern': True, 'plaetze': 2}]}
        e = kl.pruefen({'an': True, 'anbieter': AID, 'anbieter_ton': 'ffffffff'})
        self.assertEqual(kl.externe(e, verb, 'piper'), ['a:ffffffff'])
        self.assertEqual(kl.externe(e, verb, 'google'), ['a:ffffffff', 't:google'])
        self.assertEqual(kl.plaetze(e, verb), 2)
        self.assertEqual(kl.plaetze(kl.pruefen({'an': True, 'anbieter': AID, 'anbieter_ton': AID}), {'anbieter': [{'id': AID}]}), 1)

    def test_empfehlung_gleich_basis(self):
        """EMPFEHLUNG muss zu PraxisherzModul::KI_EMPFEHLUNG der Basis passen; leeres Modell nimmt sie bei IONOS."""
        if not shutil.which('php'):
            self.skipTest('php fehlt')
        hilfe = MODUL.parents[1] / 'core' / 'php' / 'modul' / 'Praxisherz.php'
        r = subprocess.run(['php', '-r', f'require {str(hilfe)!r}; echo json_encode(PraxisherzModul::KI_EMPFEHLUNG);'], capture_output=True, text=True, check=True)
        basis = json.loads(r.stdout)
        for art, je in kl.EMPFEHLUNG.items():
            for aufgabe, m in je.items():
                self.assertEqual(basis[art][aufgabe], m)
        self.assertEqual(kl.modell('', {'art': 'ionos'}, 'ton'), 'openai/whisper-large-v3')
        self.assertEqual(kl.modell('eigen', {'art': 'ionos'}, 'ton'), 'eigen')
        self.assertEqual(kl.modell('', {'art': 'lokal'}, 'gespraech'), '')

    def test_php_gleich(self):
        """TEXTE, WANN und Grenzen in src/Live.php müssen gleich bleiben."""
        if not shutil.which('php'):
            self.skipTest('php fehlt')
        code = ("require 'src/Anlage.php'; require 'src/Live.php'; echo json_encode(['t' => PraxisherzTelefon\\Live::TEXTE, 'w' => PraxisherzTelefon\\Live::WANN, "
                "'r' => PraxisherzTelefon\\Live::RUNDEN, 'm' => [PraxisherzTelefon\\Live::MAX_TEXT, PraxisherzTelefon\\Live::MAX_ANWEISUNG]]);")
        r = subprocess.run(['php', '-r', code], cwd=MODUL, capture_output=True, text=True, check=True)
        d = json.loads(r.stdout)
        self.assertEqual({k: list(v) for k, v in kl.TEXTE.items()}, d['t'])
        self.assertEqual(kl.WANN, d['w'])
        self.assertEqual(list(kl.RUNDEN), d['r'])
        self.assertEqual([kl.MAX_TEXT, kl.MAX_ANWEISUNG], d['m'])


class Kanal:
    """Nachgestellter AGI-Kanal: Tasten je Ansage, Aufnahmen als echte kleine WAV-Dateien; „ereignisse“ je Wortmeldung: '' | 'DTMF' | 'AUFGELEGT'."""

    def __init__(self, nummer: str, tasten: dict | None = None, ereignisse: list | None = None):
        self.environment = {'agi_callerid': nummer}
        self.tasten = dict(tasten or {})
        self.ereignisse = list(ereignisse or [])
        self.gespielt: list[str] = []
        self.aufnahmen: list[str] = []
        self.ziel = None

    def stream_file(self, pfad, digits=''):
        name = Path(pfad).name
        self.gespielt.append(name)
        return self.tasten.pop(name, '') if digits else ''

    def command(self, _cmd):
        return SimpleNamespace(result=0)

    def set_variable(self, *_):
        pass

    def goto(self, ziel):
        self.ziel = ziel

    def record(self, pfad, silence_seconds=0, max_seconds=0):
        p = Path(pfad)
        if p.name.startswith('teil-') and self.ereignisse:
            was = self.ereignisse.pop(0)
            if was == 'AUFGELEGT':
                from kienzlefon.agi import AgiHangup
                raise AgiHangup('aufgelegt')
            if was == 'DTMF':
                return SimpleNamespace(status='DTMF', present=False)
        p.parent.mkdir(parents=True, exist_ok=True)
        with wave.open(str(p), 'wb') as w:
            w.setnchannels(1)
            w.setsampwidth(2)
            w.setframerate(8000)
            w.writeframes(b'\1\0' * 800)
        self.aufnahmen.append(p.name)
        return SimpleNamespace(status='SUCCESS', present=True)


@unittest.skipUnless(subprocess.run([sys.executable, '-c', 'import cryptography'], capture_output=True).returncode == 0, 'python3-cryptography fehlt')
class Gespraech(unittest.TestCase):
    def setUp(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        self.t = t
        self.config = _config(t)
        self.kzf = t / 'kienzlefon'
        self.kzf.mkdir(exist_ok=True)
        (self.kzf / 'einfach.json').write_text(json.dumps({'an': True}))
        (self.kzf / 'live').mkdir()
        for n in kl.TEXTE:
            (self.kzf / 'live' / f'{n}.ulaw').write_bytes(b'x')
        (t / 'kg').write_text('')                 # Sprachausgabe der Beispiel-Konfiguration (Kokoro) „eingerichtet“
        self.einstellen()
        self.ausgang = t / 'ki' / 'telefon'
        self.ausgang.mkdir(parents=True)
        (t / 'verb.json').write_text(json.dumps({'ki': {'ausgang': str(self.ausgang), 'anbieter': [
            {'id': AID, 'name': 'KI-Server', 'art': 'lokal', 'extern': False, 'bereit': True, 'modell': 'modell-text', 'modell_ton': 'modell-ton', 'plaetze': 1}]}}))
        # KI-Dienst der Basis mit nachgestelltem Anbieter
        from praxisherz import ki
        self.ki = ki
        (t / 'etc').mkdir()
        (t / 'etc' / 'ki.json').write_text(json.dumps({'anbieter': [{'id': AID, 'name': 'KI-Server', 'art': 'lokal', 'url': 'http://192.0.2.20:11434/v1', 'modell': 'modell-text',
                                                                     'modell_ton': 'modell-ton', 'plaetze': 1}], 'vorrang': [], 'module': ['telefon']}))
        for name, wert in (('CONFIG', t / 'etc' / 'ki.json'), ('SPOOL', t / 'ki'), ('STATE', t / 'state-ki'), ('log', lambda _t: None)):
            p = mock.patch.object(ki, name, wert)
            p.start()
            self.addCleanup(p.stop)
        self.gehoert: list[str] = []      # was der Anrufer sagt (Antworten der Spracherkennung)
        self.antworten: list = []         # Antworten der KI (dict → JSON, str, oder 500 = Fehler)
        self.anfragen: list[tuple[str, bytes]] = []
        self.stopp = threading.Event()
        klasse = ke.ablauf_klasse()

        class Test(klasse):
            def _worker_healthy(self):
                return True
        self.Klasse = Test
        p = mock.patch.object(kl, 'VERBINDUNG', t / 'verb.json')
        p.start()
        self.addCleanup(p.stop)
        self.gesprochen: list[str] = []

        def sprechen(_config, _daten, satz, ziel):
            self.gesprochen.append(satz)
            return ziel
        self.echt = kl.sprechen
        p = mock.patch.object(kl, 'sprechen', sprechen)
        p.start()
        self.addCleanup(p.stop)

    def einstellen(self, **mehr):
        (self.t / 'live.json').write_text(json.dumps({'an': True, 'anbieter': AID, 'anbieter_ton': AID, **mehr}))

    def http(self, url, _kopf, koerper, _zeit):
        self.anfragen.append((url, koerper))
        if url.endswith('/audio/transcriptions'):
            if getattr(self, 'ton_fehler', False):
                return 500, b'{}'
            return 200, json.dumps({'text': self.gehoert.pop(0) if self.gehoert else ''}).encode()
        d = json.loads(koerper)
        if 'bereit' in d['messages'][0]['content']:
            return 200, json.dumps({'choices': [{'message': {'content': 'bereit'}}]}).encode()
        a = self.antworten.pop(0) if self.antworten else 500
        if a == 500:
            return 500, b'{"error": {"message": "Modell nicht geladen"}}'
        return 200, json.dumps({'choices': [{'message': {'content': a if isinstance(a, str) else json.dumps(a, ensure_ascii=False)}}]}).encode()

    def dienst(self):
        """Der KI-Dienst der Basis im Hintergrund (wie praxisherz-ki.service, nur schneller)."""
        v = self.ki.Verteiler(http=self.http)

        def lauf():
            while not self.stopp.is_set():
                v.schritt()
                time.sleep(0.02)
            v.warten(5)
        th = threading.Thread(target=lauf, daemon=True)
        th.start()
        self.addCleanup(th.join, 10)
        self.addCleanup(self.stopp.set)

    def anruf(self, kanal: Kanal, *, telefon: bool = True, bekannt: bool = False):
        cls = type(self.config)
        with mock.patch.object(cls, 'practice_is_open', return_value=telefon), mock.patch.object(cls, 'phone_is_open', return_value=telefon), \
                mock.patch.object(cls, 'specialist_is_available', return_value=False), mock.patch.object(cls, 'current_override', return_value=None), \
                mock.patch.object(ke, 'OHNE_FRAGE', {True: 100, False: 0}), mock.patch.object(ke, 'nummer_bekannt', return_value=bekannt):
            self.Klasse(self.config, kanal, self.kzf).run()
        return kanal

    def vorgaenge(self) -> list[dict]:
        return [json.loads(p.read_text()) for p in self.kzf.rglob('call.json')]

    def frei(self) -> bool:
        """Ist der Platz wieder frei und der Ausgang leer?"""
        with open(self.kzf / 'live' / 'platz-1.lock', 'a+b') as f:
            try:
                fcntl.flock(f.fileno(), fcntl.LOCK_EX | fcntl.LOCK_NB)
            except OSError:
                return False
        return not [p.name for p in self.ausgang.iterdir()] and not list((self.kzf / 'live').glob('gespraech-*'))

    def test_gespraech_bis_zum_anliegen(self):
        self.dienst()
        self.gehoert = ['Ich brauche ein Rezept für Ramipril.', 'Fünf Milligramm, hundert Stück.']
        self.antworten = [{'antwort': 'Gern. Welche Stärke und welche Packungsgröße brauchen Sie?', 'fertig': False, 'art': 'rezept', 'zusammenfassung': '', 'weiter': ''},
                          {'antwort': 'Vielen Dank, ich gebe das an das Praxisteam weiter.', 'fertig': True, 'art': 'rezept',
                           'zusammenfassung': 'Rezept Ramipril 5 mg, 100 Stück. Nicht dringend.', 'weiter': ''}]
        k = self.anruf(Kanal('0309999999'))
        self.assertEqual(k.aufnahmen, ['teil-01.wav', 'teil-02.wav', 'name.wav', 'geburtsdatum.wav'])
        self.assertEqual([g for g in k.gespielt if g in ('begruessung', 'person', 'name', 'geburtsdatum', 'danke') or g.startswith('antwort')],
                         ['begruessung', 'antwort-01', 'antwort-02', 'person', 'name', 'geburtsdatum', 'danke'])
        self.assertNotIn('rezept_menue', k.gespielt)
        self.assertEqual(self.gesprochen, ['Gern. Welche Stärke und welche Packungsgröße brauchen Sie?', 'Vielen Dank, ich gebe das an das Praxisteam weiter.'])
        v = self.vorgaenge()
        self.assertEqual(len(v), 1)
        kf = v[0]['_kienzlefon']
        self.assertEqual((kf['ivr_kategorie'], kf['status'], kf['abschluss'], kf['ki_gespraech']), ('rezept_ueberweisung', 'queue', 'abgeschlossen', True))
        a = {x['datei']: x for x in kf['audio']}
        self.assertEqual(a['audio/anliegen.wav']['status'], 'transcribed')
        text = a['audio/anliegen.wav']['transkript']
        self.assertTrue(text.startswith('Rezept Ramipril 5 mg, 100 Stück. Nicht dringend. [KI-Gespräch] Anrufer: Ich brauche ein Rezept für Ramipril.'), text)
        self.assertIn('Assistenz: Gern.', text)
        self.assertEqual(a['audio/name.wav']['status'], 'recorded')                  # die Person wandelt Whisper wie bisher um
        with wave.open(str(next(self.kzf.rglob('anliegen.wav'))), 'rb') as w:
            self.assertEqual(w.getnframes(), 800 + 4000 + 800)                      # beide Wortmeldungen, eine halbe Sekunde Pause dazwischen
        # An die KI gingen: Probefrage, zwei Aufnahmen des Anliegens, zwei Wortwechsel – nie die Aufnahmen zur Person
        self.assertEqual(sum(1 for u, _ in self.anfragen if u.endswith('/audio/transcriptions')), 2)
        chats = [json.loads(b) for u, b in self.anfragen if u.endswith('/chat/completions')]
        self.assertEqual(len(chats), 3)
        letzte = chats[-1]
        self.assertIn('Praxis', letzte['messages'][0]['content'])
        self.assertIn('Fragen Sie nie nach Name', letzte['messages'][0]['content'])
        self.assertIn('"weiter" auf "praxis"', letzte['messages'][0]['content'])     # Telefonzeit: Weitergabe an einen Menschen möglich
        self.assertIn('Anrufer: Fünf Milligramm, hundert Stück.', letzte['messages'][1]['content'])
        self.assertEqual(letzte['response_format'], {'type': 'json_object'})
        self.assertTrue(self.frei())

    def test_kein_platz_frei_weiter_wie_bisher(self):
        self.dienst()
        with open(self.kzf / 'live' / 'platz-1.lock', 'a+b') as belegt:
            fcntl.flock(belegt.fileno(), fcntl.LOCK_EX)
            k = self.anruf(Kanal('0309999999', {'rezept_menue': '1'}))
        self.assertNotIn('begruessung', k.gespielt)
        self.assertEqual(k.aufnahmen, ['name.wav', 'geburtsdatum.wav', 'anliegen.wav'])
        self.assertEqual(self.anfragen, [])
        self.assertNotIn('ki_gespraech', self.vorgaenge()[0]['_kienzlefon'])

    def test_zwei_plaetze_zwei_gespraeche(self):
        d = json.loads((self.t / 'verb.json').read_text())
        d['ki']['anbieter'][0]['plaetze'] = 2
        (self.t / 'verb.json').write_text(json.dumps(d))
        with open(self.kzf / 'live' / 'platz-1.lock', 'a+b') as belegt:
            fcntl.flock(belegt.fileno(), fcntl.LOCK_EX)
            g = kl.starten(SimpleNamespace(config=mock.Mock(phone_is_open=lambda: True, tts=self.config.tts)), self.t, self.kzf)
            self.assertIsNotNone(g)
            self.assertTrue(g.platz.name.endswith('platz-2.lock'))
            self.assertIsNone(kl.starten(SimpleNamespace(config=mock.Mock(phone_is_open=lambda: True, tts=self.config.tts)), self.t, self.kzf))
            g.ende()

    def test_ki_antwortet_nicht_auf_die_probe(self):
        with mock.patch.object(kl, 'WARTEN_PROBE', 0.3):                             # kein Dienst läuft
            k = self.anruf(Kanal('0309999999', {'termin_menue': '2'}))
        self.assertNotIn('begruessung', k.gespielt)
        self.assertEqual(k.aufnahmen[-1], 'grund.wav')
        self.assertTrue(self.frei())

    def ersatz(self, extern: bool, zugestimmt: bool) -> None:
        """Zweiter Anbieter als Ersatz des ersten; der erste antwortet auf nichts."""
        eid = 'e0e0e0e0'
        v = json.loads((self.t / 'verb.json').read_text())
        v['ki']['anbieter'][0]['ersatz'] = {'id': eid, 'name': 'Ersatz', 'extern': extern}
        v['ki']['anbieter'].append({'id': eid, 'name': 'Ersatz', 'art': 'ionos' if extern else 'lokal', 'extern': extern, 'bereit': True,
                                    'modell': 'e-text', 'modell_ton': 'e-ton', 'plaetze': 2})
        (self.t / 'verb.json').write_text(json.dumps(v))
        c = json.loads((self.t / 'etc/ki.json').read_text())
        c['anbieter'][0]['ersatz'] = eid
        c['anbieter'].append({'id': eid, 'name': 'Ersatz', 'art': 'ionos', 'schluessel': 'erfunden-123',
                              'modell': 'e-text', 'modell_ton': 'e-ton', 'plaetze': 2, 'bestaetigt': {'zeit': 1}} if extern
                             else {'id': eid, 'name': 'Ersatz', 'art': 'lokal', 'url': 'http://192.0.2.30:11434/v1', 'modell': 'e-text', 'modell_ton': 'e-ton', 'plaetze': 2})
        (self.t / 'etc/ki.json').write_text(json.dumps(c))
        self.einstellen(modell='fest', ersatz_ja={eid: {'anbieter': 'Ersatz', 'name': 'Dr. med. Erika Beispiel'}} if zugestimmt else [])
        echt = self.http

        def http(url, kopf, koerper, zeit):
            if '192.0.2.20' in url:
                raise self.ki.Weg('KI-Dienst nicht erreichbar')
            return echt(url, kopf, koerper, zeit)
        self.http = http
        for was, wert in (('SCHLANGE', self.ki.Schlange()), ('ERREICHBAR', lambda h, p: h != '192.0.2.20')):
            p = mock.patch.object(self.ki, was, wert)
            p.start()
            self.addCleanup(p.stop)

    def ersatz_fuehrt(self, extern: bool) -> None:
        self.ersatz(extern, True)
        self.gehoert = ['Ich brauche Ramipril.']
        self.antworten = [{'antwort': 'Alles notiert.', 'fertig': True, 'art': 'rezept', 'zusammenfassung': 'Rezept Ramipril', 'weiter': ''}]
        self.dienst()
        self.anruf(Kanal("0309999999"))
        self.assertIn('Alles notiert.', self.gesprochen)
        texte = [json.loads(k)['model'] for u, k in self.anfragen if u.endswith('/chat/completions')]
        self.assertGreaterEqual(len(texte), 2)                     # Probe und Gespräch
        self.assertNotIn('fest', texte)                            # das eigene Modell gilt nur beim Hauptanbieter
        self.assertTrue(self.frei())

    # Zwei Tests statt einer Schleife: Der KI-Dienst des ersten Durchgangs liefe sonst weiter und nähme dem zweiten Aufträge weg.
    def test_ersatz_fuehrt_das_gespraech(self):
        self.ersatz_fuehrt(False)

    def test_externer_ersatz_fuehrt_das_gespraech(self):
        self.ersatz_fuehrt(True)

    def test_externer_ersatz_ohne_zustimmung_tastenmenue(self):
        self.ersatz(True, False)
        self.dienst()
        self.anruf(Kanal("0309999999"))
        self.assertEqual((self.anfragen, self.gesprochen), ([], []))
        self.assertTrue(self.frei())

    def test_taste_fuehrt_ins_menue(self):
        self.dienst()
        k = self.anruf(Kanal('0309999999', {'begruessung': '3'}))                    # Taste während der Ansage der KI: gilt gleich im Menü
        self.assertEqual(k.ziel, self.config.ivr.queue_context)
        self.assertEqual(self.vorgaenge(), [])
        k = self.anruf(Kanal('0309999999', {'rezept_menue': '1'}, ['DTMF']))         # Taste statt einer Wortmeldung
        self.assertIn('rezept_menue', k.gespielt)
        self.assertEqual(k.aufnahmen, ['name.wav', 'geburtsdatum.wav', 'anliegen.wav'])
        self.assertTrue(self.frei())

    def test_nicht_verstanden(self):
        self.dienst()
        self.gehoert = ['', 'Untertitel der Amara.org-Community']
        k = self.anruf(Kanal('0309999999', {'praxis_menue': '3'}))
        self.assertEqual([g for g in k.gespielt if g in ('nochmal', 'menue')], ['nochmal', 'menue'])
        self.assertEqual(k.ziel, self.config.ivr.queue_context)
        self.assertEqual(self.vorgaenge(), [])

    def test_ki_faellt_mitten_im_gespraech_aus(self):
        self.dienst()
        self.gehoert = ['Ich hätte gern einen Termin zur Blutabnahme.']
        self.antworten = [500]
        k = self.anruf(Kanal('0301234567'), bekannt=True)
        self.assertIn('aufnahme', k.gespielt)
        self.assertEqual(k.aufnahmen, ['teil-01.wav', 'name.wav'])
        kf = self.vorgaenge()[0]['_kienzlefon']
        self.assertEqual(kf['ivr_kategorie'], 'ki_gespraech')
        self.assertIn('Anrufer: Ich hätte gern einen Termin zur Blutabnahme.', kf['audio'][0]['transkript'])
        self.assertTrue(self.frei())

    def test_spracherkennung_faellt_aus_aufnahme_bleibt(self):
        self.dienst()
        self.ton_fehler = True
        k = self.anruf(Kanal('0301234567'), bekannt=True)
        self.assertIn('aufnahme', k.gespielt)
        eintrag = self.vorgaenge()[0]['_kienzlefon']['audio'][0]
        self.assertEqual((eintrag['datei'], eintrag['status'], eintrag['transkript']), ('audio/anliegen.wav', 'recorded', ''))   # Whisper wandelt wie sonst um

    def test_sprachausgabe_faellt_aus_aufnahme_bleibt(self):
        """Die Antwort der KI lässt sich nicht sprechen: Das Gesagte wird trotzdem ein Anliegen."""
        self.dienst()
        self.gehoert = ['Ich brauche ein Rezept für Ramipril.']
        self.antworten = [{'antwort': 'Welche Stärke?', 'fertig': False, 'art': 'rezept', 'zusammenfassung': 'Rezept Ramipril.', 'weiter': ''}]
        from kienzlefon.prompts import PromptGenerator
        for fehler in (OSError('Programm fehlt'), KeyError('stimme')):
            with self.subTest(type(fehler).__name__), mock.patch.object(kl, 'sprechen', self.echt), mock.patch.object(PromptGenerator, '_tts_command', side_effect=fehler):
                self.gehoert[:] = ['Ich brauche ein Rezept für Ramipril.']
                self.antworten[:] = [{'antwort': 'Welche Stärke?', 'fertig': False, 'art': 'rezept', 'zusammenfassung': 'Rezept Ramipril.', 'weiter': ''}]
                vorher = len(self.vorgaenge())
                self.anruf(Kanal('0301234567'), bekannt=True)
                neu = self.vorgaenge()
                self.assertEqual(len(neu), vorher + 1)
                self.assertTrue(all('Ramipril' in v['_kienzlefon']['audio'][0]['transkript'] and v['_kienzlefon']['status'] == 'queue' for v in neu))
                self.assertTrue(self.frei())

    def test_notfall(self):
        self.dienst()
        self.gehoert = ['Ich habe starke Schmerzen in der Brust.']
        self.antworten = [{'antwort': '', 'fertig': False, 'art': 'sonstiges', 'zusammenfassung': 'Brustschmerz, dringend.', 'weiter': 'notfall'}]
        k = self.anruf(Kanal('0309999999'))
        self.assertIn('notfall', k.gespielt)
        self.assertEqual(k.ziel, self.config.ivr.queue_context)
        self.assertEqual(k.aufnahmen, ['teil-01.wav'])
        kf = self.vorgaenge()[0]['_kienzlefon']
        self.assertTrue(kf['audio'][0]['transkript'].startswith('NOTFALL-HINWEIS'))
        self.assertEqual(kf['abschluss'], 'ki_notfall')

    def test_mit_einem_menschen_sprechen(self):
        self.dienst()
        self.gehoert = ['Ich möchte bitte mit jemandem sprechen.']
        self.antworten = [{'antwort': 'Ich verbinde Sie.', 'fertig': False, 'art': 'sonstiges', 'zusammenfassung': '', 'weiter': 'praxis'}]
        k = self.anruf(Kanal('0309999999'))
        self.assertEqual(k.ziel, self.config.ivr.queue_context)
        self.assertEqual(self.vorgaenge(), [])
        # außerhalb der Telefonzeit erfährt die KI, dass das nicht geht, und nimmt das Anliegen auf
        self.gehoert = ['Ich möchte bitte mit jemandem sprechen.']
        self.antworten = [{'antwort': 'Wir sind gerade nicht erreichbar, ich gebe Ihre Bitte um Rückruf weiter.', 'fertig': True,
                           'art': 'rueckruf', 'zusammenfassung': 'Bittet um Rückruf.', 'weiter': 'praxis'}]
        k = self.anruf(Kanal('0309999999'), telefon=False)
        self.assertIsNone(k.ziel)
        self.assertIn('nicht erreichbar', json.loads(self.anfragen[-1][1])['messages'][0]['content'])
        self.assertEqual(len(self.vorgaenge()), 1)

    def test_auflegen_behaelt_das_gesagte(self):
        self.dienst()
        self.gehoert = ['Ich brauche eine Überweisung zum Hautarzt.']
        self.antworten = [{'antwort': 'Weswegen brauchen Sie die Überweisung?', 'fertig': False, 'art': 'ueberweisung', 'zusammenfassung': 'Überweisung Hautarzt.', 'weiter': ''}]
        k = self.anruf(Kanal('0309999999', None, ['', 'AUFGELEGT']))
        self.assertEqual(k.aufnahmen, ['teil-01.wav'])
        kf = self.vorgaenge()[0]['_kienzlefon']
        self.assertEqual((kf['ivr_kategorie'], kf['status'], kf['abschluss']), ('rezept_ueberweisung', 'queue', 'aufgelegt_oder_abgebrochen'))
        self.assertTrue(self.frei())

    def test_hoechstens_so_viele_wortwechsel(self):
        self.dienst()
        self.einstellen(runden=3)
        self.gehoert = ['Eins.', 'Zwei.', 'Drei.', 'Vier.']
        self.antworten = [{'antwort': 'Und weiter?', 'fertig': False}] * 4
        k = self.anruf(Kanal('0301234567'), bekannt=True)
        self.assertEqual(k.aufnahmen, ['teil-01.wav', 'teil-02.wav', 'teil-03.wav', 'name.wav'])
        letzte = json.loads([b for u, b in self.anfragen if u.endswith('/chat/completions')][-1])
        self.assertIn('letzte Wortwechsel', letzte['messages'][1]['content'])

    def test_wann_und_bereitschaft(self):
        self.dienst()
        self.einstellen(wann='zu')
        k = self.anruf(Kanal('0309999999', {'praxis_menue': '3'}))                   # Telefonzeit: Gespräch nur außerhalb
        self.assertNotIn('begruessung', k.gespielt)
        self.einstellen()
        e, verb = kl.lesen(self.t), kl.verbindung()
        self.assertEqual(kl.grund(e, verb, self.config, self.t, self.kzf), '')
        (self.kzf / 'live' / 'notfall.ulaw').unlink()
        self.assertIn('Ansagen', kl.grund(e, verb, self.config, self.t, self.kzf))
        (self.kzf / 'live' / 'notfall.ulaw').write_bytes(b'x')
        (self.t / 'kg').unlink()
        self.assertIn('Kokoro', kl.grund(e, verb, self.config, self.t, self.kzf))
        (self.t / 'kg').write_text('')
        piper = SimpleNamespace(tts=SimpleNamespace(engine='piper'))
        self.assertIn('Piper', kl.sprachausgabe(piper, self.t))
        (self.t / 'piper' / 'venv' / 'bin').mkdir(parents=True)
        (self.t / 'piper' / 'venv' / 'bin' / 'python').write_text('')
        (self.t / 'piper' / 'bereit.json').write_text('{}')
        self.assertEqual(kl.sprachausgabe(piper, self.t), '')
        verb['anbieter'][0]['extern'] = True                                         # externer Anbieter: nur mit Zustimmung im Modul
        self.assertIn('Zustimmung', kl.grund(e, verb, self.config, self.t, self.kzf))
        e['zugestimmt'] = {'ziele': ['a:' + AID]}
        self.assertEqual(kl.grund(e, verb, self.config, self.t, self.kzf), '')
        verb['anbieter'][0]['modell_ton'] = ''
        self.assertIn('Aufnahmen', kl.grund(e, verb, self.config, self.t, self.kzf))
        self.assertEqual(kl.grund(e, {}, self.config, self.t, self.kzf)[:20], 'Die KI-Verbindung de')

    def test_auftraege_fuer_die_gruppe_lesbar(self):
        a = kl.Auftraege(self.ausgang)
        alt = os.umask(0o077)                                                        # wie im Dienst der Anlage
        try:
            name = a.text(AID, 'x', 'y')
        finally:
            os.umask(alt)
        self.assertTrue(name.startswith('eil-'))
        self.assertEqual(oct((self.ausgang / f'{name}.json').stat().st_mode & 0o777), '0o640')
        a.weg(name)


if __name__ == '__main__':
    unittest.main()
