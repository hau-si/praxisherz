"""Schwarzweißbilder in Druckerbefehle für Epson-Bondrucker übersetzen.

Zwei Wege, beide ohne Skalierung durch den Drucker und ohne Ablage im Speicher des Druckers:

* ``raster``: ein Bild im normalen Druckmodus (GS v 0), z. B. das Praxislogo oder der Absage-Block.
* ``seitenbild``: ein Bild an fester Stelle im Seitenmodus (ESC *), für den Kalender-QR neben dem Termintext.

Ein Bildpunkt mit dem Wert 0 (schwarz) wird gedruckt, alles andere bleibt weiß.
"""
from __future__ import annotations

from PIL import Image

RASTER_BREITE_MAX = 384     # größte Breite, die beide Druckermodelle als Raster annehmen
RASTER_HOEHE_MAX = 4096
SEITEN_HOEHE = 2400         # Höhe des Seitenpuffers in Punkten
STREIFEN = 24               # ESC * mit 24 Punkten je Spalte
SEITENBREITEN = (420, 576)  # TM-m10 (58 mm) und TM-m30III (80 mm)


def _zwei_bytes(wert: int) -> bytes:
    return wert.to_bytes(2, "little")


def _punkte(bild: Image.Image, breite: int, hoehe: int) -> bytes:
    """Bild auf weißen Grund der Größe breite × hoehe legen und als Bitfolge liefern (1 = Punkt drucken)."""
    grund = Image.new("1", (breite, hoehe), 1)
    grund.paste(bild, (0, 0))
    # Pillow legt im Modus „1“ weiß als 1 ab; der Drucker erwartet 1 für schwarz.
    return bytes(byte ^ 0xFF for byte in grund.tobytes())


def raster(bild: Image.Image) -> bytes:
    """GS v 0 im Standardmodus. Die Zeilen werden auf volle Bytes mit weißen Punkten aufgefüllt."""
    if bild.mode != "1":
        raise ValueError("nur Schwarzweißbilder (Modus 1)")
    breite, hoehe = bild.size
    if not (0 < breite <= RASTER_BREITE_MAX and 0 < hoehe <= RASTER_HOEHE_MAX):
        raise ValueError("Bild leer oder zu groß für das Raster")
    zeilenbytes = -(-breite // 8)
    kopf = b"\x1d\x76\x30\x00" + _zwei_bytes(zeilenbytes) + _zwei_bytes(hoehe)
    return kopf + _punkte(bild, zeilenbytes * 8, hoehe)


def seitenbild(bild: Image.Image, x: int, y: int = 0, *, seitenbreite: int = 420) -> bytes:
    """Bild im Seitenmodus an Punkt (x, y) setzen, in waagerechten Streifen von 24 Punkten Höhe.

    Jeder Streifen wird mit ESC $ (waagerecht) und GS $ (senkrecht) platziert. Die senkrechte Angabe meint bei
    ESC * die unterste Punktzeile des Streifens, daher steht dort Oberkante + 23. GS v 0 taugt im Seitenmodus nicht.
    """
    if bild.mode != "1" or not (0 < bild.width <= RASTER_BREITE_MAX and 0 < bild.height <= RASTER_BREITE_MAX):
        raise ValueError("Bild leer oder zu groß für den Seitenmodus")
    passt = seitenbreite in SEITENBREITEN and 0 <= x <= seitenbreite - bild.width and 0 <= y <= SEITEN_HOEHE - bild.height - (STREIFEN - 1)
    if not passt:
        raise ValueError("Bild läge außerhalb der Seite")
    befehle = bytearray()
    for oben in range(0, bild.height, STREIFEN):
        streifen = bild.crop((0, oben, bild.width, min(oben + STREIFEN, bild.height)))
        # Gekippt wird aus jeder Bildspalte eine Zeile mit genau drei Bytes – so, wie ESC * sie erwartet.
        spalten = streifen.transpose(Image.Transpose.TRANSPOSE)
        befehle += b"\x1b$" + _zwei_bytes(x)
        befehle += b"\x1d$" + _zwei_bytes(y + oben + STREIFEN - 1)
        befehle += b"\x1b*\x21" + _zwei_bytes(bild.width)
        befehle += _punkte(spalten, STREIFEN, bild.width)
    return bytes(befehle)
