"""Test: Das Mac-Paket entfernt die Quarantäne-Kennzeichnung und erklärt den Start ohne Apple-Signatur (core/client/install-macos.command,
LIESMICH aus core/php/Starter.php). macOS gibt es in der Testumgebung nicht, daher nur eine Prüfung der Texte."""
import re
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]


class MacPaket(unittest.TestCase):
    def test_quarantaene_vor_dem_kopieren_und_am_ziel(self):
        s = (ROOT / 'core' / 'client' / 'install-macos.command').read_text(encoding='utf-8')
        erst = s.index('xattr -dr com.apple.quarantine .')
        self.assertLess(erst, s.index('place "$asset"'))
        self.assertLess(s.index('shasum -a 256'), s.index('place "$asset"'))   # Prüfsumme vor dem Einrichten
        self.assertIn('xattr -d com.apple.quarantine "$prog"', s)
        self.assertRegex(s, r'codesign --force --sign - "\$prog"')
        # Agent wie unter Windows: Dienst (root), Symbol in der Menüleiste, Zertifikat im Systemschlüsselbund, Anmeldung beim Server.
        for teil in ('de.praxisherz.agent', '--dienst', 'de.praxisherz.symbol', '--tray', 'launchctl bootstrap system',
                     '/Library/Keychains/System.keychain', '--anmelden', 'deinstallieren-macos.command'):
            self.assertIn(teil, s)
        self.assertIn('xattr -dr com.apple.quarantine "$app"', s)

    def test_anleitung_ohne_rechtsklick_oeffnen(self):
        s = (ROOT / 'core' / 'php' / 'Starter.php').read_text(encoding='utf-8')
        mac = re.search(r"'macos' => \[\"Die ZIP-Datei(.*?)\],\n", s, re.S).group(1)
        self.assertIn('bash ', mac)
        self.assertIn('Dennoch öffnen', mac)
        self.assertNotIn('Rechtsklick → „Öffnen“', mac)
        self.assertIn('Menüleiste', mac)
        self.assertIn("'deinstallieren-macos.command'", s)


if __name__ == '__main__':
    unittest.main()
