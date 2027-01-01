"""Liste „Für den nächsten Kontakt“ am Anliegen im Telefon, im echten Browser: ein Klick neben „Erledigt“ legt das Anliegen ohne Neuladen nach „Später“,
Zurückholen und Rückgängig holen es zurück, Abhaken erledigt es, dringend fragt nach; im Telefon Erledigtes verlässt die Liste. PC und Handy, erfundene Daten.
Bilder zur Ansicht: LISTE_BILDER=<Ordner>."""
import glob
import json
import os
import pathlib
import re
import shutil
import sqlite3
import subprocess
import sys
import tempfile
import time
import unittest

try:
    from playwright.sync_api import expect, sync_playwright
except ImportError:
    sync_playwright = None

sys.path.insert(0, str(pathlib.Path(__file__).parent))
from test_hausbesuche import BROWSER, LEISE, starten  # noqa: E402

LISTE = 'Auf der Liste für den nächsten Kontakt'


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class ListeTelefon(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.mkdtemp(prefix='ph-liste-')
        self.addCleanup(shutil.rmtree, self.tmp, True)
        pw = sync_playwright().start()
        self.addCleanup(pw.stop)
        try:
            self.browser = pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox'], **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:
            self.skipTest(f'kein Browser: {e}')
        self.addCleanup(self.browser.close)
        env = dict(os.environ, VORSCHAU_DATEN=self.tmp, OMP_THREAD_LIMIT='1', PHP_CLI_SERVER_WORKERS='3')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], env=env, check=True, **LEISE)
        self.spool = pathlib.Path(self.tmp, 'kontaktliste/spool/telefon')
        self.spool.mkdir(0o700, parents=True)
        p, self.url = starten('scripts/modul-vorschau/router.php', env)
        self.addCleanup(lambda: (os.killpg(p.pid, 15), p.wait()))
        self.ordner = f'{self.tmp}/telefon/kienzlefon/vorgaenge'
        self.max = self.kennung('_081200_000001')
        self.dringend = self.kennung('_084500_000002')

    def kennung(self, ende):
        return os.path.basename(glob.glob(f'{self.ordner}/*{ende}.json.enc')[0])[:-9]

    def ort(self, kennung):
        return next((o or 'offen' for o in ('', 'erledigt', 'papierkorb') if os.path.exists(f'{self.ordner}/{o}/{kennung}.json.enc')), 'weg')

    def stand(self):
        """Stand je Kennung in der Datei der Basis."""
        f = self.spool / 'kontaktliste.json'
        return {k: v['stand'] for k, v in dict(json.loads(f.read_text())['vorgaenge']).items()} if f.exists() else {}

    def seite(self, pfad, breite=1400):
        handy = breite < 760
        kontext = self.browser.new_context(viewport={'width': breite, 'height': 900}, locale='de-DE', has_touch=handy, is_mobile=handy)
        self.addCleanup(kontext.close)
        pg = kontext.new_page()
        pg.on('pageerror', lambda e: self.fail(str(e)))
        pg.goto(self.url + pfad, wait_until='networkidle')
        self.breit(pg)
        return pg

    def breit(self, pg):
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0, f'{pg.url} zu breit')

    def bild(self, pg, name, breite):
        ziel = os.environ.get('LISTE_BILDER')
        if ziel:
            pg.screenshot(path=f'{ziel}/telefon-{name}-{breite}.png')

    def reiter(self, pg, name, zahl):
        expect(pg.locator('.vg-reiter a', has_text=name)).to_have_text(re.compile(rf'^{name}\s*{zahl}$'))

    def test_ausgeblendetes_steht_da(self):
        """Abgewählte Blasen bleiben gemerkt: Die Zeile darunter sagt, wie viele Anliegen fehlen (nicht wegen der Suche), und holt alle zurück."""
        pg = self.seite('/telefon/?bereich=neu')
        zeile, alle = pg.locator('#tf-blasen-weg'), pg.locator('#tf-liste .vg-zeile:visible').count()
        expect(zeile).to_be_hidden()
        pg.locator('.vg-chip[data-gruppe=email]').click()
        expect(zeile).to_contain_text('1 Anliegen ausgeblendet')
        pg.reload(wait_until='networkidle')
        expect(zeile).to_be_visible()
        zeile.get_by_role('button', name='Alle zeigen').click()
        expect(zeile).to_be_hidden()
        self.assertEqual(alle, pg.locator('#tf-liste .vg-zeile:visible').count())
        pg.fill('#tf-blasen', 'max mustermann')
        expect(pg.locator('#tf-liste .vg-zeile:visible').first).to_contain_text('Mustermann, Max')
        expect(zeile).to_be_hidden()

    def ablauf(self, breite):
        pg = self.seite(f'/telefon/?bereich=neu&id={self.max}', breite)
        zeile = pg.locator('#tf-liste .vg-zeile', has_text='Mustermann, Max')
        hinweis = pg.locator('[data-tf-liste]')
        handy = breite < 760      # dort steht rechts nur das Anliegen, die Liste links ist nicht zu sehen
        pg.evaluate('window.nichtNeu = true')
        expect(hinweis).to_be_hidden()
        auf = pg.locator('.tf-aktionen [data-tf-auf-liste]')
        expect(auf).to_be_visible()                                            # neben „Erledigt“; an der Karte nur „Liste“, nicht noch einmal dasselbe
        expect(pg.locator('.pk-raster :is(.pk-kl-neu, .pk-kl-auf):visible')).to_have_attribute('aria-label', 'Auf die Liste: etwas für den nächsten Kontakt aufschreiben')
        self.assertEqual(1, pg.get_by_role('button', name='Auf die Liste', exact=True).count())
        auf.click()
        expect(hinweis).to_be_visible()
        expect(auf).to_be_hidden()
        expect(hinweis).to_contain_text(LISTE)
        expect(hinweis).to_contain_text('Wartet unter „Später“, bis der Punkt abgehakt ist')
        expect(pg.locator('.zieh-meldung')).to_contain_text('Auf der Liste. Das Anliegen wartet unter „Später“.')
        self.assertEqual({self.max: 'offen'}, self.stand())
        if not handy:
            expect(zeile).to_have_count(0)
            self.reiter(pg, 'Neu', 5)
            self.reiter(pg, 'Später', 1)
        self.breit(pg)
        self.bild(pg, 'auf-der-liste', breite)
        # „Rückgängig“ der Meldung, dann noch einmal und „Zurückholen“
        pg.locator('.zieh-meldung button').click()
        expect(hinweis).to_be_hidden()
        self.assertEqual({}, self.stand())
        auf.click()
        expect(hinweis).to_be_visible()
        hinweis.get_by_role('button', name='Zurückholen').click()
        expect(hinweis).to_be_hidden()
        expect(pg.locator('.zieh-meldung')).to_contain_text('Von der Liste genommen')
        if not handy:
            expect(zeile).to_have_count(1)
            self.reiter(pg, 'Neu', 6)
        self.assertEqual('offen', self.ort(self.max))
        self.assertTrue(pg.evaluate('window.nichtNeu'), 'Seite wurde neu geladen')
        # Abhaken an der Karte erledigt das Anliegen, Rückgängig holt es wieder
        auf.click()
        expect(hinweis).to_be_visible()
        pg.locator('.pk-kl-auf').click()
        self.bild(pg, 'karte-offen', breite)
        self.assertEqual('12px', pg.locator('.pk-kl-feld .kl-fuss').evaluate('e => getComputedStyle(e).marginTop'))      # Absätze im Patientenkasten haben eigene Abstände
        pg.locator('.pk-kl-feld').get_by_role('checkbox').first.click()
        expect(pg.locator('.zieh-meldung')).to_contain_text('Abgehakt, auch im Telefon.')
        expect(pg.locator('[data-tf-gerade]')).to_have_text('Über die Liste erledigt.')      # selbst abgehakt: nicht „Anna Beispiel hat …“
        expect(pg.locator('.tf-aktionen')).to_be_hidden()
        expect(pg.get_by_role('button', name='Wieder öffnen')).to_be_visible()
        expect(pg.locator('.tf-vorgang').get_by_role('button', name='Auf die Liste')).to_have_count(0)
        self.assertEqual('erledigt', self.ort(self.max))
        self.bild(pg, 'abgehakt', breite)
        pg.locator('.zieh-meldung button').click()
        expect(hinweis).to_be_visible()
        expect(pg.locator('.tf-aktionen')).to_be_visible()
        expect(pg.get_by_role('button', name='Wieder öffnen')).to_be_hidden()
        self.assertEqual('offen', self.ort(self.max))
        # Reiter „Später“ mit Marke; der Verweis der Basis (nur ?id=) öffnet dasselbe Anliegen
        pg.goto(f'{self.url}/telefon/?id={self.max}', wait_until='networkidle')
        expect(pg.locator('[data-tf-liste]')).to_be_visible()
        if not handy:
            expect(pg.locator('.vg-reiter a[aria-current]')).to_contain_text('Später')
            expect(zeile.locator('.tag')).to_have_text('Auf der Liste')
        self.breit(pg)
        self.bild(pg, 'spaeter', breite)
        if handy:
            pg.goto(f'{self.url}/telefon/?bereich=spaeter', wait_until='networkidle')
            expect(zeile.locator('.tag')).to_have_text('Auf der Liste')
            self.bild(pg, 'spaeter-liste', breite)

    def test_pc(self):
        self.ablauf(1400)

    def test_handy(self):
        self.ablauf(390)

    def test_dringend_und_erledigt(self):
        pg = self.seite(f'/telefon/?bereich=neu&id={self.dringend}')
        pg.locator('[data-tf-auf-liste]').click()
        frage = pg.locator('.tf-aktionen .loeschen-frage')
        expect(frage).to_contain_text('Dringend. Trotzdem erst beim nächsten Kontakt?')
        self.bild(pg, 'dringend', 1400)
        self.assertEqual({}, self.stand())
        frage.get_by_role('button', name='Ja').click()
        expect(pg.locator('[data-tf-liste]')).to_be_visible()
        # Hier erledigt: Solange „Rückgängig“ geht, bleibt der Punkt; danach nimmt ihn die nächste Seite von der Liste
        pg.get_by_role('button', name='Erledigt', exact=True).first.click()
        pg.wait_for_load_state('networkidle')
        self.assertEqual('erledigt', self.ort(self.dringend))
        self.assertEqual(0, pg.locator('#tf-liste-uebrig').count())
        self.assertEqual({self.dringend: 'offen'}, self.stand())
        f = f'{self.ordner}/erledigt/{self.dringend}.stand.json'
        s = json.loads(pathlib.Path(f).read_text())
        s['abschluss']['bis'] = int(time.time()) - 1
        pathlib.Path(f).write_text(json.dumps(s))
        pg.goto(f'{self.url}/telefon/', wait_until='networkidle')
        expect(pg.locator('#tf-liste-uebrig')).to_have_count(1)
        self.assertEqual({}, self.stand())
        self.assertEqual(0, pg.locator('.zieh-meldung').count())                  # nebenbei: keine Leiste, die niemand ausgelöst hat
        with sqlite3.connect(f'{self.tmp}/kontaktliste/kontaktliste.sqlite') as db:
            self.assertEqual(0, db.execute("SELECT COUNT(*) FROM punkte WHERE stand = 'offen'").fetchone()[0])
        pg.goto(f'{self.url}/telefon/', wait_until='networkidle')
        self.assertEqual(0, pg.locator('#tf-liste-uebrig').count())
        self.assertEqual('erledigt', self.ort(self.dringend))

    def test_patient_geaendert(self):
        """Der Punkt steht noch beim früheren Patienten: Der Hinweis sagt es, „Zurückholen“ und „Auf die Liste“ wirken trotzdem."""
        pg = self.seite(f'/telefon/?bereich=neu&id={self.max}')
        pg.locator('[data-tf-auf-liste]').click()
        hinweis = pg.locator('[data-tf-liste]')
        expect(hinweis).to_be_visible()
        db = f'{self.tmp}/kontaktliste/kontaktliste.sqlite'

        def fremd():
            with sqlite3.connect(db) as d:
                d.execute('UPDATE punkte SET rid = rid + 1000')
            pg.goto(f'{self.url}/telefon/?id={self.max}', wait_until='networkidle')
            expect(hinweis).to_contain_text('Steht auf der Liste eines anderen Patienten')
            expect(pg.locator('[data-tf-auf-liste]')).to_be_visible()
        fremd()
        pg.locator('[data-tf-auf-liste]').click()                                 # zieht um
        expect(hinweis).to_contain_text(LISTE)
        with sqlite3.connect(db) as d:
            self.assertEqual([(1,)], d.execute("SELECT COUNT(*) FROM punkte WHERE stand = 'offen' AND rid < 1000").fetchall())
            self.assertEqual([(0,)], d.execute("SELECT COUNT(*) FROM punkte WHERE stand = 'offen' AND rid > 1000").fetchall())
        fremd()
        hinweis.get_by_role('button', name='Zurückholen').click()
        expect(hinweis).to_be_hidden()
        self.assertEqual({}, self.stand())
        # Gar niemand zugeordnet: still von der Liste und nach vorn, ohne Rat, etwas anderswo abzuhaken
        pg.locator('[data-tf-auf-liste]').click()
        expect(hinweis).to_be_visible()
        with sqlite3.connect(f'{self.tmp}/patienten/patienten.sqlite') as d:
            d.execute("DELETE FROM patienten WHERE nachname = 'Mustermann'")
        pg.goto(f'{self.url}/telefon/?id={self.max}', wait_until='networkidle')
        expect(pg.locator('.pk-kl-neu, .pk-kl-auf')).to_have_count(0)
        expect(hinweis).to_contain_text('Steht auf der Liste des früher zugeordneten Patienten')
        hinweis.get_by_role('button', name='Zurückholen').click()
        expect(pg.locator('.notice', has_text='Zurückgeholt.')).to_be_visible()
        expect(pg.get_by_text('Der Punkt steht noch auf der Liste')).to_have_count(0)
        self.assertEqual({}, self.stand())

    def test_ohne_karte(self):
        """Lässt sich der Punkt nicht entfernen (Basis nicht erreichbar), kommt wenigstens das Anliegen zurück, und die Seite sagt es."""
        pg = self.seite(f'/telefon/?bereich=neu&id={self.max}')
        pg.locator('[data-tf-auf-liste]').click()
        expect(pg.locator('[data-tf-liste]')).to_be_visible()
        pg.evaluate('window.Praxisherz.liste = () => Promise.resolve(false)')
        pg.locator('[data-tf-liste]').get_by_role('button', name='Zurückholen').click()
        expect(pg.locator('.notice', has_text='Der Punkt steht noch auf der Liste')).to_be_visible()
        expect(pg.locator('.vg-reiter a[aria-current]')).to_contain_text('Neu')
        vorn = pg.locator('[data-tf-liste-vorn]')
        expect(vorn).to_contain_text('Steht noch auf der Liste')
        self.bild(pg, 'vorn', 1400)
        vorn.get_by_role('button', name='Nach „Später“ legen').click()
        expect(pg.locator('.notice', has_text='wartet unter „Später“')).to_be_visible()
        expect(pg.locator('#tf-liste .vg-zeile', has_text='Mustermann, Max')).to_have_count(0)
        self.assertEqual({self.max: 'offen'}, self.stand())


if __name__ == '__main__':
    unittest.main()
