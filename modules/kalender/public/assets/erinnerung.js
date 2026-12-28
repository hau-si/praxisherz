// Kalender: Erinnerung, Verschieben und Zähler. Rechnet nur vor, was der Server ebenso rechnet (ErinnerungAnsicht); ohne Skript steht dort der gespeicherte Stand.
(function () {
  'use strict';
  function eins(w, von) { return (von || document).querySelector(w); }
  function alle(w, von) { return Array.prototype.slice.call((von || document).querySelectorAll(w)); }
  var TAGE = ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];
  function zwei(n) { return (n < 10 ? '0' : '') + n; }

  // ---- Einstellungen: „In den nächsten 7 Tagen 14 Termine: …“ ----
  var folge = eins('[data-kal-folge]'), zahlen = null;
  try { zahlen = folge && JSON.parse(folge.getAttribute('data-kal-folge') || 'null'); } catch (e) { zahlen = null; }
  if (zahlen) {
    var form = folge.closest('form');
    form.addEventListener('change', function () {
      var wahl = eins('input[name="tage"]:checked', form), s = { ja: 0, einw: 0, ohne: 0, zeit: 0 };
      alle('input[name="arten[]"]:checked', form).forEach(function (a) {
        var z = wahl && zahlen[a.value] && zahlen[a.value][wahl.value];
        if (z) Object.keys(s).forEach(function (n) { s[n] += z[n]; });
      });
      var nein = s.einw + s.ohne + s.zeit, zahl = s.ja + nein;
      var warum = [s.einw ? s.einw + ' ohne Einwilligung' : '', s.ohne ? s.ohne + ' ohne hinterlegte Handynummer oder E-Mail' : '', s.zeit ? s.zeit + ' zu kurzfristig' : ''].filter(Boolean);
      folge.textContent = zahl === 0 ? 'In den nächsten 7 Tagen ist noch kein solcher Termin vergeben.'
        : 'In den nächsten 7 Tagen ' + zahl + (zahl === 1 ? ' Termin: ' : ' Termine: ') + s.ja + (s.ja === 1 ? ' Patient wird' : ' Patienten werden') + ' erinnert' + (nein ? ', ' + nein + ' nicht (' + warum.join(', ') + ')' : '') + '.';
    });
  }

  // ---- Einstellungen: „Ein Termin am Montag um 11:00 Uhr lässt sich bis 10:00 Uhr verschieben. …“ ----
  function wann(minuten) {
    var m = 660 - minuten, tage = Math.floor(m / 1440), r = m - tage * 1440, uhr = zwei(Math.floor(r / 60)) + ':' + zwei(r % 60) + ' Uhr';
    return tage === 0 ? uhr : (tage > -7 ? TAGE[tage + 7] : -tage + ' Tage vorher') + ' ' + uhr;
  }
  alle('[data-kal-frist]').forEach(function (satz) {
    var f = satz.closest('form');
    f.addEventListener('input', function () {
      var darf = eins('input[name="verschieben"]', f), bis = eins('[data-kal-bis]', f), warn = eins('[data-kal-warnen]', f);
      var b = bis ? parseInt(bis.value, 10) : 0, w = parseInt(warn.value, 10);
      if ((bis && !(b >= 0 && b <= +bis.max)) || !(w >= 0 && w <= +warn.max)) return;
      satz.textContent = (darf && darf.checked ? 'Ein Termin am Montag um 11:00 Uhr lässt sich bis ' + wann(b) + ' verschieben.' : 'Ein Termin am Montag um 11:00 Uhr lässt sich absagen, aber nicht verschieben.') +
        ' ' + (w ? 'Ab ' + wann(w * 60) + ' kommt vorher die Warnung.' : 'Eine Warnung kommt nie.');
    });
  });

  // ---- Termin vergeben: „Darf automatisch angerufen werden“, nur bei Patienten ohne SMS und E-Mail ----
  var anruf = eins('[data-kal-anruf]');
  if (anruf) document.addEventListener('kal:patient', function (e) {
    var a = e.detail && e.detail.anruf || '', haken = eins('input', anruf);
    eins('label', anruf).hidden = haken.disabled = a !== 'frage'; if (a !== 'frage') haken.checked = false;
    eins('p', anruf).hidden = a !== 'ja'; anruf.hidden = !a;
  });

  // ---- Termin vergeben: „Darf an Termine erinnert werden“ oder „Wird am Mo 04.01. erinnert.“, dazu der Zähler ----
  var darf = eins('[data-kal-darf]'), zaehler = eins('[data-kal-zaehler]'), stand = '', beginn = 0;
  if (!darf && !zaehler) return;
  /** Zeitpunkt der frühesten Erinnerung, die noch kommt (24 Stunden nach dem Vergeben und später); null = keine */
  function erinnert() {
    if (!beginn) return null;
    var o = null, tag = new Date(beginn * 1000);
    JSON.parse(darf.getAttribute('data-kal-darf')).forEach(function (stufe) {
      var z = new Date(tag.getFullYear(), tag.getMonth(), tag.getDate() - stufe, +darf.getAttribute('data-uhr'));
      if (z.getTime() >= Date.now() + 864e5 && (!o || z < o)) o = z;
    });
    return o;
  }
  function zeigen() {
    if (!darf) return;
    var label = eins('label', darf), haken = eins('input', darf), satz = eins('p', darf), z = erinnert(), frage = stand === 'frage';
    var text = { ja: !beginn ? '' : z ? 'Wird am ' + TAGE[(z.getDay() + 6) % 7].slice(0, 2) + ' ' + zwei(z.getDate()) + '.' + zwei(z.getMonth() + 1) + '. erinnert.' : 'Für eine Erinnerung ist der Termin zu kurzfristig.', nein: 'Möchte keine Erinnerungen.',
      ohne: 'Keine Erinnerung: keine hinterlegte Handynummer oder E-Mail.', gemeldet: 'Hat Erinnerungen zugestimmt.' }[stand] || '';
    label.hidden = !frage; haken.disabled = !frage; if (!frage) haken.checked = false;
    satz.textContent = text; satz.hidden = !text;
    darf.hidden = !frage && !text;
  }
  document.addEventListener('kal:zeit', function (e) { beginn = e.detail && e.detail.beginn || 0; zeigen(); });
  document.addEventListener('kal:patient', function (e) {
    var d = e.detail || {};
    stand = d.erinnern || '';
    if (zaehler) { zaehler.textContent = d.zaehler || ''; zaehler.hidden = !d.zaehler; }
    zeigen();
  });
})();
