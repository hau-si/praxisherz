"""Speicherplatz und Systemprotokoll: gelöscht wird nur Entbehrliches (aufraeumen.py), das Protokoll bleibt klein (protokoll.py),
Datenbanken bleiben offen und werden nur verkleinert (datenbanken.py)."""
import fcntl
import importlib
import json
import os
import re
import sqlite3
import stat
import sys
import tempfile
import time
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))
from praxisherz import aufraeumen as au  # noqa: E402
from praxisherz import datenbanken as db  # noqa: E402
from praxisherz import protokoll as pr  # noqa: E402

ALT = time.time() - 40 * 86400


class Grund(unittest.TestCase):
    def setUp(self):
        d = tempfile.TemporaryDirectory()
        self.addCleanup(d.cleanup)
        self.t = Path(os.path.realpath(d.name))

    def setze(self, ziel, **werte):
        for name, wert in werte.items():
            p = mock.patch.object(ziel, name, wert)
            p.start()
            self.addCleanup(p.stop)

    def datei(self, rel, inhalt='x' * 5000, alt=True):
        p = self.t / rel
        p.parent.mkdir(parents=True, exist_ok=True)
        p.write_text(inhalt)
        if alt:
            for q in (p, *p.parents):
                if q == self.t:
                    break
                os.utime(q, (ALT, ALT))
        return p


