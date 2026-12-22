// Morgenübersicht der Startseite (core.js, StartSeite.php) im echten Browser; aufgerufen von test_heute.py mit der fertigen Seite. Nur erfundene Angaben.
// Aufruf: node heute.test.js <seite.html> [Ordner für Bilder]
const fs = require('fs');
const path = require('path');
const assert = require('assert');
const { chromium } = require('playwright');

const assets = path.join(__dirname, '../../core/public/assets');
const inhalt = fs.readFileSync(process.argv[2], 'utf8');
const bilder = process.argv[3] || '';
const antworten = {
  tasks: { hinweise: [{ titel: '5 Aufgaben', text: 'Empfang · 2 von 7 erledigt', marke: '5 offen', stufe: 'warn', zahl: 5, link: '/tasks/' }],
    uebernehmen: [{ login: 'anna', text: '3 Aufgaben', zahl: 3, link: '/tasks/#uebernehmen' }, { login: 'fremd', text: '9 Aufgaben', zahl: 9, link: '/tasks/' }], arbeitsplatz: { platz: 'Falsch', text: '' } },
  telefon: { hinweise: [{ titel: '2 neue Anliegen', text: 'seit gestern 16:40', marke: 'neu', stufe: 'warn', zahl: 2, link: '/telefon/' }], uebernehmen: [{ login: 'anna', text: '2 Anliegen', zahl: 2, link: 'https://example.org/' }], laeuft: 'Telefon' },
  dokumente: { hinweise: [{ titel: '1 dringendes Fax', text: 'seit 07:12', marke: '', stufe: 'err', zahl: 1, link: '/dokumente/' }, { titel: '3 Dokumente', text: 'im Posteingang', marke: '', stufe: 'warn', zahl: 3, link: '/dokumente/' }] },
  personal: { hinweise: [{ titel: 'Alles bestätigt', text: '', marke: 'erledigt', stufe: 'ok', zahl: 0, link: '/personal/' }] },
};

(async () => {
  const browser = await chromium.launch();
  try {
    const page = await browser.newPage({ viewport: { width: 1400, height: 800 } });
    let daten = antworten;
    let haengt = [];
    await page.route('**/*', async (route) => {
      const u = new URL(route.request().url());
      if (u.pathname.startsWith('/assets/')) {
        const f = path.join(assets, path.basename(u.pathname));
        return fs.existsSync(f) ? route.fulfill({ path: f }) : route.fulfill({ status: 404 });
      }
      const m = u.pathname.match(/^\/([a-z]+)\/hinweise$/);
      if (m) {
        if (haengt.includes(m[1])) return undefined;   // antwortet nie
        return daten[m[1]] ? route.fulfill({ json: daten[m[1]] }) : route.fulfill({ status: 500, body: 'kaputt' });
      }
      if (u.pathname === '/') return route.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: inhalt });
      return route.fulfill({ status: 204 });
    });
    const zeilen = (sp) => page.locator(`#heute-${sp} li.hz:visible strong`).allTextContents();
    await page.goto('http://praxis.example.org/');
    await page.locator('#heute:not([aria-busy])').waitFor();
    assert.deepStrictEqual(await zeilen('wichtig'), ['Bondrucker', '1 dringendes Fax'], 'Jetzt wichtig: Störung der Basis und err der Module');
    assert.deepStrictEqual((await zeilen('tun')).sort(), ['2 neue Anliegen', '3 Dokumente', '5 Aufgaben'], 'Zu tun ohne Erledigtes');
    assert.deepStrictEqual(await zeilen('team'), ['Anna Beispiel fehlt', 'Sie: Empfang'], 'Team: Dienstplan geht vor der Angabe des Moduls');
    const anna = page.locator('#heute-team li.hz.fehlt:visible');
    assert.ok((await anna.textContent()).includes('3 Aufgaben und 2 Anliegen übernehmen'), 'Arbeit mehrerer Module zusammengefasst: ' + await anna.textContent());
    assert.deepStrictEqual(await anna.locator('a').evaluateAll((a) => a.map((x) => x.getAttribute('href'))), ['/tasks/#uebernehmen', '/telefon/'], 'Links nur ins meldende Modul');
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
    await page.goto('http://praxis.example.org/');
    await page.locator('#heute-tun li.hz').first().waitFor();
    assert.ok((await zeilen('tun')).includes('5 Aufgaben') && await page.locator('#heute[aria-busy]').count() === 1, 'zeigt schon, was da ist');
    await page.clock.fastForward(11000);
    await page.locator('#heute:not([aria-busy])').waitFor();
    const stumm = await page.locator('#heute-stumm').innerText();
    assert.ok(stumm.includes('Telefon') && stumm.includes('Dokumente') && stumm.includes('antworten gerade nicht'), stumm);
    // Nichts offen
    haengt = []; daten = { tasks: { hinweise: [] }, telefon: { hinweise: [] }, dokumente: { hinweise: [] }, personal: { hinweise: [] } };
    await page.goto('http://praxis.example.org/');
    await page.locator('#heute:not([aria-busy])').waitFor();
    assert.strictEqual(await page.locator('[data-leer=tun]').innerText(), 'Alles erledigt.');
    console.log('Morgenübersicht: in Ordnung');
  } finally { await browser.close(); }
})().catch((e) => { console.error(e); process.exit(1); });
