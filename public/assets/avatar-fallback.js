(() => {
  'use strict';

  const relatedAvatarFallback = (image) => {
    // Avatar renderers place each fallback beside its own image. Restrict the
    // lookup to siblings so a nearby member card can never lend its initials.
    const siblings = image.parentElement?.children ?? [];
    for (const sibling of siblings) {
      if (sibling !== image && sibling instanceof HTMLElement && sibling.hasAttribute('data-avatar-fallback')) {
        return sibling;
      }
    }
    return null;
  };

  const showFallback = (image) => {
    if (!(image instanceof HTMLImageElement)) return;
    const fallback = image.hasAttribute('data-member-avatar-image')
      ? relatedAvatarFallback(image)
      : image.hasAttribute('data-market-cover-image')
        ? image.parentElement?.querySelector('[data-market-cover-fallback]')
        : null;
    image.hidden = true;
    // Component styles often set display:block!important on avatar images.
    // The browser's [hidden] rule (and some component selectors) can then lose
    // the cascade, leaving a broken-image glyph over the fallback initial.
    image.style.removeProperty('visibility');
    image.style.setProperty('display', 'none', 'important');
    // Several forum renderers intentionally keep the user's initial visible
    // underneath the image instead of emitting a separate fallback node.
    // Hide a failed image in those layouts too, so the browser's broken-image
    // glyph cannot cover the initial or leave a broken avatar frame.
    if (fallback instanceof HTMLElement) fallback.hidden = false;
  };

  const showPending = (image) => {
    if (!(image instanceof HTMLImageElement)) return;
    const fallback = image.hasAttribute('data-member-avatar-image')
      ? relatedAvatarFallback(image)
      : null;
    image.hidden = false;
    // Keep the element in the layout so native lazy loading can start. Using
    // display:none here can prevent an offscreen avatar request from ever firing.
    image.style.removeProperty('display');
    image.style.setProperty('visibility', 'hidden', 'important');
    if (fallback instanceof HTMLElement) fallback.hidden = false;
  };
  const showImage = (image) => {
    if (!(image instanceof HTMLImageElement)) return;
    const fallback = image.hasAttribute('data-member-avatar-image')
      ? relatedAvatarFallback(image)
      : image.hasAttribute('data-market-cover-image')
        ? image.parentElement?.querySelector('[data-market-cover-fallback]')
        : null;
    image.hidden = false;
    image.style.removeProperty('display');
    image.style.removeProperty('visibility');
    if (fallback instanceof HTMLElement) fallback.hidden = true;
  };

  document.addEventListener('error', (event) => showFallback(event.target), true);
  document.addEventListener('load', (event) => showImage(event.target), true);

  const scanFailedImages = () => {
    document.querySelectorAll('img[data-member-avatar-image], img[data-market-cover-image]').forEach((image) => {
      if (!(image instanceof HTMLImageElement)) return;
      if (!image.complete) {
        // Keep the user's monogram visible while a remote/private media request
        // is pending. The image element itself has an opaque background in some
        // member-card layouts and otherwise covers the fallback with a blank disc.
        if (image.hasAttribute('data-member-avatar-image')) showPending(image);
        return;
      }
      if (image.naturalWidth === 0) showFallback(image);
      else showImage(image);
    });
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', scanFailedImages, { once: true });
  } else {
    scanFailedImages();
  }
})();
