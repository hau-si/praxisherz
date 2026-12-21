'use strict';

// Hilfetexte werden nie abgeschnitten (Wunsch des Nutzers 21.12.2026): alle drei Arten – „?“-Knopf (.hilfe-knopf mit data-hilfe), .hilfe mit
// data-tip und .tip mit .tip-box – zeigt eine einzige Sprechblase über allem (popover, oberste Ebene). Sie liegt nie in einem Kasten mit
// verstecktem Rand, weicht am Bildschirmrand aus, klappt bei Bedarf nach oben und rollt bei sehr langem Text in sich.
// Dieser Block steht gleichlautend in core.js und in modules/kasse/public/assets/tipfit.js (Kasse im iframe ohne core.js; Test vergleicht).
(function () {
  if (window.phTips) return;
  window.phTips = true;
  document.documentElement.classList.add('ph-tips');
  const RAND = 10;
  let blase = null, anker = null, fest = false, uhr = 0;
  const art = (el) => el && el.closest ? el.closest('.hilfe-knopf[data-hilfe], .hilfe[data-tip], .tip') : null;
  const zu = () => {
    clearTimeout(uhr);
    if (anker && anker.matches('.hilfe-knopf')) anker.setAttribute('aria-expanded', 'false');
    if (blase) blase.remove();
    blase = null; anker = null; fest = false;
  };
  const legen = () => {
    if (!blase) return;
    const vw = document.documentElement.clientWidth, vh = window.innerHeight, a = anker.getBoundingClientRect();
    if (!anker.isConnected || a.width === 0 || a.bottom < 0 || a.top > vh) { zu(); return; }
    const unten = vh - a.bottom - 8 - RAND, oben = a.top - 8 - RAND;
    blase.style.maxHeight = 'none';
    const hoch = blase.offsetHeight, nachOben = hoch > unten && oben > unten;
    blase.style.maxHeight = Math.max(60, nachOben ? oben : unten) + 'px';
    blase.style.left = Math.round(Math.max(RAND, Math.min(a.left + a.width / 2 - blase.offsetWidth / 2, vw - blase.offsetWidth - RAND))) + 'px';
    blase.style.top = Math.round(nachOben ? a.top - 8 - blase.offsetHeight : a.bottom + 8) + 'px';
  };
  const auf = (el, bleibt) => {
    if (anker === el && blase) { fest = fest || bleibt; return; }
    zu();
    blase = document.createElement('div');
    blase.className = 'ph-blase'; blase.setAttribute('role', 'note');
    const kasten = el.classList.contains('tip') ? el.querySelector('.tip-box') : null;
    if (kasten) Array.prototype.forEach.call(kasten.childNodes, (n) => blase.appendChild(n.cloneNode(true)));
    else blase.textContent = el.getAttribute('data-hilfe') || el.getAttribute('data-tip') || '';
    if (!blase.textContent.trim()) { blase = null; return; }
    anker = el; fest = !!bleibt;
    (el.closest('dialog[open]') || document.body).appendChild(blase);
    if (blase.showPopover) { blase.setAttribute('popover', 'manual'); try { blase.showPopover(); } catch (e) { /* dann als festes Feld über der Seite */ } }
    blase.addEventListener('mouseenter', () => clearTimeout(uhr));
    blase.addEventListener('mouseleave', spaeter);
    if (el.matches('.hilfe-knopf')) el.setAttribute('aria-expanded', 'true');
    legen();
  };
  function spaeter() { clearTimeout(uhr); uhr = setTimeout(() => { if (!fest) zu(); }, 180); }
  document.addEventListener('mouseover', (e) => { const t = art(e.target); if (t && !t.matches('.hilfe-knopf') && !fest) { clearTimeout(uhr); auf(t, false); } });
  document.addEventListener('mouseout', (e) => { if (blase && !fest && art(e.target) === anker) spaeter(); });
  document.addEventListener('focusin', (e) => { const t = art(e.target); if (t && !t.matches('.hilfe-knopf') && !fest) auf(t, false); });
  document.addEventListener('focusout', (e) => { if (blase && !fest && art(e.target) === anker) spaeter(); });
  document.addEventListener('click', (e) => {
    if (blase && blase.contains(e.target)) return;
    const t = art(e.target);
    if (!t) { zu(); return; }
    e.preventDefault();
    if (t.matches('.hilfe-knopf')) e.stopPropagation();
    if (anker === t && fest) zu(); else auf(t, true);
  }, true);
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') zu(); });
  window.addEventListener('scroll', (e) => { if (blase && e.target !== blase) legen(); }, true);
  window.addEventListener('resize', legen);
})();
