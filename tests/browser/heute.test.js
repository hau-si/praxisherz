// Morgenübersicht der Startseite (core.js, StartSeite.php) im echten Browser; aufgerufen von test_heute.py mit der fertigen Seite. Nur erfundene Angaben.
// Aufruf: node heute.test.js <seite.html> [Ordner für Bilder]
const fs = require('fs');
const http = require('http');
const path = require('path');
const assert = require('assert');
const { chromium } = require('playwright');

const assets = path.join(__dirname, '../../core/public/assets');
const inhalt = fs.readFileSync(process.argv[2], 'utf8');
const bilder = process.argv[3] || '';
const antworten = {
  tasks: { hinweise: [{ titel: '5 Aufgaben zu erledigen', text: 'Empfang · 2 von 7 erledigt', marke: '5 offen', stufe: 'warn', zahl: 5, link: '/tasks/' }],
    uebernehmen: [{ login: 'anna', text: '3 Aufgaben', zahl: 3, link: '/tasks/#uebernehmen-anna' }, { login: 'fremd', text: '9 Aufgaben', zahl: 9, link: '/tasks/' }], arbeitsplatz: { platz: 'Falsch', text: '' } },
  telefon: { hinweise: [{ titel: '2 neue Anliegen', text: 'seit gestern 16:40', marke: 'neu', stufe: 'warn', zahl: 2, link: '/telefon/' }], uebernehmen: [{ login: 'anna', text: '2 Anliegen', zahl: 2, link: 'https://example.org/' }], laeuft: 'Telefon' },
  dokumente: { hinweise: [{ titel: '1 dringendes Fax', text: 'seit 07:12', marke: '', stufe: 'err', zahl: 1, link: '/dokumente/' }, { titel: '3 Dokumente', text: 'im Posteingang', marke: '', stufe: 'warn', zahl: 3, link: '/dokumente/' }] },
  qm: { hinweise: [] },
  personal: { hinweise: [{ titel: 'Alles bestätigt', text: '', marke: 'erledigt', stufe: 'ok', zahl: 0, link: '/personal/' }] },
};

