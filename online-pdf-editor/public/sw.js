/*
 * ClientPDF service worker — makes the app work offline after first load.
 *
 * It caches the APP (HTML/JS/CSS, WASM, fonts), never user data: documents are
 * read with the File API and saved through blob: URLs, neither of which ever
 * reaches a fetch handler, and only same-origin http(s) GETs are touched here.
 *
 *  - install: precache the app shell listed in precache.json (written at build time)
 *  - large optional assets (pdf.js CMaps, OCR engine and language data) are cached on first use
 *  - navigations: network first, falling back to the cached shell
 */
const SHELL_PREFIX = 'clientpdf-shell-';
const RUNTIME = 'clientpdf-runtime-v1';
const LAZY = ['/pdfjs/', '/tesseract/'];

self.addEventListener('install', (event) => {
  event.waitUntil(
    (async () => {
      const res = await fetch(new URL('precache.json', self.registration.scope), { cache: 'no-store' });
      const { version, files } = await res.json();
      const cache = await caches.open(SHELL_PREFIX + version);
      await cache.addAll(files.map((f) => new URL(f, self.registration.scope).href));
      await self.skipWaiting();
    })(),
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    (async () => {
      const keys = await caches.keys();
      const newest = keys.filter((k) => k.startsWith(SHELL_PREFIX)).sort().slice(-1)[0];
      for (const key of keys) {
        const staleShell = key.startsWith(SHELL_PREFIX) && key !== newest;
        const staleRuntime = key.startsWith('clientpdf-runtime-') && key !== RUNTIME;
        if (staleShell || staleRuntime) await caches.delete(key);
      }
      await self.clients.claim();
    })(),
  );
});

const fromCache = (request) => caches.match(request, { ignoreSearch: true, ignoreVary: true });

self.addEventListener('fetch', (event) => {
  const { request } = event;
  const url = new URL(request.url);
  if (request.method !== 'GET' || url.origin !== self.location.origin || !/^https?:$/.test(url.protocol)) return;

  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request).catch(
        async () =>
          (await fromCache(new URL('index.html', self.registration.scope))) ??
          (await fromCache(new URL('./', self.registration.scope))) ??
          Response.error(),
      ),
    );
    return;
  }

  const lazy = LAZY.some((p) => url.pathname.includes(p));
  event.respondWith(
    (async () => {
      const cached = await fromCache(request);
      if (cached) return cached;
      const response = await fetch(request);
      if (lazy && response.ok) (await caches.open(RUNTIME)).put(request, response.clone());
      return response;
    })(),
  );
});
