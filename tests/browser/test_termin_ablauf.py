"""Akuttermin online, der ganze Weg im echten Browser: Handy-Ansicht der Homepage buchen, Praxisserver holt ab, SMS-Auftrag, Link aus der SMS öffnen, absagen.
Aufbau (nachgebautes WordPress mit eigener MariaDB, Module Homepage und Kalender mit ihren Dauerdiensten): modules/homepage/tests/termin.php buehne.
Ohne Playwright, Browser oder MariaDB übersprungen. BILDER=<Ordner> legt Bilder ab. Nur erfundene Praxis, Zeiten und Personen."""
import contextlib
import json
import os
import re
import sqlite3
import subprocess
import tempfile
import time
import unittest
from pathlib import Path

try:
    from playwright.sync_api import expect, sync_playwright
except ImportError:
    sync_playwright = None

WURZEL = Path(__file__).resolve().parents[2]


@unittest.skipUnless(sync_playwright, 'Playwright fehlt')
class Ablauf(unittest.TestCase):
    def setUp(self):
        self.ordner = tempfile.mkdtemp(prefix='ablauf-')
        self.buehne = subprocess.Popen(['php', str(WURZEL / 'modules/homepage/tests/termin.php'), 'buehne', self.ordner], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
        self.addCleanup(self.ende)
        zeile = self.buehne.stdout.readline()
        if 'übersprungen' in zeile:
            self.skipTest(zeile.strip())
        self.ort = json.loads(zeile)
        self.p = sync_playwright().start()
        self.addCleanup(self.p.stop)
        chrome = '/usr/bin/google-chrome' if Path('/usr/bin/google-chrome').exists() else None
        try:
            self.browser = self.p.chromium.launch(executable_path=chrome, args=['--no-sandbox'])
        except Exception as e:
            self.skipTest(f'kein Browser: {e}')
        self.addCleanup(self.browser.close)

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

    def termine(self):
        with contextlib.closing(sqlite3.connect(f"file:{self.ort['daten']}?mode=ro", uri=True)) as db:
            return [r[0] for r in db.execute("SELECT stand FROM termine WHERE quelle = 'homepage' ORDER BY id")]

    def buehne_sagt(self, was):
        self.buehne.stdin.write(was + '\n')
        self.buehne.stdin.flush()
        self.assertEqual(self.buehne.stdout.readline(), 'gut\n')

    def sms(self):
        self.buehne_sagt('takt')
        dateien = self.warten(lambda: list(Path(self.ort['ausgang']).glob('*.json')), 'kein SMS-Auftrag')
        self.assertEqual(len(dateien), 1)
        a = json.loads(dateien[0].read_text(encoding='utf-8'))
        dateien[0].unlink()
        return a

    def buchen(self):
        s = self.browser.new_page(viewport={'width': 390, 'height': 844}, locale='de-DE', timezone_id='Europe/Berlin')
        s.set_default_timeout(15000)
        fehler, adressen = self.fehler, self.adressen = [], []
        s.on('pageerror', lambda e: fehler.append(str(e)))
        s.on('request', lambda r: adressen.append(r.url))
        s.goto(self.ort['url'] + '/termin/')
        t = s.locator('.ph-termin')
        t.locator('.ph-t-wahl', has_text='Fieber').click()
        t.locator('[name=text]').fill('Fieber seit gestern')
        t.locator('.ph-t-wahl', has_text='Beratung').click()
        t.locator('.ph-t-weiter').click()
        t.get_by_role('button', name='Diesen nehmen').click()
        for feld, wert in (('vorname', 'Max'), ('nachname', 'Mustermann'), ('handy', '0170 1234567')):
            t.locator(f'[name={feld}]').fill(wert)
        t.locator('[name=tag]').press_sequentially('01')
        s.keyboard.type('04')
        s.keyboard.type('1970')
        t.locator('[name=einwilligung]').check()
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
        if os.environ.get('BILDER'):
            s.screenshot(path=f"{os.environ['BILDER']}/patient-abgesagt.png")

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


if __name__ == '__main__':
    unittest.main()
