"""Symbole in den Einstellungen (docs/MODUL-GESTALTUNG.md): jeder Bereich in [data-einst] hat eines, gleiches Thema = gleiches Symbol."""
import re
import unittest
from pathlib import Path

WURZEL = Path(__file__).resolve().parents[2]
# Module, deren Bereiche ihr Symbol noch über die Überschrift bekommen (Angabe data-symbol folgt mit der Etappe „Arbeitsmodule“).
OHNE_ANGABE: set[str] = set()
# Einzelne neue Bereiche dieser Module mit Angabe stehen trotzdem schon in BEREICHE.
# Dateien mit den Bereichen und ihre Kennungen; neuer Bereich ⇒ hier ergänzen.
BEREICHE = {
    'auswertung': ['paket', 'zuschlaege', 'hzvpauschalen', 'betraege', 'hinweise', 'uebersicht', 'personen', 'gruppen', 'aufbewahrung'],
    'dokumente': ['eingaenge', 'post', 'aufbereitung', 'ki', 'benennung', 'emails', 'mail-regeln', 'regeln', 'rechnungen', 'vidierknoepfe', 'ablauf', 'vertretung', 't2med',
                  'fax', 'faxdrucker', 'antworten',
                  'patientenpost', 'aufbewahrung', 'auswertung'],
    'doku': ['ki', 'anweisung', 'woerter', 'danach', 'akte', 'von-selbst', 'bestaetigungen', 'aufbewahrung'],
    'fragebogen': ['briefkasten', 'tablets', 'schutz', 'feste', 'eintraege', 'einwilligung', 'scores', 'aufbewahrung', 'stiftdaten'],
    'kalender': ['zeiten', 'online', 'telefonmenue', 'erinnerung', 'anlaesse', 'woerter', 'gesperrt', 'personen', 'zaehler', 'aufbewahrung'],
    'homepage': ['verbindung', 'wordpress', 'anfrage', 'akuttermin', 'stellen', 'bewertung', 'google'],
    'personal': ['zeit', 'zeitmodelle', 'urlaub', 'dienstplan', 'tarif', 'rechner', 'arten', 'checklisten', 'erinnerungen', 'aufbewahrung', 'verbandbuch'],
    'signatur': ['pads', 'pad', 'einwilligungen', 'stiftdaten', 'drucken', 'ohne-akte'],
    'sono': ['geraete', 'messwerte', 'bilder', 'pdf', 'tirads', 'recall', 'akte', 'uebernahme', 'zustand', 'aufbewahrung'],
    'qm': ['kuehlschraenke', 'empfang', 'messgeraet', 'dateien', 'aufbewahrung'],
    'telefon': [],   # Leiste vom Server, eigener Test (test_telefon_leiste)
    'tasks': ['aufgaben', 'zeitfenster', 'arbeitsplaetze', 'funktionen', 'wochenplan', 'benachrichtigung'],
}
# Überschriften der Module ohne Angabe: So müssen sie aus der Tabelle kommen.
FAELLE = {
    'Bezahlen': 'karte', 'Rechnungsversand': 'senden', 'Unterschriftenpads': 'pad', 'Pad-Software von signotec': 'import',
    'Einwilligungen': 'unterschrift', 'Drucken': 'drucken', 'Ablage in T2med': 'herz', 'Briefkasten': 'link',
    'Tablets': 'pad', 'Schutz und Gültigkeit': 'schloss', 'Kürzel in T2med': 'herz', 'Einwilligung': 'unterschrift', 'Scores': 'statistik',
    'Sonogeräte': 'geraet', 'Messwerte': 'tabelle', 'Bilder und Netzwerkordner': 'bild', 'Befund-PDF': 'pdf', 'Eintrag in T2med': 'herz',
    'Bilder übernehmen': 'import', 'Kontrolle vormerken': 'glocke', 'Zustand': 'verlauf', 'Aufbewahrung': 'archiv', 'Vidieren und Dringendes': 'arzt',
    'Stiftdaten im PDF': 'schluessel', 'Strichverlauf der Unterschrift': 'schluessel', 'Eigene Rechnungen': 'beleg', 'Rechnungen aus T2med': 'rechnung',
}


def tabelle_js():
    js = (WURZEL / 'core/public/assets/core.js').read_text(encoding='utf-8')
    block = re.search(r'var EINST_SYMBOLE = \[\n(.*?)\n  \];', js, re.S).group(1)
    return [(name, re.findall(r"'([^']*)'", worte)) for name, worte in re.findall(r"\['([a-z0-9-]+)', \[(.*?)\]\]", block)]


def tabelle_doku():
    md = (WURZEL / 'docs/MODUL-GESTALTUNG.md').read_text(encoding='utf-8')
    block = md.split('### Symbole in den Einstellungen', 1)[1].split('\n### ', 1)[0]
    return [(name, re.findall(r'`([^`]*)`', worte)) for name, worte in re.findall(r'^\| [^|`]+ \| `([a-z0-9-]+)` \| (.*) \|$', block, re.M)]


def symbol_zu(titel, tabelle):
    """Wie symbolZu in core.js."""
    text = ' ' + re.sub(r'[^a-zäöüß0-9]+', ' ', titel.lower()).strip() + ' '
    for name, worte in tabelle:
        if any((' ' + w[1:] if w.startswith('^') else w) in text for w in worte):
            return name
    return 'einstellungen'


