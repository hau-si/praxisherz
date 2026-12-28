'use strict';
// „Unterwegs“ ohne Netz öffnen: Der Service Worker hält nur die Dateien der Hülle bereit (feste Liste). Alles andere, vor allem /unterwegs/api/…, rührt er nicht an:
// Patientendaten kommen nie in seinen Speicher. Die Fassung ist der Prüfwert aller Dateien, der Server trägt ihn ein.
const SPEICHER = 'unterwegs-__FASSUNG__';
const HUELLE = ['/unterwegs/', '/unterwegs/app.js', '/unterwegs/app.css', '/unterwegs/manifest.webmanifest', '/unterwegs/symbol-180.png', '/unterwegs/symbol-512.png'];

// Alle oder keine, und nur echte Antworten: Während eines Updates antwortet der Server mit 503, dann bleibt die alte Fassung.
self.addEventListener('install', (e) => e.waitUntil((async () => {
  const antworten = await Promise.all(HUELLE.map((pfad) => fetch(pfad, { cache: 'no-store', credentials: 'omit' })));
  if (antworten.some((a) => a.status !== 200 || a.redirected)) throw new Error('Hülle unvollständig');
  const speicher = await caches.open(SPEICHER);
  await Promise.all(antworten.map((a, i) => speicher.put(HUELLE[i], a)));
})()));

self.addEventListener('activate', (e) => e.waitUntil((async () => {
  for (const name of await caches.keys()) if (name.startsWith('unterwegs-') && name !== SPEICHER) await caches.delete(name);
  await self.clients.claim();
})()));

// Eine neue Fassung übernimmt erst, wenn die Seite es sagt (auf dem Codebild), nie während jemand schreibt.
self.addEventListener('message', (e) => { if (e.data === 'uebernehmen') self.skipWaiting(); });

self.addEventListener('fetch', (e) => {
  const u = new URL(e.request.url);
  if (e.request.method !== 'GET' || u.origin !== self.location.origin || !HUELLE.includes(u.pathname)) return;
  e.respondWith((async () => (await (await caches.open(SPEICHER)).match(u.pathname)) || fetch(e.request))());
});
