"""Zwei Anmeldeplätze mit je einem Bondrucker: Der Terminzettel druckt dort, wo er abgeschickt wurde.

CUPS wird durch einen kleinen Server mit echten IPP-Antworten nachgestellt. Nur erfundene Daten.
"""
import contextlib
import http.server
import io
import json
import os
import struct
import subprocess
import sys
import tempfile
import threading
import unittest
from datetime import datetime
from pathlib import Path
from unittest.mock import patch
from zoneinfo import ZoneInfo

from hilfen import EIN_TERMIN, tz

import absender

PC_A, PC_B = "a1a1a1a1a1a1a1a1", "b2b2b2b2b2b2b2b2"


def attribut(art, name, wert):
    wert = struct.pack(">i", wert) if isinstance(wert, int) else wert.encode()
    return bytes([art]) + struct.pack(">H", len(name)) + name.encode() + struct.pack(">H", len(wert)) + wert


def antwort(*auftraege, status=0):
    """IPP-Antwort auf Get-Jobs; je Auftrag (Nummer, Zustand, Adresse)."""
    aus = b"\x02\x00" + struct.pack(">HI", status, 1) + b"\x01" + attribut(0x47, "attributes-charset", "utf-8")
    for nummer, zustand, adresse in auftraege:
        aus += b"\x02" + attribut(0x21, "job-id", nummer) + attribut(0x23, "job-state", zustand)
        if adresse is not None:
            aus += attribut(0x42, "job-originating-host-name", adresse)
    return aus + b"\x03"


