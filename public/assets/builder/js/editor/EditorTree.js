/**
 * 구조: 페이지 정보, 구역, 블록의 한 줄 목록 (docs/builder/v6-visual-builder.md 2-3). 고르기·옮기기·넣기·지우기는 모두 여기를 지난다.
 * 키보드: ↑ ↓ Home End 고르기, Alt+↑ ↓ 옮기기, Delete 지우기, Enter 속성으로
 * 고른 것 selection 은 {type: 'screen'|'section'|'widget', id}
 */
class EditorTree {
    constructor({ root, tools, adder, draft, text, announce, resources = {}, onSelect, onEnter }) {
        Object.assign(this, { root, draft, text, announce, resources, onSelect, onEnter });
        this.selection = { type: 'screen', id: '' };

        root.addEventListener('click', (event) => {
            const item = event.target.closest('[role="treeitem"]');
            if(item) this.select(this.read(item), true);
        });
        root.addEventListener('keydown', (event) => this.pressKey(event));
        this.addTools(tools, adder);
    }

    /** 옮기기·지우기 버튼과 넣을 블록 */
    addTools(tools, adder) {
        const { draft, text } = this;
        this.tools = Object.fromEntries(['up', 'down', 'duplicate', 'remove'].map((name) => [name, tools.querySelector(`[data-editor="${name}"]`)]));
        // 버튼으로 옮기면 초점은 버튼에 남아 이어서 누를 수 있다
        this.tools.up.addEventListener('click', () => this.move(-1));
        this.tools.down.addEventListener('click', () => this.move(1));
        this.tools.duplicate.addEventListener('click', () => this.duplicate());
        this.tools.remove.addEventListener('click', () => this.remove());

        // 처음 값(sample)이 있는 블록만 넣을 수 있다
        const blocks = Object.entries(draft.blocks).filter(([, block]) => block.sample).map(([name, { title, description }]) => [name, title, description]);
        adder.append(...[...blocks, ['section', text.add_section, text.add_section_help]].map(([name, title, description]) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-sm btn-outline-primary';
            // 끌어서도 넣는다 (EditorDrag)
            button.dataset.add = name;
            button.append(...Object.entries({ strong: title, small: description }).map(([tag, textContent]) => Object.assign(document.createElement(tag), { textContent })));
            button.addEventListener('click', () => this.add(name));
            return button;
        }));
    }

    /* 이름 */

    fill(key, values) {
        return this.text[key].replace(/\{(\w+)\}/g, (all, name) => values[name] ?? all);
    }

    blockTitle(component) {
        return this.draft.blocks[component]?.title ?? component;
    }

    /** 블록에 적힌 글의 앞부분. 글 없이 등록된 자료를 잇는 블록은 그 자료의 이름. HTML 은 글자만 꺼낸다(DOMParser 는 스크립트를 돌리지 않는다) */
    getText({ settings }) {
        const { title, text, alt, label, html, items, resource } = settings ?? {};
        const plain = [title, text, alt, label, items?.[0]?.title].find((value) => typeof value === 'string' && value.trim() !== '')
            ?? (typeof html === 'string' ? new DOMParser().parseFromString(html, 'text/html').body.textContent : this.resources[resource]?.title ?? '');
        return plain.replace(/\s+/g, ' ').trim().slice(0, 40);
    }

    /** 목록에 보일 이름. 구역은 이름을 저장하지 않으므로 차례와 처음 나오는 글로 부른다 */
    getName({ type, id }) {
        if(type === 'screen') return this.text.screen;
        if(type === 'section') {
            const name = this.draft.widgetsIn(id).map((widget) => this.getText(widget)).find(Boolean);
            return name ? this.fill('section_named', { n: this.getNumber(id), name: name.slice(0, 20) }) : this.fill('section', { n: this.getNumber(id) });
        }
        const widget = this.draft.widget(id);
        return `${this.blockTitle(widget.component)}: ${this.getText(widget) || this.text.untitled}`;
    }

    /** 새로 넣을 것의 이름 */
    getNewName(name) {
        return name === 'section' ? this.text.add_section : this.blockTitle(name);
    }

    getNumber(section) {
        return this.draft.sectionIds.indexOf(section) + 1;
    }

    getPlace({ section, index }) {
        const n = index + 1;
        return section ? this.fill('place', { section: this.fill('section', { n: this.getNumber(section) }), n }) : this.fill('place_only', { n });
    }

    /* 그리기 */

    get items() {
        const list = [{ type: 'screen', id: '', level: 1 }];
        this.draft.sectionIds.forEach((section) => {
            if(section !== '') list.push({ type: 'section', id: section, level: 1 });
            this.draft.widgetsIn(section).forEach((widget) => list.push({ type: 'widget', id: widget.id, level: section === '' ? 1 : 2 }));
        });
        return list;
    }

    has({ type, id }) {
        return type === 'screen' || (type === 'section' ? this.draft.section(id) : this.draft.widget(id)) !== undefined;
    }

    read(item) {
        return { type: item.dataset.type, id: item.dataset.id };
    }

    isSelected(item) {
        return item.dataset.type === this.selection.type && item.dataset.id === this.selection.id;
    }

    /** 초점이 목록 안에 있었으면 고른 항목으로 돌려준다 */
    render(problemFields = []) {
        // 되돌리기로 고른 것이 사라졌다
        if(!this.has(this.selection)) this.selection = { type: 'screen', id: '' };
        // 저장 상태가 바뀔 때마다 새로 만들면 화면 낭독기가 고른 항목을 거듭 읽는다
        const shown = JSON.stringify([this.selection, problemFields, this.items.map((item) => [item.type, item.id, this.getName(item)])]);
        if(shown === this.shown) return;
        this.shown = shown;
        const hadFocus = this.root.contains(document.activeElement);
        const top = this.root.parentElement.scrollTop;

        this.root.replaceChildren(...this.items.map((data) => {
            const item = document.createElement('li');
            item.setAttribute('role', 'treeitem');
            item.setAttribute('aria-level', data.level);
            item.dataset.type = data.type;
            item.dataset.id = data.id;
            item.textContent = this.getName(data);
            item.title = item.textContent;
            if(problemFields.some((field) => field.kind === data.type && field.id === data.id)) item.dataset.error = '';
            const isSelected = this.isSelected(item);
            item.setAttribute('aria-selected', isSelected);
            item.tabIndex = isSelected ? 0 : -1;
            return item;
        }));
        this.root.parentElement.scrollTop = top;
        if(hadFocus) this.focus();

        this.showTools();
    }

    showTools() {
        const { type } = this.selection;
        // disabled 로 막으면 누르던 버튼에서 초점이 사라진다
        Object.entries({ up: type !== 'screen', down: type !== 'screen', remove: type !== 'screen', duplicate: type === 'widget' })
            .forEach(([name, isOn]) => this.tools[name].setAttribute('aria-disabled', !isOn));
    }

    focus() {
        const item = this.root.querySelector('[aria-selected="true"]');
        item.focus({ preventScroll: true });
        item.scrollIntoView({ block: 'nearest' });
    }

    select(selection, isFocused = false) {
        this.selection = selection;
        this.onSelect(selection);
        if(isFocused) this.focus();
    }

    /* 하는 일 */

    pressKey(event) {
        const { key, altKey } = event;
        if(event.ctrlKey || event.metaKey || event.isComposing) return;
        const items = [...this.root.children];
        const index = items.findIndex((item) => this.isSelected(item));
        const step = { ArrowUp: -1, ArrowDown: 1 }[key];

        if(step && altKey) this.move(step);
        else if(altKey) return;
        else if(step) this.select(this.read(items[Math.min(items.length - 1, Math.max(0, index + step))]), true);
        else if(key === 'Home' || key === 'End') this.select(this.read(items.at(key === 'Home' ? 0 : -1)), true);
        else if(key === 'Enter' || key === ' ') this.onEnter();
        else if(key === 'Delete' || key === 'Backspace') this.remove();
        else return;
        event.preventDefault();
    }

    canAdd(name) {
        return name === 'section' ? this.draft.canAddSection : this.draft.canAdd;
    }

    announceLimit() {
        this.announce(this.fill('limit', { n: EditorDraft.MAX_ITEMS }), true);
    }

    /** place 는 끌어 놓은 자리 {section, index}. 없으면 고른 것의 뒤 */
    add(name, place = null) {
        const isSection = name === 'section';
        const { type, id: selected } = this.selection;
        const near = type === 'widget' ? this.draft.sectionOf(this.draft.widget(selected)) : selected;
        const id = isSection ? this.draft.addSection(near, place?.index) : this.draft.addWidget(name, this.draft.blocks[name].sample, this.selection, place);
        if(!id) {
            this.announceLimit();
            return;
        }
        const selection = { type: isSection ? 'section' : 'widget', id };
        this.select(selection, true);
        this.announce(this.fill('live_added', { name: this.getName(selection), place: this.getPlace(this.find(selection)) }));
    }

    /** 지금 자리 {section, index} */
    find({ type, id }) {
        if(type === 'section') return { section: '', index: this.draft.sectionIds.indexOf(id) };
        const section = this.draft.sectionOf(this.draft.widget(id));
        return { section, index: this.draft.widgetsIn(section).findIndex((widget) => widget.id === id) };
    }

    move(step) {
        const { type, id } = this.selection;
        if(type === 'screen') return;
        const isMoved = type === 'section' ? this.draft.moveSectionBy(id, step) : this.draft.moveWidgetBy(id, step);
        if(isMoved) this.announceMoved();
        else this.announce(this.text.live_edge);
    }

    announceMoved() {
        this.announce(this.fill('live_moved', { name: this.getName(this.selection), place: this.getPlace(this.find(this.selection)) }));
    }

    /** 끌어 놓음. source 는 옮길 것 {type, id} 이나 새로 넣을 것 {name}. 버튼·키보드와 같은 초안의 함수를 부른다 */
    drop({ type, id, name }, place) {
        if(name) {
            this.add(name, place);
            return;
        }
        if(type === 'section') this.draft.moveSection(id, place.index);
        else this.draft.moveWidget(id, place.section, place.index);
        // 고른 것이 그대로면 속성의 칸을 새로 만들지 않는다
        if(this.selection.type === type && this.selection.id === id) this.focus();
        else this.select({ type, id }, true);
        this.announceMoved();
    }

    duplicate() {
        const { type, id } = this.selection;
        if(type !== 'widget') return;
        const copy = this.draft.duplicateWidget(id);
        if(!copy) {
            this.announceLimit();
            return;
        }
        const name = this.getName(this.selection);
        this.select({ type, id: copy }, true);
        this.announce(this.fill('live_duplicated', { name }));
    }

    /** 다음 항목, 없으면 앞 항목을 고른다. 구역이면 안의 블록도 함께 사라진다 */
    remove() {
        const { type, id } = this.selection;
        if(type === 'screen') return;
        const name = this.getName(this.selection);
        const items = this.items;
        const index = items.findIndex((item) => item.type === type && item.id === id);
        if(type === 'section') this.draft.removeSection(id);
        else this.draft.removeWidget(id);
        const { type: nextType, id: nextId } = [...items.slice(index + 1), ...items.slice(0, index).reverse()].find((item) => this.has(item));
        this.select({ type: nextType, id: nextId }, true);
        this.announce(this.fill('live_removed', { name }));
    }
}
