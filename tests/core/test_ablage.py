"""Tests für Netzwerkspeicher (core/lib/praxisherz/ablage.py) und zentrale Verbindungen (core/lib/praxisherz/verbindungen.py).

Nachgebautes NAS: ein Ordner und nachgebaute Programme smbclient, sftp und ssh-keyscan. Für T2med ein echter kleiner
HTTPS-Server auf localhost mit eigenem Testzertifikat. Nur erfundene Zugangsdaten und Namen (example.org).
"""
import http.server
import glob
import importlib
import re
import io
import contextlib
import time
import json
import os
import shutil
import socket
import ssl
import subprocess
import sys
import tempfile
import threading
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))

FAKE_NAS = r'''#!/usr/bin/env python3
"""Nachgebautes smbclient bzw. sftp: führt cd/mkdir/put/get/rename/del/rm in $FAKE_NAS aus."""
import os, re, shutil, sys
from pathlib import Path
root = Path(os.environ['FAKE_NAS']); prog = Path(sys.argv[0]).name; args = sys.argv[1:]
if prog == 'smbclient':
    script = args[args.index('-c') + 1].split('; ')
    if '-A' in args:
        auth = Path(args[args.index('-A') + 1]).read_text()
        if f"password = {os.environ.get('FAKE_PW', '')}\n" not in auth:
            print('session setup failed: NT_STATUS_LOGON_FAILURE'); sys.exit(1)
    elif os.environ.get('FAKE_GUEST') != '1':
        print('NT_STATUS_ACCESS_DENIED'); sys.exit(1)
    share = args[0].rsplit('/', 1)[1]; base = root / share
else:
    script = [l for l in sys.stdin.read().splitlines() if l]
    known = [a for a in args if a.startswith('UserKnownHostsFile=')][0].split('=', 1)[1]
    if os.environ['FAKE_HOSTKEY'] not in Path(known).read_text():
        print('Host key verification failed.', file=sys.stderr); sys.exit(255)
    base = root / 'sftp'
base.mkdir(parents=True, exist_ok=True); cwd = base
def p(x): x = x.strip('"').replace('\\', '/'); return Path(x) if x.startswith('/tmp') or x.startswith(str(Path(os.environ.get('TMPDIR', '/tmp')))) else cwd / x
for line in script:
    ignore = line.startswith('-'); line = line.lstrip('-')
    parts = re.findall(r'"[^"]*"|\S+', line); cmd, rest = parts[0], [x.strip('"') for x in parts[1:]]
    try:
        if cmd == 'cd':
            cwd = cwd / rest[0].replace('\\', '/')
            if not cwd.is_dir(): raise OSError('kein Ordner')
        elif cmd == 'mkdir':
            t = cwd / rest[0].replace('\\', '/')
            if t.exists():
                print('NT_STATUS_OBJECT_NAME_COLLISION' if prog == 'smbclient' else 'mkdir failed');
                if not ignore and prog != 'smbclient': sys.exit(1)
            else: t.mkdir()
        elif cmd == 'put': shutil.copy(rest[0], cwd / rest[1].replace('\\', '/'))
        elif cmd == 'get':
            data = (cwd / rest[0].replace('\\', '/')).read_bytes()
            if os.environ.get('FAKE_CORRUPT') == '1': data = data + b'x'
            Path(rest[1]).write_bytes(data)
        elif cmd == 'rename': os.replace(cwd / rest[0].replace('\\', '/'), cwd / rest[1].replace('\\', '/'))
        elif cmd in ('del', 'rm'): (cwd / rest[0].replace('\\', '/')).unlink()
        elif cmd == 'ls':
            if not cwd.is_dir(): raise OSError('kein Ordner')
            for f in sorted(cwd.iterdir()):
                if prog == 'smbclient': print('  %-30s %s %9d  Mon Jan  1 00:00:00 2024' % (f.name, 'D' if f.is_dir() else 'A', 0 if f.is_dir() else f.stat().st_size))
                else: print(f.name)
    except OSError as e:
        print('NT_STATUS_OBJECT_PATH_NOT_FOUND' if prog == 'smbclient' else str(e)); sys.exit(1)
'''
import base64 as _b64  # noqa: E402


def _ed25519(seed: bytes) -> str:
    blob = b'\x00\x00\x00\x0bssh-ed25519' + b'\x00\x00\x00\x20' + seed.ljust(32, b'.')[:32]
    return 'ssh-ed25519 ' + _b64.b64encode(blob).decode()


HOSTKEY = 'nas.example.org ' + _ed25519(b'testschluessel-nas')
OTHER_KEY = 'nas.example.org ' + _ed25519(b'anderer-schluessel')


_NAMENSSUCHE = socket.getaddrinfo


def namenssuche(host, *a, **kw):
    """Erfundene Namen (example.org) gibt es nicht: gleich melden, statt je Test auf die Namensserver des Netzes zu warten."""
    if str(host).endswith('example.org'):
        raise socket.gaierror(socket.EAI_NONAME, 'Name or service not known')
    return _NAMENSSUCHE(host, *a, **kw)


# Hier ist die T2med-API freigeschaltet; die Sperre prüft test_t2med_api.py
FREI = mock.patch('praxisherz.t2med_api.frei', return_value=True)


def setUpModule():
    FREI.start()


def tearDownModule():
    FREI.stop()


class Umgebung(unittest.TestCase):
    def setUp(self):
        sucher = mock.patch('socket.getaddrinfo', namenssuche)
        sucher.start()
        self.addCleanup(sucher.stop)
        self.t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, self.t)
        (self.t / 'bin').mkdir()
        for name in ('smbclient', 'sftp'):
            (self.t / 'bin' / name).write_text(FAKE_NAS)
            (self.t / 'bin' / name).chmod(0o755)
        (self.t / 'bin' / 'ssh-keyscan').write_text(f'#!/bin/sh\necho "# kommentar"\necho "{HOSTKEY}"\n')
        (self.t / 'bin' / 'ssh-keyscan').chmod(0o755)
        (self.t / 'nas').mkdir()
        (self.t / 'ssh').mkdir()
        (self.t / 'ssh' / 'id_ed25519.pub').write_text('ssh-ed25519 AAAATESTSCHLUESSEL ph-ablage@praxisherz\n')
        env = {'PRAXISHERZ_ABLAGE_ZIELE': self.t / 'etc/ablage.json', 'PRAXISHERZ_ABLAGE_SPOOL': self.t / 'spool', 'PRAXISHERZ_ABLAGE_STATE': self.t / 'state-ablage',
               'PRAXISHERZ_SMBCLIENT': self.t / 'bin/smbclient', 'PRAXISHERZ_SFTP': self.t / 'bin/sftp', 'PRAXISHERZ_SSH_KEYSCAN': self.t / 'bin/ssh-keyscan',
               'PRAXISHERZ_ABLAGE_SCHLUESSEL': self.t / 'ssh/id_ed25519', 'FAKE_NAS': self.t / 'nas', 'FAKE_PW': 'Nas-Passwort-1', 'FAKE_HOSTKEY': HOSTKEY.split(' ', 1)[1],
               'PRAXISHERZ_VERB_ETC': self.t / 'etc',
               'PRAXISHERZ_SYSTEMD_CREDS': ROOT / 'tests/core/fake_systemd_creds.py', 'PRAXISHERZ_VERB_SCHLUESSEL': self.t / 'schluessel',
               'PRAXISHERZ_VERB_STATE': self.t / 'state-verb',
               'PRAXISHERZ_VERB_REQUEST': self.t / 'anfragen/verbindungen.json', 'PRAXISHERZ_VERB_MODULES': self.t / 'modules.json', 'PRAXISHERZ_VERB_CHOWN': '0',
               'PRAXISHERZ_VERB_UID': os.getuid(), 'PRAXISHERZ_NACHRICHTEN_SPOOL': self.t / 'nachrichten', 'PRAXISHERZ_NACHRICHTEN_KONFIG': self.t / 'etc/nachrichten.json',
               'PRAXISHERZ_NACHRICHTEN_STATE': self.t / 'state-nachrichten', 'PRAXISHERZ_GOOGLE_SPOOL': self.t / 'google',
               'PRAXISHERZ_KI_SPOOL': self.t / 'ki', 'PRAXISHERZ_KI_KONFIG': self.t / 'etc/ki.json', 'PRAXISHERZ_KI_STATE': self.t / 'state-ki'}
        patcher = mock.patch.dict(os.environ, {k: str(v) for k, v in env.items()})
        patcher.start()
        self.addCleanup(patcher.stop)
        import praxisherz.ablage
        import praxisherz.ki
        import praxisherz.verbindungen
        self.ki = importlib.reload(praxisherz.ki)
        self.ab = importlib.reload(praxisherz.ablage)
        self.vb = importlib.reload(praxisherz.verbindungen)
        (self.t / 'anfragen').mkdir()

    SMB = {'id': 'steuerbuero', 'name': 'Steuerbüro', 'art': 'smb', 'host': 'nas.example.org', 'freigabe': 'praxis', 'ordner': 'Praxisherz/Ablage',
           'benutzer': 'praxisherz', 'passwort': 'Nas-Passwort-1'}
    SFTP = {'id': 'sicherung', 'name': 'NAS (SFTP)', 'art': 'sftp', 'host': 'nas.example.org', 'port': 22, 'ordner': 'praxisherz', 'benutzer': 'praxisherz',
            'hostkey': HOSTKEY}

    def targets(self, *targets):
        (self.t / 'etc').mkdir(exist_ok=True)
        (self.t / 'etc' / 'ablage.json').write_text(json.dumps({'ziele': list(targets)}))

    def job(self, module='kasse', name='2026-03-15_RE-42_42,50EUR.pdf', ziel='steuerbuero', data=b'%PDF-1.4 erfunden', job='auftrag-0001', **extra):
        d = self.t / 'spool' / module
        d.mkdir(parents=True, exist_ok=True)
        (d / f'{job}.daten').write_bytes(data)
        (d / f'{job}.json').write_text(json.dumps({'ziel': ziel, 'ordner': 'Rechnungen/{jahr}/{monat}', 'name': name, 'jahr': '2026', 'monat': '03', **extra}))
        return d


class Ziele(Umgebung):
    def test_gueltig(self):
        t = self.ab.check_target(self.SMB)
        self.assertEqual((t['art'], t['ordner'], t['gast']), ('smb', 'Praxisherz/Ablage', False))
        self.assertEqual(self.ab.check_target(self.SFTP)['port'], 22)
        self.assertTrue(self.ab.check_target({**self.SMB, 'gast': True, 'benutzer': '', 'passwort': ''})['gast'])

    def test_ungueltig(self):
        for change in ({'id': 'X'}, {'name': ''}, {'host': 'nas;rm'}, {'host': ''}, {'freigabe': 'a/b'}, {'ordner': '../etc'}, {'ordner': 'a/../../b'},
                       {'benutzer': 'a b'}, {'passwort': 'a\nb'}, {'art': 'ftp'}, {'ordner': 'a"b'}, {'ordner': 'Rechnungen/{jahr}'}):
            with self.subTest(change), self.assertRaises(self.ab.Fehler):
                self.ab.check_target({**self.SMB, **change})
        for change in ({'port': 0}, {'port': '22'}, {'hostkey': 'irgendwas'}, {'benutzer': ''}):
            with self.subTest(change), self.assertRaises(self.ab.Fehler):
                self.ab.check_target({**self.SFTP, **change})

    def test_pfade(self):
        self.assertEqual(self.ab.folder_for('Rechnungen/{jahr}/{monat}', '2026', '03'), 'Rechnungen/2026/03')
        for bad in ('a;b', 'a"b', 'a\\b', 'a*b', 'a\nb'):
            with self.subTest(bad), self.assertRaises(self.ab.Fehler):
                self.ab.quote(bad)
        with self.assertRaises(self.ab.Fehler):
            self.ab.folder_for('x', '26', '3')


