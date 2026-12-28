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
assert.strictEqual(u('Schritt 2 von 3 · Zeit wählen', 'ru'), 'Шаг 2 из 3 · Выберите время');
for (const t of ['Bitte kommen Sie nüchtern.', 'Praxis Dr. Beispiel', '10:25', '', 'heute geschlossen', 'constructor']) assert.strictEqual(u(t, 'en'), null, t);
assert.strictEqual(u('Notfall?', 'de'), null);
assert.strictEqual(u('Notfall?', 'xx'), null);
console.log('Sprachwahl im Browser-Skript: alle Tests bestanden.');
