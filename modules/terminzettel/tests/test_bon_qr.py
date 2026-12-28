"""Kalender-QR auf dem Bon: je Termin ein Seitenmodus-Block mit Uhrzeit, Terminart und QR-Code.

Gelesen wird der Bon mit dem eigenen Seitenleser aus hilfen.py; die QR-Codes werden (falls installiert) mit zxing-cpp
und icalendar zurückgelesen. Nur erfundene Daten.
"""
import contextlib
import io
import unittest
from datetime import datetime, timezone
from unittest.mock import patch

from hilfen import EIN_TERMIN, hat, qr_lesen, seiten, tz
import kalender_qr as kq

MIT_QR = {"calendar_qr": {"enabled": True}}
UHRZEITEN = ("07:45", "09:10", "11:30", "13:05", "15:50")
ARTEN = ("Blutabnahme", "EKG", "Sonographie", "Impfung", "Befundgespräch")


def ticket(anzahl, patient="Max Mustermann"):
    return tz.ParsedTicket(patient, [tz.Appointment("Di.", "20.10.2026", uhr, art) for uhr, art in zip(UHRZEITEN[:anzahl], ARTEN[:anzahl], strict=True)])


def bon(daten, cfg):
    fehler = io.StringIO()
    with contextlib.redirect_stderr(fehler):
        roh = tz.render(daten, cfg)
    return roh, fehler.getvalue()


def ereignis(seite):
    """Das eine VEVENT im QR-Code der Seite."""
    from icalendar import Calendar
    gelesen = qr_lesen(seite.qr())
    assert gelesen is not None, "QR-Code nicht lesbar"
    ereignisse = Calendar.from_ical(gelesen).walk("VEVENT")
    assert len(ereignisse) == 1
    return ereignisse[0], gelesen


