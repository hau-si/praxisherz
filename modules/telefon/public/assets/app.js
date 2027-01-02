// Modul Telefon. Rückfragen vor folgenreichen Knöpfen stellt core.js (data-frage am Formular, data-loeschen am Knopf).
// Eigene Wartemusik: Datei roh per fetch senden (Module haben keine Formular-Uploads), danach Seite neu laden.
(() => {
  const los = document.getElementById('wm-los');
  if (!los) return;
  const status = document.getElementById('wm-status');
  los.addEventListener('click', () => {
    const datei = document.getElementById('wm-datei').files[0];
    if (!datei) { status.textContent = 'Bitte zuerst eine Musikdatei auswählen.'; return; }
    if (datei.size > Number(los.dataset.max)) { status.textContent = 'Die Datei darf höchstens 7 MB groß sein.'; return; }
    los.disabled = true;
    status.textContent = 'Wird hochgeladen und umgewandelt … (bei langen Stücken bis zu einer Minute)';
    fetch(los.dataset.ziel, {method: 'POST', credentials: 'same-origin', body: datei,
      headers: {'Content-Type': 'application/octet-stream', 'X-Praxisherz-CSRF': los.dataset.csrf}})
      .then(r => r.text().then(t => { let j = null; try { j = JSON.parse(t); } catch (e) { j = null; } return {ok: r.ok, status: r.status, j}; }))
      .then(r => {
        // zurück an dieselbe Stelle (Warteschlange → Musik oder Baustein im Ablauf); ohne Anker, sonst lüde die Seite beim zweiten Mal nicht neu
        if (r.ok && r.j && r.j.ok) { location.href = location.pathname + '?b=' + encodeURIComponent(new URLSearchParams(location.search).get('b') || 'wartemusik') + '&hochgeladen=1'; return; }
        status.textContent = (r.j && r.j.fehler) || ('Das Hochladen hat nicht geklappt (HTTP ' + r.status + ').');
        los.disabled = false;
      })
      .catch(() => { status.textContent = 'Keine Verbindung zum Server. Bitte noch einmal versuchen.'; los.disabled = false; });
  });
})();
// Anliegen ohne Neuladen aktuell halten (Wunsch des Nutzers 24.12.2026): Erledigtes verschwindet, Neues erscheint, „Anna ruft an“ und „Anna hat es offen“ stehen an
// der Zeile. Ersetzt wird nur die Liste, nie das offene Anliegen – angefangene Texte und laufende Aufnahmen bleiben. Bei neuen Anliegen ein kurzer Ton, mit Absicht
// auch im Hintergrund-Tab: Er soll neue Anliegen melden, während an einem anderen Fenster gearbeitet wird (Wunsch des Nutzers).
(() => {
  const liste = document.getElementById('tf-liste');
  if (!liste || !liste.dataset.live || !window.fetch) return;
  const seite = document.getElementById('tf-vorgaenge');     // fehlt bei Personen, die nur Rückfragen beantworten
  let neu = Number(seite ? seite.dataset.neu || 0 : 0);
  let marke = liste.dataset.marke;
  let wartend = null;      // neue Zeilen, solange die Maus oder der Fokus in der Liste ist: nichts rutscht unter der Hand weg
  let laeuft = false; let ausfaelle = 0;
  const hinweis = seite && seite.querySelector('.tf-neu-hinweis');
  const kopf = document.querySelector('.vg-spalte.tf-spalte');
  const piep = () => {
    try {
      const ctx = new (window.AudioContext || window.webkitAudioContext)();
      const o = ctx.createOscillator(); const g = ctx.createGain();
      o.frequency.value = 880; g.gain.value = 0.08; o.connect(g); g.connect(ctx.destination);
      o.start(); o.stop(ctx.currentTime + 0.25);
    } catch (e) { /* Ton ist nur eine Hilfe */ }
  };
  // Offenes Anliegen vom Band, dessen Text noch fehlt: mitfragen und am Ende nur anbieten, damit Eingaben bleiben.
  const zeile = seite && seite.querySelector('[data-umwandlung-id]');
  let warten = !!zeile;
  const text = (stand) => {
    if (!warten || !stand || stand === 'folgt') return;
    warten = false;
    const feld = zeile.querySelector('[role=status]');
    feld.textContent = stand === 'leer' ? 'Aufnahme leer, das Anliegen wurde entfernt.' : (stand === 'weg' ? 'Dieses Anliegen gibt es nicht mehr.' : 'Umwandlung fertig. ');
    if (stand !== 'fertig') return;
    const a = document.createElement('a');
    a.href = seite.dataset.anzahl.replace(/vorgaenge\/anzahl$/, '') + '?id=' + encodeURIComponent(zeile.dataset.umwandlungId);
    a.textContent = 'Anzeigen';
    feld.appendChild(a);
  };
  // Ruht die Maus nur auf der Liste (nach dem Anklicken steht sie meist noch dort), darf sie sich trotzdem ändern
  let bewegt = 0;
  ['pointermove', 'pointerdown', 'wheel'].forEach((art) => liste.addEventListener(art, () => { bewegt = Date.now(); }, {passive: true}));
  const einsetzen = () => {
    if (wartend === null || (liste.matches(':hover') && Date.now() - bewegt < 5000) || liste.contains(document.activeElement)) return;
    const vorher = new Set([...liste.querySelectorAll('.vg-zeile')].map((z) => z.getAttribute('href')));
    const oben = liste.scrollTop;
    liste.innerHTML = wartend;      // vom Server fertig maskiert (Ansicht::zeilen)
    wartend = null;
    liste.querySelectorAll('.vg-zeile').forEach((z) => { if (!vorher.has(z.getAttribute('href'))) z.classList.add('tf-frisch'); });
    liste.scrollTop = oben;
    document.dispatchEvent(new CustomEvent('tf-liste-neu'));
  };
  liste.addEventListener('mouseleave', einsetzen);
  liste.addEventListener('focusout', () => setTimeout(einsetzen, 0));
  // Zahlen an den Reitern und in der Ablage
  const zahlen = (z) => {
    if (!z || !kopf) return;
    kopf.querySelectorAll('.vg-reiter a, .tf-ablage a').forEach((a) => {
      const b = new URL(a.href, location.href).searchParams.get('bereich');
      if (typeof z[b] !== 'number') return;
      let n = a.querySelector('.n');
      if (!n && z[b] > 0) { n = document.createElement('span'); n.className = 'n'; a.appendChild(n); }
      if (n) { n.textContent = String(z[b]); n.hidden = z[b] === 0 && b !== 'neu' && a.classList.contains('vg-tab'); }
    });
  };
  const gerade = document.querySelector('[data-tf-gerade]');
  const sagen = (t) => { if (!gerade) return; const s = gerade.querySelector('span'); if (s.textContent !== t) s.textContent = t; gerade.hidden = t === ''; };
  const anliegen = (a) => {
    if (!a) return;
    // In der Liste „Für den nächsten Kontakt“ abgehakt (meist eben hier an der Karte): keine Schritte mehr anbieten, nur „Wieder öffnen“; „Rückgängig“ dort bringt sie zurück
    const vorgang = document.querySelector('.tf-vorgang');
    if (vorgang) vorgang.classList.toggle('tf-zu', a.ort === 'erledigt' && a.liste === true);
    if (a.ort !== 'offen' && gerade) sagen(a.ort === 'erledigt' && a.liste ? 'Über die Liste erledigt' + (a.wer ? ' (' + a.wer + ')' : '') + '.' : a.ort === 'erledigt' ? (a.wer ? a.wer + ' hat dieses Anliegen' : 'Dieses Anliegen wurde') + ' inzwischen erledigt.' : (a.ort === 'papierkorb' ? 'Dieses Anliegen liegt inzwischen im Papierkorb.' : 'Dieses Anliegen gibt es nicht mehr.'));
    else sagen(a.gerade ? a.gerade + '.' : '');
    // Der eigene Rückruf blieb ohne Antwort: gleich fragen, wie es weitergeht
    const feld = document.getElementById('tf-nicht');
    if (a.vergeblich && feld && feld.hidden && !feld.dataset.gezeigt) {
      feld.dataset.gezeigt = '1'; feld.hidden = false;
      feld.querySelector('h3').textContent = 'Nicht erreicht? Wie geht es weiter?';
      const k = document.querySelector('[data-tf-auf="tf-nicht"]');
      if (k) k.setAttribute('aria-expanded', 'true');
      if (!document.activeElement || !document.activeElement.matches('textarea, input')) feld.scrollIntoView({block: 'nearest'});
    }
  };
  let nochmal = false;
  const holen = () => {
    if (laeuft) { nochmal = true; return; }
    laeuft = true; nochmal = false;
    const q = new URLSearchParams({bereich: liste.dataset.bereich, marke, id: liste.dataset.id});
    if (!document.hidden) q.set('offen', liste.dataset.offen === '1' ? '1' : '0');      // „Anna hat es offen“ gilt nur, solange der Tab zu sehen ist
    if (warten) q.set('text', zeile.dataset.umwandlungId);
    fetch(liste.dataset.live + '?' + q, {credentials: 'same-origin', cache: 'no-store', headers: {'X-Praxisherz-Hintergrund': '1'}}).then((r) => (r.ok ? r.json() : Promise.reject(new Error('HTTP')))).then((d) => {
      ausfaelle = 0;
      liste.classList.remove('tf-alt');
      if (typeof d.html === 'string') { wartend = d.html; marke = d.marke; }
      einsetzen();
      zahlen(d.zahlen);
      const kn = document.querySelector('.start-tools a:has(.zaehler)') || document.querySelector('.start-tools a[aria-current="page"]');
      if (kn && typeof d.knopf === 'number') {
        let z = kn.querySelector('.zaehler');
        if (!d.knopf) { if (z) z.remove(); }
        else {
          if (!z) { z = document.createElement('span'); z.className = 'zaehler'; z.title = 'neue Anliegen'; kn.appendChild(z); }
          z.textContent = String(d.knopf);
        }
      }
      anliegen(d.anliegen);
      if (!seite || typeof d.neu !== 'number') return;
      text(d.text);
      if (d.neu > neu) { if (hinweis && liste.dataset.bereich !== 'neu') hinweis.hidden = false; piep(); document.title = '(' + d.neu + ') ' + document.title.replace(/^\(\d+\) /, ''); }
      neu = d.neu;
    }).catch(() => { if (++ausfaelle === 4) liste.classList.add('tf-alt'); }).then(() => { laeuft = false; if (nochmal) holen(); });
  };
  document.addEventListener('tf-liste-holen', holen);
  let zuletzt = Date.now();
  setInterval(() => { if (document.hidden && Date.now() - zuletzt < 20000) return; zuletzt = Date.now(); holen(); }, 7000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) { zuletzt = Date.now(); holen(); } });
})();
// Liste „Für den nächsten Kontakt“ (core.js an der Patientenkarte): Knopf „Auf die Liste“ neben „Erledigt“. Das Anliegen wandert mit, ohne dass die Seite neu
// lädt: Der Hinweis im Anliegen erscheint und verschwindet gleich, die Liste links holt ihren Stand sofort vom Server.
(() => {
  const P = window.Praxisherz; const zeile = document.querySelector('[data-tf-liste]'); const vorn = document.querySelector('[data-tf-liste-vorn]'); const auf = document.querySelector('[data-tf-auf-liste]');
  if (!P || !P.liste) return;
  const holen = () => document.dispatchEvent(new CustomEvent('tf-liste-holen'));
  let karte = null; let zuvor = zeile ? zeile.dataset.tfListe : '';
  // Der Punkt steht laut Server auf einer Liste, auf der dieses Patienten aber nicht: Der Patient wurde inzwischen geändert
  const fremd = (ja) => [zeile, vorn].forEach((z) => { const w = z && z.querySelector('[data-tf-liste-wo]'); if (!w) return; w.dataset.sonst = w.dataset.sonst || w.textContent; w.textContent = ja ? 'Steht auf der Liste eines anderen Patienten' : w.dataset.sonst; });
  document.addEventListener('ph-liste', (e) => {
    if (!zeile || !e.target.closest('.tf-patient') || !e.detail.vorgang) return;
    const erst = karte === null; const stand = e.detail.stand;
    karte = e.target;
    if (auf) auf.hidden = stand === 'offen';
    if (erst && zuvor === 'offen' && stand === '') { zuvor = 'fremd'; fremd(true); return; }
    if (stand === zuvor || (zuvor === 'fremd' && stand === '') || (erst && stand !== 'offen')) return;
    zuvor = stand; fremd(false);
    zeile.hidden = stand !== 'offen';
    if (vorn) vorn.hidden = true;
    holen();
  });
  if (auf) auf.addEventListener('click', () => {
    auf.disabled = true;
    P.liste(karte, 'liste-neu', {text: auf.dataset.tfAufListe, woher: auf.dataset.woher}).then(() => { auf.disabled = false; });
  });
  // „Zurückholen“ nimmt den Punkt von der Liste (mit „Rückgängig“ von dort), gleich bei welchem Patienten er steht. Ohne Patientenkarte still, danach holt der
  // Server das Anliegen zurück; geht es gar nicht, sagt er es.
  if (zeile) zeile.querySelector('form').addEventListener('submit', (e) => {
    if (zeile.dataset.ohne) return;
    e.preventDefault(); e.stopPropagation();
    const f = e.target; const k = f.querySelector('button');
    const weiter = () => { zeile.dataset.ohne = '1'; setTimeout(() => f.requestSubmit(), 0); };
    k.disabled = true;
    const gut = (ok) => { k.disabled = false; if (!ok) { weiter(); return; } zuvor = ''; fremd(false); zeile.hidden = true; if (vorn) vorn.hidden = true; holen(); };
    if (karte) P.liste(karte, 'liste-weg').then(gut); else P.listeWeg('telefon', f.elements['praxisherz-csrf'].value, f.elements.id.value).then(() => { k.disabled = false; weiter(); });
  }, true);
  // Hier abgeschlossen, der Punkt steht noch: still wegnehmen, je Anliegen höchstens alle zehn Minuten
  const uebrig = document.getElementById('tf-liste-uebrig');
  if (uebrig) {
    let mal = {}; try { mal = JSON.parse(sessionStorage.getItem('tf-liste-weg') || '{}'); } catch (e) { /* dann eben noch einmal */ }
    uebrig.dataset.ids.split(' ').filter((id) => !(Date.now() - (mal[id] || 0) < 600000)).reduce((lauf, id) => { mal[id] = Date.now(); return lauf.then(() => P.listeWeg('telefon', uebrig.dataset.csrf, id)); }, Promise.resolve());
    try { sessionStorage.setItem('tf-liste-weg', JSON.stringify(mal)); } catch (e) { /* nur gegen Wiederholungen */ }
  }
})();
// „Termin mitteilen“: Tag und Uhrzeit gleich im Text zeigen und warnen, wenn dann keine Sprechzeit ist
(() => {
  const form = document.querySelector('form.tf-termin');
  if (!form) return;
  const text = form.querySelector('[data-tf-termin-text]'); const warnung = form.querySelector('[data-tf-termin-warnung]'); const trotz = form.querySelector('[data-tf-termin-trotzdem]');
  const muster = text.textContent; const basis = document.getElementById('tf-liste').dataset.live.replace(/live$/, 'sprechzeit');
  let nr = 0;
  const pruefen = () => {
    const dies = ++nr;
    if (!form.tag.value || !form.uhr.value) { text.textContent = muster; return; }
    fetch(basis + '?' + new URLSearchParams({tag: form.tag.value, uhr: form.uhr.value.slice(0, 5)}), {credentials: 'same-origin', cache: 'no-store'}).then((r) => (r.ok ? r.json() : null)).then((d) => {
      if (!d || dies !== nr) return;
      text.textContent = d.text ? muster.replace('[Tag und Uhrzeit]', () => d.text) : muster;
      warnung.textContent = d.warnung; warnung.hidden = !d.warnung;
      trotz.hidden = !d.warnung || !d.geht;
      const haken = trotz.querySelector('input');
      haken.checked = false; haken.required = !trotz.hidden;
    }).catch(() => {});
  };
  form.tag.addEventListener('change', pruefen); form.uhr.addEventListener('change', pruefen);
  pruefen();
})();
// „Termin geben“ am Anliegen: Die freien Zeiten kommen aus dem Modul Kalender, er vergibt auch (docs/MODUL-SCHNITTSTELLE.md, „Termin am Anliegen“). Ein Klick: Angaben
// verschlüsselt ablegen, im Kalender vergeben, dann das Formular dieses Moduls – was am Anliegen steht, liest der Server selbst beim Kalender ab. Fehlt der Kalender oder
// das Recht dafür, bleibt der Kasten unsichtbar. Behauptet wird nie etwas, das der Kalender nicht bestätigt hat.
(() => {
  const P = window.Praxisherz; const kasten = document.querySelector('[data-tf-tg]');
  if (!P || !P.modul || !kasten) return;
  const teil = (n) => kasten.querySelector('[data-tg-' + n + ']');
  const weg = kasten.dataset.tfTg; const csrf = kasten.dataset.csrf; const form = kasten.querySelector('form');
  const patient = kasten.dataset.patient ? JSON.parse(kasten.dataset.patient) : null;
  let kal = null; let lage = null; let laeuft = false; let gruenWar = []; let gewaehlt = null;
  const zeigen = (n, text) => { const e = teil(n); if (e) { e.textContent = text; e.hidden = !text; } };
  const pause = (ms) => new Promise((ja) => { setTimeout(ja, ms); });
  const link = (href, text) => { const a = document.createElement('a'); a.href = href; a.textContent = text; teil('fehler').append(' ', a); };
  const sperren = (an) => { laeuft = an; kasten.querySelectorAll('button').forEach((b) => { b.disabled = an; }); };
  const gruen = () => {
    // Nie zwei grüne Knöpfe: Die nächste Zeit übernimmt das Grün vom bisherigen Hauptknopf
    document.querySelectorAll('.tf-aktionen button.primary').forEach((b) => { if (!b.closest('.tf-auf-pop') && !kasten.contains(b)) { b.classList.remove('primary'); b.classList.add('secondary'); gruenWar.push(b); } });
  };
  const smsText = (z) => {
    const platz = teil('sms'); if (!platz || !lage.sms) return;
    platz.lastElementChild.textContent = lage.sms.split(lage.platz).join(z.satz || z.wann); platz.hidden = false;
  };
  // „Patient wählt selbst“: Nur wenn der Kalender den Weg meldet, die Nummer passt und nicht schon ein Link gilt. Der Klick zeigt an der Stelle der Zeiten, was hinausgeht;
  // erst „Link schicken“ verschickt etwas. Die zuletzt benutzte Terminart steht vorn (je Person in diesem Browser).
  const merken = 'tf-link-art:' + ((document.querySelector('a.side-person[data-login]') || {dataset: {}}).dataset.login || '');
  const zuletzt = () => { try { return Number(localStorage.getItem(merken)); } catch (e) { return 0; } };
  const linkGeht = () => { const l = lage && lage.link; return !!teil('link') && !!l && Array.isArray(l.arten) && l.arten.length > 0 && typeof l.sms === 'string' && l.sms !== '' && /^\d{4}-\d{2}-\d{2}$/.test(l.bis); };
  const linkZu = () => {
    gewaehlt = null; kasten.classList.remove('waehlt'); if (teil('link')) { teil('link').hidden = true; teil('link').textContent = ''; }
    if (!('haupt' in kasten.dataset && lage.zeiten.length)) { gruenWar.forEach((b) => { b.classList.add('primary'); b.classList.remove('secondary'); }); gruenWar = []; }
  };
  const linkAuf = () => {
    const l = lage.link; const platz = teil('link'); const baue = (was, klasse, text) => { const e = document.createElement(was); if (klasse) e.className = klasse; if (text) e.textContent = text; return e; };
    const arten = [...l.arten].sort((a, b) => (b.art === zuletzt()) - (a.art === zuletzt()));
    // Nach einer Ablehnung zeichnet sich die Rückfrage neu: Die eben gewählte Terminart bleibt gewählt, sonst ginge der nächste Klick an eine andere
    if (gewaehlt === null) gewaehlt = arten[0].art; else if (!arten.some((a) => a.art === gewaehlt)) { linkZu(); return; }
    platz.textContent = '';
    if (arten.length > 1) {
      const reihe = baue('div', 'vg-chips'); reihe.setAttribute('role', 'group'); reihe.setAttribute('aria-label', 'Welcher Termin?'); reihe.append(baue('strong', '', 'Welcher Termin?'));
      arten.forEach((a) => {
        const b = baue('button', 'vg-chip' + (a.art === gewaehlt ? ' on' : ''), a.name); b.type = 'button'; b.dataset.tgArt = a.art; b.setAttribute('aria-pressed', String(a.art === gewaehlt));
        b.addEventListener('click', () => { gewaehlt = a.art; reihe.querySelectorAll('button').forEach((x) => { x.classList.toggle('on', x === b); x.setAttribute('aria-pressed', String(x === b)); }); });
        reihe.append(b);
      });
      platz.append(reihe);
    }
    const sms = baue('p', 'tf-sofort-text'); sms.append(baue('small', '', 'SMS an ' + kasten.dataset.an + (l.zeichen > 160 ? ' (2 SMS)' : '') + ':'), ' ', baue('span', '', l.sms)); platz.append(sms);
    const [j, m, t] = l.bis.split('-').map(Number); const tag = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'][new Date(j, m - 1, t).getDay()] + ' ' + String(t).padStart(2, '0') + '.' + String(m).padStart(2, '0') + '.';
    platz.append(baue('p', 'muted', 'Der Link gilt bis ' + tag + ' und nur für einen Termin' + (arten.length > 1 ? '' : ' (' + arten[0].name + ')') + '.'));
    if (weg === 'stimmt') platz.append(baue('p', 'muted', 'Die Nummer ist beim Patienten noch nicht hinterlegt. Mit dem Klick bestätigen Sie, dass sie stimmt; sie wird dann eingetragen.'));
    const knoepfe = baue('div', 'tf-tg-senden'); const los = baue('button', 'primary mit-icon'); const nein = baue('button', 'link', 'Abbrechen');
    los.type = nein.type = 'button'; los.dataset.tgLinkSenden = ''; los.append(P.symbol('senden'), weg === 'stimmt' ? 'Nummer stimmt – Link schicken' : 'Link schicken');
    if (lage.termine.length) los.dataset.frage = 'Zweiter Termin?';
    const zu = () => { if (laeuft) return; linkZu(); zeigen('fehler', ''); const k = kasten.querySelector('[data-tg-selbst]'); if (k) k.focus(); };
    los.addEventListener('click', () => linkSchicken(gewaehlt)); nein.addEventListener('click', zu); platz.onkeydown = (e) => { if (e.key === 'Escape') { e.preventDefault(); zu(); } };
    knoepfe.append(los, nein); platz.append(knoepfe);
    kasten.classList.add('waehlt'); platz.hidden = false; gruen();
  };
  const linkSchicken = async (art) => {
    if (laeuft) return;
    sperren(true); zeigen('fehler', ''); zeigen('lauf', 'Wird geschickt …');
    try {
      const u = await uebergabe('link');
      let d;
      try { d = await kal.schicken('/anliegen', {aktion: 'link', code: u.code, art: art, stimmt: weg === 'stimmt'}, {frist: 12000}); }
      catch (e) { if (!e.unklar) throw e; d = await nachfragen(u, 'Es wurde nichts verschickt.', 'Nicht sicher, ob der Link hinausgeht. Bitte im Kalender nachsehen.'); }
      if (d.stand !== 'link') throw new Error('Der Terminlink wurde gerade wieder zurückgezogen.');
      try { localStorage.setItem(merken, String(art)); } catch (e) { /* ohne Speicher bleibt die Reihenfolge des Kalenders */ }
      zeigen('lauf', 'Link wird geschickt. Das Anliegen wird aktualisiert …');
      form.elements.aktion.value = 'vorgang-link'; form.requestSubmit();
    } catch (e) {
      const neu = e.daten && e.daten.weg;
      if (e.status === 409 || (e.status === 422 && !neu)) { try { await laden(); } catch (x) { /* geschickt wird nur, was der Kalender noch anbietet */ } }
      fehler(e.message);
      if (e.link) link(kal.pfad + '/', 'Im Kalender nachsehen'); else if (e.alt || (neu && e.status !== 409)) neuLaden();
    }
  };
  // Welche Terminart? Nur wenn die Praxis mehrere hat; ein Klick zeigt deren nächste freie Zeiten
  let artGewaehlt = '';
  const artNehmen = () => { const a = (lage.arten || []).find((x) => x.art === artGewaehlt); if (a) Object.assign(lage, {art: a.art, name: a.name, dauer: a.dauer, zeiten: a.zeiten, sms: a.sms}); };
  const artWahl = () => {
    let reihe = kasten.querySelector('.tf-tg-arten'); if (reihe) reihe.remove();
    if (!lage.arten) return;
    reihe = document.createElement('div'); reihe.className = 'vg-chips tf-tg-arten'; reihe.setAttribute('role', 'group'); reihe.setAttribute('aria-label', 'Terminart');
    lage.arten.forEach((a) => {
      const b = document.createElement('button'); b.type = 'button'; b.className = 'vg-chip' + (a.art === lage.art ? ' on' : ''); b.textContent = a.name; b.dataset.tgTerminart = a.art; b.setAttribute('aria-pressed', String(a.art === lage.art));
      b.addEventListener('click', () => { if (laeuft) return; artGewaehlt = a.art; artNehmen(); zeigen('fehler', ''); zeichnen(); ruhig(); [...kasten.querySelectorAll('[data-tg-terminart]')].find((x) => x.dataset.tgTerminart === a.art).focus(); });
      reihe.append(b);
    });
    teil('zeiten').before(reihe);
  };
  const zeichnen = () => {
    const reihe = teil('zeiten'); reihe.textContent = '';
    const haben = teil('termine'); haben.textContent = ''; haben.hidden = !lage.termine.length;
    lage.termine.forEach((t, i) => { if (!i) haben.append('Hat schon einen Termin: '); else haben.append(', '); const a = document.createElement('a'); a.href = t.link; a.textContent = t.wann + ' (' + t.name + ')'; haben.append(a); });
    artWahl();
    lage.zeiten.forEach((z, i) => {
      const b = document.createElement('button'); const kurz = z.nah + (z.nah.endsWith('.') ? ', ' : ' ') + z.uhr;
      b.type = 'button'; b.className = (i === 0 && 'haupt' in kasten.dataset ? 'primary' : 'secondary') + ' mit-icon'; b.dataset.tgZeit = z.beginn;
      b.title = (weg === 'stimmt' ? 'Nummer stimmt – eintragen und vergeben: ' : 'Termin vergeben: ') + z.wann;
      if (weg === 'stimmt') b.setAttribute('aria-describedby', 'tf-tg-stimmt');
      b.append(P.symbol('kalender'), kurz);
      if (lage.termine.length) b.dataset.frage = 'Zweiter Termin?';
      b.addEventListener('click', () => vergeben(z));
      b.addEventListener('focus', () => smsText(z)); b.addEventListener('mouseenter', () => smsText(z));
      reihe.append(b);
    });
    if (!lage.zeiten.length) { const leer = document.createElement('span'); leer.className = 'muted'; leer.textContent = 'In den nächsten Wochen ist nichts frei.'; reihe.append(leer); }
    const andere = document.createElement('button'); andere.type = 'button'; andere.className = 'link mit-icon'; andere.append(P.symbol('uhr'), 'Andere Zeit'); andere.addEventListener('click', andereZeit);
    const mehr = document.createElement('span'); mehr.className = 'tf-tg-mehr'; mehr.append(andere); reihe.append(mehr);
    if (linkGeht()) {
      const selbst = document.createElement('button'); selbst.type = 'button'; selbst.className = 'link mit-icon'; selbst.dataset.tgSelbst = ''; selbst.title = 'Terminlink per SMS schicken';
      selbst.append(P.symbol('sms'), 'Patient wählt selbst'); selbst.addEventListener('click', () => { if (laeuft) return; zeigen('fehler', ''); linkAuf(); ruhig(); teil('link').focus(); }); mehr.append(selbst);
    }
    if (kasten.classList.contains('waehlt')) { if (linkGeht()) linkAuf(); else linkZu(); }
    const stimmt = kasten.querySelector('.tf-tg-stimmt'); if (stimmt) stimmt.hidden = !lage.zeiten.length;
    if ((weg === 'sms' || weg === 'stimmt') && !lage.sms) zeigen('danach', 'SMS ist nicht eingerichtet. Das Anliegen bleibt offen, bis der Patient Bescheid weiß.');
    if (lage.zeiten.length) smsText(lage.zeiten[0]); else if (teil('sms')) teil('sms').hidden = true;
    if ('haupt' in kasten.dataset && lage.zeiten.length) gruen();
  };
  // Der Kasten kommt nach der Seite und schiebt, was darunter steht, nach unten: Ein Klick, der dorthin unterwegs war, vergibt keinen Termin
  const ruhig = () => { kasten.classList.add('neu'); setTimeout(() => kasten.classList.remove('neu'), 700); };
  const erscheint = () => { if (!kasten.hidden) return; ruhig(); kasten.hidden = false; };
  const laden = () => kal.schicken('/patient-karte', {patient: patient, nur: 'angebot'}, {leise: true}).then((d) => { lage = d.angebot || null; if (lage) { artNehmen(); zeichnen(); erscheint(); } });
  const uebergabe = (zweck) => fetch(kasten.dataset.basis + '/termin-uebergabe', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf}, body: JSON.stringify({id: form.elements.id.value, marke: kasten.dataset.marke, ...(zweck ? {zweck: zweck} : {})})})
    .then((r) => r.json().then((j) => { if (!r.ok || j.error) throw Object.assign(new Error(j.error || 'Es wurde nichts vergeben. Bitte noch einmal klicken.'), {alt: true}); return j; }), () => { throw new Error('Keine Verbindung zum Server. Es wurde nichts ' + (zweck ? 'verschickt.' : 'vergeben.')); });
  const neuLaden = () => link(location.pathname + location.search, 'Anliegen neu laden');      // am Anliegen hat sich etwas geändert: hier steht noch der alte Stand
  const fehler = (text) => { zeigen('lauf', ''); zeigen('fehler', text); sperren(false); };
  // Antwort verloren: mit derselben Kennung nachfragen. Steht der Termin, geht es weiter; vergeben wird dabei nie noch einmal
  const nachfragen = async (u, nichts = 'Es wurde nichts vergeben.', unsicher = 'Nicht sicher, ob der Termin steht. Bitte im Kalender nachsehen.') => {
    zeigen('lauf', 'Wird geprüft …');
    let klar = false;
    for (let i = 0; i < 4; i++) {
      await pause(i ? 2000 : 800);
      try { const d = await kal.schicken('/anliegen', {aktion: 'stand', kennung: u.kennung, code: u.code}, {frist: 8000}); if (d.stand !== 'unbekannt') return d; klar = true; } catch (e) { klar = false; }
    }
    throw Object.assign(new Error(klar ? 'Die Antwort des Kalenders kam nicht an. ' + nichts + ' Bitte noch einmal klicken.' : unsicher), {link: !klar});
  };
  const vergeben = async (z) => {
    if (laeuft) return;
    sperren(true); zeigen('fehler', ''); zeigen('lauf', 'Wird vergeben …');
    try {
      const u = await uebergabe();
      let d;
      try { d = await kal.schicken('/anliegen', {aktion: 'vergeben', code: u.code, art: lage.art, beginn: z.beginn, stimmt: weg === 'stimmt', zweiter: lage.termine.length > 0}, {frist: 12000}); }
      catch (e) { if (!e.unklar) throw e; d = await nachfragen(u); }
      if (d.stand === 'zurueck' || d.stand === 'abgesagt') throw new Error('Der Termin wurde gerade wieder zurückgenommen.');
      zeigen('lauf', 'Vergeben: ' + d.wann + '. Das Anliegen wird aktualisiert …');
      form.requestSubmit();
    } catch (e) {
      const neu = e.daten && e.daten.weg;
      if (e.status === 409 || (e.status === 422 && !neu)) { try { await laden(); } catch (x) { /* die alten Zeiten bleiben stehen, vergeben wird nur, was frei ist */ } }
      fehler(e.message);
      if (e.link) link(kal.pfad + '/', 'Im Kalender nachsehen'); else if (e.alt || (neu && e.status !== 409)) neuLaden();
    }
  };
  const andereZeit = async () => {
    if (laeuft) return;
    sperren(true); zeigen('fehler', '');
    try { const u = await uebergabe(); location.href = lage.seite + '?art=' + encodeURIComponent(lage.art) + '#anliegen=' + u.code; } catch (e) { fehler(e.message); if (e.alt) neuLaden(); }
  };
  window.addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); });     // „Zurück“ im Browser: den Stand neu holen
  P.modul('kalender', 'telefon', csrf).then((m) => {
    if (!m) return null;
    kal = m;
    if (!patient) return m.schicken('/anliegen', {aktion: 'da'}, {leise: true}).then((d) => { kasten.hidden = !d.da; });
    return laden();
  }).catch((e) => {
    if (!kal || !e.unklar || !patient) return;      // ohne Recht oder ohne Kalender: alles wie bisher
    kasten.querySelectorAll('p, .tf-tg-zeiten').forEach((x) => { x.hidden = true; });
    zeigen('lauf', 'Kalender gerade nicht erreichbar.'); kasten.hidden = false;
  });
})();
// „Rückgängig“ nach „Termin geben“: zuerst der Kalender (Termin und SMS zusammen oder gar nichts), dann öffnet das Formular das Anliegen wieder. Ebenso „Rückgängig“ und
// „Zurückziehen“ beim Terminlink
document.querySelectorAll('form[data-tf-termin-zurueck], form[data-tf-link-zurueck]').forEach((form) => form.addEventListener('submit', (e) => {
  if (form.dataset.fertig) return;
  e.preventDefault();
  const P = window.Praxisherz; const knopf = form.querySelector('button'); const kiste = form.closest('.notice, .tf-anruf-zeile'); const satz = kiste.querySelector('span'); knopf.disabled = true;
  const istLink = 'tfLinkZurueck' in form.dataset; const noch = istLink ? 'Der Kalender ist gerade nicht erreichbar. Der Terminlink gilt noch.' : 'Der Kalender ist gerade nicht erreichbar. Der Termin steht noch.';
  let kal = null;
  const weiter = () => { form.dataset.fertig = '1'; form.submit(); };
  P.modul('kalender', 'telefon', form.elements['praxisherz-csrf'].value)
    .then((m) => { kal = m; if (!m) throw new Error(noch); return m.schicken('/anliegen', istLink ? {aktion: 'link-zurueck', vorgang: form.dataset.tfLinkZurueck} : {aktion: 'zurueck', termin: Number(form.dataset.tfTerminZurueck)}, {frist: 12000}); })
    .then(weiter, (f) => {
      if (kal && f.unklar) { weiter(); return; }       // Antwort verloren: Der Server liest nach, ob er zurückgenommen ist
      satz.textContent = kal || !f.unklar ? f.message : noch; kiste.className = 'error tf-rueck';
      if (kal) { const a = document.createElement('a'); a.href = kal.pfad + '/'; a.textContent = 'Kalender öffnen'; satz.append(' ', a); }
      form.remove();
    });
}));
// Anrufe: Live-Teil alle 3 Sekunden neu laden (nur wenn die Seite sichtbar ist).
(() => {
  const live = document.getElementById('tf-anrufe-live');
  if (!live || !window.fetch) return;
  setInterval(() => {
    if (document.hidden) return;
    fetch(live.dataset.quelle, {credentials: 'same-origin', cache: 'no-store', headers: {'X-Praxisherz-Hintergrund': '1'}}).then(r => r.ok ? r.text() : null).then(t => { if (t !== null) live.innerHTML = t; }).catch(() => {});
  }, 3000);
})();
// Letzte Anrufer: alle 15 Sekunden neu, aber nie unter der Hand (Auswahl offen, „Alle zeigen“ aufgeklappt oder ein Knopf darin hat den Fokus).
(() => {
  const liste = document.getElementById('tf-anrufer');
  if (!liste || !window.fetch) return;
  setInterval(() => {
    if (document.hidden || liste.querySelector('details[open]') || liste.contains(document.activeElement)) return;
    fetch(liste.dataset.quelle, {credentials: 'same-origin', cache: 'no-store', headers: {'X-Praxisherz-Hintergrund': '1'}}).then(r => r.ok ? r.text() : null)
      .then(t => { if (t !== null && !liste.querySelector('details[open]') && !liste.contains(document.activeElement)) liste.innerHTML = t; }).catch(() => {});
  }, 15000);
})();
// Zeitschemata: Zeiten der Praxis (Öffnungszeiten) mit einem Klick in ein anderes Schema kopieren; gespeichert wird erst mit „Speichern“.
document.addEventListener('click', (e) => {
  const knopf = e.target.closest('button[data-zeiten-von]');
  if (!knopf) return;
  const von = knopf.getAttribute('data-zeiten-von');
  const form = knopf.closest('form');
  let n = 0;
  // Die Öffnungszeiten stehen seit dem Sprachablauf-Diagramm in einem anderen Bereich: Die Werte bringt der Knopf selbst mit.
  let werte = {};
  try { werte = JSON.parse(knopf.getAttribute('data-zeiten-werte') || '{}') || {}; } catch (err) { werte = {}; }
  form.querySelectorAll('input[name^="zeit["]').forEach((feld) => {
    const tag = feld.name.replace(/^zeit\[[^\]]*\]\[/, '').replace(/\]$/, '');
    const quelle = document.querySelector('input[name="zeit[' + von + '][' + tag + ']"]');
    if (quelle) { feld.value = quelle.value; n++; } else if (typeof werte[tag] === 'string') { feld.value = werte[tag]; n++; }
  });
  const status = form.querySelector('[data-zeiten-status]');
  if (status) status.textContent = n ? 'Übernommen – bitte unten auf „Speichern“ drücken.' : 'Keine Öffnungszeiten gefunden.';
});
// ---- Telefonverzeichnis aus T2med: Suchfeld oben, „Akte“, Wählen aus der Suche, Laden nach dem Aufruf aus T2med ----------
(() => {
  const box = document.querySelector('.tf-suche');
  const csrf = box ? box.dataset.csrf : (document.querySelector('input[name="praxisherz-csrf"]') || {}).value || '';
  const basis = location.pathname.replace(/^(\/[a-z0-9-]+).*$/, '$1');
  const hinweis = (text, fehler) => {
    let h = document.getElementById('tf-hinweis');
    if (!h) { h = document.createElement('div'); h.id = 'tf-hinweis'; document.body.appendChild(h); }
    h.setAttribute('role', fehler ? 'alert' : 'status');
    h.className = 'tf-hinweis ' + (fehler ? 'error' : 'notice');
    h.textContent = text;
    h.hidden = false;
    clearTimeout(h._t); if (!fehler) h._t = setTimeout(() => { h.hidden = true; }, 4000); // Fehler bleiben stehen (bis zur nächsten Meldung)
  };
  const post = (url, daten, kopf) => fetch(url, {method: 'POST', credentials: 'same-origin', headers: Object.assign({'Content-Type': 'application/json', Accept: 'application/json'}, kopf || {}), body: JSON.stringify(daten)})
    .then(r => r.text().then(t => { let j = null; try { j = JSON.parse(t); } catch (e) { j = null; } return {ok: r.ok, status: r.status, j: j || {}}; }));
  // Akte in T2med öffnen: über die Basis an den Praxisherz-Agent des eigenen PCs.
  const akte = (nr, knopf) => post('/arbeitsplatz/akte', {modul: 'telefon', csrf: csrf, patientennummer: String(nr)})
    .then(r => r.ok ? hinweis('Akte wird in T2med geöffnet (' + (r.j.platz || 'dieser PC') + ').') : window.Praxisherz.akteFehler(r.j, knopf, r.status))
    .catch(() => hinweis('Keine Verbindung zum Server.', true));
  const waehlen = (nr) => post(box.dataset.waehlen, {nummer: nr}, {'X-Praxisherz-CSRF': csrf})
    .then(r => hinweis(r.ok ? r.j.meldung : (r.j.fehler || 'Wählen nicht möglich.'), !r.ok)).catch(() => hinweis('Keine Verbindung zum Server.', true));
  document.addEventListener('click', (e) => {
    const a = e.target.closest('.tf-akte');
    if (a) { e.preventDefault(); akte(a.dataset.akte, a); return; }
    const w = e.target.closest('.tf-tel-waehlen');
    if (w) { e.preventDefault(); waehlen(w.dataset.nummer); return; }
    const s = e.target.closest('.tf-suchen');
    if (s && box) { const f = box.querySelector('input'); f.value = s.dataset.suche; f.focus(); f.dispatchEvent(new Event('input')); }
    else if (s) location.href = '/verwaltung/patienten?q=' + encodeURIComponent(s.dataset.suche || '');   // Startseite ohne Suchfeld oben: Patientenverzeichnis der Basis
  });
  if (box) {
    const feld = box.querySelector('input');
    const liste = box.querySelector('.tf-treffer');
    let timer = null; let nr = 0; let aktiv = -1;
    const markieren = (i) => {
      const z = Array.from(liste.querySelectorAll('.tf-treffer-zeile'));
      if (!z.length) return;
      aktiv = (i + z.length) % z.length;
      z.forEach((x, j) => x.classList.toggle('aktiv', j === aktiv));
    };
    // Eingetippte Nummer direkt wählen (ein Feld für Suchen und Wählen): erste Zeile der Liste, Enter wählt sie.
    const alsNummer = (q) => { const n = q.replace(/[\s\/().-]/g, ''); return box.dataset.waehlen && /^\+?[0-9*#]{2,20}$/.test(n) ? n : ''; };
    const wahlZeile = (n) => {
      const z = document.createElement('div'); z.className = 'tf-treffer-zeile tf-treffer-wahl'; z.setAttribute('role', 'option');
      const k = document.createElement('button'); k.type = 'button'; k.className = 'link tf-tel-waehlen'; k.dataset.nummer = n; k.textContent = ' ' + n + ' wählen';
      if (window.Praxisherz && window.Praxisherz.symbol) k.insertBefore(window.Praxisherz.symbol('telefon'), k.firstChild);
      const m = document.createElement('span'); m.className = 'muted'; m.textContent = 'Enter · Ihr Telefon klingelt zuerst';
      z.appendChild(k); z.appendChild(m);
      return z;
    };
    const zeigen = (d) => {
      liste.innerHTML = ''; aktiv = -1;
      const n = alsNummer(feld.value.trim());
      if (n) { liste.appendChild(wahlZeile(n)); if (!d.verzeichnis || !d.treffer.length) { liste.hidden = false; return; } }
      if (!d.verzeichnis) {
        // Weg zur Liste nur mit dem Recht auf das Verzeichnis (data-einlesen vom Server); alle anderen sollen nicht auf eine gesperrte Seite laufen
        const p = document.createElement('p');
        p.textContent = 'Das Verzeichnis ist noch leer. ' + (box.dataset.einlesen ? '' : 'Bitte den Admin fragen.');
        if (box.dataset.einlesen) { const a = document.createElement('a'); a.href = box.dataset.einlesen; a.textContent = 'Liste aus T2med einlesen'; p.appendChild(a); }
        liste.appendChild(p); liste.hidden = false; return;
      }
      if (!d.treffer.length) { liste.innerHTML = '<p class="muted">Nichts gefunden.</p>'; liste.hidden = false; return; }
      d.treffer.forEach((p) => {
        const z = document.createElement('div'); z.className = 'tf-treffer-zeile'; z.setAttribute('role', 'option');
        const n = document.createElement('div');
        const b = document.createElement('strong'); b.textContent = p.name; n.appendChild(b);
        const m = document.createElement('span'); m.className = 'muted'; m.textContent = (p.geburt ? ' · ' + p.geburt : '') + (p.nummer ? ' · Nr. ' + p.nummer : '') + (p.gruppe ? ' · ' + p.gruppe : ''); n.appendChild(m);
        const t = document.createElement('div'); t.className = 'tf-treffer-tel';
        p.telefone.forEach((tel) => {
          const k = document.createElement(box.dataset.waehlen ? 'button' : 'span');
          if (box.dataset.waehlen) { k.type = 'button'; k.className = 'link tf-tel-waehlen'; k.dataset.nummer = tel; k.title = 'Anrufen (Ihr Telefon klingelt zuerst)'; k.textContent = ' ' + tel; if (window.Praxisherz && window.Praxisherz.symbol) k.insertBefore(window.Praxisherz.symbol('telefon'), k.firstChild); } else { k.textContent = tel; }
          t.appendChild(k);
        });
        n.appendChild(t);
        z.appendChild(n);
        if (p.nummer) { const a = document.createElement('button'); a.type = 'button'; a.className = 'small tf-akte'; a.dataset.akte = p.nummer; a.textContent = 'Akte'; z.appendChild(a); }
        liste.appendChild(z);
      });
      liste.hidden = false;
    };
    feld.addEventListener('input', () => {
      clearTimeout(timer);
      const q = feld.value.trim();
      if (q.length < 2) { liste.hidden = true; return; }
      timer = setTimeout(() => {
        const meine = ++nr;
        fetch(box.dataset.quelle + '?q=' + encodeURIComponent(q), {credentials: 'same-origin', headers: {Accept: 'application/json'}})
          .then(r => r.json().catch(() => ({})).then(d => {
            if (meine !== nr) return;
            if (!r.ok || !Array.isArray(d.treffer)) { liste.hidden = true; hinweis(d.error || d.fehler || ('Suche nicht möglich (HTTP ' + r.status + ').'), true); return; }
            zeigen(d);
          }))
          .catch(() => { if (meine === nr) hinweis('Keine Verbindung zum Server.', true); });
      }, 200);
    });
    feld.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); markieren(aktiv + (e.key === 'ArrowDown' ? 1 : -1)); }
      else if (e.key === 'Enter') {
        e.preventDefault();
        const z = liste.querySelectorAll('.tf-treffer-zeile')[aktiv < 0 ? 0 : aktiv];
        const w = z && z.classList.contains('tf-treffer-wahl') && z.querySelector('.tf-tel-waehlen');
        const a = z && z.querySelector('.tf-akte');
        if (w) { waehlen(w.dataset.nummer); liste.hidden = true; feld.value = ''; }
        else if (a) akte(a.dataset.akte, a);
        else { const n = alsNummer(feld.value.trim()); if (n) { waehlen(n); liste.hidden = true; feld.value = ''; } }
      } else if (e.key === 'Escape') { liste.hidden = true; }
    });
    document.addEventListener('click', (e) => { if (!box.contains(e.target)) liste.hidden = true; });
    // Nummer aus einem anderen Modul („Absender anrufen“): steht bereit, gewählt wird erst mit Enter oder Klick
    if (alsNummer(feld.value.trim())) { liste.innerHTML = ''; liste.appendChild(wahlZeile(alsNummer(feld.value.trim()))); liste.hidden = false; feld.focus({preventScroll: true}); }
  }
  // Patient dieses Tabs für alle Module (core.js). Im Telefon gilt er nur an diesem Arbeitsplatz (Browser); „tf-ph“ = Kennung, die das Telefon führt.
  const PH = window.Praxisherz && window.Praxisherz.patient, TF_PH = 'tf-ph';
  const formPost = (pfad, daten) => fetch(basis + pfad, {method: 'POST', credentials: 'same-origin', body: new URLSearchParams(Object.assign({'praxisherz-csrf': csrf}, daten))})
    .then(r => r.json().catch(() => ({})).then(j => ({ok: r.ok, j})));
  const tfPh = () => { try { return sessionStorage.getItem(TF_PH) || ''; } catch (e) { return ''; } };
  const tfPhSetzen = (id) => { try { if (id) sessionStorage.setItem(TF_PH, id); else sessionStorage.removeItem(TF_PH); } catch (e) { /* ohne sessionStorage */ } };
  // „Patienten aus T2med vergessen“ im Telefon nimmt ihn auch in den anderen Modulen dieses Tabs heraus.
  document.querySelectorAll('input[name="aktion"][value="akte-vergessen"], input[name="aktion"][value="sms-vergessen"]').forEach((i) => {
    i.form.addEventListener('submit', () => { if (PH) PH.vergessen(); tfPhSetzen(''); });
  });
  const uebernehmen = () => {
    if (!PH || !csrf) return;
    let schon = tfPh();
    const weiter = () => PH.holen('telefon', schon).then((h) => {
      if (!h) return;
      if (h.fehler) { hinweis(h.fehler, true); return; }
      hinweis('Patient ' + (h.name || '') + ' wird übernommen …');
      return formPost('/uebergabe-einloesen', {code: h.code, von: h.von}).then((a) => {
        if (!a.ok) { hinweis(a.j.error || 'Der Patient ließ sich nicht übernehmen.', true); return; }
        tfPhSetzen(h.id);
        location.reload();
      });
    }).catch(() => {});
    // Anderswo entfernt oder neuer Patient aus T2med: der bisherige gilt an diesem Arbeitsplatz auch nicht mehr.
    if (schon && !PH.gilt(schon)) {
      tfPhSetzen(''); schon = '';
      formPost('/patient-vergessen', {}).then((a) => { if (!a.ok) return; const p = PH.lesen(); if (p && !p.quelle) weiter(); else location.reload(); }).catch(() => {});
      return;
    }
    weiter();
  };
  // Aufruf aus T2med: „Akteneintrag aus Telefon“ oder „SMS an Patienten“ (Server antwortet mit akte/weiter).
  // Musste sich die Person erst anmelden, hat die Anmeldeseite der Basis den Code im Tab gemerkt.
  const m = (() => { let h = location.hash || ''; if (!/launch=[0-9a-f]{64}/.test(h)) { try { h = sessionStorage.getItem('praxisherz-launch') || ''; } catch (e) { h = ''; } } try { sessionStorage.removeItem('praxisherz-launch'); } catch (e) { /* ohne sessionStorage */ } return h; })().match(/launch=([0-9a-f]{64})/);
  const seitePatient = document.getElementById('tf-laden-weg');      // Seite /telefon/patient (Aufruf „Patientenübersicht“)
  if (!m) { if (seitePatient) { const l = document.getElementById('tf-laden'); if (l) { l.textContent = l.dataset.leer; l.className = 'tf-laden fehler'; } seitePatient.hidden = false; } else uebernehmen(); }
  if (m) {
    history.replaceState(null, '', location.pathname + location.search);
    const anzeige = document.getElementById('tf-laden');
    const zeige = (t, fehler) => { if (anzeige) { anzeige.hidden = false; anzeige.className = 'tf-laden' + (fehler ? ' fehler' : ''); anzeige.textContent = t; } if (fehler && seitePatient) seitePatient.hidden = false; };
    zeige('Aufruf aus T2med wird verarbeitet, Patient wird geladen …');
    const schritt = () => post(basis + '/verzeichnis/schritt', {code: m[1]}, {'X-Praxisherz-CSRF': csrf}).then((r) => {
      if (!r.ok) { zeige(r.j.fehler || ('Laden abgebrochen (HTTP ' + r.status + ').'), true); return; }
      if (r.j.akte) {
        // Für die anderen Module dieses Tabs merken (Kasse, Signatur, Sono, Fragebogen übernehmen ihn beim Öffnen).
        if (PH && r.j.kontext) { try { sessionStorage.setItem(TF_PH, PH.merken({modul: 'telefon', pfad: basis, ref: r.j.kontext, csrf, name: r.j.name, vorname: r.j.vorname, nachname: r.j.nachname, nummer: r.j.nummer, geburtsdatum: r.j.geburtsdatum, geschlecht: r.j.geschlecht})); } catch (e) { /* ohne sessionStorage */ } }
        location.replace(r.j.weiter);      // „Zurück“ führt nicht noch einmal zum verbrauchten Aufruf
      }
    }).catch(() => zeige('Keine Verbindung zum Server. Bitte erneut aus T2med starten.', true));
    schritt();
  }
})();
// Startseite „Anliegen“: Liste links nach Text und Art filtern (nur im Browser), Live-Leiste alle 10 Sekunden neu.
(() => {
  const liste = document.getElementById('tf-liste');
  if (!liste) return;
  const feld = document.getElementById('tf-blasen');
  // Filterblasen (Rezepte, Überweisungen, Sonstiges, E-Mail): abgewählte Blasen blenden diese Anliegen aus; gemerkt im Browser.
  let aus = [];
  try { aus = JSON.parse(localStorage.getItem('tf-gruppen-aus') || '[]'); } catch (e) { aus = []; }
  if (!Array.isArray(aus)) aus = [];
  const blasen = document.querySelectorAll('.tf-spalte .vg-chip[data-gruppe]');
  const blasenZeigen = () => blasen.forEach((c) => { const an = !aus.includes(c.dataset.gruppe); c.classList.toggle('on', an); c.setAttribute('aria-pressed', an ? 'true' : 'false'); });
  const zeile = document.getElementById('tf-blasen-weg');
  const merken = () => { try { localStorage.setItem('tf-gruppen-aus', JSON.stringify(aus)); } catch (e) { /* ohne Speicher gilt die Wahl nur für diese Seite */ } };
  const filtern = () => {
    const q = (feld ? feld.value : '').trim().toLowerCase();
    const ziffern = q.replace(/\D/g, '');
    let n = 0; let alle = 0; let weg = 0;
    liste.querySelectorAll('.vg-zeile').forEach((z) => {
      alle++;
      const text = z.dataset.suche || '';
      // ein Anliegen bleibt sichtbar, solange eine seiner Gruppen angewählt ist
      const gruppen = (z.dataset.gruppe || '').split(' ').filter(Boolean);
      const gezeigt = !blasen.length || !gruppen.length || gruppen.some((g) => !aus.includes(g));
      const passt = gezeigt && (!q || text.includes(q) || (ziffern.length >= 3 && text.includes(ziffern)));
      if (!gezeigt) weg++;
      z.hidden = !passt;
      if (passt) n++;
    });
    // Was wegen der Blasen fehlt, steht darunter: Die Wahl gilt auch morgen noch und ist sonst leicht zu übersehen
    if (zeile) {
      const satz = weg === 1 ? '1 Anliegen ausgeblendet' : weg + ' Anliegen ausgeblendet';
      if (zeile.firstElementChild.textContent !== satz) zeile.firstElementChild.textContent = satz;
      zeile.hidden = weg === 0;
    }
    const leer = document.getElementById('tf-blasen-leer');      // nach jeder Aktualisierung der Liste ein neues Element
    if (leer) leer.hidden = !alle || n > 0;
    // Zahlen an den Blasen: was die Liste jetzt enthält
    blasen.forEach((c) => { const z = c.querySelector('.n'); if (z) z.textContent = String([...liste.querySelectorAll('.vg-zeile')].filter((x) => (x.dataset.gruppe || '').split(' ').includes(c.dataset.gruppe)).length); });
  };
  document.addEventListener('tf-liste-neu', () => filtern());
  if (feld) feld.addEventListener('input', filtern);
  blasen.forEach((c) => c.addEventListener('click', () => {
    const q = c.dataset.gruppe;
    aus = aus.includes(q) ? aus.filter((x) => x !== q) : [...aus, q];
    // nie alles ausblenden: die letzte Blase bleibt an
    if ([...blasen].every((x) => aus.includes(x.dataset.gruppe))) aus = aus.filter((x) => x !== q);
    merken();
    blasenZeigen();
    filtern();
  }));
  if (zeile) zeile.querySelector('button').addEventListener('click', () => { aus = []; merken(); blasenZeigen(); filtern(); if (blasen[0]) blasen[0].focus(); });
  blasenZeigen();
  filtern();
  // Aufgeklapptes („Wieder vorlegen“, „Arzt fragen“) ganz ins Bild holen, vor allem am Handy
  document.querySelectorAll('.tf-aktionen details').forEach((d) => d.addEventListener('toggle', () => { if (d.open && d.lastElementChild) d.lastElementChild.scrollIntoView({block: 'nearest'}); }));
  const stand = document.getElementById('tf-leiste-stand');
  if (stand && window.fetch) setInterval(() => {
    if (document.hidden) return;
    fetch(stand.dataset.quelle, {credentials: 'same-origin', cache: 'no-store', headers: {'X-Praxisherz-Hintergrund': '1'}}).then(r => r.ok ? r.text() : null).then(t => { if (t !== null) stand.innerHTML = t; }).catch(() => {});
  }, 10000);
})();

