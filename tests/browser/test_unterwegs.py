"""„Unterwegs“ (Hausbesuche am Handy) im echten Browser bei 390 px, mit abgeschaltetem Server statt Netz: laden, ohne Netz eintragen,
Browser neu starten, abgleichen, einmal in der Praxis; Wartungsseite 503, fünf falsche Codes mit wartendem Umschlag, 24 Stunden mit gestellter Uhr, Sperre, neue Fassung während des
Tippens; der Speicher enthält keinen Namen im Klartext.
Nur Chromium – Safari und das iPhone prüft das nicht. Aufruf: python3 -B -m unittest -v tests/browser/test_unterwegs.py"""
import contextlib
import datetime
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
import zoneinfo

try:
    from playwright.sync_api import TimeoutError, sync_playwright
except ImportError:  # pragma: no cover
    sync_playwright = None

ROOT = pathlib.Path(__file__).resolve().parents[2]
BROWSER = next((c for c in ('/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser', '/opt/pw-browsers/chromium') if os.path.exists(c)), None)
ARGS = ['--no-sandbox', '--no-proxy-server']
IPHONE = ('Mozilla/5.0 (iPhone; CPU iPhone OS 26_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) '
          'Version/26.0 Mobile/15E148 Safari/604.1')
WEG = "Object.defineProperty(document, 'hidden', { value: %s, configurable: true }); document.dispatchEvent(new Event('visibilitychange'))"
ROUTER = 'tests/browser/unterwegs-vorschau.php'
CODE = '48291375'
# Alles, was der Browser für diese Seite aufhebt, als Text: IndexedDB mit Schlüsseln, Zwischenspeicher, localStorage, sessionStorage, Cookies, Titel, Adresse
SPEICHER = """async () => {
  const t = (x) => x instanceof ArrayBuffer ? new TextDecoder('latin1').decode(x) : ArrayBuffer.isView(x) ? new TextDecoder('latin1').decode(x)
    : x instanceof CryptoKey ? 'CryptoKey ' + x.extractable : x && typeof x === 'object' ? '{' + Object.entries(x).map(([k, v]) => k + '=' + t(v)).join(';') + '}' : String(x);
  const d = await new Promise((ja) => { const r = indexedDB.open('unterwegs'); r.onsuccess = () => ja(r.result); });
  const lesen = (f) => new Promise((ja) => { const r = f(d.transaction('g').objectStore('g')); r.onsuccess = () => ja(r.result); });
  const keys = await lesen((g) => g.getAllKeys()), werte = await lesen((g) => g.getAll());
  d.close();
  const pfade = [];
  for (const n of await caches.keys()) for (const r of await (await caches.open(n)).keys()) pfade.push(new URL(r.url).pathname);
  const felder = Object.fromEntries(keys.map((k, i) => [k, Object.keys(werte[i]).sort().join(' ')]));
  return { keys, felder, alles: werte.map(t).join('|'), pfade: pfade.sort(), namen: await caches.keys(),
    sonst: JSON.stringify({ ...localStorage }) + JSON.stringify({ ...sessionStorage }) + document.cookie + document.title + location.href };
}"""


