"""Einfacher Telefonablauf (lib/kzf_einfach.py): Prüfung der Einstellungen, Zeitabschnitte „geschlossen“ mit Vertretung und
Bereitschaftsdienst, Telefonbuch und der Ablauf am Telefon mit nachgestelltem Kanal. Nur erfundene Daten (Praxis Beispiel, 0301234…)."""
import json
import shutil
import sqlite3
import subprocess
import sys
import tempfile
import unittest
from datetime import date, datetime, timedelta
from pathlib import Path
from types import SimpleNamespace
from unittest import mock

HERE = Path(__file__).resolve().parent
MODUL = HERE.parent
sys.path.insert(0, str(MODUL / 'lib'))
sys.path.insert(0, str(MODUL / 'kienzlefon'))
import kzf_einfach as ke  # noqa: E402

MONTAG = date(2026, 12, 7)          # ein Montag


def paket(**mehr) -> dict:
    p = {'format': 1, 'praxis': 'Praxis Beispiel',
         'woche': {'sprech': {'mo': ['08:00-12:00', '14:00-18:00'], 'di': ['08:00-12:00'], 'mi': [], 'do': ['08:00-12:00'], 'fr': ['08:00-12:00'], 'sa': [], 'so': []},
                   'telefon': {'mo': ['08:00-12:00'], 'di': ['08:00-12:00'], 'mi': [], 'do': [], 'fr': [], 'sa': [], 'so': []}},
         'praxen': [{'id': 'a1b2c3d4e5f60718', 'name': 'Praxis Dr. Erika Beispiel', 'strasse': 'Musterweg 1', 'ort': '12345 Musterstadt', 'telefon': '030 1234567'}],
         'ereignisse': [], 'dienste': []}
    p.update(mehr)
    return p


class Einstellungen(unittest.TestCase):
    def test_vorgaben(self):
        e = ke.pruefen({})
        self.assertTrue(e['an'])
        self.assertEqual(e['tasten'], {'rezept': '1', 'termin': '2', 'praxis': '3', 'fach': '9'})
        a = ke.ansagen(e)
        self.assertIn('die 1', a['rezept_menue'])
        self.assertIn('die 9', a['fach_menue'])

    def test_fehler(self):
        with self.assertRaises(ke.Fehler):
            ke.pruefen({'tasten': {'rezept': '1', 'termin': '1'}})
        with self.assertRaises(ke.Fehler):
            ke.pruefen({'tasten': {'rezept': '', 'termin': ''}})
        with self.assertRaises(ke.Fehler):
            ke.pruefen({'tasten': {'praxis': '12'}})
        with self.assertRaises(ke.Fehler):
            ke.pruefen({'texte': {'danke': 'x' * 601}})

    def test_taste_aus_und_eigener_text(self):
        e = ke.pruefen({'tasten': {'praxis': ''}, 'texte': {'danke': ' Danke\nschön ', 'unbekannt': 'x'}})
        self.assertNotIn('praxis_menue', ke.ansagen(e))
        self.assertEqual(e['texte'], {'danke': 'Danke schön'})

    def test_php_gleich(self):
        """TEXTE/TASTEN/FUNKTIONEN in src/Einfach.php müssen gleich bleiben."""
        if not shutil.which('php'):
            self.skipTest('php fehlt')
        code = ("require 'src/Anlage.php'; require 'src/Einfach.php'; echo json_encode(['t' => PraxisherzTelefon\\Einfach::TEXTE, "
                "'k' => PraxisherzTelefon\\Einfach::TASTEN, 'f' => PraxisherzTelefon\\Einfach::FUNKTIONEN]);")
        r = subprocess.run(['php', '-r', code], cwd=MODUL, capture_output=True, text=True, check=True)
        d = json.loads(r.stdout)
        self.assertEqual({k: list(v) for k, v in ke.TEXTE.items()}, d['t'])
        self.assertEqual(ke.TASTEN, d['k'])
        self.assertEqual(ke.FUNKTIONEN, d['f'])


