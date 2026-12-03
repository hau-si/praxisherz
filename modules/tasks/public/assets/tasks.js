// Aufgaben (Modul tasks): Messwert und Notiz beim Abhaken, Formularfelder je Intervall (Rückfragen beim Löschen macht core.js über data-loeschen), Team-Tafel frisch halten. Ohne fremde Bibliotheken (CSP: nur eigene Skripte).
(() => {
  'use strict';

  // Geräteakte: PDF roh hochladen (Klick, Tastatur oder Hineinziehen); danach die Seite mit Meldung neu laden
  document.querySelectorAll('[data-hochladen]').forEach((feld) => {
    const wahl = feld.querySelector('input[type="file"]');
    const stand = feld.querySelector('.tk-ablage-stand');
    const csrf = (document.querySelector('meta[name="kienzle-csrf"]') || {}).content || '';
    const sagen = (text, fehler) => { stand.hidden = false; stand.textContent = text; stand.classList.toggle('fehler', !!fehler); };
    const senden = (datei) => {
      if (!datei) return;
      if (datei.size > 7 * 1024 * 1024) { sagen('Die Datei ist zu groß (höchstens 7 MB).', true); return; }
      sagen('„' + datei.name + '“ wird hochgeladen …');
      fetch(feld.dataset.hochladen, { method: 'POST', credentials: 'same-origin', body: datei,
        headers: { 'Content-Type': 'application/octet-stream', 'X-Kienzle-Csrf': csrf, 'X-Tasks-Datei': encodeURIComponent(datei.name) } })
        .then((r) => r.json().catch(() => ({ error: 'Hochladen nicht möglich.' })).then((d) => ({ ok: r.ok, d })))
        .then(({ ok, d }) => {
          if (!ok || d.error) { sagen(d.error || 'Hochladen nicht möglich.', true); return; }
          window.location.href = feld.dataset.weiter + (feld.dataset.weiter.includes('?') ? '&' : '?') + 'ok=dok';
        })
        .catch(() => sagen('Hochladen nicht möglich. Bitte die Verbindung prüfen.', true));
    };
    feld.addEventListener('click', (e) => { if (e.target !== wahl) wahl.click(); });
    feld.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); wahl.click(); } });
    wahl.addEventListener('change', () => senden(wahl.files[0]));
    ['dragenter', 'dragover'].forEach((n) => feld.addEventListener(n, (e) => { e.preventDefault(); feld.classList.add('ziel'); }));
    ['dragleave', 'drop'].forEach((n) => feld.addEventListener(n, (e) => { e.preventDefault(); feld.classList.remove('ziel'); }));
    feld.addEventListener('drop', (e) => senden(e.dataTransfer.files[0]));
  });

  // Druckansicht der Listen
  document.addEventListener('click', (e) => { if (e.target.closest('[data-drucken]')) window.print(); });

  // Feld für Messwert und Notiz auf- und zuklappen (ohne Skript lädt der Link die Seite mit ?offen=<id>)
  document.addEventListener('click', (e) => {
    const auf = e.target.closest('a[data-panel]');
    const zu = e.target.closest('a[data-panel-zu]');
    const feld = document.getElementById((auf && auf.dataset.panel) || (zu && zu.dataset.panelZu) || '');
    if (!feld) return;
    e.preventDefault();
    const zeigen = auf ? feld.hidden : false;
    document.querySelectorAll('.tk-panel').forEach((p) => { p.hidden = true; });
    document.querySelectorAll('a[data-panel]').forEach((a) => a.setAttribute('aria-expanded', 'false'));
    feld.hidden = !zeigen;
    feld.closest('li').classList.toggle('auf', zeigen);
    if (zeigen) { auf.setAttribute('aria-expanded', 'true'); const erstes = feld.querySelector('input[name="wert"], input[name="notiz"]'); if (erstes) erstes.focus(); }
  });
  // Solange ein Feld offen ist, die Team-Tafel nicht auffrischen (sonst ginge die Eingabe verloren): siehe unten.

  // Aufgabe anlegen: Einheit und Sollbereich nur bei „Messwert eintragen“
  document.querySelectorAll('input[data-mess]').forEach((haken) => {
    const felder = haken.form.querySelector('[data-mit-mess]');
    const zeigen = () => { if (felder) felder.hidden = !haken.checked; };
    haken.addEventListener('change', zeigen);
    zeigen();
  });

  // Aufgabe: Felder „alle n Tage“ und Wochentage nur beim passenden Intervall zeigen
  document.querySelectorAll('select[data-intervall]').forEach((wahl) => {
    const zeigen = () => {
      wahl.form.querySelectorAll('[data-nur]').forEach((el) => {
        const an = el.dataset.nur.split(' ').includes(wahl.value);
        el.hidden = !an;
        el.querySelectorAll('input, select').forEach((i) => { if (i.type !== 'checkbox') i.disabled = !an; });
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
      if (document.hidden || (a && ['INPUT', 'SELECT', 'TEXTAREA'].includes(a.tagName)) || document.querySelector('.tk-panel:not([hidden])')) return;
      // Ohne Neuladen der Seite, mit der Kennung für Hintergrundabfragen: So bleibt die Abmeldung bei Untätigkeit wirksam.
      fetch(window.location.pathname, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Praxisherz-Hintergrund': '1' } })
        .then((r) => (r.ok ? r.text() : null))
        .then((html) => {
          if (!html) return;
          const neu = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-neuladen]');
          if (neu) tafel.replaceChildren(...neu.childNodes);
        })
        .catch(() => { /* nächster Versuch in einer Minute */ });
    }, sekunden * 1000);
  }
})();

