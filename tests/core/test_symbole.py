"""Einheitliche Symbole (Wunsch des Nutzers, 02.12.2026): eine Tabelle in der Basis, keine eigenen Zeichnungen und keine Emoji in den Modulen.

Die Prüfung hält den Stand fest, damit er nicht wieder auseinanderläuft. Ausnahmen stehen mit Grund in AUSNAHMEN.
"""
import re
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
MODULE = sorted(p.name for p in (ROOT / 'modules').iterdir() if (p / 'module.toml').is_file() and p.name != 'beispiel')
# Emoji und Zeichen, die als Symbol missbraucht wurden (sehen je Gerät anders aus). Pfeile, Haken und Kreuz in Texten bleiben erlaubt.
EMOJI = re.compile('[\U0001F000-\U0001FAFF☀-⛿✉❤⚙★☆☎⟲]')
ZEICHNUNG = re.compile(r'<(?:path|rect|circle|ellipse|polyline|line) ')
STRICH = re.compile(r'stroke-width="([0-9.]+)"')
# Datei (relativ) → Grund. Nur Dateien, die keine Bediensymbole zeichnen.
AUSNAHMEN = {
    'modules/auswertung/src/Diagramm.php': 'Diagramm über acht Quartale und kleiner Verlauf, kein Bediensymbol',
    'modules/auswertung/src/Balken.php': 'Balken neben den Zahlen (Diagramm), kein Bediensymbol',
    'modules/homepage/src/Mitteilungen.php': 'Symbole der Mitteilungen müssen mit dem WordPress-Plugin übereinstimmen (eigener Test)',
    'modules/kasse/src/InvoiceReceipt.php': 'Beleg-Layout (Logo, Linien), kein Bediensymbol',
    'modules/kasse/src/SettingsPage.php': 'Probedruck als SVG-Seite',
    'modules/kasse/src/SumUpClient.php': 'Platzhalterbild im Testmodus',
    'modules/kasse/src/Qr.php': 'QR-Code', 'modules/tasks/src/Qr.php': 'QR-Code', 'modules/fragebogen/src/Qr.php': 'QR-Code',
    'modules/dokumente/src/Qr.php': 'QR-Code', 'modules/kalender/src/Qr.php': 'QR-Code',
    'modules/kasse/seiten/index.php': 'Logo im Kopf der eingebetteten Ansicht und Herz der T2med-Verbindung',
    'modules/kasse/seiten/start.php': 'Patientenkarte (Bauteil der Basis mit Herz bzw. Dokument)',
    'modules/signatur/src/Ansicht.php': 'Patientenkarte (Bauteil der Basis mit Herz bzw. Person)',
    'modules/fragebogen/src/BewertungAnsicht.php': 'Diagramme der Auswertung (Verlauf, Verteilung), kein Bediensymbol',
    'modules/personal/src/DienstAnsicht.php': 'Balken des Dienstplans auf der Zeitleiste (Diagramm), kein Bediensymbol',
    'modules/qm/src/BefragungAnsicht.php': 'Balken der Patientenbefragung mit Zielstrich (Diagramm), kein Bediensymbol',
    'modules/qm/src/KuehlAnsicht.php': 'Temperaturverlauf und Tagesbalken der Kühlschränke (Diagramme), kein Bediensymbol',
    'modules/dokumente/src/Stellen.php': 'Markierung der Fundstellen über dem Seitenbild (Rechtecke), kein Bediensymbol',
    'modules/telefon/src/Welle.php': 'Lautstärkekurve der Tonaufnahmen (Diagramm), kein Bediensymbol',
    'modules/qm/src/Docx.php': 'Zuordnung von Word-Sonderzeichen beim Import',
}


def quelltexte(modul: str):
    basis = ROOT / 'modules' / modul
    for ordner in ('src', 'seiten', 'public'):
        for f in sorted((basis / ordner).rglob('*')) if (basis / ordner).is_dir() else []:
            if f.is_file() and f.suffix in ('.php', '.js') and 'goae-verzeichnis' not in f.name and 'kienzlefon' not in f.parts:
                yield f


