/**
 * 끌어 놓기 (docs/builder/v6-visual-builder.md 9장 V7a). 구조의 블록·구역, "넣기"의 버튼, 미리보기에서 고른 블록을 구조나 미리보기로 끈다.
 * 놓을 때 한 번 EditorTree.drop() 을 부를 뿐이고, 그 전에는 초안도 미리보기의 화면도 바꾸지 않는다.
 *
 * - 마우스로만 끈다. 터치와 펜은 화면을 미는 동작과 겹쳐 버튼으로 옮긴다
 * - 자리는 늘 "어느 블록의 앞·뒤"로 찾아 지금의 초안에서 번호로 바꾼다. 미리보기가 초안보다 늦게 따라와도 맞다
 * - 선과 이름표는 편집 화면에 그린다. 좌표는 모두 편집 화면의 것이다(미리보기의 좌표는 EditorPreview.toScreen 이 배율까지 바꾼다)
 */
class EditorDrag {
    /** 이만큼 움직이기 전에는 누르기다 (px) */
    static DISTANCE = 6;
    /** 끝에서 이만큼 안에 들어오면 저절로 스크롤한다 (px) */
    static EDGE = 48;
    /** 저절로 스크롤하는 가장 빠른 속도 (px/초) */
    static SPEED = 900;

    constructor({ root, tree, preview, draft }) {
        Object.assign(this, { root, tree, preview, draft });
        this.pane = tree.root.parentElement;
        // 누른 것 {source, view, pointerId, x, y, isActive}. source 는 옮길 것 {type, id} 이나 새로 넣을 것 {type, name}
        this.pressed = null;
        // 지금 놓으면 들어갈 자리 {section, index}. 놓을 수 없거나 제자리면 null
        this.place = null;
        // 끌기 끝에 따라오는 click 은 누르기가 아니다
        this.isClickIgnored = false;
        [this.line, this.label] = ['editor-drop-line', 'editor-drag-label'].map((className) => {
            const node = Object.assign(document.createElement('div'), { className, hidden: true });
            node.setAttribute('aria-hidden', 'true');
            root.append(node);
            return node;
        });
        this.watch(window, (target) => this.findSource(target));
    }

    /* 자리 찾기. DOM 을 쓰지 않는다 — tests/js/editor-drag.test.js */

    /**
     * 구조에서 y 에 놓을 곳 {near, side, y}. near 는 이웃 {type, id}, 없으면 null(맨 끝). side 는 before | after | inside(그 구역의 맨 앞)
     * @param rows 위에서부터 [{type, id, top, bottom}]
     */
    static findRowSlot(rows, y, isSection) {
        let list = rows.filter(({ type }) => type !== 'screen');
        if(isSection) {
            // 구역은 안의 블록까지 한 덩어리다
            list = list.filter(({ type }) => type === 'section').map((row, index, sections) => ({ ...row, bottom: (sections[index + 1] ?? { top: rows.at(-1).bottom }).top }));
        }
        const row = list.find(({ bottom }) => y < bottom) ?? list.at(-1);
        if(!row) return { near: null, side: 'after', y: rows.at(-1)?.bottom ?? y };
        const near = { type: row.type, id: row.id };
        if(row.type === 'section' && !isSection) return { near, side: 'inside', y: row.bottom };
        const isAfter = y >= (row.top + row.bottom) / 2;
        return { near, side: isAfter ? 'after' : 'before', y: isAfter ? row.bottom : row.top };
    }

    /**
     * 미리보기에서 point 에 놓을 곳 {id, side, line}. 가장 가까운 상자의 앞이나 뒤이고, 옆에 나란한 상자가 있으면 왼쪽·오른쪽으로 가른다
     * @param boxes [{id, section?, left, top, right, bottom}]
     * @param areas 구역의 상자. 구역 안에서는 그 구역의 블록만 본다
     */
    static findBoxSlot(boxes, { x, y }, areas = []) {
        const area = areas.find(({ top, bottom }) => y >= top && y < bottom);
        const inside = boxes.filter(({ section }) => area && section === area.id);
        const list = inside.length ? inside : boxes;
        const distance = ({ left, top, right, bottom }) => Math.hypot(Math.max(left - x, 0, x - right), Math.max(top - y, 0, y - bottom));
        const box = list.reduce((best, item) => (best === null || distance(item) < distance(best) ? item : best), null);
        if(!box) return null;

        const { id, left, top, right, bottom } = box;
        const isBeside = list.some((item) => (item.left >= right - 1 || item.right <= left + 1)
            && Math.min(item.bottom, bottom) - Math.max(item.top, top) > Math.min(item.bottom - item.top, bottom - top) / 2);
        const isAfter = isBeside ? x >= (left + right) / 2 : y >= (top + bottom) / 2;
        const line = isBeside ? { left: isAfter ? right : left, right: isAfter ? right : left, top, bottom } : { left, right, top: isAfter ? bottom : top, bottom: isAfter ? bottom : top };
        return { id, side: isAfter ? 'after' : 'before', line };
    }

