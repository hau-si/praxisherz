"""Stellen und Lehrpraxis auf der Homepage im echten Browser (Chromium über Playwright): nachgebautes WordPress mit dem Plugin, Formular ausfüllen,
Internetadressen werden am Feld gemeldet, verschlüsselt absenden, abholen, Übernahme im Modul Personal. Nur erfundene Daten.
Ohne Playwright oder Browser übersprungen. Mit PRAXISHERZ_BILDER=<Präfix> legt der Test Bilder ab.
Aufruf: python3 -B -m unittest -v tests/browser/test_stellen_homepage.py"""
import json
import os
import pathlib
import shutil
import socket
import subprocess
import tempfile
import time
import unittest

try:
    from playwright.sync_api import expect, sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)
BILDER = os.environ.get('PRAXISHERZ_BILDER', '')


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class StellenHomepage(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-stellen-')
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0))
            cls.port = s.getsockname()[1]
        cls.basis = f'http://127.0.0.1:{cls.port}'
        cls.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{cls.port}', 'modules/homepage/tests/wp-server.php'], cwd=ROOT,
                                      stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
                                      env={'PATH': '/usr/bin:/bin', 'WP_OPTIONEN': f'{cls.tmp}/wp-optionen.json', 'WP_HOME': cls.basis})
        for _ in range(100):
            try:
                socket.create_connection(('127.0.0.1', cls.port), timeout=0.2).close()
                break
            except OSError:
                time.sleep(0.1)
        cls.pw = sync_playwright().start()
        try:
            cls.browser = cls.pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox'], **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:  # kein Browser installiert
            cls.tearDownClass()
            raise unittest.SkipTest(f'Kein Browser: {e}') from None
        cls.stand = cls.php('vorbereiten')

    @classmethod
    def tearDownClass(cls):
        if getattr(cls, 'browser', None):
            cls.browser.close()
        cls.pw.stop()
        cls.server.terminate()
        cls.server.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    @classmethod
    def php(cls, was):
        r = subprocess.run(['php', 'tests/browser/stellen-homepage.php', cls.tmp, str(cls.port), was], cwd=ROOT, capture_output=True, text=True, timeout=60, check=False)
        if r.returncode or not r.stdout.startswith('{'):
            raise AssertionError(r.stdout + r.stderr)
        return json.loads(r.stdout)

    def seite(self, pfad, breite=1100):
        s = self.browser.new_page(viewport={'width': breite, 'height': 900}, locale='de-DE')
        self.addCleanup(s.close)
        self.fehler = []
        s.on('pageerror', lambda e: self.fehler.append(str(e)))
        s.goto(self.basis + pfad)
        return s

    def bild(self, s, name):
        if BILDER:
            s.screenshot(path=f'{BILDER}{name}.png', full_page=True)

    def passt(self, s):
        self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth'), s.viewport_size['width'], 'Seite ist zu breit')

    def absenden(self, s):
        s.wait_for_timeout(4200)  # Mindestzeit des Spamschutzes
        s.click('.ph-af-senden')
        expect(s.locator('.ph-af-fertig')).to_be_visible(timeout=40000)

    def test_1_listen(self):
        self.assertTrue(self.stand['ok'])
        for breite in (1100, 390):
            s = self.seite('/stellen/', breite)
            self.assertEqual(s.locator('.ph-bw-knopf').count(), 6)
            self.passt(s)
            self.bild(s, f'liste-{breite}')
            s = self.seite('/studium/', breite)
            self.assertEqual(s.locator('.ph-stellen-titel b').all_text_contents(), ['Blockpraktikum', 'Famulatur', 'Praktisches Jahr (PJ)'])
            self.assertEqual(s.get_by_text('nächste freie Woche ab').count(), 2)
            s.click('.ph-stellen-liste li:nth-child(3) .ph-bw-knopf')
            self.assertTrue(s.url.endswith('?ph_platz=pj#ph-bewerben'))
            expect(s.locator('[name=zeitraum]')).to_be_visible()
            self.assertEqual(s.locator('[name=wochen], [name=ziele], [name=famulatur]').count(), 0)
            self.passt(s)
            self.bild(s, f'pj-{breite}')

    def test_2_famulatur(self):
        s = self.seite('/stellen/')
        s.get_by_label('Bewerbung schicken: Famulatur').click()
        s.fill('[name=vorname]', 'Lena')
        s.fill('[name=nachname]', 'Beispiel')
        s.fill('[name=email]', 'lena@example.org')
        s.fill('[name=telefon]', '0170 0000000')
        s.fill('[name=uni]', 'Universität Musterstadt')
        s.fill('[name=semester]', '7')
        s.fill('[name=adresse]', 'Beispielweg 1, 12345 Musterstadt')
        s.select_option('[name=famulatur]', '2')
        s.fill('[name=ziele]', 'Mehr unter www.example.org')
        s.fill('[name=nachricht]', 'Ich freue mich, z.B. auf Dr.med. Beispiel.')
        meldung = s.locator('.ph-bw-fehler')
        expect(meldung).to_have_text('Bitte ohne Internetadressen.')
        s.set_input_files('[name=dateien]', [{'name': 'Lebenslauf.pdf', 'mimeType': 'application/pdf', 'buffer': b'%PDF-1.4\n% erfunden\n' + b'x' * 1200000}])
        s.check('[name=einwilligung]')
        s.click('.ph-af-senden')
        self.assertEqual(s.evaluate('document.activeElement.name'), 'ziele')
        expect(meldung).to_have_count(2)  # Internetadresse und keine Woche
        self.passt(s)
        self.bild(s, 'famulatur-meldung-1100')
        s.fill('[name=ziele]', 'Sicherer im Ultraschall werden und eigene Gespräche führen')
        expect(meldung).to_have_text('Bitte mindestens eine Woche wählen.')
        s.click('.ph-af-senden')
        self.assertEqual(s.evaluate('document.activeElement.name'), 'wochen')
        wochen = s.locator('.ph-bw-woche')
        self.assertGreater(wochen.count(), 8)
        s.locator('.ph-bw-mehr summary').click()
        for i in range(7):
            wochen.nth(i).click()
        expect(meldung).to_have_text('Bitte höchstens 6 Wochen wählen.')
        s.click('.ph-af-senden')
        expect(s.locator('.ph-af-status')).to_have_text('')
        for i in (0, 3, 4, 5, 6):
            wochen.nth(i).click()
        s.set_input_files('[name=dateien]', [{'name': 'www.example.org Angebot.pdf', 'mimeType': 'application/pdf', 'buffer': b'%PDF-1.4\n'}])
        s.click('.ph-af-senden')
        expect(s.locator('.ph-af-status')).to_contain_text('Bitte die Datei umbenennen')
        s.set_input_files('[name=dateien]', [{'name': 'Lebenslauf.pdf', 'mimeType': 'application/pdf', 'buffer': b'%PDF-1.4\n% erfunden\n' + b'x' * 1200000}])
        expect(meldung).to_have_count(0)
        gewaehlt = s.locator('[name=wochen]:checked').evaluate_all('l => l.map(x => x.value)')
        self.bild(s, 'famulatur-1100')
        self.absenden(s)
        self.bild(s, 'fertig-1100')
        self.assertEqual(self.fehler, [])
        self.assertNotIn('lena@example', pathlib.Path(self.tmp, 'wp-optionen.json').read_text())
        e = self.php('abholen')
        self.assertEqual((e['neu'], e['verdacht'], e['post']), (1, [], [['lena@example.org', 'Deine Bewerbung: Famulatur']]), e)
        p = e['personen'][0]
        self.assertEqual((p['art'], p['uni'], p['famulatur'], p['ziele'], p['quelle']),
                         ('famulatur', 'Universität Musterstadt', 2, 'Sicherer im Ultraschall werden und eigene Gespräche führen', 'homepage'))
        self.assertEqual(p['zeiten'][0]['von'], gewaehlt[0])
        self.assertEqual(p['zeiten'][0]['status'], 'anfrage')

    def test_3_weiterbildung(self):
        s = self.seite(f"/stellen/?ph_stelle={self.stand['stellen']['wba']}", 390)
        self.passt(s)
        for feld, wert in (('vorname', 'Jana'), ('nachname', 'Beispiel'), ('email', 'jana@example.org'), ('fach', 'Allgemeinmedizin'),
                           ('monate', '24'), ('ab', '01.10.2027'), ('ziele', 'Sonographie')):
            s.fill(f'[name={feld}]', wert)
        s.select_option('[name=umfang]', 'teil')
        s.check('[name=einwilligung]')
        self.bild(s, 'weiterbildung-390')
        self.absenden(s)
        e = self.php('abholen')
        self.assertEqual(e['bewerbungen'][0]['texte'], {'Fachgebiet': 'Allgemeinmedizin', 'Bisherige Weiterbildung': '24 Monate',
                                                              'Ab wann': '01.10.2027', 'Umfang': 'Teilzeit', 'Persönliche Ziele': 'Sonographie'})

    def test_4_umgangen(self):
        """Wer die Prüfung im Browser umgeht, landet unter „Verdacht“ und bekommt keine Bestätigung."""
        s = self.seite('/studium/?ph_platz=famulatur', 390)
        for feld, wert in (('vorname', 'Max'), ('nachname', 'Angebot'), ('email', 'max@example.org'), ('telefon', '0170 0000001'), ('uni', 'keine'),
                           ('nachricht', 'Besucher kaufen')):
            s.fill(f'[name={feld}]', wert)
        s.select_option('[name=famulatur]', '5')
        s.locator('.ph-bw-mehr summary').click()
        s.locator('.ph-bw-woche').last.click()
        s.check('[name=einwilligung]')
        self.passt(s)
        self.bild(s, 'famulatur-390')
        s.evaluate("""() => { const t = RegExp.prototype.test; RegExp.prototype.test = function (x) {
                return this.source.includes('tt|xx') || this.source.includes('agency') ? false : t.call(this, x); };
            document.querySelector('[name=nachricht]').value = 'Besucher kaufen: https://example.org'; }""")
        self.absenden(s)
        e = self.php('abholen')
        self.assertEqual((e['neu'], e['post'], [v['gruende'] for v in e['verdacht']]), (0, [], [['link']]))


if __name__ == '__main__':
    unittest.main()
