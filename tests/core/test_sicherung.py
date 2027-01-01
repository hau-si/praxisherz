"""Tests für die Datensicherung (core/lib/praxisherz/sicherung.py).

Mit echtem restic, wenn installiert (GitHub Actions im Container ubuntu:26.04), sonst mit tests/core/fake_restic.py.
Ziel ist ein lokaler Ordner bzw. für SMB ein nachgebautes mount. Nur erfundene Daten.
"""
import importlib
import json
import os
import shutil
import sqlite3
import stat
import subprocess
import sys
import tempfile
import threading
import time
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))

import praxisherz.drucker  # noqa: E402

# Die Sicherung fragt den Druckdienst des Rechners nach echten Druckern. Liegt „lpstat“ auf dem Testrechner, ohne dass der
# Druckdienst läuft, scheiterte das und die Tests meldeten einen Hinweis zu viel. Tests fragen nie den echten Druckdienst.
praxisherz.drucker.BIN['lpstat'] = '/nicht-vorhanden/lpstat'
REAL = shutil.which('restic')
RESTIC = REAL or str(ROOT / 'tests' / 'core' / 'fake_restic.py')


class Umgebung(unittest.TestCase):
    def setUp(self):
        self.t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, self.t)
        for d in ('etc/praxisherz/core', 'etc/praxisherz/ca', 'data/core/anfragen', 'repo-eltern', 'anfragen', 'bin'):
            (self.t / d).mkdir(parents=True)
        (self.t / 'etc/praxisherz/core/core.json').write_text('{"hostnames":["praxisherz.example.org"]}')
        (self.t / 'etc/praxisherz/ca/ca.key').write_text('erfundener-ca-schluessel')
        self.db('erste Fassung')
        (self.t / 'data/core/audit.log').write_text('2026-11-22 anna anmelden\n')
        (self.t / 'bin/mount').write_text('#!/bin/sh\necho "$@" >> "$FAKE_MOUNT_LOG"\n'
                                          'cp "$(echo "$@" | sed -n "s/.*credentials=\\([^,]*\\).*/\\1/p")" "$FAKE_MOUNT_LOG.cred" 2>/dev/null\nexit 0\n')
        (self.t / 'bin/umount').write_text('#!/bin/sh\necho "umount $@" >> "$FAKE_MOUNT_LOG"\n')
        for f in ('mount', 'umount'):
            (self.t / 'bin' / f).chmod(0o755)
        env = {'PRAXISHERZ_RESTIC': RESTIC, 'PRAXISHERZ_MOUNT': self.t / 'bin/mount', 'PRAXISHERZ_UMOUNT': self.t / 'bin/umount',
               'PRAXISHERZ_SICHERUNG_ETC': self.t / 'etc/praxisherz/sicherung',
               'PRAXISHERZ_SICHERUNG_STATE': self.t / 'data/sicherung', 'PRAXISHERZ_SICHERUNG_CACHE': self.t / 'cache',
               'PRAXISHERZ_SICHERUNG_REQUEST': self.t / 'anfragen/sicherung.json',
               'PRAXISHERZ_SICHERUNG_PRAXISHERZ_ETC': self.t / 'etc/praxisherz', 'PRAXISHERZ_SICHERUNG_DATA': self.t / 'data',
               'PRAXISHERZ_SICHERUNG_MODULES': self.t / 'data/core/modules.json',
               'PRAXISHERZ_SICHERUNG_ZIELE': self.t / 'etc/praxisherz/verbindungen/konfiguration.json', 'PRAXISHERZ_SICHERUNG_MNT': self.t / 'mnt',
               'PRAXISHERZ_SICHERUNG_QUELLEN': self.t / 'quellen', 'PRAXISHERZ_SSHFS': self.t / 'bin/mount', 'PRAXISHERZ_APT': self.t / 'fehlt',
               'PRAXISHERZ_SICHERUNG_TIMER': self.t / 'timer.d/zeitplan.conf', 'PRAXISHERZ_SYSTEMCTL': self.t / 'fehlt',
               'PRAXISHERZ_SICHERUNG_CA': self.t / 'etc/praxisherz/ca/ca.crt',
               'PRAXISHERZ_WARTUNG': self.t / 'etc/praxisherz/wartungszugang.json', 'PRAXISHERZ_WARTUNG_HINWEIS': self.t / 'issue.d/praxisherz-passwort.issue',
               'PRAXISHERZ_ABLAGE_SCHLUESSEL': self.t / 'data/ablage/.ssh/id_ed25519',
               'PRAXISHERZ_SICHERUNG_UID': os.getuid(), 'PRAXISHERZ_SICHERUNG_CHOWN': '0', 'FAKE_MOUNT_LOG': self.t / 'mount.log'}
        patcher = mock.patch.dict(os.environ, {k: str(v) for k, v in env.items()})
        patcher.start()
        self.addCleanup(patcher.stop)
        import praxisherz.sicherung
        self.s = importlib.reload(praxisherz.sicherung)
        self.s.STOP = {'core': ['true']}
        self.s.START = {'core': ['true']}

    def db(self, text):
        p = self.t / 'data/core/core.sqlite'
        con = sqlite3.connect(p)
        con.execute('CREATE TABLE IF NOT EXISTS t (v TEXT)')
        con.execute('DELETE FROM t')
        con.execute('INSERT INTO t VALUES (?)', (text,))
        con.commit()
        con.close()

    def db_value(self):
        con = sqlite3.connect(self.t / 'data/core/core.sqlite')
        try:
            return con.execute('SELECT v FROM t').fetchone()[0]
        finally:
            con.close()

    def ready(self):
        self.s.setup({'art': 'lokal', 'pfad': str(self.t / 'repo-eltern' / 'repo')}, 'Praxis Beispiel')

    def status(self):
        return json.loads((self.t / 'data/sicherung/status.json').read_text())

    def restore_all(self):
        out = self.t / 'zurueck'
        shutil.rmtree(out, ignore_errors=True)
        with self.s.Repo(self.s.settings()['ziel']) as repo:
            repo.ok('restore', 'latest', '--target', str(out))
        return out


class Einrichten(Umgebung):
    def test_einrichten(self):
        self.ready()
        pw = (self.t / 'etc/praxisherz/sicherung/passwort').read_text().strip()
        self.assertRegex(pw, r'^([A-Za-z2-9]{5}-){7}[A-Za-z2-9]{5}$')
        self.assertEqual(stat.S_IMODE((self.t / 'etc/praxisherz/sicherung/passwort').stat().st_mode), 0o600)
        sheet = (self.t / 'data/sicherung/blatt.html').read_text()
        self.assertIn(pw, sheet)
        self.assertIn(self.s.settings()['repository_id'], sheet)
        self.assertEqual(stat.S_IMODE((self.t / 'data/sicherung/blatt.html').stat().st_mode), 0o640)
        w = self.s.set_status()['warnungen']
        self.assertTrue(any('blatt' in x for x in w) and any('Schnappschüsse am NAS' in x for x in w) and any('fehlt' in x for x in w), w)
        with self.assertRaisesRegex(self.s.Fehler, 'schon eingerichtet'):
            self.ready()

    def test_ziele_pruefen(self):
        ok = self.s.check_target({'art': 'rest', 'url': 'https://nas.example.org:8000/praxisherz', 'benutzer': 'praxisherz', 'passwort': 'x'})
        self.assertEqual(ok['url'], 'https://nas.example.org:8000/praxisherz')
        for bad in ({'art': 'rest', 'url': 'http://nas.example.org'}, {'art': 'rest', 'url': 'https://a@nas.example.org'}, {'art': 'lokal', 'pfad': '/etc/praxisherz'},
                    {'art': 'lokal', 'pfad': 'relativ'}, {'art': 'lokal', 'pfad': '/media/../etc'}, {'art': 'lokal', 'pfad': '/var/lib/praxisherz/x'},
                    {'art': 'ziel', 'id': 'gibtsnicht'}, {'art': 'ftp'}, 'x'):
            with self.subTest(bad), self.assertRaises(self.s.Fehler):
                self.s.check_target(bad)

    def test_smb_nur_waehrend_der_sicherung_eingehaengt(self):
        (self.t / 'etc/praxisherz/verbindungen').mkdir(parents=True)
        (self.t / 'etc/praxisherz/verbindungen/konfiguration.json').write_text(json.dumps({'ablage': [
            {'id': 'nas', 'name': 'NAS', 'art': 'smb', 'host': 'nas.example.org', 'freigabe': 'sicherung', 'ordner': 'Praxisherz', 'benutzer': 'praxisherz',
             'passwort': 'Nas-Passwort-1'}]}))
        self.s.setup({'art': 'ziel', 'id': 'nas', 'ordner': 'restic'}, 'Praxis Beispiel')
        log = (self.t / 'mount.log').read_text()
        self.assertIn('-t cifs //nas.example.org/sicherung', log)
        self.assertIn('vers=3.1.1,seal,sec=ntlmssp', log)
        self.assertNotIn('Nas-Passwort-1', log)                       # Passwort nur in der Zugangsdatei
        self.assertIn('password=Nas-Passwort-1', (self.t / 'mount.log.cred').read_text())
        self.assertIn(f'umount {self.t / "mnt"}', log)
        self.assertTrue((self.t / 'mnt' / 'Praxisherz' / 'restic' / 'config').exists())

    def test_sftp_braucht_serverschluessel(self):
        (self.t / 'etc/praxisherz/verbindungen').mkdir(parents=True)
        (self.t / 'etc/praxisherz/verbindungen/konfiguration.json').write_text(json.dumps({'ablage': [
            {'id': 'nas', 'name': 'NAS', 'art': 'sftp', 'host': 'nas.example.org', 'port': 22, 'ordner': 'praxisherz', 'benutzer': 'praxisherz', 'hostkey': ''}]}))
        with self.assertRaisesRegex(self.s.Fehler, 'nicht bestätigt'):
            self.s.setup({'art': 'ziel', 'id': 'nas'}, 'Praxis Beispiel')


