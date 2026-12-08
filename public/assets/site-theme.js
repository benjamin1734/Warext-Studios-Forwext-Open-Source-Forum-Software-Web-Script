(() => {
  const root = document.documentElement;
  const controls = document.querySelectorAll('[data-forwext-theme-toggle]');

  for (const control of controls) {
    control.addEventListener('click', () => {
      const nextTheme = root.dataset.forwextTheme === 'dark' ? 'light' : 'dark';
      root.dataset.forwextTheme = nextTheme;
      control.setAttribute('aria-pressed', nextTheme === 'dark' ? 'true' : 'false');

      const label = nextTheme === 'dark' ? control.dataset.lightLabel : control.dataset.darkLabel;
      if (label) {
        control.setAttribute('aria-label', label);
        control.title = label;
        const icon = control.querySelector('.nav-theme-icon');
        if (icon) icon.textContent = nextTheme === 'dark' ? '☼' : '☾';
        const srLabel = control.querySelector('.sr-only');
        if (srLabel) srLabel.textContent = label;
      }

      const secure = window.location.protocol === 'https:' ? '; Secure' : '';
      document.cookie = `forwext_theme=${nextTheme}; Path=/; Max-Age=31536000; SameSite=Lax${secure}`;
      const themeColor = document.querySelector('meta[name="theme-color"]');
      if (themeColor) themeColor.content = nextTheme === 'dark' ? '#0d1711' : '#10251a';
    });
  }
})();
