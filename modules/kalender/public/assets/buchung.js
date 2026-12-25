// Kalender: weitere Terminarten online, Frage vor der Buchung und „Patient wählt selbst“. Rechnet nur vor, was der Server ebenso rechnet (BuchungAnsicht); ohne Skript steht dort der gespeicherte Stand.
(function () {
  'use strict';
  function eins(w, von) { return (von || document).querySelector(w); }
  function alle(w, von) { return Array.prototype.slice.call((von || document).querySelectorAll(w)); }

  // ---- Einstellungen: „In den nächsten 4 Wochen sind 46 Zeiten frei: 23 gehen online, 23 bleiben bei Ihnen.“ ----
  alle('[data-kal-onlinezahl]').forEach(function (satz) {
    var form = satz.closest('form'), zahlen = JSON.parse(satz.getAttribute('data-kal-onlinezahl'));
    form.addEventListener('change', function () {
      var tage = form.elements.vorlauf_tage, z = zahlen[tage.value][form.elements.vorlauf_min.value], anteil = eins('[name="homepage_anteil"]:checked', form);
      var wann = 'In ' + tage.options[tage.selectedIndex].text.replace('die ', 'den ').replace(/Monate$/, 'Monaten');
      if (!z.frei) { satz.textContent = wann + ' ist keine Zeit frei.'; return; }
      var n = Math.min(240, anteil ? z.online[anteil.value] : 0), bleibt = z.frei - n;
      satz.textContent = wann + (z.frei === 1 ? ' ist 1 Zeit frei: ' : ' sind ' + z.frei + ' Zeiten frei: ') + n + (n === 1 ? ' geht online, ' : ' gehen online, ') + bleibt + (bleibt === 1 ? ' bleibt bei Ihnen.' : ' bleiben bei Ihnen.');
    });
  });

  // ---- Einstellungen: Frage vor der Buchung, Vorschläge und der Satz, was der Patient sieht ----
  alle('[data-kal-fragesatz]').forEach(function (satz) {
    var form = satz.closest('form');
    function zeigen() {
      var r = eins('[name="richtig"]:checked', form), h = form.elements.hinweis;
      satz.textContent = 'Wer „' + (r && r.value === 'nein' ? 'Ja' : 'Nein') + '“ antippt, sieht: „' + (h.value.trim() || h.placeholder) + '“ und kann diesen Termin nicht online buchen.';
    }
    form.addEventListener('input', zeigen);
    form.addEventListener('change', zeigen);
    form.addEventListener('click', function (e) {
      var b = e.target.closest('[data-kal-vorschlag]');
      if (!b) return;
      var v = JSON.parse(b.getAttribute('data-kal-vorschlag'));
      form.elements.frage.value = v[0]; form.elements.hinweis.value = v[2];
      alle('[name="richtig"]', form).forEach(function (r) { r.checked = r.value === v[1]; });
      zeigen();
    });
  });

  // ---- Termin vergeben: „Patient wählt selbst“ ----
  var knopf = eins('[data-kal-link]');
  if (!knopf) return;
  var ab = eins('[data-kal-ab]'), frei = eins('[data-kal-frei]'), grund = eins('[data-kal-linkgrund]'), wort = eins('span', knopf), kasten = knopf.closest('details'), auskunft = null, selbst = false;
  function zeigen() {
    var n = +ab.options[ab.selectedIndex].getAttribute('data-frei'), d = auskunft, nr = d && d.nummer, g = '';
    frei.textContent = n >= 3 ? 'Dafür sind gerade ' + n + ' Zeiten frei.' : 'In diesem Zeitraum ' + (n < 1 ? 'ist keine Zeit' : n === 1 ? 'ist nur 1 Zeit' : 'sind nur ' + n + ' Zeiten') + ' frei. Bitte vergeben Sie den Termin selbst.';
    if (!d) g = 'Bitte zuerst den Patienten wählen.';
    else if (d.keine) g = 'Der Patient möchte keine SMS.';
    else if (!nr) g = 'Dafür braucht es eine Handynummer.';
    else if (d.link) g = 'Ein Link ist schon unterwegs, gültig bis ' + d.link;
    grund.textContent = g; grund.hidden = !g;
    // Ein neuer Link ersetzt den, der schon unterwegs ist; das Team hat es hier gelesen
    var neu = eins('[data-kal-neulink]');
    if (d && d.link && !neu) { neu = document.createElement('input'); neu.type = 'hidden'; neu.name = 'neu'; neu.value = '1'; neu.setAttribute('form', 'kal-form'); neu.setAttribute('data-kal-neulink', ''); knopf.after(neu); }
    if (neu && !(d && d.link)) neu.remove();
    wort.textContent = d && d.link ? 'Neuen Link schicken' : 'Link schicken';
    knopf.disabled = n < 3 || !d || !!d.keine || !nr;
    var frage = nr && nr.anders ? 'An die andere Nummer senden?' : d && d.fremd && d.fremd.stark ? 'Trotzdem dorthin senden?' : '';
    if (frage) knopf.setAttribute('data-frage', frage); else knopf.removeAttribute('data-frage');
  }
  ab.addEventListener('change', function () { selbst = true; zeigen(); });
  document.addEventListener('kal:patient', function (e) { auskunft = e.detail; zeigen(); });
  // Wird die Nummer getippt, gilt die Auskunft erst wieder, wenn der Kalender geantwortet hat
  alle('[data-kal-handy]').forEach(function (x) { x.addEventListener('input', function () { if (auskunft) knopf.disabled = true; }); });
  // Wunschzeit „in 6 Wochen“: dieselbe oder die nächstspätere Wahl
  function wunsch() {
    var t = eins('[data-kal-wtext]'), m = t && /(\d{1,2})\s*woche/i.exec(t.value);
    if (selbst || !t) return;
    var tage = m ? +m[1] * 7 : 0, i = Array.prototype.findIndex.call(ab.options, function (o) { return +o.value >= tage; });
    ab.selectedIndex = i < 0 ? ab.options.length - 1 : i;
  }
  kasten.addEventListener('toggle', function () { if (kasten.open) { wunsch(); zeigen(); knopf.scrollIntoView({ block: 'nearest' }); } });
  if (location.hash === '#selbst') kasten.open = true;
  zeigen();
})();
