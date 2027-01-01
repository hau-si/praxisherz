// Signatur: Editor für Vorlagen (Entwurf C). Links Bausteine und Vorlagen, Mitte das Dokument als Zeilen, rechts die
// Eigenschaften der gewählten Zeile und die Vorschau am Pad. Daten aus <script type="application/json" id="ed-daten">,
// Speichern per fetch (JSON) an /editor/speichern, Bilder roh an /editor/bild. Keine Inline-Stile (CSP), alles maskiert.
(function () {
  'use strict';
  var quelle = document.getElementById('ed-daten');
  if (!quelle) return;
  var D = JSON.parse(quelle.textContent);
  var csrf = (document.querySelector('meta[name="praxisherz-csrf"]') || {}).content || '';
  var bloecke = D.bloecke || [];
  var vorlage = D.vorlage;
  var gewaehlt = -1, geaendert = false, zaehler = 0;
  var $ = function (id) { return document.getElementById(id); };
  var BEISPIEL = { patient: 'Max Mustermann', vorname: 'Max', nachname: 'Mustermann', anrede: 'Herr', briefanrede: 'Sehr geehrter Herr Mustermann',
    datum: new Date().toLocaleDateString('de-DE'), praxis: 'Praxis Dr. med. Erika Beispiel', leistung: 'Ultraschall', leistungen: '– Ultraschall – 45,00 €',
    betrag: '45,00', geburtsdatum: '01.02.1970', telefon: '030 1234567', email: 'max@example.org', adresse: 'Musterstraße 1, 12345 Musterstadt' };
  BEISPIEL.laborwerte = '– Vitamin D: etwa 32,17 €\n– Zink: Preis nennt das Labor';
  var MUSTER = { leistung: BEISPIEL.leistung, leistungen: BEISPIEL.leistungen, betrag: BEISPIEL.betrag };

  function el(tag, klasse, text) { var e = document.createElement(tag); if (klasse) e.className = klasse; if (text !== undefined) e.textContent = text; return e; }
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function einsetzen(s) { return String(s).replace(/\{\{\s*([^{}]*?)\s*\}\}/g, function (m, n) { return BEISPIEL[n] !== undefined ? BEISPIEL[n] : m; }); }
  // Auszeichnung wie Bausteine::html (PHP): erst maskieren, dann **fett**, __unterstrichen__, *kursiv*, Listen, Überschrift.
  function inline(s) {
    s = esc(s);
    s = s.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>').replace(/__(.+?)__/g, '<u>$1</u>');
    return s.replace(/(^|[^*\w])\*(?!\s)(.+?)(?<!\s)\*(?![*\w])/g, '$1<em>$2</em>');
  }
  function html(text) {
    var out = '', liste = '';
    String(text).split('\n').forEach(function (z) {
      var m = /^- (.*)$/.exec(z), art = m ? 'ul' : '';
      if (!m) { m = /^\d{1,2}\. (.*)$/.exec(z); art = m ? 'ol' : ''; }
      if (liste && art !== liste) { out += '</' + liste + '>'; liste = ''; }
      if (art) { if (!liste) { out += '<' + art + '>'; liste = art; } out += '<li>' + inline(m[1]) + '</li>'; }
      else if (/^# /.test(z)) out += '<h3>' + inline(z.slice(2)) + '</h3>';
      else if (!z.trim()) out += '<br>';
      else out += '<p>' + inline(z) + '</p>';
    });
    return out + (liste ? '</' + liste + '>' : '');
  }
  function neueId() { zaehler++; return ('n' + Date.now().toString(36) + zaehler).slice(-16); }
  function vorgabe(typ) {
    var b = { id: neueId(), typ: typ };
    if (typ === 'text') b.text = 'Neuer Text';
    if (typ === 'patientendaten') { b.felder = ['email', 'telefon']; b.aenderbar = true; }
    if (typ === 'ankreuz') { b.text = 'Ich stimme zu.'; b.pflicht = false; }
    if (typ === 'einzel' || typ === 'mehrfach') { b.frage = 'Ihre Wahl'; b.optionen = ['Ja', 'Nein']; b.pflicht = typ === 'einzel'; }
    if (typ === 'liste') { b.eintraege = ['Erster Punkt', 'Zweiter Punkt']; b.nummeriert = false; }
    if (typ === 'bild') { b.datei = ''; b.breite = 100; b.text = ''; }
    return b;
  }
  function aendern() { geaendert = true; $('ed-speichern').classList.add('ed-ungespeichert'); }
  function meldung(text, fehler) { var m = $('ed-meldung'); m.textContent = text; m.hidden = !text; m.className = 'ed-meldung ' + (fehler ? 'error' : 'notice'); m.setAttribute('role', fehler ? 'alert' : 'status'); }

  // ---- Dokument (Mitte) ----
  function kurz(b) {
    if (b.typ === 'text') return html(einsetzen(b.text));
    if (b.typ === 'patientendaten') return b.felder.map(function (f) { return '<div class="ed-feld">' + esc(D.felder[f]) + ': {{' + esc(f) + '}}' + (b.aenderbar ? ' <em>am Pad änderbar</em>' : '') + '</div>'; }).join('');
    if (b.typ === 'ankreuz') return '<span class="ed-kasten"></span>' + inline(b.text) + (b.pflicht ? ' <span class="ed-chip">Pflicht</span>' : '');
    if (b.typ === 'einzel' || b.typ === 'mehrfach') return '<strong>' + inline(b.frage) + '</strong>' + (b.pflicht ? ' <span class="ed-chip">Pflicht</span>' : '') + '<div>'
      + b.optionen.map(function (o) { return '<span class="' + (b.typ === 'einzel' ? 'ed-kreis' : 'ed-kasten') + '"></span>' + esc(o); }).join(' &nbsp; ') + '</div>';
    if (b.typ === 'liste') return '<' + (b.nummeriert ? 'ol' : 'ul') + '>' + b.eintraege.map(function (e) { return '<li>' + inline(e) + '</li>'; }).join('') + '</' + (b.nummeriert ? 'ol' : 'ul') + '>';
    if (b.typ === 'bild') return b.datei ? '<img class="ed-bild b' + Math.round((b.breite || 100) / 10) * 10 + '" alt="" src="' + esc(D.basis + '/bild/' + b.datei) + '">' + (b.text ? '<div class="muted">' + esc(b.text) + '</div>' : '') : '<span class="muted">Noch kein Bild gewählt.</span>';
    if (b.typ === 'trenner') return '<hr>';
    if (b.typ === 'seite') return '<span class="muted">— neue Seite am Pad —</span>';
    return '';
  }
  var sym = function (name) { return window.Praxisherz.symbol(name); };
  function dokument(fokus, art) {
    var d = $('ed-dokument');
    d.textContent = '';
    bloecke.forEach(function (b, i) {
      var z = el('div', 'ed-zeile' + (i === gewaehlt ? ' an' : ''));
      z.tabIndex = 0;
      z.setAttribute('role', 'button');
      z.setAttribute('aria-label', (D.typen[b.typ] || b.typ) + ', Zeile ' + (i + 1));
      var griff = window.Praxisherz.griff();
      var typ = el('span', 'ed-typ', D.typen[b.typ] || b.typ);
      var inhalt = el('div', 'ed-inhalt'); inhalt.innerHTML = kurz(b); // kurz() maskiert alle Eingaben
      var knoepfe = el('span', 'ed-zknoepfe');
      var knopf = function (symbol, titel, klasse, tun) {
        var bt = el('button', 'ed-mini' + (klasse ? ' ' + klasse : '')); bt.type = 'button'; bt.title = titel; bt.setAttribute('aria-label', titel); bt.setAttribute('data-k', symbol); bt.appendChild(sym(symbol));
        bt.addEventListener('click', function (e) { e.stopPropagation(); tun(); });
        knoepfe.appendChild(bt); return bt;
      };
      knopf('hoch', 'Nach oben', '', function () { verschieben(i, i - 1, 'hoch'); }).disabled = i === 0;
      knopf('runter', 'Nach unten', '', function () { verschieben(i, i + 1, 'runter'); }).disabled = i === bloecke.length - 1;
      knopf('kopieren', 'Zeile kopieren', '', function () { var c = JSON.parse(JSON.stringify(b)); c.id = neueId(); bloecke.splice(i + 1, 0, c); gewaehlt = i + 1; aendern(); alles(); });
      knopf('loeschen', 'Zeile entfernen', 'rot', function () {
        if (bloecke.length < 2) { meldung('Die Vorlage braucht mindestens eine Zeile.', true); return; }
        var weg = bloecke.splice(i, 1)[0]; gewaehlt = Math.min(gewaehlt, bloecke.length - 1); aendern(); alles();
        window.Praxisherz.rueckgaengig('Zeile entfernt.', function () { bloecke.splice(Math.min(i, bloecke.length), 0, weg); gewaehlt = bloecke.indexOf(weg); aendern(); alles(); });
      });
      z.appendChild(griff); z.appendChild(typ); z.appendChild(inhalt); z.appendChild(knoepfe);
      z.addEventListener('click', function () { gewaehlt = i; alles(i); zuEigenschaften(); });
      z.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target === z) { gewaehlt = i; alles(i); } });
      d.appendChild(z);
    });
    d.appendChild(el('div', 'ed-ende', 'Baustein hierher ziehen oder anklicken'));
    // Nach dem Neuzeichnen bleibt der Fokus auf der Zeile bzw. dem Pfeilknopf (sonst müsste man sie mit der Tastatur neu ansteuern)
    if (typeof fokus === 'number') { var zf = d.children[fokus], kf = zf && art ? zf.querySelector('[data-k="' + art + '"]:not(:disabled)') : null; if (kf || zf) (kf || zf).focus({ preventScroll: true }); }
  }
  // Am Handy stehen die Eigenschaften unter dem Dokument: nach dem Antippen einer Zeile dorthin rollen, „Zurück zum Dokument“ führt wieder zur Zeile.
  function untereinander() { return $('ed-eigenschaften').closest('.ed-rechts').getBoundingClientRect().left <= $('ed-dokument').getBoundingClientRect().left + 40; }
  function zuEigenschaften() { if (untereinander()) $('ed-eigenschaften').closest('.card').scrollIntoView({ block: 'start' }); }
  function verschieben(von, nach, art) {
    if (nach < 0 || nach >= bloecke.length || von === nach) return false;
    var b = bloecke.splice(von, 1)[0];
    bloecke.splice(nach, 0, b); gewaehlt = nach; aendern(); alles(nach, art);
    return true;
  }
  function einfuegen(typ, an) {
    if (bloecke.length >= 100) { meldung('Höchstens 100 Bausteine je Vorlage.', true); return; }
    bloecke.splice(an, 0, vorgabe(typ)); gewaehlt = an; aendern(); alles();
  }

  // ---- Eigenschaften (rechts) ----
  function feld(label, eingabe) { var l = el('label', 'ed-label', label); l.appendChild(eingabe); return l; }
  function haken(label, wert, setzen) {
    var l = el('label', 'check'), c = el('input'); c.type = 'checkbox'; c.checked = !!wert;
    c.addEventListener('change', function () { setzen(c.checked); aendern(); dokument(); vorschau(); });
    l.appendChild(c); l.appendChild(document.createTextNode(' ' + label)); return l;
  }
  function eingabe(wert, setzen, mehrzeilig, max) {
    var e = el(mehrzeilig ? 'textarea' : 'input'); e.value = wert || ''; if (max) e.maxLength = max; if (mehrzeilig) e.rows = mehrzeilig;
    e.addEventListener('input', function () { setzen(e.value); aendern(); dokument(); vorschau(); });
    return e;
  }
  function zeilenListe(arr) { return arr.join('\n'); }
  function ausZeilen(s) { return s.split('\n').map(function (z) { return z.trim(); }).filter(function (z) { return z; }); }
  function platzhalterWahl(ziel) {
    var s = el('select', 'ed-platzhalter'); s.setAttribute('aria-label', 'Platzhalter einfügen');
    s.appendChild(new Option('{{ Platzhalter einfügen }}', ''));
    Object.keys(D.platzhalter).forEach(function (k) { s.appendChild(new Option('{{' + k + '}} – ' + D.platzhalter[k], k)); });
    s.addEventListener('change', function () { if (!s.value) return; umschliessen(ziel, '{{' + s.value + '}}', ''); s.value = ''; });
    return s;
  }
  // Auszeichnung um die Auswahl im Textfeld setzen (Werkzeugleiste).
  function umschliessen(t, vor, nach) {
    var a = t.selectionStart, b = t.selectionEnd, v = t.value;
    t.value = v.slice(0, a) + vor + v.slice(a, b) + nach + v.slice(b);
    t.selectionStart = a + vor.length; t.selectionEnd = b + vor.length; t.focus();
    t.dispatchEvent(new Event('input'));
  }
  function zeilenAnfang(t, vor) {
    var a = t.value.lastIndexOf('\n', t.selectionStart - 1) + 1;
    t.value = t.value.slice(0, a) + vor + t.value.slice(a); t.focus(); t.dispatchEvent(new Event('input'));
  }
  function eigenschaften() {
    var p = $('ed-eigenschaften');
    p.textContent = '';
    var b = bloecke[gewaehlt];
    if (!b) { p.appendChild(el('p', 'muted', 'Eine Zeile im Dokument anklicken.')); return; }
    p.appendChild(el('p', 'ed-typkopf', D.typen[b.typ] || b.typ));
    if (b.typ === 'text') {
      var t = eingabe(b.text, function (v) { b.text = v; }, 10, 20000);
      var leiste = el('div', 'ed-leiste');
      [['F', 'Fett', '**', '**'], ['K', 'Kursiv', '*', '*'], ['U', 'Unterstrichen', '__', '__']].forEach(function (k) {
        var bt = el('button', 'ed-mini', k[0]); bt.type = 'button'; bt.title = k[1]; bt.setAttribute('aria-label', k[1]);
        bt.addEventListener('click', function () { umschliessen(t, k[2], k[3]); }); leiste.appendChild(bt);
      });
      [['• Liste', 'Aufzählung', '- '], ['1. Liste', 'Nummerierte Liste', '1. '], ['Überschrift', 'Überschrift', '# ']].forEach(function (k) {
        var bt = el('button', 'ed-mini breit', k[0]); bt.type = 'button'; bt.title = k[1];
        bt.addEventListener('click', function () { zeilenAnfang(t, k[2]); }); leiste.appendChild(bt);
      });
      leiste.appendChild(platzhalterWahl(t));
      p.appendChild(leiste); p.appendChild(t);
      p.appendChild(el('p', 'muted klein-text', '**fett**, *kursiv*, __unterstrichen__; Zeilen mit „- “ oder „1. “ werden Listen, „# “ eine Überschrift.'));
    }
    if (b.typ === 'patientendaten') {
      Object.keys(D.felder).forEach(function (f) {
        p.appendChild(haken(D.felder[f], b.felder.indexOf(f) >= 0, function (an) {
          b.felder = Object.keys(D.felder).filter(function (x) { return x === f ? an : b.felder.indexOf(x) >= 0; });
        }));
      });
      p.appendChild(haken('Am Pad vom Patienten änderbar (geht nach der Unterschrift an T2med)', b.aenderbar, function (an) { b.aenderbar = an; }));
    }
    if (b.typ === 'ankreuz') {
      var tt = eingabe(b.text, function (v) { b.text = v; }, 3, 500);
      p.appendChild(feld('Text neben dem Kästchen', tt)); p.appendChild(platzhalterWahl(tt));
      p.appendChild(haken('Pflichtfeld (muss angekreuzt werden)', b.pflicht, function (an) { b.pflicht = an; }));
    }
    if (b.typ === 'einzel' || b.typ === 'mehrfach') {
      p.appendChild(feld('Frage', eingabe(b.frage, function (v) { b.frage = v; }, 0, 300)));
      var moegl = eingabe(zeilenListe(b.optionen), function (v) { b.optionen = ausZeilen(v); }, 5);
      moegl.addEventListener('change', function () { if (b.typ === 'einzel') { if (typeof b.vorwahl === 'number' && b.vorwahl >= (b.optionen || []).length) delete b.vorwahl; eigenschaften(); } });   // Vorbelegung und Bedeutungen unten neu zeichnen
      p.appendChild(feld('Möglichkeiten (eine je Zeile, 2 bis 12)', moegl));
      p.appendChild(haken(b.typ === 'einzel' ? 'Pflichtfeld (eine Möglichkeit muss gewählt werden)' : 'Pflichtfeld (mindestens eine Möglichkeit)', b.pflicht, function (an) { b.pflicht = an; }));
      if (b.typ === 'einzel') {
        // Vorbelegte Möglichkeit: am Pad schon gewählt, der Patient kann sie ändern.
        var vw = el('select');
        [['', '– keine –']].concat((b.optionen || []).map(function (o, n) { return [String(n), o]; })).forEach(function (w) {
          var x = el('option', '', w[1]); x.value = w[0]; x.selected = (typeof b.vorwahl === 'number' ? String(b.vorwahl) : '') === w[0]; vw.appendChild(x);
        });
        vw.addEventListener('change', function () { if (vw.value === '') delete b.vorwahl; else b.vorwahl = parseInt(vw.value, 10); aendern(); });
        p.appendChild(feld('Vorbelegt (der Patient kann am Pad ändern)', vw));
        // Rechnungsversand: Die Wahl des Patienten wird Voreinstellung in der Kasse (je Möglichkeit Brief, Brief mit Duplikat oder E-Mail).
        p.appendChild(haken('Rechnungsversand: Die Antwort legt in der Kasse fest, wie dieser Patient Rechnungen bekommt', Array.isArray(b.versand), function (an) {
          if (an) b.versand = (b.optionen || []).map(function (o, n) { return n === 0 ? 'post' : (n === 1 ? 'emailsms' : ''); }); else delete b.versand;
          eigenschaften();
        }));
        if (Array.isArray(b.versand)) {
          (b.optionen || []).forEach(function (o, n) {
            var s = el('select');
            [['', '– keine Bedeutung –'], ['post', 'Brief'], ['postdup', 'Brief mit Duplikat'], ['emailsms', 'E-Mail, Passwort per SMS'], ['emailgeb', 'E-Mail, Passwort ist das Geburtsdatum (schützt nicht vor Personen, die es kennen)'], ['email', 'E-Mail, Passwort wie in der Kasse eingestellt']].forEach(function (w) {
              var x = el('option', '', w[1]); x.value = w[0]; x.selected = (b.versand[n] || '') === w[0]; s.appendChild(x);
            });
            s.addEventListener('change', function () { b.versand[n] = s.value; aendern(); });
            p.appendChild(feld('„' + o + '“ bedeutet', s));
          });
          p.appendChild(el('p', 'muted klein-text', 'Für E-Mail braucht die Kasse die E-Mail-Adresse und – beim Passwort per SMS – die Handynummer: am besten davor einen Baustein „Patientendaten“ mit E-Mail und Telefon setzen, den der Patient am Pad bestätigt oder ändert. Mit seiner Unterschrift unter dem Dokument bestätigt der Patient auch diese Wahl; schreiben Sie den Wunsch deshalb am besten in die Möglichkeit selbst („Per E-Mail als geschützte Datei, Passwort per SMS“).'));
        }
        // Dokumentenversand und Einwilligung in den Versand per E-Mail: gehen ins Verzeichnis der Basis (Praxis → Verzeichnis).
        [['dokversand', 'Dokumentenversand: Die Antwort legt im Verzeichnis fest, ob der Patient Dokumente per E-Mail bekommt', [['', '– keine Bedeutung –'], ['mail', 'Dokumente per E-Mail'], ['nein', 'Dokumente nur in der Praxis']], ['mail', 'nein']],
         ['einwilligung', 'Einwilligung in den Versand per E-Mail (gilt mit der Unterschrift am Pad als schriftlich)', [['', '– keine Bedeutung –'], ['ja', 'Willigt ein'], ['nein', 'Willigt nicht ein']], ['ja', 'nein']]].forEach(function (art) {
          var name = art[0];
          p.appendChild(haken(art[1], Array.isArray(b[name]), function (an) {
            if (an) b[name] = (b.optionen || []).map(function (o, n) { return art[3][n] || ''; }); else delete b[name];
            eigenschaften();
          }));
          if (!Array.isArray(b[name])) return;
          (b.optionen || []).forEach(function (o, n) {
            var s = el('select');
            art[2].forEach(function (w) { var x = el('option', '', w[1]); x.value = w[0]; x.selected = (b[name][n] || '') === w[0]; s.appendChild(x); });
            s.addEventListener('change', function () { b[name][n] = s.value; aendern(); });
            p.appendChild(feld('„' + o + '“ bedeutet', s));
          });
        });
      }
    }
    if (b.typ === 'liste') {
      p.appendChild(feld('Einträge (einer je Zeile)', eingabe(zeilenListe(b.eintraege), function (v) { b.eintraege = ausZeilen(v); }, 6)));
      p.appendChild(haken('Nummeriert', b.nummeriert, function (an) { b.nummeriert = an; }));
    }
    if (b.typ === 'bild') {
      var datei = el('input'); datei.type = 'file'; datei.accept = 'image/png,image/jpeg';
      var stand = el('p', 'muted klein-text', b.datei ? 'Bild gespeichert.' : 'PNG oder JPEG, höchstens 3 MB.');
      datei.addEventListener('change', function () {
        var f = datei.files[0]; if (!f) return;
        stand.textContent = 'Wird hochgeladen …';
        fetch(D.basis + '/editor/bild', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/octet-stream', 'X-Praxisherz-CSRF': csrf }, body: f })
          .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
          .then(function (r) { if (!r.ok) throw new Error(r.j.error || 'Hochladen nicht möglich.'); b.datei = r.j.datei; stand.textContent = 'Bild gespeichert.'; aendern(); dokument(); vorschau(); })
          .catch(function (e) { stand.textContent = e.message; });
      });
      p.appendChild(feld('Bild wählen', datei)); p.appendChild(stand);
      var breite = el('input'); breite.type = 'range'; breite.min = 20; breite.max = 100; breite.step = 10; breite.value = b.breite || 100;
      breite.addEventListener('input', function () { b.breite = parseInt(breite.value, 10); aendern(); dokument(); vorschau(); });
      p.appendChild(feld('Breite', breite));
      p.appendChild(feld('Bildunterschrift (freiwillig)', eingabe(b.text, function (v) { b.text = v; }, 0, 200)));
    }
    if (b.typ === 'trenner' || b.typ === 'seite') p.appendChild(el('p', 'muted', b.typ === 'seite' ? 'Am Pad beginnt hier eine neue Seite.' : 'Eine waagerechte Linie.'));
    else {
      // Eintrag in die T2med-Akte: eigener, meist kürzerer Text; {{antwort}} = Antwort am Pad.
      var box = el('details', 'fold ed-akte'); if (b.akte) box.open = true;
      box.appendChild(el('summary', '', 'Eintrag in die Akte' + (b.akte ? ' ✓' : '')));
      var at = eingabe(b.akte || '', function (v) { if (v.trim()) b.akte = v; else delete b.akte; }, 2, 300);
      at.placeholder = b.typ === 'text' || b.typ === 'liste' || b.typ === 'bild' ? 'z. B. Aufklärung über Risiken erfolgt' : 'z. B. Einwilligung Fotos: {{antwort}}';
      box.appendChild(at);
      if (['ankreuz', 'einzel', 'mehrfach', 'patientendaten'].indexOf(b.typ) >= 0) {
        var ab = el('button', 'ed-mini breit', '{{antwort}}'); ab.type = 'button'; ab.title = 'Antwort des Patienten einsetzen (ja/nein, gewählte Möglichkeit, Werte)';
        ab.addEventListener('click', function () { umschliessen(at, '{{antwort}}', ''); }); box.appendChild(ab);
      }
      box.appendChild(el('p', 'muted klein-text', 'Leer: dieser Baustein erscheint nicht im Akteneintrag. Der Eintrag geht nach der Unterschrift mit dem Kürzel der Vorlage an T2med, das PDF immer.'));
      p.appendChild(box);
    }
  }

  // ---- Vorschau am Pad (rechts unten) ----
  function vorschau() {
    leistungZeigen();
    var v = $('ed-vorschau'), o = '<div class="ed-pt">' + esc($('ed-titel').value || 'Titel') + '</div>';
    bloecke.forEach(function (b) {
      if (b.typ === 'text') o += html(einsetzen(b.text));
      else if (b.typ === 'patientendaten') o += b.felder.map(function (f) { return '<div class="ed-feld">' + esc(D.felder[f]) + ': ' + esc(BEISPIEL[f]) + (b.aenderbar ? ' <em>Ändern</em>' : '') + '</div>'; }).join('');
      else if (b.typ === 'ankreuz') o += '<p><span class="ed-kasten"></span>' + inline(einsetzen(b.text)) + (b.pflicht ? ' *' : '') + '</p>';
      else if (b.typ === 'einzel' || b.typ === 'mehrfach') o += '<p><strong>' + inline(einsetzen(b.frage)) + (b.pflicht ? ' *' : '') + '</strong><br>' + b.optionen.map(function (x) { return '<span class="' + (b.typ === 'einzel' ? 'ed-kreis' : 'ed-kasten') + '"></span>' + esc(einsetzen(x)); }).join('<br>') + '</p>';
      else if (b.typ === 'seite') o += '<div class="ed-seitenwechsel">Seite weiter</div>';
      else o += kurz(b);
    });
    v.innerHTML = o + '<div class="ed-pknoepfe"><span>Zurück</span><span class="h">Weiter</span></div>';
  }

  var zurueck = el('button', 'secondary mit-icon ed-zurueck'); zurueck.type = 'button';
  zurueck.appendChild(sym('hoch')); zurueck.appendChild(document.createTextNode('Zurück zum Dokument'));
  zurueck.addEventListener('click', function () { var z = $('ed-dokument').children[Math.max(gewaehlt, 0)]; if (z) z.scrollIntoView({ block: 'center' }); });
  $('ed-eigenschaften').after(zurueck);
  function alles(fokus, art) { beispiele(); dokument(fokus, art); eigenschaften(); vorschau(); }

  // ---- Kopf: Titel, Art, aktiv, Fassung, Speichern ----
  var art = $('ed-art');
  Object.keys(D.arten).forEach(function (k) { art.appendChild(new Option(D.arten[k], k)); });
  $('ed-titel').value = vorlage.titel; art.value = vorlage.art; $('ed-aktiv').checked = vorlage.aktiv; $('ed-kuerzel').value = vorlage.kuerzel || ''; $('ed-gruppen').value = vorlage.gruppen || '';
  $('ed-leistungen').value = vorlage.leistungen || ''; $('ed-ablauf').checked = !!vorlage.ablauf; $('ed-zweite').value = vorlage.zweite || '';
  // Symbol und Farbe der Vorlage (Startseite): Auswahlknöpfe vom Server, hier vorbelegt.
  function wahlWert(name) { var r = document.querySelector('input[name="' + name + '"]:checked'); return r ? r.value : ''; }
  ['ed-symbol', 'ed-farbe'].forEach(function (name) {
    var soll = name === 'ed-symbol' ? (vorlage.symbol || '') : String(vorlage.farbe || 0);
    document.querySelectorAll('input[name="' + name + '"]').forEach(function (r) { r.checked = r.value === soll; r.addEventListener('change', aendern); });
  });
  if (vorlage.leistungen || vorlage.ablauf || vorlage.zweite || vorlage.symbol || vorlage.farbe) $('ed-mehr').open = true;
  // Beispielwerte der Vorschau: gewählte Leistung und Betrag statt der erfundenen
  function beispiele() {
    var p = preisText(), da = kl && kl.length;
    BEISPIEL.gilt_bis = giltBis(vorlage.original ? vorlage.gilt_original || 0 : giltMonate());
    BEISPIEL.betrag = p || MUSTER.betrag;
    BEISPIEL.leistung = da ? kl.map(function (l) { return l.name; }).join(', ') : MUSTER.leistung;
    BEISPIEL.leistungen = da ? kl.map(function (l) { return '– ' + (l.code ? 'GOÄ ' + l.code + ': ' : '') + l.name; }).join('\n') + (p ? (kl.length === 1 ? ' – ' : '\n– Zusammen: ') + p + ' €' : '') : MUSTER.leistungen;
  }
  // Leistungen aus der Liste der Kasse: suchen, anklicken, fertig; daneben der Betrag, der im Vertrag steht.
  var kl = Array.isArray(vorlage.kassenleistungen) ? vorlage.kassenleistungen : [];
  function klName(l) { return l.name + (l.code ? ' · GOÄ ' + l.code : ''); }
  // „45“, „45.5“ → „45,00“, „45,50“
  function preisText() { var m = /^(\d+)(?:[.,](\d{1,2}))?$/.exec($('ed-preis').value.replace('€', '').trim()); return m ? m[1] + ',' + ((m[2] || '') + '00').slice(0, 2) : ''; }
  /** Alle Texte ohne Auszeichnung (fett, unterstrichen, kursiv), wie der Server sie prüft (Bausteine::ohneAuszeichnung). */
  function reinText() { return JSON.stringify(bloecke).replace(/\*\*|__/g, '').replace(/\*([^*"\\]+)\*/g, '$1'); }
  function betragImText() {
    var voll = preisText(), text = reinText();
    if (/\{\{\s*betrag\s*\}\}/.test(text) || (kl.length && /\{\{\s*leistungen\s*\}\}/.test(text))) return true;
    return !!voll && (text.indexOf(voll) >= 0 || (/,00$/.test(voll) && new RegExp('(^|[^\\d.,])' + voll.slice(0, -3) + '(,-)?\\s*(€|Euro|EUR)').test(text)));
  }
  // „Gilt für“: 0 = eine Behandlung, sonst Monate ab der Unterschrift
  function giltMonate() { return $('ed-gilt').value === 'alle' ? parseInt($('ed-gilt-monate').value, 10) : 0; }
  /** Letzter Tag, wenn heute unterschrieben wird (wie Vertrag::bis). */
  function giltBis(monate) {
    if (!monate) return '…';
    var h = new Date(), z = new Date(h.getFullYear(), h.getMonth() + monate + 1, 0);
    z.setDate(Math.min(h.getDate(), z.getDate()));
    return ('0' + z.getDate()).slice(-2) + '.' + ('0' + (z.getMonth() + 1)).slice(-2) + '.' + z.getFullYear();
  }
  var GILT = { 1: '(1|eine[mns])\\s+Monats?', 3: '(3|drei)\\s+Monaten?', 6: '(6|sechs)\\s+Monaten?', 12: '((12|zwölf)\\s+Monaten?|(1|eine?[mns]?)\\s+Jahr(es)?)', 24: '((24|vierundzwanzig)\\s+Monaten?|(2|zwei)\\s+Jahren?)' };
  var GILT_BIS = /\{\{\s*gilt_bis\s*\}\}/;
  /** Steht der Zeitraum im Text? Wie Vertrag::zeitraumImText. */
  function giltImText(monate) {
    var text = reinText();
    return GILT_BIS.test(text) || text.split(/[.!?"]|\\n/).some(function (satz) {
      return new RegExp('(^|[^\\wäöüß])' + GILT[monate] + '\\b', 'i').test(satz) && /\b(gilt|gelten|gültig)/i.test(satz) && /\b(alle[nr]?|jede[nr]?|sämtliche[nr]?|weitere[nr]?)\b/i.test(satz);
    });
  }
  function giltZeigen() {
    var m = giltMonate(), h = $('ed-gilt-hinweis'), text = '';
    $('ed-gilt-monate').hidden = !m;
    if (m && !giltImText(m)) text = 'Der Zeitraum steht noch nicht im Text; so lange gilt der Vertrag an der Kasse nur für eine Behandlung.';
    else if (!m && GILT_BIS.test(JSON.stringify(bloecke))) text = 'Im Text steht der Platzhalter {{gilt_bis}}, gewählt ist aber „eine Behandlung“. Bitte den Satz löschen oder einen Zeitraum wählen.';
    h.hidden = !text; h.firstElementChild.textContent = text; $('ed-gilt-text').hidden = !m;
  }
  function leistungZeigen() {
    var block = $('ed-leistung'), fassung = !!vorlage.original;
    block.hidden = fassung || !((D.kasse || []).length || kl.length);
    if (block.hidden) return;
    var chips = $('ed-kl-chips'); chips.textContent = ''; chips.hidden = !kl.length;
    kl.forEach(function (l, i) {
      var aktuell = (D.kasse || []).filter(function (k) { return k.id === l.id; })[0], fehlt = (D.kasse || []).length && !aktuell;
      var c = el('button', 'us-chip an', klName(aktuell || l) + ' ×'); c.type = 'button';
      c.title = (fehlt ? 'Diese Leistung gibt es in der Kasse nicht mehr. ' : '') + 'Klicken entfernt sie aus der Vorlage'; c.setAttribute('aria-label', klName(aktuell || l) + ' entfernen');
      if (fehlt) c.className = 'us-chip ed-kl-fehlt';
      c.addEventListener('click', function () { kl.splice(i, 1); aendern(); beispiele(); dokument(); vorschau(); $('ed-kl-suche').focus(); });
      chips.appendChild(c);
    });
    var liste = $('ed-kl-liste'); liste.textContent = '';
    (D.kasse || []).forEach(function (k) { if (!kl.some(function (l) { return l.id === k.id; })) { var o = el('option'); o.value = klName(k); liste.appendChild(o); } });
    var preis = $('ed-preis').value.trim(), h = $('ed-kl-hinweis'), text = '';
    if (kl.length && !preis) text = 'Ohne Betrag zeigt die Kasse den Vertrag an, fragt vor dem Bezahlen aber weiter nach der Unterschrift.';
    else if (kl.length && !betragImText()) text = 'Der Betrag steht noch nicht im Text.';
    h.hidden = !text; h.firstElementChild.textContent = text; $('ed-kl-text').hidden = !preis || !text;
    giltZeigen();
  }
  function klWaehlen() {
    var s = $('ed-kl-suche'), q = s.value.trim().toLowerCase(); if (!q) return;
    var frei = (D.kasse || []).filter(function (k) { return !kl.some(function (l) { return l.id === k.id; }); });
    var genau = frei.filter(function (k) { return klName(k).toLowerCase() === q || k.name.toLowerCase() === q; });
    var teil = genau.length ? genau : frei.filter(function (k) { return klName(k).toLowerCase().indexOf(q) >= 0; });
    if (!genau.length && teil.length !== 1) return;
    kl.push(teil[0]); s.value = ''; aendern(); beispiele(); dokument(); vorschau();
  }
  $('ed-preis').value = vorlage.preis || '';
  $('ed-kl-suche').addEventListener('input', function () { var q = this.value.toLowerCase(); if ((D.kasse || []).some(function (k) { return klName(k).toLowerCase() === q; })) klWaehlen(); });
  $('ed-kl-suche').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); klWaehlen(); } });
  $('ed-kl-suche').addEventListener('change', klWaehlen);
  $('ed-preis').addEventListener('input', function () { aendern(); beispiele(); dokument(); vorschau(); });
  $('ed-preis').addEventListener('change', function () { this.value = preisText() || this.value; });
  $('ed-kl-text').addEventListener('click', function () {
    bloecke.push({ id: neueId(), typ: 'text', text: 'Kosten: {{betrag}} €' }); gewaehlt = bloecke.length - 1; aendern(); alles();
  });
  if (vorlage.gilt) { $('ed-gilt').value = 'alle'; $('ed-gilt-monate').value = String(vorlage.gilt); }
  ['ed-gilt', 'ed-gilt-monate'].forEach(function (id) { $(id).addEventListener('change', function () { aendern(); beispiele(); dokument(); vorschau(); }); });
  $('ed-gilt-text').addEventListener('click', function () {
    bloecke.push({ id: neueId(), typ: 'text', text: 'Diese Vereinbarung gilt für alle Behandlungen bis {{gilt_bis}}. Der Betrag gilt je Behandlung.' }); gewaehlt = bloecke.length - 1; aendern(); alles();
  });
  // Sprachfassungen: Übersetzen mit DeepL (Verbindung der Basis), Ergebnis als inaktive Vorlage zum Prüfen.
  (function () {
    var box = $('ed-sprachen'); if (!box || !vorlage.id) return;
    var fassungen = D.fassungen || [];
    if (vorlage.sprache && vorlage.sprache !== 'de') {
      var orig = fassungen.filter(function (f) { return f.sprache === 'de'; })[0];
      box.appendChild(el('p', 'ed-hinweis', 'Sprachfassung (' + (D.sprachen[vorlage.sprache] || vorlage.sprache) + ')' + (orig ? ' von „' + orig.titel + '“' : '')
        + '. Bitte den Text prüfen und erst dann „aktiv“ setzen. Änderungen an der deutschen Vorlage übernimmt „Neu übersetzen“ dort.'));
      $('ed-mehr').open = true;
      return;
    }
    var andere = fassungen.filter(function (f) { return f.sprache !== 'de'; });
    var kopf = el('p', 'ed-label', 'Sprachfassungen'); box.appendChild(kopf);
    if (andere.length) {
      var ul = el('ul', 'ed-fassungen');
      andere.forEach(function (f) {
        var li = el('li'), a = el('a', '', (D.sprachen[f.sprache] || f.sprache) + ': ' + f.titel + (f.aktiv ? '' : ' (noch nicht freigegeben)'));
        a.href = D.basis + '/editor?vorlage=' + f.id; li.appendChild(a); ul.appendChild(li);
      });
      box.appendChild(ul);
    }
    var reihe = el('div', 'ed-reihe'), wahl = el('select'); wahl.setAttribute('aria-label', 'Zielsprache');
    Object.keys(D.sprachen).forEach(function (k) { if (k !== 'de') wahl.appendChild(new Option(D.sprachen[k], k)); });
    var los = el('button', 'secondary', 'Übersetzen in …'); los.type = 'button';
    var stand = el('p', 'muted klein-text');
    if (!D.uebersetzung) { los.disabled = true; stand.textContent = 'Zum Übersetzen fehlt der Schlüssel von DeepL (Einrichtung → Verbindungen → Übersetzung). Den trägt ein Admin ein.'; }
    else stand.textContent = 'Übersetzt mit DeepL (nur der Vorlagentext, keine Patientendaten). Eine vorhandene Fassung dieser Sprache wird erneuert und wieder auf „nicht freigegeben“ gesetzt.';
    los.addEventListener('click', function () {
      if (geaendert) { stand.textContent = 'Bitte zuerst speichern.'; return; }
      los.disabled = true; stand.textContent = 'Wird übersetzt …';
      fetch(D.basis + '/editor/uebersetzen', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Praxisherz-CSRF': csrf },
        body: JSON.stringify({ id: vorlage.id, sprache: wahl.value }) })
        .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }, function () { return { ok: false, j: {} }; }); })
        .then(function (r) {
          if (!r.ok || !r.j.ok) { stand.textContent = r.j.error || 'Übersetzen nicht möglich.'; los.disabled = false; return; }
          location.href = D.basis + '/editor?vorlage=' + r.j.id;
        })
        .catch(function () { stand.textContent = 'Die Verbindung wurde unterbrochen.'; los.disabled = false; });
    });
    reihe.appendChild(wahl); reihe.appendChild(los); box.appendChild(reihe); box.appendChild(stand);
  })();
  var imp = $('ed-import');
  if (imp) imp.addEventListener('change', function () {
    var f = imp.files[0], st = $('ed-import-stand'); if (!f) return;
    if (f.size > 20000000) { st.textContent = 'Die Datei ist zu groß (höchstens 20 MB).'; return; }
    st.textContent = 'Wird importiert …';
    fetch(D.basis + '/editor/import', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/octet-stream', 'X-Praxisherz-CSRF': csrf }, body: f })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }, function () { return { ok: false, j: {} }; }); })
      .then(function (r) {
        imp.value = '';
        if (!r.ok || !r.j.ok) { st.textContent = r.j.error || 'Import nicht möglich.'; return; }
        st.textContent = r.j.titel.length + ' Vorlage(n) importiert: ' + r.j.titel.join(', ') + '. Die Seite wird neu geladen …';
        geaendert = false; setTimeout(function () { location.reload(); }, 1200);
      })
      .catch(function () { st.textContent = 'Die Verbindung wurde unterbrochen.'; });
  });
  var vs = $('ed-vsuche');
  if (vs) vs.addEventListener('input', function () {
    var q = vs.value.trim().toLowerCase();
    document.querySelectorAll('.ed-vgruppe').forEach(function (g) {
      var sichtbar = 0;
      g.querySelectorAll('.ed-vorlage').forEach(function (a) { var ja = !q || (a.getAttribute('data-name') || '').indexOf(q) >= 0; a.hidden = !ja; if (ja) sichtbar++; });
      g.hidden = !sichtbar;
    });
  });
  if (vorlage.fest) { art.disabled = true; $('ed-aktiv').disabled = true; art.title = 'Der IGeL-Vertrag der Kasse bleibt ein IGeL-Vertrag und immer aktiv.'; }
  function fassung() { $('ed-fassung').textContent = vorlage.version ? 'Fassung ' + vorlage.version + (vorlage.geaendert ? ' vom ' + vorlage.geaendert : '') : 'neu'; }
  fassung();
  [$('ed-titel'), art, $('ed-aktiv'), $('ed-kuerzel'), $('ed-gruppen'), $('ed-leistungen'), $('ed-ablauf'), $('ed-zweite')].forEach(function (e) { e.addEventListener('input', function () { aendern(); vorschau(); }); e.addEventListener('change', aendern); });
  $('ed-speichern').addEventListener('click', function () {
    var knopf = $('ed-speichern'); knopf.disabled = true; meldung('Wird gespeichert …');
    fetch(D.basis + '/editor/speichern', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Praxisherz-CSRF': csrf },
      body: JSON.stringify({ id: vorlage.id, titel: $('ed-titel').value, art: art.value, aktiv: $('ed-aktiv').checked, kuerzel: $('ed-kuerzel').value.trim(), gruppen: $('ed-gruppen').value,
        leistungen: $('ed-leistungen').value, kassenleistungen: kl, preis: $('ed-preis').value.trim(), gilt: giltMonate(), ablauf: $('ed-ablauf').checked, zweite: $('ed-zweite').value.trim(), symbol: wahlWert('ed-symbol'), farbe: parseInt(wahlWert('ed-farbe') || '0', 10), bloecke: bloecke }) })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (r) {
        knopf.disabled = false;
        if (!r.ok) { meldung(r.j.error || 'Speichern nicht möglich.', true); return; }
        var neu = !vorlage.id;
        vorlage.id = r.j.id; vorlage.version = r.j.version; vorlage.geaendert = new Date().toLocaleDateString('de-DE');
        geaendert = false; knopf.classList.remove('ed-ungespeichert'); fassung(); meldung('Gespeichert.');
        if (neu) location.href = D.basis + '/editor?vorlage=' + r.j.id;
      })
      .catch(function () { knopf.disabled = false; meldung('Keine Verbindung. Bitte erneut speichern.', true); });
  });
  window.addEventListener('beforeunload', function (e) { if (geaendert) { e.preventDefault(); e.returnValue = ''; } });

  // ---- Palette: anklicken (nach der gewählten Zeile) oder ziehen; Zeilen ordnen (Bauteil der Basis) ----
  window.Praxisherz.ziehen(document.querySelector('.ed-grid'), {
    zeile: '.ed-zeile, .ed-baustein', griff: '.zieh-griff', listen: '#ed-dokument', flaeche: '.ed-dokument',
    name: function (z) { return z.classList.contains('ed-baustein') ? z.textContent.trim() : z.querySelector('.ed-typ').textContent; },
    fertig: function (e) {
      var alle = Array.prototype.slice.call(document.querySelectorAll('#ed-dokument .ed-zeile')), an = e.vor ? alle.indexOf(e.vor) : bloecke.length;
      if (e.zeile.classList.contains('ed-baustein')) { einfuegen(e.zeile.getAttribute('data-typ'), an); return true; }
      var von = alle.indexOf(e.zeile);
      return verschieben(von, von < an ? an - 1 : an);
    }
  });
  Array.prototype.forEach.call(document.querySelectorAll('.ed-baustein'), function (bt) {
    bt.addEventListener('click', function () { einfuegen(bt.getAttribute('data-typ'), gewaehlt >= 0 ? gewaehlt + 1 : bloecke.length); });
  });
  gewaehlt = bloecke.length ? 0 : -1;
  alles();
})();