class Sichern(Umgebung):
    def test_sichern_inhalt(self):
        self.ready()
        r = self.s.backup()
        self.assertTrue(r['ok'] and r['snapshot'])
        self.assertFalse((self.t / 'data/sicherung/stand').exists())
        out = self.restore_all()
        stand = out / str(self.t / 'data/sicherung/stand/core/core.sqlite').lstrip('/')
        self.assertTrue(stand.is_file(), 'Stand der Datenbank fehlt in der Sicherung')
        self.assertEqual(sqlite3.connect(stand).execute('SELECT v FROM t').fetchone()[0], 'erste Fassung')
        self.assertTrue((out / str(self.t / 'etc/praxisherz/ca/ca.key').lstrip('/')).is_file(), 'CA fehlt in der Sicherung')
        self.assertTrue((out / str(self.t / 'data/core/audit.log').lstrip('/')).is_file())
        for never in ('etc/praxisherz/sicherung/passwort', 'data/sicherung/blatt.html', 'data/core/core.sqlite'):
            self.assertFalse((out / str(self.t / never).lstrip('/')).exists(), f'{never} gehört nicht in die Sicherung')
        s = self.status()
        self.assertTrue(s['letzte_sicherung']['ok'])
        self.assertFalse(any('36 Stunden' in w or 'fehlt' in w for w in s['warnungen']), s['warnungen'])
        # Platzbedarf je Teil (Wunsch des Nutzers 20.12.2026): die Basis mit Datenbankstand, CA und Protokoll; das Passwort zählt nicht mit
        self.assertGreater(s['platz']['teile']['core'], 0)
        self.assertGreater(s['platz']['zeit'], 0)
        if REAL:
            self.assertGreater(s['platz']['ziel']['belegt'], 0)
            self.assertEqual(s['platz']['ziel']['anzahl'], 1)

    def test_datenbanken_neben_core(self):
        # Erinnerungen, Hausbesuche und „Für den nächsten Kontakt“ liegen neben core.sqlite: als stimmige Kopie in der Sicherung, nie die laufende Datei
        namen = ('recall.sqlite', 'hausbesuche.sqlite', 'kontaktliste.sqlite')
        for n in namen:
            con = sqlite3.connect(self.t / 'data/core' / n)
            con.execute('CREATE TABLE t (v TEXT)')
            con.execute('INSERT INTO t VALUES (?)', (n,))
            con.commit()
            con.close()
        (self.t / 'data/core/besuchsdruck').mkdir()
        (self.t / 'data/core/besuchsdruck/seite-1').write_bytes(b'verschluesselt')          # Bilder der Ausdrucke für Hausbesuche
        self.ready()
        self.assertTrue(self.s.backup()['ok'])
        out = self.restore_all()
        self.assertTrue((out / str(self.t / 'data/core/besuchsdruck/seite-1').lstrip('/')).is_file(), 'Ausdrucke gehören in die Sicherung')
        for n in namen:
            stand = out / str(self.t / 'data/sicherung/stand/core' / n).lstrip('/')
            self.assertTrue(stand.is_file(), f'{n} fehlt in der Sicherung')
            self.assertEqual(sqlite3.connect(stand).execute('SELECT v FROM t').fetchone()[0], n)
            self.assertFalse((out / str(self.t / 'data/core' / n).lstrip('/')).exists(), f'{n}: laufende Datei gehört nicht in die Sicherung')

    def test_nie_zwei_zugleich(self):
        """Die zweite wartet; sonst löschte sie den Stand der Datenbanken, den die erste gerade sichert."""
        from praxisherz import update
        gleichzeitig, drin, gesehen = [], [], []

        def _backup(s):
            drin.append(1)
            gleichzeitig.append(len(drin))
            gesehen.append(update.gehalten(self.s.STATE / '.lauf'))
            time.sleep(0.2)
            drin.pop()
            return {'ok': True}
        self.s.STATE.mkdir(parents=True, exist_ok=True)
        with mock.patch.object(self.s, '_backup', _backup), mock.patch.object(self.s, 'settings', lambda: {'ziel': {'art': 'x'}}):
            laeufe = [threading.Thread(target=self.s.backup) for _ in range(2)]
            for t in laeufe:
                t.start()
            for t in laeufe:
                t.join()
        self.assertEqual((gleichzeitig, gesehen), ([1, 1], [True, True]))
        self.assertFalse(update.gehalten(self.s.STATE / '.lauf'))

    def test_handys_nie_in_der_sicherung(self):
        # Gekoppelte Handys („Unterwegs“): Nach dem Zurückspielen wäre ein gesperrtes Handy sonst wieder frei
        for endung in ('', '-journal'):
            (self.t / 'data/core' / f'unterwegs.sqlite{endung}').write_bytes(b'x')
        self.ready()
        self.assertTrue(self.s.backup()['ok'])
        self.assertEqual([str(p) for p in self.restore_all().rglob('unterwegs.sqlite*')], [])

    def test_falsches_passwort(self):
        self.ready()
        (self.t / 'etc/praxisherz/sicherung/passwort').write_text('falsch\n')
        with self.assertRaises(self.s.Fehler):
            self.s.backup()
        s = self.status()
        self.assertFalse(s['letzte_sicherung']['ok'])
        self.assertNotIn('falsch\n', json.dumps(s))
        self.assertTrue(any('fehlgeschlagen' in w for w in s['warnungen']))

    def test_pruefen_probe_aufraeumen(self):
        self.ready()
        self.s.backup()
        self.assertIn('in Ordnung', self.s.check())
        self.assertIn('in Ordnung', self.s.check('5%'))
        self.assertIn('1 Datenbank(en) unversehrt', self.s.probe())
        self.assertIn('entfernt', self.s.forget())
        self.assertEqual(len(self.s.snapshots()), 1)

    @unittest.skipIf(REAL, 'nur mit nachgebautem restic')
    def test_fehler_werden_gemeldet(self):
        self.ready()
        self.s.backup()
        (self.t / 'repo-eltern/repo/kaputt').write_text('x')
        with self.assertRaises(self.s.Fehler):
            self.s.check()
        self.assertTrue(any('Prüfung' in w for w in self.status()['warnungen']))
        log = (self.t / 'repo-eltern/repo/forget.log')
        self.s.forget()
        self.assertIn('--keep-daily 7 --keep-weekly 4 --keep-monthly 12 --keep-yearly 3', log.read_text())
        # Beschädigte Datenbank in der Sicherung: Probe schlägt an.
        snap = next((self.t / 'repo-eltern/repo/snapshots').iterdir())
        next(snap.rglob('core.sqlite')).write_bytes(b'kein sqlite')
        with self.assertRaises(self.s.Fehler):
            self.s.probe()
        self.assertFalse(self.status()['letzte_probe']['ok'])

    def test_restic_grund_verstaendlich(self):
        g = self.s._restic_grund
        fehlt = ('Fatal: repository does not exist: unable to open config file: stat /praxis/x/config: no such file or directory\n'
                 'Is there a repository at the following location?\nsftp:praxis@192.0.2.10:praxis/praxisherz-sicherung\n')
        self.assertIn('keine Sicherung', g(fehlt, 1))
        self.assertNotIn('192.0.2.10', g(fehlt, 1))
        self.assertIn('gesperrt', g('Fatal: unable to create lock in backend: repository is already locked exclusively by PID 1\nstorage ID 1\n'
                                    'the `unlock` command can be used to remove stale locks\n', 1))
        self.assertIn('Passwort', g('Fatal: wrong password or no key found\n', 1))
        self.assertIn('nicht erreichbar', g('Fatal: unable to open repository at sftp:a@b:c: unable to start the sftp session, error: EOF\n', 1))
        self.assertEqual(g('Fatal: etwas Unbekanntes\nzweite Zeile\n', 1), 'Fatal: etwas Unbekanntes')
        self.assertEqual(g('', 3), 'Fehler 3')

    def test_ablauf_nach_alter(self):
        self.ready()
        now = time.time()
        self.assertEqual(self.s.daily(now), ['gesichert', 'aufgeräumt', 'geprüft', 'Probe'])     # erster Lauf: alles
        self.assertEqual(self.status()['letzte_pruefung']['umfang'], '5%')
        self.assertEqual(self.s.daily(now + 86400), ['gesichert'])
        self.assertEqual(self.s.daily(now + 7 * 86400), ['gesichert', 'aufgeräumt', 'geprüft'])
        self.assertEqual(self.status()['letzte_pruefung']['umfang'], 'Struktur')
        self.assertEqual(self.s.daily(now + 28 * 86400), ['gesichert', 'aufgeräumt', 'geprüft', 'Probe'])

    def test_zeitplan(self):
        self.ready()
        self.assertIn('wöchentlich (Mi) um 23:15', self.s.set_schedule({'haeufigkeit': 'woechentlich', 'uhrzeit': '23:15', 'wochentag': 2}))
        self.assertIn('OnCalendar=\nOnCalendar=Wed *-*-* 23:15:00\n', (self.t / 'timer.d/zeitplan.conf').read_text())
        self.s.set_schedule({'haeufigkeit': 'monatlich', 'uhrzeit': '01:05', 'tag': 3})
        self.assertIn('OnCalendar=*-*-03 01:05:00', (self.t / 'timer.d/zeitplan.conf').read_text())
        st = self.s.set_status()
        self.assertEqual(st['zeitplan']['haeufigkeit'], 'monatlich')
        # Warnung „zu alt“ richtet sich nach dem Zeitplan.
        self.s.set_status(letzte_sicherung={'ok': True, 'zeit': int(time.time()) - 5 * 86400})
        self.assertFalse(any('älter' in w for w in self.status()['warnungen']))
        self.s.set_schedule({'haeufigkeit': 'taeglich', 'uhrzeit': '02:30'})
        self.assertTrue(any('älter als 36 Stunden' in w for w in self.s.set_status()['warnungen']))
        for bad in ({'haeufigkeit': 'stuendlich', 'uhrzeit': '01:00'}, {'haeufigkeit': 'taeglich', 'uhrzeit': '24:00'}, {'haeufigkeit': 'monatlich', 'uhrzeit': '01:00', 'tag': 29},
                    {'haeufigkeit': 'woechentlich', 'uhrzeit': '01:00', 'wochentag': 7}, {'haeufigkeit': 'taeglich', 'uhrzeit': '1:00\nOnCalendar=x'}):
            with self.subTest(bad), self.assertRaises(self.s.Fehler):
                self.s.set_schedule(bad)

    def test_ziel_lokal(self):
        # Platzbedarf unter „Übersichten“: liegt die Sicherung auf demselben Datenträger? Unbekannt ist nie „nein“.
        for ziel, soll in ((None, None), ({'art': 'lokal', 'pfad': str(self.t)}, True), ({'art': 'lokal', 'pfad': str(self.t / 'gibtesnicht')}, None),
                           ({'art': 'rest', 'url': 'https://nas.example.org:8000/x'}, False)):
            with self.subTest(ziel), mock.patch.object(self.s, 'settings', return_value={'ziel': ziel}):
                self.assertIs(self.s._ziel_lokal(), soll)
        self.assertIn('ziel_lokal', self.s.set_status())

    def test_benachrichtigung(self):
        (self.t / 'etc/praxisherz/verbindungen').mkdir(parents=True, exist_ok=True)
        (self.t / 'etc/praxisherz/verbindungen/konfiguration.json').write_text(json.dumps({'mail': {
            'host': 'smtp.example.org', 'port': 587, 'sicherheit': 'starttls', 'benutzer': 'p@example.org', 'passwort': 'x', 'absender': 'p@example.org'}, 'ablage': []}))
        self.ready()
        self.assertIn('Empfänger gespeichert', self.s.set_recipients(['it@example.org']))
        with self.assertRaises(self.s.Fehler):
            self.s.set_recipients(['kein-mail'])
        sent = []
        from praxisherz import verbindungen
        with mock.patch.object(verbindungen, '_smtp', lambda c, action: sent.append(c['host'])), \
                mock.patch.object(verbindungen, 'ETC', self.t / 'etc/praxisherz/verbindungen'):
            self.s.daily()
            self.assertEqual(sent, [], 'Mail ohne Fehler')
            (self.t / 'etc/praxisherz/sicherung/passwort').write_text('falsch\n')
            with self.assertRaises(self.s.Fehler):
                self.s.daily()
        self.assertEqual(sent, ['smtp.example.org'])
        self.assertTrue(self.status()['letzte_mail']['ok'])


