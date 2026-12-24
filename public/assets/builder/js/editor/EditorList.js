/**
 * 항목 목록의 입력(카드): 접히는 항목, 추가·복제·옮기기·지우기 (docs/builder/v6-visual-builder.md 3-7).
 * 항목 안의 칸은 정의의 items schema 로 EditorPanel.makeField() 가 만든다. 값은 언제나 목록 통째로 넣는다.
 * 항목에는 id 가 없다. 되돌리기 뒤에는 값이 같은 항목을 찾아 펴 둔 것과 초점을 잇는다 (match)
 * 줄마다 편집 화면 안에서만 쓰는 이름(id)이 있다. 올리는 동안 카드를 옮기거나 다른 블록에 다녀와도 이미지가 그 카드에 들어간다 (getImage)
 */
class EditorList {
    static make(panel, name, schema, option) {
        return new EditorList(panel, name, schema, option).field;
    }

    constructor(panel, name, schema, option) {
        Object.assign(this, { panel, name, props: schema.items.props, option });
        // {id, node, toggle, tools, body, fields, text 마지막으로 본 값, isOpen}
        this.rows = (panel.lists[option.key]?.rows ?? []).map(({ text, id }) => this.makeRow(text, id));
        panel.lists[option.key] = this;
        this.shownErrors = '';

        const box = panel.makeGroup(option.label, option.help);
        this.root = panel.make('ol', 'editor-items');
        this.adder = this.makeButton(panel.fill('item_add', { name: this.itemName }), '', () => this.add());
        this.adder.className = 'btn btn-sm btn-outline-primary';
        const legend = box.querySelector('legend');
        legend.after(this.adder);
        legend.after(this.root);
        this.field = Object.assign(panel.addField(name, box, (isForced) => this.refresh(isForced)), {
            isComposite: true,
            target: box,
            showErrors: (problems) => this.showErrors(problems),
            focus: (path) => this.focus(path),
        });
    }

    get itemName() {
        return this.option.item?.name ?? this.panel.text.item;
    }

    /** PHP 의 빈 객체는 [] 로 온다 */
    get items() {
        const list = this.option.get();
        return Array.isArray(list) ? list.map((item) => (item && typeof item === 'object' && !Array.isArray(item) ? { ...item } : {})) : [];
    }

    /** '카드 2: 제목'. 이름은 항목의 첫 글이다 */
    getName(index) {
        const item = this.items[index] ?? {};
        const text = Object.keys(this.props).filter((name) => this.props[name].type === 'lang').map((name) => item[name]).find((value) => typeof value === 'string' && value.trim() !== '');
        return this.panel.fill('item_name', { name: this.itemName, n: index + 1, text: (text ?? this.panel.text.untitled).slice(0, 40) });
    }

    /* 그리기 */

    makeButton(label, icon, run) {
        const button = this.panel.make('button', 'btn btn-sm btn-text-secondary', icon ? '' : label);
        button.type = 'button';
        if(icon) {
            const image = this.panel.make('i', icon);
            image.setAttribute('aria-hidden', 'true');
            button.append(image);
        }
        button.addEventListener('click', run);
        return button;
    }

    makeRow(text, id = this.panel.makeId()) {
        const { panel } = this;
        const row = { id, text, fields: [], isOpen: false };
        row.node = panel.make('li', 'editor-item');
        row.toggle = this.makeButton('', '', () => this.open(row, !row.isOpen));
        row.toggle.className = 'editor-item-toggle';
        row.body = panel.make('div', 'editor-item-body');
        row.body.id = panel.makeId();
        row.toggle.setAttribute('aria-controls', row.body.id);
        row.tools = {
            up: this.makeButton('', 'ri-arrow-up-line', () => this.move(row, -1)),
            down: this.makeButton('', 'ri-arrow-down-line', () => this.move(row, 1)),
            duplicate: this.makeButton('', 'ri-file-copy-line', () => this.duplicate(row)),
            remove: this.makeButton('', 'ri-delete-bin-line', () => this.remove(row)),
        };
        const head = panel.make('div', 'editor-item-head');
        head.append(row.toggle, ...Object.values(row.tools));
        row.node.append(head, row.body);
        this.open(row, false);
        return row;
    }

