/*
 * Modul Fragebogen – Geri-Assessment auf der Seite Scores (PC: Entwurf A, bis 760 px: Entwurf C). Aufgerufen von scores.js; gerechnet und geprüft wird auf dem
 * Server (src/Geri.php: geri-rechnen, geri-speichern, geri-ablegen, geri-zurueck). Alles vom letzten Mal ist vorbelegt, mit Datum; oben steht der eine Knopf:
 * „Heute geprüft, alles unverändert“, nach einer Änderung an derselben Stelle „Speichern und in die Akte“. Gespeichert wird sofort, in die Akte geht es, wenn
 * „Rückgängig“ vorbei ist (oder beim Verlassen der Seite). a.neu = Messungen, die heute wirklich eingegeben sind. Alle Texte als textContent.
 */
(function () {
  'use strict';
  /** h: {D, el, knopf, ib, tag, tagDe, api, patientRef, stand(), uebernehmen(j), laden(), auf(), meldung, zu(), rueck, basis, csrf} */
  window.PraxisherzGeri = function (ziel, h) {
    var D = h.D, el = h.el, knopf = h.knopf;
    var wartet = 0, a, vor, stand, wer = null, auf, nm, uhr = null, rechnung = null, lauf = 0, warten = null, speichert = false;
    var teil = {};
    var SPEICHER = 'sc-geri';

    function klein() { return window.matchMedia('(max-width: 760px)').matches; }
    function zahl(z) { return String(Math.round(z * 10) / 10).replace('.', ','); }
    function da(n) { return a[n] !== undefined || a[n + '_grund'] !== undefined; }
    function alt() { return stand.zuletzt ? stand.zuletzt.antworten : {alltag: {}}; }
    function alltagOffen() { return D.alltag.filter(function (f) { return a.alltag[f.id] === undefined; }); }
    function offen() { return {alltag: alltagOffen().length > 0, mobil: !da('tug') || !da('stuerze'), uhr: !da('uhr')}; }
    function offenZahl() { var o = offen(); return ['alltag', 'mobil', 'uhr'].filter(function (n) { return o[n]; }).length; }
    function kopie(x) { return JSON.parse(JSON.stringify(x)); }
    function istNeu(n) { return (a.neu || []).indexOf(n) >= 0; }
    function neuSetzen(n) { if (!istNeu(n)) a.neu = (a.neu || []).concat(n); }
    /** Assessment, von dem die Seite ausgeht: das von heute, sonst das letzte. */
    function basis() { return stand.heute || stand.zuletzt; }
    function anders(n) { return istNeu(n) !== ((vor.neu || []).indexOf(n) >= 0) || a[n] !== vor[n] || a[n + '_grund'] !== vor[n + '_grund']; }
    /** Was sich gegenüber dem Anfang geändert hat (Namen für die Zeile am Hauptknopf); Haken für die Ziffer zählen nicht. */
    function geaenderte() {
      var o = D.alltag.filter(function (f) { return a.alltag[f.id] !== vor.alltag[f.id]; }).map(function (f) { return f.kurz; });
      [['tug', 'Aufstehen und Gehen'], ['stuerze', 'Stürze'], ['uhr', 'Uhrentest']].forEach(function (x) { if (anders(x[0])) o.push(x[1]); });
      return o;
    }
    function tag0() { return stand.zuletzt ? h.tagDe(stand.zuletzt.zeit) : ''; }
    /** Tag der letzten echten Messung */
    function vomTag(n) { return stand.zuletzt ? h.tagDe(stand.zuletzt.von[n] || stand.zuletzt.zeit) : ''; }
    function punkte(w) { var s = 0; for (var i = 0; i < D.alltag.length; i++) { var f = D.alltag[i]; if (w[f.id] === undefined) return null; s += f.optionen[w[f.id]].punkte; } return s; }
    function messText(n, w) {
      if (!w || (w[n] === undefined && w[n + '_grund'] === undefined)) return '';
      if (w[n + '_grund'] !== undefined) return 'nicht möglich';
      return n === 'tug' ? zahl(w.tug) + ' s' : (n === 'stuerze' ? D.stuerze[w.stuerze] : String(w[n]));
    }
    function sturzText(w) {
      if (w.stuerze === undefined) return w.stuerze_grund !== undefined ? 'Stürze nicht bekannt' : '';
      return w === a && stand.zuletzt && !istNeu('stuerze') && !w.stuerze ? 'keine neuen Stürze' : ['kein Sturz', 'ein Sturz', '2 oder mehr Stürze'][w.stuerze];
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
      auf = {uhr: !basis()}; nm = {}; rechnung = null;
      ['tug', 'stuerze', 'uhr'].forEach(function (n) { if (a[n + '_grund'] !== undefined) nm[n] = true; });
    }

    // ---- Aufbau
    function block(id, nr, titel, hinweis) {
      var b = el('section', 'card ge-block'); b.dataset.ge = id;
      var kopf = el('div', 'ge-kopf'), t = el('h2');
      t.appendChild(el('span', 'ge-pc', nr + '. ')); t.appendChild(document.createTextNode(titel));
      kopf.appendChild(t);
      if (hinweis) kopf.appendChild(el('span', 'ge-hinweis ge-pc', hinweis));
      var marke = h.tag('offen', 'warn'); marke.classList.add('ge-marke');
      kopf.appendChild(marke);
      b.appendChild(kopf);
      var kurz = el('p', 'ge-kurz ge-handy'), knoepfe = el('div', 'ge-knoepfe ge-handy'), koerper = el('div', 'ge-koerper');
      b.appendChild(kurz); b.appendChild(knoepfe); b.appendChild(koerper);
      teil[id] = {box: b, kopf: kopf, marke: marke, kurz: kurz, knoepfe: knoepfe, koerper: koerper};
      return teil[id];
    }
    function zeile(koerper, id, pc, handy) {
      var z = el('div', 'ge-zeile'); z.dataset.geFeld = id;
      var name = el('span', 'ge-name'); name.id = 'ge-n-' + id;
      name.appendChild(el('span', 'ge-pc', pc)); name.appendChild(el('span', 'ge-handy', handy));
      var w = el('div', 'ge-wahl'); w.setAttribute('role', 'group'); w.setAttribute('aria-labelledby', name.id);
      z.appendChild(name); z.appendChild(w); koerper.appendChild(z);
      return w;
    }
    function wahlKnopf(w, pc, handy, titel, klick) {
      var b = el('button', 'ge-opt'); b.type = 'button';
      if (titel) b.title = titel;
      b.appendChild(el('span', 'ge-pc', pc)); b.appendChild(el('span', 'ge-handy', handy));
      b.addEventListener('click', klick);
      w.appendChild(b);
      return b;
    }
    /** Knopf „nicht möglich“ mit Grund: Vorschläge zum Antippen oder eigener Text. */
    function nichtMoeglich(koerper, w, n) {
      var b = knopf('nicht möglich', 'secondary ge-nm');
      b.addEventListener('click', function () {
        neuSetzen(n);
        if (nm[n]) { delete nm[n]; delete a[n + '_grund']; } else { nm[n] = true; if (n === 'tug') stoppen(); delete a[n]; }
        geaendert();
        if (nm[n]) teil.grund[n].querySelector('input').focus();
      });
      w.appendChild(b);
      var g = el('div', 'ge-grund'); g.dataset.geGrund = n;
      g.appendChild(el('span', 'ge-name', 'Grund'));
      var chips = el('div', 'vg-chips');
      D.gruende[n].forEach(function (t) {
        var c = el('button', 'vg-chip', t); c.type = 'button';
        c.addEventListener('click', function () { neuSetzen(n); a[n + '_grund'] = t; geaendert(true); });
        chips.appendChild(c);
      });
      var i = el('input'); i.type = 'text'; i.maxLength = 80; i.placeholder = 'anderer Grund'; i.setAttribute('aria-label', 'Grund, warum nicht möglich');
      i.addEventListener('input', function () { neuSetzen(n); var t = i.value.trim(); if (t) a[n + '_grund'] = t; else delete a[n + '_grund']; geaendert(false, i); });
      i.addEventListener('change', function () { geaendert(true, i); });
      chips.appendChild(i); g.appendChild(chips); koerper.appendChild(g);
      teil.nm[n] = b; teil.grund[n] = g;
    }
    /** Wert vom letzten Mal mit Datum; nach einer Änderung holt der Knopf ihn zurück. */
    function zuletzt(w, n) {
      if (!stand.zuletzt || !messText(n, alt())) return;
      var x = el('span', 'ge-alt'), z = h.ib('rueckgaengig', 'Wie zuletzt');
      z.addEventListener('click', function () {
        if (n === 'tug') stoppen();
        [n, n + '_grund'].forEach(function (k) { delete a[k]; if (vor[k] !== undefined) a[k] = vor[k]; });
        a.neu = (a.neu || []).filter(function (k) { return k !== n; }).concat((vor.neu || []).indexOf(n) >= 0 ? [n] : []);
        if (a[n + '_grund'] !== undefined) nm[n] = true; else delete nm[n];
        geaendert(true);
      });
      w.appendChild(x); w.appendChild(z);
      teil.alt[n] = {text: x, zurueck: z};
    }
    function stoppuhr() {
      delete nm.tug; delete a.tug_grund; neuSetzen('tug');
      if (uhr) {
        var s = (Date.now() - uhr.von) / 1000;
        stoppen();
        a.tug = Math.max(0.1, Math.min(600, Math.round(s * 10) / 10));
        geaendert(true);
        return;
      }
      delete a.tug;
      auf.mobil = true;
      uhr = {von: Date.now()};
      uhr.takt = setInterval(uhrText, 100);
      geaendert();
    }
    function uhrText() { teil.stopp.lastChild.nodeValue = uhr ? 'Stopp · ' + zahl((Date.now() - uhr.von) / 1000) + ' s' : 'Stoppuhr'; }

    function bauen() {
      while (ziel.firstChild) ziel.removeChild(ziel.firstChild);
      teil = {opt: {}, nm: {}, grund: {}, alt: {}};
      var kopf = el('div', 'ge-titel'), t = el('div');
      t.appendChild(el('h2', '', D.titel));
      t.appendChild(el('span', 'muted', stand.zuletzt ? 'zuletzt ' + tag0() : 'noch keins gespeichert'));
      kopf.appendChild(t);
      if (stand.heute) kopf.appendChild(h.tag(stand.heute.abgelegt ? 'heute schon in der Akte' : 'heute gespeichert', 'ok'));
      var zu = h.ib('schliessen', 'Geri-Assessment schließen');
      zu.addEventListener('click', h.zu);
      kopf.appendChild(zu);
      ziel.appendChild(kopf);
      if (!h.stand().patient.merkbar) { ziel.appendChild(el('p', 'leerstand', 'Bitte zuerst oben den Patienten wählen (Name und Geburtsdatum).')); return; }

      // Das letzte Mal sollte in die Akte, kam dort aber nicht an: Der Knopf dafür steht in der Mappe, die sonst verdeckt ist
      if (stand.zuletzt && stand.zuletzt.liegt) {
        var l = el('p', 'ge-liegt', 'Das Assessment vom ' + tag0() + ' ist noch nicht in der Akte. '), lb = knopf('Ansehen', 'secondary');
        lb.addEventListener('click', function () { h.zu(); document.getElementById('sc-mappe').scrollIntoView({block: 'center'}); });
        l.appendChild(lb); ziel.appendChild(l);
      }

      // Der eine Knopf, immer oben an derselben Stelle – nur, wenn es schon ein Assessment gibt
      var akte = h.stand().patient.ablegbar;
      if (basis()) {
        var hb = el('div', 'ge-haupt');
        teil.haupt = knopf('', 'primary', 'haken');
        teil.haupt.addEventListener('click', function () { speichern(akte); });
        teil.hauptText = el('p'); teil.hauptText.setAttribute('aria-live', 'polite');
        hb.appendChild(teil.haupt); hb.appendChild(teil.hauptText); ziel.appendChild(hb);
      }

      var raster = el('div', 'ge-raster'), links = el('div', 'ge-links'), rechts = el('div', 'ge-rechts');
      raster.appendChild(links); raster.appendChild(rechts); ziel.appendChild(raster);

      // 1. Alltag
      var b = block('alltag', 1, 'Alltag', '');
      var ae = knopf('', basis() ? 'secondary' : 'primary');
      ae.addEventListener('click', function () { auf.alltag = !auf.alltag; zeichnen(); });
      b.knoepfe.appendChild(ae); teil.aendernAlltag = ae;
      D.alltag.forEach(function (f) {
        var w = zeile(b.koerper, f.id, f.titel, f.kurz);
        teil.opt[f.id] = f.optionen.map(function (o, n) { return wahlKnopf(w, o.text, o.kurz, o.genau + ' · ' + o.punkte + ' Punkte', function () { a.alltag[f.id] = n; geaendert(true); }); });
      });
      links.appendChild(b.box);

      // 2. Mobilität und Sturzgefahr
      b = block('mobil', 2, 'Mobilität und Sturzgefahr', '');
      var hand = knopf('Von Hand', 'secondary'), st = knopf('Stoppuhr', 'primary', 'abspielen');
      hand.addEventListener('click', function () { auf.mobil = !auf.mobil; zeichnen(); if (auf.mobil) teil.sek.focus(); });
      st.addEventListener('click', stoppuhr);
      b.knoepfe.appendChild(hand); b.knoepfe.appendChild(st);
      teil.vonHand = hand; teil.stoppHandy = st;
      var w = zeile(b.koerper, 'tug', 'Aufstehen und Gehen', 'Aufstehen und Gehen');
      w.classList.add('ge-messen');
      teil.stopp = knopf('Stoppuhr', 'primary ge-stopp', 'abspielen');
      teil.stopp.addEventListener('click', stoppuhr);
      w.appendChild(teil.stopp);
      var feld = el('label', 'ge-sek'), i = el('input');
      i.type = 'text'; i.inputMode = 'decimal'; i.autocomplete = 'off'; i.maxLength = 5; i.setAttribute('aria-label', 'Zeit in Sekunden');
      i.addEventListener('input', function () {
        var x = i.value.trim().replace(',', '.'), z = /^\d{1,3}(\.\d)?$/.test(x) ? parseFloat(x) : 0;
        stoppen(); delete a.tug_grund; delete nm.tug; neuSetzen('tug');
        if (z > 0 && z <= 600) a.tug = z; else delete a.tug;
        i.classList.toggle('falsch', x !== '' && a.tug === undefined);
        geaendert(false, i);
      });
      i.addEventListener('change', function () { geaendert(true, i); });
      feld.appendChild(i); feld.appendChild(document.createTextNode('s')); w.appendChild(feld); teil.sek = i;
      zuletzt(w, 'tug');
      nichtMoeglich(b.koerper, w, 'tug');
      var seit = stand.zuletzt ? 'Stürze seit ' + tag0() : 'Stürze im letzten Jahr';
      w = zeile(b.koerper, 'stuerze', seit, seit);
      w.classList.add('ge-messen');
      teil.opt.stuerze = D.stuerze.map(function (x, n) { return wahlKnopf(w, x, n === 2 ? '2 +' : x, x, function () { neuSetzen('stuerze'); a.stuerze = n; delete a.stuerze_grund; delete nm.stuerze; geaendert(true); }); });
      zuletzt(w, 'stuerze');
      nichtMoeglich(b.koerper, w, 'stuerze');
      links.appendChild(b.box);

      // 3. Gedächtnis
      b = block('uhr', 3, 'Gedächtnis', '');
      var ua = knopf('Ändern', 'secondary');
      ua.addEventListener('click', function () { auf.uhr = !auf.uhr; zeichnen(); });
      b.knoepfe.appendChild(ua); teil.uhrAendern = ua;
      w = zeile(b.koerper, 'uhr', 'Uhrentest', 'Uhrentest');
      w.classList.add('ge-messen', 'ge-sechs');
      teil.opt.uhr = D.uhr.map(function (x, n) { return wahlKnopf(w, String(n + 1), String(n + 1), x, function () { neuSetzen('uhr'); a.uhr = n + 1; delete a.uhr_grund; delete nm.uhr; geaendert(true); }); });
      zuletzt(w, 'uhr');
      nichtMoeglich(b.koerper, w, 'uhr');
      var stufen = el('details', 'how'); stufen.appendChild(el('summary', '', 'So wird die Uhr bewertet'));
      var ul = el('ul'); D.uhr.forEach(function (x) { ul.appendChild(el('li', '', x)); }); stufen.appendChild(ul);
      b.koerper.appendChild(stufen);
      links.appendChild(b.box);

      // Rechts: Ergebnis, Ziffer, Speichern
      var e = el('section', 'card ge-ergebnis'); e.appendChild(el('h2', '', 'Ergebnis'));
      teil.ergebnis = el('div'); teil.ergebnis.setAttribute('aria-live', 'polite'); e.appendChild(teil.ergebnis);
      rechts.appendChild(e);
      var z = el('section', 'card ge-ziffer'); z.appendChild(el('h2', '', 'Ziffer'));
      teil.ziffer = el('div'); teil.ziffer.setAttribute('aria-live', 'polite'); z.appendChild(teil.ziffer);
      teil.haken = el('div', 'ge-haken'); z.appendChild(teil.haken);
      var p = h.stand().patient, vers = stand.versicherung || '';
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
      var r = el('details', 'how'); r.appendChild(el('summary', '', 'Regeln zur 03360'));
      ul = el('ul'); D.regeln.forEach(function (x) { ul.appendChild(el('li', '', x)); }); r.appendChild(ul);
      z.appendChild(r);
      z.appendChild(el('p', 'muted klein', 'Nur ein Hinweis. Abgerechnet wird hier nichts.'));
      rechts.appendChild(z);
      var s = el('div', 'ge-speichern');
      if (!basis()) {
        teil.haupt = knopf('', 'primary ge-pc');
        teil.haupt.addEventListener('click', function () { speichern(akte); });
        s.appendChild(teil.haupt);
      }
      if (akte) { teil.nur = knopf('Nur speichern', 'secondary'); teil.nur.addEventListener('click', function () { speichern(false); }); s.appendChild(teil.nur); }
      rechts.appendChild(s);
      var hin = el('details', 'how'); hin.appendChild(el('summary', '', 'Praxis prüft Grenzwerte'));
      hin.appendChild(el('p', '', D.hinweis)); hin.appendChild(el('p', 'muted klein', D.quellen));
      rechts.appendChild(hin);

      // Handy beim ersten Mal: der nächste Schritt steht immer unten
      if (!basis()) {
        var leiste = el('div', 'ge-leiste ge-handy');
        teil.unten = knopf('', 'primary');
        teil.unten.addEventListener('click', function () { speichern(akte); });
        leiste.appendChild(teil.unten); ziel.appendChild(leiste);
      }
    }

    // ---- Zeichnen
    function knoepfeSetzen(liste, wert, vorher, neu) {
      liste.forEach(function (b, n) {
        b.classList.toggle('an', wert === n && neu);
        b.classList.toggle('gleich', wert === n && !neu);
        b.classList.toggle('war', wert !== n && vorher === n);
        b.setAttribute('aria-pressed', wert === n ? 'true' : 'false');
      });
    }
    function marke(id, text, art) { var m = teil[id].marke; m.textContent = text; m.className = 'tag ge-marke ' + art; }
    function zeichnen() {
      if (!teil.alltag) return;
      var o = offen(), v = alt(), frueher = !!stand.zuletzt;
      D.alltag.forEach(function (f) { knoepfeSetzen(teil.opt[f.id], a.alltag[f.id], v.alltag[f.id], !frueher || a.alltag[f.id] !== v.alltag[f.id]); });
      knoepfeSetzen(teil.opt.stuerze, a.stuerze, undefined, !frueher || istNeu('stuerze') || !!a.stuerze);
      knoepfeSetzen(teil.opt.uhr, a.uhr === undefined ? undefined : a.uhr - 1, v.uhr === undefined ? undefined : v.uhr - 1, !frueher || istNeu('uhr'));
      teil.sek.classList.toggle('gleich', frueher && a.tug !== undefined && !istNeu('tug'));
      Object.keys(teil.alt).forEach(function (m) {
        var neu = istNeu(m), t = messText(m, v);
        teil.alt[m].text.textContent = m !== 'stuerze' && !neu ? 'vom ' + vomTag(m) : (m === 'stuerze' ? 'davor: ' : 'zuletzt ') + t;
        teil.alt[m].text.title = vomTag(m);
        teil.alt[m].zurueck.hidden = !anders(m);
      });
      ['tug', 'stuerze', 'uhr'].forEach(function (m) {
        teil.nm[m].classList.toggle('an', !!nm[m]); teil.nm[m].setAttribute('aria-pressed', nm[m] ? 'true' : 'false');
        var g = teil.grund[m]; g.hidden = !nm[m];
        var t = a[m + '_grund'], fest = D.gruende[m].indexOf(t) >= 0, i = g.querySelector('input');
        g.querySelectorAll('.vg-chip').forEach(function (c) { c.classList.toggle('on', c.textContent === t); });
        if (i !== document.activeElement) i.value = t && !fest ? t : '';
      });
      if (teil.sek !== document.activeElement) { teil.sek.value = a.tug === undefined ? '' : zahl(a.tug); teil.sek.classList.remove('falsch'); }
      teil.stopp.replaceChild(symbol(uhr ? 'anhalten' : 'abspielen'), teil.stopp.firstChild);
      uhrText();

      // Marken: vom letzten Mal übernommen oder heute eingegeben
      var n = D.alltag.length - alltagOffen().length, anderer = D.alltag.some(function (f) { return a.alltag[f.id] !== v.alltag[f.id]; });
      marke('alltag', o.alltag ? (n ? n + ' von ' + D.alltag.length : 'offen') : (!frueher ? 'ausgefüllt' : (anderer ? 'heute geändert' : 'vom ' + tag0())), o.alltag ? 'warn' : (frueher && !anderer ? '' : 'ok'));
      marke('mobil', o.mobil ? 'offen' : (!frueher || istNeu('tug') ? (a.tug_grund !== undefined ? 'heute beurteilt' : 'heute gemessen') : 'vom ' + vomTag('tug')), o.mobil ? 'warn' : (frueher && !istNeu('tug') ? '' : 'ok'));
      marke('uhr', o.uhr ? 'offen' : (!frueher || istNeu('uhr') ? (a.uhr_grund !== undefined ? 'heute beurteilt' : 'heute gezeichnet') : 'vom ' + vomTag('uhr')), o.uhr ? 'warn' : (frueher && !istNeu('uhr') ? '' : 'ok'));

      // Handy: Kurzfassung je Block
      var bAlt = frueher ? punkte(v.alltag) : null, b = punkte(a.alltag);
      var hilfe = D.alltag.filter(function (f) { return a.alltag[f.id] > 0; }).map(function (f) { return f.kurz; });
      teil.alltag.kurz.textContent = b === null ? 'noch nicht ausgefüllt' : 'Barthel ' + b + (bAlt !== null && bAlt !== b ? ' · vorher ' + bAlt : '')
        + (hilfe.length ? ' · Hilfe bei ' + hilfe.slice(0, 4).join(', ') + (hilfe.length > 4 ? ' …' : '') : ' · alles selbständig');
      var gehen = messText('tug', a), gehenAlt = messText('tug', v);
      teil.mobil.kurz.textContent = [gehen ? (a.tug_grund !== undefined ? 'Gehen ' : '') + gehen + (gehenAlt && gehenAlt !== gehen ? ' (vorher ' + gehenAlt + ')' : '') : 'noch nicht gemessen', sturzText(a)].filter(Boolean).join(' · ');
      var uAlt = messText('uhr', v), u = messText('uhr', a);
      teil.uhr.kurz.textContent = u ? 'Uhrentest ' + u + (uAlt && uAlt !== u ? ' · vorher ' + uAlt : '') : 'Uhr zeichnen lassen';
      ['alltag', 'mobil', 'uhr'].forEach(function (x) { teil[x].box.classList.toggle('auf', !!auf[x]); });
      teil.aendernAlltag.textContent = auf.alltag ? 'Zuklappen' : (o.alltag ? 'Ausfüllen' : 'Ändern');
      teil.vonHand.textContent = auf.mobil ? 'Zuklappen' : (o.mobil ? 'Von Hand' : 'Ändern');
      teil.stoppHandy.hidden = !!auf.mobil || istNeu('tug');
      teil.uhrAendern.textContent = auf.uhr ? 'Zuklappen' : 'Ändern';
      teil.uhrAendern.hidden = !!auf.uhr && o.uhr;

      // Ergebnis und Ziffer vom Server
      ergebnisZeichnen(); zifferZeichnen();
      hauptZeichnen();
    }
    /** Der Hauptknopf sagt, was der Klick tut; darunter steht, was er bestätigt (auch die Stürze). */
    function hauptZeichnen() {
      var akte = h.stand().patient.ablegbar, n = offenZahl(), was = geaenderte(), hier = stand.heute, drin = hier && hier.abgelegt;
      var fertig = !n && !speichert && !uhr, normal = akte ? 'Speichern und in die Akte' : 'Speichern', text = normal, satz = '';
      var sturz = stand.zuletzt && a.stuerze === 0 && !istNeu('stuerze') ? 'keine neuen Stürze seit ' + tag0() : '';
      var ohne = akte ? '' : ' Für die Akte den Patienten in T2med öffnen.';
      if (drin && !was.length) { text = 'Steht heute in der Akte'; fertig = false; satz = 'Für eine Korrektur unten etwas ändern.'; }
      else if (drin) { text = akte ? 'Korrektur in die Akte' : 'Korrektur speichern'; satz = 'Geändert: ' + was.join(', ') + '.'; }
      else if (hier && !was.length) satz = 'Heute gespeichert, noch nicht in der Akte.' + ohne;
      else if (n) { text = 'Noch ' + n + ' offen'; satz = 'Offen ist gelb markiert.'; }
      else if (!was.length && stand.zuletzt) {
        text = 'Heute geprüft, alles unverändert';
        satz = ['Barthel ' + punkte(a.alltag), a.tug !== undefined ? messText('tug', a) : 'Gehen nicht möglich (' + a.tug_grund + ')', a.uhr !== undefined ? 'Uhrentest ' + a.uhr : 'Uhrentest nicht möglich (' + a.uhr_grund + ')', sturz || 'Stürze nicht bekannt (' + a.stuerze_grund + ')'].join(' · ') + (ohne ? '.' + ohne : '');
      } else if (stand.zuletzt) satz = 'Neu: ' + was.join(', ') + '. Alles andere geprüft wie am ' + tag0() + (sturz ? ', ' + sturz : '') + '.' + ohne;
      teil.haupt.lastChild.nodeValue = text;
      teil.haupt.disabled = !fertig;
      if (teil.hauptText) teil.hauptText.textContent = satz;
      if (teil.nur) teil.nur.disabled = !fertig;
      if (teil.unten) { teil.unten.textContent = n ? 'Noch ' + n + ' offen' : normal; teil.unten.disabled = !fertig; }
    }
    function symbol(name) { return window.Praxisherz && window.Praxisherz.symbol ? window.Praxisherz.symbol(name) : document.createTextNode(''); }
    function leer(e) { while (e.firstChild) e.removeChild(e.firstChild); return e; }
    function ergebnisZeichnen() {
      var e = leer(teil.ergebnis);
      if (!rechnung) return;
      var t = el('table', 'ge-tabelle'), k = el('tr');
      [''].concat(stand.zuletzt ? [tag0().slice(0, 6)] : [], ['heute']).forEach(function (x) { k.appendChild(el('th', '', x)); });
      t.appendChild(k);
      rechnung.zeilen.forEach(function (z) {
        var r = el('tr'); r.appendChild(el('td', '', z.name));
        if (stand.zuletzt) r.appendChild(el('td', '', z.vorher || '–'));
        var td = el('td'); td.appendChild(el('b', '', z.heute || '–'));
        if (z.diff) { var d = h.tag((z.diff.charAt(0) === '+' ? '↑ ' : '↓ ') + z.diff.slice(1), z.schlechter ? 'warn' : 'ok'); d.title = z.schlechter ? 'schlechter als zuletzt' : 'besser als zuletzt'; td.appendChild(document.createTextNode(' ')); td.appendChild(d); }
        if (z.von && z.heute) td.appendChild(el('small', '', z.name === 'Stürze' ? 'seit ' + z.von : 'bestätigt, vom ' + z.von));
        if (z.stufe && z.heute) td.appendChild(el('small', '', z.stufe));
        r.appendChild(td); t.appendChild(r);
      });
      e.appendChild(t);
    }
    function zifferZeichnen() {
      var e = leer(teil.ziffer), z = rechnung && rechnung.ziffer;
      if (!z) return;
      var k = el('div', 'ge-ziffer-kopf');
      k.appendChild(el('b', '', z.ziffer || 'keine'));
      k.appendChild(h.tag({ja: 'möglich', nein: 'nicht möglich', offen: 'noch offen', info: 'Hinweis'}[z.stand], {ja: 'ok', nein: 'err', offen: 'warn', info: ''}[z.stand]));
      e.appendChild(k); e.appendChild(el('p', '', z.text));
      var ebm = z.stand !== 'info';
      Object.keys(teil.hakenBox).forEach(function (n) { teil.hakenBox[n].hidden = !ebm; });
      (teil.vers || []).forEach(function (c) { c.classList.toggle('on', a.versicherung === c.dataset.vers); });
    }

    /** zu: Der Klick war die Antwort – ist der Block damit fertig, klappt er am Handy zu. feld: gerade benutztes Eingabefeld (behält den Text). */
    function geaendert(zu) {
      var o = offen();
      if (zu) ['alltag', 'mobil', 'uhr'].forEach(function (n) { if (!o[n] && klein() && !warFertig[n]) auf[n] = false; });
      warFertig = {alltag: !o.alltag, mobil: !o.mobil, uhr: !o.uhr};
      merken(); zeichnen(); rechnen();
    }
    var warFertig = {};
    function rechnen() {
      clearTimeout(warten);
      warten = setTimeout(function () {
        var meins = ++lauf;
        h.api('geri-rechnen', {patient: h.patientRef(), antworten: a}).then(function (j) { if (meins !== lauf || !teil.alltag) return; rechnung = j; ergebnisZeichnen(); zifferZeichnen(); })
          .catch(function (e) { if (meins === lauf) h.meldung(e.message, false, ziel); });
      }, 150);
    }
    function speichern(akte) {
      if (speichert || offenZahl()) return;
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
        if (eingaben) { a = eingaben; merken(); }
        var o = offen(); warFertig = {alltag: !o.alltag, mobil: !o.mobil, uhr: !o.uhr};
        bauen();
        if (p.merkbar) { zeichnen(); rechnen(); }
      },
      schliessen: function () { stoppen(); wer = null; teil = {}; ziel.hidden = true; leer(ziel); }
    };
  };
})();
