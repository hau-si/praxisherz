#!/usr/bin/env python3
"""Terminzettel im Auftrag des Moduls Kalender drucken (Austauschordner kalender_terminzettel, Format in docs/MODUL-SCHNITTSTELLE.md).

Gestaltung, Logo, Kalender-QR und der Code zum Ändern oder Absagen kommen aus der Einstellungsseite dieses Moduls. Im Auftrag stehen nur Tag, Uhrzeit,
Hinweise zur Vorbereitung, der Link für den Patienten und der Bondrucker, nie Name, Terminart oder Anlass. Gestartet von
praxisherz-terminzettel-auftraege.path, sobald ein Auftrag da ist. Misslingt etwas, meldet das Ergebnis es dem Kalender; der druckt dann seinen
schlichten Zettel.
"""
from __future__ import annotations

import json
import os
import re
import stat
import sys
import time
from datetime import datetime
from pathlib import Path
from typing import Any

sys.path.insert(0, str(Path(__file__).resolve().parent))
import terminzettel as app  # noqa: E402

ORDNER = Path(os.environ.get("PRAXISHERZ_AUSTAUSCH_KALENDER") or "/var/spool/praxisherz/austausch/kalender_terminzettel")
NAME = re.compile(r"[0-9a-f]{32}\.json")
MAX_BYTES = 20000
MAX_ALTER = 60          # Sekunden; danach hat der Kalender längst selbst gedruckt oder jemand hat es noch einmal versucht
AUFHEBEN = 3600
LINK_LAENGE = 331       # QR-Code Version 13; gleich in modules/kalender/src/Aenderlink.php
# <Homepage>/?pt#<Code>, bis zu acht Codes samt Tag und Uhrzeit mit Punkten dazwischen (Seite des WordPress-Plugins)
LINK = re.compile(r"https://[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?(?::[0-9]{1,5})?(?:/[A-Za-z0-9._~-]+)*/\?pt#"
                  r"([A-Za-z0-9_-]{22}|[A-Za-z0-9_-]{26}(?:\.[A-Za-z0-9_-]{26}){0,7})")
OHNE_NAME = "(bitte Ihren Namen eintragen)"   # statt des Namens in der vorbereiteten Absage-Mail