// SMS-Zähler unter jedem SMS-Text (Praxisherz.smsZeile der Basis, überall gleich gezählt).
(() => {
  document.querySelectorAll('.tf-sms textarea[name="text"]').forEach((feld) => {
    const zeile = document.createElement('small');
    zeile.className = 'muted tf-sms-zahl';
    zeile.setAttribute('aria-live', 'polite');
    feld.insertAdjacentElement('afterend', zeile);
    const zeigen = window.Praxisherz.smsZeile(feld, zeile);
    feld.closest('.tf-sms').querySelectorAll('[data-sms-text]').forEach((k) => k.addEventListener('click', () => setTimeout(zeigen, 0)));
  });
})();

// Antworttexte: Knopf am Anliegen setzt den Text ein.
(() => {
  document.querySelectorAll('.tf-sms, .tf-mail').forEach((box) => {
    const feld = box.querySelector('textarea[name="text"]');
    if (!feld) return;
    box.querySelectorAll('[data-sms-text]').forEach((k) => k.addEventListener('click', () => {
      feld.value = k.dataset.smsText;
      box.querySelectorAll('[data-sms-text]').forEach((x) => x.classList.toggle('on', x === k));
      // Bittet der Text um einen Rückruf, bleibt das Anliegen offen (Haken „erledigt“ aus)
      const fertig = box.querySelector('input[name="erledigt"]');
      if (fertig) { fertig.checked = !k.dataset.offen; fertig.dispatchEvent(new Event('change')); }
      feld.focus();
    }));
  });
  // Der Knopf sagt, was passiert: „SMS senden und erledigt“ nur mit Haken
  document.querySelectorAll('.tf-sms, .tf-mail').forEach((box) => {
    const fertig = box.querySelector('input[name="erledigt"]');
    const text = box.querySelector('[data-senden-text]');
    if (!fertig || !text) return;
    const ohne = text.textContent.replace(/ und erledigt$/, '');
    const zeigen = () => { text.textContent = ohne + (fertig.checked ? ' und erledigt' : ''); };
    fertig.addEventListener('change', zeigen);
    zeigen();
  });
})();

