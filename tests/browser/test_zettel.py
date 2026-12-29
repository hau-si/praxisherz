"""Terminzettel aus dem Kalender: ein Klick in der Tagesliste druckt alle Termine ab morgen, die Übersicht des Patienten ebenso; Doppelklick und zweiter Druck fragen nach.
Vorschau mit nachgestellter Homepage und nachgestelltem Modul Terminzettel (init-kalender-zettel.php). BILDER=<Ordner> legt Bilder ab.
Nur erfundene Daten; Dienstag, 12.01.2027, 09:40 Uhr."""
import contextlib
import json
import os
import subprocess
import sys
import threading
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from adressen import ohne_zufall  # noqa: E402

from tests.browser import test_kalender_online as online  # noqa: E402


@unittest.skipUnless(online.sync_playwright and online.shutil.which('php'), 'Playwright oder php fehlt')
class Zettel(unittest.TestCase):
    seite = online.KalenderOnline.seite

    def anlegen(self, env):
        r = subprocess.run(['php', 'scripts/modul-vorschau/init-kalender-zettel.php'], cwd=online.ROOT, env=env, capture_output=True, text=True)
        self.assertEqual((r.returncode, r.stderr), (0, ''), r.stdout[-800:])

    def setUp(self):
        online.KalenderOnline.setUp(self)
        self.auftraege, self.ende = [], threading.Event()
        faden = threading.Thread(target=self.drucken, daemon=True)
        faden.start()
        self.addCleanup(faden.join, 5)
        self.addCleanup(self.ende.set)
        with contextlib.closing(online.sqlite3.connect(Path(self.tmp) / 'patienten/patienten.sqlite')) as db:
            self.rid = db.execute("SELECT rid FROM patienten WHERE nummer = '4711'").fetchone()[0]

    def drucken(self):
        """Steht für den Druckdienst des Moduls Terminzettel."""
        ordner = Path(self.tmp) / 'zettel'
        while not self.ende.wait(0.02):
            for f in ordner.glob('*.json'):
                self.auftraege.append(json.loads(f.read_text(encoding='utf-8')))
                f.unlink()
                neu = f.with_suffix('.tmp')
                neu.write_text('{"stand":"gedruckt"}', encoding='utf-8')
                neu.rename(f.with_suffix('.ergebnis'))

    def bild(self, s, name):
        breit = s.evaluate('''[...document.querySelectorAll("main *")].filter(e => e.getBoundingClientRect().right > innerWidth + 1).map(e => e.outerHTML.slice(0, 160))''')
        self.assertTrue(s.evaluate('document.documentElement.scrollWidth <= innerWidth'), f'{name}: läuft über {breit[:4]}')
        if os.environ.get('BILDER'):
            s.wait_for_timeout(300)
            s.screenshot(path=f"{os.environ['BILDER']}/{name}.png")

    def test_tagesliste(self):
        expect = online.expect
        s = self.seite(390)
        zeile = s.locator('.kal-tag .kal-z', has_text='Mustermann').filter(has_text='11:20')
        knopf = zeile.get_by_role('button', name='Zettel mit allen kommenden Terminen drucken')
        for breite in (360, 390, 768, 1440):
            s.set_viewport_size({'width': breite, 'height': 900})
            expect(knopf).to_be_visible()
            k, z = knopf.bounding_box(), zeile.bounding_box()
            self.assertTrue(z['x'] <= k['x'] and k['x'] + k['width'] <= z['x'] + z['width'] + 1, f'{breite}: Knopf in der Zeile')
            zeile.scroll_into_view_if_needed()
            self.bild(s, f'kalender-zeile-{breite}')
        mit = s.locator('.kal-tag button[title="Zettel mit allen kommenden Terminen drucken"]').count()
        self.assertGreater(s.locator('.kal-tag .kal-z:not(.frei)').count(), mit, 'nur, wer ab morgen einen Termin hat')
        zeile.locator('summary[title="Mehr"]').click()
        expect(zeile.get_by_role('button', name='Zettel für diesen Termin drucken')).to_be_visible()
        self.bild(s, 'kalender-menue')
        zeile.locator('summary[title="Mehr"]').click()
        knopf.click()
        expect(s.get_by_text('Zettel wird gedruckt', exact=False).first).to_be_visible()
        self.assertEqual([t['tag'] for t in self.auftraege[0]['termine']], ['2027-01-13', '2027-01-14', '2027-01-14', '2027-01-28', '2027-02-11'], 'ab morgen, frühester zuerst')
        self.assertNotIn('Mustermann', json.dumps(self.auftraege))
        # der zweite fragt nach
        zeile.locator('button[title^="Zettel mit allen"]').click()
        expect(s.get_by_text('Noch einmal drucken?').first).to_be_visible()
        self.assertEqual(len(self.auftraege), 1)
        self.assertEqual(self.fehler, [])

    def test_uebersicht(self):
        expect = online.expect
        basis = self.url.removesuffix('/kalender')
        self.seite(1440).close()
        s = self.browser.new_page(viewport={'width': 1440, 'height': 1000}, locale='de-DE')
        s.set_default_timeout(15000)
        adressen = []
        s.on('request', lambda r: adressen.append(r.url))
        s.goto(f'{basis}/verwaltung/patienten?id={self.rid}&ansicht=uebersicht')
        alle = s.get_by_role('button', name='Alle Termine drucken')
        expect(alle).to_be_visible()
        for breite, name in ((1440, 'uebersicht-pc'), (390, 'uebersicht-handy'), (320, 'uebersicht-320')):
            s.set_viewport_size({'width': breite, 'height': 1000 if breite > 600 else 844})
            s.evaluate('scrollTo(0, 0)')
            if breite < 600:
                alle.evaluate('e => scrollTo(0, e.getBoundingClientRect().top - 420)')
            self.bild(s, name)
        s.set_viewport_size({'width': 1440, 'height': 1000})
        einzeln = s.locator('li.pu-mit button.ib')
        self.assertGreaterEqual(einzeln.count(), 5)       # je nachdem, welche Module schon geantwortet haben
        alle.click()
        expect(s.get_by_text('Zettel wird gedruckt', exact=False).first).to_be_visible()
        self.assertEqual(len(self.auftraege[0]['termine']), 5)
        self.bild(s, 'uebersicht-gedruckt')
        s.get_by_role('button', name='Alle Termine drucken').click()
        expect(s.get_by_text('Noch einmal drucken?').first).to_be_visible()
        self.assertEqual(len(self.auftraege), 1)
        self.assertEqual([a for a in map(ohne_zufall, adressen) if '4711' in a or 'Mustermann' in a], [])


if __name__ == '__main__':
    unittest.main()
