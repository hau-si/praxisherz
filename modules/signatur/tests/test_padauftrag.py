import importlib.util
import json
import os
import shutil
import sqlite3
import subprocess
import sys
import tempfile
import time
import unittest
from unittest import mock

LIB = os.path.join(os.path.dirname(__file__), '..', 'lib')
sys.path.insert(0, LIB)
import padauftrag  # noqa: E402
import paddaten  # noqa: E402
import paddienst  # noqa: E402
import padformular  # noqa: E402
import padseiten  # noqa: E402

SCHEMA = """
CREATE TABLE pads (id INTEGER PRIMARY KEY, name TEXT, arbeitsplatz TEXT DEFAULT '', adresse TEXT, port INTEGER DEFAULT 1002, aktiv INTEGER DEFAULT 1);
CREATE TABLE vorgaenge (id INTEGER PRIMARY KEY, titel TEXT, text TEXT, patient TEXT, status TEXT DEFAULT 'wartet', erstellt INTEGER DEFAULT 0,
  unterschrieben INTEGER DEFAULT 0, meldung TEXT DEFAULT '', pad_id INTEGER DEFAULT 0);
"""
H = padauftrag.EV_HOTSPOT


class Fake:
    """Ersatz für das Pad: spielt eine Folge von Tastendrücken ab (Namen der Schaltflächen)."""
    def __init__(self, tasten, unterschrieben=True):
        self.tasten, self.unterschrieben, self.log, self.ids, self.sicht = list(tasten), unterschrieben, [], {}, None

    def zeige(self, bild): self.log.append('zeige')
    def knoepfe(self, r):
        self.ids = {n: i + 1 for i, n in enumerate(r)}
        return self.ids
    def unterschrift_starten(self, feld): self.log.append('start')
    def unterschrift_neu(self): self.log.append('neu')
    def unterschrift_abbrechen(self): self.log.append('stop')
    def raeumen(self): self.log.append('raeumen')
    def danke(self, bild): self.log.append('danke')
    def bestaetigen(self, ausgabe, vid):
        self.log.append('ok')
        return True if self.unterschrieben else None
    def ereignis(self, t):
        if not self.tasten:
            return (padauftrag.EV_DISCONNECT, 0)
        t = self.tasten.pop(0)
        return (H, self.ids[t]) if t in self.ids else None