class ZweiAnmeldungen(unittest.TestCase):
    def setUp(self):
        ordner = tempfile.TemporaryDirectory()
        self.addCleanup(ordner.cleanup)
        self.ordner = Path(ordner.name)
        (self.ordner / "grund.toml").write_text("", encoding="utf-8")
        (self.ordner / "layout.json").write_text(json.dumps({"enabled": True, "model": "tm-m30iii"}), encoding="utf-8")
        (self.ordner / "basis.json").write_text(json.dumps({"drucker": {"bon": "Bon-1"}, "bonbreite": 80}), encoding="utf-8")
        (self.ordner / "verbindung.json").write_text(json.dumps({"arbeitsplatz": {"ordner": str(self.ordner)}}), encoding="utf-8")
        self.antwort, self.anfragen, self.breiten = antwort(), [], []
        test = self

        class Cups(http.server.BaseHTTPRequestHandler):
            def do_POST(self):
                test.anfragen.append(self.rfile.read(int(self.headers["Content-Length"])))
                self.send_response(200)
                self.send_header("Content-Type", "application/ipp")
                self.send_header("Content-Length", str(len(test.antwort)))
                self.end_headers()
                self.wfile.write(test.antwort)

            def log_message(self, *_):
                pass

        server = http.server.HTTPServer(("127.0.0.1", 0), Cups)
        faden = threading.Thread(target=server.serve_forever, daemon=True)
        faden.start()
        self.addCleanup(faden.join, 5)
        self.addCleanup(server.server_close)
        self.addCleanup(server.shutdown)
        for objekt, name, wert in ((tz, "DATA", self.ordner), (tz, "WEB_OVERLAY", str(self.ordner / "layout.json")), (tz, "BASIS", str(self.ordner / "basis.json")),
                                   (tz, "VERBINDUNG", self.ordner / "verbindung.json"), (absender, "CUPS", ("127.0.0.1", server.server_port))):
            ersatz = patch.object(objekt, name, wert)
            ersatz.start()
            self.addCleanup(ersatz.stop)
        umgebung = patch.dict(os.environ, {"PRAXISHERZ_DRUCKER": "vTermine", "IPP_JOB_ORIGINATING_USER_NAME": "anmeldung"})
        umgebung.start()
        self.addCleanup(umgebung.stop)

    def stand(self, **pcs):
        (self.ordner / "drucker.json").write_text(json.dumps({
            "format": 1, "alle": {"buero": "", "bon": "Bon-1", "etikett": "", "bonbreite": 80}, "mehrere": ["bon"],
            "drucker": {"Bon-1": {"bonbreite": 80}, "Bon-2": {"bonbreite": 58}, "Bon-3": {"bonbreite": 80}},
            "pcs": pcs or {PC_B: {"name": "Anmeldung 2", "ip": "192.0.2.22", "bon": "Bon-2"}}}), encoding="utf-8")

    def drucken(self, rueckgabe=0):
        """Auftrag drucken; liefert (Warteschlange oder None, Bon, Protokoll)."""
        auftrag = self.ordner / "auftrag"
        auftrag.write_text(EIN_TERMIN, encoding="utf-8")
        (self.ordner / tz.LOG_FILE).unlink(missing_ok=True)
        aus = io.StringIO()
        with patch.object(sys, "argv", ["praxisherz-terminzettel", "--config", str(self.ordner / "grund.toml"), str(auftrag)]), \
                patch.object(tz, "make_payload", side_effect=lambda daten, cfg, echt=tz.make_payload: self.breiten.append(cfg["layout"]["page_width_dots"]) or echt(daten, cfg)), \
                patch.object(tz.subprocess, "run", return_value=subprocess.CompletedProcess([], rueckgabe, b"")) as lp, \
                contextlib.redirect_stdout(aus), contextlib.redirect_stderr(aus):
            self.assertEqual(tz.main(), 0 if rueckgabe == 0 else 1)
        protokoll = (self.ordner / tz.LOG_FILE).read_text(encoding="utf-8")
        self.assertNotIn("Mustermann", protokoll + aus.getvalue())
        ruf = lp.call_args
        return ruf.args[0][2], ruf.kwargs["input"], protokoll

    def test_jeder_pc_auf_seinem_bondrucker(self):
        self.stand()
        self.antwort = antwort((7, 5, "192.0.2.22"), (8, 3, "192.0.2.21"))
        ziel, schmal, protokoll = self.drucken()
        self.assertEqual(ziel, "Bon-2")
        self.assertIn("Bon an die Warteschlange „Bon-2“ übergeben (gedruckt von: Anmeldung 2)", protokoll)
        self.assertIn(b"ipp://localhost/printers/vTermine", self.anfragen[0])
        self.assertIn(b"anmeldung", self.anfragen[0])
        self.antwort = antwort((9, 5, "192.0.2.21"))
        ziel, breit, protokoll = self.drucken()
        self.assertEqual(ziel, "Bon-1")
        self.assertNotIn("gedruckt von", protokoll)
        self.assertNotEqual(schmal, breit)
        self.assertEqual(self.breiten, [420, 576])                         # 58 mm bei Bon-2, 80 mm bei Bon-1

    def test_ohne_eigene_drucker_keine_frage_an_cups(self):
        self.assertEqual(self.drucken()[0], "Bon-1")                       # kleine Praxis: gar keine drucker.json
        self.stand(**{PC_B: {"name": "Anmeldung 2", "ip": "192.0.2.22", "buero": "A4-2"}})
        self.assertEqual(self.drucken()[0], "Bon-1")
        self.assertEqual(self.anfragen, [])

    def test_unbekannter_absender_druckt_fuer_alle(self):
        self.stand()
        for roh in (antwort(), antwort((7, 5, "192.0.2.99")), antwort((7, 5, None)), antwort((7, 5, "localhost")), antwort((7, 5, "192.0.2.22"), (8, 5, "192.0.2.21")),
                    antwort((7, 5, "192.0.2.22"), status=0x0403), b"", b"kein ipp", antwort((7, 5, "192.0.2.22"))[:-20]):
            self.antwort = roh
            self.assertEqual(self.drucken()[0], "Bon-1", roh)

    def test_cups_antwortet_nicht(self):
        self.stand()
        with patch.object(absender, "CUPS", ("127.0.0.1", 1)):
            self.assertEqual(self.drucken()[0], "Bon-1")

    def test_gleiche_adresse_ist_nicht_eindeutig(self):
        self.stand(**{PC_A: {"name": "Anmeldung 1", "ip": "192.0.2.22", "bon": "Bon-3"}, PC_B: {"name": "Anmeldung 2", "ip": "192.0.2.22", "bon": "Bon-2"}})
        self.antwort = antwort((7, 5, "192.0.2.22"))
        self.assertEqual(self.drucken()[0], "Bon-1")

    def test_name_mit_sonderzeichen(self):
        self.stand()
        self.antwort = antwort((7, 5, "192.0.2.22"))
        with patch.dict(os.environ, {"IPP_JOB_ORIGINATING_USER_NAME": r"PRAXIS\\erika"}):     # so schreibt ihn der Druckdienst (ippAttributeString)
            self.assertEqual(self.drucken()[0], "Bon-2")
        self.assertIn(rb"PRAXIS\erika", self.anfragen[0])                 # CUPS vergleicht genau; sonst bliebe die Adresse verborgen
        self.assertNotIn(rb"PRAXIS\\erika", self.anfragen[0])

    def test_heute_woanders(self):
        heute = f"{datetime.now(ZoneInfo('Europe/Berlin')):%Y-%m-%d}"
        self.antwort = antwort((7, 5, "::ffff:192.0.2.22"))
        for tag, soll in ((heute, "Bon-3"), ("2020-01-02", "Bon-2")):
            self.stand(**{PC_B: {"name": "Anmeldung 2", "ip": "192.0.2.22", "bon": "Bon-2", "heute": {"tag": tag, "bon": "Bon-3"}}})
            self.assertEqual(self.drucken()[0], soll, tag)

    def test_entfernter_drucker_wird_gemeldet(self):
        self.stand()
        self.antwort = antwort((7, 5, "192.0.2.22"))
        ziel, _, protokoll = self.drucken(rueckgabe=1)                     # lp lehnt ab: einmal versucht, nie woanders gedruckt
        self.assertEqual(ziel, "Bon-2")
        self.assertIn("„Bon-2“ hat den Druckauftrag abgelehnt oder ist nicht mehr da", protokoll)


if __name__ == "__main__":
    unittest.main()