class KurzeBegruessung(unittest.TestCase):
    def test_nur_die_vorgabe_wird_gekuerzt(self):
        import anlage
        alt = {n: a for n, (a, _) in anlage.ANSAGEN_KURZ.items()}
        beispiel = (MODUL / 'kienzlefon' / 'config' / 'kienzlefon.toml.example').read_text(encoding='utf-8')
        import tomllib
        vorher = tomllib.loads(beispiel)['ansagen']
        for n in alt:                       # die alten Texte sind genau die Vorgabe von Kienzlefon
            self.assertEqual(vorher[n], alt[n])
        nachher = tomllib.loads(anlage.ansagen_kuerzen(beispiel))['ansagen']
        for n, (_, neu) in anlage.ANSAGEN_KURZ.items():
            self.assertEqual(nachher[n], neu)
            self.assertLess(len(neu), len(alt[n]))
        self.assertEqual({k: v for k, v in nachher.items() if k not in alt}, {k: v for k, v in vorher.items() if k not in alt})
        eigen = anlage.toml_set(beispiel, 'ansagen', 'greeting_open', 'Eigene Begrüßung der Praxis.')
        self.assertEqual(tomllib.loads(anlage.ansagen_kuerzen(eigen))['ansagen']['greeting_open'], 'Eigene Begrüßung der Praxis.')

    def test_texte_kurz(self):
        for name, (_, satz) in ke.TEXTE.items():
            if name.endswith('_menue'):
                self.assertLessEqual(len(satz), 50, name)
                self.assertIn('{taste}', satz)


