<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'libraries/Resource_checker.php';
require_once APPPATH.'helpers/MY_form_helper.php';

/**
 * 빌더 설정 schema 검사 (빌더-131, docs/builder/resources.md 6장).
 * 일부러 틀린 설정마다 그 검사가 걸리는지, 맞는 설정은 아무것도 내지 않는지 본다.
 * 템플릿 설정 전체가 통과하는지는 통합 시험 ResourceCheckCliTest (CLI 로 실제 설정을 읽음).
 */
class ResourceCheckerTest extends TestCase
{
    private function base(): array
    {
        return [
            'route_config' => [
                'items' => [
                    'category' => 'page', 'type' => 'page', 'subtype' => 'base',
                    'properties' => ['baseMethod' => 'list'],
                    'methods' => [
                        'list' => ['category' => 'list', 'type' => 'table', 'subtype' => 'datatable', 'properties' => ['formExist' => true]],
                    ],
                ],
            ],
            'admin_nav_menu' => [
                ['title' => 'Items', 'icon' => 'ri-code-box-line', 'class' => 'items'],
            ],
            'form_items_config' => [
                ['field' => 'item_id', 'type' => 'hidden', 'subtype' => 'identifier'],
                ['field' => 'name', 'label' => 'lang:item.name', 'rules' => 'trim|required_mod[create|update]|max_length[50]', 'form_attributes' => ['view_mod' => 'create|update']],
                ['field' => 'password', 'type' => 'password', 'rules' => 'required_mod[create]'],
                ['field' => 'password_confirm', 'type' => 'password', 'rules' => 'matches[password]', 'form_attributes' => ['show_if_field' => 'name']],
            ],
            'list_items_config' => [
                ['field' => 'item_id', 'type' => 'hidden', 'subtype' => 'identifier'],
                ['field' => 'name', 'label' => 'lang:item.name', 'onclick' => ['kind' => 'view'], 'render' => ['callback' => 'renderItemName']],
            ],
            'filter_items_config' => [
                'filters' => [['field' => 'name', 'type' => 'text', 'filter_attributes' => ['type' => 'like']]],
                'help_block' => ['tag' => 'span', 'text' => 'help', 'attr' => ['class' => 'text-muted']],
            ],
        ];
    }

    /** $over 를 base 위에 덮고(배열은 통째로 바꿈) 검사 */
    private function check(array $over = []): array
    {
        $config = array_merge($this->base(), $over);
        return (new Resource_checker(null, null, 'admin'))->checkPlatform($config, 'admin');
    }

    /** level 별 "config path: message" 목록 */
    private function lines(array $issues, string $level): array
    {
        return array_values(array_map(function ($issue) {
            return trim($issue['config'].' '.$issue['path']).': '.$issue['message'];
        }, array_filter($issues, function ($issue) use ($level) { return $issue['level'] === $level; })));
    }

    private function assertIssue(array $issues, string $level, string $needle): void
    {
        $lines = $this->lines($issues, $level);
        foreach ($lines as $line) if(strpos($line, $needle) !== false) { $this->addToAssertionCount(1); return; }
        $this->fail("{$level} '{$needle}' not found in:\n".implode("\n", $lines ?: ['(none)']));
    }

    private function form(array $item): array
    {
        return ['form_items_config' => [array_merge(['field' => 'name'], $item)]];
    }

    public function testValidConfigHasNoIssues(): void
    {
        $this->assertSame([], $this->check());
    }

    public function testUnknownKeyAndType(): void
    {
        $this->assertIssue($this->check($this->form(['lable' => 'x'])), 'error', 'form_items_config [0].lable: unknown key');
        $this->assertIssue($this->check($this->form(['form' => 'yes'])), 'error', '[0].form: expected bool, got string');
        $this->assertIssue($this->check($this->form(['form_attributes' => ['detect_change' => false]])), 'error', 'form_attributes.detect_change: unknown key');
        $this->assertIssue($this->check(['list_items_config' => [['field' => 'name', 'classes' => 'a']]]), 'error', '[0].classes: expected list');
        $this->assertIssue($this->check(['filter_items_config' => ['filters' => [], 'button' => []]]), 'error', 'button: unknown key');
        // 쓰이지 않는 키(미구현)도 알려진 키 — 지우지 않는 확장 지점
        $this->assertSame([], $this->check($this->form(['form_attributes' => ['form_sync' => true, 'btn_params' => '{}', 'list_click' => 'x']])));
    }

