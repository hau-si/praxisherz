"""Lokale Übersetzung (core/lib/praxisherz/uebersetzung_lokal.py, libretranslate_dienst.py): Auftrag, Einrichten ohne Systembefehle,
Verteilung an Module mit der Verbindung „uebersetzung_lokal“, Schlüsselprüfung des Dienstes. Ohne echtes LibreTranslate (Sprachmodelle
kommen aus dem Internet)."""
import importlib
import json
import os
import sys
import unittest
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core' / 'lib'))
sys.path.insert(0, str(Path(__file__).resolve().parent))

import test_ablage  # noqa: E402


class UebersetzungLokal(test_ablage.Verbindungen):
    def setUp(self):
        super().setUp()
        env = {'PRAXISHERZ_LT_BASIS': self.t / 'lt', 'PRAXISHERZ_LT_SCHLUESSEL': self.t / 'etc-lt.key', 'PRAXISHERZ_LT_ENV': self.t / 'etc-lt.env',
               'PRAXISHERZ_LT_STAND': self.t / 'state-verb/uebersetzung-lokal.json', 'PRAXISHERZ_LT_AUFTRAG': self.t / 'state-verb/uebersetzung-lokal-auftrag.json',
               'PRAXISHERZ_LT_TROCKEN': '1'}
        p = mock.patch.dict(os.environ, {k: str(v) for k, v in env.items()})
        p.start()
        self.addCleanup(p.stop)
        import praxisherz.uebersetzung_lokal
        self.lt = importlib.reload(praxisherz.uebersetzung_lokal)
        import praxisherz.verbindungen
        self.vb = importlib.reload(praxisherz.verbindungen)
        self.registry(extra_connections=[{'id': 'uebersetzung_lokal', 'purpose': 'Antworten übersetzen', 'required': False}])

    def test_sprachen(self):
        self.assertEqual(self.lt.sprachen_pruefen(['tr', 'ar']), ['de', 'en', 'tr', 'ar'])
        self.assertEqual(self.lt.sprachen_pruefen([]), ['de', 'en'])
        for falsch in (['xx'], 'tr', ['tr'] * 40, ['../etc']):
            with self.subTest(falsch), self.assertRaises(self.lt.Fehler):
                self.lt.sprachen_pruefen(falsch)

    def test_einrichten_verteilen_entfernen(self):
        st = self.request({'action': 'uebersetzung_lokal', 'daten': {'sprachen': ['tr', 'ru']}})
        self.assertTrue(st['letzte']['ok'], st['letzte'])
        self.assertIn('wird eingerichtet', st['letzte']['meldung'])
        self.assertEqual(st['uebersetzung_lokal']['zustand'], 'laeuft_einrichtung')
        self.assertEqual(json.loads((self.t / 'state-verb/uebersetzung-lokal-auftrag.json').read_text()), {'aktion': 'einrichten', 'sprachen': ['de', 'en', 'tr', 'ru']})
        st = self.request({'action': 'uebersetzung_lokal', 'daten': {'sprachen': ['tr']}})
        self.assertFalse(st['letzte']['ok'], 'zweiter Auftrag während der Einrichtung')
        self.assertEqual(self.lt.ausfuehren(), 0)
        s = json.loads((self.t / 'state-verb/uebersetzung-lokal.json').read_text())
        self.assertEqual((s['zustand'], s['sprachen']), ('bereit', ['de', 'en', 'tr', 'ru']))
        schluessel = (self.t / 'etc-lt.key').read_text().strip()
        self.assertEqual(len(schluessel), 64)
        self.assertEqual(oct((self.t / 'etc-lt.key').stat().st_mode & 0o777), '0o600')
        self.assertIn('LT_SPRACHEN=de,en,tr,ru', (self.t / 'etc-lt.env').read_text())
        zeit = json.loads((self.t / 'etc/module/zeit.json').read_text())
        self.assertEqual(zeit['uebersetzung_lokal'], {'url': 'http://127.0.0.1:5005', 'api_key': schluessel, 'sprachen': ['de', 'en', 'tr', 'ru']})
        self.assertNotIn('uebersetzung_lokal', json.loads((self.t / 'etc/module/beispiel.json').read_text()), 'nur Module, die die Verbindung anmelden')
        st = json.loads((self.t / 'state-verb/status.json').read_text())
        self.assertNotIn(schluessel, json.dumps(st), 'Schlüssel nie im Stand für das Webinterface')
        self.assertEqual(st['uebersetzung_lokal']['zustand'], 'bereit')
        # Entfernen
        self.request({'action': 'uebersetzung_lokal', 'daten': {'entfernen': True}})
        self.lt.ausfuehren()
        self.assertFalse((self.t / 'etc-lt.key').exists())
        self.assertNotIn('uebersetzung_lokal', json.loads((self.t / 'etc/module/zeit.json').read_text()))
        self.assertEqual(json.loads((self.t / 'state-verb/status.json').read_text())['uebersetzung_lokal']['zustand'], 'aus')

    def test_fehler_beim_einrichten(self):
        self.request({'action': 'uebersetzung_lokal', 'daten': {'sprachen': ['tr']}})
        with mock.patch.object(self.lt, 'einrichten', side_effect=self.lt.Fehler('pip scheiterte: keine Verbindung')):
            self.lt.ausfuehren()
        st = json.loads((self.t / 'state-verb/status.json').read_text())['uebersetzung_lokal']
        self.assertEqual((st['zustand'], st['meldung']), ('fehler', 'pip scheiterte: keine Verbindung'))
        self.assertNotIn('uebersetzung_lokal', json.loads((self.t / 'etc/module/zeit.json').read_text()))

    def test_deinstallieren_waehrend_der_einrichtung(self):
        self.request({'action': 'uebersetzung_lokal', 'daten': {'sprachen': ['tr']}})
        st = self.request({'action': 'uebersetzung_lokal', 'daten': {'entfernen': True}})
        self.assertTrue(st['letzte']['ok'], 'Deinstallieren auch während der Einrichtung')
        self.assertEqual(st['uebersetzung_lokal']['zustand'], 'wird_entfernt')
        self.lt.ausfuehren()
        self.assertEqual(json.loads((self.t / 'state-verb/status.json').read_text())['uebersetzung_lokal']['zustand'], 'aus')

    def test_auftrag_waehrend_des_laufs_wird_mit_erledigt(self):
        self.request({'action': 'uebersetzung_lokal', 'daten': {'sprachen': ['tr']}})
        echt = self.lt.einrichten

        def einrichten_und_abwaehlen(sprachen):
            echt(sprachen)
            self.lt.auftrag({'entfernen': True})
        with mock.patch.object(self.lt, 'einrichten', side_effect=einrichten_und_abwaehlen):
            self.lt.ausfuehren()
        self.assertEqual(self.lt.stand()['zustand'], 'aus')
        self.assertFalse((self.t / 'etc-lt.key').exists())

    def test_systembefehle_mit_vollem_pfad(self):
        with mock.patch.object(self.lt.os.path, 'exists', side_effect=lambda p: p == '/usr/sbin/runuser'):
            self.assertEqual(self.lt._bin('runuser'), '/usr/sbin/runuser')
        quelle = (ROOT / 'core/lib/praxisherz/uebersetzung_lokal.py').read_text()
        self.assertNotIn("['runuser'", quelle)
        self.assertIn("_bin(befehl[0])", quelle)

    def test_manifest_kennt_die_verbindung(self):
        from praxisherz import manifest
        self.assertIn('uebersetzung_lokal', manifest.CONNECTIONS)