// Einstellungen: Frühere Links mit Anker (…/einstellungen#leitungen, …/rufgruppen#klingeln) führen in den passenden Bereich.
(() => {
  const anker = location.hash.slice(1);
  if (!anker || !/^[a-z0-9-]+$/.test(anker) || !document.querySelector('.tf-einst') || /[?&]b=/.test(location.search)) return;
  if (/\/einstellungen$/.test(location.pathname)) location.replace(location.pathname + '?b=' + anker);
  else if (/\/rufgruppen$/.test(location.pathname) && (anker === 'klingeln' || anker === 'standards')) location.replace(location.pathname + '?b=reihenfolge');
})();

// Hörprobe der Google-Stimme (Einstellungen → Ansagen und Sprachmenü → Stimme): holt einen festen Beispielsatz von /telefon/stimmprobe, Fehler stehen darunter.
(function () {
  const feld = document.querySelector('[data-stimmprobe]');
  if (!feld) return;
  const knopf = feld.querySelector('[data-stimme-hoeren]');
  const stand = feld.querySelector('[data-stimme-stand]');
  const ton = feld.querySelector('[data-stimme-ton]');
  const wahl = feld.querySelector('select[name=google_stimme]');
  const tempo = feld.closest('form') && feld.closest('form').querySelector('input[name=google_tempo]');
  const anfang = stand.textContent;
  knopf.addEventListener('click', async () => {
    knopf.disabled = true;
    stand.textContent = 'Hörprobe wird geladen …';
    try {
      const q = new URLSearchParams({ stimme: wahl.value, tempo: tempo ? tempo.value.trim() : '' });
      const adresse = feld.dataset.stimmprobe + '?' + q.toString();
      // Erst prüfen (Fehlertext von Google zeigen), dann abspielen – blob:-Adressen verbietet die Sicherheitsregel der Seite.
      const r = await fetch(adresse, { credentials: 'same-origin' });
      if (!r.ok) throw new Error((await r.text()).slice(0, 300) || 'Hörprobe nicht möglich (HTTP ' + r.status + ').');
      ton.src = adresse;
      await ton.play();
      stand.textContent = anfang;
    } catch (e) {
      stand.textContent = e.message;
    } finally {
      knopf.disabled = false;
    }
  });
})();

