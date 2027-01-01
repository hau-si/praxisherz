"""Im echten Browser (Chromium über Playwright) gegen die Vorschau mit erfundenen Daten:
- Karte: „In T2med übernehmen?“ nur mit Zugang aus T2med und gleichem Patienten; „Nein“ mit Rückgängig, „Übernehmen“, bei GDT nur „noch eintragen“ mit „Erledigt“.
- Telefon: Das angeklickte Anliegen wählt den Patienten des Tabs, das beim Öffnen vorgewählte nie, „Neu laden“ verdrängt niemanden.
- Kasse: Adresse für den Beleg nur nach Klick beim Patienten speichern, eine vorhandene nur nach Rückfrage ersetzen.
Aufruf: python3 -B -m unittest -v tests/browser/test_t2med_kontakt.py"""
import datetime
import json
import os
import pathlib
import shutil
import socket
import subprocess
import tempfile
import time
import unittest
import zoneinfo

try:
    from playwright.sync_api import sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser') if os.path.exists(c)), None)
MAX = {'name': 'Max Mustermann', 'vorname': 'Max', 'nachname': 'Mustermann', 'geburtsdatum': '1970-04-01', 'nummer': '4711'}
# Stand im Verzeichnis: erst so, wie T2med ihn hat, dann neue Werte aus einem Modul
PRIVAT = ('ustermann', '4711', '1970', 'example.org', '1705550')   # darf in keiner Adresse stehen
PHP = '''require $argv[3] . '/core/php/Verzeichnis.php'; $v = 'Praxisherz\\\\Core\\\\Verzeichnis'; $v::$ordner = $argv[1];
$m = json_decode($argv[2], true); $wer = ['nummer' => '4711', 'vorname' => 'Max', 'nachname' => 'Mustermann', 'geburtsdatum' => '1970-04-01'];
if (isset($m['leeren'])) {
    $db = new PDO("sqlite:$argv[1]/patienten.sqlite");
    $db->exec("UPDATE patienten SET email = '' WHERE nummer = '4711'"); $db->exec("DELETE FROM t2med_offen");
} elseif ($v::melden($m + ['format' => 1, 'patient' => $wer, 'wer' => 'Test', 'kontakt_bestaetigt' => true], 'telefon') !== 'ok') exit(1);'''

