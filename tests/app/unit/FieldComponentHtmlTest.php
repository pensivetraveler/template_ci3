<?php
use PHPUnit\Framework\TestCase;

// html_escape 가 config_item('charset') 으로 설정 파일을 읽는다 (단위 시험 bootstrap 에는 ENVIRONMENT 가 없다)
defined('ENVIRONMENT') or define('ENVIRONMENT', 'testing');
defined('VIEWPATH') or define('VIEWPATH', APPPATH.'views/');
defined('BUILDER_FLAGNAME') or define('BUILDER_FLAGNAME', 'builder');
require_once APPPATH.'helpers/MY_form_helper.php';
require_once BASEPATH.'helpers/form_helper.php';
require_once BASEPATH.'helpers/language_helper.php';
require_once APPPATH.'helpers/builder/builder_base_helper.php';
require_once APPPATH.'helpers/MY_html_helper.php';
require_once APPPATH.'helpers/builder/builder_web_helper.php';
require_once APPPATH.'helpers/builder/builder_form_helper.php';

/**
 * 칸 컴포넌트(빌더-122, componentization-review.md 7-1 1단계): 꾸밈 칸을 get_admin_form_attributes 의 switch 에서
 * config/extra/builder/components/*.php 로 옮긴 전후로 칸 HTML 이 같은지 본다.
 * 고정 파일 tests/app/fixtures/field_html.json 은 옮기기 전 코드(v4 6f234fe)로 만들었다.
 * 칸 출력을 일부러 바꿀 때만 FIELD_HTML_WRITE=1 로 다시 만든다(바뀐 줄은 git diff 로 확인).
 */
class FieldComponentHtmlTest extends TestCase
{
    const FIXTURE = __DIR__.'/../fixtures/field_html.json';
    const UNIT_FIXTURE = __DIR__.'/../fixtures/field_unit_html.json';

    public static function setUpBeforeClass(): void
    {
        FieldHtmlFakeCi::$ci = new FieldHtmlFakeCi();
    }

    /** type => subtypes (form.md 4-2 매트릭스 + get_admin_form_attributes 의 case) */
    private static function pairs(): array
    {
        return [
            'text' => ['base', 'readonly', 'identifier', 'cleave-bizno', 'cleave-version', 'zipcode', 'record-picker'],
            'hidden' => ['base'],
            'password' => ['base'],
            'email' => ['base'],
            'number' => ['base', 'readonly', 'unit'],
            'tel' => ['base', 'cleave-hp', 'cleave-fulldate'],
            'date' => ['base', 'flatpickr', 'cleave-year', 'cleave-month', 'cleave-date'],
            'time' => ['flatpickr', 'cleave-time', 'cleave-hour', 'cleave-minute'],
            'year_month' => ['flatpickr'],
            'color' => ['base', 'coloris'],
            'select' => ['base', 'selectpicker', 'select2', 'select2-repeater'],
            'textarea' => ['base', 'autosize', 'quill'],
            'checkbox' => ['base', 'single', 'onoff'],
            'radio' => ['base', 'single'],
            'file' => ['base', 'single', 'thumbnail', 'multiple', 'readonly', 'dropzone-full', 'dropzone'],
            'custom' => ['tag-base', 'domain_register', 'ip_register', 'dropzone', 'unique', 'quill'],
        ];
    }

    private static function cases(): array
    {
        $cases = [];
        foreach (self::pairs() as $type => $subtypes) {
            foreach ($subtypes as $subtype) {
                foreach (['side', 'page', 'common'] as $formType) {
                    $cases["$type.$subtype/$formType/plain"] = [$formType, ['type' => $type, 'subtype' => $subtype]];
                    $cases["$type.$subtype/$formType/full"] = [$formType, [
                        'field' => 'email', 'type' => $type, 'subtype' => $subtype, 'label' => 'lang:sample.email',
                        'rules' => 'trim|required|min_length[2]|max_length[10]|min[1]|max[9]', 'default' => 'a"b',
                        'attributes' => ['placeholder' => 'email', 'class' => 'extra-class', 'data-x' => '<y>'],
                        'form_attributes' => ['with_btn' => true, 'btn_type' => 'dup_check', 'unit' => 'kg'],
                        'options' => ['1' => 'One', '2' => '<Two>'],
                    ]];
                    if ($type === 'select') {
                        $cases["$type.$subtype/$formType/repeater"] = [$formType, [
                            'type' => $type, 'subtype' => $subtype, 'group' => 'g1',
                            'group_attributes' => ['group_repeater' => true], 'options' => ['a' => 'A'],
                        ]];
                    }
                }
            }
        }
        return $cases;
    }

