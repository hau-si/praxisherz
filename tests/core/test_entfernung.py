"""Dienst „Entfernung“ (Lage von Anschriften für Luftlinie und Wegegeldzone): eigener Dienst mit Netz, Rechte, fester Host, Pause nach Fehlern.
Die Abfrage selbst prüft tests/php/entfernung.php gegen einen nachgestellten Server."""
import http.client
import re
import sqlite3
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))
from praxisherz import entfernung as e  # noqa: E402

VORLAGEN = ROOT / 'installer' / 'vorlagen'


class Dienst(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.ordner = Path(tmp.name)
        self.db = sqlite3.connect(self.ordner / 'hausbesuche.sqlite', isolation_level=None)
        self.addCleanup(self.db.close)
        self.db.execute("CREATE TABLE orte (schluessel TEXT PRIMARY KEY, stand TEXT, adresse TEXT, breite REAL, laenge REAL, "
                        "gefunden TEXT DEFAULT '', seit INTEGER, gefragt INTEGER DEFAULT 0, versuche INTEGER DEFAULT 0)")
        self.db.execute('PRAGMA user_version = 2')

    def orte(self, n):
        for i in range(n):
            self.db.execute("INSERT INTO orte (schluessel, stand, adresse, seit) VALUES (?, 'wartet', ?, ?)", (f'k{i}', f'Weg\t{i + 1}\t12345\tMusterstadt', i))

    def test_hoechstens_eine_je_sekunde(self):
        self.orte(4)
        pausen = []
        with mock.patch.object(e, 'fragen', return_value=[]) as f:
            self.assertEqual(e.lauf(self.ordner, schlafen=pausen.append), (4, True))
        self.assertEqual(f.call_count, 4)
        self.assertEqual(pausen, [e.PAUSE] * 4)          # auch nach der letzten
        self.assertGreaterEqual(e.PAUSE, 1)

    def test_ausgeschaltet_mitten_im_lauf(self):
        self.orte(3)
        with mock.patch.object(e, 'fragen', side_effect=lambda t: self.db.execute("DELETE FROM orte WHERE stand = 'wartet'") and []) as f:
            self.assertEqual(e.lauf(self.ordner, schlafen=lambda s: None), (1, True))
        self.assertEqual(f.call_count, 1)

    def test_pause_waechst(self):
        self.orte(1)
        for versuche, pause in ((1, 600), (2, 1200), (5, 9600), (40, 21600)):
            self.db.execute('UPDATE orte SET versuche = ?, gefragt = 1000', (versuche,))
            self.assertEqual(e.wieder_ab(self.db), 1000 + pause)

    def test_fehler_ohne_anschrift(self):
        class Kaputt:
            def request(self, art, pfad, **_):
                raise http.client.InvalidURL(pfad)

            def close(self):
                pass
        with mock.patch.object(e, 'verbindung', Kaputt), self.assertRaises(e.Spaeter) as f:
            e.fragen(('Geheimweg', '1', '12345', 'Musterstadt'))
        self.assertEqual(str(f.exception), '')
        self.assertTrue(f.exception.__suppress_context__)

    def test_fester_host_mit_zertifikat(self):
        c = e.verbindung()
        self.assertIsInstance(c, http.client.HTTPSConnection)
        self.assertEqual((c.host, c.port, c.timeout), ('photon.komoot.io', 443, e.ZEIT))
        self.assertTrue(c._context.check_hostname)
        self.assertNotRegex(e.AGENT.lower(), 'praxis|herz|arzt')

    def test_hausnummer_und_ort(self):
        for a, b, gleich in (('12 A', '12a', True), ('3 – 5', '3-5', True), ('1-3', '13', False),
                             ('12/1', '121', False), ('5 1/2', '5½', True), ('5 1/2', '51/2', False), ('51/2', '512', False)):
            self.assertEqual(e.hausnummer(a) == e.hausnummer(b), gleich, f'{a} {b}')
        for ort, orte, da in (('Musterstadt', ['Musterstadt'], True), ('Musterstadt OT Beispiel', ['Musterstadt'], True), ('Beispiel', ['Musterstadt', 'Beispiel'], True),
                              ('Bergau', ['Au'], False), ('Neustadt a. d. Beispiel', ['Neustadt an der Beispiel'], True), ('Muehldorf', ['Mühldorf am Bach'], True),
                              ('Bad Muster', ['Bad Beispiel'], False), ('Musterstadt', [], False)):
            self.assertEqual(e.im_ort(ort, orte), da, ort)

        def haus(nummer, breite=48.1, **mehr):
            return {'properties': {'countrycode': 'DE', 'street': 'Weg', 'housenumber': nummer, 'postcode': '12345', 'city': 'Musterstadt', **mehr},
                    'geometry': {'coordinates': [11.5, breite]}}
        for gesucht, liste, stand in (('1-3', [haus('13')], 'nicht'), ('1-3', [haus('1')], 'ungefaehr'), ('3', [haus('1-3')], 'ungefaehr'),
                                      ('1-3', [haus('1'), haus('1-3', 48.1001)], 'ok'),
                                      ('5', [haus('')], 'nicht'), ('5', [haus('5', street=None, district='Weg')], 'ok'),
                                      ('5', [haus('5', 'abc')], 'nicht'), ('5', [haus('5', float('nan'))], 'nicht')):
            self.assertEqual(e.treffer(('Weg', gesucht, '12345', 'Musterstadt'), liste)[0], stand, (gesucht, liste))

    def test_alte_datei(self):
        self.orte(1)
        self.db.execute('PRAGMA user_version = 1')
        self.assertEqual(e.lauf(self.ordner), (0, True))
        self.assertEqual(e.lauf(self.ordner / 'fehlt'), (0, True))


class Einbau(unittest.TestCase):
    def test_einheiten(self):
        dienst = (VORLAGEN / 'praxisherz-entfernung.service').read_text()
        self.assertIn('User=ph-core', dienst)
        self.assertRegex(dienst, r'(?m)^RestrictAddressFamilies=AF_UNIX AF_INET AF_INET6$')
        self.assertRegex(dienst, r'(?m)^ReadWritePaths=/var/lib/praxisherz/core$')
        self.assertNotIn('PrivateNetwork=yes', dienst)
        self.assertIn('ExecStart=/opt/praxisherz/core/current/bin/praxisherz-entfernung\n', dienst)
        self.assertTrue((ROOT / 'core/bin/praxisherz-entfernung').stat().st_mode & 0o100)
        pfad = re.search(r'(?m)^PathExists=(.*)$', (VORLAGEN / 'praxisherz-entfernung.path').read_text()).group(1)
        self.assertEqual(pfad, str(e.ORDNER / 'entfernung.anstoss'))
        self.assertIn("'/entfernung.anstoss'", (ROOT / 'core/php/Entfernung.php').read_text())
        inst = (ROOT / 'installer/install.sh').read_text()
        for teil in ('path', 'service', 'timer'):
            self.assertIn(f'"$vorlagen/praxisherz-entfernung.{teil}"', inst)
        self.assertRegex(inst, r'systemctl enable --now [^\n]* praxisherz-entfernung\.path praxisherz-entfernung\.timer ')

    def test_nur_dieser_dienst_fragt(self):
        """Seiten und Module fragen nie selbst; die Lage steht nicht im Patientenverzeichnis, das die Module lesen."""
        for p in [*(ROOT / 'core/php').rglob('*.php'), *(ROOT / 'modules').glob('*/src/*.php'), ROOT / 'core/public/assets/core.js']:
            if p.name != 'EntfernungSeite.php':
                self.assertNotIn('photon.komoot.io', p.read_text(encoding='utf-8'), p.name)
        self.assertNotIn('CREATE TABLE orte', (ROOT / 'core/php/Verzeichnis.php').read_text(encoding='utf-8'))


if __name__ == '__main__':
    unittest.main()
