// Prüft die reinen Funktionen des Editors (public/assets/bausteine.js): Abschnitte, Folgefragen, Kopieren, Antworten umstellen. Aufruf aus fragebogen.php.
'use strict';
const assert = require('assert');
const F = require('../public/assets/bausteine.js');
const liste = () => [
  {id: 'a', typ: 'janein', frage: 'A', abschnitt: 'Eins'}, {id: 'a1', typ: 'text', frage: 'A1', wenn: {id: 'a', wert: 'ja'}}, {id: 'b', typ: 'auswahl', frage: 'B', optionen: [{text: 'x'}, {text: 'y'}, {text: 'z'}],
    vorwahl: 2, versand: ['post', 'email', '']},
  {id: 'c', typ: 'text', frage: 'C', abschnitt: 'Zwei', wenn: {id: 'b', wert: 1}}, {id: 'd', typ: 'text', frage: 'D', wenn: {id: 'b', wert: 0}}];
const ids = (l) => l.map((b) => (b.abschnitt ? b.abschnitt + ':' : '') + b.id).join(' ');

assert.deepStrictEqual(F.familie(liste(), 'b'), ['b', 'c', 'd']);
// Die erste Frage wandert mit ihrer Folgefrage; der Abschnitt bleibt, wo er ist
assert.strictEqual(ids(F.bewegen(liste(), 'a', 'd')), 'Eins:b Zwei:c a a1 d');
assert.strictEqual(ids(F.bewegen(liste(), 'c', 'a')), 'Eins:c a a1 b Zwei:d');
assert.strictEqual(F.bewegen(liste(), 'a', 'a1'), null, 'nie in sich selbst');
assert.strictEqual(ids(F.abschnittBewegen(liste(), 1, 0)), 'Zwei:c d Eins:a a1 b');
assert.strictEqual(ids(F.entfernen(liste(), ['a', 'a1'])), 'Eins:b Zwei:c d');
assert.strictEqual(ids(F.einfuegen(liste(), 'a', [{id: 'n'}])), 'Eins:a a1 n b Zwei:c d');
// Kopieren: neue Kennungen, Bedingungen zeigen auf die Kopie
let l = liste(), k = F.kopieren(l, l.slice(0, 2));
assert.ok(k[0].id !== 'a' && k[1].wenn.id === k[0].id && !k[0].abschnitt);
assert.ok(!F.kopieren([], [liste()[1]])[0].wenn, 'Bedingung auf eine fehlende Frage entfällt');
// Antworten umstellen: Bedeutungen, Vorbelegung und Folgefragen wandern mit
l = liste();
const o = l[2].optionen;
assert.deepStrictEqual(F.antwortenSetzen(l, l[2], [{o: o[1], alt: 1}, {o: {text: 'neu'}, alt: -1}, {o: o[2], alt: 2}]), ['d'], 'Folgefrage der entfernten Antwort');
assert.deepStrictEqual([l[2].versand, l[2].vorwahl, l[3].wenn.wert], [['email', '', ''], 2, 0]);
// Vorschlag für Abschnitte: nichts geht verloren, Reihenfolge bleibt
const v = F.abschnitteVorschlagen([{id: 'g', typ: 'text', frage: 'Weshalb kommen Sie?'}, {id: 'm', typ: 'email', frage: 'E-Mail?'}, {id: 'r', typ: 'rauchen', frage: 'Rauchen Sie?'}, {id: 'u', typ: 'unterschrift', frage: 'Unterschrift'}]);
assert.deepStrictEqual([{typ: 'unterschrift', frage: 'Einverständnis mit der Datenschutzerklärung'}, {typ: 'unterschrift', frage: 'Datenschutz', datenschutz: false}, {typ: 'unterschrift', frage: 'Ihre Unterschrift'},
  {typ: 'unterschrift', frage: 'Ihre Unterschrift', datenschutz: true}, {typ: 'janein', frage: 'Datenschutz gelesen?'}].map(F.datenschutz), [true, false, false, true, false]);
assert.strictEqual(ids(v), 'Anlass:g Kontakt:m Gesundheit:r Abschluss:u');
// Mit der Reihenfolge des Musters: umsortiert; passt sie nicht mehr (andere Fragen, Folgefrage davor), gilt der Vorschlag nach Wortlaut
const gm = [{id: 'm', typ: 'email', frage: 'E-Mail?'}, {id: 'g', typ: 'text', frage: 'Weshalb kommen Sie?'}, {id: 'h', typ: 'text', frage: 'Seit wann?', wenn: {id: 'g', op: 'gefuellt'}}];
assert.strictEqual(ids(F.abschnitteVorschlagen(gm, [['g', 'Anlass'], ['h', ''], ['m', 'Kontakt']])), 'Anlass:g h Kontakt:m');
assert.strictEqual(F.abschnitteVorschlagen(gm, [['h', 'Anlass'], ['g', ''], ['m', 'Kontakt']])[0].id, 'm');
assert.strictEqual(F.abschnitteVorschlagen(gm, [['g', 'Anlass'], ['m', 'Kontakt']])[0].id, 'm');
// Lücke statt Text der Verrechnungsstelle: gleiche Fälle wie in zusatz.php (Abrechnung::ohneText)
for (const f of JSON.parse(require('fs').readFileSync(__dirname + '/luecke.json', 'utf8'))) {
  assert.deepStrictEqual(Object.keys(F.ohneText(f.bausteine)).sort(), f.weg.slice().sort(), f.name);
  assert.strictEqual(f.bausteine.filter((b) => F.luecke(b, f.bausteine)).length, f.weg.length ? 1 : 0, f.name + ': „Text fehlt“ genau einmal');
}
// Abrechnung über die Verrechnungsstelle: gleiche Regel wie Abrechnung::zaehlt
const pvsText = 'Ich willige in die Abrechnung über die PVS ein.';
assert.deepStrictEqual([{typ: 'janein', frage: pvsText}, {typ: 'janein', frage: 'Privatärztliche Verrechnungsstelle: Ich willige ein.'}, {typ: 'janein', frage: 'Kennen Sie die PVS?'}, {typ: 'janein', frage: 'Ich willige in PVSX ein'},
  {typ: 'janein', frage: pvsText, einwilligung_abrechnung: false}, {typ: 'janein', frage: 'Einverstanden?', einwilligung_abrechnung: true}, {typ: 'unterschrift', frage: pvsText}].map((b) => !!F.abrechnung(b)), [true, true, false, false, false, true, false]);
