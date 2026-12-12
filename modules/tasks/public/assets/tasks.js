// Aufgaben (Modul tasks): Messwert und Notiz beim Abhaken, Formularfelder je Intervall (Rückfragen beim Löschen macht core.js über data-loeschen), Team-Tafel frisch halten. Ohne fremde Bibliotheken (CSP: nur eigene Skripte).
(() => {
  'use strict';

  // Geräteakte: PDF roh hochladen (Klick, Tastatur oder Hineinziehen); danach die Seite mit Meldung neu laden
  document.querySelectorAll('[data-hochladen]').forEach((feld) => {
    const wahl = feld.querySelector('input[type="file"]');
    const stand = feld.querySelector('.tk-ablage-stand');
    const csrf = (document.querySelector('meta[name="praxisherz-csrf"]') || {}).content || '';
    const sagen = (text, fehler) => { stand.hidden = false; stand.textContent = text; stand.classList.toggle('fehler', !!fehler); };
    const senden = (datei) => {
      if (!datei) return;
      if (datei.size > 7 * 1024 * 1024) { sagen('Die Datei ist zu groß (höchstens 7 MB).', true); return; }
      sagen('„' + datei.name + '“ wird hochgeladen …');
      fetch(feld.dataset.hochladen, { method: 'POST', credentials: 'same-origin', body: datei,
        headers: { 'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': csrf, 'X-Tasks-Datei': encodeURIComponent(datei.name) } })
        .then((r) => r.json().catch(() => ({ error: 'Hochladen nicht möglich.' })).then((d) => ({ ok: r.ok, d })))
        .then(({ ok, d }) => {
          if (!ok || d.error) { sagen(d.error || 'Hochladen nicht möglich.', true); return; }
          window.location.href = feld.dataset.weiter + (feld.dataset.weiter.includes('?') ? '&' : '?') + 'ok=dok';
        })
        .catch(() => sagen('Hochladen nicht möglich. Bitte die Verbindung prüfen.', true));
    };
    feld.addEventListener('click', (e) => { if (e.target !== wahl) wahl.click(); });
    feld.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); wahl.click(); } });
    wahl.addEventListener('change', () => senden(wahl.files[0]));
    ['dragenter', 'dragover'].forEach((n) => feld.addEventListener(n, (e) => { e.preventDefault(); feld.classList.add('ziel'); }));
    ['dragleave', 'drop'].forEach((n) => feld.addEventListener(n, (e) => { e.preventDefault(); feld.classList.remove('ziel'); }));
    feld.addEventListener('drop', (e) => senden(e.dataTransfer.files[0]));
  });

  // Druckansicht der Listen
  document.addEventListener('click', (e) => { if (e.target.closest('[data-drucken]')) window.print(); });

  // Feld für Messwert und Notiz auf- und zuklappen (ohne Skript lädt der Link die Seite mit ?offen=<id>)
  document.addEventListener('click', (e) => {
    const auf = e.target.closest('a[data-panel]');
    const zu = e.target.closest('a[data-panel-zu]');
    const feld = document.getElementById((auf && auf.dataset.panel) || (zu && zu.dataset.panelZu) || '');
    if (!feld) return;
    e.preventDefault();
    const zeigen = auf ? feld.hidden : false;
    document.querySelectorAll('.tk-panel').forEach((p) => { p.hidden = true; });
    document.querySelectorAll('a[data-panel]').forEach((a) => a.setAttribute('aria-expanded', 'false'));
    feld.hidden = !zeigen;
    feld.closest('li').classList.toggle('auf', zeigen);
    if (zeigen) { auf.setAttribute('aria-expanded', 'true'); const erstes = feld.querySelector('input[name="wert"], input[name="notiz"]'); if (erstes) erstes.focus(); }
  });
  // Solange ein Feld offen ist, die Team-Tafel nicht auffrischen (sonst ginge die Eingabe verloren): siehe unten.

  // Aufgabe anlegen: Einheit und Sollbereich nur bei „Messwert eintragen“
  document.querySelectorAll('input[data-mess]').forEach((haken) => {
    const felder = haken.form.querySelector('[data-mit-mess]');
    const zeigen = () => { if (felder) felder.hidden = !haken.checked; };
    haken.addEventListener('change', zeigen);
    zeigen();
  });

  // Aufgabe: Felder „alle n Tage“ und Wochentage nur beim passenden Intervall zeigen
  document.querySelectorAll('select[data-intervall]').forEach((wahl) => {
    const zeigen = () => {
      wahl.form.querySelectorAll('[data-nur]').forEach((el) => {
        const an = el.dataset.nur.split(' ').includes(wahl.value);
        el.hidden = !an;
        el.querySelectorAll('input, select').forEach((i) => { if (i.type !== 'checkbox') i.disabled = !an; });
      });
    };
    wahl.addEventListener('change', zeigen);
    zeigen();
  });

  // Team-Tafel: regelmäßig neu laden, damit Haken der anderen erscheinen (nicht, während jemand tippt oder der Tab im Hintergrund ist)
  const tafel = document.querySelector('[data-neuladen]');
  if (tafel) {
    const sekunden = Math.max(30, parseInt(tafel.dataset.neuladen, 10) || 60);
    setInterval(() => {
      const a = document.activeElement;
      if (document.hidden || (a && ['INPUT', 'SELECT', 'TEXTAREA'].includes(a.tagName)) || document.querySelector('.tk-panel:not([hidden])')) return;
      // Ohne Neuladen der Seite, mit der Kennung für Hintergrundabfragen: So bleibt die Abmeldung bei Untätigkeit wirksam.
      fetch(window.location.pathname, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Praxisherz-Hintergrund': '1' } })
        .then((r) => (r.ok ? r.text() : null))
        .then((html) => {
          if (!html) return;
          const neu = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-neuladen]');
          if (neu) tafel.replaceChildren(...neu.childNodes);
        })
        .catch(() => { /* nächster Versuch in einer Minute */ });
    }, sekunden * 1000);
  }
})();

