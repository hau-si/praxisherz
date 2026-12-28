/* Terminzeiten: Der Satz mit Zahlen läuft beim Tippen mit (POST /zeiten-probe, schreibt nie). Ohne Skript steht er nach dem Speichern da. */
(function () {
  'use strict';
  function alle(s, in_) { return Array.prototype.slice.call((in_ || document).querySelectorAll(s)); }

  function start() {
    alle('form[data-kal-probe]').forEach(function (form) {
      var warten = 0, nr = 0;
      function fragen() {
        var daten = new FormData(form), marke = daten.get('praxisherz-csrf'), meine = ++nr, platz = alle('[data-kal-probetext]', form);
        daten.delete('praxisherz-csrf');
        fetch(form.getAttribute('data-kal-probe'), { method: 'POST', credentials: 'same-origin', headers: { 'X-Praxisherz-Csrf': marke }, body: new URLSearchParams(daten) }).then(function (a) { return a.ok ? a.json() : null; }).then(function (a) {
          if (!a || meine !== nr) return;      // inzwischen weitergetippt
          platz.forEach(function (p) { var t = a.texte[p.getAttribute('data-kal-probetext')]; if (typeof t === 'string') p.innerHTML = t; p.classList.remove('laedt'); });      // Der Server hat den Text schon entschärft
          if (a.luft && a.luft.length) alle('[data-kal-luft-text]:not([hidden])', form).forEach(function (p) { p.textContent = ''; a.luft.forEach(function (z, i) { if (i) p.appendChild(document.createElement('br')); p.appendChild(document.createTextNode(z)); }); });
        }).catch(function () { platz.forEach(function (p) { p.classList.remove('laedt'); }); });
      }
      function bald() { clearTimeout(warten); alle('[data-kal-probetext]', form).forEach(function (p) { p.classList.add('laedt'); }); warten = setTimeout(fragen, 400); }
      form.addEventListener('input', bald);
      form.addEventListener('change', bald);
      if (form.querySelector('[data-wieder]')) bald();      // nach einer Fehlermeldung hat core.js die Eingaben wieder eingetragen: Der Satz gilt ihnen
    });
    // Schmale Fenster: Das gewählte Feld der Tabelle „Besondere Wochen“ steht sonst rechts außerhalb, die Spalte mit den Namen bleibt links stehen
    alle('.kal-wochentafel').forEach(function (t) {
      var feld = t.querySelector('[aria-current="true"]'), name = t.querySelector('tbody th');
      if (!feld || !name || !window.ResizeObserver) return;
      new ResizeObserver(function (_, wache) {      // Der Bereich der Einstellungen kann beim Laden noch zugeklappt sein
        if (!t.offsetWidth) return;
        wache.disconnect();
        [t, t.querySelector('table')].forEach(function (x) { x.scrollLeft += feld.getBoundingClientRect().left - t.getBoundingClientRect().left - name.offsetWidth - 12; });      // am Handy rollt die Tabelle selbst
      }).observe(t);
    });
    alle('[data-kal-knapp]').forEach(function (r) { r.addEventListener('change', function () { alle('[data-kal-knapp-text]').forEach(function (x) { x.hidden = x.getAttribute('data-kal-knapp-text') !== r.value; }); }); });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
