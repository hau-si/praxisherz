"""Patientenverzeichnis der Basis: Ordner und einmalige Übernahme des früheren Telefonbuchs (core/lib/praxisherz/patienten.py).

Die übernommene Datei öffnet danach die Basis selbst (core/php/Verzeichnis.php) und stellt sie um. Nur erfundene Daten.
"""
import importlib
import json
import os
import shutil
import sqlite3
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))


class Uebernahme(unittest.TestCase):
    def setUp(self):
        self.t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, self.t, True)
        env = {'PRAXISHERZ_PATIENTEN_DATA': str(self.t / 'patienten'), 'PRAXISHERZ_PATIENTEN_SPOOL': str(self.t / 'spool'),
               'PRAXISHERZ_PATIENTEN_TELEFON': str(self.t / 'telefon' / 't2med' / 'patienten.sqlite'), 'PRAXISHERZ_PATIENTEN_CHOWN': '0'}
        p = mock.patch.dict(os.environ, env)
        p.start()
        self.addCleanup(p.stop)
        import praxisherz.patienten as pat
        self.p = importlib.reload(pat)

    def telefonbuch(self, ortsvorwahl='030'):
        d = self.t / 'telefon' / 't2med'
        d.mkdir(parents=True)
        (d / 'einstellungen.json').write_text(json.dumps({'ortsvorwahl': ortsvorwahl, 'anrufername': True}))
        con = sqlite3.connect(d / 'patienten.sqlite')
        con.executescript('''PRAGMA journal_mode=WAL;
            CREATE TABLE patienten (rid INTEGER PRIMARY KEY, id TEXT NOT NULL UNIQUE, nummer TEXT NOT NULL, vorname TEXT NOT NULL, nachname TEXT NOT NULL,
                geburt TEXT NOT NULL, suchname TEXT NOT NULL);
            CREATE TABLE telefone (rid INTEGER NOT NULL, original TEXT NOT NULL, schluessel TEXT NOT NULL);
            CREATE TABLE meta (k TEXT PRIMARY KEY, v TEXT NOT NULL);
            CREATE TABLE imp (x TEXT);
            INSERT INTO patienten VALUES (1, 'p1', '4711', 'Max', 'Mustermann', '1970-01-01', 'max mustermann');
            INSERT INTO telefone VALUES (1, '1234567', '49301234567');
            INSERT INTO meta VALUES ('anzahl', '1'), ('stand', '1');''')
        con.commit()
        return con          # offen lassen: Übernahme auch bei laufender WAL-Datei

    def test_ordner(self):
        self.p.ordner()
        self.assertEqual(oct((self.t / 'patienten').stat().st_mode & 0o7777), oct(0o2750))
        self.assertEqual(oct((self.t / 'spool').stat().st_mode & 0o7777), oct(0o3770))
        (self.t / 'patienten').rmdir()
        (self.t / 'patienten').symlink_to(self.t / 'spool')
        with self.assertRaises(RuntimeError):
            self.p.ordner()

    def test_uebernehmen(self):
        self.p.ordner()
        self.assertFalse(self.p.uebernehmen(), 'ohne Telefonbuch nichts')
        con = self.telefonbuch()
        self.addCleanup(con.close)
        self.assertTrue(self.p.uebernehmen())
        ziel = self.t / 'patienten' / 'patienten.sqlite'
        neu = sqlite3.connect(ziel)
        self.assertEqual(neu.execute('PRAGMA journal_mode').fetchone()[0], 'delete')
        self.assertEqual(neu.execute("SELECT v FROM meta WHERE k = 'ortsvorwahl'").fetchone()[0], '030', 'Ortsvorwahl des Telefons kommt mit')
        self.assertIsNone(neu.execute("SELECT name FROM sqlite_master WHERE name = 'imp'").fetchone(), 'halber Import nicht übernommen')
        neu.close()
        self.assertEqual(oct(ziel.stat().st_mode & 0o777), oct(0o640))
        self.assertFalse(self.p.uebernehmen(), 'nur einmal, nie überschreiben')
        if not shutil.which('php'):
            self.skipTest('php fehlt')
        # Die Basis öffnet die Datei, stellt sie um und findet den Patienten auch über die Nummer ohne Vorwahl.
        code = ('require ' + json.dumps(str(ROOT / 'core/php/Verzeichnis.php')) + '; $v = Praxisherz\\Core\\Verzeichnis::class; $v::$ordner = '
                + json.dumps(str(self.t / 'patienten')) + '; $v::$nurLesen = false; $v::zuruecksetzen(); $p = $v::nachNummer("1234567");'
                + ' echo json_encode([$v::stand()["patienten"], $p["nachname"] ?? null, $v::eintrag(1)["quelle"] ?? null, $v::einstellungen()["ortsvorwahl"]]);')
        r = subprocess.run(['php', '-r', code], capture_output=True, text=True, timeout=60)
        self.assertEqual(r.stderr, '')
        self.assertEqual(json.loads(r.stdout), [1, 'Mustermann', 't2med', '030'])

    def test_ortsvorwahl_ungueltig(self):
        self.telefonbuch(ortsvorwahl='12').close()
        self.p.ordner()
        self.assertTrue(self.p.uebernehmen())
        neu = sqlite3.connect(self.t / 'patienten' / 'patienten.sqlite')
        self.assertIsNone(neu.execute("SELECT v FROM meta WHERE k = 'ortsvorwahl'").fetchone())
        neu.close()


if __name__ == '__main__':
    unittest.main()
