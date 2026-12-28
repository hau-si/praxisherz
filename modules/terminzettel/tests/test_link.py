"""Ein Code zum Ändern oder Absagen auf Zetteln aus dem Kalender, Kalender-QR bei vielen Terminen weglassen. Nur erfundene Daten."""
import io
import json
import re
import subprocess
import sys
import time
import unittest
from unittest.mock import patch

from hilfen import tz
import auftraege as au
import kalender_qr
import preview

EINER = "https://www.example.org/?pt#AbCdEfGhIjKlMnOpQrSt-_zkYD"
TEIL = "AbCdEfGhIjKlMnOpQrSt-_zkYD"


def alle(n, basis="https://www.example.org"):
    return f"{basis}/?pt#" + ".".join([TEIL] * n)


def link(adresse=EINER, art="aendern", termine=1):
    return {"adresse": adresse, "art": art, "termine": termine}


def auftrag(n, **mehr):
    termine = [{"tag": f"2027-01-{14 + i:02d}", "uhr": "10:05", "art": ""} for i in range(n)]
    return {"format": 1, "zeit": int(time.time()), "drucker": "Bon", "breite": 80, "termine": termine, "hinweise": [], **mehr}


class Pruefung(unittest.TestCase):
    def test_nur_diese_form(self):
        for gut, n in ((EINER, 1), (EINER[:-4], 1), (alle(3), 3), (alle(8), 8), ("https://praxis.example.org:8443/unter-seite/?pt#" + TEIL, 1)):
            self.assertEqual(au.link(link(gut, termine=n), 12)["adresse"], gut)
        falsch = [EINER.replace("https", "http"), EINER + ".", EINER + " ", EINER + "\n", EINER[:-1], EINER.replace("?pt", "?pb"), alle(9),
                  alle(8, "https://" + "x" * 120 + ".example.org"), "https://nutzer@example.org/?pt#" + TEIL, "javascript:alert(1)//?pt#" + TEIL,
                  "https://www.example.org/?pt=1#" + TEIL, "https://www.exämple.org/?pt#" + TEIL, "", None, 5]
        for a in falsch:
            with self.subTest(a=a):
                n = a.split("#")[1].count(".") + 1 if isinstance(a, str) and "#" in a else 1
                self.assertIsNone(au.link(link(a, termine=n), 12))
        for d in (None, "x", link(art="mail"), link(termine=2), link(termine="1"), link(termine=True), {**link(alle(3)), "termine": 1}, link(alle(3), termine=3)):
            with self.subTest(d=d):
                self.assertIsNone(au.link(d, 2))

    def test_beschriftung(self):
        self.assertEqual((au.link(link(), 1)["oben"], au.link(link(art="absagen"), 1)["oben"]), ("", "Absagen"))
        self.assertEqual(au.link(link(), 3)["oben"], "Nächsten Termin ändern oder absagen")
        self.assertEqual(au.link(link(art="absagen"), 3)["oben"], "Nächsten Termin absagen")
        self.assertEqual(au.link(link(alle(8), termine=8), 12)["unten"], "Gilt für die nächsten 8 Termine.")
        self.assertEqual(au.link(link(alle(3), termine=3), 3)["unten"], "Ein Code für alle Termine.")
        self.assertEqual(au.link(link(), 1)["unten"], "")


