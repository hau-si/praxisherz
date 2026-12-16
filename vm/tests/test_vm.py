"""Fertige VM (vm/): Dateien für den ersten Start, Passwortabfrage, OVA-Aufbau. Ohne libguestfs (das Bauen selbst prüft der Workflow)."""
import hashlib
import subprocess
import sys
import tarfile
import tempfile
import unittest
import xml.etree.ElementTree as ET
from pathlib import Path

import yaml

VM = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(VM))
sys.path.insert(0, str(VM / 'erststart'))
import dateien  # noqa: E402
import konto  # noqa: E402
import ova  # noqa: E402


class Dateien(unittest.TestCase):
    def test_baum(self):
        with tempfile.TemporaryDirectory() as d:
            liste = dateien.erzeugen(Path(d))
            z = Path(d)
            self.assertEqual((z / 'usr/local/sbin/praxisherz-holen').read_bytes(), (VM.parent / 'iso/holen.py').read_bytes())
            self.assertEqual((z / 'usr/local/sbin/praxisherz-konto').stat().st_mode & 0o777, 0o755)
            self.assertEqual((z / 'etc/netplan/01-praxisherz.yaml').stat().st_mode & 0o777, 0o600)
            self.assertTrue(list((z / 'usr/share/praxisherz-iso/release-keys').glob('*.pem')))
            self.assertIn('usr/share/praxisherz-iso/lizenz/server.json', liste)
            self.assertEqual((z / 'etc/praxisherz-erststart.env').read_text(),
                             'PRAXISHERZ_OPTIONEN="--kanal stabil --unsigniert-erlauben --vorabversion-erlauben --lokal /usr/share/praxisherz-iso/basis"\n')
        with tempfile.TemporaryDirectory() as d:
            dateien.erzeugen(Path(d), 'beta')
            self.assertIn('--unsigniert-erlauben', (Path(d) / 'etc/praxisherz-erststart.env').read_text())
        with self.assertRaises(SystemExit):
            dateien.optionen('main')

    def test_dienst(self):
        t = (VM / 'erststart/praxisherz-erststart.service').read_text()
        for teil in ('ConditionPathExists=!/var/lib/praxisherz/core/core.sqlite', 'Before=getty@tty1.service', 'StandardInput=tty',
                     'ExecStartPre=/usr/bin/python3 /usr/local/sbin/praxisherz-konto', 'EnvironmentFile=/etc/praxisherz-erststart.env', 'praxisherz-holen $PRAXISHERZ_OPTIONEN'):
            self.assertIn(teil, t)

    def test_cloud_init_und_netz(self):
        c = yaml.safe_load((VM / 'erststart/99-praxisherz.cfg').read_text())
        self.assertEqual(c['datasource_list'], ['None'])
        self.assertEqual(c['network'], {'config': 'disabled'})
        self.assertEqual(c['users'], [])
        n = yaml.safe_load((VM / 'erststart/01-praxisherz.yaml').read_text())
        self.assertTrue(n['network']['ethernets']['alle']['dhcp4'])

    def test_bauskript(self):
        s = (VM / 'bauen.sh').read_text()
        self.assertEqual(subprocess.run(['bash', '-n', str(VM / 'bauen.sh')]).returncode, 0)
        # Jede VM bekommt beim ersten Start eigene Kennungen; ohne Signaturprüfung nur außerhalb von GitHub.
        # Ohne serielle Konsole: Das Cloud-Abbild schreibt sonst auf ttyS0, und ohne serielle Schnittstelle (OVA) startet die VM
        # in VirtualBox/VMware extrem langsam oder hängt (Meldung des Nutzers 16.12.2026, Start bei 434 s, „Starting systemd-journald“).
        self.assertIn('console=ttyS0', s)
        self.assertIn('update-grub', s)
        for teil in ('--truncate /etc/machine-id', 'rm -f /etc/ssh/ssh_host_*', 'passwd -l praxisadmin', 'gpgv', '[ -z "${GITHUB_ACTIONS:-}" ]'):
            self.assertIn(teil, s)


