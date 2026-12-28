// Kalender: Hinweis zum gewählten Patienten unter „Termin vergeben“ (RegelnAnsicht::platz). Die Sätze kommen fertig vom Server.
(function () {
  'use strict';
  document.addEventListener('kal:patient', function (e) {
    var k = document.querySelector('[data-kal-regeln]'), s = e.detail && e.detail.regeln || [];
    if (!k) return;
    k.lastElementChild.textContent = s.join(' '); k.hidden = !s.length;
  });

  // ---- Erst- und Zweitbesuch, Versicherung (BesuchAnsicht): Die Auswahl zeigt nur passende Terminarten, vorgewählt aus der Antwort zum Patienten. Gesperrt ist nichts.
  var zeile = document.querySelector('[data-kal-filterzeile]'), kasten = document.querySelector('[data-kal-besuch]'), text = document.querySelector('[data-kal-wtext]');
  var selbst = zeile && zeile.hasAttribute('data-selbst'), eigen = '', abgelehnt = false;      // selbst = von Hand gewählt; eigen = die Wunschzeit, die von hier kommt; abgelehnt = „So bald wie möglich“ geklickt
  function wahl(name) { var x = zeile && zeile.querySelector('input[name="' + name + '"]:checked'); return x ? x.value : ''; }
  function setzen(name, wert) { Array.prototype.forEach.call(zeile.querySelectorAll('input[name="' + name + '"]'), function (x) { x.checked = x.value === wert; }); }
  function filtern() {
    var b = wahl('besuch'), v = wahl('vers');
    Array.prototype.forEach.call(document.querySelectorAll('.kal-arten > a[data-vers]'), function (a) {
      var fuer = a.getAttribute('data-vers').split(' ').filter(Boolean), art = a.getAttribute('data-besuch');
      var passt = (!b || !art || art === b) && (!v || !fuer.length || fuer.indexOf(v) >= 0 || (v === 'hzv' && fuer.indexOf('gesetzlich') >= 0));
      a.hidden = !passt && !a.classList.contains('on');
      var u = new URL(a.getAttribute('href'), location.href);
      [['besuch', b], ['vers', v]].forEach(function (x) { if (selbst && x[1]) u.searchParams.set(x[0], x[1]); else u.searchParams.delete(x[0]); });
      a.setAttribute('href', u.pathname + u.search);
    });
  }
  function wunsch(t) { eigen = t; text.value = t; var auf = text.closest('details'); if (auf && t) auf.open = true; text.dispatchEvent(new Event('input', { bubbles: true })); }
  if (zeile) { zeile.addEventListener('change', function () { selbst = true; filtern(); }); filtern(); }
  document.addEventListener('kal:patient', function (e) {
    var d = e.detail && e.detail.besuch;
    if (zeile && !selbst) { setzen('besuch', d && d.schon ? 'zweit' : ''); setzen('vers', d && zeile.querySelector('input[name="vers"][value="' + d.versicherung + '"]') ? d.versicherung : ''); filtern(); }
    if (!kasten) return;
    kasten.hidden = !d || !d.schon;
    var ab = d && d.wunsch || '', knopf = kasten.querySelector('button');
    kasten.querySelector('span').textContent = d ? d.satz + (ab ? ' Der nächste ist erst ab ' + d.ab + ' vorgesehen.' : '') : '';
    if (!e.detail) abgelehnt = false;
    if (abgelehnt) ab = '';
    knopf.hidden = !ab;
    // Späterer Beginn als Vorschlag: nur, wenn noch keine Zeit und kein anderer Wunsch gewählt ist
    if (!text || new URLSearchParams(location.search).get('beginn')) { knopf.hidden = true; return; }
    if (ab !== eigen && (text.value === '' || text.value === eigen)) wunsch(ab);
  });
  if (kasten && text) kasten.querySelector('button').addEventListener('click', function () { abgelehnt = true; wunsch(''); this.hidden = true; });
})();
