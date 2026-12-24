// Personal (Modul personal): kleine Helfer im Browser. Ohne Skript bleiben alle Formulare benutzbar (dann sind alle Felder sichtbar).
(() => {
  'use strict';

  // Team: Liste nach Namen filtern (nur im Browser)
  const suche = document.querySelector('[data-pe-suche]');
  if (suche) {
    suche.addEventListener('input', () => {
      const q = suche.value.trim().toLowerCase();
      document.querySelectorAll('.vg-zeile[data-name]').forEach((z) => { z.hidden = q !== '' && !z.dataset.name.toLowerCase().includes(q); });
    });
  }

  // Dokumente: Liste nach Titel (und Bezug zur Fortbildung) filtern; leere Überschriften verschwinden mit
  const dokSuche = document.querySelector('[data-pe-doksuche]');
  if (dokSuche) {
    dokSuche.addEventListener('input', () => {
      const q = dokSuche.value.trim().toLowerCase();
      document.querySelectorAll('ul.pe-doks li[data-titel]').forEach((z) => { z.hidden = q !== '' && !z.dataset.titel.includes(q); });
      document.querySelectorAll('ul.pe-doks').forEach((ul) => {
        const leer = !Array.from(ul.children).some((li) => !li.hidden);
        ul.hidden = leer;
        const h = ul.previousElementSibling;
        if (h && h.classList.contains('pe-dok-kat')) h.hidden = leer;
      });
    });
  }

  // Vertrag: nur die Felder zeigen, die zur Wahl passen (Gehalt nach Tarif | eigenes Gehalt; Sonderzahlung als Betrag)
  const koppeln = (wahl, merkmal) => {
    document.querySelectorAll('select[' + wahl + ']').forEach((sel) => {
      const form = sel.closest('form') || document;
      const zeigen = () => form.querySelectorAll('[' + merkmal + ']').forEach((f) => {
        const an = f.getAttribute(merkmal).split(' ').includes(sel.value);
        f.hidden = !an;
        f.querySelectorAll('input, select, textarea').forEach((x) => { x.disabled = !an; });
      });
      sel.addEventListener('change', zeigen);
      zeigen();
    });
  };
  koppeln('data-pe-modus', 'data-pe-nur');
  koppeln('data-pe-sonder', 'data-pe-nur-sonder');

  // Tarif: alle Beträge der Tabelle um einen Prozentsatz erhöhen (auf volle Cent gerundet; gespeichert erst mit „Speichern“)
  const zahl = (s) => { const n = parseFloat(String(s).replace(/\./g, '').replace(',', '.')); return Number.isFinite(n) ? n : null; };
  document.addEventListener('click', (e) => {
    const knopf = e.target.closest('[data-pe-erhoehen]');
    if (!knopf) return;
    const form = knopf.closest('form');
    const p = zahl((form.querySelector('[data-pe-prozent]') || {}).value || '');
    if (p === null || p <= -50 || p > 50) return;
    form.querySelectorAll('[data-pe-betrag]').forEach((f) => {
      const n = zahl(f.value);
      if (n !== null && n > 0) f.value = (Math.round(n * (100 + p)) / 100).toFixed(2).replace('.', ',');
    });
  });

  // Akte: PDF roh hochladen (Klick, Tastatur oder Hineinziehen); danach die Seite mit Meldung neu laden
  document.querySelectorAll('[data-hochladen]').forEach((feld) => {
    const wahl = feld.querySelector('input[type="file"]');
    const stand = feld.querySelector('.pe-ablage-stand');
    const csrf = (document.querySelector('meta[name="praxisherz-csrf"]') || {}).content || '';
    const sagen = (text, fehler) => { stand.hidden = false; stand.textContent = text; stand.classList.toggle('fehler', !!fehler); };
    // Auswahl der Art: data-kategorie nennt das Auswahlfeld (Vorgabe #pe-kategorie). Mehrere Dateien gehen nacheinander, danach lädt die Seite neu.
    const kategorie = () => (document.getElementById(feld.dataset.kategorie || 'pe-kategorie') || {}).value || '';
    const eine = (datei) => fetch(feld.dataset.hochladen, { method: 'POST', credentials: 'same-origin', body: datei,
      headers: { 'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': csrf, 'X-Personal-Datei': encodeURIComponent(datei.name), 'X-Personal-Kategorie': kategorie() } })
      .then((r) => r.json().catch(() => ({ error: 'Hochladen nicht möglich.' })).then((d) => ({ ok: r.ok, d })))
      .then(({ ok, d }) => { if (!ok || d.error) throw new Error(d.error || 'Hochladen nicht möglich.'); });
    const senden = (dateien) => {
      const liste = Array.from(dateien || []).filter(Boolean);
      if (!liste.length) return;
      const gross = liste.find((d) => d.size > 7 * 1024 * 1024);
      if (gross) { sagen('„' + gross.name + '“ ist zu groß (höchstens 7 MB).', true); return; }
      liste.reduce((p, datei, i) => p.then(() => { sagen('„' + datei.name + '“ wird hochgeladen' + (liste.length > 1 ? ' (' + (i + 1) + ' von ' + liste.length + ')' : '') + ' …'); return eine(datei); }), Promise.resolve())
        .then(() => {
          const [weg, anker] = feld.dataset.weiter.split('#');
          window.location.href = weg + (weg.includes('?') ? '&' : '?') + 'ok=dok' + (anker ? '#' + anker : '');
        })
        .catch((e) => sagen(e instanceof TypeError ? 'Hochladen nicht möglich. Bitte die Verbindung prüfen.' : e.message, true));
    };
    feld.addEventListener('click', (e) => { if (e.target !== wahl) wahl.click(); });
    feld.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); wahl.click(); } });
    wahl.addEventListener('change', () => senden(wahl.files));
    ['dragenter', 'dragover'].forEach((n) => feld.addEventListener(n, (e) => { e.preventDefault(); feld.classList.add('ziel'); }));
    ['dragleave', 'drop'].forEach((n) => feld.addEventListener(n, (e) => { e.preventDefault(); feld.classList.remove('ziel'); }));
    feld.addEventListener('drop', (e) => senden(e.dataTransfer.files));
  });

  // Team → Fortbildungen, „Für mehrere eintragen“: Alle/Keine/Fehlt-oder-fällig; beim Wechsel der Art die Vorwahl neu setzen (data-faellig = Arten je Person).
  const alleWahl = document.querySelector('[data-pe-alle]');
  const alleArt = document.querySelector('select[data-pe-alle-art]');
  if (alleWahl) {
    const haken = Array.from(alleWahl.querySelectorAll('input[type="checkbox"]'));
    const faellig = () => { const art = alleArt ? alleArt.value : ''; haken.forEach((h) => { h.checked = (h.dataset.faellig || '').split(',').includes(art); }); };
    alleWahl.querySelectorAll('[data-pe-alle-wahl]').forEach((b) => b.addEventListener('click', () => {
      if (b.dataset.peAlleWahl === 'faellig') faellig(); else haken.forEach((h) => { h.checked = b.dataset.peAlleWahl === 'alle'; });
    }));
    if (alleArt) alleArt.addEventListener('change', faellig);
  }

  // Reiter Zeugnis: „Text aus den Vorlagen erzeugen“ holt den Text vom Server (gleiche Vorlagen wie beim Drucken) und füllt das Textfeld.
  const zgKnopf = document.querySelector('[data-pe-zeugnis-neu]');
  const zgText = document.querySelector('textarea[data-pe-zeugnis-text]');
  if (zgKnopf && zgText) {
    zgKnopf.addEventListener('click', () => {
      const form = zgKnopf.closest('form');
      const daten = {};
      new FormData(form).forEach((w, n) => { if (n !== 'text' && n !== 'praxisherz-csrf' && n !== 'aktion') daten[n] = w; });
      const csrf = (document.querySelector('meta[name="praxisherz-csrf"]') || {}).content || '';
      zgKnopf.disabled = true;
      fetch(form.action.replace(/\/team.*$/, '') + '/zeugnis/vorschau', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf }, body: JSON.stringify(daten) })
        .then((r) => r.json().catch(() => ({ error: 'Vorschau nicht möglich.' })))
        .then((d) => { if (d.error) throw new Error(d.error); zgText.value = d.text; zgText.focus(); })
        .catch((e) => { if (window.Praxisherz && Praxisherz.meldung) Praxisherz.meldung(e.message, false); else zgText.value = e.message; })
        .finally(() => { zgKnopf.disabled = false; });
    });
    // Klickvorlagen als Chips: die gewählte Stufe hervorheben
    document.querySelectorAll('.pe-stufen-wahl').forEach((f) => f.addEventListener('change', () => f.querySelectorAll('.pe-stufe').forEach((l) => l.classList.toggle('on', l.querySelector('input').checked))));
  }

  // Urlaubsantrag: Der letzte Tag folgt dem ersten; im Kalender darunter setzt der erste Klick den ersten, der zweite den letzten Tag.
  const zr = document.querySelector('[data-pe-zeitraum]');
  const von = document.querySelector('input[data-pe-von]');
  const bis = document.querySelector('input[data-pe-bis]');
  if (von && bis) {
    const gueltig = (s) => /^\d{4}-\d{2}-\d{2}$/.test(s);
    const zwei = (n) => String(n).padStart(2, '0');
    const plus = (d, n) => { const t = new Date(Date.UTC(+d.slice(0, 4), +d.slice(5, 7) - 1, +d.slice(8, 10) + n)); return t.getUTCFullYear() + '-' + zwei(t.getUTCMonth() + 1) + '-' + zwei(t.getUTCDate()); };
    const wtag = (d) => (new Date(Date.UTC(+d.slice(0, 4), +d.slice(5, 7) - 1, +d.slice(8, 10))).getUTCDay() + 6) % 7;
    const deutsch = (d) => d.slice(8, 10) + '.' + d.slice(5, 7) + '.' + d.slice(0, 4);
    const MONATE = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    const TAGE = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
    let vorher = von.value;
    let wartet = gueltig(von.value) && bis.value === von.value;
    let monat = (gueltig(von.value) ? von.value : (zr ? zr.dataset.heute : '') || '').slice(0, 7);
    let zeichnen = () => {};
    let faerben = () => {};

    von.addEventListener('change', () => {
      if (!gueltig(von.value)) return;
      // folgt, solange der letzte Tag leer ist, noch dem alten ersten Tag entspricht oder vor dem neuen läge
      if (!gueltig(bis.value) || bis.value === vorher || bis.value < von.value) { bis.value = von.value; wartet = true; }
      bis.min = von.value;
      vorher = von.value;
      monat = von.value.slice(0, 7);
      zeichnen();
    });
    bis.addEventListener('change', () => { wartet = false; faerben(); });

    if (zr && monat) {
      let daten = { feiertag: {}, zu: [] };
      try { daten = JSON.parse(zr.querySelector('script').textContent) || daten; } catch (e) { /* ohne Feiertage */ }
      const feiertag = daten.feiertag && !Array.isArray(daten.feiertag) ? daten.feiertag : {};
      const zu = new Set(daten.zu || []);
      const sperre = new Set(daten.sperre || []);
      const min = zr.dataset.min || '';
      const el = (name, klasse, text) => { const e = document.createElement(name); if (klasse) e.className = klasse; if (text !== undefined) e.textContent = text; return e; };
      const kopf = el('div', 'pe-zr-kopf');
      const blatt = (richtung, titel) => {
        const b = el('button', 'ib');
        b.type = 'button'; b.title = titel; b.setAttribute('aria-label', titel);
        if (window.Praxisherz && window.Praxisherz.symbol) b.appendChild(window.Praxisherz.symbol(richtung < 0 ? 'zurueck' : 'weiter')); else b.textContent = richtung < 0 ? '‹' : '›';
        b.addEventListener('click', () => { monat = plus(monat + '-15', richtung * 30).slice(0, 7); zeichnen(); });
        return b;
      };
      const text = el('p', 'pe-zr-text');
      text.setAttribute('role', 'status');
      const monate = el('div', 'pe-zr-monate');
      kopf.append(blatt(-1, 'Monat davor'), text, blatt(1, 'Monat danach'));
      zr.append(kopf, monate);
      zr.hidden = false;

      faerben = (zeiger) => {
        const a = gueltig(von.value) ? von.value : '';
        let e = gueltig(bis.value) && bis.value >= a ? bis.value : a;
        const probe = wartet && zeiger && a && zeiger > a;
        if (probe) e = zeiger;
        monate.querySelectorAll('button[data-d]').forEach((b) => {
          const d = b.dataset.d;
          const drin = a !== '' && d >= a && d <= e;
          b.classList.toggle('in', drin);
          b.classList.toggle('rand', drin && (d === a || d === e));
          b.classList.toggle('probe', drin && !!probe);
          b.setAttribute('aria-pressed', drin ? 'true' : 'false');
        });
        if (!a) { text.textContent = 'Im Kalender den ersten Tag anklicken.'; return; }
        const n = Math.round((Date.parse(e) - Date.parse(a)) / 86400000) + 1;
        text.textContent = (n === 1 ? TAGE[wtag(a)] + ', ' + deutsch(a) + ' · 1 Tag' : TAGE[wtag(a)] + ', ' + deutsch(a) + ' bis ' + TAGE[wtag(e)] + ', ' + deutsch(e) + ' · ' + n + ' Kalendertage')
          + (wartet ? ' – für mehrere Tage jetzt den letzten Tag anklicken' : '');
      };

      zeichnen = () => {
        monate.textContent = '';
        for (let i = 0; i < 2; i++) {
          const m = i === 0 ? monat : plus(monat + '-15', 30).slice(0, 7);
          const kasten = el('div', 'pe-monat');
          kasten.appendChild(el('h3', '', MONATE[+m.slice(5, 7) - 1] + ' ' + m.slice(0, 4)));
          const gitter = el('div', 'pe-tage pe-zr-tage');
          TAGE.forEach((t) => gitter.appendChild(el('span', 'kopf', t)));
          for (let l = wtag(m + '-01'); l > 0; l--) gitter.appendChild(el('span'));
          for (let d = m + '-01'; d.slice(0, 7) === m; d = plus(d, 1)) {
            const b = el('button', '', String(+d.slice(8, 10)));
            b.type = 'button';
            b.dataset.d = d;
            const name = feiertag[d] !== undefined ? (feiertag[d] || 'Feiertag') : (zu.has(d) ? 'Praxis geschlossen' : (sperre.has(d) ? 'Urlaubssperre' : ''));
            if (sperre.has(d)) b.classList.add('sp');
            if (feiertag[d] !== undefined) b.classList.add('ft'); else if (wtag(d) > 4) b.classList.add('we'); else if (zu.has(d)) b.classList.add('zu');
            if (d === zr.dataset.heute) b.classList.add('heute');
            b.title = deutsch(d) + (name ? ' · ' + name : '');
            b.setAttribute('aria-label', TAGE[wtag(d)] + ', ' + deutsch(d) + (name ? ', ' + name : ''));
            if (min && d < min) b.disabled = true;
            gitter.appendChild(b);
          }
          kasten.appendChild(gitter);
          monate.appendChild(kasten);
        }
        faerben();
      };

      monate.addEventListener('click', (e) => {
        const b = e.target.closest('button[data-d]');
        if (!b || b.disabled) return;
        const d = b.dataset.d;
        if (wartet && gueltig(von.value) && d > von.value) { bis.value = d; wartet = false; } else { von.value = d; bis.value = d; bis.min = d; vorher = d; wartet = true; }
        faerben();
      });
      monate.addEventListener('mouseover', (e) => { const b = e.target.closest('button[data-d]'); if (b && wartet) faerben(b.dataset.d); });
      monate.addEventListener('mouseleave', () => { if (wartet) faerben(); });
      zeichnen();
    }
  }

  // Dienstplan: Eine gewählte Schicht trägt ihre Uhrzeit, Pausen und Arbeitsplätze in die Felder ein (sichtbar und beim Speichern sicher übernommen)
  document.addEventListener('change', (e) => {
    const wahl = e.target.closest && e.target.closest('select[data-pe-schicht]');
    if (!wahl || !wahl.form) return;
    const o = wahl.options[wahl.selectedIndex];
    let w = null;
    try { w = o && o.dataset.schicht ? JSON.parse(o.dataset.schicht) : null; } catch (x) { w = null; }
    if (!w || typeof w !== 'object') return;
    ['von', 'bis', 'p1von', 'p1bis', 'p2von', 'p2bis', 'pause', 'platz', 'w1um', 'w1platz', 'w2um', 'w2platz', 'w3um', 'w3platz', 'w4um', 'w4platz'].forEach((n) => {
      const f = wahl.form.elements[n];
      if (f && typeof w[n] === 'string') f.value = w[n];
    });
    const mehr = wahl.form.querySelector('details.pe-dp-mehr');
    if (mehr && (w.p2von || w.pause)) mehr.open = true;
    const wechsel = wahl.form.querySelector('details.pe-dp-wechsel');
    if (wechsel && w.w1um) wechsel.open = true;
  });

  // Zeiterfassung: Uhr der Stempelkarte läuft im Browser weiter
  const uhren = document.querySelectorAll('[data-pe-uhr]');
  if (uhren.length) {
    const zwei = (n) => String(n).padStart(2, '0');
    const ticken = () => { const d = new Date(); uhren.forEach((u) => { u.textContent = zwei(d.getHours()) + ':' + zwei(d.getMinutes()); }); };
    ticken();
    setInterval(ticken, 5000);
  }

  // Terminal: Das Feld für den Chip behält den Zeiger; die letzte Meldung verschwindet nach kurzer Zeit (der Nächste soll sie nicht für seine halten)
  const chip = document.querySelector('[data-pe-chip]');
  if (chip) {
    chip.focus();
    document.addEventListener('click', (e) => { if (!e.target.closest('a, button, input, summary')) chip.focus(); });
    window.addEventListener('focus', () => chip.focus());
    const meldung = document.querySelector('[data-pe-chip-meldung]');
    if (meldung && meldung.textContent.trim() !== '') setTimeout(() => { meldung.textContent = ''; }, 8000);
  }

  // Terminal mit Mitarbeiterkarte: Die Basis prüft die Karte am Leser dieses PCs; die Seite fragt alle zwei Sekunden, ob eine neu aufliegt.
  // Bestätigung groß am Bildschirm und als Ton (Kommen steigend, Gehen fallend, Fehler tief). Die Abfrage hält die Sitzung des Terminals wach.
  const karte = document.querySelector('[data-pe-karte]');
  const bild = document.querySelector('[data-pe-karte-bild]');
  if (karte && bild) {
    const csrf = (document.querySelector('meta[name="praxisherz-csrf"]') || {}).content || '';
    let audio = null, aus = null;
    const audioAn = () => { try { audio = audio || new (window.AudioContext || window.webkitAudioContext)(); if (audio.state === 'suspended') audio.resume(); } catch (e) { audio = null; } };
    document.addEventListener('pointerdown', audioAn);
    document.addEventListener('keydown', audioAn);
    const ton = (art) => {
      audioAn();
      if (!audio || audio.state !== 'running') return;
      const folge = { kommt: [660, 880], weiter: [660, 880], geht: [880, 660], schon: [660], fehler: [220, 220] }[art] || [660];
      folge.forEach((hz, i) => {
        const o = audio.createOscillator(), g = audio.createGain(), ab = audio.currentTime + i * 0.2;
        o.type = art === 'fehler' ? 'square' : 'sine'; o.frequency.value = hz;
        g.gain.setValueAtTime(0.0001, ab); g.gain.exponentialRampToValueAtTime(0.25, ab + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, ab + 0.17);
        o.connect(g); g.connect(audio.destination); o.start(ab); o.stop(ab + 0.18);
      });
    };
    const zeigen = (d) => {
      bild.className = 'pe-karte-bild ' + (d.art === 'fehler' ? 'fehler' : (d.art === 'geht' ? 'geht' : (d.art === 'schon' ? 'schon' : 'kommt')));
      bild.querySelector('strong').textContent = d.titel || (d.art === 'fehler' ? 'Nicht gestempelt' : (d.name || 'Karte erkannt'));
      bild.querySelector('span').textContent = d.text || '';
      bild.hidden = false;
      ton(d.art);
      clearTimeout(aus);
      aus = setTimeout(() => { bild.hidden = true; }, d.art === 'fehler' ? 9000 : 6000);
    };
    const fragen = () => {
      if (document.hidden) return;
      fetch(karte.getAttribute('data-pe-karte'), { method: 'POST', credentials: 'same-origin', headers: { 'X-Praxisherz-Csrf': csrf, Accept: 'application/json' } })
        .then((r) => r.json())
        .then((d) => { if (d && d.error) { zeigen({ art: 'fehler', text: d.error }); clearInterval(takt); } else if (d && d.neu) zeigen(d); })
        .catch(() => { /* Server kurz nicht erreichbar: beim nächsten Mal wieder */ });
    };
    const takt = setInterval(fragen, 2000);
    fragen();
  }
})();