class Schluesselblatt(Umgebung):
    KEY = '-----BEGIN OPENSSH PRIVATE KEY-----\n' + ('QUJD' * 40 + '\n') * 3 + '-----END OPENSSH PRIVATE KEY-----'

    def test_blatt_mit_ssh_schluessel(self):
        (self.t / 'data/ablage/.ssh').mkdir(parents=True)
        (self.t / 'data/ablage/.ssh/id_ed25519').write_text(self.KEY + '\n')
        (self.t / 'data/ablage/.ssh/id_ed25519.pub').write_text('ssh-ed25519 AAAAerfunden ph-ablage\n')
        (self.t / 'etc/praxisherz/verbindungen').mkdir(parents=True)
        hostkey = 'nas.example.org ssh-ed25519 ' + 'A' * 68
        (self.t / 'etc/praxisherz/verbindungen/konfiguration.json').write_text(json.dumps({'ablage': [
            {'id': 'nas', 'name': 'NAS', 'art': 'sftp', 'host': 'nas.example.org', 'port': 22, 'ordner': 'k', 'benutzer': 'praxisherz', 'hostkey': hostkey}]}))
        self.s.check_target = lambda z: z                      # Ziel ohne echten SFTP-Server
        self.s.settings = lambda: {'ziel': {'art': 'ziel', 'id': 'nas', 'ordner': 'restic'}, 'repository_id': 'abc123'}
        (self.t / 'etc/praxisherz/sicherung').mkdir(parents=True)
        (self.t / 'etc/praxisherz/sicherung/passwort').write_text('aaaaa-bbbbb\n')
        self.assertIn('Schlüsselblatt erzeugt', self.s.new_sheet('Praxis Beispiel'))
        html = (self.t / 'data/sicherung/blatt.html').read_text()
        for part in ('aaaaa-bbbbb', 'BEGIN OPENSSH PRIVATE KEY', 'ssh-ed25519 AAAAerfunden', 'abc123', 'Fingerabdruck des NAS', 'Schlüsselblatt für den Admin'):
            self.assertIn(part, html)

    def test_schluessel_fuer_stiftdaten(self):
        """Der Schlüssel der Stiftdaten steht nur auf dem Blatt; das Modul bekommt den öffentlichen Teil, sobald die Sicherung eingerichtet ist."""
        from praxisherz import stiftschluessel
        self.s.check_target = lambda z: z
        self.s.settings = lambda: {'ziel': {'art': 'lokal', 'pfad': '/mnt/beispiel'}, 'repository_id': 'abc123'}
        self.s.key_section = lambda z: ''
        (self.t / 'etc/praxisherz/sicherung').mkdir(parents=True)
        (self.t / 'etc/praxisherz/sicherung/passwort').write_text('aaaaa-bbbbb\n')
        text, kennung = stiftschluessel.fuer_blatt('aaaaa-bbbbb')
        self.assertRegex(text, r'^([A-Z2-7]{4}-){13}[A-Z2-7]{4}$')
        datei = self.t / 'data/sicherung/stiftdaten.json'
        for _ in range(2):      # ein neues Blatt trägt denselben Schlüssel: alte PDFs bleiben lesbar
            self.s.new_sheet('Praxis Beispiel')
            html = (self.t / 'data/sicherung/blatt.html').read_text()
            self.assertIn(text, html)
            self.assertIn(kennung, html)
        self.assertEqual(json.loads(datei.read_text()), stiftschluessel.fuer_modul('aaaaa-bbbbb'))
        self.assertEqual(stat.S_IMODE(datei.stat().st_mode), 0o644)
        self.assertNotIn(text.replace('-', ''), datei.read_text())
        # Auch ohne neues Blatt (Update einer eingerichteten Sicherung); Gleiches wird nicht neu geschrieben, ohne Sicherung entsteht nichts
        datei.unlink()
        self.s.stift_freigeben()
        vorher = datei.stat().st_ino
        self.s.stift_freigeben()
        self.assertEqual(datei.stat().st_ino, vorher)
        datei.unlink()
        (self.t / 'etc/praxisherz/sicherung/passwort').rename(self.t / 'weg')
        self.s.stift_freigeben()
        self.assertFalse(datei.exists())
        (self.t / 'weg').rename(self.t / 'etc/praxisherz/sicherung/passwort')
        with mock.patch.object(stiftschluessel, 'OPENSSL', '/gibt/es/nicht'), mock.patch('builtins.print'):
            self.assertIn('Schlüsselblatt erzeugt', self.s.new_sheet('Praxis Beispiel'))

    def test_schluessel_vom_blatt_einsetzen(self):
        with self.assertRaises(self.s.Fehler):
            self.s.install_ssh_key('kein Schlüssel')
        with mock.patch.object(self.s.shutil, 'which', lambda n: None):
            self.s.install_ssh_key('  ' + self.KEY.replace('\n', '\r\n') + '\n')
        key = self.t / 'data/ablage/.ssh/id_ed25519'
        self.assertEqual(key.read_text(), self.KEY + '\n')
        self.assertEqual(stat.S_IMODE(key.stat().st_mode), 0o600)

    def test_modul_mit_sicherung(self):
        (self.t / 'data/beispiel').mkdir()
        (self.t / 'data/beispiel/daten.txt').write_text('Modul-Daten')
        registry = {'modules': [{'module': {'id': 'beispiel'}, 'backup': {'paths': [str(self.t / 'data/beispiel')], 'snapshot': None}}]}
        (self.t / 'data/core/modules.json').write_text(json.dumps(registry))
        self.ready()
        self.s.backup()
        (self.t / 'data/beispiel/daten.txt').write_text('verändert')
        (self.t / 'data/beispiel/neu.txt').write_text('neu')
        self.assertIn('wiederhergestellt', self.s.restore_part('latest', 'beispiel', ['true'], ['true']))
        self.assertEqual((self.t / 'data/beispiel/daten.txt').read_text(), 'Modul-Daten')

    def test_netzwerkordner_mit_sichern(self):
        """Sicherung → Umfang (Wunsch des Nutzers 20.12.2026): gewählte Netzwerkordner kommen nur lesend eingehängt mit in die Sicherung –
        nie die Ablage einer Sicherung darin, nie auf das Gerät, auf dem sie selbst liegen; zurück geht es in einen neuen Unterordner."""
        ziele = self.t / 'etc/praxisherz/verbindungen/konfiguration.json'
        ziele.parent.mkdir(parents=True, exist_ok=True)
        ziele.write_text(json.dumps({'ablage': [
            {'id': 'nas', 'name': 'Praxis-NAS', 'art': 'smb', 'host': 'nas.example.org', 'freigabe': 'praxis', 'ordner': 'bilder',
             'benutzer': 'praxisherz', 'passwort': 'erfunden'},
            {'id': 'fern', 'name': 'Zweitspeicher', 'art': 'sftp', 'host': '192.0.2.30', 'port': 22, 'benutzer': 'praxisherz', 'ordner': 'ablage',
             'hostkey': 'x ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIErfundenerSchluesselNurFuerDenTest0000000000000'}]}))
        self.ready()
        self.assertEqual([(n['id'], n['an'], n['erstes'], n['online']) for n in self.s.netzordner()], [('nas', False, True, False), ('fern', False, True, False)])
        for schlecht in (['fremd'], 'nas', [1]):
            with self.assertRaises(self.s.Fehler):
                self.s.dispatch({'action': 'umfang', 'umfang': {}, 'netzordner': schlecht})
        self.assertIn('gespeichert', self.s.dispatch({'action': 'umfang', 'umfang': {}, 'netzordner': ['nas', 'fern']}))
        self.assertEqual([n['an'] for n in self.status()['netzordner']], [True, True])
        # Das nachgebaute „mount“ hängt nichts ein: Die Ordner liegen einfach an der Stelle, an der sie eingehängt wären.
        bilder = self.t / 'quellen/nas/bilder'
        (bilder / '4711').mkdir(parents=True)
        (bilder / '4711/bild.jpg').write_text('Sonobild')
        for n in ('data', 'index', 'keys', 'snapshots'):
            (bilder / 'alte-sicherung' / n).mkdir(parents=True)
        (bilder / 'alte-sicherung/config').write_text('restic')
        (bilder / 'alte-sicherung/data/gross').write_text('nie sichern')
        (self.t / 'quellen/fern').mkdir(parents=True)
        (self.t / 'quellen/fern/brief.pdf').write_text('Befund')
        r = self.s.backup()
        self.assertEqual(r['hinweise'], [])
        log = (self.t / 'mount.log').read_text()
        self.assertIn('-t cifs //nas.example.org/praxis ' + str(self.t / 'quellen/nas') + ' -o ro,credentials=', log)
        self.assertIn('praxisherz@192.0.2.30:ablage ' + str(self.t / 'quellen/fern') + ' -F /dev/null -o ro,port=22,', log)
        self.assertIn('umount ' + str(self.t / 'quellen/nas'), log)
        out = self.restore_all()
        self.assertEqual((out / str(bilder).lstrip('/') / '4711/bild.jpg').read_text(), 'Sonobild')
        self.assertEqual((out / str(self.t / 'quellen/fern').lstrip('/') / 'brief.pdf').read_text(), 'Befund')
        self.assertFalse((out / str(bilder).lstrip('/') / 'alte-sicherung').exists())
        self.assertEqual(self.status()['platz']['teile']['netz-nas'], len('Sonobild'))
        # Zurückholen: neuer Unterordner im Netzwerkordner, Vorhandenes bleibt.
        (bilder / '4711/bild.jpg').write_text('später verändert')
        zurueck = self.t / 'quellen/nas-zurueck/bilder'
        zurueck.mkdir(parents=True)
        self.assertIn('zurückgeholt', self.s.dispatch({'action': 'netz-zurueck', 'id': 'nas'}))
        self.assertEqual([p.read_text() for p in zurueck.glob('aus-sicherung-*/4711/bild.jpg')], ['Sonobild'])
        self.assertIn('-o rw,credentials=', (self.t / 'mount.log').read_text())
        with self.assertRaises(self.s.Fehler):
            self.s.dispatch({'action': 'netz-zurueck', 'id': 'fremd'})
        # Liegt die Sicherung auf demselben Gerät, kommt der Ordner dort nicht mit (kein Gewinn) – nur in eine zweite Sicherung woanders.
        self.s._write(self.t / 'etc/praxisherz/sicherung/einstellungen.json', {**self.s.settings(), 'ziel': {'art': 'ziel', 'id': 'nas', 'ordner': 'sicherung'}}, 0o600)
        self.assertEqual([(n['id'], n['erstes']) for n in self.s.netzordner()], [('nas', False), ('fern', True)])
        with self.s.Quellen([]) as q:
            self.assertEqual(q.fuer(self.s.settings()['ziel'])[0], [str(self.t / 'quellen/fern')])
            self.assertEqual(q.fuer(None), ([str(bilder), str(self.t / 'quellen/fern')], [str(bilder / 'alte-sicherung')]))

    def test_netzwerkordner_fehlt_sicherung_laeuft_weiter(self):
        ziele = self.t / 'etc/praxisherz/verbindungen/konfiguration.json'
        ziele.parent.mkdir(parents=True, exist_ok=True)
        nas = {'id': 'nas', 'name': 'Praxis-NAS', 'art': 'smb', 'host': 'nas.example.org', 'freigabe': 'praxis', 'ordner': 'bilder', 'gast': True}
        ziele.write_text(json.dumps({'ablage': [nas]}))
        self.ready()
        self.s.dispatch({'action': 'umfang', 'umfang': {}, 'netzordner': ['nas']})
        r = self.s.backup()
        self.assertTrue(r['ok'])
        self.assertIn('Netzwerkordner „Praxis-NAS“ nicht gesichert', r['hinweise'][0])

    def test_umfang_ausnahmen_und_waehlbare_teile(self):
        """Sicherung → Umfang (Wunsch des Nutzers 20.12.2026): „exclude“ kommt nie mit, „optional“ nur, wenn eingeschaltet (Vorgabe des Moduls)."""
        d = self.t / 'data/beispiel'
        for n in ('daten', 'firmware', 'ton'):
            (d / n).mkdir(parents=True)
            (d / n / 'x.txt').write_text(n)
        registry = {'modules': [{'module': {'id': 'beispiel'}, 'backup': {'paths': [str(d)], 'snapshot': None, 'exclude': [str(d / 'firmware')],
                                                                        'optional': [{'id': 'ton', 'label': 'Ton', 'paths': [str(d / 'ton')], 'default': False}]}}]}
        (self.t / 'data/core/modules.json').write_text(json.dumps(registry))
        self.ready()
        _, excludes, _ = self.s.prepare()
        self.assertIn(str(d / 'firmware'), excludes)
        self.assertIn(str(d / 'ton'), excludes)
        self.assertIn('gespeichert', self.s.dispatch({'action': 'umfang', 'umfang': {'beispiel': {'ton': True}}}))
        pfade, excludes, _ = self.s.prepare()
        self.assertNotIn(str(d / 'ton'), excludes)
        # Protokoll der Mitarbeiterkarten (7 Tage) nie, das Änderungsprotokoll daneben immer
        self.assertIn(str(self.t / 'data/core/karten-protokoll'), excludes)
        self.assertIn(str(self.t / 'data/core'), pfade)
        self.assertNotIn(str(self.t / 'data/core/audit.log'), excludes)
        self.assertEqual(self.status()['umfang'], {'beispiel': {'ton': True}})
        for schlecht in ({'fremd': {}}, {'beispiel': {'firmware': True}}, {'beispiel': {'ton': 'ja'}}):
            with self.assertRaises(self.s.Fehler):
                self.s.dispatch({'action': 'umfang', 'umfang': schlecht})


class Wiederherstellen(Umgebung):
    def test_auskunft(self):
        """Unterschriebene Auskünfte (PDFs neben dem Verzeichnis) kommen mit und beim Zurückspielen zusammen mit der Datenbank zurück."""
        self.ready()
        ordner = self.t / 'data/patienten/auskunft'
        ordner.mkdir(parents=True, mode=0o700)
        db = self.t / 'data/patienten/patienten.sqlite'
        con = sqlite3.connect(db)
        con.execute('CREATE TABLE auskunft (datei TEXT)')
        con.execute("INSERT INTO auskunft VALUES ('aa')")
        con.commit()
        con.close()
        (ordner / 'aa.pdf').write_text('%PDF-1.4 erfunden')
        (ordner / 'aa.pdf').chmod(0o600)
        self.s.backup()
        (ordner / 'aa.pdf').unlink()
        (ordner / 'bb.pdf').write_text('später')
        self.s.restore_part('latest', 'core', ['true'], ['true'])
        self.assertEqual([p.name for p in ordner.iterdir()], ['aa.pdf'])
        self.assertEqual((ordner / 'aa.pdf').read_text(), '%PDF-1.4 erfunden')
        self.assertEqual(stat.S_IMODE((ordner / 'aa.pdf').stat().st_mode), 0o600)
        con = sqlite3.connect(db)
        self.assertEqual(con.execute('SELECT datei FROM auskunft').fetchall(), [('aa',)])
        con.close()
        # Totalausfall: ganze Wiederherstellung
        pw = (self.t / 'etc/praxisherz/sicherung/passwort').read_text().strip()
        shutil.rmtree(self.t / 'data/patienten')
        (self.t / 'data/core/core.sqlite').unlink()
        self.s.full_restore({'art': 'lokal', 'pfad': str(self.t / 'repo-eltern' / 'repo')}, pw)
        self.assertEqual((ordner / 'aa.pdf').read_text(), '%PDF-1.4 erfunden')
        self.assertTrue(db.is_file())
        # Rechte danach: Module lesen das Verzeichnis, die PDFs nur die Basis
        (ordner / 'aa.pdf').chmod(0o644)
        besitz = {}
        with mock.patch.dict(os.environ, {'PRAXISHERZ_SICHERUNG_CHOWN': '1'}), mock.patch.object(self.s.grp, 'getgrnam'), \
                mock.patch.object(self.s.shutil, 'chown', side_effect=lambda p, u, g: besitz.update({Path(p).name: (u, g)})):
            self.s._patienten_rechte()
        self.assertEqual(besitz, {'patienten': ('ph-core', 'ph-patienten'), 'patienten.sqlite': ('ph-core', 'ph-patienten'),
                                  'auskunft': ('ph-core', 'ph-core'), 'aa.pdf': ('ph-core', 'ph-core')})
        self.assertEqual([stat.S_IMODE(p.stat().st_mode) for p in (ordner, ordner / 'aa.pdf', db)], [0o700, 0o600, 0o640])

    def test_basis(self):
        self.ready()
        self.s.backup()
        self.db('spätere Fassung')
        (self.t / 'data/core/core.sqlite-wal').write_text('alt')
        # Das Modulverzeichnis beschreibt, was jetzt installiert ist: es bleibt stehen (und damit bei root), sonst lesen es die root-Dienste nicht mehr.
        verzeichnis = self.t / 'data/core/modules.json'
        vorher = verzeichnis.read_text() if verzeichnis.is_file() else None
        if vorher is not None:
            verzeichnis.write_text(vorher + '\n')
        msg = self.s.restore_part('latest', 'core', ['true'], ['true'])
        self.assertIn('wiederhergestellt', msg)
        if vorher is not None:
            self.assertEqual(verzeichnis.read_text(), vorher + '\n')
        self.assertEqual(self.db_value(), 'erste Fassung')
        self.assertFalse((self.t / 'data/core/core.sqlite-wal').exists())
        self.assertTrue((self.t / 'data/core/anfragen').is_dir())
        with self.assertRaises(self.s.Fehler):
            self.s.restore_part('../x', 'core', [], [])
        with self.assertRaises(self.s.Fehler):
            self.s.restore_part('latest', 'gibtsnicht', [], [])


