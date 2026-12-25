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
import time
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
                       'r, _ = manifest.installiertes_verzeichnis(%r, %r)\nopen(%r, "w").write(json.dumps(r))\n'
                       % (str(ROOT / 'core' / 'lib'), str(self.t / 'opt'), str(self.t / 'modules.json'), str(self.t / 'modules.json')))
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

    def test_beispielmodul_wird_nicht_angeboten(self):
        # Das Beispielmodul ist nur Testvorlage; frühere Module (unterschrift, sumup, fax) haben keine Releases mehr.
        self.assertEqual(self.mo.EXCLUDED, frozenset({'beispiel'}))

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
        # Danach klappt 1.3.0: Aufbewahrt bleibt die Version, die vorher lief – nicht nur die gescheiterte.
        (self.data() / 'FEHLER-health').unlink(missing_ok=True)
        self.bundle('1.3.0')
        self.mo.dispatch({'action': 'aktualisieren', 'id': 'test-kasse'})
        self.assertLessEqual({'1.1.0', '1.3.0'}, set(self.mo.local_releases('test-kasse')))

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
        self.assertEqual(namen, ['0.1.0-beta.11'])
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
        with mock.patch.object(self.mo.dateien.shutil, 'copyfileobj', side_effect=OSError(28, 'voll')):
            with self.assertRaises(OSError):
                self.mo.snapshot('test-kasse', '1.0.0')
        self.assertEqual(list(snaps.iterdir()), [])

    def test_schnappschuss_in_zwei_durchgaengen(self):
        """Große Dateien vorab, Datenbanken und Geändertes erst nach dem Anhalten: nichts zwischen Kopie und Anhalten geht verloren."""
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        d = self.data()
        (d / 'pdf').mkdir()
        for n in ('a.pdf', 'b.pdf', 'weg.pdf'):
            (d / 'pdf' / n).write_text('alt')
            os.utime(d / 'pdf' / n, (1000, 1000))
        (d / 'kasse.sqlite').write_text('alt')
        os.utime(d / 'kasse.sqlite', (1000, 1000))
        gesehen = []

        def anhalten():
            snap = next((self.t / 'state' / 'schnappschuesse' / 'test-kasse').iterdir())
            gesehen.append((snap / 'pdf' / 'a.pdf').is_file() and not (snap / 'kasse.sqlite').exists())
            (d / 'kasse.sqlite').write_text('spät')
            (d / 'pdf' / 'b.pdf').write_text('neu')
            (d / 'pdf' / 'c.pdf').write_text('dazu')
            (d / 'pdf' / 'weg.pdf').unlink()

        snap = self.mo.snapshot('test-kasse', '1.0.0', anhalten)
        self.assertEqual(gesehen, [True])
        self.assertEqual((snap / 'kasse.sqlite').read_text(), 'spät')
        self.assertEqual({p.name: p.read_text() for p in (snap / 'pdf').iterdir()}, {'a.pdf': 'alt', 'b.pdf': 'neu', 'c.pdf': 'dazu'})
        self.assertEqual((snap / 'pdf' / 'a.pdf').stat().st_mtime, 1000)

    def test_neu_ladbares_fehlt_im_schnappschuss_und_bleibt_beim_rueckweg(self):
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        d = self.data()
        for rel in ('piper/stimme', 'unter/modelle/m', 'unter/daten', 'studien/7/1.jpg'):
            (d / rel).parent.mkdir(parents=True, exist_ok=True)
            (d / rel).write_text('alt')
        with mock.patch.dict(self.mo.NEU_LADBAR, {'test-kasse': ('piper', 'unter/modelle')}), \
                mock.patch.dict(self.mo.UNVERAENDERLICH, {'test-kasse': self.mo.UNVERAENDERLICH['sono']}):
            snap = self.mo.snapshot('test-kasse', '1.0.0')
            self.assertFalse((snap / 'piper').exists() or (snap / 'unter/modelle').exists())
            self.assertEqual((snap / 'studien/7/1.jpg').stat().st_ino, (d / 'studien/7/1.jpg').stat().st_ino)
            (d / 'unter/daten').write_text('neu')
            (d / 'piper/stimme').write_text('geladen')
            (d / 'studien/7/1.jpg').unlink()
            self.mo.restore('test-kasse', snap)
        self.assertEqual([(d / r).read_text() for r in ('piper/stimme', 'unter/modelle/m', 'unter/daten', 'studien/7/1.jpg')], ['geladen', 'alt', 'alt', 'alt'])
        # Schnappschuss einer älteren Fassung (mit allem darin) bleibt einspielbar.
        with mock.patch.dict(self.mo.NEU_LADBAR, {'test-kasse': ('unter',)}):
            shutil.copytree(d, snap.parent / '0.9.0-5')
            self.mo.restore('test-kasse', snap.parent / '0.9.0-5')
        self.assertEqual((d / 'unter/daten').read_text(), 'alt')

    def test_rueckweg_bei_voller_platte_laesst_die_daten_stehen(self):
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        (self.data() / 'kasse.sqlite').write_text('alt')
        snap = self.mo.snapshot('test-kasse', '1.0.0')
        (self.data() / 'kasse.sqlite').write_text('jetzt')
        fremd = mock.patch.object(self.mo, '_ein_datentraeger', return_value=False)        # Schnappschuss auf anderem Datenträger: kopieren
        fremd.start()
        self.addCleanup(fremd.stop)
        with mock.patch.object(self.mo.dateien.shutil, 'copyfileobj', side_effect=OSError(28, 'voll')), self.assertRaises(OSError):
            self.mo.restore('test-kasse', snap)
        with mock.patch.object(self.mo.dateien, 'frei', return_value=10), self.assertRaisesRegex(self.mo.Fehler, 'zu wenig Platz'):
            self.mo.restore('test-kasse', snap)
        self.assertEqual((self.data() / 'kasse.sqlite').read_text(), 'jetzt')
        self.assertFalse((self.t / 'daten' / 'test-kasse.zurueck').exists())
        # Abgebrochen genau zwischen den beiden Umbenennungen: der alte Ordner ist die einzige Fassung und geht nicht verloren.
        os.rename(self.data(), self.t / 'daten' / 'test-kasse.vorher')
        with mock.patch.object(self.mo.dateien, 'frei', return_value=10), self.assertRaises(self.mo.Fehler):
            self.mo.restore('test-kasse', snap)
        self.assertEqual((self.data() / 'kasse.sqlite').read_text(), 'jetzt')

    def test_ruecksprung_braucht_keinen_platz(self):
        """Reicht der Platz gerade für den Schnappschuss, kommen die Daten nach einem gescheiterten Haken trotzdem zurück."""
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        (self.data() / 'kasse.sqlite').write_text('alt')
        echt = self.mo.snapshot

        def snapshot(*a):
            snap = echt(*a)
            (self.data() / 'kasse.sqlite').write_text('umgestellt')
            frei = mock.patch.object(self.mo.dateien, 'frei', return_value=10)
            frei.start()
            self.addCleanup(frei.stop)
            return snap

        self.bundle('1.1.0')
        with mock.patch.object(self.mo, 'snapshot', snapshot), mock.patch.object(self.mo, 'healthy', return_value=False), \
                self.assertRaisesRegex(self.mo.Fehler, 'Zurück auf 1.0.0.$'):
            self.mo.dispatch({'action': 'aktualisieren', 'id': 'test-kasse'})
        self.assertEqual((self.data() / 'kasse.sqlite').read_text(), 'alt')

    def test_daten_nicht_zurueckgeholt_steht_in_der_meldung(self):
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        self.bundle('1.1.0')
        with mock.patch.object(self.mo, 'healthy', return_value=False), mock.patch.object(self.mo, 'restore', side_effect=OSError(5, 'x')), \
                self.assertRaisesRegex(self.mo.Fehler, 'Zurück auf 1.0.0. Achtung: Die Daten .* ließen sich nicht zurückholen') as e:
            self.mo.dispatch({'action': 'aktualisieren', 'id': 'test-kasse'})
        self.assertLess(len(str(e.exception)), 400)

    def test_umzug_gescheitert_laesst_die_daten_stehen(self):
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        (self.data() / 'kasse.sqlite').write_text('alt')
        snap = self.mo.snapshot('test-kasse', '1.0.0')
        (self.data() / 'kasse.sqlite').write_text('jetzt')
        echt = os.rename
        with mock.patch.object(self.mo.os, 'rename', lambda q, z: (_ for _ in ()).throw(OSError(5, 'x')) if q == snap else echt(q, z)), self.assertRaises(OSError):
            self.mo.restore('test-kasse', snap)
        self.assertEqual((self.data() / 'kasse.sqlite').read_text(), 'jetzt')
        self.assertTrue((snap / 'kasse.sqlite').is_file())

    def test_update_ohne_platz_bricht_vor_dem_anhalten_ab(self):
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        self.bundle('1.1.0')
        with mock.patch.object(self.mo.dateien, 'frei', return_value=10), mock.patch.object(self.mo, 'stop') as stop, \
                self.assertRaisesRegex(self.mo.Fehler, 'zu wenig Platz.*läuft unverändert weiter'):
            self.mo.dispatch({'action': 'aktualisieren', 'id': 'test-kasse'})
        stop.assert_not_called()
        self.assertEqual((self.t / 'opt' / 'test-kasse' / 'current').resolve().parent.name, '1.0.0')

    def test_alte_schnappschuesse_nach_frist(self):
        ordner = self.t / 'state' / 'schnappschuesse' / 'test-kasse'
        tag = 86400 * 10 ** 9
        for alter in (40, 30, 3):
            (ordner / f'1.0.{alter}-{time.time_ns() - alter * tag}').mkdir(parents=True)
        self.mo.aufraeumen()
        self.assertEqual([p.name.split('-')[0] for p in ordner.iterdir()], ['1.0.3'])
        shutil.rmtree(ordner)
        (ordner / f'1.0.40-{time.time_ns() - 40 * tag}').mkdir(parents=True)
        self.mo.aufraeumen()
        self.assertEqual(len(list(ordner.iterdir())), 1, 'der neueste Schnappschuss bleibt immer')

    def nachts(self, tage, sicherung, ziel='x', backup=True):
        """Nächtlicher Schritt „tage“ nach heute; liefert die Namen der übrigen Kopien."""
        import praxisherz.sicherung as s
        m = {'test-kasse': {'module': {}, **({'backup': {'paths': ['/x']}} if backup else {})}}
        jetzt = time.time() + tage * 86400
        with mock.patch.object(s, 'settings', return_value={'ziel': ziel} if ziel else {}), mock.patch.object(s, 'read_status', return_value={'letzte_sicherung': sicherung}), \
                mock.patch.object(self.mo, 'installed', return_value=m), mock.patch.object(self.mo.time, 'time', return_value=jetzt):
            self.mo.aufraeumen()
        return [p.name for p in (self.t / 'state' / 'schnappschuesse' / 'test-kasse').iterdir()]

    def test_kopie_nach_gelungenem_update_und_sicherung_entbehrlich(self):
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        (self.data() / 'kasse.sqlite').write_text('daten')
        self.bundle('1.1.0')
        self.mo.dispatch({'action': 'aktualisieren', 'id': 'test-kasse'})
        zeit = self.mo.read_status()['gelungen']['test-kasse']['zeit']
        gut = {'ok': True, 'zeit': zeit + 86400, 'dauer': 60, 'hinweise': ['anderes: Schnappschuss-Haken fehlgeschlagen']}
        for fall, tage, sicherung, mehr in (
                ('zu früh', 2.9, gut, {}), ('keine Sicherung eingerichtet', 30, gut, {'ziel': ''}), ('nie gesichert', 30, None, {}),
                ('gescheitert', 30, {**gut, 'ok': False}, {}), ('älter als das Update', 30, {**gut, 'zeit': zeit - 5}, {}),
                ('schon vor dem Update begonnen', 30, {**gut, 'zeit': zeit + 30}, {}),
                ('Hinweis zu diesem Modul', 30, {**gut, 'hinweise': ['test-kasse: Von „x“ gelang keine Kopie']}, {}),
                ('Modul ohne Sicherung', 30, gut, {'backup': False})):
            with self.subTest(fall):
                self.assertEqual(len(self.nachts(tage, sicherung, **mehr)), 1, fall)
        self.assertEqual(self.nachts(3.1, gut), [])
        self.assertEqual((self.data() / 'kasse.sqlite').read_text(), 'daten', 'die Daten selbst bleiben')

    def test_kopie_eines_gescheiterten_updates_bleibt(self):
        """Ließen sich die Daten nicht zurückholen, ist die Kopie der einzige Stand von vorher."""
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        (self.data() / 'kasse.sqlite').write_text('daten')
        self.bundle('1.1.0')
        (self.data() / 'FEHLER-health').write_text('')
        with mock.patch.object(self.mo, 'restore', side_effect=OSError('geht nicht')), self.assertRaises(self.mo.Fehler):
            self.mo.dispatch({'action': 'aktualisieren', 'id': 'test-kasse'})
        gut = {'ok': True, 'zeit': int(time.time()) + 86400, 'dauer': 60, 'hinweise': []}
        self.assertEqual(len(self.nachts(30, gut)), 1)

    def test_dokumente_nur_verlinkt(self):
        """PDFs in Dokumente kosten in der Kopie keinen Platz; tritt später eine neue Datei an ihre Stelle, behält die Kopie die alte."""
        daten = self.t / 'daten' / 'dokumente'
        (daten / 'dateien').mkdir(parents=True)
        name = '20260102-030405-0123456789ab.pdf'
        pdf = daten / 'dateien' / name
        pdf.write_bytes(b'%PDF- alt')
        (daten / 'dateien' / (name + '.neu')).write_bytes(b'halb')
        (daten / 'dokumente.sqlite').write_bytes(b'db')
        os.utime(pdf, (time.time() - 60,) * 2)
        snap = self.mo.snapshot('dokumente', '1.0.0')
        self.assertEqual((snap / 'dateien' / name).stat().st_ino, pdf.stat().st_ino)
        for f in ('dokumente.sqlite', f'dateien/{name}.neu'):
            self.assertNotEqual((snap / f).stat().st_ino, (daten / f).stat().st_ino, f)
        (daten / 'neu.pdf').write_bytes(b'%PDF- gedreht')
        os.replace(daten / 'neu.pdf', pdf)
        self.mo.restore('dokumente', snap)
        self.assertEqual(pdf.read_bytes(), b'%PDF- alt')

    def test_dokumente_aendert_pdfs_nie_an_ort_und_stelle(self):
        """Voraussetzung für die Verlinkung. Schlägt das an: Schreibstelle auf „.neu“ und rename umstellen, nicht den Test."""
        src = ROOT / 'modules' / 'dokumente' / 'src'
        teile = {p.name: p.read_text(encoding='utf-8') for p in [*src.glob('*.php'), ROOT / 'modules/dokumente/public/index.php']}
        for n, text in teile.items():
            self.assertNotRegex(text, r"(?:file_put_contents|fopen|touch|chmod)\(\s*Dokumente::pfad\(", n)
            self.assertNotRegex(text, r'copy\([^;]*,\s*Dokumente::pfad\(', n)
            if n != 'Dokumente.php':
                self.assertNotIn("ordner('dateien')", text, n)
        self.assertIn("file_put_contents($ziel . '.neu', $pdf)", teile['Dokumente.php'])
        self.assertIn("rename($ziel . '.neu', $ziel)", teile['Dokumente.php'])
        self.assertRegex(teile['Verarbeitung.php'], r'function ersetzen\(string \$pdf, string \$neu\): bool \{[^}]*return rename\(\$neu, \$pdf\);')
        self.assertNotRegex(teile['Verarbeitung.php'], r'(?:file_put_contents|fopen|touch|chmod)\(\$pdf\b')
        self.assertNotRegex(teile['Verarbeitung.php'], r'copy\([^;]*,\s*\$pdf\)|--replace-input')

    @unittest.skipUnless(os.geteuid() == 0, 'braucht root')
    def test_kopie_folgt_nie_einem_ausgetauschten_ordner(self):
        """Ein Modul tauscht einen Verweis gegen einen echten Ordner (und umgekehrt): Besitz und Inhalt fremder Dateien bleiben unberührt."""
        from praxisherz import dateien
        fremd = self.t / 'fremd'
        fremd.mkdir()
        (fremd / 'shadow').write_text('geheim')
        q, z = self.t / 'q', self.t / 'z'
        (q / 'a').mkdir(parents=True)
        (q / 'a' / 'shadow').write_text('eigen')
        for p in (q, q / 'a', q / 'a' / 'shadow'):
            os.chown(p, 65534, 65534)
        os.symlink(fremd, q / 'b')
        z.mkdir()
        os.symlink(fremd, z / 'a')              # an der Stelle liegt in der Kopie schon ein Verweis
        dateien.kopieren(q, z)
        self.assertEqual((z / 'a' / 'shadow').read_text(), 'eigen')
        self.assertTrue((z / 'b').is_symlink())
        dateien.besitz_setzen(z, 1234, 1234)
        self.assertEqual(((z / 'a' / 'shadow').stat().st_uid, (z / 'b').lstat().st_uid, z.stat().st_uid), (1234, 1234, 1234))
        self.assertEqual(((fremd / 'shadow').stat().st_uid, (fremd / 'shadow').read_text(), fremd.stat().st_uid), (0, 'geheim', 0))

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
        with mock.patch.object(prog.mo, 'check', return_value={}), mock.patch.object(prog.mo, 'auto_update') as auto_update, \
                mock.patch.object(prog.mo, 'basis_abwarten', return_value=True) as warten:
            self.assertEqual(prog.main(['pruefen']), 0)
            auto_update.assert_not_called()
            self.assertEqual(prog.main(['automatisch']), 0)
            auto_update.assert_called_once()
            self.assertEqual(prog.main(['pruefen', '--sofort']), 0)
            self.assertEqual(auto_update.call_count, 2)
            warten.return_value = False
            self.assertEqual(prog.main(['automatisch']), 0)
            self.assertEqual(auto_update.call_count, 2, 'Basis noch nicht fertig: Module bleiben')

    def fremdes_modul(self, core_api: str) -> Path:
        """Zweites eingespieltes Modul mit einer Schnittstelle, die diese Basis nicht kennt (wie nach einem Rücksprung der Basis)."""
        d = self.t / 'opt' / 'zukunft' / 'releases' / '2.0.0' / 'zukunft'
        d.mkdir(parents=True)
        (d / 'module.toml').write_text(f'[module]\nid = "zukunft"\nname = "Zukunft"\nversion = "2.0.0"\ncore_api = "{core_api}"\n\n[system]\nuser = "ph-zukunft"\n'
                                       'data = "/var/lib/praxisherz/zukunft"\n\n[web]\npath = "/zukunft"\nunbekannt = true\n')
        (self.t / 'opt/zukunft/current').symlink_to('releases/2.0.0/zukunft')
        return d

    def test_modul_mit_zu_neuer_schnittstelle(self):
        self.fremdes_modul('999')
        eintrag = {'module': {'id': 'zukunft', 'name': 'Zukunft', 'version': '2.0.0', 'core_api': '999'},
                   'web': {'path': '/zukunft'}, 'starters': [], 'printers': [], 'firewall': []}
        (self.t / 'modules.json').write_text(json.dumps({'modules': [eintrag]}))
        shutil.copytree(self.t / 'mitgeliefert/test-kasse', self.t / 'mitgeliefert/zukunft')      # die Basis brächte eine ältere Fassung mit
        toml = self.t / 'mitgeliefert/zukunft/module.toml'
        toml.write_text(module_toml('1.0.0').replace('test-kasse', 'zukunft').replace('/testkasse', '/zukunft'))
        # Es hält andere Module nicht auf und behält seinen Eintrag im Verzeichnis
        self.assertIn('installiert', self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'}))
        self.assertEqual([m['module']['id'] for m in json.loads((self.t / 'modules.json').read_text())['modules']], ['zukunft', 'test-kasse'])
        # und wird weder als verfügbar angeboten noch durch die ältere Fassung ersetzt
        s = self.mo.check()
        self.assertEqual(s['available'], [])
        self.assertEqual(s['zu_neu'], [{'id': 'zukunft', 'name': 'Zukunft', 'version': '2.0.0'}])
        with self.assertRaisesRegex(self.mo.Fehler, 'braucht eine neuere Basis'):
            self.mo.dispatch({'action': 'installieren', 'id': 'zukunft'})
        self.assertTrue((self.t / 'opt/zukunft/current/module.toml').is_file())

    def test_meldung_bei_zu_neuer_schnittstelle(self):
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})
        with self.assertRaisesRegex(self.mo.Fehler, r'^Zukunft 2\.0\.0 braucht zuerst die neue Basis'):
            self.mo.validate(self.fremdes_modul('999'), 'zukunft')

    def test_warten_auf_das_update_der_basis(self):
        """Module gehen erst auf den neuen Stand, wenn der Updater die neue Basis geprüft hat – und gar nicht, wenn sie zurückgesprungen ist."""
        import fcntl
        up = self.mo.update
        kern = self.t / 'kern'
        (kern / 'current').mkdir(parents=True)
        version = (ROOT / 'core/VERSION').read_text()
        (kern / 'current/VERSION').write_text(version)
        with mock.patch.object(up, 'CORE', kern):
            self.assertTrue(self.mo.basis_abwarten(0, 0))
            up.set_status(state='running')
            self.assertFalse(self.mo.basis_abwarten(0, 0), 'Updater arbeitet noch')
            up.set_status(state='done')
            with open(up.STATE / '.sperre', 'w') as lock:
                fcntl.flock(lock, fcntl.LOCK_EX)
                self.assertFalse(self.mo.basis_abwarten(0, 0), 'Sperre des Updaters')
            self.assertTrue(self.mo.basis_abwarten(0, 0))
            (kern / 'current/VERSION').write_text('0.0.1\n')
            self.assertFalse(self.mo.basis_abwarten(0, 0), 'zurückgesprungen')
        install = (ROOT / 'installer/install.sh').read_text(encoding='utf-8')
        teil = install[install.index('if [ -n "$update" ] && [ -z "$nosystemd" ]; then'):]
        teil = teil[:teil.index('\nelse\n')]
        self.assertIn('systemctl start --no-block praxisherz-module-auto.service', teil)
        self.assertNotIn('--sofort', teil)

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
        self.assertEqual([x['aktion'] for x in m['starters']], ['kasse'])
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
