/**
 * 미리보기: 실제 화면을 iframe 으로 띄우고 서버가 그린 초안을 보여 준다 (docs/builder/v6-visual-builder.md 3-2).
 * 블록의 settings 만 바뀌면 그 블록의 조각만 받아 갈아 끼우고, 나머지는 다시 읽는다. iframe 안의 누르기는 블록 고르기로 쓴다.
 */
class EditorPreview {
    constructor({ frame, note, info, text, onPick, onReload, onDraw = () => {} }) {
        Object.assign(this, { frame, note, info, text, onPick, onReload, onDraw });
        this.stage = frame.parentElement;
        this.draftId = null;
        this.width = 1280;
        this.selection = null;
        this.isLoading = false;
        // 읽는 동안 초안이 또 바뀌었다
        this.isStale = false;
        // 화면에 블록이 그려져 있다. 오류 화면이면 false
        this.isDrawn = false;
        // 끄는 동안에는 다시 읽지 않는다
        this.isHeld = false;
        // 다시 읽은 횟수. 읽기 전에 요청한 조각을 새 화면에 넣지 않는다
        this.turn = 0;
        this.requests = {};
        this.scroll = 0;

        frame.addEventListener('load', () => this.loaded());
        new ResizeObserver(() => this.resize()).observe(this.stage);
    }

    /** 번호로 그리는 화면은 서버가 고른 견본(info.sample)을 연다. 블록 조각은 번호를 ?key= 로 받는다 */
    getUrl(id = null) {
        const { site, class: name, method, sample } = this.info;
        const query = new URLSearchParams({ ...(id !== null && sample && { key: sample.key }), ...(this.draftId !== null && { draft: this.draftId }) }).toString();
        const path = id !== null ? `fragment/${method}/${id}` : sample ? `${method}/${encodeURIComponent(sample.key)}` : method;
        return `${site}/${name}/${path}${query && `?${query}`}`;
    }

    /* 띄우기 */

    /** draftId 가 없으면 지금 공개된 화면 */
    show(draftId) {
        this.draftId = draftId;
        const hasSample = this.info.sample?.key !== null;
        const isShown = hasSample && (draftId !== null || this.info.isPublic);
        this.frame.hidden = !isShown;
        this.setNote(!hasSample ? 'note_no_sample' : !isShown ? 'note_no_file' : draftId === null ? 'note_file' : 'note_draft');
        if(isShown) this.reload();
    }

    reload() {
        if(this.isLoading || this.isHeld) {
            this.isStale = true;
            return;
        }
        this.isLoading = true;
        this.isDrawn = false;
        this.turn++;
        this.scroll = this.document?.defaultView.scrollY ?? 0;
        // src 를 바꾸면 창의 뒤로 가기에 쌓인다
        this.frame.contentWindow.location.replace(this.getUrl());
    }

    /** 미리보기에서 누르고 있는 동안 화면이 바뀌면 손을 뗀 것을 모른다. release() 까지 다시 읽기를 미룬다 */
    hold() {
        this.isHeld = true;
    }

    release() {
        this.isHeld = false;
        if(!this.isStale || this.isLoading) return;
        this.isStale = false;
        this.reload();
    }

    /** 같은 출처의 화면만 읽을 수 있다. 오류 화면이면 null */
    get document() {
        try {
            return this.frame.contentDocument;
        } catch (error) {
            return null;
        }
    }

    loaded() {
        const page = this.document;
        // 처음의 빈 문서
        if(page?.URL === 'about:blank') return;
        this.isLoading = false;
        if(this.isStale && !this.isHeld) {
            this.isStale = false;
            this.reload();
            return;
        }
        const isDrawn = page?.querySelector(this.draftId === null ? '[data-widget], [data-widgets-empty]' : '[data-block-id], [data-widgets-empty]');
        if(!isDrawn) {
            this.setNote('note_failed', true);
            return;
        }
        this.setNote(this.draftId === null ? 'note_file' : 'note_draft');
        this.isDrawn = true;
        ['click', 'auxclick', 'submit', 'dragstart'].forEach((name) => page.addEventListener(name, (event) => this.block(event), { capture: true }));
        this.onDraw();
        page.defaultView.scrollTo({ top: this.scroll, behavior: 'instant' });
        this.mark(false);
    }

    /** 화면의 스크립트보다 먼저 막는다 */
    block(event) {
        event.preventDefault();
        event.stopImmediatePropagation();
        // iframe 의 요소는 이 창의 Element 가 아니다
        if(event.type !== 'click' || !event.target.closest) return;
        this.onPick(this.read(event.target));
    }

    /** 이 요소가 든 블록이나 구역 */
    read(target) {
        const block = target.closest?.('[data-block-id], main [data-widget]');
        const section = target.closest?.('[data-section]');
        if(block) return { type: 'widget', id: block.dataset.blockId ?? block.dataset.widget };
        return section ? { type: 'section', id: section.dataset.section } : { type: 'screen', id: '' };
    }

    setNote(name, canReload = false) {
        const { sample } = this.info;
        const text = this.text[name].replaceAll('{name}', sample?.name ?? '');
        this.note.replaceChildren(sample?.key && ['note_file', 'note_draft'].includes(name) ? `${text} ${this.text.note_sample.replace('{name}', sample.name)}` : text);
        if(!canReload) return;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-sm btn-link py-0';
        button.textContent = this.text.reload_preview;
        button.addEventListener('click', () => this.onReload());
        this.note.append(' ', button);
    }

    /* 다시 그리기 */