    /** 칸 설정 → get_admin_form_attributes() 를 거친 항목 */
    private static function prepare(string $formType, array $override): array
    {
        $config = [];
        include APPPATH.'config/extra/builder/builder_form_config.php';
        $item = array_merge($config['builder_form_base'], ['field' => 'sample_field'], $override);
        $item['form_attributes'] = array_merge($config['builder_form_base_form_attributes'], $item['form_attributes']);
        $item['group_attributes'] = array_merge($config['builder_form_base_group_attributes'], $item['group_attributes']);
        if (!isset($item['options'])) $item['options'] = ['1' => 'One'];
        if ($item['subtype'] === 'unit') $item['form_attributes'] += ['unit' => 'kg'];
        $item['id'] = ['side' => 'list-form', 'page' => 'edit-form', 'common' => 'common-form'][$formType].'-'.$item['field'];
        $item['name'] = $item['field'];
        $item['view'] = $item['subtype'];

        $ci = FieldHtmlFakeCi::$ci;
        $ci->assets = [];
        return get_admin_form_attributes($item, $formType);
    }

    private static function render(string $formType, array $override): array
    {
        $ci = FieldHtmlFakeCi::$ci;
        $item = self::prepare($formType, $override);
        if ($formType === 'side') $html = get_side_form_input_by_type($item, $formType);
        elseif ($formType === 'page') $html = get_page_form_input_by_type($item, $formType);
        else $html = get_form_input_by_type($item, $formType);

        // attributes 는 html 에 그대로 나오므로 따로 적지 않는다 (onoff 뷰처럼 일부만 쓰는 곳은 options·type 이 남는 값)
        return ['type' => $item['type'], 'options' => $item['options'],
            'assets' => $ci->assets, 'html' => $html];
    }

    /** 자기 마크업 칸의 단위 전체(라벨·감싼 div 포함): [폼 위치, 뷰 종류(custom·file), type, subtype] */
    private static function units(): array
    {
        return [
            ['base', 'custom', 'custom', 'quill'], ['grid', 'custom', 'custom', 'quill'],
            ['base', 'custom', 'custom', 'dropzone-single'], ['grid', 'custom', 'custom', 'dropzone-single'],
            ['base', 'custom', 'custom', 'dropzone-full'],
            ['side', 'file', 'file', 'dropzone'],
            ['side', 'custom', 'custom', 'tag-base'],
        ];
    }

