/*
 * Modul Fragebogen: Patient aus T2med (Startcode #launch=…, Patient im sessionStorage dieses Tabs), Filter der Liste,
 * Ablegen nur beim passenden Patienten, Import von Fragebögen und der Editor der Bausteine. Alle Texte als textContent.
 */
(function () {
  'use strict';
  var meta = document.querySelector('meta[name="kienzle-csrf"]');
  var csrf = meta ? meta.getAttribute('content') : '';
  var basis = (location.pathname.match(/^\/[a-z0-9-]+/) || ['/fragebogen'])[0];
  var SCHLUESSEL = 'fb-patient';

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

  function zeigen() {
    var p = patient();
    var karte = document.getElementById('fb-patient');
    if (karte) {
      karte.hidden = !p;
      if (p) {
        karte.querySelector('[data-fb-p="name"]').textContent = p.name;
        karte.querySelector('[data-fb-p="info"]').textContent = (p.geburtsdatum ? 'geb. ' + datumDe(p.geburtsdatum) + ' · ' : '') + 'aus T2med';
      }
    }
    document.querySelectorAll('[data-fb-kontext]').forEach(function (i) { i.value = p ? p.kontext : ''; });
    document.querySelectorAll('[data-fb-feld]').forEach(function (i) {
      var f = i.getAttribute('data-fb-feld');
      if (f === 'name' || f === 'geburtsdatum') {
        if (p) { i.value = p[f] || ''; i.readOnly = true; } else if (i.readOnly) { i.value = ''; i.readOnly = false; }
      } else if (p && !i.value && p[f]) {
        i.value = p[f];
      }
    });
    var quelle = document.querySelector('[data-fb-quelle]');
    if (quelle) quelle.textContent = p ? '(aus T2med)' : '(von Hand – oder in T2med beim Patienten „Fragebogen“ klicken)';
    document.querySelectorAll('[data-fb-ablegen]').forEach(function (k) {
      if (k.hasAttribute('data-gesperrt')) return;
      var ok = passt(k, p);
      k.disabled = !ok;
      var hinweis = document.querySelector('[data-fb-ablage-hinweis]');
      if (hinweis) hinweis.textContent = ok ? 'Wird als PDF in die Akte von ' + p.name + ' gelegt.' : (p ? 'In T2med ist gerade „' + p.name + '“ geöffnet – das passt nicht zu diesem Fragebogen. Bitte den richtigen Patienten in T2med öffnen und dort „Fragebogen“ klicken.'
        : 'Zum Ablegen den Patienten in T2med öffnen und dort „Fragebogen“ klicken – dann genügt ein Klick hier.');
    });
  }

  function startcode() {
    var m = (location.hash || '').match(/launch=([0-9a-f]{64})/);
    if (!m) return Promise.resolve();
    history.replaceState(null, '', location.pathname + location.search);
    var daten = new URLSearchParams();
    daten.set('kienzle-csrf', csrf);
    daten.set('code', m[1]);
    return fetch(basis + '/start-einloesen', {method: 'POST', credentials: 'same-origin', body: daten})
      .then(function (r) { return r.json().then(function (j) { return {ok: r.ok, j: j}; }); })
      .then(function (a) {
        if (a.ok && a.j.patient) { patientSetzen(a.j.patient); return; }
        var f = el('p', 'error', a.j.error || 'Der Start aus T2med ist abgelaufen. Bitte erneut aus T2med öffnen.');
        f.setAttribute('role', 'alert');
        var kopf = document.querySelector('.seitenkopf');
        if (kopf) kopf.after(f);
      })
      .catch(function () { /* Netz */ });
  }

  // ---- Liste filtern ------------------------------------------------------------------------------------------------------
  function filter() {
    var suche = document.querySelector('[data-fb-suche]');
    if (!suche) return;
    var chip = '';
    var anwenden = function () {
      var t = norm(suche.value);
      document.querySelectorAll('.vg-liste .vg-zeile').forEach(function (z) {
        z.hidden = (t && (z.getAttribute('data-suche') || '').indexOf(t) < 0) || (chip && z.getAttribute('data-bogen') !== chip);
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
        return fetch(basis + '/vorlagen/import', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/octet-stream', 'X-Kienzle-Csrf': csrf}, body: text});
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

  // ---- Editor ---------------------------------------------------------------------------------------------------------------
  function editor() {
    var quelle = document.getElementById('fb-daten');
    var liste = document.querySelector('[data-fb-bausteine]');
    if (!quelle || !liste) return;
    var daten = JSON.parse(quelle.textContent);
    var typen = daten.typen;
    var bausteine = daten.bausteine;
    var neueId = function () { return 'b' + Math.random().toString(36).slice(2, 9).replace(/[^a-z0-9]/g, '0'); };
    var feld = function (beschr, eingabe, breit) { var l = el('label', breit ? 'breit' : ''); l.appendChild(document.createTextNode(beschr)); l.appendChild(eingabe); return l; };
    var input = function (wert, laenge, typ) { var i = el('input'); i.type = typ || 'text'; if (laenge) i.maxLength = laenge; i.value = wert === undefined || wert === null ? '' : String(wert); return i; };
    var ib = function (pfad, titel, klasse) {
      var b = el('button', 'ib' + (klasse ? ' ' + klasse : ''));
      b.type = 'button'; b.title = titel; b.setAttribute('aria-label', titel);
      b.innerHTML = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + pfad + '"/></svg>';
      return b;
    };

    function optionenText(b) { return (b.optionen || []).map(function (o) { return o.text + (o.punkte ? ' | ' + o.punkte : ''); }).join('\n'); }
    function optionenLesen(t) {
      return t.split('\n').map(function (z) {
        var m = z.match(/^(.*?)\s*\|\s*(-?\d{1,2})\s*$/);
        return m ? {text: m[1].trim(), punkte: parseInt(m[2], 10)} : {text: z.trim(), punkte: 0};
      }).filter(function (o) { return o.text; });
    }
    function bedingbar(b) { return ['janein', 'auswahl', 'mehrfach', 'skala'].indexOf(b.typ) >= 0; }
    function werte(b) {
      if (b.typ === 'janein') return [['ja', 'Ja'], ['nein', 'Nein']];
      if (b.typ === 'skala') { var o = []; for (var i = b.min || 0; i <= (b.max === undefined ? 5 : b.max); i++) o.push([i, String(i)]); return o; }
      return (b.optionen || []).map(function (x, i) { return [i, x.text]; });
    }

    function zeichnen() {
      while (liste.firstChild) liste.removeChild(liste.firstChild);
      bausteine.forEach(function (b, i) {
        var li = el('li', b.typ === 'info' ? 'info' : '');
        var kopf = el('div', 'fb-bs-kopf');
        var typ = el('select');
        Object.keys(typen).forEach(function (t) { var o = el('option', '', typen[t]); o.value = t; o.selected = t === b.typ; typ.appendChild(o); });
        typ.setAttribute('aria-label', 'Art');
        typ.addEventListener('change', function () { b.typ = typ.value; if ((b.typ === 'auswahl' || b.typ === 'mehrfach') && !b.optionen) b.optionen = [{text: 'Antwort 1', punkte: 0}, {text: 'Antwort 2', punkte: 0}]; if (b.typ === 'skala' && b.max === undefined) { b.min = 0; b.max = 5; } zeichnen(); });
        var frage = input(b.frage, 300);
        frage.className = 'fb-bs-frage';
        frage.placeholder = b.typ === 'info' ? 'Überschrift (freiwillig)' : 'Frage';
        frage.setAttribute('aria-label', 'Frage');
        frage.addEventListener('input', function () { b.frage = frage.value; });
        kopf.appendChild(typ);
        kopf.appendChild(frage);
        var hoch = ib('M12 19V5M5 12l7-7 7 7', 'Nach oben');
        hoch.disabled = i === 0;
        hoch.addEventListener('click', function () { bausteine.splice(i - 1, 0, bausteine.splice(i, 1)[0]); zeichnen(); });
        var runter = ib('M12 5v14M5 12l7 7 7-7', 'Nach unten');
        runter.disabled = i === bausteine.length - 1;
        runter.addEventListener('click', function () { bausteine.splice(i + 1, 0, bausteine.splice(i, 1)[0]); zeichnen(); });
        var weg = ib('M4 7h16M10 11v6M14 11v6M5 7l1 13h12l1-13M9 7V4h6v3', 'Baustein entfernen (zweimal klicken)', 'rot');
        weg.addEventListener('click', function () {
          if (!weg.classList.contains('sicher')) { weg.classList.add('sicher'); weg.title = 'Wirklich entfernen? Noch einmal klicken.'; weg.setAttribute('aria-label', weg.title); return; }
          bausteine.splice(i, 1); zeichnen();
        });
        kopf.appendChild(hoch); kopf.appendChild(runter); kopf.appendChild(weg);
        li.appendChild(kopf);

        var mehr = el('div', 'fb-bs-mehr');
        if (b.typ === 'info') {
          var text = el('textarea'); text.rows = 4; text.maxLength = 6000; text.value = b.text || '';
          text.addEventListener('input', function () { b.text = text.value; });
          mehr.appendChild(feld('Text (Absätze mit Leerzeile)', text, true));
        } else {
          var hilfe = input(b.hilfe, 300); hilfe.addEventListener('input', function () { b.hilfe = hilfe.value; });
          mehr.appendChild(feld('Hinweis unter der Frage', hilfe));
          var pf = el('label', 'fb-check'); var cb = el('input'); cb.type = 'checkbox'; cb.checked = !!b.pflicht;
          cb.addEventListener('change', function () { b.pflicht = cb.checked; });
          pf.appendChild(cb); pf.appendChild(document.createTextNode(' Pflichtfrage'));
          mehr.appendChild(pf);
        }
        if (b.typ === 'auswahl' || b.typ === 'mehrfach') {
          var opt = el('textarea'); opt.rows = Math.min(8, Math.max(3, (b.optionen || []).length + 1)); opt.value = optionenText(b);
          opt.addEventListener('change', function () { b.optionen = optionenLesen(opt.value); zeichnen(); });
          mehr.appendChild(feld('Antworten, je Zeile eine (Punkte: „Text | 2“)', opt, true));
        }
        if (b.typ === 'skala') {
          [['min', 'Von', 'number'], ['max', 'Bis', 'number'], ['links', 'Text bei der kleinsten Zahl'], ['rechts', 'Text bei der größten Zahl']].forEach(function (f) {
            var e = input(b[f[0]], 80, f[2]); if (f[2]) { e.min = 0; e.max = 10; }
            e.addEventListener('change', function () { b[f[0]] = f[2] ? parseInt(e.value, 10) : e.value; if (f[2]) zeichnen(); });
            mehr.appendChild(feld(f[1], e));
          });
        }
        if (b.typ === 'zahl') {
          [['einheit', 'Einheit (z. B. kg)'], ['min', 'Kleinste Zahl', 'number'], ['max', 'Größte Zahl', 'number']].forEach(function (f) {
            var e = input(b[f[0]], 20, f[2]);
            e.addEventListener('change', function () { if (f[2]) { if (e.value === '') delete b[f[0]]; else b[f[0]] = parseFloat(e.value); } else b[f[0]] = e.value; });
            mehr.appendChild(feld(f[1], e));
          });
        }
        var frueher = bausteine.slice(0, i).filter(bedingbar);
        if (frueher.length) {
          var wenn = el('select');
          var o0 = el('option', '', 'immer zeigen'); o0.value = ''; wenn.appendChild(o0);
          frueher.forEach(function (f) { var o = el('option', '', 'nur wenn: ' + (f.frage || f.id)); o.value = f.id; o.selected = !!(b.wenn && b.wenn.id === f.id); wenn.appendChild(o); });
          wenn.addEventListener('change', function () { b.wenn = wenn.value ? {id: wenn.value, wert: werte(frueher.filter(function (f) { return f.id === wenn.value; })[0])[0][0]} : null; zeichnen(); });
          mehr.appendChild(feld('Zeigen', wenn));
          if (b.wenn && b.wenn.id) {
            var ziel = frueher.filter(function (f) { return f.id === b.wenn.id; })[0];
            if (ziel) {
              var wert = el('select');
              werte(ziel).forEach(function (w) { var o = el('option', '', w[1]); o.value = String(w[0]); o.selected = String(b.wenn.wert) === String(w[0]); wert.appendChild(o); });
              wert.addEventListener('change', function () { b.wenn.wert = ziel.typ === 'janein' ? wert.value : parseInt(wert.value, 10); });
              mehr.appendChild(feld('… die Antwort ist', wert));
            } else {
              b.wenn = null;
            }
          }
        }
        li.appendChild(mehr);
        liste.appendChild(li);
      });
    }

    document.querySelector('[data-fb-neu]').addEventListener('click', function () {
      var t = document.querySelector('[data-fb-neu-typ]').value;
      var b = {id: neueId(), typ: t, frage: '', pflicht: false};
      if (t === 'auswahl' || t === 'mehrfach') b.optionen = [{text: 'Antwort 1', punkte: 0}, {text: 'Antwort 2', punkte: 0}];
      if (t === 'skala') { b.min = 0; b.max = 5; b.links = ''; b.rechts = ''; }
      if (t === 'info') b.text = '';
      bausteine.push(b);
      zeichnen();
      var alle = liste.querySelectorAll('.fb-bs-frage');
      if (alle.length) alle[alle.length - 1].focus();
    });
    document.querySelector('.fb-editor-form').addEventListener('submit', function () {
      document.querySelector('[data-fb-daten-feld]').value = JSON.stringify({bausteine: bausteine});
    });
    zeichnen();
  }

  function start() {
    var weg = document.querySelector('[data-fb-patient-weg]');
    if (weg) weg.addEventListener('click', function () { patientSetzen(null); zeigen(); });
    var drucken = document.querySelector('[data-fb-drucken]');
    if (drucken) { drucken.addEventListener('click', function () { window.print(); }); setTimeout(function () { window.print(); }, 300); }
    filter();
    importieren();
    editor();
    startcode().then(zeigen);
    zeigen();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
