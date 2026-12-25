/**
 * 사이트 공통 모양의 편집: 색·글꼴·여백·모서리(토큰)와 위 메뉴·바닥글 (docs/builder/v6-visual-builder.md 9장 V7b).
 * 저장·되돌리기·알림·위 막대는 화면 편집과 같은 것을 쓴다. 여기 있는 것은 다른 네 부분뿐이고 startPageEditor() 가 common.EDITOR_PARTS 로 바꿔 끼운다.
 * 고른 것 selection 은 {type: 'theme', id: 토큰 묶음} 또는 {type: 'nav', id: 'menu'|'footer'}
 */

/** 초안의 값은 {theme: {묶음: {토큰: 값}}, nav: {menu, footer}}. 고칠 수 없는 설정은 값에 없고 info.readonly 에 까닭과 함께 있다 */
class EditorSiteDraft extends EditorDraft {
    static EMPTY = { theme: {}, nav: {} };

    setInfo(data) {
        super.setInfo(data);
        this.info.readonly = data.readonly ?? {};
    }

    canEdit(type) {
        return this.screen[type] !== undefined;
    }

    read(type, id) {
        const values = this.screen[type]?.[id];
        // PHP 의 빈 객체는 [] 로 올 수 있다
        return values && !Array.isArray(values) ? values : {};
    }

    groupOf(type, id) {
        const part = this.screen[type];
        if(!part[id] || Array.isArray(part[id])) part[id] = {};
        return part[id];
    }

    /** 비운 칸도 키를 남긴다. 키가 빠지면 적용할 때 파일의 값을 지우는 것이 되어 서버가 받지 않는다 */
    set(type, id, name, value, group = '') {
        this.setValue(() => this.groupOf(type, id), name, value === undefined ? '' : value, group === null ? null : `${type}.${id}.${name}.${group}`);
    }

    setAll(type, id, values) {
        this.change(() => Object.entries(EditorDraft.copy(values)).forEach(([name, value]) => { this.groupOf(type, id)[name] = value ?? ''; }));
    }

    /** 보낸 값에서 서버가 바꾼 것(정화한 바닥글)만 옮긴다 */
    static merge(current, sent, saved) {
        const merged = EditorDraft.copy(current);
        Object.keys(saved.nav ?? {}).forEach((id) => Object.keys(saved.nav[id]).forEach((name) => {
            if(EditorDraft.isSame(current.nav?.[id]?.[name], sent.nav?.[id]?.[name])) merged.nav[id][name] = EditorDraft.copy(saved.nav[id][name]);
        }));
        return merged;
    }

    /** 색과 길이의 모양은 서버의 검사기가 본다 */
    findErrors() {
        return [];
    }

    /** 'theme.color.primary' | 'nav.menu.links[2].url' */
    static findField({ param, msg }) {
        const [, kind, id, path = ''] = /^(theme|nav)\.(\w+)\.?(.*)$/s.exec(param ?? '') ?? [];
        if(!kind) return { kind: 'screen', id: '', prop: '', message: `${param ? `${param}: ` : ''}${msg}` };
        const [prop] = path.split(/[.[]/);
        return { kind, id, prop, message: msg, ...(path !== prop && { path }) };
    }

    /** resource_export web _site 와 같은 모양 */
    toJson({ platform }) {
        return `${JSON.stringify({ format: 1, platform, base_hash: this.info.base_hash, site: this.screen }, null, 4)}\n`;
    }

    getFileName({ platform }) {
        return `${platform}-site.json`;
    }
}

/** 고칠 곳의 목록. 늘 같은 여섯이라 버튼으로 둔다 */
class EditorSiteTree {
    constructor({ root, draft, text, onSelect, onEnter }) {
        Object.assign(this, { root, draft, text, onSelect, onEnter });
        this.selection = this.items[0];
        this.buttons = this.items.map((item) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'editor-site-item';
            button.textContent = this.getName(item);
            button.addEventListener('click', (event) => {
                this.select(item, true);
                // 키보드로 누르면 바로 속성으로 간다
                if(event.detail === 0) this.onEnter();
            });
            const line = document.createElement('li');
            line.append(button);
            root.append(line);
            return button;
        });
    }

    get items() {
        return [...['color', 'font', 'space', 'radius'].map((id) => ({ type: 'theme', id })), { type: 'nav', id: 'menu' }, { type: 'nav', id: 'footer' }];
    }

    getName({ id }) {
        return this.text.parts[id];
    }

    getIndex({ type, id }) {
        return this.items.findIndex((item) => item.type === type && item.id === id);
    }

    has(selection) {
        return this.getIndex(selection) >= 0;
    }

    select(selection, isFocused = false) {
        this.selection = this.items[Math.max(0, this.getIndex(selection))];
        this.onSelect(this.selection);
        if(isFocused) this.focus();
    }

