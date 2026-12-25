"""Kalender: Regeln je Patient – Einstellung je Terminart, Hinweis beim Vergeben, „Bitte ansprechen“ und Online-Sperre nach dem Gespräch.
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
use PraxisherzKalender\{Regeln, Speicher, Terminarten, Termine, Zaehler};
Speicher::$data = $argv[1] . "/kalender";
$k = new PraxisherzModul("kalender", ["PRAXISHERZ_BENUTZER" => "anna", "PRAXISHERZ_ROLLE" => "admin"], $argv[1] . "/verbindungen", $argv[1] . "/schluessel");
Terminarten::zeitenSpeichern($k, "akut", ["di" => "10-11", "mi" => "8-9"]);
$v = Terminarten::speichern($k, "", ["name" => "Vorsorge", "dauer" => "20", "aktiv" => "1", "farbe" => "7", "symbol" => "labor"]);
Terminarten::zeitenSpeichern($k, $v, ["mo" => "8-10", "mi" => "8-10"]);
Zaehler::einschalten(); Regeln::schwellenSpeichern(["nicht" => "2", "kurz" => ""]);
$p = Speicher::schreiben(static fn() => Termine::person($k, ["nummer" => "4715", "vorname" => "Nora", "nachname" => "Beispiel", "geburtsdatum" => "1980-05-04"]));
foreach (["2026-11-03", "2026-12-08"] as $i => $t) Speicher::tun("INSERT INTO zaehler(person, tag, was, terminart, termin_kennung) VALUES(?, ?, ?, ?, ?)", [$p, $t, "nicht_erschienen", $v, "x$i"]);
echo $v;
'''


class KalenderRegeln(Basis):
    @classmethod
    def setUpClass(cls):
        super().setUpClass()
        cls.art = subprocess.run(['php', '-d', 'date.timezone=Europe/Berlin', '-r', DATEN, cls.tmp], cwd=ROOT, env=dict(os.environ, PRAXISHERZ_KALENDER_JETZT=JETZT),
            check=True, stdout=subprocess.PIPE, text=True).stdout

    def bild(self, s, name):
        if os.environ.get('BILDER'):
            s.screenshot(path=f'{os.environ["BILDER"]}/{name}.png', full_page=True)

    def test_regeln_hinweis_sperre(self):
        s = self.seite()
        s.goto(self.url + f'/einstellungen?art={self.art}&mehr=patienten#patienten')
        s.locator('#patienten').get_by_text('Nur für bekannte Patienten').click()
        s.locator('#patienten .vg-chip', has_text='Privat').click()
        s.locator('input[name=alter_von]').fill('60')
        self.bild(s, 'regeln-einst-1400')
        s.locator('#patienten').get_by_role('button', name='Speichern').click()
        s.locator('#patienten summary', has_text='ab 60 Jahren').wait_for()
        s.goto(self.url + f'/vergeben?art={self.art}')
        self.assertFalse(s.locator('[data-kal-regeln]').is_visible())
        self.waehlen(s, '[data-kal-patient]')
        s.locator('[data-kal-regeln]', has_text='Alter passt nicht').wait_for()
        self.bild(s, 'regeln-vergeben-1400')
        s.goto(self.url + '/')
        s.locator('.kal-sperren-auf summary').click()
        s.locator('.kal-sperren-auf textarea').fill('Zweimal ohne Absage nicht gekommen')
        s.locator('.kal-sperren-auf').get_by_text('Ich habe mit dem Patienten gesprochen').click()
        self.bild(s, 'regeln-tag-1400')
        h = self.seite(390, 844)
        h.goto(self.url + '/')
        h.locator('.kal-sperren-auf summary').click()
        self.bild(h, 'regeln-tag-390')
        self.assertLessEqual(h.evaluate('document.documentElement.scrollWidth'), 390)
        s.get_by_role('button', name='Sperre eintragen').click()
        s.get_by_text('Online-Sperre eingetragen').first.wait_for()
        self.assertEqual(s.locator('#ansprechen').count(), 0)
        s.goto(self.url + '/einstellungen#zaehler')
        s.locator('.kal-sperrliste', has_text='Nora Beispiel').wait_for()
        self.bild(s, 'regeln-sperren-1400')
        self.assertEqual(self.fehler, [])


for n in dir(Basis):                        # nur die eigenen Tests, nicht noch einmal die geerbten
    if n.startswith('test_'):
        setattr(KalenderRegeln, n, None)
del Basis

if __name__ == '__main__':
    unittest.main()
