"""„Antworten“ am Anliegen im echten Browser: Wegwahl, Text bleibt beim Wechsel, PDFs zur KIM-Nachricht, KIM zu einem Anruf mit „Rückgängig“,
Adresse aus dem KIM-Verzeichnis übernommen, Meldung nach einer Ablehnung, PC und Handy. Nur erfundene Daten; verschickt wird nichts."""
import json
import os
import pathlib
import shutil
import subprocess
import sys
import tempfile
import unittest

try:
    from playwright.sync_api import sync_playwright
except ImportError:
    sync_playwright = None

sys.path.insert(0, str(pathlib.Path(__file__).parent))
from test_hausbesuche import BROWSER, LEISE, starten  # noqa: E402

PDF = b'%PDF-1.4\nerfunden\n%%EOF\n'


@unittest.skipIf(sync_playwright is None, 'playwright nicht installiert')
class Antworten(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.mkdtemp()
        self.addCleanup(shutil.rmtree, self.tmp, True)
        pw = sync_playwright().start()
        self.addCleanup(pw.stop)
        try:
            self.browser = pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox'], **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:
            self.skipTest(f'kein Browser: {e}')
        self.addCleanup(self.browser.close)
        env = dict(os.environ, VORSCHAU_DATEN=self.tmp, OMP_THREAD_LIMIT='1', PHP_CLI_SERVER_WORKERS='3')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], env=env, check=True, **LEISE)
        r = subprocess.run(['php', 'scripts/modul-vorschau/init-telefon-antworten.php'], env=env, check=True, capture_output=True, text=True)
        self.ids = json.loads(r.stdout)
        p, self.url = starten('scripts/modul-vorschau/router.php', env)
        self.addCleanup(lambda: (os.killpg(p.pid, 15), p.wait()))
        self.kim = pathlib.Path(self.tmp, 'austausch/dokumente_telefon/kim')

    def seite(self, wer, breite=1280):
        handy = breite < 760
        kontext = self.browser.new_context(viewport={'width': breite, 'height': 900}, locale='de-DE', has_touch=handy, is_mobile=handy)
        self.addCleanup(kontext.close)
        pg = kontext.new_page()
        pg.on('pageerror', lambda e: self.fail(str(e)))
        pg.goto(f'{self.url}/telefon/?bereich=neu&id={self.ids.get(wer, wer)}', wait_until='networkidle')
        return pg

    def breit(self, pg):
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0, 'Seite zu breit')

    @staticmethod
    def feld(pg):
        pg.get_by_role('button', name='Antworten', exact=True).click()
        f = pg.locator('#tf-schreiben')
        f.wait_for()
        return f

    def auftraege(self):
        return sorted(self.kim.glob('auftraege/*.json'))

    def test_kim_mit_pdf_und_zurueck(self):
        pg = self.seite('heim')
        f = self.feld(pg)
        links, rechts = pg.locator('.tf-aktionen').bounding_box(), f.bounding_box()
        self.assertGreaterEqual(rechts['x'], links['x'] + links['width'])            # rechts neben dem Anliegen
        self.breit(pg)
        self.assertEqual(f.locator('[aria-pressed="true"]').inner_text(), 'KIM')
        self.assertEqual(f.locator('[name="betreff"]').input_value(), 'Ihre Anfrage an unsere Praxis')
        f.locator('textarea:visible').fill('Der Plan liegt bei.')
        datei = f.locator('input[type="file"]')
        datei.set_input_files({'name': 'kein.pdf', 'mimeType': 'application/pdf', 'buffer': b'nur Text'})
        f.get_by_text('Das ist kein PDF').wait_for()
        datei.set_input_files([{'name': n, 'mimeType': 'application/pdf', 'buffer': PDF} for n in ('Plan A.pdf', 'Plan B.pdf', 'Plan C.pdf')])
        f.locator('li[data-nr]').nth(2).wait_for()
        self.assertFalse(f.locator('.tf-pdf-dazu').is_visible())                     # mehr als drei nimmt Dokumente hier nicht
        f.get_by_role('button', name='Plan B.pdf entfernen').click()
        f.get_by_role('button', name='Plan B.pdf entfernen').wait_for(state='detached')
        self.assertTrue(f.locator('.tf-pdf-dazu').is_visible())
        haken = f.locator('[data-weg-teil="kim"] input[name="erledigt"]')
        haken.uncheck()
        self.assertEqual(f.locator('[data-senden-text]:visible').inner_text(), 'Per KIM senden')
        haken.check()
        f.get_by_role('button', name='Per KIM senden und erledigt').click()
        pg.wait_for_load_state('networkidle')
        self.assertEqual(len(self.auftraege()), 1)
        a = json.loads(self.auftraege()[0].read_text())
        self.assertEqual((a['art'], a['kennung']), ('neu', self.ids['heim']))
        self.assertNotIn('pflegedienst', self.auftraege()[0].read_text())
        self.assertEqual(len(list(self.kim.glob('anhaenge/*.enc'))), 2)
        # „Rückgängig“: nichts geht hinaus, Text und Anhänge sind wieder da
        pg.get_by_role('button', name='Rückgängig').first.click()
        pg.wait_for_load_state('networkidle')
        self.assertEqual(self.auftraege(), [])
        self.assertEqual(list(self.kim.glob('anhaenge/*.enc')), [])
        f = pg.locator('#tf-schreiben')
        f.wait_for()
        self.assertEqual(f.locator('textarea:visible').input_value(), 'Der Plan liegt bei.')
        self.assertEqual(f.locator('li[data-nr]').count(), 2)

    def test_wechsel_behaelt_text(self):
        """Zwei Wege: Geschriebenes wandert mit, eine unberührte Vorlage bleibt bei ihrem Weg."""
        pg = self.seite('praxis')
        self.assertEqual(pg.get_by_role('button', name='Antworten', exact=True).count(), 0)      # noch kein Weg
        pg.evaluate("document.dispatchEvent(new CustomEvent('ph-kim-kontakt', {detail: {rid: 1, bid: 0, name: 'Praxis Beispiel', kim: 'praxis@beispiel.kim.telematik'}}))")
        f = pg.locator('#tf-schreiben')
        f.wait_for()                                                                 # erster Weg: das Feld öffnet sich gleich
        self.assertIn('praxis@beispiel.kim.telematik', f.inner_text())
        self.assertEqual(f.locator('[name="kim_an"]').input_value(), 'praxis@beispiel.kim.telematik')
        pg = self.seite('patient')
        f = self.feld(pg)
        self.assertEqual([x.strip() for x in f.locator('[data-weg]:visible').all_inner_texts()], ['SMS'])
        self.assertFalse(f.locator('textarea:visible').input_value() == '')          # Vorlage vorgewählt wie bisher

    def test_zwei_wege(self):
        mail = self.ids['heim'][:8] + '_104000_mail-0a1b2c3d4e5f'
        pg = self.seite(mail)
        f = self.feld(pg)
        self.assertEqual(f.locator('[aria-pressed="true"]').inner_text(), 'E-Mail')
        sms = f.locator('[data-weg="sms"]')
        vorlage = f.locator('[data-weg-teil="sms"] textarea').input_value()
        sms.click()
        self.assertEqual(f.locator('textarea:visible').input_value(), vorlage)
        f.locator('[data-weg="mail"]').click()
        f.locator('textarea:visible').fill('Bitte nüchtern kommen.')
        sms.click()
        self.assertEqual(f.locator('textarea:visible').input_value(), 'Bitte nüchtern kommen.')
        self.assertIn('22 Zeichen', f.inner_text())
        f.locator('[data-weg="mail"]').click()
        f.locator('textarea:visible').fill('x' * 2000)
        sms.click()
        self.assertFalse(f.locator('textarea:visible').evaluate('e => e.checkValidity()'))      # zu lang: nie still gekürzt
        self.assertEqual(len(f.locator('textarea:visible').input_value()), 2000)

    def test_handy(self):
        for breite in (390, 820):
            with self.subTest(breite=breite):
                pg = self.seite('heim', breite)
                self.breit(pg)
                f = self.feld(pg)
                k = f.bounding_box()
                self.assertEqual((round(k['x']), round(k['y']), round(k['height'])), (0, 0, 900))
                self.breit(pg)
                f.locator('textarea:visible').fill('Der Plan kommt.')
                # Inzwischen hat sich die Adresse geändert: Die Meldung steht im Feld, der Text bleibt, nichts ging hinaus
                f.locator('[name="kim_an"]').evaluate("e => { e.value = 'anders@beispiel.kim.telematik'; }")
                f.locator('[data-tf-senden]:visible').click()
                pg.wait_for_load_state('networkidle')
                f = pg.locator('#tf-schreiben')
                f.locator('.error', has_text='Es wurde nichts verschickt').wait_for()
                self.assertEqual(f.locator('textarea:visible').input_value(), 'Der Plan kommt.')
                self.assertEqual(self.auftraege(), [])
                f.get_by_role('button', name='schließen').click()
                self.assertFalse(f.is_visible())


if __name__ == '__main__':
    unittest.main()
