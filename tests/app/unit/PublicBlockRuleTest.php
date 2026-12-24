<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'libraries/Resource_checker.php';
require_once APPPATH.'helpers/builder/builder_form_helper.php';

/**
 * 공개 데이터 블록(block.repeat 의 resource, block.record)의 설정 검사와 링크·쪽 번호 (빌더-203, docs/builder/components.md 7-17). 화면은 integration/PublicBlockTest
 */
class PublicBlockRuleTest extends TestCase
{
    private const LIST = ['resource' => 'items', 'bind' => ['title' => 'subject', 'key' => 'article_id'], 'link' => '/items/item', 'limit' => 5, 'paging' => true];
    private const RECORD = ['resource' => 'items', 'bind' => ['title' => 'subject', 'text' => ['field' => 'content', 'format' => 'html']]];

    /** @return string[] '경로: 문제' (화면 page 의 것만) */
    private function check(array $widgets, array $method = []): array
    {
        $list = [];
        foreach ($widgets as $index => [$component, $settings]) $list[] = ['id' => "w{$index}", 'component' => $component, 'settings' => $settings];
        $screen = ['category' => 'blank', 'access' => 'public'];
        $config = [
            'route_config' => ['items' => ['methods' => ['index' => $screen, 'item' => $screen, 'page' => $method + $screen + ['widgets' => $list]]]],
            'public_items_config' => ['model' => 'Model_Article', 'where' => ['open_yn' => 'Y'], 'fields' => ['article_id', 'subject', 'content'], 'search' => ['subject']],
        ];
        return array_map(function ($issue) { return str_replace('items.methods.page.', '', $issue['path']).': '.$issue['message']; }, (new Resource_checker(null, null, 'web'))->checkPlatform($config, 'web'));
    }

    public function testGoodSettings(): void
    {
        $this->assertSame([], $this->check([['block.repeat', self::LIST], ['block.repeat', ['paging' => false] + self::LIST]]));
        $this->assertSame([], $this->check([['block.record', ['back' => ['link' => '/items', 'key' => 'article_id']] + self::RECORD], ['block.repeat', ['filter' => 'article_id'] + self::LIST]]));
        $this->assertSame([], $this->check([['block.record', self::RECORD], ['block.record', ['level' => 'h2'] + self::RECORD]], ['seo' => ['title' => 'a', 'bind' => ['title' => 'subject']]]));
    }

