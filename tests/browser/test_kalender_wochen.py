"""Kalender: Tabelle „Besondere Wochen“: ein Feld öffnen, wählen, Vorschau mit den betroffenen Terminen, speichern, zurück auf „wie immer“; am Rechner und am Handy.
Vorschau mit VORSCHAU_KALENDER_WOCHEN=1. BILDER=<Ordner> legt Bilder ab. Nur erfundene Daten; Dienstag, 12.01.2027, 09:40 Uhr."""
import os
import unittest

from tests.browser import test_kalender_online as online


@unittest.skipUnless(online.sync_playwright and online.shutil.which('php'), 'Playwright oder php fehlt')
class KalenderWochen(unittest.TestCase):
    seite = online.KalenderOnline.seite
    bild = online.KalenderOnline.bild

    def setUp(self):
        for name in ('VORSCHAU_KALENDER_ZEITEN', 'VORSCHAU_KALENDER_ALLTAG', 'VORSCHAU_KALENDER_PERSONEN', 'VORSCHAU_KALENDER_BUCHUNG', 'VORSCHAU_KALENDER_DIENST'):
            os.environ.pop(name, None)
        os.environ['VORSCHAU_KALENDER_WOCHEN'] = '1'
        self.addCleanup(os.environ.pop, 'VORSCHAU_KALENDER_WOCHEN', None)
        online.KalenderOnline.setUp(self)

    def test_feld(self):
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite, '/einstellungen')
            wochen = s.locator('#wochen')
            expect(wochen).to_contain_text('nächste: bis Fr 05.02.')
            expect(wochen.locator('a.kal-wochenfeld')).to_have_count(16)
            blut = wochen.locator('tr', has_text='Blutabnahme').locator('a.kal-wochenfeld')
            expect(blut.nth(2)).to_have_text('Keine, 3 Tage vorher')
            blut.nth(2).scroll_into_view_if_needed()
            self.bild(s, f'wochen-{breite}')
            blut.nth(2).click()
            form = s.locator('#woche form')
            satz = form.locator('[data-kal-probetext=wochen]')
            expect(satz).to_contain_text('2 vergebene Termine liegen dann außerhalb und bleiben: Do 04.02., 08:10; Fr 05.02., 08:20.')
            expect(form.locator('input[name="zeit[mo]"]')).to_be_hidden()
            self.bild(s, f'wochen-feld-{breite}')
            form.get_by_text('andere Zeiten').click()
            expect(form.locator('input[name="zeit[mo]"]')).to_have_value('08:00–10:00')
            expect(satz).to_contain_text('Gilt an 3 Praxistagen.')
            form.locator('[name=zahl]').fill('30')
            expect(satz).to_contain_text('Bitte 1 bis 20 Praxistage wählen.')
            form.get_by_text('wie immer').click()
            expect(form.locator('[name=zahl]')).to_be_hidden()
            expect(satz).to_have_text('Es gelten wieder die gewohnten Zeiten.')
            form.get_by_role('button', name='Speichern').click()
            expect(blut.nth(2)).to_have_text('wie immer')
            expect(s.locator('#woche')).to_have_count(0)
            blut.nth(2).click()
            form.get_by_text('keine Termine', exact=True).click()
            form.locator('[name=zahl]').fill('3')
            form.locator('[name=einheit]').select_option('tage')
            expect(satz).to_contain_text('Nächstes Mal: Mi 3. bis Fr 5. Februar.')
            form.get_by_role('button', name='Speichern').click()
            expect(blut.nth(2)).to_have_text('Keine, 3 Tage vorher')
            self.assertEqual(self.fehler, [])
            s.close()


if __name__ == '__main__':
    unittest.main()
