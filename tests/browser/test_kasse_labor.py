"""Zusatzwerte zur Blutabnahme im echten Browser: Paket ändern mit Wertesuche und Preis vom Server, Rückfrage bei ungespeicherten Änderungen, Schalter,
Reihenfolge, Kopieren, Löschen, Gebühren, Texte, Vorschau mit Summe, kein seitliches Rollen am Handy. Aufruf: python3 -B -m unittest -v tests/browser/test_kasse_labor.py"""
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
    from playwright.sync_api import expect, sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class KasseLabor(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.mkdtemp(prefix='ph-labor-')
        self.addCleanup(shutil.rmtree, self.tmp, True)
        env = dict(os.environ, VORSCHAU_DATEN=self.tmp)
        subprocess.run(['php', 'scripts/kasse-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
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
        except Exception as e:  # noqa: BLE001 - kein Browser installiert
            raise unittest.SkipTest(f'Kein Browser: {e}') from None
        self.addCleanup(self.browser.close)

        self.seite = self.browser.new_page(viewport={'width': 1440, 'height': 900})
        self.fehler = []
        self.seite.on('pageerror', lambda f: self.fehler.append(str(f)))
        self.seite.on('console', lambda m: self.fehler.append(m.text) if m.type == 'error' and 'Failed to load resource' not in m.text else None)
        self.addCleanup(lambda: self.assertEqual(self.fehler, []))

    def zeile(self, name):
        s = self.seite
        return s.locator('.lp-zeile', has=s.locator('strong', has_text=re.compile('^' + re.escape(name) + '$')))

    def test_pakete(self):
        s = self.seite
        s.goto(self.url + 'zusatzwerte')
        expect(s.locator('.lp-zeile')).to_have_count(27)
        preis, suche, name = s.locator('output'), s.locator('#lp-suche'), s.locator('input[name=name]')
        self.zeile('Sport').locator('.lp-wahl').click()
        expect(preis).to_have_text('19,43\u00a0€')
        # Wert über den Namen suchen: gerechnet wird sofort
        suche.fill('blutzucker')
        expect(s.locator('.lp-treffer li').first).to_contain_text('3560')
        suche.press('Enter')
        expect(preis).to_have_text('22,11\u00a0€')                     # + 40 Punkte × 1,15
        # Ein Wert außerhalb des Basislabors stellt auf „Rechnung vom Labor“ um
        suche.fill('4138')
        suche.press('Enter')
        expect(s.locator('select[name=rechnung]')).to_have_value('labor')
        expect(s.locator('.lp-form')).to_contain_text('gehört nicht zum Basislabor')
        expect(s.locator('.lp-rechts .lp-preis')).to_have_text('ca. 54,28\u00a0€')
        expect(s.locator('.lp-rechts')).to_contain_text('Richtwert ohne Gewähr.')
        # Wieder entfernt: zurück auf die Praxis; eine von Hand gewählte Rechnung „Labor“ bleibt
        s.get_by_role('button', name='Vitamin D entfernen').click()
        expect(s.locator('select[name=rechnung]')).to_have_value('praxis')
        expect(s.locator('.lp-form')).to_contain_text('Die Rechnung kommt wieder von der Praxis.')
        s.locator('select[name=rechnung]').select_option('labor')
        suche.fill('4138')
        suche.press('Enter')
        s.get_by_role('button', name='Vitamin D entfernen').click()
        expect(s.locator('select[name=rechnung]')).to_have_value('labor')
        # Wechsel ohne Speichern fragt nach
        self.zeile('Eisen').locator('.lp-wahl').click()
        s.get_by_role('button', name='Verwerfen').click()
        expect(name).to_have_value('Eisen')
        self.zeile('Sport').locator('.lp-wahl').click()
        expect(preis).to_have_text('19,43\u00a0€')
        # Speichern; Text aus dem Formular nie als HTML
        name.fill('Sport <b>')
        expect(s.locator('.lp-rechts strong')).to_have_text('Sport <b>')
        s.locator('.lp-form button[type=submit]').click()
        expect(s.locator('main')).to_contain_text('gespeichert')
        expect(self.zeile('Sport <b>')).to_have_class(re.compile('aktiv'))
        s.get_by_role('button', name='Auf Vorschlag zurücksetzen').click()
        s.get_by_role('button', name='Ja', exact=False).first.click()
        expect(name).to_have_value('Sport')
        # Faktor über 1,15 verlangt eine Begründung
        s.locator('input[name=faktor]').fill('1,3')
        s.locator('input[name=faktor]').blur()
        expect(s.locator('input[name=begruendung]')).to_be_visible()
        s.locator('input[name=faktor]').fill('1,15')
        s.locator('input[name=faktor]').blur()
        expect(s.locator('input[name=begruendung]')).to_have_count(0)
        # Kopieren und löschen
        s.get_by_role('button', name='Kopieren').click()
        expect(name).to_have_value('Sport (Kopie)')
        expect(self.zeile('Sport (Kopie)').locator('.schalter')).to_have_attribute('aria-checked', 'false')
        s.get_by_role('button', name='Paket löschen').click()
        s.get_by_role('button', name='Ja', exact=False).first.click()
        expect(s.locator('.lp-zeile')).to_have_count(27)

    def test_liste_und_gebuehren(self):
        s = self.seite
        s.goto(self.url + 'zusatzwerte')
        self.zeile('Omega-3-Index').locator('.schalter').click()
        expect(s.locator('main')).to_contain_text('zuerst einen Preis')
        expect(self.zeile('Omega-3-Index').locator('.schalter')).to_have_attribute('aria-checked', 'false')
        self.zeile('Knochen').locator('.schalter').click()
        expect(self.zeile('Knochen').locator('.schalter')).to_have_attribute('aria-checked', 'true')
        # Reihenfolge mit der Tastatur, bleibt nach dem Laden
        self.zeile('Blutbild').locator('.lp-wahl').focus()
        with s.expect_response('**/settings-api.php'):
            s.keyboard.press('Alt+ArrowUp')
        s.reload()
        expect(s.locator('.lp-zeile strong').first).to_have_text('Blutbild')
        # Neues Paket
        s.get_by_role('button', name='Neues Paket').click()
        s.locator('input[name=name]').fill('Eigenes Paket')
        s.locator('input[name=satz]').fill('Ein Beispiel.')
        s.locator('#lp-suche').fill('kreatinin')
        s.locator('.lp-treffer li').first.click()
        s.get_by_role('button', name='Anlegen').click()
        expect(self.zeile('Eigenes Paket')).to_have_count(1)
        # Blutabnahme für gesetzlich Versicherte mit Faktor 1
        zeile = s.locator('.lp-gebuehren tbody tr').nth(1)
        zeile.locator('select').nth(1).select_option('f')
        zeile.locator('input').nth(1).fill('1,0')
        s.locator('#gebuehren button[type=submit]').click()
        expect(s.locator('.lp-gebuehren tbody tr').nth(1)).to_contain_text('2,33')

    def test_zwei_plaetze_und_doppelklick(self):
        s = self.seite
        b = self.browser.new_page(viewport={'width': 1366, 'height': 768})
        for p in (s, b):
            p.goto(self.url + 'zusatzwerte')
            p.locator('[data-id=eisen] .lp-wahl').click()
            expect(p.locator('input[name=name]')).to_have_value('Eisen')
        s.locator('input[name=satz]').fill('Satz von Platz A')
        s.locator('.lp-form button[type=submit]').click()
        expect(s.locator('main')).to_contain_text('Paket gespeichert')
        b.locator('input[name=hinweis]').fill('Hinweis von Platz B')
        b.locator('.lp-form button[type=submit]').click()
        expect(b.locator('main')).to_contain_text('an einem anderen Platz')
        expect(b.locator('input[name=hinweis]')).to_have_value('Hinweis von Platz B')
        b.close()
        s.reload()
        expect(s.locator('[data-id=eisen]')).to_have_count(1)
        s.locator('[data-id=eisen] .lp-wahl').click()
        expect(s.locator('input[name=satz]')).to_have_value('Satz von Platz A')
        # Doppelklick legt nur ein Paket an
        s.get_by_role('button', name='Kopieren').dblclick()
        expect(s.locator('input[name=name]')).to_have_value('Eisen (Kopie)')
        s.get_by_role('button', name='Neues Paket').click()
        s.locator('input[name=name]').fill('Doppelt')
        s.locator('input[name=satz]').fill('Ein Beispiel.')
        s.locator('#lp-suche').fill('kreatinin')
        s.locator('.lp-treffer li').first.click()
        s.get_by_role('button', name='Anlegen').dblclick()
        expect(self.zeile('Doppelt')).to_have_count(1)
        s.wait_for_load_state('networkidle')
        s.reload()
        expect(s.locator('.lp-zeile')).to_have_count(29)

    def test_formular_im_bild_und_gebuehren_offen(self):
        s = self.seite
        s.set_viewport_size({'width': 1366, 'height': 768})
        s.goto(self.url + 'zusatzwerte')
        for name in ('PSA', 'Omega-3-Index'):
            self.zeile(name).locator('.lp-wahl').click()
            expect(s.locator('input[name=name]')).to_have_value(name)
            expect(s.locator('input[name=name]')).to_be_in_viewport(ratio=1)
            expect(self.zeile(name)).to_be_in_viewport()
        # Ungespeicherte Gebühren: der Browser fragt vor dem Verlassen
        fragen = []
        s.on('dialog', lambda d: (fragen.append(d.type), d.accept()))
        s.locator('.lp-gebuehren tbody tr').nth(2).locator('input').first.fill('1,1')
        s.goto(self.url + 'zusatzwerte?ansicht=vorschau')
        self.assertEqual(fragen, ['beforeunload'])

    def test_texte_und_vorschau(self):
        s = self.seite
        s.goto(self.url + 'zusatzwerte?ansicht=texte')
        s.locator('[name=frage]').fill('Noch weitere Werte?')
        expect(s.locator('.lp-handy h3')).to_have_text('Noch weitere Werte?')
        s.locator('.lp-form button[type=submit]').click()
        expect(s.locator('main')).to_contain_text('gespeichert')
        s.goto(self.url + 'zusatzwerte?ansicht=vorschau')
        s.locator('select[name=anlass]').select_option(label='alle Pakete zeigen')
        expect(s.locator('.lp-handy h3')).to_have_text('Noch weitere Werte?')

        def karte(n):
            return s.locator('button.lp-karte', has=s.locator('strong', has_text=re.compile(f'^{n}$')))
        for n in ('GU plus', 'Eisen', 'Vitamin D'):
            karte(n).click()
            expect(karte(n)).to_have_attribute('aria-pressed', 'true')
        summe = s.locator('.lp-summe')
        expect(summe).to_contain_text('40,88')                          # 31,50 + 13,40 − 4,02, ohne Vitamin D
        expect(s.locator('.lp-vorab')).to_have_count(0)                 # gesetzlich ab Werk: nichts dazu
        s.get_by_text('Privat', exact=True).click()
        expect(summe).to_contain_text('55,80')                          # + 10,72 + 4,20
        # Der Patient liest es vor den Paketen wie im Fragebogen, rechts stehen die Ziffern wie im Vertrag
        expect(s.locator('.lp-mitte .lp-vorab')).to_contain_text('einmal 14,92 € für Beratung und Blutabnahme dazu')
        expect(s.locator('.lp-rechts')).to_contain_text('Beratung (GOÄ 1)')
        expect(karte('GU plus')).to_contain_text('Enthält: GPT, GGT, Kreatinin')
        expect(karte('PSA')).to_have_count(0)
        s.get_by_text('männlich', exact=True).click()
        s.locator('input[name=alter]').fill('45')
        expect(karte('PSA')).to_have_count(1)
        # Ungültiges Alter: Hinweis statt der Pakete von vorher
        s.locator('input[name=alter]').fill('150')
        expect(s.locator('.lp-mitte')).to_have_text('Das Alter liegt zwischen 0 und 120 Jahren.')
        expect(summe).to_have_count(0)
        s.locator('input[name=alter]').fill('45')
        expect(karte('PSA')).to_have_count(1)
        s.get_by_role('button', name='Nein, danke').click()
        expect(s.get_by_role('button', name='Nein, danke')).to_have_attribute('aria-pressed', 'true')
        expect(s.locator('.lp-mitte button.lp-karte').first).to_have_text('Nein, danke')
        expect(summe).to_have_count(0)
        expect(s.locator('.lp-rechts')).to_contain_text('Keine zusätzlichen Werte')

    def anlass(self, name):
        return self.seite.locator('.lp-anlass', has=self.seite.locator('h3', has_text=re.compile('^' + re.escape(name) + '$')))

    def test_wer_sieht_was(self):
        s = self.seite
        s.set_viewport_size({'width': 1440, 'height': 1400})
        s.goto(self.url + 'zusatzwerte?ansicht=anlaesse')
        expect(s.locator('.lp-anlass[data-anlass]')).to_have_count(7)
        gu, sport, arzt = self.anlass('Gesundheitsuntersuchung'), self.anlass('Sport'), self.anlass('Vom Arzt angeordnet')
        expect(arzt).to_contain_text('nur „Anderer Wert“')
        # Ohne Maus: „+ Paket“, danach entfernen und „Rückgängig“
        sport.locator('.lp-mehr > summary').press('Enter')
        sport.get_by_role('button', name='Blutbild', exact=True).press('Enter')
        expect(sport.locator('li.lp-paket', has_text='Blutbild')).to_have_count(1)
        sport.get_by_role('button', name='Blutbild entfernen').click()
        expect(sport.locator('li.lp-paket', has_text='Blutbild')).to_have_count(0)
        s.get_by_role('button', name='Rückgängig').click()
        expect(sport.locator('li.lp-paket', has_text='Blutbild')).to_have_count(1)
        sport.locator('.lp-mehr > summary').click()                    # Liste bleibt nach dem Hinzufügen offen, jetzt zu
        # Ziehen: von Karte zu Karte verschieben, aus „In keinem Anlass“ hinzufügen
        ziel = arzt.bounding_box()
        for von, name in ((gu, 'PSA'), (s.locator('.lp-rest'), 'Check unter 35')):
            k = von.locator('li.lp-paket', has_text=name).locator('span').bounding_box()
            s.mouse.move(k['x'] + 5, k['y'] + 5)
            s.mouse.down()
            s.mouse.move(ziel['x'] + 60, ziel['y'] + 60, steps=8)
            s.mouse.up()
            expect(arzt.locator('li.lp-paket', has_text=name)).to_have_count(1)
            expect(von.locator('li.lp-paket', has_text=name)).to_have_count(0)
        # Eigener Anlass: anlegen, umbenennen, nach vorn, ausschalten, löschen
        s.get_by_role('button', name='Eigener Anlass').click()
        s.locator('.lp-anlass-form input[name=name]').fill('Vor der Operation')
        s.get_by_role('button', name='Anlegen').click()
        neu = self.anlass('Vor der Operation')
        expect(neu).to_have_count(1)
        neu.get_by_role('button', name='Vor der Operation bearbeiten').click()
        neu.get_by_role('button', name='Weiter vorn zeigen').press('Enter')                          # Tastatur: Eine Meldung, die gerade verschwindet, verschiebt nichts
        expect(s.locator('.lp-anlass').nth(6)).to_contain_text('Vor der Operation')
        neu.get_by_role('switch').click()
        expect(neu.get_by_role('switch')).to_have_attribute('aria-checked', 'false')
        neu.get_by_role('button', name='Anlass löschen').click()
        neu.get_by_role('button', name='Ja', exact=False).first.click()
        expect(neu).to_have_count(0)
        # Vorschau: beim Arzt jetzt zwei Pakete, die übrigen erst auf Wunsch
        s.goto(self.url + 'zusatzwerte?ansicht=vorschau')
        s.locator('select[name=anlass]').select_option(label='Sport')
        expect(s.locator('.lp-handy .lp-karte[data-id]')).to_have_count(4)
        s.get_by_role('button', name='Weitere Pakete ansehen').click()
        expect(s.locator('.lp-handy .lp-karte[data-id]').nth(6)).to_be_visible()
        # Alles zurück auf den Vorschlag
        s.goto(self.url + 'zusatzwerte?ansicht=anlaesse')
        s.get_by_role('button', name='Alles auf Vorschlag zurücksetzen').click()
        s.get_by_role('button', name='Ja', exact=False).first.click()
        expect(arzt.locator('li.lp-paket')).to_have_count(0)
        expect(gu.locator('li.lp-paket', has_text='PSA')).to_have_count(1)
        # Anderer Arbeitsplatz war schneller: nichts wird überschrieben
        zweite = self.browser.new_page()
        zweite.goto(self.url + 'zusatzwerte?ansicht=anlaesse')
        gu.get_by_role('button', name='PSA entfernen').click()
        expect(gu.locator('li.lp-paket', has_text='PSA')).to_have_count(0)
        zweite.get_by_role('button', name='Blutbild entfernen').first.click()
        expect(zweite.get_by_text('anderen Platz')).to_be_visible()

    def test_handy(self):
        s = self.seite
        s.set_viewport_size({'width': 390, 'height': 844})
        for ansicht in ('', '?ansicht=anlaesse', '?ansicht=texte', '?ansicht=vorschau'):
            s.goto(self.url + 'zusatzwerte' + ansicht)
            expect(s.locator('#lp > *').first).to_be_visible()
            self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth'), 390, ansicht)
        s.goto(self.url + 'zusatzwerte')
        expect(s.locator('.lp-form')).to_be_hidden()
        self.zeile('PSA').locator('.lp-wahl').click()
        expect(s.locator('.lp-form')).to_be_visible()
        expect(s.locator('.lp-links')).to_be_hidden()
        self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth'), 390)
        s.get_by_role('button', name='Alle Pakete').click()
        expect(self.zeile('PSA')).to_be_visible()
        # Nach dem Löschen steht die Meldung über der Liste
        self.zeile('PSA').locator('.lp-wahl').click()
        s.get_by_role('button', name='Paket löschen').click()
        s.get_by_role('button', name='Ja', exact=False).first.click()
        expect(s.locator('.lp-links').get_by_text('Paket gelöscht.')).to_be_in_viewport()


if __name__ == '__main__':
    unittest.main()
