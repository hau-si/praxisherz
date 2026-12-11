"""Kalendereintrag (iCalendar), QR-Code und Rasterbefehle – jeweils für sich, ohne Bon."""
import contextlib
import io
import unittest
from datetime import datetime, timedelta, timezone
from zoneinfo import ZoneInfo

from hilfen import hat, qr_lesen
import bonbild
import kalender_qr as kq

BERLIN = ZoneInfo("Europe/Berlin")
MONTAG = datetime(2026, 11, 2, 10, 0)


def termine(anzahl, abstand=7):
    return [kq.KalenderTermin(MONTAG + timedelta(days=abstand * i)) for i in range(anzahl)]


def felder(ical: bytes, name: str) -> list[str]:
    """Werte einer Eigenschaft, nach dem Entfalten der Zeilen."""
    zeilen = ical.replace(b"\r\n ", b"").decode("utf-8").split("\r\n")
    return [z.partition(":")[2] for z in zeilen if z.partition(":")[0] == name]


def leise(funktion, *args, **kwargs):
    fehler = io.StringIO()
    with contextlib.redirect_stderr(fehler):
        ergebnis = funktion(*args, **kwargs)
    return ergebnis, fehler.getvalue()


class Titel(unittest.TestCase):
    def test_praefix_und_art(self):
        self.assertEqual(kq.kalendertitel("Praxis Beispiel", "Impfung"), "Praxis Beispiel: Impfung")
        self.assertEqual(kq.kalendertitel(" Praxis Beispiel :: ", "  Impfung   Grippe "), "Praxis Beispiel: Impfung Grippe")
        self.assertEqual(kq.kalendertitel("", "Impfung"), "Impfung")
        self.assertEqual(kq.kalendertitel("Praxis", " "), "Praxis")

    def test_nur_texte(self):
        for falsch in ((None, "x"), ("x", 5)):
            with self.subTest(falsch=falsch), self.assertRaises(ValueError):
                kq.kalendertitel(*falsch)