class Zeiten(unittest.TestCase):
    e = ke.pruefen({})

    def test_abends_bis_morgen(self):
        jetzt = datetime.combine(MONTAG, datetime.min.time()).replace(hour=19)
        liste = ke.abschnitte(paket(), jetzt, self.e, tage=3)
        x = next(a for a in liste if a['von'] <= jetzt < a['bis'])
        self.assertIn('Wir sind morgen ab 8 Uhr wieder für Sie da.', x['text'])
        self.assertIn('1 1 2', x['text'])
        # Mittagspause am Montag
        mittag = next(a for a in liste if a['von'] == jetzt.replace(hour=12))
        self.assertEqual(mittag['bis'], jetzt.replace(hour=14))
        self.assertIn('heute ab 14 Uhr', mittag['text'])

    def test_mittwoch_bereitschaftsdienst_und_wochentag(self):
        dienste = [{'wann': 'mi', 'von': '13:00', 'bis': '19:00', 'praxis': 'a1b2c3d4e5f60718'}]
        jetzt = datetime.combine(MONTAG + timedelta(days=2), datetime.min.time()).replace(hour=9)
        liste = ke.abschnitte(paket(dienste=dienste), jetzt, self.e, tage=3)
        vorher = next(a for a in liste if a['von'] <= jetzt < a['bis'])
        self.assertIn('Heute ab 13 Uhr übernimmt den ärztlichen Bereitschaftsdienst: Praxis Dr. Erika Beispiel, Musterweg 1, 1 2 3 4 5 Musterstadt, Telefon 0 3 0, 1 2 3 4 5 6 7.',
                      vorher['text'])
        waehrend = next(a for a in liste if a['von'] <= jetzt.replace(hour=15) < a['bis'])
        self.assertIn('übernimmt bis 19 Uhr', waehrend['text'])
        self.assertIn('Wir sind morgen ab 8 Uhr', waehrend['text'])

    def test_dienst_datum_vor_feiertag_vor_wochentag(self):
        """Gleiche Regel wie Zeiten::diensteAm der Basis und oeffnung.js der Homepage; 24.12. und 31.12. nur mit Eintrag mit Datum."""
        def d(w, von, datum=''):
            return {'wann': w, 'datum': datum, 'von': von, 'bis': '21:00', 'praxis': 'a1b2c3d4e5f60718'}
        frei = {date(2026, 12, 24), date(2026, 12, 25), date(2026, 12, 26)}

        def beginn(p, tag):
            return [a.hour for a, _, _ in ke.dienste(p, tag, frei)]
        p = paket(dienste=[d('do', '14:00'), d('fr', '15:00'), d('sa', '10:00'), d('feiertag', '09:00'), d('datum', '08:00', '2026-12-26')])
        self.assertEqual(beginn(p, date(2026, 12, 24)), [14])   # ohne Eintrag mit Datum der Wochentag
        self.assertEqual(beginn(p, date(2026, 12, 25)), [9])
        self.assertEqual(beginn(p, date(2026, 12, 26)), [8])    # Datum ersetzt Feiertag und Samstag
        self.assertEqual(beginn(p, date(2026, 12, 19)), [10])
        p = paket(dienste=[d('fr', '15:00'), d('datum', '09:00', '2026-12-24')])
        self.assertEqual(beginn(p, date(2026, 12, 25)), [15])   # kein Eintrag „an Feiertagen“: Wochentag
        self.assertEqual(beginn(p, date(2026, 12, 24)), [9])

    def test_dienst_im_urlaub_an_feiertag_und_heiligabend(self):
        """Der Feiertag liegt im Urlaub (nur in der Liste „feiertage“); den 24.12. liefert die Basis fertig mit Datum („Jedes Jahr wiederholen“ bzw. Bayern)."""
        def d(w, von, datum=''):
            return {'wann': w, 'datum': datum, 'von': von, 'bis': '21:00', 'praxis': 'a1b2c3d4e5f60718'}
        p = paket(dienste=[d('fr', '16:00'), d('do', '18:00'), d('feiertag', '09:00'), *(d('datum', '10:00', f'{j}-12-24') for j in (2026, 2027, 2028))],
                  ereignisse=[{'id': 'u1', 'art': 'urlaub', 'von': '2026-12-23', 'bis': '2027-01-03', 'vertretung': []}],
                  feiertage={'tage': [{'datum': t, 'name': 'x'} for t in ('2026-12-24', '2026-12-25', '2026-12-26', '2027-01-01')]})
        frei = ke.feiertage(p)
        tage = (date(2026, 12, 24), date(2026, 12, 25), date(2027, 1, 1), date(2026, 12, 31), date(2027, 12, 24))
        self.assertEqual([[a.hour for a, _, _ in ke.dienste(p, t, frei)] for t in tage], [[10], [9], [9], [18], [10]])
        p['feiertage']['tage'][1]['dienst'] = False   # wie Rosenmontag: geschlossen, aber Dienst wie am Wochentag
        self.assertEqual([a.hour for a, _, _ in ke.dienste(p, date(2026, 12, 25), ke.feiertage(p))], [16])
        del p['feiertage']['tage'][1]['dienst']
        texte = {x['von']: x['text'] for x in ke.abschnitte(p, datetime(2026, 12, 23, 12), ke.pruefen({}), 4)}
        self.assertIn('übernimmt bis 21 Uhr', texte[datetime(2026, 12, 24, 10)])
        self.assertIn('übernimmt bis 21 Uhr', texte[datetime(2026, 12, 25, 9)])

    def test_plz_einzeln(self):
        self.assertEqual(ke.plz_sprechen('83411 Beispielstadt'), '8 3 4 1 1 Beispielstadt')
        self.assertEqual(ke.plz_sprechen('Beispielstadt 1234'), 'Beispielstadt 1234')   # nur fünfstellig

    def test_urlaub_mit_vertretung(self):
        di = (MONTAG + timedelta(days=1)).isoformat()
        fr = (MONTAG + timedelta(days=4)).isoformat()
        ev = [{'id': 'u1', 'art': 'urlaub', 'von': di, 'bis': fr,
               'vertretung': [{'von': di, 'bis': fr, 'praxen': [{'name': 'Praxis Dr. Max Mustermann', 'telefon': '030 7654321'}]}]}]
        jetzt = datetime.combine(MONTAG + timedelta(days=1), datetime.min.time()).replace(hour=10)
        liste = ke.abschnitte(paket(ereignisse=ev), jetzt, self.e, tage=8)
        x = next(a for a in liste if a['von'] <= jetzt < a['bis'])
        self.assertIn('Heute vertritt uns Praxis Dr. Max Mustermann, Telefon 0 3 0, 7 6 5 4 3 2 1.', x['text'])
        self.assertIn('Wir sind am Montag ab 8 Uhr wieder für Sie da.', x['text'])


