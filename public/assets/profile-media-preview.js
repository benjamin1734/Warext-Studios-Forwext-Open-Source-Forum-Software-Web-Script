(() => {
  'use strict';

  const allowedTypes = new Set(['image/jpeg', 'image/png', 'image/webp']);
  const cards = document.querySelectorAll('[data-profile-media-card]');
  if (cards.length === 0) return;

  const objectUrls = new Set();

  for (const card of cards) {
    const input = card.querySelector('[data-profile-media-input]');
    const preview = card.querySelector('[data-profile-media-preview-area]');
    const status = card.querySelector('[data-profile-media-status]');
    if (!(input instanceof HTMLInputElement)
      || !(preview instanceof HTMLElement)
      || !(status instanceof HTMLElement)) continue;

    let currentUrl = null;
    const originalPreview = [...preview.childNodes].map((node) => node.cloneNode(true));
    const releaseCurrentUrl = () => {
      if (!currentUrl) return;
      URL.revokeObjectURL(currentUrl);
      objectUrls.delete(currentUrl);
      currentUrl = null;
    };
    const restorePreview = () => {
      releaseCurrentUrl();
      preview.replaceChildren(...originalPreview.map((node) => node.cloneNode(true)));
    };

    input.addEventListener('change', () => {
      const file = input.files?.[0];
      if (!file) return;

      const maxBytes = Number(input.dataset.maxBytes);
      const typeIsAllowed = file.type === '' || allowedTypes.has(file.type);
      const sizeIsAllowed = Number.isFinite(maxBytes) && file.size > 0 && file.size <= maxBytes;
      if (!typeIsAllowed || !sizeIsAllowed) {
        input.value = '';
        restorePreview();
        status.dataset.state = 'error';
        const sizeMb = Math.floor(maxBytes / 1_048_576);
        status.textContent = !typeIsAllowed
          ? 'JPEG, PNG veya WebP biçiminde bir görsel seç.'
          : `Dosya ${sizeMb} MB sınırını aşıyor.`;
        return;
      }

      releaseCurrentUrl();
      currentUrl = URL.createObjectURL(file);
      const previewUrl = currentUrl;
      objectUrls.add(currentUrl);

      let image = preview.querySelector('[data-profile-media-preview-image]');
      if (!(image instanceof HTMLImageElement)) {
        image = document.createElement('img');
        image.dataset.profileMediaPreviewImage = '';
        image.alt = 'Seçilen görselin önizlemesi';
        preview.replaceChildren(image);
      }

      image.onerror = () => {
        if (currentUrl !== previewUrl) return;
        input.value = '';
        restorePreview();
        status.dataset.state = 'error';
        status.textContent = 'Bu dosya bir görsel olarak okunamadı. Başka bir dosya seç.';
      };
      image.onload = () => {
        if (currentUrl !== previewUrl) return;
        status.dataset.state = 'ready';
        status.textContent = 'Önizleme hazır. Fotoğrafı kaydetmek için Yükle’ye bas.';
      };
      image.src = currentUrl;
    });
  }

  window.addEventListener('pagehide', () => {
    for (const url of objectUrls) URL.revokeObjectURL(url);
    objectUrls.clear();
  }, { once: true });
})();
