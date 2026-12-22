"""Schon Festgelegtes im Fragebogen nur bestätigen: Patientenseite des Briefkastens am Handy und am Tablet (ein Bildschirm mit Stand und „Ändern“,
Folgefragen, Zurück, Zwischenspeichern, arabisch, gesendetes Paket). Nur erfundene Daten; der Bogen kommt aus einer nachgestellten Antwort. Ohne Playwright
übersprungen. Aufruf: python3 -B -m unittest -v tests/browser/test_fragebogen_bekannt.py"""
import json
import os
import subprocess
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from test_ablaeufe import ROOT  # noqa: E402
import test_fragebogen_karten as karten  # noqa: E402

JANEIN = [{'text': 'Ja'}, {'text': 'Nein'}]
WEGE = [{'text': 'Per E-Mail, Passwort per SMS'}, {'text': 'Per E-Mail, Passwort ist Ihr Geburtsdatum'}, {'text': 'Per Brief'}]
BOGEN = {'titel': 'Aufnahmebogen', 'einleitung': 'Guten Tag, bitte beantworten Sie einige Fragen.', 'bausteine': [
    {'id': 'a', 'typ': 'text', 'frage': 'Haben Sie Allergien?'},
    {'id': 'rg', 'typ': 'auswahl', 'frage': 'Wie möchten Sie Ihre Rechnungen bekommen?', 'pflicht': True, 'optionen': WEGE, 'bekannt': 2, 'thema': 'rechnung'},
    {'id': 'mail', 'typ': 'email', 'frage': 'Ihre E-Mail-Adresse', 'pflicht': True, 'wenn': {'id': 'rg', 'wert': 0}},
    {'id': 'einw', 'typ': 'auswahl', 'frage': 'Dürfen wir Ihnen Unterlagen und Rechnungen per E-Mail schicken? (verschlüsselt)', 'hilfe': 'Freiwillig, jederzeit widerrufbar.',
     'optionen': JANEIN, 'bekannt': 0, 'thema': 'email'},
    {'id': 'einwsms', 'typ': 'auswahl', 'frage': 'Dürfen wir Ihnen Nachrichten per SMS schicken, z. B. wenn Ihr Rezept fertig ist?', 'optionen': JANEIN, 'bekannt': 0,
     'thema': 'sms'},
    {'id': 'einwerin', 'typ': 'auswahl', 'frage': 'Dürfen wir Sie per SMS oder E-Mail an Termine und Vorsorge erinnern?', 'optionen': JANEIN},
    {'id': 'u', 'typ': 'text', 'frage': 'Möchten Sie uns noch etwas sagen?'}],
    'sprachen': {'ar': {'titel': 'استمارة', 'einleitung': '', 'bausteine': {'einw': {'frage': 'هل يجوز لنا إرسال المستندات إليك بالبريد الإلكتروني؟', 'optionen': ['نعم', 'لا']}}}}}


def setUpModule():
    if not karten.sync_playwright:
        raise karten.unittest.SkipTest('Playwright fehlt')


