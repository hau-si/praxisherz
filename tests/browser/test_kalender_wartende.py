"""Kalender: Wartende über der Tagesliste, Zahlen je Woche, Aushang zum Anmelden.
Vorschau (scripts/modul-vorschau). BILDER=<Ordner> legt Bilder ab. Nur erfundene Daten; Dienstag, 12.01.2027, 10:02 Uhr."""
# ruff: noqa: E501  (PHP-Zeilen für die Vorschau)
import os
import pathlib
import subprocess
import sys
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from test_kalender import JETZT, ROOT
from test_kalender import Kalender as Basis

DATEN = r'''require "core/php/modul/Praxisherz.php"; require "modules/kalender/src/bootstrap.php";
use PraxisherzKalender\{Speicher, Terminarten, Termine, Zeit};
Speicher::$data = $argv[1] . "/kalender";
$k = new PraxisherzModul("kalender", ["PRAXISHERZ_BENUTZER" => "anna", "PRAXISHERZ_ROLLE" => "admin"], $argv[1] . "/verbindungen", $argv[1] . "/schluessel");
Terminarten::zeitenSpeichern($k, "akut", ["di" => "10-11", "mi" => "8-9"]);
Zeit::$jetzt = strtotime("2027-01-12 10:02");
foreach ([["Max", "Mustermann", "1970-04-01", 23, 0], ["Nora", "Beispiel", "1980-05-04", 9, 1]] as $i => [$v, $n, $g, $min, $selbst]) {
  $t = Termine::vergeben($k, ["terminart" => "akut", "beginn" => Zeit::punkt("2027-01-12", 610 + 5 * $i), "patient" => ["nummer" => "471$i", "vorname" => $v, "nachname" => $n, "geburtsdatum" => $g], "schon" => 1], "x")["id"];
  $jetzt = Zeit::$jetzt; Zeit::$jetzt -= 60 * $min; Termine::stand($k, $t, "da", "x"); Zeit::$jetzt = $jetzt;
  if ($selbst) Speicher::tun("UPDATE termine SET angemeldet = 1 WHERE id = ?", [$t]);
}
foreach ([["2026-12-14", 31, 9, 2], ["2026-12-21", 18, 6, 0], ["2027-01-04", 42, 15, 3]] as [$mo, $n, $h, $f]) foreach (["termine" => $n, "homepage" => $h, "telefon" => 4, "team" => $n - $h - 4, "nicht_erschienen" => $f, "abgesagt" => 2] as $was => $zahl)
  Speicher::tun("INSERT INTO wochen(montag, terminart, was, zahl) VALUES(?, ?, ?, ?)", [$mo, "akut", $was, $zahl]);
Speicher::setzen("anmeldung", "1"); Speicher::setzen("anmeldung_code", str_repeat("A", 22));
'''


class KalenderWartende(Basis):
    @classmethod
    def setUpClass(cls):
        super().setUpClass()
        cls.art = subprocess.run(['php', '-d', 'date.timezone=Europe/Berlin', '-r', DATEN, cls.tmp], cwd=ROOT, env=dict(os.environ, PRAXISHERZ_KALENDER_JETZT=JETZT),
            check=True, stdout=subprocess.PIPE, text=True).stdout

    def bild(self, s, name):
        if os.environ.get('BILDER'):
            s.screenshot(path=f'{os.environ["BILDER"]}/{name}.png', full_page=True)

    def test_wartende_zahlen(self):
        for breite in (1400, 390):
            s = self.seite(breite, 900)
            s.goto(self.url + '/')
            s.locator('#wartende', has_text='2 Patienten warten').wait_for()
            self.assertIn('selbst angemeldet', s.locator('#wartende').inner_text())
            self.bild(s, f'wartende-{breite}')
            s.goto(self.url + '/zahlen')
            s.locator('.kal-zahlen td', has_text='42').first.wait_for()
            self.bild(s, f'zahlen-{breite}')
            self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth'), breite)
            s.goto(self.url + '/einstellungen#online')
            self.bild(s, f'anmelden-einst-{breite}')
        self.assertEqual(self.fehler, [])


for n in dir(Basis):                        # nur die eigenen Tests, nicht noch einmal die geerbten
    if n.startswith('test_'):
        setattr(KalenderWartende, n, None)
del Basis

if __name__ == '__main__':
    unittest.main()
