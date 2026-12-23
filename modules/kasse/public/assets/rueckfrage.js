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
    grund = document.createElement('input'); grund.maxLength = 200; grund.placeholder = 'Grund (optional)'; grund.setAttribute('aria-label', 'Grund (optional)'); feld.append(grund);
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

// „Rückgängig“ nach dem Verschicken (Wunsch des Nutzers 22.12.2026): Die Kasse schickt E-Mail und Brief ohne Ausgang direkt hinaus, deshalb wartet
// der Auftrag hier im Browser. Unter dem Anker (ohne Anker unten am Bildrand) steht n Sekunden „… [Rückgängig (n)]“, erst dann läuft senden(false).
// ksRueck(anker, {text, senden}) → Promise mit dem Ergebnis von senden() oder null, wenn zurückgenommen wurde. n = body[data-rueck], 0 = sofort.
// Verlässt jemand vorher die Ansicht, geht der Auftrag gleich hinaus: senden(true) muss dann ohne Umweg ksRueckHolen() aufrufen. Er läuft immer genau einmal.
// opt.was („Rechnung 12 per Post“, ohne Patientennamen) nennt den Auftrag, falls ihn niemand mehr bestätigt sieht (ksRueckPruefen), opt.frist die Sekunden bis dahin.
(() => {
  let wartend = null;   // sendet den gerade wartenden Auftrag sofort
  let kennung = '';     // nur während senden() aufgerufen wird
  // Aufträge, deren Ergebnis noch niemand gesehen hat: Endet die Sitzung (Karte abgenommen), lehnt der Server ab, wenn die Seite schon weg ist.
  // Der Vermerk liegt im Tab (sessionStorage), die Antwort des Servers im Cookie ks_rueck_<Kennung> (json-rahmen.php): „ok“ oder „nein“.
  const OFFEN = 'ks-rueck-offen';
  const lesen = () => { try { const l = JSON.parse(sessionStorage.getItem(OFFEN) || '[]'); return Array.isArray(l) ? l : []; } catch { return []; } };
  const schreiben = l => { try { if (l.length) sessionStorage.setItem(OFFEN, JSON.stringify(l)); else sessionStorage.removeItem(OFFEN); } catch { /* ohne sessionStorage */ } };
  const stand = id => (document.cookie.split('; ').find(c => c.startsWith('ks_rueck_' + id + '=')) || '').split('=')[1] || '';
  /** Ergebnis gesehen. Nach einem Fehler erst kurz später: Endet die Sitzung, springt die Seite gleich zur Anmeldung und niemand hat ihn gelesen. */
  window.ksRueckGesehen = (id, ok = true) => {
    if (!id) return;
    if (!ok) { setTimeout(() => window.ksRueckGesehen(id), 5000); return; }
    schreiben(lesen().filter(o => o.id !== id));
    document.cookie = 'ks_rueck_' + id + '=; path=' + (document.body.dataset.base || '/') + '; max-age=0; samesite=strict';
  };
  /** Kopfzeile für die Anfrage, die senden() stellt. */
  window.ksRueckKopf = () => (kennung ? {'X-Praxisherz-Rueck': kennung} : {});
  const abschicken = (opt, verlassen) => {
    const id = Array.from(crypto.getRandomValues(new Uint8Array(8)), b => b.toString(16).padStart(2, '0')).join('');
    schreiben([...lesen(), {id, was: opt.was || 'Versand an Patienten', zeit: Date.now(), frist: opt.frist || 30}]);
    kennung = id;
    let lauf;
    try { lauf = Promise.resolve(opt.senden(verlassen)); } finally { kennung = ''; }
    lauf.then(() => window.ksRueckGesehen(id), () => window.ksRueckGesehen(id, false));
    return lauf;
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
        window.ksRueckGesehen(o.id);
      }
      if (fehlt.length) {
        const uhr = o => new Date(o.zeit).toLocaleTimeString('de-DE', {hour: '2-digit', minute: '2-digit'});
        melden('Versand nicht bestätigt: ' + fehlt.map(o => o.was + ' (' + uhr(o) + ' Uhr)').join(', ') + '. Bitte nachsehen und bei Bedarf noch einmal versenden.');
      }
      if (nochmal) setTimeout(runde, 1000);
    };
    runde();
  };
  window.ksRueck = (anker, opt) => new Promise((fertig, fehler) => {
    if (wartend) wartend(false);   // höchstens eine Leiste: Ein neuer Auftrag schickt den vorigen los
    let rest = Math.max(0, Math.min(30, parseInt(document.body.dataset.rueck, 10) || 0));
    if (rest === 0) { Promise.resolve(opt.senden(false)).then(fertig, fehler); return; }
    const leiste = document.createElement('div'), satz = document.createElement('span'), knopf = document.createElement('button'), zahl = document.createElement('span');
    leiste.className = 'ks-rueck' + (anker ? '' : ' unten'); leiste.setAttribute('role', 'status');
    satz.textContent = opt.text || 'Wird gleich verschickt.';
    knopf.type = 'button'; knopf.className = 'secondary'; zahl.setAttribute('aria-hidden', 'true');
    knopf.append('Rückgängig', zahl); leiste.append(satz, knopf);
    const beginn = Date.now(), ende = beginn + rest * 1000;
    const zeigen = () => { zahl.textContent = ' (' + rest + ')'; };
    let offen = true;
    const zu = () => {
      if (!offen) return false;
      offen = false; wartend = null;
      clearInterval(uhr); leiste.remove();
      window.removeEventListener('beforeunload', weg); window.removeEventListener('pagehide', weg);
      return true;
    };
    const los = verlassen => { if (zu()) abschicken(opt, verlassen).then(fertig, fehler); };
    const weg = () => los(true);
    const uhr = setInterval(() => {
      rest = Math.ceil((ende - Date.now()) / 1000);
      if (rest <= 0) { los(false); return; }
      zeigen();
      // Stelle ausgeblendet oder neu gezeichnet (Reiter „IGeL“, Liste am Handy): „Rückgängig“ bleibt unten am Bildrand erreichbar.
      if (leiste.getClientRects().length === 0 && !leiste.classList.contains('unten')) { leiste.classList.add('unten'); document.body.append(leiste); }
    }, 250);
    // Der zweite Klick eines Doppelklicks auf „Ja“ trifft sonst schon diesen Knopf.
    knopf.onclick = () => { if (Date.now() - beginn > 400 && zu()) fertig(null); };
    // beforeunload kommt noch vor der nächsten Seite (und vor dem Abmelden), pagehide auch dann, wenn der Browser das erste auslässt.
    window.addEventListener('beforeunload', weg); window.addEventListener('pagehide', weg);
    wartend = los;
    zeigen();
    if (anker && anker.parentNode) anker.insertAdjacentElement('afterend', leiste); else document.body.append(leiste);
    if (anker && leiste.scrollIntoView) leiste.scrollIntoView({block: 'nearest'});
    knopf.focus({preventScroll: true});
  });
  /** Ansicht wird nur ausgeblendet (Startseite): wie Verlassen, damit das Ergebnis dort steht. */
  window.ksRueckLos = () => { if (wartend) wartend(true); };
  // Beim Verlassen: Die Startseite (window.ksHolen) übernimmt den Auftrag der eingebetteten Ansicht und zeigt das Ergebnis; geht auch sie zu, bringt keepalive ihn hinaus.
  window.ksRueckHolen = (adresse, angaben) => {
    const mit = {...angaben, keepalive: true};
    let oben = null;
    try { if (window.parent !== window && window.parent.ksHolen && !window.parent.ksGehtZu) oben = window.parent.ksHolen; } catch { /* fremder Rahmen */ }
    return oben ? oben(adresse, mit) : fetch(adresse, mit);
  };
})();
