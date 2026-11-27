/* BizPage service worker (V05): installable pages + offline menu/hours.
 * Pages: network-first with cache fallback. Images & assets: stale-while-revalidate. Never caches APIs or the CMS. */
const VERSION = 'bizpage-v1';
const PAGES = `${VERSION}-pages`;
const STATIC = `${VERSION}-static`;

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => !k.startsWith(VERSION)).map((k) => caches.delete(k))))
    .then(() => self.clients.claim()));
});

self.addEventListener('fetch', (e) => {
  const req = e.request;
  const url = new URL(req.url);
  if (req.method !== 'GET' || url.origin !== location.origin) return;
  if (/^\/(api|dashboard|admin|auth|login|logout|preview|billing|webhooks|internal)\b/.test(url.pathname)) return;

  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).then((res) => {
      if (res.ok) { const copy = res.clone(); caches.open(PAGES).then((c) => c.put(url.pathname, copy)); }
      return res;
    }).catch(() => caches.match(url.pathname).then((r) => r || new Response('<h1>You are offline</h1><p>Open this page once while online to save it for offline use.</p>', { headers: { 'Content-Type': 'text/html' } }))));
    return;
  }
  if (/^\/(uploads|assets)\//.test(url.pathname) || /\/icon-\d+\.png$/.test(url.pathname)) {
    e.respondWith(caches.open(STATIC).then((c) => c.match(req).then((hit) => {
      const net = fetch(req).then((res) => { if (res.ok) c.put(req, res.clone()); return res; }).catch(() => hit);
      return hit || net;
    })));
  }
});

/* V06 Web Push: show alerts for new offers & events, and open the page when tapped. */
self.addEventListener('push', (e) => {
  let data = {};
  try { data = e.data ? e.data.json() : {}; } catch (_) { data = { title: 'Update from BizPage', body: e.data ? e.data.text() : '' }; }
  const title = String(data.title || 'Update from BizPage').slice(0, 100);
  e.waitUntil(self.registration.showNotification(title, {
    body: String(data.body || '').slice(0, 240),
    tag: data.tag || undefined,
    data: { url: data.url || '/' },
    icon: data.icon || undefined,
  }));
});

self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const url = (e.notification.data && e.notification.data.url) || '/';
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
    for (const c of list) { if (c.url === url && 'focus' in c) return c.focus(); }
    return self.clients.openWindow(url);
  }));
});
