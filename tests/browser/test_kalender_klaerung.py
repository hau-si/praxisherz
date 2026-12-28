"""Kalender: „Termine klären“: verlegen, rückgängig, „Andere Zeit“ mit demselben Vorschlag, „So lassen“, alle verlegen, veraltete Seite; am Rechner und am Handy.
Dazu die Tabelle „Besondere Wochen“ am Handy und ihre Vorschau nach einem Fehler. Vorschau mit VORSCHAU_KALENDER_KLAEREN=1.
BILDER=<Ordner> legt Bilder ab. Nur erfundene Daten; Dienstag, 12.01.2027, 07:35 Uhr."""
import os
import re
import unittest

from tests.browser import test_kalender_online as online


@unittest.skipUnless(online.sync_playwright and online.shutil.which('php'), 'Playwright oder php fehlt')
class KalenderKlaerung(unittest.TestCase):
    seite = online.KalenderOnline.seite
    bild = online.KalenderOnline.bild

    def setUp(self):
        for name in ('VORSCHAU_KALENDER_ZEITEN', 'VORSCHAU_KALENDER_ALLTAG', 'VORSCHAU_KALENDER_PERSONEN',
                     'VORSCHAU_KALENDER_BUCHUNG', 'VORSCHAU_KALENDER_DIENST', 'VORSCHAU_KALENDER_WOCHEN'):
            os.environ.pop(name, None)
        os.environ['VORSCHAU_KALENDER_KLAEREN'] = '1'
        self.addCleanup(os.environ.pop, 'VORSCHAU_KALENDER_KLAEREN', None)
        online.KalenderOnline.setUp(self)

    def test_klaeren(self):
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite, '/')
            kasten = s.locator('.kal-kl')
            zeilen = kasten.locator('ul > li')
            leiste = s.locator('.kal-af-rueck')
            expect(zeilen).to_have_count(4)
            self.bild(s, f'klaeren-{breite}')
            neu = zeilen.nth(0).locator('.kal-kl-neu strong').inner_text()
            zeilen.nth(0).get_by_role('button', name='Verlegen').click()
            expect(leiste).to_contain_text(re.compile(r'Neumann, Mia.*: Mi 13\.01\., 10:00 auf ' + re.escape(neu) + ' verlegt'))
            expect(zeilen).to_have_count(3)
            self.bild(s, f'klaeren-verlegt-{breite}')
            leiste.get_by_role('button', name='Rückgängig').click()
            expect(s.locator('p.notice')).to_have_text('Zurückgenommen. Es ging keine Nachricht hinaus.')
            expect(zeilen).to_have_count(4)
            # „Andere Zeit“ beginnt mit demselben Vorschlag, nicht mit einer Zeit von heute
            neu = zeilen.nth(0).locator('.kal-kl-neu strong').inner_text()
            zeilen.nth(0).get_by_role('link', name='Andere Zeit').click()
            expect(s.locator('button.kal-los small')).to_contain_text(neu)
            self.bild(s, f'klaeren-andere-{breite}')
            s.locator('button.kal-los').click()
            expect(leiste).to_contain_text(f'auf {neu} verlegt.')
            leiste.get_by_role('button', name='Rückgängig').click()
            expect(zeilen).to_have_count(4)
            # Veraltete Seite (Knopf mit den Angaben von vorhin): Es wird nichts still verlegt, und es sieht nicht nach Erfolg aus
            feld = 'input[name^="zeilen["]'
            alt = zeilen.nth(0).locator(feld).evaluate('e => [e.name, e.value]')
            zeilen.nth(0).get_by_role('button', name='Verlegen').click()
            expect(zeilen).to_have_count(3)
            zeilen.nth(0).locator(feld).evaluate('(e, a) => { e.name = a[0]; e.value = a[1]; }', alt)
            zeilen.nth(0).get_by_role('button', name='Verlegen').click()
            expect(s.locator('main p.error:visible')).to_contain_text('Es wurde nichts verlegt')
            expect(s.locator('p.notice[role=status]')).to_have_count(0)
            self.bild(s, f'klaeren-veraltet-{breite}')
            leiste.get_by_role('button', name='Rückgängig').click()
            expect(zeilen).to_have_count(4)
            kasten.get_by_role('button', name=re.compile('^So lassen')).click()
            expect(kasten).to_have_count(0)
            expect(leiste).to_contain_text('4 Termine bleiben, wie sie sind.')
            leiste.get_by_role('button', name='Rückgängig').click()
            expect(zeilen).to_have_count(4)
            # Namen ausgeblendet: auch in der Zeile „verlegt“
            zeilen.nth(1).get_by_role('button', name='Verlegen').click()
            expect(leiste.get_by_text('Mustermann, Max')).to_be_visible()
            s.evaluate("document.documentElement.classList.add('kal-ohne-namen')")
            expect(leiste.get_by_text('Mustermann, Max')).to_be_hidden()
            leiste.get_by_role('button', name='Rückgängig').click()
            expect(zeilen).to_have_count(4)
            kasten.get_by_role('button', name='Alle 4 verlegen').click()
            kasten.locator('.loeschen-frage button').first.click()
            expect(leiste).to_contain_text('4 Termine verlegt.')
            self.bild(s, f'klaeren-alle-{breite}')
            leiste.get_by_role('button', name='Rückgängig').click()
            expect(zeilen).to_have_count(4)
            self.assertEqual(self.fehler, [])
            s.close()

    def test_wochen(self):
        expect = online.expect
        s = self.seite(390, '/einstellungen')
        feld = s.locator('#wochen tr', has_text='Blutabnahme').locator('a.kal-wochenfeld').nth(3)
        feld.click()
        form = s.locator('#woche form')
        expect(form).to_be_visible()
        offen = s.locator('#wochen [aria-current=true]').bounding_box()
        self.assertGreater(offen['x'], 100)
        self.assertLessEqual(offen['x'] + offen['width'], 390)
        form.get_by_text('andere Zeiten').click()
        form.locator('input[name="zeit[mo]"]').fill('früh')
        form.get_by_role('button', name='Speichern').click()
        expect(s.locator('p.error')).to_contain_text('Montag')
        expect(form.locator('input[name="zeit[mo]"]')).to_have_value('früh')
        expect(form.locator('[data-kal-probetext=wochen]')).to_contain_text('Montag')
        s.close()


if __name__ == '__main__':
    unittest.main()
