(() => {
  'use strict';

  const form = document.querySelector('[data-site-appearance-preview]');
  if (!(form instanceof HTMLFormElement)) return;

  const brandTypeInputs = [...form.querySelectorAll('[data-site-brand-type]')];
  const brandValue = form.querySelector('[data-site-brand-value]');
  const brandFile = form.querySelector('[data-site-brand-file]');
  const brandImage = form.querySelector('[data-site-brand-preview-image]');
  const brandEmoji = form.querySelector('[data-site-brand-preview-emoji]');
  const brandStatus = form.querySelector('[data-site-brand-status]');
  const backgroundUrl = form.querySelector('[data-site-background-url]');
  const backgroundFile = form.querySelector('[data-site-background-file]');
  const backgroundPreview = form.querySelector('[data-site-background-preview]');
  const backgroundImage = backgroundPreview?.querySelector('[data-site-background-preview-image]');
  const backgroundEmpty = backgroundPreview?.querySelector('[data-site-background-preview-empty]');
  const backgroundStatus = form.querySelector('[data-site-background-status]');
  const backgroundClear = form.querySelector('[data-site-background-clear]');
  const visibility = form.querySelector('[data-site-background-visibility]');
  const visibilityOutput = form.querySelector('[data-site-background-visibility-output]');
  const objectUrls = new Set();
  let logoObjectUrl = null;
  let backgroundObjectUrl = null;
  let logoRequest = 0;
  let backgroundRequest = 0;

  const release = (url) => {
    if (!url) return;
    URL.revokeObjectURL(url);
    objectUrls.delete(url);
  };

  const setStatus = (element, message, state = '') => {
    if (!(element instanceof HTMLElement)) return;
    element.textContent = message;
    if (state) element.dataset.state = state;
    else delete element.dataset.state;
  };

  const selectedBrandType = () => brandTypeInputs.find((input) => input.checked)?.value ?? 'image';

  const setLogoImage = (url, message) => {
    if (!(brandImage instanceof HTMLImageElement)) return;
    const request = ++logoRequest;
    brandImage.hidden = false;
    if (brandEmoji instanceof HTMLElement) brandEmoji.hidden = true;
    brandImage.onerror = () => {
      if (request !== logoRequest) return;
      brandImage.hidden = true;
      if (brandEmoji instanceof HTMLElement) {
        brandEmoji.textContent = 'F';
        brandEmoji.hidden = false;
      }
      setStatus(brandStatus, 'Logo önizlemesi yüklenemedi; kayıtlı logo korunur.', 'error');
    };
    brandImage.onload = () => {
      if (request === logoRequest) setStatus(brandStatus, message);
    };
    brandImage.src = url;
  };

  const updateBrandPreview = () => {
    if (!(brandImage instanceof HTMLImageElement)
      || !(brandValue instanceof HTMLInputElement)
      || !(brandFile instanceof HTMLInputElement)) return;
    release(logoObjectUrl);
    logoObjectUrl = null;

    const type = selectedBrandType();
    const value = brandValue.value.trim();
    const file = brandFile.files?.[0];
    if (type === 'emoji' && value !== '') {
      if (brandEmoji instanceof HTMLElement) {
        brandEmoji.textContent = value;
        brandEmoji.hidden = false;
      }
      brandImage.hidden = true;
      setStatus(brandStatus, 'Emoji önizlemesi hazır.');
      return;
    }

    if (type === 'upload' && file) {
      logoObjectUrl = URL.createObjectURL(file);
      objectUrls.add(logoObjectUrl);
      setLogoImage(logoObjectUrl, 'Yüklenen logo önizlemesi hazır.');
      return;
    }

    if (type === 'image' && value !== '') {
      let url;
      try {
        url = new URL(value);
      } catch {
        setStatus(brandStatus, 'Önizleme için geçerli bir HTTPS adresi gir.', 'error');
        return;
      }
      if (url.protocol !== 'https:' || url.username !== '' || url.password !== '') {
        setStatus(brandStatus, 'Logo adresi HTTPS olmalı.', 'error');
        return;
      }
      setLogoImage(url.href, 'Logo adresi önizlemeye yüklendi.');
      return;
    }

    const fallback = type === 'upload'
      ? brandImage.dataset.currentSrc || brandImage.dataset.defaultLogo
      : brandImage.dataset.defaultLogo;
    setLogoImage(fallback, type === 'upload' && brandImage.dataset.currentSrc
      ? 'Mevcut yüklenmiş logo korunuyor.'
      : 'Varsayılan Forwext logosu kullanılacak.');
  };

  const safeBackgroundUrl = (value) => {
    try {
      const url = new URL(value, window.location.href);
      if (url.protocol === 'https:' && url.username === '' && url.password === '') return url.href;
      if (url.origin === window.location.origin
        && /(?:^|\/)site-background-image\/[a-f0-9]{64}\.(?:jpg|png|webp)$/i.test(url.pathname)) {
        return url.href;
      }
    } catch {
      return null;
    }
    return null;
  };

  const setBackgroundImage = (url, message) => {
    if (!(backgroundImage instanceof HTMLImageElement)) return;
    const request = ++backgroundRequest;
    backgroundImage.hidden = false;
    if (backgroundEmpty instanceof HTMLElement) backgroundEmpty.hidden = true;
    backgroundImage.onerror = () => {
      if (request !== backgroundRequest) return;
      backgroundImage.hidden = true;
      if (backgroundEmpty instanceof HTMLElement) backgroundEmpty.hidden = false;
      setStatus(backgroundStatus, 'Görsel önizlemesi yüklenemedi. Adresi veya dosyayı kontrol et.', 'error');
    };
    backgroundImage.onload = () => {
      if (request === backgroundRequest) setStatus(backgroundStatus, message);
    };
    backgroundImage.src = url;
  };

  const updateBackgroundPreview = () => {
    if (!(backgroundUrl instanceof HTMLInputElement) || !(backgroundFile instanceof HTMLInputElement)) return;
    release(backgroundObjectUrl);
    backgroundObjectUrl = null;

    const file = backgroundFile.files?.[0];
    if (file) {
      backgroundObjectUrl = URL.createObjectURL(file);
      objectUrls.add(backgroundObjectUrl);
      setBackgroundImage(backgroundObjectUrl, 'Yüklenen arka plan önizlemesi hazır.');
      return;
    }

    const value = backgroundUrl.value.trim();
    if (value !== '') {
      const url = safeBackgroundUrl(value);
      if (url === null) {
        setStatus(backgroundStatus, 'Arka plan adresi HTTPS olmalı veya geçerli bir yükleme yolu kullanmalı.', 'error');
        return;
      }
      setBackgroundImage(url, 'Arka plan adresi önizlemeye yüklendi.');
      return;
    }

    if (backgroundClear instanceof HTMLInputElement && backgroundClear.checked) {
      ++backgroundRequest;
      if (backgroundImage instanceof HTMLImageElement) backgroundImage.hidden = true;
      if (backgroundEmpty instanceof HTMLElement) backgroundEmpty.hidden = false;
      setStatus(backgroundStatus, 'Yüklenmiş arka plan kaydedildiğinde kaldırılacak.');
      return;
    }

    const current = backgroundPreview instanceof HTMLElement
      ? safeBackgroundUrl(backgroundPreview.dataset.currentUrl ?? '')
      : null;
    if (current !== null) {
      setBackgroundImage(current, 'Mevcut arka plan korunuyor.');
      return;
    }
    if (backgroundImage instanceof HTMLImageElement) backgroundImage.hidden = true;
    if (backgroundEmpty instanceof HTMLElement) backgroundEmpty.hidden = false;
    setStatus(backgroundStatus, 'Arka plan seçilmedi; mevcut ayar korunur.');
  };

  brandTypeInputs.forEach((input) => input.addEventListener('change', updateBrandPreview));
  brandValue?.addEventListener('input', updateBrandPreview);
  brandFile?.addEventListener('change', updateBrandPreview);
  backgroundUrl?.addEventListener('input', () => {
    if (backgroundClear instanceof HTMLInputElement) backgroundClear.checked = false;
    updateBackgroundPreview();
  });
  backgroundFile?.addEventListener('change', () => {
    if (backgroundFile.files?.length && backgroundClear instanceof HTMLInputElement) backgroundClear.checked = false;
    updateBackgroundPreview();
  });
  backgroundClear?.addEventListener('change', updateBackgroundPreview);
  visibility?.addEventListener('input', () => {
    if (visibilityOutput instanceof HTMLOutputElement) visibilityOutput.value = `${visibility.value}%`;
  });

  window.addEventListener('pagehide', () => {
    for (const url of objectUrls) URL.revokeObjectURL(url);
    objectUrls.clear();
  }, { once: true });
})();
