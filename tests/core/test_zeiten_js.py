"""Gleiche Regeln für Zeitangaben im Browser (core.js, zeitenNormal) und auf dem Server (Zeiten::fenster): freie Schreibweisen werden
gleich umgeschrieben, Unsinn wird an beiden Stellen abgelehnt."""
import json
import shutil
import subprocess
import unittest
from pathlib import Path

WURZEL = Path(__file__).resolve().parents[2]
FAELLE = ['8-12, 13-16 uhr', '8 bis 12 Uhr und 14.30–18 h', '08:00-12:00, 14:00-18:00', '8-12/14-18', '', '  ', 'morgens', '14-12', '8-12, 11-13',
          '25-26', '8:60-9', '7-8, 9-10, 11-12, 13-14, 15-16', '0-24']
PHP = r'''require "core/php/Problem.php"; require "core/php/Database.php"; require "core/php/Feiertage.php"; require "core/php/Zeiten.php";
$out = [];
foreach (json_decode($argv[1], true) as $t) { try { $out[] = implode(", ", Praxisherz\Core\Zeiten::fenster($t, "x")); } catch (Praxisherz\Core\Problem $e) { $out[] = null; } }
echo json_encode($out);'''


@unittest.skipUnless(shutil.which('node') and shutil.which('php'), 'node oder php fehlt')
class ZeitenGleich(unittest.TestCase):
    def test_browser_und_server(self):
        js = (WURZEL / 'core/public/assets/core.js').read_text(encoding='utf-8')
        start = js.index('function zeitenNormal(')
        ende = js.index('\n}\n', start) + 3
        node = js[start:ende] + 'console.log(JSON.stringify(' + json.dumps(FAELLE) + '.map(zeitenNormal)));'
        b = json.loads(subprocess.run(['node', '-e', node], capture_output=True, text=True, check=True).stdout)
        s = json.loads(subprocess.run(['php', '-r', PHP, json.dumps(FAELLE)], capture_output=True, text=True, check=True, cwd=WURZEL).stdout)
        self.assertEqual(b, s)
        self.assertEqual(b[0], '08:00-12:00, 13:00-16:00')
        self.assertEqual(b[1], '08:00-12:00, 14:30-18:00')
        self.assertEqual(b[4], '')
        self.assertIsNone(b[6])
        self.assertIsNone(b[10])


if __name__ == '__main__':
    unittest.main()
