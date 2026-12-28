"""Kalender: weitere Terminarten online, Frage vor der Buchung, „Patient wählt selbst“ und die Seite „Terminlinks“.
Vorschau mit nachgestellter Homepage (scripts/modul-vorschau, init-kalender-links.php). BILDER=<Ordner> legt Bilder ab. Nur erfundene Daten; Dienstag, 12.01.2027, 09:40 Uhr."""
import contextlib
import os
import subprocess
import unittest
from pathlib import Path

try:
    from playwright.sync_api import expect
except ImportError:
    expect = None

from tests.browser import test_kalender_online as online


class KalenderLinks(online.KalenderOnline):
    """Dieselbe Vorschau wie „Online buchen“, dazu die Terminart „Blutabnahme“ nur mit Terminlink."""

    def anlegen(self, env):
        for skript in ('init-kalender-erinnern.php', 'init-kalender-links.php'):
            r = subprocess.run(['php', '-d', 'date.timezone=Europe/Berlin', f'scripts/modul-vorschau/{skript}'], cwd=online.ROOT, env=env, capture_output=True, text=True)
            self.assertEqual((r.returncode, r.stderr), (0, ''), r.stdout[-800:])

    def bild(self, s, name, ganz=True):
        breit = s.evaluate('''[...document.querySelectorAll("main *")].filter(e => e.getBoundingClientRect().right > innerWidth + 1
            && !e.closest(".start-tools, .vg-chips, table")).map(e => e.outerHTML.slice(0, 120))''')
        self.assertTrue(s.evaluate('document.documentElement.scrollWidth <= innerWidth'), f'{name}: läuft über {breit[:3]}')
        if os.environ.get('BILDER'):
            s.wait_for_timeout(250)
            s.screenshot(path=f"{os.environ['BILDER']}/team-{name}.png", full_page=ganz)

    def art(self):
        with contextlib.closing(online.sqlite3.connect(Path(self.tmp) / 'kalender/kalender.db')) as db:
            return db.execute("SELECT kennung FROM terminarten WHERE name = 'Blutabnahme'").fetchone()[0]

    def test_einstellen(self):
        for breite in (1280, 390):
            s = self.seite(breite, f'/einstellungen?art={self.art()}&mehr=absagen#absagen')
            f = s.locator('form.kal-onlineart')
            expect(f.get_by_text('Auf der Homepage steht davon nichts.')).to_be_visible()
            expect(f.get_by_label('Name auf der Homepage')).to_be_hidden()
            self.bild(s, f'art-link-{breite}')
            f.get_by_text('Für alle auf der Homepage').click()
            expect(f.get_by_label('Name auf der Homepage')).to_be_visible()
            expect(f.get_by_text('höchstens 2 je halbem Tag')).to_be_hidden()
            satz = f.locator('[data-kal-onlinezahl]')
            vom_server = satz.inner_text()
            self.assertRegex(vom_server, r'^In den nächsten 6 Wochen sind \d+ Zeiten frei: \d+ gehen online, \d+ bleiben bei Ihnen\.$')
            f.get_by_label('Buchbar').select_option('90')
            self.assertRegex(satz.inner_text(), r'^In den nächsten 3 Monaten sind \d+ Zeiten frei: ')
            f.get_by_label('Buchbar').select_option('42')
            self.assertEqual(satz.inner_text(), vom_server, 'Skript und Server rechnen gleich')
            f.get_by_text('jede dritte Zeit').click()
            self.assertNotEqual(satz.inner_text(), vom_server)
            self.bild(s, f'art-alle-{breite}')
            f.get_by_text('Aus', exact=True).click()
            expect(f.get_by_text('Diese Termine vergeben nur Sie.')).to_be_visible()
            expect(f.get_by_label('Buchbar')).to_be_hidden()
            self.assertEqual(self.fehler, [])
            s.close()

    def test_frage(self):
        for breite in (1280, 390):
            s = self.seite(breite, '/einstellungen?mehr=frage#frage')
            f = s.locator('form.kal-frageform')
            expect(f.get_by_text('Am besten keine Frage')).to_be_visible()
            expect(f.get_by_label('Ja/Nein-Frage')).to_be_hidden()
            f.get_by_text('Vor der Buchung eine Frage stellen').click()
            f.locator('.kal-vorschlaege button').first.click()
            self.assertNotEqual(f.get_by_label('Ja/Nein-Frage').input_value(), '')
            f.get_by_label('Hinweis bei der anderen Antwort').fill('Bitte rufen Sie uns an.')
            expect(f.locator('[data-kal-fragesatz]')).to_contain_text('antippt, sieht: „Bitte rufen Sie uns an.“ und kann diesen Termin nicht online buchen.')
            self.bild(s, f'frage-{breite}')
            self.assertEqual(self.fehler, [])
            s.close()

    def test_liste_mit_schaltern(self):
        """Alle Terminarten auf einen Blick; einschalten mit einem Klick, höchstens mit einer Rückfrage zur Sperre in T2med."""
        for breite in (1280, 390):
            s = self.seite(breite, f'/einstellungen?art={self.art()}')
            liste = s.locator('.kal-artliste')
            expect(liste.locator('li:not(.kopf)')).not_to_have_count(0)
            self.bild(s, f'liste-{breite}')
            if (aus := liste.get_by_label('Blutabnahme am Telefon ausschalten')).count():
                aus.click()
                expect(liste.get_by_label('Blutabnahme am Telefon einschalten')).to_be_visible()
            liste.get_by_label('Blutabnahme am Telefon einschalten').click()
            ja = liste.get_by_role('button', name='Ja, sind gesperrt: einschalten')
            aus = liste.get_by_label('Blutabnahme am Telefon ausschalten')
            expect(ja.or_(aus).first).to_be_visible()
            if ja.count():
                self.bild(s, f'liste-frage-{breite}')
                ja.click()
            expect(aus).to_be_visible()
            self.bild(s, f'liste-an-{breite}')
            s.goto(self.url + f'/einstellungen?art={self.art()}#telefonmenue')
            self.bild(s, f'telefon-{breite}')
            self.assertEqual(self.fehler, [])
            s.close()

    def waehlen(self, s, name):
        s.locator('.pk-platz input[type=search]').fill(name)
        s.locator('.pk-platz').get_by_text(name).first.click()
        s.locator('.pk-platz .patient-karte strong', has_text=name).wait_for()

    def test_patient_waehlt_selbst(self):
        for breite in (1280, 390):
            s = self.seite(breite, f'/vergeben?art={self.art()}')
            knopf, grund = s.locator('[data-kal-link]'), s.locator('[data-kal-linkgrund]')
            expect(knopf).to_be_hidden()
            self.bild(s, f'vergeben-zu-{breite}')
            s.get_by_text('in 6 Wochen').or_(s.get_by_text('6 Wochen', exact=True)).first.click()
            s.get_by_text('Patient wählt selbst').click()
            expect(knopf).to_be_disabled()
            expect(grund).to_have_text('Bitte zuerst den Patienten wählen.')
            # „Bis wann“ rechnet mit: spätere Tage, weniger Zeiten; eine Wahl hinter dem buchbaren Zeitraum gibt es nicht
            ab = s.get_by_role('combobox', name='Frühestens')      # „Mehrere Termine“ hat ein Zahlenfeld „frühestens später“
            self.assertEqual(ab.locator('option').last.inner_text(), 'in 4 Wochen')
            ab.select_option('0')
            alle = s.locator('[data-kal-frei]').inner_text()
            ab.select_option('28')
            self.assertNotEqual(s.locator('[data-kal-frei]').inner_text(), alle)
            self.waehlen(s, 'Udo' if breite > 600 else 'Lena')
            expect(knopf).to_be_enabled()
            expect(grund).to_be_hidden()
            self.bild(s, f'vergeben-auf-{breite}')
            # Mit der Tastatur steht der Knopf mit dem Fokus nie unter der Leiste am unteren Rand; grün ist nur „Link schicken“
            s.locator('button.kal-los').focus()
            for wo in ('button.kal-los', '.kal-selbst > summary', '.kal-selbst select', '[data-kal-link]'):
                s.wait_for_timeout(150)      # der Browser rollt nach dem Fokus
                self.assertTrue(s.evaluate('''q => { const e = document.querySelector(q), r = e.getBoundingClientRect();
                    return e === document.activeElement && e.contains(document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2)); }''', wo), f'{breite}: {wo}')
                s.keyboard.press('Tab')
            self.assertEqual(s.locator('button.kal-los').evaluate('e => getComputedStyle(e).backgroundColor'), 'rgb(255, 255, 255)')
            # Eine getippte Nummer gilt erst, wenn der Kalender sie gesehen hat
            s.locator('[data-kal-handy]').fill('0151')
            expect(knopf).to_be_disabled()
            s.locator('[data-kal-handy]').fill('')
            s.locator('[data-kal-handy]').blur()
            self.waehlen_neu(s)
            self.assertEqual(self.fehler, [])
            s.close()

    def waehlen_neu(self, s):
        """Max hat schon einen Link: Es steht da, bis wann er gilt, und der Knopf heißt anders. Ein neuer ersetzt ihn."""
        s.goto(s.url.split('#')[0])
        s.locator('.pk-platz .patient-karte .pk-weg').click()
        self.waehlen(s, 'Max')
        s.get_by_text('Patient wählt selbst').click()
        expect(s.locator('[data-kal-linkgrund]')).to_have_text('Ein Link ist schon unterwegs, gültig bis So 24.01.')
        knopf = s.get_by_role('button', name='Neuen Link schicken')
        expect(knopf).to_be_enabled()
        if s.viewport_size['width'] < 600:
            knopf.click()
            expect(s.get_by_text('Terminlink wird gleich verschickt')).to_have_count(1)
            expect(s.get_by_text('1 Terminlink unterwegs')).to_be_visible()
            self.bild(s, 'geschickt-390')
            s.get_by_role('button', name='Rückgängig').click()
            expect(s.get_by_text('Zurückgenommen.')).to_be_visible()

    def test_links_und_klaeren(self):
        for breite in (1280, 390):
            s = self.seite(breite)
            expect(s.get_by_text('hat den Terminlink nicht benutzt')).to_be_visible()
            expect(s.get_by_text('1 Terminlink unterwegs')).to_be_visible()
            self.bild(s, f'klaeren-{breite}')
            s.get_by_text('1 Terminlink unterwegs').click()
            expect(s.get_by_role('heading', name='Unterwegs')).to_be_visible()
            self.bild(s, f'links-{breite}')
            s.close()
        s = self.seite(1280, '/links')
        s.get_by_role('button', name='Zurückziehen').click()
        s.get_by_role('button', name='Ja').or_(s.locator('.frage-ja, [data-ja]')).first.click()
        expect(s.get_by_text('Terminlink zurückgezogen.')).to_be_visible()
        s.goto(self.url + '/')
        s.get_by_role('listitem').filter(has_text='hat den Terminlink nicht benutzt').get_by_role('button', name='Erledigt').click()
        expect(s.get_by_text('hat den Terminlink nicht benutzt')).to_have_count(0)
        self.assertEqual(self.fehler, [])


# Nur die eigenen Prüfungen, nicht noch einmal die der Oberklasse
for _name in [n for n in dir(online.KalenderOnline) if n.startswith('test_')]:
    setattr(KalenderLinks, _name, None)
KalenderOnline = None

if __name__ == '__main__':
    unittest.main()
