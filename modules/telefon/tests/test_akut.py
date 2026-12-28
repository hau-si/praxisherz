"""Akuttermin im Telefonmenü (lib/kzf_akut.py): Ablauf mit nachgestelltem Kanal, nachgestelltem Kalender und gestellter Uhr, Austauschformat, Ansagen.
Nur erfundene Daten (Praxis Beispiel, 0301234…). Der gemeinsame Test mit dem echten Kalender liegt nicht hier."""
import array
import base64
import contextlib
import fcntl
import importlib.machinery
import importlib.util
import io
import json
import math
import os
import shutil
import socket
import subprocess
import sys
import tempfile
import threading
import time
import tomllib
import unittest
import wave
from datetime import date, datetime, timedelta
from pathlib import Path
from types import SimpleNamespace
from unittest import mock
from zoneinfo import ZoneInfo

HERE = Path(__file__).resolve().parent
MODUL = HERE.parent
for p in (HERE, MODUL / 'lib', MODUL / 'kienzlefon'):
    sys.path.insert(0, str(p))
import kzf_akut as ka  # noqa: E402
import kzf_einfach as ke  # noqa: E402
import test_einfach as te  # noqa: E402

BERLIN = ZoneInfo('Europe/Berlin')
MONTAG = datetime(2026, 12, 7, 9, 0, tzinfo=BERLIN)          # ein Montag, 9 Uhr
HANDY, FEST = '01701234567', '0301234567'
KRYPTO = subprocess.run([sys.executable, '-c', 'import cryptography'], capture_output=True).returncode == 0


def ton(pfad: Path, laut: int, sekunden: float = 1.0) -> None:
    with wave.open(str(pfad), 'wb') as w:
        w.setnchannels(1)
        w.setsampwidth(2)
        w.setframerate(8000)
        w.writeframes(array.array('h', (int(laut * math.sin(i / 3)) for i in range(int(8000 * sekunden)))).tobytes())


class Uhr:
    """Gestellte Uhr statt des Moduls time: Warten kostet im Test keine Zeit. Bei jedem Schritt darf der Kalender arbeiten."""

    def __init__(self, start: datetime):
        self.t, self.dann = start.timestamp(), []

    def time(self):
        return self.t

    vor = 0.0

    def stellen(self, s):
        """Jemand stellt die Uhr des Servers; monotonic merkt davon nichts."""
        self.t += s
        self.vor += s

    def monotonic(self):
        return self.t - self.vor

    def sleep(self, s):
        self.t += s
        for f in self.dann:
            f()


class Kalender:
    """Nachgestellter Dienst des Kalenders: öffnet die Aufträge mit dem geheimen Schlüssel, hält und bucht.
    halten: gut|voll|stumm (nimmt nicht), buchen: gut|weg|stumm|verschluckt (gebucht, aber keine Antwort)|langsam (nach 5 s)|andere (falsche Zeit)."""

    def __init__(self, t: Path, uhr: Uhr, zeiten: list[datetime], *, halten='gut', buchen='gut', sms=True):
        from cryptography.hazmat.primitives import serialization
        from cryptography.hazmat.primitives.asymmetric.x25519 import X25519PrivateKey
        self.m, self.uhr, self.halten, self.buchen, self.sms = t / 'kalender_telefon' / 'menue', uhr, halten, buchen, sms
        self.zeiten = [int(z.timestamp()) for z in zeiten]
        self.geheim = X25519PrivateKey.generate()
        self.pk = self.geheim.public_key().public_bytes(serialization.Encoding.Raw, serialization.PublicFormat.Raw)
        for o in ('auftraege', 'antworten', 'patient'):
            (self.m / o).mkdir(parents=True, exist_ok=True)
        self.ablegen('schluessel.json', {'format': 1, 'pk': ka._b64(self.pk)})
        self.bereit()
        self.auftraege: list[dict] = []
        self.haelt: dict[str, list[int]] = {}
        self.zu: set[str] = set()
        self.gebucht: list[dict] = []
        self.wuensche: list[dict] = []
        self.spaeter: list[tuple[float, str, dict]] = []
        uhr.dann.append(self.lauf)

    def bereit(self, an=True, termintage=True, ansagen=None, alter=1.0):
        if ansagen is None:
            ansagen = sorted({f'{d.isoweekday()}-{d.hour * 60 + d.minute:04d}' for d in (datetime.fromtimestamp(z, BERLIN) for z in self.zeiten)}) or ['1-0600']
        self.ablegen('bereit.json', {'format': 1, 'an': an, 'termintage': termintage, 'ansagen': ansagen})
        self.lebt(alter)

    def lebt(self, alter=1.0):
        os.utime(self.m / 'bereit.json', (self.uhr.t - alter,) * 2)

    def ablegen(self, name, d):
        # wie der echte Dienst: erst fertig schreiben, dann umbenennen – das Telefon darf nie eine halbe Datei sehen
        tmp = self.m / f'.{os.urandom(8).hex()}.tmp'
        tmp.write_text(json.dumps(d), encoding='utf-8')
        os.replace(tmp, self.m / name)

    def oeffnen(self, huelle: dict, art: str, name: str) -> dict:
        from cryptography.hazmat.primitives import hashes
        from cryptography.hazmat.primitives.asymmetric.x25519 import X25519PublicKey
        from cryptography.hazmat.primitives.ciphers.aead import ChaCha20Poly1305
        from cryptography.hazmat.primitives.kdf.hkdf import HKDF
        epk, nonce, ct = (base64.urlsafe_b64decode(huelle[x] + '=' * (-len(huelle[x]) % 4)) for x in ('epk', 'nonce', 'ct'))
        k = HKDF(hashes.SHA256(), 32, epk + self.pk, ka.INFO).derive(self.geheim.exchange(X25519PublicKey.from_public_bytes(epk)))
        return json.loads(ChaCha20Poly1305(k).decrypt(nonce, ct, ka.INFO + f'|{art}|{name}'.encode()))

    def lauf(self):
        for wann, name, d in list(self.spaeter):
            if self.uhr.t >= wann:
                self.spaeter.remove((wann, name, d))
                self.antworten(name, d)
        offen = []
        for f in (self.m / 'auftraege').glob('*.json'):
            offen.append((self.oeffnen(json.loads(f.read_text()), 'auftrag', f.stem), f))
        for a, f in sorted(offen, key=lambda x: (x[0]['zeit'], x[0]['art'] == 'loslassen')):
            if (a['art'] == 'halten' and self.halten == 'stumm') or (a['art'] == 'buchen' and self.buchen == 'stumm'):
                continue
            f.unlink()
            self.auftraege.append({**a, 'auftrag': f.stem})
            getattr(self, '_' + a['art'])(a, f.stem)

    def antworten(self, name, d):
        self.ablegen(f'antworten/{name}.json', {'format': 1, 'auftrag': name, **d})

    def _halten(self, a, name):
        if self.halten == 'voll' or a['anruf'] in self.zu or not self.zeiten:
            return self.antworten(name, {'stand': 'voll'})
        self.haelt[a['anruf']] = self.zeiten
        return self.antworten(name, {'stand': 'frei', 'zeiten': [{'nr': n, 'beginn': z} for n, z in enumerate(self.zeiten, 1)]})

    def _loslassen(self, a, name):
        self.haelt.pop(a['anruf'], None)
        self.zu.add(a['anruf'])

    def _wunsch(self, a, name):                  # darauf antwortet der Kalender nicht
        self.wuensche.append(a)

    def _buchen(self, a, name):
        z = self.haelt.pop(a['anruf'], [])
        if self.buchen == 'weg' or not 1 <= a['nr'] <= len(z) or self.uhr.t > a['bis']:
            return self.antworten(name, {'stand': 'weg'})
        beginn = z[a['nr'] - 1]
        self.gebucht.append({**a, 'beginn': beginn})
        d = {'stand': 'gebucht', 'beginn': beginn + (600 if self.buchen == 'andere' else 0), 'sms': self.sms}
        if self.buchen == 'langsam':
            self.spaeter.append((self.uhr.t + 5, name, d))
        elif self.buchen != 'verschluckt':
            self.antworten(name, d)
        return None


