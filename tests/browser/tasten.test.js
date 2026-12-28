// Einheitliche Tastenbedienung (core.js) im echten Browser; aufgerufen von test_tasten.py. Nur erfundene Angaben.
const fs = require('fs');
const path = require('path');
const assert = require('assert');
const { chromium } = require('playwright');

const js = fs.readFileSync(path.join(__dirname, '../../core/public/assets/core.js'), 'utf8');
const seite = (extra = '') => `<!doctype html><html lang="de"><head><meta charset="utf-8"><script src="/assets/core.js" defer></script></head><body>
<aside class="side"><input id="menu-suche"></aside>
<main><header class="seitenkopf"><div><h1>Probe</h1></div><nav class="start-tools"><a href="/probe/">Start</a><a href="/probe/vorgaenge">Vorgänge</a><a href="/probe/einstellungen">Einstellungen</a></nav></header>
<aside class="vg-spalte"><div class="vg-kopf"><h2>Vorgänge</h2><a class="ib haupt" href="/probe/?neu=1" title="Neu">+</a></div>
<input type="search" id="suche" placeholder="Name suchen">
<div class="vg-liste"><a class="vg-zeile aktiv" href="/probe/?id=1">Eins</a><a class="vg-zeile" href="/probe/?id=2">Zwei</a><a class="vg-zeile" href="/probe/?id=3" hidden>Drei</a></div></aside>
<button type="button" class="tasten-knopf" data-tasten-hilfe hidden>Tastatur</button><input id="feld" name="notiz">${extra}</main></body></html>`;

