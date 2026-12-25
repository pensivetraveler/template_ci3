<?php
use PHPUnit\Framework\TestCase;

// log_message 가 설정 파일을 읽는다 (단위 시험 bootstrap 에는 ENVIRONMENT 가 없다)
defined('ENVIRONMENT') or define('ENVIRONMENT', 'testing');
require_once APPPATH.'libraries/Resource_checker.php';

/**
 * 덮어쓰기 층 자리 (빌더-180, docs/builder/resources.md 8장). 공급자는 시험에만 있다.
 */
class ResourceOverrideTest extends TestCase
{
    private const WIDGETS = [
        ['id' => 'l000001', 'component' => 'block.list', 'section' => 'low', 'colspan' => ['base' => 12, 'lg' => 8], 'hide' => ['base'], 'settings' => ['resource' => 'items', 'title' => 'File', 'limit' => 5]],
        ['id' => '1234567', 'component' => 'block.list'],
        ['id' => 'g000001', 'component' => 'block.log-list', 'settings' => ['resource' => 'logs']],
        ['id' => 't000001', 'component' => 'block.modal-trigger', 'settings' => ['label' => 'Open', 'source' => 'items/list']],
    ];

    private static function routes(): array
    {
        return ['items' => ['methods' => ['board' => ['category' => 'blank', 'sections' => [['id' => 'top'], ['id' => 'low']], 'widgets' => self::WIDGETS], 'list' => ['category' => 'list']]]];
    }

    /** @return array [route_config, 버린 이유, set_item 횟수] */
    private function apply(?array $overrides): array
    {
        $config = new class(self::routes()) {
            public array $routes;
            public int $writes = 0;
            public function __construct(array $routes) { $this->routes = $routes; }
            public function item($name) { return $name === 'route_config' ? $this->routes : null; }
            public function set_item($name, $value) { $this->routes = $value; $this->writes++; }
        };
        $loader = new class($config) extends Resource_loader {
            public function __construct($config) { $this->CI = (object)['config' => $config]; }
        };
        $provider = $overrides === null ? null : new class($overrides) implements Resource_override_provider {
            private array $data;
            public function __construct(array $data) { $this->data = $data; }
            public function overrides(string $flag): array { return $flag === 'admin' ? $this->data : []; }
        };
        $loader->applyOverrides('admin', $provider);
        return [$config->routes, $loader->overrideIssues, $config->writes];
    }

    private function applyTo(string $id, $settings): array
    {
        [$routes, $issues] = $this->apply(['items' => ['board' => [$id => $settings]]]);
        return [array_column($routes['items']['methods']['board']['widgets'], null, 'id')[$id] ?? null, $issues];
    }

    public function testNothingChangesWithoutProvider(): void
    {
        $this->assertSame([self::routes(), [], 0], $this->apply(null));
        $this->assertSame([self::routes(), [], 0], $this->apply([]));
    }

    public function testOverridesOnlyTheGivenKeys(): void
    {
        [$routes, $issues] = $this->apply(['items' => ['board' => ['l000001' => ['title' => 'DB', 'paging' => false], '1234567' => ['limit' => 10]]]]);
        $expected = self::routes();
        $expected['items']['methods']['board']['widgets'][0]['settings'] = ['resource' => 'items', 'title' => 'DB', 'limit' => 5, 'paging' => false];
        $expected['items']['methods']['board']['widgets'][1]['settings'] = ['limit' => 10];
        $this->assertSame([$expected, []], [$routes, $issues]);
    }

    public function testBlockedKeysKeepFileValue(): void
    {
        $blocked = ['resource' => 'users', 'method' => 'list', 'api' => 'users', 'config' => 'users', 'formConfig' => 'users', 'viewConfig' => 'users',
            'filter' => 'f1', 'checkOwner' => false, 'actions' => ['delete' => true], 'buttons' => ['x' => ['action' => 'alert']], 'exports' => true];
        [$widget, $issues] = $this->applyTo('l000001', $blocked + ['title' => 'DB']);
        $this->assertSame(['resource' => 'items', 'title' => 'DB', 'limit' => 5], $widget['settings'], '막힌 키만 버린다');
        $this->assertCount(count($blocked), $issues);
        foreach ($issues as $issue) $this->assertStringContainsString('cannot be overridden', $issue);

        [$widget, $issues] = $this->applyTo('t000001', ['source' => 'users/list', 'mode' => 'manage', 'params' => ['filter' => ['a' => 1]], 'layout' => 'offcanvas']);
        $this->assertSame(['label' => 'Open', 'source' => 'items/list', 'layout' => 'offcanvas'], $widget['settings']);
        $this->assertCount(3, $issues);
    }

    public function testWrongValuesKeepFileValue(): void
    {
        foreach ([['limit' => 101], ['limit' => '10'], ['limit' => null], ['title' => ['x']], ['paging' => 'no'], ['nothing' => 1], [0 => 'title']] as $settings) {
            [$widget, $issues] = $this->applyTo('l000001', $settings);
            $this->assertSame(self::WIDGETS[0], $widget, json_encode($settings));
            $this->assertCount(1, $issues, json_encode($settings));
        }
        [$widget, $issues] = $this->applyTo('g000001', ['display' => "x\nERROR - fake", 'interval' => 10]);
        $this->assertSame(self::WIDGETS[2], $widget);
        $this->assertCount(2, $issues);
        $this->assertStringNotContainsString("\n", implode('', $issues), '로그 줄을 만들어 넣지 못한다');
        $this->assertSame(["items/board/l000001: settings must be an array"], $this->applyTo('l000001', 'title')[1]);
    }

