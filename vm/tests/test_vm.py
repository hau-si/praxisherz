"""Fertige VM (vm/): Dateien für den ersten Start, Passwortabfrage, OVA-Aufbau. Ohne libguestfs (das Bauen selbst prüft der Workflow)."""
import contextlib
import hashlib
import io
import subprocess
import sys
import tarfile
import tempfile
import unittest
import xml.etree.ElementTree as ET
from pathlib import Path
from unittest import mock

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
            self.assertFalse([x for x in liste if 'lizenz' in str(x)])
            self.assertEqual((z / 'etc/praxisherz-erststart.env').read_text(),
                             'PRAXISHERZ_OPTIONEN="--kanal stabil --unsigniert-erlauben --vorabversion-erlauben --ohne-rueckfrage --lokal /usr/share/praxisherz-iso/basis"\n')
            self.assertEqual((z / 'usr/local/sbin/praxisherz-vorbereiten').stat().st_mode & 0o777, 0o755)
            for pfad in ('etc/systemd/system/praxisherz-vorbereiten.service', 'etc/systemd/system/systemd-networkd-wait-online.service.d/10-praxisherz.conf',
                         'etc/default/grub.d/99-praxisherz.cfg'):
                self.assertIn(pfad, liste)
            self.assertFalse((z / 'etc/cloud').exists())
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

    def test_ohne_cloud_init_und_ohne_haenger(self):
        # cloud-init hing beim ersten Start (Meldung des Nutzers 16.12.2026): raus aus dem Abbild, Platte und SSH-Schlüssel macht praxisherz-vorbereiten.
        b = (VM / 'bauen.sh').read_text()
        self.assertIn('apt-get purge -y $ci', b)
        self.assertIn('touch /etc/cloud/cloud-init.disabled', b)
        self.assertIn('systemctl enable praxisherz-vorbereiten.service', b)
        v = (VM / 'erststart/vorbereiten.sh').read_text()
        self.assertEqual(subprocess.run(['bash', '-n', str(VM / 'erststart/vorbereiten.sh')]).returncode, 0)
        for teil in ('growpart', 'resize2fs', 'ssh-keygen -A', 'praxisherz-konto --pruefen'):
            self.assertIn(teil, v)
        d = (VM / 'erststart/praxisherz-vorbereiten.service').read_text()
        self.assertIn('Before=ssh.service ssh.socket praxisherz-erststart.service', d)
        e = (VM / 'erststart/praxisherz-erststart.service').read_text()
        self.assertNotIn('cloud-init', e)
        self.assertIn('--timeout=30', (VM / 'erststart/wait-online.conf').read_text())
        g = (VM / 'erststart/grub.cfg').read_text()
        self.assertIn('modprobe.blacklist=vmwgfx', g)
        gd = (VM / 'erststart/gastdienste.sh').read_text()
        for teil in ('qemu-guest-agent', 'linux-cloud-tools-virtual', 'systemd-detect-virt', 'timeout 600'):
            self.assertIn(teil, gd)
        self.assertIn('After=network-online.target praxisherz-erststart.service', (VM / 'erststart/praxisherz-gastdienste.service').read_text())
        self.assertNotIn('Before=', (VM / 'erststart/praxisherz-gastdienste.service').read_text())
        self.assertEqual(subprocess.run(['bash', '-n', str(VM / 'erststart/gastdienste.sh')]).returncode, 0)     # vmvga (Synology VMM) hing sonst
        self.assertIn('GRUB_TERMINAL=console', g)
        self.assertNotIn('ttyS0', g)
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
        for teil in ('--truncate /etc/machine-id', 'rm -f /etc/ssh/ssh_host_*', 'passwd -l praxisadmin', 'praxisherz-gastdienste.service', 'gpgv', '[ -z "${GITHUB_ACTIONS:-}" ]'):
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

    def test_ohne_release_nur_auf_wunsch_kein_fehler(self):
        import basis_holen
        with tempfile.TemporaryDirectory() as d, mock.patch.object(basis_holen, 'anfrage', return_value=b'[]'), contextlib.redirect_stdout(io.StringIO()) as aus:
            ziel = Path(d) / 'basis'
            with self.assertRaises(SystemExit):
                basis_holen.main([str(ziel)])
            self.assertEqual(basis_holen.main([str(ziel), '--fehlt-erlaubt']), 0)
            self.assertFalse(ziel.exists())
        self.assertIn('::notice::', aus.getvalue())
        with mock.patch.object(basis_holen, 'anfrage', side_effect=OSError('Netz')), self.assertRaises(OSError):
            basis_holen.main(['x', '--fehlt-erlaubt'])

    def test_bauskript_legt_basis_ins_abbild(self):
        s = (VM / 'bauen.sh').read_text()
        self.assertIn('usr/share/praxisherz-iso/basis', s)
        w = (VM.parent / '.github/workflows/vm.yml').read_text()
        self.assertIn('vm/basis_holen.py basis', w)
        self.assertIn('BASIS_ORDNER=', w)


