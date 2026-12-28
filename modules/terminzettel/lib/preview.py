#!/usr/bin/env python3
"""Vorschau des Terminbons: dieselben ESC/POS-Daten wie beim Druck, als PNG-Bild.

Eingabe (stdin, JSON): {"overlay": {...Webeinstellungen...}, "quelle": "t2med"|"kalender" und "zahl" der Termine (freiwillig)}
Ausgabe (stdout): eine JSON-Zeile mit Hinweisen, danach PNG (oder ESC/POS bei "format": "escpos"). Es werden nur Beispieldaten verwendet, keine Patientendaten.
"""
from __future__ import annotations

from datetime import date, timedelta
import io
import json
from pathlib import Path
import sys
import time as clock

sys.path.insert(0, str(Path(__file__).resolve().parent))
import auftraege  # noqa: E402
import terminzettel as app  # noqa: E402

try:
    import tomllib
except ModuleNotFoundError:  # pragma: no cover
    import tomli as tomllib  # type: ignore

FONT_DIR = Path("/usr/share/fonts/truetype/dejavu")
LINE_SPACING = 34  # Epson-Standard 1/6 Zoll bei 203 dpi
WEEKDAYS = ("Mo", "Di", "Mi", "Do", "Fr", "Sa", "So")


def sample_rows(zahl: int = 3, today: date | None = None) -> list[tuple[date, str, str]]:
    """Erfundene Termine in den nächsten Wochen."""
    today = today or date.today()
    first, second = today + timedelta(days=7), today + timedelta(days=21)
    rows = [(first, "09:00", "Kontrolle Blutdruck"), (first, "09:30", "Labor nüchtern"), (second, "14:15", "Lungenfunktion")]
    while len(rows) < zahl:
        rows.append((rows[-1][0] + timedelta(days=7), ("10:20", "08:40", "11:05")[len(rows) % 3], ("Verbandwechsel", "Impfung", "Kontrolle")[len(rows) % 3]))
    return rows[:max(1, zahl)]


def sample_text(today: date | None = None, zahl: int = 3) -> str:
    """Künstlicher Terminzettel im T2med-Format mit Terminen in den nächsten Wochen."""
    rows = sample_rows(zahl, today)
    lines = ["TERMINE", "Erika Musterfrau", "Terminzeitpunkt          Termintyp"]
    for day, time, kind in rows:
        lines.append(f"{WEEKDAYS[day.weekday()]}. {day:%d.%m.%Y}, {time}  {kind}")
    return "\n".join(lines) + "\n"


def sample_auftrag(zahl: int, today: date | None = None) -> dict:
    """Derselbe Zettel als Auftrag des Kalenders, mit erfundenem Link für die nächsten Termine."""
    rows = sample_rows(zahl, today)
    codes = [f"Beispiel{nr:02d}Beispiel{nr:02d}ABCDEF"[:26] for nr in range(1, min(8, len(rows)) + 1)]
    termine = [{"tag": day.isoformat(), "uhr": time, "art": ""} for day, time, _ in rows]
    return {"termine": termine, "hinweise": [], "format": 1, "drucker": "bon", "breite": 80, "zeit": int(clock.time()),
            "link": {"adresse": "https://www.example.org/?pt#" + ".".join(codes), "art": "aendern", "termine": len(codes)}}


def bon_daten(cfg: dict, quelle: str, zahl: int, text: str | None = None) -> bytes:
    if quelle != "kalender":
        return app.render_escpos(app.parse_t2med(text or sample_text(zahl=zahl)), cfg)
    auftrag = sample_auftrag(zahl)
    liste, _, _, hinweise = auftraege.ticket(auftrag)
    cfg["layout"]["show_patient"] = False
    cfg["termin_link"] = auftraege.link(auftrag["link"], zahl)
    return app.render_escpos(liste, cfg, hinweise)


def build_config(overlay: dict, zahl: int = 3) -> dict:
    cfg = tomllib.loads((Path(__file__).resolve().parent / "config.toml").read_text(encoding="utf-8"))
    cfg = app.apply_overlay(cfg, overlay, printing=False)
    if isinstance(cfg.get("urlaub"), dict):   # Vorschau mit erfundenen Beispielen statt der echten Öffnungszeiten
        heute = date.today() + timedelta(days=7 * max(0, zahl - 3))   # der Urlaub beginnt nach dem letzten Beispieltermin (sample_rows)
        cfg["urlaub"]["paket"] = [{"art": "urlaub", "von": (heute + timedelta(days=28)).isoformat(), "bis": (heute + timedelta(days=41)).isoformat(),
                                   "vertretung": [{"praxen": [{"name": "Praxis Dr. Muster", "strasse": "Nebenstraße 2", "ort": "Beispielstadt", "telefon": "0123 456780"}]}]}]
    return cfg


