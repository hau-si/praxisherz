// Modul Dokumente: Filter der Liste, Akte öffnen, Hochladen (roh, nie als Formular), stille Abfrage auf Neues.
(function () {
  'use strict';
  var csrf = (document.querySelector('meta[name="praxisherz-csrf"]') || {}).content || '';
  var melde = function (text, ok, bei) {
    if (window.Praxisherz && window.Praxisherz.meldung) window.Praxisherz.meldung(text, !!ok, bei || null);
  };

  // Liste filtern, im Browser: Chips (Dringend, Eingänge, Ohne Patient) und das Suchfeld beim Tippen (Patient, Absender, Titel). Enter schickt die
  // Suche an den Server, der auch den Text aller Dokumente durchsucht (Offen, Beim Arzt, Erledigt).
  var chips = document.querySelector('[data-dk-chips]');
  var suchfeld = document.querySelector('.dk .vg-spalte input[type="search"][data-dk-q]');
  var wahl = {};
  if (chips) {
    try { wahl = JSON.parse(sessionStorage.getItem('dk-chips') || '{}') || {}; } catch (e) { wahl = {}; }
    // Nur Blasen, die es gerade gibt, dürfen filtern (sonst verschwinden Zeilen ohne sichtbaren Grund).
    Object.keys(wahl).forEach(function (n) { if (!chips.querySelector('[data-dk-chip="' + n + '"]')) delete wahl[n]; });
  }
  var grund = function (t) { return String(t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); };
  var filtern = function () {
    // Was der Server schon gesucht hat, nicht noch einmal im Browser filtern (dort zählt auch der Text der Dokumente).
    var text = suchfeld && suchfeld.value.trim() !== suchfeld.dataset.dkQ.trim() ? grund(suchfeld.value).split(/\s+/).filter(Boolean) : [];
    var sichtbar = 0, zeilen = document.querySelectorAll('.dk-zeile[data-id]');
    Array.prototype.forEach.call(zeilen, function (z) {
      // Eingänge: gewählte Chips gelten zusammen (Fax oder Scan oder KIM oder E-Mail); keiner gewählt = alle.
      var q = z.dataset.quelle, hier = grund(z.dataset.suche);
      var ok = (!wahl.dringend || z.dataset.dringend === '1') && (!wahl.ohne || z.dataset.ohne === '1')
        && ((!wahl.fax && !wahl.scan && !wahl.kim && !wahl.email) || (wahl.fax && q === 'fax') || (wahl.scan && q === 'scan') || (wahl.kim && q === 'kim') || (wahl.email && q === 'email'))
        && text.every(function (w) { return hier.indexOf(w) >= 0; });
      z.hidden = !ok;
      if (ok) sichtbar++;
    });
    var keine = document.querySelector('[data-dk-keine]');
    if (keine) keine.hidden = sichtbar > 0 || zeilen.length === 0;
    var enter = document.querySelector('[data-dk-enter]');
    if (enter) enter.hidden = text.length === 0;
    // Überschrift („Vom Arzt zurück“, „Übrige Post“) nur, solange darunter etwas zu sehen ist
    Array.prototype.forEach.call(document.querySelectorAll('.dk [data-dk-gruppe]'), function (h) {
      var z = h.nextElementSibling, da = false;
      while (z && !z.hasAttribute('data-dk-gruppe')) { if (z.matches('.dk-zeile') && !z.hidden) da = true; z = z.nextElementSibling; }
      h.hidden = !da;
    });
    if (chips) Array.prototype.forEach.call(chips.querySelectorAll('[data-dk-chip]'), function (c) {
      c.classList.toggle('on', !!wahl[c.dataset.dkChip]);
      c.setAttribute('aria-pressed', wahl[c.dataset.dkChip] ? 'true' : 'false');
    });
  };
  if (chips) chips.addEventListener('click', function (e) {
    var c = e.target.closest('[data-dk-chip]');
    if (!c) return;
    wahl[c.dataset.dkChip] = !wahl[c.dataset.dkChip];
    try { sessionStorage.setItem('dk-chips', JSON.stringify(wahl)); } catch (e2) { /* ohne Speicher gilt die Wahl nur bis zum Neuladen */ }
    filtern();
  });
  if (suchfeld) suchfeld.addEventListener('input', filtern);
  if (chips || suchfeld) filtern();

  // „Rückgängig“ nach Gesehen, Erledigt, Papierkorb: Ist die Zeit um, nimmt core.js den Knopf weg; der Satz bleibt an seinem Platz, damit unter dem
  // Finger nichts verrutscht.
  var rueck = document.querySelector('[data-dk-rueck]');
  if (rueck && window.MutationObserver) {
    var satz = (rueck.querySelector('[role=status]') || {}).textContent || '', hoch = rueck.offsetHeight;
    new MutationObserver(function (x, beobachter) {
      if (rueck.querySelector('form')) return;
      beobachter.disconnect();
      var p = document.createElement('div');
      p.className = 'rueck';
      p.textContent = satz;
      p.style.minHeight = hoch + 'px';
      rueck.appendChild(p);
      rueck.classList.add('vorbei');
    }).observe(rueck, {childList: true});
  }

  // Der zweite Teil eines Doppelklicks träfe sonst den nächsten Brief, den noch niemand gelesen hat: „Gesehen“ nimmt erst nach einem Augenblick wieder an
  if (rueck) {
    var bereitAb = performance.now() + 500;
    document.addEventListener('click', function (e) {
      if (performance.now() < bereitAb && e.target.closest && e.target.closest('.dk-gesehen button, .dk-schnell button, .dk-ueknoepfe form button, [data-dk-gesehen]')) { e.preventDefault(); e.stopImmediatePropagation(); }
    }, true);
  }

  // „Liste aktualisieren“ behält das gezeigte Dokument, auch wenn es nur von selbst oben stand. Am Handy bleibt dann die Liste stehen.
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[data-dk-aktualisieren]');
    var da = a && document.querySelector('.dk .vg-liste a.vg-zeile.aktiv');
    if (!da || e.ctrlKey || e.metaKey || e.shiftKey || !window.matchMedia('(min-width: 1001px)').matches) return;
    e.preventDefault();
    // Nur von selbst gezeigt: auto=1, sonst gälte es als geöffnet und sein Patient ab jetzt für den ganzen Tab.
    var ziel = new URL(da.href);
    if (document.querySelector('.dk-raster.dk-nur')) ziel.searchParams.set('auto', '1');
    location.assign(ziel.href);
  });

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
      Array.prototype.forEach.call(stapel.querySelectorAll('[data-dk-was]'), function (b) { b.disabled = n === 0; });
      // Sind dringende dabei, die noch niemand ärztlich gesehen hat, sagt es die Rückfrage.
      var u = gewaehlt().filter(function (z) { return z.hasAttribute('data-ungesehen'); }).length;
      var frage = u ? u + ' nicht ärztlich gesehen. Trotzdem?' : '';
      stapel.querySelector('[data-dk-was="erledigen"]').setAttribute('data-frage', frage || 'Gewählte erledigen?');
      stapel.querySelector('[data-dk-was="papierkorb"]').setAttribute('data-loeschen', frage || 'Gewählte in den Papierkorb?');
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
    stapel.addEventListener('click', function (e) {
      if (e.target.closest('[data-dk-wahlaus]')) { mehrere.click(); return; }
      if (!e.target.closest('[data-dk-alle]')) return;
      var alle = Array.prototype.filter.call(document.querySelectorAll('.dk-zeile[data-id]'), function (z) { return !z.hidden; });
      var an = alle.some(function (z) { return !z.classList.contains('gewaehlt'); });
      alle.forEach(function (z) { z.classList.toggle('gewaehlt', an); z.setAttribute('aria-selected', an ? 'true' : 'false'); });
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
      // Klick statt Absenden: die Rückfrage bei dringenden, noch nicht gesehenen Dokumenten gilt auch für die Taste.
      var f = document.querySelector('[data-dk-erledigt]');
      if (f && !document.querySelector('.loeschen-frage')) { e.preventDefault(); var mehr = f.closest('.dk-mehr'); if (mehr) mehr.open = true; f.click(); }
    }
  });

  // Gewählte Zeile in den sichtbaren Bereich der Liste holen.
  var aktiv = document.querySelector('.dk-zeile.aktiv');
  // Nur die Liste rollen, nicht das Fenster (sonst verschwinden Seitentitel und Knopfleiste).
  var listeR = aktiv && aktiv.closest('.vg-liste');
  if (listeR && listeR.scrollHeight > listeR.clientHeight && getComputedStyle(listeR).overflowY !== 'visible') {
    var lr = listeR.getBoundingClientRect(), ar = aktiv.getBoundingClientRect();
    if (ar.top < lr.top) listeR.scrollTop -= lr.top - ar.top;
    else if (ar.bottom > lr.bottom) listeR.scrollTop += ar.bottom - lr.bottom;
  }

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
  var arbeit = document.querySelector('.dk-arbeit');
  if (lesekopf && lies(sessionStorage, 'dk-lesen') === '1' && arbeit && getComputedStyle(arbeit).display !== 'none') lesen(true);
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
    if (ziel) { e.preventDefault(); if (!e.repeat || e.key !== 'Enter') ziel.click(); }      // gehalten blättert Enter nicht ungelesen weiter
  });

  // Fundstellen im Dokument ein- und ausblenden (je Browser gemerkt).
  var stellenKnopf = document.querySelector('[data-dk-stellen]');
  if (stellenKnopf) {
    var dok = stellenKnopf.closest('.dk-dok');
    var stellenAus = function (aus) {
      dok.classList.toggle('dk-ohne-stellen', aus);
      stellenKnopf.setAttribute('aria-pressed', aus ? 'false' : 'true');
      stellenKnopf.querySelector('[data-dk-stellentext]').textContent = aus ? 'Fundstellen zeigen' : 'Fundstellen ausblenden';
    };
    stellenAus(lies(localStorage, 'dk-stellen') === 'aus');
    stellenKnopf.addEventListener('click', function () {
      var aus = !dok.classList.contains('dk-ohne-stellen');
      stellenAus(aus);
      merk(localStorage, 'dk-stellen', aus ? 'aus' : null);
    });
  }

  // Dokument fotografieren: jedes Foto im Browser verkleinern (dabei richtig herum drehen), roh schicken, Vorschau als kleine Zeichenfläche.
  var foto = document.querySelector('[data-dk-foto]');
  if (foto) {
    var fStand = foto.querySelector('[data-dk-fotostand]'), fSeiten = foto.querySelector('[data-dk-fotoseiten]');
    var fFertig = foto.querySelector('[data-dk-fotofertig]'), fWeg = foto.querySelector('[data-dk-fotoweg]'), fGrund = foto.querySelector('[data-dk-fotogrund]');
    var fZahl = parseInt(foto.dataset.zahl, 10) || 0, fLaeuft = false;
    var fZeige = function (text) {
      fStand.textContent = text || (fZahl === 0 ? 'Noch keine Seite aufgenommen.' : fZahl + (fZahl === 1 ? ' Seite aufgenommen.' : ' Seiten aufgenommen.'));
      fFertig.disabled = fWeg.disabled = fZahl === 0 || fLaeuft;
      fGrund.hidden = fZahl > 0 || fLaeuft;
      // Ein grüner Knopf: erst „Seite fotografieren“, mit der ersten Seite „Fertig“
      [[fFertig, fZahl > 0], [foto.querySelector('[data-dk-fotoknopf]'), fZahl === 0]].forEach(function (x) { x[0].classList.toggle('primary', x[1]); x[0].classList.toggle('secondary', !x[1]); });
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

  // Aktionen über dem Seitenbild: immer nur ein Feld offen; Klick daneben oder Esc schließt. „Anderer Patient“ klappt unter der Karte auf.
  var akte = Array.prototype.slice.call(document.querySelectorAll('details.dk-akt'));
  akte.forEach(function (a) { a.addEventListener('toggle', function () { if (a.open) { akte.forEach(function (x) { if (x !== a) x.open = false; }); var f = a.querySelector('input:not([type=hidden]):not([type=checkbox]), select'); if (f && f.getClientRects().length) f.focus(); } }); });
  document.addEventListener('click', function (e) { if (!e.target.closest || !e.target.closest('details.dk-akt, .loeschen-frage')) akte.forEach(function (x) { x.open = false; }); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') akte.forEach(function (x) { if (x.open) { x.open = false; e.stopPropagation(); } }); }, true);
  Array.prototype.forEach.call(document.querySelectorAll('details.dk-unter'), function (u) {
    u.addEventListener('toggle', function () { if (!u.open) return; Array.prototype.forEach.call(document.querySelectorAll('details.dk-unter'), function (x) { if (x !== u) x.open = false; }); var f = u.querySelector('input:not([type=hidden]), select'); if (f) f.focus(); });
  });
  var pkKnopf = document.querySelector('.dk-pk [data-dk-pkauf]'), pkForm = document.querySelector('[data-dk-pkform]');
  // „Patient eintragen“ in der Zeile unter den Knöpfen: öffnet dasselbe Formular oben an der Patientenkarte.
  var pkWeg = document.querySelector('.dk-grund [data-dk-pkauf]');
  if (pkWeg && !pkKnopf) pkWeg.addEventListener('click', function () { var f = document.querySelector('.dk-pk [data-dk-psuche-feld]'); if (f) { f.scrollIntoView({block: 'center'}); f.focus(); } });      // leere Karte: die Suche steht schon da
  if (pkWeg && pkKnopf && pkForm) pkWeg.addEventListener('click', function () { if (pkForm.hidden) pkKnopf.click(); pkForm.scrollIntoView({block: 'center'}); var f = pkForm.querySelector('input[type="search"]'); if (f && f.offsetParent) f.focus(); });
  if (pkKnopf && pkForm) pkKnopf.addEventListener('click', function () {
    pkForm.hidden = !pkForm.hidden; pkKnopf.setAttribute('aria-expanded', pkForm.hidden ? 'false' : 'true');
    if (!pkForm.hidden) { var f = pkForm.querySelector('input:not([type=hidden])'); if (f && f.offsetParent === null) f = pkForm.querySelector('[data-dk-phandfelder] input:not([type=hidden])'); if (f) f.focus(); }
  });

  // Absender: beim Tippen Einrichtungen aus dem Verzeichnis der Praxis vorschlagen (nie Patienten). Die Wahl füllt auch den Kurznamen.
  var absFeld = document.querySelector('input[data-dk-absender]');
  if (absFeld) {
    var absListe = null, absDa = document.getElementById(absFeld.getAttribute('list')), absKurz = absFeld.form ? absFeld.form.querySelector('[name="kurz"]') : null;
    var absLaden = function () {
      if (absListe) return;
      absListe = [];
      fetch(absFeld.dataset.dkAbsender, {credentials: 'same-origin'}).then(function (a) { return a.ok ? a.json() : null; }).then(function (d) {
        absListe = d && d.absender ? d.absender : [];
        absListe.forEach(function (x) { var o = document.createElement('option'); o.value = x.name; if (x.kurz && x.kurz !== x.name) o.label = x.kurz; absDa.appendChild(o); });
      }).catch(function () { absListe = null; });
    };
    absFeld.addEventListener('focus', absLaden);
    absFeld.addEventListener('input', function () {
      var t = (absListe || []).filter(function (x) { return x.name === absFeld.value; })[0];
      if (t && t.kurz && absKurz) absKurz.value = t.kurz;
    });
  }

  // Patient suchen: gemeinsames Suchfeld der Basis (Praxisherz.telefonbuchSuche, Regeln in docs/MODUL-GESTALTUNG.md „Patient wählen“).
  // Ein Treffer füllt das Formular und speichert gleich (danach sucht Dokumente in T2med mit der Patientennummer). Findet es nichts oder gibt
  // es das Modul Telefon nicht, trägt man von Hand ein.
  var ps = document.querySelector('[data-dk-psuche]');
  if (ps && pkForm) {
    var psFeld = ps.querySelector('[data-dk-psuche-feld]'), psStand = ps.querySelector('[data-dk-pstand]'), psHand = document.querySelector('.dk-pk [data-dk-phand]');
    var hand = pkForm.querySelector('[data-dk-phandfelder]'), quelle = pkForm.querySelector('[data-dk-pquelle]'), pForm = quelle ? quelle.form : null;
    var datum = function (iso) { var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || ''); return m ? m[3] + '.' + m[2] + '.' + m[1] : ''; };
    var geladen = false;                     // beim Laden nie ein Feld anwählen: am Handy spränge die Seite dorthin
    var leer = !pkForm.contains(ps);         // leere Karte: Suche in der Karte, „Von Hand“ und der Patient des Tabs im Streifen darunter
    var handZeigen = function (an) {
      hand.hidden = !an; if (quelle) quelle.value = '';
      if (leer) { psHand.setAttribute('aria-expanded', an ? 'true' : 'false'); pkForm.hidden = !an && !pkForm.querySelector('.dk-tabpatient'); } else psHand.hidden = an;
      if (an && geladen) { var f = hand.querySelector('input:not([type=hidden])'); if (f) f.focus(); }
    };
    var suche = window.Praxisherz && window.Praxisherz.telefonbuchSuche ? window.Praxisherz.telefonbuchSuche(psFeld, {
      liste: document.querySelector('[data-dk-ptreffer]'), nach: psFeld.closest('label'),
      nichts: 'Nicht im Verzeichnis gefunden. Bitte anders suchen oder von Hand eintragen.',
      leer: 'Das Verzeichnis ist noch leer (Praxis → Verzeichnis → Liste einlesen). Bitte von Hand eintragen.',
      ohne: function () { psHand.hidden = false; },
      waehlen: function (p) {
        if (!pForm) return;
        var setze = function (n, v) { var f = pForm.querySelector('[name="' + n + '"]'); if (f) f.value = v; };
        setze('nachname', p.nachname || ''); setze('vorname', p.vorname || ''); setze('geburtsdatum', datum(p.geburt)); setze('nummer', p.nummer || '');
        quelle.value = 'telefonbuch';
        psStand.textContent = 'Wird übernommen …';
        if (pForm.requestSubmit) pForm.requestSubmit(); else pForm.submit();
      }
    }) : null;
    // Patient dieses Tabs (aus T2med oder gewählt in einem anderen Modul, Praxisherz.patient): mit einem Klick übernehmen. Die Patientennummer
    // entscheidet wie beim Telefonbuch den Abgleich mit T2med.
    var tab = window.Praxisherz && window.Praxisherz.patient ? window.Praxisherz.patient.lesen() : null;
    if (tab && pForm && /^[0-9]{1,12}$/.test(tab.nummer || '')) {
      var teile = String(tab.nachname ? '' : tab.name || '').trim().split(/\s+/);
      var nach = tab.nachname || teile.pop() || '', vor = tab.vorname || teile.join(' ');
      var jetzt = pForm.querySelector('[name="nummer"]');
      if (nach && (!jetzt || jetzt.value !== tab.nummer)) {
        var knopf = document.createElement('button');
        knopf.type = 'button'; knopf.className = 'button secondary dk-tabpatient';
        knopf.textContent = 'Patient aus diesem Tab übernehmen: ' + (vor + ' ' + nach).trim() + (tab.geburtsdatum ? ', geb. ' + datum(tab.geburtsdatum) : '') + ' (Nr. ' + tab.nummer + ')';
        knopf.addEventListener('click', function () {
          var setze = function (n, v) { var f = pForm.querySelector('[name="' + n + '"]'); if (f) f.value = v; };
          setze('nachname', nach); setze('vorname', vor); setze('geburtsdatum', datum(tab.geburtsdatum)); setze('nummer', tab.nummer);
          quelle.value = 'telefonbuch';
          knopf.disabled = true;
          if (pForm.requestSubmit) pForm.requestSubmit(); else pForm.submit();
        });
        pkForm.insertBefore(knopf, pkForm.firstChild);
      }
    }
    if (suche) {
      ps.hidden = false;
      handZeigen(false);
      psHand.addEventListener('click', function () { handZeigen(!leer || hand.hidden); });
      if (psFeld.value.trim().length >= 2) suche.suchen();
    }
    geladen = true;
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
      if (zeilen().some(function (z) { return felder(z).nummer.value === c.dataset.nummer; })) return;
      // Nur vorgewählt (Heim des Patienten): der Klick ersetzt, sonst ginge das Fax an beide
      var vor = faxform.querySelector('[data-fx-vor]'), unberuehrt = vor && felder(vor).name.value === felder(vor).name.defaultValue && felder(vor).nummer.value === felder(vor).nummer.defaultValue;
      if (unberuehrt) vor.removeAttribute('data-fx-vor');
      var frei = unberuehrt ? vor : zeilen().filter(function (z) { var f = felder(z); return f.name.value === '' && f.nummer.value === ''; })[0] || zeilen()[0];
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

  // Patient am Fax-Entwurf gewechselt: Ein von Hand gewählter Empfänger geht mit, das vorgewählte Heim nicht
  var ppat = document.querySelector('[data-dk-pkform] input[name="empf_nummer"]');
  if (ppat && faxform && faxform.querySelector('[data-fx-empf]')) ppat.form.addEventListener('submit', function () {
    var i = faxform.querySelector('[data-fx-empf]').querySelectorAll('input');
    if (i[1].value.trim() !== '' && i[1].value !== i[1].defaultValue) { ppat.form.elements.empf_name.value = i[0].value; ppat.value = i[1].value; }
  });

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
          // Nur in T2med angekommen: Zeile still herausnehmen, damit niemand beim Lesen gestört wird
          var fort = j.angekommen === raster.dataset.dkStand && !document.querySelector('.dk-unterwegs') ? Array.prototype.filter.call(document.querySelectorAll('[data-dk-gdt]'), function (z) { return j.unterwegs.indexOf(Number(z.dataset.id)) < 0; }) : [];
          if (fort.length) {
            raster.dataset.dkStand = j.stand;
            fort.forEach(function (z) { z.remove(); });
            Array.prototype.forEach.call(document.querySelectorAll('.vg-tab.on .n, .start-tools [aria-current] .zaehler'), function (n) { n.textContent = Math.max(0, Number(n.textContent) - fort.length); });
            if (!document.querySelector('[data-dk-gdt]')) Array.prototype.forEach.call(document.querySelectorAll('[data-dk-gruppe="gdt"]'), function (g) { g.remove(); });
            return;
          }
          var offen = document.querySelector('.dk-titelfeld, [data-dk-zusfeld]:not([hidden]), .dk-antwort, .ph-antwort:not([hidden]), .dk-frage, .dk-wahlmodus, details.dk-akt[open], .dk-arbeit textarea:focus, .dk-arbeit input:focus, .dk-arbeit select:focus, .loeschen-frage');
          if (unruhig || offen) return;
          location.replace(location.pathname + location.search.replace(/([?&])(ok|fehler|s)=[^&]*&?/g, '$1').replace(/[?&]$/, ''));
        }).catch(function () { /* nächster Versuch */ });
    }, raster.hasAttribute('data-dk-eilig') ? 2500 : 8000);
  }
  // ---- E-Mails: Zeilen auf einen Ordner ziehen (mehrere mit Strg/Umschalt + Klick), „Rückgängig“, Antwortvorschläge ----
  var ordner = document.querySelector('[data-dk-ordner]');
  if (ordner) {
    var zeilen = Array.prototype.slice.call(document.querySelectorAll('[data-dk-mail]'));
    var gezogen = null, letzte = null;
    var gewaehlt = function () { return zeilen.filter(function (z) { return z.classList.contains('dk-gewaehlt'); }); };
    var schicken = function (ids, ziel, trotzdem) {
      return fetch(ordner.dataset.dkVerschieben, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf}, body: JSON.stringify({ids: ids, ziel: ziel, trotzdem: !!trotzdem})})
        .then(function (r) { return r.json().then(function (d) { return {ok: r.ok, d: d}; }); });
    };
    var neuLaden = function (ok) {
      var u = new URL(location.href);
      ['id', 'fehler', 's'].forEach(function (n) { u.searchParams.delete(n); });
      u.searchParams.set('ok', ok);
      location.href = u.toString();
    };
    // Mehrere wählen ohne Strg-Taste (Handy, Tablet): der Knopf im Listenkopf macht aus dem Antippen ein Markieren; die Leiste legt alle in einen Ordner.
    var wahl = false, wahlKnopf = document.querySelector('[data-dk-mailwahl]'), leiste = document.querySelector('[data-dk-mailstapel]'), ausgang = leiste && leiste.querySelector('[data-dk-mailexport]');
    var wahlZeigen = function () {
      if (!leiste) return;
      var n = gewaehlt().length;
      leiste.hidden = !wahl && n < 2;
      leiste.querySelector('[data-dk-stapelzahl]').textContent = n + ' gewählt';
      leiste.querySelector('[data-dk-mailschieben]').disabled = n === 0 || leiste.querySelector('[data-dk-mailziel]').value === '';
      if (ausgang) ausgang.disabled = n === 0 || ausgang.hasAttribute('data-dk-fehlt');
      wahlKnopf.classList.toggle('haupt', wahl);
      wahlKnopf.setAttribute('aria-pressed', wahl ? 'true' : 'false');
      document.body.classList.toggle('dk-wahlmodus', wahl);
    };
    // Rückfrage an Ort und Stelle: eine dringende, ärztlich noch nicht gesehene E-Mail geht nicht ohne Bestätigung in den Papierkorb
    var fragen = function (text, ids, ziel) {
      var alt = document.querySelector('.dk-frage');
      if (alt) alt.remove();
      var p = document.createElement('div'), ja = document.createElement('button'), nein = document.createElement('button');
      p.className = 'dk-frage';
      p.setAttribute('role', 'alertdialog');
      p.setAttribute('aria-label', text);
      p.appendChild(document.createTextNode(text));
      ja.type = nein.type = 'button';
      ja.className = 'button danger'; ja.textContent = 'In den Papierkorb';
      nein.className = 'button secondary'; nein.textContent = 'Abbrechen';
      p.appendChild(ja); p.appendChild(nein);
      var o = ordner.querySelector('[data-dk-ziel="' + ziel + '"]'), li = o && o.closest('li');
      if (o && o.offsetParent) (li || o).insertAdjacentElement(li ? 'beforeend' : 'afterend', p); else document.querySelector('main.dk .dk-raster, main.dk').insertAdjacentElement('beforebegin', p);
      p.scrollIntoView({block: 'nearest'});
      nein.addEventListener('click', function () { p.remove(); });
      p.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.stopPropagation(); p.remove(); } });
      ja.addEventListener('click', function () { p.remove(); verschieben(ids, ziel, true); });
      nein.focus();
    };
    var verschieben = function (ids, ziel, trotzdem) {
      ordner.setAttribute('aria-busy', 'true');
      schicken(ids, ziel, trotzdem).then(function (a) {
        if (!a.ok && a.d.frage) { ordner.removeAttribute('aria-busy'); fragen(a.d.frage, ids, ziel); return; }
        // Was vorher wo lag, merkt sich der Tab eine Minute lang – für „Rückgängig“ an der Meldung
        try { sessionStorage.setItem('dk-mail-zurueck', JSON.stringify({zeit: Date.now(), vorher: a.d.vorher || {}})); } catch (x) { /* ohne Speicher kein Rückgängig */ }
        if (!a.ok) { ordner.removeAttribute('aria-busy'); if (window.Praxisherz && Praxisherz.meldung) Praxisherz.meldung(a.d.error || 'Verschieben nicht möglich.', false); return; }
        neuLaden('mail-verschoben');
      }).catch(function () { ordner.removeAttribute('aria-busy'); });
    };
    if (wahlKnopf && leiste) {
      var wahlAus = function () { wahl = false; zeilen.forEach(function (x) { x.classList.remove('dk-gewaehlt'); }); wahlZeigen(); };
      wahlKnopf.addEventListener('click', function () { if (wahl) wahlAus(); else { wahl = true; wahlZeigen(); } });
      leiste.querySelector('[data-dk-mailaus]').addEventListener('click', wahlAus);
      leiste.querySelector('[data-dk-mailalle]').addEventListener('click', function () {
        var an = gewaehlt().length < zeilen.length;
        zeilen.forEach(function (x) { x.classList.toggle('dk-gewaehlt', an); });
        wahlZeigen();
      });
      if (ausgang) ausgang.addEventListener('click', function () {
        ausgang.disabled = true;
        fetch(ausgang.dataset.dkMailexport, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf}, body: JSON.stringify({ids: gewaehlt().map(function (x) { return Number(x.dataset.dkMail); })})})
          .then(function (r) { return r.json(); }).then(function (d) { if (d.ok) neuLaden(d.ok); else { wahlZeigen(); Praxisherz.meldung(d.error || 'Ablegen nicht möglich.', false); } })
          .catch(function () { wahlZeigen(); Praxisherz.meldung('Keine Verbindung. Bitte noch einmal versuchen.', false); });
      });
      leiste.querySelector('[data-dk-mailziel]').addEventListener('change', wahlZeigen);
      leiste.querySelector('[data-dk-mailschieben]').addEventListener('click', function () {
        var ids = gewaehlt().map(function (x) { return Number(x.dataset.dkMail); }), ziel = leiste.querySelector('[data-dk-mailziel]').value;
        if (ids.length && ziel) verschieben(ids, ziel);
      });
    }
    zeilen.forEach(function (z) {
      z.addEventListener('click', function (e) {
        if (!wahl && !e.ctrlKey && !e.metaKey && !e.shiftKey) return;
        e.preventDefault();
        if (e.shiftKey && letzte) {
          var a = zeilen.indexOf(letzte), b = zeilen.indexOf(z);
          zeilen.slice(Math.min(a, b), Math.max(a, b) + 1).forEach(function (x) { x.classList.add('dk-gewaehlt'); });
        } else z.classList.toggle('dk-gewaehlt');
        letzte = z;
        wahlZeigen();
      });
      z.addEventListener('dragstart', function (e) {
        var mit = z.classList.contains('dk-gewaehlt') ? gewaehlt() : [z];
        gezogen = mit.map(function (x) { return Number(x.dataset.dkMail); });
        mit.forEach(function (x) { x.classList.add('dk-gezogen'); });
        if (e.dataTransfer) { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', gezogen.join(',')); }
      });
      z.addEventListener('dragend', function () {
        zeilen.forEach(function (x) { x.classList.remove('dk-gezogen'); });
        gezogen = null;
        ordner.querySelectorAll('.dk-ziel').forEach(function (x) { x.classList.remove('dk-ziel'); });
      });
    });
    ordner.querySelectorAll('[data-dk-ziel]').forEach(function (o) {
      o.addEventListener('dragover', function (e) { if (gezogen) { e.preventDefault(); o.classList.add('dk-ziel'); } });
      o.addEventListener('dragleave', function () { o.classList.remove('dk-ziel'); });
      o.addEventListener('drop', function (e) {
        if (!gezogen) return;
        e.preventDefault();
        var ids = gezogen;
        o.classList.remove('dk-ziel');
        verschieben(ids, o.dataset.dkZiel);
      });
    });
    // „Rückgängig“ an der Meldung nach dem Verschieben
    var merk = null;
    try { merk = JSON.parse(sessionStorage.getItem('dk-mail-zurueck') || 'null'); } catch (x) { merk = null; }
    var hinweis = document.querySelector('main.dk p.notice[role=status]');
    if (merk && merk.vorher && Date.now() - merk.zeit < 60000 && hinweis && /[?&]ok=mail-verschoben/.test(location.search) && Object.keys(merk.vorher).length) {
      var knopf = document.createElement('button');
      knopf.type = 'button';
      knopf.className = 'dk-link dk-rueck';
      knopf.textContent = 'Rückgängig';
      hinweis.appendChild(document.createTextNode(' '));
      hinweis.appendChild(knopf);
      knopf.addEventListener('click', function () {
        knopf.disabled = true;
        var nach = {};
        Object.keys(merk.vorher).forEach(function (id) { (nach[merk.vorher[id]] = nach[merk.vorher[id]] || []).push(Number(id)); });
        var kette = Promise.resolve();
        Object.keys(nach).forEach(function (ziel) { kette = kette.then(function () { return schicken(nach[ziel], ziel, true); }); });
        kette.then(function () { sessionStorage.removeItem('dk-mail-zurueck'); neuLaden('mail-zurueck'); }).catch(function () { knopf.disabled = false; });
      });
    } else if (merk && (!/[?&]ok=mail-verschoben/.test(location.search) || Date.now() - merk.zeit >= 60000)) {
      try { sessionStorage.removeItem('dk-mail-zurueck'); } catch (x) { /* egal */ }
    }
  }
  document.querySelectorAll('[data-dk-antwort]').forEach(function (k) {
    k.addEventListener('click', function () {
      var feld = k.closest('form').querySelector('[data-dk-antworttext]');
      if (!feld) return;
      feld.value = (/^Guten Tag/.test(k.dataset.dkAntwort) ? '' : 'Guten Tag,\n\n') + k.dataset.dkAntwort;
      k.parentNode.querySelectorAll('.vg-chip').forEach(function (x) { x.classList.toggle('on', x === k); });
      feld.focus();
    });
  });
})();

