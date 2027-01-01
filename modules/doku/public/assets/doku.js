/*
 * Modul Doku: Start aus T2med (#launch=…), Aufnahme mit laufendem Hochladen in Teilen, Speichern von Gespräch und Entwurf, Nachsehen bei der KI.
 * Oben der Patient (Patientenwahl der Basis, auch nachträglich zuzuordnen), links die Liste. Ein neues Gespräch legt erst die Aufnahme oder das erste Wort an.
 * Ton bleibt nur im Speicher dieser Seite, bis der Server jeden Teil bestätigt hat.
 */
(function () {
  'use strict';
  var meta = document.querySelector('meta[name="praxisherz-csrf"]');
  var csrf = meta ? meta.content : '', basis = '/doku';
  var id = function (n) { return document.getElementById(n); };
  var melden = function (text, ok) { if (window.Praxisherz && window.Praxisherz.meldung) window.Praxisherz.meldung(text, !!ok, document.querySelector('.seitenkopf')); };

  function senden(pfad, koerper, kopf) {
    var h = {'X-Praxisherz-Csrf': csrf};
    Object.keys(kopf || {}).forEach(function (k) { h[k] = kopf[k]; });
    var roh = koerper instanceof Blob;
    h['Content-Type'] = roh ? 'application/octet-stream' : 'application/json';
    return fetch(basis + pfad, {method: 'POST', credentials: 'same-origin', headers: h, body: roh ? koerper : JSON.stringify(koerper)}).then(function (r) {
      return r.json().catch(function () { return {error: r.status === 200 ? 'Bitte neu anmelden (die Sitzung ist abgelaufen).' : 'Der Server antwortet nicht.', erneut: true}; });
    });
  }

  /** Aufruf aus T2med für die anderen Module dieses Tabs merken (Praxisherz.patient): nur Kontext und Anzeige, nie ein Token. */
  function tabMerken(p) {
    if (!p || !p.kontext) return;
    window.Praxisherz.patient.merken({modul: 'doku', pfad: basis, ref: p.kontext, csrf: csrf, name: p.name, vorname: p.vorname, nachname: p.nachname, geburtsdatum: p.geburtsdatum, nummer: p.nummer, geschlecht: p.geschlecht, gdt: p.gdt});
  }

  // ---- Start aus T2med --------------------------------------------------------------------------------------------------------
  (function () {
    // Musste sich die Person erst anmelden, hat die Anmeldeseite der Basis den Code im Tab gemerkt.
    var h = location.hash || '';
    try { if (!/launch=[0-9a-f]{64}/.test(h)) h = sessionStorage.getItem('praxisherz-launch') || ''; sessionStorage.removeItem('praxisherz-launch'); } catch (e) { /* ohne sessionStorage */ }
    var m = h.match(/launch=([0-9a-f]{64})/);
    if (!m) return;
    history.replaceState(null, '', location.pathname + location.search);
    melden('Patient wird aus T2med geladen …', true);
    var daten = new URLSearchParams();
    daten.set('praxisherz-csrf', csrf);
    daten.set('code', m[1]);
    fetch(basis + '/start-einloesen', {method: 'POST', credentials: 'same-origin', body: daten}).then(function (r) { return r.json(); }).then(function (j) {
      if (j.ziel) {
        tabMerken(j.patient);
        try { if (j.aufnehmen) sessionStorage.setItem('doku-aufnehmen', j.aufnehmen); } catch (e) { /* dann eben mit „Aufnahme starten“ */ }
        location.replace(j.ziel);
      } else melden(j.error || 'Der Start aus T2med ist abgelaufen. Bitte erneut aus T2med öffnen.');
    }).catch(function () { melden('Der Start aus T2med hat nicht geklappt. Bitte erneut versuchen.'); });
  })();

  // ---- Liste links: beim Tippen filtern, jedes Wort muss vorkommen ----------------------------------------------------------------
  var suche = id('gd-suche');
  function filtern() {
    var w = suche.value.trim().toLowerCase().split(/[\s,]+/).filter(Boolean);
    document.querySelectorAll('#gd-liste .vg-zeile').forEach(function (z) { var h = z.dataset.suche || ''; z.hidden = !w.every(function (x) { return h.indexOf(x) >= 0; }); });
  }
  if (suche) suche.addEventListener('input', filtern);

  // ---- Danach zu tun: Punkte für den Empfang ------------------------------------------------------------------------------------------
  var danach = id('gd-danach-form'), danachNeu = id('gd-danach-neu');
  function danachZahl() { return danach.querySelectorAll('input[type=checkbox]:checked').length + (danachNeu.value.trim() ? 1 : 0); }
  function danachKnopf() { var n = danachZahl(); id('gd-danach-geben').lastElementChild.textContent = n === 0 ? 'An den Empfang geben' : (n === 1 ? '1 Aufgabe' : n + ' Aufgaben') + ' an den Empfang geben'; }
  function danachPunkt(t) {
    var l = document.createElement('label'), i = document.createElement('input'), w = document.createElement('span');
    l.className = 'gd-haken'; i.type = 'checkbox'; i.name = 'punkte[]'; i.value = t; i.checked = true; w.textContent = t;
    l.append(i, w);
    id('gd-danach-eigene').appendChild(l);
  }
  /** Vorschläge der KI vom eigenen Server (dort maskiert). Angehaktes, das neue Vorschläge nicht mehr enthalten, steht danach bei den eigenen Punkten. */
  function danachSetzen(html) {
    var k = id('gd-danach-ki');
    if (!k || html === undefined || k.dataset.h === html) return;
    var an = [].map.call(k.querySelectorAll('input:checked'), function (i) { return i.value; });
    k.dataset.h = html;
    k.innerHTML = html;
    var eigene = [].slice.call(id('gd-danach-eigene').querySelectorAll('input')), da = [];
    k.querySelectorAll('input[type=checkbox]').forEach(function (i) {
      da.push(i.value);
      var e = eigene.filter(function (x) { return x.value === i.value; })[0];
      i.checked = an.indexOf(i.value) >= 0 || !!(e && e.checked);
      if (e) e.closest('label').remove();
    });
    an.forEach(function (t) { if (da.indexOf(t) < 0) danachPunkt(t); });
    danachKnopf();
  }
  if (danach) {
    danach.addEventListener('input', danachKnopf);
    danachNeu.addEventListener('keydown', function (ev) {
      // Enter nimmt den Punkt in die Liste, abgeschickt wird nur mit dem Knopf
      if (ev.key !== 'Enter') return;
      ev.preventDefault();
      var t = danachNeu.value.trim();
      if (!t) return;
      danachPunkt(t);
      danachNeu.value = '';
      danachKnopf();
    });
    danach.addEventListener('submit', function (ev) {
      if (!danachZahl()) { ev.preventDefault(); ev.stopPropagation(); melden('Bitte mindestens einen Punkt anhaken oder etwas dazuschreiben.'); }
    });
  }

  // ---- Übertragener Eintrag: auf die Quittung des PCs warten ------------------------------------------------------------------------
  var fertig = document.querySelector('.gd-fertig');
  if (fertig && (fertig.dataset.gdt === '1' || fertig.dataset.danach === '1')) {
    var mal = 0, warten = function () {
      senden('/nachsehen', {s: fertig.dataset.s}, {'X-Praxisherz-Hintergrund': '1'}).then(function (j) {
        if (!j.ok) return;
        danachSetzen(j.danach);
        if (j.gdt_art === 'err' && fertig.dataset.gdt === '1') { location.reload(); return; }       // stand der Fehler schon da, lüde die Seite sonst immer wieder
        var p = id('gd-gdt');
        if (p.textContent !== j.gdt) p.textContent = j.gdt;
        p.className = 'gd-gdt ' + j.gdt_art;
        p.hidden = !j.gdt;
        if ((j.gdt_offen || j.danach_wartet) && ++mal < 60) setTimeout(warten, 5000);
      }).catch(function () { setTimeout(warten, 15000); });
    };
    setTimeout(warten, 2000);
  }

  var seite = id('gd');
  if (!seite) return;
  var s = seite.dataset.s, g = +seite.dataset.g, e = +seite.dataset.e;
  var fenster = Array.prototype.map.call(crypto.getRandomValues(new Uint8Array(8)), function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
  var text = id('gd-text'), felder = [].slice.call(document.querySelectorAll('[data-feld]')), geprueft = id('gd-geprueft'), gesichert = id('gd-gesichert');

  // ---- Gespräch anlegen und Patient zuordnen ----------------------------------------------------------------------------------------
  var aufruf = null, holt = Promise.resolve();       // Aufruf aus T2med zum oben gezeigten Patienten; holt = er kommt gerade aus einem anderen Modul
  var anlegt = null, wahl = null, zuordnet = 0, kette = Promise.resolve();
  function wemSetzen(p) { seite.dataset.p = p; seite.querySelectorAll('input[name=p], input[name=vorher]').forEach(function (i) { i.value = p; }); }
  function zeileSetzen(html) {
    var liste = id('gd-liste');
    if (!html || id('gd-spalte').dataset.b !== 'offen' || liste.dataset.h === html) return;
    liste.dataset.h = html;
    var da = liste.querySelector('[data-id="' + s + '"]');
    if (da) da.outerHTML = html;           // vom eigenen Server, dort maskiert
    else {
      liste.insertAdjacentHTML('afterbegin', html);
      liste.scrollTop = 0;
      id('gd-leer').hidden = true;
      var n = document.querySelector('#gd-spalte .vg-tab.on .n');
      n.textContent = +n.textContent + 1;
      var oben = id('gd-zurliste');
      if (oben) { oben.hidden = false; oben.querySelector('b').textContent = n.textContent; }
    }
    filtern();
  }
  /** Kennung des Gesprächs; auf der Seite „neu“ wird es jetzt angelegt, mit dem oben gewählten Patienten. */
  function sitzung() {
    if (s) return Promise.resolve(s);
    if (anlegt) return anlegt;
    var mit = wahl;
    // Auf den Zugang aus dem anderen Modul höchstens kurz warten: Aufnahme und Text gehen vor
    anlegt = Promise.race([holt, new Promise(function (r) { setTimeout(r, 3000); })]).then(function () {
      mit = wahl;
      var k = mit ? {patient: mit} : {};
      if (mit && aufruf && aufruf.wahl === mit) k.kontext = aufruf.kontext;
      return senden('/neu', k);
    }).then(function (j) {
      if (!j.ok) throw new Error(j.error);
      s = j.s; g = j.g; e = j.e;
      seite.dataset.s = s;
      seite.querySelectorAll('input[name=s]').forEach(function (i) { i.value = s; });
      wemSetzen(j.p);
      danach.dataset.ohne = j.ohne_patient ? '1' : '0';
      history.replaceState(null, '', basis + '/?s=' + s);
      zeileSetzen(j.zeile);
      anlegt = null;
      if (wahl !== mit) zuordnen(wahl);       // inzwischen oben anders gewählt
      return s;
    }).catch(function (x) { anlegt = null; throw x; });
    return anlegt;
  }
  function zuordnen(p) {
    zuordnet++;
    kette = kette.then(function () { return senden('/zuordnen', {s: s, vorher: seite.dataset.p, patient: p, g: g, e: e, fenster: fenster}); }).then(function (j) {
      if (!j.ok) throw new Error(j.error);
      wemSetzen(j.p);
      if (geprueft) geprueft.checked = false;
      zuordnet--;
      uebernehmen(j);
      if (p) melden('Patient zugeordnet.', true);
    }).catch(function (x) {
      zuordnet--;
      // Die Leiste zeigt nie jemanden, der am Gespräch nicht steht
      wahl = null;
      if (p) { window.Praxisherz.patient.vergessen(); karte.neu(); }
      melden(x instanceof TypeError ? 'Keine Verbindung zum Server. Der Patient ist nicht geändert.' : x.message);
    });
  }
  var ziel = id('gd-wahl'), karte = null;
  if (ziel) {
    var neuHier = !s, PH = window.Praxisherz.patient;
    var nurFelder = function (p) { return {nummer: String(p.nummer || ''), vorname: p.vorname || '', nachname: p.nachname || '', geburtsdatum: p.geburtsdatum || ''}; };
    var heraus = function () { wahl = null; if (s) zuordnen(null); };
    karte = window.Praxisherz.patientWahl(ziel, {
      modul: 'doku', csrf: csrf,
      auslassen: function () { return !neuHier || !!s || !!anlegt; },        // einem vorhandenen Gespräch ordnet nur ein Mensch zu, nie der Patient des Tabs
      waehlen: function (p) { wahl = nurFelder(p); if (s) zuordnen(wahl); },
      entfernen: heraus
    });
    // Patient dieses Tabs kam aus T2med (hier oder in einem anderen Modul): für eine neue Aufnahme gleich oben, mit seinem Zugang
    var t = neuHier ? PH.lesen() : null;
    if (t && !t.quelle && t.name && t.geburtsdatum) {
      var worte = t.name.trim().split(/\s+/), nach = t.nachname || worte.pop(), GD_PH = 'gd-ph', gemerkt = null;
      wahl = {nummer: t.nummer, vorname: t.nachname ? t.vorname : worte.join(' '), nachname: nach, geburtsdatum: t.geburtsdatum};
      var weg = window.Praxisherz.patientWeg();
      weg.addEventListener('click', function () { PH.vergessen(); heraus(); karte.neu(); });
      ziel.replaceChildren(window.Praxisherz.patientKarte({name: t.name, nachname: wahl.nachname, vorname: wahl.vorname, info: 'geb. ' + t.geburtsdatum.split('-').reverse().join('.') + (t.nummer ? ' · Nr. ' + t.nummer : ''), t2med: true,
        nummer: t.nummer, geburtsdatum: t.geburtsdatum, akte: !!t.nummer, modul: 'doku', csrf: csrf, klasse: 'ph-wahl-karte', knoepfe: [weg]}));
      try { gemerkt = JSON.parse(sessionStorage.getItem(GD_PH) || 'null'); } catch (x) { /* ohne sessionStorage */ }
      if (t.modul === 'doku') aufruf = {wahl: wahl, kontext: t.ref};
      else if (gemerkt && gemerkt.id === t.id) aufruf = {wahl: wahl, kontext: gemerkt.kontext};
      else {
        var fuer = wahl;
        holt = PH.holen('doku', '').then(function (h) {
          if (!h) return;
          if (h.fehler) { melden(h.fehler, !!h.ersatz); return; }          // die Karte zeigt dann denselben Patienten ohne Zugang
          var daten = new URLSearchParams();
          daten.set('praxisherz-csrf', csrf);
          daten.set('code', h.code);
          daten.set('von', h.von);
          return fetch(basis + '/uebergabe-einloesen', {method: 'POST', credentials: 'same-origin', body: daten}).then(function (r) { return r.json(); }).then(function (j) {
            if (!j.patient) { if (j.error) melden(j.error); return; }
            aufruf = {wahl: fuer, kontext: j.patient.kontext};
            try { sessionStorage.setItem(GD_PH, JSON.stringify({id: h.id, kontext: j.patient.kontext})); } catch (x) { /* ohne sessionStorage */ }
          });
        }).catch(function () { /* Netz: die Patientennummer genügt */ });
      }
    }
  }

  // Schmal: Das Gespräch ist zu, sobald ein Entwurf da ist; breit steht es immer daneben.
  var schmal = window.matchMedia('(max-width: 1300px)'), klappe = id('gd-gespraech');
  function klappen() { klappe.open = !schmal.matches || !felder.some(function (f) { return f.value.trim() !== ''; }); }
  klappen();
  if (schmal.addEventListener) schmal.addEventListener('change', klappen);

  function hoehe(f) { f.style.height = 'auto'; f.style.height = Math.min(600, f.scrollHeight + 4) + 'px'; }
  felder.forEach(hoehe);
  // Die Felder, wie der Server sie zuletzt genannt hat: Beim Speichern zählt nur, was hier geändert wurde. Ein Diktat, das inzwischen dazukam, bleibt.
  var letzte = {};
  felder.forEach(function (f) { letzte[f.dataset.feld] = f.value; });

  // Ein grüner Hauptknopf: ohne Entwurf aufnehmen, sonst übertragen
  function haupt() {
    var leer = !felder.some(function (f) { return f.value.trim() !== ''; });
    [['gd-start', leer], ['gd-senden', !leer]].forEach(function (x) { var k = id(x[0]); if (k) { k.classList.toggle('primary', x[1]); k.classList.toggle('secondary', !x[1]); } });
  }

  // ---- Speichern (ein Datenweg für Gespräch und Entwurf) ----------------------------------------------------------------------------
  var offenText = false, offenFelder = false, uhr = 0, unterwegs = null, konflikt = false;
  function stand(t) { gesichert.textContent = t; }
  function speichern() {
    clearTimeout(uhr);
    if (unterwegs) return unterwegs.then(speichern);
    if (konflikt || (!offenText && !offenFelder)) return Promise.resolve(!konflikt);
    var k = {fenster: fenster}, mitText = offenText, mitFeldern = offenFelder;
    if (mitText) k.gespraech = text.value;
    if (mitFeldern) { k.felder = {}; felder.forEach(function (f) { k.felder[f.dataset.feld] = f.value; }); k.vorher = letzte; }
    offenText = offenFelder = false;
    stand('Speichert …');
    unterwegs = sitzung().then(function () { k.s = s; k.g = g; k.e = e; return senden('/speichern', k); }).then(function (j) {
      if (j.ok) { if (mitFeldern) letzte = k.felder; uebernehmen(j, mitText, mitFeldern); stand('Gespeichert'); return true; }
      offenText = offenText || mitText; offenFelder = offenFelder || mitFeldern;
      if (j.konflikt) konflikt = true;
      if (!j.konflikt && j.erneut) uhr = setTimeout(speichern, 5000);
      stand('Nicht gespeichert');
      melden(j.error);
      return false;
    }, function () {
      offenText = offenText || mitText; offenFelder = offenFelder || mitFeldern;
      stand('Nicht gespeichert, neuer Versuch …');
      uhr = setTimeout(speichern, 5000);
      return false;
    });
    unterwegs.then(function () { unterwegs = null; });
    return unterwegs;
  }
  function bald() { stand(''); clearTimeout(uhr); uhr = setTimeout(speichern, 900); }
  text.addEventListener('input', function () { offenText = true; bald(); });
  felder.forEach(function (f) { f.addEventListener('input', function () { offenFelder = true; if (geprueft) geprueft.checked = false; hoehe(f); haupt(); bald(); }); });

  /** Stand vom Server in die Seite; was gerade getippt wird, bleibt. eigenText, eigeneFelder: Diese Fassung hat die Seite eben selbst gespeichert. */
  function uebernehmen(j, eigenText, eigeneFelder) {
    if (j.fertig) { location.reload(); return; }
    // An anderer Stelle anders zugeordnet: neu laden, sobald hier nichts mehr offen ist
    if (j.p !== seite.dataset.p && !zuordnet && !laeuft && !offeneAbschnitte && !offenText && !offenFelder && !danachZahl()) { location.reload(); return; }
    if (j.p === seite.dataset.p) zeileSetzen(j.zeile);
    if (j.gespraech !== undefined && !offenText && !eigenText) text.value = j.gespraech;
    if (!offenText || eigenText) g = j.g;
    if (j.entwurf && !offenFelder) {
      letzte = j.entwurf;
      // Eben selbst gespeichert: Leerzeichen am Ende, die der Server weglässt, sind keine Änderung
      var neu = !eigeneFelder;
      felder.forEach(function (f) { var w = j.entwurf[f.dataset.feld] || ''; if (f.value !== w && !(eigeneFelder && f.value.trim() === w)) { f.value = w; hoehe(f); neu = true; } });
      if (geprueft && neu) geprueft.checked = false;
      klappen();
      haupt();
    }
    // Kam inzwischen etwas dazu und hier wird schon weitergetippt: alte Nummer behalten, dann führt der Server beides zusammen
    if (!offenFelder || (eigeneFelder && !j.entwurf)) e = j.e;
    id('gd-enr').value = e;
    text.readOnly = j.fest || !!(laeuft && !insFeld(laeuft.ziel));
    danachSetzen(j.danach);
    danach.dataset.ohne = j.ohne_patient ? '1' : '0';
    felder.forEach(function (f) { var n = f.dataset.feld; if (!(laeuft && laeuft.ziel === n) && !(offeneZiele[n] && !j.diktat[n])) diktatText(n, j.diktat[n] || ''); });
    id('gd-ohne').hidden = !j.ohne;
    felder.forEach(function (f) { var z = id('gd-z-' + f.dataset.feld), t = j.zahlen[f.dataset.feld] || ''; z.textContent = t; z.hidden = !t; });
    if (id('gd-lage') && id('gd-lage').dataset.h !== j.lage) { id('gd-lage').innerHTML = j.lage; id('gd-lage').dataset.h = j.lage; }     // vom eigenen Server, dort maskiert
    if (id('gd-neu').dataset.h !== j.neu) { id('gd-neu').innerHTML = j.neu; id('gd-neu').dataset.h = j.neu; }
    var grund = id('gd-grund');
    if (grund) { grund.textContent = laeuft ? ERST : j.grund; grund.hidden = !grund.textContent; }
    if (j.wartet) nachsehen();
  }

  var nachUhr = 0;
  function nachsehen() {
    if (nachUhr) return;
    nachUhr = setTimeout(function () {
      nachUhr = 0;
      if (offenText || offenFelder || unterwegs) { nachsehen(); return; }
      senden('/nachsehen', {s: s, g: g, e: e, fenster: fenster}, {'X-Praxisherz-Hintergrund': '1'}).then(function (j) { if (j.ok) uebernehmen(j); else if (j.erneut) nachsehen(); }).catch(nachsehen);
    }, 3000);
  }
  if (seite.dataset.wartet === '1') nachsehen();

  // Formulare (Neu zusammenfassen, Übertragen …) erst abschicken, wenn alles gespeichert ist
  var darf = false, ERST_GEBEN = 'Unter „Danach zu tun“ ist noch etwas angehakt. Bitte erst an den Empfang geben oder abwählen.';
  seite.addEventListener('submit', function (ev) {
    var f = ev.target;
    if (!f.querySelector('[name=aktion]')) return;             // Formulare der Patientenleiste
    if (zuordnet) { ev.preventDefault(); melden('Der Patient wird gerade zugeordnet. Bitte gleich noch einmal.'); return; }
    if (laeuft) { ev.preventDefault(); melden(ZUERST()); return; }
    if (f !== danach && danachZahl() && f.querySelector('[name=aktion]').value !== 'loeschen') { ev.preventDefault(); melden(ERST_GEBEN); id('gd-danach-geben').focus(); return; }
    if (f === danach) {
      if (s ? danach.dataset.ohne === '1' : !wahl) { ev.preventDefault(); melden('Noch ohne Patient: Bitte oben den Patienten wählen, dann die Aufgaben weitergeben.'); return; }
      if (!s) { ev.preventDefault(); sitzung().then(function () { f.requestSubmit(); }).catch(function (x) { melden(x instanceof TypeError ? 'Keine Verbindung zum Server.' : x.message); }); return; }
    }
    if (f.id === 'gd-akte' && !darf) {
      var grund = id('gd-grund').textContent;
      if (grund && !offenFelder && !offenText) { ev.preventDefault(); melden(grund); return; }
      if (geprueft && !geprueft.checked) { ev.preventDefault(); melden('Bitte zuerst bestätigen, dass Sie den Entwurf mit dem Gespräch verglichen haben.'); geprueft.focus(); return; }
    }
    if (darf || (!offenText && !offenFelder && !unterwegs)) { darf = true; return; }
    ev.preventDefault();
    var war = geprueft && geprueft.checked;
    speichern().then(function (ok) {
      if (!ok || offenText || offenFelder) return;
      if (geprueft) geprueft.checked = war;
      var nr = f.querySelector('[name=e_nr]');
      if (nr) nr.value = e;
      darf = true;
      if (f.requestSubmit) f.requestSubmit(); else f.submit();
    });
  });

  // Anderes Gespräch oder „+“: erst speichern, eine laufende Aufnahme nie verlassen
  id('gd-spalte').addEventListener('click', function (ev) {
    var a = ev.target.closest('a[href]');
    if (!a || ev.ctrlKey || ev.metaKey || ev.shiftKey) return;
    if (laeuft || offeneAbschnitte > 0) { ev.preventDefault(); melden(laeuft ? ZUERST() : 'Die Aufnahme wird noch gespeichert. Bitte einen Augenblick.'); return; }
    if (danachZahl()) { ev.preventDefault(); melden(ERST_GEBEN); id('gd-danach-geben').focus(); return; }
    if (!offenText && !offenFelder && !unterwegs && !zuordnet) return;
    ev.preventDefault();
    kette.then(speichern).then(function (ok) { if (ok) location.href = a.href; });
  });

  // ---- Aufnahme ---------------------------------------------------------------------------------------------------------------------
  var ABSCHNITT = 20 * 60 * 1000, ALLE = 5000, BITRATE = 32000;
  var start = id('gd-start'), laeuft = null, strom = null, beginnt = false;
  var ERST = 'Erst die Aufnahme beenden und den Text abwarten.';
  function ZUERST() { return laeuft && laeuft.ziel ? 'Bitte zuerst das Diktat beenden.' : 'Bitte zuerst die Aufnahme beenden.'; }
  /** Diktat direkt in ein Feld des Entwurfs? Sonst: '' = Gespräch, 'diktat' = unter das Gespräch. */
  function insFeld(ziel) { return !!ziel && ziel !== 'diktat'; }
  function diktatText(feld, t, rot) {
    var p = id('gd-d-' + feld);
    if (p.dataset.t === t) return;
    p.dataset.t = t;
    p.textContent = t;
    if (rot) { var x = document.createElement('span'); x.className = 'gd-punkt'; x.setAttribute('aria-hidden', 'true'); p.prepend(x); }
    p.hidden = !t;
  }
  function feldKnopf(ziel) { return document.querySelector('[data-diktat="' + ziel + '"]'); }
  function tonfehler(t) { var p = id('gd-tonfehler'); p.textContent = t || ''; p.hidden = !t; }

  /** Ein Abschnitt: eigener Rekorder, eigene Datei auf dem Server. Teile gehen der Reihe nach hinaus, bis jeder bestätigt ist. */
  function Abschnitt(nr, rekorder) {
    var a = this;
    a.nr = nr; a.rekorder = rekorder; a.stuecke = []; a.von = 0; a.ganz = 0; a.zu = false; a.laeuftHoch = false; a.fertig = null;
    rekorder.ondataavailable = function (ev) { if (ev.data && ev.data.size) { a.stuecke.push(ev.data); a.ganz += ev.data.size; a.hoch(); } };
    rekorder.onstop = function () { a.zu = true; a.hoch(); };
    rekorder.onerror = function () { tonfehler('Die Aufnahme ist abgebrochen. Was bis dahin aufgenommen ist, wird gespeichert.'); beenden(); };
  }
  Abschnitt.prototype.hoch = function () {
    var a = this;
    if (a.laeuftHoch) return;
    if (!a.stuecke.length) { if (a.zu) a.ende(); return; }
    a.laeuftHoch = true;
    // Nur ganze Stücke, höchstens 2 MB je Anfrage
    var n = 0, l = 0;
    while (n < a.stuecke.length && (n === 0 || l + a.stuecke[n].size <= 2097152)) l += a.stuecke[n++].size;
    senden('/aufnahme-teil', new Blob(a.stuecke.slice(0, n)), {'X-Doku-S': s, 'X-Doku-Nr': String(a.nr), 'X-Doku-Von': String(a.von)}).then(function (j) {
      a.laeuftHoch = false;
      if (j.ok && j.da >= a.von + l) { a.von += l; a.stuecke.splice(0, n); netz(''); a.hoch(); return; }
      if (j.ok && j.da > a.von) { var rest = new Blob(a.stuecke.slice(0, n)).slice(j.da - a.von); a.stuecke.splice(0, n, rest); a.von = j.da; a.hoch(); return; }
      if (j.ok || j.erneut) { spaeter(); return; }
      a.kaputt = true; a.stuecke = [];
      zu(a);
      if (insFeld(a.ziel)) diktatText(a.ziel, '');
      tonfehler(j.error);
      if (laeuft) beenden();
      if (a.fertig) a.fertig();
    }, function () { a.laeuftHoch = false; spaeter(); });
    function spaeter() { netz('Keine Verbindung zum Server. Die Aufnahme läuft weiter und wird nachgereicht; bitte dieses Fenster offen lassen.'); setTimeout(function () { a.hoch(); }, 4000); }
  };
  Abschnitt.prototype.ende = function () {
    var a = this;
    if (a.kaputt || a.beendet) return;
    a.beendet = true;
    senden('/aufnahme-ende', {s: s, nr: a.nr, laenge: a.ganz, g: g, e: e, fenster: fenster}).then(function (j) {
      if (!j.ok && j.erneut) { a.beendet = false; setTimeout(function () { a.ende(); }, 4000); return; }
      zu(a);
      if (j.ok) uebernehmen(j); else { tonfehler(j.error); if (insFeld(a.ziel)) diktatText(a.ziel, ''); }
      if (a.fertig) a.fertig();
    }, function () { a.beendet = false; netz('Keine Verbindung zum Server. Bitte dieses Fenster offen lassen.'); setTimeout(function () { a.ende(); }, 4000); });
  };
  // Abschnitte, die noch nicht ganz auf dem Server sind: alle zusammen und je Feld
  var offeneAbschnitte = 0, offeneZiele = {}, netzText = '';
  function zu(a) { offeneAbschnitte--; offeneZiele[a.ziel]--; }
  function netz(t) { if (t === netzText) return; netzText = t; tonfehler(t); }

  function format() {
    var l = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/ogg;codecs=opus', 'audio/webm'];
    for (var i = 0; i < l.length; i++) if (window.MediaRecorder && MediaRecorder.isTypeSupported(l[i])) return l[i];
    return '';
  }

  function neuerAbschnitt(ziel) {
    var ja = id('gd-ja');
    return senden('/aufnahme-start', {s: s, fenster: fenster, ziel: ziel, einverstanden: !!(ja && ja.checked)}).then(function (j) {
      if (!j.ok) throw new Error(j.error);
      var a = new Abschnitt(j.nr, new MediaRecorder(strom, {mimeType: format(), audioBitsPerSecond: BITRATE}));
      a.ziel = ziel;
      offeneAbschnitte++;
      offeneZiele[ziel] = (offeneZiele[ziel] || 0) + 1;
      a.rekorder.start(ALLE);
      return a;
    });
  }

  function mikrofone() {
    navigator.mediaDevices.enumerateDevices().then(function (l) {
      l = l.filter(function (d) { return d.kind === 'audioinput' && d.label; });
      var w = id('gd-mikrowahl');
      if (l.length < 2) return;
      var vor = ''; try { vor = localStorage.getItem('doku-mikrofon') || ''; } catch (x) { /* ohne localStorage */ }
      w.textContent = '';
      l.forEach(function (d) { var o = document.createElement('option'); o.value = d.deviceId; o.textContent = d.label; o.selected = d.deviceId === vor; w.appendChild(o); });
      id('gd-mikro').hidden = false;
    }).catch(function () { /* Auswahl fehlt dann */ });
  }
  if (id('gd-mikrowahl')) {
    id('gd-mikrowahl').addEventListener('change', function () { try { localStorage.setItem('doku-mikrofon', this.value); } catch (x) { /* ohne localStorage */ } });
    if (navigator.mediaDevices && navigator.mediaDevices.enumerateDevices) mikrofone();       // Namen gibt es erst nach der ersten Erlaubnis
  }

  function beginnen(ziel) {
    if (laeuft) return;
    var knopf = insFeld(ziel) ? feldKnopf(ziel) : ziel ? id('gd-diktat') : start;
    tonfehler('');
    var ja = id('gd-ja');
    if (!ziel && ja && !ja.checked) { tonfehler('Bitte zuerst bestätigen, dass alle im Raum einverstanden sind.'); ja.focus(); return; }
    if (!navigator.mediaDevices || !window.MediaRecorder || !format()) { tonfehler('Dieser Browser kann nicht aufnehmen. Bitte Edge, Chrome, Firefox oder Safari in einer aktuellen Fassung benutzen.'); return; }
    if (beginnt) return;
    beginnt = true;
    knopf.setAttribute('aria-busy', 'true');
    var wahl = ''; try { wahl = localStorage.getItem('doku-mikrofon') || ''; } catch (x) { /* ohne localStorage */ }
    speichern().then(function () {
      return navigator.mediaDevices.getUserMedia({audio: Object.assign({channelCount: 1, echoCancellation: false, noiseSuppression: true, autoGainControl: true}, wahl ? {deviceId: {ideal: wahl}} : {})});
    }).then(function (st) {
      strom = st;
      return sitzung().then(function () { return neuerAbschnitt(ziel); });
    }).then(function (a) {
      laeuft = {a: a, ziel: ziel, seit: Date.now(), vorher: 0, pause: false, abschnitt: Date.now(), still: Date.now()};
      strom.getAudioTracks()[0].onended = function () { if (laeuft) { tonfehler('Das Mikrofon wurde getrennt. Was bis dahin aufgenommen ist, wird gespeichert.'); beenden(); } };
      zeigen(true, ziel);
      pegel();
      takt();
      mikrofone();
      if (navigator.wakeLock) navigator.wakeLock.request('screen').then(function (l) { if (laeuft) laeuft.wach = l; else l.release(); }).catch(function () { /* Bildschirm darf ausgehen */ });
    }).catch(function (x) {
      loslassen();
      tonfehler(x && x.name === 'NotAllowedError' ? 'Der Browser darf das Mikrofon nicht benutzen. Bitte in der Adresszeile oder in den Einstellungen des Systems erlauben.'
        : x && (x.name === 'NotFoundError' || x.name === 'NotReadableError') ? 'Kein Mikrofon gefunden oder ein anderes Programm benutzt es gerade.' : (x && x.message) || 'Die Aufnahme ließ sich nicht starten.');
    }).then(function () { beginnt = false; knopf.removeAttribute('aria-busy'); });
  }
  function loslassen() { if (strom) strom.getTracks().forEach(function (t) { t.onended = null; t.stop(); }); strom = null; }

  /** Bedienung zu einer Aufnahme bzw. einem Diktat (Ziel) zeigen oder wieder wegnehmen. */
  function zeigen(an, ziel) {
    if (insFeld(ziel)) {
      var k = feldKnopf(ziel), was = k.getAttribute('title').replace(/ beenden$/, '').replace(/ diktieren$/, '').replace(/^Diktat /, '');
      k.classList.toggle('haupt', an);
      k.setAttribute('aria-pressed', an ? 'true' : 'false');
      k.title = an ? 'Diktat ' + was + ' beenden' : was + ' diktieren';
      k.setAttribute('aria-label', k.title);
      diktatText(ziel, an ? 'Diktat läuft. Noch einmal klicken beendet es.' : 'Das Diktat wird gespeichert …', an);
    } else {
      id('gd-vor').hidden = an;
      id('gd-laeuft').hidden = !an;
      id('gd-wort').textContent = ziel ? 'Diktat läuft' : 'Aufnahme läuft';
      id('gd-ende').textContent = ziel ? 'Diktat beenden' : 'Aufnahme beenden';
      if (an) { text.readOnly = true; id('gd-ende').focus(); }
    }
    var grund = id('gd-grund');
    if (an && grund) { grund.textContent = ERST; grund.hidden = false; }
  }
  function dauer() { return laeuft.vorher + (laeuft.pause ? 0 : Date.now() - laeuft.seit); }
  function takt() {
    if (!laeuft) return;
    var t = Math.floor(dauer() / 1000);
    id('gd-uhr').textContent = Math.floor(t / 60) + ':' + ('0' + t % 60).slice(-2);
    if (insFeld(laeuft.ziel)) id('gd-d-' + laeuft.ziel).lastChild.textContent = 'Diktat läuft, ' + id('gd-uhr').textContent + '. Noch einmal klicken beendet es.';
    // Lange Gespräche: nahtlos eine neue Aufnahme beginnen, weil Anbieter nur begrenzte Längen annehmen
    if (!laeuft.pause && !laeuft.wechsel && Date.now() - laeuft.abschnitt > ABSCHNITT) {
      var l = laeuft; l.wechsel = true;
      neuerAbschnitt(l.ziel).then(function (a) {
        var alt = l.a; l.a = a; l.abschnitt = Date.now(); l.wechsel = false;
        alt.rekorder.stop();
        if (laeuft !== l) a.rekorder.stop();
      }).catch(function () { l.abschnitt += 60000; l.wechsel = false; });
    }
    setTimeout(takt, 500);
  }
  function pegel() {
    var K = window.AudioContext || window.webkitAudioContext;
    if (!K) return;
    var k = new K(), q = k.createMediaStreamSource(strom), m = k.createAnalyser(), d = new Uint8Array(512);
    m.fftSize = 512; q.connect(m);
    var l = laeuft;
    document.addEventListener('pointerdown', function () { if (k.state === 'suspended') k.resume(); }, {once: true});
    (function mess() {
      if (laeuft !== l) { k.close(); return; }
      m.getByteTimeDomainData(d);
      var h = 0;
      for (var i = 0; i < d.length; i++) h = Math.max(h, Math.abs(d[i] - 128));
      id('gd-pegel').value = l.pause ? 0 : Math.min(100, h * 1.6);
      // Ohne Klick auf der Seite misst der Browser noch nicht; aufgenommen wird trotzdem
      id('gd-pegel').hidden = k.state !== 'running';
      if (h > 2 || l.pause || k.state !== 'running') { l.still = Date.now(); if (l.stumm) { l.stumm = false; tonfehler(''); } }
      else if (!l.stumm && Date.now() - l.still > 10000 && k.state === 'running') { l.stumm = true; tonfehler('Vom Mikrofon kommt kein Ton. Ist es stumm geschaltet?'); }
      setTimeout(mess, 120);
    })();
  }

  function pause() {
    if (!laeuft || laeuft.wechsel) return;
    var an = !laeuft.pause;
    if (an) { laeuft.vorher = dauer(); laeuft.a.rekorder.pause(); } else { laeuft.seit = Date.now(); laeuft.a.rekorder.resume(); }
    laeuft.pause = an;
    id('gd-laeuft').classList.toggle('gd-pausiert', an);
    id('gd-wort').textContent = an ? 'Pause, es wird nichts aufgenommen' : laeuft.ziel ? 'Diktat läuft' : 'Aufnahme läuft';
    id('gd-pause').textContent = an ? 'Weiter aufnehmen' : 'Pause';
  }

  function beenden() {
    if (!laeuft) return;
    var l = laeuft, ja = id('gd-ja');
    laeuft = null;
    if (l.wach) l.wach.release();
    if (l.a.rekorder.state !== 'inactive') l.a.rekorder.stop();
    loslassen();
    zeigen(false, l.ziel);
    id('gd-laeuft').classList.remove('gd-pausiert');
    id('gd-pause').textContent = 'Pause';
    if (insFeld(l.ziel)) return;
    if (ja && !l.ziel) { var p = document.createElement('p'); p.className = 'gd-klein'; p.textContent = 'Einverständnis bestätigt.'; ja.closest('label').replaceWith(p); }
    if (!l.ziel) start.lastElementChild.textContent = 'Aufnahme fortsetzen';
    if (!id('gd-lage').textContent) id('gd-lage').innerHTML = '<p class="gd-wartet">' + (l.ziel ? 'Das Diktat' : 'Die Aufnahme') + ' wird gespeichert …</p>';
  }

  if (start) {
    var frei = function (ziel) { if (laeuft && insFeld(laeuft.ziel)) beenden(); beginnen(ziel); };       // ein Diktat endet, wenn das nächste beginnt
    start.addEventListener('click', function () { frei(''); });
    id('gd-diktat').addEventListener('click', function () { frei('diktat'); });
    document.querySelectorAll('[data-diktat]').forEach(function (k) {
      k.addEventListener('click', function () {
        var z = k.dataset.diktat;
        if (laeuft && laeuft.ziel === z) { beenden(); return; }
        if (laeuft && !insFeld(laeuft.ziel)) { melden(ZUERST()); return; }
        frei(z);
      });
    });
    id('gd-ende').addEventListener('click', beenden);
    id('gd-pause').addEventListener('click', pause);
  }
  // Gerade aus T2med aufgerufen und so eingestellt: einmal von selbst aufnehmen, mit Haken erst, wenn er gesetzt ist. Neu laden beginnt nichts.
  (function () {
    var gleich = '';
    try { gleich = sessionStorage.getItem('doku-aufnehmen') || ''; sessionStorage.removeItem('doku-aufnehmen'); } catch (x) { /* ohne sessionStorage */ }
    if (!start || !s || gleich !== s) return;
    var ja = id('gd-ja');
    if (!ja) { beginnen(''); return; }
    ja.nextElementSibling.insertAdjacentHTML('beforeend', ' <strong id="gd-gleich">Mit dem Haken beginnt die Aufnahme.</strong>');
    ja.focus();
    ja.addEventListener('change', function () { if (!ja.checked || laeuft) return; id('gd-gleich').remove(); beginnen(''); }, {once: true});
  })();
  window.addEventListener('beforeunload', function (ev) { if (laeuft || offeneAbschnitte > 0 || (!darf && (offenText || offenFelder || danachZahl()))) { ev.preventDefault(); ev.returnValue = ''; } });
})();