class Aufraeumen(Grund):
    def setUp(self):
        super().setUp()
        t = self.t
        self.setze(au.update, STATE=t / 'daten/update', CORE=t / 'opt/praxisherz/core')
        self.setze(au.module, STATE=t / 'daten/module', PROGRAMS=t / 'opt/praxisherz', DATA=t / 'daten', UNITS=t / 'units', BUNDLED=t / 'opt/praxisherz/core/current/modules',
                   APT='/bin/true', SYSTEMD_RUN=t / 'nix')
        self.setze(db, DATA=t / 'daten')
        self.setze(au, STATE=t / 'daten/wartung', APT=t / 'apt', LOG=t / 'log', TMP=(t / 'tmp',), OPT=t / 'opt', HOME=t / 'home',
                   BLOCK=t / 'block', MOUNTS=t / 'mounts', _restic=lambda: False)
        self.setze(au.protokoll, SYSTEMD=t / 'systemd', kuerzen=lambda *_: None)
        k = 'opt/praxisherz/core/'
        for v in ('0.22.0-beta.8', '0.22.0-beta.9', '0.22.0-beta.10', '0.22.0-beta.11'):
            self.datei(k + f'releases/{v}/VERSION', v)
        (t / k / 'current').symlink_to('releases/0.22.0-beta.10')
        self.datei(k + 'releases/.neu.abc/rest')
        self.datei(k + 'releases/.neu.jetzt/rest', alt=False)
        for v in ('1.0.0', '1.1.0', '1.2.0'):
            self.datei(f'opt/praxisherz/kasse/releases/{v}/kasse/module.toml')
        (t / 'opt/praxisherz/kasse/current').symlink_to('releases/1.2.0/kasse')
        self.datei('opt/praxisherz/fort/releases/1.0.0/fort/x')          # entfernt: kein „current“
        self.setze(au.module, installed=lambda: {'kasse': {}}, zu_neu=lambda: {})
        self.datei('daten/update/arbeit/core-1/x')
        self.datei('daten/module/arbeit/kasse/x')
        for n in ('1.0.0-100', '1.1.0-200'):
            self.datei(f'daten/module/schnappschuesse/kasse/{n}/kasse.sqlite')
        for n in ('0.22.0-beta.9-50', '0.22.0-beta.8-100', '0.22.0-beta.9-200'):
            self.datei(f'daten/update/schnappschuesse/core/{n}/daten/core.sqlite')
        self.datei('apt/a_1_amd64.deb')
        self.datei('log/syslog.2.gz')
        self.datei('daten/telefon/.cache/pip/x')
        self.datei('daten/dokumente/vorschau/1-1.png')
        self.datei('tmp/praxisherz-sicherung-ab12cd34/x')
        # ---- alles ab hier bleibt
        self.bleibt = [self.datei(r) for r in (
            'daten/kasse/kasse.key', 'daten/kasse/rechnungen/1.pdf', 'daten/dokumente/original/1.pdf', 'daten/dokumente/papierkorb/2.pdf',
            'daten/telefon/kienzlefon/spool/ready/a/audio/b.wav',
            'daten/sono/studien/1/1.jpg', 'daten/fort/x.sqlite', 'daten/core/core.sqlite', 'daten/patienten/patienten.sqlite', 'daten/kasse.vorher/kasse.sqlite',
            'home/person/eigenes', 'opt/fremd/alt',
            'daten/sicherung/stand', 'log/praxis.log', 'log/apt/history.log', 'tmp/fremdes/x', 'tmp/praxisherz-sicherung-20251224/x', 'tmp/praxisherz-rechnungen/x',
            'tmp/praxisherz-export-offen123/x', 'tmp/praxisherz-quellen-ab12cd35/nas 1/x',
            'daten/dokumente/vorschau/unter/x', 'daten/update/status.json')]
        self.bleibt += [self.datei('log/auth.log', alt=False), self.datei('daten/dokumente/vorschau/neu.png', alt=False),
                        self.datei('tmp/praxisherz-sicherung-laeuft12/x', alt=False)]
        for n in ('sicherung-ab12cd34', 'quellen-ab12cd35', 'sicherung-laeuft12'):
            (t / 'tmp' / f'praxisherz-{n}').chmod(0o700)
        (t / 'mounts').write_text(f'31 22 0:40 / {t}/tmp/praxisherz-quellen-ab12cd35/nas\\0401 rw - cifs //192.0.2.9/a rw\n')
        self.fremd = self.datei('ziel/wichtig')
        # Verweise an allen Stellen, an denen gelöscht wird: Ihr Ziel bleibt
        for rel in ('daten/telefon/.cache/weg', 'daten/dokumente/vorschau/weg', 'tmp/praxisherz-verweis', 'daten/module/arbeit/weg',
            'opt/praxisherz/core/releases/0.21.0', 'daten/update/arbeit/core-1/weg'):
            (t / rel).symlink_to(t / 'ziel')

    def bestand(self):
        return {str(p): p.read_bytes() for p in [*self.bleibt, self.fremd]}

    def test_nur_entbehrliches(self):
        vorher = self.bestand()
        d = au.ansehen()
        self.assertEqual({p['id'] for p in d['punkte'] if p['zahl']}, set(au.PUNKTE) - {'datenbanken'} - {'pakete'} | {'pakete'})
        self.assertEqual(self.bestand(), vorher)
        self.assertTrue((self.t / 'apt/a_1_amd64.deb').exists(), 'Ansehen löscht nichts')
        erg = au.aufraeumen(list(au.PUNKTE))
        self.assertEqual(erg['fehler'], [])
        self.assertEqual(self.bestand(), vorher)
        t = self.t
        da = sorted(p.name for p in (t / 'opt/praxisherz/core/releases').iterdir())
        self.assertEqual(da, ['.neu.jetzt', '0.21.0', '0.22.0-beta.10', '0.22.0-beta.9'], 'laufende und vorige bleiben')
        self.assertEqual(sorted(p.name for p in (t / 'opt/praxisherz/kasse/releases').iterdir()), ['1.1.0', '1.2.0'])
        self.assertFalse((t / 'opt/praxisherz/fort').exists())
        self.assertEqual([p.name for p in (t / 'daten/module/schnappschuesse/kasse').iterdir()], ['1.1.0-200'])
        self.assertEqual(sorted(p.name for p in (t / 'daten/update/schnappschuesse/core').iterdir()), ['0.22.0-beta.8-100', '0.22.0-beta.9-200'])
        for weg in ('daten/update/arbeit/core-1', 'daten/module/arbeit/kasse', 'log/syslog.2.gz', 'daten/telefon/.cache/pip',
            'daten/dokumente/vorschau/1-1.png', 'tmp/praxisherz-sicherung-ab12cd34'):
            self.assertFalse((t / weg).exists(), weg)
        self.assertEqual(au.stand()['letzte']['punkte'], list(au.PUNKTE))

    def test_nur_gewaehltes(self):
        au.aufraeumen(['geladen', '../../etc', 'alles'])
        self.assertEqual(au.stand()['letzte']['punkte'], ['geladen'])
        self.assertTrue((self.t / 'log/syslog.2.gz').exists())

    def test_nie_waehrend_eines_updates(self):
        for ordner in ('update', 'module'):
            with open(self.t / f'daten/{ordner}/.sperre', 'w') as f:
                fcntl.flock(f, fcntl.LOCK_EX)
                with self.assertRaises(au.Fehler):
                    au.aufraeumen(list(au.PUNKTE))
        for name, wert in (('_restic', lambda: True), ('_systemctl_aktiv', lambda _: 'praxisherz-sicherung.service')):
            with mock.patch.object(au, name, wert), self.assertRaises(au.Fehler):
                au.aufraeumen(list(au.PUNKTE))
        self.assertTrue((self.t / 'log/syslog.2.gz').exists())

    def test_eingehaengtes_bleibt(self):
        """Der Netzwerkspeicher einer abgebrochenen Sicherung hängt noch in /tmp: nie hineinlöschen, auch nicht ohne lesbare Liste."""
        p = self.t / 'tmp/praxisherz-quellen-ab12cd35'
        au._weg(p)
        self.assertTrue((p / 'nas 1/x').exists())
        with mock.patch.object(au, 'MOUNTS', self.t / 'fehlt'):
            au._weg(self.t / 'log/syslog.2.gz')
            self.assertEqual(au.zwischendateien(), [])
        self.assertTrue((self.t / 'log/syslog.2.gz').exists())

    def test_sicherung_beginnt_mittendrin(self):
        with mock.patch.object(au, '_restic', side_effect=[False, False, *[True] * 20]):
            erg = au.aufraeumen(['versionen', 'geladen', 'protokolle'])
        self.assertEqual([f['id'] for f in erg['fehler']], ['geladen', 'protokolle'])
        self.assertTrue((self.t / 'log/syslog.2.gz').exists())

    def test_verweis_statt_ordner(self):
        """Ist ein ganzer Ordner durch einen Verweis ersetzt, geschieht darin nichts."""
        ziel = self.datei('anderswo/1.png').parent
        import shutil
        shutil.rmtree(self.t / 'daten/dokumente/vorschau')
        (self.t / 'daten/dokumente/vorschau').symlink_to(ziel)
        self.assertEqual([p for p, _ in au.zwischenspeicher() if 'dokumente' in str(p)], [])

    def test_unbekanntes_wird_nur_genannt(self):
        with mock.patch.object(au, 'MB', 1):
            pfade = {u['pfad'] for u in au.unbekannt()}
        self.assertTrue({str(self.t / 'opt/fremd'), str(self.t / 'daten/kasse.vorher')} <= pfade)

    def test_woechentlich(self):
        au.taeglich()
        self.assertTrue(au.stand()['letzte']['von_selbst'])
        self.datei('daten/update/arbeit/core-2/x')
        au.taeglich()
        self.assertTrue((self.t / 'daten/update/arbeit/core-2').exists(), 'erst nach einer Woche wieder')

    def test_behalten(self):
        v = ['1.0.0', '1.1.0', '1.2.0', '1.3.0']
        self.assertEqual(au._behalten(v, '1.2.0'), {'1.1.0', '1.2.0'})
        self.assertEqual(au._behalten(v, '1.0.0'), {'1.0.0', '1.3.0'}, 'nach einem Rücksprung ohne ältere bleibt die neueste')
        self.assertEqual(au._behalten(['1.0.0'], '1.0.0'), {'1.0.0'})

    def test_zuwachs_im_letzten_monat(self):
        tag = 86400
        z = 1_800_000_000
        # erste Messung: nur der Vergleichsstand; in den ersten 30 Tagen steht nichts da
        monat, v = au.zuwachs({'a': 100}, {}, z)
        self.assertEqual((monat, v['vergleich'], v['vergleich_neu']), ({}, None, {'zeit': z, 'teile': {'a': 100}}))
        monat, v2 = au.zuwachs({'a': 150}, v, z + 29 * tag)
        self.assertEqual((monat, v2), ({}, v), 'nichts geändert')
        # nach 30 Tagen wird daraus der Vergleich; Neues ist ganz dazugekommen, Kleineres negativ
        monat, v = au.zuwachs({'a': 400, 'b': 7}, v, z + 30 * tag)
        self.assertEqual((monat, v['vergleich']['zeit'], v['vergleich_neu']['teile']), ({'a': 300, 'b': 7}, z, {'a': 400, 'b': 7}))
        monat, v = au.zuwachs({'a': 700, 'b': 1}, v, z + 45 * tag)
        self.assertEqual((monat, v['vergleich']['zeit']), ({'a': 400, 'b': 1}, z), 'auf 30 Tage umgerechnet')
        monat, v = au.zuwachs({'a': 700, 'b': 1}, v, z + 60 * tag)
        self.assertEqual((monat, v['vergleich']['zeit']), ({'a': 300, 'b': -6}, z + 30 * tag))
        # Uhr war verstellt oder die Datei ist unlesbar: neu beginnen, nie eine erfundene Zahl
        self.assertEqual(au.zuwachs({'a': 1}, v, z)[0], {})
        for kaputt in ({'vergleich': 'x', 'vergleich_neu': [1]}, {'vergleich': {'zeit': True, 'teile': 5}}):
            self.assertEqual(au.zuwachs({'a': 1}, kaputt, z)[0], {})

    def test_zuwachs_steht_in_der_messung(self):
        gross = self.datei('daten/kasse/gross', 'x' * (3 * au.MB))
        au.ansehen()
        self.assertNotIn('monat', au.stand()['belegung'][0])
        alt = au.stand()
        alt['vergleich_neu']['zeit'] -= 31 * 86400
        (self.t / 'daten/wartung/stand.json').write_text(json.dumps(alt))
        gross.write_text('x' * (6 * au.MB))
        eintrag = next(x for x in au.ansehen()['belegung'] if x['teil'] == 'daten:kasse')
        self.assertAlmostEqual(eintrag['monat'] / au.MB, 3 * 30 / 31, places=1)

    def test_geteilte_dateien_zaehlen_einmal(self):
        """Zwei Programmfassungen teilen sich Dateien: Eine zu löschen gibt sie nicht frei, belegt sind sie trotzdem."""
        kern = self.t / 'opt/praxisherz/core/releases'
        a = self.datei('opt/praxisherz/core/releases/0.22.0-beta.10/prog', 'x' * (4 * au.MB))
        for v in ('9', '8'):
            os.link(a, kern / f'0.22.0-beta.{v}/prog')
        self.assertLess(au.groesse(kern / '0.22.0-beta.8'), au.MB)
        programme = au.belegt()['programme']
        self.assertTrue(4 * au.MB <= programme < 5 * au.MB, programme)
        inhalt = a.read_bytes()
        au.aufraeumen(['versionen'])
        self.assertFalse((kern / '0.22.0-beta.8').exists())
        self.assertEqual((a.read_bytes(), a.stat().st_nlink), (inhalt, 2))

    def test_trim(self):
        st = os.stat(self.t / 'daten')
        q = self.t / 'block' / f'{os.major(st.st_dev)}:{os.minor(st.st_dev)}' / 'queue'
        self.assertFalse(au.trim())
        q.mkdir(parents=True)
        for wert, erwartet in (('0\n', False), ('2147450880\n', True)):
            (q / 'discard_max_bytes').write_text(wert)
            self.assertIs(au.trim(), erwartet)

    def test_grenzen_des_protokolls_ueberall_gleich(self):
        php = (ROOT / 'core/php/Wartung.php').read_text(encoding='utf-8')
        self.assertIn(f'Älter als {pr.TAGE} Tage oder über {pr.MAX_MB} MB.', php)
        jung, alt = self.datei('log/kern.log.1'), self.datei('log/auth.log.1')
        os.utime(jung, (time.time() - 6 * 86400,) * 2)
        os.utime(alt, (time.time() - 8 * 86400,) * 2)
        self.assertNotIn(jung, au.protokolle())
        self.assertIn(alt, au.protokolle())
        (self.t / 'log/journal').mkdir()
        with mock.patch.object(au, 'groesse', return_value=60 * au.MB):
            self.assertEqual(au._journal_zuviel(), 10 * au.MB)
        with mock.patch.object(au, 'groesse', return_value=40 * au.MB):
            self.assertEqual(au._journal_zuviel(), 0)

    def test_entbehrliche_kopie_eines_moduls(self):
        """Der jüngste Schnappschuss verschwindet nur, wenn die Modulverwaltung ihn für entbehrlich hält."""
        ordner = self.t / 'daten/module/schnappschuesse/kasse'
        self.assertEqual([p.name for p in au.schnappschuesse() if p.parent == ordner], ['1.0.0-100'])
        with mock.patch.object(au.module, 'entbehrlich', side_effect=lambda mid, snaps: snaps if mid == 'kasse' else []):
            self.assertEqual([p.name for p in au.schnappschuesse() if p.parent == ordner], ['1.0.0-100', '1.1.0-200'])

    def test_seite_kennt_alle_punkte(self):
        php = (ROOT / 'core/php/Wartung.php').read_text(encoding='utf-8')
        block = php.split('public const PUNKTE = [', 1)[1].split('];', 1)[0]
        self.assertEqual(re.findall(r"^\s+'([a-z]+)' => \[", block, re.M), list(au.PUNKTE))