# Alles auf einmal an einem Patienten: Heim, zwei Auskunftspersonen, Notizzettel (dazu Recall aus init-recall.php)
VOLL = r'''[, $root, $dir] = $argv; require $root . '/core/php/bootstrap.php'; $v = Praxisherz\Core\Verzeichnis::class; $v::$ordner = $dir;
$max = (int)$v::nachPatientennummer('4711')['rid'];
$v::auskunftSpeichern($max, 0, ['name' => 'Anna Beispiel', 'art' => 'ehe', 'art_text' => 'Ehefrau', 'telefon' => '0170 1112223', 'umfang' => 'alles'], 'Test');
$v::auskunftSpeichern($max, 0, ['name' => 'Tom Muster', 'art' => 'kind', 'telefon' => '030 7778889', 'umfang' => 'termine'], 'Test');
$heim = $v::speichern(0, ['name' => 'Pflegeheim Beispielberg', 'kurz' => 'APH Beispielberg', 'gruppe' => 'Pflegeheim', 'telefon' => '030 5550000'], 'fest', 'Test');
$v::heimSetzen($max, $heim, 0, '112', 'Test'); $v::notizSpeichern($max, 'hört schlecht', 'Test');'''
MERKBLATT = r'''[, $root, $daten] = $argv; putenv("PRAXISHERZ_DATEN=$daten"); putenv("PRAXISHERZ_SUITE_HILFE=$root/core/php/modul/Praxisherz.php");
require $root . '/modules/dokumente/src/bootstrap.php'; require $root . '/modules/dokumente/tests/hilfe.php'; PraxisherzDokumente\Speicher::$data = $daten;
PraxisherzDokumente\Merkblatt::hochladen(dk_text_pdf([['Beispiel']]), 'Rückenübungen.pdf', 0, ['login' => 'anna', 'name' => 'Anna Beispiel']);'''


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class T2medKontakt(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.tmp = tempfile.mkdtemp(prefix='ph-t2med-')
        cls.server = None
        env = dict(os.environ, VORSCHAU_DATEN=f'{cls.tmp}/kasse', VORSCHAU_VERSAND='1', OMP_THREAD_LIMIT='1')
        still = {'cwd': ROOT, 'check': True, 'stdout': subprocess.DEVNULL, 'stderr': subprocess.DEVNULL}
        subprocess.run(['php', 'scripts/kasse-vorschau/init.php'], env=env, **still)
        env = dict(env, VORSCHAU_DATEN=f'{cls.tmp}/module', VORSCHAU_KASSE=f'{cls.tmp}/kasse', PHP_CLI_SERVER_WORKERS='3')
        subprocess.run(['php', 'scripts/modul-vorschau/init.php'], env=env, **still)
        subprocess.run(['php', 'scripts/modul-vorschau/init-karte.php', f'{cls.tmp}/module', f'{cls.tmp}/kasse'], env=env, **still)
        os.makedirs(f'{cls.tmp}/module/meldungen', mode=0o700, exist_ok=True)   # Meldungen der Module an die Basis (sonst legt sie die Basis an)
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

    def stand(self, **m):
        subprocess.run(['php', '-r', PHP, '--', f'{self.tmp}/module/patienten', json.dumps(m), str(ROOT)], check=True, capture_output=True, timeout=30)

    def seite(self, breite=1440):
        pg = self.browser.new_page(viewport={'width': breite, 'height': 1000})
        self.addCleanup(lambda: (pg.unroute_all(behavior='ignoreErrors'), pg.close()))
        self.fehler, self.adressen, self.gesendet = [], [], []
        pg.on('pageerror', lambda e: self.fehler.append(str(e)))
        pg.on('request', lambda r: self.adressen.append(r.url))
        pg.on('request', lambda r: self.gesendet.append(json.loads(r.post_data)) if r.method == 'POST' and '"aktion":"t2med' in (r.post_data or '') else None)
        return pg

    def mit(self, patient, breite=1440):
        """Karte in Dokumente (übernimmt den Zugang nicht selbst) mit einem Patienten des Tabs wie nach dem Aufruf aus T2med."""
        pg = self.seite(breite)
        pg.goto(self.url + '/telefon/anrufe', wait_until='domcontentloaded')
        pg.evaluate("p => sessionStorage.setItem('ph-patient', JSON.stringify(Object.assign({id: 'a'.repeat(16), zeit: Date.now()}, p)))", patient)
        pg.goto(self.url + '/dokumente/?id=1', wait_until='networkidle')
        pg.locator('.pk-offen').first.wait_for(state='attached')
        return pg

    def fertig(self, pg):
        self.assertEqual(self.fehler, [])
        # /patienten/wahl ist die Suche im Verzeichnis (eigene Route der Basis), nicht die Karte
        self.assertFalse([a for a in self.adressen if '/patienten/wahl' not in a and any(x in a for x in PRIVAT)], 'Angaben zum Patienten in einer Adresse')
        self.assertLessEqual(pg.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0)

    T2MED = dict(MAX, modul='telefon', pfad='/telefon', ref='ctx-vorschau', csrf='x')

    def test_uebernehmen_und_nein(self):
        self.stand(leeren=1)
        self.stand(handy='0170 5550001', email='max@example.org')
        for breite in (1440, 390):
            pg = self.mit(self.T2MED, breite)
            fragen = pg.locator('.pk-t2med')
            self.assertEqual(fragen.count(), 2)
            self.assertIn('0170 5550001 in T2med übernehmen?', fragen.first.inner_text())
            self.fertig(pg)
        pg = self.mit(self.T2MED)
        pg.locator('.pk-t2med', has_text='max@example.org').get_by_role('button', name='Nein').click()
        pg.locator('.pk-t2med.rueck').get_by_role('button', name='Rückgängig').click()
        mail = pg.locator('.pk-t2med', has_text='max@example.org in T2med übernehmen?')
        mail.wait_for()
        mail.get_by_role('button', name='Nein').click()
        pg.locator('.pk-t2med.rueck').wait_for()
        # Übernehmen: geschrieben wird in dem Modul, das den Zugang hat; ein Fehler bleibt stehen, die Frage auch
        antwort = {'status': 422, 'body': json.dumps({'error': 'T2med ist nicht erreichbar.'})}
        pg.route('**/telefon/patient-karte', lambda r: r.fulfill(content_type='application/json', **antwort)
                 if 't2med-uebernehmen' in (r.request.post_data or '') else r.continue_())
        handy = pg.locator('.pk-t2med', has_text='0170 5550001')
        handy.get_by_role('button', name='Übernehmen').click()
        handy.get_by_text('T2med ist nicht erreichbar.').wait_for()
        self.assertTrue(handy.get_by_role('button', name='Übernehmen').is_enabled())
        # T2med nennt keine Versionsnummer: erst entscheiden, mit dem Wert, der dort steht
        frage = {'satz': 'In T2med steht: 0170 5559999. Ersetzen durch 0170 5550001?', 'alt': '0170 5559999'}
        antwort.update(status=200, body=json.dumps({'ok': True, 'frage': frage}))
        handy.get_by_role('button', name='Übernehmen').click()
        steht = pg.locator('.pk-t2med', has_text=frage['satz'])
        steht.wait_for()
        self.assertEqual(steht.get_by_role('button').all_inner_texts(), ['Ersetzen', 'Zusätzlich eintragen', 'Nicht ändern'])
        self.fertig(pg)
        antwort.update(status=200, body=json.dumps({'ok': True, 'meldung': 'Handynummer in T2med eingetragen.'}))
        steht.get_by_role('button', name='Ersetzen').click()
        steht.wait_for(state='detached')
        self.assertEqual((self.gesendet[-1]['wahl'], self.gesendet[-1]['alt']), ('ersetzen', '0170 5559999'))
        letzte = self.gesendet[-1]
        self.assertEqual((letzte['aktion'], letzte['feld'], letzte['kontext']), ('t2med-uebernehmen', 'handy', 'ctx-vorschau'))
        self.assertNotIn('wert', letzte)   # der Server nimmt den Wert aus dem Verzeichnis
        self.fertig(pg)
        # „Nein“ gilt für diesen Wert, eine neue Adresse fragt wieder
        self.assertEqual(self.mit(self.T2MED).locator('.pk-t2med', has_text='max@example.org').count(), 0)
        self.stand(email='max2@example.org')
        self.assertEqual(self.mit(self.T2MED).locator('.pk-t2med', has_text='max2@example.org').count(), 1)

    def test_alles_zugleich(self):
        """Heim, Auskunft, Recall, Notiz, T2med-Frage, „Daten prüfen“, Hausbesuch und Merkblatt an einer Karte: jedes einmal,
        Fragen zuerst, der Rest hinter „+N“, nichts zu breit."""
        subprocess.run(['php', 'scripts/modul-vorschau/init-recall.php', f'{self.tmp}/module'], cwd=ROOT, check=True, capture_output=True, timeout=30)
        subprocess.run(['php', '-r', VOLL, '--', str(ROOT), f'{self.tmp}/module/patienten'], check=True, capture_output=True, timeout=30)
        subprocess.run(['php', '-r', MERKBLATT, '--', str(ROOT), f'{self.tmp}/module/dokumente'], check=True, capture_output=True, timeout=30)
        for ordner in ('hausbesuche', 'kontaktliste'):
            os.makedirs(f'{self.tmp}/module/{ordner}', mode=0o700, exist_ok=True)
        self.stand(leeren=1)
        self.stand(handy='0170 5550001', email='max@example.org')
        for breite in (1440, 1024, 390):
            with self.subTest(breite=breite):
                pg = self.mit(self.T2MED, breite)
                k = pg.locator('.patient-karte').first
                k.locator('.pk-recall').first.wait_for(state='attached')
                k.locator('[data-pk-kachel="pruefen"]').wait_for()
                k.locator('[data-pk-kachel="hausbesuch"]').wait_for()
                teile = {'.pk-heim': 1, '.pk-ausk': 1, '.pk-recall': 1, '.pk-notiz': 1, '.pk-t2med': 2,
                         **{f'[data-pk-kachel="{n}"]': 1 for n in ('uebersicht', 'erinnern', 'merkblatt', 'liste', 'hausbesuch', 'pruefen',
                                                                     'frage-email', 'frage-sms', 'frage-erinnerung')}}
                self.assertEqual({x: k.locator(x).count() for x in teile}, teile)
                rand = k.bounding_box()
                for x in k.locator('button:visible, a:visible').all():
                    b = x.bounding_box()
                    if not x.evaluate("e => !!e.closest('.schmal .pk-raster')"):         # am Handy lassen sich die Icons wischen
                        self.assertLessEqual(b['x'] + b['width'], rand['x'] + rand['width'] + 1, x.inner_text())
                self.assertLess(k.bounding_box()['height'], {1440: 100, 1024: 145, 390: 185}[breite])        # trotz allem schmal; am Handy steht die Frage an T2med ganz da
                plus = k.locator('.pk-plus button')
                self.assertRegex(plus.inner_text(), r'^\+\d+$')
                plus.click()
                stelle = k.evaluate("""k => ['.pk-t2med', '.pk-recall', '.pk-notiz', '.pk-ausk', '.pk-heim'].map((x) =>
                    [...k.querySelector('.pk-reihe').children].findIndex((e) => e.matches(x) || e.querySelector(x)))""")
                self.assertEqual(stelle, sorted(stelle))         # Fragen und Fälliges vor Notiz, Auskunft und Heim
                self.assertEqual(k.locator('.pk-reihe > li:not(.pk-plus):visible').count(), k.locator('.pk-reihe > li:not(.pk-plus)').count())
                self.fertig(pg)

    def test_nach_daten_pruefen(self):
        """Der Patient ändert beim Prüfen seine Handynummer: Nach „Übernehmen“ fragt dieselbe Karte gleich nach T2med."""
        self.stand(leeren=1)
        neu = '0170 5550077'

        def antwort(r):
            if 'pruefen-uebernehmen' in (r.request.post_data or ''):
                self.stand(handy=neu)
                r.fulfill(content_type='application/json', body=json.dumps({'ok': True, 'meldung': 'Übernommen.', 'pruefen': {'ziele': []}}))
                return
            a = r.fetch()
            j = a.json()
            j['pruefen'] = {'ziele': [], 'vergleich': {'kennung': 'a' * 16, 'zeilen': [{'was': 'Handynummer', 'bisher': '', 'neu': neu}]}}
            r.fulfill(response=a, json=j)
        pg = self.seite()
        pg.route('**/fragebogen/patient-karte', antwort)
        pg.goto(self.url + '/telefon/anrufe', wait_until='domcontentloaded')
        pg.evaluate("p => sessionStorage.setItem('ph-patient', JSON.stringify(Object.assign({id: 'a'.repeat(16), zeit: Date.now()}, p)))", self.T2MED)
        pg.goto(self.url + '/dokumente/?id=1', wait_until='networkidle')
        pg.locator('.pk-vergleich').get_by_role('button', name='Übernehmen').click()
        pg.locator('.pk-t2med', has_text=neu + ' in T2med übernehmen?').wait_for(timeout=8000)
        self.assertEqual(self.fehler, [])

    def test_nur_mit_zugang_und_gleichem_patienten(self):
        self.stand(leeren=1)
        self.stand(email='max3@example.org')
        for falsch in ({'nummer': '4712'}, {'geburtsdatum': '1970-04-02'}, {'quelle': 'telefonbuch'}):
            self.assertEqual(self.mit(dict(self.T2MED, **falsch)).locator('.pk-t2med').count(), 0, falsch)
        # Reines GDT: nur Hinweis mit „Erledigt“
        for gdt in ({'ref': 'gdt-' + 'a' * 32}, {'gdt': True}):
            pg = self.mit(dict(self.T2MED, **gdt))
            z = pg.locator('.pk-t2med', has_text='In T2med noch eintragen: ')
            self.assertEqual((z.count(), z.get_by_role('button').all_inner_texts()), (1, ['Erledigt']))
        z.get_by_role('button', name='Erledigt').click()
        pg.locator('.pk-t2med.rueck').wait_for()
        self.assertEqual(self.gesendet[-1]['aktion'], 't2med-erledigt')
        self.assertEqual(self.mit(self.T2MED).locator('.pk-t2med').count(), 0)

    def tab(self, pg):
        return pg.evaluate("(window.Praxisherz.patient.lesen() || {}).nummer || ''")

    def test_angeklicktes_anliegen_waehlt_den_patienten(self):
        pg = self.seite()
        pg.goto(self.url + '/telefon/', wait_until='networkidle')
        self.assertEqual(self.tab(pg), '', 'vorgewähltes Anliegen wählt niemanden')
        zeile = pg.locator(f".vg-zeile[href*='{datetime.datetime.now(zoneinfo.ZoneInfo('Europe/Berlin')).date():%Y%m%d}_081200'], .vg-zeile a[href*='_081200']").first
        zeile.click()
        pg.locator('[data-ph-oeffnet]').first.wait_for(state='attached')
        pg.wait_for_load_state('networkidle')
        self.assertEqual(self.tab(pg), '4711')
        # Inzwischen anderer Patient im Tab: „Neu laden“ verdrängt ihn nicht
        pg.evaluate("window.Praxisherz.patient.waehlen({quelle: 'telefonbuch', vorname: 'Erika', nachname: 'Musterfrau', geburtsdatum: '1985-05-12', nummer: '4712'})")
        pg.reload(wait_until='networkidle')
        self.assertEqual(self.tab(pg), '4712')
        # Nicht im Verzeichnis (nicht sicher zugeordnet): Klicken wählt niemanden
        pg.locator('.vg-zeile', has_text='Beispiel, Jonas').first.click()
        pg.wait_for_load_state('networkidle')
        self.assertEqual(self.tab(pg), '4712')
        self.assertEqual(self.fehler, [])

    def test_adresse_fuer_den_beleg_speichern(self):
        self.stand(leeren=1)
        pg = self.seite()
        pg.goto(self.url + '/kasse/', wait_until='networkidle')
        f = pg.frame_locator('iframe')
        f.locator('.invoice-cash').first.click()
        f.get_by_text('Ja, bar erhalten').click()
        f.get_by_text('Bezahlt ·').first.wait_for()
        f.locator('#receipt-mail', has_text='E-Mail-Adresse eingeben').click()
        merken = f.locator('#receipt-email-merken')
        self.assertFalse(merken.is_visible())
        f.locator('#receipt-email').fill('neu@example')
        f.locator('#receipt-email').fill('neu@example.org')
        merken.click()
        f.get_by_text('Adresse beim Patienten gespeichert.').wait_for()
        self.assertFalse(merken.is_visible())
        f.locator('#receipt-email').fill('neu2@example.org')
        merken.click()
        frage = f.locator('.ks-frage', has_text='Bisherige Adresse ersetzen?')
        self.assertIn('neu@example.org', frage.inner_text())
        frage.get_by_role('button', name='Ersetzen').click()
        f.get_by_text('Adresse beim Patienten gespeichert.').wait_for()
        self.assertFalse(merken.is_visible())
        self.assertEqual(self.fehler, [])
