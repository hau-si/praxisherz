// Kalender: Suche „Worum geht es?“ auf „Termin vergeben“. Gesucht wird im Browser; die KI fragt nur ein Knopf, und nur, wenn die Praxis sie eingeschaltet hat.
(function () {
  'use strict';
  // ---- Wortsuche: gleich wie auf der Homepage (modules/homepage/wordpress/praxisherz-hinweise/anfrage.js, Test tests/anlass.php) ----
  var FUELL = ' ich hab habe haben hat bin ist sind war was mein meine meinen meiner der die das den dem des ein eine einen einer und oder mit im in am an auf bei beim seit sehr mir mich es mag ';
  var OHNE = ' etwas anderes akutes kleine ';     // Wörter aus Namen von Anlässen, die nichts sagen
  function norm(s) {
    s = String(s || '').toLowerCase().replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss');
    if (s.normalize) s = s.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    return s.replace(/[^a-z0-9]+/g, ' ').trim();
  }
  function worte(s) { return norm(s).split(' ').filter(function (w) { return w !== '' && FUELL.indexOf(' ' + w + ' ') < 0; }); }
  /** Höchstens ein Tippfehler: ein Buchstabe falsch, zu viel, zu wenig oder zwei vertauscht. */
  function fastGleich(a, b) {
    if (Math.abs(a.length - b.length) > 1) return false;
    var i = 0, x = a.length - 1, y = b.length - 1;
    while (i <= x && i <= y && a[i] === b[i]) i++;
    while (x >= i && y >= i && a[x] === b[y]) { x--; y--; }
    if (x - i <= 0 && y - i <= 0) return true;
    return x - i === 1 && y - i === 1 && a[i] === b[y] && a[x] === b[i];
  }
  /** Punkte, wie gut das getippte Wort e zum Schlagwort w passt (0 = gar nicht). streng: Notfall- und Krisenwörter, die nicht schon bei „sch…“ kommen sollen. */
  function passt(e, w, streng) {
    if (e === w) return 6;
    if (w.length < 4) return 0;                                                          // kurze Wörter (Ohr, Arm) nur ganz
    if (e.length > w.length && w.length >= 5 && e.slice(-w.length) === w) return 5;      // Reizhusten
    if (w.length >= 5 && e.indexOf(w) === 0) return 4;                                   // Brustschmerzen
    if (!streng && e.length >= 6 && w.slice(-e.length) === e) return 3;                  // Ausschlag (Hautausschlag)
    if (e.length >= (streng ? 7 : 3) && w.indexOf(e) === 0) return 4;                    // noch beim Tippen
    if (e.length >= 6 && w.length >= 6 && fastGleich(e, w)) return 2;
    return 0;
  }
  /** Punkte für einen Eintrag der Liste: Jedes seiner Wörter muss vorkommen. Zusammen- und getrennt Geschriebenes gilt gleich („brust schmerzen“). */
  function treffer(getippt, eintrag, streng) {
    var soll = worte(eintrag), punkte = soll.length ? 9 : 0;
    soll.forEach(function (w) {
      var best = 0;
      getippt.forEach(function (e, i) {
        best = Math.max(best, passt(e, w, streng), i > 0 ? passt(getippt[i - 1] + e, w, streng) : 0);
      });
      punkte = Math.min(punkte, best);
    });
    return punkte;
  }
  // ---- Ende der gemeinsamen Wortsuche ----
  /** Die passendsten Anlässe, höchstens sechs. */
  function finden(text, liste) {
    var g = worte(text), o = [];
    if (norm(text).replace(/ /g, '').length < 3) return o;
    liste.forEach(function (a, i) {
      var p = 0;
      worte(a.name).filter(function (w) { return OHNE.indexOf(' ' + w + ' ') < 0; }).forEach(function (w) { p = Math.max(p, treffer(g, w, false)); });
      a.woerter.forEach(function (w) { p = Math.max(p, treffer(g, w, false)); });
      if (p) o.push({p: p, i: i, a: a});
    });
    return o.sort(function (x, y) { return y.p - x.p || x.i - y.i; }).slice(0, 6).map(function (x) { return x.a; });
  }
  if (typeof module === 'object' && module.exports) { module.exports = {finden: finden, norm: norm}; return; }

  function neu(was, text, klasse) { var e = document.createElement(was); if (text) e.textContent = text; if (klasse) e.className = klasse; return e; }
  var kasten = document.querySelector('[data-kal-anlass-suche]');
  if (kasten) (function () {
    var feld = kasten.querySelector('input'), aus = kasten.querySelector('.kal-suche-aus'), liste = JSON.parse(kasten.querySelector('script').textContent), ziel = kasten.getAttribute('data-ki'), job = '', lauf = 0;
    function links(treffer) {
      var u = neu('div', '', 'kal-suche-treffer');
      treffer.forEach(function (a) { var l = neu('a'); l.href = a.link; l.append(neu('strong', a.name), neu('small', a.dazu)); u.appendChild(l); });
      return u;
    }
    function ki(daten) { return fetch(ziel, { method: 'POST', credentials: 'same-origin', headers: { 'X-Praxisherz-Csrf': kasten.getAttribute('data-csrf') }, body: new URLSearchParams(daten) }).then(function (r) { return r.json(); }); }
    function abbrechen() { ++lauf; if (job) ki({ schritt: 'weg', job: job }).catch(function () {}); job = ''; }
    function sagen(text) { aus.replaceChildren(neu('p', text, 'muted')); aus.hidden = false; }
    function fragen() {
      abbrechen();
      var nr = lauf, seit = Date.now(), warten = +kasten.getAttribute('data-warten') || 20, zeile = neu('p', '', 'kal-suche-wartet'), uhr = neu('span', 'Die KI sucht …'), weg = neu('button', 'Überspringen', 'secondary small');
      weg.type = 'button'; weg.addEventListener('click', function () { abbrechen(); sagen('Bitte unten Terminart und Anlass wählen.'); });
      zeile.append(uhr, weg); aus.replaceChildren(zeile); aus.setAttribute('aria-busy', 'true');
      function ende(tun) { if (nr !== lauf) return; job = ''; aus.removeAttribute('aria-busy'); tun(); }
      function schau() {
        if (nr !== lauf) return;
        var s = Math.round((Date.now() - seit) / 1000);
        uhr.textContent = 'Die KI sucht, noch höchstens ' + Math.max(1, warten - s) + ' Sekunden.';
        if (s >= warten) { abbrechen(); aus.removeAttribute('aria-busy'); sagen('Die KI hat zu lange gebraucht. Bitte unten Terminart und Anlass wählen.'); return; }
        ki({ schritt: 'stand', job: job }).then(function (d) {
          if (nr !== lauf) return;
          if (d.stand === 'wartet') { setTimeout(schau, 1000); return; }
          ende(function () {
            var t = (d.ids || []).map(function (i) { return liste.find(function (a) { return a.id === i; }); }).filter(Boolean);
            if (!t.length) { sagen(d.text || d.error || 'Auch die KI fand nichts Passendes. Bitte unten wählen.'); return; }
            aus.replaceChildren(neu('p', 'Vorschlag der KI, bitte prüfen:', 'muted'), links(t));
          });
        }).catch(function () { ende(function () { sagen('Die KI antwortet gerade nicht. Bitte unten wählen.'); }); });
      }
      ki({ schritt: 'fragen', text: feld.value }).then(function (d) {
        if (nr !== lauf) { if (d.job) ki({ schritt: 'weg', job: d.job }).catch(function () {}); return; }
        if (!d.job) { ende(function () { sagen(d.error || 'Die KI antwortet gerade nicht.'); }); return; }
        job = d.job; schau();
      }).catch(function () { ende(function () { sagen('Die KI antwortet gerade nicht. Bitte unten wählen.'); }); });
    }
    feld.addEventListener('input', function () {
      abbrechen(); aus.removeAttribute('aria-busy');
      var t = finden(feld.value, liste);
      aus.hidden = norm(feld.value).length < 3;
      if (t.length) { aus.replaceChildren(links(t)); return; }
      aus.replaceChildren(neu('p', 'Dazu steht nichts in der Liste. Bitte unten wählen.', 'muted'));
      if (ziel && norm(feld.value).length > 2) { var b = neu('button', 'Mit KI suchen', 'secondary small'); b.type = 'button'; b.title = 'Bitte keinen Namen eintippen'; b.addEventListener('click', fragen); aus.appendChild(b); }
    });
    feld.addEventListener('keydown', function (e) { var a = aus.querySelector('a'); if (e.key === 'Enter') { e.preventDefault(); if (a && !aus.hidden) a.click(); else if (ziel && !job && aus.querySelector('button')) aus.querySelector('button').click(); } });
  })();
  // Ein Anlass mit eigener Dauer oder Fragebogen: Die freien Zeiten sind andere, deshalb kommt die Seite neu
  document.addEventListener('change', function (e) { var z = e.target.getAttribute && e.target.getAttribute('data-kal-neu'); if (z) location.assign(z); });
})();
