"""Vertretungspatient im echten Browser (Chromium über Playwright) gegen die Vorschau mit erfundenen Daten, am PC und am Handy:
in der Übersicht des Patienten und im Modul Auswertung erst
nach der Rückfrage gesetzt, mit einem Klick zurückgenommen; Marke an der Patientenkarte, die DMP-Zeile ist weg, die übrigen Fragen bleiben.
Ohne Playwright übersprungen. PH_BILDER=<Ordner> legt Bilder ab.
Aufruf: python3 -B -m unittest -v tests/browser/test_vertretung.py"""
import contextlib
import datetime
import os
import pathlib
import shutil
import sqlite3
import subprocess
import sys
import tempfile
import time
import unittest
import zoneinfo

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from test_ablaeufe import BROWSER, ROOT, freier_port, sync_playwright, warten_auf  # noqa: E402

JETZT = str(int(datetime.datetime(2026, 12, 22, 10, 0, tzinfo=zoneinfo.ZoneInfo('Europe/Berlin')).timestamp()))
# Statt des Dienstes praxisherz-patienten: Meldungen der Module sofort übernehmen
DIENST = '''foreach (["Verzeichnis", "Symbole"] as $c) require_once "core/php/$c.php";
$v = Praxisherz\\Core\\Verzeichnis::class; $v::$ordner = "$argv[1]/patienten"; $v::$meldungen = "$argv[1]/meldungen";
$v::$quartal = "2026-4"; $v::$besitzerVon = static fn(): string => "auswertung";
while (true) { if (glob("$argv[1]/meldungen/*.json")) $v::meldungen(["auswertung"]); usleep(100000); }'''


