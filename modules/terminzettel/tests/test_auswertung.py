"""Auswertung der T2med-Terminliste (parse_t2med). Nur erfundene Namen und Termine."""
import unittest
from datetime import datetime

from hilfen import EIN_TERMIN, KOPF, beleg, tz


def arten(ticket):
    return [t.kind for t in ticket.appointments]


class Grundfall(unittest.TestCase):
    def test_patient_und_termin(self):
        ticket = tz.parse_t2med(EIN_TERMIN)
        self.assertEqual(ticket.patient, "Max Mustermann")
        self.assertEqual(ticket.appointments, [tz.Appointment("Mi.", "14.10.2026", "08:15", "Blutabnahme")])
        self.assertEqual(ticket.appointments[0].dt, datetime(2026, 10, 14, 8, 15))

    def test_punkt_hinter_wochentag_darf_fehlen_und_leerraum_wird_zusammengefasst(self):
        ticket = tz.parse_t2med(beleg("Mi 14.10.2026,08:15     Blut   abnahme   "))
        self.assertEqual(ticket.appointments[0].weekday, "Mi.")
        self.assertEqual(arten(ticket), ["Blut abnahme"])

    def test_kurze_schreibweisen_werden_vereinheitlicht_und_gleiche_termine_zaehlen_einmal(self):
        ticket = tz.parse_t2med(beleg("Fr. 2.10.2026, 7:05 Impfung", "Fr. 02.10.2026, 07:05 Impfung"))
        self.assertEqual([(t.date, t.time) for t in ticket.appointments], [("02.10.2026", "07:05")])

    def test_sortiert_nach_zeitpunkt(self):
        ticket = tz.parse_t2med(beleg("Do. 15.10.2026, 11:00 Ultraschall", "Mi. 14.10.2026, 16:30 Befundbesprechung",
                                      "Mi. 14.10.2026, 08:15 Blutabnahme", "Do. 15.10.2026, 11:00 Ultraschall"))
        self.assertEqual(arten(ticket), ["Blutabnahme", "Befundbesprechung", "Ultraschall"])

    def test_gleiche_zeit_verschiedene_art_bleibt_doppelt(self):
        ticket = tz.parse_t2med(beleg("Mi. 14.10.2026, 08:15 Blutabnahme", "Mi. 14.10.2026, 08:15 EKG"))
        self.assertEqual(arten(ticket), ["Blutabnahme", "EKG"])

    def test_patient_ist_letzte_zeile_vor_der_tabelle(self):
        text = "Praxis Dr. med. Erika Beispiel\nTERMINE für\n\nAnna Beispiel\n" + KOPF + "\nMi. 14.10.2026, 08:15 EKG\n"
        self.assertEqual(tz.parse_t2med(text).patient, "Anna Beispiel")

    def test_tabulatoren_und_steuerfreie_sonderzeichen(self):
        text = "TERMINE\nMax\tMustermann\nTerminzeitpunkt\tTermintyp\nMi. 14.10.2026, 08:15\tEKG\n\t\t\tmit Belastung\n"
        ticket = tz.parse_t2med(text)
        self.assertEqual(ticket.patient, "Max     Mustermann")
        self.assertEqual(arten(ticket), ["EKG mit Belastung"])

    def test_geschuetzte_leerzeichen_und_zeilenenden_aus_windows_und_mac(self):
        for umbau in (lambda t: t.replace(" ", " "), lambda t: t.replace("\n", "\r\n"), lambda t: t.replace("\n", "\r")):
            with self.subTest(umbau=umbau):
                self.assertEqual(len(tz.parse_t2med(umbau(EIN_TERMIN)).appointments), 1)


