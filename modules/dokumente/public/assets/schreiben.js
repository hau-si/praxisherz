// Modul Dokumente: Antworten und KIM-Nachrichten schreiben – Wechsel zwischen Schreibfeld und Fax mit Text, PDF-Anhänge, Empfänger aus dem KIM-Verzeichnis.
// Das Feld selbst (öffnen, Weg wählen) ist das Bauteil .ph-antwort der Basis.
(function () {
  'use strict';
  var csrf = (document.querySelector('meta[name="praxisherz-csrf"]') || {}).content || '';
  var TEIL = 6 * 1024 * 1024;
  var lesen = function (k) { try { return JSON.parse(sessionStorage.getItem(k) || 'null'); } catch (e) { return null; } };
  var merken = function (k, w) { try { if (w === null) sessionStorage.removeItem(k); else sessionStorage.setItem(k, JSON.stringify(w)); } catch (e) { /* dann eben nicht */ } };
  var groesse = function (n) { return (n / 1048576).toLocaleString('de-DE', {maximumFractionDigits: 1}) + ' MB'; };

  // ---- PDF anhängen: mehrere, auch durch Ziehen auf das Feld; roh und in Teilen ----
  var anhang = function (liste) {
    var bereich = liste.closest('form'), stand = bereich.querySelector('[data-dk-anhangstand]'), fehler = bereich.querySelector('[data-dk-anhangfehler]');
    var feld = liste.querySelector('[data-dk-anhang]'), neu = liste.querySelector('.dk-anhangneu'), flaeche = liste.closest('.ph-antwort') || bereich, laeuft = false, warten = [];
    var sagen = function (p, text) { p.textContent = text; p.hidden = !text; };
    var da = function () { return Array.prototype.filter.call(liste.children, function (l) { return l !== neu && !l.hidden; }); };
    var summe = function () { return da().reduce(function (n, l) { return n + Number(l.dataset.groesse || 0); }, 0); };
    var schild = function (a) {
      var l = document.createElement('li'), i = document.createElement('input'), s = document.createElement('span'), b = document.createElement('button');
      l.dataset.groesse = a.groesse; i.type = 'hidden'; i.name = 'anhang[]'; i.value = a.kennung; s.textContent = a.name;
      b.type = 'button'; b.setAttribute('data-dk-anhangweg', ''); b.title = 'Nicht mitschicken'; b.setAttribute('aria-label', a.name + ' nicht mitschicken'); b.textContent = '✕';
      l.appendChild(i); l.appendChild(s); l.appendChild(b); liste.insertBefore(l, neu);
    };
    var senden = function (d) {
      var zufall = new Uint8Array(16), kennung, ab = 0;
      crypto.getRandomValues(zufall);
      kennung = Array.prototype.map.call(zufall, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
      var weiter = function () {
        sagen(stand, 'Lade hoch: ' + d.name + (d.size > TEIL ? ' (' + Math.round(ab / d.size * 100) + ' %)' : '') + ' …');
        return fetch(liste.dataset.dkAnhaenge, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': csrf, 'X-Dokumente-Datei': encodeURIComponent(d.name),
          'X-Dokumente-Kennung': kennung, 'X-Dokumente-Ab': String(ab), 'X-Dokumente-Gesamt': String(d.size)}, body: d.slice(ab, ab + TEIL)})
          .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok || !j.ok) throw new Error(j.error || 'Hochladen nicht möglich (HTTP ' + r.status + ').'); return j; }); })
          .then(function (j) { if (j.kennung) return j; ab += TEIL; if (ab >= d.size) throw new Error('Hochladen nicht möglich.'); return weiter(); });
      };
      return weiter();
    };
    var naechste = function () {
      var d = warten.shift();
      if (!d) { laeuft = false; sagen(stand, ''); return; }
      laeuft = true;
      var nein = function (t) { sagen(fehler, (fehler.hidden ? '' : fehler.textContent + ' ') + '„' + d.name + '“: ' + t); naechste(); };
      if (!/\.pdf$/i.test(d.name) && d.type !== 'application/pdf') { nein('Anhängen lassen sich nur PDF-Dateien.'); return; }
      if (d.size === 0) { nein('Die Datei ist leer.'); return; }
      if (da().length >= Number(liste.dataset.zahl)) { nein('Mit einer KIM-Nachricht gehen höchstens ' + liste.dataset.zahl + ' PDF-Dateien.'); return; }
      if (summe() + d.size > Number(liste.dataset.max)) { nein('Die Anhänge wären zusammen zu groß (höchstens ' + groesse(Number(liste.dataset.max)) + ').'); return; }
      senden(d).then(function (a) { schild(a); naechste(); }, function (e) { nein(e instanceof TypeError ? 'Keine Verbindung zum Server.' : e.message); });
    };
    var nehmen = function (dateien) { sagen(fehler, ''); warten = warten.concat(Array.prototype.slice.call(dateien || [])); if (!laeuft) naechste(); };
    feld.addEventListener('change', function () { nehmen(feld.files); feld.value = ''; });
    liste.addEventListener('click', function (e) {
      var b = e.target.closest('[data-dk-anhangweg]'); if (!b) return;
      var l = b.closest('li');
      if (!l.hasAttribute('data-dk-anhangfest')) l.remove();
      else {                         // das Fax selbst: mit einem Klick wieder dabei
        var name = l.querySelector('span').textContent, w = document.createElement('li'), k = document.createElement('button');
        l.hidden = true; l.querySelector('input').disabled = true;
        w.className = 'dk-anhangneu'; w.dataset.groesse = 0; k.type = 'button'; k.className = 'button secondary small'; k.textContent = name + ' wieder anhängen';
        k.addEventListener('click', function () { l.hidden = false; l.querySelector('input').disabled = false; w.remove(); });
        w.appendChild(k); liste.appendChild(w);
      }
      sagen(fehler, '');
    });
    // Das „wieder anhängen“ zählt nicht als Anhang
    var zaehlt = da; da = function () { return zaehlt().filter(function (l) { return !l.classList.contains('dk-anhangneu'); }); };
    flaeche.addEventListener('dragover', function (e) { if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') >= 0 && !feld.disabled) { e.preventDefault(); flaeche.classList.add('dk-zieh'); } });
    flaeche.addEventListener('dragleave', function (e) { if (!flaeche.contains(e.relatedTarget)) flaeche.classList.remove('dk-zieh'); });
    flaeche.addEventListener('drop', function (e) { flaeche.classList.remove('dk-zieh'); if (e.dataTransfer && e.dataTransfer.files.length && !feld.disabled) { e.preventDefault(); nehmen(e.dataTransfer.files); } });
    bereich.addEventListener('submit', function (e) { if (laeuft && !feld.disabled) { e.preventDefault(); e.stopImmediatePropagation(); sagen(fehler, 'Bitte kurz warten, bis die Dateien hochgeladen sind.'); } }, true);
    return {schild: schild, da: function () { return da().filter(function (l) { return l.querySelector('input[name="anhang[]"]'); }).map(function (l) { return {kennung: l.querySelector('input').value, name: l.querySelector('span').textContent, groesse: Number(l.dataset.groesse)}; }); }};
  };
  var anhaenge = new Map();
  document.querySelectorAll('[data-dk-anhaenge]').forEach(function (l) { anhaenge.set(l.closest('form'), anhang(l)); });

  // ---- Schreibfeld am Dokument: Text und Anhänge bleiben beim Wechsel zum Fax, nach einem Fehler und nach der KIM-Suche ----
  var feld = document.querySelector('[data-dk-antwortfeld]'), form = feld && feld.querySelector('[data-dk-schreiben]'), faxwege = document.querySelector('[data-dk-faxwege]');
  var nr = feld ? feld.dataset.dkAntwortfeld : (faxwege ? faxwege.dataset.dkFaxwege : ''), schluessel = 'dk-schreiben-' + nr;
  var faxtext = function () { return document.querySelector('.dk-af-text'); };
  var stand = function () {
    if (form) return {text: form.elements.text.value, anhang: anhaenge.has(form) ? anhaenge.get(form).da() : []};
    var t = faxtext(), alt = lesen(schluessel);
    return {text: t ? t.value : '', anhang: alt && Array.isArray(alt.anhang) ? alt.anhang : []};
  };
  // Nach dem Senden vergessen; kam ein Fehler zurück (?fehler=), steht alles wieder da
  for (var i = sessionStorage.length - 1, weg = []; i >= 0; i--) { var n = sessionStorage.key(i); if (n.indexOf('dk-schreiben-') === 0) weg.push(n); }
  weg.forEach(function (n) { var g = lesen(n); if (g && g.gesendet && !/[?&]fehler=/.test(location.search)) merken(n, null); });
  if (form) {
    var g = lesen(schluessel);
    if (g && typeof g.text === 'string') {
      if (form.elements.text.value === '') form.elements.text.value = g.text;
      if (anhaenge.has(form) && Array.isArray(g.anhang)) g.anhang.forEach(function (a) { if (/^[0-9a-f]{32}$/.test(a.kennung)) anhaenge.get(form).schild(a); });
    }
    var sichern = function () { var s = stand(); merken(schluessel, s.text === '' && !s.anhang.length ? null : s); };
    form.addEventListener('input', sichern);
    form.addEventListener('submit', function () { var s = stand(); s.gesendet = true; merken(schluessel, s); });
    window.addEventListener('pagehide', function () { var s = lesen(schluessel); if (!s || !s.gesendet) sichern(); });
    var t = form.elements.text;
    if (!feld.hidden && t && !t.disabled && !document.querySelector('.error[role="alert"]:not([hidden])')) { t.focus({preventScroll: true}); t.setSelectionRange(t.value.length, t.value.length); }
    var aendern = form.querySelector('[data-dk-anaendern]'), wahl = form.querySelector('[data-dk-anwahl]');
    if (aendern) {
      aendern.addEventListener('click', function () { wahl.hidden = !wahl.hidden; if (!wahl.hidden) wahl.querySelector('select').focus(); });
      wahl.querySelector('select').addEventListener('change', function (e) {
        var o = e.target.selectedOptions[0];
        form.querySelector('[data-dk-anname]').textContent = o.dataset.name; form.querySelector('[data-dk-anadresse]').textContent = o.value;
      });
    }
  }
  var gehen = function (ziel) {
    var s = stand();
    merken(schluessel, s.text === '' && !s.anhang.length ? null : s);
    if (/[?&]antwort=1(&|$)/.test(ziel)) { var f = lesen('dk-antwort-' + nr) || {}; f.text = s.text; merken('dk-antwort-' + nr, f); }
    location.assign(ziel);
  };
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-dk-wegziel]') : null;
    if (b) { e.preventDefault(); e.stopPropagation(); gehen(b.dataset.dkWegziel); }
  }, true);
  var abbrechen = document.querySelector('[data-dk-af-abbrechen]');
  if (abbrechen && faxwege) abbrechen.addEventListener('click', function () { merken(schluessel, null); });

  // ---- Empfänger einer KIM-Nachricht: gewählte Adresse zeigen; steht niemand mit diesem Namen im Verzeichnis, im KIM-Verzeichnis suchen ----
  document.querySelectorAll('[data-dk-kimempf]').forEach(function (k) {
    var an = k.querySelector('[name="an"]'), leer = k.querySelector('[data-dk-kimleer]'), adresse = k.querySelector('[data-dk-kimadresse]'), knopf = leer.querySelector('[data-kim-suche]');
    var liste = function () { return Array.prototype.slice.call(k.parentNode.querySelector('#' + an.getAttribute('list')).options); };
    var pruefen = function () {
      var w = an.value.trim().toLowerCase(), o = liste(), treffer = o.filter(function (x) { return x.value.toLowerCase() === w || x.textContent.toLowerCase() === w; })[0];
      adresse.textContent = treffer ? treffer.textContent : ''; adresse.hidden = !treffer;
      leer.hidden = o.length > 0 && (w.length < 3 || /@.+\.kim\.telematik$/.test(w) || o.some(function (x) { return x.value.toLowerCase().indexOf(w) >= 0 || x.textContent.toLowerCase().indexOf(w) >= 0; }));
      knopf.setAttribute('data-name', an.value.indexOf('@') < 0 ? an.value.trim() : '');
    };
    an.addEventListener('input', pruefen);
    document.addEventListener('ph-kim-kontakt', function (e) {
      if (!k.offsetParent) return;
      var o = document.createElement('option'); o.value = e.detail.name; o.textContent = e.detail.kim.toLowerCase();
      k.parentNode.querySelector('#' + an.getAttribute('list')).appendChild(o);
      an.value = e.detail.kim; an.dispatchEvent(new Event('input', {bubbles: true}));
      adresse.textContent = e.detail.name; adresse.hidden = false;
      an.focus();
    });
    if (an.value.trim() !== '' && adresse.hidden) pruefen();
  });
  document.addEventListener('ph-kim-kontakt', function (e) {
    var z = document.querySelector('[data-dk-kimziel]'), b = z && z.querySelector('[data-kim-suche]');
    if (b && String(e.detail.rid) === b.getAttribute('data-rid')) { gehen(z.dataset.dkKimziel); return; }
    // Absender als Kontakt angelegt: die Zeile „steht noch nicht im Verzeichnis“ ist damit erledigt
    var a = document.querySelector('.dk-absender [data-kim-suche]');
    if (a && !document.querySelector('.ph-antwort:not([hidden])')) location.reload();
  });

  // „Senden“ am Dokument: Fax oder KIM; der zweite Klick bewirkt nichts (der Server sendet dasselbe Formular ohnehin nur einmal)
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-dk-sendeweg]') : null;
    if (!b) return;
    var k = b.closest('.dk-aktfeld');
    k.querySelectorAll('[data-dk-sendeweg]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
    k.querySelectorAll('[data-dk-sendeteil]').forEach(function (x) { x.hidden = x.dataset.dkSendeteil !== b.dataset.dkSendeweg; });
    var f = k.querySelector('[data-dk-sendeteil]:not([hidden]) input:not([type=hidden]):not([type=checkbox])'); if (f && f.offsetParent) f.focus();
  });
  document.querySelectorAll('form[data-dk-einmal], form[data-dk-schreiben]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (f.dataset.weg) { e.preventDefault(); return; } f.dataset.weg = '1'; });
  });
  window.addEventListener('pageshow', function (e) { if (e.persisted) document.querySelectorAll('form[data-weg]').forEach(function (f) { delete f.dataset.weg; }); });
})();