# Diese Prüfungen brauchen die ganzen Regelpakete (docs/LIZENZ.md); alles andere läuft mit den erfundenen Beispielen unter modules/auswertung/tests/beispiel
NUR_MIT_ZUSATZ = unittest.skipUnless(os.path.isdir(os.path.join(os.environ.get('PRAXISHERZ_ZUSATZ') or '/keine', 'pakete')), 'übersprungen: PRAXISHERZ_ZUSATZ fehlt')


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Vertretung(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-vertr-')
        cls.prozesse = []
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp, PHP_CLI_SERVER_WORKERS='3', PRAXISHERZ_AUSWERTUNG_JETZT=JETZT, VORSCHAU_AUSWERTUNG_HZV='1')
        still = {'cwd': ROOT, 'stdout': subprocess.DEVNULL, 'stderr': subprocess.DEVNULL}
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], env=env, check=True, **still)
        os.makedirs(cls.tmp + '/meldungen', exist_ok=True)
        port = freier_port()
        cls.prozesse.append(subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], env=env, start_new_session=True, **still))
        cls.prozesse.append(subprocess.Popen(['php', '-r', DIENST, cls.tmp], env=env, start_new_session=True, **still))
        warten_auf(port)
        cls.url = f'http://127.0.0.1:{port}'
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
        for p in cls.prozesse:
            with contextlib.suppress(ProcessLookupError):
                os.killpg(p.pid, 15)   # eigene Gruppe: Server und seine Arbeiter
            p.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    def seite(self, pfad, breite):
        s = self.browser.new_page(viewport={'width': breite, 'height': 900 if breite > 500 else 844}, locale='de-DE', device_scale_factor=2 if os.environ.get('PH_BILDER') else 1)
        self.addCleanup(s.close)
        s.set_default_timeout(15000)
        self.fehler = []
        s.on('pageerror', lambda e: self.fehler.append(str(e)))
        s.on('console', lambda m: self.fehler.append(m.text) if m.type == 'error' and 'Content Security' in m.text else None)
        s.goto(self.url + pfad)
        return s

    def bild(self, s, name):
        if os.environ.get('PH_BILDER'):
            s.wait_for_timeout(700)      # das Rollen ist zu Ende
            s.screenshot(path=f"{os.environ['PH_BILDER']}/{name}.png")

    def passt(self, s):
        self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0, 'rollt seitlich')

    def zeile(self, nummer):
        with contextlib.closing(sqlite3.connect(f'{self.tmp}/patienten/patienten.sqlite')) as db:
            return db.execute('SELECT rid, vertretung FROM patienten WHERE nummer = ?', (nummer,)).fetchone()

    def warten(self, nummer, soll):
        for _ in range(100):
            if self.zeile(nummer)[1] == soll:
                return
            time.sleep(0.05)
        self.fail(f'Verzeichnis steht nicht auf {soll}')

    def ganzer_weg(self, s, nummer, breite, ort):
        """Setzen (erst Abbrechen, dann Ja)"""
        knopf = s.locator('.ph-vertr button:has-text("Vertretungspatient")')
        self.assertEqual(knopf.count(), 1)
        self.assertEqual(self.zeile(nummer)[1], 0)
        # Was es bewirkt, steht vorher hinter dem „?“ (am Handy gibt es kein Schweben)
        s.locator('.ph-vertr .hilfe-knopf').click()
        s.wait_for_selector(':text("Keine Vorschläge zu DMP")')
        self.bild(s, f'{ort}-hilfe-{breite}')
        s.keyboard.press('Escape')
        danach = '''() => { const v = document.querySelector('.ph-vertr'), k = v.getBoundingClientRect();
            let n = v.nextElementSibling; while (!n.offsetHeight) n = n.nextElementSibling;
            const r = n.getBoundingClientRect(); return [r.top + scrollY, r.top - k.bottom]; }'''
        oben, abstand = s.evaluate(danach)
        if breite < 500:
            self.assertGreaterEqual(abstand, 8, 'klebt an der nächsten Karte')
        knopf.click()
        frage = s.locator('.loeschen-frage')
        frage.wait_for()
        self.assertAlmostEqual(s.evaluate(danach)[0], oben, delta=2, msg='die Rückfrage verschiebt die Seite')
        self.assertIn('Als Vertretung markieren?', frage.inner_text())
        self.passt(s)
        self.bild(s, f'{ort}-frage-{breite}')
        frage.locator('button').last.click()                     # Abbrechen: nichts geschieht
        frage.wait_for(state='detached')
        self.assertEqual(self.zeile(nummer)[1], 0)
        knopf.click()
        s.locator('.loeschen-frage button').first.click()
        s.wait_for_selector('.ph-vertr:has-text("Zurücknehmen")')
        self.warten(nummer, 1)
        # Die Marke steht an der Patientenkarte, die die Basis ergänzt
        s.wait_for_selector('.pk-lage:has-text("Vertretung")')
        s.wait_for_timeout(500)
        self.passt(s)
        zeilen = s.evaluate('''() => { const n = document.querySelector('.pk-namezeile strong'); return n.offsetHeight / parseFloat(getComputedStyle(n).lineHeight); }''')
        self.assertLess(zeilen, 1.5, 'Die Marke drückt den Namen in mehrere Zeilen')
        s.evaluate('() => scrollTo(0, innerWidth > 500 ? 0 : document.querySelector(".ph-vertr").getBoundingClientRect().top + scrollY - 150)')      # Karte im Bild
        self.bild(s, f'{ort}-{breite}')

    def zuruecknehmen(self, s, nummer):
        s.locator('.ph-vertr button:has-text("Zurücknehmen")').click()      # ein Klick, keine Rückfrage
        s.wait_for_selector('.ph-vertr button:has-text("Vertretungspatient")')
        self.warten(nummer, 0)
        self.assertEqual(self.fehler, [])

    def test_uebersicht_der_basis(self):
        rid = self.zeile('61204')[0]
        for breite in (1440, 390):
            with self.subTest(breite=breite):
                s = self.seite(f'/verwaltung/patienten?id={rid}&ansicht=uebersicht', breite)
                dmp = self.seite('/auswertung/dmp', breite)
                self.assertIn('Muster, Hanna', dmp.inner_text('main'))
                self.ganzer_weg(s, '61204', breite, 'uebersicht')
                dmp.reload()
                self.assertNotIn('Muster, Hanna', dmp.inner_text('main'))       # keine DMP-Zeile, solange die Marke steht
                self.zuruecknehmen(s, '61204')
                dmp.reload()
                self.assertIn('Muster, Hanna', dmp.inner_text('main'))

    def test_auswertung(self):
        for breite in (1440, 390):
            with self.subTest(breite=breite):
                s = self.seite('/auswertung/patienten?b=quartal', breite)
                s.click('.vg-liste a:has-text("Vorlage, Renate")')
                s.wait_for_selector('#aw-patient:has-text("Vorlage")')
                vorher = s.locator('.aw-ftext').all_inner_texts()
                self.ganzer_weg(s, '61703', breite, 'auswertung')
                self.assertIn('Vorlage', s.inner_text('#aw-patient'))
                nachher = s.locator('.aw-ftext').all_inner_texts()
                self.assertFalse([t for t in nachher if 'DMP' in t or 'Hausarzt' in t], nachher)
                self.assertTrue(set(nachher) <= set(vorher))
                self.zuruecknehmen(s, '61703')
                self.assertEqual(s.locator('.aw-ftext').all_inner_texts(), vorher)


    @NUR_MIT_ZUSATZ
    def test_hzv_vertretung_vergessen(self):
        """Warnung rot und zuerst, mit einem Klick markieren, HZV bei anderem Arzt vorbelegt und von Hand änderbar"""
        nr = '62801'
        rid = self.zeile(nr)[0]
        for breite in (1440, 390):
            with self.subTest(breite=breite):
                s = self.seite('/auswertung/patienten?b=tag', breite)
                self.assertIn('HZV-Vertretung vergessen?', s.locator('.vg-liste a:has-text("Vertreten, Volker")').inner_text())
                s.click('.vg-liste a:has-text("Vertreten, Volker")')
                s.wait_for_selector('#aw-patient:has-text("Vertreten")')
                self.assertIn('HZV-Vertretung vergessen?', s.locator('.aw-ftext').first.inner_text())
                self.assertTrue(s.locator('.aw-warnt .aw-schritt').is_visible(), 'ohne Aufklappen')
                self.passt(s)
                self.bild(s, f'hzv-warnung-{breite}')
                s.click('.ph-vertr button:has-text("Als Vertretungspatient markieren")')
                s.wait_for_selector('.ph-vertr:has-text("Zurücknehmen")')
                self.warten(nr, 1)
                self.assertIn('AOK Bayern (laut T2med)', ' '.join(s.locator('.ph-vertr-hzv summary').inner_text().split()))
                self.assertEqual(s.locator('.aw-warnt').count(), 1)
                self.passt(s)
                self.bild(s, f'hzv-markiert-{breite}')
                s.click('.ph-vertr-hzv summary')
                self.passt(s)
                self.bild(s, f'hzv-wahl-{breite}')
                s.click('.ph-vertr-hzv button[value="nein"]')
                s.wait_for_selector('.ph-vertr-hzv summary strong:text-is("nein")')
                self.assertEqual(s.locator('.aw-warnt').count(), 0)
                self.assertIn('nein (von Hand ab 4/2026; laut T2med: AOK Bayern)', ' '.join(s.locator('.ph-vertr-hzv summary').inner_text().split()))
                self.passt(s)
                self.bild(s, f'hzv-abweichung-{breite}')
                # In der Übersicht derselbe Baustein
                u = self.seite(f'/verwaltung/patienten?id={rid}&ansicht=uebersicht', breite)
                u.click('.ph-vertr-hzv summary')
                self.passt(u)
                u.click('.ph-vertr-hzv button[value="AOK_BY_HZV"]')
                u.wait_for_selector('.ph-vertr-hzv summary strong:text-is("AOK Bayern")')
                u.wait_for_selector('.pk-lage:has-text("Vertretung, HZV")')
                self.passt(u)
                self.bild(u, f'hzv-uebersicht-{breite}')
                u.click('.ph-vertr button:has-text("Zurücknehmen")')
                u.wait_for_selector('.ph-vertr button:has-text("Als Vertretungspatient markieren")')
                self.warten(nr, 0)
                self.assertEqual(self.fehler, [])
                s.reload()      # die Angabe ist mit der Marke weg: Die Auswertung merkt es bei der nächsten Anfrage
                for _ in range(40):
                    if s.locator('.aw-warnt').count():
                        break
                    s.wait_for_timeout(500)
                    s.reload()
                self.assertEqual(s.locator('.aw-warnt').count(), 1)


if __name__ == '__main__':
    unittest.main()
