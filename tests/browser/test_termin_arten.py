"""Weitere Terminarten und Terminlink (Plugin ab 0.19.0) im echten Browser: Kachel „Termin buchen“, Frage davor, Zeitwahl mit Tageszeit, Wochentag und
Datum, Telefontermin, nichts frei, Direktlink, Seite /?pb mit gültigem, benutztem und erfundenem Link, Frage vor dem Akuttermin, Verschieben, Zurück-Taste,
Tastatur, ohne JavaScript. Aufbau wie test_termin_homepage.py; ohne Playwright, Browser oder MariaDB übersprungen. BILDER=<Ordner> legt Bilder ab.
Nur erfundene Praxis, Zeiten und Personen. Angezeigtes Jetzt: Dienstag, 12.01.2027, 08:12 Uhr."""
import datetime
import re
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import test_termin_homepage as basis
import test_termin_link as pt

CODE = 'TerminlinkBeispiel0001'
ab, expect = basis.ab, basis.expect


def tage(von, bis, mo_do=('10:00', '10:10', '10:20', '10:40'), mi=('08:10', '08:30'), do=()):
    """Zeiten Mo, Di, Do, Fr von 10 bis 11, Mi von 8 bis 9 Uhr; do = zusätzlich donnerstags."""
    t, o = datetime.date.fromisoformat(von), []
    while t.isoformat() <= bis:
        if t.weekday() < 5:
            o += [ab(f'{t}T{u}') for u in ((mi if t.weekday() == 2 else mo_do) + (do if t.weekday() == 3 else ()))]
        t += datetime.timedelta(1)
    return o


BLUT = {'nr': 2, 'name': 'Blutabnahme', 'erinnern': 1, 'hinweis': 'Bitte bringen Sie Ihre Versichertenkarte mit.',
        'zeiten': tage('2027-01-13', '2027-02-05', do=('15:00', '15:20')),
        'frage': {'text': 'Haben wir die Blutabnahme mit Ihnen besprochen?', 'richtig': 'ja', 'hinweis': 'Bitte rufen Sie uns an. Wir klären, was untersucht werden soll.'}}
IMPFUNG = {'nr': 4, 'name': 'Impfung', 'zeiten': [ab('2027-01-14T10:30'), ab('2027-01-15T10:30'), ab('2027-01-19T10:30')]}
ANRUF = {'nr': 5, 'name': 'Beratung am Telefon', 'anruf': True, 'zeiten': [ab('2027-01-13T08:20'), ab('2027-01-14T10:50')]}
SONDER = {'nr': 6, 'alle': False, 'name': '', 'zeiten': tage('2027-01-13', '2027-01-29', mo_do=('10:05', '10:35'), mi=('08:15',), do=('16:10',))}
LINK = {'code': CODE, 'nr': 6, 'ab': -3600, 'bis': ab('2027-01-26T00:00')}


