"""Formular der Online-Anfrage (WordPress-Plugin) im echten Browser: Urlaubshinweis (die Seite kommt „aus dem Zwischenspeicher“, das Datum entscheidet),
Sperre ohne laufendes Skript, Angaben nach dem Absenden und beim Verlassen vergessen.
Seite aus modules/homepage/tests/urlaub.php mit erfundenen Praxen; ohne Playwright oder Chrome übersprungen. BILDER=<Ordner> legt Bilder ab."""
import datetime
import os
import re
import subprocess
import tempfile
import unittest
from pathlib import Path

try:
    from playwright.sync_api import sync_playwright
except ImportError:
    sync_playwright = None

WURZEL = Path(__file__).resolve().parents[2]


@unittest.skipUnless(sync_playwright, 'Playwright fehlt')
class Urlaubshinweis(unittest.TestCase):
    def test_nach_datum(self):
        with tempfile.TemporaryDirectory() as t, sync_playwright() as p:
            seite = Path(t) / 'anfrage.html'
            subprocess.run(['php', str(WURZEL / 'modules/homepage/tests/urlaub.php'), str(seite)], check=True, timeout=60)
            chrome = '/usr/bin/google-chrome' if Path('/usr/bin/google-chrome').exists() else None
            try:
                browser = p.chromium.launch(executable_path=chrome, args=['--no-sandbox'])
            except Exception as e:   # noqa: BLE001 – kein Browser auf diesem Rechner
                self.skipTest(f'kein Browser: {e}')
            for tag, breite, melden in (('2026-12-10', 1440, None), ('2026-12-22', 1440, 'Wir melden uns ab Montag, 04.01.2027.'),
                    ('2026-12-28', 390, 'Wir melden uns ab Montag, 04.01.2027.')):
                with self.subTest(tag=tag):
                    kontext = browser.new_context(viewport={'width': breite, 'height': 900}, timezone_id='Europe/Berlin', locale='de-DE')
                    s = kontext.new_page()
                    fehler = []
                    s.on('pageerror', lambda e, f=fehler: f.append(str(e)))
                    s.route('https://**', lambda r: r.abort())   # keine Anfrage nach draußen
                    s.clock.set_fixed_time(datetime.datetime.fromisoformat(tag + 'T10:00:00+01:00'))
                    s.goto(seite.as_uri())
                    oben = s.locator('.ph-anfrage > .ph-af-urlaub')
                    s.locator('input[name=art][value=rezept]').check(force=True)
                    hinweis = s.locator('.ph-af-hinweis').inner_text()
                    if melden is None:
                        self.assertFalse(oben.is_visible())
                        self.assertIn('am nächsten Werktag', hinweis)
                    else:
                        self.assertIn('im Urlaub.', oben.inner_text())
                        self.assertIn(melden, oben.inner_text())
                        self.assertIn(melden, hinweis)
                        self.assertNotIn('nächsten Werktag', hinweis)
                        self.assertEqual(oben.locator('a').get_attribute('href'), 'tel:08001112223' if tag == '2026-12-22' else 'tel:08004445556')
                        # Bestätigung nach dem Senden: derselbe Hinweis
                        s.evaluate("document.querySelector('.ph-af-fertig').hidden = false")
                        self.assertIn('Vertretung', s.locator('.ph-af-fertig .ph-af-urlaub').inner_text())
                    self.assertTrue(s.evaluate('document.documentElement.scrollWidth <= innerWidth'))
                    self.assertEqual(fehler, [])
                    if os.environ.get('BILDER'):
                        s.screenshot(path=f"{os.environ['BILDER']}/urlaub-{tag}.png", full_page=True)
                    kontext.close()
            browser.close()

    def test_sperre_und_vergessen(self):
        with tempfile.TemporaryDirectory() as t, sync_playwright() as p:
            seite = Path(t) / 'anfrage.html'
            subprocess.run(['php', str(WURZEL / 'modules/homepage/tests/urlaub.php'), str(seite)], check=True, timeout=60)
            chrome = '/usr/bin/google-chrome' if Path('/usr/bin/google-chrome').exists() else None
            try:
                browser = p.chromium.launch(executable_path=chrome, args=['--no-sandbox'])
            except Exception as e:   # noqa: BLE001 – kein Browser auf diesem Rechner
                self.skipTest(f'kein Browser: {e}')
            # Skript läuft nicht: nichts bedienbar, der Hinweis steht da
            kontext = browser.new_context(java_script_enabled=False, locale='de-DE')
            s = kontext.new_page()
            s.goto(seite.as_uri())
            for feld in ('input[name=vorname]', 'textarea[name=nachricht]', 'input[name=einwilligung]', '.ph-af-senden', 'input[name=art][value=rezept]'):
                self.assertTrue(s.locator(feld).is_disabled(), feld)
            self.assertIn('JavaScript einschalten', s.locator('body').inner_text())
            kontext.close()

            kontext = browser.new_context(viewport={'width': 1000, 'height': 900}, timezone_id='Europe/Berlin', locale='de-DE')
            s = kontext.new_page()
            fehler, pakete, html = [], [], seite.read_text(encoding='utf-8')
            s.on('pageerror', lambda e: fehler.append(str(e)))

            def homepage(r):
                if 'rest_route' not in r.request.url:
                    r.fulfill(content_type='text/html', body=html)
                elif r.request.method == 'POST':
                    pakete.append(r.request.post_data_json['paket'])
                    r.fulfill(json={'ok': True, 'nummer': 'A1B2C3'})
                else:
                    r.fulfill(json={'ok': True, 'ticket': 'x', 'bits': 1})
            s.route(re.compile('^https://'), homepage)
            s.clock.install(time=datetime.datetime.fromisoformat('2026-12-10T10:00:00+01:00'))
            s.goto('https://www.example.org/anfrage/')

            def ausfuellen(nachricht):
                s.locator('input[name=art][value=sonstiges]').check(force=True)
                for feld, wert in (('vorname', 'Erika'), ('nachname', 'Beispiel'), ('geburtsdatum', '1970-01-02'), ('telefon', '0170 0000000')):
                    s.locator(f'input[name={feld}]').fill(wert)
                s.locator('textarea[name=nachricht]').fill(nachricht)
                s.locator('input[name=einwilligung]').check()

            fertig, name = s.locator('.ph-af-fertig'), s.locator('input[name=nachname]')
            ausfuellen('Bitte um Rückruf.')
            s.locator('.ph-af-senden').click()
            fertig.wait_for(state='visible')
            self.assertEqual(s.locator('.ph-af-nummer').inner_text(), 'A1B2C3')
            # „Weiteres Anliegen“ innerhalb von zwei Minuten: Stammdaten bleiben, die Uhr steht
            s.clock.run_for(60_000)
            self.assertEqual(name.input_value(), 'Beispiel')
            s.locator('.ph-af-neu').click()
            s.clock.run_for(180_000)
            self.assertEqual(name.input_value(), 'Beispiel')
            self.assertEqual(s.locator('textarea[name=nachricht]').input_value(), '')
            # sonst nach zwei Minuten alles leer und die Bestätigung zu
            ausfuellen('ü' * 1500)
            s.locator('.ph-af-senden').click()
            fertig.wait_for(state='visible')
            s.clock.run_for(119_000)
            self.assertTrue(fertig.is_visible())
            s.clock.run_for(2_000)
            self.assertFalse(fertig.is_visible())
            for feld in ('vorname', 'nachname', 'geburtsdatum', 'telefon'):
                self.assertEqual(s.locator(f'input[name={feld}]').input_value(), '', feld)
            self.assertFalse(s.locator('input[name=einwilligung]').is_checked())
            self.assertEqual([len(x['ct']) for x in pakete], [len(pakete[0]['ct'])] * 2)
            # Seite verlassen und zurück: nichts steht mehr da
            ausfuellen('Nur angefangen.')
            s.goto('about:blank')
            s.go_back()
            s.locator('.ph-af-kacheln').wait_for()
            self.assertEqual([name.input_value(), s.locator('textarea[name=nachricht]').input_value()], ['', ''])
            self.assertEqual(fehler, [])
            kontext.close()
            browser.close()


if __name__ == '__main__':
    unittest.main()
