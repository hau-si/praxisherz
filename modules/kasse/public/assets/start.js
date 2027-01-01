'use strict';
// Startseite der Kasse: links die Rechnungen aus dem Eingang (Filter, Namenssuche, Marken), rechts die Kassenansicht als eingebettete Seite.
const BASE = document.body.dataset.base || '/';
const SUITE_CSRF = (document.querySelector('meta[name="praxisherz-csrf"]') || {}).content || '';
const $ = id => document.getElementById(id);
const euro = cents => new Intl.NumberFormat('de-DE', {style: 'currency', currency: 'EUR'}).format(cents / 100);
const el = (tag, text, cls) => { const e = document.createElement(tag); if (text) e.textContent = text; if (cls) e.className = cls; return e; };
const FRISCH = 600;   // Sekunden: Rechnung gilt als „neu“, wenn sie in den letzten 10 Minuten aus T2med kam
const FILTER = [['offen', 'Offen'], ['versandt', 'Versandt'], ['zurueckgestellt', 'Zurückgestellt']], ABLAGE = [['bezahlt', 'Bezahlt'], ['alle', 'Alle']];
// Gemeinsame Symbole der Basis (gleiche Zeichnungen wie core/php/Symbole.php, aus /assets/symbole.svg) – auch in der eingebetteten Ansicht ohne core.js.
const sym = (name, klasse = 'ico') => { const NS = 'http://www.w3.org/2000/svg', s = document.createElementNS(NS, 'svg'), u = document.createElementNS(NS, 'use'); s.setAttribute('class', klasse); s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('aria-hidden', 'true'); u.setAttribute('href', '/assets/symbole.svg#' + name); s.append(u); return s; };
// Einheitliche Marke „T2med“ mit rotem Herz: Patient per FHIR aus T2med übergeben (in allen Modulen gleich, core.css .tag.t2med).
const t2medMarke = (titel) => { const m = document.createElement('span'); m.className = 'tag t2med'; m.title = titel || 'Patient aus T2med übergeben'; m.append(sym('herz-voll'), 'T2med'); return m; };
const ZAHL_SYMBOL = {card: 'karte', cash: 'bar', transfer: 'ueberweisung'};
const mitSymbol = (e, name) => { if (name) e.prepend(sym(name), ' '); return e; };
const ART = {card: 'Karte', cash: 'Bar', transfer: 'Überweisung'};
const ARTEN = [['alle', 'Alle'], ['t2med', 'T2med'], ['igel', 'IGeL']];
let heute = '';      // Tag des Servers (Vorgabe für „Geld ist da“)
let fertig = null;   // Rechnung, deren Vorgang abgeschlossen ist: dann öffnen sich neue Rechnungen wieder von selbst
let bondrucker = false, rechte = {}, art = 'alle', items = [], erledigt = [], jetzt = Math.floor(Date.now() / 1000), letter = false, aktiv = null, filter = 'offen', bekannt = null, ersterLauf = true, versand = {};
const markiert = new Set();   // für den Sammelversand markierte Rechnungen (nur im Browser)