class Telefonbuch(unittest.TestCase):
    def test_bekannt(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        con = sqlite3.connect(t / 'patienten.sqlite')
        con.execute("CREATE TABLE meta (k TEXT PRIMARY KEY, v TEXT)")
        con.execute("CREATE TABLE patienten (rid INTEGER PRIMARY KEY, nummer TEXT, nachname TEXT, vorname TEXT, geburt TEXT, art TEXT)")
        con.execute("CREATE TABLE telefone (rid INTEGER, original TEXT, schluessel TEXT)")
        con.execute("INSERT INTO meta VALUES ('ortsvorwahl', '030')")
        con.execute("INSERT INTO patienten VALUES (1, '4711', 'Mustermann', 'Max', '', 'patient'), (2, '', 'Labor Beispiel', '', '', 'fest')")
        con.execute("INSERT INTO telefone VALUES (1, '0301234567', '49301234567'), (2, '0307654321', '49307654321')")
        con.commit()
        con.close()
        p = mock.patch.dict('os.environ', {'PRAXISHERZ_PATIENTEN_ORDNER': str(t)})
        p.start()
        self.addCleanup(p.stop)
        self.assertTrue(ke.nummer_bekannt(t, '+49 30 1234567'))
        self.assertTrue(ke.nummer_bekannt(t, '0301234567'))
        self.assertFalse(ke.nummer_bekannt(t, '0307654321'))     # feste Nummer, kein Patient
        self.assertFalse(ke.nummer_bekannt(t, '0309999999'))
        self.assertFalse(ke.nummer_bekannt(t, None))
        (t / 'patienten.sqlite').write_bytes(b'kaputt' * 200)
        with self.assertRaises(sqlite3.Error):                   # nicht lesbar ist nicht dasselbe wie unbekannt
            ke.nummer_bekannt(t, '0301234567')
        (t / 'patienten.sqlite').unlink()
        with self.assertRaises(OSError):
            ke.nummer_bekannt(t, '0301234567')


class Geburtsdatum(unittest.TestCase):
    """Zufall je Nummer und Quartal: mehrfaches Anrufen klingt gleich, der Anteil stimmt."""
    TAG = date(2026, 11, 3)

    def setUp(self):
        self.t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, self.t, True)
        p = mock.patch.dict('os.environ', {'PRAXISHERZ_PATIENTEN_ORDNER': str(self.t)})
        p.start()
        self.addCleanup(p.stop)
        (self.t / 'geburtsdatum-frage.key').write_bytes(bytes(range(32)))      # fester Schlüssel: der Test rechnet jedes Mal gleich

    def frage(self, nummer, bekannt, tag=TAG):
        return ke.geburtsdatum_fragen(self.t, nummer, bekannt, tag)

    def test_gleich_im_quartal(self):
        for bekannt in (True, False):
            for n in range(20):
                nr = f'03055{int(bekannt)}{n:04d}'
                formen = [nr, '+49' + nr[1:], '0049 ' + nr[1:], '+49 (0) ' + nr[1:]]
                self.assertEqual(len({self.frage(f, bekannt, tag) for f in formen for tag in (date(2026, 10, 1), self.TAG, date(2026, 12, 31))}), 1, nr)

    def test_anteil(self):
        for bekannt, soll in ((True, 0.2), (False, 0.8)):
            n = 600
            anteil = sum(self.frage(f'0305{int(bekannt)}{i:05d}', bekannt) for i in range(n)) / n
            self.assertAlmostEqual(anteil, soll, delta=0.06)

    def test_neuer_patient_wechselt_erst_im_naechsten_quartal(self):
        nummern = [f'030660{i:04d}' for i in range(200)]
        vorher = [self.frage(nr, False) for nr in nummern]
        self.assertEqual([self.frage(nr, True) for nr in nummern], vorher)
        self.assertNotEqual([self.frage(nr, True, date(2027, 1, 2)) for nr in nummern], vorher)
        d = json.loads((self.t / 'geburtsdatum-frage.json').read_text())
        self.assertEqual((d['quartal'], len(d['werte'])), ('2027-1', 200))     # das alte Quartal ist vergessen

    def test_ohne_brauchbare_nummer_immer(self):
        with mock.patch.object(ke, 'OHNE_FRAGE', {True: 100, False: 100}):
            for nr in (None, '', 'anonymous', '201'):
                self.assertTrue(self.frage(nr, False))
            self.assertFalse(self.frage('0301234567', False))

    def test_schluessel_und_dateien(self):
        schluessel = self.t / 'geburtsdatum-frage.key'
        self.frage('0301234567', True)
        self.assertEqual(schluessel.read_bytes(), bytes(range(32)))
        schluessel.unlink()
        self.frage('0301234567', True)
        neu = schluessel.read_bytes()
        self.assertEqual(len(neu), 32)
        self.frage('0301234568', True)
        self.assertEqual(schluessel.read_bytes(), neu)
        for name in ('geburtsdatum-frage.key', 'geburtsdatum-frage.json'):
            self.assertEqual((self.t / name).stat().st_mode & 0o777, 0o600)
        self.assertNotIn('1234567', (self.t / 'geburtsdatum-frage.json').read_text())


