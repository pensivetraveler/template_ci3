/**
 * 이미지 칸: 올리기, 전에 올린 것에서 고르기, 주소 적기 (docs/builder/v6-visual-builder.md 9장 V5). 서버는 controllers/api/PageImages.php
 * 올리는 것은 한 번에 하나다. 올리는 동안 다른 것을 고쳐도 되고, 다른 블록을 골라도 처음 칸에 들어간다.
 *
 *   images.makeField(panel, name, schema, { label, help, get, set, image })   // EditorPanel 의 칸 하나를 돌려준다
 *   image: {
 *       key,          // 이 칸의 이름. 화면에서 하나뿐이고 칸을 다시 만들어도 같다
 *       read(),       // 이미지 주소가 든 객체(블록의 settings, 카드 하나). 사라졌으면 undefined
 *       write(값들),  // 여러 값을 한 번에 넣는다. 되돌리기 한 번이 된다
 *       props,        // 그 객체의 정의. alt·width·height 가 있으면 함께 맞춘다
 *       sample,       // 처음 넣은 견본 값(없어도 된다)
 *       focusAlt(),   // 설명 칸으로 초점을 옮긴다(없어도 된다)
 *   }
 */
class EditorImage {
    /** 답이 없는 올리기를 끝없이 기다리지 않는다 */
    static TIMEOUT = 120000;

    /** info: {images 주소, site, class, method, image: {max_bytes, extensions}} */
    constructor({ info, text, announce, root }) {
        Object.assign(this, { info, text, announce, root });
        // 올리거나 넣는 중인 일 {key, name, stop}. 하나뿐이다
        this.job = null;
        // 칸마다 보일 글 {text, isError, url}
        this.notes = {};
        // 지금 있는 칸 {box, render}. 블록을 떠났다 돌아오면 같은 key 의 새 칸으로 바뀐다
        this.views = {};
    }

    fill(key, values) {
        return this.text[key].replace(/\{(\w+)\}/g, (all, name) => values[name] ?? all);
    }

    /* 칸 */

    makeField(panel, name, schema, { label, help, get, set, image }) {
        const target = { ...image, name, get };
        const field = panel.makeText(name, schema, { label, help, get, set });
        const input = field.box.querySelector('input');
        const file = panel.make('input', '');
        Object.assign(file, { type: 'file', accept: this.info.image.extensions.map((item) => `.${item}`).join(), hidden: true });
        const status = panel.make('p', 'editor-image-status');
        const buttons = [['image_upload', () => file.click()], ['image_pick', () => this.openPicker(target)]].map(([key, run]) => {
            const button = panel.make('button', 'btn btn-sm btn-outline-primary', this.text[key]);
            button.type = 'button';
            button.addEventListener('click', () => {
                if(this.job) this.announce(this.fill('image_busy', this.job));
                else run();
            });
            return button;
        });
        file.addEventListener('change', () => {
            const [chosen] = file.files;
            // 같은 파일을 다시 골라도 change 가 나게
            file.value = '';
            if(chosen) this.upload(target, chosen);
        });
        const tools = panel.make('div', 'editor-image-tools');
        tools.setAttribute('role', 'group');
        tools.setAttribute('aria-label', label);
        tools.append(...buttons, file);
        input.after(tools);
        tools.after(status);

        const { refresh } = field;
        field.refresh = () => {
            refresh();
            view.render();
        };
        const view = this.views[target.key] = { box: field.box, refresh: () => field.refresh(), render: () => {
            const note = this.notes[target.key];
            const isMine = this.job?.key === target.key;
            // 주소가 바뀌면 앞의 안내는 맞지 않는다
            const isShown = note && note.url === get();
            status.textContent = isMine ? this.fill('image_uploading', this.job) : isShown ? note.text : '';
            status.classList.toggle('is-error', Boolean(!isMine && isShown && note.isError));
            // disabled 로 막으면 누르던 버튼에서 초점이 사라진다
            buttons.forEach((button) => button.setAttribute('aria-disabled', this.job !== null));
        } };
        view.render();
        return field;
    }

    render() {
        Object.values(this.views).forEach((view) => view.render());
    }

