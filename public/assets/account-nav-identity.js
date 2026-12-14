(() => {
  'use strict';

  const label = document.querySelector('[data-account-username][data-account-identity-url]');
  if (!(label instanceof HTMLElement)) return;

  const endpoint = label.dataset.accountIdentityUrl;
  if (!endpoint) {
    label.removeAttribute('aria-busy');
    return;
  }

  fetch(endpoint, {
    credentials: 'same-origin',
    cache: 'no-store',
    headers: { Accept: 'application/json' },
  })
    .then((response) => {
      if (!response.ok) throw new Error('Account identity is unavailable.');
      return response.json();
    })
    .then((identity) => {
      if (typeof identity.username === 'string' && identity.username.trim() !== '') {
        label.textContent = identity.username;
        label.title = identity.username;
      }
    })
    .catch(() => {
      label.textContent = document.documentElement.lang === 'en' ? 'Account' : 'Hesabım';
      label.title = label.textContent;
    })
    .finally(() => label.removeAttribute('aria-busy'));
})();
