'use strict';
// Auswertung: Ziffern filtern und sortieren, Dateien prüfen und übernehmen, Aufgabe anlegen. Gerechnet wird auf dem Server.
(() => {
  const eins = (s, in_ = document) => in_.querySelector(s);
  const norm = (t) => t.toLowerCase().replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss');
  const el = (art, klasse, text) => { const e = document.createElement(art); if (klasse) e.className = klasse; if (text !== undefined) e.textContent = text; return e; };

  // Am Handy stehen die Einzelheiten unter der Liste: nach der Wahl dorthin
  const einzel = eins('.aw-einzel');
  if (einzel && new URLSearchParams(location.search).has('h') && matchMedia('(max-width: 1000px)').matches) einzel.scrollIntoView();

  // „Bitte eintragen“: zum Feld springen (die Einstellungen öffnet core.js), Vorschläge aus dem Vorquartal nur auf Klick einsetzen
  const zumFeld = () => {
    const f = /^#f-[\w-]+$/.test(location.hash) && document.getElementById(location.hash.slice(1));
    if (!f) return;
    for (let d = f.closest('details'); d; d = d.parentElement.closest('details')) d.open = true;
    setTimeout(() => { f.scrollIntoView({ block: 'center' }); f.focus({ preventScroll: true }); (f.closest('.aw-feld, .aw-betrag') || f).classList.add('aw-ziel'); }, 50);
  };
  addEventListener('hashchange', zumFeld); zumFeld();
  document.querySelectorAll('[data-aw-einsetzen]').forEach((k) => {
    k.hidden = false;
    k.addEventListener('click', () => {
      (k.dataset.awEinsetzen === 'alle' ? [...document.querySelectorAll('[data-aw-einsetzen][data-wert]')] : [k]).forEach((x) => { const f = document.getElementById(x.dataset.awEinsetzen); if (f && (x === k || !f.value)) f.value = x.dataset.wert; });
    });
  });

  // ---- Übersicht: Wer auf ein Quartal zeigt, liest seine Werte rechts ab
  const werte = eins('[data-aw-werte]');
  if (werte) {
    const spalten = [...document.querySelectorAll('[data-aw-spalte]')], texte = [...werte.querySelectorAll('[data-aw-w]')].map((e) => [e, JSON.parse(e.dataset.awW)]);
    const lesen = (i, an) => { texte.forEach(([e, w]) => { e.textContent = w[i]; }); spalten.forEach((s, n) => s.classList.toggle('an', an && n === i)); };
    const zurueck = () => lesen(Number(werte.dataset.awWerte), false);
    spalten.forEach((s, i) => { s.addEventListener('pointerenter', () => lesen(i, true)); s.addEventListener('click', () => lesen(i, true)); });
    spalten[0].ownerSVGElement.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') zurueck(); });
  }

  // ---- Ziffern
  const filter = eins('[data-aw-filter]'), tab = eins('[data-aw-tab]');
  if (filter && tab) {
    filter.hidden = false;
    const zeilen = [...tab.tBodies[0].rows], suche = eins('[data-aw-suche]', filter), stark = eins('[data-aw-stark]', filter), ort = eins('[data-aw-ort]', filter), gruppe = eins('[data-aw-gruppe]', filter), zahl = eins('[data-aw-zahl]'), lagen = [...filter.querySelectorAll('[data-aw-lage]')];
    zeilen.forEach((z) => { z.awSuche = norm(z.dataset.suche); });
    let bereich = '', lage = '';
    const zeigen = () => {
      const worte = norm(suche.value).split(/\s+/).filter(Boolean);
      let da = 0;
      zeilen.forEach((z) => {
        const ja = (!lage || z.dataset.l === lage) && (!bereich || z.dataset.b === bereich) && (!ort || !ort.value || z.dataset.ort === ort.value) && (!gruppe || !gruppe.value || z.dataset.g === gruppe.value)
          && (!stark || stark.getAttribute('aria-pressed') !== 'true' || 'stark' in z.dataset) && worte.every((w) => z.awSuche.includes(w));
        z.hidden = !ja; z.classList.toggle('weg', !ja);
        if (ja) da++;
      });
      zahl.textContent = da === zeilen.length ? da + ' Ziffern' : (da ? da + ' von ' + zeilen.length + ' Ziffern' : 'Nichts gefunden.');
    };
    suche.addEventListener('input', zeigen);
    [ort, gruppe].forEach((f) => f && f.addEventListener('change', zeigen));
    if (stark) stark.addEventListener('click', () => { stark.setAttribute('aria-pressed', stark.getAttribute('aria-pressed') !== 'true'); zeigen(); });
    lagen.forEach((k) => k.addEventListener('click', () => { lage = lage === k.dataset.awLage ? '' : k.dataset.awLage; lagen.forEach((x) => x.setAttribute('aria-pressed', x.dataset.awLage === lage)); zeigen(); }));
    const knoepfe = [...filter.querySelectorAll('[data-aw-bereich]')];
    knoepfe.forEach((k) => k.addEventListener('click', () => {
      bereich = bereich === k.dataset.awBereich ? '' : k.dataset.awBereich;
      knoepfe.forEach((x) => x.setAttribute('aria-pressed', x.dataset.awBereich === bereich));
      zeigen();
    }));
    // Am Handy fehlt die Kopfzeile der Tabelle: dort eine Auswahl mit denselben Spalten
    const reihe = el('select', 'aw-reihenfolge'); reihe.setAttribute('aria-label', 'Sortieren'); reihe.append(new Option('Sortieren', ''));
    tab.querySelectorAll('[data-aw-sort]').forEach((th) => {
      reihe.append(new Option('nach ' + th.textContent, th.dataset.awSort));
      const k = el('button', '', th.textContent), nach = th.dataset.awSort, text = nach === 'z' || nach === 't';
      k.type = 'button'; th.textContent = ''; th.append(k);
      k.addEventListener('click', () => {
        const auf = th.getAttribute('aria-sort') ? th.getAttribute('aria-sort') === 'descending' : text;
        tab.querySelectorAll('[aria-sort]').forEach((x) => x.removeAttribute('aria-sort'));
        th.setAttribute('aria-sort', auf ? 'ascending' : 'descending');
        zeilen.sort((a, b) => {
          const x = a.dataset[nach], y = b.dataset[nach];
          if (!text && (x === '' || y === '')) return x === y ? 0 : (x === '' ? 1 : -1);      // ohne Vergleich immer ans Ende
          return (text ? x.localeCompare(y, 'de', { numeric: true }) : x - y) * (auf ? 1 : -1);
        });
        tab.tBodies[0].append(...zeilen);
      });
    });
    reihe.addEventListener('change', () => {
      const th = reihe.value && eins('[data-aw-sort=' + reihe.value + ']', tab);
      if (th) { th.removeAttribute('aria-sort'); eins('button', th).click(); }
    });
    filter.append(reihe);
    zeigen();
  }

  // ---- Einlesen
  const ein = eins('[data-aw-einlesen]');
  if (ein) {
    const basis = ein.dataset.basis, csrf = ein.dataset.csrf, quartal = eins('[data-aw-quartal]', ein), flaeche = eins('.aw-hinein', ein), feld = eins('input[type=file]', flaeche), liste = eins('[data-aw-vorschau]', ein);
    const fertig = eins('[data-aw-fertig]', ein), los = eins('[data-aw-uebernehmen]', ein), fehlerFeld = eins('[data-aw-fehler]', ein), frage = eins('[data-aw-frage]', ein);
    let dateien = [];
    const fehler = (t) => { fehlerFeld.textContent = t; fehlerFeld.hidden = !t; };
    const zeichnen = () => {
      liste.textContent = '';
      let ersetzt = 0, sperre = false; const schon = {}, gleich = {};
      dateien.forEach((d) => {
        const li = el('li'), lage = d.lagen[d.quartal], weg = el('button', 'ib'), wahl = quartal.cloneNode(true), text = el('div');
        text.append(el('strong', '', d.art), el('span', '', ' · ' + d.zeilen + ' Zeilen · ' + d.summe + ' laut Statistik'), el('small', '', d.name));
        wahl.removeAttribute('data-aw-quartal'); wahl.setAttribute('aria-label', 'Quartal für ' + d.name); wahl.value = d.quartal;
        wahl.addEventListener('change', () => { d.quartal = wahl.value; d.selbst = true; zeichnen(); });
        text.append(wahl);
        const doppelt = schon[d.quartal + d.bereich];
        schon[d.quartal + d.bereich] = true;
        const zu = lage.sperre || (doppelt ? 'Für dieses Quartal ist ' + d.art + ' schon in der Liste. Bitte das Quartal ändern oder eine Datei entfernen.' : '');
        if (zu) { text.append(el('p', 'err', zu)); li.className = 'sperre'; sperre = true; }
        lage.texte.forEach((t) => text.append(el('p', 'warn', t)));
        if (!zu && gleich[d.gleich]) text.append(el('p', 'warn', 'Dieselben Zahlen wie in „' + gleich[d.gleich] + '“, aber ein anderes Quartal. War in T2med der richtige Zeitraum gewählt?'));
        gleich[d.gleich] = gleich[d.gleich] || d.name;
        if (d.uebergangen.length) text.append(el('p', 'muted', 'Nicht gelesene Spalten: ' + d.uebergangen.join(', ')));
        if (lage.ersetzt) ersetzt++;
        weg.type = 'button'; weg.title = 'Aus der Liste nehmen'; weg.setAttribute('aria-label', d.name + ' aus der Liste nehmen'); weg.append(window.Praxisherz.symbol('schliessen'));
        weg.addEventListener('click', () => { dateien = dateien.filter((x) => x !== d); zeichnen(); });
        li.append(text, weg); liste.append(li);
      });
      fertig.hidden = !dateien.length;
      if (frage) frage.hidden = !dateien.length;
      los.disabled = sperre;
      eins('span', los).textContent = ersetzt ? (dateien.length === 1 ? 'Ersetzen' : 'Übernehmen, ' + ersetzt + ' ersetzen') : (dateien.length > 1 ? 'Alle ' + dateien.length + ' übernehmen' : 'Übernehmen');
    };
    quartal.addEventListener('change', () => { dateien.forEach((d) => { if (!d.selbst) d.quartal = quartal.value; }); zeichnen(); });
    feld.addEventListener('change', async () => {
      const neu = [...feld.files]; feld.value = '';
      if (!neu.length || flaeche.classList.contains('laeuft')) return;
      flaeche.classList.add('laeuft'); fehler('');
      const schlecht = [];
      let ziel = '', pdf = 0;
      for (const d of neu) {
        try {
          if (/\.json$/i.test(d.name)) {      // Summen-Datei vom T2med-Server
            if (d.size > 8000000) throw new Error('zu groß für eine Summen-Datei.');
            const r = await fetch(basis + '/einlesen/summen', { method: 'POST', credentials: 'same-origin', body: d, headers: { 'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': csrf } });
            const a = await r.json().catch(() => ({ error: 'Antwort nicht lesbar (' + r.status + ').' }));
            if (!r.ok) throw new Error(a.error || 'Fehler');
            ziel = a.ziel; continue;
          }
          if (/\.pdf$/i.test(d.name)) {      // Statistik der Prüfungsstelle
            if (d.size > 5000000) throw new Error('zu groß (höchstens 5 MB).');
            const r = await fetch(basis + '/einlesen/pruefstelle', { method: 'POST', credentials: 'same-origin', body: d, headers: { 'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': csrf } });
            const a = await r.json().catch(() => ({ error: 'Antwort nicht lesbar (' + r.status + ').' }));
            if (!r.ok) throw new Error(a.error || 'Fehler');
            ziel = a.ziel; pdf++; continue;
          }
          if (d.size > 2000000) throw new Error('zu groß für eine Statistik (höchstens 2 MB).');
          const r = await fetch(basis + '/einlesen/pruefen', { method: 'POST', credentials: 'same-origin', body: d, headers: { 'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': csrf, 'X-Auswertung-Zeit': String(Math.floor(d.lastModified / 1000)) } });
          const a = await r.json().catch(() => ({ error: 'Antwort nicht lesbar (' + r.status + ').' }));
          if (!r.ok) throw new Error(a.error || 'Fehler');
          dateien.push({ ...a, name: d.name, quartal: quartal.value, selbst: false });
        } catch (e) { schlecht.push('„' + d.name + '“: ' + (e instanceof TypeError ? 'Der Server ist nicht erreichbar.' : e.message)); }
      }
      flaeche.classList.remove('laeuft');
      fehler(schlecht.join(' '));
      if (ziel && !dateien.length && !schlecht.length) { location.href = ziel; return; }
      if (pdf) { const p = el('p', 'notice', pdf === 1 ? 'Eine Statistik der Prüfungsstelle ist übernommen.' : pdf + ' Statistiken der Prüfungsstelle sind übernommen.'); p.setAttribute('role', 'status'); liste.before(p); }
      zeichnen();
    });
    eins('[data-aw-verwerfen]', ein).addEventListener('click', () => { dateien = []; fehler(''); zeichnen(); });
    los.addEventListener('click', async () => {
      const in_ = { dateien: dateien.map((d) => ({ id: d.id, quartal: d.quartal, ersetzen: d.lagen[d.quartal].ersetzt })) };
      if (frage) { in_.fach = eins('[name=fach]', frage).value; }
      los.disabled = true; fehler('');
      try {
        const r = await fetch(basis + '/einlesen/uebernehmen', { method: 'POST', credentials: 'same-origin', body: JSON.stringify(in_), headers: { 'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf } });
        const a = await r.json().catch(() => ({ error: 'Antwort nicht lesbar (' + r.status + ').' }));
        if (!r.ok) throw new Error(a.error || 'Fehler');
        location.href = a.ziel;
      } catch (e) { fehler(e instanceof TypeError ? 'Der Server ist nicht erreichbar.' : e.message); los.disabled = false; }
    });
  }

  // ---- Bescheide: viele PDFs nacheinander, je Datei eine Ergebniszeile. Der Dateiname bleibt im Browser.
  const besch = eins('[data-aw-bescheide]');
  if (besch) {
    const flaeche = eins('.aw-hinein', besch), feld = eins('input[type=file]', flaeche), liste = eins('[data-aw-ergebnisse]', besch), stand = eins('[data-aw-fortschritt]', besch), weiter = eins('[data-aw-weiter]', besch);
    let gut = 0;
    const zeile = (name, titel, text, stufe) => {
      const li = el('li', stufe);
      li.append(el('strong', '', titel), el('span', '', text), el('small', '', name)); liste.append(li);
    };
    feld.addEventListener('change', async () => {
      const neu = [...feld.files]; feld.value = '';
      if (!neu.length || flaeche.classList.contains('laeuft')) return;
      flaeche.classList.add('laeuft'); eins('[data-aw-lauf]', besch).hidden = false; weiter.hidden = true;
      let schlecht = 0, nicht = 0;
      for (const [i, d] of neu.entries()) {
        stand.textContent = 'Lese ' + (i + 1) + ' von ' + neu.length + ' …';
        try {
          if (!/\.pdf$/i.test(d.name)) throw new Error('Das ist keine PDF-Datei.');
          if (d.size > 8000000) throw new Error('Die Datei ist zu groß (höchstens 8 MB).');
          const r = await fetch(besch.dataset.basis + '/bescheide/lesen', { method: 'POST', credentials: 'same-origin', body: d, headers: { 'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': besch.dataset.csrf } });
          const a = await r.json().catch(() => ({ error: 'Antwort nicht lesbar (' + r.status + ').' }));
          if (!r.ok) throw new Error(a.error || 'Fehler');
          a.ergebnisse.forEach((x) => zeile(d.name, x.titel + ', ' + x.quartal, x.text, x.stufe)); if (a.ergebnisse.some((x) => x.nicht)) nicht++; gut++;
        } catch (e) { schlecht++; zeile(d.name, 'Nicht gelesen', e instanceof TypeError ? 'Der Server ist nicht erreichbar.' : e.message, 'err'); }
      }
      flaeche.classList.remove('laeuft');
      stand.textContent = neu.length === 1 ? (schlecht ? 'Die Datei wurde nicht gelesen.' : nicht ? 'Die Datei wurde nicht übernommen.' : 'Fertig.')
        : 'Fertig: ' + (neu.length - schlecht - nicht) + ' von ' + neu.length + ' gelesen' + (nicht ? ', ' + nicht + ' nicht übernommen' : '') + '.';
      weiter.hidden = !gut;
    });
  }

  // ---- Zahlen aus T2med: offene Seite neu laden, sobald der Agent geantwortet hat
  const wartet = eins('[data-aw-wartet]');
  if (wartet) setInterval(async () => {
    if (document.hidden) return;
    try {
      const r = await fetch(wartet.dataset.basis + (wartet.dataset.abfrage || '/sicherung/stand'), { credentials: 'same-origin', headers: { 'X-Praxisherz-Hintergrund': '1' } });
      if (r.ok && (await r.json()).stand !== wartet.dataset.awWartet) location.replace(wartet.dataset.basis + (wartet.dataset.weiter || '/sicherung'));
    } catch (e) { /* nächster Versuch */ }
  }, 10000);

  // ---- „Je Regel“: sortieren per Klick auf die Spalte
  const jeRegel = eins('[data-aw-sortiert]');
  if (jeRegel) {
    const koepfe = [...jeRegel.querySelectorAll('[data-aw-nach]')], koerper = jeRegel.tBodies[0];
    koepfe.forEach((th) => {
      const nach = th.dataset.awNach, zahl = ['n', 'eu', 'art'].includes(nach), k = el('button', '', th.textContent); k.type = 'button';
      th.replaceChildren(k);
      k.addEventListener('click', () => {
        const auf = th.getAttribute('aria-sort') ? th.getAttribute('aria-sort') !== 'ascending' : !['n', 'eu'].includes(nach);
        koepfe.forEach((x) => x.removeAttribute('aria-sort')); th.setAttribute('aria-sort', auf ? 'ascending' : 'descending');
        koerper.append(...[...koerper.rows].sort((a, b) => (auf ? 1 : -1) * (zahl ? a.dataset[nach] - b.dataset[nach] : a.dataset[nach].localeCompare(b.dataset[nach], 'de'))));
      });
    });
  }

  // ---- Patienten: über alle suchen, auch die nicht gezeigten. Der Suchtext geht im Körper mit, nie in der Adresse.
  const liste = eins('[data-aw-patliste]');
  if (liste) {
    const feld = eins('input[type=search]', liste), zeilen = eins('.vg-liste', liste), vorher = zeilen.innerHTML, wahl = JSON.parse(liste.dataset.wahl);
    let warte = 0, nr = 0;
    feld.hidden = false;
    feld.addEventListener('input', () => {
      clearTimeout(warte);
      const text = feld.value.trim(), n = ++nr;
      if (!text) { zeilen.innerHTML = vorher; return; }
      warte = setTimeout(async () => {
        try {
          const r = await fetch(liste.dataset.suche, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Praxisherz-Csrf': liste.dataset.csrf }, body: JSON.stringify({ ...wahl, text }) });
          const a = await r.json();
          if (n !== nr) return;
          if (!r.ok) throw new Error(a.error);
          zeilen.innerHTML = a.html;      // vom Server fertig und geprüft, wie die Liste selbst
        } catch (f) { if (n === nr) { zeilen.textContent = ''; zeilen.append(el('p', 'vg-leer', f instanceof TypeError ? 'Der Server ist nicht erreichbar.' : f.message)); } }
      }, 250);
    });
    const aktiv = eins('.vg-zeile.aktiv', zeilen);
    if (aktiv) zeilen.scrollTop = Math.max(0, aktiv.offsetTop - zeilen.offsetTop - 80);
  }

  // ---- Aufgabe daraus machen: legt sie im Modul Aufgaben an (Feld „auftraege“ seiner Hinweise)
  document.querySelectorAll('[data-aw-alle]').forEach((alle) => {      // Listen: alle anhaken
    const l = () => Array.from(alle.closest('table').querySelectorAll('input[name="p[]"]'));
    alle.addEventListener('change', () => l().forEach((x) => { x.checked = alle.checked; }));
    alle.closest('table').addEventListener('change', (e) => { if (e.target !== alle) alle.checked = l().every((x) => x.checked); });
    const zahl = eins('[data-aw-angehakt]');      // „DMP ohne Termin“: Zahl an den Knöpfen; ein Klick in einer Zeile lädt neu, die Haken bleiben
    if (!zahl) return;
    const KEY = 'aw-haken', zeigen = () => { const n = l().filter((x) => x.checked).length; zahl.textContent = n ? n + ' angehakt' : ''; alle.closest('.aw-chron').classList.toggle('aw-angehakt', n > 0); };
    try {
      const m = JSON.parse(sessionStorage.getItem(KEY) || 'null'); sessionStorage.removeItem(KEY);
      if (m && Date.now() - m.zeit < 60000) { l().forEach((x) => { x.checked = m.p.includes(x.value); }); alle.checked = l().length > 0 && l().every((x) => x.checked); }
    } catch { /* ohne sessionStorage wie früher */ }
    document.addEventListener('submit', () => { try { sessionStorage.setItem(KEY, JSON.stringify({ zeit: Date.now(), p: l().filter((x) => x.checked).map((x) => x.value) })); } catch { /* nichts zu tun */ } });
    alle.closest('table').addEventListener('change', zeigen); zeigen();
  });
  document.querySelectorAll('[data-aw-aufgabe]').forEach((knopf) => {
    const form = document.getElementById(knopf.dataset.awAufgabe || 'aw-aufgabe');
    if (!form) return;
    const stand = eins('.aw-stand-aufgabe', form), wahl = (f, l) => l.forEach((x) => f.append(new Option(x.name, x.wert)));
    let ziel = null;
    knopf.addEventListener('click', async () => {
      const auf = form.hidden;
      form.hidden = !auf; knopf.setAttribute('aria-expanded', auf);
      if (!auf || ziel) return;
      try {
        const r = await fetch(form.dataset.tasks + 'hinweise', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        const a = (await r.json()).auftraege;
        if (!r.ok || !a || !/^\/[a-z0-9/-]+$/.test(a.ziel || '')) throw new Error();
        wahl(form.an, a.personen); wahl(form.bis, a.fristen); ziel = a;
      } catch (e) { stand.textContent = 'Aufgaben ist gerade nicht erreichbar oder Ihnen fehlt dort das Recht.'; eins('button.primary', form).disabled = true; }
    });
    eins('[data-aw-zu]', form).addEventListener('click', () => { form.hidden = true; knopf.setAttribute('aria-expanded', false); knopf.focus(); });
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!ziel) return;
      const k = eins('button.primary', form); k.disabled = true;
      try {
        const r = await fetch(ziel.ziel, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Praxisherz-Auftrag': ziel.marke }, body: JSON.stringify({ art: 'neu', text: form.text.value, an: form.an.value, bis: form.bis.value }) });
        const a = await r.json();
        if (!r.ok || a.error) throw new Error(a.error || 'Das hat nicht geklappt.');
        knopf.disabled = true;
        if (knopf.classList.contains('ib')) form.replaceChildren(el('p', 'aw-stand-aufgabe', 'Aufgabe angelegt.'));
        else { form.hidden = true; knopf.lastChild.textContent = 'Aufgabe angelegt'; }
      } catch (f) { stand.textContent = f instanceof TypeError ? 'Der Server ist nicht erreichbar.' : f.message; k.disabled = false; }
    });
  });
  // Vom Fenster „Offene Ziffern“, Knopf „Aufgabe für MFA“: gleich die erste Aufgabe aufklappen; beim Neuladen nicht noch einmal
  if (location.pathname.endsWith('/patienten') && new URLSearchParams(location.search).get('aufgabe') === '1') {
    const knopf = eins('[data-aw-aufgabe]', document), u = new URL(location.href);
    u.searchParams.delete('aufgabe'); history.replaceState(history.state, '', u);
    if (knopf) { knopf.click(); document.getElementById(knopf.dataset.awAufgabe).scrollIntoView({ block: 'center' }); }
  }
})();
