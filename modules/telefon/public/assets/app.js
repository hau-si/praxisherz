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
        if (r.ok && r.j && r.j.ok) { location.href = location.pathname + '?hochgeladen=1#wartemusik'; return; }
        status.textContent = (r.j && r.j.fehler) || ('Das Hochladen hat nicht geklappt (HTTP ' + r.status + ').');
        los.disabled = false;
      })
      .catch(() => { status.textContent = 'Keine Verbindung zum Server. Bitte noch einmal versuchen.'; los.disabled = false; });
  });
})();
// Vorgänge: alle 20 Sekunden nur die Anzahl abfragen; bei neuen Vorgängen Hinweis zeigen und kurz piepen (kein Neuladen, damit
// angefangene Kommentare und SMS-Texte nicht verloren gehen). Läuft mit Absicht auch im Hintergrund-Tab weiter: Der Ton soll
// neue Anliegen melden, während an einem anderen Fenster gearbeitet wird (Wunsch des Nutzers).
(() => {
  const seite = document.getElementById('tf-vorgaenge');
  if (!seite || !window.fetch) return;
  let neu = Number(seite.dataset.neu || 0);
  const hinweis = seite.querySelector('.tf-neu-hinweis');
  const piep = () => {
    try {
      const ctx = new (window.AudioContext || window.webkitAudioContext)();
      const o = ctx.createOscillator(); const g = ctx.createGain();
      o.frequency.value = 880; g.gain.value = 0.08; o.connect(g); g.connect(ctx.destination);
      o.start(); o.stop(ctx.currentTime + 0.25);
    } catch (e) { /* Ton ist nur eine Hilfe */ }
  };
  setInterval(() => {
    fetch(seite.dataset.anzahl, {credentials: 'same-origin', cache: 'no-store', headers: {'X-Praxisherz-Hintergrund': '1'}}).then(r => r.ok ? r.json() : null).then(d => {
      if (!d || typeof d.neu !== 'number') return;
      if (d.neu > neu && hinweis) { hinweis.hidden = false; piep(); document.title = '(' + d.neu + ') ' + document.title.replace(/^\(\d+\) /, ''); }
      neu = d.neu;
    }).catch(() => {});
  }, 20000);
})();
// Anrufe: Live-Teil alle 3 Sekunden neu laden (nur wenn die Seite sichtbar ist).
(() => {
  const live = document.getElementById('tf-anrufe-live');
  if (!live || !window.fetch) return;
  setInterval(() => {
    if (document.hidden) return;
    fetch(live.dataset.quelle, {credentials: 'same-origin', cache: 'no-store', headers: {'X-Praxisherz-Hintergrund': '1'}}).then(r => r.ok ? r.text() : null).then(t => { if (t !== null) live.innerHTML = t; }).catch(() => {});
  }, 3000);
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
  const hinweis = (text, fehler, link) => {
    let h = document.getElementById('tf-hinweis');
    if (!h) { h = document.createElement('div'); h.id = 'tf-hinweis'; document.body.appendChild(h); }
    h.setAttribute('role', fehler ? 'alert' : 'status');
    h.className = 'tf-hinweis ' + (fehler ? 'error' : 'notice');
    h.textContent = text;
    if (link) { const a = document.createElement('a'); a.href = link; a.textContent = ' Jetzt wählen'; h.appendChild(a); }
    h.hidden = false;
    clearTimeout(h._t); if (!fehler) h._t = setTimeout(() => { h.hidden = true; }, 4000); // Fehler bleiben stehen (bis zur nächsten Meldung)
  };
  const post = (url, daten, kopf) => fetch(url, {method: 'POST', credentials: 'same-origin', headers: Object.assign({'Content-Type': 'application/json', Accept: 'application/json'}, kopf || {}), body: JSON.stringify(daten)})
    .then(r => r.text().then(t => { let j = null; try { j = JSON.parse(t); } catch (e) { j = null; } return {ok: r.ok, status: r.status, j: j || {}}; }));
  // Akte in T2med öffnen: über die Basis an den Praxisherz-Agent des eigenen PCs.
  const akte = (nr) => post('/arbeitsplatz/akte', {modul: 'telefon', csrf: csrf, patientennummer: String(nr)})
    .then(r => r.ok ? hinweis('Akte wird in T2med geöffnet (' + (r.j.platz || 'dieser PC') + ').') : hinweis(r.j.error || ('Akte öffnen nicht möglich (HTTP ' + r.status + ').'), true, r.j.waehlen))
    .catch(() => hinweis('Keine Verbindung zum Server.', true));
  const waehlen = (nr) => post(box.dataset.waehlen, {nummer: nr}, {'X-Praxisherz-CSRF': csrf})
    .then(r => hinweis(r.ok ? r.j.meldung : (r.j.fehler || 'Wählen nicht möglich.'), !r.ok)).catch(() => hinweis('Keine Verbindung zum Server.', true));
  document.addEventListener('click', (e) => {
    const a = e.target.closest('.tf-akte');
    if (a) { e.preventDefault(); akte(a.dataset.akte); return; }
    const w = e.target.closest('.tf-tel-waehlen');
    if (w) { e.preventDefault(); waehlen(w.dataset.nummer); return; }
    const s = e.target.closest('.tf-suchen');
    if (s && box) { const f = box.querySelector('input'); f.value = s.dataset.suche; f.focus(); f.dispatchEvent(new Event('input')); }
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
    const zeigen = (d) => {
      liste.innerHTML = ''; aktiv = -1;
      if (!d.verzeichnis) { liste.innerHTML = '<p class="muted">Das Telefonbuch ist noch leer (Seite „Telefonbuch“).</p>'; liste.hidden = false; return; }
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
        const a = z && z.querySelector('.tf-akte');
        if (a) akte(a.dataset.akte);
      } else if (e.key === 'Escape') { liste.hidden = true; }
    });
    document.addEventListener('click', (e) => { if (!box.contains(e.target)) liste.hidden = true; });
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
      formPost('/patient-vergessen', {}).then((a) => { if (!a.ok) return; if (PH.lesen()) weiter(); else location.reload(); }).catch(() => {});
      return;
    }
    weiter();
  };
  // Aufruf aus T2med: „Telefonverzeichnis laden“ (Schritt für Schritt) oder „Akteneintrag aus Telefon“ (Server antwortet mit akte/weiter).
  // Musste sich die Person erst anmelden, hat die Anmeldeseite der Basis den Code im Tab gemerkt.
  const m = (() => { let h = location.hash || ''; if (!/launch=[0-9a-f]{64}/.test(h)) { try { h = sessionStorage.getItem('praxisherz-launch') || ''; } catch (e) { h = ''; } } try { sessionStorage.removeItem('praxisherz-launch'); } catch (e) { /* ohne sessionStorage */ } return h; })().match(/launch=([0-9a-f]{64})/);
  if (!m) uebernehmen();
  if (m) {
    history.replaceState(null, '', location.pathname + location.search);
    const anzeige = document.getElementById('tf-laden');
    const zeige = (t, fehler) => { if (anzeige) { anzeige.hidden = false; anzeige.className = 'tf-laden' + (fehler ? ' fehler' : ''); anzeige.textContent = t; } };
    zeige('Aufruf aus T2med wird verarbeitet, Patient wird geladen …');
    const schritt = () => post(basis + '/verzeichnis/schritt', {code: m[1]}, {'X-Praxisherz-CSRF': csrf}).then((r) => {
      if (!r.ok) { zeige(r.j.fehler || ('Laden abgebrochen (HTTP ' + r.status + ').'), true); return; }
      if (r.j.akte) {
        // Für die anderen Module dieses Tabs merken (Kasse, Signatur, Sono, Fragebogen übernehmen ihn beim Öffnen).
        if (PH && r.j.kontext) { try { sessionStorage.setItem(TF_PH, PH.merken({modul: 'telefon', pfad: basis, ref: r.j.kontext, csrf, name: r.j.name, geburtsdatum: r.j.geburtsdatum})); } catch (e) { /* ohne sessionStorage */ } }
        location.href = r.j.weiter;
        return;
      }
      if (r.j.fertig) {
        zeige('Fertig: ' + r.j.anzahl.toLocaleString('de-DE') + ' Patienten im Telefonverzeichnis.');
        return;
      }
      zeige('Telefonverzeichnis wird aus T2med geladen … ' + r.j.anzahl.toLocaleString('de-DE') + ' Patienten bisher. Bitte die Seite offen lassen.');
      schritt();
    }).catch(() => zeige('Keine Verbindung zum Server; Laden unterbrochen. Bitte erneut aus T2med starten.', true));
    schritt();
  }
})();
// Startseite „Anliegen“: Liste links nach Text und Art filtern (nur im Browser), Live-Leiste alle 10 Sekunden neu.
(() => {
  const liste = document.getElementById('tf-liste');
  if (!liste) return;
  const feld = document.getElementById('tf-filter');
  const leer = document.getElementById('tf-filter-leer');
  let art = '';
  const filtern = () => {
    const q = (feld ? feld.value : '').trim().toLowerCase();
    const ziffern = q.replace(/\D/g, '');
    let n = 0; let alle = 0;
    liste.querySelectorAll('.vg-zeile').forEach((z) => {
      alle++;
      const text = z.dataset.suche || '';
      const passt = (!art || z.dataset.art === art) && (!q || text.includes(q) || (ziffern.length >= 3 && text.includes(ziffern)));
      z.hidden = !passt;
      if (passt) n++;
    });
    if (leer) leer.hidden = !alle || n > 0;
  };
  if (feld) feld.addEventListener('input', filtern);
  document.querySelectorAll('.tf-spalte .vg-chip').forEach((c) => c.addEventListener('click', () => {
    art = c.dataset.art || '';
    document.querySelectorAll('.tf-spalte .vg-chip').forEach((x) => x.classList.toggle('on', x === c));
    filtern();
  }));
  filtern();
  const stand = document.getElementById('tf-leiste-stand');
  if (stand && window.fetch) setInterval(() => {
    if (document.hidden) return;
    fetch(stand.dataset.quelle, {credentials: 'same-origin', cache: 'no-store', headers: {'X-Praxisherz-Hintergrund': '1'}}).then(r => r.ok ? r.text() : null).then(t => { if (t !== null) stand.innerHTML = t; }).catch(() => {});
  }, 10000);
})();