// Anrufen ohne Zwischenschritt (Wunsch des Nutzers 21.12.2026): das Telefon des Arbeitsplatzes wählt sofort; danach wird das Telefonat am Dokument
// vermerkt (Formular des Knopfs) und rechts steht das Feld für die Notiz bereit. Schnellnotizen füllen das Feld.
(function () {
  'use strict';
  // Patient über die Patientenkarte angerufen (core.js): ebenfalls am Dokument vermerken
  document.addEventListener('ph-angerufen', function () { var f = document.querySelector('form.dk-telefonat'); if (f) f.submit(); });
  document.addEventListener('click', function (e) {
    var k = e.target.closest ? e.target.closest('[data-dk-anrufen]') : null;
    if (k) {
      e.preventDefault();
      if (!window.Praxisherz || !window.Praxisherz.anrufen) return;
      window.Praxisherz.anrufen(k.getAttribute('data-dk-anrufen'), k).then(function (ok) { if (ok && k.form) k.form.submit(); });
      return;
    }
    var n = e.target.closest ? e.target.closest('[data-dk-notiz]') : null;
    if (n) {
      var feld = n.form && n.form.querySelector('[data-dk-notizfeld]');
      if (!feld) return;
      var t = n.getAttribute('data-dk-notiz');
      feld.value = feld.value.trim() === '' ? t : feld.value.trim().replace(/[.;,]$/, '') + '; ' + t;
      feld.focus();
    }
  });
  // Einstellungen → Knöpfe beim Vidieren: Reihenfolge ziehen (gespeichert mit „Speichern“)
  var knoepfe = document.querySelector('[data-dk-knoepfe]'), P = window.Praxisherz;
  if (knoepfe && P && P.ziehen && P.griff) {
    Array.prototype.forEach.call(knoepfe.children, function (z) { z.prepend(P.griff()); });
    P.ziehen(knoepfe, {zeile: '.dk-kzeile', griff: '.zieh-griff', name: function (z) { return z.querySelector('input[name="text[]"]').value || 'leere Zeile'; },
      fertig: function (e) { knoepfe.insertBefore(e.zeile, e.vor); }});
  }
  var tel = location.hash === '#dk-telefonat' ? document.querySelector('#dk-telefonat [data-dk-notizfeld]') : null;
  if (tel) tel.focus();
})();

