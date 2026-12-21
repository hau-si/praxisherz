/*
 * Modul Fragebogen: Patient aus T2med (Startcode #launch=…, Patient im sessionStorage dieses Tabs), Filter der Liste,
 * Ablegen nur beim passenden Patienten, Import von Fragebögen und der Editor der Bausteine. Alle Texte als textContent.
 */
(function () {
  'use strict';
  var meta = document.querySelector('meta[name="praxisherz-csrf"]');
  var csrf = meta ? meta.getAttribute('content') : '';
  var basis = (location.pathname.match(/^\/[a-z0-9-]+/) || ['/fragebogen'])[0];
  var SCHLUESSEL = 'fb-patient';

  function el(tag, klasse, text) {
    var e = document.createElement(tag);
    if (klasse) e.className = klasse;
    if (text !== undefined && text !== null) e.textContent = text;
    return e;
  }
  function datumDe(iso) { return /^\d{4}-\d{2}-\d{2}$/.test(iso || '') ? iso.slice(8, 10) + '.' + iso.slice(5, 7) + '.' + iso.slice(0, 4) : ''; }
  function norm(s) { return String(s || '').toLowerCase().replace(/\s+/g, ' ').trim(); }

  // ---- Patient aus T2med --------------------------------------------------------------------------------------------------
  function patient() {
    try {
      var p = JSON.parse(sessionStorage.getItem(SCHLUESSEL) || 'null');
      if (p && p.bis && p.bis * 1000 > Date.now()) return p;
      sessionStorage.removeItem(SCHLUESSEL);
    } catch (e) { /* kein Speicher */ }
    return null;
  }
  function patientSetzen(p) { try { if (p) sessionStorage.setItem(SCHLUESSEL, JSON.stringify(p)); else sessionStorage.removeItem(SCHLUESSEL); } catch (e) { /* egal */ } }

  function passt(knopf, p) {
    if (!p) return false;
    var pid = knopf.getAttribute('data-pid') || '';
    if (pid) return pid === p.pid;
    return (knopf.getAttribute('data-geb') || '') !== '' && knopf.getAttribute('data-geb') === p.geburtsdatum && norm(knopf.getAttribute('data-name')) === norm(p.name);
  }

  function zeigen() {
    var p = patient();
    var karte = document.getElementById('fb-patient');
    if (karte) {
      while (karte.firstChild) karte.removeChild(karte.firstChild);
      if (p && window.Praxisherz && window.Praxisherz.patientKarte) {
        var weg = window.Praxisherz.patientWeg('Patient entfernen');
        weg.addEventListener('click', function () { patientSetzen(null); if (window.Praxisherz && window.Praxisherz.patient) window.Praxisherz.patient.vergessen(); zeigen(); });
        karte.appendChild(window.Praxisherz.patientKarte({name: p.name, t2med: true, nummer: p.nummer || '', modul: 'fragebogen', csrf: csrf,
          info: [p.geburtsdatum ? 'geb. ' + datumDe(p.geburtsdatum) : '', p.nummer ? 'Nr. ' + p.nummer : ''].filter(Boolean).join(' · '), knoepfe: [weg]}));
      }
    }
    document.querySelectorAll('[data-fb-kontext]').forEach(function (i) { i.value = p ? p.kontext : ''; });
    document.querySelectorAll('[data-fb-feld]').forEach(function (i) {
      var f = i.getAttribute('data-fb-feld');
      if (f === 'geschlecht') {
        if (p) i.value = p.geschlecht || '';
      } else if (f === 'name' || f === 'geburtsdatum') {
        if (p) { i.value = p[f] || ''; i.readOnly = f === 'name' || !!p[f]; } else { i.value = ''; i.readOnly = false; }
      } else if (p && !i.value && p[f]) {
        i.value = p[f];
      }
    });
    document.querySelectorAll('[data-fb-nummer]').forEach(function (i) { i.value = ''; });
    // Der Patient steht nur oben in der Karte (Wahl des Nutzers 19.12.2026). Darunter hängen Handynummer und E-Mail, dazu Geburtsdatum
    // und Geschlecht nur, solange sie fehlen. Ohne Patienten bleibt der Streifen zu (außer bei der Anmeldung zur Lehrpraxis: E-Mail).
    var kurz = function () {
      var felder = document.querySelector('[data-fb-felder]');
      var n = document.querySelector('[data-fb-feld="name"]');
      var g = document.querySelector('[data-fb-feld="geburtsdatum"]');
      var s = document.querySelector('[data-fb-feld="geschlecht"]');
      var nr = document.querySelector('[data-fb-nummer]');
      var satz = document.querySelector('[data-fb-ablage-satz]');
      if (!felder || !n) return;
      var fest = n.value !== '';
      felder.classList.toggle('kurz', fest);
      felder.classList.toggle('kurz-geb', fest && !!g && g.value !== '' && g.readOnly);
      felder.classList.toggle('kurz-geschlecht', fest && !!p && !!s && s.value !== '');
      if (satz) satz.hidden = !(fest && !p && nr && nr.value !== '' && g && g.value !== '');
    };
    kurz();
    // Handynummer und E-Mail aus dem Verzeichnis der Basis vorbelegen (nur leere Felder; Wunsch des Nutzers 19.12.2026).
    // Die Antwort gilt nur, solange noch derselbe Patient gewählt ist.
    var kontaktHolen = function (wer) {
      var n = document.querySelector('[data-fb-feld="name"]');
      if (!wer || !wer.name || !n || !window.fetch) return;
      fetch(basis + '/kontakt', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf, 'X-Praxisherz-Hintergrund': '1'},
        body: JSON.stringify({nummer: wer.nummer || '', name: wer.name, geburtsdatum: wer.geburtsdatum || ''})})
        .then(function (a) { return a.ok ? a.json() : null; })
        .then(function (j) {
          if (!j || !j.ok || n.value !== wer.name) return;
          ['telefon', 'email'].forEach(function (f) {
            var i = document.querySelector('[data-fb-feld="' + f + '"]');
            if (i && !i.value && j[f]) { i.value = j[f]; i.dispatchEvent(new Event('input', {bubbles: true})); }
          });
        }).catch(function () { /* ohne Vorbelegung weiter */ });
    };
    if (p) kontaktHolen(p);
    // Ohne Patienten aus T2med: dieselbe Auswahl wie in den anderen Modulen (Telefonbuch oder von Hand), füllt die Felder zum Schicken.
    if (!p && karte && karte.hasAttribute('data-wahl') && window.Praxisherz && window.Praxisherz.patientWahl) {
      var feld = function (n) { return document.querySelector('[data-fb-feld="' + n + '"]'); };
      window.Praxisherz.patientWahl(karte, {modul: 'fragebogen', csrf: csrf,
        waehlen: function (w) {
          if (feld('name')) feld('name').value = w.name;
          if (feld('geburtsdatum')) { feld('geburtsdatum').value = w.geburtsdatum; feld('geburtsdatum').readOnly = !!w.geburtsdatum; }
          document.querySelectorAll('[data-fb-nummer]').forEach(function (i) { i.value = w.nummer || ''; });
          ['telefon', 'email'].forEach(function (n) { var i = feld(n); if (i) i.value = ''; });
          kurz();
          kontaktHolen(w);
        },
        entfernen: function () {
          ['name', 'geburtsdatum', 'telefon', 'email'].forEach(function (n) { var i = feld(n); if (i) { i.value = ''; i.readOnly = false; i.dispatchEvent(new Event('input', {bubbles: true})); } });
          document.querySelectorAll('[data-fb-nummer]').forEach(function (i) { i.value = ''; });
          kurz();
        }});
    }
    document.querySelectorAll('[data-fb-frei-ablegen]').forEach(function (k) { k.hidden = !passt(k, p); });
    document.querySelectorAll('[data-fb-ablegen]').forEach(function (k) {
      if (k.hasAttribute('data-gesperrt')) return;
      var ok = passt(k, p);
      k.disabled = !ok;
      var hinweis = document.querySelector('[data-fb-ablage-hinweis]');
      if (hinweis) hinweis.textContent = ok ? 'Wird als PDF in die Akte von ' + p.name + ' gelegt.' : (p ? 'In T2med ist gerade „' + p.name + '“ geöffnet – das passt nicht zu diesem Fragebogen. Bitte den richtigen Patienten in T2med öffnen und dort „Fragebogen“ klicken.'
        : 'Zum Ablegen den Patienten in T2med öffnen und dort „Fragebogen“ klicken – dann genügt ein Klick hier.');
    });
  }

  // Patient dieses Tabs aus einem anderen Modul (core.js): z. B. Kasse aus T2med geöffnet, danach Fragebogen ohne neuen Aufruf.
  var PH = window.Praxisherz && window.Praxisherz.patient;
  function uebernehmen() {
    if (!PH) return Promise.resolve();
    var eigen = patient();
    // Anderswo entfernt oder neuer Patient aus T2med: der bisherige gilt hier auch nicht mehr.
    if (eigen && eigen.ph && !PH.gilt(eigen.ph)) { patientSetzen(null); eigen = null; }
    return PH.holen('fragebogen', eigen && eigen.ph).then(function (h) {
      if (!h) return;
      var kopf = document.querySelector('.seitenkopf');
      if (h.fehler) { var f = el('p', h.ersatz ? 'notice' : 'error', h.fehler); f.setAttribute('role', h.ersatz ? 'status' : 'alert'); if (kopf) kopf.after(f); return; }
      var laden = el('p', 'notice', 'Patient ' + (h.name || '') + ' wird übernommen …');
      if (kopf) kopf.after(laden);
      var daten = new URLSearchParams();
      daten.set('praxisherz-csrf', csrf);
      daten.set('code', h.code);
      daten.set('von', h.von);
      return fetch(basis + '/uebergabe-einloesen', {method: 'POST', credentials: 'same-origin', body: daten})
        .then(function (r) { return r.json().then(function (j) { return {ok: r.ok, j: j}; }); })
        .then(function (a) {
          laden.remove();
          if (a.ok && a.j.patient) {
            a.j.patient.ph = h.id;
            patientSetzen(a.j.patient);
            document.dispatchEvent(new CustomEvent('ph-patient'));
            return;
          }
          var f = el('p', 'error', a.j.error || 'Der Patient ließ sich nicht übernehmen.');
          f.setAttribute('role', 'alert');
          if (kopf) kopf.after(f);
        })
        .catch(function () { laden.remove(); });
    });
  }

  function startcode() {
    // Musste sich die Person erst anmelden, hat die Anmeldeseite der Basis den Code im Tab gemerkt.
    var m = (function () { var h = location.hash || ''; if (!/launch=[0-9a-f]{64}/.test(h)) { try { h = sessionStorage.getItem('praxisherz-launch') || ''; } catch (e) { h = ''; } } try { sessionStorage.removeItem('praxisherz-launch'); } catch (e) { /* ohne sessionStorage */ } return h; })().match(/launch=([0-9a-f]{64})/);
    if (!m) return uebernehmen();
    history.replaceState(null, '', location.pathname + location.search);
    // Der Server lädt den Patienten gerade noch aus T2med (parallel zum Öffnen des Browsers); bis dahin wartet das Einlösen.
    var laden = el('p', 'notice', 'Patient wird aus T2med geladen …');
    var kopfLaden = document.querySelector('.seitenkopf');
    if (kopfLaden) kopfLaden.after(laden);
    var daten = new URLSearchParams();
    daten.set('praxisherz-csrf', csrf);
    daten.set('code', m[1]);
    return fetch(basis + '/start-einloesen', {method: 'POST', credentials: 'same-origin', body: daten})
      .then(function (r) { return r.json().then(function (j) { return {ok: r.ok, j: j}; }); })
      .then(function (a) {
        laden.remove();
        if (a.ok && a.j.patient) {
          // Für die anderen Module dieses Tabs merken (Kasse, Signatur, Sono übernehmen ihn beim Öffnen).
          if (PH) a.j.patient.ph = PH.merken({ modul: 'fragebogen', pfad: basis, ref: a.j.patient.kontext, csrf: csrf, name: a.j.patient.name, geburtsdatum: a.j.patient.geburtsdatum, nummer: a.j.patient.nummer || '' });
          patientSetzen(a.j.patient);
          // Knopf „Scores“ in T2med: gleich auf die Score-Seite (der Patient steht im Speicher dieses Tabs)
          if (a.j.patient.ziel === 'scores' && location.pathname.replace(/\/$/, '') !== basis + '/scores') location.replace(basis + '/scores');
          return;
        }
        var f = el('p', 'error', a.j.error || 'Der Start aus T2med ist abgelaufen. Bitte erneut aus T2med öffnen.');
        f.setAttribute('role', 'alert');
        var kopf = document.querySelector('.seitenkopf');
        if (kopf) kopf.after(f);
      })
      .catch(function () { laden.remove(); /* Netz */ });
  }

  // ---- Liste filtern ------------------------------------------------------------------------------------------------------
  function filter() {
    var suche = document.querySelector('[data-fb-suche]');
    if (!suche) return;
    var chip = '';
    var anwenden = function () {
      var t = norm(suche.value);
      document.querySelectorAll('.vg-liste .vg-zeile').forEach(function (z) {
        z.hidden = (t && (z.getAttribute('data-suche') || '').indexOf(t) < 0) || (chip && z.getAttribute('data-bogen') !== chip);
      });
    };
    suche.addEventListener('input', anwenden);
    document.querySelectorAll('[data-fb-chip]').forEach(function (c) {
      c.addEventListener('click', function () {
        chip = c.getAttribute('data-fb-chip');
        document.querySelectorAll('[data-fb-chip]').forEach(function (x) { x.classList.toggle('on', x === c); });
        anwenden();
      });
    });
  }

  // ---- Import ---------------------------------------------------------------------------------------------------------------
  function importieren() {
    var feld = document.querySelector('[data-fb-import]');
    if (!feld) return;
    feld.addEventListener('change', function () {
      var datei = feld.files && feld.files[0];
      if (!datei) return;
      var alt = document.querySelector('.fb-import-fehler');
      if (alt) alt.remove();
      datei.text().then(function (text) {
        return fetch(basis + '/vorlagen/import', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': csrf}, body: text});
      }).then(function (r) { return r.json(); }).then(function (j) {
        if (j.ok && j.url) { location.href = j.url; return; }
        throw new Error(j.error || 'Import fehlgeschlagen.');
      }).catch(function (e) {
        var f = el('p', 'error fb-import-fehler', e.message);
        f.setAttribute('role', 'alert');
        document.querySelector('.fb-werkzeuge').after(f);
      });
      feld.value = '';
    });
  }

  // ---- Editor ---------------------------------------------------------------------------------------------------------------
  function editor() {
    var quelle = document.getElementById('fb-daten');
    var liste = document.querySelector('[data-fb-bausteine]');
    if (!quelle || !liste) return;
    var daten = JSON.parse(quelle.textContent);
    var typen = daten.typen;
    var bausteine = daten.bausteine;
    var neueId = function () { return 'b' + Math.random().toString(36).slice(2, 9).replace(/[^a-z0-9]/g, '0'); };
    var feld = function (beschr, eingabe, breit) { var l = el('label', breit ? 'breit' : ''); l.appendChild(document.createTextNode(beschr)); l.appendChild(eingabe); return l; };
    var input = function (wert, laenge, typ) { var i = el('input'); i.type = typ || 'text'; if (laenge) i.maxLength = laenge; i.value = wert === undefined || wert === null ? '' : String(wert); return i; };
    var ib = function (name, titel, klasse) {
      var b = el('button', 'ib' + (klasse ? ' ' + klasse : ''));
      b.type = 'button'; b.title = titel; b.setAttribute('aria-label', titel);
      b.appendChild(window.Praxisherz.symbol(name));   // gemeinsame Symbole der Basis (core.js)
      return b;
    };

    function optionenText(b) {
      return (b.optionen || []).map(function (o) { return o.text + (o.punkte || o.kurz ? ' | ' + (o.punkte || 0) : '') + (o.kurz ? ' | ' + o.kurz : ''); }).join('\n');
    }
    /** Je Zeile „Text“, „Text | Punkte“ oder „Text | Punkte | Kurztext für die Akte“. */
    function optionenLesen(t) {
      return t.split('\n').map(function (z) {
        var teile = z.split('|').map(function (x) { return x.trim(); });
        var o = {text: teile[0], punkte: /^-?\d{1,2}$/.test(teile[1] || '') ? parseInt(teile[1], 10) : 0};
        if (teile[2]) o.kurz = teile[2];
        return o;
      }).filter(function (o) { return o.text; });
    }
    function stufenText(b) { return (b.stufen || []).map(function (x) { return x.ab + ': ' + x.text; }).join('\n'); }
    function stufenLesen(t) {
      return t.split('\n').map(function (z) { var m = z.match(/^\s*(-?\d+(?:[.,]\d+)?)\s*[:=]\s*(.+)$/); return m ? {ab: parseFloat(m[1].replace(',', '.')), text: m[2].trim()} : null; })
        .filter(function (x) { return x; });
    }
    var FREI = ['text', 'textlang', 'datum', 'zahl', 'telefon', 'email'];   // Bedingung hier: ausgefüllt / leer
    function frei(b) { return FREI.indexOf(b.typ) >= 0; }
    function bedingbar(b) { return ['janein', 'auswahl', 'mehrfach', 'skala'].indexOf(b.typ) >= 0 || frei(b); }
    function bedingung(ziel) { return frei(ziel) ? {id: ziel.id, op: 'gefuellt'} : {id: ziel.id, wert: werte(ziel)[0][0]}; }
    function neuerBaustein(t) {
      var b = {id: neueId(), typ: t, frage: '', pflicht: false};
      if (t === 'auswahl' || t === 'mehrfach') b.optionen = [{text: 'Antwort 1', punkte: 0}, {text: 'Antwort 2', punkte: 0}];
      if (t === 'skala') { b.min = 0; b.max = 5; b.links = ''; b.rechts = ''; }
      if (t === 'info') b.text = '';
      if (t === 'ergebnis') { b.rechnung = 'summe'; b.felder = []; b.stufen = []; }
      return b;
    }
    /** Fertige Gruppe „Rauchen“: Ja/Nein, bei Ja Zigaretten je Tag und Jahre, dazu das Rechenfeld Packungsjahre (alles danach änderbar). */
    function rauchen() {
      var ja = {id: neueId(), typ: 'janein', frage: 'Rauchen Sie?', kurz: 'Raucher', pflicht: false, eintrag: {art: 'freitext', titel: 'nic'}};
      bausteine.push(ja);            // kurz einhängen, damit neueId() keine Kennung doppelt vergibt
      var zig = {id: neueId(), typ: 'zahl', frage: 'Wie viele Zigaretten rauchen Sie pro Tag?', kurz: 'Zigaretten/Tag', pflicht: false, min: 0, max: 200, wenn: {id: ja.id, wert: 'ja'}, eintrag: {art: 'freitext', titel: 'nic'}};
      bausteine.push(zig);
      var jahre = {id: neueId(), typ: 'zahl', frage: 'Seit wie vielen Jahren rauchen Sie?', kurz: 'Raucher seit', einheit: 'Jahren', pflicht: false, min: 0, max: 100, wenn: {id: ja.id, wert: 'ja'}, eintrag: {art: 'freitext', titel: 'nic'}};
      bausteine.push(jahre);
      var py = {id: neueId(), typ: 'ergebnis', frage: 'Packungsjahre', kurz: 'Packungsjahre', rechnung: 'packyears', zig: zig.id, jahre: jahre.id, stufen: [], eintrag: {art: 'freitext', titel: 'nic'}};
      bausteine.splice(bausteine.length - 3, 3);
      return [ja, zig, jahre, py];
    }

    // ---- Gliederung (links): alle Bausteine als kurze Zeilen; anklicken wählt, ziehen (oder Alt + Pfeil) verschiebt ----
    var gl = document.querySelector('[data-fb-gliederung]');
    var gew = bausteine.length ? 0 : -1;   // gewählter Baustein (rechts steht nur dieser)
    var zieh = null;
    // Beim Ziehen am oberen oder unteren Rand der Gliederung (bzw. des Fensters) von selbst weiterrollen
    var rollen = {gl: 0, win: 0, lauf: false};
    function rollSchritt() {
      if (zieh === null || (!rollen.gl && !rollen.win)) { rollen.lauf = false; return; }
      if (rollen.gl) gl.scrollTop += rollen.gl;
      if (rollen.win) window.scrollBy(0, rollen.win);
      window.requestAnimationFrame(rollSchritt);
    }
    function rand(y, oben, unten) {   // Geschwindigkeit: je näher am Rand, desto schneller (höchstens 18 px je Bild)
      var zone = 60;
      if (y < oben + zone) return -Math.ceil(18 * Math.min(1, (oben + zone - y) / zone));
      if (y > unten - zone) return Math.ceil(18 * Math.min(1, (y - unten + zone) / zone));
      return 0;
    }
    function randRollen(e) {
      if (zieh === null || !gl) return;
      var r = gl.getBoundingClientRect();
      rollen.gl = gl.scrollHeight > gl.clientHeight ? rand(e.clientY, r.top, r.bottom) : 0;
      if (rollen.gl < 0 && gl.scrollTop <= 0) rollen.gl = 0;
      if (rollen.gl > 0 && gl.scrollTop + gl.clientHeight >= gl.scrollHeight) rollen.gl = 0;
      rollen.win = rand(e.clientY, 0, window.innerHeight);
      if ((rollen.gl || rollen.win) && !rollen.lauf) { rollen.lauf = true; window.requestAnimationFrame(rollSchritt); }
    }
    if (gl) document.addEventListener('dragover', randRollen);
    var offen = {};                        // aufgeklappte Bereiche je Baustein („<id>:<bereich>“)
    function kurztext(b) {
      var t = (b.frage || '').trim();
      if (!t && b.typ === 'info') t = (b.text || '').trim().split('\n')[0];
      if (!t) return b.typ === 'info' ? 'Hinweistext' : '(noch ohne Text)';
      return t.length > 70 ? t.slice(0, 68) + ' …' : t;
    }
    /** Bedingung zeigt auf eine frühere, dafür geeignete Frage? */
    function wennGueltig(b, i) {
      return bausteine.slice(0, i).some(function (f) { return f.id === b.wenn.id && bedingbar(f); });
    }
    function verschieben(von, vor) {       // vor = Stelle, vor der eingefügt wird (gezählt vor dem Herausnehmen)
      if (von === null || von < 0 || vor === von || vor === von + 1) return false;
      var wahl = bausteine[gew];
      var b = bausteine.splice(von, 1)[0];
      bausteine.splice(vor > von ? vor - 1 : vor, 0, b);
      gew = bausteine.indexOf(wahl);
      zeichnen();
      return true;
    }
    function zielAus() { Array.prototype.forEach.call(gl.querySelectorAll('.ziel-oben, .ziel-unten, .zieht'), function (x) { x.classList.remove('ziel-oben', 'ziel-unten', 'zieht'); }); }
    function gliederungZeichnen() {
      if (!gl) return;
      var glOben = gl.scrollTop;   // eigene Bildlaufstelle der Gliederung: sonst springt sie nach jedem Verschieben nach oben
      while (gl.firstChild) gl.removeChild(gl.firstChild);
      bausteine.forEach(function (b, i) {
        var li = el('li', 'fb-gl-zeile' + (i === gew ? ' an' : '') + (b.typ === 'info' ? ' info' : ''));
        li.draggable = true;
        var griff = el('span', 'fb-gl-griff', '⋮⋮'); griff.setAttribute('aria-hidden', 'true'); griff.title = 'Ziehen zum Verschieben';
        var knopf = el('button', 'fb-gl-knopf'); knopf.type = 'button';
        if (i === gew) knopf.setAttribute('aria-current', 'true');
        knopf.title = 'Bearbeiten (Alt + Pfeil nach oben/unten verschiebt)';
        knopf.appendChild(el('span', 'fb-gl-nr', String(i + 1)));
        knopf.appendChild(el('span', 'fb-gl-text', kurztext(b)));
        if (b.wenn && b.wenn.id) knopf.appendChild(wennGueltig(b, i) ? el('span', 'tag', 'wenn …') : el('span', 'tag err', 'Bedingung passt nicht mehr'));
        if (b.typ === 'ergebnis') knopf.appendChild(el('span', 'tag', 'nur Praxis'));
        if (b.pflicht) knopf.appendChild(el('span', 'tag', 'Pflicht'));
        knopf.appendChild(el('span', 'fb-gl-art', (typen[b.typ] || '').replace(/ \(.*$/, '')));
        knopf.addEventListener('click', function () { gew = i; zeichnen(); });
        knopf.addEventListener('keydown', function (e) {
          if (!e.altKey || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
          e.preventDefault();
          var wahl = b;
          if (verschieben(i, e.key === 'ArrowUp' ? i - 1 : i + 2)) { var k = gl.querySelectorAll('.fb-gl-knopf')[bausteine.indexOf(wahl)]; if (k) k.focus(); }
        });
        li.addEventListener('dragstart', function (e) { zieh = i; li.classList.add('zieht'); e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', String(i)); } catch (x) { /* egal */ } });
        li.addEventListener('dragend', function () { zieh = null; rollen.gl = rollen.win = 0; zielAus(); });
        var unten = function (e) { var r = li.getBoundingClientRect(); return e.clientY > r.top + r.height / 2; };
        li.addEventListener('dragover', function (e) {
          if (zieh === null) return;
          e.preventDefault();
          var u = unten(e);
          Array.prototype.forEach.call(gl.querySelectorAll('.ziel-oben, .ziel-unten'), function (x) { if (x !== li) x.classList.remove('ziel-oben', 'ziel-unten'); });
          li.classList.toggle('ziel-oben', !u); li.classList.toggle('ziel-unten', u);
        });
        li.addEventListener('drop', function (e) {
          if (zieh === null) return;
          e.preventDefault();
          var von = zieh; zieh = null; rollen.gl = rollen.win = 0;
          if (!verschieben(von, unten(e) ? i + 1 : i)) zielAus();
        });
        li.appendChild(griff); li.appendChild(knopf);
        gl.appendChild(li);
      });
      gl.scrollTop = glOben;
      var kopf = document.querySelector('[data-fb-wahl-titel]');
      if (kopf) kopf.textContent = gew >= 0 ? 'Baustein ' + (gew + 1) + ' von ' + bausteine.length : 'Noch kein Baustein';
      var leer = document.querySelector('[data-fb-leer]');
      if (leer) leer.hidden = bausteine.length > 0;
    }
    /** Selten gebrauchte Angaben: eingeklappt, der Stand steht daneben; bleibt beim Neuzeichnen offen, wenn es offen war. */
    function klapp(b, name, titel, stand, gesetzt) {
      var d = el('details', 'fb-extra breit');
      var schluessel = b.id + ':' + name;
      d.open = offen[schluessel] === undefined ? !!gesetzt : offen[schluessel];
      d.addEventListener('toggle', function () { offen[schluessel] = d.open; });
      var s = el('summary', '', titel);
      s.appendChild(el('span', 'fb-stand', ' (' + stand + ')'));
      d.appendChild(s);
      var innen = el('div', 'fb-bs-mehr');
      d.appendChild(innen);
      return {d: d, innen: innen};
    }
    function akteStand(b) {
      if (b.eintrag && typeof b.eintrag === 'object') return 'eigener Eintrag' + (b.eintrag.titel ? ' „' + b.eintrag.titel + '“' : '');
      if (b.eintrag) return 'Eintragstyp';
      return b.akte === false ? 'nicht im Akteneintrag' : 'im Eintrag des Fragebogens';
    }

    function werte(b) {
      if (b.typ === 'janein') return [['ja', 'Ja'], ['nein', 'Nein']];
      if (b.typ === 'skala') { var o = []; for (var i = b.min || 0; i <= (b.max === undefined ? 5 : b.max); i++) o.push([i, String(i)]); return o; }
      return (b.optionen || []).map(function (x, i) { return [i, x.text]; });
    }

    function zeichnen() {
      // Beim Neuzeichnen bleibt die Seite stehen: Höhe kurz festhalten, sonst springt der Browser nach oben.
      var oben = window.pageYOffset;
      liste.style.minHeight = liste.offsetHeight + 'px';
      zeichnenInnen();
      liste.style.minHeight = '';
      window.scrollTo(window.pageXOffset, oben);
    }
    function zeichnenInnen() {
      while (liste.firstChild) liste.removeChild(liste.firstChild);
      if (gew >= bausteine.length) gew = bausteine.length - 1;
      if (gew < 0 && bausteine.length) gew = 0;
      gliederungZeichnen();
      liste.style.counterReset = 'bs ' + Math.max(0, gew);   // die Nummer vor der Frage ist die Stelle im Bogen
      bausteine.forEach(function (b, i) {
        if (i !== gew) return;   // rechts steht nur der gewählte Baustein
        var li = el('li', b.typ === 'info' ? 'info' : '');
        var kopf = el('div', 'fb-bs-kopf');
        var typ = el('select');
        Object.keys(typen).forEach(function (t) { var o = el('option', '', typen[t]); o.value = t; o.selected = t === b.typ; typ.appendChild(o); });
        typ.setAttribute('aria-label', 'Art');
        typ.addEventListener('change', function () {
          b.typ = typ.value;
          if ((b.typ === 'auswahl' || b.typ === 'mehrfach') && !b.optionen) b.optionen = [{text: 'Antwort 1', punkte: 0}, {text: 'Antwort 2', punkte: 0}];
          if (b.typ === 'skala' && b.max === undefined) { b.min = 0; b.max = 5; }
          if (b.typ === 'ergebnis' && !b.rechnung) { b.rechnung = 'summe'; b.felder = []; b.stufen = []; }
          zeichnen();
        });
        var frage = input(b.frage, 300);
        frage.className = 'fb-bs-frage';
        frage.placeholder = b.typ === 'info' ? 'Überschrift (freiwillig)' : (b.typ === 'ergebnis' ? 'Name des Rechenfelds, z. B. CAT-Wert' : 'Frage');
        frage.setAttribute('aria-label', 'Frage');
        frage.addEventListener('input', function () { b.frage = frage.value; });
        kopf.appendChild(typ);
        kopf.appendChild(frage);
        var hoch = ib('hoch', 'Nach oben');
        hoch.disabled = i === 0;
        hoch.addEventListener('click', function () { bausteine.splice(i - 1, 0, bausteine.splice(i, 1)[0]); gew = i - 1; zeichnen(); });
        var runter = ib('runter', 'Nach unten');
        runter.disabled = i === bausteine.length - 1;
        runter.addEventListener('click', function () { bausteine.splice(i + 1, 0, bausteine.splice(i, 1)[0]); gew = i + 1; zeichnen(); });
        var weg = ib('loeschen', 'Baustein entfernen (zweimal klicken)', 'rot');
        weg.addEventListener('click', function () {
          if (!weg.classList.contains('sicher')) { weg.classList.add('sicher'); weg.title = 'Wirklich entfernen? Noch einmal klicken.'; weg.setAttribute('aria-label', weg.title); return; }
          bausteine.splice(i, 1); zeichnen();
        });
        kopf.appendChild(hoch); kopf.appendChild(runter); kopf.appendChild(weg);
        li.appendChild(kopf);

        var mehr = el('div', 'fb-bs-mehr');
        var haken = function (text, an, setzen) {
          var l = el('label', 'fb-check'); var c = el('input'); c.type = 'checkbox'; c.checked = !!an;
          c.addEventListener('change', function () { setzen(c.checked); });
          l.appendChild(c); l.appendChild(document.createTextNode(' ' + text));
          return l;
        };
        if (b.typ === 'info') {
          var text = el('textarea'); text.rows = 4; text.maxLength = 6000; text.value = b.text || '';
          text.addEventListener('input', function () { b.text = text.value; });
          mehr.appendChild(feld('Text (Absätze mit Leerzeile)', text, true));
        } else if (b.typ !== 'ergebnis') {
          var hilfe = input(b.hilfe, 300); hilfe.addEventListener('input', function () { b.hilfe = hilfe.value; });
          mehr.appendChild(feld('Hinweis unter der Frage', hilfe));
          mehr.appendChild(haken('Pflichtfrage', b.pflicht, function (v) { b.pflicht = v; }));
        }
        // Selten gebraucht: eingeklappt (offen, sobald etwas eingestellt ist)
        var nurGesetzt = b.nur && (b.nur.geschlecht || b.nur.alter_min !== undefined || b.nur.alter_max !== undefined);
        var kWenn = klapp(b, 'wenn', 'Nur zeigen, wenn …', b.wenn && b.wenn.id ? 'mit Bedingung' : 'immer', b.wenn && b.wenn.id);
        var kNur = klapp(b, 'nur', 'Nur für bestimmte Patienten', nurGesetzt ? 'eingeschränkt' : 'alle', nurGesetzt);
        var kAkte = klapp(b, 'akte', 'Eintrag in T2med', akteStand(b), b.eintrag);
        var extraInnen = kAkte.innen;
        if (b.typ !== 'info') {
          var kurz = input(b.kurz, 60); kurz.placeholder = 'z. B. Allergien';
          kurz.addEventListener('input', function () { b.kurz = kurz.value; });
          extraInnen.appendChild(feld('Kurztext für die Akte', kurz));
          if (b.typ !== 'unterschrift') extraInnen.appendChild(haken('in den Akteneintrag', b.akte !== false, function (v) { b.akte = v; }));
          if (b.typ !== 'unterschrift' && daten.eintraege) {
            // Eintrag in T2med: im gemeinsamen Eintrag des Fragebogens, als eigener Eintrag mit Überschrift (Freitext, Anamnese, Befund; gleiche Art und
            // Überschrift = ein Eintrag) oder als fester Eintragstyp (Familienanamnese, Sozialanamnese, Alkohol; Kürzel dazu in den Einstellungen, „Pat:“ davor).
            var art = el('select'); var gemeinsam = el('option', '', 'im Eintrag des Fragebogens'); gemeinsam.value = ''; art.appendChild(gemeinsam);
            var eigen = b.eintrag && typeof b.eintrag === 'object' ? b.eintrag : null;
            Object.keys(daten.eintraege).forEach(function (a) { var o = el('option', '', daten.eintraege[a]); o.value = 'a:' + a; o.selected = !!eigen && eigen.art === a; art.appendChild(o); });
            if (b.typ !== 'ergebnis') Object.keys(daten.eintragstypen || {}).forEach(function (t) { var o = el('option', '', daten.eintragstypen[t] + ' (Eintragstyp)'); o.value = 't:' + t; o.selected = b.eintrag === t; art.appendChild(o); });
            var ueber = input(eigen ? eigen.titel : '', 20); ueber.placeholder = 'z. B. nic'; ueber.disabled = !eigen;
            art.addEventListener('change', function () {
              var w = art.value;
              if (w.indexOf('a:') === 0) b.eintrag = {art: w.slice(2), titel: ueber.value};
              else if (w.indexOf('t:') === 0) b.eintrag = w.slice(2);
              else delete b.eintrag;
              ueber.disabled = w.indexOf('a:') !== 0;
            });
            ueber.addEventListener('input', function () { if (b.eintrag && typeof b.eintrag === 'object') b.eintrag.titel = ueber.value; });
            extraInnen.appendChild(feld('Art des Eintrags in T2med', art));
            extraInnen.appendChild(feld('Überschrift des eigenen Eintrags', ueber));
            if (b.typ !== 'ergebnis') extraInnen.appendChild(el('p', 'muted klein breit', 'Eintragstyp (Familienanamnese, Sozialanamnese, Alkohol): Die Antwort steht als eigener Eintrag dieser Art mit „Pat:“ davor in der Akte. Dafür muss unter Einstellungen das Kürzel stehen, das diese Zeilenart in Ihrem T2med hat.'));
          }
        }
        if (b.typ === 'ergebnis') {
          var rech = el('select');
          Object.keys(daten.rechnungen).forEach(function (r) { var o = el('option', '', daten.rechnungen[r]); o.value = r; o.selected = (b.rechnung || 'summe') === r; rech.appendChild(o); });
          rech.addEventListener('change', function () { b.rechnung = rech.value; zeichnen(); });
          mehr.appendChild(feld('Rechnung', rech));
          var vorher = bausteine.slice(0, i);
          if ((b.rechnung || 'summe') === 'summe') {
            var kasten = el('div', 'fb-felder breit');
            kasten.appendChild(el('span', 'fb-felder-titel', 'Punkte dieser Fragen zusammenzählen (Skala = Wert, Auswahl = Punkte der Antwort, Ja = 1, Zahl = Zahl):'));
            vorher.filter(function (x) { return ['skala', 'auswahl', 'mehrfach', 'zahl', 'janein'].indexOf(x.typ) >= 0; }).forEach(function (x) {
              kasten.appendChild(haken(x.frage || x.id, (b.felder || []).indexOf(x.id) >= 0, function (v) {
                b.felder = (b.felder || []).filter(function (f) { return f !== x.id; });
                if (v) b.felder.push(x.id);
              }));
            });
            mehr.appendChild(kasten);
          } else if (b.rechnung === 'packyears') {
            [['zig', 'Zigaretten pro Tag aus Frage'], ['jahre', 'Jahre aus Frage']].forEach(function (f) {
              var w = el('select'); var leer = el('option', '', '– wählen –'); leer.value = ''; w.appendChild(leer);
              vorher.filter(function (x) { return x.typ === 'zahl'; }).forEach(function (x) { var o = el('option', '', x.frage || x.id); o.value = x.id; o.selected = b[f[0]] === x.id; w.appendChild(o); });
              w.addEventListener('change', function () { b[f[0]] = w.value; });
              mehr.appendChild(feld(f[1], w));
            });
          } else {
            ['groesse', 'gewicht'].forEach(function (f) {
              var w = el('select'); var leer = el('option', '', '– wählen –'); leer.value = ''; w.appendChild(leer);
              vorher.filter(function (x) { return x.typ === 'zahl'; }).forEach(function (x) { var o = el('option', '', x.frage || x.id); o.value = x.id; o.selected = b[f] === x.id; w.appendChild(o); });
              w.addEventListener('change', function () { b[f] = w.value; });
              mehr.appendChild(feld(f === 'groesse' ? 'Größe in cm aus Frage' : 'Gewicht in kg aus Frage', w));
            });
          }
          var st = el('textarea'); st.rows = 3; st.value = stufenText(b); st.placeholder = '0: gering\n10: mittel';
          st.addEventListener('change', function () { b.stufen = stufenLesen(st.value); });
          mehr.appendChild(feld('Stufen, je Zeile „ab Wert: Text“', st, true));
        }
        // Nur für bestimmte Patienten (Geschlecht und Alter kommen aus T2med; entschieden beim Einladen, der Patient sieht nichts davon).
        var nur = b.nur || {};
        var nurKasten = el('div', 'fb-nur breit');
        nurKasten.appendChild(el('span', 'fb-felder-titel', 'Nur für:'));
        Object.keys(daten.geschlechter).forEach(function (g) {
          nurKasten.appendChild(haken(daten.geschlechter[g], !nur.geschlecht || nur.geschlecht.indexOf(g) >= 0, function (v) {
            var liste = (b.nur && b.nur.geschlecht) ? b.nur.geschlecht.slice() : Object.keys(daten.geschlechter);
            liste = liste.filter(function (x) { return x !== g; });
            if (v) liste.push(g);
            b.nur = b.nur || {};
            b.nur.geschlecht = liste.length === 3 ? undefined : liste;
          }));
        });
        ['alter_min', 'alter_max'].forEach(function (f) {
          var a = input(nur[f], 3, 'number'); a.min = 0; a.max = 120; a.className = 'fb-alter';
          a.addEventListener('change', function () { b.nur = b.nur || {}; if (a.value === '') delete b.nur[f]; else b.nur[f] = parseInt(a.value, 10); });
          var l = el('label', 'fb-check'); l.appendChild(document.createTextNode(f === 'alter_min' ? ' Alter ab' : ' bis')); l.appendChild(a);
          nurKasten.appendChild(l);
        });
        kNur.innen.appendChild(nurKasten);
        if (b.typ === 'auswahl' || b.typ === 'mehrfach') {
          var opt = el('textarea'); opt.rows = Math.min(8, Math.max(3, (b.optionen || []).length + 1)); opt.value = optionenText(b);
          opt.addEventListener('change', function () { b.optionen = optionenLesen(opt.value); zeichnen(); });
          mehr.appendChild(feld('Antworten, je Zeile eine („Text | Punkte | Kurztext für die Akte“, die Angaben nach | sind freiwillig)', opt, true));
          // „Sonstiges“ als letzte Antwort mit eigenem Textfeld (der Patient schreibt selbst etwas hinein).
          var soAn = el('input'); soAn.type = 'checkbox'; soAn.checked = !!b.sonstiges;
          var soL = el('label', 'fb-check breit'); soL.appendChild(soAn); soL.appendChild(document.createTextNode(' Zusätzlich „Sonstiges“ mit Textfeld anzeigen'));
          soAn.addEventListener('change', function () { if (soAn.checked) b.sonstiges = true; else delete b.sonstiges; });
          mehr.appendChild(soL);
          if (b.typ === 'auswahl') {
            // Vorbelegte Antwort: Der Patient sieht sie schon gewählt und kann sie ändern.
            var vw = el('select');
            [['', '– keine –']].concat((b.optionen || []).map(function (o, n) { return [String(n), o.text]; })).forEach(function (w) {
              var x = el('option', '', w[1]); x.value = w[0]; x.selected = (typeof b.vorwahl === 'number' ? String(b.vorwahl) : '') === w[0]; vw.appendChild(x);
            });
            vw.addEventListener('change', function () { if (vw.value === '') delete b.vorwahl; else b.vorwahl = parseInt(vw.value, 10); });
            mehr.appendChild(feld('Vorbelegte Antwort (der Patient kann sie ändern)', vw));
            // Rechnungsversand: Die Wahl des Patienten wird Voreinstellung in der Kasse (je Antwort Brief, Brief mit Duplikat oder E-Mail).
            var vsAn = el('input'); vsAn.type = 'checkbox'; vsAn.checked = Array.isArray(b.versand);
            var vsL = el('label', 'fb-check breit'); vsL.appendChild(vsAn); vsL.appendChild(document.createTextNode(' Rechnungsversand: Die Antwort legt in der Kasse fest, wie dieser Patient Rechnungen bekommt'));
            vsAn.addEventListener('change', function () { if (vsAn.checked) b.versand = (b.optionen || []).map(function (o, n) { return n === 0 ? 'post' : (n === 1 ? 'emailsms' : ''); }); else delete b.versand; zeichnen(); });
            mehr.appendChild(vsL);
            if (Array.isArray(b.versand)) {
              (b.optionen || []).forEach(function (o, n) {
                var s = el('select');
                [['', '– keine Bedeutung –'], ['post', 'Brief'], ['postdup', 'Brief mit Duplikat'], ['emailsms', 'E-Mail, Passwort per SMS'], ['emailgeb', 'E-Mail, Passwort ist das Geburtsdatum'], ['email', 'E-Mail, Passwort wie in der Kasse eingestellt']].forEach(function (w) {
                  var x = el('option', '', w[1]); x.value = w[0]; x.selected = (b.versand[n] || '') === w[0]; s.appendChild(x);
                });
                s.addEventListener('change', function () { b.versand[n] = s.value; });
                mehr.appendChild(feld('„' + o.text + '“ bedeutet', s));
              });
              mehr.appendChild(el('p', 'muted klein breit', 'Für E-Mail braucht die Kasse die E-Mail-Adresse und – beim Passwort per SMS – die Handynummer: Fragen Sie danach am besten gleich mit zwei Fragen, die nur bei der Antwort „E-Mail“ erscheinen. Soll der Patient seinen Wunsch unterschreiben, setzen Sie dahinter eine Frage „Unterschrift“, die nur bei dieser Antwort erscheint (so ist es im Muster „Aufnahmebogen Privatpatienten“).'));
            }
            // Dokumentenversand und Einwilligung in den Versand per E-Mail: gehen ins Verzeichnis der Basis (Praxis → Verzeichnis).
            [['dokversand', ' Dokumentenversand: Die Antwort legt im Verzeichnis fest, ob der Patient Dokumente per E-Mail bekommt', [['', '– keine Bedeutung –'], ['mail', 'Dokumente per E-Mail'], ['nein', 'Dokumente nur in der Praxis']], ['mail', 'nein']],
             ['einwilligung', ' Einwilligung in den Versand per E-Mail (gilt nur mit Unterschrift im Bogen als schriftlich)', [['', '– keine Bedeutung –'], ['ja', 'Willigt ein'], ['nein', 'Willigt nicht ein']], ['ja', 'nein']]].forEach(function (art) {
              var feldName = art[0];
              var an = el('input'); an.type = 'checkbox'; an.checked = Array.isArray(b[feldName]);
              var lab = el('label', 'fb-check breit'); lab.appendChild(an); lab.appendChild(document.createTextNode(art[1]));
              an.addEventListener('change', function () { if (an.checked) b[feldName] = (b.optionen || []).map(function (o, n) { return art[3][n] || ''; }); else delete b[feldName]; zeichnen(); });
              mehr.appendChild(lab);
              if (!Array.isArray(b[feldName])) return;
              (b.optionen || []).forEach(function (o, n) {
                var s = el('select');
                art[2].forEach(function (w) { var x = el('option', '', w[1]); x.value = w[0]; x.selected = (b[feldName][n] || '') === w[0]; s.appendChild(x); });
                s.addEventListener('change', function () { b[feldName][n] = s.value; });
                mehr.appendChild(feld('„' + o.text + '“ bedeutet', s));
              });
            });
          }
        }
        if (b.typ === 'skala') {
          [['min', 'Von', 'number'], ['max', 'Bis', 'number'], ['links', 'Text bei der kleinsten Zahl'], ['rechts', 'Text bei der größten Zahl']].forEach(function (f) {
            var e = input(b[f[0]], 80, f[2]); if (f[2]) { e.min = 0; e.max = 10; }
            e.addEventListener('change', function () { b[f[0]] = f[2] ? parseInt(e.value, 10) : e.value; if (f[2]) zeichnen(); });
            mehr.appendChild(feld(f[1], e));
          });
        }
        if (b.typ === 'zahl') {
          [['einheit', 'Einheit (z. B. kg)'], ['min', 'Kleinste Zahl', 'number'], ['max', 'Größte Zahl', 'number']].forEach(function (f) {
            var e = input(b[f[0]], 20, f[2]);
            e.addEventListener('change', function () { if (f[2]) { if (e.value === '') delete b[f[0]]; else b[f[0]] = parseFloat(e.value); } else b[f[0]] = e.value; });
            mehr.appendChild(feld(f[1], e));
          });
          // Bedeutung für T2med: Körpergröße (cm) bzw. Gewicht (kg) – später als Messwert übertragbar.
          var t2 = el('select');
          [['', '– nichts Besonderes –'], ['groesse', 'Körpergröße (cm)'], ['gewicht', 'Gewicht (kg)']].forEach(function (o) {
            var x = el('option', '', o[1]); x.value = o[0]; x.selected = (b.t2med || '') === o[0]; t2.appendChild(x);
          });
          t2.addEventListener('change', function () { if (t2.value) b.t2med = t2.value; else delete b.t2med; });
          mehr.appendChild(feld('In T2med als', t2));
        }
        var frueher = bausteine.slice(0, i).filter(bedingbar);
        if (frueher.length) {
          var wenn = el('select');
          var o0 = el('option', '', 'immer zeigen'); o0.value = ''; wenn.appendChild(o0);
          frueher.forEach(function (f) { var o = el('option', '', 'nur wenn: ' + (f.frage || f.id)); o.value = f.id; o.selected = !!(b.wenn && b.wenn.id === f.id); wenn.appendChild(o); });
          wenn.addEventListener('change', function () { b.wenn = wenn.value ? bedingung(frueher.filter(function (f) { return f.id === wenn.value; })[0]) : null; zeichnen(); });
          kWenn.innen.appendChild(feld('Zeigen', wenn));
          if (b.wenn && b.wenn.id) {
            var ziel = frueher.filter(function (f) { return f.id === b.wenn.id; })[0];
            if (ziel && frei(ziel)) {
              if (b.wenn.op !== 'leer') b.wenn = {id: ziel.id, op: 'gefuellt'};
              var art = el('select');
              [['gefuellt', 'nicht leer (ausgefüllt)'], ['leer', 'leer (nicht ausgefüllt)']].forEach(function (w) { var o = el('option', '', w[1]); o.value = w[0]; o.selected = b.wenn.op === w[0]; art.appendChild(o); });
              art.addEventListener('change', function () { b.wenn = {id: ziel.id, op: art.value}; });
              kWenn.innen.appendChild(feld('… die Antwort ist', art));
            } else if (ziel) {
              if (b.wenn.op) b.wenn = bedingung(ziel);
              var wert = el('select');
              werte(ziel).forEach(function (w) { var o = el('option', '', w[1]); o.value = String(w[0]); o.selected = String(b.wenn.wert) === String(w[0]); wert.appendChild(o); });
              wert.addEventListener('change', function () { b.wenn.wert = ziel.typ === 'janein' ? wert.value : parseInt(wert.value, 10); });
              kWenn.innen.appendChild(feld('… die Antwort ist', wert));
            } else {
              b.wenn = null;
            }
          }
        }
        if (frueher.length) mehr.appendChild(kWenn.d);
        mehr.appendChild(kNur.d);
        if (b.typ !== 'info') mehr.appendChild(kAkte.d);
        li.appendChild(mehr);
        liste.appendChild(li);
      });
    }

    var neuTyp = document.querySelector('[data-fb-neu-typ]');
    var fertig = el('option', '', 'Fertig: Rauchen (Ja/Nein, Anzahl, Dauer, Packungsjahre)'); fertig.value = '+rauchen'; neuTyp.appendChild(fertig);
    document.querySelector('[data-fb-neu]').addEventListener('click', function () {   // neuer Baustein hinter dem gewählten
      var stelle = gew >= 0 ? gew + 1 : bausteine.length;
      if (neuTyp.value === '+rauchen') Array.prototype.splice.apply(bausteine, [stelle, 0].concat(rauchen()));
      else bausteine.splice(stelle, 0, neuerBaustein(neuTyp.value));
      gew = stelle;
      zeichnen();
      var frage = liste.querySelector('.fb-bs-frage');
      if (frage) frage.focus();
    });
    document.querySelector('.fb-editor-form').addEventListener('submit', function () {
      document.querySelector('[data-fb-daten-feld]').value = JSON.stringify({bausteine: bausteine});
      // Nach dem Speichern lädt die Seite neu: Stelle merken, damit man dort weiterarbeitet.
      try { sessionStorage.setItem('fb-editor-stelle', JSON.stringify({y: window.pageYOffset, wahl: gew, zeit: Date.now()})); } catch (e) { /* egal */ }
    });
    var stelle = null;
    try {
      stelle = JSON.parse(sessionStorage.getItem('fb-editor-stelle') || 'null');
      sessionStorage.removeItem('fb-editor-stelle');
    } catch (e) { /* egal */ }
    if (stelle && Date.now() - stelle.zeit >= 15000) stelle = null;
    if (stelle && typeof stelle.wahl === 'number' && stelle.wahl >= 0 && stelle.wahl < bausteine.length) gew = stelle.wahl;
    zeichnen();
    if (stelle) window.scrollTo(0, stelle.y);
  }

  function start() {
    var drucken = document.querySelector('[data-fb-drucken]');
    if (drucken) { drucken.addEventListener('click', function () { window.print(); }); setTimeout(function () { window.print(); }, 300); }
    filter();
    importieren();
    editor();
    startcode().then(zeigen);
    zeigen();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
// Symbol und Farbe des Bogens (Entwurf C): Vorschau im Knopf nachziehen, Feld schließt nach der Symbolwahl und beim Klick daneben
(function () {
  function los() {
    var wahl = document.querySelector('[data-fb-symwahl]');
    if (!wahl) return;
    var vorschau = wahl.querySelector('summary .fb-sym');
    wahl.addEventListener('change', function (e) {
      var t = e.target;
      if (!vorschau || !t || t.type !== 'radio') return;
      if (t.name === 'symbol') {
        var neu = t.parentNode.querySelector('svg');
        var alt = vorschau.querySelector('svg');
        if (neu) { if (alt) vorschau.replaceChild(neu.cloneNode(true), alt); else vorschau.appendChild(neu.cloneNode(true)); }
        wahl.open = false;
      } else if (t.name === 'farbe') {
        vorschau.className = vorschau.className.replace(/\s*pf-\d+/g, '') + (t.value !== '0' ? ' pf-' + t.value : '');
      }
    });
    document.addEventListener('click', function (e) { if (wahl.open && !wahl.contains(e.target)) wahl.open = false; });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && wahl.open) { wahl.open = false; wahl.querySelector('summary').focus(); } });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', los); else los();
})();
// Fragebogen schicken (zweiter Entwurf C, Wahl des Nutzers 11.12.2026): links eine Liste mit Haken – Favoriten oben, Gruppen, darunter die
// Kategorien zum Aufklappen (eigene Reihenfolge je Abschnitt per Ziehen oder Alt + Pfeil, gespeichert je Benutzer, Stern = Favorit) –,
// rechts fest der Patient, die gewählten Bögen in ihrer Reihenfolge (ein Link für alle) und die Versandknöpfe.
// Gespeicherte Gruppen gelten für das ganze Team. Ohne Skript bleiben die Zeilen einfache Haken. Alle Texte als textContent.
(function () {
  'use strict';
  function los() {
    var ws = document.querySelector('[data-fb-ws]');
    var form = ws && ws.closest('form');
    var datenEl = document.getElementById('fb-auswahl');
    if (!ws || !form || !datenEl) return;
    var meta = document.querySelector('meta[name="praxisherz-csrf"]');
    var csrf = meta ? meta.getAttribute('content') : '';
    var basis = (location.pathname.match(/^\/[a-z0-9-]+/) || ['/fragebogen'])[0];
    var daten = {};
    try { daten = JSON.parse(datenEl.textContent || '{}'); } catch (e) { daten = {}; }
    var max = daten.max || 6;
    var gruppen = daten.gruppen || [];
    var box = ws.querySelector('[data-fb-kacheln]');
    var korb = ws.querySelector('[data-fb-korb]');
    var anzahl = ws.querySelector('[data-fb-anzahl]');
    var info = ws.querySelector('[data-fb-korb-info]');
    var ablage = ws.querySelector('[data-fb-ablage]');
    var teil = ws.querySelector('[data-fb-korb-teil]');
    var merken = ws.querySelector('[data-fb-gruppe-merken]');
    var gruppenBox = ws.querySelector('[data-fb-gruppen]');
    var suche = ws.querySelector('[data-fb-suche]');
    var abschnitte = Array.prototype.slice.call(ws.querySelectorAll('[data-fb-abschnitt]'));
    var leerSuche = ws.querySelector('[data-fb-leer-suche]');
    var zuletzt = ws.querySelector('[data-fb-zuletzt]');
    var folgeFeld = form.querySelector('[data-fb-reihenfolge]');
    var folge = [];
    ws.classList.add('sortierbar');

    function el(tag, klasse, text) { var e = document.createElement(tag); if (klasse) e.className = klasse; if (text !== undefined) e.textContent = text; return e; }
    function sym(name) { return window.Praxisherz && window.Praxisherz.symbol ? window.Praxisherz.symbol(name) : document.createTextNode(''); }
    function kacheln() { return Array.prototype.slice.call(box.querySelectorAll('.fb-kachel')); }
    function sichtbare() { return kacheln().filter(function (k) { return !k.hidden; }); }
    function kachel(id) { return box.querySelector('.fb-kachel[data-fb-bogen="' + id + '"]'); }
    function haken(id) { var k = kachel(id); return k ? k.querySelector('[data-fb-wahl]') : null; }
    function fehler(x, bei) { if (window.Praxisherz && window.Praxisherz.meldung) window.Praxisherz.meldung(x && x.message ? x.message : String(x), false, bei || ws); }
    function api(d) {
      return fetch(basis + '/auswahl', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf}, body: JSON.stringify(d)})
        .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error(j.error || 'Fehler ' + r.status); return j; }); });
    }

    // ---- Korb: gewählte Bögen in ihrer Reihenfolge -------------------------------------------------------------------------
    function korbZeichnen() {
      while (korb.firstChild) korb.removeChild(korb.firstChild);
      folge.forEach(function (id, i) {
        var k = kachel(id);
        if (!k) return;
        var li = el('li');
        li.draggable = true;
        li.setAttribute('data-id', id);
        var s = k.querySelector('.fb-sym');
        if (s) { var c = s.cloneNode(true); c.className = c.className.replace(/\bgross\b/, 'klein'); li.appendChild(c); }
        li.appendChild(el('span', 't', k.querySelector('b').textContent));
        var griff = el('button', 'griff');
        griff.type = 'button';
        griff.title = 'Ziehen oder Alt + Pfeil: Reihenfolge ändern';
        griff.setAttribute('aria-label', (i + 1) + '. ' + k.querySelector('b').textContent + ' – Reihenfolge ändern mit Alt und Pfeil');
        griff.appendChild(sym('griff'));
        var x = el('button', 'ib');
        x.type = 'button';
        x.title = 'Herausnehmen';
        x.setAttribute('aria-label', k.querySelector('b').textContent + ' herausnehmen');
        x.appendChild(sym('schliessen'));
        x.addEventListener('click', function () { weg(id); });
        li.appendChild(griff);
        li.appendChild(x);
        korb.appendChild(li);
      });
      anzahl.textContent = String(folge.length);
      if (folgeFeld) folgeFeld.value = folge.join(',');
      info.hidden = folge.length < 2;
      info.textContent = folge.length < 2 ? '' : 'Ein Link für alle ' + folge.length + ' Bögen, jeder wird einzeln abgelegt.';
      ablage.textContent = folge.length >= max ? 'Höchstens ' + max + ' Fragebögen auf einmal' : 'Links einen Fragebogen anhaken';
      ablage.hidden = folge.length > 0 && folge.length < max;
      merken.hidden = folge.length < 2;
      lehrPruefen();
      gruppenZeichnen();
    }
    // Nur Anmeldungen zur Lehrpraxis gewählt: Name und Geburtsdatum sind keine Pflicht, die E-Mail-Adresse schon (der Server prüft ebenso).
    function lehrPruefen() {
      var lehr = folge.length > 0 && folge.every(function (id) { var k = kachel(id); return k && k.hasAttribute('data-fb-lehr'); });
      var m = form.elements.email;
      if (m) m.required = lehr;
      var strich = document.querySelector('[data-fb-felder]');
      if (strich) strich.classList.toggle('lehr', lehr);
      form.setAttribute('data-fb-lehr-nur', lehr ? '1' : '');
      var hinweis = form.querySelector('[data-fb-lehr-info]');
      if (hinweis) hinweis.hidden = !lehr;
    }
    function dazu(id, bei) {
      id = String(id);
      if (folge.indexOf(id) >= 0 || !kachel(id)) return true;
      if (folge.length >= max) { var h = haken(id); if (h) h.checked = false; fehler('Höchstens ' + max + ' Fragebögen auf einmal.', bei || teil); return false; }
      folge.push(id);
      var h2 = haken(id);
      if (h2) h2.checked = true;
      korbZeichnen();
      return true;
    }
    function weg(id) {
      id = String(id);
      folge = folge.filter(function (x) { return x !== id; });
      var h = haken(id);
      if (h) h.checked = false;
      korbZeichnen();
    }
    function setzen(ids) {
      folge.slice().forEach(function (id) { var h = haken(id); if (h) h.checked = false; });
      folge = [];
      ids.forEach(function (id) { if (folge.length < max && kachel(id)) { folge.push(String(id)); haken(id).checked = true; } });
      korbZeichnen();
    }
    box.addEventListener('change', function (e) {
      var h = e.target;
      if (!h.matches || !h.matches('[data-fb-wahl]')) return;
      if (h.checked) dazu(h.value, h.closest('.fb-kachel')); else weg(h.value);
    });
    // Nach „Zurück“ im Browser können Haken schon gesetzt sein.
    kacheln().forEach(function (k) { var h = k.querySelector('[data-fb-wahl]'); if (h && h.checked) folge.push(h.value); });
    ws.querySelectorAll('[data-fb-dazu]').forEach(function (b) { b.addEventListener('click', function () { dazu(b.getAttribute('data-fb-dazu'), b); }); });
    form.addEventListener('submit', function (e) {
      if (folgeFeld) folgeFeld.value = folge.join(',');
      var knopf = e.submitter;
      if (knopf && knopf.name === 'weg' && !folge.length) { e.preventDefault(); fehler('Bitte zuerst links einen Fragebogen anhaken.', teil); return; }
      // Der Patient kommt aus der Karte oben; ohne ihn (außer bei der Anmeldung zur Lehrpraxis) wird nichts geschickt.
      var pk = document.getElementById('fb-patient'), el = form.elements;
      if (knopf && knopf.name === 'weg' && form.getAttribute('data-fb-lehr-nur') !== '1') {
        if (!el.name || el.name.value === '') {
          e.preventDefault(); fehler('Bitte oben einen Patienten wählen.', pk || teil);
          var sf = pk && pk.querySelector('input[type="search"]'); if (sf) sf.focus();
        } else if (el.geburtsdatum && el.geburtsdatum.value === '') { e.preventDefault(); fehler('Bitte das Geburtsdatum eintragen.', pk || teil); el.geburtsdatum.focus(); }
      }
    });

    // ---- Abschnitte (Favoriten, Kategorien) und Suche --------------------------------------------------------------------------
    function abschnitt(name) { return abschnitte.filter(function (a) { return a.getAttribute('data-fb-abschnitt') === name; })[0] || null; }
    function zaehlen() {
      abschnitte.forEach(function (a) { var z = a.querySelector('[data-fb-zahl]'); if (z) z.textContent = String(a.querySelectorAll('.fb-kachel').length); });
    }
    function filtern() {
      var q = suche ? suche.value.trim().toLowerCase() : '';
      var n = 0;
      kacheln().forEach(function (k) {
        var ok = !q || q.split(/\s+/).every(function (w) { return (k.getAttribute('data-suche') || '').indexOf(w) >= 0; });
        k.hidden = !ok;
        if (ok) n++;
      });
      // Beim Suchen klappen alle Abschnitte auf; danach gilt wieder der Stand von vorher.
      abschnitte.forEach(function (a) {
        if (q) { if (!a.hasAttribute('data-vor')) a.setAttribute('data-vor', a.open ? '1' : '0'); a.open = true; }
        else if (a.hasAttribute('data-vor')) { a.open = a.getAttribute('data-vor') === '1'; a.removeAttribute('data-vor'); }
      });
      leerSuche.hidden = !(q && n === 0);
      if (zuletzt) zuletzt.hidden = !!q;
    }
    if (suche) {
      suche.addEventListener('input', filtern);
      suche.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    }

    // ---- Stern = Favorit (je Benutzer) ---------------------------------------------------------------------------------------
    function favorit(k, an) {
      var stern = k.querySelector('[data-fb-stern]');
      var vorher = k.getAttribute('data-fav') === '1';
      function stellen(x) {
        k.setAttribute('data-fav', x ? '1' : '0');
        stern.setAttribute('aria-pressed', x ? 'true' : 'false');
        while (stern.firstChild) stern.removeChild(stern.firstChild);
        stern.appendChild(sym(x ? 'stern-voll' : 'stern'));
        // Favoriten stehen oben, alle anderen in ihrer Kategorie.
        var ziel = abschnitt(x ? 'fav' : 'k:' + k.getAttribute('data-kat'));
        var liste = ziel && ziel.querySelector('[data-fb-liste]');
        if (liste && k.parentNode !== liste) liste.appendChild(k);
        zaehlen();
      }
      stellen(an);
      api({aktion: 'favorit', id: +k.getAttribute('data-fb-bogen'), an: an}).then(function () { ordnenSpeichern(); })
        .catch(function (x) { stellen(vorher); fehler(x, k); });
    }
    box.addEventListener('click', function (e) {
      var stern = e.target.closest && e.target.closest('[data-fb-stern]');
      if (stern) favorit(stern.closest('.fb-kachel'), stern.getAttribute('aria-pressed') !== 'true');
    });

    // ---- Eigene Reihenfolge der Zeilen (Ziehen, Alt + Pfeil), Ziehen in die Favoriten und nach rechts zu den gewählten Bögen --------
    function ordnenSpeichern() {
      api({aktion: 'ordnen', ids: kacheln().map(function (k) { return +k.getAttribute('data-fb-bogen'); })}).catch(function (x) { fehler(x, box); });
    }
    var gezogen = null;
    function markenWeg() { ws.querySelectorAll('.ziel-vor, .ziel-nach, .ziel, .ziel-oben, .ziel-unten').forEach(function (x) { x.classList.remove('ziel-vor', 'ziel-nach', 'ziel', 'ziel-oben', 'ziel-unten'); }); }
    kacheln().forEach(function (k) { k.draggable = true; });
    box.addEventListener('dragstart', function (e) {
      var k = e.target.closest && e.target.closest('.fb-kachel');
      if (!k) return;
      gezogen = {art: 'kachel', el: k};
      k.classList.add('zieht');
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', k.querySelector('b').textContent);
    });
    function nachHinten(e, k) { var r = k.getBoundingClientRect(); return e.clientY > r.top + r.height / 2; }
    box.addEventListener('dragover', function (e) {
      if (!gezogen || gezogen.art !== 'kachel') return;
      var k = e.target.closest && e.target.closest('.fb-kachel');
      e.preventDefault();
      markenWeg();
      if (k && k !== gezogen.el) k.classList.add(nachHinten(e, k) ? 'ziel-nach' : 'ziel-vor');
    });
    box.addEventListener('drop', function (e) {
      if (!gezogen || gezogen.art !== 'kachel') return;
      var k = e.target.closest && e.target.closest('.fb-kachel');
      e.preventDefault();
      markenWeg();
      var a = e.target.closest && e.target.closest('[data-fb-abschnitt]');
      var fav = a && a.getAttribute('data-fb-abschnitt') === 'fav';
      if (a && !a.contains(gezogen.el)) {
        // In einen anderen Abschnitt: auf „Favoriten“ = Stern an, aus den Favoriten in die Liste = Stern aus; sonst bleibt die Zeile, wo sie ist.
        if (fav) favorit(gezogen.el, true); else if (gezogen.el.getAttribute('data-fav') === '1') favorit(gezogen.el, false);
        return;
      }
      if (!k || k === gezogen.el) return;
      k.parentNode.insertBefore(gezogen.el, nachHinten(e, k) ? k.nextSibling : k);
      ordnenSpeichern();
    });
    ws.addEventListener('dragend', function () { if (gezogen) gezogen.el.classList.remove('zieht'); gezogen = null; markenWeg(); });
    var korbZiel = ws.querySelector('.fb-korb');
    korbZiel.addEventListener('dragover', function (e) { if (!gezogen || gezogen.art !== 'kachel') return; e.preventDefault(); ablage.classList.add('ziel'); });
    korbZiel.addEventListener('dragleave', function (e) { if (!korbZiel.contains(e.relatedTarget)) ablage.classList.remove('ziel'); });
    korbZiel.addEventListener('drop', function (e) {
      if (!gezogen || gezogen.art !== 'kachel') return;
      e.preventDefault();
      ablage.classList.remove('ziel');
      dazu(gezogen.el.getAttribute('data-fb-bogen'), ablage);
    });
    box.addEventListener('keydown', function (e) {
      if (!e.altKey || ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].indexOf(e.key) < 0) return;
      var k = e.target.closest && e.target.closest('.fb-kachel');
      if (!k) return;
      e.preventDefault();
      var liste = sichtbare().filter(function (x) { return x.parentNode === k.parentNode; });
      var i = liste.indexOf(k);
      var vor = e.key === 'ArrowLeft' || e.key === 'ArrowUp';
      var ziel = liste[vor ? i - 1 : i + 1];
      if (!ziel) return;
      k.parentNode.insertBefore(k, vor ? ziel : ziel.nextSibling);
      e.target.focus();
      ordnenSpeichern();
    });

    // ---- Reihenfolge im Korb (Ziehen, Alt + Pfeil) --------------------------------------------------------------------------------
    korb.addEventListener('dragstart', function (e) {
      var li = e.target.closest && e.target.closest('li');
      if (!li) return;
      gezogen = {art: 'korb', el: li};
      li.classList.add('zieht');
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', li.textContent);
    });
    function unten(e, li) { var r = li.getBoundingClientRect(); return e.clientY > r.top + r.height / 2; }
    korb.addEventListener('dragover', function (e) {
      if (!gezogen || gezogen.art !== 'korb') return;
      var li = e.target.closest && e.target.closest('li');
      e.preventDefault();
      markenWeg();
      if (li && li !== gezogen.el) li.classList.add(unten(e, li) ? 'ziel-unten' : 'ziel-oben');
    });
    korb.addEventListener('drop', function (e) {
      if (!gezogen || gezogen.art !== 'korb') return;
      var li = e.target.closest && e.target.closest('li');
      e.preventDefault();
      markenWeg();
      if (!li || li === gezogen.el) return;
      var von = gezogen.el.getAttribute('data-id');
      folge = folge.filter(function (x) { return x !== von; });
      var i = folge.indexOf(li.getAttribute('data-id'));
      folge.splice(unten(e, li) ? i + 1 : i, 0, von);
      korbZeichnen();
    });
    korb.addEventListener('keydown', function (e) {
      if (!e.altKey || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
      var li = e.target.closest && e.target.closest('li');
      if (!li) return;
      e.preventDefault();
      var id = li.getAttribute('data-id');
      var i = folge.indexOf(id);
      var j = e.key === 'ArrowUp' ? i - 1 : i + 1;
      if (j < 0 || j >= folge.length) return;
      folge.splice(i, 1);
      folge.splice(j, 0, id);
      korbZeichnen();
      var neu = korb.querySelector('li[data-id="' + id + '"] .griff');
      if (neu) neu.focus();
    });

    // ---- Gespeicherte Gruppen (für das ganze Team) -------------------------------------------------------------------------------
    function gruppenZeichnen() {
      while (gruppenBox.firstChild) gruppenBox.removeChild(gruppenBox.firstChild);
      var da = 0;
      gruppen.forEach(function (g) {
        var ids = g.boegen.map(String).filter(function (id) { return kachel(id); });
        if (!ids.length) return;
        da++;
        var wrap = el('div', 'fb-gruppe' + (ids.join(',') === folge.join(',') ? ' an' : ''));
        var wahl = el('button', 'fb-gruppe-wahl');
        wahl.type = 'button';
        wahl.title = 'Diese Bögen wählen';
        wahl.appendChild(sym('ordner'));
        var t = el('span');
        t.appendChild(el('b', '', g.name));
        t.appendChild(el('small', '', ids.map(function (id) { return kachel(id).querySelector('b').textContent; }).join(' · ')));
        wahl.appendChild(t);
        wahl.addEventListener('click', function () { setzen(ids); });
        var x = el('button', 'fb-gruppe-weg');
        x.type = 'button';
        x.title = 'Gruppe löschen';
        x.setAttribute('aria-label', 'Gruppe ' + g.name + ' löschen');
        x.setAttribute('data-loeschen', 'Gruppe „' + g.name + '“ löschen?');
        x.appendChild(sym('schliessen'));
        x.addEventListener('click', function () {
          api({aktion: 'gruppe-loeschen', id: g.id}).then(function (j) { gruppen = j.gruppen || []; gruppenZeichnen(); }).catch(function (y) { fehler(y, gruppenBox); });
        });
        wrap.appendChild(wahl);
        wrap.appendChild(x);
        gruppenBox.appendChild(wrap);
      });
      gruppenBox.hidden = da === 0;
    }
    var nameFeld = merken.querySelector('[data-fb-gruppe-name]');
    nameFeld.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); merken.querySelector('[data-fb-gruppe-speichern]').click(); } });
    merken.querySelector('[data-fb-gruppe-speichern]').addEventListener('click', function (e) {
      var knopf = e.currentTarget;
      api({aktion: 'gruppe-speichern', name: nameFeld.value, boegen: folge.map(Number)}).then(function (j) {
        gruppen = j.gruppen || [];
        gruppenZeichnen();
        merken.open = false;
        if (window.Praxisherz && window.Praxisherz.meldung) window.Praxisherz.meldung('Gruppe „' + nameFeld.value.trim() + '“ gespeichert.', true, knopf);
        nameFeld.value = '';
      }).catch(function (y) { fehler(y, knopf); });
    });

    zaehlen();
    filtern();
    korbZeichnen();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', los); else los();
})();
