"""„Daten prüfen“ im echten Browser über den echten Briefkasten: Patientenkarte am PC → Tablet („Stimmen Ihre Daten?“) → Vergleich am PC → Verzeichnis.
Nur erfundene Daten. Aufruf: python3 -B -m unittest -v tests/browser/test_daten_pruefen.py  (Bilder der Tablet-Seite mit PH_BILD_TABLET=<Ordner>)"""
import json
import os
import pathlib
import re
import secrets
import shutil
import socket
import sqlite3
import subprocess
import sys
import tempfile
import time
import unittest

try:
    from playwright.sync_api import sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'core/lib'))
from praxisherz import stiftschluessel  # noqa: E402

BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)
FRAGEN = ('per E-Mail schicken', 'per SMS schicken', 'an Termine und Vorsorge')
STILL = {'cwd': ROOT, 'stdout': subprocess.DEVNULL, 'stderr': subprocess.DEVNULL}


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class DatenPruefen(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp, cls.server = tempfile.mkdtemp(prefix='ph-daten-'), []
        try:
            cls.starten()
        except BaseException:
            cls.tearDownClass()
            raise

    @classmethod
    def starten(cls):
        cls.module = f'{cls.tmp}/module'
        env = dict(os.environ, VORSCHAU_DATEN=cls.module, PRAXISHERZ_PATIENTEN_MELDUNGEN=f'{cls.module}/meldungen', PHP_CLI_SERVER_WORKERS='4', OMP_THREAD_LIMIT='1')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], env=env, check=True, **STILL)
        geheim = secrets.token_hex(32)
        os.makedirs(f'{cls.tmp}/bk')
        pathlib.Path(f'{cls.tmp}/bk/config.php').write_text(f"<?php return ['geheim' => '{geheim}', 'ticket' => '{secrets.token_hex(32)}', 'salz' => '{secrets.token_hex(16)}'];")
        cls.bk = cls.serverStarten('briefkasten/public/index.php', dict(env, BRIEFKASTEN_DATEN=f'{cls.tmp}/bk', BRIEFKASTEN_TEST='1'), ['-t', 'briefkasten/public'])
        cls.url = cls.serverStarten('scripts/modul-vorschau/router.php', env)
        a = subprocess.run(['php', 'scripts/modul-vorschau/init-daten.php', cls.module, cls.bk, geheim], cwd=ROOT, env=env, check=True, capture_output=True, text=True)
        cls.koppel, cls.env = json.loads(a.stdout)['koppel'], env
        cls.pw = sync_playwright().start()
        try:
            cls.browser = cls.pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox'], **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:  # kein Browser installiert
            raise unittest.SkipTest(f'Kein Browser: {e}') from None

    @classmethod
    def serverStarten(cls, router, env, mehr=()):
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0))
            port = s.getsockname()[1]
        cls.server.append(subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', *mehr, router], env=env, start_new_session=True, **STILL))
        for _ in range(100):
            try:
                socket.create_connection(('127.0.0.1', port), timeout=0.2).close()
                break
            except OSError:
                time.sleep(0.1)
        return f'http://127.0.0.1:{port}'

    @classmethod
    def tearDownClass(cls):
        if getattr(cls, 'browser', None):
            cls.browser.close()
        if getattr(cls, 'pw', None):
            cls.pw.stop()
        for s in cls.server:
            os.killpg(s.pid, 15)   # eigene Gruppe: Server und seine Arbeiter
            s.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    def verzeichnis(self):
        a = subprocess.run(['php', 'scripts/modul-vorschau/init-daten.php', self.module, 'melden'], cwd=ROOT, env=self.env, check=True, capture_output=True, text=True)
        return json.loads(a.stdout)

    def bild(self, pg, name):
        if os.environ.get('PH_BILD_TABLET'):
            groesse = pg.viewport_size
            for b, h in ((1024, 768), (768, 1024), (390, 844)):
                pg.set_viewport_size({'width': b, 'height': h})
                pg.wait_for_timeout(250)
                pg.screenshot(path=f"{os.environ['PH_BILD_TABLET']}/tablet-{name}-{b}x{h}.png", full_page=b == 390)
            pg.set_viewport_size(groesse)

    def passt(self, pg):
        """Kein seitliches Rollen; auf dem Tablet steht der Knopf unten ohne Rollen da."""
        groesse = pg.viewport_size
        for b, h in ((1024, 768), (768, 1024), (390, 844)):
            pg.set_viewport_size({'width': b, 'height': h})
            pg.wait_for_timeout(100)
            self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0, b)
            if b > 390:
                k = pg.locator('.dt-fuss .dt-knopf').bounding_box()
                self.assertLessEqual(k['y'] + k['height'], h, f'{b}: Knopf sichtbar')
                self.assertLessEqual(pg.evaluate('document.documentElement.scrollHeight'), h + 1, f'{b}×{h}: alles auf einer Seite')
        pg.set_viewport_size(groesse)

    def tablet(self):
        """Dasselbe Tablet in jedem Test: Der Code gilt nur einmal, danach zählt, was das Tablet gespeichert hat."""
        ctx = self.browser.new_context(viewport={'width': 1024, 'height': 768}, has_touch=True, storage_state=getattr(type(self), 'gespeichert', None))
        self.addCleanup(ctx.close)
        if not hasattr(type(self), 'gespeichert'):
            pg = ctx.new_page()
            pg.goto(self.koppel)
            pg.get_by_text('Hier erscheint').wait_for(timeout=15000)
            type(self).gespeichert = ctx.storage_state()
            pg.close()
        return ctx

    def schicken(self, pc):
        karte = pc.locator('.patient-karte').first
        karte.locator('[data-pk-kachel="pruefen"]').click()
        if karte.locator('.pk-geraete').is_visible():
            karte.locator('.pk-geraete').get_by_role('button', name='iPad Anmeldung').click()
        karte.get_by_text('Wartet auf den Patienten: iPad Anmeldung').wait_for()
        return karte

    def geburtsdatum(self, tb, *teile):
        for name, t in zip(('Tag', 'Monat', 'Jahr'), teile, strict=True):
            tb.get_by_label(name).fill(t)
        tb.get_by_role('button', name='Das bin ich').click()

    def stift(self, an):
        """Strichverlauf der Unterschrift ein- oder ausschalten, mit einem Schlüssel aus einem erfundenen Passwort."""
        pathlib.Path(f'{self.module}/stiftdaten.json').write_text(json.dumps(stiftschluessel.fuer_modul('erfunden-1')))
        c = sqlite3.connect(f'{self.module}/fragebogen/fragebogen.db', timeout=10)
        with c:
            c.execute("DELETE FROM einstellungen WHERE name = 'stift_im_pdf'")
            c.execute("INSERT INTO einstellungen (name, wert) VALUES ('stift_im_pdf', ?)", ('1' if an else '',))
        c.close()

    def nachweis(self, pc):
        """PDF des neuesten Nachweises „Einwilligungen“."""
        c = sqlite3.connect(f'{self.module}/fragebogen/fragebogen.db', timeout=10)
        ident = c.execute("SELECT id FROM einladungen WHERE titel = 'Einwilligungen' ORDER BY ausgefuellt DESC, rowid DESC").fetchone()[0]
        c.close()
        a = pc.request.get(f'{self.url}/fragebogen/pdf/{ident}')
        self.assertEqual((a.status, a.body()[:5]), (200, b'%PDF-'))
        return a.body()

    def test_ganzer_weg(self):
        fehler, adressen = [], []
        self.stift(True)
        ctx = self.tablet()
        tb, pc = ctx.new_page(), self.browser.new_page(viewport={'width': 1440, 'height': 1000})
        self.addCleanup(pc.close)
        for pg in (tb, pc):
            pg.on('pageerror', lambda e: fehler.append(str(e)))
            pg.on('request', lambda r: adressen.append(r.url))
        tb.on('console', lambda m: fehler.append(m.text) if 'Content Security Policy' in m.text else None)
        tb.goto(self.koppel)
        tb.get_by_text('Praxis Dr. Beispiel').wait_for()
        pc.goto(self.url + '/sono/?id=3', wait_until='networkidle')
        karte = self.schicken(pc)
        tb.get_by_text('Kurze Prüfung Ihrer Daten für').wait_for(timeout=15000)
        self.assertNotIn('Mustermann', tb.locator('main').inner_text())
        self.bild(tb, 'geburtsdatum')
        self.geburtsdatum(tb, '02', '04', '1970')
        tb.get_by_text('Sind Sie gemeint?').wait_for()
        self.geburtsdatum(tb, '01', '04', '1970')
        tb.get_by_role('heading', name='Stimmen Ihre Daten?').wait_for()

        # Alles auf einer Seite, nichts vorgewählt
        text = tb.locator('main').inner_text()
        for t in ('Max Mustermann', '0151 23456789', 'max@example.org', 'Rechnungen', 'Per Post mit Duplikat', *FRAGEN, 'jederzeit für die Zukunft widerrufbar'):
            self.assertIn(t, text)
        self.assertEqual(tb.locator('[aria-pressed=true]').count(), tb.locator('.schrift [aria-pressed=true]').count())
        self.bild(tb, 'offen')
        self.passt(tb)

        # Ein Tipp für alles Offene; ein „Nein“ bleibt stehen. Danach wieder zurück auf offen.
        alles = tb.get_by_role('button', name='Ja, mit allem einverstanden')
        einw = tb.locator('.dt-einw')
        einw.nth(1).get_by_role('button', name='Nein').click()
        alles.click()
        self.assertEqual(einw.locator('[aria-pressed=true]').all_inner_texts(), ['Ja', 'Nein', 'Ja'])
        self.assertEqual(tb.locator('.dt-rechnung [aria-pressed=true]').inner_text(), 'Per E-Mail')
        self.assertFalse(alles.is_visible(), 'nichts mehr offen')
        einw.nth(1).get_by_role('button', name='Ja').click()
        self.assertEqual(alles.get_attribute('aria-pressed'), 'true')
        self.bild(tb, 'alles-ja')
        self.passt(tb)
        for n in range(3):
            einw.nth(n).get_by_role('button', name='Ja').click()
        tb.locator('.dt-rechnung [aria-pressed=true]').click()
        self.assertEqual(tb.locator('.dt-blatt .dt-option[aria-pressed=true]').count(), 0)

        # Handynummer ändern: Festnetz wird abgelehnt, danach die neue
        tb.get_by_role('button', name='Handy ändern').click()
        tb.locator('#dt-handy').fill('030 123456')
        tb.get_by_role('button', name='Handy übernehmen').click()
        tb.get_by_text('Das ist keine Handynummer').wait_for()
        tb.locator('#dt-handy').fill('0171 7654321')
        tb.get_by_role('button', name='Handy übernehmen').click()
        # Rechnung per E-Mail und „Nein“ zu E-Mails: kurzer Hinweis, kein Zwang
        tb.get_by_role('button', name='Per E-Mail').click()
        frage = [tb.locator('.dt-einw', has_text=t) for t in FRAGEN]
        frage[0].get_by_role('button', name='Nein').click()
        tb.get_by_text('fragen wir vor jeder Rechnung noch einmal nach').wait_for()
        frage[0].get_by_role('button', name='Ja').click()
        frage[1].get_by_role('button', name='Ja').click()
        # „Ja“ braucht die Unterschrift
        tb.get_by_role('button', name='Fertig').click()
        tb.get_by_text('Bitte unterschreiben Sie noch').wait_for()
        feld = tb.locator('.dt-unterschrift canvas')
        feld.scroll_into_view_if_needed()
        r = feld.bounding_box()
        tb.mouse.move(r['x'] + 60, r['y'] + r['height'] * .6)
        tb.mouse.down()
        for i in range(1, 30):
            tb.mouse.move(r['x'] + 60 + i * 7, r['y'] + r['height'] * (.6 if i % 2 else .3))
        tb.mouse.up()
        # Tablet gedreht: Bild und Verlauf bleiben im selben Maßstab, danach noch ein Strich
        tb.set_viewport_size({'width': 768, 'height': 1024})
        tb.wait_for_timeout(300)
        feld.scroll_into_view_if_needed()
        q = feld.bounding_box()
        tb.mouse.move(q['x'] + 300, q['y'] + 30)
        tb.mouse.down()
        tb.mouse.move(q['x'] + 400, q['y'] + 50)
        tb.mouse.up()
        self.bild(tb, 'ausgefuellt')
        # Ein Strich während des Sendens steht weder im Bild noch im Verlauf (unten: zwei Striche)
        tb.evaluate("""() => { const c = document.querySelector('.dt-unterschrift canvas');
            window.PraxisherzFormular.stiftDazu = ((alt) => function () {
                ['pointerdown', 'pointermove'].forEach((n) =>
                    c.dispatchEvent(new PointerEvent(n, {pointerId: 1, pointerType: 'mouse', clientX: 200, clientY: 700, bubbles: true})));
                return alt.apply(null, arguments); })(window.PraxisherzFormular.stiftDazu); }""")
        tb.get_by_role('button', name='Fertig').click()
        tb.get_by_text('Vielen Dank!').wait_for(timeout=10000)
        self.bild(tb, 'danke')

        # Am PC erscheint der Vergleich von selbst; die Einwilligungen stehen schon im Verzeichnis
        karte.locator('.pk-vergleich').wait_for(timeout=25000)
        tabelle = karte.locator('.pk-vergleich table').inner_text()
        for t in ('0151 23456789', '0171 7654321', 'Rechnungen', 'Per E-Mail'):
            self.assertIn(t, tabelle)
        self.assertNotIn('max@example.org', tabelle)
        v = self.verzeichnis()
        self.assertEqual((v['einw']['email'], v['einw']['sms'], v['einw']['erinnerung'][0]), (['ja', True], ['ja', True], ''))
        self.assertTrue(v['geprueft'] and v['handy'] == '+4915123456789' and v['rechnung'] == '')
        karte.get_by_role('button', name='Übernehmen').click()
        karte.locator('.pk-vergleich').wait_for(state='detached')
        v = self.verzeichnis()
        self.assertEqual((v['handy'], v['rechnung'], v['email'], v['versicherung']), ('+491717654321', 'mail', 'max@example.org', 'privat'))

        # Der Nachweis trägt den Verlauf; mit dem Schlüssel vom Blatt geht er im Browser auf
        pdf = self.nachweis(pc)
        self.assertIn(b'"format":"praxisherz-stiftdaten-1"', pdf)
        werkzeug = self.browser.new_page(viewport={'width': 1024, 'height': 900})
        self.addCleanup(werkzeug.close)
        werkzeug.goto(f'{self.url}/fragebogen/einstellungen#stiftdaten')
        werkzeug.locator('#stiftdaten summary').click()
        werkzeug.locator('#stift-pdf').set_input_files({'name': 'nachweis.pdf', 'mimeType': 'application/pdf', 'buffer': pdf})
        werkzeug.locator('#stift-schluessel').fill(stiftschluessel.fuer_blatt('erfunden-1')[0])
        werkzeug.locator('#stift-los').click()
        werkzeug.locator('#stift-status', has_text='Geöffnet.').wait_for()
        striche = [[tuple(float(x) for x in p.split(',')) for p in s.get_attribute('points').split()] for s in werkzeug.locator('.stift-bild polyline').all()]
        self.assertEqual(len(striche), 2)
        m = min(q['width'] / r['width'], q['height'] / r['height'])
        for (x, y), (px, py) in ((striche[0][0], (60, r['height'] * .6)), (striche[1][0], (300 / m, 30 / m)), (striche[1][-1], (400 / m, 50 / m))):
            self.assertAlmostEqual(x / 10, px, delta=3)
            self.assertAlmostEqual(y / 10, py, delta=3)
        if os.environ.get('PH_BILD_TABLET'):
            werkzeug.locator('#stiftdaten').screenshot(path=f"{os.environ['PH_BILD_TABLET']}/werkzeug.png")

        # Zweites Mal: nur noch die offene Frage; „Nein“ geht ohne Unterschrift
        tb.get_by_text('Hier erscheint').wait_for(timeout=15000)
        pc.reload(wait_until='networkidle')
        self.schicken(pc)
        tb.get_by_text('Kurze Prüfung').wait_for(timeout=15000)
        self.geburtsdatum(tb, '01', '04', '1970')
        tb.locator('.dt-einw').first.wait_for()
        self.assertEqual(tb.locator('.dt-einw').count(), 1)
        self.assertEqual(tb.locator('.dt-rechnung [aria-pressed=true]').inner_text(), 'Per E-Mail')
        tb.locator('.dt-einw').get_by_role('button', name='Nein').click()
        tb.get_by_role('button', name='Fertig').click()
        tb.get_by_text('Vielen Dank!').wait_for(timeout=10000)
        karte.locator('.pk-wartet').wait_for(state='detached', timeout=25000)
        self.assertEqual(self.verzeichnis()['einw']['erinnerung'][0], 'nein')

        # Drittes Mal: alles beantwortet – zwei Werte und ein Knopf
        tb.get_by_text('Hier erscheint').wait_for(timeout=15000)
        pc.reload(wait_until='networkidle')
        self.schicken(pc)
        tb.get_by_text('Kurze Prüfung').wait_for(timeout=15000)
        self.geburtsdatum(tb, '01', '04', '1970')
        tb.get_by_role('button', name='Alles stimmt').wait_for()
        self.assertEqual((tb.locator('.dt-einw').count(), tb.locator('canvas').count()), (0, 0))
        self.passt(tb)
        self.bild(tb, 'alles-da')
        tb.get_by_role('button', name='Alles stimmt').click()
        tb.get_by_text('Vielen Dank!').wait_for(timeout=10000)
        karte.locator('.pk-wartet').wait_for(state='detached', timeout=25000)
        self.assertEqual(karte.locator('.pk-vergleich').count(), 0)

        # Am PC abgebrochen, während die Angaben offen am Tablet stehen: Sie verschwinden dort von selbst
        tb.get_by_text('Hier erscheint').wait_for(timeout=15000)
        pc.reload(wait_until='networkidle')
        self.schicken(pc)
        tb.get_by_text('Kurze Prüfung').wait_for(timeout=15000)
        self.geburtsdatum(tb, '01', '04', '1970')
        tb.get_by_text('Max Mustermann').wait_for()
        karte.get_by_role('button', name='Abbrechen').click()
        pc.get_by_text('Vom Tablet genommen.').first.wait_for()
        tb.get_by_text('Max Mustermann').wait_for(state='detached', timeout=9000)
        tb.get_by_text('Hier erscheint').wait_for(timeout=15000)
        self.assertEqual(fehler, [])
        pfade = [re.sub(r'^https?://[^/]+', '', a) for a in adressen]            # ohne Port: der enthält zufällig einmal die Nummer
        self.assertFalse([a for a in pfade if re.search('ustermann|4711|1970|7654321', a)], 'Angaben zum Patienten in einer Adresse')


    def test_verrechnungsstelle(self):
        """Nach dem ganzen Weg: Nur Versicherung und Abrechnung über die PVS sind noch offen – voller Text, Ja mit Unterschrift, Nachweis mit dem Text."""
        subprocess.run(['php', 'scripts/modul-vorschau/init-daten.php', self.module, 'pvs'], env=self.env, check=True, **STILL)
        self.stift(False)
        fehler = []
        ctx = self.tablet()
        tb, pc = ctx.new_page(), self.browser.new_page(viewport={'width': 1440, 'height': 1000})
        self.addCleanup(pc.close)
        tb.on('pageerror', lambda e: fehler.append(str(e)))
        tb.on('console', lambda m: fehler.append(m.text) if 'Content Security Policy' in m.text else None)
        tb.goto(self.koppel)
        tb.get_by_text('Hier erscheint').wait_for(timeout=15000)
        pc.goto(self.url + '/sono/?id=3', wait_until='networkidle')
        karte = self.schicken(pc)
        tb.get_by_text('Kurze Prüfung').wait_for(timeout=15000)
        self.geburtsdatum(tb, '01', '04', '1970')
        pvs = tb.locator('.dt-pvs')
        privat = tb.get_by_role('button', name='Privat', exact=True)
        privat.wait_for()
        self.assertFalse(pvs.is_visible() or tb.locator('.dt-unterschrift').is_visible() or tb.locator('.dt-gilt').is_visible(), 'erst nach „Privat“')
        privat.click()
        pvs.wait_for()
        self.assertTrue(tb.locator('.dt-unterschrift').is_visible())
        self.assertIn('Abrechnung über die PVS', pvs.inner_text())
        self.assertNotIn('Datenschutz', tb.locator('main').inner_text())
        self.assertEqual(pvs.locator('[aria-pressed=true]').count(), 0)
        text = pvs.locator('.dt-text')
        self.assertIn('Letzter Satz des Textes.', text.inner_text())
        self.assertGreater(text.evaluate('e => e.scrollHeight - e.clientHeight'), 50, 'Text rollt')
        self.bild(tb, 'pvs-offen')
        for b, h in ((1024, 768), (768, 1024), (390, 844)):
            tb.set_viewport_size({'width': b, 'height': h})
            self.assertLessEqual(tb.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0, b)
        tb.set_viewport_size({'width': 1024, 'height': 768})
        mehr = pvs.locator('.dt-mehr')
        self.assertTrue(mehr.is_visible())
        text.evaluate('e => { e.scrollTop = e.scrollHeight; }')
        mehr.wait_for(state='hidden')
        text.evaluate('e => { e.scrollTop = 0; }')
        pvs.get_by_role('button', name='Ja', exact=True).click()
        tb.get_by_text('Ihre Unterschrift gilt für: Abrechnung über die PVS').wait_for()
        tb.get_by_role('button', name='Fertig').click()
        tb.get_by_text('Bitte unterschreiben Sie noch').wait_for()
        feld = tb.locator('.dt-unterschrift canvas')
        feld.scroll_into_view_if_needed()
        r = feld.bounding_box()
        tb.mouse.move(r['x'] + 60, r['y'] + r['height'] * .6)
        tb.mouse.down()
        for i in range(1, 30):
            tb.mouse.move(r['x'] + 60 + i * 7, r['y'] + r['height'] * (.6 if i % 2 else .3))
        tb.mouse.up()
        self.bild(tb, 'pvs-ja')
        tb.get_by_role('button', name='Fertig').click()
        tb.get_by_text('Vielen Dank!').wait_for(timeout=10000)
        karte.locator('.pk-wartet').wait_for(state='detached', timeout=25000)
        self.assertEqual(self.verzeichnis()['einw']['abrechnung'], ['ja', True])
        # Nachweis im Fragebogen: PDF mit dem vollen Text
        pdf = self.nachweis(pc)
        self.assertNotIn(b'praxisherz-stiftdaten', pdf)
        if shutil.which('pdftotext'):
            t = ' '.join(subprocess.run(['pdftotext', '-layout', '-', '-'], input=pdf, capture_output=True, check=True).stdout.decode().split())
            for teil in ('Beispiel PVS (erfunden)', '9. Dieser Absatz', 'Letzter Satz des Textes.', 'entbinde die Praxis'):
                self.assertIn(teil, t)
        self.assertEqual(fehler, [])


if __name__ == '__main__':
    unittest.main()
