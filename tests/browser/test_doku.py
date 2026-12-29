"""Doku im echten Browser (Chromium über Playwright, Mikrofon nachgestellt) gegen die Vorschau mit erfundenen Daten: Aufnahme bis zum Entwurf, Speichern
beim Tippen, zwei Fenster, Ausfall des Servers während der Aufnahme, Übertragen per GDT, schmale Fenster. Ohne Playwright übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_doku.py"""
import glob
import json
import os
import pathlib
import shutil
import sqlite3
import subprocess
import sys
import tempfile
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from test_ablaeufe import BROWSER, ROOT, freier_port, sync_playwright, warten_auf  # noqa: E402

FELDER = ('anamnese', 'befund', 'therapie', 'prozedere')


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Doku(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-doku-')
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp, PHP_CLI_SERVER_WORKERS='3')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        port = freier_port()
        cls.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT, env=env,
                                      stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, start_new_session=True)
        warten_auf(port)
        cls.url = f'http://127.0.0.1:{port}/doku/'
        cls.pw = sync_playwright().start()
        try:
            cls.browser = cls.pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox', '--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'],
                                                 **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:  # kein Browser installiert
            cls.tearDownClass()
            raise unittest.SkipTest(f'Kein Browser: {e}') from None

    @classmethod
    def tearDownClass(cls):
        if getattr(cls, 'browser', None):
            cls.browser.close()
        cls.pw.stop()
        try:
            os.killpg(cls.server.pid, 15)   # auch die Kindprozesse des PHP-Servers
        except ProcessLookupError:
            pass
        cls.server.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    def sql(self, anweisung, *werte):
        db = sqlite3.connect(f'{self.tmp}/doku/doku.db', timeout=10)
        try:
            zeilen = db.execute(anweisung, werte).fetchall()
            db.commit()
            return zeilen
        finally:
            db.close()

    def setUp(self):
        self.kontext = self.browser.new_context(viewport={'width': 1400, 'height': 900})
        self.kontext.set_default_timeout(20000)
        self.fehler = []

    def tearDown(self):
        self.kontext.close()
        self.assertEqual(self.fehler, [], 'Skriptfehler')

    def seite(self, pfad='', breite=0):
        s = self.kontext.new_page()
        if breite:
            s.set_viewport_size({'width': breite, 'height': 900})
        s.on('pageerror', lambda e: self.fehler.append(str(e)))
        s.on('console', lambda m: self.fehler.append(m.text) if 'Content Security Policy' in m.text else None)
        s.goto(self.url + pfad)
        s.wait_for_load_state('networkidle')
        return s

    def probe(self):
        s = self.seite()
        s.get_by_role('button', name='Probeaufnahme ohne Patient').click()
        s.locator('#gd-start').wait_for()
        return s

    def kennung(self, name):
        """Kennung des Gesprächs mit diesem Patienten aus der Liste (in der Datenbank steht er nur verschlüsselt)."""
        s = self.seite('offen')
        z = s.locator('.gd-liste a', has_text=name).first.get_attribute('href')
        s.close()
        return z.split('s=')[1]

    @staticmethod
    def aufnehmen(s, sekunden=2):
        if s.locator('#gd-ja').count():
            s.locator('#gd-ja').check()
        s.locator('#gd-start').click()
        s.locator('#gd-laeuft').wait_for()
        s.wait_for_timeout(sekunden * 1000)
        s.locator('#gd-ende').click()

    def test_aufnahme_bis_entwurf(self):
        s = self.probe()
        s.locator('#gd-start').click()
        self.assertIn('einverstanden', s.locator('#gd-tonfehler').inner_text())
        self.assertFalse(s.locator('#gd-laeuft').is_visible(), 'ohne Einverständnis nimmt nichts auf')
        s.locator('#gd-ja').check()
        s.locator('#gd-start').click()
        s.locator('#gd-laeuft').wait_for()
        self.assertTrue(s.locator('#gd-text').get_attribute('readonly') is not None, 'während der Aufnahme ist das Gespräch fest')
        s.wait_for_timeout(1500)
        s.locator('#gd-pause').click()
        self.assertIn('es wird nichts aufgenommen', s.locator('#gd-wort').inner_text())
        uhr = s.locator('#gd-uhr').inner_text()
        s.wait_for_timeout(1500)
        self.assertEqual(s.locator('#gd-uhr').inner_text(), uhr, 'in der Pause steht die Uhr')
        s.locator('#gd-pause').click()
        s.wait_for_timeout(5500)       # mindestens ein Teil geht schon während der Aufnahme hinaus
        self.assertGreater(sum(os.path.getsize(f) for f in glob.glob(f'{self.tmp}/doku-ram/doku/ton/*')), 1000)
        s.locator('#gd-ende').click()
        s.locator('#gd-anamnese').and_(s.locator(':not(:placeholder-shown)')).wait_for()
        self.werte(s, '#gd-anamnese', 'Husten seit 3 Tagen.')
        self.assertIn('[Sprecher 2] Seit drei Tagen Husten.', s.locator('#gd-text').input_value())
        self.assertEqual(s.locator('#gd-befund').input_value(), '')
        self.assertIn('Probeaufnahme ohne Patient', s.locator('#gd-grund').inner_text())
        self.assertEqual(glob.glob(f'{self.tmp}/doku-ram/doku/ton/*'), [], 'Ton nach der Erkennung gelöscht')
        # zweite Aufnahme: ohne neue Bestätigung, eigener Abschnitt, von Hand Geändertes bleibt
        s.locator('#gd-befund').fill('Lunge frei')
        self.text(s, '#gd-gesichert', 'Gespeichert')
        self.aufnehmen(s)
        self.werte(s, '#gd-text', '--- Aufnahme 2, ')
        self.assertEqual(s.locator('#gd-befund').input_value(), 'Lunge frei')
        self.assertIn('Das Gespräch hat sich geändert', s.locator('#gd-neu').inner_text())
        s.reload()
        self.assertEqual(s.locator('#gd-befund').input_value(), 'Lunge frei')

    def werte(self, s, wo, teil):
        for _ in range(80):
            if teil in s.locator(wo).input_value():
                return
            s.wait_for_timeout(250)
        self.fail(f'{wo}: {teil!r} fehlt in {s.locator(wo).input_value()!r}')

    def text(self, s, wo, teil):
        s.locator(wo, has_text=teil).wait_for()

    def test_server_weg_waehrend_der_aufnahme(self):
        """Fällt die Verbindung aus, läuft die Aufnahme weiter und wird vollständig nachgereicht."""
        s = self.probe()
        s.locator('#gd-ja').check()
        s.locator('#gd-start').click()
        s.locator('#gd-laeuft').wait_for()
        s.route('**/aufnahme-teil', lambda r: r.abort())
        self.text(s, '#gd-tonfehler', 'Keine Verbindung zum Server')
        s.locator('#gd-ende').click()
        s.wait_for_timeout(1000)
        s.unroute('**/aufnahme-teil')
        self.werte(s, '#gd-anamnese', 'Husten')
        self.assertFalse(s.locator('#gd-tonfehler').is_visible())

    def test_zwei_fenster(self):
        """Wer zuletzt speichert, überschreibt den anderen nicht; sein Text bleibt sichtbar stehen."""
        k = self.kennung('Beispiel')
        a, b = self.seite(f'?s={k}'), self.seite(f'?s={k}')
        a.locator('#gd-befund').fill('aus Fenster A')
        self.text(a, '#gd-gesichert', 'Gespeichert')
        b.locator('#gd-befund').fill('aus Fenster B')
        self.text(b, '#gd-gesichert', 'Nicht gespeichert')
        self.assertEqual(b.locator('#gd-befund').input_value(), 'aus Fenster B')
        self.assertTrue(b.locator('.error[role=alert]:visible').count(), 'der Grund steht da')
        a.reload()
        self.assertEqual(a.locator('#gd-befund').input_value(), 'aus Fenster A')

    def test_uebertragen_per_gdt(self):
        k = self.kennung('Musterfrau')
        s = self.seite(f'?s={k}')
        self.assertIn('Der Entwurf ist noch leer', s.locator('#gd-grund').inner_text())
        s.locator('#gd-anamnese').fill('Husten')
        self.text(s, '#gd-gesichert', 'Gespeichert')
        s.locator('#gd-senden').click()
        self.assertEqual(glob.glob(f'{self.tmp}/doku-gdt/gdt-*'), [], 'ohne Haken geht nichts hinaus')
        s.locator('#gd-geprueft').check()
        s.locator('#gd-therapie').fill('Ruhe')
        self.assertFalse(s.locator('#gd-geprueft').is_checked(), 'eine Änderung nimmt die Bestätigung zurück')
        s.locator('#gd-geprueft').check()
        s.locator('#gd-senden').dblclick(no_wait_after=True)      # sofort nach dem Tippen, doppelt geklickt
        s.locator('.gd-fertig').wait_for()
        d = glob.glob(f'{self.tmp}/doku-gdt/gdt-*.json')
        self.assertEqual(len(d), 1)
        j = json.loads(pathlib.Path(d[0]).read_text())
        self.assertEqual((j['text'], j['patient']['nummer'], j['platz']), ('ANAMNESE\nHusten\n\nTHERAPIE\nRuhe', '1208', '0123456789abcdef'))
        # Der PC meldet zurück: ohne Neuladen
        n = pathlib.Path(d[0]).stem[4:]
        os.unlink(d[0])
        pathlib.Path(f'{self.tmp}/doku-gdt/quittung-{n}.json').write_text(json.dumps({'stand': 'ok', 'text': '', 'zeit': 1}))
        s.locator('#gd-gdt.ok').wait_for()

    def test_ohne_recht_zum_uebertragen(self):
        s = self.seite(f"?s={self.kennung('Mustermann')}&als=carla")
        self.assertEqual(s.locator('#gd-senden').count(), 0)
        self.assertTrue(s.locator('#gd-anamnese').is_visible())

    def test_zahl_und_breiten(self):
        """Jede Breite: nichts schiebt waagrecht, der Hauptknopf ist zu sehen; ab 1000 px stehen Gespräch und Entwurf nebeneinander, darunter ist das Gespräch zu."""
        k = self.kennung('Mustermann')
        bilder = os.environ.get('DOKU_BILDER')
        for breite in (1400, 1024, 820, 390):
            with self.subTest(breite=breite):
                for name, pfad in (('gespraech', f'?s={k}'), ('offen', 'offen'), ('einstellungen', 'einstellungen'), ('leer', '')):
                    s = self.seite(pfad, breite)
                    self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0, f'{name}: waagrecht zu breit')
                    if name == 'gespraech':
                        self.assertIn('600 mg', s.locator('#gd-z-therapie').inner_text())
                        self.assertFalse(s.locator('#gd-z-anamnese').is_visible(), s.locator('#gd-z-anamnese').inner_text())
                        g, e = s.locator('#gd-gespraech').bounding_box(), s.locator('.gd-entwurf').bounding_box()
                        self.assertEqual(s.locator('#gd-text').is_visible(), breite > 1000)
                        self.assertEqual(abs(g['y'] - e['y']) < 2, breite > 1000, 'nebeneinander')
                        self.assertTrue(s.locator('#gd-senden').is_visible())
                    if bilder:
                        s.screenshot(path=f'{bilder}/{name}-{breite}.png', full_page=True)
                    s.close()

    def test_start_aus_t2med_ohne_code_in_der_adresse(self):
        """Der Startcode steht hinter „#“ und verschwindet sofort; ein abgelaufener wird erklärt."""
        s = self.seite('#launch=' + 'a' * 64 + '&m=doku')
        self.text(s, '.error', 'Startlink abgelaufen')
        self.assertNotIn('launch', s.url)


if __name__ == '__main__':
    unittest.main()