// Startlinks aus T2med (und der Testpatient) zeigen auf die Startadresse: die Kassenansicht mit dem Patienten öffnet rechts in dieser Seite
// (mit Seitenleiste und Rechnungsliste); die Rechnungsliste wählt dann nicht von selbst eine andere Rechnung vor.
let startHash = '';
(() => {
  let hash = location.hash;
  try { if (!hash.startsWith('#launch=')) hash = sessionStorage.getItem('praxisherz-launch') || ''; } catch { hash = ''; }
  if (hash.startsWith('#launch=')) {
    try { sessionStorage.removeItem('praxisherz-launch'); } catch { /* ohne sessionStorage */ }
    startHash = hash; history.replaceState(null, '', location.pathname + location.search);
  }
})();
// „An die Kasse“ aus einem anderen Modul (z. B. Sono): ?leistung=<Kennungen> – die Kassenansicht des Patienten hakt sie beim ersten Laden an. In der Adresse steht nichts zum Patienten.
let leistungen = '';
(() => {
  const l = new URLSearchParams(location.search).get('leistung') || '';
  if (!/^[a-f0-9]{32}(,[a-f0-9]{32}){0,9}$/.test(l)) return;
  leistungen = l;
  history.replaceState(null, '', location.pathname + location.hash);
  try { sessionStorage.setItem('ks-vorwahl', JSON.stringify({ids: l.split(','), zeit: Date.now()})); } catch { /* ohne sessionStorage */ }
})();
// Patient aus T2med (Entwurf B3): bleibt oben als Karte, auch beim Wechsel zu IGeL, Vorgängen oder Einstellungen (sessionStorage dieses
// Tabs), bis „Entfernen“; „Zum Patienten“ holt ihn zurück, wenn rechts gerade eine Rechnung oder die freie Eingabe offen ist.
const PK = 'ks-patient';
function patient() { try { const p = JSON.parse(sessionStorage.getItem(PK) || 'null'); return p && /^[A-Za-z0-9_-]{1,64}$/.test(p.visit || '') ? p : null; } catch { return null; } }
// Was rechts gerade offen ist (von der Kassenansicht gemeldet): Patient aus T2med (gemerkt) oder eine Rechnung aus dem Eingang (nur
// solange sie offen ist). Die Karte oben zeigt das, mit „T2m-Rechnung“ | „IGeL“, wenn eine offene Rechnung da ist.
let ansicht = null;
function patientKarte() {
  const p = patient(), karte = $('patient-karte');
  const a = ansicht && (ansicht.modus === 'eingang' || (p && ansicht.visit === p.visit)) ? ansicht : null;
  const d = a || p;
  karte.hidden = !d;
  wahlZeigen(!d);
  if (!d) { if (window.Praxisherz && window.Praxisherz.karteWer) window.Praxisherz.karteWer(karte, null); return; }
  const ausT2med = !a || a.modus === 'patient';
  $('pk-name').textContent = d.name || 'Patient';
  if (!$('pk-geb').dataset.hinweis) $('pk-geb').textContent = d.geburt ? 'geb. ' + d.geburt.split('-').reverse().join('.') : '';
  // Neben dem Geburtsdatum: gemerkter Versandweg des Patienten als Textlink; ein Klick ändert ihn.
  const v = a && a.versand, marke = $('pk-versand');
  marke.hidden = !v;
  if (v) {
    marke.textContent = 'Versand: ' + (v.weg === 'mail' ? 'E-Mail' : v.weg === 'post' ? 'Post' : 'offen');      // kurz; Passwort, Duplikat im Titel
    marke.title = v.weg === 'mail' ? 'Rechnungsversand: verschlüsselt per E-Mail' + ({sms: ', Passwort per SMS', birthdate: ', Passwort ist das Geburtsdatum'}[v.passwort] || '')
      : v.weg === 'post' ? 'Rechnungsversand: per Post' + (v.duplikat ? ' mit Duplikat' : '') : 'Für diesen Patienten ist kein Versandweg hinterlegt.';
  }
  marke.onclick = () => versandFeld(v);
  if (!v || !v.rechnung) $('pk-versand-feld').hidden = true;
  $('pk-marke').classList.toggle('neutral', !ausT2med);
  $('pk-etikett').textContent = ausT2med ? 'T2med' : 'Rechnung';
  const akte = ausT2med && /^[1-9][0-9]{0,11}$/.test(d.nummer || '');
  karte.classList.toggle('mit-akte', akte);
  $('pk-marke').disabled = $('pk-name-knopf').disabled = !akte;
  $('pk-akte-text').hidden = !akte;
  $('pk-tabs').hidden = !(a && a.rechnungen > 0);
  document.querySelectorAll('.pk-tab').forEach(b => b.setAttribute('aria-pressed', String(!!a && b.dataset.tab === (a.tab || 'rechnung'))));
  $('pk-weg').hidden = !p || !ausT2med;
  $('pk-zum').hidden = !p || aktiv === 'patient';
  $('pk-zum').title = p ? 'Zurück zu ' + p.name : '';
  // Anrufen, SMS, Einwilligungen und „Offen für diesen Patienten“ ergänzt die Basis (core.js). Die offene Rechnung nennt sie nicht noch einmal.
  if (window.Praxisherz && window.Praxisherz.karteWer) window.Praxisherz.karteWer(karte, {nummer: d.nummer, nachname: d.name, geburtsdatum: d.geburt},
    {von: 'kasse', marke: SUITE_CSRF, vorgang: a && a.versand && a.versand.rechnung || (/^[a-f0-9]{32}$/.test(String(aktiv)) ? aktiv : '')});
}
// Ohne Patienten aus T2med und ohne Rechnung rechts: Patient aus dem Telefonbuch oder von Hand wählen (Praxisherz.patientWahl, gleiche
// Auswahl in allen Modulen). Die Wahl füllt Name und Geburtsdatum der freien Eingabe; in die Akte schreibt die freie Eingabe nie.
let wahl = null;
function freiOffen() { return /[?&]neu=1/.test(String($('work').getAttribute('src') || '')); }
function freiMelden(p) { try { $('work').contentWindow.postMessage({typ: 'ks-frei-patient', name: p ? p.name : '', geburt: p ? p.geburtsdatum : '', quelle: p ? p.quelle : '', nummer: p ? p.nummer : ''}, location.origin); } catch { /* Ansicht lädt noch */ } }
function wahlZeigen(an) {
  const box = $('pk-wahl');
  if (!box) return;
  box.hidden = !an;
  if (!an || wahl || !(window.Praxisherz && window.Praxisherz.patientWahl)) return;
  wahl = window.Praxisherz.patientWahl(box, {modul: 'kasse', csrf: SUITE_CSRF,
    waehlen: (p, beimLaden) => { if (beimLaden) return; if (freiOffen()) freiMelden(p); else frei(); },
    entfernen: () => { if (freiOffen()) freiMelden(null); }});
}
// Versandweg der Rechnungen dieses Patienten von Hand festlegen (Klick auf das Abzeichen am Namen).
function versandFeld(v) {
  const feld = $('pk-versand-feld');
  if (!v || !v.rechnung) return;
  if (!feld.hidden) { feld.hidden = true; return; }
  const aktuell = v.weg === 'mail' ? 'mail' : v.weg === 'post' ? (v.duplikat ? 'postdup' : 'post') : '';
  const zeile = (wert, text) => { const l = document.createElement('label'), r = Object.assign(document.createElement('input'), {type: 'radio', name: 'pk-vw', value: wert, checked: wert === aktuell}); l.append(r, text); return l; };
  const mail = Object.assign(document.createElement('input'), {type: 'email', placeholder: 'E-Mail-Adresse', value: v.email || v.t2email || '', autocomplete: 'off'});
  const handy = Object.assign(document.createElement('input'), {type: 'text', placeholder: 'Handynummer (für das Passwort per SMS)', value: v.handy || v.t2handy || '', autocomplete: 'off'});
  mail.setAttribute('aria-label', 'E-Mail-Adresse'); handy.setAttribute('aria-label', 'Handynummer');
  const pwZeile = (wert, text) => { const l = document.createElement('label'), r = Object.assign(document.createElement('input'), {type: 'radio', name: 'pk-pw', value: wert, checked: wert === (v.wunsch || '')}); l.append(r, text); return l; };
  const passwort = document.createElement('div'); passwort.className = 'passwort';
  const pwTitel = document.createElement('span'); pwTitel.textContent = 'Passwort für die verschlüsselte Rechnung';
  passwort.append(pwTitel, pwZeile('', 'Passwort nach Einstellung der Kasse'), pwZeile('sms', 'Passwort per SMS'), pwZeile('birthdate', 'Passwort ist das Geburtsdatum (TTMMJJJJ)'));
  const kontakt = document.createElement('div'); kontakt.className = 'kontakt'; kontakt.append(mail, handy, passwort);
  const titel = document.createElement('strong'); titel.textContent = 'Wie soll die Rechnung dieses Patienten verschickt werden?';
  const knoepfe = document.createElement('div'); knoepfe.className = 'knoepfe';
  const ok = Object.assign(document.createElement('button'), {type: 'button', className: 'primary', textContent: 'Merken'});
  const zu = Object.assign(document.createElement('button'), {type: 'button', className: 'secondary', textContent: 'Abbrechen'});
  knoepfe.append(ok, zu);
  feld.replaceChildren(titel, zeile('post', 'Per Post'), zeile('postdup', 'Per Post mit Duplikat'), zeile('mail', 'Per E-Mail (verschlüsselt)'), kontakt, zeile('', 'Kein fester Weg (Vorgabe der Einstellungen)'), knoepfe);
  const zeigen = () => { kontakt.hidden = (feld.querySelector('input[name=pk-vw]:checked') || {}).value !== 'mail'; };
  feld.addEventListener('change', zeigen); zeigen();
  zu.onclick = () => { feld.hidden = true; };
  ok.onclick = async () => {
    const wahl = (feld.querySelector('input[name=pk-vw]:checked') || {}).value || '';
    ok.disabled = true;
    try {
      if (wahl === '') await api('versand_merken', {invoice_id: v.rechnung, vergessen: true});
      else await api('versand_merken', {invoice_id: v.rechnung, weg: wahl === 'mail' ? 'mail' : 'post', duplikat: wahl === 'postdup', email: wahl === 'mail' ? mail.value : v.email, handy: handy.value, passwort: (feld.querySelector('input[name=pk-pw]:checked') || {}).value || ''});
      feld.hidden = true; meldung('Versandweg gespeichert.', true);
      try { $('work').contentWindow.postMessage({typ: 'ks-versand-neu'}, location.origin); } catch { /* Ansicht lädt noch */ }
      liste();
    } catch (e) { meldung(e.message); } finally { ok.disabled = false; }
  };
  feld.hidden = false;
}
async function akteOeffnen() {
  const p = patient(), a = ansicht && ansicht.visit === (p || {}).visit ? ansicht : null, nr = (a || p || {}).nummer || '';
  if (!/^[1-9][0-9]{0,11}$/.test(nr)) return;
  const hinweis = text => { const g = $('pk-geb'); g.dataset.hinweis = '1'; g.textContent = text; setTimeout(() => { delete g.dataset.hinweis; patientKarte(); }, 5000); };   // nur der Erfolg; Fehler bleiben als Meldung stehen
  try {
    const r = await fetch('/arbeitsplatz/akte', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json'},
      body: JSON.stringify({modul: 'kasse', csrf: SUITE_CSRF, patientennummer: nr})});
    const j = await r.json().catch(() => ({}));
    if (r.ok) hinweis('Akte wird in T2med geöffnet (' + (j.platz || 'dieser PC') + ').');
    else window.Praxisherz.akteFehler(j, $('patient-karte'), r.status);   // mit Knopf „Diesen PC erkennen“, wenn der PC unbekannt ist
  } catch { meldung('Keine Verbindung zum Server.'); }
}
function zumPatienten() {
  const p = patient(); if (!p) return;
  aktiv = 'patient'; $('detail').hidden = true; $('work').hidden = false;
  $('work').src = BASE + 'kassieren?eingebettet=1&v=' + encodeURIComponent(p.visit);
  anzeigen();
}
function tabWaehlen(tab) {
  if (!ansicht) return;
  ansicht.tab = tab; patientKarte();
  try { $('work').contentWindow.postMessage({typ: 'ks-tab', tab}, location.origin); } catch { /* Ansicht lädt noch */ }
}
function patientEntfernen() {
  try { sessionStorage.removeItem(PK); } catch { /* ohne sessionStorage */ }
  if (PH) PH.vergessen();   // auch in den anderen Modulen dieses Tabs
  if (aktiv === 'patient' || aktiv === 'start') frei(); else patientKarte();
}
// Übergabe aus einem anderen Modul (#uebergabe=<code>, z. B. „Zur Kasse“ in Signatur): einmalig einlösen, dann wie ein Aufruf aus T2med.
let uebergabe = null;
// Patient dieses Tabs für alle Module (core.js): Kennung, unter der die Kasse den gerade übernommenen Patienten führt.
const PH = window.Praxisherz && window.Praxisherz.patient;
let uebernahmeId = '';
(() => {
  const m = /^#uebergabe=([0-9a-f]{32})$/.exec(location.hash || '');
  if (m) {
    history.replaceState(null, '', location.pathname + location.search);
    // „Zur Kasse“ aus Signatur: derselbe Patient wie im Tab gemerkt (kein neuer Patient für die anderen Module).
    const g = PH && PH.lesen();
    if (g) uebernahmeId = g.id;
    uebergabe = api('uebergabe_einloesen', {code: m[1]}).then(r => { startHash = '#' + (r.url.split('#')[1] || ''); }).catch(e => meldung(e.message));
    return;
  }
  if (!PH) return;
  // Gilt der Patient oben nicht mehr (anderswo entfernt oder neuer Patient aus T2med), verschwindet er hier auch.
  const p = patient();
  if (p && p.ph && !PH.gilt(p.ph)) { try { sessionStorage.removeItem(PK); } catch { /* ohne sessionStorage */ } }
  if (startHash) return;
  // Patient aus einem anderen Modul dieses Tabs (z. B. Fragebogen aus T2med) mit dessen T2med-Zugang übernehmen.
  const schon = (patient() || {}).ph || '';
  uebergabe = PH.holen('kasse', schon).then(h => {
    if (!h) return null;
    if (h.fehler) { meldung(h.fehler, !!h.ersatz); return null; }
    uebernahmeId = h.id;
    return api('uebergabe_einloesen', {code: h.code, von: h.von}).then(r => { startHash = '#' + (r.url.split('#')[1] || ''); }).catch(e => meldung(e.message));
  });
})();
function startOeffnen() {
  if (!startHash) return;
  aktiv = 'start'; $('detail').hidden = true; $('work').hidden = false;
  $('work').src = BASE + 'kassieren?eingebettet=1' + startHash; startHash = '';
}

