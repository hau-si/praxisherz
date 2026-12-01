/*
 * Praxisherz-Hinweise: Online-Anfrage (Rezept, Überweisung, Sonstiges).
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

  /** Formularinhalt als Daten für die Praxis (nur die gewählte Art). */
  function datenAus(form) {
    var art = (form.querySelector('input[name="art"]:checked') || {}).value || '';
    var wert = function (n) { var e = form.elements[n]; return e && typeof e.value === 'string' ? e.value.trim() : ''; };
    var d = {art: art, vorname: wert('vorname'), nachname: wert('nachname'), geburtsdatum: wert('geburtsdatum'), telefon: wert('telefon'),
      einwilligung: !!(form.elements.einwilligung && form.elements.einwilligung.checked)};
    if (art === 'rezept') {
      d.medikamente = [];
      form.querySelectorAll('.ph-af-med').forEach(function (z) {
        var name = z.querySelector('[name="med_name"]').value.trim();
        if (name) d.medikamente.push({name: name, staerke: z.querySelector('[name="med_staerke"]').value.trim(), menge: z.querySelector('[name="med_menge"]').value.trim()});
      });
      d.abgabe = (form.querySelector('input[name="abgabe_rezept"]:checked') || {}).value || '';
    } else if (art === 'ueberweisung') {
      d.fachrichtung = wert('fachrichtung');
      d.grund = wert('grund');
      d.abgabe = (form.querySelector('input[name="abgabe_ueberweisung"]:checked') || {}).value || '';
    } else {
      d.nachricht = wert('nachricht');
    }
    return d;
  }

  function einrichten(box) {
    var form = box.querySelector('form.ph-af');
    var status = box.querySelector('.ph-af-status');
    var fertig = box.querySelector('.ph-af-fertig');
    var route = box.getAttribute('data-route') || '';
    var schluessel = box.getAttribute('data-schluessel') || '';
    var ticket = null;
    var aufgabe = null;
    if (!form) return;
    if (!krypto || !krypto.subtle) {
      status.textContent = 'Ihr Browser kann die Anfrage nicht verschlüsseln. Bitte einen aktuellen Browser verwenden oder rufen Sie uns an.';
      form.querySelector('.ph-af-senden').disabled = true;
      return;
    }
    var heute = new Date();
    var geb = form.elements.geburtsdatum;
    if (geb) geb.max = heute.getFullYear() + '-' + String(heute.getMonth() + 1).padStart(2, '0') + '-' + String(heute.getDate()).padStart(2, '0');

    // Arten: nur der Teil der gewählten Art ist aktiv (abgeschaltete Teile zählen bei der Prüfung nicht mit).
    var umschalten = function () {
      var art = (form.querySelector('input[name="art"]:checked') || {}).value;
      form.querySelectorAll('.ph-af-teil').forEach(function (t) { var an = t.getAttribute('data-art') === art; t.hidden = !an; t.disabled = !an; });
    };
    form.querySelectorAll('input[name="art"]').forEach(function (r) { r.addEventListener('change', umschalten); });
    umschalten();

    // Medikamente: Zeilen hinzufügen und entfernen (höchstens 10).
    var meds = form.querySelector('.ph-af-meds');
    var zeilenPruefen = function () {
      var z = meds.querySelectorAll('.ph-af-med');
      z.forEach(function (x, i) { x.querySelector('.ph-af-weg').hidden = z.length < 2; x.querySelector('[name="med_name"]').required = i === 0; });
      form.querySelector('.ph-af-plus').hidden = z.length >= 10;
    };
    if (meds) {
      form.querySelector('.ph-af-plus').addEventListener('click', function () {
        var neu = meds.querySelector('.ph-af-med').cloneNode(true);
        neu.querySelectorAll('input').forEach(function (i) { i.value = ''; });
        meds.appendChild(neu);
        zeilenPruefen();
        neu.querySelector('input').focus();
      });
      meds.addEventListener('click', function (e) {
        var weg = e.target.closest('.ph-af-weg');
        if (weg) { weg.closest('.ph-af-med').remove(); zeilenPruefen(); }
      });
      zeilenPruefen();
    }

    // Ticket und Rechenaufgabe beim ersten Antippen holen bzw. rechnen (läuft, während das Formular ausgefüllt wird).
    var vorbereiten = function () {
      if (aufgabe) return aufgabe;
      aufgabe = fetch(route + '/anfrage/ticket', {credentials: 'omit', cache: 'no-store'})
        .then(function (r) { return r.json().then(function (j) { if (!r.ok || !j.ok) throw new Error(j.message || 'Die Online-Anfrage ist gerade nicht erreichbar.'); return j; }); })
        .then(function (j) { ticket = j.ticket; return rechnen(j.ticket, j.bits); });
      aufgabe.catch(function () { aufgabe = null; });
      return aufgabe;
    };
    form.addEventListener('focusin', vorbereiten, {once: true});

    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      if (!form.reportValidity()) return;
      var knopf = form.querySelector('.ph-af-senden');
      knopf.disabled = true;
      status.textContent = 'Wird verschlüsselt und gesendet …';
      try {
        var zahl = await vorbereiten();
        var paket = await verschluesseln(datenAus(form), schluessel);
        var r = await fetch(route + '/anfrage', {method: 'POST', credentials: 'omit', headers: {'Content-Type': 'application/json'},
          body: JSON.stringify({ticket: ticket, zahl: zahl, webseite: form.elements.webseite.value, paket: paket})});
        var j = await r.json().catch(function () { return {}; });
        if (!r.ok || !j.ok) throw new Error(j.message || 'Die Anfrage ließ sich nicht senden. Bitte erneut versuchen oder rufen Sie uns an.');
        form.reset();
        umschalten();
        if (meds) { meds.querySelectorAll('.ph-af-med').forEach(function (z, i) { if (i > 0) z.remove(); }); zeilenPruefen(); }
        status.textContent = '';
        form.hidden = true;
        fertig.querySelector('.ph-af-nummer').textContent = String(j.nummer || '');
        fertig.hidden = false;
        fertig.focus();
      } catch (err) {
        status.textContent = err.message;
      } finally {
        knopf.disabled = false;
        aufgabe = null;          // Ticket gilt nur einmal: für die nächste Anfrage neu holen
        ticket = null;
      }
    });
    box.querySelector('.ph-af-neu').addEventListener('click', function () { fertig.hidden = true; form.hidden = false; });
  }

  function start() {
    document.querySelectorAll('.ph-anfrage').forEach(einrichten);
    var knopf = document.querySelector('.ph-af-knopf');
    var fenster = document.querySelector('.ph-af-fenster');
    if (knopf && fenster && typeof fenster.showModal === 'function') {
      knopf.addEventListener('click', function () { fenster.showModal(); var i = fenster.querySelector('input:not([type="radio"])'); if (i) i.focus(); });
      fenster.querySelector('.ph-af-zu').addEventListener('click', function () { fenster.close(); });
      fenster.addEventListener('click', function (e) { if (e.target === fenster) fenster.close(); });
    } else if (knopf) {
      knopf.hidden = true;
    }
  }

  if (typeof module === 'object' && module.exports) module.exports = {verschluesseln: verschluesseln, rechnen: rechnen, nullBits: nullBits};
  if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
  }
})();