// SMS-Zähler unter jedem SMS-Text: Zeichen und Zahl der SMS (übliche SMS-Regel: 160 Zeichen, mehrteilig je 153; mit Zeichen außerhalb des
// SMS-Alphabets – z. B. Emojis – 70 bzw. je 67). Die Zeichen ^ { } [ ] ~ | \ € zählen doppelt.
const smsZahl = (text) => {
  const einfach = '@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà';
  const doppelt = '^{}[]~|\\€';
  let n = 0;
  let gsm = true;
  for (const z of text) {
    if (einfach.includes(z)) n += 1;
    else if (doppelt.includes(z)) n += 2;
    else { gsm = false; break; }
  }
  if (!gsm) n = text.length;   // UTF-16-Einheiten, so rechnet der Versand
  const [eine, teil] = gsm ? [160, 153] : [70, 67];
  return {zeichen: n, sms: n === 0 ? 0 : (n <= eine ? 1 : Math.ceil(n / teil)), gsm};
};
if (typeof module !== 'undefined') module.exports = {smsZahl};
(() => {
  if (typeof document === 'undefined') return;
  document.querySelectorAll('.tf-sms textarea[name="text"]').forEach((feld) => {
    const zeile = document.createElement('small');
    zeile.className = 'muted tf-sms-zahl';
    zeile.setAttribute('aria-live', 'polite');
    feld.insertAdjacentElement('afterend', zeile);
    const zeigen = () => {
      const z = smsZahl(feld.value);
      zeile.textContent = z.zeichen + ' Zeichen · ' + z.sms + ' SMS' + (z.gsm ? '' : ' (Sonderzeichen: nur 70 Zeichen je SMS)');
      zeile.classList.toggle('viel', z.sms > 1);
    };
    feld.addEventListener('input', zeigen);
    feld.closest('.tf-sms').querySelectorAll('[data-sms-text]').forEach((k) => k.addEventListener('click', () => setTimeout(zeigen, 0)));
    zeigen();
  });
})();

