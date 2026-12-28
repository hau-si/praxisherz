"""Prozesskennung der eigenen Anlage (lib/kzf_anpassung.py: asterisk_prozess): gemerkt wird nur die Nummer; Aufruf und Startzeit werden bei jedem
Zugriff geprüft, alle Prozesse nur etwa jede Minute durchsucht. Geprüft an einem nachgestellten /proc, gezählt werden die Zugriffe."""
import shutil
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

MODUL = Path(__file__).resolve().parent.parent
sys.path[:0] = [str(MODUL / 'lib'), str(MODUL / 'kienzlefon')]

import kzf_anpassung as ka  # noqa: E402
from kienzlefon.telephony_control import SourceError  # noqa: E402

BOOT = '01234567-89ab-cdef-0123-456789abcdef'
CONF = Path('/daten/asterisk/etc/asterisk.conf')
AUFRUF = ('/usr/sbin/asterisk', '-f', '-C', str(CONF))


class AnlageProzess(unittest.TestCase):
    def setUp(self):
        self.proc = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, self.proc, True)
        (self.proc / 'sys/kernel/random').mkdir(parents=True)
        (self.proc / 'sys/kernel/random/boot_id').write_text(BOOT + '\n')
        for pid in range(1, 21):
            self.prozess(pid, 'sleep', ('sleep', '600'), 5)
        self.uhr = 1000.0
        self.gelesen = []
        echt = ka._anlage_startzeit

        def zaehlen(pid, conf):
            self.gelesen.append(pid)
            return echt(pid, conf)
        for ziel, was, neu in ((ka, 'PROC', self.proc), (ka, 'PROZESS', {}), (ka, '_anlage_startzeit', zaehlen), (ka.time, 'monotonic', lambda: self.uhr)):
            p = mock.patch.object(ziel, was, neu)
            p.start()
            self.addCleanup(p.stop)

    def prozess(self, pid, name, argv, start):
        p = self.proc / str(pid)
        p.mkdir(exist_ok=True)
        (p / 'cmdline').write_bytes(b''.join(a.encode() + b'\0' for a in argv))
        (p / 'stat').write_text(f'{pid} ({name}) S ' + ' '.join(['0'] * 18) + f' {start} 0 0\n')

    def fragen(self):
        """(Kennung, Zahl der angesehenen Prozesse)"""
        self.gelesen.clear()
        return ka.asterisk_prozess(CONF), len(self.gelesen)

    def test_sucht_nur_einmal_je_minute(self):
        self.prozess(100, 'asterisk', AUFRUF, 777)
        self.assertEqual(self.fragen(), (f'{BOOT}:100:777', 21))
        for _ in range(5):
            self.assertEqual(self.fragen(), (f'{BOOT}:100:777', 1))
        # eine zweite Anlage mit derselben Konfiguration fällt beim nächsten vollen Durchsuchen auf
        self.prozess(101, 'asterisk', AUFRUF, 778)
        self.uhr += ka.PROZESS_SUCHEN
        with self.assertRaises(SourceError):
            ka.asterisk_prozess(CONF)
        shutil.rmtree(self.proc / '101')
        self.assertEqual(self.fragen()[0], f'{BOOT}:100:777')

    def test_neustart_sofort(self):
        self.prozess(100, 'asterisk', AUFRUF, 777)
        self.fragen()
        shutil.rmtree(self.proc / '100')
        with self.assertRaises(SourceError):
            ka.asterisk_prozess(CONF)
        self.prozess(105, 'asterisk', AUFRUF, 900)
        self.assertEqual(self.fragen()[0], f'{BOOT}:105:900')
        # Neustart mit zufällig derselben Nummer: andere Startzeit, also andere Kennung
        self.prozess(105, 'asterisk', AUFRUF, 950)
        self.assertEqual(self.fragen()[0], f'{BOOT}:105:950')

    def test_nummer_anderweitig_vergeben(self):
        fremd = {'anderes Programm': ('sleep', ('sleep', '600'), 901), 'Konsole': ('asterisk', AUFRUF + ('-r',), 901),
                 'andere Konfiguration': ('asterisk', ('/usr/sbin/asterisk', '-C', '/etc/asterisk/asterisk.conf'), 901),
                 'gleiche Startzeit, anderer Aufruf': ('sleep', ('sleep', '600'), 777), 'beendet, noch nicht abgeholt': ('asterisk', (), 777)}
        for fall, (name, argv, start) in fremd.items():
            with self.subTest(fall):
                shutil.rmtree(self.proc / '110', ignore_errors=True)
                self.prozess(100, 'asterisk', AUFRUF, 777)
                self.assertEqual(self.fragen()[0], f'{BOOT}:100:777')
                self.prozess(100, name, argv, start)
                with self.assertRaises(SourceError):
                    ka.asterisk_prozess(CONF)
                self.prozess(110, 'asterisk', AUFRUF, 902)
                self.assertEqual(self.fragen()[0], f'{BOOT}:110:902')


if __name__ == '__main__':
    unittest.main()
