'use strict';
// Akuttermin im Browser-Skript (unter Node): Wortsuche mit Notfall- und Krisenwörtern, Handynummer, Geburtsdatum, Zeiten, gleiche Paketlänge, Wiederholen
// nach verlorener Antwort. Aufruf: node termin.test.js. Nur erfundene Angaben.
const assert = require('assert');
const a = require('../wordpress/praxisherz-hinweise/anfrage.js');

// ---- Wortsuche ----
const LISTE = {
  anlaesse: [
    {id: 1, name: 'Erkältung oder Husten', woerter: ['erkältet', 'grippe', 'schnupfen']}, {id: 2, name: 'Halsschmerzen', woerter: ['halsweh', 'schluckweh']}, {id: 3, name: 'Fieber', woerter: ['temperatur', 'schüttelfrost']},
    {id: 4, name: 'Durchfall oder Erbrechen', woerter: ['brechdurchfall', 'übel', 'magen darm']}, {id: 5, name: 'Bauchschmerzen', woerter: ['bauchweh']}, {id: 6, name: 'Rücken- oder Gelenkschmerzen', woerter: ['hexenschuss', 'knie', 'kreuzschmerzen']},
    {id: 7, name: 'Kopfschmerzen', woerter: ['migräne', 'kopfweh']}, {id: 8, name: 'Brennen beim Wasserlassen', woerter: ['blasenentzündung', 'blase']}, {id: 9, name: 'Schwindel oder Blutdruck', woerter: ['schwindlig']},
    {id: 10, name: 'Hautausschlag oder Insektenstich', woerter: ['zecke', 'juckreiz', 'wespenstich']}, {id: 11, name: 'Ohr oder Auge', woerter: ['ohrenschmerzen', 'bindehaut']}, {id: 12, name: 'Kleine Verletzung', woerter: ['schnitt', 'umgeknickt']}, {id: 13, name: 'Etwas anderes Akutes', woerter: []},
  ],
  notfall: ['brustschmerz', 'schmerzen in der brust', 'druck auf der brust', 'herzinfarkt', 'arm und brust', 'atemnot', 'keine luft', 'schlaganfall', 'lähmung', 'mund hängt', 'arm taub', 'bewusstlos', 'nicht ansprechbar', 'krampfanfall', 'blutet stark', 'blut erbrechen',
    'zu viele tabletten', 'schlimmste kopfschmerzen', 'steifer nacken mit fieber', 'schwanger und blutung'],
  krise: ['suizid', 'selbstmord', 'nicht mehr leben', 'mir etwas antun'],
  rezept: ['rezept', 'tabletten alle', 'dauermedikament'], ueberweisung: ['überweisung', 'facharzt', 'augenarzt'],
};
const such = (t) => a.wortsuche(t, LISTE);
const ids = (t) => such(t).vorschlaege.map((x) => x.id || x.art);
for (const t of ['Brustschmerz', 'brustschmerzen seit heute', 'Brust Schmerzen', 'Ich habe Schmerzen in der Brust', 'brustshcmerz', 'Atemnot', 'atenmot', 'bekomme keine Luft', 'mein Mund hängt', 'LAEHMUNG im Bein', 'Vater hatte Herzinfarkt', 'blutet sehr stark',
  'habe zu viele Tabletten genommen', 'steifer Nacken und Fieber', 'Arm ist taub', 'schwanger, Blutung', 'schlaganfal']) assert(such(t).notfall.length > 0, 'Notfall: ' + t);
for (const t of ['sch', 'schmerz', 'schmerzen im knie', 'brust', 'brustkrebsvorsorge', 'Tabletten alle', 'Kopfschmerzen', 'Fieber', 'Arm tut weh', 'Luft im Bauch', 'mein Finger blutet', 'Husten', 'Krampfadern', 'taube Ohren', 'stark erkältet']) assert.deepStrictEqual(such(t).notfall, [], 'kein Notfallkasten: ' + t);
for (const t of ['Suizid', 'ich will nicht mehr leben', 'mir etwas antun']) assert(such(t).krise.length > 0, 'Krise: ' + t);
assert.deepStrictEqual(such('etwas essen').krise, []);
assert.deepStrictEqual([ids(''), ids('oh'), ids('xyz')], [[], [], []], 'erst ab drei Buchstaben, sonst nichts');
assert.strictEqual(ids('hus')[0], 1);
assert.strictEqual(ids('Reizhusten')[0], 1, 'zusammengesetzt');
assert.strictEqual(ids('Ohr tut weh')[0], 11, 'kurzes Wort ganz');
assert(!ids('Ohrring').includes(11), 'kurzes Wort nur ganz');
assert.strictEqual(ids('Erkaeltung')[0], 1, 'ä = ae');
assert.strictEqual(ids('MIGRÄNE')[0], 7);
assert.strictEqual(ids('durchfal')[0], 4);
assert.strictEqual(ids('duhrchfall')[0], 4, 'ein Tippfehler');
assert.strictEqual(ids('blasen entzündung')[0], 8, 'getrennt geschrieben');
assert.strictEqual(ids('magen-darm')[0], 4);
assert.strictEqual(ids('Zecke am Bein')[0], 10);
assert.deepStrictEqual(ids('Rezept, Husten, Fieber, Zecke'), ['rezept', 1, 3], 'höchstens drei Vorschläge');
assert.strictEqual(ids('brauche ein Rezept')[0], 'rezept');
assert.strictEqual(ids('Tabletten sind alle')[0], 'rezept');
assert.strictEqual(ids('Überweisung zum Augenarzt')[0], 'ueberweisung');
assert(!ids('anderes').includes(13) && !ids('kleine').includes(12), 'nichtssagende Wörter zählen nicht');

