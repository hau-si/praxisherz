"""Schlüssel für die Stiftdaten der Unterschriften (Modul Signatur): Aus dem Passwort der Sicherung wird fest ein Schlüsselpaar (P-256) abgeleitet.

Der geheime Teil steht nur auf dem Schlüsselblatt und wird nirgends gespeichert. Weil er immer derselbe ist, solange das Passwort der Sicherung gleich bleibt, passt
jede neue Ausfertigung des Blatts auch zu alten Dokumenten, ebenso nach dem Umzug auf einen neuen Server. Aus dem Schlüssel lässt sich das Passwort nicht zurückrechnen.
Der öffentliche Teil liegt für das Modul lesbar in DATEI, sobald die Sicherung eingerichtet ist (sicherung.stift_freigeben). Auch ein älteres Blatt ohne diesen Schlüssel
genügt: Er lässt sich aus dem Passwort darauf jederzeit neu berechnen (neues Blatt erzeugen).
Das Format im PDF steht in modules/signatur/lib/padnachweis.py; gelesen wird es in modules/signatur/public/assets/stiftdaten.js."""
from __future__ import annotations

import base64
import hashlib
import hmac
import os
import subprocess

OPENSSL = os.environ.get('PRAXISHERZ_OPENSSL', '/usr/bin/openssl')
DATEI = 'stiftdaten.json'
ORDNUNG = 0xFFFFFFFF00000000FFFFFFFFFFFFFFFFBCE6FAADA7179E84F3B9CAC2FC632551      # Zahl der Punkte auf P-256: gültig ist 1 … ORDNUNG − 1
# ECPrivateKey (RFC 5915) nur mit Zahl und Kurve; den öffentlichen Punkt rechnet openssl aus.
_KOPF, _KURVE = bytes.fromhex('30310201010420'), bytes.fromhex('a00a06082a8648ce3d030107')


def geheim(passwort: str) -> bytes:
    """Der geheime Teil (32 Byte) zum Passwort der Sicherung."""
    n = 0
    while True:
        d = hmac.new(passwort.encode(), b'praxisherz-stiftdaten-1|%d' % n, hashlib.sha256).digest()
        if 0 < int.from_bytes(d, 'big') < ORDNUNG:
            return d
        n += 1


def oeffentlich(d: bytes) -> bytes:
    """Der öffentliche Teil (65 Byte, 0x04 + x + y)."""
    r = subprocess.run([OPENSSL, 'pkey', '-inform', 'DER', '-pubout', '-outform', 'DER'], input=_KOPF + d + _KURVE, capture_output=True, timeout=20)
    if r.returncode != 0 or len(r.stdout) != 91 or r.stdout[26] != 4:
        raise RuntimeError('Der Schlüssel für die Stiftdaten ließ sich nicht berechnen.')
    return r.stdout[26:]


def kennung(pub: bytes) -> str:
    h = hashlib.sha256(pub).hexdigest().upper()
    return f'{h[:4]}-{h[4:8]}'


def zum_abtippen(d: bytes) -> str:
    """56 Zeichen (A–Z, 2–7) in Vierergruppen; die letzten drei Byte sind eine Prüfsumme gegen Tippfehler."""
    t = base64.b32encode(d + hashlib.sha256(d).digest()[:3]).decode()
    return '-'.join(t[i:i + 4] for i in range(0, len(t), 4))


def fuer_blatt(passwort: str) -> tuple[str, str]:
    """(Schlüssel zum Abtippen, Kennung)."""
    d = geheim(passwort)
    return zum_abtippen(d), kennung(oeffentlich(d))


def fuer_modul(passwort: str) -> dict:
    """Inhalt von DATEI: nur der öffentliche Teil."""
    pub = oeffentlich(geheim(passwort))
    return {'schluessel': base64.b64encode(pub).decode(), 'kennung': kennung(pub)}
