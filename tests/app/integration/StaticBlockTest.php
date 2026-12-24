<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 정적 블록 text·image·button·repeat 의 HTML (빌더-199, docs/builder/components.md 7-15).
 * 화면은 설정을 schema 로 다시 보지 않으므로 틀린 설정을 그대로 넣어 무엇이 나가는지 본다
 */
class StaticBlockTest extends ApiTestCase
{
    use DemoResource;

    private const EVIL = 'javascript:alert(1)';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $w = function (string $id, string $component, array $settings): array {
            return ['id' => $id, 'component' => "block.$component", 'settings' => $settings];
        };
        $x = '"><script>alert(1)</script>';
        $page = function (array $widgets): array { return ['category' => 'blank', 'access' => 'public', 'widgets' => $widgets]; };
        self::makeDemo('staticdemo', ['route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'properties' => ['baseMethod' => 'page'], 'methods' => [
            'page' => $page([
                $w('t1', 'text', ['title' => 'A & <b>', 'level' => 'h1', 'align' => 'center', 'html' => '<h2>소제목</h2><p>글 <a href="https://example.com" target="_blank">링크</a></p>']),
                $w('t2', 'text', ['title' => 'lang:Cancel']),
                $w('i1', 'image', ['src' => '/public/a.png?a=1&b=2', 'alt' => '설명 "a"', 'width' => 640, 'height' => 480]),
                $w('i2', 'image', ['src' => 'https://example.com/a.png', 'alt' => 'x', 'ratio' => '16x9', 'link' => '/about/', 'new_tab' => true]),
                $w('b1', 'button', ['text' => '문의', 'url' => 'mailto:a@example.com', 'style' => 'outline-primary', 'align' => 'end']),
                $w('b2', 'button', ['text' => '밖', 'url' => 'https://example.com/?a=1&b=2', 'new_tab' => true]),
                $w('r1', 'repeat', ['columns' => 2, 'items' => [
                    ['title' => '하나', 'text' => "첫 줄\n<i>둘째", 'image' => '/public/a.png', 'alt' => '그림', 'url' => '#t1'],
                    ['title' => '둘'],
                ]]),
                $w('r2', 'repeat', ['card' => 'plain', 'level' => 'h2', 'items' => [['title' => '셋']]]),
            ]),
            'evil' => $page([
                $w('t1', 'text', ['title' => $x, 'level' => 'script', 'align' => $x, 'html' => '<p onclick="alert(1)" style="position:fixed">글</p><script>alert(1)</script><img src=x onerror=alert(1)><a href="javascript:alert(1)">a</a><a href="data:text/html,1">b</a><iframe src="https://example.com"></iframe><svg onload=alert(1)>']),
                $w('t2', 'text', ['title' => ['a'], 'html' => ['<script>'], 'level' => ['h1']]),
                $w('i1', 'image', ['src' => self::EVIL, 'alt' => 'x']),
                $w('i2', 'image', ['src' => '/a.png', 'alt' => $x, 'link' => self::EVIL, 'width' => '1" onload="alert(1)', 'height' => 5, 'ratio' => $x]),
                $w('i3', 'image', ['src' => '/a.png', 'alt' => '', 'link' => '/about']),
                $w('i4', 'image', ['src' => ['/a.png']]),
                $w('b1', 'button', ['text' => 'x', 'url' => 'java&#115;cript:alert(1)']),
                $w('b2', 'button', ['text' => $x, 'url' => '/a"onclick="alert(1)', 'style' => $x, 'align' => $x, 'new_tab' => 'yes']),
                $w('b3', 'button', ['url' => '/a']),
                $w('r1', 'repeat', ['card' => $x, 'columns' => $x, 'level' => 'script', 'ratio' => $x, 'items' => [
                    ['title' => $x, 'text' => $x, 'image' => 'data:image/svg+xml,<svg>', 'alt' => $x, 'url' => self::EVIL], ['title' => 'ok', 'url' => '//evil.example', 'image' => '/a.png', 'alt' => $x], 'x', ['text' => 'no title'],
                ]]),
                $w('r2', 'repeat', ['items' => 'x']),
            ]),
        ]]], '', 'web');
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDemo();
        parent::tearDownAfterClass();
    }

    private static function open(string $path): ApiResponse
    {
        return (new ApiClient())->request('GET', $path, [], [], ['X-Requested-With: none']);
    }

    private static function xpath(string $body): DOMXPath
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$body);
        return new DOMXPath($dom);
    }

    /** 블록 하나 안에서 찾은 값들 */
    private static function values(DOMXPath $xpath, string $id, string $query): array
    {
        $values = [];
        foreach ($xpath->query("//*[@data-widget='$id']$query") as $node) $values[] = trim($node->nodeValue);
        return $values;
    }

    public function testBlocks(): void
    {
        $page = self::open('/staticdemo');
        $this->assertSame(200, $page->status, substr($page->body, 0, 300));
        // 빌더 스크립트·개발 경고가 없다
        $this->assertStringNotContainsString('<script', $page->body);
        $this->assertStringNotContainsString('staticdemo.methods.page.', $page->body);
        $x = self::xpath($page->body);

        $this->assertSame([['A & <b>'], ['소제목'], ['builder-text text-center']], [self::values($x, 't1', '/h1'), self::values($x, 't1', '/h2'), self::values($x, 't1', '/@class')]);
        $this->assertStringContainsString('noopener', implode(self::values($x, 't1', '//a[@target="_blank"]/@rel')));
        $this->assertSame(['취소'], self::values($x, 't2', '/h2'));

        [$src] = self::values($x, 'i1', '//img/@src');
        $this->assertMatchesRegularExpression('~^https?://[^/]+/public/a\.png\?a=1&b=2$~', $src);
        $this->assertSame([['설명 "a"'], ['640'], ['480'], []], [self::values($x, 'i1', '//img/@alt'), self::values($x, 'i1', '//img/@width'), self::values($x, 'i1', '//img/@height'), self::values($x, 'i1', '//a')]);
        $this->assertStringEndsWith('/about/', self::values($x, 'i2', '/a[@target="_blank" and @rel="noopener"]/@href')[0]);
        $this->assertCount(1, self::values($x, 'i2', '//*[contains(@class,"ratio-16x9")]/img'));

        $this->assertSame([['btn btn-outline-primary'], ['mailto:a@example.com'], [], ['text-end']], [self::values($x, 'b1', '/a/@class'), self::values($x, 'b1', '/a/@href'), self::values($x, 'b1', '/a/@target'), self::values($x, 'b1', '/@class')]);
        $this->assertSame([['https://example.com/?a=1&b=2'], ['noopener'], ['btn btn-primary']], [self::values($x, 'b2', '/a/@href'), self::values($x, 'b2', '/a[@target="_blank"]/@rel'), self::values($x, 'b2', '/a/@class')]);

        $this->assertSame([['하나', '둘'], ['#t1'], ['그림'], ['col-12 col-md-6', 'col-12 col-md-6']], [self::values($x, 'r1', '/li//h3'), self::values($x, 'r1', '//a/@href'), self::values($x, 'r1', '//img/@alt'), self::values($x, 'r1', '/li/@class')]);
        $this->assertMatchesRegularExpression('~첫 줄<br>\s+&lt;i&gt;둘째~u', $page->body);
        $this->assertSame([['셋'], 0], [self::values($x, 'r2', '//h2'), $x->query("//*[@data-widget='r2']//*[contains(@class,'card')]")->length]);
    }

    public function testBadSettingsDoNotReachThePage(): void
    {
        $page = self::open('/staticdemo/evil');
        $this->assertSame(200, $page->status, substr($page->body, 0, 300));
        // 개발 환경의 설정 경고(글자로만 나온다)는 빼고 본문만 본다
        $body = substr($page->body, strpos($page->body, '<main'));
        foreach (['javascript', 'java&', 'data:', 'evil.example', 'A PHP Error', 'Array'] as $word) $this->assertStringNotContainsString($word, $body, $word);
        $x = self::xpath($body);
        $this->assertSame(0, $x->query('//script|//iframe|//svg|//@*[starts-with(name(),"on")]')->length);
        $this->assertSame(0, $x->query('//@style')->length);

        $this->assertSame([['"><script>alert(1)</script>'], ['builder-text text-start']], [self::values($x, 't1', '/h2'), self::values($x, 't1', '/@class')]);
        $this->assertSame([''], self::values($x, 't2', ''));
        // 그릴 것이 없는 블록
        foreach (['i1', 'i4', 'b1', 'b3'] as $id) $this->assertSame([], self::values($x, $id, ''), $id);
        $this->assertSame([0, 0, 1, 1], [count(self::values($x, 'i2', '//a')), count(self::values($x, 'i2', '//img/@width')), count(self::values($x, 'i2', '//img')), count(self::values($x, 'i3', '//img'))]);
        $this->assertSame([], self::values($x, 'i3', '//a'), '이름이 없는 링크는 만들지 않는다');
        $this->assertSame([['btn btn-primary'], ['text-start'], []], [self::values($x, 'b2', '/a/@class'), self::values($x, 'b2', '/@class'), self::values($x, 'b2', '/a/@target')]);
        $this->assertSame([2, 0, 1, 2], [count(self::values($x, 'r1', '/li')), count(self::values($x, 'r1', '//a')), count(self::values($x, 'r1', '//img')), count(self::values($x, 'r1', '//h3'))]);
        $this->assertSame([], self::values($x, 'r2', '/li'));
    }
}
