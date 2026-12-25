/**
 * 편집 중인 초안: 값, 되돌리기, 저장 순서 (docs/builder/v6-visual-builder.md 3-1·3-4). DOM 을 쓰지 않는다 — tests/js/editor-draft.test.js
 *
 *   const draft = new EditorDraft({ request, blocks, onEvent });
 *   await draft.open();
 *   draft.setSetting('a5k1t9w', 'title', '우리 회사');   // 잠시 뒤 저절로 저장한다
 *
 * request(method, body) 는 {status, data, errors} 를 돌려주고, 서버에 닿지 못하면 예외를 낸다.
 * onEvent(name): open 새로 읽음 | change 값이 바뀜 | state 저장 상태 | saved(이전, 지금) 서버의 초안이 바뀜
 */
class EditorDraft {
    /** 입력이 멈춘 뒤 저장까지. 저장해야 미리보기를 그릴 수 있어 둘이 같은 시간이다 */
    static IDLE = 500;
    /** 쉬지 않고 쳐도 이만큼마다 저장한다 */
    static MAX_WAIT = 3000;
    /** 서버에 닿지 못했을 때 다시 해 보는 간격 */
    static RETRY = [3000, 10000, 30000];
    static HISTORY = 50;
    static MAX_ITEMS = 100;
    /** 새로 읽을 때까지 저장하지 않는 까닭 */
    static LOCKS = ['conflict', 'file_changed'];
    /** 읽기 전의 값. 초안의 값(screen)이 다른 편집기는 이것과 merge·findErrors·findField·toJson·getFileName 을 바꾼다 (EditorSite.js) */
    static EMPTY = { seo: {}, sections: [], widgets: [] };

    constructor({ request, blocks = {}, onEvent = () => {}, now = () => Date.now(), setTimer = (run, delay) => setTimeout(run, delay), clearTimer = (id) => clearTimeout(id) }) {
        Object.assign(this, { request, blocks, onEvent, now, setTimer, clearTimer });
        this.saving = null;
        this.timer = null;
        // 새로 읽거나 버리는 동안에는 저장하지 않는다
        this.isBusy = false;
        this.reset({ draft_id: null, row_version: 0, screen: this.constructor.EMPTY });
        this.isOpen = false;
    }

    reset(data) {
        this.clearTimer(this.timer);
        this.timer = null;
        this.setInfo(data);
        this.saved = data.screen;
        this.screen = EditorDraft.copy(data.screen);
        this.undoList = [];
        this.redoList = [];
        this.lastGroup = null;
        this.dirtySince = null;
        // 저장하지 못한 까닭 {type, fields: [{kind, id, prop, path?, code|message}]}. 없으면 null
        this.problem = null;
        // 보냈지만 답을 받지 못한 저장 [{id: save_id, screen, finish?}]. 그 가운데 하나가 서버에 저장됐을 수 있다. finish(앞의 화면)는 저장된 것을 알았을 때 할 일
        this.unanswered = [];
        this.failures = 0;
    }

    setInfo({ draft_id, row_version, base_hash, file_hash, is_applied, saved_dt, warnings }) {
        this.info = { draft_id, row_version, base_hash, file_hash, is_applied: is_applied === true, saved_dt, warnings: warnings ?? [] };
    }

    /** 새로 읽는다. 저장되지 않은 것은 버린다. 열지 못하면 까닭(denied|no_widgets|failed), 열었으면 '' */
    async open() {
        return this.runAlone(async () => {
            const response = await this.request('GET');
            if(response.status !== 200 || !response.data) return response.status === 404 ? 'denied' : response.errors?.[0]?.type === 'no_widgets' ? 'no_widgets' : 'failed';
            this.reset(response.data);
            this.isOpen = true;
            this.onEvent('open');
            return '';
        });
    }

    /** 저장이 끝나기를 기다렸다가, 저장을 멈춰 두고 run 을 한다. 서버에 닿지 못하면 'failed' */
    async runAlone(run) {
        this.isBusy = true;
        this.clearTimer(this.timer);
        this.timer = null;
        await this.saving;
        let reason;
        try {
            reason = await run();
        } catch (error) {
            reason = 'failed';
        }
        this.isBusy = false;
        this.schedule();
        this.onEvent('state');
        return reason;
    }

