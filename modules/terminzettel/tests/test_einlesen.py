"""Text aus dem Druckauftrag gewinnen: reiner Text, PDF, PostScript, XPS und Bild-PDF (Texterkennung).

Die Hilfsprogramme werden teils nachgestellt, teils echt aufgerufen (dann nur, wenn sie installiert sind).
"""
import gzip
import importlib.util
import io
import subprocess
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

from hilfen import EIN_TERMIN, KOPF, beleg, mit_echten_pfaden, pdf, postscript, programme, tz

_ORT = importlib.util.spec_from_file_location("postscript_schrift", Path(__file__).resolve().parent / "fixtures" / "postscript_schrift.py")
EINGEBETTET = importlib.util.module_from_spec(_ORT)
_ORT.loader.exec_module(EINGEBETTET)


def nachgestellt(*antworten):
    """tz.programm durch eine Folge fester Antworten ersetzen (Ausnahmen werden geworfen)."""
    return patch.object(tz, "programm", side_effect=list(antworten))


class ReinerText(unittest.TestCase):
    def test_utf8_und_windows_1252(self):
        text = beleg("Mi. 14.10.2026, 08:15 Größe und Gewicht", patient="Jörg Müßig")
        for kodierung in ("utf-8", "cp1252"):
            with self.subTest(kodierung=kodierung):
                ticket = tz.parse_t2med(tz.extract_text(text.encode(kodierung), {}))
                self.assertEqual(ticket.patient, "Jörg Müßig")
                self.assertEqual(ticket.appointments[0].kind, "Größe und Gewicht")

    def test_eingestellte_kodierung_hat_vorrang(self):
        self.assertEqual(tz.extract_text("Müßig".encode("cp850"), {"input": {"text_encoding": "cp850"}}), "Müßig")

    def test_unlesbarer_text(self):
        with self.assertRaisesRegex(tz.TicketError, "PDF oder PostScript"):
            tz.extract_text(b"\x81\x8d\x90", {})

    def test_zu_gross(self):
        with self.assertRaisesRegex(tz.TicketError, "zu groß"):
            tz.extract_text(b" " * (tz.MAX_INPUT + 1), {})


class Nachgestellt(unittest.TestCase):
    """Reihenfolge und Daten der Programmaufrufe, ohne die Programme selbst."""

    def test_pdf_mit_textebene_braucht_nur_pdftotext(self):
        with nachgestellt(EIN_TERMIN.encode()) as lauf:
            self.assertEqual(tz.extract_text(b"%PDF-1.7 erfunden", {}), EIN_TERMIN)
        befehl = lauf.call_args.args[0]
        self.assertEqual(befehl[:2], ["pdftotext", "-layout"])
        self.assertEqual(lauf.call_args.kwargs["eingabe"], b"%PDF-1.7 erfunden")

    def test_texterkennung_ausgeschaltet(self):
        with nachgestellt(b" \f\n") as lauf, self.assertRaisesRegex(tz.TicketError, "Texterkennung ist ausgeschaltet"):
            tz.extract_text(b"%PDF-", {"input": {"ocr_if_needed": False}})
        self.assertEqual(lauf.call_count, 1)

    def test_mehrseitiges_bild_pdf_wird_nicht_gekuerzt(self):
        with nachgestellt(b"", b"Title: x\nPages:          3\n") as lauf, self.assertRaisesRegex(tz.TicketError, "genau einer Seite"):
            tz.extract_text(b"%PDF-", {})
        self.assertEqual(lauf.call_count, 2)

    def test_texterkennung_laeuft_ueber_pipes_im_selben_arbeitsordner(self):
        with nachgestellt(b"", b"Pages: 1\n", b"PNG-Bild", b"PDF-Textebene", EIN_TERMIN.encode()) as lauf:
            text = tz.pdf_text("/tmp/auftrag/input.pdf", {}, ordner="/tmp/auftrag")
        self.assertEqual(text, EIN_TERMIN)
        programme_ = [aufruf.args[0][0] for aufruf in lauf.call_args_list]
        self.assertEqual(programme_, ["pdftotext", "pdfinfo", "pdftoppm", "tesseract", "pdftotext"])
        self.assertTrue(all(aufruf.kwargs["ordner"] == "/tmp/auftrag" for aufruf in lauf.call_args_list))
        self.assertEqual(lauf.call_args_list[3].kwargs["eingabe"], b"PNG-Bild")
        self.assertEqual(lauf.call_args_list[4].kwargs["eingabe"], b"PDF-Textebene")
        self.assertIn("deu", lauf.call_args_list[3].args[0])

    def test_verlesener_wochentag_faellt_auf(self):
        falsch = EIN_TERMIN.replace("Mi.", "Sa.").encode()
        with nachgestellt(b"", b"Pages: 1\n", b"png", b"pdf", falsch), self.assertRaisesRegex(tz.TicketError, "Wochentag"):
            tz.extract_text(b"%PDF-", {})

    def test_texterkennung_ohne_ergebnis(self):
        with nachgestellt(b"", b"Pages: 1\n", b"png", b"pdf", b"\n\f"), self.assertRaisesRegex(tz.TicketError, "keinen Text"):
            tz.extract_text(b"%PDF-", {})

    def test_fehlendes_tesseract_gibt_feste_meldung(self):
        with nachgestellt(b"", b"Pages: 1\n", b"png", tz.TicketError("x")), self.assertRaisesRegex(tz.TicketError, "Tesseract"):
            tz.extract_text(b"%PDF-", {})

    def test_xps_wird_erst_zu_pdf(self):
        with tempfile.TemporaryDirectory() as ordner, patch.object(tz, "WORK", Path(ordner)), \
                nachgestellt(b"", EIN_TERMIN.encode()) as lauf:
            self.assertEqual(tz.extract_text(b"PK\x03\x04erfunden", {}), EIN_TERMIN)
            self.assertEqual(list(Path(ordner).iterdir()), [])
        umwandeln = lauf.call_args_list[0].args[0]
        self.assertIn(umwandeln[0], ("xpstopdf", "gxps2pdf"))
        self.assertTrue(umwandeln[-1].endswith("input.pdf"))