class Dienst(unittest.TestCase):
    def test_schluessel_und_argumente(self):
        from praxisherz import libretranslate_dienst as d
        aufrufe = []

        def app(environ, start):
            aufrufe.append(environ['PATH_INFO'])
            start('200 OK', [])
            return [b'ok']
        h = d.geschuetzt(app, 'a' * 64)
        antworten = []
        start = lambda status, kopf: antworten.append(status)  # noqa: E731
        self.assertEqual(h({'PATH_INFO': '/translate'}, start), [b'{"error":"Schluessel fehlt oder stimmt nicht."}'])
        self.assertEqual(h({'PATH_INFO': '/translate', 'HTTP_X_PRAXISHERZ_SCHLUESSEL': 'b' * 64}, start)[0][:9], b'{"error":')
        self.assertEqual(h({'PATH_INFO': '/translate', 'HTTP_X_PRAXISHERZ_SCHLUESSEL': 'a' * 64}, start), [b'ok'])
        self.assertEqual((antworten, aufrufe), (['403 Forbidden', '403 Forbidden', '200 OK'], ['/translate']))
        a = d.argumente('de,en,tr', 5005)
        self.assertEqual(a[a.index('--host') + 1], '127.0.0.1')
        for f in ('--disable-web-ui', '--disable-files-translation'):
            self.assertIn(f, a)
        self.assertNotIn('--update-models', a, 'beim Start nichts aus dem Internet laden')

    def test_paketliste_mit_pruefsummen(self):
        zeilen = [z for z in (ROOT / 'core/lib/praxisherz/libretranslate/requirements.lock').read_text().splitlines() if z and not z.startswith('#')]
        self.assertTrue(any(z.startswith('libretranslate==') for z in zeilen))
        for z in zeilen:
            self.assertIn('==', z)
            self.assertIn('--hash=sha256:', z, z)
        self.assertFalse(any(z.lower().startswith('torch') for z in zeilen))

    def test_dienstvorlage(self):
        u = (ROOT / 'installer/vorlagen/praxisherz-libretranslate.service').read_text()
        for teil in ('User=ph-libretranslate', 'IPAddressDeny=any', 'IPAddressAllow=localhost',
                     'LoadCredential=schluessel:/etc/praxisherz/libretranslate.key', 'ProtectSystem=strict'):
            self.assertIn(teil, u)
        self.assertIn('praxisherz-uebersetzung-lokal.service', (ROOT / 'installer/install.sh').read_text())


def load_tests(loader, tests, pattern):
    """Nur die Tests dieser Datei (die geerbten Tests der Verbindungen laufen schon in test_ablage)."""
    suite = unittest.TestSuite()
    for klasse in (UebersetzungLokal, Dienst):
        for name in loader.getTestCaseNames(klasse):
            if name in vars(klasse):
                suite.addTest(klasse(name))
    return suite


if __name__ == '__main__':
    unittest.main()
