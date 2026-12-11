(() => {
  const root = document.documentElement;
  const validPreferences = new Set(['light', 'dark', 'system']);
  const cookieValue = document.cookie.match(/(?:^|;\s*)forwext_theme=(light|dark|system)(?:;|$)/)?.[1];
  const media = window.matchMedia('(prefers-color-scheme: dark)');
  let preference = validPreferences.has(root.dataset.forwextThemePreference)
    ? root.dataset.forwextThemePreference
    : validPreferences.has(cookieValue)
      ? cookieValue
      : 'system';

  const resolvedTheme = () => preference === 'system'
    ? (media.matches ? 'dark' : 'light')
    : preference;

  const updateControls = () => {
    const resolved = resolvedTheme();
    for (const control of document.querySelectorAll('[data-forwext-theme-toggle]')) {
      control.setAttribute('aria-pressed', resolved === 'dark' ? 'true' : 'false');
      const label = preference === 'dark'
        ? control.dataset.systemLabel
        : preference === 'system'
          ? control.dataset.lightLabel
          : control.dataset.darkLabel;
      if (label) {
        control.setAttribute('aria-label', label);
        control.title = label;
        const srLabel = control.querySelector('.sr-only');
        if (srLabel) srLabel.textContent = label;
      }
      const icon = control.querySelector('.nav-theme-icon');
      if (icon) icon.textContent = preference === 'system' ? '◐' : (resolved === 'dark' ? '☼' : '☾');
    }
    const themeColor = document.querySelector('meta[name="theme-color"]');
    if (themeColor) themeColor.content = resolved === 'dark' ? '#0d1711' : '#10251a';
  };

  const applyPreference = (nextPreference, persist) => {
    preference = validPreferences.has(nextPreference) ? nextPreference : 'system';
    root.dataset.forwextThemePreference = preference;
    root.dataset.forwextTheme = resolvedTheme();
    if (persist) {
      const secure = window.location.protocol === 'https:' ? '; Secure' : '';
      document.cookie = `forwext_theme=${preference}; Path=/; Max-Age=31536000; SameSite=Lax${secure}`;
    }
    updateControls();
  };

  applyPreference(preference, false);

  const bindControls = () => {
    for (const control of document.querySelectorAll('[data-forwext-theme-toggle]')) {
      control.addEventListener('click', () => {
        const nextPreference = preference === 'system'
          ? 'light'
          : preference === 'light'
            ? 'dark'
            : 'system';
        applyPreference(nextPreference, true);
      });
    }
    updateControls();
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bindControls, { once: true });
  } else {
    bindControls();
  }

  const onSystemThemeChange = () => {
    if (preference === 'system') applyPreference('system', false);
  };
  if (media.addEventListener) media.addEventListener('change', onSystemThemeChange);
  else media.addListener?.(onSystemThemeChange);
})();
