/* „Arzt fällt aus“ und Telefonliste. Ohne Skript geht alles außer dem Wählen: Jeder Knopf ist auch ein gewöhnliches Formular. */
(function () {
  'use strict';
  function alle(s, in_) { return Array.prototype.slice.call((in_ || document).querySelectorAll(s)); }
  function eins(s, in_) { return (in_ || document).querySelector(s); }
  var PH = window.Praxisherz || {};

  /** Seite zum Eintragen: Der Knopf nennt, wie viele Termine angehakt sind. */
  function zaehlen(form) {
    var knopf = eins('[data-kal-zahl]', form);
    form.addEventListener('change', function (e) {
      if (e.target.name === 'vertretung') alle('[data-praxis]', form).forEach(function (b) { b.hidden = b.getAttribute('data-praxis') !== e.target.value; });
      var n = alle('input[name="ids[]"]:checked', form).length;
      knopf.textContent = n ? n + (n === 1 ? ' Termin' : ' Termine') + ' absagen' : (eins('input[type=checkbox][name=sperren]:not(:checked)', form) ? 'Niemandem absagen' : 'Nur die Zeit sperren');
    });
  }

  /** Nach Ablauf geht „Rückgängig“ nicht mehr: Der Kasten sagt, was gerade geschieht. */
  function ablauf(kasten) {
    setTimeout(function () {
      if (kasten.hasAttribute('data-kal-still')) { kasten.remove(); return; }      // es wartet keine Nachricht: nichts mehr zu sagen
      var f = eins('form', kasten), p = eins('strong', kasten);
      if (f) f.remove();
      if (p && p.parentNode) { while (p.nextSibling && p.nextSibling.nodeType === 3) p.nextSibling.remove(); p.after(' Die Nachrichten gehen jetzt hinaus.'); }
    }, parseInt(kasten.getAttribute('data-kal-rest'), 10) * 1000);
  }

  function telefonliste(karte) {
    var csrf = karte.getAttribute('data-csrf'), laeuft = false;
    function zeile(e) { return e.closest('.kal-tl-z'); }
    function auf(li, an) { var m = eins('[data-kal-mehr]', li); if (m) m.hidden = !an; }
    function fassung(li, f) { li.setAttribute('data-fassung', f); alle('input[name=fassung]', li).forEach(function (x) { x.value = f; }); }
    /** Speichert eine angefangene Notiz, ohne die Seite zu wechseln. */
    function notiz(feld) {
      if (feld.value === feld.defaultValue) return;
      var d = new FormData(feld.form), wert = feld.value;
      d.set('was', 'notiz');
      fetch(feld.form.action, { method: 'POST', credentials: 'same-origin', keepalive: true, redirect: 'manual', body: new URLSearchParams(d) }).then(function () { feld.defaultValue = wert; }).catch(function () { /* der nächste Knopf schickt sie mit */ });
    }

    karte.addEventListener('click', function (e) {
      var a = e.target.closest('[data-kal-auf]');
      if (!a) return;
      e.preventDefault();
      var li = zeile(a); auf(li, eins('[data-kal-mehr]', li).hidden);
    });
    karte.addEventListener('focusout', function (e) { if (e.target.matches('[data-kal-notiz]') && !(e.relatedTarget && e.relatedTarget.closest('.kal-tl-form') === e.target.form)) notiz(e.target); });
    // Zuerst gehört die Zeile dieser Person, dann wird gewählt
    karte.addEventListener('submit', function (e) {
      var knopf = eins('[data-kal-ruf]', e.target);
      if (!knopf || !window.fetch) return;
      e.preventDefault();
      var li = zeile(knopf), trotz = !!eins('input[name=trotzdem]', e.target);
      knopf.disabled = true;
      fetch(karte.getAttribute('data-rufen'), { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Praxisherz-Csrf': csrf }, body: JSON.stringify({ zeile: parseInt(li.getAttribute('data-zeile'), 10), trotzdem: trotz }) })
        .then(function (r) { return r.json().then(function (j) { return { gut: r.ok, j: j }; }); })
        .then(function (a) {
          knopf.disabled = false;
          if (!a.gut) { if (PH.meldung) PH.meldung(a.j.error || 'Gerade nicht möglich.', false, knopf); stand(); return; }
          fassung(li, a.j.fassung);
          alle('.kal-tl-z', karte).forEach(function (x) { x.classList.toggle('ich', x === li); if (x !== li && eins('[data-kal-mehr]', x) && !eins('[data-kal-mehr]', x).contains(document.activeElement)) auf(x, false); });
          auf(li, true);
          var nr = eins('.kal-tl-ruf .kal-nr', li);
          if (knopf.getAttribute('data-kal-ruf') === '1' && nr && PH.anrufen) PH.anrufen(nr.getAttribute('href').replace('tel:', ''), knopf, true);
          stand();
        }).catch(function () { knopf.disabled = false; if (PH.meldung) PH.meldung('Keine Verbindung zum Server.', false, knopf); });
    });

    /** Was die anderen gerade tun: Geändert wird nur die betroffene Zeile, eine angefangene Notiz bleibt. */
    function stand() {
      if (document.hidden || laeuft) return;
      laeuft = true;
      fetch(karte.getAttribute('data-stand'), { credentials: 'same-origin', headers: { 'X-Praxisherz-Hintergrund': '1' } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
        laeuft = false;
        if (!d) return;
        Object.keys(d.bereiche).forEach(function (b) { var n = eins('[data-kal-n="' + b + '"]', karte); if (n) { n.textContent = d.bereiche[b]; if (d.bereiche[b]) n.parentNode.hidden = false; } });
        alle('.kal-tl-z[data-zeile]', karte).forEach(function (li) {
          var z = d.zeilen[li.getAttribute('data-zeile')], text = eins('[data-kal-stand]', li), fertig = li.classList.contains('fertig');
          if (!z || fertig) return;
          if (z.stand !== 'offen') {      // jemand anders hat abgehakt
            if (li.contains(document.activeElement) && eins('[data-kal-notiz]', li) === document.activeElement) return;
            li.classList.add('fertig'); auf(li, false); alle('.kal-tl-ruf form, .kal-tl-ruf .ib', li).forEach(function (x) { x.remove(); });
            text.textContent = { termin: 'Hat einen neuen Termin', erreicht: 'Schon erreicht', kommt: 'Der Termin steht wieder', kommt_nicht: 'Kommt nicht' }[z.stand] || 'Abgeschlossen';
            return;
          }
          if (String(z.fassung) === li.getAttribute('data-fassung')) return;
          fassung(li, z.fassung);
          var form = eins('.kal-tl-ruf form', li), fremd = z.fremd, trotz = eins('input[name=trotzdem]', form), knopf = eins('button', form);
          text.textContent = z.satz;
          knopf.classList.toggle('primary', !fremd && !z.ich); knopf.classList.toggle('secondary', fremd || z.ich);
          li.classList.toggle('fremd', fremd); li.classList.toggle('ich', z.ich);
          if (fremd && !trotz) { var i = document.createElement('input'); i.type = 'hidden'; i.name = 'trotzdem'; i.value = '1'; form.appendChild(i); knopf.setAttribute('data-frage', 'Trotzdem anrufen?'); }
          if (!fremd && trotz) { trotz.remove(); knopf.removeAttribute('data-frage'); }
        });
      }).catch(function () { laeuft = false; });
    }
    setInterval(stand, 5000);
    document.addEventListener('visibilitychange', stand);
  }

  function start() {
    alle('form[data-kal-af]').forEach(zaehlen);
    alle('[data-kal-rest]').forEach(ablauf);
    alle('[data-kal-tl]').forEach(telefonliste);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
