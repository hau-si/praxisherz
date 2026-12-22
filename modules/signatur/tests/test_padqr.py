"""QR-Code eines Fragebogens am Pad (lib/padqr.py) und die Übergabe über den Austauschordner (paddienst.pads_melden, qr_einsammeln)."""
import json
import os
import shutil
import sqlite3
import sys
import tempfile
import time
import unittest

LIB = os.path.join(os.path.dirname(__file__), '..', 'lib')
sys.path.insert(0, LIB)
import padauftrag  # noqa: E402
import paddienst  # noqa: E402
import padqr  # noqa: E402
import padseiten  # noqa: E402

SCHEMA = """
CREATE TABLE pads (id INTEGER PRIMARY KEY, name TEXT, arbeitsplatz TEXT DEFAULT '', adresse TEXT, port INTEGER DEFAULT 1002, aktiv INTEGER DEFAULT 1);
CREATE TABLE vorgaenge (id INTEGER PRIMARY KEY, titel TEXT, text TEXT, patient TEXT, status TEXT DEFAULT 'wartet', erstellt INTEGER DEFAULT 0,
  unterschrieben INTEGER DEFAULT 0, meldung TEXT DEFAULT '', pad_id INTEGER DEFAULT 0);
"""
MATRIX = ['1' * 21] + ['1' + '0' * 19 + '1'] * 19 + ['1' * 21]


def auftrag(**neu):
    a = {'format': 'praxisherz-pad-qr', 'version': 1, 'praxis': 'Praxis Dr. med. Erika Beispiel', 'titel': 'Aufnahmebogen', 'host': 'fragebogen.example.org',
         'bis': int(time.time()) + 300, 'qr': MATRIX}
    a.update(neu)
    return a


class Geraet:
    def __init__(self, ereignisse):
        self.ereignisse, self.log, self.ids = list(ereignisse), [], {}

    def zeige(self, bild): self.log.append(('zeige', bild.size))
    def knoepfe(self, r):
        self.ids = {n: 7 for n in r}
        return self.ids
    def ereignis(self, t):
        return self.ereignisse.pop(0) if self.ereignisse else None
    def raeumen(self): self.log.append('raeumen')


class Basis(unittest.TestCase):
    def setUp(self):
        self.c = sqlite3.connect(':memory:')
        self.c.row_factory = sqlite3.Row
        self.c.executescript(SCHEMA)
        self.c.execute("INSERT INTO pads (id, name, adresse) VALUES (1, 'Empfang', '192.0.2.10'), (2, 'Labor', '192.0.2.11')")
        self.c.commit()
        self.t = tempfile.mkdtemp(prefix='sg-qr-')
        self.addCleanup(shutil.rmtree, self.t, True)


class Lesen(Basis):
    def schreiben(self, a):
        p = os.path.join(self.t, 'a.laeuft')
        with open(p, 'w', encoding='utf-8') as f:
            json.dump(a, f)
        return p

    def test_gueltig(self):
        a = padqr.lesen(self.schreiben(auftrag()))
        self.assertEqual((a['titel'], a['host'], len(a['qr'])), ('Aufnahmebogen', 'fragebogen.example.org', 21))

    def test_ungueltig(self):
        for falsch in (auftrag(format='x'), auftrag(bis=1), auftrag(qr=['1' * 21] * 20), auftrag(qr=['2' * 21] * 21), auftrag(qr='x')):
            with self.subTest(falsch=str(falsch)[:60]), self.assertRaises(padqr.Fehler):
                padqr.lesen(self.schreiben(falsch))
        self.assertEqual(padqr.lesen(self.schreiben(auftrag(host='evil.example.org/<script>')))['host'], '', 'Host nur mit erlaubten Zeichen')


class Ablauf(Basis):
    def test_fertig(self):
        g = Geraet([None, (padauftrag.EV_HOTSPOT, 7)])
        self.assertEqual(padqr.ablauf(self.c, 1, auftrag(), g), 'fertig')
        self.assertEqual(g.log[0], ('zeige', (padseiten.BREITE, padseiten.HOEHE)))
        self.assertEqual(g.log[-1], 'raeumen')

    def test_zeit_und_vorrang(self):
        uhr = iter([0, 0, 500])
        self.assertEqual(padqr.ablauf(self.c, 1, auftrag(), Geraet([]), jetzt=lambda: next(uhr)), 'zeit')
        self.c.execute("INSERT INTO vorgaenge (id, titel, text, patient, status, pad_id) VALUES (1, 't', 'x', 'p', 'am_pad', 1)")
        self.assertEqual(padqr.ablauf(self.c, 1, auftrag(), Geraet([])), 'vorrang', 'ein Vorgang der Signatur hat Vorrang')

    def test_vom_pad_nehmen(self):
        laeuft = os.path.join(self.t, '0123456789abcdef.laeuft')
        weg = padqr.weg_marke(laeuft)
        self.assertEqual(os.path.basename(weg), '0123456789abcdef.weg')
        open(weg, 'w').close()
        g = Geraet([])
        self.assertEqual(padqr.ablauf(self.c, 1, auftrag(), g, weg=weg), 'weggenommen')
        self.assertEqual(g.log[-1], 'raeumen')
        self.assertEqual(padqr.weg_marke('x.json'), '')

    def test_getrennt(self):
        self.assertEqual(padqr.ablauf(self.c, 2, auftrag(), Geraet([(padauftrag.EV_DISCONNECT, 0)])), 'getrennt')


