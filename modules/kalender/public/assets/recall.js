/* „Termin vergeben“: Was für diesen Patienten im Recall offen ist, als Knöpfe (die Liste kommt von der Basis aus der Patientenkarte, nie vom Kalender). Ein Klick setzt Wunschzeit und Terminart; ist der Termin vergeben, ist die Erinnerung erledigt. */
(function () {
  'use strict';
  var platz = document.querySelector('[data-kal-recall-offen]'), feld = document.querySelector('[data-kal-recall]'), text = document.querySelector('[data-kal-wtext]');
  if (!platz || !feld || !text) return;
  var wer = null, liste = [], wunsch = new URLSearchParams(location.search).get('wunsch') || '';
  function neu(tag, t, klasse) { var e = document.createElement(tag); if (t) e.textContent = t; if (klasse) e.className = klasse; return e; }
  function iso(t) { return t.getFullYear() + '-' + ('0' + (t.getMonth() + 1)).slice(-2) + '-' + ('0' + t.getDate()).slice(-2); }
  function deutsch(t) { return t.split('-').reverse().join('.'); }
  var heute = iso(new Date()), weit = iso(new Date(Date.now() + 380 * 864e5));
  function suchen(t) { text.value = t; var auf = text.closest('details'); if (auf && t) auf.open = true; text.dispatchEvent(new Event('input', { bubbles: true })); }
  function zeigen() {
    platz.replaceChildren();
    var offen = liste.filter(function (e) { return e.termin && e.termin.ab <= weit && e.art !== 'warte'; }).slice(0, 4);
    platz.hidden = !offen.length;
    if (!offen.length) return;
    platz.appendChild(neu('span', 'Offen im Recall:', 'muted'));
    offen.forEach(function (e) {
      var ab = e.termin.ab > heute ? e.termin.ab : '', b = neu('button', e.name + (ab ? ', um ' + deutsch(ab) : ''), 'vg-chip');
      b.type = 'button';
      b.setAttribute('aria-pressed', feld.value === 'posten:' + e.id ? 'true' : 'false');
      b.classList.toggle('on', feld.value === 'posten:' + e.id);
      b.title = 'Wunschzeit dafür einsetzen. Mit dem Termin ist die Erinnerung erledigt.';
      b.addEventListener('click', function () {
        if (feld.value === 'posten:' + e.id) { feld.value = ''; wunsch = ''; suchen(''); zeigen(); return; }
        // Eine andere Terminart hat andere Zeiten: Seite damit neu öffnen (der Patient gilt im Tab weiter)
        if (e.termin.art && e.termin.art !== platz.getAttribute('data-art')) { location.assign(platz.getAttribute('data-ziel') + '?' + new URLSearchParams({ art: e.termin.art, recall: 'posten:' + e.id, wunsch: ab })); return; }
        feld.value = 'posten:' + e.id; wunsch = ab;
        suchen(ab ? 'um ' + deutsch(ab) : '');
        zeigen();
      });
      platz.appendChild(b);
    });
  }
  document.addEventListener('ph-recall', function (e) { liste = (e.detail && e.detail.liste) || []; zeigen(); });
  // Jemand anderes gewählt: Der Verweis gehört nicht zu ihm
  document.addEventListener('kal:patient', function (e) {
    if (!e.detail) { liste = []; zeigen(); return; }
    var p = Array.prototype.map.call(document.querySelectorAll('#kal-form [data-kal-feld]'), function (x) { return x.value; }).join('|');
    if (wer !== null && wer !== p) { feld.value = ''; zeigen(); }
    wer = p;
  });
  // Anderer Anlass, andere Terminart oder andere Person: Die Seite kommt neu und soll die hier gewählte Erinnerung behalten (vor den Links und vor anlass.js)
  function mit(adresse) {
    var u = new URL(adresse, location.href);
    if (feld.value) u.searchParams.set('recall', feld.value); else { u.searchParams.delete('recall'); u.searchParams.delete('fuer'); }
    if (feld.value && wunsch) u.searchParams.set('wunsch', wunsch); else u.searchParams.delete('wunsch');
    return u.pathname + u.search;
  }
  function anpassen(e) {
    var a = e.target.closest && e.target.closest('#kal-form a[href*="/vergeben?"]');
    if (a) a.setAttribute('href', mit(a.getAttribute('href')));
  }
  document.addEventListener('click', anpassen, true);
  document.addEventListener('auxclick', anpassen, true);
  document.addEventListener('change', function (e) { var z = e.target.getAttribute && e.target.getAttribute('data-kal-neu'); if (z) e.target.setAttribute('data-kal-neu', mit(z)); }, true);
  document.addEventListener('DOMContentLoaded', function () { if (text.value) suchen(text.value); });      // Wunschzeit aus der Adresse, sobald kalender.js bereit ist
})();
