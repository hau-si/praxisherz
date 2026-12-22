// Kasse: Rückfrage bei Geld (Entwurf B, Wahl des Nutzers 02.12.2026): Unter der Zeile bzw. dem Knopf klappt ein Feld auf mit
// Überschrift, Zusammenfassung (Patient, Betrag, Folge) und zwei Textknöpfen. Kein Browser-Fenster.
// ksRueckfrage(anker, {titel, zeilen: [[Bezeichnung, Wert], …], ja, rot, grund}) → Promise mit {grund} bei „Ja“, sonst null.
// Mit wahl: [[wert, Text], …] statt „Ja“ ein Knopf je Möglichkeit → {wahl: wert}.
window.ksRueckfrage = (anker, opt) => new Promise((fertig) => {
  document.querySelectorAll('.ks-frage, .ks-frage-zeile').forEach((alt) => { if (alt.ksZu) alt.ksZu(); else alt.remove(); });
  const feld = document.createElement('div');
  feld.className = 'ks-frage' + (opt.rot ? ' rot' : ''); feld.setAttribute('role', 'group'); feld.setAttribute('aria-label', opt.titel);
  const titel = document.createElement('strong'); titel.textContent = opt.titel; feld.append(titel);
  const liste = document.createElement('dl');
  (opt.zeilen || []).forEach(([name, wert]) => {
    if (wert === undefined || wert === null || wert === '') return;
    const dt = document.createElement('dt'), dd = document.createElement('dd'); dt.textContent = name; dd.textContent = wert; liste.append(dt, dd);
  });
  if (liste.children.length) feld.append(liste);
  let grund = null;
  if (opt.grund) {
    grund = document.createElement('input'); grund.maxLength = 200; grund.placeholder = 'Grund (optional)'; grund.setAttribute('aria-label', 'Grund (optional)'); feld.append(grund);
  }
  const knoepfe = document.createElement('p'); knoepfe.className = 'ks-frage-knoepfe';
  const ja = document.createElement('button'); ja.type = 'button'; ja.className = opt.rot ? 'danger' : 'primary'; ja.textContent = opt.ja || 'Ja';
  const nein = document.createElement('button'); nein.type = 'button'; nein.className = 'secondary'; nein.textContent = 'Abbrechen';
  const auswahl = (opt.wahl || []).map(([wert, text]) => {
    const k = document.createElement('button'); k.type = 'button'; k.className = 'secondary'; k.textContent = text; k.onclick = () => zu({wahl: wert}); return k;
  });
  if (auswahl.length === 1) auswahl[0].className = 'primary';
  if (auswahl.length) nein.className = 'text-button';
  knoepfe.append(...(auswahl.length ? auswahl : [ja]), nein); feld.append(knoepfe);
  let huelle = feld;
  if (anker && anker.tagName === 'TR') {   // in Tabellen: eigene Zeile über die ganze Breite
    huelle = document.createElement('tr'); huelle.className = 'ks-frage-zeile';
    const zelle = document.createElement('td'); zelle.colSpan = anker.children.length || 1; zelle.append(feld); huelle.append(zelle);
  }
  const zu = (ergebnis) => { huelle.remove(); document.removeEventListener('keydown', taste); fertig(ergebnis); };
  const taste = (e) => { if (e.key === 'Escape') zu(null); };
  huelle.ksZu = () => zu(null);
  ja.onclick = () => zu({grund: grund ? grund.value.slice(0, 200) : ''});
  nein.onclick = () => zu(null);
  document.addEventListener('keydown', taste);
  if (anker && anker.parentNode) anker.insertAdjacentElement('afterend', huelle); else document.body.append(huelle);
  if (feld.scrollIntoView) feld.scrollIntoView({block: 'nearest'});
  (grund || nein).focus();
});
