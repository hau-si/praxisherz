// Kasse: Rückfrage bei Geld (Entwurf B, Wahl des Nutzers 02.12.2026): Unter der Zeile bzw. dem Knopf klappt ein Feld auf mit
// Überschrift, Zusammenfassung (Patient, Betrag, Folge) und zwei Textknöpfen. Kein Browser-Fenster.
// ksRueckfrage(anker, {titel, zeilen: [[Bezeichnung, Wert], …], ja, rot, grund}) → Promise mit {grund} bei „Ja“, sonst null.
// Mit datum: {text, wert, min, max} (JJJJ-MM-TT) zusätzlich ein Datumsfeld → {grund, datum}; außerhalb der Grenzen bleibt die Rückfrage offen.
// Mit wahl: [[wert, Text], …] statt „Ja“ ein Knopf je Möglichkeit → {wahl: wert}.
window.ksRueckfrage = (anker, opt) => new Promise((fertig) => {
  document.querySelectorAll('.ks-frage, .ks-frage-zeile').forEach((alt) => { if (alt.ksZu) alt.ksZu(); else alt.remove(); });
  const feld = document.createElement('div');
  feld.className = 'ks-frage' + (opt.rot ? ' rot' : ''); feld.setAttribute('role', 'group'); feld.setAttribute('aria-label', opt.titel);
  const titel = document.createElement('strong'); titel.textContent = opt.titel; feld.append(titel);
  const liste = document.createElement('dl');
  (opt.zeilen || []).forEach(([name, wert]) => {
    if (wert === undefined || wert === null || wert === '') return;
    const dt = document.createElement('dt'), dd = document.createElement('dd'); dt.textContent = name; dd.textContent = wert; liste.append(dt, dd);
  });
  if (liste.children.length) feld.append(liste);
  let grund = null;
  if (opt.grund) {
    grund = document.createElement('input'); grund.maxLength = 200; grund.placeholder = 'Grund (freiwillig)'; grund.setAttribute('aria-label', 'Grund (freiwillig)'); feld.append(grund);
  }
  let datum = null;
  if (opt.datum) {
    const zeile = document.createElement('label'); zeile.className = 'ks-frage-datum'; zeile.textContent = opt.datum.text;
    datum = Object.assign(document.createElement('input'), {type: 'date', required: true, min: opt.datum.min, max: opt.datum.max, value: opt.datum.wert}); zeile.append(datum); feld.append(zeile);
  }
  const knoepfe = document.createElement('p'); knoepfe.className = 'ks-frage-knoepfe';
  const ja = document.createElement('button'); ja.type = 'button'; ja.className = opt.rot ? 'danger' : 'primary'; ja.textContent = opt.ja || 'Ja';
  const nein = document.createElement('button'); nein.type = 'button'; nein.className = 'secondary'; nein.textContent = 'Abbrechen';
  const auswahl = (opt.wahl || []).map(([wert, text]) => {
    const k = document.createElement('button'); k.type = 'button'; k.className = 'secondary'; k.textContent = text; k.onclick = () => zu({wahl: wert}); return k;
  });
  if (auswahl.length === 1) auswahl[0].className = 'primary';
  if (auswahl.length) nein.className = 'text-button';
  knoepfe.append(...(auswahl.length ? auswahl : [ja]), nein); feld.append(knoepfe);
  let huelle = feld;
  if (anker && anker.tagName === 'TR') {   // in Tabellen: eigene Zeile über die ganze Breite
    huelle = document.createElement('tr'); huelle.className = 'ks-frage-zeile';
    const zelle = document.createElement('td'); zelle.colSpan = anker.children.length || 1; zelle.append(feld); huelle.append(zelle);
  }
  const zu = (ergebnis) => { huelle.remove(); document.removeEventListener('keydown', taste); fertig(ergebnis); };
  const taste = (e) => { if (e.key === 'Escape') zu(null); };
  huelle.ksZu = () => zu(null);
  ja.onclick = () => { if (!datum || datum.reportValidity()) zu({grund: grund ? grund.value.slice(0, 200) : '', ...(datum ? {datum: datum.value} : {})}); };
  nein.onclick = () => zu(null);
  document.addEventListener('keydown', taste);
  if (anker && anker.parentNode) anker.insertAdjacentElement('afterend', huelle); else document.body.append(huelle);
  if (feld.scrollIntoView) feld.scrollIntoView({block: 'nearest'});
  (grund || nein).focus();
});

