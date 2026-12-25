// Pflichtfelder kennzeichnen (core.js und core.css) im echten Browser; aufgerufen von test_pflicht.py. Nur erfundene Angaben.
const fs = require('fs');
const path = require('path');
const assert = require('assert');
const { chromium } = require('playwright');

const assets = path.join(__dirname, '../../core/public/assets/');
const js = fs.readFileSync(path.join(assets, 'core.js'), 'utf8');
const css = fs.readFileSync(path.join(assets, 'core.css'), 'utf8');
const SEITE = `<!doctype html><html lang="de"><head><meta charset="utf-8"><link rel="stylesheet" href="/assets/core.css"><script src="/assets/core.js" defer></script></head><body><main>
<form id="a"><label id="name">Name <small>wie im Ausweis</small><input name="name" required></label><label id="hilfe">Minuten <button type="button" class="hilfe-knopf">?</button><input type="number" name="min" required></label><label id="notiz">Notiz<input name="notiz"></label>
<label id="raster" style="display:grid">Datum<input type="date" name="d" required></label><label class="check" id="haken"><input type="checkbox" name="h" required> Geprüft</label>
<label for="aussen" id="lang">Ort</label><select id="aussen" name="ort"><option value="">–</option></select><input name="nur" placeholder="Grund" aria-label="Grund" required><button>Speichern</button></form>
<form id="b"><label id="eins">Suche<input name="q" required></label><button>Los</button></form>
<form id="c" data-ohne-pflicht><label>X<input name="x" required></label><label>Y<input name="y"></label></form>
<form id="e"><label>X<input name="x"></label><label>Y<input name="y"></label></form>
<form id="f" class="inline"><label>X<input name="x" required></label><label>Y<input name="y"></label></form>
<div data-einst><form id="g"><label>Tage<input type="number" name="t" value="30" required></label><label>Monate<input type="number" name="m" value="2" required></label></form>
<form id="i"><label>Tage<input type="number" name="t" value="30" required></label><label>Name<input name="n" value="Labor" required></label></form>
<form id="j"><label>Tage<input type="number" name="t" value="30" required></label><label>Monate<input type="number" name="m" required></label></form></div>
<form id="l"><label>Tage<input type="number" name="t" value="30" required></label><label>Monate<input type="number" name="m" value="2" required></label></form>
<div id="spaeter"></div></main></body></html>`;

(async () => {
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM || undefined });
  try {
    const seite = async (pfad) => {
      const page = await browser.newPage();
      await page.route('**/*', (r) => {
        const u = r.request().url();
        if (u.endsWith('core.js')) return r.fulfill({ status: 200, contentType: 'text/javascript', body: js });
        if (u.endsWith('core.css')) return r.fulfill({ status: 200, contentType: 'text/css', body: css });
        return u.endsWith(pfad) ? r.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: SEITE }) : r.fulfill({ status: 404, body: '' });
      });
      await page.goto('http://praxis.example.org' + pfad);
      await page.waitForTimeout(200);
      return page;
    };
    const p = await seite('/personal/');
    const sterne = (wo) => p.evaluate((s) => [...document.querySelectorAll(s + ' .pflicht')].filter((x) => getComputedStyle(x, '::after').content.includes('*')).length, wo);
    assert.strictEqual(await sterne('#a'), 4, 'Name, Minuten (mit Hilfe-Knopf), Datum und Haken');
    assert.strictEqual(await p.locator('#name').evaluate((l) => l.textContent), 'Name wie im Ausweis', 'Text der Beschriftung unverändert');
    assert.ok(await p.locator('#name').evaluate((l) => l.querySelector('.pflicht').previousSibling.data === 'Name' && l.querySelector('small').previousElementSibling.className === 'pflicht'), 'Stern gleich hinter dem Wort');
    assert.strictEqual(await p.locator('#raster').evaluate((l) => l.children.length), 2, 'im Raster keine zusätzliche Zelle');
    assert.strictEqual(await p.locator('#a [name=nur]').getAttribute('placeholder'), 'Grund *', 'ohne Beschriftung im Platzhalter');
    assert.strictEqual(await p.locator('#a .pflicht-zeile').textContent(), '* Pflichtfeld');
    for (const f of ['#b', '#c', '#e']) assert.strictEqual(await sterne(f) + await p.locator(f + ' .pflicht-zeile').count(), 0, f + ' ohne Zeichen');
    assert.strictEqual(await sterne('#f') * 10 + await p.locator('#f .pflicht-zeile').count(), 10, 'Formular in einer Zeile: nur der Stern');
    // Einstellungen: vorbelegte Zahlen ohne Zeichen, solange dort alle vorbelegt sind; sonst und außerhalb der Einstellungen wie immer
    assert.strictEqual(await sterne('#g') + await p.locator('#g .pflicht-zeile').count(), 0, 'Einstellungen, alle Zahlen vorbelegt');
    assert.strictEqual(await sterne('#i'), 1, 'Einstellungen: der Name bleibt gekennzeichnet');
    assert.strictEqual(await sterne('#j'), 2, 'Einstellungen: eine Zahl fehlt noch');
    assert.strictEqual(await sterne('#l'), 2, 'außerhalb der Einstellungen');
    // Feld wird erst durch eine Auswahl nötig und später wieder freiwillig
    await p.evaluate(() => { document.getElementById('aussen').required = true; });
    await p.waitForTimeout(100);
    assert.strictEqual(await sterne('#lang'), 1, 'nachträglich nötig');
    await p.evaluate(() => { document.querySelectorAll('#a [required]').forEach((x) => { x.required = false; }); });
    await p.waitForTimeout(100);
    assert.strictEqual(await sterne('#a'), 0, 'wieder freiwillig');
    assert.ok(await p.locator('#a .pflicht-zeile').isHidden(), 'Erklärung verschwindet mit');
    assert.strictEqual(await p.locator('#a [name=nur]').getAttribute('placeholder'), 'Grund', 'Platzhalter wieder ohne Stern');
    // später eingefügtes Formular
    await p.evaluate(() => { document.getElementById('spaeter').innerHTML = '<form><label>Von<input name="v" required></label><label>Bis<input name="b" required></label></form>'; });
    await p.waitForTimeout(100);
    assert.strictEqual(await sterne('#spaeter'), 2, 'auch später eingefügt');
    assert.strictEqual(await p.locator('#spaeter .pflicht-zeile').count(), 1);
    const an = await seite('/anmelden');
    assert.strictEqual(await an.locator('.pflicht').count(), 0, 'Anmeldung ohne Zeichen');
    console.log('Pflichtfelder in Ordnung');
  } finally { await browser.close(); }
})().catch((e) => { console.error(e); process.exit(1); });
