/* Einrichtung → Verbindungen → KIM → Konnektor: Die Basis nimmt keine Datei-Uploads an. Der Browser liest das Client-Zertifikat (.p12) und
   trägt es als Text ins Formular ein; gewandelt und geprüft wird es auf dem Server. */
(function () {
  'use strict';
  // Fehlt ein Pflichtfeld in einem zugeklappten Abschnitt, hielte der Browser das Speichern ohne Meldung auf: Abschnitt öffnen
  document.addEventListener('invalid', function (e) {
    for (var d = e.target.closest('details'); d; d = d.parentElement && d.parentElement.closest('details')) d.open = true;
  }, true);
  var form = document.querySelector('form[data-konnektor-form]');
  if (!form || !window.FileReader) return;
  var wahl = form.querySelector('[data-konnektor-p12]'), meldung = form.querySelector('[data-konnektor-meldung]'), feld = form.elements.p12, knopf = form.querySelector('[data-konnektor-senden]');
  function zeigen(text, fehler) { meldung.textContent = text; meldung.className = fehler ? 'error' : 'muted'; meldung.hidden = text === ''; }
  wahl.addEventListener('change', function () {
    var d = wahl.files && wahl.files[0];
    feld.value = ''; zeigen('', false); knopf.disabled = false;
    if (!d) return;
    if (d.size > Number(wahl.getAttribute('data-max'))) { zeigen('Die Datei ist zu groß (höchstens 64 KB). Ist es die .p12-Datei aus dem Konnektor?', true); wahl.value = ''; return; }
    var l = new FileReader();
    knopf.disabled = true;
    l.onload = function () { feld.value = String(l.result).split(',')[1] || ''; knopf.disabled = false; if (!feld.value) zeigen('Die Datei ist leer.', true); else zeigen(d.name + ' wird mit „Speichern und prüfen“ übernommen.', false); };
    l.onerror = function () { knopf.disabled = false; wahl.value = ''; zeigen('Die Datei konnte nicht gelesen werden.', true); };
    l.readAsDataURL(d);
  });
  // Verschlüsselung und Port gehören zusammen: nur die üblichen Werte tauschen, eigene stehen lassen
  form.elements.sicher.addEventListener('change', function () {
    var p = form.elements.port, tls = form.elements.sicher.value === 'tls';
    if (tls && p.value === '389') p.value = '636'; else if (!tls && p.value === '636') p.value = '389';
  });
})();
