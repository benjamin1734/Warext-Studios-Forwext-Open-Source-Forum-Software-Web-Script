(() => {
  'use strict';

  const endpoint = document.querySelector('meta[name="forwext-presence-endpoint"]')?.content;
  if (!endpoint) return;

  const endpointPath = new URL(endpoint, window.location.origin).pathname;
  const basePath = endpointPath.endsWith('/account/presence/heartbeat')
    ? endpointPath.slice(0, -'/account/presence/heartbeat'.length) : '';
  let heartbeatFailed = false;
  const setPresenceFailure = (status) => {
    if (heartbeatFailed) return;
    heartbeatFailed = true;
    for (const widget of document.querySelectorAll('[data-online-members-widget]')) {
      const list = widget.querySelector('[data-online-members-list]');
      if (!list || list.querySelector('a')) continue;
      const message = document.createElement('p');
      message.className = list.classList.contains('member-directory-grid') ? 'surface-empty' : 'forum-side-copy';
      message.setAttribute('role', 'status');
      message.textContent = status === 401 || status === 403
        ? 'Çevrimiçi durumun doğrulanamadı. Sayfayı yenileyip tekrar dene.'
        : 'Çevrimiçi durumuna şu anda ulaşılamıyor. Biraz sonra yeniden dene.';
      list.replaceChildren(message);
    }
  };
  const currentActivity = () => {
    let path = window.location.pathname;
    if (basePath && path.startsWith(basePath)) path = path.slice(basePath.length) || '/';
    if (path === '/') return {activity_type: 'home', activity_id: null};
    let match = path.match(/^\/threads\/([a-f0-9]{32})$/i);
    if (match) return {activity_type: 'thread', activity_id: match[1].toLowerCase()};
    match = path.match(/^\/marketplace\/listings\/([a-f0-9]{32})$/i);
    if (match) return {activity_type: 'listing', activity_id: match[1].toLowerCase()};
    match = path.match(/^\/servers\/([a-f0-9]{32})$/i);
    if (match) return {activity_type: 'server', activity_id: match[1].toLowerCase()};
    if (path === '/forums') return {activity_type: 'forums', activity_id: null};
    if (path.startsWith('/forums/')) return {activity_type: 'forum', activity_id: null};
    if (path === '/marketplace' || path.startsWith('/marketplace/listings/') || path.startsWith('/marketplace/sellers/')) {
      return {activity_type: 'marketplace', activity_id: null};
    }
    if (['/servers', '/servers/compare', '/servers/seasons'].includes(path)) {
      return {activity_type: 'servers', activity_id: null};
    }
    if (path === '/members/online') return {activity_type: 'online-members', activity_id: null};
    if (path === '/members/staff') return {activity_type: 'staff', activity_id: null};
    if (path === '/members') return {activity_type: 'members', activity_id: null};
    if (/^\/members\/[^/]+$/i.test(path)) return {activity_type: 'member-profile', activity_id: null};
    if (path === '/groups' || path.startsWith('/groups/')) return {activity_type: 'groups', activity_id: null};
    if (path === '/portfolio' || path.startsWith('/portfolio/')) return {activity_type: 'portfolio', activity_id: null};
    if (path === '/giveaways' || path.startsWith('/giveaways/')) return {activity_type: 'giveaways', activity_id: null};
    if (path === '/faq' || path.startsWith('/faq/') && !path.startsWith('/faq/manage')
      || path === '/help' || path.startsWith('/help/')) {
      return {activity_type: 'help', activity_id: null};
    }
    return {activity_type: null, activity_id: null};
  };

  const updateThreadViewers = async () => {
    for (const container of document.querySelectorAll('[data-thread-viewers]')) {
      const url = container.dataset.viewersEndpoint;
      if (!url) continue;
      try {
        const response = await fetch(url, {credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json'}});
        if (!response.ok) {
          if (response.status >= 500) {
            const empty = document.createElement('p');
            empty.className = 'thread-detail-side-empty';
            empty.setAttribute('role', 'status');
            empty.textContent = 'Konu görüntüleyenleri şu anda yenilenemiyor.';
            container.replaceChildren(empty);
          }
          continue;
        }
        const data = await response.json();
        if (!Array.isArray(data.viewers)) continue;
        const fragment = document.createDocumentFragment();
        for (const viewer of data.viewers) {
          if (!viewer || typeof viewer.username !== 'string' || typeof viewer.profile_url !== 'string' || typeof viewer.avatar_url !== 'string') continue;
          const link = document.createElement('a');
          link.className = 'thread-detail-participant thread-detail-current-viewer';
          link.href = viewer.profile_url;
          link.dataset.memberHovercardTrigger = '';
          link.dataset.memberUsername = viewer.username;
          link.setAttribute('aria-haspopup', 'dialog');
          link.setAttribute('aria-expanded', 'false');
          const avatar = document.createElement('span');
          avatar.className = 'thread-detail-participant-avatar';
          avatar.setAttribute('aria-hidden', 'true');
          const fallback = document.createElement('span');
          fallback.className = 'thread-avatar-initial';
          fallback.dataset.avatarFallback = '';
          fallback.setAttribute('aria-hidden', 'true');
          fallback.textContent = viewer.initial || viewer.username.slice(0, 1).toLocaleUpperCase();
          const image = document.createElement('img');
          image.src = viewer.avatar_url;
          image.alt = '';
          image.loading = 'lazy';
          image.decoding = 'async';
          image.dataset.memberAvatarImage = '';
          avatar.append(fallback, image);
          const copy = document.createElement('div');
          const name = document.createElement('strong');
          name.textContent = viewer.username;
          const activity = document.createElement('small');
          activity.textContent = 'Şu anda bu konuyu görüntülüyor';
          copy.className = 'thread-current-viewer-copy';
          copy.append(name, activity);
          const roleBanners = createRoleBanners(viewer.role_banners);
          if (roleBanners) copy.append(roleBanners);
          link.append(avatar, copy);
          fragment.append(link);
        }
        if (fragment.childNodes.length === 0) {
          const empty = document.createElement('p');
          empty.className = 'thread-detail-side-empty';
          empty.textContent = 'Şu anda bu konuyu görüntüleyen yok.';
          fragment.append(empty);
        }
        container.replaceChildren(fragment);
        const count = document.querySelector('[data-thread-viewer-count]');
        if (count) count.textContent = new Intl.NumberFormat('tr-TR').format(Number(data.viewer_count) || 0);
        document.dispatchEvent(new CustomEvent('forwext:content-loaded', {detail: {root: container}}));
      } catch (_) {}
    }
  };

  const localUrl = value => {
    if (typeof value !== 'string' || value === '') return null;
    try {
      const url = new URL(value, window.location.origin);
      return url.origin === window.location.origin ? url.href : null;
    } catch (_) {
      return null;
    }
  };

  const createOnlineAvatar = (user, directoryCard) => {
    const frame = document.createElement('span');
    frame.className = directoryCard ? 'member-avatar-frame' : 'forum-online-avatar-frame';
    const image = document.createElement('img');
    image.className = directoryCard ? 'avatar' : 'forum-recent-avatar';
    image.dataset.memberAvatarImage = '';
    image.src = localUrl(user.avatar_url) || '';
    image.alt = '';
    image.loading = 'lazy';
    image.decoding = 'async';
    const fallback = document.createElement('span');
    fallback.className = directoryCard ? 'avatar member-avatar-fallback' : 'forum-recent-avatar forum-online-avatar-fallback';
    fallback.dataset.avatarFallback = '';
    fallback.setAttribute('aria-hidden', 'true');
    fallback.textContent = typeof user.initial === 'string' ? user.initial : user.username.slice(0, 1).toLocaleUpperCase();
    frame.append(image, fallback);
    return frame;
  };

  const createRoleBanners = roles => {
    if (!Array.isArray(roles) || roles.length === 0) return null;
    const banners = document.createElement('span');
    banners.className = 'profile-role-banners';
    banners.setAttribute('aria-label', 'Üye rolleri');
    const glyphs = {shield: '◆', star: '✦', crown: '♛', hammer: '⚒', check: '✓', diamond: '◇'};
    const allowedPatterns = new Set(['none', 'stripes', 'dots', 'grid', 'diagonal']);
    const allowedAnimations = new Set(['none', 'pulse', 'glow', 'shimmer', 'rainbow']);
    for (const role of roles.slice(0, 6)) {
      if (!role || typeof role.name !== 'string' || role.name === '') continue;
      const banner = document.createElement('span');
      banner.className = 'profile-role-banner';
      banner.dataset.pattern = allowedPatterns.has(role.pattern) ? role.pattern : 'none';
      banner.dataset.animation = allowedAnimations.has(role.animation) ? role.animation : 'none';
      banner.dataset.showMobile = role.show_mobile === false ? 'false' : 'true';
      const safeColor = value => typeof value === 'string' && /^#[0-9A-F]{6}$/i.test(value) ? value : null;
      const textColor = safeColor(role.text_color);
      const bannerColor = safeColor(role.banner_color);
      const gradientFrom = safeColor(role.gradient_from);
      const gradientTo = safeColor(role.gradient_to);
      if (textColor) banner.style.setProperty('--profile-role-text', textColor);
      if (bannerColor) banner.style.setProperty('--profile-role-bg', bannerColor);
      if (gradientFrom && gradientTo) {
        banner.classList.add('profile-role-banner--gradient');
        banner.style.setProperty('--profile-role-gradient-from', gradientFrom);
        banner.style.setProperty('--profile-role-gradient-to', gradientTo);
        const angle = Number(role.gradient_angle);
        banner.style.setProperty('--profile-role-gradient-angle', `${Number.isInteger(angle) ? Math.max(0, Math.min(360, angle)) : 90}deg`);
      }
      if (role.kind === 'staff' && !textColor && !bannerColor && !(gradientFrom && gradientTo)) {
        banner.classList.add('profile-role-banner--staff-default');
      }
      const iconUrl = localUrl(role.icon_url);
      const icon = document.createElement(iconUrl ? 'img' : 'span');
      icon.className = 'profile-role-banner-icon' + (iconUrl ? ' profile-role-banner-image' : '');
      icon.setAttribute('aria-hidden', 'true');
      if (iconUrl) {
        icon.src = iconUrl;
        icon.alt = '';
      } else if (typeof role.icon === 'string' && role.icon !== '') {
        icon.textContent = glyphs[role.icon] || role.icon;
      }
      if (icon.textContent || iconUrl) banner.append(icon);
      const name = document.createElement('span');
      name.className = 'profile-role-banner-name';
      name.textContent = role.name;
      banner.append(name);
      if (typeof role.banner_text === 'string' && role.banner_text !== '') {
        const detail = document.createElement('span');
        detail.className = 'profile-role-banner-detail';
        detail.textContent = role.banner_text;
        banner.append(detail);
      }
      banners.append(banner);
    }
    return banners.childNodes.length > 0 ? banners : null;
  };

  const createOnlineMember = (user, directoryCard) => {
    if (!user || typeof user.username !== 'string') return null;
    const profileUrl = localUrl(user.profile_url);
    const avatarUrl = localUrl(user.avatar_url);
    if (!profileUrl || !avatarUrl) return null;
    const link = document.createElement('a');
    link.href = profileUrl;
    if (directoryCard) link.className = 'member-directory-card is-online';
    link.append(createOnlineAvatar(user, directoryCard));

    if (directoryCard) {
      const copy = document.createElement('span');
      copy.className = 'member-directory-copy';
      const name = document.createElement('strong');
      name.textContent = user.username;
      const status = document.createElement('small');
      const dot = document.createElement('span');
      dot.className = 'online-dot';
      dot.setAttribute('aria-hidden', 'true');
      status.append(dot, document.createTextNode('Şu anda çevrimiçi'));
      copy.append(name, status);
      if (typeof user.activity_label === 'string' && user.activity_label !== '') {
        const activity = document.createElement('small');
        activity.className = 'member-directory-activity';
        activity.textContent = user.activity_label;
        copy.append(activity);
      }
      const roleBanners = createRoleBanners(user.role_banners);
      if (roleBanners) copy.append(roleBanners);
      link.append(copy);
      return link;
    }

    const copy = document.createElement('span');
    copy.className = 'forum-online-user-copy';
    const name = document.createElement('strong');
    name.textContent = user.username;
    const activity = document.createElement('small');
    activity.textContent = typeof user.activity_label === 'string' && user.activity_label !== ''
      ? user.activity_label : 'Şu anda çevrimiçi';
    copy.append(name, activity);
    link.append(copy);
    return link;
  };

  const refreshOnlineMembers = async () => {
    for (const widget of document.querySelectorAll('[data-online-members-widget]')) {
      const url = widget.dataset.onlineMembersUrl;
      const list = widget.querySelector('[data-online-members-list]');
      if (!url || !list) continue;
      const directoryCard = list.classList.contains('member-directory-grid');
      try {
        const response = await fetch(url, {
          credentials: 'same-origin',
          cache: 'no-store',
          headers: {Accept: 'application/json'},
        });
        if (!response.ok) {
          if (response.status >= 500) {
            const empty = document.createElement('p');
            empty.className = directoryCard ? 'surface-empty' : 'forum-side-copy';
            empty.setAttribute('role', 'status');
            empty.textContent = 'Çevrimiçi üye listesi şu anda yenilenemiyor. Biraz sonra yeniden dene.';
            list.replaceChildren(empty);
          }
          continue;
        }
        const data = await response.json();
        if (data.available !== true || !Array.isArray(data.users)) continue;
        const limitValue = Number(widget.dataset.onlineMembersLimit);
        const limit = Number.isInteger(limitValue) && limitValue > 0 ? limitValue : data.users.length;
        const fragment = document.createDocumentFragment();
        if (data.viewer_hidden === true) {
          const notice = document.createElement('p');
          notice.className = directoryCard
            ? 'surface-empty forum-side-presence-notice'
            : 'forum-side-copy forum-side-presence-notice';
          notice.setAttribute('role', 'status');
          notice.textContent = 'Çevrimiçi görünürlüğün “Gizli”; bu nedenle listede görünmüyorsun. ';
          const settings = document.createElement('a');
          settings.href = `${basePath}/members/online`;
          settings.textContent = 'Görünürlük ayarını aç';
          notice.append(settings);
          fragment.append(notice);
        }
        for (const user of data.users.slice(0, limit)) {
          const member = createOnlineMember(user, directoryCard);
          if (member) fragment.append(member);
        }
        if (fragment.childNodes.length === 0) {
          const empty = document.createElement('p');
          empty.className = directoryCard ? 'surface-empty' : 'forum-side-copy';
          empty.textContent = 'Şu anda görünür çevrimiçi üye bulunmuyor.';
          fragment.append(empty);
        }
        list.replaceChildren(fragment);
        if (heartbeatFailed && data.users.length > 0) heartbeatFailed = false;
        const count = widget.querySelector('[data-online-members-count]');
        if (count) count.textContent = new Intl.NumberFormat('tr-TR').format(Number(data.count) || 0);
        document.dispatchEvent(new CustomEvent('forwext:content-loaded', {detail: {root: list}}));
      } catch (_) {}
    }
  };

  const ping = async () => {
    try {
      const response = await fetch(endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {'X-Forwext-Presence': '1', 'Content-Type': 'application/json'},
        cache: 'no-store',
        keepalive: true,
        body: JSON.stringify(currentActivity()),
      });
      if (response.status === 401 || response.status === 403) {
        setPresenceFailure(response.status);
      } else if (!response.ok && response.status >= 500) {
        setPresenceFailure(0);
      }
    } catch (_) { setPresenceFailure(0); }
  };

  let syncInFlight = null;
  const syncPresence = () => {
    if (document.visibilityState === 'hidden') return Promise.resolve();
    if (syncInFlight) return syncInFlight;

    // Send the activity heartbeat before refreshing presence-backed widgets.
    // This keeps the directory and topic viewers accurate after returning to
    // a background tab or a page restored from the back/forward cache.
    syncInFlight = (async () => {
      await ping();
      await Promise.all([updateThreadViewers(), refreshOnlineMembers()]);
    })().finally(() => { syncInFlight = null; });
    return syncInFlight;
  };
  const syncOnForeground = () => {
    if (document.visibilityState !== 'hidden') void syncPresence();
  };

  void syncPresence();
  window.addEventListener('pageshow', syncOnForeground);
  window.addEventListener('focus', syncOnForeground);
  document.addEventListener('visibilitychange', syncOnForeground);
  window.setInterval(ping, 120000);
  window.setInterval(updateThreadViewers, 30000);
  window.setInterval(refreshOnlineMembers, 30000);
})();