class Ablage(Umgebung):
    def test_smb_ablegen(self):
        self.targets(self.SMB)
        d = self.job()
        jobs = self.ab.process()
        self.assertEqual(jobs['kasse/auftrag-0001']['zustand'], 'abgelegt', jobs)
        self.assertEqual((self.t / 'nas/praxis/Praxisherz/Ablage/Rechnungen/2026/03/2026-03-15_RE-42_42,50EUR.pdf').read_bytes(), b'%PDF-1.4 erfunden')
        self.assertEqual(jobs['kasse/auftrag-0001']['pfad'], 'Praxisherz/Ablage/Rechnungen/2026/03/2026-03-15_RE-42_42,50EUR.pdf')
        self.assertEqual(list(d.iterdir()), [])
        self.assertFalse(list((self.t / 'nas').rglob('*.part')))
        self.job(job='auftrag-0002', name='zweite.pdf')
        self.assertEqual(self.ab.process()['kasse/auftrag-0002']['zustand'], 'abgelegt')      # Ordner gibt es schon

    def lauschen(self, ziel='steuerbuero', ordner='Fax-Ausgang', module='fax', **extra):
        d = self.t / 'spool' / module
        d.mkdir(parents=True, exist_ok=True)
        (d / 'lauschen.anfrage').write_text(json.dumps({'ziel': ziel, 'ordner': ordner, **extra}))
        return d

    def test_lauschordner_smb(self):
        self.targets(self.SMB)
        nas = self.t / 'nas/praxis/Praxisherz/Ablage/Fax-Ausgang'
        nas.mkdir(parents=True)
        (nas / 'brief.pdf').write_bytes(b'%PDF-1.4 brief')
        (nas / 'notiz.txt').write_bytes(b'nicht gewollt')
        (nas / 'unter').mkdir()
        (nas / 'halb.pdf.part').write_bytes(b'x')
        (nas / 'Datenschutzerkl\u00e4rung_2.pdf').write_bytes(b'%PDF-1.4 umlaut')                 # Umlaute sind erlaubt
        (nas / 'Ueberweisung (neu).pdf').write_bytes(b'%PDF-1.4 klammer')
        (nas / 'Gr\u00fc\u00dfe;rm.pdf').write_bytes(b'x')                                        # Semikolon bleibt verboten
        (nas / 'a\u0308lter.pdf').write_bytes(b'%PDF-1.4 nfd')                                    # a + Trema (getrennt) wird zu \u00e4
        d = self.lauschen()
        jobs = self.ab.process()
        self.assertEqual(jobs['fax/lauschen']['zustand'], 'ok', jobs)
        self.assertEqual(jobs['fax/lauschen']['anzahl'], 5 - 1)
        self.assertEqual(sorted(p.name for p in (d / 'eingang').iterdir()),
                         ['Datenschutzerkl\u00e4rung_2.pdf', 'Ueberweisung (neu).pdf', 'brief.pdf', '\u00e4lter.pdf'])
        self.assertEqual((d / 'eingang/Datenschutzerkl\u00e4rung_2.pdf').read_bytes(), b'%PDF-1.4 umlaut')
        self.assertTrue((nas / 'Gr\u00fc\u00dfe;rm.pdf').exists(), 'Name mit Semikolon wird nicht angefasst')
        self.assertEqual((d / 'eingang/brief.pdf').read_bytes(), b'%PDF-1.4 brief')
        self.assertEqual(oct((d / 'eingang/brief.pdf').stat().st_mode & 0o777), '0o664')   # Modul liest als Ordnerbesitzer
        self.assertFalse((nas / 'brief.pdf').exists(), 'auf dem NAS gelöscht')
        self.assertTrue((nas / 'notiz.txt').exists() and (nas / 'halb.pdf.part').exists())
        (nas / 'brief.pdf').write_bytes(b'%PDF-1.4 zweiter')                      # gleicher Name: nichts überschreiben
        self.ab.process()
        self.assertEqual(sorted(p.name for p in (d / 'eingang').iterdir()),
                         ['1-brief.pdf', 'Datenschutzerkl\u00e4rung_2.pdf', 'Ueberweisung (neu).pdf', 'brief.pdf', '\u00e4lter.pdf'])
        self.assertEqual((d / 'eingang/brief.pdf').read_bytes(), b'%PDF-1.4 brief')

    def bedingung(self, dienst: str) -> list[str]:
        """Muster der Dienstdatei, mit den Ordnern des Tests."""
        text = (ROOT / 'installer/vorlagen' / dienst).read_text(encoding='utf-8')
        return [m.replace('/var/spool/praxisherz/ablage', str(self.t / 'spool')).replace('/var/lib/praxisherz/ablage', str(self.t / 'state-ablage'))
                for m in re.findall(r'^ConditionPathExistsGlob=\|(\S+)$', text, re.M)]

    def test_lauschdienst_startet_genau_bei_arbeit(self):
        """systemd überspringt den Lauf nur, wenn auch lauschen_nur() nichts täte – für jede Art von Arbeit einzeln geprüft."""
        muster = self.bedingung('praxisherz-ablage-lauschen.service')
        self.targets(self.SMB)
        spool, state = self.t / 'spool', self.t / 'state-ablage'
        faelle = {'nichts': None, 'nur ein Auftrag': spool / 'kasse/auftrag-0001.json', 'Lauschordner': spool / 'dokumente/lauschen.anfrage',
                  'Bilder zurückholen': spool / 'sono/holen/bild-0001.json', 'halb geschrieben': spool / 'sono/holen/.bild-0001.neu', 'Befehl': state / 'befehl-kasse.json'}
        erwartet = {'Lauschordner', 'Bilder zurückholen', 'Befehl'}
        for name, datei in faelle.items():
            for d in (spool, state):
                shutil.rmtree(d, ignore_errors=True)
                d.mkdir()
            if datei:
                datei.parent.mkdir(parents=True, exist_ok=True)
                datei.write_text('{}')
            with mock.patch.object(self.ab, '_sperre', return_value=None) as sperre:      # wird genau dann gerufen, wenn der Lauf Arbeit sieht
                self.ab.lauschen_nur()
            self.assertEqual((any(glob.glob(m) for m in muster), sperre.called), (name in erwartet,) * 2, name)

    def test_lauschen_nur_schnell(self):
        """Der schnelle Durchlauf (alle 15 Sekunden) holt nur Lauschordner-Dateien, ohne Aufträge anzufassen, und lässt sich nicht überlappen."""
        self.targets(self.SMB)
        self.assertEqual(self.ab.lauschen_nur(), {}, 'ohne Anfrage: nichts zu tun')
        nas = self.t / 'nas/praxis/Praxisherz/Ablage/Fax-Ausgang'
        nas.mkdir(parents=True)
        (nas / 'schnell.pdf').write_bytes(b'%PDF-1.4 schnell')
        d = self.lauschen()
        self.job(ziel='synology')                                    # offener Auftrag: darf der schnelle Lauf nicht berühren
        sperre = self.ab._sperre(True)
        self.assertEqual(self.ab.lauschen_nur(), {}, 'läuft der Auftragsdurchlauf, wird ausgesetzt')
        self.assertFalse((d / 'eingang/schnell.pdf').exists())
        sperre.close()
        neu = self.ab.lauschen_nur()
        self.assertEqual(neu['fax/lauschen']['anzahl'], 1)
        self.assertEqual((d / 'eingang/schnell.pdf').read_bytes(), b'%PDF-1.4 schnell')
        status = json.loads((self.ab.STATE / 'status.json').read_text())['auftraege']
        self.assertEqual(status['fax/lauschen']['anzahl'], 1)
        self.assertNotIn('kasse/auftrag-0001', status, 'Aufträge bleiben dem normalen Durchlauf überlassen')

    def test_lauschordner_schreibt_nicht_nur_die_uhrzeit(self):
        self.targets(self.SMB)
        nas = self.t / 'nas/praxis/Praxisherz/Ablage/Fax-Ausgang'
        nas.mkdir(parents=True)
        self.lauschen()
        f = self.ab.STATE / 'status.json'
        self.ab.process()
        erst = f.stat().st_ino
        spaeter = time.time() + 900
        with mock.patch.object(self.ab.time, 'time', return_value=spaeter):
            self.ab.process()
            self.ab.lauschen_nur()
            self.assertEqual(f.stat().st_ino, erst, 'nur die Uhrzeit wäre neu')
            (nas / 'neu.pdf').write_bytes(b'%PDF-1.4 neu')
            self.ab.lauschen_nur()
            zweit = f.stat().st_ino
            self.assertNotEqual(zweit, erst, 'eine neue Datei steht gleich im Stand')
            self.lauschen(ziel='gibtsnicht')
            self.ab.lauschen_nur()
            self.assertEqual(json.loads(f.read_text())['auftraege']['fax/lauschen']['zustand'], 'fehler', 'ein Fehler ebenso')
            dritt = f.stat().st_ino
            self.ab.lauschen_nur()
            self.ab.process()
            self.assertEqual(f.stat().st_ino, dritt, 'derselbe Fehler nur einmal')
            self.lauschen()
            self.ab.lauschen_nur()
            self.assertEqual(json.loads(f.read_text())['auftraege']['fax/lauschen']['zustand'], 'ok')

    def test_lauschordner_sftp_endungen_und_fehler(self):
        self.targets(self.SFTP)
        nas = self.t / 'nas/sftp/praxisherz/Fax-Ausgang'
        nas.mkdir(parents=True)
        (nas / 'a.pdf').write_bytes(b'%PDF-1.4 a')
        (nas / 'b.png').write_bytes(b'png')
        d = self.lauschen(ziel='sicherung', endungen=['pdf', 'png', 'x y'])
        self.assertEqual(self.ab.process()['fax/lauschen']['anzahl'], 2)
        self.assertEqual(sorted(p.name for p in (d / 'eingang').iterdir()), ['a.pdf', 'b.png'])
        self.lauschen(ziel='gibtsnicht')
        self.assertEqual(self.ab.process()['fax/lauschen']['zustand'], 'fehler')
        self.lauschen(ordner='../draussen')
        self.assertEqual(self.ab.process()['fax/lauschen']['zustand'], 'fehler')
        self.lauschen(ordner='nicht-vorhanden')
        self.assertEqual(self.ab.process()['fax/lauschen']['anzahl'], 0)          # fehlender Ordner ist kein Fehler

    def holen(self, job, name='Bild-001.jpg', ziel='steuerbuero', ordner='Sono/4711/2026-01-02_Abdomen_S1', module='sono'):
        d = self.t / 'spool' / module
        for o in ('holen', 'geholt'):
            (d / o).mkdir(parents=True, exist_ok=True)
        (d / 'holen' / f'{job}.json').write_text(json.dumps({'ziel': ziel, 'ordner': ordner, 'name': name}))
        return d

    def test_lesezugriff_holen(self):
        """Module holen einzelne Dateien vom NAS zurück; dort bleibt die Datei liegen. Jede Anfrage wird genau einmal versucht."""
        for target, wurzel in ((self.SMB, 'nas/praxis/Praxisherz/Ablage'), (self.SFTP, 'nas/sftp/praxisherz')):
            self.targets(target)
            nas = self.t / wurzel / 'Sono/4711/2026-01-02_Abdomen_S1'
            nas.mkdir(parents=True)
            (nas / 'Bild-001.jpg').write_bytes(b'JPEG erfunden')
            d = self.holen('anfrage-0001', ziel=target['id'])
            self.holen('anfrage-0002', name='Bild-999.jpg', ziel=target['id'])
            self.holen('anfrage-0003', ordner='../draussen', ziel=target['id'])
            self.holen('anfrage-0004', ordner='Sono/{jahr}', ziel=target['id'])
            self.holen('anfrage-0005', name='../../etc/passwd', ziel=target['id'])
            self.holen('anfrage-0006', ziel='gibtsnicht')
            self.assertEqual(self.ab.lauschen_nur(), {}, 'der schnelle Durchlauf erledigt es, ohne status.json anzufassen')
            self.assertEqual((d / 'geholt/anfrage-0001.daten').read_bytes(), b'JPEG erfunden')
            self.assertEqual(oct((d / 'geholt/anfrage-0001.daten').stat().st_mode & 0o777), '0o664')
            self.assertTrue(json.loads((d / 'geholt/anfrage-0001.json').read_text())['ok'])
            self.assertTrue((nas / 'Bild-001.jpg').is_file(), 'auf dem NAS bleibt die Datei')
            for n in range(2, 7):
                e = json.loads((d / f'geholt/anfrage-000{n}.json').read_text())
                self.assertFalse(e['ok'], n)
                self.assertTrue(e['meldung'], n)
                self.assertFalse((d / f'geholt/anfrage-000{n}.daten').exists(), n)
            self.assertEqual(list((d / 'holen').iterdir()), [], 'keine Wiederholung')
            self.assertFalse((self.t / 'state-ablage/status.json').exists())
            # Auch der stündliche Durchlauf holt; nicht abgeholte Dateien verschwinden nach einer Stunde.
            self.holen('anfrage-0007', ziel=target['id'])
            self.ab.process()
            self.assertTrue((d / 'geholt/anfrage-0007.daten').is_file())
            alt = time.time() - self.ab.HOLEN_ALT - 60
            os.utime(d / 'geholt/anfrage-0001.daten', (alt, alt))
            os.utime(d / 'geholt/anfrage-0001.json', (alt, alt))
            self.holen('anfrage-0008', ziel=target['id'])
            self.ab.lauschen_nur()
            self.assertFalse((d / 'geholt/anfrage-0001.daten').exists() or (d / 'geholt/anfrage-0001.json').exists())
            self.assertTrue((d / 'geholt/anfrage-0008.daten').is_file())
            shutil.rmtree(d)
            (self.t / 'state-ablage/status.json').unlink()
        # Ohne den Ordner „geholt“ (legt nur die Basis an) passiert nichts.
        d = self.t / 'spool/sono'
        (d / 'holen').mkdir(parents=True)
        (d / 'holen/anfrage-0009.json').write_text(json.dumps({'ziel': 'sicherung', 'ordner': 'Sono', 'name': 'Bild-001.jpg'}))
        self.ab.lauschen_nur()
        self.assertFalse((d / 'geholt').exists())

    def test_lesezugriff_ordnerliste(self):
        """Module fragen nur die Dateinamen eines Ordners ab (Fax: aus dem Exportordner entfernte Faxe archivieren). Fehler nie als leere Liste."""
        for target, wurzel in ((self.SMB, 'nas/praxis/Praxisherz/Ablage'), (self.SFTP, 'nas/sftp/praxisherz')):
            self.targets(target)
            nas = self.t / wurzel / 'Fax-Eingang/2026/03'
            nas.mkdir(parents=True)
            (nas / '2026-03-01_10-15_Klinik_Beispiel_2S_100123.pdf').write_bytes(b'PDF erfunden')
            (nas / 'Unterordner').mkdir()
            d = self.t / 'spool/fax'
            for o in ('holen', 'geholt'):
                (d / o).mkdir(parents=True, exist_ok=True)
            anfragen = {'liste-0001': 'Fax-Eingang/2026/03', 'liste-0002': 'Fax-Eingang/2026/04', 'liste-0003': '../draussen'}
            for job, ordner in anfragen.items():
                (d / 'holen' / f'{job}.json').write_text(json.dumps({'art': 'liste', 'ziel': target['id'], 'ordner': ordner}))
            self.ab.lauschen_nur()
            e = json.loads((d / 'geholt/liste-0001.json').read_text())
            self.assertEqual((e['ok'], e['namen'], e['vollstaendig']), (True, ['2026-03-01_10-15_Klinik_Beispiel_2S_100123.pdf'], True))
            self.assertFalse((d / 'geholt/liste-0001.daten').exists())
            self.assertTrue((nas / '2026-03-01_10-15_Klinik_Beispiel_2S_100123.pdf').is_file(), 'nichts gelöscht')
            for job in ('liste-0002', 'liste-0003'):
                e = json.loads((d / f'geholt/{job}.json').read_text())
                self.assertFalse(e['ok'], job)
                self.assertNotIn('namen', e, 'fehlender Ordner ist keine leere Liste')
            shutil.rmtree(d)
            (self.t / 'state-ablage/status.json').unlink(missing_ok=True)

    def test_sftp_ablegen_und_serverschluessel(self):
        self.targets(self.SFTP)
        self.job(ziel='sicherung')
        self.assertEqual(self.ab.process()['kasse/auftrag-0001']['zustand'], 'abgelegt')
        self.assertTrue((self.t / 'nas/sftp/praxisherz/Rechnungen/2026/03/2026-03-15_RE-42_42,50EUR.pdf').is_file())
        self.targets({**self.SFTP, 'hostkey': OTHER_KEY})
        self.job(ziel='sicherung', job='auftrag-0002')
        self.assertEqual(self.ab.process()['kasse/auftrag-0002']['zustand'], 'fehler')     # anderer Serverschlüssel
        self.targets({**self.SFTP, 'hostkey': ''})
        self.assertIn('nicht bestätigt', self.ab.process()['kasse/auftrag-0002']['meldung'])

    def test_falsches_passwort_wiederholen_und_aufgeben(self):
        self.targets({**self.SMB, 'passwort': 'falsch'})
        d = self.job()
        j = self.ab.process()['kasse/auftrag-0001']
        self.assertEqual((j['zustand'], j['versuche']), ('fehler', 1))
        self.assertIn('NT_STATUS_LOGON_FAILURE', j['meldung'])
        self.assertTrue((d / 'auftrag-0001.daten').exists())
        self.assertEqual(self.ab.process()['kasse/auftrag-0001']['versuche'], 2)
        # Ist nur das Ziel nicht erreichbar, wird nie aufgegeben – auch nach Tagen nicht (früher: nach vier Stunden).
        for f in d.iterdir():
            os.utime(f, (1000, 1000))
        with mock.patch.object(self.ab, 'PAUSEN', ((0, 0),)):
            for _ in range(3):
                self.assertEqual(self.ab.process()['kasse/auftrag-0001']['zustand'], 'fehler')
        stand = json.loads((self.t / 'state-ablage/status.json').read_text())
        self.assertEqual(stand['wartend'], {'kasse': {'zahl': 1, 'bytes': 17, 'seit': 1000, 'meldung': stand['auftraege']['kasse/auftrag-0001']['meldung']}})
        self.assertIn('NT_STATUS_LOGON_FAILURE', stand['wartend']['kasse']['meldung'])
        self.assertEqual(stand['aufgegeben'], {})
        self.targets(self.SMB)
        self.assertEqual(self.ab.process()['kasse/auftrag-0001']['zustand'], 'abgelegt')

    def test_wachsende_pause_und_ruhendes_ziel(self):
        self.targets({**self.SMB, 'passwort': 'falsch'}, self.SFTP)
        os.utime(self.t / 'etc/ablage.json', (1000, 1000))
        for n in range(1, 5):
            self.job(job=f'auftrag-000{n}')
        self.job(job='auftrag-0009', ziel='sicherung')
        with mock.patch.object(self.ab.Remote, 'put_verified', autospec=True, side_effect=self.ab.Remote.put_verified) as put:
            jobs = self.ab.process()
        self.assertEqual(put.call_count, 3, 'zwei Fehlschläge genügen, dann ruht das Ziel; andere Ziele laufen weiter')
        self.assertEqual(jobs['kasse/auftrag-0009']['zustand'], 'abgelegt')
        self.assertEqual([jobs[f'kasse/auftrag-000{n}']['versuche'] for n in (1, 2, 3, 4)], [1, 1, 0, 0])
        self.assertIn('antwortet nicht', jobs['kasse/auftrag-0004']['meldung'])
        self.assertEqual([self.ab._pause(n) for n in (1, 11, 12, 47, 48, 500)], [0, 0, 900, 900, 3600, 3600])
        with mock.patch.object(self.ab, 'PAUSEN', ((1, 900), (0, 0))):
            jobs = self.ab.process()
            self.assertEqual([jobs[f'kasse/auftrag-000{n}']['versuche'] for n in (1, 2, 3, 4)], [1, 1, 1, 1])
            self.targets(self.SMB)              # Zugang neu gespeichert: sofort wieder versuchen
            os.utime(self.t / 'etc/ablage.json', (time.time() + 5, time.time() + 5))
            self.assertEqual({j['zustand'] for k, j in self.ab.process().items() if k[-1] in '1234'}, {'abgelegt'})

    def test_nur_ungueltiges_wird_aufgegeben(self):
        self.targets(self.SMB)
        d = self.job(ziel='geloescht')
        self.assertEqual(self.ab.process()['kasse/auftrag-0001']['zustand'], 'fehler')
        for f in d.glob('auftrag*'):
            os.utime(f, (time.time() - 3 * 86400,) * 2)
        self.assertEqual(self.ab.process()['kasse/auftrag-0001']['zustand'], 'aufgegeben')
        self.assertTrue((d / 'fehlgeschlagen' / 'auftrag-0001.daten').exists())
        stand = json.loads((self.t / 'state-ablage/status.json').read_text())
        self.assertEqual((stand['aufgegeben']['kasse']['zahl'], stand['aufgegeben']['kasse']['bytes'], stand['wartend']), (1, 17, {}))

    def test_aufgegebenes_erneut_oder_loeschen(self):
        self.targets(self.SMB)
        for tun, da in (('erneut', True), ('loeschen', False)):
            d = self.job()
            (d / 'fehlgeschlagen').mkdir(exist_ok=True)
            for f in list(d.glob('auftrag*')):
                os.rename(f, d / 'fehlgeschlagen' / f.name)
            self.ab.process()
            self.vb.dispatch({}, {'action': 'ablage-aufgegeben', 'tun': tun, 'modul': 'kasse'})
            self.ab.lauschen_nur()
            self.assertEqual(json.loads((self.t / 'state-ablage/status.json').read_text())['aufgegeben'], {}, 'Anzeige sofort neu')
            self.assertEqual((d / 'auftrag-0001.json').exists(), da)
            self.assertEqual(list((d / 'fehlgeschlagen').iterdir()), [])
            if da:
                self.assertEqual(self.ab.process()['kasse/auftrag-0001']['zustand'], 'abgelegt')
        for falsch in ('../x', 'Kasse', ''):
            with self.assertRaises(self.vb.Fehler):
                self.vb.dispatch({}, {'action': 'ablage-aufgegeben', 'tun': 'loeschen', 'modul': falsch})

    def test_wartendes_sofort_versuchen_oder_verwerfen(self):
        self.targets({**self.SMB, 'passwort': 'falsch'})
        os.utime(self.t / 'etc/ablage.json', (1000, 1000))
        d = self.job()
        self.job(job='auftrag-0002')
        for f in d.glob('auftrag-0001*'):
            os.utime(f, (time.time() - 90000,) * 2)
        with mock.patch.object(self.ab, 'PAUSEN', ((1, 900), (0, 0))):
            self.ab.process()
            self.assertEqual(self.ab.process()['kasse/auftrag-0001']['versuche'], 1, 'in der Pause')
            self.vb.dispatch({}, {'action': 'ablage-aufgegeben', 'tun': 'jetzt', 'modul': 'kasse'})
            self.ab.lauschen_nur()
            with mock.patch.object(self.ab.Remote, 'put_verified', autospec=True, side_effect=self.ab.Fehler('Kontingent voll')) as put:
                self.ab.process()
            self.assertEqual(put.call_count, 2, 'ohne Pause versucht')
        self.assertEqual(json.loads((self.t / 'state-ablage/status.json').read_text())['wartend']['kasse']['meldung'], 'Kontingent voll')
        self.vb.dispatch({}, {'action': 'ablage-aufgegeben', 'tun': 'verwerfen', 'modul': 'kasse'})
        self.ab.lauschen_nur()
        self.assertEqual(sorted(p.name for p in d.glob('auftrag*')), ['auftrag-0002.daten', 'auftrag-0002.json'], 'nur was über einen Tag wartet')
        self.assertEqual(json.loads((self.t / 'state-ablage/status.json').read_text())['wartend']['kasse']['zahl'], 1)

    def test_ausgetauschte_datei_laedt_nie_den_schluessel_hoch(self):
        """Das Modul ersetzt die Datei nach der Prüfung durch einen Verweis auf die Zugangsdaten des Dienstes, dazu Verweis und Pipe von Anfang an."""
        self.targets(self.SMB)
        geheim = self.t / 'schluessel-geheim'
        geheim.write_text('GEHEIM')
        d = self.job()
        echt = self.ab.Remote.mkdirs

        def mkdirs(r, folder):
            (d / 'auftrag-0001.daten').unlink()
            (d / 'auftrag-0001.daten').symlink_to(geheim)
            return echt(r, folder)

        with mock.patch.object(self.ab.Remote, 'mkdirs', mkdirs):
            self.ab.process()
        self.job(job='auftrag-0002')
        (d / 'auftrag-0002.daten').unlink()
        (d / 'auftrag-0002.daten').symlink_to(geheim)
        self.job(job='auftrag-0003')
        (d / 'auftrag-0003.daten').unlink()
        os.mkfifo(d / 'auftrag-0003.daten')
        jobs = self.ab.process()
        self.assertEqual([jobs[f'kasse/auftrag-000{n}']['meldung'] for n in (2, 3)], ['Datei fehlt oder ist zu groß.'] * 2)
        for p in (self.t / 'nas').rglob('*'):
            if p.is_file():
                self.assertNotIn(b'GEHEIM', p.read_bytes())

    def test_beschaedigt_beim_uebertragen(self):
        self.targets(self.SMB)
        self.job()
        os.environ['FAKE_CORRUPT'] = '1'
        j = self.ab.process()['kasse/auftrag-0001']
        self.assertIn('Prüfung nach dem Hochladen', j['meldung'])
        self.assertFalse(list((self.t / 'nas').rglob('2026-03-15_RE-42_42,50EUR.pdf')))

    def test_ungueltige_auftraege(self):
        self.targets(self.SMB)
        self.job(name='../../boese.pdf', job='auftrag-0001')
        self.job(ziel='unbekannt', job='auftrag-0002')
        self.job(name='ohne-endung', job='auftrag-0003')
        d = self.job(job='auftrag-0004', jahr='20x6')
        (d / 'kurz.json').write_text('{}')
        (self.t / 'geheim.json').write_text(json.dumps({'ziel': 'steuerbuero'}))
        (d / 'auftrag-0005.json').symlink_to(self.t / 'geheim.json')
        jobs = self.ab.process()
        for key in ('auftrag-0001', 'auftrag-0002', 'auftrag-0003', 'auftrag-0004', 'kurz', 'auftrag-0005'):
            self.assertEqual(jobs[f'kasse/{key}']['zustand'], 'fehler', key)
        self.assertEqual([p for p in (self.t / 'nas').rglob('*') if p.is_file()], [])

    def test_verbindungstest_hinterlaesst_nichts(self):
        self.assertIn('erfolgreich', self.ab.test_target(self.SMB))
        self.assertEqual([p for p in (self.t / 'nas').rglob('*') if p.is_file()], [])
        with self.assertRaises(self.ab.Fehler):
            self.ab.test_target({**self.SMB, 'passwort': 'falsch'})

    def test_serverschluessel_abrufen(self):
        keys = self.ab.scan_hostkey('nas.example.org', 22)
        self.assertEqual(keys, [HOSTKEY])
        self.assertTrue(self.ab.fingerprint(HOSTKEY).startswith('SHA256:'))
        with self.assertRaises(self.ab.Fehler):
            self.ab.scan_hostkey('nas;rm -rf', 22)


