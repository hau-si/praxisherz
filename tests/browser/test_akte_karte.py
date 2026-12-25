"""Karte „Medikamente und Impfungen“ am Hausbesuch (AkteLesen, akte.js) im echten Browser, PC und Handy. Der Dienst ist nachgestellt, alle Daten erfunden.
Aufruf: python3 -B -m unittest -v tests/browser/test_akte_karte.py"""
import datetime
import json
import os
import pathlib
import shutil
import sqlite3
import subprocess
import sys
import tempfile
import threading
import time
import unittest
import zoneinfo

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
import test_hausbesuche as th  # noqa: E402

HEUTE = datetime.datetime.now(zoneinfo.ZoneInfo('Europe/Berlin')).date()


def ergebnis(mittel, stand='fertig', impfungen=True):
    def e(tag, text):
        return {'zeit': f'{tag}T08:36:00+01:00', 'text': text, 'gekuerzt': False}
    return {'stand': stand, 'gelesen': int(time.time()), 'ab': f'{HEUTE.year - 10}-01-01', 'bis': HEUTE.isoformat(), 'rest': '', 'weitere': False,
            'plan': [e(HEUTE, f'{mittel} (1-0-0-0)\nIbuprofen AbZ 600 mg Filmtabletten (bis zu 4x/Tag)')],
            'impfungen': [e(f'{HEUTE.year - n}-01-01', f'Impfung mit Flucelvax gegen Influenza (Ch.B. TST10{n}) Injektionsort: Unbekannt') for n in (1, 2)] if impfungen else []}


