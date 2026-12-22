'use strict';
// Gemeinsame Symbole der Basis (gleiche Zeichnungen wie core/php/Symbole.php, aus /assets/symbole.svg).
const sym = (name, klasse = 'ico') => { const NS = 'http://www.w3.org/2000/svg', g = document.createElementNS(NS, 'svg'), u = document.createElementNS(NS, 'use'); g.setAttribute('class', klasse); g.setAttribute('viewBox', '0 0 24 24'); g.setAttribute('aria-hidden', 'true'); u.setAttribute('href', '/assets/symbole.svg#' + name); g.append(u); return g; };
const $ = id => document.getElementById(id);
// Webpfad des Moduls in Praxisherz (z. B. /kasse/). Anmeldung und Rechte kommen von Praxisherz.
const BASE = document.body.dataset.base || '/';
let csrf = '';
const TESTS = {sumup: ['sumup', 'Verbindung zu SumUp prüfen'], printing: ['receipt_printer', 'Testbon drucken'],
  office_printing: ['office_printer', 'Testseite drucken'], invoice_export: ['export', 'Testdatei ablegen'], letterxpress: ['letterxpress', 'Verbindung und Guthaben prüfen']};
// Felder, die nur bei bestimmten Werten sichtbar sind.
const SHOW = {
  'sumup.api_key': v => v.mode === 'live', 'sumup.affiliate_key': v => v.mode === 'live', 'sumup.app_id': v => v.mode === 'live',
  'sumup.merchant_code': v => v.mode === 'live', 'sumup.reader_id': v => v.mode === 'live',
  'fhir.entry_code': v => v.mode === 'live', 'mail.from_name': v => v.enabled,
  'versand.passwort': v => v.email, 'versand.form': v => v.email,
  'letterxpress.color': v => v.enabled,
  'letterxpress.duplex': v => v.enabled, 'letterxpress.shipping': v => v.enabled, 'letterxpress.registered': v => v.enabled,
  'tax.rate': v => !v.small_business, 'tax.manual_vat': v => !v.small_business, 'tax.exempt_note': v => !v.small_business, 'tax.small_business_note': v => v.small_business,
};

