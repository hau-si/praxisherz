"""Kalender: „In die Akte“ am Termin (GDT), ein Klick, danach der Stand; bei 390, 820, 1024 und 1440 px.
Vorschau mit VORSCHAU_KALENDER_AKTE=1. BILDER=<Ordner> legt Bilder ab. Nur erfundene Daten; Dienstag, 12.01.2027, 09:40 Uhr."""
import os
import unittest

from tests.browser import test_kalender_online as online


@unittest.skipUnless(online.sync_playwright and online.shutil.which('php'), 'Playwright oder php fehlt')
class KalenderAkte(unittest.TestCase):
    seite = online.KalenderOnline.seite
    bild = online.KalenderOnline.bild

    def setUp(self):
        for name in ('VORSCHAU_KALENDER_ZEITEN', 'VORSCHAU_KALENDER_ALLTAG', 'VORSCHAU_KALENDER_PERSONEN', 'VORSCHAU_KALENDER_BUCHUNG'):
            os.environ.pop(name, None)
        os.environ['VORSCHAU_KALENDER_AKTE'] = '1'
        self.addCleanup(os.environ.pop, 'VORSCHAU_KALENDER_AKTE', None)
        online.KalenderOnline.setUp(self)

    def test_in_die_akte(self):
        expect = online.expect
        for breite in (390, 820, 1024, 1440):
            s = self.seite(breite, '/')
            knoepfe = s.locator('.kal-akte').get_by_role('button', name='In die Akte', exact=True)
            vorher = knoepfe.count()
            self.assertGreater(vorher, 0)
            self.assertIn('Angaben zum Termin am 12.01.2027', knoepfe.first.get_attribute('title'))
            self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth'), breite)
            self.bild(s, f'akte-vor-{breite}')
            if breite in (820, 1024):       # hier zählt nur das Bild
                s.close()
                continue
            fertig = s.locator('.kal-akte', has_text='wartet auf den PC').count()
            knoepfe.first.click()
            expect(s.locator('.kal-akte', has_text='wartet auf den PC')).to_have_count(fertig + 1)
            expect(knoepfe).to_have_count(vorher - 1)
            self.assertNotIn('Anlass', s.url)
            self.bild(s, f'akte-nach-{breite}')
            s.close()


if __name__ == '__main__':
    unittest.main()