class ModulDaten(Umgebung):
    """Datenbanken der Module kommen als stimmige Kopie in die Sicherung und beim Zurückspielen an ihren Platz; Abbrüche verlieren nichts."""

    def setUp(self):
        super().setUp()
        self.d = self.t / 'data/beispiel'
        (self.d / 'spool').mkdir(parents=True)
        (self.d / 'unter/ton').mkdir(parents=True)
        (self.d / 'unter/text.txt').write_text('alt')
        (self.d / 'unter/ton/a.wav').write_text('Aufnahme')
        self.con = sqlite3.connect(self.d / 'beispiel.db')
        self.addCleanup(self.con.close)
        self.con.executescript('PRAGMA journal_mode=WAL; PRAGMA wal_autocheckpoint=0; CREATE TABLE t (v TEXT);')
        self.wert('gesichert')
        (self.d / 'falsch.db').write_text('keine Datenbank')
        registry = {'modules': [{'module': {'id': 'beispiel'}, 'backup': {'paths': [str(self.d)], 'snapshot': None, 'exclude': [str(self.d / 'unter/ton')]}}]}
        (self.t / 'data/core/modules.json').write_text(json.dumps(registry))
        self.units = self.t / 'units'
        self.units.mkdir()
        import praxisherz.module as mo
        for patcher in (mock.patch.object(mo, 'UNITS', self.units), mock.patch.object(self.s, 'SYSTEMCTL', str(self.t / 'bin/systemctl'))):
            patcher.start()
            self.addCleanup(patcher.stop)
        # Nachgebautes systemctl: „laeuft/<einheit>“ = aktiv; schreibt jeden Aufruf mit.
        (self.t / 'laeuft').mkdir()
        (self.t / 'bin/systemctl').write_text(f'#!/bin/sh\ncd {self.t}\necho "$@" >> systemctl.log\ncase $1 in is-active) [ -f "laeuft/$2" ];; '
                                              'stop) rm -f "laeuft/$2";; start) touch "laeuft/$2";; esac\n')
        (self.t / 'bin/systemctl').chmod(0o755)

    def wert(self, v=None):
        if v is not None:
            self.con.execute('DELETE FROM t')
            self.con.execute('INSERT INTO t VALUES (?)', (v,))
            self.con.commit()
        c = sqlite3.connect(self.d / 'beispiel.db')
        try:
            return c.execute('SELECT v FROM t').fetchone()[0]
        finally:
            c.close()

    def test_stimmige_kopie_statt_laufender_datei(self):
        self.assertGreater((self.d / 'beispiel.db-wal').stat().st_size, 0)
        self.ready()
        self.s.backup()
        out = self.restore_all()
        self.assertFalse((out / str(self.d / 'beispiel.db').lstrip('/')).exists())
        self.assertFalse((out / str(self.d / 'beispiel.db-wal').lstrip('/')).exists())
        kopie = out / str(self.t / 'data/sicherung/stand/beispiel/beispiel.db').lstrip('/')
        c = sqlite3.connect(kopie)
        self.assertEqual(c.execute('SELECT v FROM t').fetchone()[0], 'gesichert')
        c.close()
        self.assertEqual((out / str(self.d / 'falsch.db').lstrip('/')).read_text(), 'keine Datenbank')
        self.assertFalse((self.t / 'data/sicherung/stand').exists())
        self.assertIn('2 Datenbank', self.s.probe())
        self.assertGreater(self.status()['platz']['teile']['beispiel'], 4000)

    def speicher(self, frei_mb):
        """Echtes Einhängen, erfundener freier Arbeitsspeicher."""
        (self.t / 'meminfo').write_text(f'MemTotal:       99999999 kB\nMemAvailable:   {frei_mb * 1024} kB\n')
        self.addCleanup(lambda: self.s._stand_weg(self.t / 'data/sicherung/stand'))
        for name, wert in (('MEMINFO', self.t / 'meminfo'), ('MOUNT', '/usr/bin/mount'), ('UMOUNT', '/usr/bin/umount')):
            p = mock.patch.object(self.s, name, wert)
            p.start()
            self.addCleanup(p.stop)
        stand = self.t / 'data/sicherung/stand'
        stand.mkdir(parents=True, exist_ok=True)
        if subprocess.run(['/usr/bin/mount', '-t', 'tmpfs', 'x', str(stand)], capture_output=True).returncode != 0:
            if os.geteuid() == 0 and os.environ.get('PRUEFWERKZEUGE') == 'pflicht':
                self.fail('Einhängen als root gescheitert')
            self.skipTest('darf nichts einhängen')
        return stand                                        # bleibt eingehängt, wie nach einem abgebrochenen Lauf

    def test_stand_im_arbeitsspeicher_gleiche_sicherung(self):
        """Kopien im Arbeitsspeicher: Sicherung, Probe und Zurückspielen wie von der Platte, danach ist er wieder frei."""
        stand = self.speicher(4000)
        (stand / 'rest').write_text('abgebrochener Lauf')
        self.ready()
        _, _, notes = self.s.prepare()
        self.assertTrue(os.path.ismount(stand))
        self.assertEqual(notes, [])
        st = os.statvfs(stand)
        self.assertAlmostEqual(st.f_blocks * st.f_frsize / 2 ** 20, 1000, delta=1, msg='feste Obergrenze: ein Viertel')
        self.assertEqual(stat.S_IMODE(stand.stat().st_mode), 0o711)
        self.assertFalse((stand / 'rest').exists())
        namen = sorted(str(p.relative_to(stand)) for p in stand.rglob('*'))
        with mock.patch.object(self.s, '_speicher_frei', return_value=0):
            pfade_platte = self.s.prepare()
            self.assertFalse(os.path.ismount(stand))
            self.assertEqual(sorted(str(p.relative_to(stand)) for p in stand.rglob('*')), namen, 'auf der Platte liegt dasselbe')
        self.assertEqual(self.s.prepare(), pfade_platte)
        eingehaengt = []
        belegung = self.s.teile_groesse
        with mock.patch.object(self.s, 'teile_groesse', side_effect=lambda a: eingehaengt.append(os.path.ismount(stand)) or belegung(a)):
            self.s.backup()
        self.assertEqual(eingehaengt, [True])
        self.assertFalse(os.path.ismount(stand) or stand.exists())
        self.assertIn('2 Datenbank', self.s.probe())
        self.wert('später')
        self.con.close()
        self.s.restore_part('latest', 'beispiel', [], [])
        c = sqlite3.connect(self.d / 'beispiel.db')
        self.assertEqual(c.execute('SELECT v FROM t').fetchone()[0], 'gesichert')
        c.close()
        self.db('später')
        self.s.restore_part('latest', 'core', [], [])
        self.assertEqual(self.db_value(), 'erste Fassung')

    def test_stand_zu_gross_fuer_den_arbeitsspeicher(self):
        stand = self.speicher(4000)
        self.ready()
        bedarf = self.s._stand_bedarf(self.s._registry())
        self.assertGreater(bedarf, sum((self.d / f'beispiel.db{n}').stat().st_size for n in ('', '-wal')) + (self.t / 'data/core/core.sqlite').stat().st_size)
        with mock.patch.object(self.s, '_speicher_frei', return_value=4 * bedarf - 4):
            self.s.prepare()
            self.assertFalse(os.path.ismount(stand))
        with mock.patch.object(self.s, '_speicher_frei', return_value=4 * bedarf):
            self.s.prepare()
            self.assertTrue(os.path.ismount(stand))
        with mock.patch.object(self.s, 'MEMINFO', self.t / 'fehlt'):
            self.s.prepare()
            self.assertFalse(os.path.ismount(stand), 'unbekannt: Platte')

    def test_arbeitsspeicher_reicht_doch_nicht(self):
        """Wächst eine Datenbank währenddessen, läuft der Ordner nur bis zu seiner Grenze voll; dann alles noch einmal auf der Platte, ohne Hinweis."""
        stand = self.speicher(4000)
        self.con.execute('CREATE TABLE viel (v BLOB)')
        self.con.execute('INSERT INTO viel VALUES (randomblob(3000000))')
        self.con.commit()
        self.ready()
        with mock.patch.object(self.s, '_speicher_frei', return_value=4 * 2 ** 20), mock.patch.object(self.s, '_stand_bedarf', return_value=1):
            _, aus, notes = self.s.prepare()
        self.assertFalse(os.path.ismount(stand))
        self.assertEqual(notes, [])
        self.assertIn(str(self.d / 'beispiel.db'), aus)
        self.assertGreater((stand / 'beispiel/beispiel.db').stat().st_size, 3000000)
        self.s.backup()
        self.assertIn('2 Datenbank', self.s.probe())

    def test_abbruch_gibt_den_arbeitsspeicher_frei(self):
        stand = self.speicher(4000)
        self.ready()
        with mock.patch.object(self.s, '_system_stand', side_effect=self.s.Fehler('Absicht')), self.assertRaises(self.s.Fehler):
            self.s.backup()
        self.assertFalse(os.path.ismount(stand) or stand.exists())

    def test_ohne_kopie_kommt_die_laufende_datei_mit(self):
        with mock.patch.object(self.s, 'KOPIE', 'raise SystemExit("geht nicht")'):
            _, aus, notes = self.s.prepare()
        self.assertNotIn(str(self.d / 'beispiel.db'), aus)
        self.assertIn('keine stimmige Kopie', notes[0])
        with mock.patch.object(self.s.dateien, 'frei', return_value=10):
            _, aus, notes = self.s.prepare()
        self.assertNotIn(str(self.d / 'beispiel.db'), aus)
        self.assertIn('zu wenig Platz', notes[0])

    def test_zurueckspielen_haelt_alles_an_und_raeumt_nebendateien(self):
        for u in ('praxisherz-beispiel-php.service', 'praxisherz-beispiel-lauf.timer', 'praxisherz-beispiel-lauf.service', 'praxisherz-drucker-beispiel-vtest.service',
                  'praxisherz-anderes-php.service'):
            (self.units / u).write_text('')
        for u in ('praxisherz-beispiel-php.service', 'praxisherz-beispiel-lauf.timer', 'praxisherz-drucker-beispiel-vtest.service'):
            (self.t / 'laeuft' / u).write_text('')
        self.ready()
        self.s.backup()
        self.wert('später')
        (self.d / 'unter/text.txt').write_text('neu')
        (self.d / 'unter/ton/a.wav').write_text('neue Aufnahme')
        (self.d / 'neu.txt').write_text('bleibt')
        self.assertTrue((self.d / 'beispiel.db-wal').exists())
        self.s.restore_part('latest', 'beispiel', [], [])
        self.assertFalse((self.d / 'beispiel.db-wal').exists(), 'altes WAL neben der zurückgespielten Datenbank')
        self.assertEqual(self.wert(), 'gesichert')
        self.assertEqual([(self.d / n).read_text() for n in ('unter/text.txt', 'unter/ton/a.wav', 'neu.txt')], ['alt', 'neue Aufnahme', 'bleibt'])
        rufe = (self.t / 'systemctl.log').read_text().splitlines()
        self.assertEqual({r.split()[1] for r in rufe if r.startswith('stop')},
                         {'praxisherz-beispiel-php.service', 'praxisherz-beispiel-lauf.timer', 'praxisherz-beispiel-lauf.service', 'praxisherz-drucker-beispiel-vtest.service'})
        self.assertEqual({r.split()[1] for r in rufe if r.startswith('start')},
                         {'praxisherz-beispiel-php.service', 'praxisherz-beispiel-lauf.timer', 'praxisherz-drucker-beispiel-vtest.service'}, 'nur was lief')
        self.assertEqual(list((self.t / 'data/sicherung/arbeit').iterdir()), [])
        self.assertFalse((self.d / 'wiederhergestellt').exists(), 'nur wo etwas von selbst an Patienten geht')

    def test_zurueckgeholtes_haelt_automatik_an(self):
        self.ready()
        self.s.backup()
        with mock.patch.object(self.s, 'HALT_TEILE', ('core', 'beispiel')):
            self.s.restore_part('latest', 'beispiel', [], [])
        self.assertRegex((self.d / 'wiederhergestellt').read_text(), r'^\d+\n$')
        self.s.restore_part('latest', 'core', ['true'], ['true'])
        self.assertTrue((self.t / 'data/core/wiederhergestellt').is_file())
        self.assertTrue((self.t / 'data/core/fristen-ruhen').is_file(), 'mit der Basis kommen alte Löschfristen zurück')
        self.assertEqual(self.s.HALT_TEILE, ('core', 'kalender'))

    def test_sicherung_frueherer_fassungen_bleibt_einspielbar(self):
        """Früher lag die laufende Datenbank samt WAL in der Sicherung, ohne Kopie im Stand."""
        self.ready()
        with mock.patch.object(self.s, '_modul_datenbanken', return_value=[]):
            self.s.backup()
        self.wert('später')
        self.s.restore_part('latest', 'beispiel', [], [])
        self.assertEqual(self.wert(), 'gesichert')

    def test_abbruch_beim_tauschen_stellt_alles_zurueck(self):
        self.ready()
        self.s.backup()
        self.wert('später')
        (self.d / 'unter/text.txt').write_text('neu')
        echt, mal = os.rename, []

        def rename(q, z):
            mal.append(q)
            if len(mal) == 5:
                raise OSError(28, 'voll')
            echt(q, z)

        (self.units / 'praxisherz-beispiel-php.service').write_text('')
        (self.t / 'laeuft/praxisherz-beispiel-php.service').write_text('')
        with mock.patch.object(self.s.os, 'rename', rename), self.assertRaises(OSError):
            self.s.restore_part('latest', 'beispiel', [], [])
        self.assertEqual(self.wert(), 'später')
        self.assertEqual([(self.d / n).read_text() for n in ('unter/text.txt', 'unter/ton/a.wav')], ['neu', 'Aufnahme'])
        self.assertTrue((self.t / 'laeuft/praxisherz-beispiel-php.service').exists(), 'das Modul läuft danach wieder')
        self.assertEqual(list((self.t / 'data/sicherung/arbeit').iterdir()), [])

    def test_abbruch_beim_umzug_verliert_keine_aufnahmen(self):
        """Umgezogenes (nie in der Sicherung) ist das einzige Exemplar: Der Rückweg darf es nie löschen – an keiner Stelle des Abbruchs."""
        (self.d / 'unter/zwei').mkdir()
        (self.d / 'unter/zwei/b.wav').write_text('zweite')
        registry = json.loads((self.t / 'data/core/modules.json').read_text())
        registry['modules'][0]['backup']['exclude'].append(str(self.d / 'unter/zwei'))
        (self.t / 'data/core/modules.json').write_text(json.dumps(registry))
        self.ready()
        self.s.backup()
        self.wert('später')
        self.con.close()
        lesen = lambda: {str(p.relative_to(self.d)): p.read_bytes() for p in sorted(self.d.rglob('*')) if p.is_file() and not p.name.endswith(('-shm', '-wal'))}  # noqa: E731
        vorher, echt = lesen(), self.s._umbenennen
        for stelle in range(1, 30):
            mal = []

            def umbenennen(q, z, mal=mal, stelle=stelle):
                mal.append(q)
                if len(mal) == stelle:
                    raise OSError(5, 'x')
                echt(q, z)

            with mock.patch.object(self.s, '_umbenennen', umbenennen):
                try:
                    self.s.restore_part('latest', 'beispiel', [], [])
                    break
                except OSError:
                    self.assertEqual(lesen(), vorher, f'Abbruch an Stelle {stelle}')
                    self.assertEqual(self.status().get('reste'), [])
        self.assertGreater(stelle, 6)
        self.assertEqual([(self.d / n).read_text() for n in ('unter/ton/a.wav', 'unter/zwei/b.wav')], ['Aufnahme', 'zweite'])
        self.assertEqual(self.wert(), 'gesichert')

    def test_gescheiterter_rueckweg_wird_gemeldet(self):
        self.ready()
        self.s.backup()
        (self.d / 'unter/text.txt').write_text('neu')
        echt, mal = self.s._umbenennen, []

        def umbenennen(q, z):
            mal.append(q)
            if len(mal) >= 5:
                raise OSError(5, 'x')
            echt(q, z)

        with mock.patch.object(self.s, '_umbenennen', umbenennen), self.assertRaisesRegex(self.s.Fehler, 'liegen zum Teil noch unter'):
            self.s.restore_part('latest', 'beispiel', [], [])
        reste = self.s.set_status()['reste']
        self.assertEqual(len(reste), 1)
        self.assertGreater(reste[0]['bytes'], 0)
        self.assertTrue(Path(reste[0]['pfad']).is_dir())
        self.assertFalse((Path(reste[0]['pfad']).parent / 'neu').exists(), 'die Kopie aus der Sicherung belegt keinen Platz mehr')
        self.assertIn('gelöscht', self.s.dispatch({'action': 'reste-loeschen'}))
        self.assertEqual(self.status()['reste'], [])
        self.assertFalse(Path(reste[0]['pfad']).exists())

    def test_besitz_gescheitert_dann_nichts_getauscht(self):
        self.ready()
        self.s.backup()
        self.wert('später')
        with mock.patch.object(self.s, '_fix_owner', side_effect=OSError(1, 'x')), self.assertRaises(OSError):
            self.s.restore_part('latest', 'beispiel', [], [])
        self.assertEqual(self.wert(), 'später')
        self.assertFalse((self.t / 'systemctl.log').exists(), 'nichts angehalten')

    @unittest.skipUnless(os.geteuid() == 0, 'braucht root')
    def test_besitz_steht_vor_dem_tausch(self):
        self.ready()
        self.s.backup()
        eintrag = mock.Mock(pw_uid=1234, gr_gid=1235)
        with mock.patch.dict(os.environ, {'PRAXISHERZ_SICHERUNG_CHOWN': '1'}), mock.patch.object(self.s.pwd, 'getpwnam', return_value=eintrag), \
                mock.patch.object(self.s.grp, 'getgrnam', return_value=eintrag):
            shutil.rmtree(self.d)
            self.s.restore_part('latest', 'beispiel', [], [])
        self.assertEqual({(p.stat().st_uid, p.stat().st_gid) for p in (self.d, self.d / 'unter', self.d / 'unter/text.txt', self.d / 'beispiel.db')}, {(1234, 1235)})

    def test_probe_und_totalausfall_pruefen_den_platz(self):
        self.ready()
        self.s.backup()
        pw = (self.t / 'etc/praxisherz/sicherung/passwort').read_text()
        with mock.patch.object(self.s.dateien, 'frei', return_value=10), self.assertRaisesRegex(self.s.Fehler, 'zu wenig Platz.*Probe lief deshalb nicht'):
            self.s.probe()
        self.assertFalse(self.status()['letzte_probe']['ok'])
        self.con.close()
        for d in ('etc/praxisherz', 'data'):
            shutil.rmtree(self.t / d)
        (self.t / 'etc/praxisherz').mkdir(parents=True)
        (self.t / 'data').mkdir()
        bedarf = []
        with mock.patch.object(self.s.dateien, 'platz_fehlt', side_effect=lambda p, n: bedarf.append(n) or 'Zu wenig Platz.'), \
                self.assertRaisesRegex(self.s.Fehler, 'noch nichts zurückgeholt'):
            self.s.full_restore({'art': 'lokal', 'pfad': str(self.t / 'repo-eltern' / 'repo')}, pw.strip())
        self.assertGreater(bedarf[0], 8000)
        self.assertFalse((self.t / 'data/core').exists())

    def test_kein_platz_dann_nichts_anfassen(self):
        self.ready()
        self.s.backup()
        self.wert('später')
        with mock.patch.object(self.s.dateien, 'frei', return_value=10), self.assertRaisesRegex(self.s.Fehler, 'zu wenig Platz.*nichts verändert'):
            self.s.restore_part('latest', 'beispiel', [], [])
        self.assertEqual(self.wert(), 'später')
        self.assertFalse((self.t / 'systemctl.log').exists())

    def test_reste_einer_abgebrochenen_wiederherstellung(self):
        arbeit = self.t / 'data/sicherung/arbeit'
        for name in ('zurueck-alt', 'zurueck-daten', 'zurueck-jung'):
            (arbeit / name / 'alt').mkdir(parents=True)
        (arbeit / 'zurueck-daten/alt/0').mkdir()
        for name in ('zurueck-alt', 'zurueck-daten'):
            os.utime(arbeit / name, (1000, 1000))
        neu = self.s._arbeitsordner('probe')
        self.assertEqual({p.name for p in arbeit.iterdir()}, {'zurueck-daten', 'zurueck-jung', neu.name})

    def test_totalausfall_mit_moduldatenbank(self):
        self.ready()
        self.s.backup()
        pw = (self.t / 'etc/praxisherz/sicherung/passwort').read_text()
        self.con.close()
        for d in ('etc/praxisherz', 'data'):
            shutil.rmtree(self.t / d)
        (self.t / 'data/core').mkdir(parents=True)
        (self.t / 'etc/praxisherz').mkdir(parents=True)
        self.s.full_restore({'art': 'lokal', 'pfad': str(self.t / 'repo-eltern' / 'repo')}, pw.strip())
        self.assertEqual(self.wert(), 'gesichert')
        self.assertEqual((self.d / 'unter/text.txt').read_text(), 'alt')


