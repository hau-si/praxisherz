"""Kalendereintrag als QR-Code für den Terminzettel.

Der QR-Code enthält einen iCalendar-Text (RFC 5545) mit Beginn, Ende und Titel des Termins. Er funktioniert ohne
Internet: Das Handy liest ihn und bietet an, den Termin in den Kalender zu übernehmen. Der Patientenname kommt nie
hinein; der Titel besteht nur aus dem Praxis-Präfix und der Terminart.
"""
from __future__ import annotations

import sys
import uuid
from dataclasses import dataclass
from datetime import datetime, timedelta, timezone
from zoneinfo import ZoneInfo

ZEILE_MAX = 75                    # Oktette je Inhaltszeile laut RFC 5545, danach wird umgebrochen
PRODUKT = "-//Praxis//Terminbon//DE"
STANDARD = {"timezone": "Europe/Berlin", "default_duration_minutes": 15, "summary": "Termin Arztpraxis",
            "include_location": False, "location": "", "error_correction": "M", "quiet_zone_modules": 4,
            "max_width_dots": 256, "min_module_dots": 3}

FALSCH_EINGESTELLT = "Kalender-Einstellung ungültig"
FALSCHE_ZEIT = "invalid appointment datetime"   # so auch im Druckerprotokoll
FALSCHER_QR = "QR-Einstellung ungültig"


# Fehler, an denen ein einzelner Termin scheitern kann (fehlende Angaben, falscher Typ, Zeit außerhalb des Bereichs).
_UNBRAUCHBAR = (ValueError, TypeError, AttributeError, OverflowError)


class QrZuGross(ValueError):
    """Der Inhalt passt bei der erlaubten Breite nicht lesbar in einen QR-Code."""

    def __init__(self) -> None:
        super().__init__("Inhalt zu groß für einen lesbaren QR-Code")


@dataclass(frozen=True)
class KalenderTermin:
    """Beginn und (freiwillig) Ende; ohne Ende gilt die eingestellte Dauer."""
    start: datetime
    end: datetime | None = None


def _wert(einstellungen: dict, name: str):
    return einstellungen.get(name, STANDARD[name])


def kalendertitel(praefix: str, terminart: str) -> str:
    """„Praxis ABC“ + „Lufu“ → „Praxis ABC: Lufu“. Fehlt eines von beiden, steht nur das andere da."""
    if not (isinstance(praefix, str) and isinstance(terminart, str)):
        raise ValueError(FALSCH_EINGESTELLT)
    vorn = praefix.strip().rstrip(":").rstrip()
    art = " ".join(terminart.split())
    if vorn and art:
        return vorn + ": " + art
    return vorn or art


def _als_utc(zeitpunkt: datetime, zone: ZoneInfo) -> datetime:
    """Zeitpunkt nach UTC umrechnen. Ohne Zeitzone gilt `zone`; Zeiten, die es bei der Zeitumstellung nicht oder
    doppelt gibt, werden abgelehnt statt geraten."""
    if not isinstance(zeitpunkt, datetime):
        raise ValueError(FALSCHE_ZEIT)
    if zeitpunkt.tzinfo is None:
        kandidaten = {zeitpunkt.replace(tzinfo=zone, fold=f).astimezone(timezone.utc) for f in (0, 1)}
        echte = [k for k in kandidaten if k.astimezone(zone).replace(tzinfo=None) == zeitpunkt]
        if len(echte) != 1:
            raise ValueError(FALSCHE_ZEIT)
        return echte[0]
    utc = zeitpunkt.astimezone(timezone.utc)
    if utc.astimezone(zeitpunkt.tzinfo).replace(tzinfo=None) != zeitpunkt.replace(tzinfo=None):
        raise ValueError(FALSCHE_ZEIT)
    return utc


def _maskiert(text: str) -> str:
    """Textwert nach RFC 5545 schützen: Backslash, Zeilenende, Semikolon und Komma."""
    if not isinstance(text, str) or any(ord(z) < 0x20 and z not in "\t\r\n" for z in text):
        raise ValueError(FALSCH_EINGESTELLT)
    ersatz = {"\\": "\\\\", "\n": "\\n", ";": "\\;", ",": "\\,"}
    einheitlich = text.replace("\r\n", "\n").replace("\r", "\n")
    return "".join(ersatz.get(z, z) for z in einheitlich)


def _gefaltet(zeile: str) -> bytes:
    """Lange Zeilen falten (Fortsetzung beginnt mit Leerzeichen), ohne ein UTF-8-Zeichen zu zerteilen."""
    teile: list[bytes] = []
    aktuell = b""
    for zeichen in zeile:
        kodiert = zeichen.encode("utf-8")
        if len(aktuell) + len(kodiert) > ZEILE_MAX:
            teile.append(aktuell)
            aktuell = b" "
        aktuell += kodiert
    teile.append(aktuell)
    return b"".join(teil + b"\r\n" for teil in teile)


