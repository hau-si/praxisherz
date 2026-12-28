// Signatur: Aufklappbereiche per Adresse öffnen (#vorlagen) und Löschen bestätigen. Keine Inline-Skripte (CSP).
(function () {
  'use strict';
  // Auftrag aus Personal oder dem Verzeichnis ist mit diesem Aufruf eingelöst: aus der Adresse nehmen, sonst löste ihn jedes Neuladen (auch das von selbst
  // nach der Unterschrift) noch einmal ein und zeigte „Diesen Auftrag gibt es nicht (mehr)“.
  (function () {
    var u = new URL(location.href), da = false;
    ['auskunft', 'personal'].forEach(function (f) { if (u.searchParams.has(f)) { u.searchParams.delete(f); da = true; } });
    if (da) history.replaceState(null, '', u.pathname + u.search + u.hash);
  })();
  var ANFANG = location.hash || '';   // vor dem Aufräumen der Adresse merken (Start aus T2med oder Übergabe der Kasse)
  function oeffneAusAdresse() {
    var id = (location.hash || '').replace(/^#/, '');
    if (!/^[a-z-]{1,30}$/.test(id)) return;
    var el = document.getElementById(id);
    if (el && el.tagName === 'DETAILS') { el.open = true; el.scrollIntoView(); }
  }
  function anredeWert(g) { return /^(male|female|other)$/.test(String(g || '')) ? g : ''; }
  /** Unter 18 bleibt die Anrede ohne „Herr/Frau“ (wie PraxisherzModul::anrede), außer jemand wählt sie von Hand. */
  function minderjaehrig(iso) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(iso || ''));
    return !!m && new Date(+m[1] + 18, +m[2] - 1, +m[3]) > new Date();
  }
  // Weitere Patientendaten (aus T2med oder der Kasse) in die Felder eintragen; das Aufklappfeld öffnet sich, sobald etwas drinsteht.
  function kontaktFuellen(d) {
    var geb = String(d.geburtsdatum || '');
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(geb);
    if (m) geb = m[3] + '.' + m[2] + '.' + m[1];
    var feldWert = function (id, w) { var f = document.getElementById(id); if (f && w) { f.value = w; return true; } return false; };
    feldWert('n-vorname', String(d.vorname || '').slice(0, 80)); feldWert('n-nachname', String(d.nachname || '').slice(0, 80));
    // Auch leeren: Stand im Tab noch ein anderer Patient, darf seine Anrede nicht stehen bleiben.
    var gf = document.getElementById('n-geschlecht');
    if (gf && gf.hasAttribute('data-wieder')) gf.removeAttribute('data-wieder');      // nach einer Fehlermeldung: die Wahl von eben
    else if (gf) gf.value = minderjaehrig(d.geburtsdatum) ? '' : anredeWert(d.geschlecht);
    // Übernahme in T2med nur, wenn der Aufruf aus T2med kam (Patienten-ID vorhanden): Ausgangswerte merken, Häkchen anbieten.
    if (/^[A-Za-z0-9._-]{1,64}$/.test(String(d.patient_id || ''))) {
      feldWert('n-patient-id', d.patient_id); feldWert('n-telefon-alt', String(d.telefon || '').slice(0, 40)); feldWert('n-email-alt', String(d.email || '').slice(0, 254));
      var kb = document.getElementById('n-kontakt-box'); if (kb) kb.hidden = false;
    }
    var werte = { 'n-geburtsdatum': geb.slice(0, 20), 'n-telefon': String(d.telefon || '').slice(0, 40), 'n-email': String(d.email || '').slice(0, 254), 'n-adresse': String(d.adresse || '').slice(0, 200) };
    var etwas = false;
    Object.keys(werte).forEach(function (id) { var f = document.getElementById(id); if (f && werte[id]) { f.value = werte[id]; etwas = true; } });
    var box = document.getElementById('n-kontakt');
    if (box && etwas) box.open = true;
  }
  // Patient ist vorgewählt (aus T2med oder der Kasse): Patientenkarte oben füllen (Entwurf B3), Namensfeld ausblenden.
  var RUECKWEG = /^\/[a-z0-9-]{1,31}\/$/;
  function patientZeigen(quelle, d) {
    var kasten = document.getElementById('n-gewaehlt'), feld = document.getElementById('n-patient-feld'), name = document.getElementById('n-patient');
    if (!kasten || !feld || !name || !name.value) return;
    document.getElementById('n-gewaehlt-anzeige').hidden = false; document.getElementById('n-gewaehlt-weg').hidden = false;
    var t2med = quelle === 't2med' || d.t2med === true;
    document.getElementById('n-gewaehlt-marke').classList.toggle('neutral', !t2med);
    document.getElementById('n-gewaehlt-quelle').textContent = t2med ? 'T2med' : (quelle === 'kasse' ? 'Kasse' : 'Patient');
    // „Mustermann, Max“ wie auf allen Patientenkarten; ohne getrennte Namen so, wie der Name kommt
    var nach = String(d.nachname || '').trim(), vorn = String(d.vorname || '').trim();
    document.getElementById('n-gewaehlt-name').textContent = nach && vorn ? nach + ', ' + vorn : name.value;
    var geb = String(d.geburtsdatum || ''), m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(geb);
    document.getElementById('n-gewaehlt-info').textContent = [geb ? 'geb. ' + (m ? m[3] + '.' + m[2] + '.' + m[1] : geb) : '', d.nummer ? 'Nr. ' + d.nummer : ''].filter(Boolean).join(' · ');
    akteSetzen(kasten, String(d.nummer || ''));
    var marke = document.querySelector('meta[name="praxisherz-csrf"]');
    if (window.Praxisherz && window.Praxisherz.karteWer) window.Praxisherz.karteWer(kasten, { nummer: d.nummer, vorname: nach ? vorn : '', nachname: nach || name.value, geburtsdatum: geb }, { von: 'signatur', marke: marke ? marke.content : '' });
    var zk = document.getElementById('n-zur-kasse');
    if (zk) {
      // Aus der Kasse: Rückweg dorthin. Direkt aus T2med: Übergabe an die Kasse mit dem T2med-Zugang (Zahlung wird dort in die Akte geschrieben).
      var weg = quelle === 'kasse' && RUECKWEG.test(String(d.zurueck || ''));
      var uebergabe = quelle === 't2med' && !!kasten.getAttribute('data-kasse') && /^[A-Za-z0-9._-]{1,128}$/.test(String(d.kontext || ''));
      zk.hidden = !weg && !uebergabe;
      zk.href = weg ? d.zurueck : '#';
      if (uebergabe) zk.setAttribute('data-kontext', d.kontext); else zk.removeAttribute('data-kontext');
    }
    feld.hidden = true;
    einwilligungenLaden();
  }
  // Klick auf Herz oder Name öffnet die Akte in T2med (core.js, gleich in allen Modulen), wenn die Patientennummer bekannt ist.
  function akteSetzen(kasten, nummer) {
    var nr = nummer.replace(/^0+/, ''), csrfMeta = document.querySelector('meta[name="praxisherz-csrf"]');
    var an = /^[1-9][0-9]{0,11}$/.test(nr) && !!csrfMeta;
    kasten.classList.toggle('mit-akte', an);
    if (an) { kasten.setAttribute('data-pk-nummer', nr); kasten.setAttribute('data-pk-modul', 'signatur'); kasten.setAttribute('data-pk-csrf', csrfMeta.content); }
    else ['data-pk-nummer', 'data-pk-modul', 'data-pk-csrf'].forEach(function (a) { kasten.removeAttribute(a); });
    var hinweis = document.getElementById('n-gewaehlt-akte'); if (hinweis) hinweis.hidden = !an;
    ['n-gewaehlt-marke', 'n-gewaehlt-name'].forEach(function (id) {
      var e = document.getElementById(id); if (!e) return;
      e.classList.toggle('pk-akte', an);
      if (an) e.title = 'Patientenakte in T2med öffnen'; else e.removeAttribute('title');
    });
  }
  // Einwilligungen mit Ablauf: je Vorlage „gültig bis …“ bzw. „abgelaufen am …“ für den gewählten Patienten.
  var ewZeit = null;
  function einwilligungenLaden() {
    var zeilen = document.querySelectorAll('input[name="vorlage_id"][data-ablauf]');
    if (!zeilen.length) return;
    var wert = function (id) { var e = document.getElementById(id); return e ? e.value.trim() : ''; };
    var q = { patient_id: wert('n-patient-id'), name: wert('n-patient'), geb: wert('n-geburtsdatum') }, marke = document.querySelector('meta[name="praxisherz-csrf"]');
    document.querySelectorAll('.us-gueltig').forEach(function (s) { s.hidden = true; s.textContent = ''; });
    if (!q.patient_id && !(q.name && q.geb)) return;
    var basisEw = (location.pathname.match(/^\/[a-z0-9-]{1,31}/) || ['/signatur'])[0];
    fetch(basisEw + '/einwilligungen', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Praxisherz-Csrf': marke ? marke.content : '' }, body: JSON.stringify(q) })
      .then(function (r) { return r.ok ? r.json() : { einwilligungen: [] }; })
      .then(function (j) {
        (j.einwilligungen || []).forEach(function (e) {
          document.querySelectorAll('input[name="vorlage_id"][data-ablauf][data-original="' + parseInt(e.vorlage, 10) + '"]').forEach(function (r) {
            var s = r.closest('.us-dok').querySelector('.us-gueltig'); if (!s) return;
            s.textContent = e.gueltig ? 'Einwilligung gültig bis ' + e.bis : 'Einwilligung abgelaufen am ' + e.bis;
            s.className = 'us-gueltig tag ' + (e.gueltig ? 'ok' : 'warn'); s.hidden = false;
          });
        });
      })
      .catch(function () { /* ohne Antwort keine Anzeige */ });
  }
  ['n-patient', 'n-geburtsdatum'].forEach(function (id) {
    var e = document.getElementById(id);
    if (e) e.addEventListener('input', function () { clearTimeout(ewZeit); ewZeit = setTimeout(einwilligungenLaden, 500); });
  });
  // Der Patient bleibt im Tab erhalten (Seitenwechsel, neuer Vorgang, Wechsel zur Kasse und zurück), bis „Entfernen“.
  var SP = 'sg-patient', ZURUECK = 'sg-zurueck';
  // Patient dieses Tabs für alle Module (core.js): „ph“ = Kennung, unter der Signatur ihn führt. Aufruf aus T2med = neu merken,
  // Übernahme bzw. Übergabe der Kasse = Kennung des Tabs.
  var PH = window.Praxisherz && window.Praxisherz.patient;
  var BASIS = (location.pathname.match(/^\/[a-z0-9-]{1,31}/) || ['/signatur'])[0];
  function merken(quelle, d, ph) {
    if (!ph && PH) {
      var csrfMeta = document.querySelector('meta[name="praxisherz-csrf"]');
      ph = quelle === 't2med' && d.kontext ? PH.merken({ modul: 'signatur', pfad: BASIS, ref: d.kontext, csrf: csrfMeta ? csrfMeta.content : '', name: d.patient, vorname: d.vorname, nachname: d.nachname,
        geburtsdatum: d.geburtsdatum, nummer: d.nummer, geschlecht: d.geschlecht })
        : (PH.lesen() || {}).id || '';
    }
    try { sessionStorage.setItem(SP, JSON.stringify({ quelle: quelle, d: d, ph: ph || '' })); } catch (e) { /* ohne sessionStorage */ }
  }
  function gemerkt() { try { var g = JSON.parse(sessionStorage.getItem(SP) || 'null'); return g && g.d && (g.quelle === 'kasse' || g.quelle === 't2med') ? g : null; } catch (e) { return null; } }
  (function () {
    var weg = document.getElementById('n-gewaehlt-weg');
    if (!weg) return;
    weg.addEventListener('click', function () {
      var form = document.getElementById('n-form');
      ['n-patient', 'n-kontext', 'n-patient-id', 'n-telefon-alt', 'n-email-alt', 'n-vorname', 'n-nachname', 'n-geburtsdatum', 'n-telefon', 'n-email', 'n-adresse', 'n-leistungen', 'n-labor', 'n-quelle', 'n-quelle-ref'].forEach(function (id) { var f = document.getElementById(id); if (f) f.value = ''; });
      var g = document.getElementById('n-geschlecht'); if (g) g.value = '';
      ['n-leistung', 'n-betrag'].forEach(function (id) { var f = document.getElementById(id); if (f) { f.value = ''; f.readOnly = false; } });
      var l = document.getElementById('n-liste'); if (l) l.hidden = true;
      var kb = document.getElementById('n-kontakt-box'); if (kb) kb.hidden = true;
      Array.prototype.forEach.call(form.querySelectorAll('p.notice, p.error'), function (p) { p.remove(); });
      document.getElementById('n-gewaehlt-anzeige').hidden = true; document.getElementById('n-gewaehlt-weg').hidden = true; document.getElementById('n-gewaehlt-quelle').textContent = 'Patient'; document.getElementById('n-patient-feld').hidden = false;
      document.getElementById('n-gewaehlt-marke').classList.add('neutral');
      akteSetzen(document.getElementById('n-gewaehlt'), '');
      if (window.Praxisherz && window.Praxisherz.karteWer) window.Praxisherz.karteWer(document.getElementById('n-gewaehlt'), null);
      var zk = document.getElementById('n-zur-kasse'); if (zk) zk.hidden = true;
      try { sessionStorage.removeItem(SP); sessionStorage.removeItem(ZURUECK); } catch (e) { /* ohne sessionStorage */ }
      if (PH) PH.vergessen();   // auch in den anderen Modulen dieses Tabs
      document.getElementById('n-patient').focus();
    });
  })();
  // „Zur Kasse“ bei Patienten direkt aus T2med: Übergabe anlegen und im selben Tab zur Kasse (dort erscheint der Patient oben).
  document.addEventListener('click', function (e) {
    var zk = e.target && e.target.closest ? e.target.closest('#n-zur-kasse[data-kontext]') : null;
    if (!zk) return;
    e.preventDefault();
    var csrf = document.querySelector('meta[name="praxisherz-csrf"]');
    var basis = (location.pathname.match(/^\/[a-z0-9-]{1,31}/) || ['/signatur'])[0];
    zk.setAttribute('aria-busy', 'true');
    fetch(basis + '/zur-kasse', { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ 'praxisherz-csrf': csrf ? csrf.content : '', kontext: zk.getAttribute('data-kontext') }) })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (a) {
        zk.removeAttribute('aria-busy');
        if (a.ok && /^\/[a-z0-9-]{1,31}\/#uebergabe=[0-9a-f]{32}$/.test(a.j.url || '')) { location.href = a.j.url; return; }
        window.Praxisherz.meldung(a.j.error || 'Die Übergabe an die Kasse ist nicht möglich.', false, zk);
      })
      .catch(function () { zk.removeAttribute('aria-busy'); window.Praxisherz.meldung('Keine Verbindung zum Server.', false, zk); });
  });
  // Platzhalter-Knöpfe in den Vorlagen: {{name}} an der Cursorstelle des Textfelds einfügen.
  document.addEventListener('click', function (e) {
    var b = e.target && e.target.closest ? e.target.closest('[data-platzhalter]') : null;
    if (!b) return;
    var t = document.getElementById(b.getAttribute('data-ziel') || '');
    if (!t) return;
    var w = b.getAttribute('data-platzhalter'), von = t.selectionStart, bis = t.selectionEnd;
    if (typeof von !== 'number') { von = bis = t.value.length; }
    t.value = t.value.slice(0, von) + w + t.value.slice(bis);
    t.focus(); t.selectionStart = t.selectionEnd = von + w.length;
  });
  function t2medUebernehmen(j) {
    var feld = document.getElementById('n-patient'); if (!feld) return;
    feld.value = String(j.patient || '').slice(0, 80);
    var k = document.getElementById('n-kontext');
    if (k) k.value = j.kontext || '';
    kontaktFuellen(j);
    patientZeigen('t2med', j);
  }
  // Start aus T2med: #launch=<Code> einlösen (einmalig) und den Patienten in „Neuer Vorgang“ eintragen.
  (function () {
    // Musste sich die Person erst anmelden, hat die Anmeldeseite der Basis den Code im Tab gemerkt („&m=signatur“ hängt an).
    var m = /^#launch=([0-9a-f]{64})(&m=[a-z0-9-]+)?$/.exec((function () { var h = location.hash || ''; if (!/launch=[0-9a-f]{64}/.test(h)) { try { h = sessionStorage.getItem('praxisherz-launch') || ''; } catch (e) { h = ''; } } try { sessionStorage.removeItem('praxisherz-launch'); } catch (e) { /* ohne sessionStorage */ } return h; })());
    var feld = document.getElementById('n-patient');
    if (!m || !feld) return;
    history.replaceState(null, '', location.pathname + location.search);
    // Der Server lädt den Patienten gerade noch aus T2med (parallel zum Öffnen des Browsers); bis dahin wartet das Einlösen.
    var laden = document.createElement('p');
    laden.className = 'notice';
    laden.textContent = 'Patient wird aus T2med geladen …';
    feld.form.insertBefore(laden, feld.form.firstChild);
    var csrf = document.querySelector('meta[name="praxisherz-csrf"]');
    var daten = new URLSearchParams({ 'praxisherz-csrf': csrf ? csrf.content : '', code: m[1] });
    fetch(location.pathname.replace(/\/$/, '') + '/start-einloesen', { method: 'POST', body: daten, credentials: 'same-origin' })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (a) {
        laden.remove();
        var hinweis = document.createElement('p');
        hinweis.className = a.ok ? 'notice' : 'error';
        if (a.ok) {
          t2medUebernehmen(a.j);
          merken('t2med', a.j);
          hinweis.textContent = 'Patient aus T2med übernommen: ' + (a.j.patient || '');
        } else {
          hinweis.textContent = a.j.error || 'Der Start aus T2med ist fehlgeschlagen.';
        }
        feld.form.insertBefore(hinweis, feld.form.firstChild);
      })
      .catch(function () { laden.remove(); /* ohne Netz bleibt die Startseite wie gewohnt */ });
  })();
  // Übergabe aus der Kasse: Patient, Verweis und Leistungsliste in „Neuer Vorgang“ eintragen. Liefert false, wenn die Liste fehlt.
  function kasseUebernehmen(d) {
    var feld = document.getElementById('n-patient'); if (!feld) return false;
    // Mehr als Seite::MAX_LEISTUNGEN: nie still kürzen, sonst unterschreibt der Patient eine andere Summe als die der Kasse
    var lang = function (x) { return Array.isArray(x) && x.length > 60; };
    if (lang(d.leistungen) || (d.labor && lang(d.labor.werte))) throw new Error('zuviel');
    var liste = Array.isArray(d.leistungen) ? d.leistungen.map(function (z) {
      var p = { code: String(z.code || '').slice(0, 12), label: String(z.label || '').slice(0, 120), cent: Math.max(0, Math.round(Number(z.cent) || 0)) };
      if (/^[a-f0-9]{32}$/.test(String(z.id || ''))) { p.id = z.id; if (z.fertig) p.fertig = 1; }
      return p;
    }).filter(function (z) { return z.label; }) : [];
    // Zusätzliche Laborwerte (Blutabnahme): Werte mit Rechnung vom Labor stehen getrennt, die Liste der Praxis darf dann leer sein.
    var labor = d.labor && /^[a-f0-9]{32}$/.test(String(d.labor.id || '')) && Array.isArray(d.labor.werte) ? { id: d.labor.id, werte: d.labor.werte.map(function (w) {
      return { name: String(w.name || '').slice(0, 120), preis: typeof w.preis === 'number' ? Math.max(0, Math.round(w.preis)) : null };
    }).filter(function (w) { return w.name; }) } : null;
    if (!liste.length && !(labor && labor.werte.length)) return false;
    document.getElementById('n-labor').value = labor ? JSON.stringify(labor) : '';
    feld.value = String(d.patient || '').slice(0, 80);
    kontaktFuellen(d);
    document.getElementById('n-leistungen').value = JSON.stringify(liste);
    document.getElementById('n-quelle').value = 'kasse';
    document.getElementById('n-quelle-ref').value = /^[A-Za-z0-9._-]{1,64}$/.test(String(d.ref || '')) ? String(d.ref) : '';
    var euro = function (c) { return (c / 100).toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'; };
    var ul = document.getElementById('n-liste-eintraege'), summe = 0;
    ul.textContent = '';
    liste.forEach(function (z) {
      var li = document.createElement('li');
      li.textContent = (z.code ? 'GOÄ ' + z.code + ': ' : '') + z.label + ' – ' + euro(z.cent);
      ul.appendChild(li); summe += z.cent;
    });
    if (labor) labor.werte.forEach(function (w) {
      var li = document.createElement('li');
      li.textContent = w.name + ' (Rechnung vom Labor)' + (w.preis ? ', etwa ' + euro(w.preis) : '');
      ul.appendChild(li);
    });
    document.getElementById('n-liste-summe').textContent = labor ? 'Praxis ' + euro(summe) : liste.length + ' Leistung(en), zusammen ' + euro(summe) + '. Summe und Leistungen gehen aus der Kasse in das Dokument.';
    // Lange Listen und Laborwerte zugeklappt: Dokument, Pad und „Ans Pad schicken“ bleiben ohne Rollen erreichbar
    document.getElementById('n-liste').open = !labor && liste.length <= 3;
    document.getElementById('n-liste').hidden = false;
    var l = document.getElementById('n-leistung'), b = document.getElementById('n-betrag');
    if (l) { l.value = liste.map(function (z) { return z.label; }).join(', ').slice(0, 120); l.readOnly = true; }
    if (b) { b.value = (summe / 100).toFixed(2).replace('.', ','); b.readOnly = true; }
    // Aus der Kasse (IGeL): die Vorlage, die für eine dieser Leistungen hinterlegt ist (GOÄ-Ziffer oder Name), sonst den Standard-IGeL-Vertrag.
    // Schon unterschriebene Leistungen zählen dabei nicht mehr: Beim zweiten Vertrag geht gleich der noch fehlende ans Pad.
    var schluessel = [], offen = liste.filter(function (z) { return !z.fertig; });
    (offen.length ? offen : liste).forEach(function (z) { if (z.code) schluessel.push(z.code.toLowerCase()); schluessel.push(z.label.toLowerCase()); if (z.id) schluessel.push('id:' + z.id); });
    var treffer = [];
    document.querySelectorAll('input[name="vorlage_id"][data-leistungen]').forEach(function (r) {
      if (r.getAttribute('data-leistungen').split('|').some(function (e) { return e && schluessel.indexOf(e) >= 0; })) treffer.push(r);
    });
    if (labor) {
      treffer = Array.prototype.slice.call(document.querySelectorAll('input[name="vorlage_id"][data-labor]'));
      if (!treffer.length) throw new Error('vorlage');
    }
    var wahl = treffer[0] || document.querySelector('input[name="vorlage_id"][data-standard]') || document.querySelector('input[name="vorlage_id"][data-art="igel"]');
    if (wahl) { wahl.checked = true; if (window.sgDokZeigen) window.sgDokZeigen(); }
    patientZeigen('kasse', d);
    return treffer;
  }
  // Übergabe aus der Kasse mit hinterlegter Vorlage: eine passende Vorlage geht ohne weiteren Klick ans Pad; passen mehrere,
  // stehen sie als Knöpfe zur Wahl (ein Klick schickt). Ohne hinterlegte Vorlage bleibt es beim Standard-IGeL-Vertrag zum Bestätigen.
  var PADWAHL = 'sg-pad';
  function kasseDirekt(treffer, hinweis) {
    var form = document.getElementById('n-form');
    if (!form || !treffer.length) return false;
    var pad = document.getElementById('n-pad');
    if (pad && !pad.value) {
      try { var p = localStorage.getItem(PADWAHL); if (p && pad.querySelector('option[value="' + parseInt(p, 10) + '"]')) pad.value = String(parseInt(p, 10)); } catch (e) { /* ohne localStorage */ }
    }
    var titel = function (r) { var t = r.closest('.us-dok').querySelector('strong'); return t ? t.textContent : 'Vorlage'; };
    var senden = function (r) {
      r.checked = true; if (window.sgDokZeigen) window.sgDokZeigen();
      if (pad && !pad.value) { hinweis.textContent = 'Vorlage „' + titel(r) + '“ gewählt. Bitte das Pad wählen und „Ans Pad schicken“ klicken.'; pad.focus(); return; }
      hinweis.textContent = 'Vorlage „' + titel(r) + '“ wird ans Pad geschickt …';
      if (form.requestSubmit) form.requestSubmit(); else form.submit();
    };
    if (treffer.length === 1) { senden(treffer[0]); return true; }
    var box = document.getElementById('n-wahl'), knoepfe = box && box.querySelector('.us-wahl-knoepfe');
    if (!knoepfe) return false;
    knoepfe.textContent = '';
    treffer.forEach(function (r) {
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'primary'; b.textContent = titel(r);
      b.addEventListener('click', function () { box.hidden = true; senden(r); });
      knoepfe.appendChild(b);
    });
    box.hidden = false;
    hinweis.textContent = 'Aus der Kasse übernommen: ' + document.getElementById('n-patient').value + '. Bitte die Vorlage wählen; sie geht dann gleich ans Pad.';
    box.scrollIntoView({ block: 'nearest' });
    return true;
  }
  // Pad und Druck-Haken je Browser merken und beim nächsten Vorgang vorbelegen (Wunsch des Nutzers 11.12.2026: weniger Klicks).
  // Die Vorwahl nach Arbeitsplatz (Server) geht beim Pad vor; gemerkt wird erst beim Absenden.
  (function () {
    var form = document.getElementById('n-form'), pad = document.getElementById('n-pad');
    if (!form) return;
    if (pad && !pad.value) {
      try { var p = localStorage.getItem(PADWAHL); if (p && pad.querySelector('option[value="' + parseInt(p, 10) + '"]')) pad.value = String(parseInt(p, 10)); } catch (e) { /* ohne localStorage */ }
    }
    form.addEventListener('submit', function () {
      try { if (pad && pad.value) localStorage.setItem(PADWAHL, pad.value); } catch (e) { /* ohne localStorage */ }
    });
  })();
  // #uebergabe=<base64url-JSON> aus der Kasse. Das Fragment geht nie an den Server; geprüft wird die Liste beim Anlegen noch einmal.
  (function () {
    var m = /^#uebergabe=([A-Za-z0-9_-]{1,12000})$/.exec(location.hash || '');
    var feld = document.getElementById('n-patient');
    if (!m || !feld) return;
    history.replaceState(null, '', location.pathname + location.search);
    var hinweis = document.createElement('p'), d = null;
    try {
      var b64 = m[1].replace(/-/g, '+').replace(/_/g, '/');
      var roh = atob(b64 + '==='.slice((b64.length + 3) % 4));
      d = JSON.parse(new TextDecoder().decode(Uint8Array.from(roh, function (c) { return c.charCodeAt(0); })));
      var treffer = kasseUebernehmen(d);
      if (!treffer) throw new Error('leer');
      merken('kasse', d);
      hinweis.className = 'notice';
      hinweis.textContent = 'Aus der Kasse übernommen: ' + feld.value + '. Bitte das Dokument wählen und den Vorgang anlegen; nach der Unterschrift geht es zurück zur Kasse zum Bezahlen.';
    } catch (e) {
      hinweis.className = 'error';
      hinweis.textContent = e.message === 'vorlage' ? 'Für zusätzliche Laborwerte fehlt eine eingeschaltete Vorlage mit dem Platzhalter {{laborwerte}}. Bitte unter Vorlagen „Zusätzliche Laborwerte (Muster)“ einschalten.'
        : e.message === 'zuviel' ? 'Das sind zu viele Leistungen für einen Vertrag, höchstens 60. Bitte weniger auswählen.'
        : 'Die Übergabe aus der Kasse konnte nicht gelesen werden. Bitte in der Kasse erneut „Zur Unterschrift“ wählen.';
      treffer = null;
    }
    feld.form.insertBefore(hinweis, feld.form.firstChild);
    // Erst nach den übrigen Startschritten (Rückweg zur Kasse wird beim Absenden gemerkt).
    if (treffer) setTimeout(function () { kasseDirekt(treffer, hinweis); }, 300);
  })();
  // Gemerkten Patienten wieder eintragen (ohne neuen Aufruf aus T2med oder der Kasse).
  (function () {
    var feld = document.getElementById('n-patient');
    if (/^#(launch|uebergabe)=/.test(ANFANG) || !feld) return;
    var g = gemerkt();
    // Anderswo entfernt oder neuer Patient aus T2med: der bisherige gilt hier auch nicht mehr.
    if (g && g.ph && PH && !PH.gilt(g.ph)) { try { sessionStorage.removeItem(SP); } catch (e) { /* ohne sessionStorage */ } g = null; }
    if (g) { if (g.quelle === 'kasse') { try { kasseUebernehmen(g.d); } catch (e) { /* Vorlage inzwischen ausgeschaltet */ } } else t2medUebernehmen(g.d); }
    if (!PH) return;
    // Patient aus einem anderen Modul dieses Tabs (z. B. Kasse aus T2med) mit dessen T2med-Zugang übernehmen.
    PH.holen('signatur', g && g.ph).then(function (h) {
      if (!h) return;
      var hinweis = document.createElement('p');
      hinweis.className = h.fehler && !h.ersatz ? 'error' : 'notice';   // ersatz = Patient bleibt gewählt, nur ohne T2med-Zugang
      hinweis.textContent = h.fehler || ('Patient ' + (h.name || '') + ' wird übernommen …');
      feld.form.insertBefore(hinweis, feld.form.firstChild);
      if (h.fehler) return;
      var csrfMeta = document.querySelector('meta[name="praxisherz-csrf"]');
      fetch(BASIS + '/uebergabe-einloesen', { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ 'praxisherz-csrf': csrfMeta ? csrfMeta.content : '', code: h.code, von: h.von }) })
        .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
        .then(function (a) {
          if (a.ok) {
            t2medUebernehmen(a.j);
            merken('t2med', a.j, h.id);
            hinweis.textContent = 'Patient übernommen: ' + (a.j.patient || '');
          } else {
            hinweis.className = 'error';
            hinweis.textContent = a.j.error || 'Der Patient ließ sich nicht übernehmen.';
          }
        })
        .catch(function () { hinweis.remove(); });
    });
  })();
  // Ohne Patienten aus T2med oder der Kasse: Patientenwahl der Basis (Telefonbuch oder von Hand, gleich in allen Modulen). Der gewählte
  // Patient füllt die Felder des Formulars; die eigene Karte bleibt dann verborgen. Kommt ein Patient aus T2med oder der Kasse, tritt sie zurück.
  (function () {
    var ziel = document.getElementById('n-phwahl'), karte = document.getElementById('n-gewaehlt'), anzeige = document.getElementById('n-gewaehlt-anzeige');
    var name = document.getElementById('n-patient'), form = document.getElementById('n-form');
    if (!ziel || !karte || !anzeige || !name || !form || !window.Praxisherz || !window.Praxisherz.patientWahl) { if (karte) karte.classList.remove('us-wartet'); return; }
    var csrfMeta = document.querySelector('meta[name="praxisherz-csrf"]'), wahl = null;
    var setzen = function (id, w) { var f = document.getElementById(id); if (f) f.value = w; };
    var fuellen = function (p, beimLaden) {
      var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(p.geburtsdatum || '');
      setzen('n-patient', p.name); setzen('n-vorname', p.vorname); setzen('n-nachname', p.nachname);
      setzen('n-geburtsdatum', m ? m[3] + '.' + m[2] + '.' + m[1] : ''); setzen('n-nummer', p.nummer || '');
      // Anrede: laut Verzeichnis; ein anderer Patient übernimmt nie die des vorigen, beim selben bleibt eine von Hand gewählte
      var ist = [p.nummer || '', p.name, p.geburtsdatum || ''].join('|');
      if (beimLaden && !wer && vonHand) wer = ist;      // nach einer Fehlermeldung: die Eingaben von eben stehen wieder da
      else if (ist !== wer) { wer = ist; vonHand = false; setzen('n-geschlecht', anredeFuer(p)); } else anrede(p);
      einwilligungenLaden();
    };
    var wer = '', feldG = document.getElementById('n-geschlecht'), vonHand = !!feldG && feldG.hasAttribute('data-wieder');
    var anredeFuer = function (p) { return p.geburtsdatum && !minderjaehrig(p.geburtsdatum) ? anredeWert(p.geschlecht) : ''; };
    var anrede = function (p) { if (feldG && !feldG.value && !vonHand) feldG.value = anredeFuer(p); };
    if (feldG) feldG.addEventListener('change', function () { vonHand = true; });
    var leeren = function () { ['n-patient', 'n-vorname', 'n-nachname', 'n-geburtsdatum', 'n-nummer', 'n-geschlecht'].forEach(function (id) { setzen(id, ''); }); wer = ''; vonHand = false; einwilligungenLaden(); };
    var umschalten = function () {
      var eigener = !anzeige.hidden;   // Patient aus T2med oder der Kasse
      karte.classList.remove('us-wartet'); ziel.hidden = eigener; karte.hidden = !eigener; name.required = eigener;
      if (eigener) { setzen('n-nummer', ''); wer = ''; vonHand = false; return; }
      if (!wahl) wahl = window.Praxisherz.patientWahl(ziel, { modul: 'signatur', csrf: csrfMeta ? csrfMeta.content : '', ablage: ziel.getAttribute('data-ablage') || '', waehlen: fuellen, geschlecht: anrede, entfernen: leeren });
      else wahl.neu();
    };
    new MutationObserver(umschalten).observe(anzeige, { attributes: true, attributeFilter: ['hidden'] });
    // Erst nach den Startschritten (Aufruf aus T2med, Übergabe aus der Kasse, gemerkter Patient).
    setTimeout(umschalten, 0);
    form.addEventListener('submit', function (e) {
      if (!ziel.hidden && !name.value.trim()) { e.preventDefault(); e.stopImmediatePropagation(); window.Praxisherz.meldung('Bitte zuerst den Patienten wählen: im Verzeichnis suchen oder „Von Hand“.', false, ziel); }
    }, true);
  })();
  // Vorgang aus der Kasse angelegt: nach der Unterschrift zurück zur Kasse (dort wird bezahlt, der Patient steht noch oben).
  (function () {
    var form = document.getElementById('n-form');
    if (form) form.addEventListener('submit', function () {
      var g = gemerkt(), ref = (document.getElementById('n-quelle-ref') || {}).value || '';
      if (g && g.quelle === 'kasse' && ref && RUECKWEG.test(String(g.d.zurueck || ''))) {
        try { sessionStorage.setItem(ZURUECK, JSON.stringify({ ref: ref, zurueck: g.d.zurueck, zeit: Date.now() })); } catch (e) { /* ohne sessionStorage */ }
      }
    });
    var z = null; try { z = JSON.parse(sessionStorage.getItem(ZURUECK) || 'null'); } catch (e) { z = null; }
    if (!z || !RUECKWEG.test(String(z.zurueck || '')) || Date.now() - z.zeit > 2 * 3600 * 1000) { try { sessionStorage.removeItem(ZURUECK); } catch (e) { /* */ } return; }
    var karte = null;
    Array.prototype.forEach.call(document.querySelectorAll('.us-vz[data-ref]'), function (k) { if (!karte && k.getAttribute('data-ref') === z.ref) karte = k; });
    if (!karte || !/^(unterschrieben|uebertragen)$/.test(karte.getAttribute('data-status') || '')) return;
    try { sessionStorage.removeItem(ZURUECK); } catch (e) { /* */ }
    var hinweis = document.createElement('p');
    hinweis.className = 'ok'; hinweis.setAttribute('role', 'status');
    hinweis.textContent = 'Unterschrieben. Zurück zur Kasse zum Bezahlen …';
    var us = document.querySelector('.us'); if (us) us.insertBefore(hinweis, us.children[1] || null);
    setTimeout(function () { location.href = z.zurueck; }, 2000);
  })();
  // Seite „Vorgänge“ (bedient wie in der Kasse): Filterblasen und Suche wirken sofort im Browser; der Zeitraum kommt vom Server.
  // Die gewählten Blasen stehen in der Adresse (nie die Suche): So bleiben sie beim Blättern, nach einem Knopfdruck und beim Neuladen.
  (function () {
    var form = document.getElementById('vg-zeitform'), suche = document.getElementById('vg-suche');
    if (!form || !suche) return;
    var tabelle = document.getElementById('vg-tabelle'), zeilen = tabelle ? Array.prototype.slice.call(tabelle.tBodies[0].rows) : [], wahl = {};
    var gruppen = Array.prototype.slice.call(document.querySelectorAll('[data-vg-filter]'));
    gruppen.forEach(function (g) { var an = g.querySelector('.vg-chip.on'); wahl[g.getAttribute('data-vg-filter')] = an ? an.getAttribute('data-wert') : ''; });
    var adresse = new URL(location.href);
    // Aus der Suche der Seitenleiste: /signatur/vorgaenge?suche=… füllt das Suchfeld vor (auch im Archiv); der Name verschwindet gleich aus der Adresse.
    var vorgabe = adresse.searchParams.get('suche');
    if (vorgabe !== null) { adresse.searchParams.delete('suche'); if (vorgabe) { suche.value = vorgabe.slice(0, 100); wahl.archiv = 'alle'; } }
    var STAND = { offen: ['wartet', 'am_pad'] };
    var filtern = function () {
      var q = suche.value.trim().toLowerCase().split(/\s+/).filter(Boolean), n = 0;
      zeilen.forEach(function (z) {
        var text = z.getAttribute('data-suche') || '', stand = z.getAttribute('data-status');
        var ok = (!wahl.art || z.getAttribute('data-art') === wahl.art) && (wahl.archiv === 'alle' || z.getAttribute('data-archiv') === (wahl.archiv || '0'))
          && (!wahl.stand || (wahl.stand === 'akte' ? z.getAttribute('data-akte') === 'offen' : wahl.stand === 'uebertragen' && z.getAttribute('data-akte') === 'hand' || (STAND[wahl.stand] || [wahl.stand]).indexOf(stand) >= 0))
          && q.every(function (w) { return text.indexOf(w) >= 0; });
        z.hidden = !ok;
        if (ok) n++;
      });
      if (tabelle) {
        document.getElementById('vg-zahl').textContent = (n === zeilen.length ? '' : n + ' von ') + zeilen.length + (zeilen.length === 1 ? ' Vorgang' : ' Vorgänge' + (n === zeilen.length ? '' : 'n'));
        document.getElementById('vg-leer').hidden = n !== 0;
        tabelle.hidden = n === 0;
      }
      gruppen.forEach(function (g) {
        Array.prototype.forEach.call(g.querySelectorAll('.vg-chip'), function (b) { var an = b.getAttribute('data-wert') === wahl[g.getAttribute('data-vg-filter')]; b.classList.toggle('on', an); b.setAttribute('aria-pressed', an ? 'true' : 'false'); });
      });
    };
    var merken = function (url) { Object.keys(wahl).forEach(function (n) { if (wahl[n]) url.searchParams.set(n, wahl[n]); else url.searchParams.delete(n); }); return url; };
    var anwenden = function () {
      filtern();
      history.replaceState(null, '', merken(adresse).pathname + adresse.search + adresse.hash);
      Array.prototype.forEach.call(document.querySelectorAll('[data-vg-weg]'), function (a) { a.href = merken(new URL(a.href)).href; });
    };
    gruppen.forEach(function (g) {
      g.addEventListener('click', function (e) { var b = e.target.closest('.vg-chip'); if (b) { wahl[g.getAttribute('data-vg-filter')] = b.getAttribute('data-wert'); anwenden(); } });
    });
    // Am Handy lassen sich die Blasen wischen: die gewählte (z. B. „Nicht in der Akte“ aus dem Hinweis) gleich ins Bild holen.
    gruppen.forEach(function (g) { var an = g.querySelector('.vg-chip.on'); if (an && an.getBoundingClientRect().right > g.getBoundingClientRect().right) g.scrollLeft = an.getBoundingClientRect().left - g.getBoundingClientRect().left - 40; });
    suche.addEventListener('input', filtern);
    // Datum: im Kalender gewählt sofort; beim Tippen erst nach einer kurzen Pause, mit Enter oder beim Verlassen des Felds – der Browser meldet schon
    // die erste Ziffer („1“ vor „15“) und Jahre wie 0002 als Änderung.
    var datum = document.getElementById('vg-date'), vorher = datum.value, getippt = false, uhr = 0;
    var springen = function () {
      clearTimeout(uhr);
      if (!datum.value || datum.value === vorher || datum.value < '2000-01-01' || datum.value > '2100-12-31') return;
      var url = merken(new URL(form.action));
      url.searchParams.set('zeit', form.elements.zeit.value); url.searchParams.set('tag', datum.value);
      vorher = datum.value;
      location.href = url.href;
    };
    datum.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); springen(); } else if (e.key !== 'Tab') { getippt = true; clearTimeout(uhr); }
    });
    datum.addEventListener('pointerdown', function () { getippt = false; });
    datum.addEventListener('change', function () { clearTimeout(uhr); uhr = setTimeout(springen, getippt ? 1200 : 0); });
    datum.addEventListener('blur', springen);
    form.addEventListener('submit', function (e) { e.preventDefault(); springen(); });
    anwenden();
  })();
  // Solange ein Vorgang am Pad unterschrieben wird, die Liste alle 5 Sekunden neu laden (ohne das Formular erneut zu senden).
  // Liegt ein Vorgang am Pad: Mit Live-Vorschau (Startseite) Bild und Stand alle 2 s holen und neu laden, sobald der Vorgang
  // das Pad verlässt (Vorschau weg); sonst wie bisher alle 5 s neu laden. Im Hintergrund-Tab wird nicht gefragt.
  // Am Pad blättern vom PC aus: „Weiter“/„Zurück“ unter der Vorschau; unterschreiben und „OK“ bleiben beim Patienten.
  document.querySelectorAll('[data-pad-tasten] [data-pad-taste]').forEach(function (kn) {
    kn.addEventListener('click', function () {
      var meta = document.querySelector('meta[name="praxisherz-csrf"]'), basisPfad = (location.pathname.match(/^\/[a-z0-9-]{1,31}/) || ['/signatur'])[0];
      kn.disabled = true;
      fetch(basisPfad + '/pad-taste', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Praxisherz-CSRF': meta ? meta.content : '' },
        body: JSON.stringify({ id: parseInt(kn.parentNode.getAttribute('data-pad-tasten'), 10), taste: kn.getAttribute('data-pad-taste') }) })
        .then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.error || 'Nicht möglich.'); }); })
        .catch(function (e) { if (window.Praxisherz && window.Praxisherz.meldung) window.Praxisherz.meldung(e.message || 'Nicht möglich.', false, kn); })
        .then(function () { setTimeout(function () { kn.disabled = false; }, 1200); });
    });
  });
  var vorschau = document.querySelector('.us-padvorschau[data-vorschau]');
  if (vorschau) {
    var basis = vorschau.getAttribute('data-vorschau'), bild = vorschau.querySelector('img'), text = vorschau.querySelector('.us-pv-text'), zuletzt = '', fehlt = 0, gesehen = false;
    var holen = function () {
      if (document.hidden) { setTimeout(holen, 3000); return; }
      fetch(basis + '.json', { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Praxisherz-Hintergrund': '1' } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (j) {
        if (!j) { fehlt++; if (gesehen || fehlt > 15) { location.replace(location.pathname + location.search); return; } setTimeout(holen, 2000); return; }
        gesehen = true; fehlt = 0;
        var marke = j.seite + '/' + j.seiten + '/' + j.zeit;
        if (marke !== zuletzt && (j.seite + '/' + j.seiten !== zuletzt.split('/').slice(0, 2).join('/') || j.art !== 'unterschrift')) { bild.src = basis + '.png?t=' + Date.now(); bild.hidden = false; }
        zuletzt = marke;
        vorschau.classList.add('live');
        text.textContent = 'Live · ' + (j.art === 'unterschrift' ? 'Unterschriftsseite' : 'Seite') + ' ' + j.seite + ' von ' + j.seiten + (j.art === 'unterschrift' ? (j.punkte > 0 ? ' · wird unterschrieben' : ' · noch keine Unterschrift') : '');
        setTimeout(holen, 2000);
      }).catch(function () { setTimeout(holen, 3000); });
    };
    holen();
  } else if (document.querySelector('.us-status.s-am_pad')) {
    // Nicht neu laden, solange jemand sucht oder ein Datum tippt: Die Suche steht nicht in der Adresse und wäre weg.
    var neuLaden = function () {
      var s = document.getElementById('vg-suche'), a = document.activeElement;
      if ((s && s.value !== '') || (a && (a.id === 'vg-suche' || a.id === 'vg-date'))) { setTimeout(neuLaden, 5000); return; }
      location.replace(location.pathname + location.search);
    };
    setTimeout(neuLaden, 5000);
  }
  // Pad-Software hochladen: ZIP roh senden (file_uploads ist für Module aus), Ergebnis in der Seite zeigen.
  var los = document.getElementById('pad-los');
  if (los) los.addEventListener('click', function () {
    var datei = document.getElementById('pad-datei').files[0];
    var status = document.getElementById('pad-status');
    var meta = document.querySelector('meta[name="praxisherz-csrf"]');
    if (!datei) { status.textContent = 'Bitte zuerst die ZIP-Datei auswählen.'; return; }
    if (!document.getElementById('pad-lizenz').checked) { status.textContent = 'Bitte den Lizenzvertrag bestätigen.'; return; }
    if (datei.size > 8000000) { status.textContent = 'Die Datei ist zu groß (höchstens 8 MB).'; return; }
    los.disabled = true;
    status.textContent = 'Wird hochgeladen und geprüft …';
    fetch(los.getAttribute('data-ziel'), { method: 'POST', credentials: 'same-origin', body: datei,
      headers: { 'Content-Type': 'application/octet-stream', 'X-Praxisherz-CSRF': meta ? meta.content : '', 'X-Lizenz': '1' } })
      .then(function (r) {
        // Antwort als Text lesen: Kommt keine JSON-Antwort (z. B. Fehlerseite des Servers), steht der Status in der Meldung.
        return r.text().then(function (t) {
          var j = null;
          try { j = JSON.parse(t); } catch (e) { j = null; }
          return { ok: r.ok, status: r.status, j: j, text: t };
        });
      })
      .then(function (x) {
        if (x.ok && x.j && x.j.ok) { status.textContent = 'Fertig. Die Seite wird neu geladen …'; setTimeout(function () { location.hash = '#pad'; location.reload(); }, 700); return; }
        if (x.j && x.j.error) status.textContent = x.j.error;
        else status.textContent = 'Der Server hat nicht wie erwartet geantwortet (HTTP ' + x.status + '): ' + x.text.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160);
        los.disabled = false;
      })
      .catch(function (e) { status.textContent = 'Die Verbindung wurde unterbrochen (' + (e && e.message ? e.message : 'unbekannt') + '). Bitte noch einmal versuchen; steht das wieder da, bitte die Meldung weitergeben.'; los.disabled = false; });
  });
  window.addEventListener('hashchange', oeffneAusAdresse);
  oeffneAusAdresse();

  // Dokumentliste: Suche nach Namensteilen, Gruppenfilter, Favoriten (Stern), zuletzt gewählte (wie im Fax).
  var dokSuche = document.getElementById('dok-suche'), dokFilter = '';
  var dokBasis = (location.pathname.match(/^\/[a-z0-9-]{1,31}/) || ['/signatur'])[0];
  // Abschnitte (Entwurf A wie im Fragebogen): Zahl je Abschnitt, leere Abschnitte ausblenden; bei der Suche alle Treffer aufklappen.
  function dokAbschnitte(suche) {
    document.querySelectorAll('[data-us-abschnitt]').forEach(function (a) {
      var alle = a.querySelectorAll('.us-dokzeile'), sichtbar = 0;
      alle.forEach(function (z) { if (!z.hidden) sichtbar++; });
      var zahl = a.querySelector('[data-us-zahl]'); if (zahl) zahl.textContent = String(suche ? sichtbar : alle.length);
      a.hidden = sichtbar === 0;
      if (suche && sichtbar) { if (!a.hasAttribute('data-vorher')) a.setAttribute('data-vorher', a.open ? '1' : '0'); a.open = true; }
      else if (!suche && a.hasAttribute('data-vorher')) { a.open = a.getAttribute('data-vorher') === '1' || !!a.querySelector('input[name="vorlage_id"]:checked'); a.removeAttribute('data-vorher'); }
    });
  }
  function dokFiltern() {
    var q = dokSuche ? dokSuche.value.trim().toLowerCase() : '', n = 0;
    document.querySelectorAll('.us-dokzeile').forEach(function (z) {
      var ja = !q || (z.getAttribute('data-name') || '').indexOf(q) >= 0 || (z.getAttribute('data-gruppen') || '').indexOf(q) >= 0;
      z.hidden = !ja; if (ja) n++;
    });
    dokAbschnitte(q !== '');
    var leer = document.getElementById('dok-leer'); if (leer) leer.hidden = n > 0;
  }
  if (dokSuche) dokSuche.addEventListener('input', dokFiltern);
  // Rechte Spalte: das gewählte Dokument mit seinem Symbol.
  var dokGewaehlt = document.getElementById('n-gewaehlt-dok');
  function dokZeigen() {
    if (!dokGewaehlt) return;
    var r = document.querySelector('input[name="vorlage_id"]:checked');
    dokGewaehlt.textContent = '';
    dokGewaehlt.classList.toggle('leer', !r);
    if (!r) { dokGewaehlt.textContent = dokGewaehlt.getAttribute('data-leer') || ''; return; }
    var bild = r.parentNode.querySelector('.us-sym');
    if (bild) dokGewaehlt.appendChild(bild.cloneNode(true));
    var t = document.createElement('strong'); t.textContent = r.getAttribute('data-titel') || ''; dokGewaehlt.appendChild(t);
    var a = r.closest('[data-us-abschnitt]'); if (a) { a.hidden = false; a.open = true; }
  }
  document.addEventListener('change', function (e) { if (e.target && e.target.name === 'vorlage_id') dokZeigen(); });
  dokZeigen();
  window.sgDokZeigen = dokZeigen;
  document.querySelectorAll('.us-chip[data-waehle]').forEach(function (c) {
    c.addEventListener('click', function () {
      var r = document.querySelector('input[name="vorlage_id"][data-original="' + c.getAttribute('data-waehle') + '"]') || document.querySelector('input[name="vorlage_id"][value="' + c.getAttribute('data-waehle') + '"]');
      if (!r) return;
      if (dokSuche) dokSuche.value = '';
      dokFiltern(); r.checked = true; dokZeigen(); r.focus();
    });
  });
  // Sprachfassung wählen: Der Auswahlpunkt der Zeile bekommt die ID der gewählten Fassung.
  document.querySelectorAll('select.us-sprache').forEach(function (s) {
    s.addEventListener('change', function () {
      var r = s.closest('.us-dokzeile').querySelector('input[name="vorlage_id"]');
      if (r) { r.value = s.value; r.checked = true; dokZeigen(); }
    });
  });
  document.querySelectorAll('.us-stern[data-favorit]').forEach(function (s) {
    s.addEventListener('click', function () {
      var an = !s.classList.contains('an'), meta = document.querySelector('meta[name="praxisherz-csrf"]');
      fetch(dokBasis + '/favorit', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Praxisherz-CSRF': meta ? meta.content : '' },
        body: JSON.stringify({ id: parseInt(s.getAttribute('data-favorit'), 10), an: an }) })
        .then(function (r) { if (!r.ok) throw new Error(); s.classList.toggle('an', an); s.setAttribute('aria-pressed', an ? 'true' : 'false');
          s.title = an ? 'Favorit entfernen' : 'Als Favorit oben anzeigen';
          var z = s.closest('.us-dokzeile'); if (an) z.setAttribute('data-fav', '1'); else z.removeAttribute('data-fav');
          // Favoriten stehen nur im Abschnitt Favoriten, sonst in ihrer Gruppe (data-heim); nach Namen einsortieren.
          var ziel = document.querySelector('[data-us-abschnitt="' + (an ? 'fav' : (z.getAttribute('data-heim') || '').replace(/"/g, '')) + '"] [data-us-liste]');
          if (ziel) {
            var nach = null, name = z.getAttribute('data-name') || '';
            ziel.querySelectorAll('.us-dokzeile').forEach(function (x) { if (!nach && (x.getAttribute('data-name') || '').localeCompare(name, 'de') > 0) nach = x; });
            ziel.insertBefore(z, nach);
            ziel.parentNode.hidden = false; ziel.parentNode.open = true;
          }
          dokFiltern(); })
        .catch(function () {
          var t = 'Favorit konnte nicht gespeichert werden. Bitte die Seite neu laden.';
          if (window.Praxisherz && window.Praxisherz.meldung) window.Praxisherz.meldung(t, false, s); else s.title = t;
        });
    });
  });
})();

