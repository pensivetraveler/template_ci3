<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'libraries/Resource_checker.php';
require_once APPPATH.'helpers/builder/builder_form_helper.php';

/**
 * 정적 블록의 주소 규칙과 설정 검사 (빌더-199, docs/builder/components.md 7-15). 화면은 integration/StaticBlockTest
 */
class StaticBlockRuleTest extends TestCase
{
    private const GOOD = ['https://example.com', 'HTTP://example.com:8080/a?b=1&c=2#d', 'https://예시.한국/경로', '/', '/about', '/a/b?x=1&copy=2#c', '/a:b', '/소개'];
    private const LINK_ONLY = ['mailto:a@example.com', 'mailto:a@example.com?subject=hi', 'tel:+82-2-123-4567', 'tel:(02)123', '#contact'];
    private const BAD = [
        'javascript:alert(1)', 'JaVaScRiPt:alert(1)', ' javascript:alert(1)', "java\tscript:alert(1)", "java\nscript:alert(1)", "\x01javascript:alert(1)", "javascript\0:alert(1)",
        "\u{00A0}javascript:alert(1)", "\u{200B}javascript:alert(1)", 'javascript&#58;alert(1)', 'javascript&colon;alert(1)', '&#106;avascript:alert(1)', '/a&Tab;b', 'javascript%3Aalert(1)',
        "javascript://example.com/%0aalert(1)", 'data:text/html,<script>1</script>', 'data:image/svg+xml;base64,AAAA', 'vbscript:x', 'blob:https://example.com/1', 'file:///etc/passwd', 'ftp://example.com',
        '//evil.example', '///evil.example', '/\\evil.example', '\\\\evil.example', "/\t/evil.example", 'http:evil.example', 'https:/evil.example', 'https://', 'https:///evil.example', 'https://good.example@evil.example', "https://example.com\n", "/about\n",
        'www.example.com', 'about', './about', '?a=1', '#', '', "/\xff", null, 1, true, ['/about'],
    ];

    public function testUrlRule(): void
    {
        foreach (self::GOOD as $url) $this->assertSame([true, true], [is_block_url($url), is_block_url($url, 'image')], $url);
        foreach (self::LINK_ONLY as $url) $this->assertSame([true, false], [is_block_url($url), is_block_url($url, 'image')], $url);
        foreach (self::BAD as $url) $this->assertSame([false, false], [is_block_url($url), is_block_url($url, 'image')], json_encode($url, JSON_PARTIAL_OUTPUT_ON_ERROR));
    }

    public function testOptionFallsBackToDefault(): void
    {
        $this->assertSame('h1', get_block_option('block.text', 'level', ['level' => 'h1']));
        foreach (['script', 'H1', 'h1 onclick=x', 1, true, ['h1'], null] as $value) $this->assertSame('h2', get_block_option('block.text', 'level', ['level' => $value]));
        $this->assertSame([4, 3, 3], [get_block_option('block.repeat', 'columns', ['columns' => 4]), get_block_option('block.repeat', 'columns', ['columns' => '4']), get_block_option('block.repeat', 'columns', [])]);
    }

    /** @return string[] 'settings 아래 경로: 문제' */
    private function check(string $component, array $settings): array
    {
        $config = ['route_config' => ['demo' => ['methods' => ['page' => ['category' => 'blank', 'access' => 'public', 'widgets' => [['id' => 'a', 'component' => $component, 'settings' => $settings]]]]]]];
        return array_map(function ($issue) { return explode('widgets[0].settings.', $issue['path'])[1].': '.$issue['message']; }, (new Resource_checker())->checkPlatform($config, 'web'));
    }

    public function testChecker(): void
    {
        $item = ['title' => 'a', 'text' => "b\nc", 'image' => '/a.png', 'alt' => '', 'url' => 'https://example.com', 'new_tab' => true];
        foreach ([
            ['block.text', ['title' => 'lang:Home', 'level' => 'h1', 'html' => '<p>a</p>', 'align' => 'center']],
            ['block.image', ['src' => '/a.png', 'alt' => '', 'width' => 10, 'height' => 20]],
            ['block.image', ['src' => 'https://example.com/a.png', 'alt' => 'a', 'ratio' => '16x9', 'link' => '/about', 'new_tab' => true]],
            ['block.button', ['text' => 'a', 'url' => 'tel:02-123', 'style' => 'outline-primary', 'align' => 'end']],
            ['block.repeat', ['items' => [$item, ['title' => 'b']], 'card' => 'plain', 'columns' => 4, 'level' => 'h2', 'ratio' => '1x1']],
        ] as [$component, $settings]) $this->assertSame([], $this->check($component, $settings), $component);

        foreach ([
            ["url: 'javascript:alert(1)' is not allowed as a link", 'block.button', ['text' => 'a', 'url' => 'javascript:alert(1)']],
            ['style: value ', 'block.button', ['text' => 'a', 'url' => '/a', 'style' => 'danger']],
            ['text: required key', 'block.button', ['url' => '/a']],
            ['alt: required key', 'block.image', ['src' => '/a.png']],
            ["src: 'mailto:a@example.com' is not allowed as an image", 'block.image', ['src' => 'mailto:a@example.com', 'alt' => 'a']],
            ['alt: an image with link needs a text', 'block.image', ['src' => '/a.png', 'alt' => '', 'link' => '/a']],
            ['level: value ', 'block.text', ['level' => 'h4']],
            ['items: required key', 'block.repeat', []],
            ['items[1].alt: required with image', 'block.repeat', ['items' => [$item, array_diff_key($item, ['alt' => 1])]]],
            ["items[0].url: '//evil.example' is not allowed", 'block.repeat', ['items' => [['url' => '//evil.example'] + $item]]],
            ['items[0].title: required key', 'block.repeat', ['items' => [['text' => 'a']]]],
            ['resource: use items or resource, not both', 'block.repeat', ['items' => [], 'resource' => 'articles']],
            ['limit: only with resource', 'block.repeat', ['items' => [], 'limit' => 3]],
        ] as [$message, $component, $settings]) {
            $issues = $this->check($component, $settings);
            $this->assertCount(1, $issues, $message);
            $this->assertStringStartsWith($message, $issues[0]);
        }
    }

