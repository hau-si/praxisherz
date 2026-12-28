"""Kalender, „Online buchen“ aus Sicht des Teams: Tagesplan mit online angebotenen und gebuchten Zeiten, klären, holen und vergeben, anhalten, Einstellungen.
Vorschau mit nachgestellter Homepage (scripts/modul-vorschau, VORSCHAU_KALENDER_ONLINE=1). BILDER=<Ordner> legt Bilder ab. Nur erfundene Daten; Dienstag, 12.01.2027, 09:40 Uhr."""
import contextlib
import datetime
import json
import os
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time
import unittest
import urllib.request
import zoneinfo
from pathlib import Path

try:
    from playwright.sync_api import expect, sync_playwright
except ImportError:
    sync_playwright = None

ROOT = Path(__file__).resolve().parents[2]
JETZT = str(int(datetime.datetime(2027, 1, 12, 9, 40, tzinfo=zoneinfo.ZoneInfo('Europe/Berlin')).timestamp()))


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class KalenderOnline(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.mkdtemp(prefix='ph-kalon-')
        self.addCleanup(shutil.rmtree, self.tmp, ignore_errors=True)
        env = dict(os.environ, VORSCHAU_DATEN=self.tmp, PRAXISHERZ_KALENDER_JETZT=JETZT, VORSCHAU_KALENDER_ONLINE='1')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        getattr(self, 'anlegen', lambda env: None)(env)      # weitere erfundene Daten (test_kalender_links)
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0))
            port = s.getsockname()[1]
        self.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT, env=env,
                                       stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        self.addCleanup(self.server.wait, 10)
        self.addCleanup(self.server.terminate)
        self.url = f'http://127.0.0.1:{port}/kalender'
        for _ in range(50):
            try:
                urllib.request.urlopen(self.url + '/', timeout=5).read()
                break
            except OSError:
                time.sleep(.1)
        self.pw = sync_playwright().start()
        self.addCleanup(self.pw.stop)
        chrome = '/usr/bin/google-chrome' if Path('/usr/bin/google-chrome').exists() else ('/opt/pw-browsers/chromium' if Path('/opt/pw-browsers/chromium').is_file() else None)
        try:
            self.browser = self.pw.chromium.launch(executable_path=chrome, args=['--no-sandbox', '--no-proxy-server'])
        except Exception as e:
            self.skipTest(f'kein Browser: {e}')
        self.addCleanup(self.browser.close)
        self.still = Path(self.tmp) / 'austausch/homepage_kalender/still'

    def seite(self, breite, pfad='/'):
        s = self.browser.new_page(viewport={'width': breite, 'height': 1000 if breite > 600 else 844}, locale='de-DE')
        s.set_default_timeout(10000)
        self.fehler = []
        s.on('pageerror', lambda e: self.fehler.append(str(e)))
        s.goto(self.url + pfad)
        return s

    def bild(self, s, name, ganz=True):
        self.assertTrue(s.evaluate('document.documentElement.scrollWidth <= innerWidth'), f'{name}: nichts läuft über')
        if os.environ.get('BILDER'):
            s.wait_for_timeout(250)
            s.screenshot(path=f"{os.environ['BILDER']}/team-{name}.png", full_page=ganz)

    def test_direktlinks_in_praxisherz(self):
        """Homepage → Einstellungen → Online-Anfrage: Adressen fürs Google-Unternehmensprofil kopieren."""
        self.seite(1440).close()        # Kalender und nachgestellte Homepage tauschen sich einmal aus
        werte = {'url': 'https://www.example.org', 'schluessel': 'x', 'plugin_wp': {'zeit': 1, 'version': '0.16.0', 'ok': True},
                 'anfrage': {'aktiv': True, 'knopf': True, 'arten': ['rezept', 'ueberweisung', 'sonstiges'], 'termin': 'https://termine.example.org/praxis', 'kachel': True}}
        with contextlib.closing(sqlite3.connect(next((Path(self.tmp) / 'homepage').glob('*.db')))) as db, db:
            db.executemany('INSERT OR REPLACE INTO einstellungen (name, wert) VALUES (?, ?)', [(k, v if isinstance(v, str) else json.dumps(v)) for k, v in werte.items()])
        for b in (1440, 390):
            s = self.seite(b, '/../homepage/einrichtung#direktlinks')
            karte = s.locator('#direktlinks')
            expect(karte).to_be_visible()
            for ziel in ('akut', 'kontakt'):
                adresse = f'https://www.example.org/?anfrage={ziel}'
                expect(karte.get_by_text(adresse, exact=True)).to_be_visible()
                self.assertEqual(karte.locator(f'a[href="{adresse}"]').inner_text(), 'Ansehen')
                knopf = karte.locator(f'[data-copy="{adresse}"]')
                knopf.click()
                expect(knopf).to_have_text('Kopiert')
                expect(knopf).to_have_text('Kopieren')
            expect(s.locator('#anfrage')).to_contain_text('Kachel „Andere Termine“ zeigen')
            self.bild(s, f'6-direktlinks-{b}', False)
            if os.environ.get('BILDER'):
                karte.screenshot(path=f"{os.environ['BILDER']}/team-6-direktlinks-karte-{b}.png")
            self.assertEqual(self.fehler, [])
            s.close()

    def test_team(self):
        for b in (1440, 768, 390):
            s = self.seite(b)
            main = s.locator('main')
            # Der Knopf zum Vergeben liegt nie über der Zeit, die er vergibt
            wann, los = s.locator('.kal-schnell .kal-wann:visible').bounding_box(), s.locator('.kal-schnell button.primary:visible').first.bounding_box()
            self.assertTrue(los['x'] >= wann['x'] + wann['width'] or los['y'] >= wann['y'] + wann['height'], b)
            expect(main).to_contain_text('Bitte klären')
            expect(main).to_contain_text('Online buchbar. Letzter Kontakt zur Homepage 09:40.')
            expect(s.locator('.kal-z.frei.online').first).to_contain_text('online')
            expect(s.locator('.kal-z .tag', has_text='online').first).to_be_visible()
            self.assertNotIn('Neumann', s.url)
            # Zum Anrufen steht die angegebene Nummer gleich dabei, und auch in der Spalte für morgen ist zu sehen, was online kam
            expect(s.locator('.kal-klaeren li', has_text='Neumann')).to_contain_text('Handynummer: 0151 23456780')
            expect(s.locator('.kal-naechster li', has_text='Beispielfrau, Ute')).to_contain_text('online')
            self.bild(s, f'1-tag-{b}')
            s.goto(self.url + '/woche')
            self.bild(s, f'2-woche-{b}')
            for x in ('online', 'woerter'):
                s.goto('about:blank')
                s.goto(f'{self.url}/einstellungen#{x}')
                expect(s.locator(f'#{x} button').first).to_be_visible()
                self.bild(s, f'4-einstellungen-{x}-{b}')
            self.assertEqual(self.fehler, [])
            s.close()

    def test_holen_und_vergeben(self):
        s = self.seite(1440)
        zeile = s.locator('.kal-z.frei.online').first
        uhr = zeile.locator('.kal-uhr, .uhr, time').first.inner_text() if zeile.locator('.kal-uhr, .uhr, time').count() else zeile.inner_text()[:5]
        zeile.get_by_role('button', name='Holen und vergeben').click()
        s.wait_for_url('**/vergeben?**')
        self.assertIn(uhr[:5], s.locator('main').inner_text())
        self.assertTrue(s.locator('input[name=beginn]:checked').count())
        self.bild(s, '3-vergeben-1440')
        # Die Homepage antwortet nicht: klare Auskunft, nichts wird vergeben
        s.goto(self.url + '/')
        self.still.touch()
        zeile = s.locator('.kal-z.frei.online').first
        zeile.get_by_role('button', name='Holen und vergeben').click()
        meldung = s.locator('main [role=status], main .notice, main .error').filter(has_text='Homepage').first
        expect(meldung).to_be_visible(timeout=9000)
        self.bild(s, '5-holen-keine-antwort-1440')
        self.still.unlink()
        self.assertEqual(self.fehler, [])

    def test_online_ueberall_waehlbar(self):
        """Online angebotene Zeiten lassen sich auch in der Woche und unter „Anderer Tag“ mit einem Klick nehmen."""
        s = self.seite(1440, '/woche')
        zeit = s.locator('.kal-wblock button.online').first
        uhr = zeit.get_attribute('data-uhr')
        self.bild(s, '6-woche-online-1440')
        zeit.click()
        s.wait_for_url('**/vergeben?**')
        self.assertIn(uhr, s.locator('[data-kal-wann]').first.inner_text())
        # Beim Vergeben unter „Anderer Tag“: Marke „online“, nach dem Klick gehört die Zeit dem Team und ist gewählt
        s.locator('[data-kal-andere] summary').click()
        zeit = s.locator('[data-kal-tageszeiten] button.kal-zeit.online').first
        expect(zeit).to_contain_text('online')
        uhr = zeit.get_attribute('data-uhr')
        self.bild(s, '7-anderer-tag-online-1440')
        zeit.click()
        expect(s.get_by_text(uhr + ' gehört jetzt Ihnen.')).to_be_visible()
        self.assertIn(uhr, s.locator('[data-kal-wann]').first.inner_text())
        self.assertEqual(s.locator('input[name=beginn]:checked').count(), 1)
        self.assertEqual(self.fehler, [])

    def test_anhalten_und_klaeren(self):
        s = self.seite(1440)
        n = s.locator('.kal-klaeren li, .kal-klaeren .kal-kl').count()
        self.assertGreater(n, 0)
        s.get_by_role('button', name='Anhalten').click()
        expect(s.locator('main')).to_contain_text('Online-Buchung angehalten seit 09:40')
        self.assertEqual(s.locator('.kal-z.frei.online').count(), 0)
        self.bild(s, '6-angehalten-1440')
        s.get_by_role('button', name='Wieder einschalten').click()
        expect(s.locator('main')).to_contain_text('Online buchbar.')
        self.assertEqual(self.fehler, [])


if __name__ == '__main__':
    unittest.main()
