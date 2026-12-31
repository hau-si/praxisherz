'use strict';
// Sprachwahl der Terminformulare (unter Node): jede Zeile in allen Sprachen, jeder deutsche Text kommt wirklich im Plugin vor, Zeiten, eigene Texte bleiben deutsch.
const assert = require('assert');
const fs = require('fs');
const P = __dirname + '/../wordpress/praxisherz-hinweise/';
const a = require(P + 'anfrage.js');
const js = fs.readFileSync(P + 'anfrage.js', 'utf8'), quelle = js.slice(0, js.indexOf('var UEBERSETZT')) + js.slice(js.indexOf('var NOTFALL_MEHR')) + fs.readFileSync(P + 'praxisherz-hinweise.php', 'utf8');
const vorgabe = fs.readFileSync(__dirname + '/../../kalender/src/UmstellungZeiten.php', 'utf8') + fs.readdirSync(__dirname + '/../../kalender/src').map((f) => fs.readFileSync(__dirname + '/../../kalender/src/' + f, 'utf8')).join('') + fs.readFileSync(__dirname + '/../../kalender/lib/schema.sql', 'utf8');
for (const [de, l] of Object.entries(a.UEBERSETZT)) {
  assert(l.length === 4 && l.every((t) => typeof t === 'string' && t.trim() !== ''), de);
  assert(quelle.includes(de) || vorgabe.includes(de), 'steht nicht mehr im Plugin: ' + de);
  for (const nr of de.match(/\b(112|0800 111 0 111|015|016|017|01 04 1970)\b/g) || []) l.forEach((t) => assert(t.includes(nr), nr + ' fehlt: ' + t));
}
const u = (t, s) => a.uebersetzt(t, s);
assert.strictEqual(u('Notfall?', 'en'), 'Emergency?');
assert.strictEqual(u(' Worum geht es? ', 'tr'), ' Şikâyetiniz nedir? ');
assert.strictEqual(u('Donnerstag, 14. Januar um 10:05\u00a0Uhr', 'en'), 'Thursday, 14 January at 10:05');
assert.strictEqual(u('heute, 10:25\u00a0Uhr', 'uk'), 'сьогодні, 10:25');
assert.strictEqual(u('3 Tage', 'tr'), '3 gün');
assert.strictEqual(u('Di 12.01. – Do 14.01.', 'en'), 'Tue 12.01. – Thu 14.01.');
assert.strictEqual(u('Schritt 2 von 3 · Zeit wählen', 'ru'), 'Шаг 2 из 3 · Выберите время');
// Übersicht und Online-Anfrage
assert.strictEqual(u('2 Anliegen senden', 'en'), 'Send 2 requests');
assert.strictEqual(u('Termin heute, 10:25\u00a0Uhr', 'en'), 'Appointment today, 10:25');
assert.strictEqual(u('Der nächste Akuttermin ist heute, 10:25\u00a0Uhr.', 'ru'), 'Ближайший срочный приём: сегодня, 10:25.');
assert.strictEqual(u('Wir sind vom 12.01. bis 20.01.2027 im Urlaub.', 'en'), 'We are on holiday from 12.01. to 20.01.2027.');
assert.strictEqual(u('Die Praxis ist vom 12.01. bis 20.01.2027 geschlossen.', 'tr'), 'Muayenehane 12.01. – 20.01.2027 arasında kapalı.');
assert.strictEqual(u('Wir melden uns ab Montag, 18.01.', 'en'), 'We will get back to you from Monday, 18.01.');
assert.strictEqual(u('Kein Notfallkontakt: Im Notfall 112, außerhalb der Sprechzeiten 116 117. Wir melden uns ab Montag, 18.01.', 'en'), 'Not for emergencies: in an emergency call 112, outside opening hours 116 117. We will get back to you from Monday, 18.01.');
assert.strictEqual(u('Dringend: Vertretung ', 'en'), 'Urgent: stand-in practice ');
assert.strictEqual(u('; Praxis Dr. Beispiel, Telefon ', 'en'), '; Praxis Dr. Beispiel, phone ');
assert.strictEqual(u('ärztlicher Bereitschaftsdienst, Telefon ', 'en'), 'out-of-hours medical service, phone ');
assert.strictEqual(u('. Wir melden uns, wenn sie bearbeitet ist.', 'en'), '. We will get back to you once it has been processed.');
for (const t of ['Eigener Satz. Wir melden uns in der Regel am nächsten Werktag.', 'Termin nach Absprache']) assert.strictEqual(u(t, 'en'), null, 'nie halb: ' + t);
// Alle festen Texte der Übersicht und der Online-Anfrage sind übersetzt (außer denen, die nur ohne Skript, am Knopf oder anderswo stehen)
const php = fs.readFileSync(P + 'praxisherz-hinweise.php', 'utf8');
for (const [, k, t] of php.matchAll(/^    '(af_[a-z_]+)' => \['([^']+)'/gm)) if (!['af_ohne_skript', 'af_senden_mehrere'].includes(k)) for (const s of ['en', 'tr', 'uk', 'ru']) assert(u(t, s), k + ' fehlt: ' + s);
for (const t of ['Bitte kommen Sie nüchtern.', 'Praxis Dr. Beispiel', '10:25', '', 'heute geschlossen', 'constructor']) assert.strictEqual(u(t, 'en'), null, t);
assert.strictEqual(u('Notfall?', 'de'), null);
assert.strictEqual(u('Notfall?', 'xx'), null);
console.log('Sprachwahl im Browser-Skript: alle Tests bestanden.');