class Kalender(unittest.TestCase):
    def test_aufbau_je_anzahl(self):
        for anzahl in (1, 3, 4):
            with self.subTest(anzahl=anzahl):
                ical = kq.ical(termine(anzahl), {})
                self.assertTrue(ical.startswith(b"BEGIN:VCALENDAR\r\nVERSION:2.0\r\n"))
                self.assertTrue(ical.endswith(b"END:VEVENT\r\nEND:VCALENDAR\r\n"))
                self.assertEqual(ical.count(b"BEGIN:VEVENT"), anzahl)
                kennungen = felder(ical, "UID")
                self.assertEqual(len(set(kennungen)), anzahl)
                self.assertTrue(all(k == k.upper() for k in kennungen))
                self.assertNotIn(b"\n", ical.replace(b"\r\n", b""))
                self.assertEqual(felder(ical, "SUMMARY"), ["Termin Arztpraxis"] * anzahl)

    def test_doppelte_einmal_und_sortiert(self):
        a, b = termine(2)
        self.assertEqual(felder(kq.ical([b, a, b, a], {}), "DTSTART"), ["20261102T090000Z", "20261109T090000Z"])

    def test_winter_und_sommerzeit(self):
        for wann, utc in ((datetime(2026, 12, 1, 10), "20261201T090000Z"), (datetime(2026, 6, 1, 10), "20260601T080000Z")):
            self.assertEqual(felder(kq.ical([kq.KalenderTermin(wann)], {}), "DTSTART"), [utc])

    def test_andere_zeitzone(self):
        self.assertEqual(felder(kq.ical(termine(1), {"timezone": "Europe/London"}), "DTSTART"), ["20261102T100000Z"])

    def test_dauer_oder_echtes_ende(self):
        self.assertEqual(felder(kq.ical(termine(1), {}), "DTEND"), ["20261102T091500Z"])
        self.assertEqual(felder(kq.ical(termine(1), {"default_duration_minutes": 45}), "DTEND"), ["20261102T094500Z"])
        mit_ende = kq.KalenderTermin(MONTAG, MONTAG + timedelta(minutes=20))
        self.assertEqual(felder(kq.ical([mit_ende], {"default_duration_minutes": 45}), "DTEND"), ["20261102T092000Z"])

    def test_dauer_ueber_die_zeitumstellung_ist_echte_zeit(self):
        ical = kq.ical([kq.KalenderTermin(datetime(2026, 3, 29, 1, 50))], {"default_duration_minutes": 30})
        self.assertEqual((felder(ical, "DTSTART"), felder(ical, "DTEND")), (["20260329T005000Z"], ["20260329T012000Z"]))

    def test_unklare_zeiten_werden_nicht_geraten(self):
        fehlt = kq.KalenderTermin(datetime(2026, 3, 29, 2, 15))       # gibt es nicht
        doppelt = kq.KalenderTermin(datetime(2026, 10, 25, 2, 45))    # gibt es zweimal
        kaputt = kq.KalenderTermin("morgen")
        ical, meldung = leise(kq.ical, [fehlt, doppelt, kaputt, *termine(1)], {})
        self.assertEqual(ical.count(b"BEGIN:VEVENT"), 1)
        self.assertEqual(meldung, "invalid appointment datetime\n" * 3)

    def test_zeit_mit_zone_und_fold(self):
        for fold, utc in ((0, "20261025T004500Z"), (1, "20261025T014500Z")):
            wann = datetime(2026, 10, 25, 2, 45, tzinfo=BERLIN, fold=fold)
            self.assertEqual(felder(kq.ical([kq.KalenderTermin(wann)], {}), "DTSTART"), [utc])
        utc = datetime(2026, 11, 2, 9, tzinfo=timezone.utc)
        self.assertEqual(felder(kq.ical([kq.KalenderTermin(utc)], {}), "DTSTART"), ["20261102T090000Z"])

    def test_ohne_gueltigen_termin(self):
        with self.assertRaises(ValueError):
            kq.ical([], {})
        rueckwaerts = kq.KalenderTermin(MONTAG, MONTAG - timedelta(hours=1))
        with self.assertRaises(ValueError):
            leise(kq.ical, [rueckwaerts], {})

    def test_ort_nur_auf_wunsch_und_maskiert(self):
        einstellungen = {"summary": "Praxis; Haus A, Ebene\\2\nRaum 3", "location": "Beispielweg 7, 12345 Musterstadt"}
        self.assertEqual(felder(kq.ical(termine(1), einstellungen), "LOCATION"), [])
        ical = kq.ical(termine(1), {**einstellungen, "include_location": True})
        self.assertEqual(felder(ical, "LOCATION"), ["Beispielweg 7\\, 12345 Musterstadt"])
        self.assertEqual(felder(ical, "SUMMARY"), ["Praxis\\; Haus A\\, Ebene\\\\2\\nRaum 3"])

    def test_windows_zeilenende_im_titel(self):
        self.assertEqual(felder(kq.ical(termine(1), {"summary": "A\r\nB\rC\tD"}), "SUMMARY"), ["A\\nB\\nC\tD"])

    def test_lange_zeilen_gefaltet_ohne_zeichen_zu_teilen(self):
        titel = "Überweisung zur Kontrolle Ärztin " * 8
        ical = kq.ical(termine(1), {"summary": titel})
        for zeile in ical.split(b"\r\n"):
            self.assertLessEqual(len(zeile), 75)
            zeile.decode("utf-8")
        self.assertEqual(felder(ical, "SUMMARY"), [titel])

    def test_zeitstempel(self):
        stempel = datetime(2026, 10, 1, 6, 0, 5, tzinfo=timezone.utc)
        self.assertEqual(felder(kq.ical(termine(3), {}, jetzt=stempel), "DTSTAMP"), ["20261001T060005Z"] * 3)
        with self.assertRaises(ValueError):
            kq.ical(termine(1), {}, jetzt=datetime(2026, 10, 1))

    def test_falsche_einstellungen(self):
        for falsch in ({"default_duration_minutes": 0}, {"default_duration_minutes": 2000}, {"default_duration_minutes": "15"},
                       {"include_location": 1}, {"summary": "   "}, {"summary": "a\x07b"}, {"summary": None}):
            with self.subTest(falsch=falsch), self.assertRaises(ValueError):
                kq.ical(termine(1), falsch)

    @unittest.skipUnless(hat("icalendar"), "icalendar fehlt")
    def test_fremder_leser_versteht_den_kalender(self):
        from icalendar import Calendar
        ical = kq.ical(termine(4), {"include_location": True, "location": "Beispielweg 7, Musterstadt", "summary": "Praxis: Impfung"})
        ereignisse = Calendar.from_ical(ical).walk("VEVENT")
        self.assertEqual(len(ereignisse), 4)
        self.assertEqual(str(ereignisse[0]["LOCATION"]), "Beispielweg 7, Musterstadt")
        self.assertEqual(str(ereignisse[0]["SUMMARY"]), "Praxis: Impfung")
        self.assertEqual(ereignisse[3].decoded("DTSTART"), datetime(2026, 11, 23, 9, tzinfo=timezone.utc))