// Antworttexte: Knopf am Anliegen setzt den Text ein; auf der Einstellungsseite fügt ein Platzhalter-Knopf {{…}} ins zuletzt benutzte Textfeld ein.
(() => {
  document.querySelectorAll('.tf-sms').forEach((box) => {
    const feld = box.querySelector('textarea[name="text"]');
    box.querySelectorAll('[data-sms-text]').forEach((k) => k.addEventListener('click', () => {
      feld.value = k.dataset.smsText;
      box.querySelectorAll('[data-sms-text]').forEach((x) => x.classList.toggle('on', x === k));
      feld.focus();
    }));
  });
  let zuletzt = document.querySelector('.tf-antworttexte textarea');
  document.querySelectorAll('.tf-antworttexte textarea').forEach((t) => t.addEventListener('focus', () => { zuletzt = t; }));
  document.querySelectorAll('[data-platzhalter]').forEach((k) => k.addEventListener('click', () => {
    if (!zuletzt) return;
    const p = k.dataset.platzhalter;
    const a = zuletzt.selectionStart ?? zuletzt.value.length;
    zuletzt.value = zuletzt.value.slice(0, a) + p + zuletzt.value.slice(zuletzt.selectionEnd ?? a);
    zuletzt.focus();
    zuletzt.selectionStart = zuletzt.selectionEnd = a + p.length;
  }));
})();

