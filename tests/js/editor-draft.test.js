/**
 * 시각 빌더의 초안 (빌더-220): 한 번에 하나씩 저장하고, 저장하는 동안과 실패한 뒤에도 친 글을 잃지 않는다
 * 실행: npm run test:js. 서버는 아래 Server 가, 시간은 Clock 이 흉내 낸다
 */
const test = require('node:test');
const assert = require('node:assert');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const EditorDraft = vm.runInNewContext(`${fs.readFileSync(path.join(__dirname, '../../public/assets/builder/js/editor/EditorDraft.js'), 'utf8')}; EditorDraft`);
const copy = (value) => JSON.parse(JSON.stringify(value));
const settle = async () => { for(let i = 0; i < 30; i++) await Promise.resolve(); };

const SCREEN = {
    seo: { title: '소개' },
    sections: [{ id: 'intro' }, { id: 'story' }],
    widgets: [
        { id: 'a', component: 'block.text', settings: { title: '가', html: '<p>본문</p>' } },
        { id: 'b', component: 'block.text', section: 'story', settings: { title: '나' } },
        { id: 'c', component: 'block.repeat', section: 'story', settings: { columns: 3, items: [{ title: 'x' }] } },
    ],
};

class Clock {
    time = 0;
    timers = new Map();
    count = 0;
    /** ms 만큼 흐르게 한다. 그 사이의 타이머와 이어지는 약속까지 끝낸다 */
    async pass(ms) {
        await settle();
        const end = this.time + ms;
        for(;;) {
            const next = [...this.timers].filter(([, timer]) => timer.at <= end).sort((a, b) => a[1].at - b[1].at)[0];
            if(!next) break;
            this.timers.delete(next[0]);
            this.time = next[1].at;
            next[1].run();
            await settle();
        }
        this.time = end;
        await settle();
    }
}

/** 실제 API 처럼 draft_id·row_version 이 맞을 때만 저장한다 */
class Server {
    row = null;
    log = [];
    /** 다음 PUT 들을 다르게 답한다: 'offline' | 'lost'(저장하고 답만 잃음) | {status, errors} */
    plan = [];
    gate = null;
    running = 0;
    data() {
        return { draft_id: this.row?.id ?? null, row_version: this.row?.version ?? 0, save_id: this.row?.saveId ?? null, base_hash: 'h', file_hash: 'h', is_applied: this.isApplied, saved_dt: null, screen: copy(this.row?.screen ?? SCREEN), warnings: [] };
    }
    save(screen, saveId) {
        this.row = { id: this.row?.id ?? 7, version: (this.row?.version ?? 0) + 1, screen: copy(screen), saveId };
    }
    async request(method, body) {
        this.log.push([method, body && copy(body)]);
        this.running++;
        assert.ok(this.running === 1, '요청이 겹쳤다');
        await this.gate;
        this.running--;
        if(method === 'GET') return { status: 200, data: this.data(), errors: [] };
        const isMine = body.draft_id === (this.row?.id ?? null) && body.row_version === (this.row?.version ?? 0);
        if(method === 'DELETE') {
            if(!isMine) return { status: 409, errors: [{ type: 'conflict' }] };
            this.row = null;
            return { status: 200, errors: [] };
        }
        const plan = this.plan.shift();
        if(plan === 'offline') throw new TypeError('offline');
        if(plan?.status) return { errors: [], ...plan };
        if(!isMine) return { status: 409, errors: [{ type: 'conflict' }] };
        const screen = copy(body.screen);
        screen.widgets.forEach((widget) => { if(widget.settings.html) widget.settings.html = widget.settings.html.replace(/<script>.*?<\/script>/g, ''); });
        this.save(screen, body.save_id);
        if(plan === 'lost') throw new TypeError('lost');
        return { status: 200, data: this.data(), errors: [] };
    }
    get puts() {
        return this.log.filter(([method]) => method === 'PUT').map(([, body]) => body);
    }
}

async function start() {
    const clock = new Clock();
    const server = new Server();
    const events = [];
    const draft = new EditorDraft({
        request: (...input) => server.request(...input),
        blocks: { 'block.repeat': { props: { columns: { type: 'int', min: 1, max: 6 } } } },
        onEvent: (name) => events.push(name),
        now: () => clock.time,
        setTimer: (run, delay) => { clock.timers.set(++clock.count, { run, at: clock.time + delay }); return clock.count; },
        clearTimer: (id) => clock.timers.delete(id),
    });
    assert.strictEqual(await draft.open(), '');
    return { clock, server, draft, events };
}
const titles = (draft) => copy(draft.screen.widgets.map((widget) => widget.settings.title ?? null));
const ids = (draft) => draft.screen.widgets.map((widget) => widget.id).join('');