    /** 그 칸에 적고 화면 낭독기로도 알린다. 칸이 보이지 않을 때의 실패는 위 알림에도 보인다 */
    tell(target, text, isError = false) {
        this.notes[target.key] = { text, isError, url: target.get() };
        // 접힌 카드 안의 칸도 보이지 않는다
        const { box } = this.views[target.key];
        this.announce(text, isError && (!box.isConnected || box.offsetParent === null));
        this.render();
    }

    /* 서버 */

    async request(method, { query = {}, file, signal } = {}) {
        const url = new URL(this.info.images, location.href);
        url.search = new URLSearchParams({ class: this.info.class, method: this.info.method, ...query });
        let body;
        if(file) {
            body = new FormData();
            body.append('image', file);
        }
        const response = await fetch(url, { method, body, signal, cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest', ...getApiAuthHeaders() } });
        const json = await response.json().catch(() => ({}));
        return { status: response.status, data: json.data?.[0], type: json.errors?.[0]?.type };
    }

    /** 실패한 까닭을 사용자의 말로 */
    explain({ status, type }) {
        if(status === 413) return this.fill('image_error_size', { max: this.maxSize });
        if(status === 404 || status === 401) return this.text.image_error_denied;
        if(status === 422 && ['type', 'pixels', 'broken'].includes(type)) return this.text[`image_error_${type}`];
        return this.text[status ? 'image_error_failed' : 'image_error_offline'];
    }

    get maxSize() {
        return `${Math.floor(this.info.image.max_bytes / 104857.6) / 10}MB`;
    }

    /* 올리기 */

    async upload(target, file) {
        delete this.notes[target.key];
        if(file.size > this.info.image.max_bytes) {
            this.tell(target, this.explain({ status: 413 }), true);
            return;
        }
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), EditorImage.TIMEOUT);
        const job = this.start(target, file.name, () => controller.abort());
        this.announce(this.fill('image_uploading', job));
        let answer;
        try {
            answer = await this.request('POST', { file, signal: controller.signal });
        } catch (error) {
            answer = { status: 0 };
        }
        clearTimeout(timer);
        if(this.job !== job) return;
        if(answer.status < 300 && answer.data) {
            await this.insert(target, answer.data, job);
            return;
        }
        this.job = null;
        this.tell(target, this.explain(answer), true);
    }

    start(target, name, stop = () => {}) {
        this.job = { key: target.key, name, stop };
        this.render();
        return this.job;
    }

    /** 초안을 새로 읽었다. 올리던 것은 옛 초안의 것이라 넣지 않는다 */
    cancel() {
        this.job?.stop();
        this.job = null;
        this.notes = {};
        this.render();
    }

    /* 넣기 */

    async insert(target, image, job) {
        const before = target.read();
        const { props } = target;
        const hasSize = before && props.width && props.height && before.width !== undefined && before.height !== undefined;
        const old = hasSize ? { url: before[target.name], ...await this.measure(before[target.name]) } : {};
        if(this.job !== job) return;
        this.job = null;
        const values = target.read();
        if(!values) {
            this.tell(target, this.text.image_target_gone, true);
            return;
        }
        // 이 칸을 떠났으면 초점을 빼앗지 않는다. Safari 는 누른 버튼에 초점을 주지 않아 body 로 남는다
        const { box, refresh } = this.views[target.key];
        const isHere = box.isConnected && (box.contains(document.activeElement) || document.activeElement === document.body);
        const { changes, notes } = this.fit(target, values, image, old);
        target.write(changes);
        if(box.isConnected) refresh();
        this.tell(target, [this.fill('image_added', image), ...notes].join(' '));
        if(!isHere || !props.alt || !target.focusAlt) return;
        target.focusAlt();
        document.activeElement.select?.();
    }

    /**
     * 함께 바꿀 값과 안내
     * - 설명: 견본의 글은 비운다. 다만 링크가 있으면 빈 설명은 저장되지 않으므로 남긴다. 사용자가 적은 글은 두고 확인하게 한다
     * - 원본 크기: 비어 있거나 앞 이미지의 실제 크기와 같으면 새 크기로. 다르면 사용자가 정한 값이라 둔다
     */
    fit({ name, props, sample }, values, image, old = {}) {
        const changes = { [name]: image.url };
        const notes = [];
        if(props.alt) {
            const alt = values.alt ?? '';
            const isSample = alt !== '' && alt === sample?.alt;
            if(values.alt === undefined || (isSample && !values.link)) changes.alt = '';
            notes.push(this.text[alt === '' || isSample ? 'image_alt_write' : 'image_alt_check']);
        }
        if(props.width && props.height && image.width && image.height) {
            const { width, height } = values;
            const isEmpty = width === undefined && height === undefined;
            if(isEmpty || (old.url === values[name] && old.width === width && old.height === height)) Object.assign(changes, { width: image.width, height: image.height });
            else if(width !== image.width || height !== image.height) notes.push(this.fill('image_size_kept', { width: image.width, height: image.height }));
        }
        return { changes, notes };
    }