class Meldung(Umgebung):
    def test_fehlermail_von_der_adresse_fuer_systemmails(self):
        from praxisherz import verbindungen
        erste, zweite = {'absender': 'praxis@example.org'}, {'id': 'aaaaaaaa', 'absender': 'technik@example.org'}
        self.s.set_recipients(['it@example.org'])
        for system, soll in (('', erste), ('aaaaaaaa', zweite)):
            gesendet = []
            config = {'mail': erste, 'mail_weitere': [zweite], 'mail_wahl': {'system': system, 'module': {}}}
            with mock.patch.object(verbindungen, 'load', lambda c=config: c), mock.patch.object(verbindungen, 'send_mail', lambda *a, g=gesendet: g.append(a)):
                self.s.notify(['Ziel nicht erreichbar'])
            self.assertEqual(gesendet[0][0]['absender'], soll['absender'])


@unittest.skipIf(REAL, 'nur mit nachgebautem restic')
class Sperren(Umgebung):
    def test_alte_sperre_verhindert_keine_sicherung(self):
        self.ready()
        (self.t / 'repo-eltern/repo/gesperrt').write_text('')
        self.assertTrue(self.s.backup()['ok'])
        (self.t / 'repo-eltern/repo/gesperrt').write_text('')
        self.assertIn('entfernt', self.s.forget())

    def test_zeitablauf_beendet_restic_sauber_und_meldet(self):
        self.ready()
        self.s.dispatch({'action': 'mail-an', 'an': ['praxis@example.org']})
        repo = self.t / 'repo-eltern/repo'
        (repo / 'haengt').write_text('')
        echt = self.s.Repo.run

        def kurz(r, *args, timeout=0):
            return echt(r, *args, timeout=1.5 if args[0] == 'backup' else 60)

        gemeldet = []
        with mock.patch.object(self.s.Repo, 'run', kurz), mock.patch.object(self.s, 'notify', gemeldet.append), self.assertRaisesRegex(self.s.Fehler, 'Zeitüberschreitung'):
            self.s.daily()
        self.assertIn('Zeitüberschreitung', gemeldet[0][0])
        self.assertTrue((repo / 'sauber-beendet.log').exists())

    def test_unerwarteter_fehler_wird_gemeldet(self):
        self.ready()
        for fehler, worte in ((sqlite3.DatabaseError('file is not a database'), 'Datenbank ließ sich nicht lesen'), (OSError(28, 'voll'), 'Datenträger ist voll')):
            gemeldet = []
            with mock.patch.object(self.s, 'prepare', side_effect=fehler), mock.patch.object(self.s, 'notify', gemeldet.append), self.assertRaises(self.s.Fehler):
                self.s.daily()
            self.assertIn(worte, gemeldet[0][0])
            self.assertFalse(self.status()['letzte_sicherung']['ok'])
        # Zeitablauf beim Aufräumen: der Lauf geht weiter und meldet am Ende.
        gemeldet = []
        with mock.patch.object(self.s, 'forget', side_effect=self.s.Fehler('Zeitüberschreitung')), mock.patch.object(self.s, 'check', side_effect=OSError(5, 'E/A')), \
                mock.patch.object(self.s, 'notify', gemeldet.append):
            self.assertIn('gesichert', self.s.daily())
        self.assertEqual(len(gemeldet[0]), 2)


class Totalausfall(Umgebung):
    def test_alles_zurueck(self):
        (self.t / 'data/ablage/.ssh').mkdir(parents=True)
        (self.t / 'data/ablage/.ssh/id_ed25519').write_text('erfundener-ssh-schluessel')
        bestand = self.t / 'data/lizenz/regelpakete-bestand/kv/XX/hausarzt/2027-1.json'
        bestand.parent.mkdir(parents=True)
        bestand.write_text('{}')
        (self.t / 'data/lizenz/regelpakete-stand.json').write_text('{}')
        self.ready()
        self.s.backup()
        pw = (self.t / 'etc/praxisherz/sicherung/passwort').read_text()
        # Neue VM: nichts mehr da außer der Sicherung.
        for d in ('etc/praxisherz', 'data'):
            shutil.rmtree(self.t / d)
        (self.t / 'data/core').mkdir(parents=True)
        (self.t / 'etc/praxisherz').mkdir(parents=True)
        ziel = {'art': 'lokal', 'pfad': str(self.t / 'repo-eltern' / 'repo')}
        with self.assertRaises(self.s.Fehler):
            self.s.full_restore(ziel, 'falsches-passwort')
        self.assertFalse((self.t / 'etc/praxisherz/sicherung/passwort').exists(), 'falsches Passwort bleibt liegen')
        parts = self.s.full_restore(ziel, pw.strip())
        self.assertTrue(parts)
        self.assertEqual(self.db_value(), 'erste Fassung')
        self.assertTrue((self.t / 'data/core/wiederhergestellt').is_file(), 'Recall steht, bis ein Admin bestätigt')
        self.assertTrue((self.t / 'data/core/fristen-ruhen').is_file(), 'Löschfristen ruhen, bis ein Admin bestätigt')
        self.assertEqual((self.t / 'etc/praxisherz/ca/ca.key').read_text(), 'erfundener-ca-schluessel')
        self.assertEqual((self.t / 'data/ablage/.ssh/id_ed25519').read_text(), 'erfundener-ssh-schluessel')
        self.assertTrue(bestand.is_file(), 'aufgehobene Regelpakete gibt es sonst nirgends mehr')
        self.assertEqual([p.name for p in (self.t / 'data/lizenz').iterdir()], ['regelpakete-bestand'])
        self.assertEqual(self.s.settings()['ziel'], ziel)
        self.assertEqual((self.t / 'etc/praxisherz/sicherung/passwort').read_text(), pw)
        self.assertIn('wiederhergestellt', self.s.restore_part('latest', 'core', ['true'], ['true']))
        with self.assertRaisesRegex(self.s.Fehler, 'schon Daten'):
            self.s.full_restore(ziel, pw.strip())


