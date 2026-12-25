"""Kalender: Patient auf die Warteliste setzen, freie Zeit anbieten, zurücknehmen und zusagen.
Vorschau (scripts/modul-vorschau). BILDER=<Ordner> legt Bilder ab. Nur erfundene Daten; Dienstag, 12.01.2027, 10:02 Uhr."""
# ruff: noqa: E501  (PHP-Zeilen für die Vorschau)
import os
import pathlib
import subprocess
import sys
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from test_kalender import JETZT, Kalender as Basis, ROOT  # noqa: E402

DATEN = r'''require "core/php/modul/Praxisherz.php"; require "modules/kalender/src/bootstrap.php";
use PraxisherzKalender\{Speicher, Terminarten, Warteliste};
Speicher::$data = $argv[1] . "/kalender";
$k = new PraxisherzModul("kalender", ["PRAXISHERZ_BENUTZER" => "anna", "PRAXISHERZ_ROLLE" => "admin"], $argv[1] . "/verbindungen", $argv[1] . "/schluessel");
Terminarten::zeitenSpeichern($k, "akut", ["mo" => "10-11", "di" => "10-11", "mi" => "8-9", "do" => "10-11", "fr" => "10-11"]);
Warteliste::einstellen("vorschlagen", "60");
foreach ([["Nora", "Beispiel", "Hat vormittags frei"], ["Paul", "Probe", ""]] as [$v, $n, $x]) Warteliste::vormerken($k, ["terminart" => "akut", "patient" => ["vorname" => $v, "nachname" => $n, "geburtsdatum" => "1980-05-04"], "handy" => $v === "Paul" ? "" : "0171 2345679", "warte_tage" => $v === "Paul" ? ["6"] : ["4"], "warte_notiz" => $x], "Anna");
'''


class KalenderWarteliste(Basis):
    @classmethod
    def setUpClass(cls):
        super().setUpClass()
        subprocess.run(['php', '-d', 'date.timezone=Europe/Berlin', '-r', DATEN, cls.tmp], cwd=ROOT, env=dict(os.environ, PRAXISHERZ_KALENDER_JETZT=JETZT), check=True)

    def bild(self, s, name):
        if os.environ.get('BILDER'):
            s.screenshot(path=f'{os.environ["BILDER"]}/{name}.png', full_page=True)

    def test_vormerken_anbieten_zusagen(self):
        s = self.seite()
        s.goto(self.url + '/vergeben')
        s.locator('.kal-warte-neu > summary').click()
        self.waehlen(s, '[data-kal-patient]')
        s.locator('.kal-warte-neu .vg-chip', has_text='Do').click()
        self.bild(s, 'warte-neu-1400')
        s.get_by_role('button', name='Vormerken').click()
        s.wait_for_url('**/warteliste*')
        self.assertEqual(s.locator('.kal-warte li').count(), 3)
        self.bild(s, 'warte-1400')
        nora = s.locator('.kal-warte li', has_text='Nora')
        nora.get_by_role('button', name='anbieten').first.click()
        s.locator('.kal-warte li', has_text='Nimmt an').wait_for()
        self.assertIn('Rückgängig', s.locator('main').inner_text())
        self.bild(s, 'warte-angebot-1400')
        h = self.seite(390, 844)
        h.goto(self.url + '/warteliste')
        self.bild(h, 'warte-390')
        self.assertLessEqual(h.evaluate('document.documentElement.scrollWidth'), 390)
        h.goto(self.url + '/vergeben')
        h.locator('.kal-warte-neu > summary').click()
        self.bild(h, 'warte-neu-390')
        self.assertLessEqual(h.evaluate('document.documentElement.scrollWidth'), 390)
        s.get_by_role('button', name='Nimmt an').click()
        s.locator('.kal-z.wahl', has_text='Nora').wait_for()
        s.goto(self.url + '/einstellungen#warteliste')
        s.locator('form#warteliste').wait_for()
        self.bild(s, 'warte-einst-1400')
        self.assertEqual(self.fehler, [])


for n in dir(Basis):                        # nur die eigenen Tests, nicht noch einmal die geerbten
    if n.startswith('test_'):
        setattr(KalenderWarteliste, n, None)
del Basis

if __name__ == '__main__':
    unittest.main()