def make_cert(folder: Path, cn='localhost') -> tuple[Path, Path]:
    key, crt = folder / f'{cn}.key', folder / f'{cn}.crt'
    subprocess.run(['openssl', 'req', '-x509', '-newkey', 'ec', '-pkeyopt', 'ec_paramgen_curve:P-256', '-nodes', '-keyout', str(key), '-out', str(crt),
                    '-days', '2', '-subj', f'/CN={cn}', '-addext', f'subjectAltName=DNS:{cn},IP:127.0.0.1'], check=True, capture_output=True)
    return key, crt


class Fhir(http.server.BaseHTTPRequestHandler):
    aufrufe: list = []

    def do_GET(self):
        Fhir.aufrufe.append(self.path)               # die Prüfung darf keinen FHIR-Aufruf machen (kein /metadata, Vorgabe von T2med)
        body = b'{"resourceType":"OperationOutcome"}'
        self.send_response(401)
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def log_message(self, *a):
        pass


class Verbindungen(Umgebung):
    T2MED = {'base_url': 'https://t2med.example.org:16567/aps/fhir/api/r4', 'launch_urls': ['https://t2med.example.org:16567/aps/fhir/api/r4'], 'api_key': 'geheim-1'}
    MAIL = {'host': 'smtp.example.org', 'port': 587, 'sicherheit': 'starttls', 'benutzer': 'praxis@example.org', 'passwort': 'Mail-Passwort-1', 'absender': 'praxis@example.org'}

    def registry(self, extra_connections=()):
        reg = json.loads(subprocess.run([sys.executable, '-IB', str(ROOT / 'core/bin/praxisherz-modul-pruefen'), '--alle', '--json', str(ROOT / 'modules')],
                                        capture_output=True, text=True, check=True).stdout)
        other = json.loads(json.dumps(reg['modules'][0]))
        other['module']['id'], other['module']['name'] = 'zeit', 'Zeiterfassung'
        other['connections'] = list(extra_connections)
        reg['modules'].append(other)
        (self.t / 'modules.json').write_text(json.dumps(reg))
        (self.t / 'modules.json').chmod(0o644)

    def adresse(self, **mehr):
        """Eingabe „E-Mail-Adresse“ der Basis (nur Senden, wenn nichts anderes gesagt ist)."""
        m = self.MAIL
        return {'konto': '', 'fach': '', 'adresse': m['absender'], 'benutzer': m['benutzer'], 'passwort': m['passwort'], 'senden': True, 'host': m['host'], 'port': m['port'],
                'sicherheit': m['sicherheit'], 'empfangen': False, 'empfang': {}, **mehr}

    def request(self, data):
        (self.t / 'anfragen' / 'verbindungen-0000000000000001-00000000000000aa.json').write_text(json.dumps(data))
        self.vb.handle()
        return json.loads((self.t / 'state-verb' / 'status.json').read_text())

    def test_t2med_pruefung(self):
        c = {}
        self.vb.set_t2med(c, self.T2MED)
        self.assertEqual(c['t2med']['launch_urls'], ['https://t2med.example.org:16567/aps/fhir/api/r4'])
        for change in ({'base_url': 'http://t2med.example.org/fhir'}, {'base_url': 'https://user@t2med.example.org/'}, {'base_url': 'https://t2med.example.org/?x=1'},
                       {'base_url': 'https://t2med.example.org/../x'}, {'launch_urls': ['https://evil example']}, {'launch_urls': 'x'}, {'api_key': 'a\nb'},
                       {'pin': True}, {'ca_pem': 'kein zertifikat'}):
            with self.subTest(change), self.assertRaises(self.vb.Fehler):
                self.vb.set_t2med({}, {**self.T2MED, **change})
        c3 = {'t2med': dict(c['t2med'], ca_pem='x')}
        self.vb.set_t2med(c3, {**self.T2MED, 'api_key': '', 'api_key_entfernen': True})
        self.assertEqual((c3['t2med']['api_key'], c3['t2med']['ca_pem']), ('', 'x'), 'Schlüssel entfernen darf das Zertifikat nicht löschen')
        c2 = {}
        self.vb.set_t2med(c2, {**self.T2MED, 'api_key': '  geheim-2 \t'})
        self.assertEqual(c2['t2med']['api_key'], 'geheim-2', 'Leerzeichen am Rand bleiben im Schlüssel')
        self.vb.set_t2med(c, {**self.T2MED, 'api_key': ''})
        self.assertEqual(c['t2med']['api_key'], 'geheim-1', 'leerer Schlüssel überschreibt den gespeicherten')

    def test_mail_pruefung(self):
        c = {}
        self.vb.set_mail(c, self.MAIL)
        self.vb.set_mail(c, {**self.MAIL, 'passwort': ''})
        self.assertEqual(c['mail']['passwort'], 'Mail-Passwort-1')
        for change in ({'host': 'a b'}, {'port': 0}, {'sicherheit': 'none'}, {'absender': 'keine-adresse'}, {'passwort': 'a\x00'}):
            with self.subTest(change), self.assertRaises(self.vb.Fehler):
                self.vb.set_mail({}, {**self.MAIL, **change})

    def test_verteilen_nur_an_anmeldende_module(self):
        self.registry(extra_connections=[{'id': 'ablage', 'purpose': 'Export', 'required': False}])
        s = self.request({'action': 't2med', 'daten': self.T2MED})
        # Ohne eigene Wahl nur GDT: keine Zugangsdaten der FHIR-Schnittstelle beim Modul
        ab_werk = json.loads((self.t / 'etc/module/beispiel.json').read_text())
        self.assertNotIn('t2med', ab_werk)
        self.assertEqual({k: ab_werk['t2med_zugang'][k] for k in ('weg', 'gdt', 'aufruf', 'ohne')}, {'weg': 'gdt', 'gdt': True, 'aufruf': False, 'ohne': False})
        self.request({'action': 't2med-zugang', 'daten': {'beispiel': {'gdt': False, 'aufruf': True}}})
        self.request({'action': 'mail-adresse', 'daten': self.adresse()})
        self.request({'action': 'ziel', 'daten': self.SMB})
        beispiel = json.loads((self.t / 'etc/module/beispiel.json').read_text())
        self.assertEqual(sorted(beispiel), ['fristen', 'mail', 't2med', 't2med_zugang'])   # beispiel meldet t2med und mail an; die Löschfristen bekommt jedes Modul
        self.assertEqual(beispiel['t2med_zugang'], {'weg': 'fhir', 'gdt': False, 'aufruf': True, 'ohne': False})
        self.assertEqual(beispiel['t2med']['api_key'], 'geheim-1')
        zeit = json.loads((self.t / 'etc/module/zeit.json').read_text())
        self.assertEqual(sorted(zeit), ['ablage', 'fristen'])                   # zeit bekommt weder T2med noch E-Mail
        self.assertEqual(zeit['ablage']['ziele'], [{'id': 'steuerbuero', 'name': 'Steuerbüro'}])
        self.assertNotIn('passwort', json.dumps(zeit))
        self.assertEqual(oct((self.t / 'spool/zeit').stat().st_mode & 0o7777), '0o2770')
        for f in ('etc/module/beispiel.json', 'etc/ablage.json', 'schluessel/beispiel.key', 'schluessel/zeit.key'):
            self.assertEqual(oct((self.t / f).stat().st_mode & 0o777), '0o640', f)
        self.assertEqual(oct((self.t / 'etc/konfiguration.json').stat().st_mode & 0o777), '0o600')
        self.assertEqual(json.loads((self.t / 'etc/ablage.json').read_text())['ziele'][0]['passwort'], 'Nas-Passwort-1')
        status = (self.t / 'state-verb/status.json').read_text()
        for secret in ('geheim-1', 'Mail-Passwort-1', 'Nas-Passwort-1'):
            self.assertNotIn(secret, status)
        s = json.loads(status)
        self.assertTrue(s['t2med']['api_key_gesetzt'] and s['mail']['passwort_gesetzt'] and s['ablage'][0]['passwort_gesetzt'])
        self.assertIn({'modul': 'beispiel', 'name': 'Beispielmodul', 'verbindung': 't2med', 'zweck': 'Beispiel: Patient zum Vorgang lesen', 'pflicht': True}, s['nutzung'])
        self.assertEqual(s['sftp_schluessel'], 'ssh-ed25519 AAAATESTSCHLUESSEL ph-ablage@praxisherz')
        key = (self.t / 'schluessel/beispiel.key').read_text()
        self.request({'action': 'verteilen'})
        self.assertEqual((self.t / 'schluessel/beispiel.key').read_text(), key, 'Modulschlüssel neu erzeugt')
        self.request({'action': 't2med', 'loeschen': True})
        self.assertNotIn('t2med', json.loads((self.t / 'etc/module/beispiel.json').read_text()))

    def test_eingang_als_verweis(self):
        """Der Ausgangsordner gehört dem Modul; legt es dort „eingang“ als Verweis an, darf root dessen Ziel nicht umstellen."""
        self.registry(extra_connections=[{'id': 'ablage', 'purpose': 'Export', 'required': False}])
        fremd = self.t / 'fremd'
        fremd.mkdir(mode=0o700)
        (self.t / 'spool/zeit').mkdir(parents=True)
        os.symlink(fremd, self.t / 'spool/zeit/eingang')
        self.request({'action': 'ziel', 'daten': self.SMB})
        self.assertEqual(oct(fremd.stat().st_mode & 0o7777), '0o700')
        self.assertFalse((self.t / 'etc/module/zeit.json').exists() and 'ablage' in json.loads((self.t / 'etc/module/zeit.json').read_text()))
        (self.t / 'spool/zeit/eingang').unlink()
        self.request({'action': 'verteilen'})
        self.assertEqual(oct((self.t / 'spool/zeit/eingang').stat().st_mode & 0o7777), '0o2770')
        self.assertIn('ablage', json.loads((self.t / 'etc/module/zeit.json').read_text()))

    def test_ziele_und_serverschluessel(self):
        self.registry()
        self.request({'action': 'ziel', 'daten': {**self.SFTP, 'hostkey': ''}})
        s = self.request({'action': 'hostkey-holen', 'id': 'sicherung'})
        fp = s['hostkeys']['sicherung'][0]['fingerprint']
        s = self.request({'action': 'hostkey-uebernehmen', 'id': 'sicherung', 'fingerprint': 'SHA256:falsch'})
        self.assertFalse(s['letzte']['ok'])
        s = self.request({'action': 'hostkey-uebernehmen', 'id': 'sicherung', 'fingerprint': fp})
        self.assertTrue(s['letzte']['ok'], s)
        self.assertEqual(s['ablage'][0]['fingerprint'], fp)
        s = self.request({'action': 'pruefen', 'art': 'ziel', 'id': 'sicherung'})
        self.assertTrue(s['tests']['ziel:sicherung']['ok'], s)
        s = self.request({'action': 'ziel', 'daten': {**self.SFTP, 'host': 'nas2.example.org'}})
        self.assertEqual(s['ablage'][0]['fingerprint'], '', 'Serverschlüssel bleibt bei neuem Server')
        # Prüfen ohne bestätigten Schlüssel ruft ihn gleich ab, damit die Schaltfläche zum Übernehmen erscheint
        s = self.request({'action': 'pruefen', 'art': 'ziel', 'id': 'sicherung'})
        self.assertFalse(s['tests']['ziel:sicherung']['ok'])
        self.assertTrue(s['hostkeys']['sicherung'], 'Schlüssel nicht abgerufen')
        self.request({'action': 'ziel', 'daten': {**self.SMB, 'passwort': ''}})
        self.assertEqual(json.loads((self.t / 'etc/ablage.json').read_text())['ziele'][1]['passwort'], '')
        self.request({'action': 'ziel', 'daten': self.SMB})
        self.request({'action': 'ziel', 'daten': {**self.SMB, 'passwort': '', 'name': 'Steuerbüro neu'}})
        z = {t['id']: t for t in json.loads((self.t / 'etc/ablage.json').read_text())['ziele']}
        self.assertEqual((z['steuerbuero']['passwort'], z['steuerbuero']['name']), ('Nas-Passwort-1', 'Steuerbüro neu'))
        s = self.request({'action': 'ziel-loeschen', 'id': 'steuerbuero'})
        self.assertEqual([t['id'] for t in s['ablage']], ['sicherung'])

    def test_fhir_verbindung(self):
        key, crt = make_cert(self.t)
        srv = http.server.HTTPServer(('127.0.0.1', 0), Fhir)
        ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        ctx.minimum_version = ssl.TLSVersion.TLSv1_2
        ctx.load_cert_chain(crt, key)
        srv.socket = ctx.wrap_socket(srv.socket, server_side=True)
        threading.Thread(target=srv.serve_forever, daemon=True).start()
        self.addCleanup(srv.shutdown)
        base = f'https://localhost:{srv.server_address[1]}/fhir'
        pem = crt.read_text()
        c = {}
        self.vb.set_t2med(c, {'base_url': base, 'api_key': 'api-schluessel-1', 'ca_pem': pem, 'pin': True})
        self.assertIn('Zertifikat stimmt', self.vb.test_t2med(c['t2med']))
        self.assertIn('kein API-Schlüssel', self.vb.test_t2med({**c['t2med'], 'api_key': ''}))
        _, other = make_cert(self.t / '..' / self.t.name, 'anders') if False else make_cert(self.t, 'localhost2')
        with self.assertRaises(self.vb.Fehler):
            self.vb.test_t2med({**c['t2med'], 'ca_pem': other.read_text(), 'pin': False})   # fremde CA: TLS-Fehler
        with self.assertRaisesRegex(self.vb.Fehler, 'nicht erreichbar'):
            self.vb.test_t2med({**c['t2med'], 'ca_pem': ''})                                # ohne CA: unbekanntes Zertifikat
        # Selbstsigniertes Zertifikat im Webinterface abrufen und nach Fingerabdruck-Prüfung fest übernehmen
        self.registry()
        self.request({'action': 't2med', 'daten': {'base_url': base, 'api_key': 'api-schluessel-1'}})
        with self.assertRaisesRegex(self.vb.Fehler, 'Einrichtung → T2med'):
            self.vb.test_t2med(json.loads((self.t / 'etc/konfiguration.json').read_text())['t2med'])
        s = self.request({'action': 'zertifikat-holen'})
        fp = s['zertifikate']['t2med']['fingerprint']
        self.assertEqual(fp, __import__('hashlib').sha256(ssl.PEM_cert_to_DER_cert(pem)).hexdigest())
        s = self.request({'action': 'zertifikat-uebernehmen', 'fingerprint': 'falsch'})
        self.assertNotIn('zertifikat', s['t2med'] and s['t2med']['zertifikat'] or '')
        s = self.request({'action': 'zertifikat-uebernehmen', 'fingerprint': fp})
        self.assertEqual((s['t2med']['zertifikat'], s['t2med']['pin'], s['zertifikate']), (fp, True, {}))
        self.assertIn('Zertifikat stimmt', self.vb.test_t2med(json.loads((self.t / 'etc/konfiguration.json').read_text())['t2med']))
        self.assertEqual(Fhir.aufrufe, [], 'kein HTTP-Aufruf an T2med')

    def test_mail_verbindung(self):
        calls = []

        class Smtp:
            def __init__(self, host, port, timeout=0, **kw): calls.append(('verbinden', host, port))
            def __enter__(self): return self
            def __exit__(self, *a): return False
            def starttls(self, context=None): calls.append(('starttls',))
            def login(self, u, p):
                calls.append(('login', u))
                if p != 'Mail-Passwort-1':
                    raise self.vb.smtplib.SMTPAuthenticationError(535, b'falsch')
        Smtp.vb = self.vb
        with mock.patch.object(self.vb.smtplib, 'SMTP', Smtp), mock.patch.object(self.vb.smtplib, 'SMTP_SSL', Smtp):
            self.assertIn('keine Nachricht', self.vb.test_mail(self.MAIL))
            self.assertEqual(calls, [('verbinden', 'smtp.example.org', 587), ('starttls',), ('login', 'praxis@example.org')])
            with self.assertRaisesRegex(self.vb.Fehler, 'fehlgeschlagen'):
                self.vb.test_mail({**self.MAIL, 'passwort': 'falsch'})

    def test_testnachricht(self):
        sent = []

        class Smtp:
            def __init__(self, *a, **kw): pass
            def __enter__(self): return self
            def __exit__(self, *a): return False
            def starttls(self, context=None): pass
            def login(self, u, p): pass
            def send_message(self, msg): sent.append(msg)
        self.registry()
        with mock.patch.object(self.vb.smtplib, 'SMTP', Smtp):
            self.request({'action': 'mail-adresse', 'daten': self.adresse()})
            sent.clear()
            s = self.request({'action': 'pruefen', 'art': 'testmail', 'an': 'it@example.org'})
            self.assertTrue(s['letzte']['ok'], s)
            self.assertEqual(sent[0]['To'], 'it@example.org')
            self.assertEqual(sent[0]['From'], self.MAIL['absender'])
            self.assertIn('Testnachricht', sent[0]['Subject'])
            for bad in ('kein-mail', 'a@example.org\nBcc: x@example.org', None):
                with self.subTest(bad):
                    self.assertFalse(self.request({'action': 'pruefen', 'art': 'testmail', 'an': bad})['letzte']['ok'])
            self.assertEqual(len(sent), 1)
            with self.assertRaises(self.vb.Fehler):
                self.vb.send_mail(None, ['it@example.org'], 'x', 'y')

    def test_je_auftrag_eine_datei(self):
        """Mail, SMS-Code und Einstellungen überschreiben sich nicht mehr: Der Dienst arbeitet alle wartenden Aufträge der Reihe nach ab."""
        self.registry()
        ordner = self.t / 'anfragen'
        ablauf = []
        def dispatch(config, req):
            ablauf.append(req.get('nr'))
            if req.get('nr') == 2:      # während des Laufs kommt ein weiterer Auftrag dazu
                (ordner / 'verbindungen-0000000000000009-00000000000000aa.json').write_text(json.dumps({'action': 'x', 'nr': 9}))
            return 'erledigt'

        (ordner / 'verbindungen-0000000000000003-00000000000000bb.json').write_text(json.dumps({'action': 'x', 'nr': 3}))
        (ordner / 'verbindungen-0000000000000002-00000000000000cc.json').write_text(json.dumps({'action': 'x', 'nr': 2}))
        (ordner / 'verbindungen-0000000000000004-00000000000000dd.json').write_text('kein json')
        (ordner / 'verbindungen-fremd.json').write_text(json.dumps({'action': 'x', 'nr': 'fremd'}))   # passt nicht auf das Muster: bleibt liegen
        (ordner / '.verbindungen.abcd').write_text(json.dumps({'action': 'x', 'nr': 'halb'}))         # noch nicht fertig geschrieben
        (ordner / 'verbindungen-0000000000000005-00000000000000ee.json').mkdir()                  # Ordner statt Datei: wird entfernt, hält nichts auf
        with mock.patch.object(self.vb, 'dispatch', side_effect=dispatch):
            self.vb.handle()
        self.assertEqual(ablauf, [2, 3, 9])
        self.assertEqual(sorted(p.name for p in ordner.iterdir()), ['.verbindungen.abcd', 'verbindungen-fremd.json'])
        self.assertEqual(self.vb.wartende(), [])
        s = json.loads((self.t / 'state-verb' / 'status.json').read_text())
        self.assertTrue(s['letzte']['ok'])

    def test_marke_arbeitet_waehrend_des_auftrags(self):
        """Die Auftragsdatei ist beim Ausführen schon weg; die Marke hält die Seite Verbindungen so lange auf „wird übernommen“."""
        self.registry()
        marke = self.t / 'state-verb' / self.vb.ARBEITET
        gesehen = []

        def dispatch(config, req):
            gesehen.append(marke.is_file() and json.loads(marke.read_text())['seit'] > 0)
            return 'ok'
        (self.t / 'anfragen' / 'verbindungen-0000000000000001-00000000000000aa.json').write_text(json.dumps({'action': 'x'}))
        with mock.patch.object(self.vb, 'dispatch', side_effect=dispatch):
            self.vb.handle()
        self.assertEqual(gesehen, [True])
        self.assertFalse(marke.exists())

    def test_auftrag_fremder_benutzer_wird_verworfen(self):
        self.registry()
        ordner = self.t / 'anfragen'
        (ordner / 'verbindungen-0000000000000001-00000000000000aa.json').write_text(json.dumps({'action': 't2med', 'daten': self.T2MED}))
        with mock.patch.dict(os.environ, {'PRAXISHERZ_VERB_UID': str(os.getuid() + 1)}):
            self.vb.handle()
        self.assertIsNone(self.vb.load()['t2med'])
        self.assertEqual(list(ordner.iterdir()), [])

    def test_pfad_einheit_sieht_alle_auftraege(self):
        einheit = (ROOT / 'installer' / 'vorlagen' / 'praxisherz-verbindungen.path').read_text(encoding='utf-8')
        self.assertIn('PathExistsGlob=/var/lib/praxisherz/core/anfragen/verbindungen*.json\n', einheit)
        self.assertNotIn('PathExists=', einheit)

    def test_anfragen_absichern(self):
        self.registry()
        s = self.request({'action': 'loeschen-alles'})
        self.assertFalse(s['letzte']['ok'])
        (self.t / 'anfragen' / 'verbindungen-0000000000000001-00000000000000aa.json').write_text('kein json')
        self.vb.handle()
        os.environ['PRAXISHERZ_VERB_UID'] = str(os.getuid() + 1)
        s = self.request({'action': 't2med', 'daten': self.T2MED})
        self.assertFalse(s['letzte']['ok'])
        self.assertIsNone(self.vb.load()['t2med'])
        (self.t / 'modules.json').chmod(0o666)
        os.environ['PRAXISHERZ_VERB_UID'] = str(os.getuid())
        s = self.request({'action': 'verteilen'})
        self.assertIn('nicht vertrauenswürdig', s['letzte']['meldung'])


