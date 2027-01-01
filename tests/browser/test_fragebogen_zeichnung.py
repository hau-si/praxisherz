"""Baustein „Auf Bild zeichnen“ im echten Browser, der ganze Weg: im Editor anlegen (Vorlage und eigenes Bild), einladen, über einen echten Briefkasten
mit Finger, Stift und Maus zeichnen, verschlüsselt absenden, in der Praxis ansehen und als PDF. Nur erfundene Daten; ohne Playwright übersprungen.
Mit KARTEN_BILDER=<Ordner> entstehen Bilder. Aufruf: python3 -B -m unittest -v tests/browser/test_fragebogen_zeichnung.py"""
import json
import math
import os
import re
import shutil
import subprocess
import sys
import tempfile
import time
import unittest

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from test_ablaeufe import BROWSER, ROOT, freier_port, sync_playwright, warten_auf  # noqa: E402

GERAETE = {'handy': (390, 844, 'touch', 0), 'handy-gross': (390, 844, 'touch', 2), 'hoch': (820, 1180, 'pen', 0), 'quer': (1180, 820, 'mouse', 0)}
PHP = r"""
[$wurzel, $ablage, $url, $was, $id, $name] = array_slice($argv, 1) + array_fill(0, 6, '');
require $wurzel . '/core/php/modul/Praxisherz.php'; require $wurzel . '/modules/fragebogen/src/bootstrap.php';
use PraxisherzFragebogen\{Boegen, Einladungen, Pdf, Speicher, Stiftdaten};
Speicher::$data = "$ablage/fragebogen"; Stiftdaten::$datei = "$ablage/stiftdaten.json";
$k = new PraxisherzModul('fragebogen', ['PRAXISHERZ_BENUTZER' => 'anna'], "$ablage/verbindungen", "$ablage/schluessel");
if ($was === 'verbinden') {
    foreach (Einladungen::liste('verschickt') as $e) Speicher::pdo()->prepare('DELETE FROM einladungen WHERE id = ?')->execute([$e['id']]);
    Speicher::setzen('bk_url', $url); Speicher::setzen('bk_schluessel', $k->verschluesseln($id, 'briefkasten')); Speicher::setzen('bk_version', '');
    echo json_encode(Einladungen::abgleichen($k, 'Praxis Dr. Beispiel') + ['fassung' => Speicher::wert('bk_version')]);
} elseif ($was === 'stift') {
    Speicher::setzen('stift_im_pdf', $id);
    echo json_encode(['id' => Boegen::speichern(0, 'Stiftprobe', '', true,
        ['einleitung' => '', 'bausteine' => [['id' => 'sign', 'typ' => 'unterschrift', 'frage' => 'Bitte unterschreiben', 'pflicht' => true]]], 'anna')]);
} elseif ($was === 'einladen') {
    $b = array_values(array_filter(Boegen::alle(), static fn($b) => $b['titel'] === ($id ?: 'Zeichenprobe')))[0];
    $e = Einladungen::anlegen($k, $b['id'], ['name' => $name, 'geburtsdatum' => '1970-04-01'], false, 'anna');
    echo json_encode(Einladungen::abgleichen($k, 'Praxis Dr. Beispiel') + ['id' => $e['id'], 'link' => Einladungen::link($k, Einladungen::eins($e['id']))]);
} else {
    $s = Einladungen::abgleichen($k, 'Praxis Dr. Beispiel'); $e = Einladungen::eins($id); $i = Einladungen::antworten($k, $e);
    echo json_encode($s + ['status' => $e['status'], 'inhalt' => $i, 'akte' => Boegen::akteText($e['bogen'], $i, $e['titel']),
        'pdf' => base64_encode($e['antworten'] !== '' ? Pdf::fragebogen($e, $i, 'Praxis Dr. Beispiel') : '')]);
}
"""


