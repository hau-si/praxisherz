/*
 * Editor eines Fragebogens (Editor 1, Wahl des Nutzers 22.12.2026): links die Abschnitte mit Suche, in der Mitte die gewählte Frage, rechts die echte Patientenansicht.
 * Jede Änderung wird von selbst als Entwurf gespeichert; für Patienten gilt sie erst nach „Übernehmen“. Was der Patient auf welchem Weg sieht, entscheidet der
 * Praxisserver (Entwurf::vorschau, dieselben Schritte wie beim Schicken); die Vorschau zeigt es mit dem Programm des Briefkastens. Alle Texte als textContent.
 */
(function () {
  'use strict';
  var F = window.FbBausteine;
  var meta = document.querySelector('meta[name="praxisherz-csrf"]');
  var csrf = meta ? meta.getAttribute('content') : '';
  var basis = (location.pathname.match(/^\/[a-z0-9-]+/) || ['/fragebogen'])[0];

  function el(tag, klasse, text) {
    var e = document.createElement(tag);
    if (klasse) e.className = klasse;
    if (text !== undefined && text !== null) e.textContent = text;
    return e;
  }

  function editor() {
    var quelle = document.getElementById('fb-daten');
    var liste = document.querySelector('[data-fb-bausteine]');
    var gl = document.querySelector('[data-fb-gliederung]');
    if (!quelle || !liste || !gl) return;
    var form = document.querySelector('.fb-editor-form');
    var ed = document.querySelector('.fb-ed');
    var daten = JSON.parse(quelle.textContent);
    var typen = daten.typen;
    var bausteine = daten.bausteine;
    var suche = document.querySelector('[data-fb-gl-suche]');
    var mitte = document.querySelector('.fb-ed-mitte'), naechste = document.querySelector('[data-fb-naechste]');
    var gew = bausteine.length ? 0 : -1;   // gewählter Baustein (in der Mitte steht nur dieser)
    var offen = {};                        // aufgeklappte Bereiche je Baustein („<id>:<bereich>“)
    var zu = {};                           // zugeklappte Abschnitte (Name)
    var umbenennen = '';                   // Abschnitt (Kennung seiner ersten Frage), dessen Name gerade geändert wird
    var feld = function (beschr, eingabe, breit) { var l = el('label', breit ? 'breit' : ''); l.appendChild(document.createTextNode(beschr)); l.appendChild(eingabe); return l; };
    var input = function (wert, laenge, typ) { var i = el('input'); i.type = typ || 'text'; if (laenge) i.maxLength = laenge; i.value = wert === undefined || wert === null ? '' : String(wert); return i; };
    var knopf = function (klasse, text, aktion) { var k = el('button', klasse, text); k.type = 'button'; k.addEventListener('click', aktion); return k; };
    var ib = function (name, titel, klasse) {
      var b = el('button', 'ib' + (klasse ? ' ' + klasse : ''));
      b.type = 'button'; b.title = titel; b.setAttribute('aria-label', titel);
      b.appendChild(window.Praxisherz.symbol(name));   // gemeinsame Symbole der Basis (core.js)
      return b;
    };
    var haken = function (text, an, setzen) {
      var l = el('label', 'fb-check'); var c = el('input'); c.type = 'checkbox'; c.checked = !!an;
      c.addEventListener('change', function () { setzen(c.checked); });
      l.appendChild(c); l.appendChild(document.createTextNode(' ' + text));
      return l;
    };
    function nachId(id) { return bausteine.filter(function (b) { return b.id === id; })[0]; }
    function kurz(t, n) { return t.length > n ? t.slice(0, n - 2) + ' …' : t; }

    function stufenText(b) { return (b.stufen || []).map(function (x) { return x.ab + ': ' + x.text; }).join('\n'); }
    function stufenLesen(t) {
      return t.split('\n').map(function (z) { var m = z.match(/^\s*(-?\d+(?:[.,]\d+)?)\s*[:=]\s*(.+)$/); return m ? {ab: parseFloat(m[1].replace(',', '.')), text: m[2].trim()} : null; })
        .filter(function (x) { return x; });
    }
    var FREI = ['text', 'textlang', 'datum', 'zahl', 'telefon', 'email', 'zeichnung'];   // Bedingung hier: ausgefüllt / leer
    function frei(b) { return FREI.indexOf(b.typ) >= 0; }
    var FACH = F.FACH;                                      // Rauchen, Größe und Gewicht (bausteine.js)
    function bedingbar(b) { return ['janein', 'auswahl', 'mehrfach', 'skala'].indexOf(b.typ) >= 0 || frei(b) || !!(FACH[b.typ] && FACH[b.typ].werte); }
    function bedingung(ziel) { return frei(ziel) ? {id: ziel.id, op: 'gefuellt'} : {id: ziel.id, wert: werte(ziel)[0][0]}; }
    function neuerBaustein(t) {
      var b = {id: F.neueId(bausteine.map(function (x) { return x.id; })), typ: t, frage: '', pflicht: false};
      if (t === 'auswahl' || t === 'mehrfach') b.optionen = [{text: '', punkte: 0}, {text: '', punkte: 0}];
      if (t === 'skala') { b.min = 0; b.max = 5; b.links = ''; b.rechts = ''; }
      if (t === 'info') b.text = '';
      if (t === 'ergebnis') { b.rechnung = 'summe'; b.felder = []; b.stufen = []; }
      return window.FbBausteine.vorgeben(b);
    }
    /** Fertige Gruppe „Einwilligungen“ (Wortlaut der Basis); $nurFehlende: nur Fragen, deren Bedeutung im Bogen noch fehlt. Ein „Ja“ gilt nur mit Unterschrift. */
    var EINW = ['einwilligung', 'einwilligung_sms', 'einwilligung_erinnerung'];
    function bedeutungDa(feldName) { return bausteine.some(function (b) { return Array.isArray(b[feldName]); }); }
    function einwilligungen(nurFehlende) {
      var o = [];
      (daten.einwilligungen || []).forEach(function (v) {
        if (nurFehlende && EINW.some(function (f) { return Array.isArray(v[f]) && bedeutungDa(f); })) return;
        var b = JSON.parse(JSON.stringify(v));
        if (bausteine.some(function (x) { return x.id === b.id; })) b.id = F.neueId(bausteine.map(function (x) { return x.id; }));
        bausteine.push(b);             // kurz einhängen, damit keine Kennung doppelt vergeben wird
        o.push(b);
      });
      if (o.length) bausteine.splice(bausteine.length - o.length, o.length);
      return o;
    }
    /** Höchstens ein Hinweis über der Gliederung; eingefügt wird nur auf Knopfdruck, gültig erst mit „Übernehmen“. */
    var versWahl = document.querySelector('[data-fb-versicherung]');
    var hinweisZeile = document.querySelector('[data-fb-bogen-hinweis]');
    function bogenHinweis() {
      if (!versWahl || !hinweisZeile) return;
      var titel = (document.querySelector('.fb-editor-form [name="titel"]') || {}).value || '';
      var fehlt = (versWahl.value === 'privat' || versWahl.value === 'gesetzlich') && EINW.some(function (f) { return !bedeutungDa(f); });
      var offenVers = versWahl.value === '-' && (/aufnahme/i.test(titel) || bausteine.some(function (b) { return /privat.{0,12}(versichert|versicherung|kranken)/i.test((b.frage || '') + ' ' + (b.optionen || []).map(function (o) { return o.text; }).join(' ')); }));
      var alt = fehlt && bausteine.some(function (b) { return b.id === 'erinnerung' && b.typ === 'mehrfach'; });
      hinweisZeile.hidden = !fehlt && !offenVers;
      hinweisZeile.firstChild.textContent = fehlt ? 'Diesem Bogen fehlen Fragen nach der Einwilligung in E-Mail, SMS und Erinnerungen.' + (alt ? ' Die bisherige Frage „Erinnerungen“ können Sie danach entfernen.' : '')
        : 'Für wen ist dieser Bogen? Bitte oben wählen, dann steht es nach dem Ausfüllen auch beim Patienten.';
      hinweisZeile.querySelector('button').hidden = !fehlt;
    }
    if (versWahl) {
      versWahl.addEventListener('change', bogenHinweis);
      var titelFeld = document.querySelector('.fb-editor-form [name="titel"]');
      if (titelFeld) titelFeld.addEventListener('input', bogenHinweis);
      document.querySelector('[data-fb-einw-einfuegen]').addEventListener('click', function () {
        var letzte = -1;
        bausteine.forEach(function (b, i) { if (b.typ === 'unterschrift') letzte = i; });
        var dazu = einwilligungen(true);
        if (letzte < 0) {
          letzte = bausteine.length;
          bausteine.push({id: F.neueId(bausteine.map(function (x) { return x.id; })), typ: 'unterschrift', frage: 'Bitte bestätigen Sie Ihre Angaben mit Ihrer Unterschrift', pflicht: true, akte: false});
        }
        Array.prototype.splice.apply(bausteine, [letzte, 0].concat(dazu));
        waehlen((dazu[0] || bausteine[letzte]).id);
      });
    }

    /** Geschützte Frage („immer bei Privat“), die Privatpatienten nicht oder nicht in der Vertretung bekommen: Grund, sonst ''. */
    function schutzFehlt(b, i, tiefe) {
      if (!b.immer_privat && !tiefe) return '';
      var nur = b.nur || {};
      if (nur.versicherung && nur.versicherung.indexOf('privat') < 0) return 'Privatpatienten bekommen diese Frage nicht.';
      if (nur.vertretung === 'nein') return 'Privatpatienten in der Vertretung bekommen diese Frage nicht.';
      if (nur.vertretung === 'ja') return 'Privatpatienten bekommen diese Frage nur in der Vertretung.';
      if (nur.geschlecht || nur.alter_min !== undefined || nur.alter_max !== undefined) return tiefe ? 'x' : 'Nur ein Teil der Privatpatienten bekommt diese Frage (Alter oder Geschlecht).';
      if (tiefe && !b.immer_privat) return 'x';
      var ziel = b.wenn && b.wenn.id && (tiefe || 0) < 80 ? bausteine.slice(0, i).filter(function (f) { return f.id === b.wenn.id; })[0] : null;
      return ziel && schutzFehlt(ziel, bausteine.indexOf(ziel), (tiefe || 0) + 1) ? 'Diese Frage hängt an einer anderen, die nicht alle Privatpatienten bekommen oder beantworten. Bitte „immer zeigen“ wählen oder auch die Frage davor schützen.' : '';
    }
    /** Selten gebrauchte Angaben: eingeklappt, der Stand steht daneben; bleibt beim Neuzeichnen offen, wenn es offen war. */
    function klapp(b, name, titel, stand, gesetzt) {
      var d = el('details', 'fb-extra breit');
      var schluessel = b.id + ':' + name;
      d.open = offen[schluessel] === undefined ? !!gesetzt : offen[schluessel];
      d.addEventListener('toggle', function () { offen[schluessel] = d.open; });
      var s = el('summary', '', titel);
      s.appendChild(el('span', 'fb-stand', ' (' + stand + ')'));
      d.appendChild(s);
      var innen = el('div', 'fb-bs-mehr');
      d.appendChild(innen);
      return {d: d, innen: innen};
    }
    function akteStand(b) {
      if (b.eintrag && typeof b.eintrag === 'object') return 'eigener Eintrag' + (b.eintrag.titel ? ' „' + b.eintrag.titel + '“' : '');
      if (b.eintrag) return 'Eintragstyp';
      return b.akte === false ? 'nicht im Akteneintrag' : 'mit dem Bogen';
    }

    function werte(b) {
      if (b.typ === 'janein') return [['ja', 'Ja'], ['nein', 'Nein']];
      if (b.typ === 'skala') { var o = []; for (var i = b.min || 0; i <= (b.max === undefined ? 5 : b.max); i++) o.push([i, String(i)]); return o; }
      if (FACH[b.typ] && FACH[b.typ].werte) return FACH[b.typ].werte;
      return (b.optionen || []).map(function (x, i) { return [i, x.text]; });
    }

    // ---- Wählen, Einfügen, Entfernen ----
    function waehlen(id, sichtBleibt) {
      var vorher = (bausteine[gew] || {}).id;
      bausteine.forEach(function (b, i) { if (b.id === id) gew = i; });
      alsPassend();
      ersteSeite = false;
      zeichnen();
      if (sichtBleibt) return;
      sicht('frage', true);
      // Lange Bögen: Liegt der Anfang der neuen Frage über dem sichtbaren Bereich, dorthin rollen (unter die haftende Leiste).
      if (id !== vorher && mitte.getBoundingClientRect().top < document.querySelector('.fb-ed-leiste').getBoundingClientRect().bottom) mitte.scrollIntoView({block: 'start'});
    }
    naechste.addEventListener('click', function () { if (bausteine[gew + 1]) waehlen(bausteine[gew + 1].id); });
    function dazu(neue, id) {
      bausteine = F.einfuegen(bausteine, id || (bausteine[gew] || {}).id, neue);
      waehlen(neue[0].id);
      var f = liste.querySelector('.fb-bs-frage');
      if (f) f.focus();
    }
    function folgefrage(b, wenn) {
      var neu = neuerBaustein('text');
      neu.wenn = wenn;
      if (b.nur) neu.nur = JSON.parse(JSON.stringify(b.nur));      // gilt für dieselben Patienten wie die Frage davor
      dazu([neu], b.id);
    }
    /** Fragen, die unmittelbar an dieser Antwort hängen (wert) bzw. bei freien Eingaben an „ausgefüllt“ oder „leer“ (op). */
    function folgefragen(b, wert, op) {
      return bausteine.filter(function (c) { return c.wenn && c.wenn.id === b.id && (op ? c.wenn.op === op : !c.wenn.op && String(c.wenn.wert) === String(wert)); });
    }
    function entfernen(ids) {
      var alt = bausteine[gew], vor = bausteine.slice(0, gew).filter(function (b) { return ids.indexOf(b.id) < 0; }).pop();
      bausteine = F.entfernen(bausteine, ids);
      var bleibt = alt && ids.indexOf(alt.id) < 0 ? alt : vor || bausteine[0];
      gew = bleibt ? bausteine.indexOf(bleibt) : -1;
      zeichnen();
    }

    // ---- Links: Abschnitte, Fragen, Suche; anklicken wählt, ziehen (oder Alt + Pfeil) verschiebt ----
    function kurztext(b) {
      var t = (b.frage || '').trim();
      if (!t && b.typ === 'info') t = (b.text || '').trim().split('\n')[0];
      if (!t) return b.typ === 'info' ? 'Hinweistext' : '(noch ohne Text)';
      return kurz(t, 70);
    }
    /** Bedingung zeigt auf eine frühere, dafür geeignete Frage? */
    function wennGueltig(b, i) {
      return bausteine.slice(0, i).some(function (f) { return f.id === b.wenn.id && bedingbar(f) && (frei(f) ? !!b.wenn.op : werte(f).some(function (w) { return String(w[0]) === String(b.wenn.wert); })); });
    }
    function wegeAn() {
      return bogenVers() === '' && bausteine.some(function (b) { return b.nur && b.nur.versicherung; });
    }
    function vertretungAn() { return bausteine.some(function (b) { return b.nur && b.nur.vertretung; }); }
    /** Für wen der ganze Bogen ist: '' = alle, sonst privat | gesetzlich („-“ = noch nicht festgelegt, zählt wie alle). */
    function bogenVers() { var v = versWahl ? versWahl.value : ''; return v === '-' ? '' : v; }
    function versUmschalten(b, art) {
      var nur = b.nur = b.nur || {}, da = nur.versicherung || ['gesetzlich', 'privat'], andere = art === 'privat' ? 'gesetzlich' : 'privat';
      // Eine der beiden bleibt immer an: Abwählen der letzten schaltet auf die andere um.
      if (da.indexOf(art) < 0) delete nur.versicherung; else nur.versicherung = [andere];
      nurAufraeumen(b);
    }
    function vertretungSetzen(b, wert) { b.nur = b.nur || {}; if (wert) b.nur.vertretung = wert; else delete b.nur.vertretung; nurAufraeumen(b); }
    function nurAufraeumen(b) { if (b.nur && !Object.keys(b.nur).some(function (k) { return b.nur[k] !== undefined; })) delete b.nur; }
    function marke(b, buchstabe, an, was, schalten) {
      var k = knopf('fb-gpv ' + buchstabe.toLowerCase() + (an ? ' an' : ''), buchstabe, function () { schalten(); zeichnen(); });
      k.title = was + (an ? ': ja' : ': nein') + ' – anklicken zum Ändern';
      k.setAttribute('aria-label', was + ': ' + kurztext(b));
      k.setAttribute('aria-pressed', String(an));
      return k;
    }
    function zeileZeichnen(b, i, tiefe, eltern) {
      var li = el('li', 'fb-gl-zeile' + (i === gew ? ' an' : '') + (b.typ === 'info' ? ' info' : '') + (tiefe ? ' folge' : ''));
      li.setAttribute('data-id', b.id);
      li.appendChild(window.Praxisherz.griff());
      var k = knopf('fb-gl-knopf', '', function () { waehlen(b.id); });
      if (i === gew) k.setAttribute('aria-current', 'true');
      k.title = 'Bearbeiten (Alt + Pfeil nach oben/unten verschiebt)';
      var text = el('span', 'fb-gl-text', kurztext(b));
      var n = F.familie(bausteine, b.id).length - 1;
      if (n && !tiefe) text.appendChild(el('span', 'fb-gl-folgen', ' → ' + (n === 1 ? '1 Frage' : n + ' Fragen')));
      k.appendChild(text);
      var art = [];
      if (b.pflicht) art.push('Pflicht');
      if (b.typ === 'info') art.push('Hinweistext');
      if (b.typ === 'ergebnis') art.push('nur Praxis');
      if (b.arzt) art.push('für den Arzt');
      if (b.nur && b.nur.vertretung === 'ja') art.push('nur Vertretung');
      if (b.nur && (b.nur.geschlecht || b.nur.alter_min !== undefined || b.nur.alter_max !== undefined)) art.push('nur bestimmte Patienten');
      if (art.length) k.appendChild(el('span', 'fb-gl-art', art.join(' · ')));
      if (b.wenn && b.wenn.id && !eltern) k.appendChild(el('span', 'tag err', 'Bedingung passt nicht mehr'));
      if (F.luecke(b, bausteine)) k.appendChild(el('span', 'tag warn', 'Text fehlt'));
      if (schutzFehlt(b, i)) k.appendChild(el('span', 'tag err', 'fehlt bei Privat'));
      li.appendChild(k);
      if (wegeAn() || vertretungAn()) {
        var m = el('span', 'fb-gpv-reihe'), v = (b.nur && b.nur.versicherung) || ['gesetzlich', 'privat'];
        if (wegeAn()) {
          m.appendChild(marke(b, 'G', v.indexOf('gesetzlich') >= 0, 'Gesetzlich', function () { versUmschalten(b, 'gesetzlich'); }));
          m.appendChild(marke(b, 'P', v.indexOf('privat') >= 0, 'Privat', function () { versUmschalten(b, 'privat'); }));
        }
        if (vertretungAn()) m.appendChild(marke(b, 'V', !(b.nur && b.nur.vertretung === 'nein'), 'Vertretung', function () { vertretungSetzen(b, b.nur && b.nur.vertretung === 'nein' ? '' : 'nein'); }));
        li.appendChild(m);
      }
      return li;
    }
    var leert = false;
    function abschnittZeichnen(a, nr) {
      var li = el('li', 'fb-gl-abschnitt'), id = a.liste[0].id;
      li.setAttribute('data-abschnitt', nr);
      li.appendChild(window.Praxisherz.griff());
      if (umbenennen === id) {
        var i = input(a.name, 40);
        i.setAttribute('aria-label', 'Name des Abschnitts');
        i.placeholder = 'Name des Abschnitts';
        var fertig = function () { if (umbenennen !== id || leert) return; umbenennen = ''; var b = nachId(id); if (b) { if (i.value.trim()) b.abschnitt = i.value.trim(); else delete b.abschnitt; } gliederungZeichnen(); merkenBald(); };
        i.addEventListener('blur', fertig);
        i.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); if (e.key === 'Escape') i.value = a.name; fertig(); } });
        li.appendChild(i);
        setTimeout(function () { if (i.isConnected) { i.focus(); i.select(); } }, 0);
        return li;
      }
      var k = knopf('fb-gl-titel', a.name, function () { zu[a.name] = !zu[a.name]; gliederungZeichnen(); });
      k.setAttribute('aria-expanded', String(!zu[a.name]));
      if (zu[a.name]) k.appendChild(el('small', '', ' ' + a.liste.length));
      li.appendChild(k);
      var stift = ib('bearbeiten', 'Abschnitt „' + a.name + '“ umbenennen (leer = auflösen)', 'klein');
      stift.addEventListener('click', function () { umbenennen = id; gliederungZeichnen(); });
      li.appendChild(stift);
      return li;
    }
    function suchtext(b) { return [b.frage, b.text, b.kurz, b.hilfe].concat((b.optionen || []).map(function (o) { return o.text; })).join(' ').toLowerCase(); }
    function gliederungZeichnen() {
      mitFokus(gl, function () {
        fassenZeichnen();
        var glOben = gl.scrollTop, wort = suche.value.toLowerCase().trim(), nr = 0, treffer = 0;
        var jetzt = bausteine[gew], wurzel = jetzt;
        for (var t = 0; wurzel && wurzel.wenn && nachId(wurzel.wenn.id) && t < 80; t++) wurzel = nachId(wurzel.wenn.id);
        var sichtbar = wurzel ? F.familie(bausteine, wurzel.id) : [];
        leert = true;                          // das Entfernen löst im Namensfeld ein „blur“ aus, das nicht zählt
        while (gl.firstChild) gl.removeChild(gl.firstChild);
        leert = false;
        F.gliedern(bausteine).forEach(function (a, n) {
          var zeilen = [];
          a.liste.forEach(function (b) {
            var i = nr++, eltern = b.wenn && b.wenn.id && wennGueltig(b, i) ? nachId(b.wenn.id) : null, tiefe = eltern ? 1 : 0;
            if (wort) {
              if (suchtext(b).indexOf(wort) < 0) return;
            } else if ((a.name && zu[a.name]) || (tiefe && sichtbar.indexOf(b.id) < 0)) return;   // Folgefragen stehen da, sobald eine aus der Gruppe gewählt ist
            zeilen.push(zeileZeichnen(b, i, tiefe, eltern));
          });
          treffer += zeilen.length;
          if (a.name && (!wort || zeilen.length)) gl.appendChild(abschnittZeichnen(a, n));
          zeilen.forEach(function (z) { gl.appendChild(z); });
        });
        gl.scrollTop = glOben;
        document.querySelector('[data-fb-leer]').hidden = bausteine.length > 0;
        document.querySelector('[data-fb-nichts]').hidden = !wort || treffer > 0;
        document.querySelector('[data-fb-gliedern]').hidden = !!wort || bausteine.length < 8 || bausteine.some(function (b) { return b.abschnitt; });
      });
    }
    window.Praxisherz.ziehen(gl, {
      zeile: '.fb-gl-zeile, .fb-gl-abschnitt', griff: '.zieh-griff', name: function (z) { return (z.querySelector('.fb-gl-text, .fb-gl-titel') || z).textContent; },
      darf: function () { return suche.value.trim() ? 'Bitte zuerst die Suche leeren.' : true; },
      fertig: function (e) {
        var g = F.gliedern(bausteine), wahl = bausteine[gew], neu, id = e.zeile.getAttribute('data-id');
        var vorId = e.vor && e.vor.getAttribute('data-id'), vorAb = e.vor && !vorId ? parseInt(e.vor.getAttribute('data-abschnitt'), 10) : -1;
        if (id) {
          // Vor einer Überschrift heißt: ans Ende des Abschnitts davor. Über der ersten Überschrift bleibt nur ihr eigener Anfang.
          neu = vorId ? F.bewegen(bausteine, id, vorId) : (vorAb === 0 ? F.bewegen(bausteine, id, g[0].liste[0].id) : F.bewegen(bausteine, id, '', vorAb > 0 ? vorAb - 1 : g.length - 1));
        } else {
          var von = parseInt(e.zeile.getAttribute('data-abschnitt'), 10), ziel = g.length;
          if (vorAb >= 0) ziel = vorAb;
          else if (vorId) g.forEach(function (a, n) { if (a.liste.some(function (b) { return b.id === vorId; })) ziel = a.liste[0].id === vorId ? n : n + 1; });
          if (von === ziel - 1 && e.taste) ziel = Math.min(g.length, ziel + 1);
          neu = F.abschnittBewegen(bausteine, von, ziel);
        }
        if (!neu) return false;
        bausteine = neu;
        gew = bausteine.indexOf(wahl);
        zeichnen();
        if (e.taste) { var k = gl.querySelector(id ? '[data-id="' + id + '"] .fb-gl-knopf' : '.fb-gl-titel'); if (k) k.focus(); }
        return true;
      }
    });
    suche.addEventListener('input', gliederungZeichnen);
    suche.addEventListener('keydown', function (e) { if (e.key === 'Escape' && suche.value) { e.stopPropagation(); suche.value = ''; gliederungZeichnen(); } });
    document.querySelector('[data-fb-gliedern] button').addEventListener('click', function () { var id = (bausteine[gew] || {}).id; bausteine = F.abschnitteVorschlagen(bausteine, daten.gliederung); waehlen(id, true); });
    // „Vorarzt und Vorsorge“ vor Kontakt und Unterschrift einsetzen (Vorsorge::einsatz), im Entwurf wie jede andere Änderung
    var vorsorge = document.querySelector('[data-fb-vorsorge]');
    if (vorsorge) vorsorge.querySelector('button').addEventListener('click', function () {
      var neu = F.kopieren(bausteine, daten.vorsorge.bausteine), i = bausteine.map(function (b) { return b.id; }).indexOf(daten.vorsorge.vor);
      if (i < 0) i = bausteine.length;
      if (daten.vorsorge.bausteine[0].abschnitt) neu[0].abschnitt = daten.vorsorge.bausteine[0].abschnitt;
      bausteine = bausteine.slice(0, i).concat(neu, bausteine.slice(i));
      waehlen(neu[0].id);
    });

    // Frühere Gruppen (Rauchen, Größe/Gewicht/BMI) erkannt: ein Knopf fasst sie zusammen, gültig wird es erst mit „Übernehmen“.
    var fassen = null;
    var gefasst = '';
    function fassenZeichnen() {
      if (fassen) fassen.remove();
      fassen = null;
      var neu = F.zusammenfassen(bausteine);
      if (!neu && !gefasst) return;
      fassen = el('div', 'fb-hinweis fb-fassen');
      if (neu) {
        fassen.appendChild(el('p', '', neu.was.join(' sowie ') + ': geht jetzt auf einer Karte statt in mehreren Fragen.'));
        neu.hinweise.forEach(function (h) { fassen.appendChild(el('p', '', h)); });
        fassen.appendChild(knopf('secondary', 'In einen Baustein zusammenfassen', function () {
          var wahl = bausteine[gew];
          bausteine = neu.bausteine;
          gefasst = neu.was.join(' sowie ');
          var ziel = bausteine.filter(function (b) { return FACH[b.typ] && (!wahl || wahl.id === b.id); })[0] || (wahl && nachId(wahl.id)) || bausteine[0];
          waehlen(ziel.id, true);
        }));
      } else {
        fassen.setAttribute('role', 'status');
        fassen.appendChild(el('p', '', gefasst + ': zusammengefasst. Es gilt erst nach „Übernehmen“.'));
      }
      gl.parentNode.insertBefore(fassen, gl);
    }

    // ---- Mitte: die gewählte Frage ----
    var ZEICHENBAR = 'input, select, textarea, button, summary';
    /** Neu zeichnen, ohne dass der Cursor verloren geht: Das Feld an derselben Stelle bekommt ihn wieder. */
    function mitFokus(kasten, tun) {
      var a = document.activeElement, drin = a && a !== kasten && kasten.contains(a), n = -1, von, bis;
      if (drin) { n = Array.prototype.indexOf.call(kasten.querySelectorAll(ZEICHENBAR), a); try { von = a.selectionStart; bis = a.selectionEnd; } catch (e) { /* kein Textfeld */ } }
      tun();
      if (n < 0 || (document.activeElement && document.activeElement !== document.body)) return;
      var neu = kasten.querySelectorAll(ZEICHENBAR)[n];
      if (!neu || neu.tagName !== a.tagName) return;
      neu.focus({preventScroll: true});
      if (typeof von === 'number') try { neu.setSelectionRange(von, bis); } catch (e) { /* kein Textfeld */ }
    }
    function zeichnen() {
      // Beim Neuzeichnen bleibt die Seite stehen: Höhe kurz festhalten, sonst springt der Browser nach oben.
      var oben = window.pageYOffset, zuletzt = liste.getAttribute('data-id'), jetzt;
      if (gew >= bausteine.length) gew = bausteine.length - 1;
      if (gew < 0 && bausteine.length) gew = 0;
      jetzt = (bausteine[gew] || {}).id || '';
      liste.style.minHeight = liste.offsetHeight + 'px';
      gliederungZeichnen();
      if (zuletzt === jetzt) mitFokus(liste, frageZeichnen); else frageZeichnen();
      liste.setAttribute('data-id', jetzt);
      // Nach „Rückgängig“ oder dem Löschen der Fragen wieder anbieten
      if (vorsorge) vorsorge.hidden = daten.vorsorge.bausteine.some(function (b) { return bausteine.some(function (x) { return x.id === b.id; }); });
      naechste.hidden = gew < 0 || gew >= bausteine.length - 1;
      bogenHinweis();
      alsZeichnen();
      liste.style.minHeight = '';
      window.scrollTo(window.pageXOffset, oben);
      vorschauZeigen();
      merkenBald();
    }
    /** Nach dem Verlassen eines Felds: erst danach neu zeichnen, damit der Cursor im nächsten Feld bleibt. */
    function zeichnenBald() { setTimeout(zeichnen, 0); }

    /** Folgefragen unter einer Antwort: jede mit einem Klick zu öffnen, dahinter „+ Folgefrage“. */
    function folgenZeile(b, wert, op) {
      var d = el('div', 'fb-folgen');
      folgefragen(b, wert, op).forEach(function (c) {
        var k = knopf('fb-folge', '→ ' + kurz(kurztext(c), 60), function () { waehlen(c.id); });
        k.title = 'Folgefrage bearbeiten';
        d.appendChild(k);
      });
      d.appendChild(knopf('fb-folge neu', '+ Folgefrage', function () { folgefrage(b, op ? {id: b.id, op: op} : {id: b.id, wert: wert}); }));
      return d;
    }
    function antwortenSetzen(b, neu) {
      var ohne = F.antwortenSetzen(bausteine, b, neu), weg = [];
      ohne.forEach(function (id) { weg = weg.concat(F.familie(bausteine, id)); });
      if (weg.length) entfernen(weg); else zeichnen();
    }
    function antworten(b, mehr) {
      var kasten = el('div', 'breit fb-antworten-ed');
      kasten.appendChild(el('span', 'fb-feldname', 'Antworten'));
      var bisher = function () { return b.optionen.map(function (o, i) { return {o: o, alt: i}; }); };
      var neueAntwort = function (stelle, texte) {
        var o = bisher();
        Array.prototype.splice.apply(o, [stelle, 0].concat((texte || ['']).map(function (t) {
          var teile = t.split('|').map(function (x) { return x.trim(); }), a = {text: teile[0].slice(0, 120), punkte: /^-?\d{1,2}$/.test(teile[1] || '') ? parseInt(teile[1], 10) : 0};
          if (teile[2]) a.kurz = teile[2].slice(0, 40);
          return {o: a, alt: -1};
        })));
        antwortenSetzen(b, o);
        var ziel = liste.querySelectorAll('.fb-antwort-text')[stelle + (texte ? texte.length - 1 : 0)];
        if (ziel) ziel.focus();
      };
      b.optionen.forEach(function (o, n) {
        var z = el('div', 'fb-antwort'), oben = el('div', 'fb-antwort-kopf');
        z.setAttribute('data-n', n);
        oben.appendChild(window.Praxisherz.griff());
        var t = input(o.text, 120);
        t.className = 'fb-antwort-text';
        t.placeholder = 'Antwort ' + (n + 1);
        t.setAttribute('aria-label', 'Antwort ' + (n + 1));
        t.addEventListener('input', function () { o.text = t.value; });
        t.addEventListener('change', zeichnenBald);
        t.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); neueAntwort(n + 1); } });
        // Eine Liste hineinkopieren: je Zeile eine Antwort (auch „Text | Punkte | Kurztext“)
        t.addEventListener('paste', function (e) {
          var zeilen = ((e.clipboardData && e.clipboardData.getData('text')) || '').split(/\r?\n/).map(function (x) { return x.trim(); }).filter(Boolean);
          if (zeilen.length < 2) return;
          e.preventDefault();
          if (o.text.trim()) neueAntwort(n + 1, zeilen); else { o.text = zeilen[0].split('|')[0].trim().slice(0, 120); neueAntwort(n + 1, zeilen.slice(1)); }
        });
        oben.appendChild(t);
        var s = b.id + ':antwort' + n, auf = offen[s] === undefined ? !!(o.punkte || o.kurz || o.allein) : offen[s];
        var m = ib('mehr', 'Punkte und Kurztext für die Akte');
        m.setAttribute('aria-expanded', String(auf));
        m.addEventListener('click', function () { offen[s] = !auf; zeichnen(); });
        oben.appendChild(m);
        var haengt = folgefragen(b, n).reduce(function (x, c) { return x + F.familie(bausteine, c.id).length; }, 0);
        var weg = ib('loeschen', 'Antwort entfernen', 'rot');
        weg.disabled = b.optionen.length <= (b.typ === 'mehrfach' ? 1 : 2);
        if (o.text.trim() || haengt) weg.setAttribute('data-loeschen', haengt ? 'Mit ' + (haengt === 1 ? '1 Folgefrage' : haengt + ' Folgefragen') + ' entfernen?' : 'Entfernen?');
        weg.addEventListener('click', function () { antwortenSetzen(b, bisher().filter(function (x) { return x.alt !== n; })); });
        oben.appendChild(weg);
        z.appendChild(oben);
        if (auf) {
          var zusatz = el('div', 'fb-antwort-mehr'), p = input(o.punkte || 0, 0, 'number'), ku = input(o.kurz, 40);
          p.min = -99; p.max = 99;
          p.addEventListener('input', function () { o.punkte = parseInt(p.value, 10) || 0; });
          ku.addEventListener('input', function () { if (ku.value.trim()) o.kurz = ku.value; else delete o.kurz; });
          zusatz.appendChild(feld('Punkte', p));
          zusatz.appendChild(feld('Kurztext für die Akte', ku));
          if (b.typ === 'mehrfach') zusatz.appendChild(haken('Wählt die anderen Antworten ab (z. B. „Nichts davon“)', o.allein, function (v) { if (v) o.allein = true; else delete o.allein; }));
          z.appendChild(zusatz);
        }
        z.appendChild(folgenZeile(b, n));
        kasten.appendChild(z);
      });
      kasten.appendChild(knopf('fb-folge neu', '+ Antwort', function () { neueAntwort(b.optionen.length); }));
      kasten.appendChild(haken('„Sonstiges“ mit Textfeld als letzte Antwort', b.sonstiges, function (v) { if (v) b.sonstiges = true; else delete b.sonstiges; }));
      mehr.appendChild(kasten);
    }
    window.Praxisherz.ziehen(liste, {
      zeile: '.fb-antwort', griff: '.zieh-griff', nurGriff: true, name: function (z) { return z.querySelector('.fb-antwort-text').value || 'Antwort'; },
      fertig: function (e) {
        var b = bausteine[gew], von = parseInt(e.zeile.getAttribute('data-n'), 10), vor = e.vor ? parseInt(e.vor.getAttribute('data-n'), 10) : b.optionen.length;
        if (vor === von || vor === von + 1) return false;
        var o = b.optionen.map(function (x, i) { return {o: x, alt: i}; }), x = o.splice(von, 1)[0];
        o.splice(vor > von ? vor - 1 : vor, 0, x);
        antwortenSetzen(b, o);
        return true;
      }
    });

    /** Art der Frage wechseln: Angaben, die beide Arten kennen, bleiben; Folgefragen bekommen eine Bedingung, die zur neuen Art passt. */
    function artSetzen(b, typ) {
      if (b.typ === typ) return;
      F.vorgabenWeg(b, typ);
      b.typ = typ;
      if ((typ === 'auswahl' || typ === 'mehrfach') && !b.optionen) b.optionen = neuerBaustein(typ).optionen;
      if (typ === 'skala' && b.max === undefined) { b.min = 0; b.max = 5; }
      if (typ === 'ergebnis' && !b.rechnung) { b.rechnung = 'summe'; b.felder = []; b.stufen = []; }
      F.vorgeben(b);
      bausteine.forEach(function (c, i) { if (c.wenn && c.wenn.id === b.id && bedingbar(b) && !wennGueltig(c, i)) c.wenn = bedingung(b); });
      zeichnen();
    }
    var HAEUFIG = [['text', 'Text'], ['janein', 'Ja/Nein'], ['auswahl', 'Auswahl'], ['mehrfach', 'Mehrere'], ['zahl', 'Zahl']];
    function artWahl(b) {
      var d = el('div', 'fb-art'), chips = el('div', 'vg-chips');
      chips.setAttribute('role', 'group');
      chips.setAttribute('aria-label', 'Art der Frage');
      HAEUFIG.forEach(function (h) {
        var k = knopf('vg-chip' + (b.typ === h[0] ? ' on' : ''), h[1], function () { artSetzen(b, h[0]); });
        k.setAttribute('aria-pressed', String(b.typ === h[0]));
        chips.appendChild(k);
      });
      var s = el('select'), selten = Object.keys(typen).filter(function (t) { return !HAEUFIG.some(function (h) { return h[0] === t; }); }), dabei = selten.indexOf(b.typ) >= 0;
      s.className = 'fb-art-mehr' + (dabei ? ' on' : '');
      s.setAttribute('aria-label', 'Weitere Arten');
      var kopf = el('option', '', 'mehr …'); kopf.value = ''; kopf.selected = !dabei; s.appendChild(kopf);
      selten.forEach(function (t) { var o = el('option', '', typen[t]); o.value = t; o.selected = t === b.typ; s.appendChild(o); });
      s.addEventListener('change', function () { if (s.value) artSetzen(b, s.value); else s.value = b.typ; });
      chips.appendChild(s);
      d.appendChild(el('span', 'fb-feldname', 'Art'));
      d.appendChild(chips);
      return d;
    }
    function chipReihe(name, wahl) {
      var d = el('div', 'vg-chips');
      d.setAttribute('role', 'group');
      d.setAttribute('aria-label', name);
      wahl.forEach(function (w) { var k = knopf('vg-chip' + (w[1] ? ' on' : ''), w[0], function () { w[2](); zeichnen(); }); k.setAttribute('aria-pressed', String(!!w[1])); d.appendChild(k); });
      return d;
    }

    function frageZeichnen() {
      while (liste.firstChild) liste.removeChild(liste.firstChild);
      var kopfText = document.querySelector('[data-fb-wahl-titel]'), b = bausteine[gew], i = gew;
      kopfText.textContent = b ? (b.typ === 'info' ? 'Hinweistext' : 'Frage') + ' ' + (gew + 1) + ' von ' + bausteine.length : 'Noch keine Frage';
      if (!b) { liste.appendChild(el('p', 'leerstand', 'Mit „+ Frage“ beginnen oder eine fertige Gruppe einfügen.')); return; }
      var kasten = el('div', 'fb-bs'), leiste = el('div', 'fb-bs-knoepfe');
      var kopie = ib('kopieren', 'Kopieren: steht gleich darunter und lässt sich in anderen Fragebögen einfügen');
      kopie.addEventListener('click', function () {
        var ids = F.familie(bausteine, b.id), teil = bausteine.filter(function (x) { return ids.indexOf(x.id) >= 0; });
        ablageSetzen(teil);
        dazu(F.kopieren(bausteine, teil));
      });
      var n = F.familie(bausteine, b.id).length - 1;
      var weg = ib('loeschen', 'Frage entfernen', 'rot');
      weg.setAttribute('data-loeschen', n ? 'Mit ' + (n === 1 ? '1 Folgefrage' : n + ' Folgefragen') + ' entfernen?' : 'Frage entfernen?');
      weg.addEventListener('click', function () { entfernen(F.familie(bausteine, b.id)); });
      leiste.appendChild(kopfText.cloneNode(true)).removeAttribute('data-fb-wahl-titel');
      leiste.appendChild(kopie); leiste.appendChild(weg);
      kasten.appendChild(leiste);

      // Folgefrage: woran sie hängt, mit einem Klick dorthin
      var ziel = b.wenn && b.wenn.id && wennGueltig(b, i) ? nachId(b.wenn.id) : null;
      if (ziel) {
        var wort = b.wenn.op ? (b.wenn.op === 'leer' ? 'nicht ausgefüllt' : 'ausgefüllt') : (werte(ziel).filter(function (w) { return String(w[0]) === String(b.wenn.wert); })[0] || ['', ''])[1];
        var zurueck = knopf('fb-folge', 'Folgefrage zu „' + kurz(kurztext(ziel), 50) + '“ → ' + wort, function () { waehlen(ziel.id); });
        zurueck.title = 'Zur Frage davor';
        kasten.appendChild(zurueck);
      }
      var frage = el('textarea'); frage.rows = 2; frage.maxLength = 300; frage.value = b.frage || '';
      frage.className = 'fb-bs-frage';
      frage.placeholder = b.typ === 'info' ? 'Überschrift (freiwillig)' : (b.typ === 'ergebnis' ? 'Name des Rechenfelds, z. B. CAT-Wert' : 'Was soll der Patient beantworten?');
      frage.addEventListener('input', function () {
        b.frage = frage.value.replace(/\n/g, ' ');
        if (b.typ === 'unterschrift' && typeof b.datenschutz !== 'boolean') dsFeld.querySelector('input').checked = F.datenschutz(b);
        if (b.typ === 'janein' && typeof b.einwilligung_abrechnung !== 'boolean') { pvsFeld.querySelector('input').checked = F.abrechnung(b); pvsStand(); }
      });
      var dsFeld = b.typ === 'unterschrift' ? haken('Zählt als Datenschutz-Unterschrift', F.datenschutz(b), function (v) { b.datenschutz = v; }) : null;
      var pvsFeld = b.typ === 'janein' ? haken('Einwilligung zur Abrechnung über die PVS (Verrechnungsstelle)', F.abrechnung(b), function (v) { b.einwilligung_abrechnung = v; pvsStand(); }) : null;
      function pvsStand() { kBed.d.querySelector('.fb-stand').textContent = ' (' + (F.abrechnung(b) ? 'Abrechnung über PVS' : 'nichts') + ')'; }
      frage.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
      kasten.appendChild(feld(b.typ === 'info' ? 'Überschrift' : (b.typ === 'ergebnis' ? 'Name' : 'Frage'), frage, true));
      kasten.appendChild(artWahl(b));

      var mehr = el('div', 'fb-bs-mehr');
      if (dsFeld) {
        dsFeld.setAttribute('data-fb-datenschutz', ''); mehr.appendChild(dsFeld);
        mehr.appendChild(el('p', 'muted klein breit', 'Ist der Haken gesetzt, steht der Patient nach dem Unterschreiben in der Patientenkarte unter „Datenschutz“ als unterschrieben. Vorbelegt, wenn die Frage „Datenschutz“ enthält.'));
      }
      if (b.typ === 'unterschrift') leistungFelder(b, mehr);
      if (b.typ === 'info') {
        var text = el('textarea'); text.rows = 8; text.maxLength = 6000; text.value = b.text || '';
        var luecke = el('p', 'fb-hinweis', 'Hier fehlt der Einwilligungstext Ihrer Verrechnungsstelle. Tragen Sie ihn wörtlich ein, statt der Zeile in eckigen Klammern. '
          + 'Bis dahin bekommen Patienten diesen Hinweis, die Ja/Nein-Frage dazu und die Unterschrift nicht. Ohne Verrechnungsstelle löschen Sie die drei. '
          + (daten.zusatz ? 'In den geladenen Zusatzinhalten liegt der Bogen mit dem Text der PVS Bayern: Vorlagen → „Muster neu hinzufügen“.'
            : 'Den Text der PVS Bayern enthalten die Zusatzinhalte: Einrichtung → Verbindungen → Freischaltung und Forum.'));
        luecke.setAttribute('data-fb-luecke', ''); luecke.hidden = !F.luecke(b, bausteine);
        text.addEventListener('input', function () { b.text = text.value; luecke.hidden = !F.luecke(b, bausteine); });
        mehr.appendChild(luecke);
        mehr.appendChild(feld('Text (Absätze mit Leerzeile)', text, true));
      }
      if (b.typ === 'zeichnung') zeichnungFelder(b, mehr);
      if (b.typ === 'dokumente') {
        var namen = el('textarea'); namen.rows = 5; namen.maxLength = 500; namen.value = (b.namen || []).join('\n');
        namen.setAttribute('data-fb-namen', '');
        namen.addEventListener('input', function () { b.namen = namen.value.split('\n'); });
        mehr.appendChild(feld('Welche Dokumente? Je Zeile eines (1 bis 8)', namen, true));
        mehr.appendChild(el('p', 'muted klein breit', 'Der Patient tippt bei jedem Dokument an, was es ist. So heißt es auch in der Akte. „Anderes Dokument“ steht immer dabei, außer Sie nennen nur eines.'));
      }
      if (FACH[b.typ]) mehr.appendChild(el('p', 'muted klein breit', FACH[b.typ].hinweis));
      if (b.typ === 'auswahl' || b.typ === 'mehrfach') antworten(b, mehr);
      else if (b.typ === 'janein' || (FACH[b.typ] && FACH[b.typ].werte)) {
        var fest = el('div', 'breit fb-antworten-ed');
        fest.appendChild(el('span', 'fb-feldname', 'Antworten'));
        werte(b).forEach(function (w) { var z = el('div', 'fb-antwort fest'); z.appendChild(el('b', '', w[1])); z.appendChild(folgenZeile(b, w[0])); fest.appendChild(z); });
        mehr.appendChild(fest);
      } else if (bedingbar(b) && b.typ !== 'skala') {
        var f = el('div', 'breit fb-antworten-ed');
        [['gefuellt', 'Wenn ausgefüllt'], ['leer', 'Wenn leer']].forEach(function (w) {
          if (w[0] === 'leer' && !folgefragen(b, null, 'leer').length) return;
          var z = el('div', 'fb-antwort fest'); z.appendChild(el('b', '', w[1])); z.appendChild(folgenZeile(b, null, w[0])); f.appendChild(z);
        });
        mehr.appendChild(f);
      }
      if (b.typ === 'skala') {
        [['min', 'Von', 'number'], ['max', 'Bis', 'number'], ['links', 'Text bei der kleinsten Zahl'], ['rechts', 'Text bei der größten Zahl']].forEach(function (f) {
          var e = input(b[f[0]], 80, f[2]); if (f[2]) { e.min = 0; e.max = 10; }
          e.addEventListener('change', function () { b[f[0]] = f[2] ? parseInt(e.value, 10) : e.value; if (f[2]) zeichnen(); });
          mehr.appendChild(feld(f[1], e));
        });
      }
      if (b.typ === 'zahl') {
        [['einheit', 'Einheit (z. B. kg)'], ['min', 'Kleinste Zahl', 'number'], ['max', 'Größte Zahl', 'number']].forEach(function (f) {
          var e = input(b[f[0]], 20, f[2]);
          e.addEventListener('change', function () { if (f[2]) { if (e.value === '') delete b[f[0]]; else b[f[0]] = parseFloat(e.value); } else b[f[0]] = e.value; });
          mehr.appendChild(feld(f[1], e));
        });
        // Bedeutung für T2med: Körpergröße (cm) bzw. Gewicht (kg) – später als Messwert übertragbar.
        var t2 = el('select');
        [['', '– nichts Besonderes –'], ['groesse', 'Körpergröße (cm)'], ['gewicht', 'Gewicht (kg)']].forEach(function (o) {
          var x = el('option', '', o[1]); x.value = o[0]; x.selected = (b.t2med || '') === o[0]; t2.appendChild(x);
        });
        t2.addEventListener('change', function () { if (t2.value) b.t2med = t2.value; else delete b.t2med; });
        mehr.appendChild(feld('In T2med als', t2));
      }
      if (b.typ === 'skala') {
        var sk = el('div', 'breit fb-antworten-ed'), belegt = werte(b).filter(function (w) { return folgefragen(b, w[0]).length; });
        belegt.forEach(function (w) { var z = el('div', 'fb-antwort fest'); z.appendChild(el('b', '', w[1])); z.appendChild(folgenZeile(b, w[0])); sk.appendChild(z); });
        var sw = el('select'); var s0 = el('option', '', '+ Folgefrage bei …'); s0.value = ''; sw.appendChild(s0);
        werte(b).forEach(function (w) { var o = el('option', '', 'Antwort ' + w[1]); o.value = w[0]; sw.appendChild(o); });
        sw.setAttribute('aria-label', 'Folgefrage bei einer Zahl');
        sw.addEventListener('change', function () { if (sw.value !== '') folgefrage(b, {id: b.id, wert: parseInt(sw.value, 10)}); });
        sk.appendChild(sw);
        mehr.appendChild(sk);
      }
      if (b.typ === 'ergebnis') {
      var rech = el('select');
      Object.keys(daten.rechnungen).forEach(function (r) { var o = el('option', '', daten.rechnungen[r]); o.value = r; o.selected = (b.rechnung || 'summe') === r; rech.appendChild(o); });
      rech.addEventListener('change', function () { b.rechnung = rech.value; zeichnen(); });
      mehr.appendChild(feld('Rechnung', rech));
      var vorher = bausteine.slice(0, i);
      if ((b.rechnung || 'summe') === 'summe') {
        var kasten = el('div', 'fb-felder breit');
        kasten.appendChild(el('span', 'fb-felder-titel', 'Punkte dieser Fragen zusammenzählen (Skala = Wert, Auswahl = Punkte der Antwort, Ja = 1, Zahl = Zahl):'));
        vorher.filter(function (x) { return ['skala', 'auswahl', 'mehrfach', 'zahl', 'janein'].indexOf(x.typ) >= 0; }).forEach(function (x) {
          kasten.appendChild(haken(x.frage || x.id, (b.felder || []).indexOf(x.id) >= 0, function (v) {
            b.felder = (b.felder || []).filter(function (f) { return f !== x.id; });
            if (v) b.felder.push(x.id);
          }));
        });
        mehr.appendChild(kasten);
      } else if (b.rechnung === 'packyears') {
        [['zig', 'Zigaretten pro Tag aus Frage'], ['jahre', 'Jahre aus Frage']].forEach(function (f) {
          var w = el('select'); var leer = el('option', '', '– wählen –'); leer.value = ''; w.appendChild(leer);
          vorher.filter(function (x) { return x.typ === 'zahl'; }).forEach(function (x) { var o = el('option', '', x.frage || x.id); o.value = x.id; o.selected = b[f[0]] === x.id; w.appendChild(o); });
          w.addEventListener('change', function () { b[f[0]] = w.value; });
          mehr.appendChild(feld(f[1], w));
        });
      } else {
        ['groesse', 'gewicht'].forEach(function (f) {
          var w = el('select'); var leer = el('option', '', '– wählen –'); leer.value = ''; w.appendChild(leer);
          vorher.filter(function (x) { return x.typ === 'zahl'; }).forEach(function (x) { var o = el('option', '', x.frage || x.id); o.value = x.id; o.selected = b[f] === x.id; w.appendChild(o); });
          w.addEventListener('change', function () { b[f] = w.value; });
          mehr.appendChild(feld(f === 'groesse' ? 'Größe in cm aus Frage' : 'Gewicht in kg aus Frage', w));
        });
      }
      var st = el('textarea'); st.rows = 3; st.value = stufenText(b); st.placeholder = '0: gering\n10: mittel';
      st.addEventListener('change', function () { b.stufen = stufenLesen(st.value); });
      mehr.appendChild(feld('Stufen, je Zeile „ab Wert: Text“', st, true));
      }
      if (b.typ !== 'info' && b.typ !== 'ergebnis') {
        var hilfe = input(b.hilfe, 300); hilfe.placeholder = 'freiwillig'; hilfe.addEventListener('input', function () { b.hilfe = hilfe.value; });
        mehr.appendChild(feld('Hinweis unter der Frage', hilfe, true));
      }

      // Gilt für: Versicherung und Vertretung mit einem Klick (gewählt wird in der Zeile beim Schicken)
      var nur = b.nur || {}, gilt = el('div', 'breit fb-gilt');
      if (b.typ !== 'info' && b.typ !== 'ergebnis') gilt.appendChild(haken('Pflichtfrage', b.pflicht, function (v) { b.pflicht = v; }));
      if (bogenVers() === '') {
        var gv = el('div', 'fb-gilt-teil'), v = nur.versicherung || ['gesetzlich', 'privat'];
        gv.appendChild(el('span', 'fb-feldname', 'Gilt für'));
        gv.appendChild(chipReihe('Gilt für', [['Gesetzlich', v.indexOf('gesetzlich') >= 0, function () { versUmschalten(b, 'gesetzlich'); }], ['Privat', v.indexOf('privat') >= 0, function () { versUmschalten(b, 'privat'); }]]));
        gilt.appendChild(gv);
      }
      var gx = el('div', 'fb-gilt-teil');
      gx.appendChild(el('span', 'fb-feldname', 'In der Vertretung'));
      gx.appendChild(chipReihe('In der Vertretung', [['auch', !nur.vertretung, function () { vertretungSetzen(b, ''); }], ['nicht', nur.vertretung === 'nein', function () { vertretungSetzen(b, 'nein'); }],
        ['nur dort', nur.vertretung === 'ja', function () { vertretungSetzen(b, 'ja'); }]]));
      gilt.appendChild(gx);
      var fehltGrund = schutzFehlt(b, i);
      if (fehltGrund) { var fw = el('p', 'fb-warnung breit', fehltGrund + ' Sie ist als „immer bei Privat“ geschützt.'); fw.setAttribute('role', 'alert'); gilt.appendChild(fw); }
      if (b.typ !== 'info' && F.luecke(b, bausteine)) gilt.appendChild(el('p', 'fb-warnung breit', 'Vor dieser Frage fehlt der Einwilligungstext Ihrer Verrechnungsstelle (als Hinweis). Bis dahin bekommen Patienten die Frage und die Unterschrift dazu nicht.'));
      mehr.appendChild(gilt);

      // Selten gebraucht: eingeklappt (offen, sobald etwas eingestellt ist)
      var nurGesetzt = nur.geschlecht || nur.alter_min !== undefined || nur.alter_max !== undefined || b.immer_privat;
      var kNur = klapp(b, 'nur', 'Geschlecht, Alter, Schutz bei Privat', nurGesetzt ? 'eingestellt' : 'alle', nurGesetzt);
      var nurKasten = el('div', 'fb-nur breit');
      nurKasten.appendChild(el('span', 'fb-felder-titel', 'Nur für:'));
      Object.keys(daten.geschlechter).forEach(function (g) {
        nurKasten.appendChild(haken(daten.geschlechter[g], !nur.geschlecht || nur.geschlecht.indexOf(g) >= 0, function (v) {
          var alle = (b.nur && b.nur.geschlecht) ? b.nur.geschlecht.slice() : Object.keys(daten.geschlechter);
          alle = alle.filter(function (x) { return x !== g; });
          if (v) alle.push(g);
          b.nur = b.nur || {};
          if (alle.length === 3 || !alle.length) delete b.nur.geschlecht; else b.nur.geschlecht = alle;
          nurAufraeumen(b);
          zeichnen();
        }));
      });
      ['alter_min', 'alter_max'].forEach(function (f) {
        var a = input(nur[f], 3, 'number'); a.min = 0; a.max = 120; a.className = 'fb-alter';
        a.addEventListener('change', function () { b.nur = b.nur || {}; if (a.value === '') delete b.nur[f]; else b.nur[f] = parseInt(a.value, 10); nurAufraeumen(b); zeichnenBald(); });
        var l = el('label', 'fb-check'); l.appendChild(document.createTextNode(f === 'alter_min' ? ' Alter ab' : ' bis')); l.appendChild(a);
        nurKasten.appendChild(l);
      });
      kNur.innen.appendChild(nurKasten);
      kNur.innen.appendChild(haken('Immer bei Privat, auch in der Vertretung (warnt, wenn die Frage dort fehlt)', b.immer_privat, function (v) { if (v) b.immer_privat = true; else delete b.immer_privat; zeichnen(); }));

      // Bedingung von Hand (die Folgefragen an den Antworten setzen sie von selbst)
      var frueher = bausteine.slice(0, i).filter(bedingbar), kWenn = null;
      if (frueher.length || (b.wenn && b.wenn.id)) {
        kWenn = klapp(b, 'wenn', 'Nur zeigen, wenn …', b.wenn && b.wenn.id ? (ziel ? 'mit Bedingung' : 'passt nicht mehr') : 'immer', b.wenn && b.wenn.id && !ziel);
        var wenn = el('select');
        if (b.wenn && b.wenn.id && !ziel) { var ox = el('option', '', 'Bedingung passt nicht mehr – bitte neu wählen'); ox.value = '-'; ox.selected = true; wenn.appendChild(ox); }
        var o0 = el('option', '', 'immer zeigen'); o0.value = ''; o0.selected = !(b.wenn && b.wenn.id); wenn.appendChild(o0);
        frueher.forEach(function (f) { var o = el('option', '', 'nur wenn: ' + (f.frage || f.id)); o.value = f.id; o.selected = !!(ziel && ziel.id === f.id); wenn.appendChild(o); });
        wenn.addEventListener('change', function () { if (wenn.value === '-') return; if (wenn.value) b.wenn = bedingung(nachId(wenn.value)); else delete b.wenn; zeichnen(); });
        kWenn.innen.appendChild(feld('Zeigen', wenn));
        if (ziel) {
          var wert = el('select');
          (frei(ziel) ? [['gefuellt', 'nicht leer (ausgefüllt)'], ['leer', 'leer (nicht ausgefüllt)']] : werte(ziel)).forEach(function (w) { var o = el('option', '', w[1]); o.value = String(w[0]); o.selected = String(frei(ziel) ? b.wenn.op : b.wenn.wert) === String(w[0]); wert.appendChild(o); });
          wert.addEventListener('change', function () { b.wenn = frei(ziel) ? {id: ziel.id, op: wert.value} : {id: ziel.id, wert: ziel.typ === 'janein' || FACH[ziel.typ] ? wert.value : parseInt(wert.value, 10)}; zeichnen(); });
          kWenn.innen.appendChild(feld('… die Antwort ist', wert));
        }
      }
      // Kurzfassung für den Arzt: oben in Praxisherz, im PDF und im Akteneintrag
      var arztArten = Object.keys(daten.arzt || {}).filter(function (a) { return daten.arzttypen[a].indexOf(b.typ) >= 0; });
      var kArzt = arztArten.length ? klapp(b, 'arzt', 'Für den Arzt hervorheben', b.arzt ? daten.arzt[b.arzt] : 'nein', b.arzt) : null;
      if (kArzt) {
      var az = el('select'); var azNein = el('option', '', 'nein'); azNein.value = ''; az.appendChild(azNein);
      arztArten.forEach(function (a) { var o = el('option', '', daten.arzt[a]); o.value = a; o.selected = b.arzt === a; az.appendChild(o); });
      az.addEventListener('change', function () {
        var vorher = b.arzt;
        if (az.value) b.arzt = az.value; else { delete b.arzt; delete b.arzt_nein; delete b.stopp; }
        // Beim Einschalten alle Antworten außer „Nein“, „Nichts davon“ … vorwählen
        if (az.value && !vorher && b.optionen && !b.optionen.some(function (o) { return o.arzt; })) b.optionen.forEach(function (o) { if (!/^(nein|nichts|kein|trifft nicht|weiß)/i.test(o.text)) o.arzt = true; });
        zeichnen();
      });
      kArzt.innen.appendChild(feld('Oben für den Arzt', az));
      var warnt = b.arzt === 'warnzeichen' && daten.stopptypen.indexOf(b.typ) >= 0;
      if (warnt) {
        var st = el('select'), stNein = el('option', '', 'keiner, nur die Praxis wird gewarnt'); stNein.value = ''; st.appendChild(stNein);
        Object.keys(daten.stopp).forEach(function (a) { var o = el('option', '', daten.stopp[a]); o.value = a; o.selected = b.stopp === a; st.appendChild(o); });
        st.addEventListener('change', function () { if (st.value) b.stopp = st.value; else delete b.stopp; zeichnen(); });
        kArzt.innen.appendChild(feld('Hinweis beim Patienten, sofort beim Antippen', st));
      }
      if (b.arzt && b.optionen) {
        var ak = el('div', 'fb-felder breit' + (warnt ? ' fb-stufen' : ''));
        ak.appendChild(el('span', 'fb-felder-titel', 'Bei diesen Antworten:'));
        b.optionen.forEach(function (o) {
          var h = haken(o.text, o.arzt, function (v) { if (v) o.arzt = true; else { delete o.arzt; delete o.praxis; delete o.still; } zeichnen(); });
          if (!warnt) { ak.appendChild(h); return; }
          // Warnzeichen: je Antwort eine Stufe (Warnzeichen::stopp) – ohne Angabe Patient und Praxis, praxis = nur die Praxis, still = nur Hinweis
          var z = el('div', 'fb-stufe'), stufe = function (name) { return function () { delete o.praxis; delete o.still; if (name) o[name] = true; }; };
          z.appendChild(h);
          if (o.arzt) z.appendChild(chipReihe('Wen warnen bei „' + o.text + '“?', (b.stopp ? [['Patient und Praxis warnen', !o.praxis && !o.still, stufe('')]] : []).concat(
            [['nur Praxis warnen', !o.still && (o.praxis || !b.stopp), stufe('praxis')], ['nur Hinweis', o.still, stufe('still')]])));
          ak.appendChild(z);
        });
        kArzt.innen.appendChild(ak);
        if (warnt && !b.stopp) kArzt.innen.appendChild(el('p', 'muted klein breit', 'Soll eine Antwort auch den Patienten warnen, wählen Sie oben zuerst den Hinweis, der dann erscheint.'));
        else if (warnt && !b.optionen.some(function (o) { return o.arzt && !o.praxis && !o.still; })) kArzt.innen.appendChild(el('p', 'fb-warnung breit', 'Der Patient sieht keinen Hinweis: Keine Antwort steht auf „Patient und Praxis warnen“.'));
      }
      if (b.typ === 'janein' && b.arzt && b.arzt !== 'zweifragen') kArzt.innen.appendChild(haken('bei „Nein“ statt bei „Ja“', b.arzt_nein, function (v) { if (v) b.arzt_nein = true; else delete b.arzt_nein; }));
      kArzt.innen.appendChild(el('p', 'muted klein breit', b.arzt === 'blutverduenner' ? 'Bekannte Namen (z. B. Marcumar, Eliquis, ASS) stehen als „Mögliche Blutverdünner“ oben. Schreibfehler werden nicht erkannt.'
        : (b.arzt === 'zweifragen' ? 'Bitte bei beiden Fragen des Tests einstellen.' : 'Steht ganz oben in Praxisherz, im PDF und im Akteneintrag. Die Antwort selbst bleibt darunter unverändert.'
          + (b.arzt === 'warnzeichen' ? ' Ein Warnzeichen stellt den Fragebogen rot ganz nach oben und auf die Startseite, bis eine Ärztin oder ein Arzt „Gesehen“ tippt. „Nur Hinweis“ steht ohne Rot darunter. Unter der Frage liest der Patient: „Im Notfall rufen Sie bitte 112. Ihre Antworten werden nicht sofort gelesen.“' : ''))));
      }
      var kAkte = klapp(b, 'akte', 'Eintrag in T2med', akteStand(b), b.eintrag);
      var extraInnen = kAkte.innen;
      if (b.typ !== 'info') {
      var kurzFeld = input(b.kurz, 60); kurzFeld.placeholder = 'z. B. Allergien';
      kurzFeld.addEventListener('input', function () { b.kurz = kurzFeld.value; });
      extraInnen.appendChild(feld('Kurztext für die Akte', kurzFeld));
      if (b.typ !== 'unterschrift') extraInnen.appendChild(haken('in den Akteneintrag', b.akte !== false, function (v) { b.akte = v; }));
      if (b.typ !== 'unterschrift' && daten.eintraege) {
        // Eintrag in T2med: im gemeinsamen Eintrag des Fragebogens, als eigener Eintrag mit Überschrift (Freitext, Anamnese, Befund; gleiche Art und
        // Überschrift = ein Eintrag) oder als fester Eintragstyp (Familienanamnese, Sozialanamnese, Alkohol; Kürzel dazu in den Einstellungen, „Pat:“ davor).
        var art = el('select'); var gemeinsam = el('option', '', 'im Eintrag des Fragebogens'); gemeinsam.value = ''; art.appendChild(gemeinsam);
        var eigen = b.eintrag && typeof b.eintrag === 'object' ? b.eintrag : null;
        Object.keys(daten.eintraege).forEach(function (a) { var o = el('option', '', daten.eintraege[a]); o.value = 'a:' + a; o.selected = !!eigen && eigen.art === a; art.appendChild(o); });
        if (b.typ !== 'ergebnis') Object.keys(daten.eintragstypen || {}).forEach(function (t) { var o = el('option', '', daten.eintragstypen[t] + ' (Eintragstyp)'); o.value = 't:' + t; o.selected = b.eintrag === t; art.appendChild(o); });
        var ueber = input(eigen ? eigen.titel : '', 20); ueber.placeholder = 'z. B. nic'; ueber.disabled = !eigen;
        art.addEventListener('change', function () {
          var w = art.value;
          if (w.indexOf('a:') === 0) b.eintrag = {art: w.slice(2), titel: ueber.value};
          else if (w.indexOf('t:') === 0) b.eintrag = w.slice(2);
          else delete b.eintrag;
          ueber.disabled = w.indexOf('a:') !== 0;
        });
        ueber.addEventListener('input', function () { if (b.eintrag && typeof b.eintrag === 'object') b.eintrag.titel = ueber.value; });
        extraInnen.appendChild(feld('Art des Eintrags in T2med', art));
        extraInnen.appendChild(feld('Überschrift des eigenen Eintrags', ueber));
        if (b.typ !== 'ergebnis') extraInnen.appendChild(el('p', 'muted klein breit', 'Eintragstyp (Familienanamnese, Sozialanamnese, Alkohol): Die Antwort steht als eigener Eintrag dieser Art mit „Pat:“ davor in der Akte. Dafür muss unter Einstellungen → Kürzel in T2med das Kürzel stehen, das diese Zeilenart in Ihrem T2med hat.'));
      }
      }
      var kBed = null;
      if (pvsFeld) {
        kBed = klapp(b, 'bedeutung', 'Einwilligung', F.abrechnung(b) ? 'Abrechnung über PVS' : 'nichts', F.abrechnung(b));
        pvsFeld.setAttribute('data-fb-abrechnung', ''); kBed.innen.appendChild(pvsFeld);
        kBed.innen.appendChild(el('p', 'muted klein breit', 'Die Antwort steht dann im Verzeichnis, „Ja“ nur mit Unterschrift. Der Einwilligungstext gehört als Hinweis direkt vor diese Frage, die Unterschrift dahinter (bei „Ja“). Vorbelegt, wenn die Frage „PVS“ oder „Verrechnungsstelle“ und „willige“ enthält.'));
      }
      if (b.typ === 'auswahl') {
        var hat = ['versand', 'dokversand', 'einwilligung', 'einwilligung_sms', 'einwilligung_erinnerung', 'einwilligung_abrechnung'].some(function (f) { return Array.isArray(b[f]); });
        kBed = klapp(b, 'bedeutung', 'Einwilligung, Versand, vorbelegte Antwort', hat || typeof b.vorwahl === 'number' ? 'eingestellt' : 'nichts', hat);
        (function (mehr) {
          // Vorbelegte Antwort: Der Patient sieht sie schon gewählt und kann sie ändern.
          var vw = el('select');
          [['', '– keine –']].concat((b.optionen || []).map(function (o, n) { return [String(n), o.text]; })).forEach(function (w) {
            var x = el('option', '', w[1]); x.value = w[0]; x.selected = (typeof b.vorwahl === 'number' ? String(b.vorwahl) : '') === w[0]; vw.appendChild(x);
          });
          vw.addEventListener('change', function () { if (vw.value === '') delete b.vorwahl; else b.vorwahl = parseInt(vw.value, 10); });
          mehr.appendChild(feld('Vorbelegte Antwort (der Patient kann sie ändern)', vw, true));
      // Rechnungsversand: Die Wahl des Patienten wird Voreinstellung in der Kasse (je Antwort Brief, Brief mit Duplikat oder E-Mail).
      var vsAn = el('input'); vsAn.type = 'checkbox'; vsAn.checked = Array.isArray(b.versand);
      var vsL = el('label', 'fb-check breit'); vsL.appendChild(vsAn); vsL.appendChild(document.createTextNode(' Rechnungsversand: Die Antwort legt in der Kasse fest, wie dieser Patient Rechnungen bekommt'));
      vsAn.addEventListener('change', function () { if (vsAn.checked) b.versand = (b.optionen || []).map(function (o, n) { return n === 0 ? 'post' : (n === 1 ? 'emailsms' : ''); }); else delete b.versand; zeichnen(); });
      mehr.appendChild(vsL);
      if (Array.isArray(b.versand)) {
        (b.optionen || []).forEach(function (o, n) {
          var s = el('select');
          [['', '– keine Bedeutung –'], ['post', 'Brief'], ['postdup', 'Brief mit Duplikat'], ['emailsms', 'E-Mail, Passwort per SMS'], ['emailgeb', 'E-Mail, Passwort ist das Geburtsdatum (schützt nicht vor Personen, die es kennen)'], ['email', 'E-Mail, Passwort wie in der Kasse eingestellt']].forEach(function (w) {
            var x = el('option', '', w[1]); x.value = w[0]; x.selected = (b.versand[n] || '') === w[0]; s.appendChild(x);
          });
          s.addEventListener('change', function () { b.versand[n] = s.value; });
          mehr.appendChild(feld('„' + o.text + '“ bedeutet', s));
        });
        mehr.appendChild(el('p', 'muted klein breit', 'Für E-Mail braucht die Kasse die E-Mail-Adresse und – beim Passwort per SMS – die Handynummer: Fragen Sie danach am besten gleich mit zwei Fragen, die nur bei der Antwort „E-Mail“ erscheinen. Soll der Patient seinen Wunsch unterschreiben, setzen Sie dahinter eine Frage „Unterschrift“, die nur bei dieser Antwort erscheint (so ist es im Muster „Aufnahmebogen Privatpatienten“).'));
      }
      // Dokumentenversand und Einwilligung in den Versand per E-Mail: gehen ins Verzeichnis der Basis (Praxis → Verzeichnis).
      [['dokversand', ' Dokumentenversand: Die Antwort legt im Verzeichnis fest, ob der Patient Dokumente per E-Mail bekommt', [['', '– keine Bedeutung –'], ['mail', 'Dokumente per E-Mail'], ['nein', 'Dokumente nur in der Praxis']], ['mail', 'nein']],
       ['einwilligung', ' Einwilligung in den Versand per E-Mail (gilt nur mit Unterschrift im Bogen als schriftlich)', [['', '– keine Bedeutung –'], ['ja', 'Willigt ein'], ['nein', 'Willigt nicht ein']], ['ja', 'nein']],
       ['einwilligung_sms', ' Einwilligung in Nachrichten per SMS (gilt nur mit Unterschrift im Bogen als schriftlich)', [['', '– keine Bedeutung –'], ['ja', 'Willigt ein'], ['nein', 'Willigt nicht ein']], ['ja', 'nein']],
       ['einwilligung_erinnerung', ' Einwilligung in Erinnerungen an Termine und Vorsorge (gilt nur mit Unterschrift im Bogen als schriftlich)', [['', '– keine Bedeutung –'], ['ja', 'Willigt ein'], ['nein', 'Willigt nicht ein']], ['ja', 'nein']],
       ['einwilligung_abrechnung', ' Einwilligung zur Abrechnung über die PVS (Verrechnungsstelle; „Ja“ zählt nur mit Unterschrift, der Text gehört als Hinweis davor)', [['', '– keine Bedeutung –'], ['ja', 'Willigt ein'], ['nein', 'Willigt nicht ein']], ['ja', 'nein']]].forEach(function (art) {
        var feldName = art[0];
        var an = el('input'); an.type = 'checkbox'; an.checked = Array.isArray(b[feldName]);
        var lab = el('label', 'fb-check breit'); lab.appendChild(an); lab.appendChild(document.createTextNode(art[1]));
        an.addEventListener('change', function () { if (an.checked) b[feldName] = (b.optionen || []).map(function (o, n) { return art[3][n] || ''; }); else delete b[feldName]; zeichnen(); });
        mehr.appendChild(lab);
        if (!Array.isArray(b[feldName])) return;
        (b.optionen || []).forEach(function (o, n) {
          var s = el('select');
          art[2].forEach(function (w) { var x = el('option', '', w[1]); x.value = w[0]; x.selected = (b[feldName][n] || '') === w[0]; s.appendChild(x); });
          s.addEventListener('change', function () { b[feldName][n] = s.value; });
          mehr.appendChild(feld('„' + o.text + '“ bedeutet', s));
        });
      });
        })(kBed.innen);
      }
      [kArzt, kAkte && b.typ !== 'info' ? kAkte : null, kBed, kNur, kWenn].forEach(function (k) { if (k) mehr.appendChild(k.d); });
      kasten.appendChild(mehr);
      liste.appendChild(kasten);
    }

    // ---- Auf Bild zeichnen: Vorlage wählen oder eigenes Bild hochladen, Farben benennen ----
    var NS = 'http://www.w3.org/2000/svg';
    function svgTeil(eltern, name, werte, text) {
      var e = document.createElementNS(NS, name);
      Object.keys(werte).forEach(function (n) { e.setAttribute(n, werte[n]); });
      if (text) e.textContent = text;
      eltern.appendChild(e);
      return e;
    }
    /** Bilddatei im Browser verkleinern (höchstens 1000 Bildpunkte, richtig herum gedreht) und roh hochladen; der Server prüft und liefert das fertige Bild. */
    function bildLaden(datei) {
      return new Promise(function (gut, schlecht) {
        var leser = new FileReader();
        leser.onerror = function () { schlecht(new Error('Die Datei ließ sich nicht lesen.')); };
        leser.onload = function () {
          var bild = new Image();
          bild.onerror = function () { schlecht(new Error('Das ist kein Bild, das dieser Browser öffnen kann. Bitte PNG oder JPEG wählen.')); };
          bild.onload = function () {
            var f = Math.min(1, 1000 / Math.max(bild.naturalWidth, bild.naturalHeight));
            var c = el('canvas');
            c.width = Math.max(1, Math.round(bild.naturalWidth * f));
            c.height = Math.max(1, Math.round(bild.naturalHeight * f));
            var x = c.getContext('2d');
            x.fillStyle = '#fff';
            x.fillRect(0, 0, c.width, c.height);
            x.drawImage(bild, 0, 0, c.width, c.height);
            c.toBlob(function (b) { if (b) gut(b); else schlecht(new Error('Das Bild ließ sich nicht verkleinern.')); }, 'image/jpeg', 0.9);
          };
          bild.src = leser.result;
        };
        leser.readAsDataURL(datei);
      }).then(function (blob) {
        return fetch(basis + '/vorlagen/bild', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': csrf}, body: blob});
      }).then(function (r) { return r.json(); }).then(function (j) {
        if (!j.ok) throw new Error(j.error || 'Hochladen nicht möglich.');
        return j.bild;
      });
    }
    /** Vertrag: Leistungen aus der Liste der Kasse, Betrag und Zeitraum („Gilt für“). Ohne Kasse (und ohne frühere Wahl) unsichtbar. */
    function leistungFelder(b, mehr) {
      var kasse = daten.kasse || [], gewaehlt = b.leistungen || [];
      if (!kasse.length && !gewaehlt.length) return;
      var name = function (l) { return l.name + (l.code ? ' · GOÄ ' + l.code : ''); };
      var block = el('div', 'fb-leistung breit'); block.setAttribute('data-fb-leistung', '');
      block.appendChild(el('span', 'fb-feldname', 'Vertrag über Leistung'));
      var chips = el('div', 'vg-chips');
      gewaehlt.forEach(function (l) {
        var da = kasse.filter(function (k) { return k.id === l.id; })[0];
        var c = knopf('vg-chip on', name(da || l) + ' ×', function () {
          b.leistungen = gewaehlt.filter(function (x) { return x.id !== l.id; });
          if (!b.leistungen.length) { delete b.leistungen; delete b.betrag; delete b.gilt; }
          zeichnen();
        });
        c.title = (kasse.length && !da ? 'Diese Leistung gibt es in der Kasse nicht mehr. ' : '') + 'Klicken entfernt sie'; c.setAttribute('aria-label', name(da || l) + ' entfernen');
        chips.appendChild(c);
      });
      if (gewaehlt.length) block.appendChild(chips);
      var zeile = el('div', 'fb-leistung-zeile'), frei = kasse.filter(function (k) { return !gewaehlt.some(function (l) { return l.id === k.id; }); });
      var suche = input('', 200), dl = el('datalist'); dl.id = 'fb-leistungen';
      suche.placeholder = 'Leistung suchen'; suche.setAttribute('aria-label', 'Leistung aus der Kasse suchen'); suche.setAttribute('list', dl.id); suche.autocomplete = 'off'; suche.setAttribute('data-fb-leistung-suche', '');
      frei.forEach(function (k) { var o = el('option'); o.value = name(k); dl.appendChild(o); });
      var nehmen = function (teil) {
        var q = suche.value.trim().toLowerCase(); if (!q) return;
        var t = frei.filter(function (k) { return name(k).toLowerCase() === q || (teil && k.name.toLowerCase() === q); });
        if (!t.length && teil) t = frei.filter(function (k) { return name(k).toLowerCase().indexOf(q) >= 0; });
        if (t.length !== 1) return;
        suche.value = ''; b.leistungen = gewaehlt.concat([t[0]]); zeichnen();
        var p = liste.querySelector('[data-fb-betrag]'); if (p) p.focus();
      };
      suche.addEventListener('input', function () { nehmen(false); });
      suche.addEventListener('change', function () { nehmen(true); });
      suche.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); nehmen(true); } });
      zeile.appendChild(suche); zeile.appendChild(dl);
      var hinweis = el('p', 'muted klein');
      var stand = function () {
        hinweis.textContent = !gewaehlt.length ? 'Nach der Unterschrift zeigt die Kasse den Vertrag beim Patienten an, und die Leistung ist dort mit einem Klick gewählt.'
          : (b.betrag ? (b.gilt ? 'Leistung, Betrag und Zeitraum stehen beim Patienten über dem Unterschriftenfeld. Bis zum Ende des Zeitraums fragt die Kasse nicht noch einmal; der Betrag gilt je Behandlung.' : 'Leistung und Betrag stehen beim Patienten über dem Unterschriftenfeld.') : 'Ohne Betrag zeigt die Kasse den Vertrag an, fragt vor dem Bezahlen aber weiter nach der Unterschrift.');
      };
      if (gewaehlt.length) {
        var betrag = input(b.betrag ? (b.betrag / 100).toFixed(2).replace('.', ',') : '', 10), l = el('label', 'fb-betrag');
        betrag.inputMode = 'decimal'; betrag.placeholder = '0,00'; betrag.setAttribute('data-fb-betrag', ''); betrag.autocomplete = 'off';
        betrag.addEventListener('input', function () {
          var w = betrag.value.replace('€', '').trim(), m = /^(\d{1,6})(?:[.,](\d{1,2}))?$/.exec(w);
          if (m) b.betrag = parseInt(m[1], 10) * 100 + parseInt(((m[2] || '') + '00').slice(0, 2), 10); else delete b.betrag;
          if (!b.betrag) delete b.betrag;
          betrag.setAttribute('aria-invalid', String(w !== '' && !m)); stand();
        });
        betrag.addEventListener('change', function () { if (b.betrag) betrag.value = (b.betrag / 100).toFixed(2).replace('.', ','); });
        l.appendChild(document.createTextNode('Betrag ')); l.appendChild(betrag); l.appendChild(document.createTextNode(' €')); zeile.appendChild(l);
        // Gilt für: eine Behandlung oder alle innerhalb eines Zeitraums ab der Unterschrift (b.gilt = Monate)
        var gilt = el('div', 'fb-zeitraum'), gl = el('label'), art = el('select'), monate = el('select');
        art.setAttribute('data-fb-gilt', ''); art.appendChild(new Option('eine Behandlung', '')); art.appendChild(new Option('alle Behandlungen innerhalb von', 'alle'));
        monate.setAttribute('data-fb-gilt-monate', ''); monate.setAttribute('aria-label', 'Zeitraum ab der Unterschrift');
        [1, 3, 6, 12, 24].forEach(function (m) { monate.appendChild(new Option(m === 1 ? '1 Monat' : m + ' Monaten', String(m))); });
        art.value = b.gilt ? 'alle' : ''; monate.value = String(b.gilt || 12); monate.hidden = !b.gilt;
        var giltSetzen = function () { monate.hidden = !art.value; if (art.value) b.gilt = parseInt(monate.value, 10); else delete b.gilt; stand(); };
        art.addEventListener('change', giltSetzen); monate.addEventListener('change', giltSetzen);
        gl.appendChild(document.createTextNode('Vertrag gilt für ')); gl.appendChild(art); gilt.appendChild(gl); gilt.appendChild(monate); zeile.appendChild(gilt);
      }
      block.appendChild(zeile); stand(); block.appendChild(hinweis); mehr.appendChild(block);
    }
    function zeichnungFelder(b, mehr) {
      var kasten = el('div', 'fb-zwahl breit');
      var vorschau = el('div', 'fb-zvorschau');
      if (b.bild === 'eigen') {
        if (b.eigen) { var im = el('img'); im.src = b.eigen; im.alt = 'Eigenes Bild'; vorschau.appendChild(im); }
      } else {
        var v = daten.zeichnen.bilder[b.bild] || daten.zeichnen.bilder.kopf;
        var s = svgTeil(vorschau, 'svg', {viewBox: '0 0 ' + v.b + ' ' + v.h, role: 'img', 'aria-label': 'Vorschau: ' + (daten.zeichnen.namen[b.bild] || 'Kopf')});
        var g = svgTeil(s, 'g', {stroke: '#5c6e69', 'stroke-width': 2, 'stroke-linejoin': 'round', 'stroke-linecap': 'round'});
        v.f.forEach(function (d) { svgTeil(g, 'path', {d: d, fill: '#f7f3ee'}); });
        v.l.forEach(function (d) { svgTeil(g, 'path', {d: d, fill: 'none'}); });
        v.t.forEach(function (x) { svgTeil(s, 'text', {x: x[0], y: x[1], 'text-anchor': 'middle', fill: '#5c6e69', 'font-size': 13}, x[2]); });
      }
      var rechts = el('div', 'fb-zfelder');
      rechts.appendChild(el('span', 'fb-ztitel', 'Bild'));
      var chips = el('div', 'vg-chips');
      chips.setAttribute('role', 'group');
      chips.setAttribute('aria-label', 'Bild');
      var datei = el('input');
      datei.type = 'file';
      datei.accept = 'image/png,image/jpeg';
      datei.hidden = true;
      datei.setAttribute('data-fb-zdatei', '');
      var meldung = el('p', 'error');
      meldung.setAttribute('role', 'alert');
      meldung.hidden = true;
      // Neu gezeichnet wird alles: der gewählte Chip behält den Fokus (Tastatur)
      var neuGezeichnet = function () { zeichnen(); var an = liste.querySelector('.fb-zwahl .vg-chip.on'); if (an) an.focus({preventScroll: true}); };
      Object.keys(daten.zeichnen.namen).forEach(function (n) {
        var c = el('button', 'vg-chip' + (b.bild === n ? ' on' : ''), n === 'eigen' ? (b.eigen ? 'Eigenes Bild' : '+ Eigenes Bild') : daten.zeichnen.namen[n]);
        c.type = 'button';
        c.setAttribute('aria-pressed', String(b.bild === n));
        c.addEventListener('click', function () {
          if (n === 'eigen' && (!b.eigen || b.bild === 'eigen')) { datei.click(); return; }
          b.bild = n;
          neuGezeichnet();
        });
        chips.appendChild(c);
      });
      datei.addEventListener('change', function () {
        var d = datei.files && datei.files[0];
        if (!d) return;
        meldung.hidden = true;
        chips.setAttribute('aria-busy', 'true');
        bildLaden(d).then(function (url) { b.eigen = url; b.bild = 'eigen'; neuGezeichnet(); }).catch(function (x) {
          chips.removeAttribute('aria-busy');
          datei.value = '';
          meldung.textContent = x.message;
          meldung.hidden = false;
        });
      });
      rechts.appendChild(chips);
      rechts.appendChild(datei);
      rechts.appendChild(meldung);
      if (b.bild === 'eigen') rechts.appendChild(el('p', 'muted klein', 'Zum Austauschen noch einmal auf „Eigenes Bild“ klicken. Keine Bilder von Patienten verwenden.'));
      rechts.appendChild(el('span', 'fb-ztitel', 'Farben und ihre Bedeutung (freiwillig)'));
      var farben = el('div', 'fb-zfarben');
      daten.zeichnen.farben.forEach(function (farbe, i) {
        var l = el('label');
        svgTeil(svgTeil(l, 'svg', {viewBox: '0 0 14 14', 'class': 'fb-zfarbe', 'aria-hidden': 'true'}), 'circle', {cx: 7, cy: 7, r: 6.5, fill: farbe});
        var f = input((b.farben || [])[i] || '', 40);
        f.setAttribute('aria-label', 'Bedeutung der Farbe ' + (i + 1));
        f.addEventListener('input', function () { b.farben = b.farben || []; while (b.farben.length <= i) b.farben.push(''); b.farben[i] = f.value; });
        l.appendChild(f);
        farben.appendChild(l);
      });
      rechts.appendChild(farben);
      kasten.appendChild(vorschau);
      kasten.appendChild(rechts);
      mehr.appendChild(kasten);
    }

    // ---- Rechts: was der Patient sieht ----
    var rahmen = document.querySelector('[data-fb-vorschau]');
    var platz = document.querySelector('[data-fb-vorschau-platz]');
    var dorthin = document.querySelector('[data-fb-dorthin]');
    var alsKasten = document.querySelector('[data-fb-als]');
    var als = {vers: 'gesetzlich', vertr: false};
    var da = false;             // die Seite im Rahmen ist bereit
    var bild = null;            // {titel, bogen, fehler} vom Praxisserver
    var ersteSeite = !bausteine.length;
    function beispiel(b, wenn) {
      if (wenn.op === 'leer') return undefined;
      if (!wenn.op) return b.typ === 'mehrfach' ? [wenn.wert] : (FACH[b.typ] ? {status: wenn.wert} : wenn.wert);
      return {zahl: String(b.min || 1), datum: '2020-01-01', telefon: '0151 00000000', email: 'max@example.org', zeichnung: {striche: [[0, 400, 400, 600, 400]]}}[b.typ] || 'Beispiel';
    }
    /** Eine gewählte Frage, die es auf dem gezeigten Weg nicht gibt: die Ansicht wechselt von selbst dorthin, wo sie erscheint. */
    function alsPassend() {
      for (var b = bausteine[gew], t = 0; b && t < 80; b = b.wenn && nachId(b.wenn.id), t++) {
        if (!b.nur) continue;
        if (b.nur.versicherung && b.nur.versicherung.indexOf(als.vers) < 0) als.vers = b.nur.versicherung[0];
        if (b.nur.vertretung) als.vertr = b.nur.vertretung === 'ja';
      }
    }
    function alsZeichnen() {
      while (alsKasten.firstChild) alsKasten.removeChild(alsKasten.firstChild);
      if (bogenVers()) als.vers = bogenVers();
      var falle = Array.prototype.some.call(form.querySelectorAll('[name^="faelle["]'), function (f) { return f.value.trim() !== ''; });
      var setzen = function () { sichernGleich(); alsZeichnen(); };
      if (wegeAn() || (falle && !bogenVers())) alsKasten.appendChild(chipOhne([['Gesetzlich', als.vers === 'gesetzlich', function () { als.vers = 'gesetzlich'; setzen(); }], ['Privat', als.vers === 'privat', function () { als.vers = 'privat'; setzen(); }]]));
      if (vertretungAn() || falle) alsKasten.appendChild(chipOhne([['Vertretung', als.vertr, function () { als.vertr = !als.vertr; setzen(); }]]));
      alsKasten.appendChild(chipOhne([['Erste Seite', ersteSeite, function () { ersteSeite = !ersteSeite; alsZeichnen(); vorschauZeigen(); }]]));
    }
    function chipOhne(wahl) {
      var d = el('span', 'vg-chips');
      wahl.forEach(function (w) { var k = knopf('vg-chip' + (w[1] ? ' on' : ''), w[0], w[2]); k.setAttribute('aria-pressed', String(!!w[1])); d.appendChild(k); });
      return d;
    }
    function vorschauZeigen() {
      dorthin.hidden = true;
      if (!da || !bild) return;
      var b = bausteine[gew], grund = '', antworten = {};
      if (!bild.bogen) grund = bausteine.length ? bild.fehler : 'Noch keine Frage.';
      else if (b && !ersteSeite) {
        if (b.typ === 'ergebnis') grund = 'Das Rechenfeld sieht nur die Praxis.';
        else if (!bild.bogen.bausteine.some(function (x) { return x.id === b.id; })) {
          if (laufend || stand() !== gesichert) return;                                   // kommt gleich mit der nächsten Antwort
          if (gezeigt !== als.vers + als.vertr) { sichernGleich(); return; }
          grund = 'Auf diesem Weg bekommt der Patient diese Frage nicht.';
        } else for (var c = b, t = 0; c && c.wenn && t < 80; t++) { var z = nachId(c.wenn.id); if (z) antworten[z.id] = beispiel(z, c.wenn); c = z; }
      }
      platz.hidden = !grund;
      platz.textContent = grund;
      rahmen.hidden = !!grund;
      if (!grund) rahmen.contentWindow.postMessage({typ: 'fb-vorschau', praxis: daten.praxis, titel: bild.titel, bogen: bild.bogen, antworten: antworten, frage: b && !ersteSeite ? b.id : ''}, location.origin);
    }
    window.addEventListener('message', function (e) {
      if (e.origin !== location.origin || e.source !== rahmen.contentWindow || !e.data) return;
      if (e.data.typ === 'fb-vorschau-da') { da = true; vorschauZeigen(); }
      if (e.data.typ === 'fb-vorschau-frage') {      // im Bild weitergeblättert: die gezeigte Frage mit einem Klick bearbeiten
        var b = nachId(e.data.id);
        dorthin.hidden = !b || b === bausteine[gew];
        dorthin.onclick = function () { waehlen(b.id); };
      }
    });
    form.addEventListener('focusin', function (e) {
      var n = e.target.name || '';
      if (!/^(titel|einleitung|faelle\[)/.test(n)) return;
      var f = n.match(/^faelle\[(\w+)\]/);
      if (f) { als.vertr = f[1].indexOf('vertretung') === 0; if (f[1] !== 'vertretung') als.vers = f[1] === 'gesetzlich' ? 'gesetzlich' : 'privat'; }
      ersteSeite = true;
      alsZeichnen();
      if (f) sichernGleich(); else vorschauZeigen();
    });

    // ---- Rückgängig, Entwurf, Übernehmen ----
    var EIGEN = ['daten', 'entwurf', 'stand', 'version', 'id', 'aktion', 'praxisherz-csrf', 'aktiv_vorher'];
    var nativ = false;          // der Browser hat gerade selbst rückgängig gemacht (Strg + Z in einem Textfeld)
    var verlauf = [], voraus = [], jetzt = '', zuletzt = {feld: null, zeit: 0};
    var gesichert = '', gezeigt = '', laufend = null, uhr = 0, gesperrt = false, fertig = false;
    var rueck = document.querySelector('[data-fb-rueck]'), vor = document.querySelector('[data-fb-vor]'), marke2 = document.querySelector('[data-fb-stand]');
    var uebernehmen = document.querySelector('[data-fb-uebernehmen]'), fehltKasten = document.querySelector('[data-fb-fehlt]'), verwerfen = document.querySelector('[data-fb-verwerfen]');
    function felder() {
      var o = [];
      new FormData(form).forEach(function (w, n) { if (EIGEN.indexOf(n) < 0 && typeof w === 'string') o.push([n, w]); });
      return o;
    }
    function stand() { return JSON.stringify({b: bausteine, f: felder()}, function (k, w) { return w === null ? undefined : w; }); }
    function merkenBald() { setTimeout(merken, 0); }
    /** Änderung festhalten: ein Schritt je Handgriff, Tippen im selben Feld zählt zusammen. */
    function merken() {
      var s = stand();
      if (s === jetzt) { letzteWahl = (bausteine[gew] || {}).id || ''; return; }
      var a = document.activeElement, tippt = a && a === zuletzt.feld && Date.now() - zuletzt.zeit < 2500 && /^(INPUT|TEXTAREA)$/.test(a.tagName) && a.type !== 'checkbox' && a.type !== 'radio';
      if (nativ) { while (verlauf.length && verlauf[verlauf.length - 1].s === s) verlauf.pop(); }      // zurück beim Stand davor: kein neuer Schritt
      else if (!tippt) { verlauf.push({s: jetzt, id: letzteWahl}); if (verlauf.length > 100) verlauf.shift(); }
      nativ = false;
      zuletzt = {feld: a, zeit: Date.now()};
      voraus = [];
      jetzt = s;
      nachAenderung();
    }
    var letzteWahl = '';
    function nachAenderung() {
      letzteWahl = (bausteine[gew] || {}).id || '';
      rueck.disabled = !verlauf.length;
      vor.hidden = !voraus.length;
      gliederungZeichnen();
      clearTimeout(uhr);
      if (gesperrt) return;
      standZeigen('speichert …', '');
      uhr = setTimeout(sichern, 600);
    }
    function schritt(von, nach) {
      if (!von.length) return;
      merken();
      var x = von.pop();
      nach.push({s: jetzt, id: (bausteine[gew] || {}).id});
      var d = JSON.parse(x.s);
      bausteine = d.b;
      Array.prototype.forEach.call(form.elements, function (e) {
        if (!e.name || EIGEN.indexOf(e.name) >= 0) return;
        var w = d.f.filter(function (f) { return f[0] === e.name; }).map(function (f) { return f[1]; });
        if (e.type === 'checkbox' || e.type === 'radio') { var an = w.indexOf(e.value) >= 0; if (e.checked !== an) { e.checked = an; if (an && e.type === 'radio') e.dispatchEvent(new Event('change', {bubbles: true})); } } else if (w.length) e.value = w[0];
      });
      jetzt = stand();
      zuletzt = {feld: null, zeit: 0};
      gew = 0;
      waehlen(x.id || (bausteine[0] || {}).id, true);
      nachAenderung();
    }
    rueck.addEventListener('click', function () { schritt(verlauf, voraus); });
    vor.addEventListener('click', function () { schritt(voraus, verlauf); });
    form.addEventListener('input', function (e) { nativ = /^history/.test(e.inputType || ''); });
    ['input', 'change', 'click'].forEach(function (n) { form.addEventListener(n, merkenBald); });
    // Text, mit dem ein Feld begann: Steht er wieder da, hat der Browser nichts mehr zurückzunehmen, und Strg + Z nimmt den Schritt des Editors.
    form.addEventListener('focusin', function (e) { if (e.target.fbAnfang === undefined && typeof e.target.value === 'string') e.target.fbAnfang = e.target.value; });
    document.addEventListener('keydown', function (e) {
      if (!(e.ctrlKey || e.metaKey) || e.altKey || e.defaultPrevented) return;
      var t = e.key.toLowerCase(), tippt = /^(INPUT|TEXTAREA|SELECT)$/.test((e.target || {}).tagName || '') && ['checkbox', 'radio'].indexOf(e.target.type) < 0;
      if (t === 's') { e.preventDefault(); merken(); sichernGleich(); return; }          // „Übernehmen“ nie über die Tastatur nebenbei
      if (tippt && !(t === 'z' && !e.shiftKey && form.contains(e.target) && e.target.fbAnfang === e.target.value)) return;      // im Textfeld macht der Browser selbst rückgängig
      if (t === 'z' && !e.shiftKey) { e.preventDefault(); schritt(verlauf, voraus); } else if (t === 'y' || (t === 'z' && e.shiftKey)) { e.preventDefault(); schritt(voraus, verlauf); }
    });
    function standZeigen(text, art) { marke2.textContent = text; marke2.className = 'tag' + (art ? ' ' + art : ''); marke2.hidden = !text; }
    function sichernGleich() { clearTimeout(uhr); return sichern(); }
    /** Entwurf speichern (nur wenn sich etwas geändert hat) und die Vorschau dazu holen; nie zwei Aufträge gleichzeitig. */
    function sichern() {
      clearTimeout(uhr);
      if (gesperrt) return Promise.resolve(false);
      if (laufend) return laufend.then(function () { return jetzt !== gesichert || gezeigt !== als.vers + als.vertr ? sichern() : true; });
      var s = jetzt, neu = s !== gesichert, sichtJetzt = als.vers + als.vertr, d = new URLSearchParams();
      felder().forEach(function (f) { d.append(f[0], f[1]); });
      ['id', 'entwurf', 'stand', 'version', 'praxisherz-csrf', 'aktiv_vorher'].forEach(function (n) { d.append(n, form.elements[n].value); });
      d.append('daten', JSON.stringify({bausteine: bausteine}));
      d.append('als_vers', als.vers);
      d.append('als_vertr', als.vertr ? '1' : '0');
      if (!neu) d.append('nur', 'ansicht');
      laufend = fetch(basis + '/vorlagen/entwurf', {method: 'POST', credentials: 'same-origin', body: d}).then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (j) { return {code: r.status, j: j}; });
      }).then(function (x) {
        laufend = null;
        if (!x.j.ok) { var f = new Error(x.j.error || 'Speichern gerade nicht möglich.'); f.endgueltig = x.code === 409 || x.code === 403; throw f; }
        if (x.j.entwurf) {
          form.elements.entwurf.value = x.j.entwurf.id;
          form.elements.stand.value = x.j.entwurf.stand;
          verwerfen.hidden = false;
          verwerfen.form.elements.entwurf.value = x.j.entwurf.id;
          if (form.elements.id.value === '0') history.replaceState(null, '', basis + '/vorlagen?neu=1&entwurf=' + x.j.entwurf.id);
          entwurfDa = true;
        }
        gesichert = s;
        var ruht = jetzt === s;
        if (typeof x.j.aktiv === 'boolean') aktivNehmen(x.j.aktiv, d.get('aktiv') === '1');
        gezeigt = sichtJetzt;
        bild = x.j;
        if (ruht) standZeigen(entwurfDa ? '✓ Entwurf gespeichert' : '', 'ok');
        fehltZeigen();
        vorschauZeigen();
        return true;
      }).catch(function (f) {
        laufend = null;
        gesperrt = !!f.endgueltig;
        standZeigen('Nicht gespeichert', 'err');
        fehltKasten.hidden = false;
        fehltKasten.className = 'error';
        fehltKasten.textContent = f.message + (gesperrt ? '' : ' Es wird gleich noch einmal versucht.');
        if (!gesperrt) uhr = setTimeout(sichern, 8000);
        return false;
      });
      return laufend;
    }
    /** In der Liste ein- oder ausgeschaltet, während der Bogen hier offen ist: Der Schalter gilt, ohne dass etwas anderes verloren geht. */
    function aktivNehmen(an, geschickt) {
      var c = form.elements.aktiv, unveraendert = jetzt === gesichert;
      var tausch = function (s) {
        var d = JSON.parse(s), nur = d.f.filter(function (f) { return f[0] !== 'aktiv'; });
        if (an) nur.splice(Math.max(0, felder().map(function (f) { return f[0]; }).indexOf('aktiv')), 0, ['aktiv', '1']);
        d.f = nur;
        return JSON.stringify(d);
      };
      form.elements.aktiv_vorher.value = an ? '1' : '0';
      if (geschickt === an) return;                 // wie geschickt; inzwischen hier umgestellt zählt beim nächsten Speichern
      c.checked = an;
      [verlauf, voraus].forEach(function (l) { l.forEach(function (x) { x.s = tausch(x.s); }); });
      if (unveraendert) jetzt = gesichert = stand(); else jetzt = stand();
    }
    var entwurfDa = form.elements.entwurf.value !== '0';
    /** Was vor dem Übernehmen noch fehlt, mit einem Klick zur Frage. */
    function fehltZeigen() {
      var m = (bild && bild.fehler || '').match(/^Baustein (\d+): (.*)$/), b = m && bausteine[parseInt(m[1], 10) - 1];
      uebernehmen.disabled = !entwurfDa && jetzt === gesichert;
      fehltKasten.hidden = !bild || !bild.fehler || !entwurfDa;
      fehltKasten.className = 'fb-hinweis';
      fehltKasten.textContent = '';
      if (fehltKasten.hidden) return;
      fehltKasten.appendChild(el('span', '', 'Noch offen: ' + (m ? '„' + kurztext(b || {}) + '“ – ' + m[2] : bild.fehler) + ' '));
      if (b) fehltKasten.appendChild(knopf('secondary', 'Zur Frage', function () { waehlen(b.id); }));
    }
    form.addEventListener('submit', function (e) {
      form.elements.daten.value = JSON.stringify({bausteine: bausteine});
      if (fertig) return;
      e.preventDefault();
      if (gesperrt) return;
      merken();
      uebernehmen.disabled = true;
      sichernGleich().then(function (ok) {
        uebernehmen.disabled = false;
        if (!ok) return;
        if (bild.fehler) { entwurfDa = true; fehltZeigen(); fehltKasten.scrollIntoView({block: 'center'}); var k = fehltKasten.querySelector('button'); if (k) k.click(); return; }
        fertig = true;
        form.submit();
      });
    });
    form.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.type !== 'checkbox') e.preventDefault(); });   // Enter übernimmt nie nebenbei
    window.addEventListener('beforeunload', function (e) { if (!fertig && jetzt !== gesichert) { if (!gesperrt) sichernGleich(); e.preventDefault(); e.returnValue = ''; } });
    document.addEventListener('visibilitychange', function () { if (document.hidden && jetzt !== gesichert) sichernGleich(); });
    verwerfen.addEventListener('click', function () { fertig = true; clearTimeout(uhr); });

    // ---- Neue Fragen, fertige Gruppen, kopierte Fragen ----
    var ABLAGE = 'fb-kopie';
    function ablageSetzen(teil) { try { localStorage.setItem(ABLAGE, JSON.stringify(teil)); } catch (e) { /* zu groß oder gesperrt: dann nur in diesem Bogen */ } }
    function ablageLesen() { try { var x = JSON.parse(localStorage.getItem(ABLAGE) || 'null'); return Array.isArray(x) && x.length && x[0] && typen[x[0].typ] ? x : null; } catch (e) { return null; } }
    document.querySelector('[data-fb-neu]').addEventListener('click', function () { dazu([neuerBaustein('text')]); });
    document.querySelector('[data-fb-neu-abschnitt]').addEventListener('click', function () {
      var b = bausteine[gew];
      if (!b) { bausteine.push(b = neuerBaustein('text')); gew = 0; }
      if (!b.abschnitt) b.abschnitt = 'Neuer Abschnitt';
      zu[b.abschnitt] = false;
      suche.value = '';
      umbenennen = b.id;
      zeichnen();
      var z = gl.querySelector('.fb-gl-abschnitt input');
      if (z) z.scrollIntoView({block: 'nearest'});
    });
    var menue = document.querySelector('[data-fb-gruppen]');
    menue.addEventListener('toggle', function () {
      var l = menue.querySelector('div'), k = ablageLesen();
      while (l.firstChild) l.removeChild(l.firstChild);
      if (!menue.open) return;
      var zeile = function (name, klein, tun) { var z = knopf('', name, function () { menue.open = false; tun(); }); if (klein) z.appendChild(el('small', '', klein)); l.appendChild(z); };
      if (k) zeile('Kopierte Frage einfügen', kurz(k[0].frage || 'Hinweistext', 50), function () { dazu(F.kopieren(bausteine, k)); });
      (daten.gruppen || []).forEach(function (g) {
        zeile(g.name, '', function () { dazu(F.kopieren(bausteine, g.bausteine).map(F.vorgeben)); });
      });
    });
    document.addEventListener('click', function (e) { if (menue.open && !menue.contains(e.target)) menue.open = false; });
    menue.addEventListener('keydown', function (e) { if (e.key === 'Escape' && menue.open) { e.stopPropagation(); menue.open = false; menue.querySelector('summary').focus(); } });

    // ---- Handy: eine der drei Spalten auf einmal ----
    var reiter = document.querySelectorAll('[data-fb-sicht]');
    function sicht(welche, zeigen) {
      var anders = ed.getAttribute('data-sicht') !== welche;
      ed.setAttribute('data-sicht', welche);
      reiter.forEach(function (r) { var an = r.getAttribute('data-fb-sicht') === welche; r.classList.toggle('on', an); r.setAttribute('aria-pressed', String(an)); });
      // Handy: Die Spalten stehen nicht nebeneinander, also an den Anfang der neuen (unter die haftende Leiste)
      if (zeigen && anders && getComputedStyle(ed).gridTemplateColumns.split(' ').length === 1) window.scrollTo(0, Math.max(0, reiter[0].parentNode.getBoundingClientRect().top + window.pageYOffset - 110));
      // Zurück in der Liste: die zuletzt bearbeitete Frage steht im Bild
      var an = welche === 'fragen' && zeigen && anders ? gl.querySelector('.fb-gl-zeile.an') : null;
      if (an && getComputedStyle(ed).gridTemplateColumns.split(' ').length === 1) { var ort = an.getBoundingClientRect(); if (ort.bottom > window.innerHeight - 140) an.scrollIntoView({block: 'center'}); }
    }
    reiter.forEach(function (r) { r.addEventListener('click', function () { sicht(r.getAttribute('data-fb-sicht'), true); }); });
    if (versWahl) versWahl.addEventListener('change', zeichnenBald);

    alsPassend();
    jetzt = gesichert = stand();
    letzteWahl = (bausteine[gew] || {}).id || '';
    zeichnen();
    sicht('fragen');
    standZeigen(entwurfDa ? '✓ Entwurf gespeichert' : '', 'ok');
    uebernehmen.disabled = !entwurfDa;
    rueck.disabled = true;
    // Die Seite im Rahmen kann schon fertig sein, bevor dieses Skript lauscht: noch einmal laden meldet sie sicher.
    rahmen.src = basis + '/vorlagen/vorschau';
    sichern();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', editor); else editor();
})();