    public function testEnumAndLegacyMode(): void
    {
        $this->assertIssue($this->check($this->form(['colspan' => 13])), 'error', '[0].colspan: value 13 is not one of');
        $route = $this->base()['route_config'];
        $route['items']['methods']['list']['category'] = 'lists';
        $this->assertIssue($this->check(['route_config' => $route]), 'error', "items.methods.list.category: value 'lists' is not one of");

        // 예전 칸 mode 는 경고(로더가 바꿔 넣음), 모르는 mode 는 error
        $issues = $this->check($this->form(['rules' => 'required_mod[add|edit]', 'form_attributes' => ['view_mod' => ['edit']]]));
        $this->assertIssue($issues, 'warning', "legacy value 'add' - use 'create'");
        $this->assertIssue($issues, 'warning', "form_attributes.view_mod[0]: legacy value 'edit' - use 'update'");
        $this->assertSame([], $this->lines($issues, 'error'));
        $this->assertIssue($this->check($this->form(['rules' => 'required_mod[insert]'])), 'error', "value 'insert' is not one of");
        $this->assertIssue($this->check($this->form(['form_attributes' => ['view_mod' => 'add|copy']])), 'error', "'copy' is not one of");
    }

    public function testStructureValues(): void
    {
        $this->assertIssue($this->check($this->form(['type' => '../text'])), 'error', "[0].type: structure value '../text' does not match");
        $this->assertIssue($this->check($this->form(['subtype' => 'Base View'])), 'error', '[0].subtype: structure value');
        $this->assertIssue($this->check(['list_items_config' => [['field' => 'a', 'render' => ['callback' => 'alert(1)']]]]), 'error', 'render.callback: structure value');
        $this->assertIssue($this->check(['list_items_config' => [['field' => 'a', 'onclick' => ['kind' => 'x;y']]]]), 'error', 'onclick.kind: structure value');
        $this->assertIssue($this->check($this->form(['option_attributes' => ['option_type' => 'custom', 'option_data' => ['method' => 'system(1)']]])), 'error', 'option_data.method: structure value');
        $this->assertIssue($this->check($this->form(['option_attributes' => ['render' => ['callback' => 'a b']]])), 'error', 'render.callback: structure value');
        $this->assertIssue($this->check($this->form(['form_attributes' => ['change_after' => ['callback' => 'x()']]])), 'error', 'change_after.callback: structure value');
        $this->assertIssue($this->check($this->form(['group' => 'g', 'group_attributes' => ['type' => '../g']])), 'error', 'group_attributes.type: structure value');
        $this->assertIssue($this->check(['filter_items_config' => ['filters' => [], 'help_block' => ['tag' => 'script', 'text' => 'x']]]), 'error', "help_block.tag: structure value 'script' is not one of");

        $route = $this->base()['route_config'];
        $route['items']['methods']['run'] = ['category' => 'action', 'properties' => ['perform' => 'run;exit']];
        $route['items']['methods']['list']['buttons'] = ['fill' => ['text' => 'Fill', 'action' => 'window.x', 'classes' => 'btn btn-primary']];
        $issues = $this->check(['route_config' => $route]);
        $this->assertIssue($issues, 'error', 'methods.run.properties.perform: structure value');
        $this->assertIssue($issues, 'error', 'buttons.fill.action: structure value');

        // HTML 속성: 이름 모양, on* 이벤트 속성 거부 (CSP)
        $this->assertIssue($this->check($this->form(['attributes' => ['onclick' => 'x()']])), 'error', 'attributes.onclick');
        $this->assertIssue($this->check($this->form(['attributes' => ['a"b' => '1']])), 'error', 'attributes.a"b');
        $this->assertSame([], $this->check($this->form(['attributes' => ['data-x' => '1', 'aria-label' => 'n', 'autocomplete' => 'off']])));
    }

    public function testMissingConfigAndFieldReferences(): void
    {
        $route = $this->base()['route_config'];
        $route['items']['methods']['list']['properties']['formConfig'] = 'nothing';
        $route['items']['methods']['list']['properties']['filterConfig'] = 'items';
        $route['items']['properties']['baseMethod'] = 'view';
        $issues = $this->check(['route_config' => $route]);
        $this->assertIssue($issues, 'error', "formConfig: no config for 'nothing' (form_nothing_config)");
        $this->assertIssue($issues, 'error', "properties.baseMethod: method 'view' is not in methods");
        $this->assertSame(2, count($this->lines($issues, 'error')), 'filterConfig items 는 있음');

        $this->assertIssue($this->check($this->form(['form_attributes' => ['show_if_field' => 'nope']])), 'error', "show_if_field: field 'nope' is not in this config");
        $this->assertIssue($this->check($this->form(['rules' => 'matches[nope]'])), 'error', "matches[nope]: field 'nope' is not in this config");

        // 탭 이름은 탭 정의에 있어야 한다
        $issues = $this->check($this->form(['tab' => 'banner']) + ['tabs_items_config' => ['home' => ['label' => 'Home']]]);
        $this->assertIssue($issues, 'error', "[0].tab: tab 'banner' is not in tabs config");
        $this->assertSame([], $this->check($this->form(['tab' => 'home']) + ['tabs_items_config' => ['home' => ['label' => 'Home', 'user_cd' => ['USR000']]]]));

        // 메뉴: class 는 route 에, method 는 그 route methods 에
        $issues = $this->check(['admin_nav_menu' => [
            ['title' => 'A', 'class' => 'nothing'],
            ['title' => 'B', 'class' => 'items', 'method' => 'edit'],
            ['title' => 'C', 'subMenu' => [['title' => 'C1', 'class' => 'items', 'method' => 'list']]],
        ]]);
        $this->assertIssue($issues, 'error', "admin_nav_menu [0].class: class 'nothing' has no route_config entry");
        $this->assertIssue($issues, 'error', "admin_nav_menu [1].method: method 'edit' is not in route_config[items].methods");
        $this->assertSame(2, count($this->lines($issues, 'error')));
    }

