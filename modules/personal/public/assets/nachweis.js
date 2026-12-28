// Arbeitszeitnachweis: Knopf „Drucken“ (die Seite erlaubt keine eingebetteten Skripte).
document.addEventListener('click', function (e) {
  if (e.target instanceof Element && e.target.closest('[data-nw-drucken]')) window.print();
});
