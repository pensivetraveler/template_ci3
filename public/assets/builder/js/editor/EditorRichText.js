/**
 * 글(HTML)의 입력: quill (docs/builder/v6-visual-builder.md 3-7). quill 에 HTML 을 넘기지 않는다.
 *   저장된 HTML·붙여 넣은 HTML → DOMParser(실행되지 않는 문서) → read() → quill 의 Delta → toHtml() → 초안
 * - quill 의 clipboard 는 받은 HTML 을 화면의 요소에 넣어 <img onerror> 가 실행될 수 있어 쓰지 않는다
 * - 버튼은 서버의 sanitize_rich_html 이 남기고 방문자 화면에 모양이 있는 것만 둔다(정렬·들여쓰기·글자 크기는 방문자 화면에 CSS 가 없다)
 * - 이 편집기가 담지 못하는 HTML(isLost)은 고치지 않고 HTML 칸으로 연다. 사람이 바꾸기를 누른 때만 편집기에 넣는다
 * - 사람이 고친 때만 초안에 쓴다. 고친 것을 되돌려 뜻이 같아지면 처음의 HTML 을 그대로 돌려놓는다
 */
class EditorRichText {
    static NEW_TAB = '_blank ';
    static BLOCKS = { P: {}, DIV: {}, H1: { header: 1 }, H2: { header: 2 }, H3: { header: 3 }, H4: { header: 4 }, H5: { header: 5 }, H6: { header: 6 }, UL: { list: 'bullet' }, OL: { list: 'ordered' }, LI: {}, BLOCKQUOTE: { blockquote: true }, PRE: { 'code-block': true } };
    static MARKS = { STRONG: { bold: true }, B: { bold: true }, EM: { italic: true }, I: { italic: true }, U: { underline: true }, S: { strike: true }, STRIKE: { strike: true }, DEL: { strike: true }, SUB: { script: 'sub' }, SUP: { script: 'super' }, CODE: { code: true }, SPAN: {}, A: {} };
    /** 저장된 HTML 에서 담을 수 있는 속성 */
    static ATTRIBUTES = { A: ['href', 'target', 'rel'], IMG: ['src', 'alt', 'width', 'height'], SPAN: ['style'] };
    /** 글이 아닌 것. 안의 글자도 버린다 */
    static SKIPPED = ['SCRIPT', 'STYLE', 'HEAD', 'TITLE', 'META', 'LINK', 'TEMPLATE', 'NOSCRIPT', 'IFRAME', 'OBJECT', 'EMBED', 'SVG', 'MATH', 'SELECT', 'TEXTAREA', 'INPUT', 'BUTTON', 'VIDEO', 'AUDIO', 'CANVAS'];
    /** 붙여 넣은 것에서 줄을 나누는 그 밖의 태그 */
    static BREAKS = ['ARTICLE', 'SECTION', 'HEADER', 'FOOTER', 'MAIN', 'NAV', 'ASIDE', 'ADDRESS', 'FIGURE', 'FIGCAPTION', 'TABLE', 'THEAD', 'TBODY', 'TFOOT', 'TR', 'CAPTION', 'DL', 'DT', 'DD', 'HR', 'FORM', 'FIELDSET', 'DETAILS', 'SUMMARY'];

    static make(panel, name, schema, option) {
        return new EditorRichText(panel, name, schema, option).field;
    }

    /* HTML → Delta. 브라우저의 quill 없이 돈다 (tests/js/editor-rich-text.test.js) */