    public function testUnknownTargetsAreIgnored(): void
    {
        $settings = ['title' => 'DB'];
        [$routes, $issues] = $this->apply([
            'items' => ['board' => ['nothing' => $settings], 'list' => ['list-table' => $settings], 'gone' => ['l000001' => $settings], 'bad' => 'x'],
            'nobody' => ['board' => ['l000001' => $settings]],
        ]);
        $this->assertSame(self::routes(), $routes);
        $this->assertCount(5, $issues);
        foreach ($issues as $issue) $this->assertStringContainsString('no such widget', $issue);
    }

    /** lock 을 적은 블록은 어떤 공급자의 값도 덮지 않는다 */
    public function testLockedBlockKeepsTheFile(): void
    {
        $checker = new Resource_checker(null, null, 'web');
        foreach ([true, 1, 'yes'] as $lock) {
            $widget = ['id' => 'b000001', 'component' => 'block.button', 'lock' => $lock, 'settings' => ['text' => '파일', 'url' => '/a']];
            $this->assertSame([$widget, ['text' => 'this block is locked', 'nothing' => 'this block is locked'], []], Resource_loader::overrideWidget($widget, ['text' => '덮음', 'nothing' => 1], $checker));
        }
        $this->assertSame('덮음', Resource_loader::overrideWidget(['lock' => false] + $widget, ['text' => '덮음'], $checker)[0]['settings']['text']);
    }

    /** 단순 값으로 된 목록과 주소의 모양 검사(url_ref)만 있는 칸은 연다 */
    public function testListsOfPlainValuesAndAddresses(): void
    {
        $list = function (array $prop, array $item = [], array $more = []): array { return $more + ['type' => 'list', 'overridable' => true, 'items' => $item + ['type' => 'object', 'props' => ['title' => ['type' => 'lang']] + ($prop ? ['x' => $prop] : [])]]; };
        $checker = new Resource_checker([], []);
        foreach ([$list([]), $list(['type' => 'string', 'url_ref' => 'link']), $list(['type' => 'bool']), ['type' => 'string', 'url_ref' => 'image', 'overridable' => true]] as $prop) $this->assertTrue($checker->isOverridable($prop), json_encode($prop));
        $props = [
            'overridable 없음' => array_diff_key($list([]), ['overridable' => 1]), '목록이 구조 값' => $list([], [], ['structure' => true]), '목록이 참조' => $list([], [], ['widget_ref' => 'x']),
            '항목이 정의 이름' => ['items' => 'breakpoint'] + $list([]), '항목이 글' => $list([], ['type' => 'string']), '항목이 다른 정의' => $list([], ['ref' => 'x']), '항목이 물려받음' => $list([], ['extends' => 'x']),
            '항목이 구조 값' => $list([], ['structure' => true]), '항목의 칸을 모름' => $list([], ['props' => []]), '항목이 아무 키나 받음' => $list([], ['values' => ['type' => 'string']]),
        ];
        foreach ([['type' => 'string', 'structure' => true], ['type' => 'string', 'ref' => 'x'], ['type' => 'string', 'route_ref' => true], ['type' => 'string', 'new_ref' => 'x'], ['type' => 'string', 'url_ref' => 'link', 'page_ref' => 'x'], ['type' => 'object'], ['type' => 'list'], ['ref' => 'public_field']] as $i => $prop) $props["칸 $i"] = $list($prop);
        foreach ($props as $name => $prop) $this->assertFalse($checker->isOverridable($prop), $name);
    }

    /** overridable 을 잘못 적어도 구조 값·참조·묶음 값은 막힌다. 템플릿 정의에는 그런 것이 없다 */
    public function testStructureAndReferencesAreNeverOverridable(): void
    {
        $props = [];
        foreach ([['type' => 'string', 'structure' => true], ['type' => 'string', 'ref' => 'x'], ['type' => 'string', 'route_ref' => true],
            ['type' => 'string', 'config_ref' => ['form']], ['type' => 'string', 'widget_ref' => 'block.list'], ['type' => 'string', 'some_new_ref' => 'x'], ['type' => 'string', 'url_ref' => 'link', 'ref' => 'x'], ['type' => 'object'], ['type' => 'mixed']] as $i => $prop) {
            $props["p{$i}"] = $prop + ['overridable' => true];
        }
        $checker = new Resource_checker(['block.x' => ['name' => 'block.x', 'props' => $props + ['ok' => ['type' => 'string', 'overridable' => true]]]], []);
        $rejected = $checker->checkWidgetOverride('block.x', array_fill_keys(array_keys($props), 'a') + ['ok' => 'a']);
        $this->assertSame(array_keys($props), array_keys($rejected));
        $this->assertSame(['this key cannot be overridden'], array_values(array_unique($rejected)));

        foreach (glob(APPPATH.'config/extra/builder/components/block.*.php') as $file) {
            foreach ((include $file)['props'] as $key => $prop) {
                if(empty($prop['overridable'])) continue;
                $checker = new Resource_checker(['block.x' => ['name' => 'block.x', 'props' => [$key => $prop]]], []);
                $this->assertNotSame('this key cannot be overridden', $checker->checkWidgetOverride('block.x', [$key => null])[$key] ?? '', basename($file)." {$key}");
            }
        }
    }
}