// Vorgangsspalte der Startseite (wie in der Kasse): Reiter Offen | Erledigt, Ablage (Archiv, Alle), Suche und Chips nach Dokumentart.
(function () {
  'use strict';
  var spalte = document.getElementById('vg-spalte');
  if (!spalte) return;
  var zeilen = [].slice.call(spalte.querySelectorAll('.vg-zeile')), suche = document.getElementById('vg-links-suche'), leer = document.getElementById('vg-links-leer');
  var reiter = 'offen', art = '';
  try { reiter = sessionStorage.getItem('sg-vg-reiter') || 'offen'; } catch (e) { /* ohne Speicher: Offen */ }
  function zeigen() {
    var q = suche.value.trim().toLowerCase().split(/\s+/).filter(Boolean), n = 0;
    zeilen.forEach(function (z) {
      var text = z.getAttribute('data-suche') || '';
      var ok = (reiter === 'alle' || z.getAttribute('data-gruppe') === reiter) && (!art || z.getAttribute('data-art') === art) && q.every(function (w) { return text.indexOf(w) >= 0; });
      z.hidden = !ok; if (ok) n++;
    });
    leer.hidden = n > 0;
    [].forEach.call(spalte.querySelectorAll('[data-vg-reiter]'), function (b) { var an = b.getAttribute('data-vg-reiter') === reiter; b.classList.toggle('on', an); b.setAttribute(b.classList.contains('vg-tab') ? 'aria-selected' : 'aria-pressed', an ? 'true' : 'false'); });
    [].forEach.call(spalte.querySelectorAll('[data-vg-art]'), function (b) { var an = b.getAttribute('data-vg-art') === art; b.classList.toggle('on', an); b.setAttribute('aria-pressed', an ? 'true' : 'false'); });
  }
  spalte.addEventListener('click', function (e) {
    var r = e.target.closest('[data-vg-reiter]'), a = e.target.closest('[data-vg-art]');
    if (r) { reiter = r.getAttribute('data-vg-reiter'); try { sessionStorage.setItem('sg-vg-reiter', reiter); } catch (x) { /* nur für diese Seite */ } zeigen(); }
    if (a) { art = a.getAttribute('data-vg-art'); zeigen(); }
  });
  suche.addEventListener('input', zeigen);
  zeigen();

  // ---- Drucken vor oder nach der Unterschrift (ein Drucker-Knopf wie in der Kasse) --------------------------------------------
  // Klick: sofort drucken (Dokument zum Mitlesen); sonst danach von selbst, „nicht drucken“ wählt es ab. Zweiter Druck nur nach Nachfrage.
  var druckBasis = (location.pathname.match(/^\/[a-z0-9-]{1,31}/) || ['/signatur'])[0];
  function druckAnfrage(daten) {
    var meta = document.querySelector('meta[name="praxisherz-csrf"]'), feld = document.querySelector('input[name="praxisherz-csrf"]');
    var csrf = meta ? meta.getAttribute('content') : (feld ? feld.value : '');
    return fetch(druckBasis + '/druck', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Praxisherz-CSRF': csrf }, body: JSON.stringify(daten) })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok || j.error) throw new Error(j.error || 'Drucken nicht möglich (HTTP ' + r.status + ').'); return j; }); });
  }
  function druckMeldung(text, ok) {
    if (window.Praxisherz && window.Praxisherz.meldung) window.Praxisherz.meldung(text, !!ok);
  }
  /** Kleine Rückfrage direkt am Knopf: derselbe Knopf wird für 6 s zu „Noch einmal?“; der zweite Klick bestätigt. */
  function nachfragen(knopf, frage) {
    if (knopf.dataset.bestaetigt === '1') { delete knopf.dataset.bestaetigt; return true; }
    var alt = knopf.title;
    knopf.dataset.bestaetigt = '1'; knopf.classList.add('fragt'); knopf.title = frage + ' (noch einmal klicken)';
    druckMeldung(frage + ' Zum Bestätigen noch einmal auf den Drucker klicken.', true);
    setTimeout(function () { if (knopf.dataset.bestaetigt === '1') { delete knopf.dataset.bestaetigt; knopf.classList.remove('fragt'); knopf.title = alt; } }, 6000);
    return false;
  }
  (function () {
    var dw = document.querySelector('[data-dw]'), form = document.getElementById('n-form');
    if (!dw || !form) return;
    var vor = dw.querySelector('[data-dw-vor]'), nach = dw.querySelector('[data-dw-nach]'), haken = dw.querySelector('input[name="druck_nachher"]');
    var titel = dw.querySelector('[data-dw-titel]'), text = dw.querySelector('[data-dw-text]'), gedruckt = '';
    function schluessel() { var f = new FormData(form); return [f.get('vorlage_id'), f.get('patient'), f.get('geburtsdatum')].join('|'); }
    function zeigen() {
      var schon = gedruckt !== '' && gedruckt.split('@')[0] === schluessel();
      vor.classList.toggle('fertig', schon);
      titel.textContent = schon ? 'Gedruckt ' + gedruckt.split('@')[1] : 'Jetzt drucken';
      text.textContent = haken.checked ? (schon ? 'danach auch unterschrieben' : 'sonst danach von selbst') : (schon ? 'danach nicht noch einmal' : 'danach kein Ausdruck');
      nach.textContent = haken.checked ? 'nicht drucken' : (schon ? 'danach auch drucken' : 'danach drucken');
      nach.setAttribute('aria-pressed', haken.checked ? 'true' : 'false');
    }
    form.addEventListener('change', zeigen);
    nach.addEventListener('click', function () { haken.checked = !haken.checked; zeigen(); });
    vor.addEventListener('click', function () {
      var f = new FormData(form), felder = {};
      f.forEach(function (w, n) { if (typeof w === 'string' && n !== 'praxisherz-csrf' && n !== 'aktion') felder[n] = w; });
      if (!felder.vorlage_id) { druckMeldung('Bitte zuerst links ein Dokument wählen.', false); return; }
      if (!felder.patient) { druckMeldung('Bitte zuerst den Patienten wählen.', false); return; }
      var schon = gedruckt !== '' && gedruckt.split('@')[0] === schluessel();
      if (schon && !nachfragen(vor, 'Schon gedruckt um ' + gedruckt.split('@')[1] + ' Uhr. Noch einmal drucken?')) return;
      vor.classList.remove('fragt'); vor.setAttribute('aria-busy', 'true');
      druckAnfrage({ art: 'vorher', felder: felder }).then(function (j) { gedruckt = schluessel() + '@' + j.zeit; haken.checked = false; zeigen(); druckMeldung('Dokument' + (j.am || '') + ' gedruckt.', true); })
        .catch(function (e) { druckMeldung(e.message, false); }).then(function () { vor.removeAttribute('aria-busy'); });
    });
    zeigen();
  })();
  document.addEventListener('click', function (ev) {
    var k = ev.target.closest ? ev.target.closest('[data-druck]') : null;
    if (!k) return;
    ev.preventDefault();
    var frage = k.getAttribute('data-druck-frage') || '';
    if (frage && !nachfragen(k, frage)) return;
    k.classList.remove('fragt'); k.setAttribute('aria-busy', 'true');
    druckAnfrage({ art: 'vorgang', id: parseInt(k.getAttribute('data-druck'), 10), nochmal: frage !== '' }).then(function (j) {
      k.classList.remove('rot'); k.classList.add('an');
      k.setAttribute('data-druck-frage', 'Schon gedruckt um ' + j.zeit + ' Uhr. Noch einmal drucken?');
      k.title = 'Gedruckt um ' + j.zeit + ' – noch einmal drucken' + (j.am || '');
      druckMeldung(j.am ? 'Gedruckt' + j.am + '.' : 'Gedruckt.', true);
    }).catch(function (e) { druckMeldung(e.message, false); }).then(function () { k.removeAttribute('aria-busy'); });
  });
})();