class Kanal:
    """Nachgestellter Kanal: Tasten je Ansage (während sie läuft) bzw. nach der Ansage; beim n-ten Befehl legt der Anrufer auf."""

    def __init__(self, uhr: Uhr, nummer: str, tasten: dict, danach: dict, aufnahmen: dict, auflegen: int | None, pres='0'):
        self.environment = {'agi_callerid': nummer, 'agi_callingpres': pres}
        self.uhr, self.auflegen, self.n = uhr, auflegen, 0
        self.tasten = {k: list(v) for k, v in tasten.items()}
        self.danach = {k: list(v) for k, v in danach.items()}
        self.laut = {k: list(v) for k, v in aufnahmen.items()}
        self.gespielt, self.befehle, self.aufnahmen, self.zeiten = [], [], [], []
        self.letzte = ''
        self.aufgelegt = False

    def _schritt(self, befehl, dauer):
        from kienzlefon.agi import AgiHangup
        self.n += 1
        if self.aufgelegt or self.n == self.auflegen:
            self.aufgelegt = True
            raise AgiHangup(befehl)
        self.befehle.append(befehl)
        self.zeiten.append((self.uhr.t, befehl))
        self.uhr.sleep(dauer)

    def stream_file(self, pfad, digits=''):
        name = self.letzte = Path(pfad).name
        self._schritt(f'STREAM FILE {name} "{digits}"', 1.5)
        self.gespielt.append(name)
        z = self.tasten[name].pop(0) if self.tasten.get(name) else ''
        return z if z and z in digits else None

    def command(self, befehl):
        self._schritt(befehl, 0)
        if not befehl.startswith('WAIT FOR DIGIT'):
            return SimpleNamespace(result=0)
        if self.danach.get(self.letzte):
            self.uhr.sleep(1)
            return SimpleNamespace(result=ord(self.danach[self.letzte].pop(0)))
        self.uhr.sleep(int(befehl.split()[-1]) / 1000)
        return SimpleNamespace(result=0)

    def set_variable(self, name, wert):
        self._schritt(f'SET VARIABLE {name}', 0)

    def goto(self, ziel):
        self._schritt(f'GOTO {ziel}', 0)

    def record(self, pfad, silence_seconds=0, max_seconds=0):
        p = Path(pfad)
        p.parent.mkdir(parents=True, exist_ok=True)
        laut = self.laut[p.name].pop(0) if self.laut.get(p.name) else 6000
        ton(p, laut)
        self.aufnahmen.append(p.name)
        self._schritt(f'RECORD FILE {p.name}', 4)
        return SimpleNamespace(status='SUCCESS', present=True)


HEUTE = [MONTAG.replace(hour=10, minute=20), MONTAG.replace(hour=10, minute=40), MONTAG.replace(day=8, hour=10)]


@unittest.skipUnless(KRYPTO, 'python3-cryptography fehlt')
class Grund(unittest.TestCase):
    def setUp(self):
        self.t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, self.t, True)
        self.config = _config_einmal(self.t)
        self.kzf = self.t / 'kienzlefon'
        self.kzf.mkdir(exist_ok=True)
        (self.kzf / 'einfach.json').write_text(json.dumps({'an': True}))
        self.neu()
        p = mock.patch.dict('os.environ', {'PRAXISHERZ_TELEFON_KALENDER': str(self.t / 'kalender_telefon')})
        p.start()
        self.addCleanup(p.stop)
        klasse, probe = ke.ablauf_klasse(), self

        class Test(klasse):
            def _worker_healthy(self):
                return probe.worker

            def _jetzt(self):
                return datetime.fromtimestamp(probe.uhr.t, BERLIN).replace(tzinfo=None)
        self.Klasse, self.worker = Test, True

    def neu(self, start=MONTAG, zeiten=HEUTE, **mehr):
        """Neuer, bereiter Kalender und leere Warteschlange der Vorgänge."""
        for o in ('kalender_telefon', 'run', 'kienzlefon/spool', 'kienzlefon/akut'):
            shutil.rmtree(self.t / o, True)
        (self.t / 'run').mkdir()
        (self.kzf / 'geburtsdatum-frage.json').unlink(missing_ok=True)
        self.uhr = Uhr(start)
        self.kal = Kalender(self.t, self.uhr, zeiten, **mehr)
        self.ansagen_da()

    def ansagen_da(self):
        o = self.kzf / 'akut'
        o.mkdir(exist_ok=True)
        b = json.loads((self.kal.m / 'bereit.json').read_text())
        for n in (*ka.TEXTE, *(ka.uhrzeiten(b['ansagen']) or {})):
            (o / f'{n}.ulaw').write_bytes(b'x')

    def anruf(self, nummer=HANDY, tasten=None, danach=None, aufnahmen=None, auflegen=None, bekannt=False, ohne=None, offen=False, pres='0'):
        tasten = {'rezept_menue': ['2'], **(tasten or {})}
        self.k = Kanal(self.uhr, nummer, tasten, danach or {}, aufnahmen or {}, auflegen, pres)
        cls = type(self.config)
        with mock.patch.object(cls, 'practice_is_open', return_value=offen), mock.patch.object(cls, 'phone_is_open', return_value=offen), \
                mock.patch.object(cls, 'specialist_is_available', return_value=False), mock.patch.object(cls, 'current_override', return_value=None), \
                mock.patch.object(ke, 'OHNE_FRAGE', ohne or {True: 100, False: 100}), mock.patch.object(ke, 'nummer_bekannt', side_effect=[bekannt] * 3), \
                mock.patch.object(ka, 'time', self.uhr):
            self.Klasse(self.config, self.k, self.kzf).run()
        self.kal.lauf()
        return self.k

    def ab(self, name='akut_frage'):
        return self.k.gespielt[self.k.gespielt.index(name):]

    def vorgaenge(self) -> list[dict]:
        return [json.loads(f.read_text()) for f in sorted((self.t / 'kienzlefon' / 'spool').rglob('call.json'))]

    def akut(self) -> dict:
        v = self.vorgaenge()
        self.assertEqual(len(v), 1)
        return v[0]['_kienzlefon']['akut']


_vorlage: dict = {}


def _config_einmal(t: Path):
    """Der RSA-Schlüssel der Testkonfiguration kostet Zeit: einmal erzeugen, dann kopieren."""
    from kienzlefon.config import load_config
    if not _vorlage:
        te._config(t)
        _vorlage.update(toml=(t / 'k.toml').read_text(encoding='utf-8').replace(str(t), '@T@'), pub=(t / 'pub.pem').read_bytes())
    (t / 'k.toml').write_text(_vorlage['toml'].replace('@T@', str(t)), encoding='utf-8')
    (t / 'pub.pem').write_bytes(_vorlage['pub'])
    return load_config(t / 'k.toml')


GEBUCHT = ['akut_gebucht', 'z-heute-0640', 'akut_sms', 'akut_beschwerden', 'akut_ende', 'z-heute-0640', 'akut_tschuess']