test('파일에 적용된 초안인지는 서버의 답을 따른다', async () => {
    const { clock, server, draft } = await start();
    assert.strictEqual(draft.info.is_applied, false);
    draft.setSetting('a', 'title', '적용');
    server.isApplied = true;
    await clock.pass(600);
    assert.strictEqual(draft.info.is_applied, true);
});

test('여는 것만으로는 저장하지 않고, 고친 뒤 멈추면 한 번 저장한다', async () => {
    const { clock, server, draft } = await start();
    await clock.pass(60000);
    assert.strictEqual(server.puts.length, 0);
    assert.strictEqual(draft.state, 'clean');

    draft.setSetting('a', 'title', '가나');
    await clock.pass(300);
    draft.setSetting('a', 'title', '가나다');
    await clock.pass(300);
    assert.strictEqual(server.puts.length, 0);
    assert.strictEqual(draft.state, 'waiting');
    await clock.pass(300);
    assert.deepStrictEqual(server.puts.map((body) => [body.draft_id, body.row_version, body.base_hash]), [[null, 0, 'h']]);
    assert.strictEqual(draft.state, 'saved');
    assert.strictEqual(draft.hasUnsaved, false);

    draft.setSetting('a', 'title', '라');
    await clock.pass(600);
    assert.deepStrictEqual([server.puts[1].draft_id, server.puts[1].row_version], [7, 1]);
});

test('쉬지 않고 쳐도 3초마다 저장한다', async () => {
    const { clock, server, draft } = await start();
    for(let i = 0; i < 40; i++) {
        draft.setSetting('a', 'title', `글${i}`);
        await clock.pass(200);
    }
    assert.strictEqual(server.puts.length, 2);
});

test('저장하는 동안 친 글은 남고, 답이 온 뒤 이어서 저장한다', async () => {
    const { clock, server, draft } = await start();
    let open;
    server.gate = new Promise((resolve) => { open = resolve; });
    draft.setSetting('a', 'html', '<p>글</p><script>x</script>');
    await clock.pass(600);
    assert.strictEqual(draft.state, 'saving');
    draft.setSetting('a', 'title', '저장 중에 침');
    // 다시 저장 버튼을 눌러도 겹치지 않는다
    draft.save();
    await clock.pass(5000);
    assert.strictEqual(server.puts.length, 1);
    assert.strictEqual(draft.hasUnsaved, true);
    open();
    await clock.pass(0);
    assert.strictEqual(draft.widget('a').settings.title, '저장 중에 침');
    // 서버가 정화한 값은 받는다
    assert.strictEqual(draft.widget('a').settings.html, '<p>글</p>');
    await clock.pass(600);
    assert.strictEqual(server.row.screen.widgets[0].settings.title, '저장 중에 침');
    assert.strictEqual(draft.state, 'saved');
});

test('다른 사람이 먼저 저장했으면 멈추고, 고친 것은 새로 읽을 때까지 남는다', async () => {
    const { clock, server, draft } = await start();
    draft.setSetting('a', 'title', '내 것');
    await clock.pass(600);
    server.save({ ...SCREEN, seo: { title: '남의 것' } });
    draft.setSetting('a', 'title', '내 것 2');
    await clock.pass(600);
    assert.strictEqual(draft.problem.type, 'conflict');
    const count = server.puts.length;
    draft.setSetting('a', 'title', '내 것 3');
    await clock.pass(60000);
    assert.strictEqual(server.puts.length, count);
    assert.strictEqual(draft.widget('a').settings.title, '내 것 3');
    assert.match(draft.toJson({ platform: 'web', class: 'about', method: 'index' }), /내 것 3/);
    assert.strictEqual(await draft.open(), '');
    assert.strictEqual(draft.screen.seo.title, '남의 것');
    assert.strictEqual(draft.state, 'saved');
});

