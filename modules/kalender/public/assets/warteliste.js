// Warteliste: Blasen filtern die Tabelle im Browser; die Wahl bleibt nach einem Klick auf eine Zeit stehen. Ohne SMS nimmt die gewählte Zeit den Patienten mit zu „Termin vergeben“.
(function () {
  'use strict';
  var tab = document.getElementById('kal-wl'), blasen = [].slice.call(document.querySelectorAll('[data-kal-wl]')), KEY = 'kal-wl';
  if (!tab) return;
  function zeigen(was) {
    if (!blasen.some(function (b) { return b.getAttribute('data-kal-wl') === was; })) was = '';
    blasen.forEach(function (b) { var an = b.getAttribute('data-kal-wl') === was; b.classList.toggle('on', an); b.setAttribute('aria-pressed', an ? 'true' : 'false'); });
    [].forEach.call(tab.rows, function (z) { z.hidden = was !== '' && z.getAttribute('data-kal-was').split(' ').indexOf(was) < 0; });
    return was;
  }
  function waehlen(was) { was = zeigen(was); try { sessionStorage.setItem(KEY, was); } catch (e) { /* ohne Speicher */ } }
  // Suche und Blase gelten nie zugleich: Wer einen Namen sucht, will wissen, ob der Patient überhaupt wartet (core.js filtert, data-filtert)
  var feld = document.querySelector('.kal-wl input[type=search]'), sucht = function () { return !!feld && feld.value.trim() !== ''; };
  blasen.forEach(function (b) { b.addEventListener('click', function () { if (sucht()) { feld.value = ''; feld.dispatchEvent(new Event('input')); } waehlen(b.getAttribute('data-kal-wl')); }); });
  if (feld) feld.addEventListener('input', function () { if (sucht()) waehlen(''); });
  var vorher = ''; try { vorher = sessionStorage.getItem(KEY) || ''; } catch (e) { /* ohne Speicher */ }
  zeigen(sucht() ? '' : vorher);
  tab.addEventListener('click', function (e) {
    var k = e.target.closest('a, button'), p = k && k.closest('[data-kal-wl-patient]');
    if (!p || !window.Praxisherz || !Praxisherz.patient) return;
    var d = JSON.parse(p.getAttribute('data-kal-wl-patient'));
    Praxisherz.patient[d.geburtsdatum ? 'oeffnen' : 'waehlen'](d);
  }, true);
})();
