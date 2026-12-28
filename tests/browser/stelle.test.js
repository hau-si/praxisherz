// Zurück an dieselbe Stelle (core.js, stelleHalten) im echten Browser; aufgerufen von test_stelle.py. Nur erfundene Angaben.
const fs = require('fs');
const path = require('path');
const assert = require('assert');
const { chromium } = require('playwright');

const js = fs.readFileSync(path.join(__dirname, '../../core/public/assets/core.js'), 'utf8');
const css = fs.readFileSync(path.join(__dirname, '../../core/public/assets/core.css'), 'utf8');
const karte = (n) => `<section class="card"><h2>Telefon ${n}</h2><p style="height:260px">Text</p><form method="post"><input type="hidden" name="aktion" value="zeigen"><input type="hidden" name="nummer" value="${n}">
<input name="name" value=""><button>Zugang ${n}</button></form></section>`;
const seite = (meldung, nummern) => '<!doctype html><html lang="de"><head><meta charset="utf-8"><link rel="stylesheet" href="/assets/core.css"><script src="/assets/core.js" defer></script></head><body><main>'
  + meldung + (nummern || [201, 202, 203, 204, 205, 206, 207, 208]).map(karte).join('') + '</main></body></html>';
const BESTAETIGEN = '<!doctype html><html lang="de"><head><meta charset="utf-8"><script src="/assets/core.js" defer></script></head><body><main><form method="post" action="/bestaetigen"><input type="password" name="password"><button>Bestätigen</button></form></main></body></html>';
const OK = '<p class="notice" role="status">Gespeichert.</p>';

(async () => {
  const browser = await chromium.launch();
  try {
    for (const breite of [1280, 390]) {
      const neu = async (antwort, anfang) => {
        const page = await browser.newPage({ viewport: { width: breite, height: 800 } });
        let ok = false;
        await page.route('**/*', (route) => {
          const req = route.request(); const u = new URL(req.url());
          const html = (body) => route.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: body });
          if (u.pathname.endsWith('core.js')) return route.fulfill({ status: 200, contentType: 'text/javascript', body: js });
          if (u.pathname.endsWith('core.css')) return route.fulfill({ status: 200, contentType: 'text/css', body: css });
          if (u.pathname === '/bestaetigen') { if (req.method() === 'POST') { ok = true; return html('<!doctype html><script>location.replace("/telefon/einstellungen?b=telefone")</script>'); } return html(BESTAETIGEN); }
          if (req.method() === 'POST') return antwort === 'bestaetigen' && !ok ? html('<!doctype html><script>location.replace("/bestaetigen?weiter=x")</script>') : html(antwort);
          return u.pathname === '/telefon/einstellungen' ? html(anfang || seite('')) : route.fulfill({ status: 404, body: '' });
        });
        await page.goto('http://praxis.example.org/telefon/einstellungen?b=telefone');
        const knopf = page.getByRole('button', { name: 'Zugang 206' });
        await page.locator('form').nth(5).locator('[name=name]').fill('Labor');
        await knopf.evaluate((k) => window.scrollTo(0, k.getBoundingClientRect().top + window.scrollY - 300));
        const vorher = await knopf.evaluate((k) => k.getBoundingClientRect().top);
        await Promise.all([page.waitForNavigation(), knopf.click()]);
        return { page, knopf, vorher };
      };
      const lage = async (knopf) => { await knopf.waitFor(); await knopf.page().waitForTimeout(400); return knopf.evaluate((k) => k.getBoundingClientRect().top); };
      const imBild = (l) => l.evaluate((m) => { const r = m.getBoundingClientRect(); return r.top >= 0 && r.bottom <= window.innerHeight; });

      // Erfolg und Fehler: derselbe Knopf an derselben Stelle, die Meldung in seiner Karte und im Bild
      for (const meldung of [OK, '<p class="error" role="alert">Name fehlt.</p>']) {
        const { page, knopf, vorher } = await neu(seite(meldung));
        assert.ok(Math.abs(await lage(knopf) - vorher) < 3, 'Stelle gehalten, Breite ' + breite);
        const m = page.locator('p.nahe');
        assert.ok(await imBild(m), 'Meldung im Bild');
        assert.match(await m.evaluate((x) => x.closest('section').textContent), /Telefon 206/);
        await page.close();
      }
      // Eintrag gelöscht: Seite bleibt stehen, die Meldung ist sichtbar
      {
        const { page } = await neu(seite('<p class="notice" role="status">Gelöscht.</p>', [201, 202, 203, 204, 205, 207, 208]));
        await page.waitForTimeout(400);
        assert.ok(await page.evaluate(() => window.scrollY) > 900, 'nicht nach oben gesprungen');
        assert.ok(await imBild(page.getByText('Gelöscht.')));
        await page.close();
      }
      // Eintrag wandert beim Abhaken in einen zugeklappten Abschnitt (Einrichtung → „Erledigt“): nicht hinterherspringen, der Abschnitt bleibt zu
      {
        const teile = (offen, fertig) => seite('', []).replace('</main>', '<div id="noetig" data-wandert>' + offen.map(karte).join('') + '</div><details id="erledigt" data-wandert><summary>Erledigt</summary>' + fertig.map(karte).join('') + '</details></main>');
        const { page } = await neu(teile([201, 202, 203, 204, 205, 207, 208], [206]).replace('<main>', '<main>' + OK), teile([201, 202, 203, 204, 205, 206, 207, 208], []));
        await page.waitForTimeout(400);
        assert.strictEqual(await page.locator('#erledigt').evaluate((d) => d.open), false);
        const y = await page.evaluate(() => window.scrollY);
        assert.ok(y > 900 && await page.locator('#noetig').evaluate((d) => d.getBoundingClientRect().bottom) > 300, 'bei den offenen Punkten geblieben: ' + y);
        assert.ok(await imBild(page.getByText('Gespeichert.')));
        await page.close();
      }
      // Dazwischen Passwort verlangt: danach zurück zum selben Knopf, Eingaben sind noch da, ein Satz sagt, wie es weitergeht
      {
        const { page, knopf, vorher } = await neu('bestaetigen');
        await page.waitForURL('**/bestaetigen?**');
        await page.getByRole('button', { name: 'Bestätigen' }).click();
        await page.waitForURL('**/telefon/**');
        assert.ok(Math.abs(await lage(knopf) - vorher) < 3, 'nach dem Passwort wieder am Knopf');
        assert.ok(await imBild(page.getByText('Bestätigt. Bitte noch einmal auf „Zugang 206“ klicken.')));
        assert.strictEqual(await page.locator('form').nth(5).locator('[name=name]').inputValue(), 'Labor');
        assert.strictEqual(await page.evaluate(() => sessionStorage.getItem('praxisherz.stelle')), null);
        await page.close();
      }
    }
    console.log('Stelle halten: alles in Ordnung');
  } finally { await browser.close(); }
})().catch((e) => { console.error(e); process.exit(1); });
