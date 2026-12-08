/*
 * Praxisherz-Hinweise: Online-Anfrage (Rezept, Überweisung, Sonstiges; ab 0.8.0 mehrere Anliegen in einer Anfrage, mehrere Überweisungen).
 * Das Formular wird im Browser verschlüsselt (Web Crypto): ECDH P-256 mit einem Schlüssel nur für diese Anfrage gegen den öffentlichen
 * Schlüssel des Praxisservers, daraus mit HKDF-SHA-256 ein AES-256-GCM-Schlüssel. WordPress speichert nur den Geheimtext.
 * Spamschutz: Ticket vom Plugin (Mindestzeit, einmal gültig) und eine kleine Rechenaufgabe (SHA-256 mit führenden Null-Bits).
 * Kein Cookie, keine fremden Dienste.
 */
(function () {
  'use strict';
  var INFO = 'praxisherz-anfrage-v1';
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

  /** Daten verschlüsseln; liefert {v:1, epk, iv, ct} (ct mit 16 Byte GCM-Etikett am Ende). */
  async function verschluesseln(daten, schluesselB64) {
    var s = krypto.subtle;
    var praxis = await s.importKey('spki', vonB64(schluesselB64), {name: 'ECDH', namedCurve: 'P-256'}, false, []);
    var eigen = await s.generateKey({name: 'ECDH', namedCurve: 'P-256'}, true, ['deriveBits']);
    var bits = await s.deriveBits({name: 'ECDH', public: praxis}, eigen.privateKey, 256);
    var epk = new Uint8Array(await s.exportKey('raw', eigen.publicKey));
    var hk = await s.importKey('raw', bits, 'HKDF', false, ['deriveKey']);
    var aes = await s.deriveKey({name: 'HKDF', hash: 'SHA-256', salt: epk, info: kodierer.encode(INFO)}, hk, {name: 'AES-GCM', length: 256}, false, ['encrypt']);
    var iv = krypto.getRandomValues(new Uint8Array(12));
    var ct = await s.encrypt({name: 'AES-GCM', iv: iv, additionalData: kodierer.encode(INFO)}, aes, kodierer.encode(JSON.stringify(daten)));
    return {v: 1, epk: b64(epk), iv: b64(iv), ct: b64(ct)};
  }

  function nullBits(h, bits) {
    var voll = Math.floor(bits / 8);
    for (var i = 0; i < voll; i++) if (h[i] !== 0) return false;
    var rest = bits % 8;
    return rest === 0 || (h[voll] >> (8 - rest)) === 0;
  }

  /** Rechenaufgabe: kleinste Zahl, für die SHA-256(Ticket:Zahl) mit „bits“ Null-Bits beginnt (gleich wie im Plugin). */
  async function rechnen(ticket, bits) {
    for (var n = 0; n < 50000000; n++) {
      var h = new Uint8Array(await krypto.subtle.digest('SHA-256', kodierer.encode(ticket + ':' + n)));
      if (nullBits(h, bits)) return String(n);
    }
    throw new Error('Rechenaufgabe');
  }

  /** Gewählte Anliegen (Kacheln zum Ankreuzen; sie stehen außerhalb des Formulars und hängen über form="…" daran). */
  function gewaehlt(box) {
    var arten = [];
    box.querySelectorAll('input[name="art"]').forEach(function (c) { if (c.checked) arten.push(c.value); });
    return arten;
  }

  /**
   * Formularinhalt als Daten für die Praxis: Name, Geburtsdatum, Telefon einmal, dazu je gewähltem Anliegen ein Eintrag in „anliegen“
   * (jede Überweisung ein eigener Eintrag). Der Praxisserver legt alles als eine Anfrage ins Modul Telefon.
   */
  function datenAus(form, arten) {
    var wert = function (e) { return e && typeof e.value === 'string' ? e.value.trim() : ''; };
    var feld = function (n) { return wert(form.elements[n]); };
    var wahl = function (n) { return (form.querySelector('input[name="' + n + '"]:checked') || {}).value || ''; };
    var d = {vorname: feld('vorname'), nachname: feld('nachname'), geburtsdatum: feld('geburtsdatum'), telefon: feld('telefon'),
      einwilligung: !!(form.elements.einwilligung && form.elements.einwilligung.checked), anliegen: []};
    arten.forEach(function (art) {
      var teil = form.querySelector('.ph-af-teil[data-art="' + art + '"]');
      if (!teil) return;
      if (art === 'rezept') {
        var meds = [];
        teil.querySelectorAll('.ph-af-med').forEach(function (z) {
          var name = wert(z.querySelector('[name="med_name"]'));
          if (name) meds.push({name: name, staerke: wert(z.querySelector('[name="med_staerke"]')), menge: wert(z.querySelector('[name="med_menge"]'))});
        });
        d.anliegen.push({art: 'rezept', medikamente: meds, abgabe: wahl('abgabe_rezept')});
      } else if (art === 'ueberweisung') {
        teil.querySelectorAll('.ph-af-ueb').forEach(function (z) {
          var fach = wert(z.querySelector('[name="fachrichtung"]'));
          if (fach) d.anliegen.push({art: 'ueberweisung', fachrichtung: fach, grund: wert(z.querySelector('[name="grund"]')), abgabe: wahl('abgabe_ueberweisung')});
        });
      } else {
        d.anliegen.push({art: 'sonstiges', nachricht: wert(teil.querySelector('[name="nachricht"]'))});
      }
    });
    return d;
  }

  /** Liste mit Zeilen zum Hinzufügen und Entfernen (Medikamente, Überweisungen); data-max = höchstens so viele Zeilen. */
  function liste(teil) {
    var box = teil.querySelector('.ph-af-liste');
    var plus = teil.querySelector('.ph-af-plus');
    if (!box || !plus) return function () {};
    var max = parseInt(box.getAttribute('data-max'), 10) || 10;
    var pruefen = function () {
      var z = box.querySelectorAll('.ph-af-zeile');
      z.forEach(function (x, i) { x.querySelector('.ph-af-weg').hidden = z.length < 2; x.querySelector('input').required = i === 0; });
      plus.hidden = z.length >= max;
    };
    plus.addEventListener('click', function () {
      var neu = box.querySelector('.ph-af-zeile').cloneNode(true);
      neu.querySelectorAll('input').forEach(function (i) { i.value = ''; });
      box.appendChild(neu);
      pruefen();
      neu.querySelector('input').focus();
    });
    box.addEventListener('click', function (e) {
      var weg = e.target.closest('.ph-af-weg');
      if (weg) { weg.closest('.ph-af-zeile').remove(); pruefen(); }
    });
    pruefen();
    return function () {
      box.querySelectorAll('.ph-af-zeile').forEach(function (z, i) { if (i > 0) z.remove(); });
      box.querySelectorAll('input').forEach(function (i) { i.value = ''; });
      pruefen();
    };
  }

  function einrichten(box) {
    var form = box.querySelector('form.ph-af');
    if (!form) return;
    var status = box.querySelector('.ph-af-status');
    var fertig = box.querySelector('.ph-af-fertig');
    var knopf = form.querySelector('.ph-af-senden');
    var route = box.getAttribute('data-route') || '';
    var schluessel = box.getAttribute('data-schluessel') || '';
    var ticket = null;
    var aufgabe = null;
    if (!krypto || !krypto.subtle) {
      status.textContent = 'Ihr Browser kann die Anfrage nicht verschlüsseln. Bitte einen aktuellen Browser verwenden oder rufen Sie uns an.';
      knopf.disabled = true;
      return;
    }
    var heute = new Date();
    var geb = form.elements.geburtsdatum;
    if (geb) geb.max = heute.getFullYear() + '-' + String(heute.getMonth() + 1).padStart(2, '0') + '-' + String(heute.getDate()).padStart(2, '0');

    // Anliegen: nur die Teile der angekreuzten Kacheln sind sichtbar und zählen bei der Prüfung; ohne Wahl nur die Kacheln.
    var umschalten = function () {
      var arten = gewaehlt(box);
      form.querySelectorAll('.ph-af-teil').forEach(function (t) { var an = arten.indexOf(t.getAttribute('data-art')) >= 0; t.hidden = !an; t.disabled = !an; });
      form.hidden = arten.length === 0 || !fertig.hidden;
      box.querySelectorAll('.ph-af-kachel input').forEach(function (c) { c.closest('.ph-af-kachel').classList.toggle('ph-af-an', c.checked); });
      var n = arten.length;
      knopf.textContent = n > 1 ? n + ' Anliegen senden' : 'Anfrage senden';
    };
    box.querySelectorAll('input[name="art"]').forEach(function (c) { c.addEventListener('change', umschalten); });
    var leeren = [];
    form.querySelectorAll('.ph-af-teil').forEach(function (t) { leeren.push(liste(t)); });

    // Nur die Anliegen leeren (Name, Geburtsdatum, Telefon und Einwilligung bleiben für ein weiteres Anliegen).
    var anliegenLeeren = function () {
      box.querySelectorAll('input[name="art"]').forEach(function (c) { c.checked = box.querySelector('.ph-af-einzeln') ? c.checked : false; });
      leeren.forEach(function (f) { f(); });
      form.querySelectorAll('.ph-af-teil textarea').forEach(function (t) { t.value = ''; });
      form.querySelectorAll('.ph-af-wahl').forEach(function (w) { var r = w.querySelector('input[type="radio"]'); if (r) r.checked = true; });
    };
    umschalten();

    // Ticket und Rechenaufgabe beim ersten Antippen holen bzw. rechnen (läuft, während das Formular ausgefüllt wird).
    var vorbereiten = function () {
      if (aufgabe) return aufgabe;
      aufgabe = fetch(route + '/anfrage/ticket', {credentials: 'omit', cache: 'no-store'})
        .then(function (r) { return r.json().then(function (j) { if (!r.ok || !j.ok) throw new Error(j.message || 'Die Online-Anfrage ist gerade nicht erreichbar.'); return j; }); })
        .then(function (j) { ticket = j.ticket; return rechnen(j.ticket, j.bits); });
      aufgabe.catch(function () { aufgabe = null; });
      return aufgabe;
    };
    form.addEventListener('focusin', vorbereiten);
    box.querySelectorAll('input[name="art"]').forEach(function (c) { c.addEventListener('change', function () { vorbereiten(); }); });

    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      var arten = gewaehlt(box);
      if (!arten.length) { status.textContent = 'Bitte oben mindestens ein Anliegen ankreuzen.'; return; }
      if (!form.reportValidity()) return;
      knopf.disabled = true;
      status.textContent = 'Wird verschlüsselt und gesendet …';
      try {
        var zahl = await vorbereiten();
        var paket = await verschluesseln(datenAus(form, arten), schluessel);
        var r = await fetch(route + '/anfrage', {method: 'POST', credentials: 'omit', headers: {'Content-Type': 'application/json'},
          body: JSON.stringify({ticket: ticket, zahl: zahl, webseite: form.elements.webseite.value, paket: paket})});
        var j = await r.json().catch(function () { return {}; });
        if (!r.ok || !j.ok) throw new Error(j.message || 'Die Anfrage ließ sich nicht senden. Bitte erneut versuchen oder rufen Sie uns an.');
        anliegenLeeren();
        status.textContent = '';
        fertig.querySelector('.ph-af-nummer').textContent = String(j.nummer || '');
        fertig.hidden = false;
        umschalten();
        fertig.focus();
      } catch (err) {
        status.textContent = err.message;
      } finally {
        knopf.disabled = false;
        aufgabe = null;          // Ticket gilt nur einmal: für die nächste Anfrage neu holen
        ticket = null;
      }
    });
    box.querySelector('.ph-af-neu').addEventListener('click', function () {
      fertig.hidden = true;
      umschalten();
      var k = box.querySelector('.ph-af-kachel input');
      if (k) k.focus();
    });
    // Fenster geschlossen: alles vergessen (die Angaben bleiben nur, solange das Fenster offen ist).
    var fenster = box.closest('dialog');
    if (fenster) fenster.addEventListener('close', function () { anliegenLeeren(); form.reset(); fertig.hidden = true; status.textContent = ''; umschalten(); });
  }

  function start() {
    document.querySelectorAll('.ph-anfrage').forEach(einrichten);
    var knopf = document.querySelector('.ph-af-knopf');
    var fenster = document.querySelector('.ph-af-fenster');
    if (knopf && fenster && typeof fenster.showModal === 'function') {
      knopf.addEventListener('click', function () { fenster.showModal(); var i = fenster.querySelector('.ph-af-kacheln a, .ph-af-kacheln input'); if (i) i.focus(); });
      fenster.querySelector('.ph-af-zu').addEventListener('click', function () { fenster.close(); });
      fenster.addEventListener('click', function (e) { if (e.target === fenster) fenster.close(); });
    } else if (knopf) {
      knopf.hidden = true;
    }
  }

  if (typeof module === 'object' && module.exports) module.exports = {verschluesseln: verschluesseln, rechnen: rechnen, nullBits: nullBits, datenAus: datenAus};
  if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
  }
})();