    /** 글에 넣을 수 있는 주소. 전화(tel:)는 서버가 지운다 */
    static isUrl(url) {
        return /^(?:https?:\/\/[^\s\\]+|mailto:[^\s\\]+|\/(?!\/)[^\s\\]*|#[^\s\\]+)$/i.test(url);
    }

    /** 서버가 저장할 때와 같은 글자로. 한글 도메인(https://한글.kr)은 그대로 두면 서버가 링크를 지운다 */
    static encodeUrl(url) {
        if(/^[\x20-\x7e]*$/.test(url)) return url;
        try {
            const { href, origin, hash } = new URL(url, 'http://site');
            if(url[0] === '#') return hash;
            return url[0] === '/' ? href.slice(origin.length) : href;
        } catch (error) {
            return url;
        }
    }

    static readStyle(node) {
        return Object.fromEntries((node.getAttribute('style') ?? '').split(';').map((item) => item.split(':')).filter((pair) => pair.length > 1).map(([name, ...value]) => [name.trim().toLowerCase(), value.join(':').trim().toLowerCase()]));
    }

    /** quill 이 돌려주는 모양(#rrggbb)으로. 이름(red)은 그대로 */
    static readColor(value) {
        const rgb = /^rgb\((\d+),\s*(\d+),\s*(\d+)\)$/.exec(value);
        if(rgb) return `#${rgb.slice(1).map((n) => Number(n).toString(16).padStart(2, '0')).join('')}`;
        return /^#[\da-f]{3}$/.test(value) ? value.replace(/[\da-f]/g, '$&$&') : value;
    }

    /**
     * body 의 글을 {ops, isLost} 로. isLost 는 다시 HTML 로 적으면 달라지는 것이 있다는 뜻이다.
     * isPaste 면 붙여 넣은 것: 뜻(제목·목록·강조·링크)만 받고 색·이미지·class 는 버리며, Word·구글 문서가 style 로 적은 강조와 목록을 읽는다.
     * site 는 이 사이트의 주소. 브라우저는 복사한 링크를 온 주소로 적으므로 이 사이트의 것은 경로로 되돌린다
     */
    static read(body, isPaste = false, site = '') {
        const lines = [];
        let line = null;
        let isLost = false;
        const open = (block) => { line ??= { ...block, runs: [], hasBreak: false }; };
        const close = () => {
            // 빈 문단은 화면에 나오지 않는다. <br> 이 있으면 빈 줄이다
            if(line && (line.runs.length || (!isPaste && line.hasBreak))) lines.push(line);
            line = null;
        };
        const add = (insert, marks, block) => {
            open(block);
            if(line.hasBreak) {
                // quill 의 문단에는 줄바꿈이 없다
                isLost = true;
                lines.push(line);
                line = null;
                open(block);
            }
            line.runs.push({ insert, attributes: marks });
        };
        const addText = (value, marks, block) => {
            if(block.format['code-block']) {
                value.replace(/\r\n?/g, '\n').split('\n').forEach((part, index) => {
                    if(index) {
                        open(block);
                        lines.push(line);
                        line = null;
                    }
                    if(part) add(part, {}, block);
                });
                return;
            }
            const before = line && !line.hasBreak ? line.runs.at(-1)?.insert : undefined;
            let text = value.replace(/[\t\n\r\f ]+/g, ' ');
            if(before === undefined || (typeof before === 'string' && before.endsWith(' '))) text = text.replace(/^ /, '');
            if(text) add(text, marks, block);
        };
        const walk = (parent, marks, block) => [...parent.childNodes].forEach((node) => {
            if(node.nodeType === 3) addText(node.nodeValue, marks, block);
            if(node.nodeType !== 1) return;
            const tag = node.tagName.toUpperCase();
            const style = EditorRichText.readStyle(node);
            if(EditorRichText.SKIPPED.includes(tag) || (isPaste && (style.display === 'none' || style['mso-list'] === 'ignore'))) {
                isLost = true;
                return;
            }
            const attributes = EditorRichText.ATTRIBUTES[tag] ?? [];
            if(node.getAttributeNames().some((name) => !attributes.includes(name)) || block.format['code-block']) isLost = true;

            if(tag === 'BR') {
                if(isPaste || line?.hasBreak) {
                    isLost = true;
                    close();
                }
                if(isPaste) return;
                open(block);
                line.hasBreak = true;
            }else if(tag === 'IMG') {
                const src = node.getAttribute('src') ?? '';
                if(isPaste || src === '') isLost = true;
                else add({ image: src }, { ...marks, ...Object.fromEntries(['alt', 'width', 'height'].filter((name) => node.getAttribute(name) !== null).map((name) => [name, node.getAttribute(name)])) }, block);
            }else if(EditorRichText.BLOCKS[tag] || EditorRichText.BREAKS.includes(tag)) {
                close();
                const { format, isUnknown } = EditorRichText.readBlock(node, tag, style, block, isPaste);
                if(isUnknown) isLost = true;
                const isOwner = ['UL', 'OL', 'BLOCKQUOTE', 'PRE'].includes(tag);
                const inside = { format, owner: isOwner ? node : block.owner };
                const count = lines.length;
                walk(node, marks, inside);
                // 빈 항목도 글머리가 보인다
                if(tag === 'LI' && !isPaste && !line && lines.length === count) {
                    open(inside);
                    line.hasBreak = true;
                }
                close();
            }else{
                if(!EditorRichText.MARKS[tag]) isLost = true;
                const own = EditorRichText.readMarks(node, tag, style, isPaste, block, site);
                if(own.isUnknown) isLost = true;
                walk(node, { ...marks, ...own.marks }, block);
                if(['TD', 'TH'].includes(tag)) addText(' ', {}, block);
            }
        });
        walk(body, {}, { format: {}, owner: null });
        close();
        // 나란한 두 목록은 하나로 합쳐진다
        if(lines.some(({ format, owner }, index) => index > 0 && owner !== lines[index - 1].owner && EditorRichText.getWrapper(format) && EditorRichText.getWrapper(format) === EditorRichText.getWrapper(lines[index - 1].format))) isLost = true;

        const clean = (marks) => Object.fromEntries(Object.entries(marks).filter(([, value]) => value !== false));
        const ops = lines.flatMap(({ format, runs }) => [...runs.map(({ insert, attributes }) => ({ insert, attributes: clean(attributes) })), { insert: '\n', attributes: format }]);
        return { ops: ops.length ? ops : [{ insert: '\n', attributes: {} }], isLost };
    }

    /** 태그 하나가 정하는 줄의 모양. 한 줄에는 하나뿐이라 겹치면(목록 안의 제목·목록) 안쪽 것만 남는다 */
    static readBlock(node, tag, style, { format }, isPaste) {
        const own = EditorRichText.BLOCKS[tag];
        if(isPaste) {
            // 문서의 h1 은 글 안의 큰 제목으로. 페이지의 제목은 하나다
            if(own?.header) return { format: { header: Math.min(Math.max(own.header, 2), 4) } };
            // Word 의 목록은 <p style="mso-list:l0 level1 lfo1"> 이고 글머리 글자가 안에 있다
            if(tag === 'P' && /^l\d+/.test(style['mso-list'] ?? '')) {
                return { format: { list: /^[\s\u00a0]*[\da-z]+[.)]/i.test(node.textContent) ? 'ordered' : 'bullet' } };
            }
        }
        const isNested = tag === 'LI' ? !format.list : Object.keys(format).length > 0 && !(tag === 'P' && format.blockquote);
        return { format: own && Object.keys(own).length ? own : format, isUnknown: !own || tag === 'DIV' || isNested };
    }