def _config(t: Path):
    from cryptography.hazmat.primitives import serialization
    from cryptography.hazmat.primitives.asymmetric import rsa
    from kienzlefon.config import load_config
    key = rsa.generate_private_key(public_exponent=65537, key_size=2048)
    pub = t / 'pub.pem'
    pub.write_bytes(key.public_key().public_bytes(serialization.Encoding.PEM, serialization.PublicFormat.SubjectPublicKeyInfo))
    src = (MODUL / 'kienzlefon/config/kienzlefon.toml.example').read_text(encoding='utf-8')
    for alt, neu in {'/var/spool/asterisk/kienzlefon': str(t / 'kienzlefon/spool'), '/run/kienzlefon': str(t / 'run'), '/var/lib/asterisk/sounds/kienzlefon': str(t / 'prompts'),
                     '/var/lib/kienzlefon/ansagen-master': str(t / 'masters'), '/var/lib/kienzlefon/models': str(t / 'models'), '/srv/telepraxis/dahl/inbox': str(t / 'inbox'),
                     '/etc/kienzlefon/telepraxis-public.pem': str(pub), '/usr/local/bin/kienzlefon-kokoro-tts-generate': str(t / 'kg'),
                     '/var/lib/kienzlefon/kokoro-thorsten': str(t / 'km'), '/var/lib/kienzlefon/piper-voices': str(t / 'voices'),
                     '/var/lib/kienzlefon/ansagen-upload': str(t / 'up'), 'CHANGE_ME_RED_PHONE_SECRET': 'geheim-test', 'CHANGE_ME_MAIN_NUMBER': '49301110000'}.items():
        src = src.replace(alt, neu)
    (t / 'k.toml').write_text(src, encoding='utf-8')
    return load_config(t / 'k.toml')


class Kanal:
    """Nachgestellter AGI-Kanal: Tasten je Ansage (Dateiname), Aufnahmen als kleine WAV-Dateien."""

    def __init__(self, nummer: str, tasten: dict[str, str]):
        self.environment = {'agi_callerid': nummer}
        self.tasten = dict(tasten)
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
        p.parent.mkdir(parents=True, exist_ok=True)
        p.write_bytes(b'RIFF' + b'\0' * 200)
        self.aufnahmen.append(p.name)
        return SimpleNamespace(status='SUCCESS', present=True)


