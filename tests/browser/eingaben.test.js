// Eingaben behalten (core.js, eingabenBehalten) im echten Browser; aufgerufen von test_eingaben.py. Nur erfundene Angaben.
const fs = require('fs');
const path = require('path');
const assert = require('assert');
const { chromium } = require('playwright');

const js = fs.readFileSync(path.join(__dirname, '../../core/public/assets/core.js'), 'utf8');
const FORMULAR = (host) => `<form method="post" action="/verwaltung/verbindungen"><input type="hidden" name="aktion" value="mail"><input type="hidden" name="vorher" value="stand-${host}" data-stand><input type="hidden" name="anderes" value="neu-${host}">
<input name="host" value="${host}"><input name="port" value=""><input type="password" name="passwort"><input name="api_key" value="">
<select name="sicherheit"><option value="tls">TLS</option><option value="starttls">STARTTLS</option></select>
<label><input type="checkbox" name="gast" value="1"> Gast</label><textarea name="notiz"></textarea><button>Speichern</button></form>
<form method="post" action="/verwaltung/verbindungen"><input type="hidden" name="aktion" value="sms"><input name="absender" value=""><button>SMS</button></form>`;
const seite = (meldung, host = '') => '<!doctype html><html lang="de"><head><meta charset="utf-8"><script src="/assets/core.js" defer></script></head><body><main>'
  + meldung + FORMULAR(host) + '</main></body></html>';

async function ablauf(browser, antwort) {
  const page = await browser.newPage();
  await page.route('**/*', (route) => {
    const req = route.request();
    if (req.url().endsWith('/assets/core.js')) return route.fulfill({ status: 200, contentType: 'text/javascript', body: js });
    if (req.method() === 'POST') return route.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: antwort });
    return route.fulfill({ status: req.url().includes('/verwaltung/') ? 200 : 404, contentType: 'text/html; charset=utf-8', body: seite('') });
  });
  await page.goto('http://praxis.example.org/verwaltung/verbindungen');
  const f = page.locator('form').first();
  await f.locator('[name=host]').fill('mail.example.org');
  await f.locator('[name=port]').fill('99999');
  await f.locator('[name=passwort]').fill('nur-ein-test');
  await f.locator('[name=api_key]').fill('erfundener-schluessel');
  await f.locator('[name=sicherheit]').selectOption('starttls');
  await f.locator('[name=gast]').check();
  await f.locator('[name=notiz]').fill('Zeile 1\nZeile 2');
  await Promise.all([page.waitForNavigation(), f.locator('button').click()]);
  await page.locator('form').first().waitFor();
  return page;
}

(async () => {
  const browser = await chromium.launch();
  try {
    // Nach einer Fehlermeldung stehen die Eingaben wieder da – ohne Passwort und Schlüssel, das andere Formular bleibt unberührt
    let page = await ablauf(browser, seite('<p class="error" role="alert">Port: 1 bis 65535.</p>', 'zweiter-pc.example.org'));
    let f = page.locator('form').first();
    // data-stand: Zu den alten Eingaben gehört auch die Fassung, die sie gezeigt haben; andere versteckte Felder kommen vom Server
    assert.strictEqual(await f.locator('[name=vorher]').inputValue(), 'stand-');
    assert.strictEqual(await f.locator('[name=anderes]').inputValue(), 'neu-zweiter-pc.example.org');
    assert.strictEqual(await f.locator('[name=host]').inputValue(), 'mail.example.org');
    assert.strictEqual(await f.locator('[name=port]').inputValue(), '99999');
    assert.strictEqual(await f.locator('[name=sicherheit]').inputValue(), 'starttls');
    assert.strictEqual(await f.locator('[name=gast]').isChecked(), true);
    assert.strictEqual(await f.locator('[name=notiz]').inputValue(), 'Zeile 1\nZeile 2');
    assert.strictEqual(await f.locator('[name=passwort]').inputValue(), '');
    assert.strictEqual(await f.locator('[name=api_key]').inputValue(), '');
    assert.strictEqual(await page.locator('form').nth(1).locator('[name=absender]').inputValue(), '');
    assert.strictEqual(await page.evaluate(() => sessionStorage.getItem('praxisherz.eingaben')), null);
    // Nach Erfolg gilt, was der Server liefert
    page = await ablauf(browser, seite('<p class="notice" role="status">Gespeichert.</p>', 'gespeichert.example.org'));
    f = page.locator('form').first();
    assert.strictEqual(await f.locator('[name=host]').inputValue(), 'gespeichert.example.org');
    assert.strictEqual(await f.locator('[name=port]').inputValue(), '');
    // Fehler und Erfolg zugleich (dauerhafte Warnung auf der Seite): nichts eintragen
    page = await ablauf(browser, seite('<p class="error">Versand gestört.</p><p class="notice" role="status">Gespeichert.</p>'));
    assert.strictEqual(await page.locator('form').first().locator('[name=port]').inputValue(), '');
    // Versteckte Fehlermeldung zählt nicht
    page = await ablauf(browser, seite('<p class="error" role="alert" hidden></p>'));
    assert.strictEqual(await page.locator('form').first().locator('[name=port]').inputValue(), '');
    console.log('Eingaben behalten: in Ordnung');
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e); process.exit(1); });
