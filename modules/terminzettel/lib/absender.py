"""Von welchem PC kam der Terminzettel? Damit druckt jeder Anmeldeplatz auf seinem Bondrucker.

Aus T2med kommt der Auftrag am Drucker „vTermine“ an, ohne Angabe des PCs. CUPS kennt aber die Adresse des Absenders
(job-originating-host-name). Sie wird nur gebraucht, wenn ein PC einen eigenen Bondrucker hat (Datei drucker.json der Basis,
docs/MODUL-SCHNITTSTELLE.md „Drucker je PC“). Ist die Adresse nicht eindeutig oder antwortet CUPS nicht, gilt der Drucker für alle.
"""
from __future__ import annotations

import http.client
import ipaddress
import json
import os
import re
import struct
from datetime import datetime
from pathlib import Path
from typing import Any
from zoneinfo import ZoneInfo

CUPS = ("127.0.0.1", 631)
FRIST = 3                 # Sekunden; der Druck darf an dieser Frage nicht hängen bleiben
MAX_DATEI = 262144
MAX_ANTWORT = 1 << 20


def stand(verbindung: Path) -> dict[str, Any] | None:
    """drucker.json der Basis im Ordner der Verbindung „arbeitsplatz“; None = nichts zu unterscheiden."""
    try:
        ordner = json.loads(verbindung.read_text(encoding="utf-8"))["arbeitsplatz"]["ordner"]
        datei = Path(ordner) / "drucker.json"
        if datei.is_symlink() or datei.stat().st_size > MAX_DATEI:
            return None
        daten = json.loads(datei.read_text(encoding="utf-8"))
    except (OSError, ValueError, KeyError, TypeError):
        return None
    return daten if isinstance(daten, dict) and daten.get("format") == 1 else None


def bondrucker(pc: Any) -> str:
    """Eigener Bondrucker eines PCs, zuerst die Wahl für heute; '' = keiner."""
    if not isinstance(pc, dict):
        return ""
    heute = pc.get("heute")
    if isinstance(heute, dict) and heute.get("tag") == f"{datetime.now(ZoneInfo('Europe/Berlin')):%Y-%m-%d}" and isinstance(heute.get("bon"), str) and heute["bon"]:
        return heute["bon"]
    return pc["bon"] if isinstance(pc.get("bon"), str) else ""


def _adresse(wert: Any) -> Any:
    try:
        ip = ipaddress.ip_address(str(wert).strip("[]").split("%")[0])
    except ValueError:
        return None
    return getattr(ip, "ipv4_mapped", None) or ip


def pc_mit(daten: dict[str, Any], adresse: str) -> dict[str, Any] | None:
    """Der eine PC mit eigenem Bondrucker und dieser Adresse."""
    gesucht = _adresse(adresse)
    pcs = daten.get("pcs")
    if gesucht is None or not isinstance(pcs, dict):
        return None
    treffer = [p for p in pcs.values() if bondrucker(p) and _adresse(p.get("ip", "")) == gesucht]
    return treffer[0] if len(treffer) == 1 else None


# --- IPP: laufenden Auftrag bei CUPS erfragen -----------------------------------------------------------------------

def _feld(art: int, name: str, *werte: str) -> bytes:
    aus = b""
    for nr, wert in enumerate(werte):
        n, w = (name if nr == 0 else "").encode(), wert.encode()
        aus += bytes([art]) + struct.pack(">H", len(n)) + n + struct.pack(">H", len(w)) + w
    return aus


def anfrage(drucker: str, benutzer: str) -> bytes:
    """Get-Jobs für die noch laufenden Aufträge dieses Druckers."""
    return (b"\x02\x00" + struct.pack(">HI", 0x000A, 1) + b"\x01" + _feld(0x47, "attributes-charset", "utf-8")
            + _feld(0x48, "attributes-natural-language", "de") + _feld(0x45, "printer-uri", f"ipp://localhost/printers/{drucker}")
            + _feld(0x42, "requesting-user-name", benutzer) + _feld(0x44, "which-jobs", "not-completed")
            + _feld(0x44, "requested-attributes", "job-id", "job-state", "job-originating-host-name") + b"\x03")