class Nachrichten(Verbindungen):
    """Nachrichten-Ausgang: nur angemeldete Module bekommen einen Ausgang, die Zugänge nur ph-nachrichten; der Dienst verschickt
    (hier mit Ersatz-Versand), schreibt Ergebnisse, wiederholt Fehlschläge 30 Minuten und begrenzt je Stunde."""

    def setUp(self):
        super().setUp()
        import praxisherz.nachrichten
        self.na = importlib.reload(praxisherz.nachrichten)
        self.registry(extra_connections=[{'id': 'nachrichten', 'purpose': 'SMS an Anrufer', 'required': False}])
        self.request({'action': 'sms', 'daten': {'api_key': 'SMS-Schluessel-1', 'absender': 'Praxis'}})
        self.request({'action': 'mail-adresse', 'daten': self.adresse()})
        self.aus = self.t / 'nachrichten' / 'zeit'

    def auftrag(self, name, daten):
        (self.aus / f'{name}.json').write_text(json.dumps(daten))

    def ergebnis(self, name):
        return json.loads((self.aus / f'{name}.ergebnis').read_text())

    def test_verteilen(self):
        zeit = json.loads((self.t / 'etc/module/zeit.json').read_text())
        self.assertEqual(zeit['nachrichten'], {'ausgang': str(self.aus), 'sms': True, 'mail': True,
                                               'konten': [{'id': '', 'absender': 'praxis@example.org'}], 'standard': ''})
        self.assertNotIn('SMS-Schluessel-1', json.dumps(zeit))
        self.assertNotIn('nachrichten', json.loads((self.t / 'etc/module/beispiel.json').read_text()))
        self.assertEqual(oct(self.aus.stat().st_mode & 0o7777), '0o2770')
        k = json.loads((self.t / 'etc/nachrichten.json').read_text())
        self.assertEqual((k['sms']['api_key'], k['mail']['passwort']), ('SMS-Schluessel-1', 'Mail-Passwort-1'))
        self.assertIn('zeit', k['module'])
        self.assertNotIn('beispiel', k['module'])                        # meldet „nachrichten“ nicht an
        self.assertEqual(oct((self.t / 'etc/nachrichten.json').stat().st_mode & 0o777), '0o640')
        self.assertFalse((self.t / 'nachrichten' / 'beispiel').exists())

    def test_abarbeiten(self):
        gesendet = []
        self.auftrag('20261126-0900-sms1', {'art': 'sms', 'an': '+491701234567', 'text': 'Ihr Rezept liegt bereit.'})
        self.auftrag('20261126-0900-mail', {'art': 'mail', 'an': 'fax@example.org', 'betreff': 'Neues Fax', 'text': 'Ein Fax ist eingegangen.'})
        self.auftrag('20261126-0900-falsch', {'art': 'sms', 'an': '0170 123', 'text': 'x'})
        self.auftrag('20261126-0900-steuer', {'art': 'mail', 'an': ['fax@example.org'], 'betreff': 'a\nBcc: x@example.org', 'text': 'x'})
        (self.aus / 'x.json').write_text('{}')                         # zu kurzer Name: kein Auftrag
        (self.t / 'nachrichten' / 'fremd').mkdir()
        (self.t / 'nachrichten' / 'fremd' / '20261126-0900-fremd.json').write_text(json.dumps({'art': 'sms', 'an': '+491701234567', 'text': 'x'}))
        buf = io.StringIO()
        with contextlib.redirect_stdout(buf):
            r = self.na.abarbeiten(send=lambda cfg, job: gesendet.append((job['art'], job['an'], cfg[job['art']]['absender'])))
        self.assertEqual(r, {'gesendet': 2, 'fehler': 2, 'wartet': 0})
        self.assertEqual(gesendet, [('mail', ['fax@example.org'], 'praxis@example.org'), ('sms', '+491701234567', 'Praxis')])
        self.assertEqual(self.ergebnis('20261126-0900-sms1')['stand'], 'gesendet')
        self.assertEqual(self.ergebnis('20261126-0900-falsch')['stand'], 'fehler')
        self.assertIn('Betreff', self.ergebnis('20261126-0900-steuer')['meldung'])
        self.assertEqual(sorted(p.name for p in self.aus.glob('*.json')), ['x.json'])              # ungültiger Name bleibt liegen
        self.assertTrue((self.t / 'nachrichten' / 'fremd' / '20261126-0900-fremd.json').exists())   # nicht angemeldetes Modul
        for geheim in ('+491701234567', 'fax@example.org', 'Rezept'):
            self.assertNotIn(geheim, buf.getvalue())

    def test_gespraechsfaden_und_marke(self):
        # Antwort im selben Gesprächsfaden (In-Reply-To, References) und Marke in der Message-ID zum Zuordnen eines Zustellfehlers
        faden = {'antwort_auf': '<abc.1@mail.example.org>', 'marke': '0a1b2c3d4e5f6a7b'}
        self.auftrag('20261220-1000-faden', {'art': 'mail', 'an': 'a@example.org', 'betreff': 'Re: Frage', 'text': 'x', **faden})
        self.auftrag('20261220-1001-ohne', {'art': 'mail', 'an': 'a@example.org', 'betreff': 'Hinweis', 'text': 'x'})
        self.auftrag('20261220-1002-falsch', {'art': 'mail', 'an': 'a@example.org', 'betreff': 'x', 'text': 'x', 'antwort_auf': 'abc\r\nBcc: x@example.org'})
        self.auftrag('20261220-1003-falsch', {'art': 'mail', 'an': 'a@example.org', 'betreff': 'x', 'text': 'x', 'marke': 'ZZ'})
        post = []
        with contextlib.redirect_stdout(io.StringIO()), mock.patch.object(self.vb, '_smtp', lambda c, f: f(mock.Mock(send_message=post.append))):
            r = self.na.abarbeiten()
        self.assertEqual(r, {'gesendet': 2, 'fehler': 2, 'wartet': 0})
        faden, ohne = post
        self.assertEqual((faden['In-Reply-To'], faden['References'], faden['X-Praxisherz-Marke']), ('<abc.1@mail.example.org>', '<abc.1@mail.example.org>', '0a1b2c3d4e5f6a7b'))
        self.assertRegex(faden['Message-ID'], r'^<ph\.0a1b2c3d4e5f6a7b\.[0-9a-f]{8}@example\.org>$')
        self.assertIsNone(ohne['In-Reply-To'])
        self.assertIsNone(ohne['X-Praxisherz-Marke'])
        self.assertIn('Gesprächsfaden', self.ergebnis('20261220-1002-falsch')['meldung'])

    def test_mehrere_absender(self):
        # Weitere Absenderadressen (Wunsch des Nutzers 20.12.2026): eigener SMTP-Zugang je Adresse, Standard je Modul und für Systemmails,
        # ein Modul kann je Nachricht eine Adresse wünschen (Antwort von der Adresse, an die geschrieben wurde).
        zweite = self.adresse(adresse='rezept@example.org', benutzer='rezept', passwort='Mail-Passwort-2')
        self.request({'action': 'mail-adresse', 'daten': zweite})
        self.request({'action': 'mail-adresse', 'daten': self.adresse(adresse='bogen@example.org', passwort='Mail-Passwort-3')})
        c = self.vb.load()
        rezept, bogen = (k['id'] for k in c['mail_weitere'])
        self.assertRegex(rezept, r'^[0-9a-f]{8}$')
        with self.assertRaises(self.vb.Fehler):
            self.vb.set_mail_adresse(c, zweite)                             # dieselbe Adresse zweimal
        with self.assertRaises(self.vb.Fehler):
            self.vb.set_mail_adresse(c, self.adresse(adresse='PRAXIS@example.org'))   # ist schon die erste Verbindung
        self.request({'action': 'mail-adresse', 'daten': {**zweite, 'konto': rezept, 'passwort': ''}})
        self.assertEqual(self.vb.load()['mail_weitere'][0]['passwort'], 'Mail-Passwort-2', 'leeres Passwort behält das gespeicherte')
        self.request({'action': 'mail-wahl', 'daten': {'system': rezept, 'module': {'zeit': bogen, 'gibtsnicht': 'ffffffff', 'beispiel': 'kein'}}})
        c = self.vb.load()
        self.assertEqual(c['mail_wahl'], {'system': rezept, 'module': {'zeit': bogen}})
        self.assertEqual(self.vb.mail_system(c)['absender'], 'rezept@example.org')
        zeit = json.loads((self.t / 'etc/module/zeit.json').read_text())['nachrichten']
        self.assertEqual((zeit['standard'], [k['absender'] for k in zeit['konten']]), (bogen, ['praxis@example.org', 'rezept@example.org', 'bogen@example.org']))
        self.assertNotIn('Mail-Passwort', json.dumps(zeit))
        st = json.loads((self.t / 'state-verb' / 'status.json').read_text())
        self.assertEqual([k['absender'] for k in st['mail_weitere']], ['rezept@example.org', 'bogen@example.org'])
        self.assertNotIn('Mail-Passwort', json.dumps(st))
        self.auftrag('20261220-0900-standard', {'art': 'mail', 'an': 'a@example.org', 'betreff': 'Einladung', 'text': 'x'})
        self.auftrag('20261220-0901-wunsch', {'art': 'mail', 'an': 'a@example.org', 'betreff': 'Re: Frage', 'text': 'x', 'von': rezept})
        self.auftrag('20261220-0902-fremd', {'art': 'mail', 'an': 'a@example.org', 'betreff': 'x', 'text': 'x', 'von': 'ffffffff'})
        self.auftrag('20261220-0903-falsch', {'art': 'mail', 'an': 'a@example.org', 'betreff': 'x', 'text': 'x', 'von': '../x'})
        gesendet = []

        def versand(konto, an, betreff, text, anhang=None, kopf=None):
            gesendet.append((betreff, konto['absender']))
        with contextlib.redirect_stdout(io.StringIO()), mock.patch.object(self.vb, 'send_mail', versand):
            r = self.na.abarbeiten()
        self.assertEqual(r, {'gesendet': 3, 'fehler': 1, 'wartet': 0})
        self.assertEqual(gesendet, [('Einladung', 'bogen@example.org'), ('Re: Frage', 'rezept@example.org'), ('x', 'praxis@example.org')])
        self.assertIn('Absenderadresse', self.ergebnis('20261220-0903-falsch')['meldung'])
        # Entfernen: Zuordnungen fallen auf die erste Verbindung zurück
        self.request({'action': 'mail-adresse-entfernen', 'konto': bogen, 'fach': ''})
        c = self.vb.load()
        self.assertEqual((len(c['mail_weitere']), c['mail_wahl']), (1, {'system': rezept, 'module': {}}))
        # Die erste Adresse entfernen: Die nächste rückt nach, statt dass alle verschwinden
        self.request({'action': 'mail-adresse-entfernen', 'konto': 'haupt', 'fach': ''})
        c = self.vb.load()
        self.assertEqual((c['mail']['absender'], c['mail_weitere'], c['mail_wahl']['system']), ('rezept@example.org', [], ''))

    EMPFANG = {'protokoll': 'imap', 'host': 'imap.example.org', 'port': 993, 'sicher': 'tls', 'ordner': '', 'eigen': False, 'nutzer': '', 'passwort': '', 'alles': False}
    KIM = {'adresse': 'Praxis.Beispiel@kv.dox.kim.telematik', 'host': '192.0.2.10', 'port': '995', 'sicher': 'tls',
            'fachdienst': 'mail.kv.dox.kim.telematik:995', 'mandant': 'M1', 'client': 'C1', 'platz': 'A1',
           'smtp_port': '', 'smtp_fachdienst': '', 'passwort': '', 'an': True, 'ohne_passwort': False, 'alles': False}

    def ordner(self, extra=('postfaecher',)):
        self.registry(extra_connections=[{'id': i, 'purpose': 'x', 'required': False} for i in extra])
        for ziel, wert in ((self.vb.postfach, 'pruefen'), (self.vb, 'test_mail')):
            m = mock.patch.object(ziel, wert, return_value='in Ordnung')
            m.start()
            self.addCleanup(m.stop)

    def verteilt(self):
        return json.loads((self.t / 'etc/module/zeit.json').read_text()).get('postfaecher', {}).get('faecher')

    def test_adresse_senden_und_empfangen(self):
        # Wunsch des Nutzers 21.12.2026: jede E-Mail-Adresse nur einmal, eine Anmeldung für Senden und Empfangen
        self.ordner()
        st = self.request({'action': 'mail-adresse', 'daten': self.adresse(konto='haupt', benutzer='', passwort='', empfangen=True, empfang=self.EMPFANG)})
        self.assertTrue(st['letzte']['ok'], st['letzte'])
        f = self.verteilt()[0]
        self.assertEqual((f['adresse'], f['nutzer'], f['passwort'], f['ordner'], f['an'], f['eigen']), ('praxis@example.org', 'praxis@example.org',
                'Mail-Passwort-1', 'INBOX', True, False))
        self.assertNotIn('Mail-Passwort', json.dumps(st))
        self.assertEqual((st['postfaecher'][0]['adresse'], st['postfaecher'][0]['passwort_gesetzt']), ('praxis@example.org', True))
        self.assertTrue(st['tests']['mail']['ok'] and st['tests']['postfach:' + f['id']]['ok'])
        # Neues Passwort gilt für beides
        ids = {'konto': 'haupt', 'fach': f['id']}
        self.request({'action': 'mail-adresse', 'daten': self.adresse(**ids, passwort='Mail-Passwort-9', empfangen=True, empfang=self.EMPFANG)})
        self.assertEqual((self.vb.load()['mail']['passwort'], self.verteilt()[0]['passwort']), ('Mail-Passwort-9', 'Mail-Passwort-9'))
        # Nur noch empfangen, dann Empfangen aus: Angaben bleiben
        self.request({'action': 'mail-adresse', 'daten': self.adresse(**ids, passwort='', senden=False, empfangen=True, empfang=self.EMPFANG)})
        self.assertIsNone(self.vb.load()['mail'])
        self.assertEqual(self.verteilt()[0]['passwort'], 'Mail-Passwort-9')
        self.request({'action': 'mail-adresse', 'daten': self.adresse(konto='', fach=f['id'], passwort='')})
        c = self.vb.load()
        self.assertEqual((c['mail']['passwort'], c['postfaecher'][0]['an']), ('Mail-Passwort-9', False), 'gespeichertes Passwort gilt weiter')
        st = self.request({'action': 'mail-adresse', 'daten': self.adresse(empfangen=True, empfang=self.EMPFANG)})
        self.assertIn('schon eingerichtet', st['letzte']['meldung'])
        self.request({'action': 'mail-adresse-entfernen', **ids})
        c = self.vb.load()
        self.assertEqual((c['mail'], c['postfaecher'], self.verteilt()), (None, [], []))

    def test_fehler_speichern_nichts(self):
        self.ordner()
        vorher = self.vb.load()
        for mehr, wort in (({'empfangen': True, 'empfang': {**self.EMPFANG, 'host': 'kein host'}}, 'Server'), ({'adresse': 'keine'}, 'gültige'), ({'senden': False}, 'Senden'),
                           ({'adresse': 'neu@example.org', 'passwort': ''}, 'Passwort')):
            with self.subTest(wort):
                st = self.request({'action': 'mail-adresse', 'daten': self.adresse(adresse='neu@example.org') | mehr})
                self.assertFalse(st['letzte']['ok'])
                self.assertIn(wort, st['letzte']['meldung'])
                self.assertEqual(self.vb.load(), vorher)

    def test_gmail_empfaengt_mit_app_passwort(self):
        c = {'mail': {'art': 'gmail', 'absender': 'praxis@gmail.example', 'client_id': 'x', 'client_secret': 'y', 'refresh_token': 'z'}, 'mail_weitere': [], 'postfaecher': []}
        d = self.adresse(konto='haupt', adresse='anders@example.org', passwort='', empfangen=True, empfang={**self.EMPFANG, 'host': 'imap.gmail.com', 'passwort': 'app-passwort'})
        kid, fid = self.vb.set_mail_adresse(c, d)
        f = c['postfaecher'][0]
        self.assertEqual((kid, fid, f['adresse'], f['nutzer'], f['passwort'], c['mail']['refresh_token']), ('haupt', f['id'], 'praxis@gmail.example',
                'praxis@gmail.example', 'app-passwort', 'z'))

    def test_kim_zertifikat(self):
        self.ordner()
        self.vb.postfach.pruefen.side_effect = self.vb.postfach.Zertifikat('ab' * 32)
        st = self.request({'action': 'kim', 'daten': self.KIM})
        f = self.verteilt()[0]
        self.assertEqual((f['art'], f['adresse'], f['protokoll'], f['passwort'], f['abdruck']), ('kim', 'praxis.beispiel@kv.dox.kim.telematik', 'pop3', '', ''))
        self.assertFalse(st['letzte']['ok'])
        self.assertEqual(st['tests']['postfach:' + f['id']]['zertifikat'], 'ab' * 32)
        st = self.request({'action': 'postfach-zertifikat', 'id': f['id'], 'abdruck': 'cd' * 32})
        self.assertEqual((st['letzte']['ok'], self.verteilt()[0]['abdruck']), (False, ''), 'nur ein beim Prüfen gesehener Abdruck lässt sich bestätigen')
        self.vb.postfach.pruefen.side_effect = None
        self.request({'action': 'postfach-zertifikat', 'id': f['id'], 'abdruck': 'ab' * 32})
        self.assertEqual(self.verteilt()[0]['abdruck'], 'ab' * 32)
        self.request({'action': 'kim', 'daten': {**self.KIM, 'id': f['id'], 'host': '192.0.2.11'}})
        self.assertEqual(self.verteilt()[0]['abdruck'], '', 'anderer Server: Zertifikat neu bestätigen')
        self.request({'action': 'postfach-entfernen', 'id': f['id']})
        self.assertEqual(self.verteilt(), [])

    def test_uebernahme_aus_dokumente(self):
        self.ordner()
        daten = self.t / 'moduldaten'
        (daten / 'zeit').mkdir(parents=True)
        datei = daten / 'zeit/post-uebergabe.json'
        mail = {'id': '0a0b0c0d', 'art': 'email', 'name': 'Praxis', 'an': True, 'protokoll': 'imap', 'host': 'imap.example.org', 'port': 993,
                'sicher': 'tls', 'abdruck': 'ab' * 32, 'nutzer': 'praxis@example.org',
                'passwort': 'Mail-Passwort-1', 'ordner': 'INBOX', 'adresse': ''}
        kim = {**self.KIM, 'id': '01020304', 'art': 'kim', 'name': 'KIM', 'port': 995, 'smtp_port': 465, 'smtp_fachdienst': 'smtp.kv.dox.kim.telematik:465',
               'passwort_unlesbar': True}
        datei.write_text(json.dumps({'postfaecher': [mail, kim, {**mail, 'id': '99999999', 'host': 'kaputt host'}]}))
        with mock.patch.object(self.vb, 'DATEN', daten):
            st = self.request({'action': 'verteilen'})
        self.assertFalse(datei.exists())
        m, k = self.verteilt()
        self.assertEqual((m['id'], m['adresse'], m['eigen'], m['abdruck'], m['passwort']), ('0a0b0c0d', 'praxis@example.org', False, 'ab' * 32,
                'Mail-Passwort-1'), 'gehört zur Absenderadresse')
        self.assertEqual((k['id'], k['smtp_port']), ('01020304', 465))
        offen = st['postfach_offen']
        self.assertEqual(len(offen), 2, offen)
        self.assertRegex(offen[0]['text'], 'KIM.*Passwort ließ sich aber nicht lesen')
        self.assertRegex(offen[1]['text'], 'praxis@example.org.*nicht übernommen: Empfangen: Server')
        self.assertNotIn('Mail-Passwort-1', json.dumps(st))
        self.assertEqual(self.request({'action': 'verteilen'})['postfach_offen'], offen, 'bleibt stehen, bis es erledigt ist')
        self.assertEqual(self.request({'action': 'postfach-offen-erledigt', 'id': offen[0]['id']})['postfach_offen'], offen[1:])
        with mock.patch.object(self.vb, 'DATEN', daten):                          # ein Verweis wird nicht verfolgt
            (daten / 'geheim').write_text('{}')
            datei.symlink_to(daten / 'geheim')
            self.request({'action': 'verteilen'})
        self.assertEqual(len(self.verteilt()), 2)

    def test_wiederholen_und_grenze(self):
        def kaputt(cfg, job):
            raise self.na.Fehler('seven.io nicht erreichbar')
        self.auftrag('20261126-0900-sms1', {'art': 'sms', 'an': '+491701234567', 'text': 'Test'})
        with contextlib.redirect_stdout(io.StringIO()):
            self.assertEqual(self.na.abarbeiten(send=kaputt)['wartet'], 1)
            self.assertTrue((self.aus / '20261126-0900-sms1.json').exists())
            self.assertEqual(self.na.abarbeiten(now=time.time() + 31 * 60, send=kaputt)['fehler'], 1)
        self.assertEqual(self.ergebnis('20261126-0900-sms1'), {**self.ergebnis('20261126-0900-sms1'), 'stand': 'fehler', 'meldung': 'seven.io nicht erreichbar'})
        for i in range(self.na.GRENZE['sms'] + 1):
            self.auftrag(f'20261126-1000-{i:04d}', {'art': 'sms', 'an': '+491701234567', 'text': 'Test'})
        with contextlib.redirect_stdout(io.StringIO()):
            r = self.na.abarbeiten(send=lambda cfg, job: None)
        self.assertEqual((r['gesendet'], r['wartet']), (self.na.GRENZE['sms'], 1))

    def test_anhang(self):
        """E-Mail mit Anhang (core_api 10): <auftrag>.anhang wird gelesen, geprüft, angehängt und mit dem Auftrag gelöscht."""
        gesendet = []
        zip_daten = b'PK\x03\x04' + b'x' * 100
        self.auftrag('20261217-0900-zip1', {'art': 'mail', 'an': 'patient@example.org', 'betreff': 'Ihr Dokument', 'text': 'Im Anhang.',
                                           'anhang': {'name': 'Laborbefund 2026-12-17.zip', 'typ': 'application/zip'}})
        (self.aus / '20261217-0900-zip1.anhang').write_bytes(zip_daten)
        self.auftrag('20261217-0900-fehlt', {'art': 'mail', 'an': 'patient@example.org', 'betreff': 'x', 'text': 'x', 'anhang': {'name': 'a.pdf', 'typ': 'application/pdf'}})
        self.auftrag('20261217-0900-falsch', {'art': 'mail', 'an': 'patient@example.org', 'betreff': 'x', 'text': 'x', 'anhang': {'name': 'a.pdf', 'typ': 'application/pdf'}})
        (self.aus / '20261217-0900-falsch.anhang').write_bytes(zip_daten)            # ZIP-Inhalt als PDF angegeben
        self.auftrag('20261217-0900-name', {'art': 'mail', 'an': 'patient@example.org', 'betreff': 'x', 'text': 'x', 'anhang': {'name': '../a.zip', 'typ': 'application/zip'}})
        self.auftrag('20261217-0900-exe', {'art': 'mail', 'an': 'patient@example.org', 'betreff': 'x', 'text': 'x', 'anhang': {'name': 'a.exe', 'typ': 'application/x-msdownload'}})
        (self.aus / '20261217-0900-waise.anhang').write_bytes(zip_daten)             # Anhang ohne Auftrag
        alt = time.time() - 2 * 86400
        os.utime(self.aus / '20261217-0900-waise.anhang', (alt, alt))
        with contextlib.redirect_stdout(io.StringIO()):
            r = self.na.abarbeiten(send=lambda cfg, job: gesendet.append(job))
        self.assertEqual((r['gesendet'], r['fehler']), (1, 4))
        self.assertEqual(gesendet[0]['anhang'], {'name': 'Laborbefund 2026-12-17.zip', 'typ': 'application/zip', 'daten': zip_daten})
        self.assertEqual(self.ergebnis('20261217-0900-fehlt')['meldung'], 'Anhang fehlt.')
        self.assertIn('passt nicht', self.ergebnis('20261217-0900-falsch')['meldung'])
        self.assertIn('Dateiname', self.ergebnis('20261217-0900-name')['meldung'])
        self.assertIn('PDF oder ZIP', self.ergebnis('20261217-0900-exe')['meldung'])
        self.assertEqual(list(self.aus.glob('*.anhang')), [], 'Anhänge gehen mit dem Auftrag, verwaiste nach einem Tag')
        # zu groß
        self.auftrag('20261217-0900-gross', {'art': 'mail', 'an': 'patient@example.org', 'betreff': 'x', 'text': 'x', 'anhang': {'name': 'a.zip', 'typ': 'application/zip'}})
        (self.aus / '20261217-0900-gross.anhang').write_bytes(b'PK\x03\x04' + b'0' * self.na.MAX_ANHANG)
        with contextlib.redirect_stdout(io.StringIO()):
            self.na.abarbeiten(send=lambda cfg, job: gesendet.append(job))
        self.assertIn('zu groß', self.ergebnis('20261217-0900-gross')['meldung'])
        # Aufbau der Nachricht über SMTP (ohne Netz): Anhang mit Dateiname und Art
        nachrichten = []
        with mock.patch.object(self.vb, '_smtp', lambda c, f: f(mock.Mock(send_message=nachrichten.append))):
            self.vb.send_mail(self.MAIL, ['patient@example.org'], 'Ihr Dokument', 'Text', {'name': 'Befund.zip', 'typ': 'application/zip', 'daten': zip_daten})
        teile = [x for x in nachrichten[0].iter_attachments()]
        self.assertEqual((len(teile), teile[0].get_filename(), teile[0].get_content_type(), teile[0].get_content()), (1, 'Befund.zip', 'application/zip', zip_daten))

    def test_stand_fuer_die_basis(self):
        """Ein Fehlschlag steht sofort (beim ersten Versuch) in stand.json, ohne Empfänger; ein Erfolg hebt ihn wieder auf."""
        def abgelaufen(cfg, job):
            raise self.na.Fehler('Die Anmeldung bei Google ist abgelaufen (an fax@example.org, Tel. +49 170 1234567).')
        self.auftrag('20261126-0900-mail', {'art': 'mail', 'an': 'fax@example.org', 'betreff': 'Neues Fax', 'text': 'x'})
        with contextlib.redirect_stdout(io.StringIO()):
            self.na.abarbeiten(now=1000, send=abgelaufen)
            self.na.abarbeiten(now=2000, send=abgelaufen)
        datei = self.t / 'state-nachrichten' / 'stand.json'
        st = json.loads(datei.read_text())
        self.assertEqual((st['mail']['ok'], st['mail']['seit']), (False, 1000), 'seit dem ersten Fehlschlag')
        self.assertIn('abgelaufen', st['mail']['meldung'])
        self.assertNotIn('fax@example.org', datei.read_text())
        self.assertNotIn('1234567', datei.read_text())
        self.assertEqual(oct(datei.stat().st_mode & 0o777), '0o644')
        self.assertEqual(oct((self.t / 'state-nachrichten').stat().st_mode & 0o777), '0o755')
        with contextlib.redirect_stdout(io.StringIO()):
            self.na.abarbeiten(now=3000, send=lambda cfg, job: None)
        self.assertEqual(json.loads(datei.read_text())['mail'], {'ok': True, 'meldung': '', 'seit': 0, 'zeit': 3000})
        self.assertNotIn('Mail-Passwort-1', datei.read_text())

    def test_guthaben_schwelle(self):
        """Einmal am Tag: Guthaben abfragen; unter der Schwelle eine E-Mail je Unterschreitung, nach dem Aufladen wieder scharf."""
        st = self.request({'action': 'grenzen', 'daten': {'warnung': '80', 'guthaben_sms': 'viel'}})
        self.assertFalse(st['letzte']['ok'])
        self.assertIn('ganzen Euro', st['letzte']['meldung'])
        st = self.request({'action': 'grenzen', 'daten': {'warnung': '80', 'mail': 'leitung@example.org', 'guthaben_sms': '20', 'guthaben_briefe': '50'}})
        self.assertEqual((st['grenzen']['guthaben_sms'], st['grenzen']['guthaben_briefe']), (20, 50))
        stand = lambda: json.loads((self.t / 'state-verb' / 'status.json').read_text())['guthaben']  # noqa: E731
        post = []
        mail = lambda c, an, betreff, text: post.append((an, betreff, text))  # noqa: E731
        werte = {'wert': 35.5}
        with mock.patch.object(self.vb, '_sms_call', lambda c, was, daten: {'wert': werte['wert']}):
            self.assertEqual(self.vb.guthaben_lauf(mail), [])                     # über der Schwelle; Letterxpress ist nicht eingerichtet
            self.assertEqual((stand()['sms']['wert'], post), (35.5, []))
            self.assertNotIn('letterxpress', stand())
            werte['wert'] = 12.0
            self.assertEqual(self.vb.guthaben_lauf(mail), ['seven.io (SMS)'])
            self.assertEqual(post[0][0], ['leitung@example.org'])
            self.assertIn('unter 20 €', post[0][1])
            self.assertIn('12,00 €', post[0][2])
            self.assertNotIn('SMS-Schluessel-1', post[0][2])
            self.assertEqual(self.vb.guthaben_lauf(mail), [])                     # am nächsten Tag: keine zweite E-Mail
            self.assertEqual(len(post), 1)
            self.assertIn('gewarnt', stand()['sms'])
            self.vb.sms_balance({'api_key': 'x'})                                 # Abfrage von Hand lässt den Merker stehen
            self.assertIn('gewarnt', stand()['sms'])
            werte['wert'] = 60.0
            self.vb.guthaben_lauf(mail)                                           # aufgeladen: Merker weg
            self.assertNotIn('gewarnt', stand()['sms'])
            werte['wert'] = 3.0
            self.assertEqual(self.vb.guthaben_lauf(mail), ['seven.io (SMS)'])
            self.assertEqual(len(post), 2)

            def kaputt(c, an, betreff, text):
                raise self.vb.Fehler('Mailserver nicht erreichbar')
            stand_alt = json.loads((self.t / 'state-verb' / 'status.json').read_text())
            stand_alt['guthaben']['sms'].pop('gewarnt')
            (self.t / 'state-verb' / 'status.json').write_text(json.dumps(stand_alt))
            self.assertEqual(self.vb.guthaben_lauf(kaputt), [])                   # Versand gescheitert: nicht als gewarnt merken
            self.assertNotIn('gewarnt', stand()['sms'])
        with mock.patch.object(self.vb, '_sms_call', side_effect=self.vb.Fehler('seven.io nicht erreichbar')):
            self.assertEqual(self.vb.guthaben_lauf(mail), [])                     # Anbieter nicht erreichbar: letzter Wert bleibt
            self.assertEqual(stand()['sms']['wert'], 3.0)

    def test_monatsgrenzen(self):
        """SMS der Module zählen je Monat, an der Grenze gesperrt; Warn-E-Mails für SMS und KI je Monat und Stufe einmal."""
        st = self.request({'action': 'grenzen', 'daten': {'sms': 'viele', 'warnung': '80'}})
        self.assertFalse(st['letzte']['ok'])
        self.assertIn('ganze Zahl', st['letzte']['meldung'])
        self.request({'action': 'grenzen', 'daten': {'sms': '5', 'briefe': '20', 'ki': '10', 'warnung': '60', 'mail': 'leitung@example.org'}})
        k = json.loads((self.t / 'etc/nachrichten.json').read_text())
        self.assertEqual(k['grenzen'], {'sms': 5, 'briefe': 20, 'ki': 10, 'warnung': 60, 'mail': 'leitung@example.org', 'guthaben_sms': 0, 'guthaben_briefe': 0})
        self.assertEqual(json.loads((self.t / 'etc/ki.json').read_text())['grenze'], 10)
        gesendet = []
        for i in range(6):
            self.auftrag(f'20261216-0900-{i:04d}', {'art': 'sms', 'an': '+491701234567', 'text': 'Test'})
        with contextlib.redirect_stdout(io.StringIO()):
            r = self.na.abarbeiten(send=lambda cfg, job: gesendet.append(job))
        self.assertEqual((r['gesendet'], r['fehler']), (5, 1))
        self.assertIn('Monatsgrenze für SMS', self.ergebnis('20261216-0900-0005')['meldung'])
        monat = json.loads((self.t / 'state-nachrichten' / 'monat.json').read_text())
        self.assertEqual((monat['sms'], monat['gewarnt']), (5, {'sms': 'voll'}))
        self.assertEqual(oct((self.t / 'state-nachrichten' / 'monat.json').stat().st_mode & 0o777), '0o644')
        warn = [j for j in gesendet if j['art'] == 'mail']
        self.assertEqual(len(warn), 1)
        self.assertEqual(warn[0]['an'], ['leitung@example.org'])
        self.assertIn('erreicht', warn[0]['betreff'])
        self.assertNotIn('+491701234567', warn[0]['text'])
        # KI: Zahl aus dem Stand des KI-Dienstes; 6 von 10 = 60 % ⇒ Warnung, nur einmal
        (self.t / 'state-ki').mkdir(exist_ok=True)
        (self.t / 'state-ki' / 'monat.json').write_text(json.dumps({'monat': time.strftime('%Y-%m'), 'anzahl': 6}))
        gesendet.clear()
        with contextlib.redirect_stdout(io.StringIO()):
            self.na.abarbeiten(send=lambda cfg, job: gesendet.append(job))
            self.na.abarbeiten(send=lambda cfg, job: gesendet.append(job))
        self.assertEqual([j['betreff'] for j in gesendet], ['Praxisherz: KI-Anfragen – 60 % der Monatsgrenze erreicht'])
        # neuer Monat: Zähler beginnt neu
        with contextlib.redirect_stdout(io.StringIO()):
            self.auftrag('20261216-0901-neu', {'art': 'sms', 'an': '+491701234567', 'text': 'Test'})
            self.assertEqual(self.na.abarbeiten(now=time.time() + 40 * 86400, send=lambda cfg, job: None)['gesendet'], 1)
        self.assertEqual(self.na.grenzen.stufe(79, 100, 80), '')
        self.assertEqual(self.na.grenzen.stufe(80, 100, 80), 'warnung')
        self.assertEqual(self.na.grenzen.stufe(5, 0, 80), '')

    def test_ohne_sms_zugang(self):
        self.request({'action': 'sms', 'loeschen': True})
        self.assertFalse(json.loads((self.t / 'etc/module/zeit.json').read_text())['nachrichten']['sms'])
        self.auftrag('20261126-0900-sms1', {'art': 'sms', 'an': '+491701234567', 'text': 'Test'})
        with contextlib.redirect_stdout(io.StringIO()):
            self.na.abarbeiten(send=lambda cfg, job: self.fail('darf nicht senden'))
        self.assertIn('nicht eingerichtet', self.ergebnis('20261126-0900-sms1')['meldung'])


