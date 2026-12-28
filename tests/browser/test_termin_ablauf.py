"""Termine online, der ganze Weg im echten Browser: Handy-Ansicht der Homepage buchen, Praxisserver holt ab, SMS-Auftrag, Link aus der SMS öffnen, absagen; weitere Terminart
mit Frage davor; Terminlink vom Anliegen im Telefon über die SMS bis zur Buchung und zurück ans Anliegen.
Aufbau (nachgebautes WordPress mit eigener MariaDB, Module Homepage und Kalender mit ihren Dauerdiensten): modules/homepage/tests/termin.php buehne.
Ohne Playwright, Browser oder MariaDB übersprungen. BILDER=<Ordner> legt Bilder ab. Nur erfundene Praxis, Zeiten und Personen."""
import contextlib
import json
import os
import re
import shutil
import sqlite3
import subprocess
import sys
import tempfile
import time
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import test_termin_anliegen as vorlage  # noqa: E402

try:
    from playwright.sync_api import expect, sync_playwright
except ImportError:
    sync_playwright = None

WURZEL = Path(__file__).resolve().parents[2]
CHROME = next((c for c in ('/usr/bin/google-chrome', '/opt/pw-browsers/chromium') if Path(c).exists()), None)


class Buehne:
    """Homepage und Praxisserver mit ihren Dauerdiensten (modules/homepage/tests/termin.php buehne) und kleine Hilfen dazu."""

    def aufbauen(self, **env):
        self.ordner = tempfile.mkdtemp(prefix='ablauf-')
        self.buehne = subprocess.Popen(['php', '-d', 'date.timezone=Europe/Berlin', str(WURZEL / 'modules/homepage/tests/termin.php'), 'buehne', self.ordner],
            stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, env={**os.environ, **env})
        self.addCleanup(self.ende)
        zeile = self.buehne.stdout.readline()
        if 'übersprungen' in zeile:
            self.skipTest(zeile.strip())
        self.ort = json.loads(zeile)
    def ende(self):
        self.buehne.stdin.close()
        self.buehne.wait(60)
        self.buehne.stdout.close()

    def warten(self, was, msg):
        for _ in range(150):
            if (x := was()):
                return x
            time.sleep(.2)
        return self.fail(msg)

    def daten(self, sql):
        with contextlib.closing(sqlite3.connect(f"file:{self.ort['daten']}?mode=ro", uri=True)) as db:
            return db.execute(sql).fetchall()

    def termine(self):
        return [r[0] for r in self.daten("SELECT stand FROM termine WHERE quelle = 'homepage' ORDER BY id")]

    def buehne_sagt(self, was):
        self.buehne.stdin.write(was + '\n')
        self.buehne.stdin.flush()
        self.assertEqual(self.buehne.stdout.readline(), 'gut\n')

    def sms(self):
        """Der eine wartende SMS-Auftrag, danach gilt er als verschickt."""
        self.buehne_sagt('takt')
        dateien = self.warten(lambda: list(Path(self.ort['ausgang']).glob('*.json')), 'kein SMS-Auftrag')
        self.assertEqual(len(dateien), 1)
        a = json.loads(dateien[0].read_text(encoding='utf-8'))
        dateien[0].with_suffix('.ergebnis').write_text(json.dumps({'stand': 'gesendet'}), encoding='utf-8')
        dateien[0].unlink()
        return a

    def handy(self):
        """Neue Seite des Patienten am Handy."""
        s = self.browser.new_page(viewport={'width': 390, 'height': 844}, locale='de-DE', timezone_id='Europe/Berlin')
        self.addCleanup(s.close)
        s.set_default_timeout(15000)
        fehler, adressen = self.fehler, self.adressen = [], []
        s.on('pageerror', lambda e: fehler.append(str(e)))
        s.on('request', lambda r: adressen.append(r.url))
        return s

    def angaben(self, s, t):
        for feld, wert in (('vorname', 'Max'), ('nachname', 'Mustermann'), ('handy', '0170 1234567')):
            t.locator(f'[name={feld}]').fill(wert)
        t.locator('[name=tag]').press_sequentially('01')
        s.keyboard.type('04')
        s.keyboard.type('1970')
        t.locator('[name=einwilligung]').check()

    def bild(self, s, name):
        if os.environ.get('BILDER'):
            s.wait_for_timeout(400)
            s.screenshot(path=f"{os.environ['BILDER']}/{name}.png")