class Weg(Grund):
    WAHL = {'akut_frage': ['1'], 'akut_t2': ['2']}

    def test_gebucht(self):
        self.anruf(tasten=self.WAHL)
        self.assertEqual(self.ab(), ['akut_frage', 'akut_notfall', 'akut_frei', 'z-heute-0620', 'akut_t1', 'z-heute-0640', 'akut_t2',
                                     'z-heute-0640', 'akut_erst', 'hinweis', 'name', 'akut_moment', *GEBUCHT])
        self.assertEqual([a['art'] for a in self.kal.auftraege], ['halten', 'buchen'])
        halten, buchen = self.kal.auftraege
        self.assertEqual((halten['nummer'], halten['bis'] - halten['zeit']), ('+491701234567', 12))
        self.assertEqual((buchen['nr'], buchen['nummer'], buchen['bis'] - buchen['zeit'], buchen['anruf']), (2, '+491701234567', 8, halten['anruf']))
        self.assertEqual(self.akut(), {'stand': 'gebucht', 'beginn': int(HEUTE[1].timestamp()), 'gesagt': True, 'sms': True})
        v = self.vorgaenge()[0]
        self.assertEqual((v['_kienzlefon']['vorgang_id'], v['typ']), (buchen['vorgang'], 'termin'))
        self.assertEqual(self.k.aufnahmen, ['name.wav', 'grund.wav'])
        self.assertEqual(list((self.kal.m / 'antworten').iterdir()), [])          # gelesen und gelöscht

    def test_dateien_im_austausch(self):
        rechte = []
        self.uhr.dann.insert(0, lambda: rechte.extend((f.stat().st_mode & 0o777, f.name, f.read_text()) for f in (self.kal.m / 'auftraege').iterdir()))
        maske = os.umask(0o077)
        try:
            self.anruf(tasten=self.WAHL)
        finally:
            os.umask(maske)
        self.assertGreaterEqual(len(rechte), 2)
        for r, name, text in rechte:
            self.assertEqual(r, 0o660)
            self.assertRegex(name, r'^[0-9a-f]{32}\.json$')
            self.assertNotIn('1701234567', text)

    def test_festnetz_ohne_sms(self):
        self.neu(sms=False)
        self.anruf(FEST, tasten=self.WAHL)
        self.assertEqual(self.ab('akut_gebucht'), [x.replace('akut_sms', 'akut_ohne_sms') for x in GEBUCHT])
        self.assertEqual(self.kal.auftraege[0]['nummer'], '+49301234567')
        self.assertIs(self.akut()['sms'], False)

    def test_andere_termine_wie_heute(self):
        self.anruf(tasten={'akut_frage': ['2']})
        self.assertEqual(self.ab(), ['akut_frage', 'hinweis', 'name', 'termin_frage', 'danke'])
        self.assertNotIn('akut', self.vorgaenge()[0]['_kienzlefon'])
        self.assertEqual(self.kal.auftraege, [])

    def test_frage_falsch_und_still(self):
        self.anruf(tasten={'akut_frage': ['5']})
        self.assertEqual(self.ab(), ['akut_frage', 'ungueltig', 'akut_frage', 'hinweis', 'name', 'termin_frage', 'danke'])
        self.neu()
        self.anruf(danach={'akut_frage': ['*', '#', '1'], 'akut_sonst': ['4']})          # * und # zählen nicht
        self.assertEqual(self.ab()[:3], ['akut_frage', 'akut_notfall', 'akut_frei'])
        self.assertEqual(self.ab()[-6:], ['akut_sonst', 'akut_aufnahme', 'hinweis', 'name', 'termin_frage', 'danke'])
        self.assertEqual(self.akut(), {'stand': 'wunsch', 'beginn': 0, 'gesagt': False, 'sms': False})
        self.assertEqual(self.kal.haelt, {})

    def test_sterne_verlaengern_die_bedenkzeit_nicht(self):
        self.anruf(danach={'akut_frage': ['*'] * 100})
        t = {b.split()[2]: z for z, b in self.k.zeiten if b.startswith('STREAM FILE')}
        self.assertEqual(self.k.gespielt.count('akut_frage'), 2)
        self.assertLess(t['hinweis'] - t['akut_frage'], 12)

    def test_doppelte_eins(self):
        """Die zweite 1 fällt in „Frei ist:“ und wählt nichts; # und * in den Zeiten auch nicht."""
        self.anruf(tasten={'akut_frage': ['1'], 'akut_notfall': ['1'], 'akut_frei': ['1'], 'z-heute-0620': ['#'], 'akut_t1': ['*'], 'akut_sonst': ['4']})
        self.assertEqual(self.kal.gebucht, [])
        self.assertIn('akut_aufnahme', self.k.gespielt)

    def test_noch_einmal_und_zwei_durchgaenge(self):
        self.anruf(tasten={'akut_frage': ['1'], 'akut_sonst': ['0', '0', '0', '7', '3']})
        self.assertEqual(self.k.gespielt.count('akut_frei'), 5)          # dreimal „noch einmal“, eine falsche, dann gewählt
        self.assertEqual(self.k.gespielt.count('ungueltig'), 1)
        self.assertEqual(self.kal.gebucht[0]['beginn'], int(HEUTE[2].timestamp()))
        self.assertEqual(self.ab('akut_gebucht')[1], 'z-morgen-0600')
        self.neu()
        self.anruf(tasten={'akut_frage': ['1'], 'akut_sonst': ['0'] * 9})
        self.assertEqual(self.k.gespielt.count('akut_frei'), 5)          # endet immer
        self.assertIn('akut_aufnahme', self.k.gespielt)
        self.assertEqual((self.kal.gebucht, self.kal.haelt), ([], {}))

    def test_nur_angesagte_nummern(self):
        self.neu(zeiten=HEUTE[:1])
        self.anruf(tasten={'akut_frage': ['1'], 'akut_sonst': ['2', '3']})
        self.assertEqual(self.kal.gebucht, [])
        self.assertEqual(self.k.gespielt.count('ungueltig'), 2)

    def test_voll_und_stumm(self):
        ende = ['akut_voll', 'hinweis', 'name', 'termin_frage', 'danke']
        self.neu(halten='voll')
        self.anruf(tasten=self.WAHL)
        self.assertEqual(self.ab(), ['akut_frage', 'akut_notfall', *ende])
        self.assertEqual(self.akut()['stand'], 'wunsch')
        self.assertFalse((self.t / 'run/akut-pause').exists())
        self.neu(halten='stumm')
        self.anruf(tasten=self.WAHL)
        self.assertEqual(self.ab(), ['akut_frage', 'akut_notfall', 'akut_moment', *ende])
        self.assertEqual([a['art'] for a in self.kal.auftraege], ['loslassen'])
        self.assertEqual(list((self.kal.m / 'auftraege').iterdir()), [])
        self.assertTrue((self.t / 'run/akut-pause').exists())
        # die nächste Minute wie ohne diese Funktion, danach wieder
        os.utime(self.t / 'run/akut-pause', (self.uhr.t,) * 2)
        self.kal.bereit()
        self.anruf()
        self.assertNotIn('akut_frage', self.k.gespielt)
        self.uhr.t += 61
        self.kal.bereit()
        self.anruf()
        self.assertIn('akut_frage', self.k.gespielt)

    def test_weg(self):
        self.neu(buchen='weg')
        self.anruf(tasten=self.WAHL)
        self.assertEqual(self.ab('akut_moment'), ['akut_moment', 'akut_weg', 'akut_beschwerden', 'danke'])
        self.assertEqual(self.akut()['stand'], 'weg')

    def test_buchen_ohne_antwort(self):
        self.neu(buchen='stumm')                                           # niemand nahm den Auftrag: sicher nicht gebucht
        self.anruf(tasten=self.WAHL)
        self.assertEqual(self.ab('akut_weg'), ['akut_weg', 'akut_beschwerden', 'danke'])
        self.assertEqual((self.akut()['stand'], self.kal.haelt, self.kal.gebucht), ('weg', {}, []))
        self.neu(buchen='verschluckt')                                     # genommen, aber keine Antwort: unklar
        self.anruf(tasten=self.WAHL)
        self.assertEqual(self.ab('akut_unklar'), ['akut_unklar', 'akut_beschwerden', 'danke'])
        self.assertEqual(self.akut(), {'stand': 'unklar', 'beginn': int(HEUTE[1].timestamp()), 'gesagt': False, 'sms': False})
        self.neu(buchen='andere')                                          # Antwort mit einer anderen Zeit: nie „gebucht“
        self.anruf(tasten=self.WAHL)
        self.assertNotIn('akut_gebucht', self.k.gespielt)
        self.assertEqual(self.akut()['stand'], 'unklar')

    def test_nie_lange_still(self):
        for halten, buchen in (('stumm', 'gut'), ('gut', 'langsam'), ('gut', 'verschluckt'), ('gut', 'stumm')):
            self.neu(halten=halten, buchen=buchen)
            self.anruf(tasten=self.WAHL)
            z = [(t, b) for t, b in self.k.zeiten if not b.startswith('WAIT')]
            i = next(n for n, (_, b) in enumerate(z) if 'akut_notfall' in b)
            for (a, x), (b, _) in zip(z[i:], z[i + 1:], strict=False):
                self.assertLessEqual(b - a - (4 if x.startswith('RECORD') else 1.5), 3.0, (halten, buchen, x))
            self.assertEqual('akut_gebucht' in self.k.gespielt, buchen == 'langsam', (halten, buchen))

    def test_name(self):
        self.anruf(tasten=self.WAHL, aufnahmen={'name.wav': [0, 6000]})
        self.assertEqual(self.ab('name')[:3], ['name', 'akut_name', 'akut_moment'])
        self.assertEqual(self.k.aufnahmen, ['name.wav', 'name.wav', 'grund.wav'])
        ton_ = self.vorgaenge()[0]['_kienzlefon']['audio']
        self.assertEqual([(a['datei'], a['status']) for a in ton_], [(a['datei'], 'recorded') for a in ton_])
        self.assertEqual(len(ton_), 2)
        self.assertEqual(self.akut()['stand'], 'gebucht')
        self.neu()
        self.anruf(tasten=self.WAHL, aufnahmen={'name.wav': [0, 0]})
        self.assertEqual(self.ab('akut_name'), ['akut_name', 'akut_aufnahme', 'termin_frage', 'danke'])
        self.assertEqual((self.akut(), self.kal.gebucht, self.kal.haelt), ({'stand': 'wunsch', 'beginn': 0, 'gesagt': False, 'sms': False}, [], {}))

    def test_geburtsdatum_manchmal(self):
        """Bekannt und unbekannt: gleiche Folge, bis auf die eine Frage; sie hält die Buchung nie auf."""
        folgen = {}
        for bekannt in (True, False):
            for ohne in (100, 0):
                self.neu()
                self.anruf(tasten=self.WAHL, bekannt=bekannt, ohne={True: ohne, False: ohne}, aufnahmen={'geburtsdatum.wav': [0]})
                folgen[bekannt, ohne] = self.k.befehle
                self.assertEqual(self.akut()['stand'], 'gebucht')
        self.assertEqual(folgen[True, 100], folgen[False, 100])
        self.assertEqual(folgen[True, 0], folgen[False, 0])
        mit, ohne = folgen[True, 0], folgen[True, 100]
        self.assertEqual([b for b in mit if 'geburtsdatum' not in b], ohne)
        self.assertEqual(sum('geburtsdatum' in b for b in mit), 2)

    def test_keine_umwandlung(self):
        """Das Telefon kann gerade nichts aufnehmen: vor jeder Buchung loslassen, dann wie heute."""
        self.worker = False
        self.anruf(tasten=self.WAHL)
        self.assertEqual((self.kal.gebucht, self.kal.haelt, self.vorgaenge()), ([], {}, []))
        self.assertIn('praxis_zu', self.k.gespielt)

    def test_mitternacht(self):
        spaet = MONTAG.replace(hour=23, minute=59, second=45)
        self.neu(start=spaet, zeiten=[MONTAG.replace(day=8, hour=10)])
        self.kal.bereit()
        self.anruf(tasten={'akut_frage': ['1'], 'akut_t1': ['1']})
        self.assertEqual([x for x in self.k.gespielt if x.startswith('z-')], ['z-morgen-0600', 'z-heute-0600', 'z-heute-0600', 'z-heute-0600'])

        # Noch einmal hören nach Mitternacht: „morgen“ wäre jetzt ein Tag zu spät
        self.neu(start=MONTAG.replace(hour=23, minute=59, second=40), zeiten=[MONTAG.replace(day=8, hour=10)])
        self.kal.bereit()
        self.anruf(tasten={'akut_frage': ['1'], 'akut_t1': ['', '1']})
        self.assertEqual([x for x in self.k.gespielt if x.startswith('z-')], ['z-morgen-0600'] + ['z-heute-0600'] * 4)

    def test_uhr_gestellt(self):
        """Die Uhr des Servers springt, während jemand wartet: Er hängt nie fest, und gebucht wird nur, was sicher ist."""
        for sprung in (-7200, 7200):
            for art in ('halten', 'buchen'):
                for auflegen in (False, True):
                    self.neu(**{art: 'stumm'})
                    gestellt = []

                    def stellen(art=art, sprung=sprung, auflegen=auflegen, gestellt=gestellt):
                        if not gestellt and any(self.kal.oeffnen(json.loads(f.read_text()), 'auftrag', f.stem)['art'] == art for f in (self.kal.m / 'auftraege').glob('*.json')):
                            gestellt.append(self.uhr.monotonic())
                            self.uhr.stellen(sprung)
                            if auflegen:
                                self.k.aufgelegt = True
                    self.uhr.dann.append(stellen)
                    self.anruf(tasten=self.WAHL)
                    self.assertTrue(gestellt)
                    self.assertLess(self.uhr.monotonic() - gestellt[0], 60, (sprung, art, auflegen))
                    self.assertNotIn('akut_gebucht', self.k.gespielt)
                    self.assertEqual((self.kal.gebucht, self.kal.haelt), ([], {}))
                    if not auflegen:
                        self.assertEqual(self.k.gespielt[-1], 'danke')

    def test_pause_aus_der_zukunft(self):
        """Zurückgestellte Uhr: Eine Marke von „morgen“ schaltet das Menü nicht bis morgen ab."""
        marke = self.t / 'run/akut-pause'
        for alter, an in ((10, False), (-10, False), (61, True), (-3600, True)):
            marke.touch()
            os.utime(marke, (self.uhr.t - alter,) * 2)
            with mock.patch.object(ka, 'time', self.uhr):
                self.assertIs(ka.moeglich(self.kzf, self.t / 'run'), an, alter)

    def test_wochentag_und_zu_weit(self):
        fr, naechster_mo = MONTAG.replace(day=11, hour=10, minute=5), MONTAG.replace(day=14, hour=10)
        self.neu(zeiten=[fr, naechster_mo])
        self.anruf(tasten={'akut_frage': ['1'], 'akut_sonst': ['2', '1']})
        self.assertIn('z-5-0605', self.k.gespielt)
        self.assertNotIn('akut_t2', self.k.gespielt)
        self.assertEqual(self.kal.gebucht[0]['beginn'], int(fr.timestamp()))

    def test_ansage_verschwindet_unterwegs(self):
        weg = [self.kzf / 'akut' / f'z-heute-{m}.ulaw' for m in ('0620', '0640')]

        def loeschen():
            if self.kal.haelt:
                for f in weg:
                    f.unlink(missing_ok=True)
        self.uhr.dann.append(loeschen)
        self.anruf(tasten={'akut_frage': ['1'], 'akut_t1': ['1'], 'akut_t3': ['3']})
        self.assertNotIn('akut_t1', self.k.gespielt)
        self.assertEqual(self.kal.gebucht[0]['nr'], 3)                    # die Nummer bleibt die des Kalenders


