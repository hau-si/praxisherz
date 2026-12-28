"""Weitere Terminarten im Telefonmenü (lib/kzf_termin.py) und sparsames Sprechen der Ansagen (kzf_akut.sprechen). Kanal, Kalender und Uhr sind nachgestellt wie in test_akut.py;
der gemeinsame Test mit dem echten Kalender steht in test_akut_kalender.py. Nur erfundene Daten."""
import json
import os
import subprocess
import tempfile
import unittest
from datetime import datetime, timedelta
from pathlib import Path
from types import SimpleNamespace
from unittest import mock

import test_akut as ta

ka, ke, BERLIN, MONTAG = ta.ka, ta.ke, ta.BERLIN, ta.MONTAG
import kzf_termin as kt  # noqa: E402
import kzf_terminanruf as tr  # noqa: E402

AKUT = {'nr': 1, 'name': 'Akuttermin', 'akut': True, 'tage': 6, 'uhren': []}
BLUT = {'nr': 3, 'name': 'Blutabnahme', 'akut': False, 'tage': 14, 'uhren': ['0480', '0620']}
ERST = {'nr': 7, 'name': 'Erstvorstellung', 'akut': False, 'tage': 28, 'uhren': ['0840']}
IMPF = {'nr': 9, 'name': 'Impfung', 'akut': False, 'tage': 14, 'uhren': ['0480']}
SPAETER = [MONTAG.replace(day=8, hour=8), MONTAG.replace(day=11, hour=10, minute=20), MONTAG.replace(day=21, hour=8)]      # Di, Fr, Mo in zwei Wochen


class Kalender(ta.Kalender):
    echo = True

    def antworten(self, name, d):
        if d.get('stand') == 'frei' and self.echo:
            nr = self.auftraege[-1].get('terminart')
            d = {**d, **({'terminart': nr} if nr is not None else {})}
        super().antworten(name, d)


