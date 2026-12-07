(() => {
  'use strict';

  const nav = document.querySelector('.profile-reference-shell .profile-tabs');
  if (!(nav instanceof HTMLElement)) return;

  const tabs = Array.from(nav.querySelectorAll('a[data-profile-tab]'));
  const panels = new Map(
    Array.from(document.querySelectorAll('.profile-reference-shell [data-profile-panel]'))
      .map((panel) => [panel.dataset.profilePanel, panel]),
  );
  const availableTabs = tabs.filter((tab) => panels.has(tab.dataset.profileTab));
  if (availableTabs.length === 0) return;

  nav.setAttribute('role', 'tablist');
  nav.setAttribute('aria-orientation', 'horizontal');

  availableTabs.forEach((tab) => {
    const key = tab.dataset.profileTab;
    const panel = panels.get(key);
    tab.setAttribute('role', 'tab');
    panel.setAttribute('role', 'tabpanel');
    panel.setAttribute('tabindex', '0');
  });

  const keyFromHash = () => {
    const id = decodeURIComponent(window.location.hash.slice(1));
    const target = document.getElementById(id);
    if (!(target instanceof HTMLElement)) return null;
    const panel = target.matches('[data-profile-panel]')
      ? target
      : target.closest('[data-profile-panel]');
    return panel instanceof HTMLElement && panels.has(panel.dataset.profilePanel)
      ? panel.dataset.profilePanel
      : null;
  };

  const activate = (key, { focus = false, updateHistory = false } = {}) => {
    const activeTab = availableTabs.find((tab) => tab.dataset.profileTab === key);
    if (!activeTab) return;

    availableTabs.forEach((tab) => {
      const selected = tab === activeTab;
      const panel = panels.get(tab.dataset.profileTab);
      tab.setAttribute('aria-selected', selected ? 'true' : 'false');
      tab.tabIndex = selected ? 0 : -1;
      panel.hidden = !selected;
    });

    if (updateHistory) {
      const nextUrl = new URL(window.location.href);
      nextUrl.hash = panels.get(key).id;
      window.history.pushState({ profileTab: key }, '', nextUrl);
    }
    if (focus) activeTab.focus();
  };

  const initialKey = keyFromHash() || (panels.has('overview') ? 'overview' : availableTabs[0].dataset.profileTab);
  activate(initialKey);

  nav.addEventListener('click', (event) => {
    const tab = event.target instanceof Element ? event.target.closest('a[data-profile-tab]') : null;
    if (!(tab instanceof HTMLAnchorElement) || !availableTabs.includes(tab)) return;
    event.preventDefault();
    activate(tab.dataset.profileTab, { updateHistory: true });
  });

  nav.addEventListener('keydown', (event) => {
    const current = event.target instanceof Element ? event.target.closest('a[data-profile-tab]') : null;
    if (!(current instanceof HTMLAnchorElement)) return;
    let nextIndex = availableTabs.indexOf(current);
    if (event.key === 'ArrowRight') nextIndex = (nextIndex + 1) % availableTabs.length;
    else if (event.key === 'ArrowLeft') nextIndex = (nextIndex - 1 + availableTabs.length) % availableTabs.length;
    else if (event.key === 'Home') nextIndex = 0;
    else if (event.key === 'End') nextIndex = availableTabs.length - 1;
    else return;
    event.preventDefault();
    activate(availableTabs[nextIndex].dataset.profileTab, { focus: true, updateHistory: true });
  });

  window.addEventListener('popstate', () => activate(keyFromHash() || initialKey));
  window.addEventListener('hashchange', () => activate(keyFromHash() || initialKey));
})();
