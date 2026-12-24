/**
 * 시각 빌더의 글 편집기가 HTML 을 읽고 적는 규칙 (빌더-225, EditorRichText.js). quill 이 움직이는 것은 브라우저에서 본다
 * 실행: npm run test:js
 */
const test = require('node:test');
const assert = require('node:assert');
const { Quill, document, load, openPanel, plain, parseHtml } = require('./support/editor-dom.js');

const classes = load('EditorDraft', 'EditorLink', 'EditorRichText', 'EditorPanel');
const { EditorRichText } = classes;
const open = (html) => {
    const { ops, isLost } = EditorRichText.read(parseHtml(html));
    return { html: EditorRichText.toHtml(ops), isLost };
};
const paste = (html) => EditorRichText.toHtml(EditorRichText.read(parseHtml(html), true, 'http://localhost/app').ops);

test('버튼으로 만드는 모양은 그대로 읽고 그대로 적는다', () => {
    [
        '<p>가</p><p><br></p><p>나</p>',
        '<h2>제목</h2><p><strong>굵게<em>둘</em></strong> <u>밑</u><s>취</s><sup>2</sup><sub>3</sub></p>',
        '<ul><li>가</li><li><strong>나</strong></li></ul><ol><li>다</li></ol>',
        '<blockquote><p>가</p><p>나</p></blockquote><p>a &lt;b&gt; &amp; &quot;c&quot;</p>',
        '<p><a href="/about">안<strong>쪽</strong></a> <a href="https://a.kr/?a=1&amp;b=2" target="_blank" rel="noreferrer noopener">밖</a></p>',
        '<pre>a  b\n\nc</pre>',
        '<p><span style="color:#ff0000">빨강</span><img src="/a.png" alt="설명" width="30"></p>',
        '',
    ].forEach((html) => assert.deepStrictEqual(open(html), { html, isLost: false }, html));
});

test('적는 법만 다른 HTML 은 뜻이 같은 것으로 본다', () => {
    [
        ['<p><b>가</b><i>나</i><strike>다</strike></p>', '<p><strong>가</strong><em>나</em><s>다</s></p>'],
        ['\n<p>\n  가\n  나 </p>\n', '<p>가 나</p>'],
        ['<p>가<br></p>', '<p>가</p>'],
        ['글만', '<p>글만</p>'],
        ['<blockquote>가</blockquote>', '<blockquote><p>가</p></blockquote>'],
        ['<p><span style="color:rgb(255, 0, 0);">가</span></p>', '<p><span style="color:#ff0000">가</span></p>'],
        ['<p><br></p>', ''],
    ].forEach(([html, expected]) => assert.deepStrictEqual(open(html), { html: expected, isLost: false }, html));
});

test('담지 못하는 모양이 있으면 알린다: 사람이 바꾸기를 누르기 전에는 고치지 않는다', () => {
    [
        '<p>상호<br>주소</p>', '<p class="ql-align-center">가</p>', '<ul><li>가<ul><li>나</li></ul></li></ul>', '<p><span style="text-align:center">가</span></p>',
        '<ul><li>가</li></ul><ul><li>나</li></ul>', '<div>가</div>', '<table><tbody><tr><td>가</td></tr></tbody></table>', '<p><a href="tel:01012345678">전화</a></p>',
        '<blockquote><h2>가</h2></blockquote>', '<ul><li><p>가</p></li></ul>', '<pre><code>a</code></pre>', '<p>가<br><br>나</p>', '<p><br><br></p>', '<p><a href="about">가</a></p>', '<p onclick="x()">가</p>',
    ].forEach((html) => assert.strictEqual(open(html).isLost, true, html));
});

test('빈칸은 저장한 뒤에도 같은 글이다: 치는 중의 줄 끝 빈칸 때문에 글을 다시 넣지 않는다', () => {
    ['가  나', '  가', '가 ', '가   ', ' ', '가 \u00a0 나'].forEach((insert) => {
        const html = EditorRichText.toHtml([{ insert: `${insert}\n` }]);
        assert.strictEqual(open(html).html, html, JSON.stringify(insert));
    });
    assert.strictEqual(EditorRichText.toHtml([{ insert: '가 ' }, { insert: ' 나', attributes: { bold: true } }, { insert: '\n' }]), '<p>가 <strong>\u00a0나</strong></p>');
});