class AuswertungVorDemUpdate(Umgebung):
    """Die neue Basis läuft schon, die Auswertung noch in der Version, die ihre Verträge selbst mitbringt: Auch dann gehen sie bei einem Totalausfall nicht verloren."""
    ORT = 'hzv/XX/BSP_HZV/hausarzt/2027-1.json'

    def sichern(self, neue_da):
        import praxisherz.module as mo
        paket = {'format': 2, 'art': 'hzv', 'fassung': 3, 'von': '2027-1', 'land': 'XX', 'vertrag': 'BSP_HZV', 'fach': ['hausarzt'], 'name': 'Beispiel (erfunden)'}
        f = self.t / 'opt/auswertung/current/pakete' / self.ORT
        f.parent.mkdir(parents=True)
        f.write_text(json.dumps(paket))
        if neue_da:
            (self.t / 'mit/auswertung/pakete').mkdir(parents=True)
        (self.t / 'data/core/modules.json').write_text(json.dumps({'modules': [{'module': {'id': 'auswertung', 'name': 'Auswertung', 'version': '0.1.0-beta.18'}}]}))
        self.ready()
        for name, wert in (('PROGRAMS', self.t / 'opt'), ('DATA', self.t / 'data'), ('BUNDLED', self.t / 'mit'), ('STATE', self.t / 'modulstand')):
            p = mock.patch.object(mo, name, wert)
            p.start()
            self.addCleanup(p.stop)
        self.s.backup()
        pw = (self.t / 'etc/praxisherz/sicherung/passwort').read_text().strip()
        for d in ('etc/praxisherz', 'data', 'opt'):
            shutil.rmtree(self.t / d)
        (self.t / 'data/core').mkdir(parents=True)
        (self.t / 'etc/praxisherz').mkdir(parents=True)
        self.s.full_restore({'art': 'lokal', 'pfad': str(self.t / 'repo-eltern' / 'repo')}, pw)
        (self.t / 'data/core/modules.json').write_text(json.dumps({'modules': []}))
        with mock.patch.object(mo, 'check', return_value={'available': [{'id': 'auswertung', 'version': '0.1.0-beta.19'}]}), mock.patch.object(mo, 'installed', return_value={}), \
                mock.patch.object(mo, 'account'), mock.patch.object(mo, 'install'), mock.patch.object(mo, 'set_status'), \
                mock.patch('praxisherz.drucker.wiederherstellen', return_value=([], [])):
            return [z for z in self.s.nacharbeit()['offen'] if 'Zusatzinhalte laden' in z]

    def test_vertraege_kommen_mit(self):
        self.assertEqual(self.sichern(True), [])
        self.assertEqual(json.loads((self.t / 'data/lizenz/regelpakete-bestand' / self.ORT).read_text())['fassung'], 3)

    def test_aeltere_sicherung_nennt_was_fehlt(self):
        self.assertEqual(len(self.sichern(False)), 1)      # wie die Sicherung einer älteren Basis: nichts aufgehoben
        self.assertFalse((self.t / 'data/lizenz').exists())


class TotalausfallMitModulen(Umgebung):
    """Komplett-Wiederherstellung: Update-Kanal, Zeitplan, Modul-Schalter und die Liste der Module kommen zurück; Module und Drucker
    stellt nacharbeit() wieder her oder meldet klar, was zu tun bleibt."""

    def vorbereiten(self):
        (self.t / 'data/beispiel/t2med').mkdir(parents=True)
        (self.t / 'data/beispiel/daten.txt').write_text('Modul-Daten')
        registry = {'modules': [{'module': {'id': 'beispiel', 'name': 'Beispiel', 'version': '1.2.0'}, 'backup': {'paths': [str(self.t / 'data/beispiel')], 'snapshot': None}},
                                {'module': {'id': 'zusatz', 'name': 'Zusatz', 'version': '0.3.0-beta.4', 'requires': ['beispiel']}},
                                {'module': {'id': 'alt', 'name': 'Altmodul', 'version': '2.0.0'}}]}
        (self.t / 'data/core/modules.json').write_text(json.dumps(registry))
        (self.t / 'data/update').mkdir()
        (self.t / 'data/update/einstellungen.json').write_text(json.dumps({'kanal': 'beta', 'signatur': 'beta'}))
        (self.t / 'data/module').mkdir()
        (self.t / 'data/module/status.json').write_text(json.dumps({'auto': False, 'running': {'id': 'x'}, 'installed': []}))
        self.ready()
        self.s.set_schedule({'haeufigkeit': 'woechentlich', 'uhrzeit': '21:15', 'wochentag': 2})
        bestand = {'drucker': [{'name': 'A4-Empfang', 'uri': 'ipp://192.0.2.90/ipp/print', 'beschreibung': 'Praxisherz Praxisdrucker', 'freigabe': ['ipp']}],
                   'arbeitsgruppe': 'PRAXIS', 'dateifreigaben': ['fax/ablage']}
        import praxisherz.drucker
        with mock.patch.object(praxisherz.drucker, 'bestand', return_value=bestand):
            self.s.backup()
        pw = (self.t / 'etc/praxisherz/sicherung/passwort').read_text()
        out = self.restore_all()
        system = out / str(self.t / 'data/sicherung/stand/system').lstrip('/')
        self.assertEqual(json.loads((system / 'update.json').read_text()), {'kanal': 'beta', 'signatur': 'beta'})
        m = json.loads((system / 'module.json').read_text())
        self.assertFalse(m['automatisch'])
        self.assertEqual([(r['id'], r['version']) for r in m['module']], [('beispiel', '1.2.0'), ('zusatz', '0.3.0-beta.4'), ('alt', '2.0.0')])
        self.assertEqual(json.loads((system / 'drucker.json').read_text()), bestand)
        # Nie das eigene Passwort, auch nicht über den Systemstand.
        for datei in out.rglob('*'):
            if datei.is_file():
                self.assertNotIn(pw.strip().encode(), datei.read_bytes(), datei)
        shutil.rmtree(out)
        for d in ('etc/praxisherz', 'data', 'timer.d'):
            shutil.rmtree(self.t / d)
        (self.t / 'data/core').mkdir(parents=True)
        (self.t / 'etc/praxisherz').mkdir(parents=True)
        return pw.strip(), bestand

    def test_einstellungen_und_plan_kommen_zurueck(self):
        pw, bestand = self.vorbereiten()
        self.s.full_restore({'art': 'lokal', 'pfad': str(self.t / 'repo-eltern' / 'repo')}, pw)
        self.assertEqual(json.loads((self.t / 'data/update/einstellungen.json').read_text()), {'kanal': 'beta', 'signatur': 'beta'})
        self.assertEqual(json.loads((self.t / 'data/module/status.json').read_text()), {'auto': False})      # nur der Schalter, kein alter Zustand
        self.assertIn('OnCalendar=Wed *-*-* 21:15:00', (self.t / 'timer.d/zeitplan.conf').read_text())
        self.assertEqual((self.t / 'data/beispiel/daten.txt').read_text(), 'Modul-Daten')
        plan = json.loads((self.t / 'data/sicherung/nacharbeit.json').read_text())
        self.assertEqual([(r['id'], r['version'], r['braucht']) for r in plan['module']],
                         [('beispiel', '1.2.0', []), ('zusatz', '0.3.0-beta.4', ['beispiel']), ('alt', '2.0.0', [])])
        self.assertEqual(plan['drucker'], bestand)
        self.assertEqual(oct((self.t / 'data/sicherung/nacharbeit.json').stat().st_mode & 0o777), '0o600')

    def test_nacharbeit_installiert_oder_meldet(self):
        pw, bestand = self.vorbereiten()
        self.s.full_restore({'art': 'lokal', 'pfad': str(self.t / 'repo-eltern' / 'repo')}, pw)
        import praxisherz.drucker
        import praxisherz.module as mo
        # Der Installer schreibt das Modulverzeichnis vor der Nacharbeit neu (auf der neuen VM ist noch kein Modul installiert).
        (self.t / 'data/core/modules.json').write_text(json.dumps({'modules': []}))
        da: dict = {}
        ablauf = []

        def install(mid, version):
            ablauf.append((mid, version))
            if mid == 'zusatz' and 'beispiel' not in da:
                raise mo.Fehler('Zusatz braucht zuerst das Modul „beispiel“.')
            da[mid] = {}
            return 'ok'

        # Angeboten: beispiel neuer als gesichert, zusatz gleich, alt nur in älterer Fassung.
        angebot = {'available': [{'id': 'zusatz', 'version': '0.3.0-beta.4'}, {'id': 'beispiel', 'version': '1.3.0'}, {'id': 'alt', 'version': '1.9.0'}]}
        with mock.patch.object(mo, 'STATE', self.t / 'modulstand'), mock.patch.object(mo, 'check', return_value=angebot), \
                mock.patch.object(mo, 'installed', side_effect=lambda: dict(da)), \
                mock.patch.object(mo, 'account') as account, mock.patch.object(mo, 'install', side_effect=install), mock.patch.object(mo, 'set_status'), \
                mock.patch.object(praxisherz.drucker, 'wiederherstellen', return_value=(['Drucker wieder angelegt.'], ['Dateifreigabe „fax/ablage“: bitte …'])) as drucker:
            r = self.s.nacharbeit()
            drucker.assert_called_once_with(bestand)
            self.assertEqual(ablauf, [('beispiel', '1.3.0'), ('zusatz', '0.3.0-beta.4')])          # erst das gebrauchte Modul, nie die ältere Fassung
            self.assertEqual([c.args[0] for c in account.call_args_list], ['beispiel', 'alt', 'zusatz'])   # Besitz der Daten auch für später
            self.assertEqual(self.s.nacharbeit(), {'erledigt': [], 'offen': []})                     # Plan ist abgearbeitet
        self.assertIn('Modul „Beispiel“ 1.3.0 wieder installiert (gesichert war 1.2.0).', r['erledigt'])
        self.assertIn('Modul „Zusatz“ 0.3.0-beta.4 wieder installiert.', r['erledigt'])
        self.assertTrue(any('Altmodul' in z and 'NICHT installieren' in z and '2.0.0' in z for z in r['offen']), r['offen'])
        self.assertTrue(any('fax/ablage' in z for z in r['offen']))
        self.assertFalse((self.t / 'data/sicherung/nacharbeit.json').exists())
        st = self.status()
        self.assertEqual(st['letzte_wiederherstellung']['offen'], r['offen'])
        self.assertTrue(any('fehlen noch Module: Altmodul' in w for w in st['warnungen']), st['warnungen'])
        # Sobald das Modul installiert ist, verschwindet die Warnung.
        (self.t / 'data/core/modules.json').write_text(json.dumps({'modules': [{'module': {'id': 'alt'}}]}))
        self.assertFalse(any('fehlen noch Module' in w for w in self.s.set_status()['warnungen']))

    def test_nacharbeit_ohne_angebot_und_mit_fehlschlag(self):
        pw, _ = self.vorbereiten()
        self.s.full_restore({'art': 'lokal', 'pfad': str(self.t / 'repo-eltern' / 'repo')}, pw)
        import praxisherz.drucker
        import praxisherz.module as mo
        angebot = {'available': [{'id': 'beispiel', 'version': '1.2.0'}]}
        with mock.patch.object(mo, 'STATE', self.t / 'modulstand'), mock.patch.object(mo, 'check', return_value=angebot), \
                mock.patch.object(mo, 'installed', return_value={}), \
                mock.patch.object(mo, 'account'), mock.patch.object(mo, 'install', side_effect=OSError(28, 'voll')), mock.patch.object(mo, 'set_status'), \
                mock.patch.object(praxisherz.drucker, 'wiederherstellen', return_value=([], [])):
            r = self.s.nacharbeit()
        self.assertEqual(r['erledigt'], [])
        self.assertTrue(any('Beispiel' in z and 'ließ sich nicht wieder installieren' in z for z in r['offen']), r['offen'])
        self.assertTrue(any('Zusatz' in z and 'wird hier nicht angeboten' in z for z in r['offen']), r['offen'])

    def test_datenbank_im_unterordner_bleibt_im_unterordner(self):
        pw, _ = self.vorbereiten()
        echt = self.s.Repo

        class MitUnterordner(echt):          # legt nach dem Zurückholen eine Datenbank in einen Unterordner des Stands
            def ok(repo, *args, **kw):       # noqa: N805
                out = super().ok(*args, **kw)
                if args[:1] == ('restore',):
                    ziel = Path(args[args.index('--target') + 1]) / str(self.t / 'data/sicherung/stand/beispiel/t2med').lstrip('/')
                    ziel.mkdir(parents=True)
                    (ziel / 'patienten.sqlite').write_text('erfunden')
                return out

        with mock.patch.object(self.s, 'Repo', MitUnterordner):
            self.s.full_restore({'art': 'lokal', 'pfad': str(self.t / 'repo-eltern' / 'repo')}, pw)
        self.assertEqual((self.t / 'data/beispiel/t2med/patienten.sqlite').read_text(), 'erfunden')
        self.assertFalse((self.t / 'data/beispiel/patienten.sqlite').exists())
        self.assertFalse((self.t / 'data/system').exists())


