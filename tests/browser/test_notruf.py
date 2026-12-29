"""Notfallruf im echten Browser mit mehreren Geräten (jeder PC und das Handy ein eigener Browser) und erfundenen Daten: halten statt klicken, Fenster in
höchstens drei Sekunden, Ton aus, wer kommt, Raum ändern, Beendet mit Rückgängig, leise im selben Raum unsichtbar, Handy mit Raumauswahl, Probealarm.
Aufruf: python3 -B -m unittest -v tests/browser/test_notruf.py (Bilder: PH_BILD=<Ordner>)"""
import contextlib
import os
import pathlib
import re
import shutil
import signal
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
ROUTER = str(ROOT / 'tests/browser/notruf-vorschau.php')
FRIST = 3000   # Millisekunden: Ziel des Notfallrufs


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class NotrufBrowser(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.vorlagen = {}
        cls.pw = sync_playwright().start()
        try:
            cls.browser = cls.pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox', '--autoplay-policy=no-user-gesture-required'],
                                                  **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:  # kein Browser installiert
            cls.pw.stop()
            raise unittest.SkipTest(f'Kein Browser: {e}') from None

    @classmethod
    def tearDownClass(cls):
        cls.browser.close()
        cls.pw.stop()
        for v in cls.vorlagen.values():
            shutil.rmtree(v, True)

    def starten(self, **mehr):
        tmp = tempfile.mkdtemp(prefix='ph-notruf-')
        self.addCleanup(shutil.rmtree, tmp, True)
        env = {**os.environ, 'NR_DATEN': tmp, 'PHP_CLI_SERVER_WORKERS': '4', **mehr}
        # Die erfundenen Daten entstehen einmal (drei Sekunden, fast nur Passwort-Prüfwerte), jeder Test bekommt seine eigene Kopie.
        v = self.vorlagen.get(tuple(mehr.items()))
        if v is None:
            v = self.vorlagen[tuple(mehr.items())] = tempfile.mkdtemp(prefix='ph-notruf-')
            subprocess.run(['php', ROUTER, 'init'], env={**env, 'NR_DATEN': v}, check=True, cwd=ROOT)
        shutil.copytree(v, tmp, dirs_exist_ok=True)
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0))
            port = s.getsockname()[1]
        self.daten, self.url = pathlib.Path(tmp), f'http://127.0.0.1:{port}'

        def an():
            server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', ROUTER], env=env, start_new_session=True, cwd=ROOT, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)

            def ende():
                with contextlib.suppress(ProcessLookupError):
                    os.killpg(server.pid, signal.SIGTERM)   # eigene Gruppe: Server und seine Arbeiter
                server.wait(timeout=10)
            self.addCleanup(ende)
            for _ in range(100):
                with contextlib.suppress(OSError):
                    socket.create_connection(('127.0.0.1', port), timeout=0.2).close()
                    break
                time.sleep(0.1)
            return ende
        self.server_an, self.server_aus = an, an()
        self.fehler = []

    def geraet(self, wer, pfad='/', **mehr):
        k = self.browser.new_context(**{'viewport': {'width': 1280, 'height': 940}, 'locale': 'de-DE', **mehr})
        self.addCleanup(k.close)
        k.set_default_timeout(8000)
        k.add_cookies([{'name': 'wer', 'value': wer, 'url': self.url}])
        s = k.new_page()
        s.on('pageerror', lambda e: self.fehler.append(f'{wer}: {e}'))
        s.goto(self.url + pfad)
        return s

    def bild(self, seite, name):
        if os.environ.get('PH_BILD'):
            seite.screenshot(path=os.path.join(os.environ['PH_BILD'], f'notruf-{name}.png'))

    @staticmethod
    def halten(seite, art, ms=1150):
        k = seite.locator(f'[data-notruf={art}]')
        r = k.bounding_box()
        seite.mouse.move(r['x'] + r['width'] / 2, r['y'] + r['height'] / 2)
        seite.mouse.down()
        seite.wait_for_timeout(ms)
        seite.mouse.up()

    @staticmethod
    def toene(seite):
        return int(seite.evaluate("document.body.getAttribute('data-notruf-ton') || 0"))

    def tearDown(self):
        self.assertEqual(getattr(self, 'fehler', []), [])

    def test_notfall_zwischen_zwei_pcs(self):
        self.starten()
        a, b = self.geraet('carla'), self.geraet('erika', '/telefon/')
        notiz = b.locator('#notiz')
        notiz.click()
        # kurz geklickt: nichts
        self.halten(a, 'laut', 300)
        a.wait_for_timeout(1800)
        expect(b.locator('.nf-fen')).to_have_count(0)
        # eine Sekunde gehalten: eigener Kasten sofort, Fenster am anderen PC auf einer Modulseite
        t = time.monotonic()
        self.halten(a, 'laut')
        expect(b.locator('.nf-fen .nf-ort')).to_have_text('Empfang', timeout=FRIST)
        dauer = time.monotonic() - t - 1.0
        print(f'Vom Auslösen bis zum Fenster: {dauer:.1f} s')
        self.assertLess(dauer, FRIST / 1000)
        expect(b.locator('.nf-fen')).to_contain_text('Carla Muster ruft')
        expect(b.locator('.nf-fen')).to_contain_text('Ersetzt nicht den Notruf 112')
        expect(a.locator('aside.side .nf-lauf')).to_contain_text('Notfall läuft')
        expect(a.locator('.nf-fen')).to_have_count(0)
        self.bild(b, 'fenster')
        # Wer gerade tippt, meldet sich nicht aus Versehen: kein Knopf hat den Fokus
        b.keyboard.press('Enter')
        b.keyboard.press('Space')
        b.wait_for_timeout(1300)
        self.assertGreaterEqual(self.toene(b), 2, 'Ton läuft')
        expect(a.locator('.nf-lauf .nf-kommt')).to_have_count(0)
        # am rufenden PC: wer erreicht ist und wer nicht
        expect(a.locator('.nf-lauf')).to_contain_text('Nicht erreicht: Büro, Empfang rechts, Labor', timeout=9000)
        expect(a.locator('.nf-lauf')).to_contain_text('1 von 4 anderen PCs erreicht')
        # Ton aus: kleine Karte, stumm
        b.get_by_role('button', name='Ton aus').click()
        expect(b.locator('.nf-karte.laut')).to_contain_text('Empfang')
        expect(b.locator('.nf-fen')).to_have_count(0)
        n = self.toene(b)
        b.wait_for_timeout(1500)
        self.assertEqual(self.toene(b), n)
        b.get_by_role('button', name='Ich komme').click()
        expect(a.locator('.nf-lauf .nf-kommt')).to_have_text('Dr. Erika Beispiel kommt', timeout=FRIST)
        self.bild(a, 'rufend')
        # anderer Raum: drüben wieder groß
        a.get_by_role('button', name='Anderer Raum').click()
        a.locator('.nf-raum', has_text='Wartezimmer').click()
        expect(b.locator('.nf-fen .nf-ort')).to_have_text('Wartezimmer', timeout=FRIST)
        # Beendet und zurück
        b.locator('.nf-fen').get_by_role('button', name='Beendet').click()
        expect(a.locator('.nf-lauf')).to_have_count(0, timeout=FRIST)
        expect(a.locator('[data-notruf=laut]')).to_be_visible()
        expect(a.locator('.nf-hinweis-kurz')).to_contain_text('Beendet: Wartezimmer (Dr. Erika Beispiel)')
        b.get_by_role('button', name='Rückgängig').click()
        expect(a.locator('.nf-lauf')).to_contain_text('Notfall läuft', timeout=FRIST)
        a.get_by_role('button', name='Fehlalarm').click()
        expect(b.locator('.nf-fen, .nf-karte')).to_have_count(0, timeout=FRIST)
        expect(notiz).to_have_value('')

    def test_leise(self):
        self.starten()
        a, neben, b = self.geraet('carla'), self.geraet('dora'), self.geraet('erika')
        a.locator('[data-notruf=leise]').focus()
        a.keyboard.down('Space')
        a.wait_for_timeout(1150)
        a.keyboard.up('Space')
        expect(b.locator('.nf-karte.leise')).to_contain_text('Bitte leise kommen', timeout=FRIST)
        expect(b.locator('.nf-karte.leise')).to_contain_text('Bei Gefahr 110 wählen')
        expect(b.locator('.nf-fen')).to_have_count(0)
        self.bild(b, 'leise')
        expect(a.locator('.brand .nf-punkt')).to_be_visible()
        neben.wait_for_timeout(2000)
        self.assertEqual([neben.locator('.nf-karte, .nf-fen, .nf-punkt').count(), a.locator('.nf-karte, .nf-fen, .nf-lauf').count(), self.toene(b), self.toene(neben)],
                         [0, 0, 0, 0])
        # kurzer Klick zeigt am rufenden PC, wer kommt; nur auf Wunsch
        b.get_by_role('button', name='Ich komme').click()
        self.halten(a, 'leise', 80)
        expect(a.locator('.nf-lauf.leise')).to_contain_text('Dr. Erika Beispiel kommt', timeout=FRIST)
        a.locator('.nf-lauf.leise').get_by_role('button', name='Beendet').click()
        expect(b.locator('.nf-karte')).to_have_count(0, timeout=FRIST)
        expect(a.locator('.nf-punkt')).to_have_count(0)
        # Beendet ihn jemand anderes, verschwindet am rufenden PC nur der Punkt – kein Satz, den ein Bedrohender lesen könnte
        self.halten(a, 'leise')
        b.get_by_role('button', name='Beendet').click(timeout=FRIST + 2000)
        expect(a.locator('.nf-punkt')).to_have_count(0, timeout=FRIST)
        a.wait_for_timeout(500)
        self.assertEqual([a.locator('.nf-hinweis-kurz').count(), neben.locator('.nf-hinweis-kurz').count()], [0, 0])

    def test_handy(self):
        self.starten()
        b = self.geraet('erika')
        h = self.geraet('ben', viewport={'width': 390, 'height': 844}, has_touch=True, is_mobile=True)
        for art in ('laut', 'leise'):
            r = h.locator(f'[data-notruf={art}]').bounding_box()
            self.assertTrue(r['width'] >= 44 and r['height'] >= 44 and r['x'] + r['width'] <= 390 and r['y'] + r['height'] <= 844 - 60, (art, r))
        self.halten(h, 'laut')
        expect(h.locator('dialog.nf-tafel')).to_contain_text('Wo wird Hilfe gebraucht?')
        expect(h.locator('.nf-raum')).to_have_count(6)   # fünf Räume und „Raum unbekannt“
        self.bild(h, 'handy-raum')
        h.locator('.nf-raum', has_text='Labor').tap()
        expect(b.locator('.nf-fen .nf-ort')).to_have_text('Labor', timeout=FRIST)
        expect(h.locator('.nf-lauf.schwebt')).to_contain_text('Labor')
        self.bild(h, 'handy-rufend')
        b.locator('.nf-fen').get_by_role('button', name='Beendet').click()
        expect(h.locator('.nf-lauf')).to_have_count(0, timeout=FRIST)
        # Notfall eines PCs am Handy: Fenster passt, Knöpfe erreichbar; der Raum von vorhin steht beim nächsten Mal oben
        self.halten(b, 'laut')
        expect(h.locator('.nf-fen .nf-ort')).to_have_text('Sprechzimmer 2', timeout=FRIST)
        self.bild(h, 'handy-fenster')
        for name in ('Ich komme', 'Ton aus', 'Beendet'):
            r = h.locator('.nf-fen').get_by_role('button', name=name).bounding_box()
            self.assertTrue(r['height'] >= 44 and r['x'] >= 0 and r['x'] + r['width'] <= 390 and r['y'] + r['height'] <= 844, (name, r))
        self.assertLessEqual(h.evaluate('document.documentElement.scrollWidth'), 390)
        h.locator('.nf-fen').get_by_role('button', name='Beendet').tap()
        expect(h.locator('.nf-fen')).to_have_count(0, timeout=FRIST)
        # „Rückgängig“ steht jetzt unten und darf den Notfallknopf nicht verdecken
        r, k = h.locator('.zieh-meldung').bounding_box(), h.locator('[data-notruf=laut]').bounding_box()
        self.assertLessEqual(r['x'] + r['width'], k['x'])
        self.bild(h, 'handy-knopf')
        self.halten(h, 'laut')
        expect(h.locator('.nf-raum.hier')).to_contain_text('Labor')

    def test_handy_leisten_neben_den_knoepfen(self):
        """„Arbeitsbeginn stempeln?“, die Warnung vor dem Abmelden und kurze Meldungen: am Handy ganz im Bild, keine liegt unter den Notfallknöpfen."""
        self.starten()
        antwort = {'hinweise': [], 'stempel': {'ziel': '/telefon/stempel', 'marke': 'a' * 64, 'stand': 'aus', 'seit': '', 'fragen_an': True, 'fragen_ab': True}}
        for breite, hoehe in ((320, 568), (390, 844), (430, 932)):
            with self.subTest(breite=breite):
                h = self.geraet('ben', '/anleitungen', viewport={'width': breite, 'height': hoehe}, has_touch=True, is_mobile=True)
                h.context.route('**/telefon/hinweise*', lambda r: r.fulfill(json=antwort))
                h.evaluate('sessionStorage.clear()')
                h.goto(self.url + '/')
                expect(h.locator('.stempel-leiste')).to_contain_text('Arbeitsbeginn jetzt stempeln?')
                # Warnung vor dem Abmelden und eine kurze Meldung dazu, gebaut wie in core.js
                h.evaluate("""() => { for (const [k, x] of [['sitzung-leiste', '<span class="sl-text"><strong>In 2 Minuten werden Sie abgemeldet.</strong> '
                    + 'Sie haben eine Weile nichts angeklickt.</span><button type="button" class="primary small">Angemeldet bleiben</button>'],
                    ['notice schwebt', 'Gespeichert. Die Änderung gilt ab sofort für alle Arbeitsplätze.']]) {
                    const d = document.createElement(k === 'sitzung-leiste' ? 'div' : 'p'); d.className = k + ' probe'; d.innerHTML = x; document.body.appendChild(d); } }""")
                self.bild(h, f'handy-leisten-{breite}')
                knoepfe = [h.locator(f'[data-notruf={a}]').bounding_box() for a in ('laut', 'leise')]
                leisten = {n: h.locator(n).bounding_box() for n in ('.stempel-leiste', '.sitzung-leiste.probe', '.notice.probe')}
                for n, r in leisten.items():
                    self.assertTrue(r['x'] >= 0 and r['y'] >= 0 and r['x'] + r['width'] <= breite and r['y'] + r['height'] <= hoehe - 60 and r['height'] < 180, (n, r))
                    for k in knoepfe:
                        self.assertFalse(self.ueberdeckt(r, k), (n, r, k))
                self.assertFalse(self.ueberdeckt(leisten['.stempel-leiste'], leisten['.sitzung-leiste.probe']), leisten)
                h.locator('.probe').evaluate_all('x => x.forEach(e => e.remove())')
                h.get_by_role('button', name='Kommen stempeln').tap(trial=True)
                h.get_by_role('button', name='Nein').tap()
                expect(h.locator('.stempel-leiste')).to_have_count(0)
                h.context.close()

    @staticmethod
    def ueberdeckt(a, b):
        return a['x'] < b['x'] + b['width'] and b['x'] < a['x'] + a['width'] and a['y'] < b['y'] + b['height'] and b['y'] < a['y'] + a['height']

    def test_ohne_verbindung(self):
        self.starten()
        a = self.geraet('carla')
        a.context.route('**/notruf', lambda r: r.abort())
        self.halten(a, 'laut')
        expect(a.locator('dialog.nf-tafel')).to_contain_text('Der Ruf ging nicht hinaus')
        expect(a.locator('dialog.nf-tafel')).to_contain_text('112')
        a.context.unroute('**/notruf')
        a.get_by_role('button', name='Noch einmal').click()
        expect(a.locator('.nf-lauf')).to_contain_text('Notfall läuft')

    def test_neu_angemeldet_in_anderem_tab(self):
        """Die Marke der offenen Seite gilt nicht mehr: Der Ruf holt sich die neue, statt „bitte neu laden“ zu verlangen."""
        self.starten()
        a = self.geraet('carla')
        a.route(self.url + '/', lambda r: r.fulfill(response=(x := r.fetch()), body=re.sub(r'data-notruf-marke="[0-9a-f]{64}"', f'data-notruf-marke="{"0" * 64}"', x.text())))
        a.reload()
        self.assertEqual(a.evaluate("document.body.getAttribute('data-notruf-marke')"), '0' * 64)
        self.halten(a, 'laut')
        expect(a.locator('.nf-lauf')).to_contain_text('Notfall läuft', timeout=FRIST)

    def test_handy_rollen_loest_nicht_aus(self):
        """Ein Finger, der langsam über den Knopf rollt, ruft nicht – auch wenn er ihn dabei eine Sekunde lang nicht verlässt."""
        self.starten()
        h = self.geraet('ben', viewport={'width': 390, 'height': 844}, has_touch=True, is_mobile=True)
        r = h.locator('[data-notruf=laut]').bounding_box()
        x, y = r['x'] + r['width'] / 2, r['y'] + r['height'] - 8
        c = h.context.new_cdp_session(h)

        def finger(weg):
            c.send('Input.dispatchTouchEvent', {'type': 'touchStart', 'touchPoints': [{'x': x, 'y': y}]})
            for i in range(26):
                h.wait_for_timeout(50)
                c.send('Input.dispatchTouchEvent', {'type': 'touchMove', 'touchPoints': [{'x': x, 'y': y - weg * i / 25}]})
            c.send('Input.dispatchTouchEvent', {'type': 'touchEnd', 'touchPoints': []})
            h.wait_for_timeout(200)
        finger(55)
        expect(h.locator('dialog.nf-tafel')).to_have_count(0)
        finger(12)   # eine zitternde Hand hält trotzdem
        expect(h.locator('dialog.nf-tafel')).to_have_count(1)

    def test_verborgener_tab(self):
        """Ein Tab hinter einem anderen Programm zählt nur als erreicht, wenn man ihn hört; beim leisen Ruf erst, wenn man ihn sieht."""
        self.starten()
        a, b = self.geraet('carla'), self.geraet('erika')
        b.context.add_init_script("window.verborgen = true; Object.defineProperty(document, 'visibilityState', { get: () => window.verborgen ? 'hidden' : 'visible' });")
        b.reload()
        self.halten(a, 'laut')
        expect(b.locator('.nf-fen')).to_have_count(1, timeout=FRIST)
        expect(a.locator('.nf-lauf')).to_contain_text('1 von 4', timeout=9000)   # der Ton läuft
        a.get_by_role('button', name='Fehlalarm').click()
        b.context.add_init_script('window.AudioContext = window.webkitAudioContext = undefined;')
        b.reload()
        self.halten(a, 'laut')
        expect(b.locator('.nf-fen')).to_have_count(1, timeout=FRIST)
        expect(a.locator('.nf-lauf')).to_contain_text('Nicht erreicht: Büro, Empfang rechts, Labor, Sprechzimmer 2', timeout=9000)
        b.evaluate("window.verborgen = false")
        expect(a.locator('.nf-lauf')).to_contain_text('1 von 4', timeout=12000)

    def test_alter_stand_und_falsche_uhr(self):
        """Eine verspätete Antwort holt einen beendeten Notfall nicht zurück; eine umgestellte Uhr lässt einen laufenden nicht verschwinden."""
        self.starten()
        a, b = self.geraet('carla'), self.geraet('erika')
        spaet = []

        def zurueckhalten(r):
            if not spaet and r.request.method == 'POST' and 'gezeigt' in (r.request.post_data or ''):
                spaet.append((r, r.fetch()))
            else:
                r.continue_()
        b.route('**/notruf', zurueckhalten)
        self.halten(a, 'laut')
        expect(b.locator('.nf-fen')).to_have_count(1, timeout=FRIST)
        a.get_by_role('button', name='Fehlalarm').click()
        expect(b.locator('.nf-fen')).to_have_count(0, timeout=FRIST)
        spaet[0][0].fulfill(response=spaet[0][1])
        b.wait_for_timeout(1500)
        self.assertEqual(b.locator('.nf-fen').count(), 0)
        self.halten(a, 'laut')
        expect(b.locator('.nf-fen')).to_have_count(1, timeout=FRIST)
        b.evaluate('(() => { const d = Date.now; Date.now = () => d() + 3600000; })()')
        b.wait_for_timeout(2500)
        self.assertEqual(b.locator('.nf-fen').count(), 1)

    def test_server_neu_gestartet_und_zwei_rufe(self):
        """Neustart mitten im Notfall (der Ordner in /run ist danach leer): Das Fenster bleibt, ein gescheiterter Ruf sagt es sofort und lässt sich wiederholen –
        auch wenn inzwischen ein anderer Notfall ankommt, der die eigene Meldung sonst verdeckte."""
        self.starten()
        a, b, c = self.geraet('carla'), self.geraet('erika'), self.geraet('dora')
        self.halten(a, 'laut')
        expect(b.locator('.nf-fen')).to_have_count(1, timeout=FRIST)
        expect(c.locator('.nf-fen')).to_have_count(1, timeout=FRIST)
        c.get_by_role('button', name='Ton aus').click()
        expect(c.locator('.nf-karte.laut')).to_have_count(1, timeout=FRIST)
        self.server_aus()
        for f in (self.daten / 'notruf').iterdir():
            f.unlink()
        self.halten(c, 'laut')
        expect(c.locator('dialog.nf-tafel')).to_contain_text('Der Ruf ging nicht hinaus', timeout=6000)
        self.assertEqual(b.locator('.nf-fen').count(), 1, 'ohne Server bleibt der Notfall stehen')
        self.server_an()
        a.get_by_role('button', name='Anderer Raum').click()
        a.locator('.nf-raum', has_text='Labor').click()   # kommt an c wieder groß und mit Ton …
        expect(c.locator('.nf-karte.laut')).to_contain_text('Labor', timeout=FRIST)
        self.assertEqual(c.locator('.nf-fen').count(), 0)   # … aber nicht über die eigene Meldung
        c.get_by_role('button', name='Noch einmal').click()
        expect(b.locator('.nf-fen')).to_have_count(2, timeout=FRIST)
        expect(c.locator('.nf-fen .nf-ort')).to_have_text('Labor')
        self.bild(b, 'zwei-rufe')

    def test_ausgeschaltet_bei_offenen_seiten(self):
        """Ausschalten nimmt Fenster und Knöpfe auch auf offenen Seiten weg und beendet ihre Abfrage (sonst träfe jede ab jetzt PHP)."""
        self.starten()
        a, b, c = self.geraet('carla'), self.geraet('erika'), self.geraet('anna', '/hilfe/arbeitsplatz?ansicht=notruf')
        self.halten(a, 'laut')
        expect(b.locator('.nf-fen')).to_have_count(1, timeout=FRIST)
        c.locator('.nf-fen').get_by_role('button', name='Ton aus').click()
        c.get_by_role('button', name='Ausschalten').click()
        c.get_by_role('button', name='Ja').click()
        expect(b.locator('.nf-fen, [data-notruf]')).to_have_count(0, timeout=FRIST)
        n = []
        b.context.on('request', lambda r: n.append(r.url) if 'notruf' in r.url else None)
        b.wait_for_timeout(3500)
        self.assertEqual(n, [])

    def test_einrichten_mit_probealarm(self):
        self.starten(NR_AUS='1')
        c = self.geraet('carla')
        self.assertEqual(c.locator('[data-notruf]').count(), 0)
        a = self.geraet('anna')
        a.locator('#notruf-hinweis').get_by_role('link', name='Einrichten').click()
        a.get_by_role('button', name='Einrichten', exact=True).click()
        self.assertEqual(a.locator('[data-notruf]').count(), 0, 'Knöpfe erst nach dem Probealarm')
        self.assertEqual(a.get_by_role('button', name='Notfallruf einschalten').count(), 0)
        c.reload()
        a.get_by_role('button', name='Probealarm starten').click()
        expect(c.locator('.nf-karte.probe')).to_contain_text('Es ist nichts passiert', timeout=FRIST)
        self.bild(c, 'probe-fenster')
        expect(a.locator('.nf-probe li', has_text='Empfang links')).to_contain_text('erreicht in', timeout=9000)
        expect(a.locator('.nf-probe li', has_text='Labor')).to_contain_text('nicht erreicht', timeout=9000)
        self.bild(a, 'probe-ergebnis')
        a.get_by_role('button', name='Notfallruf einschalten').click()
        expect(a.locator('[data-notruf=laut]')).to_be_visible()
        c.reload()
        expect(c.locator('[data-notruf=laut]')).to_be_visible()


if __name__ == '__main__':
    unittest.main()
