"""Zuordnungsdatei für „Zahlen aus T2med“ von Ende zu Ende: echter Lizenzserver (eingebauter PHP-Server) und root-Dienst der Basis.
Ohne Netz, nur die erfundene Beispieldatei des Agents."""
import base64
import hashlib
import json
import subprocess
import sys
import threading
import unittest
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).resolve().parent))
import test_lizenz  # noqa: E402
from praxisherz import zuordnung  # noqa: E402

ROOT = Path(__file__).resolve().parents[2]
DEMO = (ROOT / 'core/client/starter/testdaten/zuordnung-demo.json').read_bytes()
NEU = DEMO.replace(b'"2026-12-26"', b'"2026-12-27"')
HERSTELLER = r'''<?php
foreach (['Lizenzen', 'Schema', 'Zuordnung'] as $k) require $argv[1] . '/src/' . $k . '.php';
$c = require $argv[2] . '/config.php';
$geheim = base64_decode($c['signierschluessel']);
$z = new Praxisherz\Lizenzserver\Zuordnung($argv[2] . '/lizenzen.sqlite', $geheim);
switch ($argv[3]) {
    case 'hoch': echo $z->hochladen((string)file_get_contents($argv[4]), 'für Demo')['nummer']; break;
    case 'gelten': $z->gelten((int)$argv[4]); break;
    case 'zurueck': $z->zurueckziehen(); break;
    case 'unterschreiben':
        $d = (string)file_get_contents($argv[4]);
        echo json_encode(['daten' => base64_encode($d), 'signatur' => base64_encode(sodium_crypto_sign_detached($d, $geheim))]); break;
}
'''