    /** 이웃을 초안의 자리 {section, index} 로. 번호는 끄는 것을 뺀 것이다(moveWidget·moveSection). 이웃이 사라졌거나 끄는 것 자신이면 null */
    static toPlace(draft, source, { near, side }) {
        if(near && near.type === source.type && near.id === source.id) return null;
        const step = side === 'after' ? 1 : 0;
        if(source.type === 'section') {
            const ids = draft.screen.sections.map(({ id }) => id).filter((id) => id !== source.id);
            if(!near) return { section: '', index: ids.length };
            return ids.includes(near.id) ? { section: '', index: ids.indexOf(near.id) + step } : null;
        }
        const list = (section) => draft.widgetsIn(section).filter(({ id }) => id !== source.id);
        if(!near) {
            const section = draft.sectionIds.at(-1);
            return { section, index: list(section).length };
        }
        if(near.type === 'section') return draft.section(near.id) ? { section: near.id, index: 0 } : null;
        const widget = draft.widget(near.id);
        if(!widget) return null;
        const section = draft.sectionOf(widget);
        return { section, index: list(section).indexOf(widget) + step };
    }

    /** 저절로 스크롤할 빠르기 -1(위) ~ 1(아래). 가운데면 0 */
    static getPull(position, start, end) {
        const edge = Math.min(EditorDrag.EDGE, (end - start) / 4);
        const pull = position < start + edge ? (position - start) / edge - 1 : position > end - edge ? 1 - (end - position) / edge : 0;
        return Math.max(-1, Math.min(1, pull));
    }

    /* 누르기와 움직이기 */

    /** view(편집 화면이나 미리보기의 창)에서 시작하는 끌기를 받는다. find(누른 요소) 는 끌 것이나 null */
    watch(view, find) {
        // 관리자 화면의 addEventListener 는 세 번째 값이 true 면 버린다 (base/js/common.js)
        const on = (type, run) => view.addEventListener(type, run, { capture: true });
        on('pointerdown', (event) => this.press(event, view, find));
        // 미리보기의 고른 블록에서는 글을 고르지 않고 끈다
        on('mousedown', (event) => { if(this.pressed && view !== window) event.preventDefault(); });
        on('pointermove', (event) => this.move(event));
        on('pointerup', (event) => this.release(event));
        on('pointercancel', (event) => { if(event.pointerId === this.pressed?.pointerId) this.cancel(); });
        on('click', (event) => this.click(event));
        on('keydown', (event) => this.pressKey(event));
        // 칸의 blur 도 여기를 지난다. 창이 바뀐 것만 본다
        on('blur', (event) => { if(event.target === view && this.isActive) this.cancel(); });
        view.document.addEventListener('visibilitychange', () => { if(view.document.hidden) this.cancel(); });
    }

    /** 미리보기를 새로 그렸다. 앞 화면에서 누르고 있었으면 손을 뗀 것을 알 수 없다 */
    watchPreview() {
        if(this.pressed && this.pressed.view !== window) this.cancel();
        this.watch(this.preview.document.defaultView, (target) => this.findPreviewSource(target));
    }

    findSource(target) {
        const item = target.closest?.('#editor-tree [role="treeitem"]');
        if(item) return item.dataset.type === 'screen' ? null : this.tree.read(item);
        const name = target.closest?.('[data-add]')?.dataset.add;
        return name ? { type: name === 'section' ? 'section' : 'widget', name } : null;
    }

    /** 이미 고른 블록만. 고르지 않은 블록 위에서는 글을 고를 수 있다. 입력 칸은 그대로 쓴다 */
    findPreviewSource(target) {
        if(this.preview.isLoading || target.closest?.('input, select, textarea, [contenteditable]')) return null;
        const source = this.preview.read(target);
        const { type, id } = this.tree.selection;
        return source.type === 'widget' && type === 'widget' && source.id === id && this.tree.has(source) ? source : null;
    }

