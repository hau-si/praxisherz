"""KIM-Filter unter Einrichtung → Verbindungen → KIM im echten Browser: Die Basis holt den Abschnitt vom Modul Dokumente, Speichern tauscht nur ihn."""
import json
import os
import pathlib
import re
import subprocess
import sys
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).parent))
import test_kontaktliste  # noqa: E402

BILDER = os.environ.get('KIM_BILDER', '')
WEG = '/verwaltung/verbindungen?v=kim'


@unittest.skipUnless(test_kontaktliste.sync_playwright, 'Playwright fehlt')
class KimFilter(unittest.TestCase):
    setUp = test_kontaktliste.Kontaktliste.setUp
    server = test_kontaktliste.Kontaktliste.server
    module = test_kontaktliste.Kontaktliste.module
    breit = test_kontaktliste.Kontaktliste.breit

    def test_einstellen(self):
        self.module()
        datei = next(pathlib.Path(self.tmp, 'module').glob('**/verbindungen/dokumente.json'))
        d = json.loads(datei.read_text())
        for f in d['postfaecher']['faecher']:
            if f['art'] == 'kim':
                f.update(an=True, host='192.0.2.10', sicher='tls', smtp_port=465, smtp_fachdienst='smtp.example.org:465')
        datei.write_text(json.dumps(d))
        html = subprocess.run(['php', 'tests/browser/kim-filter-seite.php'], cwd=test_kontaktliste.ROOT, check=True, capture_output=True, text=True).stdout
        for n, breite in enumerate((1400, 820, 390)):
            with self.subTest(breite=breite):
                kontext = self.browser.new_context(viewport={'width': breite, 'height': 900}, locale='de-DE')
                self.addCleanup(kontext.close)
                pg = kontext.new_page()
                pg.set_default_timeout(10000)
                pg.on('pageerror', lambda e: self.fail(str(e)))
                pg.route(re.compile('/verwaltung/verbindungen'), lambda r: r.fulfill(body=html, content_type='text/html; charset=utf-8'))
                # Die Adresse im Modul führt zur Basis
                self.assertEqual(kontext.request.get(self.url + '/dokumente/einstellungen/kim-filter', max_redirects=0).headers['location'], WEG + '#kim-filter')
                pg.goto(self.url + WEG + '#kim-filter', wait_until='networkidle')
                teil = pg.locator('details#kim-filter')
                an = teil.get_by_label('KIM-Filter einschalten')
                an.wait_for(state='visible')
                self.assertEqual(an.is_checked(), n > 0)
                self.assertEqual(teil.locator('[name=senden]').count(), 0)        # Abholen und Senden gibt es nur zusammen
                self.breit(pg)
                if n == 0:
                    pg.get_by_label('Mandant').first.fill('Ungespeichert')
                    an.check()
                    teil.get_by_label('IP-Adresse der T2med-Rechner').fill('quatsch')
                    teil.get_by_role('button', name='KIM-Filter speichern').click()
                    teil.get_by_text('ist keine IP-Adresse eines Rechners').wait_for()
                    teil.get_by_label('KIM-Filter einschalten').check()
                    teil.get_by_label('IP-Adresse der T2med-Rechner').fill('192.0.2.20')
                    teil.get_by_role('button', name='KIM-Filter speichern').click()
                    teil.get_by_text('KIM-Filter gespeichert.').wait_for()
                    self.assertEqual(pg.get_by_label('Mandant').first.input_value(), 'Ungespeichert')
                    self.assertIn('/verwaltung/verbindungen', pg.url)
                teil.get_by_text('11465', exact=True).wait_for()
                self.breit(pg)
                if BILDER:
                    teil.screenshot(path=f'{BILDER}/kim-filter-{breite}.png')


if __name__ == '__main__':
    unittest.main()
