(() => {
  'use strict';

  const root = document.documentElement;
  const loader = document.querySelector('[data-page-loader]');
  if (!loader) return;

  const startedAt = performance.now();
  let leavingPage = false;
  // A stalled external resource must not leave the initial page covered forever.
  const initialLoadFailsafe = window.setTimeout(() => hide(), 4000);

  const show = () => {
    root.classList.add('fx-loader-active');
    loader.setAttribute('aria-hidden', 'false');
  };

  const hide = () => {
    root.classList.remove('fx-loader-active');
    loader.setAttribute('aria-hidden', 'true');
  };

  const finishInitialLoad = () => {
    window.clearTimeout(initialLoadFailsafe);
    const minimumVisibleMs = 420;
    const remaining = Math.max(0, minimumVisibleMs - (performance.now() - startedAt));
    window.setTimeout(hide, remaining);
  };

  if (document.readyState === 'complete') finishInitialLoad();
  else window.addEventListener('load', finishInitialLoad, { once: true });

  window.addEventListener('pageshow', (event) => {
    if (event.persisted) hide();
  });

  document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const target = event.target instanceof Element ? event.target : null;
    const link = target?.closest('a[href]');
    if (!link || link.hasAttribute('download') || link.hasAttribute('data-no-page-loader')) return;
    const targetName = (link.getAttribute('target') || '').toLowerCase();
    if (targetName !== '' && targetName !== '_self') return;

    let destination;
    try {
      destination = new URL(link.href, window.location.href);
    } catch {
      return;
    }
    if (destination.origin !== window.location.origin) return;
    if (destination.pathname === window.location.pathname && destination.search === window.location.search) return;
    if (destination.href === window.location.href) return;
    show();
  });

  document.addEventListener('submit', (event) => {
    if (event.defaultPrevented || !(event.target instanceof HTMLFormElement)) return;
    const form = event.target;
    if (form.hasAttribute('data-no-page-loader') || (form.getAttribute('target') || '').toLowerCase() === '_blank') return;
    const method = (form.getAttribute('method') || 'get').toLowerCase();
    if (method === 'dialog') return;
    show();
  });

  window.addEventListener('beforeunload', () => {
    show();
    window.setTimeout(() => {
      if (!leavingPage) hide();
    }, 2500);
  });

  window.addEventListener('pagehide', () => {
    // Also cover history traversal and scripted navigations that may skip
    // beforeunload; pages restored from the back/forward cache are hidden by
    // the pageshow handler above.
    show();
    leavingPage = true;
  }, { once: true });
})();