class Auflegen(Grund):
    FAELLE = [dict(), dict(buchen='langsam'), dict(buchen='weg'), dict(buchen='stumm'), dict(buchen='verschluckt'), dict(halten='stumm'), dict(halten='voll')]

    def test_an_jeder_stelle(self):
        """Nie bleibt etwas gehalten, nie wird „gebucht“ gesagt, ohne dass es stimmt, nie ein Termin ohne Anliegen."""
        geprueft = gebucht = 0
        for fall in self.FAELLE:
            n = 0
            while True:
                n += 1
                self.neu(**fall)
                k = self.anruf(tasten=Weg.WAHL, ohne={True: 0, False: 0}, auflegen=n)
                lage = (fall, n, k.befehle[-3:])
                self.uhr.t += 20
                self.kal.lauf()
                self.assertEqual(self.kal.haelt, {}, lage)
                self.assertEqual(list((self.kal.m / 'auftraege').iterdir()), [], lage)
                self.assertLessEqual(len(self.kal.gebucht), 1, lage)
                if 'akut_gebucht' in k.gespielt:
                    self.assertEqual(len(self.kal.gebucht), 1, lage)
                v = self.vorgaenge()
                self.assertLessEqual(len(v), 1, lage)
                a = v[0]['_kienzlefon'].get('akut', {}) if v else {}
                if self.kal.gebucht:
                    gebucht += 1
                    self.assertIn(a.get('stand'), ('gebucht', 'unklar'), lage)
                    self.assertEqual(a['beginn'], self.kal.gebucht[0]['beginn'], lage)
                    gehoert = 'akut_gebucht' in k.gespielt and k.gespielt[k.gespielt.index('akut_gebucht') + 1:][:1] == ['z-heute-0640']
                    self.assertEqual(a['gesagt'], gehoert, lage)
                elif a:
                    self.assertIn(a['stand'], ('wunsch', 'abgebrochen', 'weg'), lage)
                geprueft += 1
                if not k.aufgelegt:
                    break
        self.assertGreater(geprueft, 120)
        self.assertGreater(gebucht, 20)

    def test_beim_warten(self):
        """Aufgelegt, während gebucht wird: zurückgezogen = nicht gebucht; schon genommen = Termin steht, ohne dass die Zeit angesagt war."""
        self.neu(buchen='stumm')
        self.anruf(tasten=Weg.WAHL)
        n = next(i for i, b in enumerate(self.k.befehle, 1) if 'akut_moment' in b)
        self.neu(buchen='stumm')
        self.anruf(tasten=Weg.WAHL, auflegen=n)
        self.assertEqual(self.akut(), {'stand': 'abgebrochen', 'beginn': int(HEUTE[1].timestamp()), 'gesagt': False, 'sms': False})
        self.neu(buchen='langsam')
        self.anruf(tasten=Weg.WAHL, auflegen=n + 1)
        self.assertEqual(self.akut(), {'stand': 'gebucht', 'beginn': int(HEUTE[1].timestamp()), 'gesagt': False, 'sms': True})


class Stoerung(Grund):
    def test_fehler_an_jeder_stelle(self):
        """Eine Störung (kein Auflegen) beim n-ten Ton: Der Anruf endet trotzdem in einer Aufnahme, und nichts Falsches wird gesagt."""
        from kienzlefon.agi import AgiError
        for n in range(1, 40):
            self.neu()
            zaehler = [0]
            echt = ka.Akut._sage

            def sage(selbst, name, ziffern='', _z=zaehler, _n=n, _echt=echt):
                _z[0] += 1
                if _z[0] == _n:
                    raise AgiError('Test')
                return _echt(selbst, name, ziffern)
            with mock.patch.object(ka.Akut, '_sage', sage):
                self.anruf(tasten=Weg.WAHL)
            v = self.vorgaenge()
            self.assertEqual(len(v), 1, n)
            self.assertIn('grund.wav', self.k.aufnahmen, n)
            self.assertEqual(self.kal.haelt, {}, n)
            if self.kal.gebucht:
                self.assertIn(v[0]['_kienzlefon']['akut']['stand'], ('gebucht', 'unklar'), n)
            else:
                self.assertNotIn('akut_gebucht', self.k.gespielt, n)
            if zaehler[0] < n:
                break
        else:
            self.fail('zu viele Ansagen')
        self.assertGreater(n, 14)

    def test_gleich_nach_dem_anlegen(self):
        """Der Anruf ist angelegt, aber noch nichts daran vermerkt: Das Anliegen trägt trotzdem die Marke „Akut“, und der Anrufer hört, dass wir uns melden."""
        with mock.patch.object(self.Klasse, '_stat_route', side_effect=RuntimeError):
            self.anruf(tasten=Weg.WAHL)
        self.assertEqual(self.ab('akut_erst'), ['akut_erst', 'akut_aufnahme', 'termin_frage', 'danke'])
        self.assertEqual(self.akut(), {'stand': 'wunsch', 'beginn': 0, 'gesagt': False, 'sms': False})
        self.assertEqual(([a['art'] for a in self.kal.auftraege], self.kal.haelt), (['halten', 'loslassen'], {}))

    def test_platte_voll(self):
        echt = os.replace

        def voll(von, nach):
            if 'auftraege' in str(nach):
                raise OSError('voll')
            echt(von, nach)
        with mock.patch.object(ka.os, 'replace', voll):
            self.anruf(tasten=Weg.WAHL)
        self.assertEqual(self.ab(), ['akut_frage', 'akut_notfall', 'akut_voll', 'hinweis', 'name', 'termin_frage', 'danke'])
        self.assertEqual(list((self.kal.m / 'auftraege').iterdir()), [])

    def test_modul_kaputt(self):
        for wo in ('beginnen', 'moeglich'):
            self.neu()
            with mock.patch.object(ka, wo, side_effect=RuntimeError):
                self.anruf()
            self.assertEqual(self.k.gespielt[-4:], ['hinweis', 'name', 'termin_frage', 'danke'])


