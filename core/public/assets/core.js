// Praxisherz, Basis: Passkeys (WebAuthn) und Drucken. Keine Fremdbibliotheken, kein Inline-Skript.
'use strict';
(function () {
  const b64 = (buf) => btoa(String.fromCharCode(...new Uint8Array(buf))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  const bin = (s) => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((s.length + 3) % 4)), (c) => c.charCodeAt(0));

  async function post(url, data, csrf) {
    const body = new FormData();
    if (data !== undefined) body.append('json', JSON.stringify(data));
    const headers = { Accept: 'application/json' };
    if (csrf) headers['X-Praxisherz-Csrf'] = csrf;
    const res = await fetch(url, { method: 'POST', body, headers, credentials: 'same-origin' });
    const json = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(json.error || 'Fehler ' + res.status);
    return json;
  }

  function credentialJson(c) {
    const r = c.response;
    const out = { id: c.id, type: c.type, response: { clientDataJSON: b64(r.clientDataJSON) } };
    if (r.attestationObject) out.response.attestationObject = b64(r.attestationObject);
    if (r.authenticatorData) {
      out.response.authenticatorData = b64(r.authenticatorData);
      out.response.signature = b64(r.signature);
      out.response.userHandle = r.userHandle ? b64(r.userHandle) : null;
    }
    return out;
  }

  function requestOptions(o) {
    return { ...o, challenge: bin(o.challenge), allowCredentials: (o.allowCredentials || []).map((c) => ({ ...c, id: bin(c.id) })) };
  }

  function wire(box, run) {
    const button = box.querySelector('button');
    const error = box.querySelector('.error');
    if (!window.PublicKeyCredential) {
      error.textContent = 'Dieser Browser unterstützt keine Passkeys.';
      error.hidden = false;
      button.disabled = true;
      return;
    }
    button.addEventListener('click', async () => {
      error.hidden = true;
      button.disabled = true;
      try {
        const result = await run();
        if (result && result.weiter) location.assign(result.weiter);
      } catch (e) {
        error.textContent = e.name === 'NotAllowedError' ? 'Abgebrochen oder Zeit abgelaufen.' : e.message;
        error.hidden = false;
      } finally {
        button.disabled = false;
      }
    });
  }

  document.querySelectorAll('[data-passkey-login]').forEach((box) => wire(box, async () => {
    const options = await post('/anmelden/passkey/optionen');
    const c = await navigator.credentials.get({ publicKey: requestOptions(options) });
    const remember = document.querySelector('input[name="remember"]');
    return post('/anmelden/passkey', { ...credentialJson(c), weiter: box.dataset.next || '/', remember: !!(remember && remember.checked) });
  }));

  document.querySelectorAll('[data-passkey-confirm]').forEach((box) => wire(box, async () => {
    const options = await post('/bestaetigen/passkey/optionen', undefined, box.dataset.csrf);
    const c = await navigator.credentials.get({ publicKey: requestOptions(options) });
    return post('/bestaetigen/passkey', { ...credentialJson(c), weiter: box.dataset.next || '/' }, box.dataset.csrf);
  }));

  document.querySelectorAll('[data-passkey-register]').forEach((box) => wire(box, async () => {
    const o = await post('/konto/passkey/optionen', undefined, box.dataset.csrf);
    const options = { ...o, challenge: bin(o.challenge), user: { ...o.user, id: bin(o.user.id) },
      excludeCredentials: (o.excludeCredentials || []).map((c) => ({ ...c, id: bin(c.id) })) };
    const c = await navigator.credentials.create({ publicKey: options });
    const label = box.querySelector('input[name="label"]');
    return post('/konto/passkey', { ...credentialJson(c), label: label ? label.value : '' }, box.dataset.csrf);
  }));

  document.querySelectorAll('[data-print]').forEach((b) => b.addEventListener('click', () => window.print()));

  // Zurück an dieselbe Stelle (Meldung des Nutzers 21.12.2026): Nach dem Absenden eines Formulars baut der Server die Seite neu auf, der
  // Browser stand danach ganz oben. Beim Absenden merkt sich der Tab die Stelle (nur Kennung des Formulars, Höhe, aufgeklappte Bereiche –
  // keine Eingaben), danach steht derselbe Knopf wieder an derselben Stelle im Bild und die Meldung direkt darunter. Das gilt auch, wenn
  // dazwischen Passwort und Code verlangt wurden (/bestaetigen): Dann bleibt der Merker bis zur Rückkehr liegen.
  let zurueckVonBestaetigen = false;
  (function stelleHalten() {
    const KEY = 'praxisherz.stelle';
    const FELDER = ['aktion', 'action', 'id', 'nummer', 'modul', 'punkt', 'art'];
    const BLOCK = '[data-meldung-hier], .mod-card, .box, .vp-karte, section.card, .fold-body';
    const pfad = location.pathname;
    const kennung = (form) => FELDER.map((n) => { const f = form.querySelector('input[type=hidden][name="' + n + '"]'); return f ? n + '=' + String(f.value).slice(0, 80) : ''; }).join('|');
    const titel = (d) => { const z = d.querySelector(':scope > summary'); return d.id || (z ? z.textContent.trim().slice(0, 60) : ''); };
    const oben = (el) => el.getBoundingClientRect().top;
    const speichern = (m) => { try { sessionStorage.setItem(KEY, JSON.stringify(m)); } catch (err) { /* ohne sessionStorage wie früher */ } };
    const merken = (form, knopf) => {
      const el = knopf && knopf.getClientRects && knopf.getClientRects().length ? knopf : form;
      const offen = [];
      for (let d = form.closest('details'); d; d = d.parentElement && d.parentElement.closest('details')) if (d.open && titel(d) !== '') offen.push(titel(d));      // ein Menü nur mit Symbol bleibt nach der Wahl zu
      const anker = form.closest('main [id]');
      speichern({ pfad: pfad, suche: location.search, hash: location.hash, zeit: Date.now(), y: window.scrollY, versatz: oben(el), knopf: el === knopf ? (knopf.textContent || '').trim().slice(0, 60) : '',
        action: form.getAttribute('action') || '', index: Array.prototype.indexOf.call(document.forms, form), kennung: kennung(form), anker: anker ? anker.id : '', offen: offen });
    };
    let alt = null;
    try { alt = JSON.parse(sessionStorage.getItem(KEY) || 'null'); } catch (err) { /* unlesbar = keiner */ }
    if (pfad === '/bestaetigen') {
      // Seite „Bestätigen“: Merker der Ausgangsseite behalten (höchstens 10 Minuten)
      if (alt && Date.now() - alt.zeit < 600000) speichern(Object.assign(alt, { bestaetigt: true }));
      return;
    }
    try { sessionStorage.removeItem(KEY); } catch (err) { /* nichts zu tun */ }
    // Manche Seiten zeigen den Fehler unter der Adresse des Formulars statt unter der Ausgangsseite
    if (alt && ((alt.pfad !== pfad && String(alt.action).split(/[?#]/)[0] !== pfad) || Date.now() - alt.zeit > (alt.bestaetigt ? 600000 : 60000))) alt = null;
    zurueckVonBestaetigen = !!(alt && alt.bestaetigt);
    if (!/^\/(anmelden|einrichten|passwort)/.test(pfad)) {
      document.addEventListener('submit', (e) => {
        const form = e.target;
        if (form instanceof HTMLFormElement && (form.getAttribute('method') || '').toLowerCase() === 'post' && !form.target) merken(form, e.submitter);
      }, true);
    }
    // Für Seiten, die ohne Formular speichern (Kasse): vor dem Sprung zu /bestaetigen aufrufen
    window.Praxisherz = window.Praxisherz || {};
    window.Praxisherz.stelleMerken = () => speichern({ pfad: pfad, suche: location.search, hash: location.hash, zeit: Date.now(), y: window.scrollY, versatz: 0, knopf: '', action: '', index: -1, kennung: '-', anker: '', offen: [] });
    if (!alt) return;

    const finden = () => {
      const f = Array.prototype.slice.call(document.forms);
      const gleich = f.filter((x) => kennung(x) === alt.kennung && alt.kennung.replace(/\|/g, '') !== '');
      const amPlatz = document.forms[alt.index];
      if (gleich.length) return gleich.indexOf(amPlatz) !== -1 ? amPlatz : gleich[0];
      if (amPlatz && kennung(amPlatz) === alt.kennung && (amPlatz.getAttribute('action') || '') === alt.action) return amPlatz;
      return null;
    };
    const knopfIn = (form) => alt.knopf === '' ? form : Array.prototype.find.call(form.elements, (x) => x.tagName === 'BUTTON' && (x.textContent || '').trim().slice(0, 60) === alt.knopf) || form;
    const rollen = (dy) => window.scrollTo({ top: Math.max(0, window.scrollY + dy), behavior: 'instant' });
    let bewegt = false;
    ['wheel', 'touchstart', 'keydown', 'mousedown'].forEach((n) => window.addEventListener(n, () => { bewegt = true; }, { capture: true, passive: true, once: true }));
    const start = () => {
      let form = finden();
      let anker = alt.anker ? document.getElementById(alt.anker) : null;
      // data-wandert = Einträge wechseln beim Abhaken den Abschnitt (Einrichtung: „Noch nötig“ → „Erledigt“): hier bleiben, nicht hinterherspringen
      if (anker && anker.hasAttribute('data-wandert') && !(form && anker.contains(form))) form = anker = null;
      const meldung = document.querySelector('main > p.notice[role=status], main > p.error, main > div > p.notice[role=status], main > div > p.error[role=alert]');
      const gilt = meldung && !meldung.closest('.working') ? meldung : null;
      const kasten = gilt ? null : document.querySelector('main div.notice[role=status]');
      // Der Server zeigt auf eine andere Stelle (#anker) oder andere Auswahl: nicht dazwischengehen
      // data-stelle-neu = die Seite zeigt jetzt etwas anderes (z. B. den nächsten Vorgang): dort anfangen statt an der alten Stelle
      const neueStelle = document.querySelector('main [data-stelle-neu]');
      const eigenesZiel = !!neueStelle || (location.hash !== '' && location.hash !== alt.hash);
      const platz = form || anker;
      document.querySelectorAll('main details').forEach((d) => { if (!d.open && alt.offen.indexOf(titel(d)) !== -1 && (!platz || d.contains(platz))) d.open = true; });
      if (platz) for (let e = platz; e; e = e.parentElement) if (e.einstWaehlen && e.hidden) e.einstWaehlen();
      if (alt.bestaetigt && form && !gilt && location.search === alt.suche) {
        const p = document.createElement('p');
        p.className = 'notice nahe';
        p.setAttribute('role', 'status');
        p.textContent = alt.knopf ? 'Bestätigt. Bitte noch einmal auf „' + alt.knopf + '“ klicken.' : 'Bestätigt. Bitte noch einmal absenden.';
        form.insertAdjacentElement('afterend', p);
      }
      if (gilt && platz) {
        const block = platz.closest(BLOCK) || platz;   // data-meldung-hier = Meldung ans Ende dieses Kastens
        for (let d = block.closest('details'); d; d = d.parentElement && d.parentElement.closest('details')) d.open = true;
        gilt.classList.add('nahe');
        gilt.classList.remove('schwebt');
        block.insertAdjacentElement(block.matches('.fold-body, section.card, [data-meldung-hier]') ? 'beforeend' : (form ? 'afterend' : 'beforeend'), gilt);
      }
      const halten = () => {
        if (bewegt || eigenesZiel) return;
        if (form && form.getClientRects().length) rollen(oben(knopfIn(form)) - alt.versatz);
        else if (location.search === alt.suche) rollen(alt.y - window.scrollY);
        if (gilt && platz) gilt.scrollIntoView({ block: 'nearest', behavior: 'instant' });
      };
      halten();
      if (neueStelle && !bewegt) neueStelle.scrollIntoView({ block: 'nearest', behavior: 'instant' });
      // Kein Platz am Knopf (Eintrag gelöscht, Meldung in eigenem Kasten): Die Seite bleibt stehen, die Meldung schwebt kurz unten im Bild.
      const lose = gilt && !platz ? gilt : kasten;
      if (lose && !bewegt && !eigenesZiel && window.scrollY > 0 && lose.getBoundingClientRect().bottom < 0) {
        lose.classList.add('schwebt');
        setTimeout(() => lose.classList.remove('schwebt'), lose.classList.contains('error') || lose.querySelector('button, a') ? 20000 : 8000);
      }
      // Seiten, die sich erst im Browser aufbauen oder Bilder nachladen: kurz nachführen, bis jemand selbst rollt
      let mal = 0;
      const uhr = setInterval(() => { if (bewegt || ++mal > 12) clearInterval(uhr); else halten(); }, 120);
    };
    if (document.readyState === 'complete') start(); else document.addEventListener('DOMContentLoaded', start);
  })();

  // Eingaben behalten (Wunsch des Nutzers 19.12.2026): Lehnt der Server ein Formular mit einer Fehlermeldung ab, baut er die Seite neu
  // auf und die getippten Werte wären weg. Vor dem Absenden merkt sich der Tab die Eingaben (nie Passwörter, Schlüssel, Codes, Dateien
  // oder versteckte Felder außer data-stand), nach dem Laden trägt er sie wieder ein – nur wenn die Seite eine Fehlermeldung und keine Erfolgsmeldung zeigt.
  (function eingabenBehalten() {
    const KEY = 'praxisherz.eingaben';
    const GEHEIM = /pass|pw|schluessel|schlüssel|secret|geheim|key|token|code|pin|otp|csrf/i;
    const felder = (form) => Array.prototype.filter.call(form.elements, (el) => {
      if (!el.name || el.disabled || el.readOnly || el.hasAttribute('data-nicht-merken')) return false;
      if (el.tagName === 'TEXTAREA' || el.tagName === 'SELECT') return !GEHEIM.test(el.name);
      if (el.tagName !== 'INPUT') return false;
      const t = (el.type || 'text').toLowerCase();
      if (t === 'hidden' && el.hasAttribute('data-stand')) return true;   // Prüfsumme der gezeigten Fassung gehört zu den Eingaben: Mit der neuen Fassung überschriebe ein zweiter Klick sie ungesehen
      if (['password', 'hidden', 'file', 'submit', 'button', 'image', 'reset'].indexOf(t) !== -1) return false;
      return !GEHEIM.test(el.name) && !/password|one-time-code/.test(el.getAttribute('autocomplete') || '');
    });
    const kennung = (form) => {
      const teil = (n) => { const f = form.querySelector('input[type=hidden][name=' + n + ']:not([data-wechselt])'); return f ? f.value : ''; };
      return (form.getAttribute('action') || '') + '|' + ['aktion', 'id', 'nummer', 'modul', 'punkt', 'fuer'].map(teil).join('|');   // mehrere gleiche Formulare auseinanderhalten (fuer = für welchen Patienten: nach einem Wechsel gelten die Eingaben nicht mehr); data-wechselt = füllt erst ein Skript (gewählter Patient)
    };
    document.addEventListener('submit', (e) => {
      const form = e.target;
      if (!(form instanceof HTMLFormElement) || (form.method || '').toLowerCase() !== 'post' || form.hasAttribute('data-nicht-merken')) return;
      if (/^\/(anmelden|einrichten|passwort|bestaetigen)/.test(location.pathname)) return;
      try {
        const zahl = {};
        const werte = felder(form).map((el) => {
          const n = zahl[el.name] = (zahl[el.name] || 0) + 1;
          if (el.type === 'checkbox' || el.type === 'radio') return [el.name, n, 'c', el.checked, el.value];
          if (el.tagName === 'SELECT' && el.multiple) return [el.name, n, 'm', Array.prototype.filter.call(el.options, (o) => o.selected).map((o) => o.value)];
          return [el.name, n, 'v', String(el.value).slice(0, 20000)];
        });
        if (!werte.length || JSON.stringify(werte).length > 200000) { sessionStorage.removeItem(KEY); return; }
        sessionStorage.setItem(KEY, JSON.stringify({ k: kennung(form), at: Date.now(), werte: werte }));
      } catch (err) { /* ohne sessionStorage bleibt es beim alten Verhalten */ }
    }, true);
    const start = () => {
      let alt = null;
      if (location.pathname === '/bestaetigen') return;   // dazwischen Passwort und Code verlangt: Eingaben bis zur Rückkehr behalten
      try { alt = JSON.parse(sessionStorage.getItem(KEY) || 'null'); sessionStorage.removeItem(KEY); } catch (err) { return; }
      if (!alt || Date.now() - alt.at > (zurueckVonBestaetigen ? 600000 : 60000) || !Array.isArray(alt.werte)) return;
      if (!zurueckVonBestaetigen) if (!document.querySelector('p.error:not([hidden]), div.error:not([hidden])') || document.querySelector('main p.notice[role=status]:not(.err), main div.notice[role=status]:not(.err)')) return;
      const form = Array.prototype.find.call(document.forms, (f) => kennung(f) === alt.k);
      if (!form) return;
      const zahl = {};
      const da = {};
      felder(form).forEach((el) => { const n = zahl[el.name] = (zahl[el.name] || 0) + 1; da[el.name + '#' + n] = el; });
      // Felder, die beim Ändern von selbst absenden, dürfen das hier nicht tun (sonst: Fehler → eintragen → absenden → Fehler …).
      form.submit = function () {};
      form.requestSubmit = function () {};
      const halt = (ev) => { ev.preventDefault(); ev.stopImmediatePropagation(); };
      form.addEventListener('submit', halt, true);
      alt.werte.forEach((w) => {
        const el = da[w[0] + '#' + w[1]];
        if (!el) return;
        let neu = false;
        if (w[2] === 'c') { if ((el.type === 'checkbox' || el.type === 'radio') && el.value === w[4] && el.checked !== !!w[3]) { el.checked = !!w[3]; neu = true; } }
        else if (w[2] === 'm') { if (el.tagName === 'SELECT') Array.prototype.forEach.call(el.options, (o) => { const an = w[3].indexOf(o.value) !== -1; if (o.selected !== an) { o.selected = an; neu = true; } }); }
        else if (el.type !== 'checkbox' && el.type !== 'radio' && el.value !== w[3]) { el.value = w[3]; neu = el.value === w[3]; }
        // data-wieder: Skripte der Module laufen erst danach und erkennen daran, dass dieser Wert von der Person stammt und kein vorbelegter ist
        if (neu) { el.setAttribute('data-wieder', ''); el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); }
      });
      form.removeEventListener('submit', halt, true);
      delete form.submit;
      delete form.requestSubmit;
      const zu = form.closest('details');
      if (zu) zu.open = true;
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
  })();

  // Arbeitsplatz-Starter (T2med → Modul): Der Starter öffnet https://<server>/#launch=<einmaliger Code>[&m=<Modul>].
  // Ohne Anmeldung den Code bis nach der Anmeldung im Tab merken, danach an das Modul weitergeben
  // (data-starter-map: Modul → Pfad).
  (function starter() {
    let karte = {};
    try { karte = JSON.parse((document.body && document.body.dataset.starterMap) || '{}') || {}; } catch (e) { karte = {}; }
    if (!Object.keys(karte).length) return;
    const gueltig = h => /^#launch=[0-9a-f]{64}&m=[a-z][a-z0-9-]{1,28}$/.test(h);
    let hash = gueltig(location.hash) ? location.hash : '';
    // Seite, die den Aufruf ablehnt (z. B. kein Zugang zum Modul): Code verwerfen, sonst führte der nächste Klick doch noch dorthin.
    if (document.querySelector('[data-launch-ende]')) { if (hash) history.replaceState(null, '', location.pathname + location.search); try { sessionStorage.removeItem('praxisherz-launch'); } catch (e) { /* ohne sessionStorage */ } return; }
    if (hash) history.replaceState(null, '', location.pathname + location.search);
    const login = location.pathname === '/anmelden' || location.pathname.startsWith('/anmelden/') || location.pathname === '/konto/otp';
    try {
      if (login) { if (hash) sessionStorage.setItem('praxisherz-launch', hash); return; }
      hash = hash || sessionStorage.getItem('praxisherz-launch') || '';
      sessionStorage.removeItem('praxisherz-launch');
    } catch (e) { /* ohne sessionStorage: nur direkte Weitergabe */ }
    if (!gueltig(hash)) return;
    const teile = hash.split('&m=');
    const ziel = Object.prototype.hasOwnProperty.call(karte, teile[1]) ? karte[teile[1]] : '';
    if (ziel) location.replace(ziel + '/' + teile[0]);
  })();
})();

// Verbindungen: Felder je nach Art (SMB/SFTP) ein- und ausblenden.
document.addEventListener('DOMContentLoaded', function () {
  const form = document.getElementById('ziel-form');
  if (!form) return;
  const art = form.elements.art;
  const update = () => form.querySelectorAll('[data-nur]').forEach((el) => { el.hidden = el.dataset.nur !== art.value; });
  art.addEventListener('change', update);
  update();
});

// Rechte-Matrix: Rollen wählen, Häkchen folgen der Rolle; einzeln geänderte Rechte bleiben gelb markiert.
document.addEventListener('DOMContentLoaded', function () {
  const rows = document.querySelectorAll('tr.recht[data-grants]');
  if (!rows.length) return;
  const roles = () => Array.from(document.querySelectorAll('input[data-rolle]:checked')).map((i) => i.value);
  const base = (row) => { const g = row.dataset.grants ? row.dataset.grants.split('|') : []; return roles().some((r) => g.includes(r)); };
  const mark = (row) => row.classList.toggle('abw', row.querySelector('input[data-erg]').checked !== base(row));
  const columns = () => document.querySelectorAll('.gcol').forEach((c) => c.classList.toggle('aktiv', roles().includes(c.dataset.gcol)));
  document.querySelectorAll('input[data-rolle]').forEach((i) => i.addEventListener('change', () => {
    const before = new Map();
    rows.forEach((row) => before.set(row, row.classList.contains('abw')));
    columns();
    rows.forEach((row) => { if (!before.get(row)) row.querySelector('input[data-erg]').checked = base(row); mark(row); });
  }));
  rows.forEach((row) => row.querySelector('input[data-erg]').addEventListener('change', () => mark(row)));
  const reset = document.querySelector('[data-reset]');
  if (reset) reset.addEventListener('click', () => rows.forEach((row) => { row.querySelector('input[data-erg]').checked = base(row); mark(row); }));
  columns();
});

// Adresse in die Zwischenablage (Knopf mit data-copy) und Schalter, die sofort speichern (Formular mit data-auto).
document.addEventListener('click', function (e) {
  const b = e.target.closest('[data-copy]');
  if (!b) return;
  // Zwischenablage des Browsers; lehnt er ab (kein https, keine Erlaubnis), Ersatzweg über ein verstecktes Feld. Klappt beides nicht,
  // sagt der Knopf das, statt still nichts zu tun (Meldung des Nutzers 21.12.2026: Webmenü-Passwort der Telefone).
  const text = b.dataset.copy, wo = b.querySelector('[data-copy-text]') || b, alt = wo.textContent;          // Knopf mit Symbol: nur das Wort tauschen
  const zeigen = (wort) => { wo.textContent = wort; setTimeout(() => { wo.textContent = alt; }, 1800); };
  const ersatz = () => {
    const feld = document.createElement('textarea');
    feld.value = text; feld.setAttribute('readonly', ''); feld.className = 'kopier-feld';
    document.body.appendChild(feld); feld.select();
    let ok = false;
    try { ok = document.execCommand('copy'); } catch (_) { ok = false; }
    feld.remove();
    zeigen(ok ? 'Kopiert' : 'Kopieren nicht möglich');
  };
  if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(text).then(() => zeigen('Kopiert'), ersatz);
  else ersatz();
});
document.addEventListener('change', function (e) {
  const f = e.target.closest('form[data-auto]');
  if (f) f.requestSubmit();
});

// Hilfetexte werden nie abgeschnitten (Wunsch des Nutzers 21.12.2026): alle drei Arten – „?“-Knopf (.hilfe-knopf mit data-hilfe), .hilfe mit
// data-tip und .tip mit .tip-box – zeigt eine einzige Sprechblase über allem (popover, oberste Ebene). Sie liegt nie in einem Kasten mit
// verstecktem Rand, weicht am Bildschirmrand aus, klappt bei Bedarf nach oben und rollt bei sehr langem Text in sich.
// Dieser Block steht gleichlautend in core.js und in modules/kasse/public/assets/tipfit.js (Kasse im iframe ohne core.js; Test vergleicht).
(function () {
  if (window.phTips) return;
  window.phTips = true;
  document.documentElement.classList.add('ph-tips');
  const RAND = 10;
  let blase = null, anker = null, fest = false, uhr = 0;
  const art = (el) => el && el.closest ? el.closest('.hilfe-knopf[data-hilfe], .hilfe[data-tip], .tip') : null;
  const zu = () => {
    clearTimeout(uhr);
    if (anker && anker.matches('.hilfe-knopf')) anker.setAttribute('aria-expanded', 'false');
    if (blase) blase.remove();
    blase = null; anker = null; fest = false;
  };
  const legen = () => {
    if (!blase) return;
    const vw = document.documentElement.clientWidth, vh = window.innerHeight, a = anker.getBoundingClientRect();
    if (!anker.isConnected || a.width === 0 || a.bottom < 0 || a.top > vh) { zu(); return; }
    const unten = vh - a.bottom - 8 - RAND, oben = a.top - 8 - RAND;
    blase.style.maxHeight = 'none';
    const hoch = blase.offsetHeight, nachOben = hoch > unten && oben > unten;
    blase.style.maxHeight = Math.max(60, nachOben ? oben : unten) + 'px';
    blase.style.left = Math.round(Math.max(RAND, Math.min(a.left + a.width / 2 - blase.offsetWidth / 2, vw - blase.offsetWidth - RAND))) + 'px';
    blase.style.top = Math.round(nachOben ? a.top - 8 - blase.offsetHeight : a.bottom + 8) + 'px';
  };
  const auf = (el, bleibt) => {
    if (anker === el && blase) { fest = fest || bleibt; return; }
    zu();
    blase = document.createElement('div');
    blase.className = 'ph-blase'; blase.setAttribute('role', 'note');
    const kasten = el.classList.contains('tip') ? el.querySelector('.tip-box') : null;
    if (kasten) Array.prototype.forEach.call(kasten.childNodes, (n) => blase.appendChild(n.cloneNode(true)));
    else blase.textContent = el.getAttribute('data-hilfe') || el.getAttribute('data-tip') || '';
    if (!blase.textContent.trim()) { blase = null; return; }
    anker = el; fest = !!bleibt;
    (el.closest('dialog[open]') || document.body).appendChild(blase);
    if (blase.showPopover) { blase.setAttribute('popover', 'manual'); try { blase.showPopover(); } catch (e) { /* dann als festes Feld über der Seite */ } }
    blase.addEventListener('mouseenter', () => clearTimeout(uhr));
    blase.addEventListener('mouseleave', spaeter);
    if (el.matches('.hilfe-knopf')) el.setAttribute('aria-expanded', 'true');
    legen();
  };
  function spaeter() { clearTimeout(uhr); uhr = setTimeout(() => { if (!fest) zu(); }, 180); }
  document.addEventListener('mouseover', (e) => { const t = art(e.target); if (t && !t.matches('.hilfe-knopf') && !fest) { clearTimeout(uhr); auf(t, false); } });
  document.addEventListener('mouseout', (e) => { if (blase && !fest && art(e.target) === anker) spaeter(); });
  document.addEventListener('focusin', (e) => { const t = art(e.target); if (t && !t.matches('.hilfe-knopf') && !fest) auf(t, false); });
  document.addEventListener('focusout', (e) => { if (blase && !fest && art(e.target) === anker) spaeter(); });
  document.addEventListener('click', (e) => {
    if (blase && blase.contains(e.target)) return;
    const t = art(e.target);
    if (!t) { zu(); return; }
    e.preventDefault();
    if (t.matches('.hilfe-knopf')) e.stopPropagation();
    if (anker === t && fest) zu(); else auf(t, true);
  }, true);
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') zu(); });
  window.addEventListener('scroll', (e) => { if (blase && e.target !== blase) legen(); }, true);
  window.addEventListener('resize', legen);
})();

// Seitenleiste: „Praxis“ einklappen und die Einträge jeder Gruppe per Ziehen sortieren (oder Alt + Pfeil nach oben/unten).
// Beides wird im Browser gemerkt (localStorage, je Browser); die Gruppe mit der aktuellen Seite bleibt offen.
(function () {
  'use strict';
  var ZU = 'praxisherz.menu.zu';
  function lies(k) { try { var v = JSON.parse(localStorage.getItem(k) || 'null'); return Array.isArray(v) ? v : []; } catch (e) { return []; } }
  function merke(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* Speicher gesperrt: Einstellung gilt nur für diese Seite */ } }
  var gruppen = [].slice.call(document.querySelectorAll('nav.menu [data-menu]'));
  var schmal = window.matchMedia && window.matchMedia('(max-width: 760px)').matches;   // dort sind die Überschriften ausgeblendet: nichts einklappen
  var bereit = false;

  // Jede Gruppe (Anwendungen, Praxis, Abschnitte der Einrichtung) ist für sich sortierbar; die Reihenfolge wird je Gruppe gemerkt.
  function sortierbar(gruppe) {
    var name = gruppe.getAttribute('data-menu') || ('teil.' + gruppe.getAttribute('data-menu-teil'));
    var REIHE = name === 'anwendungen' ? 'praxisherz.menu.apps' : 'praxisherz.menu.reihe.' + name;
    function zeilen() { return [].slice.call(gruppe.querySelectorAll(':scope > .menu-app')); }
    if (!zeilen().length) return;
    function speichereReihe() { merke(REIHE, zeilen().map(function (e) { return e.getAttribute('data-app'); })); }
    // gemerkte Reihenfolge zuerst, neue Einträge hinten in der Reihenfolge des Servers
    var reihe = lies(REIHE), alle = zeilen();
    var rang = function (e) { var i = reihe.indexOf(e.getAttribute('data-app')); return i < 0 ? 1e6 : i; };
    alle.map(function (e, i) { return { e: e, r: rang(e), i: i }; }).sort(function (a, b) { return a.r - b.r || a.i - b.i; })
      .forEach(function (x) { gruppe.appendChild(x.e); });

    // Ziehen (Maus, am Finger nach kurzem Halten) und Alt + Pfeil: gemeinsames Bauteil am Ende dieser Datei
    setTimeout(function () {
      window.Praxisherz.ziehen(gruppe, {zeile: '.menu-app', darf: function (z) { return z.parentNode === gruppe; }, fertig: function (e) {
        var letzte = zeilen().pop();
        gruppe.insertBefore(e.zeile, e.vor && e.vor.parentNode === gruppe ? e.vor : letzte.nextSibling);
        speichereReihe();
        if (e.taste) { var a = e.zeile.querySelector('a'); if (a) a.focus(); }
      }});
    }, 0);
  }
  gruppen.forEach(sortierbar);
  [].slice.call(document.querySelectorAll('nav.menu .menu-unter')).forEach(sortierbar);

  // Gruppen: zugeklappte merken; die Gruppe mit der aktuellen Seite wird nie zugeklappt.
  if (!schmal) {
    var zu = lies(ZU);
    gruppen.forEach(function (g) {
      if (g.tagName === 'DETAILS' && zu.indexOf(g.getAttribute('data-menu')) >= 0 && !g.querySelector('a.current')) g.open = false;
    });
    gruppen.forEach(function (g) {
      g.addEventListener('toggle', function () {
        if (!bereit) return;
        var liste = lies(ZU).filter(function (n) { return n !== g.getAttribute('data-menu'); });
        if (!g.open) liste.push(g.getAttribute('data-menu'));
        merke(ZU, liste);
      });
    });
  }
  setTimeout(function () { bereit = true; }, 0);

  // Schmale Leiste: nur Symbole, der Name steht als Hinweis am Eintrag. Gemerkt im Cookie, damit der Server die nächste Seite gleich so aufbaut.
  var leiste = document.querySelector('aside.side'), klappen = leiste && leiste.querySelector('[data-leiste-klappen]');
  function namen(schmal) {
    leiste.querySelectorAll('.menu-ansicht a, a.side-person').forEach(function (a) {
      if (!a.hasAttribute('data-titel')) a.setAttribute('data-titel', a.getAttribute('title') || '');
      var wort = a.querySelector('strong') || a.querySelector(':scope > span') || a;
      var t = schmal ? wort.textContent.replace(/[←›]/g, '').trim() : a.getAttribute('data-titel');
      if (t) a.setAttribute('title', t); else a.removeAttribute('title');
    });
  }
  if (klappen) {
    if (leiste.classList.contains('schmal') && !schmal) namen(true);
    klappen.addEventListener('click', function () {
      var s = leiste.classList.toggle('schmal');
      document.cookie = 'ph_leiste=' + (s ? 'schmal' : 'breit') + '; path=/; max-age=31536000; samesite=strict; secure';
      klappen.setAttribute('aria-expanded', s ? 'false' : 'true');
      klappen.title = s ? 'Leiste breit machen' : 'Leiste schmal machen, nur Symbole';
      namen(s);
    });
  }

  // Zwei Ansichten der Leiste: Alltag und Einrichtung. Umschalten ohne Neuladen – die Seite rechts und Eingetipptes bleiben, bis jemand einen Eintrag wählt.
  document.querySelectorAll('aside.side a[data-menu-zeigen]').forEach(function (a) {
    a.addEventListener('click', function (e) {
      if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;   // neuer Tab: die Seite selbst
      var ziel = document.querySelector('nav.menu [data-menu-ansicht="' + a.getAttribute('data-menu-zeigen') + '"]');
      if (!ziel) return;
      e.preventDefault();
      if (!ziel.hidden) ziel = document.querySelector('nav.menu [data-menu-ansicht=alltag]');   // noch einmal auf „Einrichtung“ im Fuß: zurück zu den Anwendungen
      document.querySelectorAll('nav.menu [data-menu-ansicht]').forEach(function (x) { x.hidden = x !== ziel; });
      var einrichtung = ziel.getAttribute('data-menu-ansicht') === 'einrichtung';
      document.querySelector('.layout').classList.toggle('in-einrichtung', einrichtung);   // hellblaues Menü (core.css)
      var unten = document.querySelector('.side-foot a.menu-wechsel');
      if (unten) { if (einrichtung) unten.setAttribute('aria-current', 'true'); else unten.removeAttribute('aria-current'); }
      var leiste = document.querySelector('aside.side'); if (leiste) leiste.scrollTop = 0;
      var erster = ziel.querySelector('a[data-menu-zeigen]') || unten; if (erster) erster.focus({preventScroll: true});
    });
  });
})();

/* Balkenbreiten: Die Sicherheitsrichtlinie erlaubt keine style-Attribute im HTML, daher setzt das Skript sie. */
(function () {
  document.querySelectorAll('[data-breite]').forEach(function (e) {
    e.style.width = (parseFloat(e.getAttribute('data-breite')) || 0) + '%';
    if (e.hasAttribute('data-links')) e.style.left = (parseFloat(e.getAttribute('data-links')) || 0) + '%';
  });
})();

// Löschen doppelt absichern (Entwurf A, 28.11.2026): Ein Knopf mit data-loeschen="Frage" fragt beim ersten Klick an der Stelle nach
// („Wirklich löschen?“ mit ✓ und ✕). Erst ✓ löst den ursprünglichen Klick aus – für Formulare wie für Knöpfe mit eigenem Skript.
// Andere folgenreiche Knöpfe: data-frage="Frage?" am Knopf oder am Formular (neutrale Farbe). Kein window.confirm.
(function () {
  'use strict';
  var SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';
  function schliessen(frage) { var k = frage && frage.previousElementSibling; if (k) k.hidden = false; if (frage) frage.remove(); }
  document.addEventListener('click', function (e) {
    var knopf = e.target.closest ? e.target.closest('[data-loeschen], [data-frage]:not(form)') : null;
    // Rückfrage am Formular (data-frage am <form>): gilt für dessen Absendeknöpfe.
    if (!knopf && e.target.closest) {
      var absenden = e.target.closest('button, input[type="submit"]');
      if (absenden && absenden.form && absenden.form.hasAttribute('data-frage') && (absenden.type || 'submit') === 'submit') knopf = absenden;
    }
    if (!knopf || knopf.disabled) return;
    var rot = knopf.hasAttribute('data-loeschen');
    var wortlaut = rot ? knopf.getAttribute('data-loeschen') : (knopf.getAttribute('data-frage') || (knopf.form && knopf.form.getAttribute('data-frage')));
    if (knopf.getAttribute('data-ok') === '1') { knopf.removeAttribute('data-ok'); return; }   // bestätigt: Klick durchlassen
    e.preventDefault();
    e.stopImmediatePropagation();
    var frage = document.createElement('span');
    frage.className = rot ? 'loeschen-frage' : 'loeschen-frage frage';
    frage.setAttribute('role', 'group');
    var text = document.createElement('span');
    text.textContent = wortlaut || (rot ? 'Wirklich löschen?' : 'Wirklich ausführen?');
    var ja = document.createElement('button');
    ja.type = 'button'; ja.className = rot ? 'ib rot' : 'ib haupt'; ja.title = rot ? 'Ja, löschen' : 'Ja'; ja.setAttribute('aria-label', ja.title);
    ja.innerHTML = SVG + '<path d="M5 12l5 5 9-10"/></svg>';
    var nein = document.createElement('button');
    nein.type = 'button'; nein.className = 'ib'; nein.title = 'Abbrechen'; nein.setAttribute('aria-label', 'Abbrechen');
    nein.innerHTML = SVG + '<path d="M6 6l12 12M18 6L6 18"/></svg>';
    frage.appendChild(text); frage.appendChild(ja); frage.appendChild(nein);
    knopf.hidden = true;
    knopf.insertAdjacentElement('afterend', frage);
    nein.focus();
    ja.addEventListener('click', function (x) { x.preventDefault(); x.stopPropagation(); schliessen(frage); knopf.setAttribute('data-ok', '1'); knopf.click(); });
    nein.addEventListener('click', function (x) { x.preventDefault(); x.stopPropagation(); schliessen(frage); knopf.focus(); });
    frage.addEventListener('keydown', function (x) { if (x.key === 'Escape') { schliessen(frage); knopf.focus(); } });
  }, true);
})();
// Praxis → Öffnungszeiten, „Drucken“ am Aushang: Gedruckt wird der gespeicherte Stand, und die Seite lädt danach neu. Ist im Formular daneben schon
// etwas geändert (Eintrag bzw. Vorlage), fragt der Knopf vorher nach, statt die Eingaben still zu verlieren.
document.querySelectorAll('button[data-druck-gespeichert]').forEach(function (knopf) {
  var form = knopf.closest('form') || document.querySelector('.zt-vorlage form:not(#aushang-druck)');
  if (!form) return;
  var werte = function () { return new URLSearchParams(new FormData(form)).toString(); };
  var vorher = null, frage = knopf.getAttribute('data-frage');
  window.addEventListener('click', function (e) {      // am window: vor der Rückfrage oben, die am document hängt
    if (!knopf.contains(e.target)) return;
    if (werte() !== vorher) knopf.setAttribute('data-frage', 'Ohne Ihre Änderungen drucken?');
    else if (frage) knopf.setAttribute('data-frage', frage);
    else knopf.removeAttribute('data-frage');
  }, true);
  setTimeout(function () { vorher = werte(); }, 0);      // erst nach den Skripten, die Felder beim Laden vorbelegen
});
// Praxis → Öffnungszeiten, Regelmäßige Zeiten: freie Eingabe („8-12, 13-16 uhr“) einheitlich umschreiben und Zeiten auf andere Tage kopieren.
// Gleiche Regeln wie Zeiten::fenster (PHP); der Server prüft beim Speichern noch einmal.
function zeitenNormal(text) {
  var teile = String(text).toLowerCase().split(/[,;\/]+|\bund\b/), out = [], letztes = -1;
  for (var i = 0; i < teile.length; i++) {
    var t = teile[i].trim().replace(/[–—]|bis/g, '-').replace(/uhr|h\b|\s+/g, '');
    if (t === '') continue;
    var m = /^(\d{1,2})(?:[:.](\d{2}))?-(\d{1,2})(?:[:.](\d{2}))?$/.exec(t);
    if (!m) return null;
    var a = +m[1] * 60 + +(m[2] || 0), b = +m[3] * 60 + +(m[4] || 0);
    if (+m[1] > 23 || +m[3] > 24 || +(m[2] || 0) > 59 || +(m[4] || 0) > 59 || b > 1440 || a >= b || a < letztes) return null;
    letztes = b;
    var hm = function (x) { return String(Math.floor(x / 60)).padStart(2, '0') + ':' + String(x % 60).padStart(2, '0'); };
    out.push(hm(a) + '-' + hm(b));
  }
  return out.length > 4 ? null : out.join(', ');
}
document.querySelectorAll('input[data-zeiten]').forEach(function (feld) {
  var hinweis = feld.nextElementSibling;
  feld.addEventListener('change', function () {
    var neu = zeitenNormal(feld.value);
    if (!hinweis) return;
    if (neu === null) { hinweis.className = 'zt-hinweis fehler'; hinweis.textContent = 'Bitte so eingeben: 8-12, 14-18 Uhr'; return; }
    hinweis.className = 'zt-hinweis' + (neu !== feld.value.trim() && neu !== '' ? ' ok' : '');
    hinweis.textContent = neu !== feld.value.trim() && neu !== '' ? '✓ umgeschrieben zu ' + neu : '';
    feld.value = neu;
  });
});
document.querySelectorAll('details.zt-kopie').forEach(function (d) {
  var von = d.getAttribute('data-kopie'), form = d.closest('form');
  var zu = function () { d.open = false; d.querySelectorAll('[data-kopie-ziel]').forEach(function (c) { c.checked = false; }); };
  d.querySelector('[data-kopie-zu]').addEventListener('click', zu);
  d.querySelector('[data-kopie-los]').addEventListener('click', function () {
    var mitTelefon = d.querySelector('[data-kopie-telefon]').checked;
    d.querySelectorAll('[data-kopie-ziel]:checked').forEach(function (c) {
      ['sprech'].concat(mitTelefon ? ['telefon'] : []).forEach(function (art) {
        var q = form.querySelector('input[data-art="' + art + '"][data-tag="' + von + '"]'), z = form.querySelector('input[data-art="' + art + '"][data-tag="' + c.value + '"]');
        if (q && z) z.value = q.value;
      });
      var zeile = form.querySelector('input[data-tag="' + c.value + '"]');
      var tr = zeile && zeile.closest('tr');
      if (tr) {
        tr.classList.add('zt-neu');
        var h = tr.querySelector('.zt-hinweis');
        if (h) { h.className = 'zt-hinweis ok'; h.textContent = '✓ übernommen – noch speichern'; }
      }
    });
    zu();
  });
});
/*
 * Was ansteht: Module mit [web] hinweise = true melden es über GET <pfad>/hinweise (docs/MODUL-SCHNITTSTELLE.md). Daraus entstehen
 * die Zähler in der Seitenleiste, die Zahl im Titel des Browser-Tabs und auf der Startseite die Morgenübersicht (StartSeite.php).
 */
(function () {
  var eintraege = Array.prototype.slice.call(document.querySelectorAll('.menu-app[data-hinweise]'));
  if (!eintraege.length || !window.fetch) return;
  var heute = document.getElementById('heute');
  var team = document.getElementById('team-heute');
  var konto = document.querySelector('.side-person[data-login]');
  var wer = konto ? konto.getAttribute('data-login') : '';
  var titel = document.title.replace(/^\(\d+\+?\) /, '');
  var rang = { err: 0, warn: 1, ok: 2, '': 3 };
  var FRISCH = 45000;   // so lange gilt eine Antwort beim Wechsel zwischen Seiten desselben Tabs (sessionStorage)
  var stand = {};       // Pfad → { ok: Modul hat geantwortet, zeilen: [...] }

  function text(v, max) { return typeof v === 'string' ? v.slice(0, max) : ''; }
  function lesen(pfad) {
    try {
      var d = JSON.parse(sessionStorage.getItem('ph-hinweise:' + pfad) || 'null');
      return d && d.wer === wer && Date.now() - d.zeit < FRISCH && Array.isArray(d.zeilen) ? d.zeilen : null;
    } catch (e) { return null; }
  }
  function merken(pfad, zeilen) {
    try { sessionStorage.setItem('ph-hinweise:' + pfad, JSON.stringify({ wer: wer, zeit: Date.now(), zeilen: zeilen })); } catch (e) { /* ohne Speicher eben jedes Mal neu */ }
  }
  /** Antwort eines Moduls prüfen: nur Texte, Links nur in dieses Modul. */
  function pruefen(pfad, d) {
    var zeilen = [];
    if (!d || !Array.isArray(d.hinweise)) return null;
    // Obergrenze nur gegen Ausreißer: Personal und Dokumente kommen bei einer Leitung mit allen Rechten auf mehr als zwölf Zeilen, und die letzten sind nicht die unwichtigsten.
    d.hinweise.slice(0, 40).forEach(function (h) {
      if (!h || typeof h !== 'object' || !text(h.titel, 80)) return;
      var link = text(h.link, 200);
      if (link.indexOf(pfad + '/') !== 0 || /[\s"'<>\\]/.test(link)) link = pfad + '/';
      var stufe = ['ok', 'warn', 'err'].indexOf(h.stufe) >= 0 ? h.stufe : '';
      var zahl = typeof h.zahl === 'number' && isFinite(h.zahl) ? Math.max(0, Math.min(999, Math.floor(h.zahl))) : 0;
      zeilen.push({ titel: text(h.titel, 80), text: text(h.text, 160), marke: text(h.marke, 30), stufe: stufe, link: link, zahl: zahl, ton: h.ton === true, auftraege: h.auftraege === true, teamecke: h.teamecke === true, vorrang: h.vorrang === true });
    });
    return zeilen;
  }
  /*
   * Zeiterfassung: Ein Modul kann in seiner Antwort „stempel“ mitschicken (Stand der eigenen Arbeitszeit, docs/MODUL-SCHNITTSTELLE.md).
   * Dann fragt die Basis nach der Anmeldung einmal am Tag „Arbeitsbeginn stempeln?“ und beim Abmelden „Arbeitsende stempeln?“.
   * Gestempelt wird nur auf Knopfdruck, nur im meldenden Modul und nur mit dessen Marke für diese Sitzung.
   */
  var stempel = null;
  var stempelLeiste = null;
  var abmelden = document.querySelector('form.profil-abmelden');
  function heuteText() { var d = new Date(); return d.getFullYear() + '-' + (d.getMonth() + 1) + '-' + d.getDate(); }
  function gefragt() { try { return localStorage.getItem('ph-stempel:' + wer) === heuteText(); } catch (e) { return false; } }
  function gefragtMerken() { try { localStorage.setItem('ph-stempel:' + wer, heuteText()); } catch (e) { /* dann fragt die nächste Seite noch einmal */ } }
  function stempelWeg() { if (stempelLeiste) { stempelLeiste.remove(); stempelLeiste = null; } }
  function stempelSenden(art, schluessel) {
    return fetch(stempel.ziel, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Praxisherz-Stempel': stempel.marke }, body: JSON.stringify(schluessel ? { art: art, schluessel: schluessel } : { art: art }) })
      .then(function (r) { return r.json().catch(function () { return null; }).then(function (d) { return { ok: r.ok && d && d.ok === true, text: d ? text(d.text || d.error, 160) : '' }; }); })
      .catch(function () { return { ok: false, text: '' }; });
  }
  /** art: „an“ nach der Anmeldung, „ab“ vor dem Abmelden (dann geht es mit dem Formular weiter). */
  function stempelFragen(art, formular) {
    if (stempelLeiste) return;
    var leiste = document.createElement('div');
    leiste.className = 'sitzung-leiste stempel-leiste';
    leiste.setAttribute('role', 'alertdialog');
    var t = document.createElement('span');
    t.className = 'sl-text';
    var stark = document.createElement('strong');
    stark.textContent = art === 'an' ? 'Arbeitsbeginn jetzt stempeln?' : 'Arbeitsende jetzt stempeln?';
    t.appendChild(stark);
    t.appendChild(document.createTextNode(art === 'an' ? ' Sie sind noch nicht eingestempelt.' : ' Sie sind seit ' + stempel.seit + ' Uhr eingestempelt.'));
    leiste.appendChild(t);
    function knopf(textKnopf, klasse, tun) {
      var k = document.createElement('button');
      k.type = 'button';
      k.className = klasse + ' small';
      k.textContent = textKnopf;
      k.addEventListener('click', tun);
      leiste.appendChild(k);
      return k;
    }
    function weiter() { stempelWeg(); if (formular) { formular.setAttribute('data-stempel-ok', '1'); formular.setAttribute('data-abmelden-ok', '1'); abmeldenMelden().then(function () { formular.submit(); }); } }
    var ja = knopf(art === 'an' ? 'Kommen stempeln' : 'Gehen stempeln und abmelden', 'primary', function () {
      gefragtMerken();
      var uhr = stempel.pfad + '/';
      Array.prototype.forEach.call(leiste.querySelectorAll('button'), function (k) { k.disabled = true; });
      stempelSenden(art === 'an' ? 'kommt' : 'geht').then(function (e) {
        if (e.ok) {
          if (stempel) stempel.stand = art === 'an' ? 'an' : 'aus';
          t.textContent = e.text;
          setTimeout(formular ? weiter : stempelWeg, formular ? 900 : 4000);
          return;
        }
        // Gescheitert: Die Leiste bleibt stehen und führt zur Stempeluhr; beim Abmelden geht „Nur abmelden“ weiter.
        t.textContent = e.text || 'Stempeln hat nicht geklappt.';
        ja.remove();
        if (art === 'an') nein.remove(); else nein.disabled = false;
        var hin = document.createElement('a');
        hin.className = 'button primary small'; hin.href = uhr; hin.textContent = 'Zur Stempeluhr';
        t.insertAdjacentElement('afterend', hin);
        if (zu) { zu.disabled = false; zu.textContent = 'Schließen'; } else knopf('Schließen', 'secondary', stempelWeg);
        hin.focus();
      });
    });
    var nein = knopf(art === 'an' ? 'Nein' : 'Nur abmelden', 'secondary', function () { gefragtMerken(); weiter(); });
    var zu = formular ? knopf('Abbrechen', 'secondary', stempelWeg) : null;
    document.body.appendChild(leiste);
    stempelLeiste = leiste;
    ja.focus();
  }
  /*
   * „Gestern nicht ausgestempelt, Dienstende war 17:00“ (Feld „luecke“ der Antwort): einmal am Tag je Lücke, mit einem Tipp eingetragen. Das Modul
   * nimmt nur genau den angezeigten Vorschlag an (schluessel); ohne Vorschlag und bei „Andere Zeit“ geht es dort weiter.
   */
  function lueckeGefragt(key, merken) {
    var wo = 'ph-stempel-luecke:' + wer, wert = heuteText() + '|' + key;
    try { if (merken) localStorage.setItem(wo, wert); return localStorage.getItem(wo) === wert; } catch (e) { return false; }
  }
  function lueckeFragen(l) {
    if (stempelLeiste || !stempel || lueckeGefragt(l.key)) return;
    var leiste = document.createElement('div');
    leiste.className = 'sitzung-leiste stempel-leiste';
    leiste.setAttribute('role', 'alertdialog');
    leiste.setAttribute('aria-label', 'Arbeitszeit bestätigen');
    var t = document.createElement('span');
    t.className = 'sl-text';
    var stark = document.createElement('strong');
    stark.textContent = l.text;
    t.appendChild(stark);
    leiste.appendChild(t);
    var andere = document.createElement('a');
    andere.className = 'button secondary small';
    andere.href = l.link;
    andere.textContent = l.ja ? 'Andere Zeit' : 'Zeit eintragen';
    andere.addEventListener('click', function () { lueckeGefragt(l.key, true); });
    var spaeter = document.createElement('button');
    spaeter.type = 'button'; spaeter.className = 'secondary small'; spaeter.textContent = 'Später';
    spaeter.addEventListener('click', function () { lueckeGefragt(l.key, true); stempelWeg(); });
    if (l.ja) {
      var ja = document.createElement('button');
      ja.type = 'button'; ja.className = 'primary small'; ja.textContent = l.ja;
      ja.addEventListener('click', function () {
        ja.disabled = true;
        stempelSenden('luecke', l.key).then(function (e) {
          lueckeGefragt(l.key, true);
          t.textContent = e.text || (e.ok ? 'Eingetragen.' : 'Das hat nicht geklappt.');
          ja.remove();
          laden(true);                                                        // „Abmeldung fehlt“ steht sonst noch bis zu einer Minute in der Übersicht
          if (!e.ok) { spaeter.textContent = 'Schließen'; return; }
          andere.remove(); spaeter.remove();
          setTimeout(stempelWeg, 4000);
        });
      });
      leiste.appendChild(ja);
    }
    leiste.appendChild(andere);
    leiste.appendChild(spaeter);
    document.body.appendChild(leiste);
    stempelLeiste = leiste;
  }
  function stempelPruefen(pfad, d) {
    var s = d && d.stempel;
    if (!s || typeof s !== 'object') { if (stempel && stempel.pfad === pfad) stempel = null; return; }
    var ziel = text(s.ziel, 80), marke = text(s.marke, 64), jetzt = text(s.stand, 10);
    if (ziel.indexOf(pfad + '/') !== 0 || !/^[0-9a-f]{64}$/.test(marke) || ['aus', 'an', 'pause'].indexOf(jetzt) < 0) return;
    stempel = { pfad: pfad, stand: jetzt, seit: /^\d\d:\d\d$/.test(s.seit) ? s.seit : '', ziel: ziel, marke: marke, an: s.fragen_an === true, ab: s.fragen_ab === true };
    // Das Modul hat gerade von selbst gestempelt (Anmeldung mit der Mitarbeiterkarte): einmal zeigen.
    var gestempelt = text(s.meldung, 120);
    if (gestempelt && window.Praxisherz && window.Praxisherz.meldung) window.Praxisherz.meldung(gestempelt, true);
    // Im Modul selbst steht die Stempeluhr; dort nicht zusätzlich fragen.
    if (jetzt === 'aus' && stempel.an && !gefragt() && location.pathname.indexOf(pfad + '/') !== 0) stempelFragen('an');
    var l = s.luecke && typeof s.luecke === 'object' ? { key: text(s.luecke.schluessel, 80), text: text(s.luecke.text, 160), ja: text(s.luecke.ja, 40), link: text(s.luecke.link, 80) } : null;
    if (l && l.key && l.text && l.link.indexOf(pfad + '/') === 0 && location.pathname.indexOf(pfad + '/') !== 0) lueckeFragen(l);
  }
  /*
   * Beim Abmelden melden: Ein Modul kann in seiner Antwort „abmelden“ mitschicken (ziel im eigenen Pfad, marke der Sitzung). Die Basis ruft
   * das Ziel einmal auf, bevor sie abmeldet oder den Benutzer wechselt (Telefon: eigenes Telefon von der Warteschlange abmelden).
   * Gemerkt je Tab, weil die Hinweise nicht auf jeder Seite frisch geladen werden.
   */
  function abLesen() { try { var a = JSON.parse(sessionStorage.getItem('ph-abmelden') || '{}'); return a && typeof a === 'object' ? a : {}; } catch (e) { return {}; } }
  function abmeldenPruefen(pfad, d) {
    var a = abLesen(), s = d && d.abmelden;
    var ziel = s && typeof s === 'object' ? text(s.ziel, 80) : '', marke = s && typeof s === 'object' ? text(s.marke, 64) : '';
    if (ziel.indexOf(pfad + '/') === 0 && !/[\s"'<>\\?#]/.test(ziel) && /^[0-9a-f]{64}$/.test(marke)) a[pfad] = { ziel: ziel, marke: marke }; else delete a[pfad];
    try { sessionStorage.setItem('ph-abmelden', JSON.stringify(a)); } catch (e) { /* dann wird beim Abmelden nichts gemeldet */ }
  }
  function abmeldenMelden() {
    var a = abLesen(), alle = [];
    Object.keys(a).forEach(function (pfad) {
      var s = a[pfad];
      if (!s || typeof s.ziel !== 'string' || s.ziel.indexOf(pfad + '/') !== 0 || !/^[0-9a-f]{64}$/.test(s.marke)) return;
      alle.push(fetch(s.ziel, { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { Accept: 'application/json', 'X-Praxisherz-Abmelden': s.marke, 'X-Praxisherz-Hintergrund': '1' } }).catch(function () { return null; }));
    });
    try { sessionStorage.removeItem('ph-abmelden'); } catch (e) { /* gleichgültig */ }
    // Höchstens zwei Sekunden warten: Das Abmelden darf daran nicht hängen.
    return Promise.race([Promise.all(alle), new Promise(function (ok) { setTimeout(ok, 2000); })]);
  }
  if (abmelden) {
    abmelden.addEventListener('submit', function (e) {
      if (abmelden.getAttribute('data-abmelden-ok')) return;
      e.preventDefault();
      if (!abmelden.getAttribute('data-stempel-ok') && stempel && stempel.stand !== 'aus' && stempel.ab) { stempelFragen('ab', abmelden); return; }
      abmelden.setAttribute('data-abmelden-ok', '1');
      abmeldenMelden().then(function () { abmelden.submit(); });
    });
  }
  var wechselKnopf = document.querySelector('a.wechsel');
  if (wechselKnopf) {
    wechselKnopf.addEventListener('click', function (e) {
      if (!Object.keys(abLesen()).length) return;
      e.preventDefault();
      abmeldenMelden().then(function () { location.href = wechselKnopf.href; });
    });
  }
  /** Freiwillige Angaben für die Morgenübersicht: was läuft, eigener Arbeitsplatz, offene Arbeit von Personen, die heute fehlen. */
  function heutePruefen(pfad, d) {
    var a = d && d.arbeitsplatz, out = { laeuft: text(d && d.laeuft, 30), platz: null, uebernehmen: [] };
    if (a && typeof a === 'object' && text(a.platz, 60)) out.platz = { platz: text(a.platz, 60), text: text(a.text, 80) };
    (d && Array.isArray(d.uebernehmen) ? d.uebernehmen : []).slice(0, 30).forEach(function (u) {
      if (!u || typeof u !== 'object' || !text(u.login, 60) || !text(u.text, 60)) return;
      var link = text(u.link, 200);
      if (link.indexOf(pfad + '/') !== 0 || /[\s"'<>\\]/.test(link)) link = pfad + '/';
      out.uebernehmen.push({ login: text(u.login, 60), text: text(u.text, 60), link: link });
    });
    return out;
  }
  /*
   * Aufträge und Nachrichten im Team (Feld „auftraege“ der Hinweis-Antwort, Modul Aufgaben; docs/MODUL-SCHNITTSTELLE.md): was für die Person offen ist, steht als
   * Zeile mit „Erledigt“ bzw. „Gelesen“ in der Morgenübersicht; darunter schreibt man Neues und sieht, was aus dem Eigenen wurde.
   */
  function auftraegePruefen(pfad, d) {
    var a = d && d.auftraege;
    if (!a || typeof a !== 'object') return null;
    var ziel = text(a.ziel, 80), marke = text(a.marke, 64), link = text(a.link, 120);
    if (ziel.indexOf(pfad + '/') !== 0 || /[\s"'<>\\?#]/.test(ziel) || !/^[0-9a-f]{64}$/.test(marke)) return null;
    var zeilen = function (l) {
      return (Array.isArray(l) ? l : []).slice(0, 60).filter(function (z) { return z && typeof z === 'object' && typeof z.id === 'number' && text(z.text, 200); }).map(function (z) {
        return { id: z.id, nachricht: z.art === 'nachricht', text: text(z.text, 200), klein: text(z.klein, 1000), stufe: ['warn', 'err'].indexOf(z.stufe) >= 0 ? z.stufe : '', offen: z.offen === true };
      });
    };
    var wahl = function (l) { return (Array.isArray(l) ? l : []).slice(0, 200).filter(function (z) { return z && typeof z.wert === 'string' && text(z.name, 100); }).map(function (z) { return { wert: text(z.wert, 80), name: text(z.name, 100) }; }); };
    return { pfad: pfad, ziel: ziel, marke: marke, link: link.indexOf(pfad + '/') === 0 && !/[\s"'<>\\]/.test(link) ? link : pfad + '/',
      sekunden: typeof a.sekunden === 'number' ? Math.max(0, Math.min(60, a.sekunden)) : 0, personen: wahl(a.personen), fristen: wahl(a.fristen), fuer: zeilen(a.fuer), von: zeilen(a.von) };
  }
  /** Schreiben, abhaken, zurücknehmen; die Antwort bringt den neuen Stand gleich mit. Liefert den Fehlertext ('' = gut). */
  function auftragSenden(a, daten) {
    return fetch(a.ziel, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Praxisherz-Auftrag': a.marke }, body: JSON.stringify(daten) })
      .then(function (r) { return r.json().catch(function () { return null; }).then(function (d) {
        if (!r.ok || !d || d.ok !== true) return { fehler: text(d && d.error, 200) || 'Das hat nicht geklappt. Bitte noch einmal versuchen.' };
        var neu = auftraegePruefen(a.pfad, d), s = stand[a.pfad];
        if (neu && s) {
          s.auftraege = neu;
          s.zeilen.forEach(function (z) { if (z.auftraege) z.zahl = neu.fuer.filter(function (x) { return x.stufe; }).length; });
          zeichnen();
        }
        return { fehler: '', text: text(d.text, 80) };
      }); })
      .catch(function () { return { fehler: 'Der Server antwortet gerade nicht. Bitte noch einmal versuchen.' }; });
  }
  function auftragZeile(a, z) {
    var li = heuteZeile((z.stufe || 'ok') + ' auftrag', a.pfad, z.text, z.klein, '');
    var k = el('button', 'secondary small mit-icon');
    k.type = 'button';
    k.setAttribute('data-auftrag', z.id);
    if (window.Praxisherz && window.Praxisherz.symbol) k.appendChild(window.Praxisherz.symbol('haken'));
    k.appendChild(document.createTextNode(z.nachricht ? 'Gelesen' : 'Erledigt'));
    k.setAttribute('aria-label', (z.nachricht ? 'Gelesen: ' : 'Erledigt: ') + z.text);
    k.addEventListener('click', function () {
      k.disabled = true;
      auftragSenden(a, { art: 'erledigt', id: z.id }).then(function (e) {
        if (e.fehler) { k.disabled = false; window.Praxisherz.meldung(e.fehler, false); return; }
        window.Praxisherz.rueckgaengig(e.text, a.sekunden > 0 ? function () { auftragSenden(a, { art: 'zurueck', id: z.id }).then(function (x) { if (x.fehler) window.Praxisherz.meldung(x.fehler, false); }); } : null, a.sekunden);
      });
    });
    li.firstChild.appendChild(k);
    return li;
  }
  function auswahl(name, optionen) {
    var s = el('select');
    s.name = name;
    optionen.forEach(function (o) { var x = el('option', '', o.name); x.value = o.wert; s.appendChild(x); });
    return s;
  }
  function auftragBox(a) {
    var box = document.getElementById('auftraege');
    if (!box) return;
    box.hidden = !a;
    if (!a) return;
    box.phAuftrag = a;                                            // das Formular bleibt stehen (Eingaben), Marke und Stand kommen immer frisch
    if (!box.firstChild) {
      var auf = el('button', 'secondary mit-icon auftrag-auf');
      auf.type = 'button'; auf.setAttribute('aria-expanded', 'false');
      if (window.Praxisherz && window.Praxisherz.symbol) auf.appendChild(window.Praxisherz.symbol('plus'));
      auf.appendChild(document.createTextNode('Auftrag oder Nachricht'));
      var f = el('form', 'auftrag-form');
      f.hidden = true; f.setAttribute('data-nicht-merken', '');
      var feld = function (titelText, eingabe, klasse) { var l = el('label', klasse || '', titelText); l.appendChild(eingabe); f.appendChild(l); return eingabe; };
      var was = el('input'); was.name = 'text'; was.required = true; was.maxLength = 200; was.autocomplete = 'off';
      feld('Was?', was, 'auftrag-was');
      var an = feld('Für wen?', auswahl('an', [{ wert: '', name: 'Bitte wählen' }, { wert: 'alle', name: 'Alle: Nachricht zum Lesen' }, { wert: 'team', name: 'Egal wer: Eine Person erledigt es' }].concat(a.personen)));
      an.required = true;
      var bis = feld('Bis wann?', auswahl('bis', a.fristen.concat([{ wert: 'tag', name: 'anderer Tag …' }])));
      var tag = el('input'); tag.type = 'date'; tag.name = 'tag'; tag.min = (a.fristen[1] || {}).wert || '';
      feld('An welchem Tag?', tag); tag.parentNode.hidden = true;
      bis.addEventListener('change', function () { tag.parentNode.hidden = bis.value !== 'tag'; tag.required = bis.value === 'tag'; if (tag.required) tag.focus(); });
      f.appendChild(el('p', 'muted auftrag-hin', 'Bitte keine Patientennamen: Diese Seite ist am Empfang einsehbar.'));
      var fehler = el('p', 'error'); fehler.setAttribute('role', 'alert'); fehler.hidden = true; f.appendChild(fehler);
      var knoepfe = el('p', 'actions'), los = el('button', 'primary', 'Verschicken'), zu = el('button', 'secondary', 'Schließen');
      los.type = 'submit'; zu.type = 'button';
      knoepfe.append(los, zu); f.appendChild(knoepfe);
      var zeigen = function (ja) { f.hidden = !ja; auf.setAttribute('aria-expanded', ja ? 'true' : 'false'); if (ja) was.focus(); else auf.focus(); };
      auf.addEventListener('click', function () { zeigen(f.hidden); });
      zu.addEventListener('click', function () { zeigen(false); });
      f.addEventListener('submit', function (e) {
        e.preventDefault();
        los.disabled = true; fehler.hidden = true;
        auftragSenden(box.phAuftrag, { art: 'neu', text: was.value, an: an.value, bis: bis.value === 'tag' ? tag.value : bis.value }).then(function (r) {
          los.disabled = false;
          if (r.fehler) { fehler.textContent = r.fehler; fehler.hidden = false; return; }
          f.reset(); tag.parentNode.hidden = true; tag.required = false;
          zeigen(false);
          if (window.Praxisherz && window.Praxisherz.meldung) window.Praxisherz.meldung(r.text, true, auf);
        });
      });
      var von = el('details', 'auftrag-von');
      von.appendChild(el('summary')); von.appendChild(el('ul')); von.appendChild(el('a', 'muted', 'Zurückziehen und verwalten'));
      box.append(auf, von, f);
    }
    var teil = box.querySelector('.auftrag-von'), offen = a.von.filter(function (z) { return z.offen; }).length, liste = teil.querySelector('ul');
    teil.hidden = !a.von.length;
    teil.querySelector('summary').textContent = 'Von Ihnen: ' + (offen ? offen + ' offen' : 'alles erledigt');
    teil.querySelector('a').href = a.link;
    liste.textContent = '';
    a.von.forEach(function (z) {
      var li = el('li', z.offen ? '' : 'fertig');
      li.appendChild(el('strong', '', z.text)); li.appendChild(el('small', '', z.klein));
      liste.appendChild(li);
    });
  }
  /*
   * Team-Ecke in der Spalte „Team“ (Feld „teamecke“ der Hinweis-Antwort, Modul QM; docs/MODUL-SCHNITTSTELLE.md): Frage beantworten, sich über eine
   * Danke-Karte freuen, Danke sagen. Inhalte nie in die Sitzungsablage; der Hinweis mit „teamecke: true“ ist nur für den Zähler am Menü.
   */
  function eckePruefen(pfad, d) {
    var a = d && d.teamecke;
    if (!a || typeof a !== 'object') return null;
    var ziel = text(a.ziel, 80), marke = text(a.marke, 64);
    if (ziel.indexOf(pfad + '/') !== 0 || /[\s"'<>\\?#]/.test(ziel) || !/^[0-9a-f]{64}$/.test(marke)) return null;
    var ln = function (v) { var l = text(v, 120); return l.indexOf(pfad + '/') === 0 && !/[\s"'<>\\]/.test(l) ? l : pfad + '/'; };
    var gut = function (l, n, feld) { return (Array.isArray(l) ? l : []).slice(0, n).filter(function (z) { return z && typeof z === 'object' && text(z[feld], 200); }); };
    return { pfad: pfad, ziel: ziel, marke: marke, link: ln(a.link),
      fragen: gut(a.fragen, 2, 'frage').filter(function (z) { return typeof z.id === 'number'; }).map(function (z) { return { id: z.id, woche: z.art === 'woche', schaetz: z.art === 'schaetz', titel: text(z.titel, 60), frage: text(z.frage, 300), meine: text(z.meine, 200), zahl: typeof z.zahl === 'number' ? z.zahl : 0, link: ln(z.link) }; }),
      karten: gut(a.karten, 3, 'text').filter(function (z) { return typeof z.id === 'number'; }).map(function (z) { return { id: z.id, von: text(z.von, 100), text: text(z.text, 200) }; }),
      an: gut(a.an, 200, 'name').filter(function (z) { return typeof z.wert === 'string'; }).map(function (z) { return { wert: text(z.wert, 80), name: text(z.name, 100) }; }) };
  }
  function eckeSenden(a, daten) {
    return fetch(a.ziel, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Praxisherz-Team': a.marke }, body: JSON.stringify(daten) })
      .then(function (r) { return r.json().catch(function () { return null; }).then(function (d) {
        if (!r.ok || !d || d.ok !== true) return { fehler: text(d && d.error, 200) || 'Das hat nicht geklappt. Bitte noch einmal versuchen.' };
        return { fehler: '', text: text(d.text, 80), neu: eckePruefen(a.pfad, d) };
      }); })
      .catch(function () { return { fehler: 'Der Server antwortet gerade nicht. Bitte noch einmal versuchen.' }; });
  }
  function eckeZeichnen(a) {
    var sp = document.getElementById('heute-team'), box = document.getElementById('heute-ecke');
    if (!a) { if (box) box.remove(); return; }
    if (!box) { box = el('div'); box.id = 'heute-ecke'; sp.appendChild(box); }
    box.phEcke = a;                                               // die Marke kommt immer frisch, gezeichnet wird nur bei Änderung: Getipptes bleibt stehen
    var bild = JSON.stringify([a.fragen, a.karten, a.an, a.link]);
    if (box.phBild === bild) return;
    box.phBild = bild;
    var getippt = {}, da = document.activeElement, fokus = box.contains(da) ? da.getAttribute('data-ecke') : '', auf = !!box.querySelector('form.ecke-danke:not([hidden])');
    box.querySelectorAll('[data-ecke]').forEach(function (f) { if (f.value) getippt[f.getAttribute('data-ecke')] = f.value; });
    box.textContent = '';
    var los = function (daten, knopf, danach) {
      knopf.disabled = true;
      eckeSenden(box.phEcke, daten).then(function (r) {
        knopf.disabled = false;
        if (r.fehler) { window.Praxisherz.meldung(r.fehler, false); return; }
        danach();
        var s = stand[a.pfad];
        if (s && r.neu) {
          s.ecke = r.neu;
          s.zeilen.forEach(function (z) { if (z.teamecke) z.zahl = r.neu.karten.length; });
          zeichnen();
        }
        window.Praxisherz.meldung(r.text, true);
      });
    };
    var feld = function (k, name, max) { var i = el('input'); i.setAttribute('data-ecke', k); i.setAttribute('aria-label', name); i.placeholder = name; i.maxLength = max; i.required = true; i.autocomplete = 'off'; return i; };
    a.fragen.forEach(function (f) {
      var t = el('div', 'ecke-teil');
      t.appendChild(el('strong', '', f.titel)); t.appendChild(el('p', '', f.frage));
      if (!f.meine) {
        var form = el('form', 'ecke-zeile'), i = feld('frage-' + f.id, f.woche ? 'Ihre Antwort' : 'Ihr Tipp', f.woche ? 200 : 80), b = el('button', 'secondary', f.woche ? 'Antworten' : 'Tippen');
        if (f.schaetz) i.inputMode = 'decimal';
        form.setAttribute('data-nicht-merken', '');
        form.append(i, b); t.appendChild(form);
        form.addEventListener('submit', function (e) { e.preventDefault(); los({ art: 'antwort', id: f.id, text: i.value }, b, function () { i.value = ''; }); });
      } else t.appendChild(el('p', 'muted', 'Ihre Antwort: ' + f.meine));
      if (f.zahl > 0) { var l = el('a', '', f.zahl === 1 ? '1 Antwort lesen' : f.zahl + ' Antworten lesen'); l.href = f.link; t.appendChild(l); }
      box.appendChild(t);
    });
    a.karten.forEach(function (c) {
      var t = el('div', 'ecke-teil'), b = el('button', 'secondary small mit-icon');
      t.appendChild(el('strong', '', 'Danke-Karte von ' + c.von)); t.appendChild(el('p', '', c.text));
      b.type = 'button'; b.appendChild(window.Praxisherz.symbol('herz')); b.appendChild(document.createTextNode('Freut mich'));
      b.addEventListener('click', function () { los({ art: 'freut', id: c.id }, b, function () {}); });
      t.appendChild(b); box.appendChild(t);
    });
    var fuss = el('div', 'ecke-teil'), reihe2 = el('div', 'ecke-zeile'), dk = el('button', 'secondary mit-icon'), mehr = el('a', 'button secondary', 'Team-Ecke');
    dk.type = 'button'; dk.appendChild(window.Praxisherz.symbol('herz')); dk.appendChild(document.createTextNode('Danke sagen')); dk.setAttribute('aria-expanded', auf ? 'true' : 'false');
    mehr.href = a.link;
    reihe2.append(dk, mehr);
    var df = el('form', 'ecke-danke'), an = auswahl('an', [{ wert: '', name: 'Für wen?' }].concat(a.an)), wofuer = feld('danke-text', 'Wofür?', 200), ab = el('button', 'secondary', 'Karte schicken');
    an.required = true; an.setAttribute('aria-label', 'Für wen?'); an.setAttribute('data-ecke', 'danke-an');
    df.setAttribute('data-nicht-merken', ''); df.hidden = !auf;
    df.append(an, wofuer, el('p', 'muted', 'Alle mit Zugang zum QM lesen mit. Bitte keine Patientennamen.'), ab);
    dk.addEventListener('click', function () { df.hidden = !df.hidden; dk.setAttribute('aria-expanded', df.hidden ? 'false' : 'true'); if (!df.hidden) an.focus(); });
    df.addEventListener('submit', function (e) { e.preventDefault(); los({ art: 'danke', an: an.value, text: wofuer.value }, ab, function () { df.reset(); df.hidden = true; dk.setAttribute('aria-expanded', 'false'); dk.focus(); }); });
    fuss.append(reihe2, df); box.appendChild(fuss);
    box.querySelectorAll('[data-ecke]').forEach(function (f) { var k = f.getAttribute('data-ecke'); if (getippt[k]) f.value = getippt[k]; if (fokus === k) f.focus(); });
  }
  /** Kacheln für „Team heute“ prüfen (nur Texte, Zahlen und Links in das meldende Modul). */
  function teamPruefen(pfad, d) {
    var out = [];
    if (!d || !Array.isArray(d.team)) return out;
    var st = function (v) { return ['ok', 'warn', 'err'].indexOf(v) >= 0 ? v : ''; };
    var ln = function (v) { var l = text(v, 200); return l.indexOf(pfad + '/') !== 0 || /[\s"'<>\\]/.test(l) ? pfad + '/' : l; };
    d.team.slice(0, 4).forEach(function (k) {
      if (!k || typeof k !== 'object' || !text(k.titel, 40)) return;
      var zeilen = [];
      (Array.isArray(k.zeilen) ? k.zeilen : []).slice(0, 20).forEach(function (z) {
        if (!z || typeof z !== 'object' || !text(z.titel, 120)) return;
        var a = Array.isArray(z.anteil) && z.anteil.length === 2 && z.anteil.every(function (n) { return typeof n === 'number' && isFinite(n) && n >= 0; }) ? [Math.floor(z.anteil[0]), Math.floor(z.anteil[1])] : null;
        var p = (Array.isArray(z.personen) ? z.personen : []).slice(0, 12).map(function (n) { return text(n, 80); }).filter(Boolean);
        zeilen.push({ titel: text(z.titel, 120), text: text(z.text, 160), marke: text(z.marke, 30), stufe: st(z.stufe), anteil: a, personen: p, link: z.link ? ln(z.link) : '' });
      });
      out.push({ pfad: pfad, titel: text(k.titel, 40), wert: text(k.wert, 40), text: text(k.text, 120), stufe: st(k.stufe), link: ln(k.link), zeilen: zeilen });
    });
    return out;
  }
  function el(tag, klasse, inhalt) { var e = document.createElement(tag); if (klasse) e.className = klasse; if (inhalt) e.textContent = inhalt; return e; }
  function teamZeichnen() {
    if (!team) return;
    var kacheln = [];
    eintraege.forEach(function (e) { var s = stand[e.getAttribute('data-hinweise')]; if (s && s.team) kacheln = kacheln.concat(s.team); });
    if (!kacheln.length) { team.hidden = true; return; }
    var offen = {};
    team.querySelectorAll('details[open]').forEach(function (d) { offen[d.getAttribute('data-titel')] = true; });
    var oben = team.querySelector('.th-kacheln');
    var unten = team.querySelector('.th-einzel');
    oben.textContent = ''; unten.textContent = '';
    kacheln.forEach(function (k) {
      var einzel = el('details', 'fold');
      einzel.setAttribute('data-titel', k.titel);
      if (offen[k.titel]) einzel.open = true;
      // Kachel: ein Klick klappt die Einzelheiten darunter auf.
      var kachel = el('button', 'tile th-kachel' + (k.stufe === 'err' ? ' bad' : (k.stufe === 'warn' ? ' warn' : '')));
      kachel.type = 'button';
      kachel.setAttribute('aria-label', k.titel + ': ' + k.wert + '. Einzelheiten zeigen');
      var ico = el('span', 't-ico');
      var symbol = document.querySelector('.menu-app[data-hinweise="' + k.pfad + '"] svg.ico');
      if (symbol) ico.appendChild(symbol.cloneNode(true));
      var koerper = el('div', 't-body');
      koerper.appendChild(el('span', 't-label', k.titel));
      koerper.appendChild(el('strong', 't-val', k.wert));
      if (k.text) koerper.appendChild(el('small', '', k.text));
      kachel.appendChild(ico); kachel.appendChild(koerper);
      kachel.addEventListener('click', function () { einzel.open = !einzel.open; if (einzel.open) einzel.scrollIntoView({ block: 'nearest' }); });
      oben.appendChild(kachel);
      var kopf = el('summary');
      kopf.appendChild(el('h3', '', k.titel));
      einzel.appendChild(kopf);
      var liste = el('ul', 'th-zeilen');
      k.zeilen.forEach(function (z) {
        var li = el('li');
        var links = el('span', 'th-name');
        var name = z.link ? el('a', '', z.titel) : el('strong', '', z.titel);
        if (z.link) name.href = z.link;
        links.appendChild(name);
        if (z.text) links.appendChild(el('small', '', z.text));
        var mitte = el('span', 'th-mitte');
        if (z.anteil) {
          var balken = el('progress', 'progress');
          balken.max = Math.max(1, z.anteil[1]); balken.value = Math.min(z.anteil[0], z.anteil[1]);
          balken.setAttribute('aria-label', z.anteil[0] + ' von ' + z.anteil[1] + ' erledigt');
          mitte.appendChild(balken);
        } else if (z.personen.length) mitte.textContent = z.personen.join(', ');
        li.appendChild(links); li.appendChild(mitte);
        if (z.marke) li.appendChild(el('span', 'tag' + (z.stufe ? ' ' + z.stufe : ''), z.marke));
        liste.appendChild(li);
      });
      if (!k.zeilen.length) liste.appendChild(el('li', 'muted', 'Nichts offen. ✓'));
      einzel.appendChild(liste);
      var mehr = el('a', 'muted th-mehr', 'Im Modul ansehen');
      mehr.href = k.link;
      einzel.appendChild(mehr);
      unten.appendChild(einzel);
    });
    team.hidden = false;
  }
  /** Kurzer Zweiklang ohne Tondatei (Web Audio). Der Browser erlaubt ihn erst nach einer Eingabe auf der Seite; sonst bleibt es still. */
  function tonSpielen() {
    try {
      var K = window.AudioContext || window.webkitAudioContext;
      if (!K) return;
      var k = tonSpielen.k || (tonSpielen.k = new K());
      if (k.state === 'suspended') k.resume();
      [[880, 0], [1175, 0.16]].forEach(function (t) {
        var o = k.createOscillator(), g = k.createGain(), ab = k.currentTime + t[1];
        o.type = 'sine'; o.frequency.value = t[0];
        g.gain.setValueAtTime(0.0001, ab); g.gain.exponentialRampToValueAtTime(0.18, ab + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, ab + 0.3);
        o.connect(g); g.connect(k.destination); o.start(ab); o.stop(ab + 0.32);
      });
    } catch (e) { /* ohne Ton geht es auch */ }
  }
  var probe = document.querySelector('[data-ton-probe]');
  if (probe) probe.addEventListener('click', tonSpielen);
  /**
   * Ton bei Neuem: Hinweise mit ton = true (neues Fax, neues Anliegen, neue Rechnung) werden je Modul gezählt. Steigt die Zahl gegenüber dem
   * zuletzt gemerkten Stand, ertönt der Ton – einmal je Browser (localStorage), auch wenn mehrere Tabs offen sind.
   */
  function tonPruefen() {
    var an = document.body.getAttribute('data-ton') === '1', laut = false;
    eintraege.forEach(function (e) {
      var pfad = e.getAttribute('data-hinweise'), s = stand[pfad], n = 0;
      if (!s || !s.ok) return;
      s.zeilen.forEach(function (z) { if (z.ton) n += z.zahl; });
      try {
        var k = 'ph-ton:' + wer + ':' + pfad, alt = localStorage.getItem(k);
        if (alt !== null && n > (parseInt(alt, 10) || 0)) laut = true;
        if (alt === null || String(n) !== alt) localStorage.setItem(k, String(n));
      } catch (x) { /* ohne Speicher kein Ton */ }
    });
    if (laut && an) tonSpielen();
  }
  function zeichnen() {
    tonPruefen();
    var summe = 0;
    var alle = [];
    var geantwortet = 0;
    eintraege.forEach(function (e) {
      var pfad = e.getAttribute('data-hinweise');
      var s = stand[pfad];
      var n = 0;
      var rot = false;
      if (s && s.ok) {
        geantwortet++;
        s.zeilen.forEach(function (z) {
          if (z.stufe === 'warn' || z.stufe === 'err') n += z.zahl;
          rot = rot || z.stufe === 'err';
          alle.push({ pfad: pfad, name: e.getAttribute('data-name') || '', z: z });
        });
      }
      summe += n;
      var a = e.querySelector('a');
      var marke = a.querySelector('.badge');
      if (n > 0) {
        if (!marke) { marke = document.createElement('span'); marke.className = 'badge'; a.appendChild(marke); }
        marke.textContent = n > 99 ? '99+' : String(n);
        marke.className = 'badge' + (rot ? '' : ' leise');
        marke.title = n === 1 ? '1 offener Punkt' : n + ' offene Punkte';
      } else if (marke) a.removeChild(marke);
    });
    teamZeichnen();
    document.title = (summe > 0 ? '(' + (summe > 99 ? '99+' : summe) + ') ' : '') + titel;
    heuteZeichnen(alle);
  }
  function reihe(teile) { return teile.length > 1 ? teile.slice(0, -1).join(', ') + ' und ' + teile[teile.length - 1] : teile.join(''); }
  /** Eine Zeile der Morgenübersicht (Aufbau wie StartSeite::zeile). teile = [{text, link}] ergibt statt einer klickbaren Zeile einzelne Links im Text. */
  function heuteZeile(klasse, pfad, titelText, kleinText, link, teile, knopfText) {
    var li = el('li', 'hz neu ' + klasse);
    var a = el(link && !teile ? 'a' : 'div');
    if (link && !teile) a.href = link;
    var ico = el('span', 'u-ico');
    var symbol = pfad ? document.querySelector('.menu-app[data-hinweise="' + pfad + '"] svg.ico') : null;
    if (symbol) ico.appendChild(symbol.cloneNode(true)); else if (window.Praxisherz && window.Praxisherz.symbol) ico.appendChild(window.Praxisherz.symbol('person'));
    var mitte = el('span', 'u-text');
    mitte.appendChild(el('strong', '', titelText));
    if (kleinText) mitte.appendChild(el('small', '', kleinText));
    if (teile) {
      var klein = el('small');
      teile.forEach(function (t, i) {
        if (i) klein.appendChild(document.createTextNode(i === teile.length - 1 ? ' und ' : ', '));
        var l = el('a', '', t.text); l.href = t.link; klein.appendChild(l);
      });
      klein.appendChild(document.createTextNode(' übernehmen'));
      mitte.appendChild(klein);
    }
    a.appendChild(ico); a.appendChild(mitte);
    if (link && !teile) { var k = el('span', 'hz-knopf', knopfText || 'Öffnen'); k.setAttribute('aria-hidden', 'true'); a.appendChild(k); }
    li.appendChild(a);
    return li;
  }
  /**
   * Morgenübersicht: Störungen und Fehlende stehen schon da (Basis); hier kommen die Hinweise der Module dazu, sobald jedes antwortet. Ein Modul,
   * das nicht antwortet, hält den Rest nicht auf und steht als leise Zeile darunter; „Alles erledigt“ erst, wenn alle geantwortet haben.
   */
  function heuteZeichnen(alle) {
    if (!heute) return;
    var ul = function (n) { return document.querySelector('#heute-' + n + ' ul'); };
    var wichtig = ul('wichtig'), leute = ul('team'), tun = ul('tun');
    var wartet = 0, stumm = [], ausfall = [], abgemeldet = false, laeuft = (heute.getAttribute('data-laeuft') || '').split('|').filter(Boolean), platz = null, arbeit = {};
    eintraege.forEach(function (e) {
      var s = stand[e.getAttribute('data-hinweise')];
      if (!s) { wartet++; return; }
      if (s.gesperrt) return;
      if (s.abgemeldet) { abgemeldet = true; return; }
      if (!s.ok || s.alt) {
        if (e.getAttribute('data-modul') === 'telefon' && langeStumm(e.getAttribute('data-hinweise'))) ausfall.push(e);
        else stumm.push(e.getAttribute('data-name') || '');
      }
      if (!s.ok || !s.heute) return;
      if (s.heute.laeuft && laeuft.indexOf(s.heute.laeuft) < 0) laeuft.unshift(s.heute.laeuft);
      platz = platz || (s.heute.platz ? { pfad: e.getAttribute('data-hinweise'), p: s.heute.platz } : null);
      s.heute.uebernehmen.forEach(function (u) { (arbeit[u.login] = arbeit[u.login] || []).push(u); });
    });
    var auftraege = null;
    eintraege.forEach(function (e) { var s = stand[e.getAttribute('data-hinweise')]; if (s && s.ok && s.auftraege) auftraege = s.auftraege; });
    auftragBox(auftraege);
    var ecke = null;
    eintraege.forEach(function (e) { var s = stand[e.getAttribute('data-hinweise')]; if (s && s.ok && s.ecke) ecke = s.ecke; });
    eckeZeichnen(ecke);
    var fokus = document.activeElement && heute.contains(document.activeElement) ? document.activeElement.getAttribute('href') : null;
    heute.querySelectorAll('li.neu').forEach(function (li) { li.remove(); });
    ausfall.forEach(function (e) {
      var admin = heute.hasAttribute('data-admin');
      wichtig.insertBefore(heuteZeile('err', e.getAttribute('data-hinweise'), 'Telefon in Praxisherz antwortet nicht', admin ? 'Bitte prüfen, ob noch Anrufe ankommen, und das Modul neu starten.' : 'Bitte den Admin rufen.', admin ? '/verwaltung/module#m-telefon' : ''), wichtig.firstChild);
    });
    // „vorrang“ (Warnzeichen eines Patienten) steht vor allem anderen, was dringend ist, auch vor den Störungen der Basis und einem stummen Telefon.
    alle.sort(function (x, y) { return rang[x.z.stufe] - rang[y.z.stufe] || (y.z.vorrang === true) - (x.z.vorrang === true); });
    // Aufträge und Nachrichten, jede mit eigenem Knopf; die Sammelzeile des Moduls entfällt dafür. Unter „Zu tun“ zuerst, unter „Jetzt wichtig“ hinter Patienten und Störungen.
    var auftragZeilen = function (err) {
      var sp = err ? wichtig : tun;
      (auftraege ? auftraege.fuer : []).forEach(function (z) { if ((z.stufe === 'err') === err) sp.insertBefore(auftragZeile(auftraege, z), sp.querySelector('.hz-leer')); });
    };
    auftragZeilen(false);
    alle.forEach(function (e) {
      var z = e.z;
      if (z.auftraege && auftraege || z.teamecke && ecke) return;
      if (z.stufe === 'ok' && !z.zahl) return;   // Erledigtes gehört nicht in die Übersicht
      // Nennt der Titel schon die Zahl („5 Aufgaben zu erledigen“), entfällt die Marke („5 offen“) – außer sie sagt mehr („2 dringend“, „1 wartet länger als einen Tag“).
      var mehr = !/^\d/.test(z.titel) || /^\d+ (?!offen$)/.test(z.marke);
      var klein = [z.marke && z.text.indexOf(z.marke) < 0 && mehr ? z.marke : '', z.text].filter(Boolean).join(' · ');
      var sp = z.stufe === 'err' ? wichtig : tun, zeile = heuteZeile(z.stufe || 'ok', e.pfad, z.titel, klein, z.link);
      if (z.vorrang && z.stufe === 'err') { zeile.classList.add('vorrang'); sp.insertBefore(zeile, sp.querySelector('li:not(.vorrang)')); } else sp.insertBefore(zeile, sp.querySelector('.hz-leer'));
    });
    auftragZeilen(true);
    // „Anna fehlt – 3 Aufgaben und 2 Anliegen übernehmen“: Die Zeile der Basis wird ersetzt, solange Module Arbeit dieser Person melden.
    leute.querySelectorAll('li[data-fehlt]').forEach(function (li) {
      var a = arbeit[li.getAttribute('data-fehlt')];
      li.hidden = !!a;
      if (!a) return;
      var name = li.querySelector('strong').textContent;
      leute.insertBefore(a.length === 1 ? heuteZeile('fehlt', '', name, a[0].text + ' übernehmen', a[0].link, null, 'Übernehmen') : heuteZeile('fehlt', '', name, '', '', a), li);
    });
    if (platz && !leute.querySelector('[data-platz]')) leute.appendChild(heuteZeile('platz', '', 'Sie: ' + platz.p.platz, platz.p.text, platz.pfad + '/'));
    document.getElementById('heute-team').hidden = !leute.children.length && !ecke;
    var leerW = wichtig.querySelector('.hz-leer'), leerT = tun.querySelector('.hz-leer');
    leerW.hidden = wichtig.querySelectorAll('li.hz').length > 0;
    leerT.hidden = tun.querySelectorAll('li.hz').length > 0;
    leerW.textContent = wartet ? 'Wird geladen …' : 'Nichts Dringendes.';
    leerT.textContent = wartet ? 'Wird geladen …' : (stumm.length || abgemeldet ? 'Sonst ist nichts offen.' : 'Alles erledigt.');
    heute.classList.toggle('nichts', !leerW.hidden && !leerT.hidden);
    if (!wartet) heute.removeAttribute('aria-busy');
    var gut = document.getElementById('heute-laeuft'), aus = document.getElementById('heute-stumm');
    gut.hidden = !laeuft.length;
    gut.lastElementChild.textContent = reihe(laeuft) + (laeuft.length > 1 ? ' laufen' : ' läuft');
    var fehlt = [];
    if (abgemeldet) fehlt.push('Sie sind abgemeldet. Bitte die Seite neu laden und anmelden.');
    if (stumm.length) fehlt.push(reihe(stumm) + (stumm.length > 1 ? ' antworten' : ' antwortet') + ' gerade nicht. Der Rest der Übersicht stimmt.');
    aus.hidden = !fehlt.length;
    aus.textContent = fehlt.join(' ');
    heuteKuerzen(tun, 6); heuteKuerzen(leute, 6);
    if (fokus) { var f = Array.prototype.filter.call(heute.querySelectorAll('a[href]'), function (x) { return x.getAttribute('href') === fokus; })[0]; if (f) f.focus(); }
  }
  /** Lange Spalten auf die ersten Zeilen kürzen, der Rest hinter „n weitere anzeigen“. Nie gekürzt: „Jetzt wichtig“, Arbeit zum Übernehmen, eigener Arbeitsplatz. */
  function heuteKuerzen(ul, max) {
    var alt = ul.querySelector('.hz-mehr'), mitFokus = !!alt && alt.contains(document.activeElement);
    if (alt) alt.remove();
    var zeilen = Array.prototype.filter.call(ul.querySelectorAll('li.hz'), function (li) { li.classList.remove('hz-zu'); return !li.hidden && !li.matches('.platz, .neu.fehlt, .auftrag'); });
    // Eine einzelne Zeile mehr lohnt den Knopf nicht.
    if (zeilen.length <= max + 1) return;
    var auf = ul.getAttribute('data-auf') === '1', rest = zeilen.slice(max);
    if (!auf) rest.forEach(function (li) { li.classList.add('hz-zu'); });
    var li = el('li', 'hz-mehr'), b = el('button', 'secondary small', auf ? 'Weniger anzeigen' : rest.length + ' weitere anzeigen');
    b.type = 'button'; b.setAttribute('aria-expanded', auf ? 'true' : 'false');
    b.addEventListener('click', function () { ul.setAttribute('data-auf', auf ? '0' : '1'); heuteKuerzen(ul, max); var n = ul.querySelector('.hz-mehr button'); if (n) n.focus(); });
    li.appendChild(b);
    ul.insertBefore(li, zeilen[zeilen.length - 1].nextSibling);
    if (mitFokus) b.focus();
  }
  /**
   * Kein Ausfall, sondern kein Zugang: ohne Recht (403) oder abgemeldet (401 bzw. Anmeldeseite).
   * Liefert true, wenn das zutrifft; die alten Hinweise dieses Moduls gelten dann nicht mehr.
   */
  function ohneZugang(pfad, r) {
    var ziel = r.redirected ? new URL(r.url, location.href).pathname : '';
    if (r.status === 401 || ziel === '/anmelden') stand[pfad] = { ok: false, zeilen: [], abgemeldet: true };
    else if (r.status === 403) stand[pfad] = { ok: false, zeilen: [], gesperrt: true };
    else return false;
    return true;
  }
  /**
   * Telefon ohne Antwort: Dann steht die Praxis vielleicht still, das gehört unter „Jetzt wichtig“ – aber erst nach zwei Minuten (Neustart, Update).
   * Gemerkt je Tab; klafft eine Lücke zwischen den Versuchen (Tab im Hintergrund, PC aus), zählt die Dauer neu.
   */
  var STUMM_AB = 120000, STUMM_LUECKE = 180000;
  function stummSeit(pfad, fehlt) {
    var k = 'ph-stumm:' + pfad, d = null, jetzt = Date.now();
    try {
      if (!fehlt) { sessionStorage.removeItem(k); return; }
      d = JSON.parse(sessionStorage.getItem(k) || 'null');
      sessionStorage.setItem(k, JSON.stringify({ ab: d && jetzt - d.zu < STUMM_LUECKE ? d.ab : jetzt, zu: jetzt }));
    } catch (e) { /* ohne Speicher bleibt es bei der leisen Zeile */ }
  }
  function langeStumm(pfad) { try { var d = JSON.parse(sessionStorage.getItem('ph-stumm:' + pfad) || 'null'); return !!d && d.zu - d.ab >= STUMM_AB; } catch (e) { return false; } }
  function stummMerken(pfad) { stummSeit(pfad, true); if (stand[pfad] && stand[pfad].ok) stand[pfad].alt = true; else stand[pfad] = { ok: false, zeilen: [] }; }
  function laden(frisch) {
    var hier = location.pathname;
    var offen = eintraege.length;
    eintraege.forEach(function (e) {
      var pfad = e.getAttribute('data-hinweise');
      if (!/^\/[a-z0-9-]{1,31}$/.test(pfad)) { offen--; return; }
      // Im Modul selbst und auf der Startseite immer frisch, sonst reicht die letzte Antwort dieses Tabs.
      var alt = frisch || heute || abmelden || hier.indexOf(pfad + '/') === 0 ? null : lesen(pfad);
      if (alt) { stand[pfad] = { ok: true, zeilen: alt }; offen--; return; }
      // Hängt ein Modul, gilt es nach zehn Sekunden als stumm; seine letzte Antwort bleibt stehen.
      var halt = window.AbortController ? new AbortController() : null;
      var uhr = halt ? setTimeout(function () { halt.abort(); }, 10000) : 0;
      fetch(pfad + '/hinweise' + (team ? '?team=1' : ''), { signal: halt ? halt.signal : undefined, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Praxisherz-Hintergrund': '1' } })
        .then(function (r) { return ohneZugang(pfad, r) ? 'ohne' : (r.ok ? r.json() : null); })
        .then(function (d) {
          if (d === 'ohne') return;
          var zeilen = pruefen(pfad, d);
          stempelPruefen(pfad, d);
          abmeldenPruefen(pfad, d);
          if (zeilen) { stand[pfad] = { ok: true, zeilen: zeilen, team: teamPruefen(pfad, d), heute: heutePruefen(pfad, d), auftraege: auftraegePruefen(pfad, d), ecke: eckePruefen(pfad, d) }; merken(pfad, zeilen); stummSeit(pfad, false); }
          else stummMerken(pfad);
        })
        .catch(function () { stummMerken(pfad); })
        // Auf der Startseite nach jeder Antwort zeichnen: Ein langsames Modul hält die anderen nicht auf.
        .then(function () { clearTimeout(uhr); offen--; if (offen <= 0 || heute) zeichnen(); });
    });
    if (offen <= 0) zeichnen();
  }
  laden(false);
  // Jede Minute nachsehen, solange der Tab sichtbar ist; beim Zurückkommen sofort.
  setInterval(function () { if (!document.hidden) laden(true); }, 60000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) laden(false); });
})();

// Suche in der Seitenleiste (Entwurf A, 28.11.2026): Seiten und Einstellungen aus dem mitgelieferten Index; für Vorgänge führt ein
// Treffer in die Suche des jeweiligen Moduls; Patienten kommen aus dem Verzeichnis der Basis (mit Recht). Strg/⌘ + K setzt den Cursor ins Feld,
// Pfeiltasten wählen, Enter öffnet, Esc schließt.
(function () {
  'use strict';
  var feld = document.getElementById('menu-suche'), liste = document.getElementById('menu-treffer'), roh = document.getElementById('menu-suchindex');
  if (!feld || !liste || !roh) return;
  var index;
  try { index = JSON.parse(roh.textContent || '{}'); } catch (e) { return; }
  var aktiv = -1;
  // Umlaute in beiden Schreibweisen gleich („töne“, „toene“), Bindestriche als Leerzeichen.
  function norm(t) { return String(t).toLowerCase().replace(/ä|ae/g, 'a').replace(/ö|oe/g, 'o').replace(/ü|ue/g, 'u').replace(/ß/g, 'ss').replace(/[-–\/]/g, ' '); }
  // Ein Suchwort passt auch ohne seine Endung („töne“ findet „Ton“, „karten“ findet „Karte“, „druckers“ findet „Drucker“).
  var ENDEN = ['en', 'er', 'es', 'e', 'n', 's'];
  function formen(w) {
    var out = [w];
    ENDEN.forEach(function (end) { if (w.length - end.length >= 3 && w.slice(-end.length) === end && out.indexOf(w.slice(0, -end.length)) < 0) out.push(w.slice(0, -end.length)); });
    return out;
  }
  // enden: womit das Wort im Text weitergehen darf ([''] = mit allem).
  function enthaelt(text, w, vor, enden) { return formen(w).some(function (f) { return enden.some(function (end) { return text.indexOf(vor + f + end) >= 0; }); }); }
  // Nur Wörter mit je einem Leerzeichen davor und dahinter: So lassen sich ganze Wörter und Wortanfänge finden.
  function woerter(t) { return ' ' + norm(t).replace(/[^a-z0-9]+/g, ' ') + ' '; }
  // Texte eines Eintrags, einmal je Seite vorbereitet: [Titel, Titel als Wörter, alles, alles als Wörter]. Bei einer Anwendung zählen ihre Stichwörter wie der Titel.
  function texte(e) {
    if (!e.texte) {
      var t = e[0] + (e[2] === 'Anwendung' ? ' ' + e[3] : ''), a = t + ' ' + (e[2] || '') + ' ' + (e[3] || '');
      e.texte = [norm(t), woerter(t), norm(a), woerter(a)];
    }
    return e.texte;
  }
  // Rang: 0 = ganze Wörter im Titel, 1 = Wortanfang im Titel, 2 = Wortanfang in Ort und Stichwörtern, 3 = mitten in einem Wort des Titels („rechnung“ in
  // „Abrechnung“), 4 = sonst, -1 = kein Treffer. Anleitungen gelten höchstens als 2: Sie stehen nie vor der Seite, um die es geht.
  var ALLES = [''], GANZ = [' '].concat(ENDEN.map(function (e) { return e + ' '; }));
  function rang(e, worte) {
    var t = texte(e), alle = function (text, vor, enden) { return worte.every(function (w) { return enthaelt(text, w, vor, enden); }); };
    if (!alle(t[2], '', ALLES)) return -1;
    var r = alle(t[1], ' ', GANZ) ? 0 : alle(t[1], ' ', ALLES) ? 1 : alle(t[3], ' ', ALLES) ? 2 : alle(t[0], '', ALLES) ? 3 : 4;
    return e[2] === 'Hilfe' ? Math.max(2, r) : r;
  }
  // Bei gleichem Rang: erst Seiten des Alltags, dann Einstellungen, zuletzt Anleitungen.
  function treffer(liste, worte, hoechstens) {
    var stufen = [];
    (liste || []).forEach(function (e) {
      var r = rang(e, worte), i = 3 * r + (e[2] === 'Hilfe' ? 2 : /einstellungen|einrichtung/i.test(e[0] + e[1]) ? 1 : 0);
      if (r >= 0) (stufen[i] = stufen[i] || []).push(e);
    });
    return [].concat.apply([], stufen.filter(Boolean)).slice(0, hoechstens);
  }
  // Was die Liste zeigt: Seiten sowie Funktionen und Einstellungen. Voran steht, was im Titel trifft; die Anleitung fällt auch bei vielen Treffern nicht heraus.
  function finden(worte) {
    var seiten = treffer(index.seiten, worte, 6), alle = treffer(index.einstellungen, worte, 999), einst = alle.slice(0, 10), hilfe = alle.filter(function (e) { return e[2] === 'Hilfe'; })[0];
    if (hilfe && einst.indexOf(hilfe) < 0) einst[9] = hilfe;
    var gruppen = [['Seiten', seiten], ['Funktionen und Einstellungen', einst]].filter(function (g) { return g[1].length; });
    return gruppen.length > 1 && rang(seiten[0], worte) > Math.max(1, rang(einst[0], worte)) ? gruppen.reverse() : gruppen;
  }
  function zeile(titel, ort, href) {
    var a = document.createElement('a');
    a.href = href; a.className = 'menu-treffer-zeile'; a.setAttribute('role', 'option');
    var t = document.createElement('span'); t.textContent = titel; a.appendChild(t);
    if (ort) { var o = document.createElement('small'); o.textContent = ort; a.appendChild(o); }
    return a;
  }
  function titel(text) { var p = document.createElement('p'); p.textContent = text; return p; }
  /*
   * Patienten aus dem Verzeichnis (nur mit dem Recht darauf, ab drei Zeichen): Der Server sucht, der Name steht im Körper der Anfrage und nie in der Adresse;
   * der Treffer öffnet die Patientenübersicht über die Kennung im Verzeichnis. Passt der Titel einer Seite oder Einstellung, steht die zuerst – sonst die Patienten.
   */
  var pat = { q: '', liste: [], laedt: false, uhr: 0, enter: false };
  var gewaehlt = false, sicher = false;                                      // mit den Pfeilen gewählt; Titel einer Seite oder Einstellung passt
  function patientenHolen(q) {
    if (!index.patienten || pat.q === q) return;
    pat.q = q; pat.liste = []; pat.enter = false; pat.laedt = q.length >= 3;
    clearTimeout(pat.uhr);
    if (!pat.laedt) return;
    pat.uhr = setTimeout(function () {
      fetch('/patienten/suche', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Praxisherz-Suche': '1' }, body: JSON.stringify({ q: q }) })
        .then(function (r) { return r.ok ? r.json() : null; }).catch(function () { return null; })
        .then(function (d) {
          if (pat.q !== q) return;                                           // inzwischen weitergetippt
          pat.laedt = false;
          pat.liste = (d && Array.isArray(d.treffer) ? d.treffer : []).filter(function (t) { return t && typeof t.id === 'number' && typeof t.name === 'string'; }).slice(0, 6);
          var enter = pat.enter, z = zeilen()[aktiv], vorher = z && gewaehlt ? z.href : '';
          pat.enter = false;
          if (liste.hidden && document.activeElement !== feld) return;
          zeigen();
          if (vorher) zeilen().some(function (a, i) { if (a.href !== vorher) return false; markieren(i); return gewaehlt = true; });
          // Enter kam vor den Treffern: nur öffnen, was eindeutig ist. Bei mehreren gleichen Namen erst zeigen, sonst öffnete sich ungesehen der falsche Patient.
          if (enter && pat.liste.length < 2 && zeilen()[aktiv]) window.location.href = zeilen()[aktiv].href;
        });
    }, 150);
  }
  function geburt(d) { var t = /^(\d{4})-(\d\d)-(\d\d)$/.exec(String(d || '')); return t ? '* ' + t[3] + '.' + t[2] + '.' + t[1] : ''; }
  function patienten() {
    if (!pat.liste.length) return;
    liste.appendChild(titel('Patienten'));
    pat.liste.forEach(function (p) { liste.appendChild(zeile(p.name, geburt(p.geburt), '/verwaltung/patienten?id=' + p.id + '&ansicht=uebersicht')); });
  }
  function zeigen() {
    var q = feld.value.trim(), worte = norm(q).split(/\s+/).filter(Boolean);
    liste.textContent = ''; aktiv = -1; gewaehlt = false;
    patientenHolen(q);
    if (!worte.length) { liste.hidden = true; return; }
    var gruppen = finden(worte);
    // „passt“ heißt: jedes Wort steht am Anfang eines Worts im Titel. Mitten im Wort zählt nicht („Laub“ ist nicht „Urlaub“), sonst stünden Namen hinten.
    sicher = gruppen.some(function (g) { return g[1].some(function (e) { var t = woerter(e[0]); return worte.every(function (w) { return enthaelt(t, w, ' ', ALLES); }); }); });
    if (!sicher) patienten();
    gruppen.forEach(function (g) { liste.appendChild(titel(g[0])); g[1].forEach(function (e) { liste.appendChild(zeile(e[0], e[2], e[1])); }); });
    if (sicher) patienten();
    if (q.length >= 2 && (index.vorgaenge || []).length) {
      liste.appendChild(titel('Vorgänge'));
      index.vorgaenge.forEach(function (v) { liste.appendChild(zeile('„' + q + '“ suchen', v[0], v[1].replace('%s', encodeURIComponent(q)))); });
    }
    if (!liste.children.length) { var leer = document.createElement('p'); leer.className = 'leer'; leer.textContent = pat.laedt ? 'Wird gesucht …' : 'Nichts gefunden.'; liste.appendChild(leer); }
    // Die Seitenleiste schneidet Überstehendes ab: Liste fest am Bildschirm unter dem Feld ausrichten.
    var r = feld.getBoundingClientRect();
    liste.style.left = Math.max(8, r.left) + 'px';
    liste.style.top = (r.bottom + 6) + 'px';
    liste.style.maxHeight = Math.max(160, window.innerHeight - r.bottom - 20) + 'px';
    liste.hidden = false;
    markieren(0);
  }
  function zeilen() { return [].slice.call(liste.querySelectorAll('a')); }
  function markieren(i) {
    var z = zeilen();
    if (!z.length) { aktiv = -1; return; }
    aktiv = (i + z.length) % z.length;
    z.forEach(function (a, n) { a.classList.toggle('an', n === aktiv); a.setAttribute('aria-selected', n === aktiv ? 'true' : 'false'); });
    var l = z[aktiv];
    if (l.offsetTop < liste.scrollTop) liste.scrollTop = l.offsetTop; else if (l.offsetTop + l.offsetHeight > liste.scrollTop + liste.clientHeight) liste.scrollTop = l.offsetTop + l.offsetHeight - liste.clientHeight;
  }
  feld.addEventListener('input', zeigen);
  feld.addEventListener('focus', function () { if (feld.value.trim()) zeigen(); });
  feld.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown') { e.preventDefault(); markieren(aktiv + 1); gewaehlt = true; }
    else if (e.key === 'ArrowUp') { e.preventDefault(); markieren(aktiv - 1); gewaehlt = true; }
    // Sind die Patienten noch unterwegs und passt keine Seite, wartet Enter auf sie (sonst öffnete ein Name eine zufällige Einstellung).
    else if (e.key === 'Enter' && pat.laedt && !sicher && !gewaehlt) { e.preventDefault(); pat.enter = true; }
    else if (e.key === 'Enter') { var z = zeilen(); if (z[aktiv]) { e.preventDefault(); window.location.href = z[aktiv].href; } }
    else if (e.key === 'Escape') { feld.value = ''; liste.hidden = true; feld.blur(); }
  });
  document.addEventListener('click', function (e) { if (!e.target.closest || !e.target.closest('.menu-suche')) liste.hidden = true; });
  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey && (e.key === 'k' || e.key === 'K')) { e.preventDefault(); feld.focus(); feld.select(); }
  });
})();

// Sprungziel (#anker, z. B. aus „Zeigen“ im Kasten „Auf dieser Seite noch offen“): eingeklappte Abschnitte öffnen.
(function () {
  'use strict';
  function oeffnen() {
    var id = '';
    try { id = decodeURIComponent((window.location.hash || '').slice(1)); } catch (e) { return; }
    if (!id || !/^[A-Za-z][\w-]*$/.test(id)) return;
    var ziel = document.getElementById(id);
    for (var e = ziel; e; e = e.parentElement) if (e.tagName === 'DETAILS') e.open = true;
    // Ziel ist eine Hülle um eine Ausklappzeile (z. B. „Hinweise“ in Mein Konto): diese öffnen.
    if (ziel && ziel.tagName !== 'DETAILS' && ziel.firstElementChild && ziel.firstElementChild.tagName === 'DETAILS') ziel.firstElementChild.open = true;
    if (!ziel) return;
    // Ein verstecktes Feld lässt sich nicht zeigen: dann der nächste sichtbare Rahmen.
    while (ziel.parentElement && !ziel.getClientRects().length) ziel = ziel.parentElement;
    ziel.scrollIntoView({ block: ziel.offsetHeight > window.innerHeight * .6 ? 'start' : 'center' });
    // Kurz hervorheben, damit das gesuchte Feld ins Auge fällt; ein Eingabefeld bekommt auch die Schreibmarke.
    var feld = /^(INPUT|SELECT|TEXTAREA)$/.test(ziel.tagName) ? ziel : (ziel.tagName === 'LABEL' ? ziel.querySelector('input, select, textarea') : null);
    if (feld && !feld.disabled && feld.type !== 'hidden') feld.focus({ preventScroll: true });
    ziel.classList.add('ziel-da');
    setTimeout(function () { ziel.classList.remove('ziel-da'); }, 2600);
  }
  window.addEventListener('hashchange', oeffnen);
  // Bestätigungs- und Anmeldeseite: Der Browser behält den Anker beim Weiterleiten in der Adresse. Er geht mit, damit man danach am Feld steht.
  if (/^\/(bestaetigen|anmelden)$/.test(location.pathname) && /^#[A-Za-z][\w-]{0,60}$/.test(location.hash) && !/^#(launch|uebergabe)/.test(location.hash)) {
    Array.prototype.forEach.call(document.querySelectorAll('input[name="weiter"]'), function (f) { if (f.value.indexOf('#') < 0) f.value += location.hash; });
    Array.prototype.forEach.call(document.querySelectorAll('[data-next]'), function (f) { var z = f.getAttribute('data-next') || '/'; if (z.indexOf('#') < 0) f.setAttribute('data-next', z + location.hash); });
    Array.prototype.forEach.call(document.querySelectorAll('form[action*="weiter="]'), function (f) {
      f.setAttribute('action', f.getAttribute('action').replace(/([?&]weiter=)([^&#]*)/, function (g, a, b) { return b.indexOf('%23') >= 0 ? g : a + b + encodeURIComponent(location.hash); }));
    });
    return;
  }
  oeffnen();
})();

/*
 * Wege zu Einstellungen: Steht in einer Meldung oder einem Hinweis „Einrichtung → Verbindungen → SMS“, wird daraus ein Link genau dorthin
 * (Tabelle Ziele::ALLE der Basis, mitgeliefert in #ph-wege; Wunsch des Nutzers 21.12.2026). Gilt für alle Seiten im Rahmen und auch für Meldungen, die
 * erst später erscheinen. Wer dort kein Recht hat, liest bei Fehlern „Bitte den Admin fragen“. Nicht in Knöpfen, Links, Feldern und [data-ohne-wege].
 */
(function () {
  'use strict';
  var quelle = document.getElementById('ph-wege'), wege = {};
  if (!quelle) return;
  try { wege = JSON.parse(quelle.textContent || '{}'); } catch (e) { return; }
  var namen = Object.keys(wege);   // längste zuerst (vom Server sortiert)
  var AUS = 'a, button, script, style, textarea, input, select, option, code, pre, nav, summary, [contenteditable], [data-ohne-wege]';
  /** Erster Weg im Text ab Stelle „ab“ (an derselben Stelle der längste), sonst null. */
  function finde(text, ab) {
    var best = null;
    for (var i = 0; i < namen.length; i++) {
      var pos = text.indexOf(namen[i], ab);
      if (pos >= 0 && (!best || pos < best.pos)) best = { pos: pos, name: namen[i] };
    }
    return best;
  }
  function hier(adresse) { return adresse.indexOf('#') < 0 && adresse === location.pathname + location.search; }
  function verlinken(wurzel) {
    if (!wurzel || (wurzel.textContent || '').indexOf('→') < 0) return;
    var w = document.createTreeWalker(wurzel, NodeFilter.SHOW_TEXT), knoten = [], n;
    while ((n = w.nextNode())) if (n.nodeValue.indexOf('→') >= 0 && n.parentElement && !n.parentElement.closest(AUS)) knoten.push(n);
    knoten.forEach(function (t) {
      var f, ab = 0, fremd = false, vater = t.parentElement;
      // Den Text nur anfassen, wenn wirklich ein Link hineinkommt: Jede Änderung ruft den Beobachter unten wieder auf. Ohne Recht oder auf der
      // Seite selbst bleibt der Weg deshalb unverändert stehen, sonst liefe das ohne Ende.
      while ((f = finde(t.nodeValue, ab))) {
        var adresse = wege[f.name];
        if (!adresse || hier(adresse)) { if (!adresse) fremd = true; ab = f.pos + f.name.length; continue; }
        // In Flex-Zeilen (Haken mit Text) würde der Link den Satz in Spalten zerlegen: Text vorher zusammenhalten.
        if (/flex|grid/.test(vater.ownerDocument.defaultView.getComputedStyle(vater).display)) {
          var halt = vater.ownerDocument.createElement('span');
          vater.insertBefore(halt, t); halt.appendChild(t); vater = halt;
        }
        var rest = t.splitText(f.pos), mehr = /^-[A-Za-zÄÖÜäöüß]+/.exec(rest.nodeValue.slice(f.name.length));      // „… → KI-Anbieter“: das ganze Wort
        var danach = rest.splitText(f.name.length + (mehr ? mehr[0].length : 0)), a = vater.ownerDocument.createElement('a');
        a.href = adresse; a.className = 'ziel'; a.textContent = rest.nodeValue;
        if (vater.ownerDocument !== document) a.target = '_top';
        rest.parentNode.replaceChild(a, rest);
        t = danach; ab = 0;
      }
      var meldung = fremd ? vater.closest('p.error, .error, [role="alert"]') : null;
      if (meldung && !/Admin/.test(meldung.textContent)) meldung.appendChild(document.createTextNode(' Bitte den Admin fragen.'));
    });
  }
  window.Praxisherz = window.Praxisherz || {};   // das Bauteil selbst folgt weiter unten in dieser Datei
  window.Praxisherz.verlinken = verlinken;
  /** Adresse zu einem Weg aus Ziele::ALLE („Einrichtung → Verbindungen → SMS“); '' = kein Recht dort. */
  window.Praxisherz.weg = function (name) { return wege[name] || ''; };
  function los() {
    verlinken(document.querySelector('main'));
    if (window.MutationObserver) new MutationObserver(function (l) {
      l.forEach(function (m) {
        if (m.type === 'characterData') { if (m.target.parentElement) verlinken(m.target.parentElement); return; }
        Array.prototype.forEach.call(m.addedNodes, function (k) { if (k.nodeType === 1) verlinken(k); else if (k.nodeType === 3 && k.parentElement) verlinken(k.parentElement); });
      });
    }).observe(document.body, { childList: true, subtree: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', los); else los();
})();

/*
 * Warnung vor der Abmeldung (Entwurf A, 28.11.2026): Zwei Minuten vorher erscheint oben eine Leiste mit „Angemeldet bleiben“.
 * Die Restzeit kommt vom Server (GET /sitzung/stand, verlängert nicht), denn Arbeit in eingebetteten Ansichten oder in einem
 * anderen Tab zählt dort mit. Gemerkte Geräte (data-sitzung fehlt) bekommen keine Warnung.
 */
(function () {
  var grenze = parseInt(document.body.getAttribute('data-sitzung') || '0', 10);
  if (!grenze || !window.fetch) return;
  var VORHER = 120;
  var leiste = null;
  var ende = 0;          // Zeitpunkt der Abmeldung laut Server (ms)
  var uhr = null;
  var naechste = null;   // genau eine geplante Nachfrage (sonst vervielfachen sie sich mit jeder Antwort)
  function spaeter(ms) { if (naechste) clearTimeout(naechste); naechste = setTimeout(function () { naechste = null; fragen(false); }, ms); }
  function zur_anmeldung() { location.href = '/anmelden?weiter=' + encodeURIComponent(location.pathname + location.search); }
  function weg() { if (leiste) { leiste.remove(); leiste = null; } if (uhr) { clearInterval(uhr); uhr = null; } }
  function zeigen() {
    if (!leiste) {
      leiste = document.createElement('div');
      leiste.className = 'sitzung-leiste';
      leiste.setAttribute('role', 'alert');
      var text = document.createElement('span');
      text.className = 'sl-text';
      var knopf = document.createElement('button');
      knopf.type = 'button';
      knopf.className = 'primary small';
      knopf.textContent = 'Angemeldet bleiben';
      knopf.addEventListener('click', function () { fragen(true); });
      leiste.appendChild(text); leiste.appendChild(knopf);
      document.body.appendChild(leiste);
      knopf.focus();
    }
    var t = leiste.querySelector('.sl-text');
    function schreiben() {
      var rest = Math.max(0, Math.round((ende - Date.now()) / 1000));
      if (rest <= 0) { zur_anmeldung(); return; }
      var wann = rest > 90 ? 'In 2 Minuten' : (rest > 45 ? 'In einer Minute' : 'In ' + rest + ' Sekunden');
      t.textContent = '';
      var stark = document.createElement('strong');
      stark.textContent = wann + ' werden Sie abgemeldet.';
      t.appendChild(stark);
      t.appendChild(document.createTextNode(' Sie haben eine Weile nichts angeklickt.'));
    }
    schreiben();
    if (!uhr) uhr = setInterval(schreiben, 1000);
  }
  function planen(rest) {
    ende = Date.now() + rest * 1000;
    if (rest <= VORHER) zeigen(); else weg();
    // Nächste Nachfrage kurz vor der Warnzeit, sonst alle 20 Sekunden, solange die Leiste steht.
    spaeter(Math.max(15, rest <= VORHER ? 20 : rest - VORHER - 5) * 1000);
  }
  function fragen(bleiben) {
    fetch('/sitzung/stand' + (bleiben ? '?bleiben=1' : ''), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { if (r.status === 401) { zur_anmeldung(); return null; } return r.ok ? r.json() : null; })
      .then(function (d) { if (d && typeof d.rest === 'number') planen(d.rest); else if (d !== null) spaeter(60000); })
      .catch(function () { spaeter(60000); });
  }
  // Nach dem Laden der Seite ist die Sitzung frisch: erst kurz vor der Warnzeit nachfragen.
  spaeter(Math.max(15, grenze - VORHER - 5) * 1000);
})();

/*
 * Anmeldung mit Mitarbeiterkarte (Karten.php).
 * Anmeldeseite: fragt alle zwei Sekunden, ob auf dem Leser dieses PCs eine geprüfte Karte liegt; dann meldet der Server an.
 * Angemeldet mit Karte (data-karte): fragt alle drei Sekunden die Sitzung ab; nach dem Abnehmen der Karte ist sie beendet,
 * und die Seite wechselt sofort zur Anmeldung (keine Patientendaten bleiben stehen).
 */
(function () {
  if (!window.fetch) return;
  var kasten = document.querySelector('[data-karte-anmeldung]');
  if (kasten) {
    var erneut = false, fertig = false;
    var knopf = kasten.querySelector('[data-karte-erneut]');
    if (knopf) knopf.addEventListener('click', function () { erneut = true; knopf.disabled = true; fragen(); });
    var fragen = function () {
      if (fertig) return;
      var daten = new URLSearchParams();
      daten.set('weiter', kasten.getAttribute('data-weiter') || '/');
      if (erneut) daten.set('erneut', '1');
      fetch('/anmelden/karte', { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body: daten })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) {
          if (!d || fertig) return;
          if (d.ok) { fertig = true; location.href = d.weiter || '/'; return; }
          // Karte aufgelegt, abgenommen oder Passwort nötig: Seite neu holen (als GET, auch nach einem falschen Passwort).
          if (typeof d.stand === 'string' && d.stand !== kasten.getAttribute('data-stand')) { fertig = true; location.href = location.pathname + location.search; }
        })
        .catch(function () { /* Server kurz nicht erreichbar: nächster Versuch folgt */ });
    };
    setInterval(fragen, 2000);
    fragen();
    sofortBeiRueckkehr(fragen);
    return;
  }
  if (document.body.getAttribute('data-karte') !== '1' || window.top !== window) return;
  var weg = false;
  var pruefen = function () {
    if (weg) return;
    fetch('/sitzung/stand', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) {
        if (r.status !== 401 || weg) return;
        weg = true;
        location.href = '/anmelden?wechsel=1';     // Karte abgenommen = Wechsel: die nächste Person beginnt auf ihrer Startseite
      })
      .catch(function () { /* Netz kurz weg: weiter fragen */ });
  };
  setInterval(pruefen, 3000);
  sofortBeiRueckkehr(pruefen);

  // Liegt der Browser hinter T2med oder ist er verkleinert, bremst er die Abfragen (bis zu einer Minute). Sobald er wieder
  // sichtbar wird oder den Fokus bekommt, gleich nachfragen – so steht nach einem Kartenwechsel nie die vorige Person da.
  function sofortBeiRueckkehr(f) {
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') f(); });
    window.addEventListener('focus', f);
    window.addEventListener('pageshow', function (e) { if (e.persisted) f(); });
  }
})();

// Mobile Ansicht (Entwurf B „Leiste unten“, 29.11.2026): Die Leiste unten zeigt Start, die ersten drei Anwendungen in der Reihenfolge der
// Seitenleiste und „Mehr“ (= Seitenleiste als ganze Seite). Erkennung: Bildschirmbreite (CSS, bis 760 px). Wer am Handy oder Tablet lieber die
// PC-Ansicht möchte, schaltet unter „Mehr“ um; das wird je Gerät im Browser gemerkt.
(function () {
  'use strict';
  var leiste = document.querySelector('nav.mnav'), seite = document.querySelector('aside.side');
  if (!leiste || !seite) return;
  var meta = document.querySelector('meta[name="viewport"]');
  var schalter = seite.querySelector('[data-ansicht]');
  var KLEIN = 760;
  function pc() { try { return localStorage.getItem('ph-ansicht') === 'pc'; } catch (e) { return false; } }
  function kleinesGeraet() { return Math.min(window.screen.width, window.screen.height) <= KLEIN || window.matchMedia('(max-width: ' + KLEIN + 'px)').matches; }
  function anwenden() {
    // PC-Ansicht auf einem kleinen Gerät: Seite in fester Breite zeichnen, der Browser verkleinert sie (zoombar).
    if (meta) meta.setAttribute('content', pc() ? 'width=1280' : 'width=device-width, initial-scale=1');
    if (!schalter) return;
    schalter.hidden = !(pc() || kleinesGeraet());
    schalter.textContent = pc() ? 'Mobile Ansicht verwenden' : 'PC-Ansicht verwenden';
  }
  if (schalter) schalter.addEventListener('click', function () {
    try { if (pc()) localStorage.removeItem('ph-ansicht'); else localStorage.setItem('ph-ansicht', 'pc'); } catch (e) { /* ohne Speicher bleibt es bei der Erkennung */ }
    document.body.classList.remove('menu-auf');
    anwenden();
  });
  anwenden();

  // „Mehr“ öffnet und schließt die Seitenleiste; Esc und ein Klick auf einen Eintrag schließen sie.
  var mehr = leiste.querySelector('[data-mnav-mehr]');
  function menue(auf) {
    document.body.classList.toggle('menu-auf', auf);
    mehr.setAttribute('aria-expanded', auf ? 'true' : 'false');
    if (auf) seite.scrollTop = 0;
  }
  mehr.addEventListener('click', function () { menue(!document.body.classList.contains('menu-auf')); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') menue(false); });
  window.addEventListener('resize', function () { if (window.innerWidth > KLEIN) menue(false); });

  // Reihenfolge und Zähler aus der Seitenleiste übernehmen (dort sortiert jede Person selbst; Zähler setzt die Hinweis-Abfrage).
  var plaetze = [].slice.call(leiste.querySelectorAll('a[data-mnav-app]'));
  function abgleichen() {
    var alle = [].slice.call(seite.querySelectorAll('[data-menu="anwendungen"] .menu-app > a'));
    var apps = alle.slice(0, plaetze.length);
    var hier = location.pathname;
    // Ist die gerade geöffnete Anwendung nicht unter den ersten, nimmt sie den letzten Platz ein (man sieht, wo man ist).
    var offen = alle.filter(function (a) { var h = a.getAttribute('href'); return hier === h.replace(/\/$/, '') || hier.indexOf(h) === 0; })[0];
    if (offen && apps.indexOf(offen) < 0 && apps.length) apps[apps.length - 1] = offen;
    plaetze.forEach(function (ziel, i) {
      var quelle = apps[i];
      if (!quelle) { ziel.hidden = true; return; }
      var href = quelle.getAttribute('href');
      ziel.hidden = false;
      if (ziel.getAttribute('href') !== href) {
        ziel.setAttribute('href', href);
        var altes = ziel.querySelector('svg'), neues = quelle.querySelector('svg');
        if (altes && neues) ziel.replaceChild(neues.cloneNode(true), altes);
        var name = quelle.querySelector('span');
        ziel.querySelector('small').textContent = name ? name.textContent : '';
      }
      var an = hier === href.replace(/\/$/, '') || hier.indexOf(href) === 0;
      ziel.classList.toggle('an', an);
      if (an) ziel.setAttribute('aria-current', 'page'); else ziel.removeAttribute('aria-current');
      var alt = ziel.querySelector('.badge'), marke = quelle.querySelector('.badge');
      if (alt) ziel.removeChild(alt);
      if (marke) ziel.appendChild(marke.cloneNode(true));
    });
    var irgendeine = plaetze.some(function (z) { return !z.hidden && z.classList.contains('an'); });
    mehr.classList.toggle('an', !irgendeine && hier !== '/');
  }
  abgleichen();
  // Zähler und Reihenfolge ändern sich nachträglich (Hinweis-Abfrage, Ziehen): Seitenleiste beobachten.
  if (window.MutationObserver) new MutationObserver(abgleichen).observe(seite.querySelector('nav.menu') || seite, { childList: true, subtree: true });
})();

// Platzhalter-Knöpfe (Praxis → Öffnungszeiten → Aushang): {{…}} an der Schreibmarke ins zuletzt benutzte Textfeld einsetzen.
(function () {
  var ziel = document.querySelector('textarea[data-platzhalter-ziel]');
  document.querySelectorAll('textarea[data-platzhalter-ziel]').forEach(function (t) { t.addEventListener('focus', function () { ziel = t; }); });
  document.querySelectorAll('[data-einfuegen]').forEach(function (k) {
    k.addEventListener('click', function () {
      if (!ziel) return;
      var p = k.getAttribute('data-einfuegen'), a = ziel.selectionStart, b = ziel.selectionEnd;
      if (typeof a !== 'number') { a = b = ziel.value.length; }
      ziel.value = ziel.value.slice(0, a) + p + ziel.value.slice(b);
      ziel.focus();
      ziel.selectionStart = ziel.selectionEnd = a + p.length;
    });
  });
})();

// Gemeinsame Symbole und die Marke „T2med“ für Skripte der Module (gleiche Zeichnungen wie core/php/Symbole.php, aus /assets/symbole.svg).
(function () {
  'use strict';
  var NS = 'http://www.w3.org/2000/svg';
  window.Praxisherz = window.Praxisherz || {};
  /** <svg class="ico"> mit dem Symbol; name nur Kleinbuchstaben, Ziffern und Bindestrich. */
  // Handynummer der Form nach gültig? Gleich wie auf dem Server (Connections::mobil, PraxisherzModul::handy): +49 15x/16x/17x, Ausland nur der Form nach.
  window.Praxisherz.handy = function (roh) {
    var n = String(roh || '').trim().replace(/[\s\/().-]/g, '');
    if (n.indexOf('00') === 0) n = '+' + n.slice(2); else if (n.charAt(0) === '0') n = '+49' + n.slice(1);
    if (!/^\+[1-9][0-9]{7,14}$/.test(n)) return '';
    return n.indexOf('+49') === 0 && !/^\+491[567][0-9]{7,10}$/.test(n) ? '' : n;
  };
  // Knöpfe, die eine SMS auslösen: data-handy="feld[,feld]" nennt die Felder des Formulars mit der Nummer (das erste ausgefüllte gilt, bei
  // Auswahlpunkten der gewählte). Ohne gültige Handynummer ist der Knopf ausgegraut; warum, steht einmal je Formular lesbar unter den Knöpfen
  // (ein title erscheint am Touch-Bildschirm nicht), mit „Eintragen“ zum Feld. Ist kein Feld zu sehen (noch kein Patient gewählt), steht nichts da.
  (function () {
    var HINWEIS = 'Bitte eine gültige Handynummer eintragen, z. B. 0170 1234567.';
    function wert(form, namen) {
      for (var i = 0; i < namen.length; i++) {
        var f = form.elements[namen[i]];
        if (!f) continue;
        var v = f.tagName ? f.value : (Array.prototype.filter.call(f, function (x) { return x.checked; })[0] || {}).value;
        if (v && String(v).trim() !== '') return String(v);
      }
      return '';
    }
    /** Das Feld zum Eintragen: das erste sichtbare Textfeld aus data-handy. */
    function feldVon(form, namen) {
      for (var i = 0; i < namen.length; i++) {
        var f = form.elements[namen[i]];
        if (f && f.tagName === 'INPUT' && !/^(hidden|radio|checkbox)$/.test(f.type) && !f.disabled && !f.readOnly && f.getClientRects().length) return f;
      }
      return null;
    }
    function zeile(form) {
      var knopf = Array.prototype.filter.call(form.elements, function (k) { return k.tagName === 'BUTTON' && k.dataset.handy && k.dataset.handyZu === '' && k.disabled && k.getClientRects().length; })[0];
      var feld = knopf ? feldVon(form, knopf.dataset.handy.split(',')) : null, z = form.phHandyFehlt;
      if (!feld) { if (z) z.hidden = true; if (knopf) knopf.removeAttribute('aria-describedby'); return; }
      if (!z || !z.isConnected) {
        z = form.phHandyFehlt = document.createElement('small'); z.className = 'handy-fehlt muted'; z.id = 'handy-fehlt-' + (++laufend);
        z.append('Für SMS fehlt eine gültige Handynummer. ');
        var hin = document.createElement('button'); hin.type = 'button'; hin.className = 'link'; hin.textContent = 'Eintragen';
        hin.addEventListener('click', function () { var f = feldVon(form, form.phHandyNamen); if (f) { f.focus(); f.scrollIntoView({ block: 'nearest' }); } });
        z.appendChild(hin);
        // hinter die Reihe der Knöpfe; steht der Knopf allein im Formular, gleich dahinter
        var reihe = knopf.parentElement;
        (reihe && reihe !== form && reihe.closest('form') === form ? reihe : knopf).insertAdjacentElement('afterend', z);
      }
      form.phHandyNamen = knopf.dataset.handy.split(',');
      z.hidden = false; knopf.setAttribute('aria-describedby', z.id);
    }
    var laufend = 0;
    function pruefen(knopf) {
      var form = knopf.form;
      if (!form) return;
      var gut = window.Praxisherz.handy(wert(form, knopf.dataset.handy.split(','))) !== '';
      if (knopf.dataset.handyZu === undefined) { knopf.dataset.handyZu = knopf.disabled ? '1' : ''; knopf.dataset.handyTitel = knopf.title || ''; }
      if (knopf.dataset.handyZu === '1') return;   // schon vom Server gesperrt (z. B. SMS nicht eingerichtet)
      knopf.disabled = !gut;
      knopf.title = gut ? knopf.dataset.handyTitel : HINWEIS;
    }
    function alle(wurzel) {
      var formen = [];
      Array.prototype.forEach.call((wurzel || document).querySelectorAll('button[data-handy]'), function (k) { pruefen(k); if (k.form && formen.indexOf(k.form) < 0) formen.push(k.form); });
      formen.forEach(function (form) { zeile(form); beobachten(form); });
    }
    /** Kontaktfelder in der Patientenkarte erscheinen erst mit dem Patienten (und verschwinden mit ihm), ohne dass jemand tippt. */
    function beobachten(form) {
      if (!window.ResizeObserver || form.phHandyFeld) return;
      form.phHandyFeld = new ResizeObserver(function () { zeile(form); });
      Array.prototype.forEach.call(form.elements, function (k) {
        if (k.tagName === 'BUTTON' && k.dataset.handy) k.dataset.handy.split(',').forEach(function (n) { var f = form.elements[n]; if (f && f.tagName === 'INPUT') form.phHandyFeld.observe(f); });
      });
    }
    document.addEventListener('input', function (e) { if (e.target && e.target.form) alle(e.target.form); });
    document.addEventListener('change', function (e) { if (e.target && e.target.form) alle(e.target.form); });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { alle(); }); else alle();
    window.Praxisherz.handyPruefen = alle;
  })();

  window.Praxisherz.symbol = function (name, klasse) {
    var svg = document.createElementNS(NS, 'svg');
    svg.setAttribute('class', klasse || 'ico');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    var use = document.createElementNS(NS, 'use');
    use.setAttribute('href', '/assets/symbole.svg#' + String(name).replace(/[^a-z0-9-]/g, ''));
    svg.appendChild(use);
    return svg;
  };
  /**
   * Patientenkarte der Basis (wie PraxisherzModul::patientKarte): o = {name (oder nachname, vorname = „Mustermann, Max“), info („geb. … · Nr. …“), t2med, quelle, akte, etikett, nummer, modul, csrf, id, klasse, knoepfe: [Elemente]}.
   * Bei Patienten aus T2med rot mit großem Herz; quelle 'telefonbuch' = grau mit Telefonbuch-Symbol, 'hand' = grau mit Person („Von Hand“).
   * Mit Patientennummer, modul und csrf öffnet ein Klick auf das linke Feld oder den Namen die Akte in T2med – bei T2med immer, sonst mit akte: true
   * oder quelle 'telefonbuch'. Rechts die Knöpfe (zuletzt immer Praxisherz.patientWeg). Mit geburtsdatum (oder „geb. TT.MM.JJJJ“ in info) bzw. Nummer
   * ergänzt sich die Karte selbst (Praxisherz.karteWer); ohne und vorgang wie in PraxisherzModul::patientKarte.
   */
  window.Praxisherz.patientKarte = function (o) {
    o = o || {};
    var nr = String(o.nummer || '').replace(/^0+/, '');
    var buch = !o.t2med && o.quelle === 'telefonbuch';
    var akte = (!!o.t2med || !!o.akte || buch) && /^[1-9][0-9]{0,11}$/.test(nr) && /^[a-z][a-z0-9-]{1,28}$/.test(o.modul || '') && !!o.csrf;
    var k = document.createElement('section');
    k.className = 'patient-karte' + (akte ? ' mit-akte' : '') + (o.klasse ? ' ' + o.klasse : '');
    if (o.id) k.id = o.id;
    k.setAttribute('aria-label', 'Patient');
    if (akte) { k.setAttribute('data-pk-nummer', nr); k.setAttribute('data-pk-modul', o.modul); k.setAttribute('data-pk-csrf', o.csrf); }
    var marke = document.createElement(akte ? 'button' : 'div');
    marke.className = 'pk-marke' + (akte ? ' pk-akte' : '') + (o.t2med ? '' : ' neutral') + (buch ? ' buch' : '');
    if (akte) { marke.type = 'button'; marke.title = 'Patientenakte in T2med öffnen'; } else if (o.t2med) marke.title = 'Patient aus T2med übergeben';
    marke.appendChild(window.Praxisherz.symbol(o.t2med ? 'herz-voll' : (buch ? 'adressbuch' : 'person'), 'ico ' + (o.t2med ? 'pk-herz' : 'pk-person')));
    var et = document.createElement('span'); et.textContent = o.t2med ? 'T2med' : ((o.etikett === 'Telefonbuch' ? 'Verzeichnis' : o.etikett) || (buch ? 'Verzeichnis' : (o.quelle === 'hand' ? 'Von Hand' : 'Patient'))); marke.appendChild(et);
    if (!akte && buch) marke.title = 'Patient aus dem Verzeichnis';
    if (akte) { var ak = document.createElement('small'); ak.className = 'pk-akte-text'; ak.textContent = 'Akte öffnen'; marke.appendChild(ak); }
    k.appendChild(marke);
    var text = document.createElement('div'); text.className = 'pk-text';
    var name = document.createElement('strong'); name.textContent = [o.nachname, o.vorname].filter(Boolean).join(', ') || o.name || '';
    if (akte) { var b = document.createElement('button'); b.type = 'button'; b.className = 'pk-name pk-akte'; b.title = 'Patientenakte in T2med öffnen'; b.appendChild(name); text.appendChild(b); }
    else text.appendChild(name);
    var info = document.createElement('span'); info.className = 'pk-info'; info.textContent = String(o.info || '').replace(/\bPatientennummer /g, 'Nr. '); text.appendChild(info);
    k.appendChild(text);
    if (o.knoepfe && o.knoepfe.length) {
      // Reihenfolge überall gleich: Aktionen des Moduls, zuletzt die Mülltonne.
      o.knoepfe = o.knoepfe.filter(Boolean).sort(function (a, b) { return (a.classList.contains('pk-weg') ? 1 : 0) - (b.classList.contains('pk-weg') ? 1 : 0); });
      var kn = document.createElement('div'); kn.className = 'pk-knoepfe';
      o.knoepfe.forEach(function (e) { if (e) kn.appendChild(e); });
      k.appendChild(kn);
    }
    if (o.sicher !== false) window.Praxisherz.karteWer(k, { nummer: nr, vorname: o.nachname ? o.vorname : '', nachname: o.nachname || o.name,
      geburtsdatum: o.geburtsdatum || (/geb\. (\d{1,2}\.\d{1,2}\.\d{4})/.exec(o.info || '') || [])[1] || '' }, { von: o.modul, marke: o.csrf, ohne: o.ohne, vorgang: o.vorgang });
    return k;
  };
  /** Knopf „Patient entfernen“ (Mülltonne) für die Patientenkarte. */
  window.Praxisherz.patientWeg = function (titel) {
    var b = document.createElement('button');
    b.type = 'button'; b.className = 'pk-knopf pk-weg pk-symbol';
    b.title = titel || 'Patient entfernen'; b.setAttribute('aria-label', b.title);
    b.appendChild(window.Praxisherz.symbol('loeschen'));
    return b;
  };
  /**
   * „Akte öffnen“ hat nicht geklappt (Antwort j von POST /arbeitsplatz/akte, status = HTTP): Die Meldung bleibt bei „bei“ stehen. Ist dieser PC noch
   * nicht erkannt (j.waehlen), stehen beide Wege als Knopf daneben: über den Agent erkennen (kommt auf dieselbe Seite zurück) oder von Hand wählen.
   */
  window.Praxisherz.akteFehler = function (j, bei, status) {
    j = j || {};
    var m = window.Praxisherz.meldung(j.waehlen ? 'Dieser PC ist noch nicht erkannt.' : (j.error || 'Akte öffnen nicht möglich' + (status ? ' (HTTP ' + status + ')' : '') + '.'), false, bei);
    if (!j.waehlen) return m;
    // Zurück auf diese Seite, aber nie mit einem Suchtext (Name) in der Adresse, die durch den Agent geht
    var u = new URL(location.href); ['q', 'suche', 'name', 'vorname', 'nachname', 'waehlen', 'nr', 'nummer', 'geburtsdatum'].forEach(function (k) { u.searchParams.delete(k); });
    var knopf = function (text, ziel, klasse) { var a = document.createElement('a'); a.className = 'button small' + klasse; a.href = ziel; a.textContent = text; return a; };
    var reihe = document.createElement('span'); reihe.className = 'meldung-wege';
    reihe.append(knopf('Diesen PC erkennen', 'praxisherz://?weiter=' + encodeURIComponent(u.pathname + u.search), ''), knopf('PC von Hand wählen', '/konto#arbeitsplatz', ' secondary'));
    m.appendChild(reihe);
    return m;
  };
  // Klick auf Herz oder Name einer Patientenkarte mit Patientennummer: Akte in T2med öffnen (GDT über den Praxisherz-Agent am Arbeitsplatz).
  // Die Kasse hat einen eigenen Weg (Karte ohne data-pk-modul).
  document.addEventListener('click', function (e) {
    var k = e.target && e.target.closest ? e.target.closest('.pk-akte') : null;
    var karte = k ? k.closest('.patient-karte[data-pk-modul], .zf-akte[data-pk-modul]') : null;
    var zu = k && !karte ? k.closest('.akte-zeile[data-gesperrt]') : null;
    if (zu) { window.Praxisherz.meldung(zu.getAttribute('data-gesperrt'), false, zu); return; }      // gesperrt: sagt auf Klick, warum (Handy und Tastatur zeigen keinen title)
    if (!karte) return;
    var info = karte.querySelector('.pk-info');
    var alt = info ? info.textContent : '';
    var zeile = karte.classList.contains('akte-zeile');
    if (zeile && k.getAttribute('aria-busy') === 'true') return;
    var fertig = function (symbol) {      // Zeile einer Liste: Haken oder Warnung im Knopf, nach fünf Sekunden wieder wie vorher
      if (!zeile) return;
      k.removeAttribute('aria-busy');
      if (!symbol || !window.Praxisherz.symbol) return;
      if (!k.phVorher) k.phVorher = Array.from(k.childNodes);
      k.replaceChildren(window.Praxisherz.symbol(symbol)); k.classList.toggle('ok', symbol === 'haken');
      clearTimeout(k.phUhr);
      k.phUhr = setTimeout(function () { k.replaceChildren(...k.phVorher); k.phVorher = null; k.classList.remove('ok'); }, 5000);
    };
    if (zeile) k.setAttribute('aria-busy', 'true');
    var hinweis = function (t) {
      if (zeile) { window.Praxisherz.meldung(t, true, karte); return; }
      if (!info) return;
      info.textContent = t;
      setTimeout(function () { info.textContent = alt; }, 5000);
    };
    fetch('/arbeitsplatz/akte', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json'},
      body: JSON.stringify({modul: karte.getAttribute('data-pk-modul'), csrf: karte.getAttribute('data-pk-csrf'), patientennummer: karte.getAttribute('data-pk-nummer')})})
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) {
        if (!r.ok) { fertig('warnung'); window.Praxisherz.akteFehler(j, karte, r.status); return; }
        fertig('haken');
        var alt = document.querySelector('p.error[data-ph-meldung]'); if (alt) alt.remove();
        hinweis('Akte wird in T2med geöffnet (' + (j.platz || 'dieser PC') + ').');
      }); })
      .catch(function () { fertig('warnung'); window.Praxisherz.meldung('Keine Verbindung zum Server.', false, karte); });
  });
  /** Marke „T2med“ mit rotem Herz: Patient per FHIR aus T2med übergeben. */
  // Meldung an Ort und Stelle statt window.alert: Praxisherz.meldung('Text', false, knopf). ok = true: grün, verschwindet nach 6 s.
  window.Praxisherz.meldung = function (text, ok, bei) {
    var alt = document.querySelector('p[data-ph-meldung]'); if (alt) alt.remove();
    var m = document.createElement('p');
    m.className = ok ? 'notice' : 'error'; m.setAttribute('role', ok ? 'status' : 'alert'); m.setAttribute('data-ph-meldung', '1');
    m.textContent = String(text);
    // Aus einer Zeile einer Liste (.akte-zeile): schwebt unten im Bild, damit die Liste stehen bleibt
    if (bei && bei.classList && bei.classList.contains('akte-zeile')) {
      m.classList.add('schwebt'); (document.querySelector('main') || document.body).appendChild(m);
      setTimeout(function () { m.remove(); }, ok ? 6000 : 30000);
      m.addEventListener('click', function (e) { if (!e.target.closest('a, button')) m.remove(); });      // sie kann Knöpfe verdecken
      return m;
    }
    var ziel = bei && bei.closest ? (bei.closest('form, .card, section') || bei) : null;
    if (ziel && ziel.parentNode) ziel.insertAdjacentElement(ziel === bei ? 'afterend' : 'beforeend', m);
    else { var main = document.querySelector('main') || document.body; main.insertBefore(m, main.firstChild); }
    if (m.scrollIntoView) m.scrollIntoView({ block: 'nearest' });
    if (ok) setTimeout(function () { m.remove(); }, 6000);
    return m;
  };
  // „Rückgängig“ nach dem Verschicken (Wunsch des Nutzers 22.12.2026): zählt am Knopf herunter und ruft dann ende(). Beim Klick hält die Zeit an.
  // Der Server hält die Nachricht länger zurück, als der Knopf dasteht, und lehnt ein zu spätes Zurücknehmen selbst ab.
  window.Praxisherz.rueckZeit = function (knopf, sekunden, ende) {
    var rest = Math.max(1, Math.min(30, parseInt(sekunden, 10) || 5)), z = document.createElement('span'), uhr;
    z.setAttribute('aria-hidden', 'true'); z.textContent = ' (' + rest + ')'; knopf.appendChild(z);
    uhr = setInterval(function () { rest--; if (rest > 0) { z.textContent = ' (' + rest + ')'; return; } clearInterval(uhr); ende(); }, 1000);
    knopf.addEventListener('click', function () { clearInterval(uhr); });
  };
  document.addEventListener('DOMContentLoaded', function () {
    Array.prototype.forEach.call(document.querySelectorAll('form[data-rueck]'), function (f) {
      var b = f.querySelector('button'); if (b) window.Praxisherz.rueckZeit(b, f.getAttribute('data-rueck'), function () { f.remove(); });
    });
  });
  // Anrufen vom Browser ohne Umweg (Wunsch des Nutzers 21.12.2026): das Telefon dieses Arbeitsplatzes (sonst „Mein Telefon“) wählt sofort.
  // Praxisherz.anrufen('0301234567', knopf) → Promise (true = gewählt). Holt die CSRF-Marke des Moduls Telefon (GET <telefon>/anrufe/marke,
  // nur gleiche Herkunft) und schickt POST <telefon>/anrufe/waehlen. Ohne Telefon im Menü oder ohne eigenes Telefon: Seite des Telefons mit der Nummer.
  // ohneSeite: die Nummer nie in die Adresse schreiben (Patientenkarte) – fehlt ein eigenes Telefon, bleibt es beim Hinweis.
  window.Praxisherz.anrufen = function (nummer, bei, ohneSeite) {
    var app = document.querySelector('.menu-app[data-modul="telefon"]');
    var pfad = app ? String(app.getAttribute('data-app') || '/telefon/').replace(/\/+$/, '') : '';
    var nr = String(nummer || '').replace(/[^0-9+]/g, '');
    var zurSeite = function () { if (pfad && !ohneSeite) location.href = pfad + '/?waehlen=' + encodeURIComponent(nr); return false; };
    if (!pfad || !/^\+?[0-9]{3,20}$/.test(nr)) return Promise.resolve(zurSeite());
    if (bei) bei.disabled = true;
    var frei = function () { if (bei) bei.disabled = false; };
    return fetch(pfad + '/anrufe/marke', { credentials: 'same-origin', headers: { 'X-Praxisherz-Hintergrund': '1' } })
      .then(function (r) { return r.ok ? r.json() : Promise.reject(new Error('Telefon nicht erreichbar (HTTP ' + r.status + ').')); })
      .then(function (m) {
        if (!m.telefon) { frei(); window.Praxisherz.meldung('Bitte zuerst ein Telefon wählen. ' + (ohneSeite ? 'Die Seite neu laden und noch einmal auf „Anrufen“ klicken.' : 'Das Telefon öffnet sich mit der Nummer.'), false, bei); setTimeout(zurSeite, 4000); return false; }
        return fetch(pfad + '/anrufe/waehlen', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Praxisherz-Csrf': m.csrf }, body: JSON.stringify({ nummer: nr }) })
          .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { frei(); if (!r.ok || !j.ok) throw new Error(j.fehler || 'Wählen nicht möglich (HTTP ' + r.status + ').'); window.Praxisherz.meldung(j.meldung || 'Ihr Telefon wählt.', true, bei); return true; }); });
      })
      .catch(function (f) { frei(); window.Praxisherz.meldung(f.message || 'Keine Verbindung zum Server.', false, bei); return false; });
  };
  // „Mit KI erstellen“ (Assistent in drei Schritten: beschreiben, prüfen, übernehmen; Wahl des Nutzers 19.12.2026: Entwurf B).
  // Knopf: <button data-ki-entwurf="<Route des Moduls>" data-ki-csrf="…" data-ki-titel="Fragebogen" data-ki-platz="Beispiel …">.
  // Die Route beantwortet JSON-Anfragen {aktion: anbieter|start|stand|uebernehmen} (PraxisherzKiEntwurf der Modulhilfe).
  // Gespeichert wird erst bei „übernehmen“; alle Texte der KI nur als textContent.
  window.Praxisherz.kiAssistent = function (knopf) {
    var url = knopf.getAttribute('data-ki-entwurf'), was = knopf.getAttribute('data-ki-titel') || 'Entwurf';
    var meta = document.querySelector('meta[name="praxisherz-csrf"]');
    var csrf = knopf.getAttribute('data-ki-csrf') || (meta ? meta.getAttribute('content') : '') || '';
    var alt = document.querySelector('section.ki-as'); if (alt) alt.remove();
    var el = function (tag, klasse, text) { var e = document.createElement(tag); if (klasse) e.className = klasse; if (text !== undefined) e.textContent = text; return e; };
    var box = el('section', 'card ki-as'); box.setAttribute('aria-label', was + ' mit KI erstellen');
    var schritte = el('ol', 'ki-as-schritte'), namen = ['Beschreiben', 'Prüfen', 'Übernehmen'];
    namen.forEach(function (n, i) { schritte.appendChild(el('li', '', (i + 1) + ' ' + n)); });
    var zu = el('button', 'ib ki-as-zu'); zu.type = 'button'; zu.title = 'Schließen'; zu.setAttribute('aria-label', 'Schließen'); zu.appendChild(window.Praxisherz.symbol ? window.Praxisherz.symbol('schliessen') : document.createTextNode('×'));
    var kopf = el('div', 'ki-as-kopf'); kopf.appendChild(el('h2', '', was + ' mit KI erstellen')); kopf.appendChild(zu);
    var inhalt = el('div', 'ki-as-inhalt'), stand = el('p', 'ki-as-stand muted'); stand.setAttribute('role', 'status'); stand.setAttribute('aria-live', 'polite');
    box.appendChild(kopf); box.appendChild(schritte); box.appendChild(inhalt); box.appendChild(stand);
    var ziel = knopf.getAttribute('data-ki-ziel') ? document.querySelector(knopf.getAttribute('data-ki-ziel')) : (knopf.closest('.start-tools, .fb-werkzeuge, header, p, div') || knopf);
    ziel.insertAdjacentElement('afterend', box);
    var z = { beschreibung: '', anbieter: '', externOk: false, entwurf: null, liste: [], uhr: 0, zu: false };
    zu.addEventListener('click', function () { z.zu = true; clearTimeout(z.uhr); box.remove(); knopf.focus(); });
    function schritt(n) { Array.prototype.forEach.call(schritte.children, function (li, i) { li.className = i === n ? 'an' : (i < n ? 'fertig' : ''); }); }
    function melden(text, fehler) { stand.textContent = text || ''; stand.className = 'ki-as-stand ' + (fehler ? 'error' : 'muted'); }
    function frage(daten) {
      return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf, 'X-Praxisherz-Hintergrund': '1' }, body: JSON.stringify(daten) })
        .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok || j.error) throw new Error(j.error || 'Nicht möglich (HTTP ' + r.status + ').'); return j; }); });
    }
    function warten(job, seit) {
      if (z.zu) return;
      frage({ aktion: 'stand', job: job }).then(function (j) {
        if (j.wartet) {
          if (Date.now() - seit > 180000) { melden('Die KI antwortet nicht. Bitte später noch einmal versuchen.', true); beschreiben(); return; }
          melden('Die KI arbeitet … (' + Math.round((Date.now() - seit) / 1000) + ' s)');
          z.uhr = setTimeout(function () { warten(job, seit); }, 1500);
          return;
        }
        z.entwurf = j.entwurf; pruefen(j);
      }).catch(function (e) { melden(e.message, true); if (z.entwurf) pruefenKnoepfe(true); else beschreiben(); });
    }
    function starten(extra) {
      var daten = { aktion: 'start', beschreibung: z.beschreibung, anbieter: z.anbieter, extern_ok: z.externOk };
      if (extra) { daten.vorher = z.entwurf; daten.wunsch = extra; }
      inhalt.setAttribute('aria-busy', 'true'); Array.prototype.forEach.call(inhalt.querySelectorAll('button, textarea, select, input'), function (e) { e.disabled = true; });
      melden('Die KI arbeitet …');
      frage(daten).then(function (j) { warten(j.job, Date.now()); }).catch(function (e) { melden(e.message, true); if (extra) pruefenKnoepfe(true); else beschreiben(); });
    }
    function pruefenKnoepfe(an) { inhalt.removeAttribute('aria-busy'); Array.prototype.forEach.call(inhalt.querySelectorAll('button, textarea, select, input'), function (e) { e.disabled = !an; }); }
    function beschreiben() {
      schritt(0); inhalt.textContent = ''; inhalt.removeAttribute('aria-busy');
      var text = el('textarea', 'ki-as-text'); text.rows = 4; text.maxLength = 2000; text.value = z.beschreibung; text.placeholder = knopf.getAttribute('data-ki-platz') || 'Was soll erstellt werden?'; text.setAttribute('aria-label', 'Beschreibung');
      var wahl = el('select'); wahl.setAttribute('aria-label', 'KI-Anbieter');
      z.liste.forEach(function (a) { var o = el('option', '', a.name + (a.extern ? ' (extern)' : ' (im Praxisnetz)')); o.value = a.id; wahl.appendChild(o); });
      try { var gemerkt = localStorage.getItem('ph-ki-anbieter'); if (!z.anbieter && gemerkt) z.anbieter = gemerkt; } catch (e) { /* ohne Speicher */ }
      if (z.anbieter && wahl.querySelector('option[value="' + z.anbieter.replace(/[^a-f0-9]/g, '') + '"]')) wahl.value = z.anbieter;
      var extern = el('label', 'check ki-as-extern'), haken = el('input'); haken.type = 'checkbox'; haken.checked = z.externOk;
      extern.appendChild(haken); extern.appendChild(document.createTextNode(' Die Beschreibung darf an diesen externen Anbieter gehen. Sie enthält keine Patientendaten.'));
      var los = el('button', 'primary', 'Entwurf erstellen'); los.type = 'button';
      var zeile = el('div', 'ki-as-zeile'); zeile.appendChild(wahl); zeile.appendChild(los);
      function externZeigen() { var a = z.liste.filter(function (x) { return x.id === wahl.value; })[0]; extern.hidden = !(a && a.extern); }
      wahl.addEventListener('change', externZeigen); externZeigen();
      inhalt.appendChild(text); inhalt.appendChild(zeile); inhalt.appendChild(extern);
      inhalt.appendChild(el('p', 'muted ki-as-hinweis', 'An die KI geht nur Ihre Beschreibung – bitte keine Namen oder andere Patientendaten eintragen. Der Entwurf wird erst gespeichert, wenn Sie ihn übernehmen, und bleibt ausgeschaltet, bis Sie ihn geprüft haben.'));
      los.addEventListener('click', function () {
        z.beschreibung = text.value.trim(); z.anbieter = wahl.value; z.externOk = !extern.hidden && haken.checked; z.entwurf = null;
        if (z.beschreibung.length < 5) { melden('Bitte kurz beschreiben, was erstellt werden soll.', true); text.focus(); return; }
        if (!extern.hidden && !haken.checked) { melden('Bitte bestätigen, dass die Beschreibung an den externen Anbieter gehen darf.', true); return; }
        try { localStorage.setItem('ph-ki-anbieter', z.anbieter); } catch (e) { /* ohne Speicher */ }
        starten('');
      });
      text.focus();
    }
    function pruefen(j) {
      schritt(1); inhalt.textContent = ''; inhalt.removeAttribute('aria-busy'); melden('Noch nichts gespeichert.');
      inhalt.appendChild(el('h3', 'ki-as-titel', j.titel || was));
      var liste = el('ul', 'ki-as-vorschau');
      (j.vorschau || []).forEach(function (v) { var li = el('li'); li.appendChild(el('strong', '', v[0])); if (v[1]) li.appendChild(el('small', '', ' · ' + v[1])); liste.appendChild(li); });
      inhalt.appendChild(liste);
      var wunsch = el('input'); wunsch.type = 'text'; wunsch.maxLength = 500; wunsch.placeholder = 'Nachbessern, z. B. „kürzer“ oder „Frage nach Allergien ergänzen“'; wunsch.setAttribute('aria-label', 'Änderungswunsch');
      var aendern = el('button', 'secondary', 'Ändern lassen'), nehmen = el('button', 'primary', 'Als Entwurf übernehmen'), neuB = el('button', 'secondary small', 'Neu beschreiben');
      aendern.type = nehmen.type = neuB.type = 'button';
      var zeile = el('div', 'ki-as-zeile'); zeile.appendChild(wunsch); zeile.appendChild(aendern); zeile.appendChild(nehmen);
      inhalt.appendChild(zeile); inhalt.appendChild(neuB);
      aendern.addEventListener('click', function () { if (wunsch.value.trim() === '') { melden('Bitte eintragen, was geändert werden soll.', true); wunsch.focus(); return; } starten(wunsch.value.trim()); });
      wunsch.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); aendern.click(); } });
      neuB.addEventListener('click', function () { melden(''); beschreiben(); });
      nehmen.addEventListener('click', function () {
        schritt(2); pruefenKnoepfe(false); melden('Wird gespeichert …');
        frage({ aktion: 'uebernehmen', entwurf: z.entwurf }).then(function (a) { location.href = a.url; }).catch(function (e) { schritt(1); pruefenKnoepfe(true); melden(e.message, true); });
      });
    }
    melden('KI-Anbieter werden geladen …');
    frage({ aktion: 'anbieter' }).then(function (j) {
      z.liste = j.anbieter || [];
      if (!z.liste.length) { schritt(0); melden('Es ist noch keine KI eingerichtet (Einrichtung → Verbindungen → KI).', true); return; }
      melden(''); beschreiben();
    }).catch(function (e) { melden(e.message, true); });
    if (box.scrollIntoView) box.scrollIntoView({ block: 'nearest' });
    return box;
  };
  document.addEventListener('click', function (ev) {
    var k = ev.target.closest ? ev.target.closest('[data-ki-entwurf]') : null;
    if (k) { ev.preventDefault(); window.Praxisherz.kiAssistent(k); }
  });
  // Patient dieses Tabs für alle Module (Kasse, Signatur, Sono, Fragebogen): Wer einen Patienten aus T2med öffnet, merkt ihn hier
  // (ohne Token: nur Modul, Pfad, Verweis, CSRF-Marke des Moduls und Anzeige). Ein anderes Modul holt ihn sich beim nächsten Öffnen mit
  // dem T2med-Zugang über eine einmalige Übergabe des Servers. Neuer Aufruf aus T2med = neuer Patient; „Entfernen“ = vergessen.
  // Jedes Modul merkt sich die Kennung (id) des Patienten, den es übernommen hat; passt sie nicht mehr, entfernt es seinen Patienten.
  window.Praxisherz.patient = (function () {
    // Der gewählte Patient bleibt im Tab, bis ein anderer gewählt oder er entfernt wird (Wunsch des Nutzers 21.12.2026) – auch über Reiter- und
    // Modulwechsel. Mit T2med-Zugang gilt er 4 Stunden; danach bleibt derselbe Patient ohne Zugang gewählt (ersatz). Nach 12 Stunden ist Schluss.
    var KEY = 'ph-patient', FRISCH = 'ph-patient-frisch', DAUER = 4 * 3600 * 1000, TAG = 12 * 3600 * 1000;
    function neueId() { return Array.prototype.map.call(crypto.getRandomValues(new Uint8Array(8)), function (b) { return ('0' + b.toString(16)).slice(-2); }).join(''); }
    /** Geburtsdatum immer als JJJJ-MM-TT (manche Module kennen es nur als TT.MM.JJJJ). */
    function iso(t) { var m = /^(\d{1,2})\.(\d{1,2})\.(\d{4})$/.exec(String(t || '').trim()); return m ? m[3] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[1]).slice(-2) : String(t || ''); }
    /** Geschlecht wie im Verzeichnis (male | female | other, '' = nicht bekannt); manche Module kennen es als m | w | d. */
    function geschlecht(g) { return { male: 'male', female: 'female', other: 'other', m: 'male', w: 'female', d: 'other' }[String(g || '')] || ''; }
    function lesen() {
      try {
        var p = JSON.parse(sessionStorage.getItem(KEY) || 'null');
        var alter = p ? Date.now() - Number(p.zeit) : 0;
        if (p && /^[0-9a-f]{16}$/.test(p.id || '') && alter < TAG) return !p.quelle && alter >= DAUER ? ersatz(p) : p;
        sessionStorage.removeItem(KEY);
      } catch (e) { /* ohne sessionStorage */ }
      return null;
    }
    function merken(d) {
      var alt = lesen();
      if (alt && alt.modul === d.modul && alt.ref === d.ref) return alt.id;
      var id = neueId();
      var p = { id: id, zeit: Date.now(), modul: String(d.modul), pfad: String(d.pfad).replace(/\/$/, ''), ref: String(d.ref), csrf: String(d.csrf || ''),
        name: String(d.name || '').slice(0, 120), vorname: String(d.vorname || '').slice(0, 80), nachname: String(d.nachname || '').slice(0, 80),
        geburtsdatum: iso(d.geburtsdatum).slice(0, 10), nummer: String(d.nummer || '').slice(0, 12), geschlecht: geschlecht(d.geschlecht) };
      if (d.gdt) p.gdt = true;      // Aufruf per GDT: ohne Zugang zu T2med (Kontaktdaten lassen sich dort nicht ändern)
      // „frisch“: Die nächste Anfrage der Patientenkarte sagt der Basis einmal, dass dieser Patient gerade aus T2med kam (Fenster „Offene Ziffern“)
      try { sessionStorage.setItem(KEY, JSON.stringify(p)); if (p.nummer) sessionStorage.setItem(FRISCH, JSON.stringify({ nummer: p.nummer.replace(/^0+/, ''), zeit: Date.now() })); } catch (e) { /* ohne sessionStorage */ }
      return id;
    }
    /** Kam dieser Patient gerade aus T2med? Gilt einmal und höchstens 30 Sekunden. */
    function frisch(nummer) {
      try {
        var f = JSON.parse(sessionStorage.getItem(FRISCH) || 'null');
        if (!f || !nummer || f.nummer !== String(nummer).replace(/^0+/, '')) return false;
        sessionStorage.removeItem(FRISCH);
        return Date.now() - Number(f.zeit) < 30000;
      } catch (e) { return false; }
    }
    function vergessen() { try { sessionStorage.removeItem(KEY); } catch (e) { /* ohne sessionStorage */ } }
    /**
     * Zugang zu T2med abgelaufen: derselbe Patient bleibt gewählt, aber ohne Zugang. Name und Geburtsdatum kamen aus T2med; mit Patientennummer gilt er
     * wie aus dem Verzeichnis gewählt, sonst wie von Hand. Die 12 Stunden zählen weiter ab der ersten Wahl. Nachname = letztes Wort (wie überall beim Teilen eines ganzen Namens). null = ohne Namen.
     */
    function ersatz(p) {
      var w = String(p.name || '').trim().split(/\s+/), nach = p.nachname || w.pop() || '';
      if (!nach) { vergessen(); return null; }
      return waehlen({ quelle: p.nummer && p.geburtsdatum ? 'telefonbuch' : 'hand', vorname: p.nachname ? p.vorname : w.join(' '), nachname: nach, geburtsdatum: p.geburtsdatum, nummer: p.nummer, geschlecht: p.geschlecht }, Number(p.zeit));
    }
    /** Gilt der Patient mit dieser Kennung noch (nicht entfernt, kein neuer Patient aus T2med)? */
    function gilt(id) { var p = lesen(); return !!p && p.id === id; }
    /**
     * Für Modul „modul“: Patient aus einem anderen Modul übernehmen? Liefert ein Promise mit null (nichts zu tun), {code, von, id}
     * (Übergabe für /uebergabe-einloesen bzw. die Kasse) oder {fehler, id}. „schon“ = Kennung, die das Modul bereits hat.
     */
    function holen(modul, schon) {
      var p = lesen();
      if (!p || p.quelle || p.modul === modul || p.id === schon || !/^\/[a-z0-9-]{1,31}$/.test(p.pfad)) return Promise.resolve(null);
      var anfrage = p.modul === 'kasse'
        ? fetch(p.pfad + '/api.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Praxisherz-Csrf': p.csrf },
            body: JSON.stringify({ action: 'patient_uebergabe', visit_id: p.ref, ziel: modul }) })
        : fetch(p.pfad + '/patient-uebergabe', { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ 'praxisherz-csrf': p.csrf, kontext: p.ref, ziel: modul }) });
      return anfrage.then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; }); })
        .then(function (a) {
          if (a.ok && /^[0-9a-f]{32}$/.test(a.j.code || '')) return { code: a.j.code, von: p.modul, id: p.id, name: p.name };
          // Zugang abgelaufen, Modul nicht erreichbar oder neu angemeldet: Der Patient bleibt gewählt, nur ohne Zugang zu T2med.
          var neu = ersatz(p);
          if (neu) melden(neu);
          return { fehler: (a.j.error || 'Der Zugang zu T2med ließ sich nicht übernehmen.') + (neu ? ' Der Patient bleibt gewählt; für Einträge in die Akte bitte erneut aus T2med öffnen.' : ' Bitte bei Bedarf erneut aus T2med öffnen.'), id: p.id, ersatz: neu };
        }, function () { return null; });
    }
    /**
     * Patient ohne T2med wählen (Telefonbuch oder von Hand; Praxisherz.patientWahl): gilt wie ein Aufruf aus T2med für alle Module dieses Tabs,
     * aber ohne Modul und ohne Zugang zu T2med (holen() übergibt nichts). d = {quelle: telefonbuch|hand, vorname, nachname, geburtsdatum JJJJ-MM-TT, nummer,
     * geschlecht male|female|other|''}. geprueft = im Verzeichnis schon nachgesehen, ob das Geschlecht dort steht.
     * seit = Zeitpunkt der ersten Wahl (ms), nur beim Ersatz nach abgelaufenem Zugang; sonst jetzt.
     */
    function waehlen(d, seit) {
      var id = neueId(), geb = iso(d.geburtsdatum);
      var vor = String(d.vorname || '').trim().slice(0, 80), nach = String(d.nachname || '').trim().slice(0, 80);
      var p = { id: id, zeit: seit > 0 ? seit : Date.now(), quelle: d.quelle === 'telefonbuch' ? 'telefonbuch' : 'hand', modul: '', pfad: '', ref: '', csrf: '',
        vorname: vor, nachname: nach, name: (vor + ' ' + nach).trim().slice(0, 120),
        geburtsdatum: /^\d{4}-\d{2}-\d{2}$/.test(geb || '') ? geb : '', nummer: /^[0-9]{1,12}$/.test(d.nummer || '') ? String(d.nummer).replace(/^0+(?=\d)/, '') : '', geschlecht: geschlecht(d.geschlecht) };
      if (d.geprueft) p.geprueft = true;
      try { sessionStorage.setItem(KEY, JSON.stringify(p)); } catch (e) { /* ohne sessionStorage */ }
      return p;
    }
    /** Geschlecht zum gewählten Patienten nachtragen (aus dem Verzeichnis, auch „steht dort nicht“ = ''); null, wenn inzwischen ein anderer gewählt ist. */
    function geschlechtMerken(id, g) {
      var p = lesen();
      if (!p || p.id !== id) return null;
      p.geschlecht = geschlecht(g); p.geprueft = true;
      try { sessionStorage.setItem(KEY, JSON.stringify(p)); } catch (e) { /* ohne sessionStorage */ }
      return p;
    }
    /** Den Auswahlkarten dieser Seite (patientWahl) sagen, dass der Tab jetzt einen anderen Patienten hat. */
    function melden(p) { try { document.dispatchEvent(new CustomEvent('ph-gewaehlt', { detail: p })); } catch (e) { /* ohne DOM (Tests) */ } }
    /**
     * Ein Eintrag oder Dokument dieses Patienten wurde ausdrücklich geöffnet (Verzeichnis, Untersuchung, Fragebogen …): Er gilt ab jetzt im Tab.
     * Ist es derselbe wie bisher (Patientennummer, sonst Name und Geburtsdatum), ändert sich nichts – ein Zugang zu T2med bleibt erhalten.
     * Seiten nennen ihn im Attribut data-ph-oeffnet = JSON {quelle, vorname, nachname, geburtsdatum JJJJ-MM-TT, nummer}. Nur Einträge mit Geburtsdatum.
     * Mit data-ph-klick am selben Element zählt nur der Klick, nicht „Neu laden“ oder „Zurück“.
     * geschlecht nennt nur das Verzeichnis selbst; es wird auch beim schon gewählten Patienten nachgetragen (was T2med geschickt hat, geht vor).
     * Wurden seine Angaben inzwischen im Verzeichnis geändert (Name, Geburtsdatum, Nummer), gilt der Patient mit den neuen; aus T2med Geöffnetes bleibt, wie T2med es nannte.
     */
    function oeffnen(d) {
      if (!d || !String(d.nachname || '').trim() || !/^\d{4}-\d{2}-\d{2}$/.test(d.geburtsdatum || '')) return lesen();
      var alt = lesen();
      var neu = !!alt && !!alt.quelle && [alt.vorname, alt.nachname, alt.geburtsdatum, alt.nummer].join('|') !== [String(d.vorname || '').trim(), String(d.nachname || '').trim(), d.geburtsdatum, String(d.nummer || '').replace(/^0+/, '')].join('|');
      if (alt && derselbe(alt, d) && !(neu && 'geschlecht' in d)) return geschlecht(d.geschlecht) && (alt.quelle || !alt.geschlecht) ? geschlechtMerken(alt.id, d.geschlecht) : alt;
      var p = waehlen({ quelle: d.nummer && d.quelle !== 'hand' ? 'telefonbuch' : 'hand', vorname: d.vorname, nachname: d.nachname, geburtsdatum: d.geburtsdatum, nummer: d.nummer, geschlecht: d.geschlecht });
      melden(p);
      return p;
    }
    /** Derselbe Mensch? Patientennummer entscheidet; sonst alle Namensteile und das Geburtsdatum. d darf statt vorname/nachname auch name haben. */
    function derselbe(p, d) {
      var ohneNull = function (n) { return String(n || '').replace(/^0+/, ''); }, wort = function (s) { return String(s || '').toLowerCase().split(/[\s,]+/).filter(Boolean).sort().join(' '); };
      if (ohneNull(p.nummer) && ohneNull(d.nummer)) return ohneNull(p.nummer) === ohneNull(d.nummer);
      return wort(p.name) === wort(d.name || (String(d.vorname || '') + ' ' + String(d.nachname || ''))) && (!p.geburtsdatum || !d.geburtsdatum || p.geburtsdatum === d.geburtsdatum);
    }
    /** Alles, was der Tab über Patienten weiß (auch die Kopien der Module), beim Abmelden und beim Wechsel der Person. Der Aufruf aus T2med (praxisherz-launch) bleibt. */
    function alleVergessen() {
      try {
        for (var i = sessionStorage.length - 1; i >= 0; i--) {
          var k = sessionStorage.key(i) || '';
          if (/^(ph-patient(-frisch)?|sg-patient|sg-zurueck|so-ph|gd-ph|fb-patient|sc-patient|sc-geri|tf-ph|ph-zeile|ph-rueck|ks-patient|ks-manual|praxisherz\.eingaben|ph-login)$|^ks-(auswahl|start)-/.test(k)) sessionStorage.removeItem(k);
        }
      } catch (e) { /* ohne sessionStorage */ }
    }
    return { lesen: lesen, merken: merken, frisch: frisch, vergessen: vergessen, gilt: gilt, holen: holen, waehlen: waehlen, oeffnen: oeffnen, derselbe: derselbe, geschlechtMerken: geschlechtMerken, alleVergessen: alleVergessen };
  })();
  // Datenschutz: Der Patient steht nur im sessionStorage dieses Tabs und verschwindet auf der Anmeldeseite (Abmelden, „Benutzer wechseln“, Abmeldung bei
  // Untätigkeit) und sobald eine andere Person angemeldet ist. Läuft vor den Skripten der Module (core.js steht im Kopf an erster Stelle).
  (function () {
    var P = window.Praxisherz.patient, wer = document.querySelector('a.side-person[data-login]');
    if (/^\/(anmelden|einrichten|passwort-vergessen)(\/|$)/.test(location.pathname)) { P.alleVergessen(); return; }
    if (!wer) return;
    var login = wer.getAttribute('data-login') || '';
    try {
      var bisher = sessionStorage.getItem('ph-login');
      if (bisher !== null && bisher !== login) P.alleVergessen();
      sessionStorage.setItem('ph-login', login);
    } catch (e) { /* ohne sessionStorage */ }
    document.documentElement.classList.toggle('ph-hat', !!P.lesen());      // vorab.js hat es nur vermutet (der Patient kann abgelaufen sein)
    var offen = document.querySelector('[data-ph-oeffnet]');
    // data-ph-klick: gilt nur für den Klick selbst – „Neu laden“ und „Zurück“ verdrängen keinen inzwischen gewählten Patienten (Anliegen im Telefon)
    var weg = (performance.getEntriesByType && performance.getEntriesByType('navigation')[0] || {}).type;
    if (offen && !(offen.hasAttribute('data-ph-klick') && (weg === 'reload' || weg === 'back_forward'))) { try { P.oeffnen(JSON.parse(offen.getAttribute('data-ph-oeffnet') || 'null')); } catch (e) { /* unlesbar */ } }
  })();
  // Zurück nach dem Stift an der Patientenleiste: Der Eintrag im Verzeichnis nennt die Seite, von der man kam (nur im sessionStorage dieses Tabs, höchstens eine Stunde).
  (function () {
    var a = document.querySelector('a[data-ph-rueck]'), d = null;
    if (!a) return;
    try { d = JSON.parse(sessionStorage.getItem('ph-rueck') || 'null'); } catch (e) { /* ohne sessionStorage */ }
    if (!d || String(d.rid) !== a.getAttribute('data-ph-rueck') || Date.now() - Number(d.zeit) > 3600000 || !/^\/(?!\/)/.test(d.weg || '')) return;
    try { if (new URL(d.weg, location.origin).origin !== location.origin) return; } catch (e) { return; }
    a.href = d.weg; a.hidden = false; a.querySelector('span').textContent = 'Zurück' + (d.name ? ' zu ' + d.name : '');
    a.addEventListener('click', function () { try { sessionStorage.removeItem('ph-rueck'); } catch (e) { /* bleibt bis zum Ablauf */ } });
  })();
  // „Patient entfernen“ auf Seiten, die ihre Karte selbst zeichnen (Verzeichnis): data-ph-weg = Adresse danach.
  document.addEventListener('click', function (e) {
    var b = e.target && e.target.closest ? e.target.closest('[data-ph-weg]') : null;
    if (!b) return;
    e.preventDefault();
    window.Praxisherz.patient.vergessen();
    location.href = b.getAttribute('data-ph-weg') || location.pathname;
  });
  /**
   * Patientenwahl ohne T2med (Entwurf A, Basis 0.22.0-beta.261; gleich in allen Modulen): leere Patientenkarte mit Suche im Telefonbuch des Moduls
   * Telefon (Recht „im Telefonbuch suchen“; nur Nummer, Namen, Geburtsdatum) und „Von Hand“; nach der Wahl die Patientenkarte mit Marke
   * „Telefonbuch“ bzw. „Von Hand“, Klick auf Marke oder Name öffnet die Akte über die Patientennummer. Der Patient gilt für alle Module dieses Tabs.
   * ziel = Element, das die Karte aufnimmt; o = {modul, csrf (Marke des Moduls, für „Akte öffnen“), ablage (Satz, wenn das Modul ohne Aufruf aus der
   * Akte ablegen kann; nur mit Nummer und Geburtsdatum gezeigt), waehlen(p, beimLaden) (Modul übernimmt den Patienten; auch beim Laden, wenn der Tab schon
   * einen hat; p.geschlecht = male|female|other|''), geschlecht(p) (freiwillig: Es stand noch nicht am Patienten des Tabs und kam eben aus dem
   * Verzeichnis – das Modul füllt nur ein leeres Feld), entfernen()}. Liefert {neu: zeichnen}.
   */
  /*
   * Patient im Verzeichnis suchen (Regeln: docs/MODUL-GESTALTUNG.md, „Patient wählen“): ein Suchfeld für Namensteile, Geburtsdatum (TT.MM.JJJJ) und
   * Patientennummer, Treffer mit Name, Geburtsdatum und Nummer (nie Telefonnummern), Pfeiltasten und Enter oder Klick wählen. Fragt
   * GET /patienten/wahl?q= der Basis (Recht „core:patienten“). o.waehlen(t) bekommt {nummer, vorname, nachname, geburt,
   * geschlecht};
   * o.ohne(satz) meldet „nichts gefunden“, leeres Telefonbuch oder Fehler (dann bietet das Modul „Von Hand eintragen“ an, falls es das gibt).
   */
  window.Praxisherz.telefonbuchSuche = function (feld, o) {
    o = o || {};
    // Seit Basis 0.22.0-beta.358 fragt die Suche immer das Verzeichnis der Basis (Praxis → Verzeichnis, Recht „core:patienten“); o.pfad gilt nicht mehr.
    if (!feld) return null;
    var el = function (tag, klasse, text) { var e = document.createElement(tag); if (klasse) e.className = klasse; if (text != null) e.textContent = text; return e; };
    var datum = function (iso) { var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || ''); return m ? m[3] + '.' + m[2] + '.' + m[1] : ''; };
    var liste = o.liste;
    if (!liste) { liste = el('ul', 'ph-treffer'); (o.nach || feld).insertAdjacentElement('afterend', liste); }
    liste.hidden = true; liste.setAttribute('role', 'listbox'); liste.setAttribute('aria-label', 'Treffer im Verzeichnis');
    if (!liste.id) liste.id = 'ph-treffer-' + Math.random().toString(36).slice(2, 8);
    feld.setAttribute('aria-controls', liste.id); feld.setAttribute('autocomplete', 'off');
    var treffer = [], aktiv = -1, nr = 0, uhr = null;
    var markieren = function (i) {
      var z = liste.querySelectorAll('li[data-i]'); if (!z.length) return;
      aktiv = (i + z.length) % z.length;
      Array.prototype.forEach.call(z, function (x, j) { x.classList.toggle('aktiv', j === aktiv); x.setAttribute('aria-selected', j === aktiv ? 'true' : 'false'); });
    };
    var nimm = function (i) { var t = treffer[i]; if (t && o.waehlen) { liste.hidden = true; o.waehlen(t); } };
    var zeige = function (zeilen, satz, ohne) {
      liste.replaceChildren(); aktiv = -1;
      zeilen.forEach(function (t, i) {
        var li = el('li'); li.setAttribute('data-i', String(i)); li.setAttribute('role', 'option'); li.setAttribute('aria-selected', 'false');
        li.appendChild(el('strong', '', [t.nachname, t.vorname].filter(Boolean).join(', ') || 'Ohne Namen'));
        li.appendChild(el('span', '', t.geburt ? 'geb. ' + datum(t.geburt) : ''));
        if (t.nummer) li.appendChild(el('span', 'tag', 'Nr. ' + t.nummer));
        li.addEventListener('mousedown', function (e) { e.preventDefault(); nimm(i); });
        li.addEventListener('mouseenter', function () { markieren(i); });
        liste.appendChild(li);
      });
      if (satz) liste.appendChild(el('li', 'ph-treffer-fuss muted', satz));
      liste.hidden = false;
      if (zeilen.length) markieren(0);
      if (ohne && o.ohne) o.ohne(satz);
    };
    var suchen = function () {
      var q = feld.value.trim();
      if (q.length < 2) { liste.hidden = true; return; }
      var meine = ++nr;
      fetch('/patienten/wahl?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, status: r.status, d: d }; }); })
        .then(function (a) {
          if (meine !== nr) return;
          if (!a.ok) { treffer = []; zeige([], a.d.fehler || a.d.error || ('Suche im Verzeichnis nicht möglich (HTTP ' + a.status + ').'), true); return; }
          treffer = Array.isArray(a.d.treffer) ? a.d.treffer : [];
          if (!a.d.verzeichnis) zeige([], o.leer || 'Das Verzeichnis ist noch leer (Praxis → Verzeichnis → Liste einlesen).', true);
          else if (!treffer.length) zeige([], o.nichts || 'Nicht im Verzeichnis gefunden.', true);
          else zeige(treffer, treffer.length + ' Treffer im Verzeichnis · Pfeiltasten und Enter', false);
        })
        .catch(function () { if (meine === nr) zeige([], 'Keine Verbindung zum Server.', true); });
    };
    feld.addEventListener('input', function () { clearTimeout(uhr); uhr = setTimeout(suchen, 200); });
    feld.addEventListener('keydown', function (e) {
      if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && treffer.length) { e.preventDefault(); liste.hidden = false; markieren(aktiv + (e.key === 'ArrowDown' ? 1 : -1)); }
      else if (e.key === 'Enter') { e.preventDefault(); if (aktiv >= 0 && !liste.hidden) nimm(aktiv); }
      else if (e.key === 'Escape') liste.hidden = true;
    });
    feld.addEventListener('focus', function () { if (liste.children.length && feld.value.trim().length >= 2) liste.hidden = false; });
    // Ein Link im Hinweis unter den Treffern („Praxis → Verzeichnis → Liste einlesen“) muss sich anklicken und mit der Tab-Taste erreichen lassen.
    liste.addEventListener('mousedown', function (e) { e.preventDefault(); });
    var zuklappen = function () { setTimeout(function () { if (!liste.contains(document.activeElement)) liste.hidden = true; }, 150); };
    feld.addEventListener('blur', zuklappen); liste.addEventListener('focusout', zuklappen);
    return { suchen: suchen };
  };
  window.Praxisherz.patientWahl = function (ziel, o) {
    o = o || {};
    var PH = window.Praxisherz.patient, sym = window.Praxisherz.symbol;
    var el = function (tag, klasse, text) { var e = document.createElement(tag); if (klasse) e.className = klasse; if (text != null) e.textContent = text; return e; };
    var datum = function (iso) { var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || ''); return m ? m[3] + '.' + m[2] + '.' + m[1] : ''; };
    var iso = function (t) {
      var m = /^\s*(\d{1,2})\.(\d{1,2})\.(\d{4})\s*$/.exec(t || '');
      if (!m) return '';
      var d = new Date(+m[3], +m[2] - 1, +m[1]);
      if (d.getFullYear() !== +m[3] || d.getMonth() !== +m[2] - 1 || d.getDate() !== +m[1] || d > new Date()) return '';
      return m[3] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[1]).slice(-2);
    };
    // Suche nur mit Recht auf das Verzeichnis der Basis (body[data-verzeichnis], gesetzt von View::page).
    var telPfad = document.body.hasAttribute('data-verzeichnis');
    var info = function (p) { return [p.geburtsdatum ? 'geb. ' + datum(p.geburtsdatum) : '', p.nummer ? 'Nr. ' + p.nummer : ''].filter(Boolean).join(' · '); };
    function gewaehlt(p) {
      ziel.replaceChildren();
      var weg = window.Praxisherz.patientWeg();
      var karte = window.Praxisherz.patientKarte({ name: p.name, nachname: p.nachname, vorname: p.vorname, info: info(p), quelle: p.quelle, nummer: p.nummer,
        akte: !!p.nummer, modul: o.modul, csrf: o.csrf, klasse: 'ph-wahl-karte', knoepfe: [weg] });
      weg.addEventListener('click', function () { PH.vergessen(); if (o.entfernen) o.entfernen(); leer(); });
      ziel.appendChild(karte);
      if (o.ablage && p.nummer && p.geburtsdatum) { var a = el('p', 'ph-ablage'); a.appendChild(sym('haken')); a.appendChild(document.createTextNode(' ' + o.ablage)); ziel.appendChild(a); }
    }
    function melden(p, beimLaden) { if (o.waehlen) { if (beimLaden) o.waehlen(p, true); else o.waehlen(p); } nachsehen(p); }
    // Von Hand mit Patientennummer eingegeben: gleich ins Verzeichnis übernehmen, wenn er dort fehlt (Recht auf das Verzeichnis); sagt es unter der Karte.
    function insVerzeichnis(p) {
      if (!telPfad || !window.fetch || p.quelle !== 'hand' || !p.nummer || !p.geburtsdatum) return;
      fetch('/patienten/karte', { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ modul: o.modul, csrf: o.csrf, aktion: 'anlegen', patient: { nummer: p.nummer, vorname: p.vorname, nachname: p.nachname, geburtsdatum: p.geburtsdatum } }) })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) {
          var jetzt = PH.lesen();
          if (!d || !d.meldung || !jetzt || jetzt.id !== p.id || !ziel.isConnected) return;
          var z = el('p', d.achtung ? 'error' : 'ph-ablage'); z.setAttribute('role', d.achtung ? 'alert' : 'status');
          if (!d.achtung) z.appendChild(sym('haken'));
          z.appendChild(document.createTextNode(' ' + d.meldung));
          if (d.achtung && d.link) { var hin = el('a', 'ziel', 'Eintrag ansehen'); hin.href = d.link; z.append(' ', hin); }
          ziel.appendChild(z);
        }).catch(function () { /* der Patient bleibt trotzdem gewählt */ });
    }
    function nehmen(d) { var p = PH.waehlen(d); gewaehlt(p); insVerzeichnis(p); melden(p); }
    // Patient ohne Geschlecht im Tab (z. B. aus einer Liste geöffnet, T2med-Zugang abgelaufen): einmal im Verzeichnis nachsehen, nur bei gleicher
    // Patientennummer und gleichem Geburtsdatum.
    function nachsehen(p) {
      if (!o.geschlecht || !telPfad || !window.fetch || p.geschlecht || p.geprueft || !p.nummer || !p.geburtsdatum) return;
      fetch('/patienten/wahl?q=' + encodeURIComponent(p.nummer), { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Praxisherz-Hintergrund': '1' } })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) {
          if (!d || !Array.isArray(d.treffer)) return;
          var t = d.treffer.length === 1 ? d.treffer[0] : null;
          var neu = PH.geschlechtMerken(p.id, t && String(t.nummer).replace(/^0+/, '') === p.nummer && t.geburt === p.geburtsdatum ? t.geschlecht : '');
          if (neu && neu.geschlecht) o.geschlecht(neu);
        }).catch(function () { /* ohne Vorbelegung weiter */ });
    }
    function leer() {
      ziel.replaceChildren();
      var karte = el('section', 'patient-karte ph-wahl'); karte.setAttribute('aria-label', 'Patient wählen');
      var marke = el('div', 'pk-marke neutral'); marke.appendChild(sym('suche', 'ico pk-person')); marke.appendChild(el('span', '', 'Patient')); karte.appendChild(marke);
      var text = el('div', 'pk-text ph-suche'), feld = el('input'), hinweis = el('span', 'muted ph-wahl-hinweis');
      feld.type = 'search'; feld.autocomplete = 'off'; feld.setAttribute('aria-label', 'Patient im Verzeichnis suchen');
      feld.placeholder = 'Patient suchen: Name, Geburtsdatum oder Patientennummer';
      if (o.platzhalter) { feld.title = feld.placeholder; feld.placeholder = o.platzhalter; }      // schmale Spalten: kurz, das Ausführliche beim Darüberfahren
      if (telPfad) text.appendChild(feld);
      hinweis.textContent = telPfad ? 'Oder in T2med beim Patienten aufrufen.' : 'Ohne Recht auf das Verzeichnis: Patient von Hand eingeben oder in T2med aufrufen.';
      text.appendChild(hinweis); karte.appendChild(text);
      var knoepfe = el('div', 'pk-knoepfe'), hand = el('button', 'pk-knopf secondary mit-icon');
      hand.type = 'button'; hand.title = 'Patient von Hand eingeben'; hand.appendChild(sym('plus')); hand.appendChild(el('span', '', 'Von Hand')); hand.setAttribute('aria-expanded', 'false');
      knoepfe.appendChild(hand); karte.appendChild(knoepfe);
      var liste = el('ul', 'ph-treffer'); liste.hidden = true; liste.setAttribute('role', 'listbox'); liste.setAttribute('aria-label', 'Treffer im Verzeichnis');
      // Eingabe von Hand: überall dieselben Felder (Nachname, Vorname, Geburtsdatum TT.MM.JJJJ, Patientennummer freiwillig)
      var form = el('form', 'ph-hand'); form.hidden = true; form.noValidate = true;
      var felder = [['nachname', 'Nachname', 80, ''], ['vorname', 'Vorname', 80, ''], ['geburtsdatum', 'Geburtsdatum', 10, 'TT.MM.JJJJ'], ['nummer', 'Patientennummer (freiwillig)', 12, '']];
      var f = {};
      felder.forEach(function (x) { var l = el('label', '', x[1]), i = el('input'); i.name = x[0]; i.maxLength = x[2]; i.autocomplete = 'off'; if (x[3]) i.placeholder = x[3]; if (x[0] === 'geburtsdatum' || x[0] === 'nummer') i.inputMode = 'numeric'; l.appendChild(i); form.appendChild(l); f[x[0]] = i; });
      var los = el('button', 'primary', 'Übernehmen'); los.type = 'submit'; form.appendChild(los);
      var fehler = el('p', 'error ph-hand-fehler'); fehler.hidden = true; fehler.setAttribute('role', 'alert'); form.appendChild(fehler);
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var g = iso(f.geburtsdatum.value), nr = f.nummer.value.trim(), t = '';
        if (f.nachname.value.trim() === '') t = 'Bitte den Nachnamen eintragen.';
        else if (!g) t = 'Bitte das Geburtsdatum als TT.MM.JJJJ eintragen.';
        else if (nr !== '' && !/^[0-9]{1,12}$/.test(nr)) t = 'Die Patientennummer besteht nur aus Ziffern.';
        fehler.textContent = t; fehler.hidden = !t;
        if (!t) nehmen({ quelle: 'hand', vorname: f.vorname.value, nachname: f.nachname.value, geburtsdatum: g, nummer: nr });
      });
      hand.addEventListener('click', function () { form.hidden = !form.hidden; hand.setAttribute('aria-expanded', form.hidden ? 'false' : 'true'); if (!form.hidden) { liste.hidden = true; f.nachname.focus(); } });
      ziel.appendChild(karte); ziel.appendChild(liste); ziel.appendChild(form);
      if (!telPfad) return;
      var suche = window.Praxisherz.telefonbuchSuche(feld, { liste: liste, nichts: 'Nichts gefunden. Bitte anders suchen oder von Hand eingeben.',
        leer: 'Das Verzeichnis ist noch leer (Praxis → Verzeichnis → Liste einlesen). Bitte von Hand eingeben.',
        waehlen: function (t) { nehmen({ quelle: 'telefonbuch', vorname: t.vorname, nachname: t.nachname, geburtsdatum: t.geburt, nummer: t.nummer, geschlecht: t.geschlecht, geprueft: true }); } });
      if (suche) feld.addEventListener('input', function () { form.hidden = true; });
    }
    // o.auslassen(p) = true: Diesen Patienten des Tabs nicht von selbst zeigen (Kalender: Sein Termin ist gerade vergeben). Für andere Module bleibt er gewählt.
    function zeichnen() { var p = PH && PH.lesen(); if (p && (!p.quelle || (o.auslassen && o.auslassen(p)))) p = null; if (p) gewaehlt(p); else leer(); return p; }
    var start = zeichnen();
    if (start) melden(start, true);   // true = schon im Tab gewählt (nicht eben angeklickt)
    // Der Tab bekam gerade einen anderen Patienten (Zugang zu T2med abgelaufen, Eintrag geöffnet): Karte und Modul ziehen nach.
    // Zeichnet ein Modul seine Karte neu, gilt nur die jüngste Auswahl an diesem Platz.
    var ich = ziel.phWahl = {};
    document.addEventListener('ph-gewaehlt', function (e) {
      if (ziel.phWahl !== ich || !ziel.isConnected || !e.detail || !e.detail.quelle || (o.auslassen && o.auslassen(e.detail))) return;
      gewaehlt(e.detail);
      melden(e.detail, true);
    });
    return { neu: zeichnen };
  };
  window.Praxisherz.t2medMarke = function (titel) {
    var m = document.createElement('span');
    m.className = 'tag t2med';
    m.title = titel || 'Patient aus T2med übergeben';
    m.appendChild(window.Praxisherz.symbol('herz-voll'));
    m.appendChild(document.createTextNode('T2med'));
    return m;
  };
})();

// Datumsfelder überall (Wunsch des Nutzers, 02.12.2026): h = heute, g = gestern, m = morgen; + und − springen einen Tag weiter bzw. zurück.
// Gilt für alle <input type="date"> in Basis und Modulen (Module im Rahmen laden core.js); ohne Wert zählen + und − ab heute.
(function () {
  'use strict';
  function iso(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
  function tag(verschiebung, ab) {
    var d = ab ? new Date(ab + 'T12:00:00') : new Date();
    if (isNaN(d.getTime())) d = new Date();
    d.setDate(d.getDate() + verschiebung);
    return iso(d);
  }
  document.addEventListener('keydown', function (e) {
    var f = e.target;
    if (!f || f.tagName !== 'INPUT' || f.type !== 'date' || f.readOnly || f.disabled || e.ctrlKey || e.metaKey || e.altKey) return;
    var t = e.key.toLowerCase(), neu = null;
    if (t === 'h') neu = tag(0);
    else if (t === 'g') neu = tag(-1);
    else if (t === 'm') neu = tag(1);
    else if (t === '+') neu = tag(1, f.value);
    else if (t === '-') neu = tag(-1, f.value);
    if (neu === null) return;
    e.preventDefault();
    if ((f.min && neu < f.min) || (f.max && neu > f.max)) return;   // Grenzen des Feldes achten
    f.value = neu;
    f.dispatchEvent(new Event('input', { bubbles: true }));
    f.dispatchEvent(new Event('change', { bubbles: true }));
  });
})();

// Schließungen: Vertretungspraxen per „+“ ergänzen (ohne zu speichern); Von/Bis jeder Zeile sind mit dem ganzen Zeitraum vorbelegt
// und folgen dem Zeitraum oben, solange sie niemand von Hand geändert hat.
(() => {
  const liste = document.querySelector('[data-zt-vt]')
  if (!liste) return
  const form = liste.closest('form')
  const von = form.querySelector('input[name="von"]'), bis = form.querySelector('input[name="bis"]')
  const ziel = () => [von.value, bis.value || von.value]
  const zeilen = () => Array.from(liste.querySelectorAll('.zt-vzeile'))
  const belegen = (zeile, immer) => {
    const [a, b] = ziel()
    zeile.querySelectorAll('input[type="date"]').forEach((feld, i) => {
      if (feld.value === '' || immer || feld.dataset.auto === '1') { feld.value = i === 0 ? a : b; feld.dataset.auto = '1' }
    })
  }
  const merken = (zeile) => zeile.querySelectorAll('input[type="date"]').forEach(feld => feld.addEventListener('change', () => { feld.dataset.auto = '' }))
  zeilen().forEach(zeile => { belegen(zeile, false); merken(zeile) })
  ;[von, bis].forEach(feld => feld.addEventListener('change', () => zeilen().forEach(zeile => belegen(zeile, false))))
  const plus = form.querySelector('[data-zt-plus]')
  if (plus) plus.addEventListener('click', () => {
    const alle = zeilen(), neu = alle[alle.length - 1].cloneNode(true)
    neu.querySelectorAll('select').forEach(feld => { feld.value = '' })
    neu.querySelectorAll('input').forEach(feld => { feld.value = ''; feld.dataset.auto = '' })
    const marke = neu.querySelector('.zt-vp')
    if (marke && marke.firstChild && marke.firstChild.nodeType === 3) marke.firstChild.textContent = 'Vertretungspraxis ' + (alle.length + 1)
    liste.append(neu); belegen(neu, true); merken(neu)
    const wahl = neu.querySelector('select'); if (wahl) wahl.focus()
  })
})();

// Schließungen: „So hört es der Anrufer“ und der Homepage-Text folgen der Eingabe sofort. Der Server rechnet die Texte
// (aktion=vorschau, nichts wird gespeichert); bei unvollständiger Eingabe bleibt der letzte Stand mit Hinweis stehen.
(() => {
  const box = document.querySelector('[data-zt-vorschau]')
  if (!box) return
  const aktion = box.closest('section') && box.closest('section').querySelector('form input[name="aktion"][value="ereignis"]')
  const form = aktion && aktion.form
  if (!form) return
  const ansage = box.querySelector('[data-zt-ansage]'), titel = box.querySelector('[data-zt-hptitel]'), satz = box.querySelector('[data-zt-hpsatz]')
  let uhr = null, nr = 0
  const holen = () => {
    const daten = new URLSearchParams(new FormData(form))
    daten.set('aktion', 'vorschau')
    const meine = ++nr
    fetch(form.action, { method: 'POST', body: daten, credentials: 'same-origin', headers: { 'X-Praxisherz-Hintergrund': '1' } })
      .then(r => r.json())
      .then(j => {
        if (meine !== nr) return
        box.classList.toggle('zt-veraltet', !j.ok)
        if (j.ok) { ansage.textContent = '„' + j.ansage + '“'; titel.textContent = j.titel + ':'; satz.textContent = j.satz; box.removeAttribute('title') }
        else box.title = j.fehler || ''
      })
      .catch(() => {})
  }
  const spaeter = () => { clearTimeout(uhr); uhr = setTimeout(holen, 400) }
  form.addEventListener('input', spaeter)
  form.addEventListener('change', spaeter)
  form.addEventListener('click', e => { if (e.target.closest && e.target.closest('[data-zt-plus]')) spaeter() })
})();

// Vertretung anfragen (Matrix): Knopf zeigt „3 Anfragen an 2 Praxen (1 E-Mail, 1 Fax)“; „In den Fax-Ausgang“ legt den Bogen als Entwurf
// mit Faxnummer in den Ausgang des Moduls Dokumente (gleiche Sitzung, CSRF der Basis gilt dort) und öffnet ihn.
(() => {
  const knopf = document.querySelector('[data-zt-senden]')
  if (knopf) {
    const form = knopf.closest('form'), text = knopf.querySelector('span')
    const zaehlen = () => {
      const an = Array.from(form.querySelectorAll('input[name="w[]"]:checked'))
      const praxen = {}
      an.forEach(x => { praxen[x.dataset.ztPraxis] = x.dataset.ztWeg })
      const wege = Object.values(praxen), mail = wege.filter(w => w === 'mail').length, fax = wege.length - mail
      text.textContent = an.length ? 'Senden: ' + an.length + (an.length === 1 ? ' Anfrage' : ' Anfragen') + ' an ' + wege.length + (wege.length === 1 ? ' Praxis' : ' Praxen')
        + ' (' + [mail ? mail + ' E-Mail' + (mail > 1 ? 's' : '') : '', fax ? fax + ' Fax' : ''].filter(Boolean).join(', ') + ')' : 'Gewählte anfragen'
    }
    form.addEventListener('change', zaehlen)
    zaehlen()
  }
  document.addEventListener('click', e => {
    const k = e.target.closest ? e.target.closest('[data-zt-fax]') : null
    if (!k) return
    k.disabled = true
    fetch(k.dataset.ztFax, { credentials: 'same-origin' })
      .then(r => { if (!r.ok) throw new Error('Bogen nicht abrufbar (HTTP ' + r.status + ')'); return r.blob() })
      .then(pdf => fetch('/dokumente/ausgang/hochladen', { method: 'POST', credentials: 'same-origin', body: pdf, headers: { 'Content-Type': 'application/octet-stream',
        'X-Praxisherz-Csrf': k.dataset.csrf, 'X-Dokumente-Datei': encodeURIComponent('Vertretungsanfrage.pdf'), 'X-Dokumente-Nummer': encodeURIComponent(k.dataset.nummer),
        'X-Dokumente-Name': encodeURIComponent(k.dataset.name) } }))
      .then(r => r.json().then(d => { if (!r.ok || !d.ok) throw new Error(d.error || 'Ablegen fehlgeschlagen (HTTP ' + r.status + ')'); location.href = '/dokumente/ausgang?id=' + d.id }))
      .catch(f => { k.disabled = false; if (window.Praxisherz && Praxisherz.meldung) Praxisherz.meldung(f.message, false, k) })
  })
})();

// Praxiskalender: Ebenen „Team“ und „Lehrpraxis“ ein- und ausblenden (Wahl je Browser gemerkt).
(() => {
  const leiste = document.querySelector('[data-zt-ebenen]')
  const jahr = document.querySelector('[data-zt-jahr]')
  if (!leiste || !jahr) return
  const karte = jahr.closest('section') || jahr
  let aus = []
  try { aus = JSON.parse(localStorage.getItem('ph-kal-ebenen') || '[]') } catch (e) { aus = [] }
  if (!Array.isArray(aus)) aus = []
  const zeigen = () => leiste.querySelectorAll('[data-ebene]').forEach(k => {
    const weg = aus.includes(k.dataset.ebene)
    k.classList.toggle('on', !weg)
    k.setAttribute('aria-pressed', weg ? 'false' : 'true')
    karte.classList.toggle('ohne-' + k.dataset.ebene, weg)
  })
  leiste.addEventListener('click', ev => {
    const k = ev.target.closest('[data-ebene]')
    if (!k) return
    const e = k.dataset.ebene
    aus = aus.includes(e) ? aus.filter(x => x !== e) : aus.concat(e)
    try { localStorage.setItem('ph-kal-ebenen', JSON.stringify(aus)) } catch (err) { /* ohne Speicher gilt die Wahl bis zum Neuladen */ }
    zeigen()
  })
  zeigen()
})();

// Jahresplaner der Öffnungszeiten: Tage mit der Maus überstreichen = Zeitraum wählen (danach rechts „Praxis geschlossen | Wir vertreten“).
// Ohne Ziehen bleibt es ein Klick auf den Tag (Link). Am Handy: Tag antippen, Zeitraum dann im Formular ändern.
(() => {
  const jahr = document.querySelector('[data-zt-jahr]')
  if (!jahr) return
  let start = null, ende = null, gezogen = false
  const tagVon = el => { const t = el && el.closest ? el.closest('a.t[data-d]') : null; return t && jahr.contains(t) ? t.dataset.d : null }
  const zeigen = () => {
    const [a, b] = start < ende ? [start, ende] : [ende, start]
    jahr.querySelectorAll('a.t[data-d]').forEach(t => t.classList.toggle('zieh', start !== null && t.dataset.d >= a && t.dataset.d <= b))
  }
  jahr.addEventListener('pointerdown', e => {
    if (e.pointerType !== 'mouse' || e.button !== 0) return
    const d = tagVon(e.target)
    if (!d) return
    start = ende = d; gezogen = false
    e.preventDefault()
  })
  document.addEventListener('pointermove', e => {
    if (start === null) return
    const d = tagVon(document.elementFromPoint(e.clientX, e.clientY))
    if (d && d !== ende) { ende = d; gezogen = true; zeigen() }
  })
  document.addEventListener('pointerup', () => {
    if (start === null) return
    const [a, b] = start < ende ? [start, ende] : [ende, start]
    start = null
    if (!gezogen) { zeigen(); return }
    location.href = jahr.dataset.ztJahr + '&von=' + a + '&bis=' + b
  })
  jahr.addEventListener('click', e => { if (gezogen) { e.preventDefault(); gezogen = false } })
})();

// Ladezustand nach dem Klick (Paket 2): Der Absendeknopf eines POST-Formulars zeigt „arbeitet“ und nimmt keinen zweiten Klick an,
// bis die nächste Seite da ist. Formulare, die ein Skript selbst abschickt (preventDefault), und data-ohne-warten bleiben unberührt.
(function () {
  'use strict';
  var frei = function (k) { k.removeAttribute('aria-busy'); k.removeAttribute('data-wartet'); };
  document.addEventListener('click', function (e) {
    var k = e.target.closest ? e.target.closest('button[data-wartet], input[data-wartet]') : null;
    if (k) { e.preventDefault(); e.stopImmediatePropagation(); }   // zweiter Klick, während die Seite lädt
  }, true);
  document.addEventListener('submit', function (e) {
    var form = e.target, k = e.submitter;
    if (!(form instanceof HTMLFormElement) || !k || (form.method || '').toLowerCase() !== 'post' || form.hasAttribute('data-ohne-warten') || form.target === '_blank') return;
    setTimeout(function () {
      if (e.defaultPrevented) return;
      k.setAttribute('aria-busy', 'true'); k.setAttribute('data-wartet', '1');
      setTimeout(function () { frei(k); }, 8000);   // z. B. Download ohne Seitenwechsel
    }, 0);
  });
  window.addEventListener('pageshow', function () { Array.prototype.forEach.call(document.querySelectorAll('[data-wartet]'), frei); });
})();

// Einstellungen der Module einheitlich (Entwurf C, Wahl des Nutzers 02.12.2026): Ein Behälter mit data-einst, dessen Kinder Ausklappzeilen
// (details.fold) oder Karten (section.card mit Überschrift) sind, wird zu „Bereiche links mit Symbol, Inhalt rechts“. Ein Punkt steht nur dort, wo etwas zu tun ist; die Reihenfolge bleibt immer gleich. Ohne Skript bleiben die Ausklappzeilen.
// Der gewählte Bereich steht in der Adresse (#id), damit Links aus dem Einrichtungs-Überblick weiter stimmen.
(function () {
  'use strict';
  // Symbol je Bereich: gleiches Thema = gleiches Symbol. Vorrang hat data-symbol="<name>" am Bereich (Namen aus core/php/Symbole.php),
  // sonst entscheidet die Überschrift: der erste Eintrag, von dem ein Wort darin vorkommt (Groß-/Kleinschreibung egal, „^“ = am Wortanfang).
  // Dieselbe Tabelle steht in docs/MODUL-GESTALTUNG.md (Test tests/core/test_einst_symbole.py hält beide gleich).
  var EINST_SYMBOLE = [
    ['checkliste', ['überblick', 'checkliste', '^aufgaben ', '^danach ']],
    ['ki', ['^ki ', 'künstliche intelligenz']],
    ['karte', ['zahlung und druck', 'bezahlen']],
    ['drucken', ['drucke', 'etikett']],
    ['archiv', ['aufbewahr', 'löschfrist', 'archiv']],
    ['schluessel', ['stiftdaten', 'strichverlauf']],
    ['unterschrift', ['einwilligung', '^unterschrift ']],
    ['euro', ['zahlung', 'sumup', 'tarif', 'gehalt', 'zuschläge']],
    ['beleg', ['eigene rechnung']],
    ['rechnung', ['rechnungen aus', 'hzv pauschale']],
    ['haken', ['^knöpfe ', '^bestätigungen ']],
    ['arzt', ['vidier', 'arzt und', 'ärzte und quali']],
    ['herz', ['t2med', '^akte ', '4 stunden']],
    ['ordner', ['ordner und', 'mail ordner', 'netzwerkspeicher']],
    ['mail', ['e mail', 'postf', '^kim ']],
    ['sms', ['^sms ']],
    ['bearbeiten', ['texte', 'antworten', 'vorlage', '^anweisung ']],
    ['fax', ['fax']],
    ['eingang', ['eingang', 'eingänge', 'anfrage']],
    ['schloss', ['schutz', 'sicherheit', 'sperren', 'gesperrt']],
    ['wartet', ['zeitmodell']],
    ['uhr', ['zeiterfassung', 'zeitfenster', 'öffnungszeit', 'liegen zurück', '^zeiten ']],
    ['glocke', ['erinner', 'vormerk', 'benachrichtig', '^töne ', '^hinweise ']],
    ['reise', ['urlaub']],
    ['flagge', ['verpasst']],
    ['kalender', ['plan ', 'termin']],
    ['liste', ['anlässe', 'ziffergruppen', '^wörterliste ']],
    ['sono-schilddruese', ['tirads']],
    ['tabelle', ['buchhaltung', 'messwert', 'rechner', 'beträge']],
    ['team', ['benutzer', 'personen', 'funktionen', 'zuständigkeit', 'bewerbung', 'rufgruppen']],
    ['verlauf', ['protokoll', 'zustand', 'eingelesene']],
    ['statistik', ['auswertung', 'scores', 'statistik', '^übersicht']],
    ['stern', ['bewert']],
    ['etikett', ['benennung']],
    ['filter', ['regeln']],
    ['pdf', ['pdf', 'aufbereitung']],
    ['import', ['übernehmen', 'import', 'wordpress', 'pad software']],
    ['bild', ['bilder']],
    ['pad', ['^pad ', 'pads', 'tablet']],
    ['bildschirm', ['arbeitspl', 'online buchen']],
    ['warnung', ['notfall']],
    ['thermometer', ['kühlschr']],
    ['geraet', ['gerät']],
    ['arztpraxis', ['google', 'praxis und', 'zur praxis', 'fachrichtung', 'regelpaket']],
    ['senden', ['versand']],
    ['link', ['feste links', 'direktlinks', 'verbindung', 'briefkasten']],
    ['dokument', ['fortbildung', 'nachweis']],
    ['telefon', ['^telefon']],
    ['ansehen', ['^anzeige ']],
    ['pflaster', ['verbandbuch', 'unfall']],
    ['puls', ['^dmp ']],
    ['mikrofon', ['^aufnahme starten ']],
    ['einstellungen', ['einrichten']]
  ];
  var symbolZu = function (z, wort) {
    var eigen = z.getAttribute('data-symbol');
    if (eigen) return eigen;
    var t = ' ' + wort.toLowerCase().replace(/[^a-zäöüß0-9]+/g, ' ') + ' ';
    for (var i = 0; i < EINST_SYMBOLE.length; i++) {
      if (EINST_SYMBOLE[i][1].some(function (w) { return t.indexOf(w.charAt(0) === '^' ? ' ' + w.slice(1) : w) >= 0; })) return EINST_SYMBOLE[i][0];
    }
    return 'einstellungen';
  };
  var einst = function (kasten, nr) {
    // Ein Bereich ist eine Ausklappzeile, eine Karte oder ein Thema (section.einst-thema[data-titel]) mit mehreren davon untereinander.
    var zeilen = Array.prototype.filter.call(kasten.children, function (k) { return k.classList.contains('einst-thema') || (k.tagName === 'DETAILS' && k.classList.contains('fold')) || (k.tagName === 'SECTION' && k.classList.contains('card') && k.querySelector('h2, h3')); });
    // Nur ein Thema sichtbar (z. B. nur ein Recht): keine Leiste, seine Teile stehen offen
    if (zeilen.length === 1 && zeilen[0].classList.contains('einst-thema')) Array.prototype.forEach.call(zeilen[0].querySelectorAll(':scope > details.fold'), function (t) { t.open = true; });
    if (zeilen.length < 2) return;
    var nav = document.createElement('nav'), inhalt = document.createElement('div');
    nav.className = 'einst-nav'; nav.setAttribute('aria-label', 'Bereiche der Einstellungen'); inhalt.className = 'einst-inhalt';
    var teile = function (z) { return Array.prototype.filter.call(z.children, function (k) { return k.matches('details.fold, section.card'); }); };
    var titel = function (z) {
      if (z.hasAttribute('data-titel')) return z.getAttribute('data-titel');
      var s = z.querySelector(':scope > summary');
      if (!s) { s = z.querySelector('h2, h3'); if (!s) return 'Bereich'; s = s.cloneNode(true); Array.prototype.forEach.call(s.querySelectorAll('.tag, .zaehler, svg, small, button'), function (x) { x.remove(); }); return s.textContent.trim(); }
      var t = s.querySelector('h2, h3, strong'); if (t) return t.textContent.trim();
      var kopie = s.cloneNode(true); Array.prototype.forEach.call(kopie.querySelectorAll('.tag, .mark-icon, .zaehler, svg, small'), function (x) { x.remove(); });
      return kopie.textContent.trim();
    };
    var stufe = function (z) {
      if (z.classList.contains('einst-thema')) return Math.max.apply(null, [0].concat(teile(z).map(stufe)));
      var s = z.querySelector(':scope > summary') || z.querySelector('h2, h3'); if (!s) return 0;
      if (s.querySelector('.tag.err, .mark-icon.err, .mark-icon.bad, .mark-icon.error') || z.classList.contains('err')) return 2;
      if (s.querySelector('.tag.warn, .mark-icon.warn, .mark-icon.todo, .mark-icon.open') || z.classList.contains('warn')) return 1;
      return 0;
    };
    // Punkt: Zustand der Überschrift; hat sie keinen, zählt eine sichtbare Fehlermeldung im Bereich (sonst fiele sie links nicht auf).
    var lage = function (z) {
      if (z.classList.contains('einst-thema')) return Math.max.apply(null, [0].concat(teile(z).map(lage)));
      var s = z.querySelector(':scope > summary') || z.querySelector('h2, h3');
      return stufe(z) || (s && !s.querySelector('.tag, .mark-icon') && z.querySelector('p.error:not([hidden]):not(:empty)') ? 1 : 0);
    };
    var merker = 'ph-einst:' + location.pathname + ':' + nr, knoepfe = [];
    var waehlen = function (z, merken) {
      zeilen.forEach(function (x, i) { var an = x === z; x.hidden = !an; if (an && x.tagName === 'DETAILS') x.open = true; if (an) teile(x).forEach(function (t) { if (t.tagName === 'DETAILS' && x.classList.contains('einst-thema')) t.open = true; }); knoepfe[i].classList.toggle('an', an); if (an) knoepfe[i].setAttribute('aria-current', 'true'); else knoepfe[i].removeAttribute('aria-current'); });
      if (merken) { try { sessionStorage.setItem(merker, String(zeilen.indexOf(z))); } catch (e) { /* ohne Merker */ } if (z.id && history.replaceState) history.replaceState(null, '', '#' + z.id); }
    };
    // Punkt nur, wenn etwas zu tun ist; für Vorleseprogramme mit Text
    var punkt = function (k, s) {
      var p = k.lastChild, klasse = 'einst-pkt' + (s === 2 ? ' rot' : s === 1 ? ' gelb' : ''), t = s === 2 ? 'Bitte ansehen' : s === 1 ? 'Noch offen' : '';
      if (p.className === klasse) return;
      p.className = klasse; p.title = t;
      if (t) { p.setAttribute('role', 'img'); p.setAttribute('aria-label', t); } else { p.removeAttribute('role'); p.removeAttribute('aria-label'); }
    };
    // Die Reihenfolge links bleibt immer gleich, damit jeder Punkt an seinem Platz steht; wo etwas fehlt, zeigt es der Punkt.
    var ordnen = function () { zeilen.forEach(function (z, i) { punkt(knoepfe[i], lage(z)); if (!knoepfe[i].parentElement) nav.appendChild(knoepfe[i]); }); };
    // Thema aus drei oder mehr Teilen: oben ihre Namen zum Anspringen
    zeilen.forEach(function (z) {
      var t = teile(z); if (!z.classList.contains('einst-thema') || t.length < 3) return;
      var leiste = document.createElement('nav'); leiste.className = 'vg-chips einst-teile'; leiste.setAttribute('aria-label', titel(z));
      t.forEach(function (x) {
        var k = document.createElement('button'); k.type = 'button'; k.className = 'vg-chip'; k.textContent = titel(x);
        k.addEventListener('click', function () { x.scrollIntoView({ block: 'start', behavior: 'smooth' }); if (x.id && history.replaceState) history.replaceState(null, '', '#' + x.id); });
        leiste.appendChild(k);
      });
      z.insertBefore(leiste, z.firstChild);
    });
    zeilen.forEach(function (z) {
      var k = document.createElement('button'); k.type = 'button';
      var wort = titel(z), text = document.createElement('span'); text.textContent = wort;
      k.appendChild(window.Praxisherz.symbol(symbolZu(z, wort))); k.appendChild(text); k.appendChild(document.createElement('i'));
      k.addEventListener('click', function () { waehlen(z, true); });
      knoepfe.push(k);
    });
    kasten.insertBefore(nav, zeilen[0]); kasten.insertBefore(inhalt, zeilen[0]);
    zeilen.forEach(function (z) { inhalt.appendChild(z); z.einstWaehlen = function () { waehlen(z, false); }; });
    Array.prototype.slice.call(kasten.children).forEach(function (k) { if (k !== nav && k !== inhalt) inhalt.appendChild(k); });   // übrige Hinweise unter den Bereich
    kasten.classList.add('einst-an');
    ordnen();
    var start = null, anker = location.hash.slice(1);
    if (anker) zeilen.forEach(function (z) { if (z.id === anker || (z.querySelector && document.getElementById(anker) && z.contains(document.getElementById(anker)))) start = z; });
    if (!start) { try { var g = sessionStorage.getItem(merker); if (g !== null && zeilen[+g]) start = zeilen[+g]; } catch (e) { /* ohne Merker */ } }
    if (!start) { var rot = zeilen.filter(function (z) { return stufe(z) === 2; })[0], gelb = zeilen.filter(function (z) { return stufe(z) === 1; })[0]; start = rot || gelb || zeilen[0]; }
    waehlen(start, false);
    // In einem Thema mit mehreren Teilen zum gesuchten Teil rollen (oben in der Seite war es beim Öffnen noch verborgen).
    var hin = function () { var el = location.hash.length > 1 && document.getElementById(location.hash.slice(1)); if (el && el.closest('.einst-thema') && !el.matches('.einst-thema')) el.scrollIntoView({ block: 'start' }); };
    hin();
    window.addEventListener('hashchange', function () { var a = location.hash.slice(1), el = a && document.getElementById(a); if (el) { zeilen.forEach(function (z) { if (z === el || z.contains(el)) waehlen(z, false); }); hin(); } });
    if (window.MutationObserver) new MutationObserver(ordnen).observe(inhalt, { subtree: true, attributes: true, attributeFilter: ['class'] });
  };
  Array.prototype.forEach.call(document.querySelectorAll('[data-einst]'), einst);
  // Für Seiten, die ihre Bereiche erst im Browser aufbauen (Kasse): Praxisherz.einst(behälter) richtet das Gerüst nachträglich ein.
  window.Praxisherz = window.Praxisherz || {};
  window.Praxisherz.einst = function (kasten) { if (kasten && !kasten.classList.contains('einst-an')) einst(kasten, kasten.id || 'x'); };
})();

// Praxislogo für den Briefkopf (Einrichtung → Praxisdaten): Der Browser liest die Bilddatei und trägt sie als Text ins Formular ein,
// weil die Basis keine Datei-Uploads annimmt. Geprüft wird hier nur grob (Art, Größe); der Server prüft erneut.
(function () {
  'use strict';
  var form = document.querySelector('form[data-logo-form]');
  if (!form || !window.FileReader) return;
  var wahl = form.querySelector('[data-logo-datei]'), meldung = form.querySelector('[data-logo-meldung]'), knopf = form.querySelector('button');
  wahl.addEventListener('change', function () {
    var d = wahl.files && wahl.files[0];
    knopf.disabled = true; form.elements.daten.value = ''; meldung.textContent = d ? '' : 'Zuerst eine Bilddatei wählen.';
    if (!d) return;
    var typ = d.type === 'image/png' ? 'png' : d.type === 'image/jpeg' ? 'jpeg' : '';
    if (!typ) { meldung.textContent = 'Bitte eine PNG- oder JPEG-Datei wählen.'; return; }
    if (d.size > 300000) { meldung.textContent = 'Die Datei ist zu groß (höchstens 300 KB). Bitte das Logo kleiner speichern.'; return; }
    var l = new FileReader();
    l.onload = function () {
      var s = String(l.result), i = s.indexOf(',');
      if (i < 0) { meldung.textContent = 'Die Datei konnte nicht gelesen werden.'; return; }
      form.elements.typ.value = typ; form.elements.daten.value = s.slice(i + 1);
      meldung.textContent = d.name + ' gewählt (' + Math.round(d.size / 1024) + ' KB).'; knopf.disabled = false;
    };
    l.onerror = function () { meldung.textContent = 'Die Datei konnte nicht gelesen werden.'; };
    l.readAsDataURL(d);
  });
})();

// KI-Anbieter (Einrichtung → Verbindungen → KI): Wahl „IONOS“ oder „STACKIT“ zeigt deren Modelle zur Auswahl und trägt die Vorgaben in leere Felder ein.
(function () {
  document.querySelectorAll('form select[name="art"]').forEach(function (wahl) {
    var form = wahl.form;
    if (!form || !form.querySelector('[data-ki-vorgabe]')) return;
    wahl.addEventListener('change', function () {
      var text = form.querySelector('input[name="modell"]');
      if (text && document.getElementById('ki-' + wahl.value + '-text')) text.setAttribute('list', 'ki-' + wahl.value + '-text');
      var tonFeld = form.querySelector('[name="modell_ton"]');
      if (tonFeld) tonFeld.setAttribute('list', document.getElementById('ki-' + wahl.value + '-ton') ? 'ki-' + wahl.value + '-ton' : 'ki-ionos-ton');
      form.querySelectorAll('[data-ki-art]').forEach(function (h) { h.hidden = h.getAttribute('data-ki-art') !== wahl.value; });
      form.querySelectorAll('[data-ki-vorgabe]').forEach(function (feld) {
        var v = {};
        try { v = JSON.parse(feld.getAttribute('data-ki-vorgabe')) || {}; } catch (e) { v = {}; }
        // Auch die Vorgabe der vorher gewählten Art ersetzen, sonst bliebe z. B. ein IONOS-Modell beim eigenen Server stehen. Selbst Eingetragenes bleibt.
        var alt = feld.value.trim(), fremd = Object.keys(v).some(function (k) { return k !== wahl.value && v[k] !== '' && v[k] === alt; });
        if (!alt || fremd) feld.value = typeof v[wahl.value] === 'string' ? v[wahl.value] : '';
      });
    });
  });
})();

// AVV je Verbindung (Einrichtung → Verbindungen): PDF in Teilen hochladen (die Basis nimmt höchstens 1 MB je Anfrage und keine Formular-Uploads).
(function () {
  function b64(bytes) {
    var s = '';
    for (var i = 0; i < bytes.length; i += 0x8000) s += String.fromCharCode.apply(null, bytes.subarray(i, i + 0x8000));
    return btoa(s).replace(/\+/g, '-').replace(/\//g, '_');
  }
  // Unterschriebenes PDF einer Auskunftsperson (Praxis → Verzeichnis): gleicher Weg, eigene Adresse; der Name der Datei geht nicht mit
  document.querySelectorAll('input[data-avv-hochladen], input[data-ap-hochladen]').forEach(function (feld) {
    var ap = feld.hasAttribute('data-ap-hochladen');
    feld.addEventListener('change', function () {
      var datei = feld.files && feld.files[0];
      if (!datei) return;
      var key = feld.getAttribute(ap ? 'data-ap-hochladen' : 'data-avv-hochladen');
      var teil = parseInt(feld.getAttribute('data-teil'), 10) || 524288;
      var max = parseInt(feld.getAttribute('data-max'), 10) || 10485760;
      var meldung = document.querySelector('[data-' + (ap ? 'ap' : 'avv') + '-meldung="' + key + '"]');
      var zeigen = function (text, fehler) { if (!meldung) return; meldung.hidden = false; meldung.textContent = text; meldung.classList.toggle('error', !!fehler); };
      if (datei.size > max) { zeigen('Das PDF darf höchstens ' + Math.round(max / 1048576) + ' MB groß sein.', true); feld.value = ''; return; }
      var knopf = feld.closest('label');
      if (knopf) knopf.setAttribute('aria-busy', 'true');
      datei.arrayBuffer().then(function (puffer) {
        var bytes = new Uint8Array(puffer);
        var von = 0;
        var weiter = function () {
          var stueck = bytes.subarray(von, Math.min(von + teil, bytes.length));
          var daten = new URLSearchParams();
          daten.set('csrf', feld.getAttribute('data-csrf'));
          if (ap) { daten.set('rid', feld.getAttribute('data-rid')); daten.set('aid', key); }
          else { daten.set('aktion', 'avv-teil'); daten.set('v', key); daten.set('name', datei.name); }
          daten.set('von', String(von)); daten.set('gesamt', String(bytes.length));
          daten.set('daten', b64(stueck));
          zeigen('Wird hochgeladen … ' + Math.round(von * 100 / bytes.length) + ' %');
          return fetch(ap ? '/verwaltung/patienten/auskunft' : '/verwaltung/verbindungen', { method: 'POST', body: daten, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json().catch(function () { return { ok: false, meldung: 'Fehler beim Hochladen (HTTP ' + r.status + ').' }; }); })
            .then(function (j) {
              if (!j.ok) throw new Error(j.meldung || 'Fehler beim Hochladen.');
              von += stueck.length;
              if (j.fertig) { location.reload(); return; }
              return weiter();
            });
        };
        return weiter();
      }).catch(function (e) {
        zeigen(e.message || 'Fehler beim Hochladen.', true);
        if (knopf) knopf.removeAttribute('aria-busy');
        feld.value = '';
      });
    });
  });
})();

// Praxis → Verzeichnis: Suche beim Tippen (Wunsch des Nutzers 23.12.2026). Fragt dieselbe Seite wie Enter und tauscht nur Treffer und
// Filter aus; der offene Eintrag rechts bleibt stehen. Namensteile in beliebiger Reihenfolge („mus ma“) findet der Server (Verzeichnis::suchen).
(function () {
  const form = document.querySelector('form.vz-suche'), feld = form && form.querySelector('input[name="q"]');
  if (!feld) return;
  let uhr = 0, abbruch = null, zuletzt = feld.value.trim(), still = false;   // still: von der Seite ausgefüllt (Patient des Tabs) – der Name kommt nicht in die Adresse
  const gesucht = () => feld.dispatchEvent(new CustomEvent('vz-gesucht', { detail: document.querySelectorAll('.vz-liste a.vz-zeile').length }));
  const suchen = async () => {
    const q = feld.value.trim();
    if (q === zuletzt) { if (still) gesucht(); return; }
    zuletzt = q;
    if (abbruch) abbruch.abort();                 // nur die Antwort zur letzten Eingabe zählt
    abbruch = new AbortController();
    const ziel = form.getAttribute('action') + '?' + new URLSearchParams(new FormData(form)).toString();
    try {
      const r = await fetch(ziel, { credentials: 'same-origin', signal: abbruch.signal, headers: { Accept: 'text/html' } });
      const neu = new DOMParser().parseFromString(await r.text(), 'text/html');
      const zeilen = neu.querySelector('.vz-liste .vz-zeilen');
      if (!r.ok || r.redirected || !zeilen) throw new Error('Antwort');
      for (const was of ['.vg-chips', '.vz-zeilen']) {
        const alt = document.querySelector('.vz-liste ' + was), jetzt = neu.querySelector('.vz-liste ' + was);
        if (alt && jetzt) alt.replaceWith(document.adoptNode(jetzt));
      }
      const hier = new URL(location.href);          // wie nach Enter: Neu laden und „Zurück zur Suche“ behalten die Eingabe
      if (q && !still) hier.searchParams.set('q', q); else hier.searchParams.delete('q');
      if (!form.elements.filter) hier.searchParams.delete('filter');
      history.replaceState(history.state, '', hier);
      if (still) document.querySelectorAll('.vz-liste a.vg-chip').forEach((a) => { const u = new URL(a.href); u.searchParams.delete('q'); a.href = u.href; });
      gesucht();
    } catch (e) {
      if (e.name !== 'AbortError') zuletzt = null;   // Verbindung weg oder abgemeldet: Enter lädt die Seite wie bisher
    }
  };
  feld.addEventListener('input', () => { still = feld.dataset.still === '1'; delete feld.dataset.still; clearTimeout(uhr); uhr = setTimeout(suchen, 200); });
})();

// Praxis → Verzeichnis: Liste aus T2med (CSV) einlesen. Die Datei geht roh in Teilen an die Basis (Anfragen bis 1 MB), danach liest der
// Server sie in kurzen Schritten; der Balken zeigt beides. Datei wählen oder auf die Fläche ziehen – es beginnt sofort.
// Dazu: Patientennummer aus T2med nur nach dem Haken unter der Warnung bearbeitbar.
(function () {
  var nrFeld = document.querySelector('input[data-vz-nr]');
  var nrHaken = document.querySelector('input[name="nummer_aendern"]');
  if (nrFeld && nrHaken) nrHaken.addEventListener('change', function () { nrFeld.readOnly = !nrHaken.checked; if (nrHaken.checked) nrFeld.focus(); });
  document.querySelectorAll('[data-vz-ablage]').forEach(function (ablage) {        // ganze Patientenliste, Listen der Privat- und der HZV-Patienten, je in ihrem Feld
  var q = function (s) { return ablage.closest('[data-vz-feld], section').querySelector(s); };
  var wahl = ablage.querySelector('[data-vz-datei]'), lauf = q('[data-vz-lauf]'), balken = q('[data-vz-balken]'), status = q('[data-vz-status]'), fehler = q('[data-vz-fehler]');
  var zahl = function (n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
  var aktiv = false;
  var zeigen = function (anteil, text) { balken.value = Math.round(anteil * 100); status.textContent = text; };
  var senden = function (url, koerper) {
    return fetch(url, { method: 'POST', credentials: 'same-origin', body: koerper,
      headers: { 'Content-Type': 'application/octet-stream', 'X-Praxisherz-Csrf': ablage.getAttribute('data-csrf'), 'X-Praxisherz-Hintergrund': '1' } })
      .then(function (r) {
        return r.text().then(function (t) {
          var j = null;
          try { j = JSON.parse(t); } catch (e) { j = null; }
          if (r.ok && j && j.ok) return j;
          throw new Error((j && j.fehler) || ('Das Einlesen hat nicht geklappt (HTTP ' + r.status + '). Bitte noch einmal versuchen.'));
        });
      }, function () { throw new Error('Keine Verbindung zum Server. Bitte noch einmal versuchen.'); });
  };
  var abbruch = function (text) { aktiv = false; lauf.hidden = true; ablage.hidden = false; wahl.value = ''; fehler.textContent = text; fehler.hidden = false; };
  // Hochladen = erste Hälfte des Balkens, Lesen = bis 95 %, Vergleich = Rest.
  var lesen = function () {
    return senden(ablage.getAttribute('data-ziel') + '/lesen', '').then(function (j) {
      if (j.phase === 'bereit') { zeigen(1, 'Fertig – der Vergleich wird angezeigt …'); location.href = ablage.getAttribute('data-weiter'); return null; }
      if (j.phase === 'vergleich') zeigen(0.95, zahl(j.patienten) + ' Patienten gelesen. Vergleich mit dem Verzeichnis …');
      else zeigen(0.5 + 0.45 * j.anteil, 'Liste wird gelesen … ' + zahl(j.patienten) + ' Patienten');
      return lesen();
    });
  };
  var hochladen = function (datei, von) {
    var teil = Number(ablage.getAttribute('data-teil'));
    return senden(ablage.getAttribute('data-ziel') + '?von=' + von + '&gesamt=' + datei.size, datei.slice(von, von + teil)).then(function (j) {
      zeigen(0.5 * j.da / datei.size, 'Wird hochgeladen … ' + Math.round(100 * j.da / datei.size) + ' %');
      return j.phase === 'lesen' ? lesen() : hochladen(datei, j.da);
    });
  };
  var start = function (datei) {
    if (aktiv || !datei) return;
    fehler.hidden = true;
    var max = Number(ablage.getAttribute('data-max'));
    if (/\.xlsx?$/i.test(datei.name)) { abbruch('Das ist eine Excel-Datei. Bitte in T2med als CSV ausgeben oder in Excel als „CSV UTF-8“ speichern.'); return; }
    if (datei.size < 1) { abbruch('Die Datei ist leer.'); return; }
    if (datei.size > max) { abbruch('Die Datei ist zu groß (höchstens ' + Math.floor(max / 1e6) + ' MB). Bitte die Suche in T2med in zwei Teilen ausgeben.'); return; }
    aktiv = true; ablage.hidden = true; lauf.hidden = false;
    zeigen(0, 'Wird hochgeladen … 0 %');
    hochladen(datei, 0).catch(function (e) { abbruch(e.message); });
  };
  ablage.querySelector('[data-vz-wahl]').addEventListener('click', function () { wahl.click(); });
  wahl.addEventListener('change', function () { start(wahl.files[0]); });
  ['dragenter', 'dragover'].forEach(function (n) { ablage.addEventListener(n, function (e) { e.preventDefault(); ablage.classList.add('drueber'); }); });
  ['dragleave', 'drop'].forEach(function (n) { ablage.addEventListener(n, function () { ablage.classList.remove('drueber'); }); });
  ablage.addEventListener('drop', function (e) { e.preventDefault(); if (e.dataTransfer && e.dataTransfer.files.length) start(e.dataTransfer.files[0]); });
  });
  // Zuordnungsdatei für „Zahlen aus T2med“ (T2medZuordnung): klein genug für eine einzige Anfrage
  document.querySelectorAll('form[data-zu-ablage]').forEach(function (form) {
    var wahl = form.querySelector('[data-zu-datei]'), knopf = form.querySelector('[data-zu-wahl]'), meldung = form.querySelector('[data-zu-meldung]'), laeuft = false;
    var zeigen = function (text, fehler) { meldung.hidden = false; meldung.textContent = text; meldung.className = fehler ? 'error' : 'muted'; meldung.setAttribute('role', fehler ? 'alert' : 'status'); };
    var start = function (datei) {
      if (laeuft || !datei) return;
      laeuft = true; knopf.disabled = true; zeigen('Wird geprüft …');
      datei.slice(0, 4096).text().catch(function () { throw new Error('Die Datei konnte nicht gelesen werden. Einen Ordner können Sie hier nicht hineinziehen.'); }).then(function (anfang) {
        if (anfang.indexOf('"praxisherz-auswertung-summen"') >= 0) throw new Error('Das ist die Datei mit den Summen. Bitte ziehen Sie sie unter Auswertung → Übersicht → Einlesen hinein.');
        if (datei.size > Number(form.getAttribute('data-max'))) throw new Error('Die Datei ist zu groß. Eine Zuordnungsdatei hat höchstens 256 KB. Bitte prüfen Sie, ob es die richtige ist.');
        return new Promise(function (gut, schlecht) {
          var l = new FileReader();
          l.onload = function () { gut(String(l.result).split(',')[1] || ''); };
          l.onerror = function () { schlecht(new Error('Die Datei konnte nicht gelesen werden.')); };
          l.readAsDataURL(datei);
        });
      }).then(function (b64) {
        var daten = new URLSearchParams(new FormData(form));
        daten.set('daten', b64);
        return fetch(form.getAttribute('action'), { method: 'POST', body: daten, credentials: 'same-origin', headers: { Accept: 'application/json' } })
          .catch(function () { throw new Error('Keine Verbindung zum Server. Bitte noch einmal versuchen.'); });
      }).then(function (r) {
        return r.json().catch(function () { return { meldung: 'Das Hochladen hat nicht geklappt (HTTP ' + r.status + '). Bitte die Seite neu laden und noch einmal versuchen.' }; });
      }).then(function (j) {
        if (!j.ok) throw new Error(j.meldung || 'Das Hochladen hat nicht geklappt.');
        location.reload();
      }).catch(function (e) { laeuft = false; knopf.disabled = false; wahl.value = ''; zeigen(e.message, true); });
    };
    knopf.addEventListener('click', function () { wahl.click(); });
    wahl.addEventListener('change', function () { start(wahl.files[0]); });
    form.addEventListener('submit', function (e) { e.preventDefault(); });
    ['dragenter', 'dragover'].forEach(function (n) { form.addEventListener(n, function (e) { e.preventDefault(); form.classList.add('drueber'); }); });
    ['dragleave', 'drop'].forEach(function (n) { form.addEventListener(n, function () { form.classList.remove('drueber'); }); });
    form.addEventListener('drop', function (e) { e.preventDefault(); if (e.dataTransfer && e.dataTransfer.files.length) start(e.dataTransfer.files[0]); });
  });
  if (!document.querySelector('[data-vz-ablage], [data-zu-ablage]')) return;
  window.addEventListener('dragover', function (e) { e.preventDefault(); });
  window.addEventListener('drop', function (e) { e.preventDefault(); });
})();

// Uhrzeit von Hand (Code-Seite, Einrichtung → Server): Feld mit der Uhrzeit dieses PCs vorbelegen – meist richtiger als die Server-Uhr.
(function () {
  document.querySelectorAll('input[data-browserzeit]').forEach(function (feld) {
    var d = new Date();
    var z = function (n) { return (n < 10 ? '0' : '') + n; };
    feld.value = d.getFullYear() + '-' + z(d.getMonth() + 1) + '-' + z(d.getDate()) + 'T' + z(d.getHours()) + ':' + z(d.getMinutes());
  });
})();

// Einführungstour (Wahl des Nutzers 19.12.2026: Entwurf A): Sprechblasen auf der echten Oberfläche. Schritte kommen von der Startseite
// (#ph-tour, JSON: ziel = CSS-Auswahl oder '', titel, text). Schritte, deren Ziel fehlt oder unsichtbar ist (Handy, fehlende Rechte),
// entfallen. Von selbst startet sie nur mit data-auto (noch nie gesehen oder ?tour=1); jedes Ende merkt „gesehen“.
(function () {
  var daten = document.getElementById('ph-tour');
  if (!daten) return;
  var alle;
  try { alle = JSON.parse(daten.textContent); } catch (e) { return; }
  if (!Array.isArray(alle) || !alle.length) return;
  var form = document.getElementById('ph-tour-form');
  var decke = null, rahmen = null, blase = null, schritte = [], nr = 0;
  var el = function (tag, klasse, text) { var e = document.createElement(tag); if (klasse) e.className = klasse; if (text) e.textContent = text; return e; };
  var ziel = function (s) { var z = s.ziel ? document.querySelector(s.ziel) : null; return z && z.getClientRects().length ? z : null; };
  var merken = function () {
    if (form) fetch(form.action, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams(new FormData(form)) }).catch(function () {});
  };
  var legen = function () {
    if (!blase) return;
    var z = ziel(schritte[nr]);
    var bw = blase.offsetWidth, bh = blase.offsetHeight, vw = window.innerWidth, vh = window.innerHeight;
    var klemme = function (wert, min, max) { return Math.max(min, Math.min(wert, Math.max(min, max))); };
    if (!z) {
      rahmen.hidden = true; decke.classList.add('dunkel');
      blase.style.left = Math.round((vw - bw) / 2) + 'px'; blase.style.top = Math.round(Math.max(16, (vh - bh) / 2)) + 'px';
      return;
    }
    var r = z.getBoundingClientRect();
    rahmen.hidden = false; decke.classList.remove('dunkel');
    rahmen.style.left = (r.left - 6) + 'px'; rahmen.style.top = (r.top - 6) + 'px'; rahmen.style.width = (r.width + 12) + 'px'; rahmen.style.height = (r.height + 12) + 'px';
    var links, oben;
    if (r.right + 24 + bw <= vw) { links = r.right + 24; oben = klemme(r.top, 16, vh - bh - 16); }
    else if (r.left - 24 - bw >= 0) { links = r.left - 24 - bw; oben = klemme(r.top, 16, vh - bh - 16); }
    else {
      // Weder rechts noch links Platz (Handy): darunter, sonst darüber; passt beides nicht (Ziel höher als der Bildschirm), unten am Rand.
      links = klemme(r.left, 16, vw - bw - 16);
      oben = r.bottom + 18 + bh <= vh ? r.bottom + 18 : (r.top - 18 - bh >= 16 ? r.top - 18 - bh : Math.max(16, vh - bh - 84));
    }
    blase.style.left = Math.round(links) + 'px'; blase.style.top = Math.round(oben) + 'px';
  };
  var ende = function () {
    [decke, rahmen, blase].forEach(function (e) { if (e) e.remove(); });
    decke = rahmen = blase = null;
    document.removeEventListener('keydown', taste, true);
    window.removeEventListener('resize', legen); window.removeEventListener('scroll', legen, true);
    merken();
  };
  var zeigen = function (n) {
    nr = n;
    var s = schritte[nr], z = ziel(s);
    if (z && z.scrollIntoView) z.scrollIntoView({ block: z.getBoundingClientRect().height > window.innerHeight * 0.6 ? 'start' : 'center' });
    blase.textContent = '';
    blase.appendChild(el('span', 'tag', nr === 0 ? 'Einführung' : 'Schritt ' + nr + ' von ' + (schritte.length - 1)));
    var h = el('h2', '', s.titel); h.id = 'tour-titel'; blase.appendChild(h);
    blase.appendChild(el('p', '', s.text));
    var fuss = el('div', 'tour-fuss'), punkte = el('div', 'tour-punkte');
    schritte.forEach(function (_, i) { if (i > 0) punkte.appendChild(el('i', i <= nr ? 'an' : '')); });
    fuss.appendChild(punkte);
    if (nr > 0) { var zurueck = el('button', 'secondary', 'Zurück'); zurueck.type = 'button'; zurueck.addEventListener('click', function () { zeigen(nr - 1); }); fuss.appendChild(zurueck); }
    var letzter = nr === schritte.length - 1;
    var weiter = el('button', 'primary', nr === 0 ? 'Tour starten' : letzter ? 'Fertig' : 'Weiter'); weiter.type = 'button';
    weiter.addEventListener('click', function () { if (letzter) ende(); else zeigen(nr + 1); });
    fuss.appendChild(weiter); blase.appendChild(fuss);
    if (!letzter) { var aus = el('button', 'link', nr === 0 ? 'Jetzt nicht – später über die Suche („Tour“) starten' : 'Tour beenden'); aus.type = 'button'; aus.addEventListener('click', ende); blase.appendChild(aus); }
    legen();
    weiter.focus();
  };
  var taste = function (e) {
    if (!blase) return;
    if (e.key === 'Escape') { e.preventDefault(); ende(); }
    else if (e.key === 'ArrowRight' && nr < schritte.length - 1) { e.preventDefault(); zeigen(nr + 1); }
    else if (e.key === 'ArrowLeft' && nr > 0) { e.preventDefault(); zeigen(nr - 1); }
  };
  var start = function () {
    if (blase) return;
    schritte = alle.filter(function (s) { return !s.ziel || ziel(s); });
    if (schritte.length < 2) return;
    decke = el('div', 'tour-decke'); rahmen = el('div', 'tour-rahmen'); blase = el('div', 'tour-blase');
    blase.setAttribute('role', 'dialog'); blase.setAttribute('aria-modal', 'true'); blase.setAttribute('aria-labelledby', 'tour-titel');
    document.body.appendChild(decke); document.body.appendChild(rahmen); document.body.appendChild(blase);
    document.addEventListener('keydown', taste, true);
    window.addEventListener('resize', legen); window.addEventListener('scroll', legen, true);
    zeigen(0);
  };
  document.querySelectorAll('[data-tour-start]').forEach(function (k) { k.hidden = false; k.addEventListener('click', start); });
  if (daten.getAttribute('data-auto') === '1') start();
})();

// Sicherung → Aufbewahrung: Zeitstrahl und Satz beim Ändern der Zahlen neu zeichnen (gleiche Rechnung wie Web::aufbewahrungStrahl).
(function () {
  'use strict';
  var form = document.querySelector('form[data-aufbewahrung]');
  if (!form) return;
  var NS = 'http://www.w3.org/2000/svg';
  function wert(n) { var f = form.querySelector('[data-aufb="' + n + '"]'); var v = parseInt(f && f.value, 10); return isNaN(v) || v < 0 ? 0 : Math.min(v, 1000); }
  function el(name, attrs, text) { var e = document.createElementNS(NS, name); for (var a in attrs) e.setAttribute(a, attrs[a]); if (text) e.textContent = text; return e; }
  function zeichnen() {
    var k = { daily: wert('daily'), weekly: wert('weekly'), monthly: wert('monthly'), yearly: wert('yearly') };
    var max = Math.max(365 * 3, 365 * k.yearly, 30 * k.monthly, 7 * k.weekly, k.daily) + 1;
    var x = function (t) { return (980 - 960 * Math.log(1 + t) / Math.log(1 + max)).toFixed(1); };
    var svg = form.querySelector('.aufb-svg');
    if (!svg) return;
    while (svg.firstChild) svg.removeChild(svg.firstChild);
    svg.appendChild(el('line', { x1: 20, y1: 30, x2: 980, y2: 30, 'class': 'aufb-linie' }));
    [['yearly', 365, 'jahr', 18], ['monthly', 30, 'monat', 24], ['weekly', 7, 'woche', 36], ['daily', 1, 'tag', 42]].forEach(function (a) {
      for (var i = 0; i < Math.min(k[a[0]], 60); i++) svg.appendChild(el('circle', { cx: x(i * a[1]), cy: a[3], r: 5, 'class': 'aufb-' + a[2] }));
    });
    [[0, 'heute'], [7, '1 Woche'], [30, '1 Monat'], [365, '1 Jahr'], [1095, '3 Jahre'], [3650, '10 Jahre']].forEach(function (m) {
      if (m[0] > max) return;
      svg.appendChild(el('line', { x1: x(m[0]), y1: 50, x2: x(m[0]), y2: 56, 'class': 'aufb-strich' }));
      svg.appendChild(el('text', { x: x(m[0]), y: 70, 'text-anchor': m[0] === 0 ? 'end' : 'middle' }, m[1]));
    });
    var namen = { daily: ['Tag', 'Tage'], weekly: ['Woche', 'Wochen'], monthly: ['Monat', 'Monate'], yearly: ['Jahr', 'Jahre'] };
    var teile = [];
    Object.keys(namen).forEach(function (n) { if (k[n] > 0) teile.push(k[n] + ' ' + (k[n] === 1 ? namen[n][0] : namen[n][1])); });
    var p = form.querySelector('[data-aufb-text]');
    if (p) p.textContent = teile.length ? 'Zurückholen lässt sich: ' + teile.join(', ') + ' – höchstens ' + (k.daily + k.weekly + k.monthly + k.yearly) + ' Sicherungen bleiben.' : 'Keine Sicherung bliebe erhalten.';
  }
  form.addEventListener('input', zeichnen);
})();

// Einheitliche Bedienung über die Tastatur (Wunsch des Nutzers 20.12.2026: wie die Tastenkürzel von T2med) – für die Basis und alle Module im Rahmen.
// T2med:  Strg+F Suchfeld · Strg+Leertaste Vorgangssuche · Strg+S Speichern · Strg+D Direktdruck · Strg+N Neu · Strg+1…0 Funktionsknöpfe ·
//         Strg+Bild↑/↓ voriger/nächster Patient · zweimal Strg = Übersicht der Kürzel · F1 Hilfe.
// Hier gleich, wo der Browser die Taste freigibt; Strg+N, Strg+Ziffer und Strg+Bild gehören dem Browser (neues Fenster, Reiter) – dort gilt Alt:
//   Strg+F  Suche der Seite          Strg+Leertaste  Menü durchsuchen (wie Strg+K)      Strg+S  Speichern (Hauptknopf des Formulars)
//   Strg+D  Drucken (Drucker-Knopf)   Alt+N  Neu („+“)      Alt+1…0  Knopf der Knopfleiste oben (Ziffern erscheinen, solange Alt gedrückt ist)
//   Alt+Bild↓/↑  nächster/voriger Eintrag der Liste links      zweimal Strg, F1 oder ?  Übersicht      Esc  Feld verlassen, schließen
// Zusätzlich ohne Strg (abschaltbar je Browser, localStorage ph-tasten = aus): /  Suche, J / K  Liste, N  Neu, + / −  blättern – nie während einer Eingabe.
// Seiten mit Scanner-Eingabe ([data-scan-warte]) haben keine Einzeltasten. Module mit eigenen Tasten gehen vor (Abhörer am Fenster, defaultPrevented).
(function () {
  if (!document.body) return;
  var AUS = 'ph-tasten', hilfe = null, strgZeit = 0, strgAllein = false, scanner = !!document.querySelector('[data-scan-warte]');
  var an = function () { try { return !scanner && localStorage.getItem(AUS) !== 'aus'; } catch (e) { return !scanner; } };
  var sichtbar = function (e) { return !!e && !e.hidden && !e.disabled && e.getClientRects().length > 0; };
  var alle = function (auswahl, wurzel) { return Array.prototype.filter.call((wurzel || document).querySelectorAll(auswahl), sichtbar); };
  var erstes = function (auswahl, wurzel) { return alle(auswahl, wurzel)[0] || null; };
  var tippt = function (t) { return !!t && (/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName) || t.isContentEditable); };
  var TASTEN = [['Strg + F', 'Suche der Seite'], ['Strg + Leertaste', 'Menü durchsuchen (auch Strg + K)'], ['Strg + S', 'Speichern'], ['Strg + D', 'Drucken'],
    ['Alt + N', 'Neu anlegen („+“)'], ['Alt + 1 … 0', 'Knopf der Leiste oben rechts (1 = Start)'], ['Alt + Bild↓  Bild↑', 'Nächster / voriger Eintrag der Liste'],
    ['Esc', 'Feld verlassen, Rückfrage oder Fenster schließen'], ['Strg  Strg', 'Diese Übersicht (auch F1 oder ?)']];
  var EINZELN = [['/', 'Suche der Seite'], ['J  K', 'Nächster / voriger Eintrag der Liste'], ['N', 'Neu anlegen'], ['+  −', 'Im Kalender: nächster / voriger Tag, Woche, Monat']];
  /** Pfeil „Tag davor“, „Woche danach“ …: Ist genau ein solches Paar da, blättert es. */
  function blaettern(wohin) {
    var l = alle('main a[href][aria-label$=" ' + wohin + '"]').filter(function (a) { return /^(Tag|Woche|Monat|Jahr) \S+$/.test(a.getAttribute('aria-label')); });
    if (l.length !== 1) return false;
    l[0].click();
    return true;
  }
  function suche() {
    var f = erstes('input[type="search"], input[placeholder*="suchen"], input[placeholder*="Suchen"]', document.querySelector('main') || document.body);
    if (!f) return false;
    f.focus(); if (f.select) f.select();
    return true;
  }
  function menueSuche() { var f = document.getElementById('menu-suche'); if (!sichtbar(f)) return false; f.focus(); f.select(); return true; }
  function weiter(schritt) {
    var z = alle('.vg-liste .vg-zeile, [data-tasten-liste] > *'); if (!z.length) return false;
    var i = -1;
    z.forEach(function (e, n) { if (i < 0 && (e === document.activeElement || e.contains(document.activeElement))) i = n; });
    if (i < 0) z.forEach(function (e, n) { if (i < 0 && e.classList.contains('aktiv')) i = n; });
    var ziel = z[i < 0 ? 0 : Math.max(0, Math.min(z.length - 1, i + schritt))];
    if (!ziel || (i >= 0 && ziel === z[i])) return true;
    if (ziel.tagName === 'A' && ziel.href) { location.assign(ziel.href); return true; }
    var kopf = ziel.querySelector('button.vg-zeile-kopf') || erstes('a[href], button, [tabindex="0"]', ziel) || ziel;
    if (kopf === ziel && !ziel.hasAttribute('tabindex')) ziel.setAttribute('tabindex', '-1');
    kopf.focus();
    if (kopf.classList.contains('vg-zeile-kopf')) kopf.click();
    if (ziel.scrollIntoView) ziel.scrollIntoView({ block: 'nearest' });
    return true;
  }
  function klick(auswahl, wurzel) { var k = erstes(auswahl, wurzel); if (!k) return false; k.focus(); k.click(); return true; }
  function neu() { return klick('.vg-kopf .ib.haupt, .vg-kopf-knoepfe .ib.haupt, .kartenkopf .ib.haupt, .seitenkopf .ib.haupt, a.ib.haupt[data-neu], [data-tasten-neu]'); }
  function drucken() { return klick('[data-tasten-druck], button.dw-p'); }
  function speichern(t) {
    // Nur Knöpfe, auf denen „Speichern“ steht (oder data-tasten-speichern): zuerst im Formular, in dem gerade getippt wird, sonst der erste der Seite.
    // So schickt Strg+S nie etwas ab, das mehr tut als speichern (ans Pad schicken, senden, löschen).
    var passt = function (k) { return k.hasAttribute('data-tasten-speichern') || /speichern/i.test(k.textContent || ''); };
    var form = t && t.closest ? t.closest('form') : null, main = document.querySelector('main') || document.body;
    var k = (form ? alle('button', form).filter(passt)[0] : null) || alle('button', main).filter(passt)[0];
    if (!k || k.hasAttribute('data-loeschen') || k.hasAttribute('data-frage')) return false;
    k.focus(); k.click();
    return true;
  }
  function knoepfe() { return alle('.seitenkopf .start-tools a[href], .seitenkopf .start-tools button').slice(0, 10); }
  function zahlen(zeigen) {
    Array.prototype.forEach.call(document.querySelectorAll('.tasten-zahl'), function (e) { e.remove(); });
    if (!zeigen) return;
    knoepfe().forEach(function (k, i) { var z = document.createElement('kbd'); z.className = 'tasten-zahl'; z.textContent = String((i + 1) % 10); k.appendChild(z); });
  }
  function hilfeZu() { if (hilfe) { hilfe.remove(); hilfe = null; } }
  function hilfeAuf() {
    hilfeZu();
    var el = function (tag, klasse, text) { var e = document.createElement(tag); if (klasse) e.className = klasse; if (text !== undefined) e.textContent = text; return e; };
    var zeilen = function (liste, daten) {
      daten.forEach(function (t) {
        var dt = el('dt');
        t[0].split(/ \+ |  | … /).forEach(function (x, i) { if (i) dt.appendChild(document.createTextNode(' ')); dt.appendChild(el('kbd', '', x)); });
        liste.appendChild(dt); liste.appendChild(el('dd', '', t[1]));
      });
    };
    hilfe = el('div', 'tasten-hilfe'); hilfe.setAttribute('role', 'dialog'); hilfe.setAttribute('aria-modal', 'true'); hilfe.setAttribute('aria-label', 'Bedienung über die Tastatur');
    var karte = el('section', 'card tasten-karte'), kopf = el('div', 'tasten-kopf'), zu = el('button', 'ib'); zu.type = 'button'; zu.title = 'Schließen'; zu.setAttribute('aria-label', 'Schließen');
    zu.appendChild(window.Praxisherz && window.Praxisherz.symbol ? window.Praxisherz.symbol('schliessen') : document.createTextNode('×'));
    kopf.appendChild(el('h2', '', 'Bedienung über die Tastatur')); kopf.appendChild(zu); karte.appendChild(kopf);
    karte.appendChild(el('p', 'muted', 'Wie in T2med. Wo dort Strg + N, Strg + Ziffer oder Strg + Bild steht, gilt hier Alt – diese Tasten behält der Browser für sich.'));
    var liste = el('dl', 'tasten-liste'); zeilen(liste, TASTEN); karte.appendChild(liste);
    Array.prototype.forEach.call(document.querySelectorAll('[data-tasten-hinweis]'), function (e) { karte.appendChild(el('p', 'muted', e.getAttribute('data-tasten-hinweis'))); });
    if (document.querySelector('.dk-raster')) karte.appendChild(el('p', 'muted', 'In Dokumente zusätzlich: E = erledigt, L = Lesemodus, im Lesemodus ← → blättern und Enter = gesehen.'));
    if (!scanner) {
      var schalter = el('label', 'check'), haken = el('input'); haken.type = 'checkbox'; haken.checked = an();
      schalter.appendChild(haken); schalter.appendChild(document.createTextNode(' Zusätzlich einzelne Tasten benutzen, solange ich nicht tippe:'));
      haken.addEventListener('change', function () { try { if (haken.checked) localStorage.removeItem(AUS); else localStorage.setItem(AUS, 'aus'); } catch (e) { /* ohne Speicher */ } });
      karte.appendChild(schalter);
      var klein = el('dl', 'tasten-liste'); zeilen(klein, EINZELN); karte.appendChild(klein);
    }
    hilfe.appendChild(karte); document.body.appendChild(hilfe);
    zu.addEventListener('click', hilfeZu);
    hilfe.addEventListener('click', function (e) { if (e.target === hilfe) hilfeZu(); });
    zu.focus();
  }
  window.Praxisherz = window.Praxisherz || {};
  window.Praxisherz.tastenHilfe = hilfeAuf;
  window.addEventListener('keydown', function (e) {
    var t = e.target, taste = e.key, klein = String(taste || '').toLowerCase();
    if (taste !== 'Control') strgAllein = false;
    if (taste === 'Alt' && !e.repeat) { zahlen(true); return; }
    if (taste === 'Control') { if (!e.repeat) strgAllein = true; return; }
    if (e.defaultPrevented || e.metaKey) return;
    var frage = !!document.querySelector('.loeschen-frage, dialog[open]');
    if (e.ctrlKey && !e.altKey && !e.shiftKey) {
      if (hilfe || frage) return;
      if (klein === 'f') { if (suche()) e.preventDefault(); return; }
      if (taste === ' ') { if (menueSuche()) e.preventDefault(); return; }
      if (klein === 's') { if (speichern(t)) e.preventDefault(); return; }
      if (klein === 'd') { if (drucken()) e.preventDefault(); return; }
      return;
    }
    if (e.altKey && !e.ctrlKey && !e.shiftKey) {
      if (hilfe || frage) return;
      var ziffer = /^Digit([0-9])$/.exec(e.code || '');
      if (ziffer) { var k = knoepfe()[(parseInt(ziffer[1], 10) + 9) % 10]; if (k) { e.preventDefault(); zahlen(false); k.focus(); k.click(); } return; }
      if (e.code === 'KeyN') { if (neu()) e.preventDefault(); return; }
      if (taste === 'PageDown' || taste === 'PageUp') { if (!document.querySelector('.dk-raster') && weiter(taste === 'PageDown' ? 1 : -1)) e.preventDefault(); return; }
      return;
    }
    if (e.ctrlKey || e.altKey) return;
    if (taste === 'Escape') {
      if (hilfe) { e.preventDefault(); hilfeZu(); return; }
      if (tippt(t) && !t.closest('.loeschen-frage, dialog, .menu-suche')) t.blur();
      return;
    }
    if (taste === 'F1') { e.preventDefault(); if (hilfe) hilfeZu(); else hilfeAuf(); return; }
    // Kalender: + und − blättern wie die Pfeile „… davor“ und „… danach“; auch wenn gerade ein Auswahlpunkt den Fokus hat, und mit Umschalt (dort liegt „+“ auf manchen Tastaturen)
    if ((taste === '+' || taste === '-') && !hilfe && !frage && !e.repeat && an() && (!tippt(t) || /^(radio|checkbox)$/.test(t.type))) { if (blaettern(taste === '+' ? 'danach' : 'davor')) e.preventDefault(); return; }
    if (tippt(t) || frage) return;
    if (taste === '?') { e.preventDefault(); if (hilfe) hilfeZu(); else hilfeAuf(); return; }
    if (hilfe || !an() || e.shiftKey) return;
    if (klein === '/') { if (suche()) e.preventDefault(); return; }
    if ((klein === 'j' || klein === 'k') && !document.querySelector('.dk-raster')) { if (weiter(klein === 'j' ? 1 : -1)) e.preventDefault(); return; }
    if (klein === 'n') { if (neu()) e.preventDefault(); }
  });
  window.addEventListener('keyup', function (e) {
    if (e.key === 'Alt') { zahlen(false); return; }
    if (e.key !== 'Control') return;
    // Zweimal kurz hintereinander nur Strg (wie in T2med): Übersicht der Kürzel.
    if (!strgAllein) { strgZeit = 0; return; }
    var jetzt = Date.now();
    if (strgZeit && jetzt - strgZeit < 450) { strgZeit = 0; if (hilfe) hilfeZu(); else hilfeAuf(); } else strgZeit = jetzt;
  });
  window.addEventListener('blur', function () { zahlen(false); strgZeit = 0; });
  // Strg + Klick (z. B. mehrere Zeilen wählen) ist kein „nur Strg“: sonst öffnen zwei schnelle Strg-Klicks die Übersicht.
  window.addEventListener('mousedown', function () { strgAllein = false; strgZeit = 0; }, true);
  // Einstieg ohne Vorwissen: Knopf „Tastatur“ auf der Seite Hilfe (im Fuß der Seitenleiste steht nur noch „Hilfe“, F1 geht überall).
  document.querySelectorAll('[data-tasten-hilfe]').forEach(function (k) { k.hidden = false; k.addEventListener('click', hilfeAuf); });
})();

// ==== Ziehen und Ablegen – ein Bauteil für Basis und Module (docs/MODUL-GESTALTUNG.md, „Ziehen und Ablegen“) ====
// Praxisherz.ziehen(behaelter, {zeile, …}): Zeilen mit Maus oder Finger (Pointer-Ereignisse) ordnen oder in eine andere Liste legen.
//   zeile     CSS-Auswahl der Zeilen im Behälter (Pflicht); feste Zeilen lässt darf() stehen
//   griff     CSS-Auswahl des Griffs: am Finger beginnt das Ziehen dort sofort, sonst nach 350 ms Halten
//   listen    CSS-Auswahl der Listen, in die gelegt werden darf (Vorgabe: der Behälter selbst)
//   zuListe   (element) => Liste oder null: größere Fläche um eine Liste herum (z. B. die ganze Zelle)
//   ziele     [{auswahl, ablegen(zeile)}] weitere Flächen, auf die eine Zeile gelegt werden kann
//   name      (zeile) => Text für die kleine Karte am Zeiger und die Ansage
//   kopieren  true: mit gedrückter Strg- oder Alt-Taste kopieren (steht als „kopie“ in fertig)
//   nachbar   (zeile, richtung -1|1) => Liste: Alt + Pfeil links/rechts
//   raster    true: die Listen sind Felder eines Plans (Tag × Person) ohne Reihenfolge darin: keine Einfügelinie, vor ist immer null. Alt + Pfeil
//             markiert nur ein Feld (danach genügen die Pfeile), Enter legt dort ab, Esc bricht ab – so entsteht ein einziger Schritt.
//             nachbar(zeile, richtung, senkrecht, feld) => Feld neben dem markierten
//   feldname  (feld) => Text für die Ansage eines markierten Feldes (raster)
//   tastatur  false: das Modul behandelt Alt + Pfeil selbst
//   fertig    ({zeile, liste, vor, von, kopie, taste}) nach dem Ablegen; vor = Zeile, vor der eingefügt wird (null = ans Ende).
//             Das Modul ändert seine Daten bzw. die Seite selbst; gibt es false zurück, blieb alles, wie es war.
// Praxisherz.rueckgaengig(text, zurueck, sekunden): Meldung unten mit „Rückgängig“ (ohne Angabe 20 Sekunden, auch Strg + Z außerhalb von Eingabefeldern).
(function () {
  'use strict';
  window.Praxisherz = window.Praxisherz || {};
  var ansage = null;
  function sagen(text) {
    if (!ansage) { ansage = document.createElement('div'); ansage.className = 'nur-ansage'; ansage.setAttribute('role', 'status'); document.body.appendChild(ansage); }
    ansage.textContent = text;
  }
  var tippt = function (t) { return !!(t && t.closest && t.closest('input, textarea, select, [contenteditable="true"], [contenteditable=""]')); };
  // Geschwindigkeit des Mitrollens am Rand: je näher am Rand, desto schneller (höchstens 18 px je Bild)
  function rand(y, oben, unten) {
    var zone = Math.min(60, (unten - oben) / 4);
    if (y < oben + zone) return -Math.ceil(18 * Math.min(1, (oben + zone - y) / zone));
    if (y > unten - zone) return Math.ceil(18 * Math.min(1, (y - unten + zone) / zone));
    return 0;
  }
  function rollbar(el, quer) {   // nächster Behälter, der selbst rollt (ohne das Fenster)
    for (var x = el; x && x !== document.body && x !== document.documentElement; x = x.parentElement) {
      var s = getComputedStyle(x), o = quer ? s.overflowX : s.overflowY;
      if ((o === 'auto' || o === 'scroll') && (quer ? x.scrollWidth > x.clientWidth : x.scrollHeight > x.clientHeight)) return x;
    }
    return null;
  }

  window.Praxisherz.ziehen = function (behaelter, o) {
    behaelter.classList.add('zieh-liste');
    var name = o.name || function (z) { return (z.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 60); };
    var zeileVon = function (t) { var z = t && t.closest ? t.closest(o.zeile) : null; return z && behaelter.contains(z) && z.offsetParent !== null ? z : null; };
    var listeVon = function (t) {
      if (!t || !t.closest) return null;
      var l = o.listen ? t.closest(o.listen) : (behaelter.contains(t) ? behaelter : null);
      if (!l && o.zuListe) l = o.zuListe(t);
      return l && behaelter.contains(l) ? l : null;
    };
    var zeilen = function (liste, ohne) {
      return [].filter.call(liste.querySelectorAll(o.zeile), function (z) { return z !== ohne && z.offsetParent !== null; });
    };
    var darf = function (z, liste) { return o.darf ? o.darf(z, liste) : true; };
    var lauf = null;   // laufendes Ziehen: {zeile, von, bild, linie, x, y, liste, vor, ziel, kopie}
    var warten = null; // gedrückt, aber noch nicht gezogen

    function stelle(l, y, ohne) {
      var alle = zeilen(l, ohne);
      for (var i = 0; i < alle.length; i++) { var r = alle[i].getBoundingClientRect(); if (y < r.top + r.height / 2) return {vor: alle[i], r: r, oben: true}; }
      return alle.length ? {vor: null, r: alle[alle.length - 1].getBoundingClientRect(), oben: false} : {vor: null, r: null, oben: false};
    }
    function markeWeg() {
      if (!lauf) return;
      lauf.linie.hidden = true;
      if (lauf.rahmen) lauf.rahmen.classList.remove('zieh-ziel', 'zieh-gesperrt');
      lauf.rahmen = null; lauf.liste = null; lauf.vor = null; lauf.ziel = null; lauf.nein = '';
    }
    function rahmen(el, gesperrt) { lauf.rahmen = el; el.classList.add(gesperrt ? 'zieh-gesperrt' : 'zieh-ziel'); }
    function zeigen() {
      if (!lauf) return;
      markeWeg();
      var t = document.elementFromPoint(lauf.x, lauf.y);
      (o.ziele || []).forEach(function (z) { var el = t && t.closest ? t.closest(z.auswahl) : null; if (el && !lauf.ziel) { lauf.ziel = z; rahmen(el, false); } });
      if (!lauf.ziel) {
        var l = listeVon(t);
        if (l) {
          var ok = darf(lauf.zeile, l);
          if (ok !== true) { lauf.nein = typeof ok === 'string' ? ok : ''; if (l !== behaelter) rahmen(l, true); }
          else {
            var s = o.raster ? {vor: null, r: null, oben: false} : stelle(l, lauf.y, lauf.zeile);
            lauf.liste = l; lauf.vor = s.vor;
            if (o.listen) rahmen(o.flaeche ? (l.closest(o.flaeche) || l) : l, false);
            if (s.r) {
              lauf.linie.hidden = false;
              lauf.linie.style.left = s.r.left + 'px'; lauf.linie.style.width = s.r.width + 'px';
              lauf.linie.style.top = ((s.oben ? s.r.top : s.r.bottom) - 2) + 'px';
            }
          }
        }
      }
      lauf.bild.classList.toggle('kopie', !!(lauf.kopie && o.kopieren));
      lauf.bild.classList.toggle('nein', !lauf.liste && !lauf.ziel);
      lauf.bild.lastChild.textContent = lauf.nein;
      lauf.bild.style.left = Math.min(lauf.x + 14, window.innerWidth - lauf.bild.offsetWidth - 8) + 'px'; lauf.bild.style.top = (lauf.y + 12) + 'px';
    }
    function rollen() {
      if (!lauf) return;
      var t = document.elementFromPoint(lauf.x, lauf.y), hoch = rollbar(t, false), quer = rollbar(t, true), bewegt = 0, r, d;
      if (hoch) { r = hoch.getBoundingClientRect(); d = rand(lauf.y, r.top, r.bottom); if (d) { var a = hoch.scrollTop; hoch.scrollTop += d; bewegt = hoch.scrollTop - a; } }
      if (quer) { r = quer.getBoundingClientRect(); d = rand(lauf.x, r.left, r.right); if (d) { quer.scrollLeft += d; bewegt = bewegt || d; } }
      if (!bewegt) { d = rand(lauf.y, 0, window.innerHeight); if (d) { window.scrollBy(0, d); bewegt = d; } }
      if (bewegt) zeigen();
      requestAnimationFrame(rollen);
    }
    function anfangen() {
      var w = warten; warten = null;
      clearTimeout(w.zeit);
      var bild = document.createElement('div'); bild.className = 'zieh-bild'; bild.setAttribute('aria-hidden', 'true');
      var b = document.createElement('b'); b.textContent = name(w.zeile); bild.appendChild(b); bild.appendChild(document.createElement('small'));
      var linie = document.createElement('div'); linie.className = 'zieh-linie'; linie.hidden = true;
      document.body.appendChild(linie); document.body.appendChild(bild);
      lauf = {zeile: w.zeile, id: w.id, von: listeVon(w.zeile), bild: bild, linie: linie, x: w.x, y: w.y, kopie: w.strg};
      w.zeile.classList.add('zieh-los');
      document.documentElement.classList.add('zieh-an');
      var auswahl = window.getSelection && window.getSelection(); if (auswahl) auswahl.removeAllRanges();
      zeigen(); requestAnimationFrame(rollen);
    }
    function enden(ablegen) {
      if (warten) { clearTimeout(warten.zeit); warten = null; }
      if (!lauf) return;
      var l = lauf, folge = ablegen ? {zeile: l.zeile, liste: l.liste, vor: l.vor, von: l.von, kopie: !!(l.kopie && o.kopieren), taste: false} : null, ziel = ablegen ? l.ziel : null, nein = l.nein;
      markeWeg();
      l.zeile.classList.remove('zieh-los'); l.bild.remove(); l.linie.remove();
      document.documentElement.classList.remove('zieh-an');
      lauf = null;
      if (ziel) { ziel.ablegen(l.zeile); return; }
      if (folge && folge.liste) {
        // an derselben Stelle losgelassen: nichts tun
        if (o.raster && folge.liste === folge.von) return;
        var nachbar = null, alle = zeilen(folge.von || behaelter); alle.forEach(function (z, i) { if (z === l.zeile) nachbar = alle[i + 1] || null; });
        if (!folge.kopie && folge.liste === folge.von && (folge.vor === nachbar)) return;
        o.fertig(folge);
      } else if (nein && ablegen) window.Praxisherz.meldung(nein, false, l.zeile);
    }
    // Nach dem Loslassen darf der Klick auf Link oder Knopf unter dem Zeiger nicht mehr zählen.
    function klickSchlucken() {
      var weg = function (e) { e.preventDefault(); e.stopPropagation(); };
      window.addEventListener('click', weg, {capture: true, once: true});
      setTimeout(function () { window.removeEventListener('click', weg, true); }, 60);
    }
    behaelter.addEventListener('pointerdown', function (e) {
      if (lauf || warten || (e.pointerType === 'mouse' && e.button !== 0)) return;
      var z = zeileVon(e.target);
      if (!z || (tippt(e.target))) return;
      var amGriff = !!(o.griff && e.target.closest(o.griff) && z.contains(e.target.closest(o.griff)));
      if (o.nurGriff && !amGriff) return;
      if (!amGriff && e.target.closest('summary, [data-zieh-nicht]')) return;
      if (darf(z, null) !== true) return;
      warten = {zeile: z, id: e.pointerId, x: e.clientX, y: e.clientY, sx: e.clientX, sy: e.clientY, finger: e.pointerType !== 'mouse', griff: amGriff, strg: e.ctrlKey || e.altKey, zeit: 0};
      if (warten.finger && !amGriff) warten.zeit = setTimeout(function () { if (warten) anfangen(); }, 350);
    });
    window.addEventListener('pointermove', function (e) {
      if (warten && e.pointerId === warten.id) {
        var weit = Math.hypot(e.clientX - warten.sx, e.clientY - warten.sy);
        warten.x = e.clientX; warten.y = e.clientY; warten.strg = e.ctrlKey || e.altKey;
        if (warten.finger && !warten.griff) { if (weit > 8) { clearTimeout(warten.zeit); warten = null; } return; }   // wischen = rollen
        if (weit >= 5) anfangen();
        return;
      }
      if (lauf && e.pointerId === lauf.id) { lauf.x = e.clientX; lauf.y = e.clientY; lauf.kopie = e.ctrlKey || e.altKey; zeigen(); }
    });
    window.addEventListener('pointerup', function (e) {
      if (lauf && e.pointerId === lauf.id) { klickSchlucken(); enden(true); } else if (warten && e.pointerId === warten.id) enden(false);
    });
    window.addEventListener('pointercancel', function (e) { if ((lauf && e.pointerId === lauf.id) || (warten && e.pointerId === warten.id)) enden(false); });
    window.addEventListener('blur', function () { if (lauf) enden(false); });
    // Während des Ziehens rollt der Finger die Seite nicht und es erscheint kein Kontextmenü; Browser-Ziehen von Links und Bildern aus.
    document.addEventListener('touchmove', function (e) { if (lauf && e.cancelable) e.preventDefault(); }, {passive: false});
    behaelter.addEventListener('contextmenu', function (e) { if (lauf) e.preventDefault(); });
    behaelter.addEventListener('dragstart', function (e) { if (zeileVon(e.target)) e.preventDefault(); });
    window.addEventListener('keydown', function (e) {
      if (!lauf) return;
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); enden(false); sagen('Abgebrochen'); }
      else if (e.key === 'Control' || e.key === 'Alt') { e.preventDefault(); lauf.kopie = true; zeigen(); }
    }, true);
    window.addEventListener('keyup', function (e) { if (lauf && (e.key === 'Control' || e.key === 'Alt')) { lauf.kopie = false; zeigen(); } });

    // Raster mit der Tastatur: das Zielfeld nur markieren, erst Enter legt ab. Jeder Zwischenschritt gälte sonst sofort – auch für fremde Personen.
    var tast = null;   // {zeile, von, liste, bild}
    function tastWeg() { if (!tast) return; tast.liste.classList.remove('zieh-ziel'); tast.bild.remove(); tast.zeile.classList.remove('zieh-los'); tast = null; }
    function tastSchritt(z, taste) {
      var ab = tast ? tast.liste : listeVon(z);
      var l = o.nachbar ? o.nachbar(z, taste === 'ArrowLeft' || taste === 'ArrowUp' ? -1 : 1, taste === 'ArrowUp' || taste === 'ArrowDown', ab) : null;
      if (!l || l === ab) { sagen('Dort ist kein freies Feld.'); return; }
      var geht = darf(z, l);
      if (geht !== true) { sagen(typeof geht === 'string' ? geht : 'Hier geht es nicht.'); return; }
      if (!tast) {
        var bild = document.createElement('div'), b = document.createElement('b'), s = document.createElement('small');
        bild.className = 'zieh-bild taste'; bild.setAttribute('aria-hidden', 'true');
        b.textContent = name(z); s.textContent = 'Enter: hierher legen · Esc: abbrechen';
        bild.appendChild(b); bild.appendChild(s); document.body.appendChild(bild);
        tast = {zeile: z, von: ab, liste: ab, bild: bild};
        z.classList.add('zieh-los');
      }
      tast.liste.classList.remove('zieh-ziel');
      tast.liste = l;
      if (l === tast.von) { tastWeg(); sagen('Wieder am Anfang'); return; }
      l.classList.add('zieh-ziel');
      l.scrollIntoView({block: 'nearest', inline: 'nearest'});
      var r = l.getBoundingClientRect(), h = tast.bild.offsetHeight;
      tast.bild.style.left = Math.max(8, Math.min(r.left, window.innerWidth - tast.bild.offsetWidth - 8)) + 'px';
      tast.bild.style.top = (r.bottom + h + 12 > window.innerHeight ? r.top - h - 6 : r.bottom + 6) + 'px';
      sagen((o.feldname ? o.feldname(l) : name(l)) + ' – Enter legt ab, Esc bricht ab.');
    }
    if (o.raster) {
      window.addEventListener('keydown', function (e) {
        if (!tast) return;
        if (!tast.zeile.isConnected || document.activeElement !== tast.zeile) { tastWeg(); return; }
        var pfeil = /^Arrow(Up|Down|Left|Right)$/.test(e.key);
        if (!pfeil && e.key !== 'Enter' && e.key !== 'Escape') return;
        e.preventDefault(); e.stopPropagation();
        if (pfeil) { tastSchritt(tast.zeile, e.key); return; }
        var t = tast;
        tastWeg();
        if (e.key === 'Escape') { sagen('Abgebrochen'); return; }
        o.fertig({zeile: t.zeile, liste: t.liste, vor: null, von: t.von, kopie: false, taste: true});
      }, true);
      behaelter.addEventListener('focusout', tastWeg);
      window.addEventListener('pointerdown', tastWeg, true);
    }

    // Tastatur: Alt + Pfeil auf/ab ordnet, Alt + Pfeil links/rechts legt in die Nachbarliste (nur mit nachbar()).
    if (o.tastatur !== false) behaelter.addEventListener('keydown', function (e) {
      if (!e.altKey || e.ctrlKey || e.shiftKey || ['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].indexOf(e.key) < 0) return;
      var z = zeileVon(e.target);
      if (!z || darf(z, null) !== true) return;
      var von = listeVon(z);
      if (!von) return;   // Zeile außerhalb der Listen (z. B. Palette): hier gibt es nichts zu ordnen
      if (o.raster) { e.preventDefault(); tastSchritt(z, e.key); return; }
      var liste = von, vor = null, alle = zeilen(von), i = alle.indexOf(z);
      if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
        e.preventDefault();
        if (e.key === 'ArrowUp') { if (i < 1) return; vor = alle[i - 1]; } else { if (i > alle.length - 2) return; vor = alle[i + 2] || null; }
        if (darf(z, von) !== true) return;
      } else {
        if (!o.nachbar) return;
        e.preventDefault();
        liste = o.nachbar(z, e.key === 'ArrowLeft' ? -1 : 1);
        if (!liste || darf(z, liste) !== true) return;
      }
      var text = name(z), platz = liste === von ? (e.key === 'ArrowUp' ? i : i + 2) : zeilen(liste).length + 1, zahl = zeilen(liste).length + (liste === von ? 0 : 1);
      if (o.fertig({zeile: z, liste: liste, vor: vor, von: von, kopie: false, taste: true}) !== false) sagen(text + ', Platz ' + platz + ' von ' + zahl);
    });
  };

  // Griff links in einer Zeile: überall dasselbe Symbol, am Finger groß genug
  window.Praxisherz.griff = function (titel) {
    var g = document.createElement('span');
    g.className = 'zieh-griff'; g.title = titel || 'Ziehen oder Alt + Pfeil'; g.setAttribute('aria-hidden', 'true');
    g.appendChild(window.Praxisherz.symbol('griff'));
    return g;
  };

  var leiste = null, uhr = 0, offen = null;
  function zu() { clearTimeout(uhr); if (leiste) leiste.hidden = true; offen = null; }
  window.Praxisherz.rueckgaengig = function (text, zurueck, sekunden) {
    if (!leiste) { leiste = document.createElement('div'); leiste.className = 'zieh-meldung'; leiste.setAttribute('role', 'status'); document.body.appendChild(leiste); }
    while (leiste.firstChild) leiste.removeChild(leiste.firstChild);
    clearTimeout(uhr); offen = null;
    leiste.hidden = false;
    var s = document.createElement('span'); s.textContent = text; leiste.appendChild(s);
    if (zurueck) {
      offen = zurueck;
      var k = document.createElement('button'); k.type = 'button'; k.className = 'mit-icon'; k.appendChild(window.Praxisherz.symbol('rueckgaengig')); k.appendChild(document.createTextNode('Rückgängig'));
      k.addEventListener('click', function () { var f = offen; zu(); if (f) f(); });
      leiste.appendChild(k);
    }
    uhr = setTimeout(zu, zurueck ? (sekunden || 20) * 1000 : 4000);
  };
  window.Praxisherz.rueckgaengig.zu = zu;
  document.addEventListener('keydown', function (e) {
    if (!offen || !e.ctrlKey || e.altKey || e.shiftKey || (e.key || '').toLowerCase() !== 'z' || tippt(e.target)) return;
    e.preventDefault(); var f = offen; zu(); f();
  });
})();

// Dateien hineinziehen: Eine Datei, die neben der Ablagefläche landet, darf die Seite nie verlassen (der Browser öffnete sie sonst, Eingaben wären weg).
// Gibt es auf der Seite genau eine Ablagefläche, nimmt die ganze Seite die Datei an. Jedes sichtbare Datei-Feld in [data-ablage] ist selbst Ablagefläche:
// Die Datei kommt ins Feld, dann läuft dasselbe wie nach „auswählen“. Eigene Flächen mit eigenem Skript behalten den Vorrang (defaultPrevented).
(function () {
  'use strict';
  var FLAECHEN = '[data-ablage], [data-hochladen], .vg-spalte:has(input[data-dk-hochladen])';
  var datei = function (e) { return !!(e.dataTransfer && [].indexOf.call(e.dataTransfer.types || [], 'Files') >= 0); };
  var sichtbar = function (f) { return f.getClientRects().length > 0 && !f.closest('[hidden]'); };
  var flaechen = function () { return [].filter.call(document.querySelectorAll(FLAECHEN), function (f) { return sichtbar(f) && f.querySelector('input[type="file"]:not(:disabled)'); }); };
  var an = false, aus = 0;
  function zeigen(ja) {
    if (ja === an) return;
    an = ja;
    [].forEach.call(document.querySelectorAll('.ablage-an'), function (f) { f.classList.remove('ablage-an'); });
    if (ja) flaechen().forEach(function (f) { f.classList.add('ablage-an'); });
  }
  // Direkt auf einem normalen Datei-Feld (auch „Ordner wählen“) legt der Browser die Datei selbst hinein.
  var eigenesFeld = function (t) { return !!(t && t.matches && t.matches('input[type="file"]:not(:disabled)') && !t.closest(FLAECHEN)); };
  function hinein(f, liste) {
    var feld = f.querySelector('input[type="file"]:not(:disabled)'), dt = new DataTransfer(), alle = [].slice.call(liste);
    if (!feld) return;
    if (!feld.multiple && alle.length > 1) { window.Praxisherz.meldung('Hier geht nur eine Datei auf einmal.', false, f); return; }
    // Ein Ordner lässt sich so nicht lesen: klar sagen statt still scheitern
    if (alle.some(function (d) { return d.size === 0 && d.type === ''; })) { window.Praxisherz.meldung('Ordner und leere Dateien gehen hier nicht. Bitte die Dateien selbst ziehen.', false, f); return; }
    var arten = (feld.accept || '').toLowerCase().split(',').map(function (a) { return a.trim(); }).filter(Boolean);
    var falsch = arten.length ? alle.filter(function (d) {
      return !arten.some(function (a) { return a.charAt(0) === '.' ? d.name.toLowerCase().slice(-a.length) === a : (a.slice(-2) === '/*' ? d.type.indexOf(a.slice(0, -1)) === 0 : d.type === a); });
    })[0] : null;
    if (falsch) { window.Praxisherz.meldung('„' + falsch.name + '“ passt hier nicht. Möglich: ' + arten.join(', '), false, f); return; }
    alle.forEach(function (d) { dt.items.add(d); });
    feld.files = dt.files;
    feld.dispatchEvent(new Event('change', {bubbles: true}));
  }
  window.addEventListener('dragover', function (e) {
    if (!datei(e)) return;
    clearTimeout(aus); aus = setTimeout(function () { zeigen(false); }, 300);
    zeigen(true);
    if (eigenesFeld(e.target)) return;
    e.preventDefault();
  });
  window.addEventListener('drop', function (e) {
    if (!datei(e)) return;
    zeigen(false);
    if (e.defaultPrevented || eigenesFeld(e.target)) return;   // die Fläche hat die Datei selbst genommen
    e.preventDefault();
    var alle = flaechen(), f = e.target.closest && e.target.closest(FLAECHEN);
    f = f || (alle.length === 1 ? alle[0] : null);
    if (f) hinein(f, e.dataTransfer.files);
    else window.Praxisherz.meldung(alle.length ? 'Bitte die Datei auf eines der markierten Felder ziehen.' : 'Hier lassen sich keine Dateien ablegen.', false);
  });
})();

// Lange Listen beim Tippen filtern: <input type="search" data-filtert="#liste"> blendet die Kinder des Behälters aus, in denen ein Wort fehlt
// (Umlaute und Groß-/Kleinschreibung egal; Tabellenköpfe bleiben).
document.querySelectorAll('input[data-filtert]').forEach(function (feld) {
  'use strict';
  var liste = document.querySelector(feld.dataset.filtert);
  if (!liste) return;
  var norm = function (t) { return t.toLowerCase().replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss'); };
  var leer = document.createElement('p');
  leer.className = 'filter-leer'; leer.hidden = true; leer.setAttribute('role', 'status'); leer.textContent = 'Nichts gefunden.';
  (liste.closest('table') || liste).after(leer);
  var filtern = function () {
    var worte = norm(feld.value).split(/\s+/).filter(Boolean), da = 0;
    [].forEach.call(liste.children, function (z) {
      if (z.querySelector(':scope > th')) return;
      var text = norm(z.textContent), passt = worte.every(function (w) { return text.indexOf(w) >= 0; });
      z.classList.toggle('filter-weg', !passt);
      if (passt) da++;
    });
    leer.hidden = da > 0;
  };
  feld.addEventListener('input', filtern);
  filtern();   // nach „Zurück“ steht der Suchtext noch im Feld
});

// ---- Wege innerhalb eines Moduls („Einstellungen → Zeiterfassung“) werden zu Links -------------------------------------------------
// Wege der Basis („Einrichtung → …“, „Praxis → …“) macht oben Praxisherz.verlinken aus der Tabelle Ziele::ALLE. Hier nur „Einstellungen → …“ des geöffneten
// Moduls. Praxisherz.wege(element, {ziel: '_top'}) für einen eigenen Bereich (z. B. die eingebettete Kasse), auch für später eingefügte Meldungen.
(function () {
  'use strict';
  window.Praxisherz = window.Praxisherz || {};
  // „Einstellungen → …“: Seite und Anker
  var MODUL = {
    '/auswertung': ['/auswertung/einstellungen', {'Regelpakete': 'paket', 'Zuschläge der KV': 'zuschlaege', 'HZV-Pauschalen': 'hzvpauschalen', 'Beträge und Regelstand': 'betraege', 'Hinweise': 'hinweise', 'Nächste Termine': 'termine', 'Ärzte und Benutzer': 'personen', 'Ziffergruppen': 'gruppen', 'Aufbewahrung': 'aufbewahrung'}],
    '/kasse': ['/kasse/einstellungen', {'Überblick': 'g-ueberblick', 'Bezahlen': 'g-bezahlen', 'Zahlungsart und Ablauf': 's-ablauf', 'SumUp': 's-sumup', 'Höchstbetrag': 's-app', 'Überweisung': 's-bank', 'Drucken': 'g-drucken', 'Was gedruckt wird': 's-drucken', 'Praxisdrucker': 's-office_printing', 'Bondrucker': 's-printing', 'Rechnungen aus T2med': 'g-rechnungen', 'Rechnungen übernehmen': 's-invoice_inbox', 'Rechnungseingang': 's-inbox-list', 'Rechnungsvorlagen': 's-vorlagen', 'In die Akte': 'g-akte', 'Eigene Rechnungen': 'g-eigene', 'Umsatzsteuer': 's-tax', 'Rechnungsnummern': 's-numbers', 'Beleg': 's-practice', 'Ablage im Netzwerkordner': 's-invoice_export', 'Versand': 'g-versand', 'E-Mail-Versand': 's-mail', 'Rechnungsversand': 's-versand', 'Letterxpress': 's-letterxpress', 'Buchhaltung': 'g-buchhaltung'}],
    '/personal': ['/personal/einstellungen', {'Arbeitszeit': 'g-arbeitszeit', 'Zeiterfassung': 'zeit', 'Zeitmodelle': 'zeitmodelle', 'Stundenkonto': 'stundenkonto', 'Urlaub': 'urlaub', 'Urlaubssperren': 'urlaubssperren', 'Dienstplan': 'dienstplan', 'Arbeitsplätze und Lücken': 'dienst-luecken', 'Mindestbesetzung': 'mindestbesetzung', 'Musterwochen': 'musterwochen', 'Gehalt': 'g-gehalt', 'Rechner': 'rechner', 'Tarif': 'tarif', 'Fortbildungen': 'arten', 'Checklisten': 'checklisten', 'Erinnerungen': 'erinnerungen', 'Verbandbuch': 'verbandbuch', 'Aufbewahrung': 'aufbewahrung'}],
    '/fragebogen': ['/fragebogen/einstellungen', {'Ausfüllen': 'g-ausfuellen', 'Briefkasten': 'briefkasten', 'Tablets': 'tablets', 'Schutz und Gültigkeit': 'schutz', 'Feste Links': 'feste', 'In die Akte': 'g-akte', 'Automatisch ablegen': 'ablage', 'Neue Kontaktdaten': 'kontaktdaten', 'Kürzel in T2med': 'eintraege', 'Einwilligung': 'einwilligung', 'Scores': 'scores', 'Aufbewahrung': 'aufbewahrung'}],
    '/doku': ['/doku/einstellungen', {'KI': 'ki', 'Anweisung für den Entwurf': 'anweisung', 'In die Akte': 'akte', 'Bestätigungen': 'bestaetigungen', 'Aufbewahrung': 'aufbewahrung'}],
    '/signatur': ['/signatur/einstellungen', {'Unterschriftenpad': 'g-pad', 'Unterschriftenpads': 'pads', 'Pad-Software': 'pad', 'Einwilligungen': 'einwilligungen', 'Drucken': 'drucken', 'In die Akte': 'ohne-akte'}],
    '/sono': ['/sono/einstellungen', {'Sonogerät': 'g-geraet', 'Sonogeräte': 'geraete', 'Geräte': 'geraete', 'Zustand': 'zustand', 'Messwerte': 'messwerte', 'Bilder': 'g-bilder', 'Bilder und Netzwerkordner': 'bilder', 'Bilder übernehmen': 'uebernahme', 'Befund-PDF': 'pdf', 'TIRADS-Rechner': 'tirads', 'In die Akte': 'akte', 'Aufbewahrung': 'aufbewahrung', 'Kontrolle vormerken': 'recall'}],
    '/kalender': ['/kalender/einstellungen', {'Terminzeiten': 'zeiten', 'Online buchen': 'online', 'Am Telefon buchen': 'telefonmenue', 'Anlässe': 'anlaesse', 'Aufbewahrung': 'aufbewahrung'}],
    '/tasks': ['/tasks/listen', {'Aufgaben': 'aufgaben', 'Wer macht was': 'g-wer', 'Arbeitsplätze': 'arbeitsplaetze', 'Funktionen': 'funktionen', 'Zuständigkeiten': 'funktionen', 'Wochenplan': 'wochenplan', 'Zeitfenster': 'zeitfenster', 'Benachrichtigung': 'benachrichtigung'}],
    '/dokumente': ['/dokumente/einstellungen', {'Eingänge': 'g-eingaenge', 'Scaneingang': 'eingaenge', 'Postfächer abrufen': 'post', 'Erkennen und benennen': 'g-erkennen', 'Aufbereitung': 'aufbereitung', 'KI': 'ki', 'Benennung': 'benennung', 'Sortieren und Regeln': 'g-regeln', 'E-Mail-Ordner': 'emails', 'Regeln für E-Mails': 'mail-regeln', 'Regeln für Dokumente': 'regeln', 'Rechnungen aus E-Mails': 'rechnungen', 'Arzt und Akte': 'g-arzt', 'Knöpfe beim Vidieren': 'vidierknoepfe', 'Vidieren und Dringendes': 'ablauf', 'Vertretung beim Vidieren': 'vertretung', 'Ablage in T2med': 't2med', 'Fax und Versand': 'g-versand', 'Fax': 'fax', 'Faxdrucker und Ordner': 'faxdrucker', 'Antworten auf Faxe': 'antworten', 'E-Mail an Patienten': 'patientenpost', 'Aufbewahrung': 'aufbewahrung', 'Auswertung': 'auswertung'}],
    '/homepage': ['/homepage/einrichtung', {'Verbindung': 'verbindung', 'WordPress einrichten': 'wordpress', 'Platz des Kastens': 'texte-kasten', 'Online-Anfrage': 'anfrage', 'Praxis bewerten': 'bewertung', 'Öffnungszeiten': 'g-oeffnungszeiten', 'Stellen und Lehrpraxis': 'stellen', 'Google-Beiträge': 'google'}],
    '/telefon': ['/telefon/einstellungen', {'Übersicht': '/telefon/einstellungen?b=uebersicht', 'Was fehlt': '/telefon/einstellungen?b=uebersicht', 'Zustand der Anlage': '/telefon/anlage', 'Telefone': '/telefon/einstellungen?b=telefone', 'Geräte': '/telefon/einstellungen?b=telefone', 'Tasten und Töne': '/telefon/einstellungen?b=alle', 'Am PC': '/telefon/einstellungen?b=pc', 'Automatisch einrichten': '/telefon/einstellungen?b=einrichtung', 'Firmware': '/telefon/einstellungen?b=firmware', 'Warteschlange': '/telefon/rufgruppen', 'Wer klingelt': '/telefon/rufgruppen', 'Reihenfolge': '/telefon/rufgruppen?b=reihenfolge', 'Musik': '/telefon/sprachmenue?b=ws-musik', 'Grenzen': '/telefon/einstellungen?b=kanaele', 'Ansagen und Sprachmenü': '/telefon/sprachmenue', 'Ablauf': '/telefon/sprachmenue', 'Zeiten und Ansagen': '/telefon/sprachmenue?b=zeiten', 'Ansagen der Warteschlange': '/telefon/sprachmenue?b=ws-ansagen', 'Stimme': '/telefon/einstellungen?b=sprachmenue', 'Aufnahme': '/telefon/einstellungen?b=aufnahme', 'Gespräch mit der KI': '/telefon/einstellungen?b=live', 'Rückrufe': '/telefon/einstellungen?b=rueckruf', 'Rückrufliste': '/telefon/einstellungen?b=rueckruf', 'Rückruf anbieten': '/telefon/einstellungen?b=ws-rueckruf', 'Anliegen': '/telefon/einstellungen?b=ki', 'KI-Hilfe': '/telefon/einstellungen?b=ki', 'Kurzer Verlauf': '/telefon/einstellungen?b=verlauf', 'Rückfragen': '/telefon/rueckfragen', 'In die Akte': '/telefon/rueckfragen?b=akte', 'Akteneintrag': '/telefon/rueckfragen?b=akte', 'Akte des Anrufers am PC': '/telefon/einstellungen?b=anrufakte', 'Leitungen': '/telefon/einstellungen?b=leitungen', 'Anrufe von außen': '/telefon/einstellungen?b=rufnummern', 'Anrufe nach außen': '/telefon/einstellungen?b=ausgehend', 'Fax-Leitung': '/telefon/einstellungen?b=fax', 'Netz': '/telefon/einstellungen?b=netz', 'Verzeichnis': '/telefon/einstellungen?b=verzeichnis'}]
  };
  var NICHT = 'a, button, summary, textarea, select, script, style, svg, label, [contenteditable], [data-hochladen], [data-ohne-wege], .tour-blase';
  function escape(t) { return t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }
  function auswahl(namen) { return namen.sort(function (a, b) { return b.length - a.length; }).map(escape).join('|'); }
  var modul = null, muster = null;
  function vorbereiten() {
    if (muster !== null) return;
    Object.keys(MODUL).forEach(function (p) { if (location.pathname === p || location.pathname.indexOf(p + '/') === 0) modul = MODUL[p]; });
    if (modul && !document.querySelector('main a[href="' + modul[0] + '"], main a[href^="' + modul[0] + '?"]')) modul = null;   // ohne Recht kein Link
    muster = modul ? new RegExp('Einstellungen → (' + auswahl(Object.keys(modul[1])) + ')(?![\\wäöüß-])', 'g') : false;
  }
  function umsetzen(knoten, ziel) {
    var text = knoten.nodeValue;
    if (text.indexOf(' → ') < 0) return;
    var el = knoten.parentElement;
    if (!el || el.closest(NICHT)) return;
    muster.lastIndex = 0;
    var m, ab = 0, dok = knoten.ownerDocument, neu = dok.createDocumentFragment(), etwas = false;
    while ((m = muster.exec(text))) {
      var zu = modul[1][m[1]], href = zu.charAt(0) === '/' ? zu : modul[0] + '#' + zu;   // Seite und Anker oder eigene Adresse (Telefon)
      var a = dok.createElement('a');
      a.href = href; a.textContent = m[0]; a.className = 'weg-link';
      if (ziel) a.target = ziel;
      neu.append(text.slice(ab, m.index), a);
      ab = m.index + m[0].length; etwas = true;
    }
    if (!etwas) return;
    neu.append(text.slice(ab));
    knoten.replaceWith(neu);
  }
  function lauf(wurzel, ziel) {
    vorbereiten();
    if (!muster) return;
    if (wurzel.nodeType === 3) { umsetzen(wurzel, ziel); return; }
    if (wurzel.nodeType !== 1 || wurzel.textContent.indexOf(' → ') < 0) return;
    var w = wurzel.ownerDocument.createTreeWalker(wurzel, 4), alle = [], n;
    while ((n = w.nextNode())) alle.push(n);
    alle.forEach(function (k) { umsetzen(k, ziel); });
  }
  window.Praxisherz.wege = function (wurzel, o) {
    var ziel = o && o.ziel || '';
    lauf(wurzel, ziel);
    var B = wurzel.ownerDocument.defaultView.MutationObserver;
    new B(function (l) { l.forEach(function (x) { x.addedNodes.forEach(function (n) { if (n.isConnected) lauf(n, ziel); }); }); }).observe(wurzel, {childList: true, subtree: true});
  };
  var haupt = document.querySelector('main');
  if (haupt && document.querySelector('aside.side')) window.Praxisherz.wege(haupt);
})();
/* Handy: gewischte Leisten beginnen beim aktiven Knopf, damit man sieht, wo man ist. */
(function () {
  'use strict';
  document.querySelectorAll('main .start-tools, .hp-werkzeuge, .qm-werkzeuge, .einst-nav').forEach(function (l) {
    var a = l.querySelector('[aria-current], [aria-selected="true"], .primary, .on');
    if (a && l.scrollWidth > l.clientWidth) l.scrollLeft = Math.max(0, a.offsetLeft - l.offsetLeft - (l.clientWidth - a.offsetWidth) / 2);
  });
  // „Einstellungen“ zeigt in schmalen Fenstern nur das Zahnrad (core.css); der Name bleibt als Hinweis beim Überfahren.
  document.querySelectorAll('main .seitenkopf > .start-tools > a.button').forEach(function (k) {
    if (!/^\s*Einstellungen\s*\d*\s*$/.test(k.textContent)) return;
    k.setAttribute('data-nur-symbol', '');
    if (!k.title) k.title = 'Einstellungen';
  });
})();

/* Fester Eintrag aus dem Verzeichnis (Vertretungspraxis, Lieferant): select[data-fest-wahl="name telefon …"] füllt die Felder des Formulars und sperrt sie. */
(() => {
  const anwenden = (wahl, laden) => {
    const form = wahl.form;
    let f = null;
    try { f = JSON.parse(wahl.selectedOptions[0]?.dataset.fest || 'null'); } catch { f = null; }
    for (const name of wahl.dataset.festWahl.split(' ')) {
      const feld = form.elements[name];
      if (!feld) continue;
      if (f) feld.value = f[name] || '';
      else if (!laden && feld.readOnly) feld.value = '';
      feld.readOnly = !!f;
      feld.classList.toggle('aus-verzeichnis', !!f);
    }
    const hinweis = form.querySelector('[data-fest-hinweis]');
    if (hinweis) hinweis.hidden = !f;
  };
  document.querySelectorAll('select[data-fest-wahl]').forEach((w) => { anwenden(w, true); w.addEventListener('change', () => anwenden(w, false)); });
})();

/* Praxis → Texte und Signatur: Reihenfolge ziehen, Platzhalter an der Schreibmarke einfügen, Zeichen zählen (kleinste Grenze der gewählten Wege). */
(() => {
  const liste = document.querySelector('[data-tx-ordnen]');
  if (liste && liste.children.length > 1) {
    const ids = () => [...liste.children].map((z) => z.dataset.id);
    const senden = async (alt, frage) => {
      const p = new URLSearchParams({csrf: liste.dataset.csrf, aktion: 'ordnen'});
      ids().forEach((i) => p.append('ids[]', i));
      try {
        const a = await fetch(liste.dataset.txOrdnen, {method: 'POST', body: p, headers: {Accept: 'application/json'}});
        const d = await a.json();
        if (!d.ok) throw new Error(d.fehler || '');
        if (frage) window.Praxisherz.rueckgaengig('Reihenfolge gespeichert.', () => { setzen(alt); senden(null, false); });
      } catch (e) {
        if (alt) setzen(alt);
        window.Praxisherz.meldung(e.message && !/JSON|fetch/i.test(e.message) ? e.message : 'Die Reihenfolge ließ sich nicht speichern.', false, liste);
      }
    };
    const setzen = (folge) => folge.forEach((i) => { const z = [...liste.children].find((x) => x.dataset.id === i); if (z) liste.append(z); });
    [...liste.children].forEach((z) => z.prepend(window.Praxisherz.griff()));
    window.Praxisherz.ziehen(liste, {zeile: '.tx-zeile', griff: '.zieh-griff', name: (z) => z.querySelector('strong').textContent, fertig: (e) => {
      const alt = ids();
      liste.insertBefore(e.zeile, e.vor);
      if (e.taste) e.zeile.querySelector('a').focus();
      senden(alt, true);
    }});
  }
  // Zwei Formulare auf einer Seite (Text, Signatur): Speichern des einen nimmt Änderungen am anderen mit; beim Verlassen mit Ungespeichertem fragt der Browser.
  const formulare = [...document.querySelectorAll('.tx-form')], werte = (f) => new URLSearchParams(new FormData(f)).toString();
  const stand = new Map(formulare.map((f) => [f, f.hasAttribute('data-tx-offen') ? null : werte(f)])), offen = (f) => stand.get(f) !== werte(f);
  formulare.forEach((form) => form.addEventListener('submit', async (e) => {
    const andere = formulare.filter((f) => f !== form && offen(f));
    if (!andere.length) { stand.set(form, werte(form)); return; }
    e.preventDefault();
    for (const f of andere) {
      if (!f.reportValidity()) return;
      try {
        const a = await fetch(f.action, {method: 'POST', body: new URLSearchParams(new FormData(f))});
        if (!a.ok) {
          const fehler = new DOMParser().parseFromString(await a.text(), 'text/html').querySelector('p.error');
          throw new Error(fehler ? fehler.textContent : 'Das ließ sich nicht speichern (HTTP ' + a.status + ').');
        }
        if (new URL(a.url).pathname !== new URL(f.action).pathname) throw new Error('Nicht gespeichert: Sie sind nicht mehr angemeldet.');
        stand.set(f, werte(f));
      } catch (x) { window.Praxisherz.meldung(x instanceof TypeError ? 'Keine Verbindung zum Server.' : x.message, false, f); return; }
    }
    stand.set(form, werte(form));
    form.submit();
  }));
  if (formulare.length) window.addEventListener('beforeunload', (e) => { if (formulare.some(offen)) { e.preventDefault(); e.returnValue = ''; } });
  formulare.forEach((form) => {
    const feld = form.querySelector('[data-tx-text]');
    if (!feld) return;
    const zahl = form.querySelector('[data-tx-zahl]'), vorschau = form.querySelector('[data-tx-vorschau]');
    const beispiele = JSON.parse(feld.dataset.txBeispiele || '{}'), laengen = JSON.parse(feld.dataset.txLaengen || 'null');
    const ohneName = JSON.parse(feld.dataset.txSms || 'null'), hinweis = form.querySelector('[data-tx-ohne-name]');
    const einsetzen = (text, mit) => text.trim().replace(/\{\{\s*([a-z_]+)\s*\}\}/g, (ganz, name) => mit(name, ganz));
    const zaehlen = () => {
      const max = Number(feld.dataset.txGrenze) || Math.min(...[...form.querySelectorAll('[data-tx-max]:checked')].map((w) => Number(w.dataset.txMax)), 2000);
      const n = [...einsetzen(feld.value, (name, ganz) => laengen && laengen[name] ? 'x'.repeat(laengen[name]) : ganz)].length;
      zahl.textContent = n + ' von ' + max + ' Zeichen' + (laengen ? ' (mit Link und Name der Praxis)' : '');
      zahl.classList.toggle('zuviel', n > max);
      vorschau.hidden = !/\{\{/.test(feld.value);
      // In SMS und E-Mails stehen Anrede und Namen nur, wenn die Praxis es eingeschaltet hat (Texte::werte): Vorschau und Hinweis zeigen, was hinausgeht
      const ohne = ohneName && form.querySelector('[data-tx-max][value="sms"]:checked, [data-tx-max][value="mail"]:checked') ? ohneName : {};
      vorschau.textContent = 'Vorschau: ' + einsetzen(feld.value, (name, ganz) => name in ohne ? ohne[name] : name in beispiele ? beispiele[name] : ganz).replace(/[ \t]{2,}/g, ' ').replace(/ ([,.!?])/g, '$1').replace(/,(?=[.!?](?:\s|$))/g, '');
      if (hinweis) hinweis.hidden = !Object.keys(ohne).some((name) => new RegExp('\\{\\{\\s*' + name + '\\s*\\}\\}').test(feld.value));
    };
    // Neuer Text: „Zeigen in“ folgt dem Weg (Fax gibt es nur in Dokumente), bis jemand selbst wählt.
    const orte = [...form.querySelectorAll('[name="orte[]"][type=checkbox]')];
    let selbst = !form.hasAttribute('data-tx-neu') || form.hasAttribute('data-tx-offen');
    orte.forEach((o) => o.addEventListener('change', () => { selbst = true; }));
    form.querySelectorAll('[name="wege[]"]').forEach((w) => w.addEventListener('change', () => {
      if (selbst) return;
      const an = [...form.querySelectorAll('[name="wege[]"]:checked')].map((x) => x.value);
      if (an.length) orte.forEach((o) => { o.checked = {telefon: an.includes('sms') || an.includes('mail'), karte: an.includes('sms'), dokumente: an.includes('fax')}[o.value] || false; });
    }));
    form.addEventListener('input', zaehlen);
    form.addEventListener('change', zaehlen);
    zaehlen();
    let ziel = feld;
    form.querySelectorAll('[data-tx-text], [name=betreff]').forEach((f) => f.addEventListener('focus', () => { ziel = f; }));
    form.querySelectorAll('[data-tx-platzhalter]').forEach((k) => k.addEventListener('click', () => {
      ziel.setRangeText(k.dataset.txPlatzhalter, ziel.selectionStart ?? ziel.value.length, ziel.selectionEnd ?? ziel.value.length, 'end');
      ziel.focus();
      zaehlen();
    }));
  });
})();

// SMS zählen (überall gleich): übliche Regel 160 Zeichen, mehrteilig je 153; mit Zeichen außerhalb des SMS-Alphabets (z. B. Emojis) 70 bzw. je 67.
// Die Zeichen ^ { } [ ] ~ | \ € zählen doppelt. Praxisherz.smsZahl(text) → {zeichen, sms, gsm}, Praxisherz.smsZeile(feld, zeile) zeigt es laufend an.
(function () {
  'use strict';
  window.Praxisherz = window.Praxisherz || {};
  var EINFACH = '@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà', DOPPELT = '^{}[]~|\\€';
  window.Praxisherz.smsZahl = function (text) {
    var n = 0, gsm = true;
    Array.from(String(text)).some(function (z) {
      if (EINFACH.indexOf(z) >= 0) n += 1; else if (DOPPELT.indexOf(z) >= 0) n += 2; else gsm = false;
      return !gsm;
    });
    if (!gsm) n = String(text).length;   // UTF-16-Einheiten, so rechnet der Versand
    var eine = gsm ? 160 : 70, teil = gsm ? 153 : 67;
    return { zeichen: n, sms: n === 0 ? 0 : (n <= eine ? 1 : Math.ceil(n / teil)), gsm: gsm };
  };
  window.Praxisherz.smsZeile = function (feld, zeile) {
    var zeigen = function () {
      var z = window.Praxisherz.smsZahl(feld.value);
      zeile.textContent = z.zeichen + ' Zeichen · ' + z.sms + ' SMS' + (z.gsm ? '' : ' (Sonderzeichen: nur 70 Zeichen je SMS)') + ' · Bitte keine Befunde per SMS';
      zeile.classList.toggle('viel', z.sms > 1);
    };
    feld.addEventListener('input', zeigen);
    zeigen();
    return zeigen;
  };
})();

// Patientenkarte in jedem Modul gleich (22.12.2026): Anrufen, SMS an Ort und Stelle, Einwilligungen und „Offen für diesen Patienten“.
// Gilt für jede Karte mit data-pk-wer (PraxisherzModul::patientKarte, Praxisherz.patientKarte, sonst Praxisherz.karteWer). Zuerst nennt die Basis die
// Module, die diese Person öffnen darf (POST /patienten/karte), dann antwortet jedes selbst (POST <pfad>/patient-karte). Der Patient steht nur im
// Körper der Anfragen; Antworten bleiben kurz im Speicher dieser Seite, nie im sessionStorage. Beschreibung: docs/MODUL-SCHNITTSTELLE.md.
(function () {
  'use strict';
  window.Praxisherz = window.Praxisherz || {};
  var P = window.Praxisherz, FRISCH = 30000, FRIST = 8000, speicher = {}, laufend = 0;
  function el(tag, klasse, text) { var e = document.createElement(tag); if (klasse) e.className = klasse; if (text != null) e.textContent = text; return e; }
  function knopf(klasse, symbol, text) { var b = el('button', klasse); b.type = 'button'; if (symbol) b.appendChild(P.symbol(symbol)); b.appendChild(el('span', '', text)); return b; }

  /** Karte kennzeichnen (Module mit eigenem Aufbau der Karte): wer = {nummer, vorname, nachname, geburtsdatum} oder null, o = {von, marke, ohne: [], vorgang}. */
  P.karteWer = function (karte, wer, o) {
    if (!karte) return;
    o = o || {};
    var nr = String((wer || {}).nummer || '').replace(/^0+/, ''); if (!/^[1-9][0-9]{0,11}$/.test(nr)) nr = '';
    var ganz = wer ? [wer.vorname, wer.nachname].filter(Boolean).join(' ').trim() : '';
    var an = wer && o.marke && /^[a-z][a-z0-9-]{1,28}$/.test(o.von || '') && (nr || (wer.geburtsdatum && /\S[\s,]+\S/.test(ganz)));
    var setzen = function (name, wert) { if (!wert) karte.removeAttribute(name); else if (karte.getAttribute(name) !== wert) karte.setAttribute(name, wert); };
    setzen('data-pk-von', an ? o.von : ''); setzen('data-pk-marke', an ? o.marke : '');
    setzen('data-pk-ohne', an ? (o.ohne || []).join(' ') : ''); setzen('data-pk-vorgang', an && o.vorgang ? String(o.vorgang) : '');
    setzen('data-pk-wer', an ? JSON.stringify({ nummer: nr, vorname: String(wer.vorname || ''), nachname: String(wer.nachname || ''), geburtsdatum: String(wer.geburtsdatum || '') }) : '');
  };

  function schicken(adresse, daten, marke, leise, frist) {
    var ab = window.AbortController ? new AbortController() : null, uhr = ab && (leise || frist) ? setTimeout(function () { ab.abort(); }, frist || FRIST) : 0;
    var kopf = { 'Content-Type': 'application/json', Accept: 'application/json' };
    if (marke) kopf['X-Praxisherz-Csrf'] = marke;
    if (leise) kopf['X-Praxisherz-Hintergrund'] = '1';
    return fetch(adresse, { method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: kopf, body: JSON.stringify(daten), signal: ab ? ab.signal : undefined })
      .then(function (r) { clearTimeout(uhr); return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok || j.error) { var f = new Error(j.error || 'Nicht möglich (HTTP ' + r.status + ').'); f.unklar = r.status >= 500; f.status = r.status; f.daten = j || {}; throw f; } return j; }); },
        function () { clearTimeout(uhr); var f = new Error('Keine Verbindung zum Server.'); f.unklar = true; throw f; });
  }
  /** Kennung im Verzeichnis: nur auf der Übersicht des Patienten (Seite der Basis); die Karten der Module nennen immer den Patienten. */
  function ridVon(karte) { var s = karte.closest('[data-ph-uebersicht]'); return s ? parseInt(s.getAttribute('data-ph-uebersicht'), 10) || undefined : undefined; }
  function lesen(karte) {
    try {
      var wer = JSON.parse(karte.getAttribute('data-pk-wer') || 'null'), wohnt = JSON.parse(karte.getAttribute('data-pk-wohnt') || 'null');
      return wer ? { wer: wer, von: karte.getAttribute('data-pk-von') || '', marke: karte.getAttribute('data-pk-marke') || '', vorgang: karte.getAttribute('data-pk-vorgang') || '',
        ohne: (karte.getAttribute('data-pk-ohne') || '').split(' ').filter(Boolean), rid: ridVon(karte), wohnt: wohnt, besuch: JSON.parse(karte.getAttribute('data-pk-besuch') || 'null'), liste: JSON.parse(karte.getAttribute('data-pk-liste') || 'null') } : null;
    } catch (e) { return null; }
  }
  /**
   * Stand holen: Basis, dann alle Module gleichzeitig. Ein Modul, das nicht antwortet, fehlt einfach. Die Übersicht (k.rid) fragt mit umfang nach allem,
   * zeigt Antworten, sobald sie da sind (s.hoeren), und nennt Module, die noch laden (stand.wartet) oder nicht antworten (stand.fehlt).
   */
  function holen(k) {
    var schluessel = JSON.stringify([k.wer, k.von, k.vorgang]), s = speicher[schluessel];
    if (s && Date.now() - s.zeit < FRISCH) return s;
    s = speicher[schluessel] = { zeit: Date.now(), fertig: null };
    s.lauf = schicken('/patienten/karte', { modul: k.von, csrf: k.marke, rid: k.rid, patient: k.wer, frisch: !!(k.wer && P.patient && P.patient.frisch) && P.patient.frisch(k.wer.nummer) || undefined }, '', true).then(function (basis) {
      var stand = { verzeichnis: basis.verzeichnis || null, aufnehmen: basis.aufnehmen === true, pruefgeraet: basis.pruefgeraet || '', module: [], da: [], fehlt: [], wartet: (k.wer ? basis.module || [] : []).map(function (m) { return m.name; }) };
      s.stand = stand;
      return Promise.all((k.wer ? basis.module || [] : []).map(function (m) {
        return schicken(m.pfad + '/patient-karte', { patient: k.wer, vorgang: m.id === k.von ? k.vorgang : '', umfang: k.rid ? 'uebersicht' : undefined }, m.csrf, true)
          .then(function (j) { var x = { m: m, j: j }; stand.da.push(x); return x; }, function () { stand.fehlt.push(m.name); return null; })
          .then(function (x) { stand.wartet.splice(stand.wartet.indexOf(m.name), 1); if (s.hoeren) s.hoeren(); return x; });
      })).then(function (alle) { stand.module = alle.filter(Boolean); s.fertig = stand; return stand; });
    }).catch(function () { delete speicher[schluessel]; return null; });
    return s;
  }

  // Einfügen ohne Sprung: Die Leiste hat ihre Höhe von Anfang an (freihalten). Kommt eine Zeile mit Offenem dazu, bleibt stehen, was jemand gerade liest oder
  // schreibt (Bildlauf um den Unterschied), und ein Klick, unter den in diesem Augenblick etwas anderes gerutscht ist, zählt nicht (0,4 s).
  var maus = { x: -1, y: -1, zeit: 0, taste: false }, sperre = 0;
  document.addEventListener('pointermove', function (e) { maus.x = e.clientX; maus.y = e.clientY; maus.zeit = Date.now(); }, { passive: true, capture: true });
  document.addEventListener('pointerdown', function (e) { maus.x = e.clientX; maus.y = e.clientY; maus.zeit = Date.now(); maus.taste = true; }, true);
  ['pointerup', 'pointercancel'].forEach(function (n) { document.addEventListener(n, function () { maus.taste = false; maus.zeit = Date.now(); }, true); });
  ['pointerdown', 'mousedown', 'click'].forEach(function (n) { document.addEventListener(n, function (e) { if (e.isTrusted && e.detail !== 0 && Date.now() < sperre) { e.preventDefault(); e.stopImmediatePropagation(); } }, true); });
  function ruhig(dann) {
    var seit = Date.now();
    (function warten() {
      if (!maus.taste && (Date.now() - maus.zeit > 300 || Date.now() - seit > 3000)) { dann(); return; }
      setTimeout(warten, 80);
    })();
  }
  function einfuegen(karte, machen) {
    var hoehe = karte.offsetHeight, vor = maus.x >= 0 ? document.elementFromPoint(maus.x, maus.y) : null, da = document.activeElement;
    var schreibt = da && !karte.contains(da) && /^(INPUT|TEXTAREA|SELECT)$/.test(da.tagName) && (karte.compareDocumentPosition(da) & 4);
    var oben = schreibt ? da.getBoundingClientRect().top : 0;
    // Der Browser gleicht je nach Lage selbst aus (Scroll-Anker): so lange abschalten, sonst zählt der Unterschied doppelt.
    var wurzel = document.documentElement; wurzel.classList.add('ohne-anker');
    requestAnimationFrame(function () { requestAnimationFrame(function () { wurzel.classList.remove('ohne-anker'); }); });
    machen();
    var mehr = karte.offsetHeight - hoehe;
    if (!mehr) return;
    if (schreibt || window.scrollY > 0) window.scrollBy(0, schreibt ? da.getBoundingClientRect().top - oben : mehr);
    var nach = maus.x >= 0 ? document.elementFromPoint(maus.x, maus.y) : null;
    if (vor !== nach && nach && nach.closest && nach.closest('a, button, input, select, textarea, label, summary, [draggable]')) sperre = Date.now() + 400;
  }

  function leeren(karte) {
    Array.prototype.forEach.call(karte.querySelectorAll('.pk-raster, .pk-mehr, .pk-vers, p[data-ph-meldung]'), function (e) { e.remove(); });
    clearTimeout(karte.phPruefUhr); karte.phListe = null; karte.phAuf = false; karte.classList.remove('v-privat', 'v-hzv', 'v-gesetzlich');
  }
  /** Wie viele Icons diese Art Karte zuletzt hatte (nur eine Zahl je Modul, nichts zum Patienten): So viel Platz bleibt frei, bis die Module geantwortet haben. */
  function kachelZahl(k, neu) {
    var name = 'ph-kacheln:' + k.von + ':' + k.ohne.join('.'), sonst = k.ohne.indexOf('einwilligung') < 0 ? 12 : 6;
    try { if (neu !== undefined) localStorage.setItem(name, neu); else return parseInt(localStorage.getItem(name) || sonst, 10); } catch (e) { return sonst; }
  }
  /**
   * Platz für die Zeile mit dem Offenen von Anfang an: beim Patienten dieses Tabs so, wie er zuletzt war (gemerkt nur mit der zufälligen Kennung aus ph-patient), sonst wie bei der letzten
   * Karte überhaupt (nur ja oder nein; ohne jede Erfahrung ja).
   */
  function zeileGemerkt(k, neu) {
    var p = P.patient && P.patient.lesen(), id = p && k.wer && P.patient.derselbe(p, k.wer) ? p.id : '';
    try {
      if (neu !== undefined) { localStorage.setItem('ph-zeile', neu ? '1' : '0'); if (id) sessionStorage.setItem('ph-zeile', id + (neu ? ':1' : ':0')); return neu; }
      var war = (sessionStorage.getItem('ph-zeile') || '').split(':');
      return (id && war[0] === id ? war[1] : localStorage.getItem('ph-zeile') || '1') === '1';
    } catch (e) { return true; }
  }
  // Die drei Gruppen der Leiste und ihre feste Reihenfolge, in jedem Modul gleich. Jeder Teil setzt und ersetzt nur seine eigenen Icons.
  var GRUPPEN = [['Kontakt', ['anrufen', 'sms']], ['Akte', ['aendern', 'uebersicht', 'erinnern', 'merkblatt', 'liste-neu', 'liste', 'hausbesuch', 'pruefen']],
    ['Wünsche und Einwilligungen', ['frage-email', 'frage-sms', 'frage-erinnerung', 'frage-abrechnung', 'frage-datenschutz', 'frage-rechnung']]];
  function rasterNeu(karte) {
    var raster = el('div', 'pk-raster');
    GRUPPEN.forEach(function (g) { var x = el('div', 'pk-gruppe'); x.setAttribute('role', 'group'); x.setAttribute('aria-label', g[0]); raster.appendChild(x); });
    karte.insertBefore(raster, karte.querySelector(':scope > .pk-knoepfe'));
    return raster;
  }
  /** Bis die Module geantwortet haben, stehen blasse Felder da, wo die Icons hinkommen: Der Name und alles unter der Karte bleiben an ihrer Stelle. */
  function freihalten(karte, k) {
    var n = kachelZahl(k), zeile = k.ohne.indexOf('offen') < 0 && zeileGemerkt(k), fragen = k.ohne.indexOf('einwilligung') < 0 ? 5 : 0;
    if (n) {
      var raster = rasterNeu(karte); raster.setAttribute('aria-hidden', 'true');
      for (var i = 0; i < n; i++) raster.children[i < 2 ? 0 : (n - i > fragen ? 1 : 2)].appendChild(el('span', 'pk-k leer'));
    }
    if (zeile) { var box = el('div', 'pk-mehr'); box.appendChild(el('div', 'pk-reihe leer')); karte.appendChild(box); }
    platzieren(karte);
  }
  /**
   * Form der Karte nach ihrer eigenen Breite, nicht der des Fensters (core.css): bis 1200 px .eng (Abstände enger), unter 880 px, oder wenn neben allen Icons kein Platz
   * für Name und Angaben bliebe, .schmal (Icons in einer zweiten Zeile),
   * unter 600 px dazu .handy (größere Flächen zum Tippen, die Icons lassen sich wischen).
   */
  function platzieren(karte) {
    var breit = karte.clientWidth, raster = karte.querySelector(':scope > .pk-raster'), reihe = karte.querySelector(':scope > .pk-mehr > .pk-reihe'), name = karte.querySelector('.pk-text strong');
    if (!breit) return;
    karte.phBreite = breit;
    karte.classList.toggle('eng', breit < 1200); karte.classList.toggle('handy', breit < 600);
    if (raster) Array.prototype.forEach.call(raster.querySelectorAll('.pk-gruppe'), function (g) { g.hidden = !g.querySelector(':scope > :not([hidden])'); });
    var braucht = function () { return 282 + Array.prototype.reduce.call(raster ? karte.querySelectorAll(':scope > .pk-raster > .pk-gruppe, :scope > :is(.pk-knoepfe, .pk-tabs)') : [], function (a, e) { return a + e.offsetWidth; }, 0); };
    // Umschalter der Kasse („T2m-Rechnung“ | „IGeL“): mit Wort, solange es dadurch nicht zu eng wird; in der schmalen Form ist neben dem Namen Platz
    var worte = breit >= 600 && breit < 1200 && !!karte.querySelector(':scope > .pk-tabs:not([hidden])');
    karte.classList.toggle('worte', worte); if (worte && breit >= 880 && braucht() > breit) karte.classList.remove('worte');
    karte.classList.toggle('schmal', breit < 880 || breit < 1200 && braucht() > breit);
    karte.classList.toggle('langer-name', !!name && name.textContent.length > 30);
    if (raster) {
      raster.hidden = !raster.querySelector('.pk-gruppe:not([hidden])');
      wischen(raster);
    }
    if (reihe) kuerzen(karte, reihe);
  }
  /**
   * Passen nicht alle Icons nebeneinander (Handy), lassen sie sich wischen; rechts steht dann ein Pfeil, mit Punkt, wenn dahinter noch etwas zu fragen ist.
   * Tastatur und Vorleseprogramm erreichen jedes Icon ohne ihn, deshalb ist er für sie nicht da.
   */
  function wischen(raster) {
    if (!raster.querySelector(':scope > .pk-weiter')) {
      var k = el('button', 'pk-weiter'); k.type = 'button'; k.tabIndex = -1; k.setAttribute('aria-hidden', 'true'); k.title = 'Weitere zeigen'; k.appendChild(P.symbol('weiter'));
      k.addEventListener('click', function () { raster.scrollBy({ left: raster.clientWidth * .7, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); });
      raster.appendChild(k);
      raster.addEventListener('scroll', function () { rand(raster); }, { passive: true });
      // Der Browser schiebt ein angeschnittenes Icon beim Weiterspringen mit der Tabulatortaste nicht von selbst ganz ins Bild
      raster.addEventListener('focusin', function (e) { if (e.target !== raster && e.target !== k) e.target.scrollIntoView({ block: 'nearest', inline: 'nearest' }); });
    }
    rand(raster);
  }
  function rand(raster) {
    var mehr = raster.scrollWidth - raster.clientWidth - raster.scrollLeft > 6, ende = raster.getBoundingClientRect().right - 40;
    raster.classList.toggle('mehr-rechts', mehr);
    raster.classList.toggle('offen-rechts', mehr && Array.prototype.some.call(raster.querySelectorAll('.pk-k:is(.warn, .err, .faellig)'), function (e) { return e.getBoundingClientRect().right > ende; }));
  }
  // Die Zeile unter der Leiste: nur da, wenn es etwas gibt. Was gerade läuft oder eben passiert ist (-1), steht vor Dringendem (0), Fälligem und Fragen (1) und dem Rest (2).
  var ZEILE = ['t2med', 'pruefen', 'notiz', 'offen', 'recall', 'heimfrage', 'besuch', 'auskunft', 'heim'];
  /** Marken eines Teils setzen bzw. ersetzen: teile = [[li, -1 | 0 | 1 | 2], …]. */
  function inZeile(karte, was, teile) {
    var reihe = karte.querySelector(':scope > .pk-mehr > .pk-reihe'); if (!reihe) return;
    Array.prototype.forEach.call(reihe.querySelectorAll(':scope > [data-pk-zeile="' + was + '"]'), function (e) { e.remove(); });
    teile.forEach(function (t) {
      var li = t[0]; li.setAttribute('data-pk-zeile', was); li.phStufe = t[1]; li.phRang = t[1] * 100 + ZEILE.indexOf(was);
      reihe.insertBefore(li, Array.prototype.filter.call(reihe.children, function (e) { return !(e.phRang <= li.phRang); })[0] || null);
    });
    kuerzen(karte, reihe);
  }
  /** Was nicht in eine Zeile passt, steht hinter „+2“; ein Klick zeigt alles. Der Knopf trägt die Farbe des Dringendsten dahinter. */
  function kuerzen(karte, reihe) {
    var plus = reihe.querySelector(':scope > .pk-plus'), alle = Array.prototype.filter.call(reihe.children, function (e) { return e !== plus; }), stil = getComputedStyle(reihe);
    if (reihe.classList.contains('leer')) return;
    reihe.hidden = !alle.length;
    if (!alle.length || !reihe.clientWidth) { if (plus) plus.remove(); return; }
    if (!plus) {
      plus = el('li', 'pk-plus'); var b = el('button'); b.type = 'button'; plus.appendChild(b); reihe.appendChild(plus);
      b.addEventListener('click', function () { karte.phAuf = !karte.phAuf; kuerzen(karte, reihe); });
    }
    alle.forEach(function (e) { e.hidden = false; }); plus.hidden = false; reihe.classList.remove('auf', 'lang');
    var luecke = parseFloat(stil.columnGap) || 0, platz = reihe.clientWidth - parseFloat(stil.paddingLeft) - parseFloat(stil.paddingRight), breiten = alle.map(function (e) { return Math.ceil(e.getBoundingClientRect().width) + luecke; });
    var summe = breiten.reduce(function (a, x) { return a + x; }, -luecke), n = alle.length, k = plus.firstChild;
    if (summe <= platz) { plus.hidden = true; karte.phAuf = false; k.setAttribute('aria-expanded', 'false'); return; }
    platz -= 46 + luecke;
    while (n > 1 && summe > platz) summe -= breiten[--n];
    if (karte.phAuf || alle.slice(n).some(function (e) { return e.contains(document.activeElement); })) { karte.phAuf = true; reihe.classList.add('auf'); k.className = ''; k.textContent = 'Weniger'; k.title = 'Nur eine Zeile zeigen'; k.removeAttribute('aria-label'); k.setAttribute('aria-expanded', 'true'); plus.hidden = alle.length < 2; return; }
    reihe.classList.toggle('lang', summe > platz);
    var weg = alle.slice(n), stufe = Math.min.apply(null, weg.map(function (e) { return e.phStufe; }));
    weg.forEach(function (e) { e.hidden = true; }); plus.hidden = !weg.length;
    k.textContent = '+' + weg.length; k.className = ['err', 'warn'][stufe] || ''; k.setAttribute('aria-expanded', 'false');
    k.title = weg.map(function (e) { return e.textContent.trim(); }).join('\n'); k.setAttribute('aria-label', weg.length + ' weitere zeigen');
  }
  var breite = window.ResizeObserver ? new ResizeObserver(function (alle) { alle.forEach(function (e) { if (e.target.phBreite !== e.target.clientWidth) platzieren(e.target); }); }) : null;

  function kachelWeg(karte, was) { var k = karte.querySelector('.pk-raster [data-pk-kachel="' + was + '"]'); if (k) { k.remove(); platzieren(karte); } }
  /** Icon setzen. titel = kurzer Satz für Hinweis und Vorleseprogramme, beginnt mit dem, was es tut; o = {href, klasse, zeichen (✓ ? ✕ !), neben: kleiner Knopf rechts daran}. */
  function kachel(karte, was, symbol, titel, o) {
    o = o || {};
    var gruppe = karte.querySelector('.pk-raster').children[GRUPPEN.findIndex(function (g) { return g[1].indexOf(was) >= 0; })], rang = GRUPPEN.reduce(function (a, g) { return a.concat(g[1]); }, []);
    var k = el(o.href ? 'a' : 'button', 'pk-k' + (o.klasse ? ' ' + o.klasse : '')), platz = k;
    if (o.href) k.href = o.href; else k.type = 'button';
    k.title = titel; k.setAttribute('aria-label', titel); k.appendChild(P.symbol(symbol));
    if (o.zeichen) { var m = el('i', '', o.zeichen); m.setAttribute('aria-hidden', 'true'); k.appendChild(m); }
    if (o.neben) { platz = el('span', 'pk-k-paar'); platz.appendChild(k); platz.appendChild(o.neben); }
    platz.setAttribute('data-pk-kachel', was);
    var alt = gruppe.querySelector(':scope > [data-pk-kachel="' + was + '"]');
    if (alt) { var fokus = alt.contains(document.activeElement); alt.replaceWith(platz); if (fokus) k.focus({ preventScroll: true }); }
    else gruppe.insertBefore(platz, Array.prototype.filter.call(gruppe.children, function (e) { return rang.indexOf(e.getAttribute('data-pk-kachel')) > rang.indexOf(was); })[0] || null);
    platzieren(karte);
    return k;
  }
  /** Aufklappfeld direkt unter die Icons, vor die Zeile mit dem Offenen. */
  function feldRein(box, feld) { box.insertBefore(feld, box.querySelector(':scope > .pk-reihe')); }
  /**
   * Stift: ein Klick zum Eintrag im Verzeichnis, gleich bei den änderbaren Feldern (nur mit dem Recht darauf; die Kennung nennt der Server, nie steht der Patient in der Adresse).
   * Dort führt „Zurück“ hierher ([data-ph-rueck]). Steht der Patient noch nicht im Verzeichnis, nimmt ihn derselbe Stift mit Name, Geburtsdatum und Patientennummer auf.
   */
  function stiftTeil(karte, k, stand, box) {
    var v = stand.verzeichnis, titel = 'Patientendaten ändern (Verzeichnis)';
    var merken = function (link) {
      var app = document.querySelector('.menu-app[data-modul="' + k.von + '"] span') || document.querySelector('.menu-app[data-modul="' + k.von + '"]');
      try { sessionStorage.setItem('ph-rueck', JSON.stringify({ rid: (/[?&]id=(\d+)/.exec(link) || [])[1] || '', weg: location.pathname + location.search, name: app ? app.textContent.trim() : '', zeit: Date.now() })); } catch (e) { /* dann ohne Rückweg */ }
    };
    if (v && v.link) { var a = kachel(karte, 'aendern', 'bearbeiten', titel, { href: v.link + '#vz-haupt', klasse: 'pk-stift' }); a.addEventListener('click', function () { merken(v.link); }); return; }
    if (v || !stand.aufnehmen) return;
    var b = kachel(karte, 'aendern', 'bearbeiten', titel + ': steht dort noch nicht', { klasse: 'pk-stift', zeichen: '+' }), feld = el('div', 'pk-feld pk-aufnehmen'), los = knopf('primary mit-icon', 'plus', 'Aufnehmen'), melden = el('p', 'pk-stand'); feld.hidden = true;
    melden.setAttribute('role', 'status'); feld.appendChild(el('span', '', 'Dieser Patient steht noch nicht im Verzeichnis.')); feld.appendChild(los); feld.appendChild(melden);
    los.addEventListener('click', function () {
      los.disabled = true; melden.textContent = '';
      schicken('/patienten/karte', { modul: k.von, csrf: k.marke, patient: k.wer, aktion: 'anlegen' }, '', false).then(function (j) {
        if (j.link && !j.achtung) { merken(j.link); location.href = j.link + '#vz-haupt'; return; }
        los.disabled = false; melden.className = 'pk-stand schlecht'; melden.textContent = j.meldung || 'Das Aufnehmen war nicht möglich.';
        if (j.link) { var hin = el('a', 'ziel', 'Eintrag ansehen'); hin.href = j.link; hin.addEventListener('click', function () { merken(j.link); }); melden.append(' ', hin); }
      }, function (f) { los.disabled = false; melden.className = 'pk-stand schlecht'; melden.textContent = f.message; });
    });
    klappen(karte, b, feld, box); feldRein(box, feld);
  }

  function winkel() { return P.symbol('weiter', 'ico pk-winkel'); }
  function rund(symbol, titel) { var b = el('button', 'ib'); b.type = 'button'; b.title = titel; b.setAttribute('aria-label', titel); b.appendChild(P.symbol(symbol)); return b; }
  /** Wählen; danach „ph-angerufen“ an der Karte (Dokumente vermerkt das Telefonat am Dokument). */
  function waehlen(karte, nummer, k) { P.anrufen(nummer, k, true).then(function (ok) { if (ok) karte.dispatchEvent(new CustomEvent('ph-angerufen', { bubbles: true })); }); }
  function anrufTeil(karte, x, box) {
    var ruf = x.j.anrufen, viele = ruf.length > 1, wunsch = '', wahl = null;
    var haupt = kachel(karte, 'anrufen', 'telefon', viele ? 'Anrufen: ' + ruf.length + ' Nummern' : 'Anrufen: ' + ruf[0].anzeige + (ruf[0].art ? ' (' + ruf[0].art + ')' : ''));
    // An diesem Platz ist noch kein Telefon gewählt: zuerst hier eines antippen, dann wählt es gleich.
    var los = function (nummer, k) { if (!wahl) { waehlen(karte, nummer, k); return; } wunsch = nummer; if (wahl.hidden) zeigen(karte, box, wahl, true); };
    if (!viele) haupt.addEventListener('click', function () { if (wahl && !wahl.hidden) zeigen(karte, box, wahl, false); else los(ruf[0].nummer, haupt); });
    else {
      var feld = el('div', 'pk-feld pk-nummern'); feld.hidden = true;
      ruf.forEach(function (r) {
        var b = knopf('secondary mit-icon', 'telefon', r.heim ? r.art + ' anrufen · ' + r.anzeige : r.anzeige + (r.art ? ' · ' + r.art : ''));
        b.addEventListener('click', function () { los(r.nummer, b); });
        feld.appendChild(b);
      });
      klappen(karte, haupt, feld, box); feldRein(box, feld);
    }
    if (!x.j.telefone) return;
    wahl = el('div', 'pk-feld pk-nummern'); wahl.hidden = true;
    var stand = el('p', 'pk-stand'); stand.setAttribute('role', 'status');
    wahl.appendChild(el('strong', '', x.j.telefone.length ? 'Mit welchem Telefon?' : 'Im Modul Telefon ist noch kein Telefon eingerichtet.'));
    if (!x.j.telefone.length) {
      var ein = String(x.j.telefone_link || '');
      if (ein.indexOf(x.m.pfad + '/') === 0) { var hin = el('a', 'ziel', 'Telefon einrichten'); hin.href = ein; wahl.appendChild(hin); } else wahl.appendChild(el('span', 'ziel-fragen', 'Bitte den Admin fragen.'));
    }
    x.j.telefone.forEach(function (t) {
      var b = knopf('secondary mit-icon', 'telefon', t.name);
      b.addEventListener('click', function () {
        b.disabled = true;
        schicken(x.m.pfad + '/patient-karte', { aktion: 'telefon', patient: x.wer, telefon: t.nummer }, x.m.csrf, false).then(function () {
          delete x.j.telefone; if (!wahl.hidden) zeigen(karte, box, wahl, false); wahl.remove(); wahl = null; waehlen(karte, wunsch, haupt);
        }, function (f) { b.disabled = false; stand.className = 'pk-stand schlecht'; stand.textContent = f.message; });
      });
      wahl.appendChild(b);
    });
    wahl.appendChild(stand); feldRein(box, wahl);
    if (!viele) { wahl.id = 'pk-feld-' + (++laufend); haupt.setAttribute('data-pk-klappe', wahl.id); haupt.setAttribute('aria-expanded', 'false'); }
    escZu(karte, haupt, wahl, box);
  }
  /**
   * Fehlt zum Anrufen oder für SMS etwas, bleibt die Kachel grau stehen und führt dorthin, wo es einzutragen ist. Das Modul nennt den Grund nur mit dem jeweiligen
   * Recht: ohne = {anrufen: 'nummer', sms: 'handy' | 'verbindung', wem}. Zum Eintragen braucht es das Recht auf das Verzeichnis, zum Einrichten den Admin; sonst entfällt sie.
   */
  function fehltTeil(karte, k, stand, ohne) {
    if (!ohne || typeof ohne !== 'object') return;
    var hat = function (was) { return k.ohne.indexOf(was) < 0; }, v = stand.verzeichnis;
    var grau = function (was, ziel, titel) { if (ziel) kachel(karte, was, was === 'sms' ? 'sms' : 'telefon', titel, { href: ziel, klasse: 'pk-fehlt' }); };
    if (hat('anrufen') && ohne.anrufen === 'nummer') grau('anrufen', v && v.link + '#vz-handy', 'Anrufen: Nummer eintragen');
    if (hat('sms') && ohne.sms === 'handy') grau('sms', v && v.link + (ohne.wem ? '#fremd' : '#vz-handy'), ohne.wem ? 'Keine SMS: Handynummer gehört ' + ohne.wem : 'SMS schreiben: Handynummer eintragen');
    if (hat('sms') && ohne.sms === 'verbindung' && P.weg) grau('sms', P.weg('Einrichtung → Verbindungen → SMS'), 'SMS schreiben: SMS einrichten');
  }
  /** Ein Feld in der Karte zeigen oder zuklappen; immer nur eines offen. */
  function zeigen(karte, box, feld, auf) {
    Array.prototype.forEach.call(box.querySelectorAll('.pk-feld'), function (f) { f.hidden = f !== feld || !auf; });
    Array.prototype.forEach.call(karte.querySelectorAll('[data-pk-klappe]'), function (b) { b.setAttribute('aria-expanded', b.getAttribute('data-pk-klappe') === feld.id && auf ? 'true' : 'false'); });
  }
  /** Steht der Cursor gerade in einem Eingabefeld (z. B. einer angefangenen SMS), nimmt ihn keine späte Antwort weg. */
  function schreibt() { var a = document.activeElement; return !!(a && a.matches && a.matches('input, textarea, select')); }
  /** Esc im offenen Feld oder auf seiner Kachel schließt es. Steht darin eine Rückfrage („Wirklich widerrufen?“), schließt Esc zuerst nur diese. */
  function escZu(karte, k, feld, box) {
    [feld, k].forEach(function (ort) {
      ort.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape' || e.defaultPrevented || feld.hidden || !feld.isConnected) return;
        e.preventDefault(); e.stopPropagation();
        if (e.target.closest && e.target.closest('.loeschen-frage')) return;
        zeigen(karte, box, feld, false); k.focus();
      });
    });
  }
  function klappen(karte, k, feld, box, fokus) {
    if (!feld.id) feld.id = 'pk-feld-' + (++laufend);
    k.setAttribute('data-pk-klappe', feld.id); k.setAttribute('aria-controls', feld.id); k.setAttribute('aria-expanded', 'false');
    k.addEventListener('click', function () { var auf = feld.hidden; zeigen(karte, box, feld, auf); if (auf && fokus) fokus.focus(); });
    escZu(karte, k, feld, box);
  }
  // Angefangene SMS je Patient, nur im Speicher der Seite: übersteht Neuzeichnen und Patientenwechsel. Die Kennung der Sendung bleibt, bis die SMS
  // sicher verschickt ist – der Server schickt dieselbe SMS mit derselben Kennung kein zweites Mal.
  var entwuerfe = {};
  function sendung() { var b = new Uint8Array(16); crypto.getRandomValues(b); return Array.prototype.map.call(b, function (z) { return ('0' + z.toString(16)).slice(-2); }).join(''); }
  function smsTeil(karte, k, modul, sms, box) {
    var schluessel = JSON.stringify(k.wer), e = entwuerfe[schluessel] = entwuerfe[schluessel] || { text: '', vorlage: '', kennung: sendung() };
    var oeffnen = kachel(karte, 'sms', 'sms', 'SMS schreiben an ' + sms.anzeige);
    var form = el('form', 'pk-feld pk-sms'); form.hidden = true; form.noValidate = true; form.setAttribute('data-nicht-merken', '1');
    var kopf = el('div', 'pk-sms-kopf'); kopf.appendChild(el('strong', '', 'SMS an ' + sms.anzeige));
    if (sms.aendern) { var a = el('a', '', 'Texte ändern'); a.href = sms.aendern; kopf.appendChild(a); }
    form.appendChild(kopf);
    var feld = el('textarea'); feld.name = 'text'; feld.rows = 3; feld.maxLength = sms.max || 320; feld.setAttribute('aria-label', 'Text der SMS'); feld.placeholder = 'Text antippen oder schreiben'; feld.value = e.text;
    var zahl = el('small', 'muted pk-sms-zahl'), zaehlen, fuss = el('div', 'pk-sms-fuss'), senden = knopf('primary mit-icon', 'senden', 'Senden'), stand = el('p', 'pk-stand');
    senden.type = 'submit'; stand.setAttribute('role', 'status');
    var chips = el('div', 'vg-chips');
    var neu = function () { e.text = feld.value; senden.disabled = !feld.value.trim(); zaehlen(); if (e.text !== e.vorlage) Array.prototype.forEach.call(chips.querySelectorAll('.on'), function (c) { c.classList.remove('on'); }); };
    (sms.texte || []).forEach(function (t) {
      var c = el('button', 'vg-chip' + (e.vorlage && e.vorlage === t.text && e.text === t.text ? ' on' : ''), t.titel); c.type = 'button'; c.title = t.text;
      c.addEventListener('click', function () {
        stand.textContent = '';
        // Selbst Geschriebenes bleibt: Der Text kommt an die Schreibstelle. Nur ein unveränderter fertiger Text wird ersetzt.
        if (feld.value.trim() && feld.value !== e.vorlage) {
          var von = feld.selectionStart, bis = feld.selectionEnd, davor = feld.value.slice(0, von), danach = feld.value.slice(bis);
          var dazu = (davor && !/\s$/.test(davor) ? ' ' : '') + t.text + (danach && !/^\s/.test(danach) ? ' ' : '');
          if (davor.length + dazu.length + danach.length > feld.maxLength) { stand.className = 'pk-stand schlecht'; stand.textContent = 'Dafür ist kein Platz mehr (höchstens ' + feld.maxLength + ' Zeichen).'; return; }
          feld.setRangeText(dazu, von, bis, 'end'); neu();
        } else { feld.value = e.vorlage = t.text; neu(); c.classList.add('on'); }
        feld.focus();
      });
      chips.appendChild(c);
    });
    if (chips.children.length) form.appendChild(chips);
    form.appendChild(feld);
    // Die Nummer hat auch eine Auskunftsperson: steht vor dem Senden da (frage: hat der Patient ihr die Auskunft entzogen, dazu eine Rückfrage, smsFrage)
    if (sms.hinweis) { var wem = el('div', 'ph-fremd' + (sms.frage ? ' stark' : '')); wem.setAttribute('role', 'note'); wem.appendChild(P.symbol(sms.frage ? 'warnung' : 'info')); wem.appendChild(el('p', '', sms.hinweis)); form.appendChild(wem); }
    if (sms.frage) senden.setAttribute('data-sms-frage', sms.frage);
    fuss.appendChild(senden); fuss.appendChild(zahl); form.appendChild(fuss); form.appendChild(stand);
    zaehlen = P.smsZeile(feld, zahl); senden.disabled = !feld.value.trim();
    feld.addEventListener('input', neu);
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      if (!feld.value.trim() || senden.disabled) return;
      var text = feld.value;
      senden.disabled = feld.readOnly = true; stand.className = 'pk-stand'; stand.textContent = 'Wird gesendet …';
      schicken(modul.pfad + '/patient-karte', { aktion: 'sms', patient: k.wer, an: sms.kennung, text: text, sendung: e.kennung, fremd: sms.fremd || '' }, modul.csrf, false).then(function (j) {
        entwuerfe[schluessel] = e = { text: '', vorlage: '', kennung: sendung() };
        feld.readOnly = false; stand.className = 'pk-stand gut'; stand.textContent = j.meldung || 'SMS wird verschickt.';
        feld.value = ''; neu();
        // „Rückgängig“: Der Server hält die SMS so lange zurück; danach steht der Text wieder im Feld.
        var r = j.rueckgaengig, altZeile = form.querySelector('.rueck'); if (altZeile) altZeile.remove();
        if (r && r.aktion) {
          var zeile = el('div', 'rueck'), zurueck = knopf('secondary mit-icon', 'zurueck', 'Rückgängig');
          zeile.appendChild(el('span', '', stand.textContent)); zeile.appendChild(zurueck); form.appendChild(zeile); stand.textContent = '';
          P.rueckZeit(zurueck, r.sekunden, function () { zeile.remove(); stand.textContent = 'SMS wird verschickt.'; });
          zurueck.addEventListener('click', function () {
            zurueck.disabled = true;
            schicken(modul.pfad + '/patient-karte', { aktion: r.aktion, patient: k.wer, kennung: r.kennung }, modul.csrf, false).then(function (z) {
              zeile.remove(); stand.className = 'pk-stand gut'; stand.textContent = z.meldung || 'Zurückgenommen: Es wurde nichts verschickt.';
              if (!feld.value.trim()) { feld.value = text; neu(); feld.focus(); }
            }, function (f) { zeile.remove(); stand.className = 'pk-stand schlecht'; stand.textContent = f.message; });
          });
          zurueck.focus({ preventScroll: true });
        }
      }, function (f) {
        feld.readOnly = false; senden.disabled = false;
        var t = f.unklar ? 'Unklar, ob die SMS verschickt wurde. „Senden“ noch einmal drücken – sie geht nur einmal hinaus.' : f.message;
        stand.className = 'pk-stand schlecht'; stand.textContent = t;
        if (!form.isConnected) P.meldung('SMS an ' + sms.anzeige + ': ' + t, false);
      });
    });
    klappen(karte, oeffnen, form, box, feld); feldRein(box, form);
  }
  /**
   * „Merkblatt geben“ (Modul Dokumente, Feld merkblaetter): eigene Merkblätter der Praxis, die Favoriten der Person zuerst; je Blatt ein Klick für Drucken,
   * E-Mail, SMS oder QR-Code (beides nur mit öffentlichem Link). Fehlt ein Weg, sagt eine Zeile, warum.
   */
  function merkblattTeil(karte, k, modul, mb, box) {
    var b = kachel(karte, 'merkblatt', 'dokument', 'Merkblatt geben'), feld = el('div', 'pk-feld pk-merk'); feld.hidden = true;
    var kopf = el('div', 'pk-sms-kopf'); kopf.appendChild(el('strong', '', 'Merkblatt geben'));
    if (String(mb.alle || '').indexOf(modul.pfad + '/') === 0) { var a = el('a', '', 'Alle Merkblätter'); a.href = mb.alle; kopf.appendChild(a); }
    feld.appendChild(kopf);
    var liste = el('ul', 'pk-merkliste'), stand = el('p', 'pk-stand'), suche = null; stand.setAttribute('role', 'status');
    if (mb.liste.length > 5) {
      suche = el('input'); suche.type = 'search'; suche.placeholder = 'Merkblatt suchen'; suche.setAttribute('aria-label', 'Merkblatt suchen');
      suche.addEventListener('input', function () {
        var w = suche.value.toLowerCase().split(/\s+/).filter(Boolean);
        Array.prototype.forEach.call(liste.children, function (li) { li.hidden = !w.every(function (x) { return li.getAttribute('data-suche').indexOf(x) >= 0; }); });
      });
      feld.appendChild(suche);
    }
    var geben = function (m, weg, knopf0, gefragt) {
      if (knopf0.disabled) return;
      knopf0.disabled = true; stand.className = 'pk-stand'; stand.textContent = weg === 'druck' || weg === 'bon' ? 'Wird gedruckt …' : 'Wird verschickt …';
      var alt = feld.querySelector('.rueck'); if (alt) alt.remove();
      schicken(modul.pfad + '/patient-karte', { aktion: 'merkblatt', patient: k.wer, merkblatt: m.id, weg: weg, gefragt: gefragt }, modul.csrf, false).then(function (j) {
        knopf0.disabled = false; stand.className = 'pk-stand gut'; stand.textContent = j.meldung || 'Erledigt.';
        var r = j.rueckgaengig;
        if (!r || !r.aktion) return;
        var zeile = el('div', 'rueck'), zurueck = knopf('secondary mit-icon', 'zurueck', 'Rückgängig'), text = stand.textContent;
        zeile.appendChild(el('span', '', text)); zeile.appendChild(zurueck); feld.appendChild(zeile); stand.textContent = '';
        P.rueckZeit(zurueck, r.sekunden, function () { zeile.remove(); stand.textContent = text; });
        zurueck.addEventListener('click', function () {
          zurueck.disabled = true;
          schicken(modul.pfad + '/patient-karte', { aktion: r.aktion, patient: k.wer, kennung: r.kennung }, modul.csrf, false).then(function (z) {
            zeile.remove(); stand.className = 'pk-stand gut'; stand.textContent = z.meldung || 'Zurückgenommen: Es wurde nichts verschickt.';
          }, function (f) { zeile.remove(); stand.className = 'pk-stand schlecht'; stand.textContent = f.message; });
        });
        zurueck.focus({ preventScroll: true });
      }, function (f) {
        var t = f.unklar && weg !== 'druck' && weg !== 'bon' ? 'Unklar, ob es verschickt wurde. Bitte gleich noch einmal drücken – es geht nur einmal hinaus.' : f.message;
        knopf0.disabled = false; stand.className = 'pk-stand schlecht'; stand.textContent = t;
        if (!feld.isConnected) P.meldung('Merkblatt: ' + t, false);
      });
    };
    mb.liste.forEach(function (m) {
      var li = el('li'), name = el('a', 'pk-merkname', m.name); li.setAttribute('data-suche', (m.name + ' ' + m.suche).toLowerCase());
      if (String(m.pdf || '').indexOf(modul.pfad + '/') === 0) { name.href = m.pdf; name.target = '_blank'; name.rel = 'noopener'; name.title = 'Ansehen'; }
      if (m.stern) name.insertBefore(P.symbol('stern-voll'), name.firstChild);
      li.appendChild(name);
      var weg = function (art, symbol, wort, w) {
        var x = knopf('secondary small mit-icon', symbol, wort); x.title = w && w.an ? wort + ' an ' + w.an : (w && w.am ? wort + ' ' + w.am : wort); x.setAttribute('aria-label', x.title + ': ' + m.name);
        if (w && w.frage) x.setAttribute('data-frage', w.frage);
        x.addEventListener('click', function () { geben(m, art, x, !!(w && w.frage)); });
        li.appendChild(x);
      };
      if (mb.druck) weg('druck', 'drucken', 'Drucken', { am: mb.druck_am });
      if (mb.mail && mb.mail.an) weg('mail', 'mail', 'E-Mail', mb.mail);
      if (m.link && mb.sms && mb.sms.an) weg('sms', 'sms', 'SMS', mb.sms);
      if (typeof m.qr === 'string') {                                                          // Code zum Scannen am Bildschirm; ohne Adresse im Internet ausgegraut
        var qr = knopf('secondary small mit-icon', 'qr', 'QR-Code'), da = m.qr.indexOf(modul.pfad + '/') === 0;
        qr.disabled = !da; qr.title = da ? 'QR-Code zeigen' : 'Dafür braucht das Merkblatt einen Link'; qr.setAttribute('aria-label', qr.title + ': ' + m.name);
        if (da) qr.addEventListener('click', function () {
          var alt = li.querySelector('.pk-merkqr'); qr.setAttribute('aria-expanded', alt ? 'false' : 'true');
          if (alt) { alt.remove(); return; }
          var f = el('div', 'pk-merkqr'), bild = el('img'), t = el('div'); bild.src = m.qr; bild.alt = 'QR-Code zu ' + m.name; bild.width = 220; bild.height = 220;
          t.appendChild(el('p', 'muted', 'Mit der Kamera des Handys scannen.')); f.appendChild(bild); f.appendChild(t);
          if (mb.bon) { var d = knopf('secondary small mit-icon', 'drucken', 'Auf Bon drucken'); if (mb.bon_am) d.title = 'Auf Bon drucken ' + mb.bon_am; d.addEventListener('click', function () { geben(m, 'bon', d, false); }); t.appendChild(d); }
          li.appendChild(f);
        });
        li.appendChild(qr);
      }
      liste.appendChild(li);
    });
    feld.appendChild(liste);
    var ohne = [mb.druck ? '' : 'Drucken: Es ist kein Bürodrucker zugeordnet.', mb.mail && mb.mail.grund ? 'E-Mail: ' + mb.mail.grund : '', mb.sms && mb.sms.grund && mb.liste.some(function (m) { return m.link; }) ? 'SMS: ' + mb.sms.grund : '', mb.liste.some(function (m) { return m.qr === ''; }) ? 'QR-Code: nur bei Merkblättern mit Link.' : ''].filter(Boolean).join(' ');
    if (ohne) feld.appendChild(el('p', 'muted pk-merkohne', ohne));
    feld.appendChild(stand);
    klappen(karte, b, feld, box, suche); feldRein(box, feld);
  }
  /** Der Patient möchte keine SMS: vor dem Senden kurz nachfragen, gesperrt wird nichts. */
  function smsFrage(karte, stand) {
    var b = karte.querySelector('.pk-sms button[type="submit"]'), v = stand.verzeichnis;
    if (!b) return;
    if (v && v.sms && v.sms.stufe === 'err') b.setAttribute('data-frage', 'Patient möchte keine SMS. Trotzdem senden?');
    else if (b.hasAttribute('data-sms-frage')) b.setAttribute('data-frage', b.getAttribute('data-sms-frage'));
    else b.removeAttribute('data-frage');
  }
  /** Der Name mit der Versicherung daneben in einer Zeile. */
  function namenszeile(karte) {
    var text = karte.querySelector('.pk-text'), z = text && text.querySelector(':scope > .pk-namezeile'), name = text && text.querySelector(':scope > .pk-name, :scope > strong');
    if (!z && name) { z = el('div', 'pk-namezeile'); text.insertBefore(z, name); z.appendChild(name); }
    return z;
  }
  /**
   * Versicherung: Die ganze Leiste trägt ihre Farbe (Privat blau, HZV orange, Gesetzlich grün), das Wort steht klein hinter dem Namen. Ist sie noch nicht bekannt, bleibt die
   * Leiste weiß, und vor dem Namen steht „?“. Ein Klick auf Wort oder „?“ zeigt die Wahl, geändert wird nur nach einer Rückfrage.
   */
  function versicherungTeil(karte, k, stand, box, fokus) {
    var v = stand.verzeichnis, was = karte.phKarte, zeile = namenszeile(karte), arten = { gesetzlich: 'Gesetzlich', hzv: 'HZV', privat: 'Privat' };
    Array.prototype.forEach.call(karte.querySelectorAll('.pk-vers, .pk-versicherung, .pk-lage'), function (e) { e.remove(); });
    Object.keys(arten).forEach(function (a) { karte.classList.toggle('v-' + a, !!v && v.versicherung === a); });
    if (!v || !('versicherung' in v) || !zeile) return;
    var art = arten[v.versicherung] || '', b = el('button', 'pk-vers' + (art ? '' : ' q'), art || '?'), feld = el('div', 'pk-feld pk-versicherung'), melden = el('p', 'pk-stand schlecht');
    b.type = 'button'; b.title = 'Versicherung: ' + (art || 'noch nicht bekannt') + '. Ändern'; b.setAttribute('aria-label', b.title);
    feld.hidden = true; melden.setAttribute('role', 'status'); feld.appendChild(el('strong', '', 'Versicherung'));
    ['gesetzlich', 'hzv', 'privat'].forEach(function (wert) {
      var w = el('button', 'secondary', arten[wert]); w.type = 'button';
      if (v.versicherung === wert) { w.disabled = true; w.setAttribute('aria-pressed', 'true'); } else w.setAttribute('data-frage', 'Auf „' + arten[wert] + '“ ändern?');
      w.addEventListener('click', function () {
        w.disabled = true;
        schicken('/patienten/karte', { modul: k.von, csrf: k.marke, rid: k.rid, patient: k.wer, aktion: 'versicherung', wert: wert }, '', false).then(function (j) {
          if ('verzeichnis' in j) stand.verzeichnis = j.verzeichnis;
          if (!karte.isConnected || karte.phKarte !== was || !box.isConnected) return;
          // „Rechnungsversand“ und „Abrechnung über PVS“ hängen an der Versicherung
          if (k.ohne.indexOf('einwilligung') < 0) einwilligungTeil(karte, k, stand, box);
          versicherungTeil(karte, k, stand, box, true); P.meldung(j.meldung || 'Geändert.', true);
        }, function (f) { w.disabled = false; melden.textContent = f.message; });
      });
      feld.appendChild(w);
    });
    feld.appendChild(melden); feldRein(box, feld); klappen(karte, b, feld, box); if (art) zeile.appendChild(b); else zeile.insertBefore(b, zeile.firstChild);
    // verstorben, HZV nur in Vertretung oder nur „zuletzt bestätigt“
    (v.lage || []).forEach(function (x) { var m = el('span', 'tag pk-lage ' + x.stufe, x.kurz); m.title = x.text; zeile.appendChild(m); });
    if (fokus && !schreibt()) b.focus({ preventScroll: true });
  }
  /**
   * „Daten prüfen“: schickt die Seite „Stimmen Ihre Daten?“ an ein Tablet oder Unterschriftenpad (Feld „pruefen“ der Module). Ein Klick nimmt das Gerät
   * dieses PCs, sonst das zuletzt gewählte, sonst das einzige; ▾ zeigt alle. Solange etwas läuft, fragt die Karte leise nach; geänderte Angaben
   * erscheinen als „Bisher | Neu“.
   */
  var MERKER = 'ph-pruefgeraet', TAKT = 4000;
  function pruefTeil(karte, k, stand, box) {
    var was = karte.phKarte, ziele = [], lauf = null, ende = null;
    var gilt = function () { return karte.isConnected && karte.phKarte === was && box.isConnected; };
    clearTimeout(karte.phPruefUhr);
    Array.prototype.forEach.call(karte.querySelectorAll('.pk-geraete, .pk-vergleich'), function (e) { e.remove(); }); inZeile(karte, 'pruefen', []);
    stand.module.forEach(function (x) {
      var p = x.j.pruefen; if (!p) return;
      (p.ziele || []).forEach(function (z) { ziele.push({ x: x, id: z.id, name: z.name, bereit: z.bereit !== false, hinweis: z.hinweis || 'gerade nicht bereit' }); });
      if (p.laeuft && !lauf) lauf = { x: x, l: p.laeuft };
      if (p.ende && (!ende || p.ende.zeit > ende.zeit)) ende = p.ende;
      if (p.vergleich && (p.vergleich.zeilen || []).length) vergleichen(x, p.vergleich);
    });
    // Zuletzt ohne Antwort beendet (am Gerät abgebrochen, Zeit abgelaufen …): kurz sagen, bis neu gefragt wird oder „geprüft“ dasteht
    if (ende && !lauf && ende.zeit > (((stand.verzeichnis || {}).geprueft || {}).zeit || 0)) { var schluss = el('li', 'pk-ende'), satz = el('span', 'pk-stand schlecht', ende.text); satz.setAttribute('role', 'status'); schluss.appendChild(satz); inZeile(karte, 'pruefen', [[schluss, -1]]); }
    /** Schritt am Modul; danach steht dessen neuer Stand in der Karte, dazu der frische Stand des Verzeichnisses. */
    function schritt(x, daten, dann) {
      daten.patient = k.wer;
      return schicken(x.m.pfad + '/patient-karte', daten, x.m.csrf, false).then(function (j) {
        if ('pruefen' in j) x.j.pruefen = j.pruefen;
        if (dann) dann(j);
        return neu();
      });
    }
    function neu(nurNeues) {
      var vorher = JSON.stringify(stand.verzeichnis || null);
      return schicken('/patienten/karte', { modul: k.von, csrf: k.marke, rid: k.rid, patient: k.wer }, '', true).then(function (b) { stand.verzeichnis = b.verzeichnis || null; }, function () {}).then(function () {
        if (!gilt() || nurNeues && JSON.stringify(stand.verzeichnis) === vorher) return;
        // Eine offene Abfrage oder eine begonnene Rückfrage bleibt stehen; sie zeigt den neuen Stand beim nächsten Öffnen der Karte.
        if (box.querySelector('.pk-versicherung:not([hidden])')) { pruefTeil(karte, k, stand, box); return; }
        if (k.ohne.indexOf('einwilligung') < 0 && !box.querySelector('.pk-frage:not([hidden])')) einwilligungTeil(karte, k, stand, box);
        versicherungTeil(karte, k, stand, box);
        if (!box.querySelector('.pk-t2med.rueck')) t2medTeil(karte, k, stand, box);          // eben geprüft: Eine neue Handynummer wird gleich gefragt
        pruefTeil(karte, k, stand, box);
      });
    }
    /** Das Verzeichnis trägt Meldungen der Module einen Augenblick später ein: bis zu viermal nachsehen, bis sich etwas ändert. */
    function nachsehen(vorher) {
      var noch = 4;
      (function sehen() {
        if (!gilt() || stand.module.some(function (x) { return x.j.pruefen && x.j.pruefen.laeuft; }) || JSON.stringify(stand.verzeichnis) !== vorher || !noch--) return;
        clearTimeout(karte.phPruefUhr); karte.phPruefUhr = setTimeout(function () { neu(true).then(sehen); }, 1500);
      })();
    }
    function vergleichen(x, v) {
      var t = el('div', 'pk-vergleich'), tab = el('table'), kopf = el('tr'), rumpf = el('tbody'), fuss = el('div', 'pk-schritte'), melden = el('p', 'pk-stand schlecht');
      t.setAttribute('role', 'group'); t.setAttribute('aria-label', 'Der Patient hat Angaben geändert'); melden.setAttribute('role', 'status');
      tab.appendChild(el('caption', '', 'Vom Patienten geändert'));
      kopf.appendChild(el('td')); ['Bisher', 'Neu'].forEach(function (w) { var th = el('th', '', w); th.scope = 'col'; kopf.appendChild(th); });
      var oben = el('thead'); oben.appendChild(kopf); tab.appendChild(oben); tab.appendChild(rumpf);
      v.zeilen.forEach(function (z) { var tr = el('tr'), th = el('th', '', z.was); th.scope = 'row'; tr.appendChild(th); [['Bisher', '', z.bisher], ['Neu', 'neu', z.neu]].forEach(function (f) { var td = el('td', f[1], f[2] || '–'); td.setAttribute('data-was', f[0]); tr.appendChild(td); }); rumpf.appendChild(tr); });
      [['Übernehmen', 'primary', 'pruefen-uebernehmen'], ['Verwerfen', 'secondary', 'pruefen-verwerfen']].forEach(function (a) {
        var b = el('button', a[1], a[0]); b.type = 'button';
        b.addEventListener('click', function () {
          var alle = fuss.querySelectorAll('button'), sperren = function (an) { Array.prototype.forEach.call(alle, function (n) { n.disabled = an; }); };
          var vorher = JSON.stringify(stand.verzeichnis);
          sperren(true);
          schritt(x, { aktion: a[2], kennung: v.kennung }, function (j) { P.meldung(j.meldung || (a[2] === 'pruefen-verwerfen' ? 'Verworfen: Die bisherigen Angaben bleiben.' : 'Übernommen.'), true); })
            .then(function () { if (a[2] === 'pruefen-uebernehmen') nachsehen(vorher); }, function (f) { sperren(false); melden.textContent = f.message; });
        });
        fuss.appendChild(b);
      });
      t.appendChild(tab); t.appendChild(fuss); t.appendChild(melden); box.appendChild(t);
    }
    var stelle = el('p', 'pk-stand schlecht', ''); stelle.setAttribute('role', 'status');
    if (lauf) {
      var teil = el('li', 'pk-pruef laeuft'), wartet = el('span', 'pk-wartet', lauf.l.fertig ? 'Der Patient ist fertig, seine Antwort wird gespeichert.' : 'Wartet auf den Patienten: ' + lauf.l.wo); wartet.setAttribute('role', 'status'); teil.appendChild(wartet);
      var ab = el('button', 'secondary', 'Abbrechen'); ab.type = 'button';
      ab.addEventListener('click', function () { ab.disabled = true; var vorher = JSON.stringify(stand.verzeichnis); schritt(lauf.x, { aktion: 'pruefen-weg', kennung: lauf.l.kennung }, function (j) { if (j.meldung) P.meldung(j.meldung, true); }).then(function () { nachsehen(vorher); }, function (f) { ab.disabled = false; P.meldung(f.message, false); }); });
      if (!lauf.l.fertig) teil.appendChild(ab);
      inZeile(karte, 'pruefen', [[teil, -1]]); kachel(karte, 'pruefen', 'checkliste', 'Daten prüfen: läuft gerade', { klasse: 'laeuft' }).disabled = true;
      var fragen = function () {
        karte.phPruefUhr = setTimeout(function () {
          if (!gilt()) return;
          if (document.hidden) { fragen(); return; }
          schicken(lauf.x.m.pfad + '/patient-karte', { patient: k.wer, nur: 'pruefen' }, lauf.x.m.csrf, true).then(function (j) {
            if (!gilt() || lauf.x.j.pruefen && lauf.x.j.pruefen.laeuft !== lauf.l) return;   // inzwischen abgebrochen
            var p = j.pruefen || null;
            // Gleicher Auftrag: weiter warten; ändert sich der Text („meldet sich gerade nicht“) oder ist der Patient fertig, zeigt die Karte das.
            if (p && p.laeuft && p.laeuft.kennung === lauf.l.kennung) { if (p.laeuft.wo !== lauf.l.wo || !p.laeuft.fertig !== !lauf.l.fertig) { lauf.x.j.pruefen = p; pruefTeil(karte, k, stand, box); } else fragen(); return; }
            lauf.x.j.pruefen = p;
            var vorher = JSON.stringify(stand.verzeichnis);
            neu().then(function () { nachsehen(vorher); });
          }, function () { if (gilt()) fragen(); });
        }, TAKT);
      };
      fragen();
      return;
    }
    if (!ziele.length) { kachelWeg(karte, 'pruefen'); return; }
    var gemerkt = ''; try { gemerkt = localStorage.getItem(MERKER) || ''; } catch (e) { /* ohne Speicher: Liste zeigen */ }
    var finde = function (id) { return ziele.filter(function (z) { return z.id === id; })[0]; };
    var fest = finde(stand.pruefgeraet), haupt = fest || finde(gemerkt) || (ziele.length === 1 ? ziele[0] : null);
    var g = (stand.verzeichnis || {}).geprueft || {}, mehr = el('button', 'pk-pfeil'); mehr.type = 'button'; mehr.title = 'Anderes Gerät'; mehr.setAttribute('aria-label', 'Daten prüfen: anderes Gerät'); mehr.appendChild(winkel());
    var start = kachel(karte, 'pruefen', 'checkliste', 'Daten prüfen: ' + (haupt ? 'Patient prüft Handynummer und E-Mail, ' + haupt.name : 'Gerät wählen') + (g.marke ? '. ' + g.marke : ''),
      { klasse: g.stufe === 'warn' ? 'faellig' : '', zeichen: g.stufe === 'warn' ? '!' : '', neben: haupt && ziele.length > 1 ? mehr : null });
    var liste = el('div', 'pk-feld pk-geraete'); liste.hidden = true;
    liste.appendChild(el('strong', '', 'An welchem Gerät?'));
    var los = function (z) {
      if (!z.bereit) { stelle.textContent = z.name + ': ' + z.hinweis + '.'; zeigen(karte, box, liste, true); return; }
      stelle.textContent = ''; var vorher = JSON.stringify(stand.verzeichnis);
      start.disabled = mehr.disabled = true;
      schritt(z.x, { aktion: 'pruefen', ziel: z.id }, function (j) {
        try { localStorage.setItem(MERKER, z.id); } catch (e) { /* dann ohne Merken */ }
        if (j.meldung && !(j.pruefen && j.pruefen.laeuft)) P.meldung(j.meldung, true);      // nichts gestartet, z. B. weil der Patient schon fertig war
      }).then(function () { nachsehen(vorher); }, function (f) { if (!gilt()) return; start.disabled = mehr.disabled = false; stelle.textContent = f.message; zeigen(karte, box, liste, true); });
    };
    ziele.forEach(function (z) {
      var b = knopf('secondary mit-icon', z.id.indexOf('pad:') === 0 ? 'unterschrift' : 'bildschirm', z.name);
      if (z === fest) b.appendChild(el('small', 'tag', 'dieser PC'));
      if (!z.bereit) { b.appendChild(el('small', 'tag warn', z.hinweis)); b.classList.add('nicht-bereit'); }
      b.addEventListener('click', function () { los(z); });
      liste.appendChild(b);
    });
    liste.appendChild(stelle); feldRein(box, liste);
    if (!haupt) { klappen(karte, start, liste, box); return; }
    start.addEventListener('click', function () { los(haupt); }); klappen(karte, mehr, liste, box);
  }
  /**
   * Datenschutz kommt aus der Signatur und aus dem Fragebogen: Es gilt die neuere gültige Unterschrift; ein Widerruf (ende) nimmt alle davor zurück, auch die des
   * anderen Moduls. Gilt keine, steht das Jüngste da. Widerrufen wird überall, wo noch eine gültig ist.
   */
  function datenschutz(stand) {
    var alle = stand.module.filter(function (x) { return x.j.datenschutz; }), z = function (x, f) { return x.j.datenschutz[f] || 0; };
    if (!alle.length) return null;
    var ende = Math.max.apply(null, alle.map(function (x) { return z(x, 'ende'); }));
    var gilt = alle.filter(function (x) { return x.j.datenschutz.stufe === 'ok' && (!ende || z(x, 'zeit') > ende); }).sort(function (a, b) { return z(b, 'zeit') - z(a, 'zeit'); });
    var wahl = gilt[0] || alle.slice().sort(function (a, b) { return Math.max(z(b, 'zeit'), z(b, 'ende')) - Math.max(z(a, 'zeit'), z(a, 'ende')) || z(b, 'ende') - z(a, 'ende'); })[0];
    var d = Object.assign({}, wahl.j.datenschutz), weg = alle.filter(function (x) { return x.j.datenschutz.widerrufen; });
    if (!gilt.length) alle.forEach(function (x) { d.anfragen = d.anfragen || x.j.datenschutz.anfragen; });
    d.widerrufen = gilt.length > 0 && weg.length > 0;
    return { d: d, weg: weg };
  }
  /**
   * Abfragen: je Einwilligung eine Kachel (grün ✓, gelb ?, rot ✕) und dazu ein Frageband unter dem Raster, eine Frage nach der anderen. Nach einer Antwort springt es
   * zur nächsten offenen (weiter); neu gezeichnet wird nur dieser Teil (eine angefangene SMS bleibt stehen). fuer = Abfrage, deren Band offen bleiben soll.
   */
  function einwilligungTeil(karte, k, stand, box, fuer, weiter, meldung, rueck) {
    var v = stand.verzeichnis, ds = datenschutz(stand), arten = [], was = karte.phKarte, da = {};
    // Während der Schritt lief, hat jemand schon weitergemacht (SMS, eine andere Abfrage, ein Feld der Seite): Offenes bleibt offen, der Cursor, wo er ist.
    var auf = box.querySelector('.pk-feld:not([hidden])'), hat = document.activeElement, woanders = hat && hat !== document.body && !karte.contains(hat);
    var still = !!fuer && !(auf && auf.classList.contains('pk-frage')); if (fuer && !still && auf.getAttribute('data-pk-frage') !== fuer) { fuer = auf.getAttribute('data-pk-frage'); weiter = false; }
    Array.prototype.forEach.call(box.querySelectorAll('.pk-frage'), function (e) { e.remove(); });
    smsFrage(karte, stand);
    if (v) arten.push({ fuer: 'email', titel: 'Versand per E-Mail', frage: 'Dürfen wir E-Mails schicken?', d: v.mail, art: 'mail', symbol: 'mail' });
    if (v && v.sms) arten.push({ fuer: 'sms', titel: 'Nachrichten per SMS', frage: 'Dürfen wir SMS schicken?', d: v.sms, art: 'mail', symbol: 'sms' });
    if (v && v.erinnerung) arten.push({ fuer: 'erinnerung', titel: 'Erinnerungen', frage: 'Dürfen wir erinnern?', d: v.erinnerung, art: 'mail', symbol: 'kalender' });      // nicht die Glocke: die steht für den Recall
    if (v && v.abrechnung) arten.push({ fuer: 'abrechnung', titel: 'Abrechnung über PVS', frage: 'Abrechnung über PVS erlaubt?', d: v.abrechnung, art: 'mail', symbol: 'euro' });      // nur bei Privatversicherten
    if (ds) arten.push({ fuer: 'datenschutz', titel: 'Datenschutz', frage: 'Datenschutz unterschrieben?', d: ds.d, art: 'datenschutz', symbol: 'schloss' });
    if (v) arten.push({ fuer: 'rechnung', titel: 'Rechnungsversand', frage: 'Wie kommt die Rechnung?', d: v.rechnung, art: 'rechnung', symbol: 'rechnung' });
    GRUPPEN[2][1].forEach(function (n) { if (!arten.some(function (a) { return 'frage-' + a.fuer === n; })) kachelWeg(karte, n); });
    if (!arten.length) return;
    var basis = function (aktion, art) { return function () { return schicken('/patienten/karte', { modul: k.von, csrf: k.marke, rid: k.rid, patient: k.wer, aktion: aktion, fuer: art || '' }, '', false); }; };
    arten.forEach(function (a) {
      var d = a.d, feld = el('div', 'pk-feld pk-frage ' + d.stufe), kopf = el('div', 'pk-frage-kopf'), wie = el('span', 'pk-wie'), s = el('span', 'pk-schritte'), melden = el('p', 'pk-stand');
      feld.hidden = true; feld.setAttribute('role', 'group'); feld.setAttribute('aria-label', a.frage); feld.setAttribute('data-pk-frage', a.fuer); melden.setAttribute('role', 'status');
      var schritt = function (text, symbol, frage, los, springen, klasse) {
        var b = knopf((klasse || 'secondary') + ' mit-icon', symbol, text); if (frage) b.setAttribute('data-frage', frage);
        b.addEventListener('click', function (e) {
          if (e.detail > 1) return;                // Doppelklick: beantwortet nicht gleich die nächste Abfrage mit, die an dieselbe Stelle rückt
          b.disabled = true;
          los().then(function (j) {
            if ('verzeichnis' in j) stand.verzeichnis = j.verzeichnis;
            // Inzwischen ein anderer Patient in dieser Karte: Der Stand ist gemerkt, gezeichnet wird nichts.
            if (karte.isConnected && karte.phKarte === was && box.isConnected) einwilligungTeil(karte, k, stand, box, a.fuer, springen, j.meldung || 'Vermerkt.', j.rueckgaengig);
          }, function (f) { b.disabled = false; melden.className = 'pk-stand schlecht'; melden.textContent = f.message; });
        });
        return b;
      };
      var link = function (text, symbol, ziel, neu) { var l = el('a', 'button secondary mit-icon'); l.href = ziel; if (neu) { l.target = '_blank'; l.rel = 'noopener'; } l.appendChild(P.symbol(symbol)); l.appendChild(el('span', '', text)); s.appendChild(l); };
      kopf.appendChild(P.symbol(a.symbol)); kopf.appendChild(el('strong', '', a.frage));
      wie.appendChild(el('span', 'tag ' + d.stufe, a.art === 'rechnung' ? (d.stand || 'Offen') : (d.stufe === 'ok' ? 'Ja' : (d.stufe === 'err' ? 'Nein' : 'Offen'))));
      if (d.text) wie.appendChild(document.createTextNode(' ' + d.text)); kopf.appendChild(wie);
      var seit = [d.seit ? 'seit ' + d.seit : '', d.quelle, d.wer ? 'vermerkt von ' + d.wer : ''].filter(Boolean).join(' · '); if (seit) kopf.appendChild(el('span', 'pk-seit', seit));
      if (a.art === 'mail') {
        if (d.muendlich) s.appendChild(schritt('Ja, mündlich', 'haken', 'Nur mündlich vermerken?', basis('muendlich', a.fuer), true));
        if (d.papier) s.appendChild(schritt('Liegt unterschrieben vor', 'unterschrift', 'Unterschrift liegt vor?', basis('papier', a.fuer), true));
        if (d.widerrufen) s.appendChild(schritt('Nein', 'schliessen', a.fuer !== 'email' && d.stufe !== 'ok' ? '' : 'Wirklich widerrufen?', basis('widerrufen', a.fuer), true, 'secondary nein'));      // noch nie zugestimmt: ohne Rückfrage
        if (d.anfragen) s.appendChild(schritt('Fragebogen schicken', 'senden', '', basis('anfordern')));
        else if (d.ohne_kontakt) link('Zum Anfragen Kontakt eintragen', 'bearbeiten', d.ohne_kontakt);
        if (d.papier !== undefined && d.zurueck) s.appendChild(schritt('Zurücksetzen', 'zurueck', 'Zurücksetzen?', basis('einw-zurueck', a.fuer)));
      } else if (a.art === 'rechnung') {
        if (d.post) s.appendChild(schritt('Künftig per Post', 'brief', '', basis('rechnung-post'), true));
        if (d.anfragen) s.appendChild(schritt('Fragebogen schicken', 'senden', '', basis('anfordern')));
        if (d.zurueck) s.appendChild(schritt('Rückgängig: ' + d.zurueck, 'zurueck', '', basis('rechnung-zurueck')));
      } else {
        if (d.anfragen) link('Unterschreiben lassen', 'unterschrift', d.anfragen);
        if (d.ansehen) link('Ansehen', 'ansehen', d.ansehen, true);
        if (d.widerrufen) s.appendChild(schritt('Widerrufen', 'schliessen', 'Wirklich widerrufen?', function () {
          return ds.weg.reduce(function (p, x) {
            return p.then(function () { return schicken(x.m.pfad + '/patient-karte', { aktion: 'widerrufen', patient: k.wer }, x.m.csrf, false); }).then(function (j) { if (j.datenschutz) x.j.datenschutz = j.datenschutz; return j; });
          }, Promise.resolve());
        }, true, 'secondary nein'));
      }
      feld.appendChild(melden); feld.appendChild(kopf); if (s.children.length) feld.appendChild(s);
      var fuss = el('div', 'pk-frage-fuss');
      if (v && v.offen) {
        var allem = schritt('Allem zugestimmt', 'haken', '', basis('alles-muendlich'), true, 'primary'), satz = 'Setzt alles Offene auf Ja: E-Mail, SMS, Erinnerungen, Rechnungen und Dokumente per E-Mail.';
        allem.classList.add('pk-allem'); allem.title = satz; feld.appendChild(allem); fuss.appendChild(el('span', 'pk-allem-satz', '„Allem zugestimmt“ s' + satz.slice(1)));
      }
      if (v && v.geprueft) fuss.appendChild(el('span', 'pk-geprueft', v.geprueft.marke || 'Daten nie geprüft'));
      if (v) { var hin = el('a', 'pk-verz', 'Im Verzeichnis ändern'); hin.href = v.link; fuss.appendChild(hin); }
      if (fuss.children.length) feld.appendChild(fuss);
      feldRein(box, feld);
      var kn = kachel(karte, 'frage-' + a.fuer, a.symbol, a.titel + ': ' + d.marke, { klasse: 'pk-abfrage ' + d.stufe, zeichen: d.stufe === 'ok' || d.ja ? '✓' : (d.stufe === 'err' ? '✕' : (d.stufe ? '?' : '')) });
      klappen(karte, kn, feld, box);
      da[a.fuer] = { a: a, feld: feld, kachel: kn, melden: melden, schritt: schritt, offen: d.stufe === 'warn' && !d.ja && s.children.length > 0 };
    });
    if (!fuer || !da[fuer]) return;
    if (still) { P.rueckgaengig(meldung, rueck && rueck.aktion ? function () { basis(rueck.aktion)().then(function (j) { if ('verzeichnis' in j) stand.verzeichnis = j.verzeichnis; if (karte.isConnected && karte.phKarte === was && box.isConnected) einwilligungTeil(karte, k, stand, box, fuer, false, j.meldung || 'Zurückgenommen.'); }, function (f) { P.meldung(f.message, false); }); } : null, rueck ? rueck.sekunden : 0); return; }
    // Zur nächsten offenen Abfrage in der Reihenfolge der Icons, hinten angekommen wieder von vorn
    var ab = arten.map(function (a) { return a.fuer; }).indexOf(fuer), folge = arten.slice(ab + 1).concat(arten.slice(0, ab)).filter(function (a) { return da[a.fuer].offen; });
    var ziel = weiter && !(rueck && rueck.aktion) && !da[fuer].offen && folge.length ? da[folge[0].fuer] : da[fuer], fertig = weiter && !arten.some(function (a) { return a.d.stufe === 'warn' && !a.d.ja; });
    zeigen(karte, box, ziel.feld, true);
    if (meldung) { ziel.melden.className = 'pk-stand gut'; ziel.melden.textContent = (fertig ? 'Alles geklärt. ' : '') + meldung; }
    // „Rückgängig“ gleich nach dem Verschicken: Der Server hält den Fragebogen so lange zurück.
    if (rueck && rueck.aktion) {
      var zurueck = ziel.schritt('Rückgängig', 'zurueck', '', basis(rueck.aktion)), zeile = el('div', 'rueck');
      ziel.feld.insertBefore(zeile, ziel.feld.firstChild); zeile.appendChild(ziel.melden); zeile.appendChild(zurueck);
      P.rueckZeit(zurueck, rueck.sekunden, function () { zurueck.remove(); });
      if (!woanders) zurueck.focus({ preventScroll: true });
    } else if (!woanders) ((ziel !== da[fuer] && ziel.feld.querySelector('.pk-schritte button, .pk-schritte a')) || ziel.kachel).focus({ preventScroll: true });
  }
  /** „Offen für diesen Patienten“: eine Marke je Modul mit Link an die Stelle; hat ein Modul mehrere Vorgänge, klappt „3 Anliegen“ ihre Liste auf. */
  function offenTeil(karte, stand, box) {
    var rang = { err: 0, warn: 1 };
    inZeile(karte, 'offen', stand.module.map(function (x) {
      var zeilen = (x.j.zeilen || []).filter(function (z) { return z && z.text && typeof z.link === 'string' && z.link.indexOf(x.m.pfad + '/') === 0; });
      if (!zeilen.length) return null;
      var anzahl = Math.max(zeilen.length, x.j.anzahl || 0), stufe = Math.min.apply(null, zeilen.map(function (z) { return z.stufe in rang ? rang[z.stufe] : 2; })), klasse = ['err', 'warn', ''][stufe], li = el('li', 'pk-offen'), z = zeilen[0], c;
      if (anzahl === 1) { c = el('a', klasse); c.href = z.link; c.title = z.text + ' – ' + x.m.name; c.appendChild(P.symbol(z.symbol || 'weiter')); c.appendChild(el('span', '', z.kurz || z.text)); }
      else {
        c = el('button', klasse); c.type = 'button'; c.title = zeilen.map(function (y) { return y.text; }).join('\n');
        c.appendChild(P.symbol(z.symbol || 'weiter')); c.appendChild(el('span', '', anzahl + ' ' + (x.j.mehrzahl || 'Vorgänge'))); c.appendChild(winkel());
        var feld = el('ul', 'pk-feld pk-liste'); feld.hidden = true;
        zeilen.forEach(function (y) { var p = el('li'), a = el('a', y.stufe, y.text); a.href = y.link; p.appendChild(a); feld.appendChild(p); });
        if (anzahl > zeilen.length) { var p = el('li'), a = el('a', '', (anzahl - zeilen.length) + ' weitere in ' + x.m.name); a.href = x.m.pfad + '/'; p.appendChild(a); feld.appendChild(p); }
        klappen(karte, c, feld, box); box.appendChild(feld);
      }
      li.appendChild(c);
      return [li, stufe];
    }).filter(Boolean));
  }
  /** Notizzettel des Patienten, gelb: der neueste, weitere als Zahl. Am PC führt ein Klick zur Übersicht, am Handy klappt er den ganzen Text auf. */
  function notizTeil(karte, stand, box) {
    var v = stand.verzeichnis, n = (v && v.notizen) || [];
    if (!n.length) return;
    var a = el(karte.classList.contains('handy') ? 'button' : 'a', 'pk-notiz'), marke = el('li'); a.title = n.map(function (x) { return x.text + ' (' + x.wer + ', ' + x.wann + ')'; }).join('\n');
    if (a.tagName === 'A') a.href = v.uebersicht;
    else {
      var feld = el('ul', 'pk-feld pk-notizen'), li = el('li'), l = el('a', '', 'Übersicht des Patienten'); a.type = 'button'; feld.hidden = true; feld.setAttribute('aria-label', 'Notizen');
      n.forEach(function (x) { var z = el('li'); z.appendChild(el('strong', '', x.text)); z.appendChild(el('span', '', x.wer + ', ' + x.wann)); feld.appendChild(z); });
      if (v.uebersicht) { l.href = v.uebersicht; li.appendChild(l); feld.appendChild(li); }
      box.appendChild(feld); klappen(karte, a, feld, box);
    }
    a.appendChild(P.symbol('notiz')); a.appendChild(el('span', '', n[0].text)); if (n.length > 1) a.appendChild(el('small', '', '+ ' + (n.length - 1)));
    marke.appendChild(a); inZeile(karte, 'notiz', [[marke, 2]]);
  }
  /** Recall-Einträge dieser Karte; Späteres nur in der Übersicht des Patienten. */
  function erinnerungen(k, stand) { return ((stand.verzeichnis && stand.verzeichnis.erinnerungen) || []).filter(function (e) { return k.rid || e.art !== 'spaeter'; }); }
  /**
   * Was im Recall für diesen Patienten steht (nur mit dem Recht darauf; kommt von der Basis, nie von einem Modul): „Grippeimpfung fällig“, „erinnert am 12.12.“,
   * daneben „Erledigt“ mit einem Klick und Rückgängig. Späteres zeigt nur die Übersicht des Patienten.
   */
  function recallTeil(karte, k, stand) {
    var was = karte.phKarte, liste = erinnerungen(k, stand);
    var MAX = k.rid ? 12 : 2, marken = [];
    var los = function (aktion, id, b) {
      if (b) b.disabled = true;
      schicken('/patienten/karte', { modul: k.von, csrf: k.marke, rid: k.rid, patient: k.wer, aktion: aktion, kennung: id }, '', false).then(function (j) {
        zeichnen(j);
        P.rueckgaengig(j.meldung || 'Gespeichert.', j.rueckgaengig ? function () { los('recall-offen', id, null); } : null);
      }, function (f) {
        if (b) b.disabled = false;
        P.meldung(f.message, false, karte);
        // Den Eintrag gibt es vielleicht nicht mehr (anderer PC): den heutigen Stand zeigen
        schicken('/patienten/karte', { modul: k.von, csrf: k.marke, rid: k.rid, patient: k.wer }, '', true).then(zeichnen, function () {});
      });
    };
    // Inzwischen ein anderer Patient in dieser Karte: Der Stand ist gemerkt, gezeichnet wird nichts.
    var zeichnen = function (j) {
      if ('verzeichnis' in j) stand.verzeichnis = j.verzeichnis;
      if (karte.isConnected && karte.phKarte === was) recallTeil(karte, k, stand);
    };
    liste.slice(0, MAX).forEach(function (e) {
      var li = el('li', 'pk-recall' + (e.art === 'faellig' ? ' warn' : '')), b = knopf('', 'haken', 'Erledigt');
      li.appendChild(P.symbol('glocke')); li.appendChild(el('span', '', e.text));
      if (e.erledigt) { b.title = 'Erledigt: ' + e.text; b.setAttribute('aria-label', b.title); b.addEventListener('click', function () { los('recall-erledigt', e.id, b); }); li.appendChild(b); }
      marken.push([li, e.art === 'faellig' ? 1 : 2]);
    });
    if (liste.length > MAX) { var m = el('li', 'pk-recall'), a = el('a', '', (liste.length - MAX) + ' weitere Erinnerungen'); a.href = stand.verzeichnis.uebersicht; m.appendChild(a); marken.push([m, 2]); }
    inZeile(karte, 'recall', marken);
    // „Termin vergeben“ im Kalender bietet dazu Knöpfe an (recall.js dort): auch, was erst später fällig ist
    try { document.dispatchEvent(new CustomEvent('ph-recall', { detail: { liste: (stand.verzeichnis && stand.verzeichnis.erinnerungen) || [] } })); } catch (e) { /* ohne DOM (Tests) */ }
  }
  /**
   * Hausbesuch (Praxis → Hausbesuche; nur mit dem Recht darauf): am Anliegen, am Dokument und in der Übersicht eine Kachel, die ihn mit einem Klick für heute vormerkt,
   * mit Grund, Heim und Vorgang. Danach bzw. wenn schon einer ansteht, führt sie dorthin, und beim Offenen steht der Stand mit bei Bedarf „Grund ergänzen“ und „Auf heute“.
   */
  function besuchTeil(karte, k, stand) {
    var was = karte.phKarte, b = stand.verzeichnis && stand.verzeichnis.besuch, z = el('li', 'pk-besuch'), kann = !!k.besuch || !!k.rid;
    if (!b || k.ohne.indexOf('besuch') >= 0 || (!b.offen && !kann)) { kachelWeg(karte, 'hausbesuch'); inZeile(karte, 'besuch', []); return; }
    var neu = function (j) {
      if ('verzeichnis' in j) stand.verzeichnis = j.verzeichnis;
      if (karte.isConnected && karte.phKarte === was) { besuchTeil(karte, k, stand); var f = karte.querySelector('.pk-besuch :is(a, button)') || karte.querySelector('[data-pk-kachel="hausbesuch"]'); if (f && !schreibt()) f.focus({ preventScroll: true }); }
    };
    var los = function (daten, knopfB) {
      if (knopfB) knopfB.disabled = true;
      schicken('/patienten/karte', Object.assign({ modul: k.von, csrf: k.marke, rid: k.rid, patient: k.wer }, daten), '', false).then(function (j) {
        neu(j);
        P.rueckgaengig(j.meldung || 'Gespeichert.', j.rueckgaengig ? function () { los(j.rueckgaengig, null); } : null, j.rueckgaengig ? j.rueckgaengig.sekunden : 0);
      }, function (f) { if (knopfB) knopfB.disabled = false; P.meldung(f.message, false, karte); });
    };
    var alles = function (aktion) { var x = k.besuch || {}, w = k.wohnt || {}; return { aktion: aktion, grund: x.grund || '', dringend: x.dringend === true, vorgang: k.vorgang || '', heim: w.heim || 0, bereich: w.bereich || 0 }; };
    var schritt = function (text, titel, aktion, symbol) { var c = knopf('', symbol, text); c.title = titel; c.addEventListener('click', function () { los(alles(aktion), c); }); z.appendChild(c); return c; };
    var neuK;
    if (!b.offen) { neuK = kachel(karte, 'hausbesuch', 'hausbesuch', 'Hausbesuch für heute vormerken'); neuK.addEventListener('click', function () { los(alles('besuch'), neuK); }); inZeile(karte, 'besuch', []); return; }
    if (kann) kachel(karte, 'hausbesuch', 'hausbesuch', b.text, { href: b.link, klasse: 'da', zeichen: '✓' });
    var a = el('a'); a.href = b.link; a.title = 'Hausbesuch öffnen'; a.appendChild(P.symbol('hausbesuch')); a.appendChild(el('span', '', b.text)); z.appendChild(a);
    if (k.besuch && k.vorgang && (b.quellen || []).indexOf(k.von + ':' + k.vorgang) < 0) schritt('Grund ergänzen', 'Dieses hier zum vorgemerkten Hausbesuch dazuschreiben', 'besuch', 'plus');
    if (kann && !b.heute) schritt('Auf heute', 'Den Hausbesuch auf heute legen', 'besuch-heute', '');
    inZeile(karte, 'besuch', [[z, 2]]);
  }
  /**
   * „Für den nächsten Kontakt“ (Kontaktliste der Basis): die Liste eines Patienten zum Abhaken, an der Karte zum Aufklappen, in der Übersicht und am Hausbesuch offen.
   * k = {von, marke, rid, wer, vorgang}; o = {ohneBesuch, neu(Antwort), fertig()}. lage hält, was ein Neuzeichnen übersteht: liste (Stand vom Server), ordnung (Reihenfolge bis zum
   * nächsten Aufklappen: Abgehaktes bleibt an seiner Stelle), vorab (Haken, die noch unterwegs sind), text („Noch etwas …“), vor (Vorschlag des Moduls), eingabe (Punkt beim Ändern),
   * fehler {wo, text}, fokus. Jeder Schritt zeichnet neu – Getipptes gehört deshalb immer nach lage.
   */
  function listeBauen(platz, k, lage, o) {
    lage.lauf = Promise.resolve(); lage.vorab = {};
    var frage = function (daten) { return schicken('/patienten/karte', Object.assign({ modul: k.von, csrf: k.marke, rid: k.rid, patient: k.wer || {} }, daten), '', !daten.aktion); };
    /** Schritte laufen der Reihe nach, kein Klick geht verloren. wo = Stelle für eine Fehlermeldung, danach(geklappt) läuft vor dem Neuzeichnen. */
    var los = function (daten, wo, danach) {
      return lage.lauf = lage.lauf.catch(function () {}).then(function () { return frage(daten); }).then(function (j) {
        lage.fehler = null; if (danach) danach(true);
        o.neu(j);
        P.rueckgaengig(j.meldung || 'Gespeichert.', j.rueckgaengig ? function () { los(j.rueckgaengig); } : null, j.rueckgaengig ? j.rueckgaengig.sekunden : 0);
        return true;
      }, function (f) {
        if (danach) danach(false);
        P.rueckgaengig.zu();                                          // die Leiste des vorigen Schritts sähe wie ein Erfolg aus
        if (platz.offsetParent) { lage.fehler = { wo: wo || '', text: f.message }; zeichnen(); } else P.meldung(f.message, false, platz);
        // Vielleicht hat ein anderer PC etwas geändert: den heutigen Stand zeigen
        return frage({}).then(o.neu, function () {}).then(function () { return false; });
      });
    };
    /** Eingabezeile: Enter genügt. marke = Name der Stelle, damit der Cursor ein Neuzeichnen übersteht. */
    function feld(marke, wert, titel, tippen) {
      var i = el('input'); i.name = 'text'; i.value = wert; i.maxLength = 200; i.autocomplete = 'off'; i.setAttribute('aria-label', titel); i.setAttribute('data-kl', marke);
      i.addEventListener('input', function () { tippen(i.value); });
      return i;
    }
    function formular(klasse, senden) { var f = el('form', klasse); f.noValidate = true; f.setAttribute('data-nicht-merken', '1'); f.addEventListener('submit', function (e) { e.preventDefault(); senden(); }); return f; }
    /** Fehler dort, wo geklickt wurde. */
    function melden(wo, bei) { if (lage.fehler && lage.fehler.wo === wo) { var m = el('p', 'error kl-fehler', lage.fehler.text); m.setAttribute('role', 'alert'); bei.appendChild(m); lage.fehler.da = true; } return bei; }

    function vorschlag() {
      var v = lage.vor, w = v.werte = v.werte || (v.auswahl && v.auswahl.length ? v.auswahl : [v.text || '']).map(function (t) { return { text: t, an: true }; }), erstes = null;
      var f = formular('kl-vor', function () {
        var gewaehlt = w.filter(function (x) { return x.an && x.text.trim(); }).map(function (x) { return x.text; });
        if (!gewaehlt.length) { erstes.focus(); return; }
        if (v.laeuft) return;
        v.laeuft = true;
        los({ aktion: 'liste-neu', texte: gewaehlt, woher: v.woher || '', vorgang: k.vorgang || '' }, 'vor', function (ok) { v.laeuft = false; if (ok && lage.vor === v) { lage.vor = null; if (o.fertig) o.fertig(); } });
      });
      w.forEach(function (x, n) {
        var z = el('div', 'kl-wahl'), c = null, i = feld('vor' + n, x.text, w.length > 1 ? 'Punkt ' + (n + 1) : 'Text', function (t) { x.text = t; x.an = true; if (c) c.checked = true; });
        if (w.length > 1) { c = el('input'); c.type = 'checkbox'; c.checked = x.an; c.setAttribute('data-kl', 'wahl' + n); c.setAttribute('aria-label', 'Auswählen: ' + x.text); c.addEventListener('change', function () { x.an = c.checked; }); z.appendChild(c); }
        z.appendChild(i); f.appendChild(z); erstes = erstes || i;
      });
      var b = knopf('primary mit-icon', 'plus', 'Auf die Liste'); b.type = 'submit'; if (v.dringend) b.setAttribute('data-frage', LISTE_DRINGEND);
      f.appendChild(b);
      return melden('vor', f);
    }
    /** Punkt ändern. Der Server bekommt nur, was hier geändert wurde, dazu den Stand, mit dem es begann: Was inzwischen an einem anderen PC geändert wurde, bleibt. */
    function aendern(p) {
      var e = lage.eingabe, konflikt = lage.fehler && lage.fehler.wo === 'aendern';
      ['text', 'faellig'].forEach(function (n) { if (e[n] === e.vorher[n]) e[n] = e.vorher[n] = p[n]; else if (konflikt) e.vorher[n] = p[n]; });
      var text = feld('text', e.text, 'Text', function (t) { e.text = t; }), tag = el('input'), z = el('div', 'kl-reihe'), l = el('label', 'kl-datum', 'Spätestens am');
      tag.type = 'date'; tag.name = 'faellig'; tag.value = e.faellig; tag.title = 'Danach steht der Punkt auf der Startseite als überfällig'; tag.setAttribute('data-kl', 'tag'); tag.addEventListener('input', function () { e.faellig = tag.value; });
      var schliessen = function () { if (lage.eingabe === e) { lage.eingabe = null; lage.fokus = 'h' + p.id; } };
      var f = formular('kl-aendern', function () {
        if (e.laeuft) return;
        e.laeuft = true;
        los({ aktion: 'liste-aendern', kennung: p.id, text: e.text, faellig: e.faellig, vorher: { text: e.vorher.text, faellig: e.vorher.faellig } }, 'aendern', function (ok) { e.laeuft = false; if (ok) schliessen(); });
      });
      f.appendChild(text); l.appendChild(tag); z.appendChild(l);
      var gut = el('button', 'primary', 'Speichern'); gut.type = 'submit'; z.appendChild(gut);
      var ab = el('button', 'secondary', 'Abbrechen'); ab.type = 'button'; ab.addEventListener('click', function () { schliessen(); lage.fehler = null; zeichnen(); }); z.appendChild(ab);
      var weg = rund('loeschen', 'Von der Liste löschen'); weg.classList.add('rot'); weg.setAttribute('data-loeschen', 'Punkt löschen?'); weg.addEventListener('click', function () { los({ aktion: 'liste-loeschen', kennung: p.id }, 'aendern', function (ok) { if (ok) schliessen(); }); }); z.appendChild(weg);
      f.appendChild(z);
      f.addEventListener('keydown', function (x) { if (x.key === 'Escape' && !x.defaultPrevented) { x.preventDefault(); x.stopPropagation(); ab.click(); } });
      return melden('aendern', f);
    }
    function zeile(p) {
      var zu = p.id in lage.vorab ? lage.vorab[p.id] : p.zu, li = el('li', zu ? 'zu' : ''), h = el('button', 'kl-haken'), kasten = el('i'), info = el('small');
      if (lage.eingabe && lage.eingabe.id === p.id && !zu) { li.className = 'offen'; li.appendChild(aendern(p)); return li; }
      h.type = 'button'; h.setAttribute('role', 'checkbox'); h.setAttribute('aria-checked', zu ? 'true' : 'false'); h.title = zu ? 'Doch noch offen' : 'Abhaken'; h.setAttribute('data-kl', 'h' + p.id);
      if (zu) kasten.appendChild(P.symbol('haken'));
      h.appendChild(kasten); h.appendChild(el('span', '', p.text));
      h.addEventListener('click', function (e) {
        if (e.detail > 1 || p.id in lage.vorab) return;                // Doppelklick: nicht gleich wieder zurück
        lage.vorab[p.id] = !zu; lage.fokus = 'h' + p.id; zeichnen();       // der Haken steht sofort da
        los({ aktion: zu ? 'liste-offen' : 'liste-erledigt', kennung: p.id }, 'h' + p.id, function () { delete lage.vorab[p.id]; });
      });
      li.appendChild(h);
      if (!zu) {
        var s = rund('bearbeiten', 'Ändern, Datum setzen, löschen'); s.classList.add('klein'); s.setAttribute('data-kl', 's' + p.id);
        s.addEventListener('click', function () { lage.eingabe = { id: p.id, text: p.text, faellig: p.faellig, vorher: { text: p.text, faellig: p.faellig } }; lage.fehler = null; lage.fokus = 'text'; zeichnen(); }); li.appendChild(s);
      }
      if (p.link && p.link !== location.pathname + location.search) { var a = el('a', '', p.woher); a.href = p.link; info.appendChild(a); } else info.appendChild(el('span', '', p.woher));
      if (!zu && (p.bis || p.ueber)) info.appendChild(el('span', 'tag ' + (p.ueber ? 'warn' : 'opt'), p.bis || 'überfällig'));
      li.appendChild(info);
      return melden('h' + p.id, li);
    }
    /** Reihenfolge beim Aufklappen festhalten: Beim Abhaken rückt nichts nach, Neues steht unter dem Offenen. */
    function ordnen(punkte) {
      var da = {}, alt; punkte.forEach(function (p) { da[p.id] = p; });
      if (!lage.ordnung) { lage.ordnung = punkte.map(function (p) { return p.id; }); lage.unten = (punkte.filter(function (p) { return p.zu; })[0] || {}).id; }
      alt = lage.ordnung.filter(function (id) { return da[id]; });
      punkte.forEach(function (p) { if (alt.indexOf(p.id) < 0) { var i = p.zu ? -1 : alt.indexOf(lage.unten); alt.splice(i < 0 ? alt.length : i, 0, p.id); } });
      lage.ordnung = alt;
      return alt.map(function (id) { return da[id]; });
    }
    function zeichnen() {
      var l = lage.liste, ul = el('ul', 'kl-liste'), teile = [], war = document.activeElement, stelle = null, von = null, bis = null;
      if (!l) { platz.replaceChildren(); return; }
      if (war && platz.contains(war)) { stelle = war.getAttribute('data-kl'); if (war.type === 'text') { von = war.selectionStart; bis = war.selectionEnd; } }
      if (lage.fehler) lage.fehler.da = false;
      if (lage.vor) teile.push(vorschlag());
      ordnen(l.punkte).forEach(function (p) { ul.appendChild(zeile(p)); });
      if (l.punkte.length) teile.push(ul);
      l.recall.forEach(function (r) {
        var z = el('div', 'kl-recall'), b = el('button', 'secondary', 'Dazunehmen'); b.type = 'button'; b.setAttribute('aria-label', 'Dazunehmen: ' + r.text);
        b.addEventListener('click', function () { b.disabled = true; los({ aktion: 'liste-recall', kennung: r.id }, 'r' + r.id, function () { b.disabled = false; }); });
        z.appendChild(P.symbol('glocke')); z.appendChild(el('span', '', r.text)); z.appendChild(b); teile.push(melden('r' + r.id, z));
      });
      var neu = feld('neu', lage.text || '', 'Noch ein Punkt für den nächsten Kontakt', function (t) { lage.text = t; }), plus = el('button', 'secondary', 'Hinzufügen'); neu.placeholder = 'Noch etwas …'; plus.type = 'submit';
      var f = formular('kl-neu', function () {
        var t = neu.value; if (!t.trim()) { neu.focus(); return; }
        lage.text = ''; lage.fokus = 'neu'; zeichnen();
        los({ aktion: 'liste-neu', text: t }, 'neu', function (ok) { if (!ok && !lage.text) lage.text = t; });
      });
      f.appendChild(neu); f.appendChild(plus); teile.push(f); if (lage.fehler && lage.fehler.wo === 'neu') teile.push(melden('neu', el('div')));
      var fuss = el('p', 'kl-fuss'), weg = function (text, symbol, link, titel, tab) { var a = el('a', 'button secondary mit-icon'); a.href = link; a.title = titel; if (tab) { a.target = '_blank'; a.rel = 'noopener'; } a.appendChild(P.symbol(symbol)); a.appendChild(document.createTextNode(text)); fuss.appendChild(a); };
      if (l.besuch && !o.ohneBesuch && l.offen) weg(l.besuch.text, 'hausbesuch', l.besuch.link, 'Praxis → Hausbesuche');
      if (l.offen) weg('Drucken', 'drucken', l.druck, 'Liste zum Mitnehmen', true);
      if (fuss.children.length) teile.push(fuss);
      if (lage.fehler && !lage.fehler.da) { lage.fehler.wo = ''; teile.unshift(melden('', el('div'))); }     // die Stelle gibt es nicht mehr
      platz.replaceChildren.apply(platz, teile);
      var hin = lage.fokus ? platz.querySelector('[data-kl="' + lage.fokus + '"]') : null, blieb = !hin && stelle ? platz.querySelector('[data-kl="' + stelle + '"]') : null;
      if (hin) hin.focus({ preventScroll: true });
      if (blieb) { blieb.focus({ preventScroll: true }); if (von !== null) blieb.setSelectionRange(von, bis); }
      lage.fokus = null;
    }
    return { zeichnen: zeichnen, los: los, frisch: function () { lage.ordnung = null; lage.fehler = null; zeichnen(); } };
  }
  var LISTE_DRINGEND = 'Dringend. Trotzdem erst beim nächsten Kontakt?';
  /**
   * Kachel „Auf die Liste“ bzw., mit Offenem, „Liste“ mit der Zahl; ein Klick klappt die Liste auf. Nennt das Modul den Vorgang
   * (data-pk-liste), setzt „Auf die Liste“ ihn mit einem Klick darauf, „Liste“ steht nur mit Offenem daneben (eigener = das Modul hat dafür selbst einen Knopf: hier nur „Liste“ und Zahl). Danach und nach jedem Schritt „ph-liste“ an der Karte {vorgang, stand: offen | erledigt | '', offen: Zahl}.
   */
  function kontaktTeil(karte, k, stand, box) {
    var hat = stand.verzeichnis && stand.verzeichnis.liste && k.ohne.indexOf('liste') < 0;
    karte.phListe = null;
    if (!hat) return;
    var was = karte.phKarte, lage = { liste: null }, setz = kachel(karte, 'liste-neu', 'plus', 'Auf die Liste: für den nächsten Kontakt aufschreiben', { klasse: 'pk-kl-neu' });
    var auf = kachel(karte, 'liste', 'liste', 'Für den nächsten Kontakt', { klasse: 'pk-kl-auf' }), zahl = el('b', 'pk-kl-zahl');
    var feld = el('div', 'pk-feld pk-kl-feld'), platz = el('div'), vor = function () { var v = (lesen(karte) || k).liste; return v ? Object.assign({ text: '', auswahl: [] }, v) : null; }; feld.hidden = true;
    auf.appendChild(zahl);
    feld.appendChild(el('strong', 'kl-titel', 'Für den nächsten Kontakt')); feld.appendChild(platz); feldRein(box, feld);
    var liste = listeBauen(platz, k, lage, {
      neu: function (j) { if ('verzeichnis' in j) stand.verzeichnis = j.verzeichnis; if (karte.isConnected && karte.phKarte === was) stellen(); },
      fertig: function () { zeigen(karte, box, feld, false); }
    });
    function stellen() {
      var l = stand.verzeichnis && stand.verzeichnis.liste; lage.liste = l;
      if (!l) { setz.hidden = auf.hidden = feld.hidden = true; platzieren(karte); return; }
      var q = k.vorgang ? k.von + ':' + k.vorgang : '', drauf = !!q && l.punkte.some(function (p) { return !p.zu && p.quelle === q; }), v = vor(), direkt = v && v.text && !v.aendern && v.auswahl.length < 2;
      setz.hidden = !v || !q || drauf || v.eigener === true; auf.hidden = !setz.hidden && !l.offen; zahl.hidden = !l.offen; zahl.textContent = l.offen || '';
      auf.classList.toggle('drauf', drauf);
      auf.title = (drauf ? 'Auf der Liste. ' : '') + (l.offen ? 'Für den nächsten Kontakt: ' + l.offen + ' offen' : 'Auf die Liste: etwas für den nächsten Kontakt aufschreiben'); auf.setAttribute('aria-label', auf.title); platzieren(karte); karte.phListe.text = karte.getAttribute('data-pk-liste');
      if (direkt && v.dringend) setz.setAttribute('data-frage', LISTE_DRINGEND); else setz.removeAttribute('data-frage');
      liste.zeichnen();
      karte.dispatchEvent(new CustomEvent('ph-liste', { bubbles: true, detail: { vorgang: k.vorgang, offen: l.offen, stand: drauf ? 'offen' : (q && l.punkte.some(function (p) { return p.quelle === q; }) ? 'erledigt' : '') } }));
    }
    klappen(karte, auf, feld, box);
    auf.addEventListener('click', function () { lage.vor = null; if (!feld.hidden) { liste.frisch(); if (!lage.liste.offen) platz.querySelector('.kl-neu input').focus(); } });
    setz.addEventListener('click', function () {
      var v = vor(); if (!v) return;
      if (v.text && !v.aendern && v.auswahl.length < 2) { setz.disabled = true; liste.los({ aktion: 'liste-neu', text: v.text, woher: v.woher || '', vorgang: k.vorgang }).then(function () { setz.disabled = false; if (setz.hidden && !auf.hidden) auf.focus({ preventScroll: true }); }); return; }
      lage.vor = v; zeigen(karte, box, feld, true); liste.frisch(); var i = platz.querySelector('.kl-vor input[name="text"]'); i.focus(); i.select();
    });
    karte.phListe = { los: function (d) { return liste.los(d); }, stellen: stellen, k: k };
  }
  /** Für Module: Schritt am Vorgang der Karte, „liste-weg“ (Zurückholen: der Punkt verlässt die Liste) oder „liste-neu“ {text | texte, woher}. Promise: true = geklappt; ohne Karte oder Recht false. */
  P.liste = function (karte, aktion, daten) { var l = karte && karte.phListe; return l && l.k.vorgang ? l.los(Object.assign({}, daten, { aktion: aktion, vorgang: l.k.vorgang })) : Promise.resolve(false); };
  /** Für Module: abgeschlossenen Vorgang still von der Liste nehmen (keine Leiste, kein Patient nötig). marke = CSRF-Marke des Moduls. Promise: true = steht nicht mehr darauf. */
  P.listeWeg = function (modul, marke, vorgang) { return schicken('/patienten/karte', { modul: modul, csrf: marke, aktion: 'liste-weg', vorgang: vorgang }, '', true).then(function () { return true; }, function () { return false; }); };
  /**
   * Für Module: ein anderes Modul mit dessen eigener Marke ansprechen, z. B. das Telefon den Kalender (docs/MODUL-SCHNITTSTELLE.md, „Termin am Anliegen“). modul, marke = das
   * eigene. Promise: null = diese Person darf es nicht öffnen (oder nicht installiert), sonst {pfad, schicken(weg, daten, {leise, frist})}. Fehler: message, unklar = der Schritt
   * kann trotzdem geschehen sein, status und daten = Antwort des Moduls.
   */
  P.modul = function (ziel, modul, marke) {
    return schicken('/patienten/karte', { modul: modul, csrf: marke, patient: {} }, '', true).then(function (basis) {
      var m = (basis.module || []).filter(function (x) { return x.id === ziel; })[0];
      return m ? { pfad: m.pfad, schicken: function (weg, daten, o) { return schicken(m.pfad + weg, daten, m.csrf, !!(o || {}).leise, (o || {}).frist); } } : null;
    });
  };
  // Dieselbe Liste auf den Seiten der Basis (Übersicht des Patienten, Hausbesuch); der Stand steht schon in der Seite
  document.querySelectorAll('[data-ph-liste]').forEach(function (d) {
    var lage = { liste: JSON.parse(d.querySelector('script').textContent) }, l = listeBauen(d, { von: 'core', marke: d.getAttribute('data-marke'), rid: parseInt(d.getAttribute('data-ph-liste'), 10), wer: {}, vorgang: '' }, lage,
      { ohneBesuch: d.hasAttribute('data-ohne-besuch'), neu: function (j) { if (j.verzeichnis && j.verzeichnis.liste) lage.liste = j.verzeichnis.liste; l.zeichnen(); } });
    l.zeichnen();
  });
  /** Heimpatient: das Heim als Marke in der Zeile. Kommt der Vorgang aus einem Heim und ist hier noch keines eingetragen: ein Klick übernimmt es, nie von selbst. */
  function heimTeil(karte, k, stand, box) {
    var v = stand.verzeichnis, was = karte.phKarte, ort = el('li');
    inZeile(karte, 'heim', []); inZeile(karte, 'heimfrage', []);
    if (v && v.heim) { var a = el('a', 'pk-heim'); a.appendChild(P.symbol('pflegeheim')); a.appendChild(el('span', '', v.heim.text.replace(/Zi\. /, 'Zi.\u00a0'))); a.href = v.heim.link; a.title = 'Heim im Verzeichnis öffnen: ' + v.heim.text; ort.appendChild(a); inZeile(karte, 'heim', [[ort, 2]]); }
    if (!v || !('heim' in v) || v.heim || !k.wohnt || !k.wohnt.heim) return;
    var z = el('li', 'pk-heimfrage'), b = el('button', 'secondary', 'Übernehmen'), melden = el('span', 'pk-stand schlecht');
    b.type = 'button'; melden.setAttribute('role', 'status');
    z.appendChild(el('span', '', 'Wohnt in ' + k.wohnt.text + '?')); z.appendChild(b); z.appendChild(melden);
    b.addEventListener('click', function () {
      b.disabled = true;
      schicken('/patienten/karte', { modul: k.von, csrf: k.marke, rid: k.rid, patient: k.wer, aktion: 'heim', heim: k.wohnt.heim, bereich: k.wohnt.bereich || 0 }, '', false).then(function (j) {
        if ('verzeichnis' in j) stand.verzeichnis = j.verzeichnis;
        if (karte.isConnected && karte.phKarte === was && box.isConnected) heimTeil(karte, k, stand, box);
        P.meldung(j.meldung || 'Übernommen.', true);
      }, function (f) { b.disabled = false; melden.textContent = f.message; platzieren(karte); });
    });
    inZeile(karte, 'heimfrage', [[z, 1]]);
  }
  /**
   * Handynummer oder E-Mail, die in T2med noch fehlt (ein Merker für alle Module, stand.verzeichnis.t2med): Ist dieser Patient gerade aus T2med geöffnet
   * (gleiche Nummer, gleiches Geburtsdatum), fragt die Karte „in T2med übernehmen?“; geschrieben wird erst nach dem Klick. Kam er per GDT oder arbeitet die
   * Praxis nur mit GDT, erinnert sie nur. „Nein“ gilt für diesen Wert für immer, kurz mit „Rückgängig“.
   */
  function t2medTeil(karte, k, stand, box, rueck) {
    var v = stand.verzeichnis, was = karte.phKarte, p = P.patient.lesen(), koennen = stand.module.filter(function (x) { return x.j.t2med === true; });
    var marken = [];
    inZeile(karte, 't2med', []);
    if (!v) return;
    var nr = function (n) { return String(n || '').replace(/^0+/, ''); };
    var hier = !!p && !p.quelle && !!nr(k.wer.nummer) && nr(p.nummer) === nr(k.wer.nummer) && !!p.geburtsdatum && p.geburtsdatum === k.wer.geburtsdatum;
    var gdt = hier && (p.gdt === true || /^gdt-/.test(p.ref)), fragen = hier && !gdt && koennen.length > 0;
    var weiter = function (j) {
      if ('verzeichnis' in j) stand.verzeichnis = j.verzeichnis;
      if (karte.isConnected && karte.phKarte === was && box.isConnected) t2medTeil(karte, k, stand, box, j.rueckgaengig && j.rueckgaengig.aktion ? { meldung: j.meldung, r: j.rueckgaengig } : null);
      if (j.meldung && !(j.rueckgaengig && j.rueckgaengig.aktion)) P.meldung(j.meldung, true);
    };
    var basis = function (aktion, z) { return function () { return schicken('/patienten/karte', { modul: k.von, csrf: k.marke, rid: k.rid, patient: k.wer, aktion: aktion, feld: z.feld, kennung: z.kennung }, '', false); }; };
    var schreiben = function (z, wahl) { return function () {
      var eigen = koennen.filter(function (x) { return x.m.id === p.modul; })[0], x = eigen || koennen[0];
      var zugang = eigen ? Promise.resolve({ kontext: p.ref }) : P.patient.holen(x.m.id).then(function (u) {
        if (!u || !u.code) throw new Error((u && u.fehler) || 'Der Zugang zu T2med ist abgelaufen. Bitte den Patienten erneut aus T2med öffnen.');
        return { uebergabe: u.code, von: u.von };
      });
      return zugang.then(function (d) { d.patient = k.wer; d.aktion = 't2med-uebernehmen'; d.feld = z.feld; d.kennung = z.kennung; if (wahl) { d.wahl = wahl; d.alt = z.frage.alt; } return schicken(x.m.pfad + '/patient-karte', d, x.m.csrf, false); }).then(function (j) {
        if (j.frage) { z.frage = j.frage; return {}; }      // T2med steht anders da oder nennt keine Version: erst entscheiden, geschrieben ist noch nichts
        v.t2med = v.t2med.filter(function (y) { return y !== z; });
        return { meldung: j.meldung || 'In T2med eingetragen.' };
      });
    }; };
    var zeile = function (text) { var z = el('li', 'pk-t2med'); z.appendChild(el('span', '', text)); marken.push([z, 1]); return z; };
    var schritt = function (z, text, klasse, los) {
      var b = el('button', klasse, text), melden = z.querySelector('.pk-stand'); b.type = 'button';
      if (!melden) { melden = el('span', 'pk-stand schlecht'); melden.setAttribute('role', 'status'); z.appendChild(melden); }
      z.insertBefore(b, melden);
      b.addEventListener('click', function () {
        var alle = z.querySelectorAll('button'), an = function (ja) { Array.prototype.forEach.call(alle, function (x) { x.disabled = !ja; }); };
        an(false); melden.textContent = '';
        los().then(weiter, function (f) { an(true); melden.textContent = f.message; platzieren(karte); });
      });
      return b;
    };
    if (fragen || gdt || v.t2med_hand || (hier && !koennen.length)) (v.t2med || []).forEach(function (z) {
      if (fragen && z.frage) {
        var g = zeile(z.frage.satz);
        schritt(g, z.frage.alt === '' ? 'Eintragen' : 'Ersetzen', '', schreiben(z, 'ersetzen'));
        if (z.frage.alt !== '') schritt(g, 'Zusätzlich eintragen', 'secondary', schreiben(z, 'zusatz'));
        schritt(g, 'Nicht ändern', 'secondary', basis('t2med-nein', z)).title = 'Für diesen Wert nicht mehr fragen';
      } else if (fragen) {
        var f = zeile((z.feld === 'handy' ? 'Handy ' : 'E-Mail ') + z.wert + ' in T2med übernehmen?');
        schritt(f, 'Übernehmen', '', schreiben(z)); schritt(f, 'Nein', 'secondary', basis('t2med-nein', z)).title = 'Für diesen Wert nicht mehr fragen';
      } else schritt(zeile('In T2med noch eintragen: ' + z.was + ' ' + z.wert), 'Erledigt', 'secondary', basis('t2med-erledigt', z));
    });
    if (rueck) {
      var r = zeile(rueck.meldung), b = schritt(r, 'Rückgängig', 'secondary mit-icon', basis(rueck.r.aktion, rueck.r));
      marken[marken.length - 1][1] = -1; r.classList.add('rueck'); b.insertBefore(P.symbol('zurueck'), b.firstChild);
      P.rueckZeit(b, rueck.r.sekunden, function () { r.remove(); platzieren(karte); });
    }
    inZeile(karte, 't2med', marken);
    if (b) b.focus({ preventScroll: true });
  }
  /**
   * Wer darf Auskunft bekommen? Eine Marke in der Zeile („Auskunft: Anna Beispiel, Ehefrau“), bei mehreren „+2“ zum Aufklappen mit Telefonnummer.
   * Nur Text aus dem Verzeichnis, nichts davon bleibt im Browser. Gilt keine (mehr), steht „Keine Auskunft an …“ da – nie der Name wie eine Erlaubnis.
   */
  function auskunftTeil(karte, k, stand, box) {
    var alle = (stand.verzeichnis && stand.verzeichnis.auskunft) || [];
    if (!alle.length) return;
    var wort = function (a) { return a.name + (a.wer ? ', ' + a.wer : ''); }, zeile = el('li', 'pk-ausk'), erste = alle[0], ja = erste.stand === 'gilt';
    zeile.appendChild(el('span', ja ? '' : 'nein', ja ? 'Auskunft: ' + wort(erste) + (erste.hinweis ? ' (' + erste.hinweis + ')' : '') : 'Keine Auskunft an ' + erste.name + ' (' + erste.hinweis + ')'));
    var b = el('button', '', alle.length > 1 ? '+' + (alle.length - 1) : ''), feld = el('ul', 'pk-feld pk-liste pk-ausklapp'); b.type = 'button'; feld.hidden = true;
    b.title = 'Auskunftspersonen zeigen'; b.setAttribute('aria-label', b.title); b.appendChild(winkel());
    alle.forEach(function (a) {
      var li = el('li', a.stand === 'gilt' ? '' : 'nein');
      li.appendChild(el('strong', '', wort(a)));
      li.appendChild(el('span', '', [a.hinweis || 'alles', a.stand === 'gilt' ? a.telefon : '', a.stand === 'gilt' ? (a.unterschrieben ? 'unterschrieben' : 'nicht unterschrieben') : ''].filter(Boolean).join(' · ')));
      feld.appendChild(li);
    });
    if (stand.verzeichnis.link) { var li = el('li'), l = el('a', '', 'Im Verzeichnis ändern'); l.href = stand.verzeichnis.link + '#auskunft'; li.appendChild(l); feld.appendChild(li); }
    klappen(karte, b, feld, box); zeile.appendChild(b); inZeile(karte, 'auskunft', [[zeile, ja ? 2 : 1]]); box.appendChild(feld);
  }
  function zeichnen(karte, k, stand) {
    leeren(karte);
    if (stand && !stand.module.length && !stand.verzeichnis && !stand.aufnehmen && !stand.fehlt.length) kachelZahl(k, 0);      // ohne Rechte: beim nächsten Mal keinen Platz freihalten
    if (!stand || (!stand.module.length && !stand.verzeichnis && !stand.aufnehmen)) { platzieren(karte); return; }
    var hat = function (was) { return k.ohne.indexOf(was) < 0; }, raster = rasterNeu(karte), box = el('div', 'pk-mehr'), reihe = el('ul', 'pk-reihe');
    reihe.setAttribute('aria-label', 'Offen für diesen Patienten'); box.appendChild(reihe); karte.appendChild(box); platzieren(karte);
    if (hat('offen')) offenTeil(karte, stand, box);
    besuchTeil(karte, k, stand);
    kontaktTeil(karte, k, stand, box);
    recallTeil(karte, k, stand);
    if (hat('aendern')) stiftTeil(karte, k, stand, box);
    if (hat('notiz')) notizTeil(karte, stand, box);
    if (hat('uebersicht') && stand.verzeichnis && stand.verzeichnis.uebersicht) kachel(karte, 'uebersicht', 'verlauf', 'Übersicht des Patienten: Offenes, Zuletzt, Notizen', { href: stand.verzeichnis.uebersicht });
    if (stand.verzeichnis && stand.verzeichnis.recall) kachel(karte, 'erinnern', 'glocke', 'Erinnern: für eine Erinnerung vormerken (Recall)', { href: stand.verzeichnis.recall });
    stand.module.forEach(function (x) {
      x.wer = k.wer;
      if (hat('anrufen') && (x.j.anrufen || []).length) anrufTeil(karte, x, box);
      if (hat('sms') && x.j.sms) smsTeil(karte, k, x.m, x.j.sms, box);
      fehltTeil(karte, k, stand, x.j.ohne);
    });
    stand.module.forEach(function (x) { if (hat('merkblatt') && x.j.merkblaetter && (x.j.merkblaetter.liste || []).length) merkblattTeil(karte, k, x.m, x.j.merkblaetter, box); });
    if (hat('einwilligung')) einwilligungTeil(karte, k, stand, box);
    smsFrage(karte, stand); versicherungTeil(karte, k, stand, box); heimTeil(karte, k, stand, box); if (hat('auskunft')) auskunftTeil(karte, k, stand, box); t2medTeil(karte, k, stand, box); pruefTeil(karte, k, stand, box);
    if (karte.phListe) karte.phListe.stellen();
    platzieren(karte); kachelZahl(k, raster.querySelectorAll('.pk-k:not([hidden])').length); if (hat('offen')) zeileGemerkt(k, !reihe.hidden);      // ohne = die Seite zeigt das Offene selbst: sagt nichts über die nächste
  }
  /** „geb. 01.04.1970“ bekommt das Alter dahinter („ · 56 Jahre“, im ersten Jahr Monate); Karten, die es schon nennen, bleiben. */
  function alter(karte) {
    var text = karte.querySelector('.pk-text'), gang, t, m;
    if (!text || text.textContent.indexOf('geb. ') < 0 || /\d\s(Jahr|Monat)/.test(text.textContent)) return;
    gang = document.createTreeWalker(text, 4);
    while ((t = gang.nextNode())) if ((m = /geb\. (\d{1,2})\.(\d{1,2})\.(\d{4})/.exec(t.data))) {
      var h = new Date(), mon = (h.getFullYear() - m[3]) * 12 + h.getMonth() + 1 - m[2] - (h.getDate() < +m[1] ? 1 : 0), j = Math.floor(mon / 12), wo = m.index + m[0].length;
      if (mon < 0 || j > 130) return;
      t.data = t.data.slice(0, wo) + ' · ' + (j ? j + (j === 1 ? '\u00a0Jahr' : '\u00a0Jahre') : mon + (mon === 1 ? '\u00a0Monat' : '\u00a0Monate')) + t.data.slice(wo);
      return;
    }
  }
  function karteLaden(karte) {
    var k = lesen(karte), was = k ? JSON.stringify([k.wer, k.von, k.vorgang, k.ohne]) : '';
    // Nur der Vorschlag für „Auf die Liste“ ist neu (das Modul hat den Text geändert): der Rest der Karte bleibt
    if (karte.phKarte === was) { if (karte.phListe && karte.phListe.text !== karte.getAttribute('data-pk-liste')) karte.phListe.stellen(); return; }
    var alt = karte.phKarte; karte.phKarte = was;
    if (alt) leeren(karte);
    if (!k) return;
    var s = holen(k), gilt = function () { return karte.isConnected && karte.phKarte === was; };
    if (s.fertig) { zeichnen(karte, k, s.fertig); return; }
    freihalten(karte, k);
    s.lauf.then(function (stand) { if (gilt()) ruhig(function () { if (gilt()) einfuegen(karte, function () { zeichnen(karte, k, stand); }); }); });
  }
  // Erst wenn auch die Skripte des Moduls gelaufen sind (DOMContentLoaded): Bis dahin hält core.css den Platz frei (html:not(.ph-da)).
  var geplant = true;
  function alle() { geplant = false; document.documentElement.classList.add('ph-da'); Array.prototype.forEach.call(document.querySelectorAll('.patient-karte'), function (karte) { alter(karte); if (!karte.phBreite) { platzieren(karte); if (breite) breite.observe(karte); } if (karte.phKarte || karte.hasAttribute('data-pk-wer')) karteLaden(karte); }); }
  function planen() { if (!geplant) { geplant = true; requestAnimationFrame(alle); } }
  if (window.MutationObserver) new MutationObserver(planen).observe(document.documentElement, { subtree: true, childList: true, attributes: true, attributeFilter: ['data-pk-wer', 'data-pk-ohne', 'data-pk-vorgang', 'data-pk-besuch', 'data-pk-liste'] });
  if (document.readyState === 'complete') alle(); else document.addEventListener('DOMContentLoaded', alle);
  // Mit der endgültigen Schrift sind die Marken etwas breiter oder schmaler: noch einmal messen
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(function () { Array.prototype.forEach.call(document.querySelectorAll('.patient-karte'), platzieren); });

  // ---- Übersicht des Patienten (Praxis → Verzeichnis, [data-ph-uebersicht]; Wahl des Nutzers 22.12.2026: Entwurf A mit den Filterblasen aus B) ----
  // „Noch offen“ und „Zuletzt“ kommen von den Modulen (Felder offen und verlauf, sonst die Zeilen der Karte), stehen nur hier im Speicher der Seite und
  // immer als Text. Aufgaben legt das Modul an, das ziele meldet (Telefon); der Notizzettel gehört der Basis.
  function uebersicht(seite) {
    var karte = seite.querySelector('.patient-karte'), k = lesen(karte) || { wer: null, von: 'core', vorgang: '', ohne: [] };
    k.marke = seite.getAttribute('data-marke') || ''; k.rid = parseInt(seite.getAttribute('data-ph-uebersicht'), 10);
    var teil = function (n) { return seite.querySelector('.pu-' + n + ' .pu-inhalt'); }, zahl = seite.querySelector('.pu-zahl'), streifen = seite.querySelector('.pu-anruf');
    var stand = null, wahl = '', mehr = false, mehrOffen = false, ERSTE = 8, unsicher = seite.hasAttribute('data-unsicher');

    /** Zeilen eines Felds aus allen Modulen; Links nur ins meldende Modul. */
    function sammeln(feld) {
      var alle = [];
      stand.da.forEach(function (x) {
        var z = Array.isArray(x.j[feld]) ? x.j[feld] : (feld === 'offen' ? (x.j.zeilen || []).map(function (y) { return { zeit: 0, wann: '', titel: y.text, text: x.m.name, stand: '', stufe: y.stufe, symbol: y.symbol, link: y.link }; }) : []);
        z.forEach(function (y) { if (y && y.titel) alle.push({ z: y, m: x.m, j: x.j, bereich: y.bereich || x.j.mehrzahl || x.m.name, link: typeof y.link === 'string' && y.link.indexOf(x.m.pfad + '/') === 0 ? y.link : '' }); });
      });
      return alle;
    }
    /** Knopf eines Moduls (an einem Merkmal oder an einer Zeile): Link ins eigene Modul, in den Kalender, zum Laborauftrag in der Kasse oder zum Recall, sonst ein Schritt an dieselbe Route wie die Karte. */
    function modulKnopf(x, b, rund, platz) {
      var s, patient = k.wer, klasse = rund ? 'ib' : (b.haupt ? 'primary' : 'secondary') + ' small mit-icon';
      if (b.link) {
        if (![x.m.pfad + '/', '/kalender/', '/kasse/?labor=', '/verwaltung/recall'].some(function (p) { return b.link.indexOf(p) === 0; })) return null;
        s = el('a', (rund ? '' : 'button ') + klasse); s.href = b.link; if (b.neu) { s.target = '_blank'; s.rel = 'noopener'; }
        if (b.symbol) s.appendChild(P.symbol(b.symbol)); if (!rund) s.appendChild(el('span', '', b.text));
      } else if (b.aktion) {
        var marke = b.aktion + ':' + (parseInt(b.kennung, 10) || '');
        s = knopf(klasse, b.symbol, rund ? '' : b.text); s.setAttribute('data-schritt', marke); if (rund) s.removeChild(s.lastChild); if (b.frage) s.setAttribute('data-frage', b.frage);
        s.addEventListener('click', function () {
          s.disabled = true;
          schicken(x.m.pfad + '/patient-karte', { patient: patient, umfang: 'uebersicht', aktion: b.aktion, kennung: b.kennung }, x.m.csrf, false).then(function (j) {
            geaendert++; ['offen', 'verlauf', 'merkmale'].forEach(function (f) { if (j[f]) x.j[f] = j[f]; });
            zeichnenAlles(fertigGeladen);
            var wieder = Array.prototype.filter.call(seite.querySelectorAll('[data-schritt]'), function (y) { return y.getAttribute('data-schritt') === marke; })[0]; if (wieder) wieder.focus({ preventScroll: true });
            P.meldung(j.meldung || 'Gespeichert.', true, platz.hidden ? null : platz);
          }, function (f) { s.disabled = false; P.meldung(f.unklar ? 'Unklar, ob es gespeichert wurde. Bitte die Seite neu laden.' : f.message, false, platz); });
        });
      } else return null;
      if (rund) { s.title = b.text; s.setAttribute('aria-label', b.text); }
      return s;
    }
    function zeile(e, mitZeit) {
      var li = el('li'), a = el(e.link ? 'a' : 'div', 'pu-z'), t = el('span', 'pu-t');
      if (e.link) a.href = e.link;
      if (mitZeit) a.appendChild(el('span', 'pu-wann', e.z.wann)); else a.appendChild(P.symbol(e.z.symbol || 'weiter'));
      t.appendChild(el('strong', '', e.z.titel)); if (e.z.text) t.appendChild(el('small', '', e.z.text)); a.appendChild(t);
      if (e.z.stand) a.appendChild(el('span', 'tag ' + (e.z.stufe || 'opt'), e.z.stand));
      li.appendChild(a);
      var b = !mitZeit && e.z.knopf ? modulKnopf(e, e.z.knopf, true, teil('offen')) : null;
      if (b) { li.className = 'pu-mit'; li.appendChild(b); }
      return li;
    }
    function offenZeichnen(fertig) {
      var rang = { err: 0, warn: 1 }, platz = teil('offen'), alle = sammeln('offen').sort(function (a, b) { var x = a.z.stufe in rang ? rang[a.z.stufe] : 2, y = b.z.stufe in rang ? rang[b.z.stufe] : 2; return x - y || b.z.zeit - a.z.zeit; });
      seite.querySelector('.pu-offen').classList.toggle('da', alle.length > 0); zahl.hidden = !alle.length; zahl.textContent = alle.length;
      platz.replaceChildren();
      if (alle.length) {
        var ul = el('ul', 'pu-liste'), rest = mehrOffen ? 0 : alle.length - ERSTE;
        (rest > 0 ? alle.slice(0, ERSTE) : alle).forEach(function (e) { ul.appendChild(zeile(e, false)); }); platz.appendChild(ul);
        if (rest > 0) mehrKnopf(platz, rest, function () { mehrOffen = true; offenZeichnen(fertig); });
        if (!fertig && stand.wartet.length) platz.appendChild(el('p', 'pu-laedt muted', stand.wartet.join(', ') + (stand.wartet.length > 1 ? ' werden' : ' wird') + ' noch geladen …'));
      } else platz.appendChild(el('p', 'pu-leer muted', fertig ? (stand.fehlt.length ? 'Nichts gefunden.' : 'Nichts offen.') : 'Wird geladen …'));
      if (stand.fehlt.length) platz.appendChild(el('p', 'pu-fehlt', 'Gerade keine Antwort: ' + stand.fehlt.join(', ') + '. Dort kann noch etwas offen sein.'));
    }
    /** „Mehr anzeigen“ unter einer gekürzten Liste; danach steht der Fokus auf der ersten neuen Zeile. */
    function mehrKnopf(platz, rest, zeigen) {
      var b = el('button', 'secondary pu-mehr', 'Mehr anzeigen (' + rest + ')'); b.type = 'button';
      b.addEventListener('click', function () { zeigen(); var n = platz.querySelectorAll('.pu-liste li')[ERSTE], a = n && n.querySelector('a'); if (a) a.focus({ preventScroll: true }); });
      platz.appendChild(b);
    }
    function verlaufZeichnen(fertig) {
      var platz = teil('zuletzt'), alle = sammeln('verlauf').sort(function (a, b) { return b.z.zeit - a.z.zeit; }), arten = [];
      alle.forEach(function (e) { if (arten.indexOf(e.bereich) < 0) arten.push(e.bereich); });
      arten.sort();
      if (wahl && arten.indexOf(wahl) < 0) wahl = '';
      platz.replaceChildren();
      if (!alle.length) { platz.appendChild(el('p', 'pu-leer muted', fertig ? 'Noch nichts aus den letzten Monaten.' : 'Wird geladen …')); return; }
      if (arten.length > 1) {
        var chips = el('div', 'vg-chips'); chips.setAttribute('role', 'group'); chips.setAttribute('aria-label', 'Filter');
        [''].concat(arten).forEach(function (a) {
          var c = el('button', 'vg-chip' + (a === wahl ? ' on' : ''), a || 'Alles'); c.type = 'button'; c.setAttribute('aria-pressed', a === wahl ? 'true' : 'false');
          c.addEventListener('click', function () { wahl = a; mehr = false; verlaufZeichnen(true); var an = platz.querySelector('.vg-chip.on'); if (an) an.focus({ preventScroll: true }); });
          chips.appendChild(c);
        });
        platz.appendChild(chips);
      }
      var passt = alle.filter(function (e) { return !wahl || e.bereich === wahl; }), ul = el('ul', 'pu-liste');
      passt.slice(0, mehr ? passt.length : ERSTE).forEach(function (e) { ul.appendChild(zeile(e, true)); });
      platz.appendChild(ul);
      if (!mehr && passt.length > ERSTE) mehrKnopf(platz, passt.length - ERSTE, function () { mehr = true; verlaufZeichnen(true); });
    }
    /**
     * Merkmale (PraxisherzKarte::merkmal, z. B. die Teilnahme an einem Programm): eine Zeile je Merkmal über den drei Spalten, mit Knöpfen. Nur Text, nichts davon
     * bleibt im Browser. Links nur ins meldende Modul, in den Kalender oder zum Recall; ein Schritt geht an dieselbe Route wie die Karte.
     */
    function merkmaleZeichnen() {
      var platz = seite.querySelector('.pu-merkmale'), fokus = platz.contains(document.activeElement);
      platz.replaceChildren();
      stand.da.forEach(function (x) {
        (Array.isArray(x.j.merkmale) ? x.j.merkmale : []).forEach(function (m) {
          if (!m || !m.titel) return;
          var z = el('div', 'pu-m'), t = el('div', 'pu-m-text'), kopf = el('p', ''), k = el('div', 'pu-m-knoepfe');
          z.appendChild(P.symbol(m.symbol || 'info'));
          kopf.appendChild(el('strong', '', m.titel));
          if (m.stand) kopf.appendChild(el('span', 'tag ' + (m.stufe || 'opt'), m.stand));
          if (m.text) kopf.appendChild(el('span', '', m.text));
          (m.marken || []).forEach(function (y) { kopf.appendChild(el('span', 'tag ' + (y.stufe || 'opt'), y.text)); });
          t.appendChild(kopf); if (m.dazu) t.appendChild(el('small', '', m.dazu)); z.appendChild(t);
          (m.knoepfe || []).forEach(function (b) {
            var s = modulKnopf(x, b, false, platz);
            if (s) k.appendChild(s);
          });
          if (k.firstChild) z.appendChild(k);
          platz.appendChild(z);
        });
      });
      platz.hidden = !platz.firstChild;
      if (fokus && !platz.hidden) { var erster = platz.querySelector('a, button'); if (erster) erster.focus({ preventScroll: true }); }
    }
    function zeichnenAlles(fertig) { if (unsicher) return; merkmaleZeichnen(); offenZeichnen(fertig); verlaufZeichnen(fertig); }

    var fertigGeladen = false, geaendert = 0, versuche = 0;
    /** Alles neu holen (nach einem Anruf); was dasteht, bleibt bis zur Antwort stehen, die Zeilen eines Moduls ohne Antwort auch danach. */
    function laden(leise) {
      var seit = geaendert, vorher = stand;
      var schluessel = JSON.stringify([k.wer, k.von, k.vorgang]);
      if (leise) delete speicher[schluessel];
      var s = holen(k), gezeigt = !!leise, los = setTimeout(function () { gezeigt = true; auf(); }, 400);
      var auf = function () { if (!gezeigt || leise || !s.stand || s.fertig) return; stand = s.stand; formZeichnen(); zeichnenAlles(false); anrufFragen(); };
      s.hoeren = auf;
      return s.lauf.then(function (alles) {
        clearTimeout(los);
        if (!alles) { if (!stand) [teil('offen'), teil('zuletzt')].forEach(function (p) { p.replaceChildren(el('p', 'pu-fehlt', 'Keine Verbindung zum Server. Bitte die Seite neu laden.')); }); else anrufFragen(); return; }
        // Inzwischen etwas gespeichert: Diese Antworten sind vielleicht älter
        if (leise && seit !== geaendert) return laden(true);
        if (leise && vorher) vorher.da.forEach(function (x) { if (alles.fehlt.indexOf(x.m.name) >= 0) alles.da.push(x); });
        stand = alles; fertigGeladen = true; if (!stand.fehlt.length) versuche = 0;
        formZeichnen(); zeichnenAlles(true); anrufFragen();
      });
    }

    // ---- Notiz oder Aufgabe. Das Formular entsteht einmal; kommt die Auswahl des Telefons später oder ändert sie sich, wechselt nur dieser Teil – Text und
    // Cursor bleiben, wo sie sind. Fällt das Telefon später aus, bleibt die Auswahl stehen: Aus einer Aufgabe würde sonst unbemerkt eine Notiz.
    var form = null, auswahl = null, bisher = '';
    function formZeichnen() {
      var x = stand.da.filter(function (y) { return y.j.aufgabe && (y.j.aufgabe.ziele || []).length; })[0] || null, art = JSON.stringify(x ? x.j.aufgabe : null);
      if (!form) formBauen();
      if (x && art !== bisher) { bisher = art; auswahl(x); }
      zettelZeichnen();
    }
    function formBauen() {
      var x = null, auf = null, wann = '', fuer = '', art = '', datum = null, sendungen = {};
      form = el('form', 'pu-form'); form.noValidate = true; form.setAttribute('data-nicht-merken', '1');
      var feld = el('textarea'), hinweis = el('small', 'muted', 'Keine Befunde – die gehören in die Akte.'), wer = el('div'), knopfS = el('button', 'primary', 'Speichern'), melden = el('p', 'pk-stand');
      feld.name = 'text'; feld.rows = 3; feld.placeholder = 'z. B. Hört schlecht, bitte laut sprechen'; feld.setAttribute('aria-label', 'Notiz oder Aufgabe'); feld.setAttribute('aria-describedby', hinweis.id = 'pu-hinweis');
      knopfS.type = 'submit'; melden.setAttribute('role', 'status');
      var pruefen = function () { feld.maxLength = wann === '' ? 200 : (auf.max || 1000); knopfS.disabled = feld.readOnly || !feld.value.trim(); };
      feld.addEventListener('input', pruefen);
      [feld, hinweis, wer, knopfS, melden].forEach(function (e) { form.appendChild(e); });
      /** Eine Reihe zum Antippen; genau eines ist gewählt. */
      var reihe = function (titel, werte, an, waehlen) {
        var r = el('div', 'pu-reihe'), chips = el('div', 'vg-chips'); r.appendChild(el('span', 'pu-frage', titel));
        chips.setAttribute('role', 'radiogroup'); chips.setAttribute('aria-label', titel);
        werte.forEach(function (w) {
          var l = el('label', 'vg-chip' + (w.id === an ? ' on' : '')), i = el('input'); i.type = 'radio'; i.name = titel; i.value = w.id; i.checked = w.id === an; if (w.titel) l.title = w.titel;
          i.addEventListener('change', function () { Array.prototype.forEach.call(chips.children, function (c) { c.classList.toggle('on', c === l); }); waehlen(w.id); });
          l.appendChild(i); l.appendChild(el('span', '', w.name)); chips.appendChild(l);
        });
        r.appendChild(chips); return r;
      };
      auswahl = function (modul) {
        x = modul; auf = x.j.aufgabe;
        var tag = datum ? datum.value : '', fokus = wer.contains(document.activeElement) ? document.activeElement : null, wem = el('div', 'pu-wem'), liste = null;
        var tageW = [{ id: '', name: 'nur Notiz' }].concat(auf.tage.map(function (t) { return { id: t.tag, name: t.text }; }), [{ id: 'datum', name: 'Datum …' }]);
        // Schon Gewähltes behalten; gibt es den Tag nicht mehr als Knopf (Mitternacht), steht er unter „Datum …“
        if (!tageW.some(function (t) { return t.id === wann; })) { tag = wann; wann = 'datum'; }
        if (!auf.ziele.some(function (z) { return z.id === fuer; })) fuer = auf.ziele[0].id;
        datum = el('input'); datum.type = 'date'; datum.min = auf.ab; datum.max = auf.bis; datum.value = tag; datum.setAttribute('aria-label', 'Datum'); datum.name = 'datum';
        var zeigen = function () { wem.hidden = wann === ''; datum.hidden = wann !== 'datum'; feld.placeholder = wann === '' ? 'z. B. Hört schlecht, bitte laut sprechen' : 'Was ist zu tun?'; pruefen(); };
        // Worum geht es? Ein Tipp auf die Art macht aus der Notiz ein Anliegen für heute, das unter „Anliegen“ richtig einsortiert ist.
        var arten = auf.arten || [], worum = arten.length ? reihe('Worum geht es?', arten, art, function (w) { art = w; if (wann === '') { wann = auf.tage[0].tag; tagWaehlen(); } zeigen(); }) : null;
        var tage = reihe('Bis wann?', tageW, wann, function (w) { wann = w; if (w === '') { art = ''; artWaehlen(); } else if (art === '' && arten.length) { art = arten[arten.length - 1].id; artWaehlen(); } zeigen(); if (w === 'datum') datum.focus(); });
        tage.appendChild(datum);
        var setzen = function (r, w) { Array.prototype.forEach.call(r ? r.querySelectorAll('.vg-chip') : [], function (c) { var i = c.querySelector('input'); i.checked = i.value === w; c.classList.toggle('on', i.checked); }); };
        var tagWaehlen = function () { setzen(tage, wann); }, artWaehlen = function () { setzen(worum, art); };
        var nah = auf.ziele.filter(function (z) { return z.art !== 'person'; }), andere = auf.ziele.filter(function (z) { return z.art === 'person'; });
        wem.appendChild(reihe('Für wen?', nah.map(function (z) { return { id: z.id, name: z.name, titel: z.titel || '' }; }), fuer, function (w) { fuer = w; if (liste) liste.value = ''; }));
        if (andere.length) {
          liste = el('select'); liste.name = 'andere'; liste.setAttribute('aria-label', 'Andere'); var o = el('option', '', 'Andere …'); o.value = ''; liste.appendChild(o);
          andere.forEach(function (z) { var p = el('option', '', z.name); p.value = z.id; liste.appendChild(p); });
          if (andere.some(function (z) { return z.id === fuer; })) liste.value = fuer;
          liste.addEventListener('change', function () {
            fuer = liste.value || nah[0].id;
            Array.prototype.forEach.call(wem.querySelectorAll('.vg-chip'), function (c) { var i = c.querySelector('input'); i.checked = i.value === fuer; c.classList.toggle('on', i.checked); });
          });
          wem.appendChild(liste);
        }
        wer.replaceChildren.apply(wer, [worum, tage, wem].filter(Boolean)); zeigen();
        if (fokus) Array.prototype.some.call(wer.querySelectorAll('input, select'), function (e) { if (e.name !== fokus.name || (e.type === 'radio' && e.value !== fokus.value)) return false; e.focus({ preventScroll: true }); return true; });
      };
      pruefen();
      form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        if (knopfS.disabled || !feld.value.trim()) return;
        if (wann === 'datum' && !datum.value) { melden.className = 'pk-stand schlecht'; melden.textContent = 'Bitte ein Datum wählen.'; datum.focus(); return; }
        var notiz = wann === '', inhalt = feld.value, modul = x, zeileR = form.querySelector('.rueck'); if (zeileR) zeileR.remove();
        // Eine Kennung je Eingabe: Dieselbe noch einmal legt nichts doppelt an, eine geänderte ist etwas Neues
        var tag = wann === 'datum' ? datum.value : wann, eingabe = JSON.stringify([inhalt, tag, notiz ? '' : fuer, art]), kennung = sendungen[eingabe] = sendungen[eingabe] || sendung();
        var ruf = function (daten) {
          daten.sendung = kennung;
          return notiz ? schicken('/patienten/karte', Object.assign({ modul: k.von, csrf: k.marke, rid: k.rid, patient: k.wer || {} }, daten), '', false)
            : schicken(modul.m.pfad + '/patient-karte', Object.assign({ patient: k.wer, umfang: 'uebersicht' }, daten), modul.m.csrf, false);
        };
        // Antwort übernehmen: neuer Zettel bzw. neue Zeile unter „Noch offen“ sofort, ohne die Seite neu zu laden. Das Modul steht nach einem leisen
        // Neuladen mit einem neuen Stand da, deshalb hier suchen.
        var nehmen = function (j) {
          geaendert++;
          if ('verzeichnis' in j) { stand.verzeichnis = j.verzeichnis; zettelZeichnen(); }
          if (!j.offen) return;
          var y = stand.da.filter(function (z) { return z.m.id === modul.m.id; })[0];
          if (!y) stand.da.push(y = modul);
          y.j.offen = j.offen; y.j.verlauf = j.verlauf; stand.fehlt = stand.fehlt.filter(function (n) { return n !== modul.m.name; });
          zeichnenAlles(fertigGeladen);
        };
        feld.readOnly = true; pruefen(); melden.className = 'pk-stand'; melden.textContent = 'Wird gespeichert …';
        ruf({ aktion: notiz ? 'notiz' : 'aufgabe', text: inhalt, wann: tag, fuer: fuer, art: art }).then(function (j) {
          sendungen = {}; feld.readOnly = false; feld.value = ''; pruefen(); if (!notiz) mehrOffen = true; nehmen(j);     // die neue Zeile nie hinter „Mehr anzeigen“
          melden.className = 'pk-stand gut'; melden.textContent = j.meldung || 'Gespeichert.';
          var q = j.rueckgaengig;
          if (!q || !q.aktion) return;
          var z = el('div', 'rueck'), zurueck = knopf('secondary mit-icon', 'zurueck', 'Rückgängig'), bis = Date.now() + (parseInt(q.sekunden, 10) || 5) * 1000, misslungen = false, laeuft = false;
          z.appendChild(el('span', '', melden.textContent)); z.appendChild(zurueck); form.appendChild(z); melden.textContent = '';
          var ende = function () {
            if (laeuft || !z.isConnected) return;
            z.remove(); if (!misslungen) return;
            // Ob es doch angekommen ist, zeigt der neue Stand
            melden.textContent = 'Rückgängig hat nicht geklappt. ' + (notiz ? 'Der Notizzettel steht hier darunter und lässt sich dort entfernen.' : 'Die Aufgabe steht unter „Noch offen“ und lässt sich dort öffnen.');
            laden(true);
          };
          P.rueckZeit(zurueck, q.sekunden, ende);
          zurueck.addEventListener('click', function () {
            zurueck.disabled = laeuft = true;
            ruf({ aktion: q.aktion, kennung: q.kennung }).then(function (w) {
              z.remove(); nehmen(w); melden.className = 'pk-stand gut'; melden.textContent = 'Zurückgenommen.';
              if (!feld.value.trim()) { feld.value = inhalt; pruefen(); feld.focus(); }
            }, function (f) {
              laeuft = false; melden.className = 'pk-stand schlecht';
              if (!f.unklar) { z.remove(); melden.textContent = f.message; return; }
              // Keine klare Antwort: noch einmal versuchen lassen, solange der Server es annimmt
              misslungen = true; zurueck.disabled = false; melden.textContent = 'Noch nicht zurückgenommen: keine Antwort. Bitte noch einmal „Rückgängig“ drücken.';
              setTimeout(ende, Math.max(0, bis - Date.now()));
            });
          });
        }, function (f) {
          feld.readOnly = false; pruefen(); melden.className = 'pk-stand schlecht';
          melden.textContent = f.unklar ? 'Unklar, ob es gespeichert wurde. „Speichern“ noch einmal drücken – es wird nichts doppelt.' : f.message;
        });
      });
      teil('notiz').replaceChildren(form, el('div', 'pu-zettel'));
    }
    function zettelZeichnen() {
      var platz = seite.querySelector('.pu-zettel'), n = (stand.verzeichnis && stand.verzeichnis.notizen) || [];
      platz.replaceChildren();
      n.forEach(function (x) {
        var z = el('div', 'pu-n'), t = el('p', '', x.text), f = el('div', 'pu-n-fuss'), weg = rund('loeschen', 'Notiz entfernen');
        weg.classList.add('rot'); weg.setAttribute('data-loeschen', 'Notiz entfernen?');
        weg.addEventListener('click', function () {
          weg.disabled = true;
          schicken('/patienten/karte', { modul: k.von, csrf: k.marke, rid: k.rid, patient: k.wer || {}, aktion: 'notiz-weg', kennung: String(x.id) }, '', false)
            .then(function (j) { geaendert++; stand.verzeichnis = j.verzeichnis; zettelZeichnen(); }, function (e) { weg.disabled = false; P.meldung(e.message, false); });
        });
        f.appendChild(el('small', '', 'Notizzettel von ' + x.wer + ', ' + x.wann)); f.appendChild(weg); z.appendChild(t); z.appendChild(f); platz.appendChild(z);
      });
    }

    // ---- „Ruft gerade an“: nur, wenn das Telefon das Feld meldet (Recht); leise alle paar Sekunden, solange die Seite zu sehen ist
    var uhr = 0, neuLaden = false;
    function anrufZeigen(a) { streifen.hidden = !a; streifen.replaceChildren(); if (a) { streifen.appendChild(P.symbol('anruf')); streifen.appendChild(el('strong', '', a.text)); if (a.wo) streifen.appendChild(el('span', '', a.wo)); } }
    function anrufFragen() {
      var x = stand.da.filter(function (y) { return 'anruf' in y.j; })[0];
      clearTimeout(uhr); if (!x) return;
      anrufZeigen(x.j.anruf);
      uhr = setTimeout(function () {
        if (document.hidden) { anrufFragen(); return; }
        schicken(x.m.pfad + '/patient-karte', { patient: k.wer, nur: 'anruf' }, x.m.csrf, true).then(function (j) {
          var vorher = !!x.j.anruf; x.j.anruf = j.anruf || null;
          // Gespräch zu Ende: Der Anruf steht jetzt unter „Zuletzt“. Hatte das Telefon beim letzten Laden nicht geantwortet, noch einmal alles holen.
          if (vorher && !x.j.anruf) neuLaden = true;
          else if (fertigGeladen && stand.fehlt.indexOf(x.m.name) >= 0 && versuche < 3) { versuche++; neuLaden = true; }
          if (neuLaden && fertigGeladen) { neuLaden = false; laden(true); } else anrufFragen();
        }, function () { anrufFragen(); });
      }, 3000);
    }
    // „Zum Verzeichnis“ kehrt zur Liste mit der Suche zurück, wenn man von dort kam. Der Suchtext steht nur im Verlauf dieses Tabs, nie in dieser Adresse.
    seite.querySelector('.pu-zurueck').addEventListener('click', function (e) {
      var N = window.navigation, hier = this.pathname, liste = function (u) { try { u = new URL(u); } catch (x) { return false; } return u.origin === location.origin && u.pathname === hier && !u.searchParams.get('id') && !u.searchParams.get('ansicht') && !u.searchParams.get('neu'); };
      if (e.ctrlKey || e.metaKey || e.shiftKey || e.button) return;
      if (N && N.entries && N.currentEntry) {
        for (var alle = N.entries(), i = N.currentEntry.index - 1; i >= 0; i--) {
          if (liste(alle[i].url)) { e.preventDefault(); N.traverseTo(alle[i].key); return; }
          if (!alle[i].url || new URL(alle[i].url).pathname !== hier) return;
        }
      } else if (liste(document.referrer) && history.length > 1) { e.preventDefault(); history.back(); }
    });
    laden(false);
  }
  Array.prototype.forEach.call(document.querySelectorAll('[data-ph-uebersicht]'), uebersicht);
})();
// Verzeichnis ohne geöffneten Eintrag: den Patienten dieses Tabs anbieten (Karte wie in den Modulen); „Übersicht“ fragt die Basis nach seinem Eintrag –
// Name und Patientennummer stehen dabei nur im Körper der Anfrage. Steht erst hier, weil patientKarte oben karteWer braucht.
(function () {
  var platz = document.querySelector('[data-ph-angebot]'), P = window.Praxisherz.patient, p = platz ? P.lesen() : null;
  if (!p || !p.name || !window.Praxisherz.patientKarte) return;
  var auf = document.createElement('button'); auf.type = 'button'; auf.className = 'pk-knopf secondary'; auf.appendChild(window.Praxisherz.symbol('verlauf')); auf.appendChild(document.createElement('span')).textContent = 'Übersicht'; auf.title = 'Übersicht des Patienten öffnen';
  var fragen = function (mehr) {
    return fetch('/patienten/karte', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(Object.assign({ modul: 'core', csrf: platz.getAttribute('data-ph-angebot'),
      patient: { nummer: p.nummer || '', vorname: p.vorname || '', nachname: p.nachname || p.name, geburtsdatum: p.geburtsdatum || '' } }, mehr || {})) }).then(function (r) { return r.json(); });
  };
  var melden = function (text) { return window.Praxisherz.meldung(text, false, platz); };
  /** Kein eindeutiger Eintrag: links gleich nach dem Namen suchen (er kommt dabei nicht in die Adresse der Seite) und das Aufnehmen anbieten. */
  var suchen = function () {
    var feld = document.querySelector('form.vz-suche input[name="q"]'), m = melden('Nicht eindeutig im Verzeichnis – links stehen die passenden Einträge.');
    if (feld) {
      if (feld.form.elements.filter) feld.form.elements.filter.remove();   // in allen suchen, sonst hieße es bei gesetztem Filter „steht noch nicht im Verzeichnis“
      feld.addEventListener('vz-gesucht', function (e) { if (m.isConnected && !e.detail) m.firstChild.textContent = 'Dieser Patient steht noch nicht im Verzeichnis.'; }, { once: true });
      feld.value = p.name; feld.dataset.still = '1'; feld.dispatchEvent(new Event('input', { bubbles: true }));
    }
    if (!/^0*[1-9]/.test(p.nummer || '') || !p.geburtsdatum) return;
    var neu = document.createElement('button'), reihe = document.createElement('span'); neu.type = 'button'; neu.className = 'small'; neu.textContent = 'Ins Verzeichnis aufnehmen'; reihe.className = 'meldung-wege';
    neu.addEventListener('click', function () {
      neu.disabled = true;
      fragen({ aktion: 'anlegen' }).then(function (j) {
        if (j.error) { melden(j.error); return; }
        if (!j.achtung && j.link) { location.href = j.link; return; }
        var x = melden(j.meldung || 'Das Aufnehmen war nicht möglich.');
        if (j.link) { var hin = document.createElement('a'); hin.className = 'ziel'; hin.href = j.link; hin.textContent = 'Eintrag ansehen'; x.append(' ', hin); }
      }).catch(function () { melden('Keine Verbindung zum Server.'); });
    });
    reihe.appendChild(neu); m.appendChild(reihe);
  };
  auf.addEventListener('click', function () {
    auf.disabled = true;
    fragen().then(function (j) {
      if (j.verzeichnis) { location.href = j.verzeichnis.uebersicht; return; }
      auf.disabled = false;
      if (j.error) melden(j.error); else suchen();
    }).catch(function () { auf.disabled = false; melden('Keine Verbindung zum Server.'); });
  });
  var weg = window.Praxisherz.patientWeg(), leer = platz.firstElementChild; weg.addEventListener('click', function () { P.vergessen(); if (leer) platz.replaceChildren(leer); else platz.replaceChildren(); });
  var g = /^(\d{4})-(\d{2})-(\d{2})$/.exec(p.geburtsdatum || '');
  platz.replaceChildren(window.Praxisherz.patientKarte({ name: p.name, nachname: p.nachname, vorname: p.vorname, info: [g ? 'geb. ' + g[3] + '.' + g[2] + '.' + g[1] : '', p.nummer ? 'Nr. ' + p.nummer : ''].filter(Boolean).join(' · '),
    t2med: !p.quelle, quelle: p.quelle, knoepfe: [auf, weg] }));
})();

// Heimpatient (Praxis → Verzeichnis): Wohnbereiche nur des gewählten Heims; am Eintrag des Heims „Bewohner hinzufügen“ über die gemeinsame Suche.
(function () {
  var heim = document.querySelector('select[data-vz-hw]'), hb = document.querySelector('.vz-heim select[data-vz-hb]');
  if (heim && hb) (function () {
    var gruppen = Array.prototype.slice.call(hb.querySelectorAll('optgroup'));
    var zeigen = function () {
      var war = hb.value, da = false;
      gruppen.forEach(function (g) { if (g.getAttribute('data-heim') === heim.value) { hb.appendChild(g); da = true; } else g.remove(); });
      hb.value = war; if (hb.selectedIndex < 0) hb.value = '0';
      hb.closest('label').hidden = !da;
    };
    heim.addEventListener('change', zeigen); zeigen();
  })();
  var f = document.querySelector('form[data-vz-bewohner]');
  if (f) (function () {
    var feld = f.querySelector('[data-vz-bsuche]'), daten = f.querySelector('[data-vz-bdaten]');
    window.Praxisherz.telefonbuchSuche(feld, { nach: feld.closest('label'), waehlen: function (t) {
      f.elements.patient.value = t.rid; f.querySelector('[data-vz-bname]').textContent = [t.nachname, t.vorname].filter(Boolean).join(', ');
      daten.hidden = false; feld.value = ''; f.elements.zimmer.focus();
    } });
  })();
})();

// Ausdruck aus T2med einem Patienten zuordnen (Praxis → Hausbesuche → Zuordnen): suchen, wählen, dann erst „Zuordnen“
(function () {
  var f = document.querySelector('form[data-bd-form]'), feld = f && f.querySelector('[data-bd-suche]');
  if (!feld) return;
  var wahl = f.querySelector('[data-bd-gewaehlt]');
  window.Praxisherz.telefonbuchSuche(feld, { waehlen: function (t) {
    f.elements.rid.value = t.rid;
    wahl.querySelector('span').textContent = [t.nachname, t.vorname].filter(Boolean).join(', ') + (t.geburt ? ', geb. ' + t.geburt.split('-').reverse().join('.') : '');
    wahl.hidden = false; feld.value = ''; wahl.querySelector('button').focus();
  } });
})();

// Recall (Praxis → Recall): „fällig ab“ folgt dem Anlass, beim Einlesen rechnet die Vorschau für den gewählten Anlass neu; Felder je Art des Anlasses.
// „Anrufen“ wählt sofort; „Patient vormerken“ sucht beim Tippen wie überall und bietet den Patienten dieses Tabs an.
(function () {
  var PH = window.Praxisherz;
  document.addEventListener('click', function (e) {
    var k = e.target.closest ? e.target.closest('button[data-rc-anrufen]') : null;
    if (k) PH.anrufen(k.getAttribute('data-rc-anrufen'), k);
  });
  var suche = document.querySelector('form[data-rc-suche]');
  if (suche) (function () {
    var feld = suche.querySelector('input[name="q"]'), anlass = suche.querySelector('input[name="anlass"]'), knopf = suche.querySelector('button[type="submit"]'), p = PH.patient && PH.patient.lesen(), m = null;
    var hin = function (rid) { location.href = suche.getAttribute('action') + '?neu=1&rid=' + encodeURIComponent(rid) + (anlass ? '&anlass=' + encodeURIComponent(anlass.value) : ''); };
    var s = PH.telefonbuchSuche(feld, { nach: feld.closest('label'), waehlen: function (t) { hin(t.rid); }, ohne: function (satz) { if (m && m.isConnected) m.textContent = satz; } });
    knopf.hidden = true;
    if (!p || !p.name) return;
    var b = document.createElement('button'), t = document.createElement('span'); b.type = 'button'; b.className = 'secondary mit-icon rc-dieser'; t.textContent = p.name + ' vormerken';
    b.append(PH.symbol('person'), t);
    b.addEventListener('click', function () {
      b.disabled = true;
      fetch('/patienten/karte', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ modul: 'core', csrf: suche.getAttribute('data-rc-suche'),
        patient: { nummer: p.nummer || '', vorname: p.vorname || '', nachname: p.nachname || p.name, geburtsdatum: p.geburtsdatum || '' } }) })
        .then(function (r) { return r.json(); }).then(function (j) {
          var rid = j.verzeichnis && (/[?&]id=([1-9][0-9]*)/.exec(j.verzeichnis.link) || [])[1];
          if (rid) { hin(rid); return; }
          b.disabled = false; m = PH.meldung(j.error || 'Nicht eindeutig im Verzeichnis – unter dem Suchfeld stehen die passenden Einträge.', false, b);
          if (!j.error) { feld.value = p.name; feld.focus(); s.suchen(); }
        }).catch(function () { b.disabled = false; PH.meldung('Keine Verbindung zum Server.', false, b); });
    });
    suche.insertBefore(b, suche.firstChild);
  })();
  var wahl = document.querySelector('[data-rc-anlass]'), tag = document.querySelector('[data-rc-faellig]');
  if (wahl) wahl.addEventListener('change', function () {
    var ein = wahl.closest('[data-rc-einlesen]'), o = wahl.options[wahl.selectedIndex];
    if (ein) { location.href = ein.getAttribute('data-rc-einlesen') + (wahl.value ? '&anlass=' + encodeURIComponent(wahl.value) : ''); return; }
    if (tag && o && o.getAttribute('data-faellig')) tag.value = o.getAttribute('data-faellig');
    var titel = document.querySelector('[data-rc-titel]');            // mit Vorlauf ist das Datum der Termin, erinnert wird vorher
    if (titel && o && o.getAttribute('data-titel')) titel.textContent = o.getAttribute('data-titel');
  });
  document.addEventListener('click', function (e) {                   // Abstände und „Passt zum Alter“ füllen nur die Felder, gespeichert wird mit „Vormerken“
    var c = e.target.closest ? e.target.closest('[data-rc-datum], [data-rc-nimm]') : null;
    if (!c) return;
    if (c.hasAttribute('data-rc-datum')) tag.value = c.getAttribute('data-rc-datum');
    else { wahl.value = c.getAttribute('data-rc-nimm'); wahl.dispatchEvent(new Event('change', { bubbles: true })); }
    c.parentElement.querySelectorAll('.vg-chip').forEach(function (x) { x.classList.toggle('on', x === c); });
  });
  var art = document.querySelector('[data-rc-art]');
  if (art) {
    var zeigen = function () { document.querySelectorAll('[data-rc-nur]').forEach(function (e) { e.hidden = e.getAttribute('data-rc-nur') !== art.value; }); };
    art.addEventListener('change', zeigen); zeigen();
  }
})();

// Hausbesuche (Praxis → Hausbesuche): Eingaben speichern sich von selbst, Orte in Reihenfolge der Fahrt ziehen, anrufen, Karte öffnen.
(function () {
  var PH = window.Praxisherz, handy = !!(window.matchMedia && window.matchMedia('(pointer: coarse)').matches), GELESEN = 'ph-karte-hinweis';
  // Anrufen: Am Handy wählt der tel:-Link selbst; am PC das Telefon dieses Arbeitsplatzes (steht nur da, wenn die Person wählen darf).
  document.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('a[data-hb-ruf]') : null;
    if (!a || handy || !document.querySelector('.menu-app[data-modul="telefon"]')) return;
    e.preventDefault(); PH.anrufen(a.getAttribute('href').slice(4), a, true);
  });
  // Karte: Hinaus geht nur die Adresse und nur nach dem Tipp, nie ein Name. Beim ersten Mal steht das vorher da.
  function karte(adresse) {
    var q = encodeURIComponent(adresse), ua = navigator.userAgent;
    if (/Android/i.test(ua)) { location.href = 'geo:0,0?q=' + q; return; }
    window.open(/iPhone|iPad|iPod/i.test(ua) || (/Macintosh/.test(ua) && handy) ? 'https://maps.apple.com/?q=' + q : 'https://www.openstreetmap.org/search?query=' + q, '_blank', 'noopener,noreferrer');
  }
  function gelesen() { try { return localStorage.getItem(GELESEN) === '1'; } catch (f) { return false; } }
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('button[data-hb-karte]') : null;
    if (!b) return;
    var adresse = b.getAttribute('data-hb-karte');
    if (gelesen()) { karte(adresse); return; }
    var alt = document.querySelector('.hb-hinweis'); if (alt) alt.remove();
    var box = document.createElement('div'), p = document.createElement('p'), ja = document.createElement('button'), nein = document.createElement('button');
    box.className = 'hb-hinweis'; box.setAttribute('role', 'group'); box.setAttribute('aria-label', 'Karte öffnen');
    p.textContent = 'Die Karte öffnet ein Dienst im Internet. Er bekommt nur diese Adresse, nie den Namen: ' + adresse;
    ja.type = nein.type = 'button'; ja.className = 'primary'; ja.textContent = 'Karte öffnen'; nein.className = 'secondary'; nein.textContent = 'Abbrechen';
    ja.addEventListener('click', function () { try { localStorage.setItem(GELESEN, '1'); } catch (f) { /* dann beim nächsten Mal wieder */ } box.remove(); karte(adresse); b.focus({ preventScroll: true }); });
    nein.addEventListener('click', function () { box.remove(); b.focus({ preventScroll: true }); });
    box.append(p, ja, nein); (b.closest('.hb-knoepfe, .hb-ortkopf, .hb-schnell') || b).insertAdjacentElement('afterend', box);
    ja.focus({ preventScroll: true }); if (box.scrollIntoView) box.scrollIntoView({ block: 'nearest' });
  });
  // „Rezept“, „Labor“ … ins Feld für die Anmeldung schreiben
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('button[data-hb-dazu]') : null, f = b && document.getElementById(b.getAttribute('data-hb-dazu'));
    if (!f) return;
    var teile = f.value.split(',').map(function (t) { return t.trim(); }).filter(Boolean), t = b.textContent, i = teile.indexOf(t);
    if (i >= 0) teile.splice(i, 1); else teile.push(t);
    f.value = teile.join(', ').slice(0, f.maxLength > 0 ? f.maxLength : 300);
    f.dispatchEvent(new Event('input', { bubbles: true })); f.dispatchEvent(new Event('change', { bubbles: true }));
  });
  document.querySelectorAll('.hb-form').forEach(function (f) {
    f.addEventListener('change', function () { f.querySelectorAll('label.vg-chip').forEach(function (l) { l.classList.toggle('on', l.querySelector('input:not([type="hidden"])').checked); }); });
    var frei = f.querySelector('.hb-frei input:not([type="radio"])');
    // Jetzt als dringend gekennzeichnet: bestellt ist er gerade eben, ändern lässt es sich gleich darunter
    var dr = f.querySelector('input[name="dringend"]'), best = f.querySelector('input[name="bestellt"]');
    if (dr && best) dr.addEventListener('change', function () { if (dr.checked && !best.value) { var j = new Date(); best.value = new Date(j.getTime() - j.getTimezoneOffset() * 60000).toISOString().slice(0, 16); } });
    if (frei) frei.addEventListener('input', function () { frei.closest('label').querySelector('input[type="radio"]').checked = true; f.dispatchEvent(new Event('change')); });
  });
  var form = document.getElementById('hb-form');
  if (form) (function () {
    var stand = form.querySelector('[data-hb-stand]'), uhr = 0, lauf = Promise.resolve(), zuletzt = null;
    var bild = function () { var d = new FormData(form); Array.from(d.keys()).forEach(function (n) { if (/^(datum|csrf|id|vorher\[.*)$/.test(n)) d.delete(n); }); return new URLSearchParams(d).toString(); };
    var sichern = function () {
      clearTimeout(uhr);
      if (bild() === zuletzt) return;
      lauf = lauf.then(function () {
        var jetzt = bild(), d = new FormData(form);
        if (jetzt === zuletzt) return null;
        d.append('aktion', 'speichern'); d.append('still', '1'); stand.textContent = 'Wird gespeichert …';
        return fetch(form.getAttribute('action'), { method: 'POST', credentials: 'same-origin', body: new URLSearchParams(d) }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) {
          if (!r.ok || !j.ok) throw new Error(j.error || 'Nicht gespeichert (HTTP ' + r.status + ').');
          // Ab jetzt zählt das Gespeicherte als „vorher“: Sonst gälte Zurückändern als „hier hat niemand etwas geändert“
          Object.keys(j.vorher || {}).forEach(function (k) { var v = form.querySelector('input[name="vorher[' + k + ']"]'); if (v) v.value = j.vorher[k]; });
          if (j.ziffern && PH.zfTauschen) PH.zfTauschen(document.getElementById('ziffern'), j.ziffern);          // z. B. „Dringend“ oder die Bestellzeit geändert
          zuletzt = jetzt; stand.textContent = 'Gespeichert'; stand.classList.remove('schlecht');
        }); }).catch(function (f) { stand.textContent = f.message === 'Failed to fetch' || /NetworkError|Load failed/.test(f.message) ? 'Keine Verbindung. Bitte noch einmal „Speichern“.' : f.message; stand.classList.add('schlecht'); });
      });
    };
    // „Tag übernehmen“ erst, wenn ein anderer Tag dasteht; die Liste daneben zieht beim nächsten Laden nach
    var datum = form.querySelector('input[name="datum"]'), nehmen = form.querySelector('button[value="tag:datum"]');
    if (datum && nehmen) { var zeigen = function () { nehmen.hidden = !datum.value || datum.value === datum.defaultValue; }; zeigen(); datum.addEventListener('input', zeigen); }
    zuletzt = bild();
    form.addEventListener('input', function () { clearTimeout(uhr); uhr = setTimeout(sichern, 1200); });
    form.addEventListener('change', function (e) { if (!e.target || e.target.name !== 'datum') { clearTimeout(uhr); uhr = setTimeout(sichern, 150); } });
    form.addEventListener('submit', function () { clearTimeout(uhr); });
    window.addEventListener('beforeunload', function (e) { if (bild() !== zuletzt && !form.phWeg) { e.preventDefault(); e.returnValue = ''; } });
    form.addEventListener('submit', function () { form.phWeg = true; });
  })();
  // Dokumentation am Besuch: speichert beim Tippen, Textbausteine zum Antippen, „In die Akte schreiben“ über das Modul Telefon.
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('button[data-hb-baustein]') : null, f = b && document.getElementById(b.getAttribute('data-hb-baustein'));
    if (!f) return;
    // Steht der Baustein schon als eigene Zeile da, nimmt der zweite Tipp ihn wieder heraus
    var t = b.getAttribute('data-text'), zeilen = f.value === '' ? [] : f.value.split('\n'), i = zeilen.indexOf(t);
    if (i >= 0) zeilen.splice(i, 1); else zeilen.push(t);
    var neu = zeilen.join('\n');
    if (f.maxLength > 0 && neu.length > f.maxLength) return;
    f.value = neu; f.dispatchEvent(new Event('input', { bubbles: true }));
    if (i < 0 && /\s$/.test(t)) { f.focus(); f.setSelectionRange(neu.length, neu.length); }          // „Wunde: “ – gleich weiterschreiben
  });
  /** Aktion der Seite Hausbesuche im Hintergrund; wirft mit verständlichem Text. */
  var basis = function (felder) {
    var d = new URLSearchParams(Object.assign({ still: '1' }, felder));
    // keepalive: läuft zu Ende, auch wenn jemand inzwischen die Seite verlässt (der Browser erlaubt das bis 64 KB)
    return fetch('/verwaltung/hausbesuche', { method: 'POST', credentials: 'same-origin', body: d, keepalive: d.toString().length < 60000 }).catch(function () { throw new Error('Keine Verbindung zu Praxisherz. Ihr Text steht noch hier.'); }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (r.ok && (j.ok || j.kennung)) return j;
        // Nach dem Abmelden kommt statt der Antwort die Anmeldeseite: Das ist nicht gespeichert
        var f = new Error(j.error || (r.redirected ? 'Nicht gespeichert: Sie sind abgemeldet. Bitte in einem zweiten Tab anmelden, dann hier noch einmal speichern.' : 'Nicht gespeichert (HTTP ' + r.status + ').')); f.antwort = j; throw f;
      });
    });
  };
  var telefon = function (marke, koerper) {
    return fetch('/telefon/besuch-akte', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Praxisherz-Csrf': marke }, body: JSON.stringify(koerper) }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) { if (r.ok && j.stand) return j; var f = new Error(j.error || 'Das Modul Telefon antwortet nicht (HTTP ' + r.status + ').'); f.abgelehnt = r.status >= 400 && r.status < 500; throw f; });
    });
  };
  /** Ergebnis des Moduls in der Dokumentation festhalten und die Seite neu zeigen. */
  var vermerken = function (csrf, id, kennung, j) {
    return basis({ csrf: csrf, id: id, aktion: 'doku-stand', doku: kennung, stand: j.stand, text: j.text || '' }).then(function () { location.hash = 'doku'; location.reload(); return null; });
  };
  /** Paket ans Modul. Lehnt es ab (Recht, Sitzung), ist sicher nichts geschrieben. Bleibt die Antwort aus, bleibt die Dokumentation gesperrt; nach dem Neuladen fragt die Seite nach. */
  var schreiben = function (csrf, id, marke, paket) {
    return telefon(marke, Object.assign({ befehl: 'schreiben' }, paket)).then(function (j) { return vermerken(csrf, id, paket.kennung, j); }, function (f) {
      if (f.abgelehnt) return vermerken(csrf, id, paket.kennung, { stand: 'offen', text: f.message });
      location.hash = 'doku'; location.reload(); return null;
    });
  };
  document.querySelectorAll('form[data-hb-doku]').forEach(function (form) {
    var stand = form.querySelector('[data-hb-stand]'), uhr = 0, lauf = null, laufBild = '', konflikte = {}, schlecht = false;
    var wert = function (n) { return form.elements[n] ? form.elements[n].value : ''; }, felder = Array.prototype.filter.call(form.elements, function (f) { return /^(anamnese|befund|therapie|notiz|rr|puls|spo2|temp|bz)$/.test(f.name); });
    var bild = function () { return JSON.stringify(felder.map(function (f) { return f.name in konflikte ? null : f.value; })); }, zuletzt = bild(), vorher = {};
    // Nach einem Fehler der Seite stehen Eingaben da, die noch nicht gespeichert sind
    felder.forEach(function (f) { vorher[f.name] = wert('vorher[' + f.name + ']'); if (f.value !== vorher[f.name]) zuletzt = ''; });
    var sagen = function (t, rot) { stand.textContent = t; schlecht = !!rot; stand.classList.toggle('schlecht', schlecht); };
    var daten = function () {
      var d = { csrf: wert('csrf'), id: wert('id'), aktion: 'doku-speichern', doku: wert('doku') };
      felder.forEach(function (f) { if (!(f.name in konflikte)) { d[f.name] = f.value; d['vorher[' + f.name + ']'] = vorher[f.name]; } });
      return d;
    };
    /** Antwort übernehmen. j.fremd = Felder, die inzwischen jemand anders geändert hat und diese Seite nicht: Der neue Text muss auch hier stehen, sonst überschriebe ihn das nächste Speichern. */
    var uebernehmen = function (j, gesendet) {
      var rein = bild() === laufBild;
      Object.keys(j.vorher || {}).forEach(function (k) {
        if (k in konflikte) return;
        if (j.fremd && k in j.fremd) { if (form.elements[k].value !== gesendet[k]) return; form.elements[k].value = j.fremd[k]; }          // gerade hier weitergetippt: fragt beim nächsten Speichern nach
        vorher[k] = j.vorher[k];
      });
      zuletzt = rein ? bild() : '';          // währenddessen Getipptes ist noch nicht gespeichert
      if ('doku' in j) form.elements.doku.value = j.doku;
      if ('n' in j) form.elements.n.value = j.n;
    };
    /** Zwei haben dasselbe Feld geändert: beide Fassungen zeigen, eine Person entscheidet. Bis dahin wird dieses Feld nicht gespeichert. */
    var fragen = function (name, anderer) {
      var feld = form.elements[name], platz = feld.closest('[data-hb-dokufeld]') || feld.parentNode, alt = form.querySelector('[data-hb-konflikt="' + name + '"]');
      if (alt) alt.remove();
      konflikte[name] = anderer;
      var box = document.createElement('div'), p = document.createElement('p'), t = document.createElement('p'), k = document.createElement('div');
      box.className = 'hb-frage'; box.setAttribute('role', 'group'); box.setAttribute('data-hb-konflikt', name); box.setAttribute('aria-label', 'Zwei haben hier etwas geändert');
      p.textContent = 'Jemand hat hier inzwischen etwas anderes gespeichert:'; t.className = 'hb-text'; t.textContent = anderer === '' ? '(leer)' : anderer; k.className = 'uw-knoepfe';
      var knopf = function (text, neu) {
        var b = document.createElement('button'); b.type = 'button'; b.className = 'secondary'; b.textContent = text;
        b.addEventListener('click', function () { delete konflikte[name]; vorher[name] = anderer; box.remove(); feld.value = neu(); zuletzt = ''; sichern(); });
        k.append(b);
      };
      if (feld.tagName === 'TEXTAREA' && anderer !== '') knopf('Beides behalten', function () { return anderer + '\n' + feld.value; });
      knopf('Meinen Text nehmen', function () { return feld.value; });
      knopf('Den anderen nehmen', function () { return anderer; });
      box.append(p, t, k); platz.insertAdjacentElement(platz.tagName === 'LABEL' ? 'afterend' : 'beforeend', box);
    };
    var sichern = function () {
      clearTimeout(uhr);
      if (lauf) return lauf.then(sichern);
      if (bild() === zuletzt) return Promise.resolve(!schlecht);
      var gesendet = daten(); laufBild = bild(); sagen('Wird gespeichert …');
      lauf = basis(gesendet).then(function (j) { uebernehmen(j, gesendet); sagen(j.doku ? 'Gespeichert' : ''); return true; }, function (f) {
        var j = f.antwort || {};
        if (j.andere) { var rein = bild() === laufBild; Object.keys(j.andere).forEach(function (k) { fragen(k, j.andere[k]); }); if (rein) laufBild = bild(); uebernehmen(j, gesendet); }
        sagen(f.message, true); return false;
      }).then(function (gut) { lauf = null; return gut; });
      return lauf;
    };
    form.addEventListener('input', function () { clearTimeout(uhr); uhr = setTimeout(sichern, 1200); });
    form.addEventListener('change', function () { clearTimeout(uhr); uhr = setTimeout(sichern, 150); });
    form.addEventListener('submit', function (e) { e.preventDefault(); zuletzt = Object.keys(konflikte).length ? zuletzt : ''; sichern(); });
    /** Rest beim Weggehen mitgeben; false = etwas ginge verloren. */
    var mitgeben = function () {
      if (Object.keys(konflikte).length) return false;
      if (lauf) return bild() === laufBild;          // läuft auch ohne die Seite zu Ende (keepalive)
      if (bild() === zuletzt) return true;
      if (schlecht || !navigator.sendBeacon || !navigator.sendBeacon('/verwaltung/hausbesuche', new URLSearchParams(Object.assign({ still: '1' }, daten())))) return false;
      zuletzt = bild(); return true;
    };
    // Weg von der Seite („Besuch erledigt“, anderer Patient): Rest noch mitgeben. Läuft gerade etwas, scheiterte es oder steht eine Frage da, fragt der Browser nach.
    window.addEventListener('beforeunload', function (e) {
      if (mitgeben()) return;
      e.preventDefault(); e.returnValue = '';
    });
    // Am Handy gibt es „beforeunload“ oft nicht: beim Wechsel in eine andere App gleich speichern, beim Schließen den Rest mitgeben
    window.addEventListener('pagehide', mitgeben);
    document.addEventListener('visibilitychange', function () { if (document.hidden && !Object.keys(konflikte).length) sichern(); });
    window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });
    var knopf = form.querySelector('button[data-hb-akte]');
    if (knopf) knopf.addEventListener('click', function () {
      if (knopf.disabled) return;
      var sperren = function (an) { knopf.disabled = an; felder.forEach(function (f) { f.readOnly = an; }); form.querySelectorAll('button[data-hb-baustein]').forEach(function (b) { b.disabled = an; }); };
      sperren(true);          // was ab jetzt getippt würde, ginge nicht mit
      var csrf = wert('csrf'), id = wert('id'), marke = knopf.getAttribute('data-hb-akte');
      sichern().then(function (gut) { return gut && bild() !== zuletzt ? sichern() : gut; }).then(function (gut) {
        if (!gut || Object.keys(konflikte).length) { sperren(false); return null; }
        sagen('Wird in die Akte geschrieben …');
        return basis({ csrf: csrf, id: id, aktion: 'doku-bereit', doku: wert('doku'), n: wert('n') }).then(function (paket) { return schreiben(csrf, id, marke, paket); });
      }).catch(function (f) { sperren(false); sagen(f.message, true); });
    });
  });
  document.querySelectorAll('[data-hb-akte-stand]').forEach(function (box) {
    var a = function (n) { return box.getAttribute(n); }, marke = a('data-modul'), war = a('data-hb-akte-stand'), stand = box.querySelector('[data-hb-stand]'), mal = 0, seit = Date.now() - 1000 * Number(a('data-alter'));
    if (!marke) return;
    var sagen = function (f) { stand.textContent = f.message === 'Failed to fetch' ? 'Keine Verbindung. Bitte die Seite neu laden.' : f.message; stand.classList.add('schlecht'); };
    var fragen = function () {
      telefon(marke, { befehl: 'stand', kennung: a('data-doku') }).then(function (j) {
        // „offen“ heißt hier: Das Modul hat nie etwas bekommen oder es ist sicher gescheitert
        // Gerade erst geklickt (anderer PC): Das Paket kann noch auf dem Weg zum Modul sein
        var frisch = war === 'schreibt' && j.stand === 'offen' && Date.now() - seit < 30000;
        if (j.stand !== 'schreibt' && j.stand !== war && !frisch) return vermerken(a('data-csrf'), a('data-id'), a('data-doku'), j);
        if (++mal < 60) setTimeout(fragen, mal < 10 ? 3000 : 15000);
        return null;
      }).catch(sagen);
    };
    if (war !== 'unklar') fragen();
    box.querySelectorAll('button[data-hb-akte-antwort]').forEach(function (b) {
      b.addEventListener('click', function () {
        box.querySelectorAll('button').forEach(function (x) { x.disabled = true; });
        var ja = b.getAttribute('data-hb-akte-antwort') === 'ja', csrf = a('data-csrf'), id = a('data-id'), kennung = a('data-doku');
        telefon(marke, { befehl: ja ? 'ja' : 'nein', kennung: kennung }).then(function (j) {
          if (ja || j.stand !== 'offen') return vermerken(csrf, id, kennung, j);
          return basis({ csrf: csrf, id: id, aktion: 'doku-stand', doku: kennung, stand: 'offen', text: '' }).then(function () { return basis({ csrf: csrf, id: id, aktion: 'doku-bereit', doku: kennung, n: a('data-n') }); })
            .then(function (paket) { return schreiben(csrf, id, marke, paket); });
        }).catch(function (f) { box.querySelectorAll('button').forEach(function (x) { x.disabled = false; }); sagen(f); });
      });
    });
  });
  document.querySelectorAll('[data-hb-orte]').forEach(function (l) {
    if (['heute', 'woche'].indexOf(l.getAttribute('data-hb-orte')) < 0 || l.children.length < 2 || !PH.ziehen) return;
    Array.prototype.forEach.call(l.children, function (z) { z.querySelector('.hb-ortkopf').insertBefore(PH.griff('Ziehen oder Alt + Pfeil: Reihenfolge der Fahrt'), z.querySelector('.hb-ortkopf').firstChild); });
    var csrf = document.querySelector('.hb-raster input[name="csrf"]');
    PH.ziehen(l, { zeile: '.hb-ort', griff: '.zieh-griff', nurGriff: true, name: function (z) { return z.querySelector('.hb-ortname strong').textContent.replace(/^\d+\.\s*/, ''); }, fertig: function (x) {
      var fokus = document.activeElement;
      l.insertBefore(x.zeile, x.vor);
      if (fokus && x.zeile.contains(fokus)) fokus.focus();
      var d = new URLSearchParams({ csrf: csrf ? csrf.value : '', aktion: 'reihe', still: '1', abschnitt: l.getAttribute('data-hb-orte') });
      Array.prototype.forEach.call(l.children, function (z, i) { d.append('orte[]', z.getAttribute('data-ort')); z.querySelector('.hb-nr').textContent = (i + 1) + '.'; });
      Array.prototype.forEach.call(l.children, function (z, i) { var k = z.querySelectorAll('.hb-schieben button'); if (k.length === 2) { k[0].disabled = i === 0; k[1].disabled = i === l.children.length - 1; } });
      fetch('/verwaltung/hausbesuche', { method: 'POST', credentials: 'same-origin', body: d }).then(function (r) { if (!r.ok) throw new Error(); }).catch(function () { PH.meldung('Die Reihenfolge ist nicht gespeichert. Bitte die Seite neu laden.', false, l); });
    } });
  });
})();

// Ziffern zum Hausbesuch (ZiffernSeite.php): Jeder Klick ist ein Absendeknopf. Hier tauscht sich danach nur die Karte aus; Aufgeklapptes, Fokus und Stelle bleiben.
(function () {
  var PH = window.Praxisherz, lauf = Promise.resolve();
  function klapp(k) { return Array.prototype.filter.call(k.querySelectorAll('details[data-zf-klapp]'), function (d) { return d.open; }).map(function (d) { return d.getAttribute('data-zf-klapp'); }); }
  PH.zfTauschen = function (karte, html) {
    if (!karte) return;
    var auf = klapp(karte), a = document.activeElement, t = new DOMParser().parseFromString(html, 'text/html'), feld = a && karte.contains(a) ? [a.getAttribute('form') || '', a.value || '', a.getAttribute('data-zf-an'), a.getAttribute('aria-label') || a.textContent] : null;
    var neu = t.querySelector('[data-zf]');          // die Karte so, wie die Basis sie zeichnet; Skripte darin liefen nie
    if (!neu) return;
    neu = document.importNode(neu, true);
    auf.forEach(function (n) { var d = neu.querySelector('details[data-zf-klapp="' + n + '"]'); if (d) d.open = true; });
    karte.replaceWith(neu);
    if (!feld) return;
    // Derselbe Knopf heißt nach dem Klick anders (an ↔ ab): zuerst die Ziffer, dann der Befehl ohne Wert, dann die Beschriftung
    var k = Array.prototype.slice.call(neu.querySelectorAll('button')), stamm = function (b) { return (b.getAttribute('form') || '') + '|' + b.value.split(':').slice(0, 2).join(':').replace(/^ein:.*/, 'ein'); };
    var ziel = (feld[2] && k.find(function (b) { return b.getAttribute('data-zf-an') === feld[2]; })) || k.find(function (b) { return b.value === feld[1] && b.value !== ''; })
      || k.find(function (b) { return b.value && stamm(b) === feld[0] + '|' + feld[1].split(':').slice(0, 2).join(':').replace(/^ein:.*/, 'ein') && b.textContent === feld[3]; }) || k.find(function (b) { return /^ein:/.test(feld[1]) && /^ein:/.test(b.value) && b.getAttribute('form') === feld[0]; });
    if (ziel) ziel.focus({ preventScroll: true });
  };
  document.addEventListener('submit', function (e) {
    var f = e.target, knopf = e.submitter;
    if (!f.matches || !f.matches('form[data-zf-form]')) return;
    var karte = f.closest('[data-zf]');
    if (!karte) return;
    e.preventDefault();
    var d = new URLSearchParams(new FormData(f)), id = karte.id;
    if (knopf && knopf.name) d.set(knopf.name, knopf.value);
    d.set('still', '1');
    if (knopf && knopf.getAttribute('role') === 'checkbox') knopf.setAttribute('aria-checked', knopf.getAttribute('aria-checked') === 'true' ? 'false' : 'true');          // sofort sichtbar
    karte.setAttribute('aria-busy', 'true');
    lauf = lauf.then(function () {
      return fetch(f.getAttribute('action'), { method: 'POST', credentials: 'same-origin', body: d }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) {
        if (j.html) PH.zfTauschen(document.getElementById(id), j.html);          // auch bei einem Fehler: dann mit dem Stand von jetzt
        var tab = document.querySelector('.start-tools a[href$="ansicht=ziffern"]'), z = tab && tab.querySelector('.zaehler');
        if (z && j.html) { z.textContent = j.offen; z.hidden = !j.offen; }
        if (!r.ok || !j.html) throw new Error(j.error || 'Nicht gespeichert (HTTP ' + r.status + '). Bitte die Seite neu laden.');
      }); }).catch(function (f2) {
        var da = document.getElementById(id);
        da.removeAttribute('aria-busy');
        if (knopf && knopf.getAttribute('role') === 'checkbox' && da.contains(knopf)) knopf.setAttribute('aria-checked', knopf.getAttribute('aria-checked') === 'true' ? 'false' : 'true');
        PH.meldung(f2.message === 'Failed to fetch' || /NetworkError|Load failed/.test(f2.message) ? 'Keine Verbindung. Nicht gespeichert.' : f2.message, false, da.querySelector('.zf-fuss') || da.lastElementChild);
      });
    });
  });
  // „Jetzt erheben“: Der Fragebogen öffnet sich mit diesem Patienten; gewählt wird er erst mit dem Klick.
  document.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('a[data-zf-patient]') : null;
    if (a && PH.patient) try { PH.patient.oeffnen(JSON.parse(a.getAttribute('data-zf-patient'))); } catch (f) { /* unlesbar: dann ohne Patient */ }
  });
})();

// „Anhören“ (data-hoeren = Adresse des Tons): ein Klick spielt, der nächste hält an; immer nur ein Ton zugleich.
(function () {
  var ton = null, knopf = null;
  function text(k, t) { var s = k.querySelector('span'); if (s) s.textContent = t; }
  function ende(t) { if (ton) { ton.pause(); ton = null; } if (knopf) { text(knopf, t || 'Anhören'); knopf.removeAttribute('aria-pressed'); knopf = null; } }
  document.addEventListener('click', function (e) {
    var k = e.target.closest && e.target.closest('[data-hoeren]');
    if (!k) return;
    var war = knopf === k;
    ende();
    if (war) return;
    knopf = k; ton = new Audio(k.getAttribute('data-hoeren'));
    text(k, 'Anhalten'); k.setAttribute('aria-pressed', 'true');
    var dieser = ton;
    ton.addEventListener('ended', function () { if (ton === dieser) ende(); });
    ton.addEventListener('error', function () { if (ton === dieser) ende('Nicht abspielbar'); });
    ton.play().catch(function () { if (ton === dieser) ende('Nicht abspielbar'); });
  });
})();

// Hilfe: Bilder groß zeigen (data-bild-gross am Link zum Bild) und den gerade gelesenen Abschnitt in der Inhaltsliste kennzeichnen.
(function () {
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[data-bild-gross]');
    if (!a || e.ctrlKey || e.metaKey || e.shiftKey || typeof HTMLDialogElement === 'undefined') return;   // sonst öffnet der Link das Bild in einem neuen Tab
    e.preventDefault();
    var d = document.createElement('dialog'), klein = a.querySelector('img'), b = document.createElement('img');
    d.className = 'bild-gross';
    b.src = a.href; b.alt = klein ? klein.alt : '';
    d.setAttribute('aria-label', 'Bild groß; mit Esc oder Klick schließen'); d.tabIndex = -1;
    d.appendChild(b);
    d.addEventListener('click', function () { d.close(); });
    d.addEventListener('close', function () { d.remove(); a.focus(); });
    document.body.appendChild(d);
    d.showModal();
  });
  // Drucken: nur der aufgeklappte Weg; ist noch keiner gewählt, alle (sonst fehlte auf dem Papier ein ganzer Teil).
  var zuMachen = [];
  window.addEventListener('beforeprint', function () {
    if (document.querySelector('.hilfe-weg[open]')) return;
    zuMachen = Array.prototype.slice.call(document.querySelectorAll('.hilfe-weg'));
    zuMachen.forEach(function (d) { d.open = true; });
  });
  window.addEventListener('afterprint', function () { zuMachen.forEach(function (d) { d.open = false; }); zuMachen = []; });
  var links = Array.prototype.slice.call(document.querySelectorAll('.hilfe-inhalt a[href^="#"]'));
  if (!links.length || !window.IntersectionObserver) return;
  var sichtbar = {};
  var seher = new IntersectionObserver(function (liste) {
    liste.forEach(function (x) { sichtbar[x.target.id] = x.isIntersecting; });
    var an = links.filter(function (l) { return sichtbar[l.getAttribute('href').slice(1)]; })[0];
    if (an) links.forEach(function (l) { if (l === an) l.setAttribute('aria-current', 'true'); else l.removeAttribute('aria-current'); });
  }, { rootMargin: '0px 0px -60% 0px' });
  links.forEach(function (l) { var z = document.getElementById(l.getAttribute('href').slice(1)); if (z) seher.observe(z); });
})();

/*
 * Notfallruf an alle PCs (Notruf.php; Entwurf A, Raumauswahl aus Entwurf B). Nur mit body[data-notruf-stand] (Einrichtung → Arbeitsplätze → Notfallruf).
 * „Notfall“ und „Leise“ ([data-notruf]) lösen nach einer Sekunde Halten aus (Maus, Finger, Leertaste oder Enter). Ob etwas los ist, sagt ein winziger
 * Datei-Stand (notruf-takt.js, alle 1,5 Sekunden, ohne PHP); erst wenn er sich ändert, holt die Seite die Lage (GET /notruf).
 * Alles hängt am Gerät: Dieselbe Lage zeigt der Praxisherz-Agent dieses PCs; zeigt er den Ruf schon, bleibt der Browser stumm.
 */
(function () {
  'use strict';
  var b = document.body, datei = b && b.getAttribute('data-notruf-stand');
  if (!datei || !window.fetch) return;
  var marke = b.getAttribute('data-notruf-marke'), raumHier = b.getAttribute('data-notruf-raum') || '', HALTEN = 1000;
  var P = window.Praxisherz, sym = P.symbol, leiste = document.querySelector('aside.side');
  var rufe = [], raeume = null, gemeldet = {}, gesehen = {}, selbst = {}, vorbeiGezeigt = {}, senden = null, unten = null, fenster = null, lauf = null, tafel = null, punkt = null, bild = '', hakt = false;
  var klein = window.matchMedia('(max-width: 760px)');
  function el(t, k, text) { var x = document.createElement(t); if (k) x.className = k; if (text !== undefined) x.textContent = text; return x; }
  function mit(x) { for (var i = 1; i < arguments.length; i++) if (arguments[i]) x.appendChild(arguments[i]); return x; }
  function knopf(text, klasse, fn, symbol) {
    var k = el('button', klasse + (symbol ? ' mit-icon' : '')); k.type = 'button';
    if (symbol) k.appendChild(sym(symbol));
    k.appendChild(document.createTextNode(text)); k.addEventListener('click', function () { fn(k); });
    return k;
  }
  function uhr(ms) { var s = Math.max(0, Math.floor(ms / 1000)); return Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2); }
  function wo(r) { return r.raum; }

  // ---- Server ----
  var folge = 0, angewandt = 0, holt = false, wieder = false;
  function bitte(koerper) {
    var nr = ++folge, ab = window.AbortController ? new AbortController() : null, t = setTimeout(function () { if (ab) ab.abort(); }, 4000);
    var o = { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' }, signal: ab ? ab.signal : undefined };
    if (koerper) { o.method = 'POST'; o.headers['Content-Type'] = 'application/json'; o.headers['X-Praxisherz-Csrf'] = marke; o.body = JSON.stringify(koerper); }
    if (!koerper || koerper.aktion === 'gezeigt') o.headers['X-Praxisherz-Hintergrund'] = '1';
    return fetch('/notruf', o).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, status: r.status, j: j }; }); })
      .then(function (a) {
        clearTimeout(t);
        if (a.j && a.j.marke) marke = a.j.marke;
        // Eine Antwort, die von einer jüngeren überholt wurde, zeigt einen alten Stand: Ein beendeter Notfall käme sonst wieder.
        if (a.j && a.j.rufe) { if (nr > angewandt) { angewandt = nr; anwenden(a.j); } else if (koerper && koerper.aktion !== 'gezeigt') holen(); }
        return a;
      }, function (e) { clearTimeout(t); throw e; });
  }
  function holen() {
    if (holt) { wieder = true; return; }
    holt = true; wieder = false;
    function nochmal() { holt = false; setTimeout(holen, 2000); }
    bitte(null).then(function (a) { if (a.status >= 500 || a.status === 429) { nochmal(); return; } holt = false; if (wieder) holen(); }, nochmal);
  }
  function tun(aktion, r, mehr) {
    var k = { aktion: aktion, id: r.id };
    if (mehr) Object.keys(mehr).forEach(function (n) { k[n] = mehr[n]; });
    return bitte(k).then(function (a) { if (!a.ok) hinweis((a.j && a.j.error) || 'Das hat nicht geklappt.'); return a; }, function () { hinweis('Keine Verbindung zum Server.'); });
  }
  function beenden(r, aktion) {
    selbst[r.id] = true;
    tun(aktion, r).then(function (a) {
      if (a && a.ok) P.rueckgaengig((aktion === 'fehlalarm' ? 'Fehlalarm' : 'Beendet') + ': ' + wo(r) + '.', function () { tun('weiter', r); }, 20);
    });
  }

  // ---- Auslösen ----
  function ausloesen(art, raum, bestaetigt) {
    var versuch = 0;
    senden = art; hakt = false; zeichnen();
    setTimeout(function () { if (senden) { hakt = true; zeichnen(); } }, 2500);   // hängt die Leitung, steht der Rat früh da
    (function los() {
      var k = { aktion: 'ausloesen', art: art, raum: raum || '' };
      if (bestaetigt) k.bestaetigt = true;
      bitte(k).then(function (a) {
        // Marke der Seite veraltet (in einem anderen Tab neu angemeldet): neue holen und gleich noch einmal, statt „bitte neu laden“ im Notfall
        if (a.status === 403 && versuch === 0) { versuch++; return bitte(null).then(los); }
        senden = null;
        if (a.ok && a.j.nachfrage) { zeichnen(); nachfrage(art, raum); return; }
        if (!a.ok) throw new Error((a.j && a.j.error) || '');
        if (raum) try { localStorage.setItem('ph-notruf-raum', raum); } catch (e) { /* ohne Speicher */ }
        zeichnen();
      }).catch(function (e) {
        if (senden !== null && ++versuch < 3) { hakt = true; zeichnen(); setTimeout(los, 700); return; }
        senden = null; zeichnen(); gescheitert(art, e && e.message);
      });
    })();
  }
  function start(art) { if (raumHier) ausloesen(art, ''); else raumWahl(art, function (raum) { ausloesen(art, raum); }); }
  function gescheitert(art, grund) {
    var t = tafelAuf(art === 'laut' ? 'Der Ruf ging nicht hinaus' : 'Nicht gesendet');
    t.appendChild(el('p', '', (grund && !/JSON|fetch|abort/i.test(grund) ? grund + ' ' : '') + (art === 'laut' ? 'Bitte laut rufen oder 112 wählen.' : 'Bei Gefahr 110 wählen.')));
    t.appendChild(mit(el('p', 'nf-reihe'), knopf('Noch einmal', 'primary', function () { tafelZu(); start(art); }), knopf('Schließen', 'secondary', tafelZu)));
  }
  function nachfrage(art, raum) {
    var t = tafelAuf('Noch einmal rufen?');
    t.appendChild(el('p', '', 'In den letzten 10 Minuten wurde hier schon mehrmals gerufen.'));
    t.appendChild(mit(el('p', 'nf-reihe'), knopf(art === 'laut' ? 'Ja, Notfall' : 'Ja, leise rufen', 'nf-ja', function () { tafelZu(); ausloesen(art, raum, true); }), knopf('Abbrechen', 'secondary', tafelZu)));
  }

  // Eine Sekunde halten. Loslassen, Wegziehen oder Verlassen bricht ab; der Knopf sagt dann, wie es geht.
  function halten(k) {
    var art = k.getAttribute('data-notruf'), t = 0, von = null, text = k.querySelector('[data-notruf-text]'), vorher = text && text.textContent, zurueck = 0;
    function an(e) {
      if (t || senden) return;
      if (e && e.pointerId !== undefined && k.setPointerCapture) try { k.setPointerCapture(e.pointerId); } catch (x) { /* ohne */ }
      von = e && e.pointerType === 'touch' ? [e.clientX, e.clientY] : null;   // ein Finger, der rollt, hält nicht
      clearTimeout(zurueck); k.classList.add('haelt'); if (text) text.textContent = 'weiter halten …';
      t = setTimeout(function () { t = 0; k.classList.remove('haelt'); if (text) text.textContent = vorher; if (art === 'laut' && navigator.vibrate) try { navigator.vibrate(80); } catch (x) { /* ohne */ } start(art); }, HALTEN);
    }
    function aus() {
      if (!t) return;
      clearTimeout(t); t = 0; k.classList.remove('haelt');
      if (art === 'leise' && eigen('leise')) { if (text) text.textContent = vorher; leiseKarte(); return; }
      if (text) { text.textContent = '1 Sekunde halten'; }
      k.classList.add('kurz'); zurueck = setTimeout(function () { k.classList.remove('kurz'); }, 1800);
    }
    k.addEventListener('pointerdown', function (e) { if (e.button === 0) an(e); });
    k.addEventListener('pointermove', function (e) { if (!t) return; var r = k.getBoundingClientRect(); if (von && Math.abs(e.clientX - von[0]) + Math.abs(e.clientY - von[1]) > 25) aus(); else if (e.clientX < r.left - 20 || e.clientX > r.right + 20 || e.clientY < r.top - 20 || e.clientY > r.bottom + 20) aus(); });
    ['pointerup', 'pointercancel', 'blur'].forEach(function (n) { k.addEventListener(n, aus); });
    k.addEventListener('contextmenu', function (e) { e.preventDefault(); });
    k.addEventListener('keydown', function (e) { if (e.key !== ' ' && e.key !== 'Enter') return; e.preventDefault(); if (!e.repeat) an(null); });
    k.addEventListener('keyup', function (e) { if (e.key === ' ' || e.key === 'Enter') { e.preventDefault(); aus(); } });
  }
  function eigen(art) { return rufe.filter(function (r) { return r.eigen && (!art || r.art === art); })[0] || null; }

  // ---- Raumauswahl ----
  function tafelAuf(titel) {
    tafelZu();
    tafel = el('dialog', 'nf-tafel'); tafel.setAttribute('aria-label', titel);
    var zu = knopf('', 'ib', tafelZu); zu.appendChild(sym('schliessen')); zu.title = 'Schließen'; zu.setAttribute('aria-label', 'Schließen');
    tafel.appendChild(mit(el('div', 'nf-tafel-kopf'), el('h2', '', titel), zu));
    tafel.addEventListener('close', function () { var d = tafel; if (d) { tafel = null; d.remove(); zeichnen(); } });
    document.body.appendChild(tafel);
    if (tafel.showModal) tafel.showModal(); else tafel.setAttribute('open', '');
    zeichnen();
    return tafel;
  }
  function tafelZu() { if (!tafel) return; var d = tafel; tafel = null; if (d.close) try { d.close(); } catch (e) { /* schon zu */ } if (unten && unten.parentNode === d) document.body.appendChild(unten); d.remove(); zeichnen(); }
  function raumWahl(art, fn, jetziger) {
    var t = tafelAuf('Wo wird Hilfe gebraucht?'), gitter = el('div', 'nf-raeume'), zuletzt = '';
    if (!jetziger) try { zuletzt = localStorage.getItem('ph-notruf-raum') || ''; } catch (e) { /* ohne */ }
    t.classList.add(art);
    function fuellen() {
      while (gitter.firstChild) gitter.removeChild(gitter.firstChild);
      var liste = (raeume || []).slice();
      if (zuletzt && liste.indexOf(zuletzt) >= 0) liste.splice(liste.indexOf(zuletzt), 1); else zuletzt = '';
      function kachel(raum, k, klein2) {
        var x = el('button', 'nf-raum' + (k ? ' ' + k : '')); x.type = 'button'; if (k === 'hier') x.appendChild(sym(art === 'laut' ? 'warnung' : 'glocke'));
        x.appendChild(mit(el('span'), el('strong', '', raum), klein2 ? el('small', '', klein2) : null));
        x.addEventListener('click', function () { tafelZu(); fn(raum); }); gitter.appendChild(x);
      }
      if (zuletzt) kachel(zuletzt, 'hier', 'zuletzt gewählt');
      liste.forEach(function (r) { if (r !== jetziger) kachel(r); });
      if (!jetziger) kachel('Raum unbekannt', 'ohne', art === 'leise' ? 'erscheint dann an allen PCs' : '');
    }
    t.appendChild(gitter);
    t.appendChild(mit(el('p', 'nf-112'), sym('info'), el('span', '', art === 'laut' ? 'Ersetzt nicht den Notruf 112.' : 'Bei Gefahr 110 wählen.')));
    fuellen();
    fetch('/notruf?raeume=1', { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Praxisherz-Hintergrund': '1' } }).then(function (r) { return r.json(); })
      .then(function (j) { if (j.raeume) { raeume = j.raeume; try { zuletzt = jetziger ? '' : localStorage.getItem('ph-notruf-raum') || ''; } catch (e) { /* ohne */ } if (tafel === t) fuellen(); } }).catch(function () { /* „Raum unbekannt“ bleibt */ });
  }

  // ---- Lage anzeigen ----
  function anwenden(l) {
    var jetzt = Date.now();
    rufe = l.rufe.map(function (r) { r.seitMs = jetzt - r.seit * 1000; r.bisMs = jetzt + r.rest * 1000; return r; });
    if (l.raum !== undefined && l.raum !== raumHier) raumHier = l.raum;
    if (l.aus && knoepfe) { knoepfe.remove(); knoepfe = null; }   // eben ausgeschaltet: kein Knopf, der nichts mehr bewirkt
    (l.vorbei || []).forEach(function (v) {
      if (vorbeiGezeigt[v.id]) return;
      vorbeiGezeigt[v.id] = true;
      if (selbst[v.id] || !gesehen[v.id] || (v.eigen && v.art === 'leise')) return;   // am leise rufenden PC verschwindet nur der grüne Punkt
      hinweis((v.ausgang === 'fehlalarm' ? 'Fehlalarm' : 'Beendet') + ': ' + v.raum + (v.name ? ' (' + v.name + ')' : ''), true);
    });
    rufe.forEach(function (r) { gesehen[r.id] = true; delete vorbeiGezeigt[r.id]; });
    zeichnen();
    melden();
  }
  /** „Erreicht“ heißt: zu sehen oder zu hören. Ein verborgener Tab (hinter einem anderen Programm) zählt nur, wenn sein Ton wirklich läuft, beim leisen Ruf nie. */
  function melden() {
    var sichtbar = document.visibilityState !== 'hidden', hoerbar = !!tk && tk.state === 'running';
    var neu = rufe.filter(function (r) { return !r.eigen && !gemeldet[r.id] && (sichtbar || (hoerbar && r.art !== 'leise')); }).map(function (r) { gemeldet[r.id] = true; return r.id; });
    if (neu.length) bitte({ aktion: 'gezeigt', ids: neu }).catch(function () { neu.forEach(function (id) { delete gemeldet[id]; }); });
  }
  function kommen(r, klasse) {
    if (!r.kommt.length) return null;
    var d = el('div', klasse || 'nf-kommt');
    r.kommt.forEach(function (n) { d.appendChild(mit(el('p'), sym('haken'), el('span', '', n + ' kommt'))); });
    return d;
  }
  function zeit(r, vor, nach) { var s = el('span', 'nf-zeit', (vor || '') + uhr(Date.now() - r.seitMs) + (nach || '')); s.setAttribute('data-seit', r.seitMs); s.setAttribute('data-vor', vor || ''); s.setAttribute('data-nach', nach || ''); return s; }
  function kommeKnopf(r, klasse) { return r.ich ? knopf('Doch nicht', 'secondary', function () { tun('doch-nicht', r); }) : knopf('Ich komme', klasse, function (k) { k.disabled = true; tun('komme', r); }, 'haken'); }

  /** Am rufenden Gerät: Kasten in der Leiste statt der Knöpfe (am Handy und in der schmalen Leiste schwebend). */
  function eigenerKasten(r) {
    var x = el('section', 'nf-lauf'); x.setAttribute('aria-label', 'Ihr Notfallruf');
    if (!r) { x.appendChild(mit(el('div', 'nf-kopf'), sym('warnung'), mit(el('div'), el('strong', '', 'Ruf wird gesendet …'), hakt ? el('small', '', 'Keine Antwort. Bitte laut rufen oder 112 wählen.') : null))); return x; }
    x.appendChild(mit(el('div', 'nf-kopf'), sym('warnung'), mit(el('div'), el('strong', '', 'Notfall läuft'), mit(el('small'), document.createTextNode(wo(r) + ' · '), zeit(r)))));
    var i = el('div', 'nf-in');
    mit(i, kommen(r));
    var e = r.gesamt ? r.erreicht + ' von ' + r.gesamt + ' anderen PCs erreicht' : (r.weitere ? '' : 'Kein anderer PC mit Praxisherz-Agent');
    if (r.weitere) e += (e ? ', dazu ' : '') + r.weitere + (r.weitere === 1 ? ' offene Seite' : ' offene Seiten');
    i.appendChild(el('p', 'nf-klein', (r.fertig || r.erreicht === r.gesamt ? e : 'Wird zugestellt … ' + e) + '.' + (r.fehlt.length ? ' Nicht erreicht: ' + r.fehlt.join(', ') + '.' : '')));
    i.appendChild(el('p', 'nf-klein nf-stark', 'Ersetzt nicht den Notruf 112.'));
    i.appendChild(mit(el('p', 'nf-reihe'), knopf('Beendet', 'secondary', function () { beenden(r, 'beendet'); }), knopf('Fehlalarm', 'secondary', function () { beenden(r, 'fehlalarm'); })));
    i.appendChild(knopf('Anderer Raum', 'link', function () { raumWahl('laut', function (raum) { tun('raum', r, { raum: raum }); }, r.raum); }));
    x.appendChild(i);
    return x;
  }
  /** Leiser Ruf am rufenden Gerät: erst nach einem kurzen Klick auf „Leise“, sonst nur der grüne Punkt. */
  var leiseOffen = false;
  function leiseKarte() { leiseOffen = !leiseOffen; bild = ''; zeichnen(); }
  function eigenLeise(r) {
    var x = el('section', 'nf-lauf leise'), i = el('div', 'nf-in');
    i.appendChild(kommen(r) || el('p', 'nf-klein', r.erreicht + ' von ' + r.gesamt + ' PCs erreicht.'));
    i.appendChild(mit(el('p', 'nf-reihe'), knopf('Beendet', 'secondary', function () { leiseOffen = false; beenden(r, 'beendet'); }), knopf('Raum', 'secondary', function () { raumWahl('leise', function (raum) { tun('raum', r, { raum: raum }); }, r.raum); })));
    x.appendChild(i);
    return x;
  }
  /** Großes Fenster (Notfall) an den anderen Geräten. */
  function gross(r) {
    var x = el('section', 'nf-fen');
    x.appendChild(mit(el('div', 'nf-oben'), mit(el('span', 'nf-rund'), sym('warnung')), mit(el('div'), el('p', 'nf-art', 'Notfall'), el('p', 'nf-ort', wo(r)),
      mit(el('p', 'nf-wer'), document.createTextNode((r.name ? r.name + ' ruft' : 'Am PC ausgelöst') + ' · seit '), zeit(r, '', ' Minuten')))));
    mit(x, kommen(r, 'nf-kommt gross'));
    x.appendChild(mit(el('div', 'nf-tun'), kommeKnopf(r, 'primary nf-komme'), knopf('Ton aus', 'secondary', function () { tun('ton-aus', r); }, 'ton-aus'), knopf('Beendet', 'secondary', function () { beenden(r, 'beendet'); })));
    x.appendChild(el('p', 'nf-fuss', 'Ersetzt nicht den Notruf 112. Erreicht nur PCs, an denen Praxisherz läuft.'));
    return x;
  }
  /** Kleine Karte rechts unten: leiser Ruf, Notfall nach „Ton aus“ oder „Ich komme“, Probealarm. */
  function karte(r) {
    var probe = r.art === 'probe', leise = r.art === 'leise', x = el('section', 'nf-karte ' + r.art);
    x.appendChild(mit(el('div', 'nf-kopf'), sym(leise ? 'glocke' : 'warnung'), mit(el('div'), el('strong', '', probe ? 'Probealarm' : (leise ? 'Bitte leise kommen' : 'Notfall')), el('p', 'nf-raumname', probe ? 'Es ist nichts passiert' : wo(r))), probe ? null : zeit(r)));
    var i = el('div', 'nf-in');
    if (!probe) i.appendChild(el('p', '', (r.name ? r.name + ' ruft.' : 'Am PC ausgelöst.') + (leise ? ' Bei Gefahr 110 wählen.' : '')));
    mit(i, kommen(r));
    i.appendChild(probe ? mit(el('p', 'nf-reihe'), knopf('Gesehen', 'secondary', function () { tun('ton-aus', r); }))
      : mit(el('p', 'nf-reihe'), kommeKnopf(r, 'primary'), knopf('Beendet', 'secondary', function () { beenden(r, 'beendet'); })));
    x.appendChild(i);
    return x;
  }
  function hinweis(text, gut) {
    stapel();
    var h = mit(el('p', 'nf-hinweis-kurz' + (gut ? ' gut' : '')), el('span', '', text)); h.setAttribute('role', gut ? 'status' : 'alert');
    unten.appendChild(h); setTimeout(function () { h.remove(); }, gut ? 6000 : 9000);
  }
  /** Behälter rechts unten; steht ein anderes Fenster der Seite offen, gehört er hinein – sonst ließe er sich nicht anklicken. */
  function stapel() {
    if (!unten) { unten = el('div', 'nf-stapel'); unten.setAttribute('aria-live', 'assertive'); }
    var offen = null;
    try { offen = [].filter.call(document.querySelectorAll('dialog[open]'), function (d) { return d !== fenster && d.matches(':modal'); }).pop() || null; } catch (e) { /* ältere Browser */ }
    var ziel = offen || document.body;
    if (unten.parentNode !== ziel) ziel.appendChild(unten);
  }
  function zeichnen() {
    var jetzt = Date.now();
    var alle = rufe.length;
    rufe = rufe.filter(function (r) { return r.bisMs > jetzt; });
    if (rufe.length < alle) holen();   // Zeit um – oder nur die Uhr dieses PCs gestellt: Der Server entscheidet
    var laute = rufe.filter(function (r) { return !r.eigen && r.art === 'laut' && !r.still; }), meinLaut = eigen('laut'), meinLeise = eigen('leise');
    var toent = laute;
    if (tafel) laute = [];   // wer hier gerade selbst ruft (Raumauswahl, „ging nicht hinaus“), wird nicht verdeckt: solange nur die Karte, der Ton läuft
    var kleine = rufe.filter(function (r) { return !r.eigen && laute.indexOf(r) < 0 && !(r.art === 'probe' && r.still); });
    if (!meinLeise) leiseOffen = false;
    ton(toent, kleine);
    if (kleine.length) stapel();
    var neu = JSON.stringify([rufe.map(function (r) { return [r.id, r.art, r.raum, r.kommt, r.ich, r.still, r.erreicht, r.gesamt, r.weitere, r.fehlt, r.fertig]; }), senden, hakt, leiseOffen, !!tafel, klein.matches]);
    if (neu === bild) return;
    bild = neu;
    // Punkt am Logo (am Handy am Knopf „Leise“): der leise Ruf ist unterwegs
    if (punkt) { punkt.remove(); punkt = null; }
    if (meinLeise || senden === 'leise') {
      punkt = el('span', 'nf-punkt' + (senden === 'leise' ? ' offen' : '')); punkt.title = 'gesendet';
      var amKnopf = document.querySelector('.nf-leise'), logo = leiste && leiste.querySelector('.brand .mark'); (klein.matches || !logo ? amKnopf || document.body : logo).appendChild(punkt);
    }
    // Kasten am rufenden Gerät
    if (lauf) { lauf.remove(); lauf = null; }
    var kn = document.querySelector('.nf-knoepfe'), schwebt = klein.matches || !leiste || leiste.classList.contains('schmal');
    if (meinLaut || senden === 'laut') lauf = eigenerKasten(meinLaut); else if (meinLeise && leiseOffen) lauf = eigenLeise(meinLeise);
    if (lauf) { lauf.classList.toggle('schwebt', schwebt); if (schwebt || !kn) document.body.appendChild(lauf); else kn.insertAdjacentElement('afterend', lauf); }
    if (kn) kn.classList.toggle('ruft', !!(meinLaut || senden === 'laut'));
    // Karten rechts unten
    if (unten) [].slice.call(unten.querySelectorAll('.nf-karte')).forEach(function (k) { k.remove(); });
    kleine.forEach(function (r) { unten.insertBefore(karte(r), unten.firstChild); });
    // Großes Fenster
    if (!laute.length) { if (fenster) { var f = fenster; fenster = null; if (f.close) try { f.close(); } catch (e) { /* schon zu */ } f.remove(); } return; }
    if (!fenster) {
      fenster = el('dialog', 'nf-decke'); fenster.setAttribute('role', 'alertdialog'); fenster.setAttribute('aria-label', 'Notfall'); fenster.tabIndex = -1;
      fenster.addEventListener('cancel', function (e) { e.preventDefault(); rufe.forEach(function (r) { if (!r.eigen && r.art === 'laut' && !r.still) tun('ton-aus', r); }); });
      document.body.appendChild(fenster);
      if (fenster.showModal) fenster.showModal(); else fenster.setAttribute('open', '');
    }
    while (fenster.firstChild) fenster.removeChild(fenster.firstChild);
    laute.forEach(function (r) { fenster.appendChild(gross(r)); });
    fenster.focus();   // kein Knopf bekommt den Fokus: Wer gerade tippt, darf nicht aus Versehen „Ich komme“ melden
  }

  // ---- Ton: je Browser nur ein Tab; schweigt, sobald der Agent dieses PCs den Ruf zeigt ----
  var tk = null, tonUhr = 0, ich = String(Math.random()).slice(2), geprobt = {};
  /** fn, sobald der Browser Ton erlaubt (sonst erst nach dem nächsten Klick auf der Seite); bis dahin nimmt dieser Tab keinem anderen den Ton weg. */
  function mitTon(fn) {
    try {
      var K = window.AudioContext || window.webkitAudioContext;
      if (!tk && K) tk = new K();
      if (!tk) return;
      if (tk.state === 'running') fn(); else tk.resume().then(function () { fn(); melden(); }, function () { /* ohne Ton */ });
    } catch (e) { /* ohne Ton */ }
  }
  function klang(folge, laut) {
    var k = tk;
    folge.forEach(function (t) {
      var o = k.createOscillator(), g = k.createGain(), ab = k.currentTime + t[1];
      o.type = 'square'; o.frequency.value = t[0];
      g.gain.setValueAtTime(0.0001, ab); g.gain.exponentialRampToValueAtTime(laut, ab + 0.02); g.gain.setValueAtTime(laut, ab + t[2] - 0.04); g.gain.exponentialRampToValueAtTime(0.0001, ab + t[2]);
      o.connect(g); g.connect(k.destination); o.start(ab); o.stop(ab + t[2] + 0.02);
    });
  }
  function meinTab() {
    try {
      var x = (localStorage.getItem('ph-notruf-ton') || '').split('|');
      if (x[0] !== ich && Date.now() - (parseInt(x[1], 10) || 0) < 3000 && document.visibilityState !== 'visible') return false;
      if (x[0] !== ich && Date.now() - (parseInt(x[1], 10) || 0) < 1300) return false;
      localStorage.setItem('ph-notruf-ton', ich + '|' + Date.now());
    } catch (e) { /* ohne Speicher spielt jeder Tab */ }
    return true;
  }
  var zuletztTon = 0;
  function alarm() { mitTon(function () { if (tonUhr && Date.now() - zuletztTon > 800 && meinTab()) { zuletztTon = Date.now(); klang([[880, 0, 0.32], [660, 0.36, 0.32]], 0.35); b.setAttribute('data-notruf-ton', String((parseInt(b.getAttribute('data-notruf-ton'), 10) || 0) + 1)); } }); }
  function ton(laute, kleine) {
    var an = laute.some(function (r) { return !r.agent; });
    if (an && !tonUhr) { tonUhr = setInterval(alarm, 1000); alarm(); } else if (!an && tonUhr) { clearInterval(tonUhr); tonUhr = 0; }
    kleine.forEach(function (r) { if (r.art === 'probe' && !geprobt[r.id]) { geprobt[r.id] = true; if (!r.agent) mitTon(function () { if (meinTab()) klang([[660, 0, 0.25]], 0.2); }); } });
  }

  // ---- Takt ----
  function stand(s) { if (s !== '-' || rufe.length) holen(); }
  var takt = 1500, arbeiter = null;
  function ohneArbeiter() {
    var letzter = null, i = setInterval(f, takt);
    function f() { fetch('/notruf-stand/' + datei, { cache: 'no-store', credentials: 'omit' }).then(function (r) { if (r.status === 404) clearInterval(i); return r.ok ? r.text() : (r.status === 404 ? 'aus' : null); }).then(function (t) { if (t !== null && t !== letzter) { letzter = t; stand(t); } }).catch(function () { /* nächstes Mal */ }); }
    f(); document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') f(); });
  }
  try {
    arbeiter = new Worker(b.getAttribute('data-notruf-takt'));
    arbeiter.onmessage = function (e) { stand(String(e.data)); };
    arbeiter.onerror = function () { arbeiter.terminate(); ohneArbeiter(); };
    arbeiter.postMessage({ datei: datei, takt: takt });
  } catch (e) { ohneArbeiter(); }
  // Uhrzeiten laufen lassen; am rufenden Gerät nachsehen, wer erreicht ist (nach zehn Sekunden seltener)
  var n = 0;
  setInterval(function () {
    if (!rufe.length) return;
    n++;
    [].forEach.call(document.querySelectorAll('.nf-zeit[data-seit]'), function (z) { z.textContent = z.getAttribute('data-vor') + uhr(Date.now() - Number(z.getAttribute('data-seit'))) + z.getAttribute('data-nach'); });
    var m = eigen();
    if (m && n % (Date.now() - m.seitMs < 12000 ? 2 : 10) === 0) holen(); else zeichnen();
    melden();
  }, 1000);
  // Am Handy ist die Seitenleiste zu: Die Knöpfe schweben dann über der unteren Leiste.
  var knoepfe = document.querySelector('.nf-knoepfe'), merker = document.createComment('');
  if (knoepfe) knoepfe.parentNode.insertBefore(merker, knoepfe);
  function platz() { if (knoepfe) { if (klein.matches) document.body.appendChild(knoepfe); else merker.parentNode.insertBefore(knoepfe, merker.nextSibling); } }
  platz();
  [].forEach.call(document.querySelectorAll('[data-notruf]'), halten);
  klein.addEventListener && klein.addEventListener('change', function () { platz(); bild = ''; zeichnen(); });

  // Ergebnis des Probealarms auf der Einstellungsseite: nachladen, bis es feststeht
  (function probe() {
    var s = document.querySelector('[data-notruf-probe]');
    if (!s) return;
    setTimeout(function () {
      fetch(location.pathname + location.search, { credentials: 'same-origin', headers: { 'X-Praxisherz-Hintergrund': '1' } }).then(function (r) { return r.text(); }).then(function (t) {
        var neu = new DOMParser().parseFromString(t, 'text/html').getElementById('probe');
        if (neu) s.replaceWith(neu);
        probe();
      }).catch(probe);
    }, 1500);
  })();
})();

/* Entfernung und Wegegeldzone bei der Anschrift: Seite im Hintergrund nachladen, bis die Zeile fertig ist (selten, höchstens etwa zwei Minuten); nur die Zeile wird getauscht.
   Eintragen von Hand ohne Neuladen: Ungespeichertes im Eintrag daneben bleibt stehen. */
(function () {
  var pausen = [2, 2, 3, 5, 8, 15, 30, 60], lauf = 0;
  function lesen(t) { return new DOMParser().parseFromString(t, 'text/html'); }
  function warten(n, meiner) {
    var alt = document.querySelector('#ent[data-ent-warten]');
    if (!alt || meiner !== lauf) return;
    if (n >= pausen.length) { alt.querySelector('[role=status]').textContent = 'Entfernung wird später ergänzt.'; return; }
    setTimeout(function () {
      if (meiner !== lauf) return;
      if (document.hidden) { warten(n, meiner); return; }
      fetch(location.pathname + location.search, { credentials: 'same-origin', headers: { 'X-Praxisherz-Hintergrund': '1' } }).then(function (r) { return r.ok ? r.text() : ''; }).then(function (t) {
        if (meiner !== lauf) return;
        var seite = lesen(t), neu = seite.getElementById('ent');
        // Einstellungen: ist die Praxis gefunden, die ganze Karte tauschen; wer gerade von Hand einträgt, behält sein Feld
        if (!neu) { alt = document.getElementById('entfernung'); neu = seite.getElementById('entfernung'); }
        if (alt && neu && !neu.hasAttribute('data-ent-warten') && !alt.contains(document.activeElement)) alt.replaceWith(neu);
        warten(n + 1, meiner);
      }).catch(function () { warten(n + 1, meiner); });
    }, pausen[n] * 1000);
  }
  warten(0, lauf);
  document.addEventListener('submit', function (e) {
    var form = e.target, alt = document.getElementById('ent');
    if (e.defaultPrevented || !alt || !/^ent-(form|neu)$/.test(form.id)) return;
    e.preventDefault();
    var daten = new URLSearchParams(new FormData(form)), knopf = e.submitter;
    if (form.id === 'ent-form') daten.set('aktion', knopf && knopf.value ? knopf.value : 'hand');
    if (knopf) knopf.disabled = true;
    fetch(form.getAttribute('action'), { method: 'POST', body: daten, credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) {
      var seite = lesen(t), neu = seite.getElementById('ent'), m = seite.querySelector('main p.notice, main p.error'), gut = neu && m && m.className === 'notice';          // die Meldung steht ganz oben
      if (gut) { alt.replaceWith(neu); alt = neu; warten(0, ++lauf); }
      melden(m ? m.textContent : 'Nicht gespeichert. Bitte die Seite neu laden.', gut);
    }).catch(function () { melden('Keine Verbindung zum Server.', false); });
    function melden(text, gut) {
      if (knopf) knopf.disabled = false;
      alt.insertAdjacentElement('afterend', window.Praxisherz.meldung(text, gut, alt));
    }
  });
})();

// /hilfe/handy am iPad: Safari gibt sich dort als Mac aus, deshalb zeigt der Server zuerst den QR-Code. Ein Mac hat keinen Touchscreen.
(function () {
  var k = document.querySelector('[data-handy-ipad]');
  if (k && /Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1 && !location.search) location.replace(k.dataset.handyIpad);
})();

// Pflichtfelder überall gleich kennzeichnen (Regel in docs/MODUL-GESTALTUNG.md): Aus dem Attribut „required“ wird ein Stern hinter dem Wort des Felds und
// eine Zeile „* Pflichtfeld“ am Ende des Formulars. Der Stern steht nur im Stylesheet (.pflicht), der Text der Beschriftung bleibt unverändert.
// Ohne Zeichen: Formulare mit nur einem Feld, die Anmeldung und Formulare mit data-ohne-pflicht. In Einstellungen auch vorbelegte Zahlen nicht, wenn dort
// alle nötigen Zahlen vorbelegt sind (sonst stünden an einer Seite voller fertiger Werte Dutzende Sterne).
(function () {
  if (/^\/(anmelden|einrichten|passwort|bestaetigen)/.test(location.pathname)) return;
  var gemerkt = new WeakMap();   // Feld → sein Stern; ein Feld kann später freiwillig werden
  var zaehlt = function (el) { return /^(INPUT|SELECT|TEXTAREA)$/.test(el.tagName) && (el.name || el.id) && !/^(hidden|submit|button|image|reset|search)$/.test(el.type); };   // Suchhilfen zählen nicht als Feld
  /** Erstes (bei Häkchen letztes) Wort der Beschriftung, nie der Text eines Hilfe-Knopfs, Kleingedruckten oder einer Auswahl. */
  function wort(beschriftung, letztes) {
    var w = document.createTreeWalker(beschriftung, NodeFilter.SHOW_TEXT), n, da = null;
    while ((n = w.nextNode())) {
      if (!n.data.trim() || n.parentElement.closest('button, select, textarea, small, .muted, .hilfe-knopf')) continue;
      da = n;
      if (!letztes) break;
    }
    return da;
  }
  function stern(feld) {
    var haken = feld.type === 'checkbox', b = feld.type === 'radio' ? (feld.closest('fieldset') || feld).querySelector('legend') : ((feld.labels && feld.labels[0]) || feld.closest('label'));   // mit „?“-Knopf gehört die Beschriftung für den Browser zum Knopf
    if (!b) {   // ohne sichtbare Beschriftung steht der Stern im Platzhalter
      if (feld.type === 'radio' || !feld.placeholder) return null;
      if (!/\*$/.test(feld.placeholder)) feld.placeholder += ' *';
      return feld;
    }
    if (b.matches('.pflicht') || b.querySelector('.pflicht')) return b.querySelector('.pflicht') || b;
    var t = wort(b, haken);
    if (!t) return null;
    var s = document.createElement('span'), art = getComputedStyle(t.parentElement).display;
    s.className = 'pflicht';
    s.title = 'Pflichtfeld';
    // In einer Beschriftung mit Raster wäre der Stern eine eigene Zelle: dort kommt das Wort mit hinein
    if (/flex|grid/.test(art)) { t.replaceWith(s); s.append(t); }
    else { var ende = t.data.length - t.data.trimEnd().length; if (ende) t.splitText(t.data.length - ende); t.after(s); }
    return s;
  }
  function formular(form) {
    if (form.hasAttribute('data-ohne-pflicht')) return;
    var felder = Array.prototype.filter.call(form.elements, zaehlt), noetig = false;
    var viele = felder.filter(function (el, i) { return el.type !== 'radio' || felder.findIndex(function (x) { return x.name === el.name; }) === i; }).length > 1;
    var zahlen = felder.filter(function (el) { return el.type === 'number' && el.required; });
    var fertig = (form.closest('[data-einst]') || /\/(einstellungen|verwaltung)(\/|$)/.test(location.pathname)) && zahlen.every(function (el) { return el.defaultValue !== ''; });
    felder.forEach(function (feld) {
      var s = gemerkt.get(feld), soll = viele && feld.required && !(fertig && feld.type === 'number');
      if (soll && !(s && s.isConnected)) { s = stern(feld); if (s) gemerkt.set(feld, s); }
      if (s === feld) { if (!soll) feld.placeholder = feld.placeholder.replace(/ \*$/, ''); } else if (s) s.classList.toggle('aus', !soll && s.tagName === 'SPAN');
      if (!soll && s === feld) gemerkt.delete(feld);
      if (soll && s) noetig = true;   // keine Erklärung ohne Zeichen
    });
    var zeile = form.querySelector('.pflicht-zeile');
    if (noetig && !zeile) {
      var stil = getComputedStyle(form);
      // Formular in einer einzigen Zeile: Dort steht die Erklärung nur am Stern (title), eine eigene Zeile würde die Felder zusammendrücken
      if (/^inline/.test(stil.display) || (stil.display === 'flex' && stil.flexWrap === 'nowrap' && stil.flexDirection === 'row')) return;
      zeile = document.createElement('p');
      zeile.className = 'pflicht-zeile';
      zeile.textContent = '* Pflichtfeld';
      form.append(zeile);
    } else if (zeile) zeile.hidden = !noetig;
  }
  var geplant = false;
  function alle() {
    geplant = false;
    var formulare = new Set();
    document.querySelectorAll('input[required], select[required], textarea[required]').forEach(function (feld) { if (feld.form && !feld.form.hidden) formulare.add(feld.form); });   // zugeklappte erst beim Aufklappen: In Listen gibt es je Zeile eines
    document.querySelectorAll('.pflicht-zeile').forEach(function (z) { var f = z.closest('form'); if (f) formulare.add(f); });
    formulare.forEach(formular);
  }
  function planen() { if (!geplant) { geplant = true; requestAnimationFrame(alle); } }
  if (window.MutationObserver) new MutationObserver(planen).observe(document.documentElement, { subtree: true, childList: true, attributes: true, attributeFilter: ['required', 'hidden'] });
  planen();
})();

// „Läuft gerade“ (V::laeuft: Module, Updates, Lizenz): Die Seite blinkt nicht mehr alle paar Sekunden. Sie wird im Hintergrund abgefragt, und nur Teile, die sich
// geändert haben (data-leise-teil), werden ausgetauscht. Ist der Kasten nicht mehr dabei, lädt sie genau einmal richtig.
(function () {
  'use strict';
  var kasten = document.querySelector('.working[data-leise]');
  if (!kasten || !window.fetch) return;
  var takt = Math.max(2, parseInt(kasten.dataset.leise, 10) || 5) * 1000, zuletzt = {}, fehlt = 0;
  var hier = location.pathname + location.search;
  var teile = function (wo) { return Array.prototype.slice.call(wo.querySelectorAll('[data-leise-teil]')); };
  function neu() { location.replace(hier); }
  function tauschen(doc) {
    var da = {};
    teile(document).forEach(function (e) { da[e.dataset.leiseTeil] = e; });
    teile(doc).forEach(function (e) {
      var n = e.dataset.leiseTeil, alt = da[n], html = e.innerHTML;
      if (!alt || zuletzt[n] === html) return;
      // Beim ersten Mal zählt der Text: Skripte dürfen am sichtbaren Teil schon etwas ergänzt haben
      if (zuletzt[n] !== undefined || alt.textContent !== e.textContent) {
        if (!alt.contains(document.activeElement)) alt.innerHTML = html; else return;
      }
      zuletzt[n] = html;
    });
  }
  function pause() {
    fehlt++;
    var p = kasten.querySelector('p');
    if (fehlt === 2 && p) { p.textContent = 'Praxisherz startet gerade neu. Diese Seite meldet sich von selbst, sobald es weitergeht.'; zuletzt.stand = ''; }
  }
  function fragen() {
    fetch(hier, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Praxisherz-Hintergrund': '1' } }).then(function (r) {
      if (r.redirected) { neu(); return null; }
      if (!r.ok) { pause(); return null; }
      return r.text();
    }).then(function (text) {
      if (text === null) return;
      var doc = new DOMParser().parseFromString(text, 'text/html');
      if (!doc.querySelector('main')) { pause(); return; }
      if (!doc.querySelector('.working[data-leise]')) { neu(); return; }
      fehlt = 0;
      tauschen(doc);
    }).catch(pause).then(function () { setTimeout(fragen, takt); });
  }
  setTimeout(fragen, takt);
})();

// Kasten „Lesen“ (T2medLesen) unter Einrichtung → T2med → Zahlen aus T2med und im Modul Auswertung: Stand und Knöpfe erneuern sich von selbst, solange etwas läuft alle 3 Sekunden, sonst jede Minute.
// Getauscht wird nur, was sich ändert, damit nichts verloren geht, was gerade jemand eintippt. Kommt ein Verzeichnis zum Prüfen an, lädt die Seite neu, wenn noch nichts geändert ist.
// Seiten eines Moduls bringen nur den leeren Kasten mit (data-t2-holen); was bis dahin darin steht, gilt, falls die Basis nicht antwortet.
(function () {
  'use strict';
  var kasten = document.querySelector('[data-t2-lesen], [data-t2-holen]');
  if (!kasten || !window.fetch) return;
  var getippt = false, holen = kasten.dataset.t2Holen || '';
  document.addEventListener('input', function () { getippt = true; });
  function alle(was) { return Array.prototype.slice.call(document.querySelectorAll(was)); }
  function takt() { return alle('[data-t2-stand]').some(function (b) { return b.dataset.laeuft === '1'; }) ? 3000 : 60000; }
  function frage(ziel) {
    return fetch(ziel, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', 'X-Praxisherz-Hintergrund': '1' } }).then(function (r) { return r.ok && !r.redirected ? r.json() : null; });
  }
  function laden() {
    return frage(holen).then(function (a) { if (a && typeof a.html === 'string') kasten.innerHTML = a.html; });
  }
  function tauschen(a) {
    var da = alle('[data-t2-stand]').map(function (b) { return b.dataset.t2Stand; }), jetzt = Object.keys(a.stand), prueft = false;
    if (da.length !== jetzt.length || da.some(function (x) { return !a.stand[x]; })) {        // inzwischen ein- oder ausgeschaltet
      if (holen) return laden();
      if (!getippt) { location.reload(); return null; }
    }
    alle('[data-t2-stand]').forEach(function (alt) {
      var html = a.stand[alt.dataset.t2Stand], kiste = document.createElement('template');
      if (!html) { (alt.closest('li') || alt).remove(); return; }
      kiste.innerHTML = html;
      var neu = kiste.content.firstElementChild;
      if (!neu || neu.isEqualNode(alt)) return;
      prueft = prueft || neu.dataset.lage === 'pruefen' && alt.dataset.lage !== 'pruefen';
      // Den Block selbst behalten: Vorleseprogramme sagen nur an, was sich in einem bekannten role="status" ändert
      alt.className = neu.className; alt.dataset.lage = neu.dataset.lage; alt.dataset.laeuft = neu.dataset.laeuft; alt.replaceChildren.apply(alt, Array.prototype.slice.call(neu.childNodes));
    });
    alle('[data-t2-knopf]').forEach(function (k) {
      var sperre = (a.knopf || {})[k.dataset.t2Knopf] || '', wort = k.querySelector('[data-frei]'), text = sperre || wort.dataset.frei;
      if (k.disabled !== (sperre !== '')) k.disabled = sperre !== '';
      if (wort.textContent !== text) wort.textContent = text;
    });
    alle('[data-t2-marke]').forEach(function (m) {
      var x = (a.marke || {})[m.dataset.t2Marke];
      if (x) { m.className = 'tag ' + x[0]; m.textContent = x[1]; }
    });
    if (prueft && !getippt && !holen) { location.hash = 'verzeichnis'; location.reload(); }
    return null;
  }
  function weiter() { setTimeout(fragen, takt()); }
  function fragen() {
    if (document.hidden) { setTimeout(fragen, 2000); return; }
    var k = kasten.dataset.t2Lesen ? kasten : kasten.querySelector('[data-t2-lesen]');
    (k ? frage(k.dataset.t2Lesen).then(function (a) { return a && a.stand ? tauschen(a) : null; }) : laden()).catch(function () { /* nächster Versuch */ }).then(weiter);
  }
  if (holen) laden().catch(function () { /* nächster Versuch */ }).then(weiter); else weiter();
})();

// Menü links: Die Zeilen teilen sich die Höhe nach fester Rechnung (core.css). Ist Kopf oder Fuß höher als dort angenommen, fehlten ein paar Punkte und eine Bildlaufleiste
// erschien. Hier nachmessen und die Zeilen um genau so viel kürzen; gerollt wird nur, wenn sie schon am kleinsten sind.
(function () {
  'use strict';
  var leiste = document.querySelector('aside.side'), wartet = 0;
  if (!leiste) return;
  function messen() {
    wartet = 0;
    leiste.style.removeProperty('--rest');
    if (window.innerWidth <= 760) return;
    var rest = 0, zuviel;
    for (var i = 0; i < 3 && (zuviel = leiste.scrollHeight - leiste.clientHeight) > 0; i++) { rest += zuviel + 1; leiste.style.setProperty('--rest', rest + 'px'); }
  }
  function bald() { if (!wartet) wartet = requestAnimationFrame(messen); }
  messen();
  window.addEventListener('resize', bald);
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(bald);
  // Kopf und Fuß ändern sich, die Ansicht wechselt, die Leiste klappt schmal
  if (window.ResizeObserver) { var o = new ResizeObserver(bald); Array.prototype.forEach.call(leiste.querySelectorAll(':scope > :not(nav.menu)'), function (e) { o.observe(e); }); }
  new MutationObserver(bald).observe(leiste, { subtree: true, attributes: true, attributeFilter: ['hidden', 'class'], childList: true });
})();

/*
 * Ankündigung auf allen offenen Seiten: Neustart des Servers nach Sicherheitsupdates oder ein Sicherheitsupdate von Praxisherz (ServerNeustart::ankuendigung).
 * Gefragt wird einmal in der Minute und je Browser nur einmal, auch bei mehreren Tabs; die Abfrage verlängert die Sitzung nicht.
 */
(function () {
  'use strict';
  if (!window.fetch || !document.querySelector('.side-person')) return;
  var TAKT = 60000, SPEICHER = 'ph-ankuendigung', admin = !!document.querySelector('aside.side a[href="/verwaltung/server"]'), leiste = null, weggeklickt = '';
  function gemerkt() { try { return JSON.parse(localStorage.getItem(SPEICHER)) || {}; } catch (e) { return {}; } }
  function merken(d) { try { localStorage.setItem(SPEICHER, JSON.stringify({ zeit: Date.now(), d: d })); } catch (e) { /* dann fragt jeder Tab selbst */ } }
  function weg() { if (leiste) { leiste.remove(); leiste = null; } }
  function zeigen(d) {
    if (!d || !d.titel) { weg(); return; }
    // Weggeklickt bleibt es weg, bis noch zwei Minuten Zeit sind.
    var bald = d.um * 1000 - Date.now() < 120000;
    if (weggeklickt === d.kennung + (bald ? '!' : '')) { weg(); return; }
    if (!leiste) {
      leiste = document.createElement('div');
      leiste.className = 'sitzung-leiste ank-leiste';
      leiste.setAttribute('role', 'alert');
      var text = document.createElement('span');
      text.className = 'sl-text';
      text.appendChild(document.createElement('strong'));
      text.appendChild(document.createTextNode(''));
      leiste.appendChild(text);
      if (admin && d.kennung.charAt(0) !== 'u') {
        var link = document.createElement('a');
        link.className = 'button secondary small';
        link.href = '/verwaltung/server?bereich=neustart#sicherheitsupdates';
        link.textContent = 'Jetzt oder verschieben';
        leiste.appendChild(link);
      }
      var knopf = document.createElement('button');
      knopf.type = 'button';
      knopf.className = 'small';
      knopf.textContent = 'Verstanden';
      knopf.addEventListener('click', function () { weggeklickt = leiste.dataset.kennung; weg(); });
      leiste.appendChild(knopf);
      document.body.appendChild(leiste);
    }
    leiste.dataset.kennung = d.kennung + (bald ? '!' : '');
    var t = leiste.querySelector('.sl-text');
    if (t.firstChild.textContent !== d.titel) t.firstChild.textContent = d.titel;
    if (t.lastChild.textContent !== ' ' + d.text) t.lastChild.textContent = ' ' + d.text;
  }
  function fragen() {
    var g = gemerkt();
    if (g.zeit && Date.now() - g.zeit >= 0 && Date.now() - g.zeit < TAKT - 5000) { zeigen(g.d); return; }
    if (document.hidden) return;
    fetch('/sitzung/stand', { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Praxisherz-Hintergrund': '1' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) { if (d) { merken(d.ankuendigung || null); zeigen(d.ankuendigung); } })
      .catch(function () { /* nächster Versuch */ });
  }
  setTimeout(fragen, 2000);
  setInterval(fragen, TAKT);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) fragen(); });
})();

// Einsprung ins Forum: Das Formular mit der Einmal-Marke schickt sich selbst ab (Web::forumSeite, form[data-sofort]). Ohne JavaScript bleibt der Knopf.
document.addEventListener('DOMContentLoaded', function () {
  const f = document.querySelector('form[data-sofort]');
  if (f) f.submit();
});

// Einrichtung → Übersichten → Löschfristen: Platzbedarf rechnet beim Umstellen mit (gleich wie UebersichtSeite::platz, summe und reicht), dazu Suche und „geändert“
(function () {
  'use strict';
  var form = document.getElementById('fr-form'), karte = document.querySelector('.fr-summe');
  if (!form) return;
  var KAUM = 1048576, MONATE = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
  var felder = [].slice.call(form.querySelectorAll('select[data-tage]'));
  var zahl = function (x) { return x === undefined || x === null ? null : Number(x); };
  var bytes = function (b) {
    var gb = b / 1073741824, stellen = function (x, n) { return x.toLocaleString('de-DE', {minimumFractionDigits: n, maximumFractionDigits: n}); };
    return gb >= 100 ? stellen(gb, 0) + ' GB' : gb >= 1 ? stellen(gb, 1) + ' GB' : stellen(b / 1048576, 0) + ' MB';
  };
  var etwa = function (b) { return b < KAUM ? 'kaum Platz' : 'etwa ' + bytes(b); };
  var setzen = function (wo, name, text) { var e = wo && wo.querySelector('[data-fr="' + name + '"]'); if (e && e.textContent !== text) e.textContent = text; return e; };
  // [belegt, Zuwachs je Tag, Tage (0 = unbegrenzt), in der Sicherung]
  var werte = function (s) { return [zahl(s.dataset.bytes), zahl(s.dataset.jeTag), Number(s.value) * Number(s.dataset.tage), 'sicherung' in s.dataset ? 1 : 0]; };

  function zeile(s) {
    var w = werte(s), z = s.closest('.fr-zeile'), text = 'Platz noch nicht bekannt';
    if (w[0] !== null) {
      text = 'belegt ' + etwa(w[0]) + ' · ';
      if (w[1] === null) text = w[0] < KAUM ? 'kaum Platz' : text + 'bei dieser Wahl noch nicht schätzbar';
      else if (w[2] === 0) text += 'je Jahr ' + (w[1] * 365 < KAUM ? 'kaum mehr' : etwa(w[1] * 365) + ' mehr');
      else text += 'bei dieser Wahl ' + etwa(w[1] * w[2]);
    }
    setzen(z, 'platz', text);
    var nie = z.querySelector('.fr-nie');
    if (nie) nie.hidden = s.value !== '0';
    z.classList.toggle('geaendert', s.value !== s.dataset.war);
  }

  function summe() {
    var n = felder.filter(function (s) { return s.value !== s.dataset.war; }).length;
    setzen(form, 'zahl', n === 0 ? '' : n === 1 ? '1 Frist geändert' : n + ' Fristen geändert');
    if (!karte || !karte.querySelector('[data-fr="dann"]')) return;
    var mal = Number(karte.dataset.mal), dann = 0, jahr = 0, wachsen = [];
    felder.map(werte).concat(JSON.parse(karte.dataset.fest)).forEach(function (w) {
      if (w[0] === null) return;
      var g = w[1] || 0, voll = w[1] === null || w[2] === 0 ? w[0] : g * w[2], f = w[3] ? mal : 1;
      dann += voll;
      if (w[2] === 0) jahr += g * 365;
      wachsen.push([g * f, w[2] === 0 ? Infinity : Math.max(0, voll - w[0]) * f]);
    });
    setzen(karte, 'dann', etwa(dann));
    setzen(karte, 'jahr', etwa(jahr));
    karte.querySelector('[data-fr="jahr-zeile"]').hidden = jahr < KAUM;
    var frei = zahl(karte.dataset.frei), grenze = zahl(karte.dataset.grenze), text = 'Der Platz reicht dafür voraussichtlich mehr als zehn Jahre.', warnt = false;
    if (frei === null || frei < grenze) return;      // steht schon da und hängt nicht von der Auswahl ab
    for (var m = 1; m <= 120 && !warnt; m++) {
      var mehr = wachsen.reduce(function (a, w) { return a + Math.min(w[0] * 30.4 * m, w[1]); }, 0);
      if (frei - mehr >= grenze) continue;
      var d = new Date((Number(karte.dataset.jetzt) + Math.floor(m * 30.4 * 86400)) * 1000);
      warnt = true;
      text = 'Mit dieser Auswahl wird der Platz auf dem Server etwa im ' + MONATE[d.getMonth()] + ' ' + d.getFullYear() + ' knapp.';
    }
    setzen(karte, 'reicht', text).classList.toggle('warn', warnt);
  }

  form.addEventListener('change', function (e) { if (e.target.matches('select[data-tage]')) { zeile(e.target); summe(); } });
  // Die Module werden gerade gefragt: einmal neu laden, aber nie, wenn schon jemand etwas angefasst hat.
  if ('nachladen' in form.dataset && !/[?&]neu=1/.test(location.search)) {
    var wartet = setTimeout(function () { location.replace('/verwaltung/uebersichten?neu=1'); }, 4000);
    ['pointerdown', 'keydown', 'input', 'wheel'].forEach(function (n) { window.addEventListener(n, function () { clearTimeout(wartet); }, {once: true, passive: true}); });
  }
  felder.forEach(zeile);      // nach „Zurück“ steht die Auswahl noch im Feld
  summe();

  var suche = document.getElementById('fr-suche'), leer = document.querySelector('.fr-leer');
  suche.parentNode.hidden = false;
  var norm = function (t) { return t.toLowerCase().replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss'); };
  function filtern() {
    var worte = norm(suche.value).split(/\s+/).filter(Boolean), da = 0;
    form.querySelectorAll('.fr-karte').forEach(function (k) {
      var name = norm(k.querySelector('h2').textContent), treffer = 0;
      k.querySelectorAll('.fr-zeile').forEach(function (z) {
        var text = name + ' ' + norm(z.querySelector('.fr-was').textContent), passt = worte.every(function (w) { return text.indexOf(w) >= 0; });
        z.classList.toggle('filter-weg', !passt);
        if (passt) treffer++;
      });
      k.classList.toggle('filter-weg', !treffer);
      var fold = k.querySelector('details.fold');
      if (fold) { fold.classList.toggle('filter-weg', !fold.querySelector('.fr-zeile:not(.filter-weg)')); if (worte.length && !fold.classList.contains('filter-weg')) fold.open = true; }
      da += treffer;
    });
    leer.hidden = da > 0;
  }
  suche.addEventListener('input', filtern);
  filtern();
})();

/* Einrichtung → Verbindungen → KIM: „KIM-Filter für T2med“ kommt aus dem Modul Dokumente. Speichern tauscht nur diesen Abschnitt, Ungespeichertes am KIM-Konto bleibt stehen. */
(function () {
  var ort = document.querySelector('[data-kim-filter]');
  if (!ort) return;
  var weg = ort.getAttribute('data-kim-filter'), lauf = false;
  function zeigen(text, erst) {
    var neu = new DOMParser().parseFromString(text, 'text/html').querySelector('[data-teil="kim-filter"]');
    if (!neu) throw new Error('teil');
    ort.replaceChildren.apply(ort, Array.from(neu.childNodes));
    ort.removeAttribute('id');                                     // die Sprungmarke trägt jetzt der Abschnitt selbst
    var d = ort.querySelector('details');
    if (d && erst && location.hash === '#kim-filter') { d.open = true; d.scrollIntoView(); }
    if (d && !erst) { d.open = true; var m = d.querySelector('p.notice, p.error'); if (m) m.scrollIntoView({ block: 'nearest' }); }
  }
  function holen(url, o) {
    return fetch(url, Object.assign({ credentials: 'same-origin', cache: 'no-store' }, o, { headers: { 'X-Praxisherz-Teil': 'kim-filter' } })).then(function (r) {
      if (!r.ok) throw new Error('http');
      return r.text();
    });
  }
  function melden(text) {
    var p = document.createElement('p');
    p.className = 'error'; p.setAttribute('role', 'alert'); p.textContent = text;
    return p;
  }
  holen(weg).then(function (t) { zeigen(t, true); }).catch(function () {
    ort.replaceChildren(melden('Der KIM-Filter ließ sich nicht laden. Bitte die Seite neu laden; bleibt es dabei, das Modul Dokumente aktualisieren.'));
  });
  ort.addEventListener('submit', function (e) {
    e.preventDefault();
    if (lauf) return;
    lauf = true;
    holen(e.target.getAttribute('action'), { method: 'POST', body: new URLSearchParams(new FormData(e.target)) }).then(function (t) { zeigen(t, false); }).catch(function () {
      ort.querySelectorAll('[data-kf-weg]').forEach(function (x) { x.remove(); });
      var p = melden('Das hat nicht geklappt. Bitte die Seite neu laden und prüfen, ob die Änderung gespeichert ist.');
      p.setAttribute('data-kf-weg', ''); e.target.prepend(p); p.scrollIntoView({ block: 'nearest' });
    }).then(function () { lauf = false; });
  });
})();

// Schreibfeld „Antworten“ mit Auswahl der Wege (.ph-antwort, core.css): Der Weg wechselt, der Text bleibt stehen. Aufbau in docs/MODUL-GESTALTUNG.md.
// [data-antwort-auf="<id>"] öffnet das Feld, .ph-aw-zu oder Esc schließt es; button[data-weg] wählt, [data-weg-teil="kim fax"] steht nur bei diesen Wegen da.
// Felder in verborgenen Teilen sind aus (disabled) und gehen nicht mit. Nach jedem Wechsel meldet das Feld „ph-weg“ mit detail.weg.
(function () {
  'use strict';
  function waehlen(feld, weg) {
    feld.querySelectorAll('.ph-aw-wege [data-weg]').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-weg') === weg ? 'true' : 'false'); });
    feld.querySelectorAll('[data-weg-teil]').forEach(function (t) {
      var da = t.getAttribute('data-weg-teil').split(' ').indexOf(weg) >= 0;
      t.hidden = !da;
      (t.matches('input, select, textarea, button') ? [t] : t.querySelectorAll('input, select, textarea, button')).forEach(function (x) {
        if (da && x.hasAttribute('data-weg-aus')) { x.disabled = false; x.removeAttribute('data-weg-aus'); }
        if (!da && !x.disabled) { x.disabled = true; x.setAttribute('data-weg-aus', ''); }
      });
    });
    feld.querySelectorAll('input[type="hidden"][data-weg-wahl]').forEach(function (i) { i.value = weg; });
    feld.dispatchEvent(new CustomEvent('ph-weg', { bubbles: true, detail: { weg: weg } }));
  }
  function knopf(feld) { return document.querySelector('[data-antwort-auf="' + feld.id + '"]'); }
  function zeigen(feld, auf) {
    feld.hidden = !auf;
    var k = knopf(feld);
    if (k) k.setAttribute('aria-expanded', auf ? 'true' : 'false');
    if (auf) { var t = feld.querySelector('textarea:not([disabled])'); if (t && t.offsetParent) t.focus(); } else if (k) k.focus();
    feld.dispatchEvent(new CustomEvent(auf ? 'ph-antwort-auf' : 'ph-antwort-zu', { bubbles: true }));
  }
  function bereit(feld) {
    if (feld.phBereit) return;
    feld.phBereit = true;
    var b = feld.querySelector('.ph-aw-wege [aria-pressed="true"]') || feld.querySelector('.ph-aw-wege [data-weg]');
    if (b) waehlen(feld, b.getAttribute('data-weg'));
  }
  window.Praxisherz = window.Praxisherz || {};
  // Nach dem Nachladen von Inhalten noch einmal aufrufen; schon Bereites bleibt, wie es ist.
  window.Praxisherz.antwort = { bereit: function (wo) { (wo || document).querySelectorAll('.ph-antwort').forEach(bereit); }, weg: waehlen, zeigen: zeigen };
  document.addEventListener('click', function (e) {
    var auf = e.target.closest('[data-antwort-auf]'), feld;
    if (auf && (feld = document.getElementById(auf.getAttribute('data-antwort-auf')))) { e.preventDefault(); bereit(feld); zeigen(feld, feld.hidden); return; }
    if (!(feld = e.target.closest('.ph-antwort'))) return;
    if (e.target.closest('.ph-aw-zu')) { zeigen(feld, false); return; }
    var w = e.target.closest('.ph-aw-wege [data-weg]');
    if (w) { bereit(feld); waehlen(feld, w.getAttribute('data-weg')); }
  });
  document.addEventListener('keydown', function (e) {
    var feld = e.key === 'Escape' && !e.defaultPrevented && e.target.closest ? e.target.closest('.ph-antwort') : null;
    if (feld) { e.preventDefault(); zeigen(feld, false); }
  });
  window.Praxisherz.antwort.bereit();
})();

// Verzeichnis, „Antworten am liebsten per“: Fehlt zum gewählten Weg die Angabe im Formular, steht das gleich darunter ([data-weg-felder], PatientenSeite::wegFehlt).
document.querySelectorAll('[data-weg-felder]').forEach(function (zeile) {
  var felder = JSON.parse(zeile.getAttribute('data-weg-felder')), wahl = zeile.parentNode.querySelectorAll('input[name="antwortweg"]'), form = wahl[0] && wahl[0].form;
  if (!form) return;
  function da(name) { return Array.prototype.some.call(form.elements, function (f) { return f.name === name && f.value.trim() !== '' && (gewaehlt() !== 'sms' || window.Praxisherz.handy(f.value) !== ''); }); }
  function gewaehlt() { var w = Array.prototype.filter.call(wahl, function (r) { return r.checked; })[0]; return w ? w.value : ''; }
  function pruefen() {
    var f = felder[gewaehlt()], fehlt = !!f && !f[0].split(' ').some(da), text = fehlt ? 'Hier ist ' + f[1] + ' eingetragen. Bis dahin gilt „Automatisch“.' : '';
    if (zeile.textContent !== text) zeile.textContent = text;
    zeile.hidden = !fehlt;
  }
  ['input', 'change'].forEach(function (n) { document.addEventListener(n, function (e) { if (e.target.form === form) pruefen(); }); });
  document.addEventListener('ph-kim-kontakt', pruefen);
  pruefen();
});

// Suche im KIM-Verzeichnis: button[data-kim-suche] (docs/MODUL-SCHNITTSTELLE.md „KIM-Verzeichnis“). Die Knöpfe stehen verborgen auf der Seite und erscheinen nur, wenn die Suche
// eingerichtet ist und die Person das Verzeichnis nutzen darf (body[data-kim-verzeichnis], View::page). Gesucht wird auf dem Server; übernommen wird nur, was dort als Ergebnis gemerkt ist.
(function () {
  'use strict';
  if (!document.body || !document.body.hasAttribute('data-kim-verzeichnis')) return;
  var P = window.Praxisherz = window.Praxisherz || {}, dialog = null, lauf = 0;
  function el(art, klasse, text) { var x = document.createElement(art); if (klasse) x.className = klasse; if (text) x.textContent = text; return x; }
  function knopf(klasse, text, tun) { var b = el('button', klasse, text); b.type = 'button'; b.addEventListener('click', tun); return b; }

  // Auch nachgeladene Knöpfe zeigen: jeder nur einmal, damit ein Modul ihn danach selbst wieder verbergen kann
  function zeigen(wo) { (wo.matches && wo.matches('[data-kim-suche]') ? [wo] : wo.querySelectorAll('button[data-kim-suche]')).forEach(function (b) { if (b.phKim) return; b.phKim = true; b.hidden = false; }); }
  zeigen(document);
  if (window.MutationObserver) new MutationObserver(function (l) { l.forEach(function (m) { m.addedNodes.forEach(function (k) { if (k.nodeType === 1) zeigen(k); }); }); }).observe(document.body, { childList: true, subtree: true });

  function fragen(weg, daten) {
    return fetch('/patienten/' + weg, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Praxisherz-Suche': '1' }, body: JSON.stringify(daten) })
      .then(function (r) { return r.json(); }).catch(function () { return null; })
      .then(function (j) { if (j && j.ok === true) return j; throw new Error(j && j.fehler || 'Keine Antwort vom Server. Bitte die Seite neu laden.'); });
  }

  // Was der Knopf weiß; im Verzeichnis zählt, was gerade im Formular steht
  function lesen(b) {
    var d = function (k) { return (b.getAttribute('data-' + k) || '').trim(); }, o = { name: d('name'), ort: d('ort'), kim: d('kim'), telefon: d('telefon'), fax: d('fax'), email: d('email'),
      rid: parseInt(d('rid'), 10) || 0, bid: parseInt(d('bid'), 10) || 0, fuellen: b.hasAttribute('data-kim-fuellen'), oeffnen: b.hasAttribute('data-kim-oeffnen') };
    if (b.closest('.vz-kim')) {
      o.kim = b.form.elements.kim.value.trim();
      if (!o.name && b.form.elements.name) o.name = b.form.elements.name.value.trim();
    }
    return o;
  }

  function auf(b) {
    var o = lesen(b), mein = 0, d = dialog = el('dialog', 'kim-dialog'), kopf = el('header'), h = el('h2', '', o.kim ? 'KIM-Adresse abgleichen' : 'Im KIM-Verzeichnis suchen'), zu = knopf('ib', '', function () { d.close(); });
    h.id = 'kim-titel'; h.tabIndex = -1; d.setAttribute('aria-labelledby', 'kim-titel');
    zu.appendChild(P.symbol('schliessen')); zu.title = 'Schließen'; zu.setAttribute('aria-label', 'Schließen');
    kopf.appendChild(h); kopf.appendChild(zu); d.appendChild(kopf);
    var form = el('form'), name = feld('Name', o.name, 'z. B. Seniorenheim Beispiel'), ort = feld('Ort', o.ort, 'freiwillig'), los = el('button', 'primary', 'Suchen');
    form.noValidate = true; form.setAttribute('data-nicht-merken', '1');
    form.appendChild(los);
    var stand = el('p', 'kim-stand'), liste = el('ul'), nr = '';
    stand.setAttribute('role', 'status');
    d.appendChild(form); d.appendChild(stand); d.appendChild(liste);
    function feld(text, wert, platz) { var l = el('label', '', text), i = el('input'); i.type = 'text'; i.maxLength = 120; i.value = wert; i.placeholder = platz; i.autocomplete = 'off'; l.appendChild(i); form.appendChild(l); return i; }
    function sagen(text, art) { stand.textContent = text; stand.className = 'kim-stand' + (art ? ' ' + art : ''); stand.hidden = !text; }
    function leeren() { liste.textContent = ''; }

    function suchen(frage, fertig) {
      var ich = mein = ++lauf, mal = 0;
      leeren(); sagen('Wird gesucht …'); nr = ''; los.disabled = true;
      function aus(text) { if (ich !== mein) return; los.disabled = false; sagen(text, 'error'); }
      function weiter(j) {
        if (ich !== mein || !d.open) return;
        if (j.stand === 'fehler') { aus(j.satz || 'Das KIM-Verzeichnis ist gerade nicht erreichbar. Bitte später noch einmal versuchen.'); return; }
        if (j.stand === 'fertig') { los.disabled = false; nr = j.nummer; fertig(j); return; }
        if (++mal > 60) { aus('Das KIM-Verzeichnis antwortet gerade nicht. Bitte später noch einmal versuchen.'); return; }
        setTimeout(function () { if (ich === mein && d.open) fragen('kim-suche', { nummer: j.nummer }).then(weiter, function (e) { aus(e.message); }); }, mal < 5 ? 400 : 900);
      }
      fragen('kim-suche', frage).then(weiter, function (e) { aus(e.message); });
    }
    function nachName() {
      h.textContent = 'Im KIM-Verzeichnis suchen';
      suchen({ name: name.value.trim(), ort: ort.value.trim() }, function (j) {
        var n = j.treffer.length;
        sagen(n === 0 ? 'Nichts gefunden. Versuchen Sie es mit weniger Wörtern oder ohne Ort.' : (n === 1 ? 'Ein Treffer.' : n + ' Treffer.') + (j.mehr ? ' Es gibt noch mehr. Bitte genauer suchen.' : ''));
        j.treffer.forEach(function (t, i) { zeile(t, i, true); });
      });
    }
    function abgleich() {
      suchen({ kim: o.kim }, function (j) {
        var da = j.treffer.filter(function (t) { return t.kim.some(function (k) { return k.adresse.toLowerCase() === o.kim.toLowerCase(); }); });
        if (da.length) { sagen('„' + o.kim + '“ steht so im KIM-Verzeichnis:', 'notice'); da.forEach(function (t) { zeile(t, j.treffer.indexOf(t), !o.rid && !o.fuellen); }); return; }
        sagen('„' + o.kim + '“ steht dort nicht mehr. Geändert ist noch nichts. Suchen Sie nach dem Namen, um die neue Adresse zu finden.', 'error');
        if (name.value.trim()) { var li = el('li'); li.appendChild(knopf('primary', 'Nach dem Namen suchen', nachName)); liste.appendChild(li); }
      });
    }
    function zeile(t, i, waehlbar) {
      var li = el('li'); li.appendChild(el('strong', '', t.name));
      var text = [t.fach, t.anschrift.replace('\n', ', ')].filter(Boolean).join(' · ');
      if (text) li.appendChild(el('span', '', text));
      t.kim.forEach(function (k) {
        var z = el('div', 'kim-adr'), a = el('span', '', k.adresse);
        if (k.zusatz) { a.appendChild(document.createTextNode(' ')); a.appendChild(el('small', '', k.zusatz)); }
        z.appendChild(a); li.appendChild(z);
        if (!waehlbar) return;
        var e = k.eingetragen;
        if (e && e.rid === o.rid && (!o.bid || e.bid === o.bid)) z.appendChild(el('span', 'tag ok', 'Schon eingetragen'));
        else if (e && e.rid !== o.rid) gibt(z, e);
        else if (o.fuellen) z.appendChild(knopf('primary', 'Übernehmen', function () { fuellen(t, k); }));
        else z.appendChild(knopf('primary', o.rid ? 'Übernehmen' : 'Als Kontakt anlegen', function () { nehmen(z, { nummer: nr, treffer: i, adresse: k.adresse }, o.rid ? { rid: o.rid, bid: o.bid } : { neu: true }); }));
      });
      liste.appendChild(li);
    }
    function gibt(z, e) {
      z.appendChild(el('span', 'tag', 'Steht schon bei „' + e.name + '“'));
      var a = el('a', 'button secondary', 'Eintrag öffnen'); a.href = eintrag(e.rid); z.appendChild(a);
    }
    function frage(z, text, knoepfe) {
      var f = el('div', 'kim-frage'); f.setAttribute('role', 'group'); f.appendChild(el('span', '', text));
      knoepfe.forEach(function (k) { f.appendChild(k); });
      f.appendChild(knopf('secondary', 'Abbrechen', function () { f.remove(); sperren(false); }));
      z.appendChild(f); f.querySelector('button').focus();
    }
    function sperren(an) { liste.querySelectorAll('button').forEach(function (x) { x.disabled = an; }); los.disabled = an; }
    // Ein Klick genügt; nachgefragt wird nur, wenn dort schon eine andere Adresse steht oder es den Kontakt vielleicht schon gibt
    function nehmen(z, was, ziel) {
      sperren(true);
      var bekannt = { telefon: o.telefon, fax: o.fax, email: o.email };
      fragen('kim-uebernehmen', Object.assign({}, was, ziel.neu ? bekannt : {}, ziel)).then(function (j) {
        if (j.stand === 'ersetzen') { frage(z, 'Dort steht bisher „' + j.alt + '“. Ersetzen?', [knopf('primary', 'Ersetzen', function () { this.parentNode.remove(); nehmen(z, was, Object.assign({}, ziel, { vorher: j.alt })); })]); return; }
        if (j.stand === 'aehnlich') {
          frage(z, '„' + j.name + '“ steht schon im Verzeichnis (' + (j.grund === 'Name' ? 'gleicher Name' : 'gleiche ' + j.grund) + ').', [
            knopf('primary', 'Dort eintragen', function () { this.parentNode.remove(); nehmen(z, was, { rid: j.rid, bid: j.bid }); }),
            knopf('secondary', 'Trotzdem neu anlegen', function () { this.parentNode.remove(); nehmen(z, was, { neu: true, trotzdem: true }); })]);
          return;
        }
        if (j.stand === 'gibt') { z.querySelectorAll('button').forEach(function (x) { x.remove(); }); gibt(z, j); sperren(false); return; }
        fertig(j);
      }).catch(function (e) { sperren(false); sagen(e.message, 'error'); });
    }
    function fertig(j) {
      d.close();
      document.dispatchEvent(new CustomEvent('ph-kim-kontakt', { detail: { rid: j.rid, bid: j.bid, name: j.name, kim: j.kim } }));
      var ohne = (j.ohne || []).length ? ' Nicht dabei, weil sie einem Patienten gehört: ' + j.ohne.join(', ') + '.' : '';
      if (o.oeffnen) { location.href = eintrag(j.rid); return; }
      P.meldung((j.neu ? '„' + j.name + '“ steht jetzt im Verzeichnis.' : 'KIM-Adresse übernommen.') + ohne, !ohne, b.isConnected ? b : null);
    }
    // Neuer Eintrag, noch nicht gespeichert: nur leere Felder füllen, gespeichert wird mit dem Formular
    function fuellen(t, k) {
      var f = b.form.elements, s = b.form.querySelector('input[name="symbol"][value="' + t.symbol + '"]'), ohne = b.form.querySelector('input[name="symbol"][value=""]');
      f.kim.value = k.adresse;
      if (!f.bid && f.name && !f.name.value.trim()) f.name.value = t.name.slice(0, f.name.maxLength > 0 ? f.name.maxLength : 80);
      if (f.anschrift && !f.anschrift.value.trim()) f.anschrift.value = t.anschrift;
      if (t.symbol && s && ohne && ohne.checked) s.checked = true;
      if (t.symbol === 'arztpraxis' && f.fach && !f.fach.value.trim() && t.fach !== 'Arztpraxis') f.fach.value = t.fach;
      f.kim.dispatchEvent(new Event('input', { bubbles: true }));
      d.close(); P.meldung('Eingetragen. Bitte noch speichern.', true, b);
    }
    function eintrag(rid) { return '/verwaltung/patienten?art=fest&id=' + rid; }

    form.addEventListener('submit', function (e) { e.preventDefault(); if (!los.disabled) nachName(); });
    d.addEventListener('close', function () { lauf++; mein = 0; dialog = null; d.remove(); if (b.isConnected && !b.hidden) b.focus(); });
    sagen('');
    document.body.appendChild(d); d.showModal();
    if (o.kim) abgleich(); else if (o.name) nachName();
    (o.kim || o.name ? h : name).focus();
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('button[data-kim-suche]') : null;
    if (b && !dialog) { e.preventDefault(); auf(b); }
  });

  // Verzeichnis: Text des Knopfs am Feld folgt dem Feld; nach dem Übernehmen zeigt das offene Formular die neue Adresse
  document.querySelectorAll('.vz-kim').forEach(function (k) {
    var feld = k.querySelector('[name="kim"]'), b = k.querySelector('[data-kim-suche]'), text = b.querySelector('span');
    function beschriften() { var t = feld.value.trim() ? 'Abgleichen' : 'KIM-Adresse suchen'; if (text.textContent !== t) text.textContent = t; }
    feld.addEventListener('input', beschriften);
    document.addEventListener('ph-kim-kontakt', function (e) {
      if (String(e.detail.rid) !== b.getAttribute('data-rid') || String(e.detail.bid) !== b.getAttribute('data-bid')) return;
      feld.value = k.querySelector('[name="vorher_kim"]').value = e.detail.kim;
      beschriften();
      var s = document.querySelector('[data-kim-schreiben]'); if (s) s.hidden = false;
    });
  });
})();