    /** 덮는 값의 주소도 파일과 같은 규칙이고, 꼭 있어야 하는 주소는 비울 수 없다 */
    public function testOverridesOfAddressesAndCards(): void
    {
        $checker = new Resource_checker();
        $item = ['title' => '카드', 'image' => '/a.png', 'alt' => '', 'url' => '/a', 'new_tab' => true];
        $this->assertSame([], $checker->checkWidgetOverride('block.button', ['text' => 'b', 'style' => 'label-primary', 'url' => 'mailto:a@example.com', 'new_tab' => true]));
        $this->assertSame([], $checker->checkWidgetOverride('block.image', ['src' => '/b.png', 'link' => '', 'width' => 10, 'height' => 10, 'new_tab' => false]));
        $this->assertSame([], $checker->checkWidgetOverride('block.repeat', ['items' => [$item, ['title' => '글만', 'url' => '']]]));
        $this->assertSame([], $checker->checkWidgetOverride('block.repeat', ['items' => []]));
        $this->assertSame(['resource', 'bind', 'link', 'filter', 'limit', 'paging'], array_keys($checker->checkWidgetOverride('block.repeat', ['resource' => 'users', 'bind' => ['title' => 'name'], 'link' => '/a/b', 'filter' => 'x', 'limit' => 3, 'paging' => true])));

        foreach (['javascript:alert(1)', 'JaVaScRiPt:alert(1)', " javascript:alert(1)", "java\nscript:alert(1)", 'data:text/html,x', 'vbscript:x', '//evil.example', '/\\evil.example'] as $url) {
            foreach (['block.button' => ['url' => $url], 'block.image' => ['src' => $url, 'link' => $url], 'block.repeat' => ['items' => [['url' => $url] + $item]]] as $component => $settings) {
                $this->assertSame(array_keys($settings), array_keys($checker->checkWidgetOverride($component, $settings)), $component.$url);
            }
            $this->assertSame(['items'], array_keys($checker->checkWidgetOverride('block.repeat', ['items' => [['image' => $url] + $item]])), $url);
        }
        foreach ([[$item + ['onclick' => 'x']], [$item, 'x'], ['a' => $item], [1 => $item], 'x', null, [['title' => ['x']]], [['text' => '제목 없음']]] as $items) $this->assertSame(['items'], array_keys($checker->checkWidgetOverride('block.repeat', ['items' => $items])), json_encode($items));
        $this->assertSame(['url' => 'required key is missing'], $checker->checkWidgetOverride('block.button', ['url' => '']));
        foreach (['', '  ', "\u{3000}\u{A0}"] as $blank) $this->assertSame(['text' => 'required key is missing'], $checker->checkWidgetOverride('block.button', ['text' => $blank]), '글자가 없는 버튼은 그려지지 않는다');
        $this->assertSame([], $checker->checkWidgetOverride('block.image', ['alt' => '']), '꾸밈 이미지');
        $this->assertSame(['src' => 'required key is missing'], $checker->checkWidgetOverride('block.image', ['src' => '']));
        // 목록 안의 어느 칸인지도 알린다
        $prop = $checker->getBlockProps('block.repeat')['items'];
        $this->assertSame(['w.items[1].url'], array_column($checker->findValueIssues([$item, ['url' => 'javascript:x'] + $item], $prop, 'w.items'), 'path'));
    }

    public function testLockIsABlockKey(): void
    {
        $checker = new Resource_checker(null, null, 'web');
        $check = function ($lock) use ($checker): array {
            $config = ['route_config' => ['x' => ['methods' => ['index' => ['category' => 'blank', 'widgets' => [['id' => 'a', 'component' => 'block.text', 'lock' => $lock]]]]]]];
            return array_values(preg_grep('/lock$/', array_column($checker->checkResource($config, 'web', 'x', []), 'path')));
        };
        $this->assertSame([[], ['x.methods.index.widgets[0].lock']], [$check(true), $check('yes')]);
    }
}
