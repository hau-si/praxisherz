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
  removeItem: function (k) { delete speicher[k]; }, key: function (i) { return Object.keys(speicher)[i] || null; }, get length() { return Object.keys(speicher).length; } };
global.window = { Praxisherz: {} };
var gemeldet = [];
global.location = { pathname: '/kasse/' };
global.CustomEvent = function (art, o) { this.type = art; this.detail = o && o.detail; };
global.document = { querySelector: function () { return null; }, addEventListener: function () {}, dispatchEvent: function (e) { gemeldet.push([e.type, e.detail.name]); } };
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
  out.gemeldet = gemeldet.slice();
  out.holenOhneZugang = await P.holen('sono', '');
  P.merken({ modul: 'sono', pfad: '/sono', ref: 'ctx-2', csrf: 'x' });
  P.vergessen();
  out.vergessen = P.lesen();
  var alt = JSON.parse(JSON.stringify({ id: '0123456789abcdef', zeit: Date.now() - 5 * 3600 * 1000, modul: 'kasse', pfad: '/kasse', ref: 'v' }));
  sessionStorage.setItem('ph-patient', JSON.stringify(alt));
  out.abgelaufen = P.lesen();
  alt.name = 'Anna Lena Beispiel'; alt.geburtsdatum = '1970-04-01'; alt.nummer = '4711';
  sessionStorage.setItem('ph-patient', JSON.stringify(alt));
  out.nachVier = P.lesen();
  out.stabil = P.lesen().id === out.nachVier.id;
  out.zeitBleibt = P.lesen().zeit === alt.zeit;
  var echt = Date.now, jetzt = echt();
  Date.now = function () { return jetzt + 7.5 * 3600 * 1000; };   // 12,5 Stunden nach der ersten Wahl, 7,5 nach dem Ersatz
  out.zwoelfAbErsterWahl = P.lesen();
  Date.now = echt;
  alt.zeit = Date.now() - 13 * 3600 * 1000;
  sessionStorage.setItem('ph-patient', JSON.stringify(alt));
  out.nachZwoelf = P.lesen();
  // Eintrag öffnen: derselbe Patient behält seinen Zugang, ein anderer gilt ab jetzt; ohne Geburtsdatum ändert sich nichts
  var t2 = P.merken({ modul: 'signatur', pfad: '/signatur', ref: 'ctx-9', csrf: 's', name: 'Max Mustermann', geburtsdatum: '01.02.1960' });
  out.derselbe = P.oeffnen({ quelle: 'telefonbuch', vorname: 'Max', nachname: 'Mustermann', geburtsdatum: '1960-02-01', nummer: '12' }).id === t2 || P.lesen().geburtsdatum;
  out.ohneGeb = P.oeffnen({ vorname: 'Erika', nachname: 'Beispiel', geburtsdatum: '' }).id === t2;
  var neu = P.oeffnen({ quelle: 'telefonbuch', vorname: 'Erika', nachname: 'Beispiel', geburtsdatum: '1980-01-01', nummer: '0055' });
  out.anderer = [neu.name, neu.nummer, neu.quelle, P.gilt(t2), P.gilt(neu.id)];
  out.nummerNull = P.oeffnen({ quelle: 'telefonbuch', vorname: 'E.', nachname: 'Beispiel', geburtsdatum: '1980-01-01', nummer: '55' }).id === neu.id;
  // Geschlecht: Schreibweisen der Module, Nachtrag nur für den gewählten Patienten, T2med geht vor
  var nr = { quelle: 'telefonbuch', vorname: 'Erika', nachname: 'Beispiel', geburtsdatum: '1980-01-01', nummer: '55' };
  out.gLeer = P.lesen().geschlecht;
  out.gOeffnen = P.oeffnen(Object.assign({ geschlecht: 'female' }, nr)).geschlecht;
  out.gBleibt = P.oeffnen(nr).geschlecht;
  out.gFremd = P.geschlechtMerken('0000000000000000', 'male') === null && P.lesen().geschlecht;
  out.gNeu = P.waehlen({ quelle: 'hand', nachname: 'Muster', geburtsdatum: '1950-01-01' }).geschlecht;
  out.gUnsinn = P.waehlen({ quelle: 'hand', nachname: 'Muster', geburtsdatum: '1950-01-01', geschlecht: 'Frau' }).geschlecht;
  P.merken({ modul: 'fragebogen', pfad: '/fragebogen', ref: 'ctx-11', csrf: 's', name: 'Erika Beispiel', geburtsdatum: '1980-01-01', nummer: '55', geschlecht: 'd' });
  out.gT2med = P.oeffnen(Object.assign({ geschlecht: 'female' }, nr)).geschlecht;
  var alt11 = P.lesen(); alt11.zeit = Date.now() - 5 * 3600 * 1000; sessionStorage.setItem('ph-patient', JSON.stringify(alt11));
  out.gErsatz = P.lesen().geschlecht;
  ['sg-patient', 'fb-patient', 'ks-patient', 'ks-auswahl-7', 'praxisherz.eingaben'].forEach(function (k) { sessionStorage.setItem(k, 'x'); });
  sessionStorage.setItem('dk-lesen', '1'); sessionStorage.setItem('praxisherz-launch', 'y');
  P.alleVergessen();
  out.rest = Object.keys(speicher).sort();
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
        self.assertTrue(o['zeitBleibt'], 'der Ersatz ohne T2med-Zugang behält den Zeitpunkt der ersten Wahl')
        self.assertIsNone(o['zwoelfAbErsterWahl'], '12 Stunden zählen ab der ersten Wahl, nicht ab dem Ersatz')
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
        self.assertEqual([o['nachFehler']['name'], o['nachFehler']['quelle'], o['nachFehler']['pfad']], ['Erika Musterfrau', 'hand', ''],
                         'nach einem Fehler bleibt der Patient gewählt, aber ohne T2med-Zugang')
        self.assertTrue(o['fehler']['ersatz'])
        self.assertEqual(o['gemeldet'], [['ph-gewaehlt', 'Erika Musterfrau']], 'die Karten der Seite erfahren davon')
        self.assertIsNone(o['holenOhneZugang'], 'ohne Zugang gibt es nichts zu holen')
        self.assertIsNone(o['vergessen'], '„Entfernen“ vergisst den Patienten für alle Module')
        self.assertIsNone(o['abgelaufen'], 'nach 4 Stunden ohne Namen: vergessen')
        self.assertEqual([o['nachVier'][k] for k in ('quelle', 'vorname', 'nachname', 'geburtsdatum', 'nummer', 'ref')],
                         ['telefonbuch', 'Anna Lena', 'Beispiel', '1970-04-01', '4711', ''],
                         'nach 4 Stunden derselbe Patient ohne T2med-Zugang')
        self.assertTrue(o['stabil'], 'der Ersatz behält danach seine Kennung')
        self.assertIsNone(o['nachZwoelf'], 'nach 12 Stunden vergessen')
        self.assertIs(o['derselbe'], True, 'derselbe Patient behält den T2med-Zugang')
        self.assertTrue(o['ohneGeb'], 'ohne Geburtsdatum wählt das Öffnen niemanden')
        self.assertEqual(o['anderer'], ['Erika Beispiel', '55', 'telefonbuch', False, True])
        self.assertEqual([o[k] for k in ('gLeer', 'gOeffnen', 'gBleibt', 'gFremd', 'gNeu', 'gUnsinn', 'gT2med', 'gErsatz')],
                         ['', 'female', 'female', 'female', '', '', 'other', 'other'], 'Geschlecht am Patienten des Tabs')
        self.assertTrue(o['nummerNull'], 'führende Nullen der Patientennummer zählen nicht')
        self.assertEqual(o['rest'], ['dk-lesen', 'praxisherz-launch'], 'Abmelden leert alles zu Patienten, sonst nichts')


if __name__ == '__main__':
    unittest.main()