    static readMarks(node, tag, style, isPaste, { format }, site) {
        const marks = { ...EditorRichText.MARKS[tag] };
        let isUnknown = false;
        if(tag === 'A') {
            const url = (node.getAttribute('href') ?? '').trim();
            const href = isPaste && site && url.startsWith(`${site}/`) ? url.slice(site.length) : url;
            // 붙여 넣은 다른 곳의 경로(/a)는 이 사이트의 것이 아니다
            if(EditorRichText.isUrl(href) && !(isPaste && href === url && url[0] === '/')) marks.link = (node.getAttribute('target') === '_blank' ? EditorRichText.NEW_TAB : '') + EditorRichText.encodeUrl(href);
            else isUnknown = true;
        }
        if(!isPaste) {
            Object.entries(style).forEach(([name, value]) => {
                if(name === 'color') marks.color = EditorRichText.readColor(value);
                else if(['background-color', 'background'].includes(name)) marks.background = EditorRichText.readColor(value);
                else isUnknown = true;
            });
            return { marks, isUnknown };
        }
        const weight = style['font-weight'];
        if(weight) marks.bold = weight === 'bold' || weight === 'bolder' || Number(weight) >= 600;
        if(style['font-style']) marks.italic = style['font-style'] === 'italic';
        const line = style['text-decoration'] ?? style['text-decoration-line'] ?? '';
        if(line.includes('underline') && tag !== 'A' && !node.closest('a')) marks.underline = true;
        if(line.includes('line-through')) marks.strike = true;
        if(['super', 'sub'].includes(style['vertical-align'])) marks.script = style['vertical-align'];
        // 제목은 이미 굵다
        if(format.header) delete marks.bold;
        return { marks, isUnknown };
    }

