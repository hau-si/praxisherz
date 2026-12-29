/*
 * Modul Doku: Start aus T2med (#launch=…), Aufnahme mit laufendem Hochladen in Teilen, Speichern von Gespräch und Entwurf, Nachsehen bei der KI.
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
      if (j.ziel) location.replace(j.ziel); else melden(j.error || 'Der Start aus T2med ist abgelaufen. Bitte erneut aus T2med öffnen.');
    }).catch(function () { melden('Der Start aus T2med hat nicht geklappt. Bitte erneut versuchen.'); });
  })();

  // ---- Übertragener Eintrag: auf die Quittung des PCs warten ------------------------------------------------------------------------
  var fertig = document.querySelector('.gd-fertig');
  if (fertig && fertig.dataset.gdt === '1') {
    var mal = 0, warten = function () {
      senden('/nachsehen', {s: fertig.dataset.s}, {'X-Praxisherz-Hintergrund': '1'}).then(function (j) {
        if (!j.ok) return;
        if (j.gdt_art === 'err') { location.reload(); return; }
        var p = id('gd-gdt');
        if (p.textContent !== j.gdt) p.textContent = j.gdt;
        p.className = 'gd-gdt ' + j.gdt_art;
        p.hidden = !j.gdt;
        if (j.gdt_offen && ++mal < 60) setTimeout(warten, 5000);
      }).catch(function () { setTimeout(warten, 15000); });
    };
    setTimeout(warten, 2000);
  }

  var seite = id('gd');
  if (!seite) return;
  var s = seite.dataset.s, g = +seite.dataset.g, e = +seite.dataset.e;
  var fenster = Array.prototype.map.call(crypto.getRandomValues(new Uint8Array(8)), function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
  var text = id('gd-text'), felder = [].slice.call(document.querySelectorAll('[data-feld]')), geprueft = id('gd-geprueft'), gesichert = id('gd-gesichert');

  // Schmal: Das Gespräch ist zu, sobald ein Entwurf da ist; breit steht es immer daneben.
  var schmal = window.matchMedia('(max-width: 1000px)'), klappe = id('gd-gespraech');
  function klappen() { klappe.open = !schmal.matches || !felder.some(function (f) { return f.value.trim() !== ''; }); }
  klappen();
  if (schmal.addEventListener) schmal.addEventListener('change', klappen);

  function hoehe(f) { f.style.height = 'auto'; f.style.height = Math.min(600, f.scrollHeight + 4) + 'px'; }
  felder.forEach(hoehe);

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
    var k = {s: s, g: g, e: e, fenster: fenster}, mitText = offenText, mitFeldern = offenFelder;
    if (mitText) k.gespraech = text.value;
    if (mitFeldern) { k.felder = {}; felder.forEach(function (f) { k.felder[f.dataset.feld] = f.value; }); }
    offenText = offenFelder = false;
    stand('Speichert …');
    unterwegs = senden('/speichern', k).then(function (j) {
      if (j.ok) { uebernehmen(j, mitText, mitFeldern); stand('Gespeichert'); return true; }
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
    if (j.gespraech !== undefined && !offenText && !eigenText) text.value = j.gespraech;
    if (!offenText || eigenText) g = j.g;
    if (j.entwurf && !offenFelder && !eigeneFelder) {
      felder.forEach(function (f) { f.value = j.entwurf[f.dataset.feld] || ''; hoehe(f); });
      if (geprueft) geprueft.checked = false;
      klappen();
      haupt();
    }
    if (!offenFelder || eigeneFelder) e = j.e;
    id('gd-enr').value = e;
    text.readOnly = j.fest || !!laeuft;
    id('gd-ohne').hidden = !j.ohne;
    felder.forEach(function (f) { var z = id('gd-z-' + f.dataset.feld), t = j.zahlen[f.dataset.feld] || ''; z.textContent = t; z.hidden = !t; });
    if (id('gd-lage') && id('gd-lage').dataset.h !== j.lage) { id('gd-lage').innerHTML = j.lage; id('gd-lage').dataset.h = j.lage; }     // vom eigenen Server, dort maskiert
    if (id('gd-neu').dataset.h !== j.neu) { id('gd-neu').innerHTML = j.neu; id('gd-neu').dataset.h = j.neu; }
    var grund = id('gd-grund');
    if (grund) { grund.textContent = laeuft ? 'Erst die Aufnahme beenden und den Text abwarten.' : j.grund; grund.hidden = !grund.textContent; }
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
  var darf = false;
  seite.addEventListener('submit', function (ev) {
    var f = ev.target;
    if (laeuft) { ev.preventDefault(); melden('Bitte zuerst die Aufnahme beenden.'); return; }
    if (f.id === 'gd-akte' && !darf) {
      var grund = id('gd-grund').textContent;
      if (grund && !offenFelder && !offenText) { ev.preventDefault(); melden(grund); return; }
      if (!geprueft.checked) { ev.preventDefault(); melden('Bitte zuerst bestätigen, dass Sie den Entwurf mit dem Gespräch verglichen haben.'); geprueft.focus(); return; }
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

  // ---- Aufnahme ---------------------------------------------------------------------------------------------------------------------
  var ABSCHNITT = 20 * 60 * 1000, ALLE = 5000, BITRATE = 32000;
  var start = id('gd-start'), laeuft = null, strom = null, bereit = false;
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
      offeneAbschnitte--;
      if (j.ok) uebernehmen(j); else tonfehler(j.error);
      if (a.fertig) a.fertig();
    }, function () { a.beendet = false; netz('Keine Verbindung zum Server. Bitte dieses Fenster offen lassen.'); setTimeout(function () { a.ende(); }, 4000); });
  };
  var offeneAbschnitte = 0, netzText = '';
  function netz(t) { if (t === netzText) return; netzText = t; tonfehler(t); }

  function format() {
    var l = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/ogg;codecs=opus', 'audio/webm'];
    for (var i = 0; i < l.length; i++) if (window.MediaRecorder && MediaRecorder.isTypeSupported(l[i])) return l[i];
    return '';
  }

  function neuerAbschnitt() {
    var ja = id('gd-ja');
    return senden('/aufnahme-start', {s: s, fenster: fenster, einverstanden: !!(ja && ja.checked)}).then(function (j) {
      if (!j.ok) throw new Error(j.error);
      var a = new Abschnitt(j.nr, new MediaRecorder(strom, {mimeType: format(), audioBitsPerSecond: BITRATE}));
      offeneAbschnitte++;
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

  function beginnen() {
    tonfehler('');
    var ja = id('gd-ja');
    if (ja && !ja.checked) { tonfehler('Bitte zuerst bestätigen, dass alle im Raum einverstanden sind.'); ja.focus(); return; }
    if (!navigator.mediaDevices || !window.MediaRecorder || !format()) { tonfehler('Dieser Browser kann nicht aufnehmen. Bitte Edge, Chrome, Firefox oder Safari in einer aktuellen Fassung benutzen.'); return; }
    if (start.getAttribute('aria-busy') === 'true') return;
    start.setAttribute('aria-busy', 'true');
    var wahl = ''; try { wahl = localStorage.getItem('doku-mikrofon') || ''; } catch (x) { /* ohne localStorage */ }
    speichern().then(function () {
      return navigator.mediaDevices.getUserMedia({audio: Object.assign({channelCount: 1, echoCancellation: false, noiseSuppression: true, autoGainControl: true}, wahl ? {deviceId: {ideal: wahl}} : {})});
    }).then(function (st) {
      strom = st;
      return neuerAbschnitt();
    }).then(function (a) {
      laeuft = {a: a, seit: Date.now(), vorher: 0, pause: false, abschnitt: Date.now(), still: Date.now()};
      strom.getAudioTracks()[0].onended = function () { if (laeuft) { tonfehler('Das Mikrofon wurde getrennt. Was bis dahin aufgenommen ist, wird gespeichert.'); beenden(); } };
      zeigen(true);
      pegel();
      takt();
      mikrofone();
      if (navigator.wakeLock) navigator.wakeLock.request('screen').then(function (l) { if (laeuft) laeuft.wach = l; else l.release(); }).catch(function () { /* Bildschirm darf ausgehen */ });
    }).catch(function (x) {
      loslassen();
      tonfehler(x && x.name === 'NotAllowedError' ? 'Der Browser darf das Mikrofon nicht benutzen. Bitte in der Adresszeile oder in den Einstellungen des Systems erlauben.'
        : x && (x.name === 'NotFoundError' || x.name === 'NotReadableError') ? 'Kein Mikrofon gefunden oder ein anderes Programm benutzt es gerade.' : (x && x.message) || 'Die Aufnahme ließ sich nicht starten.');
    }).then(function () { start.removeAttribute('aria-busy'); });
  }
  function loslassen() { if (strom) strom.getTracks().forEach(function (t) { t.onended = null; t.stop(); }); strom = null; }

  function zeigen(an) {
    id('gd-vor').hidden = an;
    id('gd-laeuft').hidden = !an;
    if (an) { text.readOnly = true; id('gd-ende').focus(); }
    var grund = id('gd-grund');
    if (an && grund) { grund.textContent = 'Erst die Aufnahme beenden und den Text abwarten.'; grund.hidden = false; }
  }
  function dauer() { return laeuft.vorher + (laeuft.pause ? 0 : Date.now() - laeuft.seit); }
  function takt() {
    if (!laeuft) return;
    var t = Math.floor(dauer() / 1000);
    id('gd-uhr').textContent = Math.floor(t / 60) + ':' + ('0' + t % 60).slice(-2);
    // Lange Gespräche: nahtlos eine neue Aufnahme beginnen, weil Anbieter nur begrenzte Längen annehmen
    if (!laeuft.pause && !laeuft.wechsel && Date.now() - laeuft.abschnitt > ABSCHNITT) {
      var l = laeuft; l.wechsel = true;
      neuerAbschnitt().then(function (a) {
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
    (function mess() {
      if (laeuft !== l) { k.close(); return; }
      m.getByteTimeDomainData(d);
      var h = 0;
      for (var i = 0; i < d.length; i++) h = Math.max(h, Math.abs(d[i] - 128));
      id('gd-pegel').value = l.pause ? 0 : Math.min(100, h * 1.6);
      if (h > 2 || l.pause) { l.still = Date.now(); if (l.stumm) { l.stumm = false; tonfehler(''); } }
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
    id('gd-wort').textContent = an ? 'Pause, es wird nichts aufgenommen' : 'Aufnahme läuft';
    id('gd-pause').textContent = an ? 'Weiter aufnehmen' : 'Pause';
  }

  function beenden() {
    if (!laeuft) return;
    var l = laeuft, ja = id('gd-ja');
    laeuft = null;
    if (l.wach) l.wach.release();
    if (l.a.rekorder.state !== 'inactive') l.a.rekorder.stop();
    loslassen();
    zeigen(false);
    id('gd-laeuft').classList.remove('gd-pausiert');
    id('gd-wort').textContent = 'Aufnahme läuft';
    id('gd-pause').textContent = 'Pause';
    if (ja) { var p = document.createElement('p'); p.className = 'gd-klein'; p.textContent = 'Einverständnis bestätigt.'; ja.closest('label').replaceWith(p); }
    start.lastElementChild.textContent = 'Aufnahme fortsetzen';
    if (!id('gd-lage').textContent) id('gd-lage').innerHTML = '<p class="gd-wartet">Die Aufnahme wird gespeichert …</p>';
  }

  if (start) {
    start.addEventListener('click', beginnen);
    id('gd-ende').addEventListener('click', beenden);
    id('gd-pause').addEventListener('click', pause);
  }
  window.addEventListener('beforeunload', function (ev) { if (laeuft || offeneAbschnitte > 0 || (!darf && (offenText || offenFelder))) { ev.preventDefault(); ev.returnValue = ''; } });
})();