class Folgezeilen(unittest.TestCase):
    ZEILE = "Mi. 14.10.2026, 08:15 Lungenfunktion"

    def test_eingerueckte_folgezeile_gehoert_zur_terminart(self):
        einzug = " " * self.ZEILE.index("Lungenfunktion")
        ticket = tz.parse_t2med(beleg(self.ZEILE, einzug + "vor   und nach", einzug + "   Spray"))
        self.assertEqual(arten(ticket), ["Lungenfunktion vor und nach Spray"])

    def test_weniger_eingerueckter_text_ist_fuss(self):
        ticket = tz.parse_t2med(beleg(self.ZEILE, "  Bitte Versichertenkarte mitbringen.", " " * 30 + "kein Anhang mehr"))
        self.assertEqual(arten(ticket), ["Lungenfunktion"])

    def test_nach_leerzeile_kein_anhang(self):
        ticket = tz.parse_t2med(beleg(self.ZEILE, "", " " * 40 + "Praxis Dr. med. Erika Beispiel"))
        self.assertEqual(arten(ticket), ["Lungenfunktion"])

    def test_leerzeilen_zwischen_terminen(self):
        ticket = tz.parse_t2med(beleg(self.ZEILE, "", "", "Do. 15.10.2026, 09:00 Gespräch"))
        self.assertEqual(arten(ticket), ["Lungenfunktion", "Gespräch"])


class Ablehnung(unittest.TestCase):
    def abgelehnt(self, text, muster=None):
        with self.assertRaises(tz.TicketError) as fall:
            tz.parse_t2med(text)
        if muster:
            self.assertRegex(str(fall.exception), muster)
        return str(fall.exception)

    def test_kaputte_terminzeilen_gehen_nicht_still_verloren(self):
        for zeile in ("Do. 15.10.2026, 09:00", "Mon. 19.10.2026, 10:00 Labor", "Xy. 19.10.2026, 10:00 Labor",
                      "Mö 19.10.2026, 10:00 Labor", "19.10.2026 Labor", "Do. 15-10-26 Labor"):
            with self.subTest(zeile=zeile):
                self.abgelehnt(beleg("Mi. 14.10.2026, 08:15 EKG", zeile), "Terminzeile")

    def test_unmoegliches_datum_oder_uhrzeit_ohne_daten_in_der_meldung(self):
        for zeile in ("Fr. 30.02.2026, 09:00 EKG", "Mi. 14.10.2026, 24:30 EKG", "Mi. 14.13.2026, 09:00 EKG"):
            with self.subTest(zeile=zeile):
                meldung = self.abgelehnt(beleg(zeile))
                self.assertNotIn("2026", meldung)
                self.assertNotIn("EKG", meldung)

    def test_genau_eine_beschriebene_seite(self):
        self.abgelehnt(EIN_TERMIN + "\f" + EIN_TERMIN, "Seite")
        self.assertEqual(len(tz.parse_t2med("\f \n" + EIN_TERMIN + "\f\n\f").appointments), 1)

    def test_kopfzeile_fehlt_oder_doppelt(self):
        self.abgelehnt("Liste ohne Tabelle\nMi. 14.10.2026, 08:15 EKG\n", "Kopfzeile")
        self.abgelehnt(EIN_TERMIN + KOPF + "\nDo. 15.10.2026, 09:00 EKG\n", "Kopfzeile")

    def test_ohne_patient(self):
        self.abgelehnt("TERMINE\n\n" + KOPF + "\nMi. 14.10.2026, 08:15 EKG\n", "Patient")

    def test_ohne_termine(self):
        self.abgelehnt(beleg("Keine weiteren Termine vereinbart."), "keine Termine")

    def test_steuerzeichen_vor_jeder_auswertung(self):
        for zeichen in ("\x1b", "\x00", "\x7f", "\x9b"):
            with self.subTest(zeichen=repr(zeichen)):
                self.abgelehnt(beleg("Mi. 14.10.2026, 08:15 EKG" + zeichen + "@"), "Steuerzeichen")

    def test_ist_ein_valueerror(self):
        self.assertTrue(issubclass(tz.TicketError, ValueError))


if __name__ == "__main__":
    unittest.main()