@unittest.skipUnless(ta.KRYPTO, 'python3-cryptography fehlt')
class Weg(ta.Grund):
    WAHL = {'m_frage': ['2'], 'akut_t2': ['2']}

    def neu(self, start=MONTAG, zeiten=SPAETER, arten=(AKUT, BLUT, ERST), **mehr):
        with mock.patch.object(ta, 'Kalender', Kalender):
            super().neu(start, zeiten, **mehr)
        self.kal.bereit(ansagen=['1-0600'])
        self.ansagen_da()
        self.arten(*arten)
        (self.t / 'kienzlefon/run').mkdir(exist_ok=True)

    def arten(self, *arten):
        self.kal.ablegen('arten.json', {'format': 1, 'arten': list(arten)})
        soll = kt.ansagen(kt.arten_lesen()) if 'PRAXISHERZ_TELEFON_KALENDER' in os.environ else kt.ansagen(list(arten))
        o = self.kzf / kt.ORDNER
        o.mkdir(exist_ok=True)
        for n in soll:
            (o / f'{n}.ulaw').write_bytes(b'x')
        (o / 'stand.json').write_text(json.dumps({'da': {}, 'weg': {}, 'satz': {n: ka.satz_kennung(s) for n, s in soll.items()}}))

    def anruf(self, *mehr, **x):
        with mock.patch.object(kt, 'time', self.uhr):
            return super().anruf(*mehr, **x)

    def test_gebucht(self):
        self.anruf(tasten=self.WAHL)
        self.assertEqual(self.ab('m_frage'), [
            'm_frage',                                                   # die Taste fällt schon in die Frage
            'akut_frei', 'tag-morgen', 'u-0480', 'akut_t1', 'tag-5', 'd-11', 'mon-12', 'u-0620', 'akut_t2',
            'tag-5', 'd-11', 'mon-12', 'u-0620', 'akut_erst', 'hinweis', 'name', 'akut_moment', 'm_gebucht', 'tag-5', 'd-11', 'mon-12', 'u-0620', 'akut_sms', 'm_dazu',
            'akut_ende', 'tag-5', 'd-11', 'mon-12', 'u-0620', 'akut_tschuess'])
        halten, buchen = self.kal.auftraege
        self.assertEqual((halten['art'], halten['terminart'], buchen['art'], buchen['nr'], 'terminart' in buchen), ('halten', 3, 'buchen', 2, False))
        self.assertEqual(self.akut(), {'stand': 'gebucht', 'beginn': int(SPAETER[1].timestamp()), 'gesagt': True, 'sms': True, 'art': 'Blutabnahme'})
        self.assertEqual(self.kal.gebucht[0]['beginn'], int(SPAETER[1].timestamp()))

    def test_krankschreibung_nur_beim_akuttermin(self):
        (self.kzf / 'akut/akut_krank.ulaw').write_bytes(b'x')
        self.anruf(tasten={**self.WAHL, 'akut_krank': ['1']})
        self.assertNotIn('akut_krank', self.k.gespielt)
        self.assertEqual((self.akut()['stand'], self.kal.wuensche), ('gebucht', []))
        self.neu(zeiten=ta.HEUTE)
        self.kal.bereit(ansagen=['1-0620', '1-0640', '2-0600'])
        self.ansagen_da()
        (self.kzf / 'akut/akut_krank.ulaw').write_bytes(b'x')
        self.anruf(tasten={'m_akut': ['1'], 'akut_t1': ['1'], 'akut_krank': ['1']})
        self.assertIn('akut_krank', self.k.gespielt)
        self.assertEqual((self.akut()['krank'], len(self.kal.wuensche)), (True, 1))

    def test_menue_ganz(self):
        """Wer nichts drückt, hört alles zweimal und spricht dann auf wie bisher."""
        self.anruf()
        eins = ['m_frage', 'm_akut', 't-1', 'm-3', 't-2', 'm-7', 't-3', 'm_sonst', 't-4', 'm_nochmal']
        self.assertEqual(self.ab('m_frage'), [*eins, *eins, 'hinweis', 'name', 'termin_frage', 'danke'])
        self.assertNotIn('akut', self.vorgaenge()[0]['_kienzlefon'])
        self.assertEqual(self.kal.auftraege, [])

    def test_alles_andere_und_falsche_taste(self):
        self.anruf(tasten={'m_nochmal': ['4']})
        self.assertEqual(self.ab('m_nochmal'), ['m_nochmal', 'hinweis', 'name', 'termin_frage', 'danke'])
        self.neu()
        self.anruf(tasten={'m_nochmal': ['0', '0', '9', '8']})
        self.assertEqual((self.k.gespielt.count('m_frage'), self.k.gespielt.count('ungueltig')), (4, 2))
        self.assertEqual(self.kal.auftraege, [])

    def test_akut_aus_der_auswahl(self):
        """Die 1 führt in den Ablauf von bisher, ohne die Frage danach noch einmal zu stellen, mit dem Hinweis auf den Notruf."""
        self.neu(zeiten=ta.HEUTE)
        self.kal.bereit(ansagen=['1-0620', '1-0640', '2-0600'])
        self.ansagen_da()
        self.anruf(tasten={'m_akut': ['1'], 'akut_t1': ['1']})
        self.assertEqual(self.ab('m_frage')[:6], ['m_frage', 'm_akut', 'akut_notfall', 'akut_frei', 'z-heute-0620', 'akut_t1'])
        self.assertIn('akut_gebucht', self.k.gespielt)
        self.assertNotIn('akut_frage', self.k.gespielt)
        self.assertNotIn('terminart', self.kal.auftraege[0])
        self.assertNotIn('art', self.akut())

    def test_nur_eine(self):
        self.neu(arten=(BLUT,))
        self.kal.bereit(an=False, ansagen=['1-0600'])
        self.anruf(tasten={'m_eine_tasten': ['1'], 'akut_t1': ['1']})
        self.assertEqual(self.ab('m_eine')[:6], ['m_eine', 'm-3', 'm_eine_tasten', 'akut_frei', 'tag-morgen', 'u-0480'])
        self.assertEqual(self.akut()['art'], 'Blutabnahme')
        self.assertFalse({'akut_notfall', 'akut_frage', 'akut_gebucht', 'akut_beschwerden'} & set(self.k.gespielt))
        self.neu(arten=(BLUT,))
        self.kal.bereit(an=False)
        self.anruf(tasten={'m_eine_tasten': ['2']})
        self.assertEqual(self.ab('m_eine_tasten')[1:], ['hinweis', 'name', 'termin_frage', 'danke'])

    def test_vier_und_ohne_akut(self):
        self.neu(arten=(AKUT, BLUT, ERST, IMPF, {**IMPF, 'nr': 10}))
        self.anruf(tasten={'m_nochmal': ['4'], 'akut_t1': ['1']})
        self.assertEqual([x for x in self.ab('m_frage') if x.startswith(('m-', 't-'))][:9], ['t-1', 'm-3', 't-2', 'm-7', 't-3', 'm-9', 't-4', 't-5'])
        self.assertEqual(self.kal.auftraege[0]['terminart'], 9)
        # Akut gerade nicht buchbar (keine Termintage): Die anderen rücken auf
        self.neu()
        self.kal.bereit(termintage=False)
        self.anruf(tasten={'m_nochmal': ['1'], 'akut_t1': ['1']})
        self.assertEqual(self.ab('m_frage')[:4], ['m_frage', 'm-3', 't-1', 'm-7'])
        self.assertEqual(self.kal.auftraege[0]['terminart'], 3)

    def test_ohne_datei_wie_bisher(self):
        (self.kal.m / 'arten.json').unlink()
        self.anruf()
        self.assertIn('akut_frage', self.k.gespielt)
        self.assertNotIn('m_frage', self.k.gespielt)
        self.neu(arten=(AKUT,))
        self.anruf()
        self.assertIn('akut_frage', self.k.gespielt)

    def test_kaputte_datei(self):
        for d in ('{', '[]', '{"format":2,"arten":[]}', '{"format":1}', '{"format":1,"arten":{"a":1}}', json.dumps({'format': 1, 'arten': [None, 5, {'nr': '3'},
                  {**BLUT, 'uhren': ['25']}, {**BLUT, 'name': ' . '}, {**BLUT, 'tage': 0}, {**BLUT, 'nr': True}, {**BLUT, 'uhren': []}]}),
                  json.dumps({'format': 1, 'arten': [BLUT], 'x': 'y' * 20000})):
            self.neu()
            (self.kal.m / 'arten.json').write_text(d)
            self.anruf()
            self.assertIn('akut_frage', self.k.gespielt, d[:60])
            self.assertEqual(len(self.vorgaenge()), 1)
        self.kal.ablegen('arten.json', {'format': 1, 'arten': [BLUT, {**BLUT, 'name': 'Zwei'}, {**ERST, 'name': 'Neu\n\x07 hier: '}]})
        self.assertEqual([(a['nr'], a['name']) for a in kt.arten_lesen()], [(3, 'Blutabnahme'), (7, 'Neu   hier')])

    def test_ansagen_fehlen(self):
        """Eine Terminart ohne fertige Ansagen fehlt im Menü, die anderen bleiben; nie wird ein alter Name angesagt."""
        (self.kzf / 'menue/u-0840.ulaw').unlink()
        self.anruf()
        self.assertNotIn('m-7', self.k.gespielt)
        self.assertIn('m-3', self.k.gespielt)
        self.neu()
        self.kal.ablegen('arten.json', {'format': 1, 'arten': [AKUT, {**BLUT, 'name': 'Blut am Morgen'}]})
        self.anruf()
        self.assertIn('akut_frage', self.k.gespielt)
        self.neu()
        (self.kzf / 'menue/d-11.ulaw').unlink()
        self.anruf()
        self.assertIn('akut_frage', self.k.gespielt)

    def test_kalender_steht(self):
        for tun in (lambda: self.kal.lebt(46), lambda: (self.kal.m / 'bereit.json').unlink(), lambda: (self.kal.m / 'schluessel.json').unlink(),
                    lambda: (self.t / 'run/akut-pause').touch()):
            self.neu()
            tun()
            if (self.t / 'run/akut-pause').exists():
                os.utime(self.t / 'run/akut-pause', (self.uhr.t,) * 2)
            self.anruf()
            self.assertEqual(self.ab('rezept_menue'), ['rezept_menue', 'hinweis', 'name', 'termin_frage', 'danke'])

    def test_stoerungen(self):
        ende = ['m_voll', 'hinweis', 'name', 'termin_frage', 'danke']
        wunsch = {'stand': 'wunsch', 'beginn': 0, 'gesagt': False, 'sms': False, 'art': 'Blutabnahme'}
        self.neu(halten='voll')
        self.anruf(tasten=self.WAHL)
        self.assertEqual((self.ab('m_frage'), self.akut()), (['m_frage', *ende], wunsch))
        self.neu(halten='stumm')
        self.anruf(tasten=self.WAHL)
        self.assertEqual((self.ab('m_frage'), self.akut()), (['m_frage', 'akut_moment', *ende], wunsch))
        self.assertTrue((self.t / 'run/akut-pause').exists())
        # Die Antwort nennt keine oder eine andere Terminart, z. B. von einem älteren Kalender: nie anbieten, sondern freigeben
        self.neu()
        self.kal.echo = False
        self.anruf(tasten=self.WAHL)
        self.assertEqual((self.ab('m_frage'), self.akut(), self.kal.haelt), (['m_frage', *ende], wunsch, {}))
        # Zeiten jenseits dessen, was der Kalender für diese Terminart nennt
        self.neu(zeiten=[MONTAG + timedelta(days=17)])
        self.anruf(tasten=self.WAHL)
        self.assertEqual((self.ab('m_frage'), self.kal.gebucht, self.kal.haelt), (['m_frage', *ende], [], {}))
        for was, satz in (('weg', 'akut_weg'), ('stumm', 'akut_weg'), ('verschluckt', 'akut_unklar'), ('andere', 'akut_unklar')):
            self.neu(buchen=was)
            self.anruf(tasten=self.WAHL)
            self.assertEqual(self.ab(satz), [satz, 'm_dazu', 'danke'], was)
            self.assertNotIn('m_gebucht', self.k.gespielt)
            self.assertEqual(self.akut()['art'], 'Blutabnahme')
        self.neu()
        self.anruf(tasten={**self.WAHL, 'akut_t2': [], 'akut_sonst': ['4']})
        self.assertEqual(self.ab('akut_aufnahme'), ['akut_aufnahme', 'hinweis', 'name', 'termin_frage', 'danke'])
        self.assertEqual((self.kal.gebucht, self.kal.haelt, self.akut()), ([], {}, wunsch))

    def test_auflegen_an_jeder_stelle(self):
        self.anruf(tasten=self.WAHL)
        for n in range(1, self.k.n + 1):
            self.neu()
            self.anruf(tasten=self.WAHL, auflegen=n)
            self.assertEqual(self.kal.haelt, {}, n)
            gebucht = 'm_gebucht' in self.k.gespielt
            if self.kal.gebucht:
                self.assertIn(self.akut()['stand'], ('gebucht', 'unklar'), n)
            self.assertFalse(gebucht and not self.kal.gebucht, n)

    def test_fehler_im_menue(self):
        """Fällt die Auswahl aus, bleibt der Akuttermin wie bisher."""
        with mock.patch.object(kt, 'arten_lesen', side_effect=RuntimeError('x')):
            self.anruf()
        self.assertIn('akut_frage', self.k.gespielt)

    def test_zeitumstellung_und_heute(self):
        a = SimpleNamespace(kzf=self.kzf, config=self.config, channel=None, _jetzt=lambda: datetime(2027, 3, 27, 12))
        t = kt.Termin(a, '+491701234567', BLUT)
        z = lambda *x: t._z(int(datetime(*x, tzinfo=BERLIN).timestamp()))          # noqa: E731
        self.assertEqual(z(2027, 3, 28, 10, 20), ('tag-morgen', 'u-0620'))         # nur 23 Stunden lang
        self.assertEqual(z(2027, 3, 29, 10, 20), ('tag-1', 'd-29', 'mon-3', 'u-0620'))
        self.assertEqual(z(2027, 3, 27, 13, 0), ('tag-heute', 'u-0780'))
        self.assertIsNone(z(2027, 3, 26, 13, 0))
        self.assertIsNone(z(2027, 4, 20, 13, 0))