@unittest.skipUnless(hat("qrcode", "PIL"), "python3-qrcode fehlt")
class Aufbau(unittest.TestCase):
    def test_ein_block_zwischen_datum_und_fuss(self):
        roh, meldung = bon(tz.parse_t2med(EIN_TERMIN), {**MIT_QR, "footer": {"text": "FUSSZEILE"}})
        self.assertEqual(meldung, "")
        bloecke = seiten(roh)
        self.assertEqual(len(bloecke), 1)
        self.assertLess(roh.index(b"Mi. 14.10.2026"), bloecke[0].von)
        self.assertLess(bloecke[0].bis, roh.index(b"FUSSZEILE"))
        self.assertNotIn(b"\x1dv0", roh)                         # ohne Logo/Absage-QR kein Rasterbild
        self.assertTrue(roh.endswith(b"\n\n\n\n\x1dV\x01"))

    def test_jeder_termin_ein_block_in_reihenfolge(self):
        daten = ticket(5)
        roh, _ = bon(daten, MIT_QR)
        bloecke = seiten(roh)
        self.assertEqual(len(bloecke), 5)
        for vorher, nachher in zip(bloecke, bloecke[1:], strict=False):
            self.assertLess(vorher.bis, nachher.von)
        for block, termin in zip(bloecke, daten.appointments, strict=True):
            with self.subTest(uhr=termin.time):
                self.assertEqual((block.breite, block.richtung), (420, 0))
                erster = block.streifen[0]
                breite = len(erster.spalten) // 3
                self.assertEqual(erster.x + breite, 420)                       # QR rechtsbündig
                self.assertEqual([s.unten for s in block.streifen], [23 + 24 * i for i in range(len(block.streifen))])
                self.assertEqual(len(block.streifen), -(-breite // 24))
                self.assertEqual(block.hoehe, 24 * len(block.streifen) + 8)
                self.assertTrue(all(s.art == 0x21 for s in block.streifen))
                self.assertEqual(block.texte[0].text, termin.time.encode())
                self.assertEqual(b"".join(t.text for t in block.texte[1:]).decode("cp858"), termin.kind)
                self.assertTrue(all(t.x == 0 and t.groesse == 0x11 for t in block.texte))
                self.assertTrue(all(len(t.text) * 24 <= erster.x - 12 for t in block.texte))
                # Nach dem Block: Seite drucken, Schrift zurück, Maßeinheit zurück.
                self.assertEqual(roh[block.bis - 1:block.bis + 7], b"\x0c\x1d!\x00\x1dP\x00\x00")

    def test_schrift_b_einfach_mit_umbruch(self):
        art = "Kontrolluntersuchung Schilddrüse mit ausführlichem Gespräch über Ergebnisse"
        daten = tz.ParsedTicket("Max Mustermann", [tz.Appointment("Di.", "20.10.2026", "07:45", art)])
        cfg = {"calendar_qr": {"enabled": True, "max_width_dots": 384}, "escpos": {"font": "B"},
               "layout": {"double_width": False, "double_height": False}}
        block = seiten(bon(daten, cfg)[0])[0]
        qr_x = block.streifen[0].x
        self.assertEqual(qr_x + len(block.streifen[0].spalten) // 3, 420)
        self.assertGreater(len(block.texte), 2)
        self.assertTrue(all(t.groesse == 0 for t in block.texte))
        self.assertEqual([t.y for t in block.texte], [23 + 30 * i for i in range(len(block.texte))])
        self.assertEqual(b"".join(t.text for t in block.texte[1:]).decode("cp858").replace(" ", ""), art.replace(" ", ""))
        self.assertTrue(all(t.x + 10 * len(t.text) <= qr_x - 12 for t in block.texte))

    def test_grosser_wunsch_laesst_platz_fuer_die_uhrzeit(self):
        breiten = []
        echt = kq.qr_bild

        def merken(daten, einstellungen):
            breiten.append(einstellungen["max_width_dots"])
            return echt(daten, einstellungen)

        with patch.object(kq, "qr_bild", side_effect=merken):
            roh, _ = bon(tz.parse_t2med(EIN_TERMIN), {"calendar_qr": {"enabled": True, "max_width_dots": 384}})
        self.assertEqual(breiten, [420 - 5 * 24 - 12])
        self.assertGreaterEqual(seiten(roh)[0].streifen[0].x, 5 * 24 + 12)

    def test_nur_beginn_als_kalendertermin_und_art_im_titel(self):
        erhalten = []
        echt = kq.ical

        def pruefen(liste, einstellungen):
            self.assertEqual(set(vars(liste[0])), {"start", "end"})
            erhalten.append(echt(liste, einstellungen))
            return erhalten[-1]

        with patch.object(kq, "ical", side_effect=pruefen):
            bon(tz.parse_t2med(EIN_TERMIN), MIT_QR)
        self.assertEqual(len(erhalten), 1)
        self.assertIn(b"SUMMARY:Termin Arztpraxis: Blutabnahme", erhalten[0])
        self.assertNotIn(b"Mustermann", erhalten[0])


@unittest.skipUnless(hat("qrcode", "PIL"), "python3-qrcode fehlt")
class Rueckfall(unittest.TestCase):
    """Klappt der QR nicht, bleibt der Bon genau der einfache Textbon."""

    def test_fehler_im_qr(self):
        daten = tz.parse_t2med(EIN_TERMIN)
        ohne, _ = bon(daten, {})
        for fehler, meldung in ((RuntimeError("Max Mustermann"), "calendar QR generation failed\n"), (kq.QrZuGross(), "calendar QR payload too large\n")):
            with self.subTest(meldung=meldung), patch.object(kq, "qr_bild", side_effect=fehler):
                self.assertEqual(bon(daten, MIT_QR), (ohne, meldung))

    def test_ein_fehler_in_der_mitte(self):
        daten = ticket(4)
        echt, aufrufe = kq.qr_bild, []

        def zweiter_scheitert(inhalt, einstellungen):
            aufrufe.append(1)
            if len(aufrufe) == 2:
                raise RuntimeError("EKG von Max Mustermann")
            return echt(inhalt, einstellungen)

        with patch.object(kq, "qr_bild", side_effect=zweiter_scheitert):
            roh, meldung = bon(daten, MIT_QR)
        self.assertEqual(meldung, "calendar QR generation failed\n")
        bloecke = seiten(roh)
        mit_qr = [t for t in daten.appointments if t.kind != "EKG"]
        self.assertEqual(len(bloecke), len(mit_qr))
        for block, termin in zip(bloecke, mit_qr, strict=True):
            self.assertEqual(block.texte[0].text.decode(), termin.time)
            self.assertEqual(b"".join(t.text for t in block.texte[1:]).decode("cp858"), termin.kind)
        self.assertIn(b"09:10  EKG\n", roh)                    # dieser Termin als einfache Textzeile

    def test_zu_hohe_zeile(self):
        from PIL import Image
        daten = tz.ParsedTicket("Max Mustermann", [tz.Appointment("Di.", "20.10.2026", "07:45", "Lang " * 90)])
        ohne, _ = bon(daten, {})
        with patch.object(kq, "qr_bild", return_value=Image.new("1", (219, 219), 1)):
            roh, meldung = bon(daten, MIT_QR)
        self.assertEqual((roh, meldung), (ohne, "calendar QR generation failed\n"))
        self.assertEqual(seiten(roh), [])

    def test_ausgeschaltet_erzeugt_nichts(self):
        with patch.object(kq, "ical") as kalender, patch.object(kq, "qr_bild") as code:
            bon(tz.parse_t2med(EIN_TERMIN), {"calendar_qr": {"enabled": False}})
        kalender.assert_not_called()
        code.assert_not_called()

    def test_kaputte_einstellungen(self):
        daten = tz.parse_t2med(EIN_TERMIN)
        ohne, _ = bon(daten, {})
        for falsch in ("keine Tabelle", {"enabled": "ja"}, {"enabled": True, "position": "oben"}, {"enabled": True, "max_width_dots": 20},
                       {"enabled": True, "summary": 7}):
            with self.subTest(falsch=falsch):
                self.assertEqual(bon(daten, {"calendar_qr": falsch}), (ohne, "calendar QR generation failed\n"))

    def test_zu_grosse_terminschrift(self):
        daten = tz.parse_t2med(EIN_TERMIN)
        ohne, _ = bon(daten, {"layout": {"appointment_size": "4x4"}})
        # Neben 4-fach breiter Schrift bleiben nur 168 Punkte: zu wenig für lesbare Module.
        self.assertEqual(bon(daten, {"layout": {"appointment_size": "4x4"}, **MIT_QR}), (ohne, "calendar QR payload too large\n"))


@unittest.skipUnless(hat("qrcode", "PIL", "zxingcpp", "icalendar"), "qrcode, zxing-cpp oder icalendar fehlt")
class Zuruecklesen(unittest.TestCase):
    def test_zeiten_und_titel_aus_den_gedruckten_codes(self):
        for anzahl in (1, 3):
            with self.subTest(anzahl=anzahl):
                daten = ticket(anzahl)
                roh, _ = bon(daten, {"calendar_qr": {"enabled": True, "summary": "Praxis Beispiel"}})
                for block, termin in zip(seiten(roh), daten.appointments, strict=True):
                    gelesen, inhalt = ereignis(block)
                    stunde, minute = map(int, termin.time.split(":"))
                    self.assertEqual(gelesen.decoded("DTSTART"), datetime(2026, 10, 20, stunde - 2, minute, tzinfo=timezone.utc))
                    self.assertEqual(str(gelesen["SUMMARY"]), "Praxis Beispiel: " + termin.kind)
                    self.assertNotIn("LOCATION", gelesen)
                    self.assertNotIn(b"Mustermann", inhalt)

    def test_sonderzeichen_im_titel(self):
        daten = tz.ParsedTicket("Max Mustermann", [tz.Appointment("Di.", "20.10.2026", "07:45", 'Röntgen, Knie; "links"')])
        for praefix, titel in (("Praxis, Nord: ", 'Praxis, Nord: Röntgen, Knie; "links"'), ("", 'Röntgen, Knie; "links"')):
            with self.subTest(praefix=praefix):
                roh, _ = bon(daten, {"calendar_qr": {"enabled": True, "summary": praefix}})
                gelesen, inhalt = ereignis(seiten(roh)[0])
                self.assertEqual(str(gelesen["SUMMARY"]), titel)
                self.assertNotIn(b"Mustermann", inhalt)

    def test_mittlerer_fehler_laesst_die_anderen_codes_ganz(self):
        daten = ticket(4)
        echt, aufrufe = kq.qr_bild, []

        def dritter_scheitert(inhalt, einstellungen):
            aufrufe.append(1)
            if len(aufrufe) == 3:
                raise RuntimeError("x")
            return echt(inhalt, einstellungen)

        with patch.object(kq, "qr_bild", side_effect=dritter_scheitert):
            roh, _ = bon(daten, MIT_QR)
        anfaenge = [ereignis(block)[0].decoded("DTSTART").strftime("%H:%M") for block in seiten(roh)]
        self.assertEqual(anfaenge, ["05:45", "07:10", "11:05"])


if __name__ == "__main__":
    unittest.main()