    get isActive() {
        return this.pressed?.isActive === true;
    }

    toPoint({ clientX: x, clientY: y }, view) {
        return view === window ? { x, y } : this.preview.toScreen({ x, y });
    }

    press(event, view, find) {
        if(this.isActive) return;
        this.isClickIgnored = false;
        this.pressed = null;
        const { pointerType, button, pointerId } = event;
        // Ctrl 을 누른 왼쪽 단추는 macOS 의 오른쪽 단추다
        if(pointerType !== 'mouse' || button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || !this.draft.isOpen) return;
        const source = find(event.target);
        if(source) this.pressed = { source, view, pointerId, ...this.toPoint(event, view), isActive: false };
    }

    move(event) {
        const { pressed } = this;
        if(event.pointerId !== pressed?.pointerId) return;
        // 창 밖에서 손을 뗐다
        if(!(event.buttons & 1)) {
            this.cancel();
            return;
        }
        this.point = this.toPoint(event, pressed.view);
        if(!pressed.isActive) {
            if(Math.hypot(this.point.x - pressed.x, this.point.y - pressed.y) < EditorDrag.DISTANCE) return;
            if(!this.start()) return;
        }
        this.update();
    }

    start() {
        const { source, view, pointerId } = this.pressed;
        this.isClickIgnored = true;
        if(source.name && !this.tree.canAdd(source.name)) {
            this.pressed = null;
            this.tree.announceLimit();
            return false;
        }
        this.pressed.isActive = true;
        // 누른 요소는 다시 그려져 사라질 수 있다. 창 밖과 iframe 위에서도 이어 받는다
        view.document.documentElement.setPointerCapture(pointerId);
        this.root.dataset.dragging = '';
        this.preview.hold();
        this.time = performance.now();
        this.frame = requestAnimationFrame((time) => this.tick(time));
        return true;
    }

    /** 손을 멈춰도 스크롤이 이어지고, 그 사이에 화면이 바뀌면 자리도 다시 찾는다 */
    tick(time) {
        if(!this.isActive) return;
        this.scroll(Math.min(50, Math.max(0, time - this.time)) / 1000);
        this.time = time;
        this.update();
        this.frame = requestAnimationFrame((next) => this.tick(next));
    }

    release(event) {
        const { pressed } = this;
        if(event.pointerId !== pressed?.pointerId) return;
        if(!pressed.isActive) {
            this.pressed = null;
            return;
        }
        this.point = this.toPoint(event, pressed.view);
        this.update();
        const { place } = this;
        this.cancel();
        if(place) this.tree.drop(pressed.source, place);
    }

    /** 끌기를 끝내고 자취를 지운다. 초안은 그대로다 */
    cancel() {
        const { pressed } = this;
        this.pressed = null;
        this.place = null;
        if(!pressed?.isActive) return;
        cancelAnimationFrame(this.frame);
        const node = pressed.view.document?.documentElement;
        if(node?.hasPointerCapture(pressed.pointerId)) node.releasePointerCapture(pressed.pointerId);
        this.line.hidden = this.label.hidden = true;
        delete this.root.dataset.dragging;
        // 누를 때 초점이 그 항목으로 갔다. 단축키는 고른 항목에 듣는다
        if(this.tree.root.contains(document.activeElement)) this.tree.root.querySelector('[aria-selected="true"]').focus({ preventScroll: true });
        this.preview.release();
    }

    /** 키보드로 누른 click 은 detail 이 0 이다 */
    click(event) {
        if(!this.isClickIgnored || event.detail === 0) return;
        this.isClickIgnored = false;
        event.preventDefault();
        event.stopImmediatePropagation();
    }

    /** 끄는 동안의 단축키는 받지 않는다. Esc 는 취소 */
    pressKey(event) {
        if(!this.isActive) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if(event.key === 'Escape') this.cancel();
    }

    /** 끄는 동안 초안이 바뀌었다(올리던 이미지가 들어감 등) */
    check() {
        if(!this.isActive) return;
        const { source } = this.pressed;
        if(source.name || this.tree.has(source)) this.update();
        else this.cancel();
    }

    /* 놓을 자리 */