    /* 값 */

    static copy(value) {
        return value === undefined ? undefined : JSON.parse(JSON.stringify(value));
    }

    /** 견줄 때 쓰는 글자. 키의 순서와, PHP 가 구별하지 않는 [] 와 {} 는 같게 본다 */
    static text(value) {
        if(value === null || typeof value !== 'object') return JSON.stringify(value) ?? '';
        const keys = Object.keys(value);
        if(!keys.length) return '[]';
        if(Array.isArray(value)) return `[${value.map(EditorDraft.text).join()}]`;
        return `{${keys.sort().filter((key) => value[key] !== undefined).map((key) => `${JSON.stringify(key)}:${EditorDraft.text(value[key])}`).join()}}`;
    }

    static isSame(a, b) {
        return EditorDraft.text(a) === EditorDraft.text(b);
    }

    get isDirty() {
        return !EditorDraft.isSame(this.screen, this.saved);
    }

    /** 답을 받지 못한 저장이 있으면 서버의 초안이 무엇인지 모른다. 되돌려서 같아졌어도 다시 보낸다 */
    get needsSave() {
        return this.unanswered.length > 0 || this.isDirty;
    }

    /** 창을 닫으면 잃는 것이 있는지 */
    get hasUnsaved() {
        return this.saving !== null || this.needsSave;
    }

    get hasSections() {
        return this.screen.sections.length > 0;
    }

    widget(id) {
        return this.screen.widgets.find((widget) => widget.id === id);
    }

    section(id) {
        return this.screen.sections.find((section) => section.id === id);
    }

    /** 블록이 놓인 구역. 적지 않은 블록은 첫 구역, 구역이 없는 화면은 '' */
    sectionOf(widget) {
        return this.hasSections ? widget.section || this.screen.sections[0].id : '';
    }

    widgetsIn(sectionId) {
        return this.screen.widgets.filter((widget) => this.sectionOf(widget) === sectionId);
    }

    /** 화면에 나오는 차례의 구역 id. 구역이 없는 화면은 [''] */
    get sectionIds() {
        return this.hasSections ? this.screen.sections.map((section) => section.id) : [''];
    }

    newId() {
        const used = new Set([...this.screen.widgets, ...this.screen.sections].map((item) => item.id));
        const chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
        let id;
        do {
            id = chars[Math.floor(Math.random() * 26)];
            while(id.length < 7) id += chars[Math.floor(Math.random() * 36)];
        } while(used.has(id));
        return id;
    }

    /* 고치기. 모두 change() 를 지난다 */

    /** group 이 같은 입력이 이어지면(한 칸에 글자를 침) 되돌리기 한 번으로 묶는다 */
    change(edit, group = null) {
        const before = EditorDraft.copy(this.screen);
        edit(this.screen);
        if(EditorDraft.isSame(before, this.screen)) return;

        const isTyping = group !== null && group === this.lastGroup && this.now() - this.lastTime < 1000;
        if(!isTyping) {
            this.undoList.push(before);
            if(this.undoList.length > EditorDraft.HISTORY) this.undoList.shift();
        }
        this.redoList = [];
        this.lastGroup = group;
        this.lastTime = this.now();
        this.changed();
    }

    undo() {
        return this.step(this.undoList, this.redoList);
    }

    redo() {
        return this.step(this.redoList, this.undoList);
    }

    step(from, to) {
        if(!from.length) return false;
        to.push(this.screen);
        this.screen = from.pop();
        this.lastGroup = null;
        this.changed();
        return true;
    }

    setValue(target, name, value, group) {
        this.change(() => {
            if(value === undefined) delete target()[name];
            else target()[name] = value;
        }, group);
    }

    setSeo(name, value) {
        this.setValue(() => this.screen.seo, name, value, `seo.${name}`);
    }

    setSection(id, name, value) {
        this.setValue(() => this.section(id), name, value, `section.${id}.${name}`);
    }

    setWidget(id, name, value) {
        this.setValue(() => this.widget(id), name, value, `widget.${id}.${name}`);
    }

