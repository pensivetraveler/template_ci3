/**
 * 고객사 단계(PAGE_EDITOR=publish)의 편집: 블록의 바꿀 수 있는 값만 고치고 바로 게시한다 (docs/builder/v6-visual-builder.md 3-6, 9장 V9).
 * 저장·되돌리기·알림·위 막대는 화면 편집과 같은 것을 쓰고, 다른 부분만 startPageEditor() 가 common.EDITOR_PARTS 로 바꿔 끼운다.
 * 무엇을 바꿀 수 있는지는 서버가 정한다: 블록 정의의 props 에 고칠 수 있는 칸만 오고, 저장할 때 다시 본다.
 */

/** 화면은 같은 모양이다. 지금 게시의 번호를 알고 있다가 저장·게시할 때 보낸다 */
class EditorPublishDraft extends EditorDraft {
    /** published 다른 사람이 게시함 | other_stage 개발자 단계의 초안이 남아 있음 */
    static LOCKS = [...EditorDraft.LOCKS, 'published', 'other_stage'];

    reset(data) {
        super.reset(data);
        if(data.is_other_stage) this.stop('other_stage');
    }

    setInfo(data) {
        super.setInfo(data);
        this.info.published_id = data.published_id ?? 0;
        this.info.published_dt = data.published_dt ?? null;
        // 원본이 바뀌어 고를 값 [{id, name, type, value, base, file, message}] (서버의 Page_publish::findDrift)
        this.info.drift = data.drift ?? [];
        // 고칠 수 없는 블록과 까닭 {블록 id: 'lock'|'no_id'} (Page_publish::findClosed)
        this.info.closed = data.closed ?? {};
    }

    makeBody(sent, save_id) {
        return { ...super.makeBody(sent, save_id), published_id: this.info.published_id };
    }

    /**
     * 게시하거나(POST) 되돌린다(PUT). 저장이 끝난 뒤에 하고, 하는 동안에는 저장하지 않는다. 끝났으면 '', 아니면 까닭.
     * 게시한 뒤의 화면은 답으로 온다. 되돌릴 때 고치던 초안은 서버에 그대로 있다. 답을 기다리는 동안 고친 것은 남아 다음 초안이 된다
     */
    async publish(send, method, values) {
        await this.saveAll();
        if(method === 'POST' && (this.problem || this.needsSave)) return 'stopped';
        return this.runAlone(async () => {
            const before = EditorDraft.copy(this.screen);
            const { draft_id, row_version, base_hash, published_id } = this.info;
            const response = await send(method, { ...(method === 'POST' && { draft_id, row_version, base_hash }), published_id, ...values });
            if([200, 201].includes(response.status) && response.data) {
                const { screen } = this;
                this.reset(response.data);
                if(EditorDraft.isSame(screen, before)) this.onEvent('open');
                else {
                    // 되돌리기 한 번이면 게시한 화면이다. 치던 칸이 사라지지 않게 다시 열지 않는다
                    this.undoList = [this.screen];
                    this.screen = this.constructor.merge(screen, before, response.data.screen);
                    this.onEvent('change');
                }
                return '';
            }
            return this.readRefusal(response);
        });
    }

    readRefusal(response) {
        const type = response.errors?.[0]?.type;
        if(response.status === 409) {
            this.stop(this.constructor.LOCKS.includes(type) ? type : 'conflict');
            return 'stopped';
        }
        if(response.status === 422) return type === 'same' ? 'same' : 'invalid';
        return [401, 404].includes(response.status) ? 'denied' : 'failed';
    }

