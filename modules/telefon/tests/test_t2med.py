"""Anrufername (lib/anrufername.agi) und Anrufstatistik (lib/telefon-ereignisse) ohne Asterisk. Erfundene Daten."""
import importlib.machinery
import importlib.util
import hashlib
import hmac
import io
import json
import os
import sqlite3
import subprocess
import sys
import tempfile
import time
import unittest
from unittest import mock
from pathlib import Path

HERE = Path(__file__).resolve().parent
LIB = HERE.parent / 'lib'
sys.path.insert(0, str(HERE.parents[2] / 'tests'))
from fristen_attrappe import attrappe  # noqa: E402


def lade(name, datei):
    loader = importlib.machinery.SourceFileLoader(name, str(LIB / datei))
    spec = importlib.util.spec_from_loader(name, loader)
    mod = importlib.util.module_from_spec(spec)
    loader.exec_module(mod)
    return mod


agi = lade('anrufername', 'anrufername.agi')
ereignisse = lade('telefon_ereignisse', 'telefon-ereignisse')


def verzeichnis(daten: Path, ortsvorwahl='030', anrufername=True):
    """Einstellungen des Telefons und ein Verzeichnis wie das der Basis (nur die gelesenen Spalten) unter <daten>/zentral."""
    d = daten / 't2med'
    d.mkdir(parents=True)
    (d / 'einstellungen.json').write_text(json.dumps({'anrufername': anrufername}))
    z = daten / 'zentral'
    z.mkdir()
    con = sqlite3.connect(z / 'patienten.sqlite')
    con.executescript('''CREATE TABLE meta (k TEXT PRIMARY KEY, v TEXT);
        CREATE TABLE patienten (rid INTEGER PRIMARY KEY, nummer TEXT, vorname TEXT, nachname TEXT, geburt TEXT, art TEXT DEFAULT 'patient');
        CREATE TABLE telefone (rid INTEGER, original TEXT, schluessel TEXT);''')
    con.execute("INSERT INTO meta VALUES ('ortsvorwahl', ?)", (ortsvorwahl,))
    con.execute("INSERT INTO patienten VALUES (1, '4711', 'Max', 'Mustermann', '1970-01-01', 'patient')")
    con.execute("INSERT INTO patienten VALUES (2, '4712', 'Maria', 'Mustermann', '', 'patient')")
    con.execute("INSERT INTO patienten VALUES (3, '4713', 'Erika \"X\"', 'Beispiel', '', 'patient')")
    con.executemany('INSERT INTO telefone VALUES (?, ?, ?)', [(1, '0170 1234567', '491701234567'), (1, '030 1234567', '49301234567'),
                                                              (2, '030 1234567', '49301234567'), (3, '040 9876543', '49409876543')])
    con.commit()
    con.close()
    p = mock.patch.dict('os.environ', {'PRAXISHERZ_PATIENTEN_ORDNER': str(z)})
    p.start()
    return p


class Nummern(unittest.TestCase):
    def test_gleich_wie_php(self):
        for roh, vw, soll in json.loads((HERE / 'nummern.json').read_text()):
            self.assertEqual(agi.schluessel(roh, vw), soll, roh)


class Anrufername(unittest.TestCase):
    def setUp(self):
        self.t = Path(tempfile.mkdtemp())
        self.addCleanup(verzeichnis(self.t).stop)

    def test_name(self):
        self.assertEqual(agi.name_fuer(self.t, '+491701234567'), 'Mustermann, Max')
        self.assertIsNone(agi.name_fuer(self.t, '0301234567'), 'zwei Patienten: kein Name')
        self.assertIsNone(agi.name_fuer(self.t, 'anonymous'))
        self.assertEqual(agi.name_fuer(self.t, '0409876543'), 'Beispiel, Erika X', 'Anführungszeichen entfernt')

    def test_aus(self):
        (self.t / 't2med' / 'einstellungen.json').write_text(json.dumps({'anrufername': False}))
        self.assertIsNone(agi.name_fuer(self.t, '+491701234567'))

    def test_agi_protokoll(self):
        r = subprocess.run([sys.executable, '-B', str(LIB / 'anrufername.agi'), str(self.t)], env=dict(os.environ),
                           input='agi_callerid: 01701234567\nagi_channel: Local/x\n\n200 result=1\n', capture_output=True, text=True, timeout=10)
        self.assertEqual(r.stdout, 'SET VARIABLE "CALLERID(name)" "Mustermann, Max"\n')
        r = subprocess.run([sys.executable, '-B', str(LIB / 'anrufername.agi'), str(self.t / 'fehlt')],
                           env=dict(os.environ, PRAXISHERZ_PATIENTEN_ORDNER=str(self.t / 'fehlt')), input='agi_callerid: 01701234567\n\n',
                           capture_output=True, text=True, timeout=10)
        self.assertEqual((r.returncode, r.stdout), (0, ''), 'ohne Verzeichnis nichts tun')

    def test_privatpatient(self):
        nr = '+491701234567'
        self.assertFalse(agi.ist_privat(nr), 'Verzeichnis ohne Angabe zur Versicherung')
        con = sqlite3.connect(self.t / 'zentral' / 'patienten.sqlite')
        con.execute("ALTER TABLE patienten ADD COLUMN versicherung TEXT DEFAULT ''")
        con.execute("UPDATE patienten SET versicherung = 'privat'")
        con.commit()
        con.close()
        self.assertEqual(agi.privat_befehle(self.t, nr, 'A'), ('A', []), 'Vorgabe aus')
        (self.t / 'privat-anzeige.json').write_text('{"art": "bild"}')
        self.assertEqual(agi.privat_befehle(self.t, nr, 'A'), ('Privat: A', []), 'ohne bekannte Adresse kein Bild')
        (self.t / 'prov-stand').mkdir()
        (self.t / 'prov-stand' / 'a.json').write_text('{"zeit": 1, "server": "192.0.2.1"}')
        (self.t / 'prov-stand' / 'b.json').write_text('{"zeit": 2, "server": "192.0.2.2"}')
        self.assertEqual(agi.privat_befehle(self.t, nr, 'A'), ('Privat: A', ['SET VARIABLE "__PH_BILD" "http://192.0.2.2:8780/bild/privat.jpg"']))
        self.assertFalse(agi.ist_privat('0301234567'), 'zwei Patienten: kein Kennzeichen')
        (self.t / 'privat-anzeige.json').write_text('{"art": "name"}')
        self.assertEqual(agi.privat_befehle(self.t, nr, 'A'), ('Privat: A', []))

    def test_ziel_beim_rauswaehlen(self):
        # Rauswählen (Wunsch des Nutzers 21.12.2026): Name der gewählten Nummer ans Telefon, Dial ohne Namen der Leitung
        def lauf(*a):
            return subprocess.run([sys.executable, '-B', str(LIB / 'anrufername.agi'), str(self.t), *a], env=dict(os.environ),
                                  input='agi_callerid: 201\n\n200 result=1\n200 result=1\n200 result=1\n', capture_output=True, text=True, timeout=10).stdout
        self.assertEqual(lauf('ziel', '01701234567'), 'SET VARIABLE "CONNECTEDLINE(num,i)" "01701234567"\nSET VARIABLE "CONNECTEDLINE(name)" "Mustermann, Max"\n'
                         'SET VARIABLE "PH_ZIEL_OPT" "I"\n')
        self.assertEqual(lauf('ziel', '+49301234567'), '', 'zwei Einträge: kein Name, Dial unverändert')
        self.assertEqual(lauf('ziel', '0309999999'), '', 'unbekannte Nummer')


