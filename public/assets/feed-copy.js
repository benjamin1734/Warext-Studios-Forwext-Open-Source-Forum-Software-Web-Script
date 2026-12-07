(() => {
  'use strict';

  const copyText = async (value) => {
    try {
      if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        await navigator.clipboard.writeText(value);
        return true;
      }
    } catch {
      // Fall back to the browser's native selection and copy command.
    }

    const field = document.createElement('textarea');
    field.value = value;
    field.readOnly = true;
    field.setAttribute('aria-hidden', 'true');
    field.style.cssText = 'position:fixed;left:-9999px;top:0;opacity:0';
    document.body.append(field);
    let copied = false;
    try {
      field.focus();
      field.select();
      copied = document.execCommand('copy');
    } catch {
      copied = false;
    } finally {
      field.remove();
    }
    return copied;
  };

  document.addEventListener('click', async (event) => {
    const target = event.target;
    if (!(target instanceof Element)) return;
    const button = target.closest('[data-feed-copy-url]');
    if (!(button instanceof HTMLButtonElement) || button.disabled) return;
    const group = button.closest('[data-feed-copy-group]');
    const status = group?.querySelector('[data-feed-copy-status]');
    if (!(status instanceof HTMLElement)) return;

    let url;
    try {
      url = new URL(button.getAttribute('data-feed-copy-url') || '', window.location.href);
    } catch {
      status.textContent = 'Akış adresi geçersiz.';
      return;
    }
    if (url.origin !== window.location.origin || !/^https?:$/.test(url.protocol)) {
      status.textContent = 'Akış adresi geçersiz.';
      return;
    }

    button.disabled = true;
    status.textContent = '';
    try {
      status.textContent = await copyText(url.href)
        ? 'Akış adresi kopyalandı. Bunu RSS veya Atom okuyucuna ekleyebilirsin.'
        : `Kopyalama engellendi. Adres: ${url.href}`;
    } finally {
      button.disabled = false;
    }
  });
})();
