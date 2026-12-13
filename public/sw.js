// ============================================================
// GNN Service Worker - Local Device Cache (IndexedDB + CacheAPI)
// Versi: 2.0 | Good News Nusantara
// Strategi: Cache-First untuk aset statis, Stale-While-Revalidate
// untuk API data, Network-First untuk navigasi HTML
// ============================================================

const CACHE_VERSION = 'gnn-v2.5';
const STATIC_CACHE = `${CACHE_VERSION}-static`;
const API_CACHE    = `${CACHE_VERSION}-api`;
const IMAGE_CACHE  = `${CACHE_VERSION}-images`;
const FONT_CACHE   = `${CACHE_VERSION}-fonts`;

// TTL (Time-To-Live) dalam milidetik
const TTL = {
  api:    5 * 60 * 1000,            // API data: 5 menit
  images: 24 * 60 * 60 * 1000,     // Gambar: 24 jam
  fonts:  30 * 24 * 60 * 60 * 1000, // Font: 30 hari
  static: 7  * 24 * 60 * 60 * 1000, // Aset statis: 7 hari
};

// Aset statis aman untuk di-precache (jangan precache '/' agar warmup/error HTML tidak pernah tersimpan)
const PRECACHE_ASSETS = [
  '/favicon.png',
];

function isWarmupOrDevHtml(text) {
  return (
    text.includes('warmup_start_time') ||
    text.includes('__aistudio_warmup_failed') ||
    text.includes('/@vite/client')
  );
}

// ============================================================
// INSTALL - Pre-cache aset penting
// ============================================================
self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(STATIC_CACHE)
      .then(async (cache) => {
        try {
          await cache.addAll(PRECACHE_ASSETS);
        } catch (err) {
          console.warn('[SW GNN] Pre-cache sebagian gagal (normal):', err);
        }
      })
      .then(() => self.skipWaiting())
  );
});

// ============================================================
// ACTIVATE - Bersihkan cache versi lama (termasuk gnn-v2.4)
// ============================================================
self.addEventListener('activate', (event) => {
  const VALID = [STATIC_CACHE, API_CACHE, IMAGE_CACHE, FONT_CACHE];
  event.waitUntil(
    caches.keys()
      .then((all) =>
        Promise.all(
          all.filter((n) => n.startsWith('gnn-') && !VALID.includes(n))
             .map((n) => { console.log('[SW GNN] Hapus cache lama:', n); return caches.delete(n); })
        )
      )
      .then(() => self.clients.claim())
  );
});

// ============================================================
// FETCH - Routing & Caching Strategy
// ============================================================
self.addEventListener('fetch', (event) => {
  const { request } = event;
  const url = new URL(request.url);

  // Abaikan non-GET, extension, websocket, dan endpoint internal dev/platform
  if (request.method !== 'GET') return;
  if (url.protocol === 'chrome-extension:') return;
  if (url.protocol === 'ws:' || url.protocol === 'wss:') return;
  if (
    url.pathname === '/sw.js' ||
    url.pathname === '/health' ||
    url.pathname === '/warmup.html' ||
    url.pathname.startsWith('/_aistudio-') ||
    url.pathname.startsWith('/__aistudio_') ||
    url.pathname.startsWith('/@') ||
    url.pathname.startsWith('/src/') ||
    url.pathname.startsWith('/node_modules/')
  ) {
    return;
  }

  // ---- FONT: Cache-First 30 hari ----
  if (url.hostname === 'fonts.googleapis.com' || url.hostname === 'fonts.gstatic.com') {
    event.respondWith(cacheFirst(request, FONT_CACHE, TTL.fonts));
    return;
  }

  // ---- API GNN: Stale-While-Revalidate ----
  if (url.pathname.startsWith('/api/')) {
    const SKIP = ['/like','/comment','/generate','/login','/register',
                  '/save','/delete','/update','/upload','/gentsight/join'];
    if (SKIP.some((s) => url.pathname.includes(s))) return;

    event.respondWith(staleWhileRevalidate(request, API_CACHE, TTL.api));
    return;
  }

  // ---- GAMBAR: Cache-First 24 jam ----
  if (
    request.destination === 'image' ||
    /\.(png|jpg|jpeg|webp|gif|svg|ico)(\?.*)?$/i.test(url.pathname)
  ) {
    event.respondWith(cacheFirst(request, IMAGE_CACHE, TTL.images));
    return;
  }

  // ---- ASET STATIS PRODUCTION BER-HASH (/assets/*): Cache-First 7 hari ----
  if (
    url.pathname.startsWith('/assets/') &&
    /\.(js|css|woff2?|ttf|eot)(\?.*)?$/i.test(url.pathname)
  ) {
    event.respondWith(cacheFirst(request, STATIC_CACHE, TTL.static));
    return;
  }

  // ---- NAVIGASI HTML: Network-First (hindari cache halaman warmup/error) ----
  if (request.mode === 'navigate') {
    event.respondWith(networkFirstWithFallback(request));
    return;
  }
});