class ProtokollDerAnmeldungen(unittest.TestCase):
    def test_dienst_haelt_die_grenze(self):
        ereignisse.anmeldungen_begrenzen()                   # lädt lib/anlage.py
        import anlage
        with mock.patch.object(anlage, 'anmeldung_begrenzen', side_effect=OSError(28, 'voll')) as m:
            ereignisse.anmeldungen_begrenzen()               # stört den Dienst nie
        m.assert_called_once()


class Platzwechsel(unittest.TestCase):
    """Rechner (205) neben dem Tischtelefon (201): In der Warteschlange klingelt nur das gewählte Gerät."""

    def setUp(self):
        self.w = ereignisse.Platzwechsel({'205': '201'})
        for n in ('201', '205', '202'):
            self.mitglied(n)

    def mitglied(self, n, pausiert='0', grund='', queue='praxis', art='QueueMember'):
        self.w.ereignis({'event': art, 'queue': queue, 'stateinterface': f'PJSIP/{n}', 'location': f'PJSIP/{n}', 'paused': pausiert, 'pausedreason': grund}, 0)

    def geraet(self, n, zustand, jetzt):
        self.w.ereignis({'event': 'DeviceStateChange', 'device': f'PJSIP/{n}', 'state': zustand}, jetzt)

    def test_hin_und_zurueck(self):
        self.geraet('205', 'NOT_INUSE', 100)
        self.assertEqual(self.w.auftraege(set(), set(), 100), [], 'erst, wenn alle Zustände bekannt sind')
        self.w.ereignis({'event': 'DeviceStateListComplete'}, 100)
        self.assertEqual(self.w.auftraege(set(), set(), 100), [('praxis', 'PJSIP/201', True, 'PraxisherzPC')])
        self.assertEqual(self.w.auftraege(set(), set(), 101), [])
        self.geraet('205', 'UNAVAILABLE', 110)
        self.assertEqual(self.w.auftraege(set(), set(), 112), [], 'kurz weg ändert nichts')
        self.assertEqual([x[1:3] for x in self.w.auftraege(set(), set(), 116)], [('PJSIP/201', False)])
        self.assertEqual(self.w.auftraege(set(), set(), 117), [])

    def test_nie_ohne_klingeln(self):
        self.w.ereignis({'event': 'DeviceStateListComplete'}, 0)
        self.mitglied('205', art='QueueMemberRemoved')
        self.geraet('205', 'NOT_INUSE', 100)
        self.assertEqual(self.w.auftraege(set(), set(), 100), [], 'Rechner nicht in der Warteschlange: Tischtelefon bleibt')
        self.mitglied('205', art='QueueMemberAdded')
        self.assertEqual(len(self.w.auftraege(set(), set(), 101)), 1)
        self.mitglied('205', art='QueueMemberRemoved')
        self.assertEqual([x[1:3] for x in self.w.auftraege(set(), set(), 102)], [('PJSIP/201', False)])

    def test_abmeldung_wandert_mit(self):
        self.w.ereignis({'event': 'DeviceStateListComplete'}, 0)
        self.geraet('205', 'INUSE', 100)
        self.w.auftraege(set(), set(), 100)
        self.geraet('205', 'UNAVAILABLE', 110)
        self.assertEqual(self.w.auftraege({'205'}, set(), 116), [('praxis', 'PJSIP/201', True, 'Praxisherz')], 'von Hand abgemeldet: gilt weiter')
        self.geraet('205', 'NOT_INUSE', 120)
        self.assertEqual(self.w.auftraege({'201', '205'}, set(), 120), [], 'Tischtelefon ist schon abgemeldet')
        self.geraet('205', 'UNAVAILABLE', 130)
        self.assertEqual(self.w.auftraege({'201', '205'}, {'205'}, 136), [('praxis', 'PJSIP/201', False, 'Praxisherz')], 'nur beim Schließen abgemeldet: Tischtelefon klingelt')

    def test_nach_neustart_des_dienstes(self):
        self.mitglied('201', '1', 'PraxisherzPC')
        self.w.ereignis({'event': 'DeviceStateListComplete'}, 0)
        self.assertEqual(self.w.auftraege(set(), set(), 100), [('praxis', 'PJSIP/201', False, 'PraxisherzPC')], 'Rechner weg: Tischtelefon klingelt wieder')
        self.mitglied('202', '1', 'andere')
        self.assertEqual(self.w.auftraege(set(), set(), 101), [], 'fremde Pausen bleiben')