// „Ablauf anhören“ zum Akuttermin (Sprachablauf): spielt die genannten Ansagen nacheinander, ein zweiter Klick hält an.
(function () {
  const feld = document.querySelector('[data-tf-akut]');
  if (!feld) return;
  const meldung = feld.querySelector('[data-tf-akut-meldung]');
  const ton = new Audio();
  let lauf = null;
  const ende = () => {
    ton.pause();
    if (lauf) lauf.knopf.removeAttribute('aria-pressed');
    lauf = null;
  };
  const weiter = () => {
    const name = lauf && lauf.namen.shift();
    if (!name) { ende(); return; }
    ton.src = feld.dataset.tfAkut + name;
    ton.play().catch(() => { if (lauf) { ende(); meldung.textContent = 'Die Ansage ließ sich nicht abspielen.'; } });
  };
  ton.addEventListener('ended', weiter);
  feld.addEventListener('click', (e) => {
    const knopf = e.target.closest('[data-tf-akut-ton]');
    if (!knopf) return;
    const war = lauf && lauf.knopf === knopf;
    ende();
    if (war) return;
    lauf = { knopf, namen: knopf.dataset.tfAkutTon.split(' ') };
    knopf.setAttribute('aria-pressed', 'true');
    weiter();
  });
})();

// Aufnahmen am Anliegen: Abspielen/Pause, 5 s zurück und vor, 1×/1,5× (im Browser gemerkt); Spulen in der Lautstärkekurve mit Klick, Ziehen, Finger
// oder Pfeiltasten. Es spielt immer nur eine Aufnahme.
(function () {
  const kacheln = document.querySelectorAll('.tf-kachel[data-ton]');   // nicht <body data-ton> der Basis („Ton bei Neuem“)
  if (!kacheln.length) return;
  const zeit = (s) => { s = Math.max(0, Math.round(s || 0)); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); };
  let tempo = 1;
  try { tempo = localStorage.getItem('tf-tempo') === '1.5' ? 1.5 : 1; } catch (e) { /* ohne Speicher: normales Tempo */ }
  const tempoSetzen = () => {
    document.querySelectorAll('[data-ton-audio]').forEach((a) => { a.defaultPlaybackRate = tempo; a.playbackRate = tempo; });
    document.querySelectorAll('[data-ton-tempo]').forEach((x) => x.setAttribute('aria-pressed', Number(x.dataset.tonTempo) === tempo ? 'true' : 'false'));
  };
  kacheln.forEach((k) => {
    const ton = k.querySelector('[data-ton-audio]');
    const knopf = k.querySelector('[data-ton-knopf]');
    const feld = k.querySelector('[data-ton-welle]');
    const anzeige = k.querySelector('[data-ton-zeit]');
    const jetzt = k.querySelector('[data-ton-jetzt]');
    const stand = k.querySelector('.tf-welle-stand');
    const svg = k.querySelector('.tf-welle');
    const breite = svg ? svg.viewBox.baseVal.width : 0;
    const dauer = () => (isFinite(ton.duration) && ton.duration > 0 ? ton.duration : parseFloat(k.dataset.dauer || '0'));
    let ziel = null;   // gewünschte Stelle, solange die Aufnahme noch lädt
    const stelle = () => (ziel !== null ? ziel : ton.currentTime);
    const zeichnen = () => {
      const d = dauer(); const s = stelle();
      if (stand && d > 0) stand.setAttribute('width', String(breite * Math.min(1, s / d)));
      if (anzeige && d > 0) anzeige.textContent = (s > 0 ? zeit(s) + ' / ' : '') + zeit(d);
      if (jetzt) jetzt.textContent = zeit(s);
      if (feld && d > 0) { feld.setAttribute('aria-valuenow', String(Math.round(s))); feld.setAttribute('aria-valuetext', zeit(s) + ' von ' + zeit(d)); }
    };
    const anwenden = () => { if (ziel === null || ton.readyState < 1) return; const z = ziel; ziel = null; ton.currentTime = z; zeichnen(); };
    const springen = (s) => {
      ziel = Math.min(Math.max(0, dauer() - 0.05), Math.max(0, s));
      zeichnen();
      if (ton.readyState >= 1) anwenden(); else if (ton.preload !== 'auto') { ton.preload = 'auto'; ton.load(); }
    };
    const spielen = () => {
      document.querySelectorAll('[data-ton-audio]').forEach((a) => { if (a !== ton) a.pause(); });
      ton.playbackRate = tempo;
      ton.play().catch(() => {});
    };
    const wechseln = () => { if (ton.paused) spielen(); else ton.pause(); };
    knopf.addEventListener('click', wechseln);
    k.querySelectorAll('[data-ton-sprung]').forEach((x) => x.addEventListener('click', () => springen(stelle() + Number(x.dataset.tonSprung))));
    k.querySelectorAll('[data-ton-tempo]').forEach((x) => x.addEventListener('click', () => {
      tempo = Number(x.dataset.tonTempo) === 1.5 ? 1.5 : 1;
      try { localStorage.setItem('tf-tempo', String(tempo)); } catch (e) { /* gilt dann nur für diese Seite */ }
      tempoSetzen();
    }));
    const beschriften = (an) => { k.classList.toggle('spielt', an); const t = knopf.title.replace(/(abspielen|anhalten)$/, an ? 'anhalten' : 'abspielen'); knopf.title = t; knopf.setAttribute('aria-label', t); };
    ton.addEventListener('play', () => beschriften(true));
    ton.addEventListener('pause', () => beschriften(false));
    ton.addEventListener('ended', () => { beschriften(false); ton.currentTime = 0; zeichnen(); });
    ton.addEventListener('timeupdate', zeichnen);
    ton.addEventListener('loadedmetadata', () => { anwenden(); zeichnen(); });
    if (!feld) return;
    const beiZeiger = (ev) => { const r = feld.getBoundingClientRect(); springen(dauer() * Math.min(1, Math.max(0, (ev.clientX - r.left) / r.width))); };
    let zieht = false;
    feld.addEventListener('pointerdown', (ev) => { if (ev.button > 0) return; zieht = true; feld.setPointerCapture(ev.pointerId); beiZeiger(ev); });
    feld.addEventListener('pointermove', (ev) => { if (zieht) beiZeiger(ev); });
    feld.addEventListener('pointerup', (ev) => { if (!zieht) return; zieht = false; beiZeiger(ev); spielen(); });
    feld.addEventListener('pointercancel', () => { zieht = false; });
    feld.addEventListener('keydown', (ev) => {
      if (ev.altKey || ev.ctrlKey || ev.metaKey) return;
      const sprung = {ArrowLeft: -5, ArrowDown: -5, ArrowRight: 5, ArrowUp: 5, PageDown: -15, PageUp: 15}[ev.key];
      if (sprung) springen(stelle() + sprung);
      else if (ev.key === 'Home') springen(0);
      else if (ev.key === 'End') springen(dauer());
      else if (ev.key === ' ' || ev.key === 'Enter') wechseln();
      else return;
      ev.preventDefault(); ev.stopPropagation();
    });
  });
  tempoSetzen();
})();

