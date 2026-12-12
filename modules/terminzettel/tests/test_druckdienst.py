"""Der Druckdienst als Programm: Auftragsdatei übernehmen, über lp drucken, Prüf- und Selbsttest, Protokoll.

lp wird nachgestellt; es wird nie wirklich gedruckt. Nur erfundene Daten.
"""
import contextlib
import io
import json
import os
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

from hilfen import EIN_TERMIN, tz


class Programm(unittest.TestCase):
    def setUp(self):
        ordner = tempfile.TemporaryDirectory()
        self.addCleanup(ordner.cleanup)
        self.ordner = Path(ordner.name)
        self.auftrag = self.ordner / "auftrag-17"
        self.auftrag.write_text(EIN_TERMIN, encoding="utf-8")
        self.grund = self.ordner / "grund.toml"
        self.grund.write_text('[output]\nqueue = "TM-m30"\n', encoding="utf-8")
        for name, wert in (("DATA", self.ordner), ("WEB_OVERLAY", str(self.ordner / "layout.json")), ("BASIS", str(self.ordner / "basis.json"))):
            ersatz = patch.object(tz, name, wert)
            ersatz.start()
            self.addCleanup(ersatz.stop)

    def starten(self, *argumente, lp_ergebnis=0):
        """main() mit Argumenten; gibt (Rückgabewert, stdout+stderr, Aufrufe von lp) zurück."""
        ausgabe = io.StringIO()
        with patch.object(sys, "argv", ["praxisherz-terminzettel", "--config", str(self.grund), *argumente]), \
                patch.object(tz.subprocess, "run", return_value=subprocess.CompletedProcess([], lp_ergebnis, b"")) as lp, \
                contextlib.redirect_stdout(ausgabe), contextlib.redirect_stderr(ausgabe):
            ergebnis = tz.main()
        return ergebnis, ausgabe.getvalue(), lp.call_args_list

    def protokoll(self):
        datei = self.ordner / tz.LOG_FILE
        return datei.read_text(encoding="utf-8") if datei.exists() else ""

    def test_druck_ueber_lp(self):
        ergebnis, ausgabe, aufrufe = self.starten(str(self.auftrag))
        self.assertEqual(ergebnis, 0)
        self.assertEqual(len(aufrufe), 1)
        befehl = aufrufe[0].args[0]
        self.assertEqual(befehl, ["/usr/bin/lp", "-d", "TM-m30", "-t", "Terminzettel", "-n", "1", "-o", "raw", "-o", "job-cancel-after=60"])
        self.assertTrue(aufrufe[0].kwargs["input"].startswith(b"\x1b@"))
        self.assertEqual(aufrufe[0].kwargs["env"]["PATH"], "/usr/bin:/bin")
        self.assertFalse(self.auftrag.exists())
        for geheim in ("Mustermann", "Blutabnahme"):
            self.assertNotIn(geheim, ausgabe + " ".join(befehl) + self.protokoll())
        log = self.protokoll()
        self.assertIn("Auftrag erhalten: Text, ", log)
        self.assertIn("Bon an die Warteschlange „TM-m30“ übergeben", log)
        self.assertRegex(log, r"Zeiten: .*gesamt")

    def test_bondrucker_aus_der_basis(self):
        (self.ordner / "layout.json").write_text(json.dumps({"enabled": True}), encoding="utf-8")
        (self.ordner / "basis.json").write_text(json.dumps({"drucker": {"bon": "Bon-Theke"}}), encoding="utf-8")
        ergebnis, _, aufrufe = self.starten(str(self.auftrag))
        self.assertEqual(ergebnis, 0)
        self.assertEqual(aufrufe[0].args[0][2], "Bon-Theke")

    def test_ausgeschaltet(self):
        (self.ordner / "layout.json").write_text(json.dumps({"enabled": False}), encoding="utf-8")
        ergebnis, ausgabe, aufrufe = self.starten(str(self.auftrag))
        self.assertEqual((ergebnis, aufrufe), (1, []))
        self.assertIn("ausgeschaltet", ausgabe)
        self.assertIn("Fehler: Der Terminzettel ist in den Einstellungen ausgeschaltet.", self.protokoll())

    def test_kein_beleg(self):
        self.auftrag.write_text("Max Mustermann ohne Termine", encoding="utf-8")
        ergebnis, ausgabe, aufrufe = self.starten(str(self.auftrag))
        self.assertEqual((ergebnis, aufrufe), (1, []))
        self.assertNotIn("Mustermann", ausgabe + self.protokoll())
        self.assertFalse(self.auftrag.exists())
        self.assertRegex(self.protokoll(), r"Fehler: .* \(nach \d+,\d+ s\)")

    def test_ohne_bondrucker(self):
        self.grund.write_text("[output]\n", encoding="utf-8")
        ergebnis, ausgabe, aufrufe = self.starten(str(self.auftrag))
        self.assertEqual((ergebnis, aufrufe), (1, []))
        self.assertIn("Kein Bondrucker zugeordnet", ausgabe)

    def test_falsche_warteschlange_wird_nicht_benutzt(self):
        for name in ("../etc", "Terminzettel", "a b", "-x"):
            with self.subTest(name=name):
                self.auftrag.write_text(EIN_TERMIN, encoding="utf-8")
                self.grund.write_text(f'[output]\nqueue = "{name}"\n', encoding="utf-8")
                ergebnis, ausgabe, aufrufe = self.starten(str(self.auftrag))
                self.assertEqual((ergebnis, aufrufe), (1, []))
                self.assertIn("Druckerwarteschlange", ausgabe)

    def test_lp_lehnt_ab(self):
        ergebnis, ausgabe, _ = self.starten(str(self.auftrag), lp_ergebnis=2)
        self.assertEqual(ergebnis, 1)
        self.assertIn("abgelehnt", ausgabe)

    def test_alte_grundeinstellungen(self):
        self.grund.write_text('[output]\nqueue = "TM-m30"\ntransport = "socket"\n', encoding="utf-8")
        ergebnis, ausgabe, aufrufe = self.starten(str(self.auftrag))
        self.assertEqual((ergebnis, aufrufe), (1, []))
        self.assertIn("alten Fassung", ausgabe)

    def test_pruefen_druckt_nicht_und_behaelt_die_datei(self):
        ergebnis, ausgabe, aufrufe = self.starten("--check", str(self.auftrag))
        self.assertEqual((ergebnis, aufrufe, ausgabe.strip()), (0, [], "Belegprüfung erfolgreich."))
        self.assertTrue(self.auftrag.exists())
        self.assertEqual(self.protokoll(), "")

    def test_selbsttest(self):
        ergebnis, ausgabe, aufrufe = self.starten("--self-test")
        self.assertEqual((ergebnis, ausgabe.strip(), aufrufe), (0, "Selbsttest erfolgreich.", []))

    def test_ohne_auftrag(self):
        ergebnis, ausgabe, _ = self.starten()
        self.assertEqual(ergebnis, 1)
        self.assertIn("Auftragsdatei", ausgabe)

    def test_verknuepfungen_werden_nicht_angenommen(self):
        symbolisch = self.ordner / "symbolisch"
        symbolisch.symlink_to(self.auftrag)
        fest = self.ordner / "fest"
        os.link(self.auftrag, fest)
        for pfad in (symbolisch, fest):
            with self.subTest(pfad=pfad.name):
                ergebnis, _, aufrufe = self.starten(str(pfad))
                self.assertEqual((ergebnis, aufrufe), (1, []))
        self.assertTrue(self.auftrag.exists())

    def test_zu_grosser_auftrag(self):
        self.auftrag.write_bytes(b"\n" * (tz.MAX_INPUT + 1))
        ergebnis, ausgabe, _ = self.starten(str(self.auftrag))
        self.assertEqual(ergebnis, 1)
        self.assertIn("zu groß", ausgabe)

    def test_fremde_fehler_ohne_rohmeldung(self):
        with patch.object(tz, "render", side_effect=RuntimeError("Max Mustermann")):
            ergebnis, ausgabe, _ = self.starten(str(self.auftrag))
        self.assertEqual(ergebnis, 1)
        self.assertNotIn("Mustermann", ausgabe + self.protokoll())
        self.assertIn("Fehler: Verarbeitung fehlgeschlagen", self.protokoll())


