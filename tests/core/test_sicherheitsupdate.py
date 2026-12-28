"""Sicherheitsupdates: Kennzeichnung aus den Release-Notizen im unterschriebenen Manifest, Zählen über übersprungene Versionen, Einspielen von selbst.

Quelle „ordner:“, eigene Testschlüssel, nachgebauter Installer (tests/core/test_update.py); es wird nichts am System geändert.
"""
import fcntl
import importlib
import json
import re
import shutil
import subprocess
import sys
import time
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
sys.path[:0] = [str(ROOT / 'core' / 'lib'), str(ROOT / 'tests' / 'core')]
import test_module  # noqa: E402
import test_update  # noqa: E402
from praxisherz import release  # noqa: E402

NOTIZEN = '''# Basis – Release-Notizen

## 0.6.0

- **Neu:** etwas

## 0.5.0

- **Sicherheitsupdate:** Der Zugriff auf `Dateien` wird
  strenger geprüft.
- **Von Hand:** Bitte einmal install.sh ausführen.

## 0.4.0

- **Sicherheitsupdate:** Anmeldung besser geschützt.
- Text mit „Sicherheitsupdate:“ mitten im Satz zählt nicht.
'''


class Kennzeichnung(unittest.TestCase):
    def test_notizen(self):
        k = release.kennzeichen(NOTIZEN)
        self.assertEqual(k, {'sicherheit': [{'version': '0.5.0', 'text': 'Der Zugriff auf Dateien wird strenger geprüft.'},
                                            {'version': '0.4.0', 'text': 'Anmeldung besser geschützt.'}],
                             'von_hand': ['0.5.0']})
        self.assertEqual([z['version'] for z in release.offen(k, '0.3.0', '0.6.0')['sicherheit']], ['0.5.0', '0.4.0'])
        self.assertEqual(release.offen(k, '0.4.0', '0.6.0')['von_hand'], True)
        self.assertEqual(release.offen(k, '0.5.0', '0.6.0'), {'sicherheit': [], 'von_hand': False})
        self.assertEqual(release.offen(k, '0.3.0', '0.4.0')['von_hand'], False)

    def test_manifest_streng(self):
        self.assertEqual(release.sicherheit({}), {'sicherheit': [], 'von_hand': []})
        roh = {'sicherheit': [{'version': 'x'}, 'y', {'version': '1.0.0', 'text': '<b>gut</b>\n'}], 'von_hand': ['1.0.0', 5]}
        self.assertEqual(release.sicherheit(roh), {'sicherheit': [{'version': '1.0.0', 'text': 'b gut /b'}], 'von_hand': ['1.0.0']})

    def test_echte_notizen_lesbar(self):
        for f in (ROOT / 'docs' / 'RELEASE.md', *ROOT.glob('modules/*/RELEASE.md')):
            for z in release.kennzeichen(f.read_text(encoding='utf-8'))['sicherheit']:
                self.assertTrue(z['text'], f'{f}: {z["version"]} ohne Text')

    def test_release_bauen_nimmt_kennzeichnung(self):
        self.assertIn("release.kennzeichen(notizen.read_text", (ROOT / 'scripts' / 'release-bauen').read_text(encoding='utf-8'))