// Vorlagen für Anzeigentexte und E-Mails: gewählte Vorlage in die gleichnamigen Felder des Formulars einsetzen; Getipptes nur nach Rückfrage überschreiben
(function () {
  document.querySelectorAll('select[data-pe-vorlage]').forEach((wahl) => {
    const kasten = wahl.closest('.pe-vl');
    const form = wahl.closest('form');
    const frage = kasten.querySelector('.pe-ueber');
    const daten = JSON.parse(kasten.querySelector('script[data-pe-vorlagen]').textContent);
    const feld = (n) => form.elements.namedItem(n);
    const felder = Array.from(new Set([].concat(...Object.values(daten).map(Object.keys)))).filter((n) => feld(n));
    let stand = {};
    let zuletzt = '';
    const merken = () => { felder.forEach((n) => { stand[n] = feld(n).value; }); };
    // Ausgangswerte aus dem Dokument, nicht die Eingaben, die core.js nach einem Fehler zurückholt
    felder.forEach((n) => { const f = feld(n); stand[n] = f.tagName === 'SELECT' ? (Array.from(f.options).find((o) => o.defaultSelected) || f.options[0]).value : f.defaultValue; });
    const einsetzen = () => {
      const v = daten[wahl.value];
      Object.keys(v).forEach((n) => { const f = feld(n); if (f) { f.value = v[n]; f.dispatchEvent(new Event('input', { bubbles: true })); } });
      zuletzt = wahl.value;
      frage.hidden = true;
      merken();
    };
    wahl.addEventListener('change', () => {
      frage.hidden = true;
      if (!daten[wahl.value]) return;
      if (felder.some((n) => feld(n).value !== stand[n])) { frage.hidden = false; frage.querySelector('[data-pe-ja]').focus(); } else einsetzen();
    });
    frage.querySelector('[data-pe-ja]').addEventListener('click', einsetzen);
    frage.querySelector('[data-pe-nein]').addEventListener('click', () => { frage.hidden = true; wahl.value = zuletzt; wahl.focus(); });
  });

  // Vorschau rechts läuft beim Tippen mit (nur Textinhalt, nie HTML)
  const schau = document.querySelector('[data-pe-vorschau]');
  const form = schau && document.querySelector('.pe-hpm form.pe-form');
  if (!form) return;
  const wert = (n) => { const f = form.elements.namedItem(n); return f ? f.value : null; };
  const datum = (d) => d.slice(8, 10) + '.' + d.slice(5, 7) + '.' + d.slice(0, 4);
  const zeigen = () => {
    const mit = schau.querySelector('[data-vs-ersetzen]');
    const ersatz = mit ? JSON.parse(mit.dataset.vsErsetzen) : {};
    schau.querySelectorAll('[data-vs]').forEach((z) => { const w = wert(z.dataset.vs); if (w !== null) z.textContent = w.replace(/\{[a-z]+\}/g, (p) => (p in ersatz ? ersatz[p] : p)); });
    schau.querySelectorAll('[data-vs-liste]').forEach((ul) => {
      ul.replaceChildren(...wert(ul.dataset.vsListe).split('\n').map((z) => z.trim().replace(/^[-–•* ]+/, '')).filter(Boolean).slice(0, 20).map((z) => { const li = document.createElement('li'); li.textContent = z; return li; }));
    });
    schau.querySelectorAll('[data-vs-teil]').forEach((t) => { t.hidden = wert(t.dataset.vsTeil).trim() === ''; });
    const meta = schau.querySelector('[data-vs-meta]');
    if (meta) meta.textContent = [form.elements.namedItem('umfang').selectedOptions[0].textContent, wert('stunden'), wert('beginn') ? 'ab ' + datum(wert('beginn')) : 'ab sofort'].filter(Boolean).join(' · ');
  };
  form.addEventListener('input', zeigen);
  form.addEventListener('change', zeigen);
  zeigen();   // core.js holt nach einer Fehlermeldung die Eingaben zurück, bevor dieses Skript läuft

  // Schalter, Links und andere Formulare laden die Seite neu: Ungespeichertes erst nach Rückfrage verwerfen
  const getippt = () => Array.from(form.elements).some((f) => f.name && f.type !== 'hidden' && (f.type === 'checkbox' ? f.checked !== f.defaultChecked
    : f.tagName === 'SELECT' ? f.value !== (Array.from(f.options).find((o) => o.defaultSelected) || f.options[0]).value : 'defaultValue' in f && f.value !== f.defaultValue));
  const frage = document.createElement('p');
  frage.className = 'pe-ueber';
  frage.setAttribute('role', 'alert');
  frage.append('Ihr Text ist noch nicht gespeichert. ');
  const knopf = (t) => { const b = document.createElement('button'); b.type = 'button'; b.className = 'secondary'; b.textContent = t; frage.append(b); return b; };
  const ja = knopf('Verwerfen');
  const nein = knopf('Zurück zum Text');
  let weiter = null;
  let frei = false;
  const halt = (e, ziel, dann) => {
    e.preventDefault();
    e.stopImmediatePropagation();
    weiter = dann;
    (ziel.closest('ul, nav, .pe-hplinks, .pe-plan-kopf') || ziel).insertAdjacentElement('afterend', frage);
    ja.focus();
  };
  ja.addEventListener('click', () => { frei = true; weiter(); });
  nein.addEventListener('click', () => { frage.remove(); form.querySelector('textarea, input:not([type=hidden])').focus(); });
  window.addEventListener('submit', (e) => {
    if (frei || e.target === form || !e.target.closest('.pe-hp') || !getippt()) return;
    halt(e, e.target, () => e.target.requestSubmit(e.submitter));
  }, true);
  window.addEventListener('click', (e) => {
    const a = e.target.closest && e.target.closest('.pe-hp a[href]');
    if (!a || frei || a.target === '_blank' || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || !getippt()) return;
    halt(e, a, () => { location.href = a.href; });
  }, true);
})();