    render(problems = []) {
        this.items.forEach((item, index) => {
            this.buttons[index].setAttribute('aria-current', index === this.getIndex(this.selection));
            this.buttons[index].toggleAttribute('data-error', problems.some(({ kind, id }) => kind === item.type && id === item.id));
        });
    }

    focus() {
        this.buttons[this.getIndex(this.selection)].focus();
    }
}

/** 고른 페이지를 사이트 초안으로 그린다. 바뀌면 화면 전체를 다시 읽는다 */
class EditorSitePreview extends EditorPreview {
    constructor(option) {
        super(option);
        const { info } = this;
        this.picker = document.getElementById('editor-page');
        this.picker.addEventListener('change', () => {
            Object.assign(info, info.pages[this.picker.value]);
            this.show(this.draftId);
        });
    }

    getUrl() {
        return `${this.info.site}/${this.info.class}/${this.info.method}${this.draftId === null ? '' : `?site_draft=${this.draftId}`}`;
    }

    update(draftId) {
        if(draftId === this.draftId) this.reload();
        else this.show(draftId);
    }

    /** 메뉴나 바닥글을 누르면 그것을 고른다 */
    block(event) {
        event.preventDefault();
        event.stopImmediatePropagation();
        if(event.type !== 'click' || !event.target.closest) return;
        const id = Object.keys(EditorSitePreview.PLACES).find((name) => event.target.closest(EditorSitePreview.PLACES[name]));
        if(id) this.onPick({ type: 'nav', id });
    }

    findSelected() {
        const { type, id } = this.selection ?? {};
        return type === 'nav' ? this.document?.querySelector(EditorSitePreview.PLACES[id]) : null;
    }
}
EditorSitePreview.PLACES = { menu: 'body > header', footer: 'body > footer' };

class EditorSitePanel extends EditorPanel {
    makeBody({ type, id }) {
        if(!this.draft.canEdit(type)) return this.makeClosed(type, id);
        return (type === 'theme' ? this.makeTokens(id) : this.makeNav(id)).map(({ box }) => box);
    }

    /** 고칠 수 없는 까닭과 지금 값 */
    makeClosed(type, id) {
        const { problems = [], value } = this.draft.info.readonly[type] ?? {};
        const box = this.make('div', 'editor-closed');
        const list = this.make('ul', '');
        list.append(...problems.map((problem) => this.make('li', '', problem)));
        box.append(this.make('p', '', this.text.closed), list);
        const names = type === 'theme' ? Object.keys(this.definitions.theme[id]) : Object.keys(this.definitions.nav[id].props);
        const fields = names.filter((name) => value?.[id]?.[name] !== undefined).map((name) => {
            const label = type === 'theme' ? this.text.tokens[id][name] : this.definitions.nav[id].labels[name]?.label;
            const field = this.makeGroup(label ?? name, '');
            const now = value[id][name];
            field.querySelector('legend').after(this.make('pre', '', typeof now === 'string' ? now : JSON.stringify(now, null, 2)));
            return field;
        });
        return [box, ...fields];
    }

    /* 토큰 */

    makeTokens(group) {
        const { draft, text } = this;
        return Object.entries(this.definitions.theme[group]).map(([name, fallback]) => {
            const option = {
                label: text.tokens[group][name],
                help: text.token_help[group]?.[name] ?? '',
                fallback,
                get: () => draft.read('theme', group)[name] ?? fallback,
                set: (value) => draft.set('theme', group, name, value),
            };
            const make = group === 'color' ? 'makeColor' : name === 'family' ? 'makeFamily' : 'makeLength';
            const field = this[make](name, option);
            const reset = this.make('button', 'btn btn-sm btn-text-secondary editor-reset', text.reset);
            reset.type = 'button';
            reset.setAttribute('aria-label', `${option.label} ${text.reset}`);
            reset.addEventListener('click', () => {
                if(reset.getAttribute('aria-disabled') === 'true') return;
                draft.set('theme', group, name, EditorDraft.copy(fallback), null);
                this.refreshField(field, true);
            });
            field.error.before(reset);
            const { refresh } = field;
            Object.assign(field, {
                isComposite: true,
                errorText: text[`error_${make}`],
                refresh: (isForced) => {
                    refresh(isForced);
                    reset.setAttribute('aria-disabled', EditorDraft.isSame(option.get(), fallback));
                },
            });
            return field;
        });
    }

    /** 초점이 있는 칸의 글자는 isForced 일 때만 다시 쓴다 */
    static write(input, value, isForced) {
        if(isForced || document.activeElement !== input) input.value = value;
    }

    static toHex(value) {
        const hex = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(value)?.[1].toLowerCase();
        return hex && `#${hex.length === 3 ? hex.replace(/./g, '$&$&') : hex}`;
    }

