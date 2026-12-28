"""Editor eines Fragebogens (Editor 1): Folgefrage an der Antwort, Rückgängig, Entwurf bis „Übernehmen“, fertige Gruppen, Kopieren, Abschnitte, Suche und
Patientenansicht je Weg, am Handy (390) und am PC (1440). Nur erfundene Fragen. Ohne Playwright übersprungen."""
import json
import os
import shutil
import subprocess
import sys
import unittest
from pathlib import Path

try:
    from playwright.sync_api import expect, sync_playwright
except ImportError:
    expect = sync_playwright = None
sys.path.insert(0, str(Path(__file__).parent))
import test_fragebogen_wege as wege  # noqa: E402


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Editor(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        wege.WegeImBrowser.setUpClass.__func__(cls)

    @classmethod
    def tearDownClass(cls):
        wege.WegeImBrowser.tearDownClass.__func__(cls)

    def seite(self, pfad, breite, kontext=None):
        kontext = kontext or self.browser.new_context(viewport={'width': breite, 'height': 1000})
        self.addCleanup(kontext.close)
        pg = kontext.new_page()
        self.fehler = []
        pg.set_default_timeout(8000)
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.goto(f'http://127.0.0.1:{self.ports["module"]}{pfad}', wait_until='networkidle')
        self.stand = pg.locator('input[name=stand]').first.input_value() if pg.locator('input[name=stand]').count() else ''
        return pg

    def gespeichert(self, pg):
        """Die letzte Änderung ist gespeichert: Der Stand ist weitergezählt (die Anzeige allein kann noch vom Speichern davor sein)."""
        feld = pg.locator('input[name=stand]').first
        expect(feld).not_to_have_value(self.stand)
        pg.locator('[data-fb-stand]', has_text='Entwurf gespeichert').wait_for()
        self.stand = feld.input_value()

    def daten(self, pg):
        return json.loads(pg.locator('#fb-daten').text_content())['bausteine']

    def passt(self, pg):
        self.assertLessEqual(pg.evaluate('() => document.documentElement.scrollWidth - innerWidth'), 0, 'nichts ragt hinaus')

    def test_neuer_bogen(self):
        for breite in (390, 1440):
            with self.subTest(breite=breite):
                handy, titel = breite == 390, f'Probe {breite}'
                pg = self.seite('/fragebogen/vorlagen?neu=1', breite)
                pg.fill('input[name=titel]', titel)
                pg.locator('[data-fb-neu]').click()
                self.assertTrue(pg.evaluate("document.activeElement.classList.contains('fb-bs-frage')"), 'gleich schreiben')
                pg.keyboard.type('Nehmen Sie Medikamente?')
                pg.get_by_role('group', name='Art der Frage').get_by_role('button', name='Ja/Nein').click()
                # Folgefrage direkt an der Antwort „Ja“
                pg.locator('.fb-antwort', has_text='Ja').locator('button', has_text='+ Folgefrage').click()
                pg.keyboard.type('Welche Medikamente?')
                self.assertIn('Nehmen Sie Medikamente?“ → Ja', pg.locator('.fb-bs > .fb-folge').inner_text())
                self.gespeichert(pg)
                self.assertIn('entwurf=', pg.url)
                # Der Patient sieht die Folgefrage, weil „Ja“ dafür angenommen ist
                if handy:
                    pg.locator('[data-fb-sicht=ansicht]').click()
                pg.frame_locator('[data-fb-vorschau]').locator('h2', has_text='Welche Medikamente?').wait_for()
                self.passt(pg)
                if handy:
                    pg.locator('[data-fb-sicht=fragen]').click()
                pg.locator('[data-fb-gruppen] summary').click()
                pg.locator('[data-fb-gruppen] button', has_text='Allergien').click()
                self.gespeichert(pg)
                if handy:
                    pg.locator('[data-fb-sicht=fragen]').click()
                self.passt(pg)
                # Neu laden: alles ist noch da, aber noch kein Bogen
                pg.reload(wait_until='networkidle')
                self.assertEqual(self.daten(pg)[1]['wenn'], {'id': self.daten(pg)[0]['id'], 'wert': 'ja'})
                pg.locator('[data-fb-uebernehmen]').click()
                pg.wait_for_url('**ok=bogen**')
                self.assertEqual(pg.get_by_label(f'{titel} bearbeiten').count(), 1)
                self.assertEqual(self.fehler, [])

    def test_rueckgaengig_kopieren_abschnitt(self):
        pg = self.seite(f'/fragebogen/vorlagen?id={self.id}', 1440)
        anzahl = pg.locator('.fb-gl-zeile').count()
        self.assertTrue(pg.locator('[data-fb-uebernehmen]').is_disabled(), 'nichts geändert, nichts zu übernehmen')
        pg.locator('.fb-gl-knopf', has_text='Trifft etwas').click()
        pg.locator('.fb-bs-knoepfe .ib.rot').click()
        pg.locator('.loeschen-frage .ib.rot').click()
        self.assertEqual(pg.locator('.fb-gl-zeile').count(), anzahl - 1)
        pg.locator('[data-fb-rueck]').click()
        self.assertEqual(pg.locator('.fb-gl-zeile').count(), anzahl)
        self.assertEqual(pg.locator('.fb-antwort-text').first.input_value(), 'Brustschmerz')
        pg.locator('[data-fb-vor]').click()
        self.assertEqual(pg.locator('.fb-gl-zeile').count(), anzahl - 1)
        pg.locator('h3', has_text='So sieht es der Patient').click()
        pg.keyboard.press('Control+z')
        self.assertEqual(pg.locator('.fb-gl-zeile').count(), anzahl)
        # Kopieren, Abschnitt mit eigenem Namen, Suche
        pg.locator('.fb-bs-knoepfe .ib').first.click()
        self.assertEqual(pg.locator('.fb-gl-zeile').count(), anzahl + 1)
        pg.locator('.fb-gl-knopf', has_text='Welchen Beruf').click()
        pg.locator('[data-fb-neu-abschnitt]').click()
        pg.locator('.fb-gl-abschnitt input').wait_for()
        pg.wait_for_timeout(50)
        pg.keyboard.type('Beruf')
        pg.keyboard.press('Enter')
        self.assertEqual(pg.locator('.fb-gl-titel').inner_text(), 'Beruf')
        pg.fill('[data-fb-gl-suche]', 'brustschmerz')
        self.assertEqual(pg.locator('.fb-gl-zeile').count(), 2, 'findet auch Antworten')
        pg.fill('[data-fb-gl-suche]', '')
        self.gespeichert(pg)
        # In einem anderen Fragebogen einfügen
        zweiter = self.seite('/fragebogen/vorlagen?neu=1', 1440, pg.context)
        zweiter.locator('[data-fb-gruppen] summary').click()
        zweiter.locator('[data-fb-gruppen] button', has_text='Kopierte Frage einfügen').click()
        self.assertEqual(zweiter.locator('.fb-antwort-text').first.input_value(), 'Brustschmerz')
        # Verwerfen: der übernommene Bogen ist unverändert
        pg.locator('[data-fb-verwerfen]').click()
        pg.locator('.loeschen-frage .ib.rot').click()
        pg.wait_for_url('**ok=entwurf-weg**')
        pg.goto(f'http://127.0.0.1:{self.ports["module"]}/fragebogen/vorlagen?id={self.id}', wait_until='networkidle')
        self.assertEqual(len(self.daten(pg)), anzahl)
        self.assertEqual(self.fehler, [])

    def langer_bogen(self, titel):
        code = wege.ANLEGEN.replace('Bogen für alle Fälle', titel)
        fragen = [{'id': f'f{i}', 'typ': 'text', 'frage': f'Beispielfrage {i}'} for i in range(40)]
        aus = subprocess.run(['php', '-r', code, '--', f'{self.tmp}/module/fragebogen', json.dumps(fragen)], cwd=wege.ROOT, check=True, capture_output=True, text=True).stdout
        return json.loads(aus)[0]

    def test_datenschutz_unterschrift(self):
        """Haken „Zählt als Datenschutz-Unterschrift“: folgt dem Wortlaut, bis jemand ihn setzt; übersteht das Speichern."""
        for breite in (390, 1440):
            with self.subTest(breite=breite):
                pg = self.seite('/fragebogen/vorlagen?neu=1', breite)
                pg.fill('input[name=titel]', f'Datenschutz {breite}')
                pg.locator('[data-fb-neu]').click()
                haken = pg.locator('[data-fb-datenschutz] input')
                self.assertEqual(haken.count(), 0, 'nur bei Unterschriften')
                pg.keyboard.type('Ihre Unterschrift')
                pg.get_by_label('Weitere Arten').select_option('unterschrift')
                self.assertFalse(haken.is_checked())
                pg.locator('.fb-bs-frage').fill('Einverständnis mit der Datenschutzerklärung')
                self.assertTrue(haken.is_checked(), 'vorbelegt nach dem Wortlaut')
                self.gespeichert(pg)
                if os.environ.get('PH_BILDER'):
                    pg.screenshot(path=f"{os.environ['PH_BILDER']}/editor-datenschutz-{breite}.png", full_page=True)
                self.passt(pg)
                haken.uncheck()
                pg.locator('.fb-bs-frage').fill('Datenschutz gelesen')
                self.assertFalse(haken.is_checked(), 'abgeschaltet bleibt abgeschaltet')
                pg.wait_for_timeout(300)
                self.gespeichert(pg)
                pg.reload(wait_until='networkidle')
                self.assertIs(self.daten(pg)[0]['datenschutz'], False)
                pg.locator('[data-fb-uebernehmen]').click()
                pg.wait_for_url('**ok=bogen**')
                self.assertEqual(self.fehler, [])

    def test_abrechnung_pvs(self):
        """Haken „Abrechnung über die PVS“ an Ja/Nein-Fragen: folgt dem Wortlaut, abschaltbar, übersteht das Speichern."""
        for breite in (390, 1440):
            with self.subTest(breite=breite):
                pg = self.seite('/fragebogen/vorlagen?neu=1', breite)
                pg.fill('input[name=titel]', f'PVS {breite}')
                pg.locator('[data-fb-neu]').click()
                pg.keyboard.type('Einverstanden?')
                pg.get_by_role('button', name='Ja/Nein').or_(pg.get_by_label('Ja/Nein')).first.click()
                haken = pg.locator('[data-fb-abrechnung] input')
                self.assertFalse(haken.is_checked())
                pg.locator('.fb-bs-frage').fill('Ich willige in die Abrechnung über die Beispiel PVS ein.')
                self.assertTrue(haken.is_checked(), 'vorbelegt nach dem Wortlaut')
                klapp = pg.locator('details', has=pg.locator('[data-fb-abrechnung]')).last
                self.assertIn('(Abrechnung über PVS)', klapp.locator('summary').first.inner_text())
                klapp.locator('summary').first.click()
                self.gespeichert(pg)
                if os.environ.get('PH_BILDER'):
                    pg.screenshot(path=f"{os.environ['PH_BILDER']}/editor-pvs-{breite}.png", full_page=True)
                self.passt(pg)
                haken.uncheck()
                pg.wait_for_timeout(300)
                self.gespeichert(pg)
                pg.reload(wait_until='networkidle')
                self.assertIs(self.daten(pg)[0]['einwilligung_abrechnung'], False)
                self.assertEqual(self.fehler, [])

    def test_luecke_verrechnungsstelle(self):
        """Mitgelieferter Privatbogen: An der Lücke steht, was zu tun ist; mit dem eigenen Text verschwindet der Hinweis."""
        for breite in (390, 1440):
            with self.subTest(breite=breite):
                pg = self.seite('/fragebogen/vorlagen', breite)
                pg.goto(pg.evaluate("[...document.querySelectorAll('a[href*=\"/vorlagen?id=\"]')]"
                                    ".find(a => a.closest('li').textContent.includes('Aufnahmebogen Privatpatienten')).href"), wait_until='networkidle')
                self.assertEqual(pg.locator('.fb-gl-zeile .tag', has_text='Text fehlt').count(), 1)
                pg.evaluate("document.querySelector('.fb-gl-zeile[data-id=pvsinfo] .fb-gl-knopf').click()")
                hinweis = pg.locator('[data-fb-luecke]')
                hinweis.wait_for()
                self.assertIn('Zusatzinhalte', hinweis.inner_text())
                self.passt(pg)
                if os.environ.get('PH_BILDER'):
                    pg.screenshot(path=f"{os.environ['PH_BILDER']}/editor-luecke-{breite}.png")
                pg.get_by_label('Text (Absätze mit Leerzeile)').fill('Die PVS Beispiel (erfunden) rechnet ab.')
                self.assertTrue(hinweis.is_hidden())
                pg.get_by_label('Text (Absätze mit Leerzeile)').fill('[Text Ihrer Verrechnungsstelle hier eintragen]')
                self.assertTrue(hinweis.is_visible())
                self.assertEqual(self.fehler, [])

    def test_langer_bogen(self):
        nr = self.langer_bogen('Langer Bogen')
        pg = self.seite(f'/fragebogen/vorlagen?id={nr}', 1440)
        pg.locator('.fb-gl-knopf', has_text='Beispielfrage 0').click()
        pg.evaluate('window.scrollTo(0, document.body.scrollHeight)')
        pg.locator('.fb-gl-knopf', has_text='Beispielfrage 35').click()
        pg.wait_for_timeout(100)
        oben = pg.evaluate("[document.querySelector('.fb-bs-frage').getBoundingClientRect().top, "
                           "document.querySelector('.fb-ed-leiste').getBoundingClientRect().bottom, innerHeight]")
        self.assertTrue(oben[1] <= oben[0] < oben[2] - 60, f'Fragefeld sichtbar: {oben}')
        self.assertFalse(pg.locator('[data-fb-naechste]').is_visible(), 'am PC steht die Liste daneben')
        self.assertEqual(self.fehler, [])
        # Handy: nächste Frage ohne Umweg, zurück in der Liste steht die Frage im Bild
        pg = self.seite(f'/fragebogen/vorlagen?id={nr}', 390)
        pg.locator('.fb-gl-knopf', has_text='Beispielfrage 28').click()
        pg.locator('[data-fb-naechste]').click()
        self.assertEqual(pg.locator('.fb-bs-frage').input_value(), 'Beispielfrage 29')
        self.passt(pg)
        pg.locator('[data-fb-sicht=fragen]').click()
        an = pg.locator('.fb-gl-zeile.an').bounding_box()
        self.assertTrue(60 < an['y'] < 900, f'gewählte Frage sichtbar: {an}')
        pg.locator('.fb-gl-knopf', has_text='Beispielfrage 39').click()
        self.assertFalse(pg.locator('[data-fb-naechste]').is_visible(), 'letzte Frage')
        self.assertEqual(self.fehler, [])
        # Leiste „+ Frage“: nur über der unteren Leiste der Basis mit Abstand
        for breite, abstand in ((390, 62), (820, 0)):
            pg = self.seite(f'/fragebogen/vorlagen?id={nr}', breite)
            self.assertAlmostEqual(pg.evaluate("innerHeight - document.querySelector('.fb-gl-neu').getBoundingClientRect().bottom"), abstand, delta=2, msg=str(breite))

    def test_strg_z_im_neuen_feld(self):
        pg = self.seite(f'/fragebogen/vorlagen?id={self.id}', 1440)
        zeilen = pg.locator('.fb-gl-zeile')
        anzahl = zeilen.count()
        pg.locator('[data-fb-neu]').click()
        self.assertEqual(zeilen.count(), anzahl + 1)
        pg.wait_for_timeout(100)
        pg.keyboard.type('Probe')
        for _ in range(8):                      # erst nimmt der Browser den Text zurück, dann der Editor die Frage
            if zeilen.count() == anzahl:
                break
            pg.keyboard.press('Control+z')
            pg.wait_for_timeout(100)
        self.assertEqual(zeilen.count(), anzahl)
        self.assertEqual(self.fehler, [])

    def test_schalter_in_der_liste(self):
        nr = self.langer_bogen('Schalterprobe')
        pg = self.seite(f'/fragebogen/vorlagen?id={nr}', 1440)
        pg.locator('.fb-bs-frage').fill('Erste Änderung')
        self.gespeichert(pg)
        liste = self.seite('/fragebogen/vorlagen', 1440, pg.context)
        liste.locator('form', has=liste.locator(f'input[name=id][value="{nr}"]')).locator('button.schalter').click()
        liste.wait_for_load_state('networkidle')
        with pg.expect_response('**/vorlagen/entwurf') as antwort:
            pg.locator('.fb-bs-frage').fill('Zweite Änderung')
        self.assertTrue(antwort.value.json().get('ok'))
        self.gespeichert(pg)
        self.assertFalse(pg.locator('input[name=aktiv][type=checkbox]').is_checked(), 'Schalter der Liste gilt auch hier')
        self.assertEqual(pg.locator('.fb-bs-frage').input_value(), 'Zweite Änderung')
        self.assertEqual(self.fehler, [])

    def test_ansicht_je_weg_und_zwei_personen(self):
        pg = self.seite(f'/fragebogen/vorlagen?id={self.id}', 1440)
        bild = pg.frame_locator('[data-fb-vorschau]')
        pg.locator('.fb-gl-knopf', has_text='Straße').click()                     # nur Privat: die Ansicht wechselt von selbst dorthin
        bild.locator('h2', has_text='Straße und Hausnummer').wait_for()
        self.assertEqual(pg.locator('[data-fb-als] .vg-chip.on').inner_text(), 'Privat')
        pg.locator('[data-fb-als] .vg-chip', has_text='Gesetzlich').click()
        pg.locator('[data-fb-vorschau-platz]', has_text='Auf diesem Weg').wait_for()
        self.assertEqual(pg.locator('.fb-gl-zeile.an .fb-gpv.p.an').count(), 1)
        self.assertEqual(pg.locator('.fb-gl-zeile.an .fb-gpv.g.an').count(), 0)
        # Halbfertig: Übernehmen führt zur Frage und verschickt nichts
        pg.locator('[data-fb-neu]').click()
        pg.locator('[data-fb-uebernehmen]').click()
        pg.locator('[data-fb-fehlt]', has_text='Noch offen').wait_for()
        self.assertNotIn('ok=bogen', pg.url)
        # Eine zweite Person ändert denselben Bogen: nichts wird überschrieben
        zwei = self.seite(f'/fragebogen/vorlagen?id={self.id}', 1440, pg.context)
        zwei.locator('.fb-bs-frage').fill('Von der zweiten Person')
        self.gespeichert(zwei)
        pg.locator('.fb-bs-frage').fill('Von der ersten Person')
        pg.locator('p.error, div.error', has_text='neu laden').wait_for()
        zwei.reload(wait_until='networkidle')
        self.assertEqual(self.daten(zwei)[0]['frage'], 'Von der zweiten Person')
        zwei.locator('[data-fb-verwerfen]').click()
        zwei.locator('.loeschen-frage .ib.rot').click()
        zwei.wait_for_url('**ok=entwurf-weg**')
        self.assertEqual(self.fehler, [])

    def test_vorarzt_und_vorsorge(self):
        """„Fragen ergänzen“ im Editor: als Entwurf vor dem Kontakt, nach „Übernehmen“ kein Angebot mehr; Altersgrenze und Folgefragen bleiben."""
        pg = self.seite('/fragebogen/vorlagen?neu=1', 1440)
        pg.fill('input[name=titel]', 'Erstaufnahme')
        for text, art in (('Weshalb kommen Sie?', 'Text'), ('Ihre E-Mail-Adresse', '')):
            pg.locator('[data-fb-neu]').click()
            pg.keyboard.type(text)
            if art == '':
                pg.locator('.fb-art-mehr').select_option('email')
        pg.locator('[data-fb-uebernehmen]').click()
        pg.wait_for_url('**ok=**')
        if 'id=' not in pg.url:
            pg.locator('li', has_text='Erstaufnahme').locator('a[title=Bearbeiten]').click()
        pg.locator('[data-fb-vorsorge]').wait_for()
        self.stand = pg.locator('input[name=stand]').first.input_value()
        pg.locator('[data-fb-vorsorge] button').click()
        self.gespeichert(pg)
        self.assertFalse(pg.locator('[data-fb-vorsorge]').is_visible())
        pg.locator('[data-fb-rueck]').click()                                   # „Rückgängig“: das Angebot ist wieder da
        pg.locator('[data-fb-vorsorge]').wait_for()
        self.gespeichert(pg)
        pg.locator('[data-fb-vorsorge] button').click()
        self.gespeichert(pg)
        pg.reload(wait_until='networkidle')
        da = self.daten(pg)
        self.assertEqual(len(da), 10)
        self.assertEqual([da[0]['typ'], da[1]['id'], da[8]['id'], da[9]['typ']], ['text', 'chronkrank', 'aorta', 'email'])
        self.assertEqual([da[8]['nur'].get('alter_min'), da[2]['wenn']['id']], [65, 'chronkrank'])
        pg.locator('[data-fb-uebernehmen]').click()
        pg.wait_for_url('**ok=**')
        pg.goto(pg.url.split('/fragebogen')[0] + '/fragebogen/vorlagen', wait_until='networkidle')
        zeile = pg.locator('li', has_text='Erstaufnahme')
        self.assertEqual(zeile.locator('button', has_text='Fragen ergänzen').count(), 0)
        self.assertEqual(self.fehler, [])


if __name__ == '__main__':
    unittest.main()
