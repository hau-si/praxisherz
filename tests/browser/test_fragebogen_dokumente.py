"""Baustein „Dokumente hochladen“ im echten Browser, der ganze Weg: im Editor anlegen, einladen, über einen echten Briefkasten Fotos und PDF wählen, ordnen, drehen,
benennen und verschlüsselt absenden, in der Praxis ansehen, umbenennen und verwerfen. Nur erfundene Daten; ohne Playwright übersprungen.
Mit KARTEN_BILDER=<Ordner> entstehen Bilder. Aufruf: python3 -B -m unittest -v tests/browser/test_fragebogen_dokumente.py"""
import base64
import json
import os
import shutil
import sqlite3
import subprocess
import sys
import time
import unittest

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import test_fragebogen_zeichnung as zeichnung
from test_ablaeufe import ROOT, sync_playwright

GERAETE = {'handy': (390, 844, True, 0), 'handy-gross': (390, 844, True, 2), 'tablet': (820, 1180, True, 0), 'rechner': (1024, 768, False, 0)}
DOKUMENTE = r"""
[$wurzel, $ablage] = array_slice($argv, 1);
require $wurzel . '/core/php/modul/Praxisherz.php'; require $wurzel . '/modules/fragebogen/src/bootstrap.php';
use PraxisherzFragebogen\{Anlagen, Speicher, Virenscan};
Virenscan::$anschluss = '';      // ohne Virenschutz, auch wenn hier einer läuft
Speicher::$data = "$ablage/fragebogen";
$k = new PraxisherzModul('fragebogen', ['PRAXISHERZ_BENUTZER' => 'anna'], "$ablage/verbindungen", "$ablage/schluessel");
echo json_encode(Anlagen::abholen($k));
"""
PDF = r"""require $argv[1] . '/modules/fragebogen/src/bootstrap.php';
$i = imagecreatetruecolor(600, 800); imagefill($i, 0, 0, 0xffffff); imagestring($i, 5, 40, 60, 'Erfundener Bericht', 0); ob_start(); imagejpeg($i); $j = ob_get_clean();
echo PraxisherzFragebogen\Dokumentbau::pdf(array_fill(0, 2, ['jpg' => $j, 'b' => 600, 'h' => 800]));"""
FOTO = """([text, b, h]) => { const c = document.createElement('canvas'); c.width = b; c.height = h; const x = c.getContext('2d');
    x.fillStyle = '#b9a68c'; x.fillRect(0, 0, b, h); x.fillStyle = '#fbf7e6';
    x.fillRect(b * .06, h * .05, b * .88, h * .9); x.fillStyle = '#223'; x.font = 'bold ' + h / 18 + 'px sans-serif'; x.fillText(text, b * .12, h * .16);
    x.font = h / 34 + 'px sans-serif';
    for (let i = 0; i < 9; i++) { x.fillText('Erfundener Eintrag ' + (i + 1), b * .12, h * (.28 + i * .07)); x.fillRect(b * .12, h * (.3 + i * .07), b * .76, 2); }
    return c.toDataURL('image/jpeg', .9).split(',')[1]; }"""


