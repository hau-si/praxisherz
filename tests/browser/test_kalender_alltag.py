"""Kalender im Alltag: Zeit sperren und freigeben, Luft vergeben, „Warum nicht online?“, Uhrzeit der Freigabe.
Vorschau mit nachgestellter Homepage (VORSCHAU_KALENDER_ONLINE=1, VORSCHAU_KALENDER_ALLTAG=1). Nur erfundene Daten; Dienstag, 12.01.2027, 09:40 Uhr."""
import json
import os
import re
import unittest
from pathlib import Path

from tests.browser import test_kalender_online as online


@unittest.skipUnless(online.sync_playwright and online.shutil.which('php'), 'Playwright oder php fehlt')
class KalenderAlltag(unittest.TestCase):
    seite = online.KalenderOnline.seite
    bild = online.KalenderOnline.bild

    def setUp(self):
        os.environ['VORSCHAU_KALENDER_ALLTAG'] = '1'
        self.addCleanup(os.environ.pop, 'VORSCHAU_KALENDER_ALLTAG', None)
        online.KalenderOnline.setUp(self)

    def test_sperren_und_freigeben(self):
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite, '/?tag=2027-01-15')
            frei = s.locator('.kal-tag .kal-z.frei').count()
            zeile = s.locator('.kal-tag .kal-z.frei', has=s.locator('.kal-uhr', has_text='10:20'))
            zeile.locator('summary[title="Mehr"]').click()
            zeile.get_by_role('link', name='Zeit sperren').click()
            expect(s.locator('#sperren')).to_be_visible()
            expect(s.locator('[name=bis]')).to_be_focused()        # der Anfang steht schon fest: gleich das Ende tippen
            self.assertEqual([s.input_value('[name=von]'), s.input_value('[name=bis]')], ['10:20', '10:25'])
            expect(s.locator('[name=bis_tag]')).to_be_hidden()
            s.click('label:has([name=wie][value=woche])')
            expect(s.locator('[name=bis_tag]')).to_be_visible()
            s.click('label:has([name=wie][value=einmal])')
            # Vorschlag antippen, noch einmal: wieder weg
            s.click('[data-kal-grund=Pause]')
            self.assertEqual(s.input_value('[name=grund]'), 'Pause')
            s.click('[data-kal-grund=Pause]')
            self.assertEqual(s.input_value('[name=grund]'), '')
            s.click('[data-kal-grund=Hausbesuch]')
            # Verkehrt herum: Der Fehler steht schon vor dem Klick da
            s.fill('[name=bis]', '10:00')
            expect(s.locator('[data-kal-lage].fehler')).to_be_visible()
            s.fill('[name=bis]', '10:40')
            expect(s.locator('[data-kal-lage]')).to_be_hidden()
            self.bild(s, f'sperren-formular-{breite}')
            s.click('.kal-zsperre button.primary')
            expect(s.locator('.kal-z.gesperrt')).to_have_count(1 + s.locator('.kal-naechster .kal-z.gesperrt').count())
            expect(s.locator('.kal-tag .kal-z.gesperrt')).to_contain_text('Gesperrt bis 10:40 Hausbesuch')
            self.assertEqual(s.locator('.kal-tag .kal-z.frei').count(), frei - 4)
            # „Rückgängig“ und noch einmal sperren, dann mit einem Klick freigeben
            expect(s.locator('form.rueck')).to_contain_text('Fr 15.01., 10:20–10:40 gesperrt.')
            s.click('form.rueck button')
            expect(s.locator('.kal-tag .kal-z.gesperrt')).to_have_count(0)
            s.goto(self.url + '/?tag=2027-01-15&sperren=10:20-10:40')
            s.click('.kal-zsperre button.primary')
            s.click('.kal-tag .kal-z.gesperrt button:has-text("Freigeben")')
            expect(s.locator('.kal-tag .kal-z.gesperrt')).to_have_count(0)
            self.assertEqual(s.locator('.kal-tag .kal-z.frei').count(), frei)
            self.assertEqual(self.fehler, [])
            s.close()

    def test_jede_woche_aus_der_woche(self):
        expect = online.expect
        s = self.seite(1440, '/woche')
        self.assertEqual(s.locator('.kal-wblock .sperre').count(), 2)
        s.locator('.kal-wspalte', has_text='Fr 15.01.').locator('.kal-wmenue summary').click()
        s.locator('.kal-wmenue[open]').get_by_role('link', name='Zeit sperren').click()
        s.fill('[name=von]', '10:00')
        s.fill('[name=bis]', '10:15')
        s.click('label:has([name=wie][value=woche])')
        s.click('.kal-zsperre button.primary')
        expect(s).to_have_url(re.compile('/woche'))
        expect(s.locator('.kal-wblock .sperre')).to_have_count(3)
        for breite in (1440, 1200, 1100, 960, 768, 390):
            s.set_viewport_size({'width': breite, 'height': 1000})
            zuviel = s.evaluate('Math.max(...[...document.querySelectorAll(".kal-wblock small")].map(e => e.offsetWidth - e.parentNode.clientWidth))')
            self.assertLessEqual(zuviel, 0, f'kurze Worte passen bei {breite} px in ihr Kästchen')
            self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth - innerWidth'), 0, breite)
        s.set_viewport_size({'width': 1440, 'height': 1000})
        s.goto(self.url + '/woche?tag=2027-01-22')
        self.assertEqual(s.locator('.kal-wspalte', has_text='Fr 22.01.').locator('.sperre').count(), 1)
        # Dieser Freitag wird ausgenommen, der nächste bleibt gesperrt
        s.goto(self.url + '/?tag=2027-01-15')
        s.click('.kal-tag .kal-z.gesperrt summary')
        s.click('button:has-text("Nur am Fr 15.01.")')
        expect(s.locator('.kal-tag .kal-z.gesperrt')).to_have_count(0)
        s.goto(self.url + '/einstellungen#gesperrt')
        expect(s.locator('.kal-sperrliste')).to_contain_text('nicht am Fr 15.01.')
        s.locator('.kal-sperrliste li', has_text='Jeden Freitag').locator('button').click()
        expect(s.locator('.kal-sperrliste')).not_to_contain_text('Jeden Freitag')
        expect(s.locator('form.rueck')).to_be_visible()
        self.assertEqual(self.fehler, [])

    def test_absagelink(self):
        """Die SMS des Teams enthält den Link; was der Patient darüber abgesagt hat, steht am Tag; Schalter in den Einstellungen."""
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite, '/einstellungen#absagelink')
            kasten = s.locator('#absagelink')
            expect(kasten.locator('blockquote')).to_contain_text('Absagen: https://www.example.org/?pt#')
            expect(kasten.locator('blockquote small')).to_contain_text('Passt in eine SMS')
            self.assertEqual(kasten.locator('button.schalter').bounding_box()['width'], 44)
            kasten.scroll_into_view_if_needed()
            self.bild(s, f'absagelink-einstellungen-{breite}', False)
            kasten.locator('button.schalter').click()
            expect(s.locator('#absagelink blockquote')).to_have_count(0)
            expect(s.locator('#absagelink button.schalter')).to_be_visible()        # der Bereich bleibt aufgeklappt
            s.locator('#absagelink button.schalter').click()
            expect(s.locator('#absagelink blockquote')).to_have_count(1)
            s.goto(self.url + '/?tag=2027-01-13')
            s.locator('.kal-weg summary').first.click()
            expect(s.locator('.kal-z.weg', has_text='Paul')).to_contain_text('vom Patienten abgesagt')
            self.bild(s, f'absagelink-tag-{breite}')
            # Vorschau beim Vergeben: genau der Text, der hinausgeht; nur der Code kommt erst beim Abschicken dazu
            ausgang = Path(self.tmp) / 'kalender-ausgang'
            for f in ausgang.glob('*.json'):
                f.unlink()
            s.goto(self.url + '/vergeben')
            s.get_by_role('button', name='Von Hand').click()
            for feld, wert in (('Nachname', 'Beispiel'), ('Vorname', f'Jonas{breite}'), ('Geburtsdatum', '02.03.1985')):
                s.get_by_label(feld).first.fill(wert)
            s.locator('.pk-platz').get_by_role('button', name=re.compile('Übernehmen')).first.click()
            s.locator('[data-kal-handy]:visible').press_sequentially('0151 23456789')
            expect(s.locator('.kal-sms p')).to_contain_text('?pt#… Ihre')
            text = s.locator('.kal-sms p').inner_text()
            self.assertNotIn('……', text)
            self.bild(s, f'absagelink-vergeben-{breite}')
            s.get_by_role('button', name='Termin vergeben').click()
            expect(s.locator('form.rueck')).to_be_visible()
            gesendet = [json.loads(f.read_text())['text'] for f in ausgang.glob('*.json')]
            self.assertEqual([re.sub(r'#[A-Za-z0-9_-]{22} ', '#… ', t) for t in gesendet], [text], 'verschickt wird genau die Vorschau')
            self.assertLessEqual(len(gesendet[0]), 160)
            s.close()
        self.assertEqual(self.fehler, [])

    def test_wir_liegen_zurueck(self):
        """Eintragen mit zwei Klicks, die SMS nur nach dem Lesen des Texts, Rückgängig, wer angerufen werden muss, aufgeholt."""
        expect = online.expect

        def sms():        # im Ausgang liegen aus der Vorschau auch Bestätigungen zu Terminen
            return [x for f in (Path(self.tmp) / 'kalender-ausgang').glob('*.json') if 'länger' in (x := json.loads(f.read_text())['text'])]
        for breite in (1440, 390):
            s = self.seite(breite)
            self.assertEqual(s.locator('.kal-verzug').count(), 0)
            vorher = s.locator('.kal-liste').first.bounding_box()['y']
            s.get_by_text('Wir liegen zurück').click()
            self.assertEqual(s.locator('.kal-liste').first.bounding_box()['y'], vorher, 'die Liste rutscht nicht')
            s.keyboard.press('Escape')
            expect(s.locator('.kal-verzug-wahl button').first).to_be_hidden()
            s.get_by_text('Wir liegen zurück').click()
            self.bild(s, f'verzug-waehlen-{breite}', False)
            s.locator('.kal-verzug-wahl button', has_text='30').click()
            streifen = s.locator('.kal-verzug')
            expect(streifen).to_contain_text('Etwa 30 Minuten Verzug seit 09:40 (Anna Beispiel)')
            self.assertEqual(sms(), [], 'von selbst geht nichts hinaus')
            streifen.locator('.kal-verzug-anruf summary').click()
            expect(streifen.locator('.kal-verzug-anruf')).to_contain_text('keine Handynummer')
            streifen.locator('.kal-verzug-sms summary').click()
            text = 'Guten Tag, heute warten Sie etwa 30 Minuten länger. Bitte kommen Sie trotzdem pünktlich. Ihre Praxis Dr. Beispiel'
            expect(streifen.locator('.kal-verzug-sms blockquote')).to_have_text(text)
            wer = streifen.locator('.kal-verzug-sms summary').inner_text()
            self.assertNotIn('1 Patienten', wer)
            zahl = 1 if 'Einen' in wer else int(re.search(r'\d+', wer)[0])
            self.bild(s, f'verzug-sms-{breite}')
            streifen.locator('.kal-verzug-sms button').click()
            expect(s.locator('form.rueck')).to_contain_text('Patienten informiert.')
            expect(s.locator('.kal-verzug')).to_contain_text(f'{zahl} informiert')
            expect(s.locator('.kal-verzug-sms')).to_have_count(0)
            self.assertEqual(sms(), [text] * zahl)
            self.bild(s, f'verzug-informiert-{breite}')
            s.click('form.rueck button')
            expect(s.locator('.kal-verzug-sms')).to_have_count(1)
            self.assertEqual(sms(), [])
            s.locator('.kal-verzug summary', has_text='Ändern').click()
            self.bild(s, f'verzug-aendern-{breite}', False)
            s.locator('.kal-verzug .kal-verzug-wahl button', has_text='45').click()
            expect(s.locator('.kal-verzug')).to_contain_text('Etwa 45 Minuten Verzug')
            s.get_by_role('button', name='Aufgeholt').click()
            expect(s.locator('.kal-verzug')).to_have_count(0)
            s.goto(self.url + '/einstellungen#verzug')
            kasten = s.locator('#verzug')
            self.assertEqual(kasten.locator('button.schalter').bounding_box()['width'], 44)
            self.bild(s, f'verzug-einstellungen-{breite}', False)
            self.assertEqual(self.fehler, [])
            s.close()

    # Alles, was ein Mensch auf der Seite sehen, markieren oder beim Überfahren lesen kann
    LESBAR = """() => { const w = getSelection(); w.selectAllChildren(document.querySelector('main')); const markiert = w.toString(); w.removeAllRanges();
        const da = [...document.querySelectorAll('main, main *')].filter(e => e.checkVisibility());
        return [document.querySelector('main').innerText, markiert, document.title,
            ...da.flatMap(e => [...['title', 'aria-label', 'placeholder', 'data-frage'].map(n => e.getAttribute(n) || ''),
            e.matches('input:not([type=hidden]), textarea') ? e.value : ''])].join(' | '); }"""
    PATIENT = re.compile(r'Udo|Sabine|Max\b|Lena|Mia|Ute\b|Paul|Neumann|Mustermann|Musterfrau|Beispielmann|geb\. |0151|030 |Fieber|Durchfall|Schwindel|Husten|Rücken')

    def test_namen_ausblenden(self):
        """Ein Klick: kein Name, kein Geburtsdatum, keine Nummer, kein Anlass ist noch zu sehen, zu markieren oder im Hinweis zu lesen, auch nicht vor dem ersten Skript."""
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite)
            s.get_by_text('Wir liegen zurück').click()
            s.locator('.kal-verzug-wahl button', has_text='30').click()
            expect(s.locator('.kal-verzug')).to_be_visible()
            for d in ('.kal-verzug-sms', '.kal-verzug-anruf', '.kal-weg'):
                s.locator(d + ' > summary').click()
            self.assertRegex(s.evaluate(self.LESBAR), self.PATIENT)
            uhren = s.locator('.kal-tag .kal-uhr:visible').count()
            auge = s.locator('.kal-auge')
            self.assertEqual(auge.get_attribute('aria-pressed'), 'false')
            auge.scroll_into_view_if_needed()
            vorher = auge.bounding_box()
            auge.click()
            if breite > 760:
                self.assertEqual(auge.bounding_box(), vorher, 'das Auge bleibt unter der Maus')
            self.assertEqual((auge.get_attribute('aria-pressed'), auge.get_attribute('aria-label')), ('true', 'Namen einblenden'))
            self.assertNotRegex(s.evaluate(self.LESBAR), self.PATIENT)
            self.assertEqual(s.locator('.kal-tag .kal-uhr:visible').count(), uhren, 'Uhrzeiten bleiben')
            self.assertGreater(s.locator('.kal-tag button:has-text("Ist da"):visible').count(), 0, 'Knöpfe bleiben')
            for m in range(s.locator('.kal-tag .kal-z:not(.frei) details.plus-menue > summary').count()):
                s.locator('.kal-tag .kal-z:not(.frei) details.plus-menue > summary').nth(m).click()
                self.assertNotRegex(s.evaluate(self.LESBAR), self.PATIENT, 'auch im Menü')
                s.keyboard.press('Escape')
            self.bild(s, f'namen-tag-{breite}')
            # Neu geladen: schon beim ersten Zeichnen weg, auch wenn kalender.js nie ankommt
            s.route('**/kalender.js*', lambda r: r.abort())
            s.reload()
            self.assertNotRegex(s.locator('main').inner_text(), self.PATIENT, 'vor dem Skript des Kalenders')
            s.unroute('**/kalender.js*')
            for pfad in ('/', '/?tag=2027-01-13', '/woche', '/vergeben', '/einstellungen'):
                s.goto(self.url + pfad)
                # In den Einstellungen stehen die Anlässe zur Wahl und eine Mustervorschau, aber kein Patient
                self.assertNotRegex(s.evaluate(self.LESBAR), r'Udo|Sabine|Lena|Mia|Paul|0151' if pfad == '/einstellungen' else self.PATIENT, pfad)
                if pfad != '/einstellungen':
                    expect(s.locator('.pk-platz')).to_contain_text('Namen ausgeblendet')
                    expect(s.get_by_role('button', name='Namen einblenden').and_(s.locator('.pk-platz button'))).to_have_count(1)
                if pfad in ('/woche', '/vergeben', '/?tag=2027-01-13'):
                    self.bild(s, f"namen-{pfad.replace('?tag=2027-01-13', 'morgen').strip('/')}-{breite}")
            # Verlegen und Angaben: Patient, Nummer und Anlass sind weg; geändert wird erst, wenn man sieht, wer es ist
            s.goto(self.url + '/')
            links = s.eval_on_selector_all('.kal-tag .plus-menue-liste a', 'x => x.map(e => e.href).filter(h => /angaben|verlegen/.test(h)).slice(0, 2)')
            for link in links:
                s.goto(link)
                self.assertNotRegex(s.evaluate(self.LESBAR), self.PATIENT, link)
                s.locator('button.kal-los').click()
                expect(s.get_by_text('Bitte zuerst die Namen einblenden')).to_be_visible()
                self.assertEqual(s.url, link)
                self.bild(s, f"namen-{'angaben' if 'angaben' in link else 'verlegen'}-{breite}")
            # Gedruckt wird wie immer; ein Klick zeigt alles wieder, auch nach dem Neuladen
            s.goto(self.url + '/')
            s.emulate_media(media='print')
            self.assertRegex(s.locator('.kal-tag').inner_text(), self.PATIENT)
            s.emulate_media(media='screen')
            expect(s.locator('main .patient-karte')).to_be_hidden()        # der Patientenkopf ist ganz weg, sein Platz sagt warum
            expect(s.locator('.pk-platz')).to_contain_text('Namen ausgeblendet')
            s.locator('.pk-platz button[data-kal-namen]').click()
            expect(s.locator('.pk-platz .patient-karte')).to_be_visible()
            expect(s.locator('.pk-platz').get_by_text('Namen ausgeblendet')).to_be_hidden()
            expect(s.locator('.kal-auge')).to_be_focused()
            self.assertRegex(s.evaluate(self.LESBAR), self.PATIENT)
            s.goto(self.url + '/woche')
            self.assertEqual(s.locator('.kal-auge').get_attribute('aria-pressed'), 'false')
            self.assertRegex(s.locator('.kal-woche a.belegt').first.get_attribute('title'), r'^\d\d:\d\d .+, ')
            self.assertEqual(self.fehler, [])
            s.goto(self.url + '/')
            s.get_by_role('button', name='Aufgeholt').click()
            expect(s.locator('.kal-verzug')).to_have_count(0)
            s.close()

    def test_aufgeholt_haelt_wartende_sms_an(self):
        """Die Meldung steht oben neben dem Knopf, nicht unter der ganzen Liste; „Die SMS wird gleich verschickt“ ist weg."""
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite)
            s.get_by_text('Wir liegen zurück').click()
            s.locator('.kal-verzug-wahl button', has_text='30').click()
            s.locator('.kal-verzug-sms > summary').click()
            s.locator('.kal-verzug-sms button').first.click()
            expect(s.locator('form.rueck')).to_contain_text('gleich verschickt')
            s.get_by_role('button', name='Aufgeholt').click()
            meldung = s.locator('main p.notice[role=status]')
            expect(meldung).to_have_text('Eine SMS wurde noch angehalten.')
            expect(meldung).to_be_in_viewport()
            self.assertLess(meldung.bounding_box()['y'], s.locator('.kal-tag .kal-uhr').first.bounding_box()['y'])
            expect(s.locator('form.rueck')).to_have_count(0)
            self.assertEqual(self.fehler, [])
            s.close()

    def test_angebotene_zeit_sperren(self):
        """Solange die Homepage nicht bestätigt, steht an der Sperre, was noch gebucht werden kann."""
        expect = online.expect
        s = self.seite(1440)
        angebot = [x.inner_text() for x in s.locator('.kal-tag .kal-z.online .kal-uhr').all()]
        self.still.touch()
        s.goto(self.url + f'/?sperren={angebot[0]}-10:55')
        expect(s.locator('[data-kal-lage]')).to_contain_text('stehen gerade online und werden zurückgeholt')
        s.click('.kal-zsperre button.primary')
        expect(s.locator('.kal-tag .kal-draussen')).to_contain_text('können noch online gebucht werden, längstens bis')
        self.still.unlink()
        s.goto(self.url + '/')
        s.goto(self.url + '/')
        expect(s.locator('.kal-tag .kal-draussen')).to_have_count(0)
        expect(s.locator('.kal-tag .kal-z.gesperrt')).to_have_count(1)

    def test_luft_und_warum(self):
        expect = online.expect
        s = self.seite(1440)
        luft = s.locator('.kal-tag .kal-z.frei', has_text='Luft')
        expect(luft).to_have_count(2)
        warum = s.locator('.kal-tag .kal-warum').first
        expect(warum.locator('summary')).to_have_text('bleibt fürs Team')
        self.assertIn('Online geht nur', warum.locator('summary').get_attribute('title'))
        warum.locator('summary').click()
        expect(warum.locator('p')).to_be_visible()
        expect(warum.get_by_role('link', name='Einstellung ansehen')).to_be_visible()
        s.keyboard.press('Escape')
        expect(warum.locator('p')).to_be_hidden()
        # Ohne den Haken bleibt die Luft frei; mit Haken ist es ein gewöhnlicher Termin
        luft.first.get_by_role('link', name='Trotzdem').click()
        s.click('button:has-text("Von Hand")')
        s.fill('.ph-hand [name=nachname]', 'Beispiel')
        s.fill('.ph-hand [name=vorname]', 'Paula')
        s.fill('.ph-hand [name=geburtsdatum]', '01.02.1980')
        s.click('.ph-hand button:has-text("Übernehmen")')
        frage = s.locator('.kal-warn input[type=checkbox]')
        expect(s.locator('.kal-warn')).to_contain_text('Diese Zeit soll als Luft frei bleiben.')
        expect(frage).not_to_be_checked()
        # Vergisst man den Haken, führt der Knopf dorthin; eine andere Zeit braucht ihn nicht
        s.click('button:has-text("Termin vergeben")')
        expect(s.locator('.kal-warn-fehlt')).to_be_in_viewport()
        expect(frage).to_be_focused()
        self.assertIn('/vergeben', s.url)
        self.bild(s, 'luft-vergeben')
        s.locator('.kal-zeit').nth(1).click()
        expect(s.locator('.kal-warn')).to_be_hidden()
        expect(s.locator('.kal-warn-fehlt')).to_have_count(0)
        s.locator('.kal-zeit').first.click()
        frage.check()
        s.click('button:has-text("Termin vergeben")')
        expect(s.locator('.kal-tag .kal-z.termin, .kal-tag .kal-z:not(.frei)', has_text='Beispiel, Paula').filter(has_text='10:25')).to_have_count(1)
        expect(s.locator('.kal-tag .kal-z.frei', has_text='Luft')).to_have_count(1)
        self.assertEqual(self.fehler, [])

    def test_einstellungen(self):
        expect = online.expect
        for breite in (1440, 390):
            s = self.seite(breite, '/einstellungen#zeiten')
            expect(s.locator('[data-kal-luft-text="5"]')).to_be_hidden()
            s.locator('#luft > summary').click()
            expect(s.locator('[data-kal-luft-text="5"]')).to_contain_text('2 davon Luft (10:25, 10:55)')
            s.fill('[data-kal-luft]', '3')
            expect(s.locator('[data-kal-luft-text="3"]')).to_be_visible()
            expect(s.locator('[data-kal-luft-text="5"]')).to_be_hidden()
            s.locator('[name=luft_an]').uncheck()
            expect(s.locator('[data-kal-luft]')).to_be_hidden()
            self.bild(s, f'einst-zeiten-{breite}')
            s.locator('[name=luft_an]').check()
            s.locator('#luft button:has-text("Speichern")').click()
            expect(s.locator('p.notice').first).to_be_visible()
            expect(s.locator('#luft > summary')).to_contain_text('Luft nach je 3 Terminen')
            expect(s.locator('[data-kal-luft-text="3"]')).to_be_visible()        # die Zeile bleibt offen
            s.fill('[data-kal-luft]', '5')
            s.locator('#luft button:has-text("Speichern")').click()
            expect(s.locator('#luft > summary')).to_contain_text('Luft nach je 5 Terminen')
            s.goto(self.url + '/einstellungen#online')
            s.reload()
            expect(s.locator('[name=freigabe][value=abend]')).to_be_checked()
            s.fill('[name=freigabe_tag]', '06:30')
            expect(s.locator('[name=freigabe][value=tag]')).to_be_checked()
            s.locator('#online form.kal-online-form button:has-text("Speichern")').click()
            expect(s.locator('p.notice').first).to_be_visible()
            self.assertEqual(s.input_value('[name=freigabe_tag]'), '06:30')
            expect(s.locator('[name=freigabe][value=tag]')).to_be_checked()
            s.goto(self.url + '/?tag=2027-01-13')
            expect(s.locator('.kal-tag .kal-warum summary', has_text='ab morgen 6:30 Uhr online').first).to_be_visible()
            s.goto(self.url + '/einstellungen#online')
            s.reload()
            s.fill('[name=freigabe_abend]', '18:00')
            expect(s.locator('.kal-nur-morgen')).to_be_hidden()
            s.select_option('[name=vorlauf_tage]', '3')
            expect(s.locator('.kal-nur-morgen')).to_be_visible()        # gleich beim Wählen, nicht erst nach dem Speichern
            s.select_option('[name=vorlauf_tage]', '1')
            s.locator('#online form.kal-online-form button:has-text("Speichern")').click()
            expect(s.locator('p.notice').first).to_be_visible()
            self.assertEqual(self.fehler, [])
            s.close()


if __name__ == '__main__':
    unittest.main()
