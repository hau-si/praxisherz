"""KI-Rechner ein- und ausschalten (ki_rechner.py; Wunsch des Nutzers 19.12.2026, Entwurf B)."""
from __future__ import annotations

import json
import subprocess
import sys
import tempfile
import unittest
from datetime import datetime
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'core/lib'))
from praxisherz import ki_rechner as kr  # noqa: E402
from praxisherz import ki_zeiten as kz  # noqa: E402

Z = {'woche': {'sprech': {'mo': ['08:00-12:00', '14:00-18:00']}}, 'ereignisse': []}
TEXT = {'id': 'a1b2c3d4', 'name': 'KI-Rechner Text', 'art': 'lokal', 'url': 'http://192.0.2.30:11434/v1', 'zeiten': 'praxis', 'vorlauf': 30,
        'wol': 'aa:bb:cc:dd:ee:01'}
TON = {'id': 'b1b2c3d4', 'name': 'KI-Rechner Sprache', 'art': 'lokal', 'url': 'http://192.0.2.30:8000/v1', 'zeiten': 'praxis', 'vorlauf': 30}
EXTERN = {'id': 'c1b2c3d4', 'name': 'IONOS', 'art': 'ionos'}


def t(s: str) -> float:
    return datetime.fromisoformat(s).replace(tzinfo=kz.ZONE).timestamp()


class Ssh:
    """Nachgestellte Programme ssh-keygen und ssh."""

    def __init__(self, rc=0, fehler=''):
        self.rc, self.fehler, self.aufrufe = rc, fehler, []

    def __call__(self, befehl, **k):
        self.aufrufe.append(befehl)
        if befehl[0] == 'ssh-keygen':
            ziel = Path(befehl[befehl.index('-f') + 1])
            ziel.write_text('geheim')
            ziel.with_name('id_ed25519.pub').write_text('ssh-ed25519 ' + 'A' * 68 + ' praxisherz-ki\n')
            return subprocess.CompletedProcess(befehl, 0, '', '')
        return subprocess.CompletedProcess(befehl, self.rc, '', self.fehler)