    /**
     * 원본이 바뀐 값 하나에 고른 것 {id, name, action: keep|discard} 을 초안에 저장한다. 끝났으면 '', 아니면 까닭.
     * 새 원본을 고른 것은 되돌리기로 돌아간다. 화면에 나오지 않던 값을 버린 것은 초안을 버려야 돌아온다
     */
    async choose(choice) {
        await this.saveAll();
        // 게시하는 중이면 저장하지 못한 글이 남는다
        if(this.problem || this.needsSave) return 'stopped';
        const type = this.info.drift.find((item) => item.id === choice.id && item.name === choice.name)?.type;
        const finish = (before) => {
            if(EditorDraft.isSame(before, this.screen)) return;
            // 이름표(id)가 없는 블록의 값은 다시 적을 수 없다. 그 값이 든 앞의 화면으로 돌아가면 저장되지 않는다
            this.undoList = type === 'position' ? [] : [...this.undoList, before];
            this.redoList = [];
            this.lastGroup = null;
        };
        return this.runAlone(async () => {
            const { draft_id, row_version, base_hash, published_id } = this.info;
            const sent = EditorDraft.copy(this.screen);
            const save_id = this.makeSaveId(sent);
            const response = await this.request('PUT', { draft_id, row_version, base_hash, save_id, published_id, choice }).catch(() => ({ status: 0 }));
            // 저장됐는지 모른다. 다음 저장이 알아본다
            if(response.status === 0 || response.status >= 500 || (response.status === 200 && !response.data)) this.unanswered.push({ id: save_id, screen: sent, finish });
            if(response.status !== 200 || !response.data) return this.readRefusal(response);
            const before = this.screen;
            this.accept(response.data, sent);
            finish(before);
            return '';
        });
    }
}

/** 고르기만 한다. 블록을 옮기거나 넣고 지우는 버튼이 화면에 없다 */
class EditorPublishTree extends EditorTree {
    /** 좁은 창은 한 번에 한 칸만 보이므로 누르면 바로 내용으로 간다. 화살표로 고르는 동안에는 목록에 머문다 */
    constructor(options) {
        super(options);
        options.root.addEventListener('click', (event) => {
            if(event.target.closest('[role="treeitem"]') && matchMedia('(max-width: 991.98px)').matches) this.onEnter();
        });
    }

    addTools() {}
    showTools() {}
    move() {}
    remove() {}
    duplicate() {}
}

class EditorPublishPanel extends EditorPanel {
    /** 바꿀 수 있는 칸(정의의 props)만. 나머지는 보여도 할 수 있는 일이 없다 */
    makeWidget(id) {
        const { draft, text } = this;
        // 블록 id 는 constructor 같은 이름도 된다
        const closed = Object.hasOwn(draft.info.closed, id) ? draft.info.closed[id] : '';
        if(closed) return [this.make('p', 'form-text', text[`closed_${closed}`])];
        const { component, settings } = draft.widget(id);
        const { props = {}, controls } = draft.blocks[component] ?? {};
        // 자료의 행으로 채우는 카드에 직접 적은 카드를 더하면 저장되지 않는다
        const isFromData = props.items !== undefined && (settings?.resource ?? '') !== '';
        const names = Object.keys(props).filter((name) => !(isFromData && name === 'items'));
        const groups = Object.entries(controls?.groups ?? {}).map(([group, list]) => [group, list.filter((name) => names.includes(name))]);
        const placed = groups.flatMap(([, list]) => list);
        groups.push(['advanced', names.filter((name) => !placed.includes(name))]);
        const parts = groups.filter(([, list]) => list.length).map(([group, list]) => this.makePart(text.groups[group] ?? group, list.map((name) => this.makeSetting(id, name)), group === 'advanced'));
        return isFromData ? [this.make('p', 'form-text', text.cards_from_data), ...parts] : parts;
    }

    explain(problem, field) {
        return problem.message === 'required key is missing' ? this.text.error_empty : super.explain(problem, field);
    }

    makeScreen() {
        return [this.make('p', 'form-text', this.text.pick_block)];
    }

    makeSection() {
        return this.makeScreen();
    }
}

