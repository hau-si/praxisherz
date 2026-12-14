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

  // Filter unter dem Suchfeld: Die Auswahl gilt sofort.
  document.addEventListener('change', function (e) {
    if (e.target.matches && e.target.matches('[data-dk-filter]') && e.target.form) e.target.form.submit();
  });

  // Mehrere wählen: Im Wahlmodus markiert ein Klick die Zeile, statt sie zu öffnen; die Leiste erledigt alle auf einmal.
  var mehrere = document.querySelector('[data-dk-mehrere]'), stapel = document.querySelector('[data-dk-stapel]');
  if (mehrere && stapel) {
    var modus = false;
    var gewaehlt = function () { return Array.prototype.slice.call(document.querySelectorAll('.dk-zeile.gewaehlt')); };
    var zeigen = function () {
      var n = gewaehlt().length;
      stapel.hidden = !modus;
      stapel.querySelector('[data-dk-stapelzahl]').textContent = n + ' gewählt';
      Array.prototype.forEach.call(stapel.querySelectorAll('button'), function (b) { b.disabled = n === 0; });
      mehrere.classList.toggle('haupt', modus);
      mehrere.setAttribute('aria-pressed', modus ? 'true' : 'false');
      document.body.classList.toggle('dk-wahlmodus', modus);
    };
    mehrere.addEventListener('click', function () {
      modus = !modus;
      if (!modus) gewaehlt().forEach(function (z) { z.classList.remove('gewaehlt'); z.removeAttribute('aria-selected'); });
      zeigen();
    });
    document.addEventListener('click', function (e) {
      var z = modus && e.target.closest('.dk-zeile');
      if (!z) return;
      e.preventDefault();
      z.classList.toggle('gewaehlt');
      z.setAttribute('aria-selected', z.classList.contains('gewaehlt') ? 'true' : 'false');
      zeigen();
    });
    // Welche Aktion gemeint ist, steht am Knopf; gemerkt wird sie vor der Rückfrage der Basis.
    stapel.addEventListener('click', function (e) {
      var b = e.target.closest('[data-dk-was]');
      if (b) stapel.querySelector('input[name="was"]').value = b.dataset.dkWas;
    }, true);
    stapel.addEventListener('submit', function () {
      Array.prototype.forEach.call(stapel.querySelectorAll('input[name="ids[]"]'), function (i) { i.remove(); });
      gewaehlt().forEach(function (z) {
        if (z.hidden) return;
        var i = document.createElement('input');
        i.type = 'hidden'; i.name = 'ids[]'; i.value = z.dataset.id;
        stapel.appendChild(i);
      });
    });
    zeigen();
  }

  // Tastatur: J/K = nächstes/voriges Dokument, E = erledigt, / = Suche. Nie während einer Eingabe oder mit Strg/Alt.
  document.addEventListener('keydown', function (e) {
    if (e.ctrlKey || e.metaKey || e.altKey || e.defaultPrevented || !document.querySelector('.dk-raster')) return;
    var t = e.target, tag = t && t.tagName ? t.tagName.toLowerCase() : '';
    if (tag === 'input' || tag === 'textarea' || tag === 'select' || (t && t.isContentEditable)) return;
    var taste = String(e.key || '').toLowerCase();
    if (taste === '/') {
      var s = document.querySelector('.dk .vg-spalte input[type="search"]');
      if (s) { e.preventDefault(); s.focus(); s.select(); }
      return;
    }
    if (taste === 'j' || taste === 'k') {
      var zeilen = Array.prototype.filter.call(document.querySelectorAll('.dk-zeile'), function (z) { return !z.hidden; });
      if (!zeilen.length) return;
      var i = zeilen.indexOf(document.querySelector('.dk-zeile.aktiv'));
      var ziel = zeilen[i < 0 ? 0 : Math.max(0, Math.min(zeilen.length - 1, i + (taste === 'j' ? 1 : -1)))];
      if (ziel && !ziel.classList.contains('aktiv')) { e.preventDefault(); location.assign(ziel.href); }
      return;
    }
    if (taste === 'e') {
      var f = document.querySelector('.dk-aktionen form input[name="aktion"][value="erledigen"]');
      if (f && !document.querySelector('.loeschen-frage')) { e.preventDefault(); if (f.form.requestSubmit) f.form.requestSubmit(); else f.form.submit(); }
    }
  });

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

  // Fundstellen im Dokument ein- und ausblenden (je Browser gemerkt).
  var stellenKnopf = document.querySelector('[data-dk-stellen]');
  if (stellenKnopf) {
    var dok = stellenKnopf.closest('.dk-dok');
    var stellenAus = function (aus) {
      dok.classList.toggle('dk-ohne-stellen', aus);
      stellenKnopf.setAttribute('aria-pressed', aus ? 'false' : 'true');
    };
    stellenAus(lies(localStorage, 'dk-stellen') === 'aus');
    stellenKnopf.addEventListener('click', function () {
      var aus = !dok.classList.contains('dk-ohne-stellen');
      stellenAus(aus);
      merk(localStorage, 'dk-stellen', aus ? 'aus' : null);
    });
  }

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

  // Dokument fotografieren: jedes Foto im Browser verkleinern (dabei richtig herum drehen), roh schicken, Vorschau als kleine Zeichenfläche.
  var foto = document.querySelector('[data-dk-foto]');
  if (foto) {
    var fStand = foto.querySelector('[data-dk-fotostand]'), fSeiten = foto.querySelector('[data-dk-fotoseiten]');
    var fFertig = foto.querySelector('[data-dk-fotofertig]'), fWeg = foto.querySelector('[data-dk-fotoweg]');
    var fZahl = parseInt(foto.dataset.zahl, 10) || 0, fLaeuft = false;
    var fZeige = function (text) {
      fStand.textContent = text || (fZahl === 0 ? 'Noch keine Seite aufgenommen.' : fZahl + (fZahl === 1 ? ' Seite aufgenommen.' : ' Seiten aufgenommen.'));
      fFertig.disabled = fWeg.disabled = fZahl === 0 || fLaeuft;
    };
    var fSenden = function (url, body) {
      return fetch(url, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': csrf}, body: body})
        .then(function (r) { return r.text().then(function (t) { var j = {}; try { j = JSON.parse(t) || {}; } catch (e2) { j = {}; } return {ok: r.ok, status: r.status, j: j}; }); });
    };
    var fKlein = function (datei) {
      if (!window.createImageBitmap) return Promise.resolve({blob: datei, bild: null});
      return createImageBitmap(datei).then(function (bm) {
        var f = Math.min(1, 2000 / Math.max(bm.width, bm.height));
        var c = document.createElement('canvas');
        c.width = Math.round(bm.width * f); c.height = Math.round(bm.height * f);
        c.getContext('2d').drawImage(bm, 0, 0, c.width, c.height);
        return new Promise(function (ok) { c.toBlob(function (b) { ok({blob: b || datei, bild: c}); }, 'image/jpeg', 0.88); });
      }).catch(function () { return {blob: datei, bild: null}; });
    };
    var fLaden = function (dateien) {
      var liste = Array.prototype.slice.call(dateien || []), fehler = [];
      if (!liste.length || fLaeuft) return;
      fLaeuft = true;
      var weiter = function () {
        var d = liste.shift();
        if (!d) { fLaeuft = false; fZeige(''); if (fehler.length) melde(fehler.join(' '), false, fStand); return; }
        fZeige('Seite ' + (fZahl + 1) + ' wird aufbereitet …');
        fKlein(d).then(function (k) {
          return fSenden(foto.dataset.seite, k.blob).then(function (r) {
            if (!r.ok) { fehler.push(r.j.error || 'Das Foto ließ sich nicht übernehmen (HTTP ' + r.status + ').'); return; }
            fZahl = r.j.seiten || fZahl + 1;
            if (k.bild) { var v = document.createElement('canvas'); v.width = 168; v.height = Math.round(168 * k.bild.height / k.bild.width); v.getContext('2d').drawImage(k.bild, 0, 0, v.width, v.height); fSeiten.appendChild(v); }
          });
        }).catch(function () { fehler.push('Keine Verbindung zum Server.'); }).then(weiter);
      };
      weiter();
    };
    Array.prototype.forEach.call(foto.querySelectorAll('[data-dk-fotoknopf]'), function (b) { b.addEventListener('click', function () { if (!fLaeuft) b.nextElementSibling.click(); }); });
    Array.prototype.forEach.call(foto.querySelectorAll('[data-dk-fotofeld]'), function (f) { f.addEventListener('change', function () { fLaden(f.files); f.value = ''; }); });
    fFertig.addEventListener('click', function () {
      if (fLaeuft) return;
      fLaeuft = true; fZeige('Dokument wird angelegt …');
      fSenden(foto.dataset.fertig, '').then(function (r) {
        if (r.ok) { location.assign(foto.dataset.danach); return; }
        fLaeuft = false; if (r.status === 409) { fZahl = 0; fSeiten.textContent = ''; } fZeige(''); melde(r.j.error || 'Das Dokument ließ sich nicht anlegen (HTTP ' + r.status + ').', false, fStand);
      }).catch(function () { fLaeuft = false; fZeige(''); melde('Keine Verbindung zum Server.', false, fStand); });
    });
    fWeg.addEventListener('click', function () {
      if (fLaeuft) return;
      fSenden(foto.dataset.weg, '').then(function (r) { if (r.ok) { fZahl = 0; fSeiten.textContent = ''; fZeige(''); } else melde(r.j.error || 'Verwerfen nicht möglich.', false, fStand); })
        .catch(function () { melde('Keine Verbindung zum Server.', false, fStand); });
    });
  }

  // Aktionen über dem Seitenbild: immer nur ein Feld offen; Klick daneben oder Esc schließt. Patient ändern klappt unter der Karte auf.
  var akte = Array.prototype.slice.call(document.querySelectorAll('details.dk-akt'));
  akte.forEach(function (a) { a.addEventListener('toggle', function () { if (a.open) { akte.forEach(function (x) { if (x !== a) x.open = false; }); var f = a.querySelector('input:not([type=hidden]):not([type=checkbox]), select'); if (f) f.focus(); } }); });
  document.addEventListener('click', function (e) { if (!e.target.closest || !e.target.closest('details.dk-akt, .loeschen-frage')) akte.forEach(function (x) { x.open = false; }); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') akte.forEach(function (x) { if (x.open) { x.open = false; e.stopPropagation(); } }); }, true);
  var pkKnopf = document.querySelector('[data-dk-pkauf]'), pkForm = document.querySelector('[data-dk-pkform]');
  if (pkKnopf && pkForm) pkKnopf.addEventListener('click', function () {
    pkForm.hidden = !pkForm.hidden; pkKnopf.setAttribute('aria-expanded', pkForm.hidden ? 'false' : 'true');
    if (!pkForm.hidden) { var f = pkForm.querySelector('input:not([type=hidden])'); if (f && f.offsetParent === null) f = pkForm.querySelector('[data-dk-phandfelder] input:not([type=hidden])'); if (f) f.focus(); }
  });

  // Patient suchen: ein Feld, das im Telefonbuch des Moduls Telefon nach Namensteilen, Geburtsdatum (TT.MM.JJJJ) oder Patientennummer sucht
  // (GET <telefon>/patienten/wahl?q=, liefert nie Telefonnummern). Ein Treffer füllt das Formular und speichert gleich (danach sucht Dokumente
  // in T2med mit der Patientennummer). Findet es nichts oder gibt es das Modul nicht, trägt man von Hand ein.
  var ps = document.querySelector('[data-dk-psuche]');
  var telApp = document.querySelector('.menu-app[data-modul="telefon"]');
  var telPfad = telApp ? (telApp.getAttribute('data-app') || '').replace(/\/+$/, '') : '';
  if (ps && pkForm && /^\/[a-z0-9_-]+$/.test(telPfad)) {
    var psFeld = ps.querySelector('[data-dk-psuche-feld]'), psListe = ps.querySelector('[data-dk-ptreffer]'), psStand = ps.querySelector('[data-dk-pstand]');
    var hand = pkForm.querySelector('[data-dk-phandfelder]'), quelle = pkForm.querySelector('[data-dk-pquelle]'), pForm = quelle ? quelle.form : null;
    var psTreffer = [], psAktiv = -1, psUhr = null, psNr = 0;
    var handZeigen = function (an) {
      hand.hidden = !an; if (quelle) quelle.value = '';
      ps.querySelector('[data-dk-phand]').hidden = an;
      if (an) { var f = hand.querySelector('input:not([type=hidden])'); if (f) f.focus(); }
    };
    var datum = function (iso) { var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || ''); return m ? m[3] + '.' + m[2] + '.' + m[1] : ''; };
    var markieren = function (i) {
      psAktiv = i;
      Array.prototype.forEach.call(psListe.children, function (li, j) { li.setAttribute('aria-selected', j === i ? 'true' : 'false'); li.classList.toggle('aktiv', j === i); });
    };
    var waehlen = function (p) {
      if (!p || !pForm) return;
      var setze = function (n, v) { var f = pForm.querySelector('[name="' + n + '"]'); if (f) f.value = v; };
      setze('nachname', p.nachname || ''); setze('vorname', p.vorname || ''); setze('geburtsdatum', datum(p.geburt)); setze('nummer', p.nummer || '');
      quelle.value = 'telefonbuch';
      psStand.textContent = 'Wird übernommen …';
      if (pForm.requestSubmit) pForm.requestSubmit(); else pForm.submit();
    };
    var zeichnen = function (liste, q) {
      psTreffer = liste; psListe.textContent = ''; psAktiv = -1;
      liste.forEach(function (p, i) {
        var li = document.createElement('li'); li.setAttribute('role', 'option'); li.setAttribute('aria-selected', 'false');
        var b = document.createElement('strong'); b.textContent = [p.nachname, p.vorname].filter(Boolean).join(', ') || 'Ohne Namen'; li.appendChild(b);
        var s = document.createElement('small'); s.textContent = [p.geburt ? 'geb. ' + datum(p.geburt) : '', p.nummer ? 'Nr. ' + p.nummer : ''].filter(Boolean).join(' · '); li.appendChild(s);
        li.addEventListener('mousedown', function (e) { e.preventDefault(); waehlen(psTreffer[i]); });
        li.addEventListener('mouseenter', function () { markieren(i); });
        psListe.appendChild(li);
      });
      psListe.hidden = liste.length === 0;
      if (liste.length) markieren(0);
      psStand.textContent = q.length < 2 ? '' : (liste.length ? '' : 'Nicht im Telefonbuch gefunden.');
      if (q.length >= 2 && !liste.length) ps.querySelector('[data-dk-phand]').hidden = false;
    };
    var suchen = function () {
      var q = psFeld.value.trim(), nr = ++psNr;
      if (q.length < 2) { zeichnen([], q); return; }
      fetch(telPfad + '/patienten/wahl?q=' + encodeURIComponent(q), {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
        .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
        .then(function (j) {
          if (nr !== psNr) return;
          if (j && j.verzeichnis === false) { psStand.textContent = 'Das Telefonbuch ist leer. Bitte von Hand eintragen.'; zeichnen([], ''); handZeigen(true); return; }
          zeichnen(Array.isArray(j && j.treffer) ? j.treffer : [], q);
        })
        .catch(function () { if (nr !== psNr) return; psStand.textContent = 'Das Telefonbuch ist nicht erreichbar. Bitte von Hand eintragen.'; psListe.hidden = true; handZeigen(true); });
    };
    ps.hidden = false;
    handZeigen(false);
    psFeld.addEventListener('input', function () { clearTimeout(psUhr); psUhr = setTimeout(suchen, 200); });
    psFeld.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown' && psTreffer.length) { e.preventDefault(); markieren(Math.min(psTreffer.length - 1, psAktiv + 1)); }
      else if (e.key === 'ArrowUp' && psTreffer.length) { e.preventDefault(); markieren(Math.max(0, psAktiv - 1)); }
      else if (e.key === 'Enter') { e.preventDefault(); if (psAktiv >= 0) waehlen(psTreffer[psAktiv]); }
    });
    ps.querySelector('[data-dk-phand]').addEventListener('click', function () { handZeigen(true); });
    if (psFeld.value.trim().length >= 2) suchen();
    if (pkKnopf && !pkForm.hidden) psFeld.focus();
  }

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
          var offen = document.querySelector('details.dk-akt[open], .dk-arbeit textarea:focus, .dk-arbeit input:focus, .dk-arbeit select:focus, .loeschen-frage');
          if (unruhig || offen) return;
          location.replace(location.pathname + location.search.replace(/([?&])(ok|fehler|s)=[^&]*&?/g, '$1').replace(/[?&]$/, ''));
        }).catch(function () { /* nächster Versuch */ });
    }, 8000);
  }
})();