class Warteschlange(unittest.TestCase):
    """Abmeldung von der Warteschlange merken und nach Neustart oder Wechsel der Rufgruppe wieder setzen."""

    def test_merken_und_wieder_abmelden(self):
        ab = set()
        def ev(art, nr, pausiert, grund=''):
            return {'event': art, 'queue': 'praxis', 'interface': f'PJSIP/{nr}', 'stateinterface': f'PJSIP/{nr}', 'paused': pausiert, 'pausedreason': grund}
        self.assertEqual(ereignisse.schlange(ev('QueueMemberPause', '201', '1', 'Praxisherz'), ab), (True, ''))
        self.assertEqual(ab, {'201'})
        self.assertEqual(ereignisse.schlange(ev('QueueMemberPause', '201', '1', 'Praxisherz'), ab), (False, ''), 'zweite Warteschlange: schon gemerkt')
        # Wechsel der Rufgruppe (ohne Grund), neu in der Warteschlange, Stand nach einem Neustart: wieder abmelden
        self.assertEqual(ereignisse.schlange(ev('QueueMemberPause', '201', '0'), ab), (False, '201'))
        self.assertEqual(ereignisse.schlange(ev('QueueMemberAdded', '201', '0'), ab), (False, '201'))
        self.assertEqual(ereignisse.schlange(ev('QueueMember', '201', '0'), ab), (False, '201'))
        self.assertEqual(ereignisse.schlange(ev('QueueMember', '201', '1'), ab), (False, ''))
        self.assertEqual(ereignisse.schlange(ev('QueueMember', '202', '0'), ab), (False, ''), 'andere Telefone bleiben angemeldet')
        # fremde Pause merkt nichts; Anmelden durch die Person nimmt die Merkung zurück
        self.assertEqual(ereignisse.schlange(ev('QueueMemberPause', '202', '1'), ab), (False, ''))
        self.assertEqual(ereignisse.schlange(ev('QueueMemberPause', '201', '0', 'Praxisherz'), ab), (True, ''))
        self.assertEqual(ab, set())
        self.assertEqual(ereignisse.schlange({'event': 'QueueMemberPause', 'interface': 'Local/x@y', 'paused': '1', 'pausedreason': 'Praxisherz'}, ab), (False, ''))
        self.assertEqual(ereignisse.WS_GRUND, 'Praxisherz')
        # Wieder abmelden mit der Schnittstelle des Mitglieds (mit Sprachmenü Local-Kanal von Kienzlefon)
        self.assertEqual(ereignisse.ws_schnittstelle({'interface': 'Local/201@kienzlefon-queue-member'}, '201'), 'Local/201@kienzlefon-queue-member')
        self.assertEqual(ereignisse.ws_schnittstelle({'location': 'PJSIP/201'}, '201'), 'PJSIP/201')
        self.assertEqual(ereignisse.ws_schnittstelle({'interface': 'Local/202@x'}, '201'), 'PJSIP/201')
        self.assertEqual(ereignisse.ws_schnittstelle({}, '201'), 'PJSIP/201')

    def test_datei(self):
        t = Path(tempfile.mkdtemp())
        with mock.patch.object(ereignisse, 'DATA', t):
            self.assertEqual(ereignisse.ab_lesen(), set())
            ereignisse.ab_schreiben({'203', '201'})
            self.assertEqual((t / 'warteschlange-ab.json').read_text(), '["201", "203"]\n')
            self.assertEqual(ereignisse.ab_lesen(), {'201', '203'})
            (t / 'warteschlange-ab.json').write_text('["201", "x;y", 5]')
            self.assertEqual(ereignisse.ab_lesen(), {'201'})


class Statistik(unittest.TestCase):
    def test_ereignisse(self):
        t = Path(tempfile.mkdtemp())
        con = ereignisse.db(t / 'statistik.sqlite')
        cid = '0123abcd-1234-4abc-8def-0123456789ab'
        from datetime import datetime
        from zoneinfo import ZoneInfo
        jetzt = int(datetime(2026, 11, 26, 10, 0, tzinfo=ZoneInfo('Europe/Berlin')).timestamp())
        ereignisse.verarbeiten(con, {'event': 'UserEvent', 'userevent': 'KienzlefonCallEntered', 'callid': cid, 'enteredat': str(jetzt - 5)}, jetzt)
        ereignisse.verarbeiten(con, {'event': 'UserEvent', 'userevent': 'KienzlefonCallRoute', 'callid': cid, 'route': 'prescription'}, jetzt)
        ereignisse.verarbeiten(con, {'event': 'UserEvent', 'userevent': 'KienzlefonCallRoute', 'callid': 'kaputt', 'route': 'x'}, jetzt)
        ereignisse.verarbeiten(con, {'event': 'QueueCallerJoin', 'queue': 'praxis', 'linkedid': '1795.1', 'chanvariable(kf_stats_call_id)': cid,
                                     'calleridnum': '01701234567'}, jetzt)
        ereignisse.verarbeiten(con, {'event': 'AgentConnect', 'queue': 'praxis', 'linkedid': '1795.1', 'chanvariable(kf_stats_call_id)': cid, 'holdtime': '42'}, jetzt)
        # Anruf ohne Sprachmenü: Eintritt in die Warteschlange zählt, aufgelegt nach 90 s
        ereignisse.verarbeiten(con, {'event': 'QueueCallerJoin', 'queue': 'praxis', 'linkedid': '1795.2'}, jetzt)
        ereignisse.verarbeiten(con, {'event': 'QueueCallerAbandon', 'queue': 'praxis', 'linkedid': '1795.2', 'holdtime': '90'}, jetzt)
        ereignisse.verarbeiten(con, {'event': 'QueueCallerJoin', 'queue': 'fremd', 'linkedid': '1795.3'}, jetzt)
        con.commit()
        self.assertEqual(con.execute('SELECT id, tag, stunde, wochentag FROM anrufe ORDER BY id').fetchall(),
                         [(cid, '2026-11-26', 9, 4), ('q:1795.2', '2026-11-26', 10, 4)])
        self.assertEqual(sorted(con.execute('SELECT route FROM routen').fetchall()), [('prescription',), ('queue',)])
        self.assertEqual(sorted(con.execute('SELECT ergebnis, sekunden FROM warten').fetchall()), [('angenommen', 42), ('aufgelegt', 90)])
        # Rückruf aus der Warteschlange: eigenes Ergebnis
        for n, schritte in (('71.1', ['taste']), ('72.1', [])):
            ereignisse.verarbeiten(con, {'event': 'QueueCallerJoin', 'queue': 'praxis', 'linkedid': n}, 1_700_000_200)
            for schritt in schritte:
                ereignisse.verarbeiten(con, {'event': 'UserEvent', 'userevent': 'PraxisherzRueckruf', 'linkedid': n, 'schritt': schritt, 'sekunden': '130'}, 1_700_000_330)
        self.assertEqual(con.execute("SELECT id, ergebnis, sekunden FROM warten WHERE id LIKE 'q:7_.1'").fetchall(), [('q:71.1', 'rueckruf', 130)])
        roh = (t / 'statistik.sqlite').read_bytes()
        self.assertNotIn(b'01701234567', roh)
        with attrappe({}):
            ereignisse.aufraeumen(con, jetzt + 3 * 366 * 86400)
        con.commit()
        self.assertEqual(con.execute('SELECT COUNT(*) FROM anrufe').fetchone()[0], 0)

    def test_statistik_loeschfrist(self):
        """Ab Werk 24 Monate, mindestens 732 Tage wie früher; einstellbar, auch unbegrenzt; im Zweifel bleibt alles."""
        jetzt, alter = 1_790_000_000, (10, 200, 725, 760, 1500)
        for werte, ruht, tage in (({}, False, 745), ({'telefon.statistik': 3}, False, 100), ({'telefon.statistik': 36}, False, 1100), ({'telefon.statistik': 0}, False, 9999),
                                  (None, False, 9999), ('{', False, 9999), ({}, True, 9999), ({'telefon.statistik': {'wert': -1, 'ab': 0, 'vorher': None}}, False, 9999)):
            with self.subTest(f'{werte} {ruht}'), tempfile.TemporaryDirectory() as d, attrappe(werte, ruht):
                con = ereignisse.db(Path(d) / 'statistik.sqlite')
                for t in alter:
                    ereignisse.anruf(con, f'17.{t}', jetzt - t * 86400)
                    con.execute('INSERT INTO routen VALUES (?, ?)', (f'17.{t}', 'queue'))
                    ereignisse.warten_schreiben(con, f'17.{t}', 'angenommen', '5', jetzt - t * 86400)
                ereignisse.aufraeumen(con, jetzt)
                n = len([t for t in alter if t < tage])
                self.assertEqual([con.execute(f'SELECT COUNT(*) FROM {t}').fetchone()[0] for t in ('anrufe', 'routen', 'warten')], [n] * 3)
                con.close()

    def test_statistik_aufraeumen_gibt_platz_zurueck(self):
        import uuid
        with tempfile.TemporaryDirectory() as d:
            f, con, ab = Path(d) / 'statistik.sqlite', None, 1_790_000_000
            con = ereignisse.db(f)
            self.assertEqual([n for (n, s) in con.execute("SELECT name, sql FROM sqlite_master WHERE type = 'table'") if 'WITHOUT ROWID' not in s], [])
            self.assertEqual({n for (n,) in con.execute("SELECT name FROM sqlite_master WHERE type = 'index' AND sql IS NOT NULL")}, {'anrufe_tag', 'warten_tag'})

            def zahlen():
                return [con.execute(f'SELECT COUNT(*) FROM {t}').fetchone()[0] for t in ('anrufe', 'routen', 'warten')]
            for i in range(6000):
                aid = str(uuid.uuid5(uuid.NAMESPACE_OID, str(i)))
                ereignisse.anruf(con, aid, ab + i * 60)
                con.execute('INSERT INTO routen VALUES (?, ?)', (aid, 'queue'))
                ereignisse.warten_schreiben(con, aid, 'angenommen', str(i % 200), ab + i * 60)
            con.commit()
            # Doppelte bleiben weg, eine zweite Meldung ersetzt die erste
            ereignisse.anruf(con, aid, ab)
            ereignisse.warten_schreiben(con, aid, 'aufgelegt', '7', ab)
            con.commit()
            self.assertEqual(zahlen(), [6000, 6000, 6000])
            voll = f.stat().st_size
            with attrappe({}):
                ereignisse.aufraeumen(con, ab + 4 * 366 * 86400)
            con.commit()
            self.assertEqual(zahlen(), [0, 0, 0])
            # Liest gerade jemand, bleibt die Datei, wie sie ist; beim nächsten Mal wird sie kleiner
            leser = ereignisse.sqlite3.connect(f)
            leser.execute('BEGIN')
            leser.execute('SELECT COUNT(*) FROM anrufe').fetchone()
            con.execute('PRAGMA busy_timeout = 100')
            ereignisse.platz_zurueckgeben(con)
            self.assertGreaterEqual(f.stat().st_size, voll)
            leser.close()
            ereignisse.platz_zurueckgeben(con)
            self.assertLess(f.stat().st_size, voll / 10)
            con.close()

    def test_ami_lesen(self):
        class Sock:
            def __init__(self, daten):
                self.d = io.BytesIO(daten)

            def recv(self, n):
                return self.d.read(7)
        msgs = list(ereignisse.lesen(Sock(b'Response: Success\r\nMessage: ok\r\n\r\nEvent: UserEvent\r\nUserEvent: KienzlefonCallEntered\r\nCallId: x\r\n\r\n')))
        self.assertEqual(msgs, [{'response': 'Success', 'message': 'ok'}, {'event': 'UserEvent', 'userevent': 'KienzlefonCallEntered', 'callid': 'x'}])