// „Geld ist da“ an einer offenen Überweisung (Vorgänge und Startseite): eine Rückfrage, der Tag des Eingangs ist mit heute vorbelegt. → JJJJ-MM-TT oder ''.
window.ksGeldIstDa = async (anker, {nummer, patient, betrag, rechnungstag, heute}) => (await window.ksRueckfrage(anker, {titel: 'Geld für Rechnung ' + nummer + ' ist da?', ja: 'Ja, Geld ist da',
  zeilen: [['Patient', patient], ['Betrag', betrag], ['Folge', 'Die Rechnung gilt als bezahlt; die Zahlung kommt in die Buchhaltung und, wenn möglich, in die Akte.']],
  datum: {text: 'Eingegangen am', wert: heute, min: rechnungstag, max: heute}}))?.datum || '';

// Storno mit Grund: gleiche Rückfrage in Kassenansicht, Startseite und Vorgängen, für eigene (IGeL) und T2med-Rechnungen. → {grund} oder null.
window.ksStornoFrage = (anker, {nummer, patient, betrag, art, offen, t2med}) => window.ksRueckfrage(anker, {titel: 'Rechnung ' + nummer + ' stornieren?', rot: true, ja: 'Ja, stornieren', grund: true,
  zeilen: [['Patient', patient], ['Betrag', betrag], ['Folge', 'Es entsteht eine Stornorechnung mit eigener Nummer. ' + (offen ? 'Bezahlt ist noch nichts; der Patient braucht nicht mehr zu überweisen.' : window.ksRueckzahlung(art))
    + (t2med ? ' Die T2med-Rechnung wird wieder offen.' : '')]]});
window.ksRueckzahlung = art => ({card: 'Die Kartenzahlung wird nicht von selbst erstattet (Rückzahlung am Terminal oder im SumUp-Konto).', cash: 'Bitte dem Patienten das Bargeld zurückgeben.'}[art] || 'Eine Rückzahlung bitte selbst überweisen.');