class Bausteine(unittest.TestCase):
    def test_steuerzeichen_im_beleg(self):
        with self.assertRaisesRegex(tz.TicketError, "Steuerzeichen"):
            tz.make_payload(EIN_TERMIN.replace("Max", "M\x1bax").encode(), {})

    def test_druckdaten_aus_text(self):
        self.assertEqual(tz.make_payload(EIN_TERMIN.encode(), {}), tz.render(tz.parse_t2med(EIN_TERMIN), {}))

    def test_anzahl_ausdrucke(self):
        with patch.object(tz.subprocess, "run", return_value=subprocess.CompletedProcess([], 0, b"")) as lp:
            tz.an_drucker(b"x", {"output": {"queue": "Bon"}}, exemplare=3)
            self.assertIn("3", lp.call_args.args[0])
            for falsch in (0, 100, "2"):
                with self.subTest(falsch=falsch), self.assertRaises(tz.TicketError):
                    tz.an_drucker(b"x", {"output": {"queue": "Bon"}}, exemplare=falsch)

    def test_lp_fehlt_oder_haengt(self):
        for fehler in (OSError(), subprocess.TimeoutExpired("lp", 60)):
            with self.subTest(fehler=type(fehler).__name__), patch.object(tz.subprocess, "run", side_effect=fehler), \
                    self.assertRaisesRegex(tz.TicketError, "Bondrucker"):
                tz.an_drucker(b"x", {"output": {"queue": "Bon"}})

    def test_textausgabe(self):
        text = tz.render(tz.parse_t2med(EIN_TERMIN), {"output": {"format": "text"}, "footer": {"text": "Bis bald."}}).decode()
        self.assertEqual(text, "IHRE TERMINE\n\nMax Mustermann\n\nMi. 14.10.2026\n08:15  Blutabnahme\n\nBis bald.\n")
        with self.assertRaises(ValueError):
            tz.render(tz.parse_t2med(EIN_TERMIN), {"output": {"format": "html"}})


if __name__ == "__main__":
    unittest.main()
