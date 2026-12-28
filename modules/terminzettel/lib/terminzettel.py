#!/usr/bin/env python3
"""Druckdienst des Terminzettels: T2med-Terminliste vom virtuellen Drucker „vTermine“ als Bon ausgeben.

Ablauf eines Auftrags:

1. ``auftrag_lesen``   – Auftragsdatei von ippeveprinter übernehmen und sofort löschen.
2. ``extract_text``    – Text gewinnen (PDF direkt, PostScript/XPS über eine PDF-Zwischenstufe, Bild-PDF per Texterkennung).
3. ``parse_t2med``     – Patientenname und Termine aus der Tabelle „Terminzeitpunkt / Termintyp“ lesen.
4. ``render``          – Bon als ESC/POS-Befehle bauen (Logo, Praxiskopf, Termine mit Kalender-QR, Fußtext, Absage-QR).
5. ``an_drucker``      – Bytes roh per ``lp`` an die Warteschlange des Bondruckers geben.

Datenschutz: Meldungen und Protokoll enthalten nur feste Texte, nie Inhalte des Belegs.
"""
from __future__ import annotations

import argparse
import contextlib
import fcntl
import json
import os
import re
import resource
import shutil
import stat
import subprocess
import sys
import tempfile
import textwrap
import time
from dataclasses import dataclass
from datetime import date, datetime, timedelta
from pathlib import Path
from typing import Any

try:
    import tomllib
except ModuleNotFoundError:  # pragma: no cover - nur Python vor 3.11
    import tomli as tomllib  # type: ignore

HIER = Path(__file__).resolve().parent
if str(HIER) not in sys.path:
    sys.path.insert(0, str(HIER))

import absender  # noqa: E402
import bonbild  # noqa: E402
import kalender_qr  # noqa: E402

# --- Pfade und feste Werte ---------------------------------------------------------------------------------------

DATA = Path(os.environ.get("PRAXISHERZ_DATEN") or "/var/lib/praxisherz/terminzettel")
DEFAULT_CONFIG = str(HIER / "config.toml")
WEB_OVERLAY = str(DATA / "layout.json")   # Layout von der Einstellungsseite
BASIS = str(DATA / "basis.json")          # Bondrucker und Papierbreite aus Einrichtung → Drucker
LOGO = str(DATA / "logo.png")             # Praxislogo (Graustufen-PNG)
LOG_FILE = "druckprotokoll.txt"
WORK = Path(tempfile.gettempdir())
LP = "/usr/bin/lp"
MAX_INPUT = 8 << 20                       # 8 MiB je Auftrag
JOB_TIMEOUT = 60
PROGRAMM_FRIST = 30

# Druckermodell → (Breite in Punkten, Zeichen je Zeile in Schrift A)
MODELS = {"tm-m10": (420, 35), "tm-m30iii": (576, 48)}
SIZES = ("1x1", "1x2", "2x1", "2x2", "2x3", "3x3", "4x4")
QR_POSITIONS = ("right", "left", "below")
KODIERUNGEN = ("cp858", "cp850", "cp437", "latin-1", "ascii")
WOCHENTAGE = ("Mo.", "Di.", "Mi.", "Do.", "Fr.", "Sa.", "So.")
FONT_BOLD = "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf"
# OMP_THREAD_LIMIT: Tesseract mit einem Faden; mehrere bremsen sich auf einem ausgelasteten Server gegenseitig aus, bis die Frist abläuft.
UMGEBUNG = {"OMP_THREAD_LIMIT": "1", "PATH": "/usr/bin:/bin", "LC_ALL": "C.UTF-8", "HOME": "/nonexistent"}


class TicketError(ValueError):
    """Fehler mit fester, für Anwender verständlicher Meldung. Enthält nie Inhalte des Belegs."""


def eprint(*teile: object) -> None:
    print(*teile, file=sys.stderr)


def pruefe_zeichen(text: str) -> str:
    """Steuerzeichen (außer Zeilen-, Seiten- und Tabulatorwechsel) könnten Druckerbefehle einschleusen: ablehnen."""
    for zeichen in text:
        code = ord(zeichen)
        if (code < 0x20 and zeichen not in "\t\n\f\r") or 0x7F <= code <= 0x9F:
            raise TicketError("Im Beleg stehen unzulässige Steuerzeichen.")
    return text


def cfg_bool(abschnitt: dict[str, Any], schluessel: str, vorgabe: bool) -> bool:
    """Schalter aus den Einstellungen; nur echte Wahrheitswerte gelten (kein „ja“, keine 1)."""
    wert = abschnitt.get(schluessel, vorgabe)
    if wert is True or wert is False:
        return wert
    raise TicketError("Ein Schalter in den Einstellungen ist weder true noch false.")


def kein_speicherabbild() -> None:
    """Abstürze dürfen keine Speicherabbilder mit Patientendaten hinterlassen."""
    resource.setrlimit(resource.RLIMIT_CORE, (0, 0))


# --- Druckprotokoll für die Einstellungsseite --------------------------------------------------------------------

_BEGINN = time.monotonic()
_DAUER: dict[str, float] = {}


@contextlib.contextmanager
def zeit(schritt: str):
    """Dauer eines Arbeitsschritts aufsummieren (das Protokoll zeigt, wo die Zeit bleibt)."""
    start = time.monotonic()
    try:
        yield
    finally:
        _DAUER[schritt] = _DAUER.get(schritt, 0.0) + (time.monotonic() - start)


def sekunden(wert: float) -> str:
    text = f"{wert:.1f}" if wert >= 0.1 else f"{wert:.2f}"
    return text.replace(".", ",") + " s"


def zeiten_text() -> str:
    """„Textlesen 0,05 s · Auswertung 0,01 s · … · gesamt 0,4 s“ – nur Schritte, die gelaufen sind."""
    teile = [f"{schritt} {sekunden(dauer)}" for schritt, dauer in _DAUER.items()]
    teile.append(f"gesamt {sekunden(time.monotonic() - _BEGINN)}")
    return " · ".join(teile)


def job_log(text: str) -> None:
    """Zeile ans Druckprotokoll hängen; es bleiben die letzten 40. Nur feste Texte, nie Patientendaten."""
    try:
        ziel = DATA / LOG_FILE
        try:
            bisher = ziel.read_text(encoding="utf-8").splitlines()
        except OSError:
            bisher = []
        zeilen = bisher[-39:] + [f"{datetime.now():%d.%m.%Y %H:%M:%S}  {text}"]
        neu = ziel.with_suffix(".neu")
        with os.fdopen(os.open(neu, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600), "w", encoding="utf-8") as datei:
            datei.write("\n".join(zeilen) + "\n")
        os.replace(neu, ziel)
    except Exception:  # Das Protokoll ist eine Hilfe und darf keinen Druck verhindern.
        pass


def job_kind(daten: bytes) -> str:
    for kennung, art in ((b"%PDF-", "PDF"), (b"%!PS", "PostScript"), (b"PK\x03\x04", "XPS")):
        if daten.startswith(kennung):
            return art
    return "Text"


# --- Einstellungen -----------------------------------------------------------------------------------------------

def _queue_ok(name: Any, *, aus_layout: bool = False) -> bool:
    """Name einer CUPS-Warteschlange prüfen; der virtuelle Drucker selbst ist als Ziel verboten (Schleife)."""
    muster = r"[A-Za-z0-9_.-]{1,64}" if aus_layout else r"[A-Za-z0-9][A-Za-z0-9_-]{0,39}"
    return isinstance(name, str) and re.fullmatch(muster, name) is not None and name.casefold() != "terminzettel"


def load_config(path: str, overlay: str | None = ...) -> dict[str, Any]:  # type: ignore[assignment]
    """config.toml lesen, Layout der Einstellungsseite (layout.json) und Bondrucker der Basis (basis.json) darüberlegen.

    Ohne layout.json gilt config.toml allein (Betrieb ohne Einstellungsseite).
    """
    with open(path, "rb") as datei:
        cfg = tomllib.load(datei)
    if overlay is ...:
        overlay = WEB_OVERLAY
    if overlay:
        try:
            with open(overlay, "rb") as datei:
                roh = datei.read(65537)
        except FileNotFoundError:
            return cfg
        except OSError:
            raise TicketError("Einstellungen aus dem Webinterface nicht lesbar. Bitte den Server-Installer erneut ausführen.") from None
        try:
            web = json.loads(roh.decode("utf-8"))
        except (UnicodeError, ValueError):
            raise TicketError("Einstellungen aus dem Webinterface sind beschädigt. Bitte dort erneut speichern.") from None
        apply_overlay(cfg, web, printing=True)
    apply_basis(cfg)
    return cfg