    /** 칸은 처음 펼 때 만든다 */
    open(row, isOpen) {
        row.isOpen = isOpen;
        row.toggle.setAttribute('aria-expanded', isOpen);
        row.body.hidden = !isOpen;
        if(!isOpen || row.fields.length) return;
        row.fields = this.panel.collect(() => Object.keys(this.props).map((name) => this.makeField(row, name)));
        row.body.append(...row.fields.map(({ box }) => box));
        row.fields.forEach((field) => this.panel.refreshField(field, true));
    }

    makeField(row, name) {
        const { labels = {}, controls = {} } = this.option.item ?? {};
        const { label, help, options, error } = labels[name] ?? {};
        const get = (key) => this.items[this.rows.indexOf(row)]?.[key];
        const other = controls.show_if?.[name];
        return this.panel.makeField(name, this.props[name], {
            label,
            help,
            error,
            names: options,
            input: controls.inputs?.[name],
            get: () => get(name),
            set: (value) => this.setValue(row, name, value),
            isShown: () => other === undefined || EditorPanel.isFilled(get(other)),
            ...(this.props[name].url_ref === 'image' && this.getImage(row, name)),
        });
    }

    /** 이미지 칸이 읽고 쓸 카드. 이 목록을 떠났으면 새로 만든 목록에서 같은 이름의 줄을 찾는다. 지워졌으면 undefined */
    getImage({ id }, name) {
        const find = () => {
            const list = this.panel.lists[this.option.key];
            const row = list.rows.find((item) => item.id === id);
            return { list, row, item: list.items[list.rows.indexOf(row)] };
        };
        return {
            get: () => find().item?.[name],
            image: {
                key: `${this.option.key}.${id}.${name}`,
                read: () => find().item,
                write: (values) => {
                    const { list, row } = find();
                    list.setValues(row, values);
                },
                props: this.props,
                focusAlt: () => {
                    const { list, row } = find();
                    list.panel.focusField(row.fields.find((field) => field.name === 'alt'));
                },
            },
        };
    }

    /** 화면에 없는 동안(다른 블록을 골랐을 때) 되돌리기로 바뀐 항목을 좇는다. 블록이 지워졌으면 되살릴 때까지 그대로 둔다 */
    follow() {
        if(!this.root.isConnected && Array.isArray(this.option.get())) this.match(this.items.map((item) => EditorDraft.text(item)));
    }

    /** 초안의 값에 맞춘다. 초점이 있는 칸의 글자는 isForced 일 때만 다시 쓴다 */
    refresh(isForced = false) {
        const { items } = this;
        this.match(items.map((item) => EditorDraft.text(item)));
        this.rows.forEach((row, index) => {
            const name = this.getName(index);
            row.toggle.textContent = name;
            Object.entries(row.tools).forEach(([key, button]) => {
                button.title = this.panel.text[key];
                button.setAttribute('aria-label', `${name} ${this.panel.text[key]}`);
            });
            // disabled 로 막으면 누르던 버튼에서 초점이 사라진다
            row.tools.up.setAttribute('aria-disabled', index === 0);
            row.tools.down.setAttribute('aria-disabled', index === items.length - 1);
            row.fields.forEach((field) => this.panel.refreshField(field, isForced));
        });
    }

    /** 값의 목록에 줄을 맞춘다: 같은 자리의 같은 값 → 자리가 바뀐 같은 값 → 고친 값 → 새 줄 */
    match(texts) {
        const rest = [...this.rows];
        const take = (find) => {
            const index = rest.findIndex(find);
            return index < 0 ? undefined : rest.splice(index, 1)[0];
        };
        const rows = texts.map((text, index) => (this.rows[index]?.text === text ? take((row) => row === this.rows[index]) : undefined));
        texts.forEach((text, index) => { rows[index] ??= take((row) => row.text === text); });
        texts.forEach((text, index) => { rows[index] ??= take(() => true) ?? this.makeRow(text); });
        rows.forEach((row, index) => { row.text = texts[index]; });

        const active = document.activeElement;
        const place = this.rows.findIndex((row) => row.node.contains(active));
        this.rows = rows;
        if(rows.length === this.root.childElementCount && rows.every((row, index) => row.node === this.root.children[index])) return;
        // 요소를 옮기면 초점이 사라진다
        this.root.replaceChildren(...rows.map(({ node }) => node));
        if(place < 0) return;
        if(rows.some(({ node }) => node.contains(active))) active.focus();
        else this.focusNear(place);
    }

    /** 지워진 자리의 항목, 없으면 그 앞, 하나도 없으면 추가 버튼 */
    focusNear(index) {
        (this.rows[Math.min(index, this.rows.length - 1)]?.toggle ?? this.adder).focus();
    }

