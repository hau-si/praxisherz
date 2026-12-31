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

// ---- Seite hinter dem Link (ab 0.18.0): feste Beispiele, gegen dieselbe Datei prüft der Kalender ----
const B = JSON.parse(require('fs').readFileSync(__dirname + '/termin-link-beispiel.json', 'utf8'));
for (const l of B.links) {
  assert.strictEqual(l.beginn, zeit(l.ortszeit));
  assert.deepStrictEqual(a.linkLesen(l.link.slice(l.link.indexOf('#')), l.jetzt), {code: 'AbCdEfGhIjKlMnOpQrSt-_', beginn: l.beginn, nr: l.nr, neu: l.neu}, l.link);
}
// so bildet der Kalender den Zusatz; hin und zurück an 1, 400 und 900 Tagen nach dem Anfang der Zählung, vorher und nachher gelesen, auch über das Ende der Runde
const Z = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_', CODE = 'Q'.repeat(22);
const zusatz = (b, nr) => { const w = ((b - 1735689600) / 300) % 262144; return Z[Math.floor(w / 4096)] + Z[Math.floor(w / 64) % 64] + Z[w % 64] + Z[nr]; };
for (const tage of [0, 1, 400, 900, 911, 2000]) for (const weg of [-400, -1, 0, 1, 400]) {
  const b = 1735689600 + tage * 86400 + 39300;
  assert.strictEqual(a.linkLesen('#' + CODE + zusatz(b, 7), b - weg * 86400).beginn, b, tage + ' Tage, gelesen ' + weg + ' Tage vorher');
}
assert.deepStrictEqual(a.linkLesen('#' + CODE, 1.8e9), {code: CODE, beginn: 0, nr: 0, neu: false}, 'frühere SMS: nur der Code');
for (const h of ['', '#', '#quatsch', '#' + CODE.slice(1), '# ' + CODE, CODE + 'AAAA', undefined]) assert.deepStrictEqual(a.linkLesen(h, 1.8e9), {code: '', beginn: 0, nr: 0, neu: false}, 'kein Link: ' + h);
// Die SMS-App nimmt ein Zeichen dahinter mit: Der Link gilt trotzdem ganz
for (const l of B.links) for (const dahinter of ['.', ',', ')', '…', '%20', ' Ihre Praxis', '\n', '&x=1']) {
  assert.deepStrictEqual(a.linkLesen(l.link.slice(l.link.indexOf('#')) + dahinter, l.jetzt), {code: 'AbCdEfGhIjKlMnOpQrSt-_', beginn: l.beginn, nr: l.nr, neu: l.neu}, l.link + dahinter);
}
// abgeschnitten oder verdorben: Der Code bleibt, damit eine Absage ankommt; Tag und Uhrzeit werden nicht geraten
for (const h of ['A', 'AAA', 'AAAAA', 'AAAAnn', 'AA%A', '.', '.AAAA']) assert.deepStrictEqual(a.linkLesen('#' + CODE + h, 1.8e9), {code: CODE, beginn: 0, nr: 0, neu: false}, 'nur der Code: ' + h);
// Ein Code für alle Termine eines Zettels (ab 0.26.0); der einzelne Link bleibt davon unberührt
const A = B.alle, H = A.link.slice(A.link.indexOf('#'));
const kurz = (l) => l.map((x) => ({code: x.code, beginn: x.beginn, nr: x.nr}));
assert.deepStrictEqual(kurz(a.linkListe(H, A.jetzt)), A.teile);
assert.deepStrictEqual(a.linkListe(H, A.jetzt).map((x) => x.teil).join('.'), H.slice(1), 'der Rest lässt sich wieder zusammensetzen');
for (const dahinter of ['.', ',', ' Ihre Praxis', '&x=1']) assert.strictEqual(a.linkListe(H + dahinter, A.jetzt).length, 3, 'Zeichen dahinter: ' + dahinter);
assert.deepStrictEqual(kurz(a.linkListe(H.slice(0, -3), A.jetzt)), A.teile.slice(0, 2), 'abgeschnitten: der letzte fällt weg');
assert.deepStrictEqual(kurz(a.linkListe('#' + H.slice(1).split('.').reverse().join('.'), A.jetzt)), A.teile, 'nach der Uhrzeit');
assert.strictEqual(a.linkListe('#' + [1, 1, 1].map(() => H.slice(1, 27)).join('.'), A.jetzt).length, 1, 'jeder Code einmal');
assert.strictEqual(a.linkListe('#' + Array.from({length: 12}, (_, i) => (String.fromCharCode(97 + i)).repeat(22) + zusatz(A.teile[0].beginn + i * 86400, 1)).join('.'), A.jetzt).length, 8, 'höchstens acht');
for (const l of B.links) for (const dahinter of ['', '.', '.AAAA']) assert.deepStrictEqual(a.linkListe(l.link.slice(l.link.indexOf('#')) + dahinter, l.jetzt), [], 'ein Termin: wie bisher');
assert.deepStrictEqual(a.linkListe(undefined, 1), []);
// Fristen
const f = {...B.texte, zeiten: [{platz: '1.1', beginn: 1, ende: 2}]}, t0 = B.links[0].beginn;
assert(a.darfVerschieben(f, 3, t0, t0 - 3600) && !a.darfVerschieben(f, 3, t0, t0 - 3599), 'bis eine Stunde vorher');
assert(!a.darfVerschieben(f, 5, t0, t0 - 99999) && !a.darfVerschieben({...f, nr: 5}, 3, t0, t0 - 99999) && !a.darfVerschieben({zeiten: []}, 3, t0, 0) && !a.darfVerschieben(null, 3, t0, 0) && !a.darfVerschieben(f, 0, t0, 0), 'nicht erlaubt, andere Terminart, älterer Praxisserver, keine Antwort');
assert(a.mussWarnen(f, 3, t0, t0 - 86399) && !a.mussWarnen(f, 3, t0, t0 - 86400) && !a.mussWarnen(f, 5, t0, t0 - 60) && !a.mussWarnen(null, 3, t0, t0), 'Warnung ab 24 Stunden vorher; 0 = nie');
assert(a.darfNeuWaehlen(f, t0, t0 + 7 * 86400) && !a.darfNeuWaehlen(f, t0, t0 + 7 * 86400 + 1) && a.darfNeuWaehlen({}, t0, t0) && !a.darfNeuWaehlen({}, t0, t0 + 1) && !a.darfNeuWaehlen(null, t0, 0), 'neue Zeit bis sieben Tage danach');
assert.deepStrictEqual([a.zeitenZu(f, 3).length, a.zeitenZu(f, 5), a.zeitenZu({zeiten: []}, 0)], [1, null, null]);
assert.deepStrictEqual([a.regelZu(f, 3).vor, a.regelZu(f, 9), a.regelZu({}, 3), a.regelZu({regeln: {3: 'x'}}, 3)], ['Bitte nüchtern kommen.', {}, {}, {}]);
assert.strictEqual(a.satzZeit(t0, false), 'Montag, 4. Januar um 11:00\u00a0Uhr');
assert.strictEqual(a.satzZeit(t0, true), 'Montag, 4. Januar ab 11:00\u00a0Uhr');
// Krankschreibung im Kalender: Grenzen wie im Modul Kalender; Folge der angetippten Tage → von, bis, Tage
const angabenPhp = require('fs').readFileSync(__dirname + '/../../kalender/src/Angaben.php', 'utf8');
assert.deepStrictEqual(a.AU, [Number(angabenPhp.match(/AU_ZURUECK = (\d+)/)[1]), Number(angabenPhp.match(/AU_TAGE = (\d+)/)[1])]);
for (const [tippen, von, bis, tage] of [
  [['2027-03-01'], '2027-03-01', '2027-03-01', 1], [['2027-02-26'], '2027-02-26', '2027-02-26', 1],              // ein Tag, auch drei Tage zurück
  [['2027-02-26', '2027-02-27'], '2027-02-26', '2027-02-27', 2], [['2027-02-26', '2027-03-11'], '2027-02-26', '2027-03-11', 14],
  [['2027-02-26', '2027-03-12'], '2027-02-26', '2027-02-26', 1],                                                 // mehr als 14 Tage: bleibt
  [['2027-03-03'], '2027-03-01', '2027-03-03', 3], [['2027-03-03', '2027-02-28'], '2027-02-28', '2027-03-03', 4],  // letzter Tag zuerst, dann der erste
  [['2027-03-14', '2027-02-26'], '2027-02-26', '2027-02-26', 1], [['2027-03-03', '2027-02-28', '2027-02-28'], '2027-02-28', '2027-02-28', 1],
  [['2027-02-26', '2027-02-28', '2027-02-27'], '2027-02-27', '2027-02-27', 1], [['2027-02-26', '2027-03-05', '2027-03-04'], '2027-02-26', '2027-03-04', 7]]) {
  const w = tippen.reduce((x, d) => a.auWahl(x, d, '2027-03-01'), {von: '', bis: ''});
  assert.deepStrictEqual([w.von, w.bis, a.tageZahl(w.von, w.bis)], [von, bis, tage], tippen.join(' '));
}
// Handykalender: genau diese Zeilen, Weltzeit, nur „Termin“
assert.strictEqual(a.kalenderDatei(t0, 'abc', zeit('2027-01-02T09:00:00+01:00') + .7), ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Praxis//Termin//DE', 'BEGIN:VEVENT', 'UID:abc', 'DTSTAMP:20270102T080000Z',
  'DTSTART:20270104T100000Z', 'DURATION:PT30M', 'SUMMARY:Termin', 'END:VEVENT', 'END:VCALENDAR', ''].join('\r\n'));
assert(a.kalenderDatei(zeit('2027-07-15T10:05:00+02:00'), 'x', 0).includes('DTSTART:20270715T080500Z\r\n'), 'Sommerzeit');

(async () => {
  // ---- gleiche Länge, gleich was drinsteht ----
  const lang = {art: 'buchung', vorname: 'Ä'.repeat(60), nachname: 'ß'.repeat(60), text: 'ü'.repeat(120), anlaesse: Array.from({length: 40}, (_, i) => 100000 + i), au: {ab: '2027-01-12', tage: 14}};
  const paar = await crypto.subtle.generateKey({name: 'ECDH', namedCurve: 'P-256'}, true, ['deriveBits']);
  const p256 = Buffer.from(await crypto.subtle.exportKey('spki', paar.publicKey)).toString('base64');
  for (const d of [lang, {...lang, au: null}, {art: 'absage', buchung: 'a', code: 'b'}, B.verschieben]) {
    const p = await a.verschluesseln(d, p256, a.TERMIN_INFO, a.TERMIN_INFO2, a.TERMIN_STUFE);
    assert.strictEqual(Buffer.from(p.ct, 'base64').length, 8208, 'Buchung mit und ohne Krankschreibung, Absage und Verschieben gleich lang');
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
