"""KIM-Verzeichnis im echten Browser (Praxis → Verzeichnis): Adresse suchen und übernehmen, ersetzen nur nach Rückfrage, abgleichen, neuen Kontakt anlegen,
nachgeladene Knöpfe wie in den Modulen, KIM-Nachricht; dazu der Standardweg „Antworten am liebsten per“. KIM_BILDER=<Ordner> legt Bilder ab."""
import contextlib
import json
import os
import pathlib
import subprocess
import sys
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).parent))
import test_kontaktliste  # noqa: E402

BILDER = os.environ.get('KIM_BILDER', '')
KIM = 'seniorenheim-beispiel@beispiel.kim.telematik'


@unittest.skipUnless(test_kontaktliste.sync_playwright, 'Playwright fehlt')
class KimSuche(unittest.TestCase):
    setUp = test_kontaktliste.Kontaktliste.setUp
    server = test_kontaktliste.Kontaktliste.server
    breit = test_kontaktliste.Kontaktliste.breit
    seite = test_kontaktliste.Kontaktliste.seite
    wert = test_kontaktliste.Kontaktliste.wert

    def basis(self, **mehr):
        env = dict(os.environ, HB_DATEN=self.tmp, HB_KIM='1', PHP_CLI_SERVER_WORKERS='3', **mehr)
        r = subprocess.run(['php', 'tests/browser/hausbesuche-vorschau.php', 'init'], cwd=test_kontaktliste.ROOT, env=env, check=True, capture_output=True, text=True)
        self.rid = json.loads(r.stdout)
        self.server('tests/browser/hausbesuche-vorschau.php', env)
        self.db = f'{self.tmp}/patienten/patienten.sqlite'

    def kim(self, pos=0):
        return self.wert(f"SELECT kim FROM bereiche WHERE rid = {self.rid['heim']} AND pos = {pos}")[0]

    def bild(self, pg, name):
        if BILDER:
            pg.screenshot(path=f'{BILDER}/{name}.png')

    def heim(self, breite=1280, mehr=''):
        return self.seite(f"/verwaltung/patienten?art=fest&id={self.rid['heim']}{mehr}", breite)

    def fertig(self, pg, text):
        pg.locator('.kim-dialog .kim-stand', has_text=text).wait_for()

    def test_adresse_am_eintrag(self):
        self.basis()
        pg = self.heim()
        knopf = pg.locator('.vz-kim [data-kim-suche]')
        self.assertEqual(knopf.inner_text(), 'KIM-Adresse suchen')
        self.assertFalse(pg.locator('[data-kim-schreiben]').is_visible())
        pg.locator('[name=notiz]').fill('Noch nicht gespeichert')
        self.bild(pg, 'eintrag-1280')
        knopf.click()                                            # ein Klick: sucht gleich mit Name und Ort
        self.fertig(pg, 'Ein Treffer.')
        d = pg.locator('.kim-dialog')
        self.assertEqual([d.get_by_label('Name').input_value(), d.get_by_label('Ort').input_value()], ['Seniorenheim Beispiel', 'Musterstadt'])
        self.assertIn('Pflege · Parkweg 1, 12345 Musterstadt', d.inner_text())
        self.bild(pg, 'dialog-1280')
        # Ein doppelter Klick schickt nur einen Auftrag
        rufe = []
        pg.on('request', lambda r: rufe.append(r.url) if 'kim-uebernehmen' in r.url else None)
        d.get_by_role('button', name='Übernehmen').first.dblclick()
        pg.get_by_text('KIM-Adresse übernommen.').wait_for()
        self.assertEqual(len(rufe), 1)
        self.assertEqual(self.kim(), KIM)
        self.assertEqual([pg.locator('[name=kim]').input_value(), pg.locator('[name=notiz]').input_value()], [KIM, 'Noch nicht gespeichert'])
        self.assertEqual(knopf.inner_text(), 'Abgleichen')
        self.assertTrue(pg.evaluate("document.activeElement.matches('[data-kim-suche]')"))
        link = pg.get_by_role('link', name='KIM-Nachricht').get_attribute('href')
        bid = self.wert(f"SELECT bid FROM bereiche WHERE rid = {self.rid['heim']} AND pos = 0")[0]
        self.assertEqual(link, f"/dokumente/ausgang?kim=neu&an={self.rid['heim']}-{bid}")
        pg.locator('.vz-form button.primary').first.click()
        pg.get_by_text('Gespeichert.').wait_for()
        self.assertEqual(self.kim(), KIM)

        # Abgleichen: steht so da; von selbst ändert sich nichts
        pg.locator('.vz-kim [data-kim-suche]').click()
        self.fertig(pg, 'steht so im KIM-Verzeichnis')
        self.assertEqual(pg.locator('.kim-dialog .kim-adr button').count(), 0)
        pg.keyboard.press('Escape')
        pg.locator('.kim-dialog').wait_for(state='detached')
        # … und eine, die es dort nicht mehr gibt: erst der Hinweis, dann die Suche nach dem Namen, ersetzen nur nach Rückfrage
        with contextlib.closing(test_kontaktliste.sqlite3.connect(self.db)) as db, db:
            db.execute("UPDATE bereiche SET kim = 'alt@beispiel.kim.telematik' WHERE pos = 0")
        pg.reload(wait_until='networkidle')
        pg.locator('.vz-kim [data-kim-suche]').click()
        self.fertig(pg, 'steht dort nicht mehr')
        self.bild(pg, 'abgleich-1280')
        pg.get_by_role('button', name='Nach dem Namen suchen').click()
        self.fertig(pg, 'Ein Treffer.')
        pg.locator('.kim-dialog').get_by_role('button', name='Übernehmen').first.click()
        pg.get_by_text('Dort steht bisher „alt@beispiel.kim.telematik“. Ersetzen?').wait_for()
        self.assertEqual(self.kim(), 'alt@beispiel.kim.telematik')
        self.bild(pg, 'ersetzen-1280')
        pg.locator('.kim-dialog').get_by_role('button', name='Abbrechen').click()
        pg.locator('.kim-dialog').get_by_role('button', name='Übernehmen').first.click()
        pg.get_by_role('button', name='Ersetzen').click()
        pg.get_by_text('KIM-Adresse übernommen.').wait_for()
        self.assertEqual(self.kim(), KIM)

    def test_neuer_kontakt(self):
        self.basis()
        pg = self.seite('/verwaltung/patienten?art=fest', 390)
        pg.get_by_role('button', name='Aus dem KIM-Verzeichnis anlegen').click()
        d = pg.locator('.kim-dialog')
        self.assertTrue(pg.evaluate("document.activeElement.matches('.kim-dialog input')"))
        d.get_by_role('button', name='Suchen').click()
        self.fertig(pg, 'mindestens 3 Zeichen')
        d.get_by_label('Name').fill('Störung')
        pg.keyboard.press('Enter')
        self.fertig(pg, 'Der Konnektor antwortet nicht.')
        d.get_by_label('Name').fill('gibtesnicht')
        pg.keyboard.press('Enter')
        self.fertig(pg, 'Nichts gefunden.')
        d.get_by_label('Name').fill('muster')
        pg.keyboard.press('Enter')
        self.fertig(pg, '2 Treffer.')
        self.bild(pg, 'dialog-390')
        self.breit(pg)
        self.assertLessEqual(d.evaluate('e => e.scrollWidth - e.clientWidth'), 0)
        d.locator('li', has_text='Praxis Dr. Muster').get_by_role('button', name='Als Kontakt anlegen').click()
        pg.wait_for_url('**/verwaltung/patienten?art=fest&id=*')
        self.assertEqual(pg.locator('[name=name]').input_value(), 'Praxis Dr. Muster')
        self.assertEqual(self.wert("SELECT p.symbol, p.anschrift, b.kim FROM patienten p JOIN bereiche b ON b.rid = p.rid WHERE p.nachname = 'Praxis Dr. Muster'"),
                         ('arztpraxis', 'Hauptstr. 5\n12345 Musterstadt', 'praxis@beispiel.kim.telematik'))
        self.breit(pg)
        self.bild(pg, 'eintrag-390')
        # Schon eingetragen: kein zweiter Eintrag, sondern der Weg dorthin
        pg = self.seite('/verwaltung/patienten?art=fest&q=Dr.+Muster+Praxis+neu', 820)
        pg.locator('.vz-kimneu button').click()
        d = pg.locator('.kim-dialog')
        self.fertig(pg, 'Nichts gefunden.')
        d.get_by_label('Name').fill('Praxis')
        pg.keyboard.press('Enter')
        d.get_by_text('Steht schon bei „Praxis Dr. Muster“').wait_for()
        self.bild(pg, 'schon-da-820')
        d.get_by_role('link', name='Eintrag öffnen').click()
        pg.wait_for_url('**id=*')

        # Im Formular eines neuen Eintrags: füllt nur Leeres, gespeichert wird mit dem Formular
        pg = self.seite('/verwaltung/patienten?art=fest&neu=1', 820)
        pg.locator('.vz-form [name=name]').fill('Apotheke')
        pg.locator('.vz-kim [data-kim-suche]').click()
        pg.locator('.kim-dialog').get_by_role('button', name='Übernehmen').click()
        pg.get_by_text('Eingetragen. Bitte noch speichern.').wait_for()
        self.assertEqual([pg.locator(f'.vz-form [name={n}]').input_value() for n in ('name', 'kim', 'anschrift')],
                         ['Apotheke', 'apotheke@beispiel.kim.telematik', 'Marktplatz 3\n12345 Musterstadt'])
        self.assertTrue(pg.locator('.vz-form [name=symbol][value=apotheke]').is_checked())
        self.assertIsNone(self.wert("SELECT 1 FROM patienten WHERE nachname = 'Apotheke'"))

    def test_knopf_im_modul(self):
        """Ein Modul lädt den Knopf nach: Er erscheint, legt an oder trägt beim vorhandenen Kontakt ein und meldet das Ergebnis."""
        self.basis()
        pg = self.heim()
        pg.evaluate("""() => { window.gemeldet = []; document.addEventListener('ph-kim-kontakt', e => window.gemeldet.push(e.detail));
            const d = document.createElement('div'); d.innerHTML = '<button type="button" id="probe" class="secondary" data-kim-suche '
                + 'data-name="Seniorenheim" data-fax="030 5550129" data-telefon="030 5550120" hidden>KIM-Adresse suchen</button>';
            document.querySelector('main').prepend(d); }""")
        pg.locator('#probe').click()
        self.fertig(pg, 'Ein Treffer.')
        pg.locator('.kim-dialog').get_by_role('button', name='Als Kontakt anlegen').first.click()
        pg.get_by_text('„Seniorenheim Beispiel · Wohnbereich 1“ steht schon im Verzeichnis (gleiche Telefonnummer).').wait_for()
        self.bild(pg, 'aehnlich-1280')
        pg.get_by_role('button', name='Dort eintragen').click()
        pg.get_by_text('KIM-Adresse übernommen.').wait_for()
        self.assertEqual(self.kim(1), KIM)
        self.assertEqual(pg.evaluate('window.gemeldet'), [{'rid': self.rid['heim'], 'bid': self.rid['wb'], 'name': 'Seniorenheim Beispiel · Wohnbereich 1', 'kim': KIM}])
        # Verbirgt das Modul den Knopf danach selbst, bleibt er verborgen
        pg.evaluate("() => { document.getElementById('probe').hidden = true; document.querySelector('main').append(document.createElement('div')); }")
        pg.wait_for_timeout(100)
        self.assertFalse(pg.locator('#probe').is_visible())

    def test_abgleich_legt_kontakt_an(self):
        """Bekannt ist nur die KIM-Adresse (Absender eines Dokuments): Der Abgleich findet sie, ein Klick legt den Kontakt an."""
        self.basis()
        pg = self.heim()
        pg.evaluate("""() => { const d = document.createElement('div');
            d.innerHTML = '<button type="button" id="probe" data-kim-suche data-name="Muster" data-kim="apotheke@beispiel.kim.telematik" hidden>Nachsehen</button>';
            document.querySelector('main').prepend(d); }""")
        pg.locator('#probe').click()
        self.fertig(pg, 'steht so im KIM-Verzeichnis')
        pg.locator('.kim-dialog').get_by_role('button', name='Als Kontakt anlegen').click()
        pg.get_by_text('„Apotheke Muster“ steht jetzt im Verzeichnis.').wait_for()
        self.assertEqual(self.wert("SELECT b.kim FROM patienten p JOIN bereiche b ON b.rid = p.rid WHERE p.nachname = 'Apotheke Muster'")[0], 'apotheke@beispiel.kim.telematik')

    def test_ohne_einrichtung(self):
        self.basis()
        pathlib.Path(self.tmp, 'kimsuche/stand/status.json').write_text('{}')
        pg = self.heim()
        self.assertEqual(pg.locator('button[data-kim-suche]').count(), 2)
        self.assertEqual(pg.locator('button[data-kim-suche]:visible').count(), 0)
        self.assertFalse(pg.locator('.vz-kimneu').is_visible())

    def test_arztpraxis_und_voreinstellung(self):
        """Fachrichtung und Ärzte stehen nur bei der Arztpraxis; die Voreinstellung der Praxis steht am Patienten."""
        self.basis()
        pg = self.seite('/verwaltung/patienten?art=fest&neu=1', 390)
        arzt = pg.locator('.vz-arzt')
        self.assertFalse(arzt.is_visible())
        pg.locator('.vz-artwahl label', has_text='Apotheke').click()
        self.assertFalse(arzt.is_visible())
        pg.locator('.vz-artwahl label', has_text='Arztpraxis').click()
        self.assertTrue(arzt.is_visible())
        pg.locator('[name=name]').fill('Praxis am Markt')
        pg.locator('[name=telefon]').fill('030 8880100')
        pg.locator('[name=fach]').fill('Kardiologie')
        pg.locator('[name=aerzte]').fill('Dr. Erika Beispiel, Kardiologie\nDr. Max Muster')
        for breite in (390, 820, 1280):
            pg.set_viewport_size({'width': breite, 'height': 900})
            self.breit(pg)
            self.bild(pg, f'arztpraxis-{breite}')
        pg.locator('.vz-form button.primary').click()
        pg.goto(pg.url.split('/verwaltung')[0] + '/verwaltung/patienten?art=fest&q=erika')
        self.assertEqual(pg.locator('.vz-zeile').count(), 1)
        self.assertIn('Kardiologie', pg.locator('.vz-zeile').inner_text())
        pg.goto(pg.url.split('/verwaltung')[0] + '/verwaltung/patienten?ansicht=einstellungen')
        pg.locator('#antworten label', has_text='SMS').click()
        pg.locator('#antworten button.primary').click()
        pg.get_by_text('Gespeichert.').wait_for()
        self.assertTrue(pg.locator('#antworten input[value=sms]').is_checked())
        pg.goto(pg.url.split('/verwaltung')[0] + '/verwaltung/patienten?neu=1')
        pg.get_by_text('Voreinstellung (SMS)').wait_for()
        for breite in (390, 820, 1280):
            pg.set_viewport_size({'width': breite, 'height': 900})
            self.breit(pg)
        self.bild(pg, 'patient-vorgabe')

    def test_standardweg(self):
        self.basis()
        for breite in (1280, 820, 390):
            pg = self.heim(breite)
            weg = pg.locator('.vz-antwortweg')
            self.assertEqual(weg.locator('label').all_inner_texts(), ['Automatisch', 'KIM', 'Fax', 'E-Mail', 'Anruf'])
            weg.get_by_text('Automatisch', exact=True).click()
            self.assertFalse(weg.locator('.vz-weg-fehlt').is_visible())
            weg.get_by_text('Fax', exact=True).click()
            weg.get_by_text('Hier ist keine Faxnummer eingetragen. Bis dahin gilt „Automatisch“.').wait_for()
            weg.scroll_into_view_if_needed()
            self.bild(pg, f'standardweg-{breite}')
            self.breit(pg)
            pg.locator('.vz-form [name=fax]').fill('030 5550199')
            weg.locator('.vz-weg-fehlt').wait_for(state='hidden')
        pg.locator('.vz-form button.primary').first.click()
        pg.get_by_text('Gespeichert.').wait_for()
        self.assertEqual(self.wert(f"SELECT antwortweg FROM patienten WHERE rid = {self.rid['heim']}")[0], 'fax')

        for breite in (1280, 390):
            pg = self.seite(f"/verwaltung/patienten?id={self.rid['max']}", breite)
            zeile = pg.locator('#einwilligungen .vz-einw', has_text='Antworten')
            self.assertEqual(zeile.locator('.vz-seg label').all_inner_texts(), ['Automatisch', 'SMS', 'E-Mail', 'Anruf'])
            zeile.get_by_text('SMS', exact=True).click()
            zeile.get_by_text('Hier ist keine Handynummer eingetragen.').wait_for()      # eine Festnetznummer steht da
            zeile.scroll_into_view_if_needed()
            self.bild(pg, f'patient-{breite}')
            self.breit(pg)
            zeile.get_by_text('Anruf', exact=True).click()
            zeile.locator('.vz-weg-fehlt').wait_for(state='hidden')
        pg.locator('#einwilligungen .vz-fuss button').click()
        pg.get_by_text('Gespeichert.').wait_for()
        self.assertEqual(self.wert(f"SELECT antwortweg FROM patienten WHERE rid = {self.rid['max']}")[0], 'telefon')


if __name__ == '__main__':
    unittest.main()