// Titel des Dokuments: anklicken (oder Stift), tippen, Enter oder Verlassen speichert, Esc bricht ab, leer = wieder der Vorschlag.
// Patient des Tabs, „Antworten“ und Aufklappziele aus der Adresse.
(function () {
  'use strict';
  var csrf = (document.querySelector('meta[name="praxisherz-csrf"]') || {}).content || '';
  var h = document.querySelector('h2[data-dk-titel]'), laeuft = null, wartet = [], gescheitert = false;
  // Titel und Zusammenfassung speichern im Hintergrund. laeuft = Versprechen auf true (alles gespeichert) oder false (etwas ging schief).
  // wartet: je Feld eine Funktion, die ein offenes, geändertes Feld jetzt speichert; true, wenn es etwas zu speichern gab.
  var merken = function (p) {
    var alle = Promise.all([laeuft || true, p]).then(function (r) { if (laeuft === alle) laeuft = null; gescheitert = !(r[0] && r[1]); return !gescheitert; });
    laeuft = alle;
  };
  var strgS = function (e) { return (e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey && (e.key || '').toLowerCase() === 's'; };
  if (h) {
    var knopf = h.querySelector('.dk-titel'), stift = document.querySelector('[data-dk-titelstift]'), raster = document.querySelector('[data-dk-stand]');
    var alle = function (t) {
      knopf.textContent = t;
      Array.prototype.forEach.call(document.querySelectorAll('[data-dk-lesetitel], .dk-zeile[data-id="' + h.dataset.id + '"] [data-dk-zeilentitel]'), function (x) { x.textContent = t; });
    };
    var auf = function (getippt) {
      if (h.querySelector('.dk-titelfeld')) return;
      var alt = knopf.textContent, fertig = false, f = document.createElement('input');
      f.className = 'dk-titelfeld'; f.type = 'text'; f.maxLength = Number(h.dataset.max) || 150; f.value = typeof getippt === 'string' ? getippt : alt;
      f.setAttribute('aria-label', 'Titel des Dokuments'); f.placeholder = h.dataset.vorschlag; f.title = 'Enter speichert, Esc bricht ab, leer = Vorschlag';
      knopf.hidden = true; if (stift) stift.hidden = true;
      h.appendChild(f); if (typeof getippt !== 'string') { f.focus(); f.select(); }
      var zu = function () { fertig = true; f.remove(); knopf.hidden = false; if (stift) stift.hidden = false; };
      var speichern = function () {
        if (fertig) return;
        var neu = f.value.trim();
        if (neu === alt) { zu(); return; }
        zu(); alle(neu || h.dataset.vorschlag);
        merken(fetch(h.dataset.dkTitel, {method: 'POST', keepalive: true, credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf}, body: JSON.stringify({id: Number(h.dataset.id), titel: neu})})
          .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error(j.error || 'Speichern nicht möglich (HTTP ' + r.status + ').'); return j; }); })
          .then(function (j) {
            alle(j.titel); h.dataset.vorschlag = j.vorschlag;
            if (raster && j.stand) raster.dataset.dkStand = j.stand;
            var t = document.querySelector('[data-dk-aktetext]');
            if (t && j.akte && t.value === t.defaultValue) { t.value = j.akte; t.defaultValue = j.akte; }
            return true;
          })
          // Nichts Getipptes verlieren: Das Feld geht mit dem Text wieder auf
          .catch(function (x) { alle(alt); auf(neu); if (window.Praxisherz && window.Praxisherz.meldung) window.Praxisherz.meldung(x.message === 'Failed to fetch' ? 'Keine Verbindung zum Server.' : x.message, false, h); return false; }));
      };
      jetzt = function () { if (fertig || f.value.trim() === alt) return false; speichern(); return true; };
      f.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || strgS(e)) { e.stopPropagation(); e.preventDefault(); speichern(); knopf.focus(); }
        else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); zu(); knopf.focus(); }
      });
      f.addEventListener('blur', speichern);
    };
    var jetzt = function () { return false; };
    wartet.push(function () { return jetzt(); });
    knopf.addEventListener('click', function () { auf(); });
    if (stift) stift.addEventListener('click', function () { auf(); });
  }

  // Zusammenfassung: Text oder Stift anklicken, tippen; beim Verlassen des Feldes ist gespeichert, Esc verwirft. „KI-Text wiederherstellen“ holt den Text der KI zurück.
  var z = document.querySelector('[data-dk-zus]');
  if (z) {
    var karte = z.closest('.dk-zusk'), text = z.querySelector('[data-dk-zustext]'), kasten = z.querySelector('[data-dk-zusfeld]'), feld = kasten.querySelector('textarea');
    var zstift = karte.querySelector('[data-dk-zusstift]'), marke = karte.querySelector('[data-dk-zusmarke]'), kiKnopf = z.querySelector('[data-dk-zuski]');
    var spaeter = null;
    var hoehe = function () { feld.style.height = 'auto'; feld.style.height = Math.min(480, feld.scrollHeight + 4) + 'px'; };
    var zeigen = function (t) {
      text.textContent = t || 'Zusammenfassung schreiben …';
      text.classList.toggle('leer', !t);
      Array.prototype.forEach.call(document.querySelectorAll('.dk-lk-zus'), function (x) { x.textContent = t; });
    };
    var zuklappen = function () { kasten.hidden = true; text.hidden = false; if (zstift) zstift.hidden = false; };
    var senden = function (daten, alt) {
      daten.id = Number(z.dataset.id);
      merken(fetch(z.dataset.dkZus, {method: 'POST', keepalive: true, credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf}, body: JSON.stringify(daten)})
        .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error(j.error || 'Speichern nicht möglich (HTTP ' + r.status + ').'); return j; }); })
        .then(function (j) {
          if (document.activeElement !== feld) feld.value = j.text;            // wer schon weitertippt, behält seinen Text
          feld.defaultValue = j.text; zeigen(j.text);
          marke.textContent = j.marke; marke.hidden = !j.marke; marke.classList.toggle('opt', j.marke === 'KI');
          kiKnopf.hidden = !j.ki;
          var raster = document.querySelector('[data-dk-stand]'), t = document.querySelector('[data-dk-aktetext]');
          if (raster && j.stand) raster.dataset.dkStand = j.stand;
          if (t && j.akte && t.value === t.defaultValue) { t.value = j.akte; t.defaultValue = j.akte; }
          if (daten.ki && alt && alt !== j.text && window.Praxisherz && window.Praxisherz.rueckgaengig) window.Praxisherz.rueckgaengig('KI-Text wiederhergestellt.', function () { zeigen(alt); senden({text: alt}, j.text); });
          return true;
        })
        .catch(function (x) {
          // Nichts Getipptes verlieren: Das Feld geht mit dem Text wieder auf
          zeigen(alt); clearTimeout(spaeter); if (daten.text !== undefined) { feld.value = daten.text; kasten.hidden = false; text.hidden = true; }
          if (window.Praxisherz && window.Praxisherz.meldung) window.Praxisherz.meldung(x.message === 'Failed to fetch' ? 'Keine Verbindung zum Server.' : x.message, false, karte);
          return false;
        }));
    };
    var zauf = function () { if (!kasten.hidden) return; text.hidden = true; if (zstift) zstift.hidden = true; kasten.hidden = false; hoehe(); feld.focus(); };
    text.addEventListener('click', function () { if (String(window.getSelection && window.getSelection()) === '') zauf(); });
    if (zstift) zstift.addEventListener('click', zauf);
    feld.addEventListener('input', hoehe);
    // Strg + S speichert dieses Feld; sonst nähme die Tastaturhilfe der Basis den ersten „Speichern“-Knopf der Seite (Angaben) und der Text wäre weg
    feld.addEventListener('keydown', function (e) { if (strgS(e)) { e.preventDefault(); e.stopPropagation(); feld.blur(); return; } if (e.key === 'Escape') { gescheitert = false; e.preventDefault(); e.stopPropagation(); feld.value = feld.defaultValue; zuklappen(); if (zstift) zstift.focus(); } });
    var ablegen = function () {
      var alt = feld.defaultValue, neu = feld.value.trim();
      if (kasten.hidden || neu === alt.trim()) return false;
      zeigen(neu); senden({text: neu}, alt); return true;
    };
    wartet.push(function () { var da = ablegen(); if (da) zuklappen(); return da; });
    feld.addEventListener('blur', function () {
      if (kasten.hidden) return;
      // Erst nach dem Klick zuklappen: Sonst rutscht der Knopf weg, auf den gerade geklickt wird
      spaeter = setTimeout(function () { if (document.activeElement !== feld) zuklappen(); }, 200);
      if (!ablegen()) feld.value = feld.defaultValue;
    });
    kiKnopf.addEventListener('mousedown', function (e) { if (!kasten.hidden) e.preventDefault(); });      // Feld nicht erst speichern, wenn gleich der alte Text kommt
    kiKnopf.addEventListener('click', function () {
      var alt = kasten.hidden ? feld.defaultValue : feld.value.trim();       // auch gerade erst Getipptes kommt mit „Rückgängig“ zurück
      feld.value = feld.defaultValue; zuklappen(); senden({ki: true}, alt);
    });
  }

  // Wer Titel oder Zusammenfassung ändert und gleich „In die Akte“ oder „Gesehen“ drückt: erst zu Ende speichern. Scheitert das, bleibt die Seite
  // mit dem offenen Feld und der Meldung stehen; der nächste Knopfdruck versucht es wieder.
  document.addEventListener('submit', function (e) {
    if (e.defaultPrevented) return;
    if (!laeuft) wartet.forEach(function (f) { f(); });
    if (!laeuft) return;
    e.preventDefault();
    var form = e.target, wer = e.submitter;
    laeuft.then(function (gut) { if (!gut) return; if (form.requestSubmit) form.requestSubmit(wer && wer.form === form ? wer : undefined); else form.submit(); });
  }, true);

  window.addEventListener('beforeunload', function (e) {
    if (gescheitert && document.querySelector('.dk-titelfeld, [data-dk-zusfeld]:not([hidden])')) { e.preventDefault(); e.returnValue = ''; }
  });

  // „Patient erinnern“: Abstand antippen setzt den Tag; darunter steht, ab wann erinnert wird (Vorlauf des Anlasses). Vorgemerkt wird erst mit „Vormerken“.
  function erinnernZeigen(form) {
    var tag = form.elements.termin.value, wahl = form.elements.anlass, zeile = form.querySelector('[data-dk-erab]');
    Array.prototype.forEach.call(form.querySelectorAll('[data-dk-abstand]'), function (c) { var an = c.getAttribute('data-dk-abstand') === tag; c.classList.toggle('on', an); c.setAttribute('aria-pressed', an ? 'true' : 'false'); });
    var wochen = parseInt(wahl.options[wahl.selectedIndex].getAttribute('data-vorlauf'), 10) || 0, t = /^\d{4}-\d{2}-\d{2}$/.test(tag) ? new Date(tag + 'T12:00:00') : null;
    zeile.hidden = !t || !wochen;
    if (!t || !wochen) return;
    t.setDate(t.getDate() - 7 * wochen);
    zeile.textContent = 'Erinnert wird ' + (t <= new Date() ? 'schon jetzt' : 'ab ' + t.toLocaleDateString('de-DE', {day: '2-digit', month: '2-digit', year: 'numeric'})) + ' (' + (wochen === 1 ? '1 Woche' : wochen + ' Wochen') + ' vorher).';
  }
  Array.prototype.forEach.call(document.querySelectorAll('form[data-dk-erinnern]'), erinnernZeigen);
  document.addEventListener('click', function (e) {
    var c = e.target.closest && e.target.closest('[data-dk-abstand]');
    if (!c) return;
    c.form.elements.termin.value = c.getAttribute('data-dk-abstand'); erinnernZeigen(c.form);
  });
  document.addEventListener('change', function (e) { var f = e.target.form; if (f && f.hasAttribute('data-dk-erinnern')) erinnernZeigen(f); });

  // Geöffnetes Dokument eines sicher zugeordneten Patienten: dieser Patient gilt in diesem Tab auch für die anderen Module.
  var pk = document.querySelector('[data-dk-patient]'), P = window.Praxisherz && window.Praxisherz.patient;
  if (pk && P && P.waehlen) {
    var p = null, da = P.lesen();
    try { p = JSON.parse(pk.dataset.dkPatient); } catch (e) { p = null; }
    if (p && p.nummer && (!da || String(da.nummer || '') !== p.nummer)) P.waehlen({quelle: 'telefonbuch', vorname: p.vorname, nachname: p.nachname, geburtsdatum: p.geburtsdatum, nummer: p.nummer});
  }

  // Eben mitgeteilt: „Rückgängig“ steht oben, das Feld bleibt zu (die Basis klappt nach einer Aktion sonst wieder auf, was offen war)
  if (/[?&]mt=\d/.test(location.search)) window.addEventListener('load', function () { Array.prototype.forEach.call(document.querySelectorAll('.dk-mtfeld[open]'), function (d) { d.open = false; }); });

  // Merkblätter: Patient des Tabs oben; ist einer gewählt, klappt „Merkblatt geben“ in seiner Karte gleich auf (dasselbe Bauteil wie in jeder Patientenkarte).
  var mbp = document.querySelector('[data-dk-mbpatient]');
  if (mbp && window.Praxisherz && window.Praxisherz.patientWahl) {
    var mbhin = document.querySelector('[data-dk-mbhinweis]'), mbauf = false;
    window.Praxisherz.patientWahl(mbp, {modul: 'dokumente', csrf: csrf, waehlen: function () { mbauf = false; if (mbhin) mbhin.hidden = true; }, entfernen: function () { if (mbhin) mbhin.hidden = false; }});
    new MutationObserver(function () {
      var f = mbp.querySelector('.pk-merk'), b = f && f.id ? mbp.querySelector('[data-pk-klappe="' + f.id + '"]') : null;
      if (b && f.hidden && !mbauf) { mbauf = true; b.click(); if (document.activeElement && document.activeElement !== document.body) document.activeElement.blur(); }
    }).observe(mbp, {childList: true, subtree: true});
  }

  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('[data-dk-antworten]');
    if (!a) return;
    var d = document.getElementById('dk-antwort');
    if (!d) return;
    e.preventDefault(); d.open = true; d.scrollIntoView({block: 'center'});
    var t = d.querySelector('textarea'); if (t) t.focus({preventScroll: true});
  });
  if (location.hash === '#scan-fehler' || location.hash === '#dk-akte') { var z = document.getElementById(location.hash.slice(1)); if (z) z.open = true; }
  // Am Handy führt das Hochladen zuerst in die Liste; der aktive Reiter soll dort sichtbar sein.
  Array.prototype.forEach.call(document.querySelectorAll('.dk .vg-reiter, .dk .start-tools, .dk .dk-ordner ul'), function (l) {
    var an = l.querySelector('.on, .primary, [aria-current]');
    if (an && l.scrollWidth > l.clientWidth) l.scrollLeft = an.offsetLeft - l.offsetLeft - (l.clientWidth - an.offsetWidth) / 2;
  });
})();

