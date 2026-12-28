#!/usr/bin/env python3
"""Nachbau von systemd-creds für die Tests: ein Schlüssel je „Server“ (Datei FAKE_CREDS_SCHLUESSEL), Name geprüft, Veränderung erkannt.
FAKE_CREDS_AUS=1: der Schlüsselspeicher ist nicht benutzbar."""
import base64
import hashlib
import hmac
import os
import secrets
import sys

was, args = sys.argv[1], sys.argv[2:]
name = next(a.split('=', 1)[1] for a in args if a.startswith('--name='))
if os.environ.get('FAKE_CREDS_AUS') == '1' or args[-2:] != ['-', '-'] or (was == 'encrypt' and '--with-key=host' not in args):
    sys.exit(1)
schluessel = os.environ.get('FAKE_CREDS_SCHLUESSEL', 'server-1').encode()


def strom(salz: bytes, n: int) -> bytes:
    return b''.join(hashlib.sha256(schluessel + salz + bytes([i])).digest() for i in range(n // 32 + 1))[:n]


daten = sys.stdin.buffer.read()
if was == 'encrypt':
    salz = secrets.token_bytes(16)
    c = bytes(a ^ b for a, b in zip(daten, strom(salz, len(daten)), strict=True))
    print(base64.b64encode(salz + hmac.digest(schluessel, name.encode() + salz + c, 'sha256') + c).decode())
else:
    roh = base64.b64decode(daten)
    salz, siegel, c = roh[:16], roh[16:48], roh[48:]
    if not hmac.compare_digest(siegel, hmac.digest(schluessel, name.encode() + salz + c, 'sha256')):
        sys.exit('Failed to decrypt')
    sys.stdout.buffer.write(bytes(a ^ b for a, b in zip(c, strom(salz, len(c)), strict=True)))
