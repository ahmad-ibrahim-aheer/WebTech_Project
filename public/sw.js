/* CampusOne service worker.
 *
 * - Keeps the app shell (stylesheet, script, logo and icons) in a cache so pages open quickly.
 * - Shows offline.html when a page cannot be reached.
 * - Never caches pages, API responses, photos or downloads: they contain personal data, and nothing
 *   private should stay on a shared computer after the user signs out.
 *
 * Change VERSION whenever this file or the precached files change.
 */
const VERSION = 'campusone-v3';
const SHELL = VERSION + '-shell';
const ASSETS = VERSION + '-assets';
const PRECACHE = [
  'offline.html',
  'manifest.webmanifest',
  'assets/brand/favicon.svg',
  'assets/brand/icon-192.png',
  'assets/brand/icon-512.png',
  'assets/brand/campusone-symbol-light.svg',
];

const inScope = (path) => new URL(path, self.registration.scope).href;
const assetsPath = new URL('assets/', self.registration.scope).pathname;

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(SHELL)
      .then((cache) => cache.addAll(PRECACHE.map(inScope)))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((key) => !key.startsWith(VERSION)).map((key) => caches.delete(key))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const request = event.request;
  if (request.method !== 'GET') return;
  const url = new URL(request.url);

  // Pages: always from the network; the offline page when that fails.
  if (request.mode === 'navigate') {
    event.respondWith(fetch(request).catch(() => caches.match(inScope('offline.html'))));
    return;
  }

  // Static files: cache first. Their URLs carry a ?v= version, so a changed file is a new URL.
  if (url.origin === self.location.origin && url.pathname.startsWith(assetsPath)) {
    event.respondWith(fromCacheOrNetwork(request, url));
  }
  // Everything else (API, photos, downloads, other sites) goes straight to the network.
});

async function fromCacheOrNetwork(request, url) {
  const cached = await caches.match(request);
  if (cached) return cached;
  const response = await fetch(request);
  if (response.ok) {
    const cache = await caches.open(ASSETS);
    // Drop older versions of the same file before keeping the new one.
    const old = await cache.keys();
    await Promise.all(old.filter((r) => new URL(r.url).pathname === url.pathname).map((r) => cache.delete(r)));
    await cache.put(request, response.clone());
  }
  return response;
}
