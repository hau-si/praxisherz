"""Kalender: Umschalter Tag | Woche | Jahr, Jahr als Wandkalender und als Monatsblätter, Marken an Tag und Woche, Schalter in den Einstellungen.
BILDER=<Ordner> legt Bilder ab. Nur erfundene Daten; Dienstag, 12.01.2027, 09:40 Uhr."""
import os
import unittest
from unittest import mock

try:
    from playwright.sync_api import expect
except ImportError:
    expect = None

from tests.browser import test_kalender_online as online


class KalenderJahr(online.KalenderOnline):
    def setUp(self):
        with mock.patch.dict(os.environ, VORSCHAU_KALENDER_JAHR='1'):
            super().setUp()

    def test_jahr(self):
        for breite in (1440, 1024, 820, 390):
            s = self.seite(breite, '/jahr')
            expect(s.locator('.kal-jm')).to_have_count(12)
            balken = s.locator('.kal-jbalken .m-team', has_text='Carla M.').first
            if breite == 1440:
                expect(balken).to_be_visible()
                self.assertTrue(s.evaluate('''() => {
                    const m = document.querySelectorAll('.kal-jm')[1], b = m.querySelector('.kal-jbalken .m-team').getBoundingClientRect(), t = m.querySelectorAll('.kal-jtage a');
                    return Math.abs(b.left - t[7].getBoundingClientRect().left) < 3
                        && Math.abs(b.right - t[13].getBoundingClientRect().right) < 3; }'''), 'Balken vom 8. bis 14. Februar')
            else:
                expect(balken).to_be_hidden()
                self.assertEqual(s.evaluate('getComputedStyle(document.querySelector(".kal-jtage")).gridTemplateColumns.split(" ").length'), 7)
            self.bild(s, f'jahr-{breite}')
            self.bild(s, f'jahr-oben-{breite}', False)
            s.locator('.kal-jtage a[title^="Do 14.01."]').click()
            expect(s.locator('.kal-tag .kal-marken')).to_contain_text('Carla M. abwesend')
            self.bild(s, f'jahr-tag-{breite}', False)
            s.locator('.zeitwahl a', has_text='Woche').click()
            expect(s.locator('.kal-wspalte', has_text='Do 14.01.').locator('.kal-marken')).to_contain_text('Tom B. nachmittags abwesend')
            self.bild(s, f'jahr-woche-{breite}', False)
            s.goto(self.url + '/einstellungen#anzeige')
            knopf = s.get_by_role('button', name='Praktikanten, Jahr')
            an = 'ausschalten' in knopf.get_attribute('aria-label')
            knopf.click()
            expect(s.get_by_role('button', name='Praktikanten, Jahr ' + ('einschalten' if an else 'ausschalten'))).to_be_visible()
            s.wait_for_timeout(400)      # core.js baut die Liste der Bereiche erst nach dem Laden
            self.assertTrue(s.evaluate('''[...document.querySelectorAll('.kal-anzeige .schalter')].every(b =>
                b.getBoundingClientRect().right <= b.closest('[data-meldung-hier]').getBoundingClientRect().right + 1)'''), f'{breite}: alle Schalter ganz zu sehen')
            self.bild(s, f'jahr-einst-{breite}', False)
            self.assertEqual(self.fehler, [])
            s.close()


for _n in [n for n in dir(online.KalenderOnline) if n.startswith('test_')]:
    setattr(KalenderJahr, _n, None)      # die übrigen laufen in ihrer eigenen Datei

if __name__ == '__main__':
    unittest.main()
