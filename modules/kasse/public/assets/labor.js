'use strict';
// Zusatzwerte zur Blutabnahme (seiten/zusatzwerte.php): Pakete bearbeiten, „Wer sieht was“, Texte, Vorschau. Gerechnet wird nur auf dem Server (Laborpakete.php).
(() => {
  const PH = window.Praxisherz, ort = document.getElementById('lp');
  if (!ort) return;
  let D = JSON.parse(document.getElementById('lp-daten').textContent);
  const base = document.body.dataset.base || '/', csrf = (document.querySelector('meta[name="praxisherz-csrf"]') || {}).content || '';
  const seite = document.querySelector('[data-lp-seite]').dataset.lpSeite;
  const euro = c => c === null || c === undefined ? 'Preis fehlt' : (c / 100).toLocaleString('de-DE', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + '\u00a0€';
  const preisText = (p, c = p.preis) => (p.rechnung === 'labor' && c !== null ? 'ca. ' : '') + euro(c);
  const el = (tag, klasse, ...inhalt) => { const e = document.createElement(tag); if (klasse) e.className = klasse; e.append(...inhalt.filter(x => x !== null && x !== undefined && x !== '')); return e; };
  const knopf = (klasse, symbol, text, tun) => { const b = el('button', klasse + (symbol && text ? ' mit-icon' : ''), symbol ? PH.symbol(symbol) : null, text); b.type = 'button'; if (tun) b.addEventListener('click', tun); return b; };
  const rund = (klasse, symbol, titel, tun) => { const b = knopf(klasse, symbol, '', tun); b.title = titel; b.setAttribute('aria-label', titel); return b; };
  const api = async (action, daten) => {
    const r = await fetch(base + 'settings-api.php', {method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf}, body: JSON.stringify({action, ...daten})});
    const j = await r.json().catch(() => null);
    if (!j) throw new Error('Nicht bestätigt. Vielleicht sind Sie nicht mehr angemeldet. Bitte die Seite neu laden.');
    if (!r.ok || j.error) throw new Error(j.error || 'Das hat nicht geklappt.');
    return j;
  };
  /** Ändern: neuer Stand kommt mit der Antwort. Solange ein Knopf arbeitet, zählt ein zweiter Klick darauf nicht (LAEUFT: keine Meldung). */
  const LAEUFT = new Error('Das wird gerade gespeichert.'), arbeitet = new Set();
  const aendern = async (was, daten, bei) => {
    if (arbeitet.has(bei)) throw LAEUFT;
    if (bei) { arbeitet.add(bei); bei.setAttribute('aria-busy', 'true'); }
    try { const j = await api('labor_aendern', {was, ...daten}); D = {...D, ...j}; return j; } finally { if (bei) { arbeitet.delete(bei); bei.removeAttribute('aria-busy'); } }
  };
  const fehler = (e, bei) => { if (e !== LAEUFT) PH.meldung(e.message, false, bei); };
  /** Noch nicht gespeicherte Änderungen: vor dem Verlassen der Seite fragt der Browser nach. */
  const ungespeichert = {};
  window.addEventListener('beforeunload', e => { if (Object.values(ungespeichert).some(f => f())) e.preventDefault(); });
  const praxisZuerst = liste => [['praxis', 'Rechnung Praxis'], ['labor', 'Rechnung Labor']].map(([r, titel]) => [r, titel, liste.filter(p => p.rechnung === r)]);
  let nr = 0;
  const feld = (name, eingabe, klasse) => { const id = 'lp-f' + (++nr), l = el('label', '', name); l.htmlFor = id; eingabe.id = id; return el('div', 'lp-feld' + (klasse ? ' ' + klasse : ''), l, eingabe); };
  const eingabe = (name, wert, mehr) => Object.assign(document.createElement('input'), {type: 'text', name, value: wert ?? '', autocomplete: 'off', ...mehr});

  /** Ein Paket, wie es der Patient sieht. */
  const patientKarte = (p, tag = 'div') => {
    const k = el(tag, 'lp-karte', el('span', 'lp-karte-kopf', el('strong', '', p.name || 'Name'), el('span', 'lp-preis', preisText(p, p.preis_cents !== undefined ? p.preis_cents : p.preis))), el('span', 'lp-satz', p.satz), p.enthaelt ? el('span', 'lp-satz', 'Enthält: ' + p.enthaelt + '.') : null);
    for (const t of [p.gespraech ? D.texte.gespraech : '', p.hinweis]) if (t) k.append(el('span', 'lp-satz lp-hinweis', t));
    return k;
  };

  // ---- Pakete ----
  const pakete = () => {
    let wahl = '', entwurf = null, gemerkt = '', werte = null, lauf = 0;
    const links = el('div', 'lp-links'), mitte = el('div', 'lp-mitte'), rechts = el('div', 'lp-rechts');
    ort.className = 'lp-raster'; ort.append(links, mitte, rechts);
    const geaendert = () => entwurf !== null && JSON.stringify(entwurf) !== gemerkt;
    ungespeichert.paket = geaendert;
    const leeresPaket = () => ({id: '', name: '', satz: '', werte: [], faktor: '1,15', begruendung: '', rechnung: 'praxis', eigener_preis: '', alter_von: 18, alter_bis: null, geschlecht: '', gespraech: 0, hinweis: '', aktiv: 1, preis: null, vorlage: ''});
    /** Handy: Ein Paket nimmt die ganze Seite ein und beginnt oben. */
    const offen = ja => { ort.classList.toggle('lp-auf', ja); if (ja && links.offsetParent === null) ort.scrollIntoView({block: 'start'}); };
    /** Nach der Wahl in der Liste: Das Formular beginnt im Bild, auch wenn die Seite schon gerollt ist. */
    const anfang = () => { if (mitte.getBoundingClientRect().top < 0) ort.scrollIntoView({block: 'start'}); };
    const auf = (id, zeigen = true) => {
      wahl = id; const p = id === '' ? leeresPaket() : D.pakete.find(x => x.id === id);
      entwurf = JSON.parse(JSON.stringify(p)); gemerkt = JSON.stringify(entwurf);
      liste(); formular(); offen(zeigen);
    };
    /** Vor dem Wechsel: ungespeicherte Änderungen nicht still verlieren. */
    const wechseln = async (bei, dann) => {
      if (!geaendert()) return dann();
      const a = await window.ksRueckfrage(bei, {titel: 'Änderungen noch nicht gespeichert', zeilen: [['Paket', entwurf.name || 'Neues Paket']], wahl: [['speichern', 'Speichern'], ['weg', 'Verwerfen']]});
      if (!a || (a.wahl === 'speichern' && !(await speichern()))) return;
      gemerkt = JSON.stringify(entwurf); dann();
    };

    function liste() {
      const oben = document.scrollingElement.scrollTop, inListe = links.scrollTop;
      const plus = rund('ib haupt', 'plus', 'Neues Paket', e => wechseln(e.currentTarget.parentNode, () => { auf(''); mitte.querySelector('input').focus(); }));
      const kopf = el('div', 'kartenkopf', el('h3', '', 'Alle Pakete'), plus);
      links.replaceChildren(kopf);
      for (const [rechnung, titel, gruppe] of praxisZuerst(D.pakete)) {
        const ul = el('ul', 'lp-liste'); ul.dataset.rechnung = rechnung; ul.setAttribute('aria-label', titel); ul.dataset.tastenListe = '';
        for (const p of gruppe) {
          const s = knopf('schalter' + (p.aktiv ? ' an' : '')); s.setAttribute('role', 'switch'); s.setAttribute('aria-checked', String(!!p.aktiv)); s.setAttribute('aria-label', p.name + ' anbieten'); s.title = p.aktiv ? 'Ausschalten' : 'Einschalten';
          s.dataset.ziehNicht = '';
          const k = knopf('vg-zeile-kopf lp-wahl', '', '', () => { if (p.id === wahl) return offen(true); wechseln(z, () => { auf(p.id); anfang(); }); });
          k.append(el('span', '', el('strong', '', p.name), el('small', '', preisText(p)))); if (p.id === wahl) k.setAttribute('aria-current', 'true');
          const z = el('li', 'lp-zeile' + (p.id === wahl ? ' aktiv' : ''), PH.griff(), s, k); z.dataset.id = p.id;
          s.addEventListener('click', async () => {
            try {
              await aendern('schalten', {id: p.id, an: !p.aktiv}, s);
              if (p.id === wahl && entwurf) { const neu = +!p.aktiv, sauber = !geaendert(); entwurf.aktiv = neu; const g = JSON.parse(gemerkt); g.aktiv = neu; gemerkt = sauber ? JSON.stringify(entwurf) : JSON.stringify(g); }
              liste(); links.querySelector('[data-id="' + p.id + '"] .schalter').focus();
            } catch (e) { fehler(e, z); }
          });
          ul.append(z);
        }
        links.append(el('p', 'lp-gruppe', titel), ul.children.length ? ul : el('p', 'muted', 'Noch kein Paket.'));
        if (ul.children.length) PH.ziehen(ul, {zeile: '.lp-zeile', griff: '.zieh-griff', name: z => z.querySelector('strong').textContent, fertig: e => {
          const alt = D.pakete.map(p => p.id);
          ul.insertBefore(e.zeile, e.vor); if (e.taste) e.zeile.querySelector('.lp-wahl').focus();
          const ids = [...links.querySelectorAll('.lp-zeile')].map(z => z.dataset.id), setzen = i => aendern('ordnen', {ids: i}).then(() => liste());
          aendern('ordnen', {ids}).then(() => PH.rueckgaengig('Reihenfolge geändert.', () => setzen(alt).catch(f => fehler(f, links)))).catch(f => { liste(); fehler(f, links); });
        }});
      }
      if (D.fehlt.length) {
        const f = el('details', 'lp-fehlt', el('summary', '', 'Gelöschte Vorschläge'));
        f.append(...D.fehlt.map(v => knopf('secondary small', 'plus', v.name, e => { const b = e.currentTarget; wechseln(f, async () => { try { await aendern('holen', {id: v.id}, b); auf(v.id); } catch (x) { fehler(x, links); } }); })));
        links.append(f);
      }
      document.scrollingElement.scrollTop = oben; links.scrollTop = inListe;
    }

    const eingaben = () => ({...entwurf, werte: entwurf.werte.map(w => w.ziffer), alter_von: String(entwurf.alter_von ?? ''), alter_bis: String(entwurf.alter_bis ?? ''), gespraech: !!entwurf.gespraech, aktiv: !!entwurf.aktiv});
    let preisBox, hinweisBox, preisEingabe, uhr;
    const ansicht = () => rechts.replaceChildren(el('p', 'lp-gruppe', 'So sieht es der Patient'), el('div', 'lp-handy', patientKarte(entwurf), entwurf.rechnung === 'labor' ? el('p', 'lp-klein', D.texte.laborhinweis) : null));
    const rechnen = async () => {
      const n = ++lauf, e = entwurf;
      try {
        const j = await api('labor', {was: 'rechnen', ...eingaben()});
        if (n !== lauf || e !== entwurf) return;
        const sauber = !geaendert(); entwurf.preis = j.preis; entwurf.enthaelt = j.enthaelt; if (sauber) gemerkt = JSON.stringify(entwurf); else { const g = JSON.parse(gemerkt); g.preis = j.preis; g.enthaelt = j.enthaelt; gemerkt = JSON.stringify(g); }
        const leer = entwurf.werte.length === 0;
        if (preisBox) preisBox.textContent = j.preis === null ? '–' : euro(j.preis);
        if (preisEingabe) preisEingabe.placeholder = j.gerechnet === null ? 'Preis eintragen' : (j.gerechnet / 100).toFixed(2).replace('.', ',');
        hinweisBox.textContent = leer && entwurf.rechnung === 'praxis' ? '' : j.meldung; hinweisBox.hidden = !hinweisBox.textContent;
      } catch (x) { if (n === lauf) { hinweisBox.textContent = x.message; hinweisBox.hidden = false; } }
      ansicht();
    };
    const bald = () => { clearTimeout(uhr); uhr = setTimeout(rechnen, 200); ansicht(); };

    /** Wertesuche: Treffer unter dem Feld, Pfeiltasten und Enter. */
    const suche = nehmen => {
      const f = eingabe('', '', {placeholder: 'Wert oder Ziffer suchen', type: 'search'}), box = el('ul', 'lp-treffer'); f.setAttribute('role', 'combobox'); f.setAttribute('aria-expanded', 'false'); f.setAttribute('aria-label', 'Wert oder Ziffer suchen'); f.setAttribute('aria-controls', 'lp-treffer'); f.setAttribute('aria-autocomplete', 'list');
      box.id = 'lp-treffer'; box.setAttribute('role', 'listbox'); box.hidden = true;
      let stelle = 0, treffer = [];
      const norm = t => t.toLowerCase().replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss');
      const laden = async () => { if (!werte) werte = (await api('labor', {was: 'werte'})).werte.map(w => [...w, norm(w[0] + ' ' + w[1] + ' ' + w[2]), norm(w[1])]); };
      const zu = () => { box.hidden = true; f.setAttribute('aria-expanded', 'false'); f.removeAttribute('aria-activedescendant'); };
      const zeigen = async () => {
        const q = norm(f.value.trim()); if (!q) return zu();
        try { await laden(); } catch (e) { return fehler(e, f); }
        if (q !== norm(f.value.trim())) return;
        const worte = q.split(/\s+/), drin = new Set(entwurf.werte.map(w => w.ziffer));
        const rang = w => (w[0].startsWith(q) || w[5].startsWith(q) || (' ' + w[4] + ' ').replace(/[^a-z0-9]+/g, ' ').includes(' ' + q + ' ') ? 0 : w[5].includes(q) ? 1 : 2) + (w[3] ? 0 : .5);
        treffer = werte.filter(w => !drin.has(w[0]) && worte.every(x => w[4].includes(x))).sort((a, b) => rang(a) - rang(b)).slice(0, 8); stelle = 0;
        box.replaceChildren(...(treffer.length ? treffer.map((w, i) => {
          const z = el('li', i === 0 ? 'an' : '', el('span', '', el('strong', '', w[1]), ' ' + w[0]), el('small', '', w[3] ? 'Basislabor' : 'Rechnung vom Labor')); z.id = 'lp-t' + i; z.setAttribute('role', 'option'); z.setAttribute('aria-selected', String(i === 0));
          z.addEventListener('mousedown', e => { e.preventDefault(); nimm(i); }); return z;
        }) : [el('li', 'leer', 'Kein Laborwert gefunden.')]));
        box.hidden = false; f.setAttribute('aria-expanded', 'true'); if (treffer.length) f.setAttribute('aria-activedescendant', 'lp-t0');
      };
      const nimm = i => { const w = treffer[i]; if (!w) return; f.value = ''; zu(); nehmen({ziffer: w[0], name: w[1], basis: w[3]}); };
      f.addEventListener('input', zeigen);
      f.addEventListener('blur', zu);
      f.addEventListener('keydown', e => {
        if (e.key === 'Enter') { e.preventDefault(); if (!box.hidden) nimm(stelle); return; }
        if (e.key === 'Escape' && !box.hidden) { e.preventDefault(); e.stopPropagation(); return zu(); }
        if (box.hidden || !treffer.length || !['ArrowDown', 'ArrowUp'].includes(e.key) || e.altKey) return;
        e.preventDefault(); stelle = (stelle + (e.key === 'ArrowDown' ? 1 : treffer.length - 1)) % treffer.length;
        [...box.children].forEach((z, i) => { z.className = i === stelle ? 'an' : ''; z.setAttribute('aria-selected', String(i === stelle)); }); f.setAttribute('aria-activedescendant', 'lp-t' + stelle);
      });
      return [f, box];
    };

    function formular() {
      lauf++; clearTimeout(uhr);
      const p = entwurf, form = el('form', 'lp-form'); form.dataset.nichtMerken = '';
      const setzen = (f, name, lesen = x => x.value) => { f.addEventListener('input', () => { p[name] = lesen(f); bald(); }); return f; };
      const chips = el('div', 'lp-chips'), nurLabor = () => p.werte.some(w => !w.basis);
      const zahl = f => f.value === '' ? null : Number(f.value);
      let vonSelbst = false;   // „Rechnung: Labor“ kam nur durch einen Wert außerhalb des Basislabors
      const [sf, sbox] = suche(w => {
        p.werte.push(w); let text = '';
        if (nurLabor() && p.rechnung === 'praxis') { p.rechnung = 'labor'; vonSelbst = true; text = w.name + ' gehört nicht zum Basislabor. Mit diesem Wert kommt die Rechnung vom Labor.'; }
        werteZeigen(); preisZeile(text); sf.focus(); bald();
      });
      const werteZeigen = () => {
        chips.replaceChildren(...p.werte.map(w => { const b = rund('lp-chip', 'schliessen', w.name + ' entfernen', () => {
          p.werte.splice(p.werte.indexOf(w), 1); let text = '';
          if (vonSelbst && !nurLabor()) { p.rechnung = 'praxis'; vonSelbst = false; text = 'Die Rechnung kommt wieder von der Praxis.'; }
          werteZeigen(); preisZeile(text); sf.focus(); bald();
        }); b.prepend(w.name + ' ', el('span', '', w.ziffer)); return b; }), sf);
      };
      const zeile = el('div', 'lp-preiszeile'), wechsel = el('p', 'lp-klein'), grund = el('div');
      wechsel.setAttribute('role', 'status');
      const preisZeile = text => {
        const r = document.createElement('select'); r.name = 'rechnung'; r.append(new Option('Praxis', 'praxis'), new Option('Labor', 'labor')); r.value = p.rechnung; r.options[0].disabled = nurLabor();
        r.addEventListener('change', () => { p.rechnung = r.value; vonSelbst = false; preisZeile(''); zeile.querySelector('select').focus(); bald(); });
        const f = setzen(eingabe('faktor', p.faktor, {inputMode: 'decimal', required: true}), 'faktor'); f.addEventListener('change', begruendung);
        preisBox = null; preisEingabe = null; let preis;
        if (p.rechnung === 'labor') { preisEingabe = setzen(eingabe('eigener_preis', p.eigener_preis, {inputMode: 'decimal'}), 'eigener_preis', x => x.value.trim()); preisEingabe.title = 'Leer: nach der GOÄ gerechnet'; preis = feld('Richtwert in €', preisEingabe); }
        else { preisBox = document.createElement('output'); preisBox.className = 'lp-ausgabe'; preisBox.textContent = p.preis === null ? '–' : euro(p.preis); preis = feld('Preis', preisBox); }
        zeile.replaceChildren(feld('Faktor', f), preis, feld('Rechnung', r));
        const immer = p.rechnung === 'labor' ? 'Der Betrag steht als „ca.“ beim Patienten und nie in der Summe der Praxis.' : '';
        wechsel.textContent = [text, immer].filter(Boolean).join(' '); wechsel.hidden = !wechsel.textContent;
      };
      const begruendung = () => {
        const hoch = parseFloat(String(p.faktor).replace(',', '.')) > 1.15; if (hoch === grund.children.length > 0) return;
        grund.replaceChildren(...(hoch ? [feld('Begründung (Faktor über 1,15)', setzen(eingabe('begruendung', p.begruendung, {maxLength: 200, required: true}), 'begruendung'))] : []));
      };
      const sex = document.createElement('select'); sex.name = 'geschlecht'; sex.append(new Option('alle', ''), new Option('nur Männer', 'm'), new Option('nur Frauen', 'w')); sex.value = p.geschlecht;
      const alter = (n, w, name) => { const f = setzen(eingabe(n, w, {type: 'number', min: 0, max: 120, placeholder: 'offen'}), n, zahl); f.setAttribute('aria-label', name); return f; };
      const gespraech = eingabe('gespraech', '1', {type: 'checkbox', checked: !!p.gespraech}), gl = el('label', 'check', gespraech, 'nur nach Gespräch');
      gespraech.addEventListener('change', () => { p.gespraech = +gespraech.checked; bald(); });
      hinweisBox = el('p', 'lp-warnung'); hinweisBox.hidden = true; hinweisBox.setAttribute('role', 'status');
      const wen = el('fieldset', 'lp-wen', el('legend', '', 'Für wen'), el('span', '', 'von'), alter('alter_von', p.alter_von, 'Alter von'), el('span', '', 'bis'), alter('alter_bis', p.alter_bis, 'Alter bis'), el('span', '', 'Jahre'), setzen(sex, 'geschlecht'), gl);
      sex.setAttribute('aria-label', 'Geschlecht');
      const senden = knopf('primary', '', p.id ? 'Speichern' : 'Anlegen'); senden.type = 'submit'; senden.dataset.tastenSpeichern = '';
      const reihe = el('div', 'actions lp-knoepfe', senden);
      const tun = was => async e => {
        const b = e.currentTarget;
        try {
          const j = await aendern(was, {id: p.id, stand: p.stand}, b); auf(j.gewaehlt || (D.pakete[0] || {}).id || '', !!j.gewaehlt);
          const neu = mitte.querySelector('form'), m = PH.meldung(j.message, true, neu);
          if (neu.offsetParent === null) { links.firstChild.after(m); m.scrollIntoView({block: 'center'}); }   // Handy nach dem Löschen: Das Formular ist zu, die Meldung steht über der Liste
        } catch (x) { fehler(x, form); }
      };
      if (p.id) {
        reihe.append(knopf('secondary', 'kopieren', 'Kopieren', e => { const b = e.currentTarget; if (e.detail > 1) return; wechseln(reihe, () => tun('kopieren')({currentTarget: b})); }));
        if (p.vorlage) { const z = knopf('secondary', '', 'Auf Vorschlag zurücksetzen', tun('zuruecksetzen')); z.dataset.frage = 'Alle Änderungen verwerfen?'; reihe.append(z); }
        const w = rund('ib rot', 'loeschen', 'Paket löschen', tun('loeschen')); w.dataset.loeschen = 'Paket löschen?'; reihe.append(w);
      } else if (D.pakete.length) reihe.append(knopf('secondary', '', 'Abbrechen', () => auf(D.pakete[0].id, false)));
      const zurueck = knopf('secondary lp-zurueck', 'zurueck', 'Alle Pakete', () => { ort.classList.remove('lp-auf'); (links.querySelector('.aktiv') || links).scrollIntoView({block: 'nearest'}); });
      const wl = el('label', '', 'Werte'); sf.id = 'lp-suche'; wl.htmlFor = sf.id;
      form.append(zurueck, feld('Name für den Patienten', setzen(eingabe('name', p.name, {maxLength: 80, required: true}), 'name')), feld('Kurze Erklärung', setzen(eingabe('satz', p.satz, {maxLength: 160, required: true}), 'satz')),
        el('div', 'lp-feld lp-werte', wl, chips, sbox), zeile, wechsel, grund, hinweisBox, wen, feld('Hinweis dazu', setzen(eingabe('hinweis', p.hinweis, {maxLength: 200, placeholder: 'z. B. 24 Stunden vorher bitte nicht trainieren.'}), 'hinweis')), reihe);
      form.addEventListener('submit', e => { e.preventDefault(); speichern(); });
      werteZeigen(); preisZeile(''); begruendung(); mitte.replaceChildren(form); rechnen();
    }
    async function speichern() {
      const form = mitte.querySelector('form'), b = form.querySelector('button[type=submit]');
      if (!form.reportValidity()) return false;
      try { const j = await aendern('speichern', eingaben(), b); auf(j.gewaehlt, ort.classList.contains('lp-auf')); PH.meldung(j.message, true, mitte.querySelector('form')); return true; } catch (e) { fehler(e, form); return false; }
    }
    auf((D.pakete[0] || {id: ''}).id, false);
    gebuehren();
  };

  const gebuehren = () => {
    const ziel = document.getElementById('lp-gebuehren');
    const stand = D.stand.gebuehren, tab = el('table', 'lp-gebuehren'), kopf = el('tr', '', el('th', '', 'Versicherung')), rumpf = el('tbody');
    const arten = Object.entries(D.gebuehr), felder = [];
    arten.forEach(([, [z, name]]) => kopf.append(el('th', '', name + ' (Nr. ' + z + ')')));
    Object.entries(D.versicherungen).forEach(([v, name]) => {
      const tr = el('tr', '', el('th', '', name)); tr.firstChild.scope = 'row';
      arten.forEach(([art, [z, titel]]) => {
        const g = D.gebuehren[v][art], s = document.createElement('select'), f = eingabe('', g.faktor, {inputMode: 'decimal'}), b = el('span', 'lp-betrag', g.cent === null ? '' : euro(g.cent));
        s.append(new Option('nicht berechnen', ''), new Option('Faktor', 'f')); s.value = g.faktor === '' ? '' : 'f'; s.setAttribute('aria-label', titel + ', ' + name); f.setAttribute('aria-label', 'Faktor ' + titel + ', ' + name);
        const zeigen = () => { f.hidden = s.value === ''; b.hidden = s.value === ''; }; zeigen();
        s.addEventListener('change', () => { if (s.value && !f.value) f.value = z === '1' ? '2,3' : '1,8'; b.textContent = ''; zeigen(); }); f.addEventListener('input', () => { b.textContent = ''; });
        felder.push([v, art, () => s.value === '' ? '' : f.value.trim() || '0']); const td = el('td', '', el('div', 'lp-gebuehr', s, f, b)); td.dataset.spalte = titel; tr.append(td);
      });
      rumpf.append(tr);
    });
    const senden = knopf('primary', '', 'Speichern'), form = el('form', '', el('div', 'lp-rollen', el('table'))); senden.type = 'submit'; form.dataset.nichtMerken = '';
    tab.append(el('thead', '', kopf), rumpf); form.firstChild.replaceChildren(tab); form.append(el('p', 'actions', senden));
    const lesen = () => { const o = {}; felder.forEach(([v, art, w]) => { (o[v] = o[v] || {})[art] = w(); }); return o; }, vorher = JSON.stringify(lesen());
    ungespeichert.gebuehren = () => JSON.stringify(lesen()) !== vorher;
    form.addEventListener('submit', async e => {
      e.preventDefault();
      try { const j = await aendern('gebuehren', {gebuehren: lesen(), stand}, senden); gebuehren(); PH.meldung(j.message, true, ziel.querySelector('form')); } catch (x) { fehler(x, form); }
    });
    ziel.replaceChildren(form);
  };

  // ---- Wer sieht was ----
  const anlaesse = () => {
    ort.className = 'lp-anlaesse';
    let menue = '', bearbeitet = '';   // Kennung des Anlasses mit offener Paketliste bzw. offenem Formular; 'neu' = eigener Anlass
    const paket = id => D.pakete.find(p => p.id === id), anlass = id => D.anlaesse.find(a => a.id === id);
    const mit = (a, id) => [...a.pakete, id], ohne = (a, id) => a.pakete.filter(x => x !== id);
    /** teile: [[Anlass, neue Pakete], …]; „Rückgängig“ stellt genau diese wieder her. */
    const setzen = async (teile, text, bei) => {
      const vorher = teile.map(([a]) => [a.id, a.pakete]);
      try {
        await aendern('anlass_pakete', {anlaesse: teile.map(([a, pakete]) => ({id: a.id, stand: a.stand, pakete}))}, bei); zeichnen();
        PH.rueckgaengig(text, () => aendern('anlass_pakete', {anlaesse: vorher.filter(([id]) => anlass(id)).map(([id, pakete]) => ({id, stand: anlass(id).stand, pakete}))}).then(zeichnen).catch(e => fehler(e, ort)));
        return true;
      } catch (e) { fehler(e, bei && bei.isConnected ? bei : ort); return false; }
    };
    const karteVon = id => ort.querySelector('[data-anlass="' + id + '"]');
    const chip = (id, a) => {
      const p = paket(id), c = el('li', 'lp-paket ' + p.rechnung + (p.aktiv ? '' : ' aus'), el('span', '', p.name), p.aktiv ? null : el('small', '', 'aus')); c.dataset.paket = id;
      c.title = (p.rechnung === 'labor' ? 'Rechnung vom Labor' : 'Rechnung von der Praxis') + (p.aktiv ? '' : '. Das Paket ist ausgeschaltet, Patienten sehen es nicht.');
      if (a) { const x = rund('', 'schliessen', p.name + ' entfernen', async e => { if (await setzen([[a, ohne(a, id)]], '„' + p.name + '“ entfernt.', e.currentTarget)) karteVon(a.id).querySelector('.lp-mehr > summary').focus(); }); x.dataset.ziehNicht = ''; c.append(x); }
      return c;
    };
    const formular = a => {
      const f = el('form', 'lp-form lp-anlass-form'); f.dataset.nichtMerken = '';
      const kasse = eingabe('kasse', a ? a.kasse : '', {maxLength: D.kasse_max, placeholder: 'z. B. was Sie bei diesem Anlass ohnehin abnehmen'});
      const name = eingabe('name', a ? a.name : '', {maxLength: D.name_max, required: true}), frei = eingabe('frei', '1', {type: 'checkbox', checked: a ? a.frei : true}), senden = knopf('primary', '', a ? 'Speichern' : 'Anlegen');
      senden.type = 'submit'; senden.dataset.tastenSpeichern = '';
      const zu = () => { bearbeitet = ''; zeichnen(); };
      const tun = (was, daten, danach) => async e => { try { const j = await aendern(was, daten, e.currentTarget); bearbeitet = ''; zeichnen(); PH.meldung(j.message, true, (danach && karteVon(danach)) || ort.querySelector('.lp-karten')); } catch (x) { fehler(x, f); } };
      const reihe = el('div', 'actions lp-knoepfe', senden, knopf('secondary', '', 'Abbrechen', zu));
      f.append(feld('Name für den Patienten', name));
      if (a) {
        f.append(el('label', 'check', frei, 'Patient darf einen anderen Wert nennen'), feld('Werte für die Kasse (nur auf der Laborliste)', kasse));
        const i = D.anlaesse.indexOf(a), rueck = richtung => async e => {
          const ids = D.anlaesse.map(x => x.id); [ids[i], ids[i + richtung]] = [ids[i + richtung], ids[i]];
          try { await aendern('anlass_ordnen', {ids}, e.currentTarget); zeichnen(); const k = karteVon(a.id).querySelector('[data-schieben="' + richtung + '"]'); (k.disabled ? k.parentNode.querySelector('[data-schieben]:not(:disabled)') : k).focus(); } catch (x) { fehler(x, f); }
        };
        for (const [r, symbol, titel] of [[-1, 'hoch', 'Weiter vorn zeigen'], [1, 'runter', 'Weiter hinten zeigen']]) { const b = rund('ib', symbol, titel, rueck(r)); b.dataset.schieben = r; b.disabled = !D.anlaesse[i + r]; reihe.append(b); }
        if (a.mitgeliefert) { const z = knopf('secondary', '', 'Auf Vorschlag zurücksetzen', tun('anlass_zuruecksetzen', {id: a.id, stand: a.stand}, a.id)); z.dataset.frage = 'Name und Pakete zurücksetzen?'; reihe.append(z); }
        else { const w = rund('ib rot', 'loeschen', 'Anlass löschen', tun('anlass_loeschen', {id: a.id, stand: a.stand})); w.dataset.loeschen = 'Anlass löschen?'; reihe.append(w); }
      }
      f.append(reihe);
      f.addEventListener('submit', async e => {
        e.preventDefault();
        try {
          const vorher = D.anlaesse.map(x => x.id), j = await aendern(a ? 'anlass_speichern' : 'anlass_neu', a ? {id: a.id, stand: a.stand, name: name.value, frei: frei.checked, kasse: kasse.value} : {name: name.value}, senden);
          bearbeitet = ''; const id = a ? a.id : D.anlaesse.map(x => x.id).find(x => !vorher.includes(x)); zeichnen(); PH.meldung(j.message, true, karteVon(id));
        } catch (x) { fehler(x, f); }
      });
      ungespeichert.anlass = () => f.isConnected && (name.value !== (a ? a.name : '') || (!!a && (frei.checked !== a.frei || kasse.value !== a.kasse)));
      return f;
    };
    const karte = a => {
      const k = el('section', 'lp-anlass' + (a.an ? '' : ' aus')); k.dataset.anlass = a.id; k.setAttribute('aria-label', a.name);
      const s = knopf('schalter' + (a.an ? ' an' : '')); s.setAttribute('role', 'switch'); s.setAttribute('aria-checked', String(a.an)); s.setAttribute('aria-label', a.name + ' anbieten'); s.title = a.an ? 'Ausschalten' : 'Einschalten';
      s.addEventListener('click', async () => { try { await aendern('anlass_schalten', {id: a.id, an: !a.an}, s); zeichnen(); karteVon(a.id).querySelector('.schalter').focus(); } catch (e) { fehler(e, k); } });
      const stift = rund('ib', 'bearbeiten', a.name + ' bearbeiten', () => { bearbeitet = bearbeitet === a.id ? '' : a.id; zeichnen(); const f = karteVon(a.id).querySelector('input'); if (f && bearbeitet) f.focus(); });
      k.append(el('div', 'lp-anlass-kopf', el('h3', '', a.name), stift, s));
      if (bearbeitet === a.id) k.append(formular(a));
      const ul = el('ul', 'lp-pakete', ...praxisZuerst(a.pakete.map(paket)).flatMap(([, , g]) => g.map(p => chip(p.id, a)))); ul.setAttribute('aria-label', 'Pakete bei ' + a.name);
      const sichtbar = a.pakete.some(id => paket(id).aktiv && paket(id).preis !== null);
      k.append(ul); if (!sichtbar) k.append(el('p', 'lp-klein', a.frei ? 'Kein Angebot, nur „Anderer Wert“.' : 'Erscheint beim Patienten nicht.'));
      else if (a.frei === false) k.append(el('p', 'lp-klein', 'Ohne „Anderer Wert“.'));
      const fehlt = D.pakete.filter(p => !a.pakete.includes(p.id)), d = el('details', 'lp-mehr'), sum = el('summary', '', PH.symbol('plus'), 'Paket'); sum.setAttribute('aria-label', 'Paket zu ' + a.name + ' hinzufügen');
      d.append(sum, el('div', 'lp-mehr-liste', ...(fehlt.length ? praxisZuerst(fehlt).filter(g => g[2].length).flatMap(([, titel, g]) => [el('p', 'lp-gruppe', titel), ...g.map(p => knopf('lp-paket ' + p.rechnung + (p.aktiv ? '' : ' aus'), '', p.name + (p.aktiv ? '' : ' (aus)'), async e => {
        if (await setzen([[a, mit(a, p.id)]], '„' + p.name + '“ hinzugefügt.', e.currentTarget)) karteVon(a.id).querySelector('.lp-mehr > summary').focus();
      }))]) : [el('p', 'lp-klein', 'Alle Pakete sind schon dabei.')])));
      d.open = menue === a.id; d.addEventListener('toggle', () => { if (d.open) { menue = a.id; ort.querySelectorAll('.lp-mehr[open]').forEach(x => { if (x !== d) x.open = false; }); } else if (menue === a.id && d.isConnected) menue = ''; });
      k.append(d);
      return k;
    };
    const rest = el('section', 'lp-rest'), karten = el('div', 'lp-karten'), fuss = el('div', 'actions');
    const zeichnen = () => {
      const oben = document.scrollingElement.scrollTop;
      const drin = new Set(D.anlaesse.flatMap(a => a.pakete)), uebrig = D.pakete.filter(p => !drin.has(p.id)), ul = el('ul', 'lp-pakete', ...uebrig.map(p => chip(p.id))); ul.setAttribute('aria-label', 'Pakete ohne Anlass');
      rest.replaceChildren(el('p', 'lp-gruppe', 'In keinem Anlass'), ul, uebrig.length ? '' : el('p', 'lp-klein', 'Jedes Paket gehört zu einem Anlass.')); rest.hidden = !D.pakete.length;
      const neu = bearbeitet === 'neu' ? el('section', 'lp-anlass', el('div', 'lp-anlass-kopf', el('h3', '', 'Eigener Anlass')), formular(null)) : knopf('lp-anlass lp-neu', 'plus', 'Eigener Anlass', () => { bearbeitet = 'neu'; zeichnen(); karten.querySelector('.lp-anlass-form input').focus(); });
      neu.dataset.tastenNeu = '';
      karten.replaceChildren(...D.anlaesse.map(karte), neu);
      const z = knopf('secondary', '', 'Alles auf Vorschlag zurücksetzen', async e => { try { const j = await aendern('anlaesse_vorschlag', {stand: D.anlaesse_stand}, e.currentTarget); bearbeitet = menue = ''; zeichnen(); PH.meldung(j.message, true, fuss); } catch (x) { fehler(x, fuss); } });
      z.dataset.frage = 'Eigene Anlässe und Änderungen verwerfen?'; fuss.replaceChildren(z);
      document.scrollingElement.scrollTop = oben;
    };
    ort.append(el('p', 'lp-legende', el('span', 'lp-paket praxis', 'Rechnung von der Praxis'), el('span', 'lp-paket labor', 'Rechnung vom Labor')), karten, rest, fuss);
    zeichnen();
    const vonZeile = z => { const k = z.closest('[data-anlass]'); return k ? anlass(k.dataset.anlass) : null; };
    PH.ziehen(ort, {zeile: 'li.lp-paket', listen: '.lp-anlass[data-anlass], .lp-rest', raster: true, kopieren: true, name: z => z.querySelector('span').textContent,
      darf: (z, l) => { const a = l && l.dataset.anlass ? anlass(l.dataset.anlass) : null; return a && a !== vonZeile(z) && a.pakete.includes(z.dataset.paket) ? 'Das Paket ist dort schon.' : true; },
      fertig: e => {
        if (!e.liste) return;
        const id = e.zeile.dataset.paket, p = paket(id), von = vonZeile(e.zeile), nach = e.liste.dataset.anlass ? anlass(e.liste.dataset.anlass) : null;
        if (von === nach) return;
        const teile = []; if (von && !(e.kopie && nach)) teile.push([von, ohne(von, id)]); if (nach) teile.push([nach, mit(nach, id)]);
        setzen(teile, '„' + p.name + '“ ' + (nach ? (teile.length > 1 ? 'verschoben.' : 'hinzugefügt.') : 'entfernt.'));
      }});
  };

  /** Auswahl des Patienten. $wahl: null = nur ansehen, sonst Funktion(id|null) beim Antippen (null = „Nein, danke“). */
  const patientAuswahl = (alle, wahl, mehr, vorab) => {
    const liste = mehr && !mehr.offen ? alle.filter(p => !p.weitere) : alle, weitere = alle.length > liste.length;
    const o = el('div', 'lp-handy', el('h3', '', D.texte.frage), D.texte.einleitung ? el('p', 'lp-klein', D.texte.einleitung) : null);
    // Wortlaut wie im Fragebogen (Laborwahl::fragen)
    if (vorab && vorab.cent > 0 && alle.length) o.append(el('p', 'lp-klein lp-vorab', el('strong', '', vorab.was + ': '), 'Wählen Sie zusätzliche Werte, kommen einmal ' + euro(vorab.cent) + ' für ' + vorab.was + ' dazu. Die Rechnung darüber stellt unsere Praxis.'));
    // „Nein, danke“ oben und vorbelegt, wie im Fragebogen
    const n = wahl ? knopf('lp-karte lp-nein', '', D.texte.nein, () => wahl(null)) : el('div', 'lp-karte lp-nein', D.texte.nein);
    if (wahl) n.setAttribute('aria-pressed', String(!liste.some(p => p.gewaehlt)));
    o.append(n);
    for (const [r, , gruppe] of praxisZuerst(liste)) {
      if (!gruppe.length) continue;
      o.append(el('p', 'lp-gruppe', D.texte['titel_' + r]));
      for (const p of gruppe) {
        const k = patientKarte(p, wahl ? 'button' : 'div');
        if (wahl) { k.type = 'button'; k.dataset.id = p.id; k.setAttribute('aria-pressed', String(!!p.gewaehlt)); k.addEventListener('click', () => wahl(p.id)); }
        o.append(k);
      }
      if (r === 'labor') o.append(el('p', 'lp-klein', D.texte.laborhinweis));
    }
    if (!liste.length) o.append(el('p', 'muted leerstand', 'Für diesen Patienten gibt es kein passendes Paket.'));
    if (weitere) o.append(knopf('secondary lp-weitere', '', 'Weitere Pakete ansehen', mehr.auf));
    o.append(el('p', 'lp-klein lp-beschwerden', D.texte.beschwerden));
    return o;
  };

  // ---- Texte ----
  const texte = () => {
    ort.className = 'lp-zwei';
    const form = el('form', 'lp-form'), rechts = el('div', 'lp-rechts'); form.dataset.nichtMerken = '';
    const beispiel = () => rechts.replaceChildren(el('p', 'lp-gruppe', 'So sieht es der Patient'), patientAuswahl([...D.pakete.filter(p => p.rechnung === 'praxis').slice(0, 2), ...D.pakete.filter(p => p.rechnung === 'labor' && p.preis !== null).slice(0, 1), ...D.pakete.filter(p => p.gespraech && p.preis !== null).slice(0, 1)].filter((p, i, a) => a.indexOf(p) === i), null));
    let stand = {...D.texte};   // zuletzt gespeichert; D.stand.texte ist der Prüfwert dazu
    const felder = () => {
      form.replaceChildren(...Object.entries(D.textfelder).map(([k, [name, max, pflicht]]) => {
        const lang = max > 100, f = Object.assign(document.createElement(lang ? 'textarea' : 'input'), {name: k, value: D.texte[k], maxLength: max, required: pflicht}); if (lang) f.rows = max > 200 ? 3 : 2;
        f.addEventListener('input', () => { D.texte[k] = f.value; beispiel(); }); return feld(name, f);
      }));
      const senden = knopf('primary', '', 'Speichern'), weg = knopf('secondary', '', 'Auf Vorschlag zurücksetzen', async e => { try { const j = await aendern('texte_vorschlag', {stand: D.stand.texte}, e.currentTarget); stand = {...D.texte}; felder(); PH.meldung(j.message, true, form); } catch (x) { fehler(x, form); } });
      senden.type = 'submit'; weg.dataset.frage = 'Alle Texte zurücksetzen?'; form.append(el('div', 'actions', senden, weg)); beispiel();
    };
    ungespeichert.texte = () => JSON.stringify(stand) !== JSON.stringify(D.texte);
    form.addEventListener('submit', async e => { e.preventDefault(); try { const j = await aendern('texte', {texte: D.texte, stand: D.stand.texte}, form.querySelector('[type=submit]')); stand = {...D.texte}; PH.meldung(j.message, true, form); } catch (x) { fehler(x, form); } });
    ort.append(form, rechts); felder();
  };

  // ---- Vorschau ----
  const vorschau = () => {
    ort.className = 'lp-drei';
    const wer = {alter: 40, geschlecht: 'w', versicherung: 'kasse', anlass: ''}; let ids = [], lauf = 0, mehrOffen = false;
    const links = el('div', 'lp-links'), mitte = el('div', 'lp-mitte'), rechts = el('div', 'lp-rechts'); ort.append(links, mitte, rechts); rechts.setAttribute('aria-live', 'polite');
    const blasen = (titel, name, werte) => {
      const g = el('fieldset', 'lp-blasen', el('legend', '', titel));
      Object.entries(werte).forEach(([w, text]) => { const r = eingabe(name, w, {type: 'radio', checked: wer[name] === w}); r.addEventListener('change', () => { wer[name] = w; holen(); }); g.append(el('label', 'vg-chip', r, text)); });
      return g;
    };
    const alter = eingabe('alter', wer.alter, {type: 'number', min: 0, max: 120}); alter.addEventListener('input', () => {
      if (alter.checkValidity()) { alter.removeAttribute('aria-invalid'); wer.alter = alter.value; holen(); return; }
      lauf++; alter.setAttribute('aria-invalid', 'true'); rechts.replaceChildren(); mitte.replaceChildren(el('p', 'lp-warnung', 'Das Alter liegt zwischen 0 und 120 Jahren.')); mitte.firstChild.setAttribute('role', 'alert');
    });
    const anlass = document.createElement('select'); anlass.name = 'anlass';
    const offen = D.anlaesse.filter(a => a.an && (a.frei || a.pakete.some(id => D.pakete.some(p => p.id === id && p.aktiv && p.preis !== null))));
    anlass.append(...offen.map(a => new Option(a.name, a.id)), new Option('alle Pakete zeigen', '')); wer.anlass = anlass.value;
    anlass.addEventListener('change', () => { wer.anlass = anlass.value; ids = []; mehrOffen = false; holen(); });
    links.append(el('h3', '', 'Patient'), feld('Wofür ist die Blutabnahme?', anlass), feld('Alter in Jahren', alter, 'lp-kurz'), blasen('Geschlecht', 'geschlecht', {w: 'weiblich', m: 'männlich', d: 'divers'}), blasen('Versicherung', 'versicherung', D.versicherungen));
    const zeile = (text, betrag, klasse) => el('div', 'lp-zeile2' + (klasse ? ' ' + klasse : ''), el('span', '', text), el('span', 'lp-preis', betrag));
    const holen = async () => {
      if (!alter.checkValidity()) return;
      const n = ++lauf; let j;
      try { j = await api('labor', {was: 'auswahl', ids, ...wer, alter: String(wer.alter)}); } catch (e) { if (n === lauf) fehler(e, links); return; }
      if (n !== lauf) return;
      ids = j.pakete.filter(p => p.gewaehlt).map(p => p.id);
      const tippen = id => { ids = id === null ? [] : ids.includes(id) ? ids.filter(x => x !== id) : [...ids, id]; holen(); };
      const fokus = document.activeElement && document.activeElement.dataset ? document.activeElement.dataset.id : '';
      mitte.replaceChildren(j.angebot ? patientAuswahl(j.pakete, tippen, {offen: mehrOffen || j.pakete.some(p => p.weitere && p.gewaehlt), auf: () => { mehrOffen = true; holen(); }}, j.vorab)
        : el('div', 'lp-handy', el('p', 'muted leerstand', 'Bei diesem Anlass gibt es kein Angebot.'), el('p', 'lp-klein lp-beschwerden', D.texte.beschwerden)));
      if (j.frei) mitte.append(el('p', 'lp-klein', 'Danach darf der Patient einen anderen Wert nennen.')); if (fokus) { const k = mitte.querySelector('[data-id="' + fokus + '"]'); if (k) k.focus(); }
      const o = [el('h3', '', 'Ihr Wunsch')];
      if (!ids.length) o.push(el('p', 'muted leerstand', 'Keine zusätzlichen Werte. Pakete antippen, dann steht hier die Summe.'));
      const praxis = j.pakete.filter(p => p.gewaehlt && p.rechnung === 'praxis'), labor = j.labor;
      if (praxis.length || j.dazu.length) {
        o.push(el('p', 'lp-gruppe', D.texte.titel_praxis), ...praxis.map(p => zeile(p.name, euro(p.preis_cents))));
        if (j.abzug_cents) o.push(zeile(j.doppelt ? 'Doppelte Werte zählen einmal' + (j.hoechstwert ? ', Höchstwert' : '') : 'Höchstwert der GOÄ', '−\u00a0' + euro(j.abzug_cents), 'lp-klein'));
        o.push(...j.dazu.map(d => zeile(d.label + ' (GOÄ ' + d.goae_code + ')', euro(d.price_cents))), zeile('Zusammen', euro(j.summe_cents), 'lp-summe'),
          el('p', 'lp-klein', 'Im Vertrag am Pad steht jede Leistung mit Ziffer und Betrag.'));
      }
      if (labor.length) o.push(el('p', 'lp-gruppe', D.texte.titel_labor), ...labor.map(p => zeile(p.name, p.preis_cents ? 'ca. ' + euro(p.preis_cents) : 'schon enthalten')),
        labor.some(p => p.doppelt && !p.fest) ? el('p', 'lp-klein', 'Doppelte Werte zählen einmal.') : '', labor.some(p => p.doppelt && p.fest) ? el('p', 'lp-klein', 'Ein Wert steckt auch in einem anderen Paket. Der eingetragene Preis bleibt gleich.') : '', el('p', 'lp-klein', D.texte.laborhinweis));
      if (j.positionen.length) {
        const t = el('details', 'how', el('summary', '', 'Rechnung im Einzelnen (nur für die Praxis)')), u = el('div');
        j.positionen.forEach(p => u.append(zeile(p.label + ' · ' + p.goae_code + ' · ' + p.factor.replace('.', ',') + '-fach', euro(p.price_cents), 'lp-klein'))); t.append(u); t.open = !!rechts.querySelector('details[open]'); o.push(t);
      }
      rechts.replaceChildren(...o);
    };
    holen();
  };

  document.addEventListener('DOMContentLoaded', () => ({pakete, anlaesse, texte, vorschau})[seite]());
})();
