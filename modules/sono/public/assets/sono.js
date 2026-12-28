/*
 * Modul Sono: Start aus T2med (#launch=…), Suche in der Liste, Befund zusammenklicken (speichert von selbst; der Text entsteht auf dem Server),
 * Bilder fürs PDF wählen, Großansicht mit Vergleich, Geräteprofil einlesen, alte Bilderordner übernehmen.
 */
(function () {
  'use strict';
  var meta = document.querySelector('meta[name="praxisherz-csrf"]');
  var csrf = meta ? meta.content : '';
  var basis = '/sono';
  var el = function (tag, klasse, text) { var e = document.createElement(tag); if (klasse) e.className = klasse; if (text != null) e.textContent = text; return e; };
  var melden = function (text, ok, bei) { if (window.Praxisherz && window.Praxisherz.meldung) window.Praxisherz.meldung(text, !!ok, bei); };
  function senden(pfad, koerper, kopf) {
    var h = {'X-Praxisherz-Csrf': csrf};
    Object.keys(kopf || {}).forEach(function (k) { h[k] = kopf[k]; });
    if (typeof koerper === 'string') h['Content-Type'] = 'application/json';
    else if (koerper) h['Content-Type'] = 'application/octet-stream';
    return fetch(pfad, {method: 'POST', credentials: 'same-origin', headers: h, body: koerper})
      .then(function (r) { return r.json().catch(function () { return {error: 'Der Server hat nicht geantwortet (HTTP ' + r.status + ').'}; }); });
  }

  // ---- Start aus T2med ----------------------------------------------------------------------------------------------------
  // Patient dieses Tabs aus einem anderen Modul (core.js), z. B. Kasse aus T2med: einmal je Patient übernehmen und zur Untersuchung.
  var PH = window.Praxisherz && window.Praxisherz.patient, SO_PH = 'so-ph';
  // „Patient entfernen“ in der Karte oben: wie in den anderen Modulen verschwindet der Patient aus Ansicht und Tab; die Untersuchung bleibt.
  document.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('a[data-so-weg]') : null;
    if (!a) return;
    try { sessionStorage.removeItem(SO_PH); } catch (x) { /* ohne sessionStorage */ }
    if (PH && PH.vergessen) PH.vergessen();
  });
  function uebernehmen() {
    if (!PH) return;
    var schon = ''; try { schon = sessionStorage.getItem(SO_PH) || ''; } catch (e) { /* ohne sessionStorage */ }
    PH.holen('sono', schon).then(function (h) {
      if (!h) return;
      if (h.fehler) { melden(h.fehler, !!h.ersatz, document.querySelector('.seitenkopf')); return; }
      try { sessionStorage.setItem(SO_PH, h.id); } catch (e) { /* ohne sessionStorage */ }
      melden('Patient ' + (h.name || '') + ' wird übernommen …', true, document.querySelector('.seitenkopf'));
      var daten = new URLSearchParams();
      daten.set('praxisherz-csrf', csrf);
      daten.set('code', h.code);
      daten.set('von', h.von);
      fetch(basis + '/uebergabe-einloesen', {method: 'POST', credentials: 'same-origin', body: daten})
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (j.ziel) { location.replace(j.ziel); return; }
          melden(j.error || 'Der Patient ließ sich nicht übernehmen.', false, document.querySelector('.seitenkopf'));
        })
        .catch(function () { /* Netz */ });
    });
  }
  (function () {
    // Musste sich die Person erst anmelden, hat die Anmeldeseite der Basis den Code im Tab gemerkt.
    var m = (function () { var h = location.hash || ''; if (!/launch=[0-9a-f]{64}/.test(h)) { try { h = sessionStorage.getItem('praxisherz-launch') || ''; } catch (e) { h = ''; } } try { sessionStorage.removeItem('praxisherz-launch'); } catch (e) { /* ohne sessionStorage */ } return h; })().match(/launch=([0-9a-f]{64})/);
    if (!m) { uebernehmen(); return; }
    history.replaceState(null, '', location.pathname + location.search);
    // Der Server lädt den Patienten gerade noch aus T2med (parallel zum Öffnen des Browsers); bis dahin wartet das Einlösen.
    melden('Patient wird aus T2med geladen …', true, document.querySelector('.seitenkopf'));
    var daten = new URLSearchParams();
    daten.set('praxisherz-csrf', csrf);
    daten.set('code', m[1]);
    fetch(basis + '/start-einloesen', {method: 'POST', credentials: 'same-origin', body: daten})
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.ziel) {
          // Für die anderen Module dieses Tabs merken (Kasse, Signatur, Fragebogen übernehmen ihn beim Öffnen).
          if (PH && j.patient && j.patient.kontext) {
            try { sessionStorage.setItem(SO_PH, PH.merken({ modul: 'sono', pfad: basis, ref: j.patient.kontext, csrf: csrf, name: j.patient.name, geburtsdatum: j.patient.geburtsdatum, nummer: j.patient.nummer, geschlecht: j.patient.geschlecht })); } catch (e) { /* ohne sessionStorage */ }
          }
          location.replace(j.ziel);
          return;
        }
        melden(j.error || 'Der Start aus T2med ist abgelaufen. Bitte erneut aus T2med öffnen.', false, document.querySelector('.seitenkopf'));
      })
      .catch(function () { melden('Der Start aus T2med hat nicht geklappt. Bitte erneut versuchen.', false, document.querySelector('.seitenkopf')); });
  })();

  // ---- Suche in der Liste ----------------------------------------------------------------------------------------------------
  var suche = document.getElementById('so-suche');
  if (suche) {
    // Jedes Wort muss vorkommen (wie Studien::passtSuche); Nummern auch ohne führende Nullen.
    var filtern = function () {
      var woerter = suche.value.trim().toLowerCase().split(/[\s,]+/).filter(Boolean).map(function (w) { return /^\d+$/.test(w) ? (w.replace(/^0+/, '') || '0') : w; });
      var sichtbar = 0;
      document.querySelectorAll('#so-liste .vg-zeile').forEach(function (z) {
        var heu = z.getAttribute('data-suche') || '';
        z.hidden = !woerter.every(function (w) { return heu.indexOf(w) >= 0; });
        if (!z.hidden) sichtbar++;
      });
      var kein = document.querySelector('#so-spalte .so-keintreffer');
      if (kein) kein.hidden = !(woerter.length && sichtbar === 0 && document.querySelector('#so-liste .vg-zeile'));
    };
    suche.addEventListener('input', filtern);
    if (suche.value !== '') filtern();   // Sprung aus der Suche der Seitenleiste (?q=)
  }

  /**
   * Neu zeichnen, während in $halt (Datumsfeld) getippt wird: Das Feld selbst bleibt stehen, sonst begänne die Eingabe nach jeder Ziffer von vorn. → false, wenn das nicht geht.
   */
  function umFeldHerum(ziel, html, halt) {
    if (!halt || halt.type !== 'date' || !ziel.contains(halt)) return false;
    var neu = document.createElement('div');
    neu.innerHTML = html;   // vom eigenen Server, dort maskiert
    var feld = neu.querySelector('input[type="date"][name="' + halt.name + '"]'), alt = ziel;
    if (!feld) return false;
    while (alt !== halt && neu !== feld) {
      var a = [].filter.call(alt.childNodes, function (n) { return n.contains(halt); })[0], b = [].filter.call(neu.childNodes, function (n) { return n.contains(feld); })[0], davor = true;
      [].slice.call(alt.childNodes).forEach(function (n) { if (n !== a) n.remove(); });
      [].slice.call(neu.childNodes).forEach(function (n) { if (n === b) davor = false; else alt.insertBefore(n, davor ? a : null); });
      alt = a; neu = b;
    }
    return true;
  }

  // ---- Vorgänge: Zeitraum, Filter und Suche ohne neu geladene Seite ------------------------------------------------------------
  // Gesucht wird auf dem Server (viele Untersuchungen). Der Suchtext geht im Körper der Anfrage mit, nie in der Adresse; für „Zurück“ merkt ihn der Verlauf des Tabs.
  (function () {
    var karte = document.getElementById('so-vg');
    if (!karte) return;
    var feld = document.getElementById('so-vg-q'), oben = document.getElementById('so-vg-oben'), liste = document.getElementById('so-vg-liste');
    var formular = feld.form, ort = location.pathname + location.search, nummer = 0, uhr = null, zuletzt = feld.value.trim();
    var merken = function () { try { history.replaceState({soVg: feld.value}, '', ort); } catch (e) { /* ohne Verlauf */ } };
    /** Teil der Seite tauschen; Fokus und die Stelle der seitlich gewischten Filter bleiben. */
    function tauschen(ziel, html) {
      if (typeof html !== 'string' || ziel.innerHTML === html) return;
      var a = document.activeElement, knopf = a && ziel.contains(a) ? a.getAttribute('data-so-vg') || a.name : '';
      var stellen = [].map.call(ziel.querySelectorAll('.vg-chips'), function (c) { return c.scrollLeft; });
      if (!umFeldHerum(ziel, html, a)) ziel.innerHTML = html;   // vom eigenen Server, dort maskiert
      [].forEach.call(ziel.querySelectorAll('.vg-chips'), function (c, i) { c.scrollLeft = stellen[i] || 0; });
      if (!knopf || a.isConnected) return;
      var neu = [].filter.call(ziel.querySelectorAll('[data-so-vg], input[type="date"]'), function (e) { return (e.getAttribute('data-so-vg') || e.name) === knopf; })[0];
      if (neu) neu.focus({preventScroll: true});
    }
    function laden(adresse, hoch) {
      clearTimeout(uhr);
      var n = ++nummer, wahl = {};
      new URLSearchParams((adresse || ort).split('?')[1] || '').forEach(function (w, k) { wahl[k] = w; });
      wahl.q = zuletzt = feld.value.trim();
      liste.setAttribute('aria-busy', 'true');
      senden(basis + '/vorgaenge', JSON.stringify(wahl)).then(function (j) {
        if (n !== nummer) return;   // inzwischen weitergetippt oder etwas anderes gewählt
        liste.removeAttribute('aria-busy');
        if (typeof j.liste !== 'string') { melden(j.error || 'Die Liste ließ sich nicht laden. Bitte die Seite neu laden.', false, formular); return; }
        if (adresse) ort = adresse;
        merken();
        tauschen(oben, j.oben);
        tauschen(liste, j.liste);
        document.getElementById('so-vg-sagen').textContent = liste.querySelector('p').textContent;   // vorgelesen wird nur die Zahl, nicht die ganze Tabelle
        Object.keys(j.wahl || {}).forEach(function (k) { if (formular.elements[k]) formular.elements[k].value = j.wahl[k]; });
        if (hoch) karte.scrollIntoView({block: 'start'});
      }, function () { if (n === nummer) { liste.removeAttribute('aria-busy'); melden('Keine Verbindung zum Server.', false, formular); } });
    }
    /** Neue Suche beginnt auf der ersten Seite. */
    function suchen() { if (feld.value.trim() !== zuletzt) laden(ort.replace(/([?&])seite=\d+&?/, '$1').replace(/[?&]$/, '')); }
    feld.addEventListener('input', function () { clearTimeout(uhr); uhr = setTimeout(suchen, 250); });
    formular.addEventListener('submit', function (e) { e.preventDefault(); suchen(); });
    karte.addEventListener('click', function (e) {
      var a = e.target.closest ? e.target.closest('a[data-so-vg]') : null;
      if (!a || e.defaultPrevented || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
      e.preventDefault();
      laden(a.getAttribute('href'), !!a.closest('.so-vg-seiten'));
    });
    karte.addEventListener('change', function (e) {
      if (e.target.name !== 'tag' || e.target.type !== 'date' || e.target.value < '1900') return;   // leer oder die Jahreszahl ist erst halb getippt
      var p = new URLSearchParams(new FormData(e.target.form));
      laden(basis + '/vorgaenge?' + p.toString());
    });
    karte.addEventListener('submit', function (e) { if (e.target.classList.contains('so-vg-tag')) e.preventDefault(); });
    // Handy: Die gewählte Blase steht in der seitlich gewischten Reihe sonst außerhalb des Bilds
    [].forEach.call(oben.querySelectorAll('.vg-chips'), function (c) { var an = c.querySelector('.on'); if (an) c.scrollLeft += Math.max(0, an.getBoundingClientRect().right - c.getBoundingClientRect().right + 8); });
    // Zurück aus einer Untersuchung: Suche wie verlassen. Der Name aus der Suche der Seitenleiste (?q=) verschwindet aus der Adresse.
    var alt = history.state && typeof history.state.soVg === 'string' ? history.state.soVg : '';
    ort = ort.replace(/([?&])q=[^&]*&?/, '$1').replace(/[?&]$/, '');
    if (alt && !feld.value) { feld.value = alt; laden(); } else if (feld.value) merken();
  })();

  // ---- Befund ----------------------------------------------------------------------------------------------------
  // Das Formular enthält alles, was gespeichert wird; das Skript schickt genau diese Felder (POST /befund) und zeichnet die Antwort ein.
  // Ohne Skript gehen dieselben Felder und Knöpfe als gewöhnliches Absenden an die Seite.
  var form = document.getElementById('so-befund');
  var arbeit = form ? form.closest('.so-arbeit') : null;
  var stand = document.getElementById('so-stand');
  var offen = false, laeuft = null, wartet = null, getippt = 0;
  var felder = function () { return new URLSearchParams(new FormData(form)).toString(); };
  var bar = document.getElementById('so-bar');
  var imFeld = function () {
    var a = document.activeElement;
    return !!(a && arbeit && arbeit.contains(a) && (a.tagName === 'TEXTAREA' || a.tagName === 'SELECT' || (a.tagName === 'INPUT' && !/^(checkbox|radio)$/.test(a.type))));
  };
  var tippt = function () { return Date.now() - getippt < 4000; };   // der Cursor darf im Feld stehen bleiben, nur gerade getippt oder geklickt wird nicht
  /** Meldung in der haftenden Leiste (überall auf der Seite zu sehen, ohne dass etwas rollt); Bestätigungen verschwinden von selbst. */
  function leisteMelden(text, ok) {
    bar.querySelectorAll('[data-so-meldung]').forEach(function (m) { m.remove(); });
    if (!text) return;
    var m = el('p', ok ? 'notice' : 'error', text);
    m.setAttribute('role', ok ? 'status' : 'alert');
    m.setAttribute('data-so-meldung', '');
    bar.appendChild(m);
    if (ok) setTimeout(function () { m.remove(); }, 8000);
  }
  // Alle Eingaben der Seite mit ihrem Wert; so lässt sich nach der Antwort des Servers erkennen, was inzwischen geändert wurde.
  var schluessel = function (e) { return e.name + (/^(checkbox|radio)$/.test(e.type) ? '\n' + e.value : ''); };
  var eingaben = function () {
    var m = new Map();
    [].forEach.call(form.elements, function (e) {
      if (!e.name || /^(submit|button)$/.test(e.type) || (e.type === 'hidden' && e.id !== 'so-lk') || e.id === 'so-beu-auto') return;
      m.set(schluessel(e), /^(checkbox|radio)$/.test(e.type) ? e.checked : e.value);
    });
    return m;
  };
  /** Seit dem Absenden (Stand „damals“) geänderte Felder. */
  var seither = function (damals) {
    var neu = new Map();
    eingaben().forEach(function (w, s) { if (damals.has(s) && damals.get(s) !== w) neu.set(s, w); });
    return neu;
  };
  /** Diese Änderungen nach dem Neuzeichnen wieder eintragen: Was die Person zuletzt gesagt hat, gilt; gespeichert wird es mit dem nächsten Mal. */
  var nachtragen = function (neu) {
    if (!neu.size) return;
    [].forEach.call(form.elements, function (e) {
      if (!e.name || !neu.has(schluessel(e))) return;
      var w = neu.get(schluessel(e));
      if (typeof w === 'boolean') e.checked = w; else if (e.value !== w) { e.value = w; if (e.tagName === 'TEXTAREA') hoch(e); }
    });
  };
  // Alles hier Eingesetzte (innerHTML) kommt vom eigenen Server und ist dort maskiert.
  function setze(ziel, html) { if (ziel && typeof html === 'string' && ziel.innerHTML !== html) ziel.innerHTML = html; }
  function zeigen(j) {
    setze(document.getElementById('so-vorschau'), j.vorschau);
    var z = document.getElementById('so-zahl');
    if (z && typeof j.zahl === 'number') z.textContent = j.zahl + ' von ' + j.bilder + ' im PDF';
  }
  /** Fokus und Schreibmarke merken und nach dem Neuzeichnen zurückgeben. */
  function mitFokus(tun, neu) {
    var a = document.activeElement, name = a && a.name ? a.name : '', wert = a && a.value, von = null;
    try { von = a && a.selectionStart; } catch (e) { /* Feld ohne Schreibmarke */ }
    tun();
    nachtragen(neu);
    if (!name || (a && a.isConnected)) return;
    var ziel = [].filter.call(form.elements, function (e) { return e.name === name && (!/^(checkbox|radio|submit)$/.test(e.type) || e.value === wert); })[0];
    if (!ziel && name === 'abstand') ziel = form.querySelector('button[name="abstand"]');   // „keine Kontrolle“ verschwindet nach dem Klick
    if (!ziel) return;
    ziel.focus({preventScroll: true});
    try { if (von != null) ziel.setSelectionRange(von, von); } catch (e) { /* Feld ohne Schreibmarke */ }
  }
  var organ = function (id) { return form.querySelector('.so-org[data-organ="' + id + '"]'); };
  /** Text setzen, ohne dem Cursor die Stelle wegzunehmen (gezählt vom Ende, wenn er im Zusatz hinter dem Vorschlag steht). */
  function textSetzen(feld, text) {
    if (feld.value === text) return;
    var da = document.activeElement === feld, ende = da ? feld.value.length - feld.selectionStart : 0;
    feld.value = text;
    if (da) feld.setSelectionRange(Math.max(0, text.length - ende), Math.max(0, text.length - ende));
  }
  var gleich = function (a, b) { return a.replace(/\r\n/g, '\n').trim() === b.replace(/\r\n/g, '\n').trim(); };
  function eintragen(j, gesendet, damals) {
    var neu = seither(damals), beuAlt = document.getElementById('so-beu-auto').value;
    zeigen(j);
    if (typeof j.dx === 'string' && document.getElementById('so-dx').innerHTML !== j.dx) mitFokus(function () { setze(document.getElementById('so-dx'), j.dx); }, neu);
    // Kontrolle für den Recall: nur neu zeichnen, wenn sich etwas geändert hat (sonst ginge ein halb getipptes Datum verloren)
    var recall = document.getElementById('so-recall');
    if (typeof j.recall === 'string' && recall && recall.getAttribute('data-stand') !== j.recall_stand) mitFokus(function () {
      var tag = document.activeElement, bleibt = umFeldHerum(recall, j.recall, tag);
      if (!bleibt) recall.innerHTML = j.recall;
      recall.setAttribute('data-stand', !bleibt || (tag.value && j.recall.indexOf('value="' + tag.value + '"') >= 0) ? j.recall_stand : '');   // '' = beim nächsten Mal nachsehen
    }, neu);
    if (j.stand) document.getElementById('so-befundstand').value = j.stand;
    if (typeof j.inhalt === 'string') {
      var auf = form.querySelector('.so-org.auf'), oben = !!auf && auf.classList.contains('oben');
      mitFokus(function () { form.innerHTML = j.inhalt; if (typeof j.kopf === 'string') document.getElementById('so-kopf').innerHTML = j.kopf; }, neu);
      if (auf) klappen(organ(auf.getAttribute('data-organ')), true, oben);
    }
    Object.keys(j.felder || {}).forEach(function (id) { var o = organ(id); if (o) mitFokus(function () { o.querySelector('.so-feld').innerHTML = j.felder[id]; }, neu); });
    Object.keys(j.kurz || {}).forEach(function (id) { var o = organ(id); if (o) setze(o.querySelector('[data-kurz]'), j.kurz[id]); organStand(id); });
    Object.keys(j.herde || {}).forEach(function (id) { setze(form.querySelector('[data-ergebnis="' + id + '"]'), j.herde[id]); });
    // „1,8 cm“ steht danach als 18 im Feld (nicht, solange der Cursor darin steht)
    Object.keys(j.masse || {}).forEach(function (n) { var i = form.elements[n]; if (i && !neu.has(n) && i !== document.activeElement) i.value = j.masse[n]; });
    setze(document.getElementById('so-beu-hinweis'), j.beuhinweis);
    var beu = document.getElementById('so-beurteilung'), auto = document.getElementById('so-beu-auto');
    // Eigener Text wird nie überschrieben: Der Server tauscht höchstens den unveränderten Vorschlag darin. Wurde seit dem Absenden weitergeschrieben,
    // bleiben Text und zugehöriger Vorschlag, wie sie sind; das nächste Speichern führt ihn nach.
    if (neu.has('beurteilung')) auto.value = beuAlt;
    else if (typeof j.vorschlag === 'string') { if (!gleich(beu.value, j.beurteilung)) { textSetzen(beu, j.beurteilung); hoch(beu); } auto.value = j.vorschlag; if (!j.hand) auto.value = beu.value; }
    handZeigen(beu.value !== auto.value);
    // Das Procedere ändert der Server nur bei „Übernehmen“ und wenn eine Übernahme verfällt
    var proc = document.getElementById('so-procedere');
    if (typeof j.procedere === 'string' && !neu.has('procedere') && !gleich(proc.value, j.procedere)) { textSetzen(proc, j.procedere); proc.classList.add('so-neu'); setTimeout(function () { proc.classList.remove('so-neu'); }, 2500); }
    if (typeof j.frage === 'string') {
      document.getElementById('so-gesehen').value = j.gesehen;
      document.querySelectorAll('[data-so-senden]').forEach(function (k) {
        var grund = k.getAttribute('data-grund'), t = (j.frage + (j.frage && !grund ? ' Trotzdem in die Akte?' : '') + ' ' + grund).trim();
        if (t) k.setAttribute('data-frage', t); else k.removeAttribute('data-frage');
      });
    }
    leisteMelden(j.hinweis || j.info || '', !j.hinweis);
  }
  function handZeigen(hand) {
    document.getElementById('so-auto').hidden = !hand;
    document.getElementById('so-autotext').textContent = hand ? 'Ihr eigener Text bleibt stehen.' : 'Vorschlag aus dem Befund, frei änderbar.';
  }
  var hoch = function (t) { t.rows = Math.max(t.id === 'so-beurteilung' ? 4 : +(t.getAttribute('data-zeilen') || 1), Math.min(14, t.value.split('\n').length + (t.id === 'so-beurteilung' ? 1 : 0))); };
  /** Speichert den Stand der Seite (Ergebnis null = nicht gelungen); klick = Name und Wert eines Knopfs (neu, weg, tirads …), ganz = Formular danach neu zeichnen, statt = früherer Stand (Rückgängig). */
  function speichern(klick, ganz, statt) {
    if (!form) return Promise.resolve();
    if (laeuft) return laeuft.then(function () { return speichern(klick, ganz, statt); });
    clearTimeout(wartet);
    wartet = null;
    if (!offen && !klick && !ganz) return Promise.resolve();
    offen = false;
    if (stand) stand.textContent = 'speichert …';
    var f = statt || felder(), damals = eingaben();
    Object.keys(klick || {}).forEach(function (n) { f += '&' + encodeURIComponent(n) + '=' + encodeURIComponent(klick[n]); });
    laeuft = senden(form.getAttribute('data-ziel'), JSON.stringify({id: +form.getAttribute('data-id'), form: f, ganz: !!ganz})).then(function (j) {
      laeuft = null;
      if (j.error) { if (stand) stand.textContent = 'nicht gespeichert'; offen = true; leisteMelden(j.error); return null; }
      if (stand) stand.textContent = offen ? '' : 'gespeichert';
      eintragen(j, klick, damals);
      return j;
    }, function () { laeuft = null; offen = true; if (stand) stand.textContent = 'nicht gespeichert – keine Verbindung'; return null; });
    return laeuft;
  }
  /** Alles speichern, auch was währenddessen noch dazukam. → true, wenn es gelungen ist. */
  function sichern() { return speichern().then(function (j) { return j === null ? false : (offen ? sichern() : true); }); }
  function geaendert(sofort) {
    offen = true;
    getippt = Date.now();
    if (stand) stand.textContent = '';
    clearTimeout(wartet);
    wartet = setTimeout(function () { speichern(); }, sofort ? 150 : 900);
  }
  var organKnopf = function (id) { return form.querySelector('[data-so-organwahl="' + id + '"]'); };
  /** Farbe des Organsymbols wie der Kurztext der Zeile: gelb = Auffälliges, grau = ohne Angabe. */
  function organStand(id) {
    var k = organKnopf(id), o = organ(id);
    if (!k || !o) return;
    k.classList.toggle('auff', !!o.querySelector('[data-kurz] .so-k.auff'));
    k.classList.toggle('leer', !!o.querySelector('[data-kurz] .so-leer'));
  }
  /** oben = über das Organsymbol geöffnet: Das Feld steht gleich unter den Symbolen, Auffälliges zuerst. */
  function klappen(o, auf, oben) {
    if (!o) return;
    if (auf) form.querySelectorAll('.so-org.auf').forEach(function (x) { if (x !== o) klappen(x, false); });
    o.classList.toggle('auf', auf);
    o.classList.toggle('oben', auf && !!oben);
    var ok = organKnopf(o.getAttribute('data-organ'));
    if (ok) ok.setAttribute('aria-expanded', auf ? 'true' : 'false');
    o.querySelector('.so-okopf').setAttribute('aria-expanded', auf ? 'true' : 'false');
  }
  if (form) {
    arbeit.classList.add('so-js');
    // Die Leiste kann ein- oder zweizeilig sein und Meldungen enthalten: Bilderspalte, Sprünge und Tabulator richten sich nach ihrer Höhe
    if (window.ResizeObserver) new ResizeObserver(function () { document.documentElement.style.setProperty('--so-bar', Math.ceil(bar.getBoundingClientRect().height) + 'px'); }).observe(bar);
    arbeit.addEventListener('click', function (e) {
      var t = e.target.closest ? e.target : null;
      if (!t) return;
      var wahl = t.closest('[data-so-organwahl]');
      if (wahl) {
        var wo = organ(wahl.getAttribute('data-so-organwahl')), vorher = wahl.getBoundingClientRect().top;
        klappen(wo, !(wo.classList.contains('auf') && wo.classList.contains('oben')), true);
        window.scrollBy(0, wahl.getBoundingClientRect().top - vorher);
        return;
      }
      var kopf = t.closest('.so-okopf');
      if (kopf) {
        var o = kopf.closest('.so-org'), oben = kopf.getBoundingClientRect().top;
        klappen(o, !o.classList.contains('auf'));
        window.scrollBy(0, kopf.getBoundingClientRect().top - oben);   // die angeklickte Zeile bleibt unter dem Zeiger, auch wenn darüber etwas zuklappt
        return;
      }
      var ik = t.closest('button[data-ind]');
      if (ik) {   // Indikation: Vorschlag anhängen (mehrere möglich), nicht doppelt
        var feld = document.getElementById('so-indikation-text'), w = ik.getAttribute('data-ind'), alt = feld.value.trim();
        if (alt.split(/\s*,\s*/).indexOf(w) < 0) feld.value = alt ? alt.replace(/[.,]\s*$/, '') + ', ' + w : w;
        geaendert(true);
        return;
      }
      var k = t.closest('button[data-proc]');
      if (k) { vorschlagKlick(k.getAttribute('data-proc')); return; }
      // Merkmale lassen sich wieder abwählen: Klick auf das gewählte
      var frei = t.closest('label') && t.closest('label').querySelector('input[data-frei]');
      if (frei && t === frei) {
        if (frei.getAttribute('data-war') === '1') { frei.checked = false; frei.removeAttribute('data-war'); frei.dispatchEvent(new Event('change', {bubbles: true})); }
        else { form.querySelectorAll('input[name="' + frei.name + '"]').forEach(function (r) { r.removeAttribute('data-war'); }); frei.setAttribute('data-war', '1'); }
      }
    });
    /** Vorschlag fürs Procedere: hängt an, was da steht, bleibt. Nochmal geklickt = wieder weg; ein anderer Abstand derselben Kontrolle tauscht nur diesen Vorschlag. */
    function vorschlagKlick(text) {
      var feld = document.getElementById('so-procedere'), teile = feld.value.split(';').map(function (t) { return t.trim(); }).filter(Boolean);
      var stamm = function (t) { return t.replace(/\s+in\s+\d.*$/, ''); };
      var alle = [].map.call(form.querySelectorAll('button[data-proc]'), function (b) { return b.getAttribute('data-proc'); });
      var wo = teile.indexOf(text);
      if (wo >= 0) teile.splice(wo, 1);
      else {
        var tausch = stamm(text) === text ? -1 : teile.findIndex(function (t) { return alle.indexOf(t) >= 0 && stamm(t) === stamm(text); });
        if (tausch >= 0) teile[tausch] = text; else teile.push(text);
      }
      var neu = teile.join('; ');
      if (neu.length > feld.maxLength) { leisteMelden('Das Procedere ist voll (höchstens ' + feld.maxLength + ' Zeichen). Bitte erst kürzen.'); return; }
      feld.value = neu;
      geaendert(true);
    }
    form.querySelectorAll('input[data-frei]:checked').forEach(function (r) { r.setAttribute('data-war', '1'); });
    form.addEventListener('pointerdown', function (e) {   // auch nach dem Neuzeichnen: was gewählt ist, gilt als gewählt
      var l = e.target.closest ? e.target.closest('label') : null, r = l && l.querySelector('input[data-frei]');
      if (r) { if (r.checked) r.setAttribute('data-war', '1'); else r.removeAttribute('data-war'); }
    });
    function widerspricht(normal, auff) {
      var n = normal.toLowerCase(), a = auff.toLowerCase(), kein = /^keine? (?:\S+en )?([a-zäöüß]{4,})/.exec(n);
      if (/^(normal groß|normal weit|nicht erweitert|nicht vergrößert)/.test(n) && /vergrößert|verkleinert|dilatiert|erweitert|aneurysma/.test(a)) return true;
      if (/^homogen/.test(n) && (/^inhomogen/.test(a) || (/echonormal/.test(n) && /^echo(arm|reich)/.test(a)))) return true;
      return !!kein && a.indexOf(kein[1]) !== -1;
    }
    arbeit.addEventListener('change', function (e) {
      var i = e.target;
      if (!i || i.form !== form) return;
      if (i.name === 'leistung_art' || i.name === 'leistung_seite') {
        // Leistung: Kasse/Privat (und die Seite) belegen die Ziffern der Untersuchung vor
        var kasten = document.getElementById('so-leistung'), feld = document.getElementById('so-leistung-text');
        var art = (form.querySelector('input[name="leistung_art"]:checked') || {value: ''}).value;
        var seite = (form.querySelector('input[name="leistung_seite"]:checked') || {value: 're'}).value;
        var muster = art ? kasten.getAttribute('data-' + art) || '' : '';
        document.getElementById('so-leistung-seite').hidden = muster.indexOf('{seite}') < 0;
        feld.hidden = !art;
        feld.value = muster.split('{seite}').join(seite);
        var verz = document.getElementById('so-leistung-verz'), wieVor = document.getElementById('so-leistung-vor');
        if (verz) {
          verz.querySelector('[data-passt]').hidden = art !== verz.getAttribute('data-soll');
          verz.querySelector('[data-anders]').hidden = art === verz.getAttribute('data-soll');
        }
        var seiteP = document.querySelector('#so-leistung-seite [data-seite-pruefen]');
        if (seiteP) seiteP.hidden = true;
        if (wieVor && i.name === 'leistung_art') wieVor.hidden = true;   // jetzt selbst gewählt
      }
      if (i.type === 'checkbox' && i.checked && i.hasAttribute('data-a')) {
        // Auffälliges gewählt: hat das Organ genau einen Normalbaustein („unauffällig“), wird er abgewählt
        var normal = i.closest('.so-org').querySelectorAll('input[data-n]');
        if (normal.length === 1) normal[0].checked = false;
        // Bei mehreren fällt nur weg, was dem Auffälligen widerspricht („normal groß“ bei „vergrößert“, „kein Konkrement“ bei „Konkrement“)
        else Array.prototype.forEach.call(normal, function (n) { if (widerspricht(n.value, i.value)) n.checked = false; });
      }
      if (i.name.indexOf('lkh[') === 0) {   // Lymphknoten gelten für alle Knoten
        var w = i.checked ? i.value : '';
        document.getElementById('so-lk').value = w;
        form.querySelectorAll('input[name^="lkh["]').forEach(function (r) { r.checked = r.value === w; });
      }
      if (i.name.indexOf('w[') === 0) {   // nicht mehr der Wert des Geräts
        var feldW = i.closest('.so-wert'), wg = feldW.querySelector('input[name^="wg["]'), gleich = wg && wg.value === i.value, g = feldW.querySelector('.so-g');
        feldW.classList.toggle('geraet', !!gleich);
        if (g) g.hidden = !gleich;
      }
      if (i.name.indexOf('teile') !== 0) geaendert(true);
    });
    // Messwert mit unklarer Einheit bestätigen: Der gewählte Wert steht danach wie von Hand eingetragen im Feld
    arbeit.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-einheit-ziel]'), i = b && form.querySelector('input[name="w[' + b.dataset.einheitZiel + ']"]');
      if (!i) return;
      var wg = i.closest('.so-wert').querySelector('input[name^="wg["]'), zeile = b.closest('li'), kasten = b.closest('.so-einheiten');
      if (wg) wg.remove();
      i.value = b.dataset.einheitWert;
      if (zeile.parentNode.children.length > 1) zeile.remove(); else kasten.remove();
      i.dispatchEvent(new Event('change', {bubbles: true}));
      i.focus();
    });
    arbeit.addEventListener('input', function (e) {
      var i = e.target;
      if (i.form !== form || /^(checkbox|radio)$/.test(i.type)) return;
      if (i.id === 'so-beurteilung') handZeigen(i.value !== document.getElementById('so-beu-auto').value);
      if (i.tagName === 'TEXTAREA') hoch(i);
      geaendert(false);
    });
    // Leerer oder unmöglicher Termin (z. B. in der Vergangenheit): beim Verlassen des Felds gilt wieder der aus dem Abstand; sonst wäre auch jeder Knopf gesperrt
    arbeit.addEventListener('focusout', function (e) {
      var i = e.target;
      if (i.name !== 'recall_tag' || !i.isConnected || i.validity.valid) return;
      i.value = form.elements.recall_auto.value;
      geaendert(true);
    });
    arbeit.addEventListener('keydown', function (e) {
      var i = e.target;
      // Enter in einem Feld speichert nur; es drückt nie einen der Knöpfe oben
      if (e.key === 'Enter' && i.tagName === 'INPUT' && i.form === form && !/^(checkbox|radio)$/.test(i.type)) { e.preventDefault(); geaendert(true); }
      if (e.key === 'Escape') { var o = i.closest && i.closest('.so-org.auf'); if (o) { klappen(o, false); o.querySelector('.so-okopf').focus(); } }
    });
    var fehler = document.querySelector('main > .notice[role="alert"]');
    if (fehler) document.getElementById('so-bar').appendChild(fehler);
    var fertig = false;
    form.addEventListener('submit', function (e) {
      var k = e.submitter;
      if (k && k.hasAttribute('data-so-senden')) {
        if (fertig || !laeuft) { fertig = true; clearTimeout(wartet); return; }   // die Felder gehen mit; ein laufendes Speichern erst abwarten
        e.preventDefault();
        laeuft.then(function () { fertig = true; clearTimeout(wartet); form.requestSubmit(k); });
        return;
      }
      e.preventDefault();
      if (!k || !k.name || k.name === 'aktion') { speichern(); return; }
      var klick = {}, vorher = felder();
      klick[k.name] = k.value;
      if (k.name === 'normal') {
        speichern(klick, true).then(function (j) { if (j && window.Praxisherz && window.Praxisherz.rueckgaengig) window.Praxisherz.rueckgaengig('Alles auf normal gesetzt.', function () { speichern(null, true, vorher); }); });
      } else if (k.name === 'weg' || (k.name === 'abstand' && k.value === 'keine')) {
        speichern(klick).then(function (j) { if (j && window.Praxisherz && window.Praxisherz.rueckgaengig) window.Praxisherz.rueckgaengig('Entfernt.', function () { speichern(null, true, vorher); }); });
      } else if (k.name === 'neu') {
        speichern(klick).then(function (j) {   // gleich das erste Maß des neuen Herds eintragen
          var a = document.activeElement;
          if (!j || (a && a !== document.body && !(a.name === k.name && a.value === k.value))) return;   // inzwischen anderswo weitergearbeitet: den Cursor nicht wegholen
          var alle = organ(k.value.split(':')[0]).querySelectorAll('.so-herd');
          if (alle.length) alle[alle.length - 1].querySelector('.so-masse input').focus();
        });
      } else {
        var damals = k.closest('[data-damals]');
        speichern(klick).then(function (j) { if (j && damals) damals.hidden = true; });
      }
    });
    /** Folge eines gescheiterten Speicherns nennen; steht schon ein Grund in der Leiste, kommt sie dahinter. */
    var nichtGesichert = function (folge) {
      var m = bar.querySelector('[data-so-meldung].error'), grund = m ? m.textContent.replace(' ' + folge, '') : 'Nicht gespeichert: keine Verbindung zum Server.';
      leisteMelden(grund + ' ' + folge);
    };
    var pdf = document.getElementById('so-pdf');
    if (pdf) pdf.addEventListener('click', function (e) { if (offen || laeuft) { e.preventDefault(); sichern().then(function (ok) { if (ok) window.open(pdf.href, '_blank', 'noopener'); else nichtGesichert('Das PDF wäre veraltet und wird deshalb nicht geöffnet.'); }); } });
    window.addEventListener('beforeunload', function (e) { if (offen && !fertig) { speichern(); e.preventDefault(); e.returnValue = ''; } });
    // Nach „Akte und nächste“: Ein versehentlicher Doppelklick darf nicht gleich die nächste Untersuchung abschicken
    if (/[?&]neu_da=1/.test(location.search)) {
      var ab = Date.now();
      document.addEventListener('click', function (e) { if (Date.now() - ab < 1200 && e.target.closest && e.target.closest('[data-so-senden]')) { e.preventDefault(); e.stopImmediatePropagation(); } }, true);
      history.replaceState(null, '', location.pathname + location.search.replace(/&neu_da=1/, ''));
    }
    // Auswahl der Untersuchungsart: Klick daneben oder Esc schließt sie; vor dem Wechsel erst speichern
    var artwahl = document.querySelector('.so-artwahl'), wechselt = false;
    document.addEventListener('click', function (e) { if (artwahl.open && !artwahl.contains(e.target)) artwahl.open = false; });
    artwahl.addEventListener('keydown', function (e) { if (e.key === 'Escape') { artwahl.open = false; artwahl.querySelector('summary').focus(); } });
    artwahl.querySelector('form').addEventListener('submit', function (e) {
      if (wechselt || (!offen && !laeuft)) return;
      e.preventDefault();
      var f = this, k = e.submitter;
      sichern().then(function (ok) {
        if (!ok) { artwahl.open = false; nichtGesichert('Die Untersuchungsart bleibt deshalb, wie sie ist.'); return; }
        wechselt = true;
        f.requestSubmit(k);
      });
    });
  }

  // ---- Bilder fürs PDF ----------------------------------------------------------------------------------------------------
  document.addEventListener('click', function (e) {
    var hk = e.target.closest ? e.target.closest('.so-hk') : null;
    if (!hk) return;
    var bild = hk.closest('.so-bild');
    var an = !bild.classList.contains('an');
    senden(basis + '/bild-wahl', JSON.stringify({bild: +bild.getAttribute('data-bild'), an: an})).then(function (j) {
      if (j.error) { melden(j.error, false, bild); return; }
      bild.classList.toggle('an', an);
      hk.setAttribute('aria-checked', an ? 'true' : 'false');
      zeigen(j);
    });
  });

  // ---- Großansicht, mit Voruntersuchung nebeneinander ----------------------------------------------------------------------------------------------------
  var dialog = document.getElementById('so-dialog');
  if (dialog && dialog.showModal) {
    var listen = {a: [], b: []}, pos = {a: 0, b: 0};
    var seite = function (s) { return dialog.querySelector('.so-dseite[data-seite="' + s + '"]'); };
    var malen = function (s) {
      var feld = seite(s), l = listen[s];
      feld.hidden = l.length === 0;
      if (!l.length) return;
      var b = l[pos[s]], ziel = feld.querySelector('.so-dbild');
      ziel.textContent = '';
      var m;
      if (b.getAttribute('data-film')) { m = el('video'); m.controls = true; m.loop = true; m.autoplay = true; m.muted = true; m.playsInline = true; m.src = b.getAttribute('data-film'); m.poster = b.getAttribute('data-voll'); }
      else { m = el('img'); m.src = b.getAttribute('data-voll'); m.alt = 'Bild ' + b.getAttribute('data-nr'); }
      ziel.appendChild(m);
      feld.querySelector('.so-dnav span').textContent = 'Bild ' + (pos[s] + 1) + ' von ' + l.length;
    };
    document.addEventListener('click', function (e) {
      var g = e.target.closest ? e.target.closest('.so-gross') : null;
      if (!g) return;
      ['a', 'b'].forEach(function (s) { listen[s] = Array.prototype.slice.call(document.querySelectorAll('.so-raster[data-gruppe="' + s + '"] .so-bild')); });
      var bild = g.closest('.so-bild'), s = bild.closest('.so-raster').getAttribute('data-gruppe');
      pos[s] = Math.max(0, listen[s].indexOf(bild));
      var andere = s === 'a' ? 'b' : 'a';
      if (pos[andere] >= listen[andere].length) pos[andere] = 0;
      dialog.classList.toggle('zwei', listen.a.length > 0 && listen.b.length > 0);
      document.getElementById('so-dtitel').textContent = listen.a.length && listen.b.length ? 'Vergleich mit der Voruntersuchung' : 'Bild';
      malen('a'); malen('b');
      dialog.showModal();
    });
    dialog.addEventListener('click', function (e) {
      var k = e.target.closest ? e.target.closest('[data-schritt]') : null;
      if (k) {
        var s = k.closest('.so-dseite').getAttribute('data-seite');
        pos[s] = (pos[s] + (+k.getAttribute('data-schritt')) + listen[s].length) % listen[s].length;
        malen(s);
      }
      if (e.target === dialog || (e.target.closest && e.target.closest('#so-dzu'))) dialog.close();
    });
    dialog.addEventListener('keydown', function (e) {
      if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
      var s = listen.a.length ? 'a' : 'b';
      pos[s] = (pos[s] + (e.key === 'ArrowLeft' ? -1 : 1) + listen[s].length) % listen[s].length;
      malen(s);
    });
    dialog.addEventListener('close', function () { dialog.querySelectorAll('.so-dbild').forEach(function (d) { d.textContent = ''; }); });
  }

  // ---- Warten auf Bilder: ohne die Sitzung zu verlängern ----------------------------------------------------------------------------------------------------
  // Gefragt wird nur nach der Zahl der Bilder (bilder-zahl). Am offenen Befund wird dann nur der Bilderteil getauscht – nie, während jemand
  // tippt oder klickt (steht der Cursor nur im Feld, bleibt er dort): Beim siebten Bild wechselt der Streifen über dem Befund zur Spalte daneben, das Formular bleibt unberührt.
  var bilderZahl = function () { var r = document.getElementById('so-bilder-a'); return r && r.getAttribute('data-so-quelle') ? r : null; };
  var tauschen = function (d) {
    // Fester Punkt: das Feld mit dem Cursor, sonst der offene Abschnitt, sonst das Oberste, was gerade zu sehen ist
    var unten = bar.getBoundingClientRect().bottom;
    var zuSehen = function (e) { var k = e && e.getBoundingClientRect(); return !!k && k.height > 0 && k.bottom > unten && k.top < window.innerHeight; };
    var auf = form.querySelector('.so-org.auf'), a = document.activeElement;
    var fest = [form.contains(a) ? a : null, auf && auf.querySelector('.so-ozeile'), auf && auf.querySelector('.so-feld')].filter(zuSehen)[0]
      || [].filter.call(form.querySelectorAll('.so-ozeile, .so-ende .so-kartenkopf, .organ, .so-abschluss'), zuSehen)[0];
    var r = bilderZahl(), oben = fest ? fest.getBoundingClientRect().top : 0;
    if (!r || typeof d.bilder !== 'string') return;
    var neu = document.createElement('div');
    neu.innerHTML = d.bilder;   // vom eigenen Server, dort maskiert
    r.replaceWith(neu.firstElementChild);
    if (fest) window.scrollBy(0, fest.getBoundingClientRect().top - oben);
    zeigen({vorschau: d.vorschau});
    // Messwerte, die das Gerät mitschickt: nur in leere Felder oder über den bisherigen Wert des Geräts
    var fehlt = false;
    Object.keys(d.werte || {}).forEach(function (k) {
      var i = form.querySelector('input[name="w[' + k + ']"]');
      if (!i) { fehlt = true; return; }
      var wg = i.closest('.so-wert').querySelector('input[name^="wg["]');
      if (i.value !== '' && !(wg && wg.value === i.value)) return;
      i.value = d.werte[k];
      if (!wg) { wg = el('input'); wg.type = 'hidden'; wg.name = 'wg[' + k + ']'; i.closest('.so-wert').appendChild(wg); }
      wg.value = d.werte[k];
      i.closest('.so-wert').classList.add('geraet');
    });
    (d.offen || []).forEach(function (k) {
      var i = form.querySelector('input[name="w[' + k + ']"]');
      if (!i) { fehlt = true; return; }
      // Einheit der neuen Messung unklar: Der bisherige Wert des Geräts gilt nicht mehr, von Hand Eingetragenes bleibt
      var kasten = i.closest('.so-wert'), wg = kasten.querySelector('input[name^="wg["]');
      if (!wg || wg.value !== i.value) return;
      i.value = '';
      wg.remove();
      kasten.classList.remove('geraet');
    });
    var frage = document.getElementById('so-einheiten');
    if (frage && typeof d.einheiten === 'string') frage.innerHTML = d.einheiten;   // vom eigenen Server, dort maskiert
    if (fehlt) neuLaden = true;   // Messwert ohne Feld auf dieser Seite
  };
  var neuLaden = false;
  if (bilderZahl() && !document.getElementById('so-fertig')) {
    setInterval(function () {
      var r = bilderZahl();
      if (!r || document.hidden || offen || laeuft || (dialog && dialog.open) || (form && tippt())) return;
      if (neuLaden) { if (!imFeld()) location.reload(); return; }
      var leise = {credentials: 'same-origin', cache: 'no-store', headers: {'X-Praxisherz-Hintergrund': '1', Accept: 'application/json'}};
      fetch(r.getAttribute('data-so-quelle'), leise).then(function (a) { return a.ok ? a.json() : null; }).then(function (d) {
        if (!d || typeof d.zahl !== 'number' || d.zahl === Number(r.getAttribute('data-so-zahl')) || offen || laeuft || (form && tippt())) return;
        if (!form) { location.reload(); return; }
        return fetch(r.getAttribute('data-so-quelle').replace('/bilder-zahl', '/bilder-stand'), leise).then(function (a) { return a.ok ? a.json() : null; }).then(function (n) { if (n && !tippt() && !offen && !laeuft) tauschen(n); });
      }).catch(function () {});
    }, 8000);
  }

  // ---- Geräteprofil einlesen ----------------------------------------------------------------------------------------------------
  document.querySelectorAll('input[data-profil]').forEach(function (feld) {
    feld.addEventListener('change', function () {
      var d = feld.files && feld.files[0];
      if (!d) return;
      if (d.size > 512 * 1024) { melden('Die Datei ist zu groß für ein Profil.', false, feld.parentNode); return; }
      d.arrayBuffer().then(function (inhalt) { return senden(feld.getAttribute('data-profil'), inhalt); }).then(function (j) {
        if (j.error) { melden(j.error, false, feld.parentNode); feld.value = ''; return; }
        location.reload();
      });
    });
  });

  // ---- Alte Bilderordner übernehmen ----------------------------------------------------------------------------------------------------
  var imp = document.getElementById('so-import');
  if (imp) {
    var ENDUNGEN = /\.(jpe?g|png|mp4|dcm|gdt)$/i;
    var dateien = [], laeuftImport = false;
    var wahl = document.getElementById('so-ordner'), ebene = document.getElementById('so-ebene');
    var feldV = document.getElementById('so-imp-vorschau'), start = document.getElementById('so-imp-start'), balken = document.getElementById('so-imp-balken'), text = document.getElementById('so-imp-stand');
    var pfadVon = function (d) { var p = (d.webkitRelativePath || d.name).split('/'); if (p.length > 1) p.shift(); return p.join('/'); };
    var vorschau = function () {
      if (!dateien.length) return;
      text.textContent = 'Ordner wird durchgesehen …';
      senden(imp.getAttribute('data-vorschau'), JSON.stringify({ebene: +ebene.value, dateien: dateien.slice(0, 60000).map(function (d) { return [pfadVon(d), d.lastModified]; })})).then(function (j) {
        feldV.textContent = '';
        if (j.error) { text.textContent = j.error; return; }
        var t = el('table'), kopf = el('tr');
        ['Ordner', 'Patientennummer', 'Name', 'Dateien', 'Untersuchungstage'].forEach(function (x) { kopf.appendChild(el('th', '', x)); });
        t.appendChild(kopf);
        j.zeilen.forEach(function (z) {
          var r = el('tr');
          [z.ordner, z.nummer, z.name || '(aus GDT-Datei oder „Patient ' + z.nummer + '“)', z.dateien, z.tage].forEach(function (x) { r.appendChild(el('td', '', String(x))); });
          t.appendChild(r);
        });
        var h = el('div', 'so-tabelle');
        h.appendChild(t);
        feldV.appendChild(h);
        feldV.hidden = false;
        start.hidden = j.ordner === 0;
        text.textContent = j.ordner + ' Patientenordner erkannt' + (j.ordner > j.zeilen.length ? ' (die ersten ' + j.zeilen.length + ' als Beispiel)' : '') + '. '
          + (j.ohne ? j.ohne + ' Dateien ohne erkennbare Patientennummer werden übersprungen. ' : '') + (j.fremd ? j.fremd + ' andere Dateien werden nicht gelesen. ' : '')
          + (j.ordner === 0 ? 'Bitte eine andere Ordnerebene wählen.' : 'Stimmen die Nummern? Sonst oben eine andere Ordnerebene wählen.');
      });
    };
    wahl.addEventListener('change', function () {
      dateien = Array.prototype.filter.call(wahl.files || [], function (d) { return true; });
      // GDT-Dateien zuerst: dann stehen die Namen bereit, wenn die Bilder kommen
      // danach in der Reihenfolge der Namen (…_2 vor …_10), damit die Bilder einer Serie ihre Reihenfolge behalten
      dateien.sort(function (a, b) { return (/\.gdt$/i.test(b.name) ? 1 : 0) - (/\.gdt$/i.test(a.name) ? 1 : 0) || pfadVon(a).localeCompare(pfadVon(b), undefined, {numeric: true}); });
      vorschau();
    });
    ebene.addEventListener('change', vorschau);
    document.getElementById('so-imp-los').addEventListener('click', function () {
      if (laeuftImport) return;
      laeuftImport = true;
      start.hidden = true;
      balken.hidden = false;
      var liste = dateien.filter(function (d) { return ENDUNGEN.test(d.name); });
      var teil = +imp.getAttribute('data-teil'), zahl = {bild: 0, film: 0, dicom: 0, patient: 0, doppelt: 0, ohne: 0, fehler: 0}, i = 0;
      var eine = function (d) {
        var pfad = pfadVon(d), von = 0;
        if (d.size === 0 || d.size > 600 * 1024 * 1024) return Promise.resolve({stand: 'fehler'});
        var weiter = function () {
          return d.slice(von, von + teil).arrayBuffer().then(function (stueck) {
            return senden(imp.getAttribute('data-ziel'), stueck, {'X-Sono-Pfad': encodeURIComponent(pfad), 'X-Sono-Von': String(von), 'X-Sono-Gesamt': String(d.size), 'X-Sono-Zeit': String(d.lastModified || 0), 'X-Sono-Ebene': ebene.value});
          }).then(function (j) {
            if (j.error || j.stand !== 'weiter') return j;
            von += teil;
            return weiter();
          });
        };
        return weiter();
      };
      var naechste = function () {
        if (i >= liste.length) {
          laeuftImport = false;
          balken.value = 100;
          text.textContent = 'Fertig: ' + zahl.bild + ' Bilder, ' + zahl.film + ' Clips' + (zahl.dicom ? ', ' + zahl.dicom + ' DICOM-Dateien (werden im Hintergrund gewandelt)' : '') + (zahl.patient ? ', ' + zahl.patient + ' Patientenangaben' : '')
            + (zahl.doppelt ? ' · ' + zahl.doppelt + ' schon vorhanden' : '') + (zahl.ohne ? ' · ' + zahl.ohne + ' ohne Patientennummer' : '') + (zahl.fehler ? ' · ' + zahl.fehler + ' nicht lesbar' : '') + '.';
          return;
        }
        var d = liste[i++];
        eine(d).then(function (j) {
          if (j.error && /Sitzung/.test(j.error)) { laeuftImport = false; text.textContent = j.error; return; }
          zahl[j.error ? 'fehler' : (zahl[j.stand] !== undefined ? j.stand : 'fehler')]++;
          balken.value = Math.round(i * 100 / liste.length);
          text.textContent = 'Datei ' + i + ' von ' + liste.length + ' …';
          naechste();
        }, function () { zahl.fehler++; naechste(); });
      };
      naechste();
    });
    window.addEventListener('beforeunload', function (e) { if (laeuftImport) { e.preventDefault(); e.returnValue = ''; } });
  }
  // ---- Einstellungen: Beispiel-Befund folgt der Wahl des Aussehens --------------------------------------------------------
  (function () {
    var kasten = document.querySelector('[data-so-pdfbsp]');
    if (!kasten) return;
    var bild = kasten.querySelector('iframe'), name = kasten.querySelector('[data-so-pdfbsp-name]'), link = kasten.querySelector('[data-so-pdfbsp-link]');
    Array.prototype.forEach.call(document.querySelectorAll('input[name="pdf_layout"]'), function (r) {
      r.addEventListener('change', function () {
        if (!r.checked || !/^[abc]$/.test(r.value)) return;
        var ziel = kasten.getAttribute('data-so-pdfbsp') + r.value + '.pdf';
        if (bild) bild.src = ziel + '#toolbar=0&view=FitH';
        if (link) link.href = ziel;
        var b = r.parentNode.querySelector('b');
        if (name && b) name.textContent = b.textContent;
      });
    });
  })();
  // ---- Patientenwahl der Basis ohne Aufruf aus T2med (Telefonbuch oder von Hand, gleich in allen Modulen) -------------------------
  // Startseite: die Wahl führt zu „Neue Untersuchung“. Dort füllt der Patient Name (Nachname, Vorname), Geburtsdatum und Patientennummer;
  // die Felder von Hand treten dann zurück und kommen mit „Patient entfernen“ wieder.
  (function () {
    var ziel = document.getElementById('so-phwahl');
    if (!ziel || !window.Praxisherz || !window.Praxisherz.patientWahl) return;
    var formular = ziel.getAttribute('data-formular') === '1', form = document.querySelector('#so-neu form');
    var feld = function (n) { return form ? form.querySelector('[name="' + n + '"]') : null; };
    var zeigen = function (an) {
      document.querySelectorAll('[data-so-handtext], [data-so-handfelder]').forEach(function (e) { e.hidden = !an; });
      var name = feld('name'); if (name) name.required = an;
    };
    // Geschlecht aus dem Verzeichnis (Prostata/Uterus im Befund, Warteliste, GDT): unsichtbar mitgeschickt
    var geschlecht = function (g) {
      var i = feld('geschlecht'); if (!i && form) { i = document.createElement('input'); i.type = 'hidden'; i.name = 'geschlecht'; form.appendChild(i); }
      if (i) i.value = g;
    };
    window.Praxisherz.patientWahl(ziel, {
      modul: 'sono', csrf: csrf, ablage: ziel.getAttribute('data-ablage') || '',
      waehlen: function (p, beimLaden) {
        if (!formular) { if (!beimLaden) location.href = ziel.getAttribute('data-neu') || (basis + '/?neu=1'); return; }
        var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(p.geburtsdatum || '');
        if (feld('name')) feld('name').value = p.nachname + (p.vorname ? ', ' + p.vorname : '');
        if (feld('geburtsdatum')) feld('geburtsdatum').value = m ? m[3] + '.' + m[2] + '.' + m[1] : '';
        if (feld('nummer')) feld('nummer').value = p.nummer || '';
        var q = feld('pquelle'); if (!q && form) { q = document.createElement('input'); q.type = 'hidden'; q.name = 'pquelle'; form.appendChild(q); }
        if (q) q.value = p.quelle === 'telefonbuch' ? 'telefonbuch' : '';
        geschlecht(p.geschlecht || '');
        zeigen(false);
      },
      geschlecht: function (p) { if (formular && feld('geschlecht') && !feld('geschlecht').value) geschlecht(p.geschlecht); },
      entfernen: function () { ['name', 'geburtsdatum', 'nummer', 'pquelle', 'geschlecht'].forEach(function (n) { if (feld(n)) feld(n).value = ''; }); zeigen(true); }
    });
  })();
  // ---- Bilder aus dem Netzwerkordner: warten, bis die Basis sie geholt hat, dann neu laden -----------------------------------
  (function () {
    var zeile = document.querySelector('[data-so-holen]');
    if (!zeile) return;
    var id = zeile.getAttribute('data-so-holen'), runden = 0;
    var fragen = function () {
      // Im Hintergrund-Tab nicht fragen, sondern später wieder vorbeischauen.
      if (document.hidden) { setTimeout(fragen, 3000); return; }
      senden(basis + '/holen-stand?id=' + encodeURIComponent(id), null, {'X-Praxisherz-Hintergrund': '1'})
        .then(function (d) {
          var fehler = d && (d.fehler || d.error);
          if (fehler) { zeile.removeAttribute('aria-busy'); zeile.textContent = 'Die Bilder konnten nicht geholt werden: ' + fehler; return; }
          if (d && d.offen === 0) { location.reload(); return; }
          if (++runden < 240) setTimeout(fragen, 3000);
        })
        .catch(function () { if (++runden < 240) setTimeout(fragen, 6000); });
    };
    setTimeout(fragen, 2500);
  })();
  // ---- Bausteine bearbeiten (Entwurf C): links die Gliederung, rechts der gewählte Abschnitt als Tabelle ----------------------
  // Gespeichert wird weiter die Schreibweise je Zeile („!Text | ICD | Klartext | dauer | R“) in den Textfeldern des Formulars;
  // die Tabelle liest sie und schreibt sie bei jeder Änderung zurück. „Als Text bearbeiten“ zeigt das Textfeld selbst.
  (function () {
    var form = document.querySelector('form[data-so-bsed]');
    var gl = form && form.querySelector('[data-so-gl]'), kasten = form && form.querySelector('[data-so-organe]');
    if (!form || !gl || !kasten) return;
    var art = form.getAttribute('data-so-bsed'), merk = 'so-bs-wahl:' + art;
    var sym = function (name) { return window.Praxisherz && window.Praxisherz.symbol ? window.Praxisherz.symbol(name) : el('span', '', '•'); };
    var ib = function (name, titel, klasse) { var b = el('button', 'ib' + (klasse ? ' ' + klasse : '')); b.type = 'button'; b.title = titel; b.setAttribute('aria-label', titel); b.appendChild(sym(name)); return b; };
    var ARTEN = [['n', 'Normal'], ['o', 'Neutral'], ['a', 'Auffällig']];
    var bloecke = function () { return Array.prototype.slice.call(kasten.querySelectorAll('[data-so-organ]')); };
    var teile = Array.prototype.slice.call(form.querySelectorAll('[data-so-teil]'));
    var gewaehlt = null, geaendert = false, naechste = 0;
    var marke = form.querySelector('[data-so-ungespeichert]');
    function schmutzig() { geaendert = true; if (marke) marke.hidden = false; }
    function lesen(text) {
      return String(text).split(/\r?\n/).map(function (z) {
        var t = z.split('|').map(function (x) { return x.trim(); }), kopf = t[0] || '';
        var a = kopf.charAt(0) === '+' ? 'n' : (kopf.charAt(0) === '!' ? 'a' : 'o');
        var seite = (t[4] || '').charAt(0).toUpperCase();
        return {art: a, t: (a === 'o' ? kopf : kopf.slice(1)).trim(), icd: (t[1] || '').toUpperCase(), dx: t[2] || '', rel: /^d/i.test(t[3] || '') ? 'dauer' : 'akut', seite: /^[RLB]$/.test(seite) ? seite : ''};
      }).filter(function (z) { return z.t !== ''; });
    }
    var ohneStrich = function (x) { return String(x).replace(/\|/g, '/').replace(/\s+/g, ' ').trim(); };
    function schreiben(zeilen) {
      return zeilen.filter(function (z) { return ohneStrich(z.t) !== ''; }).map(function (z) {
        var icd = ohneStrich(z.icd);
        return (z.art === 'n' ? '+' : (z.art === 'a' ? '!' : '')) + ohneStrich(z.t).replace(/^[+!]+/, '') + (icd ? ' | ' + icd + ' | ' + ohneStrich(z.dx) + ' | ' + z.rel + (z.seite ? ' | ' + z.seite : '') : '');
      }).join('\n');
    }
    var icdGueltig = function (x) { return x === '' || /^[A-Z]\d{2}(\.\d{1,2})?$/.test(x); };

    // Leere Vorratsfelder des Formulars (für die Ansicht ohne Skript) entfallen; neue Abschnitte legt „+ Abschnitt“ an.
    bloecke().forEach(function (b) {
      var name = b.querySelector('input[name$="[name]"]'), text = b.querySelector('textarea');
      var m = /organ\[(\d+)\]/.exec(name.name);
      if (m) naechste = Math.max(naechste, +m[1] + 1);
      if (name.value.trim() === '' && text.value.trim() === '') b.remove(); else einrichten(b);
    });

    function einrichten(b) {
      var name = b.querySelector('input[name$="[name]"]'), text = b.querySelector('textarea'), schreib = b.querySelector('.so-bs-schreib');
      var label = name.parentNode;
      label.firstChild.nodeValue = 'Name des Abschnitts';
      name.placeholder = 'z. B. Leber';
      var kopf = el('div', 'so-bs-kopf');
      b.insertBefore(kopf, label);
      kopf.appendChild(label);
      var nur = b.querySelector('.so-bs-nur'); if (nur) { kopf.appendChild(nur); nur.querySelector('select').addEventListener('change', function () { schmutzig(); gliederung(); }); }   // Abschnitt nur für ein Geschlecht
      var umschalten = el('button', 'secondary', 'Als Text bearbeiten'); umschalten.type = 'button';
      var weg = el('button', 'secondary', 'Abschnitt löschen'); weg.type = 'button'; weg.setAttribute('data-loeschen', 'Abschnitt mit allen Bausteinen entfernen?');
      kopf.appendChild(umschalten); kopf.appendChild(weg);
      var huelle = el('div', 'so-bs-tab'), tab = el('table'), kopfzeile = el('tr');
      [['g', ''], ['art', 'Art'], ['t', 'Text im Befund'], ['icd', 'ICD-10'], ['dx', 'Diagnosetext'], ['rel', 'Dauer/akut'], ['seite', 'Seite'], ['weg', '']].forEach(function (x) { var th = el('th', x[0], x[1]); th.scope = 'col'; kopfzeile.appendChild(th); });
      var thead = el('thead'), rumpf = el('tbody');
      thead.appendChild(kopfzeile); tab.appendChild(thead); tab.appendChild(rumpf); huelle.appendChild(tab);
      var tasten = el('p', 'hinweis so-bs-tasten', 'Enter: nächste Zeile · Alt + ↑/↓: Zeile verschieben · Alt + 1/2/3: Normal/Neutral/Auffällig. Diagnose und Seite (R rechts, L links, B beidseits) gelten nur mit ICD-Code.');
      b.insertBefore(huelle, text); b.insertBefore(tasten, text);
      var zeilen = lesen(text.value), alsText = false;
      function zurueck() { text.value = schreiben(zeilen); schmutzig(); gliederung(); }
      function zeichnen(fokus, feld) {
        while (rumpf.firstChild) rumpf.removeChild(rumpf.firstChild);
        if (!zeilen.length || zeilen[zeilen.length - 1].t !== '') zeilen.push({art: 'o', t: '', icd: '', dx: '', rel: 'akut', seite: ''});
        zeilen.forEach(function (z, i) {
          var letzte = i === zeilen.length - 1, tr = el('tr', letzte ? 'neu' : '');
          var td = function (inhalt, klasse) { var c = el('td', klasse || ''); if (inhalt) c.appendChild(inhalt); tr.appendChild(c); return c; };
          var griff = window.Praxisherz.griff();
          td(letzte ? null : griff, 'so-bs-g');
          var um = el('span', 'so-um'); um.setAttribute('role', 'group'); um.setAttribute('aria-label', 'Art');
          ARTEN.forEach(function (a) {
            var k = el('button', a[0] + (z.art === a[0] ? ' an' : ''), a[1]); k.type = 'button'; k.setAttribute('aria-pressed', z.art === a[0] ? 'true' : 'false');
            k.addEventListener('click', function () { z.art = a[0]; zurueck(); zeichnen(i, 't'); });
            um.appendChild(k);
          });
          td(um, 'so-bs-art');
          var feld = function (schluessel, max, titel, platz) {
            var f = el('input'); f.type = 'text'; f.value = z[schluessel]; f.maxLength = max; f.setAttribute('aria-label', titel); f.setAttribute('data-f', schluessel); if (platz) f.placeholder = platz;
            f.addEventListener('input', function () {
              z[schluessel] = schluessel === 'icd' ? f.value.toUpperCase().trim() : f.value;
              if (schluessel === 'icd') f.classList.toggle('fehler', !icdGueltig(z.icd));
              zurueck();
              if (letzte && z.t !== '') zeichnen(i, schluessel);   // aus der leeren Zeile wurde ein Baustein: neue leere Zeile darunter
            });
            return f;
          };
          var t = feld('t', 120, 'Text im Befund', letzte ? 'Neuer Baustein …' : '');
          td(t, 'so-bs-t');
          var icd = feld('icd', 8, 'ICD-10-Code', 'ICD-10'); icd.classList.toggle('fehler', !icdGueltig(z.icd));
          td(icd, 'so-bs-icd');
          td(feld('dx', 120, 'Diagnosetext', z.icd ? 'wie Text im Befund' : 'Diagnosetext'), 'so-bs-dx');
          var wahl = function (schluessel, titel, werte) {
            var w = el('select'); w.setAttribute('aria-label', titel);
            werte.forEach(function (x) { var o = el('option', '', x[1]); o.value = x[0]; o.selected = z[schluessel] === x[0]; w.appendChild(o); });
            w.addEventListener('change', function () { z[schluessel] = w.value; zurueck(); });
            return w;
          };
          td(wahl('rel', 'Dauerdiagnose oder akut', [['akut', 'akut'], ['dauer', 'dauer']]), 'so-bs-rel');
          var seite = wahl('seite', 'Seite der Diagnose: R rechts, L links, B beidseits', [['', '–'], ['R', 'R'], ['L', 'L'], ['B', 'B']]); seite.title = 'R = rechts, L = links, B = beidseits';
          td(seite, 'so-bs-seite');
          var l = null;
          if (!letzte) {
            l = ib('loeschen', 'Baustein entfernen', 'rot'); l.setAttribute('data-loeschen', 'Baustein entfernen?');
            l.addEventListener('click', function () { zeilen.splice(i, 1); zurueck(); zeichnen(); });
          }
          td(l, 'so-bs-weg');
          tr.addEventListener('keydown', function (e) {
            var f = e.target.getAttribute && e.target.getAttribute('data-f');
            if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); if (i + 1 < zeilen.length) fokussieren(i + 1, 't'); return; }
            if (!e.altKey || letzte) return;
            if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
              var nach = i + (e.key === 'ArrowUp' ? -1 : 1);
              e.preventDefault();
              if (nach < 0 || nach >= zeilen.length - 1) return;
              zeilen.splice(nach, 0, zeilen.splice(i, 1)[0]); zurueck(); zeichnen(nach, f || 't');
            } else if (/^[123]$/.test(e.key)) { e.preventDefault(); z.art = ARTEN[+e.key - 1][0]; zurueck(); zeichnen(i, f || 't'); }
          });
          rumpf.appendChild(tr);
        });
        if (fokus != null) fokussieren(fokus, feld);
      }
      function fokussieren(i, feld) {
        var tr = rumpf.children[i], f = tr && tr.querySelector('[data-f="' + (feld || 't') + '"]');
        if (f) { f.focus(); var n = f.value.length; try { f.setSelectionRange(n, n); } catch (x) { /* nicht jedes Feld kann das */ } }
      }
      umschalten.addEventListener('click', function () {
        alsText = !alsText;
        if (!alsText) zeilen = lesen(text.value);
        b.classList.toggle('als-text', alsText);
        umschalten.textContent = alsText ? 'Als Tabelle bearbeiten' : 'Als Text bearbeiten';
        if (!alsText) zeichnen(); else text.focus();
      });
      text.addEventListener('input', function () { schmutzig(); });
      text.addEventListener('change', function () { gliederung(); });
      name.addEventListener('input', function () { schmutzig(); gliederung(); });
      weg.addEventListener('click', function () {
        var alle = bloecke(), i = alle.indexOf(b);
        b.remove(); schmutzig();
        waehlen(alle[i + 1] || alle[i - 1] || teile[0]);
      });
      b._zahl = function () { return lesen(text.value).length; };
      b._name = function () { return name.value.trim() || '(ohne Namen)'; };
      b._fokus = function () { name.focus(); };
      if (schreib) b.appendChild(schreib);
      // Zeilen ordnen am Griff (Maus oder Finger); Alt + Pfeil behandelt die Tabelle selbst, weil dabei das Feld gewählt bleibt
      window.Praxisherz.ziehen(rumpf, {zeile: 'tr:not(.neu)', griff: '.zieh-griff', nurGriff: true, tastatur: false,
        name: function (tr) { return tr.querySelector('[data-f="t"]').value; },
        fertig: function (e) {
          var alle = Array.prototype.slice.call(rumpf.children), von = alle.indexOf(e.zeile), vor = e.vor ? alle.indexOf(e.vor) : zeilen.length - 1;
          zeilen.splice(vor > von ? vor - 1 : vor, 0, zeilen.splice(von, 1)[0]); zurueck(); zeichnen();
        }});
      zeichnen();
    }

    function waehlen(ziel) {
      gewaehlt = ziel;
      bloecke().concat(teile).forEach(function (x) { x.hidden = x !== ziel; });
      var i = bloecke().indexOf(ziel);
      try { sessionStorage.setItem(merk, i >= 0 ? 'o' + i : 't' + teile.indexOf(ziel)); } catch (x) { /* ohne Speicher: nichts merken */ }
      gliederung();
    }
    function teilZahl(t) {
      var p = t.querySelector('textarea[name="procedere"], textarea[name="indikation"]');
      if (p) return p.value.split(/\r?\n/).filter(function (z) { return z.trim() !== ''; }).length;
      var h = t.querySelectorAll('input[name="werte[]"]');
      return h.length ? t.querySelectorAll('input[name="werte[]"]:checked').length : null;
    }
    function gliederung() {
      while (gl.firstChild) gl.removeChild(gl.firstChild);
      gl.appendChild(el('h3', '', 'Abschnitte'));
      var liste = el('ol', 'so-gl'); liste.setAttribute('data-so-abschnitte', '');
      var alle = bloecke();
      alle.forEach(function (b, i) {
        var li = el('li', b === gewaehlt ? 'an' : '');
        var griff = window.Praxisherz.griff();
        var knopf = el('button', 'so-gl-knopf'); knopf.type = 'button';
        knopf.appendChild(el('span', 'so-gl-text', b._name()));
        var nw = b.querySelector('.so-bs-nur select'); if (nw && nw.value) knopf.appendChild(el('span', 'tag so-gl-nur', nw.value === 'm' ? 'nur m' : 'nur w'));
        knopf.appendChild(el('span', 'so-gl-zahl', String(b._zahl())));
        knopf.title = 'Anklicken zum Bearbeiten, ziehen oder Alt + ↑/↓ zum Sortieren';
        knopf.addEventListener('click', function () { waehlen(b); });
        li.appendChild(griff); li.appendChild(knopf);
        liste.appendChild(li);
      });
      gl.appendChild(liste);
      var plus = el('button', 'so-gl-plus'); plus.type = 'button'; plus.appendChild(sym('plus')); plus.appendChild(document.createTextNode('Abschnitt'));
      plus.addEventListener('click', function () {
        var b = el('div', 'so-bs'); b.setAttribute('data-so-organ', '');
        var id = el('input'); id.type = 'hidden'; id.name = 'organ[' + naechste + '][id]';
        var label = el('label', '', 'Abschnitt'), name = el('input'); name.name = 'organ[' + naechste + '][name]'; name.maxLength = 60;
        label.appendChild(name);
        var text = el('textarea'); text.name = 'organ[' + naechste + '][text]'; text.rows = 8; text.setAttribute('aria-label', 'Bausteine');
        var nurLabel = el('label', 'so-bs-nur', 'Gilt für'), nurWahl = el('select'); nurWahl.name = 'organ[' + naechste + '][nur]';
        [['', 'für alle'], ['m', 'nur männlich'], ['w', 'nur weiblich']].forEach(function (x) { var op = el('option', '', x[1]); op.value = x[0]; nurWahl.appendChild(op); });
        nurLabel.appendChild(nurWahl);
        naechste++;
        b.appendChild(id); b.appendChild(label); b.appendChild(nurLabel); b.appendChild(text);
        kasten.appendChild(b);
        einrichten(b); schmutzig(); waehlen(b); b._fokus();
      });
      gl.appendChild(plus);
      gl.appendChild(el('h3', '', 'Sonstiges'));
      var rest = el('ol', 'so-gl');
      teile.forEach(function (t) {
        var li = el('li', t === gewaehlt ? 'an' : ''), knopf = el('button', 'so-gl-knopf'); knopf.type = 'button';
        knopf.appendChild(el('span', 'so-gl-text', t.getAttribute('data-so-teil')));
        var n = teilZahl(t); if (n != null) knopf.appendChild(el('span', 'so-gl-zahl', String(n)));
        knopf.addEventListener('click', function () { waehlen(t); });
        li.appendChild(knopf); rest.appendChild(li);
      });
      gl.appendChild(rest);
    }

    window.Praxisherz.ziehen(gl, {zeile: 'ol[data-so-abschnitte] > li', griff: '.zieh-griff', listen: 'ol[data-so-abschnitte]', name: function (li) { return li.querySelector('.so-gl-text').textContent; },
      fertig: function (e) {
        var lis = Array.prototype.slice.call(e.liste.children), alle = bloecke(), b = alle[lis.indexOf(e.zeile)];
        kasten.insertBefore(b, e.vor ? alle[lis.indexOf(e.vor)] : null); schmutzig(); gliederung();
        if (e.taste) { var k = gl.querySelectorAll('.so-gl-knopf')[bloecke().indexOf(b)]; if (k) k.focus(); }
      }});
    form.classList.add('so-ed-js');
    gl.hidden = false;
    var start = bloecke()[0] || teile[0];
    try {
      var m = /^([ot])(\d+)$/.exec(sessionStorage.getItem(merk) || '');
      if (m) start = (m[1] === 'o' ? bloecke() : teile)[+m[2]] || start;
    } catch (x) { /* ohne Speicher: erster Abschnitt */ }
    waehlen(start);
    teile.forEach(function (t) { t.addEventListener('input', schmutzig); t.addEventListener('change', function () { schmutzig(); gliederung(); }); });
    // Pflichtfeld in einem gerade nicht gezeigten Teil: dorthin wechseln, statt dass das Speichern stumm scheitert.
    form.addEventListener('invalid', function (e) { var t = e.target.closest('[data-so-teil], [data-so-organ]'); if (t && t.hidden) waehlen(t); }, true);
    form.addEventListener('submit', function () { geaendert = false; });
    window.addEventListener('beforeunload', function (e) { if (geaendert) { e.preventDefault(); e.returnValue = ''; } });
  })();
})();
