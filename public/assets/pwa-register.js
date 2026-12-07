(() => {
  'use strict';

  if (!('serviceWorker' in navigator)) {
    return;
  }

  const meta = document.querySelector('meta[name="forwext-sw-url"]');
  const swUrl = meta instanceof HTMLMetaElement && meta.content !== '' ? meta.content : '/sw.js';

  window.addEventListener('load', () => {
    navigator.serviceWorker.register(swUrl).catch(() => undefined);
  });
})();
