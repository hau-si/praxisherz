// Seitenleiste im echten Browser: Alltag und Einrichtung umschalten, schmal klappen, alles ohne Rollen sichtbar; aufgerufen von test_leiste.py.
const fs = require('fs');
const path = require('path');
const assert = require('assert');
const { chromium } = require('playwright');

const ordner = process.argv[2], bilder = process.env.PH_BILD || '';
const fest = path.join(__dirname, '../../core/public/assets');
const lies = (n) => fs.readFileSync(path.join(ordner, n + '.html'), 'utf8');

(async () => {
  const browser = await chromium.launch();
  try {
    const kontext = await browser.newContext({ viewport: { width: 1280, height: 940 } });
    await kontext.route('**/*', async (route) => {
      const u = new URL(route.request().url());
      if (u.pathname.startsWith('/assets/')) {
        const d = path.join(fest, path.basename(u.pathname));
        return fs.existsSync(d) ? route.fulfill({ path: d }) : route.fulfill({ status: 404, body: '' });
      }
      if (route.request().resourceType() !== 'document') return route.fulfill({ status: 200, contentType: 'application/json', body: '{"hinweise":[]}' });
      const schmal = (await kontext.cookies()).some((c) => c.name === 'ph_leiste' && c.value === 'schmal');
      return route.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: lies(u.pathname === '/verwaltung/benutzer' ? 'benutzer' : schmal ? 'schmal' : 'start') });
    });
    const page = await kontext.newPage();
    const fehler = []; page.on('pageerror', (e) => fehler.push(String(e)));
    const adresse = 'https://praxis.example.org/';
    const bild = async (n) => { if (bilder) await page.screenshot({ path: path.join(bilder, n + '.png') }); };
    const passt = async (was) => { const m = await page.evaluate(() => { const a = document.querySelector('aside.side'); return [a.scrollHeight, a.clientHeight, a.scrollWidth, a.clientWidth]; });
      assert(m[0] <= m[1] && m[2] <= m[3], was + ' passt nicht ohne Rollen: ' + m); };
    const eintrag = (name) => page.locator('nav.menu').getByRole('link', { name: name, exact: true });

    await page.goto(adresse);
    assert.strictEqual(await page.locator('.nf-knoepfe button').count(), 2, 'Notfallknöpfe in der Leiste');
    await passt('Alltag'); await bild('leiste-alltag');
    assert(await eintrag('Telefon').isVisible() && await eintrag('Verzeichnis').isVisible() && !(await eintrag('Drucker').isVisible()));
    // Umschalten ohne Neuladen: Eingetipptes auf der Seite bliebe stehen
    await page.evaluate(() => { window.marke = 1; });
    await page.locator('a.menu-wechsel').click();
    assert(await eintrag('Drucker').isVisible() && await eintrag('Neu starten').isVisible() && !(await eintrag('Telefon').isVisible()));
    assert.strictEqual(await page.evaluate(() => window.marke), 1);
    assert.strictEqual(await page.evaluate(() => document.activeElement.className), 'menu-zurueck');
    await passt('Einrichtung'); await bild('leiste-einrichtung');
    await page.keyboard.press('Enter');
    assert(await eintrag('Telefon').isVisible() && !(await eintrag('Drucker').isVisible()));
    // „Einrichtung“ im Fuß: markiert, solange sie zu sehen ist; ein zweiter Klick führt zurück
    const unten = page.locator('.side-foot a.menu-wechsel');
    await unten.click(); assert.strictEqual(await unten.getAttribute('aria-current'), 'true');
    await unten.click(); assert(await eintrag('Telefon').isVisible() && await unten.getAttribute('aria-current') === null);
    // Entwurf A (25.12.2026): Herz = Startseite neben dem Namen; die Zeilen teilen sich die Höhe, je höher der Bildschirm, desto höher
    assert.strictEqual(await page.locator('.side-kopf .brand').getAttribute('href'), '/');
    assert(await page.getByRole('link', { name: 'Benutzer wechseln' }).isVisible());
    const zeile = async () => (await eintrag('Telefon').boundingBox()).height;
    assert(await zeile() >= 34, 'Zeilen bei 940 Punkten: ' + await zeile());
    for (const h of [800, 1080, 1300]) { await page.setViewportSize({ width: 1280, height: h }); await passt('Alltag bei ' + h); assert(await zeile() >= 27 && await zeile() <= 44); }
    await page.setViewportSize({ width: 1280, height: 940 });

    // Schmal: nur Symbole, Name als Hinweis, Seite wird breiter; gilt auf der nächsten Seite weiter
    const breite = () => page.evaluate(() => [document.querySelector('aside.side').offsetWidth, document.querySelector('main').offsetLeft]);
    assert.deepStrictEqual(await breite(), [260, 260]);
    await page.locator('[data-leiste-klappen]').click();
    assert.deepStrictEqual(await breite(), [68, 68]);
    assert.strictEqual(await eintrag('Telefon').getAttribute('title'), 'Telefon');
    await passt('Schmal'); await bild('leiste-schmal');
    await page.goto(adresse);
    assert.deepStrictEqual(await breite(), [68, 68]);
    assert.strictEqual(await eintrag('Verzeichnis').getAttribute('title'), 'Verzeichnis');
    // Suche: Strg + K klappt das Feld auf, Treffer erscheinen darunter
    await page.keyboard.press('Control+k');
    await page.keyboard.type('drucker');
    const feld = await page.locator('#menu-suche').boundingBox(), treffer = await page.locator('#menu-treffer').boundingBox();
    assert(feld.width === 320 && treffer && treffer.y >= feld.y + feld.height, 'Suche in der schmalen Leiste');
    await bild('leiste-schmal-suche');
    await page.keyboard.press('Escape');
    await page.locator('a.menu-wechsel').click();
    assert(await eintrag('Drucker').isVisible());
    await passt('Schmal, Einrichtung'); await bild('leiste-schmal-einrichtung');
    await page.locator('[data-leiste-klappen]').click();
    assert.deepStrictEqual(await breite(), [260, 260]);
    assert.strictEqual((await kontext.cookies()).find((c) => c.name === 'ph_leiste').value, 'breit');

    // Seite der Einrichtung: deren Liste ist gleich da; am Handy wirkt „schmal“ nicht
    await page.goto(adresse + 'verwaltung/benutzer');
    assert(await eintrag('Drucker').isVisible() && !(await eintrag('Telefon').isVisible()));
    await kontext.addCookies([{ name: 'ph_leiste', value: 'schmal', url: adresse }]);
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(adresse);
    await page.locator('[data-mnav-mehr]').click();
    assert(await eintrag('Telefon').isVisible() && !(await page.locator('[data-leiste-klappen]').isVisible()));
    assert((await eintrag('Telefon').boundingBox()).width > 300, 'am Handy breit');
    await bild('leiste-handy');
    await page.locator('a.menu-wechsel').click();
    assert(await eintrag('Drucker').isVisible()); await bild('leiste-handy-einrichtung');
    assert.deepStrictEqual(fehler, []);
    console.log('in Ordnung');
  } finally { await browser.close(); }
})().catch((e) => { console.error(e); process.exit(1); });
