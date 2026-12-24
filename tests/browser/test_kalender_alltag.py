"""Kalender im Alltag: Zeit sperren und freigeben, Luft vergeben, „Warum nicht online?“, Uhrzeit der Freigabe.
Vorschau mit nachgestellter Homepage (VORSCHAU_KALENDER_ONLINE=1, VORSCHAU_KALENDER_ALLTAG=1). Nur erfundene Daten; Dienstag, 12.01.2027, 09:40 Uhr."""
import os
import re
import unittest

from tests.browser import test_kalender_online as online


@unittest.skipUnless(online.sync_playwright and online.shutil.which('php'), 'Playwright oder php fehlt')
class KalenderAlltag(unittest.TestCase):
    seite = online.KalenderOnline.seite
    bild = online.KalenderOnline.bild

    def setUp(self):
        os.environ['VORSCHAU_KALENDER_ALLTAG'] = '1'
        self.addCleanup(os.environ.pop, 'VORSCHAU_KALENDER_ALLTAG', None)
        online.KalenderOnline.setUp(self)

    def test_sperren_und_freigeben(self):
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite, '/?tag=2027-01-15')
            frei = s.locator('.kal-tag .kal-z.frei').count()
            zeile = s.locator('.kal-tag .kal-z.frei', has=s.locator('.kal-uhr', has_text='10:20'))
            zeile.locator('summary[title="Mehr"]').click()
            zeile.get_by_role('link', name='Zeit sperren').click()
            expect(s.locator('#sperren')).to_be_visible()
            self.assertEqual([s.input_value('[name=von]'), s.input_value('[name=bis]')], ['10:20', '10:25'])
            expect(s.locator('[name=bis_tag]')).to_be_hidden()
            s.click('label:has([name=wie][value=woche])')
            expect(s.locator('[name=bis_tag]')).to_be_visible()
            s.click('label:has([name=wie][value=einmal])')
            # Vorschlag antippen, noch einmal: wieder weg
            s.click('[data-kal-grund=Pause]')
            self.assertEqual(s.input_value('[name=grund]'), 'Pause')
            s.click('[data-kal-grund=Pause]')
            self.assertEqual(s.input_value('[name=grund]'), '')
            s.click('[data-kal-grund=Hausbesuch]')
            # Verkehrt herum: Der Fehler steht schon vor dem Klick da
            s.fill('[name=bis]', '10:00')
            expect(s.locator('[data-kal-lage].fehler')).to_be_visible()
            s.fill('[name=bis]', '10:40')
            expect(s.locator('[data-kal-lage]')).to_be_hidden()
            self.bild(s, f'sperren-formular-{breite}')
            s.click('.kal-zsperre button.primary')
            expect(s.locator('.kal-z.gesperrt')).to_have_count(1 + s.locator('.kal-naechster .kal-z.gesperrt').count())
            expect(s.locator('.kal-tag .kal-z.gesperrt')).to_contain_text('Gesperrt bis 10:40 Hausbesuch')
            self.assertEqual(s.locator('.kal-tag .kal-z.frei').count(), frei - 4)
            # „Rückgängig“ und noch einmal sperren, dann mit einem Klick freigeben
            s.click('form.rueck button')
            expect(s.locator('.kal-tag .kal-z.gesperrt')).to_have_count(0)
            s.goto(self.url + '/?tag=2027-01-15&sperren=10:20-10:40')
            s.click('.kal-zsperre button.primary')
            s.click('.kal-tag .kal-z.gesperrt button:has-text("Freigeben")')
            expect(s.locator('.kal-tag .kal-z.gesperrt')).to_have_count(0)
            self.assertEqual(s.locator('.kal-tag .kal-z.frei').count(), frei)
            self.assertEqual(self.fehler, [])
            s.close()

    def test_jede_woche_aus_der_woche(self):
        expect = online.expect
        s = self.seite(1440, '/woche')
        self.assertEqual(s.locator('.kal-wblock .sperre').count(), 2)
        s.locator('.kal-wspalte', has_text='Fr 15.01.').locator('.kal-wmenue summary').click()
        s.locator('.kal-wmenue[open]').get_by_role('link', name='Zeit sperren').click()
        s.fill('[name=von]', '10:00')
        s.fill('[name=bis]', '10:15')
        s.click('label:has([name=wie][value=woche])')
        s.click('.kal-zsperre button.primary')
        expect(s).to_have_url(re.compile('/woche'))
        expect(s.locator('.kal-wblock .sperre')).to_have_count(3)
        zuviel = s.evaluate('Math.max(...[...document.querySelectorAll(".kal-wblock small")].map(e => e.scrollWidth - e.parentNode.clientWidth))')
        self.assertLessEqual(zuviel, 1, 'kurze Worte passen in ihr Kästchen')
        s.goto(self.url + '/woche?tag=2027-01-22')
        self.assertEqual(s.locator('.kal-wspalte', has_text='Fr 22.01.').locator('.sperre').count(), 1)
        # Dieser Freitag wird ausgenommen, der nächste bleibt gesperrt
        s.goto(self.url + '/?tag=2027-01-15')
        s.click('.kal-tag .kal-z.gesperrt summary')
        s.click('button:has-text("Nur am Fr 15.01.")')
        expect(s.locator('.kal-tag .kal-z.gesperrt')).to_have_count(0)
        s.goto(self.url + '/einstellungen#zeiten')
        expect(s.locator('.kal-sperrliste')).to_contain_text('nicht am Fr 15.01.')
        s.locator('.kal-sperrliste li', has_text='Jeden Freitag').locator('button').click()
        expect(s.locator('.kal-sperrliste')).not_to_contain_text('Jeden Freitag')
        expect(s.locator('form.rueck')).to_be_visible()
        self.assertEqual(self.fehler, [])

    def test_angebotene_zeit_sperren(self):
        """Solange die Homepage nicht bestätigt, steht an der Sperre, was noch gebucht werden kann."""
        expect = online.expect
        s = self.seite(1440)
        angebot = [x.inner_text() for x in s.locator('.kal-tag .kal-z.online .kal-uhr').all()]
        self.still.touch()
        s.goto(self.url + f'/?sperren={angebot[0]}-10:55')
        expect(s.locator('[data-kal-lage]')).to_contain_text('stehen gerade online und werden zurückgeholt')
        s.click('.kal-zsperre button.primary')
        expect(s.locator('.kal-tag .kal-draussen')).to_contain_text('können noch online gebucht werden, längstens bis')
        self.still.unlink()
        s.goto(self.url + '/')
        s.goto(self.url + '/')
        expect(s.locator('.kal-tag .kal-draussen')).to_have_count(0)
        expect(s.locator('.kal-tag .kal-z.gesperrt')).to_have_count(1)

    def test_luft_und_warum(self):
        expect = online.expect
        s = self.seite(1440)
        luft = s.locator('.kal-tag .kal-z.frei', has_text='Luft')
        expect(luft).to_have_count(2)
        warum = s.locator('.kal-tag .kal-warum').first
        expect(warum.locator('summary')).to_have_text('bleibt fürs Team')
        self.assertIn('Online geht nur', warum.locator('summary').get_attribute('title'))
        warum.locator('summary').click()
        expect(warum.locator('p')).to_be_visible()
        expect(warum.get_by_role('link', name='Einstellung ansehen')).to_be_visible()
        s.keyboard.press('Escape')
        expect(warum.locator('p')).to_be_hidden()
        # Ohne den Haken bleibt die Luft frei; mit Haken ist es ein gewöhnlicher Termin
        luft.first.get_by_role('link', name='Trotzdem').click()
        s.click('button:has-text("Von Hand")')
        s.fill('.ph-hand [name=nachname]', 'Beispiel')
        s.fill('.ph-hand [name=vorname]', 'Paula')
        s.fill('.ph-hand [name=geburtsdatum]', '01.02.1980')
        s.click('.ph-hand button:has-text("Übernehmen")')
        frage = s.locator('.kal-warn input[type=checkbox]')
        expect(s.locator('.kal-warn')).to_contain_text('Diese Zeit soll als Luft frei bleiben.')
        expect(frage).not_to_be_checked()
        self.bild(s, 'luft-vergeben')
        frage.check()
        s.click('button:has-text("Termin vergeben")')
        expect(s.locator('.kal-tag .kal-z.termin, .kal-tag .kal-z:not(.frei)', has_text='Beispiel, Paula').filter(has_text='10:25')).to_have_count(1)
        expect(s.locator('.kal-tag .kal-z.frei', has_text='Luft')).to_have_count(1)
        self.assertEqual(self.fehler, [])

    def test_einstellungen(self):
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite, '/einstellungen#zeiten')
            expect(s.locator('[data-kal-luft-text="5"]')).to_contain_text('2 davon Luft (10:25, 10:55)')
            s.fill('[data-kal-luft]', '3')
            expect(s.locator('[data-kal-luft-text="3"]')).to_be_visible()
            expect(s.locator('[data-kal-luft-text="5"]')).to_be_hidden()
            s.locator('[name=luft_an]').uncheck()
            expect(s.locator('[data-kal-luft]')).to_be_hidden()
            self.bild(s, f'einst-zeiten-{breite}')
            s.goto(self.url + '/einstellungen#online')
            s.reload()
            expect(s.locator('[name=freigabe][value=abend]')).to_be_checked()
            s.fill('[name=freigabe_tag]', '06:30')
            expect(s.locator('[name=freigabe][value=tag]')).to_be_checked()
            s.locator('#online form.kal-online-form button:has-text("Speichern")').click()
            expect(s.locator('p.notice').first).to_be_visible()
            self.assertEqual(s.input_value('[name=freigabe_tag]'), '06:30')
            expect(s.locator('[name=freigabe][value=tag]')).to_be_checked()
            s.goto(self.url + '/?tag=2027-01-13')
            expect(s.locator('.kal-tag .kal-warum summary', has_text='ab morgen 6:30 Uhr online').first).to_be_visible()
            s.goto(self.url + '/einstellungen#online')
            s.reload()
            s.fill('[name=freigabe_abend]', '18:00')
            s.locator('#online form.kal-online-form button:has-text("Speichern")').click()
            expect(s.locator('p.notice').first).to_be_visible()
            self.assertEqual(self.fehler, [])
            s.close()


if __name__ == '__main__':
    unittest.main()