@unittest.skipUnless(sync_playwright and shutil.which('php'), 'Playwright oder php fehlt')
class Unterwegs(unittest.TestCase):
    DRUCKE = {}

    def setUp(self):
        self.tmp = tempfile.mkdtemp(prefix='ph-unterwegs-')
        self.addCleanup(shutil.rmtree, self.tmp, True)
        self.daten = f'{self.tmp}/daten'
        os.mkdir(self.daten)
        self.env = dict(os.environ, HB_DATEN=self.daten, HB_LISTE='1', PHP_CLI_SERVER_WORKERS='3', **self.DRUCKE)
        self.php('tests/browser/hausbesuche-vorschau.php', 'init')
        self.kopplung = self.php(ROUTER, 'init')
        with socket.socket() as s:
            s.bind(('127.0.0.1', 0))
            self.port = s.getsockname()[1]
        self.server = None
        self.addCleanup(self.netz, False)
        self.netz(True)
        self.pw = sync_playwright().start()
        self.addCleanup(self.pw.stop)
        self.ctx = None
        self.addCleanup(self.zu)
        self.fehler = []

    def php(self, *was):
        return subprocess.run(['php', *was], cwd=ROOT, env=self.env, check=True, capture_output=True, text=True).stdout

    def netz(self, an):
        """Server an oder aus: „kein Netz“ so, wie es das Handy merkt – die Praxis antwortet nicht."""
        if self.server:
            os.killpg(self.server.pid, 15)
            self.server.wait(timeout=10)
            self.server = None
        if an:
            self.server = subprocess.Popen(['php', '-S', f'127.0.0.1:{self.port}', ROUTER], cwd=ROOT, env=self.env, start_new_session=True,
                                           stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            for _ in range(100):
                try:
                    socket.create_connection(('127.0.0.1', self.port), timeout=0.2).close()
                    return
                except OSError:
                    time.sleep(0.1)

    def zu(self):
        if self.ctx:
            self.ctx.close()
            self.ctx = None

    def auf(self, uhr=None):
        """Browser neu starten (gleicher Speicher) und die App öffnen."""
        self.zu()
        try:
            self.ctx = self.pw.chromium.launch_persistent_context(f'{self.tmp}/profil', args=ARGS, viewport={'width': 390, 'height': 844}, is_mobile=True, has_touch=True,
                                                                  locale='de-DE', **({'executable_path': BROWSER} if BROWSER else {}))
        except Exception as e:  # kein Browser installiert
            raise unittest.SkipTest(f'Kein Browser: {e}') from None
        s = self.s = self.ctx.new_page()
        s.set_default_timeout(20000)
        s.on('pageerror', lambda e: self.fehler.append(str(e)))
        s.on('console', lambda m: self.fehler.append(m.text) if 'Content Security Policy' in m.text or 'TrustedScript' in m.text else None)
        if uhr:
            s.clock.set_system_time(uhr)
        s.goto(f'http://localhost:{self.port}/unterwegs/')          # der Name, nicht die Zahl: so wird auch gekoppelt
        return s

    def oeffnen(self, code=CODE):
        self.s.fill('[name=code]', code)
        self.s.click('button:has-text("Öffnen")')

    def koppeln(self):
        s = self.auf()
        s.fill('[name=kopplung]', self.kopplung.lower())
        s.click('text=Weiter')
        for schlecht, text in (('123456', 'Reihe'), ('111111', 'dieselbe'), ('240535', 'Datum'), ('12345', 'sechs')):
            s.fill('[name=code]', schlecht)
            s.fill('[name=code2]', schlecht)
            s.click('button:has-text("Koppeln")')
            s.wait_for_selector(f'.fehler:has-text("{text}")')
        s.fill('[name=code]', CODE)
        s.fill('[name=code2]', CODE)
        s.click('button:has-text("Koppeln")')
        s.click('text=Besuche von heute holen')
        s.click('main button:has-text("Mitnehmen")')
        s.wait_for_selector('.auf:has-text("Musterfrau, Erika")')          # die Tour selbst; der Name steht auch schon in der Auswahl davor
        s.evaluate('navigator.serviceWorker.ready.then(() => 1)')

    def gesichert(self):
        """Warten, bis die Eintragung als Umschlag im Speicher liegt."""
        self.s.wait_for_function("() => document.querySelector('[data-stand]')?.textContent.length > 0")
        for _ in range(50):
            if any(k.startswith('u:') for k in self.s.evaluate(SPEICHER)['keys']):
                self.s.wait_for_timeout(1300)
                return
            self.s.wait_for_timeout(200)
        self.fail('Eintragung nicht gesichert')

    def frage(self, sql, datei='hausbesuche'):
        with contextlib.closing(sqlite3.connect(f'{self.daten}/{datei}.sqlite', timeout=5)) as c:
            return c.execute(sql).fetchall()

    def notiz(self, text='Lunge frei, trinkt wenig'):
        self.s.click('.auf:has-text("Musterfrau, Erika")')
        self.s.fill('[name=notiz]', text)
        self.gesichert()

    def tearDown(self):
        self.assertEqual(self.fehler, [])

    def test_ohne_netz_eintragen_und_abgleichen(self):
        self.koppeln()
        self.assertTrue(self.s.evaluate("navigator.serviceWorker.ready.then((r) => r.scope.endsWith('/unterwegs/'))"))
        # Kein Netz, Browser ganz neu: öffnet, Code, eintragen
        self.zu()
        self.netz(False)
        s = self.auf()
        self.oeffnen()
        s.wait_for_selector('.stand.gelb:has-text("Ohne Netz · Stand")')
        # Weg zur Tür und Entfernung sind dabei, Gesundheitsangaben und Ziffern nicht
        max_ = s.locator('.auf:has-text("Mustermann, Max")').inner_text()
        for wort in ('3. OG', 'Tür links', 'Musterfamilie'):
            self.assertIn(wort, max_)
        s.click('.auf:has-text("Mustermann, Max")')
        text = s.locator('main').inner_text()
        for wort in ('3. OG', 'Tür links', 'Musterfamilie', 'Eingang im Hof', '3,4 km Luftlinie'):
            self.assertIn(wort, text)
        self.assertNotRegex(text, r'KVB|GOÄ|HZV|Zone')
        self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth - document.documentElement.clientWidth'), 0)
        s.click('.besuchskopf button:has-text("Besuche")')
        self.assertNotRegex(s.evaluate('document.body.innerText'), r'(?i)palliativ|pflegegrad|014(1[0-8])')
        s.click('.auf:has-text("Musterfrau, Erika")')
        self.assertEqual([s.input_value(f'[name={k}]') for k in ('anamnese', 'befund', 'therapie')], ['', '', ''])          # nie vorausgewählt
        s.click('button:text-is("Lunge")')                                       # Textbaustein: hinein, heraus, wieder hinein
        s.click('button:text-is("Lunge")')
        self.assertEqual(s.input_value('[name=befund]'), '')
        s.click('button:text-is("Lunge")')
        s.fill('[name=therapie]', 'Ramipril abends')
        s.fill('[name=notiz]', 'Lunge frei, trinkt wenig')
        s.fill('[name=sys]', '135')
        s.fill('[name=dia]', '80')
        s.fill('[name=puls]', '1450')
        s.fill('[name=temp]', '37,2')
        s.wait_for_selector('text=Stimmt 1450?')
        s.fill('[name=puls]', '78')
        s.fill('[name=wunsch]', 'Rezept Paracetamol')
        s.wait_for_selector('text=Stimmt 1450?', state='hidden')
        s.click('button:has-text("Labor")')
        s.check('.punkte li:first-child input')
        s.wait_for_selector('text=1 von 4')
        self.gesichert()
        # Karte: erst fragen, nur die Adresse
        s.click('button:has-text("Karte")')
        self.assertTrue(s.get_attribute('.kartenfrage a', 'href').endswith('=Parkweg%201%2C%2012345%20Musterstadt'))
        self.assertTrue(s.get_attribute('.fest a', 'href').startswith('tel:'))
        # Browser wieder neu: alles noch da
        s = self.auf()
        self.oeffnen()
        s.click('.auf:has-text("Musterfrau, Erika")')
        self.assertEqual([s.input_value(f'[name={k}]') for k in ('befund', 'therapie', 'notiz', 'sys', 'puls', 'temp', 'wunsch')],
                         ['Lunge: seitengleich belüftet, keine Nebengeräusche.', 'Ramipril abends', 'Lunge frei, trinkt wenig', '135', '78', '37,2', 'Rezept Paracetamol'])
        self.assertTrue(s.is_checked('.punkte li:first-child input'))
        s.click('button:has-text("Besuch erledigt")')
        s.wait_for_selector('text=erledigt >> nth=0')
        s.wait_for_selector('.besuch.gruen .warten:has-text("wird noch abgeglichen")')
        s.click('text=Rückgängig')
        s.wait_for_selector('.besuch.rot')
        s.click('.besuch.rot button:has-text("Erledigt")')
        s.wait_for_selector('.besuch.gruen')
        s.wait_for_timeout(800)
        # Nichts im Klartext: weder im Speicher der Seite noch in den Dateien des Browsers; der Service Worker hat nur die Hülle
        x = s.evaluate(SPEICHER)
        for wort in ('Musterfrau', 'Erika', 'Hüfte', 'trinkt wenig', 'Ramipril', 'Paracetamol', 'Parkweg', CODE):
            self.assertNotIn(wort, x['alles'] + x['sonst'] + ''.join(x['keys']), wort)
        self.assertIn('CryptoKey false', x['alles'])
        self.assertEqual(x['pfade'], ['/unterwegs/' + d for d in ('', 'app.css', 'app.js', 'manifest.webmanifest', 'symbol-180.png', 'symbol-512.png')])
        self.assertEqual(sorted({k.split(':')[0] for k in x['keys']}), ['b', 'dek', 'e', 'gk', 'kopf', 'tresor', 'u'])
        # Offen lesbar sind nur Kennungen, Zeiten und der Zugang zum Abgeben. Kommt ein Feld dazu, hier bewusst eintragen
        self.assertLessEqual(set(x['felder'].pop('kopf').split()), {'abgabe', 'alt', 'dauerhaft', 'fehl', 'geraet', 'kontakt',
                                                                        'runden', 'salz', 'schluessel', 'tour', 'versatz', 'zuletzt'})
        self.assertEqual({(k.split(':')[0], v) for k, v in x['felder'].items()},
                         {('b', 'ct id iv'), ('dek', 'ct iv'), ('e', 'ct iv'), ('gk', ''), ('tresor', 'ct iv'), ('u', 'bericht ct epk geraet iv n')})
        self.assertEqual(len([k for k in x['keys'] if k.startswith('u:')]), 1, 'je Besuch nur der neueste Umschlag')
        # Während eines Updates antwortet der Server mit 503: Die App öffnet und behält alles
        pathlib.Path(f'{self.daten}/wartung').touch()
        self.netz(True)
        s = self.auf()
        for f in pathlib.Path(f'{self.tmp}/profil').rglob('*'):
            if f.is_file() and f.stat().st_size < 50_000_000:
                roh = f.read_bytes()
                for wort in ('Musterfrau', 'trinkt wenig', 'Paracetamol', CODE):
                    self.assertFalse(wort.encode() in roh or wort.encode('utf-16-le') in roh, f'{wort} in {f.name}')
        self.oeffnen()
        s.wait_for_selector('.besuch.gruen')
        s.click('nav button:has-text("Abgleich")')
        s.click('main button:has-text("Abgleichen")')
        s.wait_for_selector('text=Praxis nicht erreichbar. WLAN oder VPN prüfen.')
        self.assertEqual(self.frage('SELECT COUNT(*) FROM berichte'), [(0,)])
        # Wieder verbunden: einmal in der Praxis
        os.unlink(f'{self.daten}/wartung')
        s.click('main button:has-text("Abgleichen")')
        s.wait_for_selector('.gross:has-text("Alles in der Praxis")')
        s.click('main button:has-text("Abgleichen")')
        s.wait_for_selector('#meldung:has-text("Alles ist in der Praxis.")')
        self.assertEqual(self.frage('SELECT COUNT(*), MAX(wirkung), MAX(gesperrt) FROM berichte'), [(1, 1, 0)])
        self.assertEqual(self.frage("SELECT stand, erledigt_wer FROM besuche WHERE rid = 2"), [('erledigt', 'Carla Muster')])
        self.assertEqual(self.frage("SELECT COUNT(*) FROM punkte WHERE stand = 'erledigt'", 'kontaktliste'), [(1,)])
        p = self.ctx.new_page()
        p.goto(f'http://localhost:{self.port}/verwaltung/hausbesuche?id={self.frage("SELECT id FROM besuche WHERE rid = 2")[0][0]}')
        text = p.inner_text('.uw-bericht')
        for wort in ('Vom Handy', 'Lunge frei, trinkt wenig', 'RR 135/80 mmHg', 'Puls 78/min', 'Temperatur 37,2', 'Rezept Paracetamol', 'Labor'):
            self.assertIn(wort, text)
        if os.environ.get('HB_BILDER'):
            s.click('nav button:has-text("Besuche")')
            s.click('.auf:has-text("Musterfrau, Erika")')
            s.screenshot(path=os.environ['HB_BILDER'] + '/handy.png', full_page=True)
        # Ein Klick übernimmt alles in die Dokumentation am PC
        p.locator('.uw-bericht').get_by_role('button', name='In die Dokumentation').click()
        p.wait_for_selector('.uw-bericht .tag.ok:has-text("übernommen")')
        self.assertEqual([p.input_value(f'#doku [name={k}]') for k in ('befund', 'therapie', 'notiz', 'rr', 'puls', 'temp')],
                         ['Lunge: seitengleich belüftet, keine Nebengeräusche.', 'Ramipril abends', 'Lunge frei, trinkt wenig', '135/80', '78', '37,2'])
        self.assertIsNone(p.evaluate('navigator.serviceWorker.controller'), 'der Service Worker fasst das übrige Praxisherz nicht an')
        p.close()

    def test_fuenf_falsche_codes(self):
        self.koppeln()
        self.netz(False)
        self.notiz()
        s = self.auf()
        for n in range(4):
            self.oeffnen('90817263')
            s.wait_for_selector(f'.fehler:has-text("Noch {4 - n} Versuch")')
        s = self.auf()          # neu öffnen gewinnt keinen Versuch
        self.oeffnen('90817263')
        s.wait_for_selector('text=Fünfmal ein falscher Code')
        s.wait_for_selector('text=1 Eintrag wartet auf die Praxis.')
        self.assertEqual({k.split(':')[0] for k in s.evaluate(SPEICHER)['keys']}, {'kopf', 'u'}, 'nur der Umschlag bleibt')
        self.netz(True)
        s = self.auf()
        s.wait_for_selector('text=1 Eintrag wartet auf die Praxis.', state='hidden')
        for _ in range(50):
            if self.frage("SELECT COUNT(*) FROM geraete WHERE stand = 'leer'", 'unterwegs') == [(1,)]:
                break
            s.wait_for_timeout(200)
        self.assertEqual(self.frage('SELECT COUNT(*), MAX(gesperrt) FROM berichte'), [(1, 0)])
        self.assertEqual(self.frage('SELECT stand FROM geraete', 'unterwegs'), [('leer',)])
        for _ in range(50):          # die Praxis merkt es, bevor das Handy ihre Antwort verarbeitet hat
            x = s.evaluate(SPEICHER)
            if 'abgabe=' not in x['alles']:
                break
            s.wait_for_timeout(100)
        self.assertEqual(x['keys'], ['kopf'])
        self.assertNotIn('abgabe=', x['alles'])

    def test_nach_24_stunden_und_ruhe(self):
        self.koppeln()
        self.netz(False)
        self.notiz()
        s = self.auf(datetime.datetime.now() + datetime.timedelta(hours=23))
        s.wait_for_selector('[name=code]')
        self.assertIn('dek', s.evaluate(SPEICHER)['keys'])
        s = self.auf(datetime.datetime.now() + datetime.timedelta(hours=25))
        s.wait_for_selector('text=älter als 24 Stunden')          # noch vor der Codeeingabe
        self.assertEqual({k.split(':')[0] for k in s.evaluate(SPEICHER)['keys']}, {'kopf', 'gk', 'tresor', 'u'})
        self.oeffnen()
        s.wait_for_selector('text=Keine Besuche auf diesem Handy.')
        self.netz(True)
        s = self.auf()
        self.oeffnen()
        s.wait_for_selector('.stand:has-text("Alles in der Praxis")')
        self.assertEqual(self.frage('SELECT COUNT(*) FROM berichte'), [(1,)])
        # Uhr zurückgestellt gilt wie abgelaufen
        s.click('text=Besuche von heute holen')
        s.click('main button:has-text("Mitnehmen")')
        s.wait_for_selector('.ort')
        s = self.auf(datetime.datetime.now(zoneinfo.ZoneInfo('Europe/Berlin')) - datetime.timedelta(hours=2))
        s.wait_for_selector('text=älter als 24 Stunden')

    def test_sperre_am_pc(self):
        self.koppeln()
        self.notiz('Vor der Sperre')
        self.php(ROUTER, 'sperren')
        self.s.fill('[name=notiz]', 'Vor der Sperre, noch ein Satz')
        self.s.wait_for_selector('text=Dieses Handy wurde gesperrt.')
        self.s.wait_for_timeout(1000)
        self.assertEqual(self.s.evaluate(SPEICHER)['keys'], ['kopf'])
        self.assertEqual(self.frage('SELECT stand FROM geraete', 'unterwegs'), [('leer',)])
        self.assertEqual(self.frage('SELECT COUNT(*), MAX(gesperrt) FROM berichte'), [(1, 1)])

    def test_neue_fassung_beim_tippen_und_sperren(self):
        self.koppeln()
        s = self.auf()
        s.evaluate('navigator.serviceWorker.ready.then(() => 1)')
        self.oeffnen()
        self.notiz()
        s.evaluate('window.nochDa = 1')
        pathlib.Path(f'{self.daten}/fassung').touch()
        s.evaluate('navigator.serviceWorker.getRegistration().then((r) => r.update()).then(() => 1)')
        s.wait_for_function('() => navigator.serviceWorker.getRegistration().then((r) => !!r.waiting)')
        s.fill('[name=notiz]', 'Weiter getippt')
        s.wait_for_timeout(1500)
        self.assertEqual((s.evaluate('window.nochDa'), s.input_value('[name=notiz]')), (1, 'Weiter getippt'))
        # Beim Wegwischen sofort eine leere Fläche
        s.evaluate(WEG % 'true')
        self.assertEqual(s.evaluate("[getComputedStyle(document.getElementById('decke')).display, getComputedStyle(document.getElementById('app')).visibility]"),
                         ['block', 'hidden'])
        # Nach zwei Minuten im Hintergrund: Codebild, dort übernimmt die neue Fassung
        s.evaluate('{ const d = Date.now; Date.now = () => d() + 130000; } ' + WEG % 'false')
        s.wait_for_selector('[name=code]')
        try:
            s.wait_for_function('() => window.nochDa === undefined', timeout=8000)
        except TimeoutError:          # Chromium lässt den alten Service Worker manchmal weiterlaufen, obwohl die Seite „übernehmen“ sagt: spätestens beim nächsten Öffnen
            s = self.auf()
        s.wait_for_selector('[name=code]')
        s.wait_for_function("() => caches.keys().then((k) => k.length === 1 && k[0].startsWith('unterwegs-neu-'))")
        self.oeffnen()
        s.click('.auf:has-text("Musterfrau, Erika")')
        self.assertEqual(s.input_value('[name=notiz]'), 'Weiter getippt')

    def test_nur_ein_fenster(self):
        # Zwei Fenster brächten je eigene Versuche für den Code und überschrieben sich gegenseitig die Notizen
        self.koppeln()
        self.notiz('Aus dem ersten Fenster')
        zwei = self.ctx.new_page()
        zwei.goto(f'http://localhost:{self.port}/unterwegs/')
        zwei.wait_for_selector('text=schon in einem anderen Fenster offen')
        self.assertEqual(zwei.locator('input:visible').count(), 0)
        self.s.close()
        zwei.wait_for_selector('[name=code]')
        self.s = zwei
        self.oeffnen('90817263')
        zwei.wait_for_selector('text=Noch 4 Versuche')
        self.oeffnen()
        zwei.click('.auf:has-text("Musterfrau, Erika")')
        self.assertEqual(zwei.input_value('[name=notiz]'), 'Aus dem ersten Fenster')

    def test_stoerung_loescht_nichts(self):
        self.koppeln()
        s = self.s
        pathlib.Path(f'{self.daten}/stoerung').touch()
        self.notiz('Trotz Störung da')
        s.click('text=Besuche >> nth=0')
        s.click('nav button:has-text("Abgleich")')
        s.click('main button:has-text("Abgleichen")')
        s.wait_for_selector('text=Praxis nicht erreichbar.')
        self.assertEqual({k.split(':')[0] for k in s.evaluate(SPEICHER)['keys']}, {'b', 'dek', 'e', 'gk', 'kopf', 'tresor', 'u'})
        os.unlink(f'{self.daten}/stoerung')
        s.click('main button:has-text("Abgleichen")')
        s.wait_for_selector('.gross:has-text("Alles in der Praxis")')
        self.assertEqual(self.frage('SELECT COUNT(*) FROM berichte'), [(1,)])

    def test_verlorener_speicher_verliert_keine_notiz(self):
        # So meldet sich Safari nach langer Pause: Die offene Verbindung zum Speicher ist tot, eine neue geht
        self.koppeln()
        self.s.evaluate('''() => { const alt = IDBDatabase.prototype.transaction, tot = new WeakSet(); let erste = true;
          IDBDatabase.prototype.transaction = function (...a) {
            if (erste) { erste = false; tot.add(this); }
            if (tot.has(this)) throw new DOMException('verloren', 'InvalidStateError');
            return alt.apply(this, a); }; }''')
        self.netz(False)
        self.s.click('.auf:has-text("Musterfrau, Erika")')
        self.s.fill('[name=notiz]', 'Nach der Pause getippt')
        self.s.wait_for_timeout(3500)
        s = self.auf()
        self.oeffnen()
        s.click('.auf:has-text("Musterfrau, Erika")')
        self.assertEqual(s.input_value('[name=notiz]'), 'Nach der Pause getippt')

    def test_sperre_waehrend_des_oeffnens(self):
        self.koppeln()
        self.netz(False)
        s = self.auf()
        s.wait_for_selector('[name=code]')
        s.wait_for_timeout(500)
        s.evaluate('''() => { const text = () => JSON.stringify({ format: 1, zeit: Date.now() / 1000, stand: 'gesperrt' });
          window.fetch = () => new Promise((ja) => setTimeout(() => ja(new Response(text())), 150)); }''')
        self.oeffnen()
        s.evaluate("window.dispatchEvent(new Event('online'))")
        s.wait_for_selector('text=Dieses Handy wurde gesperrt.')
        s.wait_for_timeout(5000)
        self.assertTrue(s.is_visible('text=Dieses Handy wurde gesperrt.'))
        self.assertNotIn('Musterfrau', s.content())
        self.assertEqual(s.evaluate(SPEICHER)['keys'], ['kopf'])

    def test_iphone_in_safari_koppelt_nicht(self):
        self.auf()
        c = self.ctx.browser or self.pw.chromium.launch(args=ARGS, **({'executable_path': BROWSER} if BROWSER else {}))
        k = c.new_context(user_agent=IPHONE, viewport={'width': 390, 'height': 844})
        s = k.new_page()
        s.goto(f'http://localhost:{self.port}/unterwegs/')
        s.wait_for_selector('text=„Zum Home-Bildschirm“ wählen')
        self.assertEqual(s.locator('input').count(), 0)
        k.close()
        if self.ctx.browser is None:
            c.close()


# Leinwände der offenen Seite: Breite und ob wirklich etwas gezeichnet ist
LEINWAND = """() => [...document.querySelectorAll('.blaetter canvas')].map((c) => {
  const d = c.getContext('2d').getImageData(0, 0, c.width, 300).data;
  let dunkel = 0;
  for (let i = 0; i < d.length; i += 4) if (d[i] < 100 && d[i + 3] === 255) dunkel++;
  return [c.width, c.height, dunkel > 500];
})"""


class UnterwegsAusdrucke(Unterwegs):
    """Ausdrucke aus T2med am Handy: kommen nach der Liste, liegen verschlüsselt im Speicher, lassen sich ohne Netz ansehen und gehen mit der Tour."""
    DRUCKE = {'HB_DRUCKE': '1'}

    def seiten(self):
        return [k for k in self.s.evaluate(SPEICHER)['keys'] if k.startswith('d:')]

    def setzen(self, sql, *werte):
        with contextlib.closing(sqlite3.connect(f'{self.daten}/hausbesuche.sqlite', timeout=5)) as c:
            c.execute(sql, werte)
            c.commit()

    def alle_da(self):
        self.s.wait_for_selector('[data-druckstand]:has-text("Ausdrucke dabei. Für 2 Besuche ist nichts gedruckt.")')

    def test_ohne_netz_ansehen(self):
        self.koppeln()
        self.alle_da()
        x = self.s.evaluate(SPEICHER)
        self.assertEqual(len([k for k in x['keys'] if k.startswith('d:')]), 4, 'Erika 2 + 1, Max 1')
        self.assertTrue(all(f == 'ct iv' for k, f in x['felder'].items() if k.startswith('d:')))
        # ganze Dateikennung, 0x89 liest der Browser als ‰: Die drei Buchstaben allein stehen ab und zu zufällig im Verschlüsselten
        for wort in ('‰PNG\r\n', 'Musterfrau', 'Medikationsplan', 'plan'):
            self.assertNotIn(wort, x['alles'], 'nichts davon im Klartext')
        self.assertFalse([p for p in x['pfade'] if 'api' in p])
        self.netz(False)
        s = self.auf()
        self.oeffnen()
        self.alle_da()
        s.click('.auf:has-text("Musterfrau, Erika")')
        k = s.locator('[data-drucke]')
        self.assertIn('älter als 3 Monate', k.inner_text())
        self.assertIn('Die Impfliste sagt nicht, welcher Impfschutz besteht.', k.inner_text())
        for wort in ('aktuell', 'Impfstatus'):
            self.assertNotIn(wort, k.inner_text())
        s.fill('[name=notiz]', 'steht noch da')
        s.click('.druckzeile:has-text("Medikationsplan")')
        s.wait_for_function("() => document.querySelectorAll('.blaetter canvas').length === 2")
        self.assertEqual(s.evaluate(LEINWAND), [[1240, 1754, True], [1240, 1754, True]])
        kopf = s.locator('.blattkopf').inner_text()
        self.assertIn('Musterfrau, Erika, 12.08.1935', kopf)
        self.assertIn('Ausdruck vom ' + (datetime.datetime.now() - datetime.timedelta(hours=2)).strftime('%d.%m.%Y'), kopf)
        self.assertEqual(s.url.split(str(self.port))[1], '/unterwegs/', 'nichts in der Adresse')
        self.assertLessEqual(s.evaluate('document.documentElement.scrollWidth'), 390)
        s.click('text=Größer')
        self.assertGreater(s.evaluate("document.querySelector('.blaetter canvas').getBoundingClientRect().width"), 800)
        s.evaluate("window.alt = document.querySelector('.blaetter canvas')")
        s.go_back()
        s.wait_for_selector('[name=notiz]')
        self.assertEqual(s.input_value('[name=notiz]'), 'steht noch da')
        self.assertEqual(s.evaluate('window.alt.width'), 0, 'Leinwand geleert')
        s.go_back()
        s.wait_for_selector('.ort')
        s.click('.auf:has-text("Beispielmann, Udo")')
        s.wait_for_selector('[name=notiz]')
        self.assertIn('Kein Ausdruck dabei.', s.locator('[data-drucke]').inner_text())
        # Querformat: mehr Vergrößerung
        s.go_back()
        s.click('.auf:has-text("Mustermann, Max")')
        s.click('.druckzeile:has-text("Medikationsplan")')
        s.wait_for_selector('.blaetter canvas')
        s.click('text=Größer')
        self.assertGreater(s.evaluate("document.querySelector('.blaetter .quer canvas').getBoundingClientRect().width"), 1200)
        s.go_back()
        s.wait_for_selector('[name=notiz]')
        # Sperren leert die Leinwand und der Code ist wieder nötig
        s.go_back()
        s.click('.auf:has-text("Musterfrau, Erika")')
        s.click('.druckzeile:has-text("Impfungen")')
        s.wait_for_selector('.blaetter canvas')
        self.assertIn('Älter als 3 Monate.', s.locator('.blattkopf').inner_text())
        s.evaluate("window.alt = document.querySelector('.blaetter canvas')")
        s = self.auf(datetime.datetime.now() + datetime.timedelta(hours=25))
        s.wait_for_selector('text=älter als 24 Stunden')
        self.assertEqual(self.seiten(), [], 'nach 24 Stunden gelöscht')

    def test_abbruch_und_nachladen(self):
        """Fällt die Praxis beim Laden aus, sagt es die Liste; „Nachladen“ holt nur, was fehlt."""
        zahl = {'n': 0, 'geholt': []}

        def stoeren(route):
            zahl['n'] += 1
            if zahl['n'] > 1 and zahl['n'] < 9:
                return route.abort()
            zahl['geholt'].append(json.loads(route.request.post_data)['k'] + ':' + str(json.loads(route.request.post_data)['seite']))
            return route.continue_()
        s = self.auf()
        self.ctx.route('**/unterwegs/api/seite', stoeren)
        s.fill('[name=kopplung]', self.kopplung.lower())
        s.click('text=Weiter')
        s.fill('[name=code]', CODE)
        s.fill('[name=code2]', CODE)
        s.click('button:has-text("Koppeln")')
        s.click('text=Besuche von heute holen')
        s.click('main button:has-text("Mitnehmen")')
        s.wait_for_selector('[data-druckstand] button:has-text("Nachladen")')
        self.assertRegex(s.locator('[data-druckstand]').inner_text(), r'^\d Ausdrucke fehlen')
        s.click('.auf:has-text("Musterfrau, Erika")')
        s.wait_for_selector('[data-drucke]:has-text("Verbindung abgebrochen")')
        s.fill('[name=notiz]', 'beim Laden getippt')
        zahl['n'] = 20
        s.locator('[data-drucke] button:has-text("Nachladen")').first.click()
        s.wait_for_function("() => document.querySelectorAll('button.druckzeile').length === 2")
        self.assertEqual(s.input_value('[name=notiz]'), 'beim Laden getippt')
        s.go_back()
        self.alle_da()
        self.assertEqual(len(self.seiten()), 4)
        self.assertEqual(sorted(zahl['geholt']), sorted(set(zahl['geholt'])), 'keine Seite zweimal')

    def test_ende_waehrend_des_ladens(self):
        """Tour beendet, während Seiten unterwegs sind: Danach liegt kein Bild im Speicher."""
        warten = []
        s = self.auf()
        self.ctx.route('**/unterwegs/api/seite', lambda r: warten.append(r))
        s.fill('[name=kopplung]', self.kopplung.lower())
        s.click('text=Weiter')
        s.fill('[name=code]', CODE)
        s.fill('[name=code2]', CODE)
        s.click('button:has-text("Koppeln")')
        s.click('text=Besuche von heute holen')
        s.click('main button:has-text("Mitnehmen")')
        s.wait_for_selector('[data-druckstand]:has-text("Ausdrucke 0 von 3")')
        s.click('nav >> text=Abgleich')
        s.click('text=Tour beenden')
        s.click('text=Wirklich beenden?')
        s.wait_for_selector('text=Keine Besuche auf diesem Handy.')
        for r in warten:
            r.continue_()
        s.wait_for_timeout(1500)
        self.assertEqual(self.seiten(), [])

    def test_neu_holen_und_falsche_codes(self):
        self.koppeln()
        self.alle_da()
        s = self.s
        s.click('nav >> text=Abgleich')
        s.click('text=Neu holen')
        s.locator('main input[type=checkbox]').first.wait_for()
        for feld in s.locator('main input[type=checkbox]').all():
            feld.uncheck()
        s.locator('main li', has_text='Beispielmann, Udo').locator('input').check()          # für ihn ist nichts gedruckt
        s.click('main button:has-text("Mitnehmen")')
        s.wait_for_selector('.auf:has-text("Beispielmann, Udo")')
        s.wait_for_timeout(500)
        self.assertEqual(self.seiten(), [], 'die Bilder der alten Tour sind weg')
        s.click('nav >> text=Abgleich')
        s.click('text=Neu holen')
        s.click('main button:has-text("Mitnehmen")')
        self.alle_da()
        self.assertEqual(len(self.seiten()), 4)
        s = self.auf()
        for _ in range(5):
            self.oeffnen('90817263')
            s.wait_for_timeout(1500)
        s.wait_for_selector('text=Fünfmal ein falscher Code')
        self.assertEqual(self.seiten(), [])

    def test_in_der_praxis_geloest(self):
        """Falsch zugeordnet und schon auf dem Handy: Der nächste Abgleich löscht ihn dort, auch ohne Code; ein überholter bleibt mit Hinweis."""
        self.koppeln()
        self.alle_da()
        s = self.s
        plan, impf = (self.frage(f"SELECT kennung FROM drucke WHERE art = '{a}' AND rid = (SELECT rid FROM drucke WHERE art = 'impfung')")[0][0] for a in ('plan', 'impfung'))
        s.click('.auf:has-text("Musterfrau, Erika")')
        s.click('.druckzeile:has-text("Medikationsplan")')
        s.wait_for_selector('.blaetter canvas')
        self.setzen("UPDATE drucke SET rid = 0 WHERE kennung = ?", plan)
        self.setzen("UPDATE drucke SET ersetzt = 1 WHERE kennung = ?", impf)
        s.evaluate("document.dispatchEvent(new Event('visibilitychange'))")          # wie beim Zurückkommen in die App
        s.wait_for_selector('text=Er ist auch hier gelöscht.')
        s.wait_for_selector('[data-drucke]')          # zurück am Besuch
        self.assertEqual([k for k in self.seiten() if plan in k], [])
        self.assertEqual(len([k for k in self.seiten() if impf in k]), 1)
        text = s.locator('[data-drucke]').inner_text()
        self.assertIn('nicht dabei: In der Praxis geändert.', text)
        self.assertIn('In der Praxis geändert. Bitte neu holen.', text)
        self.assertEqual(s.locator('button.druckzeile').count(), 1)
        s.go_back()
        s.wait_for_selector('[data-druckstand]:has-text("2 Ausdrucke in der Praxis geändert. Bitte Besuche neu holen.")')
        # Gesperrt (ohne Code) genauso
        s = self.auf()
        s.wait_for_selector('[name=code]')
        self.setzen("UPDATE drucke SET rid = 0 WHERE kennung = ?", impf)
        s = self.auf()
        for _ in range(40):
            if not [k for k in self.seiten() if impf in k]:
                break
            s.wait_for_timeout(100)
        self.assertEqual([k for k in self.seiten() if impf in k], [])
        self.assertEqual(len(self.seiten()), 1, 'der Plan von Max bleibt')
        self.netz(False)
        s = self.auf()
        self.oeffnen()
        s.click('.auf:has-text("Musterfrau, Erika")')
        self.assertEqual(s.locator('[data-drucke]').inner_text().count('nicht dabei: In der Praxis geändert.'), 2, 'auch ohne Netz der richtige Grund')

    def test_sperre(self):
        self.koppeln()
        self.alle_da()
        self.php(ROUTER, 'sperren')
        self.s.click('nav >> text=Abgleich')
        self.s.click('main button:has-text("Abgleichen")')
        self.s.wait_for_selector('text=Dieses Handy wurde gesperrt.')
        self.assertEqual(self.seiten(), [])


# Die Klasse erbt nur die Hilfen, nicht die Fälle ohne Ausdrucke
for _n in [n for n in dir(Unterwegs) if n.startswith('test_')]:
    setattr(UnterwegsAusdrucke, _n, None)


if __name__ == '__main__':
    print(json.dumps({'Aufruf': 'python3 -B -m unittest -v tests/browser/test_unterwegs.py'}, ensure_ascii=False))
    unittest.main()
