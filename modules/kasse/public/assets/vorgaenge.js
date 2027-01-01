'use strict';
// Vorgänge: Liste je Tag/Woche/Monat/Jahr, Filter, Abhaken der T2med-Rechnungen, Excel-Export.
const BASE = document.body.dataset.base || '/';
const SUITE_CSRF = (document.querySelector('meta[name="praxisherz-csrf"]') || {}).content || '';
const $ = id => document.getElementById(id);
const el = (tag, text, cls) => { const e = document.createElement(tag); if (text !== undefined && text !== '') e.textContent = text; if (cls) e.className = cls; return e; };
const euro = c => new Intl.NumberFormat('de-DE', {style: 'currency', currency: 'EUR'}).format(c / 100);
const ARTEN = [['tag', 'Tag'], ['woche', 'Woche'], ['monat', 'Monat'], ['jahr', 'Jahr']];
const KINDS = [['alle', 'Alle'], ['t2med', 'T2med'], ['igel', 'IGeL']];
// Gemeinsame Symbole der Basis (gleiche Zeichnungen wie core/php/Symbole.php, aus /assets/symbole.svg) – auch in der eingebetteten Ansicht ohne core.js.
const sym = (name, klasse = 'ico') => { const NS = 'http://www.w3.org/2000/svg', s = document.createElementNS(NS, 'svg'), u = document.createElementNS(NS, 'use'); s.setAttribute('class', klasse); s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('aria-hidden', 'true'); u.setAttribute('href', '/assets/symbole.svg#' + name); s.append(u); return s; };
// Einheitliche Marke „T2med“ mit rotem Herz: Patient per FHIR aus T2med übergeben (in allen Modulen gleich, core.css .tag.t2med).
const t2medMarke = (titel) => { const m = document.createElement('span'); m.className = 'tag t2med'; m.title = titel || 'Patient aus T2med übergeben'; m.append(sym('herz-voll'), 'T2med'); return m; };
const ZAHL_SYMBOL = {card: 'karte', cash: 'bar', transfer: 'ueberweisung'};
const mitSymbol = (e, name) => { if (name) e.prepend(sym(name), ' '); return e; };
const PAYS = [['alle', 'Alle Zahlungen'], ['card', 'SumUp (Karte)'], ['cash', 'Bar'], ['transfer', 'Überweisung']];
const STATI = [['alle', 'Alle Status'], ['bezahlt', 'Bezahlt'], ['offen', 'Offen'], ['zurueck', 'Zurückgestellt'], ['post', 'Per Post'], ['storniert', 'Storniert']];
const ZAHLUNG = {card: 'Karte', cash: 'Bar', transfer: 'Überweisung'};
// Ansicht „Noch in T2med buchen“: alle Tage, nur bezahlte T2med-Rechnungen ohne Haken; ein Klick auf den Haken wirkt sofort.
const BUCHEN = document.querySelector('.vorgaenge').dataset.ansicht === 'buchen';
// Zeitraum in „Noch in T2med buchen“: ohne Neuladen, über den Tag der Zahlung
const TAGE = [['alle', 'Alle Tage'], ['0', 'Heute'], ['7', '7 Tage'], ['31', '31 Tage'], ['alt', 'Älter']]; let tage = 'alle';
const imZeitraum = r => { if (tage === 'alle' || !data.heute) return true; const n = Math.round((Date.parse(data.heute) - Date.parse(r.date)) / 86400000); return tage === 'alt' ? n > 31 : n <= Number(tage); };
let sortKey = 'date', sortDir = -1;
let art = 'tag', kind = 'alle', pay = 'alle', status = 'alle', data = {items: [], rights: {periods: false}}, auswahl = new Set();
const heute = () => { const d = new Date(), p = n => String(n).padStart(2, '0'); return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()); };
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

