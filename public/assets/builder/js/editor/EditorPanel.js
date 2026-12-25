/**
 * 속성: 고른 것의 입력을 정의(schema)에서 만든다 (docs/builder/v6-visual-builder.md 3-7). 묶음·보일 조건·이름은 정의의 controls 와 component_lang.php 가 정한다.
 * 글·선택·스위치·숫자는 여기서, 나머지는 자기 파일이 있는 입력(findMaker)이 고친다. 모르는 값은 보이기만 하고 그대로 둔다.
 * 값은 value·textContent 로만 넣는다. 글자를 치는 칸의 값은 다시 쓰지 않는다(한글 조합과 커서).
 * 파일 끝의 startPageEditor() 가 편집기의 파일들을 잇는다: 위 막대, 알림, 단축키, 서버 요청.
 */
class EditorPanel {
    constructor({ root, title, draft, fields, text, getName, images, announce = () => {}, choices = {} }) {
        // choices: 서버가 준 고를 것 {site, pages, resources} (traits/PageEditorChoiceTrait.php)
        Object.assign(this, { root, title, draft, definitions: fields, text, getName, images, announce, choices: { site: '', pages: [], resources: {}, ...choices } });
        // 직접 적기와 자료를 오갈 때 앞서 쓰던 값 {블록 id: {items, resource}}
        this.kept = {};
        // 화면에 만들었던 목록 {'블록 id.칸': EditorList}. 떠난 블록의 항목도 끝까지 좇는다 (올리던 이미지가 들어갈 곳)
        this.lists = {};
        this.fields = [];
        this.parts = [];
        // 정화된 HTML 은 칸을 떠난 뒤에 보여 준다
        root.addEventListener('focusout', () => setTimeout(() => this.refresh()));
    }

    fill(key, values) {
        return this.text[key].replace(/\{(\w+)\}/g, (all, name) => values[name] ?? all);
    }

    /* 만들기. make{입력}() 은 칸 하나 {name, box, refresh, isShown} 을 돌려준다. 안에 칸이 더 있는 입력은 isComposite 이고 초점·오류를 스스로 다룬다 */

    show(selection) {
        this.selection = selection;
        this.title.textContent = this.getName(selection);
        this.fields = [];
        this.parts = [];
        this.root.replaceChildren(...this.makeBody(selection));
        if(!this.root.childElementCount) this.root.append(this.make('p', 'form-text', this.text.no_fields));
        this.refresh(true);
    }

    /** 고른 것의 칸들 */
    makeBody({ type, id }) {
        return { screen: () => this.makeScreen(), section: () => this.makeSection(id), widget: () => this.makeWidget(id) }[type]();
    }

    makeScreen() {
        const { draft, text } = this;
        return Object.entries(this.definitions.seo).map(([name, schema]) => this.makeField(name, schema, {
            label: text[`seo_${name}`],
            help: text[`seo_${name}_help`],
            get: () => draft.screen.seo[name],
            set: (value) => draft.setSeo(name, value),
            input: name === 'description' ? 'textarea' : '',
        }).box);
    }

    makeSection(id) {
        const { draft, text } = this;
        const get = (name) => () => draft.section(id)?.[name];
        const list = Object.entries(this.definitions.section).filter(([, schema]) => schema.enum).map(([name, schema]) => this.makeField(name, schema, {
            label: text[`section_${name}`],
            help: text[`section_${name}_help`],
            names: text.section_options[name],
            get: get(name),
            set: (value) => draft.setSection(id, name, value),
        }));
        return [...list, this.makeHide(get('hide'), (value) => draft.setSection(id, 'hide', value))].map(({ box }) => box);
    }

    /** 정의의 controls 가 정한 묶음 차례. 묶음에 없는 칸과 정의에 없는 값은 접힌 묶음(advanced)에 모은다 */
    makeWidget(id) {
        const { draft, text } = this;
        const widget = draft.widget(id);
        const { props = {}, controls } = draft.blocks[widget.component] ?? {};
        const groups = { ...controls?.groups };
        const placed = Object.values(groups).flat();
        const rest = [...new Set([...Object.keys(props), ...Object.keys(widget.settings ?? {})])].filter((name) => !placed.includes(name));
        groups.advanced = [...(groups.advanced ?? []), ...rest];
        const list = Object.entries(groups).map(([group, names]) => this.makePart(text.groups[group] ?? group, names.map((name) => this.makeSetting(id, name)), group === 'advanced'));
        if(!controls) list.unshift(this.make('p', 'form-text', text.not_ready));
        return [...list, this.makePosition(id)];
    }