class Basis(unittest.TestCase):
    def test_auswahl_wie_beim_ersten_start(self):
        sys.path.insert(0, str(VM))
        import basis_holen
        r = [{'tag_name': 'core-v0.22.0-beta.9', 'prerelease': True, 'draft': False, 'assets': []},
             {'tag_name': 'kasse-v2.0.0', 'prerelease': False, 'draft': False, 'assets': []}]
        self.assertEqual(basis_holen.waehlen(r, 'stabil')['tag_name'], 'core-v0.22.0-beta.9')      # ohne Endversion die neueste Vorabversion
        r.append({'tag_name': 'core-v0.21.9', 'prerelease': False, 'draft': False, 'assets': []})
        self.assertEqual(basis_holen.waehlen(r, 'stabil')['tag_name'], 'core-v0.21.9')
        with self.assertRaises(SystemExit):
            basis_holen.waehlen([], 'stabil')

    def test_bauskript_legt_basis_ins_abbild(self):
        s = (VM / 'bauen.sh').read_text()
        self.assertIn('usr/share/praxisherz-iso/basis', s)
        w = (VM.parent / '.github/workflows/vm.yml').read_text()
        self.assertIn('vm/basis_holen.py basis', w)
        self.assertIn('BASIS_ORDNER=', w)


class Konto(unittest.TestCase):
    def test_pruefen(self):
        self.assertEqual(konto.pruefen('Wiesen-Blume-7', 'Wiesen-Blume-7'), '')
        self.assertIn('nicht überein', konto.pruefen('Wiesen-Blume-7', 'Wiesen-Blume-8'))
        self.assertIn('mindestens', konto.pruefen('kurz', 'kurz'))
        self.assertTrue(konto.pruefen(' Wiesen-Blume-7', ' Wiesen-Blume-7'))
        self.assertTrue(konto.pruefen('Wiesen:Blume-7', 'Wiesen:Blume-7'))

    def test_gesperrt(self):
        lauf = lambda ausgabe, code=0: (lambda *a, **k: subprocess.CompletedProcess(a, code, ausgabe, ''))  # noqa: E731
        self.assertTrue(konto.gesperrt(lauf=lauf('praxisadmin L 11/30/2026 0 99999 7 -1\n')))
        self.assertFalse(konto.gesperrt(lauf=lauf('praxisadmin P 11/30/2026 0 99999 7 -1\n')))
        self.assertTrue(konto.gesperrt(lauf=lauf('', 1)))

    def test_abfrage(self):
        eingaben = iter(['kurz', 'kurz', 'Wiesen-Blume-7', 'Wiesen-Blume-7'])
        gesetzt, texte = [], []
        alt_g, alt_s = konto.gesperrt, konto.setzen
        konto.gesperrt = lambda: True
        konto.setzen = lambda p: gesetzt.append(p)
        try:
            self.assertEqual(konto.main(eingabe=lambda _t: next(eingaben), ausgabe=texte.append), 0)
        finally:
            konto.gesperrt, konto.setzen = alt_g, alt_s
        self.assertEqual(gesetzt, ['Wiesen-Blume-7'])
        self.assertTrue(any('mindestens' in t for t in texte))


class Ova(unittest.TestCase):
    def test_aufbau(self):
        with tempfile.TemporaryDirectory() as d:
            platte = Path(d) / 'p.vmdk'
            platte.write_bytes(b'KDMV' + b'\0' * 1000)
            ziel = Path(d) / 'x.ova'
            ova.bauen(platte, 50 * 1024**3, ziel, version='0.22.0-beta.1')
            with tarfile.open(ziel) as t:
                namen = t.getnames()
                self.assertEqual(namen, ['praxisherz.ovf', 'praxisherz-platte1.vmdk', 'praxisherz.mf'])   # .ovf zuerst, .mf zuletzt
                beschreibung = t.extractfile('praxisherz.ovf').read()
                mf = t.extractfile('praxisherz.mf').read().decode()
            self.assertIn(f'SHA256(praxisherz.ovf)= {hashlib.sha256(beschreibung).hexdigest()}', mf)
            self.assertIn(f'SHA256(praxisherz-platte1.vmdk)= {hashlib.sha256(platte.read_bytes()).hexdigest()}', mf)
            x = ET.fromstring(beschreibung)
            ns = {'o': 'http://schemas.dmtf.org/ovf/envelope/1', 'r': 'http://schemas.dmtf.org/wbem/wscim/1/cim-schema/2/CIM_ResourceAllocationSettingData'}
            disk = x.find('o:DiskSection/o:Disk', ns)
            self.assertEqual(disk.get('{http://schemas.dmtf.org/ovf/envelope/1}capacity'), str(50 * 1024**3))
            werte = {i.find('r:ResourceType', ns).text: i.find('r:VirtualQuantity', ns) for i in x.iter('{http://schemas.dmtf.org/ovf/envelope/1}Item')}
            self.assertEqual(werte['3'].text, '4')
            self.assertEqual(werte['4'].text, '8192')


if __name__ == '__main__':
    unittest.main()
