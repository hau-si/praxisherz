"""Seite hinter dem Link aus der Termin-SMS (Plugin ab 0.18.0) im echten Browser: Tag und Uhrzeit, Verschieben, Warnung, Frist, Vorbereitung, Handykalender, neue Zeit nach
einer Absage der Praxis, Zurück-Taste, Tastatur, ungültiger Code. Aufbau wie test_termin_homepage.py (nachgebautes WordPress mit eigener MariaDB); ohne Playwright, Browser oder
MariaDB übersprungen. BILDER=<Ordner> legt Bilder ab. Nur erfundene Praxis, Zeiten und Personen. Angezeigtes Jetzt: Dienstag, 12.01.2027, 08:12 Uhr."""
import datetime
import json
import re
import sys
import unittest
import urllib.request
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import test_termin_homepage as basis

BEISPIEL = json.loads((basis.TESTS / 'termin-link-beispiel.json').read_text(encoding='utf-8'))
Z64 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_'
CODE = 'AbCdEfGhIjKlMnOpQrSt-_'


def link(wann, nr=3, neu=False, code=CODE):
    """So baut der Kalender den Link."""
    w = int(datetime.datetime.fromisoformat(wann + ':00+01:00').timestamp() - 1735689600) // 300 % 64 ** 3
    return f'/?pt#{code}{Z64[w // 4096]}{Z64[w // 64 % 64]}{Z64[w % 64]}{Z64[nr]}' + ('n' if neu else '')


def alle(*links):
    """Ein Code für alle Termine eines Zettels (ab 0.26.0)."""
    return '/?pt#' + '.'.join(x[len('/?pt#'):] for x in links)


def glatt(text):
    return re.sub(r'\s+', ' ', text).strip()