// Akteneintrag: Bausteine an- und abwählen setzt den Text neu zusammen (Kopf immer, dann Zusammenfassung, Transkription, Erledigt).
(function () {
  document.querySelectorAll('[data-ae]').forEach((box) => {
    const feld = box.querySelector('[data-akte-text]');
    const wahl = box.querySelectorAll('[data-akte-teil]');
    if (!feld) return;
    wahl.forEach((w) => w.addEventListener('change', () => {
      const zeilen = [box.dataset.kopf];
      wahl.forEach((x) => { if (x.checked && x.dataset.text) zeilen.push(x.dataset.text); });
      feld.value = zeilen.join('\n');
    }));
  });
})();

// Felder am Anliegen, die sich erst auf Klick öffnen
(() => {
  document.querySelectorAll('[data-tf-auf]').forEach((k) => k.addEventListener('click', () => {
    const feld = document.getElementById(k.dataset.tfAuf);
    if (!feld) return;
    feld.hidden = !feld.hidden;
    k.setAttribute('aria-expanded', feld.hidden ? 'false' : 'true');
    if (feld.hidden) return;
    // höchstens eine fertige Antwort offen: immer nur ein kräftiger Knopf zum Abschicken
    document.querySelectorAll('.tf-fertig:not([hidden])').forEach((x) => {
      if (x === feld) return;
      x.hidden = true;
      const kn = document.querySelector('[data-tf-auf="' + x.id + '"]');
      if (kn) kn.setAttribute('aria-expanded', 'false');
    });
    feld.scrollIntoView({block: 'nearest'});
    const t = feld.querySelector('textarea, input[type="search"]');
    if (t && window.matchMedia('(hover: hover) and (min-width: 1001px)').matches) {
      t.focus({preventScroll: true});
      if (t.type === 'search') t.select();   // Name ist vorbelegt: gleich überschreiben, nicht davor schreiben
    }
  }));
})();

