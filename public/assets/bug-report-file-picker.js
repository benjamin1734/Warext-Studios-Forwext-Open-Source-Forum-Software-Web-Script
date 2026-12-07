(() => {
  'use strict';

  const input = document.querySelector('[data-bug-file-input]');
  const status = document.querySelector('[data-bug-file-status]');
  if (!(input instanceof HTMLInputElement) || !(status instanceof HTMLElement)) return;

  const english = document.documentElement.lang.toLowerCase().startsWith('en');
  const emptyLabel = english ? 'No files selected' : 'Dosya seçilmedi';
  const button = input.parentElement?.querySelector('.bug-report-file-picker-button');
  if (button instanceof HTMLElement) button.textContent = english ? 'Choose files' : 'Dosyaları seç';
  input.setAttribute('aria-label', english ? 'Choose files' : 'Dosyaları seç');
  status.textContent = emptyLabel;

  input.addEventListener('change', () => {
    const files = Array.from(input.files || []);
    status.textContent = files.length ? files.map((file) => file.name).join(', ') : emptyLabel;
  });
})();