    /** 놓는 자리와 폭, 숨길 기기 */
    makePosition(id) {
        const { draft, text } = this;
        const common = [];
        if(draft.hasSections) {
            common.push(this.makeSelect('section', {
                label: text.field_section,
                options: () => draft.sectionIds.map((section) => [section, this.getName({ type: 'section', id: section })]),
                get: () => draft.widget(id) && draft.sectionOf(draft.widget(id)),
                set: (section) => draft.moveWidget(id, section, draft.widgetsIn(section).length),
            }));
        }
        common.push(...this.makeWidths(id), this.makeHide(() => draft.widget(id)?.hide, (value) => draft.setWidget(id, 'hide', value)));
        return this.makePart(text.position, common);
    }

    makeSetting(id, name) {
        const { draft } = this;
        const { props = {}, labels = {}, controls, sample } = draft.blocks[draft.widget(id).component] ?? {};
        const { label, help, options, error, item, props: itemLabels } = labels[name] ?? {};
        const get = (key) => draft.widget(id)?.settings?.[key];
        const other = controls?.show_if?.[name];
        // 카드를 직접 적거나 자료의 행으로 채우는 블록
        const block = controls && props.items && props.resource && {
            get: () => draft.widget(id)?.settings ?? {},
            set: (values) => draft.setSettings(id, values),
            sample: draft.blocks[draft.widget(id).component].sample,
            kept: this.kept[id] ??= {},
        };
        return this.makeField(name, props[name] ?? {}, {
            key: `${id}.${name}`,
            block,
            label,
            help,
            error,
            names: options,
            input: controls?.inputs?.[name],
            // 목록의 항목 안에 만들 칸의 이름과 controls. controls 가 없는 블록의 목록은 보이기만 한다
            item: controls && { name: item, labels: itemLabels, controls: controls.items?.[name] },
            get: () => get(name),
            set: (value, group) => draft.setSetting(id, name, value, group),
            image: { key: `${id}.${name}`, read: () => draft.widget(id)?.settings, write: (values) => draft.setSettings(id, values), props, sample, focusAlt: () => this.focus('alt') },
            isShown: () => (other === undefined || EditorPanel.isFilled(get(other) ?? props[other]?.default)) && !(block && name === 'items' && get('resource') !== undefined),
        });
    }

    static isFilled(value) {
        if(value !== null && typeof value === 'object') return Object.keys(value).length > 0;
        return ![undefined, null, '', false].includes(value);
    }

    /** 제목이 있는 묶음. 보일 칸이 없으면 묶음도 숨는다 */
    makePart(title, fields, isFolded = false) {
        const node = this.make(isFolded ? 'details' : 'div', 'editor-part');
        node.append(this.make(isFolded ? 'summary' : 'h3', '', title), ...fields.map(({ box }) => box));
        this.parts.push(node);
        return node;
    }

    /** 폭 colspan: 수 하나는 태블릿부터의 폭이고, 객체는 기기마다의 폭이다 */
    makeWidths(id) {
        const { draft, text } = this;
        const read = () => {
            const value = draft.widget(id)?.colspan;
            if(Number.isInteger(value)) return { md: value };
            return value && !Array.isArray(value) ? value : {};
        };
        return Object.entries({ base: 'phone', md: 'tablet', lg: 'desktop' }).map(([name, device], index) => this.makeSelect('colspan', {
            label: this.fill('field_width', { device: text[`device_${device}`] }),
            help: index === 2 ? text.width_help : '',
            options: () => [['', text.width_follow], ...Array.from({ length: 12 }, (all, i) => [String(12 - i), i ? this.fill('width_part', { n: 12 - i }) : text.width_all])],
            get: () => String(read()[name] ?? ''),
            set: (value) => {
                const width = { ...read(), [name]: Number(value) };
                if(value === '') delete width[name];
                draft.setWidget(id, 'colspan', Object.keys(width).length ? width : undefined);
            },
        }));
    }

    makeHide(get, set) {
        const { text } = this;
        const box = this.makeGroup(text.field_hide, text.hide_help);
        const inputs = Object.entries({ base: 'phone', md: 'tablet', lg: 'desktop' }).map(([name, device]) => {
            const input = this.makeCheck(box, 'checkbox', text[`device_${device}`]);
            input.addEventListener('change', () => {
                const value = inputs.filter(([, node]) => node.checked).map(([key]) => key);
                set(value.length ? value : undefined);
            });
            return [name, input];
        });
        return this.addField('hide', box, () => inputs.forEach(([name, input]) => { input.checked = [].concat(get() ?? []).includes(name); }));
    }

