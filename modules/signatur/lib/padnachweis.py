"""Stiftdaten der Unterschrift (biometrisch, .sdb) verschlüsselt ins PDF: Das Dokument trägt seinen Nachweis selbst, auf dem Server bleibt nichts Lesbares.

Verschlüsselt wird mit dem öffentlichen Teil des Schlüssels vom Schlüsselblatt (Basis: core/lib/praxisherz/stiftschluessel.py). Lesen kann es nur, wer das Blatt hat;
die Seite dafür rechnet im Browser (public/assets/stiftdaten.js). Format „praxisherz-stiftdaten-1“, eine JSON-Datei ohne Verschachtelung als Anhang im PDF:
  empfaenger, einmal = öffentliche Punkte (P-256, 65 Byte); schluessel = HKDF-SHA256(ECDH, ohne Salz, info = format | einmal | empfaenger);
  daten = AES-256-GCM(JSON mit Vorgang, Text und Unterschriften, AAD = format); alles base64. pruefsumme = gekürzte SHA-256 der ersten Stiftdaten.
Ab Werk an; abschalten lässt es sich in den Einstellungen des Moduls („stift_im_pdf“ = 0). Klappt etwas nicht, bleiben die Stiftdaten wie bisher beim Vorgang liegen."""
from __future__ import annotations

import base64
import hashlib
import json
import os
import sqlite3

SCHLUESSEL = os.environ.get('PRAXISHERZ_STIFTDATEN', '/var/lib/praxisherz/sicherung/stiftdaten.json')
FORMAT = 'praxisherz-stiftdaten-1'
NAME = 'unterschriftsdaten.json'
ENDUNG = '.nachweis'


def _b(roh: bytes) -> str:
    return base64.b64encode(roh).decode()


def kurz(roh: bytes) -> str:
    h = hashlib.sha256(roh).hexdigest()
    return h[:16] + '…' + h[-8:]


def schluessel(c) -> dict | None:
    """{'pub': 65 Byte, 'kennung': …}, wenn das Einbetten nicht abgeschaltet und die Sicherung eingerichtet ist, sonst None."""
    try:
        an = c.execute("SELECT wert FROM einstellungen WHERE schluessel='stift_im_pdf'").fetchone()
        if an and an[0] == '0':
            return None
        with open(SCHLUESSEL, encoding='utf-8') as fh:
            d = json.load(fh)
        pub = base64.b64decode(d['schluessel'], validate=True)
        return {'pub': pub, 'kennung': str(d['kennung'])[:20]} if len(pub) == 65 and pub[0] == 4 else None
    except (sqlite3.Error, OSError, ValueError, KeyError, TypeError):
        return None


def verschluesseln(pub: bytes, kennung: str, inhalt: dict, pruefsumme: str) -> bytes:
    from cryptography.hazmat.primitives import hashes, serialization
    from cryptography.hazmat.primitives.asymmetric import ec
    from cryptography.hazmat.primitives.ciphers.aead import AESGCM
    from cryptography.hazmat.primitives.kdf.hkdf import HKDF
    empf = ec.EllipticCurvePublicKey.from_encoded_point(ec.SECP256R1(), pub)      # lehnt Punkte neben der Kurve ab
    eigen = ec.generate_private_key(ec.SECP256R1())
    einmal = eigen.public_key().public_bytes(serialization.Encoding.X962, serialization.PublicFormat.UncompressedPoint)
    k = HKDF(algorithm=hashes.SHA256(), length=32, salt=None, info=FORMAT.encode() + einmal + pub).derive(eigen.exchange(ec.ECDH(), empf))
    nonce = os.urandom(12)
    daten = AESGCM(k).encrypt(nonce, json.dumps(inhalt, ensure_ascii=False).encode(), FORMAT.encode())
    return json.dumps({'format': FORMAT, 'kennung': kennung, 'pruefsumme': pruefsumme, 'empfaenger': _b(pub), 'einmal': _b(einmal), 'nonce': _b(nonce),
                       'daten': _b(daten)}, separators=(',', ':')).encode()


