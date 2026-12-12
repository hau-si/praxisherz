"""Tests für die Modulverwaltung (core/lib/praxisherz/module.py): Angebot, Installieren, Aktualisieren mit Rücksprung,
Entfernen, Haken, Anfragedatei. Alles in einem Testordner, ohne root, ohne systemd und ohne apt.
Releases von GitHub werden über die Ordner-Quelle des Updaters nachgestellt.
"""
import importlib
import json
import os
import shutil
import stat
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))
from praxisherz import manifest, release  # noqa: E402

HOOK = '#!/bin/sh\n# Testhaken: Name und Version in den Datenordner schreiben.\necho "$1 $PRAXISHERZ_MODUL_VERSION" >> "$PRAXISHERZ_DATEN/haken.log"\n' \
       '[ -f "$PRAXISHERZ_DATEN/FEHLER-$1" ] && exit 1\n[ "$1" = busy ] && [ -f "$PRAXISHERZ_DATEN/BESCHAEFTIGT" ] && exit 75\nexit 0\n'


def module_toml(version: str, web: bool = True, services: str = '') -> str:
    text = (f'[module]\nid = "test-kasse"\nname = "Testkasse"\nversion = "{version}"\ncore_api = "1"\ndescription = "Nur für Tests."\n\n'
            f'[system]\nuser = "ph-test-kasse"\ndata = "/var/lib/praxisherz/test-kasse"\n{services}\n')
    if web:
        text += '[web]\npath = "/testkasse"\nupstream = "unix:/run/praxisherz/test-kasse/web.sock"\nprotocol = "fastcgi"\nentry = "public/index.php"\n\n'
    text += '[hooks]\n' + ''.join(f'{h} = "bin/{h}"\n' for h in ('install', 'update', 'remove', 'busy', 'health'))
    return text