// ============================================================
// STRATEGY: Cache-First
// ============================================================
async function cacheFirst(request, cacheName, ttl) {
  const cache  = await caches.open(cacheName);
  const cached = await cache.match(request);

  if (cached) {
    const ts = cached.headers.get('sw-cached-at');
    if (ts && (Date.now() - parseInt(ts, 10)) < ttl) {
      return cached;
    }
  }

  try {
    const network = await fetch(request);
    if (network.ok || network.status === 0) {
      await cache.put(request, stampResponse(network.clone()));
    }
    return network;
  } catch {
    if (cached) return cached;
    return new Response('', { status: 503 });
  }
}

// ============================================================
// STRATEGY: Stale-While-Revalidate
// ============================================================
async function staleWhileRevalidate(request, cacheName, ttl) {
  const cache  = await caches.open(cacheName);
  const cached = await cache.match(request);

  const refresh = () =>
    fetch(request).then((r) => {
      if (r.ok) cache.put(request, stampResponse(r.clone()));
      return r;
    }).catch(() => null);

  if (cached) {
    const ts      = cached.headers.get('sw-cached-at');
    const expired = !ts || (Date.now() - parseInt(ts, 10)) > ttl;
    if (expired) refresh();
    return cached;
  }

  return (await refresh()) || new Response('{}', {
    status: 503,
    headers: { 'Content-Type': 'application/json' },
  });
}

// ============================================================
// STRATEGY: Network-First + SPA fallback offline (tanpa cache warmup)
// ============================================================
async function networkFirstWithFallback(request) {
  try {
    const r = await fetch(request);
    if (r.ok) {
      const contentType = r.headers.get('content-type') || '';
      if (contentType.includes('text/html')) {
        const html = await r.clone().text();
        if (!isWarmupOrDevHtml(html) && html.includes('id="root"')) {
          const cache = await caches.open(STATIC_CACHE);
          await cache.put(request, stampResponse(r.clone()));
        }
      }
    }
    return r;
  } catch {
    const cache    = await caches.open(STATIC_CACHE);
    const fallback = await cache.match('/') || await cache.match('/index.html');
    return fallback || new Response(
      `<!DOCTYPE html><html lang="id"><body style="font-family:sans-serif;padding:40px;text-align:center">
        <h2>📡 GNN — Tidak ada koneksi internet</h2>
        <p>Konten terakhir masih tersedia setelah terhubung kembali.</p>
      </body></html>`,
      { headers: { 'Content-Type': 'text/html' }, status: 503 }
    );
  }
}

// ============================================================
// HELPER: Sisipkan timestamp cache ke response header
// ============================================================
function stampResponse(response) {
  const headers = new Headers(response.headers);
  headers.set('sw-cached-at', String(Date.now()));
  return new Response(response.body, {
    status:     response.status,
    statusText: response.statusText,
    headers,
  });
}

// ============================================================
// MESSAGE: Perintah dari App (clear cache, skip waiting)
// ============================================================
self.addEventListener('message', (event) => {
  switch (event.data?.type) {
    case 'SKIP_WAITING':
      self.skipWaiting();
      break;

    case 'CLEAR_API_CACHE':
      caches.delete(API_CACHE).then(() =>
        console.log('[SW GNN] API cache dikosongkan')
      );
      break;

    case 'CLEAR_ALL_CACHE':
      caches.keys().then((keys) => Promise.all(keys.map((k) => caches.delete(k))))
        .then(() => console.log('[SW GNN] Semua cache dikosongkan'));
      break;

    case 'CACHE_STATUS':
      Promise.all([
        caches.open(API_CACHE).then((c) => c.keys()),
        caches.open(IMAGE_CACHE).then((c) => c.keys()),
        caches.open(STATIC_CACHE).then((c) => c.keys()),
        caches.open(FONT_CACHE).then((c) => c.keys()),
      ]).then(([api, img, stat, font]) => {
        event.ports[0]?.postMessage({
          api: api.length, images: img.length,
          static: stat.length, fonts: font.length,
        });
      });
      break;
  }
});
