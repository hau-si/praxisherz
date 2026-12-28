/* Telefonfenster: Dieser Rechner ist das Telefon (FensterAnsicht.php, PcTelefon.php). SIP über den WebSocket /telefon/ws mit JsSIP (jssip.js), Sprache
 * über WebRTC (verschlüsselt). Namen, Patienten und Anliegen kommen erst nach dem Annehmen vom Server; Nummern stehen nie in einer Adresse.
 * Ton: Mikrofon, Gespräch und Klingeln haben je ein eigenes Gerät, gemerkt je Browser mit Kennung und Namen (Kennungen können sich ändern). */
(function () {
  'use strict';
  var basis = document.body.getAttribute('data-basis');
  var TISCH = document.body.hasAttribute('data-tisch');      // Platz mit Tischtelefon (Tischtelefon.php): kein Ton im Browser, der Stand kommt vom Server
  if (!basis || (!TISCH && !window.JsSIP)) return;
  var $ = function (was) { return document.querySelector('[data-ff-' + was + ']'); };
  var knopf = function (was) { return document.querySelectorAll('[data-ff="' + was + '"]'); };
  var zeig = function (el, an) { if (el) el.hidden = !an; };
  var schreib = function (el, t) { if (el && el.textContent !== t) el.textContent = t; };
  var PROBE = '*43';
  // Kennung dieses Fensters; die vorige derselben Seite, damit Neuladen nicht als „anderes Fenster“ gilt
  var sitz = function (k, v) { try { if (v === undefined) return sessionStorage.getItem(k) || ''; if (v) sessionStorage.setItem(k, v); else sessionStorage.removeItem(k); } catch (e) { /* privates Fenster */ } return ''; };
  var ID = Array.from(crypto.getRandomValues(new Uint8Array(16)), function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
  var vorher = sitz('ph-ff-id'), lief = sitz('ph-ff-lief'); sitz('ph-ff-id', ID); sitz('ph-ff-lief', '');

  // ---- Server ------------------------------------------------------------------------------------------------------------
  var marke = '', angemeldet = true;
  function markeHolen(leise) {
    return fetch(basis + '/anrufe/marke', { credentials: 'same-origin', redirect: 'manual', headers: leise ? { 'X-Praxisherz-Hintergrund': '1' } : {} })
      .then(function (r) { return r.ok ? r.json() : null; }).catch(function () { return undefined; })
      .then(function (d) {
        if (d === undefined) return false;            // kein Netz: sagt schon der Zustand oben
        marke = (d && d.csrf) || '';
        angemeldetSetzen(marke !== '');
        return marke !== '';
      });
  }
  function angemeldetSetzen(an) {
    if (an === angemeldet) return;
    angemeldet = an;
    // Ohne Anmeldung bleibt nichts über Patienten stehen; eine angefangene Notiz wartet unsichtbar
    zeig($('rechts'), an && !!kontext); zeig(hinweise.entwurf, an);
    if (an) {
      hinweisWeg('anmelden'); if (zug === null && lockDa && !abgegeben) anmelden(); letzteLaden();
      if (kontext) karteLaden(kontext, { rid: kontext.rid, patient: kontext.patient });
      anzeigen(); return;
    }
    if ($('karte')) $('karte').replaceChildren(); if ($('letzte')) $('letzte').replaceChildren();
    hinweis('anmelden', 'Bitte in Praxisherz anmelden, dann erscheinen Name und Anliegen wieder.', '', [['Anmelden', function () { window.open('/anmelden?weiter=' + encodeURIComponent(basis + '/fenster'), '_blank', 'noopener'); }]]);
    anzeigen();
  }
  function post(pfad, daten, leise, nochmal) {
    return (marke ? Promise.resolve(true) : markeHolen(leise)).then(function (da) {
      if (!da) throw new Error('Bitte in Praxisherz anmelden.');
      var kopf = { 'Content-Type': 'application/json', 'X-Praxisherz-Csrf': marke };
      if (leise) kopf['X-Praxisherz-Hintergrund'] = '1';
      return fetch(basis + '/fenster/' + pfad, { method: 'POST', credentials: 'same-origin', redirect: 'manual', headers: kopf, body: JSON.stringify(daten || {}) });
    }).then(function (r) {
      return r.json().catch(function () { return null; }).then(function (d) {
        // andere Person angemeldet oder Sitzung abgelaufen: Marke neu holen und einmal wiederholen
        if ((d === null || r.status === 403) && !nochmal) { marke = ''; return post(pfad, daten, leise, true); }
        if (!r.ok || !d) { var f = new Error((d && (d.fehler || d.error)) || 'Der Server antwortet nicht.'); f.grund = d && d.grund; throw f; }
        return d;
      });
    });
  }

  // ---- Hinweise oben -----------------------------------------------------------------------------------------------------
  var hinweise = {};
  function hinweis(id, text, art, knoepfe) {
    hinweisWeg(id);
    var p = document.createElement('div'); p.className = 'ff-hinweis' + (art ? ' ' + art : ''); p.setAttribute('role', art === 'err' ? 'alert' : 'status');
    var s = document.createElement('span'); s.textContent = text; p.appendChild(s);
    (knoepfe || []).forEach(function (k) {
      var b = document.createElement('button'); b.type = 'button'; b.className = 'small' + (k[2] ? ' secondary' : ''); b.textContent = k[0]; b.addEventListener('click', k[1]); p.appendChild(b);
    });
    p.setAttribute('data-ff-h', id);
    $('hinweise').appendChild(p); hinweise[id] = p;
  }
  function hinweisWeg(id) { if (hinweise[id]) { hinweise[id].remove(); delete hinweise[id]; } }

  // ---- Töne: Klingeln und Freizeichen --------------------------------------------------------------------------------------
  var audio = $('audio'), klingel = $('klingel');
  var ctx = null, muster = null;
  function tonquelle() {
    if (!ctx) ctx = new (window.AudioContext || window.webkitAudioContext)();
    if (ctx.state === 'suspended') ctx.resume().catch(function () {});
    return ctx;
  }
  /** Tonfolge als eigener Strom (damit sie auf ein gewähltes Gerät geht): [[Hz, Hz2, Sekunden an, Sekunden Pause], …] wiederholt sich bis stop(). */
  function tonfolge(folge, laut) {
    var c = tonquelle(), ziel = c.createMediaStreamDestination(), g = c.createGain(), oszis = [], ende = false, uhr = 0;
    g.gain.value = 0; g.connect(ziel);
    [0, 1].forEach(function () { var o = c.createOscillator(); o.connect(g); o.start(); oszis.push(o); });
    var i = 0;
    var weiter = function () {
      if (ende) return;
      var f = folge[i++ % folge.length], t = c.currentTime;
      oszis[0].frequency.setValueAtTime(f[0], t); oszis[1].frequency.setValueAtTime(f[1], t);
      g.gain.setTargetAtTime(laut, t, 0.01); g.gain.setTargetAtTime(0, t + f[2], 0.02);
      uhr = setTimeout(weiter, (f[2] + f[3]) * 1000);
    };
    weiter();
    return { strom: ziel.stream, stop: function () { ende = true; clearTimeout(uhr); oszis.forEach(function (o) { try { o.stop(); } catch (e) { /* schon aus */ } }); } };
  }
  var KLINGELN = [[660, 880, 0.35, 0.08], [550, 733, 0.35, 0.08], [660, 880, 0.35, 1.8]], FREI = [[425, 425, 1, 4]];
  function klingelnAn() {
    if (muster) return;
    anklopfenAus();
    muster = tonfolge(KLINGELN, 0.22);
    klingel.srcObject = muster.strom;
    ausgangSetzen(klingel, 'kling');
    var stumm = function () { hinweis('klick', 'Einmal in dieses Fenster klicken, sonst bleibt das Klingeln stumm.', ''); };
    klingel.play().then(function () { if (ctx.state !== 'running') stumm(); }).catch(stumm);
  }
  function klingelnAus() { if (!muster) return; muster.stop(); muster = null; klingel.pause(); klingel.srcObject = null; }
  function tonFrei() {
    // ohne einen Klick gibt der Browser keinen Ton; ein Klick irgendwo genügt bis zum Schließen des Fensters
    var c = tonquelle();
    if (c.state === 'running') { hinweisWeg('klick'); return; }
    c.resume().then(function () { hinweisWeg('klick'); if (muster) klingel.play().catch(function () {}); }).catch(function () {});
  }
  document.addEventListener('click', tonFrei); document.addEventListener('keydown', tonFrei);

  // ---- Geräte: Mikrofon, Gespräch, Klingeln ----------------------------------------------------------------------------------
  var SPEICHER = 'ph-telefon-ton', KANN_AUSGANG = 'setSinkId' in HTMLMediaElement.prototype;
  var ART = { mik: 'audioinput', hoer: 'audiooutput', kling: 'audiooutput' }, WORT = { mik: 'Mikrofon', hoer: 'Lautsprecher', kling: 'Klingeln' };
  var ton = {}, liste = [], lokal = null, laufAus = null, getrennt = false, ueberSystem = false;
  try { ton = JSON.parse(localStorage.getItem(SPEICHER) || '{}') || {}; } catch (e) { ton = {}; }
  function tonMerken() { try { localStorage.setItem(SPEICHER, JSON.stringify(ton)); } catch (e) { /* privates Fenster: gilt bis zum Schließen */ } }
  function geraeteLaden() {
    return navigator.mediaDevices.enumerateDevices().then(function (l) { liste = l; return l; }).catch(function () { return liste; });
  }
  /** Gewähltes Gerät: nach Kennung, sonst nach Namen (dann die neue Kennung merken); null = gewählt, aber nicht da; '' = keines gewählt (System). */
  function gefunden(was) {
    var w = ton[was]; if (!w || !w.id) return '';
    var alle = liste.filter(function (d) { return d.kind === ART[was]; });
    var d = alle.find(function (x) { return x.deviceId === w.id; }) || (w.name ? alle.find(function (x) { return x.label === w.name && x.deviceId !== 'default' && x.deviceId !== 'communications'; }) : null);
    if (!d) return null;
    if (d.deviceId !== w.id) { w.id = d.deviceId; tonMerken(); }
    return d.deviceId;
  }
  function ausgangSetzen(el, was) {
    if (!KANN_AUSGANG) return Promise.resolve();
    var id = gefunden(was) || '';
    if (el.sinkId === id) return Promise.resolve();
    return el.setSinkId(id).catch(function () { return el.setSinkId('').catch(function () {}); });
  }
  /** Worüber das Gespräch gerade wirklich läuft (auch beim Systemstandard), damit ein abgezogenes Headset auffällt. */
  function laufMerken() {
    if (ueberSystem || getrennt) return;             // das abgezogene Headset bleibt gemerkt, damit es nach dem Einstecken von selbst wieder gilt
    var id = gefunden('hoer') || 'default';
    var d = liste.find(function (x) { return x.kind === 'audiooutput' && x.deviceId === id; });
    laufAus = d ? { id: d.deviceId, gruppe: d.groupId, name: d.label.replace(/^(Default|Standard)\s*-\s*/i, '') } : null;
  }
  function laufDa() {
    if (!laufAus) return true;
    var echte = liste.filter(function (x) { return x.kind === 'audiooutput' && x.deviceId !== 'default' && x.deviceId !== 'communications'; });
    if (!laufAus.gruppe && laufAus.id === 'default') return true;
    return echte.some(function (x) { return x.deviceId === laufAus.id || (laufAus.gruppe && x.groupId === laufAus.gruppe); });
  }
  function mikrofonHolen() {
    var id = ueberSystem ? '' : gefunden('mik');
    var basisWahl = { echoCancellation: true, noiseSuppression: true, autoGainControl: true };
    return navigator.mediaDevices.getUserMedia({ audio: id ? Object.assign({ deviceId: { exact: id } }, basisWahl) : basisWahl, video: false })
      .catch(function (e) { if (id && (e.name === 'OverconstrainedError' || e.name === 'NotFoundError' || e.name === 'NotReadableError')) return navigator.mediaDevices.getUserMedia({ audio: basisWahl, video: false }); throw e; });
  }
  function lokalSetzen(strom) {
    if (lokal) lokal.getTracks().forEach(function (t) { t.onended = null; t.stop(); });
    lokal = strom;
    var t = strom.getAudioTracks()[0]; if (t) t.onended = geraeteGeaendert;
    pegelAn();
  }
  function lokalAus() {
    if (akt || gehalten || rueck || zweiter || !$('ton').hidden) return;
    if (lokal) { lokal.getTracks().forEach(function (t) { t.onended = null; t.stop(); }); lokal = null; }
    pegelAus();
  }
  function mikrofonDa() { return lokal && lokal.getAudioTracks()[0] && lokal.getAudioTracks()[0].readyState === 'live' ? Promise.resolve(lokal) : mikrofonHolen().then(function (s) { lokalSetzen(s); mikrofonOk(); return s; }); }
  /** Mikrofon im laufenden Gespräch tauschen (Gerät gewählt, ab- oder angesteckt), ohne das Gespräch zu unterbrechen. */
  function mikrofonTauschen() {
    return mikrofonHolen().then(function (s) {
      lokalSetzen(s);
      return Promise.all([akt, gehalten, rueck].filter(Boolean).map(function (g) {
        var pc = g.s.connection; if (!pc) return null;
        var sender = pc.getSenders().find(function (x) { return x.track && x.track.kind === 'audio'; }) || pc.getSenders()[0]; if (!sender) return null;
        var neu = s.getAudioTracks()[0].clone(), alt = sender.track; neu.enabled = alt ? alt.enabled : true;
        return sender.replaceTrack(neu).then(function () { if (alt) alt.stop(); });
      }));
    }).catch(mikrofonFehler);
  }
  function mikrofonOk() { hinweisWeg('mikrofon'); }
  function mikrofonFehler(e) {
    var nein = e && (e.name === 'NotAllowedError' || e.name === 'SecurityError');
    hinweis('mikrofon', nein ? 'Der Browser darf das Mikrofon nicht benutzen. Bitte links neben der Adresse auf das Symbol klicken und das Mikrofon erlauben.' : 'Kein Mikrofon gefunden. Bitte das Headset einstecken.', 'err', [['Noch einmal', function () { erlauben(); }]]);
  }
  function erlauben() {
    if (window.Notification && Notification.permission === 'default') { try { Notification.requestPermission(); } catch (e) { /* egal */ } }
    return mikrofonDa().then(geraeteLaden).then(function () { auswahlFuellen(); fehlendes(); lokalAus(); }).catch(mikrofonFehler);
  }
  /** Gelber Hinweis, solange ein gewähltes Gerät fehlt: Klingeln und Annehmen gehen über das System weiter. */
  function fehlendes() {
    var namen = [];
    ['mik', 'hoer', 'kling'].forEach(function (was) { if ((was === 'mik' || KANN_AUSGANG) && gefunden(was) === null) { var n = ton[was].name || WORT[was]; if (namen.indexOf(n) < 0) namen.push(n); } });
    if (namen.length && !getrennt) hinweis('fehlt', 'Nicht angesteckt: ' + namen.join(', ') + '. Solange läuft der Ton über das System.', '');
    else hinweisWeg('fehlt');
  }
  function geraeteGeaendert() {
    var laeuft = akt && akt.angenommen;
    if (laeuft && !ueberSystem) audio.muted = true;       // sofort still: der Browser springt beim Abziehen sonst selbst auf den Lautsprecher
    return geraeteLaden().then(function () {
      auswahlFuellen();
      if (!laeuft) { getrennt = ueberSystem = false; hinweisWeg('getrennt'); audio.muted = false; fehlendes(); return ausgangSetzen(klingel, 'kling'); }
      if (ueberSystem ? gefunden('hoer') === null || !laufDa() : !laufDa()) {
        if (!ueberSystem && !getrennt) {
          getrennt = true; hinweisWeg('fehlt');
          hinweis('getrennt', 'Headset getrennt – über den Lautsprecher weiter?', 'err', [['Über Lautsprecher weiter', weiterUeberSystem]]);
        }
        return null;
      }
      // Gerät ist (wieder) da: von selbst zurück
      getrennt = ueberSystem = false; hinweisWeg('getrennt'); fehlendes();
      var t = lokal && lokal.getAudioTracks()[0], soll = gefunden('mik'), ist = t && t.getSettings ? t.getSettings().deviceId : '';
      var tausch = !t || t.readyState !== 'live' || (soll && ist !== soll) ? mikrofonTauschen() : Promise.resolve();
      return Promise.all([ausgangSetzen(audio, 'hoer'), ausgangSetzen(klingel, 'kling'), tausch]).then(function () { laufMerken(); if (!getrennt) { audio.muted = false; audio.play().catch(function () {}); } });
    });
  }
  function weiterUeberSystem() {
    var alt = laufAus; ueberSystem = true; getrennt = false; hinweisWeg('getrennt');
    mikrofonTauschen().then(function () { return KANN_AUSGANG ? audio.setSinkId('') : null; }).catch(function () {}).then(function () { laufAus = alt; audio.muted = false; audio.play().catch(function () {}); });
  }
  if (navigator.mediaDevices && navigator.mediaDevices.addEventListener) navigator.mediaDevices.addEventListener('devicechange', geraeteGeaendert);

  function auswahlFuellen() {
    document.querySelectorAll('[data-ff-geraet]').forEach(function (sel) {
      var was = sel.getAttribute('data-ff-geraet'), w = ton[was], id = gefunden(was);
      sel.disabled = was !== 'mik' && !KANN_AUSGANG;
      while (sel.options.length > 1) sel.remove(1);
      liste.forEach(function (d) {
        if (d.kind !== ART[was] || !d.deviceId || d.deviceId === 'default' || d.deviceId === 'communications') return;
        sel.add(new Option(d.label || WORT[was], d.deviceId));
      });
      if (id === null) sel.add(new Option((w.name || WORT[was]) + ' (nicht angesteckt)', w.id));
      sel.value = id === null ? w.id : id;
    });
    zeig($('ohne-ausgang'), !KANN_AUSGANG);
  }
  document.querySelectorAll('[data-ff-geraet]').forEach(function (sel) {
    sel.addEventListener('change', function () {
      var was = sel.getAttribute('data-ff-geraet'), d = liste.find(function (x) { return x.deviceId === sel.value && x.kind === ART[was]; });
      if (sel.value) ton[was] = { id: sel.value, name: d ? d.label : '' }; else delete ton[was];
      // selbst einen angesteckten Lautsprecher gewählt: das ist die Antwort auf „Headset getrennt – über den Lautsprecher weiter?“
      var frei = getrennt && was === 'hoer' && gefunden('hoer') !== null;
      if (frei) { getrennt = false; hinweisWeg('getrennt'); }
      ueberSystem = false; tonMerken(); fehlendes();
      if (was === 'mik') mikrofonTauschen();
      else ausgangSetzen(was === 'hoer' ? audio : klingel, was).then(laufMerken).then(function () {
        if (!frei) return null;
        audio.muted = false; audio.play().catch(function () {});
        var t = lokal && lokal.getAudioTracks()[0];
        return !t || t.readyState !== 'live' || gefunden('mik') === null ? mikrofonTauschen() : null;
      });
    });
  });
  // Pegel
  var pegelUhr = 0, pegelQuelle = null;
  function pegelAn() {
    pegelAus(); if (!lokal || $('ton').hidden) return;
    var c = tonquelle(), a = c.createAnalyser(), feld = new Uint8Array(1024), m = $('pegel');
    a.fftSize = 1024; pegelQuelle = c.createMediaStreamSource(lokal); pegelQuelle.connect(a);
    pegelUhr = setInterval(function () { a.getByteTimeDomainData(feld); var s = 0; feld.forEach(function (x) { s += (x - 128) * (x - 128); }); m.value = Math.min(100, Math.round(Math.sqrt(s / feld.length) * 4)); }, 100);
  }
  function pegelAus() { clearInterval(pegelUhr); pegelUhr = 0; if (pegelQuelle) { pegelQuelle.disconnect(); pegelQuelle = null; } if ($('pegel')) $('pegel').value = 0; }
  function tonAuf(an) {
    zeig($('ton'), an); knopf('ton').forEach(function (b) { if (b.hasAttribute('aria-expanded')) b.setAttribute('aria-expanded', an ? 'true' : 'false'); });
    if (!an) { pegelAus(); lokalAus(); return; }
    ton.geprueft = true; tonMerken(); hinweisWeg('pruefen');
    mikrofonDa().then(function () { pegelAn(); return geraeteLaden(); }).then(auswahlFuellen).catch(mikrofonFehler);
    $('ton').scrollIntoView({ block: 'nearest' });
  }

  // ---- Telefon -------------------------------------------------------------------------------------------------------------
  var ua = null, zug = null, lockDa = false, abgegeben = false, weggeben = false, unterbrochen = false, waehlt = false, stand = '';      // weggeben: anderes Fenster hat übernommen, hier läuft nur noch das Gespräch zu Ende
  var akt = null, gehalten = null, rueck = null, zweiter = null;     // Gespräch vorn | wartendes | Rückfrage beim Weiterverbinden | zweiter klingelnder Anruf
  function standSetzen(s) {
    stand = s; var t = { bereit: 'bereit', weg: 'nicht verbunden', los: 'verbindet …', fremd: 'in einem anderen Fenster', ohne: 'nicht angemeldet' }[s];
    schreib($('stand-text'), t); var p = $('stand').querySelector('.pkt'); p.className = 'pkt' + (s === 'bereit' ? ' an' : (s === 'weg' || s === 'ohne' ? ' aus' : ''));
    document.body.setAttribute('data-stand', s);
  }
  function gespraeche() { return [akt, gehalten, rueck].filter(Boolean); }
  var nochmal = 0, abgelehnt = 0;
  /** Anmeldung an der Anlage abgelehnt oder ohne Antwort: Die Bibliothek versucht es dann nie wieder, das Telefon bliebe stumm. Deshalb hier nach 2, 4, 8 … 30 s; ab dem dritten Mal mit frischem Zugang. */
  function anmeldenSpaeter() {
    clearTimeout(nochmal);
    nochmal = setTimeout(function () {
      if (abgegeben || weggeben || !ua) return;
      if (abgelehnt >= 3 && !gespraeche().length) { var alt = ua; ua = null; zug = null; alt.stop(); anmelden(); return; }
      if (ua.isConnected()) ua.register();       // ohne Verbindung meldet sich die Bibliothek nach dem Wiederverbinden selbst an
    }, Math.min(30, Math.pow(2, Math.min(5, ++abgelehnt))) * 1000);
  }
  var fragen = 0;
  /** Warum kommt keine Verbindung zustande? Dieselbe Adresse noch einmal als gewöhnliche Anfrage: Die Antwort nennt die Stelle, an der es hängt. */
  function ursache() {
    clearTimeout(fragen); var u = ua;
    if (!u || u.isConnected() || abgegeben || weggeben) return;
    fragen = setTimeout(ursache, 10000);       // solange nichts verbunden ist, bleibt der Hinweis aktuell
    fetch(basis + '/ws', { method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'manual' }).then(function (r) {
      if (u !== ua || abgegeben || weggeben || stand !== 'weg') return;
      var t = r.type === 'opaqueredirect' || r.status === 401 ? 'Die Anmeldung an Praxisherz ist abgelaufen. Bitte neu anmelden und das Fenster neu öffnen.'
        : r.status === 403 ? 'Der Praxisserver lässt das Telefon in diesem Browser nicht zu. Bitte neu anmelden und das Fenster neu öffnen.'
          : r.status === 429 ? 'Zu viele Versuche. Es geht gleich von selbst weiter.'
            : [500, 502, 503, 504].indexOf(r.status) >= 0 ? 'Der Praxisserver ist da, aber die Telefonanlage antwortet nicht. Sie startet vielleicht gerade neu; es wird weiter versucht.'
              : 'Praxisserver und Telefonanlage sind da, aber dieser Browser baut die Telefonverbindung nicht auf. Bitte Praxisherz hier in Chrome, Edge oder Firefox öffnen. Bei Safari: das Zertifikat der Praxis muss auf diesem Mac als vertrauenswürdig eingetragen sein (Praxisherz-Agent neu einrichten).';
      hinweis('netz', t + ' (Meldung ' + (r.status || 'Anmeldung') + ')', 'err');
    }).catch(function () { /* Server nicht erreichbar: der Hinweis mit dem VPN stimmt */ });
  }
  function anmelden(uebernehmen) {
    clearTimeout(nochmal); standSetzen('los');
    post('zugang', { fenster: ID, vorher: vorher, uebernehmen: uebernehmen === true }).then(function (z) {
      if (z.belegt) { abgeben(); return; }          // in einem anderen Browser dieses Rechners offen
      zug = z; hinweisWeg('zugang');
      var u = ua = new JsSIP.UA({
        sockets: [new JsSIP.WebSocketInterface((location.protocol === 'http:' ? 'ws://' : 'wss://') + location.host + basis + '/ws')],
        uri: 'sip:' + z.nummer + '@127.0.0.1', authorization_user: z.nummer, password: z.passwort, display_name: '', register: true, register_expires: 180,
        session_timers: false, connection_recovery_min_interval: 2, connection_recovery_max_interval: 15, user_agent: 'Praxisherz'
      });
      zug.passwort = '';
      ua.on('registered', function () {
        if (abgegeben || weggeben || u !== ua) return;
        abgelehnt = 0; standSetzen('bereit'); hinweisWeg('netz'); lebt();
        if (unterbrochen) { unterbrochen = false; gespraeche().forEach(function (g) { auffrischen(g, 5); }); }
      });
      ua.on('unregistered', function () { if (!abgegeben && !weggeben && u === ua) standSetzen('weg'); });
      ua.on('registrationFailed', function (d) {
        if (abgegeben || weggeben || u !== ua) return;
        standSetzen('weg'); anmeldenSpaeter();
        if (abgelehnt > 1) hinweis('netz', 'Das Telefon ist gerade nicht angemeldet, es klingelt hier nicht. Es wird weiter versucht. (Meldung Anlage ' + (d && d.response ? d.response.status_code : d && d.cause || 'ohne Antwort') + ')', 'err');
      });
      ua.on('disconnected', function () { if (abgegeben || u !== ua) return; unterbrochen = true; if (weggeben) return; standSetzen('weg'); markeHolen(true); hinweis('netz', 'Keine Verbindung zum Praxisserver. Es klingelt hier gerade nicht. Von zu Hause: VPN der Praxis eingeschaltet?', 'err'); ursache(); });
      ua.on('newRTCSession', function (d) { if (d.originator === 'remote') ankommend(d.session, d.request); });
      // „Annehmen“ im Fenster „Anruf“ des Agenten: Die eigene Anlage schickt den Auftrag „talk“ (Tischtelefon::abheben). Gemeint ist der klingelnde Anruf.
      ua.on('sipEvent', function (d) {
        if (u !== ua || abgegeben || !/^talk\b/i.test(String(d.request.getHeader('Event') || ''))) return;
        var ruf = String(d.request.getHeader('X-Praxisherz-Ruf') || ''), a = akt && !akt.angenommen && akt.richtung === 'ein' ? akt : null;
        var meint = function (g) { return !!g && (ruf ? g.ruf === ruf : !(a && zweiter)); };      // ohne Kennung nur, wenn einer klingelt
        if (meint(a)) annehmen(a); else if (meint(zweiter)) TUN['zw-annehmen']();
      });
      ua.start(); schlangeLaden(); letzteLaden();
    }).catch(function (e) { standSetzen('weg'); if (angemeldet) { nochmal = setTimeout(function () { if (!zug && !abgegeben && angemeldet) anmelden(); }, 15000); hinweis('zugang', e.message, 'err', [['Noch einmal', function () { anmelden(); }]].concat(e.grund === 'pc' ? [['Diesen PC erkennen', function () { location.href = 'praxisherz://?weiter=' + encodeURIComponent(basis + '/fenster'); }, true]] : [])); } });
  }
  /** Nach einer Unterbrechung das laufende Gespräch bei der Anlage nachfragen: Gibt es das dort nicht mehr, endet es auch hier; sonst kennt sie den neuen Weg hierher. */
  function auffrischen(g, mal) {
    if (!g.angenommen || g.s.isEnded() || gespraeche().indexOf(g) < 0) return;
    if (!g.s.renegotiate({ useUpdate: false }) && mal > 0) setTimeout(function () { auffrischen(g, mal - 1); }, 2000);
  }

  function nummerRein(t) { return String(t || '').replace(/[\s()\/.-]/g, ''); }
  /** Nummer so, wie die Anlage sie wählt (gleich Anrufe::nummerNormal): +49 wird 0, ein anderes + wird 00. */
  function waehlbar(t) { return nummerRein(t).replace(/^\+49/, '0').replace(/^\+/, '00'); }
  function sip(nr) { return new JsSIP.URI('sip', nr, '127.0.0.1'); }
  function intern(nr) { return /^(\d{2,4}|\*.*)$/.test(nr); }
  /** Name eines Telefons der Praxis (steht schon in der Auswahl zum Weiterverbinden). */
  function telefonName(nr) { var r = nr ? document.querySelector('[data-ff-ziel][value="' + nr.replace(/[^0-9]/g, '') + '"]') : null; return r && r.value === nr ? r.nextElementSibling.firstChild.textContent.trim() : ''; }
  function neu(s, richtung, nummer, name) { return { s: s, richtung: richtung, nummer: nummer, name: name || telefonName(nummer), angenommen: false, start: 0, stumm: false, strom: null, frei: null }; }
  var OPT = { pcConfig: { iceServers: [], bundlePolicy: 'max-bundle' }, rtcOfferConstraints: { offerToReceiveAudio: true, offerToReceiveVideo: false } };
  function eigenerStrom() { return new MediaStream([lokal.getAudioTracks()[0].clone()]); }
  function hoeren(g) {
    // Ton des Gesprächs vorn; wartende Gespräche bleiben still
    if (g !== (rueck || akt)) return;
    var strom = g.strom || (g.frei && g.frei.strom) || null;
    if (audio.srcObject !== strom) audio.srcObject = strom;
    if (strom && getrennt) { audio.play().catch(function () {}); return; }      // Headset ab: stumm und auf demselben Ausgang, bis jemand antwortet
    if (strom) ausgangSetzen(audio, ueberSystem ? '' : 'hoer').then(function () { laufMerken(); audio.play().catch(function () {}); });
  }
  function binden(g) {
    var pcDa = false, eis = 0, aufTrack = function (pc) {
      if (pcDa || !pc) return; pcDa = true;
      pc.addEventListener('track', function (e) { g.strom = e.streams[0] || new MediaStream([e.track]); freiAus(g); hoeren(g); });
    };
    aufTrack(g.s.connection);
    g.s.on('peerconnection', function (d) { aufTrack(d.peerconnection); });
    g.s.on('icecandidate', function (d) { clearTimeout(eis); eis = setTimeout(d.ready, 500); });      // nicht auf unerreichbare Netze warten
    g.s.on('progress', function () { if (g.richtung === 'aus' && !g.strom && !g.frei) { g.klingeltDrueben = true; g.frei = tonfolge(FREI, 0.08); hoeren(g); anzeigen(); } });
    g.s.on('confirmed', function () {
      if (g.angenommen) return;
      g.angenommen = true; g.start = Date.now(); freiAus(g); geraeteLaden().then(laufMerken); anzeigen();
      if (g === akt) karteFuer(g);
    });
    g.s.on('ended', function (d) { ende(g, d); }); g.s.on('failed', function (d) { ende(g, d); });
  }
  function freiAus(g) { if (g.frei) { g.frei.stop(); g.frei = null; } }

  function anrufen(nr, was) {
    nr = waehlbar(nr);
    if (!/^\*?[0-9]{2,30}$/.test(nr)) { meldenAnruf('Bitte eine Telefonnummer eingeben.'); return; }
    if (TISCH) { tischWaehlen(nr); return; }
    if (!ua || !ua.isRegistered()) { meldenAnruf('Das Telefon ist nicht verbunden.'); return; }
    if (waehlt) return;                    // Doppelklick: nur ein Anruf
    if (akt) { meldenAnruf('Bitte zuerst das laufende Gespräch beenden.'); return; }
    waehlt = true;
    mikrofonDa().then(function () {
      if (akt) { meldenAnruf('Es kommt gerade ein Anruf.'); return; }
      var s = ua.call(sip(nr).toString(), Object.assign({ mediaStream: eigenerStrom() }, OPT));
      akt = neu(s, 'aus', nr, was || ''); if (nr === PROBE) akt.probe = true;
      binden(akt); hoeren(akt); $('waehlen').reset(); anzeigen(); karteFuer(akt);
    }, mikrofonFehler).catch(function () { meldenAnruf('Der Anruf kam nicht zustande.'); }).then(function () { waehlt = false; });
  }
  function ankommend(s, req) {
    var wer = s.remote_identity, nr = nummerRein(wer.uri && wer.uri.user), name = wer.display_name || '';
    if (!/^\+?\d+$/.test(nr)) nr = '';
    if (name === nr || /^anonymous$/i.test(name)) name = '';
    var g = neu(s, 'ein', nr, name); g.ruf = req.call_id;
    // Von selbst annehmen nur, wenn am eigenen Rechner gewählt wurde (Kopf der eigenen Anlage, Anrufe::DIREKT)
    var selbst = !akt && /answer-after\s*=\s*0/i.test(String(req.getHeader('Alert-Info') || '') + String(req.getHeader('Call-Info') || ''));
    if (akt || rueck) {
      if (zweiter) { s.terminate({ status_code: 486 }); return; }
      zweiter = g; binden(g); if (!muster) anklopfen(); anzeigen(); return;        // klingelt es noch, klingelt es einfach weiter
    }
    akt = g; if (selbst) { g.gewaehlt = true; g.richtung = 'aus'; }
    binden(g); anzeigen();
    if (selbst) { annehmen(g); return; }
    markeHolen(true).then(anzeigen);      // ist niemand angemeldet, steht hier kein Name
    klingelnAn(); melden();
  }
  var anklopf = null;
  function anklopfen() { if (anklopf) return; anklopf = tonfolge([[425, 425, 0.2, 0.2], [425, 425, 0.2, 5]], 0.06); klingel.srcObject = anklopf.strom; ausgangSetzen(klingel, 'hoer'); klingel.play().catch(function () {}); }
  function anklopfenAus() { if (!anklopf) return; anklopf.stop(); anklopf = null; if (!muster) { klingel.pause(); klingel.srcObject = null; } }
  var nachricht = null;
  function melden() {
    if (document.hasFocus() || !window.Notification || Notification.permission !== 'granted') return;
    try { nachricht = new Notification('Anruf', { body: 'Im Telefonfenster annehmen', tag: 'ph-anruf', silent: true }); nachricht.onclick = function () { window.focus(); }; } catch (e) { nachricht = null; }
  }
  function meldenAus() { if (nachricht) { nachricht.close(); nachricht = null; } }

  function annehmen(g) {
    if (g.nimmtAn) return Promise.resolve();        // Doppelklick: nur einmal annehmen
    g.nimmtAn = true; klingelnAus(); meldenAus(); anzeigen();
    return mikrofonDa().then(function () {
      if (g.s.isEnded()) return;
      g.s.answer(Object.assign({ mediaStream: eigenerStrom() }, OPT));
      if (zweiter) anklopfen();
    }, function (e) {
      g.nimmtAn = false; mikrofonFehler(e);
      if (!g.gewaehlt && g === akt && !g.s.isEnded()) klingelnAn();
      anzeigen();
    }).catch(function () { g.nimmtAn = false; hinweisKurz('Annehmen hat nicht geklappt.'); anzeigen(); });
  }
  /** Warum ein Anruf nach draußen nicht zustande kam ('' = doch, oder selbst abgebrochen). */
  function grund(g, d) {
    var u = d && d.cause; if (g.richtung !== 'aus' || g.angenommen || u === 'Canceled') return '';
    if (u === 'Busy' && intern(g.nummer)) return 'Besetzt oder nicht erreichbar';
    return { Busy: 'Besetzt', 'No Answer': 'Niemand hebt ab', Unavailable: 'Nicht erreichbar', 'Not Found': 'Nummer nicht möglich', Rejected: 'Abgelehnt', 'User Denied Media Access': 'Mikrofon nicht erlaubt' }[u] || 'Der Anruf kam nicht zustande.';
  }
  function ende(g, d) {
    freiAus(g);
    if (g.s.connection) g.s.connection.getSenders().forEach(function (x) { if (x.track) x.track.stop(); });
    if (g === zweiter) { zweiter = null; anklopfenAus(); }
    else if (g === rueck) { rueck = null; var w = grund(g, d); if (akt && w) hinweisKurz((g.name || g.nummer) + ': ' + w); else if (d && d.originator === 'remote' && akt) hinweisKurz('Rückfrage beendet.'); if (akt && !akt.uebergeben) { fortsetzen(akt); } }
    else if (g === gehalten) gehalten = null;
    else if (g === akt) {
      klingelnAus(); meldenAus(); akt = null; waehlt = false; tastenZu(); weiterZu();
      if (rueck) { akt = rueck; rueck = null; akt.richtung = 'aus'; }        // Anrufer hat aufgelegt, während angekündigt wurde
      else if (gehalten) { akt = gehalten; gehalten = null; }                 // wartet weiter in „Halten“, bis jemand „Halten“ antippt
      if (grund(g, d)) hinweisKurz(grund(g, d));
      if (akt) karteFuer(akt);                                                // Karte und Notiz gehören wieder zu dem, der links steht
      else {
        getrennt = ueberSystem = false; hinweisWeg('getrennt'); audio.muted = false; setTimeout(letzteLaden, 1500); fehlendes();
        if (zweiter) { akt = zweiter; zweiter = null; anklopfenAus(); klingelnAn(); melden(); }      // der zweite Anruf klingelt jetzt ganz normal
      }
    }
    if (weggeben && !gespraeche().length) abgeben();
    if (akt || rueck) hoeren(rueck || akt); else audio.srcObject = null;
    anzeigen(); lokalAus();
  }
  function hinweisKurz(t) { hinweis('kurz', t, ''); setTimeout(function () { hinweisWeg('kurz'); }, 6000); }
  function meldenAnruf(t) { hinweisKurz(t); }
  function halten(g) { return new Promise(function (ok) { if (g.haelt || g.s.isEnded()) { ok(); return; } g.haelt = true; g.s.once('ended', ok); if (!g.s.hold({ useUpdate: false }, ok)) { g.haelt = false; ok(); } }); }
  function fortsetzen(g) { if (!g.haelt) return; g.haelt = false; g.s.unhold({ useUpdate: false }); hoeren(g); }

  // ---- Weiterverbinden: Zustand der Telefone, damit kein Anrufer an ein Telefon geht, das ihn nicht annehmen kann ----
  var zustand = null, zustandUhr = 0, ZUSTAND = { belegt: 'besetzt', aus: 'nicht erreichbar', ruhe: 'nicht stören', um: 'umgeleitet' };
  function zustandHolen() {
    return post('telefone', {}, true).then(function (d) { zustand = d.telefone; }, function () { zustand = null; }).then(function () {
      document.querySelectorAll('[data-ff-ziel]').forEach(function (r) {
        var z = zustand ? zustand[r.value] || 'aus' : 'frei';
        r.disabled = z !== 'frei' && z !== 'um'; if (r.disabled) r.checked = false;
        schreib(r.nextElementSibling.querySelector('[data-ff-zustand]'), ZUSTAND[z] ? ' – ' + ZUSTAND[z] : '');
      });
    });
  }
  /** Warum ein Ziel nicht direkt geht ('' = geht). Nach draußen, zum Notruf und zum Parken (700) lässt sich nichts prüfen. */
  function direktNicht(z) {
    var n = z.name || z.nummer, da = zustand && zustand[z.nummer];
    if (!da) return !intern(z.nummer) || /^(11|700$)/.test(z.nummer) ? '' : (zustand ? 'Ein Telefon ' + z.nummer + ' gibt es nicht.' : 'Ob dort jemand erreichbar ist, lässt sich gerade nicht prüfen. Bitte erst ankündigen.');
    return da === 'frei' ? '' : (da === 'um' ? n + ' ist umgeleitet. Bitte erst ankündigen.' : n + ': ' + ZUSTAND[da] + '. Der Anrufer bleibt hier.');
  }
  function weiterZu() { clearInterval(zustandUhr); zustandUhr = 0; zeig($('weiter'), false); knopf('weiter').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); }); }
  function tastenZu() { zeig($('tasten'), false); knopf('tasten').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); }); }
  function ziel() {
    var r = document.querySelector('[data-ff-ziel]:checked'), t = waehlbar($('ziel-nummer').value);
    var nr = t || (r ? r.value : ''); if (!/^[0-9]{2,30}$/.test(nr)) { hinweisKurz('Bitte ein Telefon antippen oder eine Nummer eingeben.'); return null; }
    return { nummer: nr, name: !t && r ? r.nextElementSibling.firstChild.textContent.trim() : '' };
  }
  function uebergeben(an, ersetzt) {
    var g = akt; if (!g || g.uebergeben) return;
    g.uebergeben = true;
    // Die Anlage legt danach selbst auf; nur wenn das ausbleibt, hier nachhelfen
    var fertig = function () { hinweisKurz('Weiterverbunden.'); weiterZu(); setTimeout(function () { [g, ersetzt].forEach(function (x) { if (x && !x.s.isEnded()) x.s.terminate(); }); }, 2000); };
    var schief = function () { g.uebergeben = false; hinweisKurz('Weiterverbinden hat nicht geklappt.'); if (!ersetzt && akt === g) fortsetzen(g); anzeigen(); };
    g.s.refer(an, Object.assign({ eventHandlers: { requestSucceeded: function () { if (!ersetzt) fertig(); }, accepted: function () { if (ersetzt) fertig(); }, requestFailed: schief, failed: schief } }, ersetzt ? { replaces: ersetzt.s } : {}));
  }
  var TUN = {
    ton: function () { tonAuf($('ton').hidden); },
    annehmen: function () { if (akt) annehmen(akt); },
    ablehnen: function () { if (akt) { klingelnAus(); akt.s.terminate({ status_code: 486 }); } },
    auflegen: function () { if (rueck) rueck.s.terminate(); else if (akt) akt.s.terminate(); },
    stumm: function () { var g = rueck || akt; if (!g) return; g.stumm = !g.stumm; g.s[g.stumm ? 'mute' : 'unmute']({ audio: true, video: false }); anzeigen(); },
    halten: function () { if (!akt || rueck) return; if (akt.haelt) fortsetzen(akt); else halten(akt); anzeigen(); },
    weiter: function () { if (rueck) return; var an = $('weiter').hidden; tastenZu(); weiterZu(); if (an) { zustandHolen(); zustandUhr = setInterval(zustandHolen, 3000); } zeig($('weiter'), an); knopf('weiter').forEach(function (b) { b.setAttribute('aria-expanded', an ? 'true' : 'false'); }); },
    tasten: function () { var an = $('tasten').hidden; weiterZu(); zeig($('tasten'), an); knopf('tasten').forEach(function (b) { b.setAttribute('aria-expanded', an ? 'true' : 'false'); }); },
    ankuendigen: function () {
      var z = ziel(), von = akt; if (!z || !akt || rueck || waehlt) return;
      waehlt = true;
      halten(akt).then(function () {
        waehlt = false; if (!akt || akt !== von || rueck) return;
        rueck = neu(ua.call(sip(z.nummer).toString(), Object.assign({ mediaStream: eigenerStrom() }, OPT)), 'aus', z.nummer, z.name);
        binden(rueck); hoeren(rueck); weiterZu(); anzeigen();
      });
    },
    direkt: function () {
      var z = ziel(), von = akt; if (!z || !von) return;
      zustandHolen().then(function () { var n = direktNicht(z); if (n) hinweisKurz(n); else if (akt === von && !rueck) uebergeben(sip(z.nummer).toString(), null); });
    },
    verbinden: function () { if (rueck && rueck.angenommen) uebergeben(sip(rueck.nummer).toString(), rueck); },
    zurueck: function () { if (rueck) rueck.s.terminate(); },
    'zw-annehmen': function () {
      var z = zweiter, g = akt; if (!z || rueck) return; if (gehalten) { hinweisKurz('Es wartet schon ein Gespräch.'); return; }
      if (g && !g.angenommen && (g.richtung === 'aus' || g.nimmtAn)) { hinweisKurz('Bitte zuerst den anderen Anruf beenden.'); return; }
      zweiter = null; anklopfenAus(); weiterZu(); tastenZu();
      if (!g || !g.angenommen) { akt = z; zweiter = g; annehmen(z); return; }       // beide klingeln noch: diesen annehmen, der andere klopft an
      halten(g).then(function () {
        if (z.s.isEnded()) { if (akt) fortsetzen(akt); anzeigen(); return null; }
        gehalten = akt; akt = z; anzeigen(); return annehmen(z);
      });
    },
    'zw-ablehnen': function () { if (zweiter) zweiter.s.terminate({ status_code: 486 }); },
    wechseln: function () { if (!gehalten || rueck) return; var a = akt, b = gehalten; halten(a).then(function () { akt = b; gehalten = a; fortsetzen(b); anzeigen(); karteFuer(b); }); },
    probe: function () { anrufen(PROBE, 'Probeanruf'); },
    klingeltest: function () { if (muster || anklopf) return; klingelnAn(); setTimeout(function () { if (!akt || akt.angenommen) klingelnAus(); }, 2600); },
    alle: function (b) { b.hidden = true; var f = $('filterfeld'); zeig(f, true); filtern(''); f.querySelector('input').focus(); },
    verzeichnis: function () { var s = $('suchfeld'); if (!s) return; s.value = $('filter').value; s.focus(); s.dispatchEvent(new Event('input', { bubbles: true })); },
    anderer: function () { var w = document.querySelector('[data-ff-anderer]'); if (w) { w.hidden = !w.hidden; if (!w.hidden) w.querySelector('input').focus(); } },
    speichern: function (b) { notizSpeichern('', b); }
  };
  // Kein Link verlässt dieses Fenster (sonst endete das Gespräch): auch die der Patientenkarte, z. B. „Übersicht“, öffnen einen eigenen Tab.
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href]');
    if (a && (a.getAttribute('href') || '').charAt(0) !== '#') { a.target = '_blank'; a.rel = 'noopener'; }
  }, true);
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('button'); if (!b) return;
    var was = b.getAttribute('data-ff'); if (was && TUN[was]) { TUN[was](b); return; }
    if (b.hasAttribute('data-ff-taste')) { var g = rueck || akt; if (g && g.angenommen) g.s.sendDTMF(b.getAttribute('data-ff-taste'), { transportType: 'RFC2833' }); return; }
    if (b.hasAttribute('data-ff-ruf')) { anrufen(b.getAttribute('data-ff-ruf')); return; }
    if (b.hasAttribute('data-ff-rid')) { karteLaden(kontext, { rid: parseInt(b.getAttribute('data-ff-rid'), 10) }); return; }
    if (b.hasAttribute('data-ff-dazu')) notizSpeichern(b.getAttribute('data-ff-dazu'), b);
  });
  $('waehlen').addEventListener('submit', function (e) { e.preventDefault(); anrufen(this.elements.nummer.value); });

  // ---- Anzeige ---------------------------------------------------------------------------------------------------------------
  function dauer(g) { var s = Math.max(0, Math.floor((Date.now() - g.start) / 1000)); return ('0' + Math.floor(s / 60)).slice(-2) + ':' + ('0' + s % 60).slice(-2); }
  function anzeigeName(g) { return !angemeldet ? 'Anruf' : (g.name || (g.nummer ? g.nummer : 'Nummer unterdrückt')); }
  function lage(g) { return !g.angenommen ? (g.richtung === 'ein' ? (g.nimmtAn ? 'Wird verbunden …' : 'Es klingelt') : (g.klingeltDrueben ? 'Es klingelt dort' : 'Wird gewählt …')) : (g.haelt ? 'Gehalten ' : 'Im Gespräch ') + dauer(g); }
  function anzeigen() {
    var g = akt, art = !g ? '' : (g.angenommen ? 'gespraech' : (g.richtung === 'ein' ? 'klingelt' : 'waehlt'));
    zeig($('anruf'), !!g); zeig($('ruhe'), !g);
    $('anruf').classList.toggle('klingelt', art === 'klingelt'); $('anruf').classList.toggle('gehalten', !!(g && g.haelt));
    document.querySelectorAll('[data-ff-knoepfe]').forEach(function (k) { zeig(k, k.getAttribute('data-ff-knoepfe') === art); });
    if (g) {
      schreib($('lage'), lage(g)); schreib($('name'), anzeigeName(g)); schreib($('nummer'), angemeldet && g.name && !g.probe ? g.nummer : (g.probe ? 'Sprechen Sie – Sie hören sich selbst.' : ''));
      var v = rueck || g;
      knopf('stumm').forEach(function (b) { if (b.getAttribute('aria-pressed') !== String(v.stumm)) { b.setAttribute('aria-pressed', String(v.stumm)); b.querySelector('.ff-kreis').replaceChildren(document.querySelector('[data-ff-sym="' + (v.stumm ? 'mikrofon-aus' : 'mikrofon') + '"]').content.cloneNode(true)); schreib(b.querySelector('.ff-wort'), v.stumm ? 'Stumm an' : 'Stumm'); } });
      knopf('halten').forEach(function (b) { b.setAttribute('aria-pressed', String(!!g.haelt)); b.disabled = !!rueck; schreib(b.querySelector('.ff-wort'), g.haelt ? 'Zurückholen' : 'Halten'); });
      knopf('weiter').forEach(function (b) { b.disabled = !!rueck || !!g.probe; });
    }
    if (TISCH) {      // „Annehmen“ nur, wo die Probe geklappt hat
      knopf('annehmen').forEach(function (b) { zeig(b, tischAn); }); zeig($('abheben'), art === 'klingelt' && !tischAn); zeig($('einrichten'), !tischAn);
    }
    else knopf('annehmen').forEach(function (b) { b.disabled = !!(g && g.nimmtAn); });
    zeig($('rueckfrage'), !!rueck);
    if (rueck) { schreib($('rf-name'), rueck.name || rueck.nummer); schreib($('rf-lage'), rueck.angenommen ? 'spricht mit Ihnen' : 'wird angerufen …'); knopf('verbinden').forEach(function (b) { b.disabled = !rueck.angenommen; }); }
    zeig($('zweiter'), !!zweiter); if (zweiter) schreib($('zw-name'), anzeigeName(zweiter));
    zeig($('gehalten'), !!gehalten); if (gehalten) schreib($('gh-name'), anzeigeName(gehalten));
    document.body.setAttribute('data-lage', g && g.haelt ? 'gehalten' : art);
    document.title = art === 'klingelt' ? 'Anruf! – Telefon' : (art === 'gespraech' ? 'Im Gespräch – Telefon' : 'Telefon');
  }
  setInterval(function () { if (akt && akt.angenommen) schreib($('lage'), lage(akt)); }, 1000);

  // ---- Patient, Anliegen, Notiz ------------------------------------------------------------------------------------------------
  var kontext = null;
  function karteFuer(g) {
    if (g.probe || intern(g.nummer) || !$('rechts') || !$('rechts').children.length) return;
    if (kontext === g) return;
    entwurfRetten(); kontext = g; zeig($('rechts'), angemeldet);
    if ($('karte')) $('karte').replaceChildren();
    karteLaden(g, {});
  }
  function karteLaden(g, wahl) {
    if (!g || !$('karte')) return;
    post('karte', { nummer: g.nummer, rid: wahl.rid || 0, patient: wahl.patient || '' }).then(function (d) {
      if (kontext !== g || !angemeldet) return;
      g.rid = wahl.rid || 0; g.patient = d.patient || wahl.patient || '';
      if (d.name) g.name = d.name;
      $('karte').innerHTML = d.html;                 // HTML vom eigenen Server, dort geschützt ausgegeben
      if ($('filter')) filterBinden($('filter'));
      var f = $('suchfeld');
      if (f && window.Praxisherz && Praxisherz.telefonbuchSuche) Praxisherz.telefonbuchSuche(f, { waehlen: function (t) { if (t.nummer) karteLaden(g, { patient: String(t.nummer) }); } });
      anzeigen();
    }).catch(function (e) { if (kontext === g && angemeldet) { var p = document.createElement('p'); p.className = 'error'; p.textContent = e.message; $('karte').replaceChildren(p); } });
  }
  // ---- Liste „Wer ruft an?“ filtern (gleiche Regeln wie im Fenster „Anruf“ des Agenten: anrufliste.go, symbol-linux.py, symbol-macos.js) ----
  function norm(t) { return String(t || '').toLowerCase().replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss').normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
  /** Passt jedes Wort? Buchstaben: Teil des Namens; Ziffern: Geburtsdatum (4.5.61, 04.05., 1961, 61). */
  function passt(name, geburt, suche) {
    var n = norm(name), d = /^(\d\d)\.(\d\d)\.(\d{4})$/.exec(geburt || '');
    return norm(suche).split(/[\s,;]+/).filter(Boolean).every(function (w) {
      if (!/^[\d.]+$/.test(w)) return n.indexOf(w) >= 0;
      if (!d) return false;
      if (/^\d{8}$/.test(w)) return w === d[1] + d[2] + d[3];
      if (w.indexOf('.') < 0) return d[3].indexOf(w) === 0 || (w.length === 2 && d[3].slice(2) === w) || (w.length < 3 && Number(w) === Number(d[1]));
      var t = w.split('.');
      return Number(t[0]) === Number(d[1]) && (!t[1] || Number(t[1]) === Number(d[2]) || (t.length === 2 && d[2].indexOf(t[1]) === 0)) && (!t[2] || d[3].indexOf(t[2]) === 0 || d[3].slice(2) === t[2]);
    });
  }
  function filterZeilen() { return Array.from(document.querySelectorAll('#ff-namen li:not([hidden]) .ff-patient')); }
  function gewaehlteZeile(b) { document.querySelectorAll('#ff-namen .ff-patient').forEach(function (x) { x.classList.toggle('gewaehlt', x === b); }); if (b) b.scrollIntoView({ block: 'nearest' }); }
  function filtern(t) {
    document.querySelectorAll('#ff-namen li').forEach(function (li) { li.hidden = !passt(li.querySelector('strong').textContent, li.querySelector('span').textContent.replace('geb. ', ''), t); });
    var z = filterZeilen(); zeig($('niemand'), !z.length); gewaehlteZeile(z[0] || null);
  }
  function filterBinden(f) {
    f.addEventListener('input', function () { filtern(f.value); });
    f.addEventListener('keydown', function (e) {
      var z = filterZeilen(), i = z.findIndex(function (x) { return x.classList.contains('gewaehlt'); });
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); gewaehlteZeile(z[Math.max(0, Math.min(z.length - 1, i + (e.key === 'ArrowDown' ? 1 : -1)))] || null); }
      else if (e.key === 'Enter' && z[i]) { e.preventDefault(); z[i].click(); }
    });
  }
  function notizDaten(g) { var a = document.querySelector('[name="ff-art"]:checked'); return { text: $('notiz').value.trim(), art: a ? a.value : 'sonstiges', nummer: g ? g.nummer : '', rid: (g && g.rid) || 0, patient: (g && g.patient) || '' }; }
  function notizMeldung(t, err) { var m = $('meldung'); m.classList.toggle('err', !!err); schreib(m, t); zeig(m, !!t); }
  function notizSpeichern(id, b) {
    var d = notizDaten(kontext); if (!d.text) { notizMeldung('Bitte zuerst eine kurze Notiz schreiben.', true); $('notiz').focus(); return; }
    d.anliegen = id; b.disabled = true;
    post('notiz', d).then(function (r) { $('notiz').value = ''; notizMeldung(r.meldung); if (kontext) karteLaden(kontext, { rid: kontext.rid, patient: kontext.patient }); })
      .catch(function (e) { notizMeldung(e.message, true); }).then(function () { b.disabled = false; });
  }
  /** Beim nächsten Gespräch gehört eine ungespeicherte Notiz weiter zum vorigen Anrufer. */
  function entwurfRetten() {
    if (!$('notiz')) return;
    notizMeldung('');
    if ($('notiz').value.trim() && kontext) {
      var d = notizDaten(kontext);
      hinweis('entwurf', 'Die Notiz zu ' + anzeigeName(kontext) + ' ist noch nicht gespeichert.', '', [
        ['Als Anliegen speichern', function () { post('notiz', d).then(function () { hinweisWeg('entwurf'); hinweisKurz('Als Anliegen gespeichert.'); }).catch(function (e) { hinweisKurz(e.message); }); }],
        ['Verwerfen', function () { hinweisWeg('entwurf'); }, true]]);
    }
    $('notiz').value = ''; var s = document.querySelector('[name="ff-art"][value="sonstiges"]'); if (s) s.checked = true;
  }

  // ---- Letzte Anrufer, Warteschlange ---------------------------------------------------------------------------------------------
  function letzteLaden() { var l = $('letzte'); if (!l || abgegeben || akt) return; post('letzte', {}, true).then(function (d) { l.innerHTML = d.html; }).catch(function (e) { if (!angemeldet) l.replaceChildren(); else schreib(l, e.message); }); }
  setInterval(function () { if (!angemeldet) markeHolen(true); else if (!document.hidden) letzteLaden(); }, 30000);
  function schlangeLaden() { var s = $('schlange'); if (s) post('schlange', {}, true).then(function (d) { s.checked = d.an; }).catch(function () {}); }
  if ($('schlange')) $('schlange').addEventListener('change', function () { var s = this; post('schlange', { an: s.checked }).then(function (d) { hinweisKurz(d.meldung); }).catch(function (e) { s.checked = !s.checked; hinweisKurz(e.message); }); });

  // ---- Ein Fenster je Rechner; Schließen -------------------------------------------------------------------------------------------
  function abgeben() {
    abgegeben = true; weggeben = false; zug = null; klingelnAus(); if (ua) ua.stop(); ua = null; lokalAus(); standSetzen('fremd');
    hinweis('fremd', 'Das Telefon ist in einem anderen Fenster offen. Ein laufendes Gespräch bleibt dort, neue Anrufe kommen nach dem Übernehmen hier an.', '',
      [['Hier übernehmen', function () { abgegeben = false; hinweisWeg('fremd'); if (lockDa) anmelden(true); else start({ steal: true }); }]]);
  }
  /** Ist das andere Fenster inzwischen zu (auch nach einem Absturz des Browsers), übernimmt dieses von selbst – sonst klingelte es nirgends mehr. */
  function nachsehen() {
    if (!abgegeben || !angemeldet) return;
    var weiter = function () { if (!abgegeben) return; abgegeben = false; hinweisWeg('fremd'); anmelden(); };
    var frei = function () { post('zugang', { fenster: ID, vorher: vorher }, true).then(function (z) { if (!z.belegt) weiter(); }).catch(function () {}); };
    if (lockDa || !navigator.locks) { frei(); return; }
    navigator.locks.request('ph-telefonfenster', { ifAvailable: true }, function (lock) {
      if (!lock || !abgegeben) return null;                 // noch in einem anderen Tab dieses Browsers offen
      lockDa = true; frei();
      return new Promise(function () {});
    }).catch(function () { lockDa = false; verdraengt(); });
  }
  /** Ein anderes Fenster hat übernommen: hier abmelden, ein laufendes Gespräch aber zu Ende führen lassen. */
  function verdraengt() {
    if (abgegeben || weggeben) return;
    if (!gespraeche().length) { abgeben(); return; }
    weggeben = true; if (ua) ua.unregister(); standSetzen('fremd');
    hinweis('fremd', 'Neue Anrufe kommen jetzt in einem anderen Fenster an. Dieses Gespräch können Sie hier zu Ende führen.', '');
  }
  /** Lebenszeichen: hält das Fenster als offen fest und merkt, wenn ein anderer Browser übernommen hat oder niemand mehr angemeldet ist. */
  function lebt() { if (abgegeben || weggeben || !zug) return; post('da', { fenster: ID }, true).then(function (d) { if (!d.gilt) verdraengt(); }).catch(function () {}); }
  function start(wie, zweiterVersuch) {
    if (!navigator.locks) { lockDa = true; anmelden(); return; }
    navigator.locks.request('ph-telefonfenster', wie, function (lock) {
      if (!lock) { if (zweiterVersuch) abgeben(); else setTimeout(function () { start(wie, true); }, 600); return null; }   // beim Neuladen gibt die alte Seite die Sperre kurz darauf frei
      lockDa = true; anmelden(!!wie.steal);
      return new Promise(function () {});
    }).catch(function () { lockDa = false; verdraengt(); });
  }
  window.addEventListener('beforeunload', function (e) { if (abgegeben || !ua || (stand !== 'bereit' && !gespraeche().length)) return; e.preventDefault(); e.returnValue = ''; });
  window.addEventListener('pagehide', function () {
    // Auflegen, sonst hinge der andere eine halbe Minute in einer stummen Leitung
    if (gespraeche().some(function (g) { return g.angenommen; })) sitz('ph-ff-lief', '1');
    gespraeche().concat(zweiter || []).forEach(function (g) { if (g.s && !g.s.isEnded()) g.s.terminate(); });
    if (abgegeben || weggeben || !zug) return;
    navigator.sendBeacon(basis + '/ws/zu', ID);         // geht auch, wenn inzwischen niemand mehr angemeldet ist
  });
  window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });

  // ---- Platz mit Tischtelefon: Stand alle zwei Sekunden vom Server, Knöpfe schalten das Telefon ---------------------------------------
  var tischUhr = 0, tischNr = 0, tischWeg = 0, tischAn = document.body.getAttribute('data-tisch') === '1';
  function tischGespraech(g, sekunden) { g.angenommen = true; g.start = Date.now() - sekunden * 1000; meldenAus(); karteFuer(g); }
  function tischZeigen(d) {
    standSetzen(d.laeuft && d.da ? 'bereit' : 'weg'); tischWeg = 0;
    tischAn = !!d.annehmen;
    var a = d.anrufe[0] || null, z = d.anrufe[1] || null;
    if (a && akt && akt.kennung === a.kennung) {
      if (a.lage === 'gespraech' && !akt.angenommen) tischGespraech(akt, 0);
    } else {
      if (akt) { meldenAus(); setTimeout(letzteLaden, 1500); }
      akt = null;
      if (a) {
        akt = neu(null, a.richtung, a.nummer, a.name); akt.kennung = a.kennung;
        if (a.lage === 'gespraech') tischGespraech(akt, a.sekunden);
        else if (a.richtung === 'aus') karteFuer(akt);
        else melden();
      }
    }
    zweiter = z ? Object.assign(neu(null, z.richtung, z.nummer, z.name), { kennung: z.kennung }) : null;
    anzeigen();
  }
  function tischHolen(daten, knopfe) {
    var nr = ++tischNr; clearTimeout(tischUhr);
    return post('tisch', daten || {}, !daten).then(function (d) { if (nr === tischNr) tischZeigen(d); }, function (e) {
      if (daten) { hinweisKurz(e.message); return; }
      standSetzen(angemeldet ? 'weg' : 'ohne');
      // Ohne Auskunft vom Server keinen Anruf stehen lassen, der längst vorbei sein kann
      if (!angemeldet || ++tischWeg > 2) { meldenAus(); akt = zweiter = null; anzeigen(); }
    }).then(function () {
      (knopfe || []).forEach(function (b) { b.disabled = false; });
      if (nr === tischNr) tischUhr = setTimeout(function () { tischHolen(); }, daten ? 400 : 2000);
    });
  }
  function tischTun(was, g) {
    if (!g) return;
    var k = Array.from(document.querySelectorAll('.ff-anruf button, .ff-zweiter button')); k.forEach(function (b) { b.disabled = true; });
    tischHolen({ was: was, kennung: g.kennung }, k);
  }
  function tischWaehlen(nr) {
    if (akt) { meldenAnruf('Bitte zuerst das laufende Gespräch beenden.'); return; }
    post('waehlen', { nummer: nr }).then(function (d) { $('waehlen').reset(); hinweisKurz(d.meldung); tischHolen(); }).catch(function (e) { hinweisKurz(e.message); });
  }
  if (TISCH) {
    TUN.annehmen = function () { tischTun('annehmen', akt); };
    TUN.ablehnen = function () { tischTun('ablehnen', akt); };
    TUN.auflegen = function () { tischTun('auflegen', akt); };
    TUN['zw-ablehnen'] = function () { tischTun('ablehnen', zweiter); };
    standSetzen('los'); anzeigen(); tischHolen(); schlangeLaden(); letzteLaden();
    return;
  }

  anzeigen();
  if (!navigator.mediaDevices || !window.RTCPeerConnection) { hinweis('browser', 'Dieser Browser kann nicht telefonieren. Bitte Chrome, Edge, Firefox oder Safari verwenden.', 'err'); return; }
  geraeteLaden().then(function (l) {
    auswahlFuellen();
    // Namen der Geräte gibt es erst nach der Erlaubnis; davor lässt sich auch nichts Fehlendes erkennen
    var erlaubt = l.some(function (d) { return d.kind === 'audioinput' && d.label; });
    if (!erlaubt) hinweis('mikrofon', 'Zum Telefonieren braucht dieses Fenster das Mikrofon.', '', [['Mikrofon erlauben', function () { erlauben().then(function () { if (!ton.geprueft && !hinweise.mikrofon) tonAuf(true); }); }]]);
    else { fehlendes(); if (!ton.geprueft) hinweis('pruefen', 'Neuer Rechner: Mikrofon und Headset einmal prüfen.', '', [['Prüfen', function () { tonAuf(true); }]]); }
  });
  if (lief) hinweis('lief', 'Das Gespräch wurde beim Neuladen beendet.', '', [['Verstanden', function () { hinweisWeg('lief'); }, true]]);
  setInterval(lebt, 15000); setInterval(nachsehen, 10000);
  start({ ifAvailable: true });
})();
