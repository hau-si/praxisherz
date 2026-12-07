/*
 * Modul Sono: Start aus T2med (#launch=…), Suche in der Liste, Befund zusammenklicken (speichert von selbst; der Text entsteht auf dem Server),
 * Bilder fürs PDF wählen, Großansicht mit Vergleich, Geräteprofil einlesen, alte Bilderordner übernehmen.
 */
(function () {
  'use strict';
  var meta = document.querySelector('meta[name="kienzle-csrf"]');
  var csrf = meta ? meta.content : '';
  var basis = '/sono';
  var el = function (tag, klasse, text) { var e = document.createElement(tag); if (klasse) e.className = klasse; if (text != null) e.textContent = text; return e; };
  var melden = function (text, ok, bei) { if (window.Praxisherz && window.Praxisherz.meldung) window.Praxisherz.meldung(text, !!ok, bei); };
  function senden(pfad, koerper, kopf) {
    var h = {'X-Kienzle-Csrf': csrf};
    Object.keys(kopf || {}).forEach(function (k) { h[k] = kopf[k]; });
    if (typeof koerper === 'string') h['Content-Type'] = 'application/json';
    else if (koerper) h['Content-Type'] = 'application/octet-stream';
    return fetch(pfad, {method: 'POST', credentials: 'same-origin', headers: h, body: koerper})
      .then(function (r) { return r.json().catch(function () { return {error: 'Der Server hat nicht geantwortet (HTTP ' + r.status + ').'}; }); });
  }

  // ---- Start aus T2med ----------------------------------------------------------------------------------------------------
  (function () {
    var m = (location.hash || '').match(/launch=([0-9a-f]{64})/);
    if (!m) return;
    history.replaceState(null, '', location.pathname + location.search);
    var daten = new URLSearchParams();
    daten.set('kienzle-csrf', csrf);
    daten.set('code', m[1]);
    fetch(basis + '/start-einloesen', {method: 'POST', credentials: 'same-origin', body: daten})
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.ziel) { location.replace(j.ziel); return; }
        melden(j.error || 'Der Start aus T2med ist abgelaufen. Bitte erneut aus T2med öffnen.', false, document.querySelector('.seitenkopf'));
      })
      .catch(function () { melden('Der Start aus T2med hat nicht geklappt. Bitte erneut versuchen.', false, document.querySelector('.seitenkopf')); });
  })();

  // ---- Suche in der Liste ----------------------------------------------------------------------------------------------------
  var suche = document.getElementById('so-suche');
  if (suche) {
    var filtern = function () {
      var w = suche.value.trim().toLowerCase();
      document.querySelectorAll('#so-liste .vg-zeile').forEach(function (z) { z.hidden = w !== '' && (z.getAttribute('data-suche') || '').indexOf(w) < 0; });
    };
    suche.addEventListener('input', filtern);
    if (suche.value !== '') filtern();   // Sprung aus der Suche der Seitenleiste (?q=)
  }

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
  var raster = document.getElementById('so-bilder-a');
  if (raster && !document.getElementById('so-fertig')) {
    setInterval(function () {
      if (document.hidden || offen || laeuft || (dialog && dialog.open)) return;
      fetch(location.href, {credentials: 'same-origin', headers: {'X-Praxisherz-Hintergrund': '1'}}).then(function (r) { return r.ok ? r.text() : ''; }).then(function (t) {
        var neu = (t.match(/class="so-bild/g) || []).length;
        var alt = document.querySelectorAll('.so-bild').length;
        var tippt = document.activeElement && /^(TEXTAREA|INPUT)$/.test(document.activeElement.tagName);
        if (t && neu !== alt && !offen && !tippt) location.reload();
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
  // ---- Bilder aus dem Netzwerkordner: warten, bis die Basis sie geholt hat, dann neu laden -----------------------------------
  (function () {
    var zeile = document.querySelector('[data-so-holen]');
    if (!zeile) return;
    var id = zeile.getAttribute('data-so-holen'), runden = 0;
    var fragen = function () {
      fetch(basis + '/holen-stand?id=' + encodeURIComponent(id), {credentials: 'same-origin', headers: {'X-Praxisherz-Hintergrund': '1'}})
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (d && d.fehler) { zeile.removeAttribute('aria-busy'); zeile.textContent = 'Die Bilder konnten nicht geholt werden: ' + d.fehler; return; }
          if (d && d.offen === 0) { location.reload(); return; }
          if (++runden < 240) setTimeout(fragen, 3000);
        })
        .catch(function () { if (++runden < 240) setTimeout(fragen, 6000); });
    };
    setTimeout(fragen, 2500);
  })();
})();
