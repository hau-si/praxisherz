"""Patient dieses Tabs für alle Module (Praxisherz.patient in core.js): merken, vergessen, gilt, holen (Übergabe vom abgebenden Modul)."""
import json
import shutil
import subprocess
import unittest
from pathlib import Path

WURZEL = Path(__file__).resolve().parents[2]

NODE = r'''
var speicher = {};
global.sessionStorage = { getItem: function (k) { return k in speicher ? speicher[k] : null; }, setItem: function (k, v) { speicher[k] = String(v); },
  removeItem: function (k) { delete speicher[k]; } };
global.window = { Praxisherz: {} };
var anfragen = [], antwort = { ok: true, j: { code: 'ab'.repeat(16) } };
global.fetch = function (url, o) { anfragen.push({ url: url, o: o }); return Promise.resolve({ ok: antwort.ok, json: function () { return Promise.resolve(antwort.j); } }); };
global.URLSearchParams = URLSearchParams;
CODE
var P = window.Praxisherz.patient, out = {};
(async function () {
  out.leer = await P.holen('fragebogen', '');
  var id = P.merken({ modul: 'kasse', pfad: '/kasse/', ref: 'v1', csrf: 'k1', name: 'Max Mustermann', geburtsdatum: '1960-02-01' });
  out.gleich = P.merken({ modul: 'kasse', pfad: '/kasse/', ref: 'v1', csrf: 'k1' }) === id;
  out.selbst = await P.holen('kasse', '');
  out.schon = await P.holen('fragebogen', id);
  out.kasse = await P.holen('fragebogen', '');
  out.kasseAnfrage = { url: anfragen[0].url, kopf: anfragen[0].o.headers['X-Praxisherz-Csrf'], body: JSON.parse(anfragen[0].o.body) };
  var id2 = P.merken({ modul: 'signatur', pfad: '/signatur', ref: 'ctx-1', csrf: 's1', name: 'Erika Musterfrau' });
  out.neu = id2 !== id && !P.gilt(id) && P.gilt(id2);
  out.signatur = await P.holen('sono', id);
  out.signaturAnfrage = { url: anfragen[1].url, body: String(anfragen[1].o.body) };
  antwort = { ok: false, j: { error: 'Der T2med-Zugang ist abgelaufen.' } };
  out.fehler = await P.holen('fragebogen', '');
  out.nachFehler = P.lesen();
  P.merken({ modul: 'sono', pfad: '/sono', ref: 'ctx-2', csrf: 'x' });
  P.vergessen();
  out.vergessen = P.lesen();
  var alt = JSON.parse(JSON.stringify({ id: '0123456789abcdef', zeit: Date.now() - 5 * 3600 * 1000, modul: 'kasse', pfad: '/kasse', ref: 'v' }));
  sessionStorage.setItem('ph-patient', JSON.stringify(alt));
  out.abgelaufen = P.lesen();
  console.log(JSON.stringify(out));
})();
'''


@unittest.skipUnless(shutil.which('node'), 'node fehlt')
class TabPatient(unittest.TestCase):
    def test_merken_holen_vergessen(self):
        js = (WURZEL / 'core/public/assets/core.js').read_text(encoding='utf-8')
        start = js.index('  window.Praxisherz.patient = (function () {')
        ende = js.index('  window.Praxisherz.t2medMarke = function', start)
        r = subprocess.run(['node', '-e', NODE.replace('CODE', js[start:ende])], capture_output=True, text=True, check=True)
        o = json.loads(r.stdout)
        self.assertIsNone(o['leer'], 'ohne gemerkten Patienten nichts zu holen')
        self.assertTrue(o['gleich'], 'derselbe Besuch behält seine Kennung')
        self.assertIsNone(o['selbst'], 'das abgebende Modul holt nicht bei sich selbst')
        self.assertIsNone(o['schon'], 'schon übernommen: nichts zu tun')
        self.assertEqual(o['kasse']['code'], 'ab' * 16)
        self.assertEqual(o['kasse']['von'], 'kasse')
        self.assertEqual(o['kasseAnfrage'], {'url': '/kasse/api.php', 'kopf': 'k1', 'body': {'action': 'patient_uebergabe', 'visit_id': 'v1', 'ziel': 'fragebogen'}})
        self.assertTrue(o['neu'], 'neuer Aufruf aus T2med = neuer Patient, der alte gilt nicht mehr')
        self.assertEqual(o['signatur']['von'], 'signatur')
        self.assertEqual(o['signaturAnfrage']['url'], '/signatur/patient-uebergabe')
        self.assertIn('kontext=ctx-1', o['signaturAnfrage']['body'])
        self.assertIn('ziel=sono', o['signaturAnfrage']['body'])
        self.assertIn('T2med-Zugang ist abgelaufen', o['fehler']['fehler'])
        self.assertIsNone(o['nachFehler'], 'nach einem Fehler wird der Patient nicht weiter angeboten')
        self.assertIsNone(o['vergessen'], '„Entfernen“ vergisst den Patienten für alle Module')
        self.assertIsNone(o['abgelaufen'], 'nach 4 Stunden vergessen (wie der T2med-Zugang)')


if __name__ == '__main__':
    unittest.main()
