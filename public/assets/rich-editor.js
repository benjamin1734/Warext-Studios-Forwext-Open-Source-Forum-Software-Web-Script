(() => {
    'use strict';

    let unicodeWords = null;
    let mentionToken = null;
    try {
        unicodeWords = new RegExp("[\\p{L}\\p{N}]+(?:['’_-][\\p{L}\\p{N}]+)*", 'gu');
        mentionToken = new RegExp('(?:^|\\s)@([\\p{L}\\p{N}._-]{1,32})$', 'u');
    } catch (_error) {
        unicodeWords = /[A-Za-z0-9]+(?:['_-][A-Za-z0-9]+)*/g;
        mentionToken = /(?:^|\s)@([A-Za-z0-9._-]{1,32})$/;
    }

    const translate = (value) => window.ForwextLanguage?.translate(value) ?? value;

    const byteLength = (value) => {
        if (typeof TextEncoder !== 'undefined') return new TextEncoder().encode(value).length;
        return new Blob([value]).size;
    };

    const metrics = (value) => {
        const characters = Array.from(value).length;
        const matches = value.match(unicodeWords);
        return { characters, words: matches === null ? 0 : matches.length, bytes: byteLength(value) };
    };

    const number = (root, name, fallback = 0) => {
        const raw = root.dataset[name];
        if (raw === undefined || raw === '') return fallback;
        const parsed = Number.parseInt(raw, 10);
        return Number.isFinite(parsed) ? parsed : fallback;
    };

    const optionalNumber = (root, name) => {
        const raw = root.dataset[name];
        if (raw === undefined || raw === '') return null;
        const parsed = Number.parseInt(raw, 10);
        return Number.isFinite(parsed) ? parsed : null;
    };

    const localViolations = (root, current) => {
        const violations = [];
        const minCharacters = number(root, 'minCharacters', 0);
        const maxCharacters = number(root, 'maxCharacters', Number.MAX_SAFE_INTEGER);
        const maxBytes = number(root, 'maxBytes', Number.MAX_SAFE_INTEGER);
        const minWords = number(root, 'minWords', 0);
        const maxWords = optionalNumber(root, 'maxWords');
        if (current.characters > 0 && current.characters < minCharacters) violations.push('characters.minimum');
        if (current.characters > maxCharacters) violations.push('characters.maximum');
        if (current.bytes > maxBytes) violations.push('bytes.maximum');
        if (current.characters > 0 && current.words < minWords) violations.push('words.minimum');
        if (maxWords !== null && current.words > maxWords) violations.push('words.maximum');
        return violations;
    };

    const validityMessage = (violations) => {
        if (violations.length === 0) return '';
        if (violations.includes('bytes.maximum')) return translate('İçerik byte sınırını aşıyor.');
        if (violations.includes('characters.maximum')) return translate('İçerik karakter sınırını aşıyor.');
        if (violations.includes('characters.minimum')) return translate('İçerik minimum karakter sınırının altında.');
        if (violations.includes('words.maximum')) return translate('İçerik kelime sınırını aşıyor.');
        if (violations.includes('words.minimum')) return translate('İçerik minimum kelime sınırının altında.');
        return 'İçerik sınırları karşılamıyor.';
    };

    const updateMetrics = (root, source) => {
        const current = metrics(source.value);
        const violations = localViolations(root, current);
        const characterNode = root.querySelector('[data-fx-editor-characters]');
        const wordNode = root.querySelector('[data-fx-editor-words]');
        const byteNode = root.querySelector('[data-fx-editor-bytes]');
        const status = root.querySelector('[data-fx-editor-status]');
        if (characterNode) characterNode.textContent = String(current.characters);
        if (wordNode) wordNode.textContent = String(current.words);
        if (byteNode) byteNode.textContent = String(current.bytes);
        source.setCustomValidity(validityMessage(violations));
        root.classList.toggle('fx-editor--invalid', violations.length > 0);
        if (status && status.dataset.previewState !== 'loading') {
            if (current.characters === 0) {
                status.textContent = '';
                delete status.dataset.previewState;
            } else {
                status.textContent = violations.length === 0 ? 'Sınırlar uygun.' : validityMessage(violations);
            }
        }
        return { current, violations };
    };

    const replaceRange = (source, start, end, replacement, cursorOffset = replacement.length) => {
        source.setRangeText(replacement, start, end, 'end');
        const cursor = start + cursorOffset;
        source.setSelectionRange(cursor, cursor);
        source.dispatchEvent(new Event('input', { bubbles: true }));
        source.focus();
    };

    const recordHistory = (root, source, event) => {
        const history = root._fxEditorHistory;
        if (!history || history.lastValue === source.value) return;
        const inputType = typeof InputEvent !== 'undefined' && event instanceof InputEvent ? event.inputType : '';
        const now = Date.now();
        const shouldGroupTyping = inputType === 'insertText' && now - history.lastChangeAt < 850;
        if (!shouldGroupTyping) {
            history.undo.push({ value: history.lastValue, start: history.lastSelectionStart, end: history.lastSelectionEnd });
            if (history.undo.length > 120) history.undo.shift();
        }
        history.redo = [];
        history.lastValue = source.value;
        history.lastSelectionStart = source.selectionStart ?? source.value.length;
        history.lastSelectionEnd = source.selectionEnd ?? history.lastSelectionStart;
        history.lastChangeAt = now;
    };

    const moveHistory = (root, source, direction) => {
        const history = root._fxEditorHistory;
        if (!history) return false;
        const from = direction === 'undo' ? history.undo : history.redo;
        const to = direction === 'undo' ? history.redo : history.undo;
        const previous = from.pop();
        if (!previous) {
            setStatus(root, direction === 'undo' ? 'Geri alınacak değişiklik yok.' : 'Yinelenecek değişiklik yok.');
            return false;
        }
        to.push({ value: source.value, start: source.selectionStart ?? source.value.length, end: source.selectionEnd ?? source.value.length });
        source.value = previous.value;
        source.setSelectionRange(
            Math.min(previous.start, source.value.length),
            Math.min(previous.end, source.value.length),
        );
        history.lastValue = source.value;
        history.lastSelectionStart = source.selectionStart ?? source.value.length;
        history.lastSelectionEnd = source.selectionEnd ?? history.lastSelectionStart;
        history.lastChangeAt = 0;
        source.dispatchEvent(new Event('input', { bubbles: true }));
        source.focus();
        setStatus(root, direction === 'undo' ? 'Değişiklik geri alındı.' : 'Değişiklik yinelendi.');
        return true;
    };

    const clearFormatting = (source) => {
        const selectionStart = source.selectionStart ?? 0;
        const selectionEnd = source.selectionEnd ?? selectionStart;
        const hasSelection = selectionEnd > selectionStart;
        const start = hasSelection ? selectionStart : 0;
        const end = hasSelection ? selectionEnd : source.value.length;
        const selected = source.value.slice(start, end);
        const plain = selected.replace(/\[(?:\/?(?:b|i|u|s|color|size|font|align|left|center|right|justify|heading|quote|code|icode|spoiler|ispoiler|indent|list|url|email|img|media|embed|table|tr|th|td)(?:=[^\]\r\n]*)?|hr|\*)\]/gi, '');
        replaceRange(source, start, end, plain);
    };

    const replaceSelection = (source, replacement, cursorOffset = replacement.length) => {
        const start = source.selectionStart ?? source.value.length;
        const end = source.selectionEnd ?? start;
        replaceRange(source, start, end, replacement, cursorOffset);
    };

    const wrapSelection = (source, open, close) => {
        const start = source.selectionStart ?? 0;
        const end = source.selectionEnd ?? start;
        const selected = source.value.slice(start, end);
        const replacement = `${open}${selected}${close}`;
        source.setRangeText(replacement, start, end, 'end');
        if (selected === '') {
            const cursor = start + open.length;
            source.setSelectionRange(cursor, cursor);
        } else {
            source.setSelectionRange(start + open.length, start + open.length + selected.length);
        }
        source.dispatchEvent(new Event('input', { bubbles: true }));
        source.focus();
    };

    const wrapListSelection = (source, numbered = false) => {
        const start = source.selectionStart ?? 0;
        const end = source.selectionEnd ?? start;
        const selected = source.value.slice(start, end);
        const lines = (selected || 'Liste öğesi').split(/\r?\n/).map((line) => line.trim()).filter(Boolean);
        const replacement = `${numbered ? '[list=1]' : '[list]'}\n${lines.map((line) => `[*]${line}`).join('\n')}\n[/list]`;
        replaceRange(source, start, end, replacement);
    };

    const setStatus = (root, message, state = '') => {
        const status = root.querySelector('[data-fx-editor-status]');
        if (!status) return;
        status.textContent = translate(message);
        status.dataset.previewState = state;
    };

    const hideMentionMenu = (root) => {
        const menu = root.querySelector('[data-fx-editor-mention-menu]');
        if (!(menu instanceof HTMLElement)) return;
        menu.replaceChildren();
        menu.hidden = true;
    };

    const mentionContext = (source) => {
        const cursor = source.selectionStart ?? 0;
        if (cursor !== (source.selectionEnd ?? cursor)) return null;
        const before = source.value.slice(0, cursor);
        const match = before.match(mentionToken);
        if (!match || typeof match[1] !== 'string') return null;
        const query = match[1];
        return { query, start: cursor - query.length - 1, end: cursor };
    };

    const fetchMentionItems = async (root, query) => {
        const endpoint = root.dataset.mentionUrl;
        if (!endpoint) return [];
        const response = await fetch(`${endpoint}?q=${encodeURIComponent(query)}&limit=8`, {
            method: 'GET', credentials: 'same-origin', headers: { Accept: 'application/json' },
        });
        const payload = await response.json();
        if (!response.ok || !Array.isArray(payload.items)) return [];
        return payload.items.filter((item) => item && typeof item.id === 'string'
            && /^[a-f0-9]{32}$/.test(item.id) && typeof item.label === 'string');
    };

    const renderMentionMenu = (root, source, context, items) => {
        const menu = root.querySelector('[data-fx-editor-mention-menu]');
        if (!(menu instanceof HTMLElement)) return;
        menu.replaceChildren();
        if (items.length === 0) {
            menu.hidden = true;
            return;
        }
        items.forEach((item) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.setAttribute('role', 'option');
            button.className = 'fx-editor__mention-option';
            button.textContent = item.label;
            button.addEventListener('mousedown', (event) => event.preventDefault());
            button.addEventListener('click', () => {
                replaceRange(source, context.start, context.end, `[mention=${item.id}]`);
                hideMentionMenu(root);
                setStatus(root, `${item.label} eklendi.`);
            });
            menu.append(button);
        });
        menu.hidden = false;
    };

    const scheduleMentionAutocomplete = (root, source) => {
        window.clearTimeout(root._fxMentionTimer);
        root._fxMentionSerial = (root._fxMentionSerial ?? 0) + 1;
        const serial = root._fxMentionSerial;
        const context = mentionContext(source);
        if (context === null) {
            hideMentionMenu(root);
            return;
        }
        root._fxMentionTimer = window.setTimeout(async () => {
            try {
                const items = await fetchMentionItems(root, context.query);
                if (serial !== root._fxMentionSerial) return;
                const current = mentionContext(source);
                if (current === null || current.start !== context.start || current.query !== context.query) return;
                renderMentionMenu(root, source, current, items);
            } catch (_error) {
                if (serial === root._fxMentionSerial) hideMentionMenu(root);
            }
        }, 150);
    };

    const requestQuote = async (root, source, postId) => {
        const endpoint = root.dataset.quoteUrl;
        if (!endpoint || !/^[a-f0-9]{32}$/.test(postId)) {
            setStatus(root, 'Geçerli mesaj kimliği bulunamadı.');
            return false;
        }
        setStatus(root, 'Alıntı hazırlanıyor…', 'loading');
        try {
            const response = await fetch(`${endpoint}?post_id=${encodeURIComponent(postId)}`, {
                method: 'GET', credentials: 'same-origin', headers: { Accept: 'application/json' },
            });
            const payload = await response.json();
            if (!response.ok || typeof payload.bbcode !== 'string') {
                setStatus(root, 'Mesaj alıntılanamıyor.');
                return false;
            }
            replaceSelection(source, payload.bbcode);
            setStatus(root, 'Alıntı eklendi.');
            return true;
        } catch (_error) {
            setStatus(root, 'Alıntı isteği başarısız oldu.');
            return false;
        }
    };

    const renderLinkPreview = (root, preview) => {
        const container = root.querySelector('[data-fx-editor-link-preview]');
        if (!(container instanceof HTMLElement)) return;
        container.replaceChildren();
        const card = document.createElement('div');
        card.className = 'fx-editor__link-card';
        const heading = document.createElement('strong');
        heading.textContent = preview.title || preview.host || 'Bağlantı';
        const host = document.createElement('span');
        host.textContent = preview.host || '';
        card.append(heading, host);
        if (preview.description) {
            const description = document.createElement('p');
            description.textContent = preview.description;
            card.append(description);
        }
        const actions = document.createElement('div');
        actions.className = 'fx-editor__link-actions';
        const embed = document.createElement('button');
        embed.type = 'button';
        embed.textContent = 'Embed olarak ekle';
        embed.addEventListener('click', () => {
            const source = root.querySelector('[data-fx-editor-source]');
            if (source instanceof HTMLTextAreaElement && typeof preview.url === 'string') {
                replaceSelection(source, `[embed]${preview.url}[/embed]`);
                container.hidden = true;
            }
        });
        actions.append(embed);
        card.append(actions);
        container.append(card);
        container.hidden = false;
    };

    const requestLinkPreview = async (root, url) => {
        const endpoint = root.dataset.linkPreviewUrl;
        if (!endpoint) return false;
        setStatus(root, 'Link önizlemesi hazırlanıyor…', 'loading');
        try {
            const body = new URLSearchParams();
            body.set('url', url);
            const response = await fetch(endpoint, {
                method: 'POST', credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                    'X-Forwext-Editor': '1',
                },
                body: body.toString(),
            });
            const payload = await response.json();
            if (!response.ok || typeof payload.url !== 'string') {
                setStatus(root, 'Link önizlemesi oluşturulamadı.');
                return false;
            }
            renderLinkPreview(root, payload);
            setStatus(root, 'Link önizlemesi hazır.');
            return true;
        } catch (_error) {
            setStatus(root, 'Link önizlemesi isteği başarısız oldu.');
            return false;
        }
    };

    const codePointIndexToCodeUnit = (value, index) => Array.from(value).slice(0, Math.max(0, index)).join('').length;

    const hideSpellcheck = (root) => {
        const container = root.querySelector('[data-fx-editor-spellcheck]');
        if (!(container instanceof HTMLElement)) return;
        container.replaceChildren();
        container.hidden = true;
    };

    const renderSpellcheck = (root, source, payload, snapshot) => {
        const container = root.querySelector('[data-fx-editor-spellcheck]');
        if (!(container instanceof HTMLElement)) return;
        container.replaceChildren();

        const issues = Array.isArray(payload.issues) ? payload.issues : [];
        const heading = document.createElement('strong');
        heading.textContent = issues.length === 0
            ? 'Yazım denetimi: sorun bulunamadı.'
            : 'Yazım denetimi: ' + issues.length + ' öneri';
        container.append(heading);

        if (issues.length === 0) {
            container.hidden = false;
            return;
        }

        const snapshotCharacters = Array.from(snapshot);
        issues.forEach((issue) => {
            if (!issue || typeof issue.word !== 'string'
                || !Number.isInteger(issue.start) || issue.start < 0
                || !Number.isInteger(issue.length) || issue.length < 1
                || !Array.isArray(issue.suggestions)
            ) return;

            const item = document.createElement('div');
            item.className = 'fx-editor__spellcheck-item';

            const context = document.createElement('button');
            context.type = 'button';
            context.className = 'fx-editor__spellcheck-context';
            const contextStart = Math.max(0, issue.start - 18);
            const contextEnd = Math.min(snapshotCharacters.length, issue.start + issue.length + 18);
            context.append(document.createTextNode(snapshotCharacters.slice(contextStart, issue.start).join('')));
            const mark = document.createElement('mark');
            mark.textContent = snapshotCharacters.slice(issue.start, issue.start + issue.length).join('');
            context.append(mark);
            context.append(document.createTextNode(snapshotCharacters.slice(issue.start + issue.length, contextEnd).join('')));
            context.addEventListener('click', () => {
                if (source.value !== snapshot) {
                    setStatus(root, 'Metin değişti; yazım denetimini yeniden çalıştır.');
                    hideSpellcheck(root);
                    return;
                }
                const start = codePointIndexToCodeUnit(snapshot, issue.start);
                const end = codePointIndexToCodeUnit(snapshot, issue.start + issue.length);
                source.setSelectionRange(start, end);
                source.focus();
            });
            item.append(context);

            const suggestions = document.createElement('div');
            suggestions.className = 'fx-editor__spellcheck-suggestions';
            issue.suggestions
                .filter((value) => typeof value === 'string' && value.length > 0)
                .slice(0, 8)
                .forEach((suggestion) => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.textContent = suggestion;
                    button.addEventListener('click', () => {
                        if (source.value !== snapshot) {
                            setStatus(root, 'Metin değişti; yazım denetimini yeniden çalıştır.');
                            hideSpellcheck(root);
                            return;
                        }
                        const start = codePointIndexToCodeUnit(snapshot, issue.start);
                        const end = codePointIndexToCodeUnit(snapshot, issue.start + issue.length);
                        replaceRange(source, start, end, suggestion);
                        hideSpellcheck(root);
                        setStatus(root, 'Öneri uygulandı. Denetimi yeniden çalıştırabilirsin.');
                    });
                    suggestions.append(button);
                });
            item.append(suggestions);
            container.append(item);
        });

        container.hidden = false;
    };

    const requestSpellcheck = async (root, source) => {
        const endpoint = root.dataset.spellcheckUrl;
        if (!endpoint) return false;
        const snapshot = source.value;
        if (snapshot.trim() === '') {
            hideSpellcheck(root);
            setStatus(root, 'Yazım denetimi için metin gerekli.');
            return false;
        }

        setStatus(root, 'Yazım denetleniyor…', 'loading');
        try {
            const body = new URLSearchParams();
            body.set('source', snapshot);
            body.set('language', root.dataset.spellcheckLanguage || 'tr-tr');
            const response = await fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                },
                body: body.toString(),
            });
            const payload = await response.json();
            if (!response.ok || !Array.isArray(payload.issues)) {
                hideSpellcheck(root);
                setStatus(root, response.status === 403
                    ? 'Yazım denetimi için yetkin yok.'
                    : 'Yazım denetimi tamamlanamadı.');
                return false;
            }
            if (source.value !== snapshot) {
                hideSpellcheck(root);
                setStatus(root, 'Metin denetim sırasında değişti; tekrar çalıştır.');
                return false;
            }
            renderSpellcheck(root, source, payload, snapshot);
            setStatus(root, payload.issues.length === 0
                ? 'Yazım denetimi tamamlandı; öneri yok.'
                : payload.issues.length + ' yazım önerisi bulundu.');
            return true;
        } catch (_error) {
            hideSpellcheck(root);
            setStatus(root, 'Yazım denetimi isteği başarısız oldu.');
            return false;
        }
    };
    const requestPreview = async (root, source) => {
        const endpoint = root.dataset.previewUrl;
        const preview = root.querySelector('[data-fx-editor-preview]');
        if (!endpoint || !preview) return;
        setStatus(root, 'Önizleme hazırlanıyor…', 'loading');
        try {
            const body = new URLSearchParams();
            body.set('source', source.value);
            const response = await fetch(endpoint, {
                method: 'POST', credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
                body: body.toString(),
            });
            const payload = await response.json();
            if (!response.ok || typeof payload.html !== 'string') {
                preview.hidden = true;
                setStatus(root, 'Önizleme oluşturulamadı.');
                return;
            }
            preview.innerHTML = payload.html;
            preview.hidden = false;
            setStatus(root, payload.valid === false ? 'Önizleme hazır; içerik limitleri karşılanmıyor.' : 'Önizleme hazır.');
        } catch (_error) {
            preview.hidden = true;
            setStatus(root, 'Önizleme isteği başarısız oldu.');
        }
    };

    const toggleEmoji = (root, button) => {
        const palette = root.querySelector('[data-fx-editor-emoji-palette]');
        if (!(palette instanceof HTMLElement)) return;
        palette.hidden = !palette.hidden;
        button.setAttribute('aria-expanded', palette.hidden ? 'false' : 'true');
    };

    const toolbarPopoverDefinitions = {
        color: { title: 'Metin rengi', fields: [{ name: 'value', label: 'Renk', type: 'color', value: '#64c98f' }] },
        size: { title: 'Yazı boyutu', fields: [{ name: 'value', label: 'Boyut', type: 'select', value: '3', options: [['1','Çok küçük'],['2','Küçük'],['3','Normal'],['4','Orta'],['5','Büyük'],['6','Çok büyük'],['7','En büyük']] }] },
        align: { title: 'Paragraf hizası', fields: [{ name: 'value', label: 'Hizalama', type: 'select', value: 'left', options: [['left','Sola'],['center','Ortala'],['right','Sağa'],['justify','İki yana']] }] },
        font: { title: 'Yazı tipi', fields: [{ name: 'value', label: 'Yazı tipi', type: 'select', value: 'Arial', options: [['Arial','Arial'],['Georgia','Georgia'],['Tahoma','Tahoma'],['Verdana','Verdana'],['Courier New','Courier New'],['Trebuchet MS','Trebuchet MS']] }] },
        heading: { title: 'Başlık ekle', fields: [{ name: 'value', label: 'Başlık düzeyi', type: 'select', value: '2', options: [['1','Büyük başlık'],['2','Orta başlık'],['3','Küçük başlık']] }] },
        image: { title: 'Görsel ekle', fields: [{ name: 'value', label: 'HTTPS görsel adresi', type: 'url', placeholder: 'https://ornek.com/gorsel.png', required: true }] },
        url: { title: 'Bağlantı ekle', fields: [{ name: 'value', label: 'HTTPS veya site içi adres', type: 'text', inputMode: 'url', placeholder: 'https://ornek.com veya /sayfa', required: true }] },
        email: { title: 'E-posta bağlantısı', fields: [{ name: 'value', label: 'E-posta adresi', type: 'email', placeholder: 'ad@ornek.com', required: true }] },
        embed: { title: 'Embed ekle', fields: [{ name: 'value', label: 'HTTPS embed adresi', type: 'url', placeholder: 'https://ornek.com/icerik', required: true }] },
        'link-preview': { title: 'Bağlantı önizlemesi', fields: [{ name: 'value', label: 'HTTPS adresi', type: 'url', placeholder: 'https://ornek.com', required: true }] },
        media: { title: 'Video veya medya ekle', fields: [
            { name: 'provider', label: 'Kaynak', type: 'select', value: 'youtube', options: [['youtube','YouTube'],['vimeo','Vimeo']] },
            { name: 'value', label: 'Video adresi veya kimliği', type: 'text', placeholder: 'Video bağlantısını veya kimliğini gir', required: true },
        ] },
        mention: { title: 'Kullanıcı etiketle', fields: [{ name: 'value', label: 'Kullanıcı adı', type: 'text', placeholder: 'Kullanıcı adını yaz', required: true }] },
        'quote-post': { title: 'Mesajı alıntıla', fields: [{ name: 'value', label: 'Mesaj kimliği', type: 'text', placeholder: 'Alıntılanacak mesaj kimliği', required: true }] },
    };

    const closeToolbarPopover = (root, restoreFocus = false) => {
        const popover = root.querySelector('[data-fx-editor-popover]');
        if (popover instanceof HTMLElement) popover.hidden = true;
        const trigger = root._fxEditorPopoverTrigger;
        if (trigger instanceof HTMLElement) trigger.setAttribute('aria-expanded', 'false');
        delete root._fxEditorPopoverTrigger;
        delete root._fxEditorPopoverRange;
        if (restoreFocus && trigger instanceof HTMLElement) trigger.focus();
    };

    const urlAllowed = (value, allowInternal = false) => {
        if (value === '' || /[\s<>\[\]\\]/.test(value)) return false;
        if (allowInternal && value.startsWith('/') && !value.startsWith('//')) return true;
        try {
            const url = new URL(value);
            return url.protocol === 'https:' && url.username === '' && url.password === '';
        } catch (_error) {
            return false;
        }
    };

    const insertAtSavedRange = (root, source, replacement, selectedOffset, selectedLength) => {
        const range = root._fxEditorPopoverRange ?? { start: source.value.length, end: source.value.length };
        source.setRangeText(replacement, range.start, range.end, 'end');
        const selectionStart = Math.min(range.start + selectedOffset, source.value.length);
        source.setSelectionRange(selectionStart, Math.min(selectionStart + selectedLength, source.value.length));
        source.dispatchEvent(new Event('input', { bubbles: true }));
        source.focus();
    };

    const applyToolbarPopover = async (root, source, command, values) => {
        const value = (values.value ?? '').trim();
        const range = root._fxEditorPopoverRange ?? { start: source.value.length, end: source.value.length };
        const selected = source.value.slice(range.start, range.end);
        const wrap = (open, close) => {
            const replacement = `${open}${selected}${close}`;
            insertAtSavedRange(root, source, replacement, open.length, selected.length);
        };
        if (command === 'color') return wrap(`[color=${value}]`, '[/color]');
        if (command === 'size') return wrap(`[size=${value}]`, '[/size]');
        if (command === 'align') return wrap(`[align=${value}]`, '[/align]');
        if (command === 'font') return wrap(`[font=${value}]`, '[/font]');
        if (command === 'heading') return wrap(`[heading=${value}]`, '[/heading]');
        if (command === 'image') {
            if (!urlAllowed(value)) { setStatus(root, 'Görsel adresi HTTPS kullanmalı.'); return false; }
            insertAtSavedRange(root, source, `[img]${value}[/img]`, `[img]${value}[/img]`.length, 0);
            return;
        }
        if (command === 'url') {
            if (!urlAllowed(value, true)) { setStatus(root, 'HTTPS bağlantısı veya / ile başlayan site içi adres gir.'); return false; }
            const label = selected || value;
            const open = `[url=${value}]`;
            insertAtSavedRange(root, source, `${open}${label}[/url]`, open.length, label.length);
            return;
        }
        if (command === 'email') {
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value) || /[\[\]]/.test(value)) { setStatus(root, 'Geçerli bir e-posta adresi gir.'); return false; }
            const label = selected || value;
            const open = `[email=${value}]`;
            insertAtSavedRange(root, source, `${open}${label}[/email]`, open.length, label.length);
            return;
        }
        if (command === 'embed') {
            if (!urlAllowed(value)) { setStatus(root, 'HTTPS embed adresi gir.'); return false; }
            const markup = `[embed]${value}[/embed]`;
            insertAtSavedRange(root, source, markup, markup.length, 0);
            return;
        }
        if (command === 'link-preview') {
            if (!urlAllowed(value)) { setStatus(root, 'HTTPS bağlantısı gir.'); return false; }
            await requestLinkPreview(root, value);
            return;
        }
        if (command === 'media') {
            const provider = values.provider === 'vimeo' ? 'vimeo' : 'youtube';
            if (value === '' || /[\r\n\[\]]/.test(value)) { setStatus(root, 'Geçerli bir video adresi veya kimliği gir.'); return false; }
            const markup = `[MEDIA=${provider}]${value}[/MEDIA]`;
            insertAtSavedRange(root, source, markup, markup.length, 0);
            return;
        }
        if (command === 'mention') {
            if (value === '' || /[\r\n\[\]]/.test(value)) { setStatus(root, 'Geçerli bir kullanıcı adı gir.'); return false; }
            setStatus(root, 'Kullanıcı aranıyor…', 'loading');
            try {
                const items = await fetchMentionItems(root, value);
                const lowered = value.toLocaleLowerCase();
                const item = items.find((candidate) => (candidate.username ?? '').toLocaleLowerCase() === lowered);
                if (!item) { setStatus(root, 'Kullanıcı bulunamadı.'); return false; }
                const markup = `[mention=${item.id}]`;
                insertAtSavedRange(root, source, markup, markup.length, 0);
                setStatus(root, `${item.label} eklendi.`);
                return true;
            } catch (_error) {
                setStatus(root, 'Kullanıcı araması başarısız oldu.');
                return false;
            }
        }
        if (command === 'quote-post') return requestQuote(root, source, value);
    };

    const openToolbarPopover = (root, source, trigger, command) => {
        const definition = toolbarPopoverDefinitions[command];
        if (!definition) return false;
        let popover = root.querySelector('[data-fx-editor-popover]');
        if (!(popover instanceof HTMLElement)) {
            popover = document.createElement('div');
            popover.className = 'fx-editor__popover';
            popover.dataset.fxEditorPopover = '';
            popover.id = `${root.id}-popover`;
            popover.setAttribute('role', 'dialog');
            popover.hidden = true;
            root.append(popover);
        }
        const start = source.selectionStart ?? source.value.length;
        const end = source.selectionEnd ?? start;
        root._fxEditorPopoverRange = { start, end };
        root._fxEditorPopoverTrigger = trigger;
        popover.replaceChildren();
        const heading = document.createElement('h3');
        heading.className = 'fx-editor__popover-title';
        heading.id = `${root.id}-popover-title`;
        heading.textContent = definition.title;
        popover.setAttribute('aria-labelledby', heading.id);
        const form = document.createElement('form');
        form.className = 'fx-editor__popover-form';
        const controls = {};
        for (const field of definition.fields) {
            const label = document.createElement('label');
            label.className = 'fx-editor__popover-field';
            const caption = document.createElement('span');
            caption.textContent = field.label;
            let control;
            if (field.type === 'select') {
                control = document.createElement('select');
                for (const [optionValue, optionLabel] of field.options) {
                    const option = document.createElement('option');
                    option.value = optionValue;
                    option.textContent = optionLabel;
                    control.append(option);
                }
            } else {
                control = document.createElement('input');
                control.type = field.type;
                if (field.inputMode) control.inputMode = field.inputMode;
                if (field.placeholder) control.placeholder = field.placeholder;
                if (field.required) control.required = true;
            }
            control.name = field.name;
            if (field.value) control.value = field.value;
            controls[field.name] = control;
            label.append(caption, control);
            form.append(label);
        }
        const actions = document.createElement('div');
        actions.className = 'fx-editor__popover-actions';
        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'fx-editor__popover-cancel';
        cancel.textContent = 'İptal';
        cancel.addEventListener('click', () => closeToolbarPopover(root, true));
        const apply = document.createElement('button');
        apply.type = 'submit';
        apply.className = 'fx-editor__popover-apply';
        apply.textContent = command === 'link-preview' ? 'Önizlemeyi aç' : command === 'quote-post' ? 'Alıntıyı ekle' : 'Uygula';
        actions.append(cancel, apply);
        form.append(actions);
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const values = Object.fromEntries(Object.entries(controls).map(([name, control]) => [name, control.value]));
            const applied = await applyToolbarPopover(root, source, command, values);
            if (applied === false) return;
            closeToolbarPopover(root, false);
            if (command !== 'link-preview' && command !== 'quote-post') setStatus(root, 'Biçimlendirme eklendi.');
        });
        form.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                closeToolbarPopover(root, true);
            }
        });
        popover.append(heading, form);
        const rootRect = root.getBoundingClientRect();
        const triggerRect = trigger.getBoundingClientRect();
        const left = Math.max(8, Math.min(root.clientWidth - 352, triggerRect.left - rootRect.left));
        trigger.setAttribute('aria-haspopup', 'dialog');
        trigger.setAttribute('aria-controls', popover.id);
        trigger.setAttribute('aria-expanded', 'true');
        popover.style.left = `${left}px`;
        const compactViewport = window.matchMedia('(max-width: 520px)').matches;
        popover.style.top = `${compactViewport ? triggerRect.bottom + 7 : Math.max(8, triggerRect.bottom - rootRect.top + 7)}px`;
        popover.hidden = false;
        if (compactViewport) {
            const maxTop = Math.max(12, window.innerHeight - popover.offsetHeight - 12);
            popover.style.top = `${Math.min(Math.max(12, triggerRect.bottom + 7), maxTop)}px`;
        }
        (Object.values(controls)[0])?.focus();
        return true;
    };

    const handleToolbar = async (root, source, button) => {
        const command = button.dataset.fxEditorCommand;
        if (toolbarPopoverDefinitions[command]) {
            openToolbarPopover(root, source, button, command);
            return;
        }
        if (command === 'undo' || command === 'redo') {
            moveHistory(root, source, command);
            return;
        }
        if (command === 'clear-formatting') {
            clearFormatting(source);
            setStatus(root, 'Biçimlendirme temizlendi.');
            return;
        }
        if (command === 'wrap') {
            wrapSelection(source, button.dataset.open ?? '', button.dataset.close ?? '');
            return;
        }
        if (command === 'list' || command === 'list-numbered') {
            wrapListSelection(source, command === 'list-numbered');
            return;
        }
        if (command === 'hr') {
            replaceSelection(source, '[hr]');
            return;
        }
        if (command === 'ispoiler') {
            wrapSelection(source, '[ispoiler]', '[/ispoiler]');
            return;
        }
        if (command === 'table') {
            const selected = source.value.slice(source.selectionStart ?? 0, source.selectionEnd ?? 0).trim();
            const rows = (selected || 'Başlık 1\tBaşlık 2\nHücre 1\tHücre 2').split(/\r?\n/).map((row) => row.split('\t'));
            const table = `[TABLE]\n${rows.map((row, index) => `[TR]${row.map((cell) => `[${index === 0 ? 'TH' : 'TD'}]${cell.trim()}[/${index === 0 ? 'TH' : 'TD'}]`).join('')}[/TR]`).join('\n')}\n[/TABLE]`;
            replaceSelection(source, table);
            return;
        }
        if (command === 'spoiler') {
            wrapSelection(source, '[spoiler]', '[/spoiler]');
            return;
        }

    };

    let attachmentCsrfPromise = null;

    const attachmentStatus = (root, message, state = '') => {
        const target = root.querySelector('[data-fx-editor-attachment-status]');
        if (!(target instanceof HTMLElement)) return;
        target.textContent = message;
        target.dataset.state = state;
    };

    const attachmentToken = async (root, force = false) => {
        const endpoint = root.dataset.attachmentCsrfUrl;
        if (!endpoint) throw new Error('attachment_csrf_unavailable');
        if (force) attachmentCsrfPromise = null;
        if (attachmentCsrfPromise === null) {
            attachmentCsrfPromise = fetch(endpoint, {
                method: 'GET',
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            }).then(async (response) => {
                const payload = await response.json();
                if (!response.ok || typeof payload.csrf_token !== 'string' || payload.csrf_token === '') {
                    throw new Error('attachment_csrf_unavailable');
                }
                return payload.csrf_token;
            }).catch((error) => {
                attachmentCsrfPromise = null;
                throw error;
            });
        }
        return attachmentCsrfPromise;
    };

    const formatAttachmentBytes = (bytes) => {
        if (!Number.isFinite(bytes) || bytes < 0) return '';
        if (bytes < 1024) return Math.round(bytes) + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    };

    const bindAttachmentRemove = (root, item) => {
        const button = item.querySelector('[data-fx-editor-attachment-remove]');
        if (!(button instanceof HTMLButtonElement) || button.dataset.fxBound === '1') return;
        button.dataset.fxBound = '1';
        button.addEventListener('click', () => {
            item.remove();
            attachmentStatus(root, 'Dosya formdan çıkarıldı; geçici yükleme otomatik temizlenecek.');
        });
    };

    const appendAttachmentItem = (root, payload) => {
        const id = typeof payload.attachment_id === 'string' ? payload.attachment_id : '';
        if (!/^[a-f0-9]{32}$/.test(id)) throw new Error('invalid_attachment_response');
        const list = root.querySelector('[data-fx-editor-attachment-list]');
        if (!(list instanceof HTMLElement)) throw new Error('attachment_list_unavailable');
        if (list.querySelector('[data-attachment-id="' + CSS.escape(id) + '"]')) return;

        const item = document.createElement('div');
        item.className = 'fx-editor__attachment-item';
        item.dataset.fxEditorAttachmentItem = '';
        item.dataset.attachmentId = id;

        const copy = document.createElement('div');
        const name = document.createElement('strong');
        name.textContent = typeof payload.filename === 'string' && payload.filename !== ''
            ? payload.filename
            : 'Hazırlanmış dosya';
        const meta = document.createElement('small');
        const bits = [];
        const size = Number(payload.size_bytes);
        const formatted = formatAttachmentBytes(size);
        if (formatted !== '') bits.push(formatted);
        if (payload.thumbnail_available === true) bits.push('önizleme hazır');
        meta.textContent = bits.join(' · ');
        copy.append(name, meta);

        const hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'attachment_ids[]';
        hidden.value = id;

        const remove = document.createElement('button');
        remove.type = 'button';
        remove.dataset.fxEditorAttachmentRemove = '';
        remove.textContent = 'Çıkar';

        item.append(copy, hidden, remove);
        list.append(item);
        bindAttachmentRemove(root, item);
    };

    const uploadAttachment = async (root, file, retry = true) => {
        const endpoint = root.dataset.attachmentStageUrl;
        if (!endpoint) throw new Error('attachment_stage_unavailable');
        const token = await attachmentToken(root);
        const form = new FormData();
        form.append('file', file, file.name);
        const response = await fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-Token': token, Accept: 'application/json' },
            body: form,
        });
        if (response.status === 403 && retry) {
            await attachmentToken(root, true);
            return uploadAttachment(root, file, false);
        }
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) {
            const code = typeof payload.error === 'string' ? payload.error : 'attachment_upload_failed';
            throw new Error(code);
        }
        appendAttachmentItem(root, payload);
    };

    const initAttachments = (root) => {
        const input = root.querySelector('[data-fx-editor-attachment-input]');
        if (!(input instanceof HTMLInputElement)) return;

        root.querySelectorAll('[data-fx-editor-attachment-item]').forEach((item) => {
            if (item instanceof HTMLElement) bindAttachmentRemove(root, item);
        });

        const form = root.closest('form');
        if (form instanceof HTMLFormElement && form.dataset.fxAttachmentGuard !== '1') {
            form.dataset.fxAttachmentGuard = '1';
            form.addEventListener('submit', (event) => {
                const busyEditor = form.querySelector('[data-fx-editor][data-attachment-busy="1"]');
                if (busyEditor) {
                    event.preventDefault();
                    attachmentStatus(busyEditor, 'Dosya yüklemesi tamamlanmadan form gönderilemez.', 'error');
                }
            });
        }

        input.addEventListener('change', async () => {
            const files = [...(input.files ?? [])];
            input.value = '';
            if (files.length === 0) return;

            root.dataset.attachmentBusy = '1';
            input.disabled = true;
            let completed = 0;
            attachmentStatus(root, files.length + ' dosya yükleniyor…', 'loading');
            try {
                for (const file of files) {
                    try {
                        await uploadAttachment(root, file);
                        completed += 1;
                        attachmentStatus(root, completed + '/' + files.length + ' dosya hazır.', 'loading');
                    } catch (error) {
                        const code = error instanceof Error ? error.message : '';
                        const message = code === 'attachment_rejected'
                            ? 'Dosya türü, boyutu veya kota sınırı nedeniyle reddedildi.'
                            : code === 'forbidden'
                                ? 'Bu forumda dosya yükleme iznin yok.'
                                : 'Dosya yüklenemedi. Tekrar deneyebilirsin.';
                        attachmentStatus(root, message, 'error');
                    }
                }
            } finally {
                delete root.dataset.attachmentBusy;
                input.disabled = false;
                if (completed === files.length) {
                    attachmentStatus(root, completed + ' dosya gönderime hazır.', 'success');
                }
            }
        });
    };

    const init = (root) => {
        if (!(root instanceof HTMLElement) || root.dataset.fxEditorReady === '1') return;
        const source = root.querySelector('[data-fx-editor-source]');
        if (!(source instanceof HTMLTextAreaElement)) return;
        root.dataset.fxEditorReady = '1';
        root.querySelectorAll('.fx-editor__toolbar button').forEach((button) => {
            const label = (button.getAttribute('aria-label') || button.textContent || '').trim();
            if (label) {
                button.setAttribute('aria-label', label);
                if (!button.hasAttribute('title')) button.title = label;
            }
        });
        const moreMenus = [...root.querySelectorAll('[data-fx-editor-more-tools]')];
        moreMenus.forEach((menu) => {
            const summary = menu.querySelector('summary');
            if (!(summary instanceof HTMLElement)) return;
            summary.setAttribute('aria-expanded', menu.open ? 'true' : 'false');
            menu.addEventListener('toggle', () => {
                summary.setAttribute('aria-expanded', menu.open ? 'true' : 'false');
                if (menu.open) {
                    moreMenus.forEach((other) => {
                        if (other !== menu && other instanceof HTMLDetailsElement) other.open = false;
                    });
                }
            });
        });
        root.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') return;
            const openMenu = root.querySelector('[data-fx-editor-more-tools][open]');
            if (!(openMenu instanceof HTMLDetailsElement)) return;
            event.preventDefault();
            const summary = openMenu.querySelector('summary');
            openMenu.open = false;
            if (summary instanceof HTMLElement) summary.focus();
        });
        document.addEventListener('pointerdown', (event) => {
            if (!(event.target instanceof Element) || root.contains(event.target)) return;
            root.querySelectorAll('[data-fx-editor-more-tools][open]').forEach((menu) => {
                if (menu instanceof HTMLDetailsElement) menu.open = false;
            });
        });
        root.classList.add('fx-editor--icon-toolbar');

        root.addEventListener('pointerdown', (event) => {
            const popover = root.querySelector('[data-fx-editor-popover]');
            const target = event.target;
            if (!(popover instanceof HTMLElement) || popover.hidden || !(target instanceof Element)) return;
            if (!popover.contains(target) && !target.closest('[data-fx-editor-command]')) closeToolbarPopover(root);
        });

        root._fxEditorHistory = {
            undo: [],
            redo: [],
            lastValue: source.value,
            lastSelectionStart: source.selectionStart ?? source.value.length,
            lastSelectionEnd: source.selectionEnd ?? source.value.length,
            lastChangeAt: 0,
        };
        source.addEventListener('input', (event) => {
            recordHistory(root, source, event);
            updateMetrics(root, source);
            scheduleMentionAutocomplete(root, source);
            hideSpellcheck(root);
        });
        source.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') hideMentionMenu(root);
            if (!(event.ctrlKey || event.metaKey) || event.altKey) return;
            const key = event.key.toLowerCase();
            if (!event.shiftKey && ['b', 'i', 'u'].includes(key)) {
                event.preventDefault();
                const tags = { b: ['[b]', '[/b]'], i: ['[i]', '[/i]'], u: ['[u]', '[/u]'] };
                wrapSelection(source, ...tags[key]);
            } else if (!event.shiftKey && key === 'k') {
                const linkButton = root.querySelector('[data-fx-editor-command="url"]');
                if (linkButton instanceof HTMLButtonElement) {
                    event.preventDefault();
                    linkButton.closest('.fx-editor__more-tools')?.setAttribute('open', '');
                    void handleToolbar(root, source, linkButton);
                }
            } else if (key === 'z' && event.shiftKey) {
                event.preventDefault();
                moveHistory(root, source, 'redo');
            } else if (key === 'z') {
                event.preventDefault();
                moveHistory(root, source, 'undo');
            } else if (key === 'y') {
                event.preventDefault();
                moveHistory(root, source, 'redo');
            }
        });
        source.addEventListener('blur', () => window.setTimeout(() => hideMentionMenu(root), 120));
        root.querySelectorAll('[data-fx-editor-command]').forEach((button) => {
            button.addEventListener('click', async () => {
                await handleToolbar(root, source, button);
                button.closest('.fx-editor__more-tools')?.removeAttribute('open');
            });
        });
        root.querySelectorAll('[data-fx-editor-emoji]').forEach((button) => {
            button.addEventListener('click', () => {
                const key = button.getAttribute('data-fx-editor-emoji');
                if (key && /^[a-z0-9_-]{1,32}$/.test(key)) replaceSelection(source, `[emoji=${key}]`);
            });
        });
        const previewButton = root.querySelector('[data-fx-editor-preview-button]');
        if (previewButton) previewButton.addEventListener('click', () => void requestPreview(root, source));
        const spellcheckButton = root.querySelector('[data-fx-editor-spellcheck-button]');
        if (spellcheckButton) spellcheckButton.addEventListener('click', () => void requestSpellcheck(root, source));
        initAttachments(root);
        updateMetrics(root, source);
    };

    document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-fx-editor]').forEach(init));

    window.ForwextRichEditor = Object.freeze({
        init,
        insertMention(root, userId) {
            if (!(root instanceof HTMLElement) || !/^[a-f0-9]{32}$/.test(userId)) return false;
            const source = root.querySelector('[data-fx-editor-source]');
            if (!(source instanceof HTMLTextAreaElement)) return false;
            replaceSelection(source, `[mention=${userId}]`);
            return true;
        },
        quotePost(root, postId) {
            if (!(root instanceof HTMLElement) || !/^[a-f0-9]{32}$/.test(postId)) return Promise.resolve(false);
            const source = root.querySelector('[data-fx-editor-source]');
            if (!(source instanceof HTMLTextAreaElement)) return Promise.resolve(false);
            return requestQuote(root, source, postId);
        },
        previewLink(root, url) {
            if (!(root instanceof HTMLElement) || typeof url !== 'string' || url.trim() === '') return Promise.resolve(false);
            return requestLinkPreview(root, url.trim());
        },
        spellcheck(root) {
            if (!(root instanceof HTMLElement)) return Promise.resolve(false);
            const source = root.querySelector('[data-fx-editor-source]');
            if (!(source instanceof HTMLTextAreaElement)) return Promise.resolve(false);
            return requestSpellcheck(root, source);
        },
    });
})();
