// Wege zu Einstellungen (core.js, Praxisherz.verlinken) im echten Browser; aufgerufen von test_wege.py. Nur erfundene Angaben.
// Hier hing der Tab: Ein Weg ohne Link (kein Recht oder die Seite selbst) in einer später erscheinenden Meldung wurde ohne Ende neu bearbeitet.
const fs = require('fs');
const path = require('path');
const assert = require('assert');
const { chromium } = require('playwright');

const js = fs.readFileSync(path.join(__dirname, '../../core/public/assets/core.js'), 'utf8');
const SMS = 'Einrichtung → Verbindungen → SMS', VERB = 'Einrichtung → Verbindungen', TEL = 'Einrichtung → Arbeitsplätze → Bereich und Telefon';
const seite = (wege) => '<!doctype html><html lang="de"><head><meta charset="utf-8"><script src="/assets/core.js" defer></script></head><body>'
  + '<script type="application/json" id="ph-wege">' + JSON.stringify(wege) + '</script><main><p id="da">Schon da (' + SMS + ').</p><button id="k">Anrufen</button></main></body></html>';

async function oeffnen(browser, wege, adresse) {
  const page = await browser.newPage();
  page.setDefaultTimeout(8000);
  await page.route('**/*', (route) => route.request().url().endsWith('/assets/core.js')
    ? route.fulfill({ status: 200, contentType: 'text/javascript', body: js })
    : route.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: seite(wege) }));
  await page.goto('http://praxis.example.org' + adresse);
  return page;
}
/** Hängt die Seite, kommt nie eine Antwort: dann scheitert der Test nach 8 Sekunden statt ohne Ende zu warten. */
const frist = (p, was) => Promise.race([p, new Promise((_, nein) => setTimeout(() => nein(new Error('Seite hängt: ' + was)), 8000))]);

async function meldung(page, text, was) {
  await frist(page.evaluate((t) => { window.Praxisherz.meldung(t, false, document.getElementById('k')); }, text), was);
  await page.waitForTimeout(200);
  return frist(page.evaluate(() => { const l = [...document.querySelectorAll('.error, [role=alert]')].filter((e) => e.id !== 'da').pop(); return { html: l.innerHTML, text: l.textContent }; }), was);
}

(async () => {
  const browser = await chromium.launch();
  let fehler = null;
  try {
    // ohne Recht: kein Link, einmal „Bitte den Admin fragen“
    let page = await oeffnen(browser, { [TEL]: '', [SMS]: '', [VERB]: '' }, '/');
    let m = await meldung(page, 'SMS ist noch nicht eingerichtet (' + SMS + ').', 'ohne Recht');
    assert.ok(!m.html.includes('<a') && m.text.split('Bitte den Admin fragen').length === 2, m.html);
    m = await meldung(page, 'Diesem PC ist noch kein Telefon zugeordnet (' + TEL + ').', 'Telefon ohne Recht');
    assert.ok(m.text.includes(TEL), m.text);
    // Ziel ist die offene Seite: Text bleibt stehen
    page = await oeffnen(browser, { [SMS]: '/verwaltung/verbindungen?v=sms', [VERB]: '/verwaltung/verbindungen' }, '/verwaltung/verbindungen?v=sms');
    m = await meldung(page, 'SMS ist noch nicht eingerichtet (' + SMS + ').', 'Ziel ist die Seite selbst');
    assert.ok(!m.html.includes('<a') && !m.text.includes('Admin') && m.text.includes(SMS), m.html);
    // gemischt: hinter einem Weg ohne Link werden weitere noch zum Link, auch der längere vor dem kürzeren
    m = await meldung(page, 'Erst ' + SMS + ', dann ' + VERB + ' und noch einmal ' + VERB + '.', 'gemischt');
    assert.strictEqual(m.html.split('href="/verwaltung/verbindungen"').length, 3, m.html);
    // mit Recht: Link in schon vorhandenem und in späterem Text, auch in Flex-Zeilen
    page = await oeffnen(browser, { [SMS]: '/verwaltung/verbindungen?v=sms', [VERB]: '/verwaltung/verbindungen' }, '/');
    assert.strictEqual(await page.locator('#da a.ziel').getAttribute('href'), '/verwaltung/verbindungen?v=sms');
    m = await meldung(page, 'SMS fehlt (' + SMS + ').', 'mit Recht');
    assert.ok(m.html.includes('href="/verwaltung/verbindungen?v=sms"'), m.html);
    await frist(page.evaluate((t) => { const p = document.createElement('p'); p.id = 'flex'; p.setAttribute('style', 'display:flex'); p.textContent = t; document.querySelector('main').append(p); }, 'Haken (' + SMS + ')'), 'Flex');
    await page.waitForTimeout(200);
    assert.strictEqual(await page.locator('#flex > *').count(), 1);
    assert.strictEqual(await page.locator('#flex a.ziel').count(), 1);
    console.log('Wege zu Einstellungen: in Ordnung');
  } catch (e) { fehler = e; }
  if (fehler) { console.error(fehler); process.exit(1); }   // ein hängender Tab ließe sich nicht mehr sauber schließen
  await browser.close();
})();
