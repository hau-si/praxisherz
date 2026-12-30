/*
 * Praxisherz-Briefkasten: „Stimmen Ihre Daten?“ am Tablet der Praxis. Alles steht auf einer Seite: Handynummer und E-Mail (je „Ändern“),
 * solange unbekannt die Versicherung, bei Privatpatienten der Weg der Rechnungen, darunter nur die noch offenen Fragen mit Ja/Nein (nie vorgewählt) und, solange offen, die Abrechnung
 * über die Verrechnungsstelle mit dem ganzen Einwilligungstext der Praxis. Eine Unterschrift gilt für alles mit „Ja“; wofür, steht darüber.
 * Die Angaben kommen im verschlüsselten Auftrag des Tablets und lassen sich nur mit dem Geburtsdatum lesen (PBKDF2-SHA-256 → AES-256-GCM);
 * der Briefkasten kennt sie nie. Trägt der Auftrag „stift“, geht zur Unterschrift auch ihr Verlauf mit, und ein Satz am Feld sagt es (wie in formular.js). Die Antwort geht verschlüsselt wie ein ausgefüllter Fragebogen an die Praxis. Texte nur als Text.
 */
(function () {
  'use strict';
  var kodierer = new TextEncoder();
  var krypto = (typeof globalThis !== 'undefined' && globalThis.crypto) || (typeof window !== 'undefined' && window.crypto);
  var RUHE = 180000;         // so lange ohne Eingabe, dann zurück zum Ruhebild
  var ABSTAND = 5000;        // so oft fragt die Seite leise, ob die Praxis sie zurückgezogen hat
  var MINDEST = 2600;        // der Briefkasten nimmt die Antwort erst nach zwei Sekunden an

  function vonB64(text) {
    var s = atob(String(text));
    var u = new Uint8Array(s.length);
    for (var i = 0; i < s.length; i++) u[i] = s.charCodeAt(i);
    return u;
  }

  /** Angaben des Auftrags mit dem Geburtsdatum (JJJJ-MM-TT) entschlüsseln; Zusatzdaten = Kennung des Tablets und des Auftrags. */
  async function lesen(geb, tabletId, id, d) {
    var k = await krypto.subtle.importKey('raw', kodierer.encode(geb), 'PBKDF2', false, ['deriveBits']);
    var roh = await krypto.subtle.deriveBits({name: 'PBKDF2', hash: 'SHA-256', salt: vonB64(d.salz), iterations: d.runden}, k, 256);
    var aes = await krypto.subtle.importKey('raw', roh, 'AES-GCM', false, ['decrypt']);
    var klar = await krypto.subtle.decrypt({name: 'AES-GCM', iv: vonB64(d.iv), additionalData: kodierer.encode('praxisherz-tablet-daten-v1|' + tabletId + '|' + id)}, aes, vonB64(d.ct));
    return JSON.parse(new TextDecoder().decode(klar));
  }

  /** Handynummer im Format +49… oder '' (gleiche Regel wie auf dem Praxisserver: deutsche Nummern nur mit Mobilvorwahl). */
  function handy(nr) {
    var n = String(nr).replace(/[\s()\/.-]/g, '');
    if (n.indexOf('00') === 0) n = '+' + n.slice(2);
    else if (n.charAt(0) === '0') n = '+49' + n.slice(1);
    if (!/^\+[1-9][0-9]{7,14}$/.test(n)) return '';
    return n.indexOf('+49') === 0 && !/^\+491[567][0-9]{7,10}$/.test(n) ? '' : n;
  }
  function email(t) { t = String(t).trim(); return t.length <= 254 && /^[^\s@]+@[^\s@]+\.[^\s@.]{2,}$/.test(t) ? t : ''; }

  var NAMEN = {email: 'E-Mail', sms: 'SMS', erinnerung: 'Erinnerungen'};
  /** Gelten Rechnungsweg und Verrechnungsstelle? Ja, wenn der Patient bekannt privat ist oder es gerade gewählt hat. */
  function privat(a, z) { return !a.versicherung || z.versicherung === 'privat'; }
  /** Wozu der Patient „Ja“ gesagt hat, in Worten: dafür gilt die Unterschrift. */
  function zugestimmt(a, z) {
    var o = Object.keys(a.fragen).filter(function (f) { return z.fragen[f] === 'ja'; }).map(function (f) { return NAMEN[f] || a.fragen[f]; });
    if (a.abrechnung && privat(a, z) && z.abrechnung === 'ja') o.push(a.abrechnung.name);
    return o;
  }
  /** Was fehlt oder nicht stimmt, bevor die Antwort hinausgeht: {feld, text} oder null. z = {handy, email, fragen, rechnung, abrechnung, unterschrift}. */
  function pruefen(a, z) {
    if (z.handy && !handy(z.handy)) return {feld: 'handy', text: a.texte.handy};
    if (z.email && !email(z.email)) return {feld: 'email', text: a.texte.email};
    if (a.rechnung && privat(a, z) && z.rechnung === 'mail' && !z.email && !a.email) return {feld: 'rechnung', text: a.texte.rechnung_adresse};
    if (zugestimmt(a, z).length && !z.unterschrift) return {feld: 'unterschrift', text: 'Bitte unterschreiben Sie noch Ihr „Ja“.'};
    return null;
  }
  /** Kurzer Hinweis unter „Rechnungen“ (erzwingt nichts). */
  function rechnungHinweis(a, z) {
    if (!a.rechnung || !privat(a, z) || z.rechnung !== 'mail') return '';
    if (!z.email && !a.email) return a.texte.rechnung_adresse;
    return (z.fragen.email || a.email_stand) === 'nein' ? a.texte.rechnung_nein : '';
  }

  /**
   * „Ja, mit allem einverstanden“: welche Antworten ein Tipp setzt – nur, was noch offen ist, nie über ein „Nein“. Rechnungen per E-Mail nur bei
   * Privatpatienten mit Adresse. Die Verrechnungsstelle gehört nie dazu: Ihr Text wird eigens gelesen und beantwortet.
   */
  function einverstanden(a, z) {
    var o = {};
    Object.keys(a.fragen).forEach(function (f) { if (!z.fragen[f]) o[f] = 'ja'; });
    var mail = z.fragen.email || a.email_stand;
    if (a.rechnung && privat(a, z) && !z.rechnung && (z.email || a.email) && (o.email || mail === 'ja')) o.rechnung = 'mail';
    return o;
  }

  function el(tag, klasse, text) {
    var e = document.createElement(tag);
    if (klasse) e.className = klasse;
    if (text !== undefined) e.textContent = text;
    return e;
  }
  function knopf(text, klasse, aktion) {
    var k = el('button', klasse, text);
    k.type = 'button';
    k.addEventListener('click', aktion);
    return k;
  }

  function start() {
    var main = document.getElementById('dt');
    var F = window.PraxisherzFormular;
    if (!main || !F) return;
    var basis = main.getAttribute('data-basis') || '';
    var id = main.getAttribute('data-id') || '';
    var tablet = F.tabletLesen();
    var z = {handy: '', email: '', fragen: {}, rechnung: '', abrechnung: '', versicherung: '', unterschrift: ''};
    var ruhe = null, fertig = false, sendet = false;
    function zurueck() { F.tabletZurueck(tablet); }
    function wecken(dauer) { clearTimeout(ruhe); if (tablet) ruhe = setTimeout(zurueck, typeof dauer === 'number' ? dauer : RUHE); }
    function leeren() { while (main.firstChild) main.removeChild(main.firstChild); }
    function bild(titel, text, klasse) {
      leeren();
      var s = el('section', 'dt-ende ' + klasse);
      s.appendChild(el('h1', '', titel));
      s.appendChild(el('p', '', text));
      if (tablet) s.appendChild(knopf('Zurück', 'dt-knopf', zurueck));
      main.appendChild(s);
    }
    /** Die Praxis hat die Seite geschlossen: die Angaben sofort vom Bildschirm, gleich danach das Ruhebild (dort wartet vielleicht schon der nächste Patient). */
    function geschlossen() {
      if (fertig) return;
      fertig = true;
      bild('Seite geschlossen', 'Bitte wenden Sie sich an die Anmeldung.', 'dt-fehler');
      wecken(4000);
    }
    function nachfragen() {
      if (fertig) return;
      fetch(basis + '/t/' + tablet.tabletId + '/abholen', {method: 'POST', credentials: 'omit', cache: 'no-store', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({token: tablet.token, laeuft: id, geraet: tablet.geraet})})
        .then(function (r) { return r.ok ? r.json() : {}; }).then(function (j) { if (j.gilt === false && !sendet) geschlossen(); })
        .catch(function () { /* gerade keine Verbindung */ }).then(function () { setTimeout(nachfragen, ABSTAND); });
    }
    function abbruch(text) { bild('Das hat nicht geklappt', text, 'dt-fehler'); wecken(20000); }

    if (!tablet || !tablet.daten || !tablet.geb) { bild('Seite geschlossen', 'Bitte geben Sie das Tablet an der Anmeldung zurück.', 'dt-fehler'); return; }
    ['pointerdown', 'keydown', 'input'].forEach(function (n) { document.addEventListener(n, function () { if (!fertig) wecken(); }, true); });
    wecken();
    if (tablet.token) setTimeout(nachfragen, ABSTAND);

    // Zuerst die Angaben (nur auf dem Gerät), gleichzeitig Schlüssel und Rechenaufgabe vom Briefkasten: So ist beim Tippen schon alles bereit.
    var geoeffnet = 0;
    function fehler(r, text) { var e = new Error(text); e.weg = r.status === 404; return e; }      // 404 = zurückgezogen oder abgelaufen
    async function laden() {
      var r = await fetch(basis + '/f/' + id + '/oeffnen', {method: 'POST', credentials: 'omit', cache: 'no-store', headers: {'Content-Type': 'application/json'}, body: '{}'});
      var j = await r.json().catch(function () { return {}; });
      if (!r.ok) throw fehler(r, j.fehler || 'Gerade keine Verbindung zur Praxis.');
      if (await F.abdruck(j.schluessel) !== (location.hash || '').slice(1)) throw new Error('Die Sicherheitsprüfung ist fehlgeschlagen. Bitte wenden Sie sich an die Anmeldung.');
      geoeffnet = Date.now();
      return {schluessel: j.schluessel, ticket: j.ticket, zahl: await F.rechnen(j.ticket, j.bits)};
    }
    var bereit = laden();
    bereit.catch(function () { /* wird beim Absenden gemeldet bzw. erneut versucht */ });

    lesen(tablet.geb, tablet.tabletId, id, tablet.daten).then(zeichnen).catch(function () { abbruch('Ihre Angaben lassen sich gerade nicht anzeigen. Bitte wenden Sie sich an die Anmeldung.'); });

    function zeichnen(a) {
      leeren();
      var s = el('form', 'dt-blatt');
      s.setAttribute('autocomplete', 'off');
      s.noValidate = true;
      var kopf = el('header', 'dt-kopf');
      var titel = el('div');
      titel.appendChild(el('h1', '', a.titel));
      titel.appendChild(el('p', 'dt-gruss', a.gruss));
      kopf.appendChild(titel);
      kopf.appendChild(F.schriftWahl(true));
      s.appendChild(kopf);
      var melder = {};
      function melden(feld, text) {
        Object.keys(melder).forEach(function (f) { if (f !== 'hinweis') { melder[f].textContent = f === feld ? text : ''; melder[f].hidden = f !== feld || !text; } });
        if (feld && melder[feld] && melder[feld].scrollIntoView) melder[feld].scrollIntoView({block: 'center'});
      }
      function meldFeld(feld) { var m = el('p', 'dt-meldung'); m.setAttribute('role', 'alert'); m.hidden = true; melder[feld] = m; return m; }

      // ---- Handynummer und E-Mail: Wert groß, „Ändern“ macht daraus ein Eingabefeld ----
      var offen = {}, setzer = {};
      var angaben = el('div', 'dt-angaben');
      [['handy', 'Handy', a.handy, 'tel', 30], ['email', 'E-Mail', a.email, 'email', 254]].forEach(function (f) {
        var zeile = el('div', 'dt-zeile dt-angabe');
        var links = el('div', 'dt-wert');
        var name = el('label', 'dt-name', f[1]);
        name.htmlFor = 'dt-' + f[0];
        var wert = el('b', f[2] ? '' : 'dt-leer', f[2] || 'fehlt');
        var e = el('input');
        e.id = 'dt-' + f[0]; e.type = f[3]; e.inputMode = f[3]; e.maxLength = f[4]; e.hidden = true;
        e.setAttribute('autocomplete', 'off'); e.setAttribute('autocapitalize', 'off'); e.setAttribute('autocorrect', 'off'); e.spellcheck = false;
        links.appendChild(name); links.appendChild(wert); links.appendChild(e); links.appendChild(meldFeld(f[0]));
        var k = knopf(f[2] ? 'Ändern' : 'Eingeben', 'dt-klein' + (f[2] ? '' : ' dt-fehlt'), function () { if (e.hidden) auf(); else zu(); });
        function auf() {
          e.value = z[f[0]] || f[2] || '';
          e.hidden = false; wert.hidden = true;
          k.textContent = 'OK'; k.setAttribute('aria-label', f[1] + ' übernehmen');
          e.focus();
        }
        /** Eingabe übernehmen; false = sie stimmt so nicht (Feld bleibt offen). Leer = wie vorher. */
        function zu() {
          if (e.hidden) return true;
          var t = e.value.trim();
          if (t && !(f[0] === 'handy' ? handy(t) : email(t))) { melden(f[0], a.texte[f[0]]); e.focus(); return false; }
          z[f[0]] = t === f[2] ? '' : t;
          var da = z[f[0]] || f[2];
          wert.textContent = da || 'fehlt'; wert.className = da ? '' : 'dt-leer';
          e.hidden = true; wert.hidden = false;
          k.textContent = da ? 'Ändern' : 'Eingeben'; k.className = 'dt-klein' + (da ? '' : ' dt-fehlt'); k.setAttribute('aria-label', f[1] + (da ? ' ändern' : ' eingeben'));
          melden('', ''); hinweise();
          return true;
        }
        offen[f[0]] = zu;
        k.setAttribute('aria-label', f[1] + (f[2] ? ' ändern' : ' eingeben'));
        e.addEventListener('keydown', function (x) { if (x.key === 'Enter') { x.preventDefault(); zu(); } });
        zeile.appendChild(links); zeile.appendChild(k);
        angaben.appendChild(zeile);
      });
      s.appendChild(angaben);

      /** Reihe mit Knöpfen, von denen einer gilt; noch einmal tippen nimmt die Wahl zurück (eine Frage darf offen bleiben). */
      function wahlZeile(feld, text, wahl, gewaehlt, setzen, klasse, wohin) {
        var zeile = el('div', 'dt-zeile ' + klasse);
        var links = el('div', 'dt-wert');
        var name = el('p', 'dt-frage', text);
        name.id = 'dt-f-' + feld;
        links.appendChild(name); links.appendChild(meldFeld(feld));
        var g = el('div', 'dt-wahl');
        g.setAttribute('role', 'group'); g.setAttribute('aria-labelledby', name.id);
        function waehlen(wert) {
          Array.prototype.forEach.call(g.children, function (x, n) { x.setAttribute('aria-pressed', wahl[n][0] === wert ? 'true' : 'false'); });
          setzen(wert);
          melden('', ''); hinweise();
        }
        setzer[feld] = waehlen;
        wahl.forEach(function (w) {
          var k = knopf(w[1], 'dt-option', function () { waehlen(k.getAttribute('aria-pressed') !== 'true' ? w[0] : ''); });
          k.setAttribute('aria-pressed', w[0] === gewaehlt ? 'true' : 'false');
          g.appendChild(k);
        });
        zeile.appendChild(links); zeile.appendChild(g);
        (wohin || s).appendChild(zeile);
        return links;
      }
      var nurPrivat = [];        // Zeilen, die erst nach der Antwort „Privat“ erscheinen
      if (a.versicherung) {
        wahlZeile('versicherung', a.versicherung.frage, Object.keys(a.versicherung.wahl).map(function (w) { return [w, a.versicherung.wahl[w]]; }), '', function (w) {
          z.versicherung = w;
          nurPrivat.forEach(function (e) { e.hidden = !privat(a, z); });
          window.dispatchEvent(new Event('dt-zeigen'));
          if (nurPvs && feld) { [feld.feld, wofuer, hinweisStift].forEach(function (e) { if (e) e.hidden = !privat(a, z); }); feld.richten(); }
        }, 'dt-rechnung');
      }
      if (a.rechnung) {
        z.rechnung = a.rechnung.wert || '';
        var r = wahlZeile('rechnung', 'Rechnungen', Object.keys(a.rechnung.wahl).map(function (w) { return [w, a.rechnung.wahl[w]]; }), z.rechnung, function (w) { z.rechnung = w; }, 'dt-rechnung');
        melder.hinweis = el('p', 'dt-hinweis'); melder.hinweis.setAttribute('role', 'status'); melder.hinweis.hidden = true;
        r.appendChild(melder.hinweis);
        nurPrivat.push(r.parentNode);
      }
      function hinweise() { gilt(); schnellZeigen(); if (!melder.hinweis) return; var t = rechnungHinweis(a, z); melder.hinweis.textContent = t; melder.hinweis.hidden = !t; }
      Object.keys(a.fragen).forEach(function (f) {
        wahlZeile(f, a.fragen[f], [['ja', 'Ja'], ['nein', 'Nein']], '', function (w) { if (w) z.fragen[f] = w; else delete z.fragen[f]; }, 'dt-einw');
      });
      var reihe = el('div', 'dt-reihe');
      if (a.hinweis) reihe.appendChild(el('p', 'dt-klausel', a.hinweis));
      s.appendChild(reihe);
      var schnell = Object.keys(a.fragen).length > 1 ? knopf('Ja, mit allem einverstanden', 'dt-alles', function () {
        var o = einverstanden(a, z);
        Object.keys(o).forEach(function (f) { setzer[f](o[f]); });
        if (feld) feld.feld.scrollIntoView({block: 'nearest'});
      }) : null;
      if (schnell) reihe.appendChild(schnell);
      /** Alles beantwortet: Der Knopf bleibt als Bestätigung stehen, wenn überall „Ja“ steht, sonst verschwindet er. */
      function schnellZeigen() {
        if (!schnell) return;
        var werte = Object.keys(a.fragen).map(function (f) { return z.fragen[f] || ''; }), offenes = werte.indexOf('') >= 0;
        var alle = werte.every(function (w) { return w === 'ja'; });
        schnell.setAttribute('aria-pressed', alle ? 'true' : 'false');
        schnell.style.visibility = offenes || alle ? '' : 'hidden';
      }
      if (a.abrechnung) {
        var pvs = el('section', 'dt-pvs'), text = el('div', 'dt-text');
        pvs.appendChild(el('h2', '', a.abrechnung.name));
        // Der ganze Text der Verrechnungsstelle, wörtlich; der Kasten rollt für sich
        text.tabIndex = 0; text.setAttribute('role', 'region'); text.setAttribute('aria-label', 'Einwilligungstext');
        text.appendChild(el('h3', '', a.abrechnung.titel));
        a.abrechnung.text.split(/\n{2,}/).forEach(function (t) { if (t.trim()) text.appendChild(el('p', '', t.trim())); });
        // Tablets zeigen keinen Rollbalken: solange unten noch Text kommt, sagt es ein Hinweis; Lesen zählt als Lebenszeichen
        var mehr = el('p', 'dt-mehr', 'Der Text geht unten weiter – bitte wischen');
        var rest = function () { mehr.classList.toggle('zu', text.scrollHeight - text.clientHeight - text.scrollTop < 8); };
        text.addEventListener('scroll', function () { rest(); if (!fertig) wecken(); });
        window.addEventListener('resize', rest);
        setTimeout(rest, 0);
        pvs.appendChild(text); pvs.appendChild(mehr);
        wahlZeile('abrechnung', a.abrechnung.frage, [['ja', 'Ja'], ['nein', 'Nein']], '', function (w) {
          z.abrechnung = w;
          if (w === 'ja' && feld.lesen()) { feld.leeren(); nochmal = true; }      // unterschrieben wird, was dann auch darüber steht
        }, 'dt-einw', pvs);
        s.appendChild(pvs);
        nurPrivat.push(pvs);
        window.addEventListener('dt-zeigen', rest);
      }
      var nochmal = false, wofuer = a.unterschrift ? el('p', 'dt-gilt') : null;
      function gilt() {
        if (!wofuer) return;
        var ja = zugestimmt(a, z);
        wofuer.textContent = ja.length ? 'Ihre Unterschrift gilt für: ' + ja.join(', ') + (nochmal ? '. Bitte noch einmal unterschreiben.' : '') : 'Unterschrift nur nötig, wenn Sie „Ja“ wählen.';
      }
      // Vor dem Feld, damit man es vor dem Unterschreiben liest: wofür die Unterschrift gilt und, wenn eingeschaltet, dass ihr Verlauf mitgeht
      var hinweisStift = wofuer && a.stift === true ? el('p', 'dt-stift', 'Auch Verlauf, Tempo und (mit Stift) Druck werden verschlüsselt gespeichert.') : null;
      if (wofuer) { wofuer.setAttribute('role', 'status'); s.appendChild(wofuer); }
      var feld = a.unterschrift ? unterschriftFeld(function () { nochmal = false; gilt(); melden('', ''); }, a.stift === true) : null;
      if (feld) {
        var platz = hinweisStift ? el('div', 'dt-verlauf') : s;      // quer steht der Hinweis neben dem Feld, sonst darüber
        if (hinweisStift) { platz.appendChild(hinweisStift); s.appendChild(platz); }
        platz.appendChild(feld.feld); s.appendChild(meldFeld('unterschrift'));
      }

      var fuss = el('div', 'dt-fuss');
      var status = el('p', 'dt-status'); status.setAttribute('role', 'status');
      var los = el('button', 'dt-knopf', a.knopf);
      fuss.appendChild(status); fuss.appendChild(los);
      s.appendChild(fuss);
      s.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        if (sendet || !offen.handy() || !offen.email()) return;
        // Bild und Verlauf vom selben Augenblick: Beim Senden könnte noch jemand ins Feld tippen
        z.unterschrift = feld ? feld.lesen() : '';
        var verlauf = z.unterschrift ? JSON.parse(JSON.stringify(feld.verlauf())) : null;
        var f = pruefen(a, z);
        if (f) { melden(f.feld, f.text); return; }
        if (!privat(a, z)) { z.rechnung = ''; z.abrechnung = ''; }
        sendet = true; los.disabled = true;
        status.textContent = 'Wird gesendet …';
        try { await senden(verlauf); danke(); }
        catch (e) { if (e.weg) { geschlossen(); return; } status.textContent = e.message || 'Gerade keine Verbindung. Bitte noch einmal tippen.'; sendet = false; los.disabled = false; }
      });
      // Unterschrieben wird hier nur für die Verrechnungsstelle: Das Feld erscheint mit ihr
      var nurPvs = !!a.versicherung && !Object.keys(a.fragen).length;
      if (a.versicherung) { nurPrivat.forEach(function (e) { e.hidden = true; }); if (nurPvs && feld) [feld.feld, wofuer, hinweisStift].forEach(function (e) { if (e) e.hidden = true; }); }
      main.appendChild(s);
      hinweise();
      if (feld) feld.richten();
    }

    async function senden(verlauf) {
      var d;
      try { d = await bereit; } catch (e) { bereit = laden(); d = await bereit; }      // Verbindung war weg: einmal neu öffnen
      var rest = MINDEST - (Date.now() - geoeffnet);
      if (rest > 0) await new Promise(function (ok) { setTimeout(ok, rest); });
      var inhalt = {v: 1, id: id, geburtsdatum: tablet.geb, daten: z, gesendet: new Date().toISOString()};
      if (verlauf) F.stiftDazu(inhalt, {unterschrift: verlauf}, z);
      var paket = await F.verschluesseln(inhalt, d.schluessel, id);
      var r = await fetch(basis + '/f/' + id + '/senden', {method: 'POST', credentials: 'omit', cache: 'no-store', headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({ticket: d.ticket, zahl: d.zahl, webseite: '', paket: paket})});
      var j = await r.json().catch(function () { return {}; });
      if (r.status === 410) return;          // schon angekommen (Antwort ging unterwegs verloren)
      if (!r.ok || !j.ok) throw fehler(r, j.fehler || 'Das Absenden hat nicht geklappt. Bitte noch einmal tippen.');
    }
    function danke() {
      fertig = true;
      bild('Vielen Dank!', 'Bitte geben Sie das Tablet zurück.', 'dt-danke');
      wecken(6000);
    }

    /** Unterschrift mit Finger oder Stift; lesen() = PNG auf weißem Grund oder '' ohne Strich; verlauf() = Strichverlauf oder null (nur mit „stift“). */
    function unterschriftFeld(begonnen, stift) {
      var feld = el('div', 'dt-unterschrift');
      var c = el('canvas');
      c.setAttribute('role', 'img'); c.setAttribute('aria-label', 'Feld für Ihre Unterschrift');
      var platz = el('span', 'dt-platz', 'Hier unterschreiben');
      var ctx = null, strich = false, zeichnen = false, vorher = null, verlauf = null, mass = 1, dprVorher = 1;
      function merken(e, neu) { if (stift) verlauf = F.stiftPunkt(verlauf, c, e, neu, mass); }
      function leerMachen() { strich = false; zeichnen = false; verlauf = null; mass = 1; ctx.clearRect(0, 0, c.width, c.height); platz.hidden = false; neu.hidden = true; }
      var neu = knopf('Neu', 'dt-neu', leerMachen);
      neu.setAttribute('aria-label', 'Unterschrift löschen und neu schreiben');
      neu.hidden = true;
      feld.appendChild(c); feld.appendChild(platz); feld.appendChild(neu);
      function punkt(e) { var r = c.getBoundingClientRect(); return {x: e.clientX - r.left, y: e.clientY - r.top}; }
      function richten() {
        var r = c.getBoundingClientRect(), dpr = window.devicePixelRatio || 1;
        if (!r.width || (ctx && c.width === Math.round(r.width * dpr) && c.height === Math.round(r.height * dpr))) return;
        // Tablet gedreht oder Schrift geändert: das Geschriebene bleibt (auf die neue Größe gezogen)
        var alt = null;
        if (strich) { alt = el('canvas'); alt.width = c.width; alt.height = c.height; alt.getContext('2d').drawImage(c, 0, 0); }
        c.width = Math.round(r.width * dpr); c.height = Math.round(r.height * dpr);
        ctx = c.getContext('2d');
        if (alt) { var m = Math.min(c.width / alt.width, c.height / alt.height); ctx.drawImage(alt, 0, 0, alt.width * m, alt.height * m); mass *= m * dprVorher / dpr; }
        else if (!zeichnen) verlauf = null;      // nur getippt, nichts geschrieben: im neuen Maßstab von vorn
        dprVorher = dpr;
        ctx.scale(dpr, dpr);
        ctx.lineWidth = 2.4; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#10241f';
      }
      window.addEventListener('resize', richten);
      if (window.ResizeObserver) new ResizeObserver(richten).observe(c);
      c.addEventListener('pointerdown', function (e) { if (!ctx) return; zeichnen = true; vorher = punkt(e); merken(e, true); c.setPointerCapture(e.pointerId); e.preventDefault(); });
      c.addEventListener('pointermove', function (e) {
        if (!zeichnen || !ctx) return;
        var p = punkt(e);
        ctx.beginPath(); ctx.moveTo(vorher.x, vorher.y); ctx.lineTo(p.x, p.y); ctx.stroke();
        if (stift) F.stiftFein(e).forEach(function (x) { merken(x, false); });
        vorher = p; e.preventDefault();
        if (!strich) { strich = true; platz.hidden = true; neu.hidden = false; begonnen(); }
      });
      ['pointerup', 'pointercancel'].forEach(function (n) { c.addEventListener(n, function () { zeichnen = false; }); });
      return {feld: feld, richten: richten, leeren: leerMachen, verlauf: function () { return verlauf; }, lesen: function () {
        if (!strich) return '';
        var aus = el('canvas'), faktor = Math.min(1, 600 / c.width);
        aus.width = Math.round(c.width * faktor); aus.height = Math.round(c.height * faktor);
        var x = aus.getContext('2d');
        x.fillStyle = '#fff'; x.fillRect(0, 0, aus.width, aus.height);
        x.drawImage(c, 0, 0, aus.width, aus.height);
        return aus.toDataURL('image/png');
      }};
    }
  }

  if (typeof module === 'object' && module.exports) module.exports = {lesen: lesen, handy: handy, email: email, pruefen: pruefen, zugestimmt: zugestimmt, rechnungHinweis: rechnungHinweis, einverstanden: einverstanden};
  if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
  }
})();