class AnrufAmArbeitsplatz(unittest.TestCase):
    """Klingelt das Telefon eines Arbeitsplatzes, bekommt der Agent dort „Akte öffnen“ (bis zu drei Patienten, sonst nichts)."""

    def setUp(self):
        self.t = Path(tempfile.mkdtemp())
        self.addCleanup(verzeichnis(self.t).stop)
        (self.t / 'plaetze.json').write_text(json.dumps({'@platz-empfang': '201', '@platz-labor': '201', '@platz-arzt': '202', 'carla': '201', '@../x': '201'}))
        self.ordner = self.t / 'arbeitsplatz'
        self.ordner.mkdir()
        (self.ordner / 'alt.json').write_text('{"art": "anruf"}')
        (self.ordner / 'pc-telefon.json').write_text('{"format": 1, "telefone": {}}')
        p = mock.patch.object(ereignisse, 'DATA', self.t)
        p.start()
        self.addCleanup(p.stop)
        self.h = ereignisse.Anrufhinweise(self.ordner)
        self.assertTrue((self.ordner / 'pc-telefon.json').exists(), 'Zuordnung der Basis bleibt beim Start')
        (self.ordner / 'pc-telefon.json').unlink()

    def klingeln(self, nummer, ziel='PJSIP/201-0000001a', kanal='1700000000.11'):
        self.h.ereignis({'event': 'DialBegin', 'destchannel': ziel, 'destuniqueid': kanal, 'channel': 'Local/x', 'calleridnum': nummer}, 1_700_000_000)

    def test_zuordnung_der_basis(self):
        # Telefon je PC aus Einrichtung → Arbeitsplätze (pc-telefon.json) ersetzt die früheren „@<PC>“ in plaetze.json
        (self.ordner / 'pc-telefon.json').write_text(json.dumps({'format': 1, 'telefone': {'pc-neu': '201', '../x': '201', 'pc-arzt': '202'}}))
        with mock.patch.dict('os.environ', {'PRAXISHERZ_ARBEITSPLATZ_ORDNER': str(self.ordner)}):
            self.assertEqual(ereignisse.plaetze_fuer('201'), ['pc-neu'])
            self.assertEqual(ereignisse.plaetze_fuer('202'), ['pc-arzt'])
        self.assertEqual(ereignisse.plaetze_fuer('201'), ['platz-empfang', 'platz-labor'], 'ohne Datei der Basis wie früher')

    def test_ein_patient(self):
        self.assertFalse((self.ordner / 'alt.json').exists(), 'Veraltetes beim Start entfernt')
        self.klingeln('01701234567')
        d = json.loads((self.ordner / 'platz-empfang.json').read_text())
        self.assertEqual((d['format'], d['art'], d['nummer'], d['zeit'], d['bis']), (1, 'anruf', '01701234567', 1_700_000_000, 1_700_000_000 + 900))
        self.assertEqual(d['patienten'], [{'rid': 1, 'nummer': '4711', 'name': 'Mustermann, Max', 'geburtsdatum': '1970-01-01'}])
        self.assertIs(d['oeffnen'], True)
        self.assertTrue((self.ordner / 'platz-labor.json').exists(), 'beide Arbeitsplätze mit diesem Telefon')
        self.assertEqual(sorted(f.name for f in self.ordner.iterdir()), ['platz-empfang.json', 'platz-labor.json'], 'nicht für Personen oder ungültige Namen')
        self.h.ereignis({'event': 'DialEnd', 'destuniqueid': '1700000000.11', 'dialstatus': 'ANSWER'})
        self.assertTrue((self.ordner / 'platz-empfang.json').exists(), 'angenommen: bleibt bis zum Auflegen')
        self.h.ereignis({'event': 'Hangup', 'uniqueid': '1700000000.11'})
        self.assertEqual(list(self.ordner.iterdir()), [])

    def test_auskunftsperson(self):
        con = sqlite3.connect(self.t / 'zentral' / 'patienten.sqlite')
        con.execute('CREATE TABLE auskunft (aid INTEGER PRIMARY KEY, rid, name, schluessel, umfang, ab, bis, widerrufen)')
        heute = time.strftime('%Y-%m-%d')
        for z in ((1, 'Anna Beispiel', '491701112223', 'alles', heute, '', ''), (3, 'Anna Beispiel', '491701112223', 'termine', '2020-01-01', heute, ''),
                  (1, 'Uwe Abgelaufen', '49305550001', 'alles', '2020-01-01', '2020-02-01', ''), (1, 'Wilma Widerrufen', '49305550002', 'alles', '2020-01-01', '', '2020-03-01'),
                  (1, 'Karl Kuenftig', '49305550003', 'alles', '2099-01-01', '', ''),
                  (1, 'Bea Beispiel', '49305550004', 'alles', heute, '', ''), (1, 'Uwe Beispiel', '49305550004', 'termine', heute, '', ''),
                  (3, 'Max Mustermann', '491701234567', 'alles', heute, '', '')):
            con.execute('INSERT INTO auskunft (rid, name, schluessel, umfang, ab, bis, widerrufen) VALUES (?, ?, ?, ?, ?, ?, ?)', z)
        con.commit()
        con.close()
        self.klingeln('01701112223')
        d = json.loads((self.ordner / 'platz-empfang.json').read_text())
        self.assertEqual(d['auskunft'], 'Anna Beispiel')
        self.assertEqual({p['rid']: p.get('umfang', '') for p in d['patienten']}, {1: '', 3: 'termine'})
        self.h.ereignis({'event': 'Hangup', 'uniqueid': '1700000000.11'})
        self.klingeln('01701234567')
        d = json.loads((self.ordner / 'platz-empfang.json').read_text())
        self.assertNotIn('auskunft', d)
        self.assertEqual([p['rid'] for p in d['patienten']], [1], 'eigene Nummer geht vor')
        self.h.ereignis({'event': 'Hangup', 'uniqueid': '1700000000.11'})
        self.klingeln('0305550004')
        d = json.loads((self.ordner / 'platz-empfang.json').read_text())
        self.assertEqual((d['auskunft'], [p.get('umfang') for p in d['patienten']]), ('Bea Beispiel oder Uwe Beispiel', ['termine']), 'eine Nummer, zwei Personen')
        self.h.ereignis({'event': 'Hangup', 'uniqueid': '1700000000.11'})
        for nummer in ('0305550001', '0305550002', '0305550003'):
            self.klingeln(nummer)
        self.assertEqual(list(self.ordner.iterdir()), [], 'abgelaufen, widerrufen, künftig: unbekannte Nummer')
        self.assertNotIn('Anna', (self.t / 'anruf-stand.json').read_text(), 'Anzeige „Warum kam kein Fenster?“ ohne Namen')

    def test_auswahl_und_grenzen(self):
        self.klingeln('030 1234567'.replace(' ', ''))
        d = json.loads((self.ordner / 'platz-empfang.json').read_text())
        self.assertEqual([p['nummer'] for p in d['patienten']], ['4712', '4711'], 'zwei Patienten zur Auswahl, nach Namen')
        self.h.ereignis({'event': 'DialEnd', 'destuniqueid': '1700000000.11', 'dialstatus': 'CANCEL'})
        self.assertEqual(list(self.ordner.iterdir()), [], 'woanders angenommen: weg')
        self.klingeln('0309999999')
        self.klingeln('01701234567', ziel='PJSIP/299-00000001')
        self.klingeln('anonymous')
        self.assertEqual(list(self.ordner.iterdir()), [], 'unbekannte Nummer, Telefon ohne Arbeitsplatz, unterdrückte Nummer: nichts')
        con = sqlite3.connect(self.t / 'zentral' / 'patienten.sqlite')
        for i in range(4, 8):
            con.execute('INSERT INTO patienten VALUES (?, ?, ?, ?, ?, ?)', (i, str(4700 + i), 'Anna', 'Muster', '', 'patient'))
            con.execute('INSERT INTO telefone VALUES (?, ?, ?)', (i, '040 1111111', '49401111111'))
        con.commit()
        con.close()
        self.klingeln('0401111111')
        d = json.loads((self.ordner / 'platz-empfang.json').read_text())
        self.assertEqual([p['rid'] for p in d['patienten']], [4, 5, 6, 7], 'mehr als drei Patienten: alle, für die Liste mit Suchfeld')
        self.assertNotIn('telefon', d, 'Telefon ohne Eintrag in anlage.json: keine Knöpfe')
        self.h.ereignis({'event': 'Hangup', 'uniqueid': '1700000000.11'})
        # der bei dieser Nummer zuletzt gewählte zuerst (geschrieben von src/Anrufer.php wahlMerken)
        (self.t / 'anrufer.key').write_text('ab' * 32)
        key = hmac.new(('ab' * 32).encode(), b'wahl|49401111111', hashlib.sha256).hexdigest()[:32]
        (self.t / 'nummer-wahl.json').write_text(json.dumps({key: [6, 1_700_000_000]}))
        self.assertEqual([p['rid'] for p in ereignisse.patienten_fuer('0401111111')], [6, 4, 5, 7])
        con = sqlite3.connect(self.t / 'zentral' / 'patienten.sqlite')
        for i in range(100, 150):
            con.execute('INSERT INTO patienten VALUES (?, ?, ?, ?, ?, ?)', (i, str(4700 + i), 'Anna', 'Muster', '', 'patient'))
            con.execute('INSERT INTO telefone VALUES (?, ?, ?)', (i, '040 1111111', '49401111111'))
        con.commit()
        con.close()
        self.klingeln('0401111111')
        self.assertEqual(list(self.ordner.iterdir()), [], 'mehr als 50 Patienten: nichts')
        (self.t / 't2med' / 'einstellungen.json').write_text(json.dumps({'anrufakte': False}))
        self.klingeln('01701234567')
        self.assertEqual(list(self.ordner.iterdir()), [], 'ausgeschaltet')
        # Anzeige „Warum kam kein Fenster?“: Gründe je Anruf, neuester zuerst, nie Nummern
        stand = json.loads((self.t / 'anruf-stand.json').read_text())
        self.assertEqual([x['grund'] for x in stand], ['aus', 'viele', 'angeboten', 'unterdrueckt', 'kein_platz', 'unbekannt', 'angeboten'])
        self.assertEqual(stand[0]['telefon'], '201')
        self.assertNotIn('0170', (self.t / 'anruf-stand.json').read_text())
        self.klingeln('202')
        self.assertEqual(len(json.loads((self.t / 'anruf-stand.json').read_text())), 7, 'interner Anruf zählt nicht')
        for _ in range(20):
            self.klingeln('0309999999')
        self.assertEqual(len(json.loads((self.t / 'anruf-stand.json').read_text())), ereignisse.STAND_MAX)

    def test_tischtelefon(self):
        # Knöpfe am PC: Lage des Anrufs und ob „Annehmen“ geht; mit „Annehmen“ auch bei unbekannter und unterdrückter Nummer ein Fenster
        def anlage(**mehr):
            (self.t / 'anlage.json').write_text(json.dumps({'nebenstellen': [{'nummer': '201', 'name': 'Tisch', **mehr}]}))
        anlage()
        self.klingeln('01701234567')
        d = json.loads((self.ordner / 'platz-empfang.json').read_text())
        self.assertEqual((d['telefon'], d['anruf']), ({'lage': 'klingelt', 'annehmen': False}, ereignisse.anruf_id('1700000000.11')))
        self.h.ereignis({'event': 'DialEnd', 'destuniqueid': '1700000000.11', 'dialstatus': 'ANSWER'})
        neu = json.loads((self.ordner / 'platz-labor.json').read_text())
        self.assertEqual((neu['telefon']['lage'], neu['kennung'], neu['patienten']), ('gespraech', d['kennung'], d['patienten']))
        self.h.ereignis({'event': 'Hangup', 'uniqueid': '1700000000.11'})
        (self.t / 't2med' / 'einstellungen.json').write_text(json.dumps({'anrufakte': False}))
        for pc in ('', 'pc-a'):
            anlage(pc=pc)
            self.klingeln('0309999999')
            self.klingeln('anonymous')
            self.assertEqual(list(self.ordner.iterdir()), [], 'ausgeschaltet: nichts, außer an Tischtelefonen mit „Annehmen“')
        (self.t / 't2med' / 'einstellungen.json').unlink()
        for roh, nummer, weg in (('0309999999', '0309999999', ''), ('anonymous', '', ''), ('0309999999', '0309999999', 'dialog'), ('anonymous', '', 'dialog')):
            anlage(annehmen=weg)
            self.klingeln(roh)
            d = json.loads((self.ordner / 'platz-empfang.json').read_text())
            self.assertEqual((d['nummer'], d['patienten'], d['telefon']['annehmen']), (nummer, [], weg != ''))
            self.h.ereignis({'event': 'DialEnd', 'destuniqueid': '1700000000.11', 'dialstatus': 'BUSY'})
        self.klingeln('202')
        self.assertEqual(list(self.ordner.iterdir()), [], 'interner Anruf: nichts')
        anlage(pc='pc-a')
        self.h.ereignis({'event': 'DialBegin', 'destchannel': 'PJSIP/201-0000001a', 'destuniqueid': 'w.1'})
        self.assertEqual(list(self.ordner.iterdir()), [], 'selbst gewählt (ohne rufenden Kanal): nichts')
        self.klingeln('0309999999')
        self.assertTrue(json.loads((self.ordner / 'platz-empfang.json').read_text())['telefon']['annehmen'], 'Rechner als Telefon: sein Telefonfenster nimmt immer an')

    def test_ab_warteschlange(self):
        def an(*pcs):
            (self.ordner / 'pc-telefon.json').write_text(json.dumps({'format': 1, 'telefone': {'pc-a': '201', 'pc-b': '202'}, 'warteschlange': list(pcs)}))

        def liegt(pc):
            f = self.ordner / f'{pc}.json'
            return json.loads(f.read_text()) if f.exists() else None

        def kommt(lid, nummer='01701234567', zeit=1_700_000_000):
            self.h.ereignis({'event': 'QueueCallerJoin', 'queue': 'praxis', 'linkedid': lid, 'uniqueid': lid, 'calleridnum': nummer}, zeit)

        def ruft(lid, nummer='01701234567', kanal='k.1'):
            self.h.ereignis({'event': 'DialBegin', 'destchannel': 'PJSIP/201-0000001a', 'destuniqueid': kanal, 'channel': 'Local/x', 'calleridnum': nummer, 'linkedid': lid},
                            1_700_000_001)
        (self.t / 'anlage.json').write_text(json.dumps({'nebenstellen': [{'nummer': '201', 'annehmen': 'dialog'}, {'nummer': '202'}]}))
        with mock.patch.dict('os.environ', {'PRAXISHERZ_ARBEITSPLATZ_ORDNER': str(self.ordner)}):
            an()
            kommt('1.1')
            self.assertIsNone(liegt('pc-a'), 'Vorgabe: erst beim Klingeln')
            an('pc-a', 'pc-b')
            kommt('1.2')
            d = liegt('pc-a')
            self.assertEqual((d['zeile'], d['patienten'][0]['name'], 'telefon' in d), ('Wartet in der Warteschlange', 'Mustermann, Max', False))
            self.assertEqual(liegt('pc-b')['kennung'], d['kennung'])
            # klingelt hier: Knöpfe; am anderen PC bleibt „wartet“
            ruft('1.2')
            self.assertEqual((liegt('pc-a')['telefon']['lage'], liegt('pc-a').get('zeile', '')), ('klingelt', ''))
            self.assertEqual(liegt('pc-b')['zeile'], 'Wartet in der Warteschlange')
            # nicht abgenommen: kommt nicht noch einmal als „wartet“
            self.h.ereignis({'event': 'DialEnd', 'destuniqueid': 'k.1', 'dialstatus': 'BUSY', 'linkedid': '1.2'})
            self.assertIsNone(liegt('pc-a'))
            ruft('1.2', kanal='k.2')
            self.h.ereignis({'event': 'DialEnd', 'destuniqueid': 'k.2', 'dialstatus': 'ANSWER', 'linkedid': '1.2'})
            self.h.ereignis({'event': 'QueueCallerLeave', 'queue': 'praxis', 'linkedid': '1.2'})
            self.assertEqual((liegt('pc-a')['telefon']['lage'], liegt('pc-b')), ('gespraech', None))
            # im Gespräch kommt der nächste: Zeile im Fenster, neue Kennung (ein geschlossenes Fenster kommt wieder), die alte gilt weiter
            vorher = liegt('pc-a')['kennung']
            kommt('1.3', '0301112233', 1_700_002_000)
            d = liegt('pc-a')
            self.assertEqual((d['zeile'], d['vorher'], d['telefon']['lage'], d['nummer']), ('Wartet: 0301112233', vorher, 'gespraech', '01701234567'))
            self.assertNotEqual(d['kennung'], vorher)
            self.assertEqual((d['zeit'], d['bis']), (1_700_002_000, 1_700_002_900), 'auch nach langem Gespräch noch gültig')
            self.assertEqual((liegt('pc-b')['patienten'], liegt('pc-b')['nummer']), ([], '0301112233'), 'auch ohne Treffer')
            kommt('1.4', 'anonymous')
            self.assertEqual((liegt('pc-a')['zeile'], liegt('pc-b')['nummer']), ('Wartet: Nummer unterdrückt', ''))
            # kurz aus der Warteschlange (Rückruf angeboten) und zurück: dieselbe Kennung, kein neues Fenster
            k = liegt('pc-b')['kennung']
            self.h.ereignis({'event': 'QueueCallerLeave', 'queue': 'praxis', 'linkedid': '1.4'})
            self.assertEqual(liegt('pc-b')['nummer'], '0301112233', 'der andere wartet noch')
            kommt('1.4', 'anonymous')
            self.assertEqual(liegt('pc-b')['kennung'], k)
            for lid in ('1.2', '1.3', '1.4'):
                self.h.ereignis({'event': 'Hangup', 'uniqueid': lid, 'linkedid': lid})
            self.assertEqual((liegt('pc-a')['zeile'], liegt('pc-b')), ('', None))
            self.h.ereignis({'event': 'Hangup', 'uniqueid': 'k.2', 'linkedid': '1.2'})
            self.assertEqual((sorted(f.name for f in self.ordner.iterdir()), self.h.wartend, self.h.war), (['pc-telefon.json'], {}, {}))
            # wartet jemand und das eigene Gespräch endet: der Wartende steht wieder da
            ruft('2.1')
            kommt('2.2')
            self.h.ereignis({'event': 'Hangup', 'uniqueid': 'k.1', 'linkedid': '2.1'})
            self.assertEqual(liegt('pc-a')['zeile'], 'Wartet in der Warteschlange')
            # hier abgelehnt, wartet weiter: kein eigenes Fenster mehr, neben dem nächsten Anruf aber als Zeile
            self.h.ereignis({'event': 'Hangup', 'uniqueid': '2.1', 'linkedid': '2.1'})
            ruft('2.2')
            self.h.ereignis({'event': 'DialEnd', 'destuniqueid': 'k.1', 'dialstatus': 'BUSY', 'linkedid': '2.2'})
            self.assertIsNone(liegt('pc-a'))
            ruft('2.3', '0301112233', 'k.3')
            self.assertEqual(liegt('pc-a')['zeile'], 'Wartet: Mustermann, Max')
            self.h.ereignis({'event': 'Hangup', 'uniqueid': 'k.3', 'linkedid': '2.3'})
            kommt('2.4')
            self.assertEqual(liegt('pc-a')['zeile'], 'Wartet in der Warteschlange')
            an()
            self.h.warten_zeigen()
            self.assertIsNone(liegt('pc-a'), 'ausgeschaltet: weg')

    def test_basis_darf_lesen(self):
        # Meldung des Nutzers 23.12.2026: Es kam nie ein Fenster. Der Dienst läuft mit UMask 0077, die Datei war für die Basis unlesbar.
        dienst = (Path(ereignisse.__file__).resolve().parents[1] / 'systemd/praxisherz-telefon-ereignisse.service').read_text()
        self.assertIn('UMask=0077', dienst)
        alt = os.umask(0o077)
        try:
            self.klingeln('01701234567')
            self.assertEqual((self.ordner / 'platz-empfang.json').stat().st_mode & 0o777, 0o640)
            self.h.ereignis({'event': 'DialEnd', 'destuniqueid': '1700000000.11', 'dialstatus': 'ANSWER'})
        finally:
            os.umask(alt)
        self.assertEqual((self.ordner / 'platz-empfang.json').stat().st_mode & 0o777, 0o640)

    def test_ohne_patientennummer(self):
        # Die Akte in T2med geht dann nicht, „In Praxisherz öffnen“ schon: angeboten ohne Nummer
        con = sqlite3.connect(self.t / 'zentral' / 'patienten.sqlite')
        con.execute('INSERT INTO patienten VALUES (?, ?, ?, ?, ?, ?)', (9, '', 'Nora', 'Neu', '', 'patient'))
        con.execute('INSERT INTO telefone VALUES (?, ?, ?)', (9, '040 2222222', '49402222222'))
        con.commit()
        con.close()
        self.klingeln('0402222222')
        d = json.loads((self.ordner / 'platz-empfang.json').read_text())
        self.assertEqual(d['patienten'], [{'rid': 9, 'nummer': '', 'name': 'Neu, Nora', 'geburtsdatum': ''}])

    def test_anderer_anruf_bleibt(self):
        self.klingeln('01701234567', kanal='a.1')
        self.klingeln('0301234567', kanal='a.2')
        self.h.ereignis({'event': 'Hangup', 'uniqueid': 'a.1'})
        self.assertEqual(len(json.loads((self.ordner / 'platz-empfang.json').read_text())['patienten']), 2, 'neuerer Anruf bleibt stehen')

    def test_ohne_ordner(self):
        h = ereignisse.Anrufhinweise(None)
        h.ereignis({'event': 'DialBegin', 'destchannel': 'PJSIP/201-1', 'destuniqueid': 'x', 'channel': 'Local/x', 'calleridnum': '01701234567'})
        self.assertEqual(json.loads((self.t / 'anruf-stand.json').read_text())[0]['grund'], 'kein_ordner')
        h.ereignis({'event': 'Hangup', 'uniqueid': 'x'})
        with mock.patch.dict('os.environ', {'PRAXISHERZ_ARBEITSPLATZ_ORDNER': str(self.ordner)}):
            self.assertEqual(ereignisse.anruf_ordner(), self.ordner)
        with mock.patch.dict('os.environ', {'PRAXISHERZ_ARBEITSPLATZ_ORDNER': str(self.t / 'fehlt')}):
            self.assertIsNone(ereignisse.anruf_ordner())


