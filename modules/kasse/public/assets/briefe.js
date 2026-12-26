'use strict';
// Briefe zur Bestätigung (seiten/briefe.php): ausgewählte nacheinander verschicken, einzelne verwerfen. Der Server lässt jeden Brief nur einmal hinaus.
(() => {
  const senden = document.getElementById('bf-senden');
  if (!senden) return;
  const alle = document.getElementById('bf-alle');
  const base = document.body.dataset.base || '/', csrf = (document.querySelector('meta[name="praxisherz-csrf"]') || {}).content || '';
  const zeilen = () => [...document.querySelectorAll('li[data-brief]:not(.fertig)')];
  const haken = z => z.querySelector('input[type=checkbox]');
  let laeuft = false;
  const api = async (action, id) => {
    const r = await fetch(base + 'api.php', {method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: {'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf}, body: JSON.stringify({action, invoice_id: id})});
    const j = await r.json().catch(() => null);
    if (!j) throw new Error('Nicht bestätigt. Vielleicht sind Sie nicht mehr angemeldet. Bitte die Seite neu laden.');
    if (!r.ok || j.error) throw new Error(String(j.error || 'Das hat nicht geklappt.').replace(/\s*\(HTTP \d{3}\)/g, ''));
    return j;
  };
  const stand = (z, text, art) => { const s = z.querySelector('.ks-brief-stand'); s.textContent = text; s.className = 'ks-brief-stand' + (art ? ' ' + art : ''); };
  const fertig = (z, text) => { z.classList.add('fertig'); haken(z).checked = false; haken(z).disabled = true; z.querySelector('[data-verwerfen]').hidden = true; stand(z, text, 'ok'); };
  const zeigen = () => {
    const da = zeilen(), n = da.filter(z => haken(z).checked).length;
    senden.disabled = laeuft || n === 0;
    senden.querySelector('span').textContent = laeuft ? 'Wird verschickt …' : n === 0 ? 'Keiner ausgewählt' : n === 1 ? '1 Brief verschicken' : n + ' Briefe verschicken';
    senden.closest('p').hidden = da.length === 0;
    if (alle) { alle.checked = da.length > 0 && n === da.length; alle.indeterminate = n > 0 && n < da.length; alle.disabled = laeuft || da.length === 0; }
    document.querySelectorAll('[data-verwerfen]').forEach(b => { b.disabled = laeuft; });
  };
  document.addEventListener('change', e => {
    if (e.target === alle) zeilen().forEach(z => { haken(z).checked = alle.checked; });
    zeigen();
  });
  senden.addEventListener('click', async () => {
    if (laeuft) return;
    const wahl = zeilen().filter(z => haken(z).checked);
    if (!wahl.length) return;
    laeuft = true; senden.setAttribute('aria-busy', 'true'); wahl.forEach(z => { haken(z).disabled = true; }); zeigen();
    for (const z of wahl) {
      stand(z, 'Wird verschickt …');
      try { fertig(z, (await api('brief_senden', z.dataset.brief)).message); } catch (e) { haken(z).disabled = false; haken(z).checked = false; stand(z, 'Nicht verschickt: ' + e.message, 'err'); }
    }
    laeuft = false; senden.removeAttribute('aria-busy'); zeigen();
  });
  document.addEventListener('click', async e => {
    const v = e.target.closest('a[target="bf-vorschau"]');
    if (v && !document.querySelector('.ks-briefe-vorschau').offsetWidth) { v.target = '_blank'; return; }   // schmaler Bildschirm: Vorschau in neuem Fenster
    const b = e.target.closest('[data-verwerfen]');
    if (!b || laeuft) return;
    const z = b.closest('li');
    if (!(await window.ksRueckfrage(z, {titel: 'Brief verwerfen?', ja: 'Ja, verwerfen', rot: true, zeilen: [['Rechnung', z.dataset.nummer], ['Folge', 'Der Brief geht nicht in die Post. Die Rechnung bleibt offen.']]}))) return;
    b.disabled = true;
    try { fertig(z, (await api('brief_verwerfen', z.dataset.brief)).message); } catch (f) { stand(z, f.message, 'err'); }
    zeigen();
  });
  zeigen();
})();
