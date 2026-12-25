"""Liste „Für den nächsten Kontakt“ im echten Browser: an der Patientenkarte eines Moduls (
ein Klick mit Vorgang, dringend mit Rückfrage, Texte zum Ändern und Auswählen, abhaken, ändern, löschen,
Rückgängig, Ereignis und Aufruf für die Module), in der Patientenübersicht, am Hausbesuch, auf dem Druckblatt und unter „Überfällig“. PC und Handy."""
import contextlib
import datetime
import json
import os
import pathlib
import shutil
import sqlite3
import subprocess
import sys
import tempfile
import unittest

try:
    from playwright.sync_api import sync_playwright
except ImportError:
    sync_playwright = None

sys.path.insert(0, str(pathlib.Path(__file__).parent))
from test_hausbesuche import BROWSER, LEISE, ROOT, starten  # noqa: E402

UEBERSICHT = '/verwaltung/patienten?ansicht=uebersicht&id='
KARTE = "document.querySelector('[data-pk-vorgang]')"


@unittest.skipIf(sync_playwright is None, 'playwright nicht installiert')
class Kontaktliste(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.mkdtemp()
        self.addCleanup(shutil.rmtree, self.tmp, True)
        pw = sync_playwright().start()
        self.addCleanup(pw.stop)
        try:
            self.browser = pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox'], **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:
            self.skipTest(f'kein Browser: {e}')
        self.addCleanup(self.browser.close)

    def server(self, skript, env):
        p, self.url = starten(skript, env)
        self.addCleanup(lambda: (os.killpg(p.pid, 15), p.wait()))

    def basis(self):
        env = dict(os.environ, HB_DATEN=self.tmp, HB_LISTE='1', PHP_CLI_SERVER_WORKERS='3')
        r = subprocess.run(['php', 'tests/browser/hausbesuche-vorschau.php', 'init'], cwd=ROOT, env=env, check=True, capture_output=True, text=True)
        self.rid = json.loads(r.stdout)
        self.server('tests/browser/hausbesuche-vorschau.php', env)
        self.db = f'{self.tmp}/kontaktliste.sqlite'

    def module(self):
        daten = f'{self.tmp}/module'
        env = dict(os.environ, VORSCHAU_DATEN=daten, OMP_THREAD_LIMIT='1', PHP_CLI_SERVER_WORKERS='3')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], env=env, check=True, **LEISE)
        self.spool = pathlib.Path(daten, 'kontaktliste/spool/dokumente')
        self.spool.mkdir(0o700, parents=True)
        self.server('scripts/modul-vorschau/router.php', env)
        self.db = f'{daten}/kontaktliste/kontaktliste.sqlite'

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

    def wert(self, sql):
        with contextlib.closing(sqlite3.connect(self.db)) as db:
            return db.execute(sql).fetchone()

    def vorschlag(self, pg, **liste):
        """Was sonst das Modul mit patientKarte(['liste' => …]) an die Karte schreibt."""
        pg.evaluate('v => ' + KARTE + ".setAttribute('data-pk-liste', JSON.stringify(v))", liste)

    @staticmethod
    def langsam(pg):
        return lambda route: (pg.wait_for_timeout(250), route.continue_())

    def stand(self):
        return json.loads((self.spool / 'kontaktliste.json').read_text())['vorgaenge']

    def test_karte_im_modul(self):
        self.module()
        tag = datetime.date.today() + datetime.timedelta(days=20)
        for breite in (1400, 390):
            with self.subTest(breite=breite):
                if os.path.exists(self.db):
                    os.unlink(self.db)
                pg = self.seite('/dokumente/?id=1', breite)
                teil, neu, auf = pg.locator('.pk-kl-neu, .pk-kl-auf').first, pg.locator('.pk-kl-neu'), pg.locator('.pk-kl-auf')
                teil.wait_for(state='attached')
                auf.wait_for()
                self.assertEqual(pg.locator('.pk-raster :is(.pk-kl-neu, .pk-kl-auf):visible').count(), 1)       # eine Kachel; zwei nur mit Vorschlag und schon Offenem
                pg.evaluate("window.phListen = []; document.addEventListener('ph-liste', e => window.phListen.push(e.detail))")
                # Dringend: erst nach der Rückfrage
                self.vorschlag(pg, text='Blutbild kontrollieren', woher='Brief der Kardiologie', dringend=True)
                neu.click()
                pg.get_by_text('Dringend. Trotzdem erst beim nächsten Kontakt?').wait_for()
                self.assertFalse(os.path.exists(self.db) and self.wert("SELECT COUNT(*) FROM punkte WHERE stand = 'offen'")[0])
                self.vorschlag(pg, text='Blutbild kontrollieren', woher='Brief der Kardiologie')
                pg.reload(wait_until='networkidle')
                pg.evaluate("window.phListen = []; document.addEventListener('ph-liste', e => window.phListen.push(e.detail))")
                # Ein Klick mit Vorgang; danach steht dort, dass er auf der Liste ist
                self.vorschlag(pg, text='Blutbild kontrollieren', woher='Brief der Kardiologie')
                neu.click()
                pg.locator('.pk-kl-auf[title^="Auf der Liste"]').wait_for()
                self.assertEqual(self.wert("SELECT text, modul, kennung, woher FROM punkte WHERE stand = 'offen'"),
                                 ('Blutbild kontrollieren', 'dokumente', '1', 'Brief der Kardiologie'))
                self.assertEqual(pg.locator('.pk-raster :is(.pk-kl-neu, .pk-kl-auf):visible').count(), 1)
                self.assertEqual(pg.locator('.pk-kl-zahl').inner_text(), '1')
                self.assertEqual(pg.evaluate('window.phListen.at(-1)'), {'vorgang': '1', 'offen': 1, 'stand': 'offen'})
                self.assertEqual(self.stand()['1']['stand'], 'offen')
                # Zurückgenommen über die Leiste
                pg.locator('.zieh-meldung').get_by_role('button', name='Rückgängig').click()
                neu.wait_for()
                self.assertEqual((self.stand(), pg.evaluate('window.phListen.at(-1).stand')), ({}, ''))
                # Mehrere „zu tun“: einzeln wählbar und vorher änderbar
                self.vorschlag(pg, text='', auswahl=['EKG schreiben', 'Blutdruck messen', 'Anrufen'], woher='Brief')
                neu.click()
                self.breit(pg)
                self.assertEqual(pg.locator('.kl-wahl input[type=checkbox]').first.evaluate('e => getComputedStyle(e).accentColor'), 'rgb(18, 105, 93)')
                pg.locator('.kl-wahl input[type=checkbox]').nth(2).uncheck()
                pg.locator('.kl-wahl input[name=text]').nth(0).fill('EKG in Ruhe schreiben')
                pg.locator('.kl-vor button[type=submit]').click()
                pg.locator('.pk-kl-auf[title^="Auf der Liste"]').wait_for()
                self.assertEqual(self.wert("SELECT COUNT(*) FROM punkte WHERE stand = 'offen'")[0], 2)
                self.assertEqual(pg.locator('.pk-kl-zahl').inner_text(), '2')
                # Aufklappen: abhaken, Rückgängig, Eigenes mit Enter
                auf.click()
                feld = pg.locator('.pk-kl-feld')
                feld.get_by_role('checkbox', name='EKG in Ruhe schreiben').click()
                feld.locator('li.zu', has_text='EKG in Ruhe schreiben').wait_for()
                pg.locator('.pk-kl-zahl').get_by_text('1', exact=True).wait_for()      # der Haken steht sofort da, die Zahl erst nach der Antwort
                self.assertEqual(self.stand()['1']['stand'], 'offen')      # das Dokument hat noch einen offenen Punkt
                feld.get_by_role('checkbox', name='Blutdruck messen').click()
                pg.locator('.pk-kl-zahl').wait_for(state='hidden')
                self.assertEqual((self.stand()['1']['stand'], pg.evaluate('window.phListen.at(-1).stand')), ('erledigt', 'erledigt'))
                pg.locator('.zieh-meldung').get_by_role('button', name='Rückgängig').click()
                pg.locator('.pk-kl-zahl').get_by_text('1').wait_for()
                feld.locator('.kl-neu input').fill('Impfpass ansehen')
                feld.locator('.kl-neu input').press('Enter')
                feld.get_by_role('checkbox', name='Impfpass ansehen').wait_for()
                self.assertTrue(feld.locator('.kl-neu input').evaluate('e => e === document.activeElement'))           # gleich der nächste
                # Ändern mit Datum, löschen mit Rückfrage
                zeile = feld.locator('.kl-liste li', has_text='Impfpass ansehen')
                zeile.get_by_role('button', name='Ändern, Datum setzen, löschen').click()
                feld.locator('.kl-aendern input[name=text]').fill('Impfpass prüfen')
                feld.locator('.kl-aendern input[type=date]').fill(tag.isoformat())
                feld.locator('.kl-aendern').get_by_role('button', name='Speichern').click()
                feld.get_by_text(f'bis {tag:%d.%m.}').wait_for()
                feld.locator('.kl-liste li', has_text='Impfpass prüfen').get_by_role('button', name='Ändern, Datum setzen, löschen').click()
                feld.get_by_role('button', name='Von der Liste löschen').click()
                feld.get_by_role('button', name='Ja, löschen').click()
                # Gleich danach holt das Modul den Vorgang zurück: Praxisherz.liste(karte, 'liste-weg') wartet auf den laufenden Schritt
                self.assertTrue(pg.evaluate("Praxisherz.liste(" + KARTE + ", 'liste-weg')"), pg.locator(".pk-kl-feld").inner_text())
                self.assertEqual((self.wert("SELECT COUNT(*) FROM punkte WHERE stand = 'offen'")[0], self.stand()), (0, {}))
                self.assertEqual(self.wert("SELECT stand FROM punkte WHERE text = 'Impfpass prüfen'")[0], 'weg')
                self.breit(pg)

    def test_text_erst_aendern(self):
        self.module()
        pg = self.seite('/dokumente/?id=1')
        self.vorschlag(pg, text='Bericht besprechen', aendern=True, dringend=True)
        pg.locator('.pk-kl-neu').click()                                           # noch keine Rückfrage: es wird nur das Feld geöffnet
        feld = pg.locator('.kl-vor input[name=text]')
        self.assertEqual(feld.input_value(), 'Bericht besprechen')
        feld.fill('Bericht der Klinik besprechen')
        pg.locator('.kl-vor button[type=submit]').click()
        pg.get_by_text('Dringend. Trotzdem erst beim nächsten Kontakt?').wait_for()
        pg.get_by_role('button', name='Ja', exact=True).click()
        pg.locator('.pk-kl-auf[title^="Auf der Liste"]').wait_for()
        self.assertEqual(self.wert('SELECT text FROM punkte')[0], 'Bericht der Klinik besprechen')

    def test_getipptes_bleibt(self):
        """Jeder Schritt zeichnet die Liste neu; was schon getippt ist, der Cursor und die Reihenfolge bleiben dabei stehen."""
        self.module()
        pg = self.seite('/dokumente/?id=1')
        self.vorschlag(pg, text='', auswahl=['EKG schreiben', 'Blutdruck messen'], woher='Brief')
        pg.locator('.pk-kl-neu').click()
        feld = pg.locator('.pk-kl-feld')
        vor = feld.locator('.kl-vor input[name=text]')
        # Vorschlag geändert, einer abgewählt, dann erst noch etwas anderes hinzugefügt und abgehakt
        vor.nth(0).fill('EKG in Ruhe schreiben')
        feld.locator('.kl-vor input[type=checkbox]').nth(1).uncheck()
        feld.locator('.kl-neu input').fill('Impfpass')
        feld.locator('.kl-neu input').press('Enter')
        feld.get_by_role('checkbox', name='Impfpass').click()
        feld.locator('li.zu', has_text='Impfpass').wait_for()
        self.assertEqual((vor.nth(0).input_value(), feld.locator('.kl-vor input[type=checkbox]').nth(1).is_checked()), ('EKG in Ruhe schreiben', False))
        feld.locator('.kl-vor button[type=submit]').click()
        pg.locator('.pk-kl-auf[title^="Auf der Liste"]').wait_for()
        pg.locator('.pk-kl-auf').click()
        self.assertEqual(self.wert("SELECT group_concat(text) FROM punkte WHERE stand = 'offen'")[0], 'EKG in Ruhe schreiben')
        # Punkt gerade beim Ändern, daneben ein neuer: Text und Datum des ersten bleiben im Feld
        aendern = feld.locator('.kl-aendern')
        feld.get_by_role('button', name='Ändern, Datum setzen, löschen').click()
        aendern.locator('input[name=text]').fill('EKG mit Belastung')
        feld.locator('.kl-neu input').fill('Gewicht')
        feld.get_by_role('button', name='Hinzufügen').click()
        feld.get_by_role('checkbox', name='Gewicht').wait_for()
        self.assertEqual(aendern.locator('input[name=text]').input_value(), 'EKG mit Belastung')
        # Datum in der Vergangenheit: Die Meldung steht im Formular, nichts Getipptes geht verloren, und die Leiste des vorigen Schritts ist weg
        aendern.locator('input[type=date]').fill('2020-01-01')
        aendern.get_by_role('button', name='Speichern').click()
        fehler = aendern.locator('p.error')
        fehler.get_by_text('Vergangenheit').wait_for()
        self.assertEqual([aendern.locator(f'input[name={n}]').input_value() for n in ('text', 'faellig')], ['EKG mit Belastung', '2020-01-01'])
        self.assertFalse(pg.locator('.zieh-meldung').is_visible())
        self.assertEqual(feld.locator('p.error').count(), 1)
        # Inzwischen hat jemand anderes ein Datum gesetzt: Hier geht nur der geänderte Text hinaus
        tag = (datetime.date.today() + datetime.timedelta(days=9)).isoformat()
        aendern.locator('input[type=date]').fill('')
        with contextlib.closing(sqlite3.connect(self.db)) as db, db:
            db.execute("UPDATE punkte SET faellig = ? WHERE text = 'EKG in Ruhe schreiben'", (tag,))
        aendern.get_by_role('button', name='Speichern').click()
        aendern.wait_for(state='detached')
        self.assertEqual(self.wert("SELECT faellig FROM punkte WHERE text = 'EKG mit Belastung'")[0], tag)
        # Dasselbe geändert: einmal nachfragen, der zweite Klick ersetzt es
        feld.locator('li', has_text='EKG mit Belastung').get_by_role('button', name='Ändern, Datum setzen, löschen').click()
        aendern.locator('input[name=text]').fill('EKG hier')
        with contextlib.closing(sqlite3.connect(self.db)) as db, db:
            db.execute("UPDATE punkte SET text = 'EKG dort' WHERE text = 'EKG mit Belastung'")
        aendern.get_by_role('button', name='Speichern').click()
        fehler.get_by_text('Jemand hat diesen Punkt inzwischen geändert').wait_for()
        self.assertEqual(aendern.locator('input[name=text]').input_value(), 'EKG hier')
        pg.wait_for_load_state('networkidle')
        aendern.get_by_role('button', name='Speichern').click()
        aendern.wait_for(state='detached')
        self.assertEqual(self.wert("SELECT COUNT(*) FROM punkte WHERE text = 'EKG hier'")[0], 1)

    def test_schnell_abhaken(self):
        """Mehrere kurz nacheinander: Jeder Haken steht sofort da, kein Klick geht verloren, nichts rückt unter dem Finger nach."""
        self.basis()
        for breite in (1400, 390):
            with self.subTest(breite=breite):
                pg = self.seite(UEBERSICHT + str(self.rid['erika']), breite)
                liste = pg.locator('[data-ph-liste]')
                haken = liste.get_by_role('checkbox')
                texte = haken.all_inner_texts()
                if breite == 1400:
                    pg.route('**/patienten/karte', self.langsam(pg))
                    for n in range(3):
                        haken.nth(n).click()
                        self.assertEqual(haken.nth(n).get_attribute('aria-checked'), 'true')
                        self.assertEqual(haken.all_inner_texts(), texte)
                    self.assertTrue(haken.nth(2).evaluate('e => e === document.activeElement'))
                    pg.wait_for_timeout(1500)
                    self.assertEqual(haken.all_inner_texts(), texte)
                    self.assertEqual(self.wert("SELECT COUNT(*) FROM punkte WHERE stand = 'erledigt'")[0], 3)
                # Fehler an einer Zeile: Die Meldung steht dort und der Haken ist wieder weg
                pg.unroute('**/patienten/karte')
                pg.route('**/patienten/karte', lambda r: r.abort() if 'liste-erledigt' in (r.request.post_data or '') else r.continue_())
                offen = liste.locator('li:not(.zu)').first
                offen.get_by_role('checkbox').click()
                offen.locator('p.error').wait_for()
                self.assertEqual(offen.get_by_role('checkbox').get_attribute('aria-checked'), 'false')
                self.breit(pg)

    def test_uebersicht_hausbesuch_ueberfaellig(self):
        self.basis()
        for breite in (1400, 390):
            with self.subTest(breite=breite):
                pg = self.seite(UEBERSICHT + str(self.rid['erika']), breite)
                self.assertEqual(pg.locator('.pk-kl-neu, .pk-kl-auf').count(), 0)              # hier steht die Liste selbst, nicht noch einmal an der Karte
                liste = pg.locator('[data-ph-liste]')
                self.assertEqual(liste.get_by_role('checkbox').count(), 4 if breite == 1400 else 5)
                self.assertGreaterEqual(liste.get_by_role('checkbox').first.bounding_box()['height'], 40 if breite == 390 else 24)
                if breite == 1400:                                                   # fällige Erinnerung wird zum Punkt, am Recall ändert sich nichts
                    with contextlib.closing(sqlite3.connect(f'{self.tmp}/recall.sqlite')) as db:
                        vorher = list(db.iterdump())
                    liste.get_by_role('button', name='Dazunehmen').click()
                    liste.get_by_role('checkbox', name='Gesundheitsuntersuchung').wait_for()
                    with contextlib.closing(sqlite3.connect(f'{self.tmp}/recall.sqlite')) as db:
                        self.assertEqual(list(db.iterdump()), vorher)
                    self.assertEqual(liste.get_by_role('button', name='Dazunehmen').count(), 0)
        # Hausbesuch: Die Liste steht immer gleich unter „Besuch erledigt“, auch ohne Punkte
        pg.goto(self.url + '/verwaltung/hausbesuche', wait_until='networkidle')
        pg.locator('.vg-zeile-kopf', has_text='Ina').click()
        leer = pg.locator('.hb-rechts [data-ph-liste] .kl-neu input')
        self.assertEqual(pg.locator('.hb-rechts [data-ph-liste]').get_by_role('checkbox').count(), 0)
        self.assertLess(pg.get_by_role('button', name='Besuch erledigt').bounding_box()['y'], leer.bounding_box()['y'])
        self.assertLess(leer.bounding_box()['y'], pg.locator('#hb-wann').bounding_box()['y'])
        # Punkte dort abhaken, „Besuch erledigt“ lässt den Rest stehen und nennt ihn
        pg.goto(self.url + '/verwaltung/hausbesuche', wait_until='networkidle')
        pg.locator('.vg-zeile-kopf', has_text='Musterfrau').click()
        liste = pg.locator('.hb-rechts [data-ph-liste]')
        liste.get_by_role('checkbox', name='Rezept Metoprolol erneuern').click()
        liste.locator('li.zu').wait_for()
        self.breit(pg)
        knopf = pg.get_by_role('button', name='Besuch erledigt')
        self.assertLess(knopf.bounding_box()['y'], liste.bounding_box()['y'])          # die Hauptaktion bleibt oben
        self.assertLess(liste.bounding_box()['y'], pg.locator('#hb-wann').bounding_box()['y'])    # die Liste gleich darunter
        knopf.click()
        pg.get_by_text('4 Punkte bleiben auf der Liste für den nächsten Kontakt.').wait_for()
        pg.goto(self.url + '/verwaltung/hausbesuche/druck', wait_until='networkidle')
        self.assertEqual(pg.locator('.abhaken li', has_text='Impfpass ansehen').count(), 1)
        # Startseite nur die Zahl; dort weiter warten und erledigen, beides mit Rückgängig
        pg.goto(self.url + '/', wait_until='networkidle')
        pg.get_by_role('link', name='2 Punkte überfällig').click()
        pg.get_by_role('button', name='Weiter warten').first.click()
        pg.wait_for_load_state('networkidle')
        self.assertEqual(pg.get_by_role('button', name='Weiter warten').count(), 1)
        pg.get_by_role('button', name='Rückgängig').click()
        pg.wait_for_load_state('networkidle')
        self.assertEqual(pg.get_by_role('button', name='Weiter warten').count(), 2)
        pg.get_by_role('button', name='Erledigt').first.click()
        pg.wait_for_load_state('networkidle')
        self.assertEqual(self.wert("SELECT COUNT(*) FROM punkte WHERE stand = 'erledigt'")[0], 2)
        self.breit(pg)


if __name__ == '__main__':
    unittest.main()