    public function testBadSettings(): void
    {
        foreach ([
            ["widgets[0].settings.resource: 'nothing' has no public section", [['block.repeat', ['resource' => 'nothing'] + self::LIST]]],
            ["widgets[0].settings.bind.text: 'created_id' is not in the public fields", [['block.repeat', ['bind' => ['title' => 'subject', 'key' => 'article_id', 'text' => 'created_id']] + self::LIST]]],
            ['widgets[0].settings.bind.title: required key', [['block.repeat', ['bind' => ['key' => 'article_id']] + self::LIST]]],
            ['widgets[0].settings.bind.url: unknown key', [['block.repeat', ['bind' => ['title' => 'subject', 'key' => 'article_id', 'url' => 'subject']] + self::LIST]]],
            ['widgets[0].settings.bind.key: required with link', [['block.repeat', ['bind' => ['title' => 'subject']] + self::LIST]]],
            ['widgets[0].settings.bind: required with resource', [['block.repeat', ['resource' => 'items']]]],
            ["widgets[0].settings.link: '/items/nothing' is not a screen", [['block.repeat', ['link' => '/items/nothing'] + self::LIST]]],
            ["widgets[0].settings.link: '/nothing/item' is not a screen", [['block.repeat', ['link' => '/nothing/item'] + self::LIST]]],
            ['widgets[0].settings.link: structure value', [['block.repeat', ['link' => 'https://example.com/item'] + self::LIST]]],
            ['widgets[1].settings.paging: only one list', [['block.repeat', self::LIST], ['block.repeat', self::LIST]]],
            ["widgets[0].settings.bind.text: 'created_id' is not in the public fields", [['block.record', ['bind' => ['text' => ['field' => 'created_id', 'format' => 'html']]] + self::RECORD]]],
            ['widgets[0].settings.bind.text.format: value ', [['block.record', ['bind' => ['text' => ['field' => 'content', 'format' => 'raw']]] + self::RECORD]]],
            ['widgets[0].component: block.record needs a screen of category', [['block.record', self::RECORD]], ['category' => 'view']],
            ["seo.bind.title: 'created_id' is not in the public fields", [['block.record', self::RECORD]], ['seo' => ['bind' => ['title' => 'created_id']]]],
            ["widgets[0].settings.filter: 'board_id' is not in the public fields", [['block.repeat', ['filter' => 'board_id'] + self::LIST]]],
            ['widgets[0].settings.filter: only with resource', [['block.repeat', ['items' => [['title' => 'a']], 'filter' => 'article_id']]]],
            ["widgets[0].settings.files: the public section of 'items' has no files", [['block.record', ['files' => '/items/item'] + self::RECORD]]],
            ["widgets[0].settings.back.key: 'board_id' is not in the public fields", [['block.record', ['back' => ['link' => '/items', 'key' => 'board_id']] + self::RECORD]]],
            ["widgets[0].settings.back.link: '/nothing' is not a screen", [['block.record', ['back' => ['link' => '/nothing', 'key' => 'article_id']] + self::RECORD]]],
            ['seo.bind: read only on a screen with a block.record', [['block.repeat', self::LIST]], ['seo' => ['bind' => ['title' => 'subject']]]],
        ] as $case) {
            $issues = $this->check($case[1], $case[2] ?? []);
            $this->assertCount(1, $issues, $case[0].json_encode($issues));
            $this->assertStringStartsWith($case[0], $issues[0]);
        }
        // 식·템플릿 문자열은 칸 이름이 아니다
        foreach (['{subject}', 'subject|upper', 'a.subject', 'CONCAT(subject)'] as $value) {
            $this->assertNotSame([], $this->check([['block.repeat', ['bind' => ['title' => $value, 'key' => 'article_id']] + self::LIST]]), $value);
        }
        // 열쇠가 둘인 화면
        $this->assertStringContainsString('one screen opens one record', implode($this->check([['block.record', self::RECORD], ['block.record', ['resource' => 'other'] + self::RECORD]])));
    }

    public function testRecordPath(): void
    {
        foreach (['12' => '/items/item/12', 'a b' => '/items/item/a%20b', '가?x=1#y&"' => '/items/item/%EA%B0%80%3Fx%3D1%23y%26%22', '..a' => '/items/item/..a'] as $key => $path) {
            $this->assertSame($path, get_record_path('/items/item', (string)$key));
            $this->assertTrue(is_block_url($path));
        }
        foreach (['', '.', '..', 'a/b', '../x', 'a\\b'] as $key) $this->assertSame('', get_record_path('/items/item', $key), $key);
        foreach (['', '/', '//evil.example', 'items', 'https://evil.example', '/items/', '/a/../b', "/items\n", '/a?b=', null, ['/a']] as $link) $this->assertSame('', get_record_path($link, '1'), json_encode($link));
    }

    public function testPageNumbers(): void
    {
        foreach ([[1, 1, [1]], [1, 2, [1, 2]], [2, 3, [1, 2, 3]], [1, 9, [1, 2, 0, 9]], [3, 9, [1, 2, 3, 4, 0, 9]], [4, 7, [1, 2, 3, 4, 5, 6, 7]], [5, 9, [1, 0, 4, 5, 6, 0, 9]], [9, 9, [1, 0, 8, 9]]] as [$page, $pages, $expected]) {
            $this->assertSame($expected, get_page_numbers($page, $pages), "$page/$pages");
        }
    }
}
