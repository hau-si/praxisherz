// Dienstplan: lädt nach einem Klick oder einer Änderung nur den Bereich [data-dp] neu, damit die Seite stehen bleibt, und zieht Dienste auf einen anderen
// Tag oder eine andere Person. Ohne dieses Skript geht alles auch: jede Aktion ist ein gewöhnlicher Link oder ein Formular.
(function () {
  'use strict';
  const dp = document.querySelector('[data-dp]');
  if (!dp || !window.fetch || !window.DOMParser) return;
  const P = window.Praxisherz || {};
  const heute = dp.dataset.dp;
  let nr = 0, sendet = false;

  // Einmalige Angaben (Meldung, Rückgängig) gehören nicht in die Adresse: Nach „Neu laden“ soll die Meldung nicht wiederkommen.
  function sauber(url) {
    const u = new URL(url, location.href);
    ['ok', 'fehler', 's', 'info', 'si', 'rueck'].forEach((f) => u.searchParams.delete(f));
    return u.pathname + u.search;
  }

  function hier(url) { const u = new URL(url, location.href); return u.origin === location.origin && u.pathname === location.pathname; }

  /** Meldung mit „Rückgängig“ unten am Rand zeigen; ein Fehler rückt in die Karte, weil er oben am Handy verdeckt wäre. */
  function meldungen() {
    const r = dp.querySelector('[data-dp-rueck]');
    if (r && P.rueckgaengig) {
      const f = r.querySelector('form'), text = r.querySelector('span, p').textContent;
      r.remove();
      P.rueckgaengig(text, () => senden(f, null, null));
    }
    const info = dp.querySelector(':scope > [data-dp-info]');
    if (info && P.rueckgaengig) { P.rueckgaengig(info.textContent); info.remove(); }
    const fehler = dp.querySelector(':scope > .error'), kopf = dp.querySelector('.pe-dp-tag.wahl .pe-dp-tagkopf');
    if (fehler && kopf) kopf.after(fehler);
    return !!fehler;
  }

  /** Das gewählte Feld ins Bild holen: links nicht unter die Namen, unten nicht unter die Karte. */
  function insBild() {
    const feld = dp.querySelector('td.pe-bearb'), karte = dp.querySelector('.pe-dp-tag.wahl');
    if (!feld || !karte) return;
    const quer = feld.closest('.pe-breit'), n = quer && quer.querySelector('th.n');
    if (quer) {
      const a = feld.getBoundingClientRect(), q = quer.getBoundingClientRect(), links = q.left + (n ? n.offsetWidth : 0);
      if (a.left < links) quer.scrollLeft -= links - a.left + 6; else if (a.right > q.right) quer.scrollLeft += a.right - q.right + 6;
    }
    // Liegt die Karte unten über dem Plan (Handy, Tablet), so weit rollen, dass das Feld darüber steht
    const unten = Math.min(karte.offsetHeight, window.innerHeight) + (window.innerWidth <= 760 ? 64 : 8), a = feld.getBoundingClientRect();
    if (window.innerWidth < 1200 && a.bottom > window.innerHeight - unten - 8) window.scrollBy(0, a.bottom - (window.innerHeight - unten - 8));
  }

  /** Neuen Stand einsetzen. fokus: Auswahl des Elements, das danach den Fokus bekommt; sonst die Überschrift der Karte. */
  function einsetzen(text, url, eintragen, fokus) {
    const neu = new DOMParser().parseFromString(text, 'text/html').querySelector('[data-dp]');
    if (!neu) { location.href = url; return; }
    const breit = dp.querySelector('.pe-breit'), quer = breit ? breit.scrollLeft : 0, y = window.scrollY, oben = breit ? breit.getBoundingClientRect().top : 0;
    const karte = dp.querySelector('.pe-dp-tag'), titel = karte ? karte.getAttribute('aria-label') : '', runter = karte ? karte.scrollTop : 0;
    dp.replaceChildren(...neu.childNodes);
    const adresse = sauber(url);
    if (eintragen && adresse !== location.pathname + location.search) history.pushState({dp: true}, '', adresse); else history.replaceState({dp: true}, '', adresse);
    const b2 = dp.querySelector('.pe-breit'), k2 = dp.querySelector('.pe-dp-tag');
    if (b2) b2.scrollLeft = quer;
    window.scrollTo(window.scrollX, y);
    if (k2 && k2.getAttribute('aria-label') === titel) k2.scrollTop = runter;
    const fehler = meldungen();
    // Steht über dem Plan jetzt mehr oder weniger (Zeile mit den Lücken), rollt die Seite um den Unterschied mit: Der Plan bleibt am selben Fleck
    if (breit && b2 && y > 0) window.scrollBy(0, b2.getBoundingClientRect().top - oben);
    insBild();
    const ziel = (!fehler && fokus && dp.querySelector(fokus)) || dp.querySelector('.pe-dp-tag.wahl h3') || (fokus && dp.querySelector(fokus));
    if (ziel) ziel.focus({preventScroll: true});
    if (new URL(url, location.href).searchParams.has('zeit') && eintragen) { const z = dp.querySelector('#dp-zeit'); if (z) z.scrollIntoView({block: 'nearest'}); }
  }

  async function laden(url, eintragen, fokus) {
    const n = ++nr;
    dp.classList.add('laedt');
    try {
      const a = await fetch(url, {credentials: 'same-origin', headers: {Accept: 'text/html'}});
      const t = await a.text();
      if (n !== nr) return;
      if (!a.ok || !hier(a.url)) { location.href = url; return; }
      einsetzen(t, a.url, eintragen, fokus);
    } catch (e) {
      if (n === nr) location.href = url;
    } finally { if (n === nr) dp.classList.remove('laedt'); }
  }

  async function senden(form, knopf, fokus) {
    if (sendet) return;
    sendet = true; nr++;
    dp.classList.add('laedt'); dp.setAttribute('aria-busy', 'true');
    const daten = new URLSearchParams(new FormData(form));
    if (knopf && knopf.name) daten.append(knopf.name, knopf.value);
    try {
      const a = await fetch(form.getAttribute('action') || location.href, {method: 'POST', body: daten, credentials: 'same-origin', headers: {Accept: 'text/html'}});
      const t = await a.text();
      if (!a.ok || !hier(a.url)) {
        if (a.ok) { location.href = a.url; return; }
        throw new Error('HTTP ' + a.status);
      }
      sendet = false;   // schon vor dem Einsetzen: „Rückgängig“ und der nächste Schritt gehen ab jetzt
      einsetzen(t, a.url, true, fokus);
    } catch (e) {
      if (P.meldung) P.meldung('Nicht gespeichert: Der Server antwortet nicht. Bitte die Seite neu laden und noch einmal versuchen.', false, dp.contains(form) ? form : dp.firstElementChild);
    } finally { sendet = false; dp.classList.remove('laedt'); dp.removeAttribute('aria-busy'); }
  }

  const css = (t) => '"' + String(t).replace(/["\\]/g, '\\$&') + '"';

  dp.addEventListener('click', (e) => {
    const a = e.target.closest('a[href]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || !hier(a.href)) return;
    e.preventDefault();
    // Karte schließen: zurück zu dem Feld, aus dem sie kam
    const feld = a.hasAttribute('data-dp-zu') ? dp.querySelector('td.pe-bearb') : null;
    laden(a.href, true, feld ? 'td[data-ma=' + css(feld.dataset.ma) + '][data-tag=' + css(feld.dataset.tag) + '] a' : null);
  });

  dp.addEventListener('submit', (e) => {
    const f = e.target, k = e.submitter;
    if (e.defaultPrevented || (f.getAttribute('method') || '').toLowerCase() !== 'post' || !hier(f.getAttribute('action') || location.href)) return;
    e.preventDefault();
    const aktion = f.querySelector('input[name="aktion"]');
    senden(f, k, k && k.name && aktion && f.classList.contains('pe-dp-chips') ? '.pe-dp-tag button[name=' + css(k.name) + '][value=' + css(k.value) + ']' : null);
  });

  // Enter im Datum trägt niemanden krank oder in Urlaub ein – das tut nur der Knopf darunter
  dp.addEventListener('keydown', (e) => { if (e.key === 'Enter' && e.target.matches('.pe-dp-abw input')) e.preventDefault(); });

  // „Krank“ aufgeklappt: Formular samt Knopf ins sichtbare Stück der Karte rollen (am Handy läge es sonst unter dem Rand)
  dp.addEventListener('toggle', (e) => {
    const d = e.target, karte = d.open && d.matches('.pe-dp-abw details') && d.closest('.pe-dp-tag');
    if (!karte) return;
    const k = karte.getBoundingClientRect(), r = d.getBoundingClientRect(), unten = r.bottom - Math.min(k.bottom, window.innerHeight) + 12;
    if (unten > 0) karte.scrollTop += Math.min(unten, r.top - k.top - 8);
  }, true);

  window.addEventListener('popstate', () => laden(location.href, false, null));

  // „Woche füllen“ zu bei Klick daneben oder Esc; Esc schließt sonst die Karte
  document.addEventListener('click', (e) => { const d = dp.querySelector('[data-dp-fuellen][open]'); if (d && !d.contains(e.target)) d.open = false; });
  dp.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape' || e.defaultPrevented) return;
    const d = dp.querySelector('[data-dp-fuellen][open]');
    if (d) { d.open = false; d.querySelector('summary').focus(); return; }
    const zu = e.target.closest('.pe-dp-tag') && dp.querySelector('.pe-dp-tag [data-dp-zu]');
    if (zu) zu.click();
  });

  // Ziehen: der Behälter bleibt beim Nachladen stehen, deshalb einmal für alle Wochen
  if (P.ziehen) {
    P.ziehen(dp, {
      zeile: 'a[data-dienst]', listen: 'td[data-ma]', raster: true,
      name: (z) => z.dataset.name || z.textContent.trim(),
      feldname: (f) => {   // „Greta Vorlage, Di 12.01.“ für die Ansage
        const kopf = f.closest('table').tHead.rows[0].cells[f.cellIndex];
        return f.parentElement.cells[0].firstChild.textContent.trim() + ', ' + kopf.firstElementChild.textContent.trim();
      },
      darf: (z, feld) => {
        const von = z.closest('td[data-ma]');
        if (sendet || !von || von.dataset.tag < heute) return false;
        if (!feld || feld === von) return true;
        return feld.dataset.nein || true;
      },
      nachbar: (z, r, senkrecht, td) => {
        const tr = td.parentElement, i = [].indexOf.call(tr.children, td);
        let f = td;
        do {   // gesperrte Felder überspringen
          if (senkrecht) { const t = (f.parentElement)[r < 0 ? 'previousElementSibling' : 'nextElementSibling']; f = t && t.children[i]; }
          else f = f[r < 0 ? 'previousElementSibling' : 'nextElementSibling'];
        } while (f && f.dataset.ma && f.dataset.nein);
        return f && f.dataset.ma ? f : null;
      },
      fertig: (e) => {
        const f = dp.querySelector('[data-dp-zug] form');
        if (!f) return;
        f.elements.namedItem('id').value = e.zeile.dataset.dienst;
        f.elements.namedItem('zma').value = e.liste.dataset.ma;
        f.elements.namedItem('ztag').value = e.liste.dataset.tag;
        // Der Fokus bleibt am Dienst: So geht mit der Tastatur gleich der nächste Schritt
        senden(f, null, 'td.pe-bearb a[data-dienst=' + css(e.zeile.dataset.dienst) + ']');
      },
    });
  }

  if (meldungen() || sauber(location.href) !== location.pathname + location.search) history.replaceState({dp: true}, '', sauber(location.href) + location.hash);
  insBild();
})();
