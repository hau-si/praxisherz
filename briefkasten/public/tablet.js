/*
 * Praxisherz-Briefkasten: Tablet in der Praxis (z. B. im Wartezimmer). Die Praxis schickt einen Fragebogen direkt hierher, ohne QR-Code.
 * Koppeln: einmal den QR-Code aus Praxisherz (Fragebogen → Einstellungen → Tablets) scannen. Hinter „#e.“ stehen der Koppel-Code
 * (erreicht nie einen Server) und der Abdruck des Schlüssels der Bewertung. Das Tablet denkt sich damit einmalig ein eigenes Geheimnis aus und
 * schickt es, mit dem Code verschlüsselt, an die Praxis (POST …/koppeln); danach ist der Code wertlos. Codes früherer Art (ohne „e.“) sind selbst
 * das Geheimnis und gelten weiter, solange die Praxis nicht neu koppelt. Aus dem Geheimnis entstehen (HKDF-SHA-256)
 *   - der Zugang, mit dem das Tablet alle paar Sekunden nach einem Auftrag fragt (der Briefkasten kennt nur dessen Prüfwert), und
 *   - der Schlüssel, mit dem nur dieses Tablet den Auftrag lesen kann (AES-256-GCM; Initialen, Titel, Prüfwert des Geburtsdatums).
 * Der Patient tippt sein Geburtsdatum ein; erst wenn es stimmt (PBKDF2-Prüfwert), öffnet sich der Fragebogen. Texte nur als Text.
 */
