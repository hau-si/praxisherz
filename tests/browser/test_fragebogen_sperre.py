"""Ein Fragebogen öffnet sich erst mit dem richtigen Geburtsdatum: Patientenseite des Briefkastens mit echten Umschlägen aus Umschlag.php (falsches Datum,
fünf Versuche, Sprachen, berichtigtes Datum ohne neues Laden, Weitermachen, Tablet) und der Hinweis beim Schicken ohne Geburtsdatum. Nur erfundene Daten.
Ohne Playwright übersprungen. Aufruf: python3 -B -m unittest -v tests/browser/test_fragebogen_sperre.py"""
import json
import os
import subprocess
import sys
from unittest import mock

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from test_ablaeufe import ROOT  # noqa: E402
import test_fragebogen_karten as karten  # noqa: E402

ID, ANHANG, GEB = 'A' * 22, 'BBBBBBBBBBBBBBBBBBBBBA', '1970-04-01'
BOGEN = {'einleitung': 'Guten Tag, bitte beantworten Sie einige Fragen.', 'bausteine': [
    {'id': 'a', 'typ': 'text', 'frage': 'Haben Sie Allergien?'}, {'id': 'b', 'typ': 'text', 'frage': 'Möchten Sie uns noch etwas sagen?'}],
    'sprachen': {'en': {'titel': 'New patient form', 'einleitung': 'Please answer a few questions.', 'bausteine': {'a': {'frage': 'Do you have allergies?'}}},
                  'ar': {'titel': 'نموذج', 'einleitung': '', 'bausteine': {}}}}
BAUEN = ('namespace PraxisherzFragebogen; require $argv[1] . "/modules/fragebogen/src/Umschlag.php"; echo json_encode(Umschlag::schliessen('
         '["titel" => "Aufnahmebogen", "bogen" => json_decode($argv[2], true), "schluessel" => "AAAA"], $argv[3], $argv[4], $argv[5], $argv[6]));')


def setUpModule():
    if not karten.sync_playwright:
        raise karten.unittest.SkipTest('Playwright fehlt')


def umschlag(geb, telefon='01234 56789'):
    return json.loads(subprocess.run(['php', '-r', BAUEN, str(ROOT), json.dumps(BOGEN), ANHANG, ID, geb, telefon], check=True, capture_output=True, text=True).stdout)


