// Praxisherz Forum: nur Zugaben. Ohne dieses Skript geht alles genauso.
'use strict';
(() => {
  // Passende Themen beim Schreiben
  const titel = document.querySelector('[data-aehnlich]');
  const feld = document.querySelector('[data-treffer]');
  if (titel && feld) {
    document.querySelector('[data-ohne-skript]')?.setAttribute('hidden', '');
    const formular = titel.form;
    let uhr = 0;
    let lauf = 0;
    const zeigen = (liste) => {
      const ul = feld.querySelector('ul');
      ul.replaceChildren(...liste.map((t) => {
        const li = document.createElement('li');
        const a = document.createElement('a');
        a.href = location.pathname + '?t=' + Number(t.nr);
        a.target = '_blank';
        a.rel = 'noopener';
        a.textContent = t.titel;
        li.append(a, ' ');
        if (t.geloest) {
          const tag = document.createElement('span');
          tag.className = 'tag gruen';
          tag.textContent = 'gelöst';
          li.append(tag, ' ');
        }
        const n = document.createElement('small');
        n.textContent = t.antworten + (t.antworten === 1 ? ' Antwort' : ' Antworten');
        li.append(n);
        return li;
      }));
      feld.hidden = liste.length === 0;
    };
    titel.addEventListener('input', () => {
      clearTimeout(uhr);
      const nr = ++lauf;
      if (titel.value.trim().length < 3) { zeigen([]); return; }
      uhr = setTimeout(async () => {
        const daten = new URLSearchParams({ aktion: 'aehnlich', csrf: formular.elements.csrf.value, titel: titel.value });
        try {
          const r = await fetch(location.pathname, { method: 'POST', body: daten });
          const liste = r.ok ? await r.json() : [];
          if (nr === lauf) zeigen(liste);
        } catch { /* ohne Netz einfach keine Vorschläge */ }
      }, 300);
    });
  }

  // Doppelt gedrückt ist einmal gesendet
  document.addEventListener('submit', (e) => {
    if (e.target.method !== 'post') return;
    if (e.target.dataset.laeuft) { e.preventDefault(); return; }
    e.target.dataset.laeuft = '1';
    setTimeout(() => { delete e.target.dataset.laeuft; }, 4000);
  });

  // Tasten: / Suche, J und K nächstes und voriges Thema, Strg+Enter senden
  document.addEventListener('keydown', (e) => {
    const ziel = e.target;
    if (e.key === 'Enter' && (e.ctrlKey || e.metaKey) && ziel instanceof HTMLTextAreaElement) {
      e.preventDefault();
      ziel.form.requestSubmit();
      return;
    }
    if (e.ctrlKey || e.metaKey || e.altKey || ziel.closest('input,textarea,select')) return;
    if (e.key === '/') {
      const s = document.getElementById('suche');
      if (s && s.offsetParent) { e.preventDefault(); s.focus(); }
    } else if (e.key === 'j' || e.key === 'k') {
      const alle = [...document.querySelectorAll('.themen a')];
      const da = alle.findIndex((a) => a === document.activeElement || (!alle.includes(document.activeElement) && a.hasAttribute('aria-current')));
      const a = alle[e.key === 'j' ? da + 1 : Math.max(0, da - 1)];
      if (a) a.offsetParent ? a.focus() : a.click();
    }
  });
})();
