"""Gemeinsame Hilfen der Terminzettel-Tests: Modul laden, erfundene Belege bauen, ESC/POS-Seitenmodus zurücklesen.

Alle Namen und Termine sind erfunden.
"""
from __future__ import annotations

import importlib.util
import shutil
import sys
from dataclasses import dataclass, field
from pathlib import Path

MODUL = Path(__file__).resolve().parents[1]
LIB = MODUL / "lib"
if str(LIB) not in sys.path:
    sys.path.insert(0, str(LIB))

import terminzettel as tz  # noqa: E402

KOPF = "Terminzeitpunkt              Termintyp"


def beleg(*zeilen: str, patient: str = "Max Mustermann") -> str:
    """Terminliste im Aufbau von T2med (DIN A6) als Text."""
    return "\n".join(["TERMINE", patient, KOPF, *zeilen]) + "\n"


EIN_TERMIN = beleg("Mi. 14.10.2026, 08:15 Blutabnahme")


def hat(*module: str) -> bool:
    return all(importlib.util.find_spec(name) is not None for name in module)


def programme(*namen: str) -> bool:
    return all(shutil.which(name) for name in namen)


def mit_echten_pfaden(original):
    """Ersatz für tz.programm: Die Tests laufen nicht unbedingt mit /usr/bin; Programm per PATH suchen."""
    def aufruf(befehl, **optionen):
        return original([shutil.which(befehl[0]) or befehl[0], *befehl[1:]], **optionen)
    return aufruf


# --- kleines PDF mit Helvetica-Text --------------------------------------------------------------------------------

def pdf(zeilen: list[tuple[int, int, str]] | None = None) -> bytes:
    """Einseitiges A4-PDF; jede Zeile als (x, y, Text) in 11 pt Helvetica. Ohne Angabe: der Beleg EIN_TERMIN."""
    if zeilen is None:
        zeilen = [(60, 790, "TERMINE"), (60, 770, "Max Mustermann"), (60, 750, KOPF),
                  (60, 730, "Mi. 14.10.2026, 08:15 Blutabnahme")]
    inhalt = "".join(f"BT /F1 11 Tf {x} {y} Td ({text}) Tj ET\n" for x, y, text in zeilen).encode("latin-1")
    teile = [
        b"<< /Type /Catalog /Pages 2 0 R >>",
        b"<< /Type /Pages /Count 1 /Kids [3 0 R] >>",
        b"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>",
        b"<< /Length " + str(len(inhalt)).encode() + b" >>\nstream\n" + inhalt + b"endstream",
        b"<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>",
    ]
    ausgabe = bytearray(b"%PDF-1.4\n")
    stellen = []
    for nummer, teil in enumerate(teile, start=1):
        stellen.append(len(ausgabe))
        ausgabe += b"%d 0 obj\n%s\nendobj\n" % (nummer, teil)
    verzeichnis = len(ausgabe)
    ausgabe += b"xref\n0 %d\n0000000000 65535 f \n" % (len(teile) + 1)
    ausgabe += b"".join(b"%010d 00000 n \n" % stelle for stelle in stellen)
    ausgabe += b"trailer\n<< /Root 1 0 R /Size %d >>\nstartxref\n%d\n%%%%EOF\n" % (len(teile) + 1, verzeichnis)
    return bytes(ausgabe)


def postscript() -> bytes:
    """Derselbe Beleg wie pdf(), als PostScript (so druckt der Mac)."""
    zeilen = [(60, 790, "TERMINE"), (60, 770, "Max Mustermann"), (60, 750, KOPF), (60, 730, "Mi. 14.10.2026, 08:15 Blutabnahme")]
    befehle = "".join(f"{x} {y} moveto ({text}) show\n" for x, y, text in zeilen)
    return ("%!PS-Adobe-3.0\n/Helvetica findfont 11 scalefont setfont\n" + befehle + "showpage\n").encode("latin-1")


# --- ESC/POS-Seitenmodus zurücklesen -------------------------------------------------------------------------------

@dataclass
class Schrift:
    x: int
    y: int          # unterste Punktzeile der Zeichen
    groesse: int    # Wert von GS !
    text: bytes


@dataclass
class Streifen:
    x: int
    unten: int      # unterste Punktzeile des 24 Punkte hohen Streifens
    art: int        # Wert hinter ESC *
    spalten: bytes  # je Bildspalte drei Bytes, oberstes Bit oben