class Basis(test_update.Umgebung):
    def setUp(self):
        super().setUp()
        for name, wert in (('ANKUENDIGUNG', 0), ('ANSTOSS', 'true')):
            p = mock.patch.object(self.up, name, wert)
            p.start()
            self.addCleanup(p.stop)
        from praxisherz import aufraeumen, module
        self.laeuft = ''                                         # nachgestellt: laufender Dienst der Sicherung
        for ziel, name, wert in ((aufraeumen, '_systemctl_aktiv', lambda namen: self.laeuft), (aufraeumen, '_restic', lambda: False), (module, 'STATE', self.t / 'module'),
                                 (self.up, 'INSTALLER', self.t / 'installer.pid')):
            p = mock.patch.object(ziel, name, wert)
            p.start()
            self.addCleanup(p.stop)
        self.mails = []
        p = mock.patch('praxisherz.meldung.senden', lambda betreff, text, mail=None: self.mails.append((betreff, text)) or True)
        p.start()
        self.addCleanup(p.stop)

    def raus(self, version, sicher=(), hand=(), **kw):
        echt = release.build

        def bauen(part, v, channel, sources, extra):
            return echt(part, v, channel, sources, {**extra, 'sicherheit': [{'version': s, 'text': 'Besser geschützt.'} for s in sicher], 'von_hand': list(hand)})
        with mock.patch.object(release, 'build', bauen):
            self.publish(version, **kw)

    def test_uebersprungene_zaehlen_und_von_selbst(self):
        self.raus('0.4.0', ['0.4.0'])
        self.raus('0.5.0', ['0.4.0'])
        self.up.pruefen()
        s = self.status()['sicherheit']
        self.assertEqual((s['version'], s['signed'], [z['version'] for z in s['liste']]), ('0.5.0', True, ['0.4.0']))
        self.assertEqual(self.mails, [])                         # Praxisherz spielt es gleich selbst ein
        self.assertEqual(self.up.automatisch(), 'ok')
        self.assertEqual(self.current(), '0.5.0')
        self.assertIsNone(self.status()['sicherheit'])
        self.assertEqual([b for b, _ in self.mails], ['Sicherheitsupdate eingespielt'])
        self.assertEqual(self.up.automatisch(), '')

    def test_nur_gekennzeichnete(self):
        self.raus('0.4.0')
        self.up.pruefen()
        self.assertEqual((self.up.faellig(), self.up.automatisch(), self.current()), (None, '', '0.3.0'))

    def test_unsigniert_nur_melden(self):
        self.raus('0.4.0', ['0.4.0'], signed=False)
        self.up.pruefen()
        self.up.pruefen()
        self.assertEqual(self.status()['sicherheit']['signed'], False)
        self.assertEqual((self.up.automatisch(), self.current()), ('', '0.3.0'))
        self.assertEqual(len(self.mails), 1)
        self.assertIn('nicht signiert', self.mails[0][1])

    def test_falsche_signatur_zaehlt_nie(self):
        self.raus('0.4.0', ['0.4.0'], key='fremd.pem')
        self.up.pruefen()
        self.assertIsNone(self.status()['sicherheit'])
        self.assertEqual((self.up.automatisch(), self.current()), ('', '0.3.0'))

    def test_signatur_verschwindet_nach_der_pruefung(self):
        self.raus('0.4.0', ['0.4.0'])
        self.up.check()
        f = self.t / 'quelle' / 'releases.json'
        liste = json.loads(f.read_text())
        liste[0]['assets'] = {k: v for k, v in liste[0]['assets'].items() if not k.endswith('.sig')}
        f.write_text(json.dumps(liste))
        self.assertEqual((self.up.automatisch(), self.current()), ('abgebrochen', '0.3.0'))

    def test_kanal(self):
        self.raus('0.4.0-beta.1', ['0.4.0-beta.1'], prerelease=True)
        self.up.pruefen()
        self.assertIsNone(self.status()['sicherheit'])

    def test_von_hand_nie_von_selbst(self):
        self.raus('0.4.0', ['0.4.0'], ['0.4.0'])
        self.up.pruefen()
        self.assertEqual((self.up.automatisch(), self.current()), ('', '0.3.0'))
        self.assertIn('von Hand', self.mails[0][1])

    def test_schalter_bleibt_beim_kanalwechsel(self):
        self.up._dispatch({'action': 'sicherheit', 'an': False})
        self.up._dispatch({'action': 'kanal', 'kanal': 'stabil', 'signatur': 'pflicht'})
        self.assertFalse(self.up.sicherheit_auto())
        self.assertEqual(self.up.signature_mode(), 'pflicht')
        self.raus('0.4.0', ['0.4.0'])
        self.up.pruefen()
        self.assertEqual((self.up.automatisch(), len(self.mails)), ('', 1))
        self.up._dispatch({'action': 'sicherheit', 'an': True})
        self.assertEqual(self.up.automatisch(), 'ok')

    def test_ruecksprung_nie_noch_einmal(self):
        self.raus('0.4.0', ['0.4.0'], extra={'KAPUTT': 'x'})
        self.up.pruefen()
        self.assertEqual((self.up.automatisch(), self.current(), self.data()), ('zurueck', '0.3.0', 'daten 0.3.0'))
        self.assertEqual((self.up.automatisch(), self.up.faellig()), ('', None))
        self.assertEqual([b for b, _ in self.mails], ['Sicherheitsupdate nicht eingespielt'])
        self.up.pruefen()
        self.assertEqual(len(self.mails), 1)

    def test_abbruch_hoechstens_dreimal(self):
        self.raus('0.4.0', ['0.4.0'], tamper='archive')
        self.up.pruefen()
        self.assertEqual([self.up.automatisch() for _ in range(4)], ['abgebrochen'] * 3 + [''])
        self.assertEqual(len(self.mails), 1)

    def test_beschaeftigt_wartet_und_meldet_nach_stunden(self):
        self.raus('0.4.0', ['0.4.0'])
        with mock.patch.object(self.up, 'busy_modules', lambda: ['kasse']):
            for _ in range(5):
                self.up.pruefen()
                self.assertEqual(self.up.automatisch(), 'beschaeftigt')
            self.assertEqual(self.mails, [])
            self.up._automatik_merken(seit=int(time.time()) - 7 * 3600)
            self.up.pruefen()
            self.up.pruefen()
        self.assertEqual([b for b, _ in self.mails], ['Sicherheitsupdate wartet'])
        self.assertEqual(self.up.automatisch(), 'ok')

    def test_mails_ohne_einzelheiten(self):
        self.raus('0.4.0', ['0.4.0'], signed=False)
        self.up.pruefen()
        self.assertNotIn('Besser geschützt', self.mails[0][1])

    def test_ankuendigung_wird_abgebrochen(self):
        gesehen = []

        def weiter():
            gesehen.append(self.status().get('ankuendigung'))
            return len(gesehen) < 2
        with mock.patch.object(self.up.time, 'sleep', lambda s: None):
            self.assertFalse(self.up.ankuendigen(60, weiter))
        self.assertGreater(gesehen[0]['um'], time.time())
        self.assertIsNone(self.status()['ankuendigung'])

    def test_rueckkehr_von_hand_bleibt(self):
        self.raus('0.4.0', ['0.4.0'])
        self.up.pruefen()
        self.assertEqual(self.up.automatisch(), 'ok')
        self.up._dispatch({'action': 'zurueck', 'version': '0.3.0'})
        self.assertEqual(self.current(), '0.3.0')
        self.up.pruefen()
        self.assertEqual((self.up.automatisch(), self.current()), ('', '0.3.0'))
        self.assertIn('zurückgewechselt', self.mails[-1][1])      # nur noch gemeldet, einmal
        self.up.pruefen()
        self.assertEqual(len(self.mails), 2)
        self.raus('0.5.0', ['0.4.0'])                             # die nächste Version kommt wieder von selbst
        self.up.pruefen()
        self.assertEqual((self.up.automatisch(), self.current()), ('ok', '0.5.0'))

    def test_von_hand_eingespielt_und_zurueck_bleibt(self):
        self.raus('0.5.0', ['0.4.0'])
        self.up._dispatch({'action': 'installieren', 'version': '0.5.0'})
        self.up._dispatch({'action': 'zurueck', 'version': '0.3.0'})
        self.raus('0.4.0', ['0.4.0'])                             # auch keine ältere als die verlassene
        self.up.pruefen()
        self.assertEqual((self.current(), self.up.automatisch()), ('0.3.0', ''))

    def test_neuere_version_verdeckt_nichts(self):
        self.raus('0.4.0', ['0.4.0'])
        self.raus('0.5.0', signed=False)                          # unsigniert, ohne Kennzeichen
        self.raus('0.6.0', ['0.4.0', '0.6.0'], key='fremd.pem')   # falsch signiert
        self.up.pruefen()
        s = self.status()['sicherheit']
        self.assertEqual((s['version'], s['signed'], [z['version'] for z in s['liste']]), ('0.4.0', True, ['0.4.0']))
        self.assertEqual((self.up.automatisch(), self.current()), ('ok', '0.4.0'))
        self.up.pruefen()
        self.assertIsNone(self.status()['sicherheit'])

    def test_neueres_unsigniertes_wird_nach_dem_signierten_gemeldet(self):
        self.raus('0.4.0', ['0.4.0'])
        self.raus('0.5.0', ['0.4.0', '0.5.0'], signed=False)
        self.up.pruefen()
        self.assertEqual([z['version'] for z in self.status()['sicherheit']['liste']], ['0.5.0', '0.4.0'])
        self.assertEqual((self.up.automatisch(), self.current()), ('ok', '0.4.0'))
        self.up.pruefen()
        s = self.status()['sicherheit']
        self.assertEqual((s['version'], s['signed'], self.up.faellig()), ('0.5.0', False, None))
        self.assertEqual(self.mails[-1][0], 'Sicherheitsupdate wartet')

    def test_viele_unsignierte_davor(self):
        self.raus('0.4.0', ['0.4.0'])
        for n in range(1, 13):
            self.raus(f'0.5.{n}', signed=False)
        self.up.check()
        self.assertEqual((self.status()['sicherheit'] or {}).get('version'), '0.4.0')
        geladen = []
        with mock.patch.object(self.up.Folder, 'fetch', lambda q, url, limit: geladen.append(url)):
            self.up.check()
        self.assertEqual((geladen, self.status()['sicherheit']['version']), ([], '0.4.0'))      # jedes Manifest nur einmal

    def test_manifest_nicht_lesbar_meldung_bleibt(self):
        self.raus('0.4.0', ['0.4.0'])
        self.up.check()
        (self.t / 'state' / 'kennzeichen.json').unlink()
        with mock.patch.object(self.up.Folder, 'fetch', mock.Mock(side_effect=OSError('weg'))):
            self.up.check()
        self.assertEqual(self.status()['sicherheit']['version'], '0.4.0')

    def test_je_kennzeichen_eine_mail(self):
        self.raus('0.4.0', ['0.4.0'], signed=False)
        self.up.pruefen()
        seit = self.up._automatik()['seit']
        for v in ('0.5.0', '0.6.0'):
            self.raus(v, ['0.4.0'], signed=False)
            self.up.pruefen()
        self.assertEqual((len(self.mails), self.up._automatik()['seit']), (1, seit))
        self.raus('0.7.0', ['0.4.0', '0.7.0'], signed=False)
        self.up.pruefen()
        self.assertEqual(len(self.mails), 2)

    def test_nie_neben_der_sicherung(self):
        self.raus('0.4.0', ['0.4.0'])
        self.up.pruefen()
        self.laeuft = 'praxisherz-sicherung.service'
        with mock.patch.object(self.up, 'ankuendigen', side_effect=AssertionError('nicht ankündigen')):
            self.assertEqual(self.up.automatisch(), 'beschaeftigt')
        self.laeuft = ''

        def ankuendigen(sekunden, weiter):                        # die Sicherung beginnt während der Ankündigung
            self.laeuft = 'praxisherz-sicherung-anwenden.service'
            return True
        with mock.patch.object(self.up, 'ankuendigen', ankuendigen):
            self.assertEqual((self.up.automatisch(), self.current()), ('beschaeftigt', '0.3.0'))
        self.assertEqual(self.up._automatik()['versuche'], 0)
        self.laeuft = ''
        self.assertEqual(self.up.automatisch(), 'ok')

    def test_nie_neben_modulen_und_installer(self):
        self.raus('0.4.0', ['0.4.0'])
        self.up.pruefen()
        (self.t / 'module').mkdir()
        with open(self.t / 'module' / '.sperre', 'w') as f:
            fcntl.flock(f, fcntl.LOCK_EX)
            self.assertEqual((self.up.automatisch(), self.up.hindernis(False)), ('beschaeftigt', ''))
        p = subprocess.Popen(['bash', '-c', 'read x', 'installer/install.sh'], stdin=subprocess.PIPE)
        try:
            (self.t / 'installer.pid').write_text(f'{p.pid}\n')
            for _ in range(50):                                   # bis das Kind wirklich bash ist
                if self.up.installer_laeuft():
                    break
                time.sleep(0.1)
            self.assertEqual((self.up.automatisch(), self.up.hindernis(False)), ('beschaeftigt', 'die Installation von Praxisherz'))
        finally:
            p.communicate(b'\n')
        self.assertFalse(self.up.installer_laeuft())
        self.assertEqual(self.up.automatisch(), 'ok')

    def test_fremde_ankuendigung_bleibt(self):
        self.up.set_status(ankuendigung={'um': 5, 'teil': 'module'})
        self.up.ankuendigung_beenden()
        self.assertEqual(self.status()['ankuendigung']['um'], 5)
        self.up.ankuendigung_beenden('module')
        self.assertIsNone(self.status()['ankuendigung'])

    def test_quelle_weg_meldung_bleibt(self):
        self.raus('0.4.0', ['0.4.0'], signed=False)
        self.up.check()
        shutil.move(self.t / 'quelle' / 'releases.json', self.t / 'weg.json')
        self.up.check()
        self.assertEqual(self.status()['sicherheit']['version'], '0.4.0')