@unittest.skipUnless(th.sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Akte(unittest.TestCase):
    setUpClass = classmethod(th.Hausbesuche.setUpClass.__func__)
    tearDownClass = classmethod(th.Hausbesuche.tearDownClass.__func__)

    def setUp(self):
        ordner = tempfile.mkdtemp(dir=self.tmp)
        env = dict(os.environ, HB_DATEN=ordner, HB_AKTE='1', HB_LISTE='1', PHP_CLI_SERVER_WORKERS='3')
        rid = json.loads(subprocess.run(['php', 'tests/browser/hausbesuche-vorschau.php', 'init'], cwd=th.ROOT, env=env, check=True, capture_output=True, text=True).stdout)
        server, self.url = th.starten('tests/browser/hausbesuche-vorschau.php', env)
        self.server.append(server)
        with sqlite3.connect(f'{ordner}/hausbesuche.sqlite') as db:
            self.besuch = db.execute('SELECT id FROM besuche WHERE rid = ?', (rid['erika'],)).fetchone()[0]
        self.ordner = pathlib.Path(ordner, 'probelesen')
        self.mittel, self.weiter, self.zahl = 'Paracetamol AL 500 Tabletten', threading.Event(), 0
        self.weiter.set()
        ende = threading.Event()

        def dienst():                                    # wie core/lib/praxisherz/akte_lesen.py: Zwischenstand, dann Ergebnis
            while not ende.wait(0.05):
                for p in self.ordner.glob('auftrag-*.json'):
                    k = p.name.removeprefix('auftrag-')
                    self.ordner.joinpath('ergebnis-' + k).write_text('{"stand":"laeuft"}')
                    p.unlink()
                    self.zahl += 1
                    self.ordner.joinpath('teil-' + k).write_text(json.dumps(ergebnis(self.mittel, 'teil', False)))
                    self.weiter.wait(20)
                    self.ordner.joinpath('ergebnis-' + k).write_text(json.dumps(ergebnis(self.mittel)))
        t = threading.Thread(target=dienst)
        t.start()
        self.addCleanup(lambda: (ende.set(), self.weiter.set(), t.join()))

    def test_pc_und_handy(self):
        for breite in (1440, 390):
            with self.subTest(breite=breite):
                handy = breite < 760
                k = self.browser.new_context(viewport={'width': breite, 'height': 900}, locale='de-DE', is_mobile=handy, has_touch=handy)
                s = k.new_page()
                fehler = []
                s.on('pageerror', lambda e: fehler.append(str(e)))  # noqa: B023
                for f in self.ordner.glob('*'):
                    f.unlink()
                self.weiter.clear()
                self.zahl, self.mittel = 0, 'Paracetamol AL 500 Tabletten'
                s.goto(f'{self.url}/verwaltung/hausbesuche?id={self.besuch}')
                karte = s.locator('.al-karte')
                karte.get_by_text('Ältere Einträge werden noch gelesen').wait_for()      # der jüngste Plan steht schon da
                self.assertIn('Paracetamol', karte.inner_text())
                self.weiter.set()
                karte.locator('.al-impf').first.wait_for()
                text = karte.inner_text()
                for teil in (f'laut T2med vom {HEUTE:%d.%m.%Y}, gelesen', 'bis zu 4x/Tag', 'Impfungen in unserer Praxis',
                             'Nachgetragene Impfungen stehen nur in ImpfDocNE.', 'TST101'):
                    self.assertIn(teil, text)
                self.assertNotIn('TST102', text)
                karte.get_by_text('Alle zeigen (2)').click()
                karte.get_by_text('TST102').wait_for()
                self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth'), breite, 'kein Wischen zur Seite')
                if handy:
                    self.assertGreaterEqual(karte.locator('.al-neu').bounding_box()['height'], 40)
                # Plan am selben Tag in T2med geändert: „Neu laden“ zeigt solange den alten Stand mit Uhrzeit, dann nur den neuen
                self.weiter.clear()
                self.mittel = 'Ramipril 5 mg Tabletten'
                karte.locator('.al-neu').click()
                karte.get_by_text('Ramipril').wait_for()
                self.weiter.set()
                s.wait_for_selector('.al-neu:not([disabled])')
                self.assertNotIn('Paracetamol', karte.inner_text())
                s.reload()                               # gerade erst gelesen: kein weiterer Auftrag
                karte.get_by_text('Ramipril').wait_for()
                self.assertEqual(self.zahl, 2)
                self.assertEqual(s.evaluate('JSON.stringify([Object.values(sessionStorage), Object.values(localStorage), location.href]).includes("Ramipril")'), False)
                # Seite blieb lange offen: beim Wiederkommen wird neu gefragt, der Stand vom Vortag ist vorher weg
                s.evaluate('''() => { const echt = Date.now; Date.now = () => echt() + 130000; document.dispatchEvent(new Event("visibilitychange")); }''')
                s.wait_for_selector('.al-neu[disabled]', state='detached')
                karte.get_by_text('Ramipril').wait_for()
                s.route('**/patienten/akte', lambda r: r.abort())  # Funkloch: das Gelesene bleibt mit Uhrzeit stehen
                karte.locator('.al-neu').click()
                karte.get_by_text('nicht erreichbar').wait_for()
                self.assertIn('Ramipril', karte.inner_text())
                s.unroute('**/patienten/akte')
                s.route('**/patienten/akte', lambda r: r.fulfill(status=403, content_type='application/json', body='{"error": "Sitzung abgelaufen."}'))
                karte.locator('.al-neu').click()         # abgemeldet oder Recht entzogen: nichts aus der Akte bleibt stehen
                karte.get_by_text('Sitzung abgelaufen').wait_for()
                self.assertNotIn('Ramipril', karte.inner_text())
                s.unroute('**/patienten/akte')
                karte.locator('.al-neu').click()
                karte.get_by_text('Ramipril').wait_for()
                s.evaluate('window.dispatchEvent(new Event("pagehide"))')      # Seite verlassen: „Zurück“ zeigt sie leer
                self.assertNotIn('Ramipril', karte.inner_text())
                self.assertEqual(fehler, [])
                k.close()


if __name__ == '__main__':
    unittest.main()
