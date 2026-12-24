<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'libraries/Member_article.php';
require_once APPPATH.'helpers/builder/builder_api_helper.php';

/**
 * 회원 글의 정화·제목·이름 가리기 (빌더-226, docs/builder/components.md 7-19). 화면과 API 는 integration/BoardWriteTest
 */
class MemberArticleRuleTest extends TestCase
{
    public function testSanitize(): void
    {
        foreach ([
            '<p class="position-fixed vh-100 ql-align-center ql-container">a</p>' => '<p class="ql-align-center">a</p>',
            '<a class="stretched-link btn" style="position:fixed" target="_blank" rel="opener" href="https://a.test/">a</a>' => '<a rel="nofollow ugc noopener" href="https://a.test/">a</a>',
            '<p><span style="color:red">a</span></p>' => '<p><span>a</span></p>',
            '<p>a<img src="data:image/png;base64,AAAA"><img src="https://track.test/x.gif"></p>' => '<p>a</p>',
            '<h1 class="x">a</h1><H1>b</H1>' => '<h2>a</h2><h2>b</h2>',
            '<h2>a</h2><ul><li class="ql-indent-1 d-none">b</li></ul>' => '<h2>a</h2><ul><li class="ql-indent-1">b</li></ul>',
            '<script>alert(1)</script><p onclick="x()" id="content">a</p><iframe src="https://a.test"></iframe><form action="/x"><input></form>' => '<p>a</p>',
            '<p>&lt;a href=x&gt;</p>' => '<p>&lt;a href=x&gt;</p>',
        ] as $html => $expected) {
            $this->assertSame($expected, trim(sanitize_member_html($html)), $html);
            $this->assertSame(sanitize_member_html($html), sanitize_member_html(sanitize_member_html($html)), $html);
        }
        foreach (['javascript:alert(1)', 'data:text/html,x', 'JaVaScript:alert(1)', 'vbscript:x', 'file:///etc/passwd'] as $url) $this->assertStringNotContainsString('href', sanitize_member_html("<a href=\"$url\">a</a>"), $url);
    }

    /** 관리자 글과 다른 블록의 정화는 그대로다 */
    public function testAdminSanitizeIsUnchanged(): void
    {
        $html = '<p class="lead ql-align-center"><span style="color:#ff0000;">a</span><img src="https://a.test/x.png" alt="b" /></p>';
        $this->assertSame($html, sanitize_rich_html($html));
        $this->assertStringContainsString('data:image/png', sanitize_rich_html('<img src="data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==" alt="a">'));
    }

    /** 회원 편집기(board.js 의 formats)가 담는 서식만 있으면 true */
    public function testFitsMemberEditor(): void
    {
        foreach (['', '글자 &lt;img&gt; <br>', '<p>a<br /></p>', '<h2>a</h2><p><strong>b</strong><em>c</em><u>d</u><s>e</s></p><ol><li>f</li></ol><ul><li>g</li></ul><blockquote>h</blockquote>',
            '<p><a href="https://a.test/?a=1&amp;b=2" target="_blank" rel="noopener noreferrer">a</a> <a href="mailto:a@a.test">b</a></p>', '<p class="">a</p>', '<ul><li>a</li><li><b>b</b></li></ul><h2>c</h2><blockquote><p>d</p></blockquote><ol><li>e</li></ol>', '<ul><li>'.str_repeat('긴 글 <b>a</b>', 20000).'</li></ul>', '<script>alert(1)</script><p>a</p>',
        ] as $html) $this->assertTrue(Member_article::fitsMemberEditor($html), $html);
        foreach (['<p><span style="color:#ff0000;">a</span></p>', '<p><img src="https://a.test/x.png" alt="a"></p>', '<p class="ql-align-center">a</p>', '<ul><li class="ql-indent-1">a</li></ul>',
            '<h1>a</h1>', '<pre class="ql-syntax">a</pre>', '<p>a<sub>2</sub></p>', '<p><code>a</code></p>',
            '<ul><li>상위<ul><li>하위</li></ul></li></ul>', '<ol><li>a</li><li><strong>b</strong><ul><li>c</li></ul></li></ol>', '<blockquote><p>a</p><ul><li>b</li></ul></blockquote>',
        ] as $html) $this->assertFalse(Member_article::fitsMemberEditor($html), $html);
        // 회원 편집기로 쓴 글은 저장한 뒤에도 담긴다
        $this->assertTrue(Member_article::fitsMemberEditor(sanitize_member_html('<h2>a</h2><p><a href="https://a.test" rel="noopener" target="_blank">b</a></p><ul><li>c</li></ul>')));
    }

    /** 업로드 설정을 넓힌 프로젝트에서도 실행되는 형식은 받지 않고, 공개 폴더에 두지 않는다 */
    public function testUploadConfig(): void
    {
        $library = (new ReflectionClass(Member_article::class))->newInstanceWithoutConstructor();
        $CI = new ReflectionProperty(Member_article::class, 'CI');
        $CI->setAccessible(true);
        foreach (['*|SVG| pdf |.html|php|docx', ['svg', 'PDF', 'docx', '*']] as $types) {
            $config = ['allowed_types' => $types, 'private' => false, 'max_size' => '10'];
            $CI->setValue($library, (object)['config' => new class($config) {
                private array $value;
                public function __construct(array $value) { $this->value = $value; }
                public function item(string $name): array { return $this->value; }
            }]);
            $config = $library->getUploadConfig();
            $this->assertSame(['pdf|docx', true, '10'], [$config['allowed_types'], $config['private'], $config['max_size']]);
        }
    }

    public function testMaskName(): void
    {
        foreach (['홍길동' => '홍*동', '홍길' => '홍*', '홍' => '*', '' => '*', '  ' => '*', '남궁민수' => '남**수', 'John Smith' => 'J***h', "홍\u{202E}길동" => '홍*동', "\xff" => '*', "e\u{301}a" => "e\u{301}*"] as $name => $expected) {
            $this->assertSame($expected, Member_article::maskName((string)$name), (string)$name);
        }
    }

    public function testSubjectText(): void
    {
        $this->assertSame('a b', Member_article::cleanText(" a\r\n\t\u{3000}b\u{202E} "));
        $this->assertSame('', Member_article::cleanText("a\xff"));
        foreach (["\u{200B}", "\u{3164}", " \u{FEFF}\u{00A0}", "\u{2800}", ''] as $text) $this->assertFalse(Member_article::hasVisibleText($text), json_encode($text));
        foreach (['a', '가', '😀', '.'] as $text) $this->assertTrue(Member_article::hasVisibleText($text), $text);
    }

    /** 한도 안의 글로 서버를 오래 붙잡지 못한다 */
    public function testSanitizeTime(): void
    {
        foreach (['<blockquote>', '<ul><li>', '<b><i>', '<a href="/a">', '<', '&amp;', '<p class="'] as $part) {
            $start = microtime(true);
            sanitize_member_html(str_repeat($part, intdiv(Member_article::MAX_CONTENT, strlen($part))));
            $this->assertLessThan(10, microtime(true) - $start, $part);
        }
    }
}