    /** 자기 파일이 있는 입력. 블록의 칸과 목록 항목 안의 칸이 모두 여기를 지난다 */
    static findMaker(schema, option) {
        const maker = option.block && EditorData.findMaker(schema);
        if(maker) return maker;
        if(schema.type === 'list' && schema.items?.type === 'object' && option.item) return EditorList.make;
        if(option.input === 'rich_text') return EditorRichText.make;
        if(schema.url_ref === 'link') return EditorLink.make;
        return null;
    }

    /** 정의 하나의 입력. 다른 설정을 가리키는 값(ref·*_ref)과 구조 값처럼 고칠 수 없는 값은 보이기만 한다 */
    makeField(name, schema, option) {
        const maker = EditorPanel.findMaker(schema, option);
        const isOpen = maker !== null || ['string', 'lang', 'int', 'bool'].includes(schema.type) && !schema.structure && !Object.keys(schema).some((key) => /ref$/.test(key) && key !== 'url_ref');
        const label = `${option.label ?? name}${schema.required ? ` (${this.text.required})` : ''}`;
        const field = maker ? maker(this, name, schema, { ...option, label }) : this[isOpen ? 'makeInput' : 'makeReadonly'](name, schema, { ...option, label });
        const { isShown } = field;
        Object.assign(field, { schema, errorText: option.error });
        field.isShown = () => (isOpen || option.get() !== undefined) && (isShown?.() ?? true) && (option.isShown?.() ?? true);
        return field;
    }

    makeInput(name, schema, option) {
        const { label, help, names, get, set } = option;
        if(schema.enum) {
            return this[schema.enum.length > 4 ? 'makeSelect' : 'makeChoices'](name, {
                label,
                help,
                options: () => schema.enum.map((value) => [String(value), names?.[value] ?? (value === '' ? this.text.empty_option : String(value))]),
                get: () => String(get() ?? schema.default ?? schema.enum[0]),
                // 정의의 값 그대로(글자 '3' 이 아니라 수 3)
                set: (value) => set(schema.enum.find((item) => String(item) === value)),
            });
        }
        if(schema.type === 'bool') {
            const box = this.make('div', 'editor-field');
            const input = this.makeCheck(box, 'checkbox', label, help);
            input.closest('.form-check').classList.add('form-switch');
            input.setAttribute('role', 'switch');
            // 기본값이면 적지 않는다. 다른 값이 없어 쓸 수 없는 칸은 false 도 거절된다
            input.addEventListener('change', () => set(input.checked === schema.default ? undefined : input.checked));
            return this.addField(name, box, () => { input.checked = Boolean(get() ?? schema.default); });
        }
        if(schema.url_ref === 'image' && option.image) return this.images.makeField(this, name, schema, option);
        return this.makeText(name, schema, option);
    }

    /** kind 가 있으면 여러 줄 */
    makeText(name, schema, { label, help, input: kind, get, set }) {
        const input = this.make(kind ? 'textarea' : 'input', 'form-control form-control-sm');
        if(kind) input.rows = 3;
        else input.type = schema.type === 'int' ? 'number' : 'text';
        ['min', 'max'].forEach((key) => { if(schema.type === 'int' && schema[key] !== undefined) input[key] = schema[key]; });
        const note = this.make('span', '');
        const box = this.makeLabelled(label, input, help, note);
        const showNote = () => { note.textContent = /^lang:/.test(input.value) ? ` ${this.text.lang_help}` : ''; };
        input.addEventListener('input', () => {
            showNote();
            // 비운 칸은 적지 않은 것으로. 필수 칸은 빈 글자를 남긴다(키가 없으면 저장되지 않는다)
            if(input.value === '' && !(schema.required && schema.type !== 'int')) {
                // 숫자가 아닌 글자를 치는 중이면 브라우저가 '' 을 준다
                if(!input.validity.badInput) set(undefined);
            }else set(schema.type === 'int' ? Number(input.value) : input.value);
        });
        return this.addField(name, box, () => {
            input.value = get() ?? '';
            showNote();
        });
    }

