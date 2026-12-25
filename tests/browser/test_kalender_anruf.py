"""Kalender: automatischer Anruf vor dem Termin – Einstellungen mit Probeanruf, Zustimmung am Termin und beim Vergeben, Stände in der Tagesliste, „Bitte klären“.
Vorschau (scripts/modul-vorschau, init-kalender-anruf.php). BILDER=<Ordner> legt Bilder ab. Nur erfundene Daten; Dienstag, 12.01.2027, 09:40 Uhr."""
import os
import subprocess
import unittest

try:
    from playwright.sync_api import expect
except ImportError:
    expect = None

from tests.browser import test_kalender_online as online


class KalenderAnruf(online.KalenderOnline):
    def anlegen(self, env):
        for skript in ('init-kalender-erinnern.php', 'init-kalender-anruf.php'):
            r = subprocess.run(['php', '-d', 'date.timezone=Europe/Berlin', f'scripts/modul-vorschau/{skript}'], cwd=online.ROOT, env=env, capture_output=True, text=True)
            self.assertEqual((r.returncode, r.stderr), (0, ''), r.stdout[-800:])

    def bild(self, s, name):
        self.assertTrue(s.evaluate('document.documentElement.scrollWidth <= innerWidth'), f'{name} läuft über')
        if os.environ.get('BILDER'):
            s.wait_for_timeout(250)
            s.screenshot(path=f"{os.environ['BILDER']}/anruf-{name}.png", full_page=True)

    def test_einstellungen(self):
        for breite in (1400, 390):
            s = self.seite(breite, '/einstellungen#erinnerung')
            f = s.locator('#anrufe')
            expect(f.get_by_label('Anrufen, wenn SMS und E-Mail nicht gehen')).to_be_checked()
            expect(f.get_by_text('Läuft.', exact=True)).to_be_visible()
            f.scroll_into_view_if_needed()
            self.bild(s, f'einstellungen-{breite}')
        f.locator('select[name=nummer]').select_option('202')
        f.get_by_role('button', name='Probe anrufen').click()
        expect(s.get_by_text('Ihr Telefon 202 klingelt', exact=False)).to_be_visible()
        f = s.locator('#anrufe')
        f.get_by_label('Anrufen, wenn SMS und E-Mail nicht gehen').uncheck()
        expect(f.get_by_text('Wie oft, wenn niemand abhebt?')).to_be_hidden()
        f.get_by_role('button', name='Speichern').click()
        expect(s.get_by_text('Es wird niemand mehr angerufen.')).to_be_visible()

    def test_tagesliste(self):
        for breite in (1400, 390):
            s = self.seite(breite, '/?tag=2027-01-13')
            for text in ('Darf automatisch angerufen werden?', 'wird heute ab 9 Uhr angerufen', 'hat am Telefon bestätigt',
                         'möchte einen anderen Termin', 'angerufen, nicht erreicht'):
                expect(s.locator('small', has_text=text).first).to_be_visible()
            self.bild(s, f'tag-{breite}')
        expect(s.locator('#klaeren')).to_contain_text('Bitte zurückrufen.')

    def test_zustimmung(self):
        s = self.seite(1400, '/?tag=2027-01-13')
        z = s.locator('.kal-z', has_text='Festnetz').first
        z.locator('summary[aria-label], summary[title]').last.click()
        z.get_by_role('button', name='Darf automatisch angerufen werden').click()
        expect(s.get_by_text('Vermerkt. Der Patient darf automatisch angerufen werden.')).to_be_visible()
        expect(s.locator('.kal-z', has_text='Festnetz').first).to_contain_text('angerufen')


# Nur die eigenen Prüfungen, nicht noch einmal die der Oberklasse
for _n in [n for n in dir(online.KalenderOnline) if n.startswith('test_')]:
    setattr(KalenderAnruf, _n, None)

if __name__ == '__main__':
    unittest.main()