@unittest.skipUnless(basis.sync_playwright, 'Playwright fehlt')
class Arten(pt.Link):
    def stand(self, terminarten=(BLUT, IMPFUNG, ANRUF, SONDER), links=(LINK,), zeiten=basis.ZEITEN, arten=('rezept', 'ueberweisung', 'sonstiges'), texte=None, **mehr):
        termin = mehr.pop('termin', 'https://termine.example.org/praxis')
        return self.angebot(zeiten, arten=arten, terminarten=list(terminarten), links=list(links), termin=termin if arten else '',
            texte={**basis.TEXTE, **(texte or {})}, **mehr)

    def fenster(self, breite=390, **mehr):
        s = self.oeffnen('/praxis/', breite, **mehr)
        s.locator('.ph-af-knopf').click()
        expect(s.locator('.ph-a-kachel')).to_be_enabled()
        return s, s.locator('.ph-arten')

    def handlich(self, s):
        super().handlich(s)
        basis.Akuttermin.handlich(self, s)
        quer = s.evaluate("""[...document.querySelectorAll('.ph-absage *')].filter(e => e.getClientRects().length && e.clientWidth > 0 && getComputedStyle(e).display !== 'inline')
            .filter(e => e.scrollWidth > e.clientWidth + 2).map(e => e.className)""")
        self.assertEqual(quer, [], 'nichts läuft über')

    def angaben(self, s):
        t = s.locator('.ph-arten')
        t.locator('[name=vorname]').fill('Max')
        t.locator('[name=nachname]').fill('Mustermann')
        t.locator('[name=tag]').press_sequentially('01')
        s.keyboard.type('04')
        s.keyboard.type('1970')
        t.locator('[name=handy]').fill('0170 1234567')
        t.locator('[name=einwilligung]').check()

    def test_buchen(self):
        for breite in (390, 1440):
            with self.subTest(breite=breite):
                self.setUp()
                self.stand()
                s, t = self.fenster(breite)
                kacheln = [x.split('\n')[0] for x in s.locator('.ph-af-kacheln > :not(p)').all_inner_texts()]
                self.assertEqual([x.strip() for x in kacheln], ['Ich bin akut krank', 'Termin buchen', 'Andere Termine', 'Rezept', 'Überweisung', 'Sonstiges'])
                expect(s.locator('.ph-a-kachel small')).to_have_text('Blutabnahme, Impfung, Beratung am Telefon')
                self.bild(s, f'a1-fenster-{breite}')
                s.locator('.ph-a-kachel').click()
                schritt = t.locator('.ph-t-schritt')
                expect(schritt).to_have_text('Schritt 1 von 3 · Was für ein Termin?')
                expect(t.locator('.ph-a-art').nth(0)).to_have_text(re.compile(r'Blutabnahme.*nächster freier: morgen, 08:10\sUhr'))
                expect(t.locator('.ph-a-art').nth(1)).to_contain_text('nächster freier: Do 14.01.')
                self.assertNotIn('Sonder', s.content())
                self.handlich(s)
                self.bild(s, f'a2-was-{breite}')
                # Frage der Praxis: zwei Tasten, keine vorgewählt; andere Antwort zeigt, was hilft
                t.locator('.ph-a-art', has_text='Blutabnahme').click()
                expect(t.locator('.ph-q-frage')).to_have_text(BLUT['frage']['text'])
                self.assertEqual(t.locator('.ph-q-taste').all_inner_texts(), ['Ja', 'Nein'])
                breiten = {round(t.locator('.ph-q-taste').nth(i).bounding_box()['width']) for i in (0, 1)}
                self.assertEqual(len(breiten), 1, 'gleich groß')
                self.handlich(s)
                self.bild(s, f'a3-frage-{breite}')
                t.get_by_role('button', name='Nein', exact=True).click()
                expect(t.locator('.ph-q-nein')).to_contain_text(BLUT['frage']['hinweis'])
                self.assertEqual(t.locator('.ph-q-nein a').get_attribute('href'), 'tel:03023125100')
                expect(t.get_by_role('button', name='Anfrage schicken')).to_be_visible()
                self.handlich(s)
                self.bild(s, f'a4-frage-nein-{breite}')
                t.get_by_role('button', name='Antwort ändern').click()
                t.get_by_role('button', name='Ja', exact=True).click()
                expect(schritt).to_have_text('Schritt 2 von 3 · Zeit wählen')
                expect(t.locator('.ph-t-titel')).to_have_text('Blutabnahme')
                # Zeitwahl mit Filtern
                stand, gross = t.locator('.ph-z-stand'), t.locator('.ph-t-naechster strong')
                expect(stand).to_have_text(f"{len(BLUT['zeiten'])} Zeiten sind frei")
                expect(gross).to_have_text(re.compile(r'^morgen, 08:10\sUhr$'))
                self.assertEqual(t.locator('.ph-t-tag').count(), 3)
                self.handlich(s)
                self.bild(s, f'a5-zeit-{breite}')
                t.get_by_role('button', name='Nachmittags').click()
                expect(stand).to_have_text('8 Zeiten passen')
                expect(gross).to_have_text(re.compile(r'^Donnerstag, 14\.01\., 15:00\sUhr$'))
                t.get_by_role('button', name='Mittwoch', exact=True).click()
                expect(stand).to_have_text('Dazu ist gerade nichts frei. Am nächsten dran:')
                self.assertEqual([re.sub(r'\s', ' ', x) for x in t.locator('.ph-z-nah button').all_inner_texts()],
                    ['morgen, 08:10 Uhr', 'morgen, 08:30 Uhr', 'Mittwoch, 20.01., 08:10 Uhr'])
                self.assertEqual(t.locator('.ph-t-naechster').inner_text(), '')
                self.handlich(s)
                self.bild(s, f'a6-nichts-passt-{breite}')
                t.get_by_role('button', name='Donnerstag', exact=True).click()
                expect(stand).to_have_text('8 Zeiten passen')
                t.get_by_role('button', name='Egal').click()
                # Kalender: nur Tage mit freien Zeiten, blättern nur, soweit es Zeiten gibt
                t.get_by_role('button', name='Datum wählen').click()
                kal = t.locator('.ph-z-kalender')
                expect(kal.locator('.ph-z-monat b')).to_have_text('Januar 2027')
                self.assertTrue(t.get_by_role('button', name='Monat davor').is_disabled())
                self.assertEqual(kal.locator('.ph-z-frei').first.get_attribute('aria-label'), 'Mittwoch, 13. Januar, 2 Zeiten frei')
                self.handlich(s)
                kal.scroll_into_view_if_needed()
                self.bild(s, f'a7-kalender-{breite}')
                t.get_by_role('button', name='Monat danach').click()
                expect(kal.locator('.ph-z-monat b')).to_have_text('Februar 2027')
                self.assertTrue(t.get_by_role('button', name='Monat danach').is_disabled())
                expect(t.get_by_role('button', name='Monat davor')).to_be_focused()
                kal.get_by_role('button', name='Donnerstag, 4. Februar').click()
                expect(kal).to_be_hidden()
                expect(stand).to_have_text('6 Zeiten passen')
                expect(gross).to_have_text(re.compile(r'^Donnerstag, 04\.02\., 10:00\sUhr$'))
                self.assertEqual(t.locator('.ph-z-blase[aria-pressed=true]').all_inner_texts(), ['Egal'], 'das Datum hebt die Wochentage auf')
                self.bild(s, f'a8-datum-{breite}')
                t.get_by_role('button', name='Datum aufheben').click()
                expect(stand).to_have_text(f"{len(BLUT['zeiten'])} Zeiten sind frei")
                t.get_by_role('button', name='Mehr Tage zeigen').click()
                self.assertEqual(t.locator('.ph-t-tag').count(), 6)
                expect(t.locator('.ph-t-raster').nth(3).locator('button').first).to_be_focused()
                t.get_by_role('button', name='Donnerstag, 14. Januar, 10:20 Uhr').click()
                # Für wen?
                expect(schritt).to_have_text('Schritt 3 von 3 · Für wen?')
                expect(t.locator('.ph-t-gewaehlt b')).to_have_text(re.compile(r'^Donnerstag, 14\. Januar, 10:20\sUhr$'))
                self.assertEqual(t.locator('[name=anlass], [name=bedarf]').count(), 0)
                t.locator('.ph-t-buchen').click()
                self.assertEqual(t.locator('.ph-t-fehler:visible').count(), 5)
                # Freiwillige Frage nach der Erinnerung: nichts vorgewählt
                erinnern = t.locator('.ph-t-erinnern')
                expect(erinnern).to_contain_text('Möchten Sie per SMS an den Termin erinnert werden?')
                self.assertEqual(erinnern.locator('input:checked').count(), 0)
                erinnern.locator('[value=ja]').check()                            # das Feld liegt unsichtbar über der ganzen Schaltfläche
                expect(erinnern.locator('[value=ja]')).to_be_checked()
                self.bild(s, f'a9-erinnern-{breite}')
                self.angaben(s)
                self.assertEqual(t.locator('.ph-t-fehler:visible').count(), 4, 'Hinweise bleiben bis zur nächsten Prüfung, der Haken sofort')
                t.locator('[name=text]').press_sequentially('brust schmerzen')
                expect(t.locator('.ph-t-kasten')).to_contain_text('Ist das jetzt ein Notfall?')
                t.locator('.ph-t-buchen').click()
                expect(t.locator('[data-seite="3"] .ph-t-fehlt')).to_contain_text('erst die Frage')
                t.get_by_role('button', name='Nein, kein Notfall').click()
                t.locator('[name=text]').fill('Bitte am linken Arm')
                self.handlich(s)
                self.bild(s, f'a9-fuer-wen-{breite}')
                t.locator('.ph-t-buchen').click()
                fertig = t.locator('.ph-t-fertig')
                expect(fertig).to_contain_text(re.compile(r'Ihr Termin:\s*Donnerstag, 14\. Januar, 10:20\sUhr'), timeout=30000)
                self.assertIn(BLUT['hinweis'], fertig.inner_text())
                self.assertIn('Sie bekommen eine SMS. Damit können Sie auch absagen.', fertig.inner_text())
                self.handlich(s)
                self.bild(s, f'a10-fertig-{breite}')
                p = self.pakete(s)
                self.assertEqual({k: v for k, v in p[-1].items() if k not in ('buchung', 'platz')}, {'art': 'buchung', 'vorname': 'Max', 'nachname': 'Mustermann',
                    'geburtsdatum': '1970-04-01', 'handy': '+491701234567', 'fuer': 'selbst', 'einwilligung': True, 'anlaesse': [],
                    'text': 'Bitte am linken Arm', 'beratung': False, 'rezept': False, 'au': None, 'erinnern': True})
                self.assertNotIn('Blutabnahme mit Ihnen', str(p), 'die Antwort auf die Frage bleibt im Browser')
                self.assertEqual([x['platz'] for x in self.stand()['pakete']], [p[-1]['platz']])
                t.get_by_role('button', name='Fertig').click()
                self.assertFalse(s.locator('.ph-af-fenster').evaluate('d => d.open'))
                s.locator('.ph-af-knopf').click()
                expect(s.locator('.ph-a-kachel')).to_be_visible()
                self.tearDown()
                self.kontext = None

    def test_telefontermin_und_wenige_zeiten(self):
        self.stand()
        s, t = self.fenster()
        s.locator('.ph-a-kachel').click()
        t.locator('.ph-a-art', has_text='Beratung am Telefon').click()
        expect(t.locator('.ph-t-schritt')).to_have_text('Schritt 2 von 3 · Zeit wählen')
        self.assertEqual(t.locator('.ph-z-blase').count(), 0, 'bei wenigen Zeiten keine Filter')
        t.get_by_role('button', name='Diesen nehmen').click()
        expect(t.locator('.ph-t-gewaehlt b')).to_have_text(re.compile(r'^Mittwoch, 13\. Januar, ab 08:20\sUhr$'))
        expect(t.locator('label', has_text='Handynummer')).to_have_text('Handynummer, unter der wir Sie anrufen')
        t.locator('.ph-t-wahl', has_text='Für mein Kind').click()
        expect(t.locator('label', has_text='Handynummer')).to_have_text('Ihre Handynummer, unter der wir Sie anrufen')
        self.handlich(s)
        self.bild(s, 'b1-telefontermin-390')
        self.angaben(s)
        t.locator('.ph-t-buchen').click()
        expect(t.locator('.ph-t-fertig')).to_contain_text(re.compile(r'Wir rufen Sie an:\s*Mittwoch, 13\. Januar ab 08:20\sUhr'), timeout=30000)

    def test_eine_terminart_zurueck_und_weg(self):
        self.stand([IMPFUNG], (), (), termin='')      # kein Akuttermin buchbar, nur eine Terminart
        s, t = self.fenster()
        laenge = s.evaluate('history.length')
        s.locator('.ph-a-kachel').click()
        expect(t.locator('.ph-t-schritt')).to_have_text('Schritt 1 von 2 · Zeit wählen')
        expect(t.locator('.ph-t-titel')).to_have_text('Impfung')
        t.get_by_role('button', name='Diesen nehmen').click()
        expect(t.locator('.ph-t-schritt')).to_have_text('Schritt 2 von 2 · Für wen?')
        self.angaben(s)
        s.go_back()
        expect(t.locator('.ph-t-schritt')).to_contain_text('Schritt 1')
        self.assertLessEqual(s.evaluate('history.length'), laenge + 1)
        t.get_by_role('button', name='Diesen nehmen').click()
        expect(t.locator('[name=nachname]')).to_have_value('Mustermann')
        s.keyboard.press('Escape')
        expect(t.locator('.ph-t-schritt')).to_contain_text('Schritt 1')
        t.locator('.ph-t-zurueck').click()
        expect(s.locator('.ph-a-kachel')).to_be_focused()
        s.locator('.ph-a-kachel').click()
        t.get_by_role('button', name='Diesen nehmen').click()
        self.angaben(s)
        self.stand([{**IMPFUNG, 'zeiten': IMPFUNG['zeiten'][1:]}], (), (), termin='')      # die Zeit ist inzwischen nicht mehr frei
        t.locator('.ph-t-buchen').click()
        expect(t.locator('[data-seite="2"] .ph-t-meldung')).to_have_text('Diese Zeit ist gerade weg. Bitte wählen Sie eine andere.', timeout=30000)
        t.get_by_role('button', name='Diesen nehmen').click()
        expect(t.locator('[name=nachname]')).to_have_value('Mustermann')
        t.locator('.ph-t-buchen').click()
        expect(t.locator('.ph-t-fertig')).to_contain_text('Freitag, 15. Januar, 10:30', timeout=30000)

    def test_nichts_frei_und_direktlink(self):
        leer = [{**BLUT, 'zeiten': []}, {**IMPFUNG, 'zeiten': []}]
        self.stand(leer)
        s = self.oeffnen('/praxis/?anfrage=termin')
        t = s.locator('.ph-arten')
        expect(t.locator('.ph-t-gross')).to_have_text('Online ist gerade nichts frei')
        expect(t.locator('.ph-t-satz')).to_have_text('Bitte rufen Sie uns an.')
        self.assertEqual(t.locator('.ph-t-andere').get_attribute('href'), 'https://termine.example.org/praxis')
        self.assertEqual(s.url, self.url + '/praxis/')
        self.handlich(s)
        self.bild(s, 'b2-nichts-frei-390')
        t.locator('.ph-t-zurueck').click()
        expect(s.locator('.ph-a-kachel small')).to_have_text('Zurzeit nichts frei')
        self.stand([leer[0], IMPFUNG])
        s.locator('.ph-a-kachel').click()
        t.get_by_role('button', name='Noch einmal versuchen').click()
        expect(t.locator('.ph-a-art').nth(0)).to_be_disabled()
        expect(t.locator('.ph-a-art').nth(0)).to_contain_text('zurzeit nichts frei')
        expect(t.locator('.ph-a-art').nth(1)).to_be_enabled()
        self.tearDown()
        self.kontext = None
        self.stand(())       # keine weitere Terminart: Auswahl
        s = self.oeffnen('/praxis/?anfrage=termin')
        expect(s.locator('.ph-t-kachel')).to_be_visible()
        self.assertEqual(s.locator('.ph-a-kachel').count(), 0)

    def test_ohne_javascript(self):
        self.stand()
        s = self.seite(f'/?pb#{CODE}', java_script_enabled=False)
        text = re.sub(r'\s+', ' ', s.locator('main').inner_text())
        self.assertIn('Zum Wählen braucht diese Seite JavaScript. Bitte schalten Sie es ein oder rufen Sie uns an.', text)
        self.assertNotIn('Über diesen Link geht gerade nichts mehr', text, 'der Link gilt ja noch')
        self.assertEqual(s.locator('button:visible').count(), 0)
        self.assertEqual(s.locator('main a.ph-t-haupt').get_attribute('href'), 'tel:03023125100')
        self.bild(s, 'c0-ohne-javascript-390')

    def test_frage_vor_dem_akuttermin(self):
        self.stand(texte={'frage': {'text': 'Waren Sie schon einmal bei uns?', 'richtig': 'ja', 'hinweis': ''}})
        s = self.oeffnen('/termin/')
        t = s.locator('.ph-termin:not(.ph-arten)')
        expect(t.locator('.ph-q-frage')).to_have_text('Waren Sie schon einmal bei uns?')
        self.assertFalse(t.locator('.ph-t-weiter').is_visible(), 'erst die Frage')
        self.handlich(s)
        self.bild(s, 'b3-akut-frage-390')
        t.get_by_role('button', name='Nein', exact=True).click()
        expect(t.locator('.ph-q-nein')).to_contain_text('Bitte rufen Sie uns an, dann finden wir den richtigen Termin.')
        t.get_by_role('button', name='Anfrage schicken').click()
        expect(s.locator('input[name=art][value=sonstiges]')).to_be_checked()
        s.reload()
        t.get_by_role('button', name='Ja', exact=True).click()
        t = self.bis_angaben_akut(s)
        t.locator('.ph-t-zurueck').click()
        t.locator('.ph-t-zurueck').click()
        self.assertEqual(t.locator('.ph-q').count(), 0, 'nur einmal gefragt')
        # Kurzcode: Die Kacheln sieht man hier nicht, der Weg zu „Termin buchen“ steht unter „Weiter“
        t.locator('[data-seite="1"] .ph-a-hin').click()
        expect(s.locator('.ph-arten .ph-t-schritt')).to_contain_text('Was für ein Termin?')
        s.locator('.ph-arten .ph-t-zurueck').click()
        expect(t.locator('.ph-t-titel')).to_be_visible()

    def bis_angaben_akut(self, s):
        t = s.locator('.ph-termin:not(.ph-arten)')
        t.locator('.ph-t-wahl', has_text='Fieber').click()
        t.locator('.ph-t-wahl', has_text='Rezept').click()
        t.locator('.ph-t-weiter').click()
        self.assertEqual(t.locator('.ph-z-blase').count(), 0, 'beim Akuttermin keine Filter')
        t.get_by_role('button', name='Diesen nehmen').click()
        return t

    def test_verschieben_einer_terminart(self):
        regel = {'v': True, 'bis': 60, 'warn': 0, 'text': '', 'vor': '', 'a': False}
        regeln = {'regeln': {'2': {**regel, 'vor': 'Bitte nüchtern kommen.'}, '6': regel}, 'nr': 3, 'neu': 7}
        self.stand(texte=regeln)
        s = self.oeffnen(pt.link('2027-01-20T08:30', nr=2))
        s.get_by_role('button', name='Andere Zeit wählen').click()
        self.ueberschrift(s, 'Neue Zeit wählen')
        s.get_by_role('button', name='Freitag', exact=True).click()
        expect(s.locator('.ph-t-naechster strong')).to_have_text(re.compile(r'^Freitag, 15\.01\., 10:00\sUhr$'))
        self.handlich(s)
        self.bild(s, 'c6-verschieben-390')
        s.get_by_role('button', name='Diesen nehmen').click()
        s.get_by_role('button', name='Zurück', exact=True).click()
        expect(s.get_by_role('button', name='Freitag', exact=True)).to_have_attribute('aria-pressed', 'true')
        s.get_by_role('button', name='Diesen nehmen').click()
        s.get_by_role('button', name='Auf diese Zeit verschieben').click()
        self.ueberschrift(s, 'Wir haben Ihren Wunsch bekommen.')
        self.tearDown()
        self.kontext = None
        s = self.oeffnen(pt.link('2027-01-20T08:30', nr=6))       # nur mit Terminlink: öffentlich keine Zeiten
        expect(s.locator('.ph-l-satz')).to_have_text('Andere Zeit? Bitte rufen Sie uns an.')

    # ---- Terminlink /?pb ----
    def test_terminlink_nur_tastatur(self):
        """Ohne Maus: Die Überschrift hat den Fokus, von dort führen wenige Tabs und die Eingabetaste bis zur Buchung."""
        self.stand()
        s = self.oeffnen(f'/?pb#{CODE}', 390)
        self.ueberschrift(s, 'Bitte wählen Sie Ihren Termin')

        def bis(name, hoechstens):
            for _ in range(1, hoechstens + 1):
                s.keyboard.press('Tab')
                if s.evaluate('document.activeElement.textContent').strip() == name:
                    self.assertNotEqual(s.evaluate('getComputedStyle(document.activeElement).outlineStyle'), 'none', f'{name}: Fokus ist zu sehen')
                    return s.keyboard.press('Enter')
            return self.fail(f'{name} nach {hoechstens} Tabs nicht erreicht')
        bis('Diesen nehmen', 4)              # davor die beiden Notrufnummern
        self.ueberschrift(s, 'Passt diese Zeit?')
        self.assertEqual(s.evaluate('document.activeElement.tagName'), 'H1')
        bis('Termin buchen', 1)
        expect(s.locator('.ph-t-fertig')).to_contain_text('Sie bekommen eine SMS.', timeout=30000)
        self.assertTrue(s.evaluate('document.activeElement.classList.contains("ph-t-fertig")'), 'die Bestätigung wird vorgelesen')

    def test_terminlink(self):
        for breite in (390, 1440):
            with self.subTest(breite=breite):
                self.setUp()
                self.stand()
                s = self.oeffnen(f'/?pb#{CODE}', breite)
                self.ueberschrift(s, 'Bitte wählen Sie Ihren Termin')
                self.assertEqual(s.locator('.ph-t-notfall a').first.get_attribute('href'), 'tel:112')
                expect(s.locator('.ph-z-stand')).to_have_text(f"{len(SONDER['zeiten'])} Zeiten sind frei")
                self.handlich(s)
                self.bild(s, f'c1-link-{breite}')
                s.get_by_role('button', name='Nachmittags').click()
                expect(s.locator('.ph-z-stand')).to_have_text('3 Zeiten passen')
                s.get_by_role('button', name='Diesen nehmen').click()
                self.ueberschrift(s, 'Passt diese Zeit?')
                expect(s.locator('.ph-l-wann')).to_have_text(re.compile(r'^Donnerstag, 14\. Januar, 16:10\sUhr$'))
                self.assertEqual(s.locator('input:visible').count(), 0, 'keine Angaben zur Person')
                self.handlich(s)
                self.bild(s, f'c2-link-bestaetigen-{breite}')
                s.go_back()
                self.ueberschrift(s, 'Bitte wählen Sie Ihren Termin')
                expect(s.get_by_role('button', name='Nachmittags')).to_have_attribute('aria-pressed', 'true')
                s.get_by_role('button', name='Diesen nehmen').click()
                self.assertEqual(self.gesendet(), [], 'Ansehen verbraucht nichts')
                s.get_by_role('button', name='Termin buchen').click()
                expect(s.locator('.ph-t-fertig')).to_contain_text(re.compile(r'Ihr Termin:\s*Donnerstag, 14\. Januar, 16:10\sUhr'), timeout=30000)
                self.assertIn('Sie bekommen eine SMS.', s.locator('main').inner_text())
                expect(s).to_have_url(self.url + '/?pb')
                self.handlich(s)
                self.bild(s, f'c3-link-fertig-{breite}')
                p = self.pakete(s)
                self.assertEqual({**p[0], 'buchung': '', 'platz': ''}, {'art': 'buchung', 'buchung': '', 'platz': '', 'link': CODE}, 'nur Zeit und Code')
                self.assertEqual([u for u in self.adressen if CODE in u.split('#')[0]], [], 'Code nie an den Webserver')
                self.assertEqual(self.konsole, [], 'keine Verstöße gegen die Regeln der Seite')
                self.assertNotRegex(s.content(), 'Blutabnahme|Impfung|Mustermann')
                self.tearDown()
                self.kontext = None

    def test_terminlink_ungueltig(self):
        """Erfunden, benutzt, abgelaufen, ohne Code: dieselbe Seite."""
        self.stand(links=[LINK, {'code': 'AbgelaufenerLink000001', 'nr': 6, 'bis': -5}])
        s = self.oeffnen(f'/?pb#{CODE}')
        s.get_by_role('button', name='Diesen nehmen').click()
        s.get_by_role('button', name='Termin buchen').click()
        expect(s.locator('.ph-t-fertig')).to_contain_text('Ihr Termin:', timeout=30000)
        bilder = set()
        for hash_ in (f'#{CODE}', '#ErfundenerLink00000001', '#AbgelaufenerLink000001', '#kurz', ''):
            self.kontext.pages[0].unroute_all(behavior='ignoreErrors')
            self.kontext.close()
            s = self.oeffnen('/?pb' + hash_)
            s.wait_for_load_state('networkidle')
            expect(s.locator('.ph-l-satz')).to_have_text(re.compile('^Über diesen Link geht gerade nichts mehr'))
            bilder.add(s.locator('main').evaluate('m => m.innerText'))
        self.assertEqual(len(bilder), 1, 'für alle derselbe Text')
        self.handlich(s)
        self.bild(s, 'c4-link-ungueltig-390')

    def test_terminlink_nichts_frei_telefon_und_weg(self):
        self.stand([BLUT, {**SONDER, 'anruf': True, 'zeiten': []}])
        s = self.oeffnen(f'/?pb#{CODE}')
        expect(s.locator('.ph-l-satz')).to_have_text('Gerade ist keine passende Zeit frei. Der Link gilt bis zum 25. Januar, Sie können später noch einmal nachsehen.')
        self.assertEqual(s.get_by_role('link', name='Um Rückruf bitten').get_attribute('href'), self.url + '/?anfrage=kontakt')
        self.assertEqual(s.get_by_role('link', name='Praxis anrufen').get_attribute('href'), 'tel:03023125100')
        self.handlich(s)
        self.bild(s, 'c5-link-nichts-frei-390')
        self.tearDown()
        self.kontext = None
        zeiten = [ab('2027-01-14T10:05'), ab('2027-01-15T10:05')]
        self.stand([{**SONDER, 'anruf': True, 'zeiten': zeiten}])
        s = self.oeffnen(f'/?pb#{CODE}', 1440)
        expect(s.locator('.ph-l-satz').first).to_have_text('Wir rufen Sie an. Sie brauchen nicht in die Praxis zu kommen.')
        s.get_by_role('button', name='Diesen nehmen').click()
        expect(s.locator('.ph-l-wann')).to_have_text(re.compile(r'^Wir rufen Sie an:Donnerstag, 14\. Januar, ab 10:05\sUhr$'))
        self.bild(s, 'c7-link-telefon-1440')
        self.stand([{**SONDER, 'anruf': True, 'zeiten': zeiten[1:]}])
        s.get_by_role('button', name='Termin buchen').click()
        expect(s.locator('.ph-t-meldung')).to_have_text('Diese Zeit ist gerade weg. Bitte wählen Sie eine andere.', timeout=30000)
        s.get_by_role('button', name='Diesen nehmen').click()
        s.get_by_role('button', name='Termin buchen').click()
        expect(s.locator('.ph-t-fertig')).to_contain_text(re.compile(r'Wir rufen Sie an:\s*Freitag, 15\. Januar ab 10:05\sUhr'), timeout=30000)

    def test_nachladen(self):
        """Neue Zeiten kommen von selbst; Filter, geöffneter Kalender und Fokus bleiben."""
        self.stand()
        s = self.oeffnen(f'/?pb#{CODE}', nachladen=1500)
        s.get_by_role('button', name='Freitag', exact=True).click()
        expect(s.locator('.ph-z-stand')).to_have_text('6 Zeiten passen')
        s.get_by_role('button', name='Datum wählen').click()
        self.stand([{**SONDER, 'zeiten': SONDER['zeiten'] + [ab('2027-01-15T10:50')]}])
        expect(s.locator('.ph-z-stand')).to_have_text('7 Zeiten passen', timeout=15000)
        expect(s.get_by_role('button', name='Freitag', exact=True)).to_have_attribute('aria-pressed', 'true')
        expect(s.locator('.ph-z-kalender')).to_be_visible()
        expect(s.get_by_role('button', name='Datum wählen')).to_be_focused()
        self.stand([], ())       # der Link gilt nicht mehr
        expect(s.locator('.ph-l-satz')).to_have_text(re.compile('^Über diesen Link geht gerade nichts mehr'), timeout=15000)

    def test_terminlink_tastatur_und_schmal(self):
        self.stand()
        s = self.oeffnen(f'/?pb#{CODE}', 320)
        self.ueberschrift(s, 'Bitte wählen Sie Ihren Termin')
        for schrift in ('DejaVu Sans', 'Liberation Sans', ''):      # Handys haben verschieden breite Schriften: Nichts läuft über den Rand
            s.evaluate('''f => { const b = new CSSStyleSheet(); if (f) b.replaceSync(`* { font-family: "${f}", sans-serif !important; }`);
                document.adoptedStyleSheets = [b]; }''', schrift)
            self.handlich(s)
        s.get_by_role('button', name='Datum wählen').focus()
        s.keyboard.press('Enter')
        s.keyboard.press('Tab')          # Pfeil zurück ist gesperrt, vor auch (nur Januar): gleich zum ersten freien Tag
        expect(s.locator('.ph-z-frei').first).to_be_focused()
        self.handlich(s)
        self.bild(s, 'c8-link-kalender-320')
        s.keyboard.press('Tab')
        s.keyboard.press('Enter')
        expect(s.locator('.ph-z-datum')).to_be_focused()
        expect(s.locator('.ph-z-datum')).to_have_text('Do 14.01.')
        expect(s.locator('.ph-z-stand')).to_have_text('3 Zeiten passen')


# Die Prüfungen der Grundklassen laufen dort, nicht noch einmal hier.
for name in [n for n in dir(pt.Link) if n.startswith('test_') and n not in vars(Arten)]:
    setattr(Arten, name, None)
del name

if __name__ == '__main__':
    unittest.main()