// „Antworten“: Schreibfeld der Basis (.ph-antwort) mit einem Formular je Weg. Beim Wechsel wandert der geschriebene Text mit; eine unberührte Vorlage bleibt bei ihrem Weg.
(() => {
  const feld = document.getElementById('tf-schreiben');
  if (!feld) return;
  const teil = (weg) => feld.querySelector('[data-weg-teil="' + weg + '"]');
  const aus = (weg, was) => { const t = teil(weg); return t ? t.querySelector(was) : null; };
  const TEXT = 'textarea[name="text"]';
  let jetzt = (feld.querySelector('.ph-aw-wege [aria-pressed="true"]') || {dataset: {}}).dataset.weg || '';
  const laenge = (t) => { t.setCustomValidity(t.value.length > t.maxLength ? 'Auf diesem Weg gehen höchstens ' + t.maxLength + ' Zeichen, der Text hat ' + t.value.length + '.' : ''); };
  feld.addEventListener('input', (e) => { if (e.target.matches(TEXT) && e.target.maxLength > 0) laenge(e.target); });
  feld.addEventListener('ph-weg', (e) => {
    const neu = e.detail.weg, von = aus(jetzt, TEXT), nach = aus(neu, TEXT);
    if (neu === jetzt) return;
    if (von && nach && von.value !== von.defaultValue) {
      nach.value = von.value;
      const a = aus(jetzt, 'input[name="erledigt"]'), b = aus(neu, 'input[name="erledigt"]');
      if (a && b) { b.checked = a.checked; b.dispatchEvent(new Event('change', {bubbles: true})); }
      teil(neu).querySelectorAll('[data-sms-text]').forEach((x) => x.classList.toggle('on', x.dataset.smsText === nach.value));
    }
    jetzt = neu;
    if (nach) { nach.dispatchEvent(new Event('input', {bubbles: true})); if (!feld.hidden && window.matchMedia('(hover: hover)').matches) nach.focus({preventScroll: true}); }
    if (window.Praxisherz.handyPruefen) window.Praxisherz.handyPruefen(feld);
  });
  feld.addEventListener('ph-antwort-auf', () => {
    // höchstens eine fertige Antwort offen: immer nur ein kräftiger Knopf zum Abschicken
    document.querySelectorAll('.tf-fertig:not([hidden])').forEach((x) => {
      x.hidden = true;
      const k = document.querySelector('[data-tf-auf="' + x.id + '"]');
      if (k) k.setAttribute('aria-expanded', 'false');
    });
  });
  // Nach einer Ablehnung oder „Rückgängig“ ist das Feld gleich offen: Die Meldung gehört hinein, am Handy deckt es sonst alles zu
  document.addEventListener('DOMContentLoaded', () => setTimeout(() => {
    if (feld.hidden) return;
    document.querySelectorAll('main p.error:not([hidden]), main p.notice[role="status"]').forEach((p) => { if (!feld.contains(p)) feld.querySelector('header').after(p); });
  }, 0));

  // KIM-Adresse aus dem KIM-Verzeichnis übernommen: Der Weg KIM kommt dazu, Getipptes bleibt
  document.addEventListener('ph-kim-kontakt', (e) => {
    const d = e.detail || {}, t = teil('kim');
    document.querySelectorAll('.tf-kontakt-neu').forEach((k) => { k.hidden = true; });
    if (!d.kim || !t || !t.hasAttribute('data-tf-kim-fehlt')) return;
    t.removeAttribute('data-tf-kim-fehlt');
    t.querySelector('[name="kim_an"]').value = d.kim;
    t.querySelector('[name="kim_rid"]').value = d.rid;
    t.querySelector('[data-tf-kim-name]').textContent = d.name || '';
    t.querySelector('[data-tf-kim-adr]').textContent = d.kim;
    feld.querySelector('.ph-aw-wege [data-weg="kim"]').hidden = false;
    document.querySelectorAll('.tf-vorgang [data-kim-suche]').forEach((k) => { k.hidden = true; });
    const knopf = document.querySelector('.tf-vorgang [data-antwort-auf="tf-schreiben"][hidden]');
    if (knopf) knopf.hidden = false;
    if (!feld.hidden || knopf) window.Praxisherz.antwort.weg(feld, 'kim');
    if (knopf) window.Praxisherz.antwort.zeigen(feld, true);
  });

  // PDFs zur KIM-Nachricht: gleich hochladen (roh), ✕ nimmt eins wieder weg. Der Server prüft Art, Zahl und Größe noch einmal.
  feld.querySelectorAll('[data-tf-pdf]').forEach((box) => {
    const form = box.closest('form'), liste = box.querySelector('ul'), dazu = box.querySelector('.tf-pdf-dazu'), datei = box.querySelector('input[type="file"]'), fehler = box.querySelector('.error');
    const marken = box.querySelector('[data-tf-pdf-marken]'), zahl = Number(box.dataset.zahl), max = Number(box.dataset.max), senden = form.querySelector('[data-tf-senden]');
    const sagen = (t) => { fehler.textContent = t; fehler.hidden = t === ''; };
    const chip = (x) => {
      const li = document.createElement('li'); li.dataset.nr = x.nr; li.append(x.name);
      const k = document.createElement('button'); k.type = 'button'; k.textContent = '✕'; k.setAttribute('aria-label', x.name + ' entfernen'); li.append(k);
      return li;
    };
    const voll = () => { dazu.hidden = liste.querySelectorAll('li[data-nr]').length >= zahl; };
    const zeigen = (da) => {
      liste.querySelectorAll('li[data-nr]').forEach((li) => li.remove());
      da.forEach((x) => dazu.before(chip(x)));
      marken.value = da.map((x) => x.nr).join(','); voll();
    };
    const fragen = (mehr, kopf, inhalt) => fetch(box.dataset.ziel + mehr, {method: 'POST', credentials: 'same-origin', cache: 'no-store', body: inhalt,
      headers: Object.assign({'X-Praxisherz-CSRF': form.elements['praxisherz-csrf'].value, 'Content-Type': 'application/octet-stream'}, kopf)})
      .then((a) => a.json().catch(() => ({}))).then((j) => { if (!j.ok || !Array.isArray(j.liste)) throw new Error(j.fehler || ''); zeigen(j.liste); });
    datei.addEventListener('change', async () => {
      const neue = [...datei.files]; datei.value = ''; sagen('');
      senden.disabled = true;
      for (const f of neue) {
        const wartet = document.createElement('li'); wartet.textContent = f.name + ' wird geladen …'; dazu.before(wartet);
        try {
          if (f.size > max) throw new Error(f.name + ' ist zu groß. Höchstens ' + Math.max(1, Math.floor(max / 1048576)) + ' MB.');
          await fragen('', {'X-Telefon-Datei': encodeURIComponent(f.name.slice(0, 200))}, f);
        } catch (e) { sagen(e instanceof TypeError || !e.message ? f.name + ' ließ sich nicht anhängen. Bitte noch einmal versuchen.' : e.message); wartet.remove(); break; }
        wartet.remove();
      }
      senden.disabled = false;
    });
    box.addEventListener('click', (e) => {
      const k = e.target.closest('li button');
      if (!k) return;
      if (k.closest('.tf-pdf-dazu')) { datei.click(); return; }
      sagen(''); k.disabled = true;
      fragen('&weg=' + k.closest('li').dataset.nr, {}).catch(() => { k.disabled = false; sagen('Das PDF ließ sich nicht entfernen. Bitte noch einmal versuchen.'); });
    });
    voll();
  });
})();