@unittest.skipUnless(basis.sync_playwright, 'Playwright fehlt')
class Link(basis.Akuttermin):
    def einrichten(self, zeiten=basis.ZEITEN, texte=None, buchen=True, arten=('rezept', 'ueberweisung', 'sonstiges'), zeigen=True, **regel):
        t = json.loads(json.dumps(BEISPIEL['texte']))
        t['regeln']['3'].update(regel)
        return self.angebot(zeiten, buchen, arten, zeigen=zeigen, texte={**basis.TEXTE, **t, **(texte or {})})

    def oeffnen(self, pfad, breite=390, falsch=0, **mehr):
        """Uhr des Geräts auf das angezeigte Jetzt; verschlüsselte Pakete im Klartext mitlesen, Verstöße gegen die Regeln der Seite (CSP) sammeln.
        falsch = um so viele Sekunden geht die Uhr des Geräts vor."""
        neu = self.browser.new_context
        anfang = f"""(() => {{ const D = Date, d = {(basis.ANZEIGE + falsch) * 1000} - D.now(); window.Date = class extends D {{
                constructor(...a) {{ if (a.length) super(...a); else super(D.now() + d); }}
                static now() {{ return D.now() + d; }} }};
            window.klar = []; const e = SubtleCrypto.prototype.encrypt;
            SubtleCrypto.prototype.encrypt = function (a, k, x) {{ klar.push(new TextDecoder().decode(x)); return e.call(this, a, k, x); }}; }})()"""

        def kontext(**k):
            c = neu(**k)
            c.add_init_script(anfang)
            return c
        self.browser.new_context = kontext
        try:
            s = self.seite(pfad, breite, **mehr)
        finally:
            del self.browser.new_context
        self.konsole = []
        s.on('console', lambda m: self.konsole.append(m.text) if m.type == 'error' else None)
        return s

    def schliessen(self):
        """Mitten im Test: Läuft noch ein Abruf, darf die Seite nicht unter ihm verschwinden."""
        for s in self.kontext.pages:
            s.unroute_all(behavior='wait')
        self.kontext.close()

    def pakete(self, s):
        return [{k: v for k, v in json.loads(x).items() if k != 'fuell'} for x in s.evaluate('klar')]

    def gesendet(self):
        return [u for u in self.adressen if u.endswith('/v1/termin')]

    def handlich(self, s):
        self.assertTrue(s.evaluate('document.documentElement.scrollWidth <= innerWidth'))
        klein = s.evaluate("""[...document.querySelectorAll('.ph-absage button, .ph-absage a')].filter(e => e.getClientRects().length && e.getBoundingClientRect().height < 43.5)
            .map(e => e.className + ' ' + e.textContent)""")
        self.assertEqual(klein, [], 'Tasten mindestens 44 px hoch')

    def ueberschrift(self, s, text):
        basis.expect(s.locator('h1:visible')).to_have_text(re.compile('^' + re.escape(text).replace(r'\ ', r'\s') + '$'), timeout=30000)

    def test_verschieben(self):
        for breite in (390, 1280):
            with self.subTest(breite=breite):
                self.setUp()
                self.einrichten()
                # eigene Zeit steht noch in der Liste: Sie wird nicht angeboten
                s = self.oeffnen(link('2027-01-13T10:40'), breite)
                self.ueberschrift(s, 'Ihr Termin')
                basis.expect(s.locator('.ph-l-wann')).to_have_text(re.compile(r'Mittwoch, 13\. Januar um 10:40\sUhr'))
                basis.expect(s.locator('.ph-t-vorb')).to_have_text('Bitte nüchtern kommen.')
                andere = s.get_by_role('button', name='Andere Zeit wählen')
                basis.expect(andere).to_be_enabled()
                self.assertIn('gilt unsere letzte SMS.', s.locator('main').inner_text())
                self.assertEqual(s.locator('.ph-l-fuss a').get_attribute('href'), 'tel:03023125100')
                self.handlich(s)
                self.bild(s, f'1-termin-{breite}')
                andere.click()
                self.ueberschrift(s, 'Neue Zeit wählen')
                self.assertIn('Ihr Termin bis jetzt: Mittwoch, 13. Januar um 10:40 Uhr', glatt(s.locator('main').inner_text()))
                basis.expect(s.locator('.ph-t-naechster')).to_contain_text('heute, 10:25')
                self.handlich(s)
                self.bild(s, f'3-neue-zeit-{breite}')
                s.get_by_role('button', name='Mittwoch, 13. Januar, 08:25 Uhr').click()
                self.ueberschrift(s, 'Termin verschieben?')
                self.assertIn('Neu: Mittwoch, 13. Januar um 08:25 Uhr Bisher: Mittwoch, 13. Januar um 10:40 Uhr', glatt(s.locator('main').inner_text()))
                self.handlich(s)
                self.bild(s, f'4-bestaetigen-{breite}')
                self.assertEqual(self.gesendet(), [], 'bis hier nichts verschickt')
                s.get_by_role('button', name='Auf diese Zeit verschieben').click()
                self.ueberschrift(s, 'Wir haben Ihren Wunsch bekommen.')
                self.assertIn('Die neue Zeit gilt, sobald unsere SMS da ist. Bis dahin gilt Ihr Termin wie bisher.', s.locator('main').inner_text())
                self.assertEqual(s.get_by_role('button', name='In den Handykalender').count(), 0, 'erst die SMS gilt')
                self.bild(s, f'5-ergebnis-{breite}')
                p = self.pakete(s)
                self.assertEqual(len(p), 1)
                self.assertEqual(list(p[0]), list(BEISPIEL['verschieben']))
                a = self.angebot([])
                self.assertEqual([(x['buchung'], x['platz']) for x in a['pakete']], [(p[0]['buchung'], p[0]['platz'])], 'für den Webspace eine gewöhnliche Buchung')
                self.assertEqual({**p[0], 'buchung': '', 'platz': ''}, {'art': 'verschieben', 'buchung': '', 'platz': '', 'code': CODE,
                    'von': int(datetime.datetime.fromisoformat('2027-01-13T10:40:00+01:00').timestamp())})
                basis.expect(s).to_have_url(self.url + '/?pt')
                self.assertEqual([u for u in self.adressen if 'AbCdEf' in u.split('#')[0]], [], 'Code nie an den Webserver')
                self.assertEqual(self.konsole, [], 'keine Verstöße gegen die Regeln der Seite')
                s.get_by_role('button', name='Fertig').click()
                s.wait_for_url(self.url + '/')
                self.tearDown()
        self.kontext = None

    def test_eigene_zeit_fehlt(self):
        self.einrichten()
        s = self.oeffnen(link('2027-01-13T08:25'))
        s.get_by_role('button', name='Andere Zeit wählen').click()
        basis.expect(s.get_by_role('button', name='Mittwoch, 13. Januar, 08:15 Uhr')).to_be_visible()
        self.assertEqual(s.get_by_role('button', name='Mittwoch, 13. Januar, 08:25 Uhr').count(), 0)

    def test_warnung(self):
        for breite in (390, 1280):
            with self.subTest(breite=breite):
                self.setUp()
                self.einrichten(texte={'vermerk': True}, vor='')
                s = self.oeffnen(link('2027-01-13T08:10'), breite)
                s.get_by_role('button', name='Andere Zeit wählen').click()
                self.ueberschrift(s, 'Können Sie doch kommen?')
                text = glatt(s.locator('main').inner_text())
                self.assertIn('Das führt zu Ausfällen in der Praxis. Können Sie doch kommen? Danke!', text)
                self.assertIn('Kurzfristige Änderungen vermerken wir in der Praxis.', text)
                knoepfe = s.locator('.ph-t-tasten > *')
                self.assertEqual([glatt(x) for x in knoepfe.all_inner_texts()], ['Termin behalten', 'Trotzdem verschieben', 'Ich bin krank – Praxis anrufen'])
                self.assertEqual(knoepfe.nth(2).get_attribute('href'), 'tel:03023125100')
                self.handlich(s)
                self.bild(s, f'2-warnung-{breite}')
                knoepfe.nth(0).click()
                self.ueberschrift(s, 'Ihr Termin')
                s.get_by_role('button', name='Absagen', exact=True).click()
                s.get_by_role('button', name='Trotzdem absagen').click()
                self.ueberschrift(s, 'Möchten Sie den Termin am Mittwoch, 13. Januar um 08:10 Uhr absagen?')
                self.bild(s, f'6-absagen-{breite}')
                # Zurück-Taste: eine Ansicht nach der anderen, nichts wird verschickt
                s.go_back()
                self.ueberschrift(s, 'Können Sie doch kommen?')
                s.go_back()
                self.ueberschrift(s, 'Ihr Termin')
                s.get_by_role('button', name='Absagen', exact=True).click()
                s.get_by_role('button', name='Trotzdem absagen').click()
                self.assertEqual(self.gesendet(), [])
                s.get_by_role('button', name='Ja, absagen').click()
                self.ueberschrift(s, 'Danke. Falls der Termin noch bestand, ist er abgesagt.')
                self.bild(s, f'7-abgesagt-{breite}')
                p = self.pakete(s)
                self.assertEqual([(x['art'], x['code']) for x in p], [('absage', CODE)])
                self.assertEqual([x['platz'] for x in self.angebot([])['pakete']], [''])
                basis.expect(s).to_have_url(self.url + '/?pt')
                self.tearDown()
        self.kontext = None

    def test_eigener_text_und_ohne_warnung(self):
        self.einrichten(texte={'vermerk': False}, text='Bitte sagen Sie früh Bescheid.', vor='')
        s = self.oeffnen(link('2027-01-13T08:10'))
        s.get_by_role('button', name='Absagen', exact=True).click()
        basis.expect(s.locator('.ph-l-satz')).to_have_text('Bitte sagen Sie früh Bescheid.')
        self.assertNotIn('vermerken', s.locator('main').inner_text())
        # genau 24 Stunden und mehr vorher: keine Rückfrage
        with s.expect_navigation(wait_until='load'):
            s.evaluate(f"location.hash = '{link('2027-01-13T08:15')[4:]}'")
        s.get_by_role('button', name='Absagen', exact=True).click()
        self.ueberschrift(s, 'Möchten Sie den Termin am Mittwoch, 13. Januar um 08:15 Uhr absagen?')
        s.get_by_role('button', name='Nein, behalten').click()
        self.ueberschrift(s, 'Ihr Termin')

    def test_frist_nicht_erlaubt_vorbei(self):
        self.einrichten(vor='')
        nicht = 'Andere Zeit? Bitte rufen Sie uns an.'
        for pfad, geht in ((link('2027-01-12T09:15'), True), (link('2027-01-12T09:10'), False),
                           (link('2027-01-20T09:10', 5), False), (link('2027-01-20T09:10', 9), False), (link('2027-01-20T09:10', 0), False)):
            with self.subTest(pfad=pfad):
                s = self.oeffnen(pfad)
                basis.expect(s.get_by_role('button', name='Andere Zeit wählen') if geht else s.get_by_text(nicht)).to_be_visible()
                self.assertEqual(s.get_by_text(nicht).is_visible(), not geht)
                basis.expect(s.get_by_role('button', name='Absagen', exact=True)).to_be_enabled()
                if pfad == link('2027-01-20T09:10', 5):       # die Praxis ruft an
                    self.ueberschrift(s, 'Wir rufen Sie an')
                    basis.expect(s.locator('.ph-l-wann')).to_have_text(re.compile(r'Mittwoch, 20\. Januar ab 09:10\sUhr'))
                    self.bild(s, '8-telefontermin-390')
                self.schliessen()
        s = self.oeffnen(link('2027-01-12T08:10'))
        self.ueberschrift(s, 'Dieser Termin ist vorbei.')
        self.assertEqual(s.locator('button:visible').count(), 0)
        basis.expect(s.locator('.ph-l-fuss a')).to_be_visible()
        self.bild(s, '9-vorbei-390')
        self.schliessen()
        # älterer Praxisserver: Tag, Uhrzeit, Absagen und Handykalender gehen, Verschieben nicht
        self.angebot()
        s = self.oeffnen(link('2027-01-20T09:10'))
        basis.expect(s.get_by_text(nicht)).to_be_visible()
        basis.expect(s.locator('.ph-l-wann')).to_contain_text('Mittwoch, 20. Januar um 09:10')
        s.get_by_role('button', name='Absagen', exact=True).click()
        self.ueberschrift(s, 'Möchten Sie den Termin am Mittwoch, 20. Januar um 09:10 Uhr absagen?')

    def test_akuttermin_und_anfrage_aus(self):
        """Den Link bekommen auch Termine, die das Team vergibt: Die Seite geht ohne Online-Anfrage und bei ausgeschaltetem Akuttermin."""
        self.einrichten([], buchen=False, arten=(), zeigen=False)
        s = self.oeffnen(link('2027-01-20T09:10'))
        basis.expect(s.locator('.ph-l-wann')).to_contain_text('Mittwoch, 20. Januar um 09:10')
        basis.expect(s.locator('.ph-l-fuss a')).to_have_attribute('href', 'tel:03023125100')
        s.get_by_role('button', name='Absagen', exact=True).click()
        s.get_by_role('button', name='Ja, absagen').click()
        self.ueberschrift(s, 'Danke. Falls der Termin noch bestand, ist er abgesagt.')
        self.assertEqual(len(self.angebot([])['pakete']), 1)
        self.schliessen()
        s = self.oeffnen(link('2027-01-12T11:00', neu=True))
        basis.expect(s.get_by_text('Online ist gerade nichts frei. Bitte rufen Sie uns an.')).to_be_visible()

    def test_nichts_frei_und_angehalten(self):
        for zeiten, buchen in (([], True), (basis.ZEITEN, False)):
            with self.subTest(buchen=buchen):
                self.einrichten(zeiten, buchen=buchen)
                s = self.oeffnen(link('2027-01-20T09:10'))
                s.get_by_role('button', name='Andere Zeit wählen').click()
                basis.expect(s.get_by_text('Gerade ist keine andere Zeit frei. Ihr Termin bleibt bestehen.')).to_be_visible()
                self.assertEqual([glatt(x) for x in s.locator('.ph-t-tasten > *').all_inner_texts()], ['Termin behalten', 'Absagen', 'Praxis anrufen'])
                self.handlich(s)
                self.schliessen()
        s = self.oeffnen(link('2027-01-20T09:10'))
        s.route(lambda u: u.endswith('/termin/frei'), lambda r: r.abort())
        s.reload()
        basis.expect(s.get_by_text('Andere Zeit? Bitte rufen Sie uns an.')).to_be_visible()
        s.get_by_role('button', name='Absagen', exact=True).click()
        s.get_by_role('button', name='Ja, absagen').click()
        basis.expect(s.get_by_text('Gerade nicht möglich, bitte rufen Sie uns an.')).to_be_visible()
        basis.expect(s.get_by_role('button', name='Ja, absagen')).to_be_enabled()
        self.schliessen()
        self.kontext = None

    def test_zeit_weg_und_ausgang_unbekannt(self):
        self.einrichten()
        s = self.oeffnen(link('2027-01-20T09:10'))
        s.get_by_role('button', name='Andere Zeit wählen').click()
        s.get_by_role('button', name='Diesen nehmen').click()
        # jemand anderes nimmt dieselbe Zeit
        self.assertEqual(self.php('buchen', '0123456789abcdef' * 2, self.platz(basis.ZEITEN[0])), 'ok')
        s.get_by_role('button', name='Auf diese Zeit verschieben').click()
        basis.expect(s.locator('.ph-t-meldung')).to_have_text('Diese Zeit ist gerade weg. Bitte wählen Sie eine andere.', timeout=30000)
        basis.expect(s.locator('.ph-t-naechster')).to_contain_text('heute, 10:35')
        # Antwort geht verloren: noch einmal mit derselben Kennung
        s.get_by_role('button', name='Diesen nehmen').click()
        def ziel(url):
            return url.endswith('/v1/termin')

        def verloren(route):
            route.fetch()
            route.abort()
        s.route(ziel, verloren)
        s.get_by_role('button', name='Auf diese Zeit verschieben').click()
        self.ueberschrift(s, 'Wir wissen nicht, ob es geklappt hat.')
        self.handlich(s)
        self.bild(s, '10-unklar-390')
        s.unroute(ziel)
        s.get_by_role('button', name='Noch einmal versuchen').click()
        self.ueberschrift(s, 'Wir haben Ihren Wunsch bekommen.')
        p = self.pakete(s)
        self.assertEqual(len({x['buchung'] for x in p[1:]}), 1)
        self.assertNotEqual(p[0]['buchung'], p[1]['buchung'], 'andere Zeit, andere Kennung')
        self.assertEqual(len(self.angebot([])['buchungen']), 2)
        self.konsole = []

    def platz(self, versatz):
        """Platz aus dem gerade geltenden Angebot zu dieser Verschiebung ab jetzt."""
        with urllib.request.urlopen(self.url + '/?rest_route=/praxisherz/v1/termin/frei', timeout=10) as r:
            frei = json.load(r)
        return min(frei['zeiten'], key=lambda z: abs(z['beginn'] - frei['jetzt'] - versatz))['platz']

    def test_nach_absage_der_praxis(self):
        """Nachtrag 18: Der Link aus der Absage führt gleich zu neuen Zeiten, auch wenn Patienten sonst nicht verschieben dürfen und ohne Warnung."""
        for breite, wann in ((390, '2027-01-12T11:00'), (1280, '2027-01-08T09:00')):       # noch nicht und schon vorbei
            with self.subTest(breite=breite):
                self.setUp()
                self.einrichten(v=False)
                s = self.oeffnen(link(wann, neu=True), breite)
                self.ueberschrift(s, 'Ihr Termin ist entfallen')
                basis.expect(s.get_by_text('Bitte wählen Sie eine neue Zeit.')).to_be_visible()
                text = glatt(s.locator('main').inner_text())
                self.assertIn('Haben Sie schon eine neue Zeit gewählt? Dann gilt unsere letzte SMS.', text)
                self.assertNotIn('bsagen', text)
                self.assertNotIn('nüchtern', text)
                self.handlich(s)
                self.bild(s, f'11-entfallen-{breite}')
                s.get_by_role('button', name='Diesen nehmen').click()
                self.ueberschrift(s, 'Diese Zeit nehmen?')
                s.go_back()
                self.ueberschrift(s, 'Ihr Termin ist entfallen')
                s.get_by_role('button', name='Diesen nehmen').click()
                self.bild(s, f'12-entfallen-bestaetigen-{breite}')
                s.get_by_role('button', name='Diese Zeit nehmen').click()
                self.ueberschrift(s, 'Wir haben Ihren Wunsch bekommen.')
                self.assertNotIn('wie bisher', s.locator('main').inner_text())
                p = self.pakete(s)
                self.assertEqual([list(x) for x in p], [list(BEISPIEL['verschieben'])], 'dasselbe Paket wie beim Verschieben')
                self.assertEqual(p[0]['von'], int(datetime.datetime.fromisoformat(wann + ':00+01:00').timestamp()))
                self.assertEqual(self.konsole, [])
                self.tearDown()
        self.kontext = None

    def test_nach_absage_nichts_frei(self):
        self.einrichten([])
        s = self.oeffnen(link('2027-01-12T11:00', neu=True))
        basis.expect(s.get_by_text('Online ist gerade nichts frei. Bitte rufen Sie uns an.')).to_be_visible()
        self.assertEqual([glatt(x) for x in s.locator('.ph-t-tasten > *').all_inner_texts()], ['030 23125100', 'Nachricht an die Praxis', 'Noch einmal versuchen'])
        self.assertEqual(s.get_by_role('link', name='Nachricht an die Praxis').get_attribute('href'), self.url + '/?anfrage=kontakt')
        self.handlich(s)
        self.bild(s, '13-entfallen-nichts-frei-390')
        self.einrichten()
        s.get_by_role('button', name='Noch einmal versuchen').click()
        basis.expect(s.get_by_role('button', name='Diesen nehmen')).to_be_visible()
        self.schliessen()
        # zu lange her, Terminart ohne öffentliche Zeiten: gleicher Weg zur Praxis
        for pfad, satz in ((link('2027-01-04T08:00', neu=True), 'Über diesen Link geht es nicht mehr. Bitte rufen Sie uns an.'),
                           (link('2027-01-12T11:00', 9, True), 'Online ist gerade nichts frei. Bitte rufen Sie uns an.')):
            s = self.oeffnen(pfad)
            basis.expect(s.get_by_text(satz)).to_be_visible()
            basis.expect(s.locator('.ph-t-tasten a.ph-t-haupt')).to_have_attribute('href', 'tel:03023125100')
            self.schliessen()
        s = self.oeffnen(link('2027-01-12T11:00', neu=True))
        s.route(lambda u: u.endswith('/termin/frei'), lambda r: r.abort())
        s.reload()
        basis.expect(s.get_by_text('Online gerade nicht möglich, bitte rufen Sie uns an.')).to_be_visible()
        self.schliessen()
        self.kontext = None

    def test_immer_dasselbe(self):
        """Gültiger und erfundener Code: gleicher Text in jeder Ansicht, gleich lange Sendung, gleiche Antwort."""
        laeufe = []
        for code in (CODE, 'ZzZzZzZzZzZzZzZzZzZzZz'):
            self.setUp()
            self.einrichten()
            s = self.oeffnen(link('2027-01-20T09:10', code=code))
            texte, laengen = [], []
            s.on('request', lambda r, laengen=laengen: laengen.append(len(json.loads(r.post_data)['ct'])) if r.url.endswith('/v1/termin') else None)
            for knopf in ('Andere Zeit wählen', 'Diesen nehmen', 'Auf diese Zeit verschieben'):
                k = s.get_by_role('button', name=knopf)
                basis.expect(k).to_be_enabled()
                texte.append(glatt(s.locator('main').inner_text()))
                k.click()
            self.ueberschrift(s, 'Wir haben Ihren Wunsch bekommen.')
            texte.append(glatt(s.locator('main').inner_text()))
            laeufe.append((texte, laengen))
            self.schliessen()
        self.assertEqual(laeufe[0], laeufe[1])
        self.assertEqual(laeufe[0][1], [10944])
        self.kontext = None

    def test_beschaedigter_link_und_neu_laden(self):
        """Zeichen hinter dem Link oder abgeschnitten: Der Code kommt trotzdem an. Neu geladen nach dem Ende: keine zweite Absage zu einem Termin, den die Seite nicht kennt."""
        self.einrichten()
        ganz = link('2027-01-20T09:10')
        s = self.oeffnen(ganz + '.')
        basis.expect(s.locator('.ph-l-wann')).to_contain_text('Mittwoch, 20. Januar um 09:10')
        self.schliessen()
        s = self.oeffnen(ganz[:-1])
        self.ueberschrift(s, 'Möchten Sie den Termin aus unserer SMS absagen?')
        s.get_by_role('button', name='Ja, absagen').click()
        basis.expect(s.get_by_text('Danke. Falls der Termin noch bestand, ist er abgesagt.')).to_be_visible(timeout=30000)
        self.assertEqual([x['code'] for x in self.pakete(s)], [CODE])
        s.reload()
        self.ueberschrift(s, 'Ihr Termin')
        basis.expect(s.get_by_text('Bitte öffnen Sie den Link aus unserer letzten SMS.')).to_be_visible()
        self.assertEqual(s.locator('button:visible').count(), 0)
        basis.expect(s.locator('.ph-l-fuss a')).to_be_visible()
        self.bild(s, '15-ohne-link-390')
        with s.expect_navigation(wait_until='load'):
            s.evaluate(f"location.hash = '{ganz[4:]}'")
        basis.expect(s.locator('.ph-l-wann')).to_contain_text('Mittwoch, 20. Januar um 09:10')

    ZWEI, DREI = 'BeispielBeispielBeispi', 'ZzZzZzZzZzZzZzZzZzZzZz'

    def zettel(self):
        return alle(link('2027-01-13T10:40'), link('2027-01-28T08:10', 0, code=self.ZWEI), link('2027-02-11T14:40', code=self.DREI))

    def zur_wahl(self, s):
        return [glatt(x) for x in s.locator('.ph-l-einer').all_inner_texts()]

    def test_mehrere_auswahl(self):
        """Zettel mit allen Terminen: erst wählen, dann alles wie beim einzelnen Link; ab dann geht nur der Code des gewählten Termins hinaus."""
        for breite in (320, 390, 768, 1440):
            with self.subTest(breite=breite):
                self.setUp()
                self.einrichten()
                s = self.oeffnen(self.zettel(), breite)
                self.ueberschrift(s, 'Welchen Termin?')
                self.assertEqual(self.zur_wahl(s), ['Mittwoch, 13. Januar um 10:40 Uhr', 'Donnerstag, 28. Januar um 08:10 Uhr', 'Donnerstag, 11. Februar um 14:40 Uhr'])
                self.assertIn('gilt unsere letzte SMS.', s.locator('main').inner_text())
                self.handlich(s)
                self.bild(s, f'20-auswahl-{breite}')
                # mit der Tastatur: erster Termin, zurück mit der Taste des Handys und mit der Taste der Seite
                s.locator('.ph-l-einer').first.focus()
                s.keyboard.press('Enter')
                self.ueberschrift(s, 'Ihr Termin')
                basis.expect(s.locator('.ph-l-wann')).to_contain_text('13. Januar um 10:40')
                basis.expect(s.get_by_role('button', name='Andere Zeit wählen')).to_be_enabled()
                basis.expect(s.get_by_role('button', name='In den Handykalender')).to_be_visible()
                self.handlich(s)
                self.bild(s, f'21-gewaehlt-{breite}')
                s.go_back()
                self.ueberschrift(s, 'Welchen Termin?')
                s.locator('.ph-l-einer').nth(1).click()
                basis.expect(s.locator('.ph-l-wann')).to_contain_text('28. Januar um 08:10')
                basis.expect(s.get_by_text('Andere Zeit? Bitte rufen Sie uns an.')).to_be_visible()       # Terminart unbekannt: nur absagen
                s.get_by_role('button', name='Zurück zu allen Terminen').click()
                self.ueberschrift(s, 'Welchen Termin?')
                self.assertEqual((self.gesendet(), self.pakete(s)), ([], []), 'bis hier nichts verschickt')
                self.assertEqual([u for u in self.adressen if 'Beispiel' in u or 'AbCdEf' in u], [], 'Codes nie an den Webserver')
                self.assertEqual(self.konsole, [])
                self.tearDown()
        self.kontext = None

    def test_mehrere_absagen_und_verschieben(self):
        self.einrichten()
        s = self.oeffnen(self.zettel())
        s.locator('.ph-l-einer').nth(1).click()
        s.get_by_role('button', name='Absagen', exact=True).click()
        self.ueberschrift(s, 'Möchten Sie den Termin am Donnerstag, 28. Januar um 08:10 Uhr absagen?')
        s.get_by_role('button', name='Ja, absagen').click()
        self.ueberschrift(s, 'Danke. Falls der Termin noch bestand, ist er abgesagt.')
        self.assertEqual([(x['art'], x['code']) for x in self.pakete(s)], [('absage', self.ZWEI)], 'genau ein Code')
        # Der erledigte steht nicht mehr zur Wahl, auch nicht nach dem Neuladen
        s.get_by_role('button', name='Zu den übrigen Terminen').click()
        self.assertEqual(len(self.zur_wahl(s)), 2)
        self.assertNotIn(self.ZWEI, s.url)
        s.reload()
        self.ueberschrift(s, 'Welchen Termin?')
        self.assertEqual(self.zur_wahl(s), ['Mittwoch, 13. Januar um 10:40 Uhr', 'Donnerstag, 11. Februar um 14:40 Uhr'])
        s.locator('.ph-l-einer').first.click()
        s.get_by_role('button', name='Andere Zeit wählen').click()
        s.get_by_role('button', name='Diesen nehmen').click()
        s.get_by_role('button', name='Auf diese Zeit verschieben').click()
        self.ueberschrift(s, 'Wir haben Ihren Wunsch bekommen.')
        self.assertEqual([(x['art'], x['code']) for x in self.pakete(s)], [('verschieben', CODE)])
        # nur noch einer: gleich seine Seite, ohne Auswahl
        s.go_back()
        self.ueberschrift(s, 'Ihr Termin')
        basis.expect(s.locator('.ph-l-wann')).to_contain_text('11. Februar um 14:40')
        self.assertEqual(s.get_by_role('button', name='Zurück zu allen Terminen').count(), 0)
        self.assertEqual(self.konsole, [])

    def test_mehrere_vorbei_und_beschaedigt(self):
        self.einrichten()
        gestern = link('2027-01-11T10:40', code=self.DREI)
        s = self.oeffnen(alle(gestern, link('2027-01-13T10:40'), link('2027-01-28T08:10', code=self.ZWEI)) + '.')
        self.ueberschrift(s, 'Welchen Termin?')
        self.assertEqual(len(self.zur_wahl(s)), 2, 'Vergangenes steht nicht zur Wahl')
        self.schliessen()
        s = self.oeffnen(alle(gestern, link('2027-01-13T10:40')))
        self.ueberschrift(s, 'Ihr Termin')
        basis.expect(s.locator('.ph-l-wann')).to_contain_text('13. Januar um 10:40')
        self.schliessen()
        s = self.oeffnen(alle(gestern, link('2027-01-11T08:10', code=self.ZWEI)))
        self.ueberschrift(s, 'Diese Termine sind vorbei.')
        self.assertEqual(s.locator('button:visible').count(), 0)
        self.schliessen()
        # Uhr des Geräts drei Tage vor: Mit der Uhrzeit der Homepage stehen beide da
        s = self.oeffnen(alle(link('2027-01-13T10:40'), link('2027-01-14T08:10', code=self.ZWEI)), falsch=3 * 86400)
        self.ueberschrift(s, 'Welchen Termin?')
        self.assertEqual(len(self.zur_wahl(s)), 2)

    def test_uhr_des_geraets_falsch(self):
        self.einrichten()
        # drei Tage vor: erst „vorbei“, mit der Uhrzeit der Homepage richtig; zwei Tage nach: umgekehrt
        s = self.oeffnen(link('2027-01-13T10:40'), falsch=3 * 86400)
        self.ueberschrift(s, 'Ihr Termin')
        basis.expect(s.get_by_role('button', name='Andere Zeit wählen')).to_be_enabled()
        self.schliessen()
        s = self.oeffnen(link('2027-01-11T10:40'), falsch=-2 * 86400)
        self.ueberschrift(s, 'Dieser Termin ist vorbei.')

    def test_liste_bleibt_stehen(self):
        """Neue Zeiten kommen von selbst dazu, ohne dass die Seite beim Suchen nach oben springt."""
        viele = [basis.ab(f'2027-01-{t}T{h:02d}:{m:02d}') for t in (13, 14, 15) for h in (8, 9) for m in range(0, 60, 5)]
        self.einrichten(viele)
        s = self.oeffnen(link('2027-01-20T09:10'), nachladen=700)
        s.get_by_role('button', name='Andere Zeit wählen').click()
        s.evaluate('scrollTo(0, 900)')
        vorher = s.evaluate('scrollY')
        self.assertGreater(vorher, 800)
        self.einrichten(viele + [basis.ab('2027-01-15T10:00')])
        basis.expect(s.get_by_role('button', name='Freitag, 15. Januar, 10:00 Uhr')).to_be_attached()
        self.assertEqual(s.evaluate('scrollY'), vorher)
        self.assertEqual(s.locator('h1:visible').count(), 1)

    def test_doppelt_getippt_und_zwei_fenster(self):
        self.einrichten()
        s = self.oeffnen(link('2027-01-20T09:10'))
        zweites = self.kontext.new_page()
        zweites.goto(self.url + link('2027-01-20T09:10'))
        for x in (s, zweites):
            x.get_by_role('button', name='Andere Zeit wählen').click()
        s.get_by_role('button', name='Diesen nehmen').click()
        s.get_by_role('button', name='Auf diese Zeit verschieben').dblclick()
        s.go_back()       # während des Sendens: bleibt auf der Seite
        self.ueberschrift(s, 'Wir haben Ihren Wunsch bekommen.')
        self.assertEqual(len(self.angebot(basis.ZEITEN)['pakete']), 1)
        self.assertEqual(len(self.pakete(s)), 1)

    def test_lange_texte_schmales_handy(self):
        lang = 'Bitte bringen Sie Ihre Versichertenkarte, den Medikationsplan und Ihr Blutdruckmessgerätebedienungsanleitungsheftchen mit, bitte nüchtern.'
        self.einrichten(vor=lang, text=('Donaudampfschifffahrtsgesellschaftskapitänspatentprüfungsausschuss ' * 5)[:300])
        s = self.oeffnen(link('2027-01-13T08:10'), 320)
        basis.expect(s.get_by_role('button', name='Andere Zeit wählen')).to_be_enabled()
        self.handlich(s)
        s.get_by_role('button', name='Andere Zeit wählen').click()
        self.handlich(s)
        self.bild(s, '16-lange-texte-320')
        s.get_by_role('button', name='Trotzdem verschieben').click()
        self.handlich(s)
        self.schliessen()
        s = self.oeffnen('/termin/', 320)
        self.bis_angaben(s)
        self.ausfuellen(s)
        s.locator('.ph-t-buchen').click()
        basis.expect(s.locator('.ph-t-fertig .ph-t-vorb')).to_be_visible(timeout=30000)
        self.assertTrue(s.evaluate('document.documentElement.scrollWidth <= innerWidth'))
        self.bild(s, '17-fertig-lang-320')

    def test_handykalender(self):
        self.einrichten()
        s = self.oeffnen(link('2027-01-20T09:10'))
        s.get_by_role('button', name='Andere Zeit wählen').wait_for()
        vorher = len(self.adressen)
        with s.expect_download() as d:
            s.get_by_role('button', name='In den Handykalender').click()
        self.assertEqual(d.value.suggested_filename, 'termin.ics')
        datei = Path(d.value.path()).read_bytes().decode()
        self.assertRegex(datei, r'^BEGIN:VCALENDAR\r\nVERSION:2\.0\r\nPRODID:-//Praxis//Termin//DE\r\nBEGIN:VEVENT\r\nUID:[0-9a-f]{32}\r\n'
            r'DTSTAMP:20270112T071\d\d\dZ\r\nDTSTART:20270120T081000Z\r\n'
            r'DURATION:PT30M\r\nSUMMARY:Termin\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n$')
        self.adressen = [u for u in self.adressen if not u.startswith('blob:')]
        self.assertEqual(len(self.adressen), vorher, 'nichts an den Webserver')
        self.assertEqual(self.konsole, [], 'keine Verstöße gegen die Regeln der Seite')

    def test_fertig_nach_dem_buchen(self):
        for breite in (390, 1280):
            with self.subTest(breite=breite):
                self.setUp()
                self.einrichten()
                s = self.oeffnen('/termin/', breite)
                self.bis_angaben(s)
                self.ausfuellen(s)
                s.locator('.ph-t-buchen').click()
                k = s.locator('.ph-t-fertig')
                basis.expect(k).to_contain_text('Sie bekommen eine SMS.', timeout=30000)
                basis.expect(k.locator('.ph-t-vorb')).to_have_text('Bitte nüchtern kommen.')
                with s.expect_download() as d:
                    k.get_by_role('button', name='In den Handykalender').click()
                self.assertIn('DTSTART:20270112T092500Z\r\n', Path(d.value.path()).read_bytes().decode())
                self.bild(s, f'14-fertig-{breite}')
                self.adressen = [u for u in self.adressen if not u.startswith('blob:')]
                self.tearDown()
        self.kontext = None

    def test_tastatur(self):
        self.einrichten(warn=0)
        s = self.oeffnen(link('2027-01-20T09:10'))
        basis.expect(s.get_by_role('button', name='Andere Zeit wählen')).to_be_enabled()
        s.keyboard.press('Tab')
        s.keyboard.press('Enter')
        self.ueberschrift(s, 'Neue Zeit wählen')
        basis.expect(s.locator('h1:visible')).to_be_focused()
        s.keyboard.press('Tab')
        s.keyboard.press('Enter')
        self.ueberschrift(s, 'Termin verschieben?')
        s.keyboard.press('Tab')
        s.keyboard.press('Tab')
        s.keyboard.press('Enter')
        self.ueberschrift(s, 'Neue Zeit wählen')

    def test_ohne_skript(self):
        self.einrichten()
        s = self.seite(link('2027-01-20T09:10'), java_script_enabled=False)
        self.assertIn('Bitte JavaScript einschalten oder rufen Sie uns an.', s.content())
        self.assertEqual(s.locator('button:visible:enabled').count(), 0)
        basis.expect(s.locator('.ph-l-fuss a')).to_be_visible()


# Die Prüfungen der Grundklasse laufen dort, nicht noch einmal hier.
for name in [n for n in dir(basis.Akuttermin) if n.startswith('test_') and n not in vars(Link)]:
    setattr(Link, name, None)
del name

if __name__ == '__main__':
    unittest.main()