    /* 고치기 */

    /** group 이 null 이면 이어서 한 일도 되돌리기 한 번씩이다 */
    change(items, group = null) {
        this.option.set(items, group);
        this.refresh();
    }

    setValue(row, name, value) {
        this.setValues(row, { [name]: value }, `${this.name}[${this.rows.indexOf(row)}].${name}`);
    }

    /** undefined 는 지운다 */
    setValues(row, values, group = null) {
        const { items } = this;
        const item = Object.assign(items[this.rows.indexOf(row)], values);
        Object.keys(values).filter((name) => values[name] === undefined).forEach((name) => delete item[name]);
        // 이미지가 있으면 설명(alt)은 빈 글자라도 적혀 있어야 저장된다. 빈 글자는 꾸밈 이미지라는 뜻이다
        const hasImage = Object.keys(this.props).some((key) => this.props[key].url_ref === 'image' && EditorPanel.isFilled(item[key]));
        if(this.props.alt && hasImage) item.alt ??= '';
        this.change(items, group);
    }

    /** 꼭 채울 칸만 빈 글자로 넣어 둔다 */
    add() {
        const required = Object.keys(this.props).filter((name) => this.props[name].required);
        this.change([...this.items, Object.fromEntries(required.map((name) => [name, '']))]);
        const row = this.rows.at(-1);
        this.open(row, true);
        this.panel.focusField(row.fields[0]);
        this.announce('live_added', this.rows.length - 1);
    }

    duplicate(row) {
        const { items } = this;
        const index = this.rows.indexOf(row);
        const name = this.getName(index);
        const copy = this.makeRow(EditorDraft.text(items[index]));
        this.rows.splice(index + 1, 0, copy);
        items.splice(index + 1, 0, items[index]);
        this.change(items);
        copy.toggle.focus();
        this.panel.announce(this.panel.fill('live_duplicated', { name }));
    }

    move(row, step) {
        const { items } = this;
        const from = this.rows.indexOf(row);
        const to = from + step;
        if(to < 0 || to >= items.length) {
            this.panel.announce(this.panel.text.live_edge);
            return;
        }
        // 줄을 먼저 옮겨야 값이 같은 항목끼리도 펴 둔 것이 따라간다
        [items, this.rows].forEach((list) => list.splice(to, 0, ...list.splice(from, 1)));
        this.change(items);
        this.announce('live_moved', to);
    }

    remove(row) {
        const { items } = this;
        const index = this.rows.indexOf(row);
        const name = this.getName(index);
        this.rows.splice(index, 1);
        items.splice(index, 1);
        this.change(items);
        this.focusNear(index);
        this.panel.announce(this.panel.fill('live_removed', { name }));
    }

    announce(key, index) {
        this.panel.announce(this.panel.fill(key, { name: this.getName(index), place: this.panel.fill('place_only', { n: index + 1 }) }));
    }

    /* 오류. 칸은 'items[2].title' 로 온다 */

    static readPath(path) {
        const [, index, name] = /^\w+\[(\d+)\](?:\.(\w+))?/.exec(path ?? '') ?? [];
        return { index: index === undefined ? -1 : Number(index), name };
    }

    showErrors(problems) {
        const list = problems.map((problem) => ({ problem, ...EditorList.readPath(problem.path) }));
        // 새로 생긴 오류의 항목만 편다. 사용자가 다시 접은 것을 거듭 펴지 않는다
        const shown = JSON.stringify(problems.map(({ path, message }) => [path, message]));
        const isNew = shown !== this.shownErrors;
        this.shownErrors = shown;
        this.rows.forEach((row, index) => {
            const mine = list.filter((item) => item.index === index);
            row.toggle.toggleAttribute('data-error', mine.length > 0);
            if(mine.length && isNew) this.open(row, true);
            row.fields.forEach((field) => this.panel.setError(field, mine.find(({ name }) => name === field.name)?.problem));
        });
        this.panel.setError(this.field, list.find(({ index, name }) => !this.rows[index] || !(name in this.props))?.problem);
    }

    focus(path) {
        const { index, name } = EditorList.readPath(path);
        const row = this.rows[index];
        if(!row) {
            (this.rows[0]?.toggle ?? this.adder).focus();
            return;
        }
        this.open(row, true);
        const field = row.fields.find((item) => item.name === name);
        if(field) this.panel.focusField(field);
        else row.toggle.focus();
    }
}
