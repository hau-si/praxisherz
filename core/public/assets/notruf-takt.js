'use strict';
/* Takt des Notfallrufs in einem eigenen Arbeiter: Verdeckte Tabs bremst der Browser auf eine Abfrage je Minute, einen Arbeiter nicht. Fragt nur den winzigen
   Datei-Stand ab (nginx, ohne PHP, ohne Cookies) und meldet ihn der Seite erst, wenn er sich geändert hat. */
var datei = '', letzter = null, laeuft = false, takt = 0;
function fragen() {
  if (laeuft) return;
  laeuft = true;
  var ab = new AbortController(), uhr = setTimeout(function () { ab.abort(); }, 4000);
  fetch('/notruf-stand/' + datei, { cache: 'no-store', credentials: 'omit', signal: ab.signal })
    .then(function (r) {
      if (r.status !== 404) return r.ok ? r.text() : null;
      clearInterval(takt);   // ausgeschaltet: Diesen Schlüssel gibt es nicht mehr, weiter zu fragen träfe nur PHP
      return 'aus';
    })
    .then(function (t) { if (t !== null && t.length <= 40 && t !== letzter) { letzter = t; postMessage(t); } })
    .catch(function () { /* Server gerade nicht erreichbar: beim nächsten Mal */ })
    .then(function () { clearTimeout(uhr); laeuft = false; });
}
onmessage = function (e) {
  if (datei !== '' || !e.data || !/^[0-9a-f]{32}$/.test(e.data.datei)) return;
  datei = e.data.datei;
  takt = setInterval(fragen, Math.max(1000, e.data.takt | 0));
  fragen();
};