(function () {
  'use strict';
  var kodierer = new TextEncoder();
  var krypto = (typeof globalThis !== 'undefined' && globalThis.crypto) || (typeof window !== 'undefined' && window.crypto);
  var ABSTAND = 5000;
  var VERSUCHE = 5;

  function b64(bytes) {
    var s = '';
    var u = new Uint8Array(bytes);
    for (var i = 0; i < u.length; i++) s += String.fromCharCode(u[i]);
    return btoa(s);
  }
  function vonB64(text) {
    var s = atob(String(text).replace(/-/g, '+').replace(/_/g, '/'));
    var u = new Uint8Array(s.length);
    for (var i = 0; i < s.length; i++) u[i] = s.charCodeAt(i);
    return u;
  }
  function url64(bytes) { return b64(bytes).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }

  async function ableiten(geheim, info) {
    var hk = await krypto.subtle.importKey('raw', geheim, 'HKDF', false, ['deriveBits']);
    return new Uint8Array(await krypto.subtle.deriveBits({name: 'HKDF', hash: 'SHA-256', salt: new Uint8Array(0), info: kodierer.encode(info)}, hk, 256));
  }
  /** Zugang (43 Zeichen) für die Abfragen am Briefkasten. */
  async function zugang(geheim64) { return url64(await ableiten(vonB64(geheim64), 'praxisherz-tablet-zugang')); }

  async function hexHash(text) {
    return Array.prototype.map.call(new Uint8Array(await krypto.subtle.digest('SHA-256', kodierer.encode(text))), function (x) { return (x < 16 ? '0' : '') + x.toString(16); }).join('');
  }

  /** Anfrage zum Einlösen eines Koppel-Codes: eigenes Geheimnis des Tablets, nur mit dem Code lesbar (AES-256-GCM), und der Prüfwert des neuen Zugangs. */
  async function kopplung(code64, tabletId, geheim64) {
    var aes = await krypto.subtle.importKey('raw', await ableiten(vonB64(code64), 'praxisherz-tablet-koppeln'), 'AES-GCM', false, ['encrypt']);
    var iv = krypto.getRandomValues(new Uint8Array(12));
    var ct = await krypto.subtle.encrypt({name: 'AES-GCM', iv: iv, additionalData: kodierer.encode('praxisherz-tablet-koppeln-v1|' + tabletId)}, aes, vonB64(geheim64));
    return {token: await zugang(code64), neu: await hexHash(await zugang(geheim64)), paket: {iv: b64(iv), ct: b64(ct)}};
  }

  /** Auftrag der Praxis entschlüsseln; Zusatzdaten = Kennung des Tablets und der Einladung. */
  async function auftragLesen(geheim64, tabletId, einladung, paket) {
    var roh = await ableiten(vonB64(geheim64), 'praxisherz-tablet-auftrag');
    var aes = await krypto.subtle.importKey('raw', roh, 'AES-GCM', false, ['decrypt']);
    var klar = await krypto.subtle.decrypt({name: 'AES-GCM', iv: vonB64(paket.iv), additionalData: kodierer.encode('praxisherz-tablet-v1|' + tabletId + '|' + einladung)}, aes, vonB64(paket.ct));
    return JSON.parse(new TextDecoder().decode(klar));
  }

  /** Aktuellen Abdruck des Bewertungsschlüssels lesen (von der Praxis nur für dieses Tablet verschlüsselt); '' = unbrauchbar. */
  async function bewertungLesen(geheim64, tabletId, paket) {
    var roh = await ableiten(vonB64(geheim64), 'praxisherz-tablet-bewertung');
    var aes = await krypto.subtle.importKey('raw', roh, 'AES-GCM', false, ['decrypt']);
    var klar = await krypto.subtle.decrypt({name: 'AES-GCM', iv: vonB64(paket.iv), additionalData: kodierer.encode('praxisherz-tablet-bewertung-v1|' + tabletId)}, aes, vonB64(paket.ct));
    var a = new TextDecoder().decode(klar);
    return /^[A-Za-z0-9_-]{22}$/.test(a) ? a : '';
  }

  /** Stimmt das eingetippte Geburtsdatum (JJJJ-MM-TT)? Vergleich mit dem Prüfwert aus dem Auftrag. */
  async function gebStimmt(geb, auftrag) {
    var k = await krypto.subtle.importKey('raw', kodierer.encode(geb), 'PBKDF2', false, ['deriveBits']);
    var bits = new Uint8Array(await krypto.subtle.deriveBits({name: 'PBKDF2', hash: 'SHA-256', salt: vonB64(auftrag.salz), iterations: auftrag.runden}, k, 256));
    var soll = vonB64(auftrag.pruef);
    if (soll.length !== bits.length) return false;
    var d = 0;
    for (var i = 0; i < bits.length; i++) d |= bits[i] ^ soll[i];
    return d === 0;
  }

  /** „1.4.1970“, „01 04 1970“ → „1970-04-01“; sonst ''. */
  function datum(tag, monat, jahr) {
    var t = parseInt(tag, 10), m = parseInt(monat, 10), j = parseInt(jahr, 10);
    if (!(t >= 1 && t <= 31 && m >= 1 && m <= 12 && j >= 1900 && j <= 2200)) return '';
    var d = new Date(Date.UTC(j, m - 1, t));
    if (d.getUTCDate() !== t || d.getUTCMonth() !== m - 1) return '';
    return j + '-' + (m < 10 ? '0' : '') + m + '-' + (t < 10 ? '0' : '') + t;
  }

  function el(tag, klasse, text) {
    var e = document.createElement(tag);
    if (klasse) e.className = klasse;
    if (text !== undefined) e.textContent = text;
    return e;
  }

  /** Zufallskennung dieses Geräts, nur für die Praxis: Sie merkt daran, wenn ein zweites Gerät denselben Zugang nutzt. */
  function geraet() {
    var g = '';
    try { g = window.localStorage.getItem('ph-geraet') || ''; } catch (e) { g = ''; }
    if (/^[A-Za-z0-9_-]{22}$/.test(g)) return g;
    var b = new Uint8Array(16);
    window.crypto.getRandomValues(b);
    g = btoa(String.fromCharCode.apply(null, b)).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    try { window.localStorage.setItem('ph-geraet', g); } catch (e) { /* privater Modus: bis zum Neuladen */ }
    return g;
  }

  function start() {
    var main = document.getElementById('tb');
    if (!main) return;
    var basis = main.getAttribute('data-basis') || '';
    var id = main.getAttribute('data-id') || '';
    var merk = 'ph-tablet:' + id;
    var teile = (location.hash || '').replace(/^#/, '');
    var einmal = /^e\.([A-Za-z0-9_-]{43})\.([A-Za-z0-9_-]{22})$/.exec(teile);
    var ersatz = '';
    function merkLesen(name) { try { return window.localStorage.getItem(name) || ''; } catch (e) { return ''; } }
    try {
      var selbst = merkLesen('ph-tablet-code:' + id) !== '' && merkLesen(merk) !== '';
      if (/^[A-Za-z0-9_-]{43}\.[A-Za-z0-9_-]{22}$/.test(teile) && !selbst) window.localStorage.setItem(merk, teile);
      else {
        // Dieses Gerät hat schon ein eigenes Geheimnis: Ein altes Lesezeichen mit einem Code früherer Art ersetzt es nur, wenn die Praxis das eigene nicht mehr annimmt.
        if (!einmal && selbst) ersatz = teile;
        teile = window.localStorage.getItem(merk) || '';
      }
    } catch (e) { if (einmal) teile = ''; /* privater Modus: dann nur mit einem Link früherer Art */ }
    var z = {geheim: teile.split('.')[0] || '', bewertung: teile.split('.')[1] || '', token: '', stand: null, auftrag: null, versuche: 0, sicht: '', fertig: '', meldung: '', bisMeldung: 0};

    var ich = geraet();
    /**
     * Sobald ein Patient das Tablet in die Hand bekommt, steht das Geheimnis nicht mehr in der Adresse; das Gerät hat es gespeichert. Bis dahin bleibt es stehen, weil
     * „Zum Home-Bildschirm“ die ganze Adresse braucht. Ohne Speicher (privater Modus) bleibt sie, wie sie ist.
     */
    function adresseLeeren() {
      try { if (location.hash && z.geheim && window.localStorage.getItem(merk) === z.geheim + '.' + z.bewertung) window.history.replaceState(null, '', location.pathname + location.search); } catch (e) { /* bleibt stehen */ }
    }

    function leeren() { while (main.firstChild) main.removeChild(main.firstChild); }
    function fehler(text) {
      leeren();
      var b = el('section', 'tb-bild');
      b.appendChild(el('p', 'tb-gross', 'Tablet nicht verbunden'));
      b.appendChild(el('p', 'tb-klein', text));
      main.appendChild(b);
      z.sicht = 'fehler';
    }
    function uhrzeit() {
      var d = new Date();
      return (d.getHours() < 10 ? '0' : '') + d.getHours() + ':' + (d.getMinutes() < 10 ? '0' : '') + d.getMinutes();
    }

    function ruhe() {
      if (z.meldung && Date.now() >= z.bisMeldung) z.meldung = '';
      var marke = JSON.stringify([z.stand && z.stand.praxis, z.stand && z.stand.name, z.stand && z.stand.bewertung, z.meldung, z.bewertung]);
      if (z.sicht === 'ruhe' && marke === z.marke) { var u = main.querySelector('.tb-uhr'); if (u) u.textContent = uhrzeit(); return; }
      z.marke = marke;
      leeren();
      var b = el('section', 'tb-bild');
      b.appendChild(el('p', 'tb-uhr', uhrzeit()));
      b.appendChild(el('p', 'tb-gross', (z.stand && z.stand.praxis) || 'Ihre Praxis'));
      b.appendChild(el('p', 'tb-klein', z.meldung || 'Hier erscheint Ihr Fragebogen, sobald die Praxis ihn startet.'));
      if (z.stand && z.stand.bewertung && z.bewertung) {
        var k = el('button', 'tb-bewerten', '★ Praxis bewerten (anonym)');
        k.type = 'button';
        k.addEventListener('click', function () {
          adresseLeeren();
          try { window.sessionStorage.setItem('ph-tablet', JSON.stringify({zurueck: location.href, tablet: {id: id, token: z.token}})); } catch (e) { /* ohne Rückkehr */ }
          location.href = basis + '/b#' + z.bewertung;
        });
        b.appendChild(k);
      }
      b.appendChild(el('span', 'tb-ecke', (z.stand && z.stand.name) || ''));
      var netz = el('span', 'tb-netz', 'Keine Verbindung');
      netz.hidden = true;
      b.appendChild(netz);
      main.appendChild(b);
      z.sicht = 'ruhe';
    }

    function bogen(a) {
      adresseLeeren();
      leeren();
      var b = el('section', 'tb-bild');
      var daten = a.art === 'daten';
      b.appendChild(el('p', 'tb-klein', daten ? 'Kurze Prüfung Ihrer Daten für' : 'Fragebogen für'));
      b.appendChild(el('p', 'tb-uhr', a.initialen || ''));
      b.appendChild(el('p', 'tb-frage', 'Bitte tippen Sie Ihr Geburtsdatum ein.'));
      var f = el('form', 'tb-datum');
      f.setAttribute('autocomplete', 'off');
      var felder = [['Tag', 2, 'TT'], ['Monat', 2, 'MM'], ['Jahr', 4, 'JJJJ']].map(function (x, i) {
        var l = el('label');
        var e = el('input');
        e.type = 'text';
        e.inputMode = 'numeric';
        e.maxLength = x[1];
        e.placeholder = x[2];
        e.setAttribute('aria-label', x[0]);
        e.setAttribute('autocomplete', 'off');
        e.addEventListener('input', function () {
          e.value = e.value.replace(/\D/g, '');
          if (e.value.length >= x[1] && felder[i + 1]) felder[i + 1].focus();
        });
        l.appendChild(e);
        l.appendChild(el('small', '', x[0]));
        f.appendChild(l);
        return e;
      });
      var meld = el('p', 'tb-meldung');
      meld.setAttribute('role', 'alert');
      var los = el('button', 'tb-knopf', 'Das bin ich – Start');
      b.appendChild(f);
      b.appendChild(meld);
      b.appendChild(los);
      los.type = 'button';
      var pruefen = async function () {
        var geb = datum(felder[0].value, felder[1].value, felder[2].value);
        if (!geb) { meld.textContent = 'Bitte Tag, Monat und Jahr eintippen, z. B. 01 04 1970.'; return; }
        los.disabled = true;
        var ok = false;
        try { ok = await gebStimmt(geb, a); } catch (e) { ok = false; }
        if (ok) {
          // Art „daten“: Die Angaben bleiben verschlüsselt (erst mit dem Geburtsdatum lesbar); daten.js entschlüsselt sie auf der nächsten Seite.
          try { window.sessionStorage.setItem('ph-tablet', JSON.stringify(daten ? {zurueck: location.href, geb: geb, tabletId: id, token: z.token, geraet: ich, daten: a.daten} : {zurueck: location.href, geb: geb, bewertung: z.bewertung, tablet: {id: id, token: z.token}})); } catch (e) { /* ohne Rückkehr */ }
          location.href = basis + (daten ? '/d/' : '/f/') + a.einladung + '#' + a.abdruck;
          return;
        }
        z.versuche++;
        los.disabled = false;
        if (z.versuche >= VERSUCHE) {
          z.fertig = a.einladung;               // Auftrag beim nächsten Abholen zurückgeben
          z.auftrag = null;
          z.meldung = 'Das Geburtsdatum stimmte nicht. Bitte wenden Sie sich an die Anmeldung.';
          z.bisMeldung = Date.now() + 30000;
          z.sicht = '';
          ruhe();
          return;
        }
        meld.textContent = 'Das Geburtsdatum stimmt nicht. ' + (daten ? 'Sind Sie gemeint?' : 'Ist der Fragebogen für Sie?') + ' Sonst wenden Sie sich bitte an die Anmeldung.';
        felder.forEach(function (e) { e.value = ''; });
        felder[0].focus();
      };
      los.addEventListener('click', pruefen);
      f.addEventListener('submit', function (e) { e.preventDefault(); pruefen(); });
      main.appendChild(b);
      z.sicht = 'bogen:' + a.einladung;
    }

    async function abholen() {
      var koerper = {token: z.token, geraet: ich};
      if (z.fertig) koerper.fertig = z.fertig;
      var r = await fetch(basis + '/t/' + id + '/abholen', {method: 'POST', credentials: 'omit', cache: 'no-store', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(koerper)});
      var j = await r.json().catch(function () { return {}; });
      if (r.status === 403 && /^[A-Za-z0-9_-]{43}\.[A-Za-z0-9_-]{22}$/.test(ersatz)) {
        z.geheim = ersatz.split('.')[0];
        z.bewertung = ersatz.split('.')[1];
        z.token = await zugang(z.geheim);
        try { window.localStorage.setItem(merk, ersatz); window.localStorage.removeItem('ph-tablet-code:' + id); } catch (e) { /* bis zum Neuladen */ }
        ersatz = '';
        return abholen();
      }
      if (r.status === 403 || r.status === 404) { fehler(j.fehler || 'Bitte den QR-Code in Praxisherz erneut scannen.'); return; }
      if (!r.ok) throw new Error('netz');
      if (z.fertig) { z.fertig = ''; j.auftrag = null; }
      z.stand = j;
      // Neuer Schlüssel der Bewertung (z. B. nach einer Umstellung der Verschlüsselung): Abdruck übernehmen, ohne neu zu koppeln.
      if (j.bw && j.bw.ct && j.bw.ct !== z.bwPaket) {
        var neu = '';
        try { neu = await bewertungLesen(z.geheim, id, j.bw); } catch (e) { neu = ''; }
        z.bwPaket = j.bw.ct;
        if (neu && neu !== z.bewertung) {
          z.bewertung = neu;
          z.marke = '';
          try { window.localStorage.setItem(merk, z.geheim + '.' + neu); } catch (e) { /* privater Modus */ }
        }
      }
      if (j.auftrag && j.auftrag.paket) {
        if (z.sicht !== 'bogen:' + j.auftrag.einladung) {
          var a = await auftragLesen(z.geheim, id, j.auftrag.einladung, j.auftrag.paket);
          a.einladung = j.auftrag.einladung;
          z.auftrag = a;
          z.versuche = 0;
          bogen(a);
        }
      } else {
        if (z.sicht.indexOf('bogen:') === 0 || z.sicht === 'fehler') z.sicht = '';
        z.auftrag = null;
        ruhe();
      }
    }

    function runde() {
      abholen().then(function () {
        var n = main.querySelector('.tb-netz');
        if (n) n.hidden = true;
      }).catch(function () {
        var n = main.querySelector('.tb-netz');
        if (n) n.hidden = false;
        if (z.sicht === '') ruhe();
      }).then(function () { setTimeout(runde, ABSTAND); });
    }

    if (!krypto || !krypto.subtle) { fehler('Dieser Browser kann nicht verschlüsseln. Bitte einen aktuellen Browser verwenden.'); return; }
    /** Ruhebild und Abfragen mit dem gespeicherten Geheimnis. */
    function los() {
      zugang(z.geheim).then(function (t) { z.token = t; ruhe(); runde(); }).catch(function () { fehler('Der QR-Code ist unvollständig. Bitte erneut scannen.'); });
    }

    /** iPad: Safari und das Symbol auf dem Home-Bildschirm merken sich nichts gemeinsam. Der Code wird deshalb erst beim Start vom Symbol eingelöst (die Adresse nimmt es mit). */
    function symbolBitte(weiter) {
      leeren();
      var b = el('section', 'tb-bild');
      b.appendChild(el('p', 'tb-gross', 'Noch ein Schritt'));
      b.appendChild(el('p', 'tb-frage', 'Tippen Sie auf „Teilen“ und dann auf „Zum Home-Bildschirm“. Starten Sie die Seite danach über das neue Symbol.'));
      b.appendChild(el('p', 'tb-klein', 'Erst dabei verbindet sich das Tablet. Ein altes Symbol dieser Seite können Sie löschen.'));
      var k = el('button', 'tb-bewerten', 'Ohne Symbol hier verbinden');
      k.type = 'button';
      k.addEventListener('click', function () { leeren(); weiter(); });
      b.appendChild(k);
      main.appendChild(b);
      z.sicht = 'symbol';
    }

    /** Koppel-Code einlösen. Das eigene Geheimnis steht vorher im Speicher: Geht die Antwort verloren oder wird neu geladen, wiederholt das Tablet dieselbe Anfrage. */
    async function koppeln(code, abdruck, gefragt) {
      var warte = 'ph-tablet-warte:' + id;
      var marke = await hexHash('code|' + code);
      if (z.geheim && merkLesen('ph-tablet-code:' + id) === marke) { los(); return; }       // längst eingelöst (das Symbol trägt den alten Code noch in der Adresse)
      var w = null;
      try { w = JSON.parse(merkLesen(warte)); } catch (e) { w = null; }
      if (!w || w.marke !== marke) {
        if (!gefragt && window.navigator.standalone === false) { symbolBitte(function () { koppeln(code, abdruck, true); }); return; }
        w = {marke: marke, geheim: url64(krypto.getRandomValues(new Uint8Array(32)))};
        try { window.localStorage.setItem(warte, JSON.stringify(w)); } catch (e) { /* siehe unten */ }
        if (merkLesen(warte) !== JSON.stringify(w)) {
          fehler('Dieser Browser darf nichts speichern (privater Modus). Bitte die Seite in einem gewöhnlichen Fenster öffnen; der Code gilt noch.');
          return;
        }
      }
      var r = null, j = {};
      try {
        r = await fetch(basis + '/t/' + id + '/koppeln', {method: 'POST', credentials: 'omit', cache: 'no-store', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(await kopplung(code, id, w.geheim))});
        j = await r.json().catch(function () { return {}; });
      } catch (e) { r = null; }
      if (r && r.ok) {
        z.geheim = w.geheim;
        z.bewertung = abdruck;
        window.localStorage.setItem(merk, w.geheim + '.' + abdruck);
        window.localStorage.setItem('ph-tablet-code:' + id, marke);
        window.localStorage.removeItem(warte);
        try { window.history.replaceState(null, '', location.pathname + location.search); } catch (e) { /* der Code ist ohnehin verbraucht */ }
        z.sicht = '';
        los();
        return;
      }
      if (r && (r.status === 403 || r.status === 400)) {
        try { window.localStorage.removeItem(warte); } catch (e) { /* bleibt liegen */ }
        if (z.geheim) { los(); return; }       // schon verbunden, hier wurde nur ein alter Code gescannt
        fehler(j.fehler || 'Dieser Code gilt nicht mehr. Bitte in Praxisherz einen neuen Code zeigen lassen.');
        return;
      }
      fehler(r ? 'Die Praxis bereitet die Verbindung noch vor. Bitte einen Moment warten.' : 'Keine Verbindung zum Internet. Es geht von selbst weiter, sobald sie wieder da ist.');
      setTimeout(function () { koppeln(code, abdruck, true); }, r ? 20000 : ABSTAND);
    }

    if (!z.geheim && !einmal) { fehler('Bitte den QR-Code aus Praxisherz scannen (Fragebogen → Einstellungen → Tablets).'); return; }
    // Bildschirm wach halten, wo der Browser das erlaubt (sonst am Gerät „Automatische Sperre: Nie“ einstellen).
    var wach = function () { try { if (navigator.wakeLock) navigator.wakeLock.request('screen').catch(function () {}); } catch (e) { /* nicht unterstützt */ } };
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') wach(); });
    document.addEventListener('pointerdown', wach, {once: true});
    wach();
    setInterval(function () { if (z.sicht === 'ruhe') ruhe(); }, 10000);
    if (einmal) koppeln(einmal[1], einmal[2], false).catch(function () { fehler('Der QR-Code ist unvollständig. Bitte erneut scannen.'); });
    else los();
  }

  if (typeof module === 'object' && module.exports) module.exports = {zugang: zugang, kopplung: kopplung, auftragLesen: auftragLesen, bewertungLesen: bewertungLesen, gebStimmt: gebStimmt, datum: datum};
  if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
  }
})();
