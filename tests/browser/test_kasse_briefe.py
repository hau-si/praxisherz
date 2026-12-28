"""Briefe zur Bestätigung im echten Browser: Auswahl, Verschicken nacheinander (Doppelklick zählt einmal), Fehler je Brief, Verwerfen mit Rückfrage,
keine breite Seite am Handy. Die Antwort auf „Verschicken“ ist nachgestellt (kein Netz). Aufruf: python3 -B -m unittest -v tests/browser/test_kasse_briefe.py
Mit KASSE_BILDER=<Ordner> legt der Test Bilder bei 1440 und 390 px ab."""
import contextlib
import json
import os
import pathlib
import shutil
import socket
import sqlite3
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
BILDER = os.environ.get('KASSE_BILDER', '')


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class KasseBriefe(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.mkdtemp(prefix='ph-briefe-')
        self.addCleanup(shutil.rmtree, self.tmp, True)
        env = dict(os.environ, VORSCHAU_DATEN=self.tmp, VORSCHAU_VERSAND='1')
        subprocess.run(['php', 'scripts/kasse-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        with contextlib.closing(sqlite3.connect(self.tmp + '/payments.sqlite')) as db, db:
            db.execute("UPDATE invoice_inbox SET brief_wartet=strftime('%s','now')-600, brief_info=? WHERE invoice_number<>'IG2025-0099'",
                       (json.dumps({'seiten': 2, 'anschrift': ['Max Mustermann', 'Beispielweg 1', '12345 Musterstadt']}),))
            db.execute("UPDATE invoice_inbox SET mail_status='sent' WHERE invoice_number='IG2026-0001'")
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0))
            port = s.getsockname()[1]
        php = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/kasse-vorschau/router.php'], cwd=ROOT, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        self.addCleanup(php.wait)
        self.addCleanup(php.terminate)
        for _ in range(100):
            try:
                socket.create_connection(('127.0.0.1', port), timeout=0.2).close()
                break
            except OSError:
                time.sleep(0.1)
        self.url = f'http://127.0.0.1:{port}/kasse/'
        pw = sync_playwright().start()
        self.addCleanup(pw.stop)
        try:
            self.browser = pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox'], **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:  # kein Browser installiert
            raise unittest.SkipTest(f'Kein Browser: {e}') from None
        self.addCleanup(self.browser.close)

    def test_bestaetigen(self):
        s = self.browser.new_page(viewport={'width': 1440, 'height': 900})
        gesendet = []

        def antwort(route):
            koerper = json.loads(route.request.post_data)
            if koerper['action'] != 'brief_senden':
                return route.continue_()
            gesendet.append(koerper['invoice_id'])
            time.sleep(0.2)
            if len(gesendet) == 2:
                return route.fulfill(status=409, json={'error': 'Die Monatsgrenze ist erreicht. (HTTP 409)'})
            return route.fulfill(json={'status': 'sent', 'message': 'Testmodus: liegt im Postausgang.'})
        s.route('**/api.php', antwort)
        s.goto(self.url + 'briefe')
        zeilen = s.locator('li[data-brief]')
        expect(zeilen).to_have_count(3)
        knopf = s.locator('#bf-senden')
        expect(knopf).to_have_text('2 Briefe verschicken')       # der schon per E-Mail verschickte ist nicht vorgewählt
        expect(s.locator('.start-tools .zaehler').first).to_have_text('3')
        if BILDER:
            s.screenshot(path=f'{BILDER}/briefe-1440.png')
        s.set_viewport_size({'width': 390, 'height': 800})
        self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth'), 390)
        if BILDER:
            s.screenshot(path=f'{BILDER}/briefe-390.png', full_page=True)
        s.set_viewport_size({'width': 1440, 'height': 900})
        knopf.dblclick()
        expect(s.locator('li.fertig')).to_have_count(1)
        expect(s.locator('.ks-brief-stand.err')).to_have_text('Nicht verschickt: Die Monatsgrenze ist erreicht.')
        expect(knopf).to_have_text('Keiner ausgewählt')
        expect(knopf).to_be_disabled()
        self.assertEqual((len(gesendet), len(set(gesendet))), (2, 2))
        # Verwerfen: erst nach der Rückfrage, wirkt auf dem Server
        z = s.locator('li[data-brief]:not(.fertig)').first
        kennung = z.get_attribute('data-brief')
        z.locator('[data-verwerfen]').click()
        s.get_by_role('button', name='Abbrechen').click()
        expect(z.locator('[data-verwerfen]')).to_be_visible()
        z.locator('[data-verwerfen]').click()
        s.get_by_role('button', name='Ja, verwerfen').click()
        expect(s.locator(f'li[data-brief="{kennung}"] .ks-brief-stand')).to_contain_text('verworfen')
        s.reload()
        expect(s.locator('li[data-brief]')).to_have_count(2)


if __name__ == '__main__':
    unittest.main()