// „Kopieren“ an Medikamenten und Überweisungen (für T2med)
(() => {
  document.querySelectorAll('[data-kopieren]').forEach((k) => k.addEventListener('click', () => {
    const text = k.dataset.kopieren;
    const alt = () => { const t = document.createElement('textarea'); t.value = text; t.className = 'sr-only'; document.body.appendChild(t); t.select(); let ok = false; try { ok = document.execCommand('copy'); } catch (e) { ok = false; } t.remove(); return ok; };
    const zeigen = (ok) => { const s = k.querySelector('span'); if (!s) return; s.textContent = ok ? 'Kopiert' : 'Nicht möglich'; setTimeout(() => { s.textContent = 'Kopieren'; }, 1600); };
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(text).then(() => zeigen(true), () => zeigen(alt())); else zeigen(alt());
  }));
})();

// Text der KI direkt ändern: anklicken, tippen, beim Verlassen gespeichert, Esc verwirft. Hat inzwischen jemand anders geändert, wird gefragt statt überschrieben.
(() => {
  const felder = document.querySelectorAll('[data-ki-text]');
  if (!felder.length) return;
  const csrf = (document.querySelector('input[name="praxisherz-csrf"]') || {}).value || '';
  let laeuft = null;   // Speichern unterwegs: Knopfdruck und Verweis warten darauf, damit z. B. der Akteneintrag den neuen Text hat und nichts verloren geht
  // Solange die Maustaste gedrückt ist, klappt nichts zusammen: Sonst rutscht der Knopf weg, bevor man loslässt, und der Klick geht ins Leere.
  let gedrueckt = null; let loslassen = null;
  const losgelassen = () => gedrueckt || Promise.resolve();
  const los = () => { if (loslassen) { const f = loslassen; gedrueckt = null; loslassen = null; setTimeout(f, 0); } };
  document.addEventListener('mousedown', () => { if (!gedrueckt) gedrueckt = new Promise((r) => { loslassen = r; }); }, true);
  ['click', 'dragend', 'contextmenu'].forEach((n) => document.addEventListener(n, los, true));
  window.addEventListener('mouseup', () => setTimeout(los, 60), true);   // ohne Klick (daneben losgelassen)
  window.addEventListener('blur', los);
  const offen = [];   // je Feld: beim Verlassen der Seite noch zu speichern?
  const akteNeu = (teile) => document.querySelectorAll('[data-ae]').forEach((box) => {
    const text = box.querySelector('[data-akte-text]');
    ['ki', 'text'].forEach((n) => {
      const w = box.querySelector('[data-akte-teil="' + n + '"]');
      if (!w || typeof teile[n] !== 'string') return;
      const vorher = w.dataset.text || '';
      w.dataset.text = teile[n];
      if (w.checked && text && vorher && text.value.includes(vorher)) text.value = text.value.replace(vorher, () => teile[n]);
    });
  });
  felder.forEach((box) => {
    const zeigen = box.querySelector('[data-ki-zeigen]');
    const hinweis = box.querySelector('[data-ki-geaendert]');
    const wer = box.querySelector('[data-ki-wer]');
    let feld = null; let meldung = null; let gesendet = null;
    const melden = (text, knoepfe) => {
      if (meldung) meldung.remove();
      meldung = null;
      if (!text) return;
      meldung = document.createElement('div');
      meldung.className = 'tf-ki-meldung'; meldung.setAttribute('role', 'alert');
      const p = document.createElement('p'); p.textContent = text; meldung.appendChild(p);
      (knoepfe || []).forEach(([t, f]) => { const k = document.createElement('button'); k.type = 'button'; k.className = 'small secondary'; k.textContent = t; k.addEventListener('mousedown', (e) => e.preventDefault()); k.addEventListener('click', f); meldung.appendChild(k); });
      box.appendChild(meldung);
    };
    const schliessen = () => { if (feld) { const f = feld; feld = null; f.remove(); } zeigen.hidden = false; };
    const uebernehmen = (d) => {
      box.dataset.stand = d.stand; box.dataset.roh = d.text; zeigen.innerHTML = d.html;   // vom Server fertig maskiert (Ki::alsHtml)
      if (hinweis) hinweis.hidden = !d.geaendert;
      if (wer) wer.textContent = d.geaendert ? 'geändert von ' + d.von : '';
      akteNeu(d.akte || {});
    };
    const senden = (daten) => {
      const auftrag = fetch(box.dataset.ziel, {method: 'POST', credentials: 'same-origin', keepalive: true, headers: {'Content-Type': 'application/json', 'X-Praxisherz-CSRF': csrf},
        body: JSON.stringify(Object.assign({id: box.dataset.id, was: box.dataset.kiText, stand: box.dataset.stand}, daten))})
        .then((r) => r.json().then((d) => ({status: r.status, d})))
        .then((x) => losgelassen().then(() => x))
        .then(({status, d}) => {
          if (status === 200) { melden(''); uebernehmen(d); schliessen(); return true; }
          if (status === 409 && d.konflikt) {
            const mein = daten.original ? null : daten.text;
            melden((d.von ? d.von + ' hat' : 'Jemand hat') + ' diesen Text inzwischen geändert: „' + d.text + '“', [
              [mein === null ? 'KI-Text trotzdem wiederherstellen' : 'Meinen Text speichern', () => { box.dataset.stand = d.stand; senden(daten); }],
              ['Den anderen behalten', () => { melden(''); uebernehmen(Object.assign({geaendert: true}, d)); schliessen(); }]]);
            return false;
          }
          melden(d.fehler || 'Nicht gespeichert.', [['Noch einmal versuchen', () => senden(daten)]]);
          return false;
        })
        .catch(() => { melden('Nicht gespeichert: keine Verbindung zum Server.', [['Noch einmal versuchen', () => senden(daten)]]); return false; })
        .then((ok) => { if (laeuft === auftrag) laeuft = null; return ok; });
      laeuft = auftrag;
      return auftrag;
    };
    const speichern = () => {
      if (!feld || meldung) return;   // solange eine Frage offen ist, entscheidet der Knopf
      const text = feld.value.trim();
      if (text === '' || text === box.dataset.roh.trim()) { const f = feld; losgelassen().then(() => { if (feld === f && document.activeElement !== f) schliessen(); }); return; }
      if (laeuft && gesendet === text) return;
      gesendet = text;
      senden({text}).then(() => { gesendet = null; });
    };
    offen.push(() => { if (!feld) return false; const t = feld.value.trim(); if (t === '' || t === box.dataset.roh.trim()) return false; if (meldung) return true; speichern(); return false; });
    const oeffnen = () => {
      if (feld) return;
      feld = document.createElement('textarea');
      feld.value = box.dataset.roh; feld.maxLength = 1900; feld.setAttribute('aria-label', 'Text ändern'); feld.className = 'tf-ki-eingabe';
      feld.rows = Math.min(14, Math.max(3, Math.ceil(zeigen.offsetHeight / 22) + 1));
      zeigen.hidden = true; zeigen.after(feld);
      feld.addEventListener('blur', speichern);
      feld.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); melden(''); schliessen(); zeigen.focus(); }
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); feld.blur(); }
      });
      feld.focus();
    };
    if (!zeigen) return;
    zeigen.addEventListener('click', () => { if (String(window.getSelection()) === '') oeffnen(); });   // Markieren zum Kopieren bleibt möglich
    zeigen.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); oeffnen(); } });
    const original = box.querySelector('[data-ki-original]');
    if (original) original.addEventListener('click', () => { schliessen(); senden({original: true}); });
    const stift = box.parentElement.querySelector('[data-ki-stift]');
    if (stift) { stift.addEventListener('mousedown', (e) => e.preventDefault()); stift.addEventListener('click', () => { if (feld) feld.blur(); else oeffnen(); }); }
  });
  document.addEventListener('submit', (e) => {
    if (!laeuft) return;
    e.preventDefault(); e.stopImmediatePropagation();
    const f = e.target; const k = e.submitter;
    laeuft.then((ok) => { if (ok) f.requestSubmit(k || undefined); });
  }, true);
  // Verweise (nächstes Anliegen in der Liste, Reiter …) warten ebenfalls; scheitert das Speichern, bleibt man auf der Seite und sieht warum
  document.addEventListener('click', (e) => {
    const a = e.target.closest && e.target.closest('a[href]');
    if (!laeuft || !a || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || (a.target && a.target !== '_self')) return;
    e.preventDefault(); e.stopPropagation();
    laeuft.then((ok) => { if (ok) location.href = a.href; });
  }, true);
  // Neu laden oder Tab schließen mit offenem Feld: noch speichern; ist eine Frage offen (jemand anders hat geändert, keine Verbindung), nachfragen
  window.addEventListener('beforeunload', (e) => { if (offen.map((f) => f()).includes(true)) { e.preventDefault(); e.returnValue = ''; } });
  window.addEventListener('pagehide', () => offen.forEach((f) => f()));
})();

// Nach „Erledigt“ öffnet sich das nächste Anliegen: das nächste, das in der Liste gerade zu sehen ist (Filterblasen, Suche)
(() => {
  const liste = document.getElementById('tf-liste');
  if (!liste) return;
  document.addEventListener('submit', (e) => {
    const feld = e.target.querySelector && e.target.querySelector('input[name="naechstes"]');
    const aktiv = liste.querySelector('.vg-zeile.aktiv');
    if (!feld || !aktiv) return;
    const zeilen = [...liste.querySelectorAll('.vg-zeile')];
    const i = zeilen.indexOf(aktiv);
    const naechste = zeilen.slice(i + 1).find((z) => !z.hidden) || zeilen.slice(0, i).reverse().find((z) => !z.hidden);
    if (naechste) feld.value = new URL(naechste.href, location.href).searchParams.get('id') || feld.value;
  }, true);
  // „Antwort zurücknehmen“ gilt nur kurz
  const rueck = document.querySelector('[data-tf-rueck]');   // nur der Knopf verschwindet, die Bestätigung bleibt
  if (rueck) setTimeout(() => rueck.remove(), Number(rueck.dataset.tfRueck || 120) * 1000);
})();

// Anliegen aufschreiben: Patient aus dem Verzeichnis oder aus dem laufenden Gespräch; wer den Namen danach ändert, löst die Zuordnung wieder.
(() => {
  const form = document.querySelector('[data-tf-hand]');
  if (!form) return;
  const name = form.querySelector('input[name="name"]');
  const nummer = form.querySelector('[data-tf-hand-nummer]');
  const zeile = form.querySelector('[data-tf-hand-gewaehlt]');
  const setzen = (nr, n, geburt) => {
    nummer.value = nr; if (nr) name.value = n;
    if (zeile) { zeile.hidden = !nr; zeile.textContent = nr ? 'Aus dem Patientenverzeichnis: Nr. ' + nr + (geburt ? ', geb. ' + geburt : '') : ''; }
    form.querySelectorAll('[data-tf-hand-patient]').forEach((x) => x.classList.toggle('on', nr !== '' && x.dataset.tfHandPatient === nr));
  };
  form.querySelectorAll('[data-tf-hand-patient]').forEach((x) => x.addEventListener('click', () => setzen(x.dataset.tfHandPatient, x.dataset.name, '')));
  name.addEventListener('input', () => { if (nummer.value) setzen('', '', ''); });
  if (nummer.value) setzen(nummer.value, name.value, '');
  // Am PC gleich losschreiben: Pfeiltasten wählen die Art, Tab führt zur Notiz
  const art = form.querySelector('input[name="art"]:checked') || form.querySelector('input[name="art"]');
  if (art && window.matchMedia('(hover: hover) and (min-width: 1001px)').matches) art.focus({preventScroll: true, focusVisible: true});
  if (name.hasAttribute('data-tf-hand-suche') && window.Praxisherz && window.Praxisherz.telefonbuchSuche) {
    window.Praxisherz.telefonbuchSuche(name, {nach: name, nichts: 'Nicht im Verzeichnis. Der Name wird so übernommen, wie er hier steht.',
      waehlen: (p) => setzen(String(p.nummer || ''), [p.vorname, p.nachname].filter(Boolean).join(' '), (p.geburt || '').split('-').reverse().join('.'))});
  }
})();