test('붙여 넣은 스크립트·이벤트·이상한 주소·이미지는 남지 않는다', () => {
    assert.strictEqual(paste('<p onclick="alert(1)">가<script>alert(1)</script><img src="x" onerror="alert(1)"><a href="javascript:alert(1)">나</a><a href="java\tscript:alert(1)">다</a><a href="data:text/html,x">라</a></p><style>p{}</style><iframe src="//e"></iframe><svg><a href="/x">마</a></svg>'), '<p>가나다라</p>');
    assert.strictEqual(paste('<p style="background:url(//e)"><span style="color:red" class="x">가</span></p>'), '<p>가</p>');
    assert.strictEqual(paste('<a href="http://localhost/app/about">가</a><a href="/other">나</a><a href="https://b.kr/">다</a>'), '<p><a href="/about">가</a>나<a href="https://b.kr/">다</a></p>');
    assert.strictEqual(paste('<a href="https://한글.kr/가?나=1">가</a><a href="https://b.kr/%EA">나</a>'), '<p><a href="https://xn--bj0bj06e.kr/%EA%B0%80?%EB%82%98=1">가</a><a href="https://b.kr/%EA">나</a></p>');
    assert.deepStrictEqual(['/가', '#나', '/about'].map(EditorRichText.encodeUrl), ['/%EA%B0%80', '#%EB%82%98', '/about']);
    const html = EditorRichText.toHtml([{ insert: '<script>x</script>', attributes: { link: '/"onclick="x' } }, { insert: '\n' }]);
    assert.strictEqual(html, '<p><a href="/&quot;onclick=&quot;x">&lt;script&gt;x&lt;/script&gt;</a></p>');
});

test('Word: 목록 문단은 목록으로, 글머리 글자와 빈 문단은 버린다', () => {
    const item = (mark, text) => `<p class="MsoListParagraph" style="margin-left:38.0pt;mso-list:l0 level1 lfo1"><!--[if !supportLists]--><span lang="EN-US"><span style="mso-list:Ignore">${mark}<span style="font:7.0pt">&nbsp;&nbsp;</span></span></span><!--[endif]-->${text}</p>`;
    assert.strictEqual(
        paste(`<h1>안내<o:p></o:p></h1><p class="MsoNormal"><b><span style="font-size:20pt;color:red">굵은\n글</span></b><o:p></o:p></p><p class="MsoNormal"><o:p>&nbsp;</o:p></p>${item('·', '가')}${item('·', '나')}${item('1.', '다')}`).replace('<p>\u00a0</p>', ''),
        '<h2>안내</h2><p><strong>굵은 글</strong></p><ul><li>가</li><li>나</li></ul><ol><li>다</li></ol>',
    );
});

test('구글 문서와 웹: style 로 적은 강조, 바깥의 굵지 않은 b, 표와 줄바꿈', () => {
    assert.strictEqual(
        paste('<meta charset="utf-8"><b style="font-weight:normal;" id="docs-internal-guid-1"><p dir="ltr"><span style="font-weight:700;font-style:normal">굵게</span><span style="font-weight:400;font-style:italic;text-decoration:none">기울임</span></p><ul><li dir="ltr"><p><span>가</span></p></li></ul></b>'),
        '<p><strong>굵게</strong><em>기울임</em></p><ul><li>가</li></ul>',
    );
    assert.strictEqual(paste('<div>가<br><br>나</div><table><tbody><tr><td>1</td><td>2</td></tr><tr><td>3</td></tr></tbody></table><ul><li>다<ul><li>라</li></ul></li></ul>'), '<p>가</p><p>나</p><p>1 2</p><p>3</p><ul><li>다</li><li>라</li></ul>');
    assert.deepStrictEqual(plain(EditorRichText.read(parseHtml('<img src="x">'), true).ops), [{ insert: '\n', attributes: {} }]);
});