@unittest.skipUnless(hat("qrcode", "PIL"), "python3-qrcode fehlt")
class QrCode(unittest.TestCase):
    def test_kleiner_code_fuer_einen_termin(self):
        bild = kq.qr_bild(kq.ical(termine(1), {}), {})
        self.assertEqual((bild.mode, bild.size), ("1", (219, 219)))

    def test_raster_aus_ganzen_modulen_mit_ruhezone(self):
        import qrcode
        daten = kq.ical(termine(2), {})
        vergleich = qrcode.QRCode(error_correction=qrcode.constants.ERROR_CORRECT_M, border=4)
        vergleich.add_data(daten)
        vergleich.make(fit=True)
        matrix = vergleich.get_matrix()
        bild = kq.qr_bild(daten, {"max_width_dots": 384})
        punkte = bild.width // len(matrix)
        self.assertGreaterEqual(punkte, 3)
        self.assertEqual(bild.size, (len(matrix) * punkte,) * 2)
        for zeile, reihe in enumerate(matrix):
            for spalte, schwarz in enumerate(reihe):
                kasten = bild.crop((spalte * punkte, zeile * punkte, (spalte + 1) * punkte, (zeile + 1) * punkte))
                self.assertEqual(kasten.getextrema(), (0, 0) if schwarz else (255, 255))

    def test_zu_viel_inhalt(self):
        with self.assertRaises(kq.QrZuGross):
            kq.qr_bild(kq.ical(termine(25), {}), {})
        with self.assertRaises(kq.QrZuGross):
            kq.qr_bild(kq.ical(termine(4), {}), {"max_width_dots": 300})
        with self.assertRaises(kq.QrZuGross):
            kq.qr_bild(b"x" * 4000, {"max_width_dots": 384})

    def test_falsche_einstellungen(self):
        for falsch in ({"error_correction": "Z"}, {"quiet_zone_modules": 2}, {"max_width_dots": 500}, {"max_width_dots": 200.0},
                       {"min_module_dots": 2}, {"min_module_dots": 11}):
            with self.subTest(falsch=falsch), self.assertRaises(ValueError) as fall:
                kq.qr_bild(b"BEGIN", falsch)
            self.assertNotIsInstance(fall.exception, kq.QrZuGross)

    @unittest.skipUnless(hat("zxingcpp"), "zxing-cpp fehlt (nur Entwicklung)")
    def test_lesbar_byte_fuer_byte(self):
        for anzahl, einstellungen in ((1, {}), (2, {"include_location": True, "location": "Beispielweg 7, Musterstadt"}), (4, {})):
            with self.subTest(anzahl=anzahl):
                daten = kq.ical(termine(anzahl), einstellungen)
                self.assertEqual(qr_lesen(kq.qr_bild(daten, {"max_width_dots": 384})), daten)


@unittest.skipUnless(hat("PIL"), "python3-pil fehlt")
class Rasterbefehle(unittest.TestCase):
    def bild(self, breite, hoehe, schwarz=()):
        from PIL import Image
        bild = Image.new("1", (breite, hoehe), 1)
        for punkt in schwarz:
            bild.putpixel(punkt, 0)
        return bild

    def test_raster_mit_aufgefuellten_zeilen(self):
        befehl = bonbild.raster(self.bild(10, 2, [(0, 0), (9, 0), (8, 1)]))
        self.assertEqual(befehl, b"\x1dv0\x00\x02\x00\x02\x00" + bytes([0b10000000, 0b01000000, 0, 0b10000000]))

    def test_raster_grenzen(self):
        self.assertEqual(len(bonbild.raster(self.bild(384, 3))), 8 + 48 * 3)
        for falsch in (self.bild(385, 1), self.bild(8, 4097), self.bild(8, 8).convert("L")):
            with self.subTest(groesse=falsch.size, art=falsch.mode), self.assertRaises(ValueError):
                bonbild.raster(falsch)

    def test_seitenbild_in_streifen(self):
        befehl = bonbild.seitenbild(self.bild(3, 30, [(0, 0), (1, 23), (2, 24), (2, 29)]), 40, 10)
        erster = b"\x1b$\x28\x00" + b"\x1d$\x21\x00" + b"\x1b*\x21\x03\x00"
        zweiter = b"\x1b$\x28\x00" + b"\x1d$\x39\x00" + b"\x1b*\x21\x03\x00"
        spalten1 = bytes([0x80, 0, 0, 0, 0, 0x01, 0, 0, 0])
        spalten2 = bytes([0, 0, 0, 0, 0, 0, 0x84, 0, 0])
        self.assertEqual(befehl, erster + spalten1 + zweiter + spalten2)
        self.assertNotIn(b"\x1dv0", befehl)

    def test_seitenbild_rechtsbuendig_auf_breitem_papier(self):
        befehl = bonbild.seitenbild(self.bild(100, 24), 476, 0, seitenbreite=576)
        self.assertTrue(befehl.startswith(b"\x1b$\xdc\x01\x1d$\x17\x00\x1b*\x21\x64\x00"))

    def test_seitenbild_grenzen(self):
        for bild, x, y, breite in ((self.bild(10, 10), 411, 0, 420), (self.bild(10, 10), -1, 0, 420), (self.bild(10, 10), 0, 2368, 420),
                                   (self.bild(10, 10), 0, 0, 500), (self.bild(385, 10), 0, 0, 576), (self.bild(10, 385), 0, 0, 420)):
            with self.subTest(x=x, y=y, breite=breite, groesse=bild.size), self.assertRaises(ValueError):
                bonbild.seitenbild(bild, x, y, seitenbreite=breite)
        self.assertTrue(bonbild.seitenbild(self.bild(10, 10), 0, 2367, seitenbreite=420))


if __name__ == "__main__":
    unittest.main()