    makeColor(name, { label, help, get, set }) {
        const input = this.make('input', 'form-control form-control-sm');
        Object.assign(input, { type: 'text', spellcheck: false, maxLength: 7 });
        const note = this.make('p', 'editor-contrast');
        note.id = this.makeId();
        const box = this.makeLabelled(label, input, help);
        const swatch = this.make('input', 'form-control form-control-color form-control-sm');
        swatch.type = 'color';
        swatch.setAttribute('aria-label', `${label} ${this.text.swatch}`);
        const row = this.make('div', 'editor-color');
        input.before(row);
        row.append(swatch, input);
        row.after(note);
        input.setAttribute('aria-describedby', `${input.getAttribute('aria-describedby')} ${note.id}`);
        input.addEventListener('input', () => set(input.value.trim()));
        swatch.addEventListener('input', () => set(swatch.value));
        const field = this.addField(name, box, (isForced) => {
            const value = String(get());
            EditorSitePanel.write(input, value, isForced);
            swatch.value = EditorSitePanel.toHex(value) ?? '#000000';
            const notes = this.draft.info.warnings.filter(({ path }) => path === `theme.color.${name}`).map((warning) => this.explainContrast(warning));
            note.replaceChildren(...notes.flatMap((line, index) => (index ? [document.createElement('br'), line] : [line])));
        });
        return Object.assign(field, { target: input, focus: () => input.focus() });
    }

    makeFamily(name, option) {
        const input = this.make('textarea', 'form-control form-control-sm');
        input.rows = 3;
        input.addEventListener('input', () => option.set(input.value.replace(/\s*\n\s*/g, ' ')));
        return this.addField(name, this.makeLabelled(option.label, input, option.help), (isForced) => EditorSitePanel.write(input, option.get(), isForced));
    }

    /** 길이 하나 또는 {base, lg}. 넓은 화면의 칸을 비우면 폭마다 나누지 않는다 */
    makeLength(name, { label, help, get, set }) {
        const box = this.makeGroup(label, help);
        const read = () => {
            const value = get();
            return value !== null && typeof value === 'object' ? value : { base: value };
        };
        const row = this.make('div', 'editor-lengths');
        const inputs = Object.fromEntries(['base', 'lg'].map((width) => {
            const input = this.make('input', 'form-control form-control-sm');
            Object.assign(input, { type: 'text', spellcheck: false });
            const wrap = this.make('div', '');
            const title = this.make('label', 'form-text', this.text[`length_${width}`]);
            input.id = title.htmlFor = this.makeId();
            input.setAttribute('aria-describedby', box.getAttribute('aria-describedby'));
            input.addEventListener('input', () => {
                const { base, lg } = { ...read(), [width]: input.value.trim() };
                set(lg === undefined || lg === '' ? base : { base, lg });
            });
            wrap.append(title, input);
            row.append(wrap);
            return [width, input];
        }));
        box.querySelector('legend').after(row);
        const field = this.addField(name, box, (isForced) => Object.entries(inputs).forEach(([width, input]) => EditorSitePanel.write(input, read()[width] ?? '', isForced)));
        return Object.assign(field, { target: inputs.base, focus: () => inputs.base.focus() });
    }

    /* 메뉴와 바닥글 */

    makeNav(id) {
        const { draft } = this;
        const { props, labels, controls } = this.definitions.nav[id];
        const key = `nav.${id}`;
        return Object.entries(props).map(([name, schema]) => {
            const { label, help, options, error, item, props: itemLabels } = labels[name] ?? {};
            return this.makeField(name, schema, {
                key: `${key}.${name}`,
                label,
                help,
                error,
                names: options,
                input: controls.inputs?.[name],
                item: { name: item, labels: itemLabels, controls: controls.items?.[name] },
                get: () => draft.read('nav', id)[name],
                set: (value, group) => draft.set('nav', id, name, value, group),
                image: { key: `${key}.${name}`, read: () => draft.read('nav', id), write: (values) => draft.setAll('nav', id, values), props },
            });
        });
    }

    /* 경고 */

    /** 검사기의 'contrast on color.muted is 3.21, under 4.5 (WCAG AA)' 를 사용자의 말로 */
    explainContrast({ message }) {
        const [, background, ratio] = /^contrast on color\.([\w-]+) is ([\d.]+)/.exec(message) ?? [];
        return background ? this.fill('contrast', { background: this.text.tokens.color[background], ratio }) : message;
    }

    explainWarning(warning) {
        const [, name] = /^theme\.color\.([\w-]+)$/.exec(warning.path) ?? [];
        return name ? `${this.text.tokens.color[name]}: ${this.explainContrast(warning)}` : super.explainWarning(warning);
    }
}

// 끌어 옮길 블록이 없다
common.EDITOR_PARTS = { Draft: EditorSiteDraft, Tree: EditorSiteTree, Preview: EditorSitePreview, Panel: EditorSitePanel, Drag: null, texts: 'site' };
