"""Test: Was andere Systeme sehen (Kennung beim SIP-Anbieter, User-Agent bei T2med, GitHub, Google …), nennt nie „Kienzle“ (Wunsch des Nutzers 11.12.2026).

Interne Namen (Dienste kienzle-…, Ordner /opt/kienzle, Namensräume) bleiben bewusst; der übernommene Code von Kienzlefon ist ausgenommen.
"""
import re
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
MUSTER = re.compile(r"(user_agent\s*=|User-Agent[\"']?\s*[:=,]|CURLOPT_USERAGENT\s*=>|const AGENT\s*=)[^\n]*kienzle", re.I)


class AussenNamen(unittest.TestCase):
    def test_keine_kennung_mit_kienzle(self):
        dateien = subprocess.run(['git', 'ls-files', '*.py', '*.php', '*.go', '*.ps1', '*.js', '*.sh'], cwd=ROOT, capture_output=True, text=True, check=True).stdout.split()
        treffer = []
        for name in dateien:
            if name.startswith('modules/telefon/kienzlefon/') or '/tests/' in name or name.startswith('tests/'):
                continue
            pfad = ROOT / name
            if not pfad.is_file():
                continue
            for nr, zeile in enumerate(pfad.read_text(encoding='utf-8', errors='replace').splitlines(), 1):
                if MUSTER.search(zeile):
                    treffer.append(f'{name}:{nr}')
        self.assertEqual(treffer, [])


if __name__ == '__main__':
    unittest.main()
