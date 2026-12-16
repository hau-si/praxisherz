"""Autoinstall-Seed und Startmenü der Installations-ISO: Aufbau und die Shell-Schnipsel."""
import base64
import io
import subprocess
import sys
import tarfile
import tempfile
import unittest
from pathlib import Path

import yaml

ISO = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ISO))
import erzeugen_seed  # noqa: E402


class Seed(unittest.TestCase):
    def test_autoinstall(self):
        a = yaml.safe_load((ISO / 'seed' / 'autoinstall.yaml').read_text())['autoinstall']
        self.assertEqual(a['version'], 1)
        self.assertEqual(sorted(a['interactive-sections']), ['identity', 'network', 'storage'])
        self.assertEqual(a['keyboard']['layout'], 'de')
        self.assertNotIn('identity', a)   # verlangt sonst ein vorgegebenes Passwort (Abbruch des Installationsprogramms)
        self.assertTrue(a['ssh']['install-server'])
        for c in a['late-commands']:
            if isinstance(c, str) and '\n' in c:
                self.assertEqual(subprocess.run(['bash', '-n'], input=c, text=True, capture_output=True).returncode, 0)

    def test_lizenzabfrage_am_bildschirm(self):
        """Die Erstinstallation fragt auf der ersten Konsole nach dem Lizenzschlüssel; die Adressen des Lizenzservers kommen mit auf das System."""
        text = (ISO / 'seed' / 'autoinstall.yaml').read_text()
        for teil in ('Before=getty@tty1.service', 'StandardInput=tty', 'TTYPath=/dev/tty1', 'StandardError=tty', 'TimeoutStartSec=infinity',
                     '/target/usr/share/praxisherz-iso/lizenz/server.json'):
            self.assertIn(teil, text)
        with tempfile.TemporaryDirectory() as t:
            erzeugen_seed.erzeugen(Path(t))
            daten = (Path(t) / 'user-data').read_text()
        zeile = next(z for z in daten.splitlines() if 'praxisherz-iso/lizenz/server.json' in z and 'base64 -d' in z)
        self.assertIn('lizenz.praxisherz.de', base64.b64decode(zeile.split("'")[1]).decode())

    def test_startzeile_wird_in_optionen_uebersetzt(self):
        a = yaml.safe_load((ISO / 'seed' / 'autoinstall.yaml').read_text())['autoinstall']
        skript = next(c for c in a['late-commands'] if isinstance(c, str) and c.startswith('set -e'))
        for zeile, erwartet in [('quiet autoinstall praxisherz.kanal=stabil ---', '--kanal stabil'),
                                ('x praxisherz.kanal=beta praxisherz.unsigniert=1 praxisherz.zweig=beta', '--kanal beta --unsigniert-erlauben --zweig beta'),
                                ('x praxisherz.kanal=stabil praxisherz.unsigniert=1 praxisherz.vorab=1 ---', '--kanal stabil --unsigniert-erlauben --vorabversion-erlauben')]:
            probe = skript.replace('$(cat /proc/cmdline)', repr(zeile)).replace('/target/etc/praxisherz-erstinstallation.env', '/dev/stdout')
            out = subprocess.run(['bash', '-c', probe], capture_output=True, text=True).stdout
            self.assertIn(erwartet, ' '.join(out.split()))
            self.assertIn('--lokal /usr/share/praxisherz-iso/basis', out)

    def test_mitgelieferte_basis_wird_kopiert(self):
        # Die Basis von der Start-ISO (/praxisherz/basis) kommt ins neue System; fehlt sie, darf die Installation nicht scheitern.
        a = yaml.safe_load((ISO / 'seed' / 'autoinstall.yaml').read_text())['autoinstall']
        kopie = next(c for c in a['late-commands'] if isinstance(c, str) and '/praxisherz/basis/' in c)
        self.assertIn('/target/usr/share/praxisherz-iso/basis/', kopie)
        self.assertTrue(kopie.rstrip().endswith('true'))
        self.assertIn('basis_map=(-map "$BASIS_ORDNER" /praxisherz/basis)', (ISO / 'bauen.sh').read_text())
        self.assertIn('vm/basis_holen.py basis', (ISO.parent / '.github/workflows/iso.yml').read_text())

    def test_user_data_mit_eingebetteten_dateien(self):
        with tempfile.TemporaryDirectory() as t:
            erzeugen_seed.erzeugen(Path(t))
            text = (Path(t) / 'user-data').read_text()
            self.assertTrue(text.startswith('#cloud-config'))
            self.assertNotIn('@@', text)
            a = yaml.safe_load(text)['autoinstall']
            holen = next(c for c in a['late-commands'] if isinstance(c, str) and 'praxisherz-holen' in c and 'base64' in c)
            b64 = holen.split("'")[1]
            self.assertEqual(base64.b64decode(b64), (ISO / 'holen.py').read_bytes())
            keys = next(c for c in a['late-commands'] if isinstance(c, str) and 'tar -xz' in c).split("'")[1]
            names = tarfile.open(fileobj=io.BytesIO(base64.b64decode(keys)), mode='r:gz').getnames()
            self.assertEqual(sorted(names), sorted(p.name for p in (ISO.parent / 'installer' / 'release-keys').glob('*.pem')))
            self.assertIn('instance-id', (Path(t) / 'meta-data').read_text())

    def test_menue_hat_alle_eintraege(self):
        t = (ISO / 'seed' / 'grub.cfg').read_text()
        self.assertEqual(t.count('menuentry'), 3)
        self.assertIn('praxisherz.kanal=beta', t)
        self.assertEqual(t.count('ip=dhcp iso-url=@@ISO_URL@@'), 3)
        # Nie „url=“: cloud-init liest diesen Startparameter ebenfalls und lädt die ganze Ubuntu-ISO (3 GB) in den Speicher,
        # wird dann vom Speicherwächter beendet, und die Installation bleibt stehen (beobachtet mit Ubuntu 26.04.1, 30.11.2026).
        self.assertNotRegex(t, r'(?<![-\w])url=')
        # Vorgabe (erster Eintrag, default=0): Endversion aus main, nicht signiert bzw. Vorabversion nur nach Warnung am Bildschirm.
        self.assertIn('set default=0', t)
        erster = t[t.index('menuentry'):t.index('menuentry', t.index('menuentry') + 1)]
        self.assertIn('praxisherz.kanal=stabil praxisherz.unsigniert=1 praxisherz.vorab=1 ---', erster)
        self.assertNotIn('praxisherz.zweig', erster)

    def test_abschluss_und_ruhige_konsole(self):
        """Am Ende des Installers steht „Erstinstallation OK“; beim ersten Start erscheint die Lizenzabfrage auf leerem Bildschirm."""
        a = yaml.safe_load((ISO / 'seed' / 'autoinstall.yaml').read_text())['autoinstall']
        letzter = a['late-commands'][-1]
        self.assertTrue(letzter.startswith('true <<'))
        self.assertIn('ERSTINSTALLATION OK', letzter)
        self.assertEqual(subprocess.run(['sh', '-c', letzter], capture_output=True).returncode, 0)
        unit = next(c for c in a['late-commands'] if isinstance(c, str) and 'praxisherz-erstinstallation.service <<' in c)
        for teil in ('After=network-online.target cloud-config.service', 'ExecStartPre=-/bin/kill -s RTMIN+21 1',
                     'ExecStartPre=-/bin/dmesg -n 1', 'TTYVTDisallocate=yes', 'Schritt 2 von 2: Lizenzschlüssel'):
            self.assertIn(teil, unit)

    def test_adresse_auf_dem_anmeldebildschirm(self):
        a = yaml.safe_load((ISO / 'seed' / 'autoinstall.yaml').read_text())['autoinstall']
        issue = next(c for c in a['late-commands'] if isinstance(c, str) and 'praxisherz.issue' in c)
        self.assertIn('https://\\4\n', issue)          # agetty ersetzt \4 durch die IPv4-Adresse
        self.assertIn('Name des Servers: \\n.', issue)
        self.assertLess(a['late-commands'].index('mkdir -p /target/etc/issue.d'), a['late-commands'].index(issue))


if __name__ == '__main__':
    unittest.main()