// Einstellungen: Frühere Links mit Anker (…/einstellungen#leitungen) führen in den passenden Bereich der Leiste links.
(() => {
  const anker = location.hash.slice(1);
  if (!anker || !/^[a-z0-9-]+$/.test(anker)) return;
  const ziel = document.querySelector('.tf-einst .einst-nav a[data-b="' + anker + '"]');
  if (ziel && !ziel.classList.contains('an') && ziel.pathname === location.pathname) location.replace(ziel.href);
})();

// Telefonbuch: Liste aus T2med (CSV) einlesen. Die Datei geht roh in Teilen an den Server (auch sehr große Listen), danach liest
// der Server sie in kurzen Schritten; der Balken zeigt beides. Datei wählen oder auf die Fläche ziehen – es beginnt sofort.
(() => {
  const ablage = document.getElementById('tb-ablage');
  if (!ablage) return;
  const wahl = document.getElementById('tb-datei');
  const lauf = document.getElementById('tb-lauf');
  const balken = document.getElementById('tb-balken');
  const status = document.getElementById('tb-status');
  const fehler = document.getElementById('tb-fehler');
  const zahl = n => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  let aktiv = false;
  const zeigen = (anteil, text) => { balken.value = Math.round(anteil * 100); status.textContent = text; };
  const senden = (url, koerper) => fetch(url, {method: 'POST', credentials: 'same-origin', body: koerper,
    headers: {'Content-Type': 'application/octet-stream', 'X-Praxisherz-CSRF': ablage.dataset.csrf, 'X-Praxisherz-Hintergrund': '1'}})
    .then(r => r.text().then(t => {
      let j = null;
      try { j = JSON.parse(t); } catch (e) { j = null; }
      if (r.ok && j && j.ok) return j;
      throw new Error((j && j.fehler) || ('Das Einlesen hat nicht geklappt (HTTP ' + r.status + '). Bitte noch einmal versuchen.'));
    }), () => { throw new Error('Keine Verbindung zum Server. Bitte noch einmal versuchen.'); });
  const abbruch = text => {
    aktiv = false;
    lauf.hidden = true;
    ablage.hidden = false;
    wahl.value = '';
    fehler.textContent = text;
    fehler.hidden = false;
  };
  // Hochladen = erste Hälfte des Balkens, Lesen = bis 95 %, Vergleich = Rest.
  const lesen = () => senden(ablage.dataset.ziel + '/lesen', '').then(j => {
    if (j.phase === 'bereit') { zeigen(1, 'Fertig – der Vergleich wird angezeigt …'); location.href = ablage.dataset.weiter; return null; }
    if (j.phase === 'vergleich') zeigen(0.95, zahl(j.patienten) + ' Patienten gelesen. Vergleich mit dem Telefonbuch …');
    else zeigen(0.5 + 0.45 * j.anteil, 'Liste wird gelesen … ' + zahl(j.patienten) + ' Patienten');
    return lesen();
  });
  const hochladen = (datei, von) => {
    const teil = Number(ablage.dataset.teil);
    return senden(ablage.dataset.ziel + '?von=' + von + '&gesamt=' + datei.size, datei.slice(von, von + teil)).then(j => {
      zeigen(0.5 * j.da / datei.size, 'Wird hochgeladen … ' + Math.round(100 * j.da / datei.size) + ' %');
      return j.phase === 'lesen' ? lesen() : hochladen(datei, j.da);
    });
  };
  const start = datei => {
    if (aktiv || !datei) return;
    fehler.hidden = true;
    if (/\.xlsx?$/i.test(datei.name)) { abbruch('Das ist eine Excel-Datei. Bitte in T2med als CSV ausgeben oder in Excel als „CSV UTF-8“ speichern.'); return; }
    if (datei.size < 1) { abbruch('Die Datei ist leer.'); return; }
    if (datei.size > Number(ablage.dataset.max)) { abbruch('Die Datei ist zu groß (höchstens ' + Math.floor(Number(ablage.dataset.max) / 1e6) + ' MB). Bitte die Suche in T2med in zwei Teilen ausgeben.'); return; }
    aktiv = true;
    ablage.hidden = true;
    lauf.hidden = false;
    zeigen(0, 'Wird hochgeladen … 0 %');
    hochladen(datei, 0).catch(e => abbruch(e.message));
  };
  document.getElementById('tb-wahl').addEventListener('click', () => wahl.click());
  wahl.addEventListener('change', () => start(wahl.files[0]));
  // Ziehen und Ablegen: Die ganze Seite nimmt die Datei nicht als Download an, die Fläche zeigt, wo sie hingehört.
  ['dragenter', 'dragover'].forEach(n => ablage.addEventListener(n, e => { e.preventDefault(); ablage.classList.add('zieht'); }));
  ['dragleave', 'drop'].forEach(n => ablage.addEventListener(n, e => { e.preventDefault(); ablage.classList.remove('zieht'); }));
  ablage.addEventListener('drop', e => start(e.dataTransfer && e.dataTransfer.files[0]));
  ['dragover', 'drop'].forEach(n => window.addEventListener(n, e => { if (!aktiv) e.preventDefault(); }));
  window.addEventListener('beforeunload', e => { if (aktiv && balken.value < 100) { e.preventDefault(); e.returnValue = ''; } });
})();