// Bestellung: Suche nach Namensschnipseln („hand nitr“ findet „Handschuhe Nitril“) und Text der Bestellung kopieren
(() => {
  'use strict';
  const suche = document.querySelector('input[data-artikel-suche]');
  if (suche) {
    const nichts = document.querySelector('[data-nichts]');
    const filtern = () => {
      const woerter = suche.value.toLowerCase().split(/\s+/).filter(Boolean);
      let treffer = 0;
      document.querySelectorAll('.tk-kachel[data-suche]').forEach((k) => {
        const an = woerter.every((w) => k.dataset.suche.includes(w));
        k.hidden = !an;
        if (an) treffer += 1;
      });
      document.querySelectorAll('.tk-kachel.neu').forEach((k) => { k.hidden = woerter.length > 0; });
      // Untergruppen ohne Treffer ausblenden
      document.querySelectorAll('[data-kgruppe]').forEach((g) => { g.hidden = !g.querySelector('.tk-kachel[data-suche]:not([hidden])'); });
      if (nichts) nichts.hidden = treffer > 0;
    };
    suche.addEventListener('input', filtern);
    suche.form.addEventListener('submit', (e) => { e.preventDefault(); filtern(); });
    filtern();
  }
  document.addEventListener('click', (e) => {
    const knopf = e.target.closest('[data-kopieren]');
    if (!knopf) return;
    const feld = document.getElementById(knopf.dataset.kopieren);
    if (!feld) return;
    const fertig = () => { const alt = knopf.lastChild.textContent; knopf.lastChild.textContent = 'Kopiert'; setTimeout(() => { knopf.lastChild.textContent = alt; }, 1800); };
    const notweg = () => { feld.removeAttribute('aria-hidden'); feld.select(); document.execCommand('copy'); feld.setAttribute('aria-hidden', 'true'); fertig(); };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(feld.value).then(fertig, notweg);
    else notweg();
  });
})();

// Auswahlfelder mit vielen Einträgen: Suchfeld darüber, das die Liste nach Namensschnipseln eingrenzt („adre amp“ findet „Adrenalin Ampullen“).
// Ohne Skript bleibt es ein gewöhnliches Auswahlfeld. Kurze Listen (bis SUCHWAHL_AB Einträge) bekommen kein Suchfeld.
(() => {
  'use strict';
  const SUCHWAHL_AB = 8;
  document.querySelectorAll('select[data-suchwahl]').forEach((wahl) => {
    if (wahl.options.length < SUCHWAHL_AB) return;
    const vorlage = Array.from(wahl.children).map((k) => k.cloneNode(true));
    const text = (o) => (o.dataset.suche || '') + ' ' + o.textContent.toLowerCase();
    const feld = document.createElement('input');
    feld.type = 'search';
    feld.className = 'tk-suchwahl';
    feld.placeholder = 'Suchen …';
    feld.autocomplete = 'off';
    feld.setAttribute('aria-label', 'In der Liste suchen');
    const stand = document.createElement('span');
    stand.className = 'tk-suchwahl-stand';
    stand.setAttribute('role', 'status');
    wahl.before(feld);
    wahl.after(stand);
    const filtern = () => {
      const woerter = feld.value.toLowerCase().split(/\s+/).filter(Boolean);
      const gewaehlt = wahl.value;
      let treffer = 0;
      let erster = null;
      const passt = (o) => {
        if (o.value === '' || o.value === '0') return true; // „keiner“ bleibt immer wählbar
        const an = woerter.every((w) => text(o).includes(w));
        if (an) { treffer += 1; if (erster === null) erster = o.value; }
        return an || o.value === gewaehlt;
      };
      const neu = [];
      vorlage.forEach((k) => {
        const kopie = k.cloneNode(true);
        if (kopie.tagName === 'OPTGROUP') {
          Array.from(kopie.children).forEach((o) => { if (!passt(o)) o.remove(); });
          if (kopie.children.length) neu.push(kopie);
        } else if (passt(kopie)) neu.push(kopie);
      });
      wahl.replaceChildren(...neu);
      wahl.value = gewaehlt;
      // Beim Tippen den ersten Treffer vorwählen, wenn die bisherige Wahl nicht passt
      if (woerter.length && erster !== null) {
        const jetzt = wahl.selectedOptions[0];
        if (!jetzt || jetzt.value === '' || jetzt.value === '0' || !woerter.every((w) => text(jetzt).includes(w))) wahl.value = erster;
      }
      stand.textContent = woerter.length ? (treffer === 0 ? 'Nichts gefunden.' : treffer + (treffer === 1 ? ' Treffer' : ' Treffer – bitte in der Liste wählen')) : '';
    };
    feld.addEventListener('input', filtern);
    feld.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); wahl.focus(); } });
  });
})();

