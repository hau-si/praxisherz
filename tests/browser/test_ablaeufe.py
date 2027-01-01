"""Die wichtigsten Abläufe im echten Browser (Chromium über Playwright) gegen die Vorschau mit erfundenen Daten:
Kassieren (bar; die vier Knöpfe der Rechnung), Anliegen im Telefon erledigen, Fragebogen schicken, Zusammenfassung am Dokument ändern. Ohne Playwright oder Browser übersprungen.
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
    from playwright.sync_api import Error, sync_playwright
except ImportError:  # pragma: no cover
    Error = sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)


def freier_port():
    """Nie eine Nummer, in der die Patientennummer oder ein Geburtsjahr der Beispiele steckt: Die Tests suchen danach in Adressen (Port 47113 am 25.12.2026)."""
    while True:
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0))
            port = s.getsockname()[1]
        if not any(x in str(port) for x in ('4711', '1970', '1971')):
            return port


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
        # „versand“ = Kasse mit Praxisdrucker, Post und E-Mail (alles Testmodus)
        for name, ordner in (('kasse', 'kasse-vorschau'), ('versand', 'kasse-vorschau'), ('module', 'modul-vorschau')):
            env = dict(os.environ, VORSCHAU_DATEN=f'{cls.tmp}/{name}')
            env.pop('VORSCHAU_VERSAND', None)
            if name == 'versand':
                env['VORSCHAU_VERSAND'] = '1'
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
        f.locator('.invoice-cash').click()
        # Barzahlung behält die Rückfrage mit Patient und Betrag
        f.get_by_text('Ja, bar erhalten').click()
        f.get_by_text('Bezahlt ·').first.wait_for()
        self.assertIn('bar', f.locator('body').inner_text())
        f.get_by_text('Vorgang abschließen').first.click()
        self.warte_reiter(pg, 'Offen', 1)
        self.assertIn('Bezahlt 4', ' '.join(pg.locator('#ablage').inner_text().split()))
        self.assertEqual(self.fehler, [])

    def aktionen(self, pg):
        """Aufzeichnen, was die Kassenansicht an den Server schickt: Liste (Aktion, Angaben). Der Brief geht nie ins Netz."""
        gesendet = []

        def weiter(route):
            d = route.request.post_data_json or {}
            gesendet.append((d.get('action'), d))
            if d.get('action') == 'invoice_letter':
                time.sleep(0.3)
                route.fulfill(status=200, content_type='application/json', body='{"message": "Testbrief übergeben.", "status": "sent"}')
            else:
                route.continue_()
        pg.route('**/kasse/api.php', weiter)
        return gesendet

    def test_kasse_rechnung_vier_knoepfe(self):
        pg = self.seite('versand', '/kasse/', 1440)
        self.warte_reiter(pg, 'Offen', 2)
        gesendet = self.aktionen(pg)
        zahl = lambda name: sum(1 for a, _ in gesendet if a == name)  # noqa: E731
        f = pg.frame_locator('iframe')
        for k in ('.invoice-pay', '.invoice-cash', '.invoice-later', '.invoice-print', '.invoice-send'):   # alle ohne Aufklappen zu sehen
            self.assertTrue(f.locator(k).is_visible(), k)
        self.assertRegex(f.locator('.invoice-pay').inner_text(), r'\d+,\d\d\s€ mit Karte')
        self.assertEqual(f.locator('.invoice button.primary').count(), 1)

        # Rechnung drucken: Doppelklick druckt einmal, danach kein zweiter Ausdruck ohne Rückfrage
        f.locator('.invoice-print').dblclick()
        f.locator('.invoice-print', has_text='Noch einmal drucken').wait_for()
        self.assertEqual(zahl('rechnung_vorab'), 1)
        self.assertIn('Gedruckt um', f.locator('.invoice-danach').inner_text())
        f.locator('.invoice-print').click()
        f.get_by_text('Ja, noch einmal drucken').wait_for()
        f.locator('.ks-frage').get_by_role('button', name='Abbrechen').click()
        self.assertEqual(zahl('rechnung_vorab'), 1)

        # Verschicken ohne gemerkten Weg: einmal fragen; Abbrechen schickt nichts
        f.locator('.invoice-send').click()
        f.get_by_role('button', name='Per Post').wait_for()
        f.locator('.ks-frage').get_by_role('button', name='Abbrechen').click()
        self.assertEqual(zahl('invoice_letter') + zahl('invoice_email'), 0)
        f.locator('.invoice-send').click()
        f.get_by_role('button', name='Per Post').click()
        fertig = pg.locator('.ks-rueck.fertig', has_text='Testbrief übergeben.')   # Ergebnis steht in der Startseite, dort wartet der Auftrag
        fertig.wait_for()
        self.assertEqual(zahl('invoice_letter'), 1)
        self.assertTrue(next(d for a, d in gesendet if a == 'invoice_letter')['merken'])
        # Weg bekannt: ein Klick genügt, auch ein Doppelklick schickt nur einmal
        f.locator('.invoice-send', has_text='Verschicken (Post)').dblclick()
        pg.get_by_role('button', name='Rückgängig').wait_for()
        pg.wait_for_timeout(6000)
        self.assertEqual(zahl('invoice_letter'), 1)   # wartet die Zeit für „Rückgängig“ (Vorgabe 10 s), nichts sonst ist gesperrt
        self.assertTrue(f.locator('.invoice-pay').is_enabled())
        fertig.wait_for()
        pg.wait_for_timeout(1000)
        self.assertEqual(zahl('invoice_letter'), 2)
        self.assertEqual(f.locator('.ks-frage').count(), 0)

        # Karte: Doppelklick bucht nur einmal
        f.locator('.invoice-pay').dblclick()
        f.locator('#mock-success').click()   # Testmodus: das Kartengerät meldet Erfolg
        f.get_by_text('Bezahlt ·').first.wait_for()
        self.assertEqual(zahl('start_invoice'), 1)
        f.get_by_text('Vorgang abschließen').first.click()
        self.warte_reiter(pg, 'Offen', 1)
        self.assertEqual(self.fehler, [])

    def test_kasse_versand_gemerkt(self):
        # Gemerkter Weg E-Mail (Versandt-Liste bleibt unberührt): ein Klick, nur die Warnung ohne schriftliche Einwilligung bleibt
        pg = self.seite('versand', '/kasse/', 1440)
        gesendet = self.aktionen(pg)
        zeile = pg.locator('.vg-zeile').last
        nr = zeile.get_attribute('data-id')
        zeile.locator('.vg-zeile-kopf').click()
        f = pg.frame_locator('iframe')
        f.locator(f'.invoice[data-id="{nr}"] .invoice-send').wait_for()      # nicht die Karte der vorher gezeigten Rechnung
        f.locator('.invoice-weg input[value=mail]').check()
        f.locator('.invoice-versand-feld input[type=email]').fill('erika@example.org')
        f.locator('.invoice-send', has_text='Verschicken (E-Mail)').click()
        f.get_by_text('Keine schriftliche Einwilligung').wait_for()
        self.assertEqual([a for a, _ in gesendet if a == 'invoice_email'], [])
        f.get_by_text('Ja, senden').click()
        f.locator('.invoice-letter-note, .invoice-mail-note, #message:not([hidden])').first.wait_for()
        mails = [d for a, d in gesendet if a == 'invoice_email']
        self.assertEqual(len(mails), 1)
        self.assertTrue(mails[0]['muendlich'] and mails[0]['merken'])
        self.assertEqual(self.fehler, [])

    def test_kasse_neuzeichnen_behaelt_eingaben(self):
        # Kommt mitten im Tippen ein neuer Stand (anderer PC, neue Rechnung), zeichnet die Kasse die Karte neu: Wahl, Adresse, Haken und Cursor bleiben
        pg = self.seite('versand', '/kasse/', 1440)
        self.warte_reiter(pg, 'Offen', '[12]')
        nr = pg.locator('.vg-zeile').last.get_attribute('data-id')
        pg.locator('.vg-zeile').last.locator('.vg-zeile-kopf').click()
        f = pg.frame_locator('iframe')
        karte = f.locator(f'.invoice[data-id="{nr}"]')
        karte.locator('.invoice-send').wait_for()
        rahmen = next(r for r in pg.frames if 'kassieren' in r.url)
        gedruckt = {'um': 0}

        def weiter(route):
            if (route.request.post_data_json or {}).get('action') != 'state':
                return route.fallback()
            try:
                antwort = route.fetch()
                stand = antwort.json()
            except Error:       # Die Seite lädt gerade neu oder schließt: Diese Antwort braucht niemand mehr
                return None
            for r in stand.get('invoices') or []:
                r['printed_at'] = gedruckt['um'] or r['printed_at']
            route.fulfill(response=antwort, json=stand)
        pg.route('**/kasse/api.php', weiter)

        def neu_zeichnen(um):
            gedruckt['um'] = um
            karte.evaluate('k => { k.dataset.alt = "1"; }')
            pg.evaluate("document.getElementById('work').contentWindow.postMessage({typ: 'ks-klingel'}, location.origin)")
            f.locator(f'.invoice[data-id="{nr}"]:not([data-alt])').wait_for()

        karte.locator('.invoice-weg input[value=mail]').check()
        merken = karte.locator('[data-feld=merken]')
        merken.uncheck()
        mail = karte.locator('.invoice-versand-feld input[type=email]')
        mail.fill('erika@ex')
        neu_zeichnen(1766500000)
        self.assertTrue(karte.locator('.invoice-weg input[value=mail]').is_checked())
        self.assertFalse(merken.is_checked())
        self.assertEqual(rahmen.evaluate('document.activeElement.dataset.feld'), 'mail')
        pg.keyboard.type('ample.org')   # weitertippen, ohne noch einmal zu klicken
        self.assertEqual(mail.input_value(), 'erika@example.org')
        # Eine offene Rückfrage wird nie weggezeichnet
        karte.locator('.invoice-cash').click()
        karte.locator('.ks-frage').wait_for()
        gedruckt['um'] = 1766500100
        pg.evaluate("document.getElementById('work').contentWindow.postMessage({typ: 'ks-klingel'}, location.origin)")
        pg.wait_for_timeout(1500)
        self.assertTrue(karte.locator('.ks-frage').is_visible())
        karte.locator('.ks-frage').get_by_role('button', name='Abbrechen').click()
        self.assertEqual(self.fehler, [])

    def test_kasse_freie_eingabe(self):
        pg = self.seite('versand', '/kasse/', 1440)
        gesendet = self.aktionen(pg)
        pg.locator('#free-entry').click()
        f = pg.frame_locator('iframe')
        f.locator('.service input').first.check()
        f.locator('#free-name').wait_for(state='attached')
        for k in ('#pay', '#pay-cash'):   # „Überweisung“ nur mit hinterlegtem Konto
            self.assertTrue(f.locator(k).is_visible(), k)
        if f.locator('#free-name').is_visible():
            f.locator('#free-name').fill('Max Mustermann')
        f.locator('#pay-cash').click()
        f.get_by_text('Ja, bar erhalten').wait_for()
        self.assertEqual([a for a, _ in gesendet if a == 'start'], [])
        f.get_by_text('Ja, bar erhalten').click()
        f.get_by_text('Bezahlt ·').first.wait_for()
        self.assertEqual(len([a for a, _ in gesendet if a == 'start']), 1)
        self.assertEqual(self.fehler, [])

    def test_kasse_einstellungen(self):
        # Bereiche wie in allen Modulen: Symbol je Bereich, Punkt nur gelb oder rot, Meldung am Speichern-Knopf
        pg = self.seite('kasse', '/kasse/einstellungen#s-ablauf', 1280)
        leiste = pg.locator('.einst-nav')
        leiste.wait_for()
        self.assertEqual(leiste.locator('button').count(), leiste.locator('button svg.ico').count())
        bereich = pg.locator('#s-ablauf')
        self.assertTrue(bereich.is_visible())
        bereich.locator('button[type=submit]').click()
        bereich.locator('#message', has_text='gespeichert').wait_for()
        self.assertEqual(self.fehler, [])

    def stand(self, pg, **werte):
        """Stand der Kassenansicht für diesen Test abändern (z. B. Terminal belegt); die übrigen Aktionen gehen an den Server."""
        def weiter(route):
            if (route.request.post_data_json or {}).get('action') != 'state':
                return route.fallback()
            try:
                antwort = route.fetch()
                stand = antwort.json()
            except Error:       # wie oben: Seite lädt neu oder schließt
                return None
            route.fulfill(response=antwort, json=dict(stand, **werte))
        pg.route('**/kasse/api.php', weiter)

    def test_kasse_ohne_betrag_und_bar_vorgewaehlt(self):
        # Kein grauer Hauptknopf: ohne Leistung sagt der Klick, was fehlt. „Bar“ vorgewählt = grüner Knopf, ein Klick wie früher.
        pg = self.seite('versand', '/kasse/', 1440)
        gesendet = self.aktionen(pg)
        self.stand(pg, ablauf={'zahlart': 'cash', 'rechnung': 'nie', 'eigene': 'nie', 'weiter': 'stehen'})
        pg.locator('#free-entry').click()
        f = pg.frame_locator('iframe')
        f.locator('#pay-cash.primary').click()
        f.locator('#message', has_text='Bitte zuerst eine Leistung wählen').wait_for()
        self.assertEqual([a for a, _ in gesendet if a == 'start'], [])
        f.locator('.service input').first.check()
        f.locator('#message').wait_for(state='hidden')
        self.assertRegex(f.locator('#pay-cash').inner_text(), r'\d+,\d\d\s€ bar')
        f.locator('#pay-cash').dblclick()
        f.get_by_text('Bezahlt ·').first.wait_for()
        self.assertEqual([d['method'] for a, d in gesendet if a == 'start'], ['cash'])
        self.assertEqual(self.fehler, [])

    def test_kasse_terminal_belegt(self):
        # Karte gesperrt: der Grund und „Anderen Vorgang abbrechen“ stehen auch bei der Rechnung sichtbar da, Bar geht weiter
        pg = self.browser.new_page(viewport={'width': 1024, 'height': 900})
        self.addCleanup(pg.close)
        self.stand(pg, reader_payment={'id': 'x', 'amount_cents': 1500, 'payment_status': 'pending', 'reference': 'POS-X', 'error_message': None})
        pg.goto(f'http://127.0.0.1:{self.ports["versand"]}/kasse/', wait_until='networkidle')
        f = pg.frame_locator('iframe')
        f.locator('#reader-busy').wait_for()
        self.assertIn('Terminal belegt', f.locator('#reader-busy').inner_text())
        self.assertTrue(f.locator('#reader-cancel').is_visible())
        self.assertTrue(f.locator('.invoice-pay').first.is_disabled())
        self.assertTrue(f.locator('.invoice-cash').first.is_enabled())

    def test_kasse_einstellungen_nach_passwort(self):
        # Verlangt das Speichern erst das Passwort, stehen die Eingaben nach der Rückkehr wieder da, im richtigen Bereich
        pg = self.seite('versand', '/kasse/einstellungen#s-letterxpress', 1280)
        einmal = []

        def sperre(route):
            if (route.request.post_data_json or {}).get('action') == 'save' and not einmal:
                einmal.append(1)
                return route.fulfill(status=403, json={'error': 'Bitte bestätigen.', 'bestaetigen': '/kasse/einstellungen?bestaetigt=1'})
            return route.fallback()
        pg.route('**/kasse/settings-api.php', sperre)
        form = pg.locator('#s-letterxpress form')
        form.locator('select[name=color]').select_option('4')
        form.locator('button[type=submit]').click()
        pg.wait_for_url('**bestaetigt=1**')
        pg.locator('#s-letterxpress #message', has_text='Ihre Eingaben sind noch da').wait_for()
        self.assertEqual(form.locator('select[name=color]').input_value(), '4')
        form.locator('button[type=submit]').click()
        pg.locator('#s-letterxpress #message', has_text='gespeichert').wait_for()

    def test_anliegen_erledigen(self):
        pg = self.seite('module', '/telefon/')
        def neu():
            return next(int(t.replace(' ', '')[3:] or 0) for t in self.reiter(pg) if t.startswith('Neu'))  # Zahl der Beispieldaten nicht fest
        vorher = neu()
        self.assertGreater(vorher, 1)
        name = pg.locator('.vg-zeile.aktiv').first.inner_text().splitlines()[0]
        pg.locator('.tf-detail .tf-aktionen form:has(input[name=aktion][value=vorgang-erledigt]) button', has_text='Erledigt').first.click()
        pg.wait_for_load_state('networkidle')
        self.assertIn('Erledigt: ', ' '.join(pg.locator('.notice').all_inner_texts()))
        self.assertEqual(neu(), vorher - 1)
        self.assertNotIn(name, pg.locator('.vg-liste').inner_text().splitlines()[:1])
        pg.locator('.tf-ablage a', has_text='Erledigt').click()   # Erledigtes steht in der Ablage unter den Reitern
        pg.wait_for_load_state('networkidle')
        self.assertIn(name, pg.locator('.vg-liste').inner_text())
        self.assertEqual(self.fehler, [])

    def test_rezept_mit_einem_klick(self):
        # Der Text steht vor dem Klick da; „Rückgängig“ nimmt SMS und Erledigung zusammen zurück. Ein zweiter PC sieht beides ohne Neuladen,
        # ein angefangener Kommentar dort bleibt stehen.
        anderer = self.seite('module', '/telefon/?bereich=neu')
        feld = anderer.locator('.tf-detail [name=text]').last
        feld.fill('angefangen')
        def neu(pg):
            return next(int(t.replace(' ', '')[3:] or 0) for t in self.reiter(pg) if t.startswith('Neu'))
        vorher = neu(anderer)
        pg = self.seite('module', '/telefon/?bereich=neu')
        pg.locator('.vg-zeile', has_text='Homepage · Rezept').first.click()
        pg.wait_for_load_state('networkidle')
        self.assertIn('E-Rezept', pg.locator('.tf-sofort-text').first.inner_text())
        pg.get_by_role('button', name='SMS: Rezept ist fertig').click()
        pg.locator('.notice', has_text='erledigt: Erik Musterfrau').wait_for()
        self.assertEqual(neu(pg), vorher - 1)
        pg.get_by_role('button', name='Rückgängig').click()
        pg.locator('.notice', has_text='Zurückgenommen').wait_for()
        self.assertEqual(neu(pg), vorher)
        pg.locator('.vg-zeile', has_text='Musterfrau, Erika').filter(has_text='E-Mail').first.click()
        pg.wait_for_load_state('networkidle')
        pg.locator('.tf-aktionen button', has_text='Erledigt').first.click()
        pg.locator('.notice', has_text='Erledigt: Erika Musterfrau, E-Mail').wait_for()
        anderer.locator('.vg-reiter .n', has_text=str(vorher - 1)).first.wait_for(timeout=25000)
        self.assertEqual(feld.input_value(), 'angefangen')
        self.assertEqual(self.fehler, [])

    def test_telefon_aufklappen(self):
        # „Anderer Patient“ öffnet das Suchfeld, „Mehr“ samt Wiedervorlage bleibt in der Karte, Aufklappzeilen der Einstellungen gehen mit der Maus auf
        pg = self.seite('module', '/telefon/', 1440)
        pg.get_by_role('button', name='Anderer Patient').click()
        such = pg.locator('#tf-panders input[type=search]')
        such.wait_for()
        self.assertNotEqual(such.input_value(), '')   # Name aus dem Anliegen vorbelegt …
        pg.keyboard.type('muster')
        self.assertEqual(such.input_value(), 'muster')   # … und beim Tippen ersetzt
        pg.locator('.tf-mehr > summary').click()
        pg.locator('.tf-mehr .tf-wv-mehr > summary').click()
        karte, feld = pg.locator('.tf-vorgang').bounding_box(), pg.locator('.tf-mehr .tf-wv-pop').bounding_box()
        self.assertLessEqual(feld['x'] + feld['width'], karte['x'] + karte['width'])
        pg.goto(f"http://127.0.0.1:{self.ports['module']}/telefon/rufgruppen?b=reihenfolge", wait_until='networkidle')
        pg.locator('#standards > summary').click()
        pg.get_by_role('button', name='Standards speichern').wait_for()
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
        pg.wait_for_url(lambda u: 'rg=' in u)
        self.assertNotIn('id=2', pg.url)
        pg.goto(f'http://127.0.0.1:{self.ports["module"]}/dokumente/?id=2')
        self.assertEqual(pg.locator('[data-dk-zustext]').inner_text(), 'Darf nicht verloren gehen.')
        self.assertEqual(self.fehler, [])

    def test_dokumente_vidieren_mit_einem_tipp(self):
        # Knopf unter dem Brief: gesehen und Aufgabe, nächster Brief; Getipptes geht mit; „Rückgängig“ nimmt beides zurück und führt wieder zum Brief
        pg = self.seite('module', '/dokumente/vidieren?id=1', 390)
        pg.fill('form.dk-gesehen input[name=notiz]', 'bitte heute')
        knopf = pg.locator('.dk-gesehen.unten button[value=anrufen]')
        self.assertGreaterEqual(knopf.bounding_box()['height'], 44)
        knopf.click()
        pg.wait_for_url(lambda u: 'rg=' in u)
        self.assertNotIn('id=1&', pg.url)
        satz = pg.locator('[data-dk-rueck]')
        self.assertIn('Aufgabe an die Anmeldung „Patient anrufen – bitte heute“', satz.inner_text())
        satz.locator('button').click()
        pg.wait_for_url(lambda u: 'ok=rueck' in u)
        self.assertIn('id=1', pg.url)
        self.assertEqual(pg.locator('.dk-aufgaben', has_text='bitte heute').count(), 0)
        # Vermerk zu lang für eine Aufgabe: derselbe Brief, der Text steht noch da
        pg.fill('#dk-gesehen input[name=notiz]', 'Bitte ' * 40)
        pg.locator('.dk-gesehen.unten button[value=anrufen]').click()
        pg.wait_for_url(lambda u: 'fehler=' in u)
        self.assertIn('id=1&', pg.url)
        self.assertGreater(len(pg.input_value('#dk-gesehen input[name=notiz]')), 200)
        # Doppelklick, der zweite Klick trifft schon die nächste Seite: der nächste Brief bleibt ungesehen
        pg.fill('#dk-gesehen input[name=notiz]', '')
        pg.locator('.dk-gesehen.unten button[value=anrufen]').click()
        pg.wait_for_url(lambda u: 'rg=' in u)
        ort = pg.url
        pg.evaluate("document.querySelector('.dk-gesehen button[value=anrufen]').click()")
        pg.wait_for_timeout(600)
        self.assertEqual(pg.url, ort)
        satz.locator('button').click()
        pg.wait_for_url(lambda u: 'ok=rueck' in u)
        # Ist die Zeit um, bleibt der Satz stehen, damit nichts verrutscht
        pg.locator('.dk-gesehen.unten button[value=ablegen]').click()
        pg.wait_for_url(lambda u: 'rg=' in u)
        hoch = satz.bounding_box()['height']
        satz.locator('button').wait_for(state='detached', timeout=15000)
        self.assertIn('Gesehen: Max Mustermann', satz.inner_text())
        self.assertAlmostEqual(satz.bounding_box()['height'], hoch, delta=2)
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
        # Leiste mit „+“: am Handy ohne Wischen zu sehen, auch wenn ein weiterer Knopf (Warteliste) dazukommt
        pg = self.seite('module', '/kalender/', 390)
        leiste = pg.locator('main .seitenkopf .start-tools')
        for weiterer in (False, True):
            if weiterer:
                leiste.evaluate("l => { const a = l.querySelector('a[data-nur-symbol]').cloneNode(true); a.removeAttribute('data-nur-symbol'); "
                                "a.append(' Warteliste lang'); l.prepend(a); }")
            b = leiste.locator('a.ib.haupt').bounding_box()
            self.assertLessEqual(b['x'] + b['width'], 390)
        self.assertLess(leiste.locator('a[data-nur-symbol]').bounding_box()['width'], 45)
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
