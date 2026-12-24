/**
 * 시각 빌더의 사이트 공통 모양 (빌더-232): 토큰의 입력과 기준값, 메뉴·바닥글, 저장하는 값의 모양
 * 실행: npm run test:js
 */
const test = require('node:test');
const assert = require('node:assert');
const { Node, load, plain } = require('./support/editor-dom');

const { EditorDraft, Draft, Tree, Panel, Preview } = load('EditorDraft', 'EditorPreview', 'EditorList', 'EditorLink', 'EditorPanel', 'EditorSite');

const TOKENS = { color: { primary: '#5055d8', text: '#5b5f70' }, font: { family: 'Inter, sans-serif', h1: { base: '2rem', lg: '3rem' } }, space: { sm: '1rem' }, radius: { base: '4px' } };
const LINK = { type: 'object', props: { text: { type: 'lang', required: true }, url: { type: 'string', required: true }, new_tab: { type: 'bool', default: false }, access: { type: 'mixed' } } };
const NAV = {
    menu: { props: { logo: { type: 'string' }, links: { type: 'list', items: LINK } }, labels: { logo: { label: '로고' }, links: { label: '링크', item: '링크', props: { text: { label: '글자' } } } }, controls: {} },
    footer: { props: { html: { type: 'string' } }, labels: { html: { label: '글' } }, controls: {} },
};
const SCREEN = {
    theme: { color: { primary: '#123456', text: '#5b5f70' }, font: { family: 'Inter, sans-serif', h1: '2rem' }, space: { sm: '1rem' }, radius: { base: '4px' } },
    nav: { menu: { logo: '', links: [{ text: '홈', url: '/home' }, { text: '회원', url: '/m', access: 'member' }] }, footer: { html: '<p>글</p>' } },
};
const names = (group) => Object.fromEntries(Object.keys(TOKENS[group]).map((name) => [name, `${group}-${name}`]));
const TEXT = new Proxy({
    tokens: Object.fromEntries(Object.keys(TOKENS).map((group) => [group, names(group)])), token_help: {}, parts: { color: '색', font: '글꼴', space: '여백', radius: '모서리', menu: '위 메뉴', footer: '바닥글' },
    contrast: '{background} 위에서 {ratio}', error_makeColor: '색 안내', groups: {}, item_name: '{name} {n}: {text}', item_add: '{name} 추가', live_removed: '', live_moved: '',
}, { get: (target, name) => target[name] ?? `<${String(name)}>` });

async function open(data = {}) {
    let panel = null;
    const sent = [];
    const answer = { draft_id: null, row_version: 0, base_hash: 'h', screen: SCREEN, warnings: [], readonly: {}, ...data };
    const draft = new Draft({
        request: async (method, body) => {
            if(method === 'GET') return { status: 200, data: plain(answer), errors: [] };
            sent.push(plain(body.screen));
            const screen = plain(body.screen);
            if(screen.nav) screen.nav.footer.html = screen.nav.footer.html.replace(/<script>.*<\/script>/, '');
            return { status: 200, data: { ...plain(answer), draft_id: 3, row_version: sent.length, screen }, errors: [] };
        },
        setTimer: () => 1, clearTimer() {}, onEvent: (name) => { if(name === 'change') panel?.refresh(); },
    });
    panel = new Panel({ root: Object.assign(new Node('div'), { isRoot: true }), title: new Node('h2'), draft, fields: { theme: TOKENS, nav: NAV }, text: TEXT, getName: ({ id }) => TEXT.parts[id], announce() {} });
    await draft.open();
    const find = (name) => panel.fields.find((field) => field.name === name);
    const type = (input, value) => { input.focus(); input.value = value; input.fire('input'); };
    return { draft, panel, sent, find, type, inputs: (name) => find(name).box.all.filter((node) => ['input', 'textarea'].includes(node.tag)), reset: (name) => find(name).box.all.find((node) => node.matches('.editor-reset')) };
}

