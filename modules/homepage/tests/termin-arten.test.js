'use strict';
// Weitere Terminarten im Browser-Skript (unter Node, Plugin ab 0.19.0): Zeitwahl mit Filtern, Prüfwert des Terminlinks, Zeiten je Terminart, offenes Feld „link“.
// Aufruf: node termin-arten.test.js. Nur erfundene Angaben, feste Zeitpunkte, unabhängig von der Zeitzone des Geräts.
const assert = require('assert');
const a = require('../wordpress/praxisherz-hinweise/anfrage.js');
const beispiel = require('./terminart-beispiel.json');

const sek = (s) => Date.parse(s) / 1000;
const zeit = (tag, uhr, zone = '+01:00') => ({platz: sek(`${tag}T${uhr}:00${zone}`) + '.10', beginn: sek(`${tag}T${uhr}:00${zone}`), ende: sek(`${tag}T${uhr}:00${zone}`) + 600});
// Mo 11.01. bis Do 04.02.2027
const ZEITEN = [zeit('2027-01-11', '10:00'), zeit('2027-01-11', '11:50'), zeit('2027-01-11', '12:00'), zeit('2027-01-13', '08:10'), zeit('2027-01-13', '08:30'), zeit('2027-01-14', '10:20'), zeit('2027-01-14', '15:00'), zeit('2027-01-25', '16:30'), zeit('2027-02-04', '10:40')];
const wahl = (mehr) => Object.assign(a.filterNeu(), mehr);
const uhr = (l) => l.map((z) => new Date((z.beginn + 3600) * 1000).toISOString().slice(5, 16));

// ---- Filter ----
assert.deepStrictEqual(a.zeitenGefiltert(ZEITEN, wahl({})), ZEITEN, 'ohne Wunsch alle');
assert.deepStrictEqual(uhr(a.zeitenGefiltert(ZEITEN, wahl({halb: 'vor'}))), ['01-11T10:00', '01-11T11:50', '01-13T08:10', '01-13T08:30', '01-14T10:20', '02-04T10:40'], 'vormittags endet vor 12 Uhr');
assert.deepStrictEqual(uhr(a.zeitenGefiltert(ZEITEN, wahl({halb: 'nach'}))), ['01-11T12:00', '01-14T15:00', '01-25T16:30'], 'nachmittags ab 12 Uhr');
assert.deepStrictEqual(uhr(a.zeitenGefiltert(ZEITEN, wahl({tage: [3, 4]}))), ['01-13T08:10', '01-13T08:30', '01-14T10:20', '01-14T15:00', '02-04T10:40'], 'mehrere Wochentage');
assert.deepStrictEqual(uhr(a.zeitenGefiltert(ZEITEN, wahl({tage: [4], halb: 'nach'}))), ['01-14T15:00']);
assert.deepStrictEqual(uhr(a.zeitenGefiltert(ZEITEN, wahl({datum: '2027-01-25', tage: [3]}))), ['01-25T16:30'], 'das Datum hebt die Wochentage auf');
assert.deepStrictEqual(a.zeitenGefiltert(ZEITEN, wahl({tage: [3], halb: 'nach'})), [], 'mittwochs nachmittags ist nichts frei');
// ---- Am nächsten dran ----
assert.deepStrictEqual(uhr(a.amNaechsten(ZEITEN, wahl({tage: [3], halb: 'nach'}))), ['01-13T08:10', '01-13T08:30', '01-11T10:00'].sort(), 'zuerst der gewünschte Wochentag, nach Uhrzeit sortiert');
assert.deepStrictEqual(uhr(a.amNaechsten(ZEITEN, wahl({datum: '2027-01-25', halb: 'vor'}))), ['01-14T15:00', '01-25T16:30', '02-04T10:40'], 'um das gewünschte Datum herum');
assert.strictEqual(a.amNaechsten(ZEITEN.slice(0, 2), wahl({datum: '2027-01-14'})).length, 2, 'weniger als drei: alle');
assert.deepStrictEqual(ZEITEN[0], zeit('2027-01-11', '10:00'), 'die Liste selbst bleibt unverändert');
// ---- Drei Vorschläge beim Verschieben: verschiedene Tage, vor- und nachmittags gemischt ----
const V = (...l) => uhr(a.dreiVorschlaege(l.map((x) => zeit(...x.split(' ')))));
assert.deepStrictEqual(uhr(a.dreiVorschlaege(ZEITEN)), ['01-11T10:00', '01-13T08:10', '01-14T15:00'], 'drei Tage, einer davon nachmittags');
assert.deepStrictEqual(V('2027-01-11 08:00', '2027-01-11 14:00', '2027-01-12 08:00', '2027-01-12 14:00', '2027-01-13 08:00', '2027-01-13 14:00'), ['01-11T08:00', '01-12T14:00', '01-13T08:00'], 'abwechselnd');
assert.deepStrictEqual(V('2027-01-11 08:00', '2027-01-12 08:00', '2027-01-13 08:00', '2027-03-01 14:00'), ['01-11T08:00', '01-12T08:00', '01-13T08:00'], 'auf den Nachmittag wird nicht wochenlang gewartet');
assert.deepStrictEqual(V('2027-01-11 08:00', '2027-01-11 08:10', '2027-01-11 14:00', '2027-01-12 08:00'), ['01-11T08:00', '01-11T08:10', '01-12T08:00'], 'nur zwei Tage: mit der nächsten Zeit aufgefüllt');
assert.deepStrictEqual([V(), V('2027-01-11 08:00').length], [[], 1], 'keine oder nur eine Zeit');
// ---- Kalender ----
assert.deepStrictEqual(a.filterTage(ZEITEN, wahl({})), {'2027-01-11': 3, '2027-01-13': 2, '2027-01-14': 2, '2027-01-25': 1, '2027-02-04': 1});
assert.deepStrictEqual(Object.keys(a.filterTage(ZEITEN, wahl({halb: 'nach'}))), ['2027-01-11', '2027-01-14', '2027-01-25'], 'nur Tage, an denen es nachmittags etwas gibt');
assert.deepStrictEqual(['2027-01', '2027-12', '2028-01', '2027-01'].map((m, i) => a.monatPlus(m, [1, 1, -1, -1][i])), ['2027-02', '2028-01', '2027-12', '2026-12'], 'Monatswechsel, auch über das Jahr');
// Sommerzeit: gezählt wird immer in deutscher Zeit
assert.deepStrictEqual(a.zeitenGefiltert([zeit('2027-03-29', '11:55', '+02:00'), zeit('2027-03-29', '12:05', '+02:00')], wahl({halb: 'vor'})).length, 1, 'nach der Zeitumstellung');

