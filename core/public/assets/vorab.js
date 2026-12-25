// Patientenleiste: Wie hoch wird sie gleich? Läuft im Kopf der Seite vor dem ersten Zeichnen, damit Liste und Arbeitsfläche beim Laden nicht rutschen (core.css, --pk-platz).
// Gelesen werden nur ja oder nein: Hat dieser Tab einen Patienten (ph-hat), und hatte die Leiste zuletzt eine Zeile mit Offenem (ph-zeile, Regeln wie zeileGemerkt in core.js)?
(function () {
  try {
    var wurzel = document.documentElement.classList, p = JSON.parse(sessionStorage.getItem('ph-patient') || 'null'), war = (sessionStorage.getItem('ph-zeile') || '').split(':');
    if (p) wurzel.add('ph-hat');
    if ((p && p.id && war[0] === p.id ? war[1] : localStorage.getItem('ph-zeile') || '1') === '1') wurzel.add('ph-zeile');
  } catch (e) { /* ohne Speicher: ohne Vorausschau */ }
})();
