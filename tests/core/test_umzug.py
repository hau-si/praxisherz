"""Tests: Umzug einer Installation mit den früheren internen Namen (core/lib/praxisherz/umzug.py) – mit Wegwerfordner und nachgestellten Befehlen."""
import os
import sys
import tempfile
import unittest
from collections import namedtuple
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'core' / 'lib'))
from praxisherz import umzug  # noqa: E402

Konto = namedtuple('Konto', 'pw_name pw_dir')


class Befehle:
    def __init__(self):
        self.aufrufe = []

    def __call__(self, cmd, timeout=300):
        self.aufrufe.append(cmd)
        out = ''
        if cmd[:2] == ['systemctl', 'list-unit-files']:
            out = 'kienzle-core-php.service enabled enabled\nkienzle-update-anwenden.service static -\nkienzle-kasse-php.service enabled enabled\n'
        if cmd[:2] == ['getent', 'group']:
            return umzug.subprocess.CompletedProcess(cmd, 0 if cmd[2] != 'ks-ohne-gruppe' else 2, '', '')
        return umzug.subprocess.CompletedProcess(cmd, 0, out, '')


class UmzugTest(unittest.TestCase):
    def setUp(self):
        self.t = Path(tempfile.mkdtemp(prefix='umzug-'))
        self.befehle = Befehle()
        self.konten = [Konto('ks-core', '/var/lib/kienzle/core'), Konto('ks-kasse', '/var/lib/kienzle/kasse'), Konto('ks-ohne-gruppe', '/var/lib/kienzle/x'),
                       Konto('ks-fremd', '/home/fremd'), Konto('root', '/root')]
        self.u = umzug.Umzug(self.t, run=self.befehle, konten=lambda: self.konten, protokoll=lambda *_: None)
        for d in ('opt/kienzle/core/releases/0.22.0-beta.288', 'opt/kienzle/kasse/releases/2.3.4-beta.126/kasse', 'var/lib/kienzle/core', 'var/lib/kienzle/kasse',
                  'etc/kienzle/module/kasse', 'var/spool/kienzle/ablage/kasse', 'etc/systemd/system', 'etc/tmpfiles.d', 'etc/apparmor.d/local', 'usr/local/sbin',
                  'usr/lib/cups/backend', 'etc/nginx/conf.d'):
            (self.t / d).mkdir(parents=True)
        os.symlink('releases/0.22.0-beta.288', self.t / 'opt/kienzle/core/current')
        os.symlink('/opt/kienzle/kasse/releases/2.3.4-beta.126/kasse', self.t / 'opt/kienzle/kasse/current')
        (self.t / 'opt/kienzle/kasse/releases/2.3.4-beta.126/kasse/module.toml').write_text(
            '[module]\nid = "kasse"\ncore_api = "6"\n[system]\nuser = "ks-kasse"\ndata = "/var/lib/kienzle/kasse"\nservices = ["kienzle-kasse-signatur.path"]\n', encoding='utf-8')
        (self.t / 'etc/kienzle/core/core.json').parent.mkdir(exist_ok=True)
        (self.t / 'etc/kienzle/core/core.json').write_text('{"data_dir": "/var/lib/kienzle/core", "secret_key": "/etc/kienzle/core/secret.key"}', encoding='utf-8')
        (self.t / 'etc/kienzle/module/kasse/php-fpm.conf').write_text(
            'user = ks-kasse\nlisten = /run/kienzle/kasse/web.sock\nphp_admin_value[open_basedir] = /opt/kienzle/kasse/:/var/lib/kienzle/kasse/\n', encoding='utf-8')
        (self.t / 'var/lib/kienzle/kasse/kasse.sqlite').write_bytes(b'SQLite /var/lib/kienzle/kasse bleibt')
        (self.t / 'var/lib/kienzle/kasse/notiz.json').write_text('{"text": "Kienzlefon und kienzlefon bleiben; ks-kasse auch"}', encoding='utf-8')
        for n in ('kienzle-core-php.service', 'kienzle-kasse-php.service', 'kienzle-update-anwenden.service'):
            (self.t / 'etc/systemd/system' / n).write_text('[Service]\n', encoding='utf-8')
        (self.t / 'etc/systemd/system/kienzle-sicherung.timer.d').mkdir()
        (self.t / 'etc/tmpfiles.d/kienzle.conf').write_text('d /run/kienzle\n', encoding='utf-8')
        (self.t / 'etc/tmpfiles.d/kienzle-kasse.conf').write_text('d /run/kienzle/kasse\n', encoding='utf-8')
        (self.t / 'etc/nginx/conf.d/kienzle.conf').write_text('server {}\n', encoding='utf-8')
        (self.t / 'etc/apparmor.d/local/usr.bin.gs').write_text(
            '# eigene Zeile\n# Kienzle-Suite Anfang (automatisch, nicht von Hand ändern)\n/var/lib/kienzle/kasse/** rwk,\n# Kienzle-Suite Ende\n', encoding='utf-8')
        os.symlink('/opt/kienzle/core/current/bin/kienzle-admin', self.t / 'usr/local/sbin/kienzle-admin')
        (self.t / 'usr/lib/cups/backend/kienzle-leer').write_text('#!/bin/sh\n', encoding='utf-8')

    def tearDown(self):
        import shutil
        shutil.rmtree(self.t, ignore_errors=True)

    def test_noetig_und_umgezogen(self):
        self.assertTrue(self.u.noetig())
        self.assertFalse(self.u.umgezogen())
        self.u.vorbereiten()
        self.assertFalse(self.u.noetig())
        self.assertTrue(self.u.umgezogen())

    def test_vorbereiten(self):
        self.u.vorbereiten()
        t = self.t
        # Ordner verschoben, Verweise mit altem Namen stehen, Datenbank unverändert.
        self.assertTrue((t / 'opt/praxisherz/core/releases/0.22.0-beta.288').is_dir())
        self.assertTrue((t / 'opt/kienzle').is_symlink() and (t / 'var/lib/kienzle').is_symlink() and (t / 'etc/kienzle').is_symlink())
        self.assertEqual((t / 'var/lib/praxisherz/kasse/kasse.sqlite').read_bytes(), b'SQLite /var/lib/kienzle/kasse bleibt')
        # Verweise innerhalb umgeschrieben (absolute), relative bleiben.
        self.assertEqual(os.readlink(t / 'opt/praxisherz/kasse/current'), '/opt/praxisherz/kasse/releases/2.3.4-beta.126/kasse')
        self.assertEqual(os.readlink(t / 'opt/praxisherz/core/current'), 'releases/0.22.0-beta.288')
        # Texte nachgezogen: Pfade, Dienste, Benutzer in .conf; „kienzlefon“ bleibt, ks- in .json bleibt. Die installierte Modulfassung
        # bleibt unverändert (ihre Dateien tragen die alten Namen; der Installer ersetzt sie am Ende durch die mitgelieferte).
        toml = (t / 'opt/praxisherz/kasse/releases/2.3.4-beta.126/kasse/module.toml').read_text(encoding='utf-8')
        self.assertIn('user = "ks-kasse"', toml)
        self.assertIn('services = ["kienzle-kasse-signatur.path"]', toml)
        conf = (t / 'etc/praxisherz/module/kasse/php-fpm.conf').read_text(encoding='utf-8')
        self.assertIn('user = ph-kasse', conf)
        self.assertIn('/run/praxisherz/kasse/web.sock', conf)
        self.assertIn('/opt/praxisherz/kasse/:/var/lib/praxisherz/kasse/', conf)
        self.assertIn('"/var/lib/praxisherz/core"', (t / 'etc/praxisherz/core/core.json').read_text(encoding='utf-8'))
        self.assertEqual((t / 'var/lib/praxisherz/kasse/notiz.json').read_text(encoding='utf-8'), '{"text": "Kienzlefon und kienzlefon bleiben; ks-kasse auch"}')
        # Alte Dateien der Basis weg, AppArmor-Abschnitt entfernt, eigene Zeile bleibt.
        for alt in ('etc/systemd/system/kienzle-core-php.service', 'etc/systemd/system/kienzle-sicherung.timer.d', 'etc/tmpfiles.d/kienzle.conf',
                    'etc/tmpfiles.d/kienzle-kasse.conf', 'etc/nginx/conf.d/kienzle.conf', 'usr/local/sbin/kienzle-admin'):
            self.assertFalse((t / alt).exists(), alt)
        self.assertEqual((t / 'etc/apparmor.d/local/usr.bin.gs').read_text(encoding='utf-8'), '# eigene Zeile\n')
        # Befehle: alle Einheiten angehalten außer dem laufenden Updater; Benutzer umbenannt, nur die mit Zuhause unter /var/lib/kienzle.
        stop = next(c for c in self.befehle.aufrufe if c[:2] == ['systemctl', 'stop'])
        self.assertIn('kienzle-core-php.service', stop)
        self.assertNotIn('kienzle-update-anwenden.service', stop)
        self.assertIn(['systemctl', 'disable', 'kienzle-core-php.service', 'kienzle-kasse-php.service', 'kienzle-update-anwenden.service'], self.befehle.aufrufe)
        self.assertIn(['usermod', '-l', 'ph-core', '-d', '/var/lib/praxisherz/core', 'ks-core'], self.befehle.aufrufe)
        self.assertIn(['usermod', '-l', 'ph-kasse', '-d', '/var/lib/praxisherz/kasse', 'ks-kasse'], self.befehle.aufrufe)
        self.assertIn(['groupmod', '-n', 'ph-kasse', 'ks-kasse'], self.befehle.aufrufe)
        self.assertNotIn(['groupmod', '-n', 'ph-ohne-gruppe', 'ks-ohne-gruppe'], self.befehle.aufrufe)
        self.assertFalse(any(c[-1] == 'ks-fremd' for c in self.befehle.aufrufe if c[0] == 'usermod'))
        # Abschluss und Aufräumen
        self.u.abschluss()
        self.assertFalse((t / 'usr/lib/cups/backend/kienzle-leer').exists())
        self.u.aufraeumen()
        self.assertFalse((t / 'opt/kienzle').exists())
        self.assertTrue((t / 'opt/praxisherz').is_dir())

    def test_beide_ordner_vorhanden(self):
        (self.t / 'opt/praxisherz').mkdir()
        with self.assertRaises(RuntimeError):
            self.u.vorbereiten()

    def test_usermod_fehler(self):
        def kaputt(cmd, timeout=300):
            if cmd[0] == 'usermod':
                return umzug.subprocess.CompletedProcess(cmd, 8, '', 'usermod: user ks-core is currently used by process 4711')
            return self.befehle(cmd, timeout)
        u = umzug.Umzug(self.t, run=kaputt, konten=lambda: self.konten, protokoll=lambda *_: None)
        with self.assertRaises(RuntimeError):
            u.vorbereiten()
        self.assertTrue(self.u.noetig())   # nichts verschoben

    def test_alte_pfade(self):
        self.assertEqual(umzug.alte_pfade('/var/lib/praxisherz/sicherung/stand'), '/var/lib/kienzle/sicherung/stand')
        self.assertEqual(umzug.alte_pfade('/etc/praxisherz'), '/etc/kienzle')
        self.assertEqual(umzug.alte_pfade('/tmp/x'), '/tmp/x')
        ziel = self.t / 'zurueck'
        (ziel / 'var/lib/kienzle/core').mkdir(parents=True)
        (ziel / 'etc/kienzle').mkdir(parents=True)
        umzug.wiederhergestellt_nachziehen(ziel)
        self.assertTrue((ziel / 'var/lib/praxisherz/core').is_dir() and (ziel / 'etc/praxisherz').is_dir())
        self.assertFalse((ziel / 'var/lib/kienzle').exists())


if __name__ == '__main__':
    unittest.main()