    /* Delta → HTML. 같은 글이면 언제나 같은 HTML 이라 견줄 때도 쓴다 */

    static escape(text) {
        return String(text).replace(/[&<>"]/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[char]);
    }

    static getWrapper({ list, blockquote, 'code-block': code }) {
        if(list) return list === 'ordered' ? 'ol' : 'ul';
        return blockquote ? 'blockquote' : code ? 'pre' : '';
    }

    static toHtml(ops) {
        const lines = [];
        let runs = [];
        ops.forEach(({ insert, attributes = {} }) => {
            if(typeof insert !== 'string') {
                runs.push({ insert, attributes });
                return;
            }
            insert.split('\n').forEach((text, index) => {
                if(index) {
                    lines.push({ format: attributes, runs });
                    runs = [];
                }
                if(text) runs.push({ insert: text, attributes });
            });
        });
        if(runs.length) lines.push({ format: {}, runs });

        let html = '';
        let opened = '';
        let isBlank = true;
        lines.forEach(({ format, runs: list }) => {
            const wrapper = EditorRichText.getWrapper(format);
            if(wrapper !== opened) html += (opened && `</${opened}>`) + (wrapper && `<${wrapper}>`);
            else if(wrapper === 'pre') html += '\n';
            opened = wrapper;
            const inner = wrapper === 'pre' ? list.map(({ insert }) => EditorRichText.escape(insert)).join('') : EditorRichText.nest(EditorRichText.trim(list));
            if(inner) isBlank = false;
            const tag = format.list ? 'li' : format.header ? `h${format.header}` : 'p';
            html += wrapper === 'pre' ? inner : `<${tag}>${inner || '<br>'}</${tag}>`;
        });
        return isBlank ? '' : html + (opened && `</${opened}>`);
    }

    /** HTML 에서 사라지는 빈칸: 줄의 앞뒤는 버리고, 이어진 것은 하나 걸러 nbsp 로 적는다 */
    static trim(runs) {
        let last = '';
        let isStarted = false;
        const list = runs.map(({ insert, attributes }) => {
            if(typeof insert !== 'string') {
                last = '';
                isStarted = true;
                return { insert, attributes };
            }
            let text = '';
            for(const char of insert.replace(/\t/g, ' ')) {
                if(char === ' ' && !isStarted) continue;
                isStarted = true;
                last = char === ' ' && last === ' ' ? '\u00a0' : char;
                text += last;
            }
            return { insert: text, attributes };
        }).filter(({ insert }) => insert !== '');
        while(typeof list.at(-1)?.insert === 'string' && list.at(-1).insert.endsWith(' ')) {
            list.at(-1).insert = list.at(-1).insert.replace(/ +$/, '');
            if(list.at(-1).insert === '') list.pop();
        }
        return list;
    }

    /** 같은 표시가 이어진 글을 한 태그로 묶는다. 링크가 가장 바깥이라 일부만 굵어도 링크는 하나다 */
    static nest(runs, names = ['link', 'bold', 'italic', 'underline', 'strike', 'script', 'code', 'color', 'background']) {
        const { escape } = EditorRichText;
        if(!names.length) {
            return runs.map(({ insert, attributes }) => {
                if(typeof insert === 'string') return escape(insert);
                return `<img src="${escape(insert.image ?? '')}"${['alt', 'width', 'height'].map((name) => (attributes[name] === undefined || attributes[name] === null ? '' : ` ${name}="${escape(attributes[name])}"`)).join('')}>`;
            }).join('');
        }
        const [name, ...rest] = names;
        const groups = [];
        runs.forEach((run) => {
            const value = run.attributes[name] || '';
            if(groups.length && groups.at(-1).value === value) groups.at(-1).runs.push(run);
            else groups.push({ value, runs: [run] });
        });
        return groups.map(({ value, runs: group }) => {
            const inner = EditorRichText.nest(group, rest);
            if(!value) return inner;
            if(name === 'link') {
                const { url, isNewTab } = EditorRichText.readLink(value);
                return `<a href="${escape(url)}"${isNewTab ? ' target="_blank" rel="noreferrer noopener"' : ''}>${inner}</a>`;
            }
            if(['color', 'background'].includes(name)) return `<span style="${name === 'color' ? name : 'background-color'}:${escape(value)}">${inner}</span>`;
            const tag = { bold: 'strong', italic: 'em', underline: 'u', strike: 's', code: 'code', script: value === 'super' ? 'sup' : 'sub' }[name];
            return `<${tag}>${inner}</${tag}>`;
        }).join('');
    }

    static readLink(value) {
        const isNewTab = value.startsWith(EditorRichText.NEW_TAB);
        return { url: isNewTab ? value.slice(EditorRichText.NEW_TAB.length) : value, isNewTab };
    }

    static parse(html) {
        return new DOMParser().parseFromString(html, 'text/html').body;
    }

    /* 입력 */

    /** quill 의 링크는 언제나 새 창으로 열린다. 새 창인지를 값에 함께 적어 사람이 정한 대로 둔다 */
    static register() {
        if(EditorRichText.isRegistered) return;
        EditorRichText.isRegistered = true;
        const Link = Quill.import('formats/link');
        const write = (node, value) => {
            const { url, isNewTab } = EditorRichText.readLink(value);
            node.setAttribute('href', EditorRichText.isUrl(url) ? url : '#');
            node.toggleAttribute('target', isNewTab);
            if(isNewTab) node.setAttribute('target', '_blank');
        };
        Quill.register('formats/link', class extends Link {
            static create(value) {
                const node = super.create('#');
                write(node, value);
                return node;
            }

            static formats(node) {
                return (node.getAttribute('target') === '_blank' ? EditorRichText.NEW_TAB : '') + node.getAttribute('href');
            }

            format(name, value) {
                if(name === 'link' && value) write(this.domNode, value);
                else super.format(name, value);
            }
        }, true);
    }

    constructor(panel, name, schema, option) {
        Object.assign(this, { panel, option, isRequired: Boolean(schema.required), html: null, isSource: false });
        const { text } = panel;
        const box = panel.makeGroup(option.label, option.help);
        const legend = box.querySelector('legend');
        legend.id = panel.makeId();
        const note = panel.make('div', 'form-text', text.rich_help);
        note.id = panel.makeId();
        const described = `${box.querySelector('.form-text').id} ${note.id}`;

        this.rich = panel.make('div', 'editor-rich');
        this.source = this.makeSource(legend.id);
        legend.after(this.source);
        legend.after(this.rich);
        this.makeEditor(legend.id, described);
        this.rich.append(note);
        this.field = Object.assign(panel.addField(name, box, (isForced) => this.refresh(isForced)), {
            isComposite: true,
            target: this.quill.root,
            focus: () => (this.isSource ? this.textarea : this.quill).focus(),
        });
    }

    makeEditor(labelId, helpId) {
        EditorRichText.register();
        const { panel, rich } = this;
        const holder = panel.make('div', '');
        // quill 의 붙여 넣기보다 먼저 받는다. base/js/common.js 가 바꾼 addEventListener 는 true 를 버리므로 객체로 적는다
        rich.addEventListener('paste', (event) => this.paste(event), { capture: true });
        // 끌어다 놓은 것은 quill 이 거르지 않는다
        ['drop', 'dragover'].forEach((type) => rich.addEventListener(type, (event) => event.preventDefault(), { capture: true }));
        // Tab 은 다음 칸으로 간다. 들여쓰기는 방문자 화면에 모양이 없다
        const off = Object.fromEntries(['indent', 'outdent', 'indent code-block', 'outdent code-block', 'remove tab', 'tab', 'list autofill', 'checklist enter'].map((key) => [key, null]));
        this.quill = new Quill(holder, {
            formats: ['bold', 'italic', 'underline', 'strike', 'script', 'code', 'link', 'color', 'background', 'header', 'list', 'blockquote', 'code-block', 'image', 'alt', 'width', 'height'],
            modules: { toolbar: false, keyboard: { bindings: off }, history: { userOnly: true } },
        });
        const { root } = this.quill;
        Object.entries({ role: 'textbox', 'aria-multiline': 'true', 'aria-labelledby': labelId, 'aria-describedby': helpId }).forEach(([key, value]) => root.setAttribute(key, value));
        this.makeToolbar();
        rich.append(this.toolbar, this.linkBox, holder);
        this.quill.on('text-change', (delta, old, from) => { if(from === 'user') this.write(); });
        this.quill.on('editor-change', () => this.showFormat());
    }

    makeSource(labelId) {
        const { panel, panel: { text } } = this;
        const box = panel.make('div', '');
        const button = panel.make('button', 'btn btn-sm btn-outline-primary mb-2', text.rich_convert);
        button.type = 'button';
        button.addEventListener('click', () => {
            this.open(false);
            this.quill.focus();
        });
        this.textarea = panel.make('textarea', 'form-control form-control-sm');
        this.textarea.rows = 8;
        this.textarea.setAttribute('aria-labelledby', labelId);
        this.textarea.addEventListener('input', () => this.save(this.textarea.value));
        box.append(panel.make('p', 'form-text', text.rich_lost), button, this.textarea, panel.make('div', 'form-text', text.html_help));
        return box;
    }

    /* 버튼 */

    makeToolbar() {
        const { panel, panel: { text } } = this;
        const make = (name, icon, run) => {
            const button = panel.make('button', 'btn btn-sm btn-text-secondary');
            button.type = 'button';
            button.title = text[`rich_${name}`];
            button.setAttribute('aria-label', text[`rich_${name}`]);
            const image = panel.make('i', icon);
            image.setAttribute('aria-hidden', 'true');
            button.append(image);
            // 마우스로 눌러도 고른 글이 풀리지 않게
            button.addEventListener('mousedown', (event) => event.preventDefault());
            button.addEventListener('click', run);
            return button;
        };
        const toggle = (name, value) => () => {
            this.quill.focus();
            this.quill.format(name, this.quill.getFormat()[name] === value ? false : value, 'user');
        };
        this.header = panel.make('select', 'form-select form-select-sm');
        this.header.setAttribute('aria-label', text.rich_header);
        this.header.append(...['', 2, 3, 4].map((level) => new Option(text[`rich_header_${level || 'none'}`], level)));
        this.header.addEventListener('change', () => {
            // 초점은 고르는 칸에 둔다. 화살표로 고르는 동안 글로 넘어가지 않는다
            const { index, length } = this.range;
            this.quill.formatLine(index, length, 'header', Number(this.header.value) || false, 'user');
        });
        this.buttons = {
            bold: [make('bold', 'ri-bold', toggle('bold', true)), true],
            italic: [make('italic', 'ri-italic', toggle('italic', true)), true],
            underline: [make('underline', 'ri-underline', toggle('underline', true)), true],
            strike: [make('strike', 'ri-strikethrough', toggle('strike', true)), true],
            list_bullet: [make('bullet', 'ri-list-unordered', toggle('list', 'bullet')), 'bullet'],
            list_ordered: [make('ordered', 'ri-list-ordered', toggle('list', 'ordered')), 'ordered'],
            blockquote: [make('quote', 'ri-double-quotes-l', toggle('blockquote', true)), true],
        };
        const link = make('link', 'ri-link', () => this.openLink());
        const clear = make('clear', 'ri-format-clear', () => {
            const { index, length } = this.range;
            this.quill.focus();
            this.quill.removeFormat(index, length, 'user');
        });
        this.toolbar = panel.make('div', 'editor-rich-tools');
        this.toolbar.setAttribute('role', 'group');
        this.toolbar.setAttribute('aria-label', text.rich_tools);
        this.toolbar.append(this.header, ...Object.values(this.buttons).map(([button]) => button), link, clear);
        this.makeLinkBox(link);
    }

    /** 고른 곳. 다른 칸에 초점이 있어도 마지막에 고른 곳이다 */
    get range() {
        return this.quill.selection.getRange()[0] ?? this.quill.selection.savedRange ?? { index: 0, length: 0 };
    }

    showFormat() {
        const [range] = this.quill.selection.getRange();
        if(!range) return;
        const format = this.quill.getFormat(range);
        Object.entries(this.buttons).forEach(([key, [button, value]]) => button.setAttribute('aria-pressed', format[key.split('_')[0]] === value));
        this.header.value = format.header ?? '';
    }

    /* 링크 */

    makeLinkBox(opener) {
        const { panel, panel: { text } } = this;
        const state = { url: '', isNewTab: false };
        const box = panel.make('div', 'editor-rich-link');
        const fields = panel.collect(() => {
            EditorLink.make(panel, 'url', { required: true }, { label: text.rich_link, get: () => state.url, set: (url) => { state.url = url; }, kinds: EditorLink.KINDS.filter((kind) => kind !== 'tel') });
            const wrap = panel.make('div', 'editor-field');
            const input = panel.makeCheck(wrap, 'checkbox', text.rich_new_tab);
            input.addEventListener('change', () => { state.isNewTab = input.checked; });
            panel.addField('new_tab', wrap, () => { input.checked = state.isNewTab; });
        });
        const button = (name, className, run) => {
            const node = panel.make('button', `btn btn-sm ${className}`, text[name]);
            node.type = 'button';
            node.addEventListener('click', run);
            return node;
        };
        const close = () => {
            box.hidden = true;
            opener.setAttribute('aria-expanded', 'false');
        };
        const apply = (value) => {
            const { index, length } = this.linkRange;
            this.quill.formatText(index, length, 'link', value, 'user');
            close();
            this.quill.setSelection(index, length);
        };
        const remove = button('rich_unlink', 'btn-outline-danger', () => apply(false));
        const tools = panel.make('div', 'editor-tools');
        tools.append(button('rich_link_apply', 'btn-primary', () => {
            if(!EditorRichText.isUrl(state.url)) {
                panel.setError(fields[0], { message: '' });
                fields[0].focus();
                return;
            }
            apply((state.isNewTab ? EditorRichText.NEW_TAB : '') + EditorRichText.encodeUrl(state.url));
        }), remove, button('cancel', 'btn-outline-secondary', () => {
            close();
            this.quill.focus();
        }));
        box.append(...fields.map((field) => field.box), tools);
        // Enter 는 넣기다. Esc 는 구조로 가지 않고 이 칸만 닫는다
        box.addEventListener('keydown', (event) => {
            if(event.isComposing) return;
            if(event.key === 'Escape') {
                event.stopPropagation();
                close();
                this.quill.focus();
            }else if(event.key === 'Enter' && event.target.matches('input')) {
                event.preventDefault();
                tools.children[0].click();
            }
        });
        fields[0].schema = { url_ref: 'link' };
        opener.setAttribute('aria-expanded', 'false');
        this.linkBox = box;
        box.hidden = true;
        this.showLink = (value) => {
            Object.assign(state, EditorRichText.readLink(value));
            panel.setError(fields[0], null);
            fields.forEach((field) => panel.refreshField(field, true));
            remove.hidden = value === '';
            box.hidden = false;
            opener.setAttribute('aria-expanded', 'true');
            fields[0].focus();
        };
    }

    /** 고른 글에, 고르지 않았으면 커서가 있는 링크 전체에 */
    openLink() {
        const { quill } = this;
        let { index, length } = this.range;
        if(!length) {
            const value = quill.getFormat(index, 0).link;
            const has = (at) => value && at >= 0 && quill.getFormat(at, 1).link === value;
            let end = index;
            while(has(index - 1)) index -= 1;
            while(has(end)) end += 1;
            length = end - index;
        }
        if(!length) {
            this.panel.announce(this.panel.text.rich_link_pick, true);
            return;
        }
        this.linkRange = { index, length };
        const { link } = quill.getFormat(index, length);
        this.showLink(typeof link === 'string' ? link : '');
    }

    /* 값 */

    /** 쓰는 글자. 칸을 비우면 적지 않은 것으로 (필수 칸은 빈 글자) */
    save(html) {
        this.html = html;
        this.option.set(html === '' && !this.isRequired ? undefined : html);
    }

    write() {
        const html = EditorRichText.toHtml(this.quill.getContents().ops);
        // 고쳤다가 되돌리면 처음의 HTML 그대로
        this.save(html === this.first?.clean ? this.first.html : html);
    }

    refresh(isForced = false) {
        const html = this.option.get() ?? '';
        const hasFocus = this.field.box.contains(document.activeElement);
        if(html === this.html || (hasFocus && !isForced)) return;
        const isFirst = this.html === null;
        this.html = html;
        if(this.isSource && !isFirst) {
            this.textarea.value = html;
            return;
        }
        // 저장하며 정화된 값은 뜻이 같다. 다시 넣지 않아야 되돌리기와 커서가 남는다
        const { ops, isLost } = this.readHtml(html);
        if(!isLost && !isFirst && EditorRichText.toHtml(ops) === EditorRichText.toHtml(this.quill.getContents().ops)) return;
        this.open(isLost);
    }

    /** 번역 파일의 이름(lang:)은 글이 아니다 */
    readHtml(html) {
        const { ops, isLost } = EditorRichText.read(EditorRichText.parse(html));
        return { ops, isLost: isLost || /^lang:/.test(html) };
    }

    /** 지금 값을 편집기나 HTML 칸에 넣는다. 초안은 바꾸지 않는다 */
    open(isSource) {
        const { ops, isLost } = this.readHtml(this.html);
        if(!isSource) {
            const hadFocus = this.quill.hasFocus();
            const { index } = this.range;
            this.quill.setContents(ops, 'silent');
            // 앞의 되돌리기 기록은 다른 글의 것이다
            this.quill.history.clear();
            if(hadFocus) this.quill.setSelection(Math.min(index, this.quill.getLength() - 1), 0, 'silent');
            const clean = EditorRichText.toHtml(this.quill.getContents().ops);
            this.first = isLost ? null : { html: this.html, clean };
            // quill 이 버린 것이 있으면 여기서 고치지 않는다
            if(!isLost && clean !== EditorRichText.toHtml(ops)) isSource = true;
        }
        this.isSource = isSource;
        this.rich.hidden = isSource;
        this.source.hidden = !isSource;
        this.textarea.value = this.html;
        this.field.target = isSource ? this.textarea : this.quill.root;
    }

    /* 붙여 넣기 */

    paste(event) {
        // 링크 주소 칸 같은 보통 칸은 브라우저가 한다
        if(event.target.closest?.('input, select, textarea')) return;
        event.preventDefault();
        event.stopPropagation();
        const { quill } = this;
        const html = event.clipboardData.getData('text/html');
        const text = event.clipboardData.getData('text/plain');
        const { ops } = html ? EditorRichText.read(EditorRichText.parse(html), true, this.panel.choices.site) : { ops: text.replace(/\r\n?/g, '\n').split('\n').filter((line) => line.trim()).flatMap((line) => [{ insert: line }, { insert: '\n', attributes: {} }]) };
        // 마지막 줄바꿈은 붙인 자리의 문단이 갖는다
        if(!Object.keys(ops.at(-1)?.attributes ?? {}).length) ops.pop();
        if(!ops.length) {
            this.panel.announce(this.panel.text.rich_paste_empty, true);
            return;
        }
        const { index, length } = quill.getSelection(true);
        const size = ops.reduce((sum, { insert }) => sum + insert.length, 0);
        quill.history.cutoff();
        if(quill.getLength() - length <= 1) quill.setContents(ops, 'user');
        else quill.updateContents([...(index ? [{ retain: index }] : []), ...(length ? [{ delete: length }] : []), ...ops], 'user');
        quill.history.cutoff();
        quill.setSelection(Math.min(index + size, quill.getLength() - 1), 0, 'user');
    }
}
