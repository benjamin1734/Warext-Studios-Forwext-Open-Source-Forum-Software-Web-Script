(() => {
  const editorForm = document.querySelector('[data-tag-seo-editor]');
  if (editorForm) {
    const title = editorForm.querySelector('[data-tag-seo-preview-title]');
    const description = editorForm.querySelector('[data-tag-seo-preview-description]');
    const titlePreview = editorForm.querySelector('.tag-seo-preview > span');
    const descriptionPreview = editorForm.querySelector('.tag-seo-preview > small');
    const updatePreview = () => {
      if (title && titlePreview) titlePreview.textContent = title.value.trim() || title.placeholder;
      if (description && descriptionPreview) descriptionPreview.textContent = description.value.trim() || 'Arama sonucu açıklaması burada görünür.';
    };
    title?.addEventListener('input', updatePreview);
    description?.addEventListener('input', updatePreview);
  }
  const editors = document.querySelectorAll('[data-tag-seo-word-count]');
  for (const editor of editors) {
    const output = editor.closest('label')?.querySelector('[data-tag-seo-word-count-output]');
    if (!output) continue;
    const update = () => {
      const words = (editor.value.match(/[\p{L}\p{N}]+(?:[’'-][\p{L}\p{N}]+)*/gu) || []).length;
      output.textContent = new Intl.NumberFormat('tr-TR').format(words);
      output.closest('small')?.classList.toggle('is-ready', words >= 1000);
    };
    editor.addEventListener('input', update);
    update();
  }
})();
