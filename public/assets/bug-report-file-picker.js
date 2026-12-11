(() => {
  'use strict';

  const input = document.querySelector('[data-bug-file-input]');
  const status = document.querySelector('[data-bug-file-status]');
  if (!(input instanceof HTMLInputElement) || !(status instanceof HTMLElement)) return;

  const english = document.documentElement.lang.toLowerCase().startsWith('en');
  const emptyLabel = english ? 'No files selected' : 'Dosya seçilmedi';
  const sizeLabel = english ? 'Each file must be 2 MiB or smaller (up to 5 files).' : 'Dosya başına en fazla 2 MiB; toplam en fazla 5 dosya.';
  const button = input.parentElement?.querySelector('.bug-report-file-picker-button');
  if (button instanceof HTMLElement) button.textContent = english ? 'Choose files' : 'Dosyaları seç';
  input.setAttribute('aria-label', english ? 'Choose files' : 'Dosyaları seç');
  input.dataset.maxBytes = String(2 * 1024 * 1024);
  input.dataset.maxFiles = '5';
  status.textContent = emptyLabel;

  input.addEventListener('change', () => {
    const files = Array.from(input.files || []);
    const tooLarge = files.some((file) => file.size > 2 * 1024 * 1024);
    const tooMany = files.length > 5;
    if (tooLarge || tooMany) {
      status.textContent = tooLarge ? sizeLabel : (english ? 'Choose no more than 5 files.' : 'En fazla 5 dosya seç.');
      input.setCustomValidity(status.textContent);
      return;
    }
    input.setCustomValidity('');
    status.textContent = files.length ? files.map((file) => file.name).join(', ') : emptyLabel;
  });
})();