class Module(test_module.Modulverwaltung):
    """Mitgeliefertes Modul: gekennzeichnet in seiner RELEASE.md, die Basis hat es mit geprüft."""

    def setUp(self):
        super().setUp()
        import praxisherz.update
        self.up = praxisherz.update
        for ziel, name, wert in ((self.up, 'ANKUENDIGUNG', 0), (self.mo, 'ANSTOSS', 'true'), (self.mo, 'basis_abwarten', lambda *a: True)):
            p = mock.patch.object(ziel, name, wert)
            p.start()
            self.addCleanup(p.stop)
        self.mails = []
        p = mock.patch('praxisherz.meldung.senden', lambda betreff, text, mail=None: self.mails.append(betreff) or True)
        p.start()
        self.addCleanup(p.stop)
        self.grund = ''
        for ziel, name, wert in ((self.up, 'hindernis', lambda module_auch=True: self.grund), (self.up, 'STATE', self.t / 'update-stand')):
            p = mock.patch.object(ziel, name, wert)
            p.start()
            self.addCleanup(p.stop)
        self.mo.dispatch({'action': 'installieren', 'id': 'test-kasse'})

    def neu(self, zeile):
        (self.bundle('1.1.0') / 'RELEASE.md').write_text('## 1.1.0\n\n' + zeile + '\n')

    def test_von_selbst_auch_ohne_naechtliche_updates(self):
        self.neu('- **Sicherheitsupdate:** Besser geschützt.')
        self.mo.set_status(auto=False)
        s = self.mo.pruefen()
        self.assertEqual(s['installed'][0]['update']['sicherheit'], 1)
        self.mo.handle()
        self.assertEqual(self.mo.installed()['test-kasse']['module']['version'], '1.1.0')
        self.assertEqual(self.mails, ['Sicherheitsupdate eingespielt'])

    def test_ungekennzeichnet_oder_ausgeschaltet(self):
        self.neu('- **Neu:** etwas')
        self.mo.pruefen()
        self.mo.handle()
        self.assertEqual((self.mails, self.mo.installed()['test-kasse']['module']['version']), ([], '1.0.0'))
        self.neu('- **Sicherheitsupdate:** Besser geschützt.')
        self.up._dispatch({'action': 'sicherheit', 'an': False})
        self.mo.pruefen()
        self.mo.pruefen()
        self.mo.handle()
        self.assertEqual((self.mails, self.mo.installed()['test-kasse']['module']['version']), (['Sicherheitsupdate wartet'], '1.0.0'))

    def version(self):
        return self.mo.installed()['test-kasse']['module']['version']

    def test_basis_zuerst(self):
        self.neu('- **Sicherheitsupdate:** Besser geschützt.')
        self.mo.pruefen()
        with mock.patch.object(self.up, 'faellig', lambda: {'version': '9.0.0'}):
            self.assertEqual((self.mo.sicherheit_einspielen(), self.version()), ([], '1.0.0'))
        # Das Update der Basis beginnt während der Ankündigung der Module und hält seine Sperre.
        sperre = self.up.STATE / '.sperre'
        sperre.parent.mkdir(parents=True, exist_ok=True)
        with open(sperre, 'w') as f:
            def ankuendigen(sekunden, weiter, teil):
                fcntl.flock(f, fcntl.LOCK_EX)
                self.up.set_status(ankuendigung={'um': 7, 'teil': 'basis'})
                return True
            with mock.patch.object(self.up, 'ankuendigen', ankuendigen):
                self.assertEqual((self.mo.sicherheit_einspielen(), self.version()), ([], '1.0.0'))
        self.assertEqual(self.up.read_status()['ankuendigung']['um'], 7)      # die Ankündigung der Basis bleibt stehen
        self.assertEqual(self.mo.sicherheit_einspielen(), ['test-kasse'])

    def test_nie_neben_der_sicherung(self):
        self.neu('- **Sicherheitsupdate:** Besser geschützt.')
        self.mo.pruefen()

        def ankuendigen(sekunden, weiter, teil):
            self.grund = 'die Sicherung'
            return True
        with mock.patch.object(self.up, 'ankuendigen', ankuendigen):
            self.assertEqual((self.mo.sicherheit_einspielen(), self.version()), ([], '1.0.0'))

    def test_neuere_unsignierte_verdeckt_mitgelieferte_nicht(self):
        self.neu('- **Sicherheitsupdate:** Besser geschützt.')
        r = {'part': 'test-kasse', 'version': '1.2.0', 'prerelease': False, 'notes': '', 'published': '', 'assets': {}}
        quelle = mock.Mock(releases=lambda: [r])
        with mock.patch.object(self.up, 'source', lambda: quelle), mock.patch.object(self.up, 'allow_unsigned', lambda p=True: True):
            s = self.mo.pruefen()['installed'][0]['update']
            self.assertEqual((s['version'], s['sicher']['version'], s['sicher']['signed']), ('1.2.0', '1.1.0', None))
            self.assertEqual((self.mo.sicherheit_einspielen(), self.version()), (['test-kasse'], '1.1.0'))

    def test_scheitert_hoechstens_dreimal(self):
        self.neu('- **Sicherheitsupdate:** Besser geschützt.')
        (self.data() / 'FEHLER-health').write_text('')
        for _ in range(4):
            self.mo.handle()
        self.assertEqual(self.mo.sicherheit_faellig(), [])
        self.assertEqual(self.mo.installed()['test-kasse']['module']['version'], '1.0.0')


# Nur die eigenen Fälle: die geerbten laufen schon in test_module.
for _n in [n for n in dir(test_module.Modulverwaltung) if n.startswith('test_') and n not in Module.__dict__]:
    setattr(Module, _n, None)
del _n


class Einheiten(unittest.TestCase):
    def test_pruefdienst_installiert_nie_selbst(self):
        v = ROOT / 'installer' / 'vorlagen'
        self.assertIn('ProtectSystem=strict', (v / 'praxisherz-update-pruefen.service').read_text())
        up = importlib.import_module('praxisherz.update')
        self.assertRegex((ROOT / 'core/lib/praxisherz/update.py').read_text(encoding='utf-8'), re.escape('praxisherz-update-anwenden.service'))
        self.assertTrue(callable(up.pruefen))


if __name__ == '__main__':
    unittest.main()
