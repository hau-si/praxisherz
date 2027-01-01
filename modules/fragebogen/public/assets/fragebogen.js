/*
 * Modul Fragebogen: Patient aus T2med (Startcode #launch=…, Patient im sessionStorage dieses Tabs), Filter der Liste,
 * Ablegen nur beim passenden Patienten, Import von Fragebögen und der Editor der Bausteine. Alle Texte als textContent.
 */
(function () {
  'use strict';
  var meta = document.querySelector('meta[name="praxisherz-csrf"]');
  var csrf = meta ? meta.getAttribute('content') : '';
  var basis = (location.pathname.match(/^\/[a-z0-9-]+/) || ['/fragebogen'])[0];
  var SCHLUESSEL = 'fb-patient';
  var gWer = '', gHand = false, gezeigt = false;      // Patient, für den „Geschlecht“ gerade gilt; hat jemand es für ihn von Hand gewählt?
  var wegPatient = '';      // Patient, für den „Gesetzlich | Privat | Vertretung“ gerade gewählt ist ('' = noch keiner)

  function el(tag, klasse, text) {
    var e = document.createElement(tag);
    if (klasse) e.className = klasse;
    if (text !== undefined && text !== null) e.textContent = text;
    return e;
  }
  function datumDe(iso) { return /^\d{4}-\d{2}-\d{2}$/.test(iso || '') ? iso.slice(8, 10) + '.' + iso.slice(5, 7) + '.' + iso.slice(0, 4) : ''; }
  function norm(s) { return String(s || '').toLowerCase().replace(/\s+/g, ' ').trim(); }

  // ---- Patient aus T2med --------------------------------------------------------------------------------------------------
  function patient() {
    try {
      var p = JSON.parse(sessionStorage.getItem(SCHLUESSEL) || 'null');
      if (p && p.bis && p.bis * 1000 > Date.now()) return p;
      sessionStorage.removeItem(SCHLUESSEL);
    } catch (e) { /* kein Speicher */ }
    return null;
  }
  function patientSetzen(p) { try { if (p) sessionStorage.setItem(SCHLUESSEL, JSON.stringify(p)); else sessionStorage.removeItem(SCHLUESSEL); } catch (e) { /* egal */ } }

  function passt(knopf, p) {
    if (!p) return false;
    var pid = knopf.getAttribute('data-pid') || '';
    if (pid) return pid === p.pid;
    return (knopf.getAttribute('data-geb') || '') !== '' && knopf.getAttribute('data-geb') === p.geburtsdatum && norm(knopf.getAttribute('data-name')) === norm(p.name);
  }

  function gFeld() { return document.querySelector('[data-fb-feld="geschlecht"]'); }
  /** „Geschlecht“ für den gewählten Patienten (T2med w|m|d, Verzeichnis male|female|other); ein anderer Patient übernimmt nie das alte. null = kein Patient.
   *  beimLaden: Nach einer Fehlermeldung hat core.js die Eingaben schon wieder eingetragen (data-wieder) – die Wahl von eben gehört zu diesem Patienten. */
  function geschlechtSetzen(wer, beimLaden) {
    var i = gFeld();
    if (!i) return;
    var g = wer ? {male: 'm', female: 'w', other: 'd', m: 'm', w: 'w', d: 'd'}[wer.geschlecht] || '' : '';
    var ist = wer && wer.name ? [String(wer.nummer || '').replace(/^0+/, ''), wer.name, wer.geburtsdatum || ''].join('|') : '';
    if (beimLaden && ist && !gWer && (gHand || i.hasAttribute('data-wieder'))) { gWer = ist; gHand = i.value !== g; }
    i.removeAttribute('data-wieder');
    if (ist !== gWer || (wer && wer.kontext && g)) { gWer = ist; gHand = false; i.value = g; } else geschlechtErgaenzen(g);
  }
  /** Nur ein leeres Feld füllen, das niemand von Hand gestellt hat. */
  function geschlechtErgaenzen(g) { var i = gFeld(); if (i && !i.value && !gHand && g) i.value = {male: 'm', female: 'w', other: 'd'}[g] || g; }
  document.addEventListener('change', function (e) { if (e.target && e.target === gFeld()) gHand = true; });

  /** Patient gewählt, aber kein Geburtsdatum: sagen, dass der Bogen dann ohne die Sperre hinausgeht (kein Verbot). */
  function gebHinweis() {
    var h = document.querySelector('[data-fb-geb-fehlt]'), n = document.querySelector('[data-fb-feld="name"]'), g = document.querySelector('[data-fb-feld="geburtsdatum"]'), f = document.getElementById('fb-einladen');
    if (h) h.hidden = !(n && n.value !== '' && g && g.value === '' && !(f && f.getAttribute('data-fb-lehr-nur') === '1'));
  }
  document.addEventListener('input', function (e) { if (e.target && e.target.matches && e.target.matches('[data-fb-feld="geburtsdatum"]')) gebHinweis(); });
  document.addEventListener('fb-geb', gebHinweis);

  function zeigen() {
    var p = patient();
    if (p) geschlechtSetzen(p, !gezeigt);
    else { var tab = window.Praxisherz && window.Praxisherz.patient && window.Praxisherz.patient.lesen(); if (!tab || !tab.quelle) geschlechtSetzen(null); }
    gezeigt = true;
    var karte = document.getElementById('fb-patient');
    if (karte) {
      while (karte.firstChild) karte.removeChild(karte.firstChild);
      if (p && window.Praxisherz && window.Praxisherz.patientKarte) {
        var weg = window.Praxisherz.patientWeg('Patient entfernen');
        weg.addEventListener('click', function () { patientSetzen(null); if (window.Praxisherz && window.Praxisherz.patient) window.Praxisherz.patient.vergessen(); zeigen(); });
        karte.appendChild(window.Praxisherz.patientKarte({name: p.name, nachname: p.vorname ? p.nachname : '', vorname: p.nachname ? p.vorname : '', t2med: true, nummer: p.nummer || '', modul: 'fragebogen', csrf: csrf, geburtsdatum: p.geburtsdatum || '',
          info: [p.geburtsdatum ? 'geb. ' + datumDe(p.geburtsdatum) : '', p.nummer ? 'Nr. ' + p.nummer : ''].filter(Boolean).join(' · '), knoepfe: [weg]}));
      }
    }
    document.querySelectorAll('[data-fb-kontext]').forEach(function (i) { i.value = p ? p.kontext : ''; });
    document.querySelectorAll('[data-fb-feld]').forEach(function (i) {
      var f = i.getAttribute('data-fb-feld');
      if (f === 'geschlecht') return;
      if (f === 'name' || f === 'geburtsdatum') {
        if (p) { i.value = p[f] || ''; i.readOnly = f === 'name' || !!p[f]; } else { i.value = ''; i.readOnly = false; }
      } else if (p && !i.value && p[f]) {
        i.value = p[f];
      }
    });
    document.querySelectorAll('[data-fb-nummer]').forEach(function (i) { i.value = ''; });
    // Der Patient steht nur oben in der Karte (Wahl des Nutzers 19.12.2026). Darunter hängen Handynummer und E-Mail, dazu Geburtsdatum
    // und Geschlecht nur, solange sie fehlen (oder eben von Hand gewählt wurden). Ohne Patienten bleibt der Streifen zu (außer bei der Anmeldung zur Lehrpraxis: E-Mail).
    var fragtNach = '';      // Patient, zu dem das Verzeichnis gerade gefragt wird: „Geschlecht“ erscheint erst, wenn es dort auch fehlt (sonst springt die Seite)
    var kurz = function () {
      var felder = document.querySelector('[data-fb-felder]');
      var n = document.querySelector('[data-fb-feld="name"]');
      var g = document.querySelector('[data-fb-feld="geburtsdatum"]');
      var s = document.querySelector('[data-fb-feld="geschlecht"]');
      var nr = document.querySelector('[data-fb-nummer]');
      var satz = document.querySelector('[data-fb-ablage-satz]');
      if (!felder || !n) return;
      var fest = n.value !== '';
      felder.classList.toggle('kurz', fest);
      felder.hidden = !fest && !felder.classList.contains('lehr');
      felder.classList.toggle('kurz-geb', fest && !!g && g.value !== '' && g.readOnly);
      felder.classList.toggle('kurz-geschlecht', fest && !!s && (s.value !== '' || fragtNach === n.value) && !gHand);
      gebHinweis();
      if (satz) satz.hidden = !(fest && !p && nr && nr.value !== '' && g && g.value !== '');
    };
    kurz();
    // Handynummer, E-Mail und Geschlecht aus dem Verzeichnis der Basis vorbelegen (nur leere Felder; Wunsch des Nutzers 19.12.2026).
    // Die Antwort gilt nur, solange noch derselbe Patient gewählt ist.
    /** Aufnahmebogen, der zum gewählten Patienten passt (privat oder gesetzlich), nach vorn; gesperrt oder angehakt wird nichts. '' = kein Patient. */
    var passende = function (art) {
      document.querySelectorAll('.fb-kachel[data-fb-vers]').forEach(function (k) { k.classList.toggle('passt', art !== '' && k.getAttribute('data-fb-vers') === art); });
    };
    /** Versicherung aus dem Verzeichnis für die Wahl in den Zeilen (Gesetzlich | Privat); '' = neuer oder unbekannter Patient: „Patient fragen“. */
    var vorwaehlen = function (art) { document.dispatchEvent(new CustomEvent('fb-versicherung', {detail: art})); };
    // Gehört die Nummer oder Adresse einem Heim oder einer Auskunftsperson, steht es unter den Feldern; ans Heim nur nach einer Rückfrage am Knopf (geprüft wird auf dem Server).
    var fremdLauf = 0;
    var fremdZeigen = function (j) {
      var kasten = document.querySelector('[data-fb-fremd]'), form = document.getElementById('fb-einladen');
      if (!kasten || !form) return;
      var f = (j && j.fremd) || {}, code = form.elements.sms_code;
      kasten.replaceChildren();
      var marken = ['telefon', 'email'].filter(function (n) { return f[n]; }).map(function (n, i) {
        var z = el('div', 'ph-fremd' + (f[n].frage ? ' stark' : '')), satz = el('p', '', f[n].satz);
        z.setAttribute('role', 'note');
        if (window.Praxisherz && window.Praxisherz.symbol) z.appendChild(window.Praxisherz.symbol(f[n].frage ? 'warnung' : 'info'));
        if (i === 0 && j.aendern) { var a = el('a', '', 'Im Verzeichnis ändern'); a.href = j.aendern; satz.append(' ', a); }
        z.appendChild(satz);
        kasten.appendChild(z);
        return f[n].marke;
      });
      if (j && j.hinterlegt === false) {
        var neu = el('p', 'fb-hinweis', 'Nummer oder Adresse steht nicht beim Patienten. Der Bogen zeigt dann nichts schon Gespeichertes, und neue Angaben daraus bestätigen Sie nach dem Ausfüllen.');
        neu.setAttribute('role', 'note');
        kasten.appendChild(neu);
      }
      if (marken.length) { var i = el('input'); i.type = 'hidden'; i.name = 'fremd'; i.value = marken.join(','); i.setAttribute('form', 'fb-einladen'); kasten.appendChild(i); }
      var fragen = function () {
        form.querySelectorAll('button[name="weg"]').forEach(function (b) {
          var frage = (b.value === 'email' && f.email && f.email.frage) || ((b.value === 'sms' || (code && code.checked)) && f.telefon && f.telefon.frage) || '';
          if (frage) b.setAttribute('data-frage', frage); else b.removeAttribute('data-frage');
        });
      };
      fragen();
      if (code) code.onchange = fragen;
    };
    var fremdHolen = function () {
      var w = function (n) { var i = document.querySelector(n); return i ? i.value.trim() : ''; }, nr = ++fremdLauf;
      var d = {kontext: w('#fb-einladen [data-fb-kontext]'), nummer: w('[data-fb-nummer]'), name: w('[data-fb-feld="name"]'), geburtsdatum: w('[data-fb-feld="geburtsdatum"]'), telefon: w('[data-fb-feld="telefon"]'), email: w('[data-fb-feld="email"]')};
      if ((!d.telefon && !d.email) || !window.fetch) { fremdZeigen(null); return; }
      fetch(basis + '/kontakt', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf, 'X-Praxisherz-Hintergrund': '1'}, body: JSON.stringify(d)})
        .then(function (a) { return a.ok ? a.json() : null; }).then(function (j) { if (j && nr === fremdLauf) fremdZeigen(j); }).catch(function () { /* der Server prüft beim Schicken */ });
    };
    document.querySelectorAll('[data-fb-feld="telefon"], [data-fb-feld="email"]').forEach(function (i) { i.onchange = fremdHolen; });
    var kontaktHolen = function (wer) {
      fremdLauf++;
      fremdZeigen(null);
      passende('');
      // Wechsel von einem Patienten zum anderen: neu wählen. Wer zuerst den Bogen wählt und dann den ersten Patienten, behält seine Wahl.
      var jetzt = wer && wer.name ? [wer.nummer || '', wer.name, wer.geburtsdatum || ''].join('|') : '';
      if (wegPatient && wegPatient !== jetzt) vorwaehlen('');
      wegPatient = jetzt;
      var n = document.querySelector('[data-fb-feld="name"]');
      fragtNach = '';
      if (!wer || !wer.name || !n || !window.fetch) return;
      fragtNach = wer.name; kurz();
      fetch(basis + '/kontakt', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf, 'X-Praxisherz-Hintergrund': '1'},
        body: JSON.stringify({nummer: wer.nummer || '', name: wer.name, geburtsdatum: wer.geburtsdatum || ''})})
        .then(function (a) { return a.ok ? a.json() : null; })
        .then(function (j) {
          if (n.value !== wer.name) return;
          fragtNach = '';
          if (!j || !j.ok) { kurz(); return; }
          passende(j.versicherung === 'privat' ? 'privat' : 'gesetzlich');
          if (j.versicherung) vorwaehlen(j.versicherung);
          ['telefon', 'email'].forEach(function (f) {
            var i = document.querySelector('[data-fb-feld="' + f + '"]');
            if (i && !i.value && j[f]) { i.value = j[f]; i.dispatchEvent(new Event('input', {bubbles: true})); }
          });
          geschlechtErgaenzen(j.geschlecht);
          kurz();
          // Steht in den Feldern dasselbe wie im Verzeichnis, reicht diese Antwort; sonst (von Hand getippt) noch einmal fragen
          var gleich = ['telefon', 'email'].every(function (f) { var i = document.querySelector('[data-fb-feld="' + f + '"]'); return !i || i.value.trim() === (j[f] || ''); });
          if (gleich) { fremdLauf++; fremdZeigen(j); } else fremdHolen();
        }).catch(function () { fragtNach = ''; kurz(); /* ohne Vorbelegung weiter */ });
    };
    // Bögen aus einem festen Link, die auf diesen Namen und dieses Geburtsdatum warten (Entwurf C): Die Karte fragt, zugeordnet wird nur mit „Ja“.
    var wartet = document.getElementById('fb-wartet');
    var wartendHolen = function (wer) {
      if (!wartet) return;
      wartet.replaceChildren();
      wartet.phWer = wer || null;
      if (!wer || !wer.name || !wer.geburtsdatum || !window.fetch) return;
      var rufe = function (mehr) {
        var d = {nummer: wer.nummer || '', name: wer.name, geburtsdatum: wer.geburtsdatum};
        Object.keys(mehr || {}).forEach(function (n) { d[n] = mehr[n]; });
        return fetch(basis + '/wartend', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf, 'X-Praxisherz-Hintergrund': '1'}, body: JSON.stringify(d)})
          .then(function (a) { return a.ok ? a.json() : null; });
      };
      rufe().then(function (j) {
        if (!j || !j.ok || wartet.phWer !== wer) return;
        j.boegen.forEach(function (b) {
          var k = el('section', 'card fb-wartet'), kopf = el('div', 'fb-fest-kopf');
          kopf.appendChild(el('h2', '', '„' + b.titel + '“ wartet'));
          kopf.appendChild(el('span', 'tag warn', b.wann + ' über den Link ausgefüllt'));
          k.appendChild(kopf);
          k.appendChild(el('p', '', 'Name und Geburtsdatum stimmen überein.'));
          var f = el('form', 'fb-aktionen');
          f.method = 'post';
          f.action = basis + '/';
          var felder = {'praxisherz-csrf': csrf, aktion: 'fest-zuordnen', id: b.id, name: wer.name, geburtsdatum: wer.geburtsdatum, nummer: wer.nummer || '', kontext: wer.kontext || ''};
          Object.keys(felder).forEach(function (n) { var i = el('input'); i.type = 'hidden'; i.name = n; i.value = felder[n]; f.appendChild(i); });
          if ((b.kontakt || []).length) f.appendChild(kontaktZeilen(b.kontakt));
          f.appendChild(el('button', 'primary', 'Ja, gehört zu ' + wer.name));
          if (wartet.getAttribute('data-offen') !== b.id) { var a = el('a', 'button secondary', 'Ansehen'); a.href = basis + '/?reiter=ohne&id=' + encodeURIComponent(b.id); f.appendChild(a); }
          var nein = el('button', 'secondary', 'Nein');
          nein.type = 'button';
          nein.addEventListener('click', function () { nein.disabled = true; rufe({nein: b.id}).then(function (r) { if (r && r.ok) k.remove(); else nein.disabled = false; }).catch(function () { nein.disabled = false; }); });
          f.appendChild(nein);
          k.appendChild(f);
          wartet.appendChild(k);
        });
      }).catch(function () { /* ohne Nachfrage weiter; die Bögen stehen unter „Ohne Patient“ */ });
    };
    wartendHolen(p);
    if (p) kontaktHolen(p);
    // Ohne Patienten aus T2med: dieselbe Auswahl wie in den anderen Modulen (Telefonbuch oder von Hand), füllt die Felder zum Schicken.
    if (!p && karte && karte.hasAttribute('data-wahl') && window.Praxisherz && window.Praxisherz.patientWahl) {
      var feld = function (n) { return document.querySelector('[data-fb-feld="' + n + '"]'); };
      window.Praxisherz.patientWahl(karte, {modul: 'fragebogen', csrf: csrf,
        waehlen: function (w, beimLaden) {
          if (feld('name')) feld('name').value = w.name;
          if (feld('geburtsdatum')) { feld('geburtsdatum').value = w.geburtsdatum; feld('geburtsdatum').readOnly = !!w.geburtsdatum; }
          document.querySelectorAll('[data-fb-nummer]').forEach(function (i) { i.value = w.nummer || ''; });
          ['telefon', 'email'].forEach(function (n) { var i = feld(n); if (i) i.value = ''; });
          geschlechtSetzen(w, beimLaden);
          kurz();
          kontaktHolen(w);
          wartendHolen(w);
        },
        entfernen: function () {
          fremdLauf++;
          fremdZeigen(null);
          geschlechtSetzen(null);
          wartendHolen(null);
          passende('');
          wegPatient = '';
          vorwaehlen('');
          ['name', 'geburtsdatum', 'telefon', 'email'].forEach(function (n) { var i = feld(n); if (i) { i.value = ''; i.readOnly = false; i.dispatchEvent(new Event('input', {bubbles: true})); } });
          document.querySelectorAll('[data-fb-nummer]').forEach(function (i) { i.value = ''; });
          kurz();
        }});
    }
    document.querySelectorAll('[data-fb-frei-ablegen]').forEach(function (k) { k.hidden = !passt(k, p); });
    document.querySelectorAll('[data-fb-ablegen]').forEach(function (k) {
      if (k.hasAttribute('data-gesperrt')) return;
      var ohne = !p && k.getAttribute('data-ohne');
      var ok = ohne || passt(k, p);
      k.disabled = !ok;
      var hinweis = document.querySelector('[data-fb-ablage-hinweis]');
      if (hinweis && !ohne) hinweis.textContent = ok ? 'Wird als PDF in die Akte von ' + p.name + ' gelegt.' : (p ? 'In T2med ist gerade „' + p.name + '“ geöffnet – das passt nicht zu diesem Fragebogen. Bitte den richtigen Patienten in T2med öffnen und dort „Fragebogen“ klicken.'
        : 'Zum Ablegen den Patienten in T2med öffnen und dort „Fragebogen“ klicken – dann genügt ein Klick hier.');
    });
  }

  /** Vorarzt und Vorsorge: den Patienten zu einem Bogen ohne Patientennummer wählen; nur wer dasselbe Geburtsdatum hat, bekommt den Knopf (der Server prüft es noch einmal). */
  function patientWahl() {
    var box = document.querySelector('[data-fb-patientwahl]');
    if (!box || !window.Praxisherz || !window.Praxisherz.telefonbuchSuche) return;
    var form = box.querySelector('form'), satz = box.querySelector('[data-fb-patientwahl-text]'), knopf = form.querySelector('button'), suche = box.querySelector('[data-fb-psuche]');
    suche.addEventListener('input', function () { satz.hidden = knopf.hidden = true; });
    window.Praxisherz.telefonbuchSuche(suche, {waehlen: function (t) {
      var name = [t.vorname, t.nachname].filter(Boolean).join(' '), passt = !!t.nummer && t.geburt === box.getAttribute('data-geb');
      form.elements.nummer.value = passt ? t.nummer : '';
      suche.value = name;
      satz.textContent = !t.nummer ? 'Dieser Eintrag hat keine Patientennummer.' : passt ? 'Geburtsdatum stimmt überein, Patientennummer ' + t.nummer + '.' : 'Das Geburtsdatum passt nicht zu diesem Fragebogen.';
      satz.className = passt ? 'fb-hinweis' : 'fb-warnung';
      satz.hidden = false;
      knopf.querySelector('span').textContent = name + ' wählen';
      knopf.hidden = !passt;
    }});
  }

  /** „Ohne Patient“: Suche im Verzeichnis; nach der Wahl steht da, wem der Bogen gehören soll, erst der Knopf ordnet zu. */
  function zuordnenSuche() {
    var box = document.querySelector('[data-fb-zuordnen]');
    if (!box || !window.Praxisherz || !window.Praxisherz.telefonbuchSuche) return;
    var form = box.querySelector('form'), satz = box.querySelector('[data-fb-zuordnen-text]'), knopf = form.querySelector('button');
    var suche = box.querySelector('[data-fb-psuche]');
    var kasten = null, lauf = 0;
    var zu = function () { satz.hidden = knopf.hidden = true; lauf++; if (kasten) kasten.remove(); kasten = null; };
    suche.addEventListener('input', zu);
    window.Praxisherz.telefonbuchSuche(suche, {waehlen: function (t) {
      var name = [t.vorname, t.nachname].filter(Boolean).join(' '), passtGeb = t.geburt === box.getAttribute('data-geb');
      form.elements.name.value = name;
      form.elements.geburtsdatum.value = t.geburt || '';
      form.elements.nummer.value = t.nummer || '';
      suche.value = name;
      satz.textContent = !t.geburt ? 'Bei diesem Patienten fehlt das Geburtsdatum. Bitte zuerst ergänzen (Praxis → Verzeichnis).' : passtGeb ? 'Geburtsdatum stimmt überein.' : 'Achtung: anderes Geburtsdatum (' + datumDe(t.geburt) + '). Bitte vorher klären.';
      satz.className = passtGeb ? 'fb-hinweis' : 'fb-warnung';
      satz.hidden = false;
      knopf.querySelector('span').textContent = 'Zu ' + name + ' zuordnen';
      if (!t.geburt) return;
      // Erst steht da, was vom Verzeichnis abweicht, dann der Knopf. Ohne Antwort geht es weiter: Der Server übernimmt Abweichendes nie ohne Haken.
      var nr = ++lauf, zeig = function (j) {
        if (nr !== lauf) return;
        if (kasten) kasten.remove();
        kasten = kontaktZeilen(j && j.kontakt);
        form.insertBefore(kasten, knopf);
        knopf.hidden = false;
      };
      fetch(basis + '/wartend', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf},
        body: JSON.stringify({vergleich: box.getAttribute('data-id'), nummer: t.nummer || '', name: name, geburtsdatum: t.geburt})})
        .then(function (a) { return a.ok ? a.json() : null; }).then(zeig, function () { zeig(null); });
    }});
  }
  var suchen = function () { zuordnenSuche(); patientWahl(); };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', suchen); else suchen();

  // Patient dieses Tabs aus einem anderen Modul (core.js): z. B. Kasse aus T2med geöffnet, danach Fragebogen ohne neuen Aufruf.
  var PH = window.Praxisherz && window.Praxisherz.patient;
  function uebernehmen() {
    if (!PH) return Promise.resolve();
    var eigen = patient();
    // Anderswo entfernt oder neuer Patient aus T2med: der bisherige gilt hier auch nicht mehr.
    if (eigen && eigen.ph && !PH.gilt(eigen.ph)) { patientSetzen(null); eigen = null; }
    return PH.holen('fragebogen', eigen && eigen.ph).then(function (h) {
      if (!h) return;
      var kopf = document.querySelector('.seitenkopf');
      if (h.fehler) { var f = el('p', h.ersatz ? 'notice' : 'error', h.fehler); f.setAttribute('role', h.ersatz ? 'status' : 'alert'); if (kopf) kopf.after(f); return; }
      var laden = el('p', 'notice', 'Patient ' + (h.name || '') + ' wird übernommen …');
      if (kopf) kopf.after(laden);
      var daten = new URLSearchParams();
      daten.set('praxisherz-csrf', csrf);
      daten.set('code', h.code);
      daten.set('von', h.von);
      return fetch(basis + '/uebergabe-einloesen', {method: 'POST', credentials: 'same-origin', body: daten})
        .then(function (r) { return r.json().then(function (j) { return {ok: r.ok, j: j}; }); })
        .then(function (a) {
          laden.remove();
          if (a.ok && a.j.patient) {
            a.j.patient.ph = h.id;
            patientSetzen(a.j.patient);
            document.dispatchEvent(new CustomEvent('ph-patient'));
            return;
          }
          var f = el('p', 'error', a.j.error || 'Der Patient ließ sich nicht übernehmen.');
          f.setAttribute('role', 'alert');
          if (kopf) kopf.after(f);
        })
        .catch(function () { laden.remove(); });
    });
  }

  /** Kontakt des Bogens neben dem Verzeichnis (wie Ansicht::kontaktZeilen); weicht er ab, wird er nur mit dem Haken übernommen. */
  function kontaktZeilen(liste) {
    var d = el('div', 'fb-kontakt-vgl'), ab = false;
    (liste || []).forEach(function (x) {
      var p = el('p', '', x.feld + ' im Bogen: ' + x.wert + ' ');
      if (x.stand === 'anders' || x.klaeren) ab = true;
      if (x.stand) p.appendChild(el('span', 'tag' + ({gleich: ' ok', anders: ' warn'}[x.stand] || ''), x.stand === 'gleich' ? 'gleich wie im Verzeichnis' : x.stand === 'anders' ? 'im Verzeichnis: ' + x.da : 'noch nicht im Verzeichnis'));
      d.appendChild(p);
    });
    if (ab) {
      var l = el('label', 'fb-check'), c = el('input');
      c.type = 'checkbox'; c.name = 'kontakt'; c.value = '1';
      l.appendChild(c);
      l.appendChild(document.createTextNode(' Mit dem Patienten geklärt: neue Angaben übernehmen'));
      d.appendChild(l);
    }
    return d;
  }

  function startcode() {
    // Musste sich die Person erst anmelden, hat die Anmeldeseite der Basis den Code im Tab gemerkt.
    var m = (function () { var h = location.hash || ''; if (!/launch=[0-9a-f]{64}/.test(h)) { try { h = sessionStorage.getItem('praxisherz-launch') || ''; } catch (e) { h = ''; } } try { sessionStorage.removeItem('praxisherz-launch'); } catch (e) { /* ohne sessionStorage */ } return h; })().match(/launch=([0-9a-f]{64})/);
    if (!m) return uebernehmen();
    history.replaceState(null, '', location.pathname + location.search);
    // Der Server lädt den Patienten gerade noch aus T2med (parallel zum Öffnen des Browsers); bis dahin wartet das Einlösen.
    var laden = el('p', 'notice', 'Patient wird aus T2med geladen …');
    var kopfLaden = document.querySelector('.seitenkopf');
    if (kopfLaden) kopfLaden.after(laden);
    var daten = new URLSearchParams();
    daten.set('praxisherz-csrf', csrf);
    daten.set('code', m[1]);
    return fetch(basis + '/start-einloesen', {method: 'POST', credentials: 'same-origin', body: daten})
      .then(function (r) { return r.json().then(function (j) { return {ok: r.ok, j: j}; }); })
      .then(function (a) {
        laden.remove();
        if (a.ok && a.j.patient) {
          // Für die anderen Module dieses Tabs merken (Kasse, Signatur, Sono übernehmen ihn beim Öffnen).
          if (PH) a.j.patient.ph = PH.merken({ modul: 'fragebogen', pfad: basis, ref: a.j.patient.kontext, csrf: csrf, name: a.j.patient.name, geburtsdatum: a.j.patient.geburtsdatum, nummer: a.j.patient.nummer || '', geschlecht: a.j.patient.geschlecht });
          patientSetzen(a.j.patient);
          // Knöpfe „Geri-Assessment“ und „Scores“ in T2med: gleich dorthin (der Patient steht im Speicher dieses Tabs)
          if (a.j.patient.ziel === 'geri') { location.replace(basis + '/scores?geri=1'); return; }
          if (a.j.patient.ziel === 'scores' && location.pathname.replace(/\/$/, '') !== basis + '/scores') location.replace(basis + '/scores');
          return;
        }
        var f = el('p', 'error', a.j.error || 'Der Start aus T2med ist abgelaufen. Bitte erneut aus T2med öffnen.');
        f.setAttribute('role', 'alert');
        var kopf = document.querySelector('.seitenkopf');
        if (kopf) kopf.after(f);
      })
      .catch(function () { laden.remove(); /* Netz */ });
  }

  // ---- Liste filtern ------------------------------------------------------------------------------------------------------
  function filter() {
    var suche = document.querySelector('[data-fb-suche]');
    if (!suche) return;
    var chip = '';
    var anwenden = function () {
      // Wort für Wort: findet „Anna Berger“, „Berger Anna“ und „Berger, Anna“
      var worte = norm(suche.value).split(/[\s,]+/).filter(Boolean);
      document.querySelectorAll('.vg-liste .vg-zeile').forEach(function (z) {
        var text = z.getAttribute('data-suche') || '';
        z.hidden = !worte.every(function (w) { return text.indexOf(w) >= 0; }) || (chip && z.getAttribute('data-bogen') !== chip);
      });
    };
    suche.addEventListener('input', anwenden);
    document.querySelectorAll('[data-fb-chip]').forEach(function (c) {
      c.addEventListener('click', function () {
        chip = c.getAttribute('data-fb-chip');
        document.querySelectorAll('[data-fb-chip]').forEach(function (x) { x.classList.toggle('on', x === c); });
        anwenden();
      });
    });
  }

  // ---- Import ---------------------------------------------------------------------------------------------------------------
  function importieren() {
    var feld = document.querySelector('[data-fb-import]');
    if (!feld) return;
    feld.addEventListener('change', function () {
      var datei = feld.files && feld.files[0];
      if (!datei) return;
      var alt = document.querySelector('.fb-import-fehler');
      if (alt) alt.remove();
      datei.text().then(function (text) {
        return fetch(basis + '/vorlagen/import', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': csrf}, body: text});
      }).then(function (r) { return r.json(); }).then(function (j) {
        if (j.ok && j.url) { location.href = j.url; return; }
        throw new Error(j.error || 'Import fehlgeschlagen.');
      }).catch(function (e) {
        var f = el('p', 'error fb-import-fehler', e.message);
        f.setAttribute('role', 'alert');
        document.querySelector('.fb-werkzeuge').after(f);
      });
      feld.value = '';
    });
  }

  function start() {
    var drucken = document.querySelector('[data-fb-drucken]');
    if (drucken) { drucken.addEventListener('click', function () { window.print(); }); setTimeout(function () { window.print(); }, 300); }
    filter();
    importieren();
    startcode().then(zeigen);
    zeigen();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
// Symbol und Farbe des Bogens (Entwurf C): Vorschau im Knopf nachziehen, Feld schließt nach der Symbolwahl und beim Klick daneben
(function () {
  function los() {
    var wahl = document.querySelector('[data-fb-symwahl]');
    if (!wahl) return;
    var vorschau = wahl.querySelector('summary .fb-sym');
    wahl.addEventListener('change', function (e) {
      var t = e.target;
      if (!vorschau || !t || t.type !== 'radio') return;
      if (t.name === 'symbol') {
        var neu = t.parentNode.querySelector('svg');
        var alt = vorschau.querySelector('svg');
        if (neu) { if (alt) vorschau.replaceChild(neu.cloneNode(true), alt); else vorschau.appendChild(neu.cloneNode(true)); }
        wahl.open = false;
      } else if (t.name === 'farbe') {
        vorschau.className = vorschau.className.replace(/\s*pf-\d+/g, '') + (t.value !== '0' ? ' pf-' + t.value : '');
      }
    });
    document.addEventListener('click', function (e) { if (wahl.open && !wahl.contains(e.target)) wahl.open = false; });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && wahl.open) { wahl.open = false; wahl.querySelector('summary').focus(); } });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', los); else los();
})();
// Fragebogen schicken (zweiter Entwurf C, Wahl des Nutzers 11.12.2026): links eine Liste mit Haken – Favoriten oben, Gruppen, darunter die
// Kategorien zum Aufklappen (eigene Reihenfolge je Abschnitt per Ziehen oder Alt + Pfeil, gespeichert je Benutzer, Stern = Favorit) –,
// rechts fest der Patient, die gewählten Bögen in ihrer Reihenfolge (ein Link für alle) und die Versandknöpfe.
// Gespeicherte Gruppen gelten für das ganze Team. Ohne Skript bleiben die Zeilen einfache Haken. Alle Texte als textContent.
(function () {
  'use strict';
  function los() {
    var ws = document.querySelector('[data-fb-ws]');
    var form = ws && ws.closest('form');
    var datenEl = document.getElementById('fb-auswahl');
    if (!ws || !form || !datenEl) return;
    var meta = document.querySelector('meta[name="praxisherz-csrf"]');
    var csrf = meta ? meta.getAttribute('content') : '';
    var basis = (location.pathname.match(/^\/[a-z0-9-]+/) || ['/fragebogen'])[0];
    var daten = {};
    try { daten = JSON.parse(datenEl.textContent || '{}'); } catch (e) { daten = {}; }
    var max = daten.max || 6;
    var gruppen = daten.gruppen || [];
    var box = ws.querySelector('[data-fb-kacheln]');
    var korb = ws.querySelector('[data-fb-korb]');
    var anzahl = ws.querySelector('[data-fb-anzahl]');
    var info = ws.querySelector('[data-fb-korb-info]');
    var ablage = ws.querySelector('[data-fb-ablage]');
    var teil = ws.querySelector('[data-fb-korb-teil]');
    var merken = ws.querySelector('[data-fb-gruppe-merken]');
    var gruppenBox = ws.querySelector('[data-fb-gruppen]');
    var suche = ws.querySelector('[data-fb-suche]');
    var abschnitte = Array.prototype.slice.call(ws.querySelectorAll('[data-fb-abschnitt]'));
    var leerSuche = ws.querySelector('[data-fb-leer-suche]');
    var zuletzt = ws.querySelector('[data-fb-zuletzt]');
    var folgeFeld = form.querySelector('[data-fb-reihenfolge]');
    var folge = [];
    ws.classList.add('sortierbar');

    function el(tag, klasse, text) { var e = document.createElement(tag); if (klasse) e.className = klasse; if (text !== undefined) e.textContent = text; return e; }
    function sym(name) { return window.Praxisherz && window.Praxisherz.symbol ? window.Praxisherz.symbol(name) : document.createTextNode(''); }
    function kacheln() { return Array.prototype.slice.call(box.querySelectorAll('.fb-kachel')); }
    function sichtbare() { return kacheln().filter(function (k) { return !k.hidden; }); }
    function kachel(id) { return box.querySelector('.fb-kachel[data-fb-bogen="' + id + '"]'); }
    function haken(id) { var k = kachel(id); return k ? k.querySelector('[data-fb-wahl]') : null; }
    function fehler(x, bei) { if (window.Praxisherz && window.Praxisherz.meldung) window.Praxisherz.meldung(x && x.message ? x.message : String(x), false, bei || ws); }
    function api(d) {
      return fetch(basis + '/auswahl', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf}, body: JSON.stringify(d)})
        .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error(j.error || 'Fehler ' + r.status); return j; }); });
    }

    // ---- Korb: gewählte Bögen in ihrer Reihenfolge -------------------------------------------------------------------------
    function korbZeichnen() {
      while (korb.firstChild) korb.removeChild(korb.firstChild);
      folge.forEach(function (id, i) {
        var k = kachel(id);
        if (!k) return;
        var li = el('li');
        li.setAttribute('data-id', id);
        var s = k.querySelector('.fb-sym');
        if (s) { var c = s.cloneNode(true); c.className = c.className.replace(/\bgross\b/, 'klein'); li.appendChild(c); }
        var name = el('span', 't', k.querySelector('b').textContent);
        var wt = wegText(k);
        if (wt) name.appendChild(el('small', '', wt.text));
        li.appendChild(name);
        var griff = el('button', 'zieh-griff');
        griff.type = 'button';
        griff.title = 'Ziehen oder Alt + Pfeil: Reihenfolge ändern';
        griff.setAttribute('aria-label', (i + 1) + '. ' + k.querySelector('b').textContent + ' – Reihenfolge ändern mit Alt und Pfeil');
        griff.appendChild(sym('griff'));
        var x = el('button', 'ib');
        x.type = 'button';
        x.title = 'Herausnehmen';
        x.setAttribute('aria-label', k.querySelector('b').textContent + ' herausnehmen');
        x.appendChild(sym('schliessen'));
        x.addEventListener('click', function () { weg(id); });
        li.insertBefore(griff, li.firstChild);
        li.appendChild(x);
        korb.appendChild(li);
      });
      anzahl.textContent = String(folge.length);
      if (folgeFeld) folgeFeld.value = folge.join(',');
      info.hidden = folge.length < 2;
      info.textContent = folge.length < 2 ? '' : 'Ein Link für alle ' + folge.length + ' Bögen, jeder wird einzeln abgelegt.';
      ablage.textContent = folge.length >= max ? 'Höchstens ' + max + ' Fragebögen auf einmal' : 'Bitte einen Fragebogen anhaken';
      ablage.hidden = folge.length > 0 && folge.length < max;
      merken.hidden = folge.length < 2;
      lehrPruefen();
      gruppenZeichnen();
    }
    // ---- Wege: Gesetzlich | Privat | Patient fragen, dazu „Vertretung“ (gilt für den Patienten, also in allen Zeilen gleich) ----------
    var wegSelbst = false;       // von Hand gewählt: das Verzeichnis ändert daran nichts mehr
    // Nach einer Fehlermeldung hat core.js die Wahl von eben schon wieder eingetragen (data-wieder): sie bleibt, sonst ginge still der falsche Bogen hinaus.
    var wiederVers = box.querySelector('[data-fb-vers-wahl][data-wieder]:checked'), wiederVertr = box.querySelector('[data-fb-vertr-wahl][data-wieder]:checked');
    var wieder = wiederVers || wiederVertr ? {vers: wiederVers ? wiederVers.value : 'fragen', selbst: !!wiederVers, vertr: !!wiederVertr} : null;
    box.querySelectorAll('[data-fb-vers-wahl][data-wieder], [data-fb-vertr-wahl][data-wieder]').forEach(function (x) { x.removeAttribute('data-wieder'); });
    function wegVon(k) {
      var f = k.querySelector('[data-fb-weg]');
      if (!f) return null;
      var v = f.querySelector('[data-fb-vers-wahl]:checked'), x = f.querySelector('[data-fb-vertr-wahl]');
      return {feld: f, noetig: f.hasAttribute('data-fb-weg-noetig'), vers: v ? v.value : '', vertr: !!(x && x.checked)};
    }
    function wegText(k) {
      var w = wegVon(k);
      if (!w) return null;
      var t = [w.vers === 'fragen' ? 'Patient wird gefragt' : (w.vers === 'privat' ? 'Privat' : (w.vers ? 'Gesetzlich' : '')), w.vertr ? 'Vertretung' : ''].filter(Boolean).join(' · ');
      return t ? {text: t} : null;
    }
    function wegZeigen() {
      kacheln().forEach(function (k) {
        var w = wegVon(k);
        if (!w) return;
        var zahlen = {};
        try { zahlen = JSON.parse(w.feld.getAttribute('data-fb-weg')); } catch (e) { /* egal */ }
        var n = zahlen[(w.noetig ? w.vers : Object.keys(zahlen)[0].split('|')[0]) + '|' + (w.vertr ? 1 : 0)];
        var satz = w.feld.querySelector('[data-fb-weg-zahl]');
        satz.textContent = n === undefined ? '' : (w.vers === 'fragen' ? 'bis zu ' : '') + n + ' Fragen';
      });
    }
    function wegSetzen(vers, vertr) {
      box.querySelectorAll('[data-fb-vers-wahl]').forEach(function (r) { if (vers !== null) r.checked = r.value === vers; });
      box.querySelectorAll('[data-fb-vertr-wahl]').forEach(function (c) { if (vertr !== null) c.checked = vertr; });
      wegZeigen();
      korbZeichnen();
    }
    document.addEventListener('fb-versicherung', function (e) {
      if (!e.detail) { wegSelbst = false; wegSetzen('fragen', false); return; }        // anderer oder kein Patient: der Bogen fragt ihn
      if (!wegSelbst) wegSetzen(e.detail, null);
    });
    // Nur Anmeldungen zur Lehrpraxis gewählt: Name und Geburtsdatum sind keine Pflicht, die E-Mail-Adresse schon (der Server prüft ebenso).
    function lehrPruefen() {
      var lehr = folge.length > 0 && folge.every(function (id) { var k = kachel(id); return k && k.hasAttribute('data-fb-lehr'); });
      var m = form.elements.email;
      if (m) m.required = lehr;
      var strich = document.querySelector('[data-fb-felder]');
      if (strich) { strich.classList.toggle('lehr', lehr); strich.hidden = !lehr && !strich.classList.contains('kurz'); }
      form.setAttribute('data-fb-lehr-nur', lehr ? '1' : '');
      var hinweis = form.querySelector('[data-fb-lehr-info]');
      if (hinweis) hinweis.hidden = !lehr;
      document.dispatchEvent(new CustomEvent('fb-geb'));      // Hinweis „ohne Geburtsdatum“ (gebHinweis)
    }
    function dazu(id, bei) {
      id = String(id);
      if (folge.indexOf(id) >= 0 || !kachel(id)) return true;
      if (folge.length >= max) { var h = haken(id); if (h) h.checked = false; fehler('Höchstens ' + max + ' Fragebögen auf einmal.', bei || teil); return false; }
      folge.push(id);
      var h2 = haken(id);
      if (h2) h2.checked = true;
      korbZeichnen();
      return true;
    }
    function weg(id) {
      id = String(id);
      folge = folge.filter(function (x) { return x !== id; });
      var h = haken(id);
      if (h) h.checked = false;
      korbZeichnen();
    }
    function setzen(ids) {
      folge.slice().forEach(function (id) { var h = haken(id); if (h) h.checked = false; });
      folge = [];
      ids.forEach(function (id) { if (folge.length < max && kachel(id)) { folge.push(String(id)); haken(id).checked = true; } });
      korbZeichnen();
    }
    // „Patient fragen“ ist vorgewählt: Ein Klick darauf ändert nichts am Punkt, wählt aber bewusst – und den Bogen dazu.
    box.addEventListener('click', function (e) {
      if (!e.target.matches || !e.target.matches('[data-fb-vers-wahl]')) return;
      wegSelbst = true;
      var kk = e.target.closest('.fb-kachel');
      dazu(kk.getAttribute('data-fb-bogen'), kk);
    });
    box.addEventListener('change', function (e) {
      var h = e.target;
      if (h.matches && h.matches('[data-fb-vers-wahl], [data-fb-vertr-wahl]')) {
        // Ein Klick wählt Weg und Bogen zugleich.
        var vers = h.matches('[data-fb-vers-wahl]');
        if (vers) wegSelbst = true;
        wegSetzen(vers ? h.value : null, vers ? null : h.checked);
        if (vers || h.checked) dazu(h.closest('.fb-kachel').getAttribute('data-fb-bogen'), h.closest('.fb-kachel'));
        return;
      }
      if (!h.matches || !h.matches('[data-fb-wahl]')) return;
      if (h.checked) dazu(h.value, h.closest('.fb-kachel')); else weg(h.value);
    });
    // Nach „Zurück“ im Browser können Haken schon gesetzt sein.
    kacheln().forEach(function (k) { var h = k.querySelector('[data-fb-wahl]'); if (h && h.checked) folge.push(h.value); });
    ws.querySelectorAll('[data-fb-dazu]').forEach(function (b) { b.addEventListener('click', function () { dazu(b.getAttribute('data-fb-dazu'), b); }); });
    form.addEventListener('submit', function (e) {
      if (folgeFeld) folgeFeld.value = folge.join(',');
      if (form.elements.vers_selbst) form.elements.vers_selbst.value = wegSelbst ? '1' : '';
      var knopf = e.submitter;
      if (knopf && knopf.name === 'weg' && !folge.length) { e.preventDefault(); fehler('Bitte zuerst links einen Fragebogen anhaken.', teil); return; }
      // Der Patient kommt aus der Karte oben; ohne ihn (außer bei der Anmeldung zur Lehrpraxis) wird nichts geschickt.
      var pk = document.getElementById('fb-patient'), el = form.elements;
      if (knopf && knopf.name === 'weg' && form.getAttribute('data-fb-lehr-nur') !== '1') {
        if (!el.name || el.name.value === '') {
          e.preventDefault(); fehler('Bitte oben einen Patienten wählen.', pk || teil);
          var sf = pk && pk.querySelector('input[type="search"]'); if (sf) sf.focus();
        } else if (el.geburtsdatum && el.geburtsdatum.value === '' && (knopf.value.indexOf('tablet:') === 0 || (el.geburtsdatum.validity && el.geburtsdatum.validity.badInput))) {
          // Ohne Geburtsdatum geht der Bogen ohne die Sperre hinaus (Hinweis unter den Feldern); nur am Tablet meldet sich der Patient damit an.
          e.preventDefault(); fehler(knopf.value.indexOf('tablet:') === 0 ? 'Am Tablet tippt der Patient sein Geburtsdatum ein. Bitte oben eintragen.' : 'Bitte das Geburtsdatum vollständig eintragen.', pk || teil); el.geburtsdatum.focus();
        }
      }
      if (!e.defaultPrevented && knopf && knopf.name === 'weg' && knopf.value === 'email' && el.email && el.email.value.trim() === '') {
        e.preventDefault(); fehler('Bitte die E-Mail-Adresse eintragen.', pk || teil); el.email.focus();
      }
    });

    // ---- Abschnitte (Favoriten, Kategorien) und Suche --------------------------------------------------------------------------
    function abschnitt(name) { return abschnitte.filter(function (a) { return a.getAttribute('data-fb-abschnitt') === name; })[0] || null; }
    function zaehlen() {
      abschnitte.forEach(function (a) { var z = a.querySelector('[data-fb-zahl]'); if (z) z.textContent = String(a.querySelectorAll('.fb-kachel').length); });
    }
    function filtern() {
      var q = suche ? suche.value.trim().toLowerCase() : '';
      var n = 0;
      kacheln().forEach(function (k) {
        var ok = !q || q.split(/\s+/).every(function (w) { return (k.getAttribute('data-suche') || '').indexOf(w) >= 0; });
        k.hidden = !ok;
        if (ok) n++;
      });
      // Beim Suchen klappen alle Abschnitte auf; danach gilt wieder der Stand von vorher.
      abschnitte.forEach(function (a) {
        if (q) { if (!a.hasAttribute('data-vor')) a.setAttribute('data-vor', a.open ? '1' : '0'); a.open = true; }
        else if (a.hasAttribute('data-vor')) { a.open = a.getAttribute('data-vor') === '1'; a.removeAttribute('data-vor'); }
      });
      leerSuche.hidden = !(q && n === 0);
      if (zuletzt) zuletzt.hidden = !!q;
    }
    if (suche) {
      suche.addEventListener('input', filtern);
      suche.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    }

    // ---- Stern = Favorit (je Benutzer) ---------------------------------------------------------------------------------------
    function favorit(k, an) {
      var stern = k.querySelector('[data-fb-stern]');
      var vorher = k.getAttribute('data-fav') === '1';
      function stellen(x) {
        k.setAttribute('data-fav', x ? '1' : '0');
        stern.setAttribute('aria-pressed', x ? 'true' : 'false');
        while (stern.firstChild) stern.removeChild(stern.firstChild);
        stern.appendChild(sym(x ? 'stern-voll' : 'stern'));
        // Favoriten stehen oben, alle anderen in ihrer Kategorie.
        var ziel = abschnitt(x ? 'fav' : 'k:' + k.getAttribute('data-kat'));
        var liste = ziel && ziel.querySelector('[data-fb-liste]');
        if (liste && k.parentNode !== liste) liste.appendChild(k);
        zaehlen();
      }
      stellen(an);
      api({aktion: 'favorit', id: +k.getAttribute('data-fb-bogen'), an: an}).then(function () { ordnenSpeichern(); })
        .catch(function (x) { stellen(vorher); fehler(x, k); });
    }
    box.addEventListener('click', function (e) {
      var stern = e.target.closest && e.target.closest('[data-fb-stern]');
      if (stern) favorit(stern.closest('.fb-kachel'), stern.getAttribute('aria-pressed') !== 'true');
    });

    // ---- Eigene Reihenfolge der Zeilen (Ziehen, Alt + Pfeil), Ziehen in die Favoriten und nach rechts zu den gewählten Bögen --------
    function ordnenSpeichern() {
      api({aktion: 'ordnen', ids: kacheln().map(function (k) { return +k.getAttribute('data-fb-bogen'); })}).catch(function (x) { fehler(x, box); });
    }
    kacheln().forEach(function (k) { if (!k.querySelector('.zieh-griff')) k.insertBefore(window.Praxisherz.griff('Ziehen: Reihenfolge, Favoriten oder nach rechts zu den gewählten Bögen'), k.firstChild); });
    function dazuZiel(k) { dazu(k.getAttribute('data-fb-bogen'), ablage); }
    window.Praxisherz.ziehen(ws, {
      zeile: '.fb-kachel', griff: '.zieh-griff', listen: '[data-fb-liste]', flaeche: '[data-fb-abschnitt]',
      zuListe: function (t) { var a = t.closest('[data-fb-abschnitt]'); return a ? a.querySelector('[data-fb-liste]') : null; },
      ziele: [{auswahl: '.fb-korb', ablegen: dazuZiel}],
      name: function (k) { return k.querySelector('b').textContent; },
      // Andere Abschnitte: nur auf „Favoriten“ (Stern an) oder aus den Favoriten heraus (Stern aus)
      darf: function (k, liste) {
        if (!liste || liste === k.parentNode) return true;
        var a = liste.closest('[data-fb-abschnitt]');
        return (a && a.getAttribute('data-fb-abschnitt') === 'fav') || k.getAttribute('data-fav') === '1' ? true : 'Die Kategorie ändern Sie unter „Vorlagen“.';
      },
      fertig: function (e) {
        var k = e.zeile;
        if (e.liste !== e.von) { favorit(k, e.liste.closest('[data-fb-abschnitt]').getAttribute('data-fb-abschnitt') === 'fav'); return true; }
        var alt = k.nextSibling, liste = k.parentNode;
        liste.insertBefore(k, e.vor);
        if (e.taste) { var f = k.querySelector('input'); if (f) f.focus(); }
        api({aktion: 'ordnen', ids: kacheln().map(function (x) { return +x.getAttribute('data-fb-bogen'); })}).catch(function (x) { liste.insertBefore(k, alt); fehler(x, box); });
        return true;
      }
    });

    // ---- Reihenfolge im Korb (Ziehen, Alt + Pfeil) --------------------------------------------------------------------------------
    window.Praxisherz.ziehen(korb, {
      zeile: 'li[data-id]', griff: '.zieh-griff',
      name: function (li) { return (li.querySelector('.t') || li).textContent.trim(); },
      fertig: function (e) {
        var id = e.zeile.getAttribute('data-id'), vor = e.vor ? e.vor.getAttribute('data-id') : '';
        folge = folge.filter(function (x) { return x !== id; });
        folge.splice(vor ? folge.indexOf(vor) : folge.length, 0, id);
        korbZeichnen();
        var neu = e.taste ? korb.querySelector('li[data-id="' + id + '"] .zieh-griff') : null;
        if (neu) neu.focus();
        return true;
      }
    });

    // ---- Gespeicherte Gruppen (für das ganze Team) -------------------------------------------------------------------------------
    function gruppenZeichnen() {
      while (gruppenBox.firstChild) gruppenBox.removeChild(gruppenBox.firstChild);
      var da = 0;
      gruppen.forEach(function (g) {
        var ids = g.boegen.map(String).filter(function (id) { return kachel(id); });
        if (!ids.length) return;
        da++;
        var wrap = el('div', 'fb-gruppe' + (ids.join(',') === folge.join(',') ? ' an' : ''));
        var wahl = el('button', 'fb-gruppe-wahl');
        wahl.type = 'button';
        wahl.title = 'Diese Bögen wählen';
        wahl.appendChild(sym('ordner'));
        var t = el('span');
        t.appendChild(el('b', '', g.name));
        t.appendChild(el('small', '', ids.map(function (id) { return kachel(id).querySelector('b').textContent; }).join(' · ')));
        wahl.appendChild(t);
        wahl.addEventListener('click', function () { setzen(ids); });
        var x = el('button', 'fb-gruppe-weg');
        x.type = 'button';
        x.title = 'Gruppe löschen';
        x.setAttribute('aria-label', 'Gruppe ' + g.name + ' löschen');
        x.setAttribute('data-loeschen', 'Gruppe „' + g.name + '“ löschen?');
        x.appendChild(sym('schliessen'));
        x.addEventListener('click', function () {
          api({aktion: 'gruppe-loeschen', id: g.id}).then(function (j) { gruppen = j.gruppen || []; gruppenZeichnen(); }).catch(function (y) { fehler(y, gruppenBox); });
        });
        wrap.appendChild(wahl);
        wrap.appendChild(x);
        gruppenBox.appendChild(wrap);
      });
      gruppenBox.hidden = da === 0;
    }
    var nameFeld = merken.querySelector('[data-fb-gruppe-name]');
    nameFeld.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); merken.querySelector('[data-fb-gruppe-speichern]').click(); } });
    merken.querySelector('[data-fb-gruppe-speichern]').addEventListener('click', function (e) {
      var knopf = e.currentTarget;
      api({aktion: 'gruppe-speichern', name: nameFeld.value, boegen: folge.map(Number)}).then(function (j) {
        gruppen = j.gruppen || [];
        gruppenZeichnen();
        merken.open = false;
        if (window.Praxisherz && window.Praxisherz.meldung) window.Praxisherz.meldung('Gruppe „' + nameFeld.value.trim() + '“ gespeichert.', true, knopf);
        nameFeld.value = '';
      }).catch(function (y) { fehler(y, knopf); });
    });

    zaehlen();
    filtern();
    // Nach „Neu laden“ nie die Wahl für den vorigen Patienten, nach einer Fehlermeldung die eben getroffene
    wegSelbst = !!wieder && wieder.selbst;
    wegSetzen(wieder ? wieder.vers : 'fragen', !!wieder && wieder.vertr);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', los); else los();
})();

