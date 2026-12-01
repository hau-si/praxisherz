/*
 * Praxisherz-Briefkasten: Fragebogen für Patienten, eine Frage je Bildschirm.
 * Sicherheit: Der Schlüsselabdruck steht im Link hinter „#“ (erreicht nie einen Server). Der öffentliche Schlüssel der Einladung muss
 * dazu passen, sonst wird nichts angezeigt. Die Antworten werden hier im Browser verschlüsselt (Web Crypto: ECDH P-256 mit einem
 * Schlüssel nur für diese Sendung, HKDF-SHA-256, AES-256-GCM, Zusatzdaten = Kennung der Einladung). Der Briefkasten sieht nur Geheimtext.
 * Alle Texte werden als Text eingefügt (nie als HTML). Kein Cookie, kein Speicher im Browser, keine fremden Dienste.
 */
(function () {
  'use strict';
  var INFO = 'praxisherz-fragebogen-v1';
  var kodierer = new TextEncoder();
  var krypto = (typeof globalThis !== 'undefined' && globalThis.crypto) || (typeof window !== 'undefined' && window.crypto);

  function b64(bytes) {
    var s = '';
    var u = new Uint8Array(bytes);
    for (var i = 0; i < u.length; i++) s += String.fromCharCode(u[i]);
    return btoa(s);
  }
  function vonB64(text) {
    var s = atob(text);
    var u = new Uint8Array(s.length);
    for (var i = 0; i < s.length; i++) u[i] = s.charCodeAt(i);
    return u;
  }

  /** Abdruck des öffentlichen Schlüssels: SHA-256 über SPKI, Base64url, 22 Zeichen (gleich wie im Modul). */
  async function abdruck(spkiB64) {
    var h = await krypto.subtle.digest('SHA-256', vonB64(spkiB64));
    return b64(h).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '').slice(0, 22);
  }

  /** Antworten verschlüsseln; liefert {v:1, epk, iv, ct} (ct mit 16 Byte GCM-Etikett am Ende). */
  async function verschluesseln(daten, spkiB64, id) {
    var s = krypto.subtle;
    var praxis = await s.importKey('spki', vonB64(spkiB64), {name: 'ECDH', namedCurve: 'P-256'}, false, []);
    var eigen = await s.generateKey({name: 'ECDH', namedCurve: 'P-256'}, true, ['deriveBits']);
    var bits = await s.deriveBits({name: 'ECDH', public: praxis}, eigen.privateKey, 256);
    var epk = new Uint8Array(await s.exportKey('raw', eigen.publicKey));
    var hk = await s.importKey('raw', bits, 'HKDF', false, ['deriveKey']);
    var aes = await s.deriveKey({name: 'HKDF', hash: 'SHA-256', salt: epk, info: kodierer.encode(INFO)}, hk, {name: 'AES-GCM', length: 256}, false, ['encrypt']);
    var iv = krypto.getRandomValues(new Uint8Array(12));
    var ct = await s.encrypt({name: 'AES-GCM', iv: iv, additionalData: kodierer.encode(INFO + '|' + id)}, aes, kodierer.encode(JSON.stringify(daten)));
    return {v: 1, epk: b64(epk), iv: b64(iv), ct: b64(ct)};
  }

  function nullBits(h, bits) {
    var voll = Math.floor(bits / 8);
    for (var i = 0; i < voll; i++) if (h[i] !== 0) return false;
    var rest = bits % 8;
    return rest === 0 || (h[voll] >> (8 - rest)) === 0;
  }

  /** Rechenaufgabe gegen massenhaftes Absenden: kleinste Zahl, für die SHA-256(Ticket:Zahl) mit „bits“ Null-Bits beginnt. */
  async function rechnen(ticket, bits) {
    for (var n = 0; n < 50000000; n++) {
      var h = new Uint8Array(await krypto.subtle.digest('SHA-256', kodierer.encode(ticket + ':' + n)));
      if (nullBits(h, bits)) return String(n);
    }
    throw new Error('Rechenaufgabe');
  }

  // ---- Logik des Fragebogens (auch unter Node testbar) -------------------------------------------------------------------

  /** Ist der Baustein sichtbar? „wenn“: nur zeigen, wenn die Antwort auf einen früheren Baustein passt. */
  function sichtbar(b, antworten) {
    if (!b.wenn || !b.wenn.id) return true;
    var w = antworten[b.wenn.id];
    if (w === undefined || w === null) return false;
    if (Array.isArray(w)) return w.indexOf(b.wenn.wert) >= 0;
    return String(w) === String(b.wenn.wert);
  }

  function folge(bogen, antworten) {
    var o = [];
    (bogen.bausteine || []).forEach(function (b) { if (sichtbar(b, antworten)) o.push(b); });
    return o;
  }

  function leer(b, w) {
    if (w === undefined || w === null || w === '') return true;
    if (Array.isArray(w)) return w.length === 0;
    return false;
  }

  /** Fehlertext oder '' für die Antwort auf einen Baustein. */
  function pruefen(b, w) {
    if (b.typ === 'info') return '';
    if (leer(b, w)) return b.pflicht ? 'Bitte beantworten Sie diese Frage.' : '';
    if (b.typ === 'zahl') {
      var z = String(w).replace(',', '.');
      if (!/^-?\d{1,7}(\.\d{1,3})?$/.test(z)) return 'Bitte eine Zahl eingeben.';
      var n = parseFloat(z);
      if (typeof b.min === 'number' && n < b.min) return 'Die Zahl ist zu klein (mindestens ' + b.min + ').';
      if (typeof b.max === 'number' && n > b.max) return 'Die Zahl ist zu groß (höchstens ' + b.max + ').';
    }
    if (b.typ === 'datum' && !/^\d{4}-\d{2}-\d{2}$/.test(String(w))) return 'Bitte ein Datum wählen.';
    if ((b.typ === 'text' && String(w).length > 300) || (b.typ === 'textlang' && String(w).length > 3000)) return 'Der Text ist zu lang.';
    return '';
  }

  /** Nur die Antworten sichtbarer Bausteine (versteckte werden nicht mitgeschickt). */
  function auswahl(bogen, antworten) {
    var o = {};
    folge(bogen, antworten).forEach(function (b) { if (b.typ !== 'info' && !leer(b, antworten[b.id])) o[b.id] = antworten[b.id]; });
    return o;
  }

  function antwortText(b, w) {
    if (leer(b, w)) return '–';
    if (b.typ === 'janein') return w === 'ja' ? 'Ja' : 'Nein';
    if (b.typ === 'auswahl') return ((b.optionen || [])[w] || {}).text || '–';
    if (b.typ === 'mehrfach') return w.map(function (i) { return ((b.optionen || [])[i] || {}).text || ''; }).join(', ');
    if (b.typ === 'datum') { var t = String(w).split('-'); return t[2] + '.' + t[1] + '.' + t[0]; }
    if (b.typ === 'unterschrift') return 'unterschrieben';
    return String(w);
  }

  // ---- Oberfläche -----------------------------------------------------------------------------------------------------------

  function el(tag, klasse, text) {
    var e = document.createElement(tag);
    if (klasse) e.className = klasse;
    if (text !== undefined && text !== null) e.textContent = text;
    return e;
  }
  function absaetze(text) {
    var f = document.createDocumentFragment();
    String(text || '').split(/\n{2,}|\r\n\r\n/).forEach(function (t) { if (t.trim()) { var p = el('p', 'text'); p.textContent = t.trim(); f.appendChild(p); } });
    return f;
  }
  function knopf(text, klasse, aktion) {
    var k = el('button', klasse, text);
    k.type = 'button';
    k.addEventListener('click', aktion);
    return k;
  }

  function start() {
    var main = document.getElementById('fb');
    if (!main) return;
    var basis = main.getAttribute('data-basis') || '';
    var id = main.getAttribute('data-id') || '';
    var abdruckSoll = (location.hash || '').replace(/^#/, '');
    var z = {daten: null, antworten: {}, geb: '', pos: -1, fertig: false, aufgabe: null, zahl: null};

    function leeren() { while (main.firstChild) main.removeChild(main.firstChild); window.scrollTo(0, 0); }
    function kopf(titel, unter, anteil) {
      var k = el('header', 'kopf');
      k.appendChild(el('b', '', (z.daten && z.daten.praxis) || 'Ihre Praxis'));
      k.appendChild(el('span', 'titel', titel));
      if (unter) k.appendChild(el('small', '', unter));
      if (typeof anteil === 'number') {
        var f = el('div', 'fort');
        var i = el('i');
        i.style.width = Math.round(anteil * 100) + '%';
        f.appendChild(i);
        f.setAttribute('role', 'progressbar');
        f.setAttribute('aria-valuenow', String(Math.round(anteil * 100)));
        f.setAttribute('aria-valuemin', '0');
        f.setAttribute('aria-valuemax', '100');
        k.appendChild(f);
      }
      main.appendChild(k);
    }
    function schloss() { main.appendChild(el('p', 'schloss', 'Ihre Angaben werden auf diesem Gerät verschlüsselt. Nur Ihre Praxis kann sie lesen.')); }
    function unten(zurueck, weiter, weiterText) {
      var u = el('nav', 'unten');
      if (zurueck) u.appendChild(knopf('Zurück', 'zweit', zurueck));
      if (weiter) u.appendChild(knopf(weiterText || 'Weiter', 'haupt', weiter));
      main.appendChild(u);
      return u;
    }
    function fehler(text) {
      leeren();
      kopf('Fragebogen');
      var b = el('section', 'inhalt');
      b.appendChild(el('p', 'fehler', text));
      main.appendChild(b);
    }

    async function laden(code) {
      var r = await fetch(basis + '/f/' + id + '/oeffnen', {method: 'POST', credentials: 'omit', cache: 'no-store', headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({code: code || ''})});
      var j = await r.json().catch(function () { return {}; });
      if (r.status === 403 && j.sms) { z.daten = {praxis: j.praxis || ''}; return codeSeite(j.fehler || ''); }
      if (!r.ok) return fehler(j.fehler || 'Der Fragebogen ist gerade nicht erreichbar. Bitte später erneut versuchen.');
      var soll = await abdruck(j.schluessel);
      if (!abdruckSoll || soll !== abdruckSoll) return fehler('Dieser Link ist unvollständig oder verändert. Bitte öffnen Sie ihn genau so, wie Sie ihn von der Praxis bekommen haben (z. B. den QR-Code erneut scannen).');
      z.daten = j;
      z.zahl = null;
      z.aufgabe = rechnen(j.ticket, j.bits).then(function (n) { z.zahl = n; return n; });
      z.aufgabe.catch(function () {});
      startSeite();
    }

    function codeSeite(meldung) {
      leeren();
      kopf('Fragebogen', 'Sicherheitscode');
      var b = el('section', 'inhalt');
      b.appendChild(el('h2', '', 'Bitte geben Sie den Code aus der SMS ein'));
      b.appendChild(el('p', 'hinweis', 'Ihre Praxis hat Ihnen einen sechsstelligen Code per SMS geschickt.'));
      var l = el('label', 'feld');
      l.appendChild(el('span', '', 'Code'));
      var i = el('input');
      i.inputMode = 'numeric';
      i.autocomplete = 'one-time-code';
      i.maxLength = 8;
      l.appendChild(i);
      b.appendChild(l);
      if (meldung) b.appendChild(el('p', 'fehler', meldung));
      main.appendChild(b);
      var los = function () { if (i.value.trim()) laden(i.value.trim()); };
      i.addEventListener('keydown', function (e) { if (e.key === 'Enter') los(); });
      unten(null, los, 'Weiter');
      i.focus();
    }

    function startSeite() {
      leeren();
      var bogen = z.daten.bogen || {};
      kopf(z.daten.titel || 'Fragebogen');
      var b = el('section', 'inhalt');
      b.appendChild(el('h2', '', z.daten.titel || 'Fragebogen'));
      b.appendChild(absaetze(bogen.einleitung || 'Bitte beantworten Sie die folgenden Fragen. Sie können jederzeit zurückgehen.'));
      var anzahl = (bogen.bausteine || []).filter(function (x) { return x.typ !== 'info'; }).length;
      var bisZu = (bogen.bausteine || []).some(function (x) { return x.wenn; });
      if (anzahl) b.appendChild(el('p', 'hinweis', (bisZu ? 'Bis zu ' : '') + anzahl + (anzahl === 1 ? ' Frage' : ' Fragen') + ' · gültig bis ' + new Date(z.daten.ablauf * 1000).toLocaleDateString('de-DE')));
      var l = el('label', 'feld');
      l.appendChild(el('span', '', 'Zur Sicherheit: Ihr Geburtsdatum'));
      var g = el('input');
      g.type = 'date';
      g.max = new Date().toISOString().slice(0, 10);
      g.value = z.geb;
      l.appendChild(g);
      b.appendChild(l);
      var meld = el('p', 'fehler');
      meld.hidden = true;
      b.appendChild(meld);
      main.appendChild(b);
      schloss();
      unten(null, function () {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(g.value)) { meld.textContent = 'Bitte Ihr Geburtsdatum eingeben.'; meld.hidden = false; g.focus(); return; }
        z.geb = g.value;
        z.pos = 0;
        frage();
      }, 'Beginnen');
    }

    function weiterGehen() {
      var f = folge(z.daten.bogen, z.antworten);
      z.pos++;
      if (z.pos >= f.length) uebersicht(); else frage();
    }
    function zurueckGehen() {
      z.pos--;
      if (z.pos < 0) { z.pos = -1; startSeite(); } else frage();
    }

    function frage() {
      var f = folge(z.daten.bogen, z.antworten);
      if (z.pos >= f.length) { uebersicht(); return; }
      var b = f[z.pos];
      var fragen = f.filter(function (x) { return x.typ !== 'info'; });
      var nr = fragen.indexOf(b) + 1;
      leeren();
      kopf(z.daten.titel || 'Fragebogen', b.typ === 'info' ? 'Hinweis' : 'Frage ' + nr + ' von ' + fragen.length, f.length ? z.pos / f.length : 0);
      var s = el('section', 'inhalt');
      if (b.frage) s.appendChild(el('h2', '', b.frage));
      if (b.typ === 'info') s.appendChild(absaetze(b.text));
      if (b.hilfe) s.appendChild(el('p', 'hinweis', b.hilfe));
      var meld = el('p', 'fehler');
      meld.hidden = true;
      var wert = z.antworten[b.id];
      var setzen = function (w) { if (leer(b, w)) delete z.antworten[b.id]; else z.antworten[b.id] = w; };
      var lesen = null;
      var sofort = false;

      if (b.typ === 'janein' || b.typ === 'auswahl' || b.typ === 'skala') {
        sofort = true;
        var liste = el('div', 'wahl');
        var optionen = [];
        if (b.typ === 'janein') optionen = [{w: 'ja', t: 'Ja'}, {w: 'nein', t: 'Nein'}];
        else if (b.typ === 'auswahl') optionen = (b.optionen || []).map(function (o, i) { return {w: i, t: o.text}; });
        else {
          var min = typeof b.min === 'number' ? b.min : 0;
          var max = typeof b.max === 'number' ? b.max : 5;
          for (var n = min; n <= max; n++) optionen.push({w: n, t: n === min ? (b.links || '') : (n === max ? (b.rechts || '') : ''), zahl: String(n)});
        }
        optionen.forEach(function (o) {
          var k = el('button', 'option' + (b.typ === 'janein' ? ' halb' : ''));
          k.type = 'button';
          if (o.zahl !== undefined) k.appendChild(el('span', 'zahl', o.zahl));
          k.appendChild(el('span', '', o.t));
          k.setAttribute('aria-pressed', String(wert === o.w));
          k.addEventListener('click', function () {
            setzen(o.w);
            liste.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', 'false'); });
            k.setAttribute('aria-pressed', 'true');
            setTimeout(weiterGehen, 220);
          });
          liste.appendChild(k);
        });
        if (b.typ === 'janein') liste.classList.add('reihe');
        s.appendChild(liste);
      } else if (b.typ === 'mehrfach') {
        var gewaehlt = Array.isArray(wert) ? wert.slice() : [];
        var ml = el('div', 'wahl');
        (b.optionen || []).forEach(function (o, i) {
          var k = el('button', 'option mehr', o.text);
          k.type = 'button';
          k.setAttribute('aria-pressed', String(gewaehlt.indexOf(i) >= 0));
          k.addEventListener('click', function () {
            var p = gewaehlt.indexOf(i);
            if (p >= 0) gewaehlt.splice(p, 1); else gewaehlt.push(i);
            gewaehlt.sort(function (a, c) { return a - c; });
            k.setAttribute('aria-pressed', String(p < 0));
          });
          ml.appendChild(k);
        });
        s.appendChild(ml);
        lesen = function () { return gewaehlt.slice(); };
      } else if (b.typ === 'unterschrift') {
        var feld = el('div', 'unterschrift');
        var c = el('canvas');
        feld.appendChild(c);
        feld.appendChild(el('span', 'linie', 'Unterschrift'));
        s.appendChild(feld);
        var loeschen = knopf('Neu unterschreiben', 'klein', function () { strich = false; ctx.clearRect(0, 0, c.width, c.height); delete z.antworten[b.id]; });
        s.appendChild(loeschen);
        var ctx = null;
        var strich = !!wert;
        var zeichnen = false;
        var vorher = null;
        setTimeout(function () {
          var r = feld.getBoundingClientRect();
          var dpr = window.devicePixelRatio || 1;
          c.width = Math.round(r.width * dpr);
          c.height = Math.round(200 * dpr);
          c.style.height = '200px';
          ctx = c.getContext('2d');
          ctx.scale(dpr, dpr);
          ctx.lineWidth = 2.4;
          ctx.lineCap = 'round';
          ctx.lineJoin = 'round';
          ctx.strokeStyle = '#10241f';
          if (wert) { var bild = new Image(); bild.onload = function () { ctx.drawImage(bild, 0, 0, r.width, 200); }; bild.src = wert; }
        }, 0);
        var punkt = function (e) { var r = c.getBoundingClientRect(); return {x: e.clientX - r.left, y: e.clientY - r.top}; };
        c.addEventListener('pointerdown', function (e) { if (!ctx) return; zeichnen = true; vorher = punkt(e); c.setPointerCapture(e.pointerId); e.preventDefault(); });
        c.addEventListener('pointermove', function (e) {
          if (!zeichnen || !ctx) return;
          var p = punkt(e);
          ctx.beginPath(); ctx.moveTo(vorher.x, vorher.y); ctx.lineTo(p.x, p.y); ctx.stroke();
          vorher = p; strich = true; e.preventDefault();
        });
        ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (n) { c.addEventListener(n, function () { zeichnen = false; }); });
        lesen = function () {
          if (!strich || !ctx) return '';
          var aus = document.createElement('canvas');
          var faktor = Math.min(1, 600 / c.width);
          aus.width = Math.round(c.width * faktor);
          aus.height = Math.round(c.height * faktor);
          var a = aus.getContext('2d');
          a.fillStyle = '#fff';
          a.fillRect(0, 0, aus.width, aus.height);
          a.drawImage(c, 0, 0, aus.width, aus.height);
          return aus.toDataURL('image/png');
        };
      } else if (b.typ !== 'info') {
        var eingabe = el(b.typ === 'textlang' ? 'textarea' : 'input', 'eingabe');
        if (b.typ === 'datum') eingabe.type = 'date';
        if (b.typ === 'zahl') { eingabe.inputMode = 'decimal'; eingabe.autocomplete = 'off'; }
        if (b.typ === 'text') eingabe.maxLength = 300;
        if (b.typ === 'textlang') { eingabe.maxLength = 3000; eingabe.rows = 5; }
        eingabe.value = wert === undefined ? '' : String(wert);
        eingabe.setAttribute('aria-label', b.frage || 'Antwort');
        s.appendChild(eingabe);
        if (b.einheit) s.appendChild(el('span', 'einheit', b.einheit));
        lesen = function () { return eingabe.value.trim(); };
        setTimeout(function () { eingabe.focus(); }, 0);
        if (b.typ !== 'textlang') eingabe.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); weiter(); } });
      }
      s.appendChild(meld);
      main.appendChild(s);
      schloss();
      var weiter = function () {
        if (lesen) setzen(lesen());
        var f2 = pruefen(b, z.antworten[b.id]);
        if (f2) { meld.textContent = f2; meld.hidden = false; return; }
        weiterGehen();
      };
      unten(function () { if (lesen) setzen(lesen()); zurueckGehen(); }, weiter, sofort && !b.pflicht && leer(b, wert) ? 'Überspringen' : 'Weiter');
    }

    function uebersicht() {
      var f = folge(z.daten.bogen, z.antworten);
      z.pos = f.length;
      leeren();
      kopf(z.daten.titel || 'Fragebogen', 'Fast fertig', 1);
      var s = el('section', 'inhalt');
      s.appendChild(el('h2', '', 'Bitte prüfen Sie Ihre Angaben'));
      var dl = el('ol', 'pruef');
      f.forEach(function (b, i) {
        if (b.typ === 'info') return;
        var li = el('li');
        var k = el('button', 'zeile');
        k.type = 'button';
        k.appendChild(el('span', 'f', b.frage || ''));
        k.appendChild(el('span', 'a', antwortText(b, z.antworten[b.id])));
        k.addEventListener('click', function () { z.pos = i; frage(); });
        li.appendChild(k);
        dl.appendChild(li);
      });
      s.appendChild(dl);
      var status = el('p', 'status');
      status.setAttribute('role', 'status');
      s.appendChild(status);
      main.appendChild(s);
      schloss();
      var u = unten(function () { z.pos = f.length - 1; frage(); }, async function () {
        var k = u.querySelector('.haupt');
        k.disabled = true;
        status.textContent = 'Wird verschlüsselt und gesendet …';
        try {
          var zahl = await z.aufgabe;
          var paket = await verschluesseln({v: 1, id: id, geburtsdatum: z.geb, antworten: auswahl(z.daten.bogen, z.antworten), gesendet: new Date().toISOString()}, z.daten.schluessel, id);
          var r = await fetch(basis + '/f/' + id + '/senden', {method: 'POST', credentials: 'omit', cache: 'no-store', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ticket: z.daten.ticket, zahl: zahl, webseite: '', paket: paket})});
          var j = await r.json().catch(function () { return {}; });
          if (!r.ok || !j.ok) throw new Error(j.fehler || 'Senden fehlgeschlagen. Bitte erneut versuchen.');
          z.fertig = true;
          fertig();
        } catch (e) {
          status.textContent = e.message || 'Senden fehlgeschlagen. Bitte erneut versuchen.';
          k.disabled = false;
        }
      }, 'Verschlüsselt absenden');
    }

    function fertig() {
      leeren();
      kopf(z.daten.titel || 'Fragebogen', 'Gesendet', 1);
      var s = el('section', 'inhalt fertig');
      s.appendChild(el('h2', '', 'Vielen Dank!'));
      s.appendChild(el('p', 'text', 'Ihre Angaben sind verschlüsselt bei Ihrer Praxis angekommen. Sie können dieses Fenster jetzt schließen.'));
      main.appendChild(s);
    }

    window.addEventListener('beforeunload', function (e) { if (z.pos >= 0 && !z.fertig) { e.preventDefault(); e.returnValue = ''; } });
    if (!krypto || !krypto.subtle) { fehler('Ihr Browser kann die Angaben nicht verschlüsseln. Bitte öffnen Sie den Link in einem aktuellen Browser.'); return; }
    if (!/^[A-Za-z0-9_-]{22}$/.test(abdruckSoll)) { fehler('Dieser Link ist unvollständig. Bitte öffnen Sie ihn genau so, wie Sie ihn von der Praxis bekommen haben (z. B. den QR-Code erneut scannen).'); return; }
    laden('').catch(function () { fehler('Der Fragebogen ist gerade nicht erreichbar. Bitte später erneut versuchen.'); });
  }

  if (typeof module === 'object' && module.exports) {
    module.exports = {verschluesseln: verschluesseln, abdruck: abdruck, rechnen: rechnen, nullBits: nullBits, sichtbar: sichtbar, folge: folge, pruefen: pruefen, auswahl: auswahl, antwortText: antwortText};
  }
  if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
  }
})();
