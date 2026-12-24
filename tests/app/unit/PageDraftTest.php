<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'libraries/Page_draft.php';
require_once APPPATH.'helpers/builder/builder_api_helper.php';

/**
 * 화면 초안의 검사·정리·해시 (빌더-213, docs/builder/v6-visual-builder.md 3-3·3-4).
 * 예제는 fixtures/page_draft/examples.json — 다른 언어 구현(v7)도 같은 파일로 견준다. API 와 권한은 integration/PageDraftApiTest
 */
class PageDraftTest extends TestCase
{
    private static function examples(string $kind): array
    {
        return json_decode(file_get_contents(FCPATH.'tests/app/fixtures/page_draft/examples.json'), true)[$kind];
    }

    /** @param array $method 화면의 다른 설정 */
    private static function config(array $method = []): array
    {
        return ['route_config' => ['demo' => ['methods' => ['index' => $method + ['category' => 'blank', 'access' => 'public', 'widgets' => []]]]]];
    }

    /** API 와 같은 순서 @return array [경로 => 수준] */
    private static function issues(array $screen, array $config): array
    {
        $refused = Page_draft::refuse($screen);
        if ($refused) return array_fill_keys(array_column($refused, 'path'), 'error');
        return array_column(Page_draft::check(Page_draft::clean($screen), $config, 'web', 'demo', 'index'), 'level', 'path');
    }

    public function testExamples(): void
    {
        foreach (self::examples('good') as $case) $this->assertSame([], self::issues($case['screen'], self::config()), $case['name']);
        foreach (self::examples('bad') as $case) {
            $errors = array_keys(self::issues($case['screen'], self::config()), 'error', true);
            $this->assertSame([], array_diff($case['errors'], $errors), $case['name'].': '.implode(', ', $errors));
        }
    }

    public function testHash(): void
    {
        foreach (self::examples('hash') as $case) $this->assertSame($case['hash'], Page_draft::hash($case['screen']), $case['name']);

        $screen = self::examples('good')[1]['screen'];
        $hash = Page_draft::hash($screen);
        // 다른 키(access 등)와 저장·읽기는 값을 바꾸지 않는다
        $this->assertSame($hash, Page_draft::hash($screen + ['access' => 'member']));
        $this->assertSame($hash, Page_draft::hash(Page_draft::decode(Page_draft::encode($screen, 'web'))));
        $moved = $screen;
        $moved['widgets'] = array_reverse($moved['widgets']);
        $this->assertNotSame($hash, Page_draft::hash($moved), '블록의 순서는 값이다');
        $moved = $screen;
        $moved['widgets'][0]['settings']['title'] .= ' ';
        $this->assertNotSame($hash, Page_draft::hash($moved));

        // 로더가 위치 id 를 붙인 뒤에도 같다
        $file = ['widgets' => [['component' => 'block.text'], ['id' => 'text-1', 'component' => 'block.text']]];
        $this->assertSame(Page_draft::hash($file), Page_draft::hash(['widgets' => Resource_loader::fillWidgetIds($file['widgets'])]));
    }

    /** 화면의 다른 키와 다른 설정에 있던 문제는 초안 탓이 아니다 */
    public function testOnlyProblemsOfTheDraftAreReported(): void
    {
        $config = self::config(['category' => 'wrong', 'access' => [], 'unknown' => 1]);
        $config['route_config']['demo']['methods']['other'] = ['widgets' => [['component' => 'block.none']]];
        $config['route_config']['demo']['methods']['index2'] = ['widgets' => [['component' => 'block.none']]];
        $config['web_theme_config'] = ['color' => ['primary' => 'x']];
        $config['web_nav_config'] = ['menu' => ['links' => [['text' => 'a', 'url' => '/none']]]];
        $screen = self::examples('good')[1]['screen'];
        $this->assertSame([], self::issues($screen, $config));
        $screen['widgets'][0]['settings']['level'] = 'h9';
        $this->assertSame(['widgets[0].settings.level' => 'error'], self::issues($screen, $config));
    }

    /** 어느 블록의 settings 로도 검사 규칙·선택지·서버 함수를 넣을 수 없다. 초안에는 resource_apply 의 허용 목록 검사가 필요 없다 (빌더-264) */
    public function testNoBlockTakesCallables(): void
    {
        $values = ['rules' => 'phpversion', 'option_attributes' => ['option_type' => 'custom'], 'option_type' => 'custom', 'option_data' => ['method' => 'phpversion', 'params' => []], 'perform' => 'delFileData', 'form' => [['field' => 'a', 'rules' => 'phpversion']], 'list_attributes' => [], 'prepare' => 'x', 'callback' => 'x'];
        $components = Resource_checker::readDefinitionFiles(Resource_checker::componentDirs('web'));
        $blocks = array_values(preg_grep('/^block\.(?!_)/', array_keys($components)));
        $this->assertGreaterThan(15, count($blocks));
        foreach ($blocks as $block) {
            // web 에서 쓸 수 없는 블록은 settings 를 보기 전에 블록째로 거부한다
            $isWeb = is_block_allowed_on($components[$block], 'web');
            foreach ($values as $key => $value) {
                $issues = self::issues(['seo' => [], 'sections' => [], 'widgets' => [['id' => 'aaaaaaa', 'component' => $block, 'settings' => [$key => $value]]]], self::config());
                $this->assertSame('error', $issues[$isWeb ? "widgets[0].settings.{$key}" : 'widgets[0].component'] ?? '', "{$block} {$key}");
            }
        }
        foreach (['rules', 'option_attributes', 'perform'] as $key) {
            $issues = self::issues(['seo' => [$key => 'phpversion'], 'sections' => [['id' => 'a', $key => 'phpversion']], 'widgets' => [['id' => 'aaaaaaa', 'component' => 'block.text', 'section' => 'a', $key => 'phpversion']]], self::config());
            $this->assertSame(['error', 'error', 'error'], [$issues["seo.{$key}"] ?? '', $issues["sections[0].{$key}"] ?? '', $issues["widgets[0].{$key}"] ?? ''], $key);
        }
    }