class DatenTest(unittest.TestCase):
    """„Daten prüfen“ (paddaten): eine Seite, Unterschrift nur nach einem „Ja“."""
    KONTAKT = {'id': 'kontakt', 'typ': 'patientendaten', 'felder': ['telefon', 'email'], 'aenderbar': True, 'werte': {'telefon': '0170 1234567', 'email': 'eva@example.org'},
               'namen': {'telefon': 'Handy'}, 'titel': 'Stimmen Ihre Daten?', 'gruss': 'Guten Tag Eva Beispiel'}
    HINWEISE = {'adresse': 'Bitte Adresse.', 'nein': 'Trotz Nein?'}

    def setUp(self):
        self.c = sqlite3.connect(':memory:')
        self.c.row_factory = sqlite3.Row
        self.c.executescript(SCHEMA)
        self.c.executescript("ALTER TABLE vorgaenge ADD COLUMN art TEXT DEFAULT 'daten'; ALTER TABLE vorgaenge ADD COLUMN bloecke TEXT;"
                             "ALTER TABLE vorgaenge ADD COLUMN antworten TEXT;")
        self.wurzel = tempfile.mkdtemp(prefix='sg-pad-')
        self.addCleanup(shutil.rmtree, self.wurzel, True)
        self.ordner = os.path.join(self.wurzel, 'unterschriften')
        os.makedirs(self.ordner)

    @staticmethod
    def frage(art):
        return {'id': 'einw_' + art, 'typ': 'einzel', 'frage': f'Dürfen wir {art}?', 'optionen': ['Ja', 'Nein'], 'pflicht': False}

    def rechnung(self, **mehr):
        return {'id': 'rechnung', 'typ': 'einzel', 'frage': 'Rechnungen', 'optionen': ['Per E-Mail', 'Per Post', 'Per Post mit Duplikat'], 'pflicht': False,
                'email_stand': 'offen', 'hinweise': self.HINWEISE, **mehr}

    def lauf(self, tasten, bloecke, **kw):
        self.c.execute('DELETE FROM vorgaenge')
        self.c.execute("INSERT INTO vorgaenge (id, titel, text, patient, status, bloecke) VALUES (1, 'Daten und Einwilligungen', '', 'Eva Beispiel', 'am_pad', ?)",
                       (json.dumps(bloecke),))
        self.c.commit()
        f = Fake(tasten, **kw)
        erg = padauftrag.ablauf(self.c, self.c.execute('SELECT * FROM vorgaenge').fetchone(), f, self.ordner)
        z = self.c.execute('SELECT * FROM vorgaenge').fetchone()
        return erg, f, z, json.loads(z['antworten'] or '{}')

    def test_alles_stimmt_mit_einem_tipp(self):
        for bloecke in ([self.KONTAKT], [self.KONTAKT, self.rechnung(vorwahl=1)]):
            self.assertEqual(paddaten.hauptknopf(bloecke, padformular.antworten_start(bloecke)), ('Fertig', 'Alles stimmt'))
            erg, f, z, _ = self.lauf(['Fertig'], bloecke)
            self.assertEqual((erg, z['status']), ('bestaetigt', 'bestaetigt'))
            self.assertNotIn('start', f.log)
            self.assertIn('danke', f.log)
            self.assertFalse(os.path.exists(os.path.join(self.ordner, '1.pdf')))

    def test_nur_ein_ja_braucht_die_unterschrift(self):
        b = [self.KONTAKT, self.frage('email'), self.frage('sms')]
        self.assertEqual(padformular.antworten_start(b)['einw_email'], None)
        erg, f, _, a = self.lauf(['o:einw_email:1', 'Weiter', 'OK', 'Fertig'], b)
        self.assertEqual((erg, a['einw_email'], a['einw_sms']), ('bestaetigt', 1, None))
        self.assertNotIn('start', f.log)
        erg, f, z, a = self.lauf(['o:einw_email:0', 'Fertig', 'Weiter', 'Zurück', 'o:einw_sms:1', 'Weiter', 'OK'], b)
        self.assertEqual((erg, a['einw_email'], a['einw_sms']), ('unterschrieben', 0, 1))
        self.assertIn('stop', f.log)
        self.assertIn('Handy: 0170 1234567', z['text'])
        self.assertTrue(os.path.exists(os.path.join(self.ordner, '1.pdf')))
        erg, _, _, a = self.lauf(['o:einw_email:0', 'o:einw_email:0', 'Fertig'], b)      # abgewählt = bleibt offen
        self.assertEqual((erg, a['einw_email']), ('bestaetigt', None))
        erg, f, _, _ = self.lauf(['o:einw_email:0', 'Weiter', 'OK'], b, unterschrieben=False)
        self.assertEqual(erg, 'fehler')              # leeres Feld bestätigt nie

    def test_mit_allem_einverstanden(self):
        b = [self.KONTAKT, self.rechnung(), self.frage('email'), self.frage('sms'), self.frage('erinnerung')]
        start = padformular.antworten_start(b)
        self.passt(paddaten.zeichne(b, start)['knoepfe'])
        erg, _, _, a = self.lauf([paddaten.ALLES, 'Weiter', 'OK'], b)
        self.assertEqual((erg, a['einw_email'], a['einw_sms'], a['einw_erinnerung'], a['rechnung']), ('unterschrieben', 0, 0, 0, 0))
        erg, _, _, a = self.lauf(['o:einw_email:1', paddaten.ALLES, 'Weiter', 'OK'], b)      # ein „Nein“ bleibt, dann auch keine Rechnung per E-Mail
        self.assertEqual((erg, a['einw_email'], a['einw_sms'], a['rechnung']), ('unterschrieben', 1, 0, None))
        self.assertNotIn(paddaten.ALLES, paddaten.zeichne(b, start | {'einw_email': 0, 'einw_sms': 1, 'einw_erinnerung': 0})['knoepfe'])      # nichts mehr offen
        self.assertEqual(paddaten.einverstanden([self.KONTAKT, self.frage('sms')], {}), {})                     # eine Frage: Ja/Nein genügt
        pvs = {**self.frage('abrechnung'), 'id': paddaten.PVS_FRAGE}
        self.assertNotIn(paddaten.PVS_FRAGE, paddaten.einverstanden([*b, pvs], padformular.antworten_start([*b, pvs])))

    def test_angaben_aendern(self):
        weg = ['e:kontakt:telefon'] + ['k:zurueck'] * 20
        tasten = weg + ['k:' + z for z in '030123456'] + ['k:OK'] + ['k:zurueck'] * 20 + ['k:' + z for z in '01711112223'] + ['k:OK', 'Fertig']
        erg, _, _, a = self.lauf(tasten, [self.KONTAKT])
        self.assertEqual((erg, a['kontakt']), ('bestaetigt', {'telefon': '01711112223', 'email': 'eva@example.org'}))
        _, _, _, a = self.lauf(weg + ['k:OK', 'Fertig'], [self.KONTAKT])
        self.assertEqual(a['kontakt']['telefon'], '0170 1234567')       # leer = wieder die bisherige

    def test_rechnungen(self):
        ohne = {**self.KONTAKT, 'werte': {'telefon': '', 'email': ''}}
        erg, _, _, _ = self.lauf(['o:rechnung:0', 'Fertig'], [ohne, self.rechnung()])
        self.assertEqual(erg, 'fehler')              # „Per E-Mail“ ohne Adresse: Seite bleibt stehen
        erg, _, _, a = self.lauf(['o:rechnung:0', 'Fertig', 'o:rechnung:2', 'Fertig'], [ohne, self.rechnung()])
        self.assertEqual((erg, a['rechnung']), ('bestaetigt', 2))
        erg, _, _, a = self.lauf(['o:rechnung:2', 'o:rechnung:2', 'Fertig'], [self.KONTAKT, self.rechnung(vorwahl=0)])
        self.assertEqual((erg, a['rechnung']), ('bestaetigt', 0))       # abgewählt = wieder der gespeicherte
        b = [self.KONTAKT, self.rechnung(vorwahl=0), self.frage('email')]
        self.assertEqual(paddaten.rechnung_hinweis(b, {**padformular.antworten_start(b), 'einw_email': 1}), ('Trotz Nein?', False))

    def test_abbruch_und_ferne(self):
        erg, f, z, _ = self.lauf(['Abbrechen'], [self.KONTAKT])
        self.assertEqual((erg, z['status']), ('zurueck', 'abgebrochen'))
        self.assertIn('raeumen', f.log)
        self.assertEqual(self.lauf([], [self.KONTAKT])[2]['status'], 'fehler')
        self.c.execute("ALTER TABLE vorgaenge ADD COLUMN fern TEXT NOT NULL DEFAULT 'Fertig'")
        self.assertEqual(self.lauf(['(nichts)', '(nichts)'], [self.KONTAKT])[2]['status'], 'fehler')     # der PC bestätigt nie

        class Weg(Fake):
            def ereignis(s, t):                      # am PC abgebrochen: Vorgang gelöscht
                self.c.execute('DELETE FROM vorgaenge')
                return None
        self.c.execute("UPDATE vorgaenge SET status='am_pad'")
        f = Weg([])
        self.assertEqual(padauftrag.ablauf(self.c, self.c.execute('SELECT * FROM vorgaenge').fetchone(), f, self.ordner), 'abgebrochen')
        self.assertIn('raeumen', f.log)

    def test_verrechnungsstelle(self):
        absatz = 'Erfundener Absatz der Verrechnungsstelle Beispiel mit *Sternen* und einigen Wörtern dazu.'
        text = 'Einwilligung\n\n' + '\n\n'.join(f'{i}. {absatz}' for i in range(20)) + '\n\nLetzter Satz.'
        b = [self.KONTAKT, self.frage('email'), {'id': 'pvs', 'typ': 'text', 'woertlich': True, 'text': text},
             {'id': 'einw_abrechnung', 'typ': 'einzel', 'frage': 'Ich willige in die Abrechnung ein. ' * 5, 'optionen': ['Ja', 'Nein'], 'pflicht': False}]
        seiten = paddaten.pvs_seiten(b)
        self.assertGreater(len(seiten), 2)
        self.assertEqual(' '.join(' '.join(z) for z in seiten).split(), text.split())     # nichts fehlt
        start = padformular.antworten_start(b)
        self.assertEqual((start['einw_abrechnung'], paddaten.hauptknopf(b, start)), (None, ('Weiter', 'Weiter')))
        self.assertNotIn('o:einw_abrechnung:0', paddaten.zeichne(b, start)['knoepfe'])     # nie ohne den Text davor
        breit = paddaten.RECHTS - padseiten.RAND
        self.assertTrue(all(padseiten.schrift(paddaten.PVS_SCHRIFT).getlength(z) <= breit for s in seiten for z in s))
        lang = 'Mehr: https://www.beispiel.example.org/' + 'einwilligung-' * 15 + 'ende'      # überlange Adresse bleibt lesbar, kein Zeichen fehlt
        teile = padseiten.umbrechen(lang, padseiten.schrift(paddaten.PVS_SCHRIFT), breit)
        self.assertTrue(len(teile) > 2 and all(padseiten.schrift(paddaten.PVS_SCHRIFT).getlength(z) <= breit for z in teile))
        self.assertEqual(''.join(teile).replace(' ', ''), lang.replace(' ', ''))
        lesen = ['Weiter'] * (len(seiten) + 1)
        # Ja: Unterschrift nötig, sie nennt, wofür sie gilt; der Nachweis enthält Text, Antwort und Zweck
        erg, f, z, a = self.lauf([*lesen, 'o:einw_abrechnung:0', 'Weiter', 'Zurück', 'Weiter', 'OK'], b)
        self.assertEqual((erg, a['einw_abrechnung']), ('unterschrieben', 0))
        for teil in (text, 'Ja', 'Die Unterschrift gilt für: Abrechnung über die PVS.'):
            self.assertIn(teil, z['text'])
        self.assertTrue(os.path.exists(os.path.join(self.ordner, '1.pdf')))
        # Nein oder keine Antwort: ohne Unterschrift; Überspringen verwirft eine Antwort und geht vom Text direkt ans Ende
        erg, f, _, a = self.lauf([*lesen, 'o:einw_abrechnung:1', 'Fertig'], b)
        self.assertEqual((erg, a['einw_abrechnung'], 'start' in f.log), ('bestaetigt', 1, False))
        self.assertEqual(self.lauf([*lesen, 'Fertig'], b)[0], 'bestaetigt')
        erg, f, z, a = self.lauf(['Weiter', 'Überspringen'], b)
        self.assertEqual((erg, a.get('einw_abrechnung')), ('bestaetigt', None))
        self.assertNotIn('Absatz', z['text'])
        # Zurück aus dem Text zu den Angaben; mit einem anderen „Ja“ führt Überspringen zur Unterschrift, die nur dafür gilt
        erg, _, z, a = self.lauf(['Weiter', 'Zurück', 'o:einw_email:0', 'Weiter', 'Überspringen', 'OK'], b)
        self.assertEqual(erg, 'unterschrieben')
        self.assertIn('Die Unterschrift gilt für: E-Mail.', z['text'])
        self.assertNotIn('Absatz', z['text'])
        for nr in range(len(seiten) + 1):
            k = list(paddaten.zeichne_pvs(b, start, nr)['knoepfe'].items())
            for i, (n, r) in enumerate(k):
                self.assertTrue(r[0] >= 0 and r[0] + r[2] <= padseiten.BREITE and r[1] + r[3] <= padseiten.HOEHE, n)
                for m, q in k[i + 1:]:
                    self.assertTrue(r[0] + r[2] <= q[0] or q[0] + q[2] <= r[0] or r[1] + r[3] <= q[1] or q[1] + q[3] <= r[1], f'{n} über {m}')

    def test_versicherung(self):
        vers = {'id': 'versicherung', 'typ': 'einzel', 'frage': 'Wie sind Sie versichert?', 'optionen': ['Gesetzlich', 'Privat'], 'pflicht': False}
        text = [{'id': 'pvs', 'typ': 'text', 'woertlich': True, 'text': 'Einwilligung\n\nErfundener Absatz.'},
                {'id': 'einw_abrechnung', 'typ': 'einzel', 'frage': 'Ich willige ein.', 'optionen': ['Ja', 'Nein'], 'pflicht': False}]
        b = [self.KONTAKT, vers, self.rechnung(), self.frage('email'), *text]
        start = padformular.antworten_start(b)
        self.assertIn('o:versicherung:1', paddaten.zeichne(b, start)['knoepfe'])
        self.assertNotIn('o:rechnung:0', paddaten.zeichne(b, start)['knoepfe'])      # erst nach „Privat“, auf einer eigenen Seite
        # Gesetzlich oder keine Antwort: weder Rechnungsweg noch Verrechnungsstelle
        for tasten, wahl in ((['o:versicherung:0', 'Fertig'], 0), (['Fertig'], None)):
            erg, _, z, a = self.lauf(tasten, b)
            self.assertEqual((erg, a['versicherung'], a['rechnung']), ('bestaetigt', wahl, None))
            self.assertNotIn('Rechnungen', z['text'])
            self.assertNotIn('Absatz', z['text'])
        # Privat: Rechnungen, Text, Frage, Unterschrift
        erg, _, z, a = self.lauf(['o:versicherung:1', 'Weiter', 'o:rechnung:1', 'Weiter', 'Weiter', 'o:einw_abrechnung:0', 'Weiter', 'OK'], b)
        self.assertEqual((erg, a['versicherung'], a['rechnung'], a['einw_abrechnung']), ('unterschrieben', 1, 1, 0))
        self.assertIn('Per Post', z['text'])
        # Zurück bis zum Anfang und doch gesetzlich: die Antworten von dort zählen nicht mehr
        erg, _, _, a = self.lauf(['o:versicherung:1', 'Weiter', 'o:rechnung:1', 'Weiter', 'Weiter', 'o:einw_abrechnung:0', 'Zurück', 'Zurück', 'Zurück', 'o:versicherung:0', 'Fertig'], b)
        self.assertEqual((erg, a['rechnung'], a['einw_abrechnung']), ('bestaetigt', None, None))
        # Ohne Text der Verrechnungsstelle endet es auf der Seite „Rechnungen“; „Per E-Mail“ ohne Adresse bleibt stehen
        ohne = {**self.KONTAKT, 'werte': {'telefon': '', 'email': ''}}
        self.assertEqual(self.lauf(['o:versicherung:1', 'Weiter', 'Fertig'], [ohne, vers, self.rechnung()])[0], 'bestaetigt')
        self.assertEqual(self.lauf(['o:versicherung:1', 'Weiter', 'o:rechnung:0', 'Fertig'], [ohne, vers, self.rechnung()])[0], 'fehler')
        self.passt(paddaten.zeichne_rechnung(b, start)['knoepfe'])

    def passt(self, knoepfe):
        k = list(knoepfe.items())
        for i, (n, r) in enumerate(k):
            self.assertTrue(r[0] >= 0 and r[1] >= 0 and r[0] + r[2] <= padseiten.BREITE and r[1] + r[3] <= padseiten.HOEHE, n)
            for m, q in k[i + 1:]:
                self.assertTrue(r[0] + r[2] <= q[0] or q[0] + q[2] <= r[0] or r[1] + r[3] <= q[1] or q[1] + q[3] <= r[1], f'{n} über {m}')

    def test_volle_seite_passt(self):
        lang = 'Dürfen wir Ihnen Unterlagen und Rechnungen per E-Mail schicken, wenn Sie es wünschen? (verschlüsselt)'
        b = [self.KONTAKT, self.rechnung()] + [{**self.frage(x), 'frage': lang} for x in ('email', 'sms', 'erinnerung')] + [{'id': 'hinweis', 'typ': 'text', 'text': lang}]
        k = list(paddaten.zeichne(b, padformular.antworten_start(b))['knoepfe'].items())
        for i, (n, r) in enumerate(k):
            self.assertTrue(r[0] >= 0 and r[1] >= 0 and r[0] + r[2] <= padseiten.BREITE and r[1] + r[3] <= padseiten.HOEHE, n)
            for m, q in k[i + 1:]:
                self.assertTrue(r[0] + r[2] <= q[0] or q[0] + q[2] <= r[0] or r[1] + r[3] <= q[1] or q[1] + q[3] <= r[1], f'{n} über {m}')