@dataclass
class Seite:
    von: int        # Lage im Bon (Bytes)
    bis: int
    breite: int
    hoehe: int
    richtung: int
    texte: list[Schrift] = field(default_factory=list)
    streifen: list[Streifen] = field(default_factory=list)

    def bild(self):
        """Nur die Grafik der Seite (Druckerschrift fehlt) als 1-Bit-Bild."""
        from PIL import Image
        bild = Image.new("1", (self.breite, self.hoehe), 1)
        for s in self.streifen:
            for spalte in range(len(s.spalten) // 3):
                bits = int.from_bytes(s.spalten[spalte * 3:spalte * 3 + 3], "big")
                for zeile in range(24):
                    y = s.unten - 23 + zeile
                    if bits & (1 << (23 - zeile)) and 0 <= y < self.hoehe:
                        bild.putpixel((s.x + spalte, y), 0)
        return bild

    def qr(self):
        """Der Bildbereich als quadratischer Ausschnitt (QR samt Ruhezone)."""
        erste = self.streifen[0]
        breite = len(erste.spalten) // 3
        assert all(s.x == erste.x and len(s.spalten) == len(erste.spalten) for s in self.streifen), "Streifen nicht bündig"
        return self.bild().crop((erste.x, 0, erste.x + breite, breite))


def _zahl(daten: bytes, stelle: int) -> int:
    return int.from_bytes(daten[stelle:stelle + 2], "little")


def _seite_lesen(bon: bytes, beginn: int) -> Seite:
    """Einen Seitenmodus-Block ab `beginn` lesen, bis zum Seitenvorschub (FF)."""
    assert bon[beginn + 4:beginn + 8] == b"\x1bL\x1bT", "Seitenmodus fehlt"
    assert bon[beginn + 9:beginn + 11] == b"\x1bW", "Druckbereich fehlt"
    assert _zahl(bon, beginn + 11) == 0 and _zahl(bon, beginn + 13) == 0
    seite = Seite(beginn, 0, _zahl(bon, beginn + 15), _zahl(bon, beginn + 17), bon[beginn + 8])
    stand = {"x": 0, "y": 0, "groesse": 0}
    text = bytearray()
    i = beginn + 19
    while bon[i] != 0x0C:
        befehl = bon[i:i + 2]
        if befehl in (b"\x1d!", b"\x1b$", b"\x1d$", b"\x1b*") and text:
            seite.texte.append(Schrift(stand["x"], stand["y"], stand["groesse"], bytes(text)))
            text.clear()
        if befehl == b"\x1d!":
            stand["groesse"], i = bon[i + 2], i + 3
        elif befehl == b"\x1b$":
            stand["x"], i = _zahl(bon, i + 2), i + 4
        elif befehl == b"\x1d$":
            stand["y"], i = _zahl(bon, i + 2), i + 4
        elif befehl == b"\x1b*":
            spalten = _zahl(bon, i + 3)
            seite.streifen.append(Streifen(stand["x"], stand["y"], bon[i + 2], bon[i + 5:i + 5 + 3 * spalten]))
            i += 5 + 3 * spalten
        else:
            assert bon[i] not in (0x1B, 0x1D), f"unerwarteter Befehl an Stelle {i}"
            text.append(bon[i])
            i += 1
    if text:
        seite.texte.append(Schrift(stand["x"], stand["y"], stand["groesse"], bytes(text)))
    seite.bis = i + 1
    return seite


def seiten(bon: bytes) -> list[Seite]:
    """Alle Seitenmodus-Blöcke des Bons. Erwartet wird genau der Aufbau, den der Druckdienst erzeugt."""
    gefunden: list[Seite] = []
    beginn = bon.find(b"\x1dP\xcb\xcb")
    while beginn >= 0:
        gefunden.append(_seite_lesen(bon, beginn))
        beginn = bon.find(b"\x1dP\xcb\xcb", gefunden[-1].bis)
    return gefunden


def qr_lesen(bild) -> bytes | None:
    import zxingcpp
    treffer = zxingcpp.read_barcode(bild.convert("L"))
    return treffer.bytes if treffer else None


__all__ = ["tz", "beleg", "EIN_TERMIN", "KOPF", "hat", "programme", "mit_echten_pfaden", "pdf", "postscript", "seiten", "qr_lesen"]
