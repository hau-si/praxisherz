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

    // Einrichtung = hellblaues Menü (Entwurf B, 26.12.2026); jede Schrift und jedes Symbol darin mit Kontrast von mindestens 4,5:1
    const BLAU = 'rgb(230, 238, 251)', WEISS = 'rgb(255, 255, 255)';
    const grund = (was) => page.evaluate((w) => getComputedStyle(document.querySelector(w)).backgroundColor, was);
    const schwach = () => page.evaluate(() => {
      const zahl = (f) => f.match(/[\d.]+/g).map(Number);
      const hell = (f) => { const l = f.slice(0, 3).map((x) => { x /= 255; return x <= .04045 ? x / 12.92 : Math.pow((x + .055) / 1.055, 2.4); }); return .2126 * l[0] + .7152 * l[1] + .0722 * l[2]; };
      const boden = (e) => { for (; e; e = e.parentElement) { const f = zahl(getComputedStyle(e).backgroundColor); if (f.length < 4 || f[3] === 1) return f; } return [255, 255, 255]; };
      return [...document.querySelectorAll('aside.side :is(.menu-ansicht, .side-foot, .menu-suche) *, .mnav *')].filter((e) => e.getClientRects().length
        && (e.matches('.ico, input') || [...e.childNodes].some((n) => n.nodeType === 3 && n.data.trim()))).map((e) => {
        const a = hell(zahl(getComputedStyle(e).color)), b = hell(boden(e));
        return [Math.round((Math.max(a, b) + .05) / (Math.min(a, b) + .05) * 100) / 100, e.tagName + '.' + (e.getAttribute('class') || '') + ' ' + e.textContent.slice(0, 20)]; }).filter((x) => x[0] < 4.5);
    });
    const lesbar = async (was) => assert.deepStrictEqual(await schwach(), [], was);
    const ueberfahren = async () => {
      for (const a of await page.locator('aside.side :is([data-menu-ansicht=einrichtung] a, .side-foot > *):visible').all()) { await a.hover(); await lesbar('Überfahren'); await a.focus(); await lesbar('Fokus'); }
      await page.mouse.move(700, 5);
    };

    await page.goto(adresse);
    assert.strictEqual(await grund('aside.side'), WEISS);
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
    assert.strictEqual(await grund('aside.side'), BLAU, 'Umschalten färbt das Menü'); await ueberfahren();
    await page.locator('a.menu-zurueck').focus();
    await page.keyboard.press('Enter');
    assert(await eintrag('Telefon').isVisible() && !(await eintrag('Drucker').isVisible()));
    // „Einrichtung“ im Fuß: markiert, solange sie zu sehen ist; ein zweiter Klick führt zurück
    const unten = page.locator('.side-foot a.menu-wechsel');
    await unten.click(); assert.strictEqual(await unten.getAttribute('aria-current'), 'true');
    await unten.click(); assert(await eintrag('Telefon').isVisible() && await unten.getAttribute('aria-current') === null);
    assert.strictEqual(await grund('aside.side'), WEISS, 'zurück bei den Anwendungen wieder weiß');
    // Entwurf A (25.12.2026): Herz = Startseite neben dem Namen; die Zeilen teilen sich die Höhe, je höher der Bildschirm, desto höher
    assert.strictEqual(await page.locator('.side-kopf .brand').getAttribute('href'), '/');
    assert(await page.getByRole('link', { name: 'Benutzer wechseln' }).isVisible());
    const zeile = async () => (await eintrag('Telefon').boundingBox()).height;
    assert(await zeile() >= 34, 'Zeilen bei 940 Punkten: ' + await zeile());
    // Mit allen Modulen und Notfallknöpfen auch auf dem kleinen Laptop ohne Bildlaufleiste (Wunsch des Nutzers 29.12.2026)
    for (const h of [600, 650, 720, 760]) { await page.setViewportSize({ width: 1280, height: h }); await page.waitForTimeout(80); await passt('Alltag bei ' + h); assert(await zeile() >= 19, 'Zeile bei ' + h + ': ' + await zeile()); }
    for (const h of [800, 1080, 1300]) { await page.setViewportSize({ width: 1280, height: h }); await passt('Alltag bei ' + h); assert(await zeile() >= 27 && await zeile() <= 44); }
    await page.setViewportSize({ width: 1280, height: 940 });

    // Langer Name in zwei Zeilen: Die Zeilen geben nach, statt dass gerollt werden muss
    await page.evaluate(() => { const n = document.querySelector('.side-person strong'); n.dataset.alt = n.textContent; n.textContent = 'Dr. med. Erika Beispiel-Mustermann'; });
    for (const h of [600, 650, 720, 768, 800, 940, 1080]) { await page.setViewportSize({ width: 1280, height: h }); await page.waitForTimeout(80); await passt('langer Name bei ' + h); }
    await page.evaluate(() => { const n = document.querySelector('.side-person strong'); n.textContent = n.dataset.alt; });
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
    assert.strictEqual(await grund('aside.side'), BLAU); await ueberfahren();
    await page.locator('[data-leiste-klappen]').click();
    assert.deepStrictEqual(await breite(), [260, 260]);
    assert.strictEqual((await kontext.cookies()).find((c) => c.name === 'ph_leiste').value, 'breit');

    // Seite der Einrichtung: deren Liste ist gleich da; am Handy wirkt „schmal“ nicht
    await page.goto(adresse + 'verwaltung/benutzer');
    assert(await eintrag('Drucker').isVisible() && !(await eintrag('Telefon').isVisible()));
    assert.strictEqual(await grund('aside.side'), BLAU); assert.strictEqual(await grund('nav.menu a.current'), 'rgb(45, 106, 168)'); await ueberfahren();
    await page.evaluate(() => document.activeElement.blur());
    for (const b of [1440, 1000]) { await page.setViewportSize({ width: b, height: 940 }); await bild('einrichtung-' + b); }
    // Schon das HTML vom Server ist blau (ohne Skript), beim Laden flackert also nichts
    const ohne = await browser.newContext({ javaScriptEnabled: false }), still = await ohne.newPage();
    await still.route('**/*', (r) => { const d = path.join(fest, path.basename(new URL(r.request().url()).pathname));
      return r.request().resourceType() === 'document' ? r.fulfill({ contentType: 'text/html; charset=utf-8', body: lies('benutzer') }) : fs.existsSync(d) ? r.fulfill({ path: d }) : r.abort(); });
    await still.goto(adresse); assert.strictEqual(await still.locator('aside.side').evaluate((e) => getComputedStyle(e).backgroundColor), BLAU); await ohne.close();
    await kontext.addCookies([{ name: 'ph_leiste', value: 'schmal', url: adresse }]);
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(adresse);
    await page.locator('[data-mnav-mehr]').click();
    assert(await eintrag('Telefon').isVisible() && !(await page.locator('[data-leiste-klappen]').isVisible()));
    assert((await eintrag('Telefon').boundingBox()).width > 300, 'am Handy breit');
    await bild('leiste-handy');
    await page.locator('a.menu-wechsel').click();
    assert(await eintrag('Drucker').isVisible()); await bild('leiste-handy-einrichtung');
    assert.deepStrictEqual([await grund('aside.side'), await grund('.mnav')], [BLAU, BLAU]); await lesbar('Handy, „Mehr“');
    // „Mehr“ zu: Die Leiste unten gehört wieder zur Seite – auf der Startseite weiß, auf einer Seite der Einrichtung blau
    await page.locator('[data-mnav-mehr]').click(); assert.strictEqual(await grund('.mnav'), WEISS);
    await page.goto(adresse + 'verwaltung/benutzer'); assert.strictEqual(await grund('.mnav'), BLAU); await lesbar('Handy'); await bild('einrichtung-390');
    await page.locator('[data-mnav-mehr]').click(); await lesbar('Handy, „Mehr“ auf der Einrichtung'); await bild('einrichtung-390-mehr');
    await page.locator('a.menu-zurueck').click(); assert.notStrictEqual(await grund('aside.side'), BLAU); assert.strictEqual(await grund('.mnav'), WEISS);
    assert.deepStrictEqual(fehler, []);
    console.log('in Ordnung');
  } finally { await browser.close(); }
})().catch((e) => { console.error(e); process.exit(1); });