    /** group 은 되돌리기를 묶는 이름. null 이면 묶지 않는다 */
    setSetting(id, name, value, group = '') {
        this.setValue(() => this.settingsOf(id), name, value, group === null ? null : `settings.${id}.${name}.${group}`);
    }

    /** 여러 값을 한 번에. undefined 는 지운다. 되돌리기 한 번으로 함께 돌아간다 */
    setSettings(id, values) {
        this.change(() => {
            const settings = Object.assign(this.settingsOf(id), EditorDraft.copy(values));
            Object.keys(values).filter((name) => values[name] === undefined).forEach((name) => delete settings[name]);
        });
    }

    settingsOf(id) {
        const widget = this.widget(id);
        // PHP 의 빈 객체는 [] 로 올 수 있다. 배열에 넣은 이름 있는 값은 JSON 에서 사라진다
        if(!widget.settings || Array.isArray(widget.settings)) widget.settings = {};
        return widget.settings;
    }

    get canAdd() {
        return this.screen.widgets.length < EditorDraft.MAX_ITEMS;
    }

    get canAddSection() {
        return this.screen.sections.length < EditorDraft.MAX_ITEMS;
    }

    /** 끌어 놓은 자리(place {section, index}), 없으면 고른 블록 뒤, 고른 구역 끝, 아무것도 고르지 않았으면 마지막 구역 끝에 넣는다 */
    addWidget(component, settings, { type, id: selected } = {}, place = null) {
        if(!this.canAdd) return null;
        const id = this.newId();
        const near = type === 'widget' ? this.widget(selected) : null;
        const section = near ? this.sectionOf(near) : type === 'section' ? selected : this.sectionIds.at(-1);
        const to = place ?? { section, index: near ? this.widgetsIn(section).indexOf(near) + 1 : this.widgetsIn(section).length };
        this.change(() => this.place({ id, component, settings: EditorDraft.copy(settings) }, to.section, to.index));
        return id;
    }

    duplicateWidget(id) {
        const widget = this.widget(id);
        if(!widget || !this.canAdd) return null;
        const copy = { ...EditorDraft.copy(widget), id: this.newId() };
        const section = this.sectionOf(widget);
        this.change(() => this.place(copy, section, this.widgetsIn(section).indexOf(widget) + 1));
        return copy.id;
    }

    removeWidget(id) {
        this.change((screen) => { screen.widgets = screen.widgets.filter((widget) => widget.id !== id); });
    }

    /** 끌기와 버튼·키보드가 함께 쓴다. index 는 그 블록을 뺀 구역 안의 자리 */
    moveWidget(id, section, index) {
        const widget = this.widget(id);
        // 구역의 블록이 배열에서 이어져 있지 않으면, 제자리에 놓아도 배열의 차례는 바뀔 수 있다
        if(section === this.sectionOf(widget) && index === this.widgetsIn(section).indexOf(widget)) return;
        this.change((screen) => {
            const from = this.sectionOf(widget);
            screen.widgets.splice(screen.widgets.indexOf(widget), 1);
            this.place(widget, section, index, from);
        });
    }

    /** 배열의 차례가 화면의 차례다. 빈 구역이면 앞 구역들의 블록 뒤에 둔다 */
    place(widget, section, index, from = null) {
        const list = this.screen.widgets;
        const inside = this.widgetsIn(section);
        if(section !== '' && section !== from) widget.section = section;
        let position;
        if(index < inside.length) position = list.indexOf(inside[index]);
        else if(inside.length) position = list.indexOf(inside.at(-1)) + 1;
        else {
            const before = this.sectionIds.slice(0, this.sectionIds.indexOf(section));
            position = list.reduce((last, item, i) => (before.includes(this.sectionOf(item)) ? i + 1 : last), 0);
        }
        list.splice(position, 0, widget);
    }

    /** 한 칸 옮긴다. 구역의 끝에서는 옆 구역으로 넘어간다. 옮긴 자리 {section, index}, 더 갈 곳이 없으면 null */
    moveWidgetBy(id, step) {
        const section = this.sectionOf(this.widget(id));
        const index = this.widgetsIn(section).findIndex((widget) => widget.id === id);
        let to = { section, index: index + step };
        if(to.index < 0 || to.index >= this.widgetsIn(section).length) {
            const next = this.sectionIds[this.sectionIds.indexOf(section) + step];
            if(next === undefined) return null;
            to = { section: next, index: step > 0 ? 0 : this.widgetsIn(next).length };
        }
        this.moveWidget(id, to.section, to.index);
        return to;
    }