class Zuordnung(test_lizenz.Lizenz):
    def setUp(self):
        super().setUp()
        (self.t / 'hersteller.php').write_text(HERSTELLER)
        self.paket = self.t / 'lstate' / 'zuordnung.json'

    def hersteller(self, was, x=''):
        if isinstance(x, bytes):
            (self.t / 'datei').write_bytes(x)
            x = self.t / 'datei'
        cmd = [test_lizenz.PHP, str(self.t / 'hersteller.php'), str(ROOT / 'lizenzserver'), str(self.t / 'ls-daten'), was, str(x)]
        return subprocess.run(cmd, check=True, capture_output=True, text=True).stdout

    def stand(self):
        return json.loads((self.t / 'lstate' / 'zuordnung-stand.json').read_text())

    def inhalt(self):
        return base64.b64decode(json.loads(base64.b64decode(json.loads(self.paket.read_bytes())['daten']))['inhalt'])

    def auftrag(self, **x):
        self.liz.REQUEST.parent.mkdir(parents=True, exist_ok=True)
        self.liz.REQUEST.write_text(json.dumps({'action': 'zuordnung', **x}))
        self.liz.handle()

    def test_laden_neue_aeltere_zurueckgezogen(self):
        self.schluessel()
        self.assertEqual(zuordnung.laden()['fehler'], 'keine')
        self.hersteller('hoch', DEMO)
        # Auftrag des Webinterfaces
        self.auftrag(art='laden', aelter=False)
        s = self.stand()
        self.assertEqual((s['fehler'], s['geladen']['nummer'], s['geladen']['fassung'], s['geladen']['pruef'], s['da']['notiz']),
                         ('', 1, '2026-12-26', hashlib.sha256(DEMO).hexdigest(), 'für Demo'))
        self.assertEqual(self.inhalt(), DEMO)
        self.assertEqual(self.paket.stat().st_mode & 0o777, 0o640)
        for name in ('zuordnung-stand.json', 'status.json'):
            self.assertNotIn('tabelle', (self.t / 'lstate' / name).read_text() if (self.t / 'lstate' / name).exists() else '')
        # Neue Fassung: der tägliche Lauf sagt nur Bescheid
        self.hersteller('hoch', NEU)
        s = zuordnung.abgleichen()
        self.assertEqual((s['geladen']['nummer'], s['da']['nummer'], s['da']['fassung']), (1, 2, '2026-12-27'))
        self.assertEqual(self.inhalt(), DEMO)
        zuordnung.laden()
        self.assertEqual(self.inhalt(), NEU)
        # Wieder die ältere: nie von selbst
        self.hersteller('gelten', 1)
        s = zuordnung.laden()
        self.assertEqual((s['fehler'], s['geladen']['nummer'], s['da']['nummer'], self.inhalt()), ('aelter', 2, 1, NEU))
        self.auftrag(art='laden', aelter='ja')
        self.assertEqual(self.stand()['fehler'], 'aelter', 'nur ein echtes „ja“ zählt')
        self.auftrag(art='laden', aelter=True)
        self.assertEqual((self.stand()['fehler'], self.stand()['hoechste'], self.inhalt()), ('', 1, DEMO))
        # Zurückgezogen: kein Paket mehr für den Agent; danach zählt weiter, was zuletzt galt
        self.hersteller('gelten', 2)
        zuordnung.laden()
        self.hersteller('zurueck')
        s = zuordnung.abgleichen()
        zuletzt = self.stand()['zuletzt']
        self.assertEqual((s['geladen'], s['da'], s['zurueckgezogen'], self.paket.exists()), (None, None, True, False))
        self.assertGreater(zuletzt, 0, 'bleibt: daran erkennt das Webinterface, ob eine selbst hochgeladene Datei noch gilt')
        alt = {'geladen': {'zeit': 5}}      # Stand aus der Zeit vor „zuletzt“
        zuordnung._gilt(alt, {'nummer': 0})
        self.assertEqual((alt['geladen'], alt['zuletzt']), (None, 5))
        self.hersteller('gelten', 1)
        self.assertEqual(zuordnung.laden()['fehler'], 'aelter')

    def test_ohne_klick_nur_eine_neuere(self):
        self.schluessel()
        self.hersteller('hoch', DEMO)
        self.auftrag(art='nachladen')
        self.assertFalse(self.paket.exists(), 'die erste nie ohne Klick')
        self.auftrag(art='laden')
        self.assertNotIn('selbst', self.stand()['geladen'])
        with mock.patch.object(self.liz, '_anfrage') as a:
            self.auftrag(art='nachladen')
            a.assert_not_called()
        self.hersteller('hoch', NEU)
        with mock.patch.object(self.liz, '_anfrage') as a:
            self.auftrag(art='nachladen')
            a.assert_not_called()      # erst, wenn die tägliche Nachfrage sie genannt hat
        zuordnung.abgleichen()
        self.auftrag(art='nachladen')
        s = self.stand()
        self.assertEqual((s['fehler'], s['geladen']['nummer'], s['geladen']['selbst'], s['hoechste'], self.inhalt()), ('', 2, True, 2, NEU))
        # Wieder die ältere: nie ohne Klick. Kein Netz: der Grund steht für die Seite da, das Geladene bleibt.
        self.hersteller('gelten', 1)
        zuordnung.abgleichen()
        self.auftrag(art='nachladen')
        self.assertEqual(self.inhalt(), NEU)
        self.hersteller('hoch', DEMO.replace(b'"2026-12-26"', b'"2026-12-28"'))
        zuordnung.abgleichen()
        with mock.patch.object(self.liz, '_anfrage', side_effect=self.liz.Fehler('weg')):
            self.auftrag(art='nachladen')
        self.assertEqual((self.stand()['fehler'], self.stand()['geladen']['nummer'], self.inhalt()), ('netz', 2, NEU))

    def test_nur_mit_gueltiger_lizenz(self):
        self.hersteller('hoch', DEMO)
        self.assertEqual(zuordnung.laden()['fehler'], 'lizenz')
        self.schluessel()
        self.server_tun('ablauf', 1)
        self.assertEqual((zuordnung.laden()['fehler'], self.paket.exists()), ('lizenz', False))
        self.server_tun('ablauf', 0)
        self.assertEqual(zuordnung.laden()['fehler'], '')
        self.server_tun('sperren', 1)
        s = zuordnung.laden()
        self.assertEqual((s['fehler'], s['geladen']['nummer'], self.paket.exists()), ('lizenz', 1, True), 'schon Geladenes bleibt')

    def test_ungefragt_wird_nichts_abgefragt_und_gleiches_nicht_neu_geschrieben(self):
        self.schluessel()
        with mock.patch.object(self.liz, '_anfrage') as a:
            self.assertEqual(zuordnung.abgleichen(), {})
            a.assert_not_called()
        self.assertFalse((self.t / 'lstate' / 'zuordnung-stand.json').exists())

    def test_nicht_erreichbar_zu_alt_zu_oft_uebergross(self):
        self.schluessel()
        for code, art in ((404, 'server-alt'), (403, 'lizenz'), (410, 'keine'), (429, 'zuviele'), (0, 'netz'), (500, 'netz')):
            with mock.patch.object(self.liz, '_anfrage', side_effect=self.liz.Fehler('x', code)):
                self.assertEqual(zuordnung.laden()['fehler'], art, code)
        self.hersteller('hoch', DEMO)
        with mock.patch.object(zuordnung, 'PAKET_MAX', 1000):
            self.assertEqual((zuordnung.laden()['fehler'], self.paket.exists()), ('antwort', False))
        with mock.patch.object(zuordnung, 'MAX', 1000):
            self.assertEqual((zuordnung.laden()['fehler'], self.paket.exists()), ('antwort', False))
        self.server.terminate()
        self.server.wait()
        self.assertEqual(zuordnung.laden()['fehler'], 'netz')

    def test_unterschrift_und_zweck(self):
        self.schluessel()
        self.hersteller('hoch', DEMO)
        echt = self.liz._anfrage('/v1/zuordnung', None, zuordnung.PAKET_MAX)
        stand = self.liz._anfrage('/v1/zuordnung/stand', None, 16384)
        a = json.loads(echt)
        d = json.loads(base64.b64decode(a['daten']))

        def mit(roh):
            with mock.patch.object(self.liz, '_anfrage', side_effect=lambda pfad, body, limit: stand if pfad.endswith('/stand') else roh):
                return zuordnung.laden()['fehler']

        def signiert(**x):
            return self.hersteller('unterschreiben', json.dumps({**d, **x}).encode()).encode()
        falsch = bytearray(base64.b64decode(a['signatur']))
        falsch[0] ^= 1
        self.assertEqual(mit(json.dumps({**a, 'signatur': base64.b64encode(falsch).decode()}).encode()), 'unterschrift')
        self.assertEqual(mit(json.dumps({**a, 'daten': base64.b64encode(json.dumps({**d, 'nummer': 9}).encode()).decode()}).encode()), 'unterschrift')
        # Richtig unterschrieben, aber für etwas anderes: fremder Zweck, andere Antwort des Lizenzservers
        self.assertEqual(mit(signiert(zweck='etwas-anderes')), 'unterschrift')
        self.assertEqual(mit(signiert(format='praxisherz-lizenz-1')), 'unterschrift')
        self.assertEqual(mit(stand), 'unterschrift')
        # Inhalt passt nicht zu Prüfsumme oder Stand; keine Zahl; kein JSON
        self.assertEqual(mit(signiert(inhalt=base64.b64encode(NEU).decode())), 'antwort')
        for x in ({'nummer': 2}, {'nummer': 0}, {'nummer': True}, {'fassung': '2026-13'}, {'pruef': 'x'}, {'inhalt': '%'}):
            self.assertEqual(mit(signiert(**x)), 'antwort', x)
        self.assertEqual(mit(b'kaputt'), 'antwort')
        self.assertFalse(self.paket.exists())
        self.assertEqual(mit(echt), '')
        # Stand für einen anderen Server oder von gestern gilt nicht
        for x in ({'server': 'b' * 32}, {'zeit': 1}):
            roh = self.hersteller('unterschreiben', json.dumps({**json.loads(base64.b64decode(json.loads(stand)['daten'])), **x}).encode()).encode()
            with mock.patch.object(self.liz, '_anfrage', return_value=roh):
                self.assertEqual(zuordnung.abgleichen()['fehler'], 'antwort')

    def test_gleichzeitig(self):
        self.schluessel()
        self.hersteller('hoch', DEMO)
        faeden = [threading.Thread(target=zuordnung.laden) for _ in range(4)]
        for f in faeden:
            f.start()
        for f in faeden:
            f.join()
        self.assertEqual((self.stand()['fehler'], self.inhalt()), ('', DEMO))


for _n in [n for n in dir(test_lizenz.Lizenz) if n.startswith('test_')]:      # nur die Umgebung erben, nicht die Tests zur Lizenz
    setattr(Zuordnung, _n, None)

if __name__ == '__main__':
    unittest.main()