    /** options() 는 [값, 이름] 의 목록. 구역의 이름은 고치는 동안 바뀐다 */
    makeSelect(name, { label, help, options, get, set }) {
        const input = this.make('select', 'form-select form-select-sm');
        let shown = '';
        input.addEventListener('change', () => set(input.value));
        return this.addField(name, this.makeLabelled(label, input, help), () => {
            const list = options();
            if(shown !== JSON.stringify(list)) input.replaceChildren(...list.map(([value, text]) => new Option(text, value)));
            shown = JSON.stringify(list);
            input.value = get() ?? '';
        });
    }

    /** 고를 것이 적으면 한눈에 보이는 버튼 묶음. 라디오라서 화살표로 고른다 */
    makeChoices(name, { label, help, options, get, set }) {
        const box = this.makeGroup(label, help);
        const list = this.make('div', 'editor-choices');
        const group = this.makeId();
        const inputs = options().map(([value, text]) => {
            const input = this.make('input', 'btn-check');
            const button = this.make('label', 'btn btn-sm btn-outline-secondary', text);
            Object.assign(input, { type: 'radio', name: group, value });
            input.id = button.htmlFor = this.makeId();
            input.addEventListener('change', () => set(value));
            list.append(input, button);
            return input;
        });
        box.querySelector('legend').after(list);
        return this.addField(name, box, () => {
            const hasFocus = inputs.includes(document.activeElement);
            inputs.forEach((input) => { input.checked = input.value === get(); });
            // 되돌리면 초점도 고른 것으로. 고르지 않은 라디오에 남으면 Tab 의 차례가 어긋난다
            if(hasFocus) inputs.find((input) => input.checked)?.focus();
        });
    }

    makeReadonly(name, schema, { label, help, get }) {
        const box = this.makeGroup(label, [this.text.readonly, help].filter(Boolean).join(' '));
        const value = this.make('pre', '');
        box.querySelector('legend').after(value);
        return this.addField(name, box, () => { value.textContent = JSON.stringify(get(), null, 2) ?? ''; });
    }

    /* 요소 */

    make(tag, className, text = '') {
        const node = document.createElement(tag);
        if(className) node.className = className;
        if(text) node.textContent = text;
        return node;
    }

    makeId() {
        EditorPanel.count = (EditorPanel.count ?? 0) + 1;
        return `editor-field-${EditorPanel.count}`;
    }

    makeLabelled(label, input, help, ...notes) {
        const box = this.make('div', 'editor-field');
        const name = this.make('label', '', label);
        input.id = name.htmlFor = this.makeId();
        box.append(name, input, this.makeHelp(input, help, notes));
        return box;
    }

    makeHelp(input, help, notes = []) {
        const node = this.make('div', 'form-text', help);
        node.append(...notes);
        node.id = `${input.id}-help`;
        input.setAttribute('aria-describedby', node.id);
        return node;
    }

    makeGroup(label, help) {
        const box = this.make('fieldset', 'editor-field');
        box.append(this.make('legend', '', label));
        box.id = this.makeId();
        box.append(this.makeHelp(box, help));
        return box;
    }

    /** 이름이 붙은 확인 칸 하나를 box 의 설명 앞에 넣는다 */
    makeCheck(box, type, label, help = '') {
        const wrap = this.make('div', 'form-check');
        const input = this.make('input', 'form-check-input');
        const name = this.make('label', 'form-check-label', label);
        input.type = type;
        input.id = name.htmlFor = this.makeId();
        wrap.append(input, name);
        box.insertBefore(wrap, box.querySelector('.form-text'));
        if(help) box.append(this.makeHelp(input, help));
        return input;
    }

    addField(name, box, refresh) {
        const error = this.make('div', '');
        error.dataset.errorText = '';
        error.id = this.makeId();
        box.append(error);
        const field = { name, box, refresh, error, isRevealed: false };
        this.fields.push(field);
        return field;
    }

    /** run 이 만든 칸을 패널의 칸으로 두지 않고 돌려준다 (다른 칸 안의 칸) */
    collect(run) {
        const { fields } = this;
        this.fields = [];
        try {
            run();
            return this.fields;
        } finally {
            this.fields = fields;
        }
    }

    /* 값과 오류 */

    /** 초안의 값을 칸에 넣는다. 초점이 있는 칸은 건드리지 않는다(isForced 면 넣는다) */
    refresh(isForced = false) {
        if(this.selection) this.title.textContent = this.getName(this.selection);
        this.fields.forEach((field) => this.refreshField(field, isForced));
        Object.values(this.lists).forEach((list) => list.follow());
        this.hideEmptyParts();
    }

