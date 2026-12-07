(() => {
  'use strict';

  const tagEditor = document.querySelector('[data-thread-tag-editor]');
  if (tagEditor instanceof HTMLElement) {
    const entry = tagEditor.querySelector('[data-thread-tag-entry]');
    const value = tagEditor.querySelector('[data-thread-tag-value]');
    const list = tagEditor.querySelector('[data-thread-tag-list]');
    const status = tagEditor.querySelector('[data-thread-tag-status]');
    const count = tagEditor.querySelector('[data-thread-tag-count]');
    const suggestions = tagEditor.parentElement?.querySelector('[data-thread-tag-suggestions]');
    const form = tagEditor.closest('form');
    if (entry instanceof HTMLInputElement && value instanceof HTMLInputElement
      && list instanceof HTMLElement && form instanceof HTMLFormElement) {
      const max = Math.max(1, Number.parseInt(tagEditor.dataset.maxTags || '5', 10) || 5);
      const endpoint = tagEditor.dataset.suggestEndpoint || '';
      const name = entry.name;
      const tags = [];
      let requestTimer = 0;
      let requestController = null;
      const keyOf = (tag) => tag.toLocaleLowerCase('tr-TR');
      const announce = (message) => {
        if (status instanceof HTMLElement) status.textContent = message;
      };
      const sync = () => { value.value = tags.join(', '); };
      const hideSuggestions = () => {
        if (!(suggestions instanceof HTMLElement)) return;
        suggestions.hidden = true;
        suggestions.replaceChildren();
        entry.setAttribute('aria-expanded', 'false');
      };
      const renderSuggestions = (items) => {
        if (!(suggestions instanceof HTMLElement)) return;
        const available = items.filter((tag) => typeof tag === 'string' && tag.trim() !== ''
          && !tags.some((selected) => keyOf(selected) === keyOf(tag)));
        suggestions.replaceChildren();
        if (available.length === 0) { hideSuggestions(); return; }
        available.forEach((tag) => {
          const option = document.createElement('button');
          option.type = 'button';
          option.className = 'thread-tag-suggestion';
          option.setAttribute('role', 'option');
          option.textContent = tag;
          option.addEventListener('mousedown', (event) => event.preventDefault());
          option.addEventListener('click', () => {
            if (add(tag)) { draw(); sync(); announce(`${tag} etiketi eklendi.`); }
            entry.value = '';
            hideSuggestions();
            entry.focus();
          });
          suggestions.append(option);
        });
        suggestions.hidden = false;
        entry.setAttribute('aria-expanded', 'true');
      };
      const suggest = () => {
        window.clearTimeout(requestTimer);
        if (requestController) requestController.abort();
        const query = entry.value.trim();
        if (!endpoint || query.length < 2 || tags.length >= max || /[,\n]/u.test(query)) {
          hideSuggestions();
          return;
        }
        requestTimer = window.setTimeout(async () => {
          requestController = new AbortController();
          try {
            const url = new URL(endpoint, window.location.href);
            url.searchParams.set('q', query);
            const response = await fetch(url, {
              credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' },
              signal: requestController.signal,
            });
            if (!response.ok) { hideSuggestions(); return; }
            const payload = await response.json();
            if (entry.value.trim() === query) renderSuggestions(Array.isArray(payload.tags) ? payload.tags : []);
          } catch (error) {
            if (error.name !== 'AbortError') hideSuggestions();
          }
        }, 180);
      };
      const draw = () => {
        list.replaceChildren();
        tags.forEach((tag, index) => {
          const chip = document.createElement('span');
          chip.className = 'thread-tag-chip';
          const label = document.createElement('span');
          label.textContent = tag;
          const remove = document.createElement('button');
          remove.type = 'button';
          remove.className = 'thread-tag-remove';
          remove.setAttribute('aria-label', `${tag} etiketini kaldır`);
          remove.textContent = '×';
          remove.addEventListener('click', () => {
            tags.splice(index, 1);
            draw();
            sync();
            announce(`${tag} etiketi kaldırıldı.`);
          });
          chip.append(label, remove);
          list.append(chip);
        });
        if (count instanceof HTMLOutputElement) {
          count.value = `${tags.length} / ${max}`;
          count.textContent = count.value;
        }
      };
      const add = (raw) => {
        const tag = raw.trim();
        if (!tag) return false;
        if (new TextEncoder().encode(tag).length > 64) {
          announce('Bir etiket en fazla 64 bayt olabilir.');
          return false;
        }
        if (tags.some((item) => keyOf(item) === keyOf(tag))) {
          announce('Bu etiket zaten eklendi.');
          return false;
        }
        if (tags.length >= max) {
          announce(`En fazla ${max} etiket ekleyebilirsin.`);
          return false;
        }
        tags.push(tag);
        return true;
      };
      const commitEntry = () => {
        const parts = entry.value.split(/[,\n]+/u);
        const added = parts.reduce((count, part) => count + (add(part) ? 1 : 0), 0);
        entry.value = '';
        draw();
        sync();
        if (added > 0) announce(`${added} etiket eklendi.`);
      };

      value.name = name;
      entry.removeAttribute('name');
      const initial = entry.value;
      entry.value = '';
      initial.split(/[,\n]+/u).forEach(add);
      draw();
      sync();
      entry.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ',') {
          event.preventDefault();
          commitEntry();
          hideSuggestions();
        } else if (event.key === 'ArrowDown' && suggestions instanceof HTMLElement && !suggestions.hidden) {
          const first = suggestions.querySelector('button');
          if (first instanceof HTMLButtonElement) { event.preventDefault(); first.focus(); }
        } else if (event.key === 'Escape') {
          hideSuggestions();
        } else if (event.key === 'Backspace' && entry.value === '' && tags.length > 0) {
          const removed = tags.pop();
          draw();
          sync();
          announce(`${removed} etiketi kaldırıldı.`);
        }
      });
      entry.addEventListener('input', () => {
        if (/[\n,，]/u.test(entry.value)) { commitEntry(); hideSuggestions(); }
        else suggest();
      });
      entry.addEventListener('blur', () => { commitEntry(); window.setTimeout(hideSuggestions, 120); });
      form.addEventListener('submit', commitEntry);
    }
  }

  const title = document.getElementById('thread-create-title');
  const counter = document.querySelector('[data-thread-title-count]');
  if (!(title instanceof HTMLInputElement) || !(counter instanceof HTMLOutputElement)) return;

  const update = () => {
    counter.value = `${Array.from(title.value).length} / ${title.maxLength}`;
    counter.textContent = counter.value;
  };

  title.addEventListener('input', update);
  update();

  const forumPicker = document.querySelector('[data-thread-create-forum]');
  const form = forumPicker instanceof HTMLSelectElement ? forumPicker.closest('form') : null;
  if (!(forumPicker instanceof HTMLSelectElement) || !(form instanceof HTMLFormElement)) return;

  const currentForumUrl = forumPicker.value;
  forumPicker.addEventListener('change', () => {
    const targetUrl = forumPicker.value;
    if (!targetUrl || targetUrl === currentForumUrl) return;

    const hasDraftContent = Array.from(new FormData(form).entries()).some(([name, value]) => {
      if (['_csrf', 'draft_revision', 'intent', 'next_forum_slug'].includes(name)) return false;
      if (value instanceof File) return value.size > 0;
      return typeof value === 'string' && value.trim() !== '';
    });

    if (!hasDraftContent) {
      window.location.assign(targetUrl);
      return;
    }

    const confirmed = window.confirm(
      'Bu forumdaki taslağı kaydedip seçtiğin foruma geçelim mi? Ek dosyaları yeniden seçmen gerekir.',
    );
    if (!confirmed) {
      forumPicker.value = currentForumUrl;
      return;
    }

    const selectedOption = forumPicker.selectedOptions[0];
    const nextForumField = form.querySelector('input[name="next_forum_slug"]');
    const saveDraftButton = form.querySelector('button[name="intent"][value="save_draft"]');
    if (!(selectedOption instanceof HTMLOptionElement)
      || !(nextForumField instanceof HTMLInputElement)
      || !(saveDraftButton instanceof HTMLButtonElement)) {
      forumPicker.value = currentForumUrl;
      return;
    }

    nextForumField.value = selectedOption.dataset.forumSlug || '';
    form.requestSubmit(saveDraftButton);
  });
})();