class Gleich(unittest.TestCase):
    B = json.loads((ta.HERE / 'menue-beispiel.json').read_text(encoding='utf-8'))

    def test_php_und_python(self):
        namen = ['Blutabnahme', ' Neu\nhier. ', 'Ä' * 50, 'Ultraschall, Bauch:']
        code = ("use PraxisherzTelefon\\Akut; require 'src/Akut.php'; $n = json_decode($argv[1], true); "
                "echo json_encode([Akut::bausteine(), Akut::ARTEN_MAX, array_map(Akut::ansagename(...), $n), array_map(Akut::satzKennung(...), $n)]);")
        d = json.loads(subprocess.run(['php', '-r', code, json.dumps(namen)], cwd=ta.MODUL, capture_output=True, text=True, check=True).stdout)
        self.assertEqual(d, [{**kt.TEXTE, **kt.DATUM}, kt.ARTEN_MAX, [kt.name_sprechen(n) for n in namen], [ka.satz_kennung(n) for n in namen]])
        self.assertEqual((len([n for n in kt.DATUM if n.startswith('d-')]), len(kt.TEXTE)), (31, 23))

    def test_pruefdatei(self):
        with tempfile.TemporaryDirectory() as t, mock.patch.dict(os.environ, {'PRAXISHERZ_TELEFON_KALENDER': t}):
            (Path(t) / 'menue').mkdir()
            (Path(t) / 'menue/arten.json').write_text(json.dumps(self.B['dateien']['arten.json']))
            self.assertEqual(kt.arten_lesen(), self.B['dateien']['arten.json']['arten'])
            self.assertEqual(kt.art_ansagen(kt.arten_lesen()[1]), {'m-3': 'Blutabnahme:', 'u-0480': 'um 8 Uhr.', 'u-0490': 'um 8 Uhr 10.', 'u-0620': 'um 10 Uhr 20.'})
        a = self.B['antworten']['frei, weitere Terminart']
        self.assertEqual(ka.zeiten_lesen(a, self.B['jetzt'], 14), [(z['nr'], z['beginn']) for z in a['zeiten']])
        self.assertEqual(ka.zeiten_lesen(a, self.B['jetzt'], 5), [])       # weiter weg als angekündigt: gar nichts anbieten