class AblaufTest(unittest.TestCase):
    def setUp(self):
        self.c = sqlite3.connect(':memory:')
        self.c.row_factory = sqlite3.Row
        self.c.executescript(SCHEMA)
        self.c.execute("INSERT INTO pads (id, name, adresse) VALUES (1, 'Pad Empfang', '192.0.2.10')")
        self.c.execute("INSERT INTO vorgaenge (id, titel, text, patient, status, pad_id) VALUES (1, 'IGeL-Vertrag', 'Text für Max Mustermann.', 'Max Mustermann', 'am_pad', 1)")
        self.c.commit()
        self.wurzel = tempfile.mkdtemp(prefix='sg-pad-')
        self.addCleanup(shutil.rmtree, self.wurzel, True)
        self.ordner = os.path.join(self.wurzel, 'unterschriften')   # Vorschau landet daneben in <wurzel>/vorschau
        os.makedirs(self.ordner)

    def lauf(self, tasten, **kw):
        v = self.c.execute('SELECT * FROM vorgaenge WHERE id=1').fetchone()
        f = Fake(tasten, **kw)
        return padauftrag.ablauf(self.c, v, f, self.ordner), f

    def status(self):
        return tuple(self.c.execute('SELECT status, meldung FROM vorgaenge WHERE id=1').fetchone())

    def test_unterschrieben(self):
        erg, f = self.lauf(['Weiter', 'OK'])
        self.assertEqual(erg, 'unterschrieben')
        self.assertEqual(self.status(), ('unterschrieben', ''))
        self.assertIn('danke', f.log)
        self.assertGreater(self.c.execute('SELECT unterschrieben FROM vorgaenge WHERE id=1').fetchone()[0], 0)

    def test_blaettern_vom_pc(self):
        """Die Praxis blättert vom PC aus (vorgaenge.fern): „Weiter“ wirkt wie die Taste am Pad; „OK“ nimmt das Pad nie von dort an."""
        self.c.execute("ALTER TABLE vorgaenge ADD COLUMN fern TEXT NOT NULL DEFAULT ''")
        self.c.execute("UPDATE vorgaenge SET fern='Weiter' WHERE id=1")
        self.c.commit()
        erg, f = self.lauf(['(nichts)', 'OK'])          # erste Runde ohne Taste am Pad: der Wunsch vom PC blättert zur Unterschrift
        self.assertEqual(erg, 'unterschrieben')
        self.assertEqual(self.c.execute('SELECT fern FROM vorgaenge WHERE id=1').fetchone()[0], '')
        self.c.execute("UPDATE vorgaenge SET status='am_pad', fern='OK' WHERE id=1")
        self.c.commit()
        erg, f = self.lauf(['(nichts)', '(nichts)'])
        self.assertEqual(erg, 'fehler')                 # nur noch „Verbindung getrennt“ des Ersatz-Pads
        self.assertNotIn('ok', f.log)
        self.assertEqual(self.c.execute('SELECT fern FROM vorgaenge WHERE id=1').fetchone()[0], '')
        self.assertIsNone(padauftrag.fern_taste(self.c, 1, {1: 'k:OK'}))

    def test_pdf_nach_der_unterschrift(self):
        erg, _ = self.lauf(['Weiter', 'OK'])
        self.assertEqual(erg, 'unterschrieben')
        with open(os.path.join(self.ordner, '1.pdf'), 'rb') as fh:
            self.assertTrue(fh.read().startswith(b'%PDF-1.4'))
        self.assertEqual(os.stat(os.path.join(self.ordner, '1.pdf')).st_mode & 0o777, 0o600)

    def test_zweite_unterschrift(self):
        # Vorlage mit zweiter Unterschrift (Ärztin/Arzt): nach dem OK des Patienten ein zweites Feld ohne „Zurück“; beide Bilder ins PDF.
        from PIL import Image

        class MitBild(Fake):
            def bestaetigen(self, ausgabe, vid):
                self.log.append(f'ok:{vid}')
                Image.new('L', (40, 20), 0).save(os.path.join(ausgabe, f'{vid}.png'))
                return True
        self.c.execute("ALTER TABLE vorgaenge ADD COLUMN zweite TEXT DEFAULT ''")
        self.c.execute("UPDATE vorgaenge SET zweite='Ärztin/Arzt' WHERE id=1")
        self.c.commit()
        v = self.c.execute('SELECT * FROM vorgaenge WHERE id=1').fetchone()
        f = MitBild(['Weiter', 'OK', 'Löschen', 'OK'])
        erg = padauftrag.ablauf(self.c, v, f, self.ordner)
        self.assertEqual(erg, 'unterschrieben')
        self.assertEqual([x for x in f.log if x.startswith('ok')], ['ok:1', 'ok:1-2'])
        self.assertNotIn('Zurück', f.ids, 'zweite Unterschrift ohne „Zurück“')
        with open(os.path.join(self.ordner, '1.pdf'), 'rb') as fh:
            pdf = fh.read()
        self.assertIn(b'/Im2', pdf)
        import re
        import zlib
        inhalt = b''.join(zlib.decompress(m) for m in re.findall(rb'/FlateDecode /Length \d+ >>\nstream\n(.*?)\nendstream', pdf, re.S) if len(m) > 40)
        self.assertIn(b'Zweite Unterschrift', inhalt)

    def test_zweite_unterschrift_abgebrochen(self):
        self.c.execute("ALTER TABLE vorgaenge ADD COLUMN zweite TEXT DEFAULT ''")
        self.c.execute("UPDATE vorgaenge SET zweite='Ärztin/Arzt' WHERE id=1")
        self.c.commit()
        erg, _ = self.lauf(['Weiter', 'OK', 'Abbrechen'])
        self.assertEqual(erg, 'zurueck')
        self.assertEqual(self.status()[0], 'wartet')
        self.assertIn('zweite Unterschrift', self.status()[1])

    def test_bedienwoerter_in_der_sprache_der_vorlage(self):
        import padseiten
        import padtexte
        padtexte.SPRACHE = 'tr'
        try:
            self.assertEqual(padtexte.t('Weiter'), 'İleri')
            self.assertEqual(padtexte.t('Seite {a} von {b}', a=1, b=2), 'Sayfa 1 / 2')
            self.assertEqual(padtexte.t('Unbekannt'), 'Unbekannt')
            s = padseiten.unterschriftsseite('Rıza formu', 'Max Mustermann')
            self.assertIn('OK', s['knoepfe'], 'Tastflächen behalten ihre Namen, nur die Beschriftung wechselt')
        finally:
            padtexte.SPRACHE = 'de'
        self.c.execute("ALTER TABLE vorgaenge ADD COLUMN sprache TEXT DEFAULT 'de'")
        self.c.execute("UPDATE vorgaenge SET sprache='pl' WHERE id=1")
        self.c.commit()
        erg, _ = self.lauf(['Weiter', 'OK'])
        self.assertEqual(erg, 'unterschrieben')
        self.assertEqual(padtexte.SPRACHE, 'de', 'nach dem Vorgang wieder Deutsch')

    def test_vorschau_waehrend_des_vorgangs(self):
        gesehen = []
        ordner = self.ordner
        vorschau = os.path.join(self.wurzel, 'vorschau')

        class Schauen(Fake):
            def ereignis(self, t):
                import json
                with open(os.path.join(vorschau, '1.json')) as fh:
                    gesehen.append(json.load(fh))
                self.stift = {'n': 12}
                return super().ereignis(t)
        v = self.c.execute('SELECT * FROM vorgaenge WHERE id=1').fetchone()
        erg = padauftrag.ablauf(self.c, v, Schauen(['Weiter', 'OK']), ordner)
        self.assertEqual(erg, 'unterschrieben')
        self.assertEqual((gesehen[0]['seite'], gesehen[0]['art']), (1, 'text'))
        self.assertEqual((gesehen[1]['seite'], gesehen[1]['art'], gesehen[1]['seiten']), (2, 'unterschrift', 2))
        self.assertEqual(gesehen[1]['punkte'], 0)
        self.assertEqual(os.listdir(vorschau), [], 'Vorschau nach dem Vorgang gelöscht')
        with open(os.path.join(self.ordner, '1.pdf'), 'rb') as fh:
            self.assertTrue(fh.read().startswith(b'%PDF'))

    @unittest.skipUnless(shutil.which('php'), 'php fehlt')
    def test_seite_liest_die_vorschau(self):
        wurzel = os.path.dirname(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))))
        daten, ram = os.path.join(self.wurzel, 'signatur'), os.path.join(self.wurzel, 'ram', 'signatur')
        for o in (daten, ram):
            os.makedirs(os.path.join(o, 'vorschau'))

        def hole(rechte='vorgaenge'):
            code = (f"$_SERVER = ['REQUEST_URI' => '/signatur/pad-vorschau/5.json', 'REQUEST_METHOD' => 'GET', 'PRAXISHERZ_PFAD' => '/signatur', 'PRAXISHERZ_BENUTZER' => 'anna', "
                    f"'PRAXISHERZ_ROLLE' => 'mitarbeiter', 'PRAXISHERZ_RECHTE' => '{rechte}'] + $_SERVER; require 'modules/signatur/public/index.php';")
            return subprocess.run(['php', '-r', code], cwd=wurzel, capture_output=True, text=True, timeout=60,
                                  env={**os.environ, 'PRAXISHERZ_DATEN': daten, 'PRAXISHERZ_FLUECHTIG': os.path.dirname(ram),
                                       'PRAXISHERZ_SUITE_HILFE': os.path.join(wurzel, 'core/php/modul/Praxisherz.php')}).stdout
        self.assertEqual(hole(), '')
        for o, text in ((daten, 'platte'), (ram, 'ram')):
            with open(os.path.join(o, 'vorschau', '5.json'), 'w') as fh:
                fh.write(text)
            self.assertEqual(hole(), text, 'zuerst der Arbeitsspeicher, sonst der Datenordner')
        self.assertNotIn('ram', hole(''), 'nur mit dem Recht auf Vorgänge')

    def test_vorschau_im_arbeitsspeicher(self):
        ram = os.path.join(self.wurzel, 'ram', os.path.basename(self.wurzel))
        os.makedirs(ram)
        platte, im_ram = os.path.join(self.wurzel, 'vorschau'), os.path.join(ram, 'vorschau')
        da = []

        class Schauen(Fake):
            def ereignis(self, t):
                da.append(sorted(os.listdir(im_ram)))
                return super().ereignis(t)
        with mock.patch.dict(os.environ, {'PRAXISHERZ_FLUECHTIG': os.path.dirname(ram)}):
            v = self.c.execute('SELECT * FROM vorgaenge WHERE id=1').fetchone()
            self.assertEqual(padauftrag.ablauf(self.c, v, Schauen(['Weiter', 'OK']), self.ordner), 'unterschrieben')
            self.assertEqual(da[0], ['1.json', '1.png'])
            self.assertEqual((os.listdir(im_ram), os.path.exists(platte)), ([], False), 'nach dem Vorgang gelöscht, nie auf der Platte')
            self.assertTrue(os.path.isfile(os.path.join(self.ordner, '1.pdf')), 'das unterschriebene Dokument liegt weiter im Datenordner')
            # Obergrenze: Ein zu großes Bild geht auf die Platte, und im Arbeitsspeicher bleibt kein älteres liegen
            s = padauftrag.Vorschau(self.wurzel, 7)
            s._schreiben('7.png', b'alt')
            s._schreiben('7.png', b'x' * (s.BILD_MAX + 1))
            self.assertEqual((os.listdir(im_ram), os.listdir(platte)), ([], ['7.png']))
            # Reste nach einem Absturz: der Dienst räumt beim Start beide Ordner
            s._schreiben('7.json', b'{}')
            padauftrag.vorschau_leeren(self.wurzel)
            self.assertEqual((os.listdir(im_ram), os.listdir(platte)), ([], []))
            self.assertTrue(os.path.isfile(os.path.join(self.ordner, '1.pdf')))

    def test_zurueck_loeschen_und_leere_bestaetigung(self):
        erg, f = self.lauf(['Weiter', 'Zurück', 'Weiter', 'Löschen', 'OK'], unterschrieben=False)
        # ohne Unterschrift bleibt OK wirkungslos, am Ende trennt das Testgerät: Fehler, aber nie „unterschrieben“
        self.assertEqual(erg, 'fehler')
        self.assertEqual(self.status()[0], 'fehler')
        self.assertIn('stop', f.log)
        self.assertIn('neu', f.log)

    def test_ohne_unterschrift_meldung_an_der_liste(self):
        class Ohne(Fake):
            hinweis = 'Keine Unterschriftsdaten (Rückgabe -5, Größe 0): Testfehler'
        v = self.c.execute('SELECT * FROM vorgaenge WHERE id=1').fetchone()
        padauftrag.ablauf(self.c, v, Ohne(['Weiter', 'OK'], unterschrieben=False), self.ordner)
        # danach trennt das Testgerät (Fehler); die Meldung wurde vorher gesetzt, dann vom Fehler überschrieben
        self.assertEqual(self.status()[0], 'fehler')

    def test_abbrechen_am_pad(self):
        erg, f = self.lauf(['Abbrechen'])
        self.assertEqual(erg, 'zurueck')
        self.assertEqual(self.status(), ('wartet', 'Am Pad abgebrochen.'))
        self.assertIn('raeumen', f.log)

    def test_abbruch_von_der_seite_gewinnt(self):
        self.c.execute("UPDATE vorgaenge SET status='abgebrochen' WHERE id=1")
        self.c.commit()
        erg, f = self.lauf(['Weiter', 'OK'])
        self.assertEqual(erg, 'abgebrochen')
        self.assertEqual(self.status()[0], 'abgebrochen')

    def test_zeit_abgelaufen(self):
        v = self.c.execute('SELECT * FROM vorgaenge WHERE id=1').fetchone()
        t = [0.0]
        def uhr():
            t[0] += 400
            return t[0]
        class Still(Fake):
            def ereignis(self, w): return None
        erg = padauftrag.ablauf(self.c, v, Still([]), self.ordner, jetzt=uhr, leerlauf=600)
        self.assertEqual(erg, 'zurueck')
        self.assertIn('Zeit abgelaufen', self.status()[1])