async function api(action, body = {}) {
  const r = await fetch(BASE + 'api.php', {method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': SUITE_CSRF}, body: JSON.stringify({action, ...body})});
  const j = await r.json().catch(() => null);
  if (!j) throw new Error('Nicht bestätigt. Vielleicht sind Sie nicht mehr angemeldet – bitte die Seite neu laden.');   // z. B. Anmeldeseite statt Antwort: nie als „Gesendet“ zählen
  if (!r.ok || j.error) throw new Error(j.error || 'Anfrage fehlgeschlagen.');
  return j;
}
const gruppeStatus = s => s === 'bezahlt' || s.startsWith('bezahlt laut T2med') ? 'bezahlt' : s === 'storniert' ? 'storniert' : ['offen', 'Überweisung offen', 'überwiesen (offen)'].includes(s) ? 'offen' : /Letterxpress|Postversand|^Brief /.test(s) ? 'post' : 'zurueck';
// Zeitraum (Tag | Woche | Monat | Jahr) als Umschalter der Basis (.zeitwahl), Filter als Blasen (.vg-chips).
function chips(box, list, current, set) {
  const zeitraum = box.classList.contains('zeitwahl');
  box.replaceChildren(...list.map(([id, text]) => {
    const b = mitSymbol(el('button', text, zeitraum ? '' : 'vg-chip' + (id === current ? ' on' : '')), ZAHL_SYMBOL[id]);
    b.type = 'button'; if (zeitraum) { if (id === current) b.setAttribute('aria-current', 'true'); } else b.setAttribute('aria-pressed', String(id === current)); b.onclick = () => set(id); return b;
  }));
}
const sortWert = (r, k) => k === 'date' ? r.date + ' ' + r.time : k === 'invoice_cents' ? r.invoice_cents : String(r[k] || '');
function sortieren(rows) {
  return rows.slice().sort((a, b) => {
    const x = sortWert(a, sortKey), y = sortWert(b, sortKey);
    const c = typeof x === 'number' ? x - y : String(x).localeCompare(String(y), 'de', {numeric: true, sensitivity: 'base'});
    return (c || (b.date + b.time).localeCompare(a.date + a.time)) * sortDir;
  });
}
function kopfZeile() {
  document.querySelectorAll('#vg-table th[aria-sort]').forEach(th => th.removeAttribute('aria-sort'));
  for (const th of document.querySelectorAll('#vg-table th [data-key]')) {
    th.dataset.label = th.dataset.label || th.textContent;
    const aktiv = th.dataset.key === sortKey;
    if (aktiv) th.closest('th').setAttribute('aria-sort', sortDir > 0 ? 'ascending' : 'descending');
    const b = el('button', th.dataset.label + (aktiv ? (sortDir > 0 ? ' ▲' : ' ▼') : ''), 'vg-sort'); b.type = 'button'; b.title = 'Nach „' + th.dataset.label + '“ sortieren';
    b.onclick = () => { if (sortKey === th.dataset.key) sortDir = -sortDir; else { sortKey = th.dataset.key; sortDir = th.dataset.key === 'date' || th.dataset.key === 'invoice_cents' ? -1 : 1; } zeigen(); };
    th.replaceChildren(b);
  }
  $('vg-th-buch').hidden = !data.buchhaltung;
}
async function stornieren(r, zeile) {
  const antwort = await window.ksStornoFrage(zeile, {nummer: r.number, patient: r.patient || '', betrag: euro(r.invoice_cents), art: r.method, offen: r.status === 'Überweisung offen', t2med: r.art === 'T2med'});
  if (!antwort) return;
  try { const j = await api('storno', {payment_id: r.id, note: antwort.grund, offen: r.status === 'Überweisung offen'}); for (const wen of ['z:' + r.id, r.number]) window.ksVersandOhne(wen, 'ist storniert'); meldung(j.message, !j.hinweis); } catch (e) { meldung(e.message); }
  await laden();   // auch nach einem Fehler: Vielleicht hat ein anderer PC sie schon storniert
}
/** Überweisung ist eingegangen, auch Tage später: bezahlt am gewählten Tag (die Rechnung steht danach unter diesem Tag). */
async function geldIstDa(r, zeile, knopf) {
  const datum = await window.ksGeldIstDa(zeile, {nummer: r.number, patient: r.patient || '', betrag: euro(r.invoice_cents), rechnungstag: r.date, heute: data.heute});
  if (!datum || knopf.disabled) return;
  knopf.disabled = true; knopf.setAttribute('aria-busy', 'true');
  try { const j = await api('geldeingang', {payment_id: r.id, datum}); meldung(j.message + (j.datum === r.date ? '' : ' Der Vorgang steht jetzt unter dem ' + j.datum.split('-').reverse().join('.') + '.'), !j.hinweis); } catch (e) { meldung(e.message); }
  await laden();   // auch nach einem Fehler: Vielleicht hat ein anderer PC sie schon bestätigt
}
async function perPost(r, knopf) {
  const antwort = await window.ksRueckfrage(knopf.closest('tr') || knopf, {titel: 'Rechnung ' + r.number + ' per Post verschicken?', ja: 'Ja, verschicken',
    zeilen: [['Patient', r.patient || ''], ['Betrag', euro(r.invoice_cents)], ['Folge', 'Die Rechnung geht über Letterxpress in die Post. Das geht nur einmal.']]});
  if (antwort) window.ksVerschicken({aktion: 'vorgaenge_post', daten: {invoice_id: r.id}, was: 'per Post', posten: [{id: r.id, nummer: r.number}], kopf: {'X-Praxisherz-Csrf': SUITE_CSRF}});
}
// Wartende Aufträge („Rückgängig“, rueckfrage.js): Die Zeile zeigt „wird gleich verschickt“; nach dem Ergebnis (steht unten) die Liste neu.
window.ksVersandHoeren(d => {
  const neu = () => { if (document.querySelector('.ks-frage')) setTimeout(neu, 500); else if (d.stand === 'ok' || d.stand === 'fehler') laden(true); else zeigen(); };   // nie eine offene Rückfrage wegzeichnen
  neu();
});
function sichtbar() {
  const q = $('vg-search').value.trim().toLowerCase().split(/\s+/).filter(Boolean);
  return sortieren(data.items).filter(r => (kind === 'alle' || (kind === 't2med') === (r.art === 'T2med')) && (pay === 'alle' || r.method === pay) && (BUCHEN ? imZeitraum(r) : status === 'alle' || gruppeStatus(r.status) === status)
    && q.every(t => (r.patient + ' ' + r.number).toLowerCase().includes(t)));
}
/** Stand der Buchhaltung je Zahlung: DATEV (in einer Datei) und Lexware Office (übertragen, wartet, Fehler). */
function buchung(r) {
  const td = el('td'), b = r.buchung, an = data.buchhaltung;
  if (!b) return td;
  if (an.datev) td.append(el('span', b.datev ? '✓ DATEV' : 'DATEV offen', b.datev ? 'tag ok' : 'muted small'), ' ');
  if (an.lexware && b.lexware) td.append(el('span', b.lexware === 'ok' ? '✓ Lexware' : b.lexware === 'fehler' ? '! Lexware' : b.lexware === 'pruefen' ? '? Lexware prüfen' : 'Lexware wartet', b.lexware === 'ok' ? 'tag ok' : b.lexware === 'fehler' || b.lexware === 'pruefen' ? 'tag err' : 'muted small'));
  return td;
}
/** Runde Knöpfe je Zeile: Rechnung drucken (T2med-Original nur, solange gespeichert) und Patientenakte in T2med öffnen. */
function knoepfe(r) {
  const td = el('td', '', 'vg-knoepfe');
  if (r.pdf) {
    const a = el('a', '', 'ib'); a.href = BASE + 'beleg.php?' + (r.source === 'inbox' ? 'e=' : 'r=') + encodeURIComponent(r.id);
    a.target = '_blank'; a.rel = 'noopener'; a.title = 'Rechnung ' + r.number + ' öffnen und drucken'; a.setAttribute('aria-label', a.title); a.append(sym('drucken')); td.append(a);
  }
  if (r.storno_id) {
    const a = el('a', '', 'ib'); a.href = BASE + 'beleg.php?s=' + encodeURIComponent(r.storno_id);
    a.target = '_blank'; a.rel = 'noopener'; a.title = 'Stornorechnung ' + r.storno + ' öffnen und drucken'; a.setAttribute('aria-label', a.title); a.append(sym('dokument')); td.append(a);
  }
  if (r.nummer) {
    const b = el('button', '', 'ib'); b.type = 'button'; b.title = 'Akte von ' + (r.patient || 'Patient') + ' in T2med öffnen'; b.setAttribute('aria-label', b.title); b.append(sym('herz-voll'));
    b.onclick = () => akteOeffnen(r.nummer, b); td.append(b);
  }
  return td;
}
async function akteOeffnen(nr, knopf) {
  knopf.disabled = true;
  try {
    const r = await fetch('/arbeitsplatz/akte', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json'},
      body: JSON.stringify({modul: 'kasse', csrf: SUITE_CSRF, patientennummer: nr})});
    const j = await r.json().catch(() => ({}));
    if (r.ok) meldung('Akte wird in T2med geöffnet (' + (j.platz || 'dieser PC') + ').', true); else window.Praxisherz.akteFehler(j, knopf, r.status);
  } catch { meldung('Keine Verbindung zum Server.'); } finally { knopf.disabled = false; }
}
/** Akteneintrag der Zahlung in T2med: geschrieben, von Hand, offen, ungeklärt oder Fehler. */
function akteMarke(td, r) {
  if (!r.akte || r.status === 'Überweisung offen' && r.akte === 'offen') return;
  const d = r.akte_date ? ' ' + r.akte_date.split('-').reverse().join('.') : '';
  const [text, klasse, titel] = {
    ok: ['✓ Akte' + d, 'tag ok', 'Zahlung in der T2med-Akte dokumentiert'],
    hand: ['Akte von Hand', 'tag', 'Ohne Akteneintrag abgeschlossen (z. B. freie Eingabe): bei Bedarf in T2med von Hand dokumentieren'],
    test: ['Akte (Test)', 'tag', 'Testmodus: nur nachgestellt, nichts in T2med geschrieben'],
    unklar: ['? Akte prüfen', 'tag warn', 'Schreibversuch ungeklärt: bitte in der T2med-Akte nachsehen'],
    fehler: ['! Akte fehlt', 'tag err', 'Akteneintrag fehlgeschlagen'],
    offen: ['Akte offen', 'muted small', 'Noch kein Akteneintrag'],
  }[r.status === 'storniert' && r.akte === 'offen' ? '' : r.akte] || [];   // storniert: kein Akteneintrag mehr nötig
  if (!text) return;
  const s = el('span', text, klasse); s.title = r.akte_text || titel; td.append(s, ' ');
}
/** Haken „in T2med gebucht“ sofort setzen, zurück über „Rückgängig“ (Meldung unten, Strg + Z). */
let buchtGerade = false, buchenRuhe = 0;
const abgehakt = l => l.length === 1 ? 'Rechnung ' + l[0].number + ' abgehakt.' : l.length + ' Rechnungen abgehakt.';
async function buchen(rechnungen, text, zeile = -1, done = true) {   // done: false entfernt den Haken
  // Nach dem Haken rückt die nächste Rechnung an dieselbe Stelle: Der zweite Klick eines Doppelklicks darf sie nicht mit abhaken.
  if (buchtGerade || performance.now() < buchenRuhe) return;
  buchtGerade = true;
  let ids;
  try { ids = (await api('vorgaenge_done', {ids: rechnungen.map(r => r.id), done})).ids; } catch (e) { meldung(e.message); return; } finally { await laden(); buchtGerade = false; buchenRuhe = performance.now() + 400; }
  // Mit der Tastatur weiter: Fokus auf den Haken, der jetzt an dieser Stelle steht.
  if (BUCHEN && zeile >= 0) { const reihen = $('vg-body').rows; reihen[Math.min(zeile, reihen.length - 1)]?.querySelector('.ib.haupt')?.focus({preventScroll: true}); }
  if (!ids.length && !done) { meldung('Nichts geändert: Die Haken sind schon entfernt (vermutlich an einem anderen PC).'); return; }
  if (!ids.length) { meldung('Nichts abgehakt: Das ist schon abgehakt oder storniert (vermutlich an einem anderen PC).'); return; }
  window.Praxisherz.rueckgaengig(typeof text === 'function' ? text(rechnungen.filter(r => ids.map(String).includes(String(r.id)))) : text, async () => { try { await api('vorgaenge_done', {ids, done: !done}); } catch (e) { meldung(e.message); } await laden(); });
}
/** In „Noch in T2med buchen“: die angehakten Zeilen; ohne Auswahl alle außer „Bitte prüfen“ (die kämen nach dem Abhaken nicht von selbst zurück). */
const gewaehlt = () => sichtbar().filter(r => auswahl.has(r.id));
const alleBuchbar = () => { const l = sichtbar().filter(r => r.can_done); return l.some(r => !pruefen(r)) ? l.filter(r => !pruefen(r)) : l; };
async function alleBuchen(knopf) {
  const wahl = gewaehlt();       // bewusst einzeln angehakt: ein Klick genügt, zurück geht es über „Rückgängig“
  if (wahl.length) return buchen(wahl, abgehakt(wahl));
  const rows = alleBuchbar(); if (!rows.length) return;
  const ja = await window.ksRueckfrage(knopf.parentElement, {titel: rows.length === 1 ? 'Diese Rechnung abhaken?' : 'Alle ' + rows.length + ' Rechnungen abhaken?', ja: 'Ja, abhaken',
    zeilen: [['Folge', 'Sie gelten als in T2med gebucht und stehen nicht mehr in dieser Liste. In T2med selbst ändert sich nichts.']]});
  if (ja) await buchen(rows, abgehakt(rows));
}
const pruefen = r => !!(r.laut_t2med && r.laut_t2med.pruefen);
/** Was die letzte Datensicherung zu dieser Rechnung sagt. */
function lautSicherung(td, r) {
  const l = r.laut_t2med; if (!l) return;
  const [text, klasse] = l.wieder ? ['laut T2med weiter offen' + (l.stand === 'teilweise' ? ', es fehlen ' + euro(l.rest) : ''), 'tag warn'] : l.neu ? ['seit der letzten Sicherung', 'muted small'] : {teilweise: ['in T2med fehlen noch ' + euro(l.rest), 'tag warn'], offen: ['in T2med offen', 'tag'],
    betrag: ['in T2med anderer Betrag', 'tag warn'], fehlt: ['in T2med nicht gefunden', 'tag warn'], unklar: ['in T2med nicht eindeutig', 'tag warn']}[l.stand] || [];
  if (!text) return;
  const s = el('span', text, klasse); if (l.wieder) s.title = 'Hier abgehakt am ' + r.done_date.split('-').reverse().join('.') + (r.done_von ? ' von ' + r.done_von : ''); td.append(' ', s);
}
// Gleicher Wortlaut wie im Modul Auswertung (Ansicht::HAFTUNG): Der Stand kommt aus der ausgelesenen Datensicherung.
const OHNE_GEWAEHR = 'Ohne Gewähr auf Richtigkeit und Aktualität. Keine Haftung für eventuelle Schäden.';
/** Zeilen und Leisten, die es in „Noch in T2med buchen“ nicht braucht (Kalender, Art, Export). */
function buchenAnsicht(rows) {
  document.querySelector('.ks-vg-bar').hidden = true;
  for (const id of ['vg-kind', 'vg-export', 'vg-done', 'vg-undone']) $(id).hidden = true;
  $('vg-all').hidden = rows.length < 2; $('vg-all').checked = rows.length > 1 && rows.every(r => auswahl.has(r.id));
  $('vg-label').textContent = 'Noch in T2med buchen';
  $('vg-sum').textContent = data.zahl === undefined ? '' : 'Bezahlte T2med-Rechnungen aus allen Tagen, zu denen der Haken fehlt. In T2med buchen, dann hier abhaken.'
    + (data.zahl > data.items.length ? ' Angezeigt werden die neuesten ' + data.items.length + ' von ' + data.zahl + '.' : '');
  if (data.zahl !== undefined) {
    const je = [['cash', 'bar'], ['card', 'Karte'], ['transfer', 'Überweisung']].map(([m, t]) => [t, rows.filter(r => r.method === m)]).filter(([, l]) => l.length).map(([t, l]) => t + ' ' + euro(l.reduce((n, r) => n + r.invoice_cents, 0)));
    const tag = rows.map(r => r.date).sort(), kurz = d => d.split('-').reverse().join('.');
    if (tag.length) $('vg-sum').textContent += ' Zahlungen vom ' + kurz(tag[0]) + (tag[0] === tag[tag.length - 1] ? '' : ' bis ' + kurz(tag[tag.length - 1])) + '.';
    $('vg-sum').textContent += ' Zusammen ' + euro(rows.reduce((n, r) => n + r.invoice_cents, 0)) + (je.length ? ' (' + je.join(', ') + ')' : '') + '. '
      + (data.sicherung ? 'Abgeglichen mit der Sicherung vom ' + new Date(data.sicherung * 1000).toLocaleString('de-DE', {day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit'}) + ' Uhr. ' + OHNE_GEWAEHR : 'Ohne Abgleich mit T2med.');
  }
  $('vg-druck').hidden = !rows.length;
  const alle = $('vg-alle'), sucht = $('vg-search').value.trim() !== '' || pay !== 'alle' || tage !== 'alle';
  const wahl = gewaehlt().length, n = alleBuchbar().length;
  alle.hidden = !wahl && rows.length < 2; alle.lastElementChild.textContent = (wahl ? 'Angehakte' : sucht ? 'Gefundene' : 'Alle') + ' abhaken (' + (wahl || n) + ')';
  $('vg-empty').textContent = sucht && data.items.length ? 'Keine passende Rechnung.' : 'Alles gebucht: Zu jeder bezahlten T2med-Rechnung ist der Haken gesetzt.';
}
/** Knöpfe zur Auswahl: nur, solange dafür passende Zeilen angehakt sind. Es zählt, was auch zu sehen ist. */
const gebucht = () => gewaehlt().filter(r => r.done_date), ungebucht = () => gewaehlt().filter(r => !r.done_date);
function auswahlKnoepfe() {
  for (const [id, text, n] of [['vg-done', 'Abhaken', ungebucht().length], ['vg-undone', 'Haken entfernen', gebucht().length]]) { $(id).hidden = !data.rights.paid || !n; $(id).textContent = text + ' (' + n + ')'; }
}
/** Leere Liste: Liegt es an Suche oder Filter, steht das da, mit einem Knopf für den größten erlaubten Zeitraum. */
function leerText(rows) {
  const sucht = $('vg-search').value.trim() !== '' || kind !== 'alle' || pay !== 'alle' || status !== 'alle';
  $('vg-empty').textContent = sucht && data.period ? 'Kein Vorgang passt zu Suche und Filtern (' + data.period.label + ').' : 'Keine Vorgänge in diesem Zeitraum.';
  const ziel = data.rights.periods ? 'jahr' : 'woche', kasten = $('vg-weiter');
  kasten.hidden = BUCHEN || !sucht || rows.length > 0 || !data.period || art === ziel;
  kasten.firstElementChild.textContent = ziel === 'jahr' ? 'Im ganzen Jahr suchen' : 'In der ganzen Woche suchen';
  kasten.firstElementChild.onclick = () => { art = ziel; laden(); };
}
function zeigen() {
  chips($('vg-art'), ARTEN.filter(([id]) => data.rights.periods || (id !== 'monat' && id !== 'jahr')), art, id => { art = id; laden(); });
  chips($('vg-pay'), PAYS, pay, id => { pay = id; zeigen(); });
  chips($('vg-kind'), KINDS, kind, id => { kind = id; zeigen(); });
  if (BUCHEN) chips($('vg-status'), TAGE, tage, id => { tage = id; zeigen(); }); else chips($('vg-status'), STATI, status, id => { status = id; zeigen(); });
  kopfZeile();
  const rows = sichtbar(), body = $('vg-body'); body.replaceChildren();
  let summe = 0, paid = 0;
  if (BUCHEN) rows.sort((a, b) => pruefen(a) - pruefen(b));      // „Bitte prüfen“ steht als eigener Abschnitt am Ende
  let abschnitt = false;
  for (const r of rows) {
    if (BUCHEN && pruefen(r) && !abschnitt) { abschnitt = true; const z = el('tr', '', 'vg-pruefen'), t = el('th', 'Bitte prüfen: In T2med mit anderem Betrag, nicht gefunden oder nicht eindeutig'); t.colSpan = data.buchhaltung ? 9 : 8; t.scope = 'colgroup'; z.append(t); body.append(z); }
    summe += r.invoice_cents; paid += r.paid_cents;
    const tr = el('tr', '', r.status === 'storniert' ? 'vg-storno' : '');
    const c0 = el('td'); if (r.can_done && data.rights.paid) { const cb = document.createElement('input'); cb.type = 'checkbox'; cb.checked = auswahl.has(r.id); cb.setAttribute('aria-label', 'Rechnung ' + r.number + ' auswählen'); cb.onchange = () => { cb.checked ? auswahl.add(r.id) : auswahl.delete(r.id); if (BUCHEN) buchenAnsicht(sichtbar()); else auswahlKnoepfe(); }; c0.append(cb); }
    const status_td = el('td'); if (r.method) status_td.append(mitSymbol(el('span', ZAHLUNG[r.method] || '', 'vg-zahlung'), ZAHL_SYMBOL[r.method]), ' '); status_td.append(el('span', r.status, 'tag ' + (r.status === 'bezahlt' || r.laut_t2med === true ? 'ok' : r.status === 'storniert' ? 'err' : r.post ? 'info' : 'warn')));
    if (r.t2med_hinweis) status_td.append(' ', el('span', r.t2med_hinweis, 'muted small'));
    if (r.storno) status_td.append(' ', el('span', r.storno, 'muted small'));
    if (r.storno_hand) { const h = el('span', 'Storno: Akte von Hand', 'tag warn'); h.title = 'Das Storno steht nicht von selbst in der T2med-Akte. Bitte dort von Hand eintragen.'; status_td.append(' ', h); }
    if (r.ohne_unterschrift) { const o = el('span', 'ohne Unterschrift', 'tag warn'); o.title = 'Ohne Unterschrift kassiert, bestätigt von ' + r.ohne_unterschrift.von + ' um ' + r.ohne_unterschrift.zeit + ' Uhr'; status_td.append(' ', o, ' ', el('span', r.ohne_unterschrift.von, 'muted small')); }
    const nummer = el('td', r.number, 'vg-nummer'); nummer.append(' ', el('small', r.art));
    if (r.rechnung_am && r.rechnung_am !== r.date) nummer.append(' ', el('small', 'vom ' + r.rechnung_am.split('-').reverse().join('.')));   // bezahlt an einem anderen Tag als ausgestellt
    const betrag = el('td', euro(r.invoice_cents), 'num');
    const ist = el('td', '', 'vg-t2med'); akteMarke(ist, r);
    if (r.art === 'T2med' && r.can_done && !BUCHEN) { const h = el('span', r.done_date ? '✓ gebucht ' + r.done_date.split('-').reverse().join('.') : 'nicht abgehakt', r.done_date ? 'tag ok' : 'muted small'); h.title = r.done_date ? 'Als in T2med gebucht abgehakt' + (r.done_von ? ' von ' + r.done_von : '') : 'Noch nicht als in T2med gebucht abgehakt (Haken rechts in der Zeile)'; ist.append(h); }
    tr.append(c0, el('td', r.date.split('-').reverse().join('.') + ' ' + r.time), nummer, el('td', r.patient || '–'), status_td, betrag, ist);
    if (BUCHEN) lautSicherung(ist, r);
    if (data.buchhaltung) tr.append(buchung(r));
    const tun = knoepfe(r), rund = (zeichen, titel, klasse, fn) => { const k = el('button', '', 'ib' + klasse); k.type = 'button'; k.title = titel; k.setAttribute('aria-label', titel); k.append(sym(zeichen)); k.onclick = () => fn(k); tun.append(k); };
    if (data.rights.paid && r.can_done && (BUCHEN || !r.done_date)) rund('haken', 'Rechnung ' + r.number + ' ist in T2med gebucht: abhaken', BUCHEN ? ' haupt' : '', () => buchen([r], 'Rechnung ' + r.number + ' abgehakt.', tr.sectionRowIndex));
    if (data.rights.kassieren && r.can_geld) rund('euro', 'Geld ist da: Überweisung zu Rechnung ' + r.number + ' ist eingegangen', ' haupt', k => geldIstDa(r, tr, k));
    const wartet = window.ksVersandStand(r.id) !== '';
    if (wartet) status_td.append(' ', el('span', 'wird gleich verschickt', 'tag warn'));
    if (data.rights.letter && r.can_post && !wartet) rund('brief', 'Rechnung ' + r.number + ' per Post senden', '', k => perPost(r, k));
    // Bezahlte Rechnungen nur mit dem Recht dazu; eine noch offene Überweisung storniert auch, wer kassieren darf (der Server prüft den Stand).
    if (!BUCHEN && r.can_storno && (data.rights.storno || (data.rights.kassieren && r.can_geld))) rund('storno', 'Rechnung ' + r.number + ' stornieren', ' rot', () => stornieren(r, tr));
    tr.append(tun);
    body.append(tr);
  }
  $('vg-empty').hidden = rows.length > 0;
  leerText(rows);
  $('vg-label').textContent = data.period ? data.period.label : '';
  $('vg-sum').textContent = rows.length + ' Vorgänge · Rechnungsbetrag ' + euro(summe) + ' · davon bezahlt (ohne Storno) ' + euro(paid);
  const q = new URLSearchParams({art, date: $('vg-date').value, kind, pay}); $('vg-export').href = BASE + 'vorgaenge-export.php?' + q;
  $('vg-export').hidden = !data.rights.export; auswahlKnoepfe();
  $('vg-all').hidden = !data.rights.paid;
  if (BUCHEN) buchenAnsicht(rows);
}
let geladen = 0;
async function laden(weiter = false) {   // weiter: nebenbei neu geladen, die Auswahl bleibt
  try {
    const nr = ++geladen, d = BUCHEN ? await api('vorgaenge_buchen') : await api('vorgaenge', {art, date: $('vg-date').value || heute()});
    // Während des Ladens eine Rückfrage geöffnet: nicht wegzeichnen, danach frisch laden. Inzwischen anders geladen: Das hier ist überholt.
    while (weiter && nr === geladen && document.querySelector('.ks-frage')) { await new Promise(r => setTimeout(r, 500)); if (nr === geladen && !document.querySelector('.ks-frage')) return laden(true); }
    if (nr !== geladen) return;
    data = d;
    auswahl = new Set(weiter ? data.items.filter(r => r.can_done && auswahl.has(r.id)).map(r => r.id) : []); zeigen();
    if ($('vg-buchen-zahl') && data.zahl !== undefined) $('vg-buchen-zahl').textContent = data.zahl;
  }
  catch (e) { $('vg-sum').textContent = e.message; }
}
function schieben(n) {
  const d = new Date($('vg-date').value + 'T12:00:00');
  if (art === 'tag') d.setDate(d.getDate() + n); else if (art === 'woche') d.setDate(d.getDate() + 7 * n); else if (art === 'monat') d.setMonth(d.getMonth() + n); else d.setFullYear(d.getFullYear() + n);
  const p = x => String(x).padStart(2, '0'); $('vg-date').value = d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()); laden();
}
$('vg-prev').onclick = () => schieben(-1); $('vg-next').onclick = () => schieben(1);
$('vg-today').onclick = () => { $('vg-date').value = heute(); laden(); };
$('vg-date').onchange = () => laden(); $('vg-search').addEventListener('input', zeigen);
$('vg-all').onchange = () => { auswahl = new Set(); if ($('vg-all').checked) for (const r of sichtbar()) if (r.can_done) auswahl.add(r.id); zeigen(); };
window.ksRueckPruefen(text => meldung(text));   // Versand, dessen Ergebnis vor dem Seitenwechsel niemand mehr sah
$('vg-druck').onclick = () => window.print();
$('vg-alle').onclick = () => alleBuchen($('vg-alle'));
$('vg-done').onclick = () => { const wahl = ungebucht(); if (wahl.length) buchen(wahl, abgehakt); };
$('vg-undone').onclick = () => { const wahl = gebucht(); if (wahl.length) buchen(wahl, l => l.length === 1 ? 'Haken bei Rechnung ' + l[0].number + ' entfernt.' : l.length + ' Haken entfernt.', -1, false); };
// ?tag=JJJJ-MM-TT: aus der Übersicht des Patienten an den Tag der Rechnung
{ const tag = new URLSearchParams(location.search).get('tag') || ''; $('vg-date').value = /^\d{4}-\d{2}-\d{2}$/.test(tag) ? tag : ''; if (!$('vg-date').value) $('vg-date').value = heute(); laden(); }