// Hörprobe der Google-Stimme (Einstellungen → Sprachmenü): holt einen festen Beispielsatz von /telefon/stimmprobe, Fehler stehen darunter.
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

// Anliegen (Entwurf B): Aufnahmen direkt abspielen; Klick oder Ziehen in der Lautstärkekurve springt an die Stelle. Es spielt immer nur eine Aufnahme.
(function () {
  const kacheln = document.querySelectorAll('[data-ton]');
  if (!kacheln.length) return;
  const zeit = (s) => { s = Math.max(0, Math.round(s || 0)); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); };
  kacheln.forEach((k) => {
    const ton = k.querySelector('[data-ton-audio]');
    const knopf = k.querySelector('[data-ton-knopf]');
    const feld = k.querySelector('[data-ton-welle]');
    const anzeige = k.querySelector('[data-ton-zeit]');
    const stand = k.querySelector('.tf-welle-stand');
    const svg = k.querySelector('.tf-welle');
    const breite = svg ? svg.viewBox.baseVal.width : 0;
    const dauer = () => (isFinite(ton.duration) && ton.duration > 0 ? ton.duration : parseFloat(k.dataset.dauer || '0'));
    const zeichnen = () => {
      const d = dauer();
      if (stand && d > 0) stand.setAttribute('width', String(breite * Math.min(1, ton.currentTime / d)));
      if (anzeige && d > 0) anzeige.textContent = (ton.currentTime > 0 ? zeit(ton.currentTime) + ' / ' : '') + zeit(d);
    };
    const spielen = () => {
      document.querySelectorAll('[data-ton-audio]').forEach((a) => { if (a !== ton) a.pause(); });
      ton.play().catch(() => {});
    };
    knopf.addEventListener('click', () => { if (ton.paused) spielen(); else ton.pause(); });
    ton.addEventListener('play', () => k.classList.add('spielt'));
    ton.addEventListener('pause', () => k.classList.remove('spielt'));
    ton.addEventListener('ended', () => { k.classList.remove('spielt'); ton.currentTime = 0; zeichnen(); });
    ton.addEventListener('timeupdate', zeichnen);
    ton.addEventListener('loadedmetadata', zeichnen);
    if (!feld) return;
    const springen = (ev) => {
      const r = feld.getBoundingClientRect();
      const anteil = Math.min(1, Math.max(0, (ev.clientX - r.left) / r.width));
      const setzen = () => { ton.currentTime = anteil * dauer(); zeichnen(); };
      if (ton.readyState >= 1) setzen(); else { ton.preload = 'auto'; ton.addEventListener('loadedmetadata', setzen, { once: true }); ton.load(); }
    };
    let zieht = false;
    feld.addEventListener('pointerdown', (ev) => { zieht = true; feld.setPointerCapture(ev.pointerId); springen(ev); });
    feld.addEventListener('pointermove', (ev) => { if (zieht) springen(ev); });
    feld.addEventListener('pointerup', (ev) => { if (!zieht) return; zieht = false; springen(ev); spielen(); });
  });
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

// Anliegen: die nächsten Schritte (In die Akte, SMS, Rücksprache, Kommentare) als Reiter. Ohne Skript bleiben es Ausklappzeilen untereinander.
(() => {
  document.querySelectorAll('[data-tf-tabs]').forEach((box) => {
    const nav = box.querySelector('.tf-tabnav');
    const knoepfe = Array.from(box.querySelectorAll('.tf-tabknopf'));
    const felder = Array.from(box.querySelectorAll('.tf-tabfeld'));
    if (!nav || knoepfe.length < 2) return;
    const zeigen = (id) => {
      knoepfe.forEach((k) => k.setAttribute('aria-selected', k.dataset.tab === id ? 'true' : 'false'));
      felder.forEach((f) => { f.hidden = f.dataset.tabFeld !== id; });
    };
    felder.forEach((f) => f.querySelectorAll(':scope > details').forEach((d) => { d.open = true; }));
    box.classList.add('an');
    nav.hidden = false;
    knoepfe.forEach((k) => k.addEventListener('click', () => zeigen(k.dataset.tab)));
    // Ein Feld mit Fehlermeldung oder Sprungziel (#…) geht vor der Vorwahl.
    const ziel = location.hash ? box.querySelector(location.hash.replace(/[^#\w-]/g, '')) : null;
    const feld = ziel ? ziel.closest('.tf-tabfeld') : null;
    zeigen(feld ? feld.dataset.tabFeld : (box.dataset.vor || knoepfe[0].dataset.tab));
  });
})();

// Firmware der Telefone hochladen (Einstellungen → Einrichtung der Telefone): roh in Teilen, mit Fortschritt.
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

// Rufgruppen → Klingeln: „nacheinander“ zeigt die Reihe; verschieben per Ziehen, Pfeilknöpfe oder Alt + Pfeil; Summe der Sekunden mitrechnen.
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
    pfad: ps.dataset.pfad, nach: feld.closest('label'),
    nichts: 'Nicht im Telefonbuch gefunden. Bitte anders suchen oder die Akte in T2med öffnen.',
    waehlen: (p) => { if (!p.nummer) return; nummer.value = p.nummer; const f = nummer.form; if (f.requestSubmit) f.requestSubmit(); else f.submit(); }
  });
  if (!suche) return;
  ps.hidden = false;
  const auf = ps.closest('details');
  if (auf) auf.addEventListener('toggle', () => { if (auf.open) { feld.focus(); feld.select(); } });
})();