test('색은 글자 칸과 견본이 서로 맞고, 기준값으로 돌리고, 되돌릴 수 있다', async () => {
    const { draft, panel, inputs, type, reset } = await open();
    panel.show({ type: 'theme', id: 'color' });
    const read = () => draft.screen.theme.color.primary;
    const [first, second] = inputs('primary');
    const [text, swatch] = first.type === 'color' ? [second, first] : [first, second];
    assert.deepEqual([text.value, swatch.value], ['#123456', '#123456']);

    type(text, ' #ABC ');
    assert.deepEqual([read(), swatch.value], ['#ABC', '#aabbcc']);
    type(swatch, '#ff0000');
    assert.deepEqual([read(), text.value], ['#ff0000', '#ff0000']);

    assert.equal(reset('primary').getAttribute('aria-disabled'), 'false');
    reset('primary').click();
    assert.deepEqual([read(), text.value, reset('primary').getAttribute('aria-disabled')], ['#5055d8', '#5055d8', 'true']);
    draft.undo();
    assert.equal(read(), '#ff0000');
    assert.equal(draft.screen.theme.color.text, '#5b5f70');
});

test('길이는 폭마다 나누고, 넓은 화면을 비우면 하나로 돌아간다', async () => {
    const { draft, panel, inputs, type, reset } = await open();
    panel.show({ type: 'theme', id: 'font' });
    const read = () => plain(draft.screen.theme.font.h1);
    const [base, lg] = inputs('h1');
    assert.deepEqual([base.value, lg.value], ['2rem', '']);
    type(lg, '4rem');
    assert.deepEqual(read(), { base: '2rem', lg: '4rem' });
    type(base, '1rem');
    assert.deepEqual(read(), { base: '1rem', lg: '4rem' });
    type(lg, '');
    assert.equal(read(), '1rem');
    reset('h1').click();
    assert.deepEqual([read(), base.value, lg.value], [{ base: '2rem', lg: '3rem' }, '2rem', '3rem']);
    // 기준값을 고쳐도 다음에 기준값으로 돌릴 수 있다
    type(lg, '9rem');
    assert.deepEqual(TOKENS.font.h1, { base: '2rem', lg: '3rem' });
});

test('비운 칸도 키를 남긴다. 키가 빠지면 적용할 때 파일의 값이 지워진다', async () => {
    const { draft, panel, inputs, type } = await open();
    panel.show({ type: 'nav', id: 'menu' });
    type(inputs('logo')[0], '/a.png');
    type(inputs('logo')[0], '');
    assert.equal(draft.screen.nav.menu.logo, '');
    draft.set('nav', 'menu', 'links', undefined);
    assert.equal(draft.screen.nav.menu.links, '');
});

test('링크를 옮기고 지워도 access 는 그 링크를 따라간다', async () => {
    const { draft, panel, find } = await open();
    panel.show({ type: 'nav', id: 'menu' });
    const press = (action) => find('links').box.all.find((node) => node.getAttribute?.('aria-label')?.endsWith(`<${action}>`)).click();
    const [home, member] = SCREEN.nav.menu.links;
    press('down');
    assert.deepEqual(plain(draft.screen.nav.menu.links), [member, home]);
    draft.undo();
    press('remove');
    assert.deepEqual(plain(draft.screen.nav.menu.links), [member]);
});

test('저장: 서버가 걸러 낸 바닥글만 받아 오고, 토큰은 보낸 그대로 둔다', async () => {
    const { draft, sent } = await open();
    draft.set('nav', 'footer', 'html', '<p>a</p><script>1</script>');
    draft.set('theme', 'color', 'primary', '#FFF');
    await draft.save();
    assert.equal(sent.length, 1);
    assert.deepEqual(Object.keys(sent[0]), ['theme', 'nav']);
    assert.equal(draft.screen.nav.footer.html, '<p>a</p>');
    assert.equal(draft.screen.theme.color.primary, '#FFF');
});

test('저장하는 동안 고친 바닥글은 서버의 답이 덮지 않는다', () => {
    const at = (html) => ({ theme: {}, nav: { footer: { html } } });
    assert.equal(Draft.merge(at('더 친 글'), at('보낸 글'), at('걸러진 글')).nav.footer.html, '더 친 글');
    assert.equal(Draft.merge(at('보낸 글'), at('보낸 글'), at('걸러진 글')).nav.footer.html, '걸러진 글');
});

test('서버의 오류를 고칠 칸으로', () => {
    const find = (param) => plain(Draft.findField({ param, msg: 'm' }));
    assert.deepEqual(find('theme.color.primary-soft'), { kind: 'theme', id: 'color', prop: 'primary-soft', message: 'm' });
    assert.deepEqual(find('nav.menu.links[2].url'), { kind: 'nav', id: 'menu', prop: 'links', message: 'm', path: 'links[2].url' });
    assert.deepEqual(find('nav.menu.links[2]'), { kind: 'nav', id: 'menu', prop: 'links', message: 'm', path: 'links[2]' });
    assert.equal(find('format').kind, 'screen');
    assert.equal(find(undefined).message, 'm');
});

