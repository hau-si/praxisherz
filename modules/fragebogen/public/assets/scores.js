/*
 * Modul Fragebogen – Scores: Mappe des Patienten (Patient, gemeinsame Angaben, Suche, Ausfüllen, Verlauf), Editor mit „Ausprobieren“
 * und Import. Gerechnet wird nur auf dem Server (POST …/scores/api); hier wird gezeichnet. Alle Texte als textContent.
 */
(function () {
  'use strict';
  var meta = document.querySelector('meta[name="praxisherz-csrf"]');
  var csrf = meta ? meta.getAttribute('content') : '';
  var basis = (location.pathname.match(/^\/[a-z0-9-]+/) || ['/fragebogen'])[0];

  function el(tag, klasse, text) {
    var e = document.createElement(tag);
    if (klasse) e.className = klasse;
    if (text !== undefined && text !== null) e.textContent = text;
    return e;
  }
  function leeren(e) { while (e.firstChild) e.removeChild(e.firstChild); return e; }
  function symbol(name) { return window.Praxisherz && window.Praxisherz.symbol ? window.Praxisherz.symbol(name) : document.createTextNode(''); }
  function knopf(text, klasse, sym) {
    var b = el('button', klasse + (sym ? ' mit-icon' : ''));
    b.type = 'button';
    if (sym) b.appendChild(symbol(sym));
    b.appendChild(document.createTextNode(text));
    return b;
  }
  function ib(sym, titel, klasse) {
    var b = el('button', 'ib' + (klasse ? ' ' + klasse : ''));
    b.type = 'button'; b.title = titel; b.setAttribute('aria-label', titel);
    b.appendChild(symbol(sym));
    return b;
  }
  function tag(text, art) { return el('span', 'tag' + (art ? ' ' + art : ''), text); }
  function datumDe(iso) { return /^\d{4}-\d{2}-\d{2}$/.test(iso || '') ? iso.slice(8, 10) + '.' + iso.slice(5, 7) + '.' + iso.slice(0, 4) : ''; }
  function tagDe(sek) { var d = new Date(sek * 1000); return ('0' + d.getDate()).slice(-2) + '.' + ('0' + (d.getMonth() + 1)).slice(-2) + '.' + d.getFullYear(); }
  function isoTag(sek) { var d = new Date(sek * 1000); return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
  function zahlDe(z) { return String(Math.round(z * 1000) / 1000).replace('.', ','); }
  function norm(s) { return String(s || '').toLowerCase().replace(/\s+/g, ' ').trim(); }

  function api(aktion, daten) {
    var k = Object.assign({aktion: aktion}, daten || {});
    return fetch(basis + '/scores/api', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf}, body: JSON.stringify(k)})
      .catch(function () { throw new Error('Keine Verbindung zum Server.'); })
      .then(function (r) { return r.json().catch(function () { return {error: 'Der Server hat nicht geantwortet (HTTP ' + r.status + ').'}; }).then(function (j) { if (!r.ok || j.error) throw new Error(j.error || 'Fehler ' + r.status); return j; }); });
  }
  function meldung(text, ok, bei) {
    if (window.Praxisherz && window.Praxisherz.meldung) { window.Praxisherz.meldung(text, ok, bei); return; }
    var p = el('p', ok ? 'notice' : 'error', text);
    p.setAttribute('role', ok ? 'status' : 'alert');
    var kopf = document.querySelector('.seitenkopf');
    if (kopf) kopf.after(p);
  }
  function kopieren(text, bei) {
    var fertig = function () { meldung('Text kopiert. In T2med mit Strg+V einfügen.', true, bei); };
    if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(text).then(fertig, function () { meldung('Kopieren nicht möglich. Bitte den Text markieren und Strg+C drücken.', false, bei); }); return; }
    var t = el('textarea'); t.value = text; document.body.appendChild(t); t.select();
    try { document.execCommand('copy'); fertig(); } catch (e) { meldung('Kopieren nicht möglich.', false, bei); }
    t.remove();
  }

  // ---- Felder eines Scores zeichnen (Mappe und „Ausprobieren“ im Editor) ----------------------------------------------------
  /** antworten: Kennung → Wert; geaendert(): nach jeder Eingabe; herkunft: Kennung → Hinweistext (z. B. „aus der Mappe · 03.12.“). */
  function felderZeichnen(ziel, felder, antworten, geaendert, herkunft) {
    felder.forEach(function (f, nr) {
      var zeile = el('div', 'sc-feld');
      var text = el('div', 'sc-feld-text');
      var frage = el('span', 'sc-frage', f.frage);
      frage.id = 'sc-f-' + nr;
      text.appendChild(frage);
      if (f.hilfe) text.appendChild(el('small', '', f.hilfe));
      if (herkunft && herkunft[f.id]) text.appendChild(el('small', 'sc-herkunft', herkunft[f.id]));
      zeile.appendChild(text);
      var eingabe = el('div', 'sc-eingabe');
      if (f.typ === 'zahl') {
        var i = el('input');
        i.type = 'text'; i.inputMode = 'decimal'; i.autocomplete = 'off'; i.maxLength = 12;
        i.setAttribute('aria-labelledby', frage.id);
        i.value = antworten[f.id] === undefined || antworten[f.id] === null ? '' : zahlDe(antworten[f.id]);
        i.addEventListener('input', function () {
          var w = i.value.trim().replace(',', '.');
          antworten[f.id] = /^-?\d+(\.\d+)?$/.test(w) ? parseFloat(w) : null;
          i.classList.toggle('falsch', i.value.trim() !== '' && antworten[f.id] === null);
          geaendert();
        });
        eingabe.appendChild(i);
        if (f.einheit) eingabe.appendChild(el('span', 'sc-einheit', f.einheit));
      } else if (f.typ === 'janein') {
        var gruppe = el('div', 'sc-janein');
        gruppe.setAttribute('role', 'radiogroup'); gruppe.setAttribute('aria-labelledby', frage.id);
        [['ja', 'Ja'], ['nein', 'Nein']].forEach(function (o) {
          var b = el('button', antworten[f.id] === o[0] ? 'an' : '', o[1]);
          b.type = 'button'; b.setAttribute('role', 'radio'); b.setAttribute('aria-checked', antworten[f.id] === o[0] ? 'true' : 'false');
          b.addEventListener('click', function () {
            antworten[f.id] = antworten[f.id] === o[0] ? null : o[0];
            Array.prototype.forEach.call(gruppe.children, function (x) { var an = x === b && antworten[f.id] !== null; x.classList.toggle('an', an); x.setAttribute('aria-checked', an ? 'true' : 'false'); });
            geaendert();
          });
          gruppe.appendChild(b);
        });
        eingabe.appendChild(gruppe);
      } else {
        zeile.classList.add('hoch');
        var liste = el('div', 'sc-optionen');
        liste.setAttribute('role', 'group'); liste.setAttribute('aria-labelledby', frage.id);
        var mehr = f.typ === 'mehrfach';
        if (mehr && !Array.isArray(antworten[f.id])) antworten[f.id] = f.freiwillig ? [] : null;
        (f.optionen || []).forEach(function (o, n) {
          var l = el('label', 'sc-option');
          var c = el('input');
          c.type = mehr ? 'checkbox' : 'radio'; c.name = 'sc-o-' + nr;
          c.checked = mehr ? Array.isArray(antworten[f.id]) && antworten[f.id].indexOf(n) >= 0 : antworten[f.id] === n;
          c.addEventListener('change', function () {
            if (mehr) {
              var a = Array.isArray(antworten[f.id]) ? antworten[f.id].filter(function (x) { return x !== n; }) : [];
              if (c.checked) a.push(n);
              antworten[f.id] = a;
            } else {
              antworten[f.id] = n;
            }
            geaendert();
          });
          l.appendChild(c);
          l.appendChild(el('span', '', o.text));
          if (o.punkte) l.appendChild(el('small', '', (o.punkte > 0 ? '+' : '') + zahlDe(o.punkte)));
          liste.appendChild(l);
        });
        if (mehr) {
          // Mehrfachauswahl: „nichts davon“ ist eine Antwort (leere Liste), ungeklickt heißt „noch offen“.
          var nichts = el('label', 'sc-option');
          var cn = el('input'); cn.type = 'checkbox';
          cn.checked = Array.isArray(antworten[f.id]) && antworten[f.id].length === 0 && !f.freiwillig;
          cn.addEventListener('change', function () {
            if (cn.checked) { antworten[f.id] = []; liste.querySelectorAll('input').forEach(function (x) { if (x !== cn) x.checked = false; }); } else antworten[f.id] = null;
            geaendert();
          });
          liste.addEventListener('change', function (e) { if (e.target !== cn && e.target.checked) cn.checked = false; });
          nichts.appendChild(cn); nichts.appendChild(el('span', '', 'nichts davon'));
          liste.appendChild(nichts);
        }
        eingabe.appendChild(liste);
      }
      zeile.appendChild(eingabe);
      ziel.appendChild(zeile);
    });
  }

  /** Ergebnisfeld: große Zahl mit Stufe je Ergebnis, sonst was noch fehlt. */
  function ergebnisZeichnen(ziel, r, felder) {
    leeren(ziel);
    if (!r) return;
    r.ergebnisse.forEach(function (e, n) {
      if (e.wert === null && !e.fehler) return;
      var z = el('div', 'sc-ergebnis' + (n === 0 ? ' haupt' : '') + (e.art ? ' ' + e.art : ''));
      if (e.fehler) { z.appendChild(el('span', 'sc-ergebnis-titel', e.titel)); z.appendChild(el('span', 'error', e.fehler)); ziel.appendChild(z); return; }
      z.appendChild(el('b', '', e.text));
      var t = el('div');
      t.appendChild(el('span', 'sc-ergebnis-titel', e.titel));
      if (e.stufe) t.appendChild(tag(e.stufe, e.art));
      z.appendChild(t);
      ziel.appendChild(z);
    });
    var offen = [];
    if (r.fehlt.indexOf('alter') >= 0) offen.push('das Geburtsdatum des Patienten');
    if (r.fehlt.indexOf('geschlecht') >= 0) offen.push('das Geschlecht des Patienten (weiblich oder männlich)');
    if (r.offen.length) {
      var namen = felder.filter(function (f) { return r.offen.indexOf(f.id) >= 0; }).map(function (f) { return f.frage; });
      offen.push(r.offen.length === 1 ? '„' + namen[0] + '“' : r.offen.length + ' Angaben');
    }
    if (offen.length) ziel.appendChild(el('p', 'muted sc-offen', 'Noch offen: ' + offen.join(', ') + '.'));
  }

  // ---- Mappe ------------------------------------------------------------------------------------------------------------------
  function mappe() {
    var quelle = document.getElementById('sc-daten');
    if (!quelle) return;
    var D = JSON.parse(quelle.textContent);
    var favoriten = D.favoriten.slice();
    var stand = null;                 // Antwort des Servers: patient, angaben, verlauf, heute
    var offen = null;                 // geöffneter Score
    var antworten = {};
    var kommentar = '';
    var ergebnis = null;
    var filter = {text: '', kat: favoriten.length ? '#fav' : ''};
    var lauf = 0, rechenLauf = 0;
    var geriAn = D.geri_offen;        // Geri-Assessment offen (geri.js), fester Eintrag über der Liste
    var kopfTitel = document.querySelector('.seitenkopf h1'), alleScores = el('button', 'link sc-alle', '‹ Alle Scores');
    alleScores.type = 'button'; alleScores.addEventListener('click', function () { geriAn = false; geriZeichnen(); listeZeichnen(); });
    // hinter das „?“ der Basis: Es steht nur direkt nach dem Titel in dessen Zeile
    if (kopfTitel) { var hilfeKnopf = kopfTitel.nextElementSibling; (hilfeKnopf && hilfeKnopf.matches('.seiten-hilfe') ? hilfeKnopf : kopfTitel).after(alleScores); }
    var geri = window.PraxisherzGeri(document.getElementById('sc-geri'), {D: D.geri, el: el, knopf: knopf, ib: ib, tag: tag, tagDe: tagDe, api: api, patientRef: patientRef, stand: function () { return stand; },
      uebernehmen: uebernehmen, laden: laden, meldung: meldung, rueck: D.rueck, basis: basis, csrf: csrf, zu: function () { geriAn = false; geriZeichnen(); listeZeichnen(); }, auf: geriOeffnen});

    function t2med() {
      try { var p = JSON.parse(sessionStorage.getItem('fb-patient') || 'null'); return p && (p.bis + (D.nachlauf || 0)) * 1000 > Date.now() ? p : null; } catch (e) { return null; }
    }
    function hand() { try { return JSON.parse(sessionStorage.getItem('sc-patient') || 'null') || {}; } catch (e) { return {}; } }
    function handSetzen(p) { try { sessionStorage.setItem('sc-patient', JSON.stringify(p)); } catch (e) { /* egal */ } }
    /** Von Hand gewähltes Geschlecht zum Patienten aus T2med (steht dort keins): gilt nur für ihn, nie für den nächsten. */
    function gewaehlt(t) { var h = hand(); return (t ? h.fuer === t.kontext : !h.fuer) ? h.geschlecht || '' : ''; }
    function patientRef() {
      var t = t2med(), h = hand();
      return t ? {kontext: t.kontext, geschlecht: gewaehlt(t)}
        : {name: h.name || '', geburtsdatum: h.geburtsdatum || '', geschlecht: gewaehlt(null), nummer: h.quelle === 'telefonbuch' ? h.nummer || '' : '', quelle: h.quelle || ''};
    }

    function laden() {
      var meins = ++lauf;
      return api('laden', {patient: patientRef()}).then(function (j) {
        if (meins !== lauf) return;
        stand = j;
        alles();
      }).catch(function (e) {
        if (t2med() && /T2med/.test(e.message)) { try { sessionStorage.removeItem('fb-patient'); } catch (x) { /* egal */ } return laden(); }
        meldung(e.message, false);
      });
    }
    function uebernehmen(j) { stand = j; alles(); }

    // -- Patient
    // Ohne Patienten aus T2med: dieselbe Auswahl wie in allen Modulen (Basis: Telefonbuch oder von Hand, Patient gilt für den ganzen Tab).
    var wahlBox = null, anhang = false;        // anhang: Zeile „Für Formeln rechnen als“ unten am Patientenkopf nötig
    /** Im Vollbild des Geri-Assessments ist der Patientenkopf knapp (Klasse der Basis) und ohne Anhang. */
    function kopfForm() {
      document.querySelectorAll('#sc-pkarte .patient-karte').forEach(function (k) { k.classList.toggle('knapp', geriAn); });
      document.getElementById('sc-patient').hidden = geriAn || !anhang;
    }
    function wahlAnlegen(oben) {
      if (wahlBox) { if (wahlBox.parentNode !== oben) { leeren(oben); oben.appendChild(wahlBox); } return; }
      leeren(oben);
      wahlBox = el('div', 'sc-wahl');
      oben.appendChild(wahlBox);
      if (!window.Praxisherz.patientWahl) return;
      window.Praxisherz.patientWahl(wahlBox, {modul: 'fragebogen', csrf: csrf, ablage: D.ohneAkte ? 'Scores werden mit Patientennummer und Geburtsdatum auch ohne Aufruf aus der Akte abgelegt.' : '',
        waehlen: function (w) {
          kopfForm();
          var h = hand();
          var neu = {name: w.name || '', geburtsdatum: w.geburtsdatum || '', nummer: w.nummer || '', quelle: w.quelle || ''};
          var g = {male: 'm', female: 'w'}[w.geschlecht] || '';
          if (neu.name === (h.name || '') && neu.geburtsdatum === (h.geburtsdatum || '') && neu.nummer === (h.nummer || '') && neu.quelle === (h.quelle || '')) { if (g && !h.geschlecht) { h.geschlecht = g; handSetzen(h); laden(); } return; }
          // Geschlecht aus dem Verzeichnis; sonst bleibt nur, was vor der ersten Wahl eingestellt war – nie das des vorigen Patienten
          neu.geschlecht = g || (h.name || h.fuer ? '' : h.geschlecht || '');
          handSetzen(neu); schliessen(); laden();
        },
        geschlecht: function (w) {
          var h = hand(), g = {male: 'm', female: 'w'}[w.geschlecht] || '';
          if (g && !h.geschlecht && h.name === w.name) { h.geschlecht = g; handSetzen(h); laden().then(rechnen); }
        },
        entfernen: function () { handSetzen({}); schliessen(); laden(); }});
      // Kein Patient im Tab gewählt, aber noch ein Name aus früherer Eingabe: vergessen, damit Karte und Mappe zusammenpassen
      var ph = window.Praxisherz.patient && window.Praxisherz.patient.lesen();
      if (!(ph && ph.quelle) && (hand().name || hand().geburtsdatum)) { handSetzen({}); schliessen(); laden(); }
    }
    function patientZeichnen() {
      var karte = leeren(document.getElementById('sc-patient'));
      var oben = document.getElementById('sc-pkarte');
      var p = stand.patient, t = t2med();
      anhang = true;
      if (t) {
        // Patient aus T2med: Patientenkarte der Basis oben über der ganzen Seite (rot mit Herz „T2med“)
        leeren(oben);
        var g = {w: 'weiblich', m: 'männlich'}[t.geschlecht] || '';
        var weg = window.Praxisherz.patientWeg('Patient entfernen');
        weg.addEventListener('click', function () { try { sessionStorage.removeItem('fb-patient'); } catch (e) { /* egal */ } if (window.Praxisherz.patient) window.Praxisherz.patient.vergessen(); handSetzen({}); wahlBox = null; schliessen(); laden(); });
        oben.appendChild(window.Praxisherz.patientKarte({name: p.name, nachname: t.vorname ? t.nachname : '', vorname: t.nachname ? t.vorname : '', t2med: true, nummer: t.nummer || '', modul: 'fragebogen', csrf: csrf, geburtsdatum: p.geburtsdatum || '', knoepfe: [weg],
          info: [p.geburtsdatum ? 'geb. ' + datumDe(p.geburtsdatum) : '', p.alter !== null ? p.alter + ' Jahre' : 'Alter unbekannt', g || (t.geschlecht === 'd' ? 'divers' : 'Geschlecht unbekannt')].filter(Boolean).join(' · ')}));
        wahlBox = null;
        if (g) anhang = false; else karte.appendChild(geschlechtWahl('Für Formeln rechnen als'));
        kopfForm();
        return;
      }
      wahlAnlegen(oben);
      karte.appendChild(geschlechtWahl('Für Formeln rechnen als'));
      karte.appendChild(el('p', 'muted klein', p.merkbar ? (p.alter !== null ? p.alter + ' Jahre. ' : '') + 'Angaben und Verlauf werden für diesen Patienten gemerkt.'
        : 'Ohne Patienten können Sie rechnen und den Text kopieren; gemerkt wird dann nichts.'));
      kopfForm();
    }
    function geschlechtWahl(text) {
      var l = el('label', '', text);
      var s = el('select');
      [['', 'bitte wählen'], ['w', 'weiblich'], ['m', 'männlich']].forEach(function (o) { var x = el('option', '', o[1]); x.value = o[0]; x.selected = (stand.patient.geschlecht || '') === o[0]; s.appendChild(x); });
      s.addEventListener('change', function () { var h = hand(), t = t2med(); if (t) h = {fuer: t.kontext}; else if (h.fuer) h = {}; h.geschlecht = s.value; handSetzen(h); laden().then(rechnen); });
      l.appendChild(s);
      return l;
    }

    // -- Gemeinsame Angaben
    function angabenZeichnen() {
      var karte = document.getElementById('sc-angaben');
      var liste = leeren(document.getElementById('sc-angaben-liste'));
      var gebraucht = {};
      D.scores.forEach(function (s) { s.felder.forEach(function (f) { if (f.angabe) gebraucht[f.angabe] = true; }); });
      Object.keys(stand.angaben).forEach(function (n) { gebraucht[n] = true; });
      var namen = Object.keys(D.angaben).filter(function (n) { return gebraucht[n]; });
      karte.hidden = !stand.patient.merkbar || !namen.length;
      namen.forEach(function (n) {
        var a = D.angaben[n], w = stand.angaben[n];
        var zeile = el('div', 'sc-angabe' + (w && w.alt ? ' alt' : ''));
        zeile.appendChild(el('span', 'sc-angabe-name', a.text));
        var wert = el('span', 'sc-angabe-wert');
        if (w) {
          wert.appendChild(el('b', '', a.typ === 'janein' ? (w.w ? 'ja' : 'nein') : zahlDe(w.w) + (a.einheit ? ' ' + a.einheit : '')));
          wert.appendChild(el('small', '', tagDe(w.z) + (w.q === 'fragebogen' ? ' · vom Patienten' : '') + (w.alt ? ' · alt' : '')));
        } else {
          wert.appendChild(el('small', '', 'fehlt'));
        }
        zeile.appendChild(wert);
        var stift = ib('bearbeiten', a.text + ' ändern');
        stift.addEventListener('click', function () { angabeAendern(zeile, n, a, w); });
        zeile.appendChild(stift);
        liste.appendChild(zeile);
      });
    }
    function angabeAendern(zeile, n, a, w) {
      leeren(zeile);
      zeile.classList.add('offen');
      zeile.appendChild(el('span', 'sc-angabe-name', a.text));
      var senden = function (wert) {
        api('angabe', {patient: patientRef(), name: n, wert: wert}).then(function (j) { uebernehmen(j); if (offen) scoreOeffnen(offen, true); }).catch(function (e) { meldung(e.message, false, zeile); });
      };
      if (a.typ === 'janein') {
        [['ja', 'Ja'], ['nein', 'Nein']].forEach(function (o) { var b = knopf(o[1], 'secondary'); b.addEventListener('click', function () { senden(o[0]); }); zeile.appendChild(b); });
      } else {
        var i = el('input'); i.type = 'text'; i.inputMode = 'decimal'; i.maxLength = 9; i.value = w ? zahlDe(w.w) : '';
        i.setAttribute('aria-label', a.text + (a.einheit ? ' in ' + a.einheit : ''));
        var ok = ib('haken', 'Merken', 'haupt');
        ok.addEventListener('click', function () { senden(i.value.trim()); });
        i.addEventListener('keydown', function (e) { if (e.key === 'Enter') senden(i.value.trim()); if (e.key === 'Escape') angabenZeichnen(); });
        zeile.appendChild(i);
        if (a.einheit) zeile.appendChild(el('span', 'sc-einheit', a.einheit));
        zeile.appendChild(ok);
        i.focus();
      }
      if (w) { var weg = ib('loeschen', 'Angabe vergessen', 'rot'); weg.addEventListener('click', function () { senden(null); }); zeile.appendChild(weg); }
      var ab = ib('schliessen', 'Abbrechen'); ab.addEventListener('click', angabenZeichnen); zeile.appendChild(ab);
    }

    // -- Heute in der Mappe
    function heuteZeichnen() {
      var karte = document.getElementById('sc-mappe');
      var liste = leeren(document.getElementById('sc-mappe-liste'));
      var heute = stand.verlauf.filter(function (z) { return isoTag(z.zeit) === stand.heute || (z.akte && !z.abgelegt); });       // Liegengebliebenes auch von früher
      karte.hidden = !heute.length;
      if (!heute.length) return;
      heute.slice().reverse().forEach(function (z) {
        var zeile = el('div', 'sc-heute');
        zeile.appendChild(el('span', '', z.titel + (isoTag(z.zeit) === stand.heute ? '' : ' vom ' + tagDe(z.zeit))));
        zeile.appendChild(tag(z.wert + (z.stufe ? ' · ' + z.stufe : ''), z.art));
        if (z.abgelegt) zeile.appendChild(tag('in T2med', 'ok'));
        else if (z.id === geri.wartet()) zeile.appendChild(tag('kommt gleich in die Akte'));
        else if (z.akte) zeile.appendChild(tag('noch nicht in der Akte', 'warn'));
        liste.appendChild(zeile);
      });
      var neu = heute.filter(function (z) { return !z.abgelegt && z.id !== geri.wartet(); });
      var text = heute.slice().reverse().map(function (z) { return z.text; }).join('\n');
      var leiste = el('div', 'fb-aktionen');
      if (stand.patient.ablegbar && neu.length) {
        // Antwort von T2med beim letzten Mal ungeklärt: erst nachsehen, sonst steht es doppelt in der Akte
        var offen = neu.filter(function (z) { return z.unklar; }), unklar = offen.length > 0;
        var ab = unklar ? knopf('Nein, erneut schreiben', 'secondary', 'hoch') : knopf('In T2med ablegen (' + neu.length + ')', 'primary', 'hoch');
        if (unklar) {
          liste.appendChild(el('p', '', 'Steht der Eintrag in T2med? Ob T2med gespeichert hat, ist nicht sicher. Bitte in der Akte nachsehen, sonst steht es dort doppelt.'));
          var da = knopf('Ja', 'secondary', 'haken');
          da.addEventListener('click', function () {
            da.disabled = true;
            api('ablegen', {patient: patientRef(), ids: offen.map(function (z) { return z.id; }), steht: true}).then(uebernehmen).catch(function (e) { da.disabled = false; meldung(e.message, false, leiste); });
          });
          leiste.appendChild(da);
        }
        ab.addEventListener('click', function () {
          ab.disabled = true;
          api('ablegen', {patient: patientRef(), ids: neu.map(function (z) { return z.id; }), nachgesehen: unklar}).then(function (j) {
            uebernehmen(j);
            meldung((j.abgelegt === 1 ? 'Als Akteneintrag in T2med abgelegt.' : j.abgelegt + ' Scores als ein Akteneintrag in T2med abgelegt.') + (j.weg ? ' ' + j.weg : ''), true, document.getElementById('sc-mappe'));
          }).catch(function (e) { ab.disabled = false; meldung(e.message, false, leiste); });
        });
        leiste.appendChild(ab);
      }
      var kop = knopf('Text kopieren', 'secondary', 'kopieren');
      kop.addEventListener('click', function () { kopieren(text, leiste); });
      leiste.appendChild(kop);
      liste.appendChild(leiste);
      if (!stand.patient.t2med && !stand.patient.ablegbar) liste.appendChild(el('p', 'muted klein', 'Zum Ablegen in T2med den Patienten dort mit „Scores“ oder „Fragebogen“ öffnen – oder den Text kopieren.'));
    }

    // -- Noch nicht in der Akte: gespeichert, aber die Ablage kam nicht zustande (Browser geschlossen, T2med nicht erreichbar) – über alle Patienten
    function liegenZeichnen() {
      var ziel = leeren(document.getElementById('sc-liegen'));
      ziel.hidden = !stand.liegen.length;
      if (!stand.liegen.length) return;
      ziel.appendChild(el('h3', '', 'Noch nicht in der Akte'));
      var liste = el('div', 'vg-liste'); ziel.appendChild(liste);
      stand.liegen.forEach(function (z) {
        var zeile = el('div', 'vg-zeile gelb'), b = el('button', 'vg-zeile-kopf'), t = el('span');
        b.type = 'button';
        t.appendChild(el('strong', '', z.nachname + (z.vorname ? ', ' + z.vorname : '')));
        t.appendChild(el('small', '', D.geri.titel + ' vom ' + tagDe(z.zeit) + (z.nummer ? '' : ' · bitte in T2med öffnen')));
        b.appendChild(t); b.disabled = !z.nummer;
        // Patient gilt ab jetzt im Tab (auch für die anderen Module); in seiner Mappe steht „In T2med ablegen“
        b.addEventListener('click', function () {
          window.Praxisherz.patient.oeffnen({quelle: 'telefonbuch', vorname: z.vorname, nachname: z.nachname, geburtsdatum: z.geburtsdatum, nummer: z.nummer});
          history.replaceState(null, '', basis + '/scores');
          location.reload();
        });
        zeile.appendChild(b);
        var weg = ib('schliessen', 'Nicht in die Akte');
        weg.setAttribute('data-frage', 'Nicht in die Akte?');
        weg.addEventListener('click', function () { api('geri-ohne-akte', {patient: patientRef(), id: z.id}).then(uebernehmen).catch(function (e) { meldung(e.message, false, ziel); }); });
        var akt = el('span', 'vg-aktionen'); akt.appendChild(weg); zeile.appendChild(akt);
        liste.appendChild(zeile);
      });
    }

    // -- Geri-Assessment
    function geriOeffnen(eingaben) { schliessen(); geriAn = true; geriZeichnen(eingaben); listeZeichnen(); document.getElementById('sc-geri').scrollIntoView({block: 'nearest'}); }
    function geriZeichnen(eingaben) {
      var letzter = stand.verlauf.filter(function (z) { return z.score === 0; })[0];
      var ziel = leeren(document.getElementById('sc-geri-zeile'));
      var zeile = el('div', 'vg-zeile ' + (letzter ? 'blau' : 'grau') + (geriAn ? ' aktiv' : '')), b = el('button', 'vg-zeile-kopf'), t = el('span');
      b.type = 'button';
      if (geriAn) b.setAttribute('aria-current', 'true');
      t.appendChild(el('strong', '', D.geri.titel));
      t.appendChild(el('small', '', 'Alltag, Mobilität, Uhrentest in einem'));
      if (letzter) { var m = el('span', 'vg-marken'); m.appendChild(tag('zuletzt ' + tagDe(letzter.zeit))); t.appendChild(m); }
      b.appendChild(t); b.addEventListener('click', function () { geriOeffnen(); }); zeile.appendChild(b); ziel.appendChild(zeile);
      document.querySelector('.sc-zw').classList.toggle('geri-auf', geriAn);
      kopfForm();
      if (kopfTitel) kopfTitel.textContent = geriAn ? D.geri.titel : 'Scores';
      if (geriAn) { geri.zeigen(eingaben); history.replaceState(null, '', location.pathname + '?geri=1'); }
      else { geri.schliessen(); if (/[?&]geri=1/.test(location.search)) history.replaceState(null, '', location.pathname); }
    }

    // -- Suche, Kategorien, Liste
    function kategorien() {
      var o = [];
      D.scores.forEach(function (s) { s.kategorien.forEach(function (k) { if (o.map(norm).indexOf(norm(k)) < 0) o.push(k); }); });
      return o.sort(function (a, b) { return a.localeCompare(b, 'de'); });
    }
    function chipsZeichnen() {
      var ziel = document.getElementById('sc-chips'), oben = ziel ? ziel.scrollTop : 0;
      if (!ziel) return;              // kein Score eingeschaltet
      leeren(ziel);
      var chip = function (text, wert, sym) {
        var b = el('button', 'vg-chip' + (filter.kat === wert ? ' on' : '') + (sym ? ' sc-chip-sym' : ''));
        if (sym) b.appendChild(symbol(sym));
        b.appendChild(document.createTextNode(text));
        b.type = 'button'; b.setAttribute('aria-pressed', filter.kat === wert ? 'true' : 'false');
        b.addEventListener('click', function () { filter.kat = wert; chipsZeichnen(); listeZeichnen(); });
        ziel.appendChild(b);
      };
      chip('Alle', '');
      if (favoriten.length) chip('Favoriten', '#fav', 'stern-voll');
      kategorien().forEach(function (k) { chip(k, k); });
      ziel.scrollTop = oben;
    }
    function passt(s) {
      if (filter.text) return norm([s.titel, s.kurz, s.kategorien.join(' '), s.hinweis].join(' ')).indexOf(filter.text) >= 0;   // die Suche geht über alle Scores
      if (filter.kat === '#fav') return favoriten.indexOf(s.id) >= 0;
      return !filter.kat || s.kategorien.map(norm).indexOf(norm(filter.kat)) >= 0;
    }
    var listeWie = '', listeOffen = 0;
    function listeZeichnen() {
      var ziel = document.getElementById('sc-liste'), oben = ziel ? ziel.scrollTop : 0;
      if (!ziel) return;
      leeren(ziel);
      var treffer = D.scores.filter(passt);
      treffer.forEach(function (s) {
        var hier = !!offen && offen.id === s.id;
        var letzter = stand ? stand.verlauf.filter(function (z) { return z.score === s.id; })[0] : null;
        // Streifen = Stufe des letzten Ergebnisses dieses Patienten
        var zeile = el('div', 'vg-zeile ' + (letzter ? {ok: 'gruen', warn: 'gelb', err: 'rot'}[letzter.art] || 'blau' : 'grau') + (hier ? ' aktiv' : ''));
        var b = el('button', 'vg-zeile-kopf');
        b.type = 'button';
        if (hier) b.setAttribute('aria-current', 'true');
        var t = el('span');
        t.appendChild(el('strong', '', s.titel));
        if (s.kurz) t.appendChild(el('small', '', s.kurz));
        if (s.kategorien.length) t.appendChild(el('small', '', s.kategorien.join(' · ')));
        if (letzter) { var m = el('span', 'vg-marken'); m.appendChild(tag('zuletzt ' + letzter.wert + ' · ' + tagDe(letzter.zeit), letzter.art)); t.appendChild(m); }
        b.appendChild(t);
        b.addEventListener('click', function () { scoreOeffnen(s); });
        zeile.appendChild(b);
        var an = favoriten.indexOf(s.id) >= 0;
        var stern = ib(an ? 'stern-voll' : 'stern', an ? 'Aus den Favoriten nehmen' : 'Zu meinen Favoriten', an ? 'an' : '');
        stern.setAttribute('aria-pressed', an ? 'true' : 'false');
        stern.addEventListener('click', function () {
          api('favorit', {patient: {}, score: s.id, an: !an}).then(function (j) {
            favoriten = j.favoriten;
            if (!favoriten.length && filter.kat === '#fav') filter.kat = '';
            chipsZeichnen(); listeZeichnen();
          }).catch(function (e) { meldung(e.message, false, zeile); });
        });
        zeile.appendChild(stern);
        ziel.appendChild(zeile);
      });
      if (!treffer.length) ziel.appendChild(el('p', 'vg-leer', filter.text ? 'Kein Score passt zu „' + filter.text + '“.' : 'Kein Score in dieser Auswahl.'));
      // Die Liste wird nach jedem Klick neu gezeichnet und bleibt, wo sie war. Neue Suche oder Blase: von oben; ein gerade geöffneter Score steht im Bild.
      var wie = filter.text + '|' + filter.kat, hin = ziel.querySelector('.vg-zeile.aktiv');
      ziel.scrollTop = wie === listeWie ? oben : 0;
      if (hin && offen.id !== listeOffen && ziel.scrollHeight > ziel.clientHeight) {
        var lr = ziel.getBoundingClientRect(), zr = hin.getBoundingClientRect();
        if (zr.top < lr.top) ziel.scrollTop -= lr.top - zr.top;
        else if (zr.bottom > lr.bottom) ziel.scrollTop += zr.bottom - lr.bottom;
      }
      listeWie = wie; listeOffen = offen ? offen.id : 0;
    }

    // -- Score ausfüllen
    function schliessen() {
      offen = null; antworten = {}; kommentar = ''; ergebnis = null;
      var karte = document.getElementById('sc-score');
      if (karte) { karte.hidden = true; leeren(karte); }
      history.replaceState(null, '', location.pathname);
    }
    /** Vorbelegen aus den gemerkten Angaben (nur nicht zu alte); bleibt = Eingaben des offenen Scores behalten. */
    function scoreOeffnen(s, bleibt) {
      var herkunft = {};
      if (!bleibt || !offen || offen.id !== s.id) { antworten = {}; kommentar = ''; }
      offen = s;
      if (geriAn) { geriAn = false; geriZeichnen(); }
      s.felder.forEach(function (f) {
        var w = f.angabe && stand ? stand.angaben[f.angabe] : null;
        if (!w || w.alt) { if (w && w.alt) herkunft[f.id] = 'zuletzt ' + (f.typ === 'janein' ? (w.w ? 'ja' : 'nein') : zahlDe(w.w)) + ' am ' + tagDe(w.z) + ' – bitte neu eingeben'; return; }
        if (antworten[f.id] === undefined || antworten[f.id] === null) antworten[f.id] = f.typ === 'janein' ? (w.w ? 'ja' : 'nein') : w.w;
        herkunft[f.id] = 'aus der Mappe · ' + tagDe(w.z) + (w.q === 'fragebogen' ? ' · vom Patienten angegeben' : '');
      });
      var karte = leeren(document.getElementById('sc-score'));
      karte.hidden = false;
      var kopf = el('div', 'fb-detail-kopf');
      var titel = el('div');
      titel.appendChild(el('h2', '', s.titel));
      if (s.kurz) titel.appendChild(el('p', 'muted', s.kurz));
      kopf.appendChild(titel);
      var zu = ib('schliessen', 'Score schließen');
      zu.addEventListener('click', function () { schliessen(); listeZeichnen(); });
      kopf.appendChild(zu);
      karte.appendChild(kopf);
      if (s.hinweis || s.quelle || s.verfasser) {
        var d = el('details', 'how');
        d.appendChild(el('summary', '', 'Hinweise und Quelle'));
        s.hinweis.split(/\n+/).filter(Boolean).forEach(function (z) { d.appendChild(el('p', '', z)); });
        if (s.quelle) d.appendChild(el('p', 'muted klein', 'Quelle: ' + s.quelle));
        if (s.verfasser) d.appendChild(el('p', 'muted klein', 'Als Score angelegt von: ' + s.verfasser + ' (ohne Gewähr)'));
        karte.appendChild(d);
      }
      var p = stand.patient;
      if (s.braucht.indexOf('alter') >= 0) karte.appendChild(festZeile('Alter', p.alter !== null ? p.alter + ' Jahre' : null, p.t2med));
      if (s.braucht.indexOf('geschlecht') >= 0) karte.appendChild(festZeile('Geschlecht', {w: 'weiblich', m: 'männlich'}[p.geschlecht] || null, p.t2med && !gewaehlt(t2med())));
      var felder = el('div', 'sc-felder');
      felderZeichnen(felder, s.felder, antworten, rechnen, herkunft);
      karte.appendChild(felder);
      var kz = el('label', 'sc-kommentar');
      kz.appendChild(el('span', 'sc-frage', 'Kommentar'));
      var kf = el('input'); kf.type = 'text'; kf.id = 'sc-kommentar'; kf.maxLength = 500; kf.value = kommentar; kf.placeholder = 'freiwillig – steht mit im Akteneintrag';
      kf.addEventListener('input', function () { kommentar = kf.value; rechnen(); });
      kz.appendChild(kf);
      karte.appendChild(kz);
      var erg = el('div', 'sc-ergebnisse');
      erg.id = 'sc-ergebnisse'; erg.setAttribute('aria-live', 'polite');
      karte.appendChild(erg);
      var leiste = el('div', 'fb-aktionen');
      leiste.id = 'sc-score-knoepfe';
      karte.appendChild(leiste);
      history.replaceState(null, '', location.pathname + '?id=' + s.id);
      listeZeichnen();
      rechnen();
      if (!bleibt) karte.scrollIntoView({block: 'nearest'});
    }
    function festZeile(name, wert, ausT2med) {
      var z = el('div', 'sc-feld fest');
      z.appendChild(el('span', 'sc-frage', name));
      z.appendChild(el('span', wert ? 'sc-auto' : 'sc-auto fehlt', wert ? wert + (ausT2med ? ' · aus T2med' : '') : 'fehlt – bitte oben beim Patienten angeben'));
      return z;
    }
    var warten = null;
    function rechnen() {
      if (!offen) return Promise.resolve();
      clearTimeout(warten);
      return new Promise(function (fertig) {
        warten = setTimeout(function () {
          var s = offen, meins = ++rechenLauf;
          api('rechnen', {patient: patientRef(), score: s.id, antworten: antworten, kommentar: kommentar}).then(function (j) {
            if (meins !== rechenLauf || offen !== s) return;
            ergebnis = j;
            ergebnisZeichnen(document.getElementById('sc-ergebnisse'), j, s.felder);
            knoepfeZeichnen();
          }).catch(function (e) {
            if (offen !== s) return;
            ergebnis = null;
            var z = leeren(document.getElementById('sc-ergebnisse'));
            var f = el('p', 'error', e.message); f.setAttribute('role', 'alert'); z.appendChild(f);
            knoepfeZeichnen();
          }).then(fertig);
        }, 180);
      });
    }
    function knoepfeZeichnen() {
      var leiste = leeren(document.getElementById('sc-score-knoepfe'));
      if (!ergebnis || !ergebnis.fertig) return;
      var s = offen;
      if (stand.patient.merkbar) {
        var merken = knopf('In die Mappe', 'primary', 'haken');
        merken.addEventListener('click', function () {
          merken.disabled = true;
          api('speichern', {patient: patientRef(), score: s.id, antworten: antworten, kommentar: kommentar}).then(function (j) {
            schliessen();
            uebernehmen(j);
            meldung('„' + s.titel + '“ liegt in der Mappe.' + (j.patient.t2med ? ' Mit „In T2med ablegen“ kommt es in die Akte.' : ''), true, document.getElementById('sc-mappe'));
          }).catch(function (e) { merken.disabled = false; meldung(e.message, false, leiste); });
        });
        leiste.appendChild(merken);
      }
      var kop = knopf('Text kopieren', 'secondary', 'kopieren');
      kop.addEventListener('click', function () { kopieren(ergebnis.ausgabe, leiste); });
      leiste.appendChild(kop);
      var vorschau = el('p', 'sc-ausgabe', ergebnis.ausgabe);
      vorschau.title = 'So steht es im Akteneintrag';
      leiste.appendChild(vorschau);
    }

    // -- Verlauf
    function verlaufZeichnen() {
      var karte = document.getElementById('sc-verlauf');
      var ziel = leeren(document.getElementById('sc-verlauf-liste'));
      karte.hidden = !stand.verlauf.length;
      if (!stand.verlauf.length) return;
      var t = el('table', 'sc-verlauf-tabelle');
      var kopf = el('tr');
      ['Datum', 'Score', 'Wert', 'Bewertung', ''].forEach(function (x) { kopf.appendChild(el('th', '', x)); });
      t.appendChild(kopf);
      stand.verlauf.forEach(function (z) {
        var tr = el('tr');
        tr.appendChild(el('td', '', tagDe(z.zeit)));
        var name = el('td');
        var auf = el('button', 'sc-link', z.titel);
        auf.type = 'button'; auf.setAttribute('aria-expanded', 'false');
        name.appendChild(auf);
        tr.appendChild(name);
        tr.appendChild(el('td', 'sc-wert', z.wert));
        var st = el('td');
        if (z.stufe) st.appendChild(tag(z.stufe, z.art));
        if (z.abgelegt) st.appendChild(tag('in T2med', 'ok'));
        tr.appendChild(st);
        var akt = el('td', 'sc-akt');
        var eigen = isoTag(z.zeit) === stand.heute && z.von === D.wer;
        if (D.loeschen || eigen) {
          var weg = ib('loeschen', 'Eintrag löschen (zweimal klicken)', 'rot');
          weg.addEventListener('click', function () {
            if (!weg.classList.contains('sicher')) { weg.classList.add('sicher'); weg.title = 'Wirklich löschen? Noch einmal klicken.'; weg.setAttribute('aria-label', weg.title); return; }
            api('loeschen', {patient: patientRef(), id: z.id}).then(uebernehmen).catch(function (e) { meldung(e.message, false, karte); });
          });
          akt.appendChild(weg);
        }
        tr.appendChild(akt);
        t.appendChild(tr);
        var mehr = el('tr', 'sc-verlauf-text');
        mehr.hidden = true;
        var td = el('td'); td.colSpan = 5;
        td.appendChild(el('p', 'sc-ausgabe', z.text));
        td.appendChild(el('small', 'muted', 'ausgefüllt von ' + (z.von || 'unbekannt')));
        var kop = knopf('Text kopieren', 'secondary', 'kopieren');
        kop.addEventListener('click', function () { kopieren(z.text, td); });
        td.appendChild(kop);
        mehr.appendChild(td);
        t.appendChild(mehr);
        auf.addEventListener('click', function () { mehr.hidden = !mehr.hidden; auf.setAttribute('aria-expanded', mehr.hidden ? 'false' : 'true'); });
      });
      ziel.appendChild(t);
    }

    function alles() {
      patientZeichnen();
      angabenZeichnen();
      heuteZeichnen();
      chipsZeichnen();
      listeZeichnen();
      verlaufZeichnen();
      geriZeichnen();
      liegenZeichnen();
    }

    var suche = document.getElementById('sc-suche');
    if (suche) suche.addEventListener('input', function () { filter.text = norm(suche.value); listeZeichnen(); });
    if (suche) suche.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      var treffer = D.scores.filter(passt);
      if (treffer.length === 1) scoreOeffnen(treffer[0]);
    });
    // Patient aus einem anderen Modul dieses Tabs übernommen (fragebogen.js): neu laden.
    document.addEventListener('ph-patient', function () { schliessen(); laden(); });
    laden().then(function () {
      var s = D.scores.filter(function (x) { return x.id === D.offen; })[0];
      if (s && stand) scoreOeffnen(s);
    });
  }

  // ---- Editor -----------------------------------------------------------------------------------------------------------------
  function editor() {
    var quelle = document.getElementById('sc-editor-daten');
    var ziel = document.getElementById('sc-editor-form');
    if (!quelle || !ziel) return;
    var E = JSON.parse(quelle.textContent);
    var S = E.daten;
    var kopf = {titel: E.titel, kurz: E.kurz, aktiv: E.aktiv};
    var probeAntworten = {};
    var probePatient = {geburtsdatum: '', geschlecht: ''};
    var eigeneKennung = {};           // Felder, deren Kennung von Hand geändert wurde (sonst folgt sie der Frage)
    S.felder.forEach(function (f) { eigeneKennung[f.id] = true; });

    var feld = function (text, eingabe, klasse) { var l = el('label', klasse || '', text); l.appendChild(eingabe); return l; };
    var input = function (wert, laenge) { var i = el('input'); i.type = 'text'; if (laenge) i.maxLength = laenge; i.value = wert === undefined || wert === null ? '' : String(wert); return i; };
    var zahlFeld = function (wert) { var i = input(wert === undefined || wert === null ? '' : zahlDe(wert), 12); i.inputMode = 'decimal'; return i; };
    var zahlLesen = function (t) { t = String(t).trim().replace(',', '.'); return /^-?\d+(\.\d+)?$/.test(t) ? parseFloat(t) : null; };
    var haken = function (text, an, setzen) {
      var l = el('label', 'fb-check'); var c = el('input'); c.type = 'checkbox'; c.checked = !!an;
      c.addEventListener('change', function () { setzen(c.checked); probe(); });
      l.appendChild(c); l.appendChild(document.createTextNode(' ' + text));
      return l;
    };
    function kennungAus(text, ohne) {
      var k = norm(text).replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss').replace(/[^a-z0-9]+/g, '_').replace(/^[^a-z]+/, '').replace(/_+$/, '').slice(0, 20) || 'feld';
      var vergeben = Object.keys(E.fest).concat(E.funktionen, ['und', 'oder', 'nicht', 'titel', 'datum', 'ergebnis', 'stufe', 'angaben', 'geschlecht', 'patient', 'kommentar'])
        .concat(S.felder.filter(function (x) { return x !== ohne; }).map(function (x) { return x.id; }), S.ergebnisse.filter(function (x) { return x !== ohne; }).map(function (x) { return x.id; }));
      var name = k;
      for (var n = 2; vergeben.indexOf(name) >= 0; n++) name = k.slice(0, 20) + '_' + n;
      return name;
    }
    function optionenText(f) { return (f.optionen || []).map(function (o) { return o.text + ' | ' + zahlDe(o.punkte || 0); }).join('\n'); }
    function optionenLesen(t) {
      return t.split('\n').map(function (z) {
        var i = z.lastIndexOf('|');
        var p = i >= 0 ? zahlLesen(z.slice(i + 1)) : null;
        return {text: (i >= 0 && p !== null ? z.slice(0, i) : z).trim(), punkte: p === null ? 0 : p};
      }).filter(function (o) { return o.text; });
    }
    var artName = function (a) { return E.arten[a] || 'neutral'; };
    function stufenText(e) { return (e.stufen || []).map(function (s) { return zahlDe(s.ab) + ' | ' + s.text + (s.art ? ' | ' + artName(s.art) : ''); }).join('\n'); }
    function stufenLesen(t) {
      return t.split('\n').map(function (z) {
        var teile = z.split('|').map(function (x) { return x.trim(); });
        var ab = zahlLesen(teile[0] || '');
        if (ab === null || !teile[1]) return null;
        var art = Object.keys(E.arten).filter(function (a) { return a && (norm(teile[2]) === E.arten[a] || norm(teile[2]) === a || {gruen: 'ok', rot: 'err', gelb: 'warn'}[norm(teile[2])] === a); })[0] || '';
        return {ab: ab, text: teile[1], art: art};
      }).filter(Boolean);
    }
    function einfuegen(eingabe, text) {
      var a = eingabe.selectionStart === null ? eingabe.value.length : eingabe.selectionStart, b = eingabe.selectionEnd === null ? a : eingabe.selectionEnd;
      eingabe.value = eingabe.value.slice(0, a) + text + eingabe.value.slice(b);
      eingabe.focus(); eingabe.selectionStart = eingabe.selectionEnd = a + text.length;
      eingabe.dispatchEvent(new Event('input'));
    }
    function reihe(liste, i, neuZeichnen) {
      var o = el('span', 'sc-reihe');
      var hoch = ib('hoch', 'Nach oben'); hoch.disabled = i === 0;
      hoch.addEventListener('click', function () { liste.splice(i - 1, 0, liste.splice(i, 1)[0]); neuZeichnen(); });
      var runter = ib('runter', 'Nach unten'); runter.disabled = i === liste.length - 1;
      runter.addEventListener('click', function () { liste.splice(i + 1, 0, liste.splice(i, 1)[0]); neuZeichnen(); });
      var weg = ib('loeschen', 'Entfernen (zweimal klicken)', 'rot');
      weg.addEventListener('click', function () {
        if (!weg.classList.contains('sicher')) { weg.classList.add('sicher'); weg.title = 'Wirklich entfernen? Noch einmal klicken.'; weg.setAttribute('aria-label', weg.title); return; }
        liste.splice(i, 1); neuZeichnen();
      });
      o.appendChild(hoch); o.appendChild(runter); o.appendChild(weg);
      return o;
    }

    function zeichnen() {
      leeren(ziel);
      // Kopf
      var raster = el('div', 'fb-raster');
      var titel = input(kopf.titel, 80); titel.required = true; titel.placeholder = 'z. B. Name des Scores';
      titel.addEventListener('input', function () { kopf.titel = titel.value; probe(); });
      var kurz = input(kopf.kurz, 120); kurz.placeholder = 'Wofür, in einem Satz';
      kurz.addEventListener('input', function () { kopf.kurz = kurz.value; });
      raster.appendChild(feld('Name', titel));
      raster.appendChild(feld('Kurzbeschreibung', kurz));
      var kat = input(S.kategorien.join(', '), 200); kat.placeholder = 'z. B. Herz, Notfall';
      kat.setAttribute('list', 'sc-kategorien');
      kat.addEventListener('change', function () { S.kategorien = kat.value.split(',').map(function (x) { return x.trim(); }).filter(Boolean).slice(0, 6); });
      var vorschlaege = el('datalist'); vorschlaege.id = 'sc-kategorien';
      E.kategorien.forEach(function (k) { var o = el('option'); o.value = k; vorschlaege.appendChild(o); });
      raster.appendChild(feld('Kategorien (mit Komma getrennt)', kat));
      ziel.appendChild(raster);
      ziel.appendChild(vorschlaege);
      var mehr = el('details', 'fold');
      mehr.open = !!(S.hinweis || S.quelle || S.verfasser);
      var mehrTitel = el('summary'); mehrTitel.appendChild(el('h3', '', 'Hinweise, Quelle und Verfasser')); mehr.appendChild(mehrTitel);
      var hinweis = el('textarea'); hinweis.rows = 3; hinweis.maxLength = 1500; hinweis.value = S.hinweis || '';
      hinweis.placeholder = 'Wann anwenden, was bedeutet das Ergebnis, Grenzen des Scores';
      hinweis.addEventListener('input', function () { S.hinweis = hinweis.value; });
      mehr.appendChild(feld('Hinweise zur Anwendung (beim Ausfüllen aufklappbar)', hinweis));
      var r2 = el('div', 'fb-raster');
      var quelleFeld = input(S.quelle, 300); quelleFeld.placeholder = 'Veröffentlichung, Leitlinie';
      quelleFeld.addEventListener('input', function () { S.quelle = quelleFeld.value; });
      var verfasser = input(S.verfasser, 80); verfasser.placeholder = 'Wer hat den Score hier angelegt?';
      verfasser.addEventListener('input', function () { S.verfasser = verfasser.value; });
      r2.appendChild(feld('Quelle', quelleFeld)); r2.appendChild(feld('Verfasser (steht in der Datei beim Weitergeben)', verfasser));
      mehr.appendChild(r2);
      ziel.appendChild(mehr);

      // Felder
      ziel.appendChild(el('h3', '', 'Felder'));
      var felder = el('ol', 'fb-bausteine');
      S.felder.forEach(function (f, i) {
        var li = el('li');
        var k = el('div', 'fb-bs-kopf');
        var typ = el('select'); typ.setAttribute('aria-label', 'Art');
        Object.keys(E.typen).forEach(function (t) { var o = el('option', '', E.typen[t]); o.value = t; o.selected = t === f.typ; typ.appendChild(o); });
        typ.addEventListener('change', function () {
          f.typ = typ.value; delete f.angabe;
          if ((f.typ === 'auswahl' || f.typ === 'mehrfach') && !f.optionen) f.optionen = [{text: 'Antwort 1', punkte: 0}, {text: 'Antwort 2', punkte: 1}];
          if (f.typ === 'janein' && f.punkte === undefined) { f.punkte = 1; f.punkte_nein = 0; }
          delete probeAntworten[f.id];
          zeichnen(); probe();
        });
        var frage = input(f.frage, 300); frage.className = 'fb-bs-frage'; frage.placeholder = 'Frage oder Merkmal'; frage.setAttribute('aria-label', 'Frage');
        var kennung = input(f.id, 24); kennung.className = 'sc-kennung'; kennung.setAttribute('aria-label', 'Kennung für die Formel'); kennung.title = 'Kennung für die Formel';
        frage.addEventListener('input', function () {
          f.frage = frage.value;
          if (!eigeneKennung[f.id]) { var alt = f.id; f.id = kennungAus(frage.value, f); kennung.value = f.id; if (probeAntworten[alt] !== undefined) { probeAntworten[f.id] = probeAntworten[alt]; delete probeAntworten[alt]; } }
          probe();
        });
        kennung.addEventListener('change', function () {
          var alt = f.id;
          f.id = kennungAus(kennung.value || f.frage, f); kennung.value = f.id; eigeneKennung[f.id] = true;
          if (probeAntworten[alt] !== undefined) { probeAntworten[f.id] = probeAntworten[alt]; delete probeAntworten[alt]; }
          zeichnen(); probe();
        });
        k.appendChild(typ); k.appendChild(frage); k.appendChild(kennung); k.appendChild(reihe(S.felder, i, function () { zeichnen(); probe(); }));
        li.appendChild(k);
        var m = el('div', 'fb-bs-mehr');
        var passend = Object.keys(E.angaben).filter(function (n) { return E.angaben[n].typ === f.typ; });
        if (passend.length) {
          var ang = el('select');
          var o0 = el('option', '', '– nur für diesen Score –'); o0.value = ''; ang.appendChild(o0);
          passend.forEach(function (n) { var o = el('option', '', E.angaben[n].text + (E.angaben[n].einheit ? ' (' + E.angaben[n].einheit + ')' : '')); o.value = n; o.selected = f.angabe === n; ang.appendChild(o); });
          ang.addEventListener('change', function () {
            if (ang.value) { f.angabe = ang.value; if (f.typ === 'zahl') f.einheit = E.angaben[ang.value].einheit; if (!f.frage) { f.frage = E.angaben[ang.value].text; if (!eigeneKennung[f.id]) f.id = kennungAus(ang.value, f); } } else delete f.angabe;
            zeichnen(); probe();
          });
          m.appendChild(feld('Gemeinsame Angabe (je Patient nur einmal eingeben)', ang));
        }
        if (f.typ === 'zahl') {
          var einheit = input(f.einheit, 20); einheit.disabled = !!f.angabe;
          einheit.addEventListener('input', function () { f.einheit = einheit.value; probe(); });
          m.appendChild(feld('Einheit', einheit));
          [['min', 'Kleinste Zahl'], ['max', 'Größte Zahl']].forEach(function (g) {
            var z = zahlFeld(f[g[0]]);
            z.addEventListener('change', function () { var w = zahlLesen(z.value); if (w === null) delete f[g[0]]; else f[g[0]] = w; probe(); });
            m.appendChild(feld(g[1], z));
          });
        } else if (f.typ === 'janein') {
          [['punkte', 'Punkte bei Ja', 1], ['punkte_nein', 'Punkte bei Nein', 0]].forEach(function (g) {
            var z = zahlFeld(f[g[0]] === undefined ? g[2] : f[g[0]]);
            z.addEventListener('change', function () { var w = zahlLesen(z.value); f[g[0]] = w === null ? g[2] : w; probe(); });
            m.appendChild(feld(g[1], z));
          });
        } else {
          var opt = el('textarea'); opt.rows = Math.min(10, Math.max(3, (f.optionen || []).length + 1)); opt.value = optionenText(f);
          opt.addEventListener('change', function () { f.optionen = optionenLesen(opt.value); delete probeAntworten[f.id]; zeichnen(); probe(); });
          m.appendChild(feld('Antworten, je Zeile „Text | Punkte“', opt, 'breit'));
        }
        var hilfe = input(f.hilfe, 300);
        hilfe.addEventListener('input', function () { f.hilfe = hilfe.value; probe(); });
        m.appendChild(feld('Hinweis unter der Frage', hilfe));
        m.appendChild(haken('freiwillig (ohne Antwort zählt 0)', f.freiwillig, function (v) { f.freiwillig = v; }));
        li.appendChild(m);
        felder.appendChild(li);
      });
      ziel.appendChild(felder);
      var neuLeiste = el('div', 'fb-aktionen');
      var neuTyp = el('select'); neuTyp.setAttribute('aria-label', 'Art des neuen Felds');
      Object.keys(E.typen).forEach(function (t) { var o = el('option', '', E.typen[t]); o.value = t; neuTyp.appendChild(o); });
      var neu = knopf('Feld hinzufügen', 'secondary', 'plus');
      neu.addEventListener('click', function () {
        var f = {id: '', typ: neuTyp.value, frage: '', hilfe: '', freiwillig: false};
        f.id = kennungAus('feld', f);
        if (f.typ === 'janein') { f.punkte = 1; f.punkte_nein = 0; }
        if (f.typ === 'zahl') f.einheit = '';
        if (f.typ === 'auswahl' || f.typ === 'mehrfach') f.optionen = [{text: 'Antwort 1', punkte: 0}, {text: 'Antwort 2', punkte: 1}];
        S.felder.push(f);
        var merkTyp = neuTyp.value;
        zeichnen(); probe();
        ziel.querySelector('[aria-label="Art des neuen Felds"]').value = merkTyp;
        var alle = ziel.querySelectorAll('.fb-bs-frage');
        if (alle.length) alle[alle.length - 1].focus();
      });
      neuLeiste.appendChild(neuTyp); neuLeiste.appendChild(neu);
      ziel.appendChild(neuLeiste);

      // Ergebnisse
      ziel.appendChild(el('h3', '', 'Ergebnisse'));
      var ergebnisse = el('ol', 'fb-bausteine');
      S.ergebnisse.forEach(function (e, i) {
        var li = el('li', 'sc-ergebnis-zeile');
        var k = el('div', 'fb-bs-kopf');
        var name = input(e.titel, 80); name.className = 'fb-bs-frage'; name.placeholder = 'Name des Ergebnisses, z. B. Punkte'; name.setAttribute('aria-label', 'Name des Ergebnisses');
        name.addEventListener('input', function () { e.titel = name.value; probe(); });
        var kennung = input(e.id, 24); kennung.className = 'sc-kennung'; kennung.setAttribute('aria-label', 'Kennung des Ergebnisses'); kennung.title = 'Kennung (für spätere Formeln und den Ausgabetext)';
        kennung.addEventListener('change', function () { e.id = kennungAus(kennung.value || e.titel || 'ergebnis', e); zeichnen(); probe(); });
        k.appendChild(name); k.appendChild(kennung); k.appendChild(reihe(S.ergebnisse, i, function () { zeichnen(); probe(); }));
        li.appendChild(k);
        var m = el('div', 'fb-bs-mehr');
        var formel = input(e.formel, 600); formel.className = 'sc-formel'; formel.spellcheck = false; formel.placeholder = 'summe';
        formel.addEventListener('input', function () { e.formel = formel.value; probe(); });
        var fl = feld('Formel', formel, 'breit');
        var marken = el('div', 'vg-chips sc-marken');
        S.felder.map(function (f) { return f.id; }).concat(S.ergebnisse.slice(0, i).map(function (x) { return x.id; }), Object.keys(E.fest)).forEach(function (n) {
          var b = el('button', 'vg-chip', n); b.type = 'button';
          var f = S.felder.filter(function (x) { return x.id === n; })[0];
          b.title = f ? f.frage : (E.fest[n] || 'früheres Ergebnis');
          b.addEventListener('click', function () { einfuegen(formel, n); });
          marken.appendChild(b);
        });
        fl.appendChild(marken);
        m.appendChild(fl);
        var einheit = input(e.einheit, 20);
        einheit.addEventListener('input', function () { e.einheit = einheit.value; probe(); });
        m.appendChild(feld('Einheit (z. B. Punkte, %)', einheit));
        var stellen = el('select');
        [0, 1, 2, 3].forEach(function (n) { var o = el('option', '', String(n)); o.value = String(n); o.selected = (e.stellen || 0) === n; stellen.appendChild(o); });
        stellen.addEventListener('change', function () { e.stellen = parseInt(stellen.value, 10); probe(); });
        m.appendChild(feld('Nachkommastellen', stellen));
        var st = el('textarea'); st.rows = Math.min(10, Math.max(3, (e.stufen || []).length + 1)); st.value = stufenText(e);
        st.placeholder = '0 | geringes Risiko | grün\n2 | erhöhtes Risiko | gelb\n4 | hohes Risiko | rot';
        st.addEventListener('change', function () { e.stufen = stufenLesen(st.value); st.value = stufenText(e); probe(); });
        m.appendChild(feld('Stufen, je Zeile „ab Wert | Text | Farbe“ (Farbe freiwillig: grün, gelb, rot)', st, 'breit'));
        li.appendChild(m);
        ergebnisse.appendChild(li);
      });
      ziel.appendChild(ergebnisse);
      var neuE = knopf('Ergebnis hinzufügen', 'secondary', 'plus');
      neuE.addEventListener('click', function () {
        var e = {id: '', titel: '', formel: '', einheit: '', stellen: 0, stufen: []};
        e.id = kennungAus('ergebnis', e);
        S.ergebnisse.push(e); zeichnen(); probe();
      });
      var eLeiste = el('div', 'fb-aktionen'); eLeiste.appendChild(neuE); ziel.appendChild(eLeiste);

      // Ausgabetext
      ziel.appendChild(el('h3', '', 'Ausgabetext'));
      var aus = el('textarea'); aus.rows = 4; aus.maxLength = 2000; aus.value = S.ausgabe || ''; aus.className = 'sc-ausgabe-feld';
      aus.addEventListener('input', function () { S.ausgabe = aus.value; probe(); });
      var al = feld('So steht das Ergebnis im Akteneintrag von T2med und beim Kopieren. Platzhalter in doppelten geschweiften Klammern werden ersetzt.', aus, 'breit');
      var pm = el('div', 'vg-chips sc-marken');
      var platz = [['titel', 'Name des Scores'], ['ergebnis', 'erstes Ergebnis mit Einheit'], ['stufe', 'Stufe des ersten Ergebnisses'], ['datum', 'heutiges Datum'], ['angaben', 'alle Antworten als Liste'], ['alter', 'Alter'], ['geschlecht', 'Geschlecht'], ['kommentar', 'Kommentar, den man beim Ausfüllen dazuschreibt (ohne diesen Platzhalter steht er als eigene Zeile am Ende)']];
      S.ergebnisse.forEach(function (e) { platz.push([e.id, 'Ergebnis: ' + e.titel]); platz.push([e.id + '.stufe', 'Stufe von: ' + e.titel]); });
      S.felder.forEach(function (f) { platz.push([f.id, 'Antwort: ' + f.frage]); });
      platz.forEach(function (p) {
        var b = el('button', 'vg-chip', '{{' + p[0] + '}}'); b.type = 'button'; b.title = p[1];
        b.addEventListener('click', function () { einfuegen(aus, '{{' + p[0] + '}}'); });
        pm.appendChild(b);
      });
      al.appendChild(pm);
      ziel.appendChild(al);

      // Speichern
      ziel.appendChild(haken('Eingeschaltet (steht unter „Scores“ zur Auswahl) – erst nach dem Ausprobieren', kopf.aktiv, function (v) { kopf.aktiv = v; }));
      var leiste = el('div', 'fb-aktionen fb-speichern');
      var speichern = knopf('Speichern', 'primary', 'haken');
      speichern.addEventListener('click', function () {
        speichern.disabled = true;
        api('score-speichern', {patient: {}, id: E.id, titel: kopf.titel, kurz: kopf.kurz, aktiv: kopf.aktiv, daten: S}).then(function (j) { location.href = j.url; })
          .catch(function (e) { speichern.disabled = false; meldung(e.message, false, leiste); });
      });
      var ab = el('a', 'button secondary', 'Abbrechen'); ab.href = E.zurueck;
      leiste.appendChild(speichern); leiste.appendChild(ab);
      ziel.appendChild(leiste);
    }

    // -- Ausprobieren
    var warten = null, lauf = 0;
    function probe() {
      clearTimeout(warten);
      warten = setTimeout(function () {
        var meins = ++lauf;
        var inhalt = document.getElementById('sc-probe-inhalt');
        api('probe', {patient: probePatient, titel: kopf.titel, daten: S, antworten: probeAntworten}).then(function (j) {
          if (meins !== lauf) return;
          var aktiv = document.activeElement && inhalt.contains(document.activeElement) ? document.activeElement : null;
          var merk = aktiv && aktiv.tagName === 'INPUT' && aktiv.type === 'text' ? Array.prototype.indexOf.call(inhalt.querySelectorAll('input[type="text"]'), aktiv) : -1;
          var stelle = merk >= 0 ? aktiv.selectionStart : 0;
          leeren(inhalt);
          var raster = el('div', 'fb-raster sc-probe-patient');
          var geb = el('input'); geb.type = 'date'; geb.value = probePatient.geburtsdatum;
          geb.addEventListener('change', function () { probePatient.geburtsdatum = geb.value; probe(); });
          var g = el('select');
          [['', '–'], ['w', 'weiblich'], ['m', 'männlich']].forEach(function (o) { var x = el('option', '', o[1]); x.value = o[0]; x.selected = probePatient.geschlecht === o[0]; g.appendChild(x); });
          g.addEventListener('change', function () { probePatient.geschlecht = g.value; probe(); });
          if (j.braucht.indexOf('alter') >= 0) raster.appendChild(feld('Geburtsdatum (Beispiel)', geb));
          if (j.braucht.indexOf('geschlecht') >= 0) raster.appendChild(feld('Geschlecht (Beispiel)', g));
          if (raster.firstChild) inhalt.appendChild(raster);
          var felder = el('div', 'sc-felder');
          felderZeichnen(felder, j.daten.felder, probeAntworten, probe, null);
          inhalt.appendChild(felder);
          var erg = el('div', 'sc-ergebnisse');
          ergebnisZeichnen(erg, j.ergebnis, j.daten.felder);
          inhalt.appendChild(erg);
          if (j.ergebnis.fertig) {
            inhalt.appendChild(el('h3', '', 'Ausgabetext'));
            inhalt.appendChild(el('p', 'sc-ausgabe', j.ergebnis.ausgabe));
          }
          if (merk >= 0) { var wieder = inhalt.querySelectorAll('input[type="text"]')[merk]; if (wieder) { wieder.focus(); try { wieder.selectionStart = wieder.selectionEnd = stelle; } catch (e) { /* egal */ } } }
        }).catch(function (e) {
          if (meins !== lauf) return;
          leeren(inhalt);
          var f = el('p', 'error', e.message); f.setAttribute('role', 'alert');
          inhalt.appendChild(f);
          inhalt.appendChild(el('p', 'muted klein', 'Sobald die Angaben oben stimmen, erscheint hier der Score zum Ausprobieren.'));
        });
      }, 250);
    }

    zeichnen();
    probe();
  }

  // ---- Import -----------------------------------------------------------------------------------------------------------------
  function importieren() {
    var feld = document.querySelector('[data-sc-import]');
    if (!feld) return;
    feld.addEventListener('change', function () {
      var datei = feld.files && feld.files[0];
      if (!datei) return;
      datei.text().then(function (text) {
        return fetch(basis + '/scores/import', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': csrf}, body: text});
      }).then(function (r) { return r.json(); }).then(function (j) {
        if (j.ok && j.url) { location.href = j.url; return; }
        throw new Error(j.error || 'Import fehlgeschlagen.');
      }).catch(function (e) { meldung(e.message, false, document.querySelector('.fb-werkzeuge')); });
      feld.value = '';
    });
  }

  function start() { mappe(); editor(); importieren(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
