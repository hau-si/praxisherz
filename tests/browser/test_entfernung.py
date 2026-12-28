"""Luftlinie und Wegegeldzone im echten Browser mit erfundenen Daten: Einschalten, die Zeile füllt sich
ohne Klick nach, Handeintrag im Verzeichnis, am Handy am Hausbesuch.
Die Adresssuche ist nachgestellt (tests/php/entfernung-dienst.py). Mit PH_BILDER=<Ordner> werden Bilder geschrieben.
Aufruf: python3 -B -m unittest -v tests/browser/test_entfernung.py"""
import contextlib
import json
import os
import pathlib
import shutil
import sqlite3
import subprocess
import tempfile
import unittest

from tests.browser.test_hausbesuche import BROWSER, ROOT, SEITE, starten, sync_playwright

VERZEICHNIS = '/verwaltung/patienten'
EINST = SEITE + '?ansicht=einstellungen'


def haus(strasse, nummer, ort, breite, laenge):
    return [{'properties': {'countrycode': 'DE', 'type': 'house', 'street': strasse, 'housenumber': nummer, 'postcode': ort[:5], 'city': ort[6:],
                            'osm_key': 'building'}, 'geometry': {'coordinates': [laenge, breite]}}]


ANTWORTEN = {'Praxisweg 2, 12345 Musterstadt': haus('Praxisweg', '2', '12345 Musterstadt', 48.0, 11.5),
             'Hauptstr. 5a, 12345 Musterstadt': haus('Hauptstraße', '5a', '12345 Musterstadt', 48.0306, 11.5),
             'Dorfplatz 2, 12399 Beispielhausen': haus('Dorfplatz', '2', '12399 Beispielhausen', 48.061, 11.5),
             'Parkweg 1, 12345 Musterstadt': haus('Parkweg', '1', '12345 Musterstadt', 48.01, 11.5)}


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Entfernung(unittest.TestCase):
    def setUp(self):
        self.ordner = tempfile.mkdtemp(prefix='ph-entfernung-')
        self.addCleanup(shutil.rmtree, self.ordner, ignore_errors=True)
        env = dict(os.environ, HB_DATEN=self.ordner, HB_ENTFERNUNG='1', PHP_CLI_SERVER_WORKERS='3')
        self.rid = json.loads(subprocess.run(['php', 'tests/browser/hausbesuche-vorschau.php', 'init'], cwd=ROOT, env=env, check=True,
                                             capture_output=True, text=True).stdout)
        pathlib.Path(self.ordner, 'antworten.json').write_text(json.dumps(ANTWORTEN), encoding='utf-8')
        self.server, self.url = starten('tests/browser/hausbesuche-vorschau.php', env)
        self.addCleanup(self.aus)
        pw = sync_playwright().start()
        self.addCleanup(pw.stop)
        try:
            self.browser = pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox'], **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:  # kein Browser installiert
            raise unittest.SkipTest(f'Kein Browser: {e}') from None
        self.addCleanup(self.browser.close)

    def aus(self):
        os.killpg(self.server.pid, 15)
        self.server.wait(timeout=10)

    def dienst(self):
        subprocess.run(['python3', '-IB', 'tests/php/entfernung-dienst.py', self.ordner,
                        f'{self.ordner}/antworten.json', f'{self.ordner}/log'], cwd=ROOT, check=True, capture_output=True)

    def seite(self, pfad, breite=1440, admin=False):
        handy = breite < 760
        kontext = self.browser.new_context(viewport={'width': breite, 'height': 900}, locale='de-DE', has_touch=handy, is_mobile=handy)
        if admin:
            kontext.add_cookies([{'name': 'als', 'value': 'admin', 'url': self.url}])
        s = kontext.new_page()
        s.set_default_timeout(15000)
        self.fehler = []
        s.on('pageerror', lambda e: self.fehler.append(str(e)))
        s.goto(self.url + pfad)
        return s

    def bild(self, s, name, ziel=None):
        self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0, f'{name}: Seite breiter als der Bildschirm')
        if os.environ.get('PH_BILDER'):
            if ziel:
                s.locator(ziel).first.scroll_into_view_if_needed()
            s.screenshot(path=f"{os.environ['PH_BILDER']}/{name}.png", full_page=not ziel)

    def test_ablauf(self):
        # Einschalten: Lage der Praxis wird gesucht und erscheint von selbst
        s = self.seite(EINST, admin=True)
        s.get_by_label('Entfernung über Online-Dienst berechnen').check()
        s.locator('#entfernung button.primary').click()
        s.locator('#entfernung', has_text='Wird gesucht').wait_for()
        self.dienst()
        s.locator('#entfernung .tag.ok', has_text='gefunden').wait_for()
        self.bild(s, 'einstellung-1440')
        s.context.close()
        # Verzeichnis: ohne Klick; die Zeile füllt sich nach, ungespeicherte Eingaben bleiben
        s = self.seite(f"{VERZEICHNIS}?id={self.rid['max']}")
        s.locator('#ent', has_text='wird berechnet').wait_for()
        self.bild(s, 'stammdaten-wartet-1440', '.vz-heim')
        s.fill('[name=notiz]', 'noch nicht gespeichert')
        self.dienst()
        s.locator('#ent', has_text='3,4 km Luftlinie · KVB Zone Z2').wait_for()
        self.assertEqual(s.input_value('[name=notiz]'), 'noch nicht gespeichert')
        s.fill('[name=notiz]', '')
        self.bild(s, 'stammdaten-1440')
        # Von Hand: eigenes Formular, geht vor; ohne Neuladen, Ungespeichertes bleibt auch dabei stehen
        s.fill('[name=notiz]', 'noch nicht gespeichert')
        s.locator('#ent summary').click()
        s.get_by_label('Luftlinie in km').fill('1,9')
        self.bild(s, 'stammdaten-von-hand-1440', '.vz-heim')
        s.get_by_label('oder nur KVB-Zone').select_option('Z3')
        s.get_by_role('button', name='Übernehmen').click()
        s.locator('p.error', has_text='passen nicht zusammen').wait_for()
        s.get_by_label('oder nur KVB-Zone').select_option('')
        s.get_by_label('Luftlinie in km').press('Enter')
        s.locator('#ent', has_text='1,9 km Luftlinie · KVB Zone Z1').wait_for()
        self.assertEqual(s.locator('p.error').count(), 0)
        self.assertIn('von Hand', s.inner_text('#ent'))
        self.assertEqual(s.input_value('[name=notiz]'), 'noch nicht gespeichert')
        s.locator('#ent summary').click()
        s.get_by_role('button', name='Handeintrag entfernen').click()
        s.locator('#ent', has_text='3,4 km').wait_for()
        self.assertEqual(self.fehler, [])
        s.context.close()
        # Nicht gefunden: Die Eingabetaste im Feld trägt ein und sucht nicht noch einmal
        with contextlib.closing(sqlite3.connect(f'{self.ordner}/hausbesuche.sqlite')) as db:
            db.execute("UPDATE orte SET stand = 'nicht', breite = NULL, laenge = NULL WHERE schluessel <> 'praxis'")
            db.commit()
        s = self.seite(f"{VERZEICHNIS}?id={self.rid['max']}")
        s.locator('#ent', has_text='nicht eindeutig gefunden').wait_for()
        self.bild(s, 'stammdaten-nicht-gefunden-1440', '.vz-heim')
        s.locator('#ent summary', has_text='Von Hand eintragen').click()
        s.get_by_label('Luftlinie in km').fill('3,4 km')
        s.get_by_label('Luftlinie in km').press('Enter')
        s.locator('#ent', has_text='3,4 km Luftlinie · KVB Zone Z2').wait_for()
        s.locator('#ent summary').click()
        s.get_by_role('button', name='Handeintrag entfernen').click()
        s.locator('#ent', has_text='nicht eindeutig gefunden').wait_for()
        s.get_by_role('button', name='Noch einmal suchen').click()
        s.locator('#ent', has_text='wird berechnet').wait_for()
        self.dienst()
        s.locator('#ent', has_text='3,4 km Luftlinie · KVB Zone Z2').wait_for()
        self.assertEqual(self.fehler, [])
        s.context.close()
        # Handy: Hausbesuch, Verzeichnis, Heim und Einstellung
        with contextlib.closing(sqlite3.connect(f'{self.ordner}/hausbesuche.sqlite')) as db:
            besuch = f"{SEITE}?id={db.execute('SELECT id FROM besuche WHERE rid = ?', (self.rid['ina'],)).fetchone()[0]}"
        s = self.seite(besuch, 390)
        s.locator('.hb-wohin #ent').wait_for()
        self.dienst()
        s.locator('.hb-wohin #ent', has_text='6,8 km Luftlinie · GOÄ über 5 bis 10 km').wait_for()
        self.bild(s, 'hausbesuch-390')
        s.context.close()
        self.bild(self.seite(besuch), 'hausbesuch-1440')
        self.bild(self.seite(f"{VERZEICHNIS}?id={self.rid['max']}", 390), 'stammdaten-390', '.vz-heim')
        s = self.seite(f"{VERZEICHNIS}?art=fest&id={self.rid['heim']}")
        self.dienst()
        s.locator('#ent', has_text='1,1 km Luftlinie · KVB Zone Z1').wait_for()
        self.bild(s, 'heim-1440')
        s = self.seite(EINST, 390, admin=True)
        s.locator('#entfernung summary', has_text='Zonen und Grenzen').click()
        self.bild(s, 'einstellung-390', '#entfernung')
        self.assertEqual(self.fehler, [])


if __name__ == '__main__':
    unittest.main()
