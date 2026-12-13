// my_wysiwyg.js

/**
 * my_wysiwyg.js
 * Core class for My WYSIWYG
 */
class MyWysiwyg {
    constructor(selector, options = {}) {
        this.textarea = typeof selector === 'string' ? document.querySelector(selector) : selector;

        if (!this.textarea || this.textarea.tagName !== 'TEXTAREA') {
            console.error('MyWysiwyg: Target element must be a textarea.');
            return;
        }

        // Updated default options with full formatting suite and theme support
        this.options = Object.assign({
            lang: 'en',
            theme: 'light', // 'light', 'dark', or 'auto'
            maxChars: Infinity,
            minHeight: '150px', // Default minimum height
            maxHeight: '400px', // Default maximum height before scrollbars
            placeholder: this.textarea.getAttribute('placeholder') || '',
            toolbar: [
                'fontName', 'fontSize', 'foreColor', '|',
                'bold', 'italic', 'underline', '|',
                'alignLeft', 'alignCenter', 'alignRight', 'alignJustify', '|',
                'ul', 'ol', '|',
                'link', 'image', 'video', 'emoji', '|',
                'code', 'hr', '|',
                'undo', 'redo', '|',
                'html'
            ],
            emojis: {
                'Smileys': ['😀','😃','😄','😁','😆','😅','😂','🤣','🥲','☺️','😊','😇','🙂','🙃','😉','😌','😍','🥰','😘','😗','😙','😚','😋','😛','😝','😜','🤪','🤨','🧐','🤓','😎','🥸','🤩','🥳','😏','😒','😞','😔','😟','😕','🙁','☹️','😣','😖','😫','😩','🥺','😢','😭','😤','😠','😡','🤬','🤯','😳','🥵','🥶','😱','😨','😰','😥','😓','🤗','🤔','🤭','🤫','🤥','😶','😐','😑','😬','🙄','😯','😦','😧','😮','😲','🥱','😴','🤤','😪','😵','🤐','🥴','🤢','🤮','🤧','😷','🤒','🤕'],
                'Gestures & People': ['👋','🤚','🖐','✋','🖖','👌','🤌','🤏','✌️','🤞','🤟','🤘','🤙','👈','👉','👆','🖕','👇','☝️','👍','👎','✊','👊','🤛','🤜','👏','🙌','👐','🤲','🤝','🙏','✍️','💅','🤳','💪','🦾','🦿','🦵','🦶','👂','🦻','👃','🧠','🫀','🫁','🦷','👀','👁','👅','👄','💋','🩸'],
                'Nature': ['🐶','🐱','🐭','🐹','🐰','🦊','🐻','🐼','🐻‍❄️','🐨','🐯','🦁','🐮','🐷','🐸','🐵','🐔','🐧','🐦','🐤','🦆','🦅','🦉','🦇','🐺','🐗','🐴','🦄','🐝','🐛','🦋','🐌','🐞','🐜','🕷','🦂','🐢','🐍','🦎','🦖','🦕','🐙','🦑','🦐','🦞','🦀','🐡','🐠','🐟','🐬','🐳','🦈','🐊','🐅','🐆','🦓','🦍','🐘','🦛','🦏','🐪','🦒','🦘','🐃','🐂','🐄','🐎','🐖','🐏','🐑','🦙','🐐','🦌','🐕','🐈','🌲','🌳','🌴','🌵','🌾','🌿','☘️','🍀','🍁','🍂','🍃','🍄','🌍','🌕','☀️','⭐','☁️','⛈','🌤','🌧','🌨','🌩','🌪','🌈','⚡','❄️','🔥','💧','🌊'],
                'Food & Drink': ['🍏','🍎','🍐','🍊','🍋','🍌','🍉','🍇','🍓','🍈','🍒','🍑','🥭','🍍','🥥','🥝','🍅','🍆','🥑','🥦','🥬','🥒','🌶','🌽','🥕','🧄','🧅','🥔','🍠','🥐','🥯','🍞','🥖','🥨','🧀','🥚','🍳','🧈','🥞','🧇','🥓','🥩','🍗','🍖','🌭','🍔','🍟','🍕','🥪','🌮','🌯','🥗','🥘','🥫','🍝','🍜','🍲','🍛','🍣','🍱','🥟','🍤','🍙','🍚','🍘','🍧','🍨','🍦','🥧','🧁','🍰','🎂','🍮','🍭','🍬','🍫','🍿','🍩','🍪','🌰','🥜','🍯','🥛','🍼','☕','🍵','🧃','🥤','🍺','🍻','🥂','🍷','🥃','🍸','🍹','🍾','🧊'],
                'Objects & Symbols': ['⌚','📱','💻','⌨️','🖥','🖨','🖱','📷','📹','🎥','📞','☎️','📺','📻','🎙','⏱','⏰','⏳','🔋','🔌','💡','🔦','💸','💵','💶','💷','💰','💳','💎','⚖️','🧰','🔧','🔨','⚒','⚙️','🧱','🔫','💣','🧨','🔪','🗡','⚔️','🛡','🚬','🔮','🩹','🩺','💊','💉','🩸','🧬','🦠','🧪','🌡','🧹','🧻','🚽','🚿','🛁','🧼','🔑','🚪','🛏','🧸','🖼','🛍','🛒','🎁','🎈','🎀','🎊','🎉','✉️','📦','📊','📈','📉','🗓','📅','🗑','📋','📁','📂','📰','📓','📚','📖','🔖','🔗','📎','✂️','🖊','✏️','🔍','🔎','🔒','🔓','❤️','🧡','💛','💚','💙','💜','🖤','🤍','🤎','💔','❣️','💕','💞','💓','💗','💖','💘','💝','✅','❌','⭕','🛑','⛔','🚫','💯','❗','❓','❕','❔','🎵','🎶']
            }
        }, options);

        this.i18n = typeof MyWysiwygI18n !== 'undefined' && MyWysiwygI18n[this.options.lang]
            ? MyWysiwygI18n[this.options.lang]
            : { chars: 'Chars', editLink: 'Edit', removeLink: 'Unlink' };

        this.isHtmlView = false;
        this.savedSelection = null;
        this.activeLinkNode = null;
        this._emojiPickerBuilt = false;
        this._isEmpty = null;
        this._limitReached = false;
        this._boundDocClick = this._handleDocumentClick.bind(this);

        this._init();
    }

