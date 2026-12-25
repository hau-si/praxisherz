/* Telefon im Praxisherz-Agent (ton.go): diese Seite läuft unsichtbar im Browser der Person und macht nur den Ton – SIP über den Agent (ws), Sprache über
 * WebRTC. Bedient wird sie allein vom Agent (Befehle über den Kanal „befehle“); nach jeder Änderung meldet sie ihren Stand. Gleiche Regeln wie das
 * Telefonfenster (modules/telefon/public/assets/fenster.js). Nichts wird gespeichert, nichts ins Protokoll geschrieben.
 * Bricht der Kanal zum Agent ab, legt sie auf und ist danach leer: Der Agent startet dann eine neue Seite unter neuer Adresse. */
(function () {
  'use strict';
  var audio = document.getElementById('audio'), klingel = document.getElementById('klingel');
  var aus = false, ua = null, zug = null, fehler = '', lokal = null;
  var akt = null, rueck = null, waehlt = false;      // Gespräch | Rückfrage beim Verbinden

  // ---- Agent ----
  function post(was, daten) { return fetch(was, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(daten || {}), cache: 'no-store' }); }
  var meldung = '', eilig = 0;
  function melden(immer) {
    if (aus) return;
    clearTimeout(eilig);
    eilig = setTimeout(function () {
      var g = akt, d = { angemeldet: !!(ua && ua.isRegistered()), fehler: fehler, text: meldung, mik: namen('audioinput'), hoer: namen('audiooutput'), fehlt: fehlt(),
        lage: !g ? 'bereit' : g.angenommen ? 'gespraech' : g.richtung === 'ein' ? 'klingelt' : 'waehlt',
        gespraech: g ? { id: g.id, richtung: g.richtung, nummer: g.nummer, name: g.name, seit: g.start, stumm: (rueck || g).stumm, gehalten: g.haelt, annehmend: g.nimmtAn, rueckfrage: !rueck ? '' : rueck.angenommen ? 'gespraech' : 'waehlt', getrennt: getrennt, rueckfrage_name: rueck ? rueck.name || rueck.nummer : '' } : null };
      post('stand', d).catch(function () {});
    }, immer ? 0 : 20);
  }
  function sagen(t) { meldung = t; melden(); setTimeout(function () { if (meldung === t) { meldung = ''; melden(); } }, 8000); }
  function schluss() {
    if (aus) return;
    aus = true;
    try { if (kanal) kanal.close(); } catch (e) { /* schon zu */ }
    klingelnAus();
    [akt, rueck].forEach(function (g) { if (g) try { g.s.terminate(); } catch (e) { /* schon beendet */ } });
    lokalAus();
    try { if (ua) ua.stop(); } catch (e) { /* schon aus */ }
    setTimeout(function () { location.replace('about:blank'); }, 700);     // Auflegen und Abmelden gehen noch hinaus
  }

  // ---- Töne ----
  var ctx = null, muster = null;
  function tonfolge(folge, laut) {
    if (!ctx) ctx = new AudioContext();
    if (ctx.state === 'suspended') ctx.resume().catch(function () {});
    var c = ctx, ziel = c.createMediaStreamDestination(), g = c.createGain(), oszis = [], ende = false, uhr = 0, i = 0;
    g.gain.value = 0; g.connect(ziel);
    [0, 1].forEach(function () { var o = c.createOscillator(); o.connect(g); o.start(); oszis.push(o); });
    (function weiter() {
      if (ende) return;
      var f = folge[i++ % folge.length], t = c.currentTime;
      oszis[0].frequency.setValueAtTime(f[0], t); oszis[1].frequency.setValueAtTime(f[1], t);
      g.gain.setTargetAtTime(laut, t, 0.01); g.gain.setTargetAtTime(0, t + f[2], 0.02);
      uhr = setTimeout(weiter, (f[2] + f[3]) * 1000);
    })();
    return { strom: ziel.stream, stop: function () { ende = true; clearTimeout(uhr); oszis.forEach(function (o) { try { o.stop(); } catch (e) { /* schon aus */ } }); } };
  }
  var KLINGELN = [[660, 880, 0.35, 0.08], [550, 733, 0.35, 0.08], [660, 880, 0.35, 1.8]], FREI = [[425, 425, 1, 4]];
  function klingelnAn() { if (muster) return; muster = tonfolge(KLINGELN, 0.22); klingel.srcObject = muster.strom; klingel.play().catch(function () {}); }
  function klingelnAus() { if (!muster) return; muster.stop(); muster = null; klingel.pause(); klingel.srcObject = null; }

  // ---- Geräte (gleiche Regeln wie das Telefonfenster): gewählt nach Namen, leer = Standardgerät des Systems. Die Wahl merkt der Agent. ----
  var ART = { mik: 'audioinput', hoer: 'audiooutput', kling: 'audiooutput' }, wahl = { mik: '', hoer: '', kling: '' };
  var liste = [], laufAus = null, getrennt = false, ueberSystem = false;     // laufAus: worüber das Gespräch wirklich läuft
  function echt(d) { return d.deviceId && d.deviceId !== 'default' && d.deviceId !== 'communications'; }
  function laden() { return navigator.mediaDevices.enumerateDevices().then(function (l) { liste = l; }).catch(function () {}); }
  function namen(art) { return liste.filter(function (d) { return d.kind === art && echt(d) && d.label; }).map(function (d) { return d.label; }).filter(function (n, i, l) { return l.indexOf(n) === i; }); }
  /** Kennung des gewählten Geräts; '' = keines gewählt (System), null = gewählt, aber nicht angesteckt. */
  function gefunden(was) {
    if (!wahl[was]) return '';
    var d = liste.find(function (x) { return x.kind === ART[was] && echt(x) && x.label === wahl[was]; });
    return d ? d.deviceId : null;
  }
  function fehlt() { return ['mik', 'hoer', 'kling'].filter(function (was) { return gefunden(was) === null; }).map(function (was) { return wahl[was]; }).filter(function (n, i, l) { return l.indexOf(n) === i; }); }
  function ausgang(el, was) {
    var id = gefunden(was) || '';
    return el.sinkId === id ? Promise.resolve() : el.setSinkId(id).catch(function () { return el.setSinkId('').catch(function () {}); });
  }
  function ausgaenge() { return Promise.all([ausgang(audio, 'hoer'), ausgang(klingel, 'kling')]); }
  function laufMerken() {
    if (ueberSystem || getrennt) return;             // das abgezogene Headset bleibt gemerkt, damit es nach dem Einstecken von selbst wieder gilt
    var id = gefunden('hoer') || 'default', d = liste.find(function (x) { return x.kind === 'audiooutput' && x.deviceId === id; });
    laufAus = d ? { id: d.deviceId, gruppe: d.groupId } : null;
  }
  function laufDa() {
    if (!laufAus || (!laufAus.gruppe && laufAus.id === 'default')) return true;
    return liste.some(function (x) { return x.kind === 'audiooutput' && echt(x) && (x.deviceId === laufAus.id || (laufAus.gruppe && x.groupId === laufAus.gruppe)); });
  }

  // ---- Mikrofon: nur während eines Gesprächs offen ----
  function lokalAus() { if (lokal) lokal.getTracks().forEach(function (t) { t.onended = null; t.stop(); }); lokal = null; }
  function mikrofonHolen() {
    var id = ueberSystem ? '' : gefunden('mik'), mit = { echoCancellation: true, noiseSuppression: true, autoGainControl: true };
    var holen = function (ton) { return navigator.mediaDevices.getUserMedia({ audio: ton, video: false }); };
    return (id ? holen(Object.assign({ deviceId: { exact: id } }, mit)).catch(function (e) { if (e.name === 'NotAllowedError' || e.name === 'SecurityError') throw e; return holen(mit); }) : holen(mit)).then(function (s) {
      lokalAus(); lokal = s; fehler = '';
      s.getAudioTracks()[0].onended = geaendert;
      return s;
    }, function (e) {
      fehler = e && (e.name === 'NotAllowedError' || e.name === 'SecurityError') ? 'mikrofon_gesperrt' : 'mikrofon_fehlt'; melden(); throw e;
    });
  }
  function mikrofonDa() { var t = lokal && lokal.getAudioTracks()[0]; return t && t.readyState === 'live' ? Promise.resolve(lokal) : mikrofonHolen(); }
  function mikrofonAus() { if (!akt && !rueck) lokalAus(); }
  function sender(g) { var pc = g && g.s.connection; return pc && pc.getSenders()[0]; }
  /** Bis jemand auf „Headset getrennt“ antwortet, hört auch der Anrufer nichts aus dem Raum. */
  function sprechen() { [akt, rueck].forEach(function (g) { var x = sender(g); if (x && x.track) x.track.enabled = !(getrennt || g.stumm || g.haelt); }); }
  function still() { if (getrennt) sprechen(); }       // JsSIP schaltet das Mikrofon bei jedem Aushandeln selbst wieder ein
  /** Mikrofon im laufenden Gespräch tauschen, ohne es zu unterbrechen. */
  function mikrofonTauschen() {
    return mikrofonHolen().then(function (s) {
      return Promise.all([akt, rueck].map(function (g) {
        var x = sender(g); if (!x) return null;
        var neu = s.getAudioTracks()[0].clone(), alt = x.track; neu.enabled = !(getrennt || g.stumm || g.haelt);
        return x.replaceTrack(neu).then(function () { if (alt) alt.stop(); sprechen(); });
      }));
    }).catch(function () {});
  }
  function hoerbar() { audio.muted = false; sprechen(); hoeren(); }
  /** Headset an- oder abgesteckt. */
  function geaendert() {
    var laeuft = function () { return akt && (akt.angenommen || akt.richtung === 'aus'); };       // auch schon beim Wählen: sonst käme die Antwort laut aus dem Raum
    if (laeuft() && !ueberSystem) audio.muted = true;       // sofort still: der Browser springt beim Abziehen sonst selbst auf den Lautsprecher
    return laden().then(function () {
      if (!laeuft()) { ruhe(); return ausgaenge(); }
      if (ueberSystem ? gefunden('hoer') === null || !laufDa() : !laufDa()) {
        if (!ueberSystem) { getrennt = true; sprechen(); return null; }
        var m = lokal && lokal.getAudioTracks()[0];
        return m && m.readyState === 'live' ? null : mikrofonTauschen();
      }
      getrennt = ueberSystem = false;                        // Gerät ist (wieder) da: von selbst zurück
      var t = lokal && lokal.getAudioTracks()[0], soll = gefunden('mik'), ist = t && t.getSettings ? t.getSettings().deviceId : '';
      return Promise.all([ausgaenge(), !t || t.readyState !== 'live' || (soll && ist !== soll) ? mikrofonTauschen() : null]).then(function () { laufMerken(); if (!getrennt) hoerbar(); });
    }).then(function () { melden(); });
  }
  function ruhe() { getrennt = ueberSystem = false; laufAus = null; audio.muted = false; }
  /** „Über Lautsprecher weiter“ */
  function weiter() {
    if (!getrennt) return;
    ueberSystem = true; getrennt = false;
    mikrofonTauschen().then(function () { return audio.setSinkId(''); }).catch(function () {}).then(function () { if (!getrennt) hoerbar(); melden(); });
  }
  /** Wahl im Fenster des Agents. Einen angesteckten Lautsprecher zu wählen ist auch die Antwort auf „Headset getrennt“. */
  function waehlen(w) {
    var alt = wahl, frei = getrennt && w.hoer !== alt.hoer; wahl = w;
    if (frei && gefunden('hoer') !== null) getrennt = false;
    ueberSystem = false;
    ausgaenge().then(function () {
      laufMerken();
      var t = lokal && lokal.getAudioTracks()[0];
      return (akt || rueck) && (w.mik !== alt.mik || !t || t.readyState !== 'live') ? mikrofonTauschen() : null;
    }).then(function () { if (!getrennt) hoerbar(); melden(); });
  }
  navigator.mediaDevices.addEventListener('devicechange', geaendert);

  // ---- Telefon ----
  var OPT = { pcConfig: { iceServers: [], bundlePolicy: 'max-bundle' }, rtcOfferConstraints: { offerToReceiveAudio: true, offerToReceiveVideo: false } };
  var abgelehnt = 0, nochmal = 0;
  function sip(nr) { return new JsSIP.URI('sip', nr, '127.0.0.1').toString(); }
  function strom() { return new MediaStream([lokal.getAudioTracks()[0].clone()]); }
  function id() { return Array.from(crypto.getRandomValues(new Uint8Array(8)), function (b) { return ('0' + b.toString(16)).slice(-2); }).join(''); }
  function neu(s, richtung, nummer, name) { return { id: id(), s: s, richtung: richtung, nummer: nummer, name: name || '', angenommen: false, nimmtAn: false, start: 0, stumm: false, haelt: false, strom: null, frei: null }; }
  function anmelden(z) {
    zug = z;
    var u = ua = new JsSIP.UA({
      sockets: [new JsSIP.WebSocketInterface('ws://' + location.host + location.pathname + 'ws')], uri: 'sip:' + z.nummer + '@127.0.0.1', authorization_user: z.nummer, password: z.passwort,
      display_name: '', register: true, register_expires: 60, session_timers: false, connection_recovery_min_interval: 2, connection_recovery_max_interval: 15, user_agent: 'Praxisherz'
    });
    z.passwort = '';
    ua.on('registered', function () { abgelehnt = 0; if (fehler === 'verbindung' || fehler === 'anmeldung') fehler = ''; if (akt) auffrischen(5); melden(); });
    ua.on('unregistered', melden);
    ua.on('registrationFailed', function () {
      fehler = 'anmeldung'; melden(); clearTimeout(nochmal);
      nochmal = setTimeout(function () { if (!aus && ua.isConnected()) ua.register(); }, Math.min(30, Math.pow(2, Math.min(5, ++abgelehnt))) * 1000);
    });
    ua.on('disconnected', function () { if (!aus) { fehler = 'verbindung'; melden(); } });
    ua.on('newRTCSession', function (d) { if (d.originator === 'remote') ankommend(d.session, d.request); });
    ua.start();
  }
  function auffrischen(mal) { var g = akt; if (!g || !g.angenommen || g.s.isEnded()) return; if (!g.s.renegotiate({ useUpdate: false }) && mal > 0) setTimeout(function () { auffrischen(mal - 1); }, 2000); still(); }
  function hoeren() {
    var g = rueck || akt, s = g ? g.strom || (g.frei && g.frei.strom) || null : null;
    if (audio.srcObject !== s) audio.srcObject = s;
    if (s) audio.play().catch(function () {});
  }
  function freiAus(g) { if (g.frei) { g.frei.stop(); g.frei = null; } }
  function binden(g) {
    var da = false, eis = 0, spur = function (pc) { if (da || !pc) return; da = true; pc.addEventListener('track', function (e) { g.strom = e.streams[0] || new MediaStream([e.track]); freiAus(g); hoeren(); }); };
    spur(g.s.connection);
    g.s.on('peerconnection', function (d) { spur(d.peerconnection); });
    g.s.on('icecandidate', function (d) { clearTimeout(eis); eis = setTimeout(d.ready, 500); });
    g.s.on('progress', function () { if (g.richtung === 'aus' && !g.strom && !g.frei) { g.frei = tonfolge(FREI, 0.08); hoeren(); } });
    g.s.on('confirmed', function () { if (g.angenommen) return; g.angenommen = true; g.start = Math.floor(Date.now() / 1000); freiAus(g); laufMerken(); still(); melden(); });
    g.s.on('unhold', still); g.s.on('unmuted', still);
    g.s.on('ended', function (d) { ende(g, d); }); g.s.on('failed', function (d) { ende(g, d); });
  }
  function grund(g, d) {
    var u = d && d.cause; if (g.richtung !== 'aus' || g.angenommen || u === 'Canceled') return '';
    return { Busy: 'Besetzt', 'No Answer': 'Niemand hebt ab', Unavailable: 'Nicht erreichbar', 'Not Found': 'Nummer nicht möglich', Rejected: 'Abgelehnt' }[u] || 'Der Anruf kam nicht zustande.';
  }
  function ende(g, d) {
    freiAus(g);
    if (g.s.connection) g.s.connection.getSenders().forEach(function (x) { if (x.track) x.track.stop(); });
    if (g === rueck) { rueck = null; var w = grund(g, d); if (akt && !akt.uebergeben) { if (w) sagen((g.name || g.nummer) + ': ' + w); fortsetzen(akt); } }
    else if (g === akt) {
      klingelnAus(); akt = null; waehlt = false;
      if (rueck) { akt = rueck; rueck = null; }      // Anrufer hat aufgelegt, während angekündigt wurde
      if (grund(g, d)) sagen(grund(g, d));
    }
    if (!akt) ruhe();
    hoeren(); mikrofonAus(); melden();
  }
  function halten(g) { return new Promise(function (ok) { if (g.haelt || g.s.isEnded()) { ok(); return; } g.haelt = true; g.s.once('ended', ok); if (!g.s.hold({ useUpdate: false }, ok)) { g.haelt = false; ok(); } }); }
  function fortsetzen(g) { if (!g.haelt) return; g.haelt = false; g.s.unhold({ useUpdate: false }); hoeren(); }
  function ankommend(s, req) {
    if (akt || rueck || waehlt) { s.terminate({ status_code: 486 }); return; }
    var wer = s.remote_identity, nr = String((wer.uri && wer.uri.user) || '').replace(/[\s()\/.-]/g, ''), name = wer.display_name || '';
    if (!/^\+?\d+$/.test(nr)) nr = '';
    if (name === nr || /^anonymous$/i.test(name)) name = '';
    akt = neu(s, 'ein', nr, name.slice(0, 80)); binden(akt);
    // Von selbst annehmen nur, was jemand an diesem Rechner in Praxisherz gewählt hat (Kopf der eigenen Anlage; Anrufe::telLink lehnt andere Wege ab)
    if (/answer-after\s*=\s*0/i.test(String(req.getHeader('Alert-Info') || '') + String(req.getHeader('Call-Info') || ''))) { akt.richtung = 'aus'; annehmen(akt); return; }
    klingelnAn(); melden();
  }
  function annehmen(g) {
    if (g.nimmtAn) return;
    g.nimmtAn = true; klingelnAus(); melden();
    mikrofonDa().then(function () { if (!g.s.isEnded()) g.s.answer(Object.assign({ mediaStream: strom() }, OPT)); }).catch(function () { g.nimmtAn = false; if (g === akt && !g.s.isEnded() && g.richtung === 'ein') klingelnAn(); melden(); });
  }
  function rufen(nr, name) {
    if (akt || waehlt) { sagen('Bitte zuerst das laufende Gespräch beenden.'); return; }
    if (!ua || !ua.isRegistered()) { sagen('Das Telefon ist gerade nicht verbunden.'); return; }
    waehlt = true;
    mikrofonDa().then(function () {
      waehlt = false;
      if (akt || aus) return;
      akt = neu(ua.call(sip(nr), Object.assign({ mediaStream: strom() }, OPT)), 'aus', nr, name); binden(akt); laufMerken(); hoeren(); melden();
    }).catch(function () { waehlt = false; melden(); });
  }
  function uebergeben(nr, ersetzt) {
    var g = akt; if (!g || g.uebergeben) return;
    g.uebergeben = true;
    var fertig = function () { sagen('Weiterverbunden.'); setTimeout(function () { [g, ersetzt].forEach(function (x) { if (x && !x.s.isEnded()) x.s.terminate(); }); }, 2000); };
    var schief = function () { g.uebergeben = false; sagen('Weiterverbinden hat nicht geklappt.'); if (!ersetzt && akt === g) fortsetzen(g); melden(); };
    g.s.refer(sip(nr), Object.assign({ eventHandlers: { requestSucceeded: function () { if (!ersetzt) fertig(); }, accepted: function () { if (ersetzt) fertig(); }, requestFailed: schief, failed: schief } }, ersetzt ? { replaces: ersetzt.s } : {}));
  }
  /** Befehl des Agents. Jeder nennt das Gespräch, das er meint: Ein später Klick trifft nie ein anderes. */
  function tun(b) {
    if (b.was === 'geraete') { waehlen(b.wahl); return; }
    if (b.was === 'ende') { schluss(); return; }
    if (b.was === 'waehlen') { rufen(b.nummer, b.name || ''); return; }
    var g = akt; if (!g || b.gespraech !== g.id) return;
    if (b.was === 'weiter') { weiter(); return; }
    if (b.was === 'annehmen') { if (!g.angenommen && g.richtung === 'ein') annehmen(g); }
    else if (b.was === 'ablehnen') { if (!g.angenommen) { klingelnAus(); g.s.terminate({ status_code: 486 }); } }
    else if (b.was === 'auflegen') { (rueck || g).s.terminate(); }
    else if (b.was === 'stumm') { var v = rueck || g; if (v.stumm !== b.an) { v.stumm = b.an; v.s[b.an ? 'mute' : 'unmute']({ audio: true, video: false }); } }
    else if (b.was === 'halten') { if (!rueck && g.angenommen && g.haelt !== b.an) { if (b.an) halten(g).then(function () { melden(); }); else fortsetzen(g); } }
    else if (b.was === 'taste') { if ((rueck || g).angenommen) (rueck || g).s.sendDTMF(b.taste, { transportType: 'RFC2833' }); }
    else if (b.was === 'verbinden' && g.angenommen) {
      if (b.wie === 'direkt' && !rueck) uebergeben(b.nummer, null);
      else if (b.wie === 'ankuendigen' && !rueck && !waehlt) {
        waehlt = true;
        halten(g).then(function () { waehlt = false; if (akt !== g || rueck || aus) return; rueck = neu(ua.call(sip(b.nummer), Object.assign({ mediaStream: strom() }, OPT)), 'aus', b.nummer, b.name || ''); binden(rueck); hoeren(); melden(); });
      }
      else if (b.wie === 'fertig' && rueck && rueck.angenommen) uebergeben(rueck.nummer, rueck);
      else if (b.wie === 'zurueck' && rueck) rueck.s.terminate();
    }
    still();
    melden();
  }

  var kanal = new EventSource('befehle');
  kanal.onmessage = function (e) { try { tun(JSON.parse(e.data)); } catch (x) { /* unbekannter Befehl */ } };
  kanal.onerror = schluss;                 // nie von selbst neu verbinden: unter der alten Adresse könnte ein anderes Programm antworten
  window.addEventListener('pagehide', schluss);
  setInterval(function () { melden(true); }, 5000);
  post('zugang').then(function (r) { return r.ok ? r.json() : Promise.reject(new Error('zugang')); }).then(function (z) {
    wahl = z.geraete || wahl;
    // Mikrofon einmal kurz öffnen: fehlt es oder ist es gesperrt, steht das gleich im Fenster und nicht erst beim ersten Anruf. Erst danach nennt der Browser die Geräte.
    mikrofonHolen().then(laden, laden).then(function () { mikrofonAus(); return ausgaenge(); }).then(function () { melden(); }).catch(function () {});
    anmelden(z);
  }).catch(schluss);
})();
