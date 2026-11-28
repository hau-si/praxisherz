// Aufgaben (Modul tasks): Messwert und Notiz beim Abhaken, Formularfelder je Intervall (Rückfragen beim Löschen macht core.js über data-loeschen), Team-Tafel frisch halten. Ohne fremde Bibliotheken (CSP: nur eigene Skripte).
(() => {
  'use strict';

  // Druckansicht der Listen
  document.addEventListener('click', (e) => { if (e.target.closest('[data-drucken]')) window.print(); });

  // Feld für Messwert und Notiz auf- und zuklappen (ohne Skript lädt der Link die Seite mit ?offen=<id>)
  document.addEventListener('click', (e) => {
    const auf = e.target.closest('a[data-panel]');
    const zu = e.target.closest('a[data-panel-zu]');
    const feld = document.getElementById((auf && auf.dataset.panel) || (zu && zu.dataset.panelZu) || '');
    if (!feld) return;
    e.preventDefault();
    const zeigen = auf ? feld.hidden : false;
    document.querySelectorAll('.tk-panel').forEach((p) => { p.hidden = true; });
    document.querySelectorAll('a[data-panel]').forEach((a) => a.setAttribute('aria-expanded', 'false'));
    feld.hidden = !zeigen;
    feld.closest('li').classList.toggle('auf', zeigen);
    if (zeigen) { auf.setAttribute('aria-expanded', 'true'); const erstes = feld.querySelector('input[name="wert"], input[name="notiz"]'); if (erstes) erstes.focus(); }
  });
  // Solange ein Feld offen ist, die Team-Tafel nicht auffrischen (sonst ginge die Eingabe verloren): siehe unten.

  // Aufgabe anlegen: Einheit und Sollbereich nur bei „Messwert eintragen“
  document.querySelectorAll('input[data-mess]').forEach((haken) => {
    const felder = haken.form.querySelector('[data-mit-mess]');
    const zeigen = () => { if (felder) felder.hidden = !haken.checked; };
    haken.addEventListener('change', zeigen);
    zeigen();
  });

  // Aufgabe: Felder „alle n Tage“ und Wochentage nur beim passenden Intervall zeigen
  document.querySelectorAll('select[data-intervall]').forEach((wahl) => {
    const zeigen = () => {
      wahl.form.querySelectorAll('[data-nur]').forEach((el) => {
        const an = el.dataset.nur === wahl.value;
        el.hidden = !an;
        el.querySelectorAll('input').forEach((i) => { if (i.type !== 'checkbox') i.disabled = !an; });
      });
    };
    wahl.addEventListener('change', zeigen);
    zeigen();
  });

  // Team-Tafel: regelmäßig neu laden, damit Haken der anderen erscheinen (nicht, während jemand tippt oder der Tab im Hintergrund ist)
  const tafel = document.querySelector('[data-neuladen]');
  if (tafel) {
    const sekunden = Math.max(30, parseInt(tafel.dataset.neuladen, 10) || 60);
    setInterval(() => {
      const a = document.activeElement;
      if (document.hidden || (a && ['INPUT', 'SELECT', 'TEXTAREA'].includes(a.tagName)) || document.querySelector('.tk-panel:not([hidden])')) return;
      // Ohne Neuladen der Seite, mit der Kennung für Hintergrundabfragen: So bleibt die Abmeldung bei Untätigkeit wirksam.
      fetch(window.location.pathname, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Praxisherz-Hintergrund': '1' } })
        .then((r) => (r.ok ? r.text() : null))
        .then((html) => {
          if (!html) return;
          const neu = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-neuladen]');
          if (neu) tafel.replaceChildren(...neu.childNodes);
        })
        .catch(() => { /* nächster Versuch in einer Minute */ });
    }, sekunden * 1000);
  }
})();