(async () => {
  const browser = await chromium.launch();
  let server = null;
  try {
    const page = await browser.newPage({ viewport: { width: 1400, height: 800 } });
    let daten = antworten;
    let haengt = [];
    let sperre = {};   // Modul → HTTP-Status oder Ziel der Weiterleitung
    // Nachgestelltes Modul Aufgaben für Aufträge und Nachrichten (die echten Regeln prüft modules/tasks/tests/auftraege.php)
    const gesendet = [];
    let offen = [];
    let eigene = [];
    const feld = () => ({ ziel: '/tasks/auftrag', marke: 'c'.repeat(64), link: '/tasks/#auftraege', sekunden: 10, personen: [{ wert: 'p:anna', name: 'Anna Beispiel (fehlt heute)' }, { wert: 'p:carla', name: 'mich selbst' }],
      fristen: [{ wert: '', name: 'ohne Datum' }, { wert: '2026-12-21', name: 'heute' }, { wert: '2026-12-22', name: 'morgen' }], fuer: offen, von: eigene });
    const auftrag = (d, marke) => {
      gesendet.push(d);
      if (marke !== 'c'.repeat(64)) return { error: 'Sitzung abgelaufen.' };
      if (d.art === 'neu' && d.text === 'Fehler') return { error: 'Diese Person gibt es nicht mehr. Bitte neu wählen.' };
      if (d.art === 'neu') eigene = [{ id: 9, art: 'nachricht', text: d.text, klein: 'an alle · noch nicht gelesen von: Anna Beispiel (fehlt heute), Ben Probe', offen: true }].concat(eigene);
      if (d.art === 'erledigt') { weg = offen.filter((z) => z.id === d.id); offen = offen.filter((z) => z.id !== d.id); }
      if (d.art === 'zurueck') offen = weg.concat(offen);
      return { ok: true, text: d.art === 'neu' ? 'Nachricht verschickt.' : 'Auftrag erledigt.', auftraege: feld() };
    };
    let weg = [];
    let eckeTat = null;
    // Echter kleiner Server (nicht page.route): nur so folgt der Browser Weiterleitungen wie im Betrieb.
    server = http.createServer((req, res) => {
      const u = new URL(req.url, 'http://x');
      const ab = (code, kopf, koerper) => { res.writeHead(code, kopf); res.end(koerper); };
      if (u.pathname.startsWith('/assets/')) {
        const f = path.join(assets, path.basename(u.pathname));
        const typ = { '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml' }[path.extname(f)] || 'application/octet-stream';
        return fs.existsSync(f) ? ab(200, { 'Content-Type': typ }, fs.readFileSync(f)) : ab(404, {});
      }
      const m = u.pathname.match(/^\/([a-z]+)\/hinweise$/);
      if (m) {
        if (haengt.includes(m[1])) return undefined;   // antwortet nie
        const s = sperre[m[1]];
        if (typeof s === 'number') return ab(s, {});
        if (s) return ab(303, { Location: s });
        return daten[m[1]] ? ab(200, { 'Content-Type': 'application/json' }, JSON.stringify(daten[m[1]])) : ab(500, {}, 'kaputt');
      }
      if (u.pathname === '/personal/stempeln') {
        let roh = '';
        req.on('data', (d) => { roh += d; });
        req.on('end', () => { gesendet.push(JSON.parse(roh)); if (daten.personal) daten = { ...daten, personal: { ...daten.personal, hinweise: [] } }; ab(200, { 'Content-Type': 'application/json' }, JSON.stringify({ ok: true, stand: 'an', text: 'Eingetragen: gestern bis 17:00 Uhr.' })); });
        return undefined;
      }
      if (u.pathname === '/tasks/auftrag') {
        let roh = '';
        req.on('data', (d) => { roh += d; });
        req.on('end', () => { const a = auftrag(JSON.parse(roh), req.headers['x-praxisherz-auftrag']); ab(a.error ? 422 : 200, { 'Content-Type': 'application/json' }, JSON.stringify(a)); });
        return undefined;
      }
      if (u.pathname === '/qm/teamecke/start') {
        let roh = '';
        req.on('data', (d) => { roh += d; });
        req.on('end', () => { const a = eckeTat(JSON.parse(roh), req.headers['x-praxisherz-team']); ab(a.error ? 422 : 200, { 'Content-Type': 'application/json' }, JSON.stringify(a)); });
        return undefined;
      }
      if (u.pathname === '/anmelden') return ab(200, { 'Content-Type': 'text/html' }, '<p>Seite</p>');
      if (u.pathname === '/') return ab(200, { 'Content-Type': 'text/html; charset=utf-8' }, inhalt);
      return ab(204, {});
    });
    await new Promise((ok) => { server.listen(0, '127.0.0.1', ok); });
    const start = `http://127.0.0.1:${server.address().port}/`;
    const zeilen = (sp) => page.locator(`#heute-${sp} li.hz:visible strong`).allTextContents();
    await page.goto(start);
    await page.locator('#heute:not([aria-busy])').waitFor();
    assert.deepStrictEqual(await zeilen('wichtig'), ['Bondrucker', '1 dringendes Fax'], 'Jetzt wichtig: Störung der Basis und err der Module');
    assert.deepStrictEqual((await zeilen('tun')).sort(), ['2 neue Anliegen', '3 Dokumente', '5 Aufgaben zu erledigen'], 'Zu tun ohne Erledigtes');
    assert.deepStrictEqual(await zeilen('team'), ['Anna Beispiel fehlt', 'Sie: Empfang'], 'Team: Dienstplan geht vor der Angabe des Moduls');
    const anna = page.locator('#heute-team li.hz.fehlt:visible');
    assert.ok((await anna.textContent()).includes('3 Aufgaben und 2 Anliegen übernehmen'), 'Arbeit mehrerer Module zusammengefasst: ' + await anna.textContent());
    assert.deepStrictEqual(await anna.locator('a').evaluateAll((a) => a.map((x) => x.getAttribute('href'))), ['/tasks/#uebernehmen-anna', '/telefon/'], 'Links nur ins meldende Modul');
    assert.strictEqual(await page.locator('#heute-laeuft').innerText(), 'Telefon und Server laufen');
    assert.strictEqual(await page.locator('#heute-stumm').isVisible(), false);
    const kasten = await page.locator('.heute-sp').evaluateAll((k) => k.map((x) => Math.round(x.getBoundingClientRect().top)));
    assert.strictEqual(new Set(kasten).size, 1, 'drei Spalten nebeneinander');
    if (bilder) await page.screenshot({ path: path.join(bilder, 'start-pc.png') });
    if (bilder) { await page.setViewportSize({ width: 1280, height: 800 }); await page.screenshot({ path: path.join(bilder, 'start-1280.png') }); }
    // Handy: eine Liste nach Wichtigkeit
    await page.setViewportSize({ width: 390, height: 844 });
    const folge = await page.locator('.heute li.hz:visible').evaluateAll((l) => l.map((x) => [x.getBoundingClientRect().top, x.querySelector('strong').textContent]).sort((a, b) => a[0] - b[0]).map((x) => x[1]));
    assert.deepStrictEqual(folge.slice(0, 3), ['Bondrucker', '1 dringendes Fax', 'Anna Beispiel fehlt'], 'Handy: nach Wichtigkeit: ' + folge);
    assert.strictEqual(await page.locator('.heute h2:visible').count(), 0, 'Handy: ohne Überschriften');
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= 390), 'nichts ragt hinaus');
    if (bilder) await page.screenshot({ path: path.join(bilder, 'start-handy.png') });
    // Ein Modul fällt aus, eines hängt: der Rest steht trotzdem da, „Alles erledigt“ aber nicht
    await page.setViewportSize({ width: 1400, height: 800 });
    daten = { ...antworten, telefon: undefined }; haengt = ['dokumente'];
    await page.clock.install();
    await page.goto(start);
    await page.locator('#heute-tun li.hz').first().waitFor();
    assert.ok((await zeilen('tun')).includes('5 Aufgaben zu erledigen') && await page.locator('#heute[aria-busy]').count() === 1, 'zeigt schon, was da ist');
    await page.clock.fastForward(11000);
    await page.locator('#heute:not([aria-busy])').waitFor();
    const stumm = await page.locator('#heute-stumm').innerText();
    assert.ok(stumm.includes('Telefon') && stumm.includes('Dokumente') && stumm.includes('antworten gerade nicht'), stumm);
    // Nichts offen
    haengt = []; daten = { qm: { hinweise: [] }, tasks: { hinweise: [] }, telefon: { hinweise: [] }, dokumente: { hinweise: [] }, personal: { hinweise: [] } };
    await page.goto(start);
    await page.locator('#heute:not([aria-busy])').waitFor();
    assert.strictEqual(await page.locator('[data-leer=tun]').innerText(), 'Alles erledigt.');
    // Ohne Recht ist kein Ausfall: 403 bleibt still
    daten = { ...antworten }; sperre = { personal: 403 };
    await page.goto(start);
    await page.locator('#heute:not([aria-busy])').waitFor();
    assert.strictEqual(await page.locator('#heute-stumm').isVisible(), false, 'ohne Recht: keine Störungsmeldung');
    sperre = { tasks: '/anmelden', telefon: '/anmelden', dokumente: 401, personal: '/anmelden' };
    await page.goto(start);
    await page.locator('#heute:not([aria-busy])').waitFor();
    assert.ok((await page.locator('#heute-stumm').innerText()).startsWith('Sie sind abgemeldet.') && await page.locator('[data-leer=tun]').innerText() !== 'Alles erledigt.', 'abgemeldet heißt nicht erledigt');
    // Mehrere Module zugleich: „vorrang“ steht vor den Störungen der Basis und dem übrigen Roten; die Marke fehlt nur, wenn der Titel schon dieselbe Zahl nennt
    sperre = {};
    daten = { ...antworten, dokumente: { hinweise: [{ titel: '5 Dokumente zu vidieren', text: 'Vorgelegt', marke: '1 wartet länger als einen Tag', stufe: 'err', zahl: 5, link: '/dokumente/' }] },
      telefon: { hinweise: [{ titel: 'Fragebogen: 1 mit Warnzeichen', text: 'Bitte gleich zeigen', marke: 'Warnzeichen', stufe: 'err', zahl: 1, vorrang: true, link: '/telefon/' }] },
      personal: { hinweise: Array.from({ length: 13 }, (_, i) => ({ titel: `Frist ${i + 1}`, text: 'Beispiel', marke: '', stufe: 'warn', zahl: 1, link: '/personal/' })).concat([{ titel: 'Letzte Zeile', text: 'Beispiel', marke: '', stufe: 'err', zahl: 1, link: '/personal/' }]) } };
    await page.goto(start);
    await page.locator('#heute:not([aria-busy])').waitFor();
    const rot = await zeilen('wichtig');
    assert.deepStrictEqual(rot.slice(0, 2), ['Fragebogen: 1 mit Warnzeichen', 'Bondrucker'], 'Warnzeichen ganz oben: ' + rot);
    assert.ok(rot.includes('Letzte Zeile'), 'kein Hinweis fällt weg, auch wenn ein Modul viele hat');
    assert.ok((await page.locator('#heute-wichtig').innerText()).includes('1 wartet länger als einen Tag'), 'Marke mit eigener Aussage bleibt');
    assert.ok(!(await page.locator('#heute-tun').textContent()).includes('5 offen'), 'dieselbe Zahl nicht doppelt');
    // Viele Zeilen: „Zu tun“ zeigt sechs, der Rest auf Klick; „Jetzt wichtig“ bleibt vollständig
    sperre = {};
    const viele = (n, stufe, wort) => Array.from({ length: n }, (_, i) => ({ titel: `${wort} ${i + 1}`, text: 'Beispiel', marke: '', stufe, zahl: 1, link: '/tasks/' }));
    daten = { qm: { hinweise: [] }, tasks: { hinweise: viele(6, 'err', 'Eilig') }, telefon: { hinweise: viele(3, 'err', 'Eilig').concat(viele(3, 'warn', 'Offen')) }, dokumente: { hinweise: viele(6, 'warn', 'Offen') }, personal: { hinweise: viele(4, 'warn', 'Offen') } };
    for (const breite of [1400, 390]) {
      await page.setViewportSize({ width: breite, height: 844 });
      await page.goto(start);
      await page.locator('#heute:not([aria-busy])').waitFor();
      assert.strictEqual((await zeilen('wichtig')).filter((t) => t.startsWith('Eilig')).length, 9, 'Jetzt wichtig nie gekürzt');
      assert.strictEqual((await zeilen('tun')).length, 6, 'Zu tun gekürzt');
      const mehr = page.locator('#heute-tun .hz-mehr button');
      assert.strictEqual(await mehr.innerText(), '7 weitere anzeigen');
      const unten = await page.locator('.heute li.hz:visible').evaluateAll((l) => Math.max(...l.map((x) => x.getBoundingClientRect().bottom)));
      if (breite === 390) assert.ok((await mehr.boundingBox()).y >= unten - 60, 'Handy: Knopf steht am Ende der Liste');
      await mehr.click();
      assert.strictEqual((await zeilen('tun')).length, 13);
      assert.strictEqual(await mehr.innerText(), 'Weniger anzeigen');
      await mehr.click();
      assert.strictEqual((await zeilen('tun')).length, 6);
      if (bilder) await page.screenshot({ path: path.join(bilder, `viele-${breite}.png`), fullPage: true });
    }
    // Aufträge und Nachrichten: einzelne Zeilen mit Knopf ganz oben, abhaken mit „Rückgängig“, schreiben ohne die Seite zu verlassen
    offen = [{ id: 1, art: 'auftrag', text: 'Toner bestellen', klein: 'überfällig seit Fr, 18.12. · für Anna Beispiel (fehlt heute) · von Ben Probe', stufe: 'err' },
      { id: 2, art: 'nachricht', text: 'Teamsitzung am Mittwoch um 13 Uhr <b>pünktlich</b>', klein: 'von Dr. med. Erika Beispiel', stufe: 'warn' }];
    eigene = [{ id: 5, art: 'auftrag', text: 'Post holen', klein: 'für Ben Probe · erledigt von Ben Probe, heute 07:10', offen: false }];
    const sammel = { titel: '2 Aufträge und Nachrichten für Sie', text: '', marke: 'offen', stufe: 'err', zahl: 2, link: '/tasks/#auftraege', auftraege: true };
    for (const breite of [1400, 390]) {
      offen = offen.length === 2 ? offen : weg.concat(offen).sort((a, b) => a.id - b.id);
      eigene = eigene.filter((z) => z.id === 5);
      daten = { ...antworten, tasks: { hinweise: [sammel].concat(antworten.tasks.hinweise), auftraege: feld() },
        personal: { hinweise: viele(1, 'err', 'Eilig').concat({ titel: 'Fragebogen: 1 mit Warnzeichen', text: 'Bitte gleich einer Ärztin oder einem Arzt zeigen', stufe: 'err', zahl: 1, vorrang: true, link: '/personal/' }) } };
      await page.setViewportSize({ width: breite, height: 844 });
      await page.goto(start);
      await page.locator('#heute:not([aria-busy])').waitFor();
      const w = await zeilen('wichtig');
      assert.ok(w.indexOf('Fragebogen: 1 mit Warnzeichen') >= 0 && w.indexOf('Fragebogen: 1 mit Warnzeichen') < w.indexOf('Eilig 1') && w.at(-1) === 'Toner bestellen', 'Warnzeichen vor allem Dringenden, Überfälliges danach: ' + w);
      assert.strictEqual((await zeilen('tun'))[0], 'Teamsitzung am Mittwoch um 13 Uhr <b>pünktlich</b>', 'Nachricht zuerst, nur Text');
      assert.ok(!(await zeilen('wichtig')).concat(await zeilen('tun')).some((t) => t.includes('Aufträge und Nachrichten')), 'keine Sammelzeile daneben');
      assert.strictEqual(await page.locator('.menu-app[data-hinweise="/tasks"] .badge').textContent(), '7', 'Zähler am Menü mit den Aufträgen');
      if (bilder) await page.screenshot({ path: path.join(bilder, `auftraege-${breite}.png`), fullPage: true });
      await page.getByRole('button', { name: 'Gelesen: Teamsitzung' }).click();
      await page.getByText('Auftrag erledigt.').waitFor();
      assert.strictEqual(await page.locator('[data-auftrag]').count(), 1, 'abgehakt');
      await page.getByRole('button', { name: 'Rückgängig' }).click();
      await page.locator('[data-auftrag="2"]').waitFor();
      assert.deepStrictEqual(gesendet.slice(-2), [{ art: 'erledigt', id: 2 }, { art: 'zurueck', id: 2 }]);
      const box = page.locator('#auftraege');
      assert.strictEqual(await box.locator('summary').innerText(), 'Von Ihnen: alles erledigt');
      await box.getByRole('button', { name: 'Auftrag oder Nachricht' }).click();
      await box.getByLabel('Was?').fill('Fehler');
      await box.getByLabel('Für wen?').selectOption('p:anna');
      await box.getByLabel('Bis wann?').selectOption('tag');
      await box.getByLabel('An welchem Tag?').fill('2026-12-28');
      if (bilder) await page.screenshot({ path: path.join(bilder, `auftrag-form-${breite}.png`), fullPage: true });
      await box.getByRole('button', { name: 'Verschicken' }).click();
      await box.getByText('Diese Person gibt es nicht mehr').waitFor();
      assert.deepStrictEqual(gesendet.at(-1), { art: 'neu', text: 'Fehler', an: 'p:anna', bis: '2026-12-28' });
      assert.strictEqual(await box.getByLabel('Was?').inputValue(), 'Fehler', 'Eingaben bleiben nach einem Fehler');
      await box.getByLabel('Was?').fill('Heute Übergabe um 12 Uhr');
      await box.getByLabel('Für wen?').selectOption('alle');
      await box.getByLabel('Bis wann?').selectOption('2026-12-21');
      await box.getByRole('button', { name: 'Verschicken' }).click();
      await page.getByText('Nachricht verschickt.').waitFor();
      assert.strictEqual(await box.locator('form').isVisible(), false);
      assert.strictEqual(await box.locator('summary').innerText(), 'Von Ihnen: 1 offen');
      await box.locator('summary').click();
      assert.ok((await box.locator('li').first().innerText()).includes('noch nicht gelesen von: Anna Beispiel (fehlt heute), Ben Probe'));
      assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'nichts ragt hinaus');
      if (bilder) await page.screenshot({ path: path.join(bilder, `auftrag-von-${breite}.png`), fullPage: true });
    }
    // Team-Ecke (Modul QM): mitmachen in der Spalte „Team“; Getipptes übersteht eine neue Antwort des Moduls
    let ecke = { ziel: '/qm/teamecke/start', marke: 'e'.repeat(64), link: '/qm/teamecke', an: [{ wert: 'ben', name: 'Ben Probe' }, { wert: 'g:alle', name: 'das ganze Team' }],
      fragen: [{ id: 3, art: 'woche', titel: 'Frage der Woche', frage: 'Was war diese Woche richtig schön?', meine: '', zahl: 0, link: '/qm/teamecke#woche' }], karten: [{ id: 7, von: 'Carla Muster', text: 'für die Hilfe am vollen <b>Empfang</b>' }] };
    const ecke0 = JSON.stringify(ecke);
    eckeTat = (d, marke) => {
      gesendet.push(d);
      if (marke !== 'e'.repeat(64)) return { error: 'Sitzung abgelaufen.' };
      if (d.art === 'antwort') ecke = { ...ecke, fragen: [{ ...ecke.fragen[0], meine: d.text, zahl: 1 }] };
      if (d.art === 'freut') ecke = { ...ecke, karten: [] };
      daten.qm.teamecke = ecke;
      return { ok: true, text: 'Gespeichert: ' + d.art, teamecke: ecke };
    };
    for (const breite of [1400, 1024, 820, 390]) {
      ecke = JSON.parse(ecke0);
      daten = { ...antworten, qm: { hinweise: [{ titel: 'Eine Danke-Karte für Sie', text: 'Team-Ecke', marke: 'neu', stufe: 'ok', zahl: 1, link: '/qm/teamecke#danke', teamecke: true }], teamecke: ecke } };
      await page.setViewportSize({ width: breite, height: 900 });
      await page.goto(start);
      const box = page.locator('#heute-ecke');
      await box.getByText('Frage der Woche').waitFor();
      assert.ok(await page.locator('#heute-team').evaluate((e) => !e.hidden));
      assert.strictEqual(await page.locator('#heute').getByText('Eine Danke-Karte für Sie').count(), 0, 'nicht doppelt');
      assert.ok(await box.getByText('<b>Empfang</b>').isVisible(), 'Text bleibt Text');
      if (bilder) await page.screenshot({ path: path.join(bilder, `ecke-${breite}.png`), fullPage: true });
      assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'nichts ragt hinaus');
      await box.getByLabel('Ihre Antwort').fill('Der Kuchen');
      await box.getByRole('button', { name: 'Freut mich' }).click();
      await page.getByText('Gespeichert: freut').waitFor();
      assert.strictEqual(await box.getByLabel('Ihre Antwort').inputValue(), 'Der Kuchen', 'Getipptes bleibt stehen');
      await box.getByLabel('Ihre Antwort').press('Enter');
      await box.getByText('Ihre Antwort: Der Kuchen').waitFor();
      assert.strictEqual(await box.getByRole('link', { name: '1 Antwort lesen' }).getAttribute('href'), '/qm/teamecke#woche');
      await box.getByRole('button', { name: 'Danke sagen' }).click();
      await box.getByLabel('Für wen?').selectOption('ben');
      await box.getByLabel('Wofür?').fill('für die Vertretung');
      if (bilder) await page.screenshot({ path: path.join(bilder, `ecke-danke-${breite}.png`), fullPage: true });
      await box.getByRole('button', { name: 'Karte schicken' }).click();
      await page.getByText('Gespeichert: danke').waitFor();
      assert.strictEqual(await box.locator('.ecke-danke').isVisible(), false);
      assert.deepStrictEqual(gesendet.slice(-3), [{ art: 'freut', id: 7 }, { art: 'antwort', id: 3, text: 'Der Kuchen' }, { art: 'danke', an: 'ben', text: 'für die Vertretung' }]);
      assert.ok(!(await page.evaluate(() => JSON.stringify(sessionStorage))).includes('Empfang</b>'), 'Inhalte nicht in der Sitzungsablage');
    }
    // Ausstempeln vergessen (Modul Personal): Leiste mit einem Tipp, je Lücke einmal am Tag
    const luecke = { schluessel: 'geht:12:2026-12-20:abc', text: 'Gestern nicht ausgestempelt (gekommen 07:28), Dienstende war 17:00.', ja: '17:00 stimmt', link: '/personal/#luecken' };
    const abmeldung = { titel: 'Abmeldung fehlt', text: 'Gestern', marke: 'bestätigen', stufe: 'err', zahl: 1, link: '/personal/#luecken' };
    daten = { ...antworten, personal: { hinweise: [abmeldung], stempel: { stand: 'an', seit: '07:30', fragen_an: true, fragen_ab: true, ziel: '/personal/stempeln', marke: 'd'.repeat(64), luecke } } };
    for (const breite of [1400, 390]) {
      await page.setViewportSize({ width: breite, height: 844 });
      await page.evaluate(() => localStorage.clear());
      await page.goto(start);
      const leiste = page.getByRole('alertdialog', { name: 'Arbeitszeit bestätigen' });
      await leiste.waitFor();
      if (bilder) await page.screenshot({ path: path.join(bilder, `luecke-${breite}.png`) });
      assert.strictEqual(await leiste.getByRole('link', { name: 'Andere Zeit' }).getAttribute('href'), '/personal/#luecken');
      await leiste.getByRole('button', { name: '17:00 stimmt' }).click();
      await leiste.getByText('Eingetragen: gestern bis 17:00 Uhr.').waitFor();
      await page.getByText('Abmeldung fehlt').waitFor({ state: 'detached' });   // verschwindet gleich, nicht erst nach einer Minute
      assert.deepStrictEqual(gesendet.at(-1), { art: 'luecke', schluessel: luecke.schluessel });
      await page.goto(start);
      await page.locator('#heute:not([aria-busy])').waitFor();
      assert.strictEqual(await page.getByRole('alertdialog').count(), 0, 'dieselbe Lücke heute nicht noch einmal');
    }
    // Ohne das Modul Aufgaben (oder ohne Recht) keine leere Fläche
    daten = { ...antworten };
    await page.goto(start);
    await page.locator('#heute:not([aria-busy])').waitFor();
    assert.strictEqual(await page.locator('#auftraege').isVisible(), false);
    console.log('Morgenübersicht: in Ordnung');
  } finally { await browser.close(); if (server) { server.closeAllConnections(); server.close(); } }
})().catch((e) => { console.error(e); process.exit(1); });
