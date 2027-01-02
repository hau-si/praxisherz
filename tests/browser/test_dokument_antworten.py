"""Ein Knopf „Antworten“ am Dokument im echten Browser: Wegwahl, der Text bleibt, PDF-Anhänge (auch durch Ziehen), Fax direkt auf dem Fax,
„Senden und erledigt“ mit „Rückgängig“, „Senden“ per KIM, KIM-Verzeichnis. PC, Tablet und Handy. Nur erfundene Daten."""
import contextlib
import json
import pathlib
import sqlite3
import sys
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).parent))
sys.path.insert(0, str(pathlib.Path(__file__).resolve().parents[2] / 'modules/dokumente/tests'))
import test_kim_nachricht  # noqa: E402
import test_kontaktliste  # noqa: E402

TEXT = 'Bitte Ramipril unverändert weitergeben.'


@unittest.skipUnless(test_kontaktliste.sync_playwright, 'Playwright fehlt')
class DokumentAntworten(unittest.TestCase):
    setUp = test_kontaktliste.Kontaktliste.setUp
    server = test_kontaktliste.Kontaktliste.server
    module = test_kontaktliste.Kontaktliste.module
    breit = test_kontaktliste.Kontaktliste.breit
    clientmodul = test_kim_nachricht.KimNachricht.clientmodul
    bild = test_kim_nachricht.KimNachricht.bild

    def seite(self, pfad, breite=1400):
        pg = test_kontaktliste.Kontaktliste.seite(self, pfad, breite)
        pg.set_default_timeout(12000)
        return pg

    def sql(self, sql, *werte):
        with contextlib.closing(sqlite3.connect(f'{self.tmp}/module/dokumente/dokumente.db')) as db, db:
            return db.execute(sql, werte).fetchone()

    def heim(self, **felder):
        """Wege des Heims im Verzeichnis, das die Faxe schickt; liefert eines dieser Faxe."""
        datei = next(pathlib.Path(self.tmp, 'module').glob('**/patienten.sqlite'))
        with contextlib.closing(sqlite3.connect(datei)) as db, db:
            for feld, wert in felder.items():
                self.assertEqual(db.execute(f"UPDATE bereiche SET {feld} = ? WHERE fax LIKE '%5550177'", (wert,)).rowcount, 1)
        return self.sql("SELECT id FROM dokumente WHERE quelle = 'fax' AND herkunft = '0305550177' AND status = 'offen' ORDER BY id DESC LIMIT 1")[0]

    def mail_an(self):
        datei = next(pathlib.Path(self.tmp, 'module').glob('**/verbindungen/dokumente.json'))
        d = json.loads(datei.read_text())
        d['nachrichten'] = {'sms': False, 'mail': True}
        datei.write_text(json.dumps(d))

    def pdf(self, *namen):
        return [{'name': n, 'mimeType': 'application/pdf', 'buffer': test_kim_nachricht.echte_pdf()} for n in namen]

    def test_wege_text_und_anhaenge(self):
        self.module()
        box = self.clientmodul()
        self.mail_an()
        nr = self.heim(kim='heim@beispiel.kim.telematik', email='heim@example.org')
        for breite in (1280, 1024, 820, 390):
            with self.subTest(breite=breite):
                pg = self.seite(f'/dokumente/?id={nr}', breite)
                self.assertEqual(pg.get_by_role('button', name='Antworten', exact=True).count() + pg.get_by_role('link', name='Antworten', exact=True).count(), 1)
                self.assertEqual(pg.get_by_text('Per KIM antworten').count(), 0)
                self.bild(pg, 'dok', breite)
                pg.get_by_role('button', name='Antworten', exact=True).click()          # ein Klick, dann lässt sich schreiben
                feld = pg.locator('.dk-antwortfeld')
                feld.wait_for()
                wege = feld.locator('.ph-aw-wege button')
                self.assertEqual(wege.all_inner_texts()[:3], ['KIM', 'Fax', 'E-Mail'])
                self.assertEqual(feld.locator('.ph-aw-wege [aria-pressed=true]').inner_text(), 'KIM')
                text = feld.locator('textarea')
                self.assertTrue(text.evaluate('t => t === document.activeElement'))
                self.breit(pg)
                # Das Dokument bleibt daneben lesbar; am Handy füllt das Feld den Schirm
                r, d = feld.bounding_box(), pg.locator('.dk-dok').bounding_box()
                if breite > 900:
                    self.assertGreaterEqual(r['x'], d['x'] + d['width'])
                    self.assertGreater(d['width'], 300 if breite < 1200 else 500)
                else:
                    self.assertEqual((r['x'], r['y'], r['height']), (0, 0, 900))
                    self.assertGreaterEqual(r['width'], breite - 16)          # bis auf die Bildlaufleiste
                text.fill(TEXT)
                feld.locator('[data-dk-anhang]').set_input_files(self.pdf('Plan.pdf', 'Labor.pdf'))
                eigene = feld.locator('.ph-aw-anhang li:has(input[name="anhang[]"])')
                eigene.nth(1).wait_for()
                # Ziehen auf das Feld
                daten = pg.evaluate_handle('b => { const t = new DataTransfer();'
                                     ' t.items.add(new File([new Uint8Array(b)], "Gezogen.pdf", {type: "application/pdf"})); return t; }', list(test_kim_nachricht.echte_pdf()))
                feld.dispatch_event('drop', {'dataTransfer': daten})
                eigene.nth(2).wait_for()
                feld.get_by_role('button', name='Labor.pdf nicht mitschicken').click()
                self.assertEqual(eigene.count(), 2)
                self.bild(pg, 'feld', breite)
                self.breit(pg)
                # Das Fax abwählen und wieder dazunehmen
                feld.locator('[data-dk-anhangfest] button').click()
                self.assertTrue(feld.locator('[name=mit_dok]').is_disabled())
                feld.get_by_role('button', name='wieder anhängen').click()
                self.assertFalse(feld.locator('[name=mit_dok]').is_disabled())
                # Andere Wege: derselbe Text, per E-Mail ohne Anhänge
                feld.get_by_role('button', name='E-Mail', exact=True).click()
                self.assertEqual(text.input_value(), TEXT)
                self.assertFalse(feld.locator('.ph-aw-anhang').is_visible())
                feld.get_by_role('button', name='Per E-Mail senden').wait_for()
                feld.get_by_text('heim@example.org').wait_for()
                self.bild(pg, 'mail', breite)
                # Fax: direkt auf dem Fax schreiben, der Text ist schon da; zurück zu KIM mit Text und Anhängen
                feld.get_by_role('button', name='Fax', exact=True).click()
                pg.wait_for_url('**antwort=1*')
                pg.locator('.dk-af-text').wait_for()
                self.assertEqual(pg.locator('.dk-af-text').input_value(), TEXT)
                self.breit(pg)
                self.bild(pg, 'faxmodus', breite)
                pg.locator('.dk-faxwege').get_by_role('button', name='KIM').click()
                pg.wait_for_url('**antwort=kim*')
                feld.wait_for()
                self.assertEqual((text.input_value(), eigene.count()), (TEXT, 2))
                feld.get_by_role('button', name='Per KIM senden').click()
                pg.get_by_text('Die Antwort geht gleich per KIM hinaus.').first.wait_for()
                self.assertEqual(self.sql('SELECT an, stand, mit_dok, (SELECT COUNT(*) FROM kim_anhaenge k WHERE k.antwort = a.id) FROM kim_antworten a ORDER BY id DESC LIMIT 1'),
                                 ('heim@beispiel.kim.telematik', 'wartet', 1, 2))
                self.assertEqual(pg.get_by_role('button', name='Antworten', exact=True).count(), 0)          # unterwegs: nicht noch eine
                self.sql('DELETE FROM kim_antworten')
                # Gesendetes ist vergessen
                pg.goto(self.url + f'/dokumente/?id={nr}&antwort=kim', wait_until='networkidle')
                self.assertEqual((text.input_value(), eigene.count()), ('', 0))
                # Esc schließt das Feld
                text.press('Escape')
                feld.wait_for(state='hidden')
        self.assertEqual(box.get('zahl', 0), 0)            # gesendet wird erst vom Dienst

    def test_erledigt_und_rueckgaengig(self):
        self.module()
        self.clientmodul()
        nr = self.heim(kim='heim@beispiel.kim.telematik')
        self.sql('UPDATE dokumente SET dringend = 0 WHERE id = ?', nr)
        pg = self.seite(f'/dokumente/?id={nr}')
        pg.get_by_role('button', name='Antworten', exact=True).click()
        pg.locator('.dk-antwortfeld textarea').fill(TEXT)
        pg.get_by_role('button', name='Senden und erledigt').click()
        pg.locator('.dk-rueck').wait_for()
        self.assertEqual(self.sql('SELECT status FROM dokumente WHERE id = ?', nr)[0], 'erledigt')
        self.assertNotIn(f'id={nr}', pg.url)
        pg.locator('.dk-rueck').get_by_role('button', name='Rückgängig').click()
        pg.get_by_text('Die Antwort wurde nicht gesendet').first.wait_for()
        self.assertEqual((self.sql('SELECT status FROM dokumente WHERE id = ?', nr)[0], self.sql('SELECT COUNT(*) FROM kim_antworten')[0]), ('offen', 0))

    def test_fax_ein_klick(self):
        """Ohne KIM (und mit dem Standardweg Fax) schreibt „Antworten“ wie immer mit einem Klick auf das Fax."""
        self.module()
        nr = self.heim()
        for breite in (1280, 390):
            pg = self.seite(f'/dokumente/?id={nr}', breite)
            pg.get_by_role('link', name='Antworten', exact=True).click()
            pg.locator('.dk-af-text').wait_for()
            self.breit(pg)

    def test_senden_per_kim(self):
        self.module()
        box = self.clientmodul()
        nr = self.heim(kim='heim@beispiel.kim.telematik')
        for n, breite in enumerate((1280, 390), 1):
            pg = self.seite(f'/dokumente/?id={nr}', breite)
            klappe = pg.locator('[data-dk-sendefeld]')
            klappe.locator('summary').first.click()
            klappe.get_by_role('button', name='KIM', exact=True).click()
            klappe.locator('input[name=an]').last.fill('heim@beispiel.kim.telematik')
            self.breit(pg)
            self.bild(pg, 'senden', breite)
            klappe.get_by_role('button', name='Per KIM senden').click()
            pg.get_by_text('Per KIM gesendet: an das Clientmodul übergeben.').first.wait_for()
            self.assertEqual((box['zahl'], b'application/pdf' in box['nachricht']), (n, True))
            self.assertEqual(self.sql("SELECT status, weg FROM faxe ORDER BY id DESC LIMIT 1"), ('gesendet', 'kim'))

    def test_kim_verzeichnis(self):
        """Absender ohne KIM-Adresse: Suche anbieten; nach dem Übernehmen ist der Weg KIM da und das Getippte bleibt. Neue Nachricht: niemand gefunden."""
        self.module()
        self.clientmodul()
        nr = self.heim(email='heim@example.org')
        self.mail_an()
        basis = self.url
        kontext = self.browser.new_context(viewport={'width': 1280, 'height': 900}, locale='de-DE')
        self.addCleanup(kontext.close)
        pg = kontext.new_page()
        pg.set_default_timeout(12000)
        # So schreibt es die Basis, wenn die Suche eingerichtet ist; core.js läuft erst danach
        pg.add_init_script("new MutationObserver((_, o) => { if (document.body) {"
                           " document.body.setAttribute('data-kim-verzeichnis', '1'); o.disconnect(); } }).observe(document, {childList: true, subtree: true})")
        pg.goto(basis + f'/dokumente/?id={nr}&antwort=mail', wait_until='networkidle')
        feld = pg.locator('.dk-antwortfeld')
        feld.locator('textarea').fill(TEXT)
        knopf = feld.get_by_role('button', name='KIM-Adresse suchen')
        knopf.wait_for()
        rid = knopf.get_attribute('data-rid')
        self.heim(kim='heim@beispiel.kim.telematik')
        pg.evaluate("r => document.dispatchEvent(new CustomEvent('ph-kim-kontakt',"
                    " {detail: {rid: Number(r), bid: 0, name: 'Heim Beispiel', kim: 'heim@beispiel.kim.telematik'}}))", rid)
        pg.wait_for_url('**antwort=kim*')
        feld.get_by_role('button', name='Per KIM senden').wait_for()
        self.assertEqual(feld.locator('textarea').input_value(), TEXT)
        pg.goto(basis + '/dokumente/ausgang?kim=neu', wait_until='networkidle')
        suche = pg.locator('.dk-kimneu').get_by_role('button', name='Im KIM-Verzeichnis suchen')
        self.assertFalse(suche.is_visible())
        pg.locator('.dk-kimneu input[name=an]').fill('Praxis Unbekannt')
        suche.wait_for()
        self.assertEqual(suche.get_attribute('data-name'), 'Praxis Unbekannt')
        pg.evaluate("document.dispatchEvent(new CustomEvent('ph-kim-kontakt', {detail: {rid: 999, bid: 0, name: 'Praxis Unbekannt', kim: 'neu@beispiel.kim.telematik'}}))")
        self.assertEqual(pg.locator('.dk-kimneu input[name=an]').input_value(), 'neu@beispiel.kim.telematik')
        suche.wait_for(state='hidden')


if __name__ == '__main__':
    unittest.main()