// Bestellung: Suche nach Namensschnipseln („hand nitr“ findet „Handschuhe Nitril“) und Text der Bestellung kopieren
(() => {
  'use strict';
  const suche = document.querySelector('input[data-artikel-suche]');
  if (suche) {
    const nichts = document.querySelector('[data-nichts]');
    const filtern = () => {
      const woerter = suche.value.toLowerCase().split(/\s+/).filter(Boolean);
      let treffer = 0;
      document.querySelectorAll('.tk-kachel[data-suche]').forEach((k) => {
        const an = woerter.every((w) => k.dataset.suche.includes(w));
        k.hidden = !an;
        if (an) treffer += 1;
      });
      document.querySelectorAll('.tk-kachel.neu').forEach((k) => { k.hidden = woerter.length > 0; });
      // Untergruppen ohne Treffer ausblenden
      document.querySelectorAll('[data-kgruppe]').forEach((g) => { g.hidden = !g.querySelector('.tk-kachel[data-suche]:not([hidden])'); });
      if (nichts) nichts.hidden = treffer > 0;
    };
    suche.addEventListener('input', filtern);
    suche.form.addEventListener('submit', (e) => { e.preventDefault(); filtern(); });
    filtern();
  }
  document.addEventListener('click', (e) => {
    const knopf = e.target.closest('[data-kopieren]');
    if (!knopf) return;
    const feld = document.getElementById(knopf.dataset.kopieren);
    if (!feld) return;
    const fertig = () => { const alt = knopf.lastChild.textContent; knopf.lastChild.textContent = 'Kopiert'; setTimeout(() => { knopf.lastChild.textContent = alt; }, 1800); };
    const notweg = () => { feld.removeAttribute('aria-hidden'); feld.select(); document.execCommand('copy'); feld.setAttribute('aria-hidden', 'true'); fertig(); };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(feld.value).then(fertig, notweg);
    else notweg();
  });
})();

