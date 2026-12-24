/**
 * 블록의 내용을 직접 적을지, 공개 자료의 행을 보일지 (docs/builder/v6-visual-builder.md 3-7). items 와 resource 를 함께 받는 블록(카드 목록)에만 쓴다.
 * 고를 자료·항목·페이지는 서버가 준다(PageEditor::getPublicResources). 공개하지 않은 것은 이름도 오지 않는다.
 * 목록에 없는 값이 이미 적혀 있으면 지우지 않고 그대로 보인다
 */
class EditorData {
    /** 자료를 쓸 때만 적을 수 있는 칸 */
    static KEYS = ['bind', 'link', 'filter', 'limit', 'paging'];

    /** 칸의 schema 를 보고 맡을 입력. 맡지 않으면 undefined */
    static findMaker(schema) {
        const isColumn = ({ ref } = {}) => ref === 'public_field';
        const kind = schema.ref === 'url_name' ? 'Source' : isColumn(schema) ? 'Filter' : schema.structure && schema.pattern ? 'Screen' : Object.values(schema.props ?? {}).some(isColumn) ? 'Columns' : '';
        return kind ? (panel, name, prop, option) => new EditorData(panel, option)[`make${kind}`](name, prop, option) : undefined;
    }

    constructor(panel, { block }) {
        Object.assign(this, { panel, block, resources: panel.choices.resources });
    }

    get settings() {
        return this.block.get();
    }

    get resource() {
        return this.resources[this.settings.resource];
    }

    /** 목록에 없는 지금 값도 고른 것으로 보인다 */
    static withCurrent(options, value) {
        return value === undefined || options.some(([name]) => name === value) ? options : [...options, [value, value]];
    }

    static column(bind) {
        return typeof bind === 'object' ? bind?.field : bind;
    }

    /* 직접 적기 / 자료 */

    makeSource(name, schema, { label, help }) {
        const { panel } = this;
        const [choice, select] = panel.collect(() => {
            panel.makeChoices(name, {
                label: panel.text.source, help: panel.text.source_help,
                options: () => [['items', panel.text.source_items], ['resource', panel.text.source_resource]],
                get: () => (this.settings.resource === undefined ? 'items' : 'resource'),
                set: (value) => this.switchTo(value),
            });
            panel.makeSelect(name, {
                label, help,
                options: () => EditorData.withCurrent(Object.entries(this.resources).map(([key, { title }]) => [key, title]), this.settings.resource),
                get: () => this.settings.resource,
                set: (value) => this.setResource(value),
            });
        });
        const box = panel.make('div', 'editor-field');
        box.append(choice.box, select.box);
        return Object.assign(panel.addField(name, box, (isForced) => {
            panel.refreshField(choice, isForced);
            panel.refreshField(select, isForced);
            select.box.hidden = this.settings.resource === undefined;
        }), {
            isComposite: true,
            target: select.box.querySelector('select'),
            isShown: () => this.settings.resource !== undefined || Object.keys(this.resources).length > 0,
        });
    }

    /** 한 번에 바꾼다: 되돌리기 한 번이면 앞의 값이 모두 돌아온다. 다시 바꿔 오면 앞서 쓰던 값을 넣는다 */
    switchTo(source) {
        const { settings, block: { kept, sample } } = this;
        const isData = source === 'resource';
        const names = ['resource', ...EditorData.KEYS];
        const pick = (keys) => Object.fromEntries(keys.map((key) => [key, settings[key]]));
        kept[isData ? 'items' : 'resource'] = pick(isData ? ['items'] : names);
        const [first] = Object.keys(this.resources);
        const values = kept[source] ?? (isData ? { resource: first, bind: this.guess(first) } : { items: sample?.items ?? [] });
        this.block.set({ ...Object.fromEntries([...names, 'items'].map((key) => [key, undefined])), ...values });
    }

    /** 제목은 꼭 있어야 저장된다. 번호가 아닌 첫 항목을 넣어 두고 고치게 한다 */
    guess(resource) {
        const { fields, key } = this.resources[resource];
        const names = fields.map(({ name }) => name);
        return { title: names.find((name) => /title|subject|name/.test(name)) ?? names.find((name) => name !== key) ?? names[0] };
    }

    /** 다른 자료에도 있는 항목만 남긴다. 열 페이지와 거르는 항목은 자료마다 다르다 */
    setResource(resource) {
        const names = this.resources[resource].fields.map(({ name }) => name);
        const kept = Object.entries(this.settings.bind ?? {}).filter(([slot, bind]) => slot !== 'key' && names.includes(EditorData.column(bind)));
        this.block.set({ resource, bind: { ...this.guess(resource), ...Object.fromEntries(kept) }, link: undefined, filter: undefined });
    }

    /* 자료의 항목과 페이지 */

    get columns() {
        return (this.resource?.fields ?? []).map(({ name, label }) => [name, label]);
    }

    makeColumns(name, { props }, { label, help, item, get, set }) {
        const { panel } = this;
        const labels = item?.labels ?? {};
        const box = panel.makeGroup(label, help);
        const read = () => ({ ...get() });
        // 번호(key)는 열 페이지를 고를 때 함께 적는다
        const slots = panel.collect(() => Object.keys(props).filter((slot) => slot !== 'key').forEach((slot) => {
            const { required } = props[slot];
            const field = panel.makeSelect(slot, {
                label: `${labels[slot]?.label ?? slot}${required ? ` (${panel.text.required})` : ''}`, help: labels[slot]?.help,
                options: () => EditorData.withCurrent([...(required ? [] : [['', panel.text.empty_option]]), ...this.columns], EditorData.column(read()[slot])),
                get: () => EditorData.column(read()[slot]),
                set: (value) => {
                    const bind = read();
                    if(value) bind[slot] = value;
                    else delete bind[slot];
                    // 이미지가 없으면 이미지 설명도 쓸 곳이 없다
                    if(!bind.image) delete bind.alt;
                    set(bind, null);
                },
            });
            if(slot === 'alt') field.isShown = () => EditorPanel.isFilled(read().image);
        }));
        const legend = box.querySelector('legend');
        [...slots].reverse().forEach((slot) => legend.after(slot.box));
        return Object.assign(panel.addField(name, box, (isForced) => slots.forEach((slot) => panel.refreshField(slot, isForced))), { isComposite: true, target: box });
    }

    /** 카드를 눌렀을 때 열 페이지. 그 자료의 한 건을 보이는 페이지만 고를 수 있고, 번호 항목을 함께 적는다 */
    makeScreen(name, schema, { label, help, get }) {
        const links = () => (this.resource?.key ? this.resource.links : []).map(({ path, title }) => [path, `${title} (${path})`]);
        const field = this.panel.makeSelect(name, {
            label, help, get,
            options: () => EditorData.withCurrent([['', this.panel.text.empty_option], ...links()], get()),
            set: (value) => {
                const { key, ...bind } = this.settings.bind ?? {};
                this.block.set({ link: value || undefined, bind: value ? { ...bind, key: key ?? this.resource.key } : bind });
            },
        });
        return Object.assign(field, { isShown: () => get() !== undefined || links().length > 0 });
    }

    /** 주소에 번호가 없는 페이지에 적으면 페이지가 열리지 않는다. 이미 적힌 것만 고친다 */
    makeFilter(name, schema, { label, help, get, set }) {
        const field = this.panel.makeSelect(name, {
            label, help, get,
            options: () => EditorData.withCurrent([['', this.panel.text.empty_option], ...this.columns], get()),
            set: (value) => set(value || undefined, null),
        });
        return Object.assign(field, { isShown: () => get() !== undefined });
    }
}