class Ki(Verbindungen):
    """KI-Verbindungen: mehrere Anbieter, Module erfahren nie Adresse oder Schlüssel; der Dienst fragt (hier mit Ersatz-Anbieter),
    bedient die Module in der eingestellten Reihenfolge und schreibt nie Inhalte in Stand oder Protokoll."""
    LOKAL = {'name': 'KI-Server', 'art': 'lokal', 'url': 'http://192.0.2.20:11434/v1', 'modell': 'llama3.1:8b', 'modell_ton': 'whisper-large'}
    OPENAI = {'name': 'OpenAI', 'art': 'openai', 'modell': 'gpt-4.1-mini', 'schluessel': 'sk-erfundener-Schluessel-1'}

    def setUp(self):
        super().setUp()
        self.registry(extra_connections=[{'id': 'ki', 'purpose': 'Zusammenfassen', 'required': False}])
        st = self.request({'action': 'ki', 'daten': self.LOKAL})
        self.lokal = st['ki']['anbieter'][0]['id']
        self.aus = self.t / 'ki' / 'zeit'
        self.anfragen = []

    def http(self, antwort='Kurz gesagt: Rezept.', code=200):
        def f(url, kopf, koerper, zeit):
            self.anfragen.append((url, kopf, koerper))
            if url.endswith('/audio/transcriptions'):
                return code, json.dumps({'text': 'Ich brauche ein Rezept.'}).encode()
            if url.endswith('/responses'):
                return code, json.dumps({'output': [{'type': 'message', 'content': [{'type': 'output_text', 'text': antwort}]}]}).encode()
            return code, json.dumps({'choices': [{'message': {'content': antwort}}]} if code == 200 else {'error': {'message': 'Modell nicht geladen'}}).encode()
        return f

    def auftrag(self, name, daten, ordner=None):
        (ordner or self.aus).joinpath(f'{name}.json').write_text(json.dumps(daten))

    def ergebnis(self, name, ordner=None):
        return json.loads((ordner or self.aus).joinpath(f'{name}.ergebnis').read_text())

    def test_ohne_denkmodus_und_rueckfall(self):
        """Kennt ein eigener Server „reasoning_effort“ nicht (HTTP 400), fragt der Dienst noch einmal ohne; externe Anbieter bekommen die Angabe nie."""
        koerper = []

        def http(url, kopf, roh, zeit):
            d = json.loads(roh)
            koerper.append(d)
            if 'reasoning_effort' in d:
                return 400, json.dumps({'error': {'message': 'unknown field reasoning_effort'}}).encode()
            return 200, json.dumps({'choices': [{'message': {'content': 'Kurz.'}}]}).encode()
        self.auftrag('20261219-1800-a', {'art': 'text', 'anbieter': self.lokal, 'anweisung': 'x', 'text': 'x', 'json': True})
        self.assertEqual(self.ki.abarbeiten(5, http=http), 1)
        self.assertEqual(self.ergebnis('20261219-1800-a')['text'], 'Kurz.')
        self.assertEqual([('reasoning_effort' in d, 'response_format' in d) for d in koerper], [(True, True), (False, True)])
        a = {'id': 'a1', 'art': 'ionos', 'modell': 'm', 'schluessel': 'x', 'bestaetigt': {'wer': 'x'}}
        koerper.clear()
        self.ki.fragen(a, {'art': 'text', 'anweisung': 'x', 'text': 'x'}, http=http)
        self.assertNotIn('reasoning_effort', koerper[0])
        # Denkmodus ausdrücklich an (zweiter Eintrag, etwa nur für Dokumente): keine Angabe, das Modell denkt wie es will
        st = self.request({'action': 'ki', 'daten': {**self.LOKAL, 'name': 'KI-Server gründlich', 'denken': True}})
        g = next(x for x in st['ki']['anbieter'] if x['name'] == 'KI-Server gründlich')
        self.assertIs(g['denken'], True)
        koerper.clear()
        self.ki.fragen({**g, 'art': 'lokal', 'url': 'http://192.0.2.20:11434/v1'}, {'art': 'text', 'anweisung': 'x', 'text': 'x'}, http=http)
        self.assertNotIn('reasoning_effort', koerper[0])

    def test_ki_rechner_einstellen_und_befehl(self):
        """Einstellung „automatisch aus“ je KI-Rechner und Befehle von Hand (Entwurf B, 19.12.2026)."""
        st = self.request({'action': 'ki-rechner', 'host': '192.0.2.20', 'aus': True})
        self.assertTrue(st['letzte']['ok'], st['letzte'])
        self.assertEqual(st['ki']['rechner'], {'192.0.2.20': {'aus': True}})
        self.assertEqual(json.loads((self.t / 'etc/ki.json').read_text())['rechner'], {'192.0.2.20': {'aus': True}})
        self.assertFalse(self.request({'action': 'ki-rechner', 'host': '192.0.2.99', 'aus': True})['letzte']['ok'])
        st = self.request({'action': 'ki-rechner-befehl', 'host': '192.0.2.20', 'tun': 'aus'})
        self.assertTrue(st['letzte']['ok'], st['letzte'])
        befehl = json.loads((self.t / 'ki' / '_rechner' / 'befehl.json').read_text())
        self.assertEqual((befehl['host'], befehl['tun']), ('192.0.2.20', 'aus'))
        self.assertFalse(self.request({'action': 'ki-rechner-befehl', 'host': '192.0.2.20', 'tun': 'neustart'})['letzte']['ok'])
        self.assertNotIn('_rechner', [m for m, _, _, _ in self.ki.wartend(json.loads((self.t / 'etc/ki.json').read_text()))])
        # Anbieter weg ⇒ Einstellung des Rechners fällt mit weg
        st = self.request({'action': 'ki-entfernen', 'id': self.lokal})
        self.assertEqual(st['ki']['rechner'], {})

    def test_nur_praxiszeiten(self):
        """Eigener Server nur zu den Praxiszeiten: außerhalb antwortet der Dienst mit „beschäftigt“ (Module versuchen es später), ohne den Server zu fragen."""
        zeiten = {'format': 1, 'stand': 'ab' * 16, 'woche': {'sprech': {t: ['08:00-12:00'] for t in ('mo', 'di', 'mi', 'do', 'fr')}}, 'ereignisse': []}
        self.request({'action': 'zeiten', 'daten': zeiten})
        st = self.request({'action': 'ki', 'daten': {**self.LOKAL, 'id': self.lokal, 'zeiten': 'praxis', 'vorlauf': 45, 'wol': 'AA-BB-CC-DD-EE-01'}})
        self.assertTrue(st['letzte']['ok'], st['letzte'])
        a = st['ki']['anbieter'][0]
        self.assertEqual((a['zeiten'], a['vorlauf'], a['wol']), ('praxis', 45, 'aa:bb:cc:dd:ee:01'))
        dienst = json.loads((self.t / 'etc/ki.json').read_text())
        self.assertEqual(dienst['zeiten']['woche']['sprech']['mo'], ['08:00-12:00'])
        self.assertNotIn('wol', json.dumps(json.loads((self.t / 'etc/module/zeit.json').read_text())['ki']))   # Module erfahren die MAC nicht
        # „Immer“: MAC bleibt (Knopf „Einschalten“), Praxiszeiten fallen weg
        a = self.request({'action': 'ki', 'daten': {**self.LOKAL, 'id': self.lokal, 'zeiten': '', 'wol': 'AA-BB-CC-DD-EE-01'}})['ki']['anbieter'][0]
        self.assertEqual((a['zeiten'], a['wol']), ('', 'aa:bb:cc:dd:ee:01'))
        self.assertFalse(self.request({'action': 'ki', 'daten': {**self.LOKAL, 'id': self.lokal, 'wol': 'aa:bb'}})['letzte']['ok'])
        self.request({'action': 'ki', 'daten': {**self.LOKAL, 'id': self.lokal, 'zeiten': 'praxis', 'vorlauf': 45, 'wol': 'AA-BB-CC-DD-EE-01'}})
        for falsch in ({'vorlauf': 300}, {'wol': 'aa:bb'}):
            with self.subTest(falsch):
                self.assertFalse(self.request({'action': 'ki', 'daten': {**self.LOKAL, 'id': self.lokal, 'zeiten': 'praxis', **falsch}})['letzte']['ok'])
        from datetime import datetime
        from zoneinfo import ZoneInfo
        nachts = datetime(2027, 1, 4, 3, 0, tzinfo=ZoneInfo('Europe/Berlin')).timestamp()
        morgens = datetime(2027, 1, 4, 7, 20, tzinfo=ZoneInfo('Europe/Berlin')).timestamp()
        (self.t / 'state-ki').mkdir(exist_ok=True)
        self.auftrag('20270104-0300-a', {'art': 'text', 'anbieter': self.lokal, 'anweisung': 'x', 'text': 'x'})
        self.ki._einer(self.ki._anbieter(dienst), 'zeit', self.aus, '20270104-0300-a', 0, self.http(), 0, dienst['zeiten'], nachts)
        e = self.ergebnis('20270104-0300-a')
        self.assertEqual(e['stand'], 'fehler')
        self.assertIn('beschäftigt', e['meldung'])
        self.assertIn('heute ab 07:15', e['meldung'])
        self.assertEqual(self.anfragen, [])
        self.auftrag('20270104-0720-b', {'art': 'text', 'anbieter': self.lokal, 'anweisung': 'x', 'text': 'x'})
        self.ki._einer(self.ki._anbieter(dienst), 'zeit', self.aus, '20270104-0720-b', 0, self.http(), 0, dienst['zeiten'], morgens)
        self.assertEqual(self.ergebnis('20270104-0720-b')['stand'], 'fertig')

    def test_anbieter_pruefen_und_verteilen(self):
        st = self.request({'action': 'ki', 'daten': self.OPENAI})
        self.assertFalse(st['letzte']['ok'])                                   # externer Dienst nur mit bestätigten Datenschutz-Hinweisen
        self.assertIn('Datenschutz', st['letzte']['meldung'])
        st = self.request({'action': 'ki', 'daten': {**self.OPENAI, 'datenschutz': True}, 'wer': {'login': 'anna', 'name': 'Dr. med. Erika Beispiel'}})
        self.assertTrue(st['letzte']['ok'], st['letzte'])
        a = {x['name']: x for x in st['ki']['anbieter']}
        self.assertEqual(a['OpenAI']['bestaetigt']['name'], 'Dr. med. Erika Beispiel')
        self.assertEqual(a['OpenAI']['bestaetigt']['ziel'], 'https://api.openai.com/v1')
        self.assertTrue(a['OpenAI']['extern'] and a['OpenAI']['schluessel_gesetzt'])
        self.assertFalse(a['KI-Server']['extern'])
        self.assertNotIn('sk-erfundener', (self.t / 'state-verb' / 'status.json').read_text())
        modul = json.loads((self.t / 'etc/module/zeit.json').read_text())['ki']
        self.assertEqual(modul['ausgang'], str(self.aus))
        self.assertEqual({x['name']: (x['extern'], x['bereit'], x['modell']) for x in modul['anbieter']},
                         {'KI-Server': (False, True, 'llama3.1:8b'), 'OpenAI': (True, True, 'gpt-4.1-mini')})
        self.assertNotIn('sk-erfundener', json.dumps(modul))
        self.assertNotIn('192.0.2.20', json.dumps(modul))                      # auch die Adresse bleibt in der Basis
        self.assertNotIn('ki', json.loads((self.t / 'etc/module/beispiel.json').read_text()))
        self.assertEqual(oct(self.aus.stat().st_mode & 0o7777), '0o2770')
        dienst = json.loads((self.t / 'etc/ki.json').read_text())
        self.assertIn('zeit', dienst['module'])
        self.assertEqual(oct((self.t / 'etc/ki.json').stat().st_mode & 0o777), '0o640')
        self.assertIn('sk-erfundener-Schluessel-1', json.dumps(dienst))
        # Ändern ohne Schlüssel behält ihn; gleiches Ziel braucht keine neue Bestätigung
        st = self.request({'action': 'ki', 'daten': {'id': a['OpenAI']['id'], 'name': 'OpenAI', 'art': 'openai', 'modell': 'gpt-4.1'}})
        self.assertTrue(st['letzte']['ok'], st['letzte'])
        self.assertIn('sk-erfundener-Schluessel-1', (self.t / 'etc/ki.json').read_text())
        for falsch in ({'art': 'lokal', 'url': 'ftp://192.0.2.20/v1', 'modell': 'x'}, {'art': 'lokal', 'url': 'http://ki.example.org/v1', 'modell': 'x', 'datenschutz': True},
                       {'art': 'lokal', 'url': 'http://192.0.2.21/v1', 'modell': ''}, {'art': 'ionos', 'modell': 'x', 'datenschutz': True}, {'art': 'fremd', 'modell': 'x'},
                       {'art': 'lokal', 'url': 'http://192.0.2.21/v1', 'modell': 'x', 'name': 'KI-Server'}, {'art': 'lokal', 'url': 'http://192.0.2.21/v1', 'modell': 'a b'}):
            with self.subTest(falsch):
                self.assertFalse(self.request({'action': 'ki', 'daten': falsch})['letzte']['ok'])
        st = self.request({'action': 'ki-entfernen', 'id': a['OpenAI']['id']})
        self.assertEqual([x['name'] for x in st['ki']['anbieter']], ['KI-Server'])

    def test_extern_erkennen(self):
        for url, soll in (('http://192.168.1.20:11434/v1', False), ('http://10.0.0.5/v1', False), ('http://localhost:1234/v1', False),
                          ('https://ki.praxis.internal/v1', False), ('https://ki.example.org/v1', True), ('http://[fd00::1]/v1', False)):
            self.assertEqual(self.ki.extern({'art': 'lokal', 'url': url}), soll, url)
        self.assertTrue(self.ki.extern({'art': 'ionos'}))
        self.assertTrue(self.ki.extern({'art': 'stackit'}) and self.ki.extern({'art': 'noirdoc'}))
        self.assertEqual(self.ki.FEST['noirdoc'], 'https://api.noirdoc.de/v1')
        self.assertTrue(self.ki.FEST['stackit'].startswith('https://') and 'onstackit.cloud' in self.ki.FEST['stackit'])

    def test_auftraege(self):
        self.auftrag('20261212-0900-text1', {'art': 'text', 'anbieter': self.lokal, 'anweisung': 'Fassen Sie zusammen.', 'text': 'Bitte ein Rezept für Ramipril.'})
        (self.aus / '20261212-0901-ton1.ton').write_bytes(b'RIFF erfundene Aufnahme')
        self.auftrag('20261212-0901-ton1', {'art': 'ton', 'anbieter': self.lokal})
        self.assertEqual(self.ki.abarbeiten(5, http=self.http()), 2)
        self.assertEqual(self.ergebnis('20261212-0900-text1')['text'], 'Kurz gesagt: Rezept.')
        self.assertEqual(self.ergebnis('20261212-0901-ton1')['text'], 'Ich brauche ein Rezept.')
        self.assertEqual(sorted(p.name for p in self.aus.iterdir()), ['20261212-0900-text1.ergebnis', '20261212-0901-ton1.ergebnis'])
        url, kopf, koerper = self.anfragen[0]
        self.assertEqual(url, 'http://192.0.2.20:11434/v1/chat/completions')
        self.assertNotIn('Authorization', kopf)
        self.assertEqual(json.loads(koerper)['model'], 'llama3.1:8b')
        self.assertEqual(json.loads(koerper)['reasoning_effort'], 'none')            # eigener Server ohne Denkmodus (19.12.2026)
        self.assertIn(b'whisper-large', self.anfragen[1][2])
        self.assertIn(b'RIFF erfundene Aufnahme', self.anfragen[1][2])
        stand = (self.t / 'state-ki' / 'stand.json').read_text()
        self.assertTrue(json.loads(stand)[self.lokal]['ok'])
        self.assertNotIn('Ramipril', stand)
        # Fehler des Anbieters: Ergebnis „fehler“, Stand rot, nie Inhalte im Stand
        self.auftrag('20261212-0902-text2', {'art': 'text', 'anbieter': self.lokal, 'anweisung': 'x', 'text': 'Metformin'})
        self.ki.abarbeiten(1, http=self.http(code=500))
        e = self.ergebnis('20261212-0902-text2')
        self.assertEqual(e['stand'], 'fehler')
        self.assertIn('Modell nicht geladen', e['meldung'])
        stand = json.loads((self.t / 'state-ki' / 'stand.json').read_text())
        self.assertFalse(stand[self.lokal]['ok'])
        self.assertNotIn('Metformin', json.dumps(stand))
        # Ungültiges, unbekannter Anbieter, fehlende Aufnahme
        self.auftrag('20261212-0903-kaputt', {'art': 'text', 'anbieter': self.lokal, 'anweisung': '', 'text': 'x'})
        self.auftrag('20261212-0904-fremd', {'art': 'text', 'anbieter': 'deadbeef', 'anweisung': 'x', 'text': 'x'})
        self.auftrag('20261212-0905-ohneton', {'art': 'ton', 'anbieter': self.lokal})
        self.ki.abarbeiten(5, http=self.http())
        self.assertIn('Anweisung', self.ergebnis('20261212-0903-kaputt')['meldung'])
        self.assertIn('gibt es nicht mehr', self.ergebnis('20261212-0904-fremd')['meldung'])
        self.assertEqual(self.ergebnis('20261212-0905-ohneton')['stand'], 'fehler')
        # Nicht angemeldete Module werden nicht bedient
        (self.t / 'ki' / 'fremd').mkdir()
        self.auftrag('20261212-0906-fremd', {'art': 'text', 'anbieter': self.lokal, 'anweisung': 'x', 'text': 'x'}, self.t / 'ki' / 'fremd')
        self.assertEqual(self.ki.abarbeiten(5, http=self.http()), 0)

    def test_openai_und_bestaetigung(self):
        st = self.request({'action': 'ki', 'daten': {**self.OPENAI, 'datenschutz': True}, 'wer': {'login': 'anna', 'name': 'Anna'}})
        oid = next(x['id'] for x in st['ki']['anbieter'] if x['name'] == 'OpenAI')
        self.auftrag('20261212-1000-openai', {'art': 'text', 'anbieter': oid, 'anweisung': 'Fassen Sie zusammen.', 'text': 'Text'})
        self.ki.abarbeiten(1, http=self.http('Antwort'))
        self.assertEqual(self.ergebnis('20261212-1000-openai')['text'], 'Antwort')
        url, kopf, koerper = self.anfragen[0]
        self.assertEqual(url, 'https://api.openai.com/v1/responses')
        self.assertEqual(kopf['Authorization'], 'Bearer sk-erfundener-Schluessel-1')
        self.assertIs(json.loads(koerper)['store'], False)
        # Mit JSON-Vorgabe steht das Wort „JSON“ im Text der Anfrage (OpenAI lehnt sie sonst mit HTTP 400 ab)
        self.anfragen.clear()
        self.auftrag('20261212-1000-openaj', {'art': 'text', 'anbieter': oid, 'anweisung': 'Antworten Sie mit einem JSON-Objekt.', 'text': 'Brief', 'json': True})
        self.ki.abarbeiten(1, http=self.http('{"art": "sonstiges"}'))
        self.assertEqual(self.ergebnis('20261212-1000-openaj')['text'], '{"art": "sonstiges"}')
        k = json.loads(self.anfragen[0][2])
        self.assertEqual(k['text'], {'format': {'type': 'json_object'}})
        self.assertIn('json', k['input'].lower())
        self.assertTrue(k['input'].endswith('Brief'))
        # Ohne Bestätigung (z. B. von Hand geänderte Datei) fragt der Dienst einen externen Anbieter nicht
        cfg = json.loads((self.t / 'etc/ki.json').read_text())
        for a in cfg['anbieter']:
            a['bestaetigt'] = None
        (self.t / 'etc/ki.json').write_text(json.dumps(cfg))
        self.auftrag('20261212-1001-openai', {'art': 'text', 'anbieter': oid, 'anweisung': 'x', 'text': 'x'})
        self.ki.abarbeiten(1, http=self.http())
        self.assertIn('Datenschutz', self.ergebnis('20261212-1001-openai')['meldung'])
        self.assertEqual(len(self.anfragen), 1)

    def test_reihenfolge(self):
        self.assertEqual(self.ki.reihenfolge([], ['dokumente', 'telefon', 'aaa']), ['telefon', 'aaa', 'dokumente'])
        self.assertEqual(self.ki.reihenfolge(['dokumente', 'weg'], ['dokumente', 'telefon']), ['dokumente', 'telefon'])
        cfg = json.loads((self.t / 'etc/ki.json').read_text())
        cfg['module'] = ['zeit', 'telefon']
        (self.t / 'etc/ki.json').write_text(json.dumps(cfg))
        tel = self.t / 'ki' / 'telefon'
        tel.mkdir(exist_ok=True)
        self.auftrag('20261212-0900-alt', {'art': 'text', 'anbieter': self.lokal, 'anweisung': 'x', 'text': 'Dokument'})
        os.utime(self.aus / '20261212-0900-alt.json', (time.time() - 60, time.time() - 60))
        self.auftrag('20261212-0905-neu', {'art': 'text', 'anbieter': self.lokal, 'anweisung': 'x', 'text': 'Anruf'}, tel)
        self.ki.abarbeiten(1, http=self.http())                                # das Telefon kommt zuerst, obwohl sein Auftrag jünger ist
        self.assertTrue((tel / '20261212-0905-neu.ergebnis').exists())
        self.assertTrue((self.aus / '20261212-0900-alt.json').exists())
        st = self.request({'action': 'ki-vorrang', 'module': ['zeit', 'telefon', 'un gültig']})
        self.assertEqual(st['ki']['vorrang'], ['zeit', 'telefon'])
        # Zu lange gewartet: Fehler statt später Antwort
        os.utime(self.aus / '20261212-0900-alt.json', (time.time() - 3600, time.time() - 3600))
        self.ki.abarbeiten(1, http=self.http())
        self.assertIn('beschäftigt', self.ergebnis('20261212-0900-alt')['meldung'])

    def test_plaetze_je_anbieter(self):
        """Gleichzeitige Anfragen je Anbieter (Wunsch des Nutzers 12.12.2026): einstellbar 1 bis 8, Module erfahren die Zahl, der Verteiler hält sie ein."""
        st = self.request({'action': 'ki', 'daten': {**self.LOKAL, 'id': self.lokal, 'plaetze': 3}})
        self.assertEqual(st['ki']['anbieter'][0]['plaetze'], 3)
        self.assertEqual(json.loads((self.t / 'etc/module/zeit.json').read_text())['ki']['anbieter'][0]['plaetze'], 3)
        st = self.request({'action': 'ki', 'daten': {**self.LOKAL, 'id': self.lokal}})            # ohne Angabe bleibt die gespeicherte Zahl
        self.assertEqual(st['ki']['anbieter'][0]['plaetze'], 3)
        for falsch in (0, 9, 'viele'):
            self.assertFalse(self.request({'action': 'ki', 'daten': {**self.LOKAL, 'id': self.lokal, 'plaetze': falsch}})['letzte']['ok'])
        self.assertEqual(self.ki.plaetze({}), 1)                                # ältere Einträge ohne Angabe
        self.request({'action': 'ki', 'daten': {**self.LOKAL, 'id': self.lokal, 'plaetze': 2}})
        tor = threading.Event()
        gleichzeitig, hoechstens = [0], [0]
        sperre = threading.Lock()
        innen = self.http()

        def langsam(url, kopf, koerper, zeit):
            with sperre:
                gleichzeitig[0] += 1
                hoechstens[0] = max(hoechstens[0], gleichzeitig[0])
            tor.wait(10)
            with sperre:
                gleichzeitig[0] -= 1
            return innen(url, kopf, koerper, zeit)
        for i in range(4):
            self.auftrag(f'20261212-110{i}-text', {'art': 'text', 'anbieter': self.lokal, 'anweisung': 'x', 'text': f'Auftrag {i}'})
            os.utime(self.aus / f'20261212-110{i}-text.json', (time.time() - 40 + i, time.time() - 40 + i))
        v = self.ki.Verteiler(http=langsam)
        self.assertEqual(v.schritt(), 2)                                        # zwei Plätze: zwei laufen, zwei warten
        self.assertEqual(v.schritt(), 0)
        self.assertEqual(v.belegt(self.lokal), 2)
        ende = time.time() + 5
        while gleichzeitig[0] < 2 and time.time() < ende:      # beide Anfragen sind unterwegs
            time.sleep(0.01)
        tor.set()
        v.warten(10)
        self.assertEqual(v.schritt(), 2)
        v.warten(10)
        self.assertEqual(hoechstens[0], 2)
        self.assertEqual(sorted(p.name for p in self.aus.iterdir()), [f'20261212-110{i}-text.ergebnis' for i in range(4)])
        self.assertEqual(json.loads((self.t / 'state-ki' / 'zaehler.json').read_text())['anzahl']['zeit'], 4)

    def test_eilige_auftraege(self):
        """Gespräche in Echtzeit: Aufträge „eil-…“ kommen zuerst, haben kurze Fristen, und solange ein Gespräch läuft, bleibt ein Platz dafür frei."""
        self.auftrag('20261212-1200-dokument', {'art': 'text', 'anbieter': self.lokal, 'anweisung': 'x', 'text': 'Dokument'})
        os.utime(self.aus / '20261212-1200-dokument.json', (time.time() - 60, time.time() - 60))
        self.auftrag('eil-20261212-1201-anruf', {'art': 'text', 'anbieter': self.lokal, 'anweisung': 'x', 'text': 'Anruf'})
        self.assertEqual([n for _, _, n, _ in self.ki.wartend(json.loads((self.t / 'etc/ki.json').read_text()))], ['eil-20261212-1201-anruf', '20261212-1200-dokument'])
        fristen = []

        def http(url, kopf, koerper, zeit):
            fristen.append(zeit)
            return self.http()(url, kopf, koerper, zeit)
        v = self.ki.Verteiler(http=http)
        self.assertEqual(v.schritt(), 1)                                        # ein Platz: nur der eilige
        v.warten(10)
        self.assertTrue((self.aus / 'eil-20261212-1201-anruf.ergebnis').exists())
        self.assertEqual(fristen, [self.ki.EIL_ZEIT['text']])
        self.assertEqual(v.schritt(), 0)                                        # kurz nach einem eiligen Auftrag bleibt der Platz für das Gespräch frei
        self.assertTrue((self.aus / '20261212-1200-dokument.json').exists())
        self.assertEqual(v.schritt(now=time.time() + self.ki.EIL_RESERVE + 1), 1)
        v.warten(10)
        self.assertEqual(self.ergebnis('20261212-1200-dokument')['stand'], 'fertig')
        self.assertEqual(fristen[-1], self.ki.ZEIT['text'])
        # Ein eiliger Auftrag, der zu lange liegt, wird abgelehnt statt spät beantwortet
        self.auftrag('eil-20261212-1202-alt', {'art': 'text', 'anbieter': self.lokal, 'anweisung': 'x', 'text': 'x'})
        os.utime(self.aus / 'eil-20261212-1202-alt.json', (time.time() - 60, time.time() - 60))
        v.schritt()
        v.warten(10)
        self.assertIn('beschäftigt', self.ergebnis('eil-20261212-1202-alt')['meldung'])
        self.assertEqual(len(fristen), 2)
        # Eilige zählen für sich (ein Gespräch braucht viele kleine Anfragen)
        self.assertEqual(json.loads((self.t / 'state-ki' / 'zaehler.json').read_text())['anzahl'], {'zeit!': 1, 'zeit': 1})
        # Vom Modul zurückgezogen, während er wartete: kein Ergebnis, kein Fehler
        self.auftrag('eil-20261212-1203-weg', {'art': 'text', 'anbieter': self.lokal, 'anweisung': 'x', 'text': 'x'})
        self.ki._einer({}, 'zeit', self.aus, 'eil-20261212-1203-fehlt', 0)
        self.assertFalse((self.aus / 'eil-20261212-1203-fehlt.ergebnis').exists())

    def test_langer_ionos_token(self):
        """IONOS-Tokens (JWT) sind über 1000 Zeichen lang; mitkopiertes „Bearer“ und Umbrüche werden entfernt."""
        token = 'eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.' + 'A1b2-C3d_' * 130 + '.sig_nat-ur'
        c = self.ki.normal(None)
        eingabe = {'name': 'IONOS', 'art': 'ionos', 'modell': 'mistralai/Mistral-Small-24B-Instruct', 'datenschutz': True,
                   'schluessel': 'Bearer ' + token[:500] + '\n' + token[500:]}
        c, _ = self.ki.anbieter_setzen(c, eingabe, {'login': 'admin', 'name': 'Erika Beispiel'})
        self.assertEqual(c['anbieter'][-1]['schluessel'], token)
        with self.assertRaises(self.ki.Fehler) as e:
            self.ki.anbieter_setzen(c, {'name': 'IONOS 2', 'art': 'ionos', 'modell': 'x', 'schluessel': 'a' * 5000}, {'login': 'admin', 'name': 'Erika Beispiel'})
        self.assertIn('zu lang', str(e.exception))

    def test_monatsgrenze(self):
        self.request({'action': 'grenzen', 'daten': {'ki': '2', 'warnung': '80'}})
        for i in range(3):
            self.auftrag(f'20261216-0900-text{i}', {'art': 'text', 'anbieter': self.lokal, 'anweisung': 'Fassen Sie zusammen.', 'text': 'Rezept'})
        with contextlib.redirect_stdout(io.StringIO()):
            self.assertEqual(self.ki.abarbeiten(5, http=self.http()), 3)
        self.assertEqual(len(self.anfragen), 2)
        self.assertEqual(self.ergebnis('20261216-0900-text2')['stand'], 'fehler')
        self.assertIn('Monatsgrenze für KI-Anfragen', self.ergebnis('20261216-0900-text2')['meldung'])
        self.assertNotIn('beschäftigt', self.ergebnis('20261216-0900-text2')['meldung'])
        self.assertEqual(json.loads((self.t / 'state-ki' / 'monat.json').read_text())['anzahl'], 2)

    def test_ausgelastet_retry_after(self):
        """IONOS & Co.: bei 429/529 so lange warten, wie „Retry-After“ sagt, und erneut fragen; bleibt es ausgelastet, Meldung mit „beschäftigt“."""
        antworten, geschlafen = [(429, b'{}', 2.0), (529, b'{"error": {"code": "server_overloaded"}}', 1.0)], []
        normal = self.http('Fertig.')

        def http(url, kopf, koerper, zeit):
            return antworten.pop(0) if antworten else normal(url, kopf, koerper, zeit)
        with mock.patch.object(self.ki, '_schlafen', geschlafen.append):
            self.assertEqual(self.ki.fragen({**self.LOKAL, 'id': 'a1'}, {'art': 'text', 'anweisung': 'x', 'text': 'y'}, http=http), 'Fertig.')
            self.assertEqual(geschlafen, [2.0, 1.0])
            geschlafen.clear()
            with self.assertRaises(self.ki.Fehler) as f:
                self.ki.fragen({**self.LOKAL, 'id': 'a1'}, {'art': 'text', 'anweisung': 'x', 'text': 'y'}, http=lambda *a: (429, b'{}', 1.0))
            self.assertIn('beschäftigt', str(f.exception))
            self.assertEqual(len(geschlafen), self.ki.WIEDERHOLEN)
            geschlafen.clear()
            # eiliger Auftrag (Telefon): lange Wartezeit wird nicht abgewartet
            with self.assertRaises(self.ki.Fehler):
                self.ki.fragen({**self.LOKAL, 'id': 'a1'}, {'art': 'text', 'anweisung': 'x', 'text': 'y'}, http=lambda *a: (429, b'{}', 30.0), zeit=self.ki.EIL_ZEIT)
            self.assertEqual(geschlafen, [])
        self.assertEqual(self.ki._warten_kopf('1.5'), 1.5)
        self.assertIsNone(self.ki._warten_kopf('Wed, 21 Oct 2026 07:28:00 GMT'))

    def test_pruefen(self):
        with mock.patch.object(self.ki, '_http', self.http('bereit')):
            st = self.request({'action': 'pruefen', 'art': 'ki', 'id': self.lokal})
        self.assertTrue(st['tests']['ki:' + self.lokal]['ok'], st['tests'])
        self.assertIn('antwortet', st['tests']['ki:' + self.lokal]['meldung'])


if __name__ == '__main__':
    unittest.main()