class Protokoll(Grund):
    def setUp(self):
        super().setUp()
        t = self.t
        self.setze(pr, SYSTEMD=t / 'etc', SYSTEMD_RUN=t / 'run', RUN=t / 'stand', RSYSLOG=t / 'rsyslog.d')
        self.befehle = []
        self.mitleser = False           # läuft ein eigenes Protokollprogramm?

    def lauf(self, *befehl):
        self.befehle.append(' '.join(befehl))
        return 0 if 'syslog.service' not in befehl or self.mitleser else 3

    def test_einrichten_nur_einmal(self):
        self.assertTrue(pr.einrichten(self.lauf))
        d = (self.t / 'etc/system/praxisherz-.service.d/50-protokoll.conf').read_text()
        self.assertIn('\nLogLevelMax=notice\nSyslogLevel=notice\n', d)
        j = (self.t / 'etc/journald.conf.d/50-praxisherz.conf').read_text()
        self.assertIn('SystemMaxUse=50M\n', j)
        self.assertIn('MaxRetentionSec=7day\n', j)
        self.assertIn('MaxFileSec=1day\n', j)        # sonst löscht das Journal eine Datei mit bis zu einem Monat auf einmal
        self.assertIn('systemctl restart systemd-journald.service', self.befehle)
        self.assertIn('journalctl --vacuum-size=50M', self.befehle)
        self.assertIn('journalctl --vacuum-time=7d', self.befehle)
        self.befehle.clear()
        self.assertEqual(pr.einrichten(self.lauf), [])
        self.assertEqual([b for b in self.befehle if ' is-' not in b], [], 'zweiter Lauf schreibt und startet nichts')

    def test_eigenes_protokollprogramm_bekommt_alles_weiter(self):
        """rsyslog mit eigener Weiterleitung oder fail2ban: Ohne ForwardToSyslog kämen dort keine Zeilen mehr an."""
        self.mitleser = True
        pr.einrichten(self.lauf)
        self.assertNotIn('ForwardToSyslog', (self.t / 'etc/journald.conf.d/50-praxisherz.conf').read_text())

    def test_eigene_werte_gelten_weiter(self):
        (self.t / 'etc/journald.conf.d').mkdir(parents=True)
        (self.t / 'etc/journald.conf').write_text('[Journal]\n#SystemMaxUse=\nMaxRetentionSec=1year\n')
        (self.t / 'etc/journald.conf.d/praxis.conf').write_text('[Journal]\nSystemMaxUse=2G\n')
        pr.einrichten(self.lauf)
        j = (self.t / 'etc/journald.conf.d/50-praxisherz.conf').read_text()
        self.assertNotIn('SystemMaxUse', j)
        self.assertNotIn('MaxRetentionSec', j)
        self.assertIn('ForwardToSyslog=no', j)
        self.assertFalse([b for b in self.befehle if 'vacuum' in b])

    def test_rsyslog_mit_eigenem_bleibt(self):
        d = self.t / 'rsyslog.d'
        d.mkdir()
        gut = mock.Mock(returncode=0, stdout='')
        with mock.patch.object(pr.subprocess, 'run', return_value=gut), mock.patch.object(pr.Path, 'exists', return_value=False):
            (d / '50-default.conf').touch()
            self.assertTrue(pr.rsyslog_entbehrlich())
            (d / '10-weiterleiten.conf').touch()
            self.assertFalse(pr.rsyslog_entbehrlich())

    def test_ausfuehrlich_endet_von_selbst(self):
        self.assertEqual(pr.bis(), 0, 'Vorgabe aus')
        ende = pr.an('1h', self.lauf, jetzt=1000)
        self.assertEqual(ende, 4600)
        self.assertEqual((pr.bis(4599), pr.bis(4601)), (4600, 0))
        self.assertTrue(any(b.startswith('systemd-run --unit=praxisherz-protokoll-ende --on-active=3600') and b.endswith('protokoll aus') for b in self.befehle))
        zusatz = self.t / 'run/system/praxisherz-.service.d/90-ausfuehrlich.conf'
        self.assertIn('LogLevelMax=debug', zusatz.read_text())
        pr.nachsehen(self.lauf)              # Zeit um (1970): auch ohne Zeitgeber aus
        self.assertFalse(zusatz.exists() or (self.t / 'stand/stand.json').exists())
        self.assertFalse(pr.aus(self.lauf))

    def test_ohne_zeitgeber_nicht_an(self):
        with self.assertRaises(RuntimeError):
            pr.an('1d', lambda *b: 1 if b[0] == 'systemd-run' else 0)
        self.assertEqual(pr.bis(), 0)
        self.assertFalse((self.t / 'run/system/praxisherz-.service.d/90-ausfuehrlich.conf').exists())