def apply_basis(cfg: dict[str, Any], path: str | None = None) -> None:
    """Bondrucker laut Einrichtung → Drucker (Zuordnung „Bondrucker“), von der Einstellungsseite in basis.json abgelegt."""
    try:
        with open(path or BASIS, "rb") as datei:
            warteschlange = json.loads(datei.read(65537).decode("utf-8"))["drucker"]["bon"]
    except (OSError, ValueError, KeyError, TypeError):
        return
    if _queue_ok(warteschlange):
        cfg.setdefault("output", {})["queue"] = warteschlange


def apply_absender(cfg: dict[str, Any]) -> str:
    """Bondrucker und Papierbreite des PCs, von dem der Auftrag kam (nur bei mehreren Bondruckern); liefert den Namen des PCs."""
    wahl = absender.drucker(VERBINDUNG)
    if wahl is None or not _queue_ok(wahl[0]):
        return ""
    ziel, breite, pc = wahl
    cfg.setdefault("output", {})["queue"] = ziel
    layout = cfg.setdefault("layout", {})
    layout["page_width_dots"], layout["columns"] = MODELS["tm-m30iii" if breite == 80 else "tm-m10"]
    return pc


def _text(value: Any, limit: int = 1000) -> str:
    if not isinstance(value, str) or len(value) > limit:
        raise TicketError("Ungültiger Text in den Terminzettel-Einstellungen.")
    einheitlich = value.replace("\r\n", "\n").replace("\r", "\n")
    return pruefe_zeichen(einheitlich).replace("\t", " ").replace("\f", " ")


def _choice(value: Any, allowed: tuple[str, ...]) -> str:
    if value not in allowed:
        raise TicketError("Ungültige Auswahl in den Terminzettel-Einstellungen.")
    return value


def _schalter(value: Any) -> bool:
    if type(value) is not bool:
        raise TicketError("Ungültige Auswahl in den Terminzettel-Einstellungen.")
    return value


def apply_overlay(cfg: dict[str, Any], web: Any, *, printing: bool = False) -> dict[str, Any]:
    """Webeinstellungen übernehmen: Drucker, Texte, Schriftgrößen, Logo, Kalender- und Absage-QR."""
    if not isinstance(web, dict):
        raise TicketError("Einstellungen aus dem Webinterface sind beschädigt. Bitte dort erneut speichern.")
    if printing and web.get("enabled") is False:
        raise TicketError("Der Terminzettel ist in den Einstellungen ausgeschaltet.")
    output, layout, escpos = cfg.setdefault("output", {}), cfg.setdefault("layout", {}), cfg.setdefault("escpos", {})
    if "queue" in web:
        if web["queue"] is None:
            if printing:
                raise TicketError("Kein Bondrucker eingerichtet. Bitte in den Einstellungen unter „Drucker einrichten“ einen Bondrucker anlegen.")
        elif _queue_ok(web["queue"], aus_layout=True):
            output["queue"] = web["queue"]
        else:
            raise TicketError("Der Name der Druckerwarteschlange ist ungültig.")
    if "model" in web:
        layout["page_width_dots"], layout["columns"] = MODELS[_choice(web["model"], tuple(MODELS))]
    if "cut" in web:
        escpos["cut"] = "partial" if _schalter(web["cut"]) else "none"
    for name in ("header", "footer"):
        block = web.get(name)
        if block is None:
            continue
        if not isinstance(block, dict):
            raise TicketError("Einstellungen aus dem Webinterface sind beschädigt.")
        section = cfg.setdefault(name, {})
        if "enabled" in block:
            section["enabled"] = _schalter(block["enabled"])
        if "text" in block:
            section["text"] = _text(block["text"])
        if "align" in block:
            section["align"] = _choice(block["align"], ("left", "center", "right"))
        if "bold" in block:
            section["bold"] = _schalter(block["bold"])
        if "size" in block:
            layout[name + "_size"] = _choice(block["size"], SIZES)
        if name == "header":
            # Erste Textzeile (Praxisname) darf eine eigene Größe und Stärke haben.
            layout.pop("header_first_size", None)
            layout.pop("header_first_bold", None)
            if block.get("first_size") not in (None, ""):
                layout["header_first_size"] = _choice(block["first_size"], SIZES)
            if block.get("first_bold") not in (None, ""):
                layout["header_first_bold"] = _schalter(block["first_bold"])
    logo = web.get("logo")
    if isinstance(logo, dict):
        an = _schalter(logo.get("enabled"))
        width = logo.get("width_dots", 288)
        if type(width) is not int or not 32 <= width <= 384:
            raise TicketError("Logo-Breite muss zwischen 32 und 384 Punkten liegen.")
        cfg["logo"] = {"enabled": an, "width_dots": width, "align": _choice(logo.get("align", "center"), ("left", "center", "right"))}
    heading = web.get("heading")
    if isinstance(heading, dict):
        if "text" in heading:
            layout["heading"] = _text(heading["text"], 60)
        if "size" in heading:
            layout["heading_size"] = _choice(heading["size"], SIZES)
    termine = web.get("appointments")
    if isinstance(termine, dict):
        if "size" in termine:
            layout["appointment_size"] = _choice(termine["size"], SIZES)
        if "show_patient" in termine:
            layout["show_patient"] = _schalter(termine["show_patient"])
    cancel = web.get("cancel")
    if isinstance(cancel, dict):
        an = _schalter(cancel.get("enabled"))
        width = cancel.get("width_dots", 292)
        if type(width) is not int or not 64 <= width <= 384:
            raise TicketError("QR-Größe muss zwischen 64 und 384 Punkten liegen.")
        to = _text(cancel.get("to", ""), 100).strip()
        if an and not re.fullmatch(r"[^\s@<>,;]{1,64}@[^\s@<>,;]{1,60}\.[^\s@<>,;]{2,20}", to):
            raise TicketError("Absage-QR: Bitte eine gültige E-Mail-Adresse als Empfänger eintragen.")
        cfg["cancel_qr"] = {"enabled": an, "to": to, "subject": _text(cancel.get("subject", ""), 100),
                            "body": _text(cancel.get("body", ""), 400), "caption": _text(cancel.get("caption", ""), 80), "width_dots": width}
    aendern = web.get("link")
    if isinstance(aendern, dict):
        width = aendern.get("width_dots", 292)
        if type(width) is not int or not 64 <= width <= 384:
            raise TicketError("QR-Größe muss zwischen 64 und 384 Punkten liegen.")
        cfg["link_qr"] = {"enabled": _schalter(aendern.get("enabled")), "caption": _text(aendern.get("caption", ""), 80), "width_dots": width}
    urlaub = web.get("urlaub")
    if isinstance(urlaub, dict):
        tage = urlaub.get("days", 90)
        if type(tage) is not int or not 1 <= tage <= 365:
            raise TicketError("Nächste Urlaube: Der Zeitraum muss zwischen 1 und 365 Tagen liegen.")
        cfg["urlaub"] = {"enabled": _schalter(urlaub.get("enabled")), "days": tage, "heading": _text(urlaub.get("heading", ""), 60),
                         "size": _choice(urlaub.get("size", "1x1"), SIZES)}
    qr = web.get("qr")
    if isinstance(qr, dict):
        calendar = cfg.setdefault("calendar_qr", {})
        if "enabled" in qr:
            calendar["enabled"] = _schalter(qr["enabled"])
        if "position" in qr:
            calendar["position"] = _choice(qr["position"], QR_POSITIONS)
        if "width_dots" in qr:
            if type(qr["width_dots"]) is not int or not 64 <= qr["width_dots"] <= 384:
                raise TicketError("QR-Größe muss zwischen 64 und 384 Punkten liegen.")
            calendar["max_width_dots"] = qr["width_dots"]
        if "summary" in qr:
            calendar["summary"] = _text(qr["summary"], 80)
        if "omit_from" in qr:
            if type(qr["omit_from"]) is not int or not 0 <= qr["omit_from"] <= 10:
                raise TicketError("Kalender-QR: „Weglassen ab“ muss zwischen 0 (nie) und 10 Terminen liegen.")
            calendar["omit_from"] = qr["omit_from"]
    return cfg


def parse_size(value: Any, default: tuple[int, int]) -> tuple[int, int]:
    """Schriftgröße „BreitexHöhe“ als Vielfaches der Druckerschrift, z. B. „2x3“ → (2, 3)."""
    if value is None:
        return default
    if value not in SIZES:
        raise TicketError("Unbekannte Schriftgröße.")
    breite, _, hoehe = value.partition("x")
    return int(breite), int(hoehe)


# --- Text aus dem Auftrag gewinnen -------------------------------------------------------------------------------