class Dienst(Basis):
    def setUp(self):
        super().setUp()
        paddienst.LAUFEND.clear()
        paddienst.PADS_GEMELDET.update(inhalt=None, zeit=0.0)
        self.alt = paddienst.FRAGEBOGEN
        paddienst.FRAGEBOGEN = self.t
        self.addCleanup(setattr, paddienst, 'FRAGEBOGEN', self.alt)
        self.addCleanup(paddienst.LAUFEND.clear)

    def lies(self):
        with open(os.path.join(self.t, 'pads.json'), encoding='utf-8') as f:
            return json.load(f)

    def test_pads_melden(self):
        self.assertTrue(paddienst.pads_melden(self.c))
        self.assertEqual(self.lies()['pads'], ['Empfang', 'Labor'])
        self.assertFalse(paddienst.pads_melden(self.c), 'unverändert: nicht neu schreiben')
        self.c.execute('UPDATE pads SET aktiv=0 WHERE id=2')
        self.assertTrue(paddienst.pads_melden(self.c))
        self.assertEqual(self.lies()['pads'], ['Empfang'])
        paddienst.FRAGEBOGEN = os.path.join(self.t, 'fehlt')
        self.assertFalse(paddienst.pads_melden(self.c), 'ohne Austauschordner (Fragebogen nicht installiert) nichts tun')

    def test_datenschutz_abgleichen(self):
        """Gültigkeit und Widerrufe gehen ohne geöffnete Patientenkarte an den Fragebogen; gestartet wird nur, wenn etwas fehlt oder neu ist."""
        paddienst.DATENSCHUTZ.update(proc=None, zuletzt=-60.0, stand=None)
        self.addCleanup(paddienst.DATENSCHUTZ.update, proc=None, zuletzt=-60.0, stand=None)
        uhr, fertig = [0.0], [0]
        proc = type('P', (), {'poll': lambda s: fertig[0]})()

        def lauf():
            return paddienst.datenschutz_abgleichen(jetzt=lambda: uhr[0], starten=lambda: proc)
        eigene, andere = (os.path.join(self.t, f'datenschutz-{n}.json') for n in ('signatur', 'fragebogen'))
        self.assertTrue(lauf(), 'eigene Datei fehlt')
        self.assertFalse(lauf(), 'Abstand abwarten')
        uhr[0] = 61
        self.assertTrue(lauf(), 'fehlt immer noch')
        open(eigene, 'w').close()
        uhr[0] = 200
        self.assertFalse(lauf(), 'nichts Neues')
        open(andere, 'w').close()
        fertig[0] = None
        self.assertTrue(lauf(), 'der Fragebogen hat etwas gemeldet')
        os.utime(andere, (1, 1))
        self.assertFalse(lauf(), 'läuft noch: nicht doppelt')
        fertig[0] = 0
        self.assertTrue(lauf(), 'danach die nächste Meldung')
        self.assertFalse(lauf())
        paddienst.FRAGEBOGEN = os.path.join(self.t, 'fehlt')
        uhr[0] = 999
        self.assertFalse(lauf(), 'ohne Fragebogen nichts')

    def test_einsammeln(self):
        ordner = os.path.join(self.t, 'pad-qr')
        os.makedirs(ordner)
        with open(os.path.join(ordner, '0123456789abcdef.json'), 'w') as f:
            json.dump(auftrag(), f)
        with open(os.path.join(ordner, 'fremd.txt'), 'w') as f:
            f.write('x')
        # Pad 1 ist mit einem Vorgang belegt: der QR-Code geht auf Pad 2.
        self.c.execute("INSERT INTO vorgaenge (id, titel, text, patient, status, pad_id) VALUES (1, 't', 'x', 'p', 'am_pad', 1)")
        gestartet = []

        class P:
            def poll(self): return None
        self.assertEqual(paddienst.qr_einsammeln(self.c, lambda pid, pfad: (gestartet.append((pid, os.path.basename(pfad))), P())[1]), 2)
        self.assertEqual(gestartet, [(2, '0123456789abcdef.laeuft')])
        self.assertEqual(sorted(os.listdir(ordner)), ['0123456789abcdef.laeuft', 'fremd.txt'])
        self.assertIsNone(paddienst.qr_einsammeln(self.c, lambda *a: self.fail('kein Auftrag mehr')))

    def test_alte_auftraege_verfallen(self):
        ordner = os.path.join(self.t, 'pad-qr')
        os.makedirs(ordner)
        p = os.path.join(ordner, 'fedcba9876543210.json')
        with open(p, 'w') as f:
            json.dump(auftrag(), f)
        os.utime(p, (time.time() - 400, time.time() - 400))
        self.assertIsNone(paddienst.qr_einsammeln(self.c, lambda *a: self.fail('abgelaufen')))
        self.assertFalse(os.path.exists(p))

    def test_seite(self):
        s = padseiten.qrseite('Aufnahmebogen', 'Praxis', MATRIX, 'fragebogen.example.org')
        self.assertEqual(list(s['knoepfe']), ['Fertig'])
        g = max(4, (padseiten.HOEHE - padseiten.KOPF - padseiten.FUSS - 40) // (21 + 8))
        self.assertEqual(s['bild'].getpixel((padseiten.RAND + 10 + 4 * g + 2, padseiten.KOPF + 4 + 4 * g + 2)), (0, 0, 0), 'erstes QR-Modul ist schwarz')
        self.assertEqual(s['bild'].getpixel((padseiten.RAND + 10 + 5 * g + 2, padseiten.KOPF + 4 + 5 * g + 2)), (255, 255, 255))


if __name__ == '__main__':
    unittest.main()
