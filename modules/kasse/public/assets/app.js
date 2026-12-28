'use strict';
// Kassenansicht der Kasse (seiten/index.php): Patient aus T2med oder freie Eingabe, offene T2med-Rechnungen, IGeL-Leistungen,
// Zahlung per Karte (SumUp-Terminal), bar oder Überweisung, danach Beleg, Druck, E-Mail und Akteneintrag.
// Alle Daten kommen von api.php; der Betrag wird immer auf dem Server berechnet, hier nur zur Anzeige.
//
// Aufbau: Grundlagen (Zustand, Meldung, Server) → T2med-Rechnungen → Leistungen und Warenkorb → GOÄ-Rechner →
// Terminal und Zahlungskarte → Drucken, Ablage, Beleg, E-Mail → Laden und Start.
(() => {
  const feld = id => document.getElementById(id);
  const BASIS = document.body.dataset.base || '/';                       // Webpfad des Moduls, z. B. /kasse/
  const SUITE_MARKE = document.querySelector('meta[name="praxisherz-csrf"]')?.content || '';
  const SIGNATUR = document.body.dataset.signatur || '';                 // Pfad des Moduls Signatur, leer ohne Signatur
  const ADRESSE = new URL(location.href);
  const EINGEBETTET = window.parent !== window;                          // in der Startseite (iframe)
  const AUS_EINGANG = !!ADRESSE.searchParams.get('rechnung');            // Rechnung aus dem Eingang der Startseite
  // WARTEN_RECHNUNGEN: Rückfall, falls die Klingel (WARTEN_KLINGEL, GET eingang-stand) eine Änderung verpasst
  const WARTEN_ZAHLUNG = 2200, WARTEN_TERMINAL = 3000, WARTEN_RECHNUNGEN = 30000, WARTEN_KLINGEL = 2000;
  const TERMINAL_BELEGT = 'Das Terminal ist gerade mit einer anderen Zahlung belegt.';
  const VERBINDUNG_WEG = 'Verbindung unterbrochen. Bitte erneut versuchen oder Seite laden. Der bestehende Vorgang bleibt gespeichert.';
  const euroFormat = new Intl.NumberFormat('de-DE', {style: 'currency', currency: 'EUR'});
  const euro = cent => euroFormat.format(cent / 100);
  const datumDE = iso => iso.split('-').reverse().join('.');
  const zeitDE = sekunden => new Date(sekunden * 1000).toLocaleString('de-DE', {day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit'});
  const komma = text => String(text).replace('.', ',');
  const kommaBetrag = cent => komma((cent / 100).toFixed(2));
  const neueId = () => crypto.randomUUID();

  // Zustand der Seite an einer Stelle.
  const Z = {
    stand: null,                 // Antwort von „state“
    besuch: ADRESSE.searchParams.get('v'),
    marke: '',                   // CSRF-Marke des Browser-Cookies ks_browser
    beschaeftigt: false,
    zahlTimer: null,
    leistungen: new Set(), kombis: new Set(), begruendungen: {},
    neuWaehlen: false,           // nach Fehlschlag: Auswahl statt Zahlungskarte zeigen
    startAnfrage: null,          // gespeicherte Startanfrage (gleiche request_id bei verlorener Antwort)
    terminal: {timer: null, pruefen: false, meldung: ''},
    teilen: null, empfaenger: null, mailAnfrage: null,
    bonFuer: null,               // Zahlung, zu der die Druckmeldung gehört
    quittung: {},                // Zahlung → Hinweis zur Quittung
    ablageVersucht: new Set(), druckVersucht: new Set(), danach: new Map(),
    rechnungen: {gesehen: null, spaeter: new Set(), stempel: '', weg: new Map(), gefragt: new Set(), eingaben: new Map()},   // eingaben: Getipptes je Rechnung, übersteht das Neuzeichnen
    vertraege: [],               // unterschriebene Verträge dieses Patienten (Signatur, Fragebogen)
    vertraegeFrage: 0,           // laufende Nummer der Abfrage: nur die letzte Antwort zählt
    vertraegeUhr: 0,
    freiGefuellt: false,         // freie Eingabe einmal mit dem Patienten des Tabs (Telefonbuch/von Hand) vorbelegt
  };

  // ---- Meldung, Server, Sperre während eines Vorgangs ---------------------------------------------------------------------

  /** Meldung unter der Seite. Technische Angaben wie „(HTTP 403)“ wandern in den Titel (Hinweis für den Admin). */
  function meldung(text = '', ok = false) {
    const technisch = [];
    let satz = String(text || '').replace(/\s*\((HTTP \d{3})\)/g, (_, angabe) => { technisch.push(angabe); return ''; });
    satz = satz.replace(/\s+\./g, '.').trim();
    const ziel = feld('message');
    Object.assign(ziel, {textContent: satz, hidden: !satz, title: technisch.length ? 'Technische Angabe für den Admin: ' + technisch.join(', ') : ''});
    ziel.classList.toggle('ok', !!ok);
  }

  /** Text nur bei Änderung setzen: Ein darin schon verlinkter Menüweg bleibt sonst nicht anklickbar. */
  function satzSetzen(ziel, text) {
    if (ziel.dataset.satz === text) return;
    ziel.dataset.satz = text;
    ziel.textContent = text;
  }

  /** Aktion an api.php. leise = ohne Zutun der Person (Kopf X-Praxisherz-Hintergrund, verlängert die Sitzung nicht). */
  async function api(aktion, daten = {}, leise = false) {
    const abbruch = new AbortController();
    const frist = setTimeout(() => abbruch.abort(), 75000);
    const kopf = {'Content-Type': 'application/json', 'X-CSRF-Token': Z.marke, 'X-Praxisherz-Csrf': SUITE_MARKE};
    if (leise) kopf['X-Praxisherz-Hintergrund'] = '1';
    let antwort, inhalt;
    try {
      antwort = await fetch(BASIS + 'api.php', {method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: kopf, signal: abbruch.signal,
        body: JSON.stringify({action: aktion, visit_id: Z.besuch, ...daten})});
      inhalt = await antwort.json();
    } catch (fehler) {
      throw (fehler.name === 'AbortError' || fehler instanceof TypeError) ? new Error(VERBINDUNG_WEG) : fehler;
    } finally {
      clearTimeout(frist);
    }
    if (!antwort.ok) throw new Error(inhalt.error || 'Anfrage fehlgeschlagen.');
    return inhalt;
  }

  /** Vorgang mit Sperre: alle Knöpfe aus, Fehler als Meldung, danach Anzeige neu. */
  async function sperrend(arbeit) {
    if (Z.beschaeftigt) return;
    Z.beschaeftigt = true;
    meldung();
    const knoepfe = () => document.querySelectorAll('button');
    knoepfe().forEach(k => { k.disabled = true; });
    try {
      await arbeit();
    } catch (fehler) {
      meldung(fehler.message);
    } finally {
      Z.beschaeftigt = false;
      knoepfe().forEach(k => { k.disabled = false; });
      if (Z.stand) zahlungZeigen();
      summeZeigen();
      versandZeigen();   // was gerade auf „Rückgängig“ wartet, bleibt gesperrt
      if (Z.nachladen) laden().catch(() => {});
    }
  }
  /**
   * Verschicken mit „Rückgängig“ (rueckfrage.js): Der Auftrag geht an die umgebende Seite (Startseite oder diese), hier geht es sofort weiter.
   * id = Kennung der Rechnung bzw. „z:“ + Zahlung beim Beleg; der Name des Patienten geht nie mit.
   */
  const verschicken = (id, nummer, was, aktion, daten) => window.ksVerschicken({aktion, was, daten: {visit_id: Z.besuch, ...daten}, posten: [{id, nummer: String(nummer || '')}],
    kopf: {'X-CSRF-Token': Z.marke, 'X-Praxisherz-Csrf': SUITE_MARKE}});
  /** Rechnungskarten und „Beleg per E-Mail“ an die wartenden Aufträge angleichen: gesperrt mit „wird gleich verschickt“, danach wieder wie vorher. */
  function versandZeigen() {
    document.querySelectorAll('#invoices > *').forEach(k => k.ksVersandStand?.());
    if (Z.empfaenger) mailKnopfZeigen();
  }
  window.ksVersandHoeren(d => {
    const beleg = 'z:' + Z.stand?.payment?.id;
    if (d.aktion === 'receipt_email') {
      if (!d.ids.includes(beleg) || !Z.empfaenger) return;   // inzwischen ist hier etwas anderes offen: Das Ergebnis steht unten in der Zeile
      if (d.stand === 'zurueck') mailStand('Zurückgenommen: Es wurde nichts verschickt.');
      if (d.stand === 'laeuft') mailStand('PDF wird erstellt und E-Mail versendet …');
      if (d.stand === 'fehler') {
        mailStand(d.antwort ? d.text : 'Versand nicht bestätigt. Ein weiterer Klick prüft denselben Versandversuch.');
        if (d.antwort?.status) Z.mailAnfrage = null;   // der Server hat diesen Auftrag schon verbucht: Ein weiterer Klick ist ein neuer
      }
      if (d.stand === 'ok') {
        mailStand(d.text);
        Z.empfaenger.sent = Z.empfaenger.email === Z.mailAnfrage?.email;
        Z.mailAnfrage = null;
      }
    } else {
      if (d.stand === 'zurueck') for (const id of d.ids) if (Z.rechnungen.gefragt.delete(id)) Z.rechnungen.weg.delete(id);   // beim nächsten Mal wieder fragen
      if (d.stand === 'ok' || d.stand === 'fehler') {
        d.ids.forEach(id => { Z.rechnungen.gefragt.delete(id); if (d.stand === 'ok') Z.rechnungen.eingaben.delete(id); });
        rechnungenAbgleichen().then(ok => { if (!ok) Z.klingelOffen = true; });
      }
    }
    versandZeigen();
  });
  const beiKlick = (id, arbeit) => { feld(id).onclick = () => sperrend(arbeit); };

  /** Symbol aus der gemeinsamen Sammlung der Basis (/assets/symbole.svg), auch ohne core.js. */
  function symbol(name, klasse = 'ico') {
    const NS = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(NS, 'svg'), verweis = document.createElementNS(NS, 'use');
    for (const [attribut, wert] of [['class', klasse], ['viewBox', '0 0 24 24'], ['aria-hidden', 'true']]) svg.setAttribute(attribut, wert);
    verweis.setAttribute('href', '/assets/symbole.svg#' + name);
    svg.append(verweis);
    return svg;
  }
  /** Element mit Text (immer als Text, nie als HTML). */
  // Handynummer der Form nach gültig (wie RechnungMail::mobil): deutsche Nummern nur mit Mobilvorwahl 015x/016x/017x.
  function handyGueltig(roh) {
    let n = String(roh || '').trim().replace(/[\s\/().-]/g, '');
    if (n.startsWith('00')) n = '+' + n.slice(2); else if (n.startsWith('0')) n = '+49' + n.slice(1);
    return /^\+[1-9][0-9]{7,14}$/.test(n) && (!n.startsWith('+49') || /^\+491[567]/.test(n));
  }

  function knoten(tag, text = '', klasse = '') {
    const e = document.createElement(tag);
    e.textContent = text;
    if (klasse) e.className = klasse;
    return e;
  }
  const rueckfrage = (anker, optionen) => window.ksRueckfrage(anker, optionen);
  const sitzungLesen = schluessel => { try { return sessionStorage.getItem(schluessel); } catch { return null; } };

  // ---- Betrag, Zahlart, Summe ------------------------------------------------------------------------------------------------

  /** „Sonstiger Betrag“ in Cent; leer = 0, ungültig = NaN. */
  function freierBetrag() {
    const eingabe = feld('manual').value.trim();
    if (eingabe === '') return 0;
    const teile = eingabe.match(/^(0|[1-9]\d{0,6})(?:[,.](\d{1,2}))?$/);
    if (!teile) return NaN;
    return Number(teile[1]) * 100 + Number((teile[2] || '').padEnd(2, '0'));
  }
  /** Gewählte Einzelleistungen samt den Leistungen gewählter Kombinationen. */
  function gewaehlteIds() {
    const alle = new Set(Z.leistungen);
    Z.stand.groups.filter(k => Z.kombis.has(k.id)).forEach(k => k.services.forEach(id => alle.add(id)));
    return alle;
  }
  /** Rechnung der Auswahl mit den Höchstwerten der Laborziffern (gleiche Regel wie auf dem Server, goae-calc.js). */
  function auswahlRechnung(ids) {
    const steuer = Z.stand.tax;
    const mitSatz = Z.stand.services.filter(s => ids.has(s.id)).map(s => ({...s, vat_rate: (!steuer.small_business && s.vat) ? steuer.rate : 0}));
    return hoechstwerte(mitSatz, Z.stand.hoechstwerte || {});
  }

  function summeZeigen() {
    const st = Z.stand;
    if (!st) return;
    const summe = auswahlRechnung(gewaehlteIds()).summe + freierBetrag();
    feld('total').textContent = Number.isFinite(summe) ? euro(summe) : '—';
    // Drei Knöpfe, jeder kassiert mit einem Klick; Bar und Überweisung brauchen kein freies Terminal, aber Praxisdaten für die Rechnung.
    // Ohne (gültigen) Betrag sagt der Klick, was fehlt (betragFehlt); ausgegraut ist ein Knopf nur, wenn er gerade gar nicht geht.
    if (Z.betragHinweis && !betragFehlt()) { Z.betragHinweis = false; meldung(); }
    const barZuerst = st.ablauf?.zahlart === 'cash';
    const knoepfe = {card: feld('pay'), cash: feld('pay-cash'), transfer: feld('pay-transfer')};
    knoepfe.card.lastElementChild.textContent = summe > 0 ? euro(summe) + ' mit Karte' : 'Karte';
    knoepfe.cash.lastElementChild.textContent = summe > 0 && barZuerst ? euro(summe) + ' bar' : 'Bar';
    knoepfe.transfer.hidden = !st.bank_ready;
    for (const [art, knopf] of Object.entries(knoepfe)) {
      const vorn = art === (barZuerst ? 'cash' : 'card');
      knopf.classList.toggle('primary', vorn);
      knopf.classList.toggle('secondary', !vorn);
      knopf.disabled = Z.beschaeftigt || (art === 'card' ? !!st.reader_payment : !st.local_receipts);
      knopf.title = art === 'card' && st.reader_payment ? TERMINAL_BELEGT : '';
    }
    if (barZuerst && knoepfe.card.previousElementSibling !== knoepfe.cash) knoepfe.card.before(knoepfe.cash);
    signaturKnopf(summe);
    const hinweis = feld('pay-method-note');
    hinweis.hidden = !!st.local_receipts;
    satzSetzen(hinweis, 'Für Bar und Überweisung bitte zuerst Praxisname und Anschrift unter Einrichtung → Praxisdaten eintragen.');
    document.querySelectorAll('.invoice-pay').forEach(k => {
      k.disabled = Z.beschaeftigt || !!st.reader_payment;
      k.title = st.reader_payment ? TERMINAL_BELEGT : '';
    });
  }

  // ---- Unterschriebene Verträge aus Signatur und Fragebogen ----------------------------------------------------------------------

  /** Gewählte, noch nicht kassierte Leistungen dieses Vertrags und ihre Summe (Preise des Katalogs). */
  function vertragGewaehlt(v, ids) {
    const dabei = Z.stand.services.filter(s => ids.has(s.id) && v.offen.includes(s.id));
    return {dabei, summe: dabei.reduce((zwischen, s) => zwischen + s.price_cents, 0)};
  }
  /**
   * Leistungen, für die ein Vertrag als Unterschrift reicht: Betrag im Vertrag, noch nicht damit kassiert, und das Gewählte daraus kostet nicht mehr.
   * Bei einem Zeitraum (v.bis) bleibt alles offen, und der Betrag gilt je Zahlung.
   * Der Reihe nach, jede Leistung nur aus einem Vertrag (wie Vertraege::deckung).
   */
  function vertragDeckt(ids) {
    const gedeckt = new Set(), noch = new Set(ids);
    for (const v of Z.vertraege) {
      const {dabei, summe} = vertragGewaehlt(v, noch);
      if (v.rest !== null && summe <= v.rest) dabei.forEach(s => { gedeckt.add(s.id); noch.delete(s.id); });
    }
    return gedeckt;
  }
  const vertragText = v => 'Vertrag unterschrieben am ' + v.am + (v.bis ? ', gilt bis ' + v.bis : '') + (v.betrag === null ? ' (ohne Betrag)' : ' · ' + euro(v.betrag) + (v.bis ? ' je Behandlung' : '')) + (v.bezahlt ? ' · ' + v.bezahlt : '');
  /** Über der Liste: je Vertrag eine Zeile, jede Leistung daraus mit einem Klick wählbar. */
  function vertraegeZeigen() {
    const kasten = feld('vertraege'), ids = gewaehlteIds();
    kasten.hidden = !Z.vertraege.length;
    const gedeckt = vertragDeckt(ids);
    kasten.replaceChildren(...Z.vertraege.map(v => {
      const zeile = knoten('div', '', 'vertrag'), text = knoten('p', '', 'vertrag-text');
      text.append(symbol('unterschrift'), knoten('span', vertragText(v)));
      if (v.titel) text.title = v.titel;
      const weg = knoten('button', '', 'ib rot');
      weg.type = 'button';
      weg.title = 'Vertrag gilt nicht mehr (z. B. widerrufen)';
      weg.setAttribute('aria-label', 'Vertrag vom ' + v.am + ' gilt nicht mehr');
      weg.append(symbol('loeschen'));
      weg.onclick = () => sperrend(() => vertragUngueltig(v, zeile));
      const kopf = knoten('div', '', 'vertrag-kopf');
      kopf.append(text, weg);
      zeile.append(kopf);
      // Mit diesem Vertrag schon Kassiertes steht nur noch da, damit es niemand versehentlich noch einmal wählt.
      const leistungen = Z.stand.services.filter(s => v.offen.includes(s.id)), fertig = Z.stand.services.filter(s => v.ids.includes(s.id) && !v.offen.includes(s.id));
      for (const s of leistungen) {
        const k = knoten('button', s.label + ' · ' + euro(s.price_cents), 'vertrag-wahl' + (ids.has(s.id) ? ' an' : ''));
        k.type = 'button';
        k.setAttribute('aria-pressed', String(ids.has(s.id)));
        k.title = ids.has(s.id) ? 'Gewählt – noch einmal klicken, um sie abzuwählen' : 'Diese Leistung wählen';
        k.onclick = () => {
          if (!gewaehlteIds().has(s.id)) Z.leistungen.add(s.id);
          else {
            Z.leistungen.delete(s.id);
            // Steckt sie in einer gewählten Kombination, bleiben deren übrige Leistungen einzeln gewählt.
            for (const g of Z.stand.groups) if (g.services.includes(s.id) && Z.kombis.delete(g.id)) g.services.forEach(id => { if (id !== s.id) Z.leistungen.add(id); });
          }
          Z.startAnfrage = null;
          leistungenZeigen();
          [...feld('vertraege').querySelectorAll('.vertrag-wahl')].find(x => x.textContent === k.textContent)?.focus();
        };
        zeile.append(k);
      }
      if (fertig.length) zeile.append(knoten('p', namen(fertig) + ' – damit schon abgerechnet, eine weitere Behandlung braucht eine neue Unterschrift.', 'muted small'));
      if (!v.ids.length) zeile.append(knoten('p', v.namen.join(', ') + ' – steht nicht (mehr) in der Leistungsliste.', 'muted small'));
      const {dabei, summe} = vertragGewaehlt(v, ids);
      if (v.rest !== null && summe > v.rest && dabei.some(s => !gedeckt.has(s.id))) zeile.append(knoten('p', 'Gewählt sind ' + euro(summe) + ', im Vertrag stehen ' + euro(v.betrag) + (v.bis ? ' je Behandlung' : '')
        + (v.rest < v.betrag ? ' (davon ' + euro(v.betrag - v.rest) + ' schon abgerechnet)' : '') + '. Der Vertrag zählt dafür nicht als Unterschrift.', 'small vertrag-achtung'));
      return zeile;
    }));
  }
  /** Patient widerruft oder der Vertrag gehört nicht hierher: Er zählt an der Kasse nicht mehr. Das unterschriebene Dokument bleibt. */
  async function vertragUngueltig(v, zeile) {
    const ja = await rueckfrage(zeile, {titel: 'Vertrag vom ' + v.am + ' gilt nicht mehr?', rot: true, ja: 'Ja, gilt nicht mehr', zeilen: [
      ['Leistung', v.namen.join(', ')], ['Folge', 'Die Kasse zeigt ihn nicht mehr an und fragt vor dem Bezahlen wieder nach der Unterschrift. Das unterschriebene Dokument bleibt erhalten.']]});
    if (!ja) return;
    await api('vertrag_ungueltig', {kennung: v.kennung, ...freierPatient()});
    if (Z.stand.manual) await vertraegeHolen(); else await laden();
  }
  const freierPatient = () => ({patient_name: feld('free-name').value.trim(), patient_birthdate: feld('free-birth').value, patient_nummer: freieNummer()});
  /** Freie Eingabe: Verträge zum eingetragenen Patienten holen (Angaben im Körper der Anfrage). */
  async function vertraegeHolen() {
    const nr = ++Z.vertraegeFrage, p = freierPatient();
    let liste = [];
    if (p.patient_name && p.patient_birthdate) liste = (await api('vertraege_fuer', p, true).catch(() => ({}))).vertraege || [];
    if (nr !== Z.vertraegeFrage) return;
    Z.vertraege = liste;
    vertraegeZeigen();
    summeZeigen();
  }
  /** Patientennummer der freien Eingabe: nur solange der Name noch der aus dem Verzeichnis ist. */
  const freieNummer = () => Z.freiNummer && feld('free-name').value.trim() === Z.freiName ? Z.freiNummer : '';
  // Schon beim ersten geänderten Buchstaben verschwindet der Vertrag des vorigen Patienten; gefragt wird, wenn kurz niemand tippt.
  for (const id of ['free-name', 'free-birth']) feld(id).addEventListener('input', () => {
    if (!Z.stand || !Z.stand.manual) return;
    Z.vertraegeFrage++;
    if (Z.vertraege.length) { Z.vertraege = []; vertraegeZeigen(); summeZeigen(); }
    clearTimeout(Z.vertraegeUhr);
    Z.vertraegeUhr = setTimeout(vertraegeHolen, 400);
  });

  // ---- Zur Unterschrift (Modul Signatur) ---------------------------------------------------------------------------------------

  const namen = leistungen => leistungen.map(s => s.label).join(', ');
  /** Knopf nur zeigen, wenn Signatur da ist und eine gewählte Leistung eine Unterschrift verlangt (Haken im Katalog). */
  function signaturKnopf(summe) {
    const knopf = feld('sign-send');
    if (!knopf) return;
    const st = Z.stand;
    const ids = st ? gewaehlteIds() : new Set();
    const noetig = st ? st.services.filter(s => ids.has(s.id) && s.signature) : [];
    knopf.hidden = !SIGNATUR || !st || !st.patient || !noetig.length;
    // Ist schon etwas unterschrieben, steht hier, wofür und was noch fehlt (ein Dokument gilt nur für seine Leistungen).
    const vertrag = st ? vertragDeckt(ids) : new Set(), da = s => s.unterschrieben || vertrag.has(s.id);
    const notiz = feld('sign-note'), fertig = noetig.filter(da), offen = noetig.filter(s => !da(s));
    knopf.hidden = knopf.hidden || (vertrag.size > 0 && !offen.length);   // alles schon mit Vertrag unterschrieben
    notiz.hidden = !st || !fertig.length;
    if (!notiz.hidden) notiz.textContent = 'Unterschrieben: ' + namen(fertig) + '.' + (offen.length ? ' Unterschrift fehlt noch: ' + namen(offen) + '.' : '');
    knopf.disabled = Z.beschaeftigt || !(summe > 0);
  }
  /** Positionen für Signatur: Kennung (damit die Kasse weiß, wofür unterschrieben ist), Ziffer, Text, Betrag in Cent; fertig = schon unterschrieben. */
  function signaturPositionen() {
    const rechnung = auswahlRechnung(gewaehlteIds()), vertrag = vertragDeckt(gewaehlteIds());
    const liste = rechnung.posten.concat(rechnung.zusatz)
      .map(p => ({...(p.id && p.signature ? {id: p.id, ...(p.unterschrieben || vertrag.has(p.id) ? {fertig: 1} : {})} : {}), code: p.goae_code || '', label: p.label, cent: p.price_cents}));
    const frei = freierBetrag();
    if (Number.isFinite(frei) && frei > 0) liste.push({code: '', label: 'Sonstiger Betrag', cent: frei});
    return liste;
  }
  /** Text als base64url (UTF-8). */
  function base64url(text) {
    let binaer = '';
    for (const byte of new TextEncoder().encode(text)) binaer += String.fromCharCode(byte);
    return btoa(binaer).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }
  /** Patient und Positionen per Fragment (#uebergabe=…) an Signatur; der Server sieht das Fragment nicht. */
  async function signaturSenden() {
    const positionen = signaturPositionen();
    if (positionen.length === 0) return;
    // Kontaktdaten frisch aus T2med; ohne sie öffnet Signatur trotzdem, die Felder bleiben dann leer.
    const kontakt = await api('patient_kontakt').catch(() => ({}));
    const st = Z.stand;
    const paket = {
      patient: st.patient.name, geburtsdatum: kontakt.geburtsdatum || st.patient.birthdate || '',
      vorname: kontakt.vorname || '', nachname: kontakt.nachname || '', geschlecht: kontakt.geschlecht || '',
      telefon: kontakt.telefon || '', email: kontakt.email || '', adresse: kontakt.adresse || '',
      ref: Z.besuch || '', leistungen: positionen, zurueck: BASIS, t2med: !!st.t2med, nummer: String(st.patient.nummer || ''),
    };
    const kodiert = base64url(JSON.stringify(paket));
    if (kodiert.length > 12000) { meldung('Die Liste ist für die Übergabe zu lang. Bitte weniger Positionen wählen.'); return; }
    // T2med-Zugang dieses Besuchs für die Ablage des unterschriebenen PDFs vormerken (höchstens 4 Stunden).
    await api('signatur_offen').catch(() => { /* ohne T2med legt Signatur das PDF nur bei sich ab */ });
    // Auswahl für den Rückweg merken: Nach der Unterschrift wird hier bezahlt.
    const merken = {services: [...Z.leistungen], groups: [...Z.kombis], reasons: Z.begruendungen, manual: feld('manual').value, date: feld('service-date').value};
    try { sessionStorage.setItem('ks-auswahl-' + Z.besuch, JSON.stringify(merken)); } catch { /* ohne sessionStorage */ }
    // Im selben Tab: Der Patient oben bleibt erhalten, und Signatur kommt nach der Unterschrift hierher zurück.
    (window.top || window).location.href = SIGNATUR + '#uebergabe=' + kodiert;
    const notiz = feld('sign-note');
    notiz.hidden = false;
    notiz.textContent = 'In Signatur geöffnet. Dort Dokument wählen und den Vorgang anlegen; danach hier wie gewohnt kassieren.' + (kontakt.hinweis ? ' ' + kontakt.hinweis : '');
  }
  feld('sign-send').addEventListener('click', signaturSenden);

  // ---- Offene T2med-Rechnungen -------------------------------------------------------------------------------------------------

  const rechnungsStempel = liste => JSON.stringify((liste || []).map(r => [r.id, r.number, r.amount_cents, r.printed_at, r.letter, r.mail, r.versand]));

  /** Startanfrage einer Rechnung: vor dem Netzaufruf im Tab merken, damit eine verlorene Antwort denselben Vorgang prüft. */
  function rechnungsAnfrage(rechnung, art) {
    const schluessel = 'ks-invoice-' + Z.besuch;
    let anfrage = null;
    try { anfrage = JSON.parse(sessionStorage.getItem(schluessel) || 'null'); } catch { anfrage = null; }
    const passt = anfrage && anfrage.invoice_id === rechnung.id && (anfrage.method || 'card') === art;
    if (!passt) anfrage = {invoice_id: rechnung.id, method: art, request_id: neueId()};
    anfrage.druck_danach = danachWunsch(rechnung);
    sessionStorage.setItem(schluessel, JSON.stringify(anfrage));
    return [schluessel, anfrage];
  }

  /**
   * Rechnung drucken (Wirkung wie das Bauteil „Drucken vor oder nach dem Vorgang“, docs/MODUL-GESTALTUNG.md): Ein Klick druckt das Original
   * sofort am Praxisdrucker; sonst druckt die Kasse nach der Zahlung von selbst, wenn der Haken danachHaken() gesetzt ist (Vorwahl aus
   * Einstellungen → Was gedruckt wird). Schon gedruckt ⇒ danach nie noch einmal; ein zweiter Druck nur nach Rückfrage.
   */
  const vorabMoeglich = rechnung => !!(Z.stand.print?.office && rechnung.letter?.postable);
  const uhr = zeit => new Date(zeit * 1000).toLocaleTimeString('de-DE', {hour: '2-digit', minute: '2-digit'});
  /** Wunsch für den Druck nach der Zahlung: ja | nein. Wurde die Rechnung schon vorher gedruckt, immer nein (nie doppelt). */
  function danachWunsch(rechnung) {
    if (!vorabMoeglich(rechnung)) return '';
    if (rechnung.printed_at) return 'nein';
    const w = Z.danach.get(rechnung.id);
    return w !== undefined ? w : (Z.stand.print?.t2med_auto ? 'ja' : 'nein');
  }
  /** Großer Knopf der Rechnung mit Symbol und Text. */
  function grossKnopf(zeichen, text, klasse) {
    const k = knoten('button', '', 'wide ' + klasse);
    k.type = 'button';
    k.append(symbol(zeichen), knoten('span', text));
    return k;
  }
  function druckKnopf(rechnung) {
    const schon = !!rechnung.printed_at;
    const knopf = grossKnopf('drucken', schon ? 'Noch einmal drucken' : 'Rechnung drucken', 'secondary invoice-print');
    knopf.dataset.tastenDruck = '';
    if (Z.stand.print?.office_am) knopf.title = 'Rechnung' + Z.stand.print.office_am + (schon ? ' noch einmal drucken' : ' drucken');
    knopf.onclick = async () => {
      if (schon && !await rueckfrage(knopf, {titel: 'Noch einmal drucken?', ja: 'Ja, noch einmal drucken',
        zeilen: [['Rechnung', rechnung.number || ''], ['Stand', 'Schon gedruckt um ' + uhr(rechnung.printed_at) + ' Uhr']]})) return;
      await sperrend(async () => {
        knopf.setAttribute('aria-busy', 'true');
        try {
          const antwort = await api('rechnung_vorab', {invoice_id: rechnung.id, nochmal: schon});
          if (antwort.message) meldung(antwort.message, true);
        } finally { knopf.removeAttribute('aria-busy'); }
        await laden();
      });
    };
    return knopf;
  }
  /** Zeile mit Haken: [label, input]. */
  function hakenZeile(text, an) {
    const l = knoten('label', '', 'invoice-versand-haken'), i = Object.assign(document.createElement('input'), {type: 'checkbox', checked: !!an});
    l.append(i, document.createTextNode(' ' + text));
    return [l, i];
  }
  /** Unter der Zahlung: Ausdruck danach an- oder abwählen; schon gedruckt ⇒ nur der Stand. */
  function danachHaken(rechnung) {
    if (rechnung.printed_at) return knoten('p', 'Gedruckt um ' + uhr(rechnung.printed_at) + ' Uhr, nach der Zahlung nicht noch einmal.', 'muted invoice-danach');
    const [zeile, haken] = hakenZeile('Rechnung nach der Zahlung drucken', danachWunsch(rechnung) === 'ja');
    zeile.classList.add('invoice-danach');
    haken.dataset.feld = 'danach';
    haken.onchange = () => Z.danach.set(rechnung.id, haken.checked ? 'ja' : 'nein');
    return zeile;
  }

  /** Vermerke unter einer Rechnung: per E-Mail oder per Post gesendet (oder unklar); „gedruckt“ steht sonst unter der Zahlung. */
  function rechnungsVermerke(zeile, rechnung) {
    if (rechnung.printed_at && !vorabMoeglich(rechnung)) zeile.append(knoten('p', 'Rechnung gedruckt am ' + zeitDE(rechnung.printed_at), 'muted invoice-letter-note'));
    const mail = rechnung.mail || {};
    if (mail.status) {
      const wann = mail.sent_at ? zeitDE(mail.sent_at) : '';
      const mText = mail.status === 'sent' ? 'Verschlüsselt per E-Mail gesendet am ' + wann
        : mail.status === 'simulated' ? 'Testmodus: E-Mail-Versand nachgestellt am ' + wann : 'E-Mail-Versand unklar – bitte erneut senden.';
      const mVermerk = knoten('p', '', 'invoice-letter-note post-icon ' + (mail.status === 'sent' ? 'post-sent' : mail.status === 'simulated' ? 'post-test' : 'post-unknown'));
      const mZeichen = knoten('span', '', 'post-glyph');
      mZeichen.prepend(symbol('mail'));
      mVermerk.append(mZeichen, document.createTextNode(' ' + mText));
      zeile.append(mVermerk);
    }
    const brief = rechnung.letter || {};
    if (!(Z.stand.letter?.enabled && brief.postable)) return;
    const unklar = brief.status === 'unknown', echt = brief.mode === 'live';
    let text = '';
    if (unklar) text = 'Postversand unklar – bitte den Postausgang bei Letterxpress prüfen.';
    else if (brief.status === 'sent') text = (echt ? 'Per Post gesendet am ' : 'Testbrief an Letterxpress am ') + (brief.sent_at ? zeitDE(brief.sent_at) : '');
    if (!text) return;
    const vermerk = knoten('p', '', 'invoice-letter-note post-icon ' + (unklar ? 'post-unknown' : echt ? 'post-sent' : 'post-test'));
    const zeichen = knoten('span', unklar ? ' ?' : '', 'post-glyph');
    zeichen.prepend(symbol('brief'));
    vermerk.append(zeichen, document.createTextNode(' ' + text));
    vermerk.title = text;
    zeile.append(vermerk);
  }

  /** Eine Rechnung als zwei gleiche Karten: links „Rechnung“ (drucken, verschicken), rechts „Zahlung“ (Karte, Bar, Überweisung); jeder Knopf wirkt mit einem Klick. */
  function rechnungsKarte(rechnung, neu) {
    const st = Z.stand, betrag = euro(rechnung.amount_cents);
    const karte = knoten('div', '', 'invoice');
    karte.dataset.id = rechnung.id;
    if (neu) karte.classList.add('invoice-new');
    const zeile = knoten('div', '', 'invoice-line');
    zeile.append(knoten('h2', neu ? 'Neue Rechnung' : 'Rechnung'), knoten('p', `${rechnung.number} vom ${datumDE(rechnung.invoice_date)}`, 'muted invoice-nr'), knoten('strong', betrag));
    if (vorabMoeglich(rechnung)) zeile.append(druckKnopf(rechnung));
    versandTeil(rechnung, karte, zeile, betrag);
    rechnungsVermerke(zeile, rechnung);

    const bezahlen = art => () => sperrend(async () => {
      const [schluessel, anfrage] = rechnungsAnfrage(rechnung, art);
      try {
        st.payment = await api('start_invoice', anfrage);
      } catch (fehler) {
        await laden().catch(() => {});
        throw fehler;
      }
      Z.neuWaehlen = false;
      Z.stand.reader_payment = null;
      Z.terminal.meldung = '';
      sessionStorage.removeItem(schluessel);
      zahlungZeigen();
    });
    const barZuerst = st.ablauf?.zahlart === 'cash';   // Einstellungen → Zahlungsart und Ablauf: üblich bar ⇒ „Bar“ ist der grüne Knopf
    const ausloeser = {
      card: grossKnopf('karte', betrag + ' mit Karte', (barZuerst ? 'secondary' : 'primary') + ' invoice-pay'),
      cash: grossKnopf('bar', barZuerst ? betrag + ' bar' : 'Bar', (barZuerst ? 'primary' : 'secondary') + ' invoice-cash'),
      later: grossKnopf('ueberweisung', 'Überweisung', 'secondary invoice-later'),
    };
    ausloeser.card.onclick = bezahlen('card');
    ausloeser.cash.onclick = async () => {
      const ja = await rueckfrage(ausloeser.cash, {titel: betrag + ' bar erhalten?', ja: 'Ja, bar erhalten',
        zeilen: [['Patient', st.patient?.name || ''], ['Rechnung', rechnung.number || ''], ['Folge', 'Die Zahlung wird als bezahlt erfasst.']]});
      if (ja) bezahlen('cash')();
    };
    ausloeser.later.title = 'Der Patient zahlt später per Überweisung';
    ausloeser.later.onclick = () => sperrend(async () => {
      // Ist der Rechnungsdruck eingeschaltet, kommt die Rechnung jetzt einmal auf den Praxisdrucker (für die Überweisung).
      const antwort = await api('invoice_later', {invoice_id: rechnung.id, druck_danach: danachWunsch(rechnung)});
      if (antwort.message) meldung(antwort.message, true);
      Z.rechnungen.spaeter.add(rechnung.id);
      await laden();
    });
    const rechts = knoten('div', '', 'invoice-pay-box');
    rechts.append(knoten('h2', 'Zahlung'), knoten('p', 'noch nicht bezahlt', 'muted invoice-nr'), ...(barZuerst ? [ausloeser.cash, ausloeser.card] : [ausloeser.card, ausloeser.cash]), ausloeser.later);
    if (vorabMoeglich(rechnung)) rechts.append(danachHaken(rechnung));
    karte.append(zeile, rechts);
    return karte;
  }

  /**
   * Gehören Adresse oder Handynummer einem Heim oder einer Auskunftsperson (Verzeichnis der Basis)? → {fremd: [{satz, marke, frage}], aendern}. Ohne Antwort leer:
   * Dann lehnt der Server ab, was hier nicht zu sehen war.
   */
  const kontaktFremd = async daten => (daten.email || daten.handy ? api('kontakt_fremd', daten, true).catch(() => ({fremd: [], aendern: '', offen: true})) : {fremd: [], aendern: ''});
  const fremdZeilen = f => f.fremd.map(x => ['Achtung', x.satz]);
  const fremdMarken = f => f.fremd.map(x => x.marke).join(',');
  /** Dasselbe als Kasten auf der Seite, vor dem Verschicken. */
  function fremdKasten(kasten, f) {
    const stark = f.fremd.some(x => x.frage), text = knoten('p', f.fremd.map(x => x.satz).join(' '));
    kasten.className = 'ks-fremd' + (stark ? ' stark' : '');
    kasten.setAttribute('role', 'note');
    kasten.hidden = !f.fremd.length;
    if (f.aendern) text.append(' ', Object.assign(document.createElement('a'), {href: f.aendern, target: '_top', textContent: 'Im Verzeichnis ändern'}));
    kasten.replaceChildren(...(f.fremd.length ? [symbol(stark ? 'warnung' : 'info'), text] : []));
  }

  /**
   * „Verschicken“ an der Rechnung: geht sofort auf dem gemerkten (oder hier gewählten) Weg des Patienten hinaus. Gefragt wird nur ohne
   * gemerkten Weg, bei einer schon verschickten Rechnung und ohne schriftliche Einwilligung in die E-Mail.
   */
  function versandTeil(rechnung, karte, zeile, betrag) {
    const st = Z.stand, brief = rechnung.letter || {}, wahl = rechnung.versand || {};
    const wege = [];
    if (st.letter?.enabled && brief.postable) wege.push('post');
    if (st.versand?.email && brief.postable) wege.push('mail');
    if (!wege.length) return;
    const NAMEN = {post: 'Post', mail: 'E-Mail'};
    const gewaehlt = () => {
      const w = Z.rechnungen.weg.get(rechnung.id) || (wahl.gespeichert ? wahl.weg : '');
      return wege.includes(w) ? w : '';
    };
    const knopf = grossKnopf('brief', 'Verschicken', 'secondary invoice-send');
    // Neu gezeichnet wird jederzeit (neue Rechnung, anderer PC): Was hier schon getippt oder angehakt ist, gilt weiter.
    const getippt = Z.rechnungen.eingaben.get(rechnung.id) || {};
    const merke = (name, feldchen, wert) => {
      feldchen.dataset.feld = name;
      if (getippt[name] !== undefined) feldchen[wert] = getippt[name];
      feldchen.addEventListener(wert === 'checked' ? 'change' : 'input', () => { getippt[name] = feldchen[wert]; Z.rechnungen.eingaben.set(rechnung.id, getippt); });
    };
    const textfeld = (text, typ, wert, platz) => {
      const l = knoten('label', text, 'invoice-versand-feld'), i = Object.assign(document.createElement('input'), {type: typ, value: wert || '', placeholder: platz, autocomplete: 'off'});
      l.append(i);
      return [l, i];
    };
    // Versandweg des Patienten (dauerhaft gespeichert) und die Felder dazu: Duplikat bei Post, Adresse und Handynummer bei E-Mail.
    const mitSms = ((wahl.weg === 'mail' && wahl.passwort) || st.versand?.passwort) === 'sms';   // Wunsch des Patienten geht der Einstellung vor
    const [duplikatZeile, duplikat] = hakenZeile('Duplikat beilegen', wahl.duplikat);
    duplikatZeile.title = 'Zweites Exemplar der Rechnung im selben Brief';
    const [merkenZeile, merken] = hakenZeile('Für diesen Patienten merken', true);
    const [mailZeile, mailFeld] = textfeld('E-Mail-Adresse', 'email', wahl.email, 'name@example.org');
    const [handyZeile, handyFeld] = textfeld('Handynummer (Passwort per SMS)', 'tel', wahl.handy, '0170 1234567');
    merke('duplikat', duplikat, 'checked');
    merke('merken', merken, 'checked');
    merke('mail', mailFeld, 'value');
    merke('handy', handyFeld, 'value');
    // Steht hier, bevor jemand auf „Verschicken“ klickt: Adresse oder Nummer gehören nicht (nur) dem Patienten
    const fremd = knoten('div', '', 'ks-fremd');
    fremd.hidden = true;
    const mailFelder = knoten('div', '', 'invoice-versand');
    mailFelder.append(mailZeile);
    if (mitSms) mailFelder.append(handyZeile);
    if (mitSms && st.versand && !st.versand.sms) mailFelder.append(knoten('p', 'SMS ist noch nicht eingerichtet (Einrichtung → Verbindungen → SMS).', 'tag warn'));
    mailFelder.append(fremd, knoten('p', mitSms ? 'Verschlüsselt; das Passwort kommt getrennt per SMS.' : 'Verschlüsselt; Passwort ist das Geburtsdatum (TTMMJJJJ).', 'muted small'));
    const woher = {fragebogen: 'Vom Patienten im Fragebogen gewählt', signatur: 'Vom Patienten am Unterschriftenpad gewählt'}[wahl.quelle];
    const herkunft = knoten('p', woher && wahl.weg ? woher + ': ' + (wahl.weg === 'mail' ? 'per E-Mail' + ({sms: ', Passwort per SMS', birthdate: ', Passwort ist das Geburtsdatum'}[wahl.passwort] || '')
      : 'per Brief' + (wahl.duplikat ? ' mit Duplikat' : '')) + '.' : '', 'muted small');
    const felder = knoten('div', '', 'invoice-versand invoice-versand-felder');
    let fremdWerte = '', fremdStand = {fremd: [], aendern: ''};
    const ziele = () => ({invoice_id: rechnung.id, email: mailFeld.value.trim(), handy: mitSms ? handyFeld.value.trim() : ''});
    const fremdPruefen = async () => {
      const z = ziele(), werte = z.email + '|' + z.handy;
      if (werte === fremdWerte) return fremdStand;
      const f = await kontaktFremd(z), jetzt = ziele();
      if (!f.offen && werte === jetzt.email + '|' + jetzt.handy) { fremdWerte = werte; fremdStand = f; fremdKasten(fremd, f); }
      return f;
    };
    for (const f of [mailFeld, handyFeld]) f.addEventListener('change', fremdPruefen);
    // Bei einem Patienten aus T2med Adresse und Handynummer aus der Akte vorschlagen (nur leere Felder, nur einmal je Karte).
    let kontakt = null;
    const kontaktHolen = () => {
      if (!st.t2med || (mailFeld.value && (handyFeld.value || !mitSms))) return Promise.resolve();
      return kontakt ??= api('patient_kontakt', {}, true).then(k => {
        if (!mailFeld.value && k.email && getippt.mail === undefined) mailFeld.value = k.email;
        if (!handyFeld.value && k.telefon && getippt.handy === undefined) handyFeld.value = k.telefon;
      }).catch(() => { /* dann von Hand eintragen */ });
    };
    const zeigen = () => {
      const weg = gewaehlt(), sicht = weg || (wege.length === 1 ? wege[0] : '');
      const wartet = window.ksVersandStand(rechnung.id);
      knopf.lastElementChild.textContent = wartet ? 'Wird gleich verschickt …' : weg ? `Verschicken (${NAMEN[weg]})` : 'Verschicken';
      knopf.firstElementChild.replaceWith(symbol(sicht === 'mail' ? 'mail' : 'brief'));
      felder.querySelectorAll('input[type=radio]').forEach(r => { r.checked = r.value === weg; });
      duplikatZeile.hidden = sicht !== 'post';
      mailFelder.hidden = sicht !== 'mail';
      herkunft.hidden = !herkunft.textContent || weg !== wahl.weg;
      merken.checked = !wahl.gespeichert || weg === '' || weg === wahl.weg;
      if (sicht === 'mail') kontaktHolen().then(fremdPruefen);
    };
    const setzeWeg = weg => { Z.rechnungen.weg.set(rechnung.id, weg); delete getippt.merken; zeigen(); };
    if (wege.length > 1) {
      const reihe = knoten('div', '', 'invoice-weg');
      reihe.setAttribute('role', 'radiogroup');
      reihe.setAttribute('aria-label', 'Verschicken per');
      reihe.append(knoten('span', 'Verschicken per'));
      for (const w of wege) {
        const l = knoten('label', '', 'invoice-versand-haken'), i = Object.assign(document.createElement('input'), {type: 'radio', name: 'inv-weg-' + rechnung.id, value: w});
        i.dataset.feld = 'weg-' + w;
        i.onchange = () => setzeWeg(w);
        l.append(i, document.createTextNode(' ' + NAMEN[w]));
        reihe.append(l);
      }
      felder.append(reihe);
    }
    felder.append(duplikatZeile, mailFelder, merkenZeile, herkunft);

    const perPost = async () => {
      const schon = !!brief.locked;   // schon versandt: nur nach Rückfrage ein zweites Mal
      if (schon && !await rueckfrage(knopf, {
        titel: `Rechnung ${rechnung.number} wurde schon per Post gesendet – wirklich noch einmal?`, ja: 'Ja, noch einmal senden',
        zeilen: [['Patient', st.patient.name], ['Betrag', betrag], ['Duplikat', duplikat.checked ? 'ja, zweites Exemplar liegt bei' : 'nein'],
          ['Folge', st.letter.mode === 'live' ? 'Das kostet Porto und Druck. Der Patient bekommt die Rechnung dann doppelt.' : 'Im Testmodus wird nichts verschickt.']],
      })) return;
      verschicken(rechnung.id, rechnung.number, 'per Post', 'invoice_letter', {invoice_id: rechnung.id, duplikat: duplikat.checked, merken: merken.checked, nochmal: schon});
    };
    const perMail = async () => {
      const adresse = mailFeld.value.trim();
      if (!adresse) { meldung('Bitte die E-Mail-Adresse des Patienten eintragen.'); return mailFeld; }
      if (!mailFeld.checkValidity()) { meldung('Bitte die E-Mail-Adresse prüfen.'); return mailFeld; }
      if (mitSms && !handyGueltig(handyFeld.value)) { meldung('Bitte eine gültige Handynummer für das Passwort per SMS eintragen, z. B. 0170 1234567.'); return handyFeld; }
      const echt = !!st.versand.live, schon = rechnung.mail?.status === 'sent' && echt;
      // Ohne schriftliche Einwilligung (Fragebogen oder Unterschrift am Pad): Warnung; mit „Ja“ gilt die Zustimmung als mündlich (Praxis → Verzeichnis).
      const gesehen = fremdWerte === ziele().email + '|' + ziele().handy, wem = await fremdPruefen();   // Heim: immer fragen; Auskunftsperson: nur, wenn es noch nicht dastand
      const fragen = wem.fremd.some(x => x.frage) || (!gesehen && wem.fremd.length > 0);
      if ((schon || !wahl.schriftlich || fragen) && !await rueckfrage(knopf, {
        titel: schon ? `Rechnung ${rechnung.number} wurde schon per E-Mail gesendet – wirklich noch einmal?` : `Rechnung ${rechnung.number} per E-Mail senden?`,
        ja: schon ? 'Ja, noch einmal senden' : fragen ? 'Trotzdem dorthin senden' : 'Ja, senden', rot: !wahl.schriftlich || fragen,
        zeilen: [['Patient', st.patient.name], ['An', adresse], ['Passwort', mitSms ? 'per SMS an ' + handyFeld.value.trim() : 'Geburtsdatum (TTMMJJJJ)'],
          ['Folge', echt ? 'Die Rechnung geht verschlüsselt an diese Adresse.' : 'Im Testmodus wird nichts verschickt.']]
          .concat(fremdZeilen(wem), wahl.schriftlich ? [] : [['Achtung', wahl.abgelehnt ? 'Der Patient hat den Versand per E-Mail abgelehnt. Nur senden, wenn er jetzt mündlich zugestimmt hat.'
            : 'Keine schriftliche Einwilligung in den Versand per E-Mail. Nur senden, wenn der Patient mündlich zugestimmt hat – das wird mit Ihrem Namen vermerkt.']]),
      })) return;
      verschicken(rechnung.id, rechnung.number, 'per E-Mail', 'invoice_email', {invoice_id: rechnung.id, email: adresse, handy: handyFeld.value.trim(), merken: merken.checked, nochmal: schon, muendlich: !wahl.schriftlich, fremd: fremdMarken(wem)});
    };
    /** Einmal fragen: nur, wenn kein Weg gemerkt oder gewählt ist. '' = abgebrochen. */
    const wegFragen = async () => {
      if (wege.includes('mail')) await kontaktHolen();
      const echt = (wege.includes('post') && st.letter.mode === 'live') || (wege.includes('mail') && !!st.versand.live);
      const antwort = await rueckfrage(knopf, {titel: `Rechnung ${rechnung.number} verschicken?`, wahl: wege.map(w => [w, 'Per ' + NAMEN[w]]),
        zeilen: [['Patient', st.patient.name], ['Betrag', betrag], ...(wege.includes('mail') ? [['E-Mail', mailFeld.value.trim() || 'noch nicht eingetragen']] : []),
          ['Folge', !echt ? 'Im Testmodus wird nichts verschickt.' : wege.includes('post') ? 'Post kostet Porto und Druck.' : 'Die Rechnung geht verschlüsselt hinaus.'],
          ['Gemerkt', merken.checked ? 'Ihre Wahl gilt künftig für diesen Patienten.' : '']]});
      return antwort?.wahl || '';
    };
    const versenden = async vorgabe => {
      let ziel = null;
      if (vorgabe && wege.includes(vorgabe)) setzeWeg(vorgabe);
      await sperrend(async () => {
        const mitMerken = merken.checked;
        let weg = gewaehlt();
        if (!weg) {
          weg = await wegFragen();
          if (!weg) return;
          setzeWeg(weg);
          merken.checked = mitMerken;
          Z.rechnungen.gefragt.add(rechnung.id);
        }
        ziel = await (weg === 'mail' ? perMail() : perPost());
      });
      ziel?.focus();
    };
    knopf.onclick = () => versenden('');
    // Wartet der Versand auf „Rückgängig“ (hier, im Sammelversand oder nach einer Rückkehr zu dieser Rechnung): nur diese Knöpfe und Felder ruhen.
    karte.ksVersandStand = () => {
      const wartet = window.ksVersandStand(rechnung.id) !== '', mitMerken = merken.checked;
      zeigen();
      merken.checked = mitMerken;
      knopf.disabled = wartet || Z.beschaeftigt;
      felder.querySelectorAll('input').forEach(i => { i.disabled = wartet; });
    };
    karte.ksVersenden = weg => (wege.includes(weg) ? (versenden(weg), true) : false);   // Direktaufruf aus der Liste
    zeile.append(knopf, felder);
    zeigen();
    if (getippt.merken !== undefined) merken.checked = getippt.merken;
    if (window.ksVersandStand(rechnung.id)) karte.ksVersandStand();
  }

  function rechnungenZeigen() {
    const r = Z.rechnungen, alle = Z.stand.invoices || [];
    r.stempel = rechnungsStempel(Z.stand.invoices);
    const offen = alle.filter(x => !r.spaeter.has(x.id));
    const neu = new Set(r.gesehen === null ? [] : offen.filter(x => !r.gesehen.has(x.id)).map(x => x.id));
    r.gesehen = new Set(alle.map(x => x.id));
    // Wer gerade in einem Feld der Rechnung tippt, tippt danach im selben Feld weiter.
    const aktiv = document.activeElement, wo = aktiv?.dataset?.feld && aktiv.closest('#invoices > .invoice')?.dataset.id;
    feld('invoices').replaceChildren(...offen.map(x => rechnungsKarte(x, neu.has(x.id))));
    if (wo) document.querySelector(`#invoices > .invoice[data-id="${CSS.escape(wo)}"] [data-feld="${CSS.escape(aktiv.dataset.feld)}"]`)?.focus({preventScroll: true});
    feld('invoices-section').hidden = offen.length === 0;
    summeZeigen();
    ansichtMelden();
  }

  // Neue gedruckte Rechnungen erscheinen ohne Neuladen, solange keine Zahlungskarte offen ist. Neu gezeichnet wird nur bei
  // echten Änderungen, sonst verlöre eine gerade gewählte Zahlart (und der Fokus) ihren Platz.
  // true = abgeglichen (oder nichts zu tun), false = gerade nicht möglich (Zahlungskarte offen, beschäftigt, Fehler)
  const rechnungenAbgleichen = async () => {
    if (!Z.stand?.patient) return true;
    if (Z.beschaeftigt || document.hidden || !feld('payment').hidden || document.querySelector('#invoices .ks-frage')) return false;   // offene Rückfrage nie wegzeichnen
    try {
      const frisch = await api('state', {}, true);
      if (rechnungsStempel(frisch.invoices) === Z.rechnungen.stempel) return true;
      Z.stand.invoices = frisch.invoices;
      rechnungenZeigen();
      return true;
    } catch { return false; }
  };
  setInterval(rechnungenAbgleichen, WARTEN_RECHNUNGEN);
  // Klingel: Eine gerade gedruckte Rechnung erscheint nach höchstens etwa 2 s (der Wert kommt ohne Datenbank). In der Startseite fragt
  // nur die Startseite und meldet eine Änderung mit „ks-klingel“ (sonst fragten beide alle 2 s); verpasst = nachholen, ohne Anfrage.
  let klingel = null;
  if (EINGEBETTET) setInterval(async () => { if (Z.klingelOffen && await rechnungenAbgleichen()) Z.klingelOffen = false; }, WARTEN_KLINGEL);
  else setInterval(async () => {
    if (document.hidden || !Z.stand?.patient) return;
    try {
      const antwort = await fetch(BASIS + 'eingang-stand', {credentials: 'same-origin', cache: 'no-store', headers: {'X-Praxisherz-Hintergrund': '1'}});
      if (!antwort.ok) return;
      const stand = (await antwort.json()).stand || '';
      if (klingel !== null && stand !== klingel) await rechnungenAbgleichen();
      // Nur weiterzählen, wenn abgeglichen werden konnte (sonst holt die nächste Runde es nach, z. B. nach dem Schließen der Zahlungskarte)
      if (klingel === null || (!Z.beschaeftigt && feld('payment').hidden)) klingel = stand;
    } catch { /* beim nächsten Mal */ }
  }, WARTEN_KLINGEL);

  // ---- Einbettung in die Startseite: Patientenkarte, Reiter „T2m-Rechnung“ | „IGeL“ ---------------------------------------------

  function reiterSetzen(reiter) {
    const aktiv = reiter === 'igel' ? 'igel' : 'rechnung';
    document.body.dataset.tab = aktiv;
    document.querySelectorAll('.work-tab').forEach(k => k.setAttribute('aria-pressed', String(k.dataset.tab === aktiv)));
  }
  /** Hinterlegter Versandweg für das Abzeichen am Patientennamen: null, wenn es nichts zu versenden gibt; weg '' = nichts hinterlegt. */
  function versandMarke(st) {
    const r = (st.invoices || []).find(x => !Z.rechnungen.spaeter.has(x.id) && x.letter?.postable);
    if (!r || !(st.letter?.enabled || st.versand?.email)) return null;
    const w = r.versand || {}, t2 = Z.t2kontakt?.besuch === Z.besuch ? Z.t2kontakt : {};   // Adresse und Handynummer aus T2med als Vorbelegung
    const rest = {rechnung: r.id, wunsch: w.passwort || '', email: w.email || '', handy: w.handy || '', t2email: t2.email || '', t2handy: t2.telefon || '', sms: !!st.versand?.sms};
    if (!w.gespeichert || !w.weg) return {weg: '', ...rest};
    return {weg: w.weg, duplikat: !!w.duplikat, passwort: w.weg === 'mail' ? (w.passwort || st.versand?.passwort || '') : '', ...rest};
  }
  /** Meldet der Startseite den Patienten bzw. die Ansicht (sie zeigt oben die Patientenkarte). */
  function ansichtMelden() {
    const st = Z.stand;
    if (!EINGEBETTET || !st) return;
    const offen = (st.invoices || []).filter(x => !Z.rechnungen.spaeter.has(x.id)).length;
    const ausT2med = !!st.t2med && !AUS_EINGANG && !st.labor;
    document.body.classList.toggle('t2med-patient', ausT2med);
    if (ausT2med) {
      // Patient aus T2med mit offener Rechnung: wie Rechnungen aus dem Eingang „T2m-Rechnung“ (vorgewählt) und „IGeL“.
      document.body.classList.toggle('rechnung', offen > 0);
      if (offen > 0 && !document.body.dataset.tab) reiterSetzen('rechnung');
    }
    if (ausT2med && Z.t2kontakt?.besuch !== Z.besuch && Z.t2kontaktLaedt !== Z.besuch && versandMarke(st)) {
      // Kontaktdaten einmal je Besuch holen (nur lesen), damit die Versandwahl oben E-Mail und Handynummer schon enthält.
      Z.t2kontaktLaedt = Z.besuch;
      const besuch = Z.besuch;
      api('patient_kontakt', {}, true).then(k => { Z.t2kontakt = {besuch, email: k.email || '', telefon: k.telefon || ''}; }, () => { Z.t2kontakt = {besuch}; }).then(() => ansichtMelden());
    }
    const typ = ausT2med ? 'ks-patient' : AUS_EINGANG || st.labor ? 'ks-ansicht' : 'ks-patient-aus';
    parent.postMessage({
      typ, visit: Z.besuch, name: st.patient.name, geburt: st.patient.birthdate || '', nummer: ausT2med || st.labor ? (st.patient.nummer || '') : '', gdt: !!st.gdt,
      rechnungen: (AUS_EINGANG || ausT2med) ? offen : 0, tab: document.body.dataset.tab || 'rechnung', versand: versandMarke(st),
    }, location.origin);
  }
  // Freie Eingabe: Patient, der oben aus dem Telefonbuch oder von Hand gewählt ist (Praxisherz.patientWahl, sessionStorage „ph-patient“ des Tabs),
  // trägt Name und Geburtsdatum für Beleg und Rechnung ein. „ersetzen“ = auf Wunsch von oben (auch leeren); sonst nur leere Felder füllen.
  function freiPatient(d, ersetzen) {
    if (!Z.stand || !Z.stand.manual) return;
    const name = String(d.name || '').slice(0, 80), geb = /^\d{4}-\d{2}-\d{2}$/.test(d.geburt || '') ? d.geburt : '';
    if (ersetzen || !feld('free-name').value) feld('free-name').value = name;
    if (ersetzen || !feld('free-birth').value) feld('free-birth').value = geb;
    // Patientennummer nur aus dem Telefonbuch: damit trägt die Kasse die Zahlung über den automatischen Abgleich in die Akte ein.
    if (ersetzen || !Z.freiNummer) Z.freiNummer = d.quelle === 'telefonbuch' && /^[0-9]{1,12}$/.test(d.nummer || '') ? String(d.nummer) : '';
    Z.freiName = name;
    Z.vertraege = [];
    vertraegeHolen();
  }
  function freiPatientAusTab() {
    try {
      const p = JSON.parse(sessionStorage.getItem('ph-patient') || 'null');
      if (p && p.quelle) freiPatient({name: p.name, geburt: p.geburtsdatum, quelle: p.quelle, nummer: p.nummer}, false);
    } catch { /* ohne sessionStorage */ }
  }
  window.addEventListener('message', ereignis => {
    const d = ereignis.data;
    if (ereignis.origin !== location.origin || !d) return;
    if (d.typ === 'ks-versand-neu') { Z.rechnungen.weg.clear(); Z.rechnungen.eingaben.clear(); }   // die Wahl oben in der Patientenkarte ist die jüngere
    if (d.typ === 'ks-versand-neu' && Z.beschaeftigt) { Z.nachladen = true; return; }   // nicht mitten im Verschicken
    if (d.typ === 'ks-versand-neu') { laden().catch(() => {}); return; }   // Versandweg wurde oben in der Patientenkarte geändert
    if (d.typ === 'ks-frei-patient') { freiPatient(d, true); return; }      // Patient oben aus dem Telefonbuch/von Hand gewählt oder entfernt
    if (d.typ === 'ks-klingel') { rechnungenAbgleichen().then(ok => { Z.klingelOffen = !ok; }); return; }   // neue Rechnung im Eingang (Startseite)
    if (d.typ !== 'ks-tab') return;
    reiterSetzen(d.tab);
    if (document.body.dataset.tab === 'igel') feld('service-search').focus();
    ansichtMelden();
  });

  // ---- Leistungen, Kombinationen, Warenkorb -----------------------------------------------------------------------------------

  function steuerText(s) {
    const steuer = Z.stand.tax;
    return (s.vat && steuer && !steuer.small_business) ? `inkl. ${(steuer.rate / 100).toLocaleString('de-DE')} % MwSt.` : '';
  }
  function beschreibung(s) {
    const teile = [];
    if (s.goae_code) teile.push(`GOÄ ${s.goae_code} · Faktor ${komma(s.factor)}`);
    const steuer = steuerText(s);
    if (steuer) teile.push(steuer);
    return teile.join(' · ');
  }
  /** Für die Startseite: „in Arbeit“ (Auswahl, Betrag oder Zahlung), damit sie nicht mitten im Vorgang umschaltet. */
  function inArbeitMarkieren() {
    const inArbeit = Z.leistungen.size > 0 || Z.kombis.size > 0 || feld('manual').value.trim() !== '' || !!Z.stand?.payment;
    document.body.dataset.dirty = inArbeit ? '1' : '';
  }
  feld('manual').addEventListener('input', inArbeitMarkieren);

  /** Feld für die Begründung, wenn der Faktor über dem Schwellenwert liegt (vorbelegt mit der festen Begründung). */
  function begruendungsFeld(s) {
    if (Z.begruendungen[s.id] === undefined && s.default_reason) Z.begruendungen[s.id] = s.default_reason;
    const feldText = Object.assign(document.createElement('textarea'), {maxLength: 800, required: true, value: Z.begruendungen[s.id] || ''});
    feldText.oninput = () => { Z.begruendungen[s.id] = feldText.value; Z.startAnfrage = null; };
    const label = knoten('label', 'Begründung für diese Abrechnung (erforderlich)');
    label.append(feldText);
    return label;
  }
  function korbZeigen() {
    vertraegeZeigen();
    inArbeitMarkieren();
    const ids = gewaehlteIds(), zeilen = [];
    feld('basket').hidden = ids.size === 0;
    const rechnung = auswahlRechnung(ids);
    for (const s of rechnung.posten) {
      const zeile = knoten('div', '', 'basket-line'), kopf = knoten('div', '', 'position');
      kopf.append(knoten('span', s.label), knoten('strong', euro(s.price_cents)));
      zeile.append(kopf);
      const text = beschreibung(s);
      if (text) zeile.append(knoten('small', text, 'muted'));
      if (s.hoechstwert) zeile.append(knoten('small', `Einzeln ${euro(s.einzeln_cents)}, im Höchstwert GOÄ ${s.hoechstwert} enthalten`, 'muted hw-hinweis'));
      const ueberSchwelle = s.goae_code && Math.round(Number(s.factor) * 10000) > Z.stand.fee_types[s.fee_type].threshold * 100;
      if (ueberSchwelle) zeile.append(begruendungsFeld(s));
      zeilen.push(zeile);
    }
    for (const h of rechnung.zusatz) {
      const zeile = knoten('div', '', 'basket-line hoechstwert'), kopf = knoten('div', '', 'position');
      kopf.append(knoten('span', `GOÄ ${h.goae_code} · Höchstwert`), knoten('strong', euro(h.price_cents)));
      zeile.append(kopf, knoten('small', `${h.label} (Faktor ${h.factor}). Die ${h.anzahl} Laborleistungen zusammen wären teurer, berechnet wird der Höchstwert.`, 'muted'));
      zeilen.push(zeile);
    }
    feld('basket-lines').replaceChildren(...zeilen);
    summeZeigen();
  }

  /** Suche: Ziffer oder Namensteile (alle Wörter müssen vorkommen); Gewähltes bleibt immer sichtbar. */
  function suchen() {
    const woerter = (feld('service-search').value || '').toLowerCase().split(/\s+/).filter(w => w !== '');
    document.querySelectorAll('#services > label, #groups > label').forEach(zeile => {
      const gewaehlt = zeile.querySelector('input')?.checked;
      const text = zeile.dataset.search || '';
      zeile.hidden = woerter.length > 0 && !gewaehlt && woerter.some(w => !text.includes(w));
    });
    // Zwischenüberschrift (Gruppe) nur, wenn darunter noch etwas sichtbar ist.
    document.querySelectorAll('#services > .cat-head').forEach(kopf => {
      let sichtbar = false;
      for (let n = kopf.nextElementSibling; n && !n.classList.contains('cat-head'); n = n.nextElementSibling) sichtbar ||= !n.hidden;
      kopf.hidden = !sichtbar;
    });
  }

  /** Auswahlzeile (Kästchen, Name mit Zusatz, Preis) für Leistung oder Kombination. */
  function auswahlZeile(titel, zusatz, preis, gewaehlt, wechsel) {
    const zeile = knoten('label', '', 'service');
    const haken = Object.assign(document.createElement('input'), {type: 'checkbox', checked: gewaehlt});
    haken.addEventListener('change', () => { wechsel(haken.checked); Z.startAnfrage = null; korbZeigen(); });
    const name = knoten('span', titel, 'label');
    if (zusatz !== null) name.append(knoten('small', zusatz, 'muted'));
    zeile.append(haken, name, knoten('span', euro(preis), 'price'));
    return zeile;
  }
  /** Zeile in „Leistungen verwalten“ mit Bearbeiten und Löschen. */
  function verwaltungsZeile(text, bearbeiten, loeschen) {
    const zeile = knoten('div', '', 'manage-row');
    // Runde Symbolknöpfe wie überall (Knöpfe A); die Rückfrage beim Löschen bleibt ksRueckfrage, weil die eingebettete Ansicht core.js nicht lädt.
    const stift = knoten('button', '', 'ib'), weg = knoten('button', '', 'ib rot');
    stift.type = weg.type = 'button';
    stift.title = 'Bearbeiten'; weg.title = 'Löschen';
    stift.setAttribute('aria-label', 'Bearbeiten'); weg.setAttribute('aria-label', 'Löschen');
    stift.append(symbol('bearbeiten')); weg.append(symbol('loeschen'));
    stift.onclick = bearbeiten;
    weg.onclick = () => sperrend(() => loeschen(zeile, weg));
    zeile.append(knoten('span', text), stift, weg);
    return zeile;
  }
  function leistungBearbeiten(s) {
    const werte = {
      'service-id': s.id, 'service-label': s.label, 'service-category': s.category || '', 'service-price': kommaBetrag(s.price_cents),
      'service-goae': s.goae_code, 'service-factor': komma(s.factor || '2.3'), 'service-fee-type': s.fee_type,
      'service-reason': s.default_reason || '', 'service-base': s.base_cents ? kommaBetrag(s.base_cents) : '',
    };
    for (const [id, wert] of Object.entries(werte)) feld(id).value = wert;
    feld('service-on-request').checked = !!s.on_request;
    feld('service-vat').checked = !!s.vat;
    feld('goae-fields').open = !!s.goae_code;
    feld('service-target').value = s.base_cents ? feld('service-price').value : '';
    goaeErgebnis('');
    feld('service-save').textContent = 'Änderung speichern';
    feld('edit-reset').hidden = false;
    feld('service-label').focus();
  }

  function leistungenZeigen() {
    const st = Z.stand;
    for (const id of ['services', 'manage-list', 'groups', 'group-list', 'group-members']) feld(id).replaceChildren();
    // Auswahl auf noch vorhandene Einträge beschränken.
    const vorhanden = new Set(st.services.map(s => s.id)), kombisDa = new Set(st.groups.map(k => k.id));
    Z.leistungen = new Set([...Z.leistungen].filter(id => vorhanden.has(id)));
    Z.kombis = new Set([...Z.kombis].filter(id => kombisDa.has(id)));
    feld('groups-section').hidden = st.groups.length === 0;
    feld('empty').hidden = st.services.length > 0;
    const vorschlaege = new Set(['Blutwerte', 'Sonographie', 'Bescheinigungen', 'Beratung', 'Untersuchungen']);
    st.services.forEach(s => { if (s.category) vorschlaege.add(s.category); });
    feld('category-list').replaceChildren(...[...vorschlaege].map(wert => Object.assign(document.createElement('option'), {value: wert})));

    const mitGruppen = st.services.some(s => s.category);
    let gruppe = null;
    for (const s of st.services) {
      const text = beschreibung(s);
      if (mitGruppen && (s.category || '') !== gruppe) {
        gruppe = s.category || '';
        feld('services').append(knoten('div', gruppe || 'Weitere Leistungen', 'cat-head'));
      }
      const zeile = auswahlZeile(s.label, text || null, s.price_cents, Z.leistungen.has(s.id), an => { if (an) Z.leistungen.add(s.id); else Z.leistungen.delete(s.id); });
      zeile.dataset.search = [s.label, s.goae_code, text].join(' ').toLowerCase();
      feld('services').append(zeile);
      const ueberblick = (s.category ? s.category + ' · ' : '') + s.label + ' · ' + euro(s.price_cents) + (text ? ' · ' + text : '');
      feld('manage-list').append(verwaltungsZeile(ueberblick, () => leistungBearbeiten(s), async zeileDerListe => {
        const ja = await rueckfrage(zeileDerListe, {titel: `„${s.label}“ löschen?`, rot: true, ja: 'Ja, löschen',
          zeilen: [['Folge', 'Die Leistung verschwindet aus der Auswahl. Frühere Zahlungen bleiben erhalten.']]});
        if (!ja) return;
        await api('service_delete', {id: s.id});
        formularLeeren();
        await laden();
      }));
      const mitglied = knoten('label', '', 'service');
      mitglied.append(Object.assign(document.createElement('input'), {type: 'checkbox', value: s.id}), knoten('span', s.label, 'label'), knoten('span', euro(s.price_cents), 'price'));
      feld('group-members').append(mitglied);
    }

    for (const k of st.groups) {
      const teile = st.services.filter(s => k.services.includes(s.id));
      const summe = teile.reduce((zwischen, s) => zwischen + s.price_cents, 0);
      const zeile = auswahlZeile(k.label, teile.map(s => s.label).join(', '), summe, Z.kombis.has(k.id), an => { if (an) Z.kombis.add(k.id); else Z.kombis.delete(k.id); });
      zeile.dataset.search = [k.label, ...teile.map(s => s.label + ' ' + s.goae_code)].join(' ').toLowerCase();
      feld('groups').append(zeile);
      feld('group-list').append(verwaltungsZeile(k.label + ' · ' + euro(summe), () => {
        feld('group-id').value = k.id;
        feld('group-label').value = k.label;
        feld('group-members').querySelectorAll('input').forEach(haken => { haken.checked = k.services.includes(haken.value); });
        feld('group-save').textContent = 'Kombination speichern';
        feld('group-reset').hidden = false;
        feld('group-label').focus();
      }, async (_, knopf) => {
        const ja = await rueckfrage(knopf.parentElement, {titel: `Kombination „${k.label}“ löschen?`, rot: true, ja: 'Ja, löschen',
          zeilen: [['Folge', 'Die Einzelleistungen bleiben erhalten.']]});
        if (!ja) return;
        await api('group_delete', {id: k.id});
        kombiLeeren();
        await laden();
      }));
    }
    korbZeigen();
    suchen();
  }

  function steuerWahlZeigen() {
    const steuer = Z.stand.tax || {small_business: false, rate: 1900};
    feld('service-vat-label').textContent = `mit ${(steuer.rate / 100).toLocaleString('de-DE')} % MwSt. (im Preis enthalten)`;
    feld('service-vat').disabled = steuer.small_business;
    const hinweis = feld('service-vat-note');
    hinweis.hidden = !steuer.small_business;
    satzSetzen(hinweis, 'Kleinunternehmerregelung ist eingeschaltet: Rechnungen werden ohne MwSt. erstellt (Einrichtung → Praxisdaten → Steuer).');
  }

  // ---- GOÄ-Rechner: Einfachsatz und Endbetrag → Faktor und Preis (Hilfsfunktionen in goae-calc.js) ---------------------------------

  function goaeErgebnis(text, stufe) {
    const ziel = feld('goae-result');
    ziel.hidden = !text;
    ziel.textContent = text || '';
    ziel.className = stufe ? 'goae-result ' + stufe : 'goae-result';
  }
  /** quelle = 'factor' (Faktor eingegeben → Preis) oder 'target' (Endbetrag eingegeben → Faktor). */
  function goaeRechnen(quelle) {
    const einfach = parseCents(feld('service-base').value);
    const rahmen = Z.stand.fee_types[feld('service-fee-type').value];
    if (!einfach) { goaeErgebnis(''); return; }
    const punkte = goaePunkte(feld('service-goae').value, einfach);
    const hoechst = rahmen.max * 100, schwelle = rahmen.threshold * 100;
    let einheiten, preis;
    if (quelle === 'factor') {
      const faktor = String(feld('service-factor').value).replace(',', '.');
      if (!/^\d(\.\d{1,4})?$/.test(faktor)) { goaeErgebnis('Bitte einen Faktor wie 2,3 oder 2,332 eingeben (höchstens 4 Nachkommastellen).', 'warn'); return; }
      einheiten = factorUnits(faktor);
      preis = fee(einfach, einheiten, punkte);
      feld('service-target').value = kommaBetrag(preis);
    } else {
      const ziel = parseCents(feld('service-target').value);
      if (!ziel) { goaeErgebnis('Gewünschten Endbetrag eintragen, dann wird der Faktor berechnet.'); return; }
      [einheiten, preis] = bestFactor(einfach, ziel, punkte);
      if (einheiten > hoechst) {
        goaeErgebnis(`Über dem Höchstsatz (${commaFactor(hoechst)}-fach): höchstens ${euro(fee(einfach, hoechst, punkte))} möglich. Bitte anderen Endbetrag oder Gebührenrahmen wählen.`, 'error');
        return;
      }
      feld('service-factor').value = commaFactor(einheiten);
    }
    if (einheiten > hoechst) { goaeErgebnis(`Faktor über dem Höchstsatz (${commaFactor(hoechst)}).`, 'error'); return; }
    feld('service-price').value = kommaBetrag(preis);
    const ziel = parseCents(feld('service-target').value);
    const rechenweg = punkte ? `Faktor ${commaFactor(einheiten)} × ${punkte} Punkte × 5,82873 Cent` : `Faktor ${commaFactor(einheiten)} × ${euro(einfach)}`;
    const saetze = [rechenweg + ' = ' + euro(preis) + ' → als Preis übernommen.'];
    if (quelle !== 'factor') {
      if (ziel && preis !== ziel) saetze.push(`Genau ${euro(ziel)} ist auch mit vier Nachkommastellen beim Faktor nicht möglich.`);
      else if (einheiten % 100 !== 0) saetze.push(`Der Faktor hat ${einheiten % 10 === 0 ? '3' : '4'} Nachkommastellen, damit der Betrag genau ${euro(preis)} ergibt.`);
    }
    const ueberSchwelle = einheiten > schwelle;
    if (ueberSchwelle) saetze.push(`Über dem Schwellenwert ${commaFactor(schwelle)}: Bei der Abrechnung ist eine Begründung nötig.`);
    goaeErgebnis(saetze.join(' '), ueberSchwelle ? 'warn' : 'ok');
  }
  for (const [id, quelle] of Object.entries({'service-base': 'target', 'service-target': 'target', 'service-factor': 'factor', 'service-fee-type': 'target'})) {
    feld(id).addEventListener('input', () => goaeRechnen(quelle));
  }
  feld('service-fee-type').addEventListener('change', () => goaeRechnen('target'));
  // Gebührenrahmen gewechselt: liegt der Faktor über dem neuen Höchstsatz, auf den Schwellenwert setzen.
  feld('service-fee-type').addEventListener('change', () => {
    const rahmen = Z.stand.fee_types[feld('service-fee-type').value];
    if (Number(feld('service-factor').value.replace(',', '.')) * 100 > rahmen.max) feld('service-factor').value = komma(String(rahmen.threshold / 100));
  });
  // GOÄ-Verzeichnis: Ziffer oder Stichwort → Vorschlag; „Übernehmen“ füllt Einfachsatz, Rahmen, Faktor und eine leere Bezeichnung.
  const goaeVorschlag = goaeHelfer(feld('service-goae'), eintrag => {
    feld('service-base').value = kommaBetrag(eintrag.cent);
    feld('service-fee-type').value = eintrag.rahmen;
    feld('service-factor').value = goaeStartfaktor(eintrag, Z.stand.fee_types);
    if (!feld('service-label').value.trim()) feld('service-label').value = goaeKurz(eintrag.text, 160);
    feld('goae-fields').open = true;
    goaeRechnen('factor');
  });
  feld('service-goae').addEventListener('input', () => { if (parseCents(feld('service-base').value)) goaeRechnen('factor'); });

  function formularLeeren() {
    goaeErgebnis('');
    goaeVorschlag.hide();
    feld('service-form').reset();
    feld('service-id').value = '';
    feld('goae-fields').open = false;
    feld('service-save').textContent = 'Leistung hinzufügen';
    feld('edit-reset').hidden = true;
  }
  function kombiLeeren() {
    feld('group-form').reset();
    feld('group-id').value = '';
    feld('group-save').textContent = 'Kombination hinzufügen';
    feld('group-reset').hidden = true;
  }
  function verwaltungZeigen(an) {
    if (an) goaeVerzeichnis().catch(() => {});
    feld('manager').hidden = !an;
    feld('manage-toggle').setAttribute('aria-expanded', String(an));
    if (an) feld('manager').scrollIntoView({behavior: 'smooth', block: 'nearest'});
  }

  // ---- Terminal (ein Gerät für mehrere Arbeitsplätze) --------------------------------------------------------------------------

  /** Zustände, in denen eine Kartenzahlung ungeklärt ist und sich von Hand als „nicht bezahlt“ vermerken lässt. */
  const UNGEKLAERT = ['unknown', 'cancel_requested'];

  function terminalZeigen() {
    const t = Z.terminal, laufend = Z.stand.reader_payment;
    clearTimeout(t.timer);
    const auswahlZu = feld('selection').hidden;
    feld('reader-busy').hidden = auswahlZu || (!laufend && !t.meldung);
    const abbruchAngefragt = laufend?.payment_status === 'cancel_requested';
    feld('reader-title').textContent = !laufend ? 'Terminal bereit' : abbruchAngefragt ? 'Abbruch wird geprüft' : 'Terminal belegt';
    feld('reader-description').textContent = laufend
      ? euro(laufend.amount_cents) + ' · ' + (laufend.error_message || t.meldung || 'Hier läuft noch ein anderer Vorgang. Sie können ihn am Terminal abbrechen.')
      : t.meldung;
    feld('reader-reference').textContent = laufend?.reference || '';
    feld('reader-reference').hidden = !laufend;
    for (const id of ['reader-cancel', 'reader-status']) Object.assign(feld(id), {hidden: !laufend, disabled: Z.beschaeftigt || t.pruefen});
    feld('reader-cancel').textContent = abbruchAngefragt ? 'Abbruch erneut anfragen' : 'Anderen Vorgang abbrechen';
    // Ungeklärter Vorgang (Start ohne Antwort, Abbruch ohne Bestätigung): mit dem Recht zum Stornieren von Hand beenden.
    Object.assign(feld('reader-nicht-bezahlt'), {hidden: !laufend || !Z.stand.nicht_bezahlt || !UNGEKLAERT.includes(laufend.payment_status), disabled: Z.beschaeftigt || t.pruefen});
    if (laufend && !auswahlZu && !t.pruefen) t.timer = setTimeout(terminalAbfragen, WARTEN_TERMINAL);
  }
  /** „Am Terminal geprüft: nicht bezahlt“ für die eigene Zahlung oder den fremden Vorgang der Terminalanzeige (mit Rückfrage). */
  async function nichtBezahlt(anker, zahlung) {
    if (!zahlung) return;
    const ja = await rueckfrage(anker, {titel: 'Zahlung als nicht bezahlt vermerken?', rot: true, ja: 'Ja, nicht bezahlt', zeilen: [
      ['Betrag', euro(zahlung.amount_cents)],
      ['Vorher prüfen', 'Das Terminal zeigt keine laufende und keine erfolgreiche Zahlung.'],
      ['Folge', 'Die Zahlung gilt als nicht erfolgt, das Terminal wird wieder frei. Der Vermerk wird mit Ihrem Anmeldenamen protokolliert.']]});
    if (!ja) return;
    const antwort = await api('karte_nicht_bezahlt', {payment_id: zahlung.id});
    if (antwort.payment && Z.stand.payment?.id === antwort.payment.id) Z.stand.payment = antwort.payment;
    Z.stand.reader_payment = antwort.reader_payment;
    Z.terminal.meldung = '';
    meldung(antwort.message, true);
  }
  /** Stand des fremden Vorgangs holen (reader_status) oder seinen Abbruch anfragen (reader_cancel). */
  async function terminalAktion(aktion) {
    const id = Z.stand.reader_payment?.id;
    if (!id) return;
    const antwort = await api(aktion, {payment_id: id});
    if (Z.stand.reader_payment?.id !== id) return;   // inzwischen ein anderer Vorgang
    Z.stand.reader_payment = antwort.reader_payment;
    Z.terminal.meldung = antwort.message;
  }
  async function terminalAbfragen() {
    const t = Z.terminal;
    if (Z.beschaeftigt || t.pruefen) { t.timer = setTimeout(terminalAbfragen, WARTEN_TERMINAL); return; }
    t.pruefen = true;
    terminalZeigen();
    try {
      await terminalAktion('reader_status');
    } catch (fehler) {
      t.meldung = fehler.message;
    } finally {
      t.pruefen = false;
      terminalZeigen();
      summeZeigen();
    }
  }

  // ---- Zahlungskarte -----------------------------------------------------------------------------------------------------------

  const KARTEN_KNOEPFE = ['document', 'document-steht', 'receipt', 'receipt-mail', 'receipt-print', 'receipt-share', 'retry', 'discard', 'cancel', 'nicht-bezahlt', 'mock-controls',
    'mock-fhir-label', 'transfer-box', 'confirm-transfer', 'switch-card', 'switch-cash', 'switch-transfer', 'switch-later', 'naechste', 'stornieren', 'storno-pdf', 'storno-druck'];

  /** Überschrift nach der Zahlung (Entwurf A): „Bezahlt · 75,88 € mit Karte“. */
  const bezahltTitel = z => 'Bezahlt · ' + euro(z.amount_cents) + ({cash: ' bar', transfer: ' per Überweisung'}[z.method] || ' mit Karte');

  /**
   * Liste nach der Zahlung (Entwurf A): was erledigt ist – Rechnung gedruckt (auch „schon vor der Zahlung, nicht erneut“),
   * Beleg von selbst gedruckt, Eintrag in der T2med-Akte. Nur Zustände, keine Patientendaten.
   */
  function fertigListe(z) {
    const st = Z.stand, zeilen = [];
    const zeile = (stufe, text, unter = '') => {
      const li = knoten('li', '', 'fl-' + stufe), zeichen = knoten('span', '', 'fl-i'), inhalt = knoten('div');
      zeichen.append(symbol({ok: 'haken', err: 'schliessen'}[stufe] || 'uhr'));
      inhalt.append(knoten('div', text));
      if (unter) inhalt.append(knoten('div', unter, 'muted small'));
      li.append(zeichen, inhalt);
      zeilen.push(li);
    };
    const d = z.invoice_print;
    if (d?.status === 'done' && d.vorher) zeile('ok', 'Rechnung gedruckt', d.info.replace(/^Schon vor der Zahlung gedruckt um/, 'schon vor der Zahlung um') + ' – nicht erneut gedruckt');
    else if (d?.status === 'done') zeile('ok', 'Rechnung gedruckt', d.info);
    else if (d?.status === 'simulated') zeile('ok', 'Rechnung aufbereitet (Testmodus, nichts gedruckt)', d.info);
    else if (d?.status === 'failed') zeile('err', 'Rechnung nicht gedruckt', d.error);
    else if (d) zeile('warte', 'Rechnung wird gedruckt …', d.label);
    const b = z.beleg_auto, belegName = z.method === 'card' ? 'Kartenbeleg' : 'Quittung';
    if (b === 'submitted') zeile('ok', belegName + ' gedruckt', z.beleg_am || 'Bondrucker');
    else if (b === 'simulated') zeile('ok', belegName + ' im Testmodus nachgestellt (nichts gedruckt)');
    else if (b === 'unknown') zeile('err', belegName + ': Druck nicht bestätigt', (z.beleg_am || 'Drucker') + ' prüfen, bevor erneut gedruckt wird.');
    else if (b) zeile('warte', belegName + ' wird gedruckt …');
    if ((!st.manual && !st.ohne_akte) || st.akte_ohne_aufruf) {
      if (z.doc_status === 'written') zeile('ok', st.fhir_mock ? 'Testdokumentation gespeichert (nichts in T2med geschrieben)' : 'In der T2med-Akte dokumentiert', z.akte_weg || '');
      else zeile('warte', 'Noch nicht in der T2med-Akte', st.auto_dokument ? 'wird eingetragen …' : 'mit „' + feld('document').textContent + '“');
    }
    feld('fertig-liste').replaceChildren(...zeilen);
    feld('fertig-liste').hidden = zeilen.length === 0;
  }

  /**
   * Einstellung „Nach der Zahlung“ (ablauf.weiter): Ist der Vorgang abgeschlossen, geht die eingebettete Kasse nach 15 s (bzw. 3 s bei
   * „gleich“) von selbst zur nächsten offenen Rechnung – wie ein Klick auf den Knopf. „Hier bleiben“ oder ein anderer Knopf hält das an.
   */
  function weiterPlanen(z) {
    const art = Z.stand.ablauf?.weiter || 'stehen', hinweis = feld('weiter-hinweis');
    const fertig = EINGEBETTET && z.doc_status === 'written' && !z.storno && !feld('naechste').hidden;
    if (!fertig || art === 'stehen' || Z.weiterGestoppt === z.id) {
      if (Z.weiterFuer !== z.id || !fertig || Z.weiterGestoppt === z.id) { clearInterval(Z.weiterUhr); hinweis.hidden = true; Z.weiterFuer = null; }
      return;
    }
    if (Z.weiterFuer === z.id) return;
    Z.weiterFuer = z.id;
    let rest = art === 'sofort' ? 3 : 15;
    const zeigen = () => { feld('weiter-text').textContent = `Geht in ${rest} s von selbst weiter`; };
    zeigen();
    hinweis.hidden = false;
    clearInterval(Z.weiterUhr);
    Z.weiterUhr = setInterval(() => {
      if (Z.stand.payment?.id !== z.id || feld('payment').hidden) { clearInterval(Z.weiterUhr); hinweis.hidden = true; Z.weiterFuer = null; return; }
      rest -= 1;
      if (rest > 0) { zeigen(); return; }
      clearInterval(Z.weiterUhr);
      hinweis.hidden = true;
      feld('naechste').click();
    }, 1000);
  }
  const weiterStoppen = () => { if (Z.weiterFuer) Z.weiterGestoppt = Z.weiterFuer; clearInterval(Z.weiterUhr); feld('weiter-hinweis').hidden = true; };
  feld('weiter-stopp').onclick = weiterStoppen;
  feld('naechste').after(feld('weiter-hinweis'));   // Hinweis direkt unter dem Knopf „Nächste offene Rechnung“
  feld('payment').addEventListener('click', ereignis => {
    const knopf = ereignis.target.closest('button');
    if (knopf && knopf.id !== 'naechste' && knopf.id !== 'weiter-stopp') weiterStoppen();
  });

  /** Zahlung kommt ohne Aufruf aus T2med nicht in die Akte: Grund und direkter Weg zur Einstellung der Basis (App::akteHinweis). */
  function akteHinweis(ziel) {
    const grund = Z.stand.akte_hinweis;
    if (!grund) return;
    if (grund === 'anmeldung') {
      const satz = document.createElement('span');
      satz.textContent = ' Für den Eintrag in die Akte fehlt die Anmeldung bei T2med (Einrichtung → T2med → Anmeldung ohne Aufruf aus der Akte). Ohne Zugriff bitte den Admin fragen.';
      ziel.append(satz);
      return;
    }
    const verweis = document.createElement('a');
    verweis.target = '_top'; verweis.className = 'ziel';
    verweis.href = '/verwaltung/t2med?reiter=zugang#zugang-kasse';
    verweis.textContent = 'Eintrag ohne Aufruf aus der Akte einschalten';
    ziel.append(' ', verweis);
  }

  /** Titel, Text und Zeichen der Zahlungskarte; blendet nebenbei die passenden Knöpfe ein. */
  function kartenInhalt(z) {
    const st = Z.stand, zeigen = id => { feld(id).hidden = false; };
    feld('retry').textContent = z.storno ? 'Neu kassieren' : 'Erneut versuchen';
    if (z.storno) {
      zeigen('storno-pdf');
      feld('storno-druck').hidden = !st.printing_enabled;
      // Nach dem Akteneintrag ist der Vorgang zu: neu kassieren geht dann über die Rechnungsliste bzw. „Neu“.
      if (z.doc_status !== 'written' && !st.completed) zeigen('retry'); else if (EINGEBETTET) zeigen('naechste');
      return ['Rechnung storniert', `Stornorechnung ${z.storno.number}. ` + (z.payment_status === 'successful' ? window.ksRueckzahlung(z.method) : 'Bezahlt war noch nichts; der Patient braucht nicht zu überweisen.')
        + (z.t2med_invoice ? ' Die T2med-Rechnung ist wieder offen.' : ''), '×'];
    }
    if (z.payment_status === 'successful') feld('stornieren').hidden = !st.storno;   // bezahlt: nur mit dem Recht „Rechnungen stornieren“
    if (z.doc_status === 'written') {
      const text = st.manual ? 'Die manuelle Zahlung ist abgeschlossen. Dieses Fenster kann geschlossen werden.'
        : st.akte_ohne_aufruf && z.error_message ? 'Die Zahlung ist abgeschlossen. Der Eintrag in T2med fehlt, siehe Hinweis.'
        : st.akte_ohne_aufruf ? 'Die Zahlung wurde ohne Aufruf aus der Akte in T2med dokumentiert. Dieses Fenster kann geschlossen werden.'
        : st.ohne_akte ? 'Die Zahlung ist abgeschlossen. In T2med wurde nichts dokumentiert.'
        : st.fhir_mock ? 'Testdokumentation gespeichert. Es wurde nichts in t2med geschrieben. Dieses Fenster kann geschlossen werden.'
          : EINGEBETTET ? '' : 'Die Zahlung wurde in t2med dokumentiert. Dieses Fenster kann geschlossen werden.';
      // In der Startseite: gleich weiter zur nächsten offenen Rechnung (ein Klick statt in der Liste suchen)
      if (EINGEBETTET) zeigen('naechste');
      return [bezahltTitel(z), text, '✓'];
    }
    if (z.payment_status === 'successful') {
      const unklar = z.doc_status === 'unknown' || z.doc_status === 'writing';
      zeigen('document');
      if (unklar) zeigen('document-steht');
      feld('document').textContent = unklar ? 'Nein, erneut schreiben' : st.akte_ohne_aufruf ? 'Abschließen und in T2med eintragen' : st.manual || st.ohne_akte ? 'Vorgang abschließen' : 'Dokumentation in der Akte';
      feld('mock-fhir-label').hidden = !st.mock;
      feld('mock-fhir-fail').checked = st.mock_document_fail;
      if (unklar) return ['Steht der Eintrag in T2med?', bezahltTitel(z) + '. Es ist nicht sicher, ob die Zahlung in der Akte angekommen ist. Bitte dort nachsehen.', '?'];
      return [bezahltTitel(z), st.manual ? 'Mit „Vorgang abschließen“ ist die manuelle Zahlung erledigt. In T2med wird nichts dokumentiert.'
        : st.akte_ohne_aufruf ? 'Mit „Abschließen und in T2med eintragen“ kommt die Zahlung ohne Aufruf aus der Akte in T2med (nur wenn Name und Geburtsdatum – bei Patienten aus dem Verzeichnis auch die Patientennummer – dort eindeutig passen).'
        : st.ohne_akte ? 'Mit „Vorgang abschließen“ ist die Zahlung erledigt. In T2med wird nichts dokumentiert.'
        : 'Mit „Dokumentation in der Akte“ wird die Zahlung in t2med dokumentiert und der Vorgang abgeschlossen.', '✓'];
    }
    if (z.payment_status === 'transfer_open') {
      ueberweisungZeigen(z);
      ['confirm-transfer', 'switch-cash', 'cancel'].forEach(zeigen);
      feld('switch-card').hidden = !z.invoice_number;
      feld('switch-card').textContent = 'Jetzt mit Karte bezahlen';
      feld('cancel').textContent = z.invoice_number ? 'Rechnung stornieren' : 'Überweisung abbrechen';
      return ['Rechnung ausgestellt, Überweisung offen', 'Der Patient überweist mit den Kontodaten oder dem QR-Code. Ist das Geld da, bestätigen Sie es hier oder später unter „Vorgänge“.'
        + (z.invoice_number ? ' Zahlt er doch mit Karte oder bar, bleibt die Rechnungsnummer dieselbe.' : ''), 'ueberweisung'];
    }
    if (z.offene_rechnung && ['failed', 'cancelled'].includes(z.payment_status)) {
      // Die Rechnung ist schon beim Patienten: Sie bleibt mit ihrer Nummer offen, nur dieser Versuch ist gescheitert.
      ['switch-card', 'switch-cash', 'discard'].forEach(zeigen);
      feld('switch-card').textContent = 'Erneut mit Karte versuchen';
      feld('discard').textContent = 'Zurück zur Überweisung';
      return [z.payment_status === 'failed' ? 'Zahlung nicht erfolgt' : 'Zahlung abgebrochen', `Rechnung ${z.offene_rechnung} bleibt als Überweisung offen, bis sie bezahlt oder storniert ist.`, '×'];
    }
    if (z.payment_status === 'failed' || z.payment_status === 'cancelled') {
      feld('discard').textContent = 'Verwerfen';
      ['retry', 'switch-cash'].forEach(zeigen);
      feld('discard').hidden = !z.discardable;
      feld('switch-transfer').hidden = !st.bank_ready || !!z.t2med_invoice;
      feld('switch-later').hidden = !z.t2med_invoice;
      return [z.payment_status === 'failed' ? 'Zahlung nicht erfolgt' : 'Zahlung abgebrochen', 'Sie können die Zahlung erneut starten oder die Zahlart wechseln.', '×'];
    }
    // Läuft noch (oder Stand ungeklärt): regelmäßig nachfragen.
    zeigen('cancel');
    feld('cancel').textContent = 'Zahlung abbrechen';
    feld('nicht-bezahlt').hidden = !st.nicht_bezahlt || st.mock || !UNGEKLAERT.includes(z.payment_status);
    feld('mock-controls').hidden = !st.mock;
    Z.zahlTimer = setTimeout(zahlungAbfragen, WARTEN_ZAHLUNG);
    const titel = ['unknown', 'starting'].includes(z.payment_status) ? 'Zahlung wird geprüft' : z.payment_status === 'cancel_requested' ? 'Abbruch wird geprüft' : 'Zahlung läuft';
    return [titel, 'Bitte den Hinweisen am Terminal folgen. Dieses Fenster bis zum Abschluss geöffnet lassen.', '…'];
  }

  function zahlungZeigen() {
    const z = Z.stand.payment, sichtbar = !!z && !Z.neuWaehlen;
    feld('selection').hidden = sichtbar;
    window.ksLabor?.zeigen(sichtbar ? {labor: null} : Z.stand, LABOR);
    if (Z.stand.labor) document.body.classList.add('labor');
    // Zusatzwerte: Was am Termin zu beachten ist („Bitte Rückzahlung prüfen“), steht auch über der Zahlung
    const zuBeachten = (sichtbar && !z.storno && Z.stand.labor?.hinweise) || [];
    feld('labor-hinweise').replaceChildren(...zuBeachten.map(t => knoten('p', t, 'la-hinweis')));
    feld('labor-hinweise').hidden = zuBeachten.length === 0;
    feld('payment').hidden = !sichtbar;
    const erfolgreich = sichtbar && z.payment_status === 'successful' && !z.storno;   // storniert: eigene Ansicht (kartenInhalt)
    feld('receipt-data-note').hidden = !erfolgreich || !z.local_receipt;
    terminalZeigen();
    if (sichtbar) verwaltungZeigen(false);
    KARTEN_KNOEPFE.forEach(id => { feld(id).hidden = true; });
    if (!sichtbar || Z.bonFuer !== z.id) { feld('receipt-print-status').hidden = true; feld('receipt-print').textContent = 'Beleg drucken'; }
    if (!erfolgreich || Z.teilen?.paymentId !== z.id) { feld('receipt-share-panel').hidden = true; Z.teilen = null; }
    if (!erfolgreich || Z.empfaenger?.paymentId !== z.id) {
      Z.empfaenger = null;
      Z.mailAnfrage = null;
      feld('receipt-email').value = '';
      mailStand('');
    }
    clearTimeout(Z.zahlTimer);
    if (!sichtbar) return;

    // Bar oder per Überweisung bezahlte T2med-Rechnung: Quittung statt Rechnungsbeleg, kein SumUp-Link.
    const quittung = (z.method === 'cash' || z.method === 'transfer') && !z.local_receipt;
    const offen = z.payment_status === 'transfer_open';
    const beleg = feld('receipt'), druck = feld('receipt-print');
    beleg.hidden = !erfolgreich && !offen && !(z.storno && z.local_receipt);
    beleg.textContent = z.storno ? 'Stornierte Rechnung als PDF' : offen ? (z.invoice_number ? 'Rechnung mit Überweisungsdaten als PDF' : 'Überweisungsdaten als PDF') : quittung ? 'Quittung als PDF' : z.local_receipt ? 'Rechnung / Leistungsbeleg als PDF' : 'Zahlungsbeleg / PDF';
    feld('receipt-share').hidden = !erfolgreich || quittung;
    beleg.className = (z.invoice_print?.status === 'aus' ? 'primary' : 'secondary') + ' wide';
    druck.hidden = (!erfolgreich && !offen) || !Z.stand.printing_enabled;
    if (!druck.hidden && offen) druck.textContent = z.invoice_number ? 'Rechnung mit Überweisungsdaten drucken' : 'Überweisungsdaten drucken';
    if (!druck.hidden && quittung) druck.textContent = 'Quittung drucken';
    if (z.quittung_message) Z.quittung[z.id] = z.quittung_message;
    if (quittung && Z.quittung[z.id] && Z.bonFuer !== z.id && !z.beleg_auto) bonStand('Quittung: ' + Z.quittung[z.id]);
    if (!druck.hidden && erfolgreich && ['submitted', 'simulated'].includes(z.beleg_auto) && Z.bonFuer !== z.id) druck.textContent = 'Beleg noch einmal drucken';
    druck.title = Z.stand.print?.receipt_am ? druck.textContent + Z.stand.print.receipt_am : '';
    if (erfolgreich) mailKnopfZeigen();
    ablageZeigen(z);
    rechnungsdruckZeigen(z);
    // Nach der Zahlung (Entwurf A): grüne Karte, Betrag steht in der Überschrift, darunter die Liste des Erledigten.
    feld('payment').classList.toggle('fertig', erfolgreich);
    feld('payment-amount').hidden = erfolgreich;
    if (erfolgreich) { fertigListe(z); feld('invoice-print-status').hidden = true; } else feld('fertig-liste').hidden = true;
    feld('payment-amount').textContent = euro(z.amount_cents);
    feld('payment-reference').textContent = z.t2med_invoice ? 'T2med-Rechnung ' + z.t2med_invoice : z.invoice_number ? 'Rechnung ' + z.invoice_number + (z.invoice_date ? ' vom ' + datumDE(z.invoice_date) : '') : z.offene_rechnung ? 'zu Rechnung ' + z.offene_rechnung : z.reference;
    const technik = /\s*\((HTTP \d{3})\)/.exec(z.error_message || '');
    satzSetzen(feld('payment-error'), (z.error_message || '').replace(technik?.[0] || '', ''));
    Object.assign(feld('payment-error'), {hidden: !z.error_message, title: technik ? 'Technische Angabe für den Admin: ' + technik[1] : ''});
    const [titel, text, zeichen] = kartenInhalt(z);
    feld('payment-title').textContent = titel;
    feld('payment-description').textContent = text;
    if (erfolgreich) akteHinweis(feld('payment-description'));
    if (zeichen === 'ueberweisung') feld('status-symbol').replaceChildren(symbol(zeichen, 'ico gross'));
    else feld('status-symbol').textContent = zeichen;
    autoDokument(z);
    weiterPlanen(z);
  }

  /**
   * Einstellung „Nach der Bezahlung automatisch in T2med eintragen“ (fhir.auto_document): sobald die Zahlung erfolgreich ist, schreibt die
   * Kasse den Eintrag selbst – wie ein Klick auf „Dokumentation in der Akte“. Je Zahlung nur ein Versuch; ungeklärte Schreibversuche und
   * Fehler bleiben beim Knopf (dort mit Rückfrage), damit nichts doppelt in der Akte steht.
   */
  function autoDokument(z) {
    const st = Z.stand;
    if (!st.auto_dokument || !z || z.payment_status !== 'successful' || z.doc_status === 'written' || z.doc_status === 'unknown' || z.doc_status === 'writing') return;
    if ((st.manual || st.ohne_akte) && !st.akte_ohne_aufruf) return;
    Z.autoVersucht = Z.autoVersucht || new Set();
    if (Z.autoVersucht.has(z.id) || feld('document').hidden) return;
    Z.autoVersucht.add(z.id);
    setTimeout(() => { if (!feld('document').hidden && Z.stand.payment?.id === z.id) feld('document').click(); }, 0);
  }

  function ueberweisungZeigen(z) {
    const u = z.transfer;
    feld('transfer-box').hidden = !u;
    if (!u) return;
    // Das SVG erzeugt der eigene Server (Qr::svg); es enthält nur Formen.
    feld('transfer-qr').innerHTML = u.qr_svg;
    const angaben = [['Empfänger', u.holder], ['IBAN', u.iban], ['BIC', u.bic], ['Bank', u.bank], ['Betrag', euro(z.amount_cents)], ['Verwendungszweck', u.purpose]];
    feld('transfer-data').replaceChildren(...angaben.filter(([, wert]) => wert).flatMap(([name, wert]) => [knoten('dt', name), knoten('dd', wert)]));
  }

  async function zahlungAbfragen() {
    if (Z.beschaeftigt) { Z.zahlTimer = setTimeout(zahlungAbfragen, WARTEN_ZAHLUNG); return; }
    try {
      Z.stand.payment = await api('status', {payment_id: Z.stand.payment.id}, true);
      zahlungZeigen();
    } catch (fehler) {
      meldung(fehler.message);
      Z.zahlTimer = setTimeout(zahlungAbfragen, 5000);
    }
  }

  // ---- Rechnungsdruck nach der Zahlung (Einstellung: Einstellungen → Was gedruckt wird) -----------------------------------------------------------------------

  /**
   * Hilfsaufträge nach erfolgreicher Zahlung (Rechnung drucken, Rechnungs-PDF ablegen): Der Server erledigt jeden höchstens
   * einmal; hier wird jeder pro Zahlung einmal von selbst angestoßen, danach nur per Knopf.
   */
  async function nachauftrag(aktion, daten, fehlerText, statusId, knopfId) {
    const id = daten.payment_id;
    try {
      const antwort = await api(aktion, daten);
      if (Z.stand.payment?.id === id) { Z.stand.payment = antwort; zahlungZeigen(); }
    } catch (fehler) {
      if (Z.stand.payment?.id !== id) return;
      feld(statusId).textContent = fehlerText + fehler.message;
      feld(knopfId).hidden = false;
    }
  }
  const rechnungDrucken = (id, nochmal) => nachauftrag('invoice_print', {payment_id: id, again: nochmal}, 'Rechnung nicht gedruckt: ', 'invoice-print-status', 'invoice-print');
  const rechnungAblegen = id => nachauftrag('invoice_export', {payment_id: id}, 'Rechnungs-PDF nicht abgelegt: ', 'invoice-export-status', 'invoice-export');

  function rechnungsdruckZeigen(z) {
    // „Rechnung drucken“ bei Zusatzwerten zur Blutabnahme: Der Druck läuft schon, solange die Überweisung aussteht
    const d = !z.storno && (z.payment_status === 'successful' || (z.payment_status === 'transfer_open' && Z.stand.labor)) ? z.invoice_print : null;
    feld('invoice-print-status').hidden = !d;
    feld('invoice-print').hidden = !d || ['pending', 'aus'].includes(d.status);
    if (!d) return;
    feld('invoice-print').textContent = d.status === 'failed' ? 'Rechnung erneut drucken' : 'Rechnung nochmals drucken';
    feld('invoice-print').title = d.label || '';
    feld('invoice-print-status').textContent = {
      done: 'Rechnung gedruckt: ' + d.info,
      simulated: 'Testmodus – Rechnung aufbereitet, nicht gedruckt (' + d.info + ').',
      failed: 'Rechnung nicht gedruckt: ' + d.error,
      aus: 'Nicht gedruckt: ' + d.error + ' Bitte das PDF öffnen.',
    }[d.status] || 'Rechnung wird gedruckt (' + d.label + ') …';
    if (d.status === 'pending' && !Z.druckVersucht.has(z.id)) { Z.druckVersucht.add(z.id); rechnungDrucken(z.id, false); }
  }
  function ablageZeigen(z) {
    const a = z.payment_status === 'successful' && !z.storno ? z.invoice_export : null;
    feld('invoice-export-status').hidden = !a;
    feld('invoice-export').hidden = !a || a.status !== 'failed';
    if (!a) return;
    feld('invoice-export-status').textContent = a.status === 'done' ? 'Rechnungs-PDF im Netzwerkordner abgelegt: ' + a.path
      : a.status === 'failed' ? 'Rechnungs-PDF nicht abgelegt: ' + a.error : 'Rechnungs-PDF wird im Netzwerkordner abgelegt …';
    if (a.status === 'pending' && !Z.ablageVersucht.has(z.id)) { Z.ablageVersucht.add(z.id); rechnungAblegen(z.id); }
  }
  beiKlick('invoice-print', async () => {
    // Zweiter Druck nur nach Rückfrage (Wunsch des Nutzers 19.12.2026); nach einem Fehlschlag ohne Frage.
    const d = Z.stand.payment.invoice_print;
    if (d?.status !== 'failed' && !await rueckfrage(feld('invoice-print').parentElement, {titel: 'Noch einmal drucken?', ja: 'Ja, noch einmal drucken',
      zeilen: [['Stand', 'Die Rechnung wurde schon gedruckt.']]})) return;
    rechnungDrucken(Z.stand.payment.id, true);
  });
  beiKlick('invoice-export', () => rechnungAblegen(Z.stand.payment.id));

  /** „An die Kasse“ aus einem anderen Modul: genannte Leistungen anhaken, einmal und nur für die Ansicht, die gleich danach öffnet (nie für eine Rechnung aus dem Eingang). */
  function vorwahlUebernehmen() {
    let v = null;
    try { v = JSON.parse(sessionStorage.getItem('ks-vorwahl') || 'null'); sessionStorage.removeItem('ks-vorwahl'); } catch { /* ohne sessionStorage */ }
    if (!v || !Array.isArray(v.ids) || !(Date.now() - v.zeit < 60000) || AUS_EINGANG || Z.stand.payment) return;
    const da = v.ids.filter(id => Z.stand.services.some(s => s.id === id));
    da.forEach(id => Z.leistungen.add(id));
    Z.vorwahl = da.length > 0;
    if (da.length < v.ids.length) meldung('Eine hinterlegte Leistung gibt es nicht mehr. Bitte hier von Hand wählen und in Sono unter „Bausteine“ neu hinterlegen.');
  }

  // ---- Laden ----------------------------------------------------------------------------------------------------------------

  async function laden() {
    Z.nachladen = false;
    const st = Z.stand = await api('state');
    Z.marke = st.csrf;
    feld('welcome').hidden = true;
    feld('workspace').hidden = false;
    const modus = feld('mode');
    modus.hidden = !st.mock && !st.fhir_mock;
    modus.textContent = st.mock ? 'TESTMODUS' : st.fhir_mock ? 'T2MED TESTMODUS' : '';
    modus.classList.toggle('test', modus.textContent.includes('TESTMODUS'));
    feld('patient-name').textContent = st.patient.name;
    document.querySelector('.patient .eyebrow').textContent = st.manual ? 'OHNE PATIENTENAKTE' : 'AKTUELLER PATIENT';
    feld('patient-link').hidden = !st.t2med;
    // Leistungen verwalten nur mit dem Recht dafür (der Server prüft es ebenfalls).
    feld('manage-toggle').hidden = !st.katalog;
    feld('catalog-gear').hidden = feld('empty-neu').hidden = !st.katalog;
    feld('empty-admin').hidden = !!st.katalog;
    if (!st.katalog) feld('manager').hidden = true;
    feld('patient-birth').textContent = st.patient.birthdate ? 'Geboren am ' + datumDE(st.patient.birthdate) : '';
    feld('free-patient').hidden = !st.manual;
    try { document.body.classList.toggle('patient-oben', EINGEBETTET && !!st.manual && !!window.parent.document.getElementById('pk-wahl')); } catch { /* fremder Rahmen */ }
    if (st.manual && !Z.freiGefuellt) { Z.freiGefuellt = true; freiPatientAusTab(); }
    feld('practice-hint').hidden = st.local_receipts;
    const datum = feld('service-date');
    if (!datum.value) datum.value = st.today;
    datum.max = st.today;
    if (!st.manual) Z.vertraege = st.vertraege || [];
    steuerWahlZeigen();
    if (!Z.geladen) vorwahlUebernehmen();
    leistungenZeigen();
    rechnungenZeigen();
    zahlungZeigen();
    inArbeitMarkieren();
    if (Z.vorwahl) { Z.vorwahl = false; reiterSetzen('igel'); }
    // Startseite: Rechnungsliste aktualisieren – nicht beim ersten Laden, die Startseite hat die Liste gerade erst geholt.
    if (EINGEBETTET && Z.geladen) parent.postMessage('ks-refresh', location.origin);
    Z.geladen = true;
    ansichtMelden();
  }

  // ---- Eingaben der Auswahl ----------------------------------------------------------------------------------------------------

  feld('manual').addEventListener('input', () => { Z.startAnfrage = null; summeZeigen(); });
  feld('service-date').oninput = () => { Z.startAnfrage = null; };
  feld('manage-toggle').onclick = () => verwaltungZeigen(feld('manager').hidden);
  feld('manage-close').onclick = () => verwaltungZeigen(false);
  feld('edit-reset').onclick = formularLeeren;
  feld('group-reset').onclick = kombiLeeren;
  feld('service-search').addEventListener('input', suchen);
  feld('service-form').onsubmit = ereignis => {
    ereignis.preventDefault();
    sperrend(async () => {
      goaePruefen(feld('service-goae').value);
      const wert = id => feld(id).value;
      await api('service_save', {
        id: wert('service-id'), label: wert('service-label'), category: wert('service-category'), price: wert('service-price'),
        goae_code: wert('service-goae'), factor: wert('service-factor'), fee_type: wert('service-fee-type'),
        on_request: feld('service-on-request').checked, default_reason: wert('service-reason'), vat: feld('service-vat').checked,
        base: wert('service-goae') ? wert('service-base') : '',
      });
      formularLeeren();
      await laden();
    });
  };
  feld('group-form').onsubmit = ereignis => {
    ereignis.preventDefault();
    sperrend(async () => {
      const mitglieder = [...feld('group-members').querySelectorAll('input:checked')].map(haken => haken.value);
      await api('group_save', {id: feld('group-id').value, label: feld('group-label').value, services: mitglieder});
      kombiLeeren();
      await laden();
    });
  };

  // ---- Kassieren --------------------------------------------------------------------------------------------------------------

  /** Leistungen mit Unterschriftspflicht ohne eingegangene Unterschrift (vorher frisch nachfragen). */
  async function fehlendeUnterschriften(ids) {
    const offen = () => { const vertrag = vertragDeckt(ids); return Z.stand.services.filter(s => ids.has(s.id) && s.signature && !s.unterschrieben && !vertrag.has(s.id)); };
    // Zählt ein Vertrag als Unterschrift, vorher ebenfalls nachsehen: Ein anderer PC kann ihn gerade abgerechnet oder für ungültig erklärt haben.
    if (offen().length === 0 && !Z.stand.services.some(s => ids.has(s.id) && s.signature && !s.unterschrieben)) return [];
    try {
      if (Z.stand.manual) await vertraegeHolen();
      const frisch = await api('state'), fertig = new Set(frisch.services.filter(s => s.unterschrieben).map(s => s.id));
      if (!Z.stand.manual) { Z.vertraege = frisch.vertraege || []; vertraegeZeigen(); }
      for (const s of Z.stand.services) s.unterschrieben = fertig.has(s.id);
      summeZeigen();
    } catch { /* dann gilt der bekannte Stand */ }
    return offen();
  }

  /** Warum die Auswahl noch nicht kassiert werden kann: ['Text', Feld zum Weitermachen]; null = alles da. */
  function betragFehlt() {
    const frei = freierBetrag(), summe = auswahlRechnung(gewaehlteIds()).summe + frei;
    if (!Number.isFinite(frei)) return ['Bitte den sonstigen Betrag prüfen, z. B. 12,50.', 'manual'];
    if (!(summe > 0)) return ['Bitte zuerst eine Leistung wählen oder einen Betrag eintragen.', 'service-search'];
    if (summe > Z.stand.max_amount_cents) return [`Der Betrag liegt über dem Höchstbetrag je Zahlung (${euro(Z.stand.max_amount_cents)}, Einstellungen → Höchstbetrag).`, 'manual'];
    return null;
  }

  /** Auswahl kassieren (IGeL-Liste, freie Eingabe): art card | cash | transfer. */
  const kassieren = art => async () => {
    const fehlt = betragFehlt();
    if (fehlt) { meldung(fehlt[0]); Z.betragHinweis = true; feld(fehlt[1]).focus(); return; }
    if (!feld('service-date').reportValidity()) return;
    for (const text of feld('basket').querySelectorAll('textarea')) if (!text.reportValidity()) return;
    const st = Z.stand, ids = gewaehlteIds(), knopf = feld(ZAHLKNOEPFE[art]);
    const patient = st.manual ? feld('free-name').value.trim() : (st.patient?.name || '');
    // Unterschrift erforderlich, aber (noch) nicht eingegangen: nur nach Rückfrage kassieren.
    const fehlend = await fehlendeUnterschriften(ids);
    if (fehlend.length) {
      const fertig = st.services.filter(s => ids.has(s.id) && s.signature && !fehlend.includes(s));
      const nichtGenug = Z.vertraege.filter(v => fehlend.some(s => v.ids.includes(s.id)));      // Vertrag da, reicht aber nicht als Unterschrift
      const warumNicht = v => !fehlend.some(s => v.offen.includes(s.id)) ? 'er schon abgerechnet ist' : v.betrag === null ? 'kein Betrag darin steht'
        : 'der Preis nicht passt: Gewählt sind ' + euro(vertragGewaehlt(v, ids).summe) + ', im Vertrag stehen ' + euro(v.betrag) + (v.bis ? ' je Behandlung' : '')
          + (v.rest < v.betrag ? ' (davon ' + euro(v.betrag - v.rest) + ' schon abgerechnet)' : '');
      const ja = await rueckfrage(knopf, {titel: 'Ohne Unterschrift kassieren?', rot: true, ja: 'Ja, ohne Unterschrift kassieren', zeilen: [
        ['Unterschrift fehlt für', namen(fehlend)], ...(fertig.length ? [['Schon unterschrieben', namen(fertig)]] : []),
        ...nichtGenug.map(v => ['Vertrag', vertragText(v).replace('Vertrag ', '') + ' – zählt nicht, weil ' + warumNicht(v) + '.']),
        ['Patient', patient], ['Betrag', feld('total').textContent],
        ['Hinweis', (nichtGenug.length ? 'Als Unterschrift für die Zahlung gilt ein Vertrag nur, wenn der Betrag darin steht und reicht, und ohne Zeitraum nur für eine Behandlung. ' : 'Dafür ist aus Signatur noch kein unterschriebenes Dokument eingegangen (nach dem Unterschreiben kann es einige Sekunden dauern). ')
          + (feld('sign-send').hidden ? '' : 'Mit „Abbrechen“ und „Zur Unterschrift“ zuerst unterschreiben lassen.')],
      ]});
      if (!ja) return;
    }
    // Bar bucht sofort als bezahlt: wie bei der Rechnung einmal bestätigen. Ist Bar in den Einstellungen vorgewählt, trägt der grüne Knopf
    // schon Betrag und Zahlungsart und bucht wie die Karte mit einem Klick.
    if (art === 'cash' && st.ablauf?.zahlart !== 'cash' && !await rueckfrage(knopf, {titel: feld('total').textContent + ' bar erhalten?', ja: 'Ja, bar erhalten',
      zeilen: [['Patient', patient], ['Folge', 'Die Zahlung wird als bezahlt erfasst.']]})) return;
    const begruendungen = {};
    for (const [id, text] of Object.entries(Z.begruendungen)) if (ids.has(id) && text.trim()) begruendungen[id] = text;
    const daten = {
      ohne_unterschrift: fehlend.length > 0, services: [...Z.leistungen].sort(), groups: [...Z.kombis].sort(), reasons: begruendungen,
      service_date: feld('service-date').value, manual_amount: feld('manual').value.trim(), method: art,
      ...(st.manual ? {patient_name: feld('free-name').value.trim(), patient_birthdate: feld('free-birth').value,
        patient_nummer: freieNummer()} : {}),
    };
    // Anfrage samt Schlüssel vor dem Netzaufruf merken; bei verlorener Antwort wird dieselbe wiederverwendet.
    if (Z.startAnfrage && Z.startAnfrage.method !== art) Z.startAnfrage = null;   // andere Zahlart = neuer Vorgang
    Z.startAnfrage ??= {...daten, request_id: neueId()};
    Z.startAnfrage.ohne_unterschrift = daten.ohne_unterschrift;
    sessionStorage.setItem('ks-start-' + Z.besuch, JSON.stringify(Z.startAnfrage));
    try {
      st.payment = await api('start', Z.startAnfrage);
    } catch (fehler) {
      await laden().catch(() => {});
      throw fehler;
    }
    if (st.manual && patient) st.patient = {...st.patient, name: patient, birthdate: daten.patient_birthdate};   // für die Rückfragen (Storno, Bar)
    Z.neuWaehlen = false;
    Z.stand.reader_payment = null;
    Z.terminal.meldung = '';
    sessionStorage.removeItem('ks-start-' + Z.besuch);
    Z.startAnfrage = null;
    zahlungZeigen();
  };
  /** Zusatzwerte zu einem Termin kassieren (laborauftrag.js): Posten und Betrag kennt nur der Server, die Seite nennt die Fassung, die sie zeigt. */
  const laborZahlen = async (art, fassung) => {
    if (Z.startAnfrage && (Z.startAnfrage.method !== art || Z.startAnfrage.labor !== fassung)) Z.startAnfrage = null;
    Z.startAnfrage ??= {labor: fassung, method: art, request_id: neueId()};
    try { Z.stand.payment = await api('start', Z.startAnfrage); } catch (fehler) { if (fehler.message !== VERBINDUNG_WEG) Z.startAnfrage = null; await laden().catch(() => {}); throw fehler; }
    Object.assign(Z, {neuWaehlen: false, startAnfrage: null});
    Z.stand.reader_payment = null;
    zahlungZeigen();
  };
  const LABOR = {api, sperrend, euro, symbol, rueckfrage, meldung, base64url, besuch: () => Z.besuch || '', laden: () => laden(), zahlen: laborZahlen};
  const ZAHLKNOEPFE = {card: 'pay', cash: 'pay-cash', transfer: 'pay-transfer'};
  Object.entries(ZAHLKNOEPFE).forEach(([art, id]) => beiKlick(id, kassieren(art)));

  beiKlick('discard', async () => {
    if (Z.stand.payment.offene_rechnung) {   // „Zurück zur Überweisung“: nur der erfolglose Versuch verschwindet
      await api('discard', {payment_id: Z.stand.payment.id});
      await laden();
      return;
    }
    const ja = await rueckfrage(feld('discard'), {titel: 'Zahlungsversuch verwerfen?', rot: true, ja: 'Ja, verwerfen',
      zeilen: [['Folge', 'Es ist noch keine Rechnungsnummer vergeben; die Eingaben werden zurückgesetzt.']]});
    if (!ja) return;
    await api('discard', {payment_id: Z.stand.payment.id});
    Object.assign(Z, {neuWaehlen: false, startAnfrage: null, begruendungen: {}});
    Z.leistungen.clear();
    Z.kombis.clear();
    feld('manual').value = '';
    try { sessionStorage.removeItem('ks-start-' + Z.besuch); } catch { /* ohne sessionStorage */ }
    await laden();
  });
  feld('retry').onclick = () => { Z.neuWaehlen = true; Z.startAnfrage = null; if (Z.stand.labor) { sperrend(laden); return; } zahlungZeigen(); summeZeigen(); };
  /** Zahlart einer laufenden oder fehlgeschlagenen Zahlung wechseln. */
  const wechseln = async art => {
    Z.stand.payment = await api('switch_method', {payment_id: Z.stand.payment.id, request_id: neueId(), method: art});
    Z.neuWaehlen = false;
    zahlungZeigen();
  };
  beiKlick('switch-cash', async () => {
    const nummer = Z.stand.payment.t2med_invoice || (Z.stand.payment.storno ? '' : Z.stand.payment.invoice_number || Z.stand.payment.offene_rechnung);
    const ja = await rueckfrage(feld('switch-cash'), {titel: euro(Z.stand.payment.amount_cents) + ' bar erhalten?', ja: 'Ja, bar erhalten',
      zeilen: [['Patient', Z.stand.patient?.name || ''], ['Rechnung', nummer || ''], ['Folge', 'Die Zahlung wird als bezahlt erfasst.']]});
    if (ja) await wechseln('cash');
  });
  beiKlick('switch-card', () => wechseln('card'));
  beiKlick('switch-transfer', () => wechseln('transfer'));
  beiKlick('switch-later', async () => {
    // T2med-Rechnung: Der Überweisungs-QR-Code steht auf der Rechnung. Wie „Überweisung“ in der Rechnungsliste: Rechnung
    // drucken (wenn eingeschaltet) und zurück zur Auswahl.
    const id = Z.stand.payment.invoice_id, rechnung = (Z.stand.invoices || []).find(r => r.id === id);
    if (rechnung && Z.stand.print?.t2med_spaeter && !rechnung.printed_at) {
      const antwort = await api('invoice_later', {invoice_id: id, druck_danach: danachWunsch(rechnung)});
      if (antwort.message) meldung(antwort.message, true);
    }
    if (id) Z.rechnungen.spaeter.add(id);
    Z.neuWaehlen = true;
    Z.startAnfrage = null;
    await laden();
    zahlungZeigen();
    summeZeigen();
  });
  feld('naechste').onclick = () => parent.postMessage({typ: 'ks-naechste'}, location.origin);
  beiKlick('confirm-transfer', async () => {
    const ja = await rueckfrage(feld('confirm-transfer'), {titel: 'Zahlungseingang bestätigen?', ja: 'Ja, eingegangen',
      zeilen: [['Patient', Z.stand.patient?.name || ''], ['Betrag', euro(Z.stand.payment.amount_cents)], ['Folge', 'Die Zahlung wird als bezahlt erfasst.']]});
    if (!ja) return;
    Z.stand.payment = await api('confirm_transfer', {payment_id: Z.stand.payment.id});
    zahlungZeigen();
  });
  const stornoFrage = (anker, z) => window.ksStornoFrage(anker, {nummer: z.t2med_invoice || z.invoice_number || z.reference, patient: Z.stand.patient?.name || '', betrag: euro(z.amount_cents), art: z.method,
    offen: z.payment_status === 'transfer_open', t2med: !!z.t2med_invoice});
  /** Ein Versand dieser Rechnung, der noch auf „Rückgängig“ wartet, geht nach dem Storno nicht mehr hinaus (der Server prüft es ebenfalls). */
  const stornoGilt = z => { for (const wen of ['z:' + z.id, z.t2med_invoice || z.invoice_number]) if (wen) window.ksVersandOhne(wen, 'ist storniert'); };
  beiKlick('cancel', async () => {
    const z = Z.stand.payment;
    if (z.payment_status !== 'transfer_open' || !z.invoice_number) { Z.stand.payment = await api('cancel', {payment_id: z.id}); return; }
    const antwort = await stornoFrage(feld('cancel'), z);   // ausgestellte Rechnung: verschwindet nie still
    if (!antwort) return;
    // Ist das Geld inzwischen da, lehnt der Server ab; die Ansicht zeigt danach den neuen Stand.
    try { await api('cancel', {payment_id: z.id, note: antwort.grund}); stornoGilt(z); } finally { await laden().catch(() => {}); }
  });
  beiKlick('stornieren', async () => {
    const z = Z.stand.payment, antwort = await stornoFrage(feld('stornieren'), z);
    if (!antwort) return;
    let r;
    try { r = await api('storno', {payment_id: z.id, note: antwort.grund}); stornoGilt(z); } finally { await laden().catch(() => {}); }
    meldung(r.message, !r.hinweis);
  });
  const stornoAuftrag = {};   // Druckschlüssel je Stornorechnung: bei verlorener Antwort prüft der nächste Klick denselben Auftrag
  beiKlick('storno-druck', async () => {
    const id = Z.stand.payment.storno.id;
    const r = await api('storno_print', {storno_id: id, request_id: stornoAuftrag[id] ??= neueId()});
    if (r.status !== 'unknown') delete stornoAuftrag[id];
    meldung(r.message, r.status !== 'unknown');
  });
  feld('storno-pdf').onclick = () => { if (Z.stand.payment?.storno) window.open(BASIS + 'beleg.php?s=' + encodeURIComponent(Z.stand.payment.storno.id), '_blank', 'noopener,noreferrer'); };
  beiKlick('reader-cancel', () => terminalAktion('reader_cancel'));
  beiKlick('reader-status', () => terminalAktion('reader_status'));
  beiKlick('nicht-bezahlt', () => nichtBezahlt(feld('nicht-bezahlt'), Z.stand.payment));
  beiKlick('reader-nicht-bezahlt', () => nichtBezahlt(feld('reader-nicht-bezahlt'), Z.stand.reader_payment));

  // ---- Beleg: PDF, Druck, Link, E-Mail -----------------------------------------------------------------------------------------

  const belegMoeglich = () => ['successful', 'transfer_open'].includes(Z.stand?.payment?.payment_status) || !!Z.stand?.payment?.storno;
  const belegAdresse = (extra = {}) => BASIS + 'receipt.php?' + new URLSearchParams({v: Z.besuch, p: Z.stand.payment.id, ...extra});
  feld('receipt').onclick = () => {
    if (!Z.beschaeftigt && belegMoeglich()) window.open(belegAdresse(), '_blank', 'noopener,noreferrer');
  };
  const statusZeile = id => text => { satzSetzen(feld(id), text); feld(id).hidden = !text; };
  const mailStand = statusZeile('receipt-mail-status');
  const bonStand = statusZeile('receipt-print-status');

  beiKlick('receipt-print', async () => {
    if (!Z.stand.printing_enabled || !belegMoeglich()) return;
    if (['submitted', 'simulated'].includes(Z.stand.payment.beleg_auto) && Z.bonFuer !== Z.stand.payment.id
      && !await rueckfrage(feld('receipt-print').parentElement, {titel: 'Noch einmal drucken?', ja: 'Ja, noch einmal drucken', zeilen: [['Stand', 'Der Beleg wurde schon von selbst gedruckt.']]})) return;
    const zahlung = Z.stand.payment.id, schluessel = 'ks-print-' + Z.besuch + '-' + zahlung;
    // Auch nach Neuladen prüft ein weiterer Klick bei verlorener Antwort denselben Auftrag.
    let auftrag = sessionStorage.getItem(schluessel);
    if (!auftrag) { auftrag = neueId(); sessionStorage.setItem(schluessel, auftrag); }
    Z.bonFuer = zahlung;
    bonStand('Beleg wird für den Druck aufbereitet …');
    const knopf = feld('receipt-print');
    try {
      const antwort = await api('receipt_print', {payment_id: zahlung, request_id: auftrag});
      bonStand(antwort.message);
      sessionStorage.removeItem(schluessel);
      knopf.textContent = (antwort.status === 'submitted' || antwort.status === 'simulated') ? 'Beleg erneut drucken' : 'Druck erneut versuchen';
    } catch (fehler) {
      bonStand('Druckübergabe nicht bestätigt. Ein weiterer Klick prüft denselben Druckauftrag.');
      knopf.textContent = 'Druckauftrag prüfen / erneut versuchen';
      throw fehler;
    }
  });

  /** Knopf „Beleg mailen“: lädt einmal die vorgeschlagene Adresse (nur lesen; gesendet wird erst per Klick). */
  function mailKnopfZeigen() {
    const knopf = feld('receipt-mail');
    knopf.hidden = false;
    if (!Z.stand.mail_enabled) {
      knopf.textContent = 'Beleg mailen';
      knopf.disabled = true;
      satzSetzen(feld('receipt-mail-status'), 'E-Mail-Versand ist nicht eingeschaltet (Einstellungen → Versand).');
      feld('receipt-mail-status').hidden = false;
      return;
    }
    if (!Z.empfaenger) {
      const e = Z.empfaenger = {paymentId: Z.stand.payment.id, email: '', loading: true, edited: false, sent: false};
      api('receipt_recipient', {payment_id: e.paymentId}).then(antwort => {
        if (Z.empfaenger !== e) return;
        e.loading = false;
        if (!e.edited) { e.email = antwort.email; feld('receipt-email').value = antwort.email; }
        Object.assign(e, {merkbar: antwort.merkbar === true, gespeichert: antwort.gespeichert || ''});
        if (antwort.message) mailStand(antwort.message);
        mailKnopfZeigen();
      }, () => {
        if (Z.empfaenger !== e) return;
        e.loading = false;
        mailStand('E-Mail-Adresse konnte nicht geladen werden. Bitte selbst eintragen.');
        mailKnopfZeigen();
      });
    }
    const e = Z.empfaenger;
    knopf.disabled = Z.beschaeftigt || e.loading;
    if (window.ksVersandStand('z:' + e.paymentId)) { knopf.disabled = true; knopf.textContent = 'Beleg wird gleich verschickt …'; }
    else if (e.loading) knopf.textContent = 'E-Mail-Adresse wird geladen …';
    else if (!e.email) knopf.textContent = 'Beleg mailen – E-Mail-Adresse eingeben';
    else knopf.textContent = (e.sent ? 'Beleg erneut mailen an „' : 'Beleg mailen an „') + e.email + '“';
    // Andere Adresse als beim Patienten: ein Klick speichert sie dort (Verzeichnis). Nur wenn der Patient sicher feststeht.
    feld('receipt-email-merken').hidden = !e.merkbar || !e.email || e.email.toLowerCase() === e.gespeichert || !feld('receipt-email').checkValidity();
  }
  function belegDetails() {
    Z.teilen ??= {paymentId: Z.stand.payment.id, url: ''};
    feld('receipt-share-panel').hidden = false;
    feld('receipt-share-details').hidden = false;
    feld('receipt-pdf-download').href = belegAdresse({download: '1'});
    feld('receipt-original-link').hidden = !Z.teilen?.url;
    feld('receipt-email-form').hidden = !Z.stand.mail_enabled;
    feld('receipt-mail-unconfigured').hidden = Z.stand.mail_enabled;
  }
  feld('receipt-mail').onclick = () => {
    const e = Z.empfaenger;
    if (Z.beschaeftigt || !Z.stand.mail_enabled || !e || e.loading) return;
    if (e.email) { belegMailen(); return; }
    belegDetails();
    feld('receipt-email').focus();
  };
  beiKlick('receipt-share', async () => {
    const zahlung = Z.stand.payment.id;
    belegDetails();
    const antwort = await api('receipt_share', {payment_id: zahlung});
    Z.teilen = {...antwort, paymentId: zahlung};
    belegDetails();
    feld('receipt-share-message').textContent = antwort.message;
    feld('receipt-link').value = antwort.url;
    if (antwort.url) feld('receipt-open').href = antwort.url;
    else feld('receipt-open').removeAttribute('href');
  });
  beiKlick('receipt-copy', async () => {
    const link = Z.teilen?.url;
    if (!link) return;
    const hinweis = feld('receipt-share-message');
    try {
      await navigator.clipboard.writeText(link);
      hinweis.textContent = 'Beleglink kopiert.';
    } catch {
      feld('receipt-link').focus();
      feld('receipt-link').select();
      hinweis.textContent = 'Bitte den markierten Link kopieren.';
    }
  });
  feld('receipt-email').oninput = () => {
    const e = Z.empfaenger;
    if (!e) return;
    Object.assign(e, {email: feld('receipt-email').value.trim(), edited: true, sent: false});
    mailStand('');        // Meldung zur vorigen Adresse gilt nicht mehr
    mailKnopfZeigen();
  };
  feld('receipt-email-merken').onclick = async () => {
    const e = Z.empfaenger, adresse = e?.email || '';
    if (Z.beschaeftigt || !e || !adresse) return;
    if (e.gespeichert && !await rueckfrage(feld('receipt-email-merken'), {titel: 'Bisherige Adresse ersetzen?', zeilen: [['Bisher', e.gespeichert], ['Neu', adresse]], ja: 'Ersetzen'})) return;
    sperrend(async () => {
      const antwort = await api('receipt_email_merken', {payment_id: e.paymentId, email: adresse, bisher: e.gespeichert});
      e.gespeichert = antwort.gespeichert;
      mailStand(antwort.message);
      mailKnopfZeigen();
    });
  };
  function belegMailen() {
    if (Z.beschaeftigt || !Z.stand.mail_enabled || Z.empfaenger?.paymentId !== Z.stand.payment.id) return;
    const eingabe = feld('receipt-email'), adresse = eingabe.value.trim();
    if (!adresse || /[\r\n]/.test(adresse) || !eingabe.checkValidity()) { belegDetails(); eingabe.reportValidity(); return; }
    sperrend(async () => {
      // Gleiche Adresse = gleicher Versandauftrag (der Server sendet ihn höchstens einmal).
      const wem = await kontaktFremd({email: adresse});
      if (wem.fremd.length && !await rueckfrage(feld('receipt-mail'), {titel: 'Beleg an diese Adresse senden?', rot: true, ja: 'Trotzdem dorthin senden', zeilen: [['An', adresse], ...fremdZeilen(wem)]})) return;
      if (Z.mailAnfrage?.email !== adresse) Z.mailAnfrage = {request_id: neueId(), email: adresse, payment_id: Z.stand.payment.id};
      Z.mailAnfrage.fremd = fremdMarken(wem);
      mailStand('');
      const z = Z.stand.payment;
      verschicken('z:' + z.id, z.t2med_invoice || z.invoice_number || z.reference, 'per E-Mail', 'receipt_email', Z.mailAnfrage);
    });
  }
  feld('receipt-email-form').onsubmit = ereignis => { ereignis.preventDefault(); belegMailen(); };

  // ---- Akte, Testmodus, manuelle Zahlung -----------------------------------------------------------------------------------------

  // Ungeklärter Versuch („Steht der Eintrag in T2med?“): „Ja“ schließt nur ab, „Nein, erneut schreiben“ schreibt noch einmal
  const inDieAkte = async steht => {
    const z = Z.stand.payment, unklar = z.doc_status === 'unknown' || z.doc_status === 'writing';
    Z.stand.payment = await api('document', {payment_id: z.id, bestaetigt: unklar && !steht, steht});
    zahlungZeigen();
    if (Z.stand.payment.doc_status === 'written') {
      Z.stand.completed = true;
      if (EINGEBETTET) parent.postMessage({typ: 'ks-fertig'}, location.origin);   // Startseite: neue Rechnungen öffnen sich wieder von selbst
      else if (!Z.stand.payment.error_message) setTimeout(() => window.close(), 900);
    }
  };
  beiKlick('document', () => inDieAkte(false));
  beiKlick('document-steht', () => inDieAkte(true));
  const testAktion = daten => async () => { await api('mock', daten()); await laden(); };
  beiKlick('mock-success', testAktion(() => ({payment_id: Z.stand.payment.id, status: 'successful'})));
  beiKlick('mock-fail', testAktion(() => ({payment_id: Z.stand.payment.id, status: 'failed'})));
  feld('mock-fhir-fail').onchange = () => sperrend(testAktion(() => ({document_fail: feld('mock-fhir-fail').checked})));
  /** Neuen Besuch öffnen (Startlink des Servers) und die Seite damit neu laden. */
  const oeffnen = antwort => { location.href = antwort.url; location.reload(); };
  feld('manual-form').onsubmit = ereignis => {
    ereignis.preventDefault();
    sperrend(async () => {
      let auftrag = sessionStorage.getItem('ks-manual');
      if (!auftrag) { auftrag = neueId(); sessionStorage.setItem('ks-manual', auftrag); }
      const antwort = await api('manual', {label: feld('manual-label').value.trim(), amount: feld('manual-amount').value.trim(), request_id: auftrag});
      sessionStorage.removeItem('ks-manual');
      oeffnen(antwort);
    });
  };
  beiKlick('demo', async () => oeffnen(await api('demo')));

  // ---- Reiter, Start aus der Startseite, Hilfe-Symbole ----------------------------------------------------------------------------

  /** Aus der Startseite: gewünschte Zahlungsart einer Rechnung gleich auslösen (mit denselben Rückfragen wie per Klick). */
  function sofortAusloesen(rechnungId, aktion) {
    const karte = document.querySelector(`.invoice[data-id="${rechnungId}"]`);
    if (!karte) { meldung('Diese Rechnung ist nicht mehr offen.'); return; }
    if (aktion === 'post' || aktion === 'mail') {
      if (!karte.ksVersenden?.(aktion)) meldung(aktion === 'post' ? 'Per Post senden ist für diese Rechnung nicht möglich (Letterxpress aus oder Anschrift fehlt).' : 'Per E-Mail senden ist für diese Rechnung nicht möglich.');
      return;
    }
    const auswahl = {card: '.invoice-pay', cash: '.invoice-cash', later: '.invoice-later'}[aktion];
    if (auswahl) karte.querySelector(auswahl).click();
  }
  document.querySelectorAll('.work-tab').forEach(reiter => {
    reiter.onclick = () => {
      document.body.dataset.tab = reiter.dataset.tab;
      document.querySelectorAll('.work-tab').forEach(k => k.setAttribute('aria-pressed', String(k === reiter)));
      if (reiter.dataset.tab === 'igel') feld('service-search').focus();
      if (EINGEBETTET) parent.postMessage('ks-refresh', location.origin);
    };
  });

  /** Gemerkte Auswahl wiederherstellen: offene Startanfrage (verlorene Antwort) oder Rückweg aus Signatur. */
  function auswahlWiederherstellen() {
    const offen = sessionStorage.getItem('ks-start-' + Z.besuch);
    const rueckweg = sessionStorage.getItem('ks-auswahl-' + Z.besuch);
    if (rueckweg && !offen) {
      try {
        const a = JSON.parse(rueckweg);
        Z.leistungen = new Set(a.services || []);
        Z.kombis = new Set(a.groups || []);
        Z.begruendungen = a.reasons || {};
        feld('manual').value = a.manual || '';
        if (a.date) feld('service-date').value = a.date;
      } catch { /* alte Auswahl verwerfen */ }
      sessionStorage.removeItem('ks-auswahl-' + Z.besuch);
    }
    if (!offen) return;
    try {
      const s = Z.startAnfrage = JSON.parse(offen);
      Z.leistungen = new Set(s.services);
      Z.kombis = new Set(s.groups || []);
      Z.begruendungen = s.reasons || {};
      feld('service-date').value = s.service_date || '';
      feld('manual').value = s.manual_amount;
    } catch {
      sessionStorage.removeItem('ks-start-' + Z.besuch);
    }
  }
  /** Startcode gegen den Besuch tauschen und die Adresse auf ?v=<Besuch> setzen. */
  async function codeEinloesen(code, mitEingebettet) {
    // Beim Start aus T2med lädt der Server den Patienten gerade noch (parallel zum Öffnen des Browsers); bis dahin wartet das Einlösen.
    meldung('Patient wird aus T2med geladen …', true);
    const antwort = await api('exchange', {ticket: code}).finally(() => meldung(''));
    Z.besuch = antwort.visit_id;
    Z.marke = antwort.csrf;
    history.replaceState(null, '', BASIS + 'kassieren?' + (mitEingebettet ? 'eingebettet=1&' : '') + 'v=' + encodeURIComponent(Z.besuch));
  }

  async function starten() {
    const p = ADRESSE.searchParams;
    if (p.get('neu') || p.get('rechnung') || p.get('eingebettet')) {
      // Eingebettet in die Startseite: gleich die Arbeitsfläche, nicht die Willkommenskarte.
      feld('welcome').hidden = true;
      const marke = document.querySelector('.top .brand');
      if (marke) marke.hidden = true;
    }
    // Start aus T2med: #launch=<code>. Musste sich die Person erst anmelden, hat die Basis den Code im Tab gemerkt.
    let fragment = location.hash.slice(1);
    try {
      if (!fragment.startsWith('launch=')) fragment = (sessionStorage.getItem('praxisherz-launch') || '').slice(1);
      sessionStorage.removeItem('praxisherz-launch');
    } catch { /* ohne sessionStorage */ }
    const code = new URLSearchParams(fragment).get('launch');
    if (code) {
      history.replaceState(null, '', location.pathname);
      await codeEinloesen(code, !!p.get('eingebettet'));
    } else if (!Z.besuch && p.get('neu')) {
      // Startseite: freie Eingabe ohne Patientenakte.
      const offen = await api('manual_open');
      await codeEinloesen(new URLSearchParams(offen.url.split('#')[1] || '').get('launch'), false);
    }
    if (!Z.besuch) return;
    auswahlWiederherstellen();
    await laden();
    const rechnung = p.get('rechnung'), aktion = p.get('aktion');
    if (rechnung && aktion) sofortAusloesen(rechnung, aktion);
  }
  if (!EINGEBETTET) window.ksRueckPruefen(text => meldung(text));   // Versand, dessen Ergebnis vor dem Seitenwechsel niemand mehr sah
  starten().catch(fehler => meldung(fehler.message));

  // Hilfe-Symbole („i“): Antippen öffnet und schließt den Hinweis; Escape schließt alle.
  const hilfenSchliessen = ausser => document.querySelectorAll('.tip.open').forEach(t => { if (t !== ausser) t.classList.remove('open'); });
  document.addEventListener('click', ereignis => {
    const hilfe = ereignis.target.closest('.tip');
    hilfenSchliessen(hilfe);
    if (!hilfe) return;
    ereignis.preventDefault();
    hilfe.classList.toggle('open');
  });
  // Hier lassen sich keine Dateien ablegen: Ohne diesen Schutz öffnete der Browser eine daneben fallen gelassene Datei statt der Kasse.
  ['dragover', 'drop'].forEach(name => window.addEventListener(name, ereignis => {
    if (ereignis.defaultPrevented || !ereignis.dataTransfer || ![...ereignis.dataTransfer.types].includes('Files')) return;
    ereignis.preventDefault();
    if (name === 'dragover') ereignis.dataTransfer.dropEffect = 'none';
  }));
  document.addEventListener('keydown', ereignis => { if (ereignis.key === 'Escape') hilfenSchliessen(null); });
  // Menüwege in Meldungen anklickbar („Einrichtung → Praxisdaten“): das Bauteil liegt in core.js, eingebettet also in der Startseite der Kasse.
  try {
    const bauteil = window.Praxisherz?.wege ? null : window.parent !== window && window.parent.Praxisherz?.wege;
    if (bauteil) bauteil(document.body, {ziel: '_top'});
    // Wege der Basis („Einrichtung → …“, „Praxis → …“): eingebettet läuft kein core.js, also hier auf Gezeigtes und später Eingesetztes anwenden.
    const verlinken = window.parent !== window ? window.parent.Praxisherz?.verlinken : null;
    if (verlinken) {
      verlinken(document.body);
      new MutationObserver(liste => liste.forEach(m => {
        if (m.type === 'characterData') verlinken(m.target.parentElement);
        else m.addedNodes.forEach(k => verlinken(k.nodeType === 1 ? k : k.parentElement));
      })).observe(document.body, {childList: true, subtree: true, characterData: true});
    }
  } catch { /* Rahmen nicht erreichbar: Texte bleiben Text */ }
})();
