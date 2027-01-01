"""„Auf die Liste“ im Modul Dokumente im echten Browser: beim Vidieren (oben, unter dem Brief, im Lesemodus), Text vorher ändern und einzeln wählen, Rückgängig,
Marken am Dokument, nichts Getipptes geht mit „Gesehen“ verloren, Dokument eines anderen Patienten. PC und Handy, Liste mit der echten Klasse der Basis."""
import contextlib
import os
import pathlib
import shutil
import sqlite3
import sys
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).parent))
import test_kontaktliste  # noqa: E402

BILDER = os.environ.get('LISTE_BILDER', '')


@unittest.skipUnless(test_kontaktliste.sync_playwright and all(shutil.which(p) for p in ('gs', 'qpdf')), 'Playwright, gs oder qpdf fehlt')
class ListeDokumente(test_kontaktliste.Kontaktliste):
    test_karte_im_modul = test_text_erst_aendern = test_uebersicht_hausbesuch_ueberfaellig = test_getipptes_bleibt = test_schnell_abhaken = None  # laufen in test_kontaktliste.py

    def setUp(self):
        super().setUp()
        self.module()

    def leeren(self):
        for d in (self.db, self.spool / 'kontaktliste.json'):
            pathlib.Path(d).unlink(missing_ok=True)

    def dokument(self, sql):
        with contextlib.closing(sqlite3.connect(f'{self.tmp}/module/dokumente/dokumente.db')) as db, db:
            return db.execute(sql).fetchone()

    def offen(self):
        with contextlib.closing(sqlite3.connect(self.db)) as db:
            return [z[0] for z in db.execute("SELECT text FROM punkte WHERE stand = 'offen' ORDER BY id")]

    def bild(self, pg, name, breite):
        if BILDER:
            pg.screenshot(path=f'{BILDER}/dokumente-{name}-{breite}.png')

    def ja(self, pg):
        pg.get_by_text('Dringend. Trotzdem erst beim nächsten Kontakt?').wait_for()
        pg.get_by_role('button', name='Ja', exact=True).click()

    def test_beim_vidieren(self):
        for breite in (1400, 390):
            with self.subTest(breite=breite):
                self.leeren()
                vorher = self.dokument('SELECT status, vidiert_zeit, zusammenfassung FROM dokumente WHERE id = 1')
                pg = self.seite('/dokumente/vidieren?id=1', breite)
                marken = pg.locator('[data-dk-aufliste="1"]')
                oben, unten = pg.locator('#dk-gesehen .dk-nk'), pg.locator('.dk-nk.unten')
                oben.wait_for()
                unten.wait_for()
                self.assertFalse(any(m.is_visible() for m in marken.all()))
                self.assertEqual((pg.locator('.pk-raster :is(.pk-kl-neu, .pk-kl-auf):visible').count(), pg.locator('.pk-kl-neu:visible').count()), (1, 0))    # nur „Liste“
                # Oben: einer abgewählt, der andere geändert; Enter im Feld heißt „Auf die Liste“, nicht „Gesehen“
                oben.locator('[data-dk-nkauf]').click()
                self.breit(pg)
                self.assertEqual(oben.get_by_role('button', name='Auf die Liste').count(), 1)       # der auslösende Knopf weicht dem Feld
                oben.get_by_role('button', name='Abbrechen').click()
                oben.locator('[data-dk-nkauf]').click()
                self.bild(pg, 'vidieren-feld', breite)
                oben.locator('input[type=checkbox]').nth(0).uncheck()
                oben.locator('.dk-nktext').nth(1).fill('Blutbild und Ferritin')
                oben.locator('.dk-nktext').nth(1).press('Enter')
                self.ja(pg)
                oben.wait_for(state='hidden')                                      # die Marke am Titel sagt es, nicht noch eine hier
                self.assertEqual(self.wert('SELECT text, modul, kennung, woher FROM punkte'), ('Blutbild und Ferritin', 'dokumente', '1', 'Krankenhausbrief, Beispielstadt'))
                self.assertEqual((self.offen(), self.stand()['1']['stand']), (['Blutbild und Ferritin'], 'offen'))
                self.assertIn('id=1', pg.url)                                      # das Dokument bleibt, wo es ist
                self.assertEqual(self.dokument('SELECT status, vidiert_zeit, zusammenfassung FROM dokumente WHERE id = 1'), vorher)
                self.assertTrue(pg.locator('.dk-dokname [data-dk-aufliste]').is_visible())
                self.bild(pg, 'auf-der-liste', breite)
                pg.locator('.zieh-meldung').get_by_role('button', name='Rückgängig').click()
                oben.locator('[data-dk-nkauf]').wait_for()
                self.assertFalse(any(m.is_visible() for m in marken.all()))
                self.assertEqual(self.offen(), [])
                # Lesemodus: derselbe Weg, die Leiste mit „Rückgängig“ liegt darüber
                pg.locator('.dk-dokkopf [data-dk-lesen]').click()
                lesen = pg.locator('.dk-lesekopf > .dk-nk') if breite == 1400 else unten
                self.assertEqual(pg.locator('.dk-nk:visible').count(), 1)
                lesen.locator('[data-dk-nkauf]').click()
                lesen.locator('.button.primary').click()
                self.bild(pg, 'lesemodus-frage', breite)
                self.ja(pg)
                lesen.wait_for(state='hidden')
                self.assertEqual(self.offen(), ['Zeitnahe Wiedervorstellung', 'Blutbild kontrollieren'])
                self.bild(pg, 'lesemodus', breite)
                pg.locator('.zieh-meldung').get_by_role('button', name='Rückgängig').click()
                lesen.locator('[data-dk-nkauf]').wait_for()

    def test_gesehen_wartet(self):
        """Ein offenes Feld wird einmal gemeldet; ein laufender Schritt wird abgewartet, bevor „Gesehen“ weiterblättert."""
        pg = self.seite('/dokumente/vidieren?id=1')
        unten = pg.locator('.dk-nk.unten')
        unten.locator('[data-dk-nkauf]').click()
        gesehen = pg.locator('.dk-gesehen.unten button[form="dk-gesehen"]:not([name])')
        gesehen.click()
        unten.get_by_text('Steht noch nicht auf der Liste.').wait_for()
        self.assertEqual(self.dokument('SELECT vidiert_zeit FROM dokumente WHERE id = 1')[0], 0)

        def langsam(route):
            if 'liste-neu' in (route.request.post_data or ''):
                pg.wait_for_timeout(700)
            route.continue_()
        pg.route('**/patienten/karte', langsam)
        unten.locator('.button.primary').click()
        self.ja(pg)
        gesehen.click()
        pg.locator('[data-dk-rueck]').wait_for()
        self.assertEqual(self.offen(), ['Zeitnahe Wiedervorstellung', 'Blutbild kontrollieren'])
        self.assertGreater(self.dokument('SELECT vidiert_zeit FROM dokumente WHERE id = 1')[0], 0)

    def test_anderer_patient(self):
        pg = self.seite('/dokumente/?id=1')
        pg.locator('#dk-gesehen [data-dk-nkauf]').click()
        pg.locator('#dk-gesehen .dk-nkfeld .button.primary').click()
        self.ja(pg)
        pg.locator('.pk-kl-auf[title^="Auf der Liste"]').wait_for()
        rid = self.wert("SELECT rid FROM punkte WHERE stand = 'offen'")[0]
        hinweis = pg.get_by_text('Steht auf der Liste eines anderen Patienten')
        pg.reload(wait_until='networkidle')
        self.assertTrue(pg.locator('.dk-dokname [data-dk-aufliste]').is_visible())
        self.assertFalse(hinweis.is_visible())
        with contextlib.closing(sqlite3.connect(f'{self.tmp}/module/patienten/patienten.sqlite')) as db, db:
            neu = db.execute(
            "INSERT INTO patienten (id, nummer, nachname, vorname, geburt, suchname, quelle) VALUES ('h9099', '9099', 'Neu', 'Nora', '1980-05-06', 'neu', 'hand')").lastrowid
        self.dokument("UPDATE dokumente SET p_nachname = 'Neu', p_vorname = 'Nora', p_geb = '1980-05-06', p_nummer = '9099' WHERE id = 1")
        pg.goto(self.url + '/dokumente/?id=1', wait_until='networkidle')
        hinweis.wait_for()
        self.bild(pg, 'anderer-patient', 1400)
        pg.locator('#dk-gesehen [data-dk-nkauf]').click()
        pg.locator('#dk-gesehen .dk-nkfeld .button.primary').click()
        self.ja(pg)
        hinweis.wait_for(state='hidden')
        self.assertNotEqual(rid, neu)
        self.assertEqual(self.wert("SELECT COUNT(*), MIN(rid), MAX(rid) FROM punkte WHERE stand = 'offen'"), (2, neu, neu))


if __name__ == '__main__':
    unittest.main()
