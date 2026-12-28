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
  // Rechte Spalte höher als das Fenster (aufgeklappt, viele Hinweise): Sie haftet dann mit ihrem unteren Rand, sonst wäre „Link schicken“ erst ganz am Ende der Seite zu sehen
  var spalte = eins('.kal-rechts');
  if (spalte && window.ResizeObserver) {
    var haften = function () { spalte.style.top = spalte.offsetHeight + 24 > window.innerHeight ? window.innerHeight - spalte.offsetHeight - 12 + 'px' : ''; };
    new ResizeObserver(haften).observe(spalte); window.addEventListener('resize', haften);
  }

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

/* Kalender: Telefontermin (Nummer für den Anruf, „Anrufen“) und mehrere Termine. Läuft vor kalender.js und hört auf dessen Ereignisse kal:zeit und kal:patient. */
(function () {
  'use strict';
  var PH = window.Praxisherz || {};
  function eins(s, in_) { return (in_ || document).querySelector(s); }
  function alle(s, in_) { return Array.prototype.slice.call((in_ || document).querySelectorAll(s)); }

  // ---- Einstellungen: Haken „Die Praxis ruft den Patienten an“ fragt nach, wenn schon Termine vergeben sind
  alle('[data-kal-umstellen]').forEach(function (k) {
    var h = eins('[data-kal-anruf]', k), knopf = h && h.form ? eins('button:not([type="button"])', h.form) : null;
    if (knopf) h.addEventListener('change', function () { if (h.checked !== h.defaultChecked) knopf.setAttribute('data-frage', k.getAttribute('data-kal-umstellen')); else knopf.removeAttribute('data-frage'); });
  });

  // ---- „Nummer für den Anruf“: folgt der Handynummer, bis jemand sie selbst ändert
  var ruf = eins('[data-kal-rueckruf]');
  if (ruf) (function () {
    var handy = eins('[data-kal-handy]:not([type="hidden"])'), selbst = ruf.hasAttribute('data-wieder') || ruf.value !== '', laden = true, vorschlag = '';
    document.addEventListener('DOMContentLoaded', function () { laden = false; });
    function folgen() { if (!selbst) ruf.value = (handy && handy.value.trim()) || vorschlag; ruf.setCustomValidity(''); }
    ruf.addEventListener('input', function (e) { if (e.isTrusted || laden) selbst = ruf.value.trim() !== ''; ruf.setCustomValidity(''); });
    if (handy) handy.addEventListener('input', folgen);
    document.addEventListener('kal:patient', function (e) {
      if (e.detail) vorschlag = e.detail.rueckruf || ''; else { vorschlag = ''; if (!laden) selbst = false; if (!selbst) ruf.value = ''; return; }      // anderer Patient: nie die Nummer des vorigen
      folgen();
    });
    // Ohne Nummer nicht absenden, sondern dorthin führen; mit ausgeblendeten Namen sagt es der Server
    document.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('button.kal-los') : null;
      if (!b || !b.form || b.form !== ruf.form || ruf.value.trim() || !ruf.offsetParent) return;
      ruf.setCustomValidity('Bitte die Nummer eintragen, unter der wir anrufen.');
    }, true);
    // Einschieben: Den Satz dazu baut kalender.js selbst und kennt nur „um“
    var sms = eins('[data-kal-text]');
    if (sms) new MutationObserver(function () { alle('[data-kal-satzzeit]', sms).forEach(function (x) { if (x.textContent.indexOf(' um ') !== -1) x.textContent = x.textContent.replace(' um ', ' ab '); }); }).observe(sms, { childList: true, subtree: true, characterData: true });
  })();

  // ---- „Mehrere Termine“: Der Server schlägt die Zeiten vor, hier steht nur die Liste; vergeben wird erst mit dem großen Knopf, alle oder keiner
  var platz = eins('[data-kal-mehrere]');
  if (platz) (function () {
    var form = platz.closest('form'), zeilen = [], sms = null, weg = '', beginn = 0, folge = 0, laden = true, selbst = false, hinweis = '', eingeladen = false, von = false, alterText = null, los = eins('button.kal-los[form="kal-form"]');
    var knopfText = los ? los.querySelector('span').firstChild : null, einer = knopfText ? knopfText.nodeValue : '';
    document.addEventListener('DOMContentLoaded', function () { laden = false; if (platz.hasAttribute('data-da')) wieder(); });
    function neu(tag, text, klasse) { var e = document.createElement(tag); if (text) e.textContent = text; if (klasse) e.className = klasse; return e; }
    function knopf(text, klasse, tun) { var b = neu('button', text, klasse); b.type = 'button'; b.addEventListener('click', tun); return b; }
    function wert(was, feld) { var f = eins('[data-kal-' + was + '="' + feld + '"]'); return f ? f.value.trim() : ''; }
    function fragen(felder) {
      var k = new URLSearchParams({ art: platz.getAttribute('data-art'), dauer: platz.getAttribute('data-dauer') || '', bei: form && form.elements.bei ? form.elements.bei.value : '' });
      Object.keys(felder).forEach(function (f) { [].concat(felder[f]).forEach(function (w) { k.append(f + (Array.isArray(felder[f]) ? '[]' : ''), w); }); });
      return fetch(platz.getAttribute('data-ziel'), { method: 'POST', credentials: 'same-origin', headers: { 'X-Praxisherz-Csrf': platz.getAttribute('data-csrf') }, body: k }).then(function (r) { return r.json(); });
    }
    function liste(z) { return { mehr: z.map(function (x) { return String(x.beginn); }), mehr_art: z.map(function (x) { return x.art; }), mehr_tag: z.map(function (x) { return x.tag; }) }; }
    function satz(text, klasse) { platz.hidden = false; platz.replaceChildren(neu('p', text, klasse)); }
    function kaputt() { satz('Die Zeiten ließen sich nicht laden. Bitte noch einmal versuchen.', 'error'); }

    /** Vorschlag holen; w = „reihe:wochen:1:6“, „folge:<Terminart>:werktage:3“ oder „davor:<Terminart>:5:9“ (dann ist die gewählte Zeit der letzte Termin der Liste) */
    function vorschlagen(w) {
      var t = w.split(':'), nr = ++folge;
      if (!beginn) { leeren(); satz('Bitte zuerst oben eine freie Zeit wählen.', 'error'); return; }
      platz.setAttribute('aria-busy', 'true');
      fragen(t[0] === 'reihe' ? { weg: 'reihe', beginn: String(beginn), einheit: t[1], abstand: t[2], anzahl: t[3] } : t[0] === 'davor' ? { weg: 'davor', beginn: String(beginn), davor: t[1], von: t[2], bis: t[3] } : { weg: 'folge', beginn: String(beginn), folge: t[1], einheit: t[2], mindestens: t[3] }).then(function (d) {
        if (nr !== folge) return;
        platz.removeAttribute('aria-busy');
        if (d.error) { leeren(); satz(d.error, 'error'); return; }
        weg = w; hinweis = selbst ? 'Neu ab der ersten Zeit vorgeschlagen. Ihre Änderungen in der Liste gelten nicht mehr.' : ''; selbst = false; zeigen(d);
      }).catch(function () { if (nr === folge) { platz.removeAttribute('aria-busy'); leeren(); kaputt(); } });
    }
    /** Nach „andere Zeit“ und „weglassen“ prüft der Server die ganze Liste noch einmal; was wir schon wussten, bleibt dabei stehen */
    function pruefen(z) {
      var nr = ++folge, gruende = {};
      z.forEach(function (x) { gruende[x.beginn || x.tag] = x.grund; });
      platz.setAttribute('aria-busy', 'true');
      fragen(Object.assign({ weg: 'liste', mehr_weg: weg }, liste(z))).then(function (d) {
        if (nr !== folge) return;
        platz.removeAttribute('aria-busy');
        if (d.error) { satz(d.error, 'error'); return; }
        d.zeilen.forEach(function (x) { if (!x.grund || !x.beginn) x.grund = gruende[x.beginn || x.tag] || x.grund; });
        zeigen(d);
      }).catch(function () { if (nr === folge) { platz.removeAttribute('aria-busy'); kaputt(); } });
    }
    /** Nach einem Fehler steht die Liste wieder da */
    function wieder() {
      var arten = platz.getAttribute('data-da-art').split(',');
      weg = platz.getAttribute('data-da-weg');
      pruefen(platz.getAttribute('data-da').split(',').map(function (b, i) { return { beginn: +b, art: arten[i] || arten[0], tag: '', grund: '' }; }));
    }

    function zeigen(d) {
      var ol = neu('ol', '', 'kal-reihenliste'), arten = d.zeilen.some(function (z) { return z.art !== d.zeilen[0].art; });
      zeilen = d.zeilen; sms = d.sms || null;
      if (zeilen.length < 2) { verwerfen(); return; }
      var fest = weg.indexOf('davor:') === 0 ? zeilen.length - 1 : 0;       // die oben gewählte Zeit ändert man nur dort
      zeilen.forEach(function (z, i) {
        var li = neu('li', '', z.fehlt ? 'fehlt' : ''), text = neu('div'), wann = neu('strong', z.wann + (z.fehlt ? '' : ' ' + (z.anruf ? 'ab ' : '') + z.uhr));
        text.appendChild(wann);
        if (arten) text.append(' ' + z.name);
        if (z.grund) text.append(' ', neu('small', z.grund, z.fehlt ? 'kal-fehler' : 'muted'));
        li.appendChild(text);
        if (i !== fest) {
          var k = neu('div', '', 'kal-reihenknoepfe'), andere = knopf('andere Zeit', 'link', function () { umliegend(i, li, andere); });
          andere.setAttribute('aria-expanded', 'false'); andere.setAttribute('aria-label', 'Andere Zeit statt ' + wann.textContent);
          var ohne = knopf('weglassen', 'link', function () { selbst = true; hinweis = ''; pruefen(zeilen.filter(function (x, n) { return n !== i; })); });
          ohne.setAttribute('aria-label', wann.textContent + ' weglassen');
          k.append(andere, ohne); li.appendChild(k);
        }
        ol.appendChild(li);
      });
      var fuss = neu('p', '', 'kal-reihenfuss');
      fuss.appendChild(knopf('Verwerfen', 'secondary small', verwerfen));
      platz.replaceChildren(neu('h3', zeilen.length + ' Termine'), ol, fuss);
      if (hinweis) { var h = neu('p', hinweis, 'muted'); h.setAttribute('role', 'status'); ol.before(h); }
      platz.hidden = false;
      alle('[data-kal-wege]').forEach(function (x) { x.hidden = true; });
      eintragen();
    }
    /** Felder für das Formular, Name des Knopfs, Vorschau der SMS, Nummer für den Anruf */
    function eintragen() {
      alle('[data-kal-mehrfeld]').forEach(function (x) { x.remove(); });
      if (zeilen.length) {
        var f = liste(zeilen);
        ['mehr', 'mehr_art'].forEach(function (n) { f[n].forEach(function (w) { feld(n + '[]', w); }); });
        feld('mehr_weg', weg);
      }
      if (los) los.toggleAttribute('data-mehrere', zeilen.length > 0);
      if (knopfText) knopfText.nodeValue = zeilen.length ? zeilen.length + ' Termine vergeben' : einer;
      // „Termin davor“: Der gewählte ist der zweite, also beide Tage nennen
      var klein = los && eins('small', los), davor = weg.indexOf('davor:') === 0 && zeilen.length && !zeilen[0].fehlt;
      if (klein) { if (davor) klein.setAttribute('data-davor', zeilen[0].wann + ' und '); else klein.removeAttribute('data-davor'); }
      var fazit = eins('.kal-fazit > div'), dazu = eins('.kal-fazit [data-kal-dazu-zahl]');
      if (dazu) dazu.remove();
      if (fazit && zeilen.length) { dazu = neu('small', 'und ' + (zeilen.length === 2 ? 'ein weiterer Termin' : zeilen.length - 1 + ' weitere Termine')); dazu.setAttribute('data-kal-dazu-zahl', ''); fazit.appendChild(dazu); }
      wortlaut(); rueckruf();
    }
    function feld(name, w) { var i = neu('input'); i.type = 'hidden'; i.name = name; i.value = w; i.setAttribute('data-kal-mehrfeld', ''); platz.appendChild(i); }
    function leeren() { ++folge; zeilen = []; sms = null; platz.replaceChildren(); platz.hidden = true; alle('[data-kal-wege]').forEach(function (x) { x.hidden = x.hasAttribute('data-kal-einladung') && !eingeladen; }); eintragen(); }
    function verwerfen() { leeren(); weg = hinweis = ''; selbst = false; }

    function minuten(uhr) { return +uhr.slice(0, 2) * 60 + +uhr.slice(3); }
    /** Freie Zeiten dieses Tages und der drei Tage davor und danach */
    function umliegend(i, li, b) {
      var auf = eins('.kal-umliegend', li);
      alle('.kal-umliegend', platz).forEach(function (x) { x.remove(); });
      alle('[aria-expanded]', platz).forEach(function (x) { x.setAttribute('aria-expanded', 'false'); });
      if (auf) return;
      b.setAttribute('aria-expanded', 'true');
      var kasten = neu('div', '', 'kal-umliegend'); kasten.appendChild(neu('p', 'Freie Zeiten werden gesucht …', 'muted')); li.appendChild(kasten);
      fragen(Object.assign({ weg: 'um', zeile: String(i), mehr_weg: weg }, liste(zeilen))).then(function (d) {
        kasten.replaceChildren();
        if (d.error || !d.zeilen.length) { kasten.appendChild(neu('p', d.error || 'In diesen Tagen ist nichts frei. Bitte weglassen oder „Verwerfen“ und anders wiederholen.', 'muted')); return; }
        d.zeilen.forEach(function (tag) {
          var z = neu('div', '', 'kal-umtag vg-chips'), um = minuten(zeilen[i].uhr || zeilen[0].uhr);
          // je Tag die sechs Zeiten, die der gewünschten am nächsten liegen; der Rest mit einem Klick
          var nah = tag.zeiten.slice().sort(function (x, y) { return Math.abs(minuten(x.uhr) - um) - Math.abs(minuten(y.uhr) - um); }).slice(0, 6);
          z.appendChild(neu('strong', tag.wann));
          tag.zeiten.forEach(function (x) {
            var b = knopf(x.uhr, 'vg-chip', function () { var n = zeilen.slice(); n[i] = Object.assign({}, zeilen[i], { beginn: x.beginn, grund: '', fehlt: false }); selbst = true; hinweis = ''; pruefen(n); });
            b.hidden = nah.indexOf(x) < 0; z.appendChild(b);
          });
          if (tag.zeiten.length > nah.length) { var mehr = knopf('alle ' + tag.zeiten.length, 'link', function () { alle('button', z).forEach(function (x) { x.hidden = false; }); mehr.remove(); }); mehr.setAttribute('aria-label', tag.wann + ': alle ' + tag.zeiten.length + ' freien Zeiten zeigen'); z.appendChild(mehr); }
          kasten.appendChild(z);
        });
      }).catch(function () { kasten.replaceChildren(neu('p', 'Die freien Zeiten ließen sich nicht laden.', 'error')); });
    }

    // Vorschau: Text und Satz kommen fertig vom Server; kalender.js zeichnet sie bei jeder Nummer neu, deshalb wird nachgesehen
    var text = eins('[data-kal-text]'), klein = eins('[data-kal-satz]'), zettel = eins('[data-kal-merken="zettel"]'), alterSatz = '', unser = '', satzzeit = '';
    function wortlaut() {
      if (!text) return;
      if (!sms) { if (alterText) { var a = alterText; alterText = null; unser = ''; text.replaceChildren.apply(text, a); alle('[data-kal-satzzeit]', text).forEach(function (x) { x.textContent = satzzeit || '…'; }); klein.textContent = alterSatz; } return; }
      var soll = zettel && zettel.checked ? sms.mit : sms.ohne;
      if (text.textContent === soll && klein.textContent === 'Zum Absagen ruft der Patient an.') return;
      if (text.textContent !== unser) { alterText = Array.prototype.slice.call(text.childNodes); alterSatz = klein.textContent; }
      text.textContent = unser = soll; klein.textContent = 'Zum Absagen ruft der Patient an.';
    }
    if (text) new MutationObserver(wortlaut).observe(text.parentNode, { childList: true, subtree: true, characterData: true });
    if (zettel) zettel.addEventListener('change', wortlaut);

    // Ist der zweite ein Telefontermin, fehlt sonst die Nummer für den Anruf: dasselbe Feld wie dort, vorbelegt aus der Auskunft zum Patienten
    function rueckruf() {
      var braucht = !ruf && zeilen.find(function (z) { return z.anruf; }), da = eins('[data-kal-rueckruf-dazu]'), handy = eins('[data-kal-handy]:not([type="hidden"])');
      if (!braucht) { if (da) da.remove(); return; }
      if (da || !handy) return;
      var l = neu('label', 'Nummer für den Anruf '), i = neu('input');
      l.appendChild(neu('small', 'Festnetz oder Handy', 'muted'));
      i.name = 'rueckruf'; i.type = 'tel'; i.maxLength = 30; i.autocomplete = 'off'; i.setAttribute('form', 'kal-form'); i.setAttribute('aria-required', 'true');
      l.setAttribute('data-kal-rueckruf-dazu', braucht.art); l.appendChild(i); handy.closest('label').before(l);
      nummer();
    }
    function nummer() {
      var l = eins('[data-kal-rueckruf-dazu]'), ziel = eins('[data-kal-patient]'), handy = eins('[data-kal-handy]:not([type="hidden"])'), patient = {};
      if (!l) return;
      var i = eins('input', l);
      if (i.hasAttribute('data-selbst')) return;
      i.value = handy ? handy.value : '';
      alle('[data-kal-feld]', form).forEach(function (x) { patient[x.getAttribute('data-kal-feld')] = x.value; });
      if (i.value || !patient.nachname || !ziel) return;
      var k = new URLSearchParams({ 'praxisherz-csrf': ziel.getAttribute('data-csrf'), handy: '', art: l.getAttribute('data-kal-rueckruf-dazu') });
      Object.keys(patient).forEach(function (f) { k.append('patient[' + f + ']', patient[f]); });
      fetch(ziel.getAttribute('data-ziel'), { method: 'POST', credentials: 'same-origin', body: k }).then(function (r) { return r.json(); }).then(function (d) { if (!i.value && d.rueckruf) i.value = d.rueckruf; }).catch(function () { /* dann von Hand */ });
    }
    document.addEventListener('input', function (e) {
      if (e.target.closest && e.target.closest('[data-kal-rueckruf-dazu]')) { e.target.toggleAttribute('data-selbst', e.target.value.trim() !== ''); e.target.setCustomValidity(''); }
      else if (e.target.hasAttribute && e.target.hasAttribute('data-kal-handy')) nummer();
    });
    document.addEventListener('kal:patient', function (e) { if (!e.detail) { var i = eins('[data-kal-rueckruf-dazu] input'); if (i && !laden) { i.removeAttribute('data-selbst'); i.value = ''; } } else nummer(); });

    // Ist der Patient eingeladen: Was gehört dazu, und kommt vorher noch ein Termin?
    document.addEventListener('kal:patient', function (e) {
      var p = eins('[data-kal-einladung]'), d = e.detail && e.detail.einladung, art = platz.getAttribute('data-art');
      if (!p) return;
      var hier = d && (d.art ? d.art === art : d.davor !== art), b = eins('button', p), text = eins('span', p);
      eingeladen = !!d;
      if (d) {
        text.replaceChildren();
        if (hier && d.davor) text.append('Davor: ', neu('strong', d.name), ', ' + d.spanne); else text.append(d.satz);
        b.hidden = !(hier && d.davor); b.setAttribute('data-kal-vorschlagen', b.hidden ? '' : ['davor', d.davor, d.von, d.bis].join(':'));
      }
      if (!d && !laden && weg.indexOf('davor:') === 0 && von) verwerfen();                // der Vorschlag galt dem vorigen Patienten
      von = !!d;
      p.hidden = !d || zeilen.length > 0;
    });
    document.addEventListener('kal:zeit', function (e) { beginn = e.detail.beginn; satzzeit = e.detail.satz; if (!laden && zeilen.length) { if (beginn && weg) vorschlagen(weg); else verwerfen(); } });
    document.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('[data-kal-vorschlagen]') : null;
      if (b) {
        var was = b.getAttribute('data-kal-vorschlagen');
        vorschlagen(was === 'fest' ? platz.getAttribute('data-fest') : was === 'reihe' ? ['reihe', wert('reihe', 'einheit'), wert('reihe', 'abstand'), wert('reihe', 'anzahl')].join(':') : was === 'davor' ? ['davor', wert('davor', 'davor'), wert('davor', 'von'), wert('davor', 'bis')].join(':') : was.indexOf('davor:') === 0 ? was : ['folge', wert('folge', 'folge'), wert('folge', 'einheit'), wert('folge', 'mindestens')].join(':'));
        return;
      }
      // Fehlt noch eine Zeit oder die Nummer, führt der große Knopf dorthin
      b = e.target.closest ? e.target.closest('button.kal-los') : null;
      if (!b || !zeilen.length || !b.form || b.form.id !== 'kal-form') return;
      var fehlt = eins('li.fehlt', platz), nr = eins('[data-kal-rueckruf-dazu] input');
      if (fehlt || platz.hasAttribute('aria-busy')) {
        e.preventDefault(); e.stopImmediatePropagation();
        if (PH.meldung) PH.meldung(fehlt ? 'Ein Termin hat noch keine Zeit. Bitte „andere Zeit“ oder „weglassen“.' : 'Die Zeiten werden noch gesucht. Bitte gleich noch einmal klicken.', false, platz);
        (fehlt || platz).scrollIntoView({ block: 'center' });
      } else if (nr && !nr.value.trim() && nr.offsetParent) nr.setCustomValidity('Bitte die Nummer eintragen, unter der wir anrufen.');
    }, true);
    // Eingabetaste in den Zahlen: vorschlagen statt absenden
    alle('[data-kal-wege] input').forEach(function (i) { i.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); var b = eins('[data-kal-vorschlagen]', i.closest('.kal-weg')); if (b) b.click(); } }); });
  })();

  // ---- Absagen: Die Rückfrage nennt, wie viele Termine entfallen
  document.addEventListener('change', function (e) {
    if (!e.target.matches || !e.target.matches('.kal-abhier input')) return;
    var an = eins('[data-kal-abhier]:checked', e.target.form), b = eins('button.rot', e.target.form);
    if (!b) return;
    b.setAttribute('data-loeschen', an ? an.getAttribute('data-kal-abhier') : 'Termin absagen?');
    var offen = eins('.loeschen-frage > span', e.target.form);                 // steht die Rückfrage schon da, sagt sie gleich das Richtige
    if (offen) offen.textContent = b.getAttribute('data-loeschen');
  });

  // ---- „Anrufen“ in der Tagesliste: Das Telefon dieses Arbeitsplatzes wählt; die Nummer steht nie in einer Adresse
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('button[data-kal-anrufen]') : null;
    if (!b) return;
    var satz = eins('.kal-apparat', b.closest('.kal-knoepfe'));
    if (satz) { satz.hidden = false; satz.setAttribute('role', 'status'); }
    if (PH.anrufen) PH.anrufen(b.getAttribute('data-kal-anrufen'), b, true);
  });
})();