@unittest.skipIf(REAL, 'nur mit nachgebautem restic (kein Onlinespeicher in der Testumgebung)')
class Onlinespeicher(Umgebung):
    """Zweite Sicherung in einen Onlinespeicher (S3): eigenes Repository, eigenes Passwort, Zugangsdaten nur für root und auf dem Blatt."""
    GEHEIM = 'ErfundenerGeheimerSchluessel0123456789'
    ANGABEN = {'anbieter': 'hetzner', 'endpunkt': 'fsn1.your-objectstorage.com', 'bucket': 'praxis-beispiel', 'ordner': '', 'kennung': 'ERFUNDENEKENNUNG01', 'geheim': GEHEIM}

    def setUp(self):
        super().setUp()
        # restic bekommt nur die Umgebung des Dienstes: der nachgebaute Anbieter liest Ordner und gültigen Schlüssel über ein Startskript.
        self.geheim(self.GEHEIM)
        start = self.t / 'bin/restic'
        start.write_text(f'#!/bin/sh\nFAKE_S3="{self.t}/s3" FAKE_SFTP="{self.t}/sftp" FAKE_S3_GEHEIM="$(cat "{self.t}/s3-geheim")" exec "{RESTIC}" "$@"\n')
        start.chmod(0o755)
        self.s.RESTIC = str(start)
        self.wolke = self.t / 's3/fsn1.your-objectstorage.com/praxis-beispiel/praxisherz'

    def geheim(self, wert):
        (self.t / 's3-geheim').write_text(wert)

    def online(self):
        self.ready()
        (self.t / 'data/sicherung/blatt.html').unlink()
        return self.s.online_setup(dict(self.ANGABEN), 'Praxis Beispiel')

    def test_angaben_pruefen(self):
        ok = self.s.check_online(dict(self.ANGABEN, endpunkt='https://FSN1.your-objectstorage.com/'))
        self.assertEqual((ok['art'], ok['endpunkt'], ok['region'], ok['ordner']), ('s3', 'fsn1.your-objectstorage.com', 'fsn1', 'praxisherz'))
        self.assertEqual(self.s.check_target(dict(self.ANGABEN, art='s3')), ok)
        frei = self.s.check_online(dict(self.ANGABEN, anbieter='andere', endpunkt='s3.example.org', region='de-1'))
        self.assertEqual((frei['endpunkt'], frei['region']), ('s3.example.org', 'de-1'))
        for falsch in ({'anbieter': 'unbekannt'}, {'endpunkt': 'hel1.your-objectstorage.com'}, {'endpunkt': 's3.example.org'}, {'bucket': 'Groß'}, {'bucket': 'a/../b'},
                       {'ordner': '../x'}, {'ordner': 'a b'}, {'kennung': 'mit leer'}, {'geheim': 'kurz'}, {'geheim': 'mit leerzeichen drin'},
                       {'anbieter': 'andere', 'endpunkt': 'localhost'}, {'anbieter': 'andere', 'endpunkt': 's3.example.org/pfad'},
                       {'anbieter': 'andere', 'endpunkt': 'a@b.example.org'}):
            with self.assertRaises(self.s.Fehler, msg=str(falsch)):
                self.s.check_online({**self.ANGABEN, **falsch})
        for a in self.s.ANBIETER.values():                       # nur Standorte in Deutschland (Synology: Europa, laut Anbieter Frankfurt)
            self.assertFalse(any(h.startswith(('hel1', 'us-', 'tw-')) or 'eu-south' in h for h in a['orte']))

    def test_erst_die_sicherung_dann_online(self):
        with self.assertRaisesRegex(self.s.Fehler, 'zuerst die Datensicherung'):
            self.s.online_setup(dict(self.ANGABEN), 'Praxis Beispiel')
        self.assertFalse((self.t / 'etc/praxisherz/sicherung/passwort-online').exists())

    def test_falsche_zugangsdaten(self):
        self.ready()
        with self.assertRaisesRegex(self.s.Fehler, 'nicht erreichbar oder Zugangsdaten falsch'):
            self.s.online_setup(dict(self.ANGABEN, geheim='FalscherGeheimerSchluessel99'), 'Praxis Beispiel')
        self.assertFalse((self.t / 'etc/praxisherz/sicherung/passwort-online').exists(), 'Passwort bleibt nach Fehlschlag liegen')
        self.assertNotIn('online', self.s.settings())

    def test_wartungszugang_auf_blatt(self):
        w = self.t / 'etc/praxisherz/wartungszugang.json'
        w.parent.mkdir(parents=True, exist_ok=True)
        w.write_text(json.dumps({'konto': 'praxisadmin', 'passwort': 'abcd-efgh-ijkm-npqr', 'shadow': '$y$alt'}))
        lauf = lambda h: (lambda *a, **k: subprocess.CompletedProcess(a, 0, f'praxisadmin:{h}:20440:0:99999:7:::\n', ''))  # noqa: E731
        teil = self.s.wartung_section(lauf=lauf('$y$alt'))
        self.assertIn('abcd-efgh-ijkm-npqr', teil)
        self.assertIn('praxisadmin', teil)
        self.assertEqual(self.s.wartung_section(lauf=lauf('$y$neu')), '', 'von Hand geändertes Passwort nicht aufs Blatt')
        h = self.t / 'issue.d/praxisherz-passwort.issue'
        h.parent.mkdir(parents=True, exist_ok=True)
        h.write_text('x')
        self.s.dispatch({'action': 'blatt-gedruckt'})
        self.assertFalse(h.exists(), 'Hinweis am Bildschirm bleibt nach dem Druck')

    def test_einrichten_blatt_und_status(self):
        self.assertIn('Onlinespeicher eingerichtet', self.online())
        pw1 = (self.t / 'etc/praxisherz/sicherung/passwort').read_text().strip()
        pw2 = (self.t / 'etc/praxisherz/sicherung/passwort-online').read_text().strip()
        self.assertNotEqual(pw1, pw2, 'Online-Sicherung braucht ein eigenes Passwort')
        self.assertEqual(stat_mode(self.t / 'etc/praxisherz/sicherung/passwort-online'), 0o600)
        self.assertEqual(stat_mode(self.t / 'etc/praxisherz/sicherung/einstellungen.json'), 0o600)
        self.assertTrue((self.wolke / 'config').is_file())
        html = (self.t / 'data/sicherung/blatt.html').read_text()
        for teil in (pw1, pw2, self.GEHEIM, 'ERFUNDENEKENNUNG01', 'praxis-beispiel', 'https://fsn1.your-objectstorage.com', 'Hetzner Object Storage (Falkenstein)',
                     'Onlinespeicher (zweite Sicherung)'):
            self.assertIn(teil, html)
        st = self.status()
        self.assertEqual(st['online']['bucket'], 'praxis-beispiel')
        self.assertEqual(st['online']['ort'], 'Falkenstein')
        roh = json.dumps(st)
        for geheim in (self.GEHEIM, 'ERFUNDENEKENNUNG01', pw2):
            self.assertNotIn(geheim, roh, 'Zugangsdaten im Status, den das Webinterface liest')
        self.assertIn(self.s.ONLINE_STALE, st['warnungen'])
        self.assertTrue(any('Schlüsselblatt' in w for w in st['warnungen']))
        with self.assertRaisesRegex(self.s.Fehler, 'schon eingerichtet'):
            self.s.online_setup(dict(self.ANGABEN), 'Praxis Beispiel')

    def test_sichern_in_beide_ziele(self):
        self.online()
        self.s.backup()
        st = self.status()
        self.assertTrue(st['letzte_sicherung']['ok'] and st['online_sicherung']['ok'] and st['online_sicherung']['snapshot'])
        self.assertNotIn(self.s.ONLINE_STALE, st['warnungen'])
        snap = next((self.wolke / 'snapshots').iterdir()) / 'daten'
        self.assertTrue((snap / str(self.t / 'data/sicherung/stand/core/core.sqlite').lstrip('/')).is_file(), 'Stand der Datenbank fehlt im Onlinespeicher')
        self.assertFalse((snap / str(self.t / 'etc/praxisherz/sicherung/passwort-online').lstrip('/')).exists(), 'eigenes Passwort in der Online-Sicherung')
        self.assertFalse((snap / str(self.t / 'data/sicherung/blatt.html').lstrip('/')).exists())
        self.assertTrue((snap / str(self.t / 'etc/praxisherz/sicherung/passwort').lstrip('/')).is_file(), 'Passwort der ersten Sicherung fehlt (für die Rückkehr)')
        lokal = self.restore_all()
        self.assertTrue((lokal / str(self.t / 'etc/praxisherz/sicherung/passwort-online').lstrip('/')).is_file())
        self.assertFalse((lokal / str(self.t / 'etc/praxisherz/sicherung/passwort').lstrip('/')).exists())
        self.assertIn('in Ordnung', self.s.online_care())
        self.assertIn('--keep-daily 7', (self.wolke / 'forget.log').read_text())
        self.assertTrue(self.status()['online_pruefung']['ok'])

    def test_erstes_ziel_faellt_aus_online_laeuft(self):
        self.online()
        shutil.rmtree(self.t / 'repo-eltern/repo')
        with self.assertRaises(self.s.Fehler):
            self.s.backup()
        st = self.status()
        self.assertFalse(st['letzte_sicherung']['ok'])
        self.assertTrue(st['online_sicherung']['ok'], 'Online-Sicherung muss trotzdem laufen')

    def test_online_faellt_aus_wird_gemeldet(self):
        self.online()
        self.geheim('beim-anbieter-geaendert')
        r = self.s.backup()
        self.assertTrue(r['ok'], 'die erste Sicherung darf nicht scheitern')
        st = self.status()
        self.assertFalse(st['online_sicherung']['ok'])
        self.assertNotIn(self.GEHEIM, json.dumps(st))
        self.assertIn(self.s.ONLINE_STALE, st['warnungen'])
        self.assertTrue(self.s.online_problem())
        self.assertEqual(self.s.daily(time.time()), ['gesichert', 'aufgeräumt', 'geprüft', 'Probe'])
        self.geheim(self.GEHEIM)
        self.assertEqual(self.s.daily(time.time() + 8 * 86400), ['gesichert', 'Onlinespeicher gesichert', 'aufgeräumt', 'geprüft', 'Onlinespeicher geprüft'])

    def test_entfernen_und_wieder_anbinden(self):
        self.online()
        self.s.backup()
        pw2 = (self.t / 'etc/praxisherz/sicherung/passwort-online').read_text()
        self.assertIn('bleiben beim Anbieter', self.s.online_remove())
        st = self.status()
        self.assertIsNone(st['online'])
        self.assertFalse(any('Onlinespeicher' in w for w in st['warnungen']))
        self.assertTrue((self.wolke / 'config').is_file())
        self.s.backup()
        self.assertIsNone(self.status().get('online_sicherung'))
        self.s.online_setup(dict(self.ANGABEN), 'Praxis Beispiel')            # dieselbe Ablage, dasselbe Passwort
        self.assertEqual((self.t / 'etc/praxisherz/sicherung/passwort-online').read_text(), pw2)
        self.s.online_remove()
        with self.assertRaises(self.s.Fehler):
            self.s.online_remove()

    def test_fremde_sicherung_im_ordner(self):
        self.online()
        self.s.online_remove()
        (self.t / 'etc/praxisherz/sicherung/passwort-online').unlink()
        with self.assertRaisesRegex(self.s.Fehler, 'anderen Passwort'):
            self.s.online_setup(dict(self.ANGABEN), 'Praxis Beispiel')
        self.assertFalse((self.t / 'etc/praxisherz/sicherung/passwort-online').exists())

    def test_totalausfall_aus_dem_onlinespeicher(self):
        self.online()
        self.s.backup()
        pw1 = (self.t / 'etc/praxisherz/sicherung/passwort').read_text()
        pw2 = (self.t / 'etc/praxisherz/sicherung/passwort-online').read_text()
        for d in ('etc/praxisherz', 'data', 'repo-eltern/repo'):                   # Server und NAS sind weg
            shutil.rmtree(self.t / d)
        (self.t / 'data/core').mkdir(parents=True)
        (self.t / 'etc/praxisherz').mkdir(parents=True)
        ziel = dict(self.ANGABEN, art='s3')
        with self.assertRaises(self.s.Fehler):
            self.s.full_restore(ziel, 'falsches-passwort')
        self.assertFalse((self.t / 'etc/praxisherz/sicherung/passwort-online').exists(), 'falsches Passwort bleibt liegen')
        self.assertTrue(self.s.full_restore(ziel, pw2.strip()))
        self.assertEqual(self.db_value(), 'erste Fassung')
        self.assertEqual((self.t / 'etc/praxisherz/ca/ca.key').read_text(), 'erfundener-ca-schluessel')
        s = self.s.settings()
        self.assertEqual(s['ziel']['art'], 'lokal', 'das erste Ziel bleibt das erste Ziel')
        self.assertEqual((s['online']['bucket'], s['online']['geheim']), ('praxis-beispiel', self.GEHEIM))
        self.assertEqual((self.t / 'etc/praxisherz/sicherung/passwort').read_text(), pw1, 'Passwort der ersten Sicherung kommt aus dem Onlinespeicher zurück')
        self.assertEqual((self.t / 'etc/praxisherz/sicherung/passwort-online').read_text(), pw2)

    def test_export_ohne_online_passwort(self):
        self.online()
        for mit in (False, True):
            self.s.export_settings('Ein-sehr-langes-Export-Passwort', mit)
            datei = next((self.t / 'data/sicherung/export').glob('*.kse'))
            namen = self.s.import_settings(datei, 'Ein-sehr-langes-Export-Passwort', False, self.t / f'ausgepackt-{mit}')
            self.assertEqual(any(n.endswith('sicherung/passwort-online') for n in namen), mit)

    def test_ueber_anfragen(self):
        self.ready()
        req = self.t / 'anfragen/sicherung.json'
        req.write_text(json.dumps({'action': 'online-einrichten', 'online': self.ANGABEN, 'praxis': 'Praxis Beispiel'}))
        self.s.handle()
        self.assertTrue(self.status()['letzte']['ok'], self.status()['letzte'])
        req.write_text(json.dumps({'action': 'jetzt'}))
        self.s.handle()
        self.assertIn('Auch im Onlinespeicher', self.status()['letzte']['meldung'])
        req.write_text(json.dumps({'action': 'online-pruefen'}))
        self.s.handle()
        self.assertTrue(self.status()['letzte']['ok'])
        req.write_text(json.dumps({'action': 'online-entfernen'}))
        self.s.handle()
        self.assertIsNone(self.status()['online'])

    # ---- Speicher mit SFTP-Zugang (z. B. Storage Box) als zweites Ziel ----
    def box(self, art='sftp'):
        (self.t / 'etc/praxisherz/verbindungen').mkdir(parents=True, exist_ok=True)
        ziel = {'id': 'box', 'name': 'Storage Box', 'art': art, 'host': 'u000000.example.org', 'ordner': '', 'benutzer': 'u000000'}
        ziel.update({'port': 23, 'hostkey': 'u000000.example.org ssh-ed25519 ' + 'A' * 68} if art == 'sftp' else {'freigabe': 'daten', 'passwort': 'x'})
        (self.t / 'etc/praxisherz/verbindungen/konfiguration.json').write_text(json.dumps({'ablage': [ziel]}))
        (self.t / 'data/ablage/.ssh').mkdir(parents=True, exist_ok=True)
        (self.t / 'data/ablage/.ssh/id_ed25519').write_text(Schluesselblatt.KEY + '\n')
        self.kiste = self.t / 'sftp/u000000@u000000.example.org/praxisherz-sicherung'

    def test_sftp_speicher_als_zweites_ziel(self):
        self.ready()
        self.box()
        (self.t / 'data/sicherung/blatt.html').unlink()
        self.assertIn('Onlinespeicher eingerichtet', self.s.online_setup({'art': 'ziel', 'id': 'box', 'ordner': ''}, 'Praxis Beispiel'))
        o = self.s.settings()['online']
        self.assertEqual((o['art'], o['zweit'], o['id'], o['ordner']), ('ziel', True, 'box', 'praxisherz-sicherung'))
        self.assertTrue((self.kiste / 'config').is_file())
        pw2 = (self.t / 'etc/praxisherz/sicherung/passwort-online').read_text().strip()
        self.assertEqual(json.loads((self.kiste / 'config').read_text())['pw'], pw2, 'SFTP-Onlinespeicher braucht das eigene Passwort')
        html = (self.t / 'data/sicherung/blatt.html').read_text()
        for teil in (pw2, 'u000000.example.org', '<code style="font-size:11pt;word-break:break-all">23</code>', 'BEGIN OPENSSH PRIVATE KEY',
                     'Onlinespeicher (zweite Sicherung)', 'Fingerabdruck des Servers'):
            self.assertIn(teil, html)
        st = self.status()
        self.assertEqual((st['online']['anbieter'], st['online']['endpunkt'], st['online']['ordner']), ('sftp', 'u000000.example.org:23', 'praxisherz-sicherung'))
        self.assertIn('Storage Box', st['online']['name'])
        self.s.backup()
        st = self.status()
        self.assertTrue(st['letzte_sicherung']['ok'] and st['online_sicherung']['ok'])
        snap = next((self.kiste / 'snapshots').iterdir()) / 'daten'
        self.assertTrue((snap / str(self.t / 'data/ablage/.ssh/id_ed25519').lstrip('/')).is_file())
        self.assertFalse((snap / str(self.t / 'etc/praxisherz/sicherung/passwort-online').lstrip('/')).exists())
        self.assertIn('in Ordnung', self.s.online_care())
        # Totalausfall: Server und erstes Ziel weg, zurück aus der Storage Box.
        pw1 = (self.t / 'etc/praxisherz/sicherung/passwort').read_text()
        direkt = json.loads((self.t / 'etc/praxisherz/verbindungen/konfiguration.json').read_text())['ablage'][0]
        for d in ('etc/praxisherz', 'data', 'repo-eltern/repo'):
            shutil.rmtree(self.t / d)
        (self.t / 'data/core').mkdir(parents=True)
        (self.t / 'etc/praxisherz').mkdir(parents=True)
        # Ohne Schlüssel vom Blatt (der erfundene Testschlüssel besteht die Prüfung durch ssh-keygen nicht; die hat ihren eigenen Test).
        self.assertTrue(self.s.full_restore({'art': 'ziel', 'zweit': True, 'direkt': direkt, 'ordner': 'praxisherz-sicherung'}, pw2))
        self.assertEqual(self.db_value(), 'erste Fassung')
        self.assertEqual((self.t / 'etc/praxisherz/sicherung/passwort').read_text(), pw1)
        self.assertEqual((self.t / 'etc/praxisherz/sicherung/passwort-online').read_text().strip(), pw2)
        self.assertEqual((self.s.settings()['ziel']['art'], self.s.settings()['online']['id']), ('lokal', 'box'))

    def test_sftp_speicher_pruefen(self):
        self.ready()
        with self.assertRaisesRegex(self.s.Fehler, 'gibt es unter Verbindungen nicht'):
            self.s.check_online({'art': 'ziel', 'id': 'box'})
        self.box('smb')
        with self.assertRaisesRegex(self.s.Fehler, 'nur ein Speicher mit SFTP'):
            self.s.check_online({'art': 'ziel', 'id': 'box'})
        self.box()
        with self.assertRaises(self.s.ablage.Fehler):
            self.s.check_online({'art': 'ziel', 'id': 'box', 'ordner': '../x'})
        echt = self.s.settings
        self.s.settings = lambda: {**echt(), 'ziel': {'art': 'ziel', 'id': 'box', 'ordner': 'a'}}
        with self.assertRaisesRegex(self.s.Fehler, 'schon das erste Ziel'):
            self.s.check_online({'art': 'ziel', 'id': 'box', 'ordner': 'b'})

    def test_gleiche_liste_in_php(self):
        php = (ROOT / 'core/php/Backup.php').read_text(encoding='utf-8')
        for kennung, a in self.s.ANBIETER.items():
            self.assertIn(f"'{kennung}' => ['{a['name']}'", php)
            for host, (ort, _) in a['orte'].items():
                self.assertIn(f"'{host}' => '{ort}'", php)


