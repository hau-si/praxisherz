// Modul Dokumente: Filter der Liste, Akte öffnen, Hochladen (roh, nie als Formular), stille Abfrage auf Neues.
(function () {
  'use strict';
  var csrf = (document.querySelector('meta[name="praxisherz-csrf"]') || {}).content || '';
  var melde = function (text, ok, bei) {
    if (window.Praxisherz && window.Praxisherz.meldung) window.Praxisherz.meldung(text, !!ok, bei || null);
  };

  // Chips: nur im Browser filtern (die Suche fragt den Server, weil sie auch den Text der Dokumente durchsucht).
  var chips = document.querySelector('[data-dk-chips]');
  if (chips) {
    var wahl = {};
    try { wahl = JSON.parse(sessionStorage.getItem('dk-chips') || '{}') || {}; } catch (e) { wahl = {}; }
    var filtern = function () {
      var sichtbar = 0, zeilen = document.querySelectorAll('.dk-zeile');
      Array.prototype.forEach.call(zeilen, function (z) {
        var ok = (!wahl.dringend || z.dataset.dringend === '1') && (!wahl.ohne || z.dataset.ohne === '1')
          && ((!wahl.fax && !wahl.scan) || (wahl.fax && z.dataset.quelle === 'fax') || (wahl.scan && z.dataset.quelle !== 'fax'));
        z.hidden = !ok;
        if (ok) sichtbar++;
      });
      var keine = document.querySelector('[data-dk-keine]');
      if (keine) keine.hidden = sichtbar > 0 || zeilen.length === 0;
      Array.prototype.forEach.call(chips.querySelectorAll('[data-dk-chip]'), function (c) {
        c.classList.toggle('on', !!wahl[c.dataset.dkChip]);
        c.setAttribute('aria-pressed', wahl[c.dataset.dkChip] ? 'true' : 'false');
      });
    };
    chips.addEventListener('click', function (e) {
      var c = e.target.closest('[data-dk-chip]');
      if (!c) return;
      wahl[c.dataset.dkChip] = !wahl[c.dataset.dkChip];
      try { sessionStorage.setItem('dk-chips', JSON.stringify(wahl)); } catch (e2) { /* ohne Speicher gilt die Wahl nur bis zum Neuladen */ }
      filtern();
    });
    filtern();
  }

  // Gewählte Zeile in den sichtbaren Bereich der Liste holen.
  var aktiv = document.querySelector('.dk-zeile.aktiv');
  if (aktiv && aktiv.scrollIntoView) aktiv.scrollIntoView({block: 'nearest'});

  // Liste aus- und einblenden (gemerkt je Browser): mehr Breite für das Dokument.
  var rasterL = document.querySelector('.dk-raster');
  var listeZu = function (zu) {
    if (rasterL) rasterL.classList.toggle('dk-ohne-liste', zu);
    Array.prototype.forEach.call(document.querySelectorAll('[data-dk-listeknopf]'), function (b) { b.setAttribute('aria-pressed', zu ? 'true' : 'false'); });
  };
  var merk = function (ort, name, wert) { try { if (wert === null) ort.removeItem(name); else ort.setItem(name, wert); } catch (e) { /* gilt dann nur bis zum Neuladen */ } };
  var lies = function (ort, name) { try { return ort.getItem(name); } catch (e) { return null; } };
  if (rasterL && document.querySelector('[data-dk-listeknopf]')) listeZu(lies(localStorage, 'dk-liste') === 'zu');

  // Lesemodus: Dokument über das ganze Fenster, Zusammenfassung oben. Bleibt beim Blättern zum nächsten Dokument an (je Tab gemerkt).
  var lesekopf = document.querySelector('[data-dk-lesekopf]');
  var lesenAn = function () { return document.documentElement.classList.contains('dk-lesen'); };
  var lesen = function (an) {
    document.documentElement.classList.toggle('dk-lesen', an);
    merk(sessionStorage, 'dk-lesen', an ? '1' : null);
    var a = document.querySelector('.dk-arbeit');
    if (a) a.scrollTop = 0;
  };
  if (lesekopf && lies(sessionStorage, 'dk-lesen') === '1') lesen(true);
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-dk-listeknopf]') && rasterL) {
      var zu = !rasterL.classList.contains('dk-ohne-liste');
      listeZu(zu);
      merk(localStorage, 'dk-liste', zu ? 'zu' : null);
    } else if (e.target.closest('[data-dk-lesen]') && lesekopf) lesen(!lesenAn());
  });
  document.addEventListener('keydown', function (e) {
    if (!lesekopf || e.ctrlKey || e.metaKey || e.altKey) return;
    var z = e.target, tippt = z && (/^(INPUT|TEXTAREA|SELECT)$/.test(z.tagName) || z.isContentEditable);
    if (tippt || document.querySelector('.loeschen-frage')) return;
    if (!lesenAn()) { if (e.key === 'l' || e.key === 'L') { e.preventDefault(); lesen(true); } return; }
    var ziel = null;
    if (e.key === 'Escape' || e.key === 'l' || e.key === 'L') { e.preventDefault(); lesen(false); return; }
    if (e.key === 'ArrowLeft') ziel = lesekopf.querySelector('[data-dk-davor]');
    else if (e.key === 'ArrowRight') ziel = lesekopf.querySelector('[data-dk-danach]');
    else if (e.key === 'Enter' && !(z && /^(BUTTON|A|SUMMARY)$/.test(z.tagName))) ziel = lesekopf.querySelector('[data-dk-gesehen]');
    if (ziel) { e.preventDefault(); ziel.click(); }
  });

  // Akte in T2med öffnen: über die Basis an den Praxisherz-Agent des eigenen PCs.
  document.addEventListener('click', function (e) {
    var a = e.target.closest('[data-dk-akte]');
    if (!a) return;
    e.preventDefault();
    a.setAttribute('aria-busy', 'true');
    fetch('/arbeitsplatz/akte', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json'},
      body: JSON.stringify({modul: 'dokumente', csrf: csrf, patientennummer: String(a.dataset.dkAkte)})})
      .then(function (r) { return r.text().then(function (t) { var j = {}; try { j = JSON.parse(t) || {}; } catch (e2) { j = {}; } return {ok: r.ok, status: r.status, j: j}; }); })
      .then(function (r) { melde(r.ok ? 'Akte wird in T2med geöffnet (' + (r.j.platz || 'dieser PC') + ').' : (r.j.error || 'Akte öffnen nicht möglich (HTTP ' + r.status + ').'), r.ok, a); })
      .catch(function () { melde('Keine Verbindung zum Server.', false, a); })
      .then(function () { a.removeAttribute('aria-busy'); });
  });

  // Hochladen: jede Datei einzeln und roh; auch per Ziehen auf die Liste.
  var feld = document.querySelector('[data-dk-hochladen]');
  if (feld) {
    var stand = document.querySelector('[data-dk-hochstand]');
    var zeige = function (text) { if (stand) { stand.textContent = text; stand.hidden = text === ''; } };
    var laden = function (dateien) {
      var liste = Array.prototype.slice.call(dateien || []), fehler = [], fertig = 0;
      if (!liste.length) return;
      var weiter = function () {
        var d = liste.shift();
        if (!d) {
          if (fehler.length) { zeige(''); melde(fehler.join(' '), false, stand); if (fertig) setTimeout(function () { location.reload(); }, 4000); }
          else location.assign(location.pathname + '?ok=' + (feld.dataset.dkDanach || 'hochgeladen'));
          return;
        }
        zeige('Lade hoch: ' + d.name + ' …');
        fetch(feld.dataset.dkHochladen, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': csrf, 'X-Dokumente-Datei': encodeURIComponent(d.name)}, body: d})
          .then(function (r) { return r.text().then(function (t) { var j = {}; try { j = JSON.parse(t) || {}; } catch (e2) { j = {}; } return {ok: r.ok, status: r.status, j: j}; }); })
          .then(function (r) { if (r.ok) fertig++; else fehler.push(d.name + ': ' + (r.j.error || 'Hochladen nicht möglich (HTTP ' + r.status + ').')); })
          .catch(function () { fehler.push(d.name + ': Keine Verbindung zum Server.'); })
          .then(weiter);
      };
      weiter();
    };
    feld.addEventListener('change', function () { laden(feld.files); feld.value = ''; });
    var spalte = feld.closest('.vg-spalte');
    if (spalte) {
      spalte.addEventListener('dragover', function (e) { e.preventDefault(); spalte.classList.add('dk-zieh'); });
      spalte.addEventListener('dragleave', function () { spalte.classList.remove('dk-zieh'); });
      spalte.addEventListener('drop', function (e) { e.preventDefault(); spalte.classList.remove('dk-zieh'); if (e.dataTransfer) laden(e.dataTransfer.files); });
    }
  }

  // Fax-Ausgang: Knopf eines Favoriten füllt die erste freie Empfängerzeile; ein Name aus dem Telefonbuch bringt seine Nummer mit.
  var faxform = document.querySelector('.dk-faxform');
  if (faxform) {
    var zeilen = function () { return Array.prototype.slice.call(faxform.querySelectorAll('[data-fx-empf]')); };
    var felder = function (z) { var i = z.querySelectorAll('input'); return {name: i[0], nummer: i[1]}; };
    faxform.addEventListener('click', function (e) {
      var c = e.target.closest('[data-fx-wahl]');
      if (!c) return;
      var frei = zeilen().filter(function (z) { var f = felder(z); return f.name.value === '' && f.nummer.value === ''; })[0] || zeilen()[0];
      var f = felder(frei), auf = frei.closest('details');
      if (auf) auf.open = true;
      f.name.value = c.dataset.name || '';
      f.nummer.value = c.dataset.nummer || '';
    });
    faxform.addEventListener('change', function (e) {
      var z = e.target.closest('[data-fx-empf]');
      if (!z || e.target !== felder(z).name) return;
      var o = Array.prototype.filter.call(document.querySelectorAll('#fx-buch option'), function (x) { return x.value === e.target.value; })[0];
      if (o && felder(z).nummer.value === '') felder(z).nummer.value = o.dataset.nummer || '';
    });
  }

  // Neues im Hintergrund: nur der kurze Stand; neu geladen wird nur, wenn gerade niemand etwas eingibt.
  var raster = document.querySelector('[data-dk-stand]');
  if (raster) {
    var unruhig = false;
    document.addEventListener('input', function () { unruhig = true; });
    setInterval(function () {
      if (document.hidden) return;
      fetch(raster.dataset.dkStandurl, {credentials: 'same-origin', headers: {Accept: 'application/json', 'X-Praxisherz-Hintergrund': '1'}})
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (j) {
          if (!j || j.stand === raster.dataset.dkStand) return;
          var offen = document.querySelector('.dk-rechts details.dk-auf[open] input:focus, .dk-rechts textarea:focus, .dk-rechts input:focus, .loeschen-frage');
          if (unruhig || offen) return;
          location.replace(location.pathname + location.search.replace(/([?&])(ok|fehler|s)=[^&]*&?/g, '$1').replace(/[?&]$/, ''));
        }).catch(function () { /* nächster Versuch */ });
    }, 8000);
  }
})();