// Verschicken mit „Rückgängig“ (Wunsch des Nutzers 22. und 23.12.2026: ein Klick, zehn Sekunden zurücknehmbar, dabei weiterarbeiten). Die Kasse schickt
// E-Mail und Brief ohne Ausgang direkt hinaus, deshalb warten die Aufträge im Browser – in der Startseite, wenn die Kassenansicht darin eingebettet ist
// (sie darf derweil eine andere Rechnung zeigen), sonst in der Seite selbst. Unten steht je Auftrag eine Zeile „… geht gleich per Post hinaus [Rückgängig (n)]“;
// n = body[data-rueck], 0 = sofort. Erst wenn die ganze Seite verlassen wird, gehen wartende Aufträge gleich hinaus. Jeder läuft genau einmal.
//   ksVerschicken({aktion, daten, posten: [{id, nummer}], was, kopf}) → false, wenn eine der Rechnungen schon wartet. „was“ z. B. „per Post“; kopf = Kopfzeilen der Anfrage.
//   ksVersandStand(id) → '' | 'wartet' | 'laeuft'       ksVersandOhne(id oder Nummer, warum) nimmt eine Rechnung heraus (Storno, Löschen)
//   ksVersandHoeren(fn) → fn({stand: wartet | laeuft | zurueck | ok | fehler, aktion, ids, antwort, text}) in dieser Seite und in der eingebetteten Ansicht
// Bezeichnet werden Aufträge nur mit Rechnungsnummern, nie mit Patientennamen (Zeile, sessionStorage und Cookie).
(() => {
  // Aufträge, deren Ergebnis noch niemand gesehen hat: Endet die Sitzung (Karte abgenommen), lehnt der Server ab, wenn die Seite schon weg ist.
  // Der Vermerk liegt im Tab (sessionStorage), die Antwort des Servers im Cookie ks_rueck_<Kennung> (json-rahmen.php): „ok“ oder „nein“.
  const OFFEN = 'ks-rueck-offen';
  const lesen = () => { try { const l = JSON.parse(sessionStorage.getItem(OFFEN) || '[]'); return Array.isArray(l) ? l : []; } catch { return []; } };
  const schreiben = l => { try { if (l.length) sessionStorage.setItem(OFFEN, JSON.stringify(l)); else sessionStorage.removeItem(OFFEN); } catch { /* ohne sessionStorage */ } };
  const stand = id => (document.cookie.split('; ').find(c => c.startsWith('ks_rueck_' + id + '=')) || '').split('=')[1] || '';
  /** Ergebnis gesehen. Nach einem Fehler erst kurz später: Endet die Sitzung, springt die Seite gleich zur Anmeldung und niemand hat ihn gelesen. */
  const gesehen = (id, ok = true) => {
    if (!ok) { setTimeout(() => gesehen(id), 5000); return; }
    schreiben(lesen().filter(o => o.id !== id));
    document.cookie = 'ks_rueck_' + id + '=; path=' + (document.body.dataset.base || '/') + '; max-age=0; samesite=strict';
  };
  /** Beim Laden einer Seite: meldet Aufträge der vorigen Seite, die der Server abgelehnt oder nach der Frist nicht bestätigt hat. */
  window.ksRueckPruefen = melden => {
    const ids = lesen().map(o => o.id);
    const runde = () => {
      const offen = lesen().filter(o => ids.includes(o.id)), fehlt = [];
      let nochmal = false;
      for (const o of offen) {
        const s = stand(o.id);
        if (s !== 'ok' && s !== 'nein' && Date.now() - o.zeit < o.frist * 1000) { nochmal = true; continue; }
        if (s !== 'ok') fehlt.push(o);
        gesehen(o.id);
      }
      if (fehlt.length) {
        const uhr = o => new Date(o.zeit).toLocaleTimeString('de-DE', {hour: '2-digit', minute: '2-digit'});
        melden('Versand nicht bestätigt: ' + fehlt.map(o => o.was + ' (' + uhr(o) + ' Uhr)').join(', ') + '. Bitte nachsehen und bei Bedarf noch einmal versenden.');
      }
      if (nochmal) setTimeout(runde, 1000);
    };
    runde();
  };

  // Eingebettete Kassenansicht: Die Aufträge gehören der Startseite. Hinüber geht nur eine Kopie der Angaben, damit nichts an dieser Ansicht hängt.
  let oben = null;
  try { if (window.parent !== window && window.parent.ksVerschicken) oben = window.parent; } catch { /* fremder Rahmen */ }
  if (oben) {
    window.ksVerschicken = auftrag => oben.ksVerschicken(JSON.stringify(auftrag));
    window.ksVersandStand = id => oben.ksVersandStand(id);
    window.ksVersandOhne = (wen, warum) => oben.ksVersandOhne(wen, warum);
    window.ksVersandHoeren = fn => window.addEventListener('message', e => { if (e.source === oben && e.origin === location.origin && e.data?.typ === 'ks-versand') fn(e.data); });
    return;
  }

  const auftraege = [];   // {aktion, daten, posten, was, kopf, stand, beginn, ende, zeile, satz, knopf, zahl}
  const hoerer = [];
  window.ksVersandHoeren = fn => { hoerer.push(fn); };
  const melden = (a, zustand, mehr = {}) => {
    const d = {typ: 'ks-versand', stand: zustand, aktion: a.aktion, ids: a.posten.map(p => p.id), ...mehr};
    hoerer.forEach(fn => fn(d));
    document.querySelectorAll('iframe').forEach(f => { try { f.contentWindow.postMessage(d, location.origin); } catch { /* Ansicht lädt noch */ } });
  };
  window.ksVersandStand = id => auftraege.find(a => a.posten.some(p => p.id === id))?.stand || '';

  let liste = null, uhr = null;
  /** Die Zeilen bekommen unten eigenen Platz (rahmen.css, --ks-rueck): Sie verdecken keine Knöpfe. */
  const platz = () => {
    if (liste && !liste.children.length) { liste.remove(); liste = null; }
    document.documentElement.style.setProperty('--ks-rueck', liste ? Math.ceil(liste.getBoundingClientRect().height) + 12 + 'px' : '0px');
  };
  window.addEventListener('resize', platz);
  const zeile = (text, klasse = '') => {
    if (!liste) {
      liste = document.createElement('div'); liste.className = 'ks-rueck-liste'; liste.setAttribute('role', 'region'); liste.setAttribute('aria-label', 'Versand');
      document.body.append(liste);
    }
    const z = document.createElement('div'), satz = document.createElement('span');
    z.className = 'ks-rueck' + klasse; z.setAttribute('role', klasse === ' fehler' ? 'alert' : 'status'); satz.textContent = text; z.append(satz);
    liste.append(z);
    return [z, satz];
  };
  const ergebnisse = [];   // Zeilen mit einem Ergebnis: {ids, weg}
  /** Ergebnis als eigene Zeile: Ein Fehler bleibt stehen, bis ihn jemand schließt; sonst verschwindet sie von selbst. */
  const ergebnis = (ids, text, fehler, dauer = 8000) => {
    const [z] = zeile(text.replace(/\s*\(HTTP \d{3}\)/g, ''), fehler ? ' fehler' : ' fertig');
    const zu = document.createElement('button'), weg = () => { z.remove(); platz(); };
    zu.type = 'button'; zu.className = 'ks-m-zu'; zu.setAttribute('aria-label', 'Meldung schließen'); zu.textContent = '×'; zu.onclick = weg; z.append(zu);
    if (!fehler) setTimeout(weg, dauer);
    ergebnisse.push({ids, weg});
    platz();
  };
  const beleg = a => a.aktion === 'receipt_email';
  /** „Rechnung 12“, „Zahlungsbeleg zu Rechnung 12“ oder „3 Rechnungen“. */
  const name = a => (a.posten.length > 1 ? a.posten.length + ' Rechnungen' : (beleg(a) ? 'Zahlungsbeleg zu ' : '') + 'Rechnung ' + a.posten[0].nummer);
  const beschriften = a => {
    a.satz.textContent = a.stand === 'laeuft' ? name(a) + (a.posten.length > 1 ? ' werden verschickt …' : ' wird verschickt …')
      : name(a) + (a.posten.length > 1 ? ' gehen gleich hinaus' : ' geht gleich ' + (a.was ? a.was + ' ' : '') + 'hinaus');
  };
  const ticken = () => {
    for (const a of auftraege.filter(x => x.stand === 'wartet')) {
      const rest = Math.ceil((a.ende - Date.now()) / 1000);
      if (rest <= 0) los(a); else a.zahl.textContent = '\u00a0(' + rest + ')';
    }
    if (!auftraege.some(a => a.stand === 'wartet')) { clearInterval(uhr); uhr = null; }
  };
  const heraus = a => { const i = auftraege.indexOf(a); if (i >= 0) auftraege.splice(i, 1); a.zeile.remove(); };
  /** Jetzt verschicken (Zeit abgelaufen oder die Seite geht zu). keepalive bringt die Anfrage auch dann noch hinaus. */
  async function los(a) {
    if (a.stand !== 'wartet') return;
    if (Date.now() > a.ende + 90000) {   // Ruhezustand des PCs: Was inzwischen geschah, weiß hier niemand – der Server rechnet höchstens zwei Minuten zurück (App::seit)
      heraus(a); ergebnis(a.posten.map(p => p.id), 'Problem beim Verschicken, ' + name(a) + ': Der PC war zwischendurch im Ruhezustand. Es wurde nichts verschickt. Bitte prüfen und noch einmal verschicken.', true);
      melden(a, 'zurueck');
      return;
    }
    a.stand = 'laeuft'; a.knopf.remove(); beschriften(a); platz();
    const id = Array.from(crypto.getRandomValues(new Uint8Array(8)), b => b.toString(16).padStart(2, '0')).join('');
    const frist = 30 + 5 * a.posten.length, daten = {...a.daten, wartete: Math.max(0, Math.floor((Date.now() - a.beginn) / 1000))};
    if (a.aktion === 'versand_senden') daten.ids = a.posten.map(p => p.id);
    schreiben([...lesen(), {id, was: a.posten.length > 1 ? 'Sammelversand mit ' + name(a) : name(a) + (a.was ? ' ' + a.was : ''), zeit: Date.now(), frist}]);
    const abbruch = new AbortController(), ende = setTimeout(() => abbruch.abort(), (frist + 45) * 1000);
    let antwort = null, geantwortet = false, fehler = '';
    const anfrage = fetch((document.body.dataset.base || '/') + 'api.php', {method: 'POST', credentials: 'same-origin', cache: 'no-store', keepalive: true, signal: abbruch.signal,
      headers: {...a.kopf, 'Content-Type': 'application/json', 'X-Praxisherz-Rueck': id}, body: JSON.stringify({...daten, action: a.aktion})});
    melden(a, 'laeuft');
    try {
      const r = await anfrage;
      antwort = await r.json(); geantwortet = true;
      if (!r.ok || antwort.error) fehler = antwort.error || 'Der Server hat den Versand abgelehnt.';
      else if (antwort.status === 'unknown' || antwort.fehler > 0) fehler = antwort.message || 'Der Versand ist nicht bestätigt.';
    } catch {   // keine Verbindung oder Anmeldeseite statt Antwort: nie als „verschickt“ zählen
      fehler = 'Nicht bestätigt, ob verschickt wurde. Vielleicht sind Sie nicht mehr angemeldet – bitte die Seite neu laden und nachsehen.';
    } finally { clearTimeout(ende); }
    heraus(a);
    const text = fehler || antwort.message || 'Verschickt.', nennt = a.posten.length > 1 || text.includes(a.posten[0].nummer);
    const ids = a.posten.map(p => p.id);
    if (fehler) ergebnis(ids, 'Problem beim Verschicken, ' + name(a) + (a.was ? ' ' + a.was : '') + ': ' + fehler, true);
    else ergebnis(ids, nennt ? text : name(a) + ': ' + text, false);
    gesehen(id, geantwortet && !fehler);
    melden(a, fehler ? 'fehler' : 'ok', {antwort, text});
  }
  window.ksVerschicken = auftrag => {
    const a = typeof auftrag === 'string' ? JSON.parse(auftrag) : auftrag;
    if (!a.posten.length || a.posten.some(p => window.ksVersandStand(p.id))) return false;   // dieselbe Rechnung nie zweimal, gleich auf welchem Weg
    const sekunden = Math.max(0, Math.min(30, parseInt(document.body.dataset.rueck, 10) || 0));
    for (const e of ergebnisse.splice(0)) if (e.ids.some(id => a.posten.some(p => p.id === id))) e.weg(); else ergebnisse.push(e);   // „Zurückgenommen“ oder ein Fehler zu dieser Rechnung ist überholt
    Object.assign(a, {stand: 'wartet', beginn: Date.now(), ende: Date.now() + sekunden * 1000, knopf: document.createElement('button'), zahl: document.createElement('span')});
    [a.zeile, a.satz] = zeile('');
    a.knopf.type = 'button'; a.knopf.className = 'secondary'; a.zahl.setAttribute('aria-hidden', 'true'); a.zahl.textContent = '\u00a0(' + sekunden + ')';
    a.knopf.append('Rückgängig', a.zahl); a.zeile.append(a.knopf);
    // Der zweite Klick eines Doppelklicks trifft sonst vielleicht schon diesen Knopf.
    a.knopf.onclick = () => { if (Date.now() - a.beginn > 400) zurueck(a, 'Zurückgenommen: ' + name(a) + (a.posten.length > 1 ? ' wurden' : ' wurde') + ' nicht verschickt.'); };
    auftraege.push(a);
    beschriften(a); platz();
    melden(a, 'wartet');
    if (sekunden === 0) los(a); else uhr ??= setInterval(ticken, 250);
    return true;
  };
  const zurueck = (a, text) => {
    if (a.stand !== 'wartet') return;
    heraus(a); ergebnis(a.posten.map(p => p.id), text, false, 5000);
    melden(a, 'zurueck');
  };
  /** Rechnung storniert oder gelöscht, während ihr Versand wartet: Sie geht nicht mehr hinaus. $wen = Kennung oder Rechnungsnummer. */
  window.ksVersandOhne = (wen, warum) => {
    for (const a of auftraege.filter(x => x.stand === 'wartet')) {
      const weg = a.posten.filter(p => p.id === wen || p.nummer === wen);
      if (!weg.length) continue;
      if (weg.length === a.posten.length) { zurueck(a, name(a) + ' ' + warum + ' und wird nicht verschickt.'); continue; }
      a.posten = a.posten.filter(p => !weg.includes(p));
      ergebnis(weg.map(p => p.id), 'Rechnung ' + weg[0].nummer + ' ' + warum + ' und wird nicht verschickt.', false);
      melden({...a, posten: weg}, 'zurueck');
      beschriften(a); platz();
    }
  };
  // beforeunload kommt noch vor der nächsten Seite (und vor dem Abmelden), pagehide auch dann, wenn der Browser das erste auslässt.
  for (const e of ['beforeunload', 'pagehide']) window.addEventListener(e, () => auftraege.filter(a => a.stand === 'wartet').forEach(los));
})();