class Hilfsprogramm(unittest.TestCase):
    def test_fehler_und_fehlende_programme_geben_feste_meldungen(self):
        with self.assertRaisesRegex(tz.TicketError, "gescheitert"):
            tz.programm(["/bin/false"])
        with self.assertRaisesRegex(tz.TicketError, "ließ sich nicht ausführen"):
            tz.programm(["/nicht/vorhanden/programm"])

    def test_feste_umgebung(self):
        ausgabe = tz.programm(["/usr/bin/env"], ordner="/tmp/x").decode()
        self.assertIn("TMPDIR=/tmp/x", ausgabe)
        self.assertIn("HOME=/nonexistent", ausgabe)

    def test_zu_grosse_ausgabe(self):
        with patch.object(tz, "MAX_INPUT", 3), self.assertRaisesRegex(tz.TicketError, "zu groß"):
            tz.programm(["/bin/echo", "12345"])


class _MitEchtenProgrammen(unittest.TestCase):
    """Programme über PATH, Arbeitsordner in einem eigenen Testordner."""

    def setUp(self):
        ersatz = patch.object(tz, "programm", side_effect=mit_echten_pfaden(tz.programm))
        ersatz.start()
        self.addCleanup(ersatz.stop)
        arbeit = tempfile.TemporaryDirectory()
        self.addCleanup(arbeit.cleanup)
        self.arbeit = Path(arbeit.name)
        ordner = patch.object(tz, "WORK", self.arbeit)
        ordner.start()
        self.addCleanup(ordner.stop)


class EchteProgramme(_MitEchtenProgrammen):
    @unittest.skipUnless(programme("pdftotext"), "pdftotext fehlt")
    def test_pdf(self):
        self.assertEqual(tz.parse_t2med(tz.extract_text(pdf(), {})), tz.parse_t2med(EIN_TERMIN))

    @unittest.skipUnless(programme("gs", "pdftotext"), "Ghostscript oder Poppler fehlt")
    def test_postscript_und_aufgeraeumter_arbeitsordner(self):
        ticket = tz.parse_t2med(tz.extract_text(postscript(), {}))
        self.assertEqual(ticket, tz.parse_t2med(EIN_TERMIN))
        self.assertEqual(list(self.arbeit.iterdir()), [])

    @unittest.skipUnless(programme("gs", "pdftotext"), "Ghostscript oder Poppler fehlt")
    def test_postscript_mit_eingebetteter_schrift(self):
        roh = gzip.decompress(EINGEBETTET.ZIEL.read_bytes())
        self.assertEqual(roh, EINGEBETTET.postscript())     # die Datei gehört zum Erzeuger daneben
        self.assertNotIn(b"Testperson", roh)        # der Text steht nur in den Zeichennummern der Schrift
        with patch.object(tz, "_texterkennung", side_effect=AssertionError("keine Texterkennung nötig")):
            ticket = tz.parse_t2med(tz.extract_text(roh, {}))
        self.assertEqual((ticket.patient, len(ticket.appointments)), ("Testperson Alpha", 1))
        self.assertEqual((ticket.appointments[0].date, ticket.appointments[0].kind), ("17.09.2026", "Blutabnahme"))
        self.assertEqual(list(self.arbeit.iterdir()), [])



