"""scripts/hilfe-seite.py: WordPress-Blöcke und Textfassung aus core/hilfe/*.md."""
import importlib.util
import pathlib
import re
import subprocess
import sys
import tempfile
import unittest

WURZEL = pathlib.Path(__file__).resolve().parents[2]


class HilfeSeite(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.ordner = tempfile.TemporaryDirectory()
        cls.addClassCleanup(cls.ordner.cleanup)
        cls.ziel = pathlib.Path(cls.ordner.name)
        subprocess.run([sys.executable, str(WURZEL / 'scripts/hilfe-seite.py'), str(cls.ziel), '--bilder', 'https://www.example.org/b/'], check=True, capture_output=True)
        cls.html = (cls.ziel / 'installation.html').read_text(encoding='utf-8')
        cls.text = (cls.ziel / 'installation.txt').read_text(encoding='utf-8')

    def test_kein_doppelpunkt_nach_fragezeichen(self):
        for f in list(self.ziel.glob('*.html')) + list(self.ziel.glob('*.txt')):
            self.assertNotRegex(re.sub(r'<[^>]*>', '', f.read_text(encoding='utf-8')), r'\?:', f.name)
        self.assertIn('<strong>Klappt es nicht?</strong>', self.html)

    def test_bloecke_sind_geschlossen(self):
        offen = []
        for zu, name, _ in re.findall(r'<!-- (/?)wp:([a-z-]+)( \{[^>]*\})? -->', self.html):
            if zu:
                self.assertEqual(offen.pop(), name)
            else:
                offen.append(name)
        self.assertEqual(offen, [])
        self.assertEqual(self.html.count('<!--'), len(re.findall(r'<!-- /?wp:[a-z-]+( \{[^>]*\})? -->', self.html)))

    def test_links_und_bilder(self):
        alle = set()
        for datei in sorted(self.ziel.glob('*.html')):
            seite = datei.read_text(encoding='utf-8')
            ids = set(re.findall(r' id="([^"]+)"', seite))
            for ziel in re.findall(r'href="([^"]+)"', seite):
                self.assertTrue(ziel.startswith('https://') or ziel[1:] in ids, f'{datei.name}: {ziel}')    # nie Seiten des Praxisservers
            bilder = re.findall(r'src="https://www\.example\.org/b/([^"]+)"', seite)
            self.assertEqual(len(re.findall('<img ', seite)), len(bilder), datei.name)
            alle.update(bilder)
        self.assertEqual(alle, {b.name for b in (self.ziel / 'bilder').iterdir()})

    def test_text_ohne_auszeichnung(self):
        self.assertIn('Schritt A1: Datei herunterladen', self.text)
        self.assertIn('Das sehen Sie danach: ', self.text)
        for rest in ('[[', ']]', '**', '`', '](', ':::', '{#', '<'):
            self.assertNotIn(rest, self.text)

    def test_beide_fassungen_haben_alle_schritte(self):
        schritte = re.findall(r'^Schritt (\w+): (.+)$', self.text, re.M)
        self.assertGreater(len(schritte), 30)
        self.assertEqual(len(schritte), len(re.findall(r'<h3[^>]*>Schritt \w+: ', self.html)))

    def test_verweise_zwischen_hilfeseiten(self):
        spec = importlib.util.spec_from_file_location('hilfe_seite', WURZEL / 'scripts/hilfe-seite.py')
        m = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(m)
        teile = [['link', 'Drucker', '/hilfe/drucker#zuordnen'], ['link', 'PCs', '/hilfe/arbeitsplatz#paket'], ['link', 'Server', '/verwaltung/server']]
        self.assertEqual(m.Wordpress({}, 'b').inline(teile), '<strong>Drucker</strong><strong>PCs</strong><strong>Server</strong>')
        self.assertEqual(m.Wordpress({}, 'b', '/hilfe/').inline(teile), '<a href="/hilfe/drucker/#zuordnen">Drucker</a><strong>PCs</strong><strong>Server</strong>')


if __name__ == '__main__':
    unittest.main()