    /** 주소를 이 화면에서 열 주소로. 설정의 / 는 사이트의 처음이다 */
    getUrl(url) {
        return url.startsWith('/') ? this.info.site + url : url;
    }

    /** 이미지의 실제 크기. 열리지 않으면 {} */
    measure(url) {
        return new Promise((resolve) => {
            const node = new Image();
            setTimeout(() => resolve({}), 3000);
            node.onload = () => resolve({ width: node.naturalWidth, height: node.naturalHeight });
            node.onerror = () => resolve({});
            node.src = this.getUrl(String(url ?? ''));
        });
    }

    /* 고르기 */

    openPicker(target) {
        this.dialog ??= this.makePicker();
        const { node, title, list } = this.dialog;
        this.target = target;
        list.replaceChildren();
        node.showModal();
        title.focus();
        this.loadPage(null);
    }

    makePicker() {
        const make = (tag, className, text = '') => Object.assign(document.createElement(tag), { className, textContent: text });
        const node = make('dialog', 'editor-dialog editor-images');
        const title = make('h2', '', this.text.image_pick_title);
        const status = make('p', 'form-text');
        const list = make('ul', '');
        const buttons = make('div', 'editor-dialog-buttons');
        const [more, close] = ['image_more', 'close'].map((key) => Object.assign(make('button', 'btn btn-sm btn-outline-secondary', this.text[key]), { type: 'button' }));
        title.id = 'editor-images-title';
        title.tabIndex = -1;
        node.setAttribute('aria-labelledby', title.id);
        status.setAttribute('role', 'status');
        more.addEventListener('click', () => this.loadPage(this.next));
        close.addEventListener('click', () => node.close());
        // 편집 화면의 단축키(되돌리기)가 창 뒤에서 움직이지 않게. Esc 로 닫는 것은 브라우저가 한다
        node.addEventListener('keydown', (event) => event.stopPropagation());
        buttons.append(more, close);
        node.append(title, status, list, buttons);
        this.root.append(node);
        return { node, title, status, list, more };
    }

    async loadPage(before) {
        const { node, status, list, more } = this.dialog;
        const { target } = this;
        const turn = this.turn = (this.turn ?? 0) + 1;
        status.textContent = this.text.image_loading;
        more.hidden = true;
        let answer;
        try {
            answer = await this.request('GET', { query: before ? { before } : {}, signal: AbortSignal.timeout(20000) });
        } catch (error) {
            answer = { status: 0 };
        }
        if(turn !== this.turn || !node.open) return;
        if(answer.status !== 200 || !answer.data) {
            status.textContent = this.explain(answer);
            // 다시 해 볼 수 있게
            this.next = before;
            more.hidden = false;
            return;
        }
        const { images, next } = answer.data;
        const items = images.map((image) => this.makeItem(image, target));
        list.append(...items);
        this.next = next;
        more.hidden = next === null;
        status.textContent = list.childElementCount ? this.fill('image_count', { n: list.childElementCount }) : this.text.image_none;
        if(before && items.length) items[0].firstElementChild.focus();
    }

    makeItem(image, target) {
        const item = document.createElement('li');
        const button = Object.assign(document.createElement('button'), { type: 'button', className: 'btn btn-outline-secondary' });
        const picture = Object.assign(document.createElement('img'), { alt: '', loading: 'lazy', src: this.getUrl(image.url) });
        const name = Object.assign(document.createElement('span'), { textContent: image.name });
        const size = Object.assign(document.createElement('small'), { textContent: `${image.width}×${image.height}` });
        if(image.url === target.get()) button.setAttribute('aria-current', 'true');
        button.append(picture, name, size);
        button.addEventListener('click', () => {
            this.dialog.node.close();
            this.insert(target, image, this.start(target, image.name));
        });
        item.append(button);
        return item;
    }
}
