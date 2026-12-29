"""Forum für freigeschaltete Praxen im echten Browser: anmelden mit Code, Regeln bestätigen, passende Themen, Rückfrage zu Patientendaten, antworten, Lösung,
Moderation über die Verwaltung mit zweitem Faktor, Ende der Freischaltung; Tasten, ohne Skript, 390 px ohne Seitwärtsrollen, keine CSP-Meldung.
Bilder ablegen: FORUM_BILDER=<Ordner>."""
import base64
import hashlib
import hmac
import json
import os
import re
import shutil
import subprocess
import time
import unittest
from pathlib import Path

try:
    from playwright.sync_api import expect, sync_playwright
except ImportError:
    expect = sync_playwright = None

ROOT = Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)
BILDER = os.environ.get('FORUM_BILDER', '')


def app_code(geheim: str, schritt: int) -> str:
    h = hmac.new(base64.b32decode(geheim), schritt.to_bytes(8, 'big'), hashlib.sha1).digest()
    o = h[19] & 15
    return f'{(int.from_bytes(h[o:o + 4], "big") & 0x7fffffff) % 1000000:06d}'


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Forum(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.php = subprocess.Popen(['php', str(ROOT / 'lizenzserver' / 'tests' / 'forum-vorschau.php')], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
        cls.w = json.loads(cls.php.stdout.readline())
        cls.pw = sync_playwright().start()
        try:
            cls.browser = cls.pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox'], **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:  # noqa: BLE001 – kein Browser installiert
            cls.browser = None
            cls.tearDownClass()
            raise unittest.SkipTest(f'Kein Browser: {e}') from None

    @classmethod
    def tearDownClass(cls):
        if cls.browser:
            cls.browser.close()
        cls.pw.stop()
        cls.php.stdin.close()
        cls.php.wait(timeout=20)
        cls.php.stdout.close()

    def setUp(self):
        self.meldungen = []

    def fenster(self, breite=1440, skript=True):
        k = self.browser.new_context(viewport={'width': breite, 'height': 900}, java_script_enabled=skript, locale='de-DE')
        self.addCleanup(k.close)
        s = k.new_page()
        s.on('console', lambda m: self.meldungen.append(m.text) if m.type == 'error' and 'Failed to load resource' not in m.text else None)
        s.on('pageerror', lambda e: self.meldungen.append(str(e)))
        return s

    def bild(self, s, name):
        ueber = s.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth')
        self.assertLessEqual(ueber, 0, f'{name}: rollt seitwärts')
        if BILDER:
            s.screenshot(path=f'{BILDER}/{name}.png', full_page=True)

    def code(self):
        datei = Path(self.w['ordner']) / 'post.txt'
        for _ in range(50):
            if datei.exists():
                texte = [json.loads(z)['text'] for z in datei.read_text(encoding='utf-8').splitlines()]
                treffer = [m[0] for t in texte if (m := re.search(r'^\d{4} \d{4}$', t, re.MULTILINE))]
                if treffer:
                    datei.unlink()
                    return treffer[-1]
            time.sleep(0.1)
        self.fail('Kein Code gekommen')

    def anmelden(self, s, email, adresse=''):
        s.goto(self.w['forum'] + adresse)
        s.get_by_label('E-Mail-Adresse').fill(email)
        s.get_by_role('button', name='Anmeldecode schicken').click()
        expect(s.get_by_text('Ohne Zugang kommt keine E-Mail.')).to_be_visible()
        expect(s.get_by_label('Auf diesem Gerät angemeldet bleiben')).not_to_be_checked()
        s.get_by_label('Acht Ziffern aus der E-Mail').fill(self.code())
        s.get_by_role('button', name='Anmelden').click()

    def praxen(self, aendern):
        datei = Path(self.w['ordner']) / 'praxen.json'
        p = json.loads(datei.read_text(encoding='utf-8'))
        datei.write_text(json.dumps(aendern(p)), encoding='utf-8')

    def test_ganzer_weg(self):
        self.praxen(lambda p: [*p, {'nr': 9, 'praxis': 'Praxis Neubeginn', 'email': 'nora@neu.example.org', 'seit': 1}])
        nora = self.fenster()
        nora.goto(self.w['forum'])
        self.bild(nora, 'anmelden-1440')
        self.anmelden(nora, 'nora@neu.example.org')
        self.assertEqual(nora.locator('input[type=checkbox]:checked').count(), 0)
        self.bild(nora, 'bestaetigen-1440')
        nora.get_by_label('Anzeigename').fill('Nora Neubeginn')
        nora.get_by_label('Ich halte mich an die Forumsregeln.').check()
        nora.get_by_label('Ich habe den Datenschutzhinweis gelesen.').check()
        nora.get_by_role('button', name='Weiter zum Forum').click()
        expect(nora.get_by_role('link', name='Bondrucker druckt den Zettel doppelt')).to_be_visible()

        # Neues Thema: „Gibt es das schon?“, dann Rückfrage zu Patientendaten
        nora.get_by_role('link', name='+ Neues Thema').click()
        nora.locator('select[name=bereich]').select_option('hilfe')
        nora.get_by_label('Titel').press_sequentially('Drucker druckt doppelt')
        expect(nora.get_by_role('heading', name='Gibt es das schon?')).to_be_visible()
        expect(nora.locator('.aehnlich a').first).to_have_text('Bondrucker druckt den Zettel doppelt')
        self.bild(nora, 'neu-1440')
        nora.get_by_label('Titel').fill('Etiketten sind zu klein')
        nora.locator('textarea[name=text]').fill('Bei Max Mustermann, geb. 03.04.1951, ist die Schrift zu klein.')
        nora.get_by_role('button', name='Thema senden').click()
        expect(nora.get_by_text('Stehen hier Patientendaten?')).to_be_visible()
        expect(nora.get_by_text('findet nicht alles')).to_be_visible()
        expect(nora.get_by_label('Titel')).to_have_value('Etiketten sind zu klein')
        self.bild(nora, 'rueckfrage-1440')
        nora.locator('textarea[name=text]').fill('Auf unseren Etiketten ist die Schrift zu klein. Wo stelle ich das ein?')
        nora.get_by_role('button', name='Geändert, noch einmal prüfen').click()
        expect(nora.get_by_role('heading', name='Etiketten sind zu klein')).to_be_visible()
        expect(nora.locator('body')).not_to_contain_text('Mustermann')
        thema = re.search(r't=(\d+)', nora.url)[1]

        # Antworten mit der Tastatur, Lösung
        paul = self.fenster()
        self.anmelden(paul, 'paul@vorlage.example.org', f'?t={thema}')
        expect(paul.get_by_role('heading', name='Etiketten sind zu klein')).to_be_visible()
        paul.get_by_label('Antworten', exact=True).fill('Unter Einrichtung und Drucker die größere Rolle wählen.')
        paul.keyboard.press('Control+Enter')
        expect(paul.get_by_text('Gesendet.')).to_be_visible()
        nora.goto(self.w['forum'] + f'?t={thema}')
        antwort = nora.locator('.beitrag', has_text='größere Rolle')
        antwort.locator('summary').click()
        antwort.get_by_role('button', name='Das war die Lösung').click()
        expect(nora.locator('.beitrag .tag', has_text='Lösung')).to_be_visible()
        paul.goto(self.w['forum'] + '?t=4')
        self.bild(paul, 'gespraech-1440')

        # Herausgeber: Verwaltung mit zweitem Faktor, dann im Forum moderieren
        hg = self.fenster()
        hg.goto(self.w['verwaltung'])
        hg.get_by_label('Passwort').fill(self.w['passwort'])
        hg.get_by_role('button', name='Anmelden').click()
        hg.get_by_label('Code aus der Authenticator-App').fill(app_code(self.w['totp'], int(time.time()) // 30))
        hg.get_by_role('button', name='Anmelden').first.click()
        hg.get_by_role('link', name='Forum', exact=True).click()
        self.bild(hg, 'verwaltung-1440')
        hg.get_by_role('button', name='Forum als Herausgeber öffnen').click()
        hg.get_by_role('button', name='Weiter zum Forum').click()
        expect(hg.get_by_role('link', name='Meldungen')).to_be_visible()
        hg.goto(self.w['forum'] + f'?t={thema}')
        b = hg.locator('.beitrag', has_text='größere Rolle')
        b.locator('summary').click()
        self.bild(hg, 'moderation-1440')
        loeschen = b.locator('form', has_text='Beitrag entfernen')
        loeschen.get_by_label('Grund').fill('Stimmt so nicht mehr')
        loeschen.get_by_role('button', name='Entfernen').click()
        paul.goto(self.w['forum'] + f'?t={thema}')
        expect(paul.get_by_text('Vom Herausgeber entfernt: Stimmt so nicht mehr')).to_be_visible()
        expect(paul.locator('body')).not_to_contain_text('größere Rolle')

        # Freischaltung endet: beim nächsten Klick ist Schluss
        self.praxen(lambda p: [x for x in p if x['nr'] != 9])
        nora.get_by_role('link', name='Mein Konto').click()
        expect(nora.get_by_role('heading', name='Anmelden')).to_be_visible()
        expect(nora.locator('body')).not_to_contain_text('Etiketten')
        self.assertEqual(self.meldungen, [])

    def test_tasten(self):
        s = self.fenster()
        self.anmelden(s, 'carla@probe.example.org')
        expect(s.locator('#liste')).to_be_visible()
        s.keyboard.press('Tab')
        expect(s.get_by_role('link', name='Zu den Themen')).to_be_focused()
        s.keyboard.press('/')
        expect(s.get_by_label('Themen suchen')).to_be_focused()
        s.keyboard.type('kürzel jk/')
        expect(s.get_by_label('Themen suchen')).to_have_value('kürzel jk/')
        s.goto(self.w['forum'])
        s.keyboard.press('j')
        s.keyboard.press('j')
        zweites = s.locator('.themen a').nth(1)
        expect(zweites).to_be_focused()
        titel = zweites.locator('.titel').inner_text()
        s.keyboard.press('Enter')
        expect(s.locator('#gespraech h2')).to_contain_text(titel.replace('Ungelesen:', '').strip())
        self.assertEqual(self.meldungen, [])

    def test_handy(self):
        s = self.fenster(390)
        self.anmelden(s, 'mia@muster.example.org')
        expect(s.locator('#liste')).to_be_visible()
        expect(s.locator('#gespraech')).to_be_hidden()
        self.bild(s, 'liste-390')
        s.get_by_role('link', name='Bondrucker druckt den Zettel doppelt').click()
        expect(s.locator('#liste')).to_be_hidden()
        expect(s.get_by_label('Antworten', exact=True)).to_be_visible()
        self.bild(s, 'gespraech-390')
        klein = s.evaluate("""[...document.querySelectorAll('button, .knopf, nav a, summary, footer a, input:not([type=hidden]):not([type=checkbox]), textarea')]
            .filter((e) => e.offsetParent && !e.classList.contains('versteckt') && e.getBoundingClientRect().height < 43.5).map((e) => e.outerHTML.slice(0, 120))""")
        self.assertEqual(klein, [], 'Knöpfe unter 44 px')
        s.get_by_role('link', name='← Themen').click()
        expect(s.locator('#liste')).to_be_visible()
        for seite in ('neu', 'konto', 'team', 'regeln', 'datenschutz'):
            s.goto(self.w['forum'] + '?s=' + seite)
            self.bild(s, seite + '-390')
        self.assertEqual(self.meldungen, [])

    def test_langes_thema(self):
        """Rückfrage und Fehler bei einer Antwort in einem langen Thema sind ohne Suchen zu sehen."""
        for breite in (1440, 390):
            s = self.fenster(breite)
            self.anmelden(s, 'paul@vorlage.example.org', f'?t={self.w["lang"]}&p=3')
            s.get_by_label('Antworten', exact=True).fill('Frau Müller, geb. 03.04.1961, ruft an')
            s.get_by_role('button', name='Senden', exact=True).click()
            expect(s.get_by_text('Stehen hier Patientendaten?')).to_be_in_viewport()
            expect(s.get_by_text('Noch nicht gesendet.')).to_be_attached()
            self.bild(s, f'rueckfrage-lang-{breite}')
            s.evaluate('window.scrollTo(0, 0)')
            s.get_by_role('link', name='Bitte prüfen Sie Ihren Beitrag.').click()
            expect(s.get_by_text('Stehen hier Patientendaten?')).to_be_in_viewport()
            # Abgemeldet beim Schreiben: Der Text steht noch da
            s.locator('textarea[name=text]').fill('Mein langer Text zum Aufheben')
            s.context.clear_cookies()
            s.get_by_role('button', name='Geändert, noch einmal prüfen').click()
            expect(s.get_by_text('Ihre Anmeldung ist abgelaufen')).to_be_visible()
            expect(s.locator('.rettung textarea')).to_have_value('Mein langer Text zum Aufheben')
            self.bild(s, f'text-gerettet-{breite}')
        self.assertEqual(self.meldungen, [])

    def test_dateien(self):
        """Vorlage anhängen: Unpassendes meldet die Seite vor dem Senden, nach einer Rückfrage hängt die Datei noch dran, andere laden sie herunter."""
        s = self.fenster()
        self.anmelden(s, 'carla@probe.example.org', '?s=neu')
        s.goto(self.w['forum'] + '?s=neu')
        s.locator('select[name=bereich]').select_option('vorlagen')
        s.get_by_label('Titel').fill('Bogen für die Reiseberatung')
        s.locator('textarea[name=text]').fill('Unser Bogen, gern übernehmen.')
        feld = s.locator('input[type=file]')
        feld.set_input_files([{'name': 'befund.exe', 'mimeType': 'application/octet-stream', 'buffer': b'x'}])
        expect(s.locator('[data-dateifehler]')).to_contain_text('geht nicht')
        s.get_by_role('button', name='Thema senden').click()
        expect(s.locator('[data-dateifehler]')).to_be_visible()
        bogen = json.dumps({'format': 'praxisherz-fragebogen', 'version': 1, 'titel': 'Reiseberatung', 'daten': {'text': 'Rückfragen an Max Mustermann, geb. 03.04.1951'}}).encode()
        feld.set_input_files([{'name': 'Reiseberatung.json', 'mimeType': 'application/json', 'buffer': bogen}])
        expect(s.locator('[data-dateifehler]')).to_be_hidden()
        self.bild(s, 'datei-neu-1440')
        s.get_by_role('button', name='Thema senden').click()
        expect(s.get_by_text('„Reiseberatung.json“ sieht nach')).to_be_visible()
        expect(s.get_by_label('„Reiseberatung.json“ mitsenden')).to_be_checked()
        self.bild(s, 'datei-rueckfrage-1440')
        s.get_by_label('„Reiseberatung.json“ mitsenden').uncheck()
        sauber = bogen.replace(b'Max Mustermann, geb. 03.04.1951', b'die Anmeldung')
        s.locator('input[type=file]').set_input_files([{'name': 'Reiseberatung.json', 'mimeType': 'application/json', 'buffer': sauber}])
        s.get_by_role('button', name='Geändert, noch einmal prüfen').click()
        link = s.get_by_role('link', name='Reiseberatung.json')
        expect(link).to_be_visible()
        self.bild(s, 'datei-1440')
        h = self.fenster(390)
        self.anmelden(h, 'paul@vorlage.example.org', '?t=' + re.search(r't=(\d+)', s.url)[1])
        with h.expect_download() as d:
            h.get_by_role('link', name='Reiseberatung.json').click()
        self.assertEqual(d.value.suggested_filename, 'Reiseberatung.json')
        self.assertEqual(json.loads(Path(d.value.path()).read_text())['format'], 'praxisherz-fragebogen')
        self.bild(h, 'datei-390')
        self.assertEqual(self.meldungen, [])

    def test_verwaltung_schmal(self):
        s = self.fenster(390)
        s.goto(self.w['verwaltung'])
        s.get_by_label('Passwort').fill(self.w['passwort'])
        s.get_by_role('button', name='Anmelden').click()
        # Jeder Code gilt einmal; test_ganzer_weg nimmt den von jetzt, hier den nächsten
        s.get_by_label('Code aus der Authenticator-App').fill(app_code(self.w['totp'], int(time.time()) // 30 + 1))
        s.get_by_role('button', name='Anmelden').first.click()
        for seite in ('', '/tarife', '/forum', '/einstellungen', '/protokoll'):
            s.goto(self.w['verwaltung'] + seite)
            if seite == '/forum':
                s.evaluate("document.querySelectorAll('details').forEach((d) => { d.open = true; })")
            self.bild(s, 'verwaltung' + seite.replace('/', '-') + '-390')

    def test_ohne_skript(self):
        s = self.fenster(skript=False)
        self.anmelden(s, 'mia@muster.example.org', '?s=neu')
        s.get_by_role('link', name='+ Neues Thema').click()
        s.get_by_label('Titel').fill('Bondrucker spinnt')
        s.get_by_role('button', name='Passende Themen suchen').click()
        expect(s.locator('.aehnlich a').first).to_have_text('Bondrucker druckt den Zettel doppelt')
        s.locator('select[name=bereich]').select_option('fehler')
        s.locator('textarea[name=text]').fill('Ohne Skript geschrieben.')
        s.get_by_role('button', name='Thema senden').click()
        expect(s.get_by_text('Ohne Skript geschrieben.')).to_be_visible()


if __name__ == '__main__':
    unittest.main()
