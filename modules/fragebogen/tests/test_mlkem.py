"""ML-KEM-768 in reinem Python (lib/mlkem_rein.py) gegen die Bibliothek cryptography (wenn sie ML-KEM kann): Schlüssel, Kapseln,
Entkapseln und implizite Ablehnung verfälschter Chiffrate müssen bitgleich sein. Dazu: Fragebogen und Homepage liefern dieselben Dateien."""
import base64
import json
import os
import subprocess
import sys
import unittest
from pathlib import Path

LIB = Path(__file__).resolve().parents[1] / 'lib'
sys.path.insert(0, str(LIB))
import mlkem_rein as r  # noqa: E402

try:
    from cryptography.hazmat.primitives.asymmetric.mlkem import MLKEM768PrivateKey
    MLKEM768PrivateKey.generate()
except Exception:                                   # ältere Bibliothek: nur die Selbstprobe
    MLKEM768PrivateKey = None


class Rein(unittest.TestCase):
    def test_selbst(self):
        seed = os.urandom(64)
        ek = r.oeffentlich(seed)
        geheim, ct = r.kapseln(ek, os.urandom(32))
        self.assertEqual((len(ek), len(ct), len(geheim)), (1184, 1088, 32))
        self.assertEqual(r.entkapseln(seed, ct), geheim)
        falsch = bytes([ct[0] ^ 1]) + ct[1:]
        self.assertNotEqual(r.entkapseln(seed, falsch), geheim)
        with self.assertRaises(ValueError):
            r.entkapseln(seed[:63], ct)

    @unittest.skipIf(MLKEM768PrivateKey is None, 'cryptography ohne ML-KEM')
    def test_gleich_wie_bibliothek(self):
        for _ in range(5):
            seed = os.urandom(64)
            k = MLKEM768PrivateKey.from_seed_bytes(seed)
            ek = r.oeffentlich(seed)
            self.assertEqual(ek, k.public_key().public_bytes_raw())
            geheim, ct = k.public_key().encapsulate()
            self.assertEqual(r.entkapseln(seed, ct), geheim)
            g2, c2 = r.kapseln(ek, os.urandom(32))
            self.assertEqual(k.decapsulate(c2), g2)
            falsch = ct[:100] + bytes([ct[100] ^ 0x40]) + ct[101:]
            self.assertEqual(r.entkapseln(seed, falsch), k.decapsulate(falsch))

    def test_hilfsprogramm_ohne_bibliothek(self):
        umg = dict(os.environ, PRAXISHERZ_MLKEM_REIN='1')
        lauf = lambda befehl, ein='': subprocess.run([sys.executable, '-I', str(LIB / 'mlkem.py'), befehl], input=ein, capture_output=True, text=True, env=umg, check=True).stdout  # noqa: E731
        self.assertEqual(lauf('pruefen').strip(), 'ok')
        d = json.loads(lauf('erzeugen'))
        seed, ek = base64.b64decode(d['seed']), base64.b64decode(d['ek'])
        geheim, ct = r.kapseln(ek, os.urandom(32))
        aus = json.loads(lauf('entkapseln', json.dumps({'seed': d['seed'], 'ct': base64.b64encode(ct).decode()})))
        self.assertEqual(base64.b64decode(aus['geheim']), geheim)
        self.assertEqual(len(seed), 64)

    def test_homepage_gleich(self):
        hp = LIB.parents[1] / 'homepage' / 'lib'
        for name in ('mlkem.py', 'mlkem_rein.py'):
            self.assertEqual((LIB / name).read_bytes(), (hp / name).read_bytes(), name)


if __name__ == '__main__':
    unittest.main()
