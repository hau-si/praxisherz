// Kalender: Hinweis zum gewählten Patienten unter „Termin vergeben“ (RegelnAnsicht::platz). Die Sätze kommen fertig vom Server.
(function () {
  'use strict';
  document.addEventListener('kal:patient', function (e) {
    var k = document.querySelector('[data-kal-regeln]'), s = e.detail && e.detail.regeln || [];
    if (!k) return;
    k.lastElementChild.textContent = s.join(' '); k.hidden = !s.length;
  });
})();
