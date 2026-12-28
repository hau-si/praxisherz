'use strict';
// Kassenansicht für Zusatzwerte zur Blutabnahme (Aufruf aus dem Kalender, ?labor=…): Vertrag, Blutabnahme, Rechnung und Zahlung eines Termins.
// Beträge und Posten kommen fertig vom Server (Laborauftraege.php), hier wird nichts gerechnet. app.js ruft ksLabor.zeigen nach jedem Laden.
(() => {
  const BASIS = document.body.dataset.base || '/', SIGNATUR = document.body.dataset.signatur || '', KALENDER = document.body.dataset.kalender || '';
  const RUECK = 'ks-labor';      // Kennung für den Rückweg aus Signatur; start.js öffnet den Auftrag damit einmal wieder
  let uhr = 0;

  const el = (tag, klasse = '', ...kinder) => { const e = document.createElement(tag); if (klasse) e.className = klasse; e.append(...kinder); return e; };

  /** werkzeug: {api, sperrend, euro, symbol, rueckfrage, meldung, laden, zahlen, base64url, besuch} aus app.js */
  function zeigen(st, werkzeug) {
    const w = werkzeug, a = st.labor, ort = document.getElementById('labor');
    clearTimeout(uhr);
    document.body.classList.toggle('labor', !!a);
    ort.hidden = !a;
    if (!a) return;
    const fertig = !!a.vertrag, blut = a.abgenommen !== '', zahlt = a.summe_cents > 0, offen = a.zahlung === 'offen', darf = a.gilt && !a.gesperrt && offen;
    const knopf = (klasse, sym, text, tun) => { const b = el('button', klasse, ...(sym ? [w.symbol(sym)] : []), el('span', '', text)); b.type = 'button'; b.addEventListener('click', () => tun(b)); return b; };
    // „Werte ändern“ ist eine eigene Seite; „Blut abgenommen“ steht am Termin in der Tagesliste.
    const kalender = (text, klasse, ziel = 'labor?id=' + a.termin.id) => { const l = el('a', klasse, text); l.href = KALENDER + ziel; l.target = '_top'; return l; };
    const TERMIN = '?tag=' + a.termin.tag + '&id=' + a.termin.id + '#t' + a.termin.id;
    // Wartet die Antwort noch, darf kein zweiter Klick laufen (sperrend); danach zeigt laden() den neuen Stand.
    const tun = arbeit => () => w.sperrend(async () => { await arbeit(); await w.laden(); });

    const kopf = el('div', 'la-kopf', el('h2', '', 'Zusätzliche Laborwerte'), el('p', 'muted', ['Termin am ' + a.termin.text, a.versicherung].filter(Boolean).join(' · ')));
    if (KALENDER && a.gilt) kopf.append(kalender('Werte ändern', 'button secondary la-aendern'));

    const zeilen = el('tbody');
    for (const p of a.posten) zeilen.append(el('tr', '', el('td', 'la-ziffer', p.code), el('td', '', p.name, p.grund ? el('small', '', p.grund) : ''), el('td', 'la-faktor', p.faktor ? p.faktor + '-fach' : ''),
      el('td', 'la-betrag', p.gekappt ? 'im Höchstwert' : w.euro(p.preis_cents))));
    const praxis = el('section', 'la-teil', el('h3', '', 'Rechnung der Praxis'));
    if (a.posten.length) {
      const tabelle = el('table', 'la-tabelle', el('thead', '', el('tr', '', ...['GOÄ', 'Leistung', 'Faktor', 'Betrag'].map((t, i) => el('th', i === 3 ? 'la-betrag' : '', t)))), zeilen,
        el('tfoot', '', (() => { const td = el('td', '', 'Gesamt'); td.colSpan = 3; return el('tr', '', td, el('td', 'la-betrag', w.euro(a.summe_cents))); })()));
      praxis.append(el('div', 'la-rollen', tabelle));
    } else praxis.append(el('p', 'muted', 'Die Praxis berechnet hier nichts.'));
    const labor = el('section', 'la-teil la-labor', el('h3', '', 'Rechnung vom Labor'), el('p', 'muted', 'Diese Werte berechnet das Labor dem Patienten selbst. Sie stehen nie in der Summe der Praxis.'),
      el('ul', '', ...a.laborwerte.map(x => el('li', '', el('span', '', x.name), el('span', '', x.schon ? 'schon enthalten' : x.preis_cents === null ? 'Preis nennt das Labor' : 'etwa ' + w.euro(x.preis_cents))))));
    labor.hidden = !a.laborwerte.length;

    const hinweise = el('div', 'la-hinweise', ...a.hinweise.map(t => el('p', 'la-hinweis', t)), ...(a.neu_noetig && offen ? [el('p', 'la-hinweis', 'Seit der Unterschrift wurde etwas geändert. Es braucht eine neue Unterschrift.')] : []),
      ...(a.hindernis ? [el('p', 'la-hinweis rot', a.hindernis, ...(KALENDER && a.gilt ? [' ', a.gesperrt ? kalender('Zum Termin', '', TERMIN) : kalender('Werte ändern', '')] : []))] : []));

    const schritte = el('ol', 'la-schritte');
    const schritt = (titel, stand, art, jetzt, ...kinder) => {
      const li = el('li', art + (jetzt ? ' jetzt' : ''), el('div', 'la-schritt-kopf', el('strong', '', titel), el('span', 'tag ' + (art === 'ok' ? 'ok' : 'offen'), stand)), ...kinder);
      if (jetzt) li.setAttribute('aria-current', 'step');
      schritte.append(li);
    };
    // 1. Vertrag
    const vertrag = [];
    if (fertig) {
      vertrag.push(el('p', 'muted', a.vertrag.papier ? 'Auf Papier, vermerkt von ' + a.vertrag.papier + ' am ' + a.vertrag.am + ' Uhr.' : 'Am Pad am ' + a.vertrag.am + ' Uhr.'));
      if (a.vertrag.papier && darf) vertrag.push(knopf('text-button', '', 'Vermerk zurücknehmen', tun(() => w.api('labor_papier', {fassung: a.fassung, weg: true}))));
    } else if (!SIGNATUR) vertrag.push(el('p', 'la-hinweis', 'Für den Vertrag fehlt das Modul Signatur. Ohne Unterschrift werden die Zusatzwerte nicht angefordert und nicht berechnet.'));
    else if (darf && !a.hindernis) {
      vertrag.push(el('div', 'actions', knopf('primary mit-icon', 'unterschrift', 'Vertrag ans Pad', () => w.sperrend(() => unterschrift(st, a, w))),
        knopf('secondary', '', 'Auf Papier unterschrieben', async b => {
          const ja = await w.rueckfrage(b, {titel: 'Vertrag auf Papier unterschrieben?', ja: 'Ja, liegt vor', zeilen: [['Patient', st.patient.name], ['Betrag auf dem Papier', w.euro(a.summe_cents)], ['Folge', 'Ihr Name und die Uhrzeit werden vermerkt.']]});
          if (ja) await tun(() => w.api('labor_papier', {fassung: a.fassung, angebot: a.angebot}))();
        })), el('p', 'muted', 'Ohne Unterschrift werden die Zusatzwerte nicht angefordert.'));
    }
    schritt('1. Vertrag unterschreiben', fertig ? 'unterschrieben' : 'offen', fertig ? 'ok' : '', darf && !fertig, ...vertrag);
    // 2. Blut abgenommen (hakt der Kalender ab)
    schritt('2. Blut abgenommen', blut ? a.abgenommen + ' Uhr' : 'offen', blut ? 'ok' : '', darf && fertig && !blut, ...(blut || !darf || !KALENDER ? [] : [el('p', 'muted', 'Haken Sie die Blutabnahme am Termin ab. '), kalender('Zum Termin', 'button secondary', TERMIN)]));
    // 3. Rechnung und Zahlung
    const zahlung = [];
    if (darf && zahlt) {
      const bereit = fertig && blut;
      const zahl = (art, klasse, sym, text) => { const b = knopf(klasse + ' mit-icon', sym, text, async k => {
        if (art === 'cash' && !await w.rueckfrage(k, {titel: w.euro(a.summe_cents) + ' bar erhalten?', ja: 'Ja, bar erhalten', zeilen: [['Patient', st.patient.name], ['Folge', 'Die Zahlung wird als bezahlt erfasst.']]})) return;
        await w.sperrend(() => w.zahlen(art, a.fassung));
      }); b.disabled = !bereit || (art === 'card' ? !!st.reader_payment : !st.local_receipts); return b; };
      zahlung.push(el('div', 'la-zahlen', zahl('card', 'primary', 'karte', w.euro(a.summe_cents) + ' mit Karte'), zahl('cash', 'secondary', 'bar', 'Bar'), ...(st.bank_ready ? [zahl('transfer', 'secondary', 'drucker', 'Rechnung drucken')] : [])));
      if (!bereit) zahlung.push(el('p', 'muted', !fertig ? 'Erst nach der Unterschrift.' : 'Erst nach der Blutabnahme.'));
      else if (!st.bank_ready) zahlung.push(el('p', 'muted', 'Für „Rechnung drucken“ fehlen die Kontodaten (Einrichtung → Praxisdaten → Konto).'));
    } else if (!zahlt && a.gilt && !a.gesperrt) zahlung.push(el('p', 'muted', 'An der Kasse ist nichts zu bezahlen. Die Rechnung kommt vom Labor.'));
    const standText = {bezahlt: 'bezahlt', rechnung: 'Rechnung offen', laeuft: 'Karte läuft'}[a.zahlung] || (zahlt ? 'offen' : 'entfällt');
    schritt('3. Rechnung und Zahlung', standText, a.zahlung !== 'offen' || !zahlt ? 'ok' : '', darf && fertig && blut && zahlt, ...zahlung);

    ort.replaceChildren(kopf, hinweise, el('div', 'la-spalten', el('div', '', praxis, labor), schritte));
    // Kommt die Unterschrift an einem anderen Platz oder hakt jemand die Blutabnahme ab, zieht die Seite nach.
    if (offen && a.gilt && !(fertig && blut && !a.gesperrt)) uhr = setTimeout(async () => {
      if (document.querySelector('.ks-frage') || document.hidden) { zeigen(st, werkzeug); return; }
      const neu = await w.api('state', {}, true).catch(() => null);
      if (neu?.labor && JSON.stringify(neu.labor) !== JSON.stringify(a)) await w.laden().catch(() => {}); else zeigen(st, werkzeug);
    }, 10000);
  }

  /** Vertrag an Signatur geben: Patient und Posten im Fragment der Adresse, das kein Server sieht. Nach der Unterschrift geht es hierher zurück. */
  async function unterschrift(st, a, w) {
    const v = await w.api('labor_vertrag', {fassung: a.fassung}), k = await w.api('patient_kontakt').catch(() => ({})), p = v.patient;
    const paket = {
      patient: st.patient.name, geburtsdatum: p.geburtsdatum, vorname: p.vorname, nachname: p.nachname, geschlecht: k.geschlecht || {m: 'male', w: 'female'}[p.geschlecht] || '', telefon: k.telefon || '', email: k.email || '', adresse: k.adresse || '',
      ref: w.besuch(), zurueck: BASIS, t2med: !!st.t2med, nummer: String(v.nummer || ''),
      leistungen: v.posten.map(x => ({code: x.code, label: x.name + (x.faktor ? ' (' + x.faktor + '-fach)' : ''), cent: x.preis_cents})),
      labor: {id: v.id, werte: v.laborwerte.map(x => ({name: x.name, preis: x.schon ? 0 : x.preis_cents}))},
    };
    const kodiert = w.base64url(JSON.stringify(paket));
    if (kodiert.length > 12000) throw new Error('Die Liste ist für die Übergabe zu lang. Bitte weniger Werte wählen.');
    await w.api('signatur_offen').catch(() => { /* ohne T2med legt Signatur das PDF nur bei sich ab */ });
    try { sessionStorage.setItem(RUECK, JSON.stringify({kennung: a.kennung, zeit: Date.now()})); } catch { /* ohne sessionStorage */ }
    (window.top || window).location.href = SIGNATUR + '#uebergabe=' + kodiert;
  }

  window.ksLabor = {zeigen};
})();
