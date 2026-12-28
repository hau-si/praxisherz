// Direkte Wege, wenn etwas fehlt (core.js) im echten Browser gegen nachgestellte Antworten. Nur erfundene Angaben.
// Aufruf: node direkte-wege.test.js [Ordner von core/public/assets] [Ordner für Bilder]
const fs = require('fs'), http = require('http'), path = require('path'), assert = require('assert');
const { chromium } = require('playwright');
const assets = process.argv[2] || path.join(__dirname, '../../core/public/assets'), bilder = process.argv[3] || '';
const WEGE = { 'Einrichtung → Verbindungen → SMS': '/verwaltung/verbindungen?v=sms', 'Praxis → Verzeichnis → Liste einlesen': '/verwaltung/patienten?ansicht=einlesen' };
const MAX = { quelle: 'telefonbuch', vorname: 'Max', nachname: 'Mustermann', geburtsdatum: '1970-04-01', nummer: '4711' };
const kopf = (inhalt, wege, extra) => `<!doctype html><html lang="de"><head><meta charset="utf-8"><link rel="stylesheet" href="/assets/core.css"><script src="/assets/core.js" defer></script></head><body data-verzeichnis="1" ${extra || ''}>`
  + `<script type="application/json" id="ph-wege">${JSON.stringify(wege || WEGE)}</script><a class="menu-app" data-modul="telefon" data-app="/telefon/" href="/telefon/">Telefon</a><main>${inhalt}</main></body></html>`;