class Rechner(unittest.TestCase):
    def setUp(self):
        self.d = tempfile.TemporaryDirectory()
        self.state = Path(self.d.name) / 'state'
        self.befehle = Path(self.d.name) / 'spool' / '_rechner'
        self.state.mkdir()
        self.befehle.mkdir(parents=True)
        self.an = True
        self.ssh = Ssh()
        self.pakete = []
        self.s = kr.Steuerung(self.state, self.befehle, lauf=self.ssh, sende=self.pakete.append, pruefen=lambda h, p: self.an)
        self.cfg = {'anbieter': [TEXT, TON, EXTERN], 'zeiten': Z, 'rechner': {'192.0.2.30': {'aus': True}}}

    def tearDown(self):
        self.d.cleanup()

    def test_gruppen_nach_adresse(self):
        g = kr.gruppen([TEXT, TON, EXTERN])
        self.assertEqual(list(g), ['192.0.2.30'])
        self.assertEqual([a['id'] for a in g['192.0.2.30']], [TEXT['id'], TON['id']])
        self.assertEqual(kr.mac(g['192.0.2.30']), 'aa:bb:cc:dd:ee:01')

    def test_stand_und_automatisch_aus(self):
        # Mittags: läuft, zwei Aufträge warten, nicht ausschalten; Stand mit heutigen Zeiten und öffentlichem Schlüssel
        st = self.s.schritt(self.cfg, {TEXT['id']: 2}, set(), t('2027-01-04T12:30'))
        r = st['rechner']['192.0.2.30']
        self.assertEqual((r['an'], r['wartend'], r['aus']), (True, 2, True))
        self.assertEqual(r['heute_an'], int(t('2027-01-04T07:30')))
        self.assertEqual(r['heute_aus'], int(t('2027-01-04T18:00')))
        self.assertTrue(st['schluessel'].startswith('ssh-ed25519 '))
        self.assertEqual(json.loads((self.state / 'rechner.json').read_text())['rechner']['192.0.2.30']['wartend'], 2)
        self.assertNotIn('ssh', [b[0] for b in self.ssh.aufrufe])
        # Nach Praxisende, aber noch Aufträge: nicht
        self.s.schritt(self.cfg, {TON['id']: 1}, set(), t('2027-01-04T18:10'))
        self.s.schritt(self.cfg, {}, {TEXT['id']}, t('2027-01-04T18:10'))             # einer läuft noch
        self.s.schritt(self.cfg, {}, set(), t('2027-01-04T18:03'))                     # Nachlauf (5 Minuten) noch nicht vorbei
        self.assertNotIn('ssh', [b[0] for b in self.ssh.aufrufe])
        # Leer und nach dem Nachlauf: einmal ausschalten, nur als ph-aus und mit eigener known_hosts
        st = self.s.schritt(self.cfg, {}, set(), t('2027-01-04T18:10'))
        ssh = [b for b in self.ssh.aufrufe if b[0] == 'ssh']
        self.assertEqual(len(ssh), 1)
        self.assertIn('ph-aus@192.0.2.30', ssh[0])
        self.assertIn('BatchMode=yes', ssh[0])
        self.assertTrue(any(x.startswith('UserKnownHostsFile=') for x in ssh[0]))
        self.assertTrue(st['rechner']['192.0.2.30']['letzte']['ok'])
        self.s.schritt(self.cfg, {}, set(), t('2027-01-04T18:20'))
        self.assertEqual(len([b for b in self.ssh.aufrufe if b[0] == 'ssh']), 1)    # nur einmal am Tag

    def test_ohne_einstellung_nie_automatisch(self):
        cfg = {**self.cfg, 'rechner': {}}
        self.s.schritt(cfg, {}, set(), t('2027-01-04T19:00'))
        self.assertNotIn('ssh', [b[0] for b in self.ssh.aufrufe])
        self.an = False
        self.assertFalse(self.s.schritt(self.cfg, {}, set(), t('2027-01-04T19:00'))['rechner']['192.0.2.30']['an'])
        self.assertNotIn('ssh', [b[0] for b in self.ssh.aufrufe])                  # schon aus: nichts tun

    def test_befehle_von_hand(self):
        kr.befehl_schreiben(self.befehle, '192.0.2.30', 'ein', now=1000)
        self.s.befehl(self.cfg, 1010)
        self.assertEqual(len(self.pakete), 1)
        self.assertFalse((self.befehle / 'befehl.json').exists())
        kr.befehl_schreiben(self.befehle, '192.0.2.30', 'aus', now=1000)
        self.s.befehl(self.cfg, 1010)
        self.assertEqual(len([b for b in self.ssh.aufrufe if b[0] == 'ssh']), 1)
        kr.befehl_schreiben(self.befehle, '192.0.2.99', 'aus', now=1000)                # unbekannter Rechner
        kr.befehl_schreiben(self.befehle, '192.0.2.30', 'aus', now=500)                 # zu alt
        self.s.befehl(self.cfg, 1010)
        self.assertEqual(len([b for b in self.ssh.aufrufe if b[0] == 'ssh']), 1)
        with self.assertRaises(ValueError):
            kr.befehl_schreiben(self.befehle, '192.0.2.30', 'neustart')

    def test_wirklicher_zustand(self):
        # Meldung des Nutzers 23.12.2026: Die Karte zeigte ewig „Wird heruntergefahren“.
        h = '192.0.2.30'
        cfg = {**self.cfg, 'rechner': {}}
        self.s.schritt(cfg, {}, set(), 1000)
        kr.befehl_schreiben(self.befehle, h, 'aus', now=1000)
        self.s.befehl(cfg, 1010)
        stand = json.loads((self.state / 'rechner.json').read_text())['rechner'][h]
        self.assertEqual((stand['lage'], stand['letzte']['meldung']), ('faehrt', 'Wird heruntergefahren.'))     # sofort sichtbar
        self.assertEqual(self.s.schritt(cfg, {}, set(), 1040)['rechner'][h]['lage'], 'faehrt')
        self.an = False
        r = self.s.schritt(cfg, {}, set(), 1070)['rechner'][h]
        self.assertEqual((r['lage'], r['letzte']['meldung'], r['letzte']['ok']), ('aus', 'Ist ausgeschaltet.', True))
        # Einschalten: „startet“, bis die KI antwortet
        kr.befehl_schreiben(self.befehle, h, 'ein', now=1100)
        self.s.befehl(cfg, 1100)
        self.assertEqual(json.loads((self.state / 'rechner.json').read_text())['rechner'][h]['lage'], 'startet')
        # Gleich wieder herunterfahren, solange er noch startet: verständliche Meldung statt „Connection timed out“
        self.ssh.rc, self.ssh.fehler = 255, 'ssh: connect to host 192.0.2.30 port 22: Connection timed out'
        kr.befehl_schreiben(self.befehle, h, 'aus', now=1110)
        self.s.befehl(cfg, 1110)
        self.assertIn('startet gerade noch', self.s.letzte[h]['meldung'])
        self.assertEqual(self.s.schritt(cfg, {}, set(), 1130)['rechner'][h]['lage'], 'startet')
        self.an = True
        r = self.s.schritt(cfg, {}, set(), 1160)['rechner'][h]
        self.assertEqual((r['lage'], r['letzte']['meldung']), ('an', 'Läuft.'))
        # Herunterfahren kommt nicht an: nach der Frist rot, Zustand wieder „an“
        self.ssh.rc, self.ssh.fehler = 0, ''
        kr.befehl_schreiben(self.befehle, h, 'aus', now=2000)
        self.s.befehl(cfg, 2000)
        r = self.s.schritt(cfg, {}, set(), 2000 + kr.AUS_FRIST + 1)['rechner'][h]
        self.assertEqual((r['lage'], r['letzte']['ok']), ('an', False))
        # Weckruf ohne Wirkung
        self.an = False
        self.s.schritt(cfg, {}, set(), 3000)
        kr.befehl_schreiben(self.befehle, h, 'ein', now=3000)
        self.s.befehl(cfg, 3000)
        r = self.s.schritt(cfg, {}, set(), 3000 + kr.EIN_FRIST + 1)['rechner'][h]
        self.assertEqual((r['lage'], r['letzte']['ok']), ('aus', False))
        # Schon aus und „Herunterfahren“: kein Fehler
        self.ssh.rc, self.ssh.fehler = 255, 'ssh: connect to host 192.0.2.30 port 22: No route to host'
        kr.befehl_schreiben(self.befehle, h, 'aus', now=4000)
        self.s.befehl(cfg, 4000)
        self.assertEqual((self.s.letzte[h]['ok'], self.s.letzte[h]['meldung']), (True, 'Der Rechner ist schon aus.'))

    def test_fehlermeldung_erledigt_sich(self):
        h = '192.0.2.30'
        for was, tun_an, spaeter, bleibt in (('aus', True, 60, True), ('aus', False, 60, False), ('ein', True, 60, False), ('ein', False, 60, True), ('aus', True, 90000, False)):
            with self.subTest(was=was, an=tun_an, spaeter=spaeter):
                self.s.letzte[h] = {'zeit': 100000, 'was': was, 'ok': False, 'meldung': 'x'}
                self.s.erledigt(h, tun_an, 100000 + spaeter)
                self.assertEqual(h in self.s.letzte, bleibt)

    def test_einschalten_ohne_mac(self):
        cfg = {**self.cfg, 'anbieter': [{**TEXT, 'wol': ''}, TON]}
        kr.befehl_schreiben(self.befehle, '192.0.2.30', 'ein', now=1000)
        self.s.befehl(cfg, 1010)
        self.assertEqual(self.pakete, [])
        self.assertIn('MAC', self.s.letzte['192.0.2.30']['meldung'])

    def test_ssh_ergebnisse(self):
        ordner = self.state / 'ssh'
        for rc, fehler, ok, teil in ((0, '', True, 'heruntergefahren'), (255, 'Connection to 192.0.2.30 closed by remote host.', True, 'heruntergefahren'),
                                     (255, 'ph-aus@192.0.2.30: Permission denied (publickey).', False, 'Einrichtung'),
                                     (255, 'Host key verification failed.', False, 'anderen Schlüssel'),
                                     (255, 'ssh: connect to host 192.0.2.30 port 22: Connection refused', False, 'nicht erreichbar')):
            with self.subTest(fehler):
                erg, meldung = kr.ausschalten('192.0.2.30', ordner, Ssh(rc, fehler))
                self.assertEqual(erg, ok)
                self.assertIn(teil, meldung)


if __name__ == '__main__':
    unittest.main()