def programm(befehl: list[str], *, eingabe: bytes | None = None, ordner: str | None = None) -> bytes:
    """Hilfsprogramm mit fester Umgebung starten; Daten nur über stdin/stdout, Fehlerausgabe wird verworfen."""
    umgebung = dict(UMGEBUNG, TMPDIR=ordner or str(WORK))
    try:
        lauf = subprocess.run(befehl, input=eingabe, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
                              check=False, timeout=PROGRAMM_FRIST, env=umgebung)
    except (OSError, subprocess.TimeoutExpired):
        raise TicketError("Ein Hilfsprogramm zum Umwandeln ließ sich nicht ausführen oder brauchte zu lange.") from None
    if lauf.returncode:
        raise TicketError("Das Umwandeln des Belegs ist gescheitert.")
    if len(lauf.stdout) > MAX_INPUT:
        raise TicketError("Nach dem Umwandeln ist der Beleg zu groß.")
    return lauf.stdout


def _texterkennung(quelle: str, daten: bytes | None, ordner: str | None) -> str:
    """Bild-PDF lesen: Seite als Graustufenbild → Tesseract erzeugt ein PDF nur mit Textebene → pdftotext mit Layout.

    Über die Textebene bleiben Spalten und Einrückungen erhalten (wichtig für mehrzeilige Terminarten).
    Alle Zwischenergebnisse laufen durch Pipes, nichts landet auf der Platte.
    """
    seite = programm(["pdftoppm", "-f", "1", "-l", "1", "-singlefile", "-scale-to", "2500", "-gray", "-png", quelle],
                     eingabe=daten, ordner=ordner)
    textebene = programm(["tesseract", "stdin", "stdout", "-l", "deu", "--psm", "6",
                          "-c", "tessedit_create_pdf=1", "-c", "textonly_pdf=1"], eingabe=seite, ordner=ordner)
    return programm(["pdftotext", "-layout", "-", "-"], eingabe=textebene, ordner=ordner).decode("utf-8", "strict")


def pdf_text(quelle: str, cfg: dict[str, Any], *, daten: bytes | None = None, ordner: str | None = None) -> str:
    """Text eines PDF; ohne Textebene per Texterkennung (nur einseitig, mit Plausibilitätsprüfung)."""
    with zeit("Textlesen"):
        text = programm(["pdftotext", "-layout", quelle, "-"], eingabe=daten, ordner=ordner).decode("utf-8", "strict")
    if text.strip():
        return text
    erkennen = cfg_bool(cfg.get("input", {}), "ocr_if_needed", True)
    if not erkennen:
        raise TicketError("Im Beleg ist kein Text lesbar, und die Texterkennung ist ausgeschaltet.")
    # Bei mehreren Seiten würde nur die erste gelesen; das soll nicht unbemerkt passieren.
    angaben = programm(["pdfinfo", quelle], eingabe=daten, ordner=ordner)
    if re.search(rb"(?m)^Pages:\s+1\s*$", angaben) is None:
        raise TicketError("Texterkennung geht nur bei einem PDF mit genau einer Seite.")
    try:
        with zeit("Texterkennung"):
            text = _texterkennung(quelle, daten, ordner)
    except TicketError:
        raise TicketError("Die Texterkennung ist gescheitert. Sind Tesseract und das deutsche Sprachpaket installiert?") from None
    if not text.strip():
        raise TicketError("Die Texterkennung hat auf der Seite keinen Text gefunden.")
    # Verlesene Ziffern fallen meist auf, weil der Wochentag nicht mehr zum Datum passt.
    for termin in parse_t2med(text).appointments:
        if WOCHENTAGE[termin.dt.weekday()] != termin.weekday:
            raise TicketError("Die Texterkennung hat sich vermutlich verlesen: Wochentag passt nicht zum Datum.")
    return text


def _ueber_pdf(daten: bytes, cfg: dict[str, Any]) -> str:
    """PostScript (Mac) oder XPS (Windows) erst in ein PDF wandeln. Der Arbeitsordner ist gesperrt, solange er
    gebraucht wird; der Aufräumdienst lässt ihn dann in Ruhe."""
    with tempfile.TemporaryDirectory(prefix="job-", dir=WORK) as ordner:
        with open(Path(ordner, ".lock"), "w") as sperre:
            fcntl.flock(sperre, fcntl.LOCK_EX)
            eingang, pdf = Path(ordner, "input"), Path(ordner, "input.pdf")
            eingang.write_bytes(daten)
            with zeit("Umwandlung"):
                if daten.startswith(b"%!PS"):
                    befehl = ["gs", "-q", "-dSAFER", "-dNOPAUSE", "-dBATCH", "-sDEVICE=pdfwrite", f"-sOutputFile={pdf}", str(eingang)]
                else:
                    # Ubuntu nennt das Programm aus libgxps-utils „xpstopdf“, ältere Pakete „gxps2pdf“.
                    werkzeug = "xpstopdf" if shutil.which("xpstopdf", path=UMGEBUNG["PATH"]) else "gxps2pdf"
                    befehl = [werkzeug, str(eingang), str(pdf)]
                programm(befehl, ordner=ordner)
            return pdf_text(str(pdf), cfg, ordner=ordner)


def extract_text(daten: bytes, cfg: dict[str, Any]) -> str:
    """Text aus PDF, PostScript, XPS oder reinem Text (UTF-8 bzw. Windows-1252 vom Treiber „Nur Text“)."""
    art = job_kind(daten)
    if len(daten) > MAX_INPUT:
        raise TicketError("Der Beleg ist zu groß; erlaubt sind höchstens 8 MiB.")
    if art == "PDF":
        return pdf_text("-", cfg, daten=daten)
    if art in ("PostScript", "XPS"):
        return _ueber_pdf(daten, cfg)
    gewuenscht = str(cfg.get("input", {}).get("text_encoding", "utf-8"))
    for kodierung in [gewuenscht] + (["cp1252"] if gewuenscht != "cp1252" else []):
        try:
            return daten.decode(kodierung)
        except (UnicodeError, LookupError):
            pass
    raise TicketError("Der Text des Auftrags ist weder UTF-8 noch Windows-1252. Bitte als PDF oder PostScript drucken.")


def auftrag_lesen(pfad: str) -> bytes:
    """Auftragsdatei übernehmen: nur eine einfache, eigene Datei ohne weitere Verweise; danach sofort löschen."""
    kein_speicherabbild()
    with os.fdopen(os.open(pfad, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK), "rb") as datei:
        angaben = os.fstat(datei.fileno())
        if not (stat.S_ISREG(angaben.st_mode) and angaben.st_uid == os.geteuid() and angaben.st_nlink == 1):
            raise TicketError("Die Auftragsdatei wird nicht angenommen.")
        with contextlib.suppress(OSError):
            os.unlink(pfad)
        inhalt = datei.read(MAX_INPUT + 1)
    if len(inhalt) > MAX_INPUT:
        raise TicketError("Der Beleg ist zu groß; erlaubt sind höchstens 8 MiB.")
    return inhalt


# --- Terminliste aus T2med auswerten -----------------------------------------------------------------------------

@dataclass
class Appointment:
    weekday: str   # „Mo.“ … „So.“
    date: str      # TT.MM.JJJJ
    time: str      # HH:MM
    kind: str      # Terminart, Leerraum zusammengefasst

    @property
    def dt(self) -> datetime:
        return datetime.strptime(self.date + " " + self.time, "%d.%m.%Y %H:%M")


@dataclass
class ParsedTicket:
    patient: str
    appointments: list[Appointment]


# Eine Terminzeile in T2med: „Do. 17.09.2026, 09:00   Kontrolle“ (Punkt hinter dem Wochentag darf fehlen).
_TERMIN = re.compile(r"\s*(?P<tag>Mo|Di|Mi|Do|Fr|Sa|So)\.?\s+(?P<datum>\d{1,2}\.\d{1,2}\.\d{4}),"
                     r"\s*(?P<uhr>\d{1,2}:\d{2})\s+(?P<art>\S.*)")
# Sieht nach einer Terminzeile aus (Datum vorn), passt aber nicht ganz: lieber ablehnen als still verlieren.
_VERDAECHTIG = re.compile(r"\s*(?:[^\W\d_]+\.?\s+)?\d{1,2}[./-]\d{1,2}[./-]\d{2,4}\b")


def _einzige_seite(text: str) -> list[str]:
    seiten = [s for s in text.split("\f") if s.strip()]
    if len(seiten) != 1:
        raise TicketError("Der Beleg muss genau eine beschriebene Seite haben.")
    return seiten[0].expandtabs(8).splitlines()


def _termin(treffer: re.Match) -> Appointment:
    try:
        wann = datetime.strptime(f"{treffer['datum']} {treffer['uhr']}", "%d.%m.%Y %H:%M")
    except ValueError:
        raise TicketError("Ein Termin hat ein unmögliches Datum oder eine unmögliche Uhrzeit.") from None
    return Appointment(treffer["tag"] + ".", f"{wann:%d.%m.%Y}", f"{wann:%H:%M}", " ".join(treffer["art"].split()))