class Sprechen(unittest.TestCase):
    """Gesprochen wird nur, was sich geändert hat (Wunsch des Nutzers 26.12.2026)."""
    setUp, bereit = ta.Erzeugen.setUp, ta.Erzeugen.bereit

    def arten(self, *arten):
        self.bereit(True, ['1-0600'])
        (self.m / 'arten.json').write_text(json.dumps({'format': 1, 'arten': [AKUT, *arten]}))

    def lauf(self, was=kt):
        self.gesprochen.clear()
        config = SimpleNamespace(practice=SimpleNamespace(name='Praxis Dr. Beispiel'))
        was.erzeugen(config, self.kzf)
        return sorted(self.gesprochen)

    def test_nur_aenderungen(self):
        self.assertEqual(kt.erzeugen(None, self.kzf), 'Weitere Terminarten am Telefon: keine')
        self.assertFalse((self.kzf / 'menue').exists())
        self.lauf(ka)
        self.arten(BLUT, ERST)
        self.lauf(ka)
        self.assertEqual(len(self.lauf()), len(kt.TEXTE) + len(kt.DATUM) + 5)             # beim ersten Mal alles
        self.assertEqual({x['nr'] for x in kt.sprechbar(self.kzf, kt.arten_lesen())}, {3, 7})
        self.assertEqual(self.lauf(), [])
        self.arten(ERST, BLUT)                                                            # andere Reihenfolge
        self.assertEqual(self.lauf(), [])
        self.arten({**ERST, 'farbe': 4, 'tage': 7}, BLUT)                                 # Farbe, Dauer, Tage im Voraus
        self.assertEqual(self.lauf(), [])
        self.arten(ERST, {**BLUT, 'name': 'Labor'})                                       # umbenannt: ein Satz
        self.assertEqual({x['nr'] for x in kt.sprechbar(self.kzf, kt.arten_lesen())}, {7})
        self.assertEqual(self.lauf(), ['Labor:'])
        self.arten(ERST, {**BLUT, 'name': 'Labor'}, {**IMPF, 'uhren': ['0480', '0485']})  # neue Terminart: Name und neue Uhrzeit
        self.assertEqual(self.lauf(), ['Impfung:', 'um 8 Uhr 5.'])
        self.arten(ERST)                                                                  # gelöscht: nichts sprechen, nichts gleich wegwerfen
        self.assertEqual(self.lauf(), [])
        self.assertTrue((self.kzf / 'menue/m-9.ulaw').exists())
        self.arten(ERST, IMPF)                                                            # wieder da
        self.assertEqual(self.lauf(), [])

    def test_andere_stimme_und_alles_neu(self):
        self.arten(BLUT)
        self.lauf(ka)
        n = len(self.lauf())
        with mock.patch.object(ke, 'stimme_kennung', lambda _c: 'andere'):
            self.assertEqual(len(self.lauf()), n)
            self.assertEqual(self.lauf(), [])
        with mock.patch.dict(os.environ, {'PRAXISHERZ_ALLE_NEU': '1'}):
            self.assertEqual(len(self.lauf()), n)

    def test_derselbe_satz_nur_einmal(self):
        """„Am Montag um 10 Uhr.“ und „Morgen um 10 Uhr.“ brauchen Akuttermin und Anruf vor dem Termin."""
        self.bereit(True, ['1-0600'])
        self.lauf(ka)
        o = self.m.parent / 'ansage'
        o.mkdir()
        b = {'format': 1, 'an': True, 'ansagen': ['1-0600', 'morgen-0600', '1-0610'], 'arten': {'blut': 'Blutabnahme'}}
        (o / 'bereit.json').write_text(json.dumps(b))
        gesagt = self.lauf(tr)
        self.assertNotIn('Am Montag um 10 Uhr.', gesagt)
        self.assertNotIn('Morgen um 10 Uhr.', gesagt)
        self.assertIn('Am Montag um 10 Uhr 10.', gesagt)
        for f in ('z-1-0600.ulaw', 'z-1-0600.alaw', 'z-morgen-0600.ulaw'):
            self.assertTrue((self.kzf / 'terminanruf' / f).is_file(), f)
        self.assertFalse(list((self.kzf / 'terminanruf').glob('.*neu*')))
        self.assertEqual(self.lauf(tr), [])
        b['arten'] = {'blut': 'Labor'}
        (o / 'bereit.json').write_text(json.dumps(b))
        self.assertEqual(self.lauf(tr), ['Terminart: Labor.'])

    def test_stand_von_frueher(self):
        """stand.json der vorigen Fassung kennt den Wortlaut nicht: nachtragen, nicht neu sprechen."""
        self.bereit(True, ['1-0600'])
        self.lauf(ka)
        f = self.kzf / 'akut/stand.json'
        d = json.loads(f.read_text())
        f.write_text(json.dumps({'da': d['da'], 'weg': d['weg']}))
        self.assertEqual(self.lauf(ka), [])
        self.assertEqual(json.loads(f.read_text())['satz'], d['satz'])

    def test_zu_viele_alte(self):
        """Über der Grenze gehen die am längsten nicht gebrauchten zuerst, nie die gebrauchten."""
        ordner = self.kzf / 'menue'
        ordner.mkdir()
        soll = {f'u-{i:04d}': f'Satz {i}' for i in range(20)}
        jetzt = 2_000_000_000
        with mock.patch.object(ka, 'MAX_UHRZEITEN', 12), mock.patch.object(ka.time, 'time', lambda: jetzt):
            ka.sprechen(None, 'test', ordner, soll, False, 'menue', ('u-',))
            d = json.loads((ordner / 'stand.json').read_text())
            d['weg'] = {f'u-{i:04d}': jetzt - (30 - i) * 86400 for i in range(5, 20)}
            (ordner / 'stand.json').write_text(json.dumps(d))
            ka.sprechen(None, 'test', ordner, {n: soll[n] for n in list(soll)[:5]}, False, 'menue', ('u-',))
        self.assertEqual(sorted(f.stem for f in ordner.glob('u-*.ulaw')), [f'u-{i:04d}' for i in (*range(5), *range(13, 20))])


if __name__ == '__main__':
    unittest.main()
