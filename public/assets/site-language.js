(() => {
  'use strict';

  const catalogNode = document.getElementById('forwext-language-catalog');
  if (!catalogNode || document.documentElement.lang !== 'en') return;

  let catalog;
  try {
    catalog = JSON.parse(catalogNode.textContent || '{}');
  } catch {
    return;
  }

  const protectedSelector = [
    'script', 'style', 'textarea', 'pre', 'code', 'blockquote',
    '.thread-post-body', '.thread-post-content', '.fx-rich-text', '.forum-last-content',
    '.forum-recent-content', '.thread-title', '.forum-thread-title', '.profile-wall-body',
    '.profile-wall-comment', '.member-hovercard-about', '.member-hovercard-signature',
    '.profile-overview-about', '.profile-signature', '.profile-about', '.group-description',
    '.group-about', '.group-event-description', '.group-discussion-content',
    '.market-detail-content', '.market-seller-about', '.market-card-body', '.market-card-title',
    '.portfolio-project-content', '.portfolio-project-title', '.minecraft-server-about',
    '.minecraft-server-about-copy', '.server-directory-card-content', '.server-name',
    '.giveaway-description', '.content-manager-copy', '.search-hit-content',
    '.thread-post-author-name', '.member-name', '.username', '.profile-name',
  ].join(',');

  const dynamicTranslations = Object.entries(catalog)
    .filter(([source]) => source.includes('${'))
    .map(([source, target]) => {
      const parts = source.split(/(\$\{[^}]+\})/g);
      const pattern = new RegExp(`^${parts.map((part) => /^\$\{[^}]+\}$/.test(part)
        ? '(.+?)'
        : part.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('')}$`);
      return { pattern, target, placeholders: parts.filter((part) => /^\$\{[^}]+\}$/.test(part)).length };
    });

  const translateValue = (value) => {
    if (Object.prototype.hasOwnProperty.call(catalog, value)) return catalog[value];
    for (const entry of dynamicTranslations) {
      const match = value.match(entry.pattern);
      if (!match) continue;
      let translated = entry.target;
      for (let index = 1; index <= entry.placeholders; index += 1) {
        translated = translated.replace(/\$\{[^}]+\}/, match[index]);
      }
      return translated;
    }
    const counted = value.match(/^(\d+)(.*)$/);
    if (counted && Object.prototype.hasOwnProperty.call(catalog, counted[2])) {
      return `${counted[1]}${catalog[counted[2]]}`;
    }
    return null;
  };

  window.ForwextLanguage = Object.assign(window.ForwextLanguage || {}, {
    translate: (value) => typeof value === 'string' ? (translateValue(value) ?? value) : value,
  });

  const protectedNode = (node) => {
    const element = node.nodeType === Node.ELEMENT_NODE ? node : node.parentElement;
    return !!element?.closest(protectedSelector);
  };

  const translateText = (node) => {
    if (protectedNode(node)) return;
    const current = node.nodeValue || '';
    const leading = current.match(/^\s*/)?.[0] || '';
    const trailing = current.match(/\s*$/)?.[0] || '';
    const phrase = current.slice(leading.length, current.length - trailing.length);
    const translated = translateValue(phrase);
    if (translated !== null && translated !== phrase) node.nodeValue = `${leading}${translated}${trailing}`;
  };

  const translateAttributes = (element) => {
    if (protectedNode(element)) return;
    for (const name of ['aria-label', 'placeholder', 'title', 'alt']) {
      const current = element.getAttribute(name);
      if (current === null) continue;
      const translated = translateValue(current);
      if (translated !== null && translated !== current) element.setAttribute(name, translated);
    }
  };

  const visit = (root) => {
    if (root.nodeType === Node.TEXT_NODE) {
      translateText(root);
      return;
    }
    if (root.nodeType !== Node.ELEMENT_NODE && root !== document) return;
    if (root.nodeType === Node.ELEMENT_NODE) translateAttributes(root);
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    let textNode;
    while ((textNode = walker.nextNode())) translateText(textNode);
    if (root.querySelectorAll) root.querySelectorAll('*').forEach(translateAttributes);
  };

  visit(document);
  const observer = new MutationObserver((records) => {
    for (const record of records) {
      if (record.type === 'characterData') {
        translateText(record.target);
      } else if (record.type === 'attributes') {
        translateAttributes(record.target);
      } else {
        record.addedNodes.forEach(visit);
      }
    }
  });
  observer.observe(document.documentElement, {
    subtree: true,
    childList: true,
    characterData: true,
    attributes: true,
    attributeFilter: ['aria-label', 'placeholder', 'title', 'alt'],
  });
})();