class Sperre(karten.unittest.TestCase):
    setUpClass = classmethod(karten.Karten.setUpClass.__func__)
    tearDownClass = classmethod(karten.Karten.tearDownClass.__func__)
    passt = karten.Karten.passt

    def seite(self, paket, seite=None, tablet=''):
        self.antwort = {'praxis': 'Praxis Dr. med. Erika Beispiel', 'paket': paket, 'bewertung': False, 'ticket': 'x', 'bits': 1, 'ablauf': 2000000000}
        pg = seite
        if not pg:
            ctx = self.browser.new_context(viewport={'width': 390, 'height': 844}, has_touch=True, is_mobile=True)
            self.addCleanup(ctx.close)
            pg = ctx.new_page()
            self.fehler = []
            pg.set_default_timeout(6000)
            pg.on('pageerror', lambda e: self.fehler.append(str(e)))
            pg.on('console', lambda m: self.fehler.append(m.text) if 'Content Security' in m.text else None)
            pg.route('**/oeffnen', lambda r: r.fulfill(status=200, content_type='application/json', body=json.dumps(self.antwort)))
        basis = f'http://127.0.0.1:{self.ports["bk"]}'
        if tablet:
            pg.goto(f'{basis}/f/{ID}')
            pg.evaluate("d => sessionStorage.setItem('ph-tablet', JSON.stringify(d))", {'zurueck': f'{basis}/t/{"T" * 22}', 'geb': tablet, 'tablet': 'T' * 22})
        pg.goto('about:blank')
        pg.goto(f'{basis}/f/{ID}#{ANHANG}', wait_until='networkidle')
        return pg

    def datum(self, pg, geb):
        pg.locator('input[type=date]').fill(geb)
        pg.locator('.unten .haupt').click()

    def gemerkt(self, pg):
        """Warten, bis der Zwischenstand wirklich auf dem Handy liegt (er wird im Hintergrund verschlüsselt)."""
        for _ in range(60):
            if 'ph-fb-' in pg.evaluate('JSON.stringify(localStorage)'):
                return
            pg.wait_for_timeout(100)
        self.fail('nichts gemerkt')

    def bild(self, pg, name):
        if os.environ.get('SPERRE_BILDER'):
            pg.wait_for_timeout(250)
            pg.screenshot(path=f'{os.environ["SPERRE_BILDER"]}/{name}.png', full_page=True)

    def test_falsch_fuenfmal_dann_richtig(self):
        pg = self.seite(umschlag(GEB))
        self.assertNotIn('Aufnahmebogen', pg.locator('body').inner_text())
        self.assertEqual([k.inner_text() for k in pg.locator('.sprache').all()], ['Deutsch', 'English', 'العربية'])     # Sprachwahl geht schon vor dem Öffnen
        for n in range(1, 6):
            self.datum(pg, f'1970-05-0{n}')
            pg.locator('.fehler', has_text='passt nicht').wait_for()
            pg.locator('.unten .haupt:enabled').wait_for()
            self.assertEqual(pg.locator('.anrufen').count(), 1 if n == 5 else 0)
        self.assertIn('Bitte rufen Sie die Praxis an', pg.locator('.anrufen').inner_text())
        self.assertEqual(pg.locator('.anrufen a').get_attribute('href'), 'tel:0123456789')
        self.assertNotIn('Aufnahmebogen', pg.locator('body').inner_text())
        self.passt(pg)
        self.bild(pg, 'fuenfmal')
        pg.locator('.sprache', has_text='English').click()
        self.assertIn('call the practice', pg.locator('.anrufen').inner_text())
        self.datum(pg, GEB)                                                                                      # der Link bleibt brauchbar
        pg.locator('h2', has_text='New patient form').wait_for()
        pg.locator('.unten .haupt').click()
        pg.locator('h2', has_text='Do you have allergies?').wait_for()
        self.assertEqual(self.fehler, [])

    def test_ohne_telefon_und_berichtigt(self):
        pg = self.seite(umschlag('1970-04-10', ''))
        for _ in range(5):
            self.datum(pg, GEB)
            pg.locator('.unten .haupt:enabled').wait_for()
            pg.locator('.fehler', has_text='passt nicht').wait_for()
        pg.locator('.anrufen').wait_for()
        self.assertEqual(pg.locator('.anrufen a').count(), 0)
        self.antwort['paket'] = umschlag(GEB, '')            # die Praxis berichtigt das Datum am Telefon: derselbe Link, dieselbe offene Seite
        self.datum(pg, GEB)
        pg.locator('h2', has_text='Aufnahmebogen').wait_for()
        self.assertEqual(self.fehler, [])

    def test_schreibweise_und_nummer(self):
        pg = self.seite(umschlag(GEB))
        feld = pg.locator('input[type=date]')
        for _ in range(6):                                   # zweistellig getipptes Jahr (Datumsfeld: 0070): unvollständig, kein falsches Datum
            self.datum(pg, '0070-04-01')
            pg.locator('.fehler', has_text='eingeben').wait_for()
        self.assertEqual(pg.locator('.anrufen').count(), 0)
        self.assertEqual(pg.locator('#' + feld.get_attribute('aria-describedby')).inner_text(), 'Bitte Ihr Geburtsdatum eingeben.')
        for _ in range(5):
            self.datum(pg, '1970-05-01')
            pg.locator('.fehler', has_text='passt nicht').wait_for()
            pg.locator('.unten .haupt:enabled').wait_for()
        pg.locator('.sprache', has_text='العربية').click()   # Zifferngruppen der Nummer bleiben auch von rechts nach links in ihrer Reihenfolge
        x = pg.evaluate("""() => { const n = document.querySelector('.anrufen a').firstChild, links = s => { const r = document.createRange(), i = n.data.indexOf(s);
            r.setStart(n, i); r.setEnd(n, i + s.length); return r.getBoundingClientRect().left; }; return [links('01234'), links('56789')]; }""")
        self.assertLess(x[0], x[1])
        self.bild(pg, 'arabisch')
        pg.locator('.sprache', has_text='Deutsch').click()
        pg.evaluate("() => { document.querySelector('input[type=date]').type = 'text'; }")      # Browser ohne Datumsfeld
        pg.locator('.feld input').fill('1.4.1970')
        pg.locator('.unten .haupt').click()
        pg.locator('h2', has_text='Aufnahmebogen').wait_for()
        self.assertEqual(self.fehler, [])

    def test_nachgetragen(self):
        # Ohne Geburtsdatum geschickt und angefangen; dann trägt die Praxis es nach: Die Antworten auf dem Handy bleiben
        pg = self.seite(umschlag(''))
        self.datum(pg, GEB)
        pg.locator('.unten .haupt').click()
        pg.locator('.inhalt input, .inhalt textarea').first.fill('Pollen')
        pg.locator('.unten .haupt').click()
        pg.locator('h2', has_text='noch etwas sagen').wait_for()
        pg.locator('.merken:visible').wait_for()
        for _ in range(2):
            self.seite(umschlag(GEB), pg)
            self.datum(pg, GEB)
            pg.locator('h2', has_text='noch etwas sagen').wait_for()
            pg.locator('.unten .zweit').click()
            self.assertEqual(pg.locator('.inhalt input, .inhalt textarea').first.input_value(), 'Pollen')
            pg.locator('.unten .haupt').click()
            pg.locator('h2', has_text='noch etwas sagen').wait_for()
        self.assertEqual(self.fehler, [])

    def test_weitermachen(self):
        paket = umschlag(GEB)
        pg = self.seite(paket)
        self.datum(pg, GEB)
        pg.locator('h2', has_text='Aufnahmebogen').wait_for()
        pg.locator('.unten .haupt').click()
        pg.locator('.inhalt input, .inhalt textarea').first.fill('Pollen')
        pg.locator('.unten .haupt').click()
        pg.locator('h2', has_text='noch etwas sagen').wait_for()
        pg.wait_for_timeout(300)
        self.assertNotIn('Pollen', pg.evaluate('JSON.stringify(localStorage)'))
        self.seite(paket, pg)
        self.assertIn('schon angefangen', pg.locator('main').inner_text())
        self.assertNotIn('Aufnahmebogen', pg.locator('main').inner_text())
        self.datum(pg, '1970-05-01')
        pg.locator('.fehler', has_text='passt nicht').wait_for()
        pg.locator('.unten .haupt:enabled').wait_for()
        self.datum(pg, GEB)
        pg.locator('h2', has_text='noch etwas sagen').wait_for()
        pg.locator('.unten .zweit').click()
        self.assertEqual(pg.locator('.inhalt input, .inhalt textarea').first.input_value(), 'Pollen')
        # Fünfmal falsch beim Weitermachen: Gemerktes weg, Hinweis auf den Anruf, der Link geht weiter
        self.seite(paket, pg)
        for n in range(1, 6):
            self.datum(pg, f'1970-05-0{n}')
            pg.locator('.fehler:visible').wait_for()
            pg.locator('.unten .haupt:enabled').wait_for()
        pg.locator('.fehler', has_text='fünfmal').wait_for()
        pg.locator('.anrufen').wait_for()
        self.datum(pg, GEB)
        pg.locator('h2', has_text='Aufnahmebogen').wait_for()
        self.assertEqual(self.fehler, [])

    def test_geaendert_beim_weitermachen(self):
        """Angefangen, dann ändert die Praxis das Datum: Der gemerkte Stand geht nicht mehr auf. Die Seite sagt, warum es von vorn losgeht."""
        for leer in (False, True):                           # mit und ohne Einleitung der Praxis
            with self.subTest(leer=leer), mock.patch.dict(BOGEN, {'einleitung': ''} if leer else {}):
                pg = self.seite(umschlag('1970-04-10'))
                self.datum(pg, '1970-04-10')
                if not leer:
                    pg.locator('h2', has_text='Aufnahmebogen').wait_for()
                    pg.locator('.unten .haupt').click()
                pg.locator('h2', has_text='Allergien').wait_for()
                pg.locator('.inhalt input, .inhalt textarea').first.fill('Pollen')
                pg.locator('.unten .haupt').click()
                pg.locator('h2', has_text='noch etwas sagen').wait_for()
                self.gemerkt(pg)
                self.seite(umschlag(GEB), pg)
                self.datum(pg, GEB)
                pg.locator('.hinweis[role=status]', has_text='Bitte beginnen Sie noch einmal von vorn. In der Praxis wurde das Geburtsdatum geändert').wait_for()
                pg.locator('h2', has_text='Allergien' if leer else 'Aufnahmebogen').wait_for()
                self.passt(pg)
                self.bild(pg, f'von-vorn-{leer}')
                pg.locator('.unten .haupt').click()
                self.assertEqual(pg.locator('.hinweis[role=status]', has_text='von vorn').count(), 0)
                self.assertEqual(self.fehler, [])

    def test_browser_kann_nicht_rechnen(self):
        """Kann der Browser den Schlüssel nicht berechnen, liegt es nicht am Datum: kein „passt nicht“, kein gezählter Versuch, der Weg zur Praxis gleich beim ersten Mal."""
        kaputt = """() => { const s = crypto.subtle; window.heil = s.deriveBits;
            Object.defineProperty(s, 'deriveBits', {configurable: true, value: () => Promise.reject(new DOMException('x', 'NotSupportedError'))}); }"""
        paket = umschlag(GEB)
        pg = self.seite(paket)
        pg.evaluate(kaputt)
        for _ in range(6):
            self.datum(pg, GEB)
            pg.locator('.fehler', has_text='Ihr Browser kann diesen Fragebogen leider nicht öffnen').wait_for()
            pg.locator('.unten .haupt:enabled').wait_for()
            self.assertEqual(pg.locator('.anrufen').count(), 1)
        self.assertNotIn('passt nicht', pg.locator('main').inner_text())
        self.assertIn('Bitte rufen Sie die Praxis an', pg.locator('.anrufen').inner_text())
        self.assertEqual(pg.locator('.anrufen a').get_attribute('href'), 'tel:0123456789')
        self.passt(pg)
        self.bild(pg, 'browser')
        pg.locator('.sprache', has_text='English').click()   # nicht als fünf falsche Versuche gezählt
        self.assertEqual(pg.locator('.anrufen').count(), 0)
        pg.locator('.sprache', has_text='Deutsch').click()
        pg.evaluate("() => { Object.defineProperty(crypto.subtle, 'deriveBits', {configurable: true, value: window.heil}); }")
        self.datum(pg, GEB)
        pg.locator('h2', has_text='Aufnahmebogen').wait_for()
        pg.locator('.unten .haupt').click()
        pg.locator('.inhalt input, .inhalt textarea').first.fill('Pollen')
        pg.locator('.unten .haupt').click()
        pg.locator('h2', has_text='noch etwas sagen').wait_for()
        self.gemerkt(pg)
        self.seite(paket, pg)                                # beim Weitermachen: Das Gemerkte wird davon nie gelöscht
        pg.evaluate(kaputt)
        for _ in range(6):
            self.datum(pg, GEB)
            pg.locator('.fehler', has_text='Ihr Browser kann').wait_for()
            pg.locator('.unten .haupt:enabled').wait_for()
        self.assertIn('ph-fb-', pg.evaluate('JSON.stringify(localStorage)'))
        self.assertEqual(self.fehler, [])

    def test_tablet_und_ohne_sperre(self):
        pg = self.seite(umschlag(GEB), tablet=GEB)          # am Tablet der Praxis steht das Datum schon fest: gleich offen, kein zweites Eintippen
        pg.locator('h2', has_text='Aufnahmebogen').wait_for()
        self.assertEqual(pg.locator('input[type=date]').input_value(), GEB)
        pg.locator('.unten .haupt').click()
        pg.locator('h2', has_text='Haben Sie Allergien?').wait_for()
        pg = self.seite(umschlag(''))                       # ohne Geburtsdatum geschickt: jedes Datum geht, geprüft wird in der Praxis
        self.datum(pg, '1980-01-01')
        pg.locator('h2', has_text='Aufnahmebogen').wait_for()
        self.assertEqual(self.fehler, [])

    def test_wartezeit(self):
        pg = self.seite(umschlag(GEB))
        ms = pg.evaluate(f"async () => {{ const t = performance.now(); "
                         f"await PraxisherzFormular.gebSchluessel('{ANHANG}', '{ID}', '{GEB}', 300000); return performance.now() - t; }}")
        self.assertLess(ms, 1500)
        if os.environ.get('SPERRE_BILDER'):
            print(f'Ableitung: {ms:.0f} ms')

    def test_team(self):
        ctx = self.browser.new_context(viewport={'width': 1440, 'height': 900})
        self.addCleanup(ctx.close)
        pg = ctx.new_page()
        pg.set_default_timeout(6000)
        fehler = []
        pg.on('pageerror', lambda e: fehler.append(str(e)))
        basis = f'http://127.0.0.1:{self.ports["module"]}/fragebogen/'
        pg.goto(basis, wait_until='networkidle')
        pg.locator('.fb-kachel input[type=checkbox]').first.check()
        self.assertFalse(pg.locator('[data-fb-geb-fehlt]').is_visible())
        pg.locator('#fb-patient .ph-wahl .pk-knopf').click()
        for feld, wert in (('nachname', 'Mustermann'), ('vorname', 'Max'), ('geburtsdatum', '03.02.1980')):
            pg.fill(f'#fb-patient .ph-hand input[name={feld}]', wert)
        pg.locator('#fb-patient .ph-hand button[type=submit]').click()
        pg.locator('.fb-pk-kontakt').wait_for()
        self.assertFalse(pg.locator('[data-fb-geb-fehlt]').is_visible())
        # Patient ohne Geburtsdatum (z. B. aus T2med): Hinweis, aber kein Verbot
        pg.evaluate("""() => { const g = document.querySelector('[data-fb-feld="geburtsdatum"]'); g.readOnly = false;
            document.querySelector('[data-fb-felder]').classList.remove('kurz-geb');
            g.value = ''; g.dispatchEvent(new Event('input', {bubbles: true})); }""")
        self.assertIn('ohne die Sperre', pg.locator('[data-fb-geb-fehlt]').inner_text())
        self.bild(pg, 'schicken-ohne-datum')
        pg.locator('.fb-aktionen button[value=qr]').click()
        pg.wait_for_load_state('networkidle')
        self.assertIn('Einladung angelegt', ' '.join(pg.locator('.notice').all_inner_texts()))
        self.assertIn('Ohne Geburtsdatum verschickt', pg.locator('main').inner_text())
        pg.locator('.fb-nachtrag summary', has_text='Geburtsdatum nachtragen').click()
        for breite in (1440, 390):
            pg.set_viewport_size({'width': breite, 'height': 900})
            self.passt(pg)
            self.bild(pg, f'nachtragen-{breite}')
        pg.set_viewport_size({'width': 1440, 'height': 900})
        pg.fill('.fb-nachtrag input[name=geburtsdatum]', '1980-02-03')
        pg.locator('.fb-nachtrag button', has_text='Nachtragen').click()
        pg.wait_for_load_state('networkidle')
        text = pg.locator('main').inner_text()
        self.assertIn('Geburtsdatum geändert', text)
        self.assertIn('geb. 03.02.1980', text)
        self.assertEqual(pg.locator('.fb-nachtrag summary', has_text='Geburtsdatum ändern').count(), 1)
        self.bild(pg, 'geaendert')
        self.assertEqual(fehler, [])


if __name__ == '__main__':
    karten.unittest.main()