    _init() {
        this.textarea.classList.add('my-wysiwyg-hidden');
        this.container = document.createElement('div');
        this.container.className = 'my-wysiwyg-container';
        this.setTheme(this.options.theme);

        this._buildEmojiPicker(); // Create container shell; populate lazily on first open
        this._buildToolbar();
        this._buildEditor();
        this._buildLinkTooltip();
        this._buildStatusBar();

        const fragment = document.createDocumentFragment();
        fragment.appendChild(this.toolbar);
        fragment.appendChild(this.editor);
        fragment.appendChild(this.linkTooltip);
        fragment.appendChild(this.emojiPicker);
        fragment.appendChild(this.statusbar);
        this.container.appendChild(fragment);

        this.textarea.parentNode.insertBefore(this.container, this.textarea);

        document.addEventListener('click', this._boundDocClick);

        try {
            document.execCommand('defaultParagraphSeparator', false, 'p');
        } catch (e) {
            // Ignore in environments that do not support defaultParagraphSeparator
        }

        this.editor.innerHTML = this._sanitizeHtml(this.textarea.value);
        this._updateCharCount();
        this._checkEmptyState();
    }

    /**
     * Handles outside clicks to close open popups efficiently
     * @param {MouseEvent} e
     */
    _handleDocumentClick(e) {
        if (this.emojiPicker && this.emojiPicker.classList.contains('show') &&
            !e.target.closest('.my-wysiwyg-emoji-picker') &&
            !e.target.closest('.btn-emoji-trigger')) {
            this.emojiPicker.classList.remove('show');
        }
        if (this.linkTooltip && this.linkTooltip.classList.contains('show') &&
            !e.target.closest('.my-wysiwyg-editor') &&
            !e.target.closest('.my-wysiwyg-link-tooltip')) {
            this._hideLinkTooltip();
        }
    }

    /**
     * Sets the active theme ('light', 'dark', or 'auto')
     * @param {string} theme
     */
    setTheme(theme) {
        const validThemes = ['light', 'dark', 'auto'];
        const resolved = validThemes.includes(theme) ? theme : 'light';
        this.options.theme = resolved;
        if (this.container) {
            this.container.setAttribute('data-theme', resolved);
        }
    }

