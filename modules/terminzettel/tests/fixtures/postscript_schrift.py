#!/usr/bin/env python3
"""Erzeugt postscript-eingebettete-schrift.ps.gz: ein erfundener Terminzettel als PostScript, wie ihn Druckertreiber schicken.

Alles hier ist für Praxisherz geschrieben, auch die eingebettete Schrift: Jeder Buchstabe ist nur ein Rechteck. Zu lesen ist der Text
deshalb allein über die Zeichennamen der Schrift, nie über Texterkennung. Nachgestellt ist, was solche Ausgaben schwierig macht:
Teilschrift Type 42 (TrueType), eigene Zeichennummern statt ASCII, einzeln gesetzte Buchstaben (xshow) und DSC-Kommentare.

Aufruf: python3 postscript_schrift.py   (schreibt die Datei neu; das Ergebnis ist immer gleich)
"""
from __future__ import annotations

import gzip
import struct
from pathlib import Path

ZIEL = Path(__file__).with_name("postscript-eingebettete-schrift.ps.gz")
ZEILEN = [(60, 790, "TERMINE"), (60, 770, "Testperson Alpha"), (60, 750, "Terminzeitpunkt"), (260, 750, "Termintyp"),
          (60, 730, "Do. 17.09.2026, 08:15"), (260, 730, "Blutabnahme")]
NAMEN = {" ": "space", ",": "comma", ".": "period", ":": "colon"} | {
    str(n): name for n, name in enumerate("zero one two three four five six seven eight nine".split())}
EINHEITEN = 1000
GROESSE = 11


def breite(zeichen: str) -> int:
    return 280 if zeichen in " ,.:" else 560


def rechteck(rechts: int, oben: int) -> bytes:
    """Umriss eines Zeichens: ein Rechteck (vier Punkte auf der Linie)."""
    punkte = [(60, 0), (60, oben), (rechts, oben), (rechts, 0)]
    daten = struct.pack(">hhhhh", 1, 60, 0, rechts, oben) + struct.pack(">HH", 3, 0) + bytes([1] * 4)
    for achse in (0, 1):
        vorher = 0
        for punkt in punkte:
            daten += struct.pack(">h", punkt[achse] - vorher)
            vorher = punkt[achse]
    return daten + b"\0" * (-len(daten) % 4)


def schrift(zeichen: list[str]) -> bytes:
    """Kleinste TrueType-Schrift für Type 42: Zeichen 0 ist das Ersatzzeichen, danach kommen die übergebenen der Reihe nach."""
    umrisse = [rechteck(440, 700)] + [b"" if z == " " else rechteck(breite(z) - 60, 700 if z.isupper() or z.isdigit() else 500) for z in zeichen]
    weiten = [560] + [breite(z) for z in zeichen]
    stellen = [0]
    for umriss in umrisse:
        stellen.append(stellen[-1] + len(umriss))
    anzahl = len(umrisse)
    tabellen = {
        b"glyf": b"".join(umrisse),
        b"head": struct.pack(">IIIIHHqqhhhhHHhhh", 0x10000, 0x10000, 0, 0x5F0F3CF5, 3, EINHEITEN, 0, 0, 0, 0, 500, 700, 0, 8, 2, 1, 0),
        b"hhea": struct.pack(">IhhhHhhhhhhhhhhhH", 0x10000, 800, -200, 0, 560, 0, 0, 500, 1, 0, 0, 0, 0, 0, 0, 0, anzahl),
        b"hmtx": b"".join(struct.pack(">Hh", weite, 60) for weite in weiten),
        b"loca": b"".join(struct.pack(">I", stelle) for stelle in stellen),
        b"maxp": struct.pack(">I14H", 0x10000, anzahl, 4, 1, 0, 0, 1, 0, 0, 0, 0, 0, 0, 0, 0),
    }
    verzeichnis, inhalt = b"", b""
    beginn = 12 + 16 * len(tabellen)
    for name, daten in sorted(tabellen.items()):
        voll = daten + b"\0" * (-len(daten) % 4)
        summe = sum(struct.unpack(f">{len(voll) // 4}I", voll)) & 0xFFFFFFFF
        verzeichnis += name + struct.pack(">III", summe, beginn + len(inhalt), len(daten))
        inhalt += voll
    return struct.pack(">IHHHH", 0x10000, len(tabellen), 64, 2, 32) + verzeichnis + inhalt


def postscript() -> bytes:
    zeichen = sorted({z for _, _, text in ZEILEN for z in text})
    nummer = {z: 33 + 2 * i for i, z in enumerate(reversed(zeichen))}      # absichtlich nicht ASCII
    name = {z: NAMEN.get(z, z) for z in zeichen}
    roh = schrift(zeichen).hex()
    aus = ["%!PS-Adobe-3.0", "%%Title: (Terminzettel, erfunden)", "%%Creator: (Praxisherz, Testdatei)", "%%DocumentData: Clean7Bit", "%%LanguageLevel: 3",
           "%%Pages: 1", "%%BoundingBox: 0 0 595 842", "%%EndComments", "%%BeginProlog",
           "/zeile { 4 2 roll moveto xshow } bind def   % x y (Text) [Weiten] zeile", "%%EndProlog", "%%Page: 1 1", "%%BeginPageSetup",
           "<< /PageSize [595 842] >> setpagedevice", "10 dict begin", "/FontName /PHTEST+Rechtecke def", "/FontType 42 def", "/PaintType 0 def",
           "/FontMatrix [1 0 0 1 0 0] def", "/FontBBox [0 0 0.5 0.7] def", "/Encoding 256 array 0 1 255 { 1 index exch /.notdef put } for"]
    aus += [f"dup {nummer[z]} /{name[z]} put" for z in zeichen]
    aus += ["def", f"/CharStrings {len(zeichen) + 1} dict dup begin", "/.notdef 0 def"]
    aus += [f"/{name[z]} {i} def" for i, z in enumerate(zeichen, start=1)]
    aus += ["end def", "/sfnts [<"] + [roh[i:i + 120] for i in range(0, len(roh), 120)] + [">] def", "FontName currentdict end definefont pop", "%%EndPageSetup",
            f"/PHTEST+Rechtecke findfont {GROESSE} scalefont setfont"]
    for x, y, text in ZEILEN:
        kodiert = "".join(f"{nummer[z]:02x}" for z in text)
        weiten = " ".join(f"{breite(z) * GROESSE / EINHEITEN:g}" for z in text)
        aus.append(f"{x} {y} <{kodiert}> [{weiten}] zeile")
    return ("\n".join([*aus, "showpage", "%%Trailer", "%%EOF"]) + "\n").encode("ascii")


if __name__ == "__main__":
    ZIEL.write_bytes(gzip.compress(postscript(), mtime=0))