// Stellentext für Jobbörsen kopieren (Team → Homepage → Stelle)
(function () {
  document.querySelectorAll('[data-pe-kopieren]').forEach((knopf) => {
    knopf.addEventListener('click', () => {
      const feld = document.querySelector('[data-pe-kopiertext]');
      const marke = document.querySelector('[data-pe-kopiert]');
      if (!feld) return;
      const fertig = () => { if (marke) { marke.hidden = false; setTimeout(() => { marke.hidden = true; }, 3000); } };
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(feld.value).then(fertig, () => { feld.select(); document.execCommand('copy'); fertig(); });
      } else { feld.select(); document.execCommand('copy'); fertig(); }
    });
  });
})();

// Teamtabellen (Dienstplan, Urlaubsplan): passt nicht alles ins Bild, zu heute bzw. zum gewählten Antrag rollen
(function () {
  document.querySelectorAll('.pe-breit').forEach((b) => {
    if (b.scrollWidth <= b.clientWidth) return;
    const ziel = b.querySelector('tbody .pe-bearb, tbody .pe-dieser') || b.querySelector('th.heute');
    const name = b.querySelector('th.n');
    const r = ziel && ziel.getBoundingClientRect();
    if (r && r.right > b.getBoundingClientRect().right) b.scrollLeft = Math.max(0, r.left - b.getBoundingClientRect().left + b.scrollLeft - (name ? name.offsetWidth : 0) - 4);
  });
})();