// Handscanner (verhält sich wie eine Tastatur) in Feldern mit data-scanfeld:
// - Steuerzeichen zwischen den Angaben eines Packungscodes (GS = Strg+], RS = Strg+^, EOT = Strg+D) kommen als Tastendruck und gingen
//   sonst verloren; sie werden als sichtbare Zeichen ␝ ␞ ␄ eingesetzt (Scan.php liest sie als Trenner).
// - „Enter“ am Ende schickt nur Felder mit data-scanfeld="senden" ab; in gewöhnlichen Formularen springt es nicht aus dem Formular.
// - Im Suchfeld von „Leer melden“ geht ein gescannter Code (eigenes Etikett, Packungscode oder sehr schnell „getippt“) an die Aktion scan-melden.
(() => {
  'use strict';
  const ERSATZ = { 29: '\u241d', 30: '\u241e', 4: '\u2404' };
  const einsetzen = (feld, zeichen) => {
    const a = feld.selectionStart ?? feld.value.length;
    const e = feld.selectionEnd ?? feld.value.length;
    feld.value = feld.value.slice(0, a) + zeichen + feld.value.slice(e);
    feld.setSelectionRange(a + zeichen.length, a + zeichen.length);
  };
  const steuerzeichen = (e) => {
    if (e.key && e.key.length === 1 && ERSATZ[e.key.charCodeAt(0)]) return ERSATZ[e.key.charCodeAt(0)];
    if (!e.ctrlKey || e.altKey || e.metaKey) return '';
    if (e.code === 'BracketRight') return ERSATZ[29];
    if (e.code === 'Digit6' && e.shiftKey) return ERSATZ[30];
    if (e.code === 'KeyD') return ERSATZ[4];
    return '';
  };
  const istCode = (text) => /artikel=\d+/.test(text) || /^(\]|\[\)>|-\d{7,8}$|\d{7,}$|01\d{14})/.test(text) || /[\u241d\u241e\u001d]/.test(text);
  document.querySelectorAll('input[data-scanfeld]').forEach((feld) => {
    let erste = 0;
    let letzte = 0;
    let tasten = 0;
    feld.addEventListener('keydown', (e) => {
      const z = steuerzeichen(e);
      if (z) { e.preventDefault(); einsetzen(feld, z); return; }
      if (e.key === 'Enter') {
        const text = feld.value.trim();
        // Scanner tippen viel schneller als Menschen: mindestens 6 Zeichen mit im Mittel unter 35 ms je Taste
        const schnell = tasten >= 6 && (letzte - erste) / tasten < 35;
        tasten = 0;
        if (feld.hasAttribute('data-artikel-suche')) {
          const ziel = document.querySelector('input[data-scan-code]');
          if (ziel && text !== '' && (istCode(text) || schnell)) { e.preventDefault(); ziel.value = text; ziel.form.submit(); }
          return;
        }
        if (feld.dataset.scanfeld !== 'senden') e.preventDefault();
        return;
      }
      if (e.key && e.key.length === 1) {
        const jetzt = performance.now();
        if (tasten === 0 || jetzt - letzte > 400) { erste = jetzt; tasten = 0; }
        letzte = jetzt;
        tasten += 1;
      }
    });
  });
})();