test('첫 저장 전에 파일이 바뀌었으면 file_changed 로 멈춘다', async () => {
    const { clock, server, draft } = await start();
    server.plan = [{ status: 409, errors: [{ type: 'file_changed' }] }];
    draft.setSeo('title', '새 제목');
    await clock.pass(60000);
    assert.strictEqual(draft.problem.type, 'file_changed');
    assert.strictEqual(server.puts.length, 1);
    assert.strictEqual(draft.screen.seo.title, '새 제목');
});

test('네트워크가 끊기면 저절로 다시 보낸다', async () => {
    const { clock, server, draft } = await start();
    server.plan = ['offline', 'offline'];
    draft.setSeo('title', '새 제목');
    await clock.pass(600);
    assert.strictEqual(draft.problem.type, 'offline');
    assert.strictEqual(draft.hasUnsaved, true);
    await clock.pass(14000);
    assert.strictEqual(draft.state, 'saved');
    assert.strictEqual(server.row.screen.seo.title, '새 제목');
});

test('저장됐는데 답만 잃었으면 자기 저장과 부딪힌 것으로 보지 않는다', async () => {
    const { clock, server, draft } = await start();
    server.plan = ['lost'];
    draft.setSeo('title', '하나');
    await clock.pass(600);
    draft.setSeo('title', '둘');
    await clock.pass(5000);
    assert.strictEqual(draft.state, 'saved');
    assert.strictEqual(server.row.screen.seo.title, '둘');
});

test('서버가 정화해 보낸 것과 달라진 저장도 답만 잃었으면 자기 것이다', async () => {
    const { clock, server, draft } = await start();
    server.plan = ['lost', 'lost'];
    draft.setSetting('a', 'html', '<p>하나</p><script>1</script>');
    await clock.pass(600);
    draft.setSetting('a', 'title', '둘');
    await clock.pass(14000);
    assert.strictEqual(draft.state, 'saved');
    assert.deepStrictEqual([server.row.screen.widgets[0].settings.html, server.row.screen.widgets[0].settings.title], ['<p>하나</p>', '둘']);
    assert.strictEqual(draft.widget('a').settings.html, '<p>하나</p>');
});

test('답을 잃은 뒤 다른 사람이 같은 내용을 저장했으면 부딪힌 것이다', async () => {
    const { clock, server, draft } = await start();
    server.plan = ['lost'];
    draft.setSeo('title', '하나');
    await clock.pass(600);
    server.save(server.row.screen, 'someoneelse');
    draft.setSeo('title', '둘');
    await clock.pass(5000);
    assert.strictEqual(draft.problem.type, 'conflict');
});

test('답을 잃은 뒤 다른 사람이 저장했으면 부딪힌 것이다', async () => {
    const { clock, server, draft } = await start();
    server.plan = ['lost'];
    draft.setSeo('title', '하나');
    await clock.pass(600);
    server.save({ ...SCREEN, seo: { title: '남의 것' } });
    await clock.pass(5000);
    assert.strictEqual(draft.problem.type, 'conflict');
    assert.strictEqual(server.row.screen.seo.title, '남의 것');
});

test('413·422·404 는 그대로 다시 보내지 않고, 고치면 다시 보낸다', async () => {
    for(const [status, type] of [[413, 'too_large'], [422, 'invalid'], [404, 'denied'], [403, 'refused']]) {
        const { clock, server, draft } = await start();
        server.plan = [{ status, errors: [{ type: 'x', param: 'widgets[1].settings.items[0].title', msg: 'bad' }] }];
        draft.setSeo('title', '하나');
        await clock.pass(60000);
        assert.strictEqual(server.puts.length, 1, type);
        assert.strictEqual(draft.problem.type, type);
        assert.strictEqual(draft.screen.seo.title, '하나');
        if(status === 422) assert.deepStrictEqual(copy(draft.problem.fields), [{ kind: 'widget', id: 'b', prop: 'items', message: 'bad', path: 'items[0].title' }]);
        draft.setSeo('title', '둘');
        await clock.pass(600);
        assert.strictEqual(draft.state, 'saved', type);
    }
});

test('거절을 기다리는 동안 고친 것은 이어서 보낸다', async () => {
    const { clock, server, draft } = await start();
    let open;
    server.gate = new Promise((resolve) => { open = resolve; });
    server.plan = [{ status: 422, errors: [{ param: 'seo.title', msg: 'bad' }] }];
    draft.setSeo('title', '틀림');
    await clock.pass(600);
    draft.setSeo('title', '맞음');
    open();
    await clock.pass(600);
    assert.strictEqual(draft.state, 'saved');
    assert.strictEqual(server.row.screen.seo.title, '맞음');
});