def als_bild_pdf(quelle: bytes) -> bytes:
    """Text-PDF in ein reines Bild-PDF wandeln (so kommt es vom Mac, wenn der Treiber rastert)."""
    from PIL import Image
    png = subprocess.run(["pdftoppm", "-singlefile", "-r", "250", "-gray", "-png", "-"], input=quelle,
                         capture_output=True, check=True).stdout
    ausgabe = io.BytesIO()
    with Image.open(io.BytesIO(png)) as seite:
        seite.convert("RGB").save(ausgabe, format="PDF", resolution=250)
    return ausgabe.getvalue()


def deutsch_vorhanden() -> bool:
    if not programme("pdftotext", "pdftoppm", "pdfinfo", "tesseract"):
        return False
    sprachen = subprocess.run(["tesseract", "--list-langs"], capture_output=True, text=True).stdout.split()
    return "deu" in sprachen


@unittest.skipUnless(deutsch_vorhanden(), "Texterkennung (Tesseract mit Deutsch, Poppler) fehlt")
class EchteTexterkennung(_MitEchtenProgrammen):
    def vergleichen(self, text_pdf):
        erwartet = tz.parse_t2med(tz.extract_text(text_pdf, {}))
        bild = als_bild_pdf(text_pdf)
        self.assertEqual(subprocess.run(["pdftotext", "-", "-"], input=bild, capture_output=True).stdout.strip(), b"")
        self.assertEqual(tz.parse_t2med(tz.extract_text(bild, {})), erwartet)
        self.assertEqual(list(self.arbeit.iterdir()), [])
        return erwartet

    def test_ein_termin(self):
        self.vergleichen(pdf())

    def test_vier_termine_mit_folgezeile_und_praxisfuss(self):
        zeilen = [(60, 790, "TERMINE"), (60, 765, "Max Mustermann"), (60, 740, KOPF.split()[0]), (260, 740, "Termintyp"),
                  (60, 710, "Mo. 12.10.2026, 07:45"), (260, 710, "Blutabnahme"), (260, 695, "nuechtern bleiben"),
                  (60, 660, "Mi. 14.10.2026, 10:30"), (260, 660, "Ultraschall"),
                  (60, 625, "Fr. 16.10.2026, 14:00"), (260, 625, "Befundbesprechung"),
                  (60, 590, "Mo. 19.10.2026, 09:15"), (260, 590, "Impfung"),
                  (270, 470, "Praxis Dr. med. Erika Beispiel"), (300, 455, "Musterstadt")]
        ticket = self.vergleichen(pdf(zeilen))
        self.assertEqual([t.kind for t in ticket.appointments], ["Blutabnahme nuechtern bleiben", "Ultraschall", "Befundbesprechung", "Impfung"])


class Protokoll(unittest.TestCase):
    def test_letzte_40_zeilen_ohne_inhalt(self):
        with tempfile.TemporaryDirectory() as ordner, patch.object(tz, "DATA", Path(ordner)):
            for nummer in range(50):
                tz.job_log(f"Auftrag erhalten: PDF, {nummer} Bytes")
            zeilen = (Path(ordner) / tz.LOG_FILE).read_text(encoding="utf-8").splitlines()
            self.assertEqual(oct((Path(ordner) / tz.LOG_FILE).stat().st_mode & 0o777), "0o600")
        self.assertEqual(len(zeilen), 40)
        self.assertTrue(zeilen[0].endswith("PDF, 10 Bytes"))
        self.assertTrue(zeilen[-1].endswith("PDF, 49 Bytes"))

    def test_protokoll_ohne_ordner_stoert_nicht(self):
        with patch.object(tz, "DATA", Path("/nicht/vorhanden")):
            tz.job_log("Auftrag erhalten")

    def test_art_des_auftrags(self):
        arten = [tz.job_kind(kopf) for kopf in (b"%PDF-1.4", b"%!PS-Adobe-3.0", b"PK\x03\x04", b"TERMINE")]
        self.assertEqual(arten, ["PDF", "PostScript", "XPS", "Text"])

    def test_zeiten(self):
        with tz.zeit("Probe"):
            pass
        self.assertRegex(tz.zeiten_text(), r"Probe \d+,\d+ s · .*gesamt \d+,\d+ s$")
        self.assertEqual(tz.sekunden(1.25), "1,2 s")
        self.assertEqual(tz.sekunden(0.031), "0,03 s")


if __name__ == "__main__":
    unittest.main()