class Modulverwaltung(unittest.TestCase):
    def setUp(self):
        self.t = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, self.t)
        for d in ('opt', 'mitgeliefert', 'daten', 'etc', 'units', 'tmpfiles', 'run', 'state', 'anfragen', 'quelle', 'spool'):
            (self.t / d).mkdir()
        (self.t / 'quelle' / 'releases.json').write_text('[]')
        # Statt praxisherz-web: Modulverzeichnis mit dem echten Prüfprogramm schreiben (wie „praxisherz-web module“).
        web = self.t / 'praxisherz-web'
        web.write_text('#!/usr/bin/python3 -IB\nimport json, sys\nsys.path.insert(0, %r)\nfrom praxisherz import manifest\n'
                       'r = manifest.check_list(manifest.installed_folders(%r))\nopen(%r, "w").write(json.dumps(r))\n'
                       % (str(ROOT / 'core' / 'lib'), str(self.t / 'opt'), str(self.t / 'modules.json')))
        web.chmod(0o755)
        env = {'PRAXISHERZ_MODULE_STATE': self.t / 'state', 'PRAXISHERZ_MODULE_REQUEST': self.t / 'anfragen' / 'module.json',
               'PRAXISHERZ_MODULE_PROGRAMME': self.t / 'opt', 'PRAXISHERZ_MODULE_MITGELIEFERT': self.t / 'mitgeliefert', 'PRAXISHERZ_MODULE_DATEN': self.t / 'daten',
               'PRAXISHERZ_MODULE_ETC': self.t / 'etc', 'PRAXISHERZ_MODULE_UNITS': self.t / 'units', 'PRAXISHERZ_MODULE_TMPFILES': self.t / 'tmpfiles',
               'PRAXISHERZ_MODULE_RUN': self.t / 'run', 'PRAXISHERZ_MODULE_SPOOL': self.t / 'spool',
               'PRAXISHERZ_MODULE_AUSTAUSCH': self.t / 'austausch', 'PRAXISHERZ_MODULE_WEB': web,
               'PRAXISHERZ_MODULE_APT': '', 'PRAXISHERZ_MODULE_OWNER': os.environ.get('USER') or 'root', 'PRAXISHERZ_MODULE_HEALTH_SECONDS': '0',
               'PRAXISHERZ_MODULE_UID': os.getuid(), 'PRAXISHERZ_OHNE_SYSTEMD': '1', 'PRAXISHERZ_MODULE_PHPFPM': '/usr/sbin/php-fpm8.5',
               'PRAXISHERZ_UPDATE_QUELLE': f'ordner:{self.t / "quelle"}', 'PRAXISHERZ_UPDATE_STATE': self.t / 'update', 'PRAXISHERZ_UPDATE_KEYS': self.t / 'keys'}
        patcher = mock.patch.dict(os.environ, {k: str(v) for k, v in env.items()})
        patcher.start()
        self.addCleanup(patcher.stop)
        import praxisherz.update
        import praxisherz.module
        importlib.reload(praxisherz.update)
        self.mo = importlib.reload(praxisherz.module)
        self.bundle('1.0.0')

    def bundle(self, version, web=True, services=''):
        d = self.t / 'mitgeliefert' / 'test-kasse'
        shutil.rmtree(d, ignore_errors=True)
        (d / 'bin').mkdir(parents=True)
        (d / 'public').mkdir()
        (d / 'module.toml').write_text(module_toml(version, web, services))
        (d / 'public' / 'index.php').write_text('<?php echo "Testkasse";\n')
        for h in ('install', 'update', 'remove', 'busy', 'health'):
            (d / 'bin' / h).write_text(HOOK.replace('$1', h))
            (d / 'bin' / h).chmod(0o755)
        return d

    def data(self) -> Path:
        return self.t / 'daten' / 'test-kasse'

    def log(self) -> str:
        return (self.data() / 'haken.log').read_text() if (self.data() / 'haken.log').is_file() else ''

    def test_angebot_ohne_beispielmodul(self):
        shutil.copytree(ROOT / 'modules' / 'beispiel', self.t / 'mitgeliefert' / 'beispiel')
        s = self.mo.check()
        self.assertEqual([m['id'] for m in s['available']], ['test-kasse'])
        self.assertEqual(s['available'][0]['source'], 'mitgeliefert')
        self.assertEqual(s['installed'], [])

    def test_umbenanntes_modul_wird_nicht_angeboten(self):
        # „unterschrift“ heißt jetzt „signatur“; ein altes GitHub-Release darf nicht mehr als verfügbar erscheinen.
        self.assertIn('unterschrift', self.mo.EXCLUDED)
        self.assertIn('beispiel', self.mo.EXCLUDED)

    def test_fax_telefonbuch_wird_einmal_uebergeben(self):
        import sqlite3
        alt = self.t / 'daten' / 'fax'
        alt.mkdir()
        (self.t / 'daten' / 'dokumente').mkdir()
        db = sqlite3.connect(alt / 'telefonbuch.sqlite')
        db.execute("CREATE TABLE kontakte (id INTEGER PRIMARY KEY, name TEXT, nummer TEXT, notiz TEXT DEFAULT '', favorit INTEGER DEFAULT 0)")
        db.execute("INSERT INTO kontakte (name, nummer, notiz, favorit) VALUES ('Labor Beispiel', '49305550170', 'Proben', 1), ('Apotheke am Markt', '49305550172', '', 0)")
        db.commit()
        db.close()
        self.assertEqual(self.mo.fax_telefonbuch_uebergeben('telefon'), 0)
        self.assertEqual(self.mo.fax_telefonbuch_uebergeben('dokumente'), 2)
        ziel = self.t / 'daten' / 'dokumente' / 'fax-telefonbuch.json'
        d = json.loads(ziel.read_text())
        self.assertEqual(d['kontakte'][0], {'name': 'Labor Beispiel', 'nummer': '49305550170', 'notiz': 'Proben', 'favorit': True})
        self.assertEqual(ziel.stat().st_mode & 0o777, 0o600)
        ziel.unlink()
        self.assertEqual(self.mo.fax_telefonbuch_uebergeben('dokumente'), 0)   # nur einmal
        self.assertFalse(ziel.exists())
        # Kaputte Datei oder Verweis: nichts geschieht, kein Fehler.
        (alt / 'telefonbuch.uebergeben').unlink()
        (alt / 'telefonbuch.sqlite').write_text('kein sqlite')
        self.assertEqual(self.mo.fax_telefonbuch_uebergeben('dokumente'), 0)
        (alt / 'telefonbuch.sqlite').unlink()
        (alt / 'telefonbuch.sqlite').symlink_to('/etc/passwd')
        self.assertEqual(self.mo.fax_telefonbuch_uebergeben('dokumente'), 0)

    def test_vorgaenger_wird_entfernt_daten_bleiben(self):
        # Fax ist in Dokumente aufgegangen: beim Installieren des Nachfolgers verschwindet der Vorgänger, seine Daten bleiben.
        self.assertEqual(self.mo.ERSETZT.get('dokumente'), ('fax',))
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        (self.data() / 'telefonbuch.sqlite').write_text('x')
        self.assertEqual(self.mo.vorgaenger_entfernen('dokumente'), [])        # nicht installiert: nichts zu tun
        with mock.patch.object(self.mo, 'ERSETZT', {'neu': ('test-kasse',)}):
            self.assertEqual(self.mo.vorgaenger_entfernen('neu'), ['test-kasse'])
            self.assertEqual(self.mo.vorgaenger_entfernen('neu'), [])
        self.assertFalse((self.t / 'opt' / 'test-kasse').exists())
        self.assertFalse((self.t / 'units' / 'praxisherz-test-kasse-php.service').exists())
        self.assertTrue((self.data() / 'telefonbuch.sqlite').is_file())
        self.assertIn('remove 1.0.0', self.log())
        self.assertEqual(json.loads((self.t / 'modules.json').read_text())['modules'], [])

    def alte_fassung_kaputt(self):
        """Installierte Fassung wie nach dem Umzug der Namen: module.toml nennt den alten Benutzer, die Prüfung lehnt sie ab."""
        toml = self.t / 'opt' / 'test-kasse' / 'current' / 'module.toml'
        toml.write_text(toml.read_text().replace('user = "ph-test-kasse"', 'user = "ks-test-kasse"'))
        self.assertNotIn('test-kasse', self.mo.installed())
        self.assertEqual(self.mo.installed_ids(), ['test-kasse'])
        self.assertEqual(self.mo.alte_fassung('test-kasse'), '1.0.0')

    def test_nachziehen_erneuert_ungueltige_fassung(self):
        # Nach dem Umzug der Namen besteht die alte Fassung die Prüfung nicht mehr; sie wird trotzdem wie eine Aktualisierung ersetzt
        # (Daten und update-Haken), das Modulverzeichnis entsteht am Ende neu. Gültige Module bleiben ohne --alle unberührt.
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        (self.data() / 'kasse.sqlite').write_text('daten 1.0.0')
        self.alte_fassung_kaputt()
        r = self.mo.nachziehen()                                   # dieselbe mitgelieferte Fassung genügt: die alte ist unbrauchbar
        self.assertEqual(r, {'erneuert': ['test-kasse'], 'entfernt': [], 'fehler': {}})
        self.assertEqual(self.log(), 'install 1.0.0\nhealth 1.0.0\nupdate 1.0.0\nhealth 1.0.0\n')
        self.assertEqual((self.data() / 'kasse.sqlite').read_text(), 'daten 1.0.0')
        self.assertEqual(self.mo.installed()['test-kasse']['module']['version'], '1.0.0')
        self.assertEqual(json.loads((self.t / 'modules.json').read_text())['modules'][0]['system']['user'], 'ph-test-kasse')
        self.assertTrue((self.t / 'state' / 'schnappschuesse' / 'test-kasse').is_dir())
        # Jetzt gültig: ohne --alle nichts, mit --alle kommt die neuere mitgelieferte Fassung wie bei einer Aktualisierung.
        self.bundle('1.1.0')
        self.assertEqual(self.mo.nachziehen(), {'erneuert': [], 'entfernt': [], 'fehler': {}})
        self.assertEqual(self.mo.nachziehen(alle=True)['erneuert'], ['test-kasse'])
        self.assertIn('update 1.1.0', self.log())
        self.assertEqual((self.data() / 'kasse.sqlite').read_text(), 'daten 1.0.0')
        self.assertEqual(json.loads((self.t / 'modules.json').read_text())['modules'][0]['module']['version'], '1.1.0')

    def test_nachziehen_fehler_je_modul(self):
        # Ein Modul ohne Fassung (weder mitgeliefert noch als Release) bleibt als Fehler stehen, die anderen werden erneuert;
        # das Modulverzeichnis meldet den ungültigen Rest, ohne das Erneuern zu verhindern.
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        self.alte_fassung_kaputt()
        kaputt = self.t / 'opt' / 'fremd' / 'releases' / '0.1.0' / 'fremd'
        kaputt.mkdir(parents=True)
        (kaputt / 'module.toml').write_text('[module]\nid = "fremd"\nversion = "0.1.0"\n')
        os.symlink(kaputt, self.t / 'opt' / 'fremd' / 'current')
        self.bundle('1.1.0')
        r = self.mo.nachziehen()
        self.assertEqual(r['erneuert'], ['test-kasse'])
        self.assertIn('fremd', r['fehler'])
        self.assertIn('modulverzeichnis', r['fehler'])
        self.assertIn('update 1.1.0', self.log())
        # In einem anderen Modul aufgegangen: nur entfernen, Daten bleiben.
        (self.t / 'daten' / 'fremd').mkdir()
        (self.t / 'daten' / 'fremd' / 'alt.sqlite').write_text('x')
        with mock.patch.object(self.mo, 'ERSETZT', {'neu': ('fremd',)}):
            r = self.mo.nachziehen()
        self.assertEqual(r, {'erneuert': [], 'entfernt': ['fremd'], 'fehler': {}})
        self.assertFalse((self.t / 'opt' / 'fremd').exists())
        self.assertTrue((self.t / 'daten' / 'fremd' / 'alt.sqlite').is_file())

    def test_vorgaenger_mit_ungueltiger_fassung_wird_entfernt(self):
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        (self.data() / 'telefonbuch.sqlite').write_text('x')
        self.alte_fassung_kaputt()
        with mock.patch.object(self.mo, 'ERSETZT', {'neu': ('test-kasse',)}):
            self.assertEqual(self.mo.vorgaenger_entfernen('neu'), ['test-kasse'])
        self.assertFalse((self.t / 'opt' / 'test-kasse').exists())
        self.assertTrue((self.data() / 'telefonbuch.sqlite').is_file())
        self.assertNotIn('remove 1.0.0', self.log())       # ohne gültiges Manifest kein Haken

    def test_installieren(self):
        msg = self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        self.assertIn('Testkasse 1.0.0 installiert', msg)
        cur = self.t / 'opt' / 'test-kasse' / 'current'
        self.assertTrue(cur.is_symlink())
        self.assertEqual(cur.resolve(), (self.t / 'opt' / 'test-kasse' / 'releases' / '1.0.0' / 'test-kasse').resolve())
        self.assertEqual(stat.S_IMODE(os.stat(self.data()).st_mode), 0o700)
        self.assertEqual(self.log(), 'install 1.0.0\nhealth 1.0.0\n')
        conf = (self.t / 'etc' / 'test-kasse' / 'php-fpm.conf').read_text()
        self.assertIn('listen = /run/praxisherz/test-kasse/web.sock', conf)
        self.assertIn('/var/lib/praxisherz/test-kasse/', conf)
        self.assertNotIn('/var/lib/praxisherz/core/', conf)        # keine Daten der Basis
        self.assertIn('disable_functions] = exec,passthru,shell_exec,system,popen', conf)
        unit = (self.t / 'units' / 'praxisherz-test-kasse-php.service').read_text()
        self.assertIn('User=ph-test-kasse', unit)
        self.assertIn('ReadWritePaths=/var/lib/praxisherz/test-kasse /run/praxisherz/test-kasse', unit)
        self.assertIn('ProtectSystem=strict', unit)
        self.assertIn('d ', (self.t / 'tmpfiles' / 'praxisherz-test-kasse.conf').read_text())
        reg = json.loads((self.t / 'modules.json').read_text())
        self.assertEqual([m['module']['id'] for m in reg['modules']], ['test-kasse'])
        s = self.mo.check()
        self.assertEqual(s['installed'][0]['version'], '1.0.0')
        self.assertEqual(s['available'], [])
        with self.assertRaises(self.mo.Fehler):
            self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})

    def test_aktualisieren_und_ruecksprung(self):
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        (self.data() / 'kasse.sqlite').write_text('daten 1.0.0')
        self.bundle('1.1.0')
        s = self.mo.check()
        self.assertEqual(s['installed'][0]['update']['version'], '1.1.0')
        self.mo.dispatch({'action': 'aktualisieren', 'id': 'test-kasse'})
        self.assertIn('update 1.1.0', self.log())
        self.assertEqual(self.mo.local_releases('test-kasse'), ['1.0.0', '1.1.0'])
        # 1.2.0 meldet nach dem Start einen Fehler: zurück auf 1.1.0, Daten wie vorher.
        self.bundle('1.2.0')
        (self.data() / 'kasse.sqlite').write_text('daten 1.1.0')
        (self.data() / 'FEHLER-health').write_text('')
        with self.assertRaises(self.mo.Fehler) as e:
            self.mo.dispatch({'action': 'aktualisieren', 'id': 'test-kasse'})
        self.assertIn('Zurück auf 1.1.0', str(e.exception))
        self.assertEqual((self.t / 'opt' / 'test-kasse' / 'current').resolve().parent.name, '1.1.0')
        self.assertEqual((self.data() / 'kasse.sqlite').read_text(), 'daten 1.1.0')
        self.assertEqual(json.loads((self.t / 'modules.json').read_text())['modules'][0]['module']['version'], '1.1.0')

    def test_update_mit_socket_im_datenordner(self):
        """Eine laufende Telefonanlage legt asterisk.ctl (Unix-Socket) im Datenordner ab; der Schnappschuss darf daran nicht scheitern."""
        import socket
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        (self.data() / 'kasse.sqlite').write_text('daten 1.0.0')
        (self.data() / 'run').mkdir()
        sock = socket.socket(socket.AF_UNIX)
        self.addCleanup(sock.close)
        sock.bind(str(self.data() / 'run' / 'asterisk.ctl'))
        os.mkfifo(self.data() / 'run' / 'pipe')
        self.bundle('1.1.0')
        self.mo.check()
        self.mo.dispatch({'action': 'aktualisieren', 'id': 'test-kasse'})
        self.assertEqual(json.loads((self.t / 'modules.json').read_text())['modules'][0]['module']['version'], '1.1.0')
        snaps = list((self.t / 'state' / 'schnappschuesse' / 'test-kasse').iterdir())
        self.assertEqual((snaps[-1] / 'kasse.sqlite').read_text(), 'daten 1.0.0')
        self.assertFalse((snaps[-1] / 'run' / 'asterisk.ctl').exists())

    def test_schnappschuesse_nach_zeit_nicht_nach_namen(self):
        """„beta.10“ steht nach dem Namen vor „beta.9“: Der eben angelegte Schnappschuss darf nie der sein, der gelöscht wird."""
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        letzter = None
        for n in (7, 8, 9, 10, 11):
            (self.data() / 'kasse.sqlite').write_text(f'daten beta.{n}')
            letzter = self.mo.snapshot('test-kasse', f'0.1.0-beta.{n}')
            self.assertTrue(letzter.is_dir(), f'Schnappschuss beta.{n} wurde gleich wieder gelöscht')
        namen = sorted(p.name.rsplit('-', 1)[0] for p in letzter.parent.iterdir())
        self.assertEqual(namen, ['0.1.0-beta.10', '0.1.0-beta.11', '0.1.0-beta.9'])
        (self.data() / 'kasse.sqlite').write_text('kaputt')
        self.mo.restore('test-kasse', letzter)
        self.assertEqual((self.data() / 'kasse.sqlite').read_text(), 'daten beta.11')
        self.assertFalse((self.data().parent / 'test-kasse.vorher').exists())
        self.assertFalse((self.data().parent / 'test-kasse.zurueck').exists())

    def test_rueckweg_ohne_schnappschuss_laesst_daten_stehen(self):
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        (self.data() / 'kasse.sqlite').write_text('wichtig')
        with self.assertRaises(self.mo.Fehler):
            self.mo.restore('test-kasse', self.t / 'state' / 'schnappschuesse' / 'test-kasse' / 'gibt-es-nicht')
        self.assertEqual((self.data() / 'kasse.sqlite').read_text(), 'wichtig')

    @unittest.skipUnless(os.geteuid() == 0, 'braucht root')
    def test_rueckweg_behaelt_den_besitzer(self):
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        datei = self.data() / 'kasse.sqlite'
        datei.write_text('daten')
        os.chown(datei, 65534, 65534)
        os.chown(self.data(), 65534, 65534)
        snap = self.mo.snapshot('test-kasse', '1.0.0')
        self.assertEqual((os.stat(snap / 'kasse.sqlite').st_uid, os.stat(snap).st_uid), (65534, 65534))
        self.mo.restore('test-kasse', snap)
        self.assertEqual((os.stat(datei).st_uid, os.stat(datei).st_gid, os.stat(self.data()).st_uid), (65534, 65534, 65534))

    def test_automatisch_aktualisieren(self):
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        self.bundle('1.1.0')
        self.mo.check()
        # beschäftigt: übersprungen, nichts kaputt
        (self.data() / 'BESCHAEFTIGT').write_text('')
        self.assertEqual(self.mo.auto_update(), [])
        self.assertFalse(self.mo.read_status()['last']['ok'])
        self.assertIn('beschäftigt', self.mo.read_status()['last']['message'])
        (self.data() / 'BESCHAEFTIGT').unlink()
        # ausgeschaltet: nichts
        self.mo.dispatch({'action': 'automatisch', 'an': False})
        self.assertEqual(self.mo.auto_update(), [])
        self.mo.dispatch({'action': 'automatisch', 'an': True})
        self.assertEqual(self.mo.auto_update(), ['test-kasse'])
        self.assertEqual((self.t / 'opt' / 'test-kasse' / 'current').resolve().parent.name, '1.1.0')
        self.assertIsNone(self.mo.read_status()['installed'][0]['update'])

    def test_abbruch_nach_dem_anhalten_startet_das_modul_wieder(self):
        """Voller Datenträger beim Einspielen: Die bisherige Version läuft weiter, die Meldung ist verständlich, der Status hängt nicht."""
        import errno
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        self.bundle('1.1.0')
        gestartet = []
        with mock.patch.object(self.mo, 'deploy', side_effect=OSError(errno.ENOSPC, 'No space left on device')), \
                mock.patch.object(self.mo, 'start', side_effect=lambda names: gestartet.append(list(names))):
            (self.t / 'anfragen' / 'module.json').write_text(json.dumps({'action': 'aktualisieren', 'id': 'test-kasse'}))
            self.mo.handle()
        s = self.mo.read_status()
        self.assertIsNone(s['running'])
        self.assertFalse(s['last']['ok'])
        self.assertIn('Datenträger ist voll', s['last']['message'])
        self.assertEqual(gestartet, [['praxisherz-test-kasse-php.service']])
        self.assertEqual((self.t / 'opt' / 'test-kasse' / 'current').resolve().parent.name, '1.0.0')
        self.assertFalse((self.t / 'state' / 'arbeit' / 'test-kasse').exists())

    def test_unerwarteter_fehler_nach_dem_einspielen_springt_zurueck(self):
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        (self.data() / 'kasse.sqlite').write_text('daten 1.0.0')
        self.bundle('1.1.0')
        with mock.patch.object(self.mo, 'register', side_effect=[OSError('nginx fehlt'), None]):
            with self.assertRaises(self.mo.Fehler) as e:
                self.mo.dispatch({'action': 'aktualisieren', 'id': 'test-kasse'})
        self.assertIn('Zurück auf 1.0.0', str(e.exception))
        self.assertEqual((self.t / 'opt' / 'test-kasse' / 'current').resolve().parent.name, '1.0.0')
        self.assertEqual((self.data() / 'kasse.sqlite').read_text(), 'daten 1.0.0')

    def test_schnappschuss_erst_nach_paketen_und_ohne_reste(self):
        """Scheitern die Pakete, wird nichts kopiert; ein abgebrochener Schnappschuss bleibt nicht liegen."""
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        self.bundle('1.1.0')
        snaps = self.t / 'state' / 'schnappschuesse' / 'test-kasse'
        with mock.patch.object(self.mo, 'packages', side_effect=self.mo.Fehler('Pakete ließen sich nicht installieren')):
            with self.assertRaises(self.mo.Fehler):
                self.mo.dispatch({'action': 'aktualisieren', 'id': 'test-kasse'})
        self.assertFalse(snaps.exists() and any(snaps.iterdir()))
        with mock.patch.object(self.mo.shutil, 'copytree', side_effect=OSError(28, 'voll')):
            with self.assertRaises(OSError):
                self.mo.snapshot('test-kasse', '1.0.0')
        self.assertEqual(list(snaps.iterdir()), [])

    def test_naechtlicher_lauf_hat_einen_dienst_ohne_schreibschutz(self):
        """Der stündliche Prüfdienst ist schreibgeschützt und installiert deshalb nie; das macht nachts ein eigener Dienst."""
        vorlagen = ROOT / 'installer' / 'vorlagen'
        pruefen = (vorlagen / 'praxisherz-module-pruefen.service').read_text(encoding='utf-8')
        auto = (vorlagen / 'praxisherz-module-auto.service').read_text(encoding='utf-8')
        timer = (vorlagen / 'praxisherz-module-auto.timer').read_text(encoding='utf-8')
        self.assertIn('ProtectSystem=full', pruefen)
        self.assertIn('praxisherz-module pruefen\n', pruefen)
        self.assertNotIn('ProtectSystem', auto.replace('# Ohne ProtectSystem', ''))
        self.assertIn('ExecStart=/opt/praxisherz/core/current/bin/praxisherz-module automatisch\n', auto)
        self.assertIn('OnCalendar=*-*-* 02:', timer)
        install = (ROOT / 'installer' / 'install.sh').read_text(encoding='utf-8')
        self.assertIn('praxisherz-module-auto.timer praxisherz-aushang.timer', install)       # eingeschaltet
        # Das Programm: „pruefen“ ohne --sofort aktualisiert nicht, „automatisch“ schon.
        import importlib.machinery
        import importlib.util
        lader = importlib.machinery.SourceFileLoader('praxisherz_module_bin', str(ROOT / 'core' / 'bin' / 'praxisherz-module'))
        prog = importlib.util.module_from_spec(importlib.util.spec_from_loader('praxisherz_module_bin', lader))
        lader.exec_module(prog)
        with mock.patch.object(prog.mo, 'check', return_value={}), mock.patch.object(prog.mo, 'auto_update') as auto_update:
            self.assertEqual(prog.main(['pruefen']), 0)
            auto_update.assert_not_called()
            self.assertEqual(prog.main(['automatisch']), 0)
            auto_update.assert_called_once()
            self.assertEqual(prog.main(['pruefen', '--sofort']), 0)
            self.assertEqual(auto_update.call_count, 2)

    def test_nicht_waehrend_beschaeftigt(self):
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        (self.data() / 'BESCHAEFTIGT').write_text('')
        self.bundle('1.1.0')
        with self.assertRaises(self.mo.Fehler) as e:
            self.mo.dispatch({'action': 'aktualisieren', 'id': 'test-kasse'})
        self.assertIn('beschäftigt', str(e.exception))
        self.assertEqual((self.t / 'opt' / 'test-kasse' / 'current').resolve().parent.name, '1.0.0')
        with self.assertRaises(self.mo.Fehler):
            self.mo.dispatch({'action': 'entfernen', 'id': 'test-kasse'})

    def test_fehlgeschlagene_erstinstallation_raeumt_auf(self):
        (self.t / 'daten' / 'test-kasse').mkdir()
        (self.data() / 'FEHLER-install').write_text('')
        with self.assertRaises(self.mo.Fehler):
            self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        self.assertFalse((self.t / 'opt' / 'test-kasse').exists())
        self.assertFalse((self.t / 'units' / 'praxisherz-test-kasse-php.service').exists())
        self.assertTrue(self.data().is_dir())                       # Daten bleiben
        self.assertEqual(json.loads((self.t / 'modules.json').read_text())['modules'], [])

    def test_entfernen(self):
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        self.mo.dispatch({'action': 'entfernen', 'id': 'test-kasse'})
        self.assertFalse((self.t / 'opt' / 'test-kasse').exists())
        self.assertFalse((self.t / 'units' / 'praxisherz-test-kasse-php.service').exists())
        self.assertTrue((self.data() / 'haken.log').is_file())
        self.assertIn('remove 1.0.0', self.log())
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        self.mo.dispatch({'action': 'entfernen', 'id': 'test-kasse', 'daten_loeschen': True})
        self.assertFalse(self.data().exists())

    def test_dienste_nur_als_modulbenutzer(self):
        d = self.bundle('1.0.0', services='services = ["praxisherz-test-kasse-worker.service"]')
        (d / 'systemd').mkdir()
        (d / 'systemd' / 'praxisherz-test-kasse-worker.service').write_text('[Service]\nUser=root\nExecStart=/bin/true\n')
        with self.assertRaises(self.mo.Fehler) as e:
            self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        self.assertIn('User=ph-test-kasse', str(e.exception))
        (d / 'systemd' / 'praxisherz-test-kasse-worker.service').write_text('[Service]\nUser=ph-test-kasse\nExecStart=/bin/true\n')
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        self.assertTrue((self.t / 'units' / 'praxisherz-test-kasse-worker.service').is_file())

    def test_dienste_ohne_vorrechte(self):
        """systemd führt Befehle mit „+“ oder „!“ als root aus – auch kombiniert, ohne Pfad, nach „;“ und in Auslösern."""
        d = self.bundle('1.0.0', services='services = ["praxisherz-test-kasse-worker.service", "praxisherz-test-kasse-worker.timer"]')
        (d / 'systemd').mkdir()
        dienst, timer = d / 'systemd' / 'praxisherz-test-kasse-worker.service', d / 'systemd' / 'praxisherz-test-kasse-worker.timer'
        timer.write_text('[Timer]\nOnCalendar=daily\nUnit=praxisherz-test-kasse-worker.service\n')
        for zeile in ('ExecStart=+-/bin/sh -c true', 'ExecStart=-+/bin/sh', 'ExecStart=@+/bin/sh', 'ExecStart=+bash -c true', 'ExecStartPre=!!/bin/true',
                      'ExecStart=/bin/true ; +/bin/sh', 'ExecStart=/bin/true \\\n ; +sh', 'ExecStart=sh -c true'):
            dienst.write_text(f'[Service]\nUser=ph-test-kasse\n{zeile}\n')
            with self.assertRaises(self.mo.Fehler, msg=zeile):
                self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        dienst.write_text('[Service]\nUser=ph-test-kasse\nExecStart=-/bin/true --x ; /bin/true\n')
        for auslöser in ('[Timer]\nOnCalendar=daily\nUnit=ssh.service\n', '[Timer]\nOnCalendar=daily\n[Service]\nExecStart=/bin/true\n'):
            timer.write_text(auslöser)
            with self.assertRaises(self.mo.Fehler, msg=auslöser):
                self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        timer.write_text('[Timer]\nOnCalendar=daily\nUnit=praxisherz-test-kasse-worker.service\n')
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})

    def zweites_modul(self, mid: str, extra: str, api: str = '2') -> None:
        d = self.t / 'mitgeliefert' / mid
        (d / 'bin').mkdir(parents=True)
        (d / 'public').mkdir()
        (d / 'public' / 'index.php').write_text('<?php echo 1;\n')
        (d / 'module.toml').write_text(f'[module]\nid = "{mid}"\nname = "{mid}"\nversion = "1.0.0"\ncore_api = "{api}"\n\n'
                                       f'[system]\nuser = "ph-{mid}"\ndata = "/var/lib/praxisherz/{mid}"\n{extra}\n'
                                       f'[web]\npath = "/{mid}"\nupstream = "unix:/run/praxisherz/{mid}/web.sock"\nprotocol = "fastcgi"\nentry = "public/index.php"\n')

    def test_austauschordner_erst_wenn_beide_einander_anmelden(self):
        self.zweites_modul('test-fax', '\n[[exchange]]\nmodule = "test-tel"\npurpose = "Faxaufträge"\n')
        self.zweites_modul('test-tel', 'disables = ["asterisk.service"]\n\n[[exchange]]\nmodule = "test-fax"\npurpose = "Faxaufträge"\n')
        calls = []
        with mock.patch.object(self.mo, '_systemctl', lambda *a: calls.append(a)):
            self.mo.dispatch({'action': 'installieren', 'id': 'test-fax'})
            ordner = self.t / 'austausch' / 'test-fax_test-tel'
            self.assertFalse(ordner.exists())
            unit = (self.t / 'units' / 'praxisherz-test-fax-php.service').read_text()
            self.assertIn(' -/var/spool/praxisherz/austausch/test-fax_test-tel', unit)
            self.assertIn('/var/spool/praxisherz/austausch/test-fax_test-tel/:', (self.t / 'etc' / 'test-fax' / 'php-fpm.conf').read_text())
            self.mo.dispatch({'action': 'installieren', 'id': 'test-tel'})
            self.assertTrue(ordner.is_dir())
            self.assertEqual(stat.S_IMODE(ordner.stat().st_mode), 0o770)
            self.assertIn(('mask', 'asterisk.service'), calls)
            # Der Partner startet neu, damit der neue Ordner in seinem Dienst beschreibbar ist.
            self.assertIn(('restart', 'praxisherz-test-fax-php.service'), calls)
            calls.clear()
            self.mo.dispatch({'action': 'entfernen', 'id': 'test-tel'})
            self.assertIn(('unmask', 'asterisk.service'), calls)
            self.assertNotIn(('start', 'asterisk.service'), calls)

    def test_abhaengigkeit_beim_installieren_und_entfernen(self):
        self.zweites_modul('test-fax', '')
        d = self.t / 'mitgeliefert' / 'test-fax'
        (d / 'module.toml').write_text((d / 'module.toml').read_text().replace('core_api = "2"\n', 'core_api = "2"\nrequires = ["test-tel"]\n'))
        self.zweites_modul('test-tel', '')
        with self.assertRaises(self.mo.Fehler) as e:
            self.mo.dispatch({'action': 'installieren', 'id': 'test-fax'})
        self.assertIn('braucht zuerst', str(e.exception))
        self.mo.dispatch({'action': 'installieren', 'id': 'test-tel'})
        self.mo.dispatch({'action': 'installieren', 'id': 'test-fax'})
        with self.assertRaises(self.mo.Fehler) as e:
            self.mo.dispatch({'action': 'entfernen', 'id': 'test-tel'})
        self.assertIn('noch gebraucht von', str(e.exception))
        self.mo.dispatch({'action': 'entfernen', 'id': 'test-fax'})
        self.mo.dispatch({'action': 'entfernen', 'id': 'test-tel'})

    def test_release_von_github(self):
        """Neuere Version als Release „test-kasse-v1.1.0“ (Ordner-Quelle statt GitHub), unsigniert zugelassen (Vorgabe)."""
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        src = self.t / 'bau' / 'modules' / 'test-kasse'
        shutil.copytree(self.bundle('1.1.0'), src)
        self.bundle('1.0.0')
        sources = {str(p.relative_to(self.t / 'bau')): p for p in (self.t / 'bau').rglob('*') if p.is_file()}
        archive, man = release.build('test-kasse', '1.1.0', 'stabil', sources, {'core_api': ['1']})
        n = release.names('test-kasse', '1.1.0')
        (self.t / 'quelle' / n['archive']).write_bytes(archive)
        (self.t / 'quelle' / n['manifest']).write_bytes(man)
        (self.t / 'quelle' / 'releases.json').write_text(json.dumps([{'part': 'test-kasse', 'version': '1.1.0', 'prerelease': False, 'notes': '', 'published': '',
                                                                      'assets': {n['archive']: n['archive'], n['manifest']: n['manifest']}}]))
        s = self.mo.check()
        self.assertEqual(s['installed'][0]['update'], {'version': '1.1.0', 'source': 'github', 'signed': False})
        self.mo.dispatch({'action': 'aktualisieren', 'id': 'test-kasse', 'version': '1.1.0'})
        self.assertEqual((self.t / 'opt' / 'test-kasse' / 'current').resolve().parent.name, '1.1.0')

    def test_anfragedatei(self):
        req = self.t / 'anfragen' / 'module.json'
        req.write_text(json.dumps({'action': 'installieren', 'id': 'test-kasse'}))
        self.mo.handle()
        self.assertFalse(req.exists())
        s = self.mo.read_status()
        self.assertTrue(s['last']['ok'], s['last'])
        self.assertIsNone(s['running'])
        req.write_text(json.dumps({'action': 'installieren', 'id': '../core'}))
        self.mo.handle()
        self.assertFalse(self.mo.read_status()['last']['ok'])
        req.write_text(json.dumps({'action': 'installieren', 'id': 'core'}))
        self.mo.handle()
        self.assertIn('ungültig', self.mo.read_status()['last']['message'])

    def test_kasse_modul_gueltig(self):
        m = manifest.check_folder(ROOT / 'modules' / 'kasse')
        self.assertEqual([x['schema'] for x in m['starters']], ['praxisherz-kasse'])
        self.assertEqual(m['web']['path'], '/kasse')
        self.assertIn('kassieren', [r['id'] for r in m['rights']])
        self.assertEqual((ROOT / 'modules' / 'kasse' / 'VERSION').read_text().strip(), m['module']['version'])

    def test_uploads_nur_wenn_das_modul_sie_anfordert(self):
        tz = manifest.check_folder(ROOT / 'modules' / 'terminzettel')
        self.assertFalse(tz['web']['uploads'])
        tz['web']['uploads'] = True
        self.assertIn('php_admin_flag[file_uploads] = on', self.mo.fpm_conf(tz))
        su = manifest.check_folder(ROOT / 'modules' / 'kasse')
        self.assertFalse(su['web']['uploads'])
        self.assertIn('php_admin_flag[file_uploads] = off', self.mo.fpm_conf(su))
        self.assertIn('php_admin_value[opcache.revalidate_path] = 1', self.mo.fpm_conf(su))
        # Device Flow: das Modul liest nur seine eigene Zugangsdatei, nie die der anderen
        self.assertIn(':/etc/praxisherz/verbindungen/zugang/kasse.json:', self.mo.fpm_conf(su))
        self.assertNotIn('/etc/praxisherz/verbindungen/zugang/:', self.mo.fpm_conf(su))


if __name__ == '__main__':
    unittest.main()