class Zettel(unittest.TestCase):
    """Gezählt wird, welche Inhalte in einen QR-Code gehen."""
    def bon(self, n, einst=None, breite=80, **mehr):
        inhalte = []
        echt = kalender_qr.qr_bild

        def merken(daten, e):
            bild = echt(daten, e)
            inhalte.append((bytes(daten), bild.width))
            return bild
        cfg = preview.build_config(einst or {})
        raus = []
        with patch.object(tz, "load_config", return_value=cfg), patch.object(tz, "an_drucker", side_effect=lambda d, c: raus.append(d)), \
                patch.object(kalender_qr, "qr_bild", side_effect=merken), patch("sys.stderr", io.StringIO()):
            au.drucken(auftrag(n, breite=breite, **mehr))
        text = raus[0].decode("cp858", "replace")
        self.glatt = " ".join(text.split())
        return text, [d for d, _ in inhalte if d.startswith(b"https")], [d for d, _ in inhalte if d.startswith(b"BEGIN")], [d for d, _ in inhalte if d.startswith(b"mailto")]

    MAIL = {"cancel": {"enabled": True, "to": "praxis@example.org", "subject": "Absage", "body": "x", "caption": "Absagen"}}

    def test_ein_code_nie_beides(self):
        for n in (1, 4, 5, 12):
            for breite in (58, 80):
                with self.subTest(n=n, breite=breite):
                    m = min(8, n)
                    a = EINER if n == 1 else alle(m)
                    text, links, kalender, mail = self.bon(n, self.MAIL, breite, link=link(a, termine=m))
                    self.assertEqual((set(links), mail), ({a.encode()}, []))
                    self.assertEqual(len(kalender), n if n < 5 else 0)
                    self.assertEqual("Gilt für die nächsten 8 Termine.\n" in text and "  Gilt" not in text, n == 12)
                    self.assertEqual("Ein Code für alle Termine.\n" in text, 1 < n < 9)

    def test_ohne_link_wie_bisher(self):
        self.assertEqual(len(self.bon(1, self.MAIL)[3]), 1)
        self.assertEqual(self.bon(1, self.MAIL, link=link(EINER + "."))[1], [])
        aus = {**self.MAIL, "link": {"enabled": False, "caption": "", "width_dots": 292}}
        _, links, _, mail = self.bon(1, aus, link=link())
        self.assertEqual((links, len(mail)), ([], 1))

    def test_weglassen_ab(self):
        for ab, n, codes in ((0, 12, 12), (2, 2, 0), (2, 1, 1), (10, 9, 9), (10, 10, 0)):
            with self.subTest(ab=ab, n=n):
                m = min(8, n)
                text, _, kalender, _ = self.bon(n, {"qr": {"omit_from": ab}}, link=link(EINER if n == 1 else alle(m), termine=m))
                self.assertEqual(len(kalender), codes)
                if not codes:
                    self.assertIn("Do. 14.01.2027  10:05\n", text)
        # Ohne gemeinsamen Code (keine Homepage, nur nächster Termin, Bereich aus) behält jeder Termin seinen Code
        aus = {"link": {"enabled": False, "caption": "", "width_dots": 292}}
        for einst, mehr in (({}, {}), ({}, {"link": link()}), (aus, {"link": link(alle(8), termine=8)})):
            self.assertEqual(len(self.bon(9, einst, **mehr)[2]), 9)
        for falsch in (11, -1, "5", True):
            with self.assertRaises(tz.TicketError):
                preview.build_config({"qr": {"omit_from": falsch}})

    def test_t2med_viele(self):
        cfg = preview.build_config({})
        self.assertEqual(preview.bon_daten(cfg, "t2med", 12).count(b"\x1bL"), 12, "Zettel aus T2med behalten ihre Codes")
        cfg["termin_link"] = {"adresse": "", "oben": "", "unten": "Ein Code für alle Termine."}
        for spalten, breite in ((48, 576), (35, 420)):
            cfg["layout"].update(columns=spalten, page_width_dots=breite)
            bon = preview.bon_daten(cfg, "t2med", 12).decode("cp858", "replace")
            self.assertNotIn("\x1bL", bon)
            zeilen = [z for z in bon.split("\n") if re.search(r"\d\d:\d\d", z)]
            self.assertEqual(len(zeilen), 12)
            for wort in ("Lungenfunktion", "Verbandwechsel", "Blutdruck"):
                self.assertIn(wort, bon, "kein Wort zerrissen")
            self.assertEqual(sum("Verbandwechsel" in z or "Lungenfunktion" in z for z in zeilen), bon.count("Verbandwechsel") + 1, "eine Zeile je Termin, auch auf 58 mm")
        cfg = preview.build_config({})
        self.assertEqual(preview.bon_daten(cfg, "t2med", 4).count(b"\x1bL"), 4)

    def test_lange_art(self):
        cfg = preview.build_config({"qr": {"omit_from": 1}})
        cfg["layout"].update(columns=35, page_width_dots=420)
        cfg["termin_link"] = {"adresse": "", "oben": "", "unten": "Ein Code für alle Termine."}
        text = "TERMINE\nErika Musterfrau\nTerminzeitpunkt          Termintyp\n"
        text += f"Do. 14.01.2027, 10:05  Kontrolle Blutdruck\nFr. 15.01.2027, 10:05  {'Langzeitblutdruckmessungsgespräch' * 2}\n"
        bon = preview.bon_daten(cfg, "t2med", 2, text).decode("cp858", "replace")
        self.assertIn("Do. 14.01.27 10:05 Kontrolle\n", bon)
        self.assertIn("\n  Blutdruck\n", bon)
        self.assertTrue(all(len(re.sub(r"[\x00-\x1f].|\x1d!.", "", z)) <= 40 for z in bon.split("\n") if "Langzeit" in z))

    def test_testdruck_wie_vorschau(self):
        def druck(**wahl):
            ein = json.dumps({"overlay": {}, "format": "escpos", **wahl}).encode()
            return subprocess.run([sys.executable, "-B", preview.__file__], input=ein, capture_output=True, check=True).stdout.decode("cp858", "replace")
        kalender = druck(quelle="kalender", zahl=12)
        self.assertIn("Gilt für die nächsten 8 Termine.", kalender)
        self.assertNotIn("Musterfrau", kalender)
        self.assertIn("Musterfrau", druck(quelle="t2med", zahl=5))
        self.assertEqual((druck().count("\x1bL"), druck(quelle="t2med", zahl=4).count("\x1bL")), (3, 4))

    def test_lesbar(self):
        """Mindestens vier Druckpunkte je Kästchen, auch klein eingestellt und auf 58 mm."""
        for n in range(1, 9):
            for breite, seite in ((224, 420), (384, 420), (224, 576)):
                cfg = preview.build_config({"link": {"enabled": True, "caption": "", "width_dots": breite}})
                cfg["layout"]["page_width_dots"] = seite
                a = EINER if n == 1 else alle(n, "https://www.gemeinschaftspraxis-musterstadt-am-beispielsee.example.org")
                cfg["termin_link"] = au.link(link(a, termine=n), n)
                gesehen = []
                echt = kalender_qr.qr_bild
                with patch.object(kalender_qr, "qr_bild", side_effect=lambda d, e, gesehen=gesehen, echt=echt: (gesehen.append(e), echt(d, e))[1]):
                    self.assertTrue(tz._link_qr(tz.Bon(cfg), cfg))
                self.assertGreaterEqual(gesehen[-1]["min_module_dots"], 4, (n, breite, seite))

    def test_vorschau(self):
        for quelle in ("t2med", "kalender"):
            for n in (1, 4, 5, 12):
                png, _ = preview.render_preview({}, quelle=quelle, zahl=n)
                self.assertTrue(png.startswith(b"\x89PNG"))


if __name__ == "__main__":
    unittest.main()