// ---- Zeiten je Terminart, Regeln ----
const frei = {nr: 1, zeiten: [ZEITEN[0]], arten: [{nr: 2, name: 'Blutabnahme', zeiten: [ZEITEN[5]]}, {nr: 4, name: 'Beratung', zeiten: []}], regeln: {2: {v: true, bis: 60}, 3: {v: true, bis: 60}, 4: {v: true, bis: 60}}};
assert.deepStrictEqual([a.zeitenZu(frei, 1), a.zeitenZu(frei, 2), a.zeitenZu(frei, 4), a.zeitenZu(frei, 3), a.zeitenZu(frei, 0)], [[ZEITEN[0]], [ZEITEN[5]], [], null, null], 'jede Terminart nur mit ihren Zeiten; nur mit Terminlink: keine');
assert.deepStrictEqual([a.zeitenZu({nr: 1, zeiten: []}, 2), a.zeitenZu(null, 2)], [null, null], 'älteres Plugin');
const t = sek('2027-01-14T10:00:00+01:00');
assert.deepStrictEqual([2, 3, 4].map((nr) => a.darfVerschieben(frei, nr, t, t - 7200)), [true, false, true], 'verschieben: auch weitere Terminarten „für alle“, nie die nur mit Terminlink');

// ---- Erst- und Zweitbesuch im Quartal, Versicherung: dieselben Fälle wie im Modul Kalender ----
for (const f of require('./besuch-beispiel.json').faelle) assert.strictEqual(a.besuchHindernis(f.art, f.tag, f.war, f.vers, f.heute), f.hindernis, JSON.stringify(f));
assert.deepStrictEqual([a.quartalAb('2027-01-01'), a.quartalAb('2027-03-31'), a.quartalAb('2027-12-31', 1)], ['2027-01-01', '2027-01-01', '2028-01-01']);
assert.deepStrictEqual([[], [{}], [{neu: true}], [{besuch: 'erst'}], [{zweit_ab: 3}], [{zweit_ab: 3, zweit_wen: 'privat'}], [{versicherung: 'privat'}]].map(a.besuchFragen), [[], [], [], ['besuch'], ['besuch'], ['versicherung', 'besuch'], ['versicherung']], 'gefragt wird nur, was einen Unterschied macht');

// ---- Terminlink: Prüfwert und Senden ----
(async () => {
  assert.strictEqual(await a.linkWert(beispiel.link.code), beispiel.link.wert, 'Wert des Links wie im Beispiel');
  const gesendet = [];
  globalThis.fetch = async (adresse, o) => {
    if (adresse.endsWith('/anfrage/ticket')) return {status: 200, json: async () => ({ok: true, ticket: '1799500000.0011223344556677.' + 'a'.repeat(64), bits: 1})};
    gesendet.push(JSON.parse(o.body));
    return {status: 200, json: async () => ({ok: true})};
  };
  const paar = await crypto.subtle.generateKey({name: 'ECDH', namedCurve: 'P-256'}, true, ['deriveBits']);
  const schluessel = Buffer.from(await crypto.subtle.exportKey('spki', paar.publicKey)).toString('base64');
  const vorrat = {holen: async () => ({ticket: 't', zahl: '1', ab: 0}), weg: () => {}};
  assert.strictEqual(await a.terminSenden('https://www.example.org/x', vorrat, schluessel, beispiel.paket_link, beispiel.paket_link.platz, '', beispiel.link.wert), 'ok');
  assert.strictEqual(await a.terminSenden('https://www.example.org/x', vorrat, schluessel, beispiel.paket_oeffentlich, beispiel.paket_oeffentlich.platz, ''), 'ok');
  assert.strictEqual(gesendet[0].link, beispiel.link.wert, 'offen steht nur der Prüfwert');
  assert(!JSON.stringify(gesendet).includes(beispiel.link.code) && !JSON.stringify(gesendet).includes('Mustermann'), 'Code und Name nie offen');
  assert(!('link' in gesendet[1]), 'ohne Terminlink fehlt das Feld');
  assert.strictEqual(gesendet[0].ct.length, gesendet[1].ct.length, 'gleich lang');
  console.log('Weitere Terminarten im Browser-Skript: alle Tests bestanden.');
})().catch((e) => { console.error(e); process.exit(1); });