class Bekannt(karten.unittest.TestCase):
    setUpClass = classmethod(karten.Karten.setUpClass.__func__)
    tearDownClass = classmethod(karten.Karten.tearDownClass.__func__)
    beginnen, passt = karten.Karten.beginnen, karten.Karten.passt

    def bild(self, pg, name):
        if os.environ.get('BEKANNT_BILDER'):
            pg.wait_for_timeout(250)
            pg.screenshot(path=f'{os.environ["BEKANNT_BILDER"]}/{name}.png')

    def bogen(self, breite=390, hoehe=844, bogen=None, **mehr):
        return karten.Karten.bogen(self, breite, hoehe, bogen=bogen or BOGEN, **mehr)

    def weiter(self, pg):
        pg.locator('.unten .haupt').click()

    def bis_zeilen(self, pg):
        self.beginnen(pg)
        pg.locator('h2', has_text='Allergien').wait_for()
        self.weiter(pg)
        pg.locator('.bekannt').wait_for()

    def zeilen(self, pg):
        return [z.inner_text() for z in pg.locator('.bekannt .was').all()]

    def aendern(self, pg, nr):
        """„Ändern“ antippen und warten, bis die Antworten auf Tippen hören (Schutz vor dem Doppeltipp)."""
        pg.locator('.aendern').nth(nr).click()
        pg.locator('.option').first.wait_for()
        pg.wait_for_timeout(550)

    def frage(self, pg, text):
        pg.locator('h2', has_text=text).wait_for()

    def test_ein_bildschirm_ohne_klick(self):
        for name, breite, hoehe, gross in (('handy', 390, 844, False), ('handy-grosse-schrift', 390, 844, True), ('ipad-hoch', 820, 1180, False), ('ipad-quer', 1180, 820, False)):
            with self.subTest(name):
                pg = self.bogen(breite, hoehe, gross=gross)
                self.bis_zeilen(pg)
                self.assertEqual(self.zeilen(pg), ['Rechnungen: Per Brief', 'Unterlagen und Rechnungen per E-Mail: Ja', 'Nachrichten per SMS: Ja'])
                self.assertIn('Frage 2–4 von 6', pg.locator('.kopf small').inner_text())
                self.assertIn('Dürfen wir Ihnen Unterlagen und Rechnungen per E-Mail schicken?', pg.locator('.bekannt').inner_text())
                for k in pg.locator('.aendern').all():
                    kasten = k.bounding_box()
                    self.assertGreaterEqual(min(kasten['width'], kasten['height']), 44)
                self.passt(pg)
                self.bild(pg, f'{name}-stand')
                self.weiter(pg)
                self.frage(pg, 'Termine und Vorsorge')                          # „nein“ und offen: normale Frage, nichts vorgewählt
                self.assertEqual(pg.locator('.option[aria-pressed=true]').count(), 0)
                pg.locator('.unten .zweit').click()
                self.assertEqual(len(self.zeilen(pg)), 3)
                pg.locator('.unten .zweit').click()
                self.frage(pg, 'Allergien')
                self.weiter(pg)
                self.weiter(pg)
                pg.locator('.option').first.click()
                self.frage(pg, 'noch etwas sagen')
                self.weiter(pg)
                pg.locator('.pruef').wait_for()
                text = pg.locator('.pruef').inner_text()
                self.assertEqual(text.count('(bestätigt)'), 3)
                self.assertIn('Per Brief (bestätigt)', text)
                self.bild(pg, f'{name}-uebersicht')
                self.assertEqual(self.fehler, [])

    def test_aendern(self):
        pg = self.bogen()
        self.bis_zeilen(pg)
        self.assertEqual(pg.locator('.aendern').nth(1).get_attribute('aria-label'), 'Ändern: Unterlagen und Rechnungen per E-Mail')
        self.aendern(pg, 1)
        self.frage(pg, 'per E-Mail schicken')
        self.bild(pg, 'handy-aendern')
        self.assertEqual(pg.locator('.option[aria-pressed=true]').inner_text(), 'Ja')
        pg.locator('.unten .zweit').click()                                     # nur angesehen: bleibt bestätigt
        self.assertEqual(len(self.zeilen(pg)), 3)
        self.aendern(pg, 1)
        pg.locator('.option').nth(1).click()
        pg.locator('.bekannt').wait_for()                                       # zurück zu den übrigen Punkten
        self.assertEqual(self.zeilen(pg), ['Rechnungen: Per Brief', 'Unterlagen und Rechnungen per E-Mail: Nein', 'Nachrichten per SMS: Ja'])
        # Anderer Rechnungsweg: Die Adresse wird gefragt, nie gezeigt
        self.aendern(pg, 0)
        pg.locator('.option').nth(0).click()
        self.frage(pg, 'Ihre E-Mail-Adresse')
        self.assertEqual(pg.locator('input[type=email]').input_value(), '')
        self.weiter(pg)
        pg.locator('.fehler').wait_for()                                        # Pflicht bleibt Pflicht
        pg.locator('input[type=email]').fill('max@example.org')
        self.weiter(pg)
        pg.locator('.bekannt').wait_for()
        self.assertEqual(self.zeilen(pg), ['Unterlagen und Rechnungen per E-Mail: Nein', 'Nachrichten per SMS: Ja'])
        self.weiter(pg)
        self.weiter(pg)
        self.frage(pg, 'noch etwas sagen')
        self.weiter(pg)
        text = pg.locator('.pruef').inner_text()
        self.assertEqual(text.count('(bestätigt)'), 1)
        pg.locator('.pruef .zeile', has_text='per SMS schicken').click()        # aus der Übersicht gleich zur Frage
        self.frage(pg, 'per SMS schicken')
        self.assertEqual(self.fehler, [])

    def test_ein_punkt_und_aelteres_paket(self):
        """Ein einzelner Punkt: nach „Ändern“ geht es gleich weiter. Unsinnige Nummern zeigen einfach die Frage."""
        eins = [BOGEN['bausteine'][3], BOGEN['bausteine'][6]]
        pg = self.bogen(bogen=dict(BOGEN, bausteine=eins))
        self.beginnen(pg)
        self.assertEqual(self.zeilen(pg), ['Unterlagen und Rechnungen per E-Mail: Ja'])
        self.aendern(pg, 0)
        pg.locator('.option').nth(1).click()
        self.frage(pg, 'noch etwas sagen')
        for falsch in (7, '0', None):
            pg = self.bogen(bogen=dict(BOGEN, bausteine=[dict(eins[0], bekannt=falsch), eins[1]]))
            self.beginnen(pg)
            self.frage(pg, 'per E-Mail schicken')
            self.assertEqual(pg.locator('.option[aria-pressed=true]').count(), 0)
        ohne = dict(eins[0], frage='Rechnungen und SMS?')
        del ohne['thema']
        pg = self.bogen(bogen=dict(BOGEN, bausteine=[ohne]))
        self.beginnen(pg)
        self.assertEqual(self.zeilen(pg), ['Rechnungen und SMS?: Ja'])

    def test_sammelbogen_widerspruch(self):
        """Zweimal dieselbe Frage: Wer die zweite ändert, bekommt die erste noch einmal gestellt – nie „Ja“ und „Nein“ nebeneinander."""
        einw = dict(BOGEN['bausteine'][3], pflicht=True)
        pg = self.bogen(bogen=dict(BOGEN, bausteine=[einw, {'id': 'teil2', 'typ': 'info', 'frage': 'Zweiter Bogen', 'text': ''}, dict(einw, id='einw2')]))
        self.beginnen(pg)
        self.weiter(pg)
        self.frage(pg, 'Zweiter Bogen')
        self.weiter(pg)
        self.aendern(pg, 0)
        pg.locator('.option').nth(1).click()
        pg.locator('.pruef').wait_for()
        self.assertNotIn('bestätigt', pg.locator('.pruef').inner_text())
        self.weiter(pg)
        pg.locator('.fehler', has_text='').first.wait_for()
        self.assertEqual(pg.locator('.option[aria-pressed=true]').count(), 0)
        self.assertEqual(self.fehler, [])

    def test_doppeltipp(self):
        """Zwei Tipps auf „Ändern“: Der zweite trifft die Antwort an derselben Stelle und darf nichts ändern."""
        kurz = dict(BOGEN['bausteine'][3], frage='Unterlagen per E-Mail?', hilfe='')
        for bogen in (BOGEN, dict(BOGEN, bausteine=[BOGEN['bausteine'][0], kurz, BOGEN['bausteine'][4]])):
            for breite, hoehe in ((390, 844), (820, 1180)):
                for nr in (0, 1):
                    with self.subTest(breite=breite, nr=nr, punkte=len(bogen['bausteine'])):
                        pg = self.bogen(breite, hoehe, bogen=bogen)
                        self.bis_zeilen(pg)
                        vorher = self.zeilen(pg)
                        k = pg.locator('.aendern').nth(nr).bounding_box()
                        x, y = k['x'] + k['width'] / 2, k['y'] + k['height'] / 2
                        pg.mouse.click(x, y)
                        pg.wait_for_timeout(150)
                        pg.mouse.click(x, y)
                        pg.wait_for_timeout(600)
                        self.assertEqual(pg.locator('.bekannt').count(), 0)
                        pg.locator('.unten .zweit').click()
                        self.assertEqual(self.zeilen(pg), vorher)

    def test_zwei_bedeutungen(self):
        """„E-Mail und SMS“ in einer Frage, E-Mail noch einmal einzeln: Wer dort „Nein“ sagt, wird die erste noch einmal gefragt."""
        beides = dict(BOGEN['bausteine'][3], id='c', frage='E-Mails und SMS?', hilfe='', thema='email sms')
        pg = self.bogen(bogen=dict(BOGEN, bausteine=[beides, BOGEN['bausteine'][3]]))
        self.beginnen(pg)
        self.assertEqual(self.zeilen(pg)[0], 'E-Mails und SMS?: Ja')
        self.aendern(pg, 1)
        pg.locator('.option').nth(1).click()
        pg.locator('.pruef').wait_for()
        self.assertNotIn('Ja', pg.locator('.pruef').inner_text())

    def test_leeres_sonstiges(self):
        pg = self.bogen(bogen=dict(BOGEN, bausteine=[dict(BOGEN['bausteine'][3], sonstiges=True)]))
        self.beginnen(pg)
        self.aendern(pg, 0)
        pg.locator('.option', has_text='Sonstiges').click()
        pg.wait_for_timeout(900)
        pg.locator('.unten .zweit').click()
        self.assertEqual(self.zeilen(pg), ['Unterlagen und Rechnungen per E-Mail: Ja'])
        self.weiter(pg)
        self.assertIn('Ja (bestätigt)', pg.locator('.pruef').inner_text())

    def test_zwischenstand_einer_aelteren_seite(self):
        """Angefangen, bevor der Briefkasten aktualisiert wurde: Das gemerkte „Nein“ hat der Patient selbst gegeben und bleibt."""
        neu = (ROOT / 'briefkasten/public/formular.js').read_text(encoding='utf-8')
        alt = neu.replace('function istBekannt(b) {', 'function istBekannt(b) { return false;')
        alt = alt.replace('offen: Object.keys(z.offen).length ? z.offen : undefined, ', '')
        self.assertNotIn('offen: Object', alt)
        self.assertIn('{ return false;', alt)
        kontext = self.browser.new_context(viewport={'width': 390, 'height': 844}, screen={'width': 390, 'height': 844}, has_touch=True, is_mobile=True)
        self.addCleanup(kontext.close)
        pg = kontext.new_page()
        pg.set_default_timeout(6000)
        antwort = {'praxis': 'Praxis Dr. med. Erika Beispiel', 'bogen': BOGEN, 'schluessel': karten.SCHLUESSEL, 'ticket': 'x', 'bits': 1, 'ablauf': 2000000000}
        pg.route('**/oeffnen', lambda r: r.fulfill(status=200, content_type='application/json', body=json.dumps(antwort)))
        pg.route('**/formular.js*', lambda r: r.fulfill(status=200, content_type='text/javascript', body=alt))
        pg.goto(f'http://127.0.0.1:{self.ports["bk"]}/f/{"A" * 22}#{karten.ABDRUCK}', wait_until='networkidle')
        self.beginnen(pg)
        self.weiter(pg)
        self.frage(pg, 'Ihre Rechnungen')
        pg.locator('.option').nth(2).click()
        self.frage(pg, 'per E-Mail schicken')
        pg.locator('.option').nth(1).click()
        self.frage(pg, 'per SMS schicken')
        pg.wait_for_timeout(900)
        pg.unroute('**/formular.js*')
        pg.on('dialog', lambda d: d.accept())
        pg.reload(wait_until='networkidle')
        pg.locator('input[type=date]').fill('1970-04-01')
        self.weiter(pg)
        pg.locator('.bekannt').wait_for()
        self.assertEqual(self.zeilen(pg), ['Rechnungen: Per Brief', 'Unterlagen und Rechnungen per E-Mail: Nein', 'Nachrichten per SMS: Ja'])

    def test_arabisch(self):
        pg = self.bogen()
        pg.locator('.sprachen button').nth(1).click()
        self.beginnen(pg)
        self.weiter(pg)
        pg.locator('.bekannt').wait_for()
        self.assertEqual(pg.locator('main').get_attribute('dir'), 'rtl')
        self.assertEqual(self.zeilen(pg)[1], 'المستندات والفواتير عبر البريد الإلكتروني: نعم')
        zeile, knopf = pg.locator('.bekannt li').nth(1).bounding_box(), pg.locator('.aendern').nth(1).bounding_box()
        self.assertLess(knopf['x'] + knopf['width'] / 2, zeile['x'] + zeile['width'] / 2)
        self.passt(pg)
        self.bild(pg, 'handy-arabisch')

    def test_verrechnungsstelle(self):
        """PVS schon eingewilligt: nur der Zustand, weder Text noch Unterschrift; „Ändern“ zeigt beides, „Doch nicht ändern“ nimmt es zurück."""
        pvs = [{'id': 'a', 'typ': 'text', 'frage': 'Haben Sie Allergien?'},
               {'id': 'pvsinfo', 'typ': 'info', 'frage': 'Einwilligung in die Abrechnung', 'text': 'Erfundener Text der Beispiel PVS.', 'zu': 'pvs'},
               {'id': 'pvs', 'typ': 'janein', 'frage': 'Ich willige in die Abrechnung über die Beispiel PVS ein.', 'pflicht': True, 'bekannt': 'ja', 'thema': 'abrechnung'},
               {'id': 'pvssign', 'typ': 'unterschrift', 'frage': 'Unterschrift zur PVS', 'pflicht': True, 'wenn': {'id': 'pvs', 'wert': 'ja'}, 'zu': 'pvs'},
               {'id': 'u', 'typ': 'text', 'frage': 'Möchten Sie uns noch etwas sagen?'}]
        pg = self.bogen(bogen=dict(BOGEN, bausteine=pvs))
        self.bis_zeilen(pg)
        self.assertEqual(self.zeilen(pg), ['Abrechnung über die PVS: Ja'])
        self.assertNotIn('Erfundener Text', pg.locator('main').inner_text())
        self.bild(pg, 'handy-pvs-bekannt')
        self.weiter(pg)
        self.frage(pg, 'noch etwas sagen')
        self.weiter(pg)
        text = pg.locator('.pruef').inner_text()
        self.assertIn('(bestätigt)', text)
        self.assertNotIn('Unterschrift zur PVS', text)
        pg.locator('.unten .zweit').click()
        self.frage(pg, 'noch etwas sagen')
        pg.locator('.unten .zweit').click()
        pg.locator('.aendern').first.click()
        pg.get_by_text('Erfundener Text der Beispiel PVS.').wait_for()           # der Text steht wieder da
        self.bild(pg, 'handy-pvs-aendern')
        self.weiter(pg)
        self.frage(pg, 'Ich willige in die Abrechnung')
        pg.wait_for_timeout(550)
        pg.locator('.option', has_text='Ja').first.click()
        self.frage(pg, 'Unterschrift zur PVS')
        self.weiter(pg)
        pg.locator('.fehler').wait_for()                                          # neu erklärt: nur mit Unterschrift
        # „Nein“ braucht keine
        pg.locator('.unten .zweit').click()
        pg.locator('.aendern').first.click()
        pg.get_by_text('Erfundener Text der Beispiel PVS.').wait_for()
        self.weiter(pg)
        self.frage(pg, 'Ich willige in die Abrechnung')
        self.assertEqual(pg.locator('.option[aria-pressed=true]').count(), 0)     # neu gefragt, nichts vorgewählt
        pg.wait_for_timeout(550)
        pg.locator('.option', has_text='Nein').first.click()
        self.frage(pg, 'noch etwas sagen')
        self.weiter(pg)
        self.assertNotIn('bestätigt', pg.locator('.pruef').inner_text())
        self.assertEqual(self.fehler, [])

    def test_gesendet_und_gemerkt(self):
        """Was wirklich im Paket steht (echter Schlüssel, entschlüsselt mit Node), samt Weitermachen nach dem Neuladen am Handy."""
        js = ("const c = require('crypto').webcrypto; (async () => { const k = await c.subtle.generateKey({name: 'ECDH', namedCurve: 'P-256'}, true, ['deriveBits']);"
              "const b = async (f, s) => Buffer.from(await c.subtle.exportKey(f, s)).toString('base64');"
              "const f = require(process.argv[1]); const s = await b('spki', k.publicKey); "
              "console.log(JSON.stringify({s, p: await b('pkcs8', k.privateKey), a: await f.abdruck(s)})); })()")
        formular = str(ROOT / 'briefkasten/public/formular.js')
        paar = json.loads(subprocess.run(['node', '-e', js, formular], capture_output=True, text=True, check=True).stdout)
        kontext = self.browser.new_context(viewport={'width': 390, 'height': 844}, screen={'width': 390, 'height': 844}, has_touch=True, is_mobile=True)
        self.addCleanup(kontext.close)
        pg = kontext.new_page()
        pg.set_default_timeout(6000)
        gesendet = []
        antwort = {'praxis': 'Praxis Dr. med. Erika Beispiel', 'bogen': BOGEN, 'schluessel': paar['s'], 'ticket': 'x', 'bits': 1, 'ablauf': 2000000000}
        pg.route('**/oeffnen', lambda r: r.fulfill(status=200, content_type='application/json', body=json.dumps(antwort)))
        pg.route('**/senden', lambda r: (gesendet.append(json.loads(r.request.post_data)), r.fulfill(status=200, content_type='application/json', body='{"ok": true}')))
        ort = f'http://127.0.0.1:{self.ports["bk"]}/f/{"A" * 22}#{paar["a"]}'
        pg.goto(ort, wait_until='networkidle')
        self.bis_zeilen(pg)
        self.aendern(pg, 2)                                   # SMS: bewusst noch einmal „Ja“
        pg.locator('.option').nth(0).click()
        pg.locator('.bekannt').wait_for()
        pg.locator('.merken:not([hidden])').wait_for()
        pg.wait_for_timeout(600)
        pg.on('dialog', lambda d: d.accept())
        pg.reload(wait_until='networkidle')
        pg.locator('input[type=date]').fill('1970-04-01')
        self.weiter(pg)
        pg.locator('.bekannt').wait_for()
        self.assertEqual(len(self.zeilen(pg)), 3)
        self.weiter(pg)
        self.weiter(pg)
        self.frage(pg, 'noch etwas sagen')
        self.weiter(pg)
        self.assertEqual(pg.locator('.pruef').inner_text().count('(bestätigt)'), 2)
        self.weiter(pg)
        pg.locator('.fertig').wait_for()
        auf = ("const c = require('crypto').webcrypto, [p, k, id] = [JSON.parse(process.argv[1]), Buffer.from(process.argv[2], 'base64'), process.argv[3]], "
              "v = x => Buffer.from(x, 'base64'), i = Buffer.from('praxisherz-fragebogen-v1');"
               "(async () => { const s = await c.subtle.importKey('pkcs8', k, {name: 'ECDH', namedCurve: 'P-256'}, false, ['deriveBits']); "
               "const o = await c.subtle.importKey('raw', v(p.epk), {name: 'ECDH', namedCurve: 'P-256'}, false, []);"
               "const g = await c.subtle.importKey('raw', await c.subtle.deriveBits({name: 'ECDH', public: o}, s, 256), 'HKDF', false, ['deriveKey']);"
               "const a = await c.subtle.deriveKey({name: 'HKDF', hash: 'SHA-256', salt: v(p.epk), info: i}, g, {name: 'AES-GCM', length: 256}, false, ['decrypt']);"
               "console.log(Buffer.from(await c.subtle.decrypt({name: 'AES-GCM', iv: v(p.iv), additionalData: Buffer.from('praxisherz-fragebogen-v1|' + id)}, a, "
               "v(p.ct))).toString()); })()")
        lauf = subprocess.run(['node', '-e', auf, json.dumps(gesendet[0]['paket']), paar['p'], 'A' * 22], capture_output=True, text=True, check=False)
        self.assertEqual(lauf.returncode, 0, lauf.stderr)
        inhalt = json.loads(lauf.stdout)
        self.assertEqual(inhalt['antworten'], {'rg': 2, 'einw': 0, 'einwsms': 0})
        self.assertEqual(inhalt['bestaetigt'], ['rg', 'einw'])


if __name__ == '__main__':
    karten.unittest.main()
