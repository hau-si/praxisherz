"""Suche der Seitenleiste: Die Trefferlogik aus core.js findet mit dem Index aus View.php auch Einstellungen, die man mit eigenen Worten sucht
(Mehrzahl, Umlaute, Stichwörter), z. B. „sichtschutz“ oder „töne“."""
import json
import shutil
import subprocess
import unittest
from pathlib import Path

WURZEL = Path(__file__).resolve().parents[2]
# Suchtext → Adresse, die unter den ersten drei Einstellungen stehen muss
FAELLE = {
    'sichtschutz': '/verwaltung/sicherheit?bereich=karte',
    'praxislogo': '/verwaltung/praxis#logo',
    'briefkopf': '/verwaltung/praxis#logo',
    'töne': '/konto#hinweise',
    'toene': '/konto#hinweise',
    'ton aus': '/konto#hinweise',
    'Ton': '/konto#hinweise',
    'passwort ändern': '/konto#k-passwort',
    'rechner sperren': '/verwaltung/sicherheit?bereich=karte',
    'etiketten': '/verwaltung/drucker?bereich=zuordnung',
    'abmeldung': '/verwaltung/sicherheit?bereich=zugang',
    'lizenzschlüssel': '/verwaltung/lizenz',
    'passkeys': '/konto#k-passkeys',
    'antworttexte': '/verwaltung/texte',
    'textbausteine': '/verwaltung/texte',
    'signatur e-mail': '/verwaltung/texte#signatur',
}
PHP = r'''require "core/php/Symbole.php"; require "core/php/View.php";
$m = new ReflectionMethod(Praxisherz\Core\View::class, "suchIndex"); $m->setAccessible(true);
echo $m->invoke(null, ["admin" => true, "apps" => [], "appmeta" => []]);'''


@unittest.skipUnless(shutil.which('node') and shutil.which('php'), 'node oder php fehlt')
class Suche(unittest.TestCase):
    def test_einstellungen_mit_eigenen_worten(self):
        index = subprocess.run(['php', '-r', PHP], capture_output=True, text=True, check=True, cwd=WURZEL).stdout
        json.loads(index)
        js = (WURZEL / 'core/public/assets/core.js').read_text(encoding='utf-8')
        start = js.index('  function norm(t) {')
        ende = js.index('  function zeile(titel, ort, href)', start)
        node = js[start:ende] + 'var index = ' + index + ';\nvar out = {};\n' + json.dumps(list(FAELLE)) + \
            '.forEach(function (q) { out[q] = treffer(index.einstellungen, norm(q).split(/\\s+/).filter(Boolean), 10)' \
            '.map(function (e) { return e[1]; }); });\nconsole.log(JSON.stringify(out));'
        treffer = json.loads(subprocess.run(['node', '-e', node], capture_output=True, text=True, check=True).stdout)
        for q, ziel in FAELLE.items():
            self.assertIn(ziel, treffer[q][:3], f'„{q}“ findet {ziel} nicht vorn: {treffer[q]}')
        self.assertEqual(treffer['Ton'][0], '/konto#hinweise', 'Treffer im Titel stehen vor Treffern in den Stichwörtern')

    def test_ohne_adminrecht_nur_das_eigene_konto(self):
        php = PHP.replace('"admin" => true', '"admin" => false')
        index = json.loads(subprocess.run(['php', '-r', php], capture_output=True, text=True, check=True, cwd=WURZEL).stdout)
        ziele = [e[1] for e in index['einstellungen']]
        self.assertIn('/konto#hinweise', ziele)
        self.assertFalse([z for z in ziele if z.startswith('/verwaltung')], 'Einstellungen der Basis nur für Admins')


if __name__ == '__main__':
    unittest.main()
