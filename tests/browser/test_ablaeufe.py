"""Die wichtigsten Abläufe im echten Browser (Chromium über Playwright) gegen die Vorschau mit erfundenen Daten:
Kassieren (bar), Anliegen im Telefon erledigen, Fragebogen schicken, Zusammenfassung am Dokument ändern. Ohne Playwright oder Browser übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_ablaeufe.py"""
import os
import pathlib
import re
import shutil
import socket
import subprocess
import tempfile
import time
import unittest

try:
    from playwright.sync_api import sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)


def freier_port():
    with socket.socket() as s:
        s.bind(('127.0.0.1', 0))
        return s.getsockname()[1]


def warten_auf(port):
    for _ in range(100):
        try:
            socket.create_connection(('127.0.0.1', port), timeout=0.2).close()
            return
        except OSError:
            time.sleep(0.1)
    raise RuntimeError('Vorschau-Server startet nicht')


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Ablaeufe(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-browser-')
        cls.server = []
        cls.ports = {}
        for name, ordner in (('kasse', 'kasse-vorschau'), ('module', 'modul-vorschau')):
            env = dict(os.environ, VORSCHAU_DATEN=f'{cls.tmp}/{name}')
            subprocess.run(['php', f'scripts/{ordner}/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            port = freier_port()
            cls.server.append(subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', f'scripts/{ordner}/router.php'], cwd=ROOT, env=env,
                                               stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL))
            warten_auf(port)
            cls.ports[name] = port
        cls.pw = sync_playwright().start()
        try:
            cls.browser = cls.pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox'], **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:  # kein Browser installiert
            cls.tearDownClass()
            raise unittest.SkipTest(f'Kein Browser: {e}') from None

    @classmethod
    def tearDownClass(cls):
        if getattr(cls, 'browser', None):
            cls.browser.close()
        if getattr(cls, 'pw', None):
            cls.pw.stop()
        for s in cls.server:
            s.terminate()
            s.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    def seite(self, name, pfad, breite=1720):
        pg = self.browser.new_page(viewport={'width': breite, 'height': 1000})
        self.addCleanup(pg.close)
        self.fehler = []
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.goto(f'http://127.0.0.1:{self.ports[name]}{pfad}', wait_until='networkidle')
        return pg

    def reiter(self, pg):
        return [' '.join(t.split()) for t in pg.locator('.vg-tab').all_inner_texts()]

    def warte_reiter(self, pg, name, zahl):
        # Die Seiten verbieten per CSP das Auswerten von Text als Skript; deshalb über Locator warten.
        pg.locator('.vg-tab', has_text=re.compile(rf'{name}\s*{zahl}\b')).first.wait_for()

    def test_kassieren_bar(self):
        pg = self.seite('kasse', '/kasse/', 1280)
        self.warte_reiter(pg, 'Offen', 2)
        f = pg.frame_locator('iframe')
        f.locator('.pay-method input[value=cash]').locator('visible=true').first.check(force=True)
        knopf = f.locator('button.invoice-go')
        self.assertIn('Bar', knopf.inner_text())
        knopf.click()
        # Barzahlung behält die Rückfrage mit Patient und Betrag
        f.get_by_text('Ja, bar erhalten').click()
        f.get_by_text('Bezahlt ·').first.wait_for()
        self.assertIn('bar', f.locator('body').inner_text())
        f.get_by_text('Vorgang abschließen').first.click()
        self.warte_reiter(pg, 'Offen', 1)
        self.assertIn('Bezahlt 4', self.reiter(pg))
        self.assertEqual(self.fehler, [])

    def test_anliegen_erledigen(self):
        pg = self.seite('module', '/telefon/')
        def neu():
            return next(int(t.replace(' ', '')[3:] or 0) for t in self.reiter(pg) if t.startswith('Neu'))  # Zahl der Beispieldaten nicht fest
        vorher = neu()
        self.assertGreater(vorher, 1)
        name = pg.locator('.vg-zeile.aktiv').first.inner_text().splitlines()[0]
        pg.locator('.tf-detail form:has(input[name=aktion][value=vorgang-erledigt]) button').click()
        pg.wait_for_load_state('networkidle')
        self.assertIn('Als erledigt markiert', ' '.join(pg.locator('.notice').all_inner_texts()))
        self.assertEqual(neu(), vorher - 1)
        self.assertNotIn(name, pg.locator('.vg-liste').inner_text().splitlines()[:1])
        pg.locator('.tf-ablage a', has_text='Erledigt').click()   # Erledigtes steht in der Ablage unter der Liste
        pg.wait_for_load_state('networkidle')
        self.assertIn(name, pg.locator('.vg-liste').inner_text())
        self.assertEqual(self.fehler, [])

    def test_hauptknopf_ohne_rollen(self):
        # Schmale Fenster: „QR-Code anzeigen“ bzw. „Ans Pad schicken“ haften unten (die Karte darf sie nicht mit overflow festhalten).
        for pfad, wahl in (('/fragebogen/', '.fb-korb .fb-wege-qr button.primary'), ('/signatur/', '.us-korb-los')):
            for breite in (1440, 1280, 1024, 390):
                with self.subTest(pfad=pfad, breite=breite):
                    pg = self.seite('module', pfad, breite)
                    pg.set_viewport_size({'width': breite, 'height': 780})
                    kasten = pg.locator(wahl).bounding_box()
                    self.assertLessEqual(kasten['y'] + kasten['height'], 780)
                    self.assertEqual(self.fehler, [])

    def test_alle_versandwege_ohne_rollen(self):
        # QR, Drucken, Pad, SMS, E-Mail und Tablet: auf jeder Fenstergröße sichtbar (schmal als haftende Leiste), nichts ragt über die Knöpfe hinaus.
        for breite in (1440, 1280, 1024, 390):
            with self.subTest(breite=breite):
                pg = self.seite('module', '/fragebogen/', breite)
                pg.set_viewport_size({'width': breite, 'height': 780})
                unten = 780 - (62 if breite < 760 else 0)
                werte = pg.locator('.fb-wege button, .fb-wege a.button').evaluate_all(
                    'l => l.map(e => [e.innerText, e.getBoundingClientRect().bottom, e.scrollWidth - e.clientWidth])')
                self.assertGreaterEqual(len(werte), 5)
                for text, kante, ueber in werte:
                    self.assertLessEqual(kante, unten, text)
                    self.assertLessEqual(ueber, 1, text)

    def test_signatur_ohne_pad_zeigt_das_feld(self):
        # Fehlt das Pad, springt die Seite zum Feld; es darf nicht unter dem haftenden Knopf liegen.
        pg = self.seite('module', '/signatur/', 390)
        pg.set_viewport_size({'width': 390, 'height': 780})
        pg.locator('.us-korb-los').click()
        self.assertEqual(pg.evaluate('document.activeElement.id'), 'n-pad')
        pg.wait_for_timeout(400)
        feld, knopf = pg.locator('#n-pad').bounding_box(), pg.locator('.us-korb-los').bounding_box()
        self.assertLessEqual(feld['y'] + feld['height'], knopf['y'])

    def test_fragebogen_schicken(self):
        pg = self.seite('module', '/fragebogen/', 1440)
        pg.locator('.fb-kachel input[type=checkbox]').first.check()
        self.assertEqual(pg.locator('[data-fb-anzahl]').inner_text(), '1')
        # Der Patient steht nur oben in der Patientenkarte: ohne ihn wird nichts geschickt
        self.assertEqual(pg.locator('aside.fb-korb input[name=name]').count(), 0)
        self.assertFalse(pg.locator('.fb-pk-kontakt').is_visible())
        pg.locator('.fb-aktionen button[value=qr]').click()
        pg.locator('.notice, .error').filter(has_text='Bitte oben einen Patienten wählen').first.wait_for()
        pg.locator('#fb-patient .ph-wahl .pk-knopf').click()
        pg.fill('#fb-patient .ph-hand input[name=nachname]', 'Mustermann')
        pg.fill('#fb-patient .ph-hand input[name=vorname]', 'Max')
        pg.fill('#fb-patient .ph-hand input[name=geburtsdatum]', '03.02.1980')
        pg.locator('#fb-patient .ph-hand button[type=submit]').click()
        pg.locator('.fb-pk-kontakt').wait_for()
        pg.fill('.fb-pk-kontakt input[name=email]', 'max@example.org')
        pg.locator('.fb-aktionen button[value=qr]').click()
        pg.wait_for_load_state('networkidle')
        self.assertIn('Einladung angelegt', ' '.join(pg.locator('.notice').all_inner_texts()))
        self.assertIn('reiter=verschickt', pg.url)
        self.assertIn('Max Mustermann', pg.locator('main').inner_text())
        self.assertEqual(self.fehler, [])

    def zus_oeffnen(self, nr, text):
        """Dokument öffnen, Zusammenfassung anklicken und tippen."""
        pg = self.seite('module', f'/dokumente/?id={nr}', 1440)
        pg.locator('[data-dk-zustext]').click()
        pg.fill('[data-dk-zusfeld] textarea', text)
        return pg

    def test_dokumente_zusammenfassung_strg_s(self):
        # Strg + S speichert die Zusammenfassung, nicht den ersten „Speichern“-Knopf der Seite (Angaben)
        pg = self.zus_oeffnen(4, 'Mit Strg + S gespeichert.')
        with pg.expect_response('**/dokumente/zusammenfassung') as antwort:
            pg.keyboard.press('Control+s')
        self.assertEqual(antwort.value.status, 200)
        pg.locator('[data-dk-zusmarke]', has_text='geändert von').wait_for()
        self.assertNotIn('ok=', pg.url)
        pg.reload()
        self.assertEqual(pg.locator('[data-dk-zustext]').inner_text(), 'Mit Strg + S gespeichert.')
        self.assertEqual(self.fehler, [])

    def test_dokumente_zusammenfassung_fehler_haelt_an(self):
        # Scheitert das Speichern, wird die Aktion dahinter nicht ausgeführt und das Getippte bleibt stehen; der nächste Druck versucht es erneut
        pg = self.zus_oeffnen(2, 'Darf nicht verloren gehen.')
        pg.route('**/dokumente/zusammenfassung', lambda r: r.fulfill(status=500, content_type='application/json', body='{}'))
        knopf = pg.locator('form.dk-gesehen button.primary').first
        knopf.click()
        pg.locator('.error', has_text='HTTP 500').first.wait_for()
        self.assertIn('id=2', pg.url)
        self.assertEqual(pg.locator('[data-dk-zusfeld] textarea').input_value(), 'Darf nicht verloren gehen.')
        self.assertTrue(pg.locator('[data-dk-zusfeld]').is_visible())
        pg.unroute('**/dokumente/zusammenfassung')
        knopf.click()
        pg.wait_for_url(lambda u: 'ok=' in u)
        self.assertNotIn('id=2', pg.url)
        pg.goto(f'http://127.0.0.1:{self.ports["module"]}/dokumente/?id=2')
        self.assertEqual(pg.locator('[data-dk-zustext]').inner_text(), 'Darf nicht verloren gehen.')
        self.assertEqual(self.fehler, [])

    def test_schmale_leisten(self):
        # Schmales Fenster: Knopfleiste in einer Reihe, „Einstellungen“ als Zahnrad; am Handy sind alle Unterseiten sofort zu sehen, gleich hoch
        pg = self.seite('module', '/personal/team', 1024)
        leiste = pg.locator('main .seitenkopf .start-tools')
        self.assertLess(leiste.bounding_box()['height'], 45)
        rad = leiste.locator('a[data-nur-symbol]')
        self.assertEqual(rad.get_attribute('title'), 'Einstellungen')
        self.assertLess(rad.bounding_box()['width'], 40)
        pg.set_viewport_size({'width': 390, 'height': 844})
        boxen = [a.bounding_box() for a in pg.locator('nav.unter-reiter > *').all()]
        self.assertGreater(len(boxen), 4)
        for b in boxen:
            self.assertGreaterEqual(b['x'], 0)
            self.assertLessEqual(b['x'] + b['width'], 391)
        self.assertGreater(len({round(b['y']) for b in boxen}), 1)       # umbrochen statt verdeckt
        self.assertEqual({round(b['height']) for b in boxen}, {40})
        self.assertEqual(self.fehler, [])

    def test_dokumente_ki_text_rueckgaengig(self):
        # „KI-Text wiederherstellen“ wirft den eigenen Text nicht weg: „Rückgängig“ holt ihn zurück, auch gerade erst Getipptes
        pg = self.zus_oeffnen(5, 'Erste eigene Fassung.')
        pg.keyboard.press('Control+s')
        pg.locator('[data-dk-zuski]').wait_for()
        pg.locator('[data-dk-zustext]').click()
        pg.fill('[data-dk-zusfeld] textarea', 'Lange Handarbeit.')
        pg.locator('[data-dk-zuski]').click()
        pg.locator('.zieh-meldung button', has_text='Rückgängig').click()
        pg.locator('[data-dk-zustext]', has_text='Lange Handarbeit.').wait_for()
        pg.locator('[data-dk-zuski]').wait_for()
        pg.reload()
        self.assertEqual(pg.locator('[data-dk-zustext]').inner_text(), 'Lange Handarbeit.')
        self.assertEqual(self.fehler, [])


if __name__ == '__main__':
    unittest.main()
