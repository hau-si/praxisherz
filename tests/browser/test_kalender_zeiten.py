"""Kalender, andere Terminzeiten: nach dem Urlaub, an einem Tag, Pausen, unterbesetzt; Satz mit Zahlen beim Tippen, Handy, ohne Skript.
Vorschau mit VORSCHAU_KALENDER_ZEITEN=1. BILDER=<Ordner> legt Bilder ab. Nur erfundene Daten; Dienstag, 12.01.2027, 09:40 Uhr."""
import os
import unittest

from tests.browser import test_kalender_online as online


@unittest.skipUnless(online.sync_playwright and online.shutil.which('php'), 'Playwright oder php fehlt')
class KalenderZeiten(unittest.TestCase):
    seite = online.KalenderOnline.seite
    bild = online.KalenderOnline.bild
    leer = False

    def setUp(self):
        for name, an in (('VORSCHAU_KALENDER_ZEITEN', True), ('VORSCHAU_KALENDER_ALLTAG', False)):
            os.environ.pop(name, None)
            if an:
                os.environ[name] = '1'
                self.addCleanup(os.environ.pop, name, None)
        online.KalenderOnline.setUp(self)

    def test_liste_und_neue_zeile(self):
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite, '/einstellungen?art=akut#zeiten')
            zeilen = s.locator('.kal-plaene > li')
            expect(zeilen).to_have_count(3)
            expect(zeilen.nth(0)).to_contain_text('Mi 20. Januar')
            expect(zeilen.nth(1)).to_contain_text('Nächstes Mal: Mo 22. bis Fr 26. Februar.')
            expect(zeilen.nth(2)).to_contain_text('gilt heute')
            self.bild(s, f'zeiten-liste-{breite}')
            # Drei Klicks und Tippen: Die Felder stehen mit den gewohnten Zeiten da, der Satz rechnet mit
            s.get_by_role('link', name='Andere Zeiten').click()
            expect(s.get_by_text('Wann gelten die anderen Zeiten?')).to_be_visible()
            self.bild(s, f'zeiten-wahl-{breite}')
            s.get_by_role('link', name='am Quartalsende').click()
            self.assertEqual(s.get_by_label('Mittwoch', exact=True).input_value(), '08:00–09:00')
            satz = s.locator('#zeile .kal-probe')
            expect(satz).to_contain_text('Nächstes Mal: Mo 22. bis Mi 31. März.')
            s.get_by_label('Mittwoch', exact=True).fill('8-10')
            expect(satz).to_contain_text('Das sind 72 Termine in der Woche statt 60.')
            s.select_option('[name=wochen]', '2')
            expect(satz).to_contain_text('Nächstes Mal: Mo 15. bis Mi 31. März.')
            s.get_by_label('Montag', exact=True).fill('abends')
            expect(satz.locator('.kal-probefehler')).to_contain_text('Montag:')
            s.get_by_label('Montag', exact=True).fill('')
            expect(satz.locator('.kal-probefehler')).to_have_count(0)
            self.bild(s, f'zeiten-formular-{breite}')
            s.locator('#zeile').get_by_role('button', name='Speichern').click()
            expect(s.locator('p.notice').first).to_contain_text('Andere Zeiten gespeichert.')
            expect(zeilen).to_have_count(4)
            expect(zeilen.nth(2)).to_contain_text('Am Quartalsende')
            # Löschen fragt an Ort und Stelle nach
            zeilen.nth(2).get_by_role('button', name='Am Quartalsende löschen').click()
            expect(zeilen).to_have_count(4)
            s.locator('.loeschen-frage').get_by_role('button', name='Ja').click()
            expect(zeilen).to_have_count(3)
            self.assertEqual(self.fehler, [])
            s.close()

    def test_tag_aendern_und_zurueck(self):
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite, '/?tag=2027-01-13')
            frei = s.locator('.kal-tag .kal-z.frei').count()
            s.get_by_text('Andere Zeiten an diesem Tag').click()
            feld = s.locator('[name="zeiten[akut]"]')
            self.assertEqual(feld.input_value(), '08:00–09:00')
            feld.fill('08:00–09:00, 16-17')
            satz = s.locator('[data-kal-probetext=akut]')
            expect(satz).to_contain_text('Das sind 24 Termine an diesem Tag statt 12.')
            expect(satz).to_contain_text('16:00–17:00 liegt außerhalb der Sprechzeiten.')
            s.locator('#andere').scroll_into_view_if_needed()
            self.bild(s, f'tag-formular-{breite}')
            s.locator('#andere').get_by_role('button', name='Speichern').click()
            expect(s.locator('.kal-sperre')).to_contain_text('Akuttermin 08:00–09:00, 16:00–17:00 (sonst 08:00–09:00)')
            self.assertEqual(s.locator('.kal-tag .kal-z.frei').count(), frei + 12)
            self.bild(s, f'tag-andere-{breite}')
            s.get_by_role('button', name='Wieder wie immer').click()
            expect(s.locator('.kal-sperre')).to_have_count(0)
            self.assertEqual(s.locator('.kal-tag .kal-z.frei').count(), frei)
            # Unterbesetzt: ein Klick hin, ein Klick zurück
            s.get_by_role('button', name='Unterbesetzt').click()
            expect(s.locator('.kal-sperre')).to_contain_text('Unterbesetzt: Akuttermin nur jede zweite Zeit.')
            expect(s.locator('.kal-tag .kal-z.frei', has_text='unterbesetzt').first).to_contain_text('Trotzdem eintragen')
            self.bild(s, f'tag-unterbesetzt-{breite}')
            s.goto(self.url + '/woche?tag=2027-01-13')
            expect(s.locator('.kal-wspalte', has_text='Mi 13.01.').locator('.kal-ausnahme')).to_have_text('unterbesetzt')
            self.bild(s, f'woche-{breite}')
            s.goto(self.url + '/?tag=2027-01-13')
            s.get_by_role('button', name='Aufheben').click()
            expect(s.locator('.kal-sperre')).to_have_count(0)
            self.assertEqual(self.fehler, [])
            s.close()

    def test_mehr_zu_dieser_terminart(self):
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite, '/einstellungen?art=akut#zeiten')
            s.locator('#luft > summary').click()
            satz = s.locator('[data-kal-probetext=puffer]')
            expect(satz).to_contain_text('Mo 10:00–11:00: 12 Termine, 10:00, 10:05, 10:10 …')
            s.locator('[name=luft_an]').check()
            s.fill('[name=puffer_nach]', '5')
            expect(satz).to_contain_text('Mo 10:00–11:00: 6 Termine, 10:00, 10:10, 10:20 …')
            expect(s.locator('[data-kal-luft-text]:visible')).to_contain_text('10:00–11:00 Uhr: 6 Zeiten, 1 davon Luft (10:50)')
            s.locator('#knapp > summary').click()
            s.locator('label:has([name=knapp][value="0"])').click()
            expect(s.locator('[data-kal-knapp-text="0"]')).to_be_visible()
            expect(s.locator('[data-kal-knapp-text="50"]')).to_be_hidden()
            self.bild(s, f'mehr-{breite}')
            self.assertEqual(self.fehler, [])
            s.close()

    def test_tablet(self):
        for breite in (768, 1024):
            for pfad in ('/einstellungen?art=akut', '/einstellungen?art=akut&neu=nach_urlaub', '/?tag=2027-01-20', '/woche?tag=2027-01-20'):
                s = self.seite(breite, pfad)
                self.assertTrue(s.evaluate('document.documentElement.scrollWidth <= innerWidth'), f'{pfad} bei {breite} px')
                self.assertTrue(all(b > 110 for b in s.evaluate('Array.from(document.querySelectorAll(".kal-wotage input")).map(e => e.clientWidth)')), f'{pfad} bei {breite} px: Felder breit genug')
                s.close()

    def test_ohne_skript(self):
        """Alles geht auch ohne Skript; dann rechnet der Satz erst nach dem Speichern."""
        umgebung = self.browser.new_context(java_script_enabled=False, locale='de-DE', viewport={'width': 390, 'height': 844})
        self.addCleanup(umgebung.close)
        s = umgebung.new_page()
        s.goto(self.url + '/einstellungen?art=akut')
        s.get_by_role('link', name='Andere Zeiten').click()
        s.get_by_role('link', name='ab einem Datum').click()
        s.fill('[name=ab]', '2027-03-01')
        s.get_by_label('Samstag', exact=True).fill('9-10')
        s.locator('#zeile').get_by_role('button', name='Speichern').click()
        online.expect(s.locator('.kal-plaene')).to_contain_text('Ab 1. März jede Woche')
        s.goto(self.url + '/?tag=2027-01-13')
        s.locator('#andere > summary').click()
        s.fill('[name="zeiten[akut]"]', '')
        s.locator('#andere button').click()
        online.expect(s.locator('.kal-sperre')).to_contain_text('Akuttermin keine (sonst 08:00–09:00)')


if __name__ == '__main__':
    unittest.main()
