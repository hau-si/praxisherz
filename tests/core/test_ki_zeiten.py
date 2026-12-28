"""Eigener KI-Server nur zu den Praxiszeiten: Wachfenster, Meldung „beschäftigt“, Wake-on-LAN (Wunsch des Nutzers 17.12.2026)."""
from __future__ import annotations

import sys
import unittest
from datetime import datetime
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'core/lib'))
from praxisherz import ki_zeiten as kz  # noqa: E402

Z = {'woche': {'sprech': {'mo': ['08:00-12:00', '14:00-18:00'], 'di': ['08:00-12:00'], 'sa': []}},
     'ereignisse': [{'art': 'urlaub', 'von': '2027-01-05', 'bis': '2027-01-05', 'stunden': []},
                    {'art': 'sonder', 'von': '2027-01-09', 'bis': '2027-01-09', 'zeiten': ['10:00-12:00']}],
     'feiertage': {'tage': [{'datum': '2027-01-01'}]}}
A = {'id': 'a1b2c3d4', 'name': 'KI-Server', 'zeiten': 'praxis', 'vorlauf': 30, 'wol': 'aa:bb:cc:dd:ee:01'}


def t(s: str) -> float:
    return datetime.fromisoformat(s).replace(tzinfo=kz.ZONE).timestamp()


class Fenster(unittest.TestCase):
    def test_wach(self):
        # Mo 04.01.2027: 07:30 bis 18:00 (Mittagspause eingeschlossen)
        self.assertFalse(kz.wach(A, Z, t('2027-01-04T07:29')))
        self.assertTrue(kz.wach(A, Z, t('2027-01-04T07:30')))
        self.assertTrue(kz.wach(A, Z, t('2027-01-04T13:00')))
        self.assertFalse(kz.wach(A, Z, t('2027-01-04T18:00')))
        self.assertFalse(kz.wach(A, Z, t('2027-01-05T09:00')))              # ganztägig geschlossen (Urlaub)
        self.assertFalse(kz.wach(A, Z, t('2027-01-01T09:00')))              # Feiertag
        self.assertTrue(kz.wach(A, Z, t('2027-01-09T09:30')))               # Sonderöffnung Samstag ab 10, 30 Min. vorher
        self.assertFalse(kz.wach(A, Z, t('2027-01-09T09:29')))
        self.assertTrue(kz.wach({**A, 'vorlauf': 90}, Z, t('2027-01-04T06:30')))   # einstellbarer Vorlauf
        self.assertTrue(kz.wach({**A, 'zeiten': ''}, Z, t('2027-01-05T03:00')))   # „immer“
        self.assertTrue(kz.wach(A, None, t('2027-01-05T03:00')))           # ohne Öffnungszeiten bleibt nichts liegen

    def test_meldung_und_naechster_start(self):
        self.assertIn('09.01. ab 09:30', kz.schlaf_text(A, Z, t('2027-01-04T20:00')))   # Di Urlaub, Mi–Fr zu, Sa Sonderöffnung
        text = kz.schlaf_text(A, Z, t('2027-01-11T20:00'))
        self.assertIn('beschäftigt', text)                                   # Module versuchen es dann später erneut
        self.assertIn('morgen ab 07:30', text)
        self.assertIn('heute ab 07:30', kz.schlaf_text(A, Z, t('2027-01-04T05:00')))
        self.assertIn('11.01. ab 07:30', kz.schlaf_text(A, Z, t('2027-01-09T13:00')))

    def test_mac(self):
        self.assertEqual(kz.mac_normal('AA-BB-CC-DD-EE-01'), 'aa:bb:cc:dd:ee:01')
        self.assertEqual(kz.mac_normal(''), '')
        for falsch in ('aa:bb', 'ff:ff:ff:ff:ff:ff', 'zz:bb:cc:dd:ee:01'):
            with self.assertRaises(ValueError):
                kz.mac_normal(falsch)

    def test_wecker(self):
        pakete = []
        w = kz.Wecker(sende=pakete.append)
        log = []
        self.assertEqual(w.schritt([A], Z, t('2027-01-04T07:00'), log.append), [])       # noch zu früh
        self.assertEqual(w.schritt([A], Z, t('2027-01-04T07:30'), log.append), [A['id']])
        self.assertEqual(pakete[0], b'\xff' * 6 + bytes.fromhex('aabbccddee01') * 16)
        self.assertEqual(w.schritt([A], Z, t('2027-01-04T07:31'), log.append), [])       # einmal je Fenster
        w.melden(A['id'], False)                                                         # antwortet nicht: alle 10 Minuten erneut
        self.assertEqual(w.schritt([A], Z, t('2027-01-04T07:35'), log.append), [])
        self.assertEqual(w.schritt([A], Z, t('2027-01-04T07:41'), log.append), [A['id']])
        w.melden(A['id'], True)
        self.assertEqual(w.schritt([A], Z, t('2027-01-04T08:00'), log.append), [])
        self.assertEqual(w.schritt([A], Z, t('2027-01-05T07:30'), log.append), [])       # geschlossen
        self.assertEqual(w.schritt([{**A, 'wol': ''}], Z, t('2027-01-11T07:30'), log.append), [])


if __name__ == '__main__':
    unittest.main()