// Auswahlfelder mit vielen Einträgen: Suchfeld darüber, das die Liste nach Namensschnipseln eingrenzt („adre amp“ findet „Adrenalin Ampullen“).
// Ohne Skript bleibt es ein gewöhnliches Auswahlfeld. Kurze Listen (bis SUCHWAHL_AB Einträge) bekommen kein Suchfeld.
(() => {
  'use strict';
  const SUCHWAHL_AB = 8;
  document.querySelectorAll('select[data-suchwahl]').forEach((wahl) => {
    if (wahl.options.length < SUCHWAHL_AB) return;
    const vorlage = Array.from(wahl.children).map((k) => k.cloneNode(true));
    const text = (o) => (o.dataset.suche || '') + ' ' + o.textContent.toLowerCase();
    const feld = document.createElement('input');
    feld.type = 'search';
    feld.className = 'tk-suchwahl';
    feld.placeholder = 'Suchen …';
    feld.autocomplete = 'off';
    feld.setAttribute('aria-label', 'In der Liste suchen');
    const stand = document.createElement('span');
    stand.className = 'tk-suchwahl-stand';
    stand.setAttribute('role', 'status');
    wahl.before(feld);
    wahl.after(stand);
    const filtern = () => {
      const woerter = feld.value.toLowerCase().split(/\s+/).filter(Boolean);
      const gewaehlt = wahl.value;
      let treffer = 0;
      let erster = null;
      const passt = (o) => {
        if (o.value === '' || o.value === '0') return true; // „keiner“ bleibt immer wählbar
        const an = woerter.every((w) => text(o).includes(w));
        if (an) { treffer += 1; if (erster === null) erster = o.value; }
        return an || o.value === gewaehlt;
      };
      const neu = [];
      vorlage.forEach((k) => {
        const kopie = k.cloneNode(true);
        if (kopie.tagName === 'OPTGROUP') {
          Array.from(kopie.children).forEach((o) => { if (!passt(o)) o.remove(); });
          if (kopie.children.length) neu.push(kopie);
        } else if (passt(kopie)) neu.push(kopie);
      });
      wahl.replaceChildren(...neu);
      wahl.value = gewaehlt;
      // Beim Tippen den ersten Treffer vorwählen, wenn die bisherige Wahl nicht passt
      if (woerter.length && erster !== null) {
        const jetzt = wahl.selectedOptions[0];
        if (!jetzt || jetzt.value === '' || jetzt.value === '0' || !woerter.every((w) => text(jetzt).includes(w))) wahl.value = erster;
      }
      stand.textContent = woerter.length ? (treffer === 0 ? 'Nichts gefunden.' : treffer + (treffer === 1 ? ' Treffer' : ' Treffer – bitte in der Liste wählen')) : '';
    };
    feld.addEventListener('input', filtern);
    feld.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); wahl.focus(); } });
  });
})();

// Handscanner (verhält sich wie eine Tastatur) in Feldern mit data-scanfeld:
// - Steuerzeichen zwischen den Angaben eines Packungscodes (GS = Strg+], RS = Strg+^, EOT = Strg+D) kommen als Tastendruck und gingen
//   sonst verloren; sie werden als sichtbare Zeichen ␝ ␞ ␄ eingesetzt (Scan.php liest sie als Trenner).
// - „Enter“ am Ende schickt nur Felder mit data-scanfeld="senden" ab; in gewöhnlichen Formularen springt es nicht aus dem Formular.
// - Im Suchfeld von „Leer melden“ geht ein gescannter Code (eigenes Etikett, Packungscode oder sehr schnell „getippt“) an die Aktion scan-melden.
(() => {
  'use strict';
  const ERSATZ = { 29: '\u241d', 30: '\u241e', 4: '\u2404' };
  const einsetzen = (feld, zeichen) => {
    const a = feld.selectionStart ?? feld.value.length;
    const e = feld.selectionEnd ?? feld.value.length;
    feld.value = feld.value.slice(0, a) + zeichen + feld.value.slice(e);
    feld.setSelectionRange(a + zeichen.length, a + zeichen.length);
  };
  const steuerzeichen = (e) => {
    if (e.key && e.key.length === 1 && ERSATZ[e.key.charCodeAt(0)]) return ERSATZ[e.key.charCodeAt(0)];
    if (!e.ctrlKey || e.altKey || e.metaKey) return '';
    if (e.code === 'BracketRight') return ERSATZ[29];
    if (e.code === 'Digit6' && e.shiftKey) return ERSATZ[30];
    if (e.code === 'KeyD') return ERSATZ[4];
    return '';
  };
  const istCode = (text) => /artikel=\d+/.test(text) || /^(\]|\[\)>|-\d{7,8}$|\d{7,}$|01\d{14})/.test(text) || /[\u241d\u241e\u001d]/.test(text);
  document.querySelectorAll('input[data-scanfeld]').forEach((feld) => {
    let erste = 0;
    let letzte = 0;
    let tasten = 0;
    feld.addEventListener('keydown', (e) => {
      const z = steuerzeichen(e);
      if (z) { e.preventDefault(); einsetzen(feld, z); return; }
      if (e.key === 'Enter') {
        const text = feld.value.trim();
        // Scanner tippen viel schneller als Menschen: mindestens 6 Zeichen mit im Mittel unter 35 ms je Taste
        const schnell = tasten >= 6 && (letzte - erste) / tasten < 35;
        tasten = 0;
        if (feld.hasAttribute('data-artikel-suche')) {
          const ziel = document.querySelector('input[data-scan-code]');
          if (text !== '' && (istCode(text) || schnell)) {
            e.preventDefault();
            // Mit Warteliste: erfassen, Feld leeren, sofort bereit für den nächsten Scan. Sonst wie bisher als Formular.
            if (window.tkScanWarte) { window.tkScanWarte(text); feld.value = ''; feld.dispatchEvent(new Event('input')); return; }
            if (ziel) { ziel.value = text; ziel.form.submit(); }
          }
          return;
        }
        if (feld.dataset.scanfeld !== 'senden') e.preventDefault();
        return;
      }
      if (e.key && e.key.length === 1) {
        const jetzt = performance.now();
        if (tasten === 0 || jetzt - letzte > 400) { erste = jetzt; tasten = 0; }
        letzte = jetzt;
        tasten += 1;
      }
    });
  });
})();