    /** 지금 가리키는 곳 {name: tree|preview, left, top, right, bottom}. 좁은 화면에서 숨은 곳은 크기가 0 이다 */
    findZone() {
        const pane = this.pane.getBoundingClientRect();
        const list = this.tree.root.getBoundingClientRect();
        const stage = this.preview.stage.getBoundingClientRect();
        const zones = [
            // 목록의 끝을 조금 지나도 맨 끝으로 본다. 그 아래의 버튼 위에는 놓지 않는다
            { name: 'tree', left: pane.left, right: pane.right, top: Math.max(pane.top, list.top - 8), bottom: Math.min(pane.bottom, list.bottom + 10) },
            { name: 'preview', left: stage.left, right: stage.right, top: stage.top, bottom: stage.bottom },
        ];
        const { x, y } = this.point;
        return zones.find(({ left, right, top, bottom }) => x >= left && x < right && y >= top && y < bottom) ?? null;
    }

    update() {
        const { source } = this.pressed;
        const zone = this.findZone();
        const slot = zone && (zone.name === 'tree' ? this.findInTree(zone) : this.findInPreview(zone));
        const place = slot && EditorDrag.toPlace(this.draft, source, slot);
        const now = source.name ? null : this.tree.find(source);
        this.place = place && !(now && now.section === place.section && now.index === place.index) ? place : null;
        this.draw(zone, slot?.line);
    }

    findInTree() {
        const nodes = [...this.tree.root.children];
        const rows = nodes.map((node) => {
            const { top, bottom } = node.getBoundingClientRect();
            return { ...this.tree.read(node), top, bottom };
        });
        const { near, side, y } = EditorDrag.findRowSlot(rows, this.point.y, this.pressed.source.type === 'section');
        const { left, right } = this.tree.root.getBoundingClientRect();
        // 구역 안의 블록은 들여 쓴 만큼 짧게
        const indent = this.pressed.source.type === 'widget' && this.draft.hasSections ? 16 : 0;
        return { near, side, line: { left: left + indent, right, top: y, bottom: y } };
    }

    findInPreview() {
        const layout = this.preview.getLayout();
        if(!layout) return null;
        const { type } = this.pressed.source;
        const isKnown = ({ id }) => this.tree.has({ type, id });
        const slot = type === 'section' ? EditorDrag.findBoxSlot(layout.sections.filter(isKnown), this.point) : EditorDrag.findBoxSlot(layout.blocks.filter(isKnown), this.point, layout.sections);
        if(slot) return { near: { type, id: slot.id }, side: slot.side, line: slot.line };
        // 보이는 블록이 없는 화면은 맨 끝에 넣는다
        return { near: null, side: 'after', line: layout.end };
    }

    /** 선은 보이는 곳의 끝에서 멈춘다 */
    draw(zone, line) {
        const { place, point, pressed: { source } } = this;
        this.line.hidden = !place;
        if(place) {
            const clamp = (value, low, high) => Math.min(high, Math.max(low, value));
            const [left, right] = [line.left, line.right].map((value) => clamp(value, zone.left + 2, zone.right - 2));
            const [top, bottom] = [line.top, line.bottom].map((value) => clamp(value, zone.top + 2, zone.bottom - 2));
            Object.assign(this.line.style, { left: `${left - 2}px`, top: `${top - 2}px`, width: `${right - left + 4}px`, height: `${bottom - top + 4}px` });
        }
        const name = source.name ? this.tree.getNewName(source.name) : this.tree.getName(source);
        const text = place ? `${name} → ${this.tree.getPlace(place)}` : name;
        if(this.label.textContent !== text) this.label.textContent = text;
        this.label.hidden = false;
        const { offsetWidth, offsetHeight } = this.label;
        Object.assign(this.label.style, { left: `${Math.min(point.x + 14, window.innerWidth - offsetWidth - 4)}px`, top: `${Math.min(point.y + 16, window.innerHeight - offsetHeight - 4)}px` });
    }

    scroll(seconds) {
        const { x, y } = this.point;
        const isOver = ({ left, right, top, bottom }) => x >= left && x < right && y >= top && y < bottom;
        const pane = this.pane.getBoundingClientRect();
        const stage = this.preview.stage.getBoundingClientRect();
        const getStep = ({ top, bottom }) => EditorDrag.getPull(y, top, bottom) * EditorDrag.SPEED * seconds;
        if(isOver(pane)) {
            // 구조가 다 보이면 멈춘다. "넣기"의 버튼을 집은 자리에서 밀려나지 않게
            const list = this.tree.root.getBoundingClientRect();
            const step = getStep(pane);
            if(step < 0 ? list.top < pane.top + 8 : list.bottom > pane.bottom - 8) this.pane.scrollTop += step;
        }else if(isOver(stage)) this.preview.scrollBy(getStep(stage));
    }
}