    /** 구역을 적지 않은 블록은 첫 구역의 것이다. 구역의 차례가 바뀌기 전에 적어 둔다 */
    fixSections() {
        this.screen.widgets.forEach((widget) => { if(!widget.section) widget.section = this.sectionOf(widget); });
    }

    /** 끌어 놓은 자리(index), 없으면 afterId 의 뒤, 그것도 없으면 끝에 넣는다 */
    addSection(afterId = null, index = null) {
        if(!this.canAddSection) return null;
        const id = this.newId();
        const after = this.screen.sections.findIndex((section) => section.id === afterId);
        const to = index ?? (after < 0 ? this.screen.sections.length : after + 1);
        this.change((screen) => {
            if(to === 0 && this.hasSections) this.fixSections();
            screen.sections.splice(to, 0, { id });
        });
        return id;
    }

    /** 안의 블록도 함께 지운다 */
    removeSection(id) {
        this.change((screen) => {
            this.fixSections();
            screen.sections = screen.sections.filter((section) => section.id !== id);
            screen.widgets = screen.widgets.filter((widget) => widget.section !== id);
        });
    }

    moveSectionBy(id, step) {
        const to = this.sectionIds.indexOf(id) + step;
        if(to < 0 || to >= this.screen.sections.length) return null;
        this.moveSection(id, to);
        return { index: to };
    }

    /** index 는 그 구역을 뺀 자리 */
    moveSection(id, index) {
        const from = this.sectionIds.indexOf(id);
        if(from === index) return;
        this.change((screen) => {
            this.fixSections();
            screen.sections.splice(index, 0, ...screen.sections.splice(from, 1));
        });
    }

    /* 저장 */

    /** 다른 사람의 저장이나 바뀐 파일과 부딪히면 새로 읽을 때까지 저장하지 않는다 */
    get isLocked() {
        return this.constructor.LOCKS.includes(this.problem?.type);
    }

    /** clean 고친 것 없음 | waiting 저장 전 | saving | saved | unsaved 저장하지 못함(problem) */
    get state() {
        if(this.problem) return 'unsaved';
        if(this.saving) return 'saving';
        if(this.needsSave) return 'waiting';
        return this.info.draft_id === null ? 'clean' : 'saved';
    }

    changed() {
        if(!this.isLocked) {
            // 한 번 거절된 값은 고쳤으니 다시 보내 본다. 서버에 닿지 못한 것은 닿을 때까지 알려 둔다
            if(this.problem && !['offline', 'server', 'denied'].includes(this.problem.type)) this.problem = null;
            this.schedule();
        }
        this.onEvent('change');
        this.onEvent('state');
    }

    schedule() {
        this.clearTimer(this.timer);
        this.timer = null;
        if(!this.needsSave) {
            // 되돌려서 저장된 값과 같아졌다
            this.dirtySince = null;
            if(!this.isLocked) this.problem = null;
            return;
        }
        this.dirtySince ??= this.now();
        // 저장은 한 번에 하나씩. 답이 오면 이어서 정한다
        if(this.saving || this.isLocked || this.isBusy) return;
        const delay = Math.max(0, Math.min(EditorDraft.IDLE, this.dirtySince + EditorDraft.MAX_WAIT - this.now()));
        this.timer = this.setTimer(() => this.save(), delay);
    }

    /** 지금 저장한다. 저장 중이면 그것을 기다린다 */
    save() {
        this.clearTimer(this.timer);
        this.timer = null;
        if(this.saving) return this.saving;
        if(!this.needsSave || this.isLocked || this.isBusy) return Promise.resolve();

        const fields = this.findErrors();
        if(fields.length) {
            this.problem = { type: 'invalid', fields };
            this.onEvent('state');
            return Promise.resolve();
        }

        this.dirtySince = null;
        const sent = EditorDraft.copy(this.screen);
        this.saving = this.send(sent).then(() => {
            this.saving = null;
            // 거절된 값을 그대로 다시 보내지 않는다. 닿지 못한 것은 fail() 이 다시 보낼 때를 정했다
            if(!this.problem || (!this.timer && !EditorDraft.isSame(this.screen, sent))) this.schedule();
            this.onEvent('state');
        });
        this.onEvent('state');
        return this.saving;
    }