// ---- Handynummer, Geburtsdatum, Zeiten ----
for (const [ein, aus] of [['0170 1234567', '+491701234567'], ['0151/12345678', '+4915112345678'], ['+49 (0)160 1234567', '+491601234567'], ['0043 660 1234567', '+436601234567'], ['030 23125100', ''], ['0170 12', ''], ['+49 30 23125100', ''], ['abc', ''], ['', '']]) assert.strictEqual(a.handyNummer(ein), aus, ein);
for (const [t, m, j, aus] of [['1', '4', '1970', '1970-04-01'], ['29', '02', '2000', '2000-02-29'], ['29', '02', '1999', ''], ['31', '04', '1980', ''], ['01', '01', '70', ''], ['01', '01', '1899', ''], ['13', '01', '2027', ''], ['12', '01', '2027', '2027-01-12'], ['', '', '', '']]) assert.strictEqual(a.geburtstag(t, m, j, '2027-01-12'), aus, [t, m, j].join('.'));
const zeit = (s) => Date.parse(s) / 1000;
assert.strictEqual(a.wannText(zeit('2027-01-12T10:25:00+01:00'), '2027-01-12'), 'heute, 10:25\u00a0Uhr');
assert.strictEqual(a.wannText(zeit('2027-01-13T08:10:00+01:00'), '2027-01-12'), 'morgen, 08:10\u00a0Uhr');
assert.strictEqual(a.wannText(zeit('2027-07-15T10:05:00+02:00'), '2027-07-13'), 'Donnerstag, 15.07., 10:05\u00a0Uhr', 'Sommerzeit, unabhängig von der Zeitzone des Geräts');

(async () => {
  // ---- gleiche Länge, gleich was drinsteht ----
  const lang = {art: 'buchung', vorname: 'Ä'.repeat(60), nachname: 'ß'.repeat(60), text: 'ü'.repeat(120), anlaesse: Array.from({length: 40}, (_, i) => 100000 + i), au: {ab: '2027-01-12', tage: 14}};
  const paar = await crypto.subtle.generateKey({name: 'ECDH', namedCurve: 'P-256'}, true, ['deriveBits']);
  const p256 = Buffer.from(await crypto.subtle.exportKey('spki', paar.publicKey)).toString('base64');
  for (const d of [lang, {...lang, au: null}, {art: 'absage', buchung: 'a', code: 'b'}]) {
    const p = await a.verschluesseln(d, p256, a.TERMIN_INFO, a.TERMIN_INFO2, a.TERMIN_STUFE);
    assert.strictEqual(Buffer.from(p.ct, 'base64').length, 8208, 'Buchung mit und ohne Krankschreibung und Absage gleich lang');
  }

  // ---- Senden: verlorene Antwort, vergebene Zeit, abgelehntes Ticket ----
  const warten = globalThis.setTimeout;
  globalThis.setTimeout = (f, ms, ...r) => warten(f, ms === 15000 ? ms : Math.min(ms, 5), ...r);   // Pausen verkürzen
  const lauf = async (antworten) => {
    const gesendet = [];
    let tickets = 0;
    globalThis.fetch = async (adresse, o) => {
      if (adresse.endsWith('/anfrage/ticket')) { tickets++; return {status: 200, json: async () => ({ok: true, ticket: 't' + tickets, bits: 1})}; }
      gesendet.push(JSON.parse(o.body));
      const w = antworten.shift();
      if (w === 'netz') throw new TypeError('weg');
      if (w === 500) return {status: 500, json: async () => ({})};
      return {status: 200, json: async () => w};
    };
    const e = await a.terminSenden('r', a.ticketVorrat('r'), p256, {art: 'buchung', buchung: 'k1'}, '5.5', '');
    return {e, gesendet, tickets};
  };
  let r = await lauf([{ok: true}]);
  assert(r.e === 'ok' && r.gesendet.length === 1);
  r = await lauf(['netz', 500, {ok: true}]);
  assert(r.e === 'ok' && r.gesendet.length === 3 && r.tickets === 1 && r.gesendet.every((g) => g.buchung === 'k1' && g.ct === r.gesendet[0].ct), 'Wiederholung mit derselben Kennung');
  r = await lauf(['netz', 'netz', 'netz', 'netz', {ok: true}]);
  assert(r.e === 'unklar' && r.gesendet.length === 4, 'nach drei Wiederholungen: unklar');
  r = await lauf([{ok: false, grund: 'weg'}]);
  assert.strictEqual(r.e, 'weg');
  r = await lauf([{ok: false, grund: 'zu'}, {ok: true}]);
  assert(r.e === 'ok' && r.tickets === 2 && r.gesendet[0].buchung === r.gesendet[1].buchung, 'still ein neues Ticket, einmal wiederholt');
  r = await lauf([{ok: false, grund: 'zu'}, {ok: false, grund: 'zu'}]);
  assert(r.e === 'zu' && r.gesendet.length === 2);
  r = await lauf(['netz', {ok: false, grund: 'zu'}, {ok: false, grund: 'zu'}]);
  assert.strictEqual(r.e, 'unklar', 'erst keine Antwort, dann „zu“: Wir wissen es nicht');
  console.log('Akuttermin im Browser-Skript: alle Tests bestanden.');
})().catch((e) => { console.error(e); process.exit(1); });