class Bedingung(Grund):
    """Fehlt irgendetwas, ist Taste 2 Befehl für Befehl die heutige."""

    def heute(self, **mehr):
        self.uhr.dann.clear()
        with mock.patch.object(ka, 'beginnen', return_value='normal'):
            self.anruf(**mehr)
        return self.k.befehle

    def test_wie_heute(self):
        aus = {
            'kein Kalender': lambda: shutil.rmtree(self.t / 'kalender_telefon'),
            'kein bereit.json': lambda: (self.kal.m / 'bereit.json').unlink(),
            'aus': lambda: self.kal.bereit(an=False),
            'keine Tage': lambda: self.kal.bereit(termintage=False),
            'alt': lambda: self.kal.bereit(alter=60),
            'Zukunft': lambda: self.kal.bereit(alter=-60),
            'Schlüssel': lambda: self.kal.ablegen('schluessel.json', {'format': 1, 'pk': 'abc'}),
            'Ansage': lambda: (self.kzf / 'akut/akut_ohne_sms.ulaw').unlink(),
            'Uhrzeit': lambda: (self.kzf / 'akut/z-1-0620.ulaw').unlink(),
            'neue Uhrzeit': lambda: self.kal.bereit(ansagen=['1-0620', '4-0700']),
            'keine Uhrzeit': lambda: self.kal.bereit(ansagen=[]),
            'kaputte Uhrzeit': lambda: self.kal.bereit(ansagen=['8-0620']),
            'Ordner fehlt': lambda: (self.kal.m / 'auftraege').rmdir(),
        }
        soll = self.heute()
        for name, tun in aus.items():
            self.neu()
            tun()
            self.uhr.dann.clear()
            self.kal.lauf = lambda: None
            self.anruf()
            self.assertEqual(self.k.befehle, soll, name)
            self.assertEqual((self.t / 'run/akut-ordner').exists(), name == 'Ordner fehlt', name)
            self.assertNotIn('akut', self.vorgaenge()[0]['_kienzlefon'])
        self.neu()
        self.anruf()
        self.assertNotEqual(self.k.befehle, soll)

    def test_nummern(self):
        for nr, pres in ((HANDY, '32'), (HANDY, '67'), ('anonymous', '0'), ('', '0'), ('201', '0'), ('0900123456', '0'), ('02331123456', '0'), ('+492331123456', '0'), ('12', '0')):
            self.neu()
            self.anruf(nr, pres=pres)
            self.assertNotIn('akut_frage', self.k.gespielt, (nr, pres))
        for nr, soll in ((HANDY, '+491701234567'), ('+491701234567', '+491701234567'), ('00491701234567', '+491701234567'), ('491701234567', '+491701234567'),
                         (FEST, '+49301234567')):
            self.assertEqual(ka.nummer(self.config, {'agi_callerid': nr, 'agi_callingpres': '0'}), soll, nr)

    def test_auch_bei_offener_praxis_ohne_ansagen_bleibt_der_ablauf(self):
        """Fehlen alle neuen Ansagen, bleibt der einfache Ablauf trotzdem bereit (sie sind freiwillig)."""
        einfach = self.kzf / 'einfach'
        einfach.mkdir()
        quelle = (MODUL / 'lib/kzf_einfach.py').read_text(encoding='utf-8')
        self.assertNotIn('akut', quelle[quelle.index('def bereit('):quelle.index('def nummer_bekannt(')])


