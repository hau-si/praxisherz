/*
 * Modul Fragebogen – Geri-Assessment auf einer Seite (Seite Scores, vom Nutzer freigegebener Entwurf). Aufgerufen von scores.js; gerechnet und geprüft wird
 * auf dem Server (src/Geri.php: geri-rechnen, geri-speichern, geri-ablegen, geri-zurueck, geri-vorlage). PC: links Alltag in den Spalten geht | mit Hilfe |
 * geht nicht, rechts Mobilität, Gedächtnis, Vergleich und Ziffer. Bis 760 px dieselben Zeilen als Liste: Antippen klappt die Antworten an der Stelle auf.
 * Alles vom letzten Mal ist vorbelegt; der eine Knopf heißt „Heute geprüft, alles unverändert“, nach einer Änderung „Speichern und in die Akte“. Gespeichert
 * wird sofort, in die Akte geht es, wenn „Rückgängig“ vorbei ist (oder beim Verlassen der Seite). a.neu = heute wirklich eingegebene Messungen.
 */
(function () {
  'use strict';
  /** h: {D, el, knopf, ib, tag, tagDe, api, patientRef, stand(), uebernehmen(j), laden(), auf(), meldung, zu(), rueck, basis, csrf} */
  window.PraxisherzGeri = function (ziel, h) {
    var D = h.D, el = h.el, knopf = h.knopf;
    var wartet = 0, a, vor, stand, wer = null, auf, nm, uhr = null, rechnung = null, lauf = 0, warten = null, speichert = false, pfeil = false;
    var teil = {}, davor = {}, hilfe = null;      // hilfe = offene Anleitung {knopf, box}
    var SPEICHER = 'sc-geri';
    var FARBE = ['geht', 'mithilfe', 'nicht'];

    function zahl(z) { return String(Math.round(z * 10) / 10).replace('.', ','); }
    /** Wert einer Messung zum Vergleichen; Gehzeit und Uhrentest genau oder nur als Stufe (tug_stufe, uhr_stufe = ihr Anfang). */
    function wert(o, n) { return o[n] === undefined && o[n + '_stufe'] !== undefined ? 'ab ' + o[n + '_stufe'] : o[n]; }
    function da(n) { return wert(a, n) !== undefined || a[n + '_grund'] !== undefined; }
    /** Eine Messung ganz leeren (Wert, Stufe, Grund) */
    function leeren(n) { delete a[n]; delete a[n + '_grund']; delete a[n + '_stufe']; delete nm[n]; }
    function alt() { return stand.zuletzt ? stand.zuletzt.antworten : {alltag: {}}; }
    function alltagOffen() { return D.alltag.filter(function (f) { return a.alltag[f.id] === undefined; }); }
    /** Was noch fehlt, mit den Namen der Seite. */
    function offenes() {
      var n = alltagOffen().length;
      return (n ? ['Alltag' + (n < D.alltag.length ? ' (' + n + ')' : '')] : []).concat([['tug', 'Gehzeit'], ['stuerze', 'Stürze'], ['uhr', 'Uhrentest']].filter(function (x) { return !da(x[0]); }).map(function (x) { return x[1] + (nm[x[0]] ? ' (Grund)' : ''); }));
    }
    function kopie(x) { return JSON.parse(JSON.stringify(x)); }
    function istNeu(n) { return (a.neu || []).indexOf(n) >= 0; }
    function neuSetzen(n) { if (!istNeu(n)) a.neu = (a.neu || []).concat(n); }
    /** Assessment, von dem die Seite ausgeht: das von heute, sonst das letzte. */
    function basis() { return stand.heute || stand.zuletzt; }
    function anders(n) { return istNeu(n) !== ((vor.neu || []).indexOf(n) >= 0) || wert(a, n) !== wert(vor, n) || a[n + '_grund'] !== vor[n + '_grund']; }
    /** Was sich gegenüber dem Anfang geändert hat (Namen für die Zeile am Hauptknopf); Haken für die Ziffer zählen nicht. */
    function geaenderte() {
      var o = D.alltag.filter(function (f) { return a.alltag[f.id] !== vor.alltag[f.id]; }).map(function (f) { return f.titel; });
      [['tug', 'Gehzeit'], ['stuerze', 'Stürze'], ['uhr', 'Uhrentest']].forEach(function (x) { if (anders(x[0])) o.push(x[1]); });
      return o;
    }
    /** Eine Messung wie beim letzten Mal; Stürze: „keine neuen seit …“, nie die alte Zahl. */
    function wieZuletzt(n) {
      var v = alt(), o = {};
      if (v[n + '_grund'] !== undefined) o[n + '_grund'] = v[n + '_grund']; else if (n === 'stuerze') o[n] = 0; else if (v[n] === undefined) o[n + '_stufe'] = v[n + '_stufe']; else o[n] = v[n];
      return o;
    }
    function tag0() { return stand.zuletzt ? h.tagDe(stand.zuletzt.zeit) : ''; }
    /** Tag der letzten echten Messung */
    function vomTag(n) { return stand.zuletzt ? h.tagDe(stand.zuletzt.von[n] || stand.zuletzt.zeit) : ''; }
    /** Erstes Mal und noch nichts angetippt: „normal“ ist nur die Vorauswahl. */
    function nurVor(n) { return !basis() && !istNeu(n) && !anders(n) && da(n); }
    function vorausgewaehlt() { return !basis() && D.alltag.every(function (f) { return a.alltag[f.id] === vor.alltag[f.id]; }); }
    function punkte(w) { var s = 0; for (var i = 0; i < D.alltag.length; i++) { var f = D.alltag[i]; if (w[f.id] === undefined) return null; s += f.optionen[w[f.id]].punkte; } return s; }
    /** Stufe der Gehzeit bzw. des Uhrentests, aus dem genauen Wert oder gewählt; undefined = offen. */
    function stufe(n, w) { var s = w[n] === undefined ? w[n + '_stufe'] : Math.floor(w[n]); return s === undefined ? undefined : D[n].filter(function (x) { return s >= x.ab; }).pop(); }
    function messText(n, w) {
      if (!w || (wert(w, n) === undefined && w[n + '_grund'] === undefined)) return '';
      if (w[n + '_grund'] !== undefined) return n === 'stuerze' ? 'unklar' : 'nicht möglich';
      if (n === 'stuerze') return D.stuerze[w.stuerze];
      return w[n] === undefined ? stufe(n, w).bereich : (n === 'tug' ? zahl(w.tug) + ' s' : String(w[n]));
    }

    // Entwurf je Tab: Ein Tipp daneben oder ein Neuladen beim Hausbesuch kostet nichts. Weg mit dem Speichern und mit dem nächsten Patienten.
    function merken() { try { sessionStorage.setItem(SPEICHER, JSON.stringify({wer: wer, tag: h.stand().heute, basis: basisId(), a: a})); } catch (e) { /* egal */ } }
    function basisId() { return basis() ? basis().id : 0; }
    function vergessen() { try { sessionStorage.removeItem(SPEICHER); } catch (e) { /* egal */ } }
    function gemerkt() { try { var g = JSON.parse(sessionStorage.getItem(SPEICHER) || 'null'); return g && g.wer === wer && g.tag === h.stand().heute && g.basis === basisId() && g.a && g.a.alltag ? g.a : null; } catch (e) { return null; } }

    function stoppen() { if (uhr) { clearInterval(uhr.takt); uhr = null; } }
    function anfang() {
      stand = h.stand().geri;
      stoppen();
      vor = kopie(stand.vor);
      var g = gemerkt();
      if (g) a = g; else { vergessen(); a = kopie(vor); }
      auf = {}; davor = {}; rechnung = null; gruende();
    }
    /** „geht nicht“ ist gewählt, wo ein Grund steht. */
    function gruende() { nm = {}; ['tug', 'uhr'].forEach(function (n) { if (a[n + '_grund'] !== undefined) nm[n] = true; }); }

    // ---- Aufbau
    /** Datum in Teilen: am Handy ohne Jahr. */
    function datum(text) { var s = el('span', '', text.slice(0, 6)); s.appendChild(el('span', 'ge-pc', text.slice(6))); return s; }
    function block(id, titel) {
      var b = el('section', 'card ge-block ge-b-' + id), kopf = el('div', 'ge-kopf'), marke = el('span', 'tag ge-marke');
      b.dataset.ge = id;
      kopf.appendChild(el('h2', '', titel)); kopf.appendChild(marke); b.appendChild(kopf);
      teil[id] = {box: b, kopf: kopf, marke: marke};
      return b;
    }
    /** Eine Antwort zum Anklicken: genau eine je Gruppe (role radio, Pfeiltasten wechseln). */
    function antwort(text, titel, klasse, klick) {
      var b = el('button', 'ge-opt' + (klasse ? ' ' + klasse : ''), text);
      b.type = 'button'; b.setAttribute('role', 'radio');
      if (titel) { b.title = titel; b.setAttribute('aria-label', titel); }
      b.addEventListener('click', klick);
      return b;
    }
    function gruppe(e, name) {
      e.setAttribute('role', 'radiogroup'); e.setAttribute('aria-labelledby', name.firstChild.id);
      e.addEventListener('keydown', function (x) {
        var schritt = {ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1}[x.key], l = Array.prototype.slice.call(e.querySelectorAll('[role=radio]')), i = l.indexOf(document.activeElement);
        if (!schritt || i < 0) return;
        x.preventDefault();
        var b = l[(i + schritt + l.length) % l.length]; b.focus(); pfeil = true; b.click(); pfeil = false;
      });
    }
    function gewaehlt(liste, wert, neu) {
      liste.forEach(function (b, n) {
        b.classList.toggle('an', wert === n); b.classList.toggle('neu', wert === n && neu);
        b.setAttribute('aria-checked', wert === n ? 'true' : 'false');
        b.tabIndex = wert === n || (wert === undefined && !n) ? 0 : -1;
      });
    }
    function name(id, text) { var n = el('span', 'ge-name'), t = el('span', '', text); t.id = 'ge-n-' + id; n.appendChild(t); return n; }

    // Anleitung hinter dem „?“: ein eigenes Feld mit Tabelle. Am PC steht es neben der Karte, zu der es gehört, am Handy in der Liste an dieser Stelle.
    function hilfeZu(fokus) {
      if (!hilfe) return;
      hilfe.box.remove(); hilfe.knopf.setAttribute('aria-expanded', 'false');
      if (fokus) hilfe.knopf.focus();
      hilfe = null;
    }
    document.addEventListener('click', function (e) { if (hilfe && !hilfe.box.contains(e.target) && !hilfe.knopf.contains(e.target)) hilfeZu(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && hilfe) { e.preventDefault(); hilfeZu(true); } });
    /** nach: Element, hinter dem die Anleitung im Aufbau steht (Vorleser und Handy). */
    function hilfeKnopf(art, nach) {
      var d = D.hilfe[art], b = el('button', 'hilfe-knopf ge-fragen');
      b.type = 'button'; b.title = 'Anleitung: ' + d.titel; b.setAttribute('aria-label', b.title); b.setAttribute('aria-expanded', 'false'); b.setAttribute('aria-controls', 'ge-hilfe-' + art);
      b.appendChild(symbol('hilfe'));
      b.addEventListener('click', function () {
        var schon = hilfe && hilfe.knopf === b;
        hilfeZu(schon);
        if (schon) return;
        hilfe = {knopf: b, box: hilfeBox(art, d)};
        nach.after(hilfe.box);
        if (getComputedStyle(hilfe.box).position === 'absolute') hilfe.box.style.maxHeight = Math.max(280, window.innerHeight - hilfe.box.getBoundingClientRect().top - 6) + 'px';
        b.setAttribute('aria-expanded', 'true');
        hilfe.box.focus({preventScroll: true});
      });
      return b;
    }
    function hilfeBox(art, d) {
      var b = el('section', 'ge-hilfe ge-h-' + art), kopf = el('div', 'ge-kopf'), t = el('h3', '', d.titel), zu = h.ib('schliessen', 'Anleitung schließen');
      b.id = 'ge-hilfe-' + art; b.tabIndex = -1; t.id = b.id + '-titel'; b.setAttribute('role', 'dialog'); b.setAttribute('aria-labelledby', t.id);
      zu.addEventListener('click', function () { hilfeZu(true); });
      kopf.appendChild(t); kopf.appendChild(zu); b.appendChild(kopf);
      var absatz = function (x) { b.appendChild(el('h4', '', x)); };
      if (d.satz) b.appendChild(el('p', 'ge-sagen', d.satz));
      if (d.vorbereiten) { absatz('Vorbereiten'); var ul = el('ul'); d.vorbereiten.forEach(function (x) { ul.appendChild(el('li', '', x)); }); b.appendChild(ul); }
      if (d.sagen) { absatz('Sagen Sie'); b.appendChild(el('p', 'ge-sagen', '„' + d.sagen + '“')); }
      if (d.messen) { absatz('Messen'); b.appendChild(el('p', '', d.messen)); }
      if (d.bild) { var z = el('div', 'ge-muster'); z.appendChild(musteruhr()); z.appendChild(el('p', 'muted klein', d.bild)); b.appendChild(z); }
      var stufen = function (titel, liste) {
        if (!liste) return;
        var t = el('table'); absatz(titel); b.appendChild(t);
        liste.forEach(function (x) { var r = el('tr'), k = el('th', '', x[0]); k.scope = 'row'; r.appendChild(k); r.appendChild(el('td', '', x[1])); t.appendChild(r); });
      };
      stufen('Bewerten', d.bewerten);
      var tab = el('table');
      (d.antworten || []).forEach(function (f) {
        var r = el('tr'), k = el('th', '', f.titel), w = el('td'); k.scope = 'row';
        f.optionen.forEach(function (o) { var s = el('span', 'ge-punktzeile'); s.appendChild(el('span', '', o.text)); s.appendChild(el('b', '', String(o.punkte))); w.appendChild(s); });
        r.appendChild(k); r.appendChild(w); tab.appendChild(r);
      });
      if (d.antworten) b.appendChild(tab);
      stufen('Summe', d.summe);
      if (d.hinweis) b.appendChild(el('p', 'muted klein', d.hinweis));
      if (art === 'uhr') { var dr = knopf('Vorlage drucken', 'primary', 'drucken'); if (D.drucker_am) dr.title = 'Druckt' + D.drucker_am; dr.addEventListener('click', function () { vorlage(dr); }); b.appendChild(dr); }
      b.appendChild(el('p', 'muted klein', 'Quelle: ' + d.quelle));
      return b;
    }
    /** Fertige Uhr als Bild in der Anleitung: Ziffernblatt, Zeiger auf 10 nach 11. */
    function musteruhr() {
      var ns = 'http://www.w3.org/2000/svg', s = document.createElementNS(ns, 'svg');
      var neu = function (art, w, text) { var e = document.createElementNS(ns, art); Object.keys(w).forEach(function (k) { e.setAttribute(k, w[k]); }); if (text) e.textContent = text; s.appendChild(e); };
      var lage = function (grad, r) { var w = (grad - 90) * Math.PI / 180; return [(50 + r * Math.cos(w)).toFixed(1), (50 + r * Math.sin(w)).toFixed(1)]; };
      s.setAttribute('viewBox', '0 0 100 100'); s.setAttribute('role', 'img'); s.setAttribute('aria-label', 'Uhr mit allen Zahlen, Zeiger auf 10 nach 11');
      neu('circle', {cx: 50, cy: 50, r: 48});
      for (var n = 1; n < 13; n++) { var p = lage(n * 30, 39); neu('text', {x: p[0], y: p[1]}, String(n)); }
      [[335, 21, 4], [60, 32, 2.5]].forEach(function (z) { var p = lage(z[0], z[1]); neu('line', {x1: 50, y1: 50, x2: p[0], y2: p[1], 'stroke-width': z[2]}); });
      return s;
    }
    /** Leeres Blatt für den Uhrentest: gleich auf den Praxisdrucker, ohne zugeordneten Drucker als PDF im neuen Tab (per Formular, damit nichts vom Patienten in der Adresse steht). */
    function vorlage(b) {
      var p = h.stand().patient, d = {patient: h.patientRef(), fuer: {name: p.name, geburtsdatum: p.geburtsdatum}}, bei = teil.uhr.box;
      if (!D.drucker) {
        var f = el('form'); f.method = 'post'; f.action = h.basis + '/scores/uhrentest.pdf'; f.target = '_blank'; f.hidden = true;
        [['praxisherz-csrf', h.csrf], ['auftrag', JSON.stringify(d)]].forEach(function (x) { var i = el('input'); i.type = 'hidden'; i.name = x[0]; i.value = x[1]; f.appendChild(i); });
        document.body.appendChild(f); f.submit(); f.remove();
        return;
      }
      b.disabled = true;
      h.api('geri-vorlage', d).then(function () { h.meldung('Vorlage für den Uhrentest wird' + (D.drucker_am || '') + ' gedruckt.', true, bei); }, function (e) {
        D.drucker = false;      // der nächste Klick öffnet das PDF, damit es ohne Drucker weitergeht
        h.meldung(e.message + ' Noch ein Klick öffnet die Vorlage als PDF.', false, bei);
      }).then(function () { b.disabled = false; });
    }

    /** „geht nicht“ mit Grund: Vorschläge zum Antippen oder eigener Text, eine Zeile tiefer. */
    function gehtNicht(b, n) {
      b.setAttribute('aria-pressed', 'false');
      b.addEventListener('click', function () {
        var warNeu = istNeu(n);
        neuSetzen(n);
        // Noch ein Klick (verdrückt): Der Wert von eben ist wieder da
        if (nm[n]) {
          delete nm[n]; delete a[n + '_grund'];
          var d = davor[n]; delete davor[n];
          if (d) { Object.assign(a, d.wert); if (!d.neu) a.neu = a.neu.filter(function (k) { return k !== n; }); }
        } else {
          if (wert(a, n) !== undefined) { var alter = {}; alter[a[n] === undefined ? n + '_stufe' : n] = a[n] === undefined ? a[n + '_stufe'] : a[n]; davor[n] = {wert: alter, neu: warNeu}; }
          leeren(n); nm[n] = true; if (n === 'tug') stoppen();
        }
        geaendert();
        if (nm[n]) teil.grund[n].querySelector('button').focus();
      });
      var g = el('div', 'ge-grund'), chips = el('div', 'vg-chips'), i = el('input'); g.dataset.geGrund = n;
      chips.setAttribute('role', 'group'); chips.setAttribute('aria-label', 'Grund, warum nicht möglich');
      D.gruende[n].forEach(function (t) {
        var c = el('button', 'vg-chip', t); c.type = 'button';
        c.addEventListener('click', function () { neuSetzen(n); a[n + '_grund'] = t; geaendert(); });
        chips.appendChild(c);
      });
      i.type = 'text'; i.maxLength = 80; i.placeholder = 'anderer Grund'; i.setAttribute('aria-label', 'Anderer Grund');
      i.addEventListener('input', function () { neuSetzen(n); var t = i.value.trim(); if (t) a[n + '_grund'] = t; else delete a[n + '_grund']; geaendert(); });
      chips.appendChild(i); g.appendChild(chips);
      teil.nm[n] = b; teil.grund[n] = g;
      return g;
    }
    /** Stufen mit Text zum Antippen (Gehzeit, Uhrentest); die gewählte leuchtet grün, gelb oder rot. */
    function stufen(nam, n) {
      var w = el('div', 'ge-stufen ge-von-' + n); gruppe(w, nam);
      teil.opt[n] = D[n].map(function (x) {
        var o = antwort('', x.bereich + ': ' + x.text, FARBE[x.farbe], function () { if (n === 'tug') stoppen(); leeren(n); neuSetzen(n); a[n + '_stufe'] = x.ab; geaendert(); });
        o.appendChild(el('b', '', x.bereich)); o.appendChild(el('span', 'ge-pc', x.kurz)); o.appendChild(el('span', 'ge-handy', x.text));
        w.appendChild(o);
        return o;
      });
      return w;
    }
    /** Früherer Wert daneben; nach einer Änderung holt ein Klick darauf ihn zurück. */
    function vorher(n) {
      var b = el('button', 'ge-alt'); b.type = 'button';
      b.addEventListener('click', function () {
        if (n === 'tug') stoppen();
        leeren(n); Object.assign(a, wieZuletzt(n));
        a.neu = (a.neu || []).filter(function (k) { return k !== n; });
        if (a[n + '_grund'] !== undefined) nm[n] = true;
        geaendert();
      });
      teil.alt[n] = b;
      return b;
    }
    function stoppuhr() {
      leeren('tug'); neuSetzen('tug');
      if (uhr) {
        var s = (Date.now() - uhr.von) / 1000;
        stoppen();
        a.tug = Math.max(0.1, Math.min(600, Math.round(s * 10) / 10));
        geaendert();
        return;
      }
      uhr = {von: Date.now()};
      uhr.takt = setInterval(uhrText, 100);
      geaendert();
    }
    function uhrText() { teil.stopp.lastChild.nodeValue = uhr ? 'Stopp ' + zahl(Math.floor((Date.now() - uhr.von) / 100) / 10) + ' s' : 'Stoppuhr'; }

    function bauen() {
      hilfeZu(false);
      leer(ziel);
      teil = {zeile: {}, opt: {}, nm: {}, grund: {}, alt: {}};
      if (!h.stand().patient.merkbar) { ziel.appendChild(el('p', 'leerstand', 'Bitte zuerst oben den Patienten wählen (Name und Geburtsdatum).')); return; }

      // Das letzte Mal sollte in die Akte, kam dort aber nicht an: Der Knopf dafür steht in der Mappe, die sonst verdeckt ist
      if (stand.zuletzt && stand.zuletzt.liegt) {
        var l = el('p', 'ge-liegt', 'Das Assessment vom ' + tag0() + ' ist noch nicht in der Akte. '), lb = knopf('Ansehen', 'secondary');
        lb.addEventListener('click', function () { h.zu(); document.getElementById('sc-mappe').scrollIntoView({block: 'center'}); });
        l.appendChild(lb); ziel.appendChild(l);
      }

      // Der eine Knopf: am PC oben, am Handy fest unten
      var akte = h.stand().patient.ablegbar, hb = el('div', 'ge-haupt');
      teil.haupt = knopf('', 'primary', 'haken');
      teil.haupt.setAttribute('data-tasten-speichern', '');       // Strg+S = der eine Knopf, nie „Nur speichern“
      teil.haupt.addEventListener('click', function () { speichern(akte); });
      teil.hauptText = el('p'); teil.hauptText.setAttribute('aria-live', 'polite');
      // Woher die Auswahl kommt: am PC in der Leiste, am Handy (Leiste unten) oben für sich
      var anlass = function (k) { return h.tag(stand.heute ? 'Heute schon gespeichert' : (stand.zuletzt ? 'Vorbelegt vom ' + tag0() : 'Erstes Assessment'), (stand.heute || stand.zuletzt ? 'opt' : 'ok') + ' ge-anlass ' + k); };
      hb.appendChild(teil.haupt); hb.appendChild(teil.hauptText); hb.appendChild(anlass('ge-pc')); ziel.appendChild(anlass('ge-handy')); ziel.appendChild(hb);

      var raster = el('div', 'ge-raster'), rechts = el('div', 'ge-rechts');
      raster.appendChild(alltagBauen()); raster.appendChild(rechts); ziel.appendChild(raster);

      // Mobilität: Gehzeit und Stürze
      var b = block('mobil', 'Mobilität'), z = el('div', 'ge-messen'), nam = name('tug', 'Gehzeit');
      z.dataset.geFeld = 'tug';
      nam.appendChild(hilfeKnopf('tug', z));
      teil.stopp = knopf('Stoppuhr', 'primary ge-stopp', 'abspielen');
      teil.stopp.addEventListener('click', stoppuhr);
      var feld = el('label', 'ge-sek'), i = el('input');
      i.type = 'text'; i.inputMode = 'decimal'; i.autocomplete = 'off'; i.maxLength = 5; i.setAttribute('aria-label', 'Gehzeit in Sekunden');
      i.addEventListener('input', function () {
        var x = i.value.trim().replace(',', '.'), s = /^\d{1,3}(\.\d)?$/.test(x) ? parseFloat(x) : 0;
        stoppen(); leeren('tug'); neuSetzen('tug');
        if (s > 0 && s <= 600) a.tug = s;
        i.classList.toggle('falsch', x !== '' && a.tug === undefined);
        geaendert();
      });
      feld.appendChild(i); feld.appendChild(el('span', '', 's')); teil.sek = i;
      var gn = knopf('geht nicht', 'ge-opt ge-nm');
      // Stufe antippen genügt; wer Sekunden misst, sieht hier gleich die Einordnung
      var sw = stufen(nam, 'tug');
      [nam, teil.stopp, feld, vorher('tug'), gn, sw].forEach(function (x) { z.appendChild(x); });
      b.appendChild(z); b.appendChild(gehtNicht(gn, 'tug'));
      z = el('div', 'ge-messen'); z.dataset.geFeld = 'stuerze';
      nam = name('stuerze', stand.zuletzt ? 'Neue Stürze' : 'Stürze im letzten Jahr');
      if (stand.zuletzt) nam.title = 'seit ' + tag0();
      var w = el('div', 'ge-wahl'); gruppe(w, nam);
      teil.opt.stuerze = D.stuerze.map(function (x, n) {
        var o = antwort(x, x, '', function () { neuSetzen('stuerze'); a.stuerze = n; delete a.stuerze_grund; geaendert(); });
        if (n === 2) { leer(o); o.appendChild(el('span', 'ge-pc', x)); o.appendChild(el('span', 'ge-handy', '2 +')); }
        return o;
      });
      teil.opt.stuerze.push(antwort('unklar', 'nicht bekannt', '', function () { neuSetzen('stuerze'); delete a.stuerze; a.stuerze_grund = D.gruende.stuerze[0]; geaendert(); }));
      teil.opt.stuerze.forEach(function (o) { w.appendChild(o); });
      [nam, w, vorher('stuerze')].forEach(function (x) { z.appendChild(x); });
      b.appendChild(z); rechts.appendChild(b);

      // Gedächtnis: Uhrentest
      b = block('uhr', 'Gedächtnis');
      var dr = h.ib('drucken', 'Vorlage für den Uhrentest' + (D.drucker_am || '') + ' drucken');
      dr.addEventListener('click', function () { vorlage(dr); });
      teil.uhr.kopf.appendChild(dr);
      z = el('div', 'ge-messen'); z.dataset.geFeld = 'uhr';
      nam = name('uhr', 'Uhrentest'); nam.appendChild(hilfeKnopf('uhr', z));
      w = stufen(nam, 'uhr');
      gn = knopf('geht nicht', 'ge-opt ge-nm');
      [nam, vorher('uhr'), gn, w].forEach(function (x) { z.appendChild(x); });
      b.appendChild(z); b.appendChild(gehtNicht(gn, 'uhr')); rechts.appendChild(b);

      // Vergleich mit dem letzten Mal
      b = el('section', 'card ge-vergleich'); b.appendChild(el('h2', '', stand.zuletzt ? 'Vergleich' : 'Ergebnis'));
      teil.ergebnis = el('div'); b.appendChild(teil.ergebnis); rechts.appendChild(b);
      rechts.appendChild(zifferBauen());
      if (akte) { teil.nur = el('button', 'link ge-nur', 'Nur speichern, nicht in die Akte'); teil.nur.type = 'button'; teil.nur.addEventListener('click', function () { speichern(false); }); rechts.appendChild(teil.nur); }
    }
    function alltagBauen() {
      var b = block('alltag', 'Alltag'), t = teil.alltag, kopf = el('div', 'ge-spalten'), sp = el('div', 'ge-wahl'), letzte = '';
      t.kopf.firstChild.appendChild(el('span', 'ge-pc', ' (Barthel)'));
      t.kopf.appendChild(hilfeKnopf('alltag', t.kopf));
      teil.summe = el('span', 'ge-summe'); teil.summe.setAttribute('aria-live', 'polite'); t.kopf.appendChild(teil.summe);
      D.spalten.forEach(function (x, n) { sp.appendChild(el('span', 'ge-spalte ' + FARBE[n], x)); });
      kopf.appendChild(el('span')); kopf.appendChild(sp); kopf.appendChild(el('span', 'ge-punkte', 'Punkte')); kopf.setAttribute('aria-hidden', 'true'); b.appendChild(kopf);
      D.alltag.forEach(function (f) {
        if (f.gruppe !== letzte) { b.appendChild(el('h3', 'ge-gruppe', f.gruppe)); letzte = f.gruppe; }
        var z = el('div', 'ge-zeile'), nam = name(f.id, f.titel), w = el('div', 'ge-wahl'), wert = el('button', 'ge-wert'), zellen = [0, 1, 2].map(function () { return el('div', 'ge-zelle'); });
        z.dataset.geFeld = f.id; gruppe(w, nam);
        teil.opt[f.id] = f.optionen.map(function (o, n) {
          var k = antwort(o.text, o.genau + ' · ' + o.punkte + ' Punkte', FARBE[o.spalte], function () {
            a.alltag[f.id] = n; auf[f.id] = pfeil; geaendert();       // mit Pfeiltasten bleibt die Zeile offen
            if (!w.offsetParent) wert.focus();       // Handy: Die Antworten sind wieder zugeklappt
          });
          zellen[o.spalte].appendChild(k);
          return k;
        });
        zellen.forEach(function (x) { if (x.firstChild) w.appendChild(x); });
        // Nur am Handy: der Wert der Zeile, Antippen klappt die Antworten darunter auf
        wert.type = 'button'; wert.id = 'ge-w-' + f.id; wert.setAttribute('aria-labelledby', nam.firstChild.id + ' ' + wert.id);
        wert.addEventListener('click', function () { auf[f.id] = !auf[f.id]; zeichnen(); if (auf[f.id]) (w.querySelector('.an') || w.querySelector('button')).focus({preventScroll: true}); });
        var pt = el('span', 'ge-punkte');
        [nam, wert, w, pt].forEach(function (x) { z.appendChild(x); });
        teil.zeile[f.id] = {box: z, wert: wert, punkte: pt};
        b.appendChild(z);
      });
      teil.legende = el('p', 'ge-legende', 'heute geändert'); b.appendChild(teil.legende);
      return b;
    }
    /** Ziffer als eine Zeile; Begründung, Haken und Regeln aufklappbar. */
    function zifferBauen() {
      var z = el('details', 'card ge-ziffer'), p = h.stand().patient, vers = stand.versicherung || '';
      teil.ziffer = el('summary'); z.appendChild(teil.ziffer);
      teil.zifferText = el('p'); teil.zifferText.setAttribute('aria-live', 'polite'); z.appendChild(teil.zifferText);
      teil.haken = el('div', 'ge-haken'); z.appendChild(teil.haken);
      if (!vers) {
        var vw = el('div', 'vg-chips'); vw.setAttribute('role', 'group'); vw.setAttribute('aria-label', 'Versicherung');
        teil.vers = [['gesetzlich', 'gesetzlich'], ['hzv', 'HZV'], ['privat', 'privat']].map(function (v) {
          var c = el('button', 'vg-chip', v[1]); c.type = 'button'; c.dataset.vers = v[0];
          c.addEventListener('click', function () { a.versicherung = v[0]; geaendert(); });
          vw.appendChild(c); return c;
        });
        teil.haken.appendChild(vw);
      }
      teil.hakenBox = {};
      Object.keys(D.haken).forEach(function (n) {
        if (n === 'diagnose' && p.alter !== null && p.alter >= 70) return;      // nur unter 70 nötig
        if (n !== 'diagnose' && p.alter !== null && p.alter < 70) return;
        var l = el('label', 'fb-check'), c = el('input'); c.type = 'checkbox'; c.checked = a[n] === true;
        c.addEventListener('change', function () { if (c.checked) a[n] = true; else delete a[n]; geaendert(); });
        l.appendChild(c); l.appendChild(document.createTextNode(' ' + D.haken[n]));
        teil.haken.appendChild(l); teil.hakenBox[n] = l;
      });
      var ul = el('ul'); D.regeln.forEach(function (x) { ul.appendChild(el('li', '', x)); }); z.appendChild(ul);
      z.appendChild(el('p', 'muted klein', 'Nur ein Hinweis. Abgerechnet wird hier nichts.'));
      return z;
    }

    // ---- Zeichnen
    function marke(id, art, text, tagText) {
      var m = teil[id].marke; m.className = 'tag ge-marke ' + art; leer(m).appendChild(document.createTextNode(text));
      if (tagText) m.appendChild(datum(tagText));
    }
    function diff(neu, frueher, mehrIstBesser) {
      if (neu === null || frueher === null || neu === frueher) return null;
      var besser = (neu > frueher) === mehrIstBesser, d = h.tag((neu > frueher ? '↑ ' : '↓ ') + zahl(Math.abs(neu - frueher)), besser ? 'ok' : 'warn');
      d.title = besser ? 'besser als zuletzt' : 'schlechter als zuletzt';
      return d;
    }
    function zeichnen() {
      if (!teil.alltag) return;
      var v = alt(), frueher = !!stand.zuletzt, fehlt = alltagOffen().length, geaendertHeute = false;
      D.alltag.forEach(function (f) {
        var z = teil.zeile[f.id], w = a.alltag[f.id], war = v.alltag[f.id], o = f.optionen[w], neu = frueher && w !== undefined && w !== war;
        if (neu) geaendertHeute = true;
        gewaehlt(teil.opt[f.id], w, neu);
        z.box.classList.toggle('auf', !o || !!auf[f.id]);      // noch offen: die Antworten stehen gleich da
        z.wert.textContent = !o ? 'offen' : (neu && war !== undefined && auf[f.id] ? 'vorher ' + f.optionen[war].text : o.text);
        z.wert.className = 'ge-wert ' + (o ? FARBE[o.spalte] + ' an' : '') + (neu ? ' neu' : '');
        z.wert.setAttribute('aria-expanded', o && !auf[f.id] ? 'false' : 'true');
        leer(z.punkte);
        if (neu && war !== undefined && f.optionen[war].punkte !== o.punkte) z.punkte.appendChild(el('span', '', f.optionen[war].punkte + ' → '));
        z.punkte.appendChild(document.createTextNode(o ? String(o.punkte) : '–'));
      });
      gewaehlt(teil.opt.stuerze, a.stuerze_grund !== undefined ? 3 : a.stuerze, frueher && istNeu('stuerze'));
      if (a.stuerze_grund !== undefined) { teil.opt.stuerze[3].title = a.stuerze_grund; teil.opt.stuerze[3].setAttribute('aria-label', a.stuerze_grund); }
      ['tug', 'uhr'].forEach(function (n) { var x = stufe(n, a); gewaehlt(teil.opt[n], x && D[n].indexOf(x), frueher && istNeu(n)); });
      teil.sek.classList.toggle('neu', frueher && a.tug !== undefined && istNeu('tug'));
      ['tug', 'stuerze', 'uhr'].forEach(function (m) {
        var b = teil.alt[m], i = el('span'), t = messText(m, v), wie = frueher ? wieZuletzt(m) : {}, geht = istNeu(m) || wert(a, m) !== wert(wie, m) || a[m + '_grund'] !== wie[m + '_grund'];
        leer(b).appendChild(i); b.hidden = !t; b.disabled = !geht;
        b.title = !geht ? '' : (m === 'stuerze' && wie.stuerze === 0 ? 'Wieder: keine neuen Stürze seit ' + tag0() : 'Wieder wie am ' + vomTag(m) + ': ' + t);
        if (m === 'stuerze') i.textContent = 'davor ' + t;
        else if (istNeu(m)) i.textContent = 'vorher ' + t;
        else { i.textContent = 'vom '; i.appendChild(datum(vomTag(m))); }
        b.classList.toggle('ge-handy', m !== 'stuerze' && !istNeu(m));       // am PC steht das Datum schon oben in der Karte
      });
      ['tug', 'uhr'].forEach(function (m) {
        teil.nm[m].classList.toggle('an', !!nm[m]); teil.nm[m].classList.toggle('neu', !!nm[m] && frueher && istNeu(m)); teil.nm[m].setAttribute('aria-pressed', nm[m] ? 'true' : 'false');
        var g = teil.grund[m], t = a[m + '_grund'], i = g.querySelector('input');
        g.hidden = !nm[m];
        g.querySelectorAll('.vg-chip').forEach(function (c) { c.classList.toggle('on', c.textContent === t); c.setAttribute('aria-pressed', c.textContent === t ? 'true' : 'false'); });
        if (i !== document.activeElement) i.value = t && D.gruende[m].indexOf(t) < 0 ? t : '';
      });
      if (teil.sek !== document.activeElement) { teil.sek.value = a.tug === undefined ? '' : zahl(a.tug); teil.sek.classList.remove('falsch'); }
      teil.stopp.replaceChild(symbol(uhr ? 'anhalten' : 'abspielen'), teil.stopp.firstChild);
      teil.stopp.parentNode.classList.toggle('laeuft', !!uhr);
      uhrText();
      teil.legende.classList.toggle('da', geaendertHeute);

      // Marken: vom letzten Mal übernommen oder heute eingegeben
      if (fehlt) marke('alltag', 'warn', 'noch ' + fehlt + ' offen'); else if (vorausgewaehlt()) marke('alltag', 'warn', '100 vorausgewählt, bitte prüfen'); else if (!frueher) marke('alltag', 'ok', 'ausgefüllt'); else marke('alltag', '', 'vom ', tag0());
      [['mobil', 'tug', 'gemessen'], ['uhr', 'uhr', 'gezeichnet']].forEach(function (x) {
        if (!da(x[1]) || (x[0] === 'mobil' && !da('stuerze'))) marke(x[0], 'warn', 'offen');
        else if (nurVor(x[1])) marke(x[0], 'warn', 'normal vorausgewählt');
        else if (!frueher || istNeu(x[1])) marke(x[0], 'ok', 'heute ' + (a[x[1] + '_grund'] !== undefined ? 'beurteilt' : x[2]));
        else marke(x[0], '', 'vom ', vomTag(x[1]));
      });
      var b = punkte(a.alltag), d = diff(b, frueher ? punkte(v.alltag) : null, true);
      leer(teil.summe); teil.summe.appendChild(el('b', '', b === null ? '–' : String(b))); teil.summe.appendChild(el('span', 'ge-pc', ' von 100'));
      if (d) { teil.summe.appendChild(document.createTextNode(' ')); teil.summe.appendChild(d); }
      ergebnisZeichnen(); zifferZeichnen();       // vom Server
      hauptZeichnen();
    }
    /** Der Hauptknopf sagt, was der Klick tut; daneben steht, was er bestätigt (auch die Stürze). Am Handy nennt der Satz Tage ohne Jahr. */
    function hauptZeichnen() {
      var akte = h.stand().patient.ablegbar, fehlt = offenes(), was = geaenderte(), hier = stand.heute, drin = hier && hier.abgelegt;
      var fertig = !fehlt.length && !speichert && !uhr, text = akte ? 'Speichern und in die Akte' : 'Speichern', fett = '', satz = [], ohne = akte ? '' : ' Für die Akte den Patienten in T2med öffnen.';
      var sturz = stand.zuletzt && a.stuerze === 0 && !istNeu('stuerze');
      if (uhr) fett = 'Die Stoppuhr läuft.';
      else if (fehlt.length) { fett = 'Noch offen: '; satz = [fehlt.join(', ') + '.']; }
      else if (drin && !was.length) { text = 'Steht heute in der Akte'; fertig = false; satz = ['Für eine Korrektur unten etwas ändern.']; }
      else if (drin) { text = akte ? 'Korrektur in die Akte' : 'Korrektur speichern'; fett = 'Geändert: ' + was.join(', ') + '.'; }
      else if (hier && !was.length) satz = ['Heute gespeichert, noch nicht in der Akte.' + ohne];
      else if (!was.length && stand.zuletzt) {
        text = 'Heute geprüft, alles unverändert';
        satz = [['Barthel ' + punkte(a.alltag), wert(a, 'tug') !== undefined ? messText('tug', a) : 'Gehzeit nicht möglich (' + a.tug_grund + ')', wert(a, 'uhr') !== undefined ? 'Uhrentest ' + messText('uhr', a) : 'Uhrentest nicht möglich (' + a.uhr_grund + ')'].join(' · ') + ' · '];
        if (sturz) satz.push('keine neuen Stürze seit ', datum(tag0())); else satz.push('Stürze nicht bekannt (' + a.stuerze_grund + ')');
        if (ohne) satz.push('.' + ohne);
      } else if (stand.zuletzt) {
        fett = 'Neu: ' + was.join(', ') + '.';
        satz = [' Alles andere geprüft wie am ', datum(tag0()), (sturz ? ', seitdem keine neuen Stürze.' : '.') + ohne];
      } else {
        var noch = [vorausgewaehlt() && 'Barthel 100', nurVor('tug') && 'Gehzeit ' + messText('tug', a), nurVor('stuerze') && 'keine Stürze', nurVor('uhr') && 'Uhrentest ' + messText('uhr', a)].filter(Boolean);
        satz = [(noch.length ? (noch.length === 4 ? 'Alles normal vorausgewählt: ' : 'Vorausgewählt: ') + noch.join(', ') + '. Bitte kurz prüfen.' : 'Alles ausgefüllt.') + ohne];
      }
      teil.haupt.lastChild.nodeValue = text;
      teil.haupt.disabled = !fertig;
      leer(teil.hauptText);
      if (fett) teil.hauptText.appendChild(el('b', '', fett));
      satz.forEach(function (x) { teil.hauptText.appendChild(typeof x === 'string' ? document.createTextNode(x) : x); });
      if (teil.nur) teil.nur.disabled = !fertig;
    }
    function symbol(name) { return window.Praxisherz && window.Praxisherz.symbol ? window.Praxisherz.symbol(name) : document.createTextNode(''); }
    function leer(e) { while (e.firstChild) e.removeChild(e.firstChild); return e; }
    function ergebnisZeichnen() {
      var e = leer(teil.ergebnis);
      if (!rechnung) return;
      var t = el('table', 'ge-tabelle'), k = el('tr');
      [''].concat(stand.zuletzt ? [tag0().slice(0, 6)] : [], ['heute']).forEach(function (x) { k.appendChild(el(x ? 'th' : 'td', '', x)); });
      t.appendChild(k);
      rechnung.zeilen.forEach(function (z) {
        var r = el('tr'), kurz = function (x) { return x.indexOf('nicht möglich') === 0 ? 'geht nicht' : x || '–'; };
        r.title = z.stufe && z.heute ? z.stufe : '';
        r.appendChild(el('td', '', z.name));
        if (stand.zuletzt) { var w = el('td', '', kurz(z.vorher)); w.title = z.vorher; r.appendChild(w); }
        var td = el('td'); td.title = z.von ? (z.name === 'Stürze' ? 'keine neuen seit ' : 'nur bestätigt, vom ') + z.von : z.heute; td.appendChild(el('b', '', kurz(z.heute)));
        if (z.diff) { var d = h.tag((z.diff.charAt(0) === '+' ? '↑ ' : '↓ ') + z.diff.slice(1), z.schlechter ? 'warn' : 'ok'); d.title = z.schlechter ? 'schlechter als zuletzt' : 'besser als zuletzt'; td.appendChild(document.createTextNode(' ')); td.appendChild(d); }
        r.appendChild(td); t.appendChild(r);
      });
      e.appendChild(t);
    }
    function zifferZeichnen() {
      var e = leer(teil.ziffer), z = rechnung && rechnung.ziffer;
      if (!z) { e.appendChild(el('b', '', 'Ziffer')); return; }
      e.appendChild(el('b', '', z.ziffer || 'Keine Ziffer'));
      e.appendChild(h.tag({ja: 'möglich', nein: 'nicht möglich', offen: 'noch offen', info: 'Hinweis'}[z.stand], {ja: 'ok', nein: 'err', offen: 'warn', info: ''}[z.stand]));
      e.appendChild(el('span', '', z.kurz)); e.appendChild(el('span', 'ge-regeln', 'Regeln'));
      teil.zifferText.textContent = z.text;
      var ebm = z.stand !== 'info';
      Object.keys(teil.hakenBox).forEach(function (n) { teil.hakenBox[n].hidden = !ebm; });
      (teil.vers || []).forEach(function (c) { c.classList.toggle('on', a.versicherung === c.dataset.vers); c.setAttribute('aria-pressed', a.versicherung === c.dataset.vers ? 'true' : 'false'); });
    }

    function geaendert() { merken(); zeichnen(); rechnen(); }
    function rechnen() {
      var meins = ++lauf;       // eine ältere Antwort (auch zum vorigen Patienten) gilt ab jetzt nicht mehr
      clearTimeout(warten);
      warten = setTimeout(function () {
        h.api('geri-rechnen', {patient: h.patientRef(), antworten: a}).then(function (j) { if (meins !== lauf || !teil.alltag) return; rechnung = j; ergebnisZeichnen(); zifferZeichnen(); })
          .catch(function (e) { if (meins === lauf) h.meldung(e.message, false, ziel); });
      }, 150);
    }
    function speichern(akte) {
      if (speichert || offenes().length) return;
      speichert = true; zeichnen();
      // Patient und Ausgangspunkt gelten so, wie sie beim Klick auf der Seite standen; der Server prüft beides
      var p = h.stand().patient, ref = h.patientRef(), eingaben = kopie(a);
      h.api('geri-speichern', {patient: ref, fuer: {name: p.name, geburtsdatum: p.geburtsdatum, tag: h.stand().heute}, zuletzt: basisId(), akte: !!akte, antworten: eingaben}).then(function (j) {
        speichert = false; vergessen(); wer = null;
        h.zu(); h.uebernehmen(j);
        if (akte) inDieAkte(ref, p, j.id, eingaben);
        else h.meldung('Geri-Assessment gespeichert.', true, document.getElementById('sc-mappe'));
      }).catch(function (e) { speichert = false; zeichnen(); h.meldung(e.message, false, ziel); });
    }
    /** Gespeichert ist schon; nach der Zeit für „Rückgängig“ in die Akte, beim Verlassen der Seite sofort. Zweimal schadet nicht (der Server legt nur einmal ab). */
    function inDieAkte(ref, p, id, eingaben) {
      var fertig = false, takt = 0;
      function noch() { var q = h.stand().patient; return q.name === p.name && q.geburtsdatum === p.geburtsdatum; }
      function ende() { fertig = true; if (wartet === id) wartet = 0; clearTimeout(takt); window.removeEventListener('pagehide', raus); }
      function raus() {
        if (fertig) return;
        ende();
        fetch(h.basis + '/scores/api', {method: 'POST', credentials: 'same-origin', keepalive: true, headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': h.csrf}, body: JSON.stringify({aktion: 'geri-ablegen', patient: ref, id: id})});
      }
      function ablegen() {
        if (fertig) return;
        ende();
        h.api('geri-ablegen', {patient: ref, id: id}).then(function (j) {
          if (noch()) h.uebernehmen(j);
          if (j.abgelegt) h.meldung('Geri-Assessment' + (noch() ? '' : ' von ' + p.name) + ' in die Akte geschrieben.' + (j.weg ? ' ' + j.weg : ''), true, document.getElementById('sc-mappe'));
        }).catch(function (e) {
          var sagen = function () { h.meldung('Geri-Assessment' + (noch() ? '' : ' von ' + p.name) + ' gespeichert, aber noch nicht in der Akte. ' + e.message, false, document.getElementById('sc-mappe')); };
          if (noch()) h.laden().then(sagen); else sagen();
        });
      }
      function zurueck() {
        if (fertig) { h.meldung('Zu spät: Das Geri-Assessment ist schon an T2med gegangen. Bitte dort löschen.', false, document.getElementById('sc-mappe')); return; }
        ende();
        h.api('geri-zurueck', {patient: ref, id: id}).then(function (j) {
          if (!noch()) return;
          h.uebernehmen(j); h.auf(eingaben);
        }).catch(function (e) { h.meldung(e.message, false, document.getElementById('sc-mappe')); });
      }
      if (!h.rueck) { ablegen(); return; }
      wartet = id; h.uebernehmen(h.stand());
      window.addEventListener('pagehide', raus);
      takt = setTimeout(ablegen, h.rueck * 1000 + 300);
      window.Praxisherz.rueckgaengig('Geri-Assessment gespeichert, kommt gleich in die Akte.', zurueck, h.rueck);
    }

    return {
      /** Kennung des Assessments, das nach der Zeit für „Rückgängig“ von selbst in die Akte geht (0 = keins). */
      wartet: function () { return wartet; },
      /** Nach jedem neuen Stand vom Server: anderer Patient ⇒ von vorn, sonst bleibt die Eingabe. eingaben = nach „Rückgängig“ wieder da. */
      zeigen: function (eingaben) {
        var p = h.stand().patient, neu = [p.name, p.geburtsdatum].join('|'), alterStand = stand;
        ziel.hidden = false;
        if (neu === wer) {
          stand = h.stand().geri;
          var gleich = function (x) { var b = x && (x.heute || x.zuletzt); return b ? b.id + '|' + b.abgelegt : ''; };
          if (gleich(alterStand) === gleich(stand)) { zeichnen(); return; }
          if (geaenderte().length) vor = kopie(stand.vor); else { vergessen(); anfang(); }
        } else { wer = neu; anfang(); }
        if (eingaben) { a = eingaben; gruende(); merken(); }
        bauen();
        if (p.merkbar) { zeichnen(); rechnen(); }
      },
      schliessen: function () { hilfeZu(false); stoppen(); wer = null; teil = {}; ziel.hidden = true; leer(ziel); }
    };
  };
})();