// Warteliste der Scans bei „Leer melden“: Jeder Scan kommt in die Liste (sessionStorage, übersteht Neuladen) und wird der Reihe nach an
// /bestellung/scan geschickt. Steht ein Artikel schon auf der Bestellliste oder wurde er kürzlich bestellt, erscheint je Scan eine Frage
// („Mehr bestellen?“); weitere Scans werden währenddessen angenommen – auch wenn der Fokus gerade nicht im Suchfeld steht.
(() => {
  'use strict';
  const box = document.querySelector('[data-scan-warte]');
  if (!box) return;
  const csrf = (document.querySelector('meta[name="praxisherz-csrf"]') || {}).content || '';
  const liste = box.querySelector('[data-scan-liste]');
  const SPEICHER = 'tk-scanwarte';
  let eintraege = [];
  try { eintraege = JSON.parse(sessionStorage.getItem(SPEICHER) || '[]'); } catch (e) { eintraege = []; }
  if (!Array.isArray(eintraege)) eintraege = [];
  let laeuft = false;
  const merken = () => { try { sessionStorage.setItem(SPEICHER, JSON.stringify(eintraege.slice(-100))); } catch (e) { /* voll: nur nicht merken */ } };
  const suchfeld = () => document.querySelector('input[data-artikel-suche]');
  const zurueck = () => { const f = suchfeld(); if (f) f.focus(); };
  const knopf = (text, klasse, fn) => {
    const b = document.createElement('button');
    b.type = 'button'; b.className = klasse; b.textContent = text;
    b.addEventListener('click', () => { fn(); zurueck(); });
    return b;
  };
  const zeichnen = () => {
    liste.textContent = '';
    box.hidden = eintraege.length === 0;
    box.querySelector('[data-scan-zahl]').textContent = String(eintraege.length);
    const fragen = eintraege.filter((x) => x.frage && !x.antwort).length;
    const warten = eintraege.filter((x) => x.stand === 'wartet' || x.stand === 'sendet').length;
    box.querySelector('[data-scan-offen]').textContent = [warten ? warten + ' in Arbeit' : '', fragen ? (fragen === 1 ? '1 Frage offen' : fragen + ' Fragen offen') : ''].filter(Boolean).join(' · ');
    // Neueste oben; offene Fragen zuerst, damit sie nicht untergehen
    const reihe = eintraege.slice().reverse().sort((a, b) => (b.frage && !b.antwort ? 1 : 0) - (a.frage && !a.antwort ? 1 : 0));
    reihe.forEach((x) => {
      const li = document.createElement('li');
      const art = x.stand === 'gemeldet' ? 'ok' : x.stand === 'fehler' ? 'err' : (x.frage && !x.antwort) ? 'warn' : x.stand === 'nein' ? 'leise' : 'wartet';
      li.className = 'tk-scanzeile ' + art;
      const was = document.createElement('span');
      was.className = 'tk-scanwas';
      const titel = document.createElement('strong');
      titel.textContent = x.name || (x.stand === 'fehler' ? 'Nicht erkannt' : 'Wird gemeldet …');
      const text = document.createElement('small');
      text.textContent = (x.zeit ? x.zeit + ' · ' : '') + (x.text || (x.stand === 'wartet' || x.stand === 'sendet' ? 'Code ' + x.code.slice(0, 40) : ''));
      was.append(titel, text);
      li.append(was);
      if (x.frage && !x.antwort) {
        const f = document.createElement('span');
        f.className = 'tk-scanfrage';
        const q = document.createElement('span');
        q.textContent = x.frage;
        f.append(q, knopf(x.knopf || 'Ja', 'primary small', () => antworten(x, true)), knopf('Nein', 'secondary small', () => antworten(x, false)));
        li.append(f);
      }
      liste.append(li);
    });
  };
  const senden = (daten) => fetch(box.dataset.scanWarte, { method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf }, body: JSON.stringify(daten) })
    .then((r) => r.json().catch(() => ({})).then((j) => (r.ok ? j : { stand: 'fehler', text: j.error || 'Fehler (HTTP ' + r.status + ').' })))
    .catch(() => ({ stand: 'fehler', text: 'Server nicht erreichbar. Bitte noch einmal scannen.' }));
  const uebernehmen = (x, j) => {
    x.stand = j.stand || 'fehler';
    x.text = j.text || '';
    if (j.name) x.name = j.name;
    if (j.artikel) x.artikel = j.artikel;
    x.frage = j.frage || '';
    x.knopf = j.knopf || '';
  };
  // Der Reihe nach: so meldet der erste von zwei gleichen Scans, der zweite fragt nach.
  const weiter = () => {
    if (laeuft) return;
    const x = eintraege.find((e) => e.stand === 'wartet' || e.stand === 'sendet');
    if (!x) return;
    laeuft = true;
    x.stand = 'sendet';
    merken();
    senden({ code: x.code }).then((j) => { uebernehmen(x, j); laeuft = false; merken(); zeichnen(); weiter(); });
  };
  const antworten = (x, ja) => {
    x.antwort = ja ? 'ja' : 'nein';
    if (!ja) { x.stand = 'nein'; x.text = 'Nicht nachbestellt. ' + x.text; merken(); zeichnen(); return; }
    x.text = 'Wird nachbestellt …';
    zeichnen();
    senden({ artikel: x.artikel, ja: true }).then((j) => { uebernehmen(x, j); x.antwort = 'ja'; merken(); zeichnen(); });
  };
  window.tkScanWarte = (code) => {
    const jetzt = new Date();
    eintraege.push({ code: String(code).slice(0, 400), stand: 'wartet', zeit: String(jetzt.getHours()).padStart(2, '0') + ':' + String(jetzt.getMinutes()).padStart(2, '0') + ':' + String(jetzt.getSeconds()).padStart(2, '0') });
    merken();
    zeichnen();
    weiter();
  };
  box.querySelector('[data-scan-leeren]').addEventListener('click', () => {
    eintraege = eintraege.filter((x) => x.stand === 'wartet' || x.stand === 'sendet' || (x.frage && !x.antwort));
    merken();
    zeichnen();
    zurueck();
  });
  // Scans annehmen, auch wenn der Fokus nicht in einem Eingabefeld steht (z. B. nach dem Antippen einer Frage).
  let puffer = '';
  let erste = 0;
  let letzte = 0;
  const STEUER = { 29: '␝', 30: '␞', 4: '␄' };
  document.addEventListener('keydown', (e) => {
    const ziel = e.target;
    if (ziel && (ziel.closest('input, textarea, select, [contenteditable]'))) return;
    const jetzt = performance.now();
    if (jetzt - letzte > 400) { puffer = ''; erste = jetzt; }
    if (e.key === 'Enter') {
      const schnell = puffer.length >= 6 && (letzte - erste) / puffer.length < 35;
      if (schnell) { e.preventDefault(); window.tkScanWarte(puffer); }
      puffer = '';
      return;
    }
    let z = e.key && e.key.length === 1 ? (STEUER[e.key.charCodeAt(0)] || e.key) : '';
    if (!z && e.ctrlKey && e.code === 'BracketRight') z = STEUER[29];
    if (!z) return;
    if (puffer === '') erste = jetzt;
    letzte = jetzt;
    puffer += z;
  });
  zeichnen();
  weiter();
})();