def _lesen(pfad: Path) -> Any:
    """Auftrag lesen und sofort löschen: Er wird höchstens einmal gedruckt."""
    try:
        griff = os.open(pfad, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    finally:
        pfad.unlink(missing_ok=True)
    with os.fdopen(griff, "rb") as datei:
        if not stat.S_ISREG(os.fstat(datei.fileno()).st_mode):
            raise ValueError("kein Auftrag")
        roh = datei.read(MAX_BYTES + 1)
    if len(roh) > MAX_BYTES:
        raise ValueError("zu groß")
    return json.loads(roh.decode("utf-8"))


def ticket(d: Any) -> tuple[app.ParsedTicket, str, int, list[str]]:
    """Auftrag prüfen: (Termine, Warteschlange, Papierbreite, Hinweise)."""
    if not isinstance(d, dict) or d.get("format") != 1 or type(d.get("zeit")) is not int or not -5 <= time.time() - d["zeit"] <= MAX_ALTER:
        raise ValueError("Auftrag ungültig oder zu alt")
    termine, hinweise = d.get("termine"), d.get("hinweise", [])
    if not isinstance(termine, list) or not 0 < len(termine) <= 60 or not isinstance(hinweise, list) or len(hinweise) > 60:
        raise ValueError("Auftrag ungültig")
    if not app._queue_ok(d.get("drucker")) or d.get("breite") not in (58, 80):
        raise ValueError("Drucker ungültig")
    liste = []
    for t in termine:
        if not isinstance(t, dict) or t.get("art") not in ("", "anruf"):
            raise ValueError("Termin ungültig")
        wann = datetime.strptime(f"{t.get('tag')} {t.get('uhr')}", "%Y-%m-%d %H:%M")
        liste.append(app.Appointment(app.WOCHENTAGE[wann.weekday()], f"{wann:%d.%m.%Y}", f"{wann:%H:%M}", "Wir rufen Sie an" if t["art"] == "anruf" else ""))
    texte = [" ".join(app.pruefe_zeichen(str(h)).split())[:600] for h in hinweise]
    return app.ParsedTicket(OHNE_NAME, liste), d["drucker"], d["breite"], [t for t in texte if t]


def link(d: Any, termine: int) -> dict[str, Any] | None:
    """Link zum Ändern oder Absagen: nur genau diese Form, sonst kein Code (der Zettel kommt trotzdem). oben/unten = feste Texte, '' = wie eingestellt."""
    if not isinstance(d, dict) or not isinstance(d.get("adresse"), str) or len(d["adresse"]) > LINK_LAENGE or d.get("art") not in ("aendern", "absagen"):
        return None
    treffer, gilt = LINK.fullmatch(d["adresse"]), d.get("termine")
    if not treffer or type(gilt) is not int or gilt != treffer[1].count(".") + 1 or gilt > termine:
        return None
    aendern = d["art"] == "aendern"
    if gilt == 1 and termine > 1:
        return {"adresse": d["adresse"], "oben": "Nächsten Termin ändern oder absagen" if aendern else "Nächsten Termin absagen", "unten": ""}
    unten = f"Gilt für die nächsten {gilt} Termine." if gilt < termine else "Ein Code für alle Termine." if termine > 1 else ""
    return {"adresse": d["adresse"], "oben": "" if aendern else "Absagen", "unten": unten}


def drucken(d: Any, grund: str = app.DEFAULT_CONFIG) -> None:
    liste, ziel, breite, hinweise = ticket(d)
    cfg = app.load_config(grund)
    cfg.setdefault("output", {})["queue"] = ziel
    gestaltung = cfg.setdefault("layout", {})
    gestaltung["page_width_dots"], gestaltung["columns"] = app.MODELS["tm-m30iii" if breite == 80 else "tm-m10"]
    gestaltung["show_patient"] = False
    cfg["termin_link"] = link(d.get("link"), len(liste.appointments))
    app.an_drucker(app.render(liste, cfg, hinweise), cfg)


def _ergebnis(ordner: Path, kennung: str, stand: str) -> None:
    neu = ordner / f".{kennung}.neu"
    with os.fdopen(os.open(neu, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o660), "w", encoding="utf-8") as datei:
        os.fchmod(datei.fileno(), 0o660)
        json.dump({"stand": stand}, datei)
    os.replace(neu, ordner / f"{kennung}.ergebnis")


def lauf(ordner: Path = ORDNER) -> int:
    zahl = 0
    for pfad in sorted(ordner.glob("*.json")):
        if not NAME.fullmatch(pfad.name):
            pfad.unlink(missing_ok=True)      # sonst startet die Überwachung den Dienst endlos
            continue
        arbeit = ordner / f".{pfad.stem}.arbeit"
        try:
            os.rename(pfad, arbeit)           # in Besitz nehmen; der Kalender kann ihn ab jetzt nicht mehr zurückziehen
        except FileNotFoundError:
            continue
        stand = "fehler"
        try:
            drucken(_lesen(arbeit))
            stand = "gedruckt"
            zahl += 1
            app.job_log("Zettel aus dem Kalender gedruckt")
        except app.TicketError as fehler:
            app.job_log(f"Zettel aus dem Kalender: {fehler}")
        except Exception:                     # keine fremden Fehlertexte ins Protokoll
            app.job_log("Zettel aus dem Kalender: Der Auftrag ließ sich nicht verarbeiten")
        try:
            _ergebnis(ordner, pfad.stem, stand)
        except OSError:
            app.eprint("Ergebnis für den Kalender nicht geschrieben.")
    for rest in [*ordner.glob("*.ergebnis"), *ordner.glob(".*.arbeit"), *ordner.glob(".*.neu")]:
        try:
            if time.time() - rest.lstat().st_mtime > AUFHEBEN:
                rest.unlink()
        except OSError:
            pass
    return zahl


if __name__ == "__main__":
    lauf()