    _buildToolbar() {
        this.toolbar = document.createElement('div');
        this.toolbar.className = 'my-wysiwyg-toolbar';
        const fragment = document.createDocumentFragment();

        this.options.toolbar.forEach(action => {
            if (action === '|') {
                const divider = document.createElement('div');
                divider.className = 'my-wysiwyg-divider';
                fragment.appendChild(divider);
                return;
            }

            // Custom UI: Font Family Dropdown
            if (action === 'fontName') {
                const select = document.createElement('select');
                select.className = 'my-wysiwyg-select';
                select.title = this.i18n.fontName || 'Font';
                const fonts = ['Arial', 'Courier New', 'Georgia', 'Impact', 'Tahoma', 'Times New Roman', 'Verdana'];
                fonts.forEach(f => {
                    const opt = document.createElement('option');
                    opt.value = f;
                    opt.textContent = f;
                    select.appendChild(opt);
                });
                select.addEventListener('change', (e) => {
                    this._executeCommand('fontName', e.target.value);
                    select.selectedIndex = 0;
                });
                fragment.appendChild(select);
                return;
            }

            // Custom UI: Font Size Dropdown
            if (action === 'fontSize') {
                const select = document.createElement('select');
                select.className = 'my-wysiwyg-select';
                select.title = this.i18n.fontSize || 'Size';
                const sizes = [
                    { val: '1', txt: 'Small' },
                    { val: '3', txt: 'Normal' },
                    { val: '5', txt: 'Large' },
                    { val: '7', txt: 'Huge' }
                ];
                sizes.forEach(s => {
                    const opt = document.createElement('option');
                    opt.value = s.val;
                    opt.textContent = s.txt;
                    select.appendChild(opt);
                });
                select.selectedIndex = 1;
                select.addEventListener('change', (e) => this._executeCommand('fontSize', e.target.value));
                fragment.appendChild(select);
                return;
            }

            // Custom UI: Font Color Picker Native
            if (action === 'foreColor') {
                const input = document.createElement('input');
                input.type = 'color';
                input.className = 'my-wysiwyg-color-picker';
                input.title = this.i18n.foreColor || 'Color';
                input.value = '#212529';
                input.addEventListener('input', (e) => this._executeCommand('foreColor', e.target.value));
                fragment.appendChild(input);
                return;
            }

            // Custom UI: Emoji Dropdown (Dynamic Positioning)
            if (action === 'emoji') {
                const btn = this._createButton(action);
                btn.classList.add('btn-emoji-trigger');
                btn.addEventListener('click', (e) => {
                    e.preventDefault();
                    this._toggleEmojiPicker(btn);
                });
                fragment.appendChild(btn);
                return;
            }

            // Standard Buttons
            const btn = this._createButton(action);
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                this._executeCommand(action);
            });
            fragment.appendChild(btn);
        });

        const expandBtn = document.createElement('button');
        expandBtn.className = 'my-wysiwyg-btn expand-btn';
        expandBtn.type = 'button';
        expandBtn.title = this.i18n.expand || 'Expand';
        expandBtn.innerHTML = '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="1"/><circle cx="12" cy="5" r="1"/><circle cx="12" cy="19" r="1"/></svg>';
        expandBtn.addEventListener('click', () => {
            this.toolbar.classList.toggle('expanded');
        });
        fragment.appendChild(expandBtn);

        this.toolbar.appendChild(fragment);
    }

    _createButton(action) {
        const btn = document.createElement('button');
        btn.className = 'my-wysiwyg-btn';
        btn.type = 'button';
        btn.title = this.i18n[action] || action;
        btn.innerHTML = this._getIconForAction(action);
        return btn;
    }

    _buildEmojiPicker() {
        this.emojiPicker = document.createElement('div');
        this.emojiPicker.className = 'my-wysiwyg-emoji-picker';

        // Single delegated click listener for all emoji buttons
        this.emojiPicker.addEventListener('click', (e) => {
            const btn = e.target.closest('.my-wysiwyg-emoji-btn');
            if (!btn) return;
            e.preventDefault();
            this._restoreSelection();
            document.execCommand('insertText', false, btn.textContent);
            this.emojiPicker.classList.remove('show');
            this._handleInput();
        });
    }

    /**
     * Populates emoji picker categories lazily on first open
     */
    _populateEmojiPicker() {
        if (this._emojiPickerBuilt) return;

        const fragment = document.createDocumentFragment();

        for (const [categoryName, emojiArray] of Object.entries(this.options.emojis)) {
            const categorySection = document.createElement('div');
            categorySection.className = 'my-wysiwyg-emoji-category';

            const categoryTitle = document.createElement('div');
            categoryTitle.className = 'my-wysiwyg-emoji-title';
            categoryTitle.textContent = categoryName;
            categorySection.appendChild(categoryTitle);

            const grid = document.createElement('div');
            grid.className = 'my-wysiwyg-emoji-grid';

            emojiArray.forEach(emoji => {
                const btn = document.createElement('button');
                btn.className = 'my-wysiwyg-emoji-btn';
                btn.type = 'button';
                btn.textContent = emoji;
                btn.title = emoji;
                grid.appendChild(btn);
            });

            categorySection.appendChild(grid);
            fragment.appendChild(categorySection);
        }

        this.emojiPicker.appendChild(fragment);
        this._emojiPickerBuilt = true;
    }

    /**
     * Toggles and dynamically positions the emoji picker
     * @param {HTMLElement} btn
     */
    _toggleEmojiPicker(btn) {
        const isShowing = this.emojiPicker.classList.contains('show');

        if (isShowing) {
            this.emojiPicker.classList.remove('show');
        } else {
            this._populateEmojiPicker();
            this._saveSelection();
            this.emojiPicker.classList.add('show');

            const containerRect = this.container.getBoundingClientRect();
            const btnRect = btn.getBoundingClientRect();
            const pickerWidth = this.emojiPicker.offsetWidth || 280;

            const topPos = (btnRect.bottom - containerRect.top) + 4;
            let leftPos = btnRect.left - containerRect.left;

            if (leftPos + pickerWidth > containerRect.width) {
                leftPos = Math.max(8, containerRect.width - pickerWidth - 8);
            }

            this.emojiPicker.style.top = `${topPos}px`;
            this.emojiPicker.style.left = `${leftPos}px`;
        }
    }

    _buildEditor() {
        this.editor = document.createElement('div');
        this.editor.className = 'my-wysiwyg-editor';
        this.editor.setAttribute('contenteditable', 'true');
        this.editor.style.minHeight = this.options.minHeight;
        this.editor.style.maxHeight = this.options.maxHeight;

        if (this.options.placeholder) {
            this.editor.setAttribute('data-placeholder', this.options.placeholder);
        }

        this.editor.addEventListener('input', () => this._handleInput());
        this.editor.addEventListener('blur', () => this._syncTextarea());
        this.editor.addEventListener('click', () => this._checkLinkInteraction());
        this.editor.addEventListener('keyup', (e) => {
            if (e.key.startsWith('Arrow')) this._checkLinkInteraction();
        });
        this.editor.addEventListener('keydown', (e) => this._handleKeydown(e));
        this.editor.addEventListener('paste', (e) => this._handlePaste(e));
    }

    _buildStatusBar() {
        this.statusbar = document.createElement('div');
        this.statusbar.className = 'my-wysiwyg-statusbar';
        this.charCounter = document.createElement('span');
        this.statusbar.appendChild(this.charCounter);
    }

    /**
     * Blocks typing if the character limit is reached,
     * accounting for control keys and text selection replacements.
     * @param {KeyboardEvent} e
     */
    _handleKeydown(e) {
        if (this.options.maxChars === Infinity) return;

        const allowedKeys = [
            'Backspace', 'Delete', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown',
            'Home', 'End', 'Tab'
        ];

        if (allowedKeys.includes(e.key) || e.ctrlKey || e.metaKey || e.altKey) {
            return;
        }

        const textContent = this.editor.innerText || this.editor.textContent;
        const selectedTextLength = window.getSelection().toString().length;

        if (textContent.length - selectedTextLength >= this.options.maxChars) {
            e.preventDefault();
        }
    }

    /**
     * Intercepts paste events to sanitize incoming HTML and enforce maxChars limit.
     * @param {ClipboardEvent} e
     */
    _handlePaste(e) {
        const clipboard = e.clipboardData || window.clipboardData;
        if (!clipboard) return;

        const pastedText = clipboard.getData('text/plain') || clipboard.getData('text') || '';
        const pastedHtml = clipboard.getData('text/html');

        if (this.options.maxChars !== Infinity) {
            const textContent = this.editor.innerText || this.editor.textContent;
            const selectedTextLength = window.getSelection().toString().length;
            const currentLength = textContent.length - selectedTextLength;

            if (currentLength + pastedText.length > this.options.maxChars) {
                e.preventDefault();
                const availableSpace = this.options.maxChars - currentLength;
                if (availableSpace > 0) {
                    const textToInsert = pastedText.substring(0, availableSpace);
                    document.execCommand('insertText', false, textToInsert);
                }
                this._handleInput();
                return;
            }
        }

        // Sanitize rich HTML on paste to prevent XSS via clipboard
        if (pastedHtml && !this.isHtmlView) {
            e.preventDefault();
            const safeHtml = this._sanitizeHtml(pastedHtml);
            if (safeHtml) {
                document.execCommand('insertHTML', false, safeHtml);
            } else if (pastedText) {
                document.execCommand('insertText', false, pastedText);
            }
            this._handleInput();
        }
    }

    /**
     * Evaluates if the editor is empty and updates the attribute only when state changes
     */
    _checkEmptyState() {
        const html = this.editor.innerHTML.trim();
        const isEmpty = html === '' || html === '<br>' || html === '<p><br></p>' || html === '<p></p>';

        if (isEmpty !== this._isEmpty) {
            this._isEmpty = isEmpty;
            if (isEmpty) {
                this.editor.setAttribute('data-empty', 'true');
            } else {
                this.editor.removeAttribute('data-empty');
            }
        }
    }

    /* --- TOOLTIPS --- */

    _buildLinkTooltip() {
        this.linkTooltip = document.createElement('div');
        this.linkTooltip.className = 'my-wysiwyg-link-tooltip';

        const editBtn = document.createElement('span');
        editBtn.innerHTML = '<svg viewBox="0 0 24 24" style="width:14px;height:14px;display:block;stroke:currentColor;fill:none;stroke-width:2;"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>';
        editBtn.title = this.i18n.editLink;
        editBtn.addEventListener('click', (e) => {
            e.preventDefault();
            this._editActiveLink();
        });

        const removeBtn = document.createElement('span');
        removeBtn.className = 'remove-link';
        removeBtn.innerHTML = '<svg viewBox="0 0 24 24" style="width:14px;height:14px;display:block;stroke:currentColor;fill:none;stroke-width:2;"><path d="M18.36 6.64a9 9 0 1 1-12.73 0"></path><line x1="12" y1="2" x2="12" y2="12"></line></svg>';
        removeBtn.title = this.i18n.removeLink;
        removeBtn.addEventListener('click', (e) => {
            e.preventDefault();
            this._removeActiveLink();
        });

        this.linkTooltip.appendChild(editBtn);
        this.linkTooltip.appendChild(removeBtn);
    }

    _checkLinkInteraction() {
        const selection = window.getSelection();
        if (!selection.rangeCount) return;
        let node = selection.anchorNode;
        if (node && node.nodeType === 3) node = node.parentNode;
        const anchor = node ? node.closest('a') : null;

        if (anchor && this.editor.contains(anchor)) {
            this._showLinkTooltip(anchor);
        } else {
            this._hideLinkTooltip();
        }
    }

    _showLinkTooltip(anchorElement) {
        this.activeLinkNode = anchorElement;
        this.linkTooltip.classList.add('show');
        const containerRect = this.container.getBoundingClientRect();
        const anchorRect = anchorElement.getBoundingClientRect();
        let topPos = (anchorRect.top - containerRect.top) + this.editor.scrollTop - 40;
        let leftPos = anchorRect.left - containerRect.left;

        if (topPos < 0) topPos = (anchorRect.bottom - containerRect.top) + this.editor.scrollTop + 5;
        if (leftPos < 0) leftPos = 10;

        this.linkTooltip.style.top = `${topPos}px`;
        this.linkTooltip.style.left = `${leftPos}px`;
    }

    _hideLinkTooltip() {
        this.activeLinkNode = null;
        this.linkTooltip.classList.remove('show');
    }

    _editActiveLink() {
        if (!this.activeLinkNode) return;
        const newUrl = prompt((this.i18n.link || 'Link') + ' URL:', this.activeLinkNode.href);
        if (newUrl !== null) {
            const safeUrl = this._sanitizeUrl(newUrl);
            if (safeUrl) {
                this.activeLinkNode.href = safeUrl;
                this._handleInput();
            }
        }
        this._hideLinkTooltip();
    }

    _removeActiveLink() {
        if (!this.activeLinkNode) return;
        const textNode = document.createTextNode(this.activeLinkNode.textContent);
        this.activeLinkNode.parentNode.replaceChild(textNode, this.activeLinkNode);
        this._hideLinkTooltip();
        this._handleInput();
    }

    /* --- SECURITY & EXECUTION --- */

    /**
     * Validates URLs against dangerous schemes including obfuscated control chars
     * @param {string} url
     * @returns {string|null}
     */
    _sanitizeUrl(url) {
        if (!url || typeof url !== 'string') return null;
        const trimmed = url.trim();
        if (!trimmed) return null;
        // Strip ASCII control characters and whitespace to prevent scheme bypasses
        const normalized = trimmed.replace(/[\u0000-\u0020\u007F]+/g, '');
        if (/^(javascript|vbscript|data):/i.test(normalized)) return null;
        return trimmed;
    }

    /**
     * Sanitizes HTML strings using an inert <template> element
     * @param {string} html
     * @returns {string}
     */
    _sanitizeHtml(html) {
        if (!html || typeof html !== 'string') return '';

        const template = document.createElement('template');
        template.innerHTML = html;

        const blockedTags = new Set([
            'SCRIPT', 'STYLE', 'OBJECT', 'EMBED', 'APPLET', 'BASE',
            'LINK', 'META', 'FORM', 'INPUT', 'BUTTON', 'TEXTAREA',
            'SELECT', 'OPTION', 'SVG', 'MATH', 'NOSCRIPT'
        ]);
        const urlAttrs = new Set(['href', 'src', 'action', 'poster', 'cite', 'xlink:href', 'formaction']);

        const cleanNode = (root) => {
            const children = Array.from(root.childNodes);
            for (const node of children) {
                if (node.nodeType === 8) {
                    // Remove HTML comments
                    node.remove();
                    continue;
                }
                if (node.nodeType !== 1) continue;

                const tagName = node.tagName.toUpperCase();
                if (blockedTags.has(tagName)) {
                    node.remove();
                    continue;
                }

                // Validate attributes
                const attrs = Array.from(node.attributes);
                for (const attr of attrs) {
                    const attrName = attr.name.toLowerCase();

                    // Remove inline event handlers and srcdoc
                    if (attrName.startsWith('on') || attrName === 'srcdoc') {
                        node.removeAttribute(attr.name);
                        continue;
                    }

                    // Validate URL attributes
                    if (urlAttrs.has(attrName)) {
                        const safeVal = this._sanitizeUrl(attr.value);
                        if (!safeVal) {
                            node.removeAttribute(attr.name);
                        } else {
                            node.setAttribute(attr.name, safeVal);
                        }
                        continue;
                    }

                    // Strip dangerous CSS values inside inline styles
                    if (attrName === 'style') {
                        const val = attr.value;
                        if (/(expression\s*\(|javascript:|vbscript:|-moz-binding|behavior\s*:|url\s*\()/i.test(val)) {
                            node.removeAttribute('style');
                        }
                    }
                }

                // Enforce safe iframe sources
                if (tagName === 'IFRAME') {
                    const src = node.getAttribute('src');
                    if (!src || !/^(https?:)?\/\//i.test(src)) {
                        node.remove();
                        continue;
                    }
                }

                // Prevent reverse tabnabbing on external links
                if (tagName === 'A' && node.getAttribute('target') === '_blank') {
                    node.setAttribute('rel', 'noopener noreferrer');
                }

                cleanNode(node);
            }
        };

        cleanNode(template.content);
        return template.innerHTML;
    }

    _escapeHTML(str) {
        return str.replace(/[&<>'"]/g, tag => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;'
        }[tag] || tag));
    }

    _executeCommand(command, value = null) {
        if (this.isHtmlView && command !== 'html') return;

        let url, htmlToInsert;

        switch (command) {
            case 'html':
                this._toggleHtmlView();
                break;
            case 'link':
                url = this._sanitizeUrl(prompt((this.i18n.link || 'Link') + ' URL:'));
                if (url) document.execCommand('createLink', false, url);
                break;
            case 'image':
                url = this._sanitizeUrl(prompt((this.i18n.image || 'Image') + ' URL:'));
                if (url) document.execCommand('insertImage', false, url);
                break;
            case 'video':
                url = this._sanitizeUrl(prompt((this.i18n.video || 'Video') + ' (YouTube Embed URL):'));
                if (url) {
                    const safeUrl = this._escapeHTML(url);
                    htmlToInsert = `<iframe width="560" height="315" src="${safeUrl}" frameborder="0" allowfullscreen></iframe><br/>`;
                    document.execCommand('insertHTML', false, htmlToInsert);
                }
                break;
            case 'code': {
                const selection = window.getSelection().toString();
                const safeCode = this._escapeHTML(selection || 'Code here...');
                htmlToInsert = `<pre><code>${safeCode}</code></pre><br/>`;
                document.execCommand('insertHTML', false, htmlToInsert);
                break;
            }
            case 'hr':
                document.execCommand('insertHorizontalRule', false, null);
                break;
            case 'fontName':
            case 'fontSize':
            case 'foreColor':
                document.execCommand(command, false, value);
                break;
            case 'alignLeft': document.execCommand('justifyLeft', false, null); break;
            case 'alignCenter': document.execCommand('justifyCenter', false, null); break;
            case 'alignRight': document.execCommand('justifyRight', false, null); break;
            case 'alignJustify': document.execCommand('justifyFull', false, null); break;
            case 'ul': document.execCommand('insertUnorderedList', false, null); break;
            case 'ol': document.execCommand('insertOrderedList', false, null); break;
            default:
                document.execCommand(command, false, null);
        }

        this._handleInput();
        if (command !== 'fontName' && command !== 'fontSize' && command !== 'foreColor') {
            this.editor.focus();
        }
    }

    _saveSelection() {
        if (window.getSelection && window.getSelection().rangeCount > 0) {
            this.savedSelection = window.getSelection().getRangeAt(0);
        }
    }

    _restoreSelection() {
        if (this.savedSelection && window.getSelection) {
            const sel = window.getSelection();
            sel.removeAllRanges();
            sel.addRange(this.savedSelection);
        } else {
            this.editor.focus();
        }
    }

    _toggleHtmlView() {
        this.isHtmlView = !this.isHtmlView;
        if (this.isHtmlView) {
            this.editor.textContent = this.editor.innerHTML;
            this.editor.style.fontFamily = 'monospace';
            this.editor.style.whiteSpace = 'pre-wrap';
        } else {
            this.editor.innerHTML = this._sanitizeHtml(this.editor.textContent);
            this.editor.style.fontFamily = '';
            this.editor.style.whiteSpace = 'normal';
        }
    }

    _handleInput() {
        const currentLength = (this.editor.innerText || this.editor.textContent).length;
        const isLimitReached = this.options.maxChars !== Infinity && currentLength > this.options.maxChars;

        if (isLimitReached !== this._limitReached) {
            this._limitReached = isLimitReached;
            this.statusbar.classList.toggle('limit-reached', isLimitReached);
        }

        this._updateCharCount(currentLength);
        this._syncTextarea();
        this._checkEmptyState();
    }

    _syncTextarea() {
        this.textarea.value = this.isHtmlView ? this.editor.innerText : this.editor.innerHTML;
    }

    _updateCharCount(length = null) {
        const currentLength = length !== null ? length : (this.editor.innerText || this.editor.textContent).length;
        const limitText = this.options.maxChars === Infinity ? '∞' : this.options.maxChars;
        this.charCounter.textContent = `${currentLength} / ${limitText} ${this.i18n.chars || 'Chars'}`;
    }

    _getIconForAction(action) {
        const svgs = {
            bold: '<svg viewBox="0 0 24 24"><path d="M6 4h8a4 4 0 0 1 4 4 4 4 0 0 1-4 4H6z"></path><path d="M6 12h9a4 4 0 0 1 4 4 4 4 0 0 1-4 4H6z"></path></svg>',
            italic: '<svg viewBox="0 0 24 24"><line x1="19" y1="4" x2="10" y2="4"></line><line x1="14" y1="20" x2="5" y2="20"></line><line x1="15" y1="4" x2="9" y2="20"></line></svg>',
            underline: '<svg viewBox="0 0 24 24"><path d="M6 3v7a6 6 0 0 0 6 6 6 6 0 0 0 6-6V3"></path><line x1="4" y1="21" x2="20" y2="21"></line></svg>',
            alignLeft: '<svg viewBox="0 0 24 24"><line x1="17" y1="10" x2="3" y2="10"></line><line x1="21" y1="6" x2="3" y2="6"></line><line x1="21" y1="14" x2="3" y2="14"></line><line x1="17" y1="18" x2="3" y2="18"></line></svg>',
            alignCenter: '<svg viewBox="0 0 24 24"><line x1="18" y1="10" x2="6" y2="10"></line><line x1="21" y1="6" x2="3" y2="6"></line><line x1="21" y1="14" x2="3" y2="14"></line><line x1="18" y1="18" x2="6" y2="18"></line></svg>',
            alignRight: '<svg viewBox="0 0 24 24"><line x1="21" y1="10" x2="7" y2="10"></line><line x1="21" y1="6" x2="3" y2="6"></line><line x1="21" y1="14" x2="3" y2="14"></line><line x1="21" y1="18" x2="7" y2="18"></line></svg>',
            alignJustify: '<svg viewBox="0 0 24 24"><line x1="21" y1="10" x2="3" y2="10"></line><line x1="21" y1="6" x2="3" y2="6"></line><line x1="21" y1="14" x2="3" y2="14"></line><line x1="21" y1="18" x2="3" y2="18"></line></svg>',
            ul: '<svg viewBox="0 0 24 24"><line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line></svg>',
            ol: '<svg viewBox="0 0 24 24"><line x1="10" y1="6" x2="21" y2="6"></line><line x1="10" y1="12" x2="21" y2="12"></line><line x1="10" y1="18" x2="21" y2="18"></line><path d="M4 6h1v4"></path><path d="M4 10h2"></path><path d="M6 18H4c0-1 2-2 2-3s-1-1.5-2-1"></path></svg>',
            link: '<svg viewBox="0 0 24 24"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>',
            image: '<svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>',
            video: '<svg viewBox="0 0 24 24"><polygon points="23 7 16 12 23 17 23 7"></polygon><rect x="1" y="5" width="15" height="14" rx="2" ry="2"></rect></svg>',
            emoji: '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><path d="M8 14s1.5 2 4 2 4-2 4-2"></path><line x1="9" y1="9" x2="9.01" y2="9"></line><line x1="15" y1="9" x2="15.01" y2="9"></line></svg>',
            code: '<svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><polyline points="10 13 8 15 10 17"></polyline><polyline points="14 13 16 15 14 17"></polyline></svg>',
            hr: '<svg viewBox="0 0 24 24"><line x1="5" y1="12" x2="19" y2="12"></line></svg>',
            undo: '<svg viewBox="0 0 24 24"><polyline points="9 14 4 9 9 4"></polyline><path d="M20 20v-7a4 4 0 0 0-4-4H4"></path></svg>',
            redo: '<svg viewBox="0 0 24 24"><polyline points="15 14 20 9 15 4"></polyline><path d="M4 20v-7a4 4 0 0 1 4-4h12"></path></svg>',
            html: '<svg viewBox="0 0 24 24"><polyline points="4 17 10 11 4 5"></polyline><line x1="12" y1="19" x2="20" y2="19"></line></svg>'
        };
        return svgs[action] || action;
    }

    /**
     * Programmatically sets the sanitized HTML content of the editor.
     * Use an empty string '' to clear the editor completely.
     * @param {string} html - The HTML content to insert
     */
    setHtml(html) {
        this.editor.innerHTML = this._sanitizeHtml(html);
        this._handleInput();
    }

    /**
     * Cleanly tears down the editor instance and removes global listeners
     */
    destroy() {
        document.removeEventListener('click', this._boundDocClick);
        if (this.container && this.container.parentNode) {
            this.container.parentNode.removeChild(this.container);
        }
        this.textarea.classList.remove('my-wysiwyg-hidden');
    }
}