class DienstTest(unittest.TestCase):
    def setUp(self):
        paddienst.LAUFEND.clear()
        self.c = sqlite3.connect(':memory:')
        self.c.row_factory = sqlite3.Row
        self.c.executescript(SCHEMA)
        self.c.execute("INSERT INTO pads (id, name, adresse) VALUES (1, 'A', '192.0.2.10'), (2, 'B', '192.0.2.11')")
        for i, (st, pad) in enumerate([('am_pad', 1), ('am_pad', 1), ('am_pad', 2), ('wartet', 2)], 1):
            self.c.execute("INSERT INTO vorgaenge (id, titel, text, patient, status, pad_id, erstellt) VALUES (?, 't', 'x', 'p', ?, ?, ?)", (i, st, pad, i))
        self.c.commit()

    def test_ein_prozess_je_pad(self):
        gestartet = []
        class P:
            returncode = None
            def poll(self): return None
        paddienst.einmal(self.c, lambda vid: (gestartet.append(vid), P())[1])
        self.assertEqual(sorted(gestartet), [1, 3])  # ältester je Pad
        paddienst.einmal(self.c, lambda vid: (gestartet.append(vid), P())[1])
        self.assertEqual(sorted(gestartet), [1, 3])  # läuft noch: nichts Neues

    def test_uebergaben_aufraeumen(self):
        """Nicht eingelöste Übergaben an die Kasse verfallen nach kurzer Frist, auch ohne Seitenaufruf."""
        with tempfile.TemporaryDirectory() as d:
            jetzt = time.time()
            namen = {'a' * 32 + '.json': 500, 'b' * 32 + '.json': 10, '.' + 'c' * 32 + '.tmp': 500, 'anderes.txt': 500, 'd' * 32 + '.json': -500}
            for name, alter in namen.items():
                pfad = os.path.join(d, name)
                with open(pfad, 'w') as f:
                    f.write('{}')
                os.utime(pfad, (jetzt - alter, jetzt - alter))
            paddienst.UEBERGABE['zuletzt'] = 0.0
            self.assertEqual(paddienst.uebergaben_aufraeumen(d, jetzt, takt=0), 3)
            self.assertEqual(sorted(os.listdir(d)), ['anderes.txt', 'b' * 32 + '.json'])
            self.assertEqual(paddienst.uebergaben_aufraeumen(d, jetzt + 1000, takt=3600), 0)  # Takt: nicht bei jedem Durchlauf
            self.assertEqual(paddienst.uebergaben_aufraeumen(os.path.join(d, 'fehlt'), jetzt, takt=0), 0)

    def test_absturz_setzt_fehler(self):
        class P:
            returncode = 1
            def poll(self): return 1
        paddienst.LAUFEND[1] = (P(), 1)
        paddienst.einmal(self.c, lambda vid: type('Q', (), {'poll': lambda s: None, 'returncode': None})())
        self.assertEqual(self.c.execute('SELECT status FROM vorgaenge WHERE id=1').fetchone()[0], 'fehler')

    def test_start_setzt_zurueck(self):
        paddienst.beim_start(self.c)
        self.assertEqual(self.c.execute("SELECT COUNT(*) FROM vorgaenge WHERE status='am_pad'").fetchone()[0], 0)


