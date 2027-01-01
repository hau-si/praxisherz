"""Virenschutz aus der Weboberfläche (core/lib/praxisherz/virenschutz.py): Auftrag, Einrichten und Entfernen ohne Systembefehle
(TROCKEN schreibt die Befehle nur mit), Stand für die Seite. Ohne echtes ClamAV."""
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
from test_ablage import setUpModule, tearDownModule  # noqa: E402, F401  (T2med-API freigeschaltet, wie dort)


class Virenschutz(test_ablage.Verbindungen):
    def setUp(self):
        super().setUp()
        env = {'PRAXISHERZ_VIREN_STAND': self.t / 'state-verb/virenschutz.json', 'PRAXISHERZ_VIREN_AUFTRAG': self.t / 'state-verb/virenschutz-auftrag.json',
               'PRAXISHERZ_VIREN_SIGNATUREN': self.t / 'clamav', 'PRAXISHERZ_VIREN_TROCKEN': '1'}
        p = mock.patch.dict(os.environ, {k: str(v) for k, v in env.items()})
        p.start()
        self.addCleanup(p.stop)
        import praxisherz.virenschutz
        self.vs = importlib.reload(praxisherz.virenschutz)
        import praxisherz.verbindungen
        self.vb = importlib.reload(praxisherz.verbindungen)

    def befehle(self) -> list[str]:
        return (self.t / 'state-verb/virenschutz-befehle.log').read_text().splitlines()

    def status(self) -> dict:
        return json.loads((self.t / 'state-verb/status.json').read_text())['virenschutz']

    def test_einrichten_und_entfernen(self):
        self.assertEqual(self.vs.fuer_ansicht()['zustand'], 'aus')
        self.request({'action': 'virenschutz', 'daten': {'entfernen': False}})
        self.assertEqual(self.vs.stand()['zustand'], 'laeuft_einrichtung')
        with self.assertRaises(self.vb.Fehler):                      # läuft schon: kein zweiter Auftrag
            self.vb.dispatch(self.vb.load(), {'action': 'virenschutz', 'daten': {}})
        self.assertEqual(self.vs.ausfuehren(), 0)
        b = self.befehle()
        self.assertIn('apt-get install -y -q --no-install-recommends clamav-daemon clamav-freshclam clamdscan', b)
        self.assertIn('freshclam --quiet', b)                         # ohne Signaturen startet der Prüfdienst nicht
        self.assertLess(b.index('systemctl stop clamav-freshclam.service'), b.index('freshclam --quiet'))
        self.assertIn('systemctl restart clamav-daemon.service', b)
        self.assertEqual(self.status()['zustand'], 'bereit')
        self.assertFalse((self.t / 'state-verb/virenschutz-auftrag.json').exists())
        (self.t / 'clamav').mkdir()
        (self.t / 'clamav/daily.cld').write_text('x')
        self.assertGreater(self.vs.fuer_ansicht()['signaturen'], 0)
        self.request({'action': 'virenschutz', 'daten': {'entfernen': True}})
        self.assertEqual(self.vs.stand()['zustand'], 'wird_entfernt')
        self.vs.ausfuehren()
        self.assertIn('apt-get purge -y -q clamav-daemon clamav-freshclam clamdscan clamav-base', self.befehle())
        self.assertEqual(self.status()['zustand'], 'aus')

    def test_ohne_pruefprogramm(self):
        """Der Dienst allein reicht nicht: Fehlt clamdscan, darf nirgends „eingerichtet“ stehen."""
        da, weg = self.t / 'da', self.t / 'weg'
        da.write_text('')
        self.vs._stand_setzen(zustand='bereit', meldung='')
        for sock, pruefer, soll in ((da, da, 'bereit'), (da, weg, 'gestoert'), (weg, da, 'gestoert')):
            with mock.patch.multiple(self.vs, TROCKEN=False, SOCKET=sock, PRUEFER=pruefer):
                self.assertEqual(self.vs.fuer_ansicht()['zustand'], soll)

    def test_fehler(self):
        self.request({'action': 'virenschutz', 'daten': {}})
        with mock.patch.object(self.vs, 'einrichten', side_effect=self.vs.Fehler('apt-get scheiterte: kein Netz')):
            self.vs.ausfuehren()
        s = self.status()
        self.assertEqual((s['zustand'], s['meldung']), ('fehler', 'apt-get scheiterte: kein Netz'))
        self.request({'action': 'virenschutz', 'daten': {}})          # nach einem Fehler ist ein neuer Versuch möglich
        self.assertEqual(self.vs.stand()['zustand'], 'laeuft_einrichtung')


if __name__ == '__main__':
    unittest.main()
