'use strict';
// „Unterwegs“: Hausbesuche ohne Netz am eigenen Handy. Kein fremder Code, kein innerHTML; Text kommt nur über textContent in die Seite.
//
// Gespeichert wird nur in IndexedDB. Zwei Schlösser: Besuche und eigene Eintragungen öffnet der Code zusammen mit einem Schlüssel, den die Seite nicht auslesen kann (gk).
// Jede Eintragung liegt zusätzlich als versiegelter Umschlag bereit, den nur die Praxis öffnet. Deshalb darf die App nach fünf falschen Codes, nach 24 Stunden oder nach einer
// Sperre alles andere löschen, ohne dass eine Notiz verloren geht. Nie Patientendaten in Adresse, Titel, Konsole, localStorage oder Fehlermeldungen.
(() => {
  const API = '/unterwegs/api/', FORMAT = 1, INFO = 'praxisherz-unterwegs-v1', RUNDEN_MIN = 600000, FALSCH_MAX = 5;
  const HINTERGRUND = 120, RUHE = 300, FRIST_SEITE = 30000, UHR_ZURUECK = 300, FERTIG_NACH = 120, FRIST = 4000;          // Sekunden bzw. Millisekunden (FRIST…)
  const S = crypto.subtle, T = new TextEncoder(), TD = new TextDecoder();
  const app = document.getElementById('app'), leiste = document.getElementById('meldung');

  // ---- Kleine Helfer ----------------------------------------------------------------------------------------------------------

  const zufall = (n) => crypto.getRandomValues(new Uint8Array(n));
  const hex = (b) => Array.from(b, (x) => x.toString(16).padStart(2, '0')).join('');
  const b64 = (b) => { let t = ''; for (const x of new Uint8Array(b)) t += String.fromCharCode(x); return btoa(t).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); };
  const unb64 = (t) => Uint8Array.from(atob(t.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
  const uhr = (s) => new Date(s * 1000).toLocaleTimeString('de-DE', { hour: 'numeric', minute: '2-digit' });
  const tag = (s) => { const [j, m, t] = s.split('-'); return `${t}.${m}.${j}`; };
  const mal = (n, eins, viele) => `${n} ${n === 1 ? eins : viele}`;

  function el(name, eig, ...kinder) {
    const e = document.createElement(name);
    // Ohne „off“ merkt sich der Browser getippten Text für „Tab wiederherstellen“ im Klartext auf dem Gerät. Beides ist nötig: am Feld und am Formular, zu dem es gehört
    if (name === 'input' || name === 'textarea') e.autocomplete = 'off';
    for (const [k, v] of Object.entries(eig || {})) {
      if (v === null || v === undefined || v === false) continue;
      if (k.startsWith('on')) e.addEventListener(k.slice(2), v);
      else if (k === 'klasse') e.className = v;
      else if (k === 'wert') e.value = v;
      else e.setAttribute(k, v === true ? '' : String(v));
    }
    for (const x of kinder.flat()) if (x !== null && x !== undefined && x !== false) e.append(x);
    return e;
  }
  /** Dieselben Zeichnungen wie core/php/Symbole.php. */
  const BILDER = {
    anruf: ['M5 4h4l2 5-3 2a12 12 0 006 6l2-3 5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2', 'M15 3h6v6M21 3l-6 6'],
    ort: ['M12 21.5s7-6.2 7-11.7a7 7 0 10-14 0c0 5.5 7 11.7 7 11.7z', 'M14.6 9.8a2.6 2.6 0 11-5.2 0 2.6 2.6 0 015.2 0z'],
    haken: ['M5 12l5 5 9-10'], zurueck: ['M15 5l-7 7 7 7'], abgleich: ['M21 12a9 9 0 01-15.5 6.2M3 12a9 9 0 0115.5-6.2', 'M19 2v4h-4M5 22v-4h4'],
    besuche: ['M5 7h14a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9a2 2 0 012-2z', 'M8.5 7V5a1.5 1.5 0 011.5-1.5h4A1.5 1.5 0 0115.5 5v2', 'M12 10.5v6M9 13.5h6'],
    tablette: ['M10.5 3.5a5 5 0 017 7l-7 7a5 5 0 01-7-7z', 'M9 9l6 6'], spritze: ['M18 3l3 3M19.5 4.5L16 8', 'M16 8l-9 9-3 1 1-3 9-9z', 'M12 8l4 4M9 11l2 2'], dokument: ['M6 3h8l4 4v14H6z', 'M14 3v4h4'], weiter: ['M9 5l7 7-7 7'],
    schloss: ['M7 11h10a2 2 0 012 2v6a2 2 0 01-2 2H7a2 2 0 01-2-2v-6a2 2 0 012-2z', 'M8 11V8a4 4 0 018 0v3'],
  };
  function bild(name) {
    const NS = 'http://www.w3.org/2000/svg', s = document.createElementNS(NS, 'svg');
    for (const [k, v] of Object.entries({ viewBox: '0 0 24 24', class: 'bild', 'aria-hidden': 'true' })) s.setAttribute(k, v);
    for (const d of BILDER[name]) { const p = document.createElementNS(NS, 'path'); p.setAttribute('d', d); s.append(p); }
    return s;
  }
  const knopf = (text, klasse, onclick, eig) => el('button', { type: 'button', klasse, onclick, ...eig }, ...(Array.isArray(text) ? text : [text]));

  document.getElementById('eingaben').addEventListener('submit', (x) => x.preventDefault());
  let meldungUhr = 0;
  function meldung(text, dazu) {
    clearTimeout(meldungUhr);
    leiste.replaceChildren(el('span', {}, text), ...(dazu ? [knopf(dazu[0], 'link', () => { leiste.replaceChildren(); dazu[1](); })] : []));
    meldungUhr = setTimeout(() => leiste.replaceChildren(), dazu ? 10000 : 5000);
  }

  // ---- Speicher (IndexedDB „unterwegs“, ein Fach mit Schlüsseln: kopf, gk, tresor, dek, b:<Besuch>, e:<Besuch>, d:<Ausdruck>:<Seite>, u:<Bericht>) -------------

  let datenbank = null;
  const db = () => datenbank ??= new Promise((ja, nein) => {
    const r = indexedDB.open('unterwegs', 1);
    r.onupgradeneeded = () => r.result.createObjectStore('g');
    r.onsuccess = () => { r.result.onclose = () => { datenbank = null; }; ja(r.result); };
    r.onerror = () => { datenbank = null; nein(r.error); };
  });
  /** Nach langer Pause verliert ein Handy die Verbindung zum Speicher (vor allem Safari). Dann einmal neu öffnen, sonst ginge eine Notiz verloren. */
  async function mitDb(f) { try { return await f(await db()); } catch { datenbank = null; return f(await db()); } }
  /** Ein Zug: f legt alles auf einmal ab (alles oder nichts). */
  const schreiben = (f) => mitDb((d) => new Promise((ja, nein) => {
    const t = d.transaction('g', 'readwrite', { durability: 'strict' });
    t.oncomplete = () => ja(); t.onerror = t.onabort = () => nein(t.error);
    f(t.objectStore('g'));
  }));
  const lesen = (f) => mitDb((d) => new Promise((ja, nein) => { const r = f(d.transaction('g').objectStore('g')); r.onsuccess = () => ja(r.result); r.onerror = () => nein(r.error); }));
  const holen = (k) => lesen((g) => g.get(k));
  const bereich = (art) => IDBKeyRange.bound(art + ':', art + ';', false, true);
  const alle = (art) => lesen((g) => g.getAll(bereich(art)));

  // ---- Stand ------------------------------------------------------------------------------------------------------------------

  /** Klartext ohne Patientenbezug: salz, runden, fehl, geraet, abgabe, schluessel, versatz, zuletzt, kontakt, tour {id, geholt, ablauf, einheit, fertig}, alt [{geraet, abgabe}], grund */
  let kopf = null;
  /** Nur offen: { kek, dek, lesen } */
  let offen = null;
  const besuche = new Map(), eintraege = new Map(), ausgang = new Set();
  let verbunden = false, unlesbar = 0, ansicht = 'start', gewaehlt = 0, letzteEingabe = Date.now(), verborgen = 0, letzteAenderung = 0;

  const jetzt = () => Math.floor(Date.now() / 1000) + (kopf?.versatz || 0);
  const kopfSichern = () => { const k = structuredClone(kopf); return schreiben((g) => g.put(k, 'kopf')); };

  // ---- Schlüssel --------------------------------------------------------------------------------------------------------------

  /** Code → Schlüssel: langsam ableiten, dann durch den Geräteschlüssel. Ohne dieses Gerät lässt sich nichts durchprobieren. */
  async function schluesselAus(code, gk, salz, runden) {
    const roh = await S.deriveBits({ name: 'PBKDF2', hash: 'SHA-256', salt: salz, iterations: runden }, await S.importKey('raw', T.encode(code), 'PBKDF2', false, ['deriveBits']), 256);
    const h = await S.sign('HMAC', gk, roh);
    return S.deriveKey({ name: 'HKDF', hash: 'SHA-256', salt: salz, info: T.encode('praxisherz-unterwegs-kek-v1') }, await S.importKey('raw', h, 'HKDF', false, ['deriveKey']), { name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']);
  }
  /** Runden für etwa eine Sekunde auf diesem Gerät, nie unter 600 000. */
  async function rundenMessen() {
    const k = await S.importKey('raw', T.encode('messen'), 'PBKDF2', false, ['deriveBits']), t = performance.now();
    await S.deriveBits({ name: 'PBKDF2', hash: 'SHA-256', salt: zufall(16), iterations: 200000 }, k, 256);
    return Math.min(5000000, Math.max(RUNDEN_MIN, Math.round(200000 * 1000 / Math.max(1, performance.now() - t) / 10000) * 10000));
  }
  async function zu(schluessel, wert, ort) {
    const iv = zufall(12);
    return { iv, ct: await S.encrypt({ name: 'AES-GCM', iv, additionalData: T.encode(ort) }, schluessel, T.encode(JSON.stringify(wert))) };
  }
  const auf = async (schluessel, x, ort) => JSON.parse(TD.decode(await S.decrypt({ name: 'AES-GCM', iv: x.iv, additionalData: T.encode(ort) }, schluessel, x.ct)));
  /** Dasselbe für Bytes (Seitenbilder der Ausdrucke), ohne Umweg über Text. */
  async function zuRoh(schluessel, bytes, ort) { const iv = zufall(12); return { iv, ct: await S.encrypt({ name: 'AES-GCM', iv, additionalData: T.encode(ort) }, schluessel, bytes) }; }
  const aufRoh = (schluessel, x, ort) => S.decrypt({ name: 'AES-GCM', iv: x.iv, additionalData: T.encode(ort) }, schluessel, x.ct);
  const ort = (art, kennung) => [kopf.geraet, kopf.tour?.id || '', art, kennung].join('|');

  /** Umschlag, den nur die Praxis öffnen kann. */
  async function versiegeln(mappe, bericht, n) {
    const praxis = await S.importKey('raw', unb64(kopf.schluessel), { name: 'ECDH', namedCurve: 'P-256' }, false, []);
    const paar = await S.generateKey({ name: 'ECDH', namedCurve: 'P-256' }, false, ['deriveBits']), epk = await S.exportKey('raw', paar.publicKey);
    const geheim = await S.deriveBits({ name: 'ECDH', public: praxis }, paar.privateKey, 256);
    const k = await S.deriveKey({ name: 'HKDF', hash: 'SHA-256', salt: epk, info: T.encode(INFO) }, await S.importKey('raw', geheim, 'HKDF', false, ['deriveKey']), { name: 'AES-GCM', length: 256 }, false, ['encrypt']);
    const iv = zufall(12), ct = await S.encrypt({ name: 'AES-GCM', iv, additionalData: T.encode([INFO, kopf.geraet, bericht, n].join('|')) }, k, T.encode(JSON.stringify(mappe)));
    return { bericht, n, geraet: kopf.geraet, epk: b64(epk), iv: b64(iv), ct: b64(ct) };
  }

  const CODE_TEXT = 'Nicht den Code des Handys nehmen. Acht Ziffern sind besser.';
  /** '' = gut, sonst was nicht geht. */
  function codeFehler(c) {
    if (!/^\d{6,}$/.test(c)) return 'Bitte mindestens sechs Ziffern.';
    if (/^(\d)\1+$/.test(c)) return 'Bitte nicht immer dieselbe Ziffer.';
    const schritt = Array.from(c).slice(1).map((x, i) => (Number(x) - Number(c[i]) + 10) % 10);
    if (schritt.every((x) => x === 1) || schritt.every((x) => x === 9)) return 'Bitte keine Reihe wie 123456.';
    const datum = (t, m) => Number(t) >= 1 && Number(t) <= 31 && Number(m) >= 1 && Number(m) <= 12;
    if ((c.length === 6 && datum(c.slice(0, 2), c.slice(2, 4))) || (c.length === 8 && ((datum(c.slice(0, 2), c.slice(2, 4)) && /^(19|20)/.test(c.slice(4))) || (/^(19|20)/.test(c) && datum(c.slice(6), c.slice(4, 6)))))) return 'Das sieht aus wie ein Datum. Bitte andere Ziffern.';
    return '';
  }

  // ---- Praxis ansprechen ------------------------------------------------------------------------------------------------------

  /** Antwort der Praxis oder null = nicht erreichbar. Nur eine Antwort in unserem Format zählt als verbunden (nicht: Mobilfunk ohne VPN, Wartungsseite). */
  async function praxis(was, daten, zugang, frist = FRIST) {
    const koerper = JSON.stringify({ format: FORMAT, ...daten }), ab = new AbortController(), t = setTimeout(() => ab.abort(), frist + koerper.length / 50);
    try {
      const r = await fetch(API + was, { method: 'POST', credentials: 'omit', cache: 'no-store', redirect: 'error', signal: ab.signal, headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...(zugang ? { Authorization: 'Bearer ' + zugang } : {}) }, body: koerper });
      const d = await r.json();
      if (d.format !== FORMAT || typeof d.zeit !== 'number') return null;
      if (kopf) { kopf.versatz = Math.abs(d.zeit - Date.now() / 1000) > 2 ? Math.round(d.zeit - Date.now() / 1000) : 0; kopf.kontakt = kopf.zuletzt = d.zeit; }
      return { ...d, ok: r.ok };
    } catch { return null; } finally { clearTimeout(t); }
  }

  let laeuft = null;
  /** Umschläge abgeben. Immer nur ein Abgleich zugleich; wer dazukommt, wartet auf denselben. */
  function abgleich() { return laeuft ??= abgleichen().catch(() => { verbunden = false; }).finally(() => { laeuft = null; standZeigen(); }); }

  async function abgleichen() {
    await kette;
    if (!kopf) return;
    // Frühere Kopplungen dieses Handys: nur noch abgeben, danach ist ihr Zugang weg
    for (const alt of [...(kopf.alt || [])]) {
      const seine = (await alle('u')).filter((u) => u.geraet === alt.geraet);
      let r = await stapel(seine, alt, { tour: '', leer: true });
      if (r === null) { verbunden = false; return; }
      if (r.stand === 'unbekannt') { if (!kopf.geraet) continue; r = await stapel(seine, kopf, {}); if (r === null) { verbunden = false; return; } }
      if (!(await alle('u')).some((u) => u.geraet === alt.geraet)) { kopf.alt = kopf.alt.filter((x) => x.geraet !== alt.geraet); await kopfSichern(); }
    }
    if (kopf.geraet) {
      const r = await stapel((await alle('u')).filter((u) => u.geraet === kopf.geraet), kopf, { tour: kopf.tour?.id || '', druck_weg: kopf.tour?.weg || [] });
      verbunden = r !== null;
      // Löschen nur, wenn die Praxis das ausdrücklich sagt. Ein Fehler dort ist kein Grund: Besuche und Umschläge bleiben, der nächste Abgleich versucht es wieder
      if (r && !['aktiv', 'gesperrt', 'unbekannt'].includes(r.stand)) { verbunden = false; return; }
      if (r) unlesbar = r.fehler?.length || 0;
      if (r && r.stand !== 'aktiv') { await raeumen(r.stand === 'gesperrt' ? 'gesperrt' : 'unbekannt'); return abgleichen(); }
      if (r) await kopfSichern();
      if (r?.drucke) await druckePruefen(r.drucke);
      await fertigPruefen();
    } else verbunden = true;
  }

  /** @return letzte Antwort oder null; quittierte Umschläge sind danach weg – nur genau die quittierte Fassung. */
  async function stapel(umschlaege, wer, dazu) {
    let r = null;
    for (let i = 0; i === 0 || i < umschlaege.length; i += 25) {
      const letzter = i + 25 >= umschlaege.length;
      r = await praxis('abgeben', { umschlaege: umschlaege.slice(i, i + 25), ...(letzter ? dazu : {}) }, `${wer.geraet}.${wer.abgabe}`);
      if (r === null || !Array.isArray(r.quittung)) return r;
      if (r.quittung.length) await schreiben((g) => { for (const q of r.quittung) { const a = g.get('u:' + q.bericht); a.onsuccess = () => { if (a.result && a.result.n === q.n) g.delete('u:' + q.bericht); }; } });
      await ausgangLesen();
    }
    return r;
  }
  async function ausgangLesen() { ausgang.clear(); for (const u of await alle('u')) ausgang.add(u.bericht); }

  // ---- Löschen und sperren ----------------------------------------------------------------------------------------------------

  /** Besuche, Eintragungen und ihr Schlüssel weg; Umschläge bleiben, bis die Praxis sie quittiert. */
  async function tourWeg() {
    await kette;
    delete kopf.tour;
    const k = structuredClone(kopf);
    await schreiben((g) => { g.delete(bereich('b')); g.delete(bereich('e')); g.delete(bereich('d')); g.delete('dek'); g.put(k, 'kopf'); });
    besuche.clear(); eintraege.clear(); druckDa.clear();
    if (offen) offen.dek = null;
  }
  /** Alles außer den Umschlägen und dem Zugang, der sie abgibt: nach fünf falschen Codes, einer Sperre oder wenn die Praxis das Handy nicht mehr kennt. */
  async function raeumen(grund) {
    await allesSichern();
    kopf = { alt: [...(kopf.alt || []), ...(kopf.geraet ? [{ geraet: kopf.geraet, abgabe: kopf.abgabe }] : [])], versatz: kopf.versatz || 0, kontakt: kopf.kontakt || 0, grund };
    const k = structuredClone(kopf);
    await schreiben((g) => { g.delete(bereich('b')); g.delete(bereich('e')); g.delete(bereich('d')); for (const x of ['dek', 'tresor', 'gk']) g.delete(x); g.put(k, 'kopf'); });
    offen = null; besuche.clear(); eintraege.clear(); druckDa.clear();
    zeigen('koppeln');
  }
  /** Alles erledigt und in der Praxis: Tour löschen, aber nicht, während noch jemand nachträgt. */
  async function fertigPruefen() {
    if (!kopf?.tour?.fertig || ausgang.size || geaendert.size || unlesbar || (offen && (['besuch', 'ausdruck'].includes(ansicht) || Date.now() - letzteAenderung < FERTIG_NACH * 1000))) return;
    kopf.grund = 'fertig';
    await tourWeg();
    await stapel([], kopf, { tour: '' });
    if (offen) zeigen('start'); else if (ansicht === 'code' && !app.querySelector('input').value) codeSeite();
  }
  /** 24 Stunden vorbei oder Uhr zurückgestellt: Besuche löschen, noch vor der Codeeingabe. */
  async function ablaufPruefen() {
    if (!kopf?.tour) return false;
    if (jetzt() <= kopf.tour.ablauf && jetzt() >= (kopf.zuletzt || 0) - UHR_ZURUECK) return false;
    await allesSichern();
    await tourWeg();
    kopf.grund = 'ablauf';
    kopf.zuletzt = jetzt();
    await kopfSichern();
    return true;
  }
  async function sperren() {
    if (!offen) return;
    await allesSichern();
    offen = null; besuche.clear(); eintraege.clear(); gewaehlt = 0;
    leiste.replaceChildren();
    zeigen('code');
  }

  // ---- Eintragen --------------------------------------------------------------------------------------------------------------

  const leer = () => ({ bericht: hex(zufall(16)), n: 0, zeit: 0, erledigt: 0, haken: [], anamnese: '', befund: '', therapie: '', notiz: '', werte: {}, wertezeit: 0, wunsch: '', arten: [] });
  const eintrag = (id) => { if (!eintraege.has(id)) eintraege.set(id, leer()); return eintraege.get(id); };
  const zeilen = (t) => t.split('\n').map((x) => x.trim()).filter(Boolean);

  const mappe = (b, e) => ({
    besuch: { id: b.id, rid: b.rid, fassung: b.fassung, name: b.name, geb: b.geb }, tour: kopf.tour.id, zeit: e.zeit, erledigt: e.erledigt, haken: e.haken, anamnese: e.anamnese, befund: e.befund, therapie: e.therapie, notiz: e.notiz,
    werte: { ...e.werte, einheit: kopf.tour.einheit, zeit: e.wertezeit }, wunsch: { zeilen: zeilen(e.wunsch), arten: e.arten },
  });

  let kette = Promise.resolve(), sicherUhr = 0, abgleichUhr = 0;
  const geaendert = new Set();
  /** Nach dem Tippen: eine Sekunde Ruhe, dann speichern. */
  function merken(id) { geaendert.add(id); letzteAenderung = Date.now(); clearTimeout(sicherUhr); sicherUhr = setTimeout(jetztSichern, 1000); }
  /** Entwurf und Umschlag in einem Zug schreiben. */
  function jetztSichern() {
    clearTimeout(sicherUhr);
    for (const id of geaendert) {
      geaendert.delete(id);
      const b = besuche.get(id), e = eintraege.get(id);
      if (!offen?.dek || !b || !e || !kopf.tour) continue;
      e.n++; e.zeit = jetzt();
      const bild = structuredClone(e), dek = offen.dek, wo = ort('e', id), m = mappe(b, bild);
      kopf.tour.fertig = [...besuche.keys()].every((x) => eintraege.get(x)?.erledigt > 0);
      const geraet = kopf.geraet;
      kette = kette.then(async () => {
        const [entwurf, umschlag] = await Promise.all([zu(dek, bild, wo), versiegeln(m, bild.bericht, bild.n)]);
        if (kopf.geraet !== geraet || !kopf.tour) return;
        const k = structuredClone(kopf);
        await schreiben((g) => { g.put(entwurf, 'e:' + id); g.put(umschlag, 'u:' + bild.bericht); g.put(k, 'kopf'); });
        ausgang.add(bild.bericht);
        standZeigen();
        clearTimeout(abgleichUhr); abgleichUhr = setTimeout(abgleich, 5000);
      }).catch(() => { geaendert.add(id); meldung('Auf dem Handy nicht gespeichert. Es wird gleich noch einmal versucht.'); clearTimeout(sicherUhr); sicherUhr = setTimeout(jetztSichern, 3000); });
    }
    return kette;
  }
  /** Vor dem Sperren oder Löschen: auch das, was während des Sicherns noch getippt wurde. */
  async function allesSichern() { for (let i = 0; i < 3 && (i === 0 || geaendert.size); i++) await jetztSichern(); }
  function erledigt(id, ja) {
    eintrag(id).erledigt = ja ? jetzt() : 0;
    geaendert.add(id); letzteAenderung = Date.now(); jetztSichern();
    if (ansicht === 'besuch') history.back(); else zeigen('liste');
    if (ja) meldung('Besuch erledigt.', ['Rückgängig', () => erledigt(id, false)]);
  }

  // ---- Öffnen und koppeln -----------------------------------------------------------------------------------------------------

  async function oeffnen(code) {
    // Der Zähler steht, bevor gerechnet wird: Wer die App mittendrin schließt, gewinnt keinen Versuch
    const seiner = kopf;
    await schreiben((g) => {
      const a = g.get('kopf');
      a.onsuccess = () => { if (a.result?.geraet !== seiner.geraet) return; seiner.fehl = (a.result.fehl || 0) + 1; g.put(structuredClone(seiner), 'kopf'); };
    });
    let kek, t;
    try { kek = await schluesselAus(code, await holen('gk'), kopf.salz, kopf.runden); t = await auf(kek, await holen('tresor'), ort0('tresor')); } catch { t = null; }
    if (kopf !== seiner) return '';          // inzwischen gesperrt: nichts mehr öffnen
    if (!t) {
      if (kopf.fehl >= FALSCH_MAX) { await raeumen('falsch'); abgleich(); return ''; }
      return `Der Code stimmt nicht. Noch ${mal(FALSCH_MAX - kopf.fehl, 'Versuch', 'Versuche')}, dann werden die Besuche hier gelöscht.`;
    }
    kopf.fehl = 0; delete kopf.grund;
    const meins = offen = { kek, dek: null, lesen: t.lesen };
    if (kopf.tour) {
      const d = await auf(kek, await holen('dek'), ort0('dek'));
      offen.dek = await S.importKey('raw', unb64(d.dek), 'AES-GCM', false, ['encrypt', 'decrypt']);
      for (const x of await alle('b')) { const b = await auf(offen.dek, x, ort('b', x.id)); besuche.set(b.id, b); }
      for (const [id] of besuche) { const x = await holen('e:' + id); if (x) eintraege.set(id, { ...leer(), ...(await auf(offen.dek, x, ort('e', id))) }); }
    }
    // Während des Öffnens gesperrt, gelöscht oder abgelaufen: Entschlüsseltes gleich wieder vergessen
    if (offen !== meins || kopf !== seiner) { offen = null; besuche.clear(); eintraege.clear(); return ''; }
    if (!kopf.tour) { besuche.clear(); eintraege.clear(); }
    await kopfSichern();
    letzteEingabe = Date.now();
    druckeLaden();
    zeigen(kopf.tour ? 'liste' : 'start');
    abgleich();
    return '';
  }
  const ort0 = (art) => [kopf.geraet, art].join('|');

  async function koppeln(kopplung, code) {
    // Erst alles Langsame, dann der Einmalcode: Bricht es vorher ab, ist er nicht verbraucht
    const gk = await S.generateKey({ name: 'HMAC', hash: 'SHA-256', length: 256 }, false, ['sign']), salz = zufall(16), runden = await rundenMessen(), kek = await schluesselAus(code, gk, salz, runden);
    const r = await praxis('koppeln', { code: kopplung });
    if (!r) return 'Praxis nicht erreichbar. WLAN oder VPN prüfen.';
    if (!r.ok) return r.error || 'Das hat nicht geklappt.';
    kopf = { alt: kopf?.alt || [], salz, runden, fehl: 0, geraet: r.geraet, abgabe: r.abgabe, schluessel: r.schluessel, versatz: Math.round(r.zeit - Date.now() / 1000), zuletzt: r.zeit, kontakt: r.zeit };
    kopf.dauerhaft = await navigator.storage?.persist?.().catch(() => false) || false;
    const tresor = await zu(kek, { lesen: r.lesen }, ort0('tresor')), k = structuredClone(kopf);
    await schreiben((g) => { g.put(gk, 'gk'); g.put(tresor, 'tresor'); g.put(k, 'kopf'); });
    offen = { kek, dek: null, lesen: r.lesen };
    verbunden = true;
    zeigen('start');
    abgleich();
    return '';
  }

  async function tourHolen(ids) {
    const r = await praxis('tour', { besuche: ids }, `${kopf.geraet}.${offen.lesen}`);
    if (!r) return 'Praxis nicht erreichbar. WLAN oder VPN prüfen.';
    if (!r.ok) return r.error;
    if (!offen) return '';
    const seiner = kopf, roh = zufall(32), dek = await S.importKey('raw', roh, 'AES-GCM', false, ['encrypt', 'decrypt']);
    kopf.tour = { ...r.tour, einheit: r.einheit, bausteine: r.bausteine || {}, ausdrucke: r.ausdrucke || '', fertig: false };
    delete kopf.grund;
    const d = await zu(offen.kek, { dek: b64(roh) }, ort0('dek')), k = structuredClone(kopf);
    const fertig = await Promise.all(r.besuche.map(async (b, i) => [b.id, { ...(await zu(dek, { ...b, folge: i }, ort('b', b.id))), id: b.id }]));
    if (kopf !== seiner) return '';
    await schreiben((g) => { g.delete(bereich('b')); g.delete(bereich('e')); g.delete(bereich('d')); g.put(d, 'dek'); for (const [id, x] of fertig) g.put(x, 'b:' + id); g.put(k, 'kopf'); });
    if (!offen || kopf !== seiner) return '';
    besuche.clear(); eintraege.clear();
    r.besuche.forEach((b, i) => besuche.set(b.id, { ...b, folge: i }));
    offen.dek = dek;
    druckDa.clear();
    druckeLaden();          // läuft nebenher: Die Liste steht sofort, die Bilder kommen nach
    zeigen('liste');
    return '';
  }

  // ---- Ausdrucke aus T2med ----------------------------------------------------------------------------------------------------

  /** druckDa = Seiten, die auf diesem Handy gespeichert sind („<Kennung>:<Seite>“); druckWeg = Kennungen, die es in der Praxis für diesen Patienten nicht mehr gibt */
  const druckDa = new Set(), druckWeg = new Set();
  let druckNr = 0, druckLaeuft = null, druckFehler = '';
  const DRUCKART = { plan: ['Medikationsplan', 'tablette'], impfung: ['Impfungen', 'spritze'], sonstiges: ['Sonstiges', 'dokument'] };
  const druckTag = (s) => new Date(s * 1000).toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'Europe/Berlin' });          // wie am PC, auch wenn das Handy anders steht
  const seitenVon = (d) => Array.from({ length: d.seiten }, (_, i) => `${d.k}:${i + 1}`);
  const druckGanz = (d) => d.mit && seitenVon(d).every((s) => druckDa.has(s));
  const alleDrucke = () => [...besuche.values()].flatMap((b) => b.drucke || []);

  /**
   * Beim Abgleich sagt die Praxis, welche Ausdrucke nicht mehr zu ihrem Patienten gehören (weg: gleich löschen, auch ohne Code) und welche überholt sind (anders: bleiben, mit Hinweis).
   * Was weg ist, meldet der nächste Abgleich zurück; dann verschwindet am PC der Hinweis.
   */
  async function druckePruefen(x) {
    if (!kopf?.tour || x.tour !== kopf.tour.id || !Array.isArray(x.weg) || !Array.isArray(x.anders)) return;
    const war = kopf.tour.weg || [], weg = x.weg.filter((k) => typeof k === 'string' && !war.includes(k));
    if (!weg.length && String(x.anders) === String(kopf.tour.anders || [])) return;
    kopf.tour.weg = [...war, ...weg]; kopf.tour.anders = x.anders;
    const k = structuredClone(kopf);
    await schreiben((g) => { for (const w of weg) g.delete(bereich('d:' + w)); g.put(k, 'kopf'); });
    for (const w of weg) { druckWeg.add(w); for (const s of [...druckDa]) if (s.startsWith(w + ':')) druckDa.delete(s); }
    if (weg.length) { clearTimeout(abgleichUhr); abgleichUhr = setTimeout(abgleich, 1000); }
    if (!offen) return;
    if (ansicht === 'ausdruck' && weg.includes(blatt)) history.back();
    if (weg.length) meldung('Ein Ausdruck wurde in der Praxis entfernt. Er ist auch hier gelöscht.');
    druckZeigen();
  }

  /**
   * Fehlende Seiten holen, zwei zugleich, zuerst die Medikationspläne. Jede liegt mit demselben Schlüssel wie die Besuche verschlüsselt im Speicher und geht mit ihnen.
   * Nach jedem Warten wird geprüft, ob Kopplung, Tour und Schlüssel noch dieselben sind; zuletzt noch einmal in dem Zug, der schreibt. Sonst bliebe nach dem Löschen etwas liegen.
   */
  async function druckeLaden() {
    if (!offen?.dek || !kopf?.tour || (druckLaeuft && druckLaeuft.meins === offen && druckLaeuft.tour === kopf.tour.id)) return;
    const nr = ++druckNr, seiner = kopf, meins = offen, dek = offen.dek, tour = kopf.tour.id, geraet = kopf.geraet;
    const gilt = () => nr === druckNr && kopf === seiner && offen === meins && offen.dek === dek && kopf.tour?.id === tour;
    druckLaeuft = { meins, tour }; druckFehler = ''; druckWeg.clear(); for (const k of kopf.tour.weg || []) druckWeg.add(k);
    try {
      const da = await lesen((g) => g.getAllKeys(bereich('d')));
      if (!gilt()) return;
      druckDa.clear(); for (const k of da) druckDa.add(k.slice(2));
      const rest = alleDrucke().filter((d) => d.mit && !druckWeg.has(d.k)).sort((x, y) => (y.art === 'plan') - (x.art === 'plan')).flatMap(seitenVon).filter((s) => !druckDa.has(s));
      druckZeigen();
      const einer = async () => {
        while (rest.length && gilt() && !druckFehler) {
          const s = rest.shift(), [k, n] = s.split(':');
          if (druckWeg.has(k)) continue;
          const r = await praxis('seite', { tour, k, seite: Number(n) }, `${geraet}.${meins.lesen}`, FRIST_SEITE);
          if (!gilt()) return;
          if (!r) { druckFehler = 'netz'; return; }
          if (!r.ok || typeof r.bild !== 'string') { if (r.stand && r.stand !== 'aktiv') { druckFehler = 'netz'; abgleich(); return; } druckWeg.add(k); continue; }
          const x = await zuRoh(dek, unb64(r.bild), ort('d', s));
          if (!gilt()) return;
          if (druckWeg.has(k)) continue;
          let drin = false, raus = false;
          try {
            await schreiben((g) => { const a = g.get('kopf'); a.onsuccess = () => { raus = !!a.result?.tour?.weg?.includes(k); if (a.result?.geraet === geraet && a.result.tour?.id === tour && !raus) { g.put(x, 'd:' + s); drin = true; } }; });
          } catch { druckFehler = 'voll'; return; }          // Speicher voll: aufhören, Notizen gehen vor
          if (raus) continue;
          if (!gilt() || !drin) return;
          druckDa.add(s); druckZeigen();
        }
      };
      await Promise.all([einer(), einer()]);
    } catch { if (nr === druckNr) druckFehler = 'netz'; } finally { if (nr === druckNr) { druckLaeuft = null; druckZeigen(); } }
  }

  /** Zeile über der Liste und Karte am offenen Besuch auf den Stand bringen, ohne den Rest anzufassen (dort wird vielleicht getippt). */
  function druckZeigen() {
    if (!offen) return;
    const z = document.querySelector('[data-druckstand]');
    if (z) z.replaceWith(druckStand());
    const b = ansicht === 'besuch' && besuche.get(gewaehlt), k = document.querySelector('[data-drucke]');
    if (b && k) k.replaceWith(druckKarte(b));
  }
  const ueberholt = (d) => (kopf?.tour?.anders || []).includes(d.k);
  const nachladen = () => knopf('Nachladen', 'link', () => { druckeLaden(); druckZeigen(); });
  function druckStand() {
    const l = alleDrucke(), mit = l.filter((d) => d.mit && !druckWeg.has(d.k)), da = mit.filter(druckGanz).length, fehlt = l.filter((d) => d.fehlt).length, gross = l.filter((d) => !d.mit && !d.fehlt).length;
    const neu = l.filter((d) => druckWeg.has(d.k) || ueberholt(d)).length, ohne = [...besuche.values()].filter((b) => !b.drucke?.length).length, an = kopf.tour?.ausdrucke;
    const kasten = (...x) => el('p', { klasse: 'druckstand', role: 'status', 'data-druckstand': true }, ...x);
    if (!l.length && !an) return el('p', { hidden: true, 'data-druckstand': true });
    if (an === 'nein') return kasten('Ausdrucke aus T2med kommen nicht mit.');
    if (!l.length) return kasten('Ausdrucke: Für diese Besuche ist nichts gedruckt.');
    if (druckLaeuft && da < mit.length) return kasten(`Ausdrucke ${da} von ${mit.length}`);
    if (da < mit.length) return kasten(el('strong', {}, mal(mit.length - da, 'Ausdruck fehlt', 'Ausdrucke fehlen')), druckFehler === 'voll' ? ' Der Speicher ist voll.' : '', nachladen());
    const rest = [neu ? mal(neu, 'Ausdruck', 'Ausdrucke') + ' in der Praxis geändert. Bitte Besuche neu holen.' : '', fehlt ? mal(fehlt, 'Ausdruck ist', 'Ausdrucke sind') + ' defekt. Bitte neu drucken.' : '',
      gross ? mal(gross, 'Ausdruck ist', 'Ausdrucke sind') + ' zu groß und nicht dabei.' : '', ohne ? `Für ${mal(ohne, 'Besuch', 'Besuche')} ist nichts gedruckt.` : ''].filter(Boolean);
    return kasten([neu || fehlt || gross ? '' : (ohne ? 'Ausdrucke dabei.' : 'Alle Ausdrucke dabei'), ...rest].filter(Boolean).join(' '));
  }
  function druckKarte(b) {
    const l = b.drucke || [];
    if (!l.length && kopf.tour?.ausdrucke !== 'mit') return el('p', { hidden: true, 'data-drucke': true });
    if (!l.length) return el('section', { klasse: 'karte', 'data-drucke': true }, el('h2', {}, 'Ausdrucke aus T2med'), el('p', { klasse: 'leise' }, 'Kein Ausdruck dabei.'));
    return el('section', { klasse: 'karte', 'data-drucke': true }, el('h2', {}, 'Ausdrucke aus T2med'), l.map((d) => {
      const [name, b1] = DRUCKART[d.art] || DRUCKART.sonstiges, da = druckGanz(d);
      const innen = [bild(b1), el('span', {}, el('small', {}, name), el('strong', {}, 'Ausdruck vom ' + druckTag(d.vom)), el('small', {}, mal(d.seiten, 'Seite', 'Seiten') + (d.laut ? ' · Im Ausdruck steht: ' + tag(d.laut) : '')), d.alt ? el('em', {}, 'älter als 3 Monate') : null, ueberholt(d) && !druckWeg.has(d.k) ? el('em', {}, 'In der Praxis geändert. Bitte neu holen.') : null)];
      if (da) return knopf([...innen, bild('weiter')], 'druckzeile', () => { blatt = d.k; zeigen('ausdruck', b.id); });
      const warum = d.fehlt ? 'nicht dabei: defekt, bitte neu drucken' : !d.mit ? 'nicht dabei: zu groß' : (druckWeg.has(d.k) ? 'nicht dabei: In der Praxis geändert. Bitte Besuche neu holen.' : (druckLaeuft ? 'wird geladen …' : (druckFehler === 'voll' ? 'nicht dabei: Speicher voll' : 'nicht dabei: Verbindung abgebrochen')));
      return el('div', {}, el('div', { klasse: 'druckzeile' }, innen), el('p', { klasse: 'leise' }, warum + ' ', d.mit && !druckLaeuft && !druckWeg.has(d.k) ? nachladen() : null));
    }), el('p', { klasse: 'leise' }, 'Seitdem kann sich in T2med etwas geändert haben.' + (l.some((d) => d.art === 'impfung') ? ' Die Impfliste sagt nicht, welcher Impfschutz besteht.' : '')));
  }

  let blatt = '';
  /** Ein Ausdruck: Entschlüsselt wird erst hier, gezeichnet auf Leinwände; beim Verlassen und Sperren leert zeigen() sie. */
  function ausdruckSeite() {
    const b = besuche.get(gewaehlt), d = b?.drucke?.find((x) => x.k === blatt), k = blatt, meins = offen, dek = offen.dek;
    if (!d) return zeigen(b ? 'besuch' : 'liste', gewaehlt);
    const seiten = el('main', { klasse: 'blaetter' }), gross = knopf('Größer', 'zweit', () => { const an = seiten.classList.toggle('weit'); gross.setAttribute('aria-pressed', String(an)); gross.textContent = an ? 'Kleiner' : 'Größer'; });
    app.replaceChildren(el('header', { klasse: 'kopf blattkopf' }, knopf([bild('zurueck'), 'Zurück'], 'link', () => history.back()), gross,
      el('div', {}, el('p', {}, el('strong', {}, b.name), b.geb ? ', ' + tag(b.geb) : ''), el('p', { klasse: 'gross' }, 'Ausdruck vom ' + druckTag(d.vom)), el('p', { klasse: 'leise' }, (DRUCKART[d.art] || DRUCKART.sonstiges)[0] + (d.laut ? ' · Im Ausdruck steht: ' + tag(d.laut) : '')), d.alt ? el('p', { klasse: 'hinweis' }, 'Älter als 3 Monate.') : null, ueberholt(d) ? el('p', { klasse: 'hinweis' }, 'In der Praxis geändert. Bitte neu holen.') : null)), seiten);
    const gilt = () => ansicht === 'ausdruck' && blatt === k && offen === meins && seiten.isConnected;
    return (async () => {
      for (const [i, s] of seitenVon(d).entries()) {
        const leinwand = el('canvas', { role: 'img', 'aria-label': `Seite ${i + 1} von ${d.seiten}` });
        try {
          const x = await holen('d:' + s);
          if (!gilt()) return;
          const bmp = await createImageBitmap(new Blob([await aufRoh(dek, x, ort('d', s))]));
          if (!gilt()) { bmp.close(); return; }
          leinwand.width = bmp.width; leinwand.height = bmp.height; leinwand.getContext('2d').drawImage(bmp, 0, 0); bmp.close();
          seiten.append(el('figure', { klasse: leinwand.width > leinwand.height ? 'quer' : '' }, leinwand, el('figcaption', { klasse: 'leise mitte' }, `Seite ${i + 1} von ${d.seiten}`)));
        } catch { if (gilt()) seiten.append(el('p', { klasse: 'fehler' }, `Seite ${i + 1} lässt sich nicht öffnen. Bitte in der Praxis neu holen.`)); }
      }
    })();
  }

  // ---- Ansichten --------------------------------------------------------------------------------------------------------------

  const wartet = () => mal(ausgang.size, 'Eintrag wartet', 'Einträge warten') + ' auf die Praxis.';
  function standText() {
    if (!verbunden) return ['gelb', 'Ohne Netz' + (kopf?.kontakt ? ' · Stand ' + uhr(kopf.kontakt) : '')];
    if (ausgang.size) return ['gelb', mal(ausgang.size, 'Eintrag', 'Einträge') + ' noch nicht in der Praxis'];
    return ['gruen', 'Alles in der Praxis' + (kopf?.kontakt ? ', ' + uhr(kopf.kontakt) : '')];
  }
  function standZeigen() {
    for (const p of document.querySelectorAll('[data-stand]')) { const [farbe, text] = standText(); p.className = 'stand ' + farbe; p.textContent = text; }
    for (const p of document.querySelectorAll('[data-warten]')) p.hidden = !ausgang.has(p.dataset.warten);
    for (const p of document.querySelectorAll('[data-wartet]')) { p.textContent = ausgang.size ? wartet() : ''; p.hidden = !ausgang.size; }
    if (ansicht === 'abgleich' && offen) abgleichSeite();
  }

  function zeigen(was, id) {
    if (was !== 'code' && was !== 'koppeln' && was !== 'installieren' && !offen) was = kopf?.geraet ? 'code' : 'koppeln';
    const neu = was !== ansicht || id !== undefined;
    if ((was === 'besuch' && !['besuch', 'ausdruck'].includes(ansicht)) || (was === 'ausdruck' && ansicht !== 'ausdruck')) history.pushState({ u: 1 }, '');          // Zurück des Handys führt zur Liste; in der Adresse steht nichts
    for (const c of app.querySelectorAll('canvas')) c.width = c.height = 0;          // Bilder nicht im Speicher stehen lassen
    ansicht = was; gewaehlt = id || 0;
    ({ installieren, koppeln: koppelnSeite, code: codeSeite, start: startSeite, auswahl: auswahlSeite, liste: listeSeite, besuch: besuchSeite, ausdruck: ausdruckSeite, abgleich: abgleichSeite })[was]();
    standZeigen();
    if (neu) window.scrollTo(0, 0);
  }
  window.addEventListener('popstate', () => { if (ansicht === 'ausdruck') zeigen('besuch', gewaehlt); else if (ansicht === 'besuch') { jetztSichern(); zeigen('liste'); } });

  const kopfzeile = (titel, unter) => el('header', { klasse: 'kopf' }, el('div', {}, el('h1', {}, titel), unter ? el('p', { klasse: 'leise' }, unter) : null), el('span', { klasse: 'stand', 'data-stand': true }));
  const unten = (aktiv) => el('nav', { klasse: 'unten', 'aria-label': 'Bereiche' }, [['liste', 'besuche', 'Besuche'], ['abgleich', 'abgleich', 'Abgleich']].map(([wohin, b, text]) => knopf([bild(b), text], aktiv === wohin ? 'an' : '', () => zeigen(wohin === 'liste' && !kopf.tour ? 'start' : wohin), { 'aria-current': aktiv === wohin ? 'page' : null })));
  /** Formular ohne Absenden an den Server: f gibt '' oder einen Fehlertext zurück. */
  function formular(f, ...kinder) {
    const fehler = el('p', { klasse: 'fehler', role: 'alert', hidden: true }), form = el('form', { novalidate: true, autocomplete: 'off' }, ...kinder);
    form.insertBefore(fehler, form.lastChild);
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const b = form.querySelector('[type=submit]'), text = b.textContent;
      if (b.disabled) return;
      b.disabled = true; b.textContent = 'Moment …'; fehler.hidden = true;
      let t;
      try { t = await f(form); } catch { t = 'Das hat nicht geklappt. Bitte noch einmal.'; }
      b.disabled = false; b.textContent = text;
      if (t) { fehler.textContent = t; fehler.hidden = false; }
    });
    return form;
  }
  const codeFeld = (name, text) => el('label', {}, text, el('input', { name, type: 'password', inputmode: 'numeric', pattern: '[0-9]*', maxlength: 20, autocomplete: 'off', required: true }));

  const IOS = /iPhone|iPad|iPod/.test(navigator.userAgent) || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1);
  const alsApp = () => navigator.standalone === true || matchMedia('(display-mode: standalone)').matches;

  function installieren() {
    app.replaceChildren(el('main', { klasse: 'schmal' }, el('h1', {}, 'Unterwegs'), el('section', { klasse: 'karte' }, el('p', {}, 'Bitte zuerst zum Home-Bildschirm hinzufügen. Nur dort bleiben die Besuche ohne Netz erhalten.'),
      el('ol', {}, el('li', {}, 'Unten auf das Teilen-Zeichen tippen (Kasten mit Pfeil nach oben).'), el('li', {}, '„Zum Home-Bildschirm“ wählen, dann „Hinzufügen“.'), el('li', {}, 'Safari schließen und das neue Symbol „Unterwegs“ öffnen.')))));
  }

  const GRUND = { falsch: 'Fünfmal ein falscher Code: Die Besuche sind auf diesem Handy gelöscht.', gesperrt: 'Dieses Handy wurde gesperrt. Die Besuche sind hier gelöscht.', unbekannt: 'Die Praxis kennt dieses Handy nicht mehr. Bitte neu koppeln.',
    fertig: 'Alle Besuche sind erledigt und in der Praxis. Die Liste ist geleert.', ablauf: 'Die Besuche waren älter als 24 Stunden und lassen sich nicht mehr öffnen.' };
  const grundKarte = () => (kopf?.grund ? el('p', { klasse: 'hinweis' }, GRUND[kopf.grund] || '') : null);

  let kopplungscode = '';
  function koppelnSeite() {
    const kasten = kopplungscode === ''
      ? formular((f) => {
        const c = f.elements.kopplung.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
        if (c.length !== 10) return 'Der Code hat zehn Zeichen.';
        kopplungscode = c; koppelnSeite(); return '';
      }, el('p', {}, 'Den Code zeigt Praxisherz am PC: Praxis → Hausbesuche → Handy → „Handy koppeln“.'),
      el('label', {}, 'Code aus Praxisherz', el('input', { name: 'kopplung', autocapitalize: 'characters', autocorrect: 'off', spellcheck: 'false', autocomplete: 'off', maxlength: 14, klasse: 'gross' })), el('button', { type: 'submit', klasse: 'haupt' }, 'Weiter'))
      : formular(async (f) => {
        const c = f.elements.code.value, schlecht = codeFehler(c);
        if (schlecht) return schlecht;
        if (c !== f.elements.code2.value) return 'Die beiden Eingaben sind nicht gleich.';
        const t = await koppeln(kopplungscode, c);
        if (t && !t.startsWith('Praxis nicht')) { kopplungscode = ''; koppelnSeite(); meldung(t); return ''; }
        if (!t) kopplungscode = '';
        return t;
      }, el('h2', {}, 'Eigener Code'), el('p', {}, 'Mit diesem Code öffnen Sie „Unterwegs“. ' + CODE_TEXT), codeFeld('code', 'Eigener Code'), codeFeld('code2', 'Noch einmal'),
      el('p', { klasse: 'leise' }, 'Er schützt, wenn jemand Ihr entsperrtes Handy nimmt. Gegen Profis schützt er allein nicht. Ein verlorenes Handy sofort in Praxisherz sperren.'), el('button', { type: 'submit', klasse: 'haupt' }, 'Koppeln'));
    app.replaceChildren(el('main', { klasse: 'schmal' }, el('h1', {}, 'Unterwegs'), grundKarte(), el('p', { klasse: 'hinweis', 'data-wartet': true, hidden: true }), el('section', { klasse: 'karte' }, kasten), el('p', { klasse: 'leise mitte' }, el('a', { href: '/hilfe/unterwegs' }, 'Anleitung'))));
    standZeigen();
    app.querySelector('input')?.focus();
  }

  function codeSeite() {
    app.replaceChildren(el('main', { klasse: 'schmal' }, el('div', { klasse: 'schloss' }, bild('schloss')), el('h1', {}, 'Unterwegs'), grundKarte(),
      el('section', { klasse: 'karte' }, formular((f) => { const c = f.elements.code.value; f.elements.code.value = ''; return c === '' ? 'Bitte den Code eingeben.' : oeffnen(c); }, codeFeld('code', 'Ihr Code'), el('button', { type: 'submit', klasse: 'haupt' }, 'Öffnen'))),
      el('p', { klasse: 'leise mitte', 'data-wartet': true, hidden: true })));
    app.querySelector('input').focus();
    neueFassung();
  }

  function startSeite() {
    app.replaceChildren(kopfzeile('Besuche'), el('main', {}, grundKarte(), el('section', { klasse: 'karte mitte' }, el('p', {}, 'Keine Besuche auf diesem Handy.'), knopf('Besuche von heute holen', 'haupt', () => zeigen('auswahl')))), unten('liste'));
  }

  async function auswahlSeite() {
    app.replaceChildren(kopfzeile('Mitnehmen'), el('main', {}, el('p', { klasse: 'leise mitte' }, 'Die Praxis wird gefragt …')), unten('liste'));
    const zurueck = knopf('Zurück', 'zweit', () => zeigen(kopf.tour ? 'liste' : 'start'));
    const sagen = (t) => app.querySelector('main').replaceChildren(el('section', { klasse: 'karte mitte' }, el('p', {}, t), zurueck, el('p', { klasse: 'leise' }, el('a', { href: '/hilfe/handy' }, 'Verbindung prüfen'))));
    await jetztSichern(); await abgleich();
    if (ansicht !== 'auswahl' || !offen) return;
    if (ausgang.size) return void sagen('Erst abgleichen: ' + wartet());
    const r = await praxis('auswahl', {}, `${kopf.geraet}.${offen.lesen}`);
    if (ansicht !== 'auswahl' || !offen) return;
    verbunden = r !== null; standZeigen();
    if (!r) return void sagen('Praxis nicht erreichbar. WLAN oder VPN prüfen.');
    if (!r.ok) { if (r.stand) abgleich(); return void sagen(r.error); }
    if (!r.besuche.length) return void sagen('Für heute ist kein Besuch vorgemerkt.');
    const f = formular(async (x) => {
      const ids = [...x.querySelectorAll('input:checked')].map((i) => Number(i.value));
      return ids.length ? tourHolen(ids) : 'Bitte mindestens einen Besuch wählen.';
    }, el('ul', { klasse: 'wahl' }, r.besuche.map((b, i) => el('li', {}, el('label', {}, el('input', { type: 'checkbox', value: b.id, checked: i < r.hoechstens }), el('span', {}, el('strong', {}, b.name), el('small', {}, [b.geb ? tag(b.geb) : '', b.ort].filter(Boolean).join(' · ')))), b.dringend ? el('span', { klasse: 'marke rot' }, 'dringend') : null))),
    r.besuche.length > r.hoechstens ? el('p', { klasse: 'leise' }, `Höchstens ${r.hoechstens} auf einmal.`) : null, el('button', { type: 'submit', klasse: 'haupt' }, 'Mitnehmen'));
    app.querySelector('main').replaceChildren(kopf.tour ? el('p', { klasse: 'hinweis' }, 'Die jetzige Liste wird ersetzt. Ihre Einträge sind schon in der Praxis.') : '', el('section', { klasse: 'karte' }, f));
  }

  const wo = (b, kurz) => [b.geb ? tag(b.geb) : '', ...(b.heim ? [kurz ? '' : b.heim.name, b.heim.bereich, b.platz?.stock, b.heim.zimmer ? 'Zi. ' + b.heim.zimmer : ''] : [])].filter(Boolean).join(' · ');
  /** Weg zur Tür; im Heim steht das Stockwerk schon in der Zeile darüber. */
  const tuer = (b) => b.platz && !b.heim ? [[b.platz.stock, b.platz.tuer].filter(Boolean).join(', '), b.platz.klingel ? 'Klingel ' + b.platz.klingel : ''].filter(Boolean).join(' · ') : '';
  const ruf = (r, klasse, text) => el('a', { klasse: 'knopf ' + klasse, href: 'tel:' + r.wahl }, bild('anruf'), text);

  /** Karte: Hinaus geht nur die Adresse, nie ein Name, und erst nach dem zweiten Tipp. */
  function karte(b, platz) {
    if (platz.querySelector('.kartenfrage')) return void platz.querySelector('.kartenfrage').remove();
    const q = encodeURIComponent(b.karte), ziel = /Android/.test(navigator.userAgent) ? 'geo:0,0?q=' + q : (IOS ? 'https://maps.apple.com/?q=' + q : 'https://www.openstreetmap.org/search?query=' + q);
    platz.append(el('div', { klasse: 'kartenfrage' }, el('p', {}, 'Die Karte braucht Netz. Ein Dienst im Internet bekommt nur diese Adresse, nie den Namen: ' + b.karte), el('a', { klasse: 'knopf haupt', href: ziel, target: '_blank', rel: 'noopener noreferrer' }, 'Karte öffnen')));
  }

  function listeSeite() {
    const orte = [];
    for (const b of [...besuche.values()].sort((x, y) => x.folge - y.folge)) { let o = orte.find((x) => x.nr === b.ort.nr); if (!o) orte.push(o = { ...b.ort, besuche: [] }); o.besuche.push(b); }
    const fertig = [...besuche.keys()].filter((id) => eintraege.get(id)?.erledigt).length;
    app.replaceChildren(kopfzeile('Besuche', `Heute · ${mal(besuche.size, 'Besuch', 'Besuche')}${fertig ? ` · ${fertig} erledigt` : ''}`), el('main', {}, druckStand(), orte.map((o, i) => el('section', { klasse: 'ort' }, el('h2', {}, `${i + 1}. ${o.name}`), o.besuche.map((b) => {
      const e = eintraege.get(b.id), zuEnde = e?.erledigt > 0, rest = b.liste.filter((p) => !e?.haken.includes(p.id)).length;
      const kasten = el('article', { klasse: 'besuch ' + (zuEnde ? 'gruen' : (b.dringend ? 'rot' : 'blau')) },
        knopf([el('strong', {}, b.name), b.dringend && !zuEnde ? el('span', { klasse: 'marke rot' }, 'dringend') : null, el('small', {}, wo(b, true)), tuer(b) && !zuEnde ? el('small', {}, tuer(b)) : null, b.grund ? el('span', { klasse: 'grund' }, b.grund) : null, rest && !zuEnde ? el('small', {}, mal(rest, 'Punkt', 'Punkte') + ' zu erledigen') : null,
          zuEnde ? el('small', { klasse: 'fertig' }, bild('haken'), 'erledigt ' + uhr(e.erledigt)) : null], 'auf', () => zeigen('besuch', b.id)));
      if (e) kasten.append(el('small', { klasse: 'warten', 'data-warten': e.bericht, hidden: true }, 'wird noch abgeglichen'));
      if (!zuEnde) kasten.append(el('div', { klasse: 'knoepfe' }, b.rufe[0] ? ruf(b.rufe[0], 'zweit', 'Anrufen') : null, b.karte ? knopf([bild('ort'), 'Karte'], 'zweit', () => karte(b, kasten)) : null, knopf([bild('haken'), 'Erledigt'], 'haupt', () => erledigt(b.id, true))));
      return kasten;
    })))), unten('liste'));
  }

  /** Nur Vertipper fallen auf; keine Bewertung. */
  const FELDER = { sys: ['RR oben', 'numeric', 50, 260], dia: ['RR unten', 'numeric', 25, 160], puls: ['Puls', 'numeric', 25, 230], spo2: ['SpO2 %', 'numeric', 50, 100], temp: ['Temp. °C', 'decimal', 32, 43], bz: ['BZ', 'decimal', 1, 1] };
  function werteKarte(b) {
    const e = () => eintrag(b.id), frage = el('p', { klasse: 'frage', role: 'status', hidden: true });
    const bz = kopf.tour.einheit === 'mmol/l' ? [1.1, 40] : [20, 700];
    const werte = () => { const w = eintraege.get(b.id)?.werte || {}; return { sys: w.rr?.[0] || '', dia: w.rr?.[1] || '', puls: w.puls || '', spo2: w.spo2 || '', temp: w.temp || '', bz: w.bz || '' }; };
    const pruefen = () => {
      const w = werte(), t = Object.entries(FELDER).filter(([k, [, , von, bis]]) => { if (w[k] === '') return false; const z = Number(w[k].replace(',', '.')); return !(k === 'bz' ? z >= bz[0] && z <= bz[1] : z >= von && z <= bis); }).map(([k]) => w[k]);
      frage.hidden = !t.length; frage.textContent = t.map((x) => `Stimmt ${x}?`).join(' ');
    };
    const feld = (k) => el('label', {}, k === 'bz' ? 'BZ ' + kopf.tour.einheit : FELDER[k][0], el('input', { name: k, form: 'eingaben', inputmode: FELDER[k][1], maxlength: 7, wert: werte()[k], onblur: () => { pruefen(); jetztSichern(); }, oninput: (x) => {
      const w = e().werte, v = x.target.value.trim();
      if (k === 'sys' || k === 'dia') { const rr = w.rr || ['', '']; rr[k === 'sys' ? 0 : 1] = v; if (rr[0] || rr[1]) w.rr = rr; else delete w.rr; } else if (v) w[k] = v; else delete w[k];
      e().wertezeit = Object.keys(w).length ? jetzt() : 0;
      merken(b.id);
    } }));
    const o = el('section', { klasse: 'karte' }, el('h2', {}, 'Werte'), el('div', { klasse: 'werte' }, feld('sys'), feld('dia'), feld('puls')), el('div', { klasse: 'werte' }, feld('spo2'), feld('temp'), feld('bz')), frage);
    pruefen();
    return o;
  }

  function besuchSeite() {
    const b = besuche.get(gewaehlt), e = () => eintrag(gewaehlt), da = eintraege.get(gewaehlt) || leer(), id = gewaehlt;
    if (!b) return zeigen('liste');
    const zuEnde = da.erledigt > 0;
    const zaehler = el('small', {}), zaehlen = () => { zaehler.textContent = `${b.liste.filter((p) => eintraege.get(id)?.haken.includes(p.id)).length} von ${b.liste.length}`; };
    zaehlen();
    const text = (k, titel, eig, ...dazu) => el('section', { klasse: 'karte' }, el('h2', {}, titel), el('textarea', { name: k, form: 'eingaben', 'aria-label': titel, wert: da[k], onblur: jetztSichern, oninput: (x) => { e()[k] = x.target.value; merken(id); }, ...eig }), ...dazu);
    /** Textbausteine der Praxis: ein Tipp hängt den Text an, der zweite nimmt ihn wieder heraus. Nie vorausgewählt. */
    const bausteine = (k) => {
      const l = kopf.tour.bausteine?.[k] || [];
      return l.length ? el('div', { klasse: 'chips', role: 'group', 'aria-label': 'Textbausteine' }, l.map(([kurz, satz]) => knopf(kurz, 'chip', () => {
        const f = app.querySelector(`textarea[name="${k}"]`), z = f.value === '' ? [] : f.value.split('\n'), i = z.indexOf(satz);
        if (i >= 0) z.splice(i, 1); else z.push(satz);
        const neu = z.join('\n');
        if (neu.length > 2000) return meldung('Das Feld ist voll.');
        f.value = neu; e()[k] = neu; merken(id);
        if (i < 0 && /\s$/.test(satz)) { f.focus(); f.setSelectionRange(neu.length, neu.length); }
        return undefined;
      }))) : null;
    };
    const platz = el('div', {});
    app.replaceChildren(el('header', { klasse: 'kopf besuchskopf' }, knopf([bild('zurueck'), 'Besuche'], 'link', () => { jetztSichern(); history.back(); }), el('span', { klasse: 'stand', 'data-stand': true })),
      el('main', { klasse: 'mit-leiste' }, el('h1', {}, b.name), el('p', { klasse: 'leise' }, wo(b)),
        b.dringend ? el('p', {}, el('span', { klasse: 'marke rot' }, 'dringend')) : null,
        zuEnde ? el('p', { klasse: 'hinweis' }, `Erledigt ${uhr(da.erledigt)}. Sie können weiter nachtragen.`) : null,
        b.grund ? el('p', { klasse: 'grundtext' }, b.grund) : null,
        b.anschrift || b.karte || b.platz ? el('section', { klasse: 'karte' }, el('p', { klasse: 'anschrift' }, b.anschrift), tuer(b) ? el('p', { klasse: 'tuer' }, el('strong', {}, tuer(b))) : null, b.platz?.weg ? el('p', { klasse: 'tuer' }, b.platz.weg) : null, b.entfernung ? el('p', { klasse: 'leise tuer' }, b.entfernung) : null, b.karte ? knopf([bild('ort'), 'Karte'], 'zweit', () => karte(b, platz)) : null, platz) : null,
        b.mitnehmen.length || b.danach ? el('section', { klasse: 'karte' }, b.mitnehmen.length ? el('p', {}, el('strong', {}, 'Mitnehmen: '), b.mitnehmen.join(', ')) : null, b.danach ? el('p', {}, el('strong', {}, 'Danach: '), b.danach) : null) : null,
        b.liste.length ? el('section', { klasse: 'karte' }, el('h2', {}, 'Zu erledigen ', zaehler), el('ul', { klasse: 'punkte' }, b.liste.map((p) => el('li', {}, el('label', {}, el('input', { type: 'checkbox', form: 'eingaben', checked: da.haken.includes(p.id), onchange: (x) => {
          const h = e(); h.haken = h.haken.filter((y) => y !== p.id); if (x.target.checked) h.haken.push(p.id);
          zaehlen(); geaendert.add(id); letzteAenderung = Date.now(); jetztSichern();
        } }), el('span', {}, p.text, p.woher ? el('small', {}, p.woher) : null)))))) : null,
        druckKarte(b),
        text('anamnese', 'Anamnese', { rows: 2, maxlength: 2000 }, bausteine('anamnese')),
        werteKarte(b),
        text('befund', 'Befund', { rows: 3, maxlength: 2000 }, bausteine('befund')),
        text('therapie', 'Therapie', { rows: 2, maxlength: 2000 }, bausteine('therapie')),
        text('notiz', 'Notiz', { rows: 2, maxlength: 2000 }),
        text('wunsch', 'Für die Anmeldung', { rows: 3, maxlength: 1200, placeholder: 'z. B. Rezeptwunsch, je Zeile einer' }, el('div', { klasse: 'chips' }, ['Rezept', 'Labor', 'Verordnung', 'Überweisung'].map((a) => knopf(a, 'chip', (x) => {
          const h = e(), an = !h.arten.includes(a); h.arten = an ? [...h.arten, a] : h.arten.filter((y) => y !== a);
          x.currentTarget.setAttribute('aria-pressed', String(an)); geaendert.add(id); letzteAenderung = Date.now(); jetztSichern();
        }, { 'aria-pressed': String(da.arten.includes(a)) })))),
        b.rufe.length > 1 ? el('details', { klasse: 'karte' }, el('summary', {}, 'Weitere Nummern'), b.rufe.slice(1).map((r) => ruf(r, 'zweit', `${r.art}: ${r.nummer}`))) : null),
      el('div', { klasse: 'fest' }, b.rufe[0] ? ruf(b.rufe[0], 'zweit', 'Anrufen') : null, zuEnde ? knopf('Wieder öffnen', 'zweit', () => { erledigt(id, false); }) : knopf([bild('haken'), 'Besuch erledigt'], 'haupt', () => { erledigt(id, true); })));
  }

  function abgleichSeite() {
    const [, text] = standText(), t = kopf.tour;
    app.replaceChildren(kopfzeile('Abgleich'), el('main', {},
      el('section', { klasse: 'karte' }, el('p', { klasse: 'gross' }, text), ausgang.size ? el('p', {}, wartet() + (ausgang.size === 1 ? ' Er ist' : ' Sie sind') + ' auf diesem Handy gesichert.') : null, unlesbar ? el('p', { klasse: 'fehler' }, mal(unlesbar, 'Eintrag ist', 'Einträge sind') + ' für die Praxis nicht lesbar. Bitte dort Bescheid geben.') : null,
        verbunden ? null : el('p', { klasse: 'leise' }, 'Praxis nicht erreichbar. WLAN oder VPN prüfen. ', el('a', { href: '/hilfe/handy' }, 'Hilfe')),
        knopf([bild('abgleich'), 'Abgleichen'], 'haupt', async (e) => { e.currentTarget.disabled = true; await jetztSichern(); await abgleich(); if (offen && ansicht === 'abgleich') abgleichSeite(); standZeigen2(); })),
      t ? el('section', { klasse: 'karte' }, el('p', {}, `Geladen ${uhr(t.geholt)}. Nach 24 Stunden sind die Besuche nicht mehr zu öffnen.`), el('div', { klasse: 'knoepfe' }, knopf('Neu holen', 'zweit', () => zeigen('auswahl')),
        knopf('Tour beenden', 'zweit rot', (e) => {
          const k = e.currentTarget;
          if (k.dataset.sicher !== '1') { k.dataset.sicher = '1'; k.textContent = 'Wirklich beenden?'; return; }
          jetztSichern().then(tourWeg).then(() => { zeigen('start'); abgleich(); });
        }))) : el('section', { klasse: 'karte' }, knopf('Besuche von heute holen', 'zweit', () => zeigen('auswahl'))),
      el('section', { klasse: 'karte' }, knopf([bild('schloss'), 'Jetzt sperren'], 'zweit', sperren), el('p', { klasse: 'leise' }, 'Das Symbol „Unterwegs“ erst löschen, wenn alles in der Praxis ist.' + (kopf.dauerhaft ? '' : ' Dieses Handy sichert den Speicher nicht dauerhaft zu: bitte früh abgleichen.')), el('p', { klasse: 'leise' }, el('a', { href: '/hilfe/unterwegs' }, 'Anleitung')))), unten('abgleich'));
    const p = app.querySelector('[data-stand]'); if (p) p.hidden = true;
  }
  const standZeigen2 = () => { if (verbunden && !ausgang.size) meldung('Alles ist in der Praxis.'); else if (!verbunden) meldung('Praxis nicht erreichbar.'); };

  // ---- Service Worker ---------------------------------------------------------------------------------------------------------

  // Trusted Types: Als Skriptadresse ist nur der eigene Service Worker erlaubt
  const regel = window.trustedTypes?.createPolicy('unterwegs', { createScriptURL: (u) => { if (u !== '/unterwegs/sw.js') throw new TypeError('nicht erlaubt'); return u; } });
  let anmeldung = null, hatte = false;
  const nichtsGetippt = () => !offen && ['code', 'koppeln'].includes(ansicht) && kopplungscode === '' && ![...app.querySelectorAll('input')].some((x) => x.value) && !app.querySelector('button:disabled');
  /** Neue Fassung nur beim Code oder vor dem Koppeln und nur, solange nichts getippt ist. */
  function neueFassung() { if (nichtsGetippt() && anmeldung?.waiting) anmeldung.waiting.postMessage('uebernehmen'); }
  async function dienst() {
    if (!('serviceWorker' in navigator)) return;
    hatte = !!navigator.serviceWorker.controller;
    navigator.serviceWorker.addEventListener('controllerchange', () => { if (hatte && nichtsGetippt()) location.reload(); hatte = true; });
    try {
      anmeldung = await navigator.serviceWorker.register(regel ? regel.createScriptURL('/unterwegs/sw.js') : '/unterwegs/sw.js', { scope: '/unterwegs/', updateViaCache: 'none' });
      anmeldung.addEventListener('updatefound', () => anmeldung.installing?.addEventListener('statechange', neueFassung));
      neueFassung();
    } catch { /* kein Vertrauen ins Zertifikat oder keine Verbindung: Die Seite geht trotzdem, nur ohne Netz nicht */ }
  }

  // ---- Offen halten, sperren, wiederkommen --------------------------------------------------------------------------------------

  for (const was of ['pointerdown', 'keydown', 'input']) document.addEventListener(was, () => { letzteEingabe = Date.now(); }, { passive: true });
  function weg() { if (verborgen) return; verborgen = Date.now(); document.body.classList.add('zu'); if (offen) jetztSichern(); if (kopf?.geraet) { kopf.zuletzt = Math.max(kopf.zuletzt || 0, jetzt()); kopfSichern().catch(() => {}); } }
  async function da() {
    const lange = verborgen && Date.now() - verborgen > HINTERGRUND * 1000;
    verborgen = 0;
    if (lange) await sperren();
    if (await ablaufPruefen().catch(() => false)) { if (offen) zeigen('start'); else if (ansicht === 'code') codeSeite(); }
    document.body.classList.remove('zu');
    abgleich();
    druckeLaden();
  }
  document.addEventListener('visibilitychange', () => { if (document.hidden) weg(); else da(); });
  window.addEventListener('pagehide', weg);
  window.addEventListener('pageshow', (e) => { if (e.persisted) da(); });
  window.addEventListener('online', () => abgleich());
  window.addEventListener('offline', () => { verbunden = false; standZeigen(); });
  setInterval(async () => {
    if (document.hidden || !kopf) return;
    if (offen && Date.now() - letzteEingabe > RUHE * 1000) await sperren();
    if (await ablaufPruefen().catch(() => false)) zeigen(offen ? 'start' : 'code');
    if (kopf.geraet) kopf.zuletzt = Math.max(kopf.zuletzt || 0, jetzt());
  }, 5000);
  setInterval(() => { if (!document.hidden) abgleich(); }, 60000);

  /** Nur ein Fenster arbeitet: Zwei hätten je einen eigenen Stand, das ältere überschriebe Notizen, und jedes brächte eigene Versuche für den Code mit. */
  const allein = () => (navigator.locks ? new Promise((ja) => {
    const halten = () => { ja(); return new Promise(() => {}); };
    navigator.locks.request('unterwegs', { ifAvailable: true }, (frei) => {
      if (frei) return halten();
      app.replaceChildren(el('main', { klasse: 'schmal' }, el('h1', {}, 'Unterwegs'), el('p', { klasse: 'hinweis' }, '„Unterwegs“ ist schon in einem anderen Fenster offen. Bitte dort weitermachen oder es schließen.')));
      return null;
    }).then(() => navigator.locks.request('unterwegs', halten)).catch(ja);
  }) : Promise.resolve());

  // ---- Start ------------------------------------------------------------------------------------------------------------------

  (async () => {
    if (IOS && !alsApp()) { ansicht = 'installieren'; installieren(); return; }
    await allein();
    try { kopf = await holen('kopf') || null; await ausgangLesen(); } catch { app.replaceChildren(el('main', { klasse: 'schmal' }, el('h1', {}, 'Unterwegs'), el('p', { klasse: 'fehler' }, 'Der Speicher dieses Handys ist nicht lesbar. Privates Surfen ausschalten und noch einmal öffnen.'))); return; }
    if (kopf?.geraet && (kopf.fehl || 0) >= FALSCH_MAX) await raeumen('falsch');
    await ablaufPruefen();
    zeigen(kopf?.geraet ? 'code' : 'koppeln');
    dienst();
    abgleich();
  })();
})();