class SeitenTest(unittest.TestCase):
    def test_seiten_und_knoepfe(self):
        s = padseiten.textseiten('IGeL-Vertrag', 'Wort ' * 2000)
        self.assertGreater(len(s), 1)
        self.assertEqual(list(s[0]['knoepfe']), ['Abbrechen', 'Weiter'])
        self.assertEqual(list(s[1]['knoepfe']), ['Abbrechen', 'Zurück', 'Weiter'])
        u = padseiten.unterschriftsseite('t', 'Max Mustermann')
        for r in [*u['knoepfe'].values(), u['feld']]:
            self.assertTrue(0 <= r[0] and r[0] + r[2] <= padseiten.BREITE and 0 <= r[1] and r[1] + r[3] <= padseiten.HOEHE)
        self.assertEqual(s[0]['bild'].size, (padseiten.BREITE, padseiten.HOEHE))

    def test_leerer_text(self):
        self.assertEqual(len(padseiten.textseiten('t', '')), 1)


if __name__ == '__main__':
    unittest.main()


SCHEMA_FORMULAR = """
CREATE TABLE pads (id INTEGER PRIMARY KEY, name TEXT, arbeitsplatz TEXT DEFAULT '', adresse TEXT, port INTEGER DEFAULT 1002, aktiv INTEGER DEFAULT 1);
CREATE TABLE vorgaenge (id INTEGER PRIMARY KEY, titel TEXT, text TEXT, patient TEXT, status TEXT DEFAULT 'wartet', erstellt INTEGER DEFAULT 0,
  unterschrieben INTEGER DEFAULT 0, meldung TEXT DEFAULT '', pad_id INTEGER DEFAULT 0, bloecke TEXT DEFAULT '', antworten TEXT DEFAULT '',
  patient_id TEXT DEFAULT '', kontext TEXT DEFAULT '', kontakt_alt TEXT DEFAULT '', kontakt_neu TEXT DEFAULT '', kontakt_status TEXT DEFAULT '',
  geburtsdatum TEXT DEFAULT '', praxis TEXT DEFAULT '', akte TEXT DEFAULT '', kuerzel TEXT DEFAULT '');
"""
BLOECKE = [
    {'id': 't1', 'typ': 'text', 'text': '# Datenschutz\nIch willige **ausdrücklich** ein, *bitte* lesen.\n- Behandlung'},
    {'id': 'p1', 'typ': 'patientendaten', 'felder': ['email', 'telefon'], 'aenderbar': True, 'werte': {'email': 'alt@example.org', 'telefon': '030 1'}},
    {'id': 'a1', 'typ': 'ankreuz', 'text': 'Ich bin einverstanden', 'pflicht': True, 'akte': 'Einwilligung: {{antwort}}'},
    {'id': 'e1', 'typ': 'einzel', 'frage': 'Befund?', 'optionen': ['Post', 'E-Mail'], 'pflicht': True, 'akte': 'Befund per {{antwort}}'},
    {'id': 'm1', 'typ': 'mehrfach', 'frage': 'Wer darf Auskunft erhalten?', 'optionen': ['Hausarzt', 'Facharzt', 'Angehörige']},
    {'id': 's1', 'typ': 'seite'},
    {'id': 'l1', 'typ': 'liste', 'eintraege': ['eins', 'zwei'], 'nummeriert': True},
]