class Datenbanken(Grund):
    def setUp(self):
        super().setUp()
        self.setze(db, DATA=self.t)
        self.d = self.t / 'kasse'
        self.d.mkdir()
        self.f = self.d / 'kasse.sqlite'

    def anlegen(self, pfad, wal=True):
        con = sqlite3.connect(pfad)
        if wal:
            con.execute('PRAGMA journal_mode=WAL')
        con.execute('CREATE TABLE t (x)')
        con.execute("INSERT INTO t VALUES ('a')")
        con.commit()
        con.close()

    def test_halten_und_austausch(self):
        self.anlegen(self.f)
        self.anlegen(self.d / 'ohne.sqlite', wal=False)
        (self.d / 'verweis.sqlite').symlink_to(self.f)
        (self.d / 'keine.sqlite').write_text('kein SQLite')
        self.assertFalse(Path(str(self.f) + '-wal').exists())
        h = db.Halter(self.d)
        self.addCleanup(lambda: [c.close() for c, _ in h.offen.values()])
        self.assertEqual((h.suchen(), h.suchen()), (1, 0))
        self.assertEqual(list(h.offen), [str(self.f)])
        con = sqlite3.connect(self.f)
        con.execute("INSERT INTO t VALUES ('b')")
        con.commit()
        con.close()
        self.assertTrue(Path(str(self.f) + '-wal').exists(), 'Schreibprotokoll bleibt nach dem Schließen')
        self.assertFalse(h.ausgetauscht())
        os.rename(self.f, self.d / 'alt')
        self.assertTrue(h.ausgetauscht())

    def warten(self, bedingung, was):
        for _ in range(400):
            if bedingung():
                return
            time.sleep(.02)
        self.fail(was)

    def test_je_ordner_ein_prozess(self):
        """Kein Prozess mit root-Rechten öffnet eine Datenbank; ein Austausch betrifft nur den einen Ordner, und nichts geht dabei verloren."""
        import signal
        anderer = self.t / 'qm'
        anderer.mkdir()
        (self.t / 'leer').mkdir()
        self.anlegen(self.f)
        self.anlegen(anderer / 'qm.db')
        root = os.geteuid() == 0
        if root:
            self.t.chmod(0o755)
            for d, uid in ((self.d, 64001), (anderer, 64002), (self.t / 'leer', 64003)):
                for p in (d, *d.iterdir()):
                    os.chown(p, uid, uid)
        kinder = {}

        def ende():
            for pid in kinder.values():
                os.kill(pid, signal.SIGKILL)
                os.waitpid(pid, 0)
        self.addCleanup(ende)
        db.nachsehen(kinder, pause=.05)
        shm = Path(str(self.f) + '-shm')
        self.warten(lambda: shm.exists() and Path(str(anderer / 'qm.db') + '-shm').exists(), 'hält beide')
        kasse, qm = kinder[self.d], kinder[anderer]
        def offen():
            try:
                return 'sqlite' in ' '.join(os.readlink(f) for f in Path(f'/proc/{kasse}/fd').iterdir())
            except PermissionError:   # Container ohne CAP_SYS_PTRACE: Dort zeigt schon die Datei -shm, dass die Datenbank offen ist
                return shm.exists()
        self.warten(offen, 'offen')
        if root:
            st = Path(f'/proc/{kasse}/status').read_text()
            self.assertRegex(st, r'Uid:\t64001\t64001\t64001\t64001\n')
            self.assertRegex(st, r'CapPrm:\t0+\n')
            self.assertEqual(shm.stat().st_uid, 64001)
        # Zurückspielen: neuer Ordner an derselben Stelle, darin eine neue Datei
        neu = self.t / 'kasse.neu'
        neu.mkdir()
        self.anlegen(neu / 'kasse.sqlite')
        if root:
            for p in (neu, *neu.iterdir()):
                os.chown(p, 64001, 64001)
        os.rename(self.d, self.t / 'kasse.vorher')
        os.rename(neu, self.d)
        con = sqlite3.connect(self.f)
        con.execute("INSERT INTO t VALUES ('neu')")
        con.commit()
        self.warten(lambda: Path(f'/proc/{kasse}/stat').read_text().split()[2] == 'Z', 'beendet sich')
        self.assertEqual(sqlite3.connect(self.f).execute('SELECT count(*) FROM t').fetchone(), (2,))
        con.close()
        db.nachsehen(kinder, pause=.05)
        self.assertEqual(kinder[anderer], qm, 'das andere Modul bleibt unberührt')
        self.assertNotEqual(kinder[self.d], kasse)
        self.assertNotIn(self.t / 'kasse.vorher', kinder)

    def test_grosse_datenbank_nie_sperren(self):
        self.assertTrue(db.lohnt(150 * db.MB, 60 * db.MB))
        self.assertFalse(db.lohnt(900 * db.MB, 400 * db.MB), 'das dauerte länger, als die Module warten')

    def test_verkleinern(self):
        self.anlegen(self.f)
        con = sqlite3.connect(self.f)
        con.execute('CREATE TABLE gross (b)')
        con.executemany('INSERT INTO gross VALUES (?)', [(os.urandom(100_000),) for _ in range(30)])
        con.commit()
        con.execute('DELETE FROM gross')
        con.commit()
        con.close()
        st = self.d.stat()
        self.assertEqual(db.verkleinern(self.f, st), 0, 'lohnt sich nicht')
        with mock.patch.object(db, 'MB', 1024):
            self.assertEqual([p for p, _ in db.alle()], [self.f])
            self.assertGreater(db.verkleinern(self.f, st), 2_000_000)
        con = sqlite3.connect(self.f)
        self.assertEqual(con.execute('SELECT x FROM t').fetchall(), [('a',)])
        con.close()

    def test_rechte_des_besitzers(self):
        if os.geteuid() != 0:
            self.skipTest('braucht root')
        with db.als(65534, 65534):
            self.assertEqual((os.geteuid(), os.getegid()), (65534, 65534))
        self.assertEqual((os.geteuid(), os.getegid()), (0, 0))


