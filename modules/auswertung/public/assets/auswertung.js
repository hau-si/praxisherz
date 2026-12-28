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

  // ---- Übersicht: „Noch nicht drin“ aufklappen, wenn ein Link dorthin führt
  const offen = eins('.aw-offen[id]');
  if (offen) {
    const auf = () => { if (location.hash.slice(1) === offen.id) { offen.open = true; offen.scrollIntoView({ block: 'start' }); } };
    addEventListener('hashchange', auf); auf();
  }

  // ---- Übersicht: Alte Sprungziele (Lesezeichen) öffnen den Reiter, auf dem der Abschnitt jetzt steht
  const anker = eins('[data-aw-anker]'), stelle = location.hash.slice(1);
  if (anker && stelle && !document.getElementById(stelle)) {
    const wo = JSON.parse(anker.dataset.awAnker), ziel = new URL(location.href);
    if (Object.hasOwn(wo, stelle) && ziel.searchParams.get('ansicht') !== wo[stelle]) { ziel.searchParams.set('ansicht', wo[stelle]); location.replace(ziel); }
  }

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

  // ---- Eine PDF roh hinschicken. Gehört die Liste der Datenstelle zu einer anderen Betriebsstätte, wird in der Ergebnisliste nachgefragt
  const fragen = (liste, text) => new Promise((ja) => {
    const li = el('li', 'warn aw-frage'), k = el('span', 'aw-fknoepfe'), nein = el('button', 'secondary', 'Nein'), gut = el('button', 'primary', 'Ja, übernehmen');
    gut.type = nein.type = 'button'; li.setAttribute('role', 'alert'); k.append(gut, nein); li.append(el('span', '', text), k); liste.append(li); nein.focus();
    gut.addEventListener('click', () => { li.remove(); ja(true); }); nein.addEventListener('click', () => { li.remove(); ja(false); });
  });
  const pdfLesen = async (kasten, wo, d, liste) => {
    if (!/\.pdf$/i.test(d.name)) throw new Error('Das ist keine PDF-Datei.');
    if (d.size > 8000000) throw new Error('Die Datei ist zu groß (höchstens 8 MB).');
    const holen = async (dazu) => {
      const r = await fetch(kasten.dataset.basis + wo, { method: 'POST', credentials: 'same-origin', body: d, headers: { 'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': kasten.dataset.csrf, ...dazu } });
      const a = await r.json().catch(() => ({ error: 'Antwort nicht lesbar (' + r.status + ').' }));
      if (!r.ok) throw new Error(a.error || 'Fehler');
      return a.ergebnisse;
    };
    const l = await holen({}), f = l.filter((x) => x.frage);
    if (!f.length) return l;
    return await fragen(liste, f.map((x) => x.text).join(' ')) ? holen({ 'X-Auswertung-Fremd': '1' }) : f.map((x) => ({ ...x, text: 'Nicht übernommen.' }));
  };

  // ---- Bescheide: viele PDFs nacheinander, je Datei eine Ergebniszeile. Der Dateiname bleibt im Browser.
  const besch = eins('[data-aw-bescheide]');
  if (besch) {
    const flaeche = eins('.aw-hinein', besch), feld = eins('input[type=file]', flaeche), liste = eins('[data-aw-ergebnisse]', besch), stand = eins('[data-aw-fortschritt]', besch), weiter = eins('[data-aw-weiter]', besch);
    let gut = 0;
    const zeile = (name, titel, text, stufe) => {
      const li = el('li', stufe);
      li.append(el('strong', '', titel), el('span', '', text), el('small', '', name)); liste.append(li); return li;
    };
    feld.addEventListener('change', async () => {
      const neu = [...feld.files]; feld.value = '';
      if (!neu.length || flaeche.classList.contains('laeuft')) return;
      flaeche.classList.add('laeuft'); eins('[data-aw-lauf]', besch).hidden = false; weiter.hidden = true;
      let schlecht = 0, nicht = 0;
      for (const [i, d] of neu.entries()) {
        stand.textContent = 'Lese ' + (i + 1) + ' von ' + neu.length + ' …';
        try {
          const a = await pdfLesen(besch, '/bescheide/lesen', d, liste);
          a.forEach((x) => { const li = zeile(d.name, x.titel + ', ' + x.quartal, x.text, x.stufe); if (x.link) { const w = el('a', '', 'Zur Seite „DMP“'); w.href = besch.dataset.basis + x.link; eins('span', li).append(' ', w); } });
          if (a.some((x) => x.nicht)) nicht++; if (a.some((x) => !('link' in x))) gut++;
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

  // ---- „In unserer Praxis nicht benutzt“: Suche in der Liste, alle Wörter müssen vorkommen
  document.querySelectorAll('[data-aw-aussuche]').forEach((feld) => {
    const ganz = feld.closest('.fold-body, details'), keine = eins('[data-aw-auskeine]', ganz);
    feld.hidden = false;
    feld.addEventListener('input', () => {
      const w = feld.value.toLowerCase().split(/\s+/).filter(Boolean); let n = 0;
      ganz.querySelectorAll('.aw-zliste > li').forEach((z) => { const da = w.every((x) => z.dataset.suche.includes(x)); z.hidden = !da; if (da) n++; });
      keine.hidden = n > 0;
    });
  });

  // ---- Aufgabe daraus machen: legt sie im Modul Aufgaben an (Feld „auftraege“ seiner Hinweise)
  document.querySelectorAll('[data-aw-alle]').forEach((alle) => {      // Listen: alle anhaken
    const l = () => Array.from(alle.closest('table').querySelectorAll('input[name="p[]"]'));
    alle.addEventListener('change', () => l().forEach((x) => { x.checked = alle.checked; }));
    alle.closest('table').addEventListener('change', (e) => { if (e.target !== alle) alle.checked = l().every((x) => x.checked); });
  });
  const aufgaben = (wo) => wo.querySelectorAll('[data-aw-aufgabe]').forEach((knopf) => {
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
  aufgaben(document);
  // ---- Liste der Datenstelle: PDFs nacheinander, danach die Seite neu; was herauskam, steht dann wieder im Kasten (nur Zahlen)
  const ds = eins('[data-dm-ds]');
  if (ds) {
    const DS = 'dm-ds', flaeche = eins('.dm-dh', ds), feld = eins('input[type=file]', flaeche), lauf = eins('[data-dm-lauf]', ds), stand = eins('[data-dm-fortschritt]', ds), liste = eins('[data-dm-ergebnisse]', ds);
    const zeile = ([text, stufe]) => { const li = el('li', stufe); li.append(el('span', '', text)); liste.append(li); };
    try { const m = JSON.parse(sessionStorage.getItem(DS) || 'null'); sessionStorage.removeItem(DS); if (m && Date.now() - m.zeit < 60000) { lauf.hidden = false; stand.textContent = 'Fertig eingelesen.'; m.l.forEach(zeile); const z = eins('#zuordnen', ds); (z || ds).scrollIntoView({ block: 'nearest' }); } } catch { /* dann eben ohne */ }
    feld.addEventListener('change', async () => {
      const neu = [...feld.files]; feld.value = '';
      if (!neu.length || flaeche.classList.contains('laeuft')) return;
      flaeche.classList.add('laeuft'); lauf.hidden = false; liste.replaceChildren(); const l = []; let gut = 0;
      for (const [i, d] of neu.entries()) {
        stand.textContent = neu.length === 1 ? 'Liest die Liste …' : 'Lese ' + (i + 1) + ' von ' + neu.length + ' …'; const vor = neu.length > 1 ? 'Datei ' + (i + 1) + ': ' : '';
        try { (await pdfLesen(ds, '/dmp/liste', d, liste)).forEach((x) => { l.push([vor + x.text, x.stufe]); zeile(l[l.length - 1]); if (!x.nicht) gut++; }); }
        catch (e) { l.push([vor + (e instanceof TypeError ? 'Der Server ist nicht erreichbar.' : e.message), 'err']); zeile(l[l.length - 1]); }
      }
      flaeche.classList.remove('laeuft'); stand.textContent = gut ? 'Fertig.' : 'Nichts eingelesen.';
      if (!gut) return;
      try { sessionStorage.setItem(DS, JSON.stringify({ zeit: Date.now(), l })); } catch { /* dann ohne das Ergebnis */ }
      const u = new URL(location.href); ['ok', 'fehler', 's', 'zr'].forEach((n) => u.searchParams.delete(n)); u.hash = ''; location.replace(u);
    });
    ds.querySelectorAll('[data-dm-zsuche]').forEach((f) => {
      if (window.Praxisherz && window.Praxisherz.telefonbuchSuche) window.Praxisherz.telefonbuchSuche(f, { nichts: 'Nicht gefunden. Bitte anders suchen.', waehlen: (t) => { if (!t.nummer) return; f.form.elements.nr.value = t.nummer; f.form.requestSubmit(); } });
    });
  }

  // ---- DMP: Filter gelten sofort, Suche über den Server (der Name steht nie in der Adresse), Kasten unter einer Zeile, Angehakte
  document.querySelectorAll('[data-dm]').forEach((dm) => {
    const holen = async (wo, was) => {
      const r = await fetch(dm.dataset.dmBasis + wo, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Praxisherz-Csrf': dm.dataset.dmCsrf }, body: JSON.stringify({ w: dm.dataset.dmW, ...was }) });
      const a = await r.json().catch(() => ({}));
      if (!r.ok) throw new Error(a.error || 'Das hat nicht geklappt. Bitte noch einmal versuchen.');
      return a;
    };
    const satz = (f) => (f instanceof TypeError ? 'Der Server ist nicht erreichbar.' : f.message);
    const zu = (z) => { z.querySelectorAll('[data-dm-kasten]').forEach((k) => k.remove()); z.querySelectorAll('[data-dm-auf]').forEach((k) => k.setAttribute('aria-expanded', false)); };
    dm.addEventListener('click', async (e) => {
      const weg = e.target.closest('[data-dm-zu]'), knopf = e.target.closest('[data-dm-auf]'), z = e.target.closest('[data-dm-p]');
      if (weg && z) { const k = eins('[data-dm-auf][aria-expanded=true]', z); zu(z); if (k) k.focus(); return; }
      if (!knopf || !z) return;
      const auf = knopf.getAttribute('aria-expanded') !== 'true';
      dm.querySelectorAll('[data-dm-p]').forEach(zu);
      if (!auf) return;
      const am = knopf.isConnected ? knopf : eins('[data-dm-auf=mehr]', z) || knopf;      // ein Knopf im Kasten „Mehr“: Der ist jetzt zu
      am.setAttribute('aria-expanded', true);
      try {
        const a = await holen('/dmp/zeile', { p: z.dataset.dmP, art: knopf.dataset.dmAuf, ...(dm.dataset.dmVon ? { von: dm.dataset.dmVon } : {}), ...('dmDann' in z.dataset ? { dann: '1' } : {}) });
        if (am.getAttribute('aria-expanded') !== 'true') return;
        z.insertAdjacentHTML('beforeend', a.html);      // vom Server fertig und geprüft, wie die Liste selbst
        const k = eins('[data-dm-kasten]', z); aufgaben(k);
        k.scrollIntoView({ block: 'nearest' }); (eins('input:not([type=hidden]), button', k) || k).focus({ preventScroll: true });
      } catch (f) { zu(z); const p = el('p', 'error', satz(f)); p.dataset.dmKasten = ''; p.setAttribute('role', 'alert'); z.append(p); }
    });
    // „i“ je Programm: zeigt sich bei Maus, Tastaturfokus und Antippen (CSS); Esc schließt es
    dm.addEventListener('keydown', (e) => { const i = e.target.closest('.dm-i'); if (e.key === 'Escape' && i) { e.preventDefault(); i.classList.add('zu'); } });
    ['mouseover', 'focusin'].forEach((n) => dm.addEventListener(n, (e) => { const i = e.target.closest('.dm-i.zu'); if (i && !i.contains(e.relatedTarget)) i.classList.remove('zu'); }));
    // Ist darunter kein Platz mehr (Bildrand, Leiste für die Angehakten), öffnet es nach oben
    ['mouseover', 'focusin'].forEach((n) => dm.addEventListener(n, (e) => { const i = e.target.closest('.dm-i'); if (!i || i.contains(e.relatedTarget)) return; const t = eins('.dm-it', i), v = eins('[data-dm-viele]', dm), r = v && !v.hidden ? v.getBoundingClientRect() : null; i.classList.remove('hoch'); i.classList.toggle('hoch', t.getBoundingClientRect().bottom > Math.min(innerHeight, r && r.top > 0 ? r.top : innerHeight) - 4 && i.getBoundingClientRect().top > t.offsetHeight + 8); }));
    dm.addEventListener('keydown', (e) => { const z = e.target.closest('[data-dm-p]'); if (e.key === 'Escape' && z && eins('[data-dm-kasten]', z)) { const k = eins('[data-dm-auf][aria-expanded=true]', z); zu(z); if (k) k.focus(); } });
    const form = eins('[data-dm-filter]', dm), viele = eins('[data-dm-viele]', dm), zeilen = eins('[data-dm-zeilen]', dm);
    if (!form) return;
    // Mit der Tastatur blättert ein Auswahlfeld erst: abgeschickt wird mit Enter oder beim Verlassen, sonst lädt die Seite bei jedem Pfeil neu
    let taste = false; const geaendert = new Set();
    form.addEventListener('keydown', (e) => { if (e.target.tagName !== 'SELECT') return; if (e.key === 'Enter' && geaendert.size) { e.preventDefault(); form.requestSubmit(); } else taste = !['Tab', 'Shift'].includes(e.key); });
    form.addEventListener('pointerdown', () => { taste = false; });
    form.addEventListener('change', (e) => { if (!e.target.name) return; if (e.target.tagName === 'SELECT' && taste) geaendert.add(e.target); else form.requestSubmit(); });
    form.addEventListener('focusout', (e) => { if (geaendert.has(e.target)) form.requestSubmit(); });
    // Nach dem Neuladen steht der Fokus wieder dort, wo er war, wenn jemand mit der Tastatur arbeitet: im Filter oder an der Zeile
    let tasten = false; addEventListener('keydown', () => { tasten = true; }, true); addEventListener('pointerdown', () => { tasten = false; }, true);
    const ORT = 'dm-ort', ort = () => { const f = document.activeElement, z = f && f.closest('[data-dm-p]'); return f && form.contains(f) && f.name ? { feld: f.name } : (z ? { zeile: z.dataset.dmP, nach: z.nextElementSibling ? z.nextElementSibling.dataset.dmP : '' } : null); };
    addEventListener('pagehide', () => { try { const o = tasten ? ort() : null; if (o) sessionStorage.setItem(ORT, JSON.stringify({ zeit: Date.now(), ...o })); } catch { /* dann eben ohne */ } });
    try {
      const o = JSON.parse(sessionStorage.getItem(ORT) || 'null'); sessionStorage.removeItem(ORT);
      if (o && Date.now() - o.zeit < 20000) { const zeile = (p) => p && /^[0-9a-f]{20}$/.test(p) ? eins('[data-dm-p="' + p + '"]', zeilen) : null, z = zeile(o.zeile) || zeile(o.nach), f = o.feld ? form.elements[o.feld] : (z ? eins('a[href], button', z) : null); if (f && f.focus) f.focus({ preventScroll: true }); }
    } catch { /* dann eben ohne */ }
    form.addEventListener('submit', (e) => { if (e.target === form) [...form.elements].forEach((x) => { if (x.name && x.value === '') x.disabled = true; }); });
    // Nach einem Klick in einer Zeile oder auf „Rückgängig“ steht derselbe Patient wieder dort, wo er war, auch wenn er an eine andere Stelle gerückt ist
    const PLATZ = 'dm-platz';
    document.addEventListener('submit', (e) => { const z = e.target.closest('[data-dm-p]') || (e.submitter && e.submitter.closest('[data-dm-p]')), p = z ? z.dataset.dmP : (e.target.getAttribute('id') === 'aw-rueck' && e.target.elements.p ? e.target.elements.p.value : ''); if (p) try { sessionStorage.setItem(PLATZ, JSON.stringify({ zeit: Date.now(), p, y: z ? z.getBoundingClientRect().top : null })); } catch { /* dann eben ohne */ } });
    try {
      const o = JSON.parse(sessionStorage.getItem(PLATZ) || 'null'); sessionStorage.removeItem(PLATZ);
      const z = o && Date.now() - o.zeit < 20000 && /^[0-9a-f]{20}$/.test(o.p) ? eins('[data-dm-p="' + o.p + '"]', zeilen) : null;
      if (z) {
        const oben = o.y === null ? Math.round(innerHeight / 3) : o.y, m = document.querySelector('main > .notice[role=status], main > .error[role=alert]');
        const da = () => { scrollBy({ top: z.getBoundingClientRect().top - oben, behavior: 'instant' }); if (m && m.getBoundingClientRect().bottom < 0) { m.classList.add('schwebt'); setTimeout(() => m.classList.remove('schwebt'), 20000); } };
        dispatchEvent(new Event('wheel'));      // die Seite hält ihre Stelle jetzt nach dem Patienten, nicht nach dem Knopf (core.js)
        da(); addEventListener('load', da, { once: true });
      }
    } catch { /* dann eben ohne */ }
    // Angehakte: Knöpfe unten im Bild; nach einem Klick in einer Zeile bleiben die Haken
    const KEY = 'dm-haken', l = () => [...zeilen.querySelectorAll('input[name="p[]"]')];
    const zaehlen = () => { if (!viele) return; const da = l(), n = da.filter((x) => x.checked).length, alle = eins('[data-dm-alle]', viele); viele.hidden = da.length === 0; viele.classList.toggle('an', n > 0); alle.checked = n > 0 && n === da.length; eins('[data-dm-zahl]', viele).textContent = n ? n + ' angehakt' : ''; };
    if (viele) {
      try { const m = JSON.parse(sessionStorage.getItem(KEY) || 'null'); sessionStorage.removeItem(KEY); if (m && Date.now() - m.zeit < 60000) l().forEach((x) => { x.checked = m.p.includes(x.value); }); } catch { /* ohne sessionStorage bleiben die Haken nicht */ }
      document.addEventListener('submit', (e) => { if (e.target.id === 'dm-viele') return; try { sessionStorage.setItem(KEY, JSON.stringify({ zeit: Date.now(), p: l().filter((x) => x.checked).map((x) => x.value) })); } catch { /* nichts zu tun */ } });
      eins('[data-dm-alle]', viele).addEventListener('change', (e) => { l().forEach((x) => { x.checked = e.target.checked; }); zaehlen(); });
      zeilen.addEventListener('change', zaehlen); zaehlen();
    }
    const feld = eins('[data-dm-suche]', form), text = eins('[data-dm-satz]', form), vorher = zeilen.innerHTML, vorherSatz = text.innerHTML; let uhr = 0, nr = 0;
    feld.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
    feld.addEventListener('search', () => feld.dispatchEvent(new Event('input')));      // das Kreuz und Esc leeren das Feld
    feld.addEventListener('keydown', (e) => { if (e.key === 'Escape' && feld.value !== '') { e.preventDefault(); feld.value = ''; feld.dispatchEvent(new Event('input')); } });
    feld.addEventListener('input', () => {
      clearTimeout(uhr); const n = ++nr, w = feld.value.trim();
      if (w.length < 2) { if (text.innerHTML !== vorherSatz) { zeilen.innerHTML = vorher; text.innerHTML = vorherSatz; zaehlen(); } return; }
      uhr = setTimeout(async () => {
        try { const a = await holen('/dmp/finden', { text: w }); if (n !== nr) return; zeilen.innerHTML = a.html; text.textContent = a.satz; }
        catch (f) { if (n === nr) { zeilen.replaceChildren(el('p', 'vg-leer', satz(f))); text.textContent = 'Suche'; } }
        zaehlen();
      }, 250);
    });
    if (new URLSearchParams(location.search).get('druck') === '1') { const u = new URL(location.href); u.searchParams.delete('druck'); history.replaceState(history.state, '', u); window.print(); }
  });

  // Menüs an den Fragen: Esc und ein Klick daneben schließen
  const menues = (ausser) => [...document.querySelectorAll('.aw-wahl[open]:not(.aw-weshalb)')].filter((d) => !ausser || !d.contains(ausser));
  document.addEventListener('click', (e) => menues(e.target).forEach((d) => { d.open = false; }));
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    menues().forEach((d) => { const da = d.contains(document.activeElement); d.open = false; if (da) eins('summary', d).focus(); });
  });
  // Vom Fenster „Offene Ziffern“, Knopf „Aufgabe für MFA“: gleich die erste Aufgabe aufklappen; beim Neuladen nicht noch einmal
  if (location.pathname.endsWith('/patienten') && new URLSearchParams(location.search).get('aufgabe') === '1') {
    const knopf = eins('[data-aw-aufgabe]', document), u = new URL(location.href);
    u.searchParams.delete('aufgabe'); history.replaceState(history.state, '', u);
    if (knopf) { knopf.click(); document.getElementById(knopf.dataset.awAufgabe).scrollIntoView({ block: 'center' }); }
  }
})();