// Vorrat → „Artikel hinzufügen“: Kacheln der Bestellartikel filtern, Bestellartikel in leere Felder übernehmen,
// „Packung scannen“ liest Ablaufdatum und Charge über /tasks/vorrat/lesen und trägt sie ein (ohne Skript erledigt das der Server beim Speichern).
(() => {
  'use strict';
  const csrf = (document.querySelector('meta[name="praxisherz-csrf"]') || {}).content || '';
  const codeartig = (text) => /artikel=\d+/.test(text) || /^(\]|\[\)>|-?\d{7,}$|01\d{14})/.test(text) || /[␝␞\u001d]/.test(text);
  const suche = document.querySelector('input[data-vneu-suche]');
  if (suche) {
    const nichts = document.querySelector('[data-vneu-nichts]');
    const filtern = () => {
      const text = suche.value.trim();
      const woerter = codeartig(text) ? [] : text.toLowerCase().split(/\s+/).filter(Boolean);
      let treffer = 0;
      document.querySelectorAll('.tk-vneu-kacheln .tk-kachel[data-suche]').forEach((k) => {
        const an = woerter.every((w) => k.dataset.suche.includes(w));
        k.hidden = !an;
        if (an) treffer += 1;
      });
      document.querySelectorAll('[data-vneu-gruppe]').forEach((g) => { g.hidden = !g.querySelector('.tk-kachel[data-suche]:not([hidden])'); });
      if (nichts) nichts.hidden = treffer > 0;
    };
    suche.addEventListener('input', filtern);
    // „Enter“ schickt nur Codes ab (QR-Etikett, Packung); beim Tippen öffnet es den einzigen Treffer
    suche.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter' || codeartig(suche.value.trim())) return;
      e.preventDefault();
      const sichtbar = [...document.querySelectorAll('.tk-vneu-kacheln .tk-kachel[data-suche]:not([hidden]) a')];
      if (sichtbar.length === 1) window.location.href = sichtbar[0].href;
    });
  }

  const wahl = document.querySelector('select[data-artikel-wahl]');
  if (wahl) {
    let zuletzt = '';
    wahl.addEventListener('change', () => {
      const opt = wahl.selectedOptions[0];
      const form = wahl.form;
      const name = form.querySelector('input[name="name"]');
      if (!opt || opt.value === '0') return;
      // Nur leere oder zuvor übernommene Namen ersetzen, nie etwas von Hand Eingetragenes
      if (name && (name.value.trim() === '' || name.value === zuletzt)) { name.value = opt.dataset.name || ''; zuletzt = name.value; name.classList.add('tk-auto'); }
      const ssb = form.querySelector('input[name="ssb"]');
      if (ssb && opt.dataset.ssb === '1') ssb.checked = true;
    });
  }

  document.querySelectorAll('input[data-scan-lesen]').forEach((feld) => {
    const form = feld.form;
    const stand = form.querySelector('[data-scan-stand]');
    const zeigen = (text, art) => { if (!stand) return; stand.textContent = text; stand.className = 'tk-vneu-stand ' + art; stand.hidden = false; };
    const setzen = (name, wert) => {
      const f = form.querySelector('[name="' + name + '"]');
      if (!f || wert === '') return;
      f.value = wert;
      f.classList.add('tk-auto');
    };
    feld.addEventListener('focus', () => feld.select());
    feld.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      const code = feld.value.trim();
      if (code === '') return;
      zeigen('Wird gelesen …', '');
      fetch(feld.dataset.scanLesen, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf },
        body: JSON.stringify({ code, artikel: Number(feld.dataset.artikel || 0) }) })
        .then((r) => r.json())
        .then((d) => {
          if (!d.ok) { zeigen(d.text || d.error || 'Der Code war nicht lesbar.', 'fehler'); feld.select(); return; }
          feld.value = d.schluessel;
          setzen('ablauf', d.ablauf);
          setzen('charge', d.charge);
          zeigen((d.anderer ? 'Achtung: Dieser Code gehört zum Bestellartikel „' + d.anderer + '“. ' : '') + d.text, d.anderer || d.unsicher || !d.ablauf ? 'warn' : 'ok');
          const weiter = form.querySelector(d.ablauf ? '[name="menge"]' : '[name="ablauf"]');
          if (weiter) weiter.focus();
        })
        .catch(() => zeigen('Keine Verbindung. Ablaufdatum und Charge werden beim Speichern aus dem Code gelesen.', 'warn'));
    });
  });
})();