// „Auf die Liste“ für den nächsten Kontakt: Die Liste selbst gehört der Patientenkarte (core.js, Ereignis ph-liste, Praxisherz.liste). Hier die Marken am Dokument und
// in der Liste links sowie derselbe Vorschlag noch einmal beim Vidieren (oben, im Lesemodus und unter dem Brief), vorher änderbar.
(function () {
  'use strict';
  var P = window.Praxisherz, karte = null, zuvor = null, lauf = null, alle = function (was, tun) { Array.prototype.forEach.call(document.querySelectorAll(was), tun); };
  if (!P || !P.liste) return;

  document.addEventListener('ph-liste', function (e) {
    var id = e.detail.vorgang, da = e.detail.stand === 'offen', fremd = document.querySelector('[data-dk-listefremd]');
    if (!id || !e.target.closest('.dk-pk')) return;
    karte = e.target;
    // Laut Datei steht das Dokument auf einer Liste, auf der dieses Patienten aber nicht: der Patient wurde inzwischen geändert
    var woanders = fremd && (zuvor === null ? e.detail.stand === '' : !fremd.hidden && !da);
    if (fremd) fremd.hidden = !woanders;
    if (zuvor !== null || !woanders) alle('[data-dk-aufliste="' + CSS.escape(id) + '"]', function (m) { m.hidden = !da && !woanders; });
    zuvor = da;
    alle('[data-dk-nk]', function (k) {
      k.hidden = da;
      if (da) zu(k);
    });
  });

  /** Offen ersetzt das Feld den Knopf: „Auf die Liste“ steht nie zweimal da. */
  function zu(k) { var b = k.querySelector('[data-dk-nkauf]'); k.querySelector('.dk-nkfeld').hidden = true; b.hidden = false; b.setAttribute('aria-expanded', 'false'); }

  /** Vorschlag als Felder, dieselben Klassen wie an der Karte. Steht womöglich im Formular „Gesehen“: Die Felder haben keinen Namen, Enter setzt auf die Liste. */
  function bauen(k) {
    var v = JSON.parse(karte.getAttribute('data-pk-liste') || '{}'), texte = v.auswahl && v.auswahl.length ? v.auswahl : [v.text || ''], feld = k.querySelector('.dk-nkfeld'), paare = [];
    var knopf = document.createElement('button'), ab = document.createElement('button'), melden = document.createElement('p');
    feld.replaceChildren();
    texte.forEach(function (t, n) {
      var z = document.createElement('div'), i = document.createElement('input'), c = null;
      z.className = 'kl-wahl'; i.value = t; i.maxLength = 200; i.autocomplete = 'off'; i.className = 'dk-nktext'; i.setAttribute('aria-label', texte.length > 1 ? 'Punkt ' + (n + 1) : 'Text');
      if (texte.length > 1) {
        c = document.createElement('input'); c.type = 'checkbox'; c.checked = true; c.setAttribute('aria-label', 'Auswählen: ' + t); z.appendChild(c);
        i.addEventListener('input', function () { c.checked = true; });
      }
      z.appendChild(i); feld.appendChild(z); paare.push([c, i]);
    });
    knopf.type = 'button'; knopf.className = 'button primary mit-icon'; knopf.appendChild(P.symbol('plus')); knopf.appendChild(document.createTextNode('Auf die Liste'));
    if (v.dringend) knopf.setAttribute('data-frage', 'Dringend. Trotzdem erst beim nächsten Kontakt?');
    melden.className = 'dk-klein dk-nkmeldung'; melden.setAttribute('role', 'alert');
    ab.type = 'button'; ab.className = 'button secondary'; ab.textContent = 'Abbrechen'; ab.addEventListener('click', function () { zu(k); k.querySelector('[data-dk-nkauf]').focus(); });
    feld.appendChild(knopf); feld.appendChild(ab); feld.appendChild(melden);
    knopf.addEventListener('click', function () {
      var gewaehlt = paare.filter(function (p) { return (!p[0] || p[0].checked) && p[1].value.trim(); }).map(function (p) { return p[1].value; });
      if (!gewaehlt.length) { paare[0][1].focus(); return; }
      knopf.disabled = true; melden.textContent = '';
      lauf = P.liste(karte, 'liste-neu', {texte: gewaehlt, woher: v.woher || ''}).then(function (ok) {
        lauf = null; knopf.disabled = false;
        if (!ok) melden.textContent = 'Nicht auf der Liste. Bitte noch einmal versuchen.';
        return ok;
      });
    });
    feld.onkeydown = function (e) {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); zu(k); k.querySelector('[data-dk-nkauf]').focus(); }
      else if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); if (!e.repeat) knopf.click(); }
    };
    return paare[0][1];
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-dk-nkauf]'), k = b && b.closest('[data-dk-nk]');
    if (!k || !karte) return;
    var auf = k.querySelector('.dk-nkfeld').hidden;
    alle('[data-dk-nk]', zu);
    if (!auf) return;
    var erstes = bauen(k);
    k.querySelector('.dk-nkfeld').hidden = false; b.hidden = true; b.setAttribute('aria-expanded', 'true');
    erstes.focus({preventScroll: true}); erstes.select(); k.querySelector('.dk-nkfeld').scrollIntoView({block: 'nearest'});
  });

  // „Gesehen“ blättert weiter: vorher einen laufenden Schritt abwarten; ein offenes Feld einmal melden, statt das Getippte still zu verwerfen
  document.addEventListener('submit', function (e) {
    var f = e.target, k = document.querySelector('[data-dk-nk]:has(.dk-nkfeld:not([hidden]))');
    if (!f.matches('#dk-gesehen, #dk-gesehen-lesen')) return;
    if (lauf) { e.preventDefault(); e.stopImmediatePropagation(); var mit = e.submitter; lauf.then(function (ok) { if (ok) f.requestSubmit(mit); }); return; }
    if (!k || k.dkGesagt) return;
    e.preventDefault(); e.stopImmediatePropagation(); k.dkGesagt = true;
    k.querySelector('.dk-nkmeldung').textContent = 'Steht noch nicht auf der Liste. „Gesehen“ geht jetzt ohne weiter.';
    k.scrollIntoView({block: 'nearest'}); k.querySelector('.button.primary').focus({preventScroll: true});
  }, true);
})();
