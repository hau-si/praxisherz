/*
 * Modul Sono: Start aus T2med (#launch=…), Suche in der Liste, Befund zusammenklicken (speichert von selbst; der Text entsteht auf dem Server),
 * Bilder fürs PDF wählen, Großansicht mit Vergleich, Geräteprofil einlesen, alte Bilderordner übernehmen.
 */
(function () {
  'use strict';
  var meta = document.querySelector('meta[name="praxisherz-csrf"]');
  var csrf = meta ? meta.content : '';
  var basis = '/sono';
  var el = function (tag, klasse, text) { var e = document.createElement(tag); if (klasse) e.className = klasse; if (text != null) e.textContent = text; return e; };
  var melden = function (text, ok, bei) { if (window.Praxisherz && window.Praxisherz.meldung) window.Praxisherz.meldung(text, !!ok, bei); };
  function senden(pfad, koerper, kopf) {
    var h = {'X-Praxisherz-Csrf': csrf};
    Object.keys(kopf || {}).forEach(function (k) { h[k] = kopf[k]; });
    if (typeof koerper === 'string') h['Content-Type'] = 'application/json';
    else if (koerper) h['Content-Type'] = 'application/octet-stream';
    return fetch(pfad, {method: 'POST', credentials: 'same-origin', headers: h, body: koerper})
      .then(function (r) { return r.json().catch(function () { return {error: 'Der Server hat nicht geantwortet (HTTP ' + r.status + ').'}; }); });
  }

  // ---- Start aus T2med ----------------------------------------------------------------------------------------------------
  // Patient dieses Tabs aus einem anderen Modul (core.js), z. B. Kasse aus T2med: einmal je Patient übernehmen und zur Untersuchung.
  var PH = window.Praxisherz && window.Praxisherz.patient, SO_PH = 'so-ph';
  // „Patient entfernen“ in der Karte oben: wie in den anderen Modulen verschwindet der Patient aus Ansicht und Tab; die Untersuchung bleibt.
  document.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('a[data-so-weg]') : null;
    if (!a) return;
    try { sessionStorage.removeItem(SO_PH); } catch (x) { /* ohne sessionStorage */ }
    if (PH && PH.vergessen) PH.vergessen();
  });
  function uebernehmen() {
    if (!PH) return;
    var schon = ''; try { schon = sessionStorage.getItem(SO_PH) || ''; } catch (e) { /* ohne sessionStorage */ }
    PH.holen('sono', schon).then(function (h) {
      if (!h) return;
      if (h.fehler) { melden(h.fehler, !!h.ersatz, document.querySelector('.seitenkopf')); return; }
      try { sessionStorage.setItem(SO_PH, h.id); } catch (e) { /* ohne sessionStorage */ }
      melden('Patient ' + (h.name || '') + ' wird übernommen …', true, document.querySelector('.seitenkopf'));
      var daten = new URLSearchParams();
      daten.set('praxisherz-csrf', csrf);
      daten.set('code', h.code);
      daten.set('von', h.von);
      fetch(basis + '/uebergabe-einloesen', {method: 'POST', credentials: 'same-origin', body: daten})
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (j.ziel) { location.replace(j.ziel); return; }
          melden(j.error || 'Der Patient ließ sich nicht übernehmen.', false, document.querySelector('.seitenkopf'));
        })
        .catch(function () { /* Netz */ });
    });
  }
  (function () {
    // Musste sich die Person erst anmelden, hat die Anmeldeseite der Basis den Code im Tab gemerkt.
    var m = (function () { var h = location.hash || ''; if (!/launch=[0-9a-f]{64}/.test(h)) { try { h = sessionStorage.getItem('praxisherz-launch') || ''; } catch (e) { h = ''; } } try { sessionStorage.removeItem('praxisherz-launch'); } catch (e) { /* ohne sessionStorage */ } return h; })().match(/launch=([0-9a-f]{64})/);
    if (!m) { uebernehmen(); return; }
    history.replaceState(null, '', location.pathname + location.search);
    // Der Server lädt den Patienten gerade noch aus T2med (parallel zum Öffnen des Browsers); bis dahin wartet das Einlösen.
    melden('Patient wird aus T2med geladen …', true, document.querySelector('.seitenkopf'));
    var daten = new URLSearchParams();
    daten.set('praxisherz-csrf', csrf);
    daten.set('code', m[1]);
    fetch(basis + '/start-einloesen', {method: 'POST', credentials: 'same-origin', body: daten})
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.ziel) {
          // Für die anderen Module dieses Tabs merken (Kasse, Signatur, Fragebogen übernehmen ihn beim Öffnen).
          if (PH && j.patient && j.patient.kontext) {
            try { sessionStorage.setItem(SO_PH, PH.merken({ modul: 'sono', pfad: basis, ref: j.patient.kontext, csrf: csrf, name: j.patient.name, geburtsdatum: j.patient.geburtsdatum, nummer: j.patient.nummer })); } catch (e) { /* ohne sessionStorage */ }
          }
          location.replace(j.ziel);
          return;
        }
        melden(j.error || 'Der Start aus T2med ist abgelaufen. Bitte erneut aus T2med öffnen.', false, document.querySelector('.seitenkopf'));
      })
      .catch(function () { melden('Der Start aus T2med hat nicht geklappt. Bitte erneut versuchen.', false, document.querySelector('.seitenkopf')); });
  })();

  // ---- Suche in der Liste ----------------------------------------------------------------------------------------------------
  var suche = document.getElementById('so-suche');
  if (suche) {
    // Jedes Wort muss vorkommen (wie Studien::passtSuche); Nummern auch ohne führende Nullen.
    var filtern = function () {
      var woerter = suche.value.trim().toLowerCase().split(/[\s,]+/).filter(Boolean).map(function (w) { return /^\d+$/.test(w) ? (w.replace(/^0+/, '') || '0') : w; });
      var sichtbar = 0;
      document.querySelectorAll('#so-liste .vg-zeile').forEach(function (z) {
        var heu = z.getAttribute('data-suche') || '';
        z.hidden = !woerter.every(function (w) { return heu.indexOf(w) >= 0; });
        if (!z.hidden) sichtbar++;
      });
      var kein = document.querySelector('#so-spalte .so-keintreffer');
      if (kein) kein.hidden = !(woerter.length && sichtbar === 0 && document.querySelector('#so-liste .vg-zeile'));
    };
    suche.addEventListener('input', filtern);
    if (suche.value !== '') filtern();   // Sprung aus der Suche der Seitenleiste (?q=)
  }
  // Auswahlfelder der Vorgänge wirken sofort
  document.querySelectorAll('select[data-so-sofort]').forEach(function (s) { s.addEventListener('change', function () { s.form.submit(); }); });

  // ---- Befund ----------------------------------------------------------------------------------------------------
  var form = document.getElementById('so-befund');
  var stand = document.getElementById('so-stand');
  var offen = false, laeuft = null, wartet = null;
  function sammeln() {
    var b = {organe: {}, werte: {}, beurteilung: '', hand: false, dx_aus: [], procedere: ''};
    form.querySelectorAll('.organ[data-organ]').forEach(function (o) {
      var c = [];
      o.querySelectorAll('input[type="checkbox"]:checked').forEach(function (i) { c.push(i.value); });
      var t = o.querySelector('textarea');
      b.organe[o.getAttribute('data-organ')] = {c: c, t: t ? t.value : ''};
    });
    form.querySelectorAll('input[name^="w["]').forEach(function (i) {
      var k = i.name.slice(2, -1);
      if (i.value.trim() !== '') b.werte[k] = {w: i.value, g: i.getAttribute('data-g') === '1'};
    });
    b.beurteilung = document.getElementById('so-beurteilung').value;
    b.hand = document.getElementById('so-hand').value === '1';
    form.querySelectorAll('input[data-dx]').forEach(function (i) { if (!i.checked) b.dx_aus.push(i.getAttribute('data-dx')); });
    var proc = document.getElementById('so-procedere');
    if (proc) b.procedere = proc.value;
    var ind = document.getElementById('so-indikation-text');
    if (ind) b.indikation = ind.value;
    var schall = form.querySelector('input[name="schall"]:checked');
    b.schall = schall ? schall.value : 'gut';
    var la = form.querySelector('input[name="leistung_art"]:checked'), ls = form.querySelector('input[name="leistung_seite"]:checked'), lt = document.getElementById('so-leistung-text');
    b.leistung = {art: la ? la.value : '', seite: ls ? ls.value : 're', text: lt ? lt.value : ''};
    return b;
  }
  function zeigen(j) {
    var v = document.getElementById('so-vorschau');
    if (v && typeof j.vorschau === 'string') v.innerHTML = j.vorschau;   // vom Server erzeugt und dort maskiert
    var dx = document.getElementById('so-dx');
    if (dx && typeof j.dx === 'string') dx.innerHTML = j.dx;   // ebenso vom Server
    var z = document.getElementById('so-zahl');
    if (z && typeof j.zahl === 'number') z.textContent = j.zahl + ' von ' + j.bilder + ' im PDF';
  }
  function speichern() {
    if (!form) return Promise.resolve();
    if (laeuft) return laeuft.then(speichern);
    clearTimeout(wartet);
    wartet = null;
    if (!offen) return Promise.resolve();
    offen = false;
    if (stand) stand.textContent = 'speichert …';
    laeuft = senden(form.getAttribute('data-ziel'), JSON.stringify({id: +form.getAttribute('data-id'), befund: sammeln()})).then(function (j) {
      laeuft = null;
      if (j.error) { if (stand) stand.textContent = ''; melden(j.error, false, form); return; }
      if (stand) stand.textContent = 'gespeichert';
      zeigen(j);
      var feld = document.getElementById('so-beurteilung');
      if (!j.hand && document.activeElement !== feld) feld.value = j.beurteilung;
    }, function () { laeuft = null; offen = true; if (stand) stand.textContent = 'nicht gespeichert – keine Verbindung'; });
    return laeuft;
  }
  function geaendert(sofort) {
    offen = true;
    if (stand) stand.textContent = '';
    clearTimeout(wartet);
    wartet = setTimeout(speichern, sofort ? 150 : 900);
  }
  if (form) {
    form.addEventListener('submit', function (e) { e.preventDefault(); });
    form.addEventListener('click', function (e) {
      var ik = e.target.closest ? e.target.closest('button[data-ind]') : null;
      if (ik) {   // Indikation: Vorschlag anhängen (mehrere möglich), nicht doppelt
        var feld = document.getElementById('so-indikation-text'), w = ik.getAttribute('data-ind'), alt = feld.value.trim();
        if (alt.split(/\s*,\s*/).indexOf(w) < 0) feld.value = alt ? alt.replace(/[.,]\s*$/, '') + ', ' + w : w;
        geaendert(true);
        return;
      }
      var k = e.target.closest ? e.target.closest('button[data-proc]') : null;
      if (!k) return;
      document.getElementById('so-procedere').value = k.getAttribute('data-proc');
      geaendert(true);
    });
    // Leistung: Kasse/Privat (und die Seite) belegen die Ziffern der Untersuchung vor
    form.addEventListener('change', function (e) {
      var i = e.target;
      if (!i || (i.name !== 'leistung_art' && i.name !== 'leistung_seite')) return;
      var kasten = document.getElementById('so-leistung'), feld = document.getElementById('so-leistung-text'), seiten = document.getElementById('so-leistung-seite');
      var art = (form.querySelector('input[name="leistung_art"]:checked') || {value: ''}).value;
      var seite = (form.querySelector('input[name="leistung_seite"]:checked') || {value: 're'}).value;
      var muster = art ? kasten.getAttribute('data-' + art) || '' : '';
      seiten.hidden = muster.indexOf('{seite}') < 0;
      feld.hidden = !art;
      feld.value = muster.split('{seite}').join(seite);
    }, true);
    form.addEventListener('change', function (e) {
      var i = e.target;
      if (i.type === 'checkbox' && i.checked && i.hasAttribute('data-a')) {
        // Auffälliges gewählt: hat das Organ genau einen Normalbaustein („unauffällig“), wird er abgewählt
        var normal = i.closest('.organ').querySelectorAll('input[data-n]');
        if (normal.length === 1) normal[0].checked = false;
      }
      if (i.name && i.name.indexOf('w[') === 0) {
        i.removeAttribute('data-g');
        var marke = i.closest('.so-wert');
        if (marke) { marke.classList.remove('geraet'); var g = marke.querySelector('.so-g'); if (g) g.remove(); }
      }
      geaendert(true);
    });
    form.addEventListener('input', function (e) {
      if (e.target.id === 'so-beurteilung') {
        document.getElementById('so-hand').value = '1';
        document.getElementById('so-auto').hidden = false;
        document.getElementById('so-autotext').textContent = 'Von Hand geändert.';
      }
      if (e.target.tagName === 'TEXTAREA') { e.target.rows = Math.max(e.target.id === 'so-beurteilung' ? 3 : 1, Math.min(8, e.target.value.split('\n').length)); }
      geaendert(false);
    });
    document.getElementById('so-auto').addEventListener('click', function () {
      document.getElementById('so-hand').value = '';
      this.hidden = true;
      document.getElementById('so-autotext').textContent = 'Wird aus dem Befund vorgeschlagen.';
      geaendert(true);
    });
    document.getElementById('so-normal').addEventListener('click', function () {
      clearTimeout(wartet);
      offen = false;
      senden(form.getAttribute('data-ziel'), JSON.stringify({id: +form.getAttribute('data-id'), normal: true})).then(function (j) {
        if (j.error) { melden(j.error, false, form); return; }
        location.reload();
      });
    });
    var abschluss = document.getElementById('so-abschluss');
    var fertig = false;
    if (abschluss) {
      abschluss.addEventListener('submit', function (e) {
        if (fertig || (!offen && !laeuft)) return;
        e.preventDefault();
        var knopf = e.submitter;
        speichern().then(function () { fertig = true; if (knopf) { abschluss.requestSubmit(knopf); } else { abschluss.submit(); } });
      });
    }
    var pdf = document.getElementById('so-pdf');
    if (pdf) pdf.addEventListener('click', function (e) { if (offen || laeuft) { e.preventDefault(); speichern().then(function () { window.open(pdf.href, '_blank', 'noopener'); }); } });
    window.addEventListener('beforeunload', function (e) { if (offen && !fertig) { speichern(); e.preventDefault(); e.returnValue = ''; } });
  }

  // ---- Bilder fürs PDF ----------------------------------------------------------------------------------------------------
  document.addEventListener('click', function (e) {
    var hk = e.target.closest ? e.target.closest('.so-hk') : null;
    if (!hk) return;
    var bild = hk.closest('.so-bild');
    var an = !bild.classList.contains('an');
    senden(basis + '/bild-wahl', JSON.stringify({bild: +bild.getAttribute('data-bild'), an: an})).then(function (j) {
      if (j.error) { melden(j.error, false, bild); return; }
      bild.classList.toggle('an', an);
      hk.setAttribute('aria-checked', an ? 'true' : 'false');
      zeigen(j);
    });
  });

  // ---- Großansicht, mit Voruntersuchung nebeneinander ----------------------------------------------------------------------------------------------------
  var dialog = document.getElementById('so-dialog');
  if (dialog && dialog.showModal) {
    var listen = {a: [], b: []}, pos = {a: 0, b: 0};
    var seite = function (s) { return dialog.querySelector('.so-dseite[data-seite="' + s + '"]'); };
    var malen = function (s) {
      var feld = seite(s), l = listen[s];
      feld.hidden = l.length === 0;
      if (!l.length) return;
      var b = l[pos[s]], ziel = feld.querySelector('.so-dbild');
      ziel.textContent = '';
      var m;
      if (b.getAttribute('data-film')) { m = el('video'); m.controls = true; m.loop = true; m.autoplay = true; m.muted = true; m.playsInline = true; m.src = b.getAttribute('data-film'); m.poster = b.getAttribute('data-voll'); }
      else { m = el('img'); m.src = b.getAttribute('data-voll'); m.alt = 'Bild ' + b.getAttribute('data-nr'); }
      ziel.appendChild(m);
      feld.querySelector('.so-dnav span').textContent = 'Bild ' + (pos[s] + 1) + ' von ' + l.length;
    };
    document.addEventListener('click', function (e) {
      var g = e.target.closest ? e.target.closest('.so-gross') : null;
      if (!g) return;
      ['a', 'b'].forEach(function (s) { listen[s] = Array.prototype.slice.call(document.querySelectorAll('.so-raster[data-gruppe="' + s + '"] .so-bild')); });
      var bild = g.closest('.so-bild'), s = bild.closest('.so-raster').getAttribute('data-gruppe');
      pos[s] = Math.max(0, listen[s].indexOf(bild));
      var andere = s === 'a' ? 'b' : 'a';
      if (pos[andere] >= listen[andere].length) pos[andere] = 0;
      dialog.classList.toggle('zwei', listen.a.length > 0 && listen.b.length > 0);
      document.getElementById('so-dtitel').textContent = listen.a.length && listen.b.length ? 'Vergleich mit der Voruntersuchung' : 'Bild';
      malen('a'); malen('b');
      dialog.showModal();
    });
    dialog.addEventListener('click', function (e) {
      var k = e.target.closest ? e.target.closest('[data-schritt]') : null;
      if (k) {
        var s = k.closest('.so-dseite').getAttribute('data-seite');
        pos[s] = (pos[s] + (+k.getAttribute('data-schritt')) + listen[s].length) % listen[s].length;
        malen(s);
      }
      if (e.target === dialog || (e.target.closest && e.target.closest('#so-dzu'))) dialog.close();
    });
    dialog.addEventListener('keydown', function (e) {
      if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
      var s = listen.a.length ? 'a' : 'b';
      pos[s] = (pos[s] + (e.key === 'ArrowLeft' ? -1 : 1) + listen[s].length) % listen[s].length;
      malen(s);
    });
    dialog.addEventListener('close', function () { dialog.querySelectorAll('.so-dbild').forEach(function (d) { d.textContent = ''; }); });
  }

  // ---- Warten auf Bilder: Seite neu laden, sobald welche da sind (ohne die Sitzung zu verlängern) ----------------------------------------------------------------------------------------------------
  // Gefragt wird nur nach der Zahl der Bilder (bilder-zahl); die Seite kennt die Zahl, mit der sie gebaut wurde (data-so-zahl).
  var raster = document.getElementById('so-bilder-a');
  if (raster && raster.getAttribute('data-so-quelle') && !document.getElementById('so-fertig')) {
    setInterval(function () {
      if (document.hidden || offen || laeuft || (dialog && dialog.open)) return;
      fetch(raster.getAttribute('data-so-quelle'), {credentials: 'same-origin', cache: 'no-store', headers: {'X-Praxisherz-Hintergrund': '1', Accept: 'application/json'}})
        .then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
          var tippt = document.activeElement && /^(TEXTAREA|INPUT)$/.test(document.activeElement.tagName);
          if (d && typeof d.zahl === 'number' && d.zahl !== Number(raster.getAttribute('data-so-zahl')) && !offen && !tippt) location.reload();
        }).catch(function () {});
    }, 8000);
  }

  // ---- Geräteprofil einlesen ----------------------------------------------------------------------------------------------------
  document.querySelectorAll('input[data-profil]').forEach(function (feld) {
    feld.addEventListener('change', function () {
      var d = feld.files && feld.files[0];
      if (!d) return;
      if (d.size > 512 * 1024) { melden('Die Datei ist zu groß für ein Profil.', false, feld.parentNode); return; }
      d.arrayBuffer().then(function (inhalt) { return senden(feld.getAttribute('data-profil'), inhalt); }).then(function (j) {
        if (j.error) { melden(j.error, false, feld.parentNode); feld.value = ''; return; }
        location.reload();
      });
    });
  });

  // ---- Alte Bilderordner übernehmen ----------------------------------------------------------------------------------------------------
  var imp = document.getElementById('so-import');
  if (imp) {
    var ENDUNGEN = /\.(jpe?g|png|mp4|dcm|gdt)$/i;
    var dateien = [], laeuftImport = false;
    var wahl = document.getElementById('so-ordner'), ebene = document.getElementById('so-ebene');
    var feldV = document.getElementById('so-imp-vorschau'), start = document.getElementById('so-imp-start'), balken = document.getElementById('so-imp-balken'), text = document.getElementById('so-imp-stand');
    var pfadVon = function (d) { var p = (d.webkitRelativePath || d.name).split('/'); if (p.length > 1) p.shift(); return p.join('/'); };
    var vorschau = function () {
      if (!dateien.length) return;
      text.textContent = 'Ordner wird durchgesehen …';
      senden(imp.getAttribute('data-vorschau'), JSON.stringify({ebene: +ebene.value, dateien: dateien.slice(0, 60000).map(function (d) { return [pfadVon(d), d.lastModified]; })})).then(function (j) {
        feldV.textContent = '';
        if (j.error) { text.textContent = j.error; return; }
        var t = el('table'), kopf = el('tr');
        ['Ordner', 'Patientennummer', 'Name', 'Dateien', 'Untersuchungstage'].forEach(function (x) { kopf.appendChild(el('th', '', x)); });
        t.appendChild(kopf);
        j.zeilen.forEach(function (z) {
          var r = el('tr');
          [z.ordner, z.nummer, z.name || '(aus GDT-Datei oder „Patient ' + z.nummer + '“)', z.dateien, z.tage].forEach(function (x) { r.appendChild(el('td', '', String(x))); });
          t.appendChild(r);
        });
        var h = el('div', 'so-tabelle');
        h.appendChild(t);
        feldV.appendChild(h);
        feldV.hidden = false;
        start.hidden = j.ordner === 0;
        text.textContent = j.ordner + ' Patientenordner erkannt' + (j.ordner > j.zeilen.length ? ' (die ersten ' + j.zeilen.length + ' als Beispiel)' : '') + '. '
          + (j.ohne ? j.ohne + ' Dateien ohne erkennbare Patientennummer werden übersprungen. ' : '') + (j.fremd ? j.fremd + ' andere Dateien werden nicht gelesen. ' : '')
          + (j.ordner === 0 ? 'Bitte eine andere Ordnerebene wählen.' : 'Stimmen die Nummern? Sonst oben eine andere Ordnerebene wählen.');
      });
    };
    wahl.addEventListener('change', function () {
      dateien = Array.prototype.filter.call(wahl.files || [], function (d) { return true; });
      // GDT-Dateien zuerst: dann stehen die Namen bereit, wenn die Bilder kommen
      // danach in der Reihenfolge der Namen (…_2 vor …_10), damit die Bilder einer Serie ihre Reihenfolge behalten
      dateien.sort(function (a, b) { return (/\.gdt$/i.test(b.name) ? 1 : 0) - (/\.gdt$/i.test(a.name) ? 1 : 0) || pfadVon(a).localeCompare(pfadVon(b), undefined, {numeric: true}); });
      vorschau();
    });
    ebene.addEventListener('change', vorschau);
    document.getElementById('so-imp-los').addEventListener('click', function () {
      if (laeuftImport) return;
      laeuftImport = true;
      start.hidden = true;
      balken.hidden = false;
      var liste = dateien.filter(function (d) { return ENDUNGEN.test(d.name); });
      var teil = +imp.getAttribute('data-teil'), zahl = {bild: 0, film: 0, dicom: 0, patient: 0, doppelt: 0, ohne: 0, fehler: 0}, i = 0;
      var eine = function (d) {
        var pfad = pfadVon(d), von = 0;
        if (d.size === 0 || d.size > 600 * 1024 * 1024) return Promise.resolve({stand: 'fehler'});
        var weiter = function () {
          return d.slice(von, von + teil).arrayBuffer().then(function (stueck) {
            return senden(imp.getAttribute('data-ziel'), stueck, {'X-Sono-Pfad': encodeURIComponent(pfad), 'X-Sono-Von': String(von), 'X-Sono-Gesamt': String(d.size), 'X-Sono-Zeit': String(d.lastModified || 0), 'X-Sono-Ebene': ebene.value});
          }).then(function (j) {
            if (j.error || j.stand !== 'weiter') return j;
            von += teil;
            return weiter();
          });
        };
        return weiter();
      };
      var naechste = function () {
        if (i >= liste.length) {
          laeuftImport = false;
          balken.value = 100;
          text.textContent = 'Fertig: ' + zahl.bild + ' Bilder, ' + zahl.film + ' Clips' + (zahl.dicom ? ', ' + zahl.dicom + ' DICOM-Dateien (werden im Hintergrund gewandelt)' : '') + (zahl.patient ? ', ' + zahl.patient + ' Patientenangaben' : '')
            + (zahl.doppelt ? ' · ' + zahl.doppelt + ' schon vorhanden' : '') + (zahl.ohne ? ' · ' + zahl.ohne + ' ohne Patientennummer' : '') + (zahl.fehler ? ' · ' + zahl.fehler + ' nicht lesbar' : '') + '.';
          return;
        }
        var d = liste[i++];
        eine(d).then(function (j) {
          if (j.error && /Sitzung/.test(j.error)) { laeuftImport = false; text.textContent = j.error; return; }
          zahl[j.error ? 'fehler' : (zahl[j.stand] !== undefined ? j.stand : 'fehler')]++;
          balken.value = Math.round(i * 100 / liste.length);
          text.textContent = 'Datei ' + i + ' von ' + liste.length + ' …';
          naechste();
        }, function () { zahl.fehler++; naechste(); });
      };
      naechste();
    });
    window.addEventListener('beforeunload', function (e) { if (laeuftImport) { e.preventDefault(); e.returnValue = ''; } });
  }
  // ---- Einstellungen: Beispiel-Befund folgt der Wahl des Aussehens --------------------------------------------------------
  (function () {
    var kasten = document.querySelector('[data-so-pdfbsp]');
    if (!kasten) return;
    var bild = kasten.querySelector('iframe'), name = kasten.querySelector('[data-so-pdfbsp-name]'), link = kasten.querySelector('[data-so-pdfbsp-link]');
    Array.prototype.forEach.call(document.querySelectorAll('input[name="pdf_layout"]'), function (r) {
      r.addEventListener('change', function () {
        if (!r.checked || !/^[abc]$/.test(r.value)) return;
        var ziel = kasten.getAttribute('data-so-pdfbsp') + r.value + '.pdf';
        if (bild) bild.src = ziel + '#toolbar=0&view=FitH';
        if (link) link.href = ziel;
        var b = r.parentNode.querySelector('b');
        if (name && b) name.textContent = b.textContent;
      });
    });
  })();
  // ---- Patientenwahl der Basis ohne Aufruf aus T2med (Telefonbuch oder von Hand, gleich in allen Modulen) -------------------------
  // Startseite: die Wahl führt zu „Neue Untersuchung“. Dort füllt der Patient Name (Nachname, Vorname), Geburtsdatum und Patientennummer;
  // die Felder von Hand treten dann zurück und kommen mit „Patient entfernen“ wieder.
  (function () {
    var ziel = document.getElementById('so-phwahl');
    if (!ziel || !window.Praxisherz || !window.Praxisherz.patientWahl) return;
    var formular = ziel.getAttribute('data-formular') === '1', form = document.querySelector('#so-neu form');
    var feld = function (n) { return form ? form.querySelector('[name="' + n + '"]') : null; };
    var zeigen = function (an) {
      document.querySelectorAll('[data-so-handtext], [data-so-handfelder]').forEach(function (e) { e.hidden = !an; });
      var name = feld('name'); if (name) name.required = an;
    };
    window.Praxisherz.patientWahl(ziel, {
      modul: 'sono', csrf: csrf, ablage: ziel.getAttribute('data-ablage') || '',
      waehlen: function (p, beimLaden) {
        if (!formular) { if (!beimLaden) location.href = ziel.getAttribute('data-neu') || (basis + '/?neu=1'); return; }
        var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(p.geburtsdatum || '');
        if (feld('name')) feld('name').value = p.nachname + (p.vorname ? ', ' + p.vorname : '');
        if (feld('geburtsdatum')) feld('geburtsdatum').value = m ? m[3] + '.' + m[2] + '.' + m[1] : '';
        if (feld('nummer')) feld('nummer').value = p.nummer || '';
        var q = feld('pquelle'); if (!q && form) { q = document.createElement('input'); q.type = 'hidden'; q.name = 'pquelle'; form.appendChild(q); }
        if (q) q.value = p.quelle === 'telefonbuch' ? 'telefonbuch' : '';
        zeigen(false);
      },
      entfernen: function () { ['name', 'geburtsdatum', 'nummer', 'pquelle'].forEach(function (n) { if (feld(n)) feld(n).value = ''; }); zeigen(true); }
    });
  })();
  // ---- Bilder aus dem Netzwerkordner: warten, bis die Basis sie geholt hat, dann neu laden -----------------------------------
  (function () {
    var zeile = document.querySelector('[data-so-holen]');
    if (!zeile) return;
    var id = zeile.getAttribute('data-so-holen'), runden = 0;
    var fragen = function () {
      // Im Hintergrund-Tab nicht fragen, sondern später wieder vorbeischauen.
      if (document.hidden) { setTimeout(fragen, 3000); return; }
      senden(basis + '/holen-stand?id=' + encodeURIComponent(id), null, {'X-Praxisherz-Hintergrund': '1'})
        .then(function (d) {
          var fehler = d && (d.fehler || d.error);
          if (fehler) { zeile.removeAttribute('aria-busy'); zeile.textContent = 'Die Bilder konnten nicht geholt werden: ' + fehler; return; }
          if (d && d.offen === 0) { location.reload(); return; }
          if (++runden < 240) setTimeout(fragen, 3000);
        })
        .catch(function () { if (++runden < 240) setTimeout(fragen, 6000); });
    };
    setTimeout(fragen, 2500);
  })();
  // ---- Bausteine bearbeiten (Entwurf C): links die Gliederung, rechts der gewählte Abschnitt als Tabelle ----------------------
  // Gespeichert wird weiter die Schreibweise je Zeile („!Text | ICD | Klartext | dauer | R“) in den Textfeldern des Formulars;
  // die Tabelle liest sie und schreibt sie bei jeder Änderung zurück. „Als Text bearbeiten“ zeigt das Textfeld selbst.
  (function () {
    var form = document.querySelector('form[data-so-bsed]');
    var gl = form && form.querySelector('[data-so-gl]'), kasten = form && form.querySelector('[data-so-organe]');
    if (!form || !gl || !kasten) return;
    var art = form.getAttribute('data-so-bsed'), merk = 'so-bs-wahl:' + art;
    var sym = function (name) { return window.Praxisherz && window.Praxisherz.symbol ? window.Praxisherz.symbol(name) : el('span', '', '•'); };
    var ib = function (name, titel, klasse) { var b = el('button', 'ib' + (klasse ? ' ' + klasse : '')); b.type = 'button'; b.title = titel; b.setAttribute('aria-label', titel); b.appendChild(sym(name)); return b; };
    var ARTEN = [['n', 'Normal'], ['o', 'Neutral'], ['a', 'Auffällig']];
    var bloecke = function () { return Array.prototype.slice.call(kasten.querySelectorAll('[data-so-organ]')); };
    var teile = Array.prototype.slice.call(form.querySelectorAll('[data-so-teil]'));
    var gewaehlt = null, geaendert = false, zieh = null, naechste = 0;
    var marke = form.querySelector('[data-so-ungespeichert]');
    function schmutzig() { geaendert = true; if (marke) marke.hidden = false; }
    function lesen(text) {
      return String(text).split(/\r?\n/).map(function (z) {
        var t = z.split('|').map(function (x) { return x.trim(); }), kopf = t[0] || '';
        var a = kopf.charAt(0) === '+' ? 'n' : (kopf.charAt(0) === '!' ? 'a' : 'o');
        var seite = (t[4] || '').charAt(0).toUpperCase();
        return {art: a, t: (a === 'o' ? kopf : kopf.slice(1)).trim(), icd: (t[1] || '').toUpperCase(), dx: t[2] || '', rel: /^d/i.test(t[3] || '') ? 'dauer' : 'akut', seite: /^[RLB]$/.test(seite) ? seite : ''};
      }).filter(function (z) { return z.t !== ''; });
    }
    var ohneStrich = function (x) { return String(x).replace(/\|/g, '/').replace(/\s+/g, ' ').trim(); };
    function schreiben(zeilen) {
      return zeilen.filter(function (z) { return ohneStrich(z.t) !== ''; }).map(function (z) {
        var icd = ohneStrich(z.icd);
        return (z.art === 'n' ? '+' : (z.art === 'a' ? '!' : '')) + ohneStrich(z.t).replace(/^[+!]+/, '') + (icd ? ' | ' + icd + ' | ' + ohneStrich(z.dx) + ' | ' + z.rel + (z.seite ? ' | ' + z.seite : '') : '');
      }).join('\n');
    }
    var icdGueltig = function (x) { return x === '' || /^[A-Z]\d{2}(\.\d{1,2})?$/.test(x); };

    // Leere Vorratsfelder des Formulars (für die Ansicht ohne Skript) entfallen; neue Abschnitte legt „+ Abschnitt“ an.
    bloecke().forEach(function (b) {
      var name = b.querySelector('input[name$="[name]"]'), text = b.querySelector('textarea');
      var m = /organ\[(\d+)\]/.exec(name.name);
      if (m) naechste = Math.max(naechste, +m[1] + 1);
      if (name.value.trim() === '' && text.value.trim() === '') b.remove(); else einrichten(b);
    });

    function einrichten(b) {
      var name = b.querySelector('input[name$="[name]"]'), text = b.querySelector('textarea'), schreib = b.querySelector('.so-bs-schreib');
      var label = name.parentNode;
      label.firstChild.nodeValue = 'Name des Abschnitts';
      name.placeholder = 'z. B. Leber';
      var kopf = el('div', 'so-bs-kopf');
      b.insertBefore(kopf, label);
      kopf.appendChild(label);
      var nur = b.querySelector('.so-bs-nur'); if (nur) { kopf.appendChild(nur); nur.querySelector('select').addEventListener('change', function () { schmutzig(); gliederung(); }); }   // Abschnitt nur für ein Geschlecht
      var umschalten = el('button', 'secondary', 'Als Text bearbeiten'); umschalten.type = 'button';
      var weg = el('button', 'secondary', 'Abschnitt löschen'); weg.type = 'button'; weg.setAttribute('data-loeschen', 'Abschnitt mit allen Bausteinen entfernen?');
      kopf.appendChild(umschalten); kopf.appendChild(weg);
      var huelle = el('div', 'so-bs-tab'), tab = el('table'), kopfzeile = el('tr');
      [['g', ''], ['art', 'Art'], ['t', 'Text im Befund'], ['icd', 'ICD-10'], ['dx', 'Diagnosetext'], ['rel', 'Dauer/akut'], ['seite', 'Seite'], ['weg', '']].forEach(function (x) { var th = el('th', x[0], x[1]); th.scope = 'col'; kopfzeile.appendChild(th); });
      var thead = el('thead'), rumpf = el('tbody');
      thead.appendChild(kopfzeile); tab.appendChild(thead); tab.appendChild(rumpf); huelle.appendChild(tab);
      var tasten = el('p', 'hinweis so-bs-tasten', 'Enter: nächste Zeile · Alt + ↑/↓: Zeile verschieben · Alt + 1/2/3: Normal/Neutral/Auffällig. Diagnose und Seite (R rechts, L links, B beidseits) gelten nur mit ICD-Code.');
      b.insertBefore(huelle, text); b.insertBefore(tasten, text);
      var zeilen = lesen(text.value), alsText = false;
      function zurueck() { text.value = schreiben(zeilen); schmutzig(); gliederung(); }
      function zeichnen(fokus, feld) {
        while (rumpf.firstChild) rumpf.removeChild(rumpf.firstChild);
        if (!zeilen.length || zeilen[zeilen.length - 1].t !== '') zeilen.push({art: 'o', t: '', icd: '', dx: '', rel: 'akut', seite: ''});
        zeilen.forEach(function (z, i) {
          var letzte = i === zeilen.length - 1, tr = el('tr', letzte ? 'neu' : '');
          var td = function (inhalt, klasse) { var c = el('td', klasse || ''); if (inhalt) c.appendChild(inhalt); tr.appendChild(c); return c; };
          var griff = el('span', 'so-griff'); griff.appendChild(sym('griff')); griff.title = 'Ziehen zum Verschieben';
          if (!letzte) {
            griff.draggable = true;
            griff.addEventListener('dragstart', function (e) { zieh = {b: b, i: i}; tr.classList.add('zieht'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', 'baustein'); if (e.dataTransfer.setDragImage) e.dataTransfer.setDragImage(tr, 10, 10); });
            griff.addEventListener('dragend', function () { zieh = null; zeichnen(); });
            tr.addEventListener('dragover', function (e) {
              if (!zieh || zieh.b !== b) return;
              e.preventDefault();
              var r = tr.getBoundingClientRect(), unten = e.clientY > r.top + r.height / 2;
              tr.classList.toggle('ziel-oben', !unten); tr.classList.toggle('ziel-unten', unten);
            });
            tr.addEventListener('dragleave', function () { tr.classList.remove('ziel-oben', 'ziel-unten'); });
            tr.addEventListener('drop', function (e) {
              if (!zieh || zieh.b !== b) return;
              e.preventDefault();
              var r = tr.getBoundingClientRect(), vor = i + (e.clientY > r.top + r.height / 2 ? 1 : 0), von = zieh.i;
              zieh = null;
              if (vor !== von && vor !== von + 1) { var x = zeilen.splice(von, 1)[0]; zeilen.splice(vor > von ? vor - 1 : vor, 0, x); zurueck(); }
              zeichnen();
            });
          }
          td(letzte ? null : griff, 'so-bs-g');
          var um = el('span', 'so-um'); um.setAttribute('role', 'group'); um.setAttribute('aria-label', 'Art');
          ARTEN.forEach(function (a) {
            var k = el('button', a[0] + (z.art === a[0] ? ' an' : ''), a[1]); k.type = 'button'; k.setAttribute('aria-pressed', z.art === a[0] ? 'true' : 'false');
            k.addEventListener('click', function () { z.art = a[0]; zurueck(); zeichnen(i, 't'); });
            um.appendChild(k);
          });
          td(um, 'so-bs-art');
          var feld = function (schluessel, max, titel, platz) {
            var f = el('input'); f.type = 'text'; f.value = z[schluessel]; f.maxLength = max; f.setAttribute('aria-label', titel); f.setAttribute('data-f', schluessel); if (platz) f.placeholder = platz;
            f.addEventListener('input', function () {
              z[schluessel] = schluessel === 'icd' ? f.value.toUpperCase().trim() : f.value;
              if (schluessel === 'icd') f.classList.toggle('fehler', !icdGueltig(z.icd));
              zurueck();
              if (letzte && z.t !== '') zeichnen(i, schluessel);   // aus der leeren Zeile wurde ein Baustein: neue leere Zeile darunter
            });
            return f;
          };
          var t = feld('t', 120, 'Text im Befund', letzte ? 'Neuer Baustein …' : '');
          td(t, 'so-bs-t');
          var icd = feld('icd', 8, 'ICD-10-Code', ''); icd.classList.toggle('fehler', !icdGueltig(z.icd));
          td(icd, 'so-bs-icd');
          td(feld('dx', 120, 'Diagnosetext', z.icd ? 'wie Text im Befund' : ''), 'so-bs-dx');
          var wahl = function (schluessel, titel, werte) {
            var w = el('select'); w.setAttribute('aria-label', titel);
            werte.forEach(function (x) { var o = el('option', '', x[1]); o.value = x[0]; o.selected = z[schluessel] === x[0]; w.appendChild(o); });
            w.addEventListener('change', function () { z[schluessel] = w.value; zurueck(); });
            return w;
          };
          td(wahl('rel', 'Dauerdiagnose oder akut', [['akut', 'akut'], ['dauer', 'dauer']]), 'so-bs-rel');
          var seite = wahl('seite', 'Seite der Diagnose: R rechts, L links, B beidseits', [['', '–'], ['R', 'R'], ['L', 'L'], ['B', 'B']]); seite.title = 'R = rechts, L = links, B = beidseits';
          td(seite, 'so-bs-seite');
          var l = null;
          if (!letzte) {
            l = ib('loeschen', 'Baustein entfernen', 'rot'); l.setAttribute('data-loeschen', 'Baustein entfernen?');
            l.addEventListener('click', function () { zeilen.splice(i, 1); zurueck(); zeichnen(); });
          }
          td(l, 'so-bs-weg');
          tr.addEventListener('keydown', function (e) {
            var f = e.target.getAttribute && e.target.getAttribute('data-f');
            if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); if (i + 1 < zeilen.length) fokussieren(i + 1, 't'); return; }
            if (!e.altKey || letzte) return;
            if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
              var nach = i + (e.key === 'ArrowUp' ? -1 : 1);
              e.preventDefault();
              if (nach < 0 || nach >= zeilen.length - 1) return;
              zeilen.splice(nach, 0, zeilen.splice(i, 1)[0]); zurueck(); zeichnen(nach, f || 't');
            } else if (/^[123]$/.test(e.key)) { e.preventDefault(); z.art = ARTEN[+e.key - 1][0]; zurueck(); zeichnen(i, f || 't'); }
          });
          rumpf.appendChild(tr);
        });
        if (fokus != null) fokussieren(fokus, feld);
      }
      function fokussieren(i, feld) {
        var tr = rumpf.children[i], f = tr && tr.querySelector('[data-f="' + (feld || 't') + '"]');
        if (f) { f.focus(); var n = f.value.length; try { f.setSelectionRange(n, n); } catch (x) { /* nicht jedes Feld kann das */ } }
      }
      umschalten.addEventListener('click', function () {
        alsText = !alsText;
        if (!alsText) zeilen = lesen(text.value);
        b.classList.toggle('als-text', alsText);
        umschalten.textContent = alsText ? 'Als Tabelle bearbeiten' : 'Als Text bearbeiten';
        if (!alsText) zeichnen(); else text.focus();
      });
      text.addEventListener('input', function () { schmutzig(); });
      text.addEventListener('change', function () { gliederung(); });
      name.addEventListener('input', function () { schmutzig(); gliederung(); });
      weg.addEventListener('click', function () {
        var alle = bloecke(), i = alle.indexOf(b);
        b.remove(); schmutzig();
        waehlen(alle[i + 1] || alle[i - 1] || teile[0]);
      });
      b._zahl = function () { return lesen(text.value).length; };
      b._name = function () { return name.value.trim() || '(ohne Namen)'; };
      b._fokus = function () { name.focus(); };
      if (schreib) b.appendChild(schreib);
      zeichnen();
    }

    function waehlen(ziel) {
      gewaehlt = ziel;
      bloecke().concat(teile).forEach(function (x) { x.hidden = x !== ziel; });
      var i = bloecke().indexOf(ziel);
      try { sessionStorage.setItem(merk, i >= 0 ? 'o' + i : 't' + teile.indexOf(ziel)); } catch (x) { /* ohne Speicher: nichts merken */ }
      gliederung();
    }
    function teilZahl(t) {
      var p = t.querySelector('textarea[name="procedere"], textarea[name="indikation"]');
      if (p) return p.value.split(/\r?\n/).filter(function (z) { return z.trim() !== ''; }).length;
      var h = t.querySelectorAll('input[name="werte[]"]');
      return h.length ? t.querySelectorAll('input[name="werte[]"]:checked').length : null;
    }
    function gliederung() {
      while (gl.firstChild) gl.removeChild(gl.firstChild);
      gl.appendChild(el('h3', '', 'Abschnitte'));
      var liste = el('ol', 'so-gl');
      var alle = bloecke();
      alle.forEach(function (b, i) {
        var li = el('li', b === gewaehlt ? 'an' : '');
        var griff = el('span', 'so-griff'); griff.appendChild(sym('griff')); griff.title = 'Ziehen zum Sortieren';
        var knopf = el('button', 'so-gl-knopf'); knopf.type = 'button';
        knopf.appendChild(el('span', 'so-gl-text', b._name()));
        var nw = b.querySelector('.so-bs-nur select'); if (nw && nw.value) knopf.appendChild(el('span', 'tag so-gl-nur', nw.value === 'm' ? 'nur m' : 'nur w'));
        knopf.appendChild(el('span', 'so-gl-zahl', String(b._zahl())));
        knopf.title = 'Anklicken zum Bearbeiten, ziehen oder Alt + ↑/↓ zum Sortieren';
        knopf.addEventListener('click', function () { waehlen(b); });
        var versetzen = function (vor) {   // vor = Stelle, vor der eingefügt wird
          if (vor === i || vor === i + 1) return;
          kasten.insertBefore(b, alle[vor] || null); schmutzig(); gliederung();
        };
        knopf.addEventListener('keydown', function (e) {
          if (!e.altKey || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
          e.preventDefault();
          versetzen(e.key === 'ArrowUp' ? Math.max(0, i - 1) : Math.min(alle.length, i + 2));
          var k = gl.querySelectorAll('.so-gl-knopf')[bloecke().indexOf(b)]; if (k) k.focus();
        });
        li.draggable = true;
        li.addEventListener('dragstart', function (e) { zieh = {gl: i}; li.classList.add('zieht'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', 'abschnitt'); });
        li.addEventListener('dragend', function () { zieh = null; gliederung(); });
        li.addEventListener('dragover', function (e) {
          if (!zieh || zieh.gl == null) return;
          e.preventDefault();
          var r = li.getBoundingClientRect(), unten = e.clientY > r.top + r.height / 2;
          li.classList.toggle('ziel-oben', !unten); li.classList.toggle('ziel-unten', unten);
        });
        li.addEventListener('dragleave', function () { li.classList.remove('ziel-oben', 'ziel-unten'); });
        li.addEventListener('drop', function (e) {
          if (!zieh || zieh.gl == null) return;
          e.preventDefault();
          var r = li.getBoundingClientRect(), vor = i + (e.clientY > r.top + r.height / 2 ? 1 : 0), von = zieh.gl;
          zieh = null;
          if (vor !== von && vor !== von + 1) { kasten.insertBefore(alle[von], alle[vor] || null); schmutzig(); }
          gliederung();
        });
        li.appendChild(griff); li.appendChild(knopf);
        liste.appendChild(li);
      });
      gl.appendChild(liste);
      var plus = el('button', 'so-gl-plus'); plus.type = 'button'; plus.appendChild(sym('plus')); plus.appendChild(document.createTextNode('Abschnitt'));
      plus.addEventListener('click', function () {
        var b = el('div', 'so-bs'); b.setAttribute('data-so-organ', '');
        var id = el('input'); id.type = 'hidden'; id.name = 'organ[' + naechste + '][id]';
        var label = el('label', '', 'Abschnitt'), name = el('input'); name.name = 'organ[' + naechste + '][name]'; name.maxLength = 60;
        label.appendChild(name);
        var text = el('textarea'); text.name = 'organ[' + naechste + '][text]'; text.rows = 8; text.setAttribute('aria-label', 'Bausteine');
        var nurLabel = el('label', 'so-bs-nur', 'Gilt für'), nurWahl = el('select'); nurWahl.name = 'organ[' + naechste + '][nur]';
        [['', 'für alle'], ['m', 'nur männlich'], ['w', 'nur weiblich']].forEach(function (x) { var op = el('option', '', x[1]); op.value = x[0]; nurWahl.appendChild(op); });
        nurLabel.appendChild(nurWahl);
        naechste++;
        b.appendChild(id); b.appendChild(label); b.appendChild(nurLabel); b.appendChild(text);
        kasten.appendChild(b);
        einrichten(b); schmutzig(); waehlen(b); b._fokus();
      });
      gl.appendChild(plus);
      gl.appendChild(el('h3', '', 'Sonstiges'));
      var rest = el('ol', 'so-gl');
      teile.forEach(function (t) {
        var li = el('li', t === gewaehlt ? 'an' : ''), knopf = el('button', 'so-gl-knopf'); knopf.type = 'button';
        knopf.appendChild(el('span', 'so-gl-text', t.getAttribute('data-so-teil')));
        var n = teilZahl(t); if (n != null) knopf.appendChild(el('span', 'so-gl-zahl', String(n)));
        knopf.addEventListener('click', function () { waehlen(t); });
        li.appendChild(knopf); rest.appendChild(li);
      });
      gl.appendChild(rest);
    }

    form.classList.add('so-ed-js');
    gl.hidden = false;
    var start = bloecke()[0] || teile[0];
    try {
      var m = /^([ot])(\d+)$/.exec(sessionStorage.getItem(merk) || '');
      if (m) start = (m[1] === 'o' ? bloecke() : teile)[+m[2]] || start;
    } catch (x) { /* ohne Speicher: erster Abschnitt */ }
    waehlen(start);
    teile.forEach(function (t) { t.addEventListener('input', schmutzig); t.addEventListener('change', function () { schmutzig(); gliederung(); }); });
    // Pflichtfeld in einem gerade nicht gezeigten Teil: dorthin wechseln, statt dass das Speichern stumm scheitert.
    form.addEventListener('invalid', function (e) { var t = e.target.closest('[data-so-teil], [data-so-organ]'); if (t && t.hidden) waehlen(t); }, true);
    form.addEventListener('submit', function () { geaendert = false; });
    window.addEventListener('beforeunload', function (e) { if (geaendert) { e.preventDefault(); e.returnValue = ''; } });
  })();
})();