    public function testGeneratedKeysAndWidgets(): void
    {
        $issues = $this->check($this->form(['id' => 'x', 'options' => [], 'form_attributes' => ['form_field' => 'name']]));
        $this->assertIssue($issues, 'warning', '[0].id: generated key');
        $this->assertIssue($issues, 'warning', '[0].options: generated key');
        $this->assertIssue($issues, 'warning', 'form_attributes.form_field: generated key');
        $this->assertSame([], $this->lines($issues, 'error'));

        $route = $this->base()['route_config'];
        $route['items']['methods']['list']['widgets'] = [
            ['component' => 'block.list'],
            ['id' => 'Ab-1', 'component' => 'block.form'],
            ['id' => 'a1b2c3d', 'component' => 'list'],
        ];
        $issues = $this->check(['route_config' => $route]);
        $this->assertIssue($issues, 'warning', 'widgets[0]: widget has no id - the loader uses the position id list-1');
        $this->assertIssue($issues, 'warning', "widgets[0].component: component 'block.list' is not registered");
        $this->assertIssue($issues, 'error', "widgets[1].id: structure value 'Ab-1' does not match");
        $this->assertIssue($issues, 'error', "widgets[2].component: structure value 'list' does not match");
    }

    public function testMergedFileAndResourceCheck(): void
    {
        $checker = new Resource_checker(null, null, 'admin');
        $issues = $checker->checkMergedFile('items', ['model' => 'model_item;', 'nav' => ['title' => 'Items', 'parent' => 'system', 'order' => 'first', 'icons' => 'x']]);
        $this->assertIssue($issues, 'error', 'model: model must be a model class name');
        $this->assertIssue($issues, 'error', 'nav.order: expected int');
        $this->assertIssue($issues, 'error', 'nav.icons: unknown key');
        $this->assertSame([], $checker->checkMergedFile('items', ['model' => 'Model_Item', 'nav' => ['title' => 'Items', 'parent' => 'system', 'order' => 0]]));

        // 화면 하나: 그 화면이 읽는 설정만 (다른 엔티티 설정의 문제는 보지 않음)
        $config = $this->base() + ['form_other_config' => [['field' => 'a', 'lable' => 'x']]];
        $config['form_items_config'][1]['colspan'] = 99;
        $issues = $checker->checkResource($config, 'admin', 'items', ['form_items_list_config', 'form_items_config', 'list_items_config']);
        $this->assertSame(['form_items_config [1].colspan: value 99 is not one of: 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12'], $this->lines($issues, 'error'));
    }

    public function testLoaderNormalizesLegacyModes(): void
    {
        $item = Resource_loader::normalizeFormItem([
            'field' => 'a',
            'rules' => 'trim|required_mod[add|edit]|max_length[5]',
            'form_attributes' => ['view_mod' => 'add|view'],
        ]);
        $this->assertSame('trim|required_mod[create|update]|max_length[5]', $item['rules']);
        $this->assertSame('create|view', $item['form_attributes']['view_mod']);
        $this->assertSame(['update'], Resource_loader::normalizeFormItem(['form_attributes' => ['view_mod' => ['edit']]])['form_attributes']['view_mod']);
        $this->assertSame('list-2', Resource_loader::widgetPositionId(['component' => 'block.list'], 1));
        $this->assertSame('widget-1', Resource_loader::widgetPositionId([], 0));

        // 같은 대응이 네 곳에 있다: 로더, schema(field._base legacy), form_mode_name(서버 비교), 화면 JS formModeIncludes
        $checker = new Resource_checker(null, null, 'admin');
        $this->assertSame(Resource_loader::LEGACY_MODES, $checker->legacyModes());
        foreach (Resource_loader::LEGACY_MODES as $old => $new) {
            $this->assertSame($new, form_mode_name($old));
            $this->assertSame($new, form_mode_name($new));
        }
        $js = file_get_contents(FCPATH.'public/assets/builder/js/app-page-form.js');
        $this->assertStringContainsString("({ add: 'create', edit: 'update' })", $js);
    }

    public function testSchemaFilesAreJsonPortable(): void
    {
        foreach (glob(APPPATH.'config/extra/builder/schemas/*.php') as $file) {
            $schema = include $file;
            $this->assertSame('schema.'.basename($file, '.php'), $schema['name'] ?? null, $file);
            $this->assertArrayHasKey('root', $schema, $file);
            $this->assertSame($schema, json_decode(json_encode($schema), true), "{$file}: JSON 으로 옮길 수 없는 값");
            $this->assertDoesNotMatchRegularExpression('/[<>]/', json_encode($schema), "{$file}: HTML 조각");
        }
    }
}