test('범위를 벗어난 숫자는 보내지 않고 칸을 알려 준다', async () => {
    const { clock, server, draft } = await start();
    draft.setSetting('c', 'columns', 9);
    await clock.pass(600);
    assert.strictEqual(server.puts.length, 0);
    assert.deepStrictEqual(copy(draft.problem.fields), [{ kind: 'widget', id: 'c', prop: 'columns', code: 'range' }]);
    draft.undo();
    await clock.pass(600);
    assert.strictEqual(draft.state, 'clean');
});

test('버리면 저장 중이던 것을 기다렸다가 지우고 파일 값으로 돌아간다', async () => {
    const { clock, server, draft } = await start();
    let open;
    server.gate = new Promise((resolve) => { open = resolve; });
    draft.setSeo('title', '새 제목');
    await clock.pass(600);
    const done = draft.discard();
    open();
    assert.strictEqual(await done, '');
    await clock.pass(60000);
    assert.strictEqual(server.row, null);
    assert.strictEqual(draft.screen.seo.title, '소개');
    assert.strictEqual(draft.state, 'clean');
});

test('한 칸에 이어 친 글자는 되돌리기 한 번이고, 지운 블록은 되살아난다', async () => {
    const { clock, draft } = await start();
    for(const text of ['하', '하나', '하나둘']) {
        draft.setSetting('a', 'title', text);
        await clock.pass(100);
    }
    draft.removeWidget('b');
    assert.strictEqual(ids(draft), 'ac');
    draft.undo();
    assert.strictEqual(ids(draft), 'abc');
    draft.undo();
    assert.deepStrictEqual(titles(draft).slice(0, 2), ['가', '나']);
    assert.strictEqual(draft.undo(), false);
    draft.redo();
    assert.strictEqual(titles(draft)[0], '하나둘');
});

test('옮기기는 구역의 끝에서 옆 구역으로 넘어가고, 더 갈 곳이 없으면 그대로다', async () => {
    const { draft } = await start();
    assert.strictEqual(draft.moveWidgetBy('a', -1), null);
    assert.deepStrictEqual(copy(draft.moveWidgetBy('a', 1)), { section: 'story', index: 0 });
    assert.strictEqual(ids(draft), 'abc');
    draft.moveWidgetBy('a', 1);
    assert.strictEqual(ids(draft), 'bac');
    assert.deepStrictEqual(copy(draft.moveWidgetBy('b', -1)), { section: 'intro', index: 0 });
    assert.strictEqual(draft.sectionOf(draft.widget('b')), 'intro');
    assert.strictEqual(draft.moveWidgetBy('c', 1), null);
});

test('넣기·복제·구역: 고른 것 뒤에 들어가고 id 가 겹치지 않는다', async () => {
    const { draft } = await start();
    const added = draft.addWidget('block.text', { title: '새' }, { type: 'widget', id: 'a' });
    assert.match(added, /^[a-z][a-z0-9]{6}$/);
    assert.deepStrictEqual(titles(draft).slice(0, 2), ['가', '새']);
    const twin = draft.duplicateWidget('a');
    draft.setSetting(twin, 'title', '복제');
    assert.deepStrictEqual(titles(draft).slice(0, 3), ['가', '복제', '새']);

    // 구역을 적지 않은 블록은 첫 구역의 것이다. 구역의 차례를 바꿔도 따라다닌다
    draft.moveSectionBy('intro', 1);
    assert.strictEqual(draft.sectionOf(draft.widget('a')), 'intro');
    draft.removeSection('intro');
    assert.strictEqual(ids(draft), 'bc');
    draft.undo();
    assert.strictEqual(draft.screen.widgets.length, 5);
});

test('미리보기: settings 만 바뀌면 그 블록만, 나머지는 다시 읽는다', () => {
    const after = copy(SCREEN);
    after.widgets[1].settings.title = '바뀜';
    assert.deepStrictEqual(copy(EditorDraft.diff(SCREEN, after)), { reload: false, widgets: ['b'] });
    after.widgets[1].hide = 'base';
    assert.strictEqual(EditorDraft.diff(SCREEN, after).reload, true);
});