class Tagesliste(unittest.TestCase):
    """Anruferliste des Tages: Felder der Ereignisse wie von Asterisk 20 (nachgestellt über eine Leitung an sich selbst). Erfundene Nummern."""

    def setUp(self):
        from cryptography.hazmat.primitives import serialization
        from cryptography.hazmat.primitives.asymmetric import rsa
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.t = Path(tmp.name)
        self.key = rsa.generate_private_key(public_exponent=65537, key_size=2048)
        (self.t / 'kienzlefon').mkdir()
        (self.t / 'kienzlefon' / 'telepraxis-public.pem').write_bytes(
            self.key.public_key().public_bytes(serialization.Encoding.PEM, serialization.PublicFormat.SubjectPublicKeyInfo))
        p = mock.patch.object(ereignisse, 'DATA', self.t)
        p.start()
        self.addCleanup(p.stop)
        self.l = ereignisse.Anruferliste()

    def dateien(self):
        import base64
        from cryptography.hazmat.primitives import hashes
        from cryptography.hazmat.primitives.asymmetric import padding
        from cryptography.hazmat.primitives.ciphers.aead import AESGCM
        aus = []
        for f in sorted((self.t / 'anrufliste').glob('*')) if (self.t / 'anrufliste').is_dir() else []:
            self.assertNotIn('1701234567', f.read_text())
            self.assertEqual(f.stat().st_mode & 0o777, 0o600)
            w = {k: base64.b64decode(v) for k, v in json.loads(f.read_text()).items() if k in ('ek', 'iv', 'ct', 'tag')}
            k = self.key.decrypt(w['ek'], padding.OAEP(mgf=padding.MGF1(hashes.SHA1()), algorithm=hashes.SHA1(), label=None))
            aus.append(json.loads(AESGCM(k).decrypt(w['iv'], w['ct'] + w['tag'], b'praxisherz-vorgang-v2')))
            f.unlink()
        return aus

    def neu(self, uid='1700000000.1', nummer='01701234567', jetzt=1_700_000_000, lid=None, kanal='PJSIP/kfx-leitung-ab-00000001', kontext='kfx-leitung-ab-in'):
        self.l.ereignis({'event': 'Newchannel', 'channel': kanal, 'uniqueid': uid, 'linkedid': lid or uid, 'context': kontext, 'calleridnum': nummer}, jetzt)

    def ende(self, uid='1700000000.1', jetzt=1_700_000_030, kontext='kienzlefon-entry', cause='16', lid=None):
        self.l.ereignis({'event': 'Hangup', 'uniqueid': uid, 'linkedid': lid or uid, 'context': kontext, 'cause': cause}, jetzt)

    def test_aufgelegt_besetzt_unterdrueckt(self):
        self.neu()
        self.assertEqual(self.dateien(), [], 'läuft noch')
        self.ende()
        d = self.dateien()
        self.assertEqual({k: d[0][k] for k in ('art', 'zeit', 'ende', 'nummer', 'telefon')},
                         {'art': 'aufgelegt', 'zeit': 1_700_000_000, 'ende': 1_700_000_030, 'nummer': '01701234567', 'telefon': ''})
        self.neu(nummer='anonymous')
        self.ende(cause='17')
        d = self.dateien()
        self.assertEqual((d[0]['art'], d[0]['nummer']), ('besetzt', ''))

    def test_rueckruf_kein_zweites_aufgelegt(self):
        """Den Eintrag „Rückruf zugesagt“ legt lib/rueckruf.agi ab; beim Auflegen danach kommt kein „aufgelegt“ dazu."""
        for schritte, art in ((['taste'], []), ([], ['aufgelegt'])):
            self.neu()
            for schritt in schritte:
                self.l.ereignis({'event': 'UserEvent', 'userevent': 'PraxisherzRueckruf', 'uniqueid': '1700000000.1',
                    'linkedid': '1700000000.1', 'schritt': schritt}, 1_700_000_020)
            self.ende()
            self.assertEqual([x['art'] for x in self.dateien()], art)

    def test_angenommen(self):
        self.neu()
        self.l.ereignis({'event': 'AgentConnect', 'linkedid': '1700000000.1', 'interface': 'Local/201@kienzlefon-queue-member/n'}, 1_700_000_010)
        d = self.dateien()
        self.assertEqual((d[0]['art'], d[0]['telefon']), ('angenommen', '201'), 'gleich beim Abheben in der Liste')
        self.l.ereignis({'event': 'DialEnd', 'linkedid': '1700000000.1', 'destuniqueid': '1700000005.4', 'destchannel': 'PJSIP/202-00000004',
            'dialstatus': 'ANSWER'}, 1_700_000_012)
        self.ende()
        self.assertEqual(self.dateien(), [], 'nur ein Eintrag je Anruf')
        # Direktdurchwahl: ohne Warteschlange
        self.neu('1700000100.1')
        self.l.ereignis({'event': 'DialEnd', 'linkedid': '1700000100.1', 'destuniqueid': 'x', 'destchannel': 'PJSIP/202-00000004', 'dialstatus': 'ANSWER'}, 1_700_000_112)
        self.assertEqual(self.dateien()[0]['telefon'], '202')

    def test_fax_intern_und_nach_draussen(self):
        self.neu()
        self.ende(kontext='fax-in')
        self.neu('1700000001.1')
        self.l.ereignis({'event': 'UserEvent', 'userevent': 'PraxisherzFax', 'linkedid': '1700000001.1'}, 1)
        self.ende('1700000001.1')
        self.neu('1700000002.1', '202', kanal='PJSIP/201-00000001', kontext='kfx-phone-local')
        self.ende('1700000002.1')
        self.assertEqual(self.dateien(), [], 'Faxe und interne Anrufe gehören nicht in die Liste')
        # Rückruf der Praxis: Leitungskanal gehört zur Verbindung des Telefons
        def raus(sekunden, kontext='kfx-phone-local'):
            self.neu('1700000003.2', '01701234567', lid='1700000003.1')
            self.l.ereignis({'event': 'DialBegin', 'linkedid': '1700000003.1', 'context': kontext, 'destchannel': 'PJSIP/kfx-leitung-ab-00000002', 'destuniqueid': '1700000003.2',
                             'dialstring': '01701234567@kfx-leitung-ab'}, 1_700_000_003)
            if sekunden:
                self.l.ereignis({'event': 'DialEnd', 'linkedid': '1700000003.1', 'destuniqueid': '1700000003.2', 'destchannel': 'PJSIP/kfx-leitung-ab-00000002',
                    'dialstatus': 'ANSWER'}, 1_700_000_010)
            self.ende('1700000003.2', 1_700_000_010 + sekunden, lid='1700000003.1')
            return self.dateien()
        self.assertEqual((raus(60)[0]['art']), 'erreicht')
        self.assertEqual(raus(0), [], 'nicht abgehoben')
        self.assertEqual(raus(5), [], 'zu kurz')
        self.assertEqual(raus(60, 'fax-out'), [], 'Faxversand')
        self.assertEqual((self.l.rein, self.l.raus), ({}, {}))

    def test_ohne_schluessel(self):
        (self.t / 'kienzlefon' / 'telepraxis-public.pem').unlink()
        self.neu()
        self.ende()
        self.assertFalse((self.t / 'anrufliste').exists(), 'nie im Klartext')


if __name__ == '__main__':
    unittest.main()
