"""Freischaltung und Regelpakete im root-Dienst: echter Lizenzserver (eingebauter PHP-Server), nur erfundene Angaben.
Den ganzen Weg über die Seite prüft tests/php/freischaltung.php."""
import base64
import hashlib
import http.server
import json
import os
import subprocess
import sys
import threading
import time
import unittest
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).resolve().parent))
import test_lizenz  # noqa: E402
from praxisherz import freischaltung, regelpakete, zuordnung  # noqa: E402

ROOT = Path(__file__).resolve().parents[2]
DEMO = ROOT / 'core/client/starter/testdaten/zuordnung-demo.json'
ANGABEN = {'praxis': 'Praxis Dr. Beispiel', 'anschrift': 'Musterweg 1, 12345 Musterstadt', 'name': 'Dr. Erika Beispiel', 'aufgabe': 'Praxisinhaberin',
           'email': 'praxis@example.org', 'internet': '',
           'gehoert': True, 'melden': True}
HERSTELLER = r'''<?php
foreach (['Lizenzen', 'Schema', 'Zuordnung', 'Freischaltungen', 'Regelpakete', 'Post'] as $k) require $argv[1] . '/src/' . $k . '.php';
use Praxisherz\Lizenzserver\{Freischaltungen, Regelpakete, Zuordnung};
$c = require $argv[2] . '/config.php'; $geheim = base64_decode($c['signierschluessel']); $db = $argv[2] . '/lizenzen.sqlite'; $x = $argv[4] ?? '';
$f = new Freischaltungen($db, $c['salz']); $roh = new PDO('sqlite:' . $db);
switch ($argv[3]) {
    case 'ja': $z = $f->eine((int)$x); $f->codeSchicken((int)$x, Freischaltungen::merkmal($z), static function (array $z, string $code): void {
        echo $code; }); break;
    case 'nein': $f->ablehnen((int)$x, Freischaltungen::merkmal($f->eine((int)$x)), static fn() => null); break;
    case 'ende': $f->beenden((int)$x); break;
    case 'liste': echo json_encode($f->liste()); break;
    case 'sql': $roh->exec($x); break;
    case 'zuordnung': (new Zuordnung($db, $geheim))->hochladen((string)file_get_contents($x), ''); break;
    case 'regeln': (new Regelpakete($db, $geheim))->hochladen(array_combine(array_slice($argv, 4), array_map(file_get_contents(...), array_slice($argv, 4)))); break;
    case 'unterschreiben': $d = (string)file_get_contents($x);
        echo json_encode(['daten' => base64_encode($d), 'signatur' => base64_encode(sodium_crypto_sign_detached($d, $geheim))]); break;
}
'''


