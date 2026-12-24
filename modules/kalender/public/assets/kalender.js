// Kalender: Patient wählen, freie Zeiten, Druck. Alles Weitere sind gewöhnliche Formulare. Angaben zum Patienten gehen nur im Körper einer POST-Anfrage hinaus.
(function () {
  'use strict';
  var PH = window.Praxisherz || {};
  var alle = function (wahl, in_) { return Array.prototype.slice.call((in_ || document).querySelectorAll(wahl)); };
  var eins = function (wahl, in_) { return (in_ || document).querySelector(wahl); };
  var neu = function (tag, text, klasse) { var e = document.createElement(tag); if (text) e.textContent = text; if (klasse) e.className = klasse; return e; };

  // ---- Druckseite (ohne Rahmen der Basis)
  alle('[data-drucken]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });

  // ---- Tag oder Woche wählen
  alle('[data-kal-datum]').forEach(function (f) {
    f.addEventListener('change', function () { if (/^\d{4}-\d{2}-\d{2}$/.test(f.value) && f.value > '2000') f.form.submit(); });
  });

  // ---- Offene Menüs „…“: nur eines zugleich, Klick daneben oder Esc schließt
  document.addEventListener('click', function (e) { alle('.kal-tag details.plus-menue[open]').forEach(function (d) { if (!d.contains(e.target)) d.open = false; }); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') alle('.kal-tag details.plus-menue[open]').forEach(function (d) { d.open = false; eins('summary', d).focus(); });
  });

  // ---- Terminart der Schnellleiste
  function artZeigen() {
    var a = eins('[data-kal-art]:checked');
    if (a) alle('[data-kal-fuer]').forEach(function (x) { x.hidden = x.getAttribute('data-kal-fuer') !== a.value; });
  }
  alle('[data-kal-art]').forEach(function (r) { r.addEventListener('change', artZeigen); });
  artZeigen();

  // ---- Zeit wählen
  function wannZeigen() {
    var z = eins('[data-kal-zeit]:checked'), ein = z && z.hasAttribute('data-kal-ein'), text = z ? z.getAttribute('data-wann') : '';
    var tag = eins('[data-kal-tag]'), uhr = eins('[data-kal-uhr]'), schalter = eins('[data-kal-einschieben]');
    if (schalter) schalter.disabled = !ein;
    if (ein) {
      var d = /^(\d{4})-(\d{2})-(\d{2})$/.exec(tag.value), u = /^([01]?\d|2[0-3])[:.]([0-5]\d)$/.exec(uhr.value.trim());
      text = d && u ? ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'][new Date(+d[1], +d[2] - 1, +d[3]).getDay()] + ' ' + d[3] + '.' + d[2] + '., ' + ('0' + u[1]).slice(-2) + ':' + u[2] + ' Uhr' : '';
    }
    alle('[data-kal-wann]').forEach(function (x) { x.textContent = text || (x.tagName === 'STRONG' ? 'Bitte eine Zeit wählen' : '…'); });
  }
  var zeitFormular = eins('.kal-formular');
  if (zeitFormular && eins('[data-kal-zeit]')) {
    zeitFormular.addEventListener('change', function (e) {
      if (e.target.hasAttribute('data-kal-haelfte')) {
        var h = e.target.value, aktiv = eins('[data-kal-zeit]:checked');
        alle('[data-kal-h]').forEach(function (g) { g.hidden = g.getAttribute('data-kal-h') !== h; });
        // Die Wahl folgt der Tageszeit, außer sie steht unter „Anderer Tag“
        if (!aktiv || !aktiv.closest('[data-kal-andere]')) { var erste = eins('[data-kal-h="' + h + '"] [data-kal-zeit]'); if (erste) erste.checked = true; else if (aktiv) aktiv.checked = false; }
      }
      wannZeigen();
    });
    zeitFormular.addEventListener('input', function (e) {
      if (!e.target.hasAttribute('data-kal-uhr')) return;
      var ein = eins('[data-kal-ein]');
      if (e.target.value.trim() !== '') ein.checked = true;
      wannZeigen();
    });
    var andere = eins('[data-kal-andere]'), tagFeld = eins('[data-kal-tag]'), platz = eins('[data-kal-tageszeiten]'), folge = 0;
    var laden = function () {
      if (!andere.open || !tagFeld.value) return;
      var nr = ++folge;
      fetch(andere.getAttribute('data-frei') + '?art=' + encodeURIComponent(andere.getAttribute('data-art')) + '&tag=' + encodeURIComponent(tagFeld.value) + '&ohne=' + encodeURIComponent(andere.getAttribute('data-ohne')), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (nr !== folge) return;
          platz.replaceChildren();
          if (!d.zeiten || !d.zeiten.length) { platz.appendChild(neu('p', d.error || d.text, 'muted')); return; }
          d.zeiten.forEach(function (z) {
            var l = neu('label', '', 'kal-zeit'), r = neu('input');
            r.type = 'radio'; r.name = 'beginn'; r.value = z.beginn; r.setAttribute('data-wann', z.wann); r.setAttribute('data-kal-zeit', '');
            l.appendChild(r); l.appendChild(neu('strong', z.uhr)); platz.appendChild(l);
          });
        }).catch(function () { if (nr === folge) platz.replaceChildren(neu('p', 'Die freien Zeiten ließen sich nicht laden. Bitte noch einmal versuchen.', 'error')); });
    };
    andere.addEventListener('toggle', laden);
    tagFeld.addEventListener('change', laden);
    laden();
    wannZeigen();
  }

  // ---- Patient: Karte der Basis; Handynummer, offene Termine und fremde Nummern dazu
  var ziel = eins('[data-kal-patient]');
  var formulare = alle('[data-kal-form]').filter(function (f) { return f.getAttribute('data-kal-form') !== 'ohne'; });
  if (ziel && PH.patientWahl && PH.patient) (function () {
    var csrf = ziel.getAttribute('data-csrf'), jetzt = null, folge = 0, keine = false, selbst = false, bitte = null;      // selbst = Haken von Hand gesetzt oder entfernt
    var felder = eins('[data-kal-handy]:not([type="hidden"])');
    function geteilt(p) {      // aus T2med kennt der Tab manchmal nur den ganzen Namen: Nachname = letztes Wort
      if (p.nachname) return p;
      var w = String(p.name || '').trim().split(/\s+/), nach = w.pop() || '';
      return { nachname: nach, vorname: w.join(' '), geburtsdatum: p.geburtsdatum, nummer: p.nummer };
    }
    function eintragen(p) {
      jetzt = p; keine = selbst = false;
      if (p && bitte) { bitte.remove(); bitte = null; }
      formulare.forEach(function (f) { alle('[data-kal-feld]', f).forEach(function (x) { x.value = p ? p[x.getAttribute('data-kal-feld')] || '' : ''; }); });
      alle('[data-kal-dazu]').forEach(function (x) { x.hidden = !p; });
      alle('[data-kal-meldungen]').forEach(function (x) { x.replaceChildren(); });
      alle('.kal-los button, button.kal-los').forEach(function (b) { b.removeAttribute('data-frage'); });
      alle('[data-kal-sms]').forEach(function (l) { l.hidden = true; var i = eins('input', l); i.checked = false; i.disabled = true; });
      alle('[data-kal-handy]').forEach(function (x) { if (!x.hasAttribute('data-wieder')) x.value = ''; });
      smsMoeglich(false);
      if (p) nachsehen(true);
    }
    /** vorschlagen: true = Haken setzen, 'neu' = nur, wenn die Nummer gerade erst gültig geworden ist */
    function smsMoeglich(vorschlagen) {
      var s = eins('[data-kal-smsan]');
      if (!s || !felder) return;
      var geht = !!(PH.handy ? PH.handy(felder.value) : felder.value);
      if (vorschlagen === 'neu') vorschlagen = s.disabled && !keine;
      s.disabled = !geht;
      if (!geht) s.checked = false; else if (vorschlagen) s.checked = true;
    }
    function nachsehen(neuGewaehlt) {
      if (!jetzt) return;
      var nr = ++folge, k = new URLSearchParams({ 'praxisherz-csrf': csrf, handy: felder ? felder.value : '' });
      ['nachname', 'vorname', 'geburtsdatum', 'nummer'].forEach(function (f) { k.append('patient[' + f + ']', jetzt[f] || ''); });
      fetch(ziel.getAttribute('data-ziel'), { method: 'POST', credentials: 'same-origin', body: k }).then(function (r) { return r.json(); }).then(function (d) {
        if (nr !== folge || !jetzt) return;
        var platz = alle('[data-kal-meldungen]');
        platz.forEach(function (x) { x.replaceChildren(); });
        if (d.error) { platz.forEach(function (x) { x.appendChild(neu('p', d.error, 'error')); }); return; }
        var stark = !!(d.fremd && d.fremd.stark);
        keine = !!d.keine;
        if (!neuGewaehlt && d.fremd && !selbst && eins('[data-kal-smsan]')) eins('[data-kal-smsan]').checked = false;      // Nummer eines anderen: nur, wer es ausdrücklich will
        if (neuGewaehlt) {
          if (felder && !felder.value && d.handy) felder.value = d.handy;
          alle('input[type="hidden"][data-kal-handy]').forEach(function (x) { x.value = d.handy; });
          alle('[data-kal-sms]').forEach(function (l) { var i = eins('input', l); l.hidden = !d.handy; i.disabled = !d.handy; i.checked = !!d.handy && !d.keine && !d.fremd; eins('[data-kal-nr]', l).textContent = d.handy + (d.keine ? ' (möchte keine SMS)' : ''); });
          smsMoeglich(!d.keine && !d.fremd);
        }
        platz.forEach(function (x) {
          var f = x.closest('form') || eins('#kal-form'), art = f ? (eins('[name="terminart"]', f) || {}).value : '';
          if (d.termine.length) {
            var p = neu('p', '', 'kal-schon');
            p.appendChild(neu('strong', 'Hat schon ' + (d.termine.length === 1 ? 'einen Termin' : d.termine.length + ' Termine') + ': '));
            d.termine.forEach(function (t, i) { if (i) p.append(', '); var a = neu('a', t.wann + ' (' + t.name + ')'); a.href = t.link; p.appendChild(a); });
            var g = neu('input'); g.type = 'hidden'; g.name = 'schon'; g.value = '1'; if (!x.closest('form')) g.setAttribute('form', 'kal-form');      // steht hier schon: nach dem Vergeben nicht noch einmal melden
            x.appendChild(p); x.appendChild(g);
            if (d.termine.some(function (t) { return t.art === art; })) alle('button', f).concat(alle('button[form="' + f.id + '"]')).forEach(function (b) { if (b.closest('.kal-los') || b.classList.contains('kal-los')) b.setAttribute('data-frage', 'Zweiter Termin?'); });
          }
          if (d.keine && !eins('[data-kal-sms]')) x.appendChild(neu('p', 'Der Patient möchte keine SMS.', 'muted'));
          if (d.fremd) {
            var h = neu('div', '', 'ph-fremd' + (stark ? ' stark' : '')); h.setAttribute('role', 'note');
            h.appendChild(PH.symbol(stark ? 'warnung' : 'info')); h.appendChild(neu('p', d.fremd.satz));
            var m = neu('input'); m.type = 'hidden'; m.name = 'fremd'; m.value = d.fremd.marken; if (!x.closest('form')) m.setAttribute('form', 'kal-form');
            h.appendChild(m); x.appendChild(h);
          }
        });
      }).catch(function () { /* ohne Auskunft lässt sich der Termin trotzdem vergeben */ });
    }
    if (felder) {
      // Der Haken folgt schon dem Tippen, nie erst dem Verlassen des Felds: Sonst nähme der Klick auf den Haken ihn gleich wieder weg
      felder.addEventListener('input', function () { selbst = false; smsMoeglich('neu'); });
      felder.addEventListener('change', function () { nachsehen(false); });
      if (eins('[data-kal-smsan]')) eins('[data-kal-smsan]').addEventListener('change', function () { selbst = true; });
    }
    function wahl() { PH.patientWahl(ziel, { modul: 'kalender', csrf: csrf, waehlen: function (p) { eintragen(geteilt(p)); }, entfernen: function () { eintragen(null); } }); }
    var p = PH.patient.lesen();
    if (p && !p.quelle && (p.nachname || p.name)) {       // Patient aus T2med: dieselbe Karte, ohne Zugang zur Akte
      var weg = PH.patientWeg(), t = geteilt(p), g = /^(\d{4})-(\d{2})-(\d{2})$/.exec(p.geburtsdatum || '');
      weg.addEventListener('click', function () { PH.patient.vergessen(); eintragen(null); wahl(); });
      ziel.replaceChildren(PH.patientKarte({ nachname: t.nachname, vorname: t.vorname, geburtsdatum: g ? g[3] + '.' + g[2] + '.' + g[1] : '', nummer: p.nummer, t2med: true, modul: 'kalender', csrf: csrf, klasse: 'ph-wahl-karte',
        info: [g ? 'geb. ' + g[3] + '.' + g[2] + '.' + g[1] : '', p.nummer ? 'Nr. ' + p.nummer : ''].filter(Boolean).join(' · '), knoepfe: [weg] }));
      eintragen(t);
    } else wahl();
    // Ohne Patient nicht absenden, sondern dorthin führen
    document.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('.kal-los button, button.kal-los') : null, f = b && b.form;
      if (!f || formulare.indexOf(f) === -1 || jetzt) return;
      e.preventDefault(); e.stopImmediatePropagation();
      if (PH.meldung) bitte = PH.meldung('Bitte zuerst den Patienten wählen.', false, ziel) || bitte;
      var s = eins('input[type="search"]', ziel) || eins('button', ziel);
      if (s) s.focus();
    }, true);
  })();

  // ---- Frisch vergebener oder gesuchter Termin im Bild
  var wahlZeile = eins('.kal-z.wahl');
  if (wahlZeile && /[?&]ok=/.test(location.search)) wahlZeile.scrollIntoView({ block: 'nearest' });

  // ---- Hat jemand an einem anderen PC etwas geändert? Dann neu laden – nie, während hier jemand etwas eingibt.
  var stand = eins('[data-kal-stand]');
  if (stand) setInterval(function () {
    if (document.hidden) return;
    var a = document.activeElement;
    if ((a && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName)) || eins('main details.plus-menue[open], main .kal-allen[open], .loeschen-frage, .kal-dazu input:checked, form.rueck, .ph-hand:not([hidden])')) return;
    fetch(stand.getAttribute('data-kal-stand'), { credentials: 'same-origin', headers: { 'X-Praxisherz-Hintergrund': '1' } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
      if (!d || !d.stand || d.stand === stand.getAttribute('data-kal-jetzt')) return;
      var u = new URL(location.href);
      ['ok', 'fehler', 's'].forEach(function (n) { u.searchParams.delete(n); });
      if (u.href === location.href) location.reload(); else location.replace(u.href);
    }).catch(function () { /* beim nächsten Mal wieder */ });
  }, 15000);
})();