// Abwesenheit eintragen: bei „Krank“ ist der erste Tag heute vorbelegt, die Bescheinigung nur dort zu sehen, die Notiz dort nicht (wird nie gespeichert)
(function () {
  const art = document.querySelector('select[data-pe-art]');
  if (!art) return;
  const von = document.querySelector('input[data-pe-von]');
  const zeigen = () => {
    const krank = art.value === 'krank';
    document.querySelectorAll('[data-pe-nur-krank]').forEach((f) => { f.closest('label').hidden = !krank; });
    document.querySelectorAll('[data-pe-ohne-krank]').forEach((f) => { f.closest('label').hidden = krank; });
    if (krank && von && von.value === '') { von.value = art.dataset.heute; von.dispatchEvent(new Event('change', { bubbles: true })); }
  };
  art.addEventListener('change', zeigen);
  zeigen();
})();

// Verbandbuch: anrufen, suchen, Schritte ordnen, am Handy den angetippten Eintrag ins Bild holen
(function () {
  const P = window.Praxisherz;
  // Mit dem Modul Telefon wählt das eigene Telefon; am Handy und ohne Telefon öffnet der Link das Telefon des Geräts
  document.querySelectorAll('[data-vb-anrufen]').forEach((a) => a.addEventListener('click', (e) => {
    if (!P || !P.anrufen || !document.querySelector('.menu-app[data-modul="telefon"]') || window.matchMedia('(max-width: 760px)').matches) return;
    e.preventDefault();
    P.anrufen(a.dataset.vbAnrufen, a, true);
  }));
  const suche = document.querySelector('[data-vb-suche]');
  if (suche) suche.addEventListener('input', () => {
    const worte = suche.value.toLowerCase().split(/\s+/);
    document.querySelectorAll('.vb-spalte .vg-zeile').forEach((z) => { z.hidden = !worte.every((w) => z.textContent.toLowerCase().includes(w)); });
  });
  document.querySelectorAll('[data-vb-reihe]').forEach((liste) => {
    if (!P || !P.ziehen || !P.griff) return;
    Array.from(liste.children).forEach((z) => z.prepend(P.griff()));
    P.ziehen(liste, { zeile: '.vb-ezeile', griff: '.zieh-griff', name: (z) => z.querySelector('input[name="text[]"]').value || 'leere Zeile', fertig: (e) => liste.insertBefore(e.zeile, e.vor) });
  });
  // „Ergänzen“: gleich im Textfeld weiterschreiben
  const nachtrag = document.querySelector('.vb-ergaenzen textarea');
  if (nachtrag) document.querySelector('a[href="#nachtrag"]').addEventListener('click', () => setTimeout(() => nachtrag.focus(), 0));
  // Abgeschickt und mit „Zurück“ wieder da: leeren, damit am gemeinsamen PC niemand fremde Angaben sieht
  document.querySelectorAll('form[data-vb-neu]').forEach((f) => {
    let weg = false;
    f.addEventListener('submit', () => { weg = true; });
    window.addEventListener('pageshow', (e) => { if (e.persisted && weg) { f.reset(); weg = false; } });
  });
})();