(async () => {
  const browser = await chromium.launch();
  try {
    const page = await browser.newPage();
    let inhalt = seite();
    await page.route('**/*', (route) => {
      const url = route.request().url();
      if (url.endsWith('/assets/core.js')) return route.fulfill({ status: 200, contentType: 'text/javascript', body: js });
      return route.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: inhalt });
    });
    const auf = async () => { await page.goto('http://praxis.example.org/probe/'); await page.locator('.tasten-knopf').waitFor(); };
    await auf();
    // Wie in T2med: Strg+F = Suche der Seite, auch aus einem Feld heraus; Esc verlässt das Feld
    await page.focus('#feld');
    await page.keyboard.press('Control+f');
    assert.strictEqual(await page.evaluate(() => document.activeElement.id), 'suche', 'Strg+F: Suche bekommt den Fokus');
    await page.keyboard.type('jn');
    assert.strictEqual(await page.inputValue('#suche'), 'jn', 'im Feld wird getippt, nicht gesprungen');
    await page.keyboard.press('Escape');
    assert.notStrictEqual(await page.evaluate(() => document.activeElement.id), 'suche', 'Esc verlässt das Feld');
    // Strg+Leertaste = Menü durchsuchen
    await page.keyboard.press('Control+Space');
    assert.strictEqual(await page.evaluate(() => document.activeElement.id), 'menu-suche', 'Strg+Leertaste: Suche im Menü');
    await page.keyboard.press('Escape');
    // Alt zeigt die Ziffern an der Knopfleiste, Alt+2 öffnet den zweiten Knopf
    await page.keyboard.down('Alt');
    assert.strictEqual(await page.locator('.seitenkopf .tasten-zahl').count(), 3, 'Ziffern an der Knopfleiste, solange Alt gedrückt ist');
    await Promise.all([page.waitForURL('**/probe/vorgaenge'), page.keyboard.press('Digit2')]);
    await page.keyboard.up('Alt');
    await page.locator('.tasten-knopf').waitFor();
    assert.strictEqual(await page.locator('.tasten-zahl').count(), 0, 'Ziffern wieder weg');
    // Alt+N = Neu, Alt+Bild↓ = nächster sichtbarer Eintrag
    await Promise.all([page.waitForURL('**/probe/?neu=1'), page.keyboard.press('Alt+n')]);
    await page.locator('.tasten-knopf').waitFor();
    await Promise.all([page.waitForURL('**/probe/?id=2'), page.keyboard.press('Alt+PageDown')]);
    await page.locator('.tasten-knopf').waitFor();
    // Strg+S drückt nur „Speichern“, nie einen anderen Hauptknopf; Strg+D den Drucker-Knopf
    inhalt = seite('<form method="post" action="/probe/senden"><button class="primary">Ans Pad schicken</button></form>'
      + '<form method="post" action="/probe/speichern"><input name="titel"><button class="primary">Speichern</button></form><button type="button" class="dw-p" id="druck">D</button>');
    await auf();
    await page.evaluate(() => { document.getElementById('druck').addEventListener('click', () => { document.body.dataset.gedruckt = '1'; }); });
    await page.keyboard.press('Control+d');
    assert.strictEqual(await page.evaluate(() => document.body.dataset.gedruckt), '1', 'Strg+D drückt den Drucker-Knopf');
    await page.focus('input[name=titel]');
    await Promise.all([page.waitForURL('**/probe/speichern'), page.keyboard.press('Control+s')]);
    inhalt = seite();
    await auf();
    // Zweimal Strg zeigt die Übersicht (wie in T2med), F1 und ? auch; Esc schließt
    await page.keyboard.press('Control'); await page.keyboard.press('Control');
    await page.locator('.tasten-hilfe').waitFor();
    assert.ok((await page.locator('.tasten-liste dt').count()) >= 10, 'Übersicht listet die Tasten');
    await page.keyboard.press('Escape');
    assert.strictEqual(await page.locator('.tasten-hilfe').count(), 0, 'Esc schließt die Übersicht');
    await page.keyboard.press('Control+f'); await page.keyboard.press('Escape'); await page.keyboard.press('Control');
    await page.waitForTimeout(100);
    assert.strictEqual(await page.locator('.tasten-hilfe').count(), 0, 'Strg+F und danach einmal Strg ist kein Doppeldruck');
    // Einzelne Tasten ohne Strg: / J N; abschaltbar je Browser
    await page.keyboard.press('/');
    assert.strictEqual(await page.evaluate(() => document.activeElement.id), 'suche', '„/“: Suche');
    await page.keyboard.press('Escape');
    await Promise.all([page.waitForURL('**/probe/?id=2'), page.keyboard.press('j')]);
    await page.locator('.tasten-knopf').waitFor();
    await page.keyboard.press('F1');
    await page.locator('.tasten-hilfe').waitFor();
    await page.locator('.tasten-hilfe input[type=checkbox]').uncheck();
    await page.keyboard.press('Escape');
    const vorher = page.url();
    await page.keyboard.press('n'); await page.keyboard.press('j'); await page.keyboard.press('/');
    await page.waitForTimeout(200);
    assert.strictEqual(page.url(), vorher, 'ausgeschaltet: keine Sprünge mit einzelnen Tasten');
    await Promise.all([page.waitForURL('**/probe/?neu=1'), page.keyboard.press('Alt+n')]);
    await page.locator('.tasten-knopf').waitFor();
    await page.locator('.tasten-knopf').click();
    await page.locator('.tasten-hilfe input[type=checkbox]').check();
    await page.keyboard.press('Escape');
    // + und −: blättern wie die Pfeile im Kalender; nie beim Tippen, auch wenn ein Auswahlpunkt den Fokus hat
    inhalt = seite('<a href="/probe/?tag=1" aria-label="Tag davor">‹</a><a href="/probe/?tag=3" aria-label="Tag danach">›</a><input type="radio" id="punkt"><input id="frei">');
    await auf();
    await Promise.all([page.waitForURL('**/probe/?tag=3'), page.keyboard.press('+')]);
    await page.locator('.tasten-knopf').waitFor();
    await page.focus('#punkt');
    await Promise.all([page.waitForURL('**/probe/?tag=1'), page.keyboard.press('NumpadSubtract')]);
    await page.locator('.tasten-knopf').waitFor();
    await page.focus('#frei'); await page.keyboard.press('+'); await page.keyboard.press('-'); await page.waitForTimeout(150);
    assert.ok(page.url().endsWith('?tag=1'), 'beim Tippen nie blättern');
    // Seiten mit Scanner-Eingabe: keine einzelnen Tasten (ein Scanner tippt Zeichen), Kürzel mit Strg/Alt bleiben
    inhalt = seite('<div data-scan-warte></div>');
    await page.goto('http://praxis.example.org/probe/scan');
    await page.locator('.tasten-knopf').waitFor();
    await page.keyboard.press('n'); await page.keyboard.press('j'); await page.waitForTimeout(150);
    assert.ok(page.url().endsWith('/probe/scan'), 'Scanner-Seite: einzelne Tasten tun nichts');
    await Promise.all([page.waitForURL('**/probe/?neu=1'), page.keyboard.press('Alt+n')]);
    console.log('Tastenbedienung: alles in Ordnung.');
  } finally { await browser.close(); }
})().catch((e) => { console.error(e); process.exit(1); });