class Interpreter:
    """Gerade so viel ESC/POS, wie der Terminzettel erzeugt (Standard- und Seitenmodus)."""

    def __init__(self, page_width: int):
        from PIL import Image, ImageDraw, ImageFont
        self.Image, self.ImageDraw = Image, ImageDraw
        self.fonts = {False: ImageFont.truetype(str(FONT_DIR / "DejaVuSansMono.ttf"), 20),
                      True: ImageFont.truetype(str(FONT_DIR / "DejaVuSansMono-Bold.ttf"), 20)}
        self.width = page_width
        self.rows: list = []          # fertige Bildstreifen
        self.reset()
        self.line: list = []          # (Text, Breite, Höhe, fett) der aktuellen Zeile
        self.page = None              # Seitenmodus: [Bild, x, y]
        self.cut = False

    def reset(self):
        self.align, self.bold, self.size, self.font_b = 0, False, (1, 1), False

    def cell(self):
        return (9, 17) if self.font_b else (12, 24)

    def glyphs(self, text: str, size, bold: bool):
        cw, ch = self.cell()
        base = self.Image.new("L", (max(1, len(text) * cw), ch), 255)
        draw = self.ImageDraw.Draw(base)
        for index, char in enumerate(text):
            draw.text((index * cw + cw / 2, ch / 2 + 1), char, fill=0, font=self.fonts[bold], anchor="mm")
        return base.resize((base.width * size[0], base.height * size[1]), self.Image.NEAREST)

    def flush_line(self):
        if not self.line:
            self.rows.append(self.Image.new("L", (self.width, LINE_SPACING), 255))
            return
        # Wie der Drucker: was über den Papierrand ginge, steht in der nächsten Zeile.
        cw = self.cell()[0]
        rows, row, used = [], [], 0
        for text, size, bold in self.line:
            while text:
                room = max(1, (self.width - used) // (cw * size[0]))
                part, text = text[:room], text[room:]
                row.append((part, size, bold)); used += len(part) * cw * size[0]
                if text:
                    rows.append(row); row, used = [], 0
        rows.append(row)
        if len(rows) > 1:
            align, self.line = self.align, []
            for part in rows:
                self.line = part; self.flush_line()
            self.align = align
            return
        images = [self.glyphs(t, s, b) for t, s, b in self.line]
        height = max(LINE_SPACING, max(i.height for i in images) + 6)
        strip = self.Image.new("L", (self.width, height), 255)
        total = sum(i.width for i in images)
        x = 0 if self.align == 0 else (self.width - total) // 2 if self.align == 1 else self.width - total
        x = max(0, x)
        for image in images:
            strip.paste(image, (x, height - image.height - 3))
            x += image.width
        self.rows.append(strip)
        self.line = []

    def text(self, raw: bytes):
        text = raw.decode("cp858", "replace")
        if self.page is not None:
            image = self.glyphs(text, self.size, self.bold)
            canvas, x, y = self.page
            # Im Seitenmodus bezeichnet y die unterste Punktzeile der Zeichen.
            canvas.paste(image, (x, y - image.height + 1))
            self.page[1] = x + image.width
        else:
            self.line.append((text, self.size, self.bold))

    def bitimage(self, width: int, data: bytes):
        canvas, x, y = self.page or (None, 0, 0)
        strip = self.Image.new("L", (width, 24), 255)
        pixels = strip.load()
        for column in range(width):
            for part in range(3):
                value = data[column * 3 + part]
                for bit in range(8):
                    if value & (0x80 >> bit):
                        pixels[column, part * 8 + bit] = 0
        if canvas is not None:
            canvas.paste(strip, (x, y - 23))

    def raster(self, row_bytes: int, height: int, data: bytes):
        """GS v 0 im Standardmodus (Logo): gesetzte Bits sind schwarz, Ausrichtung wie beim Text."""
        if self.page is not None or not row_bytes or not height:
            return
        if self.line:
            self.flush_line()
        width = row_bytes * 8
        image = self.Image.frombytes("1", (width, height), bytes(b ^ 0xFF for b in data[:row_bytes * height])).convert("L")
        strip = self.Image.new("L", (self.width, height), 255)
        x = 0 if self.align == 0 else (self.width - width) // 2 if self.align == 1 else self.width - width
        strip.paste(image, (max(0, x), 0))
        self.rows.append(strip)

    def run(self, data: bytes):
        i, n, pending = 0, len(data), bytearray()

        def take():
            nonlocal pending
            if pending:
                self.text(bytes(pending))
                pending = bytearray()

        while i < n:
            b = data[i]
            if b >= 0x20 and b != 0x7f:
                pending.append(b); i += 1; continue
            take()
            if b == 0x0a:
                if self.page is None:
                    self.flush_line()
                i += 1
            elif b == 0x0c:  # Seite drucken, zurück in den Standardmodus
                if self.page is not None:
                    canvas = self.page[0]
                    strip = self.Image.new("L", (self.width, canvas.height), 255)
                    strip.paste(canvas, (0, 0))
                    self.rows.append(strip)
                    self.page = None
                i += 1
            elif b == 0x1b and i + 1 < n:
                c = data[i + 1]
                if c == ord("@"):
                    self.reset(); i += 2
                elif c in (ord("t"), ord("M"), ord("a"), ord("E"), ord("T")):
                    arg = data[i + 2]
                    if c == ord("M"): self.font_b = arg == 1
                    if c == ord("a"): self.align = arg
                    if c == ord("E"): self.bold = arg == 1
                    i += 3
                elif c == ord("L"):
                    i += 2
                elif c == ord("W"):
                    dx = int.from_bytes(data[i + 6:i + 8], "little"); dy = int.from_bytes(data[i + 8:i + 10], "little")
                    self.page = [self.Image.new("L", (dx, dy), 255), 0, 0]
                    i += 10
                elif c == ord("$"):
                    if self.page is not None:
                        self.page[1] = int.from_bytes(data[i + 2:i + 4], "little")
                    i += 4
                elif c == ord("*"):
                    width = int.from_bytes(data[i + 3:i + 5], "little")
                    self.bitimage(width, data[i + 5:i + 5 + width * 3])
                    i += 5 + width * 3
                else:
                    i += 2
            elif b == 0x1d and i + 1 < n:
                c = data[i + 1]
                if c == ord("!"):
                    v = data[i + 2]; self.size = ((v >> 4) + 1, (v & 0x0f) + 1); i += 3
                elif c == ord("$"):
                    if self.page is not None:
                        self.page[2] = int.from_bytes(data[i + 2:i + 4], "little")
                    i += 4
                elif c == ord("P"):
                    i += 4
                elif c == ord("V"):
                    self.cut = True; i += 3
                elif c == ord("v") and data[i + 2] == ord("0"):
                    row_bytes = int.from_bytes(data[i + 4:i + 6], "little"); height = int.from_bytes(data[i + 6:i + 8], "little")
                    self.raster(row_bytes, height, data[i + 8:i + 8 + row_bytes * height])
                    i += 8 + row_bytes * height
                else:
                    i += 2
            else:
                i += 1
        take()
        if self.line:
            self.flush_line()

    def png(self) -> bytes:
        margin = 18
        height = sum(r.height for r in self.rows) + 2 * margin
        paper = self.Image.new("L", (self.width + 2 * margin, height), 255)
        y = margin
        for row in self.rows:
            paper.paste(row, (margin, y)); y += row.height
        if self.cut:
            draw = self.ImageDraw.Draw(paper)
            for x in range(0, paper.width, 12):
                draw.line([(x, height - 4), (x + 6, height - 4)], fill=120, width=2)
        out = io.BytesIO()
        paper.save(out, "PNG", optimize=True)   # 8 Bit Graustufen: der Browser verkleinert die Vorschau glatt, Buchstaben bleiben lesbar
        return out.getvalue()


def render_preview(overlay: dict, text: str | None = None, quelle: str = "t2med", zahl: int = 3) -> tuple[bytes, list[str]]:
    cfg = build_config(overlay, zahl)
    notes = []
    stderr, sys.stderr = sys.stderr, io.StringIO()
    try:
        payload = bon_daten(cfg, quelle, zahl, text)
        message = sys.stderr.getvalue()
        if "calendar QR" in message and app.cfg_bool(cfg.get("calendar_qr", {}), "enabled", False):
            if "too large" in message:
                notes.append("Der Kalender-QR passt in dieser Größe nicht auf den Bon (zu viele Module für die Druckpunkte). Bitte eine größere QR-Größe, eine kleinere Termin-Schrift oder einen kürzeren Kalender-Titel wählen.")
            else:
                notes.append("Kalender-QR konnte nicht erzeugt werden (zu groß für diese Schriftgröße, oder python3-qrcode fehlt).")
    finally:
        sys.stderr = stderr
    interpreter = Interpreter(int(cfg.get("layout", {}).get("page_width_dots", 420)))
    interpreter.run(payload)
    return interpreter.png(), notes


def main() -> int:
    try:
        request = json.loads(sys.stdin.buffer.read(65536).decode("utf-8") or "{}")
        quelle = "kalender" if request.get("quelle") == "kalender" else "t2med"
        zahl = min(12, max(1, request["zahl"])) if type(request.get("zahl")) is int else 3
        if request.get("format") == "escpos":
            # Testdruck: exakt die Bytes, die auch der Drucker „vTermine“ senden würde.
            sys.stdout.buffer.write(b"{}\n" + bon_daten(build_config(request.get("overlay", {}), zahl), quelle, zahl))
            return 0
        png, notes = render_preview(request.get("overlay", {}), quelle=quelle, zahl=zahl)
        sys.stdout.buffer.write(json.dumps({"notes": notes}).encode() + b"\n" + png)
        return 0
    except app.TicketError as exc:
        print("Vorschau: " + str(exc), file=sys.stderr)
        return 2
    except Exception as exc:  # nur Beispieldaten, daher Fehlertyp unkritisch
        print("Vorschau fehlgeschlagen (" + type(exc).__name__ + ").", file=sys.stderr)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