test('틀린 색은 그 칸에 우리말 안내가 나온다', async () => {
    const { panel, find } = await open();
    panel.show({ type: 'theme', id: 'color' });
    panel.showErrors([{ kind: 'theme', id: 'color', prop: 'primary', message: 'not a colour' }]);
    assert.equal(find('primary').error.textContent, '색 안내');
    assert.equal(find('text').error.textContent, '');
    panel.showErrors([]);
    assert.equal(find('primary').error.textContent, '');
});

test('흐린 글자는 그 색의 칸과 위 알림에 사용자의 말로', async () => {
    const warning = { path: 'theme.color.text', message: 'contrast on color.primary is 1.23, under 4.5 (WCAG AA)' };
    const { panel, find } = await open({ warnings: [warning] });
    panel.show({ type: 'theme', id: 'color' });
    const note = (name) => find(name).box.all.find((node) => node.matches('.editor-contrast')).textContent;
    assert.deepEqual([note('text'), note('primary')], ['color-primary 위에서 1.23', '']);
    assert.equal(panel.explainWarning(warning), 'color-text: color-primary 위에서 1.23');
    assert.equal(panel.explainWarning({ path: 'nav.menu', message: 'x' }), 'nav.menu: x');
});

test('파일에서 계산하는 설정은 까닭과 지금 값만 보인다', async () => {
    const { draft, panel } = await open({ screen: { theme: SCREEN.theme }, readonly: { nav: { problems: ['web_nav_config.php:3: computed'], value: { menu: { logo: '/logo.png', links: [] } } } } });
    panel.show({ type: 'nav', id: 'menu' });
    assert.match(panel.root.textContent, /web_nav_config\.php:3: computed/);
    assert.equal(panel.root.all.filter((node) => node.matches('.editor-reset') || (node.tag === 'input' && !node.readOnly && !node.disabled)).length, 0);
    draft.set('theme', 'color', 'primary', '#ffffff');
    await draft.save();
    assert.deepEqual(Object.keys(plain(draft.screen)), ['theme']);
});

test('내려받는 JSON 은 resource_apply web _site 가 받는 모양이다', async () => {
    const { draft } = await open();
    assert.equal(draft.getFileName({ platform: 'web', class: 'home', method: 'index' }), 'web-site.json');
    assert.deepEqual(JSON.parse(draft.toJson({ platform: 'web' })), { format: 1, platform: 'web', base_hash: 'h', site: SCREEN });
    assert.equal(new EditorDraft({ request() {} }).getFileName({ platform: 'web', class: 'home', method: 'index' }), 'web-home-index.json');
});

test('고칠 곳의 목록: 고른 것과 틀린 곳을 알리고, 키보드로 누르면 속성으로 간다', () => {
    const picked = [];
    let entered = 0;
    const root = new Node('ul');
    const tree = new Tree({ root, text: TEXT, onSelect: (item) => { picked.push(item.id); tree.render([{ kind: 'nav', id: 'footer' }]); }, onEnter: () => { entered++; } });
    tree.select({ type: 'theme', id: 'color' });
    const buttons = root.all.filter((node) => node.tag === 'button');
    assert.deepEqual(buttons.map((node) => node.textContent), Object.values(TEXT.parts));
    buttons[4].fire('click', { detail: 0 });
    buttons[1].fire('click', { detail: 1 });
    assert.deepEqual([picked, entered], [['color', 'menu', 'font'], 1]);
    assert.deepEqual(buttons.map((node) => node.getAttribute('aria-current')), ['false', 'true', 'false', 'false', 'false', 'false']);
    assert.deepEqual(buttons.map((node) => node.getAttribute('data-error') !== null), [false, false, false, false, false, true]);
});

test('미리보기는 고른 페이지를 사이트 초안으로 연다', () => {
    // 다시 읽기(EditorPreview.reload)는 인자 없이 부른다
    const preview = (draftId) => Object.assign(Object.create(Preview.prototype), { info: { site: 'http://x', class: 'about', method: 'index' }, draftId });
    assert.equal(preview(null).getUrl(), 'http://x/about/index');
    assert.equal(preview(3).getUrl(), 'http://x/about/index?site_draft=3');
});
