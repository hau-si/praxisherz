"""Kalender: Patient auf die Warteliste setzen, Blasen und Suche, „Noch aktuell?“, freie Zeit anbieten (auch online angebotene), ohne SMS vergeben, zusagen.
Vorschau (scripts/modul-vorschau). BILDER=<Ordner> legt Bilder ab. Nur erfundene Daten; Dienstag, 12.01.2027, 10:02 Uhr."""
import os
import pathlib
import subprocess
import sys
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from test_kalender import JETZT, ROOT
from test_kalender import Kalender as Basis


class KalenderWarteliste(Basis):
    @classmethod
    def setUpClass(cls):
        super().setUpClass()
        cls.php('scripts/modul-vorschau/init-kalender-warteliste.php')

    @classmethod
    def php(cls, *a):
        subprocess.run(['php', '-d', 'date.timezone=Europe/Berlin', *a], cwd=ROOT, env=dict(os.environ, VORSCHAU_DATEN=cls.tmp, PRAXISHERZ_KALENDER_JETZT=JETZT), check=True)

    def bild(self, s, name):
        if os.environ.get('BILDER'):
            s.screenshot(path=f'{os.environ["BILDER"]}/{name}.png', full_page=True)

    def sichtbar(self, s):
        return s.locator('#kal-wl tr:visible')

    def test_a_vormerken(self):
        s = self.seite()
        s.goto(self.url + '/vergeben')
        s.locator('.kal-warte-neu > summary').click()
        self.waehlen(s, '[data-kal-patient]')
        s.locator('.kal-warte-neu .vg-chip', has_text='8 Wochen').click()
        s.locator('.kal-warte-neu .vg-chip', has_text='Do').click()
        s.locator('[name=warte_ab]').fill('2027-01-20')
        self.bild(s, 'vormerken-1440')
        s.get_by_role('button', name='Vormerken').click()
        s.wait_for_url('**/warteliste*')
        self.assertEqual(self.sichtbar(s).count(), 15)
        z = self.sichtbar(s).filter(has_text='Mustermann')
        self.assertIn('ab 20.01.', z.inner_text())
        self.assertIn('bis 17.03.', z.inner_text())
        z.get_by_role('button', name='Von der Warteliste nehmen').click()
        z.get_by_role('button', name='Ja, löschen').click()
        s.locator('#kal-wl tr', has_text='Mustermann').wait_for(state='detached')
        self.assertEqual(self.fehler, [])

    def test_b_liste_und_blasen(self):
        s = self.seite()
        s.goto(self.url + '/')
        s.locator('.start-tools a', has_text='Warteliste').click()
        self.assertIn('Neumann', self.sichtbar(s).first.inner_text())      # wartet am längsten
        self.assertLessEqual(s.locator('.start-tools > *').count(), 5)
        self.bild(s, 'warteliste-1440')
        s.locator('[data-kal-wl]', has_text='Gesundheitsuntersuchung').click()
        self.assertEqual(self.sichtbar(s).count(), 3)
        s.reload()                                                          # die Wahl bleibt
        self.assertEqual(self.sichtbar(s).count(), 3)
        s.locator('[data-kal-wl]', has_text='Alle').click()
        s.locator('.kal-wl input[type=search]').fill('musterb')
        self.assertEqual(self.sichtbar(s).count(), 1)
        s.locator('[data-kal-wl]', has_text='Blutabnahme').click()          # Blase leert die Suche …
        self.assertEqual(s.locator('.kal-wl input[type=search]').input_value(), '')
        self.assertEqual(self.sichtbar(s).count(), 2)
        s.locator('.kal-wl input[type=search]').fill('neumann')             # … und die Suche sucht unter allen
        self.assertEqual(self.sichtbar(s).count(), 1)
        self.assertEqual(s.locator('[data-kal-wl][aria-pressed=true]').inner_text()[:4], 'Alle')
        s.locator('.kal-wl input[type=search]').fill('gibtesnicht')
        s.get_by_text('Nichts gefunden.').wait_for()
        s.locator('.kal-wl input[type=search]').fill('')
        self.sichtbar(s).first.get_by_role('button', name='Ja, wartet weiter').click()
        s.get_by_text('Wartet weiter.').wait_for()
        self.assertEqual(s.locator('[data-kal-wl]', has_text='Noch aktuell').count(), 0)
        for breite in (1100, 1000, 768, 390):
            h = self.seite(breite, 844)
            for seite, name in (('/warteliste', 'warteliste'), ('/vergeben', 'vormerken')):
                h.goto(self.url + seite)
                if name == 'vormerken':
                    h.locator('.kal-warte-neu > summary').click()
                self.bild(h, f'{name}-{breite}')
                self.assertLessEqual(h.evaluate('document.documentElement.scrollWidth'), breite, seite)
        self.assertEqual(self.fehler, [])

    def test_c_anbieten_und_zusagen(self):
        s = self.seite()
        s.goto(self.url + '/warteliste')
        self.sichtbar(s).filter(has_text='Beispiel, Nora').get_by_role('button', name='anbieten').first.click()
        nora = self.sichtbar(s).filter(has_text='Nimmt an')
        nora.wait_for()
        self.assertIn('Nora', nora.inner_text())
        self.assertIn('Rückgängig', s.locator('main').inner_text())
        self.bild(s, 'warte-angebot-1440')
        s.get_by_role('button', name='Nimmt an').click()
        s.locator('.kal-z.wahl', has_text='Nora').wait_for()
        s.goto(self.url + '/einstellungen#warteliste')
        s.locator('form#warteliste').wait_for()
        self.assertEqual(self.fehler, [])

    def test_d_ohne_handynummer(self):
        s = self.seite()
        s.goto(self.url + '/warteliste')
        z = self.sichtbar(s).filter(has_text='Probe, Paul')
        self.assertIn('anrufen, keine Handynummer', z.inner_text())
        z.locator('.kal-knoepfe a').first.click()
        s.wait_for_url('**/vergeben?*')
        s.locator('.patient-karte', has_text='Paul').wait_for()             # der Patient ist schon gewählt
        self.assertEqual(self.fehler, [])

    def test_e_online_angebotene_zeit(self):
        """Der Klick holt die Zeit zuerst von der Homepage; erst nach der Bestätigung geht das Angebot hinaus. Antworten der Homepage nachgestellt."""
        sql = ('require "core/php/modul/Praxisherz.php"; require "modules/kalender/src/bootstrap.php"; use PraxisherzKalender\\{Speicher, Zeit}; '
               'Speicher::$data = getenv("VORSCHAU_DATEN") . "/kalender";'
               'if ($argv[1] === "weg") { Speicher::tun("DELETE FROM zellen WHERE art = \'homepage\'"); exit; }'
               '$r = Speicher::zahl("SELECT b.ressource FROM bedarf b JOIN terminarten t ON t.kennung = b.terminart '
               'WHERE t.name = \'Gesundheitsuntersuchung\'"); '
               '$z = intdiv((new DateTime("2027-01-13 09:00", new DateTimeZone("Europe/Berlin")))->getTimestamp(), 300);'
               'for ($i = 0; $i < 12; $i++) Speicher::tun("INSERT INTO zellen(ressource, spur, zelle, art, termin) VALUES(?, 0, ?, \'homepage\', NULL)", [$r, $z + $i]);')
        self.php('-r', sql, 'her')
        s = self.seite()
        fragen = []

        def antwort(route):
            fragen.append(route.request.url.rsplit('/', 1)[1])
            if len(fragen) == 2:
                self.php('-r', sql, 'weg')
            route.fulfill(json={'stand': 'wartet' if len(fragen) < 2 else 'geholt', 'wann': 'Mi 13.01.'})
        s.route('**/online/*', antwort)
        s.goto(self.url + '/warteliste')
        z = self.sichtbar(s).filter(has_text='Muster, Ute')
        z.locator('button.online').first.click()
        self.sichtbar(s).filter(has_text='Muster, Ute').filter(has_text='Nimmt an').wait_for()
        self.assertEqual(fragen, ['holen', 'stand'])
        self.assertEqual(self.fehler, [])


for n in dir(Basis):                        # nur die eigenen Tests, nicht noch einmal die geerbten
    if n.startswith('test_'):
        setattr(KalenderWarteliste, n, None)
del Basis

if __name__ == '__main__':
    unittest.main()