    /**
     * 자기 마크업 칸(빌더-138, 3단계)을 뷰 조각 하나로 모은 전후로 단위 HTML 이 같은지 본다 (줄바꿈·들여쓰기만 다름).
     * 고정 파일 field_unit_html.json 은 옮기기 전 코드(v4 d6fb713)의 form_{위치}_{종류}_{subtype}.php 로 만들었다.
     */
    public function testFieldUnitHtmlUnchangedByFragments(): void
    {
        $actual = [];
        foreach (self::units() as [$position, $kind, $type, $subtype]) {
            foreach (['plain' => [], 'full' => [
                'field' => 'email', 'label' => 'lang:sample.email', 'rules' => 'trim|required', 'default' => 'a"<b>',
                'colspan' => 4, 'form_text' => 'help', 'attributes' => ['accept' => 'image/png', 'max' => 3, 'max_size' => 5, 'data-x' => '<y>'],
                'form_attributes' => ['with_list' => true],
            ]] as $case => $override) {
                $item = self::prepare($position === 'side' ? 'side' : 'page', $override + ['type' => $type, 'subtype' => $subtype, 'colspan' => 6]);
                ob_start();
                builder_field_view('admin', $position, $kind, $item);
                $actual["$type.$subtype/$position/$case"] = trim(preg_replace(['/\s+/', '/> </'], [' ', '><'], ob_get_clean()));
            }
        }
        if (getenv('FIELD_HTML_WRITE')) {
            file_put_contents(self::UNIT_FIXTURE, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
            $this->markTestSkipped('고정 파일을 새로 썼다: '.self::UNIT_FIXTURE);
        }
        $this->assertSame(json_decode(file_get_contents(self::UNIT_FIXTURE), true), $actual);
    }

    /** 찾는 순서: 플랫폼 layout 뷰(파생 프로젝트의 위치별 덮어쓰기) > 플랫폼 뷰 조각 > 템플릿 뷰 조각 */
    public function testPlatformViewsOverrideFragments(): void
    {
        $platform = 'ztest_platform';
        $dir = VIEWPATH.$platform;
        $item = self::prepare('page', ['type' => 'custom', 'subtype' => 'quill', 'colspan' => 6]);
        $draw = function () use ($platform, $item) {
            ob_start();
            builder_field_view($platform, 'grid', 'custom', $item);
            return trim(ob_get_clean());
        };
        try {
            $this->assertStringContainsString('textarea-quill', $draw());
            @mkdir("$dir/fields", 0777, true);
            file_put_contents("$dir/fields/quill.php", 'fragment <?=$item[\'field\']?> <?=$fieldPosition?>');
            $this->assertSame('fragment sample_field grid', $draw());
            @mkdir("$dir/layout");
            file_put_contents("$dir/layout/form_grid_custom_quill.php", 'layout <?=$item[\'field\']?>');
            $this->assertSame('layout sample_field', $draw());
        } finally {
            foreach (['fields/quill.php', 'layout/form_grid_custom_quill.php'] as $file) @unlink("$dir/$file");
            foreach (["$dir/fields", "$dir/layout", $dir] as $path) @rmdir($path);
        }
    }

    public function testFieldHtmlUnchangedByComponents(): void
    {
        $actual = [];
        foreach (self::cases() as $name => $case) $actual[$name] = self::render($case[0], $case[1]);

        if (getenv('FIELD_HTML_WRITE')) {
            file_put_contents(self::FIXTURE, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
            $this->markTestSkipped('고정 파일을 새로 썼다: '.self::FIXTURE);
        }

        $expected = json_decode(file_get_contents(self::FIXTURE), true);
        $this->assertSame(array_keys($expected), array_keys($actual), '시험 경우 목록이 고정 파일과 다르다');
        foreach ($expected as $name => $row) {
            $this->assertSame($row, $actual[$name], "칸 출력이 바뀜: $name");
        }
    }
}

// FormRepeaterClassTest(v3) 도 같은 대역을 쓴다 — 먼저 읽힌 쪽이 정의한다
if (!class_exists('FieldHtmlFakeCi')) {
    /** get_instance() 대역: 언어 줄·에셋 기록·POST 없음·뷰 그리기만 */
    class FieldHtmlFakeCi
    {
        /** @var FieldHtmlFakeCi */
        public static $ci;
        public $assets = [];
        public $lang;
        public $input;
        public $load;

        public function __construct()
        {
            $this->lang = new class {
                public function line($line) { return 'L('.$line.')'; }
                public function line_exists($line) { return false; }
            };
            $this->input = new class {
                public function post($field = null, $xss = false) { return null; }
            };
            $this->load = new class {
                public function view($path, $vars = [], $return = false)
                {
                    extract($vars);
                    ob_start();
                    include VIEWPATH.$path.'.php';
                    $html = ob_get_clean();
                    if (!$return) echo $html;
                    return $html;
                }
            };
        }

        public function addFormAssets($name)
        {
            if (!in_array($name, $this->assets, true)) $this->assets[] = $name;
        }
    }
}

if (!function_exists('get_instance')) {
    function &get_instance()
    {
        return FieldHtmlFakeCi::$ci;
    }
}
