// Personal (Modul personal): kleine Helfer im Browser. Ohne Skript bleiben alle Formulare benutzbar (dann sind alle Felder sichtbar).
(() => {
  'use strict';

  // Team: Liste nach Namen filtern (nur im Browser)
  const suche = document.querySelector('[data-pe-suche]');
  if (suche) {
    suche.addEventListener('input', () => {
      const q = suche.value.trim().toLowerCase();
      document.querySelectorAll('.vg-zeile[data-name]').forEach((z) => { z.hidden = q !== '' && !z.dataset.name.toLowerCase().includes(q); });
    });
  }

  // Vertrag: nur die Felder zeigen, die zur Wahl passen (Gehalt nach Tarif | eigenes Gehalt; Sonderzahlung als Betrag)
  const koppeln = (wahl, merkmal) => {
    document.querySelectorAll('select[' + wahl + ']').forEach((sel) => {
      const form = sel.closest('form') || document;
      const zeigen = () => form.querySelectorAll('[' + merkmal + ']').forEach((f) => {
        const an = f.getAttribute(merkmal).split(' ').includes(sel.value);
        f.hidden = !an;
        f.querySelectorAll('input, select, textarea').forEach((x) => { x.disabled = !an; });
      });
      sel.addEventListener('change', zeigen);
      zeigen();
    });
  };
  koppeln('data-pe-modus', 'data-pe-nur');
  koppeln('data-pe-sonder', 'data-pe-nur-sonder');

  // Tarif: alle Beträge der Tabelle um einen Prozentsatz erhöhen (auf volle Cent gerundet; gespeichert erst mit „Speichern“)
  const zahl = (s) => { const n = parseFloat(String(s).replace(/\./g, '').replace(',', '.')); return Number.isFinite(n) ? n : null; };
  document.addEventListener('click', (e) => {
    const knopf = e.target.closest('[data-pe-erhoehen]');
    if (!knopf) return;
    const form = knopf.closest('form');
    const p = zahl((form.querySelector('[data-pe-prozent]') || {}).value || '');
    if (p === null || p <= -50 || p > 50) return;
    form.querySelectorAll('[data-pe-betrag]').forEach((f) => {
      const n = zahl(f.value);
      if (n !== null && n > 0) f.value = (Math.round(n * (100 + p)) / 100).toFixed(2).replace('.', ',');
    });
  });

  // Akte: PDF roh hochladen (Klick, Tastatur oder Hineinziehen); danach die Seite mit Meldung neu laden
  document.querySelectorAll('[data-hochladen]').forEach((feld) => {
    const wahl = feld.querySelector('input[type="file"]');
    const stand = feld.querySelector('.pe-ablage-stand');
    const csrf = (document.querySelector('meta[name="kienzle-csrf"]') || {}).content || '';
    const sagen = (text, fehler) => { stand.hidden = false; stand.textContent = text; stand.classList.toggle('fehler', !!fehler); };
    const senden = (datei) => {
      if (!datei) return;
      if (datei.size > 7 * 1024 * 1024) { sagen('Die Datei ist zu groß (höchstens 7 MB).', true); return; }
      sagen('„' + datei.name + '“ wird hochgeladen …');
      fetch(feld.dataset.hochladen, { method: 'POST', credentials: 'same-origin', body: datei,
        headers: { 'Content-Type': 'application/octet-stream', 'X-Kienzle-Csrf': csrf, 'X-Personal-Datei': encodeURIComponent(datei.name),
          'X-Personal-Kategorie': (document.getElementById('pe-kategorie') || {}).value || '' } })
        .then((r) => r.json().catch(() => ({ error: 'Hochladen nicht möglich.' })).then((d) => ({ ok: r.ok, d })))
        .then(({ ok, d }) => {
          if (!ok || d.error) { sagen(d.error || 'Hochladen nicht möglich.', true); return; }
          window.location.href = feld.dataset.weiter + (feld.dataset.weiter.includes('?') ? '&' : '?') + 'ok=dok';
        })
        .catch(() => sagen('Hochladen nicht möglich. Bitte die Verbindung prüfen.', true));
    };
    feld.addEventListener('click', (e) => { if (e.target !== wahl) wahl.click(); });
    feld.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); wahl.click(); } });
    wahl.addEventListener('change', () => senden(wahl.files[0]));
    ['dragenter', 'dragover'].forEach((n) => feld.addEventListener(n, (e) => { e.preventDefault(); feld.classList.add('ziel'); }));
    ['dragleave', 'drop'].forEach((n) => feld.addEventListener(n, (e) => { e.preventDefault(); feld.classList.remove('ziel'); }));
    feld.addEventListener('drop', (e) => senden(e.dataTransfer.files[0]));
  });

  // Zeiterfassung: Uhr der Stempelkarte läuft im Browser weiter
  const uhren = document.querySelectorAll('[data-pe-uhr]');
  if (uhren.length) {
    const zwei = (n) => String(n).padStart(2, '0');
    const ticken = () => { const d = new Date(); uhren.forEach((u) => { u.textContent = zwei(d.getHours()) + ':' + zwei(d.getMinutes()); }); };
    ticken();
    setInterval(ticken, 5000);
  }

  // Terminal: Das Feld für den Chip behält den Zeiger; die letzte Meldung verschwindet nach kurzer Zeit (der Nächste soll sie nicht für seine halten)
  const chip = document.querySelector('[data-pe-chip]');
  if (chip) {
    chip.focus();
    document.addEventListener('click', (e) => { if (!e.target.closest('a, button, input, summary')) chip.focus(); });
    window.addEventListener('focus', () => chip.focus());
    const meldung = document.querySelector('[data-pe-chip-meldung]');
    if (meldung && meldung.textContent.trim() !== '') setTimeout(() => { meldung.textContent = ''; }, 8000);
  }
})();