/** Zeitstempel (Sekunden) als „TT.MM.JJ, HH:MM“. */
function when(seconds) {
  return seconds ? new Date(seconds * 1000).toLocaleString('de-DE', {day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit'}) : '';
}

function el(tag, text, cls, attrs) {
  const node = document.createElement(tag);
  if (text != null) node.textContent = text;
  if (cls) node.className = cls;
  for (const [k, v] of Object.entries(attrs || {})) node.setAttribute(k, v);
  return node;
}
// Rundes „?“ der Basis (core.js zeigt den Text): Erklärung, Bedeutung der Auswahlmöglichkeiten, Beispiel.
function tip(field) {
  const teile = [];
  if (field.tip) teile.push(field.tip);
  if (field.options && field.choices) for (const [value, text] of Object.entries(field.options)) teile.push((field.choices[value] || value) + ': ' + text);
  if (field.example) teile.push('Beispiel: ' + field.example);
  if (!teile.length) return null;
  const knopf = el('button', null, 'hilfe-knopf', {type: 'button', 'aria-expanded': 'false', title: 'Erklärung zeigen', 'aria-label': 'Hilfe zu ' + field.label, 'data-hilfe': teile.join('\n\n')});
  knopf.append(sym('hilfe'));
  return knopf;
}

async function api(action, data = {}) { return rawApi(action, data); }
// Verlangt das Speichern erst Passwort und Code, bleiben die Eingaben im Tab liegen und stehen nach der Rückkehr wieder im Formular
// (Wunsch des Nutzers 21.12.2026). Passwörter, Schlüssel und Zertifikate nie – die sind danach neu einzutragen.
const EINGABEN = 'ks-einstellungen-eingaben';
const eingabeFeld = (bereich, name) => document.querySelector('#s-' + CSS.escape(bereich) + ' [name="' + CSS.escape(name) + '"]');
function eingabenMerken(action, data) {
  if (action !== 'save' || !data.section || !data.values) return;
  const werte = {}; let geheim = false;
  for (const [k, w] of Object.entries(data.values)) {
    const feld = eingabeFeld(data.section, k);
    if (!feld || feld.type === 'password' || feld.placeholder && /CERTIFICATE|Zertifikat/.test(feld.placeholder)) { if (w) geheim = true; continue; }
    werte[k] = w;
  }
  try { sessionStorage.setItem(EINGABEN, JSON.stringify({zeit: Date.now(), bereich: data.section, werte, geheim})); } catch (_) { /* ohne sessionStorage neu eintippen */ }
}
function eingabenZurueck() {
  let m = null;
  try { m = JSON.parse(sessionStorage.getItem(EINGABEN) || 'null'); sessionStorage.removeItem(EINGABEN); } catch (_) { return; }
  if (!m || Date.now() - m.zeit > 600000) return;
  let form = null;
  for (const [k, w] of Object.entries(m.werte)) {
    const feld = eingabeFeld(m.bereich, k); if (!feld) continue;
    form = feld.form;
    if (feld.type === 'checkbox') feld.checked = !!w; else feld.value = w;
  }
  if (!form) return;
  form.dispatchEvent(new Event('change', {bubbles: true}));
  location.hash = 's-' + m.bereich;
  gespeichert(m.bereich, 'Bestätigt. Ihre Eingaben sind noch da – bitte noch einmal auf „Speichern“ klicken.' + (m.geheim ? ' Passwörter und Schlüssel bitte neu eintragen.' : ''));
}
async function rawApi(action, data = {}) {
  const response = await fetch(BASE + 'settings-api.php', {method: 'POST', credentials: 'same-origin',
    headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf}, body: JSON.stringify({action, ...data})});
  const result = await response.json().catch(() => ({}));
  // Heikle Änderung: erst mit Passwort und Code bei Praxisherz bestätigen, danach kommt der Browser hierher zurück.
  if (response.status === 403 && result.bestaetigen) { eingabenMerken(action, data); if (window.Praxisherz && Praxisherz.stelleMerken) Praxisherz.stelleMerken(); location.href = result.bestaetigen; throw new Error(result.error); }
  if (response.status === 401) { location.href = '/anmelden?weiter=' + encodeURIComponent(location.pathname); throw new Error(result.error || 'Bitte anmelden.'); }
  if (!response.ok) throw new Error(result.error || 'Fehler ' + response.status);
  return result;
}
let meldungAnker = null;   // zuletzt gedrückter Knopf: Die Meldung erscheint in dessen Karte (wie in den anderen Modulen), sonst oben
function message(text, error) {
  if (text && $('lade')) $('lade').hidden = true;
  const m = $('message'), reihe = meldungAnker && meldungAnker.isConnected ? meldungAnker.closest('.row-buttons') || meldungAnker : null;
  if (reihe && text) reihe.insertAdjacentElement('afterend', m);
  m.hidden = !text; m.textContent = text || ''; m.classList.toggle('error', !!error); m.classList.toggle('notice', !error); m.setAttribute('role', error ? 'alert' : 'status');
  if (reihe && text) m.scrollIntoView({block: 'nearest'});
  // Seite bleibt stehen: Ist die Meldung nicht im Bild, schwebt sie kurz unten (Stil .schwebt aus core.css)
  clearTimeout(message.uhr); m.classList.remove('schwebt');
  if (text && m.getBoundingClientRect().bottom < 0) { m.classList.add('schwebt'); message.uhr = setTimeout(() => m.classList.remove('schwebt'), error ? 20000 : 8000); }
}
/** Nach dem Speichern sind die Karten neu gezeichnet: Meldung an den neuen Knopf dieses Abschnitts. */
function gespeichert(bereich, text) { meldungAnker = document.querySelector('#s-' + CSS.escape(bereich) + ' form button[type=submit]'); message(text); }
function show(view) { if ($('lade')) $('lade').hidden = true; for (const id of ['settings']) if ($(id)) $(id).hidden = id !== view; }

function values(form, section) {
  const out = {};
  for (const field of section.fields) {
    const input = form.elements[field.key]; if (!input) continue;
    out[field.key] = field.type === 'bool' ? input.checked : input.value;
  }
  return out;
}
function applyVisibility(form, section) {
  const current = values(form, section);
  const enabled = section.fields.some(f => f.key === 'enabled') ? current.enabled : true;
  for (const field of section.fields) {
    const row = form.querySelector('[data-field="' + field.key + '"]');
    const rule = SHOW[section.id + '.' + field.key];
    row.hidden = (field.key !== 'enabled' && !enabled) || (rule ? !rule(current) : false);
  }
}
function render(data) {
  csrf = data.csrf || csrf;
  $('settings').before($('message'));   // Karten werden neu gezeichnet: die Meldung vorher herausnehmen
  $('mode').hidden = false;
  $('mode').textContent = data.mode === 'live' ? (data.fhir_mode === 'live' ? 'LIVE' : 'LIVE · T2MED TESTMODUS') : 'TESTMODUS'; $('mode').classList.toggle('test', /TESTMODUS/.test($('mode').textContent));
  $('mode').classList.toggle('live', data.mode === 'live');
  $('warning').hidden = !data.warning; $('warning').textContent = data.warning || '';
  renderInvoicePrinter(data.invoice_printer || {});
  renderLetterPrinter(data.letter_printer || {});
  const root = $('sections');
  document.querySelectorAll('[data-generated]').forEach(node => node.remove());
  for (const section of data.sections) {
    if (section.id === 'buchhaltung') { root.append(renderBuchhaltung(section)); continue; }
    const card = el('section', null, 'card settings-card', {id: 's-' + section.id, 'data-generated': '1'});
    card.append(el('h2', section.label));
    const form = el('form', null, 'settings-form form-zwei');
    for (const field of section.fields) {
      const row = el('div', null, 'field' + (field.type === 'bool' || field.type === 'pem' ? ' breit' : ''), {'data-field': field.key});
      const id = 'f-' + section.id + '-' + field.key;
      let input;
      if (field.type === 'bool') {
        const label = el('label', null, 'check'); input = el('input', null, null, {type: 'checkbox', id, name: field.key});
        input.checked = !!field.value; label.append(input, document.createTextNode(' ' + field.label));
        const line = el('div', null, 'label-row'); line.append(label); const t = tip(field); if (t) line.append(t); row.append(line);
      } else {
        const line = el('div', null, 'label-row'); line.append(el('label', field.label, null, {for: id}));
        const t = tip(field); if (t) line.append(t); row.append(line);
        if (field.type === 'choice') {
          input = el('select', null, null, {id, name: field.key});
          for (const [value, label] of Object.entries(field.choices)) { const o = el('option', label, null, {value}); if (value === field.value) o.selected = true; input.append(o); }
        } else if (field.type === 'list' || field.type === 'pem' || field.type === 'text') {
          input = el('textarea', null, field.type === 'text' ? 'plain' : null, {id, name: field.key, rows: field.type === 'pem' ? '6' : '3', spellcheck: field.type === 'text' ? 'true' : 'false'});
          if (field.type !== 'pem') input.value = field.value || '';
          else input.placeholder = field.value.set ? 'Zertifikat gespeichert – leer lassen zum Behalten, „-“ zum Entfernen' : '-----BEGIN CERTIFICATE----- …';
        } else {
          input = el('input', null, null, {id, name: field.key, type: field.type === 'secret' ? 'password' : (field.type === 'int' || field.type === 'money' ? 'number' : 'text'), autocomplete: 'off', spellcheck: 'false'});
          if (field.type === 'secret') input.placeholder = field.value.set ? 'gespeichert – leer lassen zum Behalten' : 'noch nicht gesetzt';
          else input.value = field.value ?? '';
          if (field.type === 'money') { input.min = '1'; input.step = '1'; }
        }
        if (field.example && field.type !== 'secret' && field.type !== 'pem' && field.type !== 'choice') input.placeholder = 'z. B. ' + field.example.replace(/\n/g, ' · ');
        row.append(input);
        if (field.type === 'choice' && field.options) {
          // Erklärung der gerade gewählten Möglichkeit direkt unter der Auswahl.
          const explain = el('p', null, 'muted small option-help');
          const update = () => { explain.textContent = field.options[input.value] || ''; };
          input.addEventListener('change', update); update(); row.append(explain);
        }
      }
      if (field.help) row.append(el('p', field.help, 'muted small'));
      form.append(row);
    }
    const buttons = el('div', null, 'row-buttons');
    const save = el('button', 'Speichern', 'primary', {type: 'submit'}); buttons.append(save);
    if (TESTS[section.id]) {
      const [kind, label] = TESTS[section.id]; const test = el('button', label, 'secondary', {type: 'button'});
      test.onclick = () => busy(test, async () => { message((await api('test', {kind})).message); });
      buttons.append(test);
    }
    form.append(buttons);
    if (section.id === 'fhir') {
      // Die T2med-Verbindung gehört von Praxisherz: Stand zeigen und direkt zur Einrichtung verlinken.
      const gdt = !!(data.connections && data.connections.gdt);
      const ok = gdt || !!(data.connections && data.connections.t2med);
      const note = el('p', gdt && data.connections.t2med ? 'Die Kasse ist über FHIR und GDT an T2med angebunden; geht FHIR nicht mehr (nach 4 Stunden), übernimmt GDT. '
        : gdt ? 'Die Kasse ist über GDT an T2med angebunden (Dateien über den Praxisherz-Agent). '
        : ok ? 'Die T2med-Verbindung von Praxisherz ist eingerichtet. ' : 'Die T2med-Verbindung von Praxisherz ist noch nicht eingerichtet. ', ok ? 'notice' : 'inline-error');
      note.append(el('a', gdt ? 'Zugang ansehen (Einrichtung → T2med → Zugang je Modul)' : ok ? 'Verbindung prüfen (Einrichtung → T2med)' : 'Jetzt in Praxisherz einrichten (Einrichtung → T2med)', null, {href: gdt ? ZUGANG : '/verwaltung/t2med'}));
      form.prepend(note);
      form.append(t2medSetupHelp());
      if (data.aufrufzeiten && data.aufrufzeiten.eintraege.length) form.append(aufrufzeitenBox(data.aufrufzeiten));
    }
    if (section.id === 'versand' && (data.connections || {}).texte) {
      const zeile = el('p', 'Text der E-Mail und Signatur stehen unter Praxis → Texte und Signatur: ', 'muted small');
      zeile.append(el('a', 'Text ändern', null, {href: '/verwaltung/texte?id=rechnung_mail'}));
      form.insertBefore(zeile, buttons);
    }
    if (section.id === 'invoice_inbox') form.insertBefore(ohneAufruf((data.connections || {}).ohne_aufruf), buttons);
    form.oninput = form.onchange = event => {
      // Anderes Druckermodell: Breite leeren, der Server setzt die passende Breite.
      if (section.id === 'printing' && event.target.name === 'model' && form.elements.width_dots) form.elements.width_dots.value = '';
      applyVisibility(form, section);
    };
    form.onsubmit = event => { event.preventDefault(); busy(save, async () => {
      const result = await api('save', {section: section.id, values: values(form, section)});
      render(result); location.hash = 's-' + section.id; gespeichert(section.id, result.message);
    }); };
    card.append(form); root.append(card);
    applyVisibility(form, section);
  }
  layoutTabs(data);
}

// Eintrag in die Akte ohne Aufruf aus T2med: Geschaltet wird das nur in der Basis; hier Stand und direkter Weg dorthin.
const ZUGANG = '/verwaltung/t2med?reiter=zugang#zugang-kasse';
function ohneAufruf(stand) {
  const p = el('p', null, 'hilfe-zeile', {id: 'ohne-aufruf'}), s = el('span', 'Zahlungen zu gedruckten Rechnungen und zu Patienten aus dem Verzeichnis ohne Aufruf aus der Akte in T2med eintragen: ');
  s.append(el('span', stand === 'an' ? 'an' : stand === 'anmeldung' ? 'an, Anmeldung bei T2med fehlt' : 'aus', 'tag' + (stand === 'an' ? ' ok' : stand === 'anmeldung' ? ' warn' : '')), ' ');
  if (stand === 'anmeldung') s.append(el('a', 'Jetzt anmelden', 'ziel', {href: '/verwaltung/t2med#t2med-geraet'}), ' · ');
  s.append(el('a', 'Zugang je Modul öffnen', 'ziel', {href: ZUGANG}));
  p.append(s, tip({tip: 'Geschaltet wird das für alle Module an einer Stelle der Basis, nur mit dem Datum der Freigabe durch T2med. Der Patient muss in T2med mit Name und Geburtsdatum genau einmal vorkommen, bei Patienten aus dem Verzeichnis muss auch die Patientennummer passen. Sonst bleibt es beim Hinweis, die Zahlung von Hand zu dokumentieren.', label: 'Ohne Aufruf aus der Akte'}));
  return p;
}

// ---- Virtuelle Drucker „vKasse“ und „vBriefversand“ (legt Praxisherz aus module.toml an) ---------------
const PRINTERS = {
  invoice: {box: 'invoice-printer', queue: 'vKasse', ppd: 'vKasse-PDF.ppd', use: 'In T2med die Rechnung auf diesen Drucker drucken – sie erscheint dann beim Patienten zum Kassieren.'},
  letter: {box: 'letter-printer', queue: 'vBriefversand', ppd: 'vBriefversand-PDF.ppd', use: 'Für den Sammelversand in T2med vorübergehend den Rechnungsdrucker auf diesen Drucker umstellen: jede gedruckte Rechnung geht sofort per Post an Letterxpress (und erscheint unter Vorgänge). Danach wieder zurückstellen.'},
};
function renderInvoicePrinter(info) { renderPrinterHelp(PRINTERS.invoice, info); }
function renderLetterPrinter(info) { renderPrinterHelp(PRINTERS.letter, info); }
function renderPrinterHelp(cfg, info) {
  $(cfg.box + '-help').hidden = !info.enabled;
  const box = $(cfg.box + '-status'); box.replaceChildren();
  if (!info.enabled) return;
  printerFold(cfg.box, !!(info.queue && info.queue.ours));
  if (!info.queue) {
    box.append(el('p', 'Der Drucker „' + cfg.queue + '“ fehlt in Praxisherz. Unter Praxis → Drucker „Virtuelle Drucker abgleichen“ wählen; legt Praxisherz ihn dann nicht an, das Modul unter Einrichtung → Module neu installieren.', 'inline-error'));
    return;
  }
  if (!info.queue.ours) { box.append(el('p', 'Ein anderer Drucker heißt bereits „' + cfg.queue + '“. Bitte diesen umbenennen oder entfernen.', 'inline-error')); return; }
  box.append(el('p', 'Eingerichtet (' + info.queue.state + '), per IPP freigegeben. ' + cfg.use, 'notice'));
  box.append(agentNote('Diesen Drucker richtet der Praxisherz-Agent auf jedem Windows-PC selbst ein'));
  const how = handweg();
  const ol = el('ol', null, 'steps');
  ol.append(el('li', 'Windows: Drucker hinzufügen → „Freigegebenen Drucker über den Namen auswählen“: ' + info.url + ' – Treiber „Microsoft IPP Class Driver“, Papier A4. ' + ippIpNote(info.url, info.ips)));
  const driver = el('li', 'Windows 11: Fehlt der Treiber „Microsoft IPP Class Driver“ oder akzeptiert Windows die Adresse nicht, PowerShell als Administrator öffnen und ausführen:');
  driver.append(el('pre', ippPowerShell(cfg.queue, info.url, info.ips, 'A4'), 'audit-list'));
  ol.append(driver);
  ol.append(el('li', 'Druckereigenschaften lassen sich nicht öffnen („Das Handle ist ungültig“) oder der Druck bleibt aus: Die Windows-Einrichtung ist veraltet, z. B. nach Neueinrichtung des Servers. Drucker entfernen und mit dem PowerShell-Skript oben neu einrichten (es startet den Druckspooler neu und entfernt den alten Drucker). Eine Meldung beim Löschen alter Anschlüsse („Anschluss unbekannt“) ist harmlos. Möglichst die IP-Adresse statt des Namens verwenden.'));
  const mac = el('li'); mac.append(document.createTextNode('Mac: „' + cfg.queue + '“ hinzufügen, als Treiber die Datei '), el('a', cfg.ppd, null, {href: BASE + 'assets/' + cfg.ppd, download: cfg.ppd}), document.createTextNode(' wählen.'));
  ol.append(mac); how.append(ol); box.append(how);
}

// Ein Satz zum Praxisherz-Agent mit Verweis auf Einrichtung → Arbeitsplätze von Praxisherz.
function agentNote(text) {
  const p = el('p', text + ' (');
  p.append(el('a', 'Einrichtung → Arbeitsplätze', null, {href: '/hilfe/arbeitsplatz', target: '_top'}), ').');
  return p;
}
// Notweg ohne Agent: dezent eingeklappt (details.how aus dem Stil von Praxisherz).
function handweg() {
  const d = el('details', null, 'how');
  d.append(el('summary', 'Von Hand einrichten (ohne Agent, Mac/Linux oder wenn etwas schiefgeht)'));
  return d;
}

// Karte als Ausklappzeile (nur wo das HTML sie so anlegt, z. B. „vBriefversand“): fertig = zugeklappt mit „erledigt“, sonst offen mit „fehlt“.
function printerFold(id, done) {
  const fold = $(id + '-fold'); if (!fold) return;
  const mark = $(id + '-mark'), tag = $(id + '-tag');
  mark.textContent = done ? '✓' : '!'; mark.className = 'mark-icon ' + (done ? 'done' : 'error');
  tag.textContent = done ? 'erledigt' : 'fehlt'; tag.className = 'tag ' + (done ? 'ok' : 'err');
  // Von Hand auf- oder zugeklappt bleibt so; das toggle-Ereignis kommt auch nach dem Setzen hier, daher mit dem gesetzten Wert vergleichen.
  if (!fold.dataset.touched) { fold.open = !done; fold.dataset.auto = String(!done); }
  fold.ontoggle = () => { if (String(fold.open) !== fold.dataset.auto) fold.dataset.touched = '1'; };
}

// ---- Bereiche der Einstellungen (links wie in allen Modulen, Praxisherz.einst) ---------------
// symbol = data-symbol (Tabelle in docs/MODUL-GESTALTUNG.md); satz = ein grauer Satz unter der Überschrift.
const GROUPS = [
  {id: 'zahlung', label: 'Zahlung und Druck', symbol: 'karte', satz: 'Was an der Kasse vorgewählt ist und was von selbst gedruckt wird.', cards: ['s-ablauf']},
  {id: 'sumup', label: 'SumUp', symbol: 'euro', satz: 'Kartenzahlung am SumUp Solo; im Testmodus wird nichts abgebucht.', cards: ['s-sumup', 's-app']},
  {id: 't2med', label: 'T2med', symbol: 'herz', satz: 'Aufruf aus der Patientenakte und Eintrag der Zahlung.', cards: ['s-fhir']},
  {id: 'uebernahme', label: 'Rechnungen aus T2med', symbol: 'rechnung', satz: 'Welche gedruckten Rechnungen die Kasse annimmt und woran sie die Angaben erkennt.', cards: ['s-invoice_inbox', 'invoice-printer-help']},
  {id: 'eingang', label: 'Rechnungseingang', symbol: 'eingang', satz: 'Nur Rechnungen, die „vKasse“ angenommen, aber nicht übernommen hat; alle anderen stehen auf der Startseite.', cards: ['s-inbox-list']},
  {id: 'praxis', label: 'Praxis und Rechnungen', symbol: 'arztpraxis', satz: 'Angaben auf Belegen und eigenen Rechnungen.', cards: ['s-practice', 's-tax', 's-numbers', 's-bank', 's-invoice_export']},
  {id: 'versand', label: 'Versand', symbol: 'senden', satz: 'Rechnungen und Belege per Post oder E-Mail.', cards: ['s-versand', 's-letterxpress', 'letter-printer-help', 's-mail']},
  {id: 'drucker', label: 'Drucker', symbol: 'drucken', satz: 'Welcher Drucker welche Aufgabe hat, steht unter Praxis → Drucker.', cards: ['s-printing', 's-office_printing']},
  {id: 'buchhaltung', label: 'Buchhaltung', symbol: 'tabelle', satz: '', cards: ['s-buchhaltung']},
  {id: 'netz', label: 'Arbeitsplätze', symbol: 'bildschirm', satz: '', cards: ['s-clients']},
  {id: 'sicherheit', label: 'Protokoll', symbol: 'verlauf', satz: 'Änderungen an dieser Seite mit Zeit, Gerät und Benutzer.', cards: ['s-audit']},
];
// Die Einstellungsseite hat nur noch einen Bereich (keine Reiter mehr); die Leistungsliste liegt auf der eigenen Seite „IGeL“.
const TABS = [
  {id: 'einrichtung', label: 'Einrichtung', hint: 'einmalig', cards: ['s-checklist', ...GROUPS.flatMap(g => g.cards)], groups: GROUPS},
];
let lastOpenCards = [];
function openGroupOf(cardId) { const card = $(cardId); card?.closest('details.setup-group')?.setAttribute('open', ''); card?.querySelector(':scope > details.fold')?.setAttribute('open', ''); }
let activeTab = null;
function tabOf(cardId) { return (TABS.find(t => t.cards.includes(cardId)) || {}).id; }
function layoutTabs(data) {
  const panels = $('tab-panels'), bar = $('tabs');
  if (!bar.querySelector('.tab')) {
    for (const tab of TABS) {
      const button = el('button', null, 'tab', {type: 'button', role: 'tab', id: 'tab-' + tab.id, 'aria-controls': 'panel-' + tab.id});
      button.append(el('span', tab.label));
      if (tab.hint) button.append(el('small', tab.hint));
      button.append(el('span', null, 'tab-badge', {id: 'badge-' + tab.id, hidden: ''}));
      button.onclick = () => { activate(tab.id); history.replaceState(null, '', '#' + tab.id); };
      bar.append(button);
      panels.append(el('div', null, 'tab-panel', {id: 'panel-' + tab.id, role: 'tabpanel', 'aria-labelledby': 'tab-' + tab.id}));
    }
  }
  for (const tab of TABS) {
    if (!tab.groups) { for (const id of tab.cards) { const card = $(id); if (card) $('panel-' + tab.id).append(card); } continue; }
    const feld = $('panel-' + tab.id); const panel = feld.querySelector(':scope > .einst-inhalt') || feld; const lead = $('s-checklist'); if (lead) panel.append(lead);
    for (const group of tab.groups) {
      let box = $('group-' + group.id);
      if (!box) { box = el('details', null, 'setup-group fold' + (group.cards.length === 1 ? ' einzeln' : ''), {id: 'group-' + group.id, 'data-symbol': group.symbol}); const sum = el('summary'); sum.append(el('strong', group.label), el('span', '', 'tag', {id: 'tag-' + group.id})); box.append(sum); if (group.satz) box.append(el('p', group.satz, 'muted small bereich-satz')); }
      panel.append(box);
      for (const id of group.cards) { const card = $(id); if (card) box.append(card); }
    }
  }
  const open = renderChecklist(data);
  rankGroups();
  // Einheitliche Einstellungen (Entwurf 3c): Bereiche links mit Zustandspunkt, Inhalt rechts – das Gerüst baut die Basis (core.js, Praxisherz.einst).
  if (window.Praxisherz && window.Praxisherz.einst) window.Praxisherz.einst($('panel-einrichtung'));
  if (!activeTab) {
    for (const id of lastOpenCards) openGroupOf(id);
    openGroupOf(location.hash.slice(1));
    const hash = location.hash.slice(1);
    activate('einrichtung');
    if (tabOf(hash)) setTimeout(() => $(hash)?.scrollIntoView({block: 'start'}), 50);
  } else activate(activeTab);
}
// Zustand je Bereich: Schild und Punkt nur, wenn etwas zu tun ist (gelb offen, rot erneut nötig oder fehlerhaft); die Reihenfolge links ordnet die Basis.
let lastItems = [];
function rankGroups() {
  for (const group of GROUPS) {
    const tag = $('tag-' + group.id); if (!tag) continue;
    const mine = lastItems.filter(i => !i.optional && !i.info && group.cards.includes(i.card));
    const bad = mine.filter(i => i.error).length, need = mine.filter(i => !i.done).length;
    tag.hidden = !need;
    tag.textContent = bad ? 'bitte ansehen' : need ? need + ' offen' : ''; tag.className = 'tag' + (bad ? ' err' : need ? ' warn' : '');
  }
}
function activate(id) {
  activeTab = id;
  document.querySelectorAll('details.setup-group').forEach(d => { d.ontoggle = () => { d.dataset.touched = '1'; }; });
  for (const tab of TABS) {
    $('panel-' + tab.id).hidden = tab.id !== id;
    $('tab-' + tab.id).setAttribute('aria-selected', String(tab.id === id));
  }
}
// Verweise wie #s-printers öffnen den passenden Reiter und springen zur Karte.
window.addEventListener('hashchange', () => {
  const hash = location.hash.slice(1), tab = TABS.some(t => t.id === hash) ? hash : tabOf(hash);
  if (!tab) return;
  activate(tab);
  openGroupOf(hash);
  if (tabOf(hash)) $(hash)?.scrollIntoView({behavior: 'smooth', block: 'start'});
});
function badge(tab, count) { const b = $('badge-' + tab); if (!b) return; b.hidden = !count; b.textContent = count ? String(count) : ''; }

const GUIDE_URL = BASE + 'hilfe/t2med';
/** Dauer der letzten Patientenabrufe aus T2med, zerlegt: Verbindung zum T2med-Server und Warten auf seine Antwort (ohne Patientendaten). */
function aufrufzeitenBox(a) {
  const sek = ms => (ms / 1000).toLocaleString('de-DE', {minimumFractionDigits: 1, maximumFractionDigits: 1}) + ' s';
  const d = el('details', null, 'how');
  d.append(el('summary', 'Dauer der letzten Patientenaufrufe aus T2med (Mittel ' + sek(a.median) + ')'));
  d.append(el('p', 'Verbindung = Namensauflösung, Netzwerk und Verschlüsselung bis zum T2med-Server. Warten auf T2med = Zeit, bis der T2med-Server den Patienten liefert. '
    + 'Ist fast nur „Warten auf T2med“ lang, liegt es am T2med-Server (z. B. ausgelastet); ist „Verbindung“ lang, am Netz oder an der Namensauflösung des Servers. '
    + 'Seit Kasse 2.3.4-beta.114 öffnet der Browser schon, während T2med noch antwortet.', 'muted small'));
  const tabelle = el('table', null, 'zeiten');
  const kopf = el('tr'); ['Zeit', 'Gesamt', 'Verbindung', 'Warten auf T2med', 'Ergebnis'].forEach(t => kopf.append(el('th', t))); tabelle.append(kopf);
  for (const e of a.eintraege.slice(0, 15)) {
    const z = el('tr');
    const verbindung = Math.max(e.tls || 0, e.verbindung || 0);
    z.append(el('td', new Date(e.z * 1000).toLocaleString('de-DE', {day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit'})),
      el('td', sek(e.gesamt)), el('td', sek(verbindung)), el('td', sek(Math.max(0, (e.antwort || 0) - verbindung))),
      el('td', e.ok ? 'in Ordnung' : 'Fehler', e.ok ? 'tag ok' : 'tag err'));
    tabelle.append(z);
  }
  d.append(tabelle);
  return d;
}

/** Anleitung für T2med: Drittanbieter-Zugriff mit Menüleisten-Button (Aufruf-Adresse zum Kopieren). */
function t2medSetupHelp() {
  const d = el('details', null, 'how'); d.append(el('summary', 'In T2med einrichten: Knopf „Kartenzahlung“ in der Funktionsleiste'));
  const ol = el('ol');
  ol.append(el('li', 'Praxisherz ist in T2med ein Eintrag „Praxisherz“ (Schema praxisherz://). Den Einstieg „Kasse“ legt T2med dort als zusätzlichen Deep Link an:'));
  const li = el('li', 'Deep Link der Kasse (zum Vergleich):'); li.append(el('br'), el('code', 'praxisherz://?aktion=kasse&kontextId=${kontextId}&fhirBasisUrl=${fhirBasisUrl}&oAuthToken=${oAuthToken}', 'code-copy')); ol.append(li);
  ol.append(el('li', 'In T2med „Drittanbieter-Zugriffe verwalten“ öffnen und in der Liste auf „aktualisieren“ (Pfeile) klicken.'));
  ol.append(el('li', 'Dann „Funktionsleisten verwalten“: Konfiguration anlegen oder bearbeiten (Name, Benutzer, Benutzergruppe, Station), „Aktion hinzufügen“, den Einstieg „Kasse“ suchen, Farbe und Kürzel oder Icon wählen und bestätigen.'));
  ol.append(el('li', 'Der Starter-Aufruf funktioniert erst, wenn auf dem Arbeitsplatz der Praxisherz-Agent installiert ist (Einrichtung → Arbeitsplätze).'));
  ol.append(el('li', 'Die FHIR-Adresse, die T2med beim Aufruf mitgibt, muss in Praxisherz unter Einrichtung → T2med bei „Erlaubte fhirBasisUrl aus T2med“ stehen (die Adresse des FHIR-Servers gilt immer als erlaubt). Bei einer Fehlermeldung zeigt die Seite die tatsächlichen Werte.'));
  const guide = el('li'); guide.append('Mit Bildern: ', el('a', 'Anleitung „T2med einrichten“', null, {href: GUIDE_URL, target: '_blank', rel: 'noopener'})); ol.append(guide);
  d.append(ol);
  d.append(el('p', 'Alle Einstiege stehen gesammelt unter Einrichtung → T2med.', 'muted'));
  return d;
}

/** Überblick der einmaligen Schritte in der Reihenfolge, in der sie nötig sind (wie die Einrichtung der Basis); liefert die Zahl offener Pflichtpunkte. */
const PLACES = {web: 'In diesem Webfenster', pc: 'Auf den Kassen-PCs', t2med: 'In T2med'};
function renderChecklist(data) {
  const invoiceQueue = !!(data.invoice_printer && data.invoice_printer.queue);
  const letterQueue = !!(data.letter_printer && data.letter_printer.queue && data.letter_printer.enabled);
  // Punkte der Kasse kommen vom Server (dieselben wie im Einrichtungs-Überblick von Praxisherz), schon in der nötigen Reihenfolge.
  const agentPrinters = [...(invoiceQueue ? ['vKasse'] : []), ...(letterQueue ? ['vBriefversand'] : [])];
  const own = (data.setup || []).map(i => ({optional: !!i.optional, ort: /Starter/.test(i.title) ? 'pc' : 'web', done: i.state === 'done', error: i.state === 'error', label: i.title, card: (i.link || '').split('#')[1] || 's-checklist', detail: i.hint}));
  const web = own.filter(i => i.ort === 'web'), pc = own.filter(i => i.ort === 'pc');
  const items = [
    ...web,
    {ort: 'pc', info: true, label: 'Praxisherz-Agent auf den Kassen-PCs installieren (Einrichtung → Arbeitsplätze) – richtet Starter, Zertifikat' + (agentPrinters.length ? ' und ' + (agentPrinters.length > 1 ? 'die Drucker ' : 'den Drucker ') + agentPrinters.join('/') : '') + ' ein', card: 's-clients', href: '/hilfe/arbeitsplatz#paket', hrefLabel: 'Seite öffnen', note: 'Ohne Agent (Mac/Linux oder wenn etwas schiefgeht): „Von Hand einrichten“ bei den Druckerkarten und auf der Seite Arbeitsplätze.'},
    ...pc,
    {ort: 't2med', info: true, label: 'Drittanbieter-Zugriff mit Funktionsleisten-Button „Kartenzahlung“ anlegen (Aufruf-Adresse steht bei der T2med-Anbindung)', card: 's-fhir', href: GUIDE_URL, hrefLabel: 'Anleitung mit Bildern'},
    ...(invoiceQueue ? [{ort: 't2med', info: true, label: 'Rechnungen in T2med auf den Drucker „vKasse“ drucken (richtet der Agent am PC ein)', card: 'invoice-printer-help'}] : []),
  ];
  const list = $('checklist'); list.replaceChildren();
  const required = items.filter(i => !i.optional && !i.info);
  const open = required.filter(i => !i.done).length;
  const bar = el('progress', null, 'progress', {max: String(required.length || 1), value: String(required.length - open)});
  list.append(el('p', (required.length - open) + ' von ' + required.length + ' nötigen Schritten erledigt (Hinweise für PC und T2med und optionale Punkte zählen nicht mit)', 'muted'), bar);
  list.append(el('p', 'In dieser Reihenfolge abarbeiten. Das Schild zeigt, wo der Schritt erledigt wird: ' + Object.values(PLACES).join(', ') + '.', 'muted'));
  const ol = el('ol', null, 'checklist numbered');
  for (const item of items) {
    const li = el('li', null, item.info ? 'info' : item.done ? 'done' : item.error ? 'open error' : item.optional ? 'optional' : 'open');
    li.append(el('span', item.info ? 'i' : item.done ? '✓' : item.error ? '!' : '○', 'mark-icon'));
    const text = el('span'); text.append(el('a', item.label, null, {href: '#' + item.card}));
    if (item.href) text.append(' · ', el('a', item.hrefLabel || 'Anleitung', null, {href: item.href, target: '_blank', rel: 'noopener'}));
    text.append(' ', el('span', PLACES[item.ort], 'tag'));
    if (item.optional) text.append(' ', el('span', 'optional', 'tag opt'));
    if (item.detail) { text.append(el('br'), el('small', item.detail, 'mono')); }
    if (item.note) text.append(el('br'), el('small', item.note, 'muted'));
    li.append(text);
    ol.append(li);
  }
  list.append(ol);
  lastOpenCards = required.filter(i => !i.done).map(i => i.card);
  lastItems = items;
  badge('einrichtung', open);
  const tag = $('checklist-tag');
  tag.hidden = !open; tag.textContent = open + ' offen'; tag.className = 'tag' + (open ? ' warn' : '');
  return open;
}
async function busy(button, action) {
  meldungAnker = button;
  button.disabled = true;
  try { await action(); } catch (error) { message(error.message, true); } finally { button.disabled = false; }
}
async function loadSettings() {
  const data = await api('get');
  if (document.body.dataset.seite === 'igel') { show('settings'); loadCatalog(); return; }
  if (data.role === 'staff') { staffMode(data); return; }
  document.body.classList.remove('staff');
  render(data); show('settings'); loadInbox(); eingabenZurueck();
}

// Mitarbeiter-Zugang: nur die freigegebenen Bereiche, keine Einstellungen oder Schlüssel.
function staffMode(data) {
  csrf = csrf || ''; document.body.classList.add('staff');
  $('mode').hidden = false; $('mode').textContent = data.mode === 'live' ? (data.fhir_mode === 'live' ? 'LIVE' : 'LIVE · T2MED TESTMODUS') : 'TESTMODUS'; $('mode').classList.toggle('test', /TESTMODUS/.test($('mode').textContent)); $('mode').classList.toggle('live', data.mode === 'live');
  $('tabs').hidden = true; $('sections').replaceChildren(); $('warning').hidden = true;
  const panel = $('tab-panels'); panel.replaceChildren(); panel.hidden = false;
  const rights = data.rights || [], can = r => rights.includes(r);
  const take = id => { const card = $(id); if (card) { card.hidden = false; panel.append(card); } };
  if (can('inbox') || can('letter')) { take('s-inbox-list'); loadInbox(); }
  if (can('catalog')) { take('s-catalog'); loadCatalog(); }
  if (!panel.children.length && can('catalog')) { location.replace(BASE + 'igel'); return; }
  if (!panel.children.length) panel.append(el('p', 'Für diesen Zugang sind keine Bereiche freigegeben. Bitte beim Administrator melden.', 'muted'));
  show('settings');
}
let previewTimer = null, previewSeq = 0;
// Druckeradresse (http://Name:631/printers/X) zusätzlich mit den IP-Adressen des Servers, z. B. für Zugriffe aus dem VPN.
function ippByIp(url, ips) {
  const path = String(url).replace(/^http:\/\/[^/]+/, '');
  return (ips || []).map(i => ({name: i.name, ip: i.ip, url: 'http://' + i.ip + ':631' + path}));
}
function ippPowerShell(queue, url, ips, paper) {
  const byIp = ippByIp(url, ips), use = byIp.length ? byIp[0].url : url;
  return 'Enable-WindowsOptionalFeature -Online -FeatureName Printing-Foundation-InternetPrinting-Client -NoRestart | Out-Null\n# Druckspooler neu starten und auf den laufenden Dienst warten; alten Drucker entfernen (behebt „Das Handle ist ungültig“)\nRestart-Service Spooler -Force\n(Get-Service Spooler).WaitForStatus(\'Running\', \'00:00:30\')\nStart-Sleep 3\nGet-Printer -Name "' + queue + '" -ErrorAction SilentlyContinue | Remove-Printer\nAdd-PrinterDriver -Name "Microsoft IPP Class Driver"\n$url = "' + use + '"\n# Anschluss und Drucker anlegen, bis zu viermal (direkt nach dem Neustart des Spoolers ist der Anschluss manchmal noch nicht nutzbar)\nfor ($i = 1; $i -le 4 -and -not (Get-Printer -Name "' + queue + '" -ErrorAction SilentlyContinue); $i++) {\n  Add-PrinterPort -Name $url -ErrorAction SilentlyContinue\n  Start-Sleep 3\n  Add-Printer -Name "' + queue + '" -DriverName "Microsoft IPP Class Driver" -PortName $url -ErrorAction SilentlyContinue\n}\nGet-Printer -Name "' + queue + '" | Select-Object Name, DriverName, PortName';
}
function ippIpNote(url, ips) {
  const byIp = ippByIp(url, ips);
  return byIp.length ? 'Per IP-Adresse (z. B. aus dem VPN): ' + byIp.map(i => i.url + ' (' + i.name + ')').join(' oder ') + '. ' : '';
}

(async () => {
  try {
    const status = await api('status');
    csrf = status.csrf || '';
    await loadSettings();
  } catch (error) { message(error.message, true); }
})();

// Sicherheitsprotokoll: letzte Vorgänge der Einstellungsseite anzeigen.
if ($('audit-load')) $('audit-load').onclick = async () => {
  try {
    const result = await api('audit');
    const box = $('audit-list');
    box.textContent = result.lines.length ? result.lines.join('\n') : 'Noch keine Einträge.';
    box.hidden = false;
  } catch (error) { message(error.message, true); }
};

// ---- Leistungen und GOÄ-Positionen --------------------------------------------------------
let catalogData = null;
const eur = c => (c / 100).toLocaleString('de-DE', {style: 'currency', currency: 'EUR'});
const feeLabels = {standard: 'Ärztlich', technical: 'Technisch (A, E, O)', lab: 'Labor (M / Nr. 437)'};
async function loadCatalog() {
  try { renderCatalog(await api('catalog')); }
  catch (error) { $('catalog-box').replaceChildren(el('p', error.message, 'muted')); }
}
function catField(labelText, input, hint) {
  const f = el('div', null, 'field'); f.append(el('label', labelText), input); if (hint) f.append(el('small', hint, 'muted')); return f;
}
function bearbeitenKnopf(name) {
  const k = el('button', null, 'ib', {type: 'button', title: 'Bearbeiten', 'aria-label': '„' + name + '“ bearbeiten'});
  k.append(sym('bearbeiten')); return k;
}
function renderCatalog(data) {
  catalogData = data;
  const box = $('catalog-box'); box.replaceChildren();
  const apply = (result) => { renderCatalog(result); message(result.message); };
  // Liste
  if (!data.services.length) box.append(el('p', 'Noch keine Leistungen angelegt.', 'leerstand'));
  else {
    const table = el('table', null, 'fw-table leistungen'), head = el('tr');
    for (const h of ['Bezeichnung', 'GOÄ', 'Faktor', 'Preis', 'MwSt.', 'Unterschrift', '']) head.append(el('th', h));
    table.append(head);
    for (const sv of data.services) {
      const tr = el('tr');
      const name = el('td', sv.label + (sv.on_request ? ' (auf Verlangen)' : ''));
      const factor = sv.goae_code && sv.factor ? sv.factor.replace('.', ',') + (sv.fee_type !== 'standard' ? ' · ' + (feeLabels[sv.fee_type] || '') : '') : '–';
      tr.append(name, el('td', sv.goae_code || '–'), el('td', factor), el('td', eur(sv.price_cents)), el('td', sv.vat ? 'ja' : '–'), el('td', sv.signature ? 'ja' : '–'));
      // Am Handy steht jede Leistung in zwei Zeilen (rahmen.css): Beschriftung vor dem Wert, leere Angaben entfallen
      [...tr.children].forEach((td, i) => { if (td.textContent === '–') td.classList.add('leer'); if ([1, 2, 4, 5].includes(i)) td.dataset.spalte = ['', 'GOÄ', 'Faktor', '', 'MwSt.', 'Unterschrift'][i]; });
      const actions = el('td', null, 'knoepfe'); const edit = bearbeitenKnopf(sv.label);
      edit.onclick = () => fillCatalogForm(sv);
      // Knöpfe A (docs/MODUL-GESTALTUNG.md): runder Mülleimer, core.js fragt an der Stelle nach (data-loeschen)
      const del = el('button', '', 'ib rot', {type: 'button', title: 'Aus der Auswahl löschen (frühere Zahlungen bleiben erhalten)', 'aria-label': '„' + sv.label + '“ löschen', 'data-loeschen': 'Wirklich löschen?'});
      del.replaceChildren(sym('loeschen'));
      del.onclick = () => busy(del, async () => apply(await api('catalog_service_delete', {id: sv.id})));
      actions.append(edit, ' ', del); tr.append(actions); table.append(tr);
    }
    box.append(table);
  }
  // Formular
  box.append(el('h3', 'Leistung anlegen oder ändern', null, {id: 'cat-form-title'}));
  const form = el('form', null, 'settings-form', {id: 'cat-form'});
  const id = el('input', null, null, {type: 'hidden', id: 'cat-id'});
  const label = el('input', null, null, {type: 'text', id: 'cat-label', maxlength: '160', required: '', placeholder: 'z. B. Attest'});
  const price = el('input', null, null, {type: 'text', id: 'cat-price', inputmode: 'decimal', maxlength: '12', required: '', placeholder: '10,00'});
  const vat = el('input', null, null, {type: 'checkbox', id: 'cat-vat'});
  const vatRow = el('label', null, 'check'); vatRow.append(vat, document.createTextNode(' mit MwSt. (im Preis enthalten)'));
  const signature = el('input', null, null, {type: 'checkbox', id: 'cat-signature'});
  const signRow = el('label', null, 'check'); signRow.append(signature, document.createTextNode(' Unterschrift erforderlich (Knopf „Zur Unterschrift“ in der Kasse, Modul Signatur)'));
  if (data.tax.small_business) { vat.disabled = true; vatRow.append(el('small', ' – Kleinunternehmerregelung ist eingeschaltet, Rechnungen werden ohne MwSt. erstellt.', 'muted')); }
  const onRequest = el('input', null, null, {type: 'checkbox', id: 'cat-on-request'});
  const onRow = el('label', null, 'check'); onRow.append(onRequest, document.createTextNode(' Leistung auf Verlangen'));
  const onTip = tip({label: 'Leistung auf Verlangen', tip: 'Für Leistungen, die der Patient ausdrücklich wünscht und die medizinisch nicht notwendig sind. Nach § 1 Abs. 2 GOÄ dürfen solche Leistungen nur auf Verlangen berechnet werden und müssen in der Rechnung entsprechend gekennzeichnet sein. Die App vermerkt „Auf Verlangen“ bei der Position im Beleg und im Akteneintrag in T2med; Preis, Faktor und Steuer ändern sich dadurch nicht. Bei medizinisch notwendigen Leistungen nicht ankreuzen.'});
  const onWrap = el('div', null, 'tip-row'); onWrap.append(onRow); if (onTip) onWrap.append(onTip);
  // GOÄ
  const goae = el('details', null, 'catalog-details', {id: 'cat-goae'}); goae.append(el('summary', 'GOÄ-Angaben und Rechner (optional)'));
  const code = el('input', null, null, {type: 'text', id: 'cat-code', maxlength: '60', placeholder: 'Ziffer oder Stichwort, z. B. 250 oder Blutentnahme'});
  const base = el('input', null, null, {type: 'text', id: 'cat-base', inputmode: 'decimal', maxlength: '12', placeholder: 'z. B. 10,72'});
  const target = el('input', null, null, {type: 'text', id: 'cat-target', inputmode: 'decimal', maxlength: '12', placeholder: 'z. B. 25,00'});
  const factor = el('input', null, null, {type: 'text', id: 'cat-factor', inputmode: 'decimal', maxlength: '8', value: '2,3'});
  const type = el('select', null, null, {id: 'cat-type'});
  for (const [k, v] of Object.entries(data.fee_types)) type.append(el('option', (feeLabels[k] || k) + ' · Schwelle ' + commaFactor(v.threshold * 100) + ' / max. ' + commaFactor(v.max * 100), null, {value: k}));
  const reason = el('textarea', null, null, {id: 'cat-reason', maxlength: '800', rows: '2', placeholder: 'z. B. überdurchschnittlicher Zeitaufwand wegen …'});
  const result = el('p', null, 'goae-result', {role: 'status', hidden: ''});
  goae.append(catField('GOÄ-Ziffer', code), catField('Einfachsatz (1,0-fach) in Euro', base), catField('Gewünschter Endbetrag in Euro', target), result,
    catField('Steigerungsfaktor', factor), catField('Gebührenrahmen', type),
    catField('Feste Begründung bei Faktor über dem Schwellenwert (optional)', reason), el('p', 'Wird an der Kasse vorausgefüllt und kann dort pro Abrechnung geändert werden. Steht auf der Rechnung und im Beleg.', 'muted small'),
    el('p', 'Rechner: Einfachsatz und gewünschten Endbetrag eintragen, Faktor und Preis werden berechnet (Gebühr = Einfachsatz × Faktor, auf Cent gerundet; bis zu 4 Nachkommastellen). Ohne Einfachsatz ergänzen GOÄ und Faktor nur den Beleg, der Preis bleibt wie eingetragen. Oberhalb der Schwelle wird bei der Abrechnung eine Begründung erfasst. Ins Feld GOÄ-Ziffer lässt sich auch ein Stichwort eingeben; mit einer Ziffer aus dem amtlichen Gebührenverzeichnis werden Einfachsatz und Rahmen vorgeschlagen und die Gebühr genau nach § 5 GOÄ gerechnet (Punktzahl × Punktwert × Faktor).', 'muted small'));
  // GOÄ-Verzeichnis: Ziffer oder Stichwort → Vorschlag; „Übernehmen“ füllt Einfachsatz, Rahmen, Faktor (und leere Bezeichnung).
  const vorschlag = goaeHelfer(code, e => {
    base.value = (e.cent / 100).toFixed(2).replace('.', ','); type.value = e.rahmen; factor.value = goaeStartfaktor(e, data.fee_types);
    if (!label.value.trim()) label.value = goaeKurz(e.text, 160);
    goae.open = true; calc('factor');
  });
  code.addEventListener('input', () => { if (parseCents(base.value)) calc('factor'); });
  goaeVerzeichnis().catch(() => {});
  const show = (text, level) => { result.hidden = !text; result.textContent = text || ''; result.className = 'goae-result' + (level ? ' ' + level : ''); };
  const calc = source => {
    const b = parseCents(base.value), limits = data.fee_types[type.value];
    if (!b) { show(''); return; }
    const punkte = goaePunkte(code.value, b);
    let h, p;
    if (source === 'factor') {
      const f = String(factor.value).replace(',', '.');
      if (!/^\d(\.\d{1,4})?$/.test(f)) { show('Bitte einen Faktor wie 2,3 oder 2,332 eingeben (höchstens 4 Nachkommastellen).', 'warn'); return; }
      h = factorUnits(f); p = fee(b, h, punkte); target.value = (p / 100).toFixed(2).replace('.', ',');
    } else {
      const t = parseCents(target.value);
      if (!t) { show('Gewünschten Endbetrag eintragen, dann wird der Faktor berechnet.'); return; }
      [h, p] = bestFactor(b, t, punkte);
      if (h > limits.max * 100) { show('Über dem Höchstsatz (' + commaFactor(limits.max * 100) + '-fach): höchstens ' + eur(fee(b, limits.max * 100, punkte)) + ' möglich. Bitte anderen Endbetrag oder Gebührenrahmen wählen.', 'error'); return; }
      factor.value = commaFactor(h);
    }
    if (h > limits.max * 100) { show('Faktor über dem Höchstsatz (' + commaFactor(limits.max * 100) + ').', 'error'); return; }
    price.value = (p / 100).toFixed(2).replace('.', ',');
    const t2 = parseCents(target.value), parts = [(punkte ? 'Faktor ' + commaFactor(h) + ' × ' + punkte + ' Punkte × 5,82873 Cent' : 'Faktor ' + commaFactor(h) + ' × ' + eur(b)) + ' = ' + eur(p) + ' → als Preis übernommen.'];
    if (source !== 'factor' && t2 && p !== t2) parts.push('Genau ' + eur(t2) + ' ist auch mit vier Nachkommastellen beim Faktor nicht möglich.');
    else if (source !== 'factor' && h % 100 !== 0) parts.push('Der Faktor hat ' + (h % 10 === 0 ? '3' : '4') + ' Nachkommastellen, damit der Betrag genau ' + eur(p) + ' ergibt.');
    if (h > limits.threshold * 100) parts.push('Über dem Schwellenwert ' + commaFactor(limits.threshold * 100) + ': Bei der Abrechnung ist eine Begründung nötig.');
    show(parts.join(' '), h > limits.threshold * 100 ? 'warn' : 'ok');
  };
  for (const [input, source] of [[base, 'target'], [target, 'target'], [factor, 'factor']]) input.addEventListener('input', () => calc(source));
  type.addEventListener('change', () => calc('target'));
  const save = el('button', 'Leistung hinzufügen', 'primary', {type: 'submit', id: 'cat-save'});
  const reset = el('button', 'Abbrechen', 'secondary', {type: 'button', hidden: ''});
  const clear = () => { form.reset(); id.value = ''; factor.value = '2,3'; goae.open = false; show(''); vorschlag.hide(); save.textContent = 'Leistung hinzufügen'; reset.hidden = true; $('cat-form-title').textContent = 'Leistung anlegen oder ändern'; };
  reset.onclick = clear;
  const buttons = el('div', null, 'row-buttons'); buttons.append(save, reset);
  form.append(id, catField('Bezeichnung', label), catField('Preis in Euro', price), vatRow, signRow, goae, onWrap, buttons);
  form.onsubmit = e => { e.preventDefault(); busy(save, async () => { goaePruefen(code.value); apply(await api('catalog_service_save', {id: id.value, label: label.value, price: price.value,
    goae_code: code.value, fee_type: type.value, factor: factor.value, base: base.value, on_request: onRequest.checked, default_reason: reason.value, vat: vat.checked && !vat.disabled, signature: signature.checked})); }); };
  window.fillCatalogForm = sv => {
    id.value = sv.id; label.value = sv.label; price.value = (sv.price_cents / 100).toFixed(2).replace('.', ','); code.value = sv.goae_code || '';
    factor.value = (sv.factor || '2.3').replace('.', ','); type.value = sv.fee_type; onRequest.checked = !!sv.on_request; reason.value = sv.default_reason || ''; vat.checked = !!sv.vat; signature.checked = !!sv.signature;
    base.value = sv.base_cents ? (sv.base_cents / 100).toFixed(2).replace('.', ',') : ''; target.value = sv.base_cents ? price.value : '';
    goae.open = !!sv.goae_code; show(''); save.textContent = 'Änderung speichern'; reset.hidden = false;
    $('cat-form-title').textContent = 'Leistung ändern: ' + sv.label; label.focus();
  };
  box.append(form);
  // Kombinationen
  box.append(el('h3', 'Kombinationen'));
  box.append(el('p', 'Mehrere Einzelleistungen, die an der Kasse mit einem Klick gewählt werden (z. B. Laborprofil mit Blutentnahme).', 'muted small'));
  for (const g of data.groups) {
    const sum = data.services.filter(s => g.services.includes(s.id)).reduce((t, s) => t + s.price_cents, 0);
    const row = el('div', null, 'manage-row');
    row.append(el('span', g.label + ' · ' + eur(sum) + ' (' + data.services.filter(s => g.services.includes(s.id)).map(s => s.label).join(', ') + ')'));
    const edit = bearbeitenKnopf(g.label);
    const del = el('button', '', 'ib rot', {type: 'button', title: 'Kombination löschen (die Einzelleistungen bleiben erhalten)', 'aria-label': 'Kombination „' + g.label + '“ löschen', 'data-loeschen': 'Wirklich löschen?'});
    del.replaceChildren(sym('loeschen'));
    del.onclick = () => busy(del, async () => apply(await api('catalog_group_delete', {id: g.id})));
    edit.onclick = () => { gid.value = g.id; glabel.value = g.label; members.querySelectorAll('input').forEach(c => { c.checked = g.services.includes(c.value); }); gsave.textContent = 'Kombination speichern'; greset.hidden = false; glabel.focus(); };
    row.append(edit, ' ', del); box.append(row);
  }
  const gform = el('form', null, 'settings-form');
  const gid = el('input', null, null, {type: 'hidden'});
  const glabel = el('input', null, null, {type: 'text', maxlength: '160', required: '', placeholder: 'z. B. Laborprofil mit Blutentnahme'});
  const members = el('div');
  for (const sv of data.services) { const l = el('label', null, 'check'); const c = el('input', null, null, {type: 'checkbox', value: sv.id}); l.append(c, document.createTextNode(' ' + sv.label + ' · ' + eur(sv.price_cents))); members.append(l); }
  const gsave = el('button', 'Kombination hinzufügen', 'primary', {type: 'submit'});
  const greset = el('button', 'Abbrechen', 'secondary', {type: 'button', hidden: ''});
  greset.onclick = () => { gform.reset(); gid.value = ''; gsave.textContent = 'Kombination hinzufügen'; greset.hidden = true; };
  const gbuttons = el('div', null, 'row-buttons'); gbuttons.append(gsave, greset);
  gform.append(gid, catField('Name der Kombination', glabel), members, gbuttons);
  gform.onsubmit = e => { e.preventDefault(); busy(gsave, async () => apply(await api('catalog_group_save', {id: gid.value, label: glabel.value, services: [...members.querySelectorAll('input:checked')].map(c => c.value)}))); };
  if (data.services.length) box.append(gform);
}

// ---- Rechnungseingang -------------------------------------------------------------------
const inboxState = {offen: 'Offen', bezahlt: 'Bezahlt', 'am Terminal': 'Am Terminal', ersetzt: 'Ersetzt', abgelaufen: 'Abgelaufen'};
function renderInbox(data) {
  const box = $('inbox-box');
  box.replaceChildren();
  if (!data.enabled) { box.append(el('p', '„T2med-Rechnungen übernehmen“ ist ausgeschaltet (Karte weiter unten).', 'muted')); return; }
  const euro = c => (c / 100).toLocaleString('de-DE', {style: 'currency', currency: 'EUR'});
  const link = el('a', 'Vorgänge öffnen', 'button secondary'); link.href = BASE + 'vorgaenge';
  box.append(el('p', 'Die Liste der eingegangenen, bezahlten und stornierten Rechnungen mit Excel-Export und Abhaken steht jetzt unter „Vorgänge“ (' + data.items.length + ' Rechnungen zuletzt im Eingang).', 'muted'), link);
  renderVorlagen(data, box);
  if (data.rejected.length) {
    box.append(el('h3', 'Nicht erkannte Rechnungen'));
    box.append(el('p', 'Diese Rechnungen kamen über „vKasse“ an, aber keine Rechnungsvorlage passte. Ist es eine neue Rechnungsart aus T2med, legen Sie daraus eine Vorlage an; einzelne Rechnungen lassen sich auch von Hand übernehmen oder löschen.', 'muted small'));
    for (const r of data.rejected) {
      const details = el('details', null, 'inbox-reject');
      details.append(el('summary', when(r.at) + ' – ' + r.reason + (r.source ? ' [' + r.source + ']' : '')));
      if (r.pdf) {
        const knoepfe = el('div', null, 'row-buttons');
        const neu = el('button', 'Als neue Vorlage', 'primary', {type: 'button'});
        const fix = el('button', 'Nur diese Rechnung von Hand', 'secondary', {type: 'button'});
        const weg = el('button', '', 'ib rot', {type: 'button', title: 'Rechnung löschen (PDF wird entfernt)', 'aria-label': 'Nicht erkannte Rechnung löschen', 'data-loeschen': 'Rechnung löschen?'});
        weg.replaceChildren(sym('loeschen'));
        const panel = el('div', null, 'review');
        panel.hidden = true;
        neu.onclick = () => { panel.hidden = false; vorlageEditor(panel, null, r.id, data); };
        fix.onclick = () => busy(fix, async () => { await openReview(r.id, panel); panel.hidden = false; });
        weg.onclick = () => busy(weg, async () => { const x = await api('inbox_review_drop', {id: r.id}); renderInbox(x); message(x.message); });
        knoepfe.append(neu, fix, weg);
        details.append(knoepfe, panel);
      } else {
        details.append(el('p', 'Die Rechnung liegt nicht mehr vor (sie wird nach 7 Tagen gelöscht). Bitte in T2med erneut drucken.', 'muted small'));
      }
      details.append(el('pre', r.lines.length ? r.lines.join('\n') : 'Keine Beschriftungszeilen erkannt.', 'audit-list'));
      box.append(details);
    }
    const clear = el('button', 'Liste leeren', 'secondary', {type: 'button', 'data-loeschen': 'Alle nicht erkannten Rechnungen löschen?'});
    clear.onclick = () => busy(clear, async () => { const r = await api('inbox_clear'); renderInbox(r); message(r.message); });
    box.append(clear);
  }
}

// ---- Rechnungsvorlagen (Wahl des Nutzers 30.11.2026: Liste aus Entwurf C, Rechteck ziehen aus A, Probe aus B) -------------------
const VORLAGE_FARBE = {merkmal: '#5b6b67', number: '#1b6fc4', date: '#7a4fc2', total: '#12695d', patient: '#c2410c', birth: '#b45309', transfer: '#0e7490'};
function renderVorlagen(data, box) {
  const card = el('div', null, 'vl-liste');
  const kopf = el('div', null, 'vl-kopf');
  kopf.append(el('h3', 'Rechnungsvorlagen'));
  const neu = el('button', '+ Neue Vorlage', 'secondary', {type: 'button'});
  kopf.append(neu);
  card.append(kopf);
  const panel = el('div', null, 'review'); panel.hidden = true;
  neu.onclick = () => { panel.hidden = false; vorlageEditor(panel, null, (data.rejected.find(r => r.pdf) || {}).id || '', data); };
  const zeile = (name, text, info, knoepfe) => {
    const z = el('div', null, 'vl-zeile');
    const t = el('div', null, 'vl-text'); t.append(el('strong', name)); t.append(el('span', text, 'muted small'));
    z.append(t, el('span', info, 'muted small'));
    for (const k of knoepfe) z.append(k);
    return z;
  };
  const eingebaut = zeile('T2med-Liquidation (eingebaut)', 'Re.-Nr., Re.-Datum, Gesamtsumme, Patient – eigene Ergänzungen unter „T2med-Rechnungen übernehmen“', 'immer aktiv', []);
  card.append(eingebaut);
  for (const v of data.vorlagen || []) {
    const bearbeiten = el('button', '', 'ib', {type: 'button', title: 'Vorlage bearbeiten', 'aria-label': 'Vorlage „' + v.name + '“ bearbeiten'}); bearbeiten.replaceChildren(sym('bearbeiten'));
    const weg = el('button', '', 'ib rot', {type: 'button', title: 'Vorlage löschen', 'aria-label': 'Vorlage „' + v.name + '“ löschen', 'data-loeschen': 'Vorlage löschen?'}); weg.replaceChildren(sym('loeschen'));
    bearbeiten.onclick = () => { panel.hidden = false; vorlageEditor(panel, v, (data.rejected.find(r => r.pdf) || {}).id || '', data); };
    weg.onclick = () => busy(weg, async () => { const r = await api('vorlage_loeschen', {id: v.id}); renderInbox(r); message(r.message); });
    const beschr = ['number', 'date', 'total', 'patient'].map(f => (v.labels[f] || [])[0]).filter(Boolean).join(', ');
    card.append(zeile(v.name, 'Merkmal „' + v.merkmal + '“ · ' + beschr, v.treffer ? v.treffer + ' erkannt' + (v.zuletzt ? ', zuletzt ' + when(v.zuletzt) : '') : 'noch keine erkannt', [bearbeiten, weg]));
  }
  card.append(panel);
  box.append(card);
}
/**
 * Editor einer Rechnungsvorlage. Mit einer nicht erkannten Rechnung (rid) links die Seitenvorschau: Feld wählen, Rechteck um den Wert ziehen;
 * Praxisherz liest den Text und schlägt die Beschriftung davor vor. Rechts je Feld die Beschriftung (änderbar), „Testen“ und „Speichern“.
 */
function vorlageEditor(panel, vorlage, rid, data) {
  panel.replaceChildren();
  const felder = Object.assign({merkmal: 'Erkennungsmerkmal'}, data.vorlage_felder || {});
  const pflicht = data.vorlage_pflicht || [];
  const labels = (vorlage && vorlage.labels) || {};
  const wahl = {feld: 'merkmal'};
  const eingabe = {}, wert = {}, zeilen = {};
  const raster = el('div', null, 'vl-editor');
  const links = el('div', null, 'vl-seite');
  const rechts = el('div', null, 'vl-felder');
  // Seitenvorschau mit Rechteck
  if (rid) {
    const wahlSeite = el('p', null, 'muted small');
    links.append(el('p', 'Feld rechts wählen, dann auf der Rechnung ein Rechteck um den Wert ziehen. Für das Erkennungsmerkmal ein Wort, das nur auf dieser Rechnungsart steht (z. B. die Überschrift).', 'muted small'));
    const buehne = el('div', null, 'vl-buehne');
    const bild = el('img', null, 'vl-bild', {alt: 'Seite der Rechnung'});
    const rahmen = el('div', null, 'vl-rahmen'); rahmen.hidden = true;
    buehne.append(bild, rahmen);
    let seite = 1;
    const laden = async n => {
      try { const r = await api('inbox_review_page', {id: rid, page: n}); bild.src = r.image; seite = n; wahlSeite.textContent = 'Seite ' + n; buehne.querySelectorAll('.vl-box').forEach(b => b.remove()); }
      catch (e) { message(e.message); }
    };
    const vor = el('button', 'Nächste Seite', 'secondary', {type: 'button'}); vor.onclick = () => laden(seite + 1);
    const zur = el('button', 'Vorige Seite', 'secondary', {type: 'button'}); zur.onclick = () => { if (seite > 1) laden(seite - 1); };
    const blaettern = el('div', null, 'row-buttons'); blaettern.append(zur, wahlSeite, vor);
    links.append(buehne, blaettern);
    laden(1);
    let start = null, laeuft = false;
    const status = el('p', '', 'muted small vl-status', {role: 'status'});
    links.insertBefore(status, buehne);
    const punkt = e => { const r = bild.getBoundingClientRect(); return {x: Math.max(0, Math.min(r.width, e.clientX - r.left)), y: Math.max(0, Math.min(r.height, e.clientY - r.top))}; };
    buehne.addEventListener('pointerdown', e => { if (!bild.naturalWidth) return; e.preventDefault();
      if (laeuft) { status.textContent = 'Bitte warten – der vorige Bereich wird noch gelesen.'; return; } start = punkt(e); buehne.setPointerCapture(e.pointerId); rahmen.hidden = false; zeichnen(rahmen, start, start); });
    buehne.addEventListener('pointermove', e => { if (start) zeichnen(rahmen, start, punkt(e)); });
    buehne.addEventListener('pointerup', async e => {
      if (!start) return;
      const ende = punkt(e), a = start; start = null; rahmen.hidden = true;
      const k = bild.naturalWidth / bild.getBoundingClientRect().width;
      const feld = wahl.feld;
      // Nacheinander, nie gleichzeitig: Beim ersten Rechteck einer Seite ohne Textebene läuft die Texterkennung (bis zu einer Minute).
      laeuft = true; buehne.classList.add('liest');
      status.textContent = 'Wird gelesen … (beim ersten Mal mit Texterkennung bis zu einer Minute)';
      try {
        const {auswahl} = await api('vorlage_bereich', {id: rid, page: seite, x0: a.x * k, y0: a.y * k, x1: ende.x * k, y1: ende.y * k});
        status.textContent = 'Gelesen per ' + auswahl.quelle + '. Nächstes Feld markieren.';
        const box = buehne.querySelector('.vl-box[data-feld="' + feld + '"]') || el('div', null, 'vl-box', {'data-feld': feld});
        box.style.borderColor = VORLAGE_FARBE[feld]; box.style.background = VORLAGE_FARBE[feld] + '22';
        box.replaceChildren(el('span', felder[feld], 'vl-box-name')); box.firstChild.style.background = VORLAGE_FARBE[feld];
        zeichnen(box, a, ende); buehne.append(box);
        if (feld === 'merkmal') { eingabe.merkmal.value = auswahl.wert; wert.merkmal.textContent = auswahl.wert ? 'gelesen per ' + auswahl.quelle : 'Kein Text im Rechteck.'; }
        else {
          if (auswahl.beschriftung) eingabe[feld].value = auswahl.beschriftung;
          wert[feld].textContent = auswahl.wert ? '→ ' + auswahl.wert : 'Kein Text im Rechteck.';
          if (!auswahl.beschriftung) message('Links neben oder über dem Wert steht keine Beschriftung. Bitte die Beschriftung von Hand eintragen.');
        }
        naechstes(feld);
      } catch (err) {
        status.textContent = /50[234]/.test(err.message) ? 'Der Server hat zu lange gebraucht. Bitte das Rechteck noch einmal ziehen – die Texterkennung ist dann meist fertig.' : err.message;
      } finally { laeuft = false; buehne.classList.remove('liest'); }
    });
  } else {
    links.append(el('p', 'Ohne nicht erkannte Rechnung gibt es keine Vorschau. Die Beschriftungen lassen sich rechts von Hand eintragen; zum Markieren auf der Rechnung erst eine Rechnung dieser Art über „vKasse“ drucken.', 'muted small'));
  }
  // Felder
  const name = el('input', null, null, {type: 'text', maxlength: '60', value: vorlage ? vorlage.name : '', placeholder: 'z. B. Privatrechnung', 'aria-label': 'Name der Vorlage'});
  const lName = el('label', 'Name der Vorlage', 'vl-name'); lName.append(name);
  rechts.append(lName);
  for (const [f, titel] of Object.entries(felder)) {
    const z = el('div', null, 'vl-feld');
    z.style.borderLeftColor = VORLAGE_FARBE[f];
    const kopf = el('button', titel + (pflicht.includes(f) || f === 'merkmal' ? '' : ' (freiwillig)'), 'vl-feld-name', {type: 'button'});
    kopf.onclick = () => waehlen(f);
    eingabe[f] = el('input', null, null, {type: 'text', maxlength: f === 'merkmal' ? '80' : '60', 'aria-label': titel,
      placeholder: f === 'merkmal' ? 'Text, der nur auf dieser Rechnungsart steht' : 'Beschriftung vor dem Wert, z. B. „Beleg-Nr.“',
      value: f === 'merkmal' ? (vorlage ? vorlage.merkmal : '') : ((labels[f] || []).join(' | '))});
    eingabe[f].addEventListener('focus', () => waehlen(f));
    wert[f] = el('span', '', 'muted small vl-wert');
    z.append(kopf, eingabe[f], wert[f]);
    zeilen[f] = z;
    rechts.append(z);
  }
  rechts.append(el('p', 'Mehrere Beschriftungen für ein Feld mit „|“ trennen. Steht Name und Geburtsdatum zusammen („Max Mustermann, 01.04.1970“), reicht „Patient“; sonst auch „Geburtsdatum“ markieren.', 'muted small'));
  const ergebnis = el('div', null, 'vl-ergebnis');
  const testen = el('button', 'Testen', 'secondary', {type: 'button'});
  const speichern = el('button', 'Speichern', 'primary', {type: 'button'});
  const abbrechen = el('button', 'Abbrechen', 'secondary', {type: 'button'});
  const knoepfe = el('div', null, 'row-buttons'); knoepfe.append(testen, speichern, abbrechen);
  rechts.append(ergebnis, knoepfe);
  const daten = () => {
    const l = {};
    for (const f of Object.keys(felder)) if (f !== 'merkmal') l[f] = eingabe[f].value.split('|').map(x => x.trim()).filter(Boolean);
    return {id: vorlage ? vorlage.id : '', name: name.value, merkmal: eingabe.merkmal.value, labels: l};
  };
  testen.onclick = () => busy(testen, async () => {
    ergebnis.replaceChildren(el('p', 'Wird getestet … (mit Texterkennung kann das eine Minute dauern)', 'muted small'));
    const {probe} = await api('vorlage_probe', {id: rid || '', vorlage: daten()});
    ergebnis.replaceChildren();
    if (rid) {
      if (probe.ok) {
        ergebnis.append(el('p', 'Diese Rechnung wird erkannt:', 'vl-ok'));
        const dl = el('dl', null, 'vl-werte');
        for (const [k, t] of [['number', 'Rechnungsnummer'], ['date', 'Rechnungsdatum'], ['total', 'Gesamtbetrag'], ['patient', 'Patient']]) { dl.append(el('dt', t), el('dd', probe.werte[k])); }
        ergebnis.append(dl);
      } else ergebnis.append(el('p', 'Noch nicht erkannt: ' + probe.fehler, 'vl-fehler'));
    }
    if (probe.weitere) ergebnis.append(el('p', probe.passend + ' von ' + probe.weitere + ' weiteren nicht erkannten Rechnungen passen.', 'muted small'));
    if (probe.nicht_geprueft) ergebnis.append(el('p', probe.nicht_geprueft + ' weitere aus Zeitgründen nicht geprüft.', 'muted small'));
  });
  speichern.onclick = () => busy(speichern, async () => { const r = await api('vorlage_speichern', {vorlage: daten()}); renderInbox(r); message(r.message); });
  abbrechen.onclick = () => { panel.hidden = true; panel.replaceChildren(); };
  const waehlen = f => { wahl.feld = f; for (const [k, z] of Object.entries(zeilen)) z.classList.toggle('aktiv', k === f); };
  const naechstes = f => { const liste = Object.keys(felder); const i = liste.indexOf(f); for (const k of liste.slice(i + 1)) if (!eingabe[k].value) { waehlen(k); return; } };
  waehlen(vorlage ? 'number' : 'merkmal');
  raster.append(links, rechts);
  panel.append(raster);
  panel.scrollIntoView({behavior: 'smooth', block: 'start'});
}
function zeichnen(node, a, b) {
  node.style.left = Math.min(a.x, b.x) + 'px'; node.style.top = Math.min(a.y, b.y) + 'px';
  node.style.width = Math.abs(a.x - b.x) + 'px'; node.style.height = Math.abs(a.y - b.y) + 'px';
}
// Nicht erkannte Rechnung von Hand zuordnen: je Feld Bildausschnitte der Rechnung, Vorschläge und Eingabefelder.
async function openReview(id, panel) {
  const {review} = await api('inbox_review', {id});
  panel.replaceChildren();
  panel.append(el('p', 'Prüfen Sie die Werte neben den Ausschnitten, korrigieren Sie sie bei Bedarf und übernehmen Sie die Rechnung. Gelesen wurde per ' + review.source + '. Die PDF wird danach aus der Nachbearbeitung gelöscht.', 'muted small'));
  const chip = {gelesen: ['gelesen', 'review-ok'], unsicher: ['unsicher', 'review-warn'], fehlt: ['nicht gefunden', 'review-miss']};
  const inputs = {};
  for (const key of ['number', 'date', 'total', 'patient']) {
    const f = review.fields[key];
    const row = el('div', null, 'review-row');
    const left = el('div');
    const head = el('p', f.title + ' ', 'review-label');
    head.append(el('span', chip[f.status][0], 'review-chip ' + chip[f.status][1]));
    left.append(head);
    if (f.snippets.length) for (const src of f.snippets) left.append(el('img', null, 'review-snip', {src, alt: 'Ausschnitt der Rechnung: ' + f.title}));
    else left.append(el('p', 'Die Beschriftung wurde nicht gefunden. Bitte unten in der Seitenansicht nachsehen.', 'muted small'));
    const right = el('div');
    if (key === 'patient') {
      const [name = '', birth = ''] = (f.guess || '').split(' | ');
      inputs.name = el('input', null, null, {type: 'text', placeholder: 'Vorname Nachname', autocomplete: 'off', value: name.trim(), 'aria-label': 'Patientenname'});
      inputs.birth = el('input', null, null, {type: 'text', placeholder: 'TT.MM.JJJJ', autocomplete: 'off', value: birth.trim(), 'aria-label': 'Geburtsdatum'});
      right.append(inputs.name, inputs.birth);
    } else {
      inputs[key] = el('input', null, null, {type: 'text', autocomplete: 'off', value: f.guess || '', placeholder: {number: 'z. B. IG2026-309', date: 'TT.MM.JJJJ', total: 'z. B. 84,00'}[key], 'aria-label': f.title});
      right.append(inputs[key]);
      if (f.values.length > 1) {
        const picks = el('p', null, 'review-picks');
        for (const v of f.values) { const b = el('button', v, 'secondary review-pick', {type: 'button'}); b.onclick = () => { inputs[key].value = v; }; picks.append(b); }
        right.append(picks);
      }
    }
    row.append(left, right);
    panel.append(row);
  }
  const pages = el('details', null, 'review-pages');
  pages.append(el('summary', 'Ganze Rechnung ansehen (' + review.pages + ' Seite' + (review.pages > 1 ? 'n' : '') + ')'));
  let loaded = false;
  pages.addEventListener('toggle', async () => {
    if (!pages.open || loaded) return;
    loaded = true;
    for (let page = 1; page <= review.pages; page++) {
      try { const r = await api('inbox_review_page', {id, page}); pages.append(el('img', null, 'review-page', {src: r.image, alt: 'Seite ' + page + ' der Rechnung'})); }
      catch (error) { pages.append(el('p', error.message, 'muted small')); }
    }
  });
  const apply = el('button', 'Übernehmen und zuordnen', null, {type: 'button'});
  apply.onclick = () => busy(apply, async () => {
    const r = await api('inbox_review_apply', {id, number: inputs.number.value, date: inputs.date.value, total: inputs.total.value, name: inputs.name.value, birth: inputs.birth.value});
    renderInbox(r); message(r.message);
  });
  const drop = el('button', 'Verwerfen', 'secondary', {type: 'button'});
  drop.setAttribute('data-loeschen', 'Rechnung löschen?');
  drop.onclick = () => busy(drop, async () => { const r = await api('inbox_review_drop', {id}); renderInbox(r); message(r.message); });
  panel.append(pages, el('div', null, 'review-actions'));
  panel.lastChild.append(drop, apply);
}
async function loadInbox() {
  try { renderInbox(await api('inbox_overview')); }
  catch (error) { $('inbox-box').replaceChildren(el('p', error.message, 'muted')); }
}
if ($('inbox-load')) $('inbox-load').onclick = loadInbox;


// ---- Buchhaltung: Monatskacheln, DATEV-Datei und Lexware Office (Entwurf C mit Kacheln aus B) ----------------------
let buchJahr = 0, buchMonat = '', buchStand = null;
const euroText = c => (c / 100).toLocaleString('de-DE', {style: 'currency', currency: 'EUR'});
const BUCH_ZUSTAND = {leer: ['keine Zahlungen', ''], laeuft: ['läuft', ''], bereit: ['○ bereit', 'opt'], uebertragen: ['✓ übertragen', 'ok'], nachtrag: ['! Nachtrag', 'warn']};
const KONTEN = [['karte', 'Kartenzahlung (SumUp)'], ['bar', 'Barzahlung'], ['ueberweisung', 'Überweisung'], ['frei', 'Erlöse ohne Umsatzsteuer (Heilbehandlung)'], ['ust19', 'Erlöse mit 19 % Umsatzsteuer'], ['ust7', 'Erlöse mit 7 % Umsatzsteuer']];

/** Schalter (Bauteil der Basis) für ein Häkchenfeld; der Wert steht im versteckten Kästchen des Formulars. */
function buchSchalter(input, label) {
  input.hidden = true;
  const b = el('button', null, 'schalter' + (input.checked ? ' an' : ''), {type: 'button', role: 'switch', 'aria-checked': String(input.checked), 'aria-label': label});
  b.onclick = () => { input.checked = !input.checked; b.classList.toggle('an', input.checked); b.setAttribute('aria-checked', String(input.checked)); input.dispatchEvent(new Event('change', {bubbles: true})); };
  return b;
}
function buchFeld(form, section, key) {
  const f = section.fields.find(x => x.key === key); const id = 'f-buchhaltung-' + key;
  let input;
  if (f.type === 'bool') { input = el('input', null, null, {type: 'checkbox', id, name: key}); input.checked = !!f.value; }
  else if (f.type === 'choice') { input = el('select', null, null, {id, name: key}); for (const [v, t] of Object.entries(f.choices)) { const o = el('option', t, null, {value: v}); if (v === (f.value ?? '')) o.selected = true; input.append(o); } }
  else { input = el('input', null, null, {id, name: key, type: f.type === 'secret' ? 'password' : 'text', autocomplete: 'off', spellcheck: 'false'});
    if (f.type === 'secret') input.placeholder = f.value.set ? 'gespeichert – leer lassen zum Behalten' : 'noch nicht gesetzt'; else input.value = f.value ?? ''; }
  form.append(input.type === 'checkbox' ? input : document.createTextNode(''));
  return {f, input, id};
}
/** Zeile „Beschriftung + Hilfetext | Eingabe“ wie im Entwurf. */
function buchZeile(titel, hilfe, rechts) {
  const z = el('div', null, 'bh-zeile'), l = el('div');
  l.append(el('b', titel)); if (hilfe) l.append(el('small', hilfe));
  z.append(l, rechts); return z;
}
function renderBuchhaltung(section) {
  const card = el('section', null, 'card settings-card bh', {id: 's-buchhaltung', 'data-generated': '1'});
  const v = Object.fromEntries(section.fields.map(f => [f.key, f.value]));
  const kopf = el('div', null, 'bh-kopf'); kopf.append(el('h2', 'Buchhaltung'));
  kopf.append(el('span', v.datev || v.lexware ? 'eingeschaltet' : 'aus', 'tag ' + (v.datev || v.lexware ? 'ok' : '')));
  card.append(kopf, el('p', 'Bezahlte Rechnungen gehen ohne weiteren Klick an die Buchhaltung: als DATEV-Datei für die Steuerkanzlei (monatlich) und/oder sofort an Lexware Office. Stornos werden gegengebucht, offene Überweisungen kommen erst mit dem Zahlungseingang.', 'muted'));
  // Monatskacheln
  const kacheln = el('div', null, 'bh-uebersicht', {id: 'bh-uebersicht'});
  kacheln.append(el('p', 'Übertragungen werden geladen …', 'muted'));
  card.append(kacheln);

  const form = el('form', null, 'settings-form bh-form');
  const grid = el('div', null, 'bh-grid');
  // DATEV
  const d = el('div', null, 'bh-karte'), dk = el('div', null, 'bh-karte-kopf');
  const datev = buchFeld(form, section, 'datev');
  dk.append(el('h3', 'DATEV-Datei'), buchSchalter(datev.input, 'DATEV-Datei jeden Monat erstellen'));
  d.append(dk, el('p', 'Am 1. jedes Monats erstellt die Kasse die Datei für den Vormonat (Buchungsstapel im DATEV-Format, dazu die Belege als PDF). Die Steuerkanzlei liest sie in DATEV ein.', 'muted small'));
  const ziel = buchFeld(form, section, 'datev_ziel'), ordner = buchFeld(form, section, 'datev_ordner');
  d.append(buchZeile('Ablage', 'Netzwerkspeicher (Einrichtung → Verbindungen)', ziel.input), buchZeile('Unterordner', '{jahr} wird ersetzt', ordner.input));
  const berater = buchFeld(form, section, 'berater'), mandant = buchFeld(form, section, 'mandant');
  const nummern = el('span', null, 'bh-nummern'); berater.input.placeholder = 'Berater'; mandant.input.placeholder = 'Mandant'; berater.input.inputMode = mandant.input.inputMode = 'numeric'; nummern.append(berater.input, mandant.input);
  d.append(buchZeile('Beraternummer / Mandantennummer', 'Von der Steuerkanzlei', nummern));
  const rahmen = buchFeld(form, section, 'kontenrahmen');
  d.append(buchZeile('Kontenrahmen', 'Wie in der Steuerkanzlei', rahmen.input));
  d.append(el('p', '', 'muted small', {id: 'bh-datev-zuletzt'}));
  // Lexware Office
  const x = el('div', null, 'bh-karte'), xk = el('div', null, 'bh-karte-kopf');
  const lex = buchFeld(form, section, 'lexware');
  xk.append(el('h3', 'Lexware Office'), buchSchalter(lex.input, 'Zahlungen sofort an Lexware Office senden'));
  x.append(xk, el('p', 'Jede Zahlung wird innerhalb einer Minute als Beleg angelegt, ein Storno als Gutschrift. Den Abgleich mit dem Bankkonto macht Lexware Office.', 'muted small'));
  const key = buchFeld(form, section, 'lexware_key');
  x.append(buchZeile('API-Schlüssel', 'In Lexware Office: Einstellungen → Erweiterungen → Public API', key.input));
  const frei = buchFeld(form, section, 'lexware_frei'), ust = buchFeld(form, section, 'lexware_ust');
  const kat = (feld, titel) => { const sel = el('select', null, null, {name: feld.f.key, id: feld.id}); sel.append(el('option', feld.input.value ? 'gewählt (' + feld.input.value.slice(0, 8) + '…)' : '– bitte Kategorien laden –', null, {value: feld.input.value})); feld.input = sel; return buchZeile(titel, '', sel); };
  x.append(kat(frei, 'Kategorie: Erlöse ohne Umsatzsteuer'), kat(ust, 'Kategorie: Erlöse mit Umsatzsteuer (IGeL)'));
  const knoepfe = el('div', null, 'row-buttons');
  const laden = el('button', 'Kategorien laden', 'secondary', {type: 'button'}), pruefen = el('button', 'Verbindung prüfen', 'secondary', {type: 'button'});
  laden.onclick = () => busy(laden, async () => {
    const r = await api('buchhaltung_kategorien');
    for (const feld of [frei, ust]) {
      const alt = feld.input.value; feld.input.replaceChildren(el('option', '– bitte wählen –', null, {value: ''}));
      for (const k of r.kategorien) { const o = el('option', (k.gruppe ? k.gruppe + ': ' : '') + k.name, null, {value: k.id}); if (k.id === alt) o.selected = true; feld.input.append(o); }
    }
    message(r.kategorien.length + ' Kategorien geladen. Bitte wählen und speichern.');
  });
  pruefen.onclick = () => busy(pruefen, async () => { message((await api('test', {kind: 'lexware'})).message); });
  knoepfe.append(laden, pruefen); x.append(knoepfe, el('p', '', 'muted small', {id: 'bh-lexware-stand'}));
  grid.append(d, x); form.append(grid);
  // Konten
  form.append(el('h3', 'Konten'));
  const tabelle = el('div', null, 'bh-konten');
  const konten = {};
  for (const [k, t] of KONTEN) { const feld = buchFeld(form, section, 'konto_' + k); feld.input.inputMode = 'numeric'; konten[k] = feld.input; tabelle.append(buchZeile(t, '', feld.input)); }
  const vorschlag = () => { const vg = (buchStand && buchStand.vorgaben[rahmen.input.value]) || {}; for (const [k, input] of Object.entries(konten)) input.placeholder = vg[k] ? 'Vorschlag ' + vg[k] : ''; };
  rahmen.input.addEventListener('change', vorschlag); card._vorschlag = vorschlag;
  form.append(tabelle, el('p', 'Leere Felder nehmen den Vorschlag des Kontenrahmens. Bitte mit der Steuerkanzlei abstimmen.', 'muted small'));
  // Datenschutz
  form.append(el('h3', 'Datenschutz'));
  const namen = buchFeld(form, section, 'namen'), pdf = buchFeld(form, section, 'pdf');
  form.append(buchZeile('Patientenname im Buchungstext', 'Aus: nur Rechnungsnummer und Zahlungsart', buchSchalter(namen.input, 'Patientenname im Buchungstext')));
  form.append(buchZeile('Rechnungs-PDF mitschicken', 'Enthält Name, Anschrift und Leistungen (ärztliche Schweigepflicht: Vertrag zur Auftragsverarbeitung mit Lexware bzw. der Steuerkanzlei nötig)', buchSchalter(pdf.input, 'Rechnungs-PDF mitschicken')));
  const speichern = el('button', 'Speichern', 'primary', {type: 'submit'}); const leiste = el('div', null, 'row-buttons'); leiste.append(speichern); form.append(leiste);
  form.onsubmit = event => { event.preventDefault(); busy(speichern, async () => {
    const werte = {};
    for (const f of section.fields) { const i = form.elements[f.key]; if (i) werte[f.key] = f.type === 'bool' ? i.checked : i.value; }
    const result = await api('save', {section: 'buchhaltung', values: werte});
    render(result); location.hash = 's-buchhaltung'; gespeichert('buchhaltung', result.message);
  }); };
  card.append(form);
  buchLaden(buchJahr);
  return card;
}
async function buchLaden(jahr, monat) {
  try { buchStand = await api('buchhaltung', {jahr}); } catch (e) { const b = $('bh-uebersicht'); if (b) b.replaceChildren(el('p', e.message, 'inline-error')); return; }
  buchJahr = buchStand.jahr; if (monat) buchMonat = monat;
  buchZeichnen();
}
function buchZeichnen() {
  const box = $('bh-uebersicht'); if (!box || !buchStand) return;
  $('s-buchhaltung')._vorschlag?.();
  const s = buchStand; box.replaceChildren();
  const kopf = el('div', null, 'bh-zeile');
  const jahr = el('select', null, null, {'aria-label': 'Jahr'}); for (const j of s.jahre) { const o = el('option', String(j), null, {value: String(j)}); if (j === s.jahr) o.selected = true; jahr.append(o); }
  jahr.onchange = () => { buchMonat = ''; buchLaden(Number(jahr.value)); };
  const titel = el('div'); titel.append(el('b', 'Übertragungen ' + s.jahr), el('small', [s.datev ? 'DATEV-Datei' : '', s.lexware ? 'Lexware Office' : ''].filter(Boolean).join(' und ') || 'Buchhaltung ausgeschaltet – Dateien lassen sich trotzdem von Hand erstellen.'));
  kopf.append(titel, jahr); box.append(kopf);
  if (s.test) box.append(el('p', 'Testmodus: Testzahlungen erscheinen hier mit „TEST“ und gehen nie an Lexware Office.', 'notice'));
  const reihe = el('div', null, 'bh-monate');
  if (!buchMonat || !s.monate.some(m => m.monat === buchMonat)) buchMonat = (s.monate.slice().reverse().find(m => m.zustand === 'nachtrag' || m.zustand === 'bereit') || s.monate[s.monate.length - 1] || {}).monat || '';
  for (const m of s.monate) {
    const [text, cls] = BUCH_ZUSTAND[m.zustand];
    const k = el('button', null, 'bh-monat' + (m.monat === buchMonat ? ' aktiv' : '') + (m.zustand === 'leer' ? ' leer' : ''), {type: 'button', 'aria-pressed': String(m.monat === buchMonat)});
    k.append(el('b', m.label), el('span', m.zustand === 'nachtrag' ? '! ' + m.offen + ' nachzutragen' : text, 'tag ' + cls));
    if (s.lexware && m.lexware.fehler) k.append(el('span', '! Lexware', 'tag err'));
    if (m.lexware.pruefen) k.append(el('span', '? Lexware prüfen', 'tag err'));
    k.onclick = () => { buchMonat = m.monat; buchZeichnen(); };
    reihe.append(k);
  }
  box.append(reihe);
  const m = s.monate.find(x => x.monat === buchMonat);
  if (m) box.append(buchDetail(m));
  const dz = $('bh-datev-zuletzt'); if (dz) dz.textContent = s.datev_zuletzt ? 'Zuletzt: ' + when(s.datev_zuletzt.erstellt) + ' · ' + s.datev_zuletzt.monat + ', ' + s.datev_zuletzt.anzahl + ' Buchungen' : '';
  const ls = $('bh-lexware-stand'); if (ls) ls.textContent = s.lexware ? 'Warteschlange: ' + s.lexware_stand.offen + ' offen' + (s.lexware_stand.fehler ? ', ' + s.lexware_stand.fehler + ' mit Fehler' : '') + (s.lexware_stand.pruefen ? ', ' + s.lexware_stand.pruefen + ' bitte prüfen' : '') + (s.lexware_stand.zuletzt ? ' · zuletzt gesendet ' + when(s.lexware_stand.zuletzt) : '') : '';
}
function buchDetail(m) {
  const box = el('div', null, 'bh-detail');
  const kopf = el('div', null, 'bh-zahlen');
  for (const [z, t] of [[String(m.anzahl), 'Buchungen'], [euroText(m.summe), 'Summe (nach Storno)'], [String(m.offen), 'noch nicht in einer DATEV-Datei']]) { const k = el('div'); k.append(el('b', z), el('small', t)); kopf.append(k); }
  box.append(el('h3', m.label), kopf);
  if (m.zustand === 'nachtrag') box.append(el('p', 'Nach der letzten DATEV-Datei kamen ' + m.offen + ' Buchungen für diesen Monat dazu (z. B. eine spät bestätigte Überweisung). Sie kommen als eigene Nachtrags-Datei, nie doppelt.', 'notice error'));
  if (m.zustand === 'laeuft') box.append(el('p', 'Der Monat läuft noch. Die Datei entsteht am 1. des nächsten Monats von selbst (wenn eingeschaltet); was danach dazukommt, folgt als Nachtrag.', 'muted small'));
  const tools = el('div', null, 'row-buttons');
  if (m.offen) {
    const b = el('button', m.zustand === 'nachtrag' ? 'Nachtrag jetzt erstellen' : 'DATEV-Datei jetzt erstellen', 'primary', {type: 'button'});
    b.onclick = () => busy(b, async () => { const r = await api('buchhaltung_erzeugen', {monat: m.monat}); buchStand = r; buchZeichnen(); message(r.message); if (r.stapel) location.href = BASE + 'buchhaltung-datei.php?stapel=' + r.stapel; });
    tools.append(b);
  }
  if (buchStand.lexware && m.lexware.fehler) {
    const b = el('button', 'Fehlgeschlagene erneut an Lexware Office senden', 'secondary', {type: 'button'});
    b.onclick = () => busy(b, async () => { const r = await api('buchhaltung_erneut', {monat: m.monat}); buchStand = r; buchZeichnen(); message(r.message); });
    tools.append(b);
  }
  if (tools.children.length) box.append(tools);
  // Übertragungen mit unklarem Ausgang: nie von selbst wiederholt (sonst womöglich doppelter Beleg). Erst in Lexware Office nachsehen.
  if (m.lexware.unklar.length) {
    box.append(el('p', 'Bei ' + (m.lexware.unklar.length === 1 ? 'dieser Übertragung' : 'diesen Übertragungen') + ' an Lexware Office kam keine klare Antwort. Bitte in Lexware Office nach der Belegnummer suchen und hier angeben, ob der Beleg dort ist.', 'notice error'));
    const liste = el('ul', null, 'bh-stapel');
    for (const u of m.lexware.unklar) {
      const li = el('li'), info = el('div'), knoepfe = el('div', null, 'row-buttons');
      info.append(el('b', (u.storno ? 'Gutschrift ' : 'Beleg ') + u.nummer), el('small', u.datum.split('-').reverse().join('.') + ' · ' + euroText(u.summe) + ' · ' + u.text));
      const da = el('button', 'In Lexware Office vorhanden', 'secondary', {type: 'button'});
      const neu = el('button', 'Nicht vorhanden – erneut senden', 'secondary', {type: 'button', 'data-frage': 'Sicher nicht in Lexware Office vorhanden? Sonst entsteht der Beleg doppelt.'});
      const erledigen = (knopf, vorhanden) => busy(knopf, async () => { const r = await api('buchhaltung_unklar', {posten: u.posten, vorhanden}); buchStand = r; buchZeichnen(); message(r.message); });
      da.onclick = () => erledigen(da, true); neu.onclick = () => erledigen(neu, false);
      knoepfe.append(da, neu); li.append(info, knoepfe); liste.append(li);
    }
    box.append(liste);
  }
  if (buchStand.lexware) box.append(el('p', 'Lexware Office: ' + m.lexware.ok + ' übertragen, ' + m.lexware.offen + ' wartend' + (m.lexware.fehler ? ', ' + m.lexware.fehler + ' mit Fehler (' + m.lexware.text + ')' : '') + (m.lexware.pruefen ? ', ' + m.lexware.pruefen + ' bitte prüfen' : ''), m.lexware.fehler || m.lexware.pruefen ? 'inline-error' : 'muted small'));
  if (m.stapel.length) {
    const liste = el('ul', null, 'bh-stapel');
    for (const st of m.stapel.slice().reverse()) {
      const li = el('li'), info = el('div');
      info.append(el('b', (st.art === 'auto' ? 'Automatisch' : 'Von Hand') + ' am ' + when(st.erstellt)), el('small', st.anzahl + ' Buchungen · ' + euroText(st.summe) + (st.ablage === 'ok' ? ' · abgelegt: ' + st.ablage_text : st.ablage === 'fehler' ? ' · Ablage fehlgeschlagen: ' + st.ablage_text : '')));
      const a = el('a', 'Herunterladen', 'button secondary mit-icon', {href: BASE + 'buchhaltung-datei.php?stapel=' + st.id}); a.prepend(sym('export'));
      li.append(info, a); liste.append(li);
    }
    box.append(liste);
  }
  return box;
}
