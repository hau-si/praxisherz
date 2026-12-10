#!/usr/bin/python3
"""ML-KEM-768 für den Briefkasten (Hybridverfahren mit X25519, siehe docs/MODUL-SCHNITTSTELLE.md).

Aufruf (alles Base64 auf der Standardein-/ausgabe, nichts in der Prozessliste):
  mlkem.py pruefen                      -> "ok", wenn die Bibliothek ML-KEM-768 kann (Ausgang 0), sonst Ausgang 1
  mlkem.py erzeugen                     -> {"seed": <64 Byte>, "ek": <1184 Byte>}
  mlkem.py entkapseln  (stdin: {"seed":…, "ct":…}) -> {"geheim": <32 Byte>}
Der geheime Teil (seed) bleibt beim Aufrufer verschlüsselt; hier wird nichts gespeichert und nichts protokolliert.
Kann die Bibliothek „cryptography“ des Servers kein ML-KEM (Ubuntu 26.04 liefert Fassung 46, ML-KEM gibt es erst ab 47), rechnet
mlkem_rein.py (FIPS 203 in reinem Python, gleiche Formate); kann sie es, wird sie bevorzugt.
"""
import base64
import json
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))   # -I nimmt den eigenen Ordner nicht in den Suchpfad


def _b(text):
    return base64.b64decode(text, validate=True)


def _bibliothek():
    """Klasse aus cryptography, wenn sie ML-KEM-768 kann, sonst None."""
    try:
        from cryptography.hazmat.primitives.asymmetric.mlkem import MLKEM768PrivateKey
        MLKEM768PrivateKey.generate().public_key().public_bytes_raw()
        return MLKEM768PrivateKey
    except BaseException:                             # auch Abstürze der Rust-Bindung (PanicException ist keine Exception)
        return None


def main():
    befehl = sys.argv[1] if len(sys.argv) > 1 else ''
    bib = None if os.environ.get('PRAXISHERZ_MLKEM_REIN') == '1' else _bibliothek()   # Umgebungsvariable nur für Tests
    import mlkem_rein
    if befehl == 'pruefen':
        seed = os.urandom(64)                         # Selbstprobe des Python-Wegs (die Bibliothek prüft _bibliothek)
        geheim, ct = mlkem_rein.kapseln(mlkem_rein.oeffentlich(seed), os.urandom(32))
        if bib is None and mlkem_rein.entkapseln(seed, ct) != geheim:
            print('Selbstprobe von ML-KEM fehlgeschlagen', file=sys.stderr)
            return 1
        print('ok' if bib is None else 'ok (Bibliothek)')
        return 0
    if befehl == 'erzeugen':
        if bib is not None:
            k = bib.generate()
            seed, ek = k.private_bytes_raw(), k.public_key().public_bytes_raw()
        else:
            seed = os.urandom(64)
            ek = mlkem_rein.oeffentlich(seed)
        print(json.dumps({'seed': base64.b64encode(seed).decode(), 'ek': base64.b64encode(ek).decode()}))
        return 0
    if befehl == 'entkapseln':
        d = json.loads(sys.stdin.read())
        seed, ct = _b(d['seed']), _b(d['ct'])
        if len(seed) != 64 or len(ct) != 1088:
            return 2
        geheim = bib.from_seed_bytes(seed).decapsulate(ct) if bib is not None else mlkem_rein.entkapseln(seed, ct)
        print(json.dumps({'geheim': base64.b64encode(geheim).decode()}))
        return 0
    return 3


if __name__ == '__main__':
    sys.exit(main())
