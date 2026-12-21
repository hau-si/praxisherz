"""Ziehen und Ablegen im echten Browser (Bauteil Praxisherz.ziehen der Basis) gegen die Vorschau mit erfundenen Daten: Maus, Finger, Tastatur,
„Rückgängig“, gescheitertes Speichern und Dateien neben der Ablagefläche. Ohne Playwright oder Browser übersprungen.
Aufruf: python3 -B -m unittest -v tests/browser/test_ziehen.py"""
import os
import pathlib
import shutil
import subprocess
import sys
import tempfile
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from test_ablaeufe import BROWSER, ROOT, freier_port, sync_playwright, warten_auf  # noqa: E402

DATEI = """(auswahl) => { const dt = new DataTransfer(); dt.items.add(new File(['x'], 'a.pdf', {type: 'application/pdf'}));
  const ziel = auswahl ? document.querySelector(auswahl) : document.body;
  const auf = new DragEvent('dragover', {dataTransfer: dt, bubbles: true, cancelable: true}), los = new DragEvent('drop', {dataTransfer: dt, bubbles: true, cancelable: true});
  ziel.dispatchEvent(auf); const an = document.querySelectorAll('.ablage-an').length; ziel.dispatchEvent(los); return [auf.defaultPrevented, los.defaultPrevented, an]; }"""


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Ziehen(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-ziehen-')
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp)
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        cls.port = freier_port()
        cls.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{cls.port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT,
                                      env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        warten_auf(cls.port)
        cls.pw = sync_playwright().start()
        cls.browser = None
        try:
            cls.browser = cls.pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox'], **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:  # kein Browser installiert
            cls.tearDownClass()
            raise unittest.SkipTest(f'Kein Browser: {e}') from None

    @classmethod
    def tearDownClass(cls):
        if cls.browser:
            cls.browser.close()
        cls.pw.stop()
        cls.server.terminate()
        cls.server.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    def seite(self, pfad, finger=False):
        c = self.browser.new_context(viewport={'width': 1440, 'height': 1000}, has_touch=finger)
        self.addCleanup(c.close)
        pg = c.new_page()
        self.fehler = []
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.goto(f'http://127.0.0.1:{self.port}{pfad}', wait_until='load')
        return pg

    def mitte(self, pg, el, anteil=0.5):
        el.scroll_into_view_if_needed()
        r = el.bounding_box()
        return r['x'] + r['width'] / 2, r['y'] + r['height'] * anteil

    def ziehen(self, pg, von, nach, anteil=0.5):
        nach.scroll_into_view_if_needed()
        x, y = self.mitte(pg, von)
        r = nach.bounding_box()
        zx, zy = r['x'] + r['width'] / 2, r['y'] + r['height'] * anteil
        pg.mouse.move(x, y)
        pg.mouse.down()
        pg.mouse.move(x + 8, y + 8)
        pg.mouse.move(zx, zy, steps=6)
        self.assertEqual(pg.locator('.zieh-bild').count(), 1)
        pg.mouse.up()
        self.assertEqual(pg.locator('.zieh-bild').count(), 0)

    def finger(self, pg, von, nach, halten=0):
        """Echte Berührung über das Entwicklerprotokoll: nur so rollt der Browser wie am Tablet."""
        cdp = pg.context.new_cdp_session(pg)
        x, y = self.mitte(pg, von)
        zx, zy = self.mitte(pg, nach)
        cdp.send('Input.dispatchTouchEvent', {'type': 'touchStart', 'touchPoints': [{'x': x, 'y': y}]})
        pg.wait_for_timeout(halten)
        for i in range(1, 9):
            cdp.send('Input.dispatchTouchEvent', {'type': 'touchMove', 'touchPoints': [{'x': x + (zx - x) * i / 8, 'y': y + (zy - y) * i / 8}]})
            pg.wait_for_timeout(20)
        cdp.send('Input.dispatchTouchEvent', {'type': 'touchEnd', 'touchPoints': []})
        pg.wait_for_timeout(60)

    @staticmethod
    def zellen(pg):
        return pg.evaluate("[...document.querySelectorAll('ul[data-zelle]')].map((u) => [u.dataset.zelle, [...u.querySelectorAll('li')].map((l) => l.title)])")

    def test_wochenraster(self):
        pg = self.seite('/tasks/raster')
        vorher = self.zellen(pg)
        zeile = pg.locator('ul[data-zelle]:not([data-zelle="frei"]) li').first
        von = zeile.evaluate("(l) => l.parentElement.dataset.zelle")
        name = zeile.get_attribute('title')
        leer = next(z for z, inhalt in vorher if z != von and z != 'frei' and name not in inhalt and z.split(':')[0] != von.split(':')[0])
        self.ziehen(pg, zeile.locator('.zieh-griff'), pg.locator(f'ul[data-zelle="{leer}"]').locator('..'))
        pg.locator('.zieh-meldung button').wait_for()
        self.assertIn(name, dict(self.zellen(pg))[leer])
        self.assertNotIn(name, dict(self.zellen(pg))[von])
        self.assertIn(name, dict(self.zellen(self.seite('/tasks/raster')))[leer], 'gespeichert')
        pg.keyboard.press('Control+z')
        pg.get_by_text('Gespeichert.').wait_for()
        self.assertEqual(vorher, self.zellen(pg))
        self.assertEqual(sorted(map(str, vorher)), sorted(map(str, self.zellen(self.seite('/tasks/raster')))))
        # Verbindung weg: das Raster steht wieder wie auf dem Server
        pg.context.set_offline(True)
        self.ziehen(pg, pg.locator(f'ul[data-zelle="{von}"] li').first.locator('.zieh-griff'), pg.locator(f'ul[data-zelle="{leer}"]').locator('..'))
        pg.get_by_text('Nicht gespeichert').wait_for()
        self.assertEqual(vorher, self.zellen(pg))
        pg.context.set_offline(False)
        # Tastatur: Alt + Pfeil rechts und zurück
        pg.locator(f'ul[data-zelle="{von}"] li').first.focus()
        pg.keyboard.press('Alt+ArrowRight')
        self.assertNotEqual(vorher, self.zellen(pg))
        self.assertEqual(name, pg.evaluate('document.activeElement.title'))
        # Abbrechen mit Esc
        jetzt = self.zellen(pg)
        x, y = self.mitte(pg, pg.locator('ul[data-zelle]:not([data-zelle="frei"]) li').first.locator('.zieh-griff'))
        pg.mouse.move(x, y)
        pg.mouse.down()
        pg.mouse.move(x + 300, y + 60, steps=4)
        pg.keyboard.press('Escape')
        pg.mouse.up()
        self.assertEqual(jetzt, self.zellen(pg))
        self.assertEqual([], self.fehler)

    def test_finger(self):
        pg = self.seite('/tasks/raster', finger=True)
        zeile = pg.locator('ul[data-zelle]:not([data-zelle="frei"]) li').first
        name, von = zeile.get_attribute('title'), zeile.evaluate("(l) => l.parentElement.dataset.zelle")
        leer = next(z for z, inhalt in self.zellen(pg) if z != 'frei' and name not in inhalt and z.split(':')[0] != von.split(':')[0])
        self.finger(pg, zeile.locator('.zieh-griff'), pg.locator(f'ul[data-zelle="{leer}"]').locator('..'))
        self.assertIn(name, dict(self.zellen(pg))[leer])
        # Seitenleiste: kurzes Wischen rollt nur, erst Halten zieht
        folge = "[...document.querySelectorAll('[data-menu=anwendungen] > .menu-app')].map((x) => x.dataset.app)"
        alt = pg.evaluate(folge)
        eins, drei = pg.locator('[data-menu=anwendungen] > .menu-app').nth(0), pg.locator('[data-menu=anwendungen] > .menu-app').nth(3)
        self.finger(pg, eins, drei)
        self.assertEqual(alt, pg.evaluate(folge))
        self.finger(pg, eins, drei, halten=450)
        self.assertNotEqual(alt[0], pg.evaluate(folge)[0])
        self.assertIn('/tasks/raster', pg.url)

    def test_editoren(self):
        # Signatur: eine Zeile tiefer ziehen wirkt, Alt + Pfeil behält den Fokus, Bausteine lassen sich hineinziehen
        pg = self.seite('/signatur/editor')
        typen = "[...document.querySelectorAll('#ed-dokument .ed-zeile')].map((z) => z.querySelector('.ed-inhalt').textContent.slice(0, 60))"
        pg.locator('.ed-baustein[data-typ="trenner"]').click()
        alt = pg.evaluate(typen)
        self.ziehen(pg, pg.locator('.ed-zeile .zieh-griff').nth(0), pg.locator('.ed-zeile').nth(1), 0.9)
        self.assertEqual([alt[1], alt[0]] + alt[2:], pg.evaluate(typen))
        pg.locator('.ed-zeile').nth(1).focus()
        pg.keyboard.press('Alt+ArrowUp')
        self.assertEqual(alt, pg.evaluate(typen))
        self.assertEqual(0, pg.evaluate("[...document.querySelectorAll('.ed-zeile')].indexOf(document.activeElement)"))
        self.ziehen(pg, pg.locator('.ed-baustein[data-typ="seite"]'), pg.locator('.ed-ende'))
        self.assertEqual(len(alt) + 1, len(pg.evaluate(typen)))
        self.assertEqual([], self.fehler)
        # Sono: Abschnitte ordnen
        pg = self.seite('/sono/bausteine')
        namen = "[...document.querySelectorAll('ol[data-so-abschnitte] .so-gl-text')].map((x) => x.textContent)"
        alt = pg.evaluate(namen)
        self.ziehen(pg, pg.locator('ol[data-so-abschnitte] .zieh-griff').nth(0), pg.locator('ol[data-so-abschnitte] > li').nth(1), 0.9)
        self.assertEqual([alt[1], alt[0]] + alt[2:], pg.evaluate(namen))
        text = "[...document.querySelectorAll('[data-so-organ]:not([hidden]) tbody [data-f=t]')].map((x) => x.value)"
        alt = pg.evaluate(text)
        self.ziehen(pg, pg.locator('[data-so-organ]:not([hidden]) tbody .zieh-griff').nth(1), pg.locator('[data-so-organ]:not([hidden]) tbody tr').nth(0), 0.1)
        self.assertEqual([alt[1], alt[0]] + alt[2:], pg.evaluate(text))
        self.assertEqual([], self.fehler)

    def test_fragebogen(self):
        pg = self.seite('/fragebogen/')
        pg.locator('details.fb-abschnitt').evaluate_all('(l) => l.forEach((d) => { d.open = true; })')
        kat = pg.locator('[data-fb-abschnitt^="k:"] [data-fb-liste]:has(.fb-kachel ~ .fb-kachel)').first
        namen = "(l) => [...l.querySelectorAll('.fb-kachel b')].map((x) => x.textContent)"
        alt = kat.evaluate(namen)
        kat.locator('.fb-kachel').nth(1).hover()
        self.ziehen(pg, kat.locator('.zieh-griff').nth(1), kat.locator('.fb-kachel').nth(0), 0.1)
        self.assertEqual([alt[1], alt[0]] + alt[2:], kat.evaluate(namen))
        # nach rechts zu den gewählten Bögen
        kat.locator('.fb-kachel').nth(0).hover()
        self.ziehen(pg, kat.locator('.zieh-griff').nth(0), pg.locator('.fb-korb'), 0.3)
        self.assertIn(alt[1], pg.locator('[data-fb-korb]').inner_text())
        self.assertEqual([], self.fehler)

    def test_dateien(self):
        for pfad, ziele in (('/tasks/', 0), ('/telefon/', 0)):
            pg = self.seite(pfad)
            self.assertEqual([True, True, ziele], pg.evaluate(DATEI, None), pfad)
            self.assertIn('keine Dateien ablegen', pg.locator('[data-ph-meldung]').inner_text())

    def test_wege(self):
        """Menüwege in Meldungen werden zu Links, aber nur, wenn die Person den Bereich in der Seitenleiste hat."""
        pg = self.seite('/personal/dienstplan')
        ziele = pg.evaluate("""async () => {
          const p = document.createElement('p'); p.className = 'error';
          p.textContent = 'SMS fehlt (Einrichtung → Verbindungen). Siehe Einstellungen → Zeiterfassung oder in T2med Einstellungen → Kalender.';
          document.querySelector('main').append(p); await new Promise(r => setTimeout(r, 50));
          const vorher = [...p.querySelectorAll('a')].map(a => a.getAttribute('href'));
          document.querySelectorAll('aside.side a[href="/verwaltung/drucker"]').forEach(a => a.remove());
          const q = document.createElement('p'); q.textContent = 'Bitte unter Praxis → Drucker zuordnen.';
          document.querySelector('main').append(q); await new Promise(r => setTimeout(r, 50));
          return [vorher, q.querySelectorAll('a').length, p.textContent];
        }""")
        self.assertEqual(ziele[0], ['/verwaltung/verbindungen?v=sms', '/personal/einstellungen#zeit'])
        self.assertEqual(ziele[1], 0)
        self.assertIn('Einstellungen → Kalender', ziele[2])
        self.assertEqual(self.fehler, [])

    def test_datei_feld(self):
        """Direkt auf einem normalen Datei-Feld (Ordner wählen im QM) bleibt das Ablegen dem Browser überlassen; daneben greift der Schutz."""
        pg = self.seite('/qm/import')
        self.assertEqual(pg.evaluate(DATEI, 'input[name=ordnerwahl]')[:2], [False, False])
        self.assertEqual(pg.evaluate(DATEI, 'h1')[:2], [True, True])

    def test_palette_taste(self):
        """Alt + Pfeil auf einer Zeile außerhalb der Listen (Palette der Signatur) tut nichts und wirft keinen Fehler."""
        pg = self.seite('/signatur/editor')
        pg.locator('.ed-baustein').first.focus()
        pg.keyboard.press('Alt+ArrowDown')
        pg.keyboard.press('Alt+ArrowUp')
        self.assertEqual(self.fehler, [])

    def gesendet(self, pg):
        """Körper aller abgeschickten Formulare sammeln, ohne sie zum Server zu lassen."""
        koerper = []

        def weg(r):
            if r.request.method != 'POST':
                r.continue_()
                return
            koerper.append(r.request.post_data or '')
            r.fulfill(status=204)
        pg.route('**/*', weg)
        return koerper

    def test_enter_im_grund(self):
        """Enter im Feld „Grund für …“ lehnt ab und genehmigt nie."""
        pg = self.seite('/personal/urlaub?ansicht=antraege')
        pg.locator('.pe-nein > summary').first.click()
        koerper = self.gesendet(pg)
        feld = pg.locator('.pe-nein[open] input[name=antwort]')
        feld.fill('geht leider nicht')
        feld.press('Enter')
        pg.wait_for_timeout(300)
        self.assertEqual(len(koerper), 1)
        self.assertIn('ja=0', koerper[0])
        self.assertNotIn('ja=1', koerper[0])

    def test_enter_abwesend(self):
        """Tageskarte: Enter im Datum trägt niemanden krank ein; erst Grund und „Eintragen“ senden."""
        pg = self.seite('/personal/dienstplan')
        pg.goto(pg.evaluate("""[...document.querySelectorAll('.pe-dp a[href*="tag="]')].pop().href"""), wait_until='load')
        pg.locator('.pe-dp-abwesend > summary').click()
        koerper = self.gesendet(pg)
        pg.locator('.pe-dp-abwesend input[name=bis]').press('Enter')
        pg.wait_for_timeout(300)
        self.assertEqual(koerper, [])
        pg.locator('.pe-dp-abwesend label', has_text='Fortbildung').click()
        pg.locator('.pe-dp-abwesend button[type=submit]').click()
        if pg.locator('.pe-dp-abwesend .frage-ja, .pe-dp-abwesend [data-ja]').count():
            pg.locator('.pe-dp-abwesend .frage-ja, .pe-dp-abwesend [data-ja]').first.click()
        pg.wait_for_timeout(300)
        self.assertEqual([k.count('art=fortbildung') for k in koerper], [1])

    def test_antragsfelder(self):
        """Abwesenheit eintragen: Bescheinigung nur bei „Krank“ zu sehen, die Notiz nur sonst."""
        pg = self.seite('/personal/urlaub?neu=1')
        for art, krank in (('urlaub', False), ('krank', True)):
            pg.locator('select[data-pe-art]').select_option(art)
            self.assertEqual(pg.locator('[data-pe-nur-krank]').first.is_visible(), krank)
            self.assertEqual(pg.locator('[data-pe-ohne-krank]').first.is_visible(), not krank)

    def test_filtern(self):
        """Lange Listen filtern beim Tippen (Vorlagen im Fragebogen)."""
        pg = self.seite('/fragebogen/vorlagen')
        alle = pg.locator('#fb-liste > li:visible').count()
        pg.locator('[data-filtert]').fill('kopfschmerz')
        self.assertTrue(0 < pg.locator('#fb-liste > li:visible').count() < alle)
        pg.locator('[data-filtert]').fill('gibtesnicht')
        self.assertTrue(pg.locator('.filter-leer').is_visible())


if __name__ == '__main__':
    unittest.main()
