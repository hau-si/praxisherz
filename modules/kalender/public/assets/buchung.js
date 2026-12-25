/* Kalender: Telefontermin (Nummer für den Anruf, „Anrufen“) und mehrere Termine. Läuft vor kalender.js und hört auf dessen Ereignisse kal:zeit und kal:patient. */
(function () {
  'use strict';
  var PH = window.Praxisherz || {};
  function eins(s, in_) { return (in_ || document).querySelector(s); }
  function alle(s, in_) { return Array.prototype.slice.call((in_ || document).querySelectorAll(s)); }

  // ---- Einstellungen: Haken „Die Praxis ruft den Patienten an“ fragt nach, wenn schon Termine vergeben sind
  alle('[data-kal-umstellen]').forEach(function (k) {
    var h = eins('[data-kal-anruf]', k), knopf = h && h.form ? eins('button:not([type="button"])', h.form) : null;
    if (knopf) h.addEventListener('change', function () { if (h.checked !== h.defaultChecked) knopf.setAttribute('data-frage', k.getAttribute('data-kal-umstellen')); else knopf.removeAttribute('data-frage'); });
  });

  // ---- „Nummer für den Anruf“: folgt der Handynummer, bis jemand sie selbst ändert
  var ruf = eins('[data-kal-rueckruf]');
  if (ruf) (function () {
    var handy = eins('[data-kal-handy]:not([type="hidden"])'), selbst = ruf.hasAttribute('data-wieder') || ruf.value !== '', laden = true, vorschlag = '';
    document.addEventListener('DOMContentLoaded', function () { laden = false; });
    function folgen() { if (!selbst) ruf.value = (handy && handy.value.trim()) || vorschlag; ruf.setCustomValidity(''); }
    ruf.addEventListener('input', function (e) { if (e.isTrusted || laden) selbst = ruf.value.trim() !== ''; ruf.setCustomValidity(''); });
    if (handy) handy.addEventListener('input', folgen);
    document.addEventListener('kal:patient', function (e) {
      if (e.detail) vorschlag = e.detail.rueckruf || ''; else { vorschlag = ''; if (!laden) selbst = false; if (!selbst) ruf.value = ''; return; }      // anderer Patient: nie die Nummer des vorigen
      folgen();
    });
    // Ohne Nummer nicht absenden, sondern dorthin führen; mit ausgeblendeten Namen sagt es der Server
    document.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('button.kal-los') : null;
      if (!b || !b.form || b.form !== ruf.form || ruf.value.trim() || !ruf.offsetParent) return;
      ruf.setCustomValidity('Bitte die Nummer eintragen, unter der wir anrufen.');
    }, true);
    // Einschieben: Den Satz dazu baut kalender.js selbst und kennt nur „um“
    var sms = eins('[data-kal-text]');
    if (sms) new MutationObserver(function () { alle('[data-kal-satzzeit]', sms).forEach(function (x) { if (x.textContent.indexOf(' um ') !== -1) x.textContent = x.textContent.replace(' um ', ' ab '); }); }).observe(sms, { childList: true, subtree: true, characterData: true });
  })();

  // ---- „Anrufen“ in der Tagesliste: Das Telefon dieses Arbeitsplatzes wählt; die Nummer steht nie in einer Adresse
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('button[data-kal-anrufen]') : null;
    if (!b) return;
    var satz = eins('.kal-apparat', b.closest('.kal-knoepfe'));
    if (satz) { satz.hidden = false; satz.setAttribute('role', 'status'); }
    if (PH.anrufen) PH.anrufen(b.getAttribute('data-kal-anrufen'), b, true);
  });
})();