def parse_t2med(beleg: str) -> ParsedTicket:
    """Terminliste (DIN A6) aus T2med lesen.

    Aufbau: oben „TERMINE“ und der Patientenname, dann die Kopfzeile „Terminzeitpunkt  Termintyp“ und je Termin eine
    Zeile. Lange Terminarten laufen in eingerückten Folgezeilen weiter. Gleiche Termine zählen einmal; das Ergebnis
    ist nach Zeitpunkt sortiert.
    """
    pruefe_zeichen(beleg)
    zeilen = _einzige_seite(beleg.replace(" ", " ").replace("\r\n", "\n").replace("\r", "\n"))
    koepfe = [nr for nr, zeile in enumerate(zeilen) if "Terminzeitpunkt" in zeile and "Termintyp" in zeile]
    if len(koepfe) != 1:
        raise TicketError("Die Kopfzeile „Terminzeitpunkt / Termintyp“ fehlt oder steht mehrmals im Beleg.")
    kopf = koepfe[0]

    patient = next((z.strip() for z in reversed(zeilen[:kopf]) if z.strip() and not z.strip().upper().startswith("TERMINE")), None)
    if patient is None:
        raise TicketError("Im Beleg steht kein Patientenname.")

    gefunden: list[Appointment] = []
    offen: Appointment | None = None   # Termin, an den eingerückte Folgezeilen angehängt werden
    spalte = 0                         # Spalte, in der die Terminart beginnt
    for zeile in zeilen[kopf + 1:]:
        if zeile.strip() == "":
            offen = None   # nach einer Leerzeile folgt der Fuß der Praxis, keine Fortsetzung mehr
            continue
        treffer = _TERMIN.fullmatch(zeile)
        if treffer:
            offen = _termin(treffer)
            gefunden.append(offen)
            spalte = treffer.start("art")
        elif _VERDAECHTIG.match(zeile):
            raise TicketError("Eine Terminzeile ist unvollständig oder ungültig.")
        elif offen is not None and len(zeile) - len(zeile.lstrip()) >= spalte:
            offen.kind = offen.kind + " " + " ".join(zeile.split())
        else:
            offen = None
    if not gefunden:
        raise TicketError("Im Beleg wurden keine Termine aus T2med gefunden.")

    einmal: dict[tuple[str, str, str], Appointment] = {}
    for termin in gefunden:
        einmal.setdefault((termin.date, termin.time, termin.kind), termin)
    return ParsedTicket(patient, sorted(einmal.values(), key=lambda termin: termin.dt))


# --- ESC/POS-Bon -------------------------------------------------------------------------------------------------

def _zwei(wert: int) -> bytes:
    return wert.to_bytes(2, "little")


def _buendig(text: str, breite: int, art: str) -> str:
    text = text.rstrip()
    if len(text) < breite and art == "center":
        return text.center(breite)
    if len(text) < breite and art == "right":
        return text.rjust(breite)
    return text


def _umbrechen(text: str, breite: int) -> list[str]:
    """Umbruch an Leerzeichen, überlange Wörter werden geteilt; Bindestriche bleiben ganz. Nie eine leere Liste."""
    return textwrap.wrap(text, width=breite, break_long_words=True, break_on_hyphens=False) or [""]


# Einfache Form typografischer Zeichen für Bondrucker, deren Codepage sie nicht kennt (sonst druckt der Drucker „?“).
EINFACH = {"\u2013": "-", "\u2014": "-", "\u2012": "-", "\u2010": "-", "\u2011": "-", "\u2212": "-", "\u201e": '"', "\u201c": '"', "\u201d": '"',
           "\u201a": "'", "\u2018": "'", "\u2019": "'", "\u00ab": '"', "\u00bb": '"', "\u2026": "...", "\u00a0": " ", "\u202f": " ", "\u2009": " ",
           "\u00b7": "-", "\u2022": "*"}


def _kodierbar(zeichen: str, kodierung: str) -> bool:
    try:
        zeichen.encode(kodierung)
        return True
    except UnicodeEncodeError:
        return False


