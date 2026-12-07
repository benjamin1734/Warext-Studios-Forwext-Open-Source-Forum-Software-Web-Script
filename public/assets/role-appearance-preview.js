(() => {
  'use strict';

  const glyphs = { shield: '◆', star: '✦', crown: '♛', hammer: '⚒', check: '✓', diamond: '◇' };
  const colorPattern = /^#[0-9a-f]{6}$/i;

  document.querySelectorAll('form.ac-role-appearance-form').forEach((form) => {
    const section = form.parentElement;
    const preview = section?.querySelector('.ac-role-preview .profile-role-banner');
    const status = section?.querySelector('[data-role-preview-status]');
    if (!(preview instanceof HTMLElement)) return;

    const wrapper = form.closest('.ac-access-role-grid');
    const nameInput = wrapper?.querySelector('form:not(.ac-role-appearance-form) input[name="name"]');
    const name = preview.querySelector('.profile-role-banner-name');
    const detail = preview.querySelector('.profile-role-banner-detail');
    let uploadedIconUrl = null;
    let activeUpload = null;

    const field = (key) => form.elements.namedItem(key);
    const value = (key) => {
      const control = field(key);
      return control instanceof HTMLInputElement || control instanceof HTMLSelectElement
        ? control.value.trim()
        : '';
    };
    const checkbox = (key) => {
      const control = field(key);
      return control instanceof HTMLInputElement && control.checked;
    };
    const validColor = (key) => {
      const color = value(key);
      return colorPattern.test(color) ? color : '';
    };

    const updateIcon = () => {
      let icon = value('custom_icon');
      const upload = field('role_icon_image');
      const uploadedFile = upload instanceof HTMLInputElement ? upload.files?.[0] : null;
      const existingIcon = value('existing_custom_icon');
      if (checkbox('clear_custom_icon')) icon = '';

      if (uploadedFile instanceof File && uploadedFile.type.startsWith('image/')) {
        if (uploadedFile !== activeUpload) {
          if (uploadedIconUrl !== null) URL.revokeObjectURL(uploadedIconUrl);
          activeUpload = uploadedFile;
          uploadedIconUrl = URL.createObjectURL(uploadedFile);
        }
        icon = uploadedIconUrl;
      } else {
        if (activeUpload !== null) {
          URL.revokeObjectURL(uploadedIconUrl);
          uploadedIconUrl = null;
          activeUpload = null;
        }
        if (icon === '' && existingIcon !== '' && !checkbox('clear_custom_icon')) {
          icon = existingIcon;
        }
      }

      let replacement = null;
      if (icon !== '') {
        if (icon.startsWith('blob:') || /^\/uploads\/role-icons\/[a-f0-9]{32}\.(?:png|jpe?g|webp)$/i.test(icon)) {
          replacement = document.createElement('img');
          replacement.className = 'profile-role-banner-icon profile-role-banner-image';
          const actionPath = new URL(form.action, window.location.origin).pathname;
          const basePath = actionPath.replace(/\/admin\/access\/?$/, '');
          replacement.src = icon.startsWith('blob:') ? icon : `${basePath}${icon}`;
        } else {
          replacement = document.createElement('span');
          replacement.className = 'profile-role-banner-icon profile-role-banner-icon--custom';
          replacement.textContent = icon;
        }
        replacement.setAttribute('aria-hidden', 'true');
      } else {
        const selected = value('icon');
        if (glyphs[selected]) {
          replacement = document.createElement('span');
          replacement.className = 'profile-role-banner-icon';
          replacement.textContent = glyphs[selected];
          replacement.setAttribute('aria-hidden', 'true');
        }
      }

      preview.querySelector('.profile-role-banner-icon, .profile-role-banner-image')?.remove();
      if (replacement) preview.prepend(replacement);
    };

    const update = () => {
      const textColor = validColor('text_color');
      const bannerColor = validColor('banner_color');
      const gradientFrom = validColor('gradient_from');
      const gradientTo = validColor('gradient_to');
      const angleRaw = value('gradient_angle');
      const angle = Number.isFinite(Number(angleRaw)) ? Math.max(0, Math.min(360, Number(angleRaw))) : 90;
      const styles = [
        ['--profile-role-text', textColor],
        ['--profile-role-bg', bannerColor],
        ['--profile-role-gradient-from', gradientFrom],
        ['--profile-role-gradient-to', gradientTo],
      ];
      styles.forEach(([property, setting]) => {
        if (setting === '') preview.style.removeProperty(property);
        else preview.style.setProperty(property, setting);
      });
      if (gradientFrom !== '' && gradientTo !== '') {
        preview.style.setProperty('--profile-role-gradient-angle', `${angle}deg`);
        preview.classList.add('profile-role-banner--gradient');
      } else {
        preview.style.removeProperty('--profile-role-gradient-angle');
        preview.classList.remove('profile-role-banner--gradient');
      }

      const pattern = value('pattern');
      const animation = value('animation');
      if (pattern !== '') preview.dataset.pattern = pattern;
      if (animation !== '') preview.dataset.animation = animation;
      preview.dataset.showMobile = checkbox('show_mobile') ? 'true' : 'false';

      const bannerText = value('banner_text');
      let currentDetail = preview.querySelector('.profile-role-banner-detail');
      if (bannerText !== '') {
        if (!(currentDetail instanceof HTMLElement)) {
          currentDetail = document.createElement('span');
          currentDetail.className = 'profile-role-banner-detail';
          preview.append(currentDetail);
        }
        currentDetail.textContent = bannerText;
      } else if (currentDetail) {
        currentDetail.remove();
      }

      if (name instanceof HTMLElement && nameInput instanceof HTMLInputElement) {
        name.textContent = nameInput.value.trim() || 'Rol adı';
      }
      updateIcon();
      if (status instanceof HTMLElement) status.textContent = 'Kaydedilmedi · önizleme anında güncelleniyor';
    };

    form.addEventListener('input', update);
    form.addEventListener('change', update);
    nameInput?.addEventListener('input', update);
    window.addEventListener('pagehide', () => {
      if (uploadedIconUrl !== null) URL.revokeObjectURL(uploadedIconUrl);
    }, { once: true });
  });
})();