@unittest.skipUnless(subprocess.run([sys.executable, '-c', 'import cryptography'], capture_output=True).returncode == 0, 'python3-cryptography fehlt')
class Ablauf(unittest.TestCase):
    def setUp(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        self.t = t
        self.config = _config(t)
        self.kzf = t / 'kienzlefon'
        self.kzf.mkdir(exist_ok=True)
        (self.kzf / 'einfach.json').write_text(json.dumps({'an': True}))
        klasse = ke.ablauf_klasse()

        class Test(klasse):
            def _worker_healthy(self):
                return True
        self.Klasse = Test

    def anruf(self, nummer, tasten, *, offen: bool, telefon: bool, bekannt: bool | Exception = False, ohne: dict | None = None):
        k = Kanal(nummer, tasten)
        cls = type(self.config)
        with mock.patch.object(cls, 'practice_is_open', return_value=offen), mock.patch.object(cls, 'phone_is_open', return_value=telefon), \
                mock.patch.object(cls, 'specialist_is_available', return_value=False), mock.patch.object(cls, 'current_override', return_value=None), \
                mock.patch.object(ke, 'OHNE_FRAGE', ohne or {True: 100, False: 0}), mock.patch.object(ke, 'nummer_bekannt', side_effect=[bekannt] * 2):
            self.Klasse(self.config, k, self.kzf).run()
        return k

    def vorgaenge(self) -> list[dict]:
        return [json.loads(p.read_text()) for p in self.kzf.rglob('call.json')]

    def test_bekannte_nummer_nur_name(self):
        k = self.anruf('0301234567', {'greeting_open': '1'}, offen=True, telefon=True, bekannt=True)
        self.assertEqual(k.aufnahmen, ['name.wav', 'anliegen.wav'])
        self.assertNotIn('geburtsdatum', k.gespielt)
        v = self.vorgaenge()
        self.assertEqual(len(v), 1)
        self.assertEqual(v[0]['_kienzlefon']['ivr_kategorie'], 'rezept_ueberweisung')

    def test_zufall_gilt_im_menue(self):
        """Zehn Anrufe derselben Nummer klingen gleich, auch wenn sie dazwischen ins Verzeichnis kam; bekannt mit und unbekannt ohne Frage kommen vor."""
        ohne = ke.OHNE_FRAGE
        self.assertEqual(ohne, {True: 80, False: 20})
        klang = {tuple(self.anruf('0301234567', {'greeting_open': '1'}, offen=True, telefon=True, bekannt=i >= 5, ohne=ohne).gespielt) for i in range(10)}
        self.assertEqual(len(klang), 1)
        for bekannt in (True, False):
            arten = {'geburtsdatum' in self.anruf(f'03077{int(bekannt)}{i:04d}', {'greeting_open': '1'}, offen=True, telefon=True, bekannt=bekannt, ohne=ohne).gespielt
                     for i in range(60)}
            self.assertEqual(arten, {True, False}, f'bekannt={bekannt}')

    def test_fehler_fragt_immer(self):
        ohne = {True: 100, False: 100}
        k = self.anruf('0301234567', {'greeting_open': '1'}, offen=True, telefon=True, bekannt=sqlite3.OperationalError('gesperrt'), ohne=ohne)
        self.assertIn('geburtsdatum.wav', k.aufnahmen)
        k = self.anruf('0301234567', {'greeting_open': '1'}, offen=True, telefon=True, ohne=ohne)
        self.assertNotIn('geburtsdatum.wav', k.aufnahmen)
        (self.kzf / 'geburtsdatum-frage.key').unlink()
        (self.kzf / 'geburtsdatum-frage.key').mkdir()            # Schlüssel nicht lesbar
        k = self.anruf('0301234567', {'greeting_open': '1'}, offen=True, telefon=True, ohne=ohne)
        self.assertIn('geburtsdatum.wav', k.aufnahmen)
        k = self.anruf('unknown', {'greeting_open': '1'}, offen=True, telefon=True, ohne=ohne)
        self.assertIn('geburtsdatum.wav', k.aufnahmen)

    def test_unbekannte_nummer_mit_geburtsdatum_termin(self):
        k = self.anruf('0309999999', {'greeting_open': '2'}, offen=True, telefon=True)
        self.assertEqual(k.aufnahmen, ['name.wav', 'geburtsdatum.wav', 'grund.wav'])
        self.assertEqual(self.vorgaenge()[0]['typ'], 'termin')

    def test_taste_3_warteschlange(self):
        k = self.anruf('0309999999', {'greeting_open': '3'}, offen=True, telefon=True)
        self.assertEqual(k.ziel, self.config.ivr.queue_context)
        self.assertEqual(k.aufnahmen, [])
        self.assertNotIn('hinweis', k.gespielt)    # Warteschlange: keine Aufnahme, kein Hinweis

    def test_hinweis_vor_aufnahme(self):
        k = self.anruf('0309999999', {'greeting_open': '1'}, offen=True, telefon=True)
        self.assertLess(k.gespielt.index('hinweis'), k.gespielt.index('name'))
        self.assertIn('bitte auflegen', ke.TEXTE['hinweis'][1])
        self.assertNotIn('KI', ke.TEXTE['hinweis'][1])    # die Vorgabe nennt keine KI (lokale KI, Wunsch des Nutzers 16.12.2026)

    def test_geschlossen_ohne_taste_mit_hinweis(self):
        with mock.patch.object(self.Klasse, '_record_closed_fallback') as fb:
            k = self.anruf('0309999999', {}, offen=False, telefon=False)
        fb.assert_called_once()
        self.assertEqual(k.gespielt[-1], 'hinweis')

    def test_geschlossen_tasten_1_2_gehen_3_nicht(self):
        k = self.anruf('0309999999', {'greeting_closed': '3', 'ungueltig': '', 'rezept_menue': '1'}, offen=False, telefon=False)
        self.assertIsNone(k.ziel)
        self.assertNotIn('praxis_menue', k.gespielt)
        self.assertIn('praxis_zu', k.gespielt)
        self.assertEqual(k.aufnahmen[-1], 'anliegen.wav')

    def test_taste_9_fachpersonal(self):
        (self.kzf / 'einfach').mkdir(exist_ok=True)
        for n in ke.ansagen(ke.pruefen({})):
            (self.kzf / 'einfach' / f'{n}.ulaw').write_bytes(b'x')
        k = self.anruf('0309999999', {'greeting_open': '9'}, offen=True, telefon=True)
        self.assertEqual(k.ziel, 'kienzlefon-specialist,s,1')
        self.assertEqual(k.gespielt[-1], 'fach_hinweis')             # Warnung vor missbräuchlicher Nutzung
        (self.kzf / 'einfach' / 'fach_hinweis.ulaw').unlink()        # nach einem Update noch nicht gesprochen: der Ablauf geht trotzdem
        self.assertTrue(ke.bereit(self.kzf))
        k = self.anruf('0309999999', {'greeting_open': '9'}, offen=True, telefon=True)
        self.assertEqual(k.ziel, 'kienzlefon-specialist,s,1')
        self.assertNotIn('fach_hinweis', k.gespielt)

    def test_ohne_nummer_rueckruf(self):
        k = self.anruf('unknown', {'greeting_open': '1'}, offen=True, telefon=True)
        self.assertIn('telefon.wav', k.aufnahmen)
        self.assertIn('geburtsdatum.wav', k.aufnahmen)

    def test_geschlossen_ansage_abschnitt(self):
        jetzt = datetime.now().replace(second=0, microsecond=0)
        zu = self.kzf / 'einfach' / 'zu'
        zu.mkdir(parents=True)
        (zu / '0123456789abcdef.ulaw').write_bytes(b'x')
        (self.kzf / 'einfach' / 'zu.json').write_text(json.dumps({'abschnitte': [{'von': (jetzt - timedelta(hours=1)).isoformat(),
                                                                                  'bis': (jetzt + timedelta(hours=1)).isoformat(), 'datei': '0123456789abcdef', 'text': 't'}]}))
        with mock.patch.object(self.Klasse, '_jetzt', return_value=jetzt):
            k = self.anruf('0309999999', {}, offen=False, telefon=False)
        self.assertIn('0123456789abcdef', k.gespielt)


if __name__ == '__main__':
    unittest.main()
