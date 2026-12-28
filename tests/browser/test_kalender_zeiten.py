"""Kalender, andere Terminzeiten: nach dem Urlaub, an einem Tag, Pausen, unterbesetzt; Personen und Geräte, Abgeben; Satz mit Zahlen beim Tippen, Handy, ohne Skript.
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
            zeilen = s.locator('#zeiten .kal-plaene > li')
            expect(zeilen).to_have_count(3)
            expect(zeilen.nth(0)).to_contain_text('Mi 20. Januar')
            expect(zeilen.nth(1)).to_contain_text('Nächstes Mal: Mo 22. bis Fr 26. Februar.')
            expect(zeilen.nth(2)).to_contain_text('gilt heute')
            self.bild(s, f'zeiten-liste-{breite}')
            # Drei Klicks und Tippen: Die Felder stehen mit den gewohnten Zeiten da, der Satz rechnet mit
            s.get_by_role('link', name='Andere Zeiten').click()
            expect(s.get_by_text('Wann gelten die anderen Zeiten?')).to_be_visible()
            self.bild(s, f'zeiten-wahl-{breite}')
            s.get_by_role('link', name='am Quartalsende', exact=True).click()
            self.assertEqual(s.get_by_label('Mittwoch', exact=True).input_value(), '08:00–09:00')
            s.wait_for_load_state()          # erst dann hört das Skript auf das Tippen (unter Last tippte der Test vorher)
            satz = s.locator('#zeile .kal-probe')
            expect(satz).to_contain_text('Nächstes Mal: Mo 22. bis Mi 31. März.')
            s.get_by_label('Mittwoch', exact=True).fill('8-10')
            expect(satz).to_contain_text('Das sind 72 Termine in der Woche statt 60.')
            s.locator('#zeile [name=zahl]').fill('2')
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
            expect(s.locator('.kal-tag .kal-z.frei')).to_have_count(frei + 12)
            self.bild(s, f'tag-andere-{breite}')
            s.get_by_role('button', name='Wieder wie immer').click()
            expect(s.locator('.kal-sperre')).to_have_count(0)
            expect(s.locator('.kal-tag .kal-z.frei')).to_have_count(frei)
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
                felder = s.evaluate('Array.from(document.querySelectorAll(".kal-wotage input")).map(e => e.clientWidth)')
                self.assertTrue(all(b > 110 for b in felder), f'{pfad} bei {breite} px: Felder breit genug')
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
        online.expect(s.locator('#zeiten .kal-plaene')).to_contain_text('Ab 1. März jede Woche')
        s.goto(self.url + '/?tag=2027-01-13')
        s.locator('#andere > summary').click()
        s.fill('[name="zeiten[akut]"]', '')
        s.locator('#andere button').click()
        online.expect(s.locator('.kal-sperre')).to_contain_text('Akuttermin keine (sonst 08:00–09:00)')


@unittest.skipUnless(online.sync_playwright and online.shutil.which('php'), 'Playwright oder php fehlt')
class KalenderZusammen(unittest.TestCase):
    """Verzug, Tagessperre, Unterbesetzt und „Online buchbar“ am selben Tag: höchstens zwei Streifen offen, nichts verdeckt den anderen."""
    seite = online.KalenderOnline.seite
    bild = online.KalenderOnline.bild
    setUp = KalenderZeiten.setUp

    def test_hoechstens_zwei_streifen(self):
        expect = online.expect
        s = self.seite(1440)
        s.locator('summary', has_text='Wir liegen zurück').click()
        s.locator('.kal-verzug-wahl button[value="15"]').click()
        expect(s.locator('.kal-verzug')).to_be_visible()
        s.locator('.kal-unten button', has_text='Unterbesetzt').click()
        expect(s.locator('.kal-tag')).to_contain_text('Unterbesetzt: ')
        s.locator('.kal-sperren button').click()
        expect(s.locator('.kal-tag')).to_contain_text('Für neue Termine gesperrt')
        s.close()
        for breite in (1440, 1280, 390):
            s = self.seite(breite)
            offen = s.locator('.kal-tag :is(.kal-verzug, .kal-sperre, .kal-online):visible')
            expect(offen).to_have_count(2)
            expect(offen.nth(0)).to_contain_text('Minuten Verzug')
            expect(offen.nth(1)).to_contain_text('Für neue Termine gesperrt')
            zu = s.locator('.kal-tag .kal-streifen-zu')
            expect(zu).to_have_count(2)
            expect(zu.nth(0).locator('summary')).to_contain_text('Unterbesetzt')
            expect(zu.nth(1).locator('summary')).to_contain_text('Online buchbar')
            self.bild(s, f'streifen-{breite}')
            zu.nth(1).locator('summary').click()
            expect(zu.nth(1).get_by_role('button', name='Anhalten')).to_be_visible()
            self.assertEqual(self.fehler, [])
            s.close()

    def test_eine_zeile_fuehrt_zu_online_buchen(self):
        """Beim Akuttermin gibt es „Online buchen“ nur einmal: Die Zeile unter der Terminart öffnet den Bereich mit einem Klick."""
        for breite in (1440, 390):
            s = self.seite(breite, '/einstellungen?art=akut#zeiten')
            zeile = s.locator('#zeiten a.kal-mehr#absagen')
            online.expect(zeile).to_contain_text('Online buchen und absagen')
            zeile.click()
            online.expect(s.locator('#online').get_by_text('Wenn Patienten absagen oder verschieben')).to_be_visible()
            self.assertEqual(self.fehler, [])
            s.close()

    def test_bitte_sagen_steht_ueber_dem_knopf(self):
        """Die Vorbereitung bleibt beim Vergeben im Bild, auch wenn die Karte länger ist als das Fenster."""
        s = self.seite(1440, '/einstellungen')
        s.locator('#zeiten').get_by_role('link', name='Check-up', exact=True).click()
        art = s.url.split('art=')[1].split('#')[0].split('&')[0]
        s.locator('#name > summary').click()
        s.locator('#name [name=vorbereitung]').fill('Bitte Vorbefunde mitbringen.')
        s.locator('#name').get_by_role('button', name='Speichern').click()
        online.expect(s.locator('p.notice').first).to_be_visible()
        s.close()
        for breite in (1440, 1280, 390):
            s = self.seite(breite, '/vergeben?art=' + art)
            satz = s.locator('.kal-fuss .kal-sagen')
            online.expect(satz).to_contain_text('Bitte sagen: Bitte Vorbefunde mitbringen.')
            lage = satz.bounding_box()
            self.assertLess(lage['y'] + lage['height'], 1000 if breite > 600 else 844 - 62, 'im Bild')
            self.bild(s, f'sagen-{breite}')
            s.close()


@unittest.skipUnless(online.sync_playwright and online.shutil.which('php'), 'Playwright oder php fehlt')
class KalenderPersonen(unittest.TestCase):
    """Personen und Geräte, freie Zeiten abgeben. Vorschau mit VORSCHAU_KALENDER_PERSONEN=1: Dr. Beispiel, Dr. Muster, MFA (zwei gleichzeitig), Ultraschall."""
    seite = online.KalenderOnline.seite
    bild = online.KalenderOnline.bild
    leer = False

    def setUp(self):
        os.environ.pop('VORSCHAU_KALENDER_ALLTAG', None)
        os.environ['VORSCHAU_KALENDER_PERSONEN'] = '1'
        self.addCleanup(os.environ.pop, 'VORSCHAU_KALENDER_PERSONEN', None)
        online.KalenderOnline.setUp(self)

    def test_personen(self):
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite, '/einstellungen#personen')
            liste = s.locator('.kal-personen > li')
            expect(liste).to_have_count(4)
            expect(liste.nth(0)).to_contain_text('Konto Dr. med. Erika Beispiel')
            self.bild(s, f'personen-{breite}', False)
            s.get_by_role('link', name='Person oder Gerät hinzufügen').last.click()
            expect(s.get_by_text('Dann gilt Urlaub aus dem Modul Personal auch hier.')).to_be_visible()
            self.bild(s, f'personen-neu-{breite}', False)
            s.locator('#person').get_by_label('Name').fill(f'Raum {breite}')
            s.locator('#person').get_by_text('Raum oder Gerät', exact=True).click()
            s.locator('#person').get_by_role('button', name='Hinzufügen', exact=True).click()
            expect(liste).to_have_count(5)
            s.get_by_role('button', name=f'Raum {breite} löschen').click()
            s.locator('.loeschen-frage').get_by_role('button', name='Ja').click()
            expect(liste).to_have_count(4)
            # An der Terminart: Der Satz rechnet beim Antippen mit
            s.goto(self.url + '/einstellungen?art=akut&mehr=braucht#braucht')
            satz = s.locator('#braucht .kal-probe')
            expect(satz).to_contain_text('Akuttermin geht gleichzeitig mit')
            s.locator('#braucht').get_by_text('Dr. Muster', exact=True).click()
            s.locator('#braucht').get_by_text('Dr. Beispiel', exact=True).click()
            expect(satz.locator('.kal-probefehler')).to_have_text('Bitte mindestens eine Person oder einen Arbeitsplatz wählen.')
            s.locator('#braucht').get_by_text('Dr. Muster', exact=True).click()
            expect(satz).to_contain_text('Akuttermin und Impfung brauchen beide Dr. Muster: Sie werden nie gleichzeitig vergeben.')
            self.bild(s, f'braucht-{breite}')
            self.assertEqual(self.fehler, [])
            s.close()

    def test_abgeben_und_bei_wem(self):
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite, '/einstellungen')
            s.locator('#zeiten').get_by_role('link', name='Impfung', exact=True).click()
            s.locator('#abgeben > summary').click()
            satz = s.locator('#abgeben .kal-probe')
            expect(satz).to_contain_text('nur für Termine „Impfung“.')
            s.select_option('#abgeben [name=reserve_tage]', '')
            expect(satz).to_have_text('Diese Zeiten bleiben immer nur für Termine „Impfung“.')
            expect(s.locator('#abgeben .kal-wer-wahl')).to_be_hidden()
            s.select_option('#abgeben [name=reserve_tage]', '1')
            expect(s.locator('#abgeben .kal-wer-wahl')).to_be_visible()
            expect(satz).to_contain_text('Do 14. Januar: 12 Zeiten bleiben bis Di 12. Januar')
            self.bild(s, f'abgeben-{breite}')
            # Übermorgen (Do 14.01.) fehlt Dr. Muster laut Personal; heute sind beide da
            s.goto(self.url + '/')
            self.bild(s, f'tag-personen-{breite}')
            expect(s.locator('.kal-bei').first).to_be_visible()
            s.goto(self.url + '/woche')
            self.bild(s, f'woche-personen-{breite}')
            s.goto(self.url + '/vergeben?art=akut')
            bei = s.locator('.kal-beiwem')
            expect(bei).to_contain_text('egal')
            bei.get_by_role('link', name='Dr. Muster').click()
            expect(s.locator('input[name=bei]')).to_have_value('2')
            self.bild(s, f'vergeben-bei-{breite}')
            self.assertEqual(self.fehler, [])
            s.close()

    def test_tablet(self):
        for breite in (768, 1024):
            for pfad in ('/einstellungen?person=neu', '/einstellungen?art=akut&mehr=braucht', '/', '/woche', '/vergeben?art=akut'):
                s = self.seite(breite, pfad)
                self.assertTrue(s.evaluate('document.documentElement.scrollWidth <= innerWidth'), f'{pfad} bei {breite} px')
                s.close()


if __name__ == '__main__':
    unittest.main()
