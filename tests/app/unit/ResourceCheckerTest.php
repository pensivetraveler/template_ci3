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
                ['field' => 'name', 'label' => 'lang:item.name', 'onclick' => ['kind' => 'view'], 'render' => ['callback' => 'renderMenuAuthCheckbox']],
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

    /** 화면 access: web 은 빠지면 알리고, 메뉴 권한을 쓰는 플랫폼에서는 읽지 않으므로 error */
    public function testScreenAccess(): void
    {
        $check = function (string $flag, array $method, array $properties = []): array {
            $config = $this->base();
            $config['route_config']['items']['properties'] += $properties;
            $config['route_config']['items']['methods']['list'] += $method;
            return (new Resource_checker(null, null, $flag))->checkPlatform($config, $flag);
        };
        $path = 'route_config items.methods.list.access';

        foreach (['public', 'guest', 'member', ['USR010', 'USR011']] as $access) $this->assertSame([], $check('web', ['access' => $access]));
        $this->assertIssue($check('web', []), 'warning', "{$path}: access is missing");
        $this->assertSame([], $this->lines($check('web', []), 'error'));
        $this->assertIssue($check('web', [], ['allowNoLogin' => true]), 'warning', "{$path}: legacy allowNoLogin");
        $this->assertIssue($check('web', ['access' => 'USR010']), 'error', "{$path}: value 'USR010' is not one of");
        $this->assertIssue($check('web', ['access' => []]), 'error', "{$path}: must not be empty");
        $this->assertIssue($check('web', ['access' => ['member of']]), 'error', "{$path}[0]: value 'member of' does not match");
        $this->assertIssue($check('web', ['access' => true]), 'error', "{$path}: expected string|list");
        $this->assertIssue($check('admin', ['access' => ['USR000']]), 'error', "{$path}: access is not read on 'admin'");

        // 제목·검색 정보도 web 만 읽는다
        $seo = str_replace('.access', '.seo', $path);
        $open = ['access' => 'public'];
        foreach ([['title' => '소개', 'description' => 'lang:home.intro', 'image' => 'public/a.png', 'noindex' => true], ['image' => 'https://a.test/a.png?v=1'], []] as $value) {
            $this->assertSame([], $check('web', $open + ['seo' => $value]));
        }
        foreach (['javascript:alert(1)', '//evil.test/a.png', 'https://a.test/"x'] as $image) {
            $this->assertIssue($check('web', $open + ['seo' => ['image' => $image]]), 'error', "{$seo}.image: value");
        }
        $this->assertIssue($check('web', $open + ['seo' => ['titel' => 'x']]), 'error', "{$seo}.titel: unknown key");
        $this->assertIssue($check('web', $open + ['seo' => ['noindex' => 'Y']]), 'error', "{$seo}.noindex: expected bool");
        $this->assertIssue($check('web', $open + ['seo' => true]), 'error', "{$seo}: expected object");
        $this->assertIssue($check('admin', ['seo' => ['title' => 'x']]), 'error', "{$seo}: seo is not read on 'admin'");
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

    /** 서버가 부르는 이름은 허용 목록에 있는 것뿐이다 (빌더-264, resources.md 6-1장). 규칙마다 수준과 unlisted 표시 */
    public function testRuleNames(): void
    {
        $this->assertSame([], $this->check($this->form(['rules' => 'trim|required|in_list[a,b]|regex_match[/^[A-Z][A-Z0-9_]*$/]|concat[name,name|&#95;]|min[1]|max[3]|dropzone_required|do_nothing'])));

        // 없는 이름은 칸에 채운 값을 늘 거부한다. 모양이 틀린 이름은 부르는 길이 없거나(::) PHP 함수가 된다(\)
        foreach (['trim|requird', 'trim|isset', 'trim||required', 'trim|', '|trim', ' trim', 'trim ', "trim\n", '\phpversion', 'DateTime::createFromFormat', 'trim[1]x', "do_nothing[\nphpversion[x]"] as $rules) {
            $this->assertNotSame([], $this->lines($this->check($this->form(['rules' => $rules])), 'error'), json_encode($rules));
        }
        // 부를 것이 있는 이름은 개발자가 적었을 수 있으므로 warning 이고, resource_apply 가 거부하게 표시한다
        foreach (['trim|phpversion', 'phpversion[1]', 'trim|PhpVersion', 'system[x]', 'callback_checkName', 'callback_phpversion[a]', 'callback_trim'] as $rules) {
            $issues = $this->check($this->form(['rules' => $rules]));
            $this->assertSame([['warning', true]], array_map(function ($issue) { return [$issue['level'], $issue['unlisted'] ?? false]; }, $issues), $rules);
        }
        // 배열로 적은 규칙과 닫힘 함수는 설정에 적을 수 없다
        foreach ([['trim', 'phpversion'], [['a', 'phpversion']], function () { return true; }] as $rules) $this->assertIssue($this->check($this->form(['rules' => $rules])), 'error', '[0].rules: expected string');

        // 검색 폼과 상세 화면의 칸도 같다
        $this->assertIssue($this->check(['filter_items_config' => ['filters' => [['field' => 'name', 'rules' => 'phpversion']]]]), 'warning', "'phpversion' is not in the allowed rules");
        $this->assertIssue($this->check(['view_items_config' => [['field' => 'name', 'rules' => 'phpversion']]]), 'warning', "'phpversion' is not in the allowed rules");

        // 정규식 규칙(regexp_config.php)은 적지 않아도 된다. 이름이 PHP 함수와 같으면 그 함수도 불린다
        $regexp = ['regexp' => ['valid_code' => ['exp' => 'x', 'flags' => ''], 'phpversion' => ['exp' => 'x', 'flags' => '']]];
        $this->assertSame([], $this->check($regexp + $this->form(['rules' => 'trim|valid_code'])));
        $this->assertCount(1, $this->check($regexp + $this->form(['rules' => 'phpversion'])));
    }

    /** 목록의 규칙은 검사 클래스에 있는 메서드이거나 까닭을 아는 이름이고, 규칙이 아닌 공개 메서드는 없다 */
    public function testListedRulesExist(): void
    {
        require_once BASEPATH.'libraries/Form_validation.php';
        require_once APPPATH.'libraries/MY_Form_validation.php';
        $missing = array_filter(Resource_checker::CALLABLES['rules'], function ($name) { return !method_exists('MY_Form_validation', $name); });
        $this->assertSame(['is_array', 'trim', 'dropzone_required', 'required_if_article_file_empty'], array_values($missing));
        foreach (['run', 'set_rules', 'set_data', 'set_message', 'reset_validation', 'addMethod', 'error_array', 'get_error_msg', 'set_value', '__call', '__construct'] as $name) {
            $this->assertTrue(method_exists('MY_Form_validation', $name), $name);
            $issues = $this->check($this->form(['rules' => 'trim|'.$name]));
            $this->assertSame([true], array_column($issues, 'unlisted'), $name);
            $this->assertSame(['warning'], array_column($issues, 'level'), $name);
        }
        // PHP 의 메서드 이름은 대소문자를 가리지 않지만 규칙 이름은 가린다
        $this->assertSame(['error'], array_column($this->check($this->form(['rules' => 'trim|Required'])), 'level'));
        // 새로 더한 규칙을 목록에 빠뜨리지 않게 견준다
        $other = ['addMethod', '__call', '__construct', 'build_error_msg', 'error_array', 'get_error_msg', 'error', 'error_string'];
        $own = array_filter((new ReflectionClass('MY_Form_validation'))->getMethods(ReflectionMethod::IS_PUBLIC), function ($method) { return $method->class === 'MY_Form_validation'; });
        $this->assertSame([], array_values(array_diff(array_column($own, 'name'), $other, Resource_checker::CALLABLES['rules'])));
    }

    /** 선택지의 함수·모델 메서드·컨트롤러 메서드와 perform */
    public function testCallableNames(): void
    {
        $option = function (string $type, $method): array { return ['option_type' => $type, 'option_data' => ['model' => 'Model_Board', 'method' => $method, 'params' => []], 'render' => ['id' => 'a', 'text' => 'b']]; };
        foreach ([['custom', 'get_lang_options'], ['custom', 'Get_Lang_Options'], ['model', 'getList'], ['model', 'getlist'], ['method', 'getClassList'], ['api', 'get'], ['script', 'onChangeTrigger'], ['yn', 'phpversion']] as [$type, $method]) {
            $this->assertSame([], $this->check($this->form(['option_attributes' => $option($type, $method)])), "{$type} {$method}");
        }
        foreach ([['custom', 'phpversion'], ['custom', 'PhpVersion'], ['custom', 'getList'], ['model', 'truncate'], ['model', 'deleteAllTables'], ['model', 'get_lang_options'], ['method', 'delFileData'], ['method', 'getList'], ['script', 'eval'], ['script', 'get_lang_options']] as [$type, $method]) {
            $places = [
                'form_items_config' => $this->form(['option_attributes' => $option($type, $method)]),
                'form_items_config [0].list_attributes' => $this->form(['list_attributes' => ['option_attributes' => $option($type, $method)]]),
                'list_items_config' => ['list_items_config' => [['field' => 'name', 'option_attributes' => $option($type, $method)]]],
                'filter_items_config' => ['filter_items_config' => ['filters' => [['field' => 'name', 'option_attributes' => $option($type, $method)]]]],
                'view_items_config' => ['view_items_config' => [['field' => 'name', 'option_attributes' => $option($type, $method)]]],
            ];
            foreach ($places as $place => $over) {
                $issues = $this->check($over);
                $this->assertSame([['warning', true]], array_map(function ($issue) { return [$issue['level'], $issue['unlisted'] ?? false]; }, $issues), "{$place} {$type} {$method}");
                $this->assertStringContainsString('option_data.method', $issues[0]['path']);
            }
        }
        foreach (['\phpversion', 'DateTime::createFromFormat', ' phpversion', "get_lang_options\n", ['DateTime', 'createFromFormat']] as $method) {
            $this->assertNotSame([], $this->lines($this->check($this->form(['option_attributes' => $option('custom', $method)])), 'error'), json_encode($method));
        }
        $this->assertIssue($this->check($this->form(['option_attributes' => $option('Custom', 'phpversion')])), 'error', 'option_type');

        $route = $this->base()['route_config'];
        $route['items']['methods']['run'] = ['category' => 'action', 'properties' => ['perform' => 'logoutUser']];
        $this->assertSame([], $this->check(['route_config' => $route]));
        $route['items']['methods']['run']['properties']['perform'] = 'delFileData';
        $this->assertIssue($this->check(['route_config' => $route]), 'warning', "run.properties.perform: 'delFileData' is not in the allowed controller_methods");
    }

    /** 프로젝트가 더하는 자리. 템플릿의 파일은 비어 있고, 설정 값(config)에 같은 이름을 적어도 읽지 않는다 */
    public function testProjectNames(): void
    {
        $this->assertSame(array_fill_keys(['rules', 'functions', 'model_methods', 'controller_methods', 'tables', 'models', 'web_models', 'public_models', 'rule_columns', 'read_apis', 'screen_functions'], []), include APPPATH.'config/extra/custom_callables.php');
        $config = array_merge($this->base(), ['form_items_config' => [['field' => 'name', 'rules' => 'trim|callback_checkName|zip_code', 'option_attributes' => ['option_type' => 'custom', 'option_data' => ['method' => 'get_shop_options', 'params' => []]]]]]);
        $this->assertCount(3, $this->check($config + ['custom_callables' => ['rules' => ['zip_code']], 'callables' => ['rules' => ['zip_code']]]));
        $checker = new Resource_checker(null, null, 'admin', ['rules' => ['callback_checkName', 'zip_code'], 'functions' => ['get_shop_options']]);
        $this->assertSame([], $checker->checkPlatform($config, 'admin'));

        // 예전 모양의 파일(새 목록이 없음)도 읽는다. 표·모델·표.칸·화면 함수를 더한 것
        $config = array_merge($this->base(), ['form_items_config' => [
            ['field' => 'name', 'rules' => 'is_unique[shop.code]', 'option_attributes' => ['option_type' => 'db', 'option_data' => ['table' => 'shop'], 'onload' => 'setShop']],
            ['field' => 'b', 'option_attributes' => ['option_type' => 'model', 'option_data' => ['model' => 'Model_Shop', 'method' => 'getList']]],
        ], 'list_items_config' => [['field' => 'name', 'onclick' => ['kind' => 'setShop']]]]);
        $this->assertCount(5, $this->check($config));
        $checker = new Resource_checker(null, null, 'admin', ['tables' => ['shop'], 'models' => ['Model_Shop::getList'], 'rule_columns' => ['shop.code'], 'screen_functions' => ['setShop']]);
        $this->assertSame([], $checker->checkPlatform($config, 'admin'));
        // 화면은 window[이름] 으로 찾으므로 대소문자까지 같아야 한다
        $config['list_items_config'] = [['field' => 'name', 'onclick' => ['kind' => 'setshop']], ['field' => 'b', 'onchange' => 'afterselectcolumnchange']];
        $this->assertSame(['[0].onclick.kind', '[1].onchange'], array_column($checker->checkPlatform($config, 'admin'), 'path'));
    }

    private function assertUnlisted(array $issues, string $path, string $message): void
    {
        $this->assertSame([['warning', true, $path]], array_map(function ($issue) { return [$issue['level'], $issue['unlisted'] ?? false, $issue['path']]; }, $issues), $message);
    }

    /** 선택지가 읽는 표·모델·칸과 SQL 이 되는 조건 (빌더-270) */
    public function testOptionSources(): void
    {
        $check = function (array $attributes, string $flag = 'admin'): array {
            return (new Resource_checker(null, null, $flag))->checkPlatform(['form_items_config' => [['field' => 'name', 'option_attributes' => $attributes]]], $flag);
        };
        $model = function (array $params, array $data = [], array $render = []): array {
            return ['option_type' => 'model', 'option_data' => $data + ['model' => 'Model_Board', 'method' => 'getList', 'params' => $params], 'render' => $render + ['id' => 'board_id', 'text' => 'board.board_name']];
        };
        foreach ([
            $model(['where' => ['user.del_yn' => 'N', 'a >=' => 1, 'b!=' => 2, 'c' => [1, 2]], 'whereNot' => ['sml_cd' => '000'], 'orderBy' => [['a' => 'ASC'], ['b' => 'desc']], 'groupBy' => ['a', 'b.c'], 'limit' => ['limit' => 5]]),
            $model(['where' => [['a' => "x') OR 1=1"], ['b' => 1]]], [], ['add' => 'code', 'extra' => ['a', 'board.b']]),
            $model([], ['model' => 'Model_Sys_Cfg', 'method' => 'getBigCfgList']),
            ['option_type' => 'code', 'option_data' => ['params' => ['big_cd' => 'USR']]],
            ['option_type' => 'static', 'option_data' => ['params' => 'a', '1=1' => 'b']],
        ] as $attributes) $this->assertSame([], $check($attributes), json_encode($attributes));

        $data = 'option_attributes.option_data.';
        foreach ([
            [$data.'model', $model([], ['model' => 'Model_User_Token'])],
            [$data.'model', $model([], ['model' => 'Model_Order'])],
            [$data.'model', $model([], ['model' => 'Model_Sys_Cfg'])],
            [$data.'table', ['option_type' => 'db', 'option_data' => ['table' => 'user_token', 'params' => []]]],
            [$data.'params', ['option_type' => 'db', 'option_data' => ['table' => 'program', 'params' => '1=1 OR 1']]],
            [$data.'params', ['option_type' => 'db', 'option_data' => ['table' => 'program', 'params' => ['(select 1)' => 1]]]],
            [$data.'params', ['option_type' => 'code', 'option_data' => ['params' => ["cd' or 1" => 1]]]],
            ['option_attributes.render.text', $model([], [], ['text' => 'user.password'])],
            ['option_attributes.render.id', $model([], [], ['id' => 'user_email'])],
            ['option_attributes.render.extra', $model([], [], ['extra' => ['(select password from user limit 1) as subject']])],
            [$data.'select.text', $model([], ['select' => ['text' => '(select 1) as a']])],
            [$data.'params.join', $model(['join' => [['table' => 'user', 'matches' => ['user_id' => 'user_id']]]])],
            [$data.'params.period', $model(['period' => ['start' => 'a', 'from' => '', 'to' => '']])],
            [$data.'params.filter', $model(['filter' => ['where' => ['a) or (1' => 1]]])],
            [$data.'params.orLike', $model(['orLike' => ['fields' => ['password'], 'value' => 'a']])],
            [$data.'params.where', $model(['where' => 'a = 1'])],
            [$data.'params.where', $model(['where' => [['password' => 'a']]])],
            [$data.'params.like', $model(['like' => ['a) or (1' => 1]])],
            [$data.'params.whereIn', $model(['whereIn' => ["a\n" => 1]])],
            [$data.'params.orderBy', $model(['orderBy' => ['(select sleep(1))' => 'ASC']])],
            [$data.'params.groupBy', $model(['groupBy' => ['a', ['rand()']]])],
        ] as [$path, $attributes]) $this->assertUnlisted($check($attributes), "[0].{$path}", json_encode($attributes));

        // 사용자 페이지의 선택지는 방문자에게 나간다. 관리자에게 여는 모델도 받지 않는다
        $this->assertUnlisted($check($model([]), 'web'), '[0].'.$data.'model', 'web');
        $names = $model([], ['model' => 'Model_User'], ['id' => 'user_id', 'text' => 'user.name']);
        $this->assertSame([], $check($names));
        $this->assertUnlisted($check($names, 'web'), '[0].'.$data.'model', 'web user');
        $filter = ['filter_logs_user_access_config' => ['filters' => [['field' => 'name', 'option_attributes' => $names]]]];
        $this->assertSame([], (new Resource_checker(null, null, 'web'))->checkPlatform($filter, 'web'));

        $picker = function (string $model): array {
            return $this->check($this->form(['type' => 'text', 'subtype' => 'record-picker', 'picker' => ['source' => 'items/list', 'model' => $model]]));
        };
        $this->assertSame([], $picker('Model_Board'));
        $this->assertUnlisted($picker('Model_User_Token'), '[0].picker.model', 'picker');
    }

    /** 검사 규칙의 인자로 적는 표와 칸 (빌더-270) */
    public function testRuleTargets(): void
    {
        foreach (['is_unique[user.id]', 'is_unique[user.email.user_id]', 'edit_unique[user.id.3]', 'check_conditions[user.id|del_yn.use_yn|N.Y]', 'check_conditions[user.id||]', 'required_if_empty_data[category.category_icon.category_id]', 'required_if_empty_file[a[]|category.category_icon.category_id]', 'max_files[3|category.category_icon.category_id]'] as $rules) {
            $this->assertSame([], $this->check($this->form(['rules' => 'trim|'.$rules])), $rules);
        }
        foreach (['is_unique[user_token.token]', 'is_unique[user.password.user_id]', 'is_unique', 'is_unique[user]', 'is_unique[user.id = 1 or 1]', 'is_unique[user.id|x]', 'is_unique[user.id.user_id) or (1]', 'edit_unique[user.id]', 'check_conditions[user.id|1=1) or (a|1]', 'check_conditions[user_token.token|a|1]', 'required_if_empty_data[order.memo.order_id]', 'required_if_empty_file[a|user.password.user_id]', 'max_files[3|user.password.user_id]', 'max_files[3|category.category_icon.(select 1)]'] as $rules) {
            $this->assertUnlisted($this->check($this->form(['rules' => 'trim|'.$rules])), '[0].rules', $rules);
        }
        // DB 를 읽는 규칙을 더하면 인자의 모양도 적는다
        preg_match_all('/function (\w+)\((?:(?!\n    (?:public|protected) function).)*?->db\b/s', strstr(file_get_contents(APPPATH.'libraries/MY_Form_validation.php'), 'Custom Rules'), $m);
        $targets = (new ReflectionClass('Resource_checker'))->getConstant('RULE_TARGETS');
        $this->assertSame([], array_diff(array_intersect($m[1], Resource_checker::CALLABLES['rules']), array_keys($targets)));
        $this->assertContains('is_unique', $m[1]);
    }

    /** 화면이 window[이름] 으로 부르는 자리는 모두 같은 목록을 본다 (빌더-270) */
    public function testScreenFunctions(): void
    {
        $route = function (string $name): array {
            $route = $this->base()['route_config'];
            $route['items']['methods']['list']['buttons'] = ['fill' => ['text' => 'Fill', 'action' => $name]];
            return ['route_config' => $route];
        };
        $block = function (string $name): array {
            $route = $this->base()['route_config'];
            $route['items']['methods']['board'] = ['category' => 'blank', 'widgets' => [['id' => 'a', 'component' => 'block.list', 'settings' => ['resource' => 'items', 'buttons' => ['fill' => ['action' => $name]]]]]];
            return ['route_config' => $route];
        };
        $list = function (array $item): array { return ['list_items_config' => [['field' => 'name'] + $item]]; };
        $places = [
            'items.methods.list.buttons.fill.action' => $route,
            'items.methods.board.widgets[0].settings.buttons.fill.action' => $block,
            '[0].render.callback' => function ($name) use ($list) { return $list(['render' => ['callback' => $name]]); },
            '[0].onclick.kind' => function ($name) use ($list) { return $list(['onclick' => ['kind' => $name]]); },
            '[0].onClick.kind' => function ($name) use ($list) { return $list(['onClick' => ['kind' => $name]]); },
            '[0].onchange' => function ($name) use ($list) { return $list(['onchange' => $name]); },
            '[0].onChange' => function ($name) use ($list) { return $list(['onChange' => $name]); },
            '[0].list_attributes.render.callback' => function ($name) { return $this->form(['list_attributes' => ['render' => ['callback' => $name]]]); },
            '[0].form_attributes.change_after' => function ($name) { return $this->form(['form_attributes' => ['change_after' => $name]]); },
            '[0].form_attributes.change_after.callback' => function ($name) { return $this->form(['form_attributes' => ['change_after' => ['callback' => $name, 'params' => []]]]); },
            '[0].option_attributes.render.callback' => function ($name) { return $this->form(['option_attributes' => ['render' => ['callback' => $name]]]); },
            '[0].option_attributes.onload' => function ($name) { return $this->form(['option_attributes' => ['onload' => $name]]); },
            '[0].option_attributes.onchange.callback' => function ($name) { return $this->form(['option_attributes' => ['onchange' => ['callback' => $name]]]); },
            '[0].option_attributes.option_data.method' => function ($name) { return $this->form(['option_attributes' => ['option_type' => 'script', 'option_data' => ['method' => $name]]]); },
            '[0].option_attributes.option_data.function' => function ($name) { return $this->form(['option_attributes' => ['option_type' => 'script', 'option_data' => ['function' => $name]]]); },
        ];
        foreach ($places as $path => $over) {
            $this->assertSame([], $this->check($over('onChangeTriggerSelect')), $path);
            foreach (['eval', 'fetch', 'open', 'String', 'deleteData'] as $name) $this->assertUnlisted($this->check($over($name)), $path, "{$path} {$name}");
            $issues = $this->check($over('redirect'));
            if(stripos($path, 'onclick') !== false) $this->assertSame([], $issues, $path);
            else $this->assertUnlisted($issues, $path, "{$path} redirect");
        }

        // 목록의 이름은 템플릿의 JS 에 있는 함수다 (articleListRender 는 견본 설정의 이름)
        $scripts = implode('', array_map('file_get_contents', array_merge(glob(FCPATH.'public/assets/builder/js/*.js'), glob(FCPATH.'public/assets/admin/js/*.js'))));
        foreach (array_diff(Resource_checker::CALLABLES['screen_functions'], ['articleListRender']) as $name) $this->assertMatchesRegularExpression("/^function {$name}\\(/m", $scripts);

        // 부르면 바로 저장하는 함수는 목록의 onchange 에만. onload·render 에 적으면 화면을 여는 것만으로 PATCH 가 나간다 (빌더-281)
        foreach (['afterSelectColumnChange', 'afterCheckboxColumnChange'] as $name) {
            $this->assertMatchesRegularExpression("/^function {$name}\\(/m", $scripts);
            foreach ($places as $path => $over) {
                if(in_array($path, ['[0].onchange', '[0].onChange'], true)) $this->assertSame([], $this->check($over($name)), $path);
                else $this->assertUnlisted($this->check($over($name)), $path, "{$path} {$name}");
            }
        }

        // 빌더가 만드는 속성을 직접 적으면 이름이 목록을 지나지 않는다
        foreach (['data-option-onload', 'Data-Option-Type', 'data-change-after', 'data-onchange', 'data-cell-click'] as $name) {
            $this->assertUnlisted($this->check($this->form(['attributes' => [$name => 'eval']])), "[0].attributes.{$name}", $name);
        }
        $this->assertSame([], $this->check($this->form(['attributes' => ['data-options' => 'a', 'data-onchanged' => 'b']])));
    }

    /** 폼을 열거나 값을 바꾸면 나가는 요청: 이 사이트 API 의 목록과 선택지를 GET 으로만 (빌더-281) */
    public function testRequestAddresses(): void
    {
        $api = function (array $data): array { return $this->form(['option_attributes' => ['option_type' => 'api', 'option_data' => $data]]); };
        foreach ([[], ['url' => 'api/items', 'method' => 'GET'], ['url' => '/api/items/options', 'params' => ['url' => 'a']], ['url' => '', 'method' => '']] as $data) $this->assertSame([], $this->check($api($data)), json_encode($data));
        foreach (['post', 'POST', 'put', 'delete'] as $method) $this->assertUnlisted($this->check($api(['url' => 'api/items', 'method' => $method])), '[0].option_attributes.option_data.method', $method);
        foreach (['auth/logout', 'api/items/5', 'api/menuList/caching', 'api/items/prepareExports', 'module/logger/visit', 'admin/api/items', 'api', "api//items"] as $url) {
            $this->assertUnlisted($this->check($api(['url' => $url])), '[0].option_attributes.option_data.url', $url);
        }
        // 다른 종류의 선택지는 이 값을 읽지 않는다
        $this->assertSame([], $this->check($this->form(['option_attributes' => ['option_type' => 'yn', 'option_data' => ['url' => 'auth/logout', 'method' => 'post']]])));

        $route = function (array $params): array {
            $route = $this->base()['route_config'];
            $route['items']['methods']['list']['buttons'] = ['x' => ['text' => 'X', 'action' => 'fillDefaultAuth', 'params' => $params]];
            return ['route_config' => $route];
        };
        $list = function (array $item): array { return ['list_items_config' => [['field' => 'name'] + $item]]; };
        $places = [
            '[0].form_attributes.change_after.params' => function ($params) { return $this->form(['form_attributes' => ['change_after' => ['callback' => 'onChangeTriggerSelect', 'params' => $params]]]); },
            '[0].option_attributes.onload.params' => function ($params) { return $this->form(['option_attributes' => ['onload' => ['callback' => 'onChangeTriggerSelect', 'params' => $params]]]); },
            '[0].option_attributes.render.params' => function ($params) { return $this->form(['option_attributes' => ['render' => ['callback' => 'onChangeTriggerSelect', 'params' => $params]]]); },
            '[0].option_attributes.option_data.params' => function ($params) { return $this->form(['option_attributes' => ['option_type' => 'script', 'option_data' => ['method' => 'onChangeTriggerSelect', 'params' => $params]]]); },
            '[0].render.params' => function ($params) use ($list) { return $list(['render' => ['callback' => 'onChangeTriggerSelect', 'params' => $params]]); },
            '[0].onclick.params' => function ($params) use ($list) { return $list(['onclick' => ['kind' => 'onChangeTriggerSelect', 'params' => $params]]); },
            'items.methods.list.buttons.x.params' => $route,
        ];
        foreach ($places as $path => $over) {
            foreach ([['target' => 'name'], ['url' => '/admin/api/items/options'], ['url' => '/api/items'], ['add_uri' => 'api/items/options'], ['add_uri' => '/api/items', 'render' => ['id' => 'a']]] as $params) $this->assertSame([], $this->check($over($params)), $path.json_encode($params));
            foreach (['https://example.com/a', '//example.com/api/items', 'api/items', '/web/api/items', '/admin/auth/logout', '/admin/api/items/options?a=1', '/admin/api/../auth/logout', ['a']] as $url) $this->assertUnlisted($this->check($over(['url' => $url])), "{$path}.url", $path.json_encode($url));
            foreach (['auth/logout', 'api/items/5', '../api/items'] as $url) $this->assertUnlisted($this->check($over(['add_uri' => $url])), "{$path}.add_uri", $path.$url);
        }

        // 화면 JS 는 change_after 의 ' 를 " 로 바꿔 읽는다: 아래 값은 callback 이 eval 이 된다
        $this->assertUnlisted($this->check($places['[0].form_attributes.change_after.params'](['target' => "a'},'callback':'eval','params':{'x':'b"])), '[0].form_attributes.change_after', 'quote');
    }

    /** 상세를 열 때 PUT 하는 API 와 블록의 API 주소 (빌더-281) */
    public function testScreenApis(): void
    {
        $view = function (string $api): array {
            $route = $this->base()['route_config'];
            $route['items']['methods']['view'] = ['category' => 'view', 'properties' => ['readApi' => $api]];
            return ['route_config' => $route];
        };
        $block = function (array $settings, string $component = 'block.view'): array { return $this->checkWidgets([['id' => 'a1', 'component' => $component, 'settings' => $settings + ['resource' => 'items', 'key' => 3]]]); };
        foreach (['', 'articleRead', 'ArticleRead'] as $api) {
            $this->assertSame([], $this->check($view($api)));
            $this->assertSame([], $block(['readApi' => $api]));
        }
        $this->assertUnlisted($this->check($view('administrators')), 'items.methods.view.properties.readApi', 'screen');
        $this->assertUnlisted($block(['readApi' => 'administrators']), 'items.methods.board.widgets[0].settings.readApi', 'block');
        $checker = new Resource_checker(null, null, 'admin', ['read_apis' => ['noticeRead']]);
        $this->assertSame([], $checker->checkPlatform(array_merge($this->base(), $view('noticeRead')), 'admin'));

        $this->assertSame([], $block(['api' => 'itemStock']));
        foreach (['menuList/caching', 'userApprovals/approve', 'items/'] as $api) $this->assertUnlisted($block(['api' => $api]), 'items.methods.board.widgets[0].settings.api', $api);
    }

    /** 누르면 여는 주소와 요청을 보내는 HTML 속성 (빌더-281) */
    public function testScreenLinks(): void
    {
        $places = [
            ['admin_nav_menu', '[0].attr.href', function ($url) { return ['admin_nav_menu' => [['title' => 'A', 'attr' => ['href' => $url]]]]; }],
            ['list_items_config', '[0].onclick.attrs.href', function ($url) { return ['list_items_config' => [['field' => 'name', 'onclick' => ['kind' => 'popup', 'attrs' => ['href' => $url, 'title' => 'A']]]]]; }],
            ['form_items_config', '[0].form_attributes.sample_file', function ($url) { return $this->form(['form_attributes' => ['sample_file' => $url]]); }],
        ];
        foreach ($places as [$config, $path, $over]) {
            foreach (['', '#', '#a', '/admin/items', 'public/assets/a.xlsx', 'https://example.com/a?b=1', 'mailto:a@example.com'] as $url) $this->assertSame([], $this->check($over($url)), $path.$url);
            foreach (['javascript:alert(1)', 'javascript://x/%0aalert(1)', "java\tscript:alert(1)", 'data:text/html,a', '//example.com', 'https://a@example.com', '\\\\example.com'] as $url) $this->assertUnlisted($this->check($over($url)), $path, $path.$url);
        }
        $this->assertUnlisted($this->check($places[2][2]('/a" data-action="go')), $places[2][1], 'quote');
        $merged = (new Resource_checker(null, null, 'admin'))->checkMergedFile('items', ['nav' => ['title' => 'A', 'attr' => ['href' => 'javascript:alert(1)']]]);
        $this->assertUnlisted($merged, 'nav.attr.href', 'merged');

        foreach (['data-action', 'Data-Href', 'formaction', 'action', 'formmethod', 'href', 'xlink:href', 'src', 'srcset', 'ping'] as $name) {
            $this->assertUnlisted($this->check($this->form(['attributes' => [$name => '/a']])), "[0].attributes.{$name}", $name);
        }
        $this->assertSame([], $this->check($this->form(['attributes' => ['data-actions' => 'a', 'data-src-type' => 'b', 'accept' => '.jpg', 'class' => ['a', 'b']]])));
    }

    /** 글자가 HTML 이 되어 위의 검사를 피하는 값: 태그와 속성을 끝내는 " (빌더-281) */
    public function testTextBecomesHtml(): void
    {
        $tag = '<select data-option-type="api" data-option-method="post" data-option-url="api/items"></select>';
        $places = [
            '[0].label' => ['label' => $tag],
            '[0].form_text' => ['form_text' => $tag],
            '[0].form_text.line' => ['form_text' => ['line' => $tag]],
            '[0].form_text.replace[0]' => ['form_text' => ['line' => 'a %s', 'replace' => [$tag]]],
            '[0].errors.required' => ['errors' => ['required' => $tag]],
            '[0].form_attributes.unit' => ['form_attributes' => ['unit' => $tag]],
            '[0].group_attributes.form_text' => ['group_attributes' => ['form_text' => $tag]],
            '[0].attributes.title' => ['attributes' => ['title' => 'a" data-option-onload="eval']],
            '[0].attributes.class[1]' => ['attributes' => ['class' => ['a', 'b" data-action="go']]],
            '[0].category' => ['category' => 'a" data-action="go'],
        ];
        foreach ($places as $path => $item) $this->assertUnlisted($this->check($this->form($item)), $path, $path);
        $this->assertUnlisted($this->check(['list_items_config' => [['field' => 'name', 'label' => $tag]]]), '[0].label', 'list');
        $this->assertUnlisted($this->check(['filter_items_config' => ['filters' => [['field' => 'name']], 'help_block' => ['text' => $tag]]]), 'help_block.text', 'filter');
        $route = $this->base()['route_config'];
        $route['items']['methods']['list']['buttons'] = ['x' => ['text' => $tag]];
        $this->assertUnlisted($this->check(['route_config' => $route]), 'items.methods.list.buttons.x.text', 'button');

        $this->assertSame([], $this->check($this->form(['label' => "a < b & 'c'", 'form_text' => '"확인"을 누르면<br>저장합니다. <b>한 번</b>만<br />', 'rules' => 'regex_match[/^[<a"]+$/]', 'attributes' => ['title' => "it's"]])));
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

        $route = $this->base()['route_config'];
        $route['items']['properties']['allows'] = ['list', 'excel'];
        $issues = $this->check(['route_config' => $route]);
        $this->assertIssue($issues, 'warning', "properties.allows[1]: method 'excel' is not in methods");
        $this->assertCount(1, $issues, 'list 는 있고, 없는 메서드도 error 는 아님');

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

    /** 사용자 페이지의 메뉴·바닥글 web_nav_config (빌더-202) */
    public function testSiteNav(): void
    {
        $check = function ($nav, string $flag = 'web'): string {
            $route = ['about' => ['methods' => ['index' => ['category' => 'blank', 'access' => 'public']]]];
            return implode("\n", $this->lines((new Resource_checker(null, null, $flag))->checkPlatform(['route_config' => $flag === 'web' ? $route : [], "{$flag}_nav_config" => $nav], $flag), 'error'));
        };
        $links = function (array ...$links): array { return ['menu' => ['links' => $links]]; };

        $ok = array_map(function ($url) { return ['text' => 'a', 'url' => $url]; }, ['/about', '/About?a=1', 'https://example.com', '#a', 'tel:02-1', '/public/uploads/a.pdf', '/admin']);
        $this->assertSame('', $check(['menu' => ['logo' => '', 'align' => 'start', 'links' => $ok], 'footer' => ['html' => '<p>a</p>', 'links' => [['text' => 'a', 'url' => '/about', 'access' => ['USR010'], 'new_tab' => true]]]]));
        $this->assertStringContainsString("menu.links[1].url: '/none' has no route_config entry", $check($links($ok[0], ['text' => 'a', 'url' => '/none'])));
        $this->assertStringContainsString("'/about/none' is not a screen", $check($links(['text' => 'a', 'url' => '/about/none'])));
        $this->assertStringContainsString('is not allowed as a link', $check($links(['text' => 'a', 'url' => 'about'])));
        $this->assertStringContainsString('menu.links[0].text: required key is missing', $check($links(['url' => '/about'])));
        $this->assertStringContainsString("'publik' is not one of", $check($links(['text' => 'a', 'url' => '/about', 'access' => 'publik'])));
        $this->assertStringContainsString('header: unknown key', $check(['header' => []]));
        $this->assertStringContainsString('menu.color: unknown key', $check(['menu' => ['color' => 'red']]));
        $this->assertNotSame('', $check('x'));
        $this->assertSame('', $check('x', 'admin'));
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
        $this->assertIssue($issues, 'error', "widgets[1].id: structure value 'Ab-1' does not match");
        $this->assertIssue($issues, 'error', "widgets[2].component: structure value 'list' does not match");
    }

    /** 화면 하나의 widgets 를 검사한 결과 */
    private function checkWidgets(array $widgets, string $category = 'blank', array $methods = []): array
    {
        $route = $this->base()['route_config'];
        $route['items']['methods'] += $methods + ['board' => ['category' => $category, 'widgets' => $widgets]];
        return $this->check(['route_config' => $route]);
    }

    public function testWidgets(): void
    {
        $list = ['id' => 'list001', 'component' => 'block.list', 'colspan' => 8, 'settings' => ['resource' => 'items', 'limit' => 5, 'filter' => 'filt001', 'actions' => ['edit' => false], 'buttons' => false]];
        $filter = ['id' => 'filt001', 'component' => 'block.filter', 'colspan' => 4];
        $view = ['id' => 'view001', 'component' => 'block.view', 'settings' => ['resource' => 'items', 'key' => 3]];
        $this->assertSame([], $this->checkWidgets([$list, $filter, $view]), '맞는 설정');

        $with = function (array $settings, array $more = []) use ($list) {
            return array_merge($list, $more, ['settings' => $settings + ['resource' => 'items']]);
        };
        $cases = [
            '겹치는 id' => [[$with([]), $with([])], "widgets[1].id: widget id 'list001' is used twice"],
            '옆 폼이 쓰는 id' => [[$with([]), ['id' => 'list001-side', 'component' => 'block.form', 'settings' => ['resource' => 'items']]], "is taken by the side block of list 'list001'"],
            '없는 컴포넌트' => [[['id' => 'x', 'component' => 'block.nothing']], "component 'block.nothing' is not registered"],
            '놓을 수 없는 컴포넌트' => [[['id' => 'x', 'component' => 'block._base']], 'cannot be placed on a screen'],
            '컴포넌트 없음' => [[['id' => 'x']], 'component: required key is missing'],
            '모르는 키' => [[$with([], ['colspn' => 4])], 'widgets[0].colspn: unknown key'],
            '칸 수' => [[$with([], ['colspan' => 13])], 'colspan: value 13 is out of range'],
            '모르는 settings' => [[$with(['limt' => 5])], 'settings.limt: unknown key'],
            'settings 타입' => [[$with(['limit' => 'five'])], 'settings.limit: expected int'],
            'settings 범위' => [[$with(['limit' => 0])], 'settings.limit: value 0 is out of range'],
            '없는 리소스' => [[$with(['resource' => 'nothing'])], "class 'nothing' has no route_config entry"],
            '리소스 없음' => [[['id' => 'x', 'component' => 'block.form']], 'settings.resource: required on a blank screen'],
            '없는 메서드' => [[$with(['method' => 'table'])], "method 'table' is not in methods of 'items'"],
            '레코드 없는 상세' => [[['id' => 'x', 'component' => 'block.view', 'settings' => ['resource' => 'items']]], 'settings.key: required'],
            '검색 폼이 아님' => [[$with(['filter' => 'view001']), $view], "widget 'view001' is not a block.filter"],
            '검색 폼을 둘이 씀' => [[$with(['filter' => 'filt001']), $with(['filter' => 'filt001'], ['id' => 'list002']), $filter], "filter 'filt001' already belongs to another list"],
        ];
        foreach ($cases as $name => [$widgets, $message]) {
            $this->assertStringContainsString($message, implode("\n", $this->lines($this->checkWidgets($widgets), 'error')), $name);
        }

        // 화면이 리소스·레코드를 주는 문맥에서는 적지 않아도 된다
        $this->assertSame([], $this->lines($this->checkWidgets([['id' => 'x', 'component' => 'block.view']], 'view'), 'error'));
        $this->assertIssue($this->checkWidgets([array_merge($filter, ['settings' => ['resource' => 'items']])]), 'warning', 'no block.list points to this filter');
    }

    /** 모달 버튼은 있는 화면의 블록만 가리킨다 */
    /** 구역·반응형 (빌더-193, components.md 7-12) */
    public function testSectionsAndResponsive(): void
    {
        $lines = function (array $method, string $level = 'error'): string {
            $route = $this->base()['route_config'];
            $route['items']['methods']['board'] = $method + ['category' => 'blank'];
            return implode("\n", $this->lines($this->check(['route_config' => $route]), $level));
        };
        $widget = function (array $more = []): array { return $more + ['id' => 'x1', 'component' => 'block.list', 'settings' => ['resource' => 'items']]; };
        $sections = [['id' => 'top', 'width' => 'full', 'background' => 'primary-soft', 'space' => 'lg', 'hide' => ['base']], ['id' => 'main']];

        $valid = ['sections' => $sections, 'widgets' => [$widget(['section' => 'main', 'colspan' => ['base' => 12, 'lg' => 7], 'hide' => ['md']]), $widget(['id' => 'x2'])]];
        $this->assertSame(['', ''], [$lines($valid), $lines($valid, 'warning')]);

        $cases = [
            "widgets[0].section: section 'gone' is not in sections" => ['sections' => $sections, 'widgets' => [$widget(['section' => 'gone'])]],
            "widgets[0].section: section 'top' is not in sections" => ['widgets' => [$widget(['section' => 'top'])]],
            "sections[1].id: section id 'top' is used twice" => ['sections' => [['id' => 'top'], ['id' => 'top']], 'widgets' => [$widget()]],
            'sections[0].id: required key is missing' => ['sections' => [['width' => 'full']], 'widgets' => [$widget()]],
            "sections[0].background: value '#fff' is not one of" => ['sections' => [['id' => 'top', 'background' => '#fff']], 'widgets' => [$widget()]],
            "sections[0].width: value '100px' is not one of" => ['sections' => [['id' => 'top', 'width' => '100px']], 'widgets' => [$widget()]],
            'sections[0].space: expected string, got int' => ['sections' => [['id' => 'top', 'space' => 3]], 'widgets' => [$widget()]],
            'sections[0].style: unknown key' => ['sections' => [['id' => 'top', 'style' => 'x']], 'widgets' => [$widget()]],
            'colspan.lg: value 13 is out of range' => ['widgets' => [$widget(['colspan' => ['lg' => 13]])]],
            'colspan.xl: unknown key' => ['widgets' => [$widget(['colspan' => ['xl' => 6]])]],
            'colspan: must not be empty' => ['widgets' => [$widget(['colspan' => []])]],
            'colspan: expected int|object, got list' => ['widgets' => [$widget(['colspan' => [6, 12]])]],
            "hide[0]: value 'xl' is not one of" => ['widgets' => [$widget(['hide' => ['xl']])]],
            'hide: expected list, got string' => ['widgets' => [$widget(['hide' => 'lg'])]],
        ];
        foreach ($cases as $message => $method) $this->assertStringContainsString($message, $lines($method));
        $this->assertStringContainsString('widgets[0].hide: hidden at every width', $lines(['widgets' => [$widget(['hide' => ['lg', 'md', 'base']])]], 'warning'));
        $this->assertStringContainsString('sections: sections are read only with widgets', $lines(['sections' => $sections], 'warning'));

        // 화면이 받는 이름과 schema 가 받는 이름이 같다
        $props = (include APPPATH.'config/extra/builder/schemas/route.php')['definitions'];
        foreach (SECTION_OPTIONS as $name => $options) $this->assertSame([$options, $options[0]], [$props['section']['props'][$name]['enum'], $props['section']['props'][$name]['default']], $name);
        $this->assertSame(array_keys(WIDGET_BREAKPOINTS), $props['breakpoint']['enum']);
    }

    public function testLayoutClasses(): void
    {
        $cases = [
            'col-md-12' => [], 'col-md-8' => ['colspan' => 8], 'col-md-1' => ['colspan' => 0],
            'col-12 col-lg-7' => ['colspan' => ['base' => 12, 'lg' => 7]], 'col-12 col-md-6' => ['colspan' => ['md' => 6]], 'col-6 col-md-12 col-lg-3' => ['colspan' => ['lg' => 3, 'md' => 40, 'base' => 6]],
            'col-12' => ['colspan' => ['x" onload="' => 3]],
            'col-md-6 d-none d-md-block' => ['colspan' => 6, 'hide' => ['base']], 'col-md-5 d-md-none d-lg-block' => ['colspan' => 5, 'hide' => ['md']],
            'col-md-4 d-lg-none' => ['colspan' => 4, 'hide' => ['lg']], 'col-md-3 d-none d-lg-block' => ['colspan' => 3, 'hide' => ['md', 'base']],
            'col-md-2 d-none' => ['colspan' => 2, 'hide' => ['base', 'md', 'lg']], 'col-md-11' => ['colspan' => 11, 'hide' => 'lg'],
        ];
        foreach ($cases as $class => $widget) $this->assertSame($class, get_widget_column_class($widget));

        $sections = get_widget_sections([['id' => 'a', 'background' => '"><script>', 'width' => ['x'], 'hide' => ['lg']], ['id' => 'A"'], ['id' => 'a', 'space' => 'lg'], 'x', ['id' => 'b', 'space' => 'lg']]);
        $this->assertSame([
            ['id' => 'a', 'class' => 'builder-section builder-section-width-base builder-section-background-none builder-section-space-base d-lg-none'],
            ['id' => 'b', 'class' => 'builder-section builder-section-width-base builder-section-background-none builder-section-space-lg'],
        ], $sections);
        $this->assertSame(['a', 'b', null, null, ''], [get_widget_section_id([], $sections), get_widget_section_id(['section' => 'b'], $sections),
            get_widget_section_id(['section' => 'c'], $sections), get_widget_section_id(['section' => 'b'], []), get_widget_section_id([], [])]);
    }

    /** 정의의 platforms: 관리 화면의 블록은 web 에서 쓸 수 없다. 틀린 정의도 알린다 */
    public function testBlockPlatformsAndDefinitions(): void
    {
        $components = Resource_checker::readDefinitionFiles(Resource_checker::componentDirs());
        $errors = function (string $flag, array $methods, array $over = []) use ($components): string {
            $config = $this->base();
            unset($config['admin_nav_menu']);
            $config['route_config']['items']['methods'] += $methods;
            $config['route_config']['system'] = ['category' => 'page', 'methods' => []];
            foreach (['menuList', 'menuAuth', 'sysCfg', 'sysCode'] as $name) $config['route_config']['system']['methods'][$name] = ['category' => 'blank', 'widgets' => [['id' => 'x', 'component' => 'block.list', 'settings' => ['resource' => 'items']]]];
            return implode("\n", $this->lines((new Resource_checker(array_replace_recursive($components, $over)))->checkPlatform($config, $flag), 'error'));
        };
        $board = function (string $component, array $settings = []): array {
            return ['log' => ['category' => 'base'], 'board' => ['category' => 'blank', 'widgets' => [['id' => 'x', 'component' => $component, 'settings' => $settings]]]];
        };
        foreach (['menu-list', 'menu-auth', 'system-config', 'system-code', 'log-list', 'excel-import'] as $name) {
            $this->assertStringContainsString("widgets[0].component: component 'block.{$name}' cannot be used on 'web'", $errors('web', $board("block.{$name}")));
            $this->assertStringNotContainsString('cannot be used', $errors('admin', $board("block.{$name}")), $name);
        }
        $this->assertSame('', $errors('web', $board('block.list', ['resource' => 'items'])), 'platforms 가 없으면 모두');

        // widgets 를 적지 않은 화면, 다른 화면을 가리키는 버튼
        $screens = ['logs' => ['category' => 'list', 'type' => 'log'], 'excel' => ['category' => 'excel']];
        $button = $board('block.modal-trigger', ['label' => 'x', 'source' => 'items/logs']);
        foreach (["methods.logs: component 'block.log-list' of this screen", "methods.excel: component 'block.excel-import' of this screen", "'items/logs' is block.log-list, which cannot be used on 'web'"] as $message) {
            $this->assertStringContainsString($message, $errors('web', $screens + $button));
        }
        $this->assertSame('', $errors('admin', $screens + $button));

        foreach ($components as $name => $definition) {
            if (strpos($name, 'block.') === 0 && isset($definition['render'])) $this->assertSame('', get_block_definition_error($definition, 'admin'), $name);
        }
        $list = $board('block.list', ['resource' => 'items']);
        foreach ([
            'needs a kind' => ['kind' => 'lists'], 'needs render.view' => ['render' => ['view' => 'block_x/../../web/page/home']], 'view file of' => ['render' => ['view' => 'block_nothing']],
            'only for kind static' => ['prepare' => 'x'], "cannot be used on 'web'" => ['platforms' => 'web'],
        ] as $message => $over) $this->assertStringContainsString($message, $errors('web', $list, ['block.list' => $over]));
    }

    public function testModalTrigger(): void
    {
        $list = ['id' => 'list001', 'component' => 'block.list', 'settings' => ['resource' => 'items']];
        $trigger = function (array $settings) use ($list): array {
            return [$list, ['id' => 'btn0001', 'component' => 'block.modal-trigger', 'settings' => $settings + ['label' => 'Pick', 'source' => 'items/list']]];
        };
        $this->assertSame([], $this->checkWidgets($trigger(['mode' => 'pick', 'text' => 'name', 'reload' => 'list001', 'params' => ['filter' => ['open_yn' => 'Y']]])));
        $this->assertSame([], $this->checkWidgets($trigger(['source' => 'items/board/list001-side']), 'blank'));
        $this->assertSame([], $this->lines($this->checkWidgets($trigger(['params' => ['filter' => ['item_id' => '{key}']]]), 'view'), 'error'));

        $cases = [
            '모양이 틀린 주소' => [['source' => '../admin/x'], 'does not match'],
            '없는 클래스' => [['source' => 'nothing/list'], "class 'nothing' has no route_config entry"],
            '없는 메서드' => [['source' => 'items/nothing'], "method 'nothing' is not in route_config[items].methods"],
            '없는 블록' => [['source' => 'items/list/nothing'], "'items/list/nothing' has no such block"],
            '고를 수 없는 블록' => [['source' => 'items/list/list-form', 'mode' => 'pick'], 'pick needs a block.list'],
            '다시 그릴 목록' => [['reload' => 'nothing'], "widget 'nothing' is not a block.list"],
            '채울 수 없는 조건' => [['params' => ['filter' => ['item_id' => '{key}']]], "'{key}' cannot be filled"],
            '모르는 참조' => [['params' => ['filter' => ['item_id' => '{record.x}']]], "'{record.x}' cannot be filled"],
            '모르는 동작' => [['mode' => 'choose'], 'is not one of'],
        ];
        foreach ($cases as $name => [$settings, $message]) {
            $this->assertStringContainsString($message, implode("\n", $this->lines($this->checkWidgets($trigger($settings)), 'error')), $name);
        }
        $this->assertStringContainsString('source: required key is missing', implode("\n", $this->lines($this->checkWidgets([['id' => 'x', 'component' => 'block.modal-trigger', 'settings' => ['label' => 'a']]]), 'error')));
    }

    /** 달력·차트: 칸과 집계 방식은 정해진 모양만, 보일 수 없는 칸은 거절 (화면·데이터 API 와 같은 규칙) */
    public function testCalendarAndChart(): void
    {
        $calendar = ['component' => 'block.calendar', 'start' => 'created_dt', 'title_field' => 'name'];
        $chart = ['component' => 'block.chart', 'type' => 'bar', 'group' => 'name'];
        $stat = ['component' => 'block.stat'];
        $check = function (array $settings, string $level = 'error'): string {
            $component = $settings['component'];
            unset($settings['component']);
            return implode("\n", $this->lines($this->checkWidgets([['id' => 'data001', 'component' => $component, 'settings' => $settings + ['resource' => 'items']]]), $level));
        };
        foreach ([
            $calendar, $calendar + ['end' => 'updated_dt', 'color' => 'name', 'colors' => ['a' => 'danger'], 'view' => 'list', 'title' => 'lang:x', 'viewConfig' => 'items'], $calendar + ['color' => 'name', 'colors' => ['info', 'danger']],
            $chart, $chart + ['aggregate' => 'sum', 'field' => 'item_id', 'limit' => 30], ['type' => 'line', 'unit' => 'day', 'period' => 92, 'group' => 'created_dt'] + $chart, ['type' => 'donut', 'limit' => 8] + $chart,
            $stat, $stat + ['aggregate' => 'avg', 'field' => 'item_id', 'icon' => 'ri-article-line'], $stat + ['date' => 'created_dt', 'unit' => 'month', 'period' => 36],
            $stat + ['where' => ['name' => 'a', 'item_id' => [1, '2']]], $chart + ['where' => ['use_yn' => 'Y']],
        ] as $settings) {
            if(isset($settings['viewConfig'])) unset($settings['viewConfig']);
            $this->assertSame(['', ''], [$check($settings), $check($settings, 'warning')], json_encode($settings));
        }

        $cases = [
            [['component' => 'block.calendar'], ['start: required key is missing', 'title_field: required key is missing']],
            [['start' => 'NOW()'] + $calendar, ['settings.start']],
            [['title_field' => 'password'] + $calendar, ["title_field: field 'password' cannot be shown"]],
            [['title_field' => 'user.name'] + $calendar, ['settings.title_field']],
            [$calendar + ['colors' => ['a' => 'red" onclick="x']], ['settings.colors.a']],
            [$calendar + ['api' => 'items/list'], ['settings.api: must be one API name']],
            [['component' => 'block.chart'], ['type: required key is missing', 'group: required key is missing']],
            [['type' => 'pie'] + $chart, ["'pie' is not one of"]],
            [$chart + ['aggregate' => 'max'], ["'max' is not one of"]],
            [$chart + ['aggregate' => 'sum'], ['settings.field: required for sum']],
            [$chart + ['field' => 'item_id'], ['count does not use a field']],
            [$chart + ['aggregate' => 'sum', 'field' => 'item_id) FROM x --'], ['settings.field']],
            [['group' => 'user_api_key'] + $chart, ["'user_api_key' cannot be shown"]],
            [['type' => 'line'] + $chart, ['line needs a date unit']],
            [['type' => 'donut', 'unit' => 'day'] + $chart, ['settings.unit: donut']],
            [['type' => 'donut', 'aggregate' => 'avg', 'field' => 'item_id'] + $chart, ['settings.aggregate: averages']],
            [['type' => 'donut', 'limit' => 9] + $chart, ['must be 1..8']],
            [$chart + ['unit' => 'month', 'period' => 37], ['must be 1..36']],
            [$chart + ['unit' => 'day', 'limit' => 5], ['only without unit']],
            [$chart + ['where' => ['1' => '1']], ['settings.where.1']],
            [$chart + ['where' => "open_yn = 'Y'"], ['settings.where: expected object']],
            [$calendar + ['where' => ['open_yn' => 'Y']], ['settings.where: unknown key']],
            [$stat + ['aggregate' => 'sum'], ['settings.field: required for sum']],
            [$stat + ['field' => 'item_id'], ['count does not use a field']],
            [$stat + ['aggregate' => 'sum', 'field' => 'password'], ["'password' cannot be shown"]],
            [$stat + ['unit' => 'day'], ['settings.date: required with unit']],
            [$stat + ['date' => 'created_dt'], ['settings.date: only with unit']],
            [$stat + ['period' => 7], ['settings.period: only with unit']],
            [$stat + ['date' => 'created_dt', 'unit' => 'day', 'period' => 93], ['settings.period']],
            [$stat + ['icon' => 'ri-x" onclick="y'], ['settings.icon']],
            [$stat + ['where' => ['item_id >' => 1]], ['settings.where.item_id >']],
            [$stat + ['where' => ['item_id' => []]], ['settings.where.item_id: must be {column']],
            [$stat + ['where' => ['item_id' => ['a' => ['b']]]], ['settings.where.item_id']],
            [$stat + ['where' => ['Password' => 'x']], ["settings.where.Password: 'Password' looks like personal or secret data"]],
            [$stat + ['where' => ['user_phone' => '010']], ["settings.where.user_phone: 'user_phone' looks like personal or secret data"]],
        ];
        foreach ($cases as [$settings, $messages]) {
            $errors = $check($settings);
            foreach ($messages as $message) $this->assertStringContainsString($message, $errors, json_encode($settings));
        }
        // 같은 문제를 두 번 알리지 않는다
        $this->assertSame(1, substr_count($check(['component' => 'block.chart']), 'settings.type'));
        $this->assertStringContainsString("field 'nothing' is not in the form, list or view config", $check(['group' => 'nothing'] + $chart, 'warning'));
        $this->assertStringContainsString("field 'nothing' is not in the form, list or view config", $check($stat + ['date' => 'nothing', 'unit' => 'day'], 'warning'));

        $this->assertStringContainsString("where.nothing: field 'nothing' is not in the form, list or view config", $check($stat + ['where' => ['nothing' => 1]], 'warning'));

        // 달력에 딸린 상세의 이름, 그것을 가리키는 주소
        $items = ['id' => 'cal0001', 'component' => 'block.calendar', 'settings' => ['resource' => 'items', 'start' => 'created_dt', 'title_field' => 'name']];
        $open = function (string $id): array { return ['id' => 'btn0001', 'component' => 'block.modal-trigger', 'settings' => ['label' => 'a', 'source' => "items/board/$id"]]; };
        $this->assertSame([], $this->checkWidgets([$items, $open('cal0001-modal')], 'blank', ['view' => ['category' => 'view', 'type' => 'page', 'subtype' => 'base']]));
        $this->assertStringContainsString('has no such block', implode("\n", $this->lines($this->checkWidgets([$items, $open('cal0001-side')]), 'error')));
        $this->assertStringContainsString("is taken by the modal block of calendar 'cal0001'", implode("\n", $this->lines($this->checkWidgets([$items, ['id' => 'cal0001-modal'] + $items]), 'error')));

        $definition = include APPPATH.'config/extra/builder/components/block.calendar.php';
        $this->assertSame(WIDGET_CALENDAR_COLORS, $definition['definitions']['calendar_color']['enum']);
    }

    /** 로그 목록은 로그 메서드만 가리키고, 읽을 곳을 설정으로 적을 수 없다 */
    public function testLogList(): void
    {
        $check = function (array $settings, array $more = [], array $properties = []): string {
            $route = $this->base()['route_config'];
            $route['items']['methods']['access'] = ['category' => 'list', 'type' => 'log', 'subtype' => 'access', 'properties' => $properties];
            $route['items']['methods']['board'] = ['category' => 'blank', 'widgets' => array_merge([['id' => 'log0001', 'component' => 'block.log-list', 'settings' => $settings + ['resource' => 'items', 'method' => 'access']]], $more)];
            return implode("\n", $this->lines($this->check(['route_config' => $route]), 'error'));
        };
        $settings = ['title' => 'Log', 'display' => 'timeline', 'badge' => 'type', 'details' => ['class', 'method'], 'limit' => 25, 'interval' => 5000, 'filterConfig' => 'items'];
        $this->assertSame('', $check($settings));
        $this->assertSame('', $check([], [], array_diff_key($settings, ['title' => 1])));

        $cases = [
            '로그가 아닌 메서드' => [['method' => 'list'], 'needs a list method of type log'],
            '없는 메서드' => [['method' => 'nothing'], "method 'nothing' is not in methods"],
            'API 주소' => [['api' => 'users'], 'settings.api: unknown key'],
            '파일' => [['log_path' => '/etc/'], 'settings.log_path: unknown key'],
            '모르는 모양' => [['display' => 'table'], 'is not one of'],
            '필드 이름이 아님' => [['details' => ['<b>']], "structure value '<b>' does not match"],
            '쪽 크기' => [['limit' => 30], 'limit: value 30 is not one of'],
            '너무 잦은 갱신' => [['interval' => 10], 'out of range'],
        ];
        foreach ($cases as $name => [$wrong, $message]) $this->assertStringContainsString($message, $check($wrong), $name);
        $this->assertStringContainsString('is not one of', $check([], [], ['display' => 'table']), '메서드 설정도 같은 schema');
        $this->assertStringContainsString("is taken by the filter block of list 'log0001'", $check([], [['id' => 'log0001-filter', 'component' => 'block.list', 'settings' => ['resource' => 'items']]]));

        $trigger = function (string $source): array {
            return [['id' => 'btn0001', 'component' => 'block.modal-trigger', 'settings' => ['label' => 'Log', 'source' => $source]]];
        };
        $this->assertSame('', $check([], $trigger('items/access')));
        $this->assertStringContainsString('has no such block', $check([], $trigger('items/access/list-table')));
        // 로그 화면이 없는 리소스
        $this->assertStringContainsString('needs a list method of type log', implode("\n", $this->lines($this->checkWidgets([['id' => 'x', 'component' => 'block.log-list', 'settings' => ['resource' => 'items']]]), 'error')));
    }

    /** 전용 관리 화면의 블록: 리소스를 적지 않고, 그 화면이 route_config 에 있어야 하고, 딸린 블록의 id 를 피한다 (빌더-168) */
    public function testScreenBlocks(): void
    {
        $check = function (array $widgets, bool $hasScreens = true): string {
            $route = $this->base()['route_config'];
            $route['items']['methods']['board'] = ['category' => 'blank', 'widgets' => $widgets];
            if($hasScreens) $route['system'] = ['methods' => ['menuList' => ['category' => 'form', 'type' => 'menu', 'subtype' => 'menu_list'], 'menuAuth' => ['category' => 'list', 'type' => 'table', 'subtype' => 'datatable'],
                'sysCfg' => ['category' => 'form', 'type' => 'base', 'subtype' => 'side'], 'sysCode' => ['category' => 'list', 'type' => 'table', 'subtype' => 'datatable']]];
            return implode("\n", $this->lines($this->check(['route_config' => $route]), 'error'));
        };
        $menu = ['id' => 'm1', 'component' => 'block.menu-list'];
        $auth = ['id' => 'a1', 'component' => 'block.menu-auth', 'settings' => ['title' => 'Auth', 'buttons' => ['resetDB' => false]]];
        $this->assertSame('', $check([$menu, $auth]));

        $this->assertStringContainsString("widgets[0].component", $check([$menu], false));
        $this->assertStringContainsString("class 'system' has no route_config entry", $check([$auth], false));
        $this->assertStringContainsString('settings.resource: unknown key', $check([$menu + ['settings' => ['resource' => 'items']]]));
        $this->assertStringContainsString('settings.method: unknown key', $check([array_merge($auth, ['settings' => ['method' => 'list']])]));
        $list = ['component' => 'block.list', 'settings' => ['resource' => 'items']];
        $this->assertStringContainsString("is taken by the form block of block.menu-list 'm1'", $check([$menu, $list + ['id' => 'm1-form']]));
        $this->assertStringContainsString("is taken by the filter block of block.menu-auth 'a1'", $check([$auth, $list + ['id' => 'a1-filter']]));

        // 시스템 설정·코드 (빌더-170)
        foreach (['system-config' => ['form', 'big'], 'system-code' => ['list', 'side', 'big']] as $name => $children) {
            $block = ['id' => 's1', 'component' => "block.{$name}"];
            $this->assertSame('', $check([$block + ['settings' => ['title' => 'System']]]), $name);
            $this->assertStringContainsString("class 'system' has no route_config entry", $check([$block], false), $name);
            foreach (['resource' => 'items', 'method' => 'list', 'api' => 'items', 'buttons' => false] as $key => $value) {
                $this->assertStringContainsString("settings.{$key}: unknown key", $check([$block + ['settings' => [$key => $value]]]), $name);
            }
            foreach ($children as $role) {
                $this->assertStringContainsString("is taken by the {$role} block of block.{$name} 's1'", $check([$block, $list + ['id' => "s1-{$role}"]]));
            }
        }

        $trigger = function (array $settings) use ($check): string {
            return $check([['id' => 'b1', 'component' => 'block.modal-trigger', 'settings' => $settings + ['label' => 'Open']]]);
        };
        $this->assertSame('', $trigger(['source' => 'system/menuAuth']));
        $this->assertStringContainsString('pick needs a block.list', $trigger(['source' => 'system/menuAuth', 'mode' => 'pick']));
        $this->assertStringContainsString('has no such block', $trigger(['source' => 'system/menuList/menu-list-form']));
    }

    /** 댓글(block.comments)과 상세에 딸린 댓글 (빌더-172) */
    public function testComments(): void
    {
        $check = function (array $widgets, string $category = 'blank', array $more = []): string {
            $route = $this->base()['route_config'];
            $route['posts'] = ['methods' => ['view' => ['category' => 'view', 'type' => 'base', 'subtype' => 'article', 'properties' => ['isComments' => true, 'readApi' => 'articleRead']]]];
            $route['items']['methods']['board'] = ['category' => $category, 'widgets' => $widgets] + $more;
            $form = [['field' => 'article_id', 'type' => 'hidden', 'subtype' => 'identifier']];
            return implode("\n", $this->lines($this->check(['route_config' => $route, 'form_posts_config' => $form]), 'error'));
        };
        $block = function (array $settings, string $component = 'block.comments', string $id = 'cmt0001'): array {
            return ['id' => $id, 'component' => $component, 'settings' => $settings];
        };
        $post = ['resource' => 'posts', 'key' => 3];
        $this->assertSame('', $check([$block($post + ['title' => 'Talk']), $block($post + ['isComments' => true, 'readApi' => 'articleRead'], 'block.view', 'view001')]));
        $this->assertSame('', $check([$block(['commentApi' => 'itemComments'])], 'view'));

        $cases = [
            '레코드 없음' => [$block(['resource' => 'posts']), 'settings.key: required - this screen has no record for block.comments'],
            '모르는 키' => [$block($post + ['readApi' => 'x']), 'settings.readApi: unknown key'],
            '주소' => [$block($post + ['commentApi' => '../users']), "structure value '../users' does not match"],
            '열람 기록 주소' => [$block($post + ['readApi' => 'http://x'], 'block.view'), 'does not match'],
            '게시글이 아닌 리소스' => [$block(['resource' => 'items', 'key' => 3]), "settings.commentApi: required - comments of 'items'"],
            '게시글 댓글 API' => [$block(['resource' => 'items', 'key' => 3, 'commentApi' => 'Comments']), 'settings.commentApi: required'],
            '상세의 댓글' => [$block(['resource' => 'items', 'key' => 3, 'isComments' => true], 'block.view'), 'settings.commentApi: required'],
        ];
        foreach ($cases as $name => [$widget, $message]) $this->assertStringContainsString($message, $check([$widget]), $name);
        $this->assertStringContainsString("is taken by the comments block of view 'view001'", $check([$block($post, 'block.view', 'view001'), $block($post, 'block.comments', 'view001-comments')]));
        // 메서드 설정에 적은 댓글도 같다
        $this->assertStringContainsString('board.properties.commentApi: required', $check([], 'view', ['properties' => ['isComments' => true]]));
        $this->assertSame('', $check([], 'view', ['properties' => ['isComments' => true, 'commentApi' => 'itemComments']]));
    }

    /** 엑셀 가져오기(block.excel-import): 엑셀 화면이 있는 리소스만, 받을 필드와 어긋나는 헤더 설정은 적을 수 없다 (빌더-173) */
    public function testExcelImport(): void
    {
        $check = function (array $widgets): string {
            $route = $this->base()['route_config'];
            $route['posts'] = ['methods' => ['list' => ['category' => 'list'], 'excel' => ['category' => 'excel']]];
            $route['items']['methods']['board'] = ['category' => 'blank', 'widgets' => $widgets];
            return implode("\n", $this->lines($this->check(['route_config' => $route]), 'error'));
        };
        $block = function (array $settings): array {
            return [['id' => 'xls0001', 'component' => 'block.excel-import', 'settings' => $settings]];
        };
        $this->assertSame('', $check($block(['resource' => 'posts', 'method' => 'excel', 'title' => 'Import', 'api' => 'posts'])));

        $cases = [
            '엑셀 화면이 없는 리소스' => [['resource' => 'items'], 'needs an excel method in'],
            '엑셀이 아닌 메서드' => [['resource' => 'posts', 'method' => 'list'], 'needs an excel method in'],
            '없는 메서드' => [['resource' => 'posts', 'method' => 'nothing'], "method 'nothing' is not in methods"],
            '리소스 없음' => [[], 'settings.resource: required on a blank screen'],
            '헤더 설정' => [['resource' => 'posts', 'config' => 'items'], 'settings.config: unknown key'],
            '주소' => [['resource' => 'posts', 'api' => '../users'], "structure value '../users' does not match"],
        ];
        foreach ($cases as $name => [$settings, $message]) $this->assertStringContainsString($message, $check($block($settings)), $name);

        $trigger = function (string $source): array {
            return [['id' => 'btn0001', 'component' => 'block.modal-trigger', 'settings' => ['label' => 'Import', 'source' => $source]]];
        };
        $this->assertSame('', $check($trigger('posts/excel')));
        $this->assertStringContainsString('has no such block', $check($trigger('posts/excel/list-table')));
    }

    /** 레코드 고르기 칸의 picker 는 그 칸에서만 받고, 있는 목록을 가리킨다 */
    public function testRecordPicker(): void
    {
        $check = function (array $item): string {
            return implode("\n", $this->lines($this->check(['form_items_config' => [$item + ['field' => 'name', 'type' => 'text', 'subtype' => 'record-picker']]]), 'error'));
        };
        $picker = ['source' => 'items/list', 'model' => 'Model_Item', 'text' => 'name', 'where' => ['use_yn' => 'Y']];
        $this->assertSame('', $check(['picker' => $picker]));
        $this->assertStringContainsString('picker: required key is missing', $check([]));
        $this->assertStringContainsString('picker.model: required key is missing', $check(['picker' => ['source' => 'items/list']]));
        $this->assertStringContainsString("method 'nothing' is not in", $check(['picker' => ['source' => 'items/nothing'] + $picker]));
        $this->assertStringContainsString('pick needs a block.list', $check(['picker' => ['source' => 'items/list/list-form'] + $picker]));
        $this->assertStringContainsString('not supported in a group', $check(['picker' => $picker, 'group' => 'g1']));
        $this->assertStringContainsString('picker: unknown key', $check(['picker' => $picker, 'subtype' => 'base']));
    }

    /** 검사기가 화면보다 느슨하지 않다 (v4.0 감사) */
    public function testCheckerFollowsTheScreenRules(): void
    {
        $errors = function (array $methods, array $properties = []): string {
            $route = $this->base()['route_config'];
            $route['items']['properties'] += $properties;
            $route['items']['methods'] = $methods + $route['items']['methods'];
            return implode("\n", $this->lines($this->check(['route_config' => $route]), 'error'));
        };
        $board = function (string $source, array $settings = []): array {
            return ['board' => ['category' => 'blank', 'widgets' => [
                ['id' => 'list001', 'component' => 'block.list', 'settings' => ['resource' => 'items'] + $settings],
                ['id' => 'btn0001', 'component' => 'block.modal-trigger', 'settings' => ['label' => 'Open', 'source' => $source]],
            ]]];
        };
        $plain = ['list' => ['category' => 'list', 'type' => 'table', 'subtype' => 'datatable']];
        $view = ['view' => ['category' => 'view', 'type' => 'page', 'subtype' => 'base']];

        // 딸린 폼·상세가 없는 목록
        foreach (['items/list/list-form', 'items/list/list-view', 'items/board/list001-side', 'items/board/list001-modal'] as $source) {
            $this->assertStringContainsString("'{$source}' has no such block", $errors($plain + $board($source)), $source);
        }
        $this->assertSame('', $errors($board('items/list/list-form')));
        $this->assertSame('', $errors($plain + $board('items/board/list001-side', ['formExist' => true])));
        $this->assertStringContainsString('has no such block', $errors($board('items/board/list001-side', ['formExist' => false])));
        $this->assertSame('', $errors($plain + $view + $board('items/list/list-view')));
        $this->assertStringContainsString('has no such block', $errors($plain + $view + $board('items/list/list-view'), ['allows' => ['list', 'board']]));

        // 목록이 여럿이면 화면처럼 기준 메서드(list)가 먼저다
        $archive = function (bool $form): array { return ['archive' => ['category' => 'list', 'type' => 'table', 'subtype' => 'datatable', 'properties' => ['formExist' => $form]]]; };
        $this->assertSame('', $errors($archive(false) + $board('items/board/list001-side')));
        $this->assertStringContainsString('has no such block', $errors($archive(true) + $plain + $board('items/board/list001-side')));

        // 레코드를 연 화면은 상세와 수정 폼뿐이다
        $block = [['id' => 'x', 'component' => 'block.view']];
        $form = ['category' => 'form', 'type' => 'base', 'widgets' => $block];
        foreach ([['add' => $form], ['write' => $form], ['write' => ['mode' => 'create'] + $form], ['write' => ['category' => 'base', 'widgets' => $block]]] as $methods) {
            $this->assertStringContainsString('settings.key: required', $errors($methods), json_encode($methods));
        }
        foreach ([['edit' => $form], ['write' => ['mode' => 'update'] + $form]] as $methods) $this->assertStringNotContainsString('settings.key', $errors($methods), json_encode($methods));

        // 끝의 줄바꿈
        $this->assertStringContainsString('does not match', $errors(['board' => ['category' => 'blank', 'widgets' => [['id' => "list001\n", 'component' => 'block.list', 'settings' => ['resource' => 'items']]]]]));
    }

    public function testPositionIdsAvoidWrittenIds(): void
    {
        $widgets = Resource_loader::fillWidgetIds([['component' => 'block.list'], ['id' => 'list-1', 'component' => 'block.list'], ['component' => 'block.list']]);
        $this->assertSame(['list-1-x', 'list-1', 'list-3'], array_column($widgets, 'id'));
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

    /** 블록 정의의 controls(편집기의 입력): 없는 prop, 견본 값 (빌더-223, v6-visual-builder.md 3-7) */
    public function testControls(): void
    {
        $components = Resource_checker::readDefinitionFiles(Resource_checker::componentDirs());
        $check = function (string $component, ?callable $edit = null) use ($components): array {
            if ($edit) $edit($components[$component]['controls']);
            // JSON 으로 옮겨도 같은 결과여야 한다
            $issues = (new Resource_checker(json_decode(json_encode($components), true)))->checkPlatform([], 'web');
            $this->assertSame($issues, (new Resource_checker($components))->checkPlatform([], 'web'));
            return $issues;
        };
        $this->assertSame([], $check('block.image'));
        foreach (['block.text', 'block.image', 'block.button', 'block.repeat'] as $name) $this->assertArrayHasKey('controls', $components[$name]);

        $cases = [
            "controls.groups.style[1]: 'color' is not a prop of block.image" => function (&$c) { $c['groups']['style'][] = 'color'; },
            "controls.groups.advanced[2]: 'src' is written twice" => function (&$c) { $c['groups']['advanced'][] = 'src'; },
            'controls.groups.extra: unknown key' => function (&$c) { $c['groups']['extra'] = ['src']; },
            'controls.groups: required key is missing' => function (&$c) { unset($c['groups']); },
            "controls.show_if.new_tab: 'url' is not a prop" => function (&$c) { $c['show_if'] = ['new_tab' => 'url']; },
            "controls.show_if.color: 'color' is not a prop" => function (&$c) { $c['show_if'] = ['color' => 'link']; },
            "controls.show_if.link: 'new_tab' has its own show_if" => function (&$c) { $c['show_if']['link'] = 'new_tab'; },
            "controls.show_if.link: 'link' has its own show_if" => function (&$c) { $c['show_if'] = ['link' => 'link']; },
            "controls.inputs.color: 'color' is not a prop" => function (&$c) { $c['inputs'] = ['color' => 'textarea']; },
            'controls.inputs.alt: value ' => function (&$c) { $c['inputs'] = ['alt' => 'script']; },
            'controls.inputs.width: textarea is only for text' => function (&$c) { $c['inputs'] = ['width' => 'textarea']; },
            'controls.inputs.ratio: rich_text is only for text' => function (&$c) { $c['inputs'] = ['ratio' => 'rich_text']; },
            'controls.sample.src: required key is missing' => function (&$c) { unset($c['sample']); },
            'controls.sample.color: unknown key' => function (&$c) { $c['sample']['color'] = 'red'; },
            "controls.sample.src: 'javascript:x' is not allowed" => function (&$c) { $c['sample']['src'] = 'javascript:x'; },
            'controls.sample.alt: an image with link needs a text' => function (&$c) { $c['sample'] = ['link' => '/about', 'alt' => ''] + $c['sample']; },
            'controls.labels: unknown key' => function (&$c) { $c['labels'] = ['src' => '이미지']; },
            'controls: expected object' => function (&$c) { $c = 'src'; },
        ];
        foreach ($cases as $message => $edit) {
            $this->assertStringContainsString("components/block.image {$message}", implode("\n", $this->lines($check('block.image', $edit), 'error')), $message);
        }
        $this->assertIssue($check('block.repeat', function (&$c) { $c['sample'] = ['columns' => 3]; }), 'error', 'controls.sample.items: required key is missing');

        // 목록 항목 안의 칸
        $cases = [
            "controls.items.items.show_if.alt: 'photo' is not a prop of an item of items" => function (&$c) { $c['items']['items']['show_if']['alt'] = 'photo'; },
            "controls.items.items.inputs.body: 'body' is not a prop of an item of items" => function (&$c) { $c['items']['items']['inputs']['body'] = 'textarea'; },
            'controls.items.items.inputs.new_tab: textarea is only for text' => function (&$c) { $c['items']['items']['inputs']['new_tab'] = 'textarea'; },
            // 항목 안의 HTML 은 저장할 때 정화하지 않는다
            'controls.items.items.inputs.text: value ' => function (&$c) { $c['items']['items']['inputs']['text'] = 'rich_text'; },
            "controls.items.bind: 'bind' is not a list" => function (&$c) { $c['items']['bind'] = []; },
        ];
        foreach ($cases as $message => $edit) {
            $this->assertStringContainsString("components/block.repeat {$message}", implode("\n", $this->lines($check('block.repeat', $edit), 'error')), $message);
        }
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

    /** 공개 데이터(public): 개인 정보 칸·없는 모델·보이지 않는 칸의 검색과 정렬은 error, 조건이 없으면 warning (빌더-197) */
    public function testPublicSection(): void
    {
        $valid = ['model' => 'Model_Article', 'where' => ['open_yn' => 'Y'], 'fields' => ['article_id', 'subject'], 'sort' => ['article_id' => 'desc', 'title' => ['subject' => 'asc']], 'search' => ['subject'], 'limit' => 20];
        $check = function (array $over, string $flag = 'web') use ($valid): array {
            return (new Resource_checker(null, null, $flag))->checkPlatform(['public_items_config' => array_merge($valid, $over)], $flag);
        };
        $this->assertSame([], $check([]));

        $cases = [
            'fields[1]' => ['fields' => ['article_id', 'user_tel'], 'sort' => [], 'search' => []],
            'fields[0]' => ['fields' => ['*'], 'sort' => [], 'search' => []],
            'model' => ['model' => 'Model_Nothing'],
            'search[0]' => ['search' => ['content']],
            'sort.view_count' => ['sort' => ['view_count' => 'desc']],
            'sort.article_id' => ['sort' => ['article_id' => 'up']],
            'where.open_yn' => ['where' => ['open_yn' => false]],
            'limit' => ['limit' => 1000],
            'join' => ['join' => []],
        ];
        foreach ($cases as $path => $over) {
            $issues = $check($over);
            $this->assertCount(1, $issues, $path.json_encode($issues));
            $this->assertSame(['error', $path], [$issues[0]['level'], $issues[0]['path']]);
        }
        foreach ([[], ['del_yn' => 'N']] as $where) {
            $issues = $check(['where' => $where]);
            $this->assertSame([['warning', 'where']], array_map(function ($issue) { return [$issue['level'], $issue['path']]; }, $issues));
        }
        $this->assertStringContainsString("not read on 'admin'", $this->lines($check([], 'admin'), 'error')[0]);

        // 공개할 모델도 목록에 있는 것뿐이다 (빌더-270)
        $this->assertSame([], $check(['access' => ['model' => 'Model_Board', 'key' => 'board_id', 'column' => 'read_access'], 'files' => ['model' => 'Model_Article_Attachment', 'key' => 'article_id']]));
        foreach (['model' => ['model' => 'Model_User'], 'access.model' => ['access' => ['model' => 'Model_User', 'key' => 'user_id', 'column' => 'id']], 'files.model' => ['files' => ['model' => 'Model_Order', 'key' => 'order_id']]] as $path => $over) {
            $this->assertUnlisted($check($over), $path, $path);
        }

        $checker = new Resource_checker(null, null, 'web');
        $this->assertSame('methods.list.public', $checker->checkMergedFile('items', ['methods' => ['list' => ['public' => $valid]]])[0]['path']);
    }
}
