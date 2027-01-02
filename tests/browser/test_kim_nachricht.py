"""KIM-Nachricht nur mit Text im Modul Dokumente im echten Browser: schreiben, an ein nachgebautes Clientmodul senden,
Adresse fürs Verzeichnis, falsche Adresse. PC, Tablet und Handy."""
import contextlib
import json
import os
import pathlib
import sqlite3
import sys
import threading
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).parent))
sys.path.insert(0, str(pathlib.Path(__file__).resolve().parents[2] / 'modules/dokumente/tests'))
import test_kontaktliste  # noqa: E402
import test_postabruf  # noqa: E402

BILDER = os.environ.get('KIM_BILDER', '')


@unittest.skipUnless(test_kontaktliste.sync_playwright, 'Playwright fehlt')
class KimNachricht(unittest.TestCase):
    setUp = test_kontaktliste.Kontaktliste.setUp
    server = test_kontaktliste.Kontaktliste.server
    module = test_kontaktliste.Kontaktliste.module
    seite = test_kontaktliste.Kontaktliste.seite
    breit = test_kontaktliste.Kontaktliste.breit

    def clientmodul(self):
        smtp = test_postabruf.Server(('127.0.0.1', 0), test_postabruf.Smtp)
        smtp.box, smtp.tls = {}, None
        threading.Thread(target=smtp.serve_forever, daemon=True).start()
        self.addCleanup(smtp.server_close)
        self.addCleanup(smtp.shutdown)
        datei = next(pathlib.Path(self.tmp, 'module').glob('**/verbindungen/dokumente.json'))
        d = json.loads(datei.read_text())
        for f in d['postfaecher']['faecher']:
            if f['art'] == 'kim':
                f.update(an=True, host='127.0.0.1', sicher='ohne', smtp_port=smtp.server_address[1], smtp_fachdienst='mail.beispiel.kim.telematik:465')
        datei.write_text(json.dumps(d))
        return smtp.box

    def eintrag(self):
        with contextlib.closing(sqlite3.connect(f'{self.tmp}/module/dokumente/dokumente.db')) as db:
            return db.execute("SELECT status, kim FROM faxe WHERE quelle = 'kimtext' ORDER BY id DESC LIMIT 1").fetchone()

    def bild(self, pg, name, breite):
        if BILDER:
            pg.screenshot(path=f'{BILDER}/kim-{name}-{breite}.png', full_page=True)

    def test_schreiben_und_senden(self):
        self.module()
        box = self.clientmodul()
        meldungen = pathlib.Path(self.tmp, 'module/meldungen')        # sonst legt ihn die Basis an
        meldungen.mkdir(exist_ok=True)
        for n, breite in enumerate((1400, 1024, 820, 390), 1):
            with self.subTest(breite=breite):
                pg = self.seite('/dokumente/ausgang', breite)
                self.bild(pg, 'liste', breite)
                pg.get_by_role('link', name='KIM-Nachricht schreiben').first.click()
                pg.set_default_timeout(12000)
                form = pg.locator('form:has(input[value="kim-neu"])')
                form.wait_for()
                self.breit(pg)
                form.locator('input[name=an]').fill('dr.beispiel@example.org')
                form.locator('textarea').fill(f'Bitte um Rückruf, Nachricht {n}.')
                self.bild(pg, 'neu', breite)
                form.get_by_role('button', name='Per KIM senden').click()
                pg.get_by_role('button', name='Ja', exact=True).click()
                # Falsche Adresse: nichts gesendet, der Text steht noch da
                form = pg.locator('form:has(input[value="kim-senden"])')
                form.wait_for()
                pg.get_by_text('Das ist keine KIM-Adresse').first.wait_for()
                self.assertEqual((box.get('zahl', 0), form.locator('textarea').input_value()), (n - 1, f'Bitte um Rückruf, Nachricht {n}.'))
                self.breit(pg)
                form.locator('input[name=an]').fill(f'praxis{n}@beispiel.kim.telematik')
                form.locator('summary').click()
                form.locator('input[name=buchname]').fill(f'Praxis Beispiel {n}')
                self.bild(pg, 'entwurf', breite)
                form.get_by_role('button', name='Per KIM senden').click()
                pg.get_by_role('button', name='Ja', exact=True).click()
                pg.get_by_text('An das KIM-Clientmodul übergeben').first.wait_for()
                self.breit(pg)
                self.bild(pg, 'gesendet', breite)
                self.assertEqual((box['zahl'], self.eintrag()[0]), (n, 'gesendet'))
                self.assertIn(f'praxis{n}@beispiel.kim.telematik', box['an'])
                fest = [json.loads(m.read_text()).get('fest') for m in meldungen.glob('*.json')]
                self.assertIn({'name': f'Praxis Beispiel {n}', 'kim': f'praxis{n}@beispiel.kim.telematik'}, fest)

    def test_fax_beantworten(self):
        """Absender eines Faxes mit KIM-Adresse im Verzeichnis: „Per KIM antworten“ am Fax, das Fax geht als PDF mit."""
        self.module()
        box = self.clientmodul()
        ordner = next(pathlib.Path(self.tmp, 'module').glob('**/patienten.sqlite'))
        with contextlib.closing(sqlite3.connect(ordner)) as db, db:
            self.assertEqual(db.execute("UPDATE bereiche SET kim = 'heim@beispiel.kim.telematik' WHERE fax LIKE '%5550177'").rowcount, 1)
        with contextlib.closing(sqlite3.connect(f'{self.tmp}/module/dokumente/dokumente.db')) as db:
            nr = db.execute("SELECT id FROM dokumente WHERE quelle = 'fax' AND herkunft = '0305550177' AND status = 'offen' ORDER BY id DESC LIMIT 1").fetchone()[0]
        for n, breite in enumerate((1400, 820, 390), 1):
            with self.subTest(breite=breite):
                pg = self.seite(f'/dokumente/?id={nr}', breite)
                pg.set_default_timeout(12000)
                feld = pg.locator('.dk-kimfeld')
                feld.locator('summary').wait_for()
                self.bild(pg, 'fax-knopf', breite)
                feld.locator('summary').click()
                feld.get_by_text('Das Fax geht als PDF mit.').wait_for()
                feld.locator('textarea').fill(f'Wird erledigt, {n}.')
                self.breit(pg)
                self.bild(pg, 'fax-antwort', breite)
                feld.get_by_role('button', name='Per KIM senden').click()
                pg.get_by_text('Die Antwort geht gleich per KIM hinaus.').first.wait_for()
                with contextlib.closing(sqlite3.connect(f'{self.tmp}/module/dokumente/dokumente.db')) as db, db:
                    self.assertEqual(db.execute('SELECT an, stand FROM kim_antworten ORDER BY id DESC LIMIT 1').fetchone(), ('heim@beispiel.kim.telematik', 'wartet'))
                    db.execute('DELETE FROM kim_antworten')
        self.assertEqual(box.get('zahl', 0), 0)            # gesendet wird erst vom Dienst


if __name__ == '__main__':
    unittest.main()
