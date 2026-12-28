"""„Patient wählt selbst“ am Anliegen im echten Browser (Chromium über Playwright): Modul Telefon mit nachgestelltem Terminlink des Kalenders (Angebot „link“, Aktionen
„link“, „link-zurueck“, „stand“ und die Standdateien links/), Formate aus modules/telefon/tests/kalenderlink-beispiel.json. Erfundene Daten.
Ohne Playwright übersprungen. Aufruf: python3 -B -m unittest -v tests/browser/test_terminlink_anliegen.py
Mit PRAXISHERZ_BILDER=<Ordner> entstehen dabei Bilder bei 1440 und 390 px."""
import datetime
import json
import os
import pathlib
import shutil
import sys
import time
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
import test_termin_anliegen as vorlage  # noqa: E402

BEISPIEL = json.loads((vorlage.ROOT / 'modules/telefon/tests/kalenderlink-beispiel.json').read_text())
BIS = datetime.date.today() + datetime.timedelta(days=14)
TAG = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'][BIS.weekday()] + BIS.strftime(' %d.%m.')


@unittest.skipUnless(vorlage.sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Terminlink(unittest.TestCase):
    # Vorschau, Anliegen und kleine Hilfen von dort (nicht geerbt, sonst liefen auch dessen Abläufe noch einmal)
    for _n in ('setUpClass', 'tearDownClass', 'php', 'seite', 'anliegen', 'ort', 'oeffnen', 'zeiten', 'gruene', 'termine'):
        locals()[_n] = vars(vorlage.TerminAmAnliegen)[_n]

    def setUp(self):
        vorlage.TerminAmAnliegen.setUp(self)
        for f in pathlib.Path(self.tmp).glob('telefon/kalenderlinks.json'):
            f.unlink()
        self.fassung = 0
        self.gesendet = []
        self.sms = 'wartet'
        self.wie = ''

    def melden(self, kennung, **mehr):
        """Standdatei des Kalenders."""
        self.fassung += 1
        ordner = pathlib.Path(self.tmp + '/austausch/kalender_telefon/links')
        ordner.mkdir(parents=True, exist_ok=True)
        d = BEISPIEL['standdatei'] | {'vorgang': kennung, 'fassung': self.fassung, 'stand': 'wartet', 'sms': self.sms,
                                       'bis': BIS.isoformat(), 'zeit': int(time.time()), 'wer': 'Anna Beispiel'} | mehr
        (ordner / '.neu').write_text(json.dumps(d))
        os.replace(ordner / '.neu', ordner / f'{kennung}.json')

    def kalender(self, s, kennung, link=True, arten=None):
        """Der Terminlink des Kalenders, nachgestellt; alles andere beantwortet der echte."""
        def karte(route):
            r = route.fetch()
            d = r.json()
            if d.get('angebot') is not None and link:
                d['angebot']['link'] = BEISPIEL['angebot_link'] | {'bis': BIS.isoformat()} | ({'arten': arten} if arten else {})
            route.fulfill(response=r, json=d)

        def anfrage(route):
            ein = route.request.post_data_json
            if ein.get('aktion') not in ('link', 'link-zurueck', 'stand'):
                return route.continue_()
            self.gesendet.append(ein)
            if ein['aktion'] == 'link':
                self.assertEqual(set(ein), set(BEISPIEL['anfrage_link']))
                if self.wie == 'belegt':
                    return route.fulfill(status=409, json={'error': 'Diese Terminart lässt sich gerade nicht wählen. Es wurde nichts verschickt.'})
                if self.wie != 'nichts':
                    self.melden(kennung)
                return route.abort() if self.wie else route.fulfill(json=BEISPIEL['antwort_link'] | {'bis': BIS.isoformat(), 'wann_bis': TAG})
            if ein['aktion'] == 'stand':
                return route.fulfill(json={'stand': 'unbekannt'} if self.wie == 'nichts' else BEISPIEL['antwort_stand'] | {'bis': BIS.isoformat(), 'wann_bis': TAG})
            self.assertEqual(set(ein), set(BEISPIEL['anfrage_zurueck']))
            self.melden(kennung, stand='zurueck')
            return route.fulfill(json=BEISPIEL['antwort_zurueck'] | {'sms': self.sms})
        s.route('**/kalender/patient-karte', karte)
        s.route('**/kalender/anliegen', anfrage)

    def bild(self, s, name):
        ziel = os.environ.get('PRAXISHERZ_BILDER')
        if ziel:
            s.wait_for_timeout(800)
            s.screenshot(path=f'{ziel}/p5-{name}-{s.viewport_size["width"]}.png')

    def fragen(self, s):
        s.locator('[data-tg-selbst]').click()
        knopf = s.locator('[data-tg-link-senden]')
        knopf.wait_for()
        s.wait_for_timeout(750)      # gegen Doppelklick reagiert der Kasten kurz nicht
        return knopf

    def test_1_schicken_und_rueckgaengig(self):
        a = self.anliegen()
        s = self.seite()
        self.kalender(s, a)
        self.oeffnen(s, a)
        self.zeiten(s)
        self.assertEqual(self.gruene(s), 1)
        self.bild(s, '1-knopf')
        knopf = self.fragen(s)
        self.assertEqual(self.gesendet, [])                                               # der erste Klick zeigt nur, was hinausgeht
        self.assertEqual(self.gruene(s), 1)
        self.assertFalse(s.locator('[data-tg-zeit]').first.is_visible())                  # die Rückfrage steht an der Stelle der Zeiten
        text = s.locator('[data-tg-link]').inner_text()
        self.assertIn('https://www.example.org/?pb#', text)
        self.assertIn('0151 23456789', text)
        self.assertIn(f'Der Link gilt bis {TAG} und nur für einen Termin.', text)
        self.assertNotIn('2 SMS', text)
        self.bild(s, '2-rueckfrage')
        s.locator('[data-tg-link] button', has_text='Abbrechen').click()
        self.assertTrue(s.locator('[data-tg-zeit]').first.is_visible())
        self.assertEqual(self.gruene(s), 1)
        knopf = self.fragen(s)
        s.locator('[data-tg-art="3"]').click()
        knopf.click()
        m = s.locator('.notice.tf-rueck')
        m.wait_for()
        self.assertIn(f'Der Terminlink wird gleich verschickt und gilt bis {TAG} Das Anliegen liegt so lange unter „Später“.', m.inner_text())
        self.assertEqual(self.gesendet[0]['art'], 3)
        self.assertFalse(self.gesendet[0]['stimmt'])
        self.bild(s, '3-meldung')
        self.assertEqual(self.termine(a), [])
        self.assertEqual(s.locator('.tf-vorgang').count(), 0)                             # es wartet unter „Später“, hier folgt das nächste Anliegen
        m.locator('button').click()
        s.locator('.notice', has_text='Es ging keine SMS hinaus.').wait_for()
        self.assertEqual([x['aktion'] for x in self.gesendet], ['link', 'link-zurueck'])
        self.assertEqual(self.gesendet[1]['vorgang'], a)
        self.assertEqual(a, s.locator('.tf-vorgang input[name=id]').first.get_attribute('value'))
        # Beim nächsten Mal steht die zuletzt benutzte Terminart vorn und ist gewählt
        self.zeiten(s)
        self.fragen(s)
        self.assertEqual(s.locator('[data-tg-art]').first.inner_text(), 'Blutabnahme')
        self.assertEqual(s.locator('[data-tg-art]').first.get_attribute('aria-pressed'), 'true')
        self.assertEqual(s.fehler, [])

    def test_2_laufender_link_zurueckziehen_und_ablauf(self):
        for breite in (1440, 390):
            with self.subTest(breite=breite):
                self.gesendet.clear()
                a = self.anliegen()
                s = self.seite(breite)
                self.kalender(s, a)
                self.sms = 'gesendet'
                self.melden(a, stand='offen')
                self.oeffnen(s, a, 'spaeter')
                zeile = s.locator('#tf-terminlink')
                self.zeiten(s)
                self.assertIn(f'Terminlink geschickt, gilt bis {TAG}', zeile.inner_text())
                self.assertEqual(s.locator('[data-tg-selbst]').count(), 0)
                self.assertEqual(self.gruene(s), 0)                                       # der Patient ist dran
                zeile.evaluate("(e) => e.scrollIntoView({block: 'center'})")
                self.bild(s, '4-laeuft')
                self.assertEqual(s.evaluate('document.documentElement.scrollWidth <= document.documentElement.clientWidth'), True)
                zeile.locator('button', has_text='Zurückziehen').click()
                self.assertEqual(self.gesendet, [])                                       # erst nach der Rückfrage
                s.get_by_role('button', name='Ja').first.click()
                s.locator('.notice', has_text='Der Link in der SMS gilt nicht mehr.').wait_for()
                self.assertEqual(s.locator('#tf-terminlink').count(), 0)
                self.melden(a, stand='offen')
                self.melden(a, stand='abgelaufen')
                self.oeffnen(s, a)
                self.zeiten(s)
                self.assertIn('Der Patient hat keinen Termin gewählt.', zeile.inner_text())
                self.assertTrue(s.locator('[data-tg-selbst]').is_visible())
                zeile.evaluate("(e) => e.scrollIntoView({block: 'center'})")
                self.bild(s, '5-abgelaufen')
                self.assertEqual(s.fehler, [])

    def test_3_unsichtbar_ohne_den_weg(self):
        a = self.anliegen()
        s = self.seite()
        self.kalender(s, a, link=False)
        self.oeffnen(s, a)
        self.zeiten(s)
        self.assertEqual(s.locator('[data-tg-selbst]').count(), 0)
        self.assertNotIn('Patient wählt selbst', s.locator('.tf-tg').inner_text())
        self.kalender(s, a)                                                               # Festnetz: auch mit dem Weg nicht
        self.oeffnen(s, self.anliegen(telefon='030 1234567'))
        self.zeiten(s)
        self.assertEqual(s.locator('[data-tg-selbst]').count(), 0)

    def test_4_nummer_bestaetigen_und_eine_terminart(self):
        a = self.anliegen(nummer='4790', telefon='0171 5556667')
        s = self.seite(390, 900)
        self.kalender(s, a, arten=[{'art': 1, 'name': 'Sprechstunde'}])
        self.oeffnen(s, a)
        self.zeiten(s)
        s.locator('.tf-tg').scroll_into_view_if_needed()
        self.bild(s, '1-knopf')
        knopf = self.fragen(s)
        self.assertEqual(s.locator('[data-tg-art]').count(), 0)
        self.assertEqual(knopf.inner_text().strip(), 'Nummer stimmt – Link schicken')
        self.assertIn('noch nicht hinterlegt', s.locator('.tf-tg').inner_text())
        self.assertEqual(self.gruene(s), 1)
        s.locator('.tf-tg').scroll_into_view_if_needed()
        self.bild(s, '2-rueckfrage')
        self.assertTrue(s.evaluate('document.documentElement.scrollWidth <= document.documentElement.clientWidth'))
        knopf.click()
        s.locator('.notice.tf-rueck').wait_for()
        self.assertTrue(self.gesendet[0]['stimmt'])
        self.bild(s, '3-meldung')

    def test_5_abbruch_und_ablehnung(self):
        s = self.seite()
        a = self.anliegen()
        self.kalender(s, a)
        self.oeffnen(s, a)
        self.zeiten(s)
        fehler = s.locator('[data-tg-fehler]')
        self.wie = 'belegt'
        self.fragen(s).click()
        fehler.wait_for()
        self.assertIn('Es wurde nichts verschickt.', fehler.inner_text())
        self.assertTrue(s.locator('[data-tg-link-senden]').is_enabled())                  # die Rückfrage bleibt stehen
        s.locator('[data-tg-art="3"]').click()                                            # und mit ihr die gewählte Terminart, auch wenn sich der Kasten neu zeichnet
        fehler.evaluate('(e) => { e.hidden = true; }')
        s.locator('[data-tg-link-senden]').click()
        fehler.wait_for()
        self.assertEqual(s.locator('[data-tg-art].on').inner_text(), 'Blutabnahme')
        self.assertEqual([x['art'] for x in self.gesendet], [1, 3])
        # Bietet der Kalender die gewählte Art nicht mehr an, schließt sich die Rückfrage: Der nächste Klick schickt nie eine andere Art
        self.kalender(s, a, arten=[{'art': 1, 'name': 'Sprechstunde'}])
        s.locator('[data-tg-link-senden]').click()
        s.locator('[data-tg-link]').wait_for(state='hidden')
        fehler.wait_for()
        self.assertTrue(s.locator('[data-tg-zeit]').first.is_visible())
        self.kalender(s, a)
        self.oeffnen(s, a)
        self.zeiten(s)
        self.fragen(s)
        s.locator('[data-tg-art="3"]').click()
        self.wie = 'nichts'                                                               # Antwort verloren, nichts geschehen
        s.locator('[data-tg-link-senden]').click()
        s.locator('[data-tg-fehler]', has_text='Die Antwort des Kalenders kam nicht an. Es wurde nichts verschickt.').wait_for()
        self.wie = 'verloren'                                                             # Antwort verloren, der Link steht aber
        s.locator('[data-tg-link-senden]').click()
        s.locator('.notice.tf-rueck').wait_for()
        self.assertEqual([x['aktion'] for x in self.gesendet].count('link'), 5)
        self.assertEqual({x['art'] for x in self.gesendet if x['aktion'] == 'link'}, {1, 3})
        self.assertEqual(self.gesendet[-2]['art'], 3)
        self.assertEqual(self.gesendet[-1]['aktion'], 'stand')

    def test_6_rezept_bleibt_ruhig(self):
        a = self.anliegen(art='rezept', text='Ramipril 5 mg')
        s = self.seite()
        self.kalender(s, a)
        self.oeffnen(s, a)
        self.zeiten(s)
        haupt = s.locator('.tf-aktionen button.primary').first.inner_text()
        self.bild(s, '6-rezept')
        self.fragen(s)
        self.assertEqual(self.gruene(s), 1)
        s.keyboard.press('Escape')
        self.assertFalse(s.locator('[data-tg-link]').is_visible())
        self.assertEqual(s.locator('.tf-aktionen button.primary').first.inner_text(), haupt)
        self.assertEqual(self.gruene(s), 1)


if __name__ == '__main__':
    unittest.main()