@unittest.skipUnless(KRYPTO, 'python3-cryptography fehlt')
class Format(unittest.TestCase):
    """Gemeinsame Prüfdatei mit dem Kalender (dieselbe Datei liegt in beiden Modulen)."""
    B = json.loads((HERE / 'menue-beispiel.json').read_text(encoding='utf-8'))

    def test_gleiche_datei(self):
        andere = MODUL.parent / 'kalender/tests/menue-beispiel.json'
        if andere.is_file():
            self.assertEqual(andere.read_bytes(), (HERE / 'menue-beispiel.json').read_bytes())

    def test_huellen(self):
        pk = ka._roh(self.B['kalender']['pk'], 32)
        for name, h in self.B['huellen'].items():
            _, art, datei = h['aad'].split('|')
            x = ka.versiegeln(h['klar'], pk, art, datei, esk=ka._roh(h['esk'], 32), nonce=ka._roh(h['huelle']['nonce'], 12))
            self.assertEqual(x, h['huelle'], name)

    def test_antworten_und_bereit(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        (t / 'menue/antworten').mkdir(parents=True)
        with mock.patch.dict('os.environ', {'PRAXISHERZ_TELEFON_KALENDER': str(t)}):
            a = self.B['antworten']['frei']
            f = t / 'menue/antworten' / f'{a["auftrag"]}.json'
            f.write_text(json.dumps(a))
            d = ka.Auftraege.antwort(a['auftrag'])
            self.assertEqual(ka.zeiten_lesen(d, self.B['jetzt']), [(z['nr'], z['beginn']) for z in a['zeiten']])
            self.assertFalse(f.exists())
            f.write_text(json.dumps({**a, 'auftrag': 'f' * 32}))
            self.assertIsNone(ka.Auftraege.antwort(a['auftrag']))
            f.write_text(json.dumps({**a, 'x': 'y' * 5000}))
            self.assertIsNone(ka.Auftraege.antwort(a['auftrag']))
            for name in ('schluessel.json', 'bereit.json'):
                (t / 'menue' / name).write_text(json.dumps(self.B['dateien'][name]))
            self.assertEqual(ka._b64(ka.schluessel()), self.B['kalender']['pk'])
            self.assertIn('z-3-0480', ka.uhrzeiten(ka.bereit_lesen()['ansagen']))
        for name, a in self.B['antworten'].items():
            self.assertEqual(bool(ka.zeiten_lesen(a, self.B['jetzt'])), name.startswith('frei'), name)
        for kaputt in ([], [{'nr': 2, 'beginn': self.B['jetzt'] + 60}], [{'nr': 1, 'beginn': '1'}], [{'nr': 1, 'beginn': self.B['jetzt'] - 1}], 'x', [1]):
            self.assertEqual(ka.zeiten_lesen({'stand': 'frei', 'zeiten': kaputt}, self.B['jetzt']), [])


class Texte(unittest.TestCase):
    def test_uhrzeiten(self):
        u = ka.uhrzeiten(['1-0620', '1-0600', '3-0485', '1-0620'])
        self.assertEqual(u['z-heute-0620'], 'Heute um 10 Uhr 20.')
        self.assertEqual(u['z-morgen-0600'], 'Morgen um 10 Uhr.')
        self.assertEqual(u['z-3-0485'], 'Am Mittwoch um 8 Uhr 5.')
        self.assertEqual(len(u), 9)
        self.assertIsNone(ka.uhrzeiten([f'{t}-{m:04d}' for t in range(1, 8) for m in range(480, 580)]))
        for kaputt in (None, 'x', ['0-0600'], ['1-1440'], ['1-600'], [1]):
            self.assertIsNone(ka.uhrzeiten(kaputt))
        # die Zeiten der Beispielpraxis
        praxis = [f'{t}-{m:04d}' for t in (1, 2, 4, 5) for m in range(600, 660, 10)] + [f'3-{m:04d}' for m in range(480, 540, 10)]
        self.assertEqual(len(ka.uhrzeiten(praxis)), 54)

    def test_name(self):
        mo = date(2026, 12, 7)
        self.assertEqual([ka.z_name(datetime(2026, 12, d, 10, 5), mo) for d in (6, 7, 8, 9, 13, 14)],
                         [None, 'z-heute-0605', 'z-morgen-0605', 'z-3-0605', 'z-7-0605', None])

    def test_pruefen(self):
        self.assertEqual(ka.pruefen({}), {'texte': {}})
        self.assertEqual([ka.pruefen({'krank': x}) for x in (False, True, None, 0)], [{'texte': {}, 'krank': False}] + [{'texte': {}}] * 3)
        self.assertEqual(ka.pruefen({'texte': {'akut_frei': ' Frei\nsind: ', 'akut_t1': ka.TEXTE['akut_t1'][1], 'x': 'y'}}), {'texte': {'akut_frei': 'Frei sind:'}})
        for name, text in (('akut_notfall', 'Bitte legen Sie auf.'), ('akut_frage', 'Drücken Sie die 1.'), ('akut_frage', 'Drücken Sie die 12.'),
                           ('akut_t2', 'Dafür die 3.'), ('akut_sonst', 'Nichts davon?'), ('akut_voll', 'x' * 301), ('akut_krank', 'Brauchen Sie eine Krankschreibung?')):
            with self.assertRaises(ka.Fehler, msg=name):
                ka.pruefen({'texte': {name: text}})
        for name, (_, vorgabe) in {**ka.TEXTE, **ka.KRANK}.items():
            self.assertEqual(ka.pruefen({'texte': {name: vorgabe + ' '}}), {'texte': {}})
            self.assertEqual(list(ka.pruefen({'texte': {name: vorgabe + ' Danke.'}})['texte']), [name])

    def test_keine_ansage_verraet_etwas(self):
        for name, (_, text) in {**ka.TEXTE, **ka.KRANK}.items():
            self.assertNotRegex(text.lower(), r'bekannt|schon einen|bereits|gesperrt|geburtsdatum|\{', name)

    def test_krankschreibung_wird_nie_versprochen(self):
        text = ka.KRANK['akut_krank'][1]
        self.assertIn('Darüber entscheidet der Arzt', text)
        self.assertNotRegex(text, r'(?i)bekommen|erhalten|stellen wir|bereit')

    def test_php_gleich(self):
        if not shutil.which('php'):
            self.skipTest('php fehlt')
        code = "use PraxisherzTelefon\\Akut; require 'src/Akut.php'; echo json_encode([Akut::TEXTE, Akut::ZIFFERN, Akut::BEISPIELE, Akut::MAX_TEXT, Akut::KRANK]);"
        d = json.loads(subprocess.run(['php', '-r', code], cwd=MODUL, capture_output=True, text=True, check=True).stdout)
        self.assertEqual([list(d[0]), d[0]], [list(ka.TEXTE), {k: list(v) for k, v in ka.TEXTE.items()}])
        self.assertEqual(d[1:], [ka.ZIFFERN, list(ka.BEISPIELE), ka.MAX_TEXT, {k: list(v) for k, v in ka.KRANK.items()}])

    def test_dienst_darf_schreiben(self):
        text = (MODUL / 'systemd/praxisherz-telefon-asterisk.service').read_text()
        self.assertRegex(text, r'ReadWritePaths=.* -/var/spool/praxisherz/austausch/kalender_telefon\b')

    def test_kryptographie_erst_spaet(self):
        """Taste 2 darf für niemanden langsamer werden: cryptography erst laden, wenn jemand die 1 gedrückt hat."""
        code = f'import sys; sys.path.insert(0, {str(MODUL / "lib")!r}); import kzf_akut; print("cryptography" in sys.modules)'
        self.assertEqual(subprocess.run([sys.executable, '-c', code], capture_output=True, text=True).stdout.strip(), 'False')


class Krankschreibung(Grund):
    """Frage nach der Buchung: freiwillig, einmal, und an der Buchung ändert sie nie etwas."""
    WAHL = {'akut_frage': ['1'], 'akut_t2': ['2']}
    MIT = [*GEBUCHT[:3], 'akut_krank', *GEBUCHT[3:]]
    WIE_BISHER = {'stand': 'gebucht', 'beginn': int(HEUTE[1].timestamp()), 'gesagt': True, 'sms': True}

    def ansagen_da(self):
        super().ansagen_da()
        (self.kzf / 'akut/akut_krank.ulaw').write_bytes(b'x')
        (self.kzf / 'akut.json').unlink(missing_ok=True)

    def nichts(self, *arten):
        self.assertEqual((self.akut(), self.kal.wuensche, [a['art'] for a in self.kal.auftraege]), (self.WIE_BISHER, [], [*(arten or ('halten', 'buchen'))]))

    def test_ja(self):
        for wie in ({'tasten': {**self.WAHL, 'akut_krank': ['1']}}, {'tasten': self.WAHL, 'danach': {'akut_krank': ['*', '1']}}):          # während der Ansage oder danach
            self.neu()
            self.anruf(**wie)
            self.assertEqual(self.ab('akut_gebucht'), self.MIT)
            self.assertEqual(self.akut(), {**self.WIE_BISHER, 'krank': True})
            buchen, w = self.kal.auftraege[1], self.kal.wuensche[0]
            self.assertEqual((w['au'], w['anruf'], w['vorgang'], w['nummer'], w['bis'] - w['zeit'], len(self.kal.wuensche)),
                             (True, buchen['anruf'], buchen['vorgang'], '+491701234567', 300, 1))

    def test_nein_still_und_falsch(self):
        for wie in ({}, {'akut_krank': ['2']}, {'akut_krank': ['7']}, {'akut_krank': ['0']}, {'akut_krank': ['#']}):
            self.neu()
            self.anruf(tasten={**self.WAHL, **wie})
            self.assertEqual(self.ab('akut_gebucht'), self.MIT, wie)          # nur einmal gefragt, nie „ungültig“
            self.nichts()
        self.neu()
        self.anruf(tasten=self.WAHL)
        t = {b.split()[2]: z for z, b in self.k.zeiten if b.startswith('STREAM FILE')}
        self.assertLess(t['akut_beschwerden'] - t['akut_krank'], 8)

    def test_aus_oder_ohne_ansage(self):
        for wie in ('aus', 'fehlt'):
            self.neu()
            if wie == 'aus':
                (self.kzf / 'akut.json').write_text(json.dumps({'texte': {}, 'krank': False}))
            else:
                (self.kzf / 'akut/akut_krank.ulaw').unlink()
            self.anruf(tasten={**self.WAHL, 'akut_krank': ['1']})
            self.assertEqual(self.ab('akut_gebucht'), GEBUCHT, wie)
            self.nichts()

    def test_nur_nach_einer_buchung(self):
        for wie in ({'buchen': 'weg'}, {'buchen': 'stumm'}, {'buchen': 'verschluckt'}, {'halten': 'voll'}):
            self.neu(**wie)
            self.anruf(tasten={**self.WAHL, 'akut_krank': ['1']})
            self.assertNotIn('akut_krank', self.k.gespielt, wie)
            self.assertEqual(self.kal.wuensche, [], wie)

    def test_stoerung_schadet_der_buchung_nicht(self):
        echt = ka.Auftraege.ablegen

        def ablegen(selbst, art, *a, **mehr):
            if art == 'wunsch':
                raise OSError(28, 'voll')
            return echt(selbst, art, *a, **mehr)
        with mock.patch.object(ka.Auftraege, 'ablegen', ablegen):
            self.anruf(tasten={**self.WAHL, 'akut_krank': ['1']})
        self.assertEqual(self.ab('akut_gebucht'), self.MIT)
        self.assertEqual(self.akut(), {**self.WIE_BISHER, 'krank': True})          # am Anliegen steht es trotzdem

    def test_auflegen_an_jeder_stelle(self):
        self.anruf(tasten={**self.WAHL, 'akut_krank': ['1']})
        ab = next(n for n, b in enumerate(self.k.befehle, 1) if 'akut_krank' in b)
        for n in range(ab, len(self.k.befehle) + 1):
            self.neu()
            self.anruf(tasten={**self.WAHL, 'akut_krank': ['1']}, auflegen=n)
            self.assertEqual((len(self.kal.gebucht), self.kal.haelt, self.akut()['stand']), (1, {}, 'gebucht'), n)
            self.assertEqual(self.akut().get('krank', False), n > ab, n)


class Hoeren(unittest.TestCase):
    def test_zu_hoeren(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        f = t / 'a.wav'
        self.assertFalse(ka.zu_hoeren(f))
        for laut, sek, soll in ((0, 2, False), (100, 2, False), (6000, 2, True), (6000, 0.1, False), (1000, 0.5, True)):
            ton(f, laut, sek)
            self.assertIs(ka.zu_hoeren(f), soll, (laut, sek))
        f.write_bytes(b'RIFF' + b'\0' * 200)          # nicht lesbar: im Zweifel hat jemand gesprochen
        self.assertTrue(ka.zu_hoeren(f))
        f.write_bytes(b'\0' * 44)
        self.assertFalse(ka.zu_hoeren(f))


class Erzeugen(unittest.TestCase):
    def setUp(self):
        self.t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, self.t, True)
        self.kzf, self.m = self.t / 'kzf', self.t / 'kalender_telefon/menue'
        self.kzf.mkdir()
        p = mock.patch.dict('os.environ', {'PRAXISHERZ_TELEFON_KALENDER': str(self.m.parent)})
        p.start()
        self.addCleanup(p.stop)
        self.gesprochen: list[str] = []

        def ton_(_gen, satz, ziel, _name):
            self.gesprochen.append(satz)
            ziel.with_suffix('.ulaw').write_bytes(b'x')
            ziel.with_suffix('.alaw').write_bytes(b'x')
        for p in (mock.patch.object(ke, '_ton', ton_), mock.patch.object(ke, 'stimme_kennung', lambda _c: 'test'),
                  mock.patch.dict('sys.modules', {'kienzlefon.prompts': SimpleNamespace(PromptGenerator=lambda _c: None)})):
            p.start()
            self.addCleanup(p.stop)

    def lauf(self):
        self.gesprochen.clear()
        text = ka.erzeugen(None, self.kzf)
        return text, list(self.gesprochen)

    def bereit(self, an, ansagen):
        self.m.mkdir(parents=True, exist_ok=True)
        (self.m / 'bereit.json').write_text(json.dumps({'format': 1, 'an': an, 'termintage': True, 'ansagen': ansagen}))

    def test_erzeugen(self):
        self.assertEqual(self.lauf(), ('Akuttermin am Telefon: kein Kalender', []))
        self.m.mkdir(parents=True)
        self.assertEqual(sorted(self.lauf()[1]), sorted([x for _, x in (*ka.TEXTE.values(), *ka.KRANK.values())] + list(ka.BEISPIELE.values())))
        self.bereit(False, ['1-0600'])
        self.assertEqual(self.lauf()[1], [])                         # noch nicht eingeschaltet: keine Uhrzeiten
        self.bereit(True, ['1-0600'])
        self.assertEqual(sorted(self.lauf()[1]), ['Am Montag um 10 Uhr.', 'Heute um 10 Uhr.', 'Morgen um 10 Uhr.'])
        self.assertEqual(ka.fehlende(self.kzf, ka.bereit_lesen()), [])
        self.assertEqual(self.lauf()[1], [])                         # nur Geändertes
        (self.kzf / 'akut.json').write_text(json.dumps({'texte': {'akut_frei': 'Frei sind:'}}))
        self.assertEqual(self.lauf()[1], ['Frei sind:'])
        (self.kzf / 'akut/akut_t1.ulaw').unlink()
        self.assertEqual(ka.fehlende(self.kzf, ka.bereit_lesen()), ['akut_t1'])
        self.assertEqual(self.lauf()[1], [ka.TEXTE['akut_t1'][1]])
        with mock.patch.dict('os.environ', {'PRAXISHERZ_ALLE_NEU': '1'}):
            self.assertEqual(len(self.lauf()[1]), len(ka.TEXTE) + 1 + 2 + 3)

    def test_ohne_krankschreibung(self):
        """Ausgeschaltet entsteht die Frage gar nicht; fehlt sie, ist das Buchen trotzdem bereit."""
        self.bereit(True, ['1-0600'])
        (self.kzf / 'akut.json').write_text(json.dumps({'texte': {}, 'krank': False}))
        self.assertNotIn(ka.KRANK['akut_krank'][1], self.lauf()[1])
        self.assertEqual(ka.fehlende(self.kzf, ka.bereit_lesen()), [])
        (self.kzf / 'akut.json').write_text(json.dumps({'texte': {}}))
        self.assertEqual(self.lauf()[1], [ka.KRANK['akut_krank'][1]])

    def test_nur_einer_spricht(self):
        """Täglicher Abgleich, während schon Hunderte Ansagen entstehen: Beide schrieben dieselben Dateien."""
        self.m.mkdir(parents=True)
        (self.kzf / 'akut').mkdir()
        with open(self.kzf / 'akut/.sperre', 'a') as f:
            fcntl.flock(f, fcntl.LOCK_EX)
            self.assertEqual(self.lauf(), ('Ansagen für den Akuttermin entstehen schon', []))
        self.assertEqual(len(self.lauf()[1]), len(ka.TEXTE) + 1 + 2)

    def test_scheitert_allein(self):
        """Lassen sich diese Ansagen nicht erzeugen, gelten die zu Urlaub und Schließung trotzdem als erzeugt."""
        lader = importlib.machinery.SourceFileLoader('einfach_erzeugen', str(MODUL / 'lib/einfach-erzeugen'))
        m = importlib.util.module_from_spec(importlib.util.spec_from_loader('einfach_erzeugen', lader))
        with mock.patch.object(sys, 'path', list(sys.path)):
            lader.exec_module(m)
        aus, fehler = io.StringIO(), io.StringIO()
        gut = mock.Mock(return_value='gut')
        with mock.patch.object(m.kzf_einfach, 'erzeugen', gut), mock.patch.object(m.kzf_live, 'erzeugen', gut), mock.patch.object(m.kzf_rueckruf, 'erzeugen', gut), \
                mock.patch.object(m.kzf_akut, 'erzeugen', side_effect=OSError(28, 'geheimer Pfad')), \
                mock.patch.object(m.anlage, '_kienzlefon', return_value=[mock.MagicMock()] * 8), \
                mock.patch.object(m.anlage, 'KZF_DATA', self.kzf), mock.patch.object(m.anlage, 'KZF_CONFIG', self.kzf / 'k.toml'), \
                contextlib.redirect_stdout(aus), contextlib.redirect_stderr(fehler):
            (self.kzf / 'k.toml').touch()
            (self.kzf / 'einfach.json').write_text('{"an": true}')
            self.assertEqual(m.main(), 0)
        self.assertEqual(gut.call_count, 3)
        self.assertIn('OSError', fehler.getvalue())
        self.assertNotIn('geheimer Pfad', fehler.getvalue())

    def test_alte_uhrzeiten_erst_nach_zwei_monaten(self):
        self.bereit(True, ['1-0600'])
        self.lauf()
        self.bereit(True, ['2-0600'])
        self.lauf()
        alt = self.kzf / 'akut/z-1-0600.ulaw'
        self.assertTrue(alt.exists())
        stand = json.loads((self.kzf / 'akut/stand.json').read_text())
        self.assertEqual(list(stand['weg']), ['z-1-0600'])
        stand['weg']['z-1-0600'] -= 61 * 86400
        (self.kzf / 'akut/stand.json').write_text(json.dumps(stand))
        self.lauf()
        self.assertEqual(sorted(f.name for f in (self.kzf / 'akut').glob('z-*.ulaw')), ['z-2-0600.ulaw', 'z-heute-0600.ulaw', 'z-morgen-0600.ulaw'])
        self.assertFalse((self.kzf / 'akut/z-1-0600.alaw').exists())

    def test_zu_viele(self):
        self.bereit(True, [f'{t}-{m:04d}' for t in range(1, 8) for m in range(480, 580)])
        text, gesprochen = self.lauf()
        self.assertIn('zu viele Uhrzeiten', text)
        self.assertEqual(len(gesprochen), len(ka.TEXTE) + 1 + 2)


class Anlage(unittest.TestCase):
    def test_einstellungen(self):
        import anlage
        cfg = {'leitungen': [{'id': 'l1', 'anbieter': 'andere', 'benutzer': '4930123456', 'passwort': 'nurtest', 'domain': 'sip.example.invalid'}],
               'telefon': {'leitung_ein': 'l1', 'nummer_ein': '4930123456'}, 'netz': {'lokal': '192.0.2.0/24'}, 'kienzlefon': {'aktiv': True},
               'nebenstellen': [{'nummer': '201', 'name': 'Empfang', 'passwort': 'A' * 24}]}
        self.assertEqual(anlage.check(cfg)['kienzlefon']['akut'], {'texte': {}})
        cfg['kienzlefon']['akut'] = {'texte': {'akut_notfall': 'Bitte legen Sie auf.'}}
        with self.assertRaisesRegex(anlage.Fehler, 'Akuttermin: .*1 1 2'):
            anlage.check(cfg)

    def test_sicherung(self):
        m = tomllib.loads((MODUL / 'module.toml').read_text(encoding='utf-8'))
        pfade = [p for x in m['backup']['optional'] if x['id'] == 'ansagen' for p in x['paths']]
        self.assertIn('/var/lib/praxisherz/telefon/kienzlefon/akut', pfade)


def _asterisk() -> bool:
    if not Path('/usr/sbin/asterisk').exists() or not next(Path('/usr/lib').glob('*/asterisk/modules/app_senddtmf.so'), None):
        return False
    with socket.socket() as s:
        return s.connect_ex(('127.0.0.1', 5038)) != 0 and subprocess.run(['/usr/bin/python3', '-c', 'import cryptography'], capture_output=True).returncode == 0


@unittest.skipUnless(KRYPTO and _asterisk(), 'Asterisk oder python3-cryptography fehlt (oder Port 5038 belegt)')
class EchtesAsterisk(unittest.TestCase):
    """Ein Anruf in den Praxiseingang mit echtem Asterisk und dem echten AGI: Tasten kommen über die Leitung, aufgenommen wird ein Dauerton. Der Kalender ist nachgestellt."""

    def test_anruf_bucht(self):
        t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, t, True)
        env = {'PATH': '/usr/bin:/bin', 'PRAXISHERZ_DATEN': str(t), 'PRAXISHERZ_PROGRAMM': str(MODUL), 'PRAXISHERZ_ASTERISK': '/bin/false', 'LANG': 'C.UTF-8',
               'TZ': 'Europe/Berlin', 'PRAXISHERZ_TELEFON_KALENDER': str(t / 'kalender_telefon')}
        cfg = {'leitungen': [{'id': 'l1', 'name': 'Test', 'anbieter': 'andere', 'benutzer': '4930123456', 'passwort': 'nurtest', 'domain': 'sip.example.invalid'}],
               'telefon': {'leitung_ein': 'l1', 'nummer_ein': '4930123456'}, 'netz': {'lokal': '192.0.2.0/24'},
               'nebenstellen': [{'nummer': '201', 'name': 'Empfang', 'passwort': 'A' * 24}], 'kienzlefon': {'aktiv': True, 'tts': 'piper', 'einfach': {'an': True}}}
        r = subprocess.run(['/usr/bin/python3', '-B', str(MODUL / 'lib/anlage.py'), 'anwenden'], input=json.dumps(cfg), capture_output=True, text=True, env=env)
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        # Kalender: morgen 10.20 und 10.40 Uhr; er sieht alle 0,1 Sekunden nach
        morgen = (datetime.now(BERLIN) + timedelta(days=1)).replace(hour=10, minute=20, second=0, microsecond=0)
        uhr = SimpleNamespace(t=time.time(), dann=[])
        kal = Kalender(t, uhr, [morgen, morgen + timedelta(minutes=20)])
        ende, fehler = threading.Event(), []

        def dienst():
            while not ende.wait(0.1):
                try:
                    uhr.t = time.time()
                    kal.lebt()
                    kal.lauf()
                except Exception as e:  # noqa: BLE001
                    fehler.append(repr(e))
        # Ansagen: je eine Sekunde Stille; welche gerade läuft, zeigt die offene Datei von Asterisk
        kzf = t / 'kienzlefon'
        with (kzf / 'kienzlefon.toml').open('rb') as f:
            namen = {kzf / 'ansagen' / n for n in tomllib.load(f)['ansagen']}
        b = json.loads((kal.m / 'bereit.json').read_text())
        namen |= {kzf / ke.ORDNER / n for n in ke.TEXTE} | {kzf / 'akut' / n for n in (*ka.TEXTE, *ka.KRANK, *ka.uhrzeiten(b['ansagen']))}
        for n in namen:
            n.parent.mkdir(parents=True, exist_ok=True)
            n.with_name(n.name + '.ulaw').write_bytes(b'\xff' * 8000)
        (t / 'whisper').mkdir(exist_ok=True)
        (t / 'whisper/bereit.json').write_text('{}')
        conf = str(t / 'asterisk/etc/asterisk.conf')
        p = subprocess.Popen(['/usr/sbin/asterisk', '-f', '-n', '-C', conf], env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        self.addCleanup(lambda: (p.poll() is None and p.terminate(), p.wait(10)))
        faden = threading.Thread(target=dienst, daemon=True)
        faden.start()
        self.addCleanup(lambda: (ende.set(), faden.join(5)))

        def rx(cmd):
            return subprocess.run(['/usr/sbin/asterisk', '-C', conf, '-rx', cmd], capture_output=True, text=True, timeout=20).stdout
        for _ in range(40):
            time.sleep(0.5)
            if 'Asterisk' in rx('core show version'):
                break
        for m in ('app_senddtmf', 'app_milliwatt'):
            rx(f'module load {m}.so')
        php = 'require $argv[1] . "/src/bootstrap.php"; $r = PraxisherzTelefon\\Ami::verbinden()->aktion($argv[2], json_decode($argv[3], true)); echo $r[0]["response"] ?? "";'

        def ami(aktion, **felder):
            r = subprocess.run(['php', '-r', php, str(MODUL), aktion, json.dumps(felder)], capture_output=True, text=True, env=env, timeout=30)
            self.assertEqual(r.stdout, 'Success', f'{aktion}: {r.stderr}')

        def offen():
            o = set()
            for f in Path(f'/proc/{p.pid}/fd').iterdir():
                try:
                    o.add(Path(os.readlink(f)))
                except OSError:
                    continue
            return {x.name for x in o if x.is_relative_to(kzf)}

        def anruf(auflegen='', krank=''):
            # Je Ansage bzw. Aufnahme einmal die Taste; der Rest läuft von selbst. Bei der Ansage „auflegen“ legt der Anrufer auf.
            tasten = {'rezept_menue.ulaw': '2', 'menue.ulaw': '2', 'akut_frage.ulaw': '1', 'akut_t2.ulaw': '2', 'name.wav': '5', 'geburtsdatum.wav': '5', 'grund.wav': '5',
                      **({'akut_krank.ulaw': krank} if krank else {})}
            vorher = set((kzf / 'spool').glob('queue/*/call.json'))
            kal.auftraege.clear()
            kal.gebucht.clear()
            kal.wuensche.clear()
            ami('Originate', Channel='Local/s@kfx-phone-in', Application='Milliwatt', CallerID='<01701234567>', Async='true', Timeout='30000')
            gehoert, frist = [], time.time() + 120
            while time.time() < frist and not set((kzf / 'spool').glob('queue/*/call.json')) - vorher:
                for n in sorted(offen() - set(gehoert)):
                    gehoert.append(n)
                    if n not in tasten and n != auflegen:
                        continue
                    kanal = next(z.split('!')[0] for z in rx('core show channels concise').splitlines() if '!Milliwatt!' in z)
                    if n == auflegen:
                        rx(f'channel request hangup {kanal}')
                    else:
                        time.sleep(0.5 if n.endswith('.wav') else 0.1)
                        ami('PlayDTMF', Channel=kanal, Digit=tasten[n])
                time.sleep(0.03)
            stand = f'{gehoert} {fehler} {[a["art"] for a in kal.auftraege]}\n{(t / "asterisk/log/messages.log").read_text()[-1500:]}'
            v = [json.loads(f.read_text()) for f in set((kzf / 'spool').glob('queue/*/call.json')) - vorher]
            self.assertEqual(len(v), 1, stand)
            bis = time.time() + 5
            while krank == '1' and not kal.wuensche and time.time() < bis:
                time.sleep(0.05)
            self.assertEqual([a['art'] for a in kal.auftraege], ['halten', 'buchen'] + (['wunsch'] if krank == '1' else []), stand)
            self.assertEqual((kal.gebucht[0]['nummer'], kal.gebucht[0]['vorgang'], kal.gebucht[0]['nr']), ('+491701234567', v[0]['_kienzlefon']['vorgang_id'], 2))
            return gehoert, v[0]['_kienzlefon'], stand
        gehoert, v, stand = anruf()
        self.assertEqual(v['akut'], {'stand': 'gebucht', 'beginn': kal.zeiten[1], 'gesagt': True, 'sms': True}, stand)
        self.assertTrue({'nachname', 'grund'} <= {a['feld'] for a in v['audio'] if a['datei_vorhanden']}, stand)
        for n in ('akut_notfall', 'z-morgen-0620', 'z-morgen-0640', 'akut_gebucht', 'akut_tschuess'):
            self.assertIn(f'{n}.ulaw', gehoert)
        self.assertIn('akut_krank.ulaw', gehoert)                  # ohne Taste: weiter wie bisher
        # Taste 1 auf die Frage nach der Krankschreibung: Der Kalender erfährt es, das Anliegen auch. Taste 2: nichts
        gehoert, v, stand = anruf(krank='1')
        self.assertEqual(v['akut'], {'stand': 'gebucht', 'beginn': kal.zeiten[1], 'gesagt': True, 'sms': True, 'krank': True}, stand)
        self.assertEqual((kal.wuensche[0]['au'], kal.wuensche[0]['vorgang'], kal.wuensche[0]['nummer']), (True, v['vorgang_id'], '+491701234567'), stand)
        self.assertIn('akut_tschuess.ulaw', gehoert)
        gehoert, v, stand = anruf(krank='2')
        self.assertEqual((v['akut'].get('krank'), 'akut_tschuess.ulaw' in gehoert), (None, True), stand)
        # Aufgelegt, während „Ihr Termin steht“ beginnt: Der Termin gilt, das Anliegen sagt, dass die Zeit nicht zu hören war
        gehoert, v, stand = anruf('akut_gebucht.ulaw')
        self.assertEqual(v['akut'], {'stand': 'gebucht', 'beginn': kal.zeiten[1], 'gesagt': False, 'sms': True}, stand)
        self.assertNotIn('akut_beschwerden.ulaw', gehoert)
        self.assertNotIn('1701234567', (t / 'asterisk/log/messages.log').read_text())
        self.assertEqual(fehler, [])


if __name__ == '__main__':
    unittest.main()
