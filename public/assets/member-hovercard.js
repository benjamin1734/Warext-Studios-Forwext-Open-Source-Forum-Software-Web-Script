(() => {
  'use strict';

  const currentScript = document.currentScript instanceof HTMLScriptElement
    ? document.currentScript
    : document.querySelector('script[data-forwext-member-hovercards]');
  const scriptUrl = currentScript?.src ? new URL(currentScript.src, location.href) : null;
  const suffix = '/assets/member-hovercard.js';
  const configuredBasePath = currentScript?.dataset.forwextBasePath;
  const basePath = typeof configuredBasePath === 'string'
    ? configuredBasePath.replace(/\/$/, '')
    : scriptUrl?.pathname.endsWith(suffix)
    ? scriptUrl.pathname.slice(0, -suffix.length)
    : '';
  const layer = document.createElement('div');
  layer.className = 'member-hovercard-layer';
  layer.hidden = true;
  layer.setAttribute('data-member-hovercard-layer', '');
  document.body.append(layer);

  let trigger = null;
  let touchRevealedAnchor = null;
  let hideTimer = 0;
  let openTimer = 0;
  let requestId = 0;

  const cancelHide = () => {
    window.clearTimeout(hideTimer);
    hideTimer = 0;
  };

  const profileUsernameFor = (anchor) => {
    try {
      const profileUrl = new URL(anchor.href, location.href);
      if (profileUrl.origin !== location.origin) return null;
      const path = profileUrl.pathname;
      const localPath = basePath && path.startsWith(`${basePath}/`)
        ? path.slice(basePath.length)
        : path;
      // Profile links appear in shared UI fragments and marketplace cards.
      // Both the canonical member URL and the seller storefront identify the
      // same account, so hovering either name/avatar opens the same member card.
      const memberMatch = localPath.match(/^\/members\/([^/]+)(?:\/.*)?$/);
      const sellerMatch = localPath.match(/^\/marketplace\/sellers\/([^/]+)(?:\/.*)?$/);
      const match = memberMatch || sellerMatch;
      if (!match) return null;
      const name = decodeURIComponent(match[1]);
      return name && (sellerMatch || !['online', 'staff', 'leaderboard'].includes(name.toLowerCase())) ? name : null;
    } catch (_) {
      return null;
    }
  };

  const usernameFor = (anchor) => {
    const explicitUsername = anchor.dataset.memberUsername;
    const profileUsername = profileUsernameFor(anchor);
    if (anchor.hasAttribute('data-member-hovercard-trigger')
      && explicitUsername && explicitUsername.length <= 64
      && profileUsername?.toLocaleLowerCase() === explicitUsername.toLocaleLowerCase()) {
      return explicitUsername;
    }
    return profileUsername;
  };

  // Keep avatar and username links consistent across shared widgets, pages,
  // and content inserted after initial page load.
  const enhanceProfileLinks = (root) => {
    const anchors = [];
    if (root instanceof HTMLAnchorElement) anchors.push(root);
    if (root instanceof Element || root instanceof Document) {
      anchors.push(...root.querySelectorAll('a[href]'));
    }
    for (const anchor of anchors) {
      const username = profileUsernameFor(anchor);
      if (!username) continue;
      anchor.setAttribute('data-member-hovercard-trigger', '');
      if (!anchor.dataset.memberUsername) anchor.dataset.memberUsername = username;
      anchor.setAttribute('aria-haspopup', 'dialog');
      if (!anchor.hasAttribute('aria-expanded')) anchor.setAttribute('aria-expanded', 'false');
    }
  };

  enhanceProfileLinks(document);
  new MutationObserver((records) => {
    for (const record of records) {
      for (const node of record.addedNodes) {
        if (node instanceof Element) enhanceProfileLinks(node);
      }
    }
  }).observe(document.documentElement, { childList: true, subtree: true });

  const anchorFor = (target) => {
    if (!(target instanceof Element)) return null;
    const anchor = target.closest('a[href]');
    return anchor instanceof HTMLAnchorElement && usernameFor(anchor) ? anchor : null;
  };

  const position = () => {
    if (!trigger || layer.hidden) return;
    const rect = trigger.getBoundingClientRect();
    // Position against the rendered width: the stylesheet may narrow the card
    // on small screens or allow it to grow to its full desktop width.
    const measuredWidth = layer.getBoundingClientRect().width;
    const width = Math.min(measuredWidth || 550, window.innerWidth - 24);
    const left = Math.max(12, Math.min(rect.left, window.innerWidth - width - 12));
    const below = rect.bottom + 10;
    const height = layer.offsetHeight || 330;
    const top = below + height <= window.innerHeight - 12
      ? below
      : Math.max(12, rect.top - height - 10);
    layer.style.left = `${left}px`;
    layer.style.top = `${top}px`;
  };

  const close = (restoreFocus = false) => {
    window.clearTimeout(openTimer);
    window.clearTimeout(hideTimer);
    openTimer = hideTimer = 0;
    requestId += 1;
    if (trigger) {
      trigger.setAttribute('aria-expanded', 'false');
      trigger.removeAttribute('aria-controls');
      if (restoreFocus) trigger.focus();
    }
    trigger = null;
    touchRevealedAnchor = null;
    layer.hidden = true;
    layer.removeAttribute('role');
    layer.removeAttribute('aria-label');
    layer.removeAttribute('aria-labelledby');
    layer.replaceChildren();
  };

  const loadCard = async (anchor, username, id, attempt = 0) => {
    try {
      const response = await fetch(`${basePath}/members/${encodeURIComponent(username)}/card`, {
        credentials: 'same-origin',
        headers: { Accept: 'text/html' },
        cache: 'no-store',
      });
      if (!response.ok) {
        const failure = new Error(`member_card_${response.status}`);
        failure.status = response.status;
        throw failure;
      }
      const html = await response.text();
      // Avatar and username are separate links. If the pointer/focus moves
      // between them while this request is in flight, keep the same member
      // request alive and render its response for the current trigger.
      if (id !== requestId || !trigger
        || usernameFor(trigger)?.toLocaleLowerCase() !== username.toLocaleLowerCase()) return;
      const parsed = new DOMParser().parseFromString(html, 'text/html');
      const card = parsed.body.querySelector('[data-member-hovercard]');
      if (!card) throw new Error('member_card_invalid');
      layer.classList.remove('is-error');
      layer.replaceChildren(document.importNode(card, true));
      const heading = layer.querySelector('[id^="member-card-name-"]');
      if (heading?.id) {
        layer.removeAttribute('aria-label');
        layer.setAttribute('aria-labelledby', heading.id);
      }
      document.dispatchEvent(new CustomEvent('forwext:content-loaded', { detail: { root: layer } }));
      position();
    } catch (failure) {
      if (id !== requestId || !trigger
        || usernameFor(trigger)?.toLocaleLowerCase() !== username.toLocaleLowerCase()) return;

      // Session middleware may renew its cookie while serving an otherwise
      // read-only member card. Retry once after allowing that response to land.
      if (attempt === 0 && failure?.status === 419) {
        window.setTimeout(() => loadCard(anchor, username, id, 1), 180);
        return;
      }

      layer.classList.add('is-error');
      const card = document.createElement('section');
      card.className = 'member-hovercard member-hovercard--error';
      card.setAttribute('data-member-hovercard', '');

      const mark = document.createElement('span');
      mark.className = 'member-hovercard-error-mark';
      mark.setAttribute('aria-hidden', 'true');
      mark.textContent = failure?.status === 404 ? '!' : '↻';

      const copy = document.createElement('div');
      copy.className = 'member-hovercard-error-copy';
      const title = document.createElement('strong');
      title.id = `member-card-fallback-${id}`;
      title.className = 'member-hovercard-error-title';
      title.textContent = failure?.status === 404 ? 'Profil bulunamadı' : 'Üye kartı açılamadı';
      const notice = document.createElement('p');
      notice.className = 'member-hovercard-error-message';
      notice.setAttribute('role', 'status');
      notice.setAttribute('aria-live', 'polite');
      notice.textContent = failure?.status === 401 || failure?.status === 403
        ? 'Üye bilgileri için oturumunu yenilemen gerekiyor.'
        : failure?.status === 404
        ? 'Bu profil artık görüntülenemiyor.'
        : 'Üye bilgileri şu anda yüklenemedi. Biraz sonra yeniden deneyebilirsin.';
      const member = document.createElement('div');
      member.className = 'member-hovercard-error-member';
      const avatar = document.createElement('img');
      avatar.className = 'member-hovercard-error-avatar';
      avatar.alt = '';
      avatar.loading = 'lazy';
      avatar.decoding = 'async';
      avatar.src = `${basePath}/members/${encodeURIComponent(username)}/avatar`;
      const initials = document.createElement('span');
      initials.className = 'member-hovercard-error-initials';
      initials.setAttribute('aria-hidden', 'true');
      initials.textContent = Array.from(username.trim())[0]?.toLocaleUpperCase() || '?';
      initials.hidden = true;
      avatar.addEventListener('load', () => { initials.hidden = true; }, { once: true });
      avatar.addEventListener('error', () => { avatar.remove(); initials.hidden = false; }, { once: true });
      const memberName = document.createElement('strong');
      memberName.className = 'member-hovercard-error-username';
      memberName.textContent = username;
      member.append(avatar, initials, memberName);
      copy.append(title, notice, member);

      const actions = document.createElement('div');
      actions.className = 'member-hovercard-error-actions';
      const retry = document.createElement('button');
      retry.className = 'member-hovercard-error-retry';
      retry.type = 'button';
      retry.textContent = 'Tekrar dene';
      retry.addEventListener('click', () => {
        retry.disabled = true;
        retry.textContent = 'Yükleniyor…';
        layer.classList.remove('is-error');
        layer.innerHTML = '<div class="member-hovercard-loading" role="status">Üye bilgileri yeniden yükleniyor…</div>';
        loadCard(anchor, username, ++requestId);
      });
      const profile = document.createElement('a');
      profile.className = 'member-hovercard-error-profile';
      profile.href = anchor.href;
      profile.textContent = 'Profili görüntüle';
      actions.append(retry, profile);
      card.append(mark, copy, actions);
      layer.replaceChildren(card);
      layer.removeAttribute('aria-label');
      layer.setAttribute('aria-labelledby', title.id);
      document.dispatchEvent(new CustomEvent('forwext:content-loaded', { detail: { root: layer } }));
      position();
    }
  };

  const open = (anchor, focusCard = false) => {
    const username = usernameFor(anchor);
    if (!username) return;
    if (trigger === anchor && !layer.hidden) {
      if (focusCard) layer.querySelector('.member-hovercard-action')?.focus();
      return;
    }
    // Avatar and username are often separate profile links in forum posts.
    // Keep the already loaded card open while the pointer moves between the
    // two links for the same member instead of flashing and fetching it again.
    if (trigger && !layer.hidden
      && usernameFor(trigger)?.toLocaleLowerCase() === username.toLocaleLowerCase()) {
      cancelHide();
      trigger.setAttribute('aria-expanded', 'false');
      trigger.removeAttribute('aria-controls');
      trigger = anchor;
      anchor.setAttribute('aria-haspopup', 'dialog');
      anchor.setAttribute('aria-expanded', 'true');
      anchor.setAttribute('aria-controls', 'forwext-member-hovercard');
      position();
      if (focusCard) layer.querySelector('.member-hovercard-action')?.focus();
      return;
    }
    close();
    trigger = anchor;
    const id = ++requestId;
    layer.classList.remove('is-error');
    layer.innerHTML = '<div class="member-hovercard-loading" role="status">Üye bilgileri yükleniyor…</div>';
    layer.hidden = false;
    layer.setAttribute('role', 'dialog');
    layer.setAttribute('aria-label', `${username} üye kartı`);
    anchor.setAttribute('aria-haspopup', 'dialog');
    anchor.setAttribute('aria-expanded', 'true');
    anchor.setAttribute('aria-controls', 'forwext-member-hovercard');
    layer.id = 'forwext-member-hovercard';
    position();
    loadCard(anchor, username, id).then(() => {
      if (focusCard && trigger === anchor && !layer.hidden) {
        layer.querySelector('.member-hovercard-action')?.focus();
      }
    });
  };

  const scheduleHide = () => {
    cancelHide();
    hideTimer = window.setTimeout(() => {
      if (!layer.matches(':hover') && !layer.contains(document.activeElement)
        && !(trigger && trigger.matches(':hover')) && !(trigger && trigger === document.activeElement)) close();
    }, 420);
  };

  document.addEventListener('pointerover', (event) => {
    if (event.pointerType === 'touch' || (event.relatedTarget instanceof Node && event.target instanceof Node
      && event.target.contains(event.relatedTarget))) return;
    const anchor = anchorFor(event.target);
    if (!anchor || layer.contains(event.target)) return;
    window.clearTimeout(openTimer);
    openTimer = window.setTimeout(() => open(anchor), 160);
  });

  document.addEventListener('pointerout', (event) => {
    if (event.pointerType === 'touch') return;
    const anchor = anchorFor(event.target);
    if (anchor && !(event.relatedTarget instanceof Node && anchor.contains(event.relatedTarget))) {
      if (anchor === trigger) scheduleHide();
      else { window.clearTimeout(openTimer); openTimer = 0; }
    }
  });

  // On touch screens the first tap opens the same card; a second tap follows the profile link.
  document.addEventListener('click', (event) => {
    if (layer.contains(event.target) || event.detail === 0 || !window.matchMedia('(hover: none)').matches) return;
    const anchor = anchorFor(event.target);
    if (!anchor) return;
    if (touchRevealedAnchor === anchor && trigger === anchor && !layer.hidden) {
      touchRevealedAnchor = null;
      return;
    }
    event.preventDefault();
    // open() clears the previous card state. Record the touch trigger after
    // opening so the next tap can follow the profile link as intended.
    open(anchor);
    touchRevealedAnchor = anchor;
  });

  document.addEventListener('focusin', (event) => {
    if (layer.contains(event.target)) return;
    const anchor = anchorFor(event.target);
    if (anchor) open(anchor);
  });
  document.addEventListener('focusout', (event) => {
    if (trigger && event.target === trigger) scheduleHide();
  });
  layer.addEventListener('pointerenter', cancelHide);
  layer.addEventListener('pointerleave', scheduleHide);
  layer.addEventListener('focusin', cancelHide);
  layer.addEventListener('focusout', (event) => {
    if (!layer.contains(event.relatedTarget)) scheduleHide();
  });
  layer.addEventListener('click', (event) => {
    const closeButton = event.target instanceof Element ? event.target.closest('[data-member-hovercard-close]') : null;
    if (closeButton) close(true);
  });
  document.addEventListener('pointerdown', (event) => {
    if (!layer.hidden && !layer.contains(event.target) && trigger !== event.target && !trigger?.contains(event.target)) close();
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'ArrowDown' && trigger === event.target && !layer.hidden) {
      event.preventDefault();
      layer.querySelector('.member-hovercard-action')?.focus();
    }
    if (event.key === 'Escape' && !layer.hidden) close(true);
  });
  window.addEventListener('resize', position, { passive: true });
  window.addEventListener('scroll', position, { passive: true, capture: true });
})();
