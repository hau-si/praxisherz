/* Karte „Medikamente und Impfungen“: fragt nach dem Öffnen der Seite den Server, bis gelesen ist. Der Inhalt kommt fertig vom Server (AkteLesen::inhalt,
   alles aus T2med maskiert) und bleibt nur auf dieser Seite: nichts davon in Adresse, sessionStorage oder Zwischenspeicher des Browsers. */
(function () {
  'use strict';
  var karte = document.querySelector('[data-akte]');
  if (!karte || karte.dataset.geladen) return;
  karte.dataset.geladen = '1';
  var ziel = karte.querySelector('.al-inhalt'), knopf = karte.querySelector('.al-neu'), zuletzt = '', dran = 0, geholt = 0;
  function zeigen(html) {
    if (html === zuletzt) return;
    var auf = !!ziel.querySelector('details[open]');
    zuletzt = html;
    ziel.innerHTML = html;
    if (auf && ziel.querySelector('details')) ziel.querySelector('details').open = true;
  }
  function fehler(text) {
    var p = document.createElement('p');
    p.className = 'error';
    p.setAttribute('role', 'alert');
    p.textContent = text;
    [].forEach.call(ziel.querySelectorAll('.al-lauf, .al-laeuft, .error, .muted:only-child'), function (x) { x.remove(); });
    ziel.insertBefore(p, ziel.firstChild);
    zuletzt = '';
  }
  function leeren() { zuletzt = ''; ziel.innerHTML = '<p class="muted">Wird aus T2med gelesen …</p>'; }
  function holen(was, versuch) {
    geholt = Date.now();
    var nr = was === 'stand' ? dran : ++dran, kopf = { 'Content-Type': 'application/json' };
    if (was === 'stand') kopf['X-Praxisherz-Hintergrund'] = '1';
    knopf.disabled = true;
    knopf.classList.add('laedt');
    function fertig() { knopf.disabled = false; knopf.classList.remove('laedt'); }
    fetch('/patienten/akte', { method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: kopf, body: JSON.stringify({ rid: Number(karte.dataset.akte), marke: karte.dataset.marke, was: was }) })
      .then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (d) { d.weg = r.redirected || (r.status >= 400 && r.status < 500); return d; });
      })
      .then(function (d) {
        if (nr !== dran) return;
        if (d.weg) leeren();                             // abgemeldet, Recht oder Freigabe fehlt jetzt: nichts aus der Akte stehen lassen
        if (typeof d.html !== 'string') { fertig(); fehler(typeof d.error === 'string' ? d.error : 'Sitzung abgelaufen. Bitte die Seite neu laden.'); return; }
        zeigen(d.html);
        if (d.stand === 'laeuft') setTimeout(function () { if (nr === dran) holen('stand', 0); }, 1200); else fertig();
      })
      .catch(function () {
        if (nr !== dran) return;
        if ((versuch || 0) < 3 && was === 'stand') { setTimeout(function () { if (nr === dran) holen('stand', (versuch || 0) + 1); }, 3000); return; }
        fertig();
        fehler('Praxisherz ist nicht erreichbar. Bitte die Verbindung prüfen.');
      });
  }
  knopf.addEventListener('click', function () { holen('neu'); });
  // „Zurück“ zeigt sonst den alten Stand, auch nach dem Abmelden: beim Verlassen leeren, beim Zurückkommen neu holen
  window.addEventListener('pagehide', function () { dran++; leeren(); });
  window.addEventListener('pageshow', function (e) { if (e.persisted) holen('oeffnen'); });
  // Am iPhone bleibt die Seite stundenlang offen: beim Wiederkommen frisch lesen; der Stand von gestern (nur mit Uhrzeit) verschwindet vorher
  document.addEventListener('visibilitychange', function () {
    if (document.hidden || Date.now() - geholt < 120000) return;
    if (new Date(geholt).toDateString() !== new Date().toDateString()) leeren();
    holen('oeffnen');
  });
  holen('oeffnen');
})();
