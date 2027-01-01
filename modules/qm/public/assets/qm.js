// Qualitätsmanagement: Handbuch-Baum (Ziehen, Menüs, Verschieben), Editor, Bilder, Import, Sofortsuche. Ohne fremde Bibliotheken (CSP: nur eigene Skripte).
(() => {
  'use strict';
  const meta = (n) => (document.querySelector('meta[name="' + n + '"]') || {}).content || '';
  const csrf = meta('praxisherz-csrf');
  const basis = meta('qm-basis') || '/qm';

  // Rückfragen vor heiklen Knöpfen stellt core.js (data-frage, data-loeschen).
  document.addEventListener('click', (e) => {
    if (e.target.closest('[data-drucken]')) window.print();
  });

  // ---- Handbuch: Baum mit Ordnern und Dokumenten ----
  const baum = document.querySelector('.qm-b');
  const liste = document.getElementById('qm-liste');
  const lager = (art, name, wert) => { try { if (wert === undefined) return window[art].getItem(name); if (wert === null) window[art].removeItem(name); else window[art].setItem(name, wert); } catch (_) { /* gesperrt */ } return null; };
  /** Welche Ordner auf- oder zugeklappt sind, merkt sich der Browser ({id: true|false}). */
  const klappLesen = () => { try { return JSON.parse(lager('localStorage', 'qm-baum') || '{}') || {}; } catch (_) { return {}; } };
  const klappMerken = (id, auf) => { const k = klappLesen(); k[id] = auf; lager('localStorage', 'qm-baum', JSON.stringify(k)); };
  if (baum && liste) {
    const gefiltert = baum.dataset.gefiltert === '1';
    if (baum.dataset.auf) klappMerken(baum.dataset.auf, true);
    const klapp = klappLesen();
    if (!gefiltert) {
      liste.querySelectorAll('li.qm-o').forEach((li) => {
        const d = li.querySelector(':scope > details');
        const w = klapp[li.dataset.ordner];
        // Der Weg zum gewählten Dokument bleibt offen, auch wenn der Ordner zuletzt zugeklappt war.
        if (w === true || (w === false && !li.querySelector('li.qm-d.gewaehlt'))) d.open = w;
      });
    }
    let stumm = false;
    liste.addEventListener('toggle', (e) => {
      const li = e.target.parentElement;
      if (!stumm && !gefiltert && li && li.matches('li.qm-o') && e.target.parentElement.parentElement.closest('#qm-liste')) klappMerken(li.dataset.ordner, e.target.open);
    }, true);

    // Sofortsuche (Namensschnipsel im Titel und in den Tags): Ordner ohne Treffer verschwinden, die anderen klappen auf.
    const feld = document.querySelector('input[data-live]');
    if (feld) {
      const leer = baum.querySelector('.qm-leer');
      let vorher = null;
      const filtern = () => {
        const q = feld.value.trim().toLowerCase();
        const ordner = [...liste.querySelectorAll('li.qm-o')];
        stumm = true;
        if (q !== '' && vorher === null) vorher = ordner.map((li) => li.querySelector(':scope > details').open);
        let sichtbar = 0;
        liste.querySelectorAll('li.qm-d').forEach((li) => { const an = q === '' || (li.dataset.suche || '').includes(q); li.hidden = !an; if (an) sichtbar++; });
        ordner.forEach((li, i) => {
          const d = li.querySelector(':scope > details');
          if (q === '') { li.hidden = false; if (vorher) d.open = vorher[i]; return; }
          li.hidden = !li.querySelector('li.qm-d:not([hidden])');
          d.open = true;
        });
        if (q === '') vorher = null;
        if (leer) leer.hidden = sichtbar > 0 || liste.querySelectorAll('li.qm-d').length === 0;
        setTimeout(() => { stumm = false; }, 0);
      };
      // Volltextsuche bleibt beim Server; ohne Häkchen filtert die Seite sofort.
      const text = feld.form && feld.form.querySelector('input[name="text"]');
      feld.addEventListener('input', () => { if (!text || !text.checked) filtern(); });
    }

    // Menüs („+“ und „…“): nur eines offen, Klick daneben oder Esc schließt.
    const menues = () => baum.querySelectorAll('details.qm-menue[open]');
    baum.addEventListener('toggle', (e) => { if (e.target.matches && e.target.matches('details.qm-menue') && e.target.open) menues().forEach((m) => { if (m !== e.target) m.open = false; }); }, true);
    document.addEventListener('click', (e) => { menues().forEach((m) => { if (!m.contains(e.target)) m.open = false; }); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') menues().forEach((m) => { m.open = false; }); });
  }

  // Verschieben: Ziehen im Baum oder „Verschieben nach …“; danach Meldung mit „Rückgängig“.
  const toast = (text, zurueck) => {
    const alt = document.querySelector('.qm-toast'); if (alt) alt.remove();
    const t = document.createElement('div');
    t.className = 'qm-toast'; t.setAttribute('role', 'status');
    const s = document.createElement('span'); s.textContent = text; t.appendChild(s);
    if (zurueck && zurueck.length) {
      const b = document.createElement('button'); b.type = 'button'; b.textContent = 'Rückgängig';
      b.addEventListener('click', () => { b.disabled = true; bewegen(zurueck, true); });
      t.appendChild(b);
    }
    document.body.appendChild(t);
    setTimeout(() => t.remove(), zurueck && zurueck.length ? 20000 : 6000);
  };
  async function bewegen(posten, zurueckholen) {
    try {
      const r = await fetch(basis + '/verschieben', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf }, body: JSON.stringify({ posten }) });
      const d = await r.json().catch(() => ({ error: 'Antwort nicht lesbar (' + r.status + ').' }));
      if (!r.ok || !d.ok) throw new Error(d.error || 'Verschieben nicht möglich.');
      posten.forEach((p) => { if (p.ziel > 0) klappMerken(p.ziel, true); });
      lager('sessionStorage', 'qm-verschoben', JSON.stringify({ text: zurueckholen ? 'Rückgängig gemacht.' : d.text, zurueck: zurueckholen ? [] : d.zurueck, y: window.scrollY }));
      // Ohne die alten Meldungen der Adresse neu laden; der Baum kommt frisch vom Server (Zähler, Reihenfolge).
      const u = new URL(location.href); ['ok', 'fehler', 's', 'auf'].forEach((k) => u.searchParams.delete(k));
      location.replace(u.pathname + u.search);
    } catch (err) {
      window.Praxisherz.meldung(err.message, false, baum || document.querySelector('main'));
    }
  }
  const verschoben = lager('sessionStorage', 'qm-verschoben');
  if (verschoben) {
    lager('sessionStorage', 'qm-verschoben', null);
    try { const v = JSON.parse(verschoben); if (baum) { window.scrollTo(0, v.y || 0); toast(v.text, v.zurueck); } } catch (_) { /* nichts */ }
  }

  if (baum && baum.dataset.ziehen === '1') {
    let zieh = null;       // {art, id, el, eltern}
    let ziel = null;
    let warte = null;
    const elternVon = (el) => { const o = el.parentElement.closest('li.qm-o'); return o ? Number(o.dataset.ordner) : 0; };
    const zielVon = (el) => { const o = el.closest && el.closest('li.qm-o'); return o ? { id: Number(o.dataset.ordner), el: o } : { id: 0, el: baum }; };
    const erlaubt = (z) => zieh && z.id !== zieh.eltern && !(zieh.art === 'ordner' && (z.el === zieh.el || zieh.el.contains(z.el)));
    const zielSetzen = (z) => {
      if (ziel && (!z || ziel.el !== z.el)) { ziel.el.classList.remove('qm-ziel'); clearTimeout(warte); }
      if (z && (!ziel || ziel.el !== z.el)) {
        z.el.classList.add('qm-ziel');
        // Zugeklappte Ordner öffnen sich, wenn man kurz darüber hält.
        const d = z.el.querySelector(':scope > details');
        if (d && !d.open) warte = setTimeout(() => { d.open = true; }, 700);
      }
      ziel = z;
    };
    baum.addEventListener('dragstart', (e) => {
      const el = e.target.closest && e.target.closest('li.qm-d, li.qm-o');
      if (!el || !baum.contains(el) || (el.matches('li.qm-o') && !e.target.closest('summary')) || e.target.closest('.qm-werk')) return;
      zieh = { art: el.matches('li.qm-d') ? 'dok' : 'ordner', id: Number(el.dataset.dok || el.dataset.ordner), el, eltern: elternVon(el) };
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', (el.querySelector('.qm-titel span, .qm-oname') || el).textContent);
      setTimeout(() => el.classList.add('qm-zieht'), 0);
    });
    baum.addEventListener('dragover', (e) => {
      if (!zieh) return;
      const z = zielVon(e.target);
      if (!erlaubt(z)) { zielSetzen(null); return; }
      e.preventDefault();
      e.dataTransfer.dropEffect = 'move';
      zielSetzen(z);
    });
    baum.addEventListener('dragleave', (e) => { if (!baum.contains(e.relatedTarget)) zielSetzen(null); });
    baum.addEventListener('drop', (e) => {
      if (!zieh) return;
      const z = zielVon(e.target);
      if (!erlaubt(z)) return;
      e.preventDefault();
      const p = [{ art: zieh.art, id: zieh.id, ziel: z.id }];
      zielSetzen(null);
      bewegen(p, false);
    });
    baum.addEventListener('dragend', () => { if (zieh) zieh.el.classList.remove('qm-zieht'); zielSetzen(null); zieh = null; });
  }

  // „Verschieben nach …“: Ordner aus einer Liste mit Suche wählen (Handy, Tablet, Tastatur).
  const dialog = document.getElementById('qm-ziel');
  if (dialog && dialog.showModal) {
    let was = null;
    const suche = document.getElementById('qm-ziel-suche');
    const keiner = document.getElementById('qm-ziel-leer');
    const knoepfe = [...dialog.querySelectorAll('button[data-ziel]')];
    const filtern = () => {
      const q = suche.value.trim().toLowerCase();
      let n = 0;
      knoepfe.forEach((b) => { const an = !b.dataset.aus && (q === '' || (b.dataset.suche || '').includes(q)); b.parentElement.hidden = !an; if (an) n++; });
      keiner.hidden = n > 0;
    };
    document.querySelectorAll('[data-ziel-wahl]').forEach((k) => {
      k.hidden = false;
      k.addEventListener('click', () => {
        const [art, id] = k.dataset.zielWahl.split(':');
        was = { art, id: Number(id) };
        // Ein Ordner kann nicht in sich selbst oder einen seiner Unterordner.
        const li = art === 'ordner' ? document.getElementById('o' + id) : null;
        const tabu = li ? [li, ...li.querySelectorAll('li.qm-o')].map((o) => o.dataset.ordner) : [];
        knoepfe.forEach((b) => { if (tabu.includes(b.dataset.ziel)) b.dataset.aus = '1'; else delete b.dataset.aus; });
        document.getElementById('qm-ziel-was').textContent = (art === 'ordner' ? 'Ordner „' : '„') + (k.dataset.name || '') + '“';
        suche.value = '';
        filtern();
        const m = k.closest('details.qm-menue'); if (m) m.open = false;
        dialog.showModal();
        suche.focus();
      });
    });
    suche.addEventListener('input', filtern);
    dialog.addEventListener('click', (e) => {
      if (e.target.closest('[data-zu]') || e.target === dialog) { dialog.close(); return; }
      const b = e.target.closest('button[data-ziel]');
      if (!b || !was) return;
      dialog.close();
      bewegen([{ art: was.art, id: was.id, ziel: Number(b.dataset.ziel) }], false);
    });
  }

  // Vorlegen: Gruppe wählen = alle Personen der Gruppe wählen
  document.querySelectorAll('form.qm-vorlegen').forEach((f) => {
    f.addEventListener('change', (e) => {
      const g = e.target.dataset && e.target.dataset.gruppe;
      if (g === undefined) return;
      f.querySelectorAll('input[name="personen[]"]').forEach((p) => {
        if (g === '*' || (p.dataset.gruppen || '').split('\n').includes(g)) p.checked = e.target.checked;
      });
    });
    f.addEventListener('submit', (e) => {
      if (!f.querySelector('input[name="personen[]"]:checked, input[name="gruppen[]"]:checked')) { e.preventDefault(); window.Praxisherz.meldung('Bitte mindestens eine Person oder Gruppe wählen.', false, f); }
    });
  });

  // Neues Dokument: Gerüst füllt Titel, Ordner und Tags vor (nur wenn noch leer)
  document.querySelectorAll('form.qm-neu input[name="geruest"]').forEach((r) => {
    r.addEventListener('change', () => {
      const f = r.form;
      const titel = f.querySelector('input[name="titel"]');
      if (r.dataset.titel && (titel.value === '' || titel.dataset.auto === '1')) { titel.value = r.dataset.titel; titel.dataset.auto = '1'; }
      if (r.dataset.ordner && r.dataset.ordner !== '0') f.querySelector('select[name="ordner"]').value = r.dataset.ordner;
      const tags = f.querySelector('input[name="tags"]');
      if (r.dataset.tags && tags.value === '') tags.value = r.dataset.tags;
    });
  });

  // Fehler und Beschwerden: Haken der Teambesprechung gilt sofort; am Handy den angeklickten Eintrag ins Bild holen (die Liste steht dort darüber)
  document.querySelectorAll('input[data-fe-sofort]').forEach((e) => e.addEventListener('change', () => e.form.requestSubmit()));
  // Neuer Eintrag abgeschickt: Holt der Browser die Seite mit „Zurück“ fertig ausgefüllt aus dem Speicher, das Formular leeren (nächste Person am gemeinsamen PC)
  document.querySelectorAll('form[data-fe-neu]').forEach((f) => {
    let weg = false;
    f.addEventListener('submit', () => { weg = true; });
    window.addEventListener('pageshow', (e) => { if (e.persisted && weg) { f.reset(); weg = false; } });
  });
  const feZeigen = document.querySelector('[data-fe-zeigen]');
  if (feZeigen && !location.hash && window.matchMedia('(max-width: 760px)').matches) feZeigen.scrollIntoView();

  async function hochladen(datei) {
    const r = await fetch(basis + '/bild', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': csrf }, body: datei });
    const d = await r.json().catch(() => ({ error: 'Antwort nicht lesbar (' + r.status + ').' }));
    if (!r.ok || !d.url) throw new Error(d.error || 'Hochladen nicht möglich.');
    return d.url;
  }

  // ---- Editor ----
  const editor = document.getElementById('qm-editor');
  if (editor) {
    const form = document.getElementById('qm-editor-form');
    const feld = document.getElementById('qm-inhalt');
    const status = document.getElementById('qm-status');
    const bildwahl = document.getElementById('qm-bilddatei');
    // Nach „inzwischen von jemand anderem geändert“ zeigt der Server die eigene, noch nicht gespeicherte Eingabe: beim Verlassen warnen.
    let geaendert = form.hasAttribute('data-ungespeichert');
    let bereich = null;
    if (geaendert) status.textContent = 'Nicht gespeichert';
    try { document.execCommand('defaultParagraphSeparator', false, 'p'); document.execCommand('styleWithCSS', false, false); } catch (_) { /* ältere Browser */ }
    if (editor.innerHTML.trim() === '') editor.innerHTML = '<p><br></p>';
    const merken = () => { const s = window.getSelection(); if (s.rangeCount && editor.contains(s.anchorNode)) bereich = s.getRangeAt(0).cloneRange(); };
    const zurueck = () => { editor.focus(); if (bereich) { const s = window.getSelection(); s.removeAllRanges(); s.addRange(bereich); } };
    editor.addEventListener('input', () => { geaendert = true; status.textContent = 'Nicht gespeichert'; });
    editor.addEventListener('keyup', merken);
    editor.addEventListener('mouseup', merken);
    window.addEventListener('beforeunload', (e) => { if (geaendert) { e.preventDefault(); e.returnValue = ''; } });
    form.addEventListener('submit', () => { feld.value = editor.innerHTML; geaendert = false; });

    /** Oberster Block (Kind des Editors), in dem der Cursor steht. */
    const block = () => { const s = window.getSelection(); let n = s.anchorNode; if (!n || !editor.contains(n) || n === editor) return null; while (n.parentNode !== editor) n = n.parentNode; return n; };
    const cursorIn = (el, ganz) => { const r = document.createRange(); r.selectNodeContents(el); if (!ganz) r.collapse(true); const s = window.getSelection(); s.removeAllRanges(); s.addRange(r); bereich = r.cloneRange(); };
    const zelle = () => { const s = window.getSelection(); const n = s.anchorNode && (s.anchorNode.nodeType === 1 ? s.anchorNode : s.anchorNode.parentElement); return n && editor.contains(n) ? n.closest('td,th') : null; };
    const einfuegen = (html) => { zurueck(); document.execCommand('insertHTML', false, html); geaendert = true; };
    const bilderEinfuegen = async (dateien) => {
      for (const d of dateien) {
        if (!/^image\/(png|jpeg|gif|webp)$/.test(d.type)) { status.textContent = d.name + ': nur PNG, JPEG, GIF oder WebP.'; continue; }
        status.textContent = 'Bild wird hochgeladen …';
        try { einfuegen('<img src="' + (await hochladen(d)) + '" alt="">'); status.textContent = 'Bild eingefügt, nicht gespeichert'; } catch (err) { status.textContent = err.message; }
      }
    };

    document.querySelector('.qm-leiste').addEventListener('click', (e) => {
      const b = e.target.closest('button[data-befehl]');
      if (!b) return;
      const c = b.dataset.befehl;
      zurueck();
      if (c === 'checkliste') {
        document.execCommand('insertUnorderedList');
        const s = window.getSelection();
        const ul = s.anchorNode && (s.anchorNode.nodeType === 1 ? s.anchorNode : s.anchorNode.parentElement).closest('ul');
        if (ul && editor.contains(ul)) ul.classList.toggle('checkliste');
      } else if (c === 'tabelle') {
        // Über das DOM statt insertHTML: Chrome zerlegt Tabellen sonst, z. B. direkt hinter einer Liste.
        const t = document.createElement('table');
        t.innerHTML = '<tbody><tr><th>Spalte 1</th><th>Spalte 2</th><th>Spalte 3</th></tr><tr><td><br></td><td><br></td><td><br></td></tr><tr><td><br></td><td><br></td><td><br></td></tr></tbody>';
        const b = block();
        if (!b) editor.appendChild(t);
        else if (b.nodeType === 1 && b.textContent.trim() === '' && !b.querySelector('img,table')) b.replaceWith(t);
        else b.after(t);
        if (!t.nextElementSibling) { const p = document.createElement('p'); p.innerHTML = '<br>'; t.after(p); }
        cursorIn(t.querySelector('th'), true);
      } else if (c === 'zeile' || c === 'spalte') {
        const z = zelle();
        if (!z) { status.textContent = 'Zuerst in eine Tabellenzelle klicken.'; return; }
        if (c === 'zeile') {
          const tr = z.parentElement; const neu = tr.cloneNode(true);
          neu.querySelectorAll('td,th').forEach((x) => { const td = document.createElement('td'); td.innerHTML = '<br>'; x.replaceWith(td); });
          tr.after(neu);
          cursorIn(neu.firstElementChild);
        } else {
          const i = Array.prototype.indexOf.call(z.parentElement.children, z);
          z.closest('table').querySelectorAll('tr').forEach((tr) => { const ref = tr.children[i]; const neu = document.createElement(ref && ref.tagName === 'TH' ? 'th' : 'td'); neu.innerHTML = '<br>'; if (ref) ref.after(neu); else tr.appendChild(neu); });
        }
        geaendert = true;
      } else if (c === 'bild') {
        merken(); bildwahl.click();
      } else if (c === 'link') {
        // Adresse in einem kleinen Feld neben dem Knopf abfragen (kein Browser-Fenster); die Auswahl im Text vorher merken.
        const sel = window.getSelection(); const bereich = sel.rangeCount ? sel.getRangeAt(0).cloneRange() : null;
        const alt = b.parentElement.querySelector('.qm-linkfeld'); if (alt) { alt.remove(); return; }
        const feld = document.createElement('input');
        feld.type = 'url'; feld.className = 'qm-linkfeld'; feld.value = 'https://'; feld.placeholder = 'https://…'; feld.setAttribute('aria-label', 'Adresse des Links, mit Eingabetaste übernehmen');
        b.after(feld); feld.focus(); feld.setSelectionRange(feld.value.length, feld.value.length);
        feld.addEventListener('keydown', (x) => {
          if (x.key === 'Escape') { feld.remove(); return; }
          if (x.key !== 'Enter') return;
          x.preventDefault();
          const url = feld.value.trim(); feld.remove();
          if (!/^(https?:\/\/|mailto:)/i.test(url)) { status.textContent = 'Die Adresse muss mit https:// beginnen.'; return; }
          if (bereich) { sel.removeAllRanges(); sel.addRange(bereich); }
          document.execCommand('createLink', false, url); geaendert = true;
        });
        feld.addEventListener('blur', () => setTimeout(() => feld.remove(), 150));
        return;
      } else if (c === 'formatBlock') {
        document.execCommand('formatBlock', false, b.dataset.wert);
      } else {
        document.execCommand(c);
      }
      geaendert = true;
      status.textContent = 'Nicht gespeichert';
      merken();
    });
    bildwahl.addEventListener('change', () => { bilderEinfuegen(Array.from(bildwahl.files)); bildwahl.value = ''; });
    editor.addEventListener('paste', (e) => {
      const dateien = Array.from((e.clipboardData || {}).files || []);
      if (dateien.length) { e.preventDefault(); merken(); bilderEinfuegen(dateien); }
    });
    editor.addEventListener('drop', (e) => {
      const dateien = Array.from((e.dataTransfer || {}).files || []);
      if (dateien.length) {
        e.preventDefault();
        if (document.caretRangeFromPoint) { const r = document.caretRangeFromPoint(e.clientX, e.clientY); if (r) bereich = r; }
        bilderEinfuegen(dateien);
      }
    });
    // Checkliste: Klick links neben einen Punkt hakt ihn ab
    editor.addEventListener('click', (e) => {
      const li = e.target.closest('ul.checkliste > li');
      if (li && e.offsetX < 22) { li.classList.toggle('erledigt'); geaendert = true; }
    });
  }

  // ---- Import ----
  const imp = document.getElementById('qm-import');
  if (imp) {
    const liste = document.getElementById('qm-import-ergebnis');
    const stand = document.getElementById('qm-import-stand');
    const zeile = (html, klasse) => { const li = document.createElement('li'); if (klasse) li.className = klasse; li.innerHTML = html; liste.appendChild(li); };
    const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    imp.addEventListener('submit', async (e) => {
      e.preventDefault();
      const dateien = [...imp.ordnerwahl.files, ...imp.dateien.files].filter((d) => /\.(docx|zip)$/i.test(d.name) && !/^(~\$|\.)/.test(d.name));
      const andere = imp.ordnerwahl.files.length + imp.dateien.files.length - dateien.length;
      if (!dateien.length && [...imp.ordnerwahl.files].some((d) => /\.html?$/i.test(d.name))) {
        stand.textContent = 'Seiten aus Confluence bitte als ZIP wählen (die heruntergeladene Datei, nicht entpacken).';
        return;
      }
      if (!dateien.length) { stand.textContent = 'Bitte einen Ordner oder Dateien (.docx, .zip) wählen.'; return; }
      const knopf = document.getElementById('qm-import-los');
      knopf.disabled = true;
      liste.innerHTML = '';
      let angelegt = 0;
      for (let i = 0; i < dateien.length; i++) {
        const d = dateien[i];
        const pfad = d.webkitRelativePath || d.name;
        stand.textContent = (i + 1) + ' von ' + dateien.length + ': ' + d.name;
        const kopf = (mehr) => Object.assign({ 'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': csrf, 'X-Qm-Pfad': encodeURIComponent(pfad),
          'X-Qm-Ordner': imp.ordner.value, 'X-Qm-Tags': encodeURIComponent(imp.tags.value), 'X-Qm-Struktur': imp.struktur.checked ? '1' : '0' }, mehr);
        const senden = async (pfadTeil, body, mehr) => {
          const r = await fetch(basis + pfadTeil, { method: 'POST', credentials: 'same-origin', body, headers: kopf(mehr) });
          const a = await r.json().catch(() => ({ error: 'Antwort nicht lesbar (' + r.status + ').' }));
          if (!r.ok) throw new Error(a.error || 'Fehler');
          return a;
        };
        const zeigen = (a) => {
          (a.angelegt || []).forEach((x) => { angelegt++; zeile('<a href="' + basis + '/dokument/' + Number(x.id) + '">' + esc(x.titel) + '</a>', 'ok'); });
          (a.hinweise || []).forEach((h) => zeile(esc(h), 'hinweis'));
        };
        try {
          if (/\.zip$/i.test(d.name)) {
            // ZIP in Teilen übertragen (Export eines Confluence-Bereichs ist oft größer als eine Anfrage), dann schrittweise übernehmen.
            const kennung = [...crypto.getRandomValues(new Uint8Array(16))].map((b) => b.toString(16).padStart(2, '0')).join('');
            const TEIL = 7000000;
            for (let ab = 0; ab < d.size; ab += TEIL) {
              stand.textContent = (i + 1) + ' von ' + dateien.length + ': ' + d.name + ' – Übertragung ' + Math.round(100 * ab / d.size) + ' %';
              await senden('/import/teil', d.slice(ab, ab + TEIL), { 'X-Qm-Upload': kennung, 'X-Qm-Ab': String(ab), 'X-Qm-Groesse': String(d.size) });
            }
            let weiter = 0;
            while (weiter !== null) {
              const a = await senden('/import/schritt', '', { 'X-Qm-Upload': kennung, 'X-Qm-Ab': String(weiter) });
              zeigen(a);
              weiter = a.weiter === null || a.weiter === undefined ? null : Number(a.weiter);
              if (weiter !== null) stand.textContent = (i + 1) + ' von ' + dateien.length + ': ' + d.name + ' – ' + weiter + ' von ' + a.gesamt + ' übernommen';
            }
          } else {
            zeigen(await senden('/import', d, {}));
          }
        } catch (err) {
          zeile(esc(d.name) + ': ' + esc(err.message), 'fehler');
        }
      }
      if (andere > 0) zeile(andere + ' andere Dateien (z. B. PDF, Excel) wurden nicht übernommen.', 'hinweis');
      stand.textContent = 'Fertig: ' + angelegt + ' Dokument(e) als Entwurf angelegt.';
      knopf.disabled = false;
    });
  }

  // ---- Kühlschrank ----
  // „Eintragen“ wird erst bedienbar, wenn etwas gewählt oder geschrieben ist.
  document.querySelectorAll('form[data-ks-frage]').forEach((f) => {
    const knopf = f.querySelector('.ks-ok');
    const fehlt = f.querySelector('[data-ks-fehlt]'), wer = f.querySelector('[data-ks-wer]');
    const pruefen = () => {
      const leer = !f.querySelector('input[name="wahl[]"]:checked') && !f.elements.text.value.trim();
      knopf.disabled = leer; fehlt.hidden = !leer; wer.hidden = leer;
    };
    f.addEventListener('input', pruefen);
    f.addEventListener('change', pruefen);
    pruefen();
    window.addEventListener('pageshow', pruefen);
  });
  // Am Handy steht der Tag unter dem Kalender (ohne offene Frage): nach dem Antippen dorthin springen.
  if (window.matchMedia('(max-width: 1100px)').matches) document.querySelectorAll('a[data-ks-tag]').forEach((a) => { a.href += '#tag'; });
  // Datei des Messgeräts hochladen (roh, nie als Formular); core.js legt hineingezogene Dateien ins Feld.
  document.querySelectorAll('[data-ks-hoch]').forEach((feld) => {
    const eingabe = feld.querySelector('input[type="file"]');
    const stand = feld.querySelector('[data-ks-stand]');
    const vorher = stand.textContent;
    eingabe.addEventListener('change', async () => {
      const dateien = [...eingabe.files];
      if (!dateien.length || feld.classList.contains('laeuft')) return;
      feld.classList.add('laeuft');
      let ziel = '', text = '', fehler = '';
      for (let i = 0; i < dateien.length; i++) {
        const d = dateien[i];
        stand.textContent = (dateien.length > 1 ? (i + 1) + ' von ' + dateien.length + ': ' : '') + d.name + ' wird eingelesen …';
        try {
          if (d.size > 7500000) throw new Error('Die Datei ist zu groß (höchstens 7 MB). Bitte einen kürzeren Zeitraum ausgeben lassen.');
          const r = await fetch(basis + '/kuehlschrank/hochladen', { method: 'POST', credentials: 'same-origin', body: d,
            headers: { 'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': csrf, 'X-Qm-Name': encodeURIComponent(d.name.slice(-150)), 'X-Qm-K': feld.dataset.k, 'X-Qm-Monat': feld.dataset.monat } });
          const a = await r.json().catch(() => ({ error: 'Antwort nicht lesbar (' + r.status + ').' }));
          if (!r.ok) throw new Error(a.error || 'Fehler');
          if (!/\/datei\?/.test(ziel)) ziel = a.ziel;   // muss jemand etwas bestätigen, geht das vor
          if (/\/datei\?/.test(a.ziel)) ziel = a.ziel; else text = a.text;
        } catch (e) { fehler = d.name + ': ' + e.message; }
      }
      feld.classList.remove('laeuft');
      eingabe.value = '';
      stand.textContent = vorher;
      if (ziel) { lager('sessionStorage', 'ks-meldung', JSON.stringify([fehler || (/\/datei\?/.test(ziel) ? '' : text), !fehler])); location.href = ziel; }
      else if (fehler) window.Praxisherz.meldung(fehler, false, feld);
    });
  });
  const ksMeldung = lager('sessionStorage', 'ks-meldung');
  if (ksMeldung) {
    lager('sessionStorage', 'ks-meldung', null);
    try { const [t, ok] = JSON.parse(ksMeldung); if (t && window.Praxisherz) window.Praxisherz.meldung(t, ok, document.querySelector('.ks-leiste') || undefined); } catch (_) { /* nichts zu zeigen */ }
  }

  // ---- Anhänge: roh in Teilen hochladen; core.js legt hineingezogene Dateien ins Feld ----
  document.querySelectorAll('[data-qm-hoch]').forEach((feld) => {
    const eingabe = feld.querySelector('input[type="file"]');
    const stand = feld.querySelector('[data-ks-stand]');
    const vorher = [...stand.childNodes];
    eingabe.addEventListener('change', async () => {
      const d = eingabe.files[0];
      if (!d || feld.classList.contains('laeuft')) return;
      feld.classList.add('laeuft');
      try {
        if (d.size > 200000000) throw new Error('Die Datei ist größer als 200 MB.');
        const upload = [...crypto.getRandomValues(new Uint8Array(16))].map((b) => b.toString(16).padStart(2, '0')).join('');
        for (let ab = 0; ab === 0 || ab < d.size; ab += 7000000) {
          stand.textContent = d.name + ' wird übertragen (' + Math.round(ab / Math.max(1, d.size) * 100) + ' %) …';
          const r = await fetch(basis + '/datei/hochladen', { method: 'POST', credentials: 'same-origin', body: d.slice(ab, ab + 7000000), headers: { 'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': csrf,
            'X-Qm-Art': feld.dataset.art, 'X-Qm-Bezug': feld.dataset.bezug, 'X-Qm-Upload': upload, 'X-Qm-Ab': String(ab), 'X-Qm-Groesse': String(d.size), 'X-Qm-Name': encodeURIComponent(d.name.slice(-150)) } });
          const a = await r.json().catch(() => ({ error: 'Antwort nicht lesbar (' + r.status + ').' }));
          if (!r.ok || a.error) throw new Error(a.error || 'Fehler');
          if (a.fertig) { location.reload(); return; }
        }
        throw new Error('Die Übertragung wurde nicht fertig. Bitte noch einmal versuchen.');
      } catch (e) {
        feld.classList.remove('laeuft');
        eingabe.value = '';
        stand.replaceChildren(...vorher);
        window.Praxisherz.meldung(e.message, false, feld);
      }
    });
  });

  // ---- T2med-Vorlagen: Datei oder Text prüfen lassen (roh, nichts wird gespeichert) ----
  document.querySelectorAll('[data-qm-pruefen]').forEach((karte) => {
    const eingabe = karte.querySelector('input[type="file"]');
    const text = karte.querySelector('textarea');
    const ergebnis = karte.querySelector('[data-qm-ergebnis]');
    const pruefen = async (koerper, feld) => {
      ergebnis.textContent = 'Wird geprüft …';
      try {
        if (koerper.size > 7000000) throw new Error('Die Datei ist größer als 7 MB.');
        const r = await fetch(basis + '/vorlagen/pruefen', { method: 'POST', credentials: 'same-origin', body: koerper, headers: { 'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': csrf } });
        const a = await r.json().catch(() => ({ error: 'Antwort nicht lesbar (' + r.status + ').' }));
        if (!r.ok || a.error) throw new Error(a.error || 'Fehler');
        ergebnis.innerHTML = a.html;
      } catch (e) {
        ergebnis.textContent = '';
        window.Praxisherz.meldung(e.message, false, feld);
      }
    };
    eingabe.addEventListener('change', async () => { if (eingabe.files[0]) await pruefen(eingabe.files[0], eingabe); eingabe.value = ''; });
    karte.querySelector('button').addEventListener('click', () => pruefen(new Blob([text.value]), text));
  });

  // ---- Wundbehandlung: Auswahl nur hier im Browser, nichts davon geht an den Server oder in die Adresse ----
  document.querySelectorAll('[data-qm-wunde]').forEach((w) => {
    const wahl = (name) => w.querySelector('input[name="' + name + '"]:checked');
    const tabelle = w.querySelector('table');
    const leer = w.querySelector('[data-qm-wunde-leer]');
    const zeigen = () => {
      const [warn, grund, exsudat] = ['warn', 'grund', 'exsudat'].map(wahl);
      const stopp = !!warn && warn.value === 'ja';
      let n = 0;
      tabelle.querySelectorAll('tbody tr').forEach((z) => {
        const passt = (feld, an) => !!an && (z.dataset[feld] === '' || z.dataset[feld].split(' ').includes(an.value));
        z.hidden = !passt('grund', grund) || !passt('exsudat', exsudat);
        if (z.hidden) return;
        n++;
        const knopf = z.querySelector('[data-vorlage]');
        if (knopf) knopf.dataset.copy = knopf.dataset.vorlage.replace(/\{(grund|exsudat|auflage|produkt)\}/g, (_, l) => ({ grund: grund.dataset.text, exsudat: exsudat.dataset.text, auflage: z.dataset.auflage, produkt: z.dataset.produkt })[l]);
      });
      const bereit = !!warn && !stopp && !!grund && !!exsudat;
      w.querySelector('.qm-wunde-warn').hidden = !stopp;
      tabelle.hidden = !bereit || n === 0;
      leer.hidden = bereit && n > 0;
      leer.textContent = stopp ? 'Bei Warnzeichen steht hier keine Auflage.' : (bereit ? 'Im Standard der Praxis passt keine Auflage. Bitte ärztlich klären.' : 'Bitte links Warnzeichen, Wundgrund und Exsudat wählen.');
    };
    w.addEventListener('change', zeigen);
    zeigen();
  });

  // ---- Teambesprechung ----
  // „Rückgängig“ nach Abschluss, Absage und Erledigen (BesprechungAnsicht::rueck): einmal zeigen, beim Neuladen nicht noch einmal.
  document.querySelectorAll('form[data-bs-rueck]').forEach((f) => {
    window.Praxisherz.rueckgaengig(f.dataset.bsRueck, () => f.requestSubmit(), +f.dataset.sekunden);
    const u = new URL(location.href);
    u.searchParams.delete('r');
    history.replaceState(null, '', u);
  });
  // „am letzten Mittwoch“: Der Wochentag folgt dem gewählten ersten Termin.
  document.querySelectorAll('select[data-bs-wochentag]').forEach((nr) => {
    const tag = nr.form.elements.tag;
    tag.addEventListener('change', () => {
      const d = tag.valueAsDate;
      if (!d || d.getUTCFullYear() < 2020) return;
      const name = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'][d.getUTCDay()], n = d.getUTCDate();
      [...nr.options].forEach((o) => { o.textContent = o.textContent.replace(/\S+$/, name); });
      nr.value = n > new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + 1, 0)).getUTCDate() - 7 ? 'L' : String(Math.ceil(n / 7));
    });
  });

  // Die offene Besprechung: Felder speichern sich beim Tippen, andere PCs sehen es wenige Sekunden später. Der Server führt gleichzeitige Eingaben zusammen
  // (Besprechung::mischen); dafür merkt sich jedes Feld seine Basis = was zuletzt vom Server kam bzw. dorthin ging.
  const live = document.getElementById('bs-live');
  if (live) (() => {
    const P = window.Praxisherz, b = +live.dataset.b, vor = live.dataset.vor;
    const stand = new WeakMap(), quelle = new WeakMap(), laeuft = new Map(), uhren = new WeakMap(), unklar = new WeakMap();   // unklar: geschickt, aber ohne Antwort – vielleicht trotzdem gespeichert
    let fehler = null, wartend = false, gespeichert = 0;   // gespeichert: zählt mit, damit ein vor dem Speichern gelesener Stand nichts zurückdreht
    const felder = (w) => [...w.querySelectorAll('[data-bs-feld]')];
    const offen = (f) => f.value !== stand.get(f);
    const offene = () => felder(live).filter((f) => offen(f) || laeuft.has(f));
    const ol = live.querySelector('.bs-themen');

    const senden = async (koerper, still) => {
      let r;
      try {
        r = await fetch(basis + '/besprechung/tun', { method: 'POST', credentials: 'same-origin', keepalive: !!still, headers: { 'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf }, body: JSON.stringify({ b, vor, ...koerper }) });
      } catch (_) { throw Object.assign(new Error('Keine Verbindung. Der Text wird gleich noch einmal gespeichert.'), { spaeter: true }); }
      const d = await r.json().catch(() => ({}));
      if (!r.ok) throw Object.assign(new Error(d.error || 'Das konnte nicht gespeichert werden (HTTP ' + r.status + ').'), { spaeter: r.status >= 500 });
      return d;
    };
    const melden = (e, bei) => { if (fehler && fehler.isConnected && fehler.textContent === e.message) return; fehler = P.meldung(e.message, false, bei); };

    const hoch = (f) => { if (f.tagName === 'TEXTAREA' && !(window.CSS && CSS.supports('field-sizing', 'content'))) { f.style.height = 'auto'; f.style.height = f.scrollHeight + 2 + 'px'; } };
    /** Neuen Wert einsetzen, ohne dass die Schreibmarke springt. */
    const setzen = (f, wert) => {
      if (f.value === wert) return;
      const an = document.activeElement === f && f.selectionStart != null ? [f.selectionStart, f.selectionEnd, f.value] : null;
      f.value = wert;
      if (an) {
        const platz = (n) => wert.startsWith(an[2].slice(0, n)) ? n : Math.max(0, wert.length - (an[2].length - n));
        f.setSelectionRange(platz(an[0]), platz(an[1]));
      }
      hoch(f);
    };

    const speichern = (f) => {
      clearTimeout(uhren.get(f));
      if (laeuft.has(f)) return laeuft.get(f).lauf.then(() => speichern(f));
      if (!offen(f)) return Promise.resolve(true);
      const wert = f.value;
      const lauf = senden({ art: f.dataset.bsFeld, id: +f.dataset.id, basis: stand.get(f), wert, unklar: unklar.get(f) }).then((d) => {
        unklar.delete(f);
        if (f.value === wert) { stand.set(f, d.wert); setzen(f, d.wert); } else stand.set(f, wert);   // inzwischen weitergetippt: beim nächsten Speichern zusammenführen
        if (d.anders) P.meldung('Das hat gerade jemand anders gewählt. Bitte noch einmal ansehen.', false, f);
        else if (fehler) { fehler.remove(); fehler = null; }
        return true;
      }, (e) => {
        melden(e, f);
        if (e.spaeter) { unklar.set(f, [...new Set([...(unklar.get(f) || []), wert])].slice(-5)); uhren.set(f, setTimeout(() => speichern(f), 5000)); }
        return false;
      }).finally(() => { laeuft.delete(f); gespeichert++; });
      laeuft.set(f, { lauf, wert });
      return lauf;
    };
    const alles = async () => (await Promise.all(offene().map(speichern))).every(Boolean);

    live.addEventListener('input', (e) => {
      const f = e.target;
      if (!f.dataset || !f.dataset.bsFeld) return;
      hoch(f);
      clearTimeout(uhren.get(f));
      if (f.dataset.bsFeld !== 'bis') uhren.set(f, setTimeout(() => speichern(f), f.tagName === 'SELECT' ? 0 : 800));
    });
    live.addEventListener('focusout', (e) => { if (e.target.dataset && e.target.dataset.bsFeld) speichern(e.target); });
    live.addEventListener('change', (e) => { if (e.target.dataset.bsFeld === 'bis' && (e.target.value === '' || e.target.value >= '2020')) speichern(e.target); });
    window.addEventListener('pagehide', () => offene().forEach((f) => {
      if (offen(f)) senden({ art: f.dataset.bsFeld, id: +f.dataset.id, basis: stand.get(f), wert: f.value, unklar: [...(unklar.get(f) || []), ...(laeuft.has(f) ? [laeuft.get(f).wert] : [])].slice(-5) }, true).catch(() => { /* Seite ist schon weg */ });
    }));
    window.addEventListener('beforeunload', (e) => { if (fehler && fehler.isConnected && offene().length) e.preventDefault(); });
    // Formulare der Seite (Abschließen, Thema vorschlagen): erst alles Getippte speichern
    document.addEventListener('submit', (e) => {
      if (!e.target.closest('.bs') || !offene().length || e.defaultPrevented) return;
      e.preventDefault();
      const f = e.target, k = e.submitter;
      alles().then((ok) => { if (ok) f.requestSubmit(k || undefined); });
    });

    // Frischen Stand einsetzen: je Teil (data-bs-k) nur bei Änderung; wo gerade jemand schreibt, bleibt der Teil stehen und nur andere Felder ziehen nach.
    const herrichten = (el) => {
      felder(el).forEach((f) => { stand.set(f, f.value); hoch(f); });
      (el.matches('.bs-thema') ? [el] : [...el.querySelectorAll('.bs-thema')]).forEach((z) => { if (!vor && z.querySelector('textarea[data-bs-feld]')) z.querySelector('.bs-nr').append(P.griff()); });
    };
    const belegt = (el) => (el.contains(document.activeElement) && !!document.activeElement.dataset.bsFeld) || felder(el).some((f) => offen(f) || laeuft.has(f)) || !!el.querySelector('.loeschen-frage');
    const angleichen = (alt, neu) => {
      let ganz = true;
      const schluessel = (el) => el.dataset.bsK || 'themen';
      const da = new Map([...alt.children].map((el) => [schluessel(el), el]));
      const folge = [];
      [...neu.children].forEach((n) => {
        const a = da.get(schluessel(n));
        da.delete(schluessel(n));
        if (!a) { const text = n.outerHTML; folge.push(n); quelle.set(n, text); n.dataset.frisch = '1'; return; }
        folge.push(a);
        if (a.matches('.bs-themen')) { ganz = angleichen(a, n) && ganz; return; }
        const text = n.outerHTML;
        if (quelle.get(a) === text) return;
        if (belegt(a)) {
          ganz = false;
          felder(n).forEach((x) => { const f = a.querySelector('[data-bs-feld="' + x.dataset.bsFeld + '"][data-id="' + x.dataset.id + '"]'); if (f && !offen(f) && !laeuft.has(f)) { stand.set(f, x.value); setzen(f, x.value); } });
          return;
        }
        quelle.set(n, text);
        a.replaceWith(n);
        folge[folge.length - 1] = n;
        n.dataset.frisch = '1';
      });
      da.forEach((el) => { if (belegt(el)) ganz = false; else el.remove(); });
      folge.forEach((el, i) => { if (alt.children[i] !== el) alt.insertBefore(el, alt.children[i] || null); });
      alt.querySelectorAll('[data-frisch]').forEach((el) => { delete el.dataset.frisch; herrichten(el); });
      return ganz;
    };
    /** Tastatur: Nach dem Austauschen steht der Fokus wieder auf demselben Knopf oder Feld. */
    const mitFokus = (tun) => {
      const a = document.activeElement, d = live.contains(a) ? a.dataset : null;
      const wahl = d && (d.bsTun ? '[data-bs-tun="' + d.bsTun + '"]' : d.bsFeld ? '[data-bs-feld="' + d.bsFeld + '"]' : '');
      const mehr = wahl ? (d.id ? '[data-id="' + d.id + '"]' : '') + (d.login ? '[data-login="' + d.login + '"]' : '') : '';
      const zeile = d && a.closest('.bs-thema') ? a.closest('.bs-thema').dataset.bsK : '';
      const marke = a.selectionStart != null ? [a.selectionStart, a.selectionEnd] : null;
      tun();
      if (!wahl || live.contains(document.activeElement)) return;
      const z = live.querySelector(wahl + mehr) || (zeile && live.querySelector('[data-bs-k="' + zeile + '"] :is(textarea, button)'));
      if (z) { z.focus({ preventScroll: true }); if (marke && z === a) z.setSelectionRange(marke[0], marke[1]); }
    };
    const einsetzen = (d) => {
      const t = document.createElement('template');
      t.innerHTML = d.html;
      mitFokus(() => { live.dataset.marke = angleichen(live, t.content) ? d.marke : ''; });
      if (vor) zeigen();
    };

    const tun = async (koerper, bei) => {
      if (!(await alles())) return null;
      const vorher = gespeichert;
      try { const d = await senden(koerper); if (vorher === gespeichert) einsetzen(d); else await holen(); return d; } catch (e) { P.meldung(e.message, false, bei && bei.isConnected ? bei : live); return null; }
    };
    const RUECK = { weg: ['wieder', 'Von der Liste genommen.'], vertagen: ['heute', 'Vertagt auf den nächsten Termin.'], erledigt: ['offen', 'Aufgabe erledigt.'] };
    const mitRueck = async (art, id, bei) => {
      const d = await tun({ art, id }, bei);
      if (d && RUECK[art]) P.rueckgaengig(RUECK[art][1], () => tun({ art: RUECK[art][0], id }));
      return d;
    };
    live.addEventListener('click', async (e) => {
      const k = e.target.closest('[data-bs-tun]');
      if (!k || k.disabled) return;
      const art = k.dataset.bsTun;
      if (art === 'da') { tun({ art, login: k.dataset.login, an: k.dataset.an }, k); return; }
      if (art === 'aufgabe') {
        k.blur();
        const d = await tun({ art, id: +k.dataset.id }, k);
        const f = d && live.querySelector('[data-aufgabe="' + d.neu + '"] input');
        if (f) f.focus();
        return;
      }
      mitRueck(art, +k.dataset.id, k);
    });

    live.querySelectorAll(':scope > *, .bs-themen > *').forEach((el) => quelle.set(el, el.outerHTML));
    herrichten(live);
    if (!vor && ol.querySelector('textarea[data-bs-feld]')) P.ziehen(ol, { zeile: '.bs-thema', griff: '.zieh-griff', nurGriff: true, name: (z) => z.querySelector('h3').textContent,
      fertig: (e) => { mitFokus(() => ol.insertBefore(e.zeile, e.vor)); tun({ art: 'ordnen', id: +e.zeile.dataset.id, vor: e.vor ? +e.vor.dataset.id : 0 }); } });

    async function holen() {
      if (document.hidden || wartend || laeuft.size) return;
      wartend = true;
      const vorher = gespeichert;
      try {
        const r = await fetch(basis + '/besprechung/stand?' + new URLSearchParams({ b, vor, marke: live.dataset.marke }), { credentials: 'same-origin', headers: { 'X-Praxisherz-Hintergrund': '1' } });
        if (r.status !== 200) return;
        const d = await r.json();
        if (d.html && !laeuft.size && vorher === gespeichert) einsetzen(d);
        if (d.fertig && !offene().length) location.href = d.fertig;
        else if (d.fertig) melden(new Error('Die Besprechung wurde gerade abgeschlossen. Ihr letzter Text steht noch nicht im Protokoll, bitte kopieren und als Nachtrag eintragen.'), live);
      } catch (_) { /* nächster Versuch gleich */ } finally { wartend = false; }
    }
    setInterval(holen, 4000);

    // Vorführen: ein Thema groß; Pfeiltasten und Bild auf/ab (Fernbedienung) blättern
    let an = +(location.hash.match(/^#t([0-9]+)$/) || [])[1] || 0;
    const themen = () => [...ol.children];
    function zeigen() {
      const alle = themen();
      let i = alle.findIndex((z) => +z.dataset.id === an);
      if (i < 0) i = 0;
      alle.forEach((z, n) => z.classList.toggle('an', n === i));
      if (!alle.length) return;
      an = +alle[i].dataset.id;
      const nr = live.querySelector('[data-bs-nr]'), uhr = live.querySelector('[data-bs-uhr]'), weiter = live.querySelector('[data-bs-weiter]'), spaeter = live.querySelector('[data-bs-vertagen]');
      if (nr) nr.textContent = i + 1;
      if (uhr) uhr.textContent = new Date().toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }) + ' Uhr';
      if (weiter) weiter.textContent = i < alle.length - 1 ? 'Nächstes Thema' : 'Zum Abschluss';
      if (spaeter) spaeter.textContent = alle[i].classList.contains('vertagt') ? 'Doch heute' : 'Vertagen';
      live.querySelectorAll('[data-bs-zu]').forEach((p) => { if (+p.dataset.bsZu === an) p.setAttribute('aria-current', 'true'); else p.removeAttribute('aria-current'); });
      history.replaceState(null, '', '#t' + an);
      felder(alle[i]).forEach(hoch);
    }
    const gehe = (n) => {
      const alle = themen(), i = alle.findIndex((z) => +z.dataset.id === an) + n;
      if (i < 0) return;
      if (i < alle.length) { an = +alle[i].dataset.id; zeigen(); } else alles().then((ok) => { const w = live.querySelector('[data-bs-weiter]'); if (ok && w) location.href = w.dataset.ende; });
    };
    if (vor) {
      live.classList.add('js');
      zeigen();
      setInterval(zeigen, 15000);
      live.addEventListener('click', async (e) => {
        if (e.target.closest('[data-bs-weiter]')) gehe(1);
        else if (e.target.closest('[data-bs-zu]')) { an = +e.target.closest('[data-bs-zu]').dataset.bsZu; zeigen(); }
        else if (e.target.closest('[data-bs-vertagen]')) {
          const z = ol.querySelector('.an');
          if (z.classList.contains('vertagt')) tun({ art: 'heute', id: +z.dataset.id });
          else if (await mitRueck('vertagen', +z.dataset.id) && z.dataset.id !== themen()[themen().length - 1].dataset.id) gehe(1);
        }
      });
      document.addEventListener('keydown', (e) => {
        if (e.ctrlKey || e.metaKey || e.altKey || e.defaultPrevented) return;
        const tippt = e.target.closest('input, textarea, select');
        const n = { PageDown: 1, PageUp: -1, ArrowRight: tippt ? 0 : 1, ArrowLeft: tippt ? 0 : -1 }[e.key];
        if (n) { e.preventDefault(); if (n > 0 && themen().findIndex((z) => +z.dataset.id === an) === ol.children.length - 1) return; if (tippt) tippt.blur(); gehe(n); }
        else if (e.key === 'Escape') { if (tippt) tippt.blur(); else live.querySelector('.bs-vkopf a').click(); }
      });
    }
  })();
})();
