// Kalender: „Namen ausblenden“. Läuft im Kopf der Seite vor dem ersten Zeichnen, damit nie ein Name kurz aufblitzt. Gilt nur in diesem Tab; der Rest steht in kalender.js und kalender.css.
try { if (sessionStorage.getItem('ph-kal-namen') === 'aus') document.documentElement.classList.add('kal-ohne-namen'); } catch (e) { /* ohne sessionStorage: Namen bleiben zu sehen */ }