    public function testWarningsAreNotErrors(): void
    {
        $this->assertSame(['sections' => 'warning'], self::issues(['seo' => [], 'sections' => [['id' => 'a']], 'widgets' => []], self::config()));
    }

    public function testCleanGivesIdsAndSanitizes(): void
    {
        $html = '<p onclick="a()">b<script>alert(1)</script><img src="x" onerror="a()"></p><iframe src="/a"></iframe>';
        $screen = Page_draft::clean(['seo' => [], 'sections' => [], 'widgets' => [
            ['component' => 'block.text', 'settings' => ['html' => $html]],
            ['id' => '', 'component' => 'block.text'],
            ['id' => null, 'component' => 'block.text'],
            ['id' => 'keep-1', 'component' => 'block.text'],
        ]]);
        $ids = array_column($screen['widgets'], 'id');
        foreach (array_slice($ids, 0, 3) as $id) $this->assertMatchesRegularExpression('/^[a-z][a-z0-9]{6}$/D', $id);
        $this->assertCount(4, array_unique($ids));
        $this->assertSame('keep-1', $ids[3]);
        $clean = $screen['widgets'][0]['settings']['html'];
        $this->assertStringContainsString('<p>b', $clean);
        $this->assertDoesNotMatchRegularExpression('/script|onclick|onerror|iframe/', $clean);
        $this->assertSame($screen, Page_draft::clean($screen), '다시 저장해도 같다');
    }

    public function testEmptyObjectsStayObjects(): void
    {
        $doc = Page_draft::encode(['seo' => [], 'sections' => [], 'widgets' => [['id' => 'a', 'component' => 'block.text', 'settings' => []]]], 'web');
        $this->assertSame('{"seo":{},"sections":[],"widgets":[{"id":"a","component":"block.text","settings":{}}],"versions":{"block.text":1}}', $doc);
    }

    /** 아무 자리에 아무 타입이 와도 PHP 오류(500) 없이 끝난다 */
    public function testAnyShapeIsAnswered(): void
    {
        $screens = [self::examples('good')[1]['screen'], ['seo' => ['title' => 'a', 'bind' => ['title' => 'subject']], 'sections' => [], 'widgets' => [
            ['id' => 'r1', 'component' => 'block.record', 'settings' => ['resource' => 'demo', 'bind' => ['title' => 'subject']]],
            ['id' => 'r2', 'component' => 'block.repeat', 'settings' => ['resource' => 'demo', 'bind' => ['title' => 'subject', 'key' => 'id'], 'link' => '/demo/index', 'limit' => 3, 'paging' => true]],
            ['id' => 'l1', 'component' => 'block.list', 'settings' => ['resource' => 'demo', 'method' => 'list', 'filter' => 'f1']],
            ['id' => 'f1', 'component' => 'block.filter', 'settings' => ['resource' => 'demo']],
            ['id' => 'v1', 'component' => 'block.view', 'settings' => ['resource' => 'demo', 'key' => '1', 'isComments' => true, 'commentApi' => 'comments']],
            ['id' => 'c1', 'component' => 'block.calendar', 'settings' => ['resource' => 'demo', 'start' => 'created_dt', 'title_field' => 'subject']],
            ['id' => 's1', 'component' => 'block.stat', 'settings' => ['resource' => 'demo', 'aggregate' => 'sum', 'value' => 'id', 'label' => 'a']],
            ['id' => 'm1', 'component' => 'block.modal-trigger', 'settings' => ['source' => 'demo/index/l1', 'label' => 'a', 'mode' => 'pick', 'reload' => 'l1', 'params' => ['filter' => ['a' => 1]]]],
            ['id' => 'm2', 'component' => 'block.modal-trigger', 'settings' => ['source' => 'demo/index/l1-modal', 'label' => 'a']],
        ]]];
        $config = self::config();
        $config['route_config']['demo']['methods']['list'] = ['category' => 'list', 'type' => 'table'];
        $config['public_demo_config'] = ['where' => ['open_yn' => 'Y'], 'fields' => ['id', 'subject']];

        set_error_handler(function (int $level, string $message, string $file, int $line) { throw new ErrorException($message, 0, $level, $file, $line); });
        try {
            $count = 0;
            foreach ($screens as $screen) {
                foreach (self::paths($screen) as $path) {
                    foreach ([null, '', 'x', 0, 1.5, true, [], ['x'], [['x']], ['x' => 1], ['x' => ['x' => 1]]] as $value) {
                        $broken = $screen;
                        $target = &$broken;
                        foreach ($path as $key) $target = &$target[$key];
                        $target = $value;
                        unset($target);
                        try {
                            if (!in_array('error', self::issues($broken, $config), true)) Page_draft::encode($broken = Page_draft::clean($broken), 'web');
                        } catch (Throwable $e) {
                            $this->fail(json_encode([$path, $value]).': '.$e->getMessage().' '.basename($e->getFile()).':'.$e->getLine());
                        }
                        $count++;
                    }
                }
            }
            $this->assertGreaterThan(500, $count);
        } finally {
            restore_error_handler();
        }
    }

    private static function paths(array $value, array $prefix = []): array
    {
        $paths = [];
        foreach ($value as $key => $item) {
            $paths[] = $path = array_merge($prefix, [$key]);
            if (is_array($item)) $paths = array_merge($paths, self::paths($item, $path));
        }
        return $paths;
    }
}