def _utc_text(zeitpunkt: datetime) -> str:
    return zeitpunkt.astimezone(timezone.utc).strftime("%Y%m%dT%H%M%SZ")


def ical(termine: list[KalenderTermin], einstellungen: dict, *, jetzt: datetime | None = None) -> bytes:
    """VCALENDAR mit einem VEVENT je Zeitraum (doppelte Zeiträume einmal, nach Beginn sortiert).

    Ungültige Einzeltermine werden mit fester Meldung übergangen; bleibt keiner übrig, gibt es einen Fehler.
    """
    zone = ZoneInfo(_wert(einstellungen, "timezone"))
    minuten = _wert(einstellungen, "default_duration_minutes")
    if type(minuten) is not int or not 0 < minuten <= 24 * 60:
        raise ValueError(FALSCH_EINGESTELLT)
    titel = _maskiert(_wert(einstellungen, "summary"))
    if titel.strip() == "":
        raise ValueError(FALSCH_EINGESTELLT)
    mit_ort = _wert(einstellungen, "include_location")
    if type(mit_ort) is not bool:
        raise ValueError(FALSCH_EINGESTELLT)
    ort = _maskiert(_wert(einstellungen, "location")) if mit_ort else ""

    zeitraeume: set[tuple[datetime, datetime]] = set()
    for termin in termine:
        try:
            beginn = _als_utc(termin.start, zone)
            ende = beginn + timedelta(minutes=minuten) if termin.end is None else _als_utc(termin.end, zone)
            if not beginn < ende:
                raise ValueError(FALSCHE_ZEIT)
        except _UNBRAUCHBAR:
            print(FALSCHE_ZEIT, file=sys.stderr)
            continue
        zeitraeume.add((beginn, ende))
    if not zeitraeume:
        raise ValueError(FALSCHE_ZEIT)

    stempel = jetzt if jetzt else datetime.now(timezone.utc)
    if stempel.tzinfo is None:
        raise ValueError("Zeitstempel ohne Zeitzone")

    zeilen = ["BEGIN:VCALENDAR", "VERSION:2.0", "PRODID:" + PRODUKT, "CALSCALE:GREGORIAN"]
    for beginn, ende in sorted(zeitraeume):
        # Kennung in Großbuchstaben: Der QR-Code kann dann den platzsparenden Alphanumerik-Modus nutzen.
        zeilen += ["BEGIN:VEVENT", f"UID:{str(uuid.uuid4()).upper()}", f"DTSTAMP:{_utc_text(stempel)}",
                   f"DTSTART:{_utc_text(beginn)}", f"DTEND:{_utc_text(ende)}", f"SUMMARY:{titel}"]
        if ort:
            zeilen.append(f"LOCATION:{ort}")
        zeilen.append("END:VEVENT")
    zeilen.append("END:VCALENDAR")
    return b"".join(map(_gefaltet, zeilen))


def qr_bild(daten: bytes, einstellungen: dict):
    """QR-Code als 1-Bit-Bild mit ganzzahliger Modulgröße, höchstens `max_width_dots` breit (samt Ruhezone)."""
    import qrcode
    from qrcode.exceptions import DataOverflowError

    stufen = {kennung: getattr(qrcode.constants, "ERROR_CORRECT_" + kennung) for kennung in "LMQH"}
    stufe = _wert(einstellungen, "error_correction")
    rand, breite, modul_min = (_wert(einstellungen, n) for n in ("quiet_zone_modules", "max_width_dots", "min_module_dots"))
    if stufe not in stufen or not all(type(z) is int for z in (rand, breite, modul_min)):
        raise ValueError(FALSCHER_QR)
    if not (4 <= rand <= 16 and 64 <= breite <= 384 and 3 <= modul_min <= 10):
        raise ValueError(FALSCHER_QR)
    code = qrcode.QRCode(version=1, error_correction=stufen[stufe], border=rand, box_size=1)
    code.add_data(daten)
    try:
        code.make(fit=True)
    except (DataOverflowError, ValueError):
        # Manche qrcode-Fassungen melden einen Überlauf als ValueError (Version über 40).
        raise QrZuGross() from None
    punkte_je_modul = breite // (code.modules_count + 2 * rand)
    if punkte_je_modul < modul_min:
        raise QrZuGross()
    code.box_size = punkte_je_modul
    return code.make_image(fill_color="black", back_color="white").convert("1")
