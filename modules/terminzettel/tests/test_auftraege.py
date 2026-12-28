"""Zettel im Auftrag des Kalenders: Prüfung, Layout ohne Name, Ergebnis, nie doppelt. lp ist nachgestellt; nur erfundene Daten."""
import json
import subprocess
import tempfile
import time
import unittest
from pathlib import Path
from unittest.mock import patch

from hilfen import tz
import auftraege as au

KENNUNG = "ab" * 16


class Auftraege(unittest.TestCase):
    def setUp(self):
        t = tempfile.TemporaryDirectory()
        self.addCleanup(t.cleanup)
        self.daten = Path(t.name) / "daten"
        self.ordner = Path(t.name) / "austausch"
        self.daten.mkdir()
        self.ordner.mkdir()
        (self.daten / "basis.json").write_text('{"drucker":{"bon":"anderer"}}')
        for name, wert in (("DATA", self.daten), ("WEB_OVERLAY", str(self.daten / "layout.json")), ("BASIS", str(self.daten / "basis.json"))):
            p = patch.object(tz, name, wert)
            p.start()
            self.addCleanup(p.stop)

    def auftrag(self, name=KENNUNG, **mehr):
        d = {"format": 1, "zeit": int(time.time()), "drucker": "Bon2", "breite": 80, "termine": [{"tag": "2027-01-14", "uhr": "10:05", "art": ""}],
             "hinweise": ["Bitte beachten: nüchtern kommen"], **mehr}
        (self.ordner / f"{name}.json").write_text(json.dumps(d), encoding="utf-8")

    def lauf(self, ergebnis=0):
        with patch.object(tz.subprocess, "run", return_value=subprocess.CompletedProcess([], ergebnis, b"")) as lp:
            au.lauf(self.ordner)
        return lp.call_args_list

    def stand(self, name=KENNUNG):
        return json.loads((self.ordner / f"{name}.ergebnis").read_text())["stand"]

    def test_gedruckt_im_layout(self):
        self.auftrag(termine=[{"tag": "2027-01-14", "uhr": "10:05", "art": ""}, {"tag": "2027-01-21", "uhr": "11:00", "art": "anruf"}])
        aufrufe = self.lauf()
        self.assertEqual(len(aufrufe), 1)
        self.assertEqual(aufrufe[0].args[0][:3], [tz.LP, "-d", "Bon2"])
        bon = aufrufe[0].kwargs["input"].decode("cp858", "replace")
        for text in ("14.01.2027", "10:05", "21.01.2027", "Wir rufen", "Bitte beachten: nüchtern"):
            self.assertIn(text, bon)
        self.assertNotIn(au.OHNE_NAME, bon)
        self.assertEqual(self.stand(), "gedruckt")
        self.assertEqual([p.name for p in self.ordner.iterdir()], [f"{KENNUNG}.ergebnis"])
        self.assertEqual(self.lauf(), [])

    def test_absage_mail_ohne_namen(self):
        liste = au.ticket({"format": 1, "zeit": int(time.time()), "drucker": "Bon2", "breite": 58, "termine": [{"tag": "2027-01-14", "uhr": "10:05", "art": ""}]})[0]
        self.assertEqual(tz.cancel_fill("{{termine}} {{patient}}", liste), "Do. 14.01.2027 10:05 (bitte Ihren Namen eintragen)")

    def test_drucker_lehnt_ab(self):
        self.auftrag()
        self.lauf(1)
        self.assertEqual(self.stand(), "fehler")

    def test_ungueltig(self):
        falsch = [{"format": 2}, {"zeit": int(time.time()) - 600}, {"drucker": "-x; ls"}, {"breite": 70}, {"termine": []}, {"termine": [{"tag": "2027-02-31", "uhr": "10:05", "art": ""}]},
                  {"termine": [{"tag": "2027-01-14", "uhr": "10:05", "art": "Befund"}]}, {"hinweise": "x"}, {"hinweise": ["a\x1bb"]}]
        for nr, mehr in enumerate(falsch):
            with self.subTest(mehr=mehr):
                self.auftrag(f"{nr:032x}", **mehr)
                self.assertEqual(self.lauf(), [])
                self.assertEqual(self.stand(f"{nr:032x}"), "fehler")
        (self.ordner / "fremd.json").write_text("{}")
        (self.ordner / f"{KENNUNG}.json").symlink_to(self.daten / "basis.json")
        self.assertEqual(self.lauf(), [])
        self.assertFalse((self.ordner / "fremd.json").exists() or (self.ordner / f"{KENNUNG}.json").is_symlink())
        self.assertTrue((self.daten / "basis.json").exists())
        self.assertNotIn("Befund", (self.daten / tz.LOG_FILE).read_text(encoding="utf-8"))

    def test_kalender_qr(self):
        (self.daten / "layout.json").unlink(missing_ok=True)
        self.auftrag()
        with patch.object(tz, "load_config", return_value={"calendar_qr": {"enabled": True, "summary": "Termin Arztpraxis"}}):
            bon = self.lauf()[0].kwargs["input"]
        self.assertIn(b"\x1bL", bon)


if __name__ == "__main__":
    unittest.main()
