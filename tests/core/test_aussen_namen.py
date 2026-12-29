"""Test: Der frühere Programmname taucht nirgends mehr auf (Wunsch des Nutzers 12.12.2026: „alles kienzle entfernen“) – weder nach außen
(Kennung beim SIP-Anbieter, User-Agent) noch intern (Dienste, Benutzer, Ordner, Namensräume, Kopfzeilen).

Ausgenommen sind nur: die mitgenutzte Bibliothek Kienzlefon (eigener Ordner, MIT; ihr Name darf stehen), die Lizenzhinweise, die Angaben
zur Herkunft des Moduls Doku (nur in HERKUNFT.md und THIRD_PARTY_NOTICES.md), die
Release-Notizen (Geschichte) und das Aufräumen alter Agents unter Windows.
"""
import re
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
# Dateien, die den alten Namen nennen dürfen.
AUSNAHMEN = {'LICENSE', 'core/LICENSE', 'modules/kasse/LICENSE',
             'core/client/install-windows.ps1', 'core/client/deinstallieren.ps1', 'tests/core/test_windows_skripte.py',
             'tests/core/test_aussen_namen.py'}
# Wörter, die den alten Namen enthalten und bleiben: fremde Produkte, Personen, das frühere Repository des Nutzers.
ERLAUBT = re.compile(r'kienzlefon|kienzlefax|kienzlezeit|thomas kienzle|kienzle-suite-beta', re.I)
QUELLE = re.compile(r'kienzledoku', re.I)      # Vorbild des Moduls Doku (MIT): nur dort, wo die Herkunft steht
QUELLE_IN = ('HERKUNFT.md', 'THIRD_PARTY_NOTICES.md')
ENDUNGEN = ('.py', '.php', '.go', '.ps1', '.js', '.sh', '.css', '.html', '.md', '.toml', '.json', '.conf', '.service', '.timer', '.path',
            '.yml', '.yaml', '.txt', '.command', '.cfg', '.sql', '.nft', '.lock', '.pem', '.example', '.issue')


def ausgenommen(name: str) -> bool:
    return name in AUSNAHMEN or name.startswith('modules/telefon/kienzlefon/') or name.endswith('/RELEASE.md') or name == 'docs/RELEASE.md'


class AussenNamen(unittest.TestCase):
    def test_alter_name_nirgends(self):
        dateien = subprocess.run(['git', 'ls-files'], cwd=ROOT, capture_output=True, text=True, check=True).stdout.split()
        treffer = []
        for name in dateien:
            pfad = ROOT / name
            if ausgenommen(name) or not pfad.is_file() or pfad.is_symlink():
                continue
            if 'kienzle' in name.lower() and not name.startswith('modules/telefon/kienzlefon/') and 'kienzlefon' not in name:
                treffer.append(f'{name}: Dateiname')
            if not name.endswith(ENDUNGEN) and '/bin/' not in name and '/lib/' not in name:
                continue
            try:
                text = pfad.read_text(encoding='utf-8')
            except (UnicodeDecodeError, OSError):
                continue
            if name.endswith(QUELLE_IN):
                text = QUELLE.sub('', text)
            for nr, zeile in enumerate(text.splitlines(), 1):
                if 'kienzle' in ERLAUBT.sub('', zeile).lower():
                    treffer.append(f'{name}:{nr}: {zeile.strip()[:100]}')
        self.assertEqual(treffer, [])

    def test_benutzer_heissen_ph(self):
        """Systembenutzer der Module heißen ph-<id>; der frühere Vorsatz ks- bleibt nur den Kassen-Stilen (ks-… = Kasse)."""
        dateien = subprocess.run(['git', 'ls-files', '*.py', '*.php', '*.sh', '*.toml', '*.service', '*.md'], cwd=ROOT, capture_output=True, text=True, check=True).stdout.split()
        muster = re.compile(r'\bks-(core|ablage|nachrichten|ki|libretranslate|telefon|kasse|dokumente|personal|fragebogen|signatur|sono|tasks|qm|homepage|terminzettel|beispiel)\b')
        treffer = [f'{n}:{i}' for n in dateien if not ausgenommen(n) and (ROOT / n).is_file()
                   for i, z in enumerate((ROOT / n).read_text(encoding='utf-8', errors='replace').splitlines(), 1) if muster.search(z)]
        self.assertEqual(treffer, [])


if __name__ == '__main__':
    unittest.main()
