// Tasks: Rückfragen, Formularfelder je Intervall, Team-Tafel frisch halten. Ohne fremde Bibliotheken (CSP: nur eigene Skripte).
(() => {
  'use strict';

  // Rückfragen vor dem Löschen
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-frage]');
    if (b && !window.confirm(b.dataset.frage)) e.preventDefault();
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
      if (document.hidden || (a && ['INPUT', 'SELECT', 'TEXTAREA'].includes(a.tagName))) return;
      window.location.replace(window.location.pathname);
    }, sekunden * 1000);
  }
})();
