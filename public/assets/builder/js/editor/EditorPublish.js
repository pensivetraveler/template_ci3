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
    }

    makeBody(sent) {
        return { ...super.makeBody(sent), published_id: this.info.published_id };
    }

    /**
     * 게시하거나(POST) 되돌린다(PUT). 저장이 끝난 뒤에 하고, 하는 동안에는 저장하지 않는다. 끝났으면 '', 아니면 까닭.
     * 게시한 뒤의 화면은 답으로 온다. 되돌릴 때 고치던 초안은 서버에 그대로 있다
     */
    publish(send, method, values) {
        return this.runAlone(async () => {
            const { draft_id, row_version, base_hash, published_id } = this.info;
            const response = await send(method, { ...(method === 'POST' && { draft_id, row_version, base_hash }), published_id, ...values });
            if([200, 201].includes(response.status) && response.data) {
                this.reset(response.data);
                this.onEvent('open');
                return '';
            }
            const type = response.errors?.[0]?.type;
            if(response.status === 409) {
                this.stop(this.constructor.LOCKS.includes(type) ? type : 'conflict');
                return 'stopped';
            }
            if(response.status === 422) return type === 'same' ? 'same' : 'invalid';
            return [401, 404].includes(response.status) ? 'denied' : 'failed';
        });
    }
}

/** 고르기만 한다. 블록을 옮기거나 넣고 지우는 버튼이 화면에 없다 */
class EditorPublishTree extends EditorTree {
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
        const { props = {}, controls } = draft.blocks[draft.widget(id).component] ?? {};
        const names = Object.keys(props);
        const groups = Object.entries(controls?.groups ?? {}).map(([group, list]) => [group, list.filter((name) => names.includes(name))]);
        const placed = groups.flatMap(([, list]) => list);
        groups.push(['advanced', names.filter((name) => !placed.includes(name))]);
        return groups.filter(([, list]) => list.length).map(([group, list]) => this.makePart(text.groups[group] ?? group, list.map((name) => this.makeSetting(id, name)), group === 'advanced'));
    }

    makeScreen() {
        return [this.make('p', 'form-text', this.text.pick_block)];
    }

    makeSection() {
        return this.makeScreen();
    }
}

/** 위 막대의 게시·이력. tools 는 startPageEditor() 가 주는 것 */
function makePublishActions({ draft, info, text, fill, ask, request, showNotice, makeButton, goToField }) {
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
        await draft.save();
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

    return { publish, versions: showVersions };
}

common.EDITOR_PARTS = { Draft: EditorPublishDraft, Tree: EditorPublishTree, Panel: EditorPublishPanel, Drag: null, makeActions: makePublishActions, texts: 'publish' };
