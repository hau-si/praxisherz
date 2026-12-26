"""Tägliche Prüfung der Fremdpakete (scripts/sicherheit-pruefen.py): Listen vollständig, Ausnahmen laufen ab, Datenbank ist nachgestellt (kein Netz)."""
import datetime
import importlib.util
import json
import re
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
spec = importlib.util.spec_from_file_location('sicherheit_pruefen', ROOT / 'scripts' / 'sicherheit-pruefen.py')
sp = importlib.util.module_from_spec(spec)
spec.loader.exec_module(sp)
HEUTE = datetime.date(2026, 12, 26)


class Bestand(unittest.TestCase):
    def test_alle_listen_dabei_ohne_fremdes_verzeichnis(self):
        listen = [str(p.relative_to(ROOT)) for p in sp.python_listen()]
        self.assertIn('core/lib/praxisherz/libretranslate/requirements.lock', listen)
        self.assertIn('modules/telefon/lib/kokoro/requirements-cpu.lock.txt', listen)
        self.assertGreaterEqual(len(listen), 4)
        self.assertFalse([x for x in listen if 'kienzlefon' in x])
        b = sp.bestand()
        self.assertGreater(len(b), 100)
        self.assertEqual(len([k for k in b if k[0] == 'npm']), 3)

    def test_ausgenommene_listen_werden_wirklich_nicht_benutzt(self):
        for liste in ('scripts/kokoro/requirements', 'telefonie-v1/requirements'):
            for p in (ROOT / 'modules' / 'telefon' / 'lib').rglob('*'):
                if p.is_file() and p.suffix in ('', '.py', '.sh'):
                    self.assertNotIn(liste, p.read_text(encoding='utf-8', errors='replace'), p)

    def test_keine_js_bibliothek_vergessen(self):
        """Wer eine Bibliothek eincheckt, trägt sie unter JS ein. anfrage.js enthält dieselbe wie pq.js (Test des Bündels in modules/homepage)."""
        gebuendelt = {'modules/homepage/wordpress/praxisherz-hinweise/anfrage.js'}
        mit = {str(p.relative_to(ROOT)) for p in ROOT.rglob('*.js') if '.git' not in p.parts
               and re.search(r'Bundled license|@license|node_modules/', p.read_text(encoding='utf-8', errors='replace'))}
        self.assertEqual(mit - gebuendelt, set(sp.JS))

    def test_zusatz_des_baus_und_extras(self):
        self.assertEqual(sp.python_pakete('torch==2.15.0+cpu \\\n    --hash=sha256:00\nA_b[x]==1.0 ; python_version > "3"\n# c==1\n'), [('torch', '2.15.0'), ('a_b', '1.0')])

    def test_leere_liste_ist_ein_fehler(self):
        with tempfile.TemporaryDirectory() as d:
            (Path(d) / 'requirements.txt').write_text('irgendwas\n')
            with self.assertRaises(SystemExit):
                sp.bestand(Path(d))


class Auswertung(unittest.TestCase):
    def holen(self, pfad, daten=None):
        if pfad == 'querybatch':
            return {'results': [{'vulns': [{'id': 'GHSA-1'}, {'id': 'GHSA-2'}]} if q['package']['name'] == 'x' else {} for q in daten['queries']]}
        return {'id': pfad[6:], 'aliases': ['CVE-1'] if pfad.endswith('-1') else [], **({'withdrawn': '2026'} if pfad.endswith('-2') else {})}

    def test_osv(self):
        f = sp.osv({('PyPI', 'x', '1'): ['a.lock'], ('PyPI', 'y', '1'): ['a.lock']}, self.holen)
        self.assertEqual([(x['id'], x['paket']) for x in f], [('GHSA-1', 'x')])       # zurückgezogene zählen nicht
        self.assertEqual(sp.offen(f, sp.ausnahmen([{'id': 'CVE-1', 'paket': 'x', 'grund': 'Dieser Teil wird nicht benutzt.', 'bis': '2027-01-31'}], HEUTE)), [])
        self.assertEqual(len(sp.offen(f, sp.ausnahmen([{'id': 'CVE-1', 'paket': 'y', 'grund': 'Dieser Teil wird nicht benutzt.', 'bis': '2027-01-31'}], HEUTE))), 1)
        self.assertIn('| x | 1 | GHSA-1 | a.lock |', sp.bericht(f, 0, 2))
        with self.assertRaises(SystemExit):
            sp.osv({('PyPI', 'x', '1'): []}, lambda *a: {'results': []})

    def test_ausnahmen_laufen_ab_und_haben_einen_grund(self):
        a = {'id': 'X', 'paket': 'x', 'grund': 'Dieser Teil wird nicht benutzt.', 'bis': '2026-12-25'}
        self.assertEqual(sp.ausnahmen([a], HEUTE), {})
        for schlecht in ({**a, 'grund': 'egal'}, {**a, 'bis': '2028-01-01'}, {'id': 'X'}):
            with self.assertRaises(SystemExit):
                sp.ausnahmen([schlecht], HEUTE)

    def test_echte_ausnahmen_gueltig(self):
        liste = json.loads(sp.AUSNAHMEN.read_text(encoding='utf-8'))
        sp.ausnahmen(liste, HEUTE)
        self.assertLessEqual({a['paket'] for a in liste}, {n for _, n, _ in sp.bestand()})

    def test_go_nur_erreichbare(self):
        text = json.dumps({'config': {}}, indent=2) + '\n' + json.dumps({'finding': {'osv': 'GO-1', 'trace': [{'module': 'm', 'version': 'v1', 'function': 'F'}]}}) \
            + json.dumps({'finding': {'osv': 'GO-2', 'trace': [{'module': 'm'}]}}) + '\n'
        self.assertEqual([f['id'] for f in sp.go_funde(text)], ['GO-1'])


if __name__ == '__main__':
    unittest.main()