const BLOCKS = { 'block.text': { title: '글', sample: {}, props: { html: { type: 'string' } }, controls: { groups: { content: ['html'] }, inputs: { html: 'rich_text' } } } };
async function openText(html) {
    const editor = await openPanel(classes, BLOCKS, { html, align: 'start' });
    const { box } = editor.find('html');
    const rich = box.querySelector('.editor-rich');
    return { ...editor, quill: Quill.last, rich, source: box.children[2], html: () => editor.settings().html };
}

test('여는 것만으로는 바뀌지 않고, 고쳤다가 되돌리면 처음의 HTML 그대로다', async () => {
    const { quill, draft, html, rich } = await openText('<p><b>가</b></p>\n<p>나</p>');
    assert.deepStrictEqual([draft.isDirty, rich.hidden], [false, false]);
    const ops = quill.ops;
    quill.type([{ insert: '다\n' }]);
    assert.strictEqual(html(), '<p>다</p>');
    quill.type(ops);
    assert.deepStrictEqual([html(), draft.isDirty], ['<p><b>가</b></p>\n<p>나</p>', false]);
    quill.type([{ insert: '\n' }]);
    assert.strictEqual(html(), undefined, '비우면 적지 않은 것');
});

test('저장하며 정화된 값이 와도 뜻이 같으면 글을 다시 넣지 않고, 되돌리기는 다시 넣는다', async () => {
    const { quill, draft, panel } = await openText('<p>가</p>');
    const ops = [{ insert: '나', attributes: { color: '#ff0000' } }, { insert: ' \n' }];
    quill.type(ops);
    draft.widget('a').settings.html = '<p><span style="color:#ff0000;">나</span></p>';
    document.activeElement = null;
    panel.refresh();
    assert.strictEqual(quill.ops, ops);
    draft.undo();
    panel.refresh(true);
    assert.deepStrictEqual(plain(quill.ops), [{ insert: '가', attributes: {} }, { insert: '\n', attributes: {} }]);
});

test('담지 못하는 글은 HTML 칸으로 열고, 바꾸기만 해서는 저장하지 않는다', async () => {
    const { quill, draft, rich, source, html, panel } = await openText('<p>상호<br>주소</p>');
    const [, convert, textarea] = source.children;
    assert.deepStrictEqual([rich.hidden, source.hidden, textarea.value, draft.isDirty], [true, false, '<p>상호<br>주소</p>', false]);
    convert.click();
    assert.deepStrictEqual([rich.hidden, source.hidden, draft.isDirty], [false, true, false]);
    quill.type([{ insert: '상호\n주소!\n' }]);
    assert.strictEqual(html(), '<p>상호</p><p>주소!</p>');
    draft.undo();
    panel.refresh(true);
    assert.deepStrictEqual([rich.hidden, textarea.value], [true, '<p>상호<br>주소</p>']);
    assert.strictEqual((await openText('lang:web.text')).rich.hidden, true, '번역 파일의 이름');
});

test('붙여 넣기는 quill 보다 먼저 받아 막고, 걸러낸 글만 넣는다', async () => {
    const { quill, rich, html, said } = await openText('');
    assert.deepStrictEqual(rich.captured, ['paste', 'drop', 'dragover']);
    const paste = (data, target = quill.root) => {
        const calls = [];
        rich.fire('paste', { target, clipboardData: { getData: (type) => data[type] ?? '' }, preventDefault: () => calls.push('prevent'), stopPropagation: () => calls.push('stop') });
        return calls;
    };
    assert.deepStrictEqual(paste({ 'text/html': '<p onclick="x()">가<img src="x" onerror="x()"></p><script>x()</script>' }), ['prevent', 'stop']);
    assert.strictEqual(html(), '<p>가</p>');
    paste({ 'text/html': '<img src="x">' });
    assert.deepStrictEqual([html(), said.at(-1)], ['<p>가</p>', '<rich_paste_empty>']);
    quill.setContents([{ insert: '\n' }]);
    paste({ 'text/plain': '하나\r\n\r\n<b>둘</b>' });
    assert.strictEqual(html(), '<p>하나</p><p>&lt;b&gt;둘&lt;/b&gt;</p>');
    const input = rich.all.find(({ tag }) => tag === 'input');
    assert.deepStrictEqual(paste({ 'text/plain': 'x' }, input), [], '링크 주소 칸은 브라우저가 붙인다');
});