@unittest.skipUnless(sync_playwright and all(map(shutil.which, ('php', 'qpdf', 'gs'))), 'Playwright, php, qpdf oder ghostscript fehlt')
class Dokumente(unittest.TestCase):
    php = zeichnung.Zeichnung.php
    seite = zeichnung.Zeichnung.seite

    @classmethod
    def setUpClass(cls):
        zeichnung.Zeichnung.setUpClass.__func__(cls)
        shutil.copy(ROOT / 'briefkasten/VERSION', f'{cls.tmp}/briefkasten/VERSION')      # die Zeichnung prüft mit einer älteren Fassung
        cls.pdf = subprocess.run(['php', '-r', PDF, '--', str(ROOT)], check=True, capture_output=True).stdout

    @classmethod
    def tearDownClass(cls):
        zeichnung.Zeichnung.tearDownClass.__func__(cls)

    def bild(self, pg, name, **mehr):
        if os.environ.get('KARTEN_BILDER'):
            pg.wait_for_timeout(150)
            pg.screenshot(path=f'{os.environ["KARTEN_BILDER"]}/dokumente-{name}.png', **mehr)

    def passt(self, pg):
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), pg.viewport_size['width'], 'Seite breiter als der Bildschirm')

    def anlegen(self):
        for breite in (390, 820, 1440):
            pg = self.seite(f'http://127.0.0.1:{self.ports["module"]}/fragebogen/vorlagen?neu=1', breite, 1000)
            pg.locator('input[name=titel]').fill('Unterlagen vorab')
            pg.locator('[data-fb-neu]').click()
            pg.locator('.fb-art-mehr').select_option('dokumente')
            self.assertEqual(pg.locator('.fb-bs-frage').input_value(), 'Unterlagen für Ihren Termin')
            self.assertIn('Impfpass', pg.locator('[data-fb-namen]').input_value())
            pg.locator('[data-fb-namen]').fill('Impfpass\nEntlassungsbericht\nMedikamentenplan')
            self.passt(pg)
            pg.locator('[data-fb-namen]').scroll_into_view_if_needed()
            self.bild(pg, f'editor-{breite}')
        pg.locator('.fb-speichern button.primary').click()
        pg.wait_for_url('**ok=bogen**')
        pg.get_by_label('Unterlagen vorab bearbeiten').click()
        self.assertEqual(pg.locator('[data-fb-namen]').input_value(), 'Impfpass\nEntlassungsbericht\nMedikamentenplan')

    def ausfuellen(self, name, breite, hoehe, touch, schrift):
        e = self.php('einladen', 'Unterlagen vorab', 'Max Mustermann')
        self.assertTrue(e['ok'], e)
        pg = self.seite(e['link'], breite, hoehe, has_touch=touch, is_mobile=touch, storage_state={'cookies': [], 'origins': [
            {'origin': f'http://127.0.0.1:{self.ports["bk"]}', 'localStorage': [{'name': 'ph-schrift', 'value': str(schrift)}]}]})
        offen = time.monotonic()
        pg.locator('input[type=date]').fill('1970-04-01')
        pg.locator('button.haupt').click()
        pg.locator('.d-gross').first.wait_for()
        self.assertEqual(pg.locator('input[capture=environment]').count(), 1 if touch else 0, 'Kamera nur auf Geräten, die man in der Hand hält')
        self.bild(pg, f'{name}-leer')
        waehlen = pg.locator('.d-liste input[type=file]:not([capture])')

        def datei(inhalt, art='image/jpeg', feld=None):
            (feld or waehlen.last).set_input_files([{'name': f'x{i}', 'mimeType': art, 'buffer': b} for i, b in enumerate(inhalt if isinstance(inhalt, list) else [inhalt])])

        def foto(text, b=1500, h=1100):
            return base64.b64decode(pg.evaluate(FOTO, [text, b, h]))
        # Was nicht geht, sagt die Seite in einem Satz
        for inhalt, satz in ((b'kein Bild', 'lässt sich nicht öffnen'), (b'%PDF-1.7\n1 0 obj << /Encrypt 2 0 R >>', 'mit einem Kennwort geschützt'),
                              (b'%PDF-1.7' + b'0' * (10 * 1024 * 1024), 'zu groß')):
            datei(inhalt, 'application/octet-stream')
            pg.locator('.fehler', has_text=satz).wait_for()
            self.assertEqual(pg.locator('.d-dok').count(), 0)
        datei([foto('Seite B'), foto('Seite A', 1100, 1500)])
        pg.locator('.d-seite').nth(1).wait_for()
        self.assertEqual(pg.locator('.d-dok').count(), 1, 'mehrere Fotos auf einmal: ein Dokument')
        pg.locator('button.haupt').click()
        pg.locator('.fehler', has_text='was es ist').wait_for()
        vorher = pg.locator('.d-seite img').nth(1).get_attribute('src')
        pg.get_by_label('Nach vorn – Seite 2').click()
        self.assertEqual(pg.locator('.d-seite img').nth(0).get_attribute('src'), vorher, 'Reihenfolge getauscht')
        pg.get_by_label('Drehen – Seite 2').click()
        self.assertEqual(pg.locator('.d-seite img').nth(1).get_attribute('class'), 'd-r1')
        pg.locator('.d-name', has_text='Impfpass').click()
        pg.locator('.d-dazu').click()
        datei(self.pdf, 'application/pdf')
        pg.locator('.d-dok').nth(1).wait_for()
        pg.locator('.d-dok').nth(1).locator('.d-name', has_text='Entlassungsbericht').click()
        # HEIC kann dieser Browser nicht anzeigen: Platzhalter, geht trotzdem mit; hier wieder entfernt
        pg.locator('.d-dazu').click()
        datei(b'\0\0\0\x18ftypheic' + b'\0' * 300, 'image/heic')
        pg.locator('.d-dok').nth(2).get_by_text('Vorschau hier nicht möglich').wait_for()
        pg.locator('.d-dok').nth(2).get_by_role('button', name='Entfernen').click()
        self.assertEqual(pg.locator('.d-dok').count(), 2)
        self.passt(pg)
        for k in pg.locator('.d-liste button:visible').all():
            self.assertGreaterEqual(k.bounding_box()['height'], 43)
        pg.evaluate('scrollTo(0, 0)')
        self.bild(pg, name)
        self.bild(pg, f'{name}-ganz', full_page=True)
        pg.locator('button.haupt').click()
        pg.locator('.pruef', has_text='Impfpass (2 Seiten), Entlassungsbericht (PDF)').wait_for()
        pg.locator('nav.unten .zweit').click()                                              # zurück: alles noch da
        self.assertEqual(pg.locator('.d-seite').count(), 3)
        pg.locator('button.haupt').click()
        pg.locator('.pruef').first.wait_for()
        pg.wait_for_timeout(max(0, 9.5 - (time.monotonic() - offen)) * 1000)
        if name == 'handy':                                                                 # Netz weg: nichts verloren, der zweite Versuch gelingt
            pg.route('**/datei', lambda r: r.abort())
            pg.locator('button.haupt').click()
            pg.locator('.status', has_text='unterbrochen').wait_for(timeout=20000)
            pg.unroute('**/datei')
        pg.locator('button.haupt').click()
        pg.locator('.fertig').wait_for()
        return e['id']

    def test_ganzer_weg(self):
        self.fehler = []
        self.assertEqual(self.php('verbinden', 'a' * 64)['ok'], True)
        self.anlegen()
        for name, geraet in GERAETE.items():
            with self.subTest(name):
                nr = self.ausfuellen(name, *geraet)
                e = self.php('holen', nr)
                self.assertEqual((e['ok'], e['status']), (True, 'ausgefuellt'), e['meldung'])
                self.assertIn('Dokumente vom Patienten: Impfpass (2 Seiten), Entlassungsbericht (PDF)', e['akte'])
                aus = subprocess.run(['php', '-r', DOKUMENTE, '--', str(ROOT), f'{self.tmp}/module'], check=True, capture_output=True, text=True).stdout
                self.assertEqual(json.loads(aus), {'neu': 2, 'fehlt': 0, 'offen': 0, 'hinweis': ''})
        self.assertEqual(self.fehler, [])
        self.praxis(nr)

    def praxis(self, nr):
        # Ein Dokument geprüft, eines nicht: Die zusätzliche Marke muss auch am Handy passen
        db = sqlite3.connect(f'{self.tmp}/module/fragebogen/fragebogen.db')
        for i, viren in enumerate(('sauber', 'ungeprueft')):
            db.execute('UPDATE anlagen SET viren = ? WHERE rowid IN (SELECT rowid FROM anlagen WHERE einladung = ? ORDER BY rowid LIMIT 1 OFFSET ?)', (viren, nr, i))
        db.commit()
        db.close()
        for breite in (390, 820, 1024, 1440):
            pg = self.seite(f'http://127.0.0.1:{self.ports["module"]}/fragebogen/?reiter=ausgefuellt&id={nr}', breite, 1000)
            self.assertEqual(pg.locator('[data-fb-dok]').count(), 2)
            self.assertEqual(pg.locator('.vg-liste >> text=2 Dokumente prüfen').count(), len(GERAETE))
            self.assertEqual(pg.locator('.fb-dok-kopf >> text=nicht auf Viren geprüft').count(), 1)
            self.passt(pg)
            pg.locator('#dokumente').evaluate('e => scrollBy(0, e.getBoundingClientRect().top - 140)')
            self.bild(pg, f'praxis-{breite}')
        # Die PDF: zwei Seiten, die erste hoch, die zweite nach dem Drehen auch
        adresse = pg.locator('[data-fb-dok] a', has_text='Ansehen').first.get_attribute('href')
        a = pg.request.get(f'http://127.0.0.1:{self.ports["module"]}{adresse}')
        self.assertEqual((a.status, a.headers['content-type'], a.body()[:5]), (200, 'application/pdf', b'%PDF-'))
        with open(f'{self.tmp}/pass.pdf', 'wb') as f:
            f.write(a.body())
        aus = subprocess.run(['pdfinfo', '-l', '9', f'{self.tmp}/pass.pdf'], capture_output=True, text=True, check=True).stdout
        masse = [x.split()[3:6:2] for x in aus.splitlines() if x.startswith('Page ') and ' size:' in x]
        self.assertEqual([float(b) < float(h) for b, h in masse], [True, True], masse)
        if os.environ.get('KARTEN_BILDER'):
            subprocess.run(['pdftoppm', '-r', '60', '-png', f'{self.tmp}/pass.pdf', f'{os.environ["KARTEN_BILDER"]}/dokumente-pdf'], check=True)
        pg.locator('[data-fb-dok] summary', has_text='Bezeichnung ändern').first.click()
        pg.locator('[data-fb-dok] input[name=name]:visible').fill('Impfpass 2026')
        pg.locator('[data-fb-dok] .fb-dok-name button').first.click()
        pg.get_by_text('Bezeichnung geändert.').wait_for()
        self.assertEqual(pg.locator('[data-fb-dok] b').first.inner_text(), 'Impfpass 2026')
        pg.locator('[data-fb-dok]').nth(1).get_by_role('button', name='Verwerfen').click()
        self.assertIn('Die Datei wird gelöscht', pg.locator('.loeschen-frage').inner_text())
        pg.locator('.loeschen-frage').get_by_role('button', name='Ja').click()
        pg.locator('[data-fb-dok] >> text=verworfen').first.wait_for()
        self.assertEqual(self.fehler, [])


if __name__ == '__main__':
    unittest.main()