(async () => {
  const browser = await chromium.launch();
  let seite = '', antwort = {}, server = null; const gesendet = [], adressen = [];
  try {
    server = http.createServer((req, res) => {
      const u = new URL(req.url, 'http://x'); adressen.push(req.url);
      const ab = (code, typ, k) => { res.writeHead(code, { 'Content-Type': typ }); res.end(k); };
      if (u.pathname.startsWith('/assets/')) { const f = path.join(assets, path.basename(u.pathname)); const typ = { '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml' }[path.extname(f)]; return typ && fs.existsSync(f) ? ab(200, typ, fs.readFileSync(f)) : ab(404, 'text/plain', ''); }
      let k = ''; req.on('data', (d) => { k += d; }); req.on('end', () => {
        if (req.method === 'POST') gesendet.push([u.pathname, k]);
        let a = antwort[u.pathname]; if (typeof a === 'function') a = a(k ? JSON.parse(k) : {}, u);
        if (a !== undefined) return ab(a.http || 200, a.html !== undefined ? 'text/html; charset=utf-8' : 'application/json', a.html !== undefined ? a.html : JSON.stringify(a));
        return ab(200, 'text/html; charset=utf-8', seite);
      });
    });
    await new Promise((ok) => { server.listen(0, '127.0.0.1', ok); });
    const url = `http://127.0.0.1:${server.address().port}`;
    const page = await browser.newPage({ viewport: { width: 1200, height: 900 } }); page.setDefaultTimeout(8000);
    const fehler = []; page.on('pageerror', (e) => fehler.push(String(e.stack)));
    const auf = async (inhalt, pfad, o) => { o = o || {}; seite = kopf(inhalt, o.wege, o.body); antwort = o.antwort || {}; await page.goto(url + (pfad || '/seite')); if (o.patient) { await page.evaluate((p) => window.Praxisherz.patient.waehlen(p), o.patient); await page.goto(url + (pfad || '/seite')); } await page.waitForTimeout(250); };
    const bild = async (n) => { if (bilder) await page.screenshot({ path: path.join(bilder, n + '.png') }); };

    // Akte öffnen: PC nicht erkannt
    const karte = (extra) => `<div id="k"></div><script>addEventListener('DOMContentLoaded', () => { document.getElementById('k').append(window.Praxisherz.patientKarte({ quelle: 'telefonbuch', name: 'Mustermann, Max', geburtsdatum: '1970-04-01', nummer: '4711', modul: 'telefon', csrf: 'x' ${extra || ''} })); })</script>`;
    await auf(karte(), '/telefon/?id=7&q=Mustermann', { antwort: { '/arbeitsplatz/akte': { http: 409, error: 'Dieser PC ist noch nicht erkannt (Mein Konto → Mein Arbeitsplatz).', waehlen: true } } });
    await page.locator('.pk-akte').first().click();
    const m = page.locator('p.error[data-ph-meldung]'); await m.waitFor();
    assert.ok((await m.innerText()).startsWith('Dieser PC ist noch nicht erkannt.'), await m.innerText());
    assert.strictEqual(await m.getByRole('link', { name: 'Diesen PC erkennen' }).getAttribute('href'), 'praxisherz://?weiter=' + encodeURIComponent('/telefon/?id=7'));
    assert.strictEqual(await m.getByRole('link', { name: 'PC von Hand wählen' }).getAttribute('href'), '/konto#arbeitsplatz');
    await bild('akte');
    antwort['/arbeitsplatz/akte'] = { ok: true, platz: 'Empfang' };
    await page.locator('.pk-akte').first().click(); await page.waitForTimeout(300);
    assert.strictEqual(await m.count(), 0, 'nach dem Erfolg ist die Meldung weg');

    // Handynummer fehlt
    await auf('<form id="f"><label>Handynummer<input name="telefon"></label><div class="actions"><button class="secondary" data-handy="telefon">SMS senden</button><button class="secondary">Drucken</button></div></form>'
      + '<form id="g"><input type="hidden" name="telefon"><button data-handy="telefon">SMS</button></form><form id="h"><input name="telefon"><button data-handy="telefon" disabled title="SMS nicht eingerichtet">SMS</button></form>');
    const z = page.locator('.handy-fehlt'); assert.strictEqual(await z.count(), 1, 'nur im Formular mit sichtbarem Feld und nur wegen der Nummer');
    assert.strictEqual(await z.innerText(), 'Für SMS fehlt eine gültige Handynummer. Eintragen'); await bild('handy');
    await z.getByRole('button').click(); assert.strictEqual(await page.evaluate(() => document.activeElement.name), 'telefon');
    await page.keyboard.type('0170 1234567'); assert.strictEqual(await z.isVisible(), false); assert.strictEqual(await page.locator('#f button').first().isDisabled(), false);

    // Karte: Nummer und SMS fehlen
    const stand = (telefon, verz) => ({ '/patienten/karte': { ok: true, module: [{ id: 'telefon', name: 'Telefon', pfad: '/telefon', csrf: 't' }], verzeichnis: verz }, '/telefon/patient-karte': telefon });
    const v = {"versicherung": "", "offen": false, "geprueft": {"stufe": "warn", "marke": "Daten nie geprüft", "zeit": 0, "nie": true}, "sms": {"marke": "SMS offen", "kurz": "SMS offen", "stufe": "warn", "text": "Noch nicht gefragt", "seit": "", "quelle": "", "wer": "", "widerrufen": true, "muendlich": true}, "erinnerung": {"marke": "Erinnerungen offen", "kurz": "Erinnerungen offen", "stufe": "warn", "text": "Noch nicht gefragt", "seit": "", "quelle": "", "wer": "", "widerrufen": true, "muendlich": true}, "abrechnung": null, "link": "/verwaltung/patienten?id=5", "uebersicht": "/verwaltung/patienten?id=5&ansicht=uebersicht", "recall": "", "notizen": [], "mail": {"marke": "E-Mail offen", "kurz": "E-Mail offen", "stufe": "warn", "text": "Keine Einwilligung", "seit": "", "quelle": "", "wer": "", "widerrufen": false, "muendlich": true, "anfragen": false, "ohne_kontakt": "/verwaltung/patienten?id=5#vz-handy", "ja": false}, "rechnung": {"marke": "Rechnungsweg offen", "kurz": "Rechnungsweg offen", "stand": "", "zurueck": "", "stufe": "warn", "text": "Nicht festgelegt", "seit": "", "quelle": "", "post": false, "anfragen": false}};
    for (const [ohne, soll, ziel, verz, wege] of [[{ anrufen: 'nummer', sms: 'handy' }, 'Anrufen: Nummer eintragen', '/verwaltung/patienten?id=5#vz-handy', v], [{ sms: 'handy' }, 'SMS schreiben: Handynummer eintragen', '/verwaltung/patienten?id=5#vz-handy', v],
      [{ sms: 'handy', wem: 'SH Beispiel' }, 'Keine SMS: Handynummer gehört SH Beispiel', '/verwaltung/patienten?id=5#fremd', v],
      [{ sms: 'verbindung' }, 'SMS schreiben: SMS einrichten', '/verwaltung/verbindungen?v=sms', v], [{ sms: 'verbindung' }, '', '', v, { 'Einrichtung → Verbindungen → SMS': '' }], [{ sms: 'handy' }, '', '', null], [undefined, '', '', v]]) {
      const t = { zeilen: [], ohne };
      const a = stand(t, verz); a['/telefon/patient-karte'] = t;
      await auf(karte(), '/sono/', { antwort: a, wege }); await page.waitForTimeout(500);
      const l = page.locator('.pk-fehlt');
      if (!soll) { assert.strictEqual(await l.count(), 0, JSON.stringify(ohne)); continue; }
      // Das Icon bleibt gestrichelt an seiner Stelle und führt dorthin, wo es einzutragen ist; fehlt beides, sind es zwei
      assert.strictEqual(await l.count(), ohne.anrufen ? 2 : 1); assert.strictEqual(await l.first().getAttribute('aria-label'), soll); assert.strictEqual(await l.last().getAttribute('data-pk-kachel'), 'sms');
      assert.strictEqual(await l.first().getAttribute('href'), ziel); await bild('karte-' + soll.split(' ')[0]);
    }

    // Dieselbe Nummer hat jemand anderes: steht vor dem Senden da; nach einem Widerruf fragt der Knopf nach, die Marke geht mit
    for (const frage of ['', 'Trotzdem dorthin senden?']) {
      await auf(karte(), '/sono/', { antwort: stand({ zeilen: [], sms: { kennung: 'a', anzeige: '0170 7654321', max: 320, texte: [], hinweis: 'Die Handynummer gehört auch Anna Beispiel.', frage, fremd: 'abc' } }, v) }); await page.waitForTimeout(500);
      await page.getByRole('button', { name: /^SMS schreiben an/ }).click();
      assert.strictEqual(await page.locator('.pk-sms .ph-fremd').innerText(), 'Die Handynummer gehört auch Anna Beispiel.');
      assert.strictEqual(await page.locator('.pk-sms button[type="submit"]').getAttribute('data-frage'), frage || null); await bild('sms-fremd' + (frage ? '-frage' : ''));
    }

    // Einwilligungen: ohne E-Mail und Handy statt „Fragebogen schicken“ der Weg zum Eintragen; kein Telefon eingerichtet
    for (const [link, soll] of [['/telefon/einstellungen?b=telefone', 'Telefon einrichten'], [undefined, 'Bitte den Admin fragen.']]) {
      await auf(karte(), '/sono/', { antwort: stand({ zeilen: [], anrufen: [{ nummer: '0301234567', anzeige: '030 1234567' }], telefone: [], telefone_link: link }, v) }); await page.waitForTimeout(500);
      await page.locator('[data-pk-kachel="frage-email"]').click(); const ek = page.getByRole('link', { name: 'Zum Anfragen Kontakt eintragen' });
      assert.strictEqual(await ek.count(), 1); assert.strictEqual(await ek.getAttribute('href'), '/verwaltung/patienten?id=5#vz-handy'); await bild('einwilligung');
      await page.getByRole('button', { name: /^Anrufen/ }).click(); assert.ok((await page.locator('.pk-nummern:visible').innerText()).endsWith(soll), await page.locator('.pk-nummern:visible').innerText());
    }

    // Von Hand mit Nummer: Widerspruch zum Verzeichnis mit Weg zum Eintrag
    await auf(`<div id="w"></div><script>addEventListener('DOMContentLoaded', () => window.Praxisherz.patientWahl(document.getElementById('w'), { modul: 'sono', csrf: 'x', waehlen() {}, entfernen() {} }))</script>`, '/sono/', { antwort: { '/patienten/wahl': { ok: true, verzeichnis: true, treffer: [] },
      '/patienten/karte': (b) => (b.aktion === 'anlegen' ? { ok: true, stand: 'andere', achtung: true, link: '/verwaltung/patienten?id=9', meldung: 'Steht schon mit einer anderen Nummer im Verzeichnis.' } : { ok: true, module: [], verzeichnis: null }) } });
    await page.getByRole('button', { name: 'Von Hand' }).click();
    for (const [n, w] of [['Vorname', 'Max'], ['Nachname', 'Mustermann'], ['Geburtsdatum', '01.04.1970'], ['Patientennummer', '4711']]) await page.locator('.ph-hand').getByLabel(new RegExp('^' + n)).fill(w);
    await page.locator('.ph-hand button[type=submit]').click(); assert.strictEqual(await page.getByRole('link', { name: 'Eintrag ansehen' }).getAttribute('href'), '/verwaltung/patienten?id=9'); await bild('vonhand');

    // Angebot im Verzeichnis: nicht eindeutig → links gesucht, ohne Name in der Adresse, aufnehmen
    const vz = (n, a) => `<aside class="vg-spalte vz-liste"><form class="vz-suche" action="/verwaltung/patienten"><input type="search" name="q"></form><div class="vg-chips"></div><div class="vz-zeilen">${'<a class="vz-zeile" href="#">Muster</a>'.repeat(n)}</div></aside><section class="card" data-ph-angebot="marke">${a || ''}</section>`;
    for (const n of [0, 2]) {
      let j = 0; adressen.length = 0;
      await auf(vz(0), '/verwaltung/patienten', { patient: MAX, antwort: { '/patienten/karte': (b) => (b.aktion === 'anlegen' ? { ok: true, stand: 'andere', achtung: true, link: '/verwaltung/patienten?id=9', meldung: 'Steht schon mit einer anderen Nummer da.' } : (j++, { ok: true, module: [], verzeichnis: null })) } });
      seite = kopf(vz(n));
      await page.getByRole('button', { name: 'Übersicht' }).click(); await page.waitForTimeout(700);
      const t = await page.locator('p.error[data-ph-meldung]').innerText();
      assert.ok(t.includes(n ? 'links stehen die passenden Einträge' : 'steht noch nicht im Verzeichnis'), n + ': ' + t);
      assert.ok(!page.url().includes('Muster') && (await page.locator('input[name=q]').inputValue()).includes('Mustermann'), page.url());
      await bild('angebot-' + n);
      await page.getByRole('button', { name: 'Ins Verzeichnis aufnehmen' }).click();
      const e = page.getByRole('link', { name: 'Eintrag ansehen' }); await e.waitFor(); assert.strictEqual(await e.getAttribute('href'), '/verwaltung/patienten?id=9');
      await page.locator('input[name=q]').pressSequentially(' x'); await page.waitForTimeout(500); assert.ok(page.url().includes('q='), 'selbst getippt: wie bisher');
    }

    // Recall: Suche beim Tippen, Patient des Tabs, Anrufen
    const rc = '<section class="card rc-neu"><form method="get" action="/verwaltung/recall" data-rc-suche="marke"><input type="hidden" name="neu" value="1"><input type="hidden" name="anlass" value="2"><label>Patient<input type="search" name="q"></label><button type="submit">Suchen</button></form></section>'
      + '<ul class="rc-liste"><li><div><strong>Beispiel, Ina</strong><span class="rc-mehr muted">Keine Telefonnummer.</span></div><span></span><div class="rc-schritte"><section class="rc-ruf"><button class="ib haupt" type="button" data-rc-anrufen="0301234567">A</button></section><button class="ib">x</button></div></li></ul>';
    const treffer = { ok: true, verzeichnis: true, treffer: [{ rid: 12, nummer: '4711', vorname: 'Max', nachname: 'Mustermann', geburt: '1970-04-01', geschlecht: '' }] };
    await auf(rc, '/verwaltung/recall?neu=1', { patient: MAX, antwort: { '/patienten/wahl': treffer, '/patienten/karte': { ok: true, module: [], verzeichnis: null }, '/telefon/anrufe/marke': { telefon: '10', csrf: 'c' }, '/telefon/anrufe/waehlen': { ok: true, meldung: 'Ihr Telefon wählt.' } } });
    assert.strictEqual(await page.getByRole('button', { name: 'Suchen' }).isVisible(), false);
    await page.locator('[data-rc-anrufen]').click(); await page.locator('.rc-ruf p').waitFor(); await bild('recall');
    assert.ok(gesendet.some(([p, k]) => p === '/telefon/anrufe/waehlen' && k.includes('0301234567')));
    await page.locator('.rc-dieser').click(); await page.locator('.tb-treffer button, [role=option], .pw-treffer button').first().waitFor().catch(() => {}); await bild('recall-suche');
    await page.keyboard.press('ArrowDown'); await page.keyboard.press('Enter'); await page.waitForURL('**/verwaltung/recall?neu=1&rid=12&anlass=2');
    antwort['/patienten/karte'] = { ok: true, module: [], verzeichnis: { link: '/verwaltung/patienten?id=33' } };
    await page.waitForTimeout(300); await page.locator('.rc-dieser').click(); await page.waitForURL('**/verwaltung/recall?neu=1&rid=33&anlass=2');

    // Leere Suche: der Weg unter den Treffern lässt sich anklicken und mit Tab erreichen
    await auf(rc, '/verwaltung/recall?neu=1', { antwort: { '/patienten/wahl': { ok: true, verzeichnis: false, treffer: [] } } });
    await page.locator('input[name=q]').pressSequentially('Muster'); const weg = page.locator('form[data-rc-suche] a.ziel'); await weg.waitFor();
    await page.keyboard.press('Tab'); await page.waitForTimeout(300); assert.strictEqual(await weg.isVisible(), true, 'mit Tab erreichbar');
    await page.locator('input[name=q]').focus(); await weg.click(); await page.waitForURL('**/verwaltung/patienten?ansicht=einlesen');

    // Stempeln gescheitert: Leiste bleibt mit dem Weg zur Stempeluhr; beim Abmelden geht „Nur abmelden“ weiter
    const st = (stand2, an) => ({ hinweise: [], stempel: { ziel: '/personal/stempeln', marke: 'a'.repeat(64), stand: stand2, seit: '08:00', fragen_an: an, fragen_ab: true } });
    const menue = '<div class="menu-app" data-modul="personal" data-hinweise="/personal" data-name="Personal" data-app="/personal/"><a href="/personal/">Personal <span class="badge" hidden></span></a></div><form class="profil-abmelden" method="post" action="/abmelden"><button>Abmelden</button></form>';
    const wer = 'data-login="carla"', nein = { http: 422, ok: false, text: 'Der Monat ist schon abgeschlossen.' };
    await auf('<div class="side-foot"></div><a class="side-person" data-login="carla"></a>' + menue, '/konto', { body: wer, antwort: { '/personal/hinweise': st('aus', true), '/personal/stempeln': nein } });
    const leiste = page.locator('.stempel-leiste'); await leiste.waitFor(); await leiste.locator('button').first().click();
    const zurUhr = leiste.getByRole('link', { name: 'Zur Stempeluhr' }); await zurUhr.waitFor(); await bild('stempeln');
    assert.strictEqual(await zurUhr.getAttribute('href'), '/personal/'); assert.ok((await leiste.innerText()).startsWith('Der Monat ist schon abgeschlossen.') && !(await leiste.innerText()).includes('Bitte im Modul'));
    assert.deepStrictEqual(await leiste.locator('button').allInnerTexts(), ['Schließen']); await leiste.locator('button').click(); assert.strictEqual(await leiste.count(), 0);
    await auf('<a class="side-person" data-login="carla"></a>' + menue, '/konto', { body: wer, antwort: { '/personal/hinweise': st('an', false), '/personal/stempeln': nein } });
    await page.waitForTimeout(400); await page.getByRole('button', { name: 'Abmelden' }).click(); await leiste.waitFor(); await leiste.locator('button').first().click(); await zurUhr.waitFor();
    assert.deepStrictEqual(await leiste.locator('button').evaluateAll((l) => l.map((b) => [b.textContent, b.disabled])), [['Nur abmelden', false], ['Schließen', false]]);
    await leiste.getByRole('button', { name: 'Nur abmelden' }).click(); await page.waitForTimeout(500); assert.ok(gesendet.some(([p]) => p === '/abmelden'), 'Nur abmelden meldet ab');

    // Telefon: Die Rückfrage am Senden-Knopf gilt nur, solange die Nummer oder Adresse des Heims gewählt ist
    const heim = 'data-sms-frage="Trotzdem dorthin senden?"', tfJs = path.join(__dirname, '../../modules/telefon/public/assets/app.js');
    const frage = (s) => page.locator(s).first().getAttribute('data-frage');
    await auf(`<div class="tf-sms"><form id="a"><input type="text" name="an" value="0171 4445556" ${heim}><button data-handy="an" data-frage="Trotzdem dorthin senden?">Senden</button></form></div>`
      + `<div class="tf-mail"><form id="b"><select name="an"><option value="max@example.org">max@example.org</option><option value="heim@example.org" ${heim}>heim@example.org</option></select><button data-tf-senden>Senden</button></form></div>`
      + `<div class="tf-sms-neu"><form id="c"><input type="radio" name="an" value="a" checked><input type="radio" name="an" value="b" ${heim}><input type="text" name="an_frei"><button data-handy="an_frei">Senden</button></form></div>`, '/telefon/');
    await page.addScriptTag({ content: fs.readFileSync(tfJs, 'utf8') }).catch(() => page.evaluate(fs.readFileSync(tfJs, 'utf8')));
    await page.fill('#a input', '0170 1234567'); assert.strictEqual(await frage('#a button'), null, 'andere Nummer: keine Rückfrage');
    await page.fill('#a input', '0171 4445556'); assert.strictEqual(await frage('#a button'), 'Trotzdem dorthin senden?');
    await page.selectOption('#b select', 'heim@example.org'); assert.strictEqual(await frage('#b button'), 'Trotzdem dorthin senden?', 'E-Mail an das Heim');
    await page.selectOption('#b select', 'max@example.org'); assert.strictEqual(await frage('#b button'), null);
    await page.check('#c input[value=b]'); assert.strictEqual(await frage('#c button'), 'Trotzdem dorthin senden?', 'Seite SMS');
    await page.fill('#c input[type=text]', '0170 1234567'); assert.strictEqual(await frage('#c button'), null);

    assert.deepStrictEqual(fehler, []);
    assert.ok(!adressen.some((a) => /ustermann|4711|1970/.test(a) && !a.startsWith('/patienten/wahl') && !a.startsWith('/verwaltung/patienten?q=') && !a.includes('q=Mustermann')), adressen.filter((a) => /ustermann|4711|1970/.test(a)).join(' '));
    console.log('Direkte Wege: in Ordnung');
  } finally { await browser.close(); if (server) { server.closeAllConnections(); server.close(); } }
})().catch((e) => { console.error(e); process.exit(1); });