def auftraege(antwort: bytes) -> list[dict[str, Any]]:
    """Aufträge aus der IPP-Antwort: je Auftrag seine Felder (Zahlen als int, sonst Text)."""
    if len(antwort) < 8 or struct.unpack(">H", antwort[2:4])[0] >= 0x0100:
        return []
    liste: list[dict[str, Any]] = []
    i, im_auftrag, name = 8, False, ""
    while i < len(antwort):
        art = antwort[i]
        i += 1
        if art < 0x10:
            if art == 0x03:
                break
            im_auftrag = art == 0x02
            if im_auftrag:
                liste.append({})
            continue
        try:
            laenge = struct.unpack(">H", antwort[i:i + 2])[0]
            name = antwort[i + 2:i + 2 + laenge].decode("utf-8", "replace") or name
            i += 2 + laenge
            laenge = struct.unpack(">H", antwort[i:i + 2])[0]
        except struct.error:
            break
        wert = antwort[i + 2:i + 2 + laenge]
        i += 2 + laenge
        if im_auftrag:
            liste[-1][name] = struct.unpack(">i", wert)[0] if art in (0x21, 0x23) and len(wert) == 4 else wert.decode("utf-8", "replace")
    return liste


def absender(drucker: str, benutzer: str) -> str:
    """Adresse des PCs, dessen Auftrag dieser Drucker gerade verarbeitet; '' = nicht feststellbar."""
    if not re.fullmatch(r"[A-Za-z0-9_-]{1,40}", drucker):
        return ""
    verbindung = http.client.HTTPConnection(*CUPS, timeout=FRIST)
    try:
        verbindung.request("POST", "/", anfrage(drucker, benutzer[:200] or "anonymous"), {"Content-Type": "application/ipp"})
        antwort = verbindung.getresponse()
        roh = antwort.read(MAX_ANTWORT) if antwort.status == 200 else b""
    except (OSError, http.client.HTTPException):
        return ""
    finally:
        verbindung.close()
    # CUPS schickt je Drucker einen Auftrag nach dem anderen: genau einer ist „in Verarbeitung“ (5).
    laufend = [a for a in auftraege(roh) if a.get("job-state") == 5]
    return str(laufend[0].get("job-originating-host-name", "")) if len(laufend) == 1 else ""


def adresse_des_auftrags() -> str:
    """CUPS nennt den Absender nur, wenn man unter dem Namen fragt, der den Auftrag geschickt hat. Der Druckdienst übergibt ihn mit „\\“ vor
    Sonderzeichen (aus „PRAXIS\\erika“ wird „PRAXIS\\\\erika“)."""
    name = os.environ.get("IPP_JOB_ORIGINATING_USER_NAME", "")
    for benutzer in dict.fromkeys((re.sub(r"\\(.)", r"\1", name), name)):
        if adresse := absender(os.environ.get("PRAXISHERZ_DRUCKER", ""), benutzer):
            return adresse
    return ""


def drucker(verbindung: Path) -> tuple[str, int, str] | None:
    """(Bondrucker, Papierbreite, Name des PCs) für den laufenden Auftrag; None = es bleibt beim Drucker für alle aus basis.json."""
    daten = stand(verbindung)
    if daten is None:
        return None
    alle = daten.get("alle") if isinstance(daten.get("alle"), dict) else {}
    ziel, name = alle.get("bon") if isinstance(alle.get("bon"), str) else "", ""
    pcs = daten.get("pcs")
    if isinstance(pcs, dict) and any(bondrucker(p) for p in pcs.values()):
        pc = pc_mit(daten, adresse_des_auftrags())
        if pc is not None:
            ziel, name = bondrucker(pc), re.sub(r"[^\w .,()/+-]", "", str(pc.get("name", "")))[:60]
    if not ziel:
        return None
    formate = daten.get("drucker")
    form = formate.get(ziel) if isinstance(formate, dict) else None
    breite = (form if isinstance(form, dict) else alle).get("bonbreite")
    return ziel, 80 if breite == 80 else 58, name