class Konto(unittest.TestCase):
    def test_erzeugen(self):
        p = konto.erzeugen()
        self.assertRegex(p, r'^[a-x2-9]{4}(-[a-x2-9]{4}){3}$')
        self.assertFalse(set(p) & set('01lIoOyz'))
        self.assertNotEqual(p, konto.erzeugen())

    def test_gesperrt(self):
        lauf = lambda ausgabe, code=0: (lambda *a, **k: subprocess.CompletedProcess(a, code, ausgabe, ''))  # noqa: E731
        self.assertTrue(konto.gesperrt(lauf=lauf('praxisadmin L 11/30/2026 0 99999 7 -1\n')))
        self.assertFalse(konto.gesperrt(lauf=lauf('praxisadmin P 11/30/2026 0 99999 7 -1\n')))
        self.assertTrue(konto.gesperrt(lauf=lauf('', 1)))

    def test_setzen_laeuft_ab(self):
        aufrufe = []
        konto.setzen('abcd-efgh-ijkm-npqr', lauf=lambda c, **k: aufrufe.append((c, k.get('input'))))
        self.assertEqual(aufrufe[0], (['chpasswd'], 'praxisadmin:abcd-efgh-ijkm-npqr\n'))
        self.assertNotIn(['passwd', '-e', 'praxisadmin'], [a[0] for a in aufrufe])     # muss nicht geändert werden (17.12.2026)

    def test_ablage_fuer_schluesselblatt(self):
        lauf = lambda h: (lambda *a, **k: subprocess.CompletedProcess(a, 0, f'praxisadmin:{h}:20440:0:99999:7:::\n', ''))  # noqa: E731
        with tempfile.TemporaryDirectory() as d:
            ziel, hinweis = Path(d) / 'w.json', Path(d) / 'x.issue'
            konto.ablegen('abcd-efgh-ijkm-npqr', ziel, lauf=lauf('$y$alt'))
            konto.hinweis_schreiben('abcd-efgh-ijkm-npqr', hinweis)
            self.assertEqual(ziel.stat().st_mode & 0o777, 0o600)
            self.assertTrue(konto.pruefen(ziel, hinweis, lauf=lauf('$y$alt')))
            self.assertTrue(ziel.exists() and hinweis.exists())
            self.assertFalse(konto.pruefen(ziel, hinweis, lauf=lauf('$y$neu')))     # von Hand geändert
            self.assertFalse(ziel.exists() or hinweis.exists())

    def test_ohne_eingabe(self):
        gesetzt, texte = [], []
        alt = konto.gesperrt, konto.setzen, konto.hinweis_schreiben
        konto.gesperrt = lambda: True
        konto.setzen = gesetzt.append
        konto.hinweis_schreiben = lambda p: None
        alt_ablegen = konto.ablegen
        konto.ablegen = lambda p: None
        try:
            self.assertEqual(konto.main(ausgabe=lambda t, end='\n': texte.append(t), argv=[]), 0)
        finally:
            konto.gesperrt, konto.setzen, konto.hinweis_schreiben = alt
            konto.ablegen = alt_ablegen
        self.assertEqual(len(gesetzt), 1)
        self.assertTrue(any(gesetzt[0] in t for t in texte))

    def test_hinweis_nur_fuer_root(self):
        with tempfile.TemporaryDirectory() as d:
            z = Path(d) / 'issue.d/x.issue'
            konto.hinweis_schreiben('abcd-efgh-ijkm-npqr', z)
            self.assertEqual(z.stat().st_mode & 0o777, 0o600)
            self.assertIn('abcd-efgh-ijkm-npqr', z.read_text())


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
