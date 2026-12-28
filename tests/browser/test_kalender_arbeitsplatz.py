"""Kalender: Arbeitsplatz aus dem Dienstplan an der Terminart wählen, Plätze, Satz mit Zahlen beim Tippen, Personen aus den Konten, Woche mit „nicht besetzt“.
Vorschau mit VORSCHAU_KALENDER_DIENST=1. BILDER=<Ordner> legt Bilder ab. Nur erfundene Daten; Dienstag, 12.01.2027, 09:40 Uhr."""
import os
import unittest

from tests.browser import test_kalender_online as online


@unittest.skipUnless(online.sync_playwright and online.shutil.which('php'), 'Playwright oder php fehlt')
class KalenderArbeitsplatz(unittest.TestCase):
    seite = online.KalenderOnline.seite
    bild = online.KalenderOnline.bild

    def setUp(self):
        for name in ('VORSCHAU_KALENDER_ZEITEN', 'VORSCHAU_KALENDER_ALLTAG', 'VORSCHAU_KALENDER_PERSONEN', 'VORSCHAU_KALENDER_BUCHUNG'):
            os.environ.pop(name, None)
        os.environ['VORSCHAU_KALENDER_DIENST'] = '1'
        self.addCleanup(os.environ.pop, 'VORSCHAU_KALENDER_DIENST', None)
        online.KalenderOnline.setUp(self)

    def test_arbeitsplatz(self):
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite, '/einstellungen')
            s.wait_for_load_state()
            personen = s.locator('#personen')
            expect(personen).to_contain_text('Labor')
            expect(personen).to_contain_text('2 Plätze')
            self.bild(s, f'arbeitsplatz-liste-{breite}')
            art = s.locator('#terminarten a, #artenliste a, main a').filter(has_text='Labor').first.get_attribute('href')
            s.goto(self.url.removesuffix('/kalender') + art if art.startswith('/') else self.url + '/einstellungen' + art)
            s.wait_for_load_state()
            wahl = s.locator('select[name=platz]')
            s.evaluate("document.querySelectorAll('details').forEach(d => { if (d.querySelector('select[name=platz]')) d.open = true; })")
            expect(wahl).to_be_visible()
            satz = s.locator('[data-kal-probetext=bedarf]')
            expect(satz).to_contain_text('Frei ist eine Zeit nur, wenn am Arbeitsplatz „Labor“ jemand eingeteilt ist.')
            wahl.scroll_into_view_if_needed()
            self.bild(s, f'arbeitsplatz-wahl-{breite}')
            wahl.select_option(label='Empfang')
            expect(satz).to_contain_text('niemand eingeteilt')
            wahl.select_option(label='keiner')
            expect(satz).to_contain_text('Bitte mindestens eine Person oder einen Arbeitsplatz wählen.')
            self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth'), breite)
            s.goto(self.url + '/einstellungen?person=neu#person')
            expect(s.get_by_text('Wer bekommt Termine?')).to_be_visible()
            expect(personen.locator('> summary > span.muted')).to_be_visible(visible=breite > 760)      # am Handy ragte er aus der Karte
            self.bild(s, f'arbeitsplatz-personen-{breite}')
            self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth'), breite)
            s.goto(self.url + '/')
            self.bild(s, f'arbeitsplatz-tag-{breite}')
            s.goto(self.url + '/woche')
            self.bild(s, f'arbeitsplatz-woche-{breite}')
            self.assertEqual(self.fehler, [])
            s.close()


if __name__ == '__main__':
    unittest.main()