/* Einstellungen → Tablets: Solange ein Koppel-Code zu sehen ist, Restzeit zeigen und nachsehen, ob ein Tablet ihn schon eingelöst hat. */
(function () {
  function los() {
    var alle = document.querySelectorAll('[data-fb-koppeln]');
    if (!alle.length || !window.fetch) return;
    var basis = (location.pathname.match(/^\/[a-z0-9-]+/) || ['/fragebogen'])[0];
    var csrf = (document.querySelector('meta[name="praxisherz-csrf"]') || {content: ''}).content;
    alle.forEach(function (k) {
      var id = k.getAttribute('data-fb-koppeln'), bis = Number(k.getAttribute('data-bis')) * 1000, rest = k.querySelector('[data-fb-rest]');
      var neu = function () { window.location.replace(window.location.pathname + '?tablet=' + encodeURIComponent(id) + '#tablets'); window.location.reload(); };
      var uhr = setInterval(function () {
        if (document.hidden || k.offsetParent === null) return;
        var m = Math.ceil((bis - Date.now()) / 60000);
        if (m <= 0) { clearInterval(uhr); neu(); return; }
        rest.textContent = 'Gilt noch ' + m + (m === 1 ? ' Minute' : ' Minuten');
        fetch(basis + '/tablet-stand', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf, 'X-Praxisherz-Hintergrund': '1'}, body: JSON.stringify({id: id})})
          .then(function (a) { return a.ok ? a.json() : null; }).then(function (j) { if (j && j.gekoppelt) { clearInterval(uhr); neu(); } }).catch(function () { /* beim nächsten Mal */ });
      }, 6000);
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', los); else los();
})();