// „Mein Telefon“: die Wahl gilt sofort beim Auswählen (der Knopf „Speichern“ bleibt nur ohne Skript).
(() => {
  document.querySelectorAll('form[data-tf-sofort]').forEach((f) => {
    const w = f.querySelector('select');
    const k = f.querySelector('button[type="submit"]');
    if (!w || !k) return;
    k.hidden = true;
    w.addEventListener('change', () => { if (f.requestSubmit) f.requestSubmit(k); else f.submit(); });
  });
})();

// Aufklappfelder am Anliegen (Wieder vorlegen, Arzt fragen) und in der Leiste: Klick daneben oder Esc schließt sie; immer nur eines offen.
(() => {
  const alle = () => document.querySelectorAll('details.tf-auf[open], details.tf-wv-mehr[open], details.tf-leiste-mein[open]');
  document.addEventListener('click', (e) => alle().forEach((d) => { if (!d.contains(e.target)) d.open = false; }));
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') alle().forEach((d) => { d.open = false; const s = d.querySelector('summary'); if (s && d.contains(document.activeElement)) s.focus(); }); });
})();

// Firmware der Telefone hochladen (Einstellungen → Telefone → Firmware): roh in Teilen, mit Fortschritt.
(() => {
  const box = document.querySelector('[data-tf-firmware]');
  if (!box || !window.fetch) return;
  const modell = box.querySelector('[data-fw-modell]');
  const datei = box.querySelector('[data-fw-datei]');
  const knopf = box.querySelector('[data-fw-senden]');
  const balken = box.querySelector('[data-fw-balken]');
  const stand = box.querySelector('[data-fw-stand]');
  const teil = Number(box.dataset.teil) || 4194304;
  const sagen = (text, fehler) => { stand.textContent = text; stand.classList.toggle('fehler', !!fehler); stand.classList.toggle('muted', !fehler); };
  knopf.addEventListener('click', async () => {
    const m = modell.value.trim().toUpperCase();
    const d = datei.files && datei.files[0];
    if (!/^[A-Z][A-Z0-9]{1,9}$/.test(m)) { sagen('Bitte das Modell angeben, z. B. D735.', true); modell.focus(); return; }
    if (!d) { sagen('Bitte die Firmware-Datei wählen.', true); return; }
    if (d.size > Number(box.dataset.max)) { sagen('Die Datei ist zu groß.', true); return; }
    knopf.disabled = true; balken.hidden = false; balken.value = 0;
    try {
      for (let von = 0; von < d.size; von += teil) {
        const r = await fetch(box.dataset.tfFirmware + '?modell=' + encodeURIComponent(m) + '&von=' + von + '&gesamt=' + d.size, {method: 'POST', credentials: 'same-origin',
          headers: {'Content-Type': 'application/octet-stream', 'X-Praxisherz-CSRF': box.dataset.csrf, 'X-Telefon-Datei': encodeURIComponent(d.name)}, body: d.slice(von, von + teil)});
        const j = await r.json().catch(() => ({}));
        if (!r.ok || !j.ok) throw new Error(j.fehler || 'Hochladen nicht möglich (HTTP ' + r.status + ').');
        balken.value = Math.round(100 * j.stand / d.size);
        sagen('Wird hochgeladen … ' + balken.value + ' %');
      }
      sagen('Hochgeladen. Die Seite wird neu geladen …');
      location.reload();
    } catch (e) {
      sagen(e.message || 'Keine Verbindung zum Server.', true);
      knopf.disabled = false;
    }
  });
})();

// SMS an Patienten ohne Aufruf aus T2med: Patientenwahl der Basis (Telefonbuch oder von Hand, gilt im ganzen Tab). Mit Patientennummer
// lädt die Seite mit ?nr= neu und zeigt dessen Handynummern aus dem Telefonbuch; ohne Nummer bleibt nur die Eingabe von Hand.
(() => {
  const box = document.getElementById('tf-sms-wahl');
  if (!box || !window.Praxisherz || !window.Praxisherz.patientWahl) return;
  const basis = location.pathname.replace(/^(\/[a-z0-9-]+).*$/, '$1');
  const csrf = (document.querySelector('input[name="praxisherz-csrf"]') || {}).value || '';
  const jetzt = box.dataset.nr || '';
  const gehe = (nr) => { if (nr !== jetzt) location.href = basis + '/sms' + (nr ? '?nr=' + encodeURIComponent(nr) : ''); };
  window.Praxisherz.patientWahl(box, {modul: 'telefon', csrf,
    waehlen: (p) => gehe(p.nummer || ''),
    entfernen: () => gehe('')});
})();

// Warteschlange → Reihenfolge: „nacheinander“ zeigt die Reihe; verschieben per Ziehen, Pfeilknöpfe oder Alt + Pfeil; Summe der Sekunden mitrechnen.
(() => {
  const liste = document.querySelector('[data-tf-reihe]');
  if (!liste) return;
  const bereich = document.querySelector('[data-tf-nacheinander]');
  const summe = document.querySelector('[data-tf-reihe-summe]');
  document.querySelectorAll('[data-tf-klingeln-art]').forEach((r) => r.addEventListener('change', () => { bereich.hidden = !(r.checked && r.value === 'nacheinander'); }));
  const rechnen = () => {
    const s = [...liste.querySelectorAll('input[name="sekunden[]"]')].reduce((a, e) => a + (parseInt(e.value, 10) || 0), 0);
    if (summe) summe.textContent = 'Nach ' + s + ' Sekunden beginnt die Reihe von vorn.' + (s > 600 ? ' Höchstens 600 Sekunden zusammen.' : '');
  };
  const schieben = (li, hoch) => {
    const ziel = hoch ? li.previousElementSibling : li.nextElementSibling;
    if (!ziel) return;
    liste.insertBefore(li, hoch ? ziel : ziel.nextElementSibling);
  };
  liste.addEventListener('input', rechnen);
  liste.addEventListener('click', (e) => {
    const k = e.target.closest('[data-tf-reihe-hoch],[data-tf-reihe-runter]');
    if (!k) return;
    schieben(k.closest('li'), k.hasAttribute('data-tf-reihe-hoch'));
    k.focus();
  });
  liste.addEventListener('keydown', (e) => {
    if (!e.altKey || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
    const li = e.target.closest('li');
    if (!li) return;
    e.preventDefault();
    schieben(li, e.key === 'ArrowUp');
    e.target.focus();
  });
  let gezogen = null;
  liste.addEventListener('dragstart', (e) => { gezogen = e.target.closest('li'); if (gezogen) { gezogen.classList.add('zieht'); e.dataTransfer.effectAllowed = 'move'; } });
  liste.addEventListener('dragend', () => { if (gezogen) gezogen.classList.remove('zieht'); gezogen = null; });
  liste.addEventListener('dragover', (e) => {
    const li = e.target.closest('li');
    if (!gezogen || !li || li === gezogen) return;
    e.preventDefault();
    const r = li.getBoundingClientRect();
    liste.insertBefore(gezogen, e.clientY < r.top + r.height / 2 ? li : li.nextElementSibling);
  });
})();

// Patient zum Anliegen wählen: gemeinsames Suchfeld der Basis (Praxisherz.telefonbuchSuche, Regeln in docs/MODUL-GESTALTUNG.md „Patient wählen“).
(() => {
  const ps = document.querySelector('[data-tf-psuche]');
  if (!ps || !window.Praxisherz || !window.Praxisherz.telefonbuchSuche) return;
  const feld = ps.querySelector('[data-tf-psuche-feld]');
  const nummer = ps.querySelector('[data-tf-pnummer]');
  const suche = window.Praxisherz.telefonbuchSuche(feld, {
    liste: document.querySelector('[data-tf-ptreffer]'), nach: feld.closest('label'),      // leere Karte: Treffer unter der Karte, sonst unter dem Feld
    nichts: 'Nicht im Verzeichnis gefunden. Bitte anders suchen oder die Akte in T2med öffnen.',
    waehlen: (p) => { if (!p.nummer) return; nummer.value = p.nummer; const f = nummer.form; if (f.requestSubmit) f.requestSubmit(); else f.submit(); }
  });
  if (!suche) return;
  ps.hidden = false;
  const auf = ps.closest('details');
  // am Handy nicht von selbst ins Feld springen: die Tastatur verdeckte sonst das Anliegen
  const pc = window.matchMedia('(hover: hover) and (min-width: 1001px)');
  if (auf) auf.addEventListener('toggle', () => { if (auf.open && pc.matches) { feld.focus({preventScroll: true}); feld.select(); } });
})();

// Andere Stimme, anderes Tempo oder andere Sprachausgabe: Rückfrage vor dem Speichern, denn danach werden alle Ansagen neu gesprochen
// (auch Urlaub, Vertretung, Feiertage; Wunsch des Nutzers 19.12.2026). Die Rückfrage selbst stellt core.js (data-frage am Formular).
(() => {
  const felder = document.querySelectorAll('select[name="google_stimme"], input[name="google_tempo"], select[name="tts"]');
  felder.forEach((f) => {
    const form = f.form;
    if (!form) return;
    const vorher = f.value;
    const pruefen = () => {
      const geaendert = Array.from(form.querySelectorAll('select[name="google_stimme"], input[name="google_tempo"], select[name="tts"]')).some((x) => x.dataset.vorher !== undefined && x.value !== x.dataset.vorher);
      if (geaendert) form.setAttribute('data-frage', 'Stimme geändert: Alle Ansagen werden neu gesprochen, auch Urlaub, Vertretung und Feiertage. Das dauert einige Minuten (bei Google viele Anfragen). Speichern?');
      else form.removeAttribute('data-frage');
    };
    f.dataset.vorher = vorher;
    f.addEventListener('change', pruefen);
    f.addEventListener('input', pruefen);
  });
})();

// „Telefon auswählen“ an der Meldung: öffnet die Auswahl oben in der Leiste
(() => {
  const auf = () => {
    const d = document.querySelector('.tf-mein-wahl');
    if (!d) return;
    d.open = true;
    d.scrollIntoView({block: 'center'});
    const w = d.querySelector('select, a[href]');
    if (w) w.focus({preventScroll: true});
  };
  document.querySelectorAll('[data-tf-telefonwahl]').forEach((k) => k.addEventListener('click', (e) => {
    e.stopPropagation();   // sonst schließt „Klick daneben“ das Feld gleich wieder
    auf();
  }));
  if (location.hash === '#mein-telefon') auf();   // Link von einer anderen Seite
})();

// Gehört die gewählte Nummer oder Adresse einem Heim, fragt der Senden-Knopf nach (Seite „SMS“, SMS und E-Mail am Anliegen): data-sms-frage steht an der Nummer
// bzw. Auswahl, eine neu getippte prüft der Server.
(() => {
  const ziel = (form) => {
    const frei = form.elements.an_frei, an = form.elements.an;
    if (frei && frei.value.trim() !== '') return frei.value === frei.defaultValue ? frei : null;
    if (!an) return null;
    if (an.tagName === 'SELECT') return an.selectedOptions[0];
    return form.querySelector('input[name="an"]:checked') || (an.type === 'text' && an.value === an.defaultValue ? an : null);
  };
  // Von Hand getippte Nummer: Ob sie zum Patienten gehört, weiß hier niemand, deshalb fragt der Knopf nach (data-sms-frei)
  const getippt = (form) => {
    const frei = form.elements.an_frei, an = form.elements.an;
    if (frei) return frei.value.trim() !== '' && frei.value !== frei.defaultValue ? frei.dataset.smsFrei || '' : '';
    return an && an.type === 'text' && an.value !== an.defaultValue ? an.dataset.smsFrei || '' : '';
  };
  const pruefen = (e) => {
    const form = e.target.closest && e.target.closest('.tf-sms-neu form, .tf-sms form, .tf-mail form');
    const knopf = form && form.querySelector('[data-sms-frage], [data-sms-frei], [data-sms-stimmt]') && form.querySelector('button[data-handy], button[data-tf-senden]');
    if (!knopf) return;
    const wahl = ziel(form), haken = form.elements.stimmt;
    const frage = (wahl && wahl.dataset.smsFrage) || getippt(form) || (haken && !haken.checked ? haken.dataset.smsStimmt : '');
    if (frage) knopf.setAttribute('data-frage', frage); else knopf.removeAttribute('data-frage');
  };
  document.addEventListener('input', pruefen);
  document.addEventListener('change', pruefen);
})();