// leise: Abfragen, die ohne Zutun der Person laufen. Sie tragen X-Praxisherz-Hintergrund, damit die Basis die Sitzung dafür nicht verlängert
// (sonst würde auf dieser Seite nie wegen Untätigkeit abgemeldet).
// Meldung an der Stelle statt eines Browser-Fensters. Technische Angaben wie „(HTTP 403)“ stehen nicht im Satz, sondern hinter „Details“.
function meldung(text, ok = false) {
  let kasten = document.getElementById('ks-meldung');
  if (!kasten) {
    kasten = document.createElement('div');
    kasten.id = 'ks-meldung';
    const kopf = document.querySelector('main .seitenkopf');
    if (kopf) kopf.insertAdjacentElement('afterend', kasten); else (document.querySelector('main') || document.body).prepend(kasten);
  }
  clearTimeout(meldung.uhr);
  const roh = String(text || 'Das hat nicht geklappt. Bitte noch einmal versuchen.');
  const technik = [];
  const satz = roh.replace(/\s*\((HTTP \d{3})\)/g, (_, t) => { technik.push(t); return ''; }).replace(/\s+\./g, '.').trim();
  kasten.className = 'ks-meldung ' + (ok ? 'notice' : 'error'); // Farben wie p.notice/p.error der Basis
  kasten.setAttribute('role', ok ? 'status' : 'alert');
  kasten.textContent = '';
  const zeile = document.createElement('span'); zeile.className = 'ks-m-text'; zeile.textContent = satz; kasten.appendChild(zeile);
  if (technik.length) {
    const d = document.createElement('details'); const s = document.createElement('summary'); s.textContent = 'Details';
    const t = document.createElement('span'); t.textContent = 'Technische Angabe für den Admin: ' + technik.join(', ');
    d.appendChild(s); d.appendChild(t); kasten.appendChild(d);
  }
  const zu = document.createElement('button'); zu.type = 'button'; zu.className = 'ks-m-zu'; zu.setAttribute('aria-label', 'Meldung schließen'); zu.textContent = '×';
  zu.onclick = () => { kasten.remove(); };
  kasten.appendChild(zu);
  kasten.scrollIntoView({block: 'nearest'});
  if (ok) meldung.uhr = setTimeout(() => { kasten.remove(); }, 8000);
}

