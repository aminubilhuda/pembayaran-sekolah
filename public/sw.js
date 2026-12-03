const STATIC_CACHE = 'sipay-static-v1';
const HTML_CACHE = 'sipay-html-v1';
const INERTIA_CACHE = 'sipay-inertia-json-v1';

const APP_SHELL_URLS = [
    '/manifest.webmanifest',
    '/icons/icon-192.svg',
    '/icons/icon-512.svg',
];

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(STATIC_CACHE);
        const urlsToPrecache = new Set(APP_SHELL_URLS);

        try {
            const manifestRes = await fetch('/build/manifest.json', { cache: 'no-cache' });
            if (manifestRes.ok) {
                const manifest = await manifestRes.json();
                for (const entry of Object.values(manifest)) {
                    if (entry && typeof entry === 'object') {
                        if (entry.file) urlsToPrecache.add(`/build/${entry.file}`);
                        if (Array.isArray(entry.css)) {
                            entry.css.forEach((c) => urlsToPrecache.add(`/build/${c}`));
                        }
                        if (Array.isArray(entry.assets)) {
                            entry.assets.forEach((a) => urlsToPrecache.add(`/build/${a}`));
                        }
                    }
                }
            }
        } catch (_) {
            // Dev mode or manifest unavailable: runtime caching will still populate assets
        }

        await Promise.allSettled(
            Array.from(urlsToPrecache).map((url) =>
                cache.add(url).catch(() => null)
            )
        );
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', (event) => {
    const valid = new Set([STATIC_CACHE, HTML_CACHE, INERTIA_CACHE]);
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(
            keys.filter((k) => !valid.has(k)).map((k) => caches.delete(k))
        );
        await self.clients.claim();
    })());
});

function isExcludedPath(pathname) {
    if (pathname.startsWith('/api/offline/')) return true;
    if (pathname === '/logout') return true;
    if (pathname.startsWith('/verifikasi-kuitansi/')) return true;
    if (pathname.startsWith('/pengaturan/backup/')) return true;
    if (/^\/pembayaran\/\d+\/(kuitansi|bukti)/.test(pathname)) return true;
    return false;
}

function fetchWithTimeout(request, timeoutMs = 4000) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), timeoutMs);
    return fetch(request, { signal: controller.signal }).finally(() => clearTimeout(timer));
}

function offlineFallbackHtml() {
    return new Response(
        `<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Mode Offline — SIPAY SMKAN</title>
<style>
  body { font-family: system-ui, -apple-system, sans-serif; background: #F5F7FA; color: #111827; display: flex; min-height: 100vh; align-items: center; justify-content: center; margin: 0; padding: 24px; }
  .card { background: #fff; border: 1px solid #E5E7EB; border-radius: 16px; max-width: 440px; padding: 28px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); text-align: center; }
  h1 { font-size: 18px; margin: 0 0 8px; }
  p { font-size: 13px; color: #4B5563; line-height: 1.5; margin: 0 0 18px; }
  .actions { display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; }
  a, button { padding: 10px 16px; border-radius: 10px; font-size: 13px; font-weight: 600; text-decoration: none; cursor: pointer; border: none; }
  .primary { background: #2563EB; color: #fff; }
  .secondary { background: #F3F4F6; color: #111827; }
</style>
</head>
<body>
  <div class="card">
    <h1>Halaman Belum Tersimpan untuk Offline</h1>
    <p>Koneksi ke server SIPAY SMKAN sedang terputus dan halaman ini belum pernah dibuka saat online. Buka kembali Kasir Pembayaran yang sudah di-cache atau coba muat ulang.</p>
    <div class="actions">
      <a href="/pembayaran/kasir" class="primary">Buka Kasir Offline</a>
      <button class="secondary" onclick="location.reload()">Coba Muat Ulang</button>
    </div>
  </div>
</body>
</html>`,
        { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
    );
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;
    if (isExcludedPath(url.pathname)) return;

    // 1. Static assets (/build/*, /icons/*, manifest): Cache-First
    if (
        url.pathname.startsWith('/build/') ||
        url.pathname.startsWith('/icons/') ||
        url.pathname === '/manifest.webmanifest'
    ) {
        event.respondWith((async () => {
            const cache = await caches.open(STATIC_CACHE);
            const cached = await cache.match(request);
            if (cached) return cached;
            const res = await fetch(request);
            if (res.ok) {
                cache.put(request, res.clone());
            }
            return res;
        })());
        return;
    }

    // 2. Browser HTML navigation (F5 / URL bar) -> Dedicated HTML_CACHE (NEVER share with X-Inertia JSON!)
    if (request.mode === 'navigate') {
        const cacheKey = url.pathname + url.search;
        event.respondWith((async () => {
            const htmlCache = await caches.open(HTML_CACHE);
            try {
                const res = await fetchWithTimeout(request, 4500);
                const ctype = res.headers.get('content-type') || '';
                if (res.ok && ctype.includes('text/html')) {
                    htmlCache.put(cacheKey, res.clone());
                }
                return res;
            } catch (_) {
                return (
                    (await htmlCache.match(cacheKey)) ||
                    (await htmlCache.match(url.pathname)) ||
                    (await htmlCache.match('/pembayaran/kasir')) ||
                    (await htmlCache.match('/')) ||
                    (await htmlCache.match('/portal')) ||
                    offlineFallbackHtml()
                );
            }
        })());
        return;
    }

    // 3. Inertia XHR GET requests -> Dedicated INERTIA_CACHE (NEVER mixed with HTML_CACHE)
    if (request.headers.get('X-Inertia') === 'true') {
        const cacheKey = url.pathname + url.search;
        event.respondWith((async () => {
            const jsonCache = await caches.open(INERTIA_CACHE);
            try {
                const res = await fetchWithTimeout(request, 4500);
                const ctype = res.headers.get('content-type') || '';
                if (res.ok && ctype.includes('application/json')) {
                    jsonCache.put(cacheKey, res.clone());
                }
                return res;
            } catch (_) {
                const fallback =
                    (await jsonCache.match(cacheKey)) ||
                    (await jsonCache.match(url.pathname));
                if (fallback) return fallback;
                throw new Error('Offline: halaman SPA tidak ada di cache.');
            }
        })());
    }
});