    /** 저장할 것이 없거나 저장하지 못할 때까지. 저장하는 동안 친 글은 다음 저장으로 가므로 save() 한 번으로는 남을 수 있다 */
    async saveAll() {
        do await this.save();
        while(this.needsSave && !this.problem && !this.isBusy);
    }

    /** 저장 요청의 본문 */
    makeBody(sent, save_id) {
        const { draft_id, row_version, base_hash } = this.info;
        return { draft_id, row_version, base_hash, save_id, screen: sent };
    }

    /** 저장 요청의 번호. 답을 잃은 뒤 서버의 초안이 내가 보낸 것인지 안다. 같은 화면을 다시 보내면 같은 번호다 */
    makeSaveId(sent) {
        const random = () => Math.random().toString(36).slice(2, 12).padEnd(10, '0');
        return this.unanswered.find(({ screen }) => EditorDraft.isSame(screen, sent))?.id ?? random() + random();
    }

    async send(sent) {
        const id = this.makeSaveId(sent);
        let response;
        try {
            response = await this.request('PUT', this.makeBody(sent, id));
        } catch (error) {
            return this.fail('offline', sent, id);
        }

        if(response.status === 200 && response.data) return this.accept(response.data, sent);
        const type = response.errors?.[0]?.type;
        if(response.status === 409 && type === 'conflict' && await this.acceptUnanswered()) return;
        if(response.status === 409) return this.stop(this.constructor.LOCKS.includes(type) ? type : 'conflict');
        if(response.status === 413) return this.stop('too_large');
        if(response.status === 422) return this.stop('invalid', response.errors.map((error) => this.constructor.findField(error, sent)));
        if(response.status === 404 || response.status === 401) return this.stop('denied');
        if(response.status >= 500 || response.status === 200) return this.fail('server', sent, id);
        this.stop('refused');
    }

    /** 저장된 값을 받는다. 보낸 뒤에 사용자가 고친 것은 남긴다 */
    accept(data, sent) {
        const before = this.saved;
        this.setInfo(data);
        this.saved = data.screen;
        this.screen = this.constructor.merge(this.screen, sent, data.screen);
        this.problem = null;
        this.unanswered = [];
        this.failures = 0;
        this.onEvent('saved', before, this.saved);
    }

    /** 보낸 값에서 서버가 바꾸거나 뺀 것(정화한 HTML, 되돌린 값)만 옮긴다. 그 사이에 사용자가 고친 값은 그대로 둔다 */
    static merge(current, sent, saved) {
        if(EditorDraft.isSame(current, sent)) return EditorDraft.copy(saved);
        const merged = EditorDraft.copy(current);
        merged.widgets.forEach((widget) => {
            const find = (screen) => screen.widgets.find((item) => item.id === widget.id)?.settings ?? {};
            const was = find(sent);
            const now = find(saved);
            // PHP 의 빈 객체는 [] 로 올 수 있다
            const settings = { ...widget.settings };
            Object.keys({ ...was, ...now }).forEach((name) => {
                if(!EditorDraft.isSame(settings[name], was[name])) return;
                if(Object.hasOwn(now, name)) settings[name] = EditorDraft.copy(now[name]);
                else delete settings[name];
            });
            if(widget.settings || Object.keys(settings).length) widget.settings = settings;
        });
        return merged;
    }

    /**
     * 앞의 요청이 저장됐는데 답만 받지 못했으면 다음 저장은 자기 자신과 부딪힌다. 서버의 초안이 그때 보낸 번호면 이어서 쓴다.
     * 화면의 내용으로는 알 수 없다: 서버가 정화한 HTML 은 보낸 것과 다르다. 다른 사람의 저장이면 false
     */
    async acceptUnanswered() {
        if(!this.unanswered.length) return false;
        let response;
        try {
            response = await this.request('GET');
        } catch (error) {
            return false;
        }
        const sent = response.data?.draft_id ? this.unanswered.find(({ id }) => id === response.data.save_id) : null;
        if(!sent) return false;
        const before = this.screen;
        this.accept(response.data, sent.screen);
        sent.finish?.(before);
        return true;
    }