class Symbole(unittest.TestCase):
    def php(self, code: str) -> str:
        return subprocess.run(['php', '-r', f'require "{ROOT}/core/php/bootstrap.php"; {code}'], capture_output=True, text=True, check=True).stdout

    def test_sammlung_fuer_skripte_ist_aktuell(self):
        self.assertEqual((ROOT / 'core/public/assets/symbole.svg').read_text(), self.php('echo Praxisherz\\Core\\Symbole::sammlung();'),
                         'core/public/assets/symbole.svg neu erzeugen (Befehl in docs/MODUL-GESTALTUNG.md, Abschnitt Symbole)')

    def test_tabelle_ist_vollstaendig_und_sauber(self):
        text = (ROOT / 'core/php/Symbole.php').read_text()
        namen = re.findall(r"^        '([a-z0-9-]+)' => '<", text, re.M)
        self.assertGreater(len(namen), 60)
        self.assertEqual(len(namen), len(set(namen)), 'Symbolnamen doppelt')
        gruppen = self.php('echo implode(",", array_merge(...array_values(Praxisherz\\Core\\Symbole::GRUPPEN)));').split(',')
        self.assertEqual(sorted(gruppen), sorted(namen), 'jedes Symbol steht in genau einer Gruppe')
        self.assertNotIn('stroke-width', text.split('public static function svg')[0], 'Strichstärke kommt nur vom umgebenden <svg> (2)')
        self.assertIn('class="tag t2med"', self.php('echo Praxisherz\\Core\\Symbole::t2medMarke();'))

    def test_module_zeichnen_nichts_selbst(self):
        for modul in MODULE:
            for f in quelltexte(modul):
                rel = str(f.relative_to(ROOT))
                if rel in AUSNAHMEN:
                    continue
                text = f.read_text(errors='replace')
                with self.subTest(datei=rel):
                    self.assertIsNone(ZEICHNUNG.search(text), 'eigene Zeichnung – bitte PraxisherzModul::symbol(…) bzw. Praxisherz.symbol(…) nutzen (core/php/Symbole.php)')
                    self.assertEqual([s for s in STRICH.findall(text) if s != '2'], [], 'Strichstärke einheitlich 2')

    def test_keine_emoji_als_symbol(self):
        for modul in MODULE:
            for f in quelltexte(modul):
                rel = str(f.relative_to(ROOT))
                if rel == 'modules/qm/src/Docx.php':
                    continue
                with self.subTest(datei=rel):
                    self.assertEqual(sorted(set(EMOJI.findall(f.read_text(errors='replace')))), [], 'Zeichen statt gezeichnetem Symbol')

    def test_keine_browser_dialoge(self):
        # Rückfragen stellt core.js an Ort und Stelle (data-loeschen, data-frage), Meldungen Praxisherz.meldung().
        # Kasse: Geld-Rückfragen als Aufklappfeld (rueckfrage.js, window.ksRueckfrage).
        dialog = re.compile(r'(?<![A-Za-z_.>$])(?:window\.)?(?:confirm|alert|prompt)\(')
        for modul in MODULE:
            for f in quelltexte(modul):
                if f.suffix != '.js':
                    continue
                with self.subTest(datei=str(f.relative_to(ROOT))):
                    self.assertIsNone(dialog.search(f.read_text(errors='replace')), 'Browser-Dialog – bitte data-frage/data-loeschen bzw. Praxisherz.meldung() nutzen')

    def test_module_melden_schnittstelle_3_wenn_sie_symbole_nutzen(self):
        for modul in MODULE:
            nutzt = any('PraxisherzModul::symbol' in f.read_text(errors='replace') or 'PraxisherzModul::t2medMarke' in f.read_text(errors='replace') for f in quelltexte(modul))
            api = re.search(r'^core_api = "(\d+)"', (ROOT / 'modules' / modul / 'module.toml').read_text(), re.M).group(1)
            with self.subTest(modul=modul):
                if nutzt:
                    self.assertGreaterEqual(int(api), 3, 'PraxisherzModul::symbol gibt es erst mit core_api = "3"')


if __name__ == '__main__':
    unittest.main()