class Freischaltung(test_lizenz.Lizenz):
    def setUp(self):
        super().setUp()
        (self.t / 'hersteller.php').write_text(HERSTELLER)
        self.version = self.t / 'auswertung-version'
        self.version.write_text('0.1.0-beta.17\n')
        p = mock.patch.object(regelpakete, 'MODUL', self.version)
        p.start()
        self.addCleanup(p.stop)
        self.n = 0
        self.zugang = self.t / 'etc' / 'freischaltung'
        self.regeln = self.t / 'lstate' / 'regelpakete'

    def hersteller(self, was, *x):
        cmd = [test_lizenz.PHP, str(self.t / 'hersteller.php'), str(ROOT / 'lizenzserver'), str(self.t / 'ls-daten'), was, *map(str, x)]
        return subprocess.run(cmd, check=True, capture_output=True, text=True).stdout

    def auftrag(self, art, action='freischaltung', **x):
        """Wie das Webinterface: Anfragedatei, dann der Dienst."""
        self.n += 1
        self.liz.REQUEST.parent.mkdir(parents=True, exist_ok=True)
        self.liz.REQUEST.write_text(json.dumps({'action': action, 'art': art, 'id': f'{self.n:016x}', **x}, ensure_ascii=False))
        self.liz.handle()
        s = self.stand('regelpakete' if action == 'regelpakete' else 'freischaltung')
        self.assertEqual(s['auftrag']['id'], f'{self.n:016x}', 'erledigt gemeldet')
        return s

    def stand(self, was='freischaltung'):
        return json.loads((self.t / 'lstate' / f'{was}-stand.json').read_text())

    def frei(self):
        """Angefragt, freigeschaltet, Code eingelöst"""
        self.auftrag('anfrage', angaben=ANGABEN)
        return self.auftrag('code', code=self.hersteller('ja', 1))

    def paket(self, fassung=2, **x):
        d = {'format': 2, 'art': 'kv', 'land': 'XX', 'fach': ['hausarzt'], 'name': 'KV Beispiel', 'fassung': fassung, 'von': '2027-1',
             'geprueft_bis': '2027-1', 'geprueft_am': '2026-12-20', 'modul_ab': '0.1.0-beta.15',
             'braucht': {'bund/hausarzt': 1}, 'quellen': {'q': {'name': 'Quelle', 'url': ''}}, **x}
        d = {k: v for k, v in d.items() if v is not None}
        f = self.t / f'paket-{fassung}-{len(x)}-{abs(hash(json.dumps(x, sort_keys=True)))}.json'
        f.write_text(json.dumps(d, ensure_ascii=False))
        return f

    def test_ganzer_weg_ohne_lizenz(self):
        self.hersteller('zuordnung', DEMO)
        self.hersteller('regeln', self.paket())
        self.assertEqual(freischaltung.abgleichen(), {}, 'ohne Anfrage wird nichts gefragt')
        lang = {**ANGABEN, 'praxis': 'Ä' * 120, 'anschrift': 'ß' * 200, 'internet': 'https://example.org/' + 'a' * 180}      # weit über 1024 Byte
        s = self.auftrag('anfrage', angaben=lang)
        self.assertEqual((s['stand'], s['darf'], s['fehler']), ('offen', False, ''))
        self.assertEqual(self.zugang.stat().st_mode & 0o777, 0o600)
        self.assertNotIn(self.zugang.read_text().strip(), self.hersteller('liste'), 'der Lizenzserver kennt nur den Prüfwert')
        self.auftrag('anfrage', angaben=ANGABEN)
        self.assertEqual([z['praxis'] for z in json.loads(self.hersteller('liste'))], ['Praxis Dr. Beispiel'], 'noch offen: überschrieben')
        self.assertEqual(zuordnung.laden()['fehler'], 'lizenz', 'vor der Freischaltung nichts')
        code = self.hersteller('ja', 1)
        self.assertEqual(freischaltung.abgleichen()['stand'], 'code')
        s = self.auftrag('code', code='AAAA-AAAA-AAAA')
        self.assertEqual((s['stand'], s['fehler']), ('code', 'text'))
        self.assertIn('Der Code stimmt nicht', s['text'])
        s = self.auftrag('anfrage', angaben=ANGABEN)
        self.assertIn('schon unterwegs', s['text'])
        s = self.auftrag('code', code=code.lower().replace('-', ' '))
        self.assertEqual((s['stand'], s['darf'], s['fehler'], s['text']), ('aktiv', True, '', ''))
        self.assertGreater(s['faellig'], time.time() + 300 * 86400)
        for name in ('freischaltung-stand.json', 'regelpakete-stand.json'):
            t = (self.t / 'lstate' / name).read_text()
            for x in ('Beispiel', 'example.org', code, code.replace('-', ''), self.zugang.read_text().strip()):
                self.assertNotIn(x, t, 'im Stand steht nichts Vertrauliches')
        # Beide Dateien sind da, unverändert und mit der Unterschrift des Herausgebers
        self.assertEqual(self.stand('zuordnung')['geladen']['nummer'], 1)
        self.assertEqual(self.stand('regelpakete')['geladen'] | {'zeit': 0}, {'nummer': 1, 'zeit': 0, 'modul': '0.1.0-beta.17',
                                                                                 'land': '', 'anzahl': 1, 'zusatz': 0, 'wartet': 0, 'abgelehnt': 0})
        f = self.regeln / 'kv/XX/hausarzt/2027-1.json'
        self.assertEqual((f.read_bytes(), f.stat().st_mode & 0o777, f.parent.stat().st_mode & 0o777), (self.paket().read_bytes(), 0o644, 0o755))
        # Spätere Fassungen ohne neuen Code: gemeldet, geladen auf Klick
        self.hersteller('regeln', self.paket(3))
        self.assertTrue(regelpakete.abgleichen(immer=True)['neu'])
        self.assertEqual(json.loads(f.read_bytes())['fassung'], 2)
        s = self.auftrag('laden', 'regelpakete')
        self.assertEqual((s['neu'], json.loads(f.read_bytes())['fassung'], json.loads(f.with_name('2027-1.2.vorher').read_bytes())['fassung']), (False, 3, 2))
        # Beendet: nichts Neues, nichts entfernt
        self.hersteller('ende', 1)
        s = freischaltung.abgleichen()
        self.assertEqual((s['stand'], s['darf']), ('beendet', False))
        self.assertEqual((regelpakete.laden()['fehler'], zuordnung.laden()['fehler']), ('lizenz', 'lizenz'))
        self.assertTrue(f.exists() and (self.t / 'lstate/zuordnung.json').exists())
        # Neu anfragen, ablehnen, löschen: der Zugangswert verschwindet mit
        self.assertEqual(self.auftrag('anfrage', angaben=ANGABEN)['stand'], 'offen')
        self.hersteller('nein', json.loads(self.hersteller('liste'))[0]['nr'])
        self.assertEqual(self.auftrag('stand')['stand'], 'abgelehnt')
        self.assertEqual(self.auftrag('loeschen')['stand'], 'keine')
        self.assertEqual((self.zugang.exists(), json.loads(self.hersteller('liste'))), (False, []))
        self.assertEqual(self.auftrag('stand')['fehler'], 'keine')

    def test_forum_einsprung(self):
        """„Forum öffnen“: Zum Lizenzserver geht nur der Prüfwert der Marke; der Stand für die Seite sagt nur ok oder den Grund."""
        marke = 'ab' * 32
        req = {'id': 'f' * 16, 'marke': hashlib.sha256(marke.encode()).hexdigest(), 'nutzer': 'cd' * 32}

        def forum(**x):
            self.liz.REQUEST.parent.mkdir(parents=True, exist_ok=True)
            self.liz.REQUEST.write_text(json.dumps({'action': 'forum', **req, **x}))
            self.liz.handle()
            return json.loads((self.t / 'lstate' / 'forum-stand.json').read_text())
        self.assertEqual(forum(), {'id': 'f' * 16, 'ok': False, 'fehler': 'keine', 'text': ''}, 'ohne Freischaltung')
        self.frei()
        self.assertEqual(forum(nutzer='kurz')['fehler'], 'antwort')
        self.assertEqual(forum(), {'id': 'f' * 16, 'ok': False, 'fehler': 'text', 'text': 'Das Forum ist gerade geschlossen.'})
        with mock.patch.object(self.liz, '_anfrage', side_effect=self.liz.Fehler('x', 400, 'Anfrage ungültig.')):
            self.assertEqual(forum()['fehler'], 'server-alt', 'älterer Lizenzserver')
        cfg = self.t / 'ls-daten' / 'config.php'      # Forum an; es braucht ein Salz mit mindestens 16 Zeichen
        subprocess.run([test_lizenz.PHP, '-r', '$f = $argv[1]; $c = require $f; $c["forum"] = ["an" => true, "adresse" => "https://praxisherz.example.org/forum"]; '
                        '$c["salz"] = str_pad($c["salz"], 32, "s"); '
                        'file_put_contents($f, "<?php\\nreturn " . var_export($c, true) . ";\\n");', str(cfg)], check=True)
        time.sleep(3)      # der eingebaute PHP-Server hält config.php bis zu 2 Sekunden im opcache
        s = forum()
        self.assertEqual((s['ok'], s['fehler'], s['text']), (True, '', ''))
        self.assertNotIn(marke, (self.t / 'lstate' / 'forum-stand.json').read_text())
        self.assertEqual(self.stand()['stand'], 'aktiv', 'der Stand der Freischaltung bleibt, wie er ist')

    def test_bestaetigen(self):
        self.hersteller('zuordnung', DEMO)
        self.frei()
        jahr = 1096 * 86400  # Vorgabe: alle 3 Jahre
        self.hersteller('sql', f'UPDATE freischaltungen SET bestaetigt=bestaetigt-{jahr}')
        s = freischaltung.abgleichen()
        self.assertTrue(s['darf'] and s['faellig'] < time.time() < s['frist_bis'], 'fällig, aber noch in der Frist')
        self.hersteller('sql', f'UPDATE freischaltungen SET frist_ab=frist_ab-{100 * 86400}')
        self.assertEqual((freischaltung.abgleichen()['stand'], freischaltung.abgleichen()['darf']), ('aktiv', False))
        self.assertEqual((zuordnung.laden()['fehler'], (self.t / 'lstate/zuordnung.json').exists()), ('lizenz', True), 'ruht: nichts Neues, Geladenes bleibt')
        s = self.auftrag('bestaetigen')
        self.assertTrue(s['darf'] and s['faellig'] > time.time() + 300 * 86400)
        self.assertEqual(zuordnung.laden()['fehler'], '')

    def test_geaenderte_angaben_laden_nichts_ungefragt(self):
        self.hersteller('zuordnung', DEMO)
        self.frei()
        zuletzt = self.stand('zuordnung')['zuletzt']
        s = self.auftrag('anfrage', angaben={**ANGABEN, 'name': 'Dr. Max Muster'})
        self.assertEqual((s['stand'], s['neu'], s['darf']), ('aktiv', 'offen', True))
        with mock.patch.object(zuordnung, 'laden') as a, mock.patch.object(regelpakete, 'laden') as b:
            s = self.auftrag('code', code=self.hersteller('ja', 2))
            a.assert_not_called()
            b.assert_not_called()
        self.assertEqual((s['stand'], s['neu'], self.stand('zuordnung')['zuletzt']), ('aktiv', '', zuletzt))

    def test_ziffern_der_frueheren_basis_aufheben(self):
        """install.sh: Regeln der Hausarztverträge für Hausbesuche aus alten Versionsordnern, nur diese, einmal."""
        p = self.t / 'releases'
        regel = {'system': ['hzv-aok'], 'ziffer': '9001', 'name': 'Besuch'}
        for v, regeln in (('1', [regel, {'system': 'ebm', 'ziffer': '01410'}, {'system': 'alle', 'ziffer': 'x'}]), ('2', [{'system': 'ebm', 'ziffer': '01410'}]), ('3', None)):
            (p / v / 'ziffern').mkdir(parents=True)
            d = {'format': 1, 'gueltig_ab': '2027-01-01', 'geprueft': '2026-12-01', 'stand': 'x', 'quellen': {'BSP': 'x'}, 'regeln': regeln}
            (p / v / 'ziffern' / '2027-01-01.json').write_text(json.dumps(d))
        self.assertEqual([regelpakete.bestand_basis(p), regelpakete.bestand_basis(p)], [1, 0])
        d = json.loads((self.t / 'lstate' / 'zusatz-bestand' / 'basis' / 'ziffern' / '2027-01-01.json').read_text())
        self.assertEqual((d['regeln'], d['format']), ([regel], 'praxisherz-ziffern'))

    def test_lizenz_genuegt_weiter(self):
        self.schluessel()
        self.hersteller('zuordnung', DEMO)
        self.hersteller('regeln', self.paket())
        self.assertEqual((zuordnung.laden()['fehler'], regelpakete.laden()['fehler'], self.zugang.exists()), ('', '', False))
        self.version.unlink()                 # ohne Auswertung und Fragebogen: für die Hausbesuche der Basis
        self.assertEqual(regelpakete.laden()['fehler'], '')

    def test_alter_oder_gestoerter_lizenzserver(self):
        F = self.liz.Fehler
        for fehler, art in ((F('x', 400, 'Lizenzschlüssel oder Server-Kennung fehlt.'), 'server-alt'), (F('x', 403, 'x'), 'server-alt'), (F('x', 404, 'x'), 'server-alt'),
                            (F('x', 400, 'Anfrage ungültig.'), 'antwort'), (F('x', 500), 'netz'), (F('x'), 'netz'), (F('x', 429), 'zuviele'), (F('x', 429, 'Zu viele.'), 'text')):
            with mock.patch.object(self.liz, '_anfrage', side_effect=fehler):
                self.assertEqual(self.auftrag('anfrage', angaben=ANGABEN)['fehler'], art, fehler.code)
        self.frei()
        with mock.patch.object(self.liz, '_anfrage', side_effect=F('x')):
            self.assertEqual((freischaltung.abgleichen()['stand'], self.stand()['fehler']), ('aktiv', ''), 'der tägliche Lauf ändert bei einem Fehler nichts')
            self.assertEqual((self.auftrag('loeschen')['fehler'], self.zugang.exists()), ('netz', True), 'gelöscht erst mit Bestätigung')
        # Falscher Auftrag: nichts
        vorher = self.stand()
        for x in ({'art': 'x', 'id': '0' * 16}, {'art': 'stand', 'id': '../x'}, {'art': 'stand'}):
            self.assertEqual(freischaltung.auftrag(x), {})
        self.assertEqual(self.stand(), vorher)

    def test_antwort_muss_passen(self):
        gut = {'format': 'praxisherz-freischaltung-1', 'zweck': 'freischaltung', 'server': self.liz.server_id(), 'zeit': int(time.time()), 'stand': 'aktiv', 'neu': '',
               'angaben': '', 'neu_angaben': '',
                         'code_bis': 0, 'faellig': 0, 'frist_bis': 0, 'darf': True}
        self.auftrag('anfrage', angaben=ANGABEN)

        def mit(**x):
            def antwort(pfad, body, limit):
                (self.t / 'd').write_text(json.dumps({**gut, 'nonce': json.loads(body)['nonce'], **x}))
                return self.hersteller('unterschreiben', self.t / 'd').encode()
            with mock.patch.object(self.liz, '_anfrage', side_effect=antwort):
                s = self.auftrag('stand')
                return s['fehler'] or s['stand']
        for x in ({'nonce': '0' * 32}, {'server': 'b' * 32}, {'zeit': 1}, {'stand': 'x'}, {'neu': 'x'}, {'darf': 1}, {'faellig': '1'}, {'code_bis': -1},
                  {'angaben': 'x'}, {'neu_angaben': None}):
            self.assertEqual(mit(**x), 'antwort', x)
        for x in ({'zweck': 't2med-zahlen'}, {'format': 'praxisherz-lizenz-1'}):
            self.assertEqual(mit(**x), 'unterschrift', x)
        self.assertEqual(self.stand()['stand'], 'offen')
        self.assertEqual(mit(), 'aktiv')

    def test_zugangswert_geht_nur_an_die_drei_adressen(self):
        self.frei()
        gesehen = {}

        def oeffnen(req, umleiten):
            z = req.get_header('X-praxisherz-freischaltung')
            self.assertEqual(umleiten, not z)
            gesehen[req.full_url.split('/v1/')[1]] = z
            raise OSError
        with mock.patch.object(self.liz, '_oeffnen', oeffnen):
            for p in ('freischaltung', 'zuordnung/stand', 'regelpakete', 'pruefen', 'releases', 'abo/start'):
                with self.assertRaises(self.liz.Fehler):
                    self.liz._anfrage('/v1/' + p, None, 10)
        self.assertEqual({k for k, v in gesehen.items() if v}, {'freischaltung', 'zuordnung/stand', 'regelpakete'})

    def test_folgt_mit_zugangswert_keiner_umleitung(self):
        self.frei()
        gesehen = []

        class Ziel(http.server.BaseHTTPRequestHandler):
            def do_GET(self):
                gesehen.append((self.path, self.headers.get('X-Praxisherz-Freischaltung')))
                self.send_response(302 if self.path.startswith('/v1/') else 200)
                self.send_header('Location', '/anderswo')
                self.end_headers()
            do_POST = do_GET

            def log_message(self, *a):
                pass
        s = http.server.HTTPServer(('127.0.0.1', 0), Ziel)
        self.addCleanup(s.server_close)
        threading.Thread(target=s.serve_forever, daemon=True).start()
        self.addCleanup(s.shutdown)
        with mock.patch.object(self.liz, 'adressen', lambda: [f'http://127.0.0.1:{s.server_port}']):
            for p in ('freischaltung', 'zuordnung/stand', 'regelpakete'):
                with self.assertRaises(self.liz.Fehler) as f:
                    self.liz._anfrage('/v1/' + p, b'{}' if p == 'freischaltung' else None, 10)
                self.assertEqual(f.exception.code, 302)
        self.assertEqual([p for p, _ in gesehen], ['/v1/freischaltung', '/v1/zuordnung/stand', '/v1/regelpakete'])

    def test_antwort_geht_verloren(self):
        """Der Lizenzserver hat es angenommen, die Antwort kam nicht an: Das ist kein Fehler."""
        self.hersteller('zuordnung', DEMO)
        self.hersteller('regeln', self.paket())
        echt = self.liz._anfrage

        def weg(*arten):
            def f(pfad, body, limit):
                r = echt(pfad, body, limit)
                if body and json.loads(body)['art'] in arten:
                    raise self.liz.Fehler('weg')
                return r
            return mock.patch.object(self.liz, '_anfrage', side_effect=f)
        with weg('anfrage'):
            s = self.auftrag('anfrage', angaben=ANGABEN)
        self.assertEqual((s['stand'], s['fehler'], s['angaben']), ('offen', '', f'{self.n:016x}'))
        code = self.hersteller('ja', 1)
        with weg('code', 'stand'):      # auch der Stand kommt nicht durch: zweiter Versuch mit demselben Code
            self.assertEqual(self.auftrag('code', code=code)['fehler'], 'netz')
        s = self.auftrag('code', code=code)
        self.assertEqual((s['stand'], s['fehler'], s['text'], self.stand('zuordnung')['geladen']['nummer'], self.stand('regelpakete')['geladen']['anzahl']),
                         ('aktiv', '', '', 1, 1))
        # Ein falscher Code bei geänderten Angaben bleibt ein Fehler
        self.auftrag('anfrage', angaben={**ANGABEN, 'name': 'Dr. Max Muster'})
        code = self.hersteller('ja', 2)
        s = self.auftrag('code', code='AAAA-AAAA-AAAA')
        self.assertEqual((s['stand'], s['neu'], s['fehler']), ('aktiv', 'code', 'text'))
        self.assertEqual(freischaltung.abgleichen()['fehler'], '', 'der tägliche Lauf räumt die alte Meldung weg')
        with weg('code'):
            s = self.auftrag('code', code=code)
        self.assertEqual((s['neu'], s['fehler']), ('', ''))

    # ---- Regelpakete
    def test_reserven(self):
        self.schluessel()
        for i in range(8, 16):
            self.hersteller('regeln', self.paket(i))
            regelpakete.laden()
        f = self.regeln / 'kv/XX/hausarzt/2027-1.json'
        self.assertEqual([json.loads(p.read_bytes())['fassung'] for p in regelpakete.reserven(f)], [14, 13, 12, 11, 10])
        self.assertEqual(len(list(f.parent.iterdir())), 12, 'jede mit ihrer Unterschrift, nichts übrig')

    def buendel(self, pakete, nummer=1, **x):
        (self.t / 'b').write_text(json.dumps({'format': 'praxisherz-regelpakete-1', 'zweck': 'regelpakete', 'nummer': nummer, 'pakete': pakete, **x}))
        return self.hersteller('unterschreiben', self.t / 'b').encode()

    def eintrag(self, f, **x):
        roh = f.read_bytes() if isinstance(f, Path) else f
        (self.t / 'e').write_bytes(roh)
        d = json.loads(roh)
        return {'pfad': f'{d["art"]}/{d.get("land")}/{d["fach"][0]}/{d["von"]}', 'fassung': d['fassung'], 'modul_ab': d['modul_ab'], 'pruef': hashlib.sha256(roh).hexdigest(),
                'signatur': json.loads(self.hersteller('unterschreiben', self.t / 'e'))['signatur'], 'inhalt': base64.b64encode(roh).decode(), **x}

    def laden_mit(self, roh, nummer=1):
        s = {'format': 'praxisherz-regelpakete-stand-1', 'zweck': 'regelpakete', 'server': self.liz.server_id(), 'zeit': int(time.time()), 'nummer': nummer, 'anzahl': 1}
        (self.t / 's').write_text(json.dumps(s))
        stand = self.hersteller('unterschreiben', self.t / 's').encode()
        with mock.patch.object(self.liz, '_anfrage', side_effect=lambda pfad, body, limit: stand if pfad.endswith('/stand') else roh):
            return regelpakete.laden()

    def test_regelpakete_nur_was_passt(self):
        self.schluessel()
        gut = self.eintrag(self.paket())
        for roh, art in ((b'kaputt', 'antwort'),
                         (self.buendel([gut], zweck='t2med-zahlen'), 'unterschrift'), (self.buendel([gut], format='praxisherz-zuordnung-1'), 'unterschrift'),
                         (self.buendel([gut], 2), 'antwort'),
                         (self.buendel([]), 'antwort'), (self.buendel([gut] * 201), 'antwort'), (self.buendel('x'), 'antwort')):
            self.assertEqual((self.laden_mit(roh)['fehler'], self.regeln.exists()), (art, False))
        anders = self.paket(5).read_bytes()
        tief = {'a': 1}
        for _ in range(40):
            tief = {'a': tief}
        schlecht = [
            self.eintrag(self.paket(5), pfad='kv/XX/hausarzt/../../../../../x'), self.eintrag(self.paket(5), pfad='kv/YY/hausarzt/2027-1'),
            self.eintrag(self.paket(5), fassung=6), self.eintrag(self.paket(5), modul_ab='0.1.0'),
            {**gut, 'inhalt': base64.b64encode(anders).decode()},
            {**gut, 'inhalt': base64.b64encode(anders).decode(), 'pruef': hashlib.sha256(anders).hexdigest()}, {**gut, 'signatur': 'x'}, {**gut, 'inhalt': 5}, {}, 'x',
            self.eintrag(self.paket(5, land='../..'), pfad='kv/../../hausarzt/2027-1'),
            self.eintrag(self.paket(5, von='2027-1/..'), pfad='kv/XX/hausarzt/2027-1/..'), self.eintrag(self.paket(5, format=True)),
            self.eintrag(self.paket(5, format='2')), self.eintrag(self.paket(5, nie=['<?php echo 1;'])),
            self.eintrag(self.paket(5, nie=['<SCRIPT>'])), self.eintrag(self.paket(5, nie=tief)), self.eintrag(self.paket(0)),
            self.eintrag(self.paket(5, nie=['x' * regelpakete.MAX]))]
        for x in schlecht:
            s = self.laden_mit(self.buendel([x]))
            self.assertEqual((s['fehler'], s['geladen']['anzahl'], s['geladen']['abgelehnt'], list(self.t.rglob('2027-1*'))), ('', 0, 1, []), str(x)[:150])
        # Eine schlechte hält die gute daneben nicht auf
        s = self.laden_mit(self.buendel([schlecht[0], gut]))
        self.assertEqual((s['geladen']['anzahl'], s['geladen']['abgelehnt']), (1, 1))
        f = self.regeln / 'kv/XX/hausarzt/2027-1.json'
        # Nie eine ältere Fassung; gleiche Fassung nur, wenn etwas fehlt
        self.laden_mit(self.buendel([self.eintrag(self.paket(1))]))
        self.assertEqual(json.loads(f.read_bytes())['fassung'], 2)
        f.with_name(f.name + '.sig').unlink()
        self.laden_mit(self.buendel([gut]))
        self.assertTrue(f.with_name(f.name + '.sig').exists())

    def ordner_mit(self, dateien):
        o = self.t / f'zusatz-{len(list(self.t.iterdir()))}'
        for ort, d in dateien.items():
            f = o / f'{ort}.json'
            f.parent.mkdir(parents=True, exist_ok=True)
            f.write_bytes(d if isinstance(d, bytes) else json.dumps(d, ensure_ascii=False, indent=4).encode())
        return o

    def buendeln(self, dateien):
        r = subprocess.run([str(ROOT / 'scripts/zusatz-buendeln'), str(self.ordner_mit(dateien)), str(self.t / 'sammlung.json')], capture_output=True, text=True)
        return r.returncode, r.stdout + r.stderr

    def test_zusatz_vom_ordner_bis_in_die_praxis(self):
        score = {'format': 'praxisherz-score', 'version': 1, 'hinweis': 'Erfunden', 'scores': [{'titel': 'Beispiel äöü'}]}
        bogen = {'format': 'praxisherz-fragebogen', 'version': 1, 'titel': 'Beispielbogen', 'kurz': '', 'daten': {'bausteine': []}}
        gut = {'pakete/kv/XX/hausarzt/2027-1': self.paket().read_bytes(), 'fragebogen/scores/bsp': score, 'fragebogen/muster/bsp-2': bogen}
        for ort, d in (('fragebogen/scores/Bsp', score), ('fragebogen/muster/x', score), ('pakete/kv/YY/hausarzt/2027-1', gut['pakete/kv/XX/hausarzt/2027-1']), ('sonst', score),
                       ('fragebogen/scores/x', {**score, 'zweck': 'x'}), ('fragebogen/scores/x', {**score, 'hinweis': '<script>'}), ('fragebogen/scores/x', b'kaputt')):
            code, text = self.buendeln({**gut, ort: d})
            self.assertTrue(code == 1 and ort in text and not (self.t / 'sammlung.json').exists(), text)
        self.assertEqual(self.buendeln(gut)[0], 0)
        self.schluessel()
        self.hersteller('regeln', self.t / 'sammlung.json')
        s = regelpakete.laden()
        self.assertEqual((s['fehler'], s['geladen']['anzahl'], s['geladen']['zusatz'], s['geladen']['abgelehnt'], s['neu']), ('', 1, 2, 0, False))
        o = self.t / 'lstate' / 'zusatz'
        f = o / 'fragebogen/scores/bsp.json'
        self.assertEqual(sorted(str(p.relative_to(o)) for p in o.rglob('*') if p.is_file()),
                         [f'fragebogen/{x}.json{e}' for x in ('muster/bsp-2', 'scores/bsp') for e in ('', '.sig')])
        self.assertEqual({p.stat().st_mode & 0o777 for p in [o, *o.rglob('*')]}, {0o755, 0o644})
        self.assertEqual(json.loads(f.read_text()), score)
        self.assertIsNotNone(regelpakete._lesen(f.read_bytes(), f.with_name('bsp.json.sig').read_text()))
        self.assertFalse(regelpakete.abgleichen()['neu'])
        # Neue Fassung ersetzt; was die ältere Basis liegen ließ, wird angeboten
        self.assertEqual(self.buendeln({**gut, 'fragebogen/scores/bsp': {**score, 'hinweis': 'Neu'}})[0], 0)
        self.hersteller('regeln', self.t / 'sammlung.json')
        self.assertTrue(regelpakete.abgleichen()['neu'])
        regelpakete.laden()
        self.assertEqual(json.loads(f.read_text())['hinweis'], 'Neu')
        p = self.t / 'lstate' / 'regelpakete-stand.json'
        alt = json.loads(p.read_text())
        del alt['geladen']['zusatz']
        p.write_text(json.dumps(alt))
        self.assertTrue(regelpakete.abgleichen()['neu'])

    def test_sammlung_in_mehreren_dateien(self):
        """Mehr, als der Lizenzserver auf einmal nimmt: mehrere Sammeldateien, zusammen vollständig"""
        alle = {f'fragebogen/scores/bsp-{i}': {'format': 'praxisherz-score', 'version': 1, 'scores': [{'titel': 'ä' * 200}]} for i in range(9)}
        with mock.patch.dict(os.environ, PRAXISHERZ_SAMMLUNG_MAX='2000'):
            code, text = self.buendeln(alle)
        teile = sorted(self.t.glob('sammlung*.json'))
        self.assertEqual((code, [p.name for p in teile][0], len(teile) > 1, max(p.stat().st_size for p in teile) <= 2000), (0, 'sammlung-1.json', True, True), text)
        self.assertEqual(sorted(d['ort'] for p in teile for d in json.loads(p.read_text())['dateien']), sorted(alle))

    def test_nur_das_eigene_bundesland(self):
        self.schluessel()
        for land in ('XA', 'XB'):
            self.hersteller('regeln', self.paket(1, land=land))
        orte = lambda: sorted(p.parts[-3] for p in self.regeln.rglob('2027-1.json'))  # noqa: E731
        s = self.auftrag('laden', 'regelpakete', land='XA')
        self.assertEqual((s['fehler'], s['geladen']['land'], s['neu'], orte()), ('', 'XA', False, ['XA']))
        self.assertFalse(regelpakete.abgleichen()['neu'], 'der tägliche Lauf kennt das Land nicht')
        self.assertFalse(regelpakete.abgleichen(land='XA')['neu'])
        self.assertTrue(self.auftrag('stand', 'regelpakete', land='XB')['neu'], 'anderes Bundesland: noch einmal laden')
        self.assertEqual((self.auftrag('laden', 'regelpakete', land='XB')['geladen']['land'], orte()), ('XB', ['XA', 'XB']), 'entfernt wird nichts')
        for x in ('x', '../..', 'XA&x=1', 5, None):
            self.assertEqual(self.auftrag('laden', 'regelpakete', land=x)['geladen']['land'], '')

    def test_zusatz_nur_was_passt(self):
        self.schluessel()
        roh = json.dumps({'format': 'praxisherz-score', 'version': 1, 'scores': [{'titel': 'Beispiel'}]}).encode()

        def eintrag(inhalt=roh, **x):
            (self.t / 'e').write_bytes(inhalt)
            return {'pfad': 'fragebogen/scores/bsp', 'fassung': 1, 'modul_ab': '0.0.0', 'pruef': hashlib.sha256(inhalt).hexdigest(),
                    'signatur': json.loads(self.hersteller('unterschreiben', self.t / 'e'))['signatur'], 'inhalt': base64.b64encode(inhalt).decode(), **x}
        o = self.t / 'lstate' / 'zusatz'
        for x in (eintrag(pfad='fragebogen/scores/../../x'), eintrag(pfad='fragebogen/muster/bsp'), eintrag(pfad='/etc/x'), eintrag(pfad=5),
                  eintrag(signatur='x'), eintrag(pruef='0' * 64),
                  eintrag(roh + b' ', signatur=eintrag()['signatur']), eintrag(roh.replace(b'Beispiel', b'<?php')),
                  eintrag(roh.replace(b'praxisherz-score', b'praxisherz-regelpakete-1')),
                  eintrag(roh.replace(b'Beispiel', b'x' * regelpakete.MAX)), {}, 'x'):
            s = self.laden_mit(self.buendel([], zusatz=[x]))
            self.assertEqual((s['fehler'], s['geladen']['zusatz'], s['geladen']['abgelehnt'], o.exists()), ('', 0, 1, False), str(x)[:120])
        self.assertEqual(self.laden_mit(self.buendel([], zusatz='x'))['fehler'], 'antwort')
        self.assertEqual(self.laden_mit(self.buendel([self.eintrag(self.paket())], zusatz=[{}, eintrag()]))['geladen'] | {'zeit': 0, 'modul': ''},
                         {'nummer': 1, 'zeit': 0, 'modul': '', 'land': '', 'anzahl': 1, 'zusatz': 1, 'wartet': 0, 'abgelehnt': 1})

    def test_zusatz_formen_wie_im_lizenzserver(self):
        code = 'require $argv[1]; echo json_encode(Praxisherz\\Lizenzserver\\Regelpakete::ZUSATZ);'
        r = subprocess.run([test_lizenz.PHP, '-r', code, str(ROOT / 'lizenzserver/src/Regelpakete.php')], check=True, capture_output=True, text=True)
        self.assertEqual(json.loads(r.stdout), json.loads(json.dumps(regelpakete.ZUSATZ_FORM)))

    def test_wartet_auf_neuere_auswertung(self):
        self.schluessel()
        self.hersteller('regeln', self.paket())
        regelpakete.laden()
        self.hersteller('regeln', self.paket(3, modul_ab='0.1.0-beta.18'))
        s = regelpakete.laden()
        f = self.regeln / 'kv/XX/hausarzt/2027-1.json'
        self.assertEqual((s['geladen']['wartet'], s['neu'], json.loads(f.read_bytes())['fassung']), (1, False, 2), 'verdrängt die brauchbare nicht')
        self.assertFalse(regelpakete.abgleichen()['neu'])
        self.version.write_text('0.1.0-beta.18\n')
        self.assertTrue(regelpakete.abgleichen()['neu'], 'nach dem Update der Auswertung lohnt ein neuer Versuch')
        self.assertEqual((regelpakete.laden()['geladen']['wartet'], json.loads(f.read_bytes())['fassung']), (0, 3))

    def test_abbruch_beim_ablegen(self):
        self.schluessel()
        self.hersteller('regeln', self.paket())
        regelpakete.laden()
        self.hersteller('regeln', self.paket(3))
        echt, zahl = regelpakete._datei, []

        def bricht(ziel, inhalt):
            zahl.append(ziel)
            if len(zahl) == 4:
                raise OSError('Platte voll')
            echt(ziel, inhalt)
        with mock.patch.object(regelpakete, '_datei', bricht), self.assertRaises(OSError):
            regelpakete.laden()
        f = self.regeln / 'kv/XX/hausarzt/2027-1.json'
        v = f.with_name('2027-1.2.vorher')
        self.assertEqual(regelpakete._gueltig(v.read_bytes(), v.with_name('2027-1.2.vorher.sig').read_text())['fassung'], 2, 'die Reserve ist heil')
        regelpakete.laden()
        self.assertEqual((json.loads(f.read_bytes())['fassung'], json.loads(v.read_bytes())['fassung']), (3, 2))


for _n in [n for n in dir(test_lizenz.Lizenz) if n.startswith('test_')]:      # nur die Umgebung erben, nicht die Tests zur Lizenz
    setattr(Freischaltung, _n, None)

if __name__ == '__main__':
    unittest.main()
