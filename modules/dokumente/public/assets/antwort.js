// Modul Dokumente: Faxen direkt am Dokument – Antworten auf dem Fax (Textfeld auf dem Seitenbild) und Empfängerwahl beim Senden.
// satz() rechnet Umbruch und Schriftgröße genau wie Antwort::setzen (PHP, dieselben Zeichenbreiten); ein Test vergleicht beide.
(function (welt) {
  'use strict';

  // ---- Rechnung (ohne Browser nutzbar) ----
  var normal = function (t, D) {
    t = String(t).replace(/\r\n?/g, '\n');
    if (t.normalize) t = t.normalize('NFC');
    t = Array.from(t).map(function (z) { return Object.prototype.hasOwnProperty.call(D.ersatz, z) ? D.ersatz[z] : z; }).join('');
    return t.replace(/ +\n/g, '\n').replace(/ {2,}/g, ' ').replace(/[ \n]+$/, '');
  };
  var breite = function (s, tab) { var n = 0; Array.from(s).forEach(function (z) { n += Object.prototype.hasOwnProperty.call(tab, z) ? tab[z] : 556; }); return n; };
  var umbruch = function (text, tab, max) {
    var o = [];
    text.split('\n').forEach(function (absatz) {
      var zeile = '';
      absatz.split(' ').forEach(function (wort) {
        if (zeile !== '' && breite(zeile + ' ' + wort, tab) <= max) { zeile += ' ' + wort; return; }
        if (zeile !== '') o.push(zeile);
        zeile = '';
        Array.from(wort).forEach(function (z) {
          if (zeile !== '' && breite(zeile + z, tab) > max) { o.push(zeile); zeile = ''; }
          zeile += z;
        });
      });
      o.push(zeile);
    });
    return o;
  };
  var satz = function (text, fuss, b, h, D) {
    var innen = b - 2 * D.rand, fs = D.fussschrift, fz = umbruch(fuss, D.normal, innen * 1000 / fs), g, tz, abstand, ganz;
    for (g = D.schrift[0]; ; g -= 0.5) {
      tz = umbruch(text, D.fett, innen * 1000 / g);
      abstand = g * D.zeile * 0.5;
      ganz = 2 * D.rand + tz.length * g * D.zeile + abstand + fz.length * fs * D.zeile;
      if (ganz <= h || g <= D.schrift[1]) break;
    }
    var o = [], ab = D.rand + tz.length * g * D.zeile + abstand;
    tz.forEach(function (z, i) { if (z !== '') o.push({t: z, x: D.rand, y: D.rand + i * g * D.zeile + g * 0.95, g: g, fett: true, b: breite(z, D.fett) * g / 1000}); });
    fz.forEach(function (z, i) { o.push({t: z, x: D.rand, y: ab + i * fs * D.zeile + fs * 0.95, g: fs, fett: false, b: breite(z, D.normal) * fs / 1000}); });
    return {passt: ganz <= h, groesse: g, hoehe: ganz, zeilen: o};
  };
  // Lücke: dieselbe Regel wie Antwort::LUECKE_MUSTER
  var LUECKE = /…|[._](?:[^\S\n]*[._])+|\[[^\[\]\n]{0,60}\]|<[^\S\n]*\p{L}[^<>\n]{0,60}>/u, XX = /(^|[^\p{L}\p{N}])([xX]{2,})(?![\p{L}\p{N}])/u;      // ohne Rückblick im Muster: ältere iPads kennen ihn nicht
  var lueckeStelle = function (t) {
    var m = LUECKE.exec(t), x = XX.exec(t), i = x ? x.index + x[1].length : -1;
    if (x && (!m || i < m.index)) return {i: i, t: x[2], text: x[2]};
    return m ? {i: m.index, t: m[0], text: /^[.\s…]+$/.test(m[0]) ? '…' : m[0]} : null;
  };
  var luecke = function (t) { return lueckeStelle(t) !== null; };
  if (typeof module !== 'undefined' && module.exports) { module.exports = {satz: satz, normal: normal, luecke: luecke, lueckeStelle: lueckeStelle}; return; }

  // ---- Empfänger: „ändern“, Suche im Telefonbuch (nur Einträge mit Faxnummer), Favoriten ----
  var buch = null, klein = function (t) { return String(t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); };
  document.querySelectorAll('[data-dk-empf]').forEach(function (e) {
    var wer = e.querySelector('[data-dk-empf-wer]'), felder = e.querySelector('[data-dk-empf-felder]'), name = e.querySelector('[data-dk-empf-fname]'), nr = e.querySelector('[data-dk-empf-fnr]'), liste = e.querySelector('[data-dk-empf-liste]');
    var paar = {name: name.value, nr: nr.value};       // zusammengehörender Name und Nummer: wer nur den Namen ändert, sendet nicht an die alte Nummer
    var nehmen = function (n, z) {
      name.value = n; nr.value = z; paar = {name: n, nr: z};
      wer.querySelector('[data-dk-empf-name]').textContent = n; wer.querySelector('[data-dk-empf-nr]').textContent = z;
      var h = wer.querySelector('[data-dk-empf-heim]'); if (h) h.hidden = h.dataset.dkEmpfHeim !== z;
      wer.hidden = false; felder.hidden = true; liste.hidden = true;
      e.dispatchEvent(new CustomEvent('dk-empf', {bubbles: true}));
    };
    e.dkNehmen = nehmen;
    var suchen = function () {
      var w = klein(name.value).split(/\s+/).filter(Boolean);
      liste.textContent = '';
      (buch || []).filter(function (c) { var t = klein(c.name) + ' ' + c.nummer; return w.every(function (x) { return t.indexOf(x) >= 0; }); }).slice(0, 8).forEach(function (c) {
        var li = document.createElement('li'), b = document.createElement('button'), s = document.createElement('small');
        b.type = 'button';
        // Symbol der Einrichtung und Stockwerk wie im Verzeichnis
        var stock = /^(UG|EG|[1-9])$/.test(c.zeichen || ''), sym = !stock && c.zeichen || c.symbol, n = document.createElement('span');
        if (sym && window.Praxisherz) { var i = document.createElement('span'); i.className = 'dk-ksym'; i.appendChild(window.Praxisherz.symbol(sym)); n.appendChild(i); }
        if (stock) { var m = document.createElement('span'); m.className = 'vz-ziffer'; m.textContent = c.zeichen; n.appendChild(m); }
        n.appendChild(document.createTextNode(c.name)); b.appendChild(n); s.textContent = c.nummer; b.appendChild(s);
        b.addEventListener('click', function () { nehmen(c.name, c.nummer); });
        li.appendChild(b); liste.appendChild(li);
      });
      liste.hidden = !liste.firstChild;
    };
    var laden = function () {
      if (buch) { suchen(); return; }
      fetch(e.dataset.dkEmpf, {credentials: 'same-origin', headers: {Accept: 'application/json'}}).then(function (r) { return r.ok ? r.json() : {}; }).then(function (j) { buch = j.kontakte || []; if (document.activeElement === name) suchen(); }).catch(function () { /* von Hand geht immer */ });
    };
    e.querySelector('[data-dk-empf-aendern]').addEventListener('click', function () { wer.hidden = true; felder.hidden = false; name.focus(); name.select(); });
    name.addEventListener('focus', laden);
    name.addEventListener('input', function () {
      if (paar.nr !== '' && nr.value === paar.nr && name.value.trim() !== paar.name) { nr.value = ''; nr.placeholder = 'Nummer des neuen Empfängers'; }
      else if (paar.nr !== '' && nr.value === '' && name.value.trim() === paar.name) nr.value = paar.nr;
      suchen();
    });
    nr.addEventListener('input', function () {
      // Steht die getippte Nummer im Telefonbuch, gilt der Name von dort
      var z = nr.value.replace(/\D/g, ''), c = z.length > 5 && (buch || []).filter(function (x) { return x.nummer.replace(/\D/g, '') === z; })[0];
      if (c) { name.value = c.name; liste.hidden = true; }
    });
    name.addEventListener('keydown', function (x) {
      if (x.key === 'Enter') { x.preventDefault(); var b = !liste.hidden && liste.querySelector('button'); if (b) b.click(); else nr.focus(); }
      if (x.key === 'Escape' && !liste.hidden) { x.stopPropagation(); liste.hidden = true; }
    });
    // Nach einer Fehlermeldung hat core.js die Eingaben wieder eingetragen: zeigen, wohin es wirklich geht, nicht die Vorwahl der Seite
    if (name.hasAttribute('data-wieder') || nr.hasAttribute('data-wieder')) { wer.hidden = true; felder.hidden = false; }
    var form = e.closest('form');
    form.querySelectorAll('[data-dk-empf-wahl]').forEach(function (b) { b.addEventListener('click', function () { nehmen(b.dataset.name, b.dataset.nr); }); });
    // Versteckte Pflichtfelder könnten das Absenden still blockieren: vor dem Prüfen sichtbar machen
    nr.addEventListener('invalid', function () { wer.hidden = true; felder.hidden = false; });
    // „Senden“: der zweite Klick bewirkt nichts (der Server sendet dasselbe Formular ohnehin nur einmal)
    if (form.hasAttribute('data-dk-senden')) form.addEventListener('submit', function (x) { if (form.dataset.weg) { x.preventDefault(); return; } form.dataset.weg = '1'; });
  });

  // ---- Antworten auf dem Fax ----
  var quelle = document.getElementById('dk-antwort-daten');
  if (!quelle) return;
  var D = JSON.parse(quelle.textContent), NS = 'http://www.w3.org/2000/svg';
  var $ = function (s) { return document.querySelector(s); };
  var form = $('[data-dk-af-form]'), eigene = $('[data-dk-af-eigene]'), fehler = $('[data-dk-af-fehler]'), hinweis = $('[data-dk-af-hinweis]'), knopf = $('[data-dk-af-senden]'), handfeld = $('[data-dk-af-handfeld]');
  var merker = 'dk-antwort-' + D.id;
  var gemerkt = null, bereit = false, fertig = false;
  try { gemerkt = JSON.parse(sessionStorage.getItem(merker) || 'null'); } catch (e) { gemerkt = null; }
  if (!gemerkt || typeof gemerkt !== 'object' || typeof gemerkt.text !== 'string') gemerkt = null;

  var el = function (tag, klasse, attr) { var x = document.createElement(tag); x.className = klasse; Object.keys(attr || {}).forEach(function (n) { x.setAttribute(n, attr[n]); }); return x; };
  var feld = el('div', 'dk-af'), griff = el('button', 'dk-af-griff', {type: 'button', title: 'Ziehen verschiebt das Feld (oder Pfeiltasten, mit Umschalt schneller)'});
  var ecke = el('button', 'dk-af-ecke', {type: 'button', title: 'Ziehen ändert die Größe (oder Pfeiltasten)', 'aria-label': 'Größe des Textfelds ändern'});
  var text = el('textarea', 'dk-af-text', {'aria-label': 'Ihre Antwort', placeholder: 'Antwort schreiben …', maxlength: D.max, spellcheck: 'true', lang: 'de'});
  var bild = document.createElementNS(NS, 'svg');
  griff.textContent = 'Ihre Antwort · verschieben';
  bild.setAttribute('class', 'dk-af-satz');
  bild.setAttribute('aria-hidden', 'true');
  feld.appendChild(bild); feld.appendChild(griff); feld.appendChild(ecke);
  text.value = gemerkt !== null ? gemerkt.text : (D.alt && D.alt.text) || '';

  // Größe einer Seite auf dem gesendeten Blatt (Punkte); ohne Angabe des Servers aus dem Seitenbild
  var blatt = function (b, h) { var f = Math.min(D.a4[0] / Math.min(b, h), D.a4[1] / Math.max(b, h)); return {b: b * f, h: h * f, feld: null}; };
  var seite = function (s) {
    if (s === 0) return {b: D.a4[0], h: D.a4[1], feld: null};
    if (D.seiten[s]) return D.seiten[s];
    var i = $('[data-dk-af-seite="' + s + '"] img');
    return i && i.naturalWidth ? blatt(i.naturalWidth, i.naturalHeight) : blatt(D.a4[0], D.a4[1]);
  };
  var zahl = Object.keys(D.seiten).length ? document.querySelectorAll('[data-dk-af-hierher]').length : 0;
  var L = {seite: 1, x: 0, y: 0, w: 0, h: 0}, grenze = 0, vonHand = false, verschoben = false, eigen = false, faxLage = null;
  // Der ganze Stand (Text, Lage, Empfänger, Akte) bleibt in diesem Tab: Für die Akte wird oben oft erst der Patient bestätigt, das lädt die Seite neu.
  // „Der Patient stimmt“ gehört nicht dazu, es gilt nur für den gerade gezeigten Patienten.
  var wahl = function (n) { var r = form.querySelector('input[name=' + n + ']:checked'); return r ? r.value : ''; };
  // Heim des Patienten: Nach einem Wechsel des Patienten gilt das gemerkte Heim des vorigen nicht mehr
  var heimNr = function () { var h = form.querySelector('[data-dk-empf-heim]'); return h ? h.dataset.dkEmpfHeim : ''; };
  var merken = function () {
    if (!bereit || fertig) return;
    var w = form.querySelector('[data-dk-empf-felder]');
    try {
      sessionStorage.setItem(merker, JSON.stringify({text: text.value, eigen: eigen, L: L, grenze: grenze, vonHand: vonHand, verschoben: verschoben, nur: form.elements.nur.checked, akte: wahl('akte'),
        erledigt: form.elements.erledigt ? form.elements.erledigt.checked : null, name: form.elements.name.value, nummer: form.elements.nummer.value, offen: !w.hidden, heim: heimNr()}));
    } catch (e) { /* dann eben nicht */ }
  };
  var vergessen = function () { fertig = true; try { sessionStorage.removeItem(merker); } catch (e) { /* nichts gemerkt */ } };
  var klemmen = function () {
    var S = seite(L.seite);
    L.w = Math.min(1, Math.max(D.min[0] / S.b, L.w)); L.h = Math.min(1, Math.max(D.min[1] / S.h, L.h));
    L.x = Math.min(1 - L.w, Math.max(0, L.x)); L.y = Math.min(1 - L.h, Math.max(0, L.y));
  };
  var passtSchrift = function () {
    // Hat der Browser dieselben Zeichenbreiten, liegt die Schreibmarke genau auf dem Ergebnis; sonst zeigt das Feld beim Tippen seinen eigenen Text.
    var c = document.createElement('canvas').getContext('2d'), probe = 'Medikation unverändert, 5 mg täglich';
    c.font = 'bold 200px Helvetica, Arial, "Liberation Sans", sans-serif';
    return Math.abs(c.measureText(probe).width / 200 * 1000 / breite(probe, D.fett) - 1) < 0.004;
  };
  feld.classList.toggle('dk-af-gleich', passtSchrift());

  var schreiben = function (ziel, zeilen) {
    while (ziel.firstChild) ziel.removeChild(ziel.firstChild);
    zeilen.forEach(function (z) {
      var t = document.createElementNS(NS, 'text');
      t.setAttribute('x', z.x); t.setAttribute('y', z.y); t.setAttribute('font-size', z.g);
      if (z.fett) { t.setAttribute('font-weight', 'bold'); t.setAttribute('class', 'dk-af-t'); }
      if (z.t.length > 1) t.setAttribute('textLength', z.b.toFixed(2));
      t.textContent = z.t;
      ziel.appendChild(t);
    });
  };
  var zustand = {passt: true};
  // Liegt der Text auf Gedrucktem? Gerechnet aus dem Seitenbild (ein Bildpunkt je Punkt des Blatts), nur unter den geschriebenen Zeilen.
  var bilder = {}, verdeckt = function (S, zeilen) {
    var i = $('[data-dk-af-seite="' + L.seite + '"] img');
    if (!i || !i.complete || !i.naturalWidth) return false;
    var b = Math.round(S.b), h = Math.round(S.h), B = bilder[L.seite];
    if (!B) {
      try {
        var c = document.createElement('canvas'); c.width = b; c.height = h;
        var x = c.getContext('2d', {willReadFrequently: true}); x.imageSmoothingQuality = 'high'; x.drawImage(i, 0, 0, b, h);
        B = bilder[L.seite] = x.getImageData(0, 0, b, h).data;
      } catch (e) { return false; }
    }
    var n = 0;
    zeilen.forEach(function (z) {
      var x0 = Math.max(0, Math.round(L.x * S.b + z.x - 1)), x1 = Math.min(b, Math.round(L.x * S.b + z.x + z.b + 1)), y0 = Math.max(0, Math.round(L.y * S.h + z.y - z.g * 0.8)), y1 = Math.min(h, Math.round(L.y * S.h + z.y + z.g * 0.25));
      for (var y = y0; y < y1; y++) for (var x = x0; x < x1; x++) if (B[(y * b + x) * 4] < 150) n++;
    });
    return n > 10;
  };
  var zeichnen = function () {
    var S = seite(L.seite), t = normal(text.value, D), eigener = L.seite === 0;
    if (!vonHand && !eigener) {
      // Solange niemand an der Ecke gezogen hat, wächst das Feld mit dem Text bis zum Ende des leeren Bereichs
      var braucht = satz(t, D.fuss, L.w * S.b, 1e9, D).hoehe + 2;
      L.h = Math.min(Math.max(D.hoch, braucht), grenze * S.h) / S.h;
      L.y = Math.min(L.y, 1 - L.h);
    }
    feld.style.left = L.x * 100 + '%'; feld.style.top = L.y * 100 + '%'; feld.style.width = L.w * 100 + '%'; feld.style.height = L.h * 100 + '%';
    var b = L.w * S.b, h = L.h * S.h, s = satz(t, D.fuss, b, h, D), k = feld.getBoundingClientRect().width / b;
    bild.setAttribute('viewBox', '0 0 ' + b + ' ' + h);
    schreiben(bild, s.zeilen);
    if (text.parentNode === feld) { text.style.fontSize = s.groesse * k + 'px'; text.style.padding = D.rand * k + 'px'; }
    zustand = s;
    feld.classList.toggle('dk-af-voll', !s.passt);
    var deckt = !eigener && verdeckt(S, s.zeilen), leer = D.seiten[L.seite] && D.seiten[L.seite].feld;
    var platz = eigener ? 'Die Antwort steht auf einer eigenen Seite vor dem Fax.' : (deckt ? 'Ihr Text liegt auf Gedrucktem. Bitte das Feld auf eine freie Stelle schieben.'
      : (verschoben ? 'Der Text liegt auf freier Fläche.' : (leer ? 'Das Feld liegt im größten leeren Bereich.' : 'Auf dieser Seite ist wenig Platz: Bitte prüfen, dass nichts überschrieben wird.')));
    var offen = lueckeStelle(t);
    feld.classList.toggle('dk-af-deckt', deckt);
    hinweis.textContent = !s.passt ? (eigener ? 'Der Text ist zu lang für eine Seite. Bitte kürzen.' : 'Der Text passt nicht in das Feld. Bitte das Feld größer ziehen, kürzen oder „Eigene Seite davor“ wählen.')
      : (offen ? 'Im Text steht noch „' + offen.text + '“. Bitte die fehlende Angabe eintragen.' + (deckt ? ' ' + platz : '') : platz + (t === '' ? ' Text tippen oder einen Baustein wählen:' : ''));
    hinweis.classList.toggle('dk-af-warnung', !s.passt || !!offen || deckt);
  };
  var legen = function (s, rollen) {
    eigen = s === 0;
    var P = seite(s), f = P.feld;
    eigene.hidden = !eigen;
    if (eigen) { L = {seite: 0, x: D.eigen.x, y: D.eigen.y, w: D.eigen.w, h: D.eigen.h}; }
    else {
      L = f ? {seite: s, x: f.x, y: f.y, w: f.w, h: Math.min(f.h, D.hoch / P.h)} : {seite: s, x: 0.1, y: 0.72, w: 0.8, h: D.hoch / P.h};
      grenze = f ? f.h : 0.26;
      vonHand = verschoben = false;
      faxLage = null;
    }
    ablegen(rollen);
  };
  var ablegen = function (rollen) {
    var ziel = $('[data-dk-af-seite="' + L.seite + '"]');
    ziel.appendChild(feld);
    feld.classList.toggle('dk-af-fest', eigen);
    griff.hidden = ecke.hidden = eigen;
    form.querySelector('input[name=wo][value=' + (eigen ? 'eigen' : 'fax') + ']').checked = true;
    var nur = $('[data-dk-af-nur]');
    nur.hidden = !eigen && document.querySelectorAll('[data-dk-af-hierher]').length < 2;
    $('[data-dk-af-nurtext]').textContent = eigen ? 'Nur die Antwort senden, ohne das Fax' : 'Nur die beantwortete Seite senden';
    klemmen();
    zeichnen();
    merken();
    if (rollen) feld.scrollIntoView({block: 'center'});
  };

  // Eigene Seite: Kopf wie auf dem gesendeten Blatt
  var kopfbild = document.createElementNS(NS, 'svg');
  kopfbild.setAttribute('class', 'dk-af-kopfbild'); kopfbild.setAttribute('viewBox', '0 0 ' + D.a4[0] + ' ' + D.a4[1]); kopfbild.setAttribute('aria-hidden', 'true');
  schreiben(kopfbild, D.kopf);
  $('[data-dk-af-seite="0"]').appendChild(kopfbild);

  // Am Handy ist die Schrift auf dem Blatt zum Tippen zu klein: Dort steht das Textfeld in der Karte, das Feld auf dem Fax zeigt das Ergebnis.
  var schmal = window.matchMedia('(max-width: 760px)');
  var einrichten = function () {
    var hatte = document.activeElement === text;
    if (schmal.matches) { handfeld.appendChild(text); text.style.fontSize = ''; text.style.padding = ''; text.rows = 4; } else feld.insertBefore(text, griff);
    feld.classList.toggle('dk-af-zeigt', schmal.matches);
    zeichnen();
    if (hatte) text.focus();
  };

  // Start: nach einem Fehlversuch die frühere Lage, sonst der größte leere Bereich der ersten passenden Seite, sonst die eigene Seite
  var erste = Object.keys(D.seiten).map(Number).sort(function (a, b) { return a - b; }).filter(function (s) { return D.seiten[s].feld; })[0];
  var gab = gemerkt && (gemerkt.eigen || (gemerkt.L && gemerkt.L.seite > 0 && $('[data-dk-af-seite="' + Number(gemerkt.L.seite) + '"]')));
  if (gab) {
    if (gemerkt.eigen) legen(0);
    else { legen(Number(gemerkt.L.seite)); L = {seite: Number(gemerkt.L.seite), x: gemerkt.L.x, y: gemerkt.L.y, w: gemerkt.L.w, h: gemerkt.L.h}; grenze = gemerkt.grenze; vonHand = gemerkt.vonHand; verschoben = gemerkt.verschoben; ablegen(); }
  } else if (D.alt && D.alt.eigene) legen(0);
  else if (D.alt && D.alt.seite) { legen(D.alt.seite); L = {seite: D.alt.seite, x: D.alt.x, y: D.alt.y, w: D.alt.w, h: D.alt.h}; vonHand = verschoben = true; ablegen(); }
  else legen(erste || 0);
  if (gemerkt ? gemerkt.nur : D.alt && D.alt.nur) form.elements.nur.checked = true;
  if (gemerkt) {
    var alteAkte = form.querySelector('input[name=akte][value="' + (/^[a-z]*$/.test(gemerkt.akte) ? gemerkt.akte : '') + '"]'), E = form.querySelector('[data-dk-empf]');
    if (alteAkte) alteAkte.checked = true;
    if (form.elements.erledigt && typeof gemerkt.erledigt === 'boolean') form.elements.erledigt.checked = gemerkt.erledigt;
    if (gemerkt.heim && gemerkt.nummer === gemerkt.heim && gemerkt.heim !== heimNr()) { /* Vorwahl der Seite behalten */ }
    else if (gemerkt.nummer && !gemerkt.offen) E.dkNehmen(gemerkt.name, gemerkt.nummer);
    else if (gemerkt.offen) { E.querySelector('[data-dk-empf-wer]').hidden = true; E.querySelector('[data-dk-empf-felder]').hidden = false; form.elements.name.value = gemerkt.name; form.elements.nummer.value = gemerkt.nummer; }
  }
  bereit = true;
  form.addEventListener('input', merken);
  form.addEventListener('change', merken);
  form.addEventListener('dk-empf', merken);
  einrichten();
  if (schmal.addEventListener) schmal.addEventListener('change', einrichten);
  if (window.ResizeObserver) new ResizeObserver(function () { zeichnen(); }).observe($('[data-dk-af-seiten]'));
  document.querySelectorAll('[data-dk-af-seite] img').forEach(function (i) { i.addEventListener('load', function () { bilder = {}; zeichnen(); }); });
  if (!schmal.matches) text.focus({preventScroll: true});

  // Verschieben und Größe: Maus, Finger, Stift und Tastatur
  var ziehen = function (knopf, groesse) {
    var von = null;
    knopf.addEventListener('pointerdown', function (e) {
      if (e.button) return;
      e.preventDefault();
      knopf.focus({preventScroll: true});
      try { knopf.setPointerCapture(e.pointerId); } catch (x) { /* ohne Capture geht es auf dem Knopf weiter */ }
      var r = feld.parentNode.getBoundingClientRect();
      von = {id: e.pointerId, px: e.clientX, py: e.clientY, b: r.width, h: r.height, L: {x: L.x, y: L.y, w: L.w, h: L.h}};
    });
    knopf.addEventListener('pointermove', function (e) {
      if (!von || e.pointerId !== von.id) return;
      var dx = (e.clientX - von.px) / von.b, dy = (e.clientY - von.py) / von.h;
      if (groesse) { L.w = Math.min(von.L.w + dx, 1 - L.x); L.h = Math.min(von.L.h + dy, 1 - L.y); vonHand = true; } else { L.x = von.L.x + dx; L.y = von.L.y + dy; grenze = 1; }
      verschoben = true;
      klemmen(); zeichnen();
    });
    ['pointerup', 'pointercancel', 'lostpointercapture'].forEach(function (n) { knopf.addEventListener(n, function () { if (von) merken(); von = null; }); });
    knopf.addEventListener('keydown', function (e) {
      var d = {ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1]}[e.key];
      if (!d) return;
      e.preventDefault(); e.stopPropagation();
      var S = seite(L.seite), n = e.shiftKey ? 24 : 4;
      if (groesse) { L.w = Math.min(L.w + d[0] * n / S.b, 1 - L.x); L.h = Math.min(L.h + d[1] * n / S.h, 1 - L.y); vonHand = true; } else { L.x += d[0] * n / S.b; L.y += d[1] * n / S.h; grenze = 1; }
      verschoben = true;
      klemmen(); zeichnen(); merken();
    });
  };
  ziehen(griff, false);
  ziehen(ecke, true);

  form.querySelectorAll('input[name=wo]').forEach(function (r) {
    r.addEventListener('change', function () {
      if (r.value === 'eigen') { faxLage = {L: L, grenze: grenze, vonHand: vonHand, verschoben: verschoben}; var f = faxLage; legen(0, true); faxLage = f; }
      else if (faxLage) { L = faxLage.L; grenze = faxLage.grenze; vonHand = faxLage.vonHand; verschoben = faxLage.verschoben; eigen = false; eigene.hidden = true; ablegen(true); }
      else legen(erste || 1, true);
    });
  });
  document.querySelectorAll('[data-dk-af-hierher]').forEach(function (b) { b.addEventListener('click', function () { legen(Number(b.dataset.dkAfHierher), true); if (!schmal.matches) text.focus({preventScroll: true}); }); });

  // Text, Bausteine und Vorschläge der KI: sie füllen nur das Feld, gesendet wird nie von selbst
  var letzter = null;
  var lueckeWaehlen = function () { var l = lueckeStelle(text.value); if (!l) return; text.focus(); text.setSelectionRange(l.i, l.i + l.t.length); };
  var melden = function (t) { fehler.textContent = t; fehler.hidden = !t; if (t) fehler.scrollIntoView({block: 'nearest'}); };
  text.addEventListener('input', function () { zeichnen(); merken(); if (!fehler.hidden) melden(''); });
  text.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); knopf.focus(); } });
  document.addEventListener('click', function (e) {
    var c = e.target.closest ? e.target.closest('[data-dk-af-text]') : null;
    if (!c) return;
    var neu = c.dataset.dkAfText;
    text.value = text.value.trim() === '' || text.value === letzter ? neu : text.value.replace(/\s+$/, '') + '\n' + neu;
    letzter = text.value.trim() === neu ? neu : null;
    zeichnen(); merken(); melden('');
    text.focus({preventScroll: true});
    if (luecke(text.value)) lueckeWaehlen(); else text.setSelectionRange(text.value.length, text.value.length);
  });

  var kiKnopf = $('[data-dk-af-kiknopf]'), kiStand = $('[data-dk-af-kistand]');
  var post = function (url, daten) {
    return fetch(url, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': D.csrf}, body: JSON.stringify(daten)})
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return {ok: r.ok, d: j}; }); });
  };
  if (kiKnopf) {
    var kiEnde = function (t) { kiStand.textContent = t; kiKnopf.disabled = false; };
    var kiFragen = function (neu, seit) {
      post(D.ki, {id: D.id, neu: neu}).then(function (a) {
        if (!a.ok) { kiEnde(a.d.error || 'Die KI ist gerade nicht erreichbar.'); return; }
        if (a.d.stand === 'laeuft') { if (Date.now() - seit > 120000) kiEnde('Die KI ist gerade beschäftigt. Bitte später noch einmal versuchen.'); else setTimeout(function () { kiFragen(false, seit); }, 1500); return; }
        if (a.d.stand !== 'ok') { kiEnde(a.d.meldung || 'Die KI hat keinen Vorschlag geliefert.'); return; }
        var ziel = $('[data-dk-af-kichips]');
        ziel.textContent = '';
        a.d.liste.forEach(function (v) { var b = el('button', 'vg-chip dk-ki-chip', {type: 'button', title: v.text, 'data-dk-af-text': v.text}); b.textContent = v.titel; ziel.appendChild(b); });
        kiKnopf.textContent = 'Andere Vorschläge';
        kiEnde('');
      }).catch(function () { kiEnde('Keine Verbindung. Bitte noch einmal versuchen.'); });
    };
    kiKnopf.addEventListener('click', function () { kiKnopf.disabled = true; kiStand.textContent = 'Die KI liest das Fax … Sie können schon schreiben.'; kiFragen(true, Date.now()); });
  }

  // Senden: Fehler stehen neben dem Knopf, der Text bleibt; derselbe Schlüssel sendet nie zweimal
  var erledigt = form.elements.erledigt, unterwegs = false;
  var beschriften = function () { $('[data-dk-af-sendetext]').textContent = erledigt && erledigt.checked ? 'Zurückfaxen und erledigt' : 'Zurückfaxen'; };
  if (erledigt) { erledigt.addEventListener('change', beschriften); beschriften(); }
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (unterwegs) return;
    var t = normal(text.value, D);
    if (t.trim() === '') { melden('Bitte zuerst die Antwort schreiben.'); text.focus(); return; }
    if (luecke(t)) { melden('Im Text steht noch „' + lueckeStelle(t).text + '“. Bitte die fehlende Angabe eintragen oder die Stelle löschen.'); lueckeWaehlen(); return; }
    if (!zustand.passt) { melden(hinweis.textContent); return; }
    var ziel = form.elements.nummer;
    if (ziel.value.trim() === '') { melden('Bitte den Empfänger aus der Liste wählen oder seine Faxnummer eintragen.'); form.querySelector('[data-dk-empf-felder]').hidden = false; form.querySelector('[data-dk-empf-wer]').hidden = true; ziel.focus(); return; }
    unterwegs = true; knopf.disabled = true; knopf.setAttribute('aria-busy', 'true'); melden('');
    var frei = function (m) { unterwegs = false; knopf.disabled = false; knopf.removeAttribute('aria-busy'); melden(m); };
    post(D.senden, {id: D.id, schluessel: D.schluessel, text: t, eigene: eigen, seite: L.seite, x: L.x, y: L.y, w: L.w, h: L.h, nur: form.elements.nur.checked, akte: wahl('akte'),
      trotzdem: !!(form.elements.trotzdem && form.elements.trotzdem.checked), erledigt: !!(erledigt && erledigt.checked), name: form.elements.name.value, nummer: form.elements.nummer.value,
      fuer: form.elements.fuer ? form.elements.fuer.value : ''}).then(function (a) {
      if (!a.ok) { frei(a.d.error || 'Senden nicht möglich. Bitte noch einmal versuchen.'); return; }
      vergessen();
      location.href = D.ziel + (D.ziel.indexOf('?') < 0 ? '?' : '&') + 'ok=antwort-gesendet';
    }).catch(function () { frei('Keine Verbindung zu Praxisherz. Bitte noch einmal auf „Zurückfaxen“ drücken – gesendet wird trotzdem nur einmal.'); });
  });
  $('[data-dk-af-abbrechen]').addEventListener('click', vergessen);
})(this);
