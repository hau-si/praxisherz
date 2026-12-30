// Stiftdaten aus einem unterschriebenen PDF öffnen. PDF und Schlüssel verlassen den Browser nicht.
// Dieselbe Datei liegt in den Modulen Signatur und Fragebogen (Test): Stiftdaten des Pads (.sdb) oder Strichverlauf aus dem Browser (art „strichverlauf“).
// Format: modules/signatur/lib/padnachweis.py; Schlüssel vom Schlüsselblatt: core/lib/praxisherz/stiftschluessel.py.
(function () {
  'use strict';
  var FORMAT = 'praxisherz-stiftdaten-1', ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  var $ = function (id) { return document.getElementById(id); }, los = $('stift-los');
  if (!los) return;
  var text = function (s) { return new TextEncoder().encode(s); };
  var b64 = function (s) { return Uint8Array.from(atob(s), function (z) { return z.charCodeAt(0); }); };
  var url64 = function (b) { return btoa(String.fromCharCode.apply(null, b)).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); };
  var sha = function (b) { return crypto.subtle.digest('SHA-256', b).then(function (h) { return new Uint8Array(h); }); };
  var hex = function (b) { return Array.from(b, function (x) { return x.toString(16).padStart(2, '0'); }).join(''); };
  var kurz = function (h) { return h.slice(0, 16) + '…' + h.slice(-8); };      // wie padnachweis.kurz und im PDF
  function latin(b) { var t = ''; for (var i = 0; i < b.length; i += 32768) t += String.fromCharCode.apply(null, b.subarray(i, i + 32768)); return t; }
  function lesen(t) {
    var m = t.match(new RegExp('\\{"format":"' + FORMAT + '"[^{}]*\\}'));
    if (!m) return null;
    try { return JSON.parse(m[0]); } catch (e) { return null; }
  }
  // Text der gepackten Daten; false = fängt nicht wie Stiftdaten an, null = beschädigt oder falsch geschnitten.
  async function entpacken(b) {
    var teile = [], n = 0;
    try {
      var leser = new Blob([b]).stream().pipeThrough(new DecompressionStream('deflate')).getReader();
      for (;;) {
        var s = await leser.read();
        if (s.done) break;
        if (!teile.length && latin(s.value.subarray(0, 60)).indexOf('{"format"') < 0) { leser.cancel().catch(function () {}); return false; }
        teile.push(s.value); n += s.value.length;
        if (n > 2e7) { leser.cancel().catch(function () {}); return false; }
      }
    } catch (e) { return null; }
    return teile.map(latin).join('');
  }
  // Ein anderes Programm kann das PDF neu geschrieben und den Anhang dabei gepackt haben: dann die gepackten Teile durchsehen.
  async function finden(bytes) {
    var t = latin(bytes), d = lesen(t);
    if (d || typeof DecompressionStream === 'undefined') return d;
    for (var ab = t.indexOf('stream'); ab >= 0; ab = t.indexOf('stream', ab + 6)) {
      if (t.slice(ab - 3, ab) === 'end') continue;
      var a = ab + 6 + (t[ab + 6] === '\r' ? 2 : 1), ende = t.indexOf('endstream', a);
      if (ende < 0) break;
      if (t.charCodeAt(a) !== 0x78) { ab = ende; continue; }
      // Vor „endstream“ steht oft noch ein Zeilenumbruch, der nicht zu den gepackten Daten gehört und das Entpacken abbricht.
      var schnitte = [ende];
      while (schnitte.length < 3 && /[\r\n]/.test(t[schnitte[schnitte.length - 1] - 1])) schnitte.push(schnitte[schnitte.length - 1] - 1);
      for (var i = schnitte.length - 1; i >= 0; i--) {
        var inhalt = await entpacken(bytes.subarray(a, schnitte[i]));
        if (inhalt === false) break;      // etwas anderes als Stiftdaten
        d = inhalt ? lesen(inhalt) : null;
        if (d) return d;
      }
      ab = ende;
    }
    return null;
  }
  async function schluessel(eingabe) {
    var roh = eingabe.toUpperCase().replace(/[\s-]/g, '').replace(/0/g, 'O').replace(/1/g, 'I').replace(/8/g, 'B');
    if (!/^[A-Z2-7]{56}$/.test(roh)) throw new Error('Der Schlüssel hat 56 Buchstaben und Ziffern in 14 Gruppen. Bitte prüfen Sie die Eingabe.');
    var aus = new Uint8Array(35), puffer = 0, bits = 0, p = 0;
    for (var i = 0; i < 56; i++) { puffer = (puffer << 5 | ALPHABET.indexOf(roh[i])) & 0xffff; bits += 5; if (bits >= 8) { bits -= 8; aus[p++] = puffer >> bits & 255; } }
    var d = aus.slice(0, 32), pruef = await sha(d);
    if (pruef[0] !== aus[32] || pruef[1] !== aus[33] || pruef[2] !== aus[34]) throw new Error('Im Schlüssel ist ein Tippfehler. Bitte vergleichen Sie ihn mit dem Schlüsselblatt.');
    return d;
  }
  async function oeffnen(d, geheim) {
    var pub = b64(d.empfaenger), einmal = b64(d.einmal), art = { name: 'ECDH', namedCurve: 'P-256' }, k, klar;
    var falsch = 'Dieser Schlüssel passt nicht zum PDF. Nötig ist das Schlüsselblatt mit der Kennung ' + d.kennung + '.';
    try {
      var eigen = await crypto.subtle.importKey('jwk', { kty: 'EC', crv: 'P-256', x: url64(pub.slice(1, 33)), y: url64(pub.slice(33)), d: url64(geheim), ext: false }, art, false, ['deriveBits']);
      var fremd = await crypto.subtle.importKey('raw', einmal, art, false, []);
      var gemeinsam = await crypto.subtle.importKey('raw', await crypto.subtle.deriveBits({ name: 'ECDH', public: fremd }, eigen, 256), 'HKDF', false, ['deriveKey']);
      var info = new Uint8Array([].concat(Array.from(text(FORMAT)), Array.from(einmal), Array.from(pub)));
      k = await crypto.subtle.deriveKey({ name: 'HKDF', hash: 'SHA-256', salt: new Uint8Array(0), info: info }, gemeinsam, { name: 'AES-GCM', length: 256 }, false, ['decrypt']);
      klar = await crypto.subtle.decrypt({ name: 'AES-GCM', iv: b64(d.nonce), additionalData: text(FORMAT) }, k, b64(d.daten));
    } catch (e) { throw new Error(falsch); }
    return JSON.parse(new TextDecoder().decode(klar));
  }
  function el(name, inhalt, klasse) { var e = document.createElement(name); if (inhalt) e.textContent = inhalt; if (klasse) e.className = klasse; return e; }
  function laden(bytes, name, art) {
    var a = document.createElement('a'), u = URL.createObjectURL(new Blob([bytes], { type: art }));
    a.href = u; a.download = name; a.click(); setTimeout(function () { URL.revokeObjectURL(u); }, 10000);
  }
  // Strichverlauf aus dem Browser (Fragebogen, src/Stiftdaten.php): Punkte [ms, x, y, Druck], x und y in Zehntel-Bildpunkten
  function verlauf(roh) {
    var v = JSON.parse(new TextDecoder().decode(roh)), ns = 'http://www.w3.org/2000/svg', bild = document.createElementNS(ns, 'svg'), z = el('div'), ende = 0, punkte = 0, druck = false;
    bild.setAttribute('viewBox', '0 0 ' + v.breite * 10 + ' ' + v.hoehe * 10); bild.setAttribute('class', 'stift-bild'); bild.setAttribute('role', 'img'); bild.setAttribute('aria-label', 'Unterschrift aus dem Verlauf gezeichnet');
    v.striche.forEach(function (s) {
      var l = document.createElementNS(ns, 'polyline');
      l.setAttribute('points', s.map(function (p) { return p[1] + ',' + p[2]; }).join(' ')); bild.append(l);
      s.forEach(function (p) { ende = Math.max(ende, p[0]); punkte++; if (p.length > 3) druck = true; });
    });
    z.append(bild, el('p', { touch: 'Mit dem Finger', pen: 'Mit einem Stift', mouse: 'Mit der Maus' }[v.art] + ' geschrieben, ' + (ende / 1000).toFixed(1).replace('.', ',') + ' Sekunden, ' + v.striche.length + (v.striche.length === 1 ? ' Strich, ' : ' Striche, ')
      + punkte + ' Punkte, ' + (druck ? 'mit' : 'ohne') + ' Druck.' + (v.gekuerzt ? ' Der Verlauf ist nicht vollständig, er war zu lang.' : '')));
    return z;
  }
  async function zeigen(i) {
    var aus = $('stift-ergebnis'), wann = i.zeit ? new Date(i.zeit * 1000).toLocaleString('de-DE', { timeZone: 'Europe/Berlin' }) : 'unbekannt';
    aus.append(el('p', i.titel + ', ' + i.patient + (i.geburtsdatum ? ', geb. ' + i.geburtsdatum : '') + '. Unterschrieben am ' + wann + (i.pad ? ' am Pad „' + i.pad + '“' : '') + (i.vorgang ? ', Vorgang ' + i.vorgang : '') + '.'));
    var ausBrowser = i.unterschriften.every(function (u) { return u.art === 'strichverlauf'; });
    for (var n = 0; n < i.unterschriften.length; n++) {
      var u = i.unterschriften[n], roh = b64(u.sdb), stimmt = hex(await sha(roh)) === u.sha256, z = el('p');
      if (!stimmt) throw new Error('Die Stiftdaten sind beschädigt.');
      var k = el('button', 'Stiftdaten herunterladen (' + u.wer + ')', 'secondary'); k.type = 'button';
      k.addEventListener('click', laden.bind(null, roh, 'stiftdaten-' + (i.vorgang || 'fragebogen') + '-' + (n + 1) + (u.art === 'strichverlauf' ? '.json' : '.sdb'), 'application/octet-stream'));
      if (u.art === 'strichverlauf') aus.append(verlauf(roh));
      z.append(k, el('br'), el('small', 'SHA-256: ' + u.sha256, 'muted us-lang')); aus.append(z);
    }
    var auf = el('details'); auf.append(el('summary', 'Text, der unterschrieben wurde'), el('pre', i.text, 'us-text')); aus.append(auf);
    aus.append(el('p', ausBrowser ? 'Die Datei enthält Zeit, Ort und gegebenenfalls Druck jedes Punkts. Geben Sie sie bei Bedarf einem Schriftsachverständigen.' : 'Das Format gehört zum Pad von signotec. Auswerten kann es ein Schriftsachverständiger mit der Software des Herstellers.', 'muted'));
  }
  var laeuft = 0;
  async function pruefen() {
    var stand = $('stift-status'), datei = $('stift-pdf').files[0], eingabe = $('stift-schluessel').value.trim(), nr = ++laeuft;
    var sagen = function (t, klasse) { if (nr === laeuft) { stand.className = klasse || 'muted'; stand.textContent = t; } };
    $('stift-ergebnis').replaceChildren();
    if (!datei) { sagen('Bitte zuerst ein PDF wählen.', 'error'); return; }
    if (!window.crypto || !crypto.subtle) { sagen('Dieser Browser kann das nur über eine sichere Verbindung (https).', 'error'); return; }
    sagen('Wird gelesen …');
    try {
      var bytes = new Uint8Array(await datei.arrayBuffer()), d = await finden(bytes), gesperrt = !d && /\/Encrypt\s/.test(latin(bytes));
      if (!d && gesperrt) throw new Error('Dieses PDF ist mit einem Passwort geschützt. Bitte nehmen Sie die Fassung ohne Passwort, zum Beispiel aus der Akte.');
      if (!d) throw new Error('In diesem PDF sind keine Stiftdaten.');
      if (!eingabe) { sagen('Stiftdaten gefunden, verschlüsselt mit dem Schlüssel ' + d.kennung + '. Zum Öffnen den Schlüssel vom Schlüsselblatt eingeben.', 'notice'); return; }
      var i = await oeffnen(d, await schluessel(eingabe));
      if (nr !== laeuft) return;
      if (kurz(i.unterschriften[0].sha256) !== d.pruefsumme) throw new Error('Die Prüfsumme passt nicht zu den Stiftdaten. Das PDF wurde verändert.');
      await zeigen(i); sagen('Geöffnet. Vergleichen Sie Text und Prüfsumme (' + d.pruefsumme + ') mit dem Dokument in der Akte.', 'notice');
    } catch (e) { $('stift-ergebnis').replaceChildren(); sagen(e.message, 'error'); }
  }
  los.addEventListener('click', pruefen);
  $('stift-schluessel').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); pruefen(); } });
  $('stift-schluessel').addEventListener('input', function () { los.textContent = this.value.trim() ? 'Stiftdaten öffnen' : 'PDF prüfen'; });
})();