class Programm(unittest.TestCase):
    def test_einheiten(self):
        v = ROOT / 'installer/vorlagen'
        sh = (ROOT / 'installer/install.sh').read_text(encoding='utf-8')
        for n in ('datenbanken.service', 'wartung.path', 'wartung.service', 'wartung-anwenden.service', 'wartung.timer'):
            self.assertTrue((v / f'praxisherz-{n}').is_file())
            self.assertIn(f'"$vorlagen/praxisherz-{n}"', sh)
        for n in ('datenbanken.service', 'wartung.path', 'wartung.timer'):
            self.assertRegex(sh, rf'systemctl enable --now [^\n]*praxisherz-{re.escape(n)}')
        for b in ('praxisherz-wartung', 'praxisherz-datenbanken'):
            self.assertTrue((ROOT / 'core/bin' / b).stat().st_mode & stat.S_IXUSR)
        fluechtig = (v / 'tmpfiles-praxisherz.conf').read_text()
        fpm = (v / 'php-fpm-core.conf').read_text()
        self.assertIn('d /run/praxisherz/core/fluechtig 0700 ph-core ph-core -', fluechtig)
        for p in ('/run/praxisherz/core/fluechtig/', '/run/praxisherz/protokoll/', '/var/lib/praxisherz/wartung/', '/etc/systemd/system/praxisherz-wartung.path'):
            self.assertIn(f':{p}:', fpm)

    def test_auftrag(self):
        import subprocess
        with tempfile.TemporaryDirectory() as d:
            t = Path(d)
            (t / 'wartung.json').write_text(json.dumps({'art': 'loeschen', 'punkte': ['/etc']}))
            env = {**os.environ, 'PRAXISHERZ_WARTUNG_ANFRAGE': str(t / 'wartung.json'), 'PRAXISHERZ_WARTUNG_STATE': str(t / 's')}
            r = subprocess.run([sys.executable, ROOT / 'core/bin/praxisherz-wartung', 'anwenden'], env=env, capture_output=True, text=True)
            self.assertEqual(r.returncode, 1)
            self.assertFalse((t / 'wartung.json').exists(), 'sonst startete der Pfad-Dienst endlos')


if __name__ == '__main__':
    importlib.invalidate_caches()
    unittest.main()