class EinstSymbole(unittest.TestCase):
    def setUp(self):
        self.tabelle = tabelle_js()
        php = (WURZEL / 'core/php/Symbole.php').read_text(encoding='utf-8')
        self.bekannt = set(re.findall(r"^        '([a-z0-9-]+)' => '<", php, re.M))

    def test_tabelle(self):
        self.assertGreater(len(self.tabelle), 30)
        self.assertEqual(self.tabelle, tabelle_doku(), 'EINST_SYMBOLE (core.js) und die Tabelle in docs/MODUL-GESTALTUNG.md sind verschieden')
        namen = [n for n, _ in self.tabelle]
        self.assertEqual(len(namen), len(set(namen)), 'Ein Symbol steht für zwei Themen')
        self.assertEqual(sorted(set(namen) - self.bekannt), [], 'Symbol fehlt in core/php/Symbole.php')

    def test_module(self):
        for ordner in sorted((WURZEL / 'modules').iterdir()):
            quellen = [p.read_text(encoding='utf-8') for p in sorted(ordner.glob('src/*.php'))]
            if not any('data-einst' in q for q in quellen) or ordner.name in OHNE_ANGABE - set(BEREICHE):
                continue
            text = '\n'.join(quellen)
            self.assertIn(ordner.name, BEREICHE, 'Modul mit Einstellungen fehlt in BEREICHE')
            for kennung in BEREICHE[ordner.name]:
                with self.subTest(modul=ordner.name, bereich=kennung):
                    tags = re.findall(rf'<(?:details class="fold[^"]*"|section class="card[^"]*") id="{kennung}"[^>]*?(?=[>\'])', text)
                    self.assertTrue(tags, 'Bereich nicht gefunden')
                    self.assertTrue(all('data-symbol="' in t for t in tags), 'data-symbol fehlt')

    def test_kasse(self):
        # Die Kasse baut ihre Bereiche im Browser (settings.js, GROUPS); der Überblick steht in settings.php.
        js = (WURZEL / 'modules/kasse/public/assets/settings.js').read_text(encoding='utf-8')
        block = js.split('const GROUPS = [', 1)[1].split('\n];', 1)[0]
        bereiche = re.findall(r"\{id: '([a-z0-9]+)', label: '([^']+)', symbol: '([a-z0-9-]+)'", block)
        self.assertEqual(len(bereiche), block.count('{id: '), 'Bereich der Kasse ohne Symbol')
        self.assertIn("'data-symbol': group.symbol", js)
        self.assertIn('id="s-checklist" data-symbol="checkliste"', (WURZEL / 'modules/kasse/seiten/settings.php').read_text(encoding='utf-8'))
        self.assertEqual(len({name for _, _, name in bereiche}), len(bereiche), 'Zwei Bereiche der Kasse mit demselben Symbol')
        for kennung, titel, name in bereiche:
            with self.subTest(bereich=kennung):
                self.assertIn(name, self.bekannt)
                self.assertEqual(name, symbol_zu(titel, self.tabelle))
        # Jeder Abschnitt der Einstellungen ist einem Bereich zugeordnet (sonst wäre er unsichtbar)
        php = (WURZEL / 'modules/kasse/src/Settings.php').read_text(encoding='utf-8')
        for abschnitt in re.findall(r"^        '([a-z_]+)' => \['label'", php, re.M):
            self.assertIn(f"'s-{abschnitt}'", block, f'Abschnitt {abschnitt} steht in keinem Bereich')

    def test_telefon_leiste(self):
        # Das Telefon baut die Leiste auf dem Server (Ansicht::BEREICHE): gleiche Symbole wie die Tabelle, wo sie das Thema kennt.
        text = (WURZEL / 'modules/telefon/src/Ansicht.php').read_text(encoding='utf-8')
        block = text.split('public const BEREICHE = [', 1)[1].split('\n    ];', 1)[0]
        punkte = re.findall(r"\['([a-z]+)', '([^']+)', '([a-z-]+)', \[\[", block)
        self.assertEqual(len(punkte), 8)
        symbole = [s for _, _, s in punkte]
        self.assertEqual(len(symbole), len(set(symbole)), 'Ein Symbol steht für zwei Bereiche')
        for kennung, titel, symbol in punkte:
            with self.subTest(bereich=kennung):
                self.assertIn(symbol, self.bekannt)
                if kennung in {'telefone', 'akte'}:
                    self.assertEqual(symbol, symbol_zu(titel, self.tabelle))

    def test_bekannt_und_ohne_widerspruch(self):
        muster = re.compile(r'<(?:details|section) class="[^"]*"(?: id="[^"]*")? data-symbol="([^"]*)"(.{0,260})', re.S)
        zahl = 0
        for datei in sorted(WURZEL.glob('modules/*/src/*.php')):
            for name, rest in muster.findall(datei.read_text(encoding='utf-8')):
                titel = re.search(r"(?:<h2>|<strong>|<summary>)([^<']+)", rest)
                with self.subTest(datei=datei.name, symbol=name):
                    self.assertIn(name, self.bekannt, 'Symbol gibt es nicht')
                    self.assertIsNotNone(titel, 'Überschrift nicht gefunden')
                    self.assertEqual(name, symbol_zu(titel.group(1), self.tabelle), f'„{titel.group(1)}“ hat ein anderes Symbol als sein Thema')
                    zahl += 1
        self.assertGreaterEqual(zahl, 30)

    def test_nach_ueberschrift(self):
        for titel, name in FAELLE.items():
            with self.subTest(titel=titel):
                self.assertEqual(symbol_zu(titel, self.tabelle), name)


if __name__ == '__main__':
    unittest.main()
