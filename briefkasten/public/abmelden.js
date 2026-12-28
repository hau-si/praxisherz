// Erinnerungen der Praxis abbestellen (Link in E-Mail oder SMS): Ein Klick genügt. Gemeldet wird erst, wenn die Seite wirklich sichtbar ist – Programme,
// die Links nur vorab prüfen, bestellen so nichts ab. Die Seite kennt weder Namen noch Anlass.
(function () {
  'use strict';
  var m = document.getElementById('ab'), pfad = m.getAttribute('data-basis') + '/a/' + m.getAttribute('data-id');
  function el(tag, text, klasse) { var e = document.createElement(tag); if (text) e.textContent = text; if (klasse) e.className = klasse; return e; }
  function knopf(text, klasse, tun) { var b = el('button', text, klasse); b.type = 'button'; b.addEventListener('click', function () { b.disabled = true; tun(); }); return b; }
  function zeigen(titel, text, k) { var z = el('div', '', 'karte'); z.appendChild(el('p', text)); if (k) z.appendChild(k); m.replaceChildren(el('h1', titel), z); }
  function melden(was) {
    fetch(pfad + '/' + was, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}', credentials: 'omit' })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.fehler || ''); }); })
      .then(function () {
        if (was === 'weg') zeigen('Abbestellt', 'Sie bekommen von uns keine Erinnerungen mehr. Sie müssen nichts weiter tun.', knopf('War ein Versehen', 'zweit', function () { melden('doch'); }));
        else zeigen('Alles beim Alten', 'Wir erinnern Sie weiter, wenn etwas ansteht.', knopf('Doch abbestellen', 'zweit', function () { melden('weg'); }));
      })
      .catch(function (f) { zeigen('Das hat nicht geklappt', f.message || 'Bitte versuchen Sie es noch einmal oder rufen Sie uns an.', knopf('Noch einmal', '', function () { melden(was); })); });
  }
  function start() { if (document.visibilityState !== 'visible') return; document.removeEventListener('visibilitychange', start); melden('weg'); }
  if (navigator.webdriver) zeigen('Erinnerungen abbestellen', 'Möchten Sie keine Erinnerungen mehr bekommen?', knopf('Abbestellen', '', function () { melden('weg'); }));
  else { document.addEventListener('visibilitychange', start); start(); }
})();
