"""Heimpatient: ein Haken klappt Heim, Wohnbereich und Zimmer auf, Bewohner hinzufügen, Zeile und Vorschlag der Patientenkarte, Fax ans Heim vorgewählt.
Vorschau-Server mit erfundenen Daten; PRAXISHERZ_BILDER=<Ordner> legt Bilder der Seiten ab."""
import contextlib
import json
import os
import pathlib
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time
import unittest

try:
    from playwright.sync_api import sync_playwright
except ImportError:
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)
ANLEGEN = r"""
[, $root, $dir] = $argv;
require $root . '/core/php/bootstrap.php';
$v = Praxisherz\Core\Verzeichnis::class; $v::$ordner = "$dir/patienten";
$a = $v::speichern(0, ['name' => 'Seniorenheim Beispiel', 'symbol' => 'pflegeheim', 'telefon' => '030 5550100', 'fax' => '030 5550199',
    'anschrift' => "Parkweg 1\n12345 Musterstadt"], 'fest');
$wb = $v::bereichSpeichern($a, 0, ['name' => 'Wohnbereich 1', 'telefon' => '030 5550120', 'fax' => '030 5550129', 'symbol' => 'EG']);
$v::bereichSpeichern($a, 0, ['name' => 'Wohnbereich 2', 'telefon' => '030 5550130', 'symbol' => '1']);
$b = $v::speichern(0, ['name' => 'Haus am See', 'symbol' => 'pflegeheim', 'telefon' => '030 7770100', 'fax' => '030 7770199'], 'fest');
$max = (int)$v::nachPatientennummer('4711')['rid'];
$v::heimSetzen($max, $a, $wb, '214', 'Test');
$rosa = $v::speichern(0, ['nummer' => '9101', 'vorname' => 'Rosa', 'nachname' => 'Heimlich', 'geburt' => '02.02.1935'], 'patient');
putenv("PRAXISHERZ_SUITE_HILFE=$root/core/php/modul/Praxisherz.php"); putenv("PRAXISHERZ_PATIENTEN_ORDNER=$dir/patienten");
putenv("PRAXISHERZ_DOKUMENTE_TELEFON=$dir/austausch/dokumente_telefon");
require $root . '/core/php/modul/Praxisherz.php';
require $root . '/modules/dokumente/src/bootstrap.php';
$GLOBALS['dk_test_modul'] = new PraxisherzModul('dokumente', [], "$dir/verbindungen", "$dir/schluessel");
PraxisherzDokumente\Speicher::$data = "$dir/dokumente";
$pdo = PraxisherzDokumente\Speicher::pdo();
PraxisherzDokumente\Faxen::favoritSetzen('030 7770199', true);
$dok = (int)$pdo->query("SELECT id FROM dokumente WHERE status = 'offen' ORDER BY id LIMIT 1")->fetchColumn();
$setz = $pdo->prepare("UPDATE dokumente SET quelle = ?, herkunft = ?, text = '', kern = '', p_nummer = ?, p_vorname = ?,
    p_nachname = ?, p_geb = ?, p_stand = 'telefonbuch', p_pid = '', p_bestaetigt = '' WHERE id = ?");
$setz->execute(['scan', '', '4711', 'Max', 'Mustermann', '1970-04-01', $dok]);
$zwei = (int)$pdo->query("SELECT id FROM dokumente WHERE status = 'offen' AND id != $dok ORDER BY id LIMIT 1")->fetchColumn();
$setz->execute(['fax', '0305550129', '9101', 'Rosa', 'Heimlich', '1935-02-02', $zwei]);
$fax = PraxisherzDokumente\Faxen::entwurf((string)file_get_contents(PraxisherzDokumente\Dokumente::pfad(PraxisherzDokumente\Dokumente::eins($dok))),
    'dokument', 'Befund', 'Anna', [], false, '', 'fax', ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01']);
echo json_encode(['heim' => $a, 'wb' => $wb, 'see' => $b, 'max' => $max, 'rosa' => $rosa, 'dok' => $dok, 'zwei' => $zwei, 'fax' => $fax]);
"""


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Heim(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-heim-')
        cls.server = None
        env = dict(os.environ, VORSCHAU_DATEN=cls.tmp, OMP_THREAD_LIMIT='1', PHP_CLI_SERVER_WORKERS='3')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], cwd=ROOT, env=env, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        cls.id = json.loads(subprocess.run(['php', '-r', ANLEGEN, '--', str(ROOT), cls.tmp], cwd=ROOT, env=env, check=True, capture_output=True, text=True).stdout)
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0))
            port = s.getsockname()[1]
        cls.url = f'http://127.0.0.1:{port}'
        cls.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'scripts/modul-vorschau/router.php'], cwd=ROOT, env=env, start_new_session=True,
                                      stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        for _ in range(100):
            try:
                socket.create_connection(('127.0.0.1', port), timeout=0.2).close()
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
        if cls.server:
            os.killpg(cls.server.pid, 15)   # eigene Gruppe: Server und seine Arbeiter
            cls.server.wait(timeout=10)
        shutil.rmtree(cls.tmp, ignore_errors=True)

    def seite(self, pfad, breite=1440):
        pg = self.browser.new_page(viewport={'width': breite, 'height': 1000})
        self.addCleanup(pg.close)
        self.fehler = []
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.goto(self.url + pfad, wait_until='networkidle')
        return pg

    def fertig(self, pg, name):
        if os.environ.get('PRAXISHERZ_BILDER'):
            pg.screenshot(path=f"{os.environ['PRAXISHERZ_BILDER']}/{name}.png", full_page=True)
        self.assertEqual(self.fehler, [])
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0, name + ': Seite zu breit')

    def test_haken_klappt_auf(self):
        for breite in (1440, 390):
            with self.subTest(breite=breite):
                pg = self.seite(f"/verwaltung/patienten?id={self.id['rosa']}", breite)
                haken, daheim = (pg.locator(f'label:has(> input[name=wohnform][value={w}])') for w in ('heim', 'wohnung'))
                heim, wb = pg.locator('select[name=heim]'), pg.locator('select[name=heim_bereich]')
                self.assertFalse(heim.is_visible())
                self.assertTrue(pg.locator('textarea[name=anschrift]').is_visible())
                haken.click()
                self.assertTrue(heim.is_visible())
                self.assertFalse(pg.locator('textarea[name=anschrift]').is_visible(), 'im Heim gilt dessen Anschrift')
                heim.select_option(str(self.id['heim']))
                self.assertEqual(wb.locator('option').count(), 3)
                wb.select_option(str(self.id['wb']))
                pg.locator('input[name=zimmer]').fill('12a')
                self.fertig(pg, f'haken-{breite}')
                daheim.click()                     # versehentlich: nichts ist verloren
                haken.click()
                self.assertEqual((heim.input_value(), wb.input_value(), pg.locator('input[name=zimmer]').input_value()), (str(self.id['heim']), str(self.id['wb']), '12a'))
                heim.select_option(str(self.id['see']))
                self.assertFalse(wb.is_visible(), 'ein Heim ohne Bereiche fragt nicht danach')
                self.assertEqual(wb.input_value(), '0')

    def test_bewohner(self):
        pg = self.seite(f"/verwaltung/patienten?art=fest&id={self.id['heim']}", 390)
        self.assertIn('Zi. 214', pg.locator('#bewohner').inner_text())
        pg.locator('[data-vz-bsuche]').fill('Heimlich')
        pg.get_by_text('Heimlich, Rosa').first.click()
        self.assertEqual(pg.locator('form[data-vz-bewohner] input[name=patient]').input_value(), str(self.id['rosa']))
        self.assertTrue(pg.locator('form[data-vz-bewohner] input[name=zimmer]').is_visible())
        self.fertig(pg, 'bewohner-390')

    def test_karte(self):
        for breite in (1440, 390):
            with self.subTest(breite=breite):
                pg = self.seite(f"/dokumente/?id={self.id['dok']}", breite)
                zeile = pg.locator('.patient-karte .pk-heim')
                zeile.wait_for(state='attached')
                if breite == 390:                    # am Handy hinter „+N“
                    pg.locator('.patient-karte .pk-plus button').click()
                self.assertTrue(zeile.is_visible())
                self.assertEqual(zeile.inner_text().replace('\xa0', ' '), 'Seniorenheim Beispiel · Wohnbereich 1 · Zi. 214')
                pg.locator('.patient-karte [data-pk-kachel="anrufen"]').click()
                rufe = pg.locator('.pk-nummern button').all_inner_texts()
                self.assertEqual([r for r in rufe if 'anrufen' in r], ['Wohnbereich anrufen · 030 5550120', 'Heim anrufen · 030 5550100'])
                self.fertig(pg, f'karte-{breite}')

    def test_vorschlag(self):
        pg = self.seite(f"/dokumente/?id={self.id['zwei']}", 390)
        frage = pg.locator('.pk-heimfrage')
        frage.wait_for()
        self.assertIn('Wohnt in Seniorenheim Beispiel · Wohnbereich 1?', frage.inner_text())
        self.fertig(pg, 'vorschlag-390')
        frage.get_by_role('button', name='Übernehmen').click()
        pg.locator('.pk-heim').wait_for()
        self.assertEqual(pg.locator('.pk-heimfrage').count(), 0)

    def test_fax(self):
        for breite in (1440, 390):
            with self.subTest(breite=breite):
                pg = self.seite(f"/dokumente/ausgang?id={self.id['fax']}", breite)
                name, nr = pg.locator('input[name="empf[0][name]"]'), pg.locator('input[name="empf[0][nummer]"]')
                self.assertEqual((name.input_value(), nr.input_value()), ('Seniorenheim Beispiel · Wohnbereich 1', '0305550129'))
                self.fertig(pg, f'fax-{breite}')
                pg.locator('[data-fx-wahl][data-nummer="0307770199"]').click()      # ein Klick ersetzt, kein zweiter Empfänger
                self.assertEqual(nr.input_value(), '0307770199')
                self.assertEqual([i.input_value() for i in pg.locator('[data-fx-empf] input[name$="[nummer]"]').all() if i.input_value()], ['0307770199'])

    def test_fax_nach_patientenwechsel(self):
        """Auf einem anderen PC wurde der Patient gewechselt: Das Fax geht nicht hinaus, und die alte Nummer kommt auch nach der Meldung nicht wieder."""
        with contextlib.closing(sqlite3.connect(f'{self.tmp}/patienten/patienten.sqlite')) as db, db:
            db.execute("UPDATE patienten SET heim = ? WHERE nummer = '4712'", (self.id['see'],))
        fax = f'{self.tmp}/dokumente/dokumente.db'
        with contextlib.closing(sqlite3.connect(fax)) as db, db:
            alt = db.execute('SELECT patient FROM faxe WHERE id = ?', (self.id['fax'],)).fetchone()[0]
        neu = json.dumps({'nachname': 'Musterfrau', 'vorname': 'Erika', 'geburtsdatum': '1985-05-12', 'nummer': '4712', 'quelle': 'telefonbuch'})
        pg = self.seite(f"/dokumente/ausgang?id={self.id['fax']}")
        nr = pg.locator('input[name="empf[0][nummer]"]')
        self.assertEqual(nr.input_value(), '0305550129')
        pg.locator('input[name="empf[0][name]"]').fill('Seniorenheim')        # etwas getippt, sonst gäbe es nichts wieder einzutragen
        try:
            with contextlib.closing(sqlite3.connect(fax)) as db, db:
                db.execute('UPDATE faxe SET patient = ? WHERE id = ?', (neu, self.id['fax']))
            pg.get_by_role('button', name='Fax senden').click()
            pg.get_by_text('inzwischen geändert').first.wait_for()
            pg.wait_for_load_state('networkidle')
            self.assertEqual((pg.locator('input[name="empf[0][name]"]').input_value(), nr.input_value()), ('Haus am See', '0307770199'))
            self.assertEqual(self.fehler, [])
            with contextlib.closing(sqlite3.connect(fax)) as db, db:
                self.assertEqual(db.execute('SELECT status, nummer FROM faxe WHERE id = ?', (self.id['fax'],)).fetchone(), ('entwurf', ''))
        finally:
            with contextlib.closing(sqlite3.connect(fax)) as db, db:
                db.execute('UPDATE faxe SET patient = ? WHERE id = ?', (alt, self.id['fax']))

    def test_eingaben_bleiben(self):
        """„Pflegeheim“ ohne Heim: Die Meldung der Basis (hier nachgestellt) verliert weder Wohnform noch Zimmer noch Wohnbereich."""
        pg = self.seite(f"/verwaltung/patienten?id={self.id['rosa']}")
        adresse = pg.url
        pg.locator('label:has(> input[name=wohnform][value=heim])').click()
        pg.locator('select[name=heim]').select_option(str(self.id['heim']))
        pg.locator('select[name=heim_bereich]').select_option(str(self.id['wb']))
        pg.locator('input[name=zimmer]').fill('77')

        def antwort(route):
            if route.request.method != 'POST':
                return route.continue_()
            r = route.fetch(url=adresse, method='GET')
            return route.fulfill(response=r, status=422, body=r.text().replace('<main', '<p class="error">Bitte prüfen.</p><main', 1))
        pg.route('**/verwaltung/patienten*', antwort)
        pg.locator('#vz-haupt button.primary').click()
        pg.get_by_text('Bitte prüfen.').wait_for()
        pg.locator('input[name=wohnform][value=heim]:checked').wait_for(state='attached')   # trägt das Skript erst nach dem Laden wieder ein
        self.assertEqual([pg.locator(f'[name={n}]').input_value() for n in ('heim', 'heim_bereich', 'zimmer')], [str(self.id['heim']), str(self.id['wb']), '77'])

    def test_senden_am_dokument(self):
        pg = self.seite(f"/dokumente/?id={self.id['dok']}")
        form = pg.locator('form:has(input[value="dok-senden"])')
        pg.locator('details:has(input[value="dok-senden"]) > summary').first.click()
        heim = form.locator('[data-dk-empf-heim]')
        self.assertTrue(heim.is_visible())
        self.assertEqual(form.locator('[data-dk-empf-nr]').inner_text(), '0305550129')
        self.fertig(pg, 'senden-1440')


if __name__ == '__main__':
    unittest.main()