    refreshField(field, isForced) {
        const hasFocus = field.box.contains(document.activeElement);
        if(isForced || !hasFocus || field.isComposite) field.refresh(isForced);
        // 조건이 맞지 않는 칸은 숨기기만 한다. 값은 남고, 초점이 있으면 떠난 뒤에 숨는다
        field.box.hidden = !(hasFocus || field.isRevealed || (field.isShown?.() ?? true));
    }

    hideEmptyParts() {
        this.parts.forEach((part) => { part.hidden = !part.querySelector(':scope > .editor-field:not([hidden])'); });
    }

    /** 고른 것의 오류만. 칸을 찾지 못한 것은 위 알림이 보여 준다 */
    showErrors(problems) {
        const { type, id } = this.selection;
        const mine = problems.filter((problem) => problem.kind === type && problem.id === id);
        this.fields.forEach((field) => {
            const own = mine.filter((item) => item.prop === field.name);
            // 숨기거나 접은 칸이 저장을 막으면 보인다. 고친 뒤에도 다른 것을 고를 때까지 그대로 둔다
            if(own.length && !field.hasError) this.reveal(field);
            field.hasError = own.length > 0;
            if(field.showErrors) field.showErrors(own);
            else this.setError(field, own[0]);
        });
    }

    /** 칸 하나의 오류. 없으면 지운다 */
    setError(field, problem) {
        const { box, error } = field;
        error.textContent = problem ? this.explain(problem, field) : '';
        const input = field.target ?? box.querySelector('input, select, textarea');
        if(!input) return;
        input.classList.toggle('is-invalid', Boolean(problem));
        input.toggleAttribute('aria-invalid', Boolean(problem));
        if(problem) input.setAttribute('aria-invalid', 'true');
        const described = (input.getAttribute('aria-describedby') ?? '').split(' ').filter((item) => item && item !== error.id);
        input.setAttribute('aria-describedby', [...described, ...(problem ? [error.id] : [])].join(' '));
    }

    reveal(field) {
        field.isRevealed = true;
        field.box.hidden = false;
        this.hideEmptyParts();
        const part = field.box.closest('details');
        if(part) part.open = true;
    }

    explain({ code, message }, { schema = {}, errorText }) {
        if(code === 'number') return this.text.error_number;
        if(code === 'range') return this.fill('error_range', schema);
        if(schema.url_ref) return this.text[schema.url_ref === 'image' ? 'error_image' : 'error_link'];
        if(errorText) return errorText;
        // 검사기의 문구(영어)는 개발자에게 전할 수 있게 함께 보인다
        return `${this.text.error_value} (${message})`;
    }

    /** 저장은 됐지만 확인할 것 한 줄 */
    explainWarning({ path, message }) {
        return `${path}: ${message}`;
    }

    /** path 는 칸 안의 칸까지('items[2].title') */
    focus(prop = null, path = '') {
        const field = this.fields.find(({ name }) => name === prop);
        if(field) this.reveal(field);
        const target = field ?? this.fields.find((item) => !item.box.hidden);
        if(target) this.focusField(target, path);
        else this.title.focus();
    }

    focusField(field, path = '') {
        const { box } = field;
        if(field.focus) field.focus(path);
        // 고를 수 있는 것들 가운데는 고른 것으로 간다
        else (box.querySelector('[type="radio"]:checked') ?? box.querySelector('input, select, textarea') ?? this.title).focus();
    }
}

