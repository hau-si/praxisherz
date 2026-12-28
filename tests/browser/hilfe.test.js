// Hilfetexte (Sprechblase in core.js) im echten Browser; aufgerufen von test_hilfe.py: nie abgeschnitten, auch nicht am Rand, in Kästen mit
// verstecktem Rand oder am Handy.
const fs = require('fs');
const path = require('path');
const assert = require('assert');
const { chromium } = require('playwright');
const wurzel = path.join(__dirname, '../..');
const lies = (p) => fs.readFileSync(path.join(wurzel, p), 'utf8');
const LANG = 'Diese Erklärung ist länger und erläutert, was der Haken bewirkt. '.repeat(9);
const arten = (n) => `<button type="button" class="hilfe-knopf" id="k${n}" aria-expanded="false" data-hilfe="${LANG}">?</button><span class="hilfe" id="h${n}" tabindex="0" data-tip="${LANG}">?</span><button type="button" class="tip" id="t${n}">i<span class="tip-box"><span>${LANG}</span></span></button>`;
const seite = (skript, stil) => `<!doctype html><html lang="de"><head><meta charset="utf-8"><style>${stil}
.eng{overflow:hidden;width:120px;height:60px;border:1px solid #999}.rechts{display:flex;justify-content:flex-end}.tief{margin-top:1200px}</style></head>
<body><main><div class="eng">${arten(1)}</div><div class="rechts">${arten(2)}</div><div class="tief eng">${arten(3)}</div></main><script>${skript}</script></body></html>`;
(async () => {
  assert.ok(lies('core/public/assets/core.js').includes(lies('modules/kasse/public/assets/tipfit.js').replace("'use strict';\n\n", '')), 'Block in core.js und tipfit.js gleich');
  const browser = await chromium.launch();
  try {
    for (const [skript, stil] of [['core/public/assets/core.js', 'core/public/assets/core.css'], ['modules/kasse/public/assets/tipfit.js', 'modules/kasse/public/assets/style.css']]) {
      for (const [w, h] of [[1280, 800], [390, 700]]) {
        const page = await browser.newPage({ viewport: { width: w, height: h } });
        await page.setContent(seite(lies(skript).replace(/<\/script/g, '<\\/script'), lies(stil)));
        for (const id of ['k1', 'h1', 't1', 'k2', 'h2', 't2', 'k3', 'h3', 't3']) {
          await page.locator('#' + id).evaluate((k) => { k.scrollIntoView({ block: 'end' }); k.click(); });
          const r = await page.evaluate(() => {
            const b = document.querySelector('.ph-blase'); if (!b) return null;
            const q = b.getBoundingClientRect(); const oben = document.elementFromPoint(q.left + q.width / 2, q.top + q.height / 2);
            return { links: q.left, rechts: q.right, oben: q.top, unten: q.bottom, sichtbar: !!oben && b.contains(oben), ganz: b.scrollHeight <= b.clientHeight + 1 || getComputedStyle(b).overflowY === 'auto' };
          });
          assert.ok(r, id + ': Hilfe offen');
          assert.ok(r.links >= 0 && r.rechts <= w && r.oben >= 0 && r.unten <= h && r.sichtbar && r.ganz, `${skript} ${w} ${id} ${JSON.stringify(r)}`);
          assert.strictEqual(await page.locator('.ph-blase').count(), 1);
          await page.keyboard.press('Escape');
          assert.strictEqual(await page.locator('.ph-blase').count(), 0);
        }
        await page.locator('#h2').scrollIntoViewIfNeeded(); await page.locator('#h2').hover();
        await page.locator('.ph-blase').waitFor(); await page.mouse.move(5, h - 5); await page.locator('.ph-blase').waitFor({ state: 'detached' });
        await page.close();
      }
    }
    // Hilfeseiten: Ein Link auf einen Weg klappt ihn auf; gedruckt wird der offene Weg, ohne Wahl alle.
    const page = await browser.newPage();
    await page.setContent(`<!doctype html><html lang="de"><body><main><a id="l" href="#weg-b">Weg B</a><details class="hilfe-weg" id="weg-a"><summary>A</summary>a</details><details class="hilfe-weg" id="weg-b"><summary>B</summary>b</details></main><script>${lies('core/public/assets/core.js').replace(/<\/script/g, '<\\/script')}</script></body></html>`);
    const offen = () => page.evaluate(() => Array.from(document.querySelectorAll('.hilfe-weg[open]')).map((d) => d.id).join());
    const melde = (art) => page.evaluate((a) => { window.dispatchEvent(new Event(a)); }, art);
    await melde('beforeprint'); assert.strictEqual(await offen(), 'weg-a,weg-b', 'ohne Wahl werden alle Wege gedruckt');
    await melde('afterprint'); assert.strictEqual(await offen(), '', 'nach dem Drucken wieder zu');
    await page.locator('#l').click(); await page.locator('#weg-b[open]').waitFor();
    await melde('beforeprint'); assert.strictEqual(await offen(), 'weg-b', 'nur der gewählte Weg wird gedruckt');
    await melde('afterprint'); assert.strictEqual(await offen(), 'weg-b', 'der gewählte Weg bleibt offen');
    await page.close();
    console.log('Hilfetexte: alles in Ordnung');
  } finally { await browser.close(); }
})().catch((e) => { console.error(e); process.exit(1); });