def bogen(x, y, rx, ry, von, bis, n=24):
    """Punkte auf einem Bogen, Anteile von Breite und Höhe des Bildes."""
    return [(x + rx * math.cos(von + (bis - von) * i / n), y + ry * math.sin(von + (bis - von) * i / n)) for i in range(n + 1)]


@unittest.skipUnless(sync_playwright and shutil.which('php') and shutil.which('node'), 'Playwright, php oder node fehlt')
class Zeichnung(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-zeichnung-')
        cls.server = []
        # Kopie des Briefkastens mit einer Fassung, die den Baustein kennt (die Versionsnummer im Repository steigt erst mit der Veröffentlichung)
        shutil.copytree(ROOT / 'briefkasten', f'{cls.tmp}/briefkasten', ignore=shutil.ignore_patterns('daten', 'tests'))
        ab = re.search(r"'zeichnung' => '([0-9A-Za-z.-]+)'", (ROOT / 'modules/fragebogen/src/Fachbaustein.php').read_text(encoding='utf-8'))[1]
        with open(f'{cls.tmp}/briefkasten/VERSION', 'w', encoding='utf-8') as f:
            f.write(ab + '\n')
        with open(f'{cls.tmp}/fristen.json', 'w', encoding='utf-8') as f:        # Löschfristen der Basis: nichts eingestellt
            json.dump({'fristen': {'format': 1, 'stand': 'ab' * 16, 'werte': {}, 'ruht': False}}, f)
        os.mkdir(f'{cls.tmp}/bk')
        with open(f'{cls.tmp}/bk/config.php', 'w', encoding='utf-8') as f:
            f.write("<?php return ['geheim' => '" + 'a' * 64 + "', 'ticket' => '" + 'b' * 64 + "', 'salz' => '" + 'c' * 32 + "'];")
        env = dict(os.environ, BRIEFKASTEN_TEST='1', BRIEFKASTEN_DATEN=f'{cls.tmp}/bk', VORSCHAU_DATEN=f'{cls.tmp}/module')
        still = {'env': env, 'stdout': subprocess.DEVNULL, 'stderr': subprocess.DEVNULL}
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, check=True, **still)
        cls.ports = {}
        for name, router, ordner in (('bk', f'{cls.tmp}/briefkasten/public/index.php', f'{cls.tmp}/briefkasten/public'),
                                     ('module', ROOT / 'scripts/modul-vorschau/router.php', ROOT)):
            cls.ports[name] = freier_port()
            cls.server.append(subprocess.Popen(['php', '-S', f'127.0.0.1:{cls.ports[name]}', str(router)], cwd=ordner, **still))
            warten_auf(cls.ports[name])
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
        for s in cls.server:
            s.terminate()
            s.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    def php(self, was, ident='', name=''):
        url = f'http://127.0.0.1:{self.ports["bk"]}'
        aus = subprocess.run(['php', '-r', PHP, '--', str(ROOT), f'{self.tmp}/module', url, was, ident, name], capture_output=True, text=True, check=False,
                             env=dict(os.environ, PRAXISHERZ_FRISTEN_DATEI=f'{self.tmp}/fristen.json'))
        self.assertEqual((aus.returncode, aus.stderr), (0, ''), aus.stdout[-2000:])
        return json.loads(aus.stdout)

    def seite(self, url, breite, hoehe, **mehr):
        ctx = self.browser.new_context(viewport={'width': breite, 'height': hoehe}, **mehr)
        self.addCleanup(ctx.close)
        pg = ctx.new_page()
        pg.set_default_timeout(8000)
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.on('console', lambda m: self.fehler.append(m.text) if 'Content Security' in m.text else None)
        if mehr.get('has_touch'):
            pg.add_init_script('window.rollt = 0; addEventListener("scroll", () => { window.rollt++; });')
        pg.goto(url, wait_until='networkidle')
        return pg

    def bild(self, ziel, name, **mehr):
        if os.environ.get('KARTEN_BILDER'):
            ziel.screenshot(path=f'{os.environ["KARTEN_BILDER"]}/bau-zeichnung-{name}.png', **mehr)

    def strich(self, pg, art, punkte):
        """Ein Strich mit Finger (echte Berührung), Stift oder Maus über das Protokoll des Browsers."""
        k = pg.locator('.z-bild').bounding_box()
        v = [float(x) for x in pg.locator('.z-bild').get_attribute('viewBox').split()]
        m = min(k['width'] / v[2], k['height'] / v[3])                                     # Bild mittig im Rahmen
        x0, y0 = k['x'] + (k['width'] - v[2] * m) / 2, k['y'] + (k['height'] - v[3] * m) / 2
        p = [(x0 + x * v[2] * m, y0 + y * v[3] * m) for x, y in punkte]
        cdp = pg.context.new_cdp_session(pg)
        if art == 'touch':
            cdp.send('Input.dispatchTouchEvent', {'type': 'touchStart', 'touchPoints': [{'x': p[0][0], 'y': p[0][1]}]})
            for x, y in p[1:]:
                cdp.send('Input.dispatchTouchEvent', {'type': 'touchMove', 'touchPoints': [{'x': x, 'y': y}]})
            cdp.send('Input.dispatchTouchEvent', {'type': 'touchEnd', 'touchPoints': []})
        else:
            for n, (x, y) in enumerate(p):
                cdp.send('Input.dispatchMouseEvent', {
                    'type': 'mouseMoved' if n else 'mousePressed', 'x': x, 'y': y, 'button': 'left', 'buttons': 1, 'clickCount': 1, 'pointerType': art})
            cdp.send('Input.dispatchMouseEvent', {
                'type': 'mouseReleased', 'x': p[-1][0], 'y': p[-1][1], 'button': 'left', 'buttons': 0, 'clickCount': 1, 'pointerType': art})
        cdp.detach()

    def anlegen(self):
        """Im Editor: Bogen mit Kopf und eigenem Bild; liefert nichts, der Bogen heißt „Zeichenprobe“."""
        pg = self.seite(f'http://127.0.0.1:{self.ports["module"]}/fragebogen/vorlagen?neu=1', 1440, 1100)
        pg.locator('input[name=titel]').fill('Zeichenprobe')
        pg.locator('[data-fb-neu]').click()
        pg.locator('.fb-art-mehr').select_option('zeichnung')
        self.assertEqual(pg.locator('.fb-bs-frage').input_value(), 'Wo tut es weh?')
        for n in ('Ganzer Körper', 'Rücken', 'Hände', 'Füße', 'Knie', 'Bauch', 'Kopf'):
            pg.locator('.fb-zwahl .vg-chip', has_text=n).click()
            self.assertEqual(pg.locator('.fb-zwahl .vg-chip.on').inner_text(), n)
            self.bild(pg.locator('.fb-zvorschau'), 'vorlage-' + n.split()[-1].lower().replace('ü', 'ue').replace('ö', 'oe').replace('ß', 'ss').replace('ä', 'ae'))
        self.bild(pg, 'editor')
        pg.locator('[data-fb-neu]').click()
        pg.locator('.fb-art-mehr').select_option('zeichnung')
        pg.locator('.fb-bs-frage').fill('Wo juckt es?')
        for i in range(3):
            pg.locator('.fb-zfarben input').nth(i).fill('')
        # erfundenes Bild (im Browser gezeichnet), als PNG gewählt; der Browser verkleinert, der Server prüft
        png = pg.evaluate("""() => { const c = document.createElement('canvas'); c.width = 1600; c.height = 1200; const x = c.getContext('2d'); x.fillStyle = '#fff';
            x.fillRect(0, 0, 1600, 1200);
            x.fillStyle = '#dfe9e5'; x.beginPath(); x.ellipse(800, 600, 600, 420, 0, 0, 7); x.fill();
            x.fillStyle = '#333'; x.font = '90px sans-serif'; x.fillText('Eigenes Beispielbild', 400, 640); return c.toDataURL('image/png').split(',')[1]; }""")
        import base64
        falsch = pg.locator('[data-fb-zdatei]')
        falsch.set_input_files({'name': 'text.png', 'mimeType': 'image/png', 'buffer': b'kein Bild'})
        pg.locator('.fb-zwahl .error', has_text='kein Bild').wait_for()
        pg.locator('[data-fb-zdatei]').set_input_files({'name': 'bild.png', 'mimeType': 'image/png', 'buffer': base64.b64decode(png)})
        pg.locator('.fb-zvorschau img').wait_for()
        self.bild(pg, 'editor-eigen')
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), 1440)
        pg.locator('.fb-speichern button.primary').click()
        pg.wait_for_url('**ok=bogen**')
        pg.get_by_label('Zeichenprobe bearbeiten').click()
        pg.locator('.fb-gl-zeile').nth(1).locator('button').first.click()
        pg.locator('.fb-zvorschau img').wait_for()                                           # gespeichert

    def ausfuellen(self, name, breite, hoehe, art, schrift):
        """Eine Einladung am Gerät ausfüllen und absenden; liefert die Kennung und die gezeichneten Striche."""
        e = self.php('einladen', name='Max Mustermann')
        self.assertTrue(e['ok'], e)
        pg = self.seite(e['link'], breite, hoehe, has_touch=art == 'touch', storage_state={'cookies': [], 'origins': [
            {'origin': f'http://127.0.0.1:{self.ports["bk"]}', 'localStorage': [{'name': 'ph-schrift', 'value': str(schrift)}]}]})
        offen = time.monotonic()
        pg.locator('input[type=date]').fill('1970-04-01')
        pg.locator('button.haupt').click()
        pg.locator('.z-bild').wait_for()
        self.assertEqual(pg.locator('.z-werkzeug button:disabled').count(), 2)
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), breite, 'Seite breiter als der Bildschirm')
        for knopf in pg.locator('.zeichnen button').all():
            self.assertGreaterEqual(knopf.bounding_box()['height'], 43)
        pg.locator('.z-bild').scroll_into_view_if_needed()
        rolle = pg.evaluate('scrollY')
        striche = pg.locator('.z-bild g path')
        self.strich(pg, art, bogen(.32, .15, .05, .06, 0, 5.5))
        self.assertEqual(striche.count(), 1)
        pg.locator('.z-farbe').nth(1).click()
        self.strich(pg, art, bogen(.75, .27, .1, .04, .4, 2.7))
        pg.locator('.z-farbe').nth(2).click()
        self.strich(pg, art, [(.18, .6)])                                                    # Tupfer
        self.strich(pg, art, [(.2, .3), (.25, .6), (.3, .95)])                                # langer Zug nach unten: Seite bleibt stehen
        self.assertEqual((striche.count(), pg.evaluate('scrollY')), (4, rolle))
        pg.locator('.z-werkzeug button').nth(0).click()
        self.assertEqual(striche.count(), 3)
        pg.locator('.z-werkzeug button').nth(1).click()
        self.assertEqual(striche.count(), 0)
        pg.locator('.z-werkzeug button').nth(0).click()                                       # auch „Alles löschen“ lässt sich zurücknehmen
        self.assertEqual(striche.count(), 3)
        pg.evaluate('scrollTo(0, 0)')
        self.bild(pg, name)
        self.bild(pg, name + '-ganz', full_page=True)
        pg.locator('button.haupt').click()
        pg.locator('.z-bild image').wait_for()                                                # eigenes Bild, eine Farbe ohne Namen
        self.assertEqual(pg.locator('.z-farbe').count(), 0)
        self.strich(pg, art, [(.4, .4), (.6, .6)])
        self.bild(pg, name + '-eigen')
        pg.locator('nav.unten .zweit').click()                                                # zurück: Zeichnung noch da
        self.assertEqual(striche.count(), 3)
        pg.locator('button.haupt').click()
        self.assertEqual(striche.count(), 1)
        pg.locator('button.haupt').click()
        pg.locator('.pruef', has_text='eingezeichnet: pochend, drückend, stechend').wait_for()
        pg.wait_for_timeout(max(0, 9.5 - (time.monotonic() - offen)) * 1000)                # Briefkasten nimmt nichts in den ersten acht Sekunden
        pg.locator('button.haupt').click()
        pg.locator('.fertig').wait_for()
        return e['id']

    def test_ganzer_weg(self):
        self.fehler = []
        self.assertEqual(self.php('verbinden', 'a' * 64)['ok'], True)
        self.anlegen()
        letzte = ''
        for name, (breite, hoehe, art, schrift) in GERAETE.items():
            with self.subTest(name):
                letzte = self.ausfuellen(name, breite, hoehe, art, schrift)
                e = self.php('holen', letzte)
                self.assertEqual((e['ok'], e['status'], e['inhalt'].get('unklar')), (True, 'ausgefuellt', None), e['meldung'])
                kopf, eigen = [w['striche'] for w in e['inhalt']['antworten'].values()]
                self.assertEqual(([s[0] for s in kopf], [len(s) for s in kopf][2], [s[0] for s in eigen]), ([0, 1, 2], 3, [0]))
                # Der Bogen liegt, wo gezeichnet wurde (Mitte .32/.15 des Bildes)
                xs, ys = kopf[0][1::2], kopf[0][2::2]
                for ist, soll in ((min(xs), 270), (max(xs), 370), (min(ys), 90), (max(ys), 210)):
                    self.assertAlmostEqual(ist, soll, delta=12)
                self.assertLess(len(json.dumps(e['inhalt'])), 1500)
                self.assertIn('Schmerzbild: siehe Dokument (pochend, drückend, stechend)', e['akte'])
        self.assertEqual(self.fehler, [])
        # Praxis: Zeichnung in der ausgefüllten Einladung, frühere zum Aufklappen, PDF
        import base64
        pdf = f'{self.tmp}/bogen.pdf'
        with open(pdf, 'wb') as f:
            f.write(base64.b64decode(e['pdf']))
        if shutil.which('pdftoppm') and os.environ.get('KARTEN_BILDER'):
            subprocess.run(['pdftoppm', '-r', '110', '-png', pdf, f'{os.environ["KARTEN_BILDER"]}/bau-zeichnung-pdf'], check=True)
        for breite in (1440, 390):
            pg = self.seite(f'http://127.0.0.1:{self.ports["module"]}/fragebogen/?reiter=ausgefuellt&id={letzte}', breite, 1000)
            self.assertEqual(pg.locator('.fb-antworten > tbody > tr > td > .fb-zeichnung > svg.fb-zbild').count(), 2)
            frueher = pg.locator('.fb-zfrueher').first
            self.assertGreaterEqual(frueher.locator('details').count(), 1)
            frueher.locator('summary').first.click()
            self.assertTrue(frueher.locator('svg.fb-zbild').first.is_visible())
            self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), breite)
            pg.locator('.fb-antworten').scroll_into_view_if_needed()
            self.bild(pg, f'praxis-{breite}', full_page=True)
        self.assertEqual(self.fehler, [])

    def test_strichverlauf(self):
        """Unterschrift mit Verlauf: ohne Hinweis am Feld, verschlüsselt ins PDF, im Browser geöffnet; ausgeschaltet geht nichts davon hinaus."""
        import base64
        sys.path.insert(0, str(ROOT / 'core/lib'))
        from praxisherz import stiftschluessel as sk
        self.fehler = []
        with open(f'{self.tmp}/module/stiftdaten.json', 'w', encoding='utf-8') as f:
            json.dump(sk.fuer_modul('erfunden-1'), f)
        self.assertEqual(self.php('verbinden', 'a' * 64)['ok'], True)
        for an in ('1', ''):
            self.php('stift', an)
            e = self.php('einladen', 'Stiftprobe', 'Max Mustermann')
            pg = self.seite(e['link'], 390, 844, has_touch=True)
            offen = time.monotonic()
            pg.locator('input[type=date]').fill('1970-04-01')
            pg.locator('button.haupt').click()
            feld = pg.locator('.unterschrift canvas')
            feld.wait_for()
            pg.wait_for_timeout(200)
            self.assertNotIn('Tempo', pg.locator('body').inner_text())        # steht in der Datenschutzinformation der Praxis
            self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), 390)

            def strich(punkte, art='pen', pg=pg, feld=feld):
                k = feld.bounding_box()
                cdp = pg.context.new_cdp_session(pg)
                for n, (x, y) in enumerate(punkte):
                    cdp.send('Input.dispatchMouseEvent', {'type': 'mouseMoved' if n else 'mousePressed', 'x': k['x'] + x, 'y': k['y'] + y, 'button': 'left', 'buttons': 1,
                                                          'clickCount': 1, 'pointerType': art, 'force': .5})
                    pg.wait_for_timeout(20)
                cdp.send('Input.dispatchMouseEvent', {'type': 'mouseReleased', 'x': k['x'] + x, 'y': k['y'] + y, 'button': 'left', 'buttons': 0,
                                                      'clickCount': 1, 'pointerType': art})
                cdp.detach()
            strich([(20, 20), (60, 60)])
            pg.get_by_role('button', name='Neu unterschreiben').click()
            strich([(40, 120), (80, 60), (120, 130), (160, 70)])
            pg.locator('button.haupt').click()
            pg.locator('.pruef').first.wait_for()
            pg.locator('nav.unten .zweit').click()                   # zurück und ein Strich dazu: Der Verlauf geht weiter
            feld.wait_for()
            pg.wait_for_timeout(200)
            strich([(180, 100), (260, 90)])
            self.bild(pg, 'unterschrift' + ('-verlauf' if an else ''))
            pg.locator('button.haupt').click()
            pg.locator('.pruef').first.wait_for()
            pg.wait_for_timeout(max(0, 9.5 - (time.monotonic() - offen)) * 1000)
            pg.locator('button.haupt').click()
            pg.locator('.fertig').wait_for()
            e = self.php('holen', e['id'])
            self.assertEqual((e['ok'], e['status'], 'stift' in e['inhalt'], 'nachweis' in e['inhalt']), (True, 'ausgefuellt', False, bool(an)), e['meldung'])
            with open(f'{self.tmp}/stift{an}.pdf', 'wb') as f:
                f.write(base64.b64decode(e['pdf']))
        for breite in (1440, 820, 390):
            pg = self.seite(f'http://127.0.0.1:{self.ports["module"]}/fragebogen/einstellungen#stiftdaten', breite, 1000)
            pg.locator('#stiftdaten summary').click()
            pg.locator('#stift-pdf').set_input_files(f'{self.tmp}/stift.pdf')
            pg.locator('#stift-los').click()
            pg.locator('#stift-status', has_text='keine Stiftdaten').wait_for()
            pg.locator('#stift-pdf').set_input_files(f'{self.tmp}/stift1.pdf')
            pg.locator('#stift-schluessel').fill(sk.fuer_blatt('erfunden-1')[0])
            pg.locator('#stift-los').click()
            pg.locator('#stift-status', has_text='Geöffnet.').wait_for()
            self.assertEqual(pg.locator('.stift-bild polyline').count(), 2)        # „Neu unterschreiben“ hat den ersten Versuch entfernt
            self.assertIn('Mit einem Stift geschrieben', pg.locator('#stift-ergebnis').inner_text())
            self.assertIn('mit Druck', pg.locator('#stift-ergebnis').inner_text())
            self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth'), breite)
            self.bild(pg.locator('#stiftdaten'), f'stift-einstellungen-{breite}')
        self.assertEqual(self.fehler, [])


if __name__ == '__main__':
    unittest.main()