/** 편집 화면을 시작한다. 이 파일은 편집 화면에만 실린다 (controllers/admin/PageEditor.php) */
function startPageEditor() {
    const info = common.EDITOR;
    // 사이트 공통 모양의 편집(EditorSite.js)과 고객사 단계(EditorPublish.js)는 이 부분들과 문구 몇(LOCALE.editor 의 묶음 이름 texts)을 바꾼다
    const { Draft, Tree, Preview, Panel, Drag, makeActions, texts } = { Draft: EditorDraft, Tree: EditorTree, Preview: EditorPreview, Panel: EditorPanel, Drag: EditorDrag, makeActions: () => ({}), ...common.EDITOR_PARTS };
    const text = { ...common.LOCALE.editor, ...common.LOCALE.editor[texts] };
    const root = document.getElementById('page-editor');
    const get = (id) => document.getElementById(`editor-${id}`);
    // 읽기 전에 넣은 블록은 저장할 곳이 없다
    const body = root.querySelector('.editor-body');
    body.inert = true;
    const button = (name) => root.querySelector(`[data-editor="${name}"]`);
    const fill = (key, values) => text[key].replace(/\{(\w+)\}/g, (all, name) => values[name] ?? all);

    /* 서버 */

    /** body 는 PUT·POST 면 JSON 본문, 나머지는 주소에 붙는다 */
    async function request(method, body = null, api = info.api) {
        const isJson = ['PUT', 'POST'].includes(method);
        const url = new URL(api, location.href);
        url.search = new URLSearchParams({ class: info.class, method: info.method, ...(!isJson && body) });
        const response = await fetch(url, {
            method,
            headers: { 'X-Requested-With': 'XMLHttpRequest', ...getApiAuthHeaders(), ...(isJson && { 'Content-Type': 'application/json' }) },
            body: isJson ? JSON.stringify(body) : undefined,
            cache: 'no-store',
            // 답이 오지 않는 저장을 끝없이 기다리지 않는다
            signal: AbortSignal.timeout(20000),
        });
        // 프록시의 오류 화면처럼 JSON 이 아닌 답은 status 로만 본다
        const json = await response.json().catch(() => ({}));
        return { status: response.status, data: json.data?.[0], errors: json.errors ?? [] };
    }

    /* 알림 */

    /** 화면 낭독기가 읽는다. 보이는 곳에도 필요하면 isShown */
    function announce(message, isShown = false) {
        const live = get('live');
        // 같은 문구가 이어져도 다시 읽게
        live.textContent = '';
        setTimeout(() => { live.textContent = message; }, 50);
        if(isShown) showNotice('limit', message, []);
    }

    let noticeKey = '';

    /** 위 막대 아래의 알림. 같은 알림을 다시 그리면 누르려던 버튼에서 초점이 사라진다 */
    function showNotice(key, message, actions, level = 'warning', items = []) {
        const nextKey = message ? JSON.stringify([key, message, items]) : '';
        if(noticeKey === nextKey) return;
        noticeKey = nextKey;
        const box = get('notice');
        const hadFocus = box.contains(document.activeElement);
        box.replaceChildren();
        if(message) {
            const line = document.createElement('div');
            line.dataset.level = level;
            const p = document.createElement('p');
            p.textContent = message;
            line.append(p, ...actions.map(([name, run]) => makeButton(name, run, 'btn-outline-dark')));
            if(items.length) {
                const list = document.createElement('ul');
                list.append(...items.map((item) => Object.assign(document.createElement('li'), { textContent: item })));
                line.append(list);
            }
            box.append(line);
        }
        if(hadFocus) get('panel-title').focus();
    }

    function makeButton(name, run, className) {
        const node = document.createElement('button');
        node.type = 'button';
        node.className = `btn btn-sm ${className}`;
        node.textContent = text[name];
        node.addEventListener('click', run);
        return node;
    }

    /** 물어보기. Esc 와 취소는 아무것도 하지 않는다. 닫으면 초점은 브라우저가 누른 버튼으로 돌려준다. nodes 는 설명 아래에 넣을 것 */
    function ask(name, actions, { isClose = name.startsWith('apply'), nodes = [], values = {} } = {}) {
        const dialog = get('dialog');
        get('dialog-title').textContent = text[`${name}_title`];
        get('dialog-body').textContent = fill(`${name}_body`, { ...info, draft_id: draft.info.draft_id, ...values });
        get('dialog-body').append(...nodes);
        get('dialog-buttons').replaceChildren(
            makeButton(isClose ? 'close' : 'cancel', () => dialog.close(), 'btn-outline-secondary'),
            ...actions.map(([label, run, className, isKept]) => makeButton(label, () => {
                if(!isKept) dialog.close();
                run();
            }, className)),
        );
        if(!dialog.open) dialog.showModal();
    }

    /* 부분들 */

    const draft = new Draft({ request, blocks: info.blocks, onEvent: (name, ...values) => handlers[name](...values) });
    const images = new EditorImage({ info, text, announce, root });
    const preview = new Preview({ frame: get('frame'), note: get('preview-note'), info, text, onPick: (selection) => pick(selection), onReload: () => preview.show(draft.info.draft_id), onDraw: () => drag?.watchPreview() });
    const tree = new Tree({
        root: get('tree'), tools: root, adder: get('add'), draft, text, announce, resources: info.choices?.resources,
        onSelect: (selection) => {
            tree.render(draft.problem?.fields);
            panel.show(selection);
            panel.showErrors(draft.problem?.fields ?? []);
            preview.select(selection);
        },
        onEnter: () => {
            showPane('panel');
            panel.focus();
        },
    });
    const panel = new Panel({ root: get('panel'), title: get('panel-title'), draft, fields: info.fields, text, announce, choices: { ...info.choices, site: info.site }, getName: (selection) => tree.getName(selection), images });

    const drag = Drag && new Drag({ root, tree, preview, draft });

    /** 미리보기에서 누름. 초점을 구조로 옮겨 단축키가 이어지게 한다 */
    function pick(selection) {
        // 아직 저장되지 않은 지우기 뒤에는 미리보기에만 남은 블록이 있다
        if(tree.has(selection)) tree.select(selection, true);
    }

    const handlers = {
        open() {
            body.inert = draft.isLocked;
            drag?.cancel();
            images.cancel();
            tree.select({ type: 'screen', id: '' });
            preview.show(draft.info.draft_id);
        },
        change() {
            const { type, id } = tree.selection;
            tree.render();
            // 고른 것이 그대로면 칸을 새로 만들지 않는다. 치던 칸이 사라진다
            if(tree.selection.type !== type || tree.selection.id !== id) tree.select(tree.selection);
            else panel.refresh();
            drag?.check();
        },
        saved(before, after) {
            panel.refresh();
            preview.update(draft.info.draft_id, before, after);
        },
        state: showState,
    };

    /* 저장 상태 */

    // JSON 은 개발자가 파일에 적용할 때 쓴다. 고객사 단계에는 받는 버튼이 없다
    const canDownload = button('download') !== null;
    const retry = ['save_again', () => draft.save()];
    const download = ['download', downloadJson];
    const reload = ['reload', () => ask('reload', [...(canDownload ? [['download', downloadJson, 'btn-outline-primary', true]] : []), ['reload', openDraft, 'btn-danger']])];

    function showState() {
        const { state, problem } = draft;
        const fields = problem?.fields ?? [];
        const status = get('status');
        // 여러 번 이어지는 저장 전·저장 중은 화면 낭독기가 매번 읽지 않게 한다
        const label = fill(`status_${state}`, { time: (draft.info.saved_dt ?? '').slice(11, 16) });
        status.setAttribute('aria-live', ['waiting', 'saving'].includes(state) ? 'off' : 'polite');
        if(status.textContent !== label) status.textContent = label;
        status.dataset.state = state;
        button('undo').setAttribute('aria-disabled', !draft.undoList.length);
        button('redo').setAttribute('aria-disabled', !draft.redoList.length);
        button('discard').setAttribute('aria-disabled', draft.info.draft_id === null && !draft.hasUnsaved);
        tree.render(fields);
        panel.showErrors(fields);

        if(problem) {
            const actions = {
                conflict: [download, reload], file_changed: [download, reload], refused: [download, reload],
                too_large: [retry], offline: [retry], server: [retry],
                invalid: fields.length ? [['go_to_field', () => goToField(fields[0])]] : [],
                denied: [['sign_in', () => window.open(info.site + '/admin', '_blank', 'noopener')], retry, download],
                published: [reload], other_stage: [['discard', run.discard]],
            }[problem.type].filter((action) => action !== download || canDownload);
            showNotice(problem.type, text[`error_${problem.type}`], actions, 'error', fields.filter((field) => field.kind === 'screen' && field.prop === '').map((field) => field.message));
        }else if(draft.info.draft_id !== null && draft.info.file_hash !== draft.info.base_hash) {
            const isApplied = draft.info.is_applied;
            showNotice(isApplied ? 'applied' : 'file', isApplied ? text.applied_note : text.file_changed_note, []);
        }else if(draft.info.drift?.length) {
            showNotice('drift', fill('drift_note', { n: draft.info.drift.length }), [['drift_open', run.drift]]);
        }else if(draft.info.warnings.length) {
            showNotice('warnings', fill('warnings', { n: draft.info.warnings.length }), [], 'warning', draft.info.warnings.map((warning) => panel.explainWarning(warning)));
        }else{
            showNotice('', '', []);
        }
    }

    function goToField({ kind, id, prop, path }) {
        const selection = { type: kind, id: kind === 'screen' ? '' : id };
        if(!tree.has(selection)) return;
        tree.select(selection);
        showPane('panel');
        panel.focus(prop, path);
    }

    /* 위 막대 */

    async function openDraft() {
        const reason = await draft.open();
        if(reason) showNotice(reason, text[`open_${reason}`], [['reload', openDraft]], 'error');
        return !reason;
    }

    function downloadJson() {
        const url = URL.createObjectURL(new Blob([draft.toJson(info)], { type: 'application/json' }));
        const link = document.createElement('a');
        link.href = url;
        link.download = draft.getFileName(info);
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    async function discardDraft() {
        const reason = await draft.discard();
        if(reason && reason !== 'conflict') showNotice('discard', text.discard_failed, [], 'error');
    }

    /** 되돌린 값을 칸에 바로 보인다. 다시 나타난 것이 있으면 그것을 고른다 */
    function step(name) {
        const before = new Set(tree.items.map(({ type, id }) => type + id));
        const isDone = draft[name]();
        announce(isDone ? text[name === 'undo' ? 'live_undone' : 'live_redone'] : text.live_nothing);
        if(!isDone) return;
        const { type, id } = tree.items.find((item) => !before.has(item.type + item.id)) ?? tree.selection;
        // 고른 것이 그대로면 칸을 새로 만들지 않는다. 단축키를 누른 칸에서 초점이 사라진다
        if(type === tree.selection.type && id === tree.selection.id) panel.refresh(true);
        else tree.select({ type, id });
    }

    function showPane(name) {
        root.dataset.pane = name;
        root.querySelectorAll('[data-pane-button]').forEach((node) => {
            const isOn = node.dataset.paneButton === name;
            node.classList.toggle('active', isOn);
            node.setAttribute('aria-pressed', isOn);
        });
        preview.resize();
        preview.mark(true);
    }

    const run = {
        undo: () => step('undo'),
        redo: () => step('redo'),
        download: downloadJson,
        discard: () => ask('discard', [['discard', discardDraft, 'btn-danger']]),
        // 명령은 저장된 초안을 읽는다. 파일을 쓰는 것은 명령뿐이고 여기서는 보여 주기만 한다
        apply: () => (draft.info.draft_id === null ? ask('apply_none', []) : ask('apply', [['download', downloadJson, 'btn-primary', true]])),
        ...makeActions({ draft, info, text, fill, get, ask, request, showNotice, makeButton, goToField, getName: (selection) => tree.getName(selection) }),
    };
    // 단계마다 있는 버튼이 다르다
    Object.entries(run).filter(([name]) => button(name)).forEach(([name, action]) => button(name).addEventListener('click', () => {
        if(draft.isOpen && button(name).getAttribute('aria-disabled') !== 'true') action();
    }));
    root.querySelectorAll('[data-pane-button]').forEach((node) => node.addEventListener('click', () => showPane(node.dataset.paneButton)));
    root.querySelectorAll('[data-device]').forEach((node) => node.addEventListener('click', () => {
        root.querySelectorAll('[data-device]').forEach((item) => {
            item.classList.toggle('active', item === node);
            item.setAttribute('aria-pressed', item === node);
        });
        preview.setWidth(Number(node.dataset.device));
    }));

    document.addEventListener('keydown', (event) => {
        // 한글을 조합하는 중의 Esc 는 조합을 끝내는 것이다
        if(!draft.isOpen || get('dialog').open || event.isComposing) return;
        const isTyping = event.target.matches('textarea, [contenteditable="true"], input:not([type="checkbox"], [type="radio"])');
        if(event.key === 'Escape' && get('panel').contains(event.target)) {
            showPane('tree');
            tree.focus();
            return;
        }
        // 글자를 치는 칸의 되돌리기는 브라우저와 quill 이 한다
        if(isTyping || event.altKey || !(event.ctrlKey || event.metaKey)) return;
        const name = { z: event.shiftKey ? 'redo' : 'undo', y: 'redo' }[event.key.toLowerCase()];
        if(!name) return;
        event.preventDefault();
        step(name);
    });
    window.addEventListener('online', () => { if(draft.problem?.type === 'offline') draft.save(); });
    window.addEventListener('beforeunload', (event) => {
        if(!draft.hasUnsaved && !images.job) return;
        event.preventDefault();
        // Safari
        event.returnValue = true;
    });

    get('status').textContent = text.status_loading;
    // 좁은 창에서는 PC 화면의 글자가 읽히지 않게 작다
    if(window.innerWidth < 992) root.querySelector('[data-device="375"]').click();
    openDraft();
    return { draft, tree, preview, panel, images, drag };
}

document.addEventListener('DOMContentLoaded', startPageEditor);