    /** 서버의 초안이 before 에서 after 로 바뀌었다 */
    update(draftId, before, after) {
        if(draftId !== this.draftId) {
            this.show(draftId);
            return;
        }
        // 견본이 없는 화면
        if(this.frame.hidden) return;
        const { reload, widgets } = EditorDraft.diff(before, after);
        // 여럿이면 조각을 하나씩 받는 것보다 한 번 다시 읽는 것이 빠르다
        if(reload || widgets.length > 3 || (widgets.length && this.isLoading)) this.reload();
        else widgets.forEach((id) => this.drawWidget(id));
    }

    async drawWidget(id) {
        const turn = this.turn;
        const request = this.requests[id] = (this.requests[id] ?? 0) + 1;
        let html;
        try {
            const response = await fetch(this.getUrl(id), { headers: { 'X-Requested-With': 'XMLHttpRequest', ...getApiAuthHeaders() }, cache: 'no-store' });
            if(response.ok) html = (await response.json()).html;
        } catch (error) {
            // 아래에서 다시 읽는다
        }
        // 그 사이에 화면을 다시 읽었거나 더 새 조각을 받고 있다
        if(turn !== this.turn || request !== this.requests[id]) return;
        const block = this.findBlock(id);
        if(typeof html !== 'string' || !block) {
            this.reload();
            return;
        }
        // 서버가 정화해 그린 HTML 이다. template 으로 넣어 스크립트는 돌지 않는다
        const template = this.document.createElement('template');
        template.innerHTML = html;
        template.content.querySelectorAll('script').forEach((node) => node.remove());
        block.replaceChildren(template.content);
    }

    /* 고른 것 표시 */

    findBlock(id) {
        return this.document?.querySelector(`[data-block-id="${CSS.escape(id)}"]`) ?? null;
    }

    findSelected() {
        const { type, id } = this.selection ?? {};
        if(type === 'section') return this.document?.querySelector(`[data-section="${CSS.escape(id)}"]`);
        if(type === 'widget') return this.findBlock(id) ?? this.document?.querySelector(`main [data-widget="${CSS.escape(id)}"]`);
        return null;
    }

    select(selection) {
        this.selection = selection;
        this.mark(true);
    }

    /** 방문자 CSS 를 건드리지 않게 요소에 바로 적는다 (CSSOM 은 CSP 에 걸리지 않는다) */
    mark(isScrolled) {
        const page = this.document;
        if(!page || this.isLoading) return;
        page.querySelectorAll('[data-editor-mark]').forEach((node) => {
            node.style.outline = node.style.outlineOffset = '';
            delete node.dataset.editorMark;
        });
        const node = this.findSelected();
        if(!node) return;
        node.dataset.editorMark = '';
        node.style.outline = '3px solid #666cff';
        node.style.outlineOffset = this.selection.type === 'section' ? '-3px' : '2px';

        const { top, bottom } = node.getBoundingClientRect();
        const view = page.defaultView;
        // scrollIntoView 는 편집 화면까지 움직인다
        if(isScrolled && (top < 0 || bottom > view.innerHeight)) view.scrollBy({ top: top - Math.max(80, (view.innerHeight - (bottom - top)) / 2), behavior: 'instant' });
    }

    /* 끌 때 쓰는 좌표 (EditorDrag) */

    /** 줄여 보이는 배율 */
    get scale() {
        return this.frame.getBoundingClientRect().width / this.frame.offsetWidth;
    }

    /** 미리보기 안의 좌표를 편집 화면의 좌표로 */
    toScreen({ x, y }) {
        const { left, top } = this.frame.getBoundingClientRect();
        return { x: left + x * this.scale, y: top + y * this.scale };
    }

    /** 보이는 구역·블록의 상자와, 블록이 없을 때 선을 그릴 곳(end). 모두 편집 화면의 좌표. 그린 화면이 없으면 null */
    getLayout() {
        if(!this.isDrawn || this.frame.hidden) return null;
        const page = this.document;
        const toBox = (node) => {
            const box = node.getBoundingClientRect();
            const { x: left, y: top } = this.toScreen({ x: box.left, y: box.top });
            const { x: right, y: bottom } = this.toScreen({ x: box.right, y: box.bottom });
            return { left, top, right, bottom };
        };
        // 이 기기에서 숨긴 블록은 크기가 없다
        const collect = (selector, getId) => [...page.querySelectorAll(selector)].map((node) => ({ id: getId(node), section: node.closest('[data-section]')?.dataset.section, ...toBox(node) })).filter(({ left, top, right, bottom }) => right > left && bottom > top);
        const drawn = collect('[data-block-id]', (node) => node.dataset.blockId);
        // 첫 저장 전의 화면에는 data-block-id 가 없다
        const blocks = drawn.length ? drawn : collect('main [data-widget]', (node) => node.dataset.widget);
        const { left, right, bottom } = toBox(page.querySelector('[data-widgets-empty]') ?? page.querySelector('main') ?? page.body);
        return { sections: collect('[data-section]', (node) => node.dataset.section), blocks, end: { left, right, top: bottom, bottom } };
    }

    /** distance 는 편집 화면에서 보이는 길이 */
    scrollBy(distance) {
        if(distance && this.isDrawn) this.document.defaultView.scrollBy({ top: distance / this.scale, behavior: 'instant' });
    }

    /* 기기 폭 */

    setWidth(width) {
        this.width = width;
        this.resize();
    }

    /** iframe 의 폭이 기기의 폭이다. 자리가 좁으면 줄여서 보인다 */
    resize() {
        const { clientWidth, clientHeight } = this.stage;
        if(!clientWidth) return;
        const scale = Math.min(1, clientWidth / this.width);
        Object.assign(this.frame.style, {
            width: `${this.width}px`,
            height: `${clientHeight / scale}px`,
            transform: `scale(${scale})`,
            left: `${Math.max(0, (clientWidth - this.width * scale) / 2)}px`,
        });
    }
}