/** 위 막대의 게시·이력과, 원본이 바뀐 값 고르기. tools 는 startPageEditor() 가 주는 것 */
function makePublishActions({ draft, info, text, fill, get, ask, request, showNotice, makeButton, goToField, getName }) {
    const send = (method, body) => request(method, body, info.publishes);
    const make = (tag, className, content = '') => Object.assign(document.createElement(tag), { className, textContent: content });

    async function run(method, values, done) {
        const reason = await draft.publish(send, method, values);
        // 번호가 있어야 열리는 화면은 어느 것을 보일지 모른다
        const view = info.sample ? [] : [['view_page', () => window.open(`${info.site}/${info.class}/${info.method}`, '_blank', 'noopener')]];
        if(reason === '') showNotice('done', text[done], view, 'success');
        // 그 밖의 까닭(stopped)은 저장 상태의 알림이 보여 준다
        else if(reason !== 'stopped') showNotice('publish', text[`publish_${reason}`], [], 'error');
    }

    async function publish() {
        // 막 친 글까지 저장하고 묻는다
        await draft.saveAll();
        if(draft.problem) {
            if(draft.problem.fields.length) goToField(draft.problem.fields[0]);
            return;
        }
        if(draft.info.draft_id === null) {
            ask('publish_none', [], { isClose: true });
            return;
        }
        const label = make('label', 'form-label d-block mt-4', text.memo);
        const memo = Object.assign(make('input', 'form-control form-control-sm'), { type: 'text', maxLength: 255, id: 'editor-memo' });
        label.htmlFor = memo.id;
        ask('publish', [['publish_action', () => run('POST', { memo: memo.value }, 'publish_done'), 'btn-primary']], { nodes: [label, memo] });
        memo.focus();
    }

    /** id 가 null 이면 처음 디자인 */
    function restore(id, name) {
        const values = { version: name, draft: draft.info.draft_id === null ? '' : `\n\n${text.restore_draft}` };
        ask('restore', [['restore', () => run('PUT', { publish_id: id, memo: fill('restore_memo', values) }, 'restore_done'), 'btn-primary']], { values });
    }

    function makeVersion(version) {
        const name = version.created_dt.slice(0, 16);
        const row = make('li', 'editor-version');
        const line = make('div', '', [name, version.name, version.changes ? fill('version_changes', { n: version.changes }) : text.version_original].filter(Boolean).join(' · '));
        if(version.memo) line.append(make('small', '', version.memo));
        row.append(line);
        if(version.is_current) row.append(make('span', 'badge bg-label-success', text.version_current));
        else {
            const button = makeButton('restore', () => restore(version.publish_id, name), 'btn-outline-primary');
            button.setAttribute('aria-label', `${text.restore}: ${name}`);
            row.append(button);
        }
        return row;
    }

    async function showVersions() {
        const status = make('p', 'form-text', text.image_loading);
        status.setAttribute('role', 'status');
        const list = make('ol', 'editor-versions');
        let next = null;
        let isLoading = false;
        const more = makeButton('image_more', () => load(), 'btn-outline-secondary');
        more.hidden = true;
        const original = makeButton('restore_original', () => restore(null, text.version_original), 'btn-text-secondary');
        original.hidden = true;
        ask('versions', [], { isClose: true, nodes: [status, list, more, original] });

        async function load() {
            if(isLoading) return;
            isLoading = true;
            let response;
            try {
                response = await send('GET', next === null ? {} : { before: next });
            } catch (error) {
                response = { status: 0 };
            }
            isLoading = false;
            if(response.status !== 200 || !response.data) {
                status.textContent = text.versions_failed;
                return;
            }
            const { versions } = response.data;
            list.append(...versions.map(makeVersion));
            next = response.data.next;
            more.hidden = next === null;
            // 지금 이미 처음 디자인이면 누를 것이 없다
            const current = versions.find((version) => version.is_current);
            if(current) original.hidden = current.changes === 0;
            status.textContent = list.childElementCount ? '' : text.versions_none;
        }
        await load();
    }

    /* 원본이 바뀐 값 */

    const getLabels = (name, component) => {
        // 지워진 블록은 무엇이었는지 모른다. 같은 이름의 칸을 가진 블록에서 이름을 빌린다
        const block = component ? info.blocks[component] : Object.values(info.blocks).find(({ labels }) => labels?.[name]?.label);
        return block?.labels?.[name] ?? {};
    };

    /** 값을 읽을 수 있는 글로. 본문은 꾸밈을 뺀 글만, 카드 목록은 카드마다 칸 이름과 값을 줄로 보인다 */
    function describe(value, { options, props }, isHtml) {
        if(value === null) return text.drift_unset;
        if(value === '' || value.length === 0) return text.drift_blank;
        if(typeof value === 'boolean') return text[value ? 'drift_on' : 'drift_off'];
        if(Array.isArray(value)) {
            const line = ([name, content]) => `${props?.[name]?.label ?? name}: ${describe(content, props?.[name] ?? {})}`;
            return value.map((item, index) => `${index + 1}. ${Object.entries(item).map(line).join('\n')}`).join('\n\n');
        }
        return isHtml ? new DOMParser().parseFromString(value, 'text/html').body.textContent : options?.[value] ?? String(value);
    }

    function makeDrift(item, choose) {
        const { id, name, type } = item;
        const component = draft.widget(id)?.component;
        const labels = getLabels(name, component);
        const title = `${component ? getName({ type: 'widget', id }) : text.drift_gone_block} · ${labels.label ?? name}`;
        const isHtml = info.blocks[component]?.controls?.inputs?.[name] === 'rich_text';
        let [mine, original] = [item.value, item.file].map((value) => describe(value, labels, isHtml));
        // 꾸밈만 다르면 글로는 구별되지 않는다
        if(isHtml && mine === original) [mine, original] = [item.value, item.file];

        const row = make('li', 'editor-drift');
        const list = make('dl', '');
        list.append(make('dt', '', text.drift_mine), make('dd', '', mine));
        if(component) list.append(make('dt', '', text.drift_file), make('dd', '', original));
        const buttons = make('div', 'editor-drift-buttons');
        const add = (label, run) => {
            const button = makeButton(label, run, 'btn-outline-primary');
            button.setAttribute('aria-label', `${text[label]}: ${title}`);
            buttons.append(button);
        };
        if(type === 'changed') add('drift_keep', () => choose(item, 'keep', title));
        if(type === 'invalid') {
            add('go_to_field', () => {
                get('dialog').close();
                goToField({ kind: 'widget', id, prop: name });
            });
        }
        add(type === 'changed' ? 'drift_original' : 'drift_discard', () => choose(item, 'discard', title));
        row.append(make('strong', '', title), make('p', '', text[`drift_${type}`]), list, buttons);
        return row;
    }

    function showDrift() {
        const status = make('p', 'form-text', '');
        status.setAttribute('role', 'status');
        const list = make('ul', 'editor-versions');
        let isBusy = false;
        const render = () => list.replaceChildren(...draft.info.drift.map((item) => makeDrift(item, choose)));
        render();
        ask('drift', [], { isClose: true, nodes: [status, list] });

        async function choose({ id, name }, action, title) {
            if(isBusy) return;
            isBusy = true;
            const index = draft.info.drift.findIndex((item) => item.id === id && item.name === name);
            // 답을 잃었던 것을 그사이 알아봤다. 이미 끝난 것이다
            if(index < 0) {
                isBusy = false;
                render();
                status.textContent = '';
                (list.children[0] ?? get('dialog-buttons')).querySelector('button').focus();
                return;
            }
            const reason = await draft.choose({ id, name, action });
            isBusy = false;
            // 까닭은 위의 알림이 보여 준다
            if(reason === 'stopped') get('dialog').close();
            if(reason) {
                status.textContent = text[reason === 'denied' ? 'publish_denied' : 'drift_failed'];
                return;
            }
            render();
            const { drift } = draft.info;
            status.textContent = `${fill(action === 'keep' ? 'drift_kept' : 'drift_discarded', { name: title })} ${drift.length ? fill('drift_left', { n: drift.length }) : text.drift_done}`;
            // 누른 버튼이 사라졌다. 다음 것으로, 더 없으면 닫기로 간다
            const row = list.children[Math.min(index, drift.length - 1)];
            (row ?? get('dialog-buttons')).querySelector('button').focus();
            // 초점은 버튼까지만 보이게 한다. 무엇을 고르는지(이름과 값)부터 보인다
            row?.scrollIntoView({ block: 'start' });
        }
    }

    return { publish, versions: showVersions, drift: showDrift };
}

common.EDITOR_PARTS = { Draft: EditorPublishDraft, Tree: EditorPublishTree, Panel: EditorPublishPanel, Drag: null, makeActions: makePublishActions, texts: 'publish' };
