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

    def sms(self):
        self.buehne.stdin.write('takt\n')
        self.buehne.stdin.flush()
        self.assertEqual(self.buehne.stdout.readline(), 'gut\n')
        dateien = self.warten(lambda: list(Path(self.ort['ausgang']).glob('*.json')), 'kein SMS-Auftrag')
        self.assertEqual(len(dateien), 1)
        a = json.loads(dateien[0].read_text(encoding='utf-8'))
        dateien[0].unlink()
        return a

    def test_buchen_und_absagen(self):
        s = self.browser.new_page(viewport={'width': 390, 'height': 844}, locale='de-DE', timezone_id='Europe/Berlin')
        s.set_default_timeout(15000)
        fehler, adressen = [], []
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
        a = self.sms()
        self.assertEqual(a['an'], '+491701234567')
        self.assertRegex(a['text'], r'^Guten Tag, Ihr Termin ist am \w+, \d+\. \w+ um \d\d:\d\d Uhr\. Absagen: http://\S+/\?pt#[A-Za-z0-9_-]{22} Ihre Praxis Dr\. Beispiel$')
        link = re.search(r'http\S+', a['text'])[0]
        # Link aus der SMS: öffnen allein sagt nichts ab
        adressen.clear()
        s.goto(link)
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


if __name__ == '__main__':
    unittest.main()
