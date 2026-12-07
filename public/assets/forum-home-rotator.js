(() => {
  const root = document.querySelector('[data-home-hero-carousel]');
  if (!root) return;

  const slides = [...root.querySelectorAll('[data-home-carousel-slide]')];
  const controls = root.querySelector('[data-home-carousel-controls]');
  const dots = root.querySelector('[data-home-carousel-dots]');
  const previous = root.querySelector('[data-home-carousel-previous]');
  const next = root.querySelector('[data-home-carousel-next]');
  if (slides.length < 2 || !controls || !dots || !previous || !next) return;

  let current = 0;
  let timer = 0;
  let pointerInside = false;
  let keyboardInside = false;
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  let touchStart = null;

  const dotButtons = slides.map((_, index) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.setAttribute('aria-label', `Slayt ${index + 1}'i göster`);
    button.addEventListener('click', () => show(index));
    dots.append(button);
    return button;
  });

  function clearTimer() {
    window.clearTimeout(timer);
    timer = 0;
  }

  function schedule() {
    clearTimer();
    if (pointerInside || keyboardInside || document.hidden || reduceMotion.matches) return;
    timer = window.setTimeout(() => show(current + 1), 8000);
  }

  function show(index) {
    current = (index + slides.length) % slides.length;
    slides.forEach((slide, slideIndex) => {
      slide.hidden = slideIndex !== current;
      slide.classList.toggle('is-active', slideIndex === current);
    });
    dotButtons.forEach((button, dotIndex) => {
      if (dotIndex === current) button.setAttribute('aria-current', 'true');
      else button.removeAttribute('aria-current');
    });
    schedule();
  }

  previous.addEventListener('click', () => show(current - 1));
  next.addEventListener('click', () => show(current + 1));
  root.addEventListener('keydown', (event) => {
    if (!['ArrowLeft', 'ArrowRight'].includes(event.key)
      || event.target instanceof HTMLElement && event.target.matches('input,textarea,select,[contenteditable="true"]')
    ) return;
    event.preventDefault();
    show(current + (event.key === 'ArrowRight' ? 1 : -1));
  });
  root.addEventListener('pointerdown', (event) => {
    if (event.pointerType !== 'touch' || !event.isPrimary
      || event.target instanceof Element && event.target.closest('a,button,input,textarea,select,[contenteditable="true"]')
    ) return;
    touchStart = { x: event.clientX, y: event.clientY };
  }, { passive: true });
  root.addEventListener('pointerup', (event) => {
    if (touchStart === null || event.pointerType !== 'touch') return;
    const deltaX = event.clientX - touchStart.x;
    const deltaY = event.clientY - touchStart.y;
    touchStart = null;
    if (Math.abs(deltaX) < 48 || Math.abs(deltaX) < Math.abs(deltaY) * 1.2) return;
    show(current + (deltaX < 0 ? 1 : -1));
  }, { passive: true });
  root.addEventListener('pointercancel', () => { touchStart = null; }, { passive: true });
  root.addEventListener('mouseenter', () => { pointerInside = true; clearTimer(); });
  root.addEventListener('mouseleave', () => { pointerInside = false; schedule(); });
  root.addEventListener('focusin', () => { keyboardInside = true; clearTimer(); });
  root.addEventListener('focusout', (event) => {
    if (!root.contains(event.relatedTarget)) {
      keyboardInside = false;
      schedule();
    }
  });
  document.addEventListener('visibilitychange', schedule);
  reduceMotion.addEventListener?.('change', schedule);

  controls.hidden = false;
  show(0);
})();
