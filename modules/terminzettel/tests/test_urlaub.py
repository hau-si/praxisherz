"""Nächste Urlaube mit Vertretung unten auf dem Bon (Verbindung „zeiten“, erfundene Beispieldaten)."""
import importlib.util
import json
from datetime import date, timedelta
from pathlib import Path
import re
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "lib"))
spec = importlib.util.spec_from_file_location("ticket_urlaub_test", ROOT / "lib" / "terminzettel.py")
app = importlib.util.module_from_spec(spec)
sys.modules[spec.name] = app
spec.loader.exec_module(app)

HEUTE = date(2026, 12, 9)
VERTRETUNG = [{"von": "2026-12-21", "bis": "2027-01-02", "praxen": [{"name": "Praxis Dr. Beispiel", "strasse": "Musterweg 1", "ort": "Beispielstadt", "telefon": "0123 456789"}]}]
PAKET = [
    {"art": "urlaub", "von": "2026-12-21", "bis": "2027-01-02", "vertretung": VERTRETUNG},
    {"art": "feiertag", "von": "2026-12-25", "bis": "2026-12-25", "vertretung": []},
    {"art": "sonder", "von": "2026-12-12", "bis": "2026-12-12", "vertretung": []},
    {"art": "geschlossen", "von": "2026-12-14", "bis": "2026-12-14", "stunden": ["10:00-12:00"], "vertretung": []},
    {"art": "urlaub", "von": "2026-11-01", "bis": "2026-11-05", "vertretung": []},
    {"art": "urlaub", "von": "2027-08-01", "bis": "2027-08-14", "vertretung": []},
    {"art": "fortbildung", "von": "2027-01-20", "bis": "2027-01-20", "vertretung": []},
]


def cfg(**kw):
    return {"urlaub": {"enabled": True, "days": 90, "heading": "Unsere nächsten Urlaube", "size": "1x1", "paket": PAKET, **kw}}


class Urlaub(unittest.TestCase):
    def test_nur_schliessungen_im_zeitraum(self):
        z = app.urlaub_zeilen(cfg(), HEUTE)
        self.assertEqual([s for s, _ in z], ["21.12. – 02.01.2027", "20.01.2027"])   # Feiertag, Sonderöffnung, Stundenweise, Vergangenes, Fernes fehlen
        self.assertEqual(z[0][1], ["Vertretung: Praxis Dr. Beispiel, Musterweg 1, Beispielstadt, Tel. 0123 456789"])
        self.assertEqual(z[1][1], [])

    def test_zeitraum_und_aus(self):
        self.assertEqual(len(app.urlaub_zeilen(cfg(days=30), HEUTE)), 1)
        self.assertEqual(len(app.urlaub_zeilen(cfg(days=365), HEUTE)), 3)
        self.assertEqual(app.urlaub_zeilen(cfg(enabled=False), HEUTE), [])
        self.assertEqual(app.urlaub_zeilen({}, HEUTE), [])

    def test_overlay_prueft(self):
        c = app.apply_overlay({}, {"urlaub": {"enabled": True, "days": 180, "heading": "Urlaube", "size": "1x1"}})
        self.assertEqual(c["urlaub"]["days"], 180)
        with self.assertRaises(app.TicketError):
            app.apply_overlay({}, {"urlaub": {"enabled": True, "days": 9999}})

    def test_bon_enthaelt_block_unten(self):
        liste = app.ParsedTicket(patient="Max Muster", appointments=[app.Appointment("Mo", "14.12.2026", "09:30", "Kontrolle")])
        c = {"urlaub": {"enabled": True, "days": 365, "heading": "Unsere nächsten Urlaube", "size": "1x1"}, "output": {"format": "text"}}
        with tempfile.TemporaryDirectory() as d:
            datei = Path(d) / "z.json"
            datei.write_text(json.dumps({"zeiten": {"format": 1, "ereignisse": [{"art": "urlaub", "von": (date.today() + timedelta(days=30)).isoformat(), "bis": (date.today() + timedelta(days=35)).isoformat(), "vertretung": VERTRETUNG}]}}))
            app.VERBINDUNG = datei
            text = app.render(liste, c).decode()
        self.assertIn("Unsere nächsten Urlaube", text)
        self.assertIn("Vertretung: Praxis Dr. Beispiel", text)
        self.assertLess(text.index("Kontrolle"), text.index("Unsere nächsten Urlaube"))

    def test_ohne_verbindung_kein_fehler(self):
        app.VERBINDUNG = Path("/nicht/vorhanden.json")
        self.assertEqual(app.urlaub_zeilen({"urlaub": {"enabled": True, "days": 30}}, HEUTE), [])

    def test_strich_ohne_fragezeichen(self):   # cp858 kennt „–“ nicht; der Bondrucker druckte „?“
        bon = app.Bon({})
        self.assertEqual(bon.kodiert("21.12. \u2013 02.01.2027"), b"21.12. - 02.01.2027")
        self.assertEqual(bon.kodiert("\u201eHallo\u201c \u2026"), b'"Hallo" ...')
        self.assertEqual(bon.kodiert("Grüße"), "Grüße".encode("cp858"))


class Vorschau(unittest.TestCase):
    def test_beispiele_passen_zusammen(self):
        import preview
        heute = date.today()
        cfg_v = preview.build_config({"urlaub": {"enabled": True, "days": 30}})
        urlaub = cfg_v["urlaub"]["paket"][0]
        von, bis = date.fromisoformat(urlaub["von"]), date.fromisoformat(urlaub["bis"])
        tage = [date(int(j), int(m), int(t)) for t, m, j in re.findall(r"(\d\d)\.(\d\d)\.(\d{4}),", preview.sample_text(heute))]
        self.assertEqual(len(tage), 3)
        for tag in tage:
            self.assertFalse(von <= tag <= bis, "Beispieltermin im Beispielurlaub")
        self.assertLessEqual((von - heute).days, 30)   # auch beim kürzesten Zeitraum sichtbar
        vorlage = (ROOT / "lib" / "config.toml").read_text(encoding="utf-8")
        for praxis in urlaub["vertretung"][0]["praxen"]:
            self.assertNotEqual(praxis["name"], "Praxis Dr. Beispiel", "Vertretung heißt wie die eigene Praxis")
            self.assertNotIn(praxis["name"], vorlage)


if __name__ == "__main__":
    unittest.main()
