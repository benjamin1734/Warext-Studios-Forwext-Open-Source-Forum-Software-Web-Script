(() => {
  'use strict';

  const VERSION = 'forwext-1.0.921';
  const isEnglish = /^en(?:-|$)/i.test(self.navigator.language || '');
  const offlineTitle = isEnglish ? 'Offline · Forwext' : 'Çevrimdışı · Forwext';
  const offlineHeading = isEnglish ? 'No connection / Offline' : 'Bağlantı yok / Çevrimdışı';
  const offlineMessage = isEnglish
    ? 'A network connection could not be established. Check your internet connection and try again.'
    : 'Şu anda ağ bağlantısı kurulamadı. İnternet bağlantınızı kontrol edip sayfayı yeniden deneyin.';
  const retryLabel = isEnglish ? 'Try again' : 'Tekrar dene';
  const STATIC_CACHE = `${VERSION}-static`;
  const OFFLINE_FALLBACK = `<!doctype html>
<html lang="${isEnglish ? 'en' : 'tr'}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#10251a">
  <title>${offlineTitle}</title>
  <style>
    *{box-sizing:border-box}
    body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f3f7f4;color:#21342a;font:15px/1.6 system-ui,-apple-system,Segoe UI,sans-serif}
    main{width:min(520px,100%);padding:28px;border:1px solid #dce8df;border-radius:16px;background:#fff;box-shadow:0 22px 65px rgba(20,55,34,.12)}
    h1{margin:0 0 8px;font-size:22px;color:#10251a}
    p{margin:0 0 16px;color:#53665a}
    a{display:inline-flex;align-items:center;padding:9px 14px;border-radius:9px;background:#168b55;color:#fff;text-decoration:none;font-weight:700}
    @media(prefers-color-scheme:dark){body{background:#0b120e;color:#e8f0eb}main{background:#111a15;border-color:#293a30;box-shadow:0 22px 65px rgba(0,0,0,.32)}h1{color:#e8f0eb}p{color:#b1c0b6}}
  </style>
</head>
<body>
  <main role="status">
    <h1>${offlineHeading}</h1>
    <p>${offlineMessage}</p>
    <a href="">${retryLabel}</a>
  </main>
</body>
</html>`;

  const scopeUrl = new URL(self.registration.scope);
  const basePath = scopeUrl.pathname.replace(/\/$/, '');
  const asset = (path) => `${basePath}${path}`;

  const PRECACHE_ASSETS = [
    asset('/assets/site-base.css'),
    asset('/assets/site-components.css'),
    asset('/assets/site-pages.css'),
    asset('/assets/page-loader.css'),
    asset('/assets/forwext-icon.svg'),
    asset('/assets/forwext-brand.svg'),
  ];

  self.addEventListener('install', (event) => {
    event.waitUntil(
      caches.open(STATIC_CACHE)
        .then((cache) => cache.addAll(PRECACHE_ASSETS))
        .catch(() => undefined)
        .then(() => self.skipWaiting())
    );
  });

  self.addEventListener('activate', (event) => {
    event.waitUntil(
      caches.keys()
        .then((keys) => Promise.all(
          keys
            .filter((key) => key.startsWith('forwext-') && key !== STATIC_CACHE)
            .map((key) => caches.delete(key))
        ))
        .then(() => self.clients.claim())
    );
  });

  self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') {
      return;
    }

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
      return;
    }

    const relativePath = basePath !== '' && url.pathname.startsWith(basePath)
      ? url.pathname.slice(basePath.length)
      : url.pathname;

    if (relativePath.startsWith('/assets/')) {
      event.respondWith(
        caches.match(request).then((cached) => {
          const networkFetch = fetch(request)
            .then((response) => {
              if (response.ok) {
                const clone = response.clone();
                caches.open(STATIC_CACHE).then((cache) => cache.put(request, clone)).catch(() => undefined);
              }
              return response;
            })
            .catch(() => cached);
          return cached || networkFetch;
        })
      );
      return;
    }

    if (request.mode === 'navigate') {
      event.respondWith(
        fetch(request).catch(() => new Response(OFFLINE_FALLBACK, {
          status: 503,
          headers: { 'Content-Type': 'text/html; charset=UTF-8', 'Cache-Control': 'no-store' },
        }))
      );
    }
  });
})();
