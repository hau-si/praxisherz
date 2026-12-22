"""Auskunft der Module für „Einrichtung → Übersichten“: jedes Modul liefert sie mit leerem Datenordner, und die Basis nimmt jede Zeile an."""
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))
from praxisherz.ueberblick import check_auskunft  # noqa: E402

PFADE = {'kasse': 'PraxisherzKasse', 'telefon': 'PraxisherzTelefon', 'dokumente': 'PraxisherzDokumente', 'personal': 'PraxisherzPersonal',
         'signatur': 'PraxisherzSignatur', 'homepage': 'PraxisherzHomepage',
         'fragebogen': 'PraxisherzFragebogen', 'sono': 'PraxisherzSono', 'tasks': 'PraxisherzTasks', 'qm': 'PraxisherzQm', 'terminzettel': 'PraxisherzTerminzettel'}


def konstante(datei: str, name: str) -> int:
    m = re.search(rf'^{name} = ([0-9* ]+)', (ROOT / datei).read_text(), re.M)
    aus = 1
    for z in m.group(1).split('*'):
        aus *= int(z)
    return aus


@unittest.skipUnless(shutil.which('php'), 'php fehlt')
class Auskunft(unittest.TestCase):
    def auskunft(self, mid: str) -> dict:
        d = tempfile.mkdtemp()
        self.addCleanup(shutil.rmtree, d)
        arg = ''
        if mid == 'kasse':
            arg = "new PraxisherzKasse\\Config(" \
                "PraxisherzKasse\\Config::parse(str_replace('WIRD_BEI_DER_EINRICHTUNG_ERSETZT', str_repeat('a1', 32), " \
                "file_get_contents('modules/kasse/config/praxisherz-kasse.example.toml'))))"
        code = f"require 'modules/{mid}/src/bootstrap.php'; echo json_encode(['auskunft' => {PFADE[mid]}\\Auskunft::sammeln({arg})]);"
        r = subprocess.run(['php', '-r', code], cwd=ROOT, capture_output=True, text=True, timeout=60,
                           env={**os.environ, 'PRAXISHERZ_DATEN': d, 'PRAXISHERZ_SUITE_HILFE': str(ROOT / 'core/php/modul/Praxisherz.php')})
        self.assertEqual(r.returncode, 0, r.stdout + r.stderr)
        return json.loads(r.stdout)

    def test_alle_module(self):
        for ordner in sorted((ROOT / 'modules').iterdir()):
            if ordner.name == 'beispiel' or not (ordner / 'module.toml').is_file():
                continue
            with self.subTest(ordner.name):
                self.assertIn(ordner.name, PFADE, 'neues Modul: src/Auskunft.php anlegen und hier eintragen')
                roh = self.auskunft(ordner.name)
                pfad = re.search(r'^path = "(/[^"]*)"', (ordner / 'module.toml').read_text(), re.M).group(1)
                gut = check_auskunft(json.dumps(roh), pfad)
                for art in ('fristen', 'ki', 'mails'):
                    self.assertEqual(len(gut[art]), len(roh['auskunft'][art]), art)
                    for a, b in zip(gut[art], roh['auskunft'][art], strict=True):
                        self.assertEqual({k: a[k] for k in b}, b, 'Zeile wird von der Basis verändert (Länge, Link)')
                self.assertTrue(gut['fristen'], 'keine Löschfristen genannt')

    def test_telefon_werte(self):
        nach = [z['nach'] for z in self.auskunft('telefon')['auskunft']['fristen']]
        tage = [konstante('modules/telefon/lib/anlage.py', n) for n in ('ERLEDIGT_TAGE', 'TON_TAGE', 'WAHLPROTOKOLL_TAGE')]
        self.assertEqual(nach[:3], [f'{t} Tagen' for t in tage])
        self.assertEqual(konstante('modules/telefon/lib/telefon-ereignisse', 'AUFBEWAHREN') // (366 * 86400), 2)
        self.assertEqual(nach[3], '2 Jahren')

    def test_homepage_werte(self):
        nach = [z['nach'] for z in self.auskunft('homepage')['auskunft']['fristen']]
        plugin = (ROOT / 'modules/homepage/wordpress/praxisherz-hinweise/praxisherz-hinweise.php').read_text()
        tage = [re.search(rf"define\('{n}', (\d+)\)", plugin).group(1) for n in ('PRAXISHERZ_ANFRAGE_TAGE', 'PRAXISHERZ_BEWERBUNG_TAGE')]
        self.assertEqual(nach[:2], [f'{t} Tagen' for t in tage])


if __name__ == '__main__':
    unittest.main()
