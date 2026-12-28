/*
 * Praxisherz-Briefkasten: anonyme Bewertung der Praxis. Eine Frage je Bildschirm, ein Tippen auf ein Gesicht geht weiter.
 * Es gibt keine Kennung, kein Cookie und keinen Speicher; der Briefkasten merkt sich nur den Tag. Die Antworten werden im Browser
 * für die Praxis verschlüsselt (wie beim Fragebogen); der Abdruck des Schlüssels steht im Link hinter „#“.
 * Am Tablet der Praxis geht die Seite nach dem Dank oder nach 90 Sekunden ohne Berührung zurück zum Ruhebild.
 */
(function () {
  'use strict';
  var KENNUNG = 'bewertung-------------';
  /** Feste Längen des Geheimtexts (Bytes; der Briefkasten nimmt hier höchstens 20 000 Zeichen): Ob jemand eine Anmerkung geschrieben hat, soll die Größe nicht sagen. */
  var STUFEN = [4096, 14000];
  var GESICHTER = [[4, '😀', 'Sehr zufrieden'], [3, '🙂', 'Zufrieden'], [2, '😐', 'Weniger zufrieden'], [1, '🙁', 'Unzufrieden']];

  /** Nur Antworten auf gestellte Fragen: Gesichter 1–4, Text höchstens 1000 Zeichen. */
  function auswahl(fragen, antworten) {
    var o = {};
    (fragen || []).forEach(function (f) {
      var w = antworten[f.id];
      if (f.typ === 'gesichter' && [1, 2, 3, 4].indexOf(w) >= 0) o[f.id] = w;
      if (f.typ === 'text' && typeof w === 'string' && w.trim() !== '') o[f.id] = w.trim().slice(0, 1000);
    });
    return o;
  }

  function el(tag, klasse, text) {
    var e = document.createElement(tag);
    if (klasse) e.className = klasse;
    if (text !== undefined) e.textContent = text;
    return e;
  }

  function start() {
    var main = document.getElementById('bw');
    var F = window.PraxisherzFormular;
    if (!main || !F) return;
    var basis = main.getAttribute('data-basis') || '';
    // Hinter # steht der Schlüsselabdruck, wahlweise mit Herkunft („.a“ = Aushang, „.h“ = Homepage); beides erreicht nie einen Server.
    var marke = (location.hash || '').replace(/^#/, '').split('.');
    var soll = marke[0];
    var herkunft = marke[1] === 'a' ? 'aushang' : (marke[1] === 'h' ? 'homepage' : 'link');
    var tablet = F.tabletLesen();
    var z = {daten: null, antworten: {}, pos: 0, zahl: null, aufgabe: null, fertig: false, beginn: Date.now()};
    var ruhe = null;
    function wecken() {
      if (!tablet) return;
      clearTimeout(ruhe);
      ruhe = setTimeout(function () { F.tabletZurueck(tablet); }, z.fertig ? 6000 : 90000);
    }
    ['pointerdown', 'keydown', 'input'].forEach(function (n) { document.addEventListener(n, wecken, true); });
    wecken();

    function leeren() { while (main.firstChild) main.removeChild(main.firstChild); window.scrollTo(0, 0); }
    function kopf(anteil) {
      var k = el('header', 'kopf');
      k.appendChild(F.schriftWahl(!!tablet));
      k.appendChild(el('b', '', (z.daten && z.daten.praxis) || 'Ihre Praxis'));
      k.appendChild(el('span', 'titel', 'Anonyme Bewertung'));
      var f = el('div', 'fort');
      var i = el('i');
      i.style.width = Math.round(anteil * 100) + '%';
      f.appendChild(i);
      k.appendChild(f);
      main.appendChild(k);
    }
    function fehler(text) {
      leeren();
      var s = el('section', 'inhalt');
      s.appendChild(el('p', 'fehler', text));
      main.appendChild(s);
      if (tablet) { z.fertig = true; wecken(); }
    }
    function unten(zurueck, weiter, text) {
      var u = el('nav', 'unten');
      var k = function (t, klasse, a) { var b = el('button', klasse, t); b.type = 'button'; b.addEventListener('click', a); u.appendChild(b); return b; };
      if (zurueck) k('Zurück', 'zweit', zurueck);
      if (weiter) k(text, 'haupt', weiter);
      main.appendChild(u);
      return u;
    }

    function frage() {
      var fragen = z.daten.fragen || [];
      if (z.pos >= fragen.length) return senden();
      var f = fragen[z.pos];
      leeren();
      kopf(z.pos / fragen.length);
      var s = el('section', 'inhalt');
      if (z.pos === 0 && z.daten.einleitung) s.appendChild(el('p', 'hinweis', z.daten.einleitung));
      s.appendChild(el('h2', '', f.text));
      var zurueck = z.pos > 0 ? function () { z.pos--; frage(); } : null;
      var letzte = z.pos === fragen.length - 1;
      if (f.typ === 'gesichter') {
        var reihe = el('div', 'bw-gesichter');
        GESICHTER.forEach(function (g) {
          var k = el('button', 'bw-gesicht');
          k.type = 'button';
          k.setAttribute('aria-pressed', z.antworten[f.id] === g[0] ? 'true' : 'false');
          k.appendChild(el('span', 'bw-bild', g[1]));
          k.appendChild(el('span', 'bw-wort', g[2]));
          k.addEventListener('click', function () { z.antworten[f.id] = g[0]; z.pos++; frage(); });
          reihe.appendChild(k);
        });
        s.appendChild(reihe);
        main.appendChild(s);
        unten(zurueck, function () { delete z.antworten[f.id]; z.pos++; frage(); }, letzte ? 'Ohne Antwort absenden' : 'Überspringen');
      } else {
        var t = el('textarea');
        t.rows = 5;
        t.maxLength = 1000;
        t.value = z.antworten[f.id] || '';
        t.setAttribute('aria-label', f.text);
        s.appendChild(t);
        s.appendChild(el('p', 'hinweis', 'Freiwillig. Bitte keine Namen und keine Angaben zu Ihrer Gesundheit – die Bewertung ist anonym.'));
        main.appendChild(s);
        unten(zurueck ? function () { z.antworten[f.id] = t.value; zurueck(); } : null, function () { z.antworten[f.id] = t.value; z.pos++; frage(); }, letzte ? 'Absenden' : 'Weiter');
      }
      main.appendChild(el('p', 'schloss', 'Anonym: ohne Namen, verschlüsselt an Ihre Praxis.'));
    }

    async function senden() {
      var fragen = z.daten.fragen || [];
      var a = auswahl(fragen, z.antworten);
      leeren();
      kopf(1);
      var s = el('section', 'inhalt fertig');
      main.appendChild(s);
      if (!Object.keys(a).length) {
        s.appendChild(el('h2', '', 'Keine Bewertung abgegeben'));
        s.appendChild(el('p', 'text', 'Sie haben keine Frage beantwortet; es wurde nichts gesendet.'));
        z.fertig = true;
        if (tablet) unten(null, function () { F.tabletZurueck(tablet); }, 'Fertig'); else unten(null, function () { z.fertig = false; z.pos = 0; frage(); }, 'Von vorn');
        wecken();
        return;
      }
      var status = el('p', 'status', 'Wird verschlüsselt und gesendet …');
      status.setAttribute('role', 'status');
      s.appendChild(status);
      try {
        var zahl = await z.aufgabe;
        var warten = 3500 - (Date.now() - z.beginn);
        if (warten > 0) await new Promise(function (r) { setTimeout(r, warten); });
        var paket = await F.verschluesseln({v: 1, id: KENNUNG, antworten: a, quelle: tablet ? 'tablet' : herkunft}, z.daten.schluessel, KENNUNG, STUFEN);
        var koerper = {ticket: z.daten.ticket, zahl: zahl, webseite: '', paket: paket};
        if (tablet && tablet.tablet) koerper.tablet = tablet.tablet;
        var r = await fetch(basis + '/b/senden', {method: 'POST', credentials: 'omit', cache: 'no-store', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(koerper)});
        var j = await r.json().catch(function () { return {}; });
        if (!r.ok || !j.ok) throw new Error(j.fehler || 'Das Senden hat nicht geklappt. Bitte erneut versuchen.');
        s.removeChild(status);
        s.appendChild(el('h2', '', 'Vielen Dank!'));
        s.appendChild(el('p', 'text', z.daten.dank || 'Ihre Bewertung hilft uns, besser zu werden.'));
        z.fertig = true;
        if (tablet) unten(null, function () { F.tabletZurueck(tablet); }, 'Fertig');
        wecken();
      } catch (e) {
        status.textContent = e.message || 'Das Senden hat nicht geklappt.';
        status.className = 'fehler';
        unten(function () { z.pos = Math.max(0, fragen.length - 1); frage(); }, function () { senden(); }, 'Erneut senden');
      }
    }

    async function laden() {
      var r = await fetch(basis + '/b/oeffnen', {method: 'POST', credentials: 'omit', cache: 'no-store', headers: {'Content-Type': 'application/json'}, body: '{}'});
      var j = await r.json().catch(function () { return {}; });
      if (!r.ok) return fehler(j.fehler || 'Die Bewertung ist gerade nicht erreichbar. Bitte später erneut versuchen.');
      if (!/^[A-Za-z0-9_-]{22}$/.test(soll) || (await F.abdruck(j.schluessel)) !== soll) {
        return fehler('Dieser Link ist unvollständig oder verändert. Bitte den QR-Code erneut scannen.');
      }
      z.daten = j;
      z.beginn = Date.now();
      z.aufgabe = F.rechnen(j.ticket, j.bits);
      z.aufgabe.catch(function () {});
      frage();
    }

    if (!window.crypto || !window.crypto.subtle) { fehler('Ihr Browser kann die Bewertung nicht verschlüsseln. Bitte einen aktuellen Browser verwenden.'); return; }
    laden().catch(function () { fehler('Die Bewertung ist gerade nicht erreichbar. Bitte später erneut versuchen.'); });
  }

  if (typeof module === 'object' && module.exports) module.exports = {auswahl: auswahl, KENNUNG: KENNUNG, STUFEN: STUFEN};
  if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
  }
})();