    /** 저장하지 못했다. 사용자가 고치거나(다음에 고칠 때 다시 보낸다) 새로 읽어야 풀린다. 고친 내용은 그대로 둔다 */
    stop(type, fields = []) {
        this.problem = { type, fields };
    }

    /** 서버에 닿지 못했다. 저절로 다시 보낸다 */
    fail(type, sent, id) {
        this.stop(type);
        if(!this.unanswered.some((item) => item.id === id)) this.unanswered.push({ id, screen: sent });
        const delay = EditorDraft.RETRY[Math.min(this.failures++, EditorDraft.RETRY.length - 1)];
        this.timer = this.setTimer(() => this.save(), delay);
    }

    /** 초안을 지우고 파일 값으로 돌아간다. 실패하면 까닭(conflict|failed 또는 open 의 까닭), 끝났으면 '' */
    async discard() {
        if(this.info.draft_id !== null || this.saving) {
            const reason = await this.runAlone(async () => {
                if(this.info.draft_id === null) return '';
                const response = await this.request('DELETE', { draft_id: this.info.draft_id, row_version: this.info.row_version });
                if(response.status === 409) this.stop('conflict');
                // 404 는 이미 버린 초안이거나 끊긴 로그인이다. 다시 열어 보면 안다
                return response.status === 409 ? 'conflict' : [200, 404].includes(response.status) ? '' : 'failed';
            });
            if(reason) return reason;
        }
        return this.open();
    }

    /* 틀린 값 */

    /** 보내기 전에 알 수 있는 것: 숫자. 나머지는 서버의 검사기가 본다 */
    findErrors() {
        const errors = [];
        this.screen.widgets.forEach((widget) => {
            const props = this.blocks[widget.component]?.props ?? {};
            Object.entries(widget.settings ?? {}).forEach(([prop, value]) => {
                const { type, min = -Infinity, max = Infinity } = props[prop] ?? {};
                if(type !== 'int') return;
                const code = !Number.isInteger(value) ? 'number' : value < min || value > max ? 'range' : '';
                if(code) errors.push({ kind: 'widget', id: widget.id, prop, code });
            });
        });
        return errors;
    }

    /** 서버의 errors[].param('widgets[3].settings.items[0].title')을 고칠 칸으로. 번호는 보낸 화면의 것이다. 칸 안의 칸이면 path('items[0].title')도 준다 */
    static findField({ param, msg }, sent) {
        const [, list, index, path] = /^(widgets|sections)\[(\d+)\]\.?(.*)$/s.exec(param ?? '') ?? [];
        const first = (text) => text.split(/[.[]/)[0];
        if(list) {
            const name = path.replace(/^settings\./, '');
            const prop = first(name);
            return { kind: list === 'widgets' ? 'widget' : 'section', id: sent[list][index]?.id ?? '', prop, message: msg, ...(name !== prop && { path: name }) };
        }
        return { kind: 'screen', id: '', prop: param?.startsWith('seo.') ? first(param.slice(4)) : '', message: msg };
    }

    /* 바깥에서 쓰는 값 */

    /** 두 화면의 차이를 미리보기에서 어떻게 다시 그릴지. 블록의 settings 만 다르면 그 블록만 */
    static diff(before, after) {
        const frame = (screen) => [screen.sections, screen.widgets.map((widget) => ({ ...widget, settings: null }))];
        if(!EditorDraft.isSame(frame(before), frame(after))) return { reload: true, widgets: [] };
        return { reload: false, widgets: after.widgets.filter((widget, index) => !EditorDraft.isSame(widget.settings, before.widgets[index].settings)).map((widget) => widget.id) };
    }

    /** resource_export 의 화면 JSON 과 같은 모양. 아직 저장되지 않은 것도 넣는다 */
    toJson({ platform, class: name, method }) {
        return `${JSON.stringify({ format: 1, platform, class: name, method, base_hash: this.info.base_hash, screen: this.screen }, null, 4)}\n`;
    }

    getFileName({ platform, class: name, method }) {
        return `${platform}-${name}-${method}.json`;
    }
}