def _lesen(pfad: str) -> bytes | None:
    try:
        with open(pfad, 'rb') as fh:
            return fh.read()
    except FileNotFoundError:
        return None


def fertig(ordner: str, vid: int) -> dict | None:
    """Schon verschlüsselter Nachweis des Vorgangs: {'roh', 'kennung', 'pruefsumme'}."""
    roh = _lesen(os.path.join(ordner, f'{vid}{ENDUNG}'))
    try:
        d = json.loads(roh) if roh else None
        return {'roh': roh, 'kennung': d['kennung'], 'pruefsumme': d['pruefsumme']} if d and d['format'] == FORMAT else None
    except (ValueError, KeyError, TypeError):
        return None


def anlegen(c, v, ordner: str, pad: str, zweite: str) -> dict | None:
    """Stiftdaten des Vorgangs verschlüsselt neben das PDF legen. Liefert den Nachweis wie fertig() oder None (aus, kein Schlüssel, keine Stiftdaten)."""
    vid = int(v['id'])
    erste = _lesen(os.path.join(ordner, f'{vid}.sdb'))
    if erste is None:
        return fertig(ordner, vid)      # schon verschlüsselt, das PDF entsteht noch einmal
    s = schluessel(c)
    if s is None:
        return None
    unterschriften = [{'wer': 'Patient', 'sha256': hashlib.sha256(erste).hexdigest(), 'sdb': _b(erste)}]
    andere = _lesen(os.path.join(ordner, f'{vid}-2.sdb')) if zweite else None
    if andere is not None:
        unterschriften.append({'wer': zweite, 'sha256': hashlib.sha256(andere).hexdigest(), 'sdb': _b(andere)})
    spalten = v.keys()
    inhalt = {'vorgang': vid, 'zeit': int(v['unterschrieben'] or 0), 'titel': v['titel'], 'patient': v['patient'],
              'geburtsdatum': v['geburtsdatum'] if 'geburtsdatum' in spalten else '', 'pad': pad, 'text': v['text'], 'unterschriften': unterschriften}
    roh = verschluesseln(s['pub'], s['kennung'], inhalt, kurz(erste))
    ziel = os.path.join(ordner, f'{vid}{ENDUNG}')
    with open(os.open(ziel + '.tmp', os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600), 'wb') as fh:
        fh.write(roh)
        fh.flush()
        os.fsync(fh.fileno())      # danach verschwinden die offenen Stiftdaten: Das hier ist dann das einzige Exemplar
    os.replace(ziel + '.tmp', ziel)
    return fertig(ordner, vid)


def offene_weg(ordner: str, vid: int) -> None:
    """Die lesbaren Stiftdaten entfernen, wenn PDF und verschlüsselter Nachweis liegen."""
    for name in (f'{vid}.sdb', f'{vid}-2.sdb'):
        try:
            os.unlink(os.path.join(ordner, name))
        except FileNotFoundError:
            pass


def reste_weg(ordner: str) -> int:
    """Beim Start des Dienstes: lesbare Stiftdaten entfernen, die ein Abbruch zwischen PDF und Löschen übrig ließ. Neuere als der Nachweis bleiben (noch einmal unterschrieben)."""
    n = 0
    for name in os.listdir(ordner) if os.path.isdir(ordner) else []:
        vid = name[:-len(ENDUNG)]
        if not name.endswith(ENDUNG) or not vid.isdigit():
            continue
        offen = [p for p in (os.path.join(ordner, f'{vid}{e}') for e in ('.sdb', '-2.sdb')) if os.path.isfile(p)]
        zeit = os.stat(os.path.join(ordner, name)).st_mtime_ns
        pdf = os.path.join(ordner, f'{vid}.pdf')
        if offen and os.path.isfile(pdf) and os.stat(pdf).st_mtime_ns >= zeit and all(os.stat(p).st_mtime_ns < zeit for p in offen):
            offene_weg(ordner, int(vid))
            n += 1
    return n