def stat_mode(p):
    return os.stat(p).st_mode & 0o777


class Einstellungen(Umgebung):
    def test_export_und_einspielen(self):
        (self.t / 'data/beispiel').mkdir()
        (self.t / 'data/beispiel/einstellungen.json').write_text('{"drucker": "Empfang"}')
        (self.t / 'data/beispiel/daten.sqlite').write_text('keine Einstellung')
        (self.t / 'data/core/modules.json').write_text(json.dumps({'modules': [{'module': {'id': 'beispiel'},
                                                                               'backup': {'paths': [], 'settings': [str(self.t / 'data/beispiel/einstellungen.json')]}}]}))
        self.ready()
        with self.assertRaises(self.s.Fehler):
            self.s.export_settings('zu-kurz')
        msg = self.s.export_settings('Ein-sehr-langes-Export-Passwort')
        self.assertIn('exportiert', msg)
        e = self.status()['export']
        f = self.t / 'data/sicherung/export' / e['datei']
        self.assertEqual(stat.S_IMODE(f.stat().st_mode), 0o640)
        raw = f.read_bytes()
        self.assertTrue(raw.startswith(b'PRAXISHERZ-EINSTELLUNGEN 1 '))
        for secret in (b'erfundener-ca-schluessel', b'Empfang', b'hostnames'):
            self.assertNotIn(secret, raw)
        with self.assertRaises(self.s.Fehler):
            self.s.import_settings(f, 'Falsches-Passwort-123', False, self.t / 'ansicht')
        files = self.s.import_settings(f, 'Ein-sehr-langes-Export-Passwort', False, self.t / 'ansicht')
        out = self.t / 'ansicht'
        self.assertEqual((out / str(self.t / 'etc/praxisherz/ca/ca.key').lstrip('/')).read_text(), 'erfundener-ca-schluessel')
        self.assertEqual((out / str(self.t / 'data/beispiel/einstellungen.json').lstrip('/')).read_text(), '{"drucker": "Empfang"}')
        self.assertFalse((out / str(self.t / 'data/beispiel/daten.sqlite').lstrip('/')).exists(), 'Daten statt Einstellungen exportiert')
        self.assertFalse((out / str(self.t / 'etc/praxisherz/sicherung/passwort').lstrip('/')).exists(), 'Sicherungspasswort ohne Auswahl exportiert')
        info = json.loads((out / 'praxisherz-einstellungen.json').read_text())
        self.assertEqual(len(info['dateien']), len(files) - 1)
        users = out / 'benutzer/core.sqlite'
        self.assertEqual(sqlite3.connect(users).execute('SELECT v FROM t').fetchone()[0], 'erste Fassung')
        # Mit Sicherungspasswort; der vorige Export wird ersetzt.
        self.s.export_settings('Ein-sehr-langes-Export-Passwort', True)
        self.assertEqual(len(list((self.t / 'data/sicherung/export').glob('*.kse'))), 1)
        g = self.t / 'data/sicherung/export' / self.status()['export']['datei']
        files = self.s.import_settings(g, 'Ein-sehr-langes-Export-Passwort', False, self.t / 'ansicht2')
        self.assertIn('/' + str(self.t / 'etc/praxisherz/sicherung/passwort').lstrip('/'), files)
        # Veränderte Datei wird abgelehnt.
        bad = bytearray(g.read_bytes())
        bad[-20] ^= 1
        g.write_bytes(bytes(bad))
        with self.assertRaisesRegex(self.s.Fehler, 'verändert'):
            self.s.import_settings(g, 'Ein-sehr-langes-Export-Passwort', False, self.t / 'ansicht3')
        self.s.clean_exports(-1)
        self.assertIsNone(self.status()['export'])

    def test_benutzer_nie_durch_verweise(self):
        core, fremd, zwischen = self.t / 'data/core', self.t / 'fremd', self.t / 'zwischen'
        core.mkdir(parents=True, exist_ok=True)
        zwischen.mkdir()
        fremd.write_text('fremd')
        for n in ('.core.sqlite.import', '.core.sqlite.neu'):
            (core / n).symlink_to(fremd)
        quelle = self.t / 'quelle.sqlite'
        con = sqlite3.connect(quelle)
        con.execute('CREATE TABLE users (id INTEGER)')
        con.commit()
        con.close()
        with open(quelle, 'rb') as q:
            self.s._restore_users(q, zwischen)
        self.assertEqual(fremd.read_text(), 'fremd')
        self.assertFalse((core / 'core.sqlite').is_symlink())
        self.assertEqual(stat.S_IMODE((core / 'core.sqlite').stat().st_mode), 0o600)
        self.assertEqual((core / 'core.sqlite').read_bytes(), quelle.read_bytes())

    def test_unerwartete_eintraege(self):
        import io
        import subprocess
        import tarfile
        buf = io.BytesIO()
        with tarfile.open(fileobj=buf, mode='w:gz') as tar:
            ti = tarfile.TarInfo('etc/passwd')
            ti.size = 1
            tar.addfile(ti, io.BytesIO(b'x'))
        f = self.t / 'boese.kse'
        subprocess.run([self.s.TRESOR, 'verschluesseln', str(f)], input=b'Ein-sehr-langes-Export-Passwort\n' + buf.getvalue(), check=True)
        with self.assertRaisesRegex(self.s.Fehler, 'Unerwarteter Eintrag'):
            self.s.import_settings(f, 'Ein-sehr-langes-Export-Passwort', False, self.t / 'x')


class Anfragen(Umgebung):
    def request(self, data):
        (self.t / 'anfragen/sicherung.json').write_text(json.dumps(data) if not isinstance(data, str) else data)
        self.s.handle()
        return self.status()

    def test_ablauf_ueber_anfragen(self):
        s = self.request({'action': 'einrichten', 'ziel': {'art': 'lokal', 'pfad': str(self.t / 'repo-eltern' / 'repo')}, 'praxis': 'Praxis Beispiel'})
        self.assertTrue(s['letzte']['ok'], s)
        s = self.request({'action': 'jetzt'})
        self.assertIn('Gesichert', s['letzte']['meldung'])
        self.assertEqual(len(s['schnappschuesse']), 1)
        s = self.request({'action': 'blatt-gedruckt'})
        self.assertFalse((self.t / 'data/sicherung/blatt.html').exists())
        s = self.request({'action': 'nas-schnappschuesse', 'bestaetigt': True})
        self.assertEqual(s['warnungen'], [])
        s = self.request({'action': 'aufbewahren', 'aufbewahren': {'daily': 14, 'weekly': 8, 'monthly': 24, 'yearly': 10}})
        self.assertEqual(self.s.settings()['aufbewahren']['daily'], 14)
        self.assertEqual(self.s.read_status()['aufbewahren'], {'daily': 14, 'weekly': 8, 'monthly': 24, 'yearly': 10})   # für die Anzeige
        for bad in ({'action': 'aufbewahren', 'aufbewahren': {'daily': -1, 'weekly': 1, 'monthly': 1, 'yearly': 1}},
                    {'action': 'aufbewahren', 'aufbewahren': {'daily': 0, 'weekly': 0, 'monthly': 0, 'yearly': 0}},
                    {'action': 'wiederherstellen', 'teil': '../core', 'snapshot': 'latest'}, {'action': 'loeschen'}, 'kein json'):
            with self.subTest(bad):
                self.assertFalse(self.request(bad)['letzte']['ok'])
        os.environ['PRAXISHERZ_SICHERUNG_UID'] = str(os.getuid() + 1)
        self.assertFalse(self.request({'action': 'jetzt'})['letzte']['ok'])
        self.assertFalse((self.t / 'anfragen/sicherung.json').exists())


if __name__ == '__main__':
    unittest.main()
