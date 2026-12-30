// Kalender: Patient wählen, freie Zeiten, Druck. Alles Weitere sind gewöhnliche Formulare. Angaben zum Patienten gehen nur im Körper einer POST-Anfrage hinaus.
(function () {
  'use strict';
  var PH = window.Praxisherz || {};
  var alle = function (wahl, in_) { return Array.prototype.slice.call((in_ || document).querySelectorAll(wahl)); };
  var eins = function (wahl, in_) { return (in_ || document).querySelector(wahl); };
  var neu = function (tag, text, klasse) { var e = document.createElement(tag); if (text) e.textContent = text; if (klasse) e.className = klasse; return e; };

  // ---- Druckseite (ohne Rahmen der Basis)
  alle('[data-drucken]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });

  // ---- Tag oder Woche wählen
  alle('[data-kal-datum]').forEach(function (f) {
    f.addEventListener('change', function () { if (/^\d{4}-\d{2}-\d{2}$/.test(f.value) && f.value > '2000') f.form.submit(); });
  });

  // ---- Namen ausblenden: gilt in diesem Tab, auch nach dem Neuladen (vorab.js). Verstecken tut kalender.css, hier wechseln Knopf, title und aria-label.
  (function () {
    var wurzel = document.documentElement, da = [];
    function aus() { return wurzel.classList.contains('kal-ohne-namen'); }
    function zeigen() {
      alle('.kal-auge').forEach(function (b) {
        var t = aus() ? 'Namen einblenden' : 'Namen ausblenden';
        b.setAttribute('aria-pressed', aus() ? 'true' : 'false'); b.setAttribute('aria-label', t); b.title = aus() ? t : t + ', zum Beispiel am Tresen';
      });
      if (aus()) alle('[data-kal-kurz]').forEach(function (x) {
        ['title', 'aria-label'].forEach(function (n) { if (x.hasAttribute(n)) { da.push([x, n, x.getAttribute(n)]); x.setAttribute(n, x.getAttribute('data-kal-kurz')); } });
      }); else da.splice(0).forEach(function (z) { z[0].setAttribute(z[1], z[2]); });
    }
    alle('[data-kal-namen]').forEach(function (b) {
      b.addEventListener('click', function () {
        wurzel.classList.toggle('kal-ohne-namen');
        try { if (aus()) sessionStorage.setItem('ph-kal-namen', 'aus'); else sessionStorage.removeItem('ph-kal-namen'); } catch (e) { /* gilt dann nur, bis die Seite neu lädt */ }
        zeigen();
        if (!b.offsetWidth) { var n = eins('.kal-auge') || eins('.pk-platz'); if (n.classList.contains('pk-platz')) n.tabIndex = -1; n.focus({ preventScroll: true }); }      // der Knopf ist mit verschwunden: die Tastatur geht an derselben Stelle weiter
      });
    });
    // Einen Termin eintragen oder ändern nur, wenn zu sehen ist, für wen
    document.addEventListener('submit', function (e) {
      if (!aus() || !(e.target.getAttribute('id') === 'kal-form' || e.target.classList.contains('kal-los'))) return;
      e.preventDefault(); e.stopImmediatePropagation();
      if (PH.meldung) PH.meldung('Bitte zuerst die Namen einblenden, damit der Termin beim richtigen Patienten steht.', false, e.submitter || e.target);
    }, true);
    if (aus()) zeigen();
  })();

  // ---- Offene Menüs „…“: nur eines zugleich, Klick daneben oder Esc schließt
  var ZU = 'main details.plus-menue[open], details.kal-warum[open], .kal-zahlen-zeile .kal-verzug-wahl[open]';
  document.addEventListener('click', function (e) { alle(ZU).forEach(function (d) { if (!d.contains(e.target)) d.open = false; }); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') alle(ZU).forEach(function (d) { d.open = false; eins('summary', d).focus(); });
  });

  // ---- Terminart der Schnellleiste
  function artZeigen() {
    var a = eins('[data-kal-art]:checked');
    if (a) alle('[data-kal-fuer]').forEach(function (x) { x.hidden = x.getAttribute('data-kal-fuer') !== a.value; });
  }
  alle('[data-kal-art]').forEach(function (r) { r.addEventListener('change', artZeigen); });
  artZeigen();

  // ---- „Zettel“: Der Browser merkt sich die Wahl je Person (Anmeldename der Seitenleiste), nie etwas zum Patienten
  function gemerkt(was, wert) {
    var ich = eins('a.side-person[data-login]'), name = 'ph-kal-' + was + ':' + (ich ? ich.getAttribute('data-login') : '');
    try { if (wert === undefined) return localStorage.getItem(name); localStorage.setItem(name, wert); } catch (e) { /* ohne localStorage */ }
    return null;
  }
  alle('[data-kal-merken]').forEach(function (i) {
    var was = i.getAttribute('data-kal-merken');
    i.checked = gemerkt(was) === '1';
    i.addEventListener('change', function () { gemerkt(was, i.checked ? '1' : '0'); });
  });

  // ---- „Andere Zeit“ am Anliegen: Der Code steht nur hinter dem # und wird einmal gegen die Angaben eingelöst, die beim Kalender bleiben
  var vomTelefon = /^#anliegen=([0-9a-f]{32})$/.exec(location.hash);
  if (vomTelefon && eins('[data-kal-patient]')) (function () {
    var platz = eins('[data-kal-patient]'), art = new URLSearchParams(location.search).get('art');
    history.replaceState(null, '', location.pathname);
    fetch(platz.getAttribute('data-ziel').replace(/patient$/, 'anliegen'), { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Praxisherz-Csrf': platz.getAttribute('data-csrf') }, body: JSON.stringify({ aktion: 'andere', code: vomTelefon[1] }) })
      .then(function (r) { return r.json(); }).then(function (d) { if (d.seite) location.replace(d.seite + (art ? '&art=' + encodeURIComponent(art) : '')); else if (PH.meldung) PH.meldung(d.error, false, platz); })
      .catch(function () { if (PH.meldung) PH.meldung('Die Angaben aus dem Telefon ließen sich nicht laden. Bitte dort noch einmal auf „Andere Zeit“ klicken.', false, platz); });
  })();

  // ---- Zeit wählen
  /** Wie Zeit::satz auf dem Server: „Montag, 4. Januar um 11:00 Uhr“ */
  function satzZeit(tag, uhr) {
    var fern = (tag - new Date().setHours(0, 0, 0, 0)) / 864e5 > 330.5;
    return ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'][tag.getDay()] + ', ' + tag.getDate() + '. ' +
      ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'][tag.getMonth()] + (fern ? ' ' + tag.getFullYear() : '') + ' um ' + uhr + ' Uhr';
  }
  /** Ereignisse für erinnerung.js, zeiten.js und buchung.js: kal:zeit {beginn, satz} bei jeder anderen Wahl der Zeit (beginn 0 = keine oder eingeschoben), kal:patient mit der Antwort zum Patienten (null = keiner gewählt) */
  function melden(was, detail) { document.dispatchEvent(new CustomEvent('kal:' + was, { detail: detail })); }
  var zeitGemeldet = '';
  function wannZeigen() {
    var z = eins('[data-kal-zeit]:checked'), ein = z && z.hasAttribute('data-kal-ein'), text = z ? z.getAttribute('data-wann') : '', satz = z ? z.getAttribute('data-satz') : '';
    var tag = eins('[data-kal-tag]'), uhr = eins('[data-kal-uhr]'), schalter = eins('[data-kal-einschieben]');
    if (schalter) schalter.disabled = !ein;
    if (ein) {
      var d = /^(\d{4})-(\d{2})-(\d{2})$/.exec(tag.value), u = /^([01]?\d|2[0-3])[:.]([0-5]\d)$/.exec(uhr.value.trim());
      text = d && u ? ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'][new Date(+d[1], +d[2] - 1, +d[3]).getDay()] + ' ' + d[3] + '.' + d[2] + '., ' + ('0' + u[1]).slice(-2) + ':' + u[2] + ' Uhr' : '';
      satz = d && u ? satzZeit(new Date(+d[1], +d[2] - 1, +d[3]), ('0' + u[1]).slice(-2) + ':' + u[2]) : '';
    }
    // Luft oder Höchstzahl: Die Rückfrage gilt nur der Zeit, zu der sie gehört
    var warn = eins('[data-kal-warn]'), fehlt = eins('.kal-warn-fehlt');
    if (warn) { warn.hidden = !z || z.value !== warn.getAttribute('data-kal-warn'); eins('input', warn).disabled = warn.hidden; }
    if (fehlt && (warn.hidden || eins('input', warn).checked)) fehlt.remove();
    alle('[data-kal-wann]').forEach(function (x) { x.textContent = text || (x.tagName === 'STRONG' ? 'Bitte eine Zeit wählen' : '…'); });
    alle('[data-kal-satzzeit]').forEach(function (x) { x.textContent = satz || '…'; });
    var beginn = z && !ein ? +z.value : 0;
    if (zeitGemeldet !== beginn + satz) { zeitGemeldet = beginn + satz; melden('zeit', { beginn: beginn, satz: satz }); }
  }
  function kachel(z, an) {
    var l = neu('label', '', 'kal-zeit'), r = neu('input');
    r.type = 'radio'; r.name = 'beginn'; r.value = z.beginn; r.checked = !!an; r.setAttribute('data-wann', z.wann); r.setAttribute('data-satz', z.satz || z.wann); r.setAttribute('data-kal-zeit', '');
    l.appendChild(r); l.appendChild(neu('strong', z.uhr));
    return l;
  }
  /** Freie Zeit zum Wählen; ist sie online angeboten, holt der Klick sie zuerst (data-kal-holen) */
  function zeitKnopf(z, an, von) {
    if (!z.online) return kachel(z, an);
    var b = neu('button', '', 'kal-zeit online');
    b.type = 'button'; b.setAttribute('data-kal-holen', von.getAttribute('data-hol')); b.setAttribute('data-csrf', von.getAttribute('data-csrf')); b.setAttribute('data-art', von.getAttribute('data-art'));
    b.setAttribute('data-beginn', z.beginn); b.setAttribute('data-uhr', z.uhr); b.setAttribute('data-tag', z.tag || eins('[data-kal-tag]').value); b.setAttribute('data-nah', z.wann.split(',')[0]);
    b.setAttribute('title', z.uhr + ' online angeboten: wird erst geholt');
    b.appendChild(neu('strong', z.uhr)); b.appendChild(neu('small', 'online'));
    return b;
  }
  var wunschDa = false;      // true = die Zeiten kommen aus der Wunschzeit, die drei nächsten sind ausgeblendet
  var zeitFormular = eins('.kal-formular');
  if (zeitFormular && eins('[data-kal-zeit]')) {
    zeitFormular.addEventListener('change', function (e) {
      if (e.target.hasAttribute('data-kal-haelfte') && !wunschDa) {
        var h = e.target.value, aktiv = eins('[data-kal-zeit]:checked');
        alle('[data-kal-h]').forEach(function (g) { g.hidden = g.getAttribute('data-kal-h') !== h; });
        // Die Wahl folgt der Tageszeit, außer sie steht unter „Anderer Tag“
        if (!aktiv || !aktiv.closest('[data-kal-andere]')) { var erste = eins('[data-kal-h="' + h + '"] [data-kal-zeit]'); if (erste) erste.checked = true; else if (aktiv) aktiv.checked = false; }
      }
      wannZeigen();
    });
    zeitFormular.addEventListener('input', function (e) {
      if (!e.target.hasAttribute('data-kal-uhr')) return;
      var ein = eins('[data-kal-ein]');
      if (e.target.value.trim() !== '') ein.checked = true;
      wannZeigen();
    });
    var andere = eins('[data-kal-andere]'), tagFeld = eins('[data-kal-tag]'), platz = eins('[data-kal-tageszeiten]'), folge = 0;
    var laden = function () {
      if (!andere.open || !tagFeld.value) return;
      var nr = ++folge;
      fetch(andere.getAttribute('data-frei') + '?art=' + encodeURIComponent(andere.getAttribute('data-art')) + '&tag=' + encodeURIComponent(tagFeld.value) + '&ohne=' + encodeURIComponent(andere.getAttribute('data-ohne')) + '&dauer=' + (andere.getAttribute('data-dauer') || '') + '&bei=' + encodeURIComponent(andere.getAttribute('data-bei') || ''), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (nr !== folge) return;
          platz.replaceChildren();
          if (!d.zeiten || !d.zeiten.length) { platz.appendChild(neu('p', d.error || d.text, 'muted')); return; }
          d.zeiten.forEach(function (z) { platz.appendChild(zeitKnopf(z, false, andere)); });
        }).catch(function () { if (nr === folge) platz.replaceChildren(neu('p', 'Die freien Zeiten ließen sich nicht laden. Bitte noch einmal versuchen.', 'error')); });
    };
    andere.addEventListener('toggle', laden);
    tagFeld.addEventListener('change', laden);
    laden();
    wannZeigen();
  }

  // ---- Wunschzeit: Abstand, Tageszeit, Wochentage, Datum oder frei geschrieben. Nur freie Zeiten, nie etwas über andere Patienten.
  var zeile = eins('[data-kal-wunschzeile]');
  if (zeile) (function () {
    var aus = eins('[data-kal-wunsch-aus]'), text = eins('[data-kal-wtext]'), datum = eins('[data-kal-wdatum]'), satz = eins('[data-kal-verstanden]'), folge = 0, uhr = 0, sucht = false;      // sucht = die gezeigten Zeiten passen noch nicht zum Wunsch
    function sagen(t, klasse) { satz.textContent = t; satz.className = 'kal-verstanden' + (klasse ? ' ' + klasse : ''); satz.hidden = !t; }
    function chips() { alle('[data-kal-wunsch]').forEach(function (c) { c.checked = c.value === text.value.trim(); }); }
    function bald() {
      ++folge; sucht = false; wunschDa = false; aus.hidden = true; aus.replaceChildren(); sagen('');
      var h = eins('[data-kal-haelfte]:checked').value;
      alle('[data-kal-h]').forEach(function (g) { g.hidden = g.getAttribute('data-kal-h') !== h; });
      if (!eins('[data-kal-zeit]:checked')) { var erste = eins('[data-kal-h="' + h + '"] [data-kal-zeit]'); if (erste) erste.checked = true; }
      wannZeigen();
    }
    function suchen() {
      var t = text.value.trim(), tage = alle('[data-kal-wtag]:checked').map(function (x) { return x.value; }).join(',');
      clearTimeout(uhr);
      if (!t && !tage) { bald(); return; }
      var nr = ++folge;
      sucht = true;
      aus.setAttribute('aria-busy', 'true');
      fetch(zeile.getAttribute('data-ziel') + '?' + new URLSearchParams({ art: zeile.getAttribute('data-art'), ohne: zeile.getAttribute('data-ohne'), dauer: zeile.getAttribute('data-dauer') || '', bei: zeile.getAttribute('data-bei') || '', text: t, tage: tage, haelfte: eins('[data-kal-haelfte]:checked').value }), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); }).then(function (d) {
          if (nr !== folge) return;
          sucht = false;
          aus.removeAttribute('aria-busy');
          if (d.fehler || d.error) { sagen(d.fehler || d.error, 'error'); return; }      // nicht verstanden: Die bisherige Auswahl bleibt
          var ein = eins('[data-kal-ein]');
          wunschDa = true;
          alle('[data-kal-h]').forEach(function (g) { g.hidden = true; });
          if (!ein || !ein.checked) alle('[data-kal-zeit]:checked').forEach(function (r) { r.checked = false; });
          aus.replaceChildren();
          d.tage.forEach(function (x) {
            var k = neu('div', '', 'kal-wtag'); k.appendChild(neu('h3', x.tag));
            var z = neu('div', '', 'kal-zeiten klein');
            x.zeiten.forEach(function (y) { z.appendChild(zeitKnopf(y, y.beginn === d.beste && !(ein && ein.checked), zeile)); });
            k.appendChild(z); aus.appendChild(k);
          });
          aus.hidden = !d.tage.length;
          // Zuerst nur die nächstliegenden Tage (am Handy drei, sonst sechs), damit „Worum geht es?“ und „Termin vergeben“ nahe bleiben
          var zeigen = window.matchMedia('(max-width: 760px)').matches ? 3 : 6;
          var ab = Math.max(0, Math.min(d.tage.findIndex(function (x) { return x.zeiten.some(function (y) { return y.beginn === d.beste; }); }) - Math.floor(zeigen / 2), d.tage.length - zeigen));
          if (d.tage.length > zeigen + 1 && !document.documentElement.classList.contains('kal-gross')) {
            var mehr = neu('button', 'Alle ' + d.tage.length + ' Tage zeigen', 'secondary'); mehr.type = 'button';
            Array.from(aus.children).forEach(function (k, i) { k.hidden = i < ab || i >= ab + zeigen; });
            mehr.setAttribute('data-kal-mehr', '');
            mehr.addEventListener('click', function () { Array.from(aus.children).forEach(function (k) { k.hidden = false; }); mehr.remove(); });
            aus.appendChild(mehr);
          }
          sagen(d.beste || !d.hinweis ? d.verstanden.charAt(0).toUpperCase() + d.verstanden.slice(1) + (d.hinweis ? '. ' + d.hinweis : '') : d.hinweis, d.beste ? '' : 'warn');      // passt nichts, nennt der Hinweis den Wunsch schon
          wannZeigen();
        }).catch(function () { if (nr === folge) { sucht = false; aus.removeAttribute('aria-busy'); sagen('Die freien Zeiten ließen sich nicht laden. Bitte noch einmal versuchen.', 'error'); } });
    }
    zeile.addEventListener('change', function (e) {
      if (e.target.hasAttribute('data-kal-wunsch')) { text.value = e.target.value; datum.value = ''; }
      if (e.target === datum) { var d = datum.value.split('-'); text.value = d.length === 3 ? d[2] + '.' + d[1] + '.' + d[0] : ''; chips(); }
      if (e.target === text) return;
      suchen();
    });
    text.addEventListener('input', function () { datum.value = ''; chips(); sucht = true; clearTimeout(uhr); uhr = setTimeout(suchen, 450); });
    text.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); suchen(); } });
    // Groß zeigen: nur die freien Zeiten, zum gemeinsamen Ansehen am Tresen
    function gross(an) { var alleTage = eins('[data-kal-mehr]'), wuensche = eins('[data-kal-wuensche]'); if (an && wuensche) wuensche.open = true; if (an && alleTage) alleTage.click(); document.documentElement.classList.toggle('kal-gross', an); (an ? eins('[data-kal-klein]') : eins('[data-kal-gross]')).focus({ preventScroll: true }); if (an) window.scrollTo(0, 0); }
    eins('[data-kal-gross]').addEventListener('click', function () { gross(true); });
    eins('[data-kal-klein]').addEventListener('click', function () { gross(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && document.documentElement.classList.contains('kal-gross')) gross(false); });
    // Ohne Zeit nicht absenden, sondern dorthin führen
    document.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('button.kal-los') : null, luft = eins('[data-kal-warn]:not([hidden]) input:not(:checked)');
      if (!b || !b.form || b.form.id !== 'kal-form') return;
      if (!sucht && luft) {      // die Rückfrage steht weiter oben: dorthin führen statt nach dem Absenden mit einem Fehler zurückzukommen
        e.preventDefault(); e.stopImmediatePropagation();
        luft.parentNode.scrollIntoView({ block: 'center' }); luft.focus({ preventScroll: true });
        if (!eins('.kal-warn-fehlt')) { var fehlt = neu('p', 'Bitte Haken setzen oder eine andere Zeit wählen.', 'error kal-warn-fehlt'); fehlt.setAttribute('role', 'alert'); luft.parentNode.after(fehlt); }
        return;
      }
      if (!sucht && eins('[data-kal-zeit]:checked')) return;
      e.preventDefault(); e.stopImmediatePropagation();
      if (PH.meldung) PH.meldung(sucht ? 'Die Zeiten werden noch gesucht. Bitte gleich noch einmal klicken.' : 'Bitte zuerst eine Zeit wählen.', false, zeile);
      zeile.scrollIntoView({ block: 'nearest' });
    }, true);
  })();

  // ---- Handynummer: Steht sie beim Patienten? Haken zum Eintragen, Warnung vor einer anderen, Wortlaut der SMS (alles aus der Antwort des Servers)
  var WANN = '{{Wochentag, Datum und Zeit.}}';      // wie Nachricht::WANN
  function smsText(t) {      // t = {text, satz} oder null: wie die Seite geladen wurde
    var p = eins('[data-kal-text]');
    if (!p) return;
    (t ? t.text : p.getAttribute('data-kal-text')).split(WANN).forEach(function (teil, i) {
      if (!i) p.replaceChildren(); else { var s = neu('span', '…'); s.setAttribute('data-kal-satzzeit', ''); p.appendChild(s); }
      p.append(teil.replace(/…{2,}/g, '…'));      // der Code im Link: ein Zeichen genügt
    });
    eins('[data-kal-satz]').textContent = t ? t.satz : '';
    wannZeigen();
  }
  /** Unter das Feld (oder in die Schnellleiste). getippt = eben eingegeben: Nur dann ist „eintragen“ schon angehakt. geaendert() nach jedem Klick auf den Haken. */
  function nummerZeigen(platz, d, getippt, geaendert) {
    platz.replaceChildren();
    var n = d.nummer, form = platz.closest('form') ? null : 'kal-form';
    if (!n || n.eigen) return;
    if (n.eintragen) {
      var l = neu('label', '', 'check kal-stimmt'), i = neu('input');
      i.type = 'checkbox'; i.name = 'stimmt'; i.value = n.handy; i.checked = getippt;
      if (form) i.setAttribute('form', form);
      i.addEventListener('change', geaendert);
      l.append(i, ' Nummer stimmt, beim Patienten eintragen'); platz.appendChild(l);
    }
    if (n.anders) {
      var k = neu('div', '', 'ph-fremd kal-anders'), p = neu('p'), m = neu('input');
      k.setAttribute('role', 'note'); k.appendChild(PH.symbol('warnung'));
      p.appendChild(neu('strong', 'Andere Nummer als hinterlegt:')); p.append(' ' + n.lesbar + ' statt ' + n.anders + '. Bitte nachfragen, welche stimmt.');
      m.type = 'hidden'; m.name = 'anders'; m.value = n.marke;
      if (form) m.setAttribute('form', form);
      k.append(p, m); platz.appendChild(k);
    }
  }
  // Angaben ändern: nur die Nummer, der Patient steht am Termin
  var amTermin = eins('[data-kal-nummer][data-termin]');
  if (amTermin) (function () {
    var feld = eins('[data-kal-handy]'), folge = 0, uhr = 0, anfang = feld.value;
    function los() {
      var nr = ++folge;
      clearTimeout(uhr);
      if (!(PH.handy ? PH.handy(feld.value) : feld.value)) { amTermin.replaceChildren(); return; }
      fetch(amTermin.getAttribute('data-ziel'), { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ 'praxisherz-csrf': amTermin.getAttribute('data-csrf'), handy: feld.value, termin: amTermin.getAttribute('data-termin') }) })
        .then(function (r) { return r.json(); }).then(function (d) { if (nr === folge && !d.error) nummerZeigen(amTermin, d, feld.value !== anfang, function () {}); }).catch(function () { /* speichern geht trotzdem */ });
    }
    feld.addEventListener('input', function () { ++folge; amTermin.replaceChildren(); clearTimeout(uhr); uhr = setTimeout(los, 300); });
    los();
  })();
  // Verlegen: Der Knopf fragt nur nach, wenn auch eine SMS hinausgeht
  alle('button[data-kal-frage]').forEach(function (b) {
    var s = b.form.elements.sms, zeigen = function () { if (s && s.checked) b.setAttribute('data-frage', b.getAttribute('data-kal-frage')); else b.removeAttribute('data-frage'); };
    if (s) s.addEventListener('change', zeigen);
    zeigen();
  });

  // ---- Patient: Karte der Basis; Handynummer, offene Termine und fremde Nummern dazu
  var ziel = eins('[data-kal-patient]');
  var formulare = alle('[data-kal-form]').filter(function (f) { return f.getAttribute('data-kal-form') !== 'ohne'; });
  if (ziel && PH.patientWahl && PH.patient) (function () {
    var csrf = ziel.getAttribute('data-csrf'), jetzt = null, folge = 0, keine = false, selbst = false, bitte = null, uhr = 0, antwort = null, gefragt = null, laden = true, wieder = false, ohneSms = false, wartet = 0, klick = null;      // selbst = Haken von Hand gesetzt oder entfernt, antwort = zuletzt vom Server zu dieser Nummer, laden = Seite wird gerade aufgebaut, wieder = Nummer nach einer Fehlermeldung wieder eingetragen, ohneSms = der Haken „SMS“ war dabei aus und bleibt es
    var felder = eins('[data-kal-handy]:not([type="hidden"])');
    function geteilt(p) {      // aus T2med kennt der Tab manchmal nur den ganzen Namen: Nachname = letztes Wort
      if (p.nachname) return p;
      var w = String(p.name || '').trim().split(/\s+/), nach = w.pop() || '';
      return { nachname: nach, vorname: w.join(' '), geburtsdatum: p.geburtsdatum, nummer: p.nummer };
    }
    function eintragen(p) {
      jetzt = p; keine = selbst = wieder = false; if (!laden) ohneSms = false;
      if (p && bitte) { bitte.remove(); bitte = null; }
      nummerWeg();
      formulare.forEach(function (f) { alle('[data-kal-feld]', f).forEach(function (x) { x.value = p ? p[x.getAttribute('data-kal-feld')] || '' : ''; }); });
      alle('[data-kal-dazu]').forEach(function (x) { x.hidden = !p; });
      alle('[data-kal-meldungen]').forEach(function (x) { x.replaceChildren(); });
      formulare.forEach(function (f) { f.removeAttribute('data-kal-zwei'); });
      fragen();
      alle('[data-kal-sms]').forEach(function (l) { l.hidden = true; var i = eins('input', l); i.checked = false; i.disabled = true; });
      // Nach einer Fehlermeldung bleiben Nummer und Anlass stehen, aber nur beim Aufbau der Seite: Wer danach jemand anderen wählt, bekommt nie die des vorigen Patienten
      alle('[data-kal-handy]').forEach(function (x) { if (laden && x.hasAttribute('data-wieder')) wieder = true; else x.value = ''; });
      if (!laden) alle('.kal-dazu [name="anliegen[]"]').forEach(function (x) { x.checked = false; });
      smsMoeglich(false);
      melden('patient', null);
      if (p && formulare.length) nachsehen(true);      // „Woche“ zeigt nur, wer gewählt ist
    }
    /** Zu einer Nummer, die gerade getippt wird, ist noch nichts bekannt: Vorschau ohne Hinweissatz, wie sie dann auch hinausginge. */
    function nummerWeg() { antwort = gefragt = klick = null; wartet = 0; ++folge; clearTimeout(uhr); alle('[data-kal-nummer]').forEach(function (x) { x.replaceChildren(); }); wortlaut(); }
    /** Vorschau: Mit dem Haken „eintragen“ gilt die Nummer beim Senden als hinterlegt. */
    function wortlaut() {
      var n = antwort && antwort.nummer, h = eins('[data-kal-nummer] [name="stimmt"]'), wie = n && (n.eigen || (h && h.checked)) ? 'eigen' : 'sonst';
      smsText(n && antwort.texte[wie] ? antwort.texte[wie] : null);
      if (antwort) alle('[data-kal-was]').forEach(function (x) {
        var hier = eins('[name="stimmt"]', x.closest('form'));
        x.textContent = antwort.was[n && (n.eigen || (hier && hier.checked)) ? 'eigen' : 'sonst'];
      });
    }
    /** Rückfragen am Knopf: zweiter Termin derselben Art, SMS an eine andere als die hinterlegte Nummer */
    function fragen() {
      formulare.forEach(function (f) {
        var s = f.elements.sms, zwei = f.hasAttribute('data-kal-zwei'), anders = !!(antwort && antwort.nummer && antwort.nummer.anders && s && s.checked && !s.disabled);
        var frage = zwei && anders ? 'Zweiter Termin, andere Nummer?' : zwei ? 'Zweiter Termin?' : anders ? 'An die andere Nummer senden?' : '';
        alle('button', f).concat(alle('button[form="' + f.id + '"]')).forEach(function (b) { if (b.closest('.kal-los') || b.classList.contains('kal-los')) { if (frage) b.setAttribute('data-frage', frage); else b.removeAttribute('data-frage'); } });
      });
    }
    /** vorschlagen: true = Haken setzen, 'neu' = nur, wenn die Nummer gerade erst gültig geworden ist */
    function smsMoeglich(vorschlagen) {
      var s = eins('[data-kal-smsan]');
      if (!s || !felder) return;
      var geht = !!(PH.handy ? PH.handy(felder.value) : felder.value);
      if (vorschlagen === 'neu') vorschlagen = s.disabled && !keine;
      s.disabled = !geht;
      if (!geht) s.checked = false; else if (vorschlagen) s.checked = true;
      fragen();
    }
    function nachsehen(neuGewaehlt) {
      if (!jetzt) return;
      gefragt = felder ? felder.value : '';
      var nr = ++folge; wartet = neuGewaehlt ? nr : 0;
      var k = new URLSearchParams({ 'praxisherz-csrf': csrf, handy: felder ? felder.value : '', art: felder ? (eins('#kal-form [name="terminart"]') || {}).value || '' : '' });
      ['nachname', 'vorname', 'geburtsdatum', 'nummer'].forEach(function (f) { k.append('patient[' + f + ']', jetzt[f] || ''); });
      fetch(ziel.getAttribute('data-ziel'), { method: 'POST', credentials: 'same-origin', body: k }).then(function (r) { return r.json(); }).then(function (d) {
        if (nr !== folge || !jetzt) return;
        var platz = alle('[data-kal-meldungen]');
        platz.forEach(function (x) { x.replaceChildren(); });
        if (d.error) { platz.forEach(function (x) { x.appendChild(neu('p', d.error, 'error')); }); nachgeholt(false); return; }
        var stark = !!(d.fremd && d.fremd.stark);
        keine = !!d.keine;
        antwort = d;
        alle('[data-kal-nummer]').forEach(function (x) { nummerZeigen(x, d, !!felder && !wieder && felder.value !== '' && felder.value !== d.handy, function () { wortlaut(); }); });
        if (!neuGewaehlt && d.fremd && !selbst && eins('[data-kal-smsan]')) eins('[data-kal-smsan]').checked = false;      // Nummer eines anderen: nur, wer es ausdrücklich will
        if (neuGewaehlt) {
          if (felder && !felder.value && d.handy) felder.value = d.handy;
          alle('input[type="hidden"][data-kal-handy]').forEach(function (x) { x.value = d.handy; });
          alle('[data-kal-sms]').forEach(function (l) { var i = eins('input', l); l.hidden = !d.handy; i.disabled = !d.handy; i.checked = !!d.handy && !ohneSms && !d.keine && !d.fremd && !d.nummer.anders; eins('[data-kal-nr]', l).textContent = d.handy + (d.keine ? ' (möchte keine SMS)' : ''); });
          smsMoeglich(!ohneSms && !d.keine && !d.fremd && !(d.nummer && d.nummer.anders));
        }
        platz.forEach(function (x) {
          var f = x.closest('form') || eins('#kal-form'), art = f ? (eins('[name="terminart"]', f) || {}).value : '';
          if (d.termine.length) {
            var p = neu('p', '', 'kal-schon');
            p.appendChild(neu('strong', 'Hat schon ' + (d.termine.length === 1 ? 'einen Termin' : d.termine.length + ' Termine') + ': '));
            d.termine.forEach(function (t, i) { if (i) p.append(', '); var a = neu('a', t.wann + ' (' + t.name + ')'); a.href = t.link; p.appendChild(a); });
            var g = neu('input'); g.type = 'hidden'; g.name = 'schon'; g.value = '1'; if (!x.closest('form')) g.setAttribute('form', 'kal-form');      // steht hier schon: nach dem Vergeben nicht noch einmal melden
            x.appendChild(p); x.appendChild(g);
            f.toggleAttribute('data-kal-zwei', d.termine.some(function (t) { return t.art === art; }));
          }
          if (d.keine && !eins('[data-kal-sms]')) x.appendChild(neu('p', 'Der Patient möchte keine SMS.', 'muted'));
          if (d.fremd) {
            var h = neu('div', '', 'ph-fremd' + (stark ? ' stark' : '')); h.setAttribute('role', 'note');
            h.appendChild(PH.symbol(stark ? 'warnung' : 'info')); h.appendChild(neu('p', d.fremd.satz));
            var m = neu('input'); m.type = 'hidden'; m.name = 'fremd'; m.value = d.fremd.marken; if (!x.closest('form')) m.setAttribute('form', 'kal-form');
            h.appendChild(m); x.appendChild(h);
          }
        });
        wortlaut();
        fragen();
        melden('patient', d);
        nachgeholt(!d.termine.length && !d.fremd);
      }).catch(function () { if (nr === folge) nachgeholt(true); /* ohne Auskunft lässt sich der Termin trotzdem vergeben */ });
    }
    /** Wer schneller klickt, als Nummer und Hinweise zum gewählten Patienten da sind, wartet kurz: Sonst ginge der Termin ohne SMS und Fragebogen durch und niemand sähe, dass es schon einen gibt.
     * gleich = nichts zu zeigen, der Klick gilt; sonst stehen die Hinweise da und es braucht einen zweiten. */
    function nachgeholt(gleich) {
      var war = klick; wartet = 0; klick = null;
      if (!war) return;
      if (gleich) { if (war.knopf && war.knopf.isConnected) war.form.requestSubmit(war.knopf); else war.form.requestSubmit(); return; }
      var x = alle('[data-kal-meldungen]').filter(function (m) { return (m.closest('form') || eins('#kal-form')) === war.form; })[0] || eins('[data-kal-meldungen]'), p = neu('p', 'Noch nicht vergeben. Bitte die Hinweise ansehen und noch einmal klicken.', 'error');
      if (x) { p.setAttribute('role', 'alert'); x.appendChild(p); p.scrollIntoView({ block: 'nearest' }); }
    }
    window.addEventListener('submit', function (e) {
      if (!wartet || formulare.indexOf(e.target) < 0) return;
      e.preventDefault(); e.stopImmediatePropagation();
      if (klick) return;
      var nr = wartet;
      klick = { form: e.target, knopf: e.submitter };
      setTimeout(function () { if (klick && wartet === nr) nachgeholt(true); }, 4000);      // antwortet der Server nicht: wie ohne Auskunft
    }, true);
    if (felder) {
      // Der Haken folgt schon dem Tippen, nie erst dem Verlassen des Felds: Sonst nähme der Klick auf den Haken ihn gleich wieder weg
      felder.addEventListener('input', function () { selbst = wieder = false; nummerWeg(); smsMoeglich('neu'); if (jetzt) uhr = setTimeout(function () { nachsehen(false); }, 300); });
      felder.addEventListener('change', function () { if (gefragt === felder.value) return; clearTimeout(uhr); nachsehen(false); });      // schon gefragt: den Haken darunter nicht neu zeichnen, während jemand darauf klickt
      if (eins('[data-kal-smsan]')) eins('[data-kal-smsan]').addEventListener('change', function () { selbst = true; fragen(); });
    }
    alle('[data-kal-sms] input').forEach(function (i) { i.addEventListener('change', fragen); });
    /** Gerade gewählt: Die Tabulatortaste geht bei den freien Zeiten weiter, nicht erst durch alle Kacheln des Patientenkopfs. */
    function weiter() { var f = eins('.kal-formular, .kal-schnell'); if (f) { f.tabIndex = -1; f.focus({ preventScroll: true }); } }
    function wahl() { PH.patientWahl(ziel, { modul: 'kalender', csrf: csrf, auslassen: vergeben, waehlen: function (p, beimLaden) { eintragen(geteilt(p)); if (!beimLaden) weiter(); }, entfernen: function () { eintragen(null); } }); }
    // Nach dem Vergeben ist die Leiste leer, damit der nächste Anrufer nicht den vorigen Patienten bekommt. Gemerkt wird nur der Zeitpunkt der Wahl: Er bleibt
    // gleich, auch wenn der Zugang zu T2med abläuft; eine neue Wahl oder ein neuer Aufruf hat einen neuen. Nach einem Fehler steht der Patient noch da.
    var MERKER = 'kal-vergeben', merker = function (w) { try { if (w === undefined) return sessionStorage.getItem(MERKER); if (w) sessionStorage.setItem(MERKER, w); else sessionStorage.removeItem(MERKER); } catch (e) { /* ohne sessionStorage */ } return null; };
    var versuch = merker() || '', fehler = /[?&]fehler=/.test(location.search);      // „…?“ = abgeschickt, „…-?“ = ohne SMS; erst wenn die nächste Seite keinen Fehler zeigt, ist er vergeben
    if (versuch.slice(-1) === '?') { ohneSms = fehler && versuch.slice(-2, -1) === '-'; merker(fehler ? '' : versuch.replace(/-?\?$/, '')); }
    function vergeben(p) { return !!p && String(p.zeit) === merker(); }
    var fest = null; try { fest = JSON.parse(ziel.getAttribute('data-fest') || 'null'); } catch (e) { /* dann wählen */ }      // Patient aus dem Anliegen: steht fest und hat mit dem Patienten des Tabs nichts zu tun
    formulare.forEach(function (f) { f.addEventListener('submit', function () { var p = fest ? null : PH.patient.lesen(), s = f.elements.sms; if (p) merker(p.zeit + (s && !s.disabled && !s.checked ? '-?' : '?')); }); });
    var p = PH.patient.lesen();
    if (vergeben(p)) p = null;
    if (fest) eintragen(fest);
    else if (p && !p.quelle && (p.nachname || p.name)) {       // Patient aus T2med: dieselbe Karte, ohne Zugang zur Akte
      var weg = PH.patientWeg(), t = geteilt(p), g = /^(\d{4})-(\d{2})-(\d{2})$/.exec(p.geburtsdatum || '');
      weg.addEventListener('click', function () { PH.patient.vergessen(); eintragen(null); wahl(); });
      ziel.replaceChildren(PH.patientKarte({ nachname: t.nachname, vorname: t.vorname, geburtsdatum: g ? g[3] + '.' + g[2] + '.' + g[1] : '', nummer: p.nummer, t2med: true, modul: 'kalender', csrf: csrf, klasse: 'ph-wahl-karte',
        info: [g ? 'geb. ' + g[3] + '.' + g[2] + '.' + g[1] : '', p.nummer ? 'Nr. ' + p.nummer : ''].filter(Boolean).join(' · '), knoepfe: [weg] }));
      eintragen(t);
    } else wahl();
    laden = false;
    // Ohne Patient nicht absenden, sondern dorthin führen
    document.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('.kal-los button, button.kal-los') : null, f = b && b.form;
      if (!f || formulare.indexOf(f) === -1 || jetzt) return;
      e.preventDefault(); e.stopImmediatePropagation();
      if (PH.meldung) bitte = PH.meldung('Bitte zuerst den Patienten wählen.', false, ziel) || bitte;
      var s = eins('input[type="search"]', ziel) || eins('button', ziel);
      if (s) s.focus();
    }, true);
  })();

  // ---- Online angebotene Zeit holen: Die Homepage muss erst bestätigen, dass sie niemand gebucht hat (höchstens fünf Sekunden).
  // data-kal-abschicken: danach geht das Formular des Knopfs ab (Warteliste: anbieten)
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('button[data-kal-holen]') : null;
    if (!b) return;
    e.preventDefault();
    var uhr = b.getAttribute('data-uhr'), beginn = b.getAttribute('data-beginn'), ziel = b.getAttribute('data-ziel'), abschicken = b.hasAttribute('data-kal-abschicken') && b.form, ende = Date.now() + 5000;
    var ort = b.closest('li, p, .kal-knoepfe') || b, alt = ort.parentNode.querySelector('.kal-holt'), satz = neu(ort.tagName === 'LI' ? 'li' : 'div', '', 'kal-holt');
    if (alt) alt.remove();
    satz.setAttribute('role', 'status');
    ort.after(satz);
    function sagen(text, art, knopf) { satz.replaceChildren(neu('span', text)); satz.className = 'kal-holt ' + (art || ''); if (knopf) satz.appendChild(knopf); b.disabled = art === 'holt'; }
    function fertig() { if (ort.tagName === 'P') ort.hidden = true; else b.remove(); setTimeout(function () { satz.remove(); }, 60000); }      // danach darf die Liste sich wieder selbst erneuern
    function anfragen(was) {
      return fetch(b.getAttribute('data-kal-holen') + was, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ 'praxisherz-csrf': b.getAttribute('data-csrf'), art: b.getAttribute('data-art'), beginn: beginn }) }).then(function (r) { return r.json(); }).then(function (d) {
        if (d.error) { sagen(d.error, 'err'); return; }
        if (d.stand === 'geholt') { da(d); return; }
        if (d.stand !== 'wartet') { sagen(uhr + ' wurde gerade online gebucht. Es wurde nichts vergeben.' + naechste(d, ' Nächste freie Zeit: '), 'err'); fertig(); return; }
        if (Date.now() < ende) { setTimeout(function () { anfragen('stand').catch(weg); }, 500); return; }
        if (abschicken) { sagen('Die Homepage antwortet gerade nicht. Bitte gleich noch einmal versuchen.', 'err'); return; }
        var k = neu('button', 'Trotzdem um ' + uhr + ' einschieben', 'secondary small');
        k.type = 'button'; k.setAttribute('data-frage', 'Vielleicht kommen zwei Patienten. Einschieben?');
        k.addEventListener('click', einschieben);
        sagen('Die Homepage antwortet gerade nicht.' + naechste(d, ' Sofort frei: '), 'err', k);
      });
    }
    function naechste(d, vorn) { return d.naechste ? vorn + (d.naechste.nah === 'Heute' ? '' : d.naechste.nah + ', ') + d.naechste.uhr + '.' : ''; }
    function weg() { sagen('Das ließ sich gerade nicht prüfen. Bitte noch einmal versuchen.', 'err'); }
    /** Gehört jetzt dem Team: weiter zum Vergeben, oder hier als gewählte Zeit */
    function da(d) {
      if (ziel) { location.assign(ziel); return; }
      if (abschicken) { b.form.requestSubmit(); return; }
      var gruppe = eins('[data-kal-h=""]'), k = kachel({ beginn: beginn, wann: d.wann, uhr: uhr }, true), tag = neu('small', b.getAttribute('data-nah') || b.textContent.replace(/^.*?: |, .*$/g, ''));
      k.insertBefore(tag, k.lastChild);
      alle('[data-kal-h]').forEach(function (g) { g.hidden = g !== gruppe; });
      alle('p', gruppe).forEach(function (p) { p.remove(); });
      gruppe.insertBefore(k, gruppe.firstChild);
      sagen(uhr + ' gehört jetzt Ihnen. Bitte noch vergeben.', 'ok'); fertig(); wannZeigen();
    }
    function einschieben() {
      if (ziel) { location.assign(ziel + '&trotz=einschieben'); return; }
      var ein = eins('[data-kal-ein]');
      eins('[data-kal-andere]').open = true; eins('[data-kal-tag]').value = b.getAttribute('data-tag'); eins('[data-kal-uhr]').value = uhr; ein.checked = true;
      wannZeigen(); satz.remove();
    }
    sagen(uhr + ' wird geholt …', 'holt');
    anfragen('holen').catch(weg);
  });

  // ---- Online buchen: Beispiel zum gewählten Anteil
  alle('[data-kal-anteil]').forEach(function (r) { r.addEventListener('change', function () { alle('[data-kal-anteil-text]').forEach(function (x) { x.hidden = x.getAttribute('data-kal-anteil-text') !== r.value; }); }); });

  // ---- Luft lassen: Beispiel zur gewählten Zahl
  alle('[data-kal-luft]').forEach(function (f) { f.addEventListener('input', function () { alle('[data-kal-luft-text]').forEach(function (x) { x.hidden = x.getAttribute('data-kal-luft-text') !== f.value; }); }); });

  // ---- Freigabe zur festen Uhrzeit: Wer die Uhrzeit ändert, meint auch diese Wahl
  alle('.kal-freigabe input[type="time"]').forEach(function (f) { f.addEventListener('input', function () { eins('input[type="radio"]', f.parentNode).checked = true; }); });

  // ---- Zeit sperren: Gründe zum Antippen; vor dem Klick steht da, welche Termine darin liegen
  alle('[data-kal-zsperre]').forEach(function (form) {
    var lage = eins('[data-kal-lage]', form), uhr = 0, folge = 0, felder = form.elements;
    function gruende() { alle('[data-kal-grund]', form).forEach(function (b) { var an = b.getAttribute('data-kal-grund') === felder.grund.value; b.classList.toggle('on', an); b.setAttribute('aria-pressed', an); }); }
    form.addEventListener('click', function (e) {
      var b = e.target.closest('[data-kal-grund]');
      if (!b) return;
      felder.grund.value = b.classList.contains('on') ? '' : b.getAttribute('data-kal-grund');
      gruende();
    });
    function nachsehen() {
      var n = ++folge;
      if (!felder.von.value || !felder.bis.value) { lage.hidden = true; return; }
      fetch(form.getAttribute('data-kal-zsperre') + '?' + new URLSearchParams({ tag: felder.tag.value, von: felder.von.value, bis: felder.bis.value, wie: felder.wie.value, bis_tag: felder.bis_tag.value, fuer: felder.fuer ? felder.fuer.value : '' }), { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
          if (n !== folge || !d) return;
          lage.textContent = d.text; lage.hidden = !d.text; lage.classList.toggle('fehler', !!d.fehler);
        }).catch(function () { /* beim Speichern prüft der Server */ });
    }
    form.addEventListener('input', function (e) { if (e.target.name === 'grund') { gruende(); return; } clearTimeout(uhr); uhr = setTimeout(nachsehen, 250); });
    gruende();
    nachsehen();
    // Am PC gleich tippen: Kam man über „…“ an einer Zeit, steht der Anfang schon fest
    // (erst nach dem Laden: Der Sprung zu #sperren nähme den Fokus wieder weg)
    if (matchMedia('(hover: hover) and (pointer: fine)').matches) window.addEventListener('load', function () { setTimeout(function () { felder[/[?&]sperren=\d\d:/.test(decodeURIComponent(location.search)) ? 'bis' : 'von'].focus({ preventScroll: true }); }, 0); });
  });

  // ---- Frisch vergebener oder gesuchter Termin im Bild
  var wahlZeile = eins('.kal-z.wahl');
  if (wahlZeile && /[?&]ok=/.test(location.search)) wahlZeile.scrollIntoView({ block: 'nearest' });

  // ---- Hat jemand an einem anderen PC etwas geändert? Dann neu laden – nie, während hier jemand etwas eingibt.
  var stand = eins('[data-kal-stand]');
  if (stand) setInterval(function () {
    if (document.hidden) return;
    if (eins('main .patient-karte .pk-feld:not([hidden])')) return;      // im Patientenkopf ist etwas offen, z. B. eine SMS
    var a = document.activeElement;
    if ((a && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName)) || eins('.kal-holt, main details.plus-menue[open], main .kal-sperre details[open], main .kal-verzug-wahl[open], .loeschen-frage, .kal-dazu input:checked, form.rueck, .kal-zsperre, .kal-warum[open], .ph-hand:not([hidden])')) return;
    fetch(stand.getAttribute('data-kal-stand'), { credentials: 'same-origin', headers: { 'X-Praxisherz-Hintergrund': '1' } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
      if (!d || !d.stand || d.stand === stand.getAttribute('data-kal-jetzt')) return;
      var u = new URL(location.href);
      ['ok', 'fehler', 's'].forEach(function (n) { u.searchParams.delete(n); });
      if (u.href === location.href) location.reload(); else location.replace(u.href);
    }).catch(function () { /* beim nächsten Mal wieder */ });
  }, 15000);
})();
