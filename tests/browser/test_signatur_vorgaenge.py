"""Signatur und Kasse im echten Browser: Seite „Vorgänge“ der Signatur (bedient wie in der Kasse), Hinweis „nicht in der Akte“ und zwei Verträge
an der Kasse. Nur erfundene Daten; ohne Playwright oder Browser übersprungen. Aufruf: python3 -B -m unittest -v tests/browser/test_signatur_vorgaenge.py"""
import base64
import contextlib
import hashlib
import json
import os
import pathlib
import random
import shutil
import socket
import sqlite3
import subprocess
import sys
import tempfile
import time
import unittest

try:
    from playwright.sync_api import sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class SignaturVorgaenge(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-sigvg-')
        cls.php = None
        still = {'cwd': ROOT, 'stdout': subprocess.DEVNULL, 'stderr': subprocess.DEVNULL}
        subprocess.run(['php', 'scripts/kasse-vorschau/init.php'], env=dict(os.environ, VORSCHAU_DATEN=f'{cls.tmp}/kasse'), check=True, **still)
        env = dict(os.environ, VORSCHAU_DATEN=f'{cls.tmp}/module', VORSCHAU_KASSE=f'{cls.tmp}/kasse')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], env=env, check=True, **still)
        jetzt = int(time.time())
        with cls.db('module/signatur/signatur.db') as c:
            for patient, status, ablage, archiv in (('Berta Beispiel', 'unterschrieben', 'fehler', 0), ('Hans Hand', 'unterschrieben', 'hand', 0),
                                                    ('Anton Archiv', 'uebertragen', 'erledigt', 1), ('Uta Übertragen', 'uebertragen', 'erledigt', 0)):
                c.execute('INSERT INTO vorgaenge (vorlage_id, art, titel, text, patient, status, ablage, archiviert, erstellt, unterschrieben, nummer)'
                          " VALUES (1, 'igel', 'IGeL-Vertrag', 'x', ?, ?, ?, ?, ?, ?, '4711')", (patient, status, ablage, archiv, jetzt - 60, jetzt - 60))
        with cls.db('kasse/payments.sqlite') as c:
            c.execute("UPDATE services SET signature = 1 WHERE label IN ('Sehtest', 'Attest')")
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0))
            cls.port = s.getsockname()[1]
        cls.php = subprocess.Popen(['php', '-S', f'127.0.0.1:{cls.port}', 'scripts/modul-vorschau/router.php'], env=env, **still)
        for _ in range(100):
            try:
                socket.create_connection(('127.0.0.1', cls.port), timeout=0.2).close()
                break
            except OSError:
                time.sleep(0.1)
        cls.pw = sync_playwright().start()
        try:
            cls.browser = cls.pw.chromium.launch(args=['--no-proxy-server', '--no-sandbox'], **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:  # kein Browser installiert
            cls.tearDownClass()
            raise unittest.SkipTest(f'Kein Browser: {e}') from None

    @classmethod
    def tearDownClass(cls):
        if getattr(cls, 'browser', None):
            cls.browser.close()
        if getattr(cls, 'pw', None):
            cls.pw.stop()
        if cls.php:
            cls.php.terminate()
            cls.php.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    @classmethod
    def db(cls, pfad):
        return contextlib.closing(sqlite3.connect(f'{cls.tmp}/{pfad}', timeout=10, isolation_level=None))

    def seite(self, pfad, breite=1440):
        pg = self.browser.new_page(viewport={'width': breite, 'height': 1000})
        self.addCleanup(pg.close)
        self.fehler = []
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.goto(f'http://127.0.0.1:{self.port}{pfad}', wait_until='load')
        return pg

    def namen(self, pg):
        return [n.strip() for n in pg.locator('#vg-tabelle tbody tr:visible td:nth-child(2)').all_inner_texts()]

    def test_stiftdaten_oeffnen(self):
        """PDF prüfen und mit dem Schlüssel vom Blatt öffnen, auch wenn ein anderes Programm es neu geschrieben hat; nichts geht an den Server."""
        for o in ('core/lib', 'modules/signatur/lib'):
            sys.path.insert(0, str(ROOT / o))
        import padnachweis
        import padpdf
        from praxisherz import stiftschluessel as sk
        stift = random.Random(1).randbytes(150_000)
        inhalt = {'vorgang': 7, 'zeit': 1795000000, 'titel': 'IGeL-Vertrag', 'patient': 'Berta Beispiel', 'geburtsdatum': '01.02.1970', 'pad': 'Empfang', 'text': 'Text „Ä“ <b>',
                  'unterschriften': [{'wer': 'Patient', 'sha256': hashlib.sha256(stift).hexdigest(), 'sdb': base64.b64encode(stift).decode()}]}
        pub = sk.fuer_modul('aaaaa-bbbbb')
        roh = padnachweis.verschluesseln(base64.b64decode(pub['schluessel']), pub['kennung'], inhalt, padnachweis.kurz(stift))
        o = pathlib.Path(self.tmp)
        grund = {'titel': 'IGeL-Vertrag', 'text': 'x', 'patient': 'Berta Beispiel', 'zeit': 1795000000}
        padpdf.erzeugen({**grund, 'nachweis': {'roh': roh, 'kennung': pub['kennung'], 'pruefsumme': 'x'}}, str(o / 'mit.pdf'))
        padpdf.erzeugen(grund, str(o / 'ohne.pdf'))
        dateien = ['mit.pdf']
        if shutil.which('qpdf'):
            subprocess.run(['qpdf', '--check', str(o / 'mit.pdf')], check=True, capture_output=True)
            subprocess.run(['qpdf', '--object-streams=generate', str(o / 'mit.pdf'), str(o / 'neu.pdf')], check=True)
            self.assertNotIn(b'praxisherz-stiftdaten-1', (o / 'neu.pdf').read_bytes())
            # Andere Programme setzen vor „endstream“ einen Zeilenumbruch
            (o / 'umbruch.pdf').write_bytes((o / 'neu.pdf').read_bytes().replace(b'endstream', b'\r\nendstream'))
            dateien += ['neu.pdf', 'umbruch.pdf']
            subprocess.run(['qpdf', '--encrypt', 'a', 'b', '256', '--', str(o / 'mit.pdf'), str(o / 'gesperrt.pdf')], check=True)
        pg = self.seite('/signatur/einstellungen#stiftdaten')
        pg.locator('#stift-pdf').wait_for()
        anfragen = []
        pg.on('request', lambda r: anfragen.append(r.method) if r.method != 'GET' else None)
        stand, los = pg.locator('#stift-status'), pg.locator('#stift-los')
        text, _ = sk.fuer_blatt('aaaaa-bbbbb')
        pg.locator('#stift-pdf').set_input_files(str(o / 'ohne.pdf'))
        los.click()
        stand.filter(has_text='keine Stiftdaten').wait_for()
        falsch = padnachweis.verschluesseln(base64.b64decode(pub['schluessel']), pub['kennung'], inhalt, 'andere')
        padpdf.erzeugen({**grund, 'nachweis': {'roh': falsch, 'kennung': pub['kennung'], 'pruefsumme': 'x'}}, str(o / 'falsch.pdf'))
        pg.locator('#stift-schluessel').fill(text)
        for name, erwartet in (('falsch.pdf', 'Das PDF wurde verändert'), *([('gesperrt.pdf', 'mit einem Passwort geschützt')] if len(dateien) > 1 else [])):
            pg.locator('#stift-pdf').set_input_files(str(o / name))
            los.click()
            stand.filter(has_text=erwartet).wait_for()
        for name in dateien:
            pg.locator('#stift-pdf').set_input_files(str(o / name))
            for eingabe, erwartet in (('', 'Stiftdaten gefunden, verschlüsselt mit dem Schlüssel ' + pub['kennung']), ('ABCD', '56 Buchstaben'),
                                      (('A' if text[0] != 'A' else 'B') + text[1:], 'Tippfehler'), (sk.fuer_blatt('anderes')[0], 'passt nicht zum PDF'),
                                      (text.lower().replace('-', ' '), 'Geöffnet.')):
                pg.locator('#stift-schluessel').fill(eingabe)
                los.click()
                stand.filter(has_text=erwartet).wait_for()
            erg = pg.locator('#stift-ergebnis')
            self.assertIn('Berta Beispiel, geb. 01.02.1970', erg.inner_text())
            self.assertEqual(erg.locator('pre').text_content(), 'Text „Ä“ <b>')
            with pg.expect_download() as lad:
                erg.get_by_role('button', name='Stiftdaten herunterladen (Patient)').click()
            self.assertEqual(pathlib.Path(lad.value.path()).read_bytes(), stift)
        self.assertEqual((anfragen, self.fehler), ([], []))
        for breite in (390, 820, 1024):
            pg.set_viewport_size({'width': breite, 'height': 1000})
            self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), breite)

    def test_blasen_und_suche(self):
        pg = self.seite('/signatur/vorgaenge')
        self.assertNotIn('Anton Archiv', self.namen(pg))
        pg.locator('[data-vg-filter=archiv] [data-wert="1"]').click()
        self.assertEqual(self.namen(pg), ['Anton Archiv'])
        pg.locator('[data-vg-filter=archiv] [data-wert=alle]').click()
        pg.locator('[data-vg-filter=stand] [data-wert=uebertragen]').click()   # „In der Akte“ nennt auch, was von Hand abgelegt ist
        self.assertEqual(sorted(self.namen(pg)), ['Anton Archiv', 'Hans Hand', 'Uta Übertragen'])
        pg.locator('#vg-suche').press_sequentially('igel uta')
        self.assertEqual(self.namen(pg), ['Uta Übertragen'])
        self.assertNotIn('uta', pg.url.lower())                                # nie Patientennamen in der Adresse
        self.assertIn('stand=uebertragen', pg.url)
        self.assertEqual(self.fehler, [])

    def test_datum_tippen(self):
        # Der Browser meldet schon die erste Ziffer als Änderung; gesprungen wird erst mit Enter (oder nach einer Pause), die Blasen bleiben.
        pg = self.seite('/signatur/vorgaenge?zeit=tag&stand=akte')
        adresse = pg.url
        pg.locator('#vg-date').click(position={'x': 20, 'y': 20})
        for ziffer in '11112025':
            pg.keyboard.type(ziffer, delay=30)
        self.assertEqual(pg.url, adresse)
        pg.keyboard.press('Enter')
        pg.locator('#vorgaenge h2', has_text='11.11.2025').wait_for()
        self.assertIn('stand=akte', pg.url)
        pg.locator('a[title=Weiter]').click()
        pg.locator('#vorgaenge h2', has_text='12.11.2025').wait_for()
        self.assertIn('stand=akte', pg.url)
        pg.get_by_role('link', name='Heute').click()
        pg.locator('#vg-tabelle').wait_for()
        self.assertEqual(self.namen(pg), ['Berta Beispiel'])
        self.assertEqual(self.fehler, [])

    def test_vom_hinweis_zum_erneuten_ablegen(self):
        for breite in (1440, 390):
            with self.db('module/signatur/signatur.db') as c:
                c.execute("UPDATE vorgaenge SET ablage = 'fehler', ablage_seit = 0 WHERE patient = 'Berta Beispiel'")
            pg = self.seite('/signatur/', breite)
            hinweis = pg.locator('.us-akte-fehlt')
            self.assertIn('1 unterschriebenes Dokument ist noch nicht in der Akte', hinweis.inner_text())
            hinweis.locator('a').click()
            pg.locator('#vg-tabelle').wait_for()
            self.assertEqual(self.namen(pg), ['Berta Beispiel'])
            self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), breite)
            blase = pg.locator('[data-wert=akte]').bounding_box()               # die gewählte Blase ist auch am Handy im Bild
            self.assertTrue(0 <= blase['x'] and blase['x'] + blase['width'] <= breite, blase)
            pg.get_by_role('button', name='Erneut ablegen').click()
            pg.locator('.notice', has_text='in wenigen Sekunden').wait_for()
            self.assertIn('stand=akte', pg.url)
            self.assertEqual(self.namen(pg), [])
            pg.goto(f'http://127.0.0.1:{self.port}/signatur/')
            self.assertEqual(pg.locator('.us-akte-fehlt').count(), 0)          # läuft wieder normal
        self.assertEqual(self.fehler, [])

    def test_zweiter_vertrag_an_der_kasse(self):
        pg = self.seite('/kasse/kassieren?neu=1')
        pg.locator('#free-name').wait_for(state='attached')
        ids = {}
        for name in ('Attest', 'Sehtest'):
            zeile = pg.locator('.service', has_text=name).first
            zeile.locator('input').check()
            with self.db('kasse/payments.sqlite') as c:
                ids[name] = c.execute('SELECT id FROM services WHERE label = ?', (name,)).fetchone()[0]
        pg.locator('#free-name').fill('Max Mustermann')
        pg.locator('#sign-send').wait_for()
        self.assertFalse(pg.locator('#sign-note').is_visible())
        # Das erste unterschriebene Dokument gilt nur für das Attest.
        with self.db('kasse/payments.sqlite') as c:
            c.execute('UPDATE visits SET signiert_at = ?, signiert_fuer = ? WHERE rowid = (SELECT max(rowid) FROM visits)', (int(time.time()), json.dumps([ids['Attest']])))
        pg.locator('#pay-cash').click()
        frage = pg.locator('.ks-frage').first
        frage.wait_for()
        text = ' '.join(frage.inner_text().split())
        self.assertIn('Unterschrift fehlt für Sehtest', text)
        self.assertIn('Schon unterschrieben Attest', text)
        pg.get_by_role('button', name='Abbrechen').first.click()
        self.assertIn('Unterschrift fehlt noch: Sehtest', pg.locator('#sign-note').inner_text())
        # In der Signatur kommt an, wofür noch eine Unterschrift fehlt.
        pg.locator('#sign-send').click()
        pg.wait_for_url('**/signatur/**')
        liste = json.loads(pg.locator('[name=leistungen_json]').input_value())
        self.assertEqual({z['label']: bool(z.get('fertig')) for z in liste}, {'Attest': True, 'Sehtest': False})
        self.assertEqual({z['id'] for z in liste}, set(ids.values()))
        self.assertEqual(self.fehler, [])


if __name__ == '__main__':
    unittest.main()