@unittest.skipUnless(sync_playwright, 'Playwright fehlt')
class Ablauf(Buehne, unittest.TestCase):
    def setUp(self):
        self.aufbauen()
        p = sync_playwright().start()
        self.addCleanup(p.stop)
        try:
            self.browser = p.chromium.launch(executable_path=CHROME, args=['--no-sandbox', '--no-proxy-server'])
        except Exception as e:
            self.skipTest(f'kein Browser: {e}')
        self.addCleanup(self.browser.close)

    def buchen(self):
        s = self.handy()
        s.goto(self.ort['url'] + '/termin/')
        t = s.locator('.ph-termin')
        t.locator('.ph-t-wahl', has_text='Fieber').click()
        t.locator('[name=text]').fill('Fieber seit gestern')
        t.locator('.ph-t-wahl', has_text='Rezept').click()
        t.locator('.ph-t-weiter').click()
        t.get_by_role('button', name='Diesen nehmen').click()
        self.angaben(s, t)
        t.locator('.ph-t-buchen').click()
        expect(t.locator('.ph-t-fertig')).to_contain_text('Sie bekommen eine SMS.', timeout=30000)
        self.warten(lambda: self.termine() == ['gebucht'], 'der Termin steht nach wenigen Sekunden im Kalender')
        return s

    def test_buchen_und_absagen(self):
        s = self.buchen()
        fehler, adressen = self.fehler, self.adressen
        a = self.sms()
        self.assertEqual(a['an'], '+491701234567')
        self.assertRegex(a['text'], r'^Guten Tag, Ihr Termin ist am \w+, \d+\. \w+ um \d\d:\d\d Uhr\. Absagen: http://\S+/\?pt#[A-Za-z0-9_-]{26} Ihre Praxis Dr\. Beispiel$')
        link = re.search(r'http\S+', a['text'])[0]
        # Link aus der SMS: öffnen allein sagt nichts ab
        adressen.clear()
        s.goto(link)
        s.get_by_role('button', name='Absagen', exact=True).click()
        ja = s.get_by_role('button', name='Ja, absagen')
        expect(ja).to_be_visible()
        time.sleep(1.5)
        self.assertEqual(self.termine(), ['gebucht'])
        ja.click()
        expect(ja).to_be_hidden(timeout=30000)
        self.warten(lambda: self.termine() == ['abgesagt'], 'abgesagt')
        self.assertRegex(self.sms()['text'], r'^Guten Tag, Ihr Termin am .+ Uhr ist abgesagt\. Ihre Praxis Dr\. Beispiel$')
        code = link.rsplit('#', 1)[1]
        self.assertEqual([u for u in adressen if code in u and '#' not in u], [], 'Code geht nie in eine Adresse')
        self.assertEqual([u for u in adressen if not u.startswith(self.ort['url'])], [])
        self.assertEqual(fehler, [])
        self.bild(s, 'patient-abgesagt')

    def test_verschieben_und_neue_zeit(self):
        """Der Patient verschiebt über den Link; dann sagt die Praxis ab, und er wählt über den Link der Absage eine neue Zeit."""
        self.buehne_sagt('verschieben')
        s = self.buchen()
        link = re.search(r'http\S+', self.sms()['text'])[0]
        s.goto(link)
        alt = s.locator('.ph-l-wann').inner_text()
        s.get_by_role('button', name='Andere Zeit wählen').click()
        s.get_by_role('button', name='Diesen nehmen').click()
        self.assertEqual(self.termine(), ['gebucht'], 'bis hier ändert sich nichts')
        s.get_by_role('button', name='Auf diese Zeit verschieben').click()
        expect(s.locator('main').last).to_contain_text('Wir haben Ihren Wunsch bekommen.', timeout=30000)
        self.warten(lambda: self.termine() == ['verlegt', 'gebucht'], 'erst der neue Termin, dann ist der alte frei')
        text = self.sms()['text']
        self.assertRegex(text, r'\?pt#[A-Za-z0-9_-]{26} ')
        self.assertLessEqual(len(text), 160)
        neu = re.search(r'http\S+', text)[0]
        self.assertNotEqual(neu, link)
        s.goto('about:blank')
        s.goto(neu)
        self.assertNotEqual(s.locator('.ph-l-wann').inner_text(), alt, 'der neue Link zeigt die neue Zeit')
        # Die Praxis sagt ab
        self.buehne_sagt('praxis-sagt-ab')
        text = self.sms()['text']
        self.assertRegex(text, r'^Ihr Termin am .+ Uhr entfällt leider\. Neue Zeit wählen: http')
        self.assertLessEqual(len(text), 160)
        s.goto('about:blank')
        s.goto(re.search(r'http\S+', text)[0])
        expect(s.get_by_text('Bitte wählen Sie eine neue Zeit.')).to_be_visible()
        s.get_by_role('button', name='Diesen nehmen').click()
        s.get_by_role('button', name='Diese Zeit nehmen').click()
        expect(s.locator('main').last).to_contain_text('Wir haben Ihren Wunsch bekommen.', timeout=30000)
        self.warten(lambda: self.termine().count('gebucht') == 1, 'neue Zeit gebucht')
        self.assertRegex(self.sms()['text'], r'Ihr Termin ist am \w+, \d+\. \w+ um \d\d:\d\d Uhr\.')
        self.assertEqual(self.fehler, [])

    def test_weitere_terminart_mit_frage(self):
        """„Blutabnahme“ steht für alle auf der Homepage, davor fragt die Praxis etwas; gebucht und über den Link in der SMS abgesagt."""
        s = self.handy()
        s.goto(self.ort['url'] + '/praxis/')
        s.locator('.ph-af-knopf').click()
        expect(s.locator('.ph-termin').first).to_be_visible()
        self.assertEqual(s.locator('.ph-a-kachel').count(), 0, 'ohne weitere Terminart keine Kachel')
        self.buehne_sagt('blutabnahme alle')
        self.warten(lambda: (s.goto(self.ort['url'] + '/praxis/'), s.locator('.ph-a-kachel').count())[1], 'die Terminart kommt von selbst auf die Homepage')
        s.locator('.ph-af-knopf').click()
        s.locator('.ph-a-kachel').click()
        t = s.locator('.ph-arten')
        expect(t.locator('.ph-q-frage')).to_have_text('Haben wir die Blutabnahme mit Ihnen vereinbart?')
        t.get_by_role('button', name='Nein', exact=True).click()
        expect(t.locator('.ph-q-nein')).to_contain_text('Bitte rufen Sie uns vorher an.')
        self.bild(s, 'patient-art-frage')
        t.get_by_role('button', name='Antwort ändern').click()
        t.get_by_role('button', name='Ja', exact=True).click()
        t.get_by_role('button', name='Diesen nehmen').click()
        self.angaben(s, t)
        t.locator('[name=text]').fill('Bitte am linken Arm')
        t.locator('.ph-t-buchen').click()
        expect(t.locator('.ph-t-fertig')).to_contain_text('Sie bekommen eine SMS.', timeout=30000)
        self.warten(lambda: self.termine() == ['gebucht'], 'der Termin steht im Kalender')
        self.assertEqual(self.daten("SELECT a.name FROM termine t JOIN terminarten a ON a.kennung = t.terminart WHERE t.quelle = 'homepage'"), [('Blutabnahme',)])
        text = self.sms()['text']
        self.assertNotRegex(text, 'Blut|linken Arm|Muster')
        self.assertLessEqual(len(text), 160)
        # Über den Link in der SMS absagen, geht wie beim Akuttermin
        s.goto(re.search(r'http\S+', text)[0])
        s.get_by_role('button', name='Absagen', exact=True).click()
        s.get_by_role('button', name='Ja, absagen').click()
        self.warten(lambda: self.termine() == ['abgesagt'], 'abgesagt')
        self.assertRegex(self.sms()['text'], r'^Guten Tag, Ihr Termin am .+ Uhr ist abgesagt\. Ihre Praxis Dr\. Beispiel$')
        # Nur noch mit Terminlink: Auf der Homepage steht davon nichts mehr
        self.buehne_sagt('blutabnahme link')
        self.warten(lambda: (s.goto(self.ort['url'] + '/praxis/'), s.locator('.ph-a-kachel').count() == 0)[1], 'die Kachel verschwindet')
        self.assertNotIn('Blutabnahme', s.content())
        self.assertEqual(self.fehler, [])


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class VomAnliegen(Buehne, unittest.TestCase):
    """„Patient wählt selbst“ mit allen vier Teilen: Module Telefon und Kalender in der Vorschau, dazu die Bühne mit Homepage und beiden Diensten auf denselben Daten."""
    jetzt = ''      # die wirkliche Uhr: Webspace, Kalender und Telefon müssen dieselbe haben
    for _n in ('setUpClass', 'tearDownClass', 'php', 'seite', 'anliegen', 'ort', 'oeffnen', 'zeiten'):
        locals()['wo' if _n == 'ort' else _n] = vars(vorlage.TerminAmAnliegen)[_n]

    def setUp(self):
        for f in [*Path(self.tmp).glob('kalender/kalender.db*'), *Path(self.tmp).glob('austausch/kalender_telefon/*/*')]:
            f.unlink()
        self.aufbauen(BUEHNE_PRAXIS=self.tmp, **{n: self.env[n] for n in ('PRAXISHERZ_KALENDER_TELEFON', 'PRAXISHERZ_PATIENTEN_ORDNER', 'PRAXISHERZ_PATIENTEN_MELDUNGEN')})
        self.buehne_sagt('blutabnahme link')

    def linkstand(self):
        return self.daten('SELECT stand, sms FROM terminlinks ORDER BY id')

    def schicken(self, s, a):
        """Am Anliegen „Patient wählt selbst“ und „Link schicken“."""
        def da():
            self.oeffnen(s, a)
            self.zeiten(s)
            return s.locator('[data-tg-selbst]').count()
        self.warten(da, 'der Kalender bietet den Weg an, sobald die Homepage so weit ist')
        s.locator('[data-tg-selbst]').click()
        knopf = s.locator('[data-tg-link-senden]')
        knopf.wait_for()
        s.wait_for_timeout(750)      # gegen Doppelklick reagiert der Kasten kurz nicht
        self.bild(s, 'weg-1-link-schicken')
        knopf.click()
        expect(s.locator('.notice.tf-rueck')).to_contain_text('Der Terminlink wird gleich verschickt und gilt bis')

    def test_link_buchung_und_zurueck(self):
        a = self.anliegen(text='Bitte Blutabnahme zur Kontrolle')
        team = self.seite()
        self.schicken(team, a)
        text = self.sms()['text']
        self.assertRegex(text, r'^Guten Tag, bitte wählen Sie bis zum \d+\. \w+ Ihren Termin: http://\S+/\?pb#[A-Za-z0-9_-]{22} Ihre Praxis Dr\. Beispiel$')
        self.assertLessEqual(len(text), 160)
        self.warten(lambda: self.linkstand() == [('offen', 'gesendet')], 'die SMS ist hinaus')
        self.oeffnen(team, a, 'spaeter')
        expect(team.locator('#tf-terminlink')).to_contain_text('Terminlink geschickt, gilt bis')
        self.bild(team, 'weg-2-spaeter')
        # Der Patient wählt am Handy, ohne etwas einzutippen
        link = re.search(r'http\S+', text)[0]
        s = self.handy()
        s.goto(link)
        expect(s.get_by_text('Bitte wählen Sie Ihren Termin')).to_be_visible()
        self.assertNotRegex(s.content(), 'Blutabnahme|Mustermann')
        s.get_by_role('button', name='Diesen nehmen').click()
        self.assertEqual(s.locator('input:visible').count(), 0)
        self.assertEqual(self.termine(), [], 'Ansehen bucht nichts')
        s.get_by_role('button', name='Termin buchen').click()
        expect(s.locator('.ph-t-fertig')).to_contain_text('Sie bekommen eine SMS.', timeout=30000)
        self.bild(s, 'weg-3-gebucht')
        self.warten(lambda: self.termine() == ['gebucht'], 'der Termin steht im Kalender')
        self.assertEqual(self.linkstand()[0][0], 'gebucht')
        # Zurück am Anliegen: erledigt, der Termin steht dabei
        self.oeffnen(team, a, 'erledigt')
        self.assertEqual(self.wo(a), 'erledigt')
        kasten = team.locator('.tf-vorgang')
        expect(kasten).to_contain_text(re.compile(r'Termin.*\d\d:\d\d', re.S))

        def zeile_weg():     # Termin und „Link benutzt“ meldet der Kalender nacheinander
            self.oeffnen(team, a, 'erledigt')
            return team.locator('#tf-terminlink').count() == 0
        self.warten(zeile_weg, 'die Zeile zum Terminlink ist weg')
        self.bild(team, 'weg-4-erledigt')
        # Der Link gilt nur einmal; der Code ging nie in eine Adresse
        code = link.rsplit('#', 1)[1]
        s.goto('about:blank')
        s.goto(link)
        expect(s.get_by_text('Über diesen Link geht gerade nichts mehr')).to_be_visible()
        self.assertEqual([u for u in self.adressen if code in u.split('#')[0]], [])
        # Der Patient sagt über den Link in der Bestätigung wieder ab: Das Team sieht es am Anliegen
        text = self.sms()['text']
        self.assertRegex(text, r'Ihr Termin ist am \w+, \d+\. \w+ um \d\d:\d\d Uhr\. .*/\?pt#')
        s.goto(re.search(r'http\S+', text)[0])
        s.get_by_role('button', name='Absagen', exact=True).click()
        s.get_by_role('button', name='Ja, absagen').click()
        self.warten(lambda: self.termine() == ['abgesagt'], 'abgesagt')

        def gemeldet():     # Der Kalender meldet die Absage erst, wenn der Termin schon abgesagt ist
            self.oeffnen(team, a, 'erledigt')
            return 'abgesagt vom Patienten.' in kasten.inner_text()
        self.warten(gemeldet, 'das Team sieht die Absage')
        self.bild(team, 'weg-5-abgesagt')
        self.assertEqual((self.fehler, team.fehler), ([], []))

    def test_rueckgaengig_und_zurueckziehen(self):
        a = self.anliegen()
        team = self.seite()
        self.schicken(team, a)
        team.locator('.notice.tf-rueck button').click()
        expect(team.locator('.notice', has_text='Es ging keine SMS hinaus.')).to_be_visible()
        self.assertEqual((self.wo(a), self.linkstand()[0][0]), ('offen', 'zurueck'))
        self.schicken(team, a)
        link = re.search(r'http\S+', self.sms()['text'])[0]      # genau eine SMS: Die erste ging nie hinaus
        s = self.handy()
        s.goto(link)
        s.get_by_role('button', name='Diesen nehmen').click()
        self.oeffnen(team, a, 'spaeter')
        team.locator('#tf-terminlink button', has_text='Zurückziehen').click()
        team.get_by_role('button', name='Ja').first.click()
        expect(team.locator('.notice', has_text='Der Link in der SMS gilt nicht mehr.')).to_be_visible()
        def weg():
            s.goto('about:blank')
            s.goto(link)
            s.wait_for_load_state('networkidle')
            return s.get_by_text('Über diesen Link geht gerade nichts mehr').is_visible()
        self.warten(weg, 'der Link ist auf der Homepage weg')
        self.assertEqual((self.wo(a), self.termine()), ('offen', []))
        self.oeffnen(team, a)
        self.zeiten(team)
        self.assertEqual(team.locator('[data-tg-selbst]').count(), 1, 'ein neuer Link ist möglich')
        self.assertEqual((self.fehler, team.fehler), ([], []))


if __name__ == '__main__':
    unittest.main()