class Bon:
    """Sammelt die Druckerbefehle eines Bons.

    Ausrichtung, Fettdruck und Schriftgröße werden nur gesendet, wenn sie sich ändern. Die Zeichen je Zeile hängen
    von der Schriftbreite ab: doppelt breite Schrift halbiert sie.
    """

    AUSRICHTUNG = {"left": 0, "center": 1, "right": 2}

    def __init__(self, cfg: dict[str, Any]):
        self.cfg = cfg
        druck, layout = cfg.get("escpos", {}), cfg.get("layout", {})
        self.kodierung = str(druck.get("encoding", "cp858"))
        self.codepage = int(druck.get("codepage", 19))
        self.spalten = int(layout.get("columns", 35))
        if self.kodierung not in KODIERUNGEN:
            raise TicketError("Die Zeichenkodierung für den Bondrucker wird nicht unterstützt.")
        if not (8 <= self.spalten <= 64 and 0 <= self.codepage <= 255):
            raise TicketError("Zeichen je Zeile oder Codepage außerhalb des erlaubten Bereichs.")
        self.seitenbreite = int(layout.get("page_width_dots", 420))
        if self.seitenbreite not in bonbild.SEITENBREITEN:
            raise TicketError("Unbekannte Papierbreite des Bondruckers.")
        breit = 2 if cfg_bool(layout, "double_width", True) else 1
        hoch = 2 if cfg_bool(layout, "double_height", True) else 1
        self.standard = (breit, hoch)
        ueberschrift = (breit, 2 if cfg_bool(layout, "heading_double_height", True) else 1)
        self.groessen = {
            "header": parse_size(layout.get("header_size"), self.standard),
            "heading": parse_size(layout.get("heading_size"), ueberschrift),
            "appointment": parse_size(layout.get("appointment_size"), self.standard),
            "footer": parse_size(layout.get("footer_size"), self.standard),
        }
        self.daten = bytearray()
        self.stand = {"ausrichtung": "left", "fett": False, "groesse": (1, 1)}

    # Grundbefehle

    def roh(self, befehle: bytes) -> None:
        self.daten += befehle

    def anfang(self) -> None:
        druck = self.cfg.get("escpos", {})
        if cfg_bool(druck, "initialize", True):
            self.roh(b"\x1b@")
        self.roh(b"\x1bt" + bytes([self.codepage % 256]))
        schrift_b = str(druck.get("font", "A")).upper() == "B"
        self.roh(b"\x1bM" + (b"\x01" if schrift_b else b"\x00"))

    def ausrichten(self, art: str) -> None:
        art = art.lower()
        if art != self.stand["ausrichtung"]:
            self.roh(b"\x1ba" + bytes([self.AUSRICHTUNG.get(art, 0)]))
            self.stand["ausrichtung"] = art

    def fett(self, an: bool) -> None:
        if an != self.stand["fett"]:
            self.roh(b"\x1bE" + (b"\x01" if an else b"\x00"))
            self.stand["fett"] = an

    def groesse(self, breit: int, hoch: int) -> None:
        if (breit, hoch) != self.stand["groesse"]:
            self.roh(b"\x1d!" + bytes([(breit - 1) * 16 + (hoch - 1)]))
            self.stand["groesse"] = (breit, hoch)

    def grundstil(self) -> None:
        self.groesse(1, 1)
        self.fett(False)
        self.ausrichten("left")

    def zeichen_je_zeile(self, groesse: tuple[int, int]) -> int:
        return max(4, self.spalten // groesse[0])

    def kodiert(self, text: str) -> bytes:
        """Text in die Codepage des Druckers; fehlende Zeichen werden zum eingestellten Ersatzzeichen."""
        try:
            return text.encode(self.kodierung)
        except UnicodeEncodeError:
            pass
        # Typografische Zeichen, die die Codepage nicht kennt, durch ihre einfache Form ersetzen (z. B. „–“ im Urlaubszeitraum → „-“).
        text = "".join(c if _kodierbar(c, self.kodierung) else EINFACH.get(c, c) for c in text)
        ersatz = str(self.cfg.get("escpos", {}).get("unencodable", "?"))[:1] or "?"
        ohne = text.encode(self.kodierung, "replace").decode(self.kodierung, "replace")
        if ersatz != "?":
            ohne = ohne.replace("?", ersatz)
        return ohne.encode(self.kodierung, "replace")

    # Zeilen und Absätze

    def zeile(self, text: str = "", *, ausrichtung: str | None = None, fett: bool | None = None,
              groesse: tuple[int, int] | None = None) -> None:
        if ausrichtung is not None:
            self.ausrichten(ausrichtung)
        if fett is not None:
            self.fett(fett)
        self.groesse(*(groesse or self.standard))
        self.roh(self.kodiert(pruefe_zeichen(text)) + b"\n")

    def absatz(self, text: str, *, ausrichtung: str = "left", fett: bool = False, groesse: tuple[int, int] | None = None) -> None:
        """Umbrochener Text; zentriert/rechts wird zusätzlich mit Leerzeichen aufgefüllt."""
        groesse = groesse or self.standard
        breite = self.zeichen_je_zeile(groesse)
        for stueck in _umbrechen(text.strip(), breite):
            if ausrichtung in ("center", "right"):
                stueck = _buendig(stueck, breite, ausrichtung)
            self.zeile(stueck.rstrip(), ausrichtung=ausrichtung, fett=fett, groesse=groesse)

    def textblock(self, name: str, groesse: tuple[int, int], erste_groesse: tuple[int, int] | None = None,
                  erste_fett: bool | None = None) -> None:
        """Kopf- oder Fußtext aus den Einstellungen; die erste beschriebene Zeile darf anders aussehen."""
        abschnitt = self.cfg.get(name, {})
        if not cfg_bool(abschnitt, "enabled", True):
            return
        text = str(abschnitt.get("text", "")).strip("\n")
        if not text:
            return
        ausrichtung = str(abschnitt.get("align", "center"))
        fett = cfg_bool(abschnitt, "bold", False)
        besonders = erste_groesse is not None or erste_fett is not None
        for absatz in text.splitlines():
            if not absatz.strip():
                self.zeile("", ausrichtung=ausrichtung, fett=fett, groesse=groesse)
                continue
            g, f = groesse, fett
            if besonders:
                g = erste_groesse or groesse
                f = fett if erste_fett is None else erste_fett
                besonders = False
            for stueck in _umbrechen(absatz.strip(), self.zeichen_je_zeile(g)):
                self.zeile(stueck, ausrichtung=ausrichtung, fett=f, groesse=g)

    def abschluss(self) -> bytes:
        druck = self.cfg.get("escpos", {})
        self.grundstil()
        vorschub = int(druck.get("feed_lines", 4))
        if vorschub < 0 or vorschub > 20:
            raise TicketError("Der Papiervorschub muss 0 bis 20 Zeilen betragen.")
        self.roh(b"\n" * vorschub)
        schnitt = str(druck.get("cut", "partial")).lower()
        befehl = {"partial": b"\x1dV\x01", "full": b"\x1dV\x00", "none": b"", "off": b"", "false": b"", "": b""}.get(schnitt)
        if befehl is None:
            raise ValueError("escpos.cut: erlaubt sind partial, full oder none")
        self.roh(befehl)
        return bytes(self.daten)


def _qr_zeile(bon: Bon, termin: Appointment, cfg: dict[str, Any], kalender: dict[str, Any]) -> bytes:
    """Termin im Seitenmodus: Uhrzeit und Terminart als Druckerschrift, daneben (oder darunter) der Kalender-QR.

    Koordinaten in Druckpunkten (203 dpi). Schrift A ist 12 × 24 Punkte, Schrift B 10 Punkte breit.
    """
    zeichen_b = (10 if str(cfg.get("escpos", {}).get("font", "A")).upper() == "B" else 12)
    faktor_b, faktor_h = bon.groessen["appointment"]
    zeichen_b, zeichen_h = zeichen_b * faktor_b, 24 * faktor_h
    papier = bon.seitenbreite
    lage = kalender.get("position", "right")
    if lage not in QR_POSITIONS:
        raise ValueError("QR-Lage unbekannt")

    einstellungen = {k: v for k, v in kalender.items() if k not in ("position", "omit_from")}
    einstellungen["summary"] = kalender_qr.kalendertitel(kalender.get("summary", "Termin Arztpraxis"), termin.kind)
    inhalt = kalender_qr.ical([kalender_qr.KalenderTermin(start=termin.dt)], einstellungen)
    wunsch = kalender.get("max_width_dots", 256)
    if type(wunsch) is not int or not 64 <= wunsch <= 384:
        raise ValueError("QR-Breite ungültig")
    # Steht der Code neben dem Text, muss wenigstens die Uhrzeit (5 Zeichen) samt Abstand daneben passen.
    platz = min(wunsch, 384, papier) if lage == "below" else min(wunsch, papier - 5 * zeichen_b - 12)
    if platz < 64:
        raise ValueError("Terminschrift zu groß für den QR daneben")
    einstellungen["max_width_dots"] = platz
    code = kalender_qr.qr_bild(inhalt, einstellungen)

    spalten = bon.zeichen_je_zeile(bon.groessen["appointment"])
    text_x = code.width + 12 if lage == "left" else 0
    if lage != "below":
        frei = papier - code.width - 12
        spalten = min(spalten, frei // zeichen_b)
    texte = [termin.time, *_umbrechen(termin.kind, max(1, spalten))]
    zeilenhoehe = zeichen_h + 6
    texthoehe = zeilenhoehe * len(texte)

    def auf_streifen(wert: int) -> int:
        return -(-wert // 24) * 24

    if lage == "below":
        qr_x, qr_y = (papier - code.width) // 2, texthoehe + 4
        hoehe = auf_streifen(qr_y + code.height) + 8
    else:
        qr_x, qr_y = (papier - code.width if lage == "right" else 0), 0
        hoehe = max(auf_streifen(code.height), texthoehe) + 8
    if hoehe > bonbild.SEITEN_HOEHE:
        raise ValueError("Terminzeile zu hoch für den Seitenmodus")

    teile = [b"\x1dP\xcb\xcb",                      # Maßeinheit 1/203 Zoll = ein Druckpunkt
             b"\x1bL",                              # Seitenmodus an
             b"\x1bT\x00",                          # Druckrichtung normal
             b"\x1bW" + _zwei(0) + _zwei(0) + _zwei(papier) + _zwei(hoehe)]
    vergroessert = (faktor_b, faktor_h) != (1, 1)
    if vergroessert:
        teile.append(b"\x1d!" + bytes([(faktor_b - 1) * 16 + (faktor_h - 1)]))
    for nr, text in enumerate(texte):
        teile.append(b"\x1b$" + _zwei(text_x) + b"\x1d$" + _zwei(nr * zeilenhoehe + zeichen_h - 1))
        teile.append(bon.kodiert(pruefe_zeichen(text)))
    teile.append(bonbild.seitenbild(code, qr_x, qr_y, seitenbreite=papier))
    teile.append(b"\x0c")                           # Seite drucken, zurück in den Standardmodus
    if vergroessert:
        teile.append(b"\x1d!\x00")
    teile.append(b"\x1dP\x00\x00")                  # Maßeinheit wieder Druckervorgabe
    return b"".join(teile)


def _termin_mit_qr(bon: Bon, termin: Appointment, cfg: dict[str, Any]) -> bool:
    """Terminzeile mit Kalender-QR anhängen. False, wenn der QR aus ist oder nicht gelingt – dann druckt der
    Aufrufer die einfache Textzeile. Der Block wird erst ganz gebaut, ein Fehler hinterlässt nichts auf dem Bon."""
    kalender = cfg.get("calendar_qr", {})
    try:
        if not isinstance(kalender, dict):
            raise ValueError("calendar_qr ist keine Tabelle")
        if not cfg_bool(kalender, "enabled", False):
            return False
        block = _qr_zeile(bon, termin, cfg, kalender)
    except Exception as fehler:
        # Feste Meldungen (die Vorschau wertet sie aus), nie Inhalte oder fremde Fehlertexte.
        eprint("calendar QR payload too large" if isinstance(fehler, kalender_qr.QrZuGross) else "calendar QR generation failed")
        return False
    bon.grundstil()
    bon.roh(block)
    return True


def _logo(bon: Bon, cfg: dict[str, Any]) -> None:
    """Praxislogo oben als Raster (GS v 0). Fehlt die Datei oder klappt etwas nicht, gibt es den Bon ohne Logo."""
    abschnitt = cfg.get("logo", {})
    if not cfg_bool(abschnitt, "enabled", False):
        return
    try:
        from logo import bitmap
        bild = bitmap(LOGO, int(abschnitt.get("width_dots", 288)), bon.seitenbreite)
        if bild is None:
            return
        lage = abschnitt.get("align", "center")
        bon.ausrichten(lage if lage in Bon.AUSRICHTUNG else "center")
        bon.roh(bonbild.raster(bild))
    except Exception:
        eprint("Logo konnte nicht gedruckt werden.")


def cancel_fill(text: str, ticket: "ParsedTicket | None", stufe: int = 0) -> str:
    """Platzhalter im Betreff/Text der Absage-Mail: {{patient}}, {{termine}} (alle Termine mit Art), {{termine_kurz}} (nur Tag und Uhrzeit),
    {{erster_termin}}. Stufe 0 = volle Liste, 1 = kurze Liste, 2 = ohne Termine (wenn der QR-Code sonst zu dicht würde)."""
    patient = ticket.patient if ticket else ""
    termine = ticket.appointments if ticket else []
    voll = "\n".join(f"{a.weekday} {a.date} {a.time}" + (f" {a.kind}" if a.kind else "") for a in termine)
    kurz = "\n".join(f"{a.weekday} {a.date} {a.time}" for a in termine)
    erster = f"{termine[0].weekday} {termine[0].date} {termine[0].time}" if termine else ""
    werte = {"patient": patient, "termine": (voll, kurz, "")[stufe], "termine_kurz": (kurz, kurz, "")[stufe], "erster_termin": erster}
    return re.sub(r"\{\{\s*([a-z_]+)\s*\}\}", lambda m: werte.get(m.group(1), m.group(0)), text)


def cancel_mailto(cancel: dict[str, Any], ticket: "ParsedTicket | None" = None, stufe: int = 0) -> bytes:
    """mailto:-Adresse für den Absage-QR: Empfänger, Betreff und Nachrichtentext (UTF-8, prozentkodiert), Platzhalter ersetzt."""
    from urllib.parse import quote
    body = cancel_fill(str(cancel.get("body", "")), ticket, stufe).replace("\n", "\r\n")
    subject = cancel_fill(str(cancel.get("subject", "")), ticket, 2).replace("\n", " ").strip()
    return ("mailto:" + quote(str(cancel.get("to", "")), safe="@.+-_") + "?subject=" + quote(subject, safe="")
            + "&body=" + quote(body, safe="")).encode("ascii")


def _bar_lines(caption: str) -> list[str]:
    """Aufforderung für den Balken in höchstens zwei Zeilen: nach dem ersten Fragezeichen, sonst nach der Wortmitte."""
    text = " ".join(caption.split())
    head, sep, rest = text.partition("?")
    if sep and rest.strip():
        return [head.strip() + "?", rest.strip()]
    words = text.split()
    if len(words) < 3:
        return [text]
    half = len(words) // 2
    return [" ".join(words[:half]), " ".join(words[half:])]


def cancel_block_image(qr_image, caption: str):
    """Absage-Block als 1-Bit-Bild: oben ein runder schwarzer Balken mit Kalender-Symbol und der Aufforderung (zwei Zeilen),
    darunter der QR-Code in dickem, rundem Rahmen. Balken und Rahmen sind gleich breit."""
    from PIL import Image, ImageDraw, ImageFont
    frame, pad, gap = 6, 10, 10
    qw, qh = qr_image.size
    width = qw + 2 * (frame + pad)
    top = 0
    bar = None
    if caption:
        lines = _bar_lines(caption)
        icon = 38
        room = width - 2 * 14 - icon - 12
        size = 30
        while size > 13:
            font = ImageFont.truetype(FONT_BOLD, size)
            if max(font.getlength(line) for line in lines) <= room:
                break
            size -= 1
        font = ImageFont.truetype(FONT_BOLD, size)
        line_height = int(size * 1.25)
        bar_h = max(icon + 20, line_height * len(lines) + 20)
        bar = (lines, font, line_height, bar_h, icon)
        top = bar_h + gap
    height = top + qh + 2 * (frame + pad)
    img = Image.new("L", (width, height), 255)
    d = ImageDraw.Draw(img)
    if bar:
        lines, font, line_height, bar_h, icon = bar
        d.rounded_rectangle((0, 0, width - 1, bar_h - 1), radius=18, fill=0)
        ix, iy = 14, (bar_h - icon) // 2
        d.rounded_rectangle((ix, iy + 5, ix + icon - 1, iy + icon - 1), radius=5, outline=255, width=3)
        d.line((ix, iy + 15, ix + icon - 1, iy + 15), fill=255, width=3)
        for px in (ix + 10, ix + icon - 11):
            d.line((px, iy, px, iy + 9), fill=255, width=3)
        cx, cy, k = ix + icon // 2, iy + 26, 5
        d.line((cx - k, cy - k, cx + k, cy + k), fill=255, width=3)
        d.line((cx - k, cy + k, cx + k, cy - k), fill=255, width=3)
        tx = ix + icon + 12
        y = (bar_h - line_height * len(lines)) // 2
        for line in lines:
            d.text((tx, y + (line_height - font.size) // 2 - 1), line, font=font, fill=255)
            y += line_height
    d.rounded_rectangle((0, top, width - 1, height - 1), radius=24, outline=0, width=frame)
    img.paste(qr_image.convert("L"), (frame + pad, top + frame + pad))
    return img.convert("1", dither=Image.NONE)


def _absage_qr(bon: Bon, cfg: dict[str, Any], ticket: ParsedTicket | None = None) -> None:
    """Absage-QR unten auf dem Bon: öffnet eine vorbereitete E-Mail an die Praxis. Passt die Terminliste nicht in den
    Code, erst die kurze Liste, dann gar keine. Ein Fehler verhindert nie den Ausdruck (dann ohne Balken oder ohne QR)."""
    absage = cfg.get("cancel_qr", {})
    if not isinstance(absage, dict) or not cfg_bool(absage, "enabled", False):
        return
    try:
        beschriftung = str(absage.get("caption", "")).strip()
        # Rahmen und Abstand brauchen 2 × (6 + 10) Punkte; der ganze Block darf höchstens 384 Punkte breit sein.
        platz = max(64, min(int(absage.get("width_dots", 292)), bon.seitenbreite - 32, 352))
        code = None
        for stufe in (0, 1, 2):
            try:
                code = kalender_qr.qr_bild(cancel_mailto(absage, ticket, stufe), {"max_width_dots": platz})
                break
            except kalender_qr.QrZuGross:
                if stufe == 2:
                    raise
        bon.zeile("")
        try:
            bild = cancel_block_image(code, beschriftung)
        except Exception:
            bild = code
            if beschriftung:
                bon.absatz(beschriftung, ausrichtung="center", fett=True, groesse=bon.groessen["footer"])
        bon.ausrichten("center")
        bon.roh(bonbild.raster(bild))
    except Exception:
        eprint("Absage-QR konnte nicht gedruckt werden (Text zu lang?).")


LINK_VORGABE = "Ändern oder absagen"


def _link_qr(bon: Bon, cfg: dict[str, Any]) -> bool:
    """Ein Code zum Ändern oder Absagen für alle Termine, nur auf Zetteln aus dem Kalender (termin_link aus auftraege.py, dort geprüft). Mindestens vier Druckpunkte je
    Kästchen: Reicht die eingestellte Größe dafür nicht, wird er größer. False = nicht gedruckt."""
    ziel, einst = cfg.get("termin_link"), cfg.get("link_qr", {})
    if not isinstance(ziel, dict) or not isinstance(einst, dict) or not cfg_bool(einst, "enabled", True):
        return False
    platz = min(352, bon.seitenbreite - 32)
    code = None
    try:
        for breite, punkte in ((min(platz, int(einst.get("width_dots", 292))), 4), (min(platz, 292), 4), (platz, 4), (platz, 3)):
            try:
                code = kalender_qr.qr_bild(ziel["adresse"].encode("ascii"), {"max_width_dots": breite, "min_module_dots": punkte})
                break
            except kalender_qr.QrZuGross:
                continue
        if code is None:
            raise kalender_qr.QrZuGross()
        bild = cancel_block_image(code, ziel.get("oben") or str(einst.get("caption", "")).strip() or LINK_VORGABE)
        streifen = bonbild.raster(bild)
    except Exception:
        eprint("Code zum Ändern oder Absagen konnte nicht gedruckt werden.")
        return False
    bon.zeile("")
    bon.ausrichten("center")
    bon.roh(streifen)
    for stueck in _umbrechen(ziel.get("unten") or "", bon.zeichen_je_zeile((1, 1))):     # der Drucker zentriert, ohne Leerzeichen davor
        if stueck:
            bon.zeile(stueck, ausrichtung="center", groesse=(1, 1))
    return True


# --- Nächste Urlaube mit Vertretung (aus Praxis → Öffnungszeiten, Verbindung „zeiten“) --------------------------------

VERBINDUNG = Path(os.environ.get("PRAXISHERZ_VERBINDUNG", "/etc/praxisherz/verbindungen/module/terminzettel.json"))
URLAUB_ARTEN = ("urlaub", "fortbildung", "geschlossen")   # Schließungen; Feiertage und Sonderöffnungen gehören nicht dazu
URLAUB_MAX = 6                                            # so viele Einträge passen sinnvoll auf einen Bon


def _urlaub_paket() -> list[dict[str, Any]]:
    try:
        paket = json.loads(VERBINDUNG.read_text(encoding="utf-8")).get("zeiten")
    except (OSError, ValueError, AttributeError):
        return []
    ereignisse = paket.get("ereignisse") if isinstance(paket, dict) and paket.get("format") == 1 else None
    return [e for e in ereignisse if isinstance(e, dict)] if isinstance(ereignisse, list) else []


def _datum(wert: Any) -> date | None:
    try:
        return date.fromisoformat(wert) if isinstance(wert, str) and len(wert) == 10 else None
    except ValueError:
        return None


def urlaub_zeilen(cfg: dict[str, Any], heute: date | None = None) -> list[tuple[str, list[str]]]:
    """(„21.12. – 02.01.“, [„Vertretung: Praxis Beispiel, Ort, Tel. …“]) je Schließung der nächsten „days“ Tage; leer, wenn aus oder nichts ansteht."""
    einst = cfg.get("urlaub")
    if not isinstance(einst, dict) or not cfg_bool(einst, "enabled", False):
        return []
    heute = heute or date.today()
    ende = heute + timedelta(days=int(einst.get("days", 90)))
    ereignisse = einst["paket"] if isinstance(einst.get("paket"), list) else _urlaub_paket()
    treffer = []
    for e in ereignisse:
        von, bis = _datum(e.get("von")), _datum(e.get("bis"))
        if e.get("art") not in URLAUB_ARTEN or von is None or bis is None or e.get("stunden") or bis < heute or von > ende:
            continue
        treffer.append((von, bis, e))
    treffer.sort(key=lambda t: (t[0], t[1]))
    zeilen = []
    for von, bis, e in treffer[:URLAUB_MAX]:
        jahr = lambda d: f"{d:%d.%m.%Y}" if d.year != heute.year else f"{d:%d.%m.}"  # noqa: E731
        spanne = jahr(von) if von == bis else f"{jahr(von)} – {jahr(bis)}"
        praxen = []
        vertretungen = e.get("vertretung") if isinstance(e.get("vertretung"), list) else []
        for v in vertretungen:
            for p in (v.get("praxen") if isinstance(v, dict) and isinstance(v.get("praxen"), list) else []):
                if not isinstance(p, dict):
                    continue
                teile = [str(p.get(k, "")).strip() for k in ("name", "strasse", "ort")]
                if str(p.get("telefon", "")).strip():
                    teile.append("Tel. " + str(p["telefon"]).strip())
                text = ", ".join(t for t in teile if t)
                if text and text not in praxen:
                    praxen.append(text)
        zeilen.append((spanne, ["Vertretung: " + praxen[0]] + praxen[1:] if praxen else []))
    return zeilen


def _urlaub_block(bon: Bon, cfg: dict[str, Any]) -> None:
    zeilen = urlaub_zeilen(cfg)
    if not zeilen:
        return
    einst = cfg["urlaub"]
    groesse = parse_size(einst.get("size"), bon.groessen["footer"])
    bon.zeile("")
    if str(einst.get("heading", "")).strip():
        bon.absatz(str(einst["heading"]), ausrichtung="left", fett=True, groesse=groesse)
    for spanne, praxen in zeilen:
        bon.absatz(spanne, ausrichtung="left", fett=True, groesse=groesse)
        for praxis in praxen:
            bon.absatz(praxis, ausrichtung="left", fett=False, groesse=groesse)


def _nach_tagen(termine: list[Appointment]) -> list[list[Appointment]]:
    """Termine je Datum zusammenfassen, in der Reihenfolge des ersten Auftretens."""
    tage: dict[str, list[Appointment]] = {}
    for termin in termine:
        tage.setdefault(termin.date, []).append(termin)
    return list(tage.values())


def _viele(liste: ParsedTicket, cfg: dict[str, Any]) -> bool:
    """So viele Termine, dass die Kalender-QR-Codes entfallen und je Termin eine Zeile genügt (Einstellung „Weglassen ab“, 0 = nie). Nur wenn unten ein gemeinsamer Code
    für mehrere Termine steht (Zettel aus dem Kalender): Von seiner Seite kommt jeder Termin auch in den Handykalender. Zettel aus T2med behalten ihre Codes."""
    ziel, einst = cfg.get("termin_link"), cfg.get("link_qr", {})
    if not isinstance(ziel, dict) or not ziel.get("unten") or not isinstance(einst, dict) or not cfg_bool(einst, "enabled", True):
        return False
    kalender = cfg.get("calendar_qr", {})
    ab = kalender.get("omit_from", 0) if isinstance(kalender, dict) else 0
    return type(ab) is int and 0 < ab <= len(liste.appointments)


def _kurz(termin: Appointment, eng: bool = False) -> str:
    if eng:
        return f"{termin.weekday} {termin.date[:6]}{termin.date[-2:]} {termin.time}"
    return f"{termin.weekday} {termin.date}  {termin.time}"


def _termine_kurz(bon: Bon, termine: list[Appointment]) -> None:
    """Je Termin eine Zeile mit Tag, Uhrzeit und Art. Passt die eingestellte Schrift nicht, schmaler; reicht auch das nicht (58 mm), mit zweistelligem Jahr.
    Eine längere Art steht ab dem ersten Wort, das nicht mehr passt, in der nächsten Zeile."""
    breit, hoch = bon.groessen["appointment"]
    laengste = max(len(_kurz(t)) + (2 + len(t.kind) if t.kind else 0) for t in termine)
    while breit > 1 and laengste > bon.zeichen_je_zeile((breit, hoch)):
        breit -= 1
    hoch = min(hoch, breit * 2)
    platz = bon.zeichen_je_zeile((breit, hoch))
    eng = laengste > platz
    for termin in termine:
        vorn = _kurz(termin, eng) + ("" if not termin.kind else " " if eng else "  ")
        erste, rest = "", termin.kind.split()
        while rest and len(vorn) + len(f"{erste} {rest[0]}".strip()) <= platz:
            erste = f"{erste} {rest.pop(0)}".strip()
        bon.zeile((vorn + erste).rstrip(), ausrichtung="left", fett=True, groesse=(breit, hoch))
        for stueck in _umbrechen(" ".join(rest), platz - 2) if rest else []:
            bon.zeile("  " + stueck, ausrichtung="left", fett=True, groesse=(breit, hoch))


def render_escpos(liste: ParsedTicket, cfg: dict[str, Any], hinweise: list[str] | None = None) -> bytes:
    bon = Bon(cfg)
    gestaltung = cfg.get("layout", {})
    kopf, fuss = cfg.get("header", {}), cfg.get("footer", {})
    bon.anfang()
    _logo(bon, cfg)

    erste_groesse = gestaltung.get("header_first_size")
    erste_fett = gestaltung.get("header_first_bold")
    bon.textblock("header", bon.groessen["header"],
                  parse_size(erste_groesse, bon.groessen["header"]) if erste_groesse else None,
                  erste_fett if isinstance(erste_fett, bool) else None)
    if cfg_bool(kopf, "enabled", True) and str(kopf.get("text", "")).strip():
        bon.zeile("")

    ueberschrift = str(gestaltung.get("heading", "IHRE TERMINE"))
    if ueberschrift:
        bon.zeile(ueberschrift, ausrichtung="center", fett=True, groesse=bon.groessen["heading"])
        bon.groesse(bon.stand["groesse"][0], 1)
        bon.zeile("")

    termin_groesse = bon.groessen["appointment"]
    if cfg_bool(gestaltung, "show_patient", True):
        bon.absatz(liste.patient, fett=True, groesse=termin_groesse)
        bon.zeile("")

    viele = _viele(liste, cfg)
    if viele:
        _termine_kurz(bon, liste.appointments)
    tage = [] if viele else _nach_tagen(liste.appointments)
    for nr, tag in enumerate(tage):
        # Datum fett; bei sehr großer Schrift umbrochen statt abgeschnitten.
        bon.absatz(f"{tag[0].weekday} {tag[0].date}", fett=True, groesse=termin_groesse)
        for termin in tag:
            if _termin_mit_qr(bon, termin, cfg):
                continue
            vorn = termin.time + "  "
            stuecke = _umbrechen(termin.kind, max(4, bon.zeichen_je_zeile(termin_groesse) - len(vorn)))
            for i, stueck in enumerate(stuecke):
                bon.zeile((vorn if i == 0 else " " * len(vorn)) + stueck, ausrichtung="left", fett=False, groesse=termin_groesse)
        if nr + 1 < len(tage):
            bon.zeile("", groesse=termin_groesse)
    for hinweis in hinweise or []:   # Vorbereitung, nur bei Zetteln aus dem Kalender
        bon.zeile("")
        bon.absatz(hinweis, ausrichtung="left", fett=True, groesse=bon.groessen["footer"])

    fusstext = str(fuss.get("text", "")).strip()
    if cfg_bool(fuss, "enabled", True) and fusstext:
        bon.zeile("")
        if cfg_bool(gestaltung, "footer_separator", True):
            strich = str(gestaltung.get("separator_char", "-"))[:1] or "-"
            fuss_groesse = bon.groessen["footer"]
            bon.zeile(strich * bon.zeichen_je_zeile(fuss_groesse), ausrichtung="left", fett=False, groesse=fuss_groesse)
        bon.textblock("footer", bon.groessen["footer"])

    _urlaub_block(bon, cfg)
    if not _link_qr(bon, cfg):       # nie beides: der Link aus dem Kalender geht vor
        _absage_qr(bon, cfg, liste)
    return bon.abschluss()


def render_text(liste: ParsedTicket, cfg: dict[str, Any], hinweise: list[str] | None = None) -> bytes:
    """Schlichter Textbon ohne Druckerbefehle (für Drucker, die nur Text verstehen)."""
    gestaltung = cfg.get("layout", {})
    breite = int(gestaltung.get("columns", 35))
    if not 8 <= breite <= 64:
        raise TicketError("Zeichen je Zeile müssen zwischen 8 und 64 liegen.")
    kopf, fuss = cfg.get("header", {}), cfg.get("footer", {})
    aus: list[str] = []

    kopftext = str(kopf.get("text", "")).strip("\n")
    if cfg_bool(kopf, "enabled", True) and kopftext:
        aus += [*kopftext.splitlines(), ""]
    ueberschrift = str(gestaltung.get("heading", "IHRE TERMINE"))
    if ueberschrift:
        aus += [ueberschrift, ""]
    if cfg_bool(gestaltung, "show_patient", True):
        aus += textwrap.wrap(liste.patient, breite) or [liste.patient]
        aus.append("")

    viele = _viele(liste, cfg)
    if viele:
        aus += [_kurz(t) + (f"  {t.kind}" if t.kind else "") for t in liste.appointments]
    tage = [] if viele else _nach_tagen(liste.appointments)
    for nr, tag in enumerate(tage):
        aus.append(f"{tag[0].weekday} {tag[0].date}")
        for termin in tag:
            vorn = termin.time + "  "
            stuecke = _umbrechen(termin.kind, max(8, breite - len(vorn)))
            aus.append(vorn + stuecke[0])
            aus += [" " * len(vorn) + s for s in stuecke[1:]]
        if nr + 1 < len(tage):
            aus.append("")
    for hinweis in hinweise or []:
        aus += ["", *textwrap.wrap(hinweis, breite)]

    fusstext = str(fuss.get("text", "")).strip("\n")
    if cfg_bool(fuss, "enabled", True) and fusstext:
        aus += ["", *fusstext.splitlines()]
    urlaube = urlaub_zeilen(cfg)
    if urlaube:
        aus.append("")
        if str(cfg["urlaub"].get("heading", "")).strip():
            aus.append(str(cfg["urlaub"]["heading"]))
        for spanne, praxen in urlaube:
            aus += [spanne] + [z for praxis in praxen for z in textwrap.wrap(praxis, breite)]
    aus.append("")
    kodierung = str(cfg.get("output", {}).get("text_encoding", "utf-8"))
    return pruefe_zeichen("\n".join(aus)).encode(kodierung, "replace")


def render(liste: ParsedTicket, cfg: dict[str, Any], hinweise: list[str] | None = None) -> bytes:
    art = str(cfg.get("output", {}).get("format", "escpos")).lower()
    if art == "escpos":
        return render_escpos(liste, cfg, hinweise)
    if art in {"text", "plain", "plaintext"}:
        return render_text(liste, cfg, hinweise)
    raise ValueError(f"output.format „{art}“ wird nicht unterstützt")


def make_payload(daten: bytes, cfg: dict[str, Any]) -> bytes:
    """Auftrag → fertige Druckdaten."""
    text = pruefe_zeichen(extract_text(daten, cfg))
    with zeit("Auswertung"):
        try:
            liste = parse_t2med(text)
        except TicketError:
            raise
        except ValueError:
            raise TicketError("Der Beleg ist kein gültiger Terminzettel aus T2med.") from None
    with zeit("Bon aufbauen (mit Logo und QR)"):
        return render(liste, cfg)


# --- Ausgabe und Programmstart -----------------------------------------------------------------------------------

def an_drucker(daten: bytes, cfg: dict[str, Any], *, exemplare: int = 1) -> None:
    """Druckdaten roh an die Warteschlange des Bondruckers (lp, als Modulbenutzer).

    Titel des Auftrags ist immer „Terminzettel“: weder Patientenname noch Dateiname gelangen in CUPS.
    """
    ziel = str(cfg.get("output", {}).get("queue", ""))
    if ziel == "":
        raise TicketError("Kein Bondrucker zugeordnet. Bitte unter Einrichtung → Drucker bei „Wofür welcher Drucker?“ den Bondrucker wählen.")
    if not _queue_ok(ziel):
        raise TicketError("Der Name der Druckerwarteschlange ist ungültig.")
    if type(exemplare) is not int or not 0 < exemplare < 100:
        raise TicketError("Die Anzahl der Ausdrucke muss zwischen 1 und 99 liegen.")
    befehl = [LP, "-d", ziel, "-t", "Terminzettel", "-n", str(exemplare), "-o", "raw", "-o", f"job-cancel-after={JOB_TIMEOUT}"]
    try:
        lauf = subprocess.run(befehl, input=daten, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, check=False,
                              timeout=JOB_TIMEOUT, env=dict(UMGEBUNG))
    except (OSError, subprocess.TimeoutExpired):
        raise TicketError("Der Auftrag ließ sich nicht an den Bondrucker übergeben. Bitte den Drucker prüfen.") from None
    if lauf.returncode != 0:
        raise TicketError(f"Der Bondrucker „{ziel}“ hat den Druckauftrag abgelehnt oder ist nicht mehr da. Bitte unter Einrichtung → Drucker prüfen.")


BEISPIEL = "TERMINE\nTestperson\nTerminzeitpunkt   Termintyp\nDo. 17.09.2026, 09:00 Kontrolle\n"


def _befehlszeile() -> argparse.ArgumentParser:
    teile = argparse.ArgumentParser(description="Terminliste aus T2med als Bon auf dem Bondrucker ausgeben")
    teile.add_argument("input", nargs="?", help="Auftragsdatei (von ippeveprinter)")
    teile.add_argument("--config", default=DEFAULT_CONFIG, help="Grundeinstellungen (TOML)")
    teile.add_argument("--version", action="version", version="Terminzettel (Modul von Praxisherz)")
    art = teile.add_mutually_exclusive_group()
    art.add_argument("--check", action="store_true", help="Auftrag nur prüfen: nichts drucken, Datei behalten")
    art.add_argument("--self-test", action="store_true", help="Selbsttest mit erfundenem Beispiel, ohne Druck")
    return teile


def main() -> int:
    args = _befehlszeile().parse_args()
    nur_pruefen = args.check
    try:
        if args.self_test:
            render(parse_t2med(BEISPIEL), {})
            print("Selbsttest erfolgreich.")
            return 0
        if not args.input:
            raise TicketError("Bitte eine Auftragsdatei angeben.")
        if nur_pruefen:
            kein_speicherabbild()
            with open(args.input, "rb") as datei:
                daten = datei.read(MAX_INPUT + 1)
        else:
            daten = auftrag_lesen(args.input)
            job_log(f"Auftrag erhalten: {job_kind(daten)}, {len(daten)} Bytes")
        einstellungen = load_config(args.config)
        pc = "" if nur_pruefen else apply_absender(einstellungen)
        druckdaten = make_payload(daten, einstellungen)
        if nur_pruefen:
            print("Belegprüfung erfolgreich.")
            return 0
        with zeit("Übergabe an den Drucker"):
            an_drucker(druckdaten, einstellungen)
        job_log(f"Bon an die Warteschlange „{einstellungen.get('output', {}).get('queue', '')}“ übergeben" + (f" (gedruckt von: {pc})" if pc else ""))
        job_log("Zeiten: " + zeiten_text())
        return 0
    except TicketError as fehler:
        eprint(f"terminzettel: {fehler}")
        if not nur_pruefen:
            job_log(f"Fehler: {fehler} (nach {sekunden(time.monotonic() - _BEGINN)})")
        return 1
    except (Exception, KeyboardInterrupt):
        # Fremde Fehlertexte könnten Inhalte des Belegs enthalten: keine Rohmeldung, kein Traceback.
        eprint("terminzettel: Der Terminzettel konnte nicht verarbeitet werden. Bitte Einstellungen und Drucker prüfen.")
        if not nur_pruefen:
            job_log("Fehler: Verarbeitung fehlgeschlagen")
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