class FormularTest(unittest.TestCase):
    """Bausteine am Pad (Editor C): Antippen, Pflichtfelder, Tastatur, Antworten, Text mit Antworten, Kontaktdaten für T2med."""

    def setUp(self):
        import json
        self.c = sqlite3.connect(':memory:')
        self.c.row_factory = sqlite3.Row
        self.c.executescript(SCHEMA_FORMULAR)
        self.c.execute("INSERT INTO pads (id, name, adresse) VALUES (1, 'Pad Empfang', '192.0.2.10')")
        self.c.execute("INSERT INTO vorgaenge (id, titel, text, patient, status, pad_id, bloecke, patient_id, kontext) VALUES (1, 'Datenschutz', 'x', 'Max Mustermann', 'am_pad', 1, ?, 'p-1', 'k-1')",
                       (json.dumps(BLOECKE),))
        self.c.commit()
        self.wurzel = tempfile.mkdtemp(prefix='sg-form-')
        self.addCleanup(shutil.rmtree, self.wurzel, True)
        self.ordner = os.path.join(self.wurzel, 'unterschriften')
        os.makedirs(self.ordner)

    def lauf(self, tasten):
        v = self.c.execute('SELECT * FROM vorgaenge WHERE id=1').fetchone()
        f = Fake(tasten)
        return padauftrag.ablauf(self.c, v, f, self.ordner), f

    def test_vorbelegte_moeglichkeit(self):
        bl = [{'id': 'rg', 'typ': 'einzel', 'frage': 'Rechnung?', 'optionen': ['Brief', 'E-Mail mit SMS', 'E-Mail mit Geburtsdatum'], 'vorwahl': 1, 'pflicht': True},
              {'id': 'x', 'typ': 'einzel', 'frage': 'X', 'optionen': ['a', 'b'], 'vorwahl': 9}, {'id': 'y', 'typ': 'einzel', 'frage': 'Y', 'optionen': ['a', 'b'], 'vorwahl': True}]
        import padformular
        a = padformular.antworten_start(bl)
        self.assertEqual(a, {'rg': 1, 'x': None, 'y': None})
        self.assertEqual(padformular.fehlend(bl, a), [])
        padformular.antippen(bl, a, 'o:rg:2')
        self.assertEqual(a['rg'], 2)

    def test_seiten_und_tastflaechen(self):
        import padformular
        s = padformular.seiten(BLOECKE)
        self.assertEqual(len(s), 3, 'Platz reicht für zwei Seiten, der Seitenumbruch erzwingt eine dritte')
        self.assertEqual({e.get('art') for e in s[-1]}, {'zeile'}, 'nach dem Seitenumbruch nur die Aufzählung')
        alle = {}
        for i, seite in enumerate(s):
            z = padformular.zeichne_seite('Datenschutz', seite, i, len(s), padformular.antworten_start(BLOECKE))
            self.assertEqual(z['bild'].size, (1280, 800))
            self.assertLessEqual(len(z['knoepfe']), padformular.MAX_TASTEN)
            alle.update(z['knoepfe'])
        for n in ('a:a1', 'o:e1:0', 'o:e1:1', 'o:m1:2', 'e:p1:email', 'e:p1:telefon', 'Weiter', 'Abbrechen', 'Zurück'):
            self.assertIn(n, alle)
        t = padformular.zeichne_tastatur('email', 'max', 'abc')
        self.assertLessEqual(len(t['knoepfe']), padformular.MAX_TASTEN)
        self.assertIn('k:@', t['knoepfe'])
        self.assertEqual(padformular.laeufe('a **b** *c* __d__'), [('a ', ''), ('b', 'f'), (' ', ''), ('c', 'k'), (' ', ''), ('d', 'u')])

    def test_pflichtfelder_tastatur_und_antworten(self):
        import json
        # Weiter ohne Pflichtangaben → zurück auf Seite 1; dann ankreuzen, wählen, E-Mail ändern (Tastatur), weiter, unterschreiben.
        # Seite 1: Text, Patientendaten, Ankreuzfeld; Seite 2: Einzel- und Mehrfachauswahl; Seite 3: Aufzählung.
        # Bis ans Ende ohne Pflichtangaben → zurück auf Seite 1 mit Hinweis; dann ausfüllen, E-Mail über die Tastatur ändern.
        tasten = ['Weiter', 'Weiter', 'Weiter', 'a:a1', 'e:p1:email'] + ['k:zurueck'] * len('alt@example.org')
        tasten += ['k:n', 'k:OK']                                    # „n“ ist keine E-Mail-Adresse: Hinweis, Tastatur bleibt
        tasten += ['k:e', 'k:u', 'k:@', 'k:x', 'k:ebene', 'k:.', 'k:ebene', 'k:d', 'k:e', 'k:OK']
        tasten += ['Weiter', 'o:e1:1', 'o:m1:0', 'o:m1:2', 'o:m1:0', 'Weiter', 'Weiter', 'OK']
        erg, f = self.lauf(tasten)
        self.assertEqual(erg, 'unterschrieben')
        v = self.c.execute('SELECT * FROM vorgaenge WHERE id=1').fetchone()
        a = json.loads(v['antworten'])
        self.assertIs(a['a1'], True)
        self.assertEqual(a['e1'], 1)
        self.assertEqual(a['m1'], [2])
        self.assertEqual(a['p1']['email'], 'neu@x.de')  # „n“ allein war ungültig (Hinweis), dann weitergeschrieben
        self.assertIn('[X] Ich bin einverstanden', v['text'])
        self.assertIn('( ) Post\n(X) E-Mail', v['text'])
        self.assertIn('[ ] Hausarzt', v['text'])
        self.assertIn('[X] Angehörige', v['text'])
        self.assertIn('E-Mail: neu@x.de (am Pad geändert)', v['text'])
        self.assertIn('Ich willige ausdrücklich ein, bitte lesen.', v['text'])
        self.assertEqual(json.loads(v['kontakt_neu']), {'telefon': '', 'email': 'neu@x.de'})
        self.assertEqual(v['kontakt_status'], 'offen')
        self.assertEqual(v['akte'], 'Einwilligung: ja\nBefund per E-Mail', 'Akteneintrag nur aus Bausteinen mit eigenem Text')
        self.assertTrue(os.path.isfile(os.path.join(self.ordner, '1.pdf')))

    def test_pflichtfeld_haelt_auf(self):
        erg, f = self.lauf(['Weiter', 'Weiter', 'Weiter', 'Weiter', 'OK'])
        self.assertEqual(erg, 'fehler', 'ohne Pflichtangaben gibt es keine Unterschriftsseite (Ersatz-Pad endet mit Trennung)')
        self.assertNotIn('start', f.log)