async function api(action, data = {}, leise = false) {
  const response = await fetch(BASE + 'api.php', {method: 'POST', credentials: 'same-origin', cache: 'no-store',
    headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': SUITE_CSRF, ...(leise ? {'X-Praxisherz-Hintergrund': '1'} : {})}, body: JSON.stringify({action, ...data})});
  const result = await response.json().catch(() => null);
  if (!result) throw new Error('Nicht bestätigt. Vielleicht sind Sie nicht mehr angemeldet – bitte die Seite neu laden.');   // z. B. Anmeldeseite statt Antwort: nie als Erfolg zählen
  if (!response.ok || result.error) throw new Error(result.error || 'Anfrage fehlgeschlagen.');
  return result;
}
// Aufträge, die auf „Rückgängig“ warten (rueckfrage.js), gehören dieser Seite, auch die der eingebetteten Ansicht: Die Zeile in der Liste zeigt den Stand.
window.ksVersandHoeren(d => {
  if (d.aktion === 'versand_senden' && d.stand === 'zurueck') d.ids.forEach(id => markiert.add(id));   // Kästchen wieder angehakt
  anzeigen();
  if (d.stand === 'ok' || d.stand === 'fehler') liste();
});
const wartet = i => window.ksVersandStand(i.id) !== '';
/** Storno gilt: Ein noch wartender Versand dieser Rechnung geht nicht mehr hinaus (der Server prüft es ebenfalls). */
const stornoGilt = item => { for (const wen of ['z:' + item.id, item.number]) window.ksVersandOhne(wen, 'ist storniert'); };
// „Versandt“: per Post oder E-Mail verschickt (auch im Testmodus), in der Praxis gedruckt oder als überwiesen gemerkt (auch offene Überweisung der Kasse).
const versandt = i => !i.erledigt && ((i.letter && i.letter.status === 'sent') || (i.mail && (i.mail.status === 'sent' || i.mail.status === 'simulated')) || i.printed || i.transfer);
const gruppe = i => i.erledigt ? (i.open_transfer ? 'versandt' : 'bezahlt') : versandt(i) ? 'versandt' : i.parked ? 'zurueckgestellt' : 'offen';
const zeit = i => i.erledigt ? i.at : i.received_at;
const istT2med = i => !i.erledigt || i.t2med;
const imFilter = i => (filter === 'alle' || gruppe(i) === filter) && (art === 'alle' || (art === 't2med') === istT2med(i));
const alter = i => { const s = Math.max(0, jetzt - zeit(i)), m = Math.floor(s / 60), h = Math.floor(m / 60); return s < 90 ? 'gerade eben' : m < 60 ? 'vor ' + m + ' Min' : h < 24 ? 'vor ' + h + ' Std' : 'vor ' + Math.floor(h / 24) + ' Tg'; };
const frisch = i => !i.erledigt && jetzt - i.received_at <= FRISCH;
// Handy (Entwurf A, Wahl des Nutzers 02.12.2026): Unter 760 px zeigt die Seite zuerst nur die Liste; Antippen öffnet die Kassenansicht
// als ganze Seite (body.ks-auf), „Rechnungen“ führt zurück. Von selbst vorgewählte Rechnungen wechseln die Ansicht nicht.
let letzterKlick = 0;
const handyAuf = (immer = false) => { if (immer || Date.now() - letzterKlick < 8000) { document.body.classList.add('ks-auf'); letzterKlick = 0; window.scrollTo(0, 0); } };
document.querySelector('.start-left').addEventListener('click', () => { letzterKlick = Date.now(); }, true);
$('ks-zurueck').onclick = () => { document.body.classList.remove('ks-auf'); };
const frei = () => { handyAuf(); aktiv = null; ansicht = null; $('detail').hidden = true; $('work').hidden = false; $('work').src = BASE + 'kassieren?neu=1&t=' + Date.now(); anzeigen(); };

async function oeffnen(invoice, aktion) {
  try {
    const result = await api('inbox_visit', {invoice_id: invoice.id});
    handyAuf(); aktiv = invoice.id; $('detail').hidden = true; $('work').hidden = false;
    // Der Kopf nennt gleich den Patienten dieser Rechnung (nicht erst leer, dann neu): Die Liste darunter springt nicht. Die Kassenansicht ergänzt den Rest (ks-ansicht).
    ansicht = {modus: 'eingang', visit: '', name: invoice.patient, geburt: invoice.birthdate || '', nummer: '', rechnungen: 1, tab: 'rechnung', versand: null};
    const params = new URLSearchParams({rechnung: invoice.id}); if (aktion) params.set('aktion', aktion);
    $('work').src = BASE + 'kassieren?' + params.toString() + '#' + (result.url.split('#')[1] || '');
    anzeigen();
  } catch (error) { meldung(error.message); }
}
/** Zusatzwerte zu einem Termin: Knopf „Vertrag ans Pad“ oder „Rechnung und Zahlung“ im Kalender (?labor=…) und der Rückweg aus Signatur. */
async function laborOeffnen(kennung) {
  try {
    const result = await api('labor_visit', {kennung});
    handyAuf(true); aktiv = 'labor'; $('detail').hidden = true; $('work').hidden = false;
    ansicht = {modus: 'eingang', visit: '', name: '', geburt: '', nummer: '', rechnungen: 0, tab: 'rechnung', versand: null};
    $('work').src = BASE + 'kassieren?labor=1#' + (result.url.split('#')[1] || '');
  } catch (error) { meldung(error.message); if (aktiv !== 'labor') frei(); }
}
/** Gemeint ist der Auftrag aus der Adresse, sonst der, für den gerade unterschrieben wurde (einmal, höchstens eine Stunde). */
const laborKennung = (() => {
  const k = new URLSearchParams(location.search).get('labor');
  let weg = '';
  try { const d = JSON.parse(sessionStorage.getItem('ks-labor') || 'null'); sessionStorage.removeItem('ks-labor'); if (d && Date.now() - d.zeit < 3600000) weg = d.kennung; } catch { /* ohne sessionStorage */ }
  const gilt = x => /^[a-f0-9]{32}$/.test(x || '') ? x : '';
  if (k !== null) history.replaceState(null, '', location.pathname + location.hash);
  return gilt(k) || (location.search || location.hash ? '' : gilt(weg));
})();
async function marke(invoice, tag, an) {
  try { await api('inbox_tag', {invoice_id: invoice.id, tag, on: an}); await liste(); } catch (error) { meldung(error.message); }
}
const lautT2med = item => 'bezahlt laut T2med' + (item.laut_t2med ? ' am ' + item.laut_t2med.split('-').reverse().join('.') : '');
/** Von selbst abgehakt, weil T2med die Rechnung als bezahlt führt: nur ein Vermerk, mit einem Klick zurück. */
function detailT2med(item) {
  const box = $('detail'); box.replaceChildren(el('h2', 'T2med-Rechnung ' + item.number), el('p', (item.patient || 'Patient') + ' · ' + euro(item.amount_cents)), el('p', lautT2med(item).replace(/^b/, 'B') + '. Das Geld ist in T2med gebucht und zählt hier nicht als Einnahme.', 'muted'));
  const aktionen = el('div', '', 'actions'), k = el('button', '', 'secondary mit-icon'); k.type = 'button'; k.append(sym('rueckgaengig'), 'Doch offen');
  if (item.pdf) { const a = el('a', 'Rechnung (PDF)', 'button secondary'); a.href = BASE + 'beleg.php?e=' + encodeURIComponent(item.id); a.target = '_blank'; a.rel = 'noopener'; aktionen.append(a); }
  k.onclick = async () => { k.disabled = true; try { const j = await api('t2med_doch_offen', {invoice_id: item.id}); meldung(j.message, true); } catch (error) { meldung(error.message); } await liste(); if (aktiv === item.id) frei(); };
  aktionen.append(k); box.append(aktionen);
}
function detail(item) {
  handyAuf(); aktiv = item.id; ansicht = null; $('work').hidden = true; const box = $('detail'); box.hidden = false; box.replaceChildren();
  if (item.laut_t2med !== undefined) { detailT2med(item); anzeigen(); return; }
  const pdf = BASE + 'beleg.php?p=' + encodeURIComponent(item.id);
  box.append(el('h2', (item.t2med ? 'T2med-Rechnung ' : 'Rechnung ') + item.number), el('p', (item.patient || 'Patient') + ' · ' + euro(item.amount_cents) + ' · ' + (ART[item.method] || item.method)));
  box.append(el('p', (item.open_transfer ? 'Überweisung offen seit ' : item.bezahlt ? 'Bezahlt am ' : 'Ausgestellt am ') + new Date(item.at * 1000).toLocaleString('de-DE', {day: '2-digit', month: '2-digit', year: 'numeric', ...(item.nur_tag ? {} : {hour: '2-digit', minute: '2-digit'})}), 'muted'));
  const aktionen = el('div', '', 'actions');
  const a = el('a', 'Rechnung / Beleg (PDF)', 'button secondary'); a.href = pdf; a.target = '_blank'; a.rel = 'noopener'; aktionen.append(a);
  box.append(aktionen);
  if (item.open_transfer) {
    const g = el('button', '', 'primary mit-icon'); g.type = 'button'; g.append(sym('euro'), 'Geld ist da'); g.title = 'Die Überweisung ist eingegangen'; aktionen.prepend(g);
    g.onclick = async () => {
      const datum = await window.ksGeldIstDa(aktionen, {nummer: item.number, patient: item.patient || '', betrag: euro(item.amount_cents), rechnungstag: item.rechnungstag, heute});
      if (!datum || g.disabled) return;
      g.disabled = true; g.setAttribute('aria-busy', 'true');
      try { const j = await api('geldeingang', {payment_id: item.id, datum}); meldung(j.message, !j.hinweis); tag(true); } catch (error) { meldung(error.message); }
      await liste();   // auch nach einem Fehler: Vielleicht hat ein anderer PC sie schon bestätigt
      if (aktiv !== item.id) return;   // inzwischen eine andere Rechnung geöffnet
      const neu = erledigt.find(x => x.id === item.id); if (neu) detail(neu); else frei();
    };
  }
  if (item.storno) {
    const s = el('div', '', 'storno-box'); s.append(el('p', 'Storniert am ' + new Date(item.storno.at * 1000).toLocaleString('de-DE', {day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit'}) + ' mit Stornorechnung ' + item.storno.number + '. Die ursprüngliche Rechnung bleibt für die Buchhaltung erhalten.', 'tag warn'));
    const l = el('a', 'Stornorechnung (PDF)', 'button secondary'); l.href = BASE + 'beleg.php?s=' + encodeURIComponent(item.storno.id); l.target = '_blank'; l.rel = 'noopener';
    const knoepfe = el('div', '', 'actions'); knoepfe.append(l); s.append(knoepfe); box.append(s);
    if (bondrucker) {
      const d = el('button', '', 'secondary mit-icon'), auftrag = 'storno-' + crypto.randomUUID(); d.type = 'button'; d.append(sym('drucken'), 'Stornorechnung drucken'); knoepfe.append(d);
      d.onclick = async () => {
        d.disabled = true;
        try { const j = await api('storno_print', {storno_id: item.storno.id, request_id: auftrag}); meldung(j.message, j.status !== 'unknown'); } catch (error) { meldung(error.message); } finally { d.disabled = false; }
      };
    }
  } else if (rechte.storno || item.open_transfer) {   // offene Überweisung: Wer kassieren darf, darf sie stornieren; der Server prüft den Stand
    const knopf = el('button', '', 'secondary mit-icon danger'); knopf.type = 'button'; knopf.append(sym('storno'), 'Stornieren'); aktionen.append(knopf);
    knopf.onclick = async () => {
      const antwort = await window.ksStornoFrage(aktionen, {nummer: item.number, patient: item.patient || '', betrag: euro(item.amount_cents), art: item.method, offen: item.open_transfer, t2med: item.t2med});
      if (!antwort || knopf.disabled) return;
      knopf.disabled = true; knopf.setAttribute('aria-busy', 'true');
      try { const j = await api('storno', {payment_id: item.id, note: antwort.grund, offen: !!item.open_transfer}); stornoGilt(item); meldung(j.message, !j.hinweis); } catch (error) { meldung(error.message); }
      await liste();   // auch nach einem Fehler: Vielleicht hat ein anderer PC sie schon storniert
      if (aktiv !== item.id) return;
      const neu = erledigt.find(x => x.id === item.id); if (neu) detail(neu); else frei();
    };
  }
  anzeigen();
}
// Vorgangsspalte (docs/MODUL-GESTALTUNG.md): Zeile mit Seitenstreifen für den Zustand, runde Symbolknöpfe, Löschen mit Rückfrage (core.js).
const SYMBOL = {zurueck: 'uhr', holen: 'rueckgaengig', bank: 'ueberweisung', muell: 'loeschen'};   // eigene Namen → gemeinsame Symbole
function symbolKnopf(symbol, titel, fn, rot) {
  const b = document.createElement('button'); b.type = 'button'; b.className = 'ib klein' + (rot ? ' rot' : ''); b.title = titel; b.setAttribute('aria-label', titel); b.append(sym(SYMBOL[symbol])); b.onclick = fn; return b;
}
function zeilenKopf(i, klick) {
  const kopf = el('button', '', 'vg-zeile-kopf'); kopf.type = 'button'; kopf.onclick = klick;
  const name = el('span', ''); name.append(el('strong', i.patient || 'Patient'), el('small', i.number + ' · ' + alter(i)));
  kopf.append(name, el('span', euro(i.amount_cents), 'vg-wert'));
  return kopf;
}
function zeile(invoice) {
  if (invoice.erledigt) return zeileErledigt(invoice);
  const gesendet = versandt(invoice), farbe = gesendet ? 'blau' : invoice.parked ? 'gelb' : 'gruen';
  const box = el('div', '', 'vg-zeile ' + farbe + (invoice.id === aktiv ? ' aktiv' : '')); box.dataset.id = invoice.id;
  const marken = el('span', '', 'vg-marken');
  if (invoice.t2med) marken.append(t2medMarke('Patient ist mit T2med verbunden: Zahlungen werden in der Akte dokumentiert'));
  if (invoice.parked && filter === 'alle') marken.append(el('span', 'zurückgestellt', 'tag warn'));
  if (invoice.transfer) marken.append(el('span', 'überwiesen', 'tag info'));
  if (invoice.letter && invoice.letter.status === 'sent') marken.append(el('span', invoice.letter.duplikat ? 'per Post + Duplikat' : 'per Post', 'tag info'));
  if (invoice.mail && invoice.mail.status) marken.append(el('span', invoice.mail.status === 'sent' ? 'per E-Mail' : invoice.mail.status === 'simulated' ? 'E-Mail (Test)' : 'E-Mail unklar', invoice.mail.status === 'unknown' ? 'tag warn' : 'tag info'));
  if (wartet(invoice)) marken.append(el('span', 'wird gleich verschickt', 'tag warn'));
  else if (versandMoeglich() && !gesendet) {   // schon versandt: weder Kästchen noch „nicht möglich“ (irritiert nur)
    // Sammelversand: Kästchen zum Markieren und der Weg, den diese Rechnung nähme (gespeichert je Patient oder Regel der Einstellungen).
    const v = invoice.versand || {}, kasten = Object.assign(document.createElement('input'), {type: 'checkbox', className: 'versand-wahl', checked: markiert.has(invoice.id)});
    kasten.title = 'Für den Sammelversand markieren'; kasten.setAttribute('aria-label', 'Rechnung ' + invoice.number + ' für den Sammelversand markieren');
    kasten.onchange = () => { if (kasten.checked) markiert.add(invoice.id); else markiert.delete(invoice.id); versandLeiste(); };
    marken.prepend(kasten);
    if (v.weg) {   // nur geplant: eindeutig von „per Post“/„per E-Mail“ (verschickt) unterscheiden
      const t = el('small', v.weg === 'mail' ? 'E-Mail' : v.duplikat ? 'Post, Duplikat' : 'Post');
      t.title = 'Noch nicht verschickt. ' + (v.gespeichert ? 'Versandweg ist für diesen Patienten gespeichert.' : 'Kein Versandweg gespeichert – Vorgabe aus den Einstellungen (Sammelversand).')
        + ' Zum Verschicken das Kästchen anhaken und in der Leiste verschicken.';
      marken.append(t);
    }
    else if (v.wunsch) { const t = el('span', (v.wunsch === 'mail' ? 'E-Mail' : 'Post') + ' nicht möglich', 'tag warn'); marken.append(t); if (v.grund) marken.append(el('small', v.grund));
      if (v.fremd && v.rid && rechte.patienten) marken.append(Object.assign(el('a', 'Im Verzeichnis ändern'), {href: '/verwaltung/patienten?id=' + v.rid + '#fremd'})); }
  }
  const knoepfe = el('span', '', 'vg-aktionen');
  knoepfe.append(symbolKnopf(invoice.parked ? 'holen' : 'zurueck', invoice.parked ? 'Zurückholen (wieder unter „Offen“)' : 'Zurückstellen (aus „Offen“ ausblenden)', () => marke(invoice, 'parked', !invoice.parked)));
  knoepfe.append(symbolKnopf('bank', invoice.transfer ? 'Nicht überwiesen' : 'Als überwiesen merken', () => marke(invoice, 'transfer', !invoice.transfer)));
  if (rechte.inbox) {
    const del = symbolKnopf('muell', 'Rechnung aus dem Eingang löschen', async () => { try { await api('inbox_delete', {invoice_id: invoice.id}); window.ksVersandOhne(invoice.id, 'ist gelöscht'); await liste(); } catch (error) { meldung(error.message); } }, true);
    del.dataset.loeschen = 'Rechnung löschen?';
    knoepfe.append(del);
  }
  const fuss = el('div', '', 'vg-fuss'); fuss.append(marken, knoepfe);
  box.append(zeilenKopf(invoice, () => oeffnen(invoice)), fuss);
  return box;
}
const versandMoeglich = () => !!rechte.letter && (letter || !!versand.email);
const sichtbareOffene = () => [...document.querySelectorAll('#inbox .vg-zeile')].map(z => items.find(i => i.id === z.dataset.id)).filter(Boolean);
/** Leiste über der Liste: alle sichtbaren markieren, markierte nach dem Versandweg je Patient verschicken. */
function versandLeiste() {
  const leiste = $('versand-leiste');
  for (const id of [...markiert]) if (!items.some(i => i.id === id)) markiert.delete(id);
  const offene = sichtbareOffene().filter(i => !wartet(i));   // was schon auf „Rückgängig“ wartet, geht nicht noch einmal
  leiste.hidden = !versandMoeglich() || offene.length === 0;
  if (leiste.hidden) return;
  const alleAn = offene.length > 0 && offene.every(i => markiert.has(i.id));
  const alle = el('button', alleAn ? 'Keine markieren' : 'Alle markieren', 'secondary'); alle.type = 'button';
  alle.onclick = () => { for (const i of offene) { if (alleAn) markiert.delete(i.id); else markiert.add(i.id); } anzeigen(); };
  if (!markiert.size) { leiste.replaceChildren(alle, el('span', 'Rechnungen ankreuzen', 'muted small')); return; }
  const los = el('button', markiert.size + ' verschicken', 'primary mit-icon'); los.type = 'button';
  los.prepend(sym('senden'));
  los.onclick = async () => {
    const wahl = items.filter(i => markiert.has(i.id) && !wartet(i)), plan = w => wahl.filter(i => (i.versand || {}).weg === w);
    const post = plan('post'), mail = plan('mail'), aus = wahl.length - post.length - mail.length;
    const zeilen = [['Per Post', post.length + (post.some(i => i.versand.duplikat) ? ' (davon ' + post.filter(i => i.versand.duplikat).length + ' mit Duplikat)' : '')], ['Per E-Mail', String(mail.length) + (mail.length ? ' (verschlüsselt)' : '')]];
    // Adresse oder Nummer eines Heims: geht hier nie mit; eine Auskunftsperson hat dieselbe Nummer: nur sagen
    for (const i of wahl.filter(i => i.versand?.fremd)) zeilen.push(['Ausgelassen', 'Rechnung ' + i.number + ': ' + i.versand.grund]);
    for (const i of mail.filter(i => i.versand.hinweis)) zeilen.push(['Hinweis', 'Rechnung ' + i.number + ': ' + i.versand.hinweis]);
    const uebrig = aus - wahl.filter(i => i.versand?.fremd).length;
    if (uebrig) zeilen.push(['Ausgelassen', uebrig + ' (kein Versandweg gespeichert oder Versand nicht möglich)']);
    // Per E-Mail ohne schriftliche Einwilligung (Fragebogen, Unterschrift am Pad): nur nach dieser Warnung; gilt dann als mündlich (Praxis → Verzeichnis).
    const ohne = mail.filter(i => i.versand.ohne_einwilligung).length;
    if (ohne) zeilen.push(['Achtung', ohne + ' per E-Mail ohne schriftliche Einwilligung – nur senden, wenn diese Patienten mündlich zugestimmt haben; das wird mit Ihrem Namen vermerkt.']);
    zeilen.push(['Folge', versand.live ? 'Post kostet Porto und Druck; ein zweiter Versand derselben Rechnung ist nicht möglich.' : 'Testmodus der Kasse: E-Mails werden nicht verschickt.']);
    if (!(await window.ksRueckfrage(leiste, {titel: wahl.length + (wahl.length === 1 ? ' Rechnung' : ' Rechnungen') + ' verschicken?', ja: 'Ja, verschicken', zeilen, rot: ohne > 0}))) return;
    const nun = wahl.filter(i => !wartet(i) && items.some(x => x.id === i.id));   // während der Rückfrage hat sich vielleicht etwas geändert
    if (!nun.length) { anzeigen(); return; }
    nun.forEach(i => markiert.delete(i.id));
    const wege = [...new Set(nun.map(i => (i.versand || {}).weg))];
    window.ksVerschicken({aktion: 'versand_senden', daten: {muendlich: ohne > 0}, was: nun.length === 1 && wege[0] ? (wege[0] === 'mail' ? 'per E-Mail' : 'per Post') : '',
      posten: nun.map(i => ({id: i.id, nummer: i.number})), kopf: {'X-Praxisherz-Csrf': SUITE_CSRF}});
  };
  los.title = 'Markierte Rechnungen auf dem gemerkten Weg je Patient verschicken';
  leiste.replaceChildren(alle, los);
}
function zeileErledigt(item) {
  const box = el('div', '', 'vg-zeile ' + (item.storno ? 'rot' : item.open_transfer ? 'gelb' : 'grau') + (item.id === aktiv ? ' aktiv' : '')); box.dataset.id = item.id;
  const marken = el('span', '', 'vg-marken');
  if (item.laut_t2med !== undefined) marken.append(el('span', lautT2med(item), 'tag ok'));
  else marken.append(mitSymbol(el('span', item.open_transfer ? 'Überweisung offen' : ART[item.method] || item.method, item.open_transfer ? 'tag warn' : 'tag ok'), ZAHL_SYMBOL[item.method]));
  if (item.t2med && item.laut_t2med === undefined) marken.append(el('span', 'T2med', 'tag info'));
  if (item.storno) marken.append(el('span', 'storniert · ' + item.storno.number, 'tag err'));
  const fuss = el('div', '', 'vg-fuss'); fuss.append(marken);
  box.append(zeilenKopf(item, () => detail(item)), fuss); return box;
}
function anzeigen() {
  const suche = $('inv-search').value.trim().toLowerCase().split(/\s+/).filter(Boolean);
  const alle = [...items, ...erledigt].sort((a, b) => zeit(b) - zeit(a)), zaehl = {offen: 0, versandt: 0, bezahlt: 0, zurueckgestellt: 0, alle: alle.length};
  for (const i of alle) if (art === 'alle' || (art === 't2med') === istT2med(i)) { zaehl[gruppe(i)]++; }
  zaehl.alle = alle.filter(i => art === 'alle' || (art === 't2med') === istT2med(i)).length;
  $('kinds').replaceChildren(...ARTEN.map(([id, text]) => { const b = el('button', text, 'vg-chip' + (id === art ? ' on' : '')); b.type = 'button'; b.setAttribute('aria-pressed', String(id === art)); b.onclick = () => { art = id; anzeigen(); }; return b; }));
  const knopf = (klasse, trenner) => ([id, text]) => {
    const b = el('button', text + trenner, klasse + (id === filter ? ' on' : '')); b.append(el('span', String(zaehl[id]), 'n')); b.type = 'button'; b.setAttribute('aria-pressed', String(id === filter));
    b.onclick = () => { filter = id; anzeigen(); }; return b;
  };
  $('tabs').replaceChildren(...FILTER.map(knopf('vg-tab', '')));
  const [bezahlt, gesamt] = ABLAGE.map(knopf('', '\u00a0'));   // Abgelegtes: eigene Zeile unter den Reitern, genauso ein Klick
  $('ablage').replaceChildren('Ablage: ', bezahlt, el('span', '·'), gesamt);
  const sichtbar = alle.filter(i => imFilter(i) && suche.every(t => ((i.patient || '') + ' ' + i.number).toLowerCase().includes(t)));
  $('inbox').replaceChildren(...sichtbar.map(zeile));
  $('inbox-empty').hidden = sichtbar.length > 0;
  versandLeiste();
  $('free-entry').classList.toggle('aktiv', aktiv === null);
  patientKarte();
}
function inArbeit() { try { return $('work').contentDocument.body.dataset.dirty === '1'; } catch { return false; } }
// Läuft die Liste gerade, wird sie danach genau einmal neu geladen (statt mehrere Anfragen gleichzeitig).
let listeLaeuft = null, listeNochmal = false;
async function liste(still = false) {
  if (listeLaeuft) { listeNochmal = true; return listeLaeuft; }
  listeLaeuft = listeLaden(still);
  try { await listeLaeuft; } finally { listeLaeuft = null; }
  if (listeNochmal) { listeNochmal = false; await liste(true); }
}
async function listeLaden(still) {
  if (ersterLauf && uebergabe) { await uebergabe; uebergabe = null; }
  const startSeite = ersterLauf && (!!startHash || !!patient() || !!laborKennung);
  if (ersterLauf && (startHash || patient())) handyAuf(true);   // Aufruf aus T2med oder gemerkter Patient: gleich zur Kassenansicht
  if (ersterLauf && laborKennung) laborOeffnen(laborKennung); else if (ersterLauf && startHash) startOeffnen(); else if (ersterLauf && patient()) zumPatienten();
  try {
    // offene und erledigte Rechnungen gleichzeitig holen (früher nacheinander)
    const [result, proc] = await Promise.all([api('open_inbox', {}, still), api('processed', {}, still).catch(() => null)]); items = result.items || [];
    if (proc) { heute = proc.heute || heute; bondrucker = !!proc.bondrucker; rechte = {...rechte, ...(proc.rights || {})}; erledigt = (proc.items || []).map(x => ({...x, erledigt: true})); } else erledigt = [];
    letter = !!(result.letter && result.letter.enabled); versand = result.versand || {};
    jetzt = result.now || Math.floor(Date.now() / 1000); rechte = {...rechte, ...(result.rights || {})};
    items.sort((a, b) => b.received_at - a.received_at);
    // Die neueste Rechnung ist zuerst vorgewählt; später eingehende nur, wenn gerade nichts in Arbeit ist (nie mitten im Vorgang umschalten).
    const offen = items.filter(i => gruppe(i) === 'offen'), neueste = offen[0];
    const neu = neueste && bekannt && !bekannt.has(neueste.id);
    bekannt = new Set(items.map(i => i.id));
    // Aus der Patientenkarte eines anderen Moduls: ?rechnung=<Kennung> öffnet genau diese Rechnung.
    const gewuenscht = ersterLauf && !startHash ? new URLSearchParams(location.search).get('rechnung') : '';
    if (gewuenscht) {
      history.replaceState(null, '', location.pathname);
      const r = items.find(i => i.id === gewuenscht);
      if (r) { ersterLauf = false; oeffnen(r); anzeigen(); return; }
    }
    // Im Tab ist schon ein Patient gewählt (Verzeichnis oder anderes Modul): seine offene Rechnung, sonst die freie Eingabe mit seinem Namen.
    const imTab = ersterLauf && !startSeite && PH && PH.derselbe ? PH.lesen() : null;
    if (imTab && imTab.quelle) {
      const seine = leistungen ? null : offen.find(i => i.birthdate && PH.derselbe(imTab, {name: i.patient, geburtsdatum: i.birthdate}));
      ersterLauf = false;
      if (seine) oeffnen(seine); else frei();
    }
    if (ersterLauf && leistungen && !startSeite) { ersterLauf = false; frei(); }
    if (!startSeite && neueste && (ersterLauf || (neu && frisch(neueste) && (aktiv === null || (fertig !== null && aktiv === fertig)) && !inArbeit()))) oeffnen(neueste);
    if (ersterLauf && !neueste && !startSeite) frei();
    ersterLauf = false;
    anzeigen();
  } catch (error) { if (ersterLauf) { ersterLauf = false; if (!startSeite) frei(); } $('inbox-empty').hidden = false; $('inbox-empty').textContent = error.message; }
}
async function tag(still = false) {
  try {
    const s = await api('day_stats', {}, still);
    $('day-stats').textContent = 'Heute: ' + euro(s.total_cents) + ' · ' + s.card + ' Karte · ' + s.cash + ' bar' + (s.transfer ? ' · ' + s.transfer + ' Überweisung' + (s.transfer === 1 ? '' : 'en') : '');
  } catch { /* Tageswerte sind nur Beiwerk */ }
}
async function einrichtung() {
  const z = $('setup-count'); if (!z) return;
  try { const r = await api('setup_count'); z.hidden = !r.count; z.textContent = String(r.count); z.title = r.red ? r.red + ' Punkt(e) erneut nötig oder fehlerhaft' : 'Offene Einrichtungspunkte'; } catch { /* nur Beiwerk */ }
}
$('free-entry').onclick = frei;
$('inv-search').addEventListener('input', anzeigen);
// Aus der Suche der Seitenleiste: /kasse/?suche=… füllt die Namenssuche vor.
{ const vorgabe = new URLSearchParams(location.search).get('suche'); if (vorgabe) $('inv-search').value = vorgabe.slice(0, 80); }
$('inv-refresh').addEventListener('click', () => { liste(); tag(); });
window.addEventListener('message', event => {
  if (event.origin !== location.origin) return;
  const d = event.data;
  if (d === 'ks-refresh') { liste(); tag(); return; }
  if (d && d.typ === 'ks-fertig') { fertig = aktiv; return; }
  if (d && d.typ === 'ks-naechste') {
    // nächste offene Rechnung in der Reihenfolge der Liste (neueste oben), sonst die freie Eingabe
    const naechste = items.filter(i => gruppe(i) === 'offen' && i.id !== aktiv && !wartet(i))[0];
    fertig = null;
    if (naechste) oeffnen(naechste); else frei();
    return;
  }
  const sauber = x => ({visit: String(x.visit || ''), name: String(x.name || '').slice(0, 80), geburt: String(x.geburt || '').slice(0, 10), nummer: /^[1-9][0-9]{0,11}$/.test(String(x.nummer || '')) ? String(x.nummer) : '',
    gdt: x.gdt === true, rechnungen: Math.max(0, Number(x.rechnungen) || 0), tab: x.tab === 'igel' ? 'igel' : 'rechnung',
    versand: x.versand && typeof x.versand === 'object' ? {rechnung: /^[a-f0-9]{32}$/.test(String(x.versand.rechnung || '')) ? x.versand.rechnung : '', email: String(x.versand.email || '').slice(0, 254), handy: String(x.versand.handy || '').slice(0, 30), t2email: String(x.versand.t2email || '').slice(0, 254), t2handy: String(x.versand.t2handy || '').slice(0, 30), weg: ['post', 'mail'].includes(x.versand.weg) ? x.versand.weg : '', duplikat: !!x.versand.duplikat, passwort: ['sms', 'birthdate'].includes(x.versand.passwort) ? x.versand.passwort : '', wunsch: ['sms', 'birthdate'].includes(x.versand.wunsch) ? x.versand.wunsch : ''} : null});
  if (d && d.typ === 'ks-patient' && typeof d.visit === 'string') {
    const x = sauber(d);
    // Kennung für die anderen Module: übernommen = die des Tabs, sonst (Aufruf aus T2med) neu merken; gleicher Besuch = gleiche Kennung.
    const alt = patient();
    let ph = alt && alt.visit === x.visit && alt.ph ? alt.ph : uebernahmeId;
    if (!ph && PH) ph = PH.merken({modul: 'kasse', pfad: BASE, ref: x.visit, csrf: SUITE_CSRF, name: x.name, geburtsdatum: x.geburt, nummer: x.nummer, gdt: x.gdt});
    try { sessionStorage.setItem(PK, JSON.stringify({visit: x.visit, name: x.name, geburt: x.geburt, nummer: x.nummer, ph})); } catch { /* ohne sessionStorage */ }
    if ($('detail').hidden) { ansicht = {modus: 'patient', ...x}; aktiv = 'patient'; }   // sonst ist inzwischen eine Einzelansicht offen
    anzeigen();
  } else if (d && d.typ === 'ks-ansicht' && typeof d.visit === 'string') {
    if (!$('detail').hidden) return;   // fertig geladen, als schon die Einzelansicht einer anderen Rechnung offen war: nie deren Patienten darüber zeigen
    ansicht = {modus: 'eingang', ...sauber(d)}; patientKarte();
  } else if (d && d.typ === 'ks-patient-aus') {
    if (ansicht && ansicht.visit === d.visit) ansicht = null;
    if (patient() && patient().visit === d.visit) { try { sessionStorage.removeItem(PK); } catch { /* ohne sessionStorage */ } }
    patientKarte();
  }
});
// Liste und Kassenansicht enden am Bildrand: Der Patientenkopf darüber ist je nach Patient verschieden hoch.
// Beim Laden so viel Platz freihalten wie zuletzt (nur eine Zahl, sonst wie vorab.js der Basis): Der Patient steht erst mit der Rechnungsliste fest, Liste und Kassenansicht sollen dabei nicht rutschen.
(() => {
  const platz = $('pk-platz'), schluessel = 'ks-kopf-hoehe';
  if (matchMedia('(max-width: 760px)').matches) return;       // am Handy steht zuerst nur die Liste da
  let hoch = Math.round(parseFloat(getComputedStyle(platz).minHeight)) || 58;
  try { hoch = parseInt(sessionStorage.getItem(schluessel) || String(hoch), 10); } catch { /* ohne sessionStorage */ }
  if (hoch >= 58 && hoch <= 300) { platz.style.minHeight = hoch + 'px'; const frei = () => { platz.style.minHeight = ''; steht.disconnect(); }, steht = new MutationObserver(() => { if (platz.querySelector('ul.pk-reihe')) frei(); });
    steht.observe(platz, { subtree: true, childList: true }); setTimeout(frei, 2000); }      // steht die Leiste, hält sie ihren Platz selbst frei
  addEventListener('pagehide', () => { try { const da = [...platz.children].reduce((summe, e) => summe + e.offsetHeight, 0); if (da && !platz.querySelector('.pk-feld:not([hidden])')) sessionStorage.setItem(schluessel, da); } catch { /* ohne sessionStorage */ } });
})();
new ResizeObserver(() => document.documentElement.style.setProperty('--ks-kopf', $('pk-platz').offsetHeight + 14 + 'px')).observe($('pk-platz'));
$('pk-zum').onclick = zumPatienten;
$('pk-weg').onclick = patientEntfernen;
$('pk-marke').onclick = akteOeffnen;
$('pk-name-knopf').onclick = akteOeffnen;
document.querySelectorAll('.pk-tab').forEach(b => { b.onclick = () => tabWaehlen(b.dataset.tab); });
liste(); tag(); einrichtung();
window.ksRueckPruefen(text => meldung(text));   // Versand, dessen Ergebnis vor dem Seitenwechsel niemand mehr sah (z. B. Karte abgenommen)
setInterval(() => { if (!document.hidden) { liste(true); tag(true); } }, 15000);
// Klingel des Rechnungseingangs: neue Rechnung ⇒ Liste sofort neu (statt erst nach bis zu 15 s). Der Wert kommt ohne Datenbank.
let klingel = null;
setInterval(async () => {
  if (document.hidden) return;
  try {
    const antwort = await fetch(BASE + 'eingang-stand', {credentials: 'same-origin', cache: 'no-store', headers: {'X-Praxisherz-Hintergrund': '1'}});
    if (!antwort.ok) return;
    const stand = (await antwort.json()).stand || '';
    if (klingel !== null && stand !== klingel) {
      liste(true); tag(true);
      // die eingebettete Kassenansicht fragt nicht selbst: Rechnungen des Patienten dort abgleichen
      try { $('work').contentWindow.postMessage({typ: 'ks-klingel'}, location.origin); } catch { /* ohne Kassenansicht */ }
    }
    klingel = stand;
  } catch { /* beim nächsten Mal */ }
}, 2000);
