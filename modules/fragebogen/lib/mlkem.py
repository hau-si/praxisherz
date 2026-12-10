#!/usr/bin/python3
"""ML-KEM-768 für den Briefkasten (Hybridverfahren mit X25519, siehe docs/MODUL-SCHNITTSTELLE.md).

Aufruf (alles Base64 auf der Standardein-/ausgabe, nichts in der Prozessliste):
  mlkem.py pruefen                      -> "ok", wenn die Bibliothek ML-KEM-768 kann (Ausgang 0), sonst Ausgang 1
  mlkem.py erzeugen                     -> {"seed": <64 Byte>, "ek": <1184 Byte>}
  mlkem.py entkapseln  (stdin: {"seed":…, "ct":…}) -> {"geheim": <32 Byte>}
Der geheime Teil (seed) bleibt beim Aufrufer verschlüsselt; hier wird nichts gespeichert und nichts protokolliert.
"""
import base64
import json
import sys


def _b(text):
    return base64.b64decode(text, validate=True)


def main():
    try:
        from cryptography.hazmat.primitives.asymmetric.mlkem import MLKEM768PrivateKey
    except Exception:
        return 1
    befehl = sys.argv[1] if len(sys.argv) > 1 else ''
    if befehl == 'pruefen':
        try:
            k = MLKEM768PrivateKey.generate()
            k.public_key().public_bytes_raw()
        except Exception:
            return 1
        print('ok')
        return 0
    if befehl == 'erzeugen':
        k = MLKEM768PrivateKey.generate()
        print(json.dumps({'seed': base64.b64encode(k.private_bytes_raw()).decode(), 'ek': base64.b64encode(k.public_key().public_bytes_raw()).decode()}))
        return 0
    if befehl == 'entkapseln':
        d = json.loads(sys.stdin.read())
        seed, ct = _b(d['seed']), _b(d['ct'])
        if len(seed) != 64 or len(ct) != 1088:
            return 2
        k = MLKEM768PrivateKey.from_seed_bytes(seed)
        print(json.dumps({'geheim': base64.b64encode(k.decapsulate(ct)).decode()}))
        return 0
    return 3


if __name__ == '__main__':
    sys.exit(main())
