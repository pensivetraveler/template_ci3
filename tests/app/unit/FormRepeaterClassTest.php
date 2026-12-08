<?php
use PHPUnit\Framework\TestCase;

defined('ENVIRONMENT') or define('ENVIRONMENT', 'testing');
defined('VIEWPATH') or define('VIEWPATH', APPPATH.'views/');
require_once APPPATH.'helpers/MY_form_helper.php';
require_once BASEPATH.'helpers/form_helper.php';
require_once BASEPATH.'helpers/language_helper.php';
require_once APPPATH.'helpers/builder/builder_base_helper.php';
require_once APPPATH.'helpers/MY_html_helper.php';
require_once APPPATH.'helpers/builder/builder_web_helper.php';
require_once APPPATH.'helpers/builder/builder_form_helper.php';

/**
 * 빌더-122 에서 발견한 v3 칸 결함: 그룹 리피터 안 select2 칸의 클래스, cleave-version 기본 placeholder, year_month.flatpickr 에셋.
 * get_admin_form_attributes 가 찾은 배열 번호로 이름을 만들어 'select2' 대신 '5-repeater' 같은 클래스가 붙었다.
 */
class FormRepeaterClassTest extends TestCase
{
    private function item(array $override): array
    {
        if (!isset(FieldHtmlFakeCi::$ci)) FieldHtmlFakeCi::$ci = new FieldHtmlFakeCi();
        FieldHtmlFakeCi::$ci->assets = [];
        $config = [];
        include APPPATH.'config/extra/builder/builder_form_config.php';
        $item = array_merge($config['builder_form_base'], ['field' => 'sample_field'], $override);
        $item['form_attributes'] = $config['builder_form_base_form_attributes'];
        $item['group_attributes'] = array_merge($config['builder_form_base_group_attributes'], $item['group_attributes'] ?? []);
        $item['id'] = 'form_side-sample_field';
        $item['name'] = $item['field'];
        return get_admin_form_attributes($item, 'side');
    }

    public function testCleaveVersionPlaceholderDefault(): void
    {
        // 칸 설정에 placeholder 가 없으면 형식 예시 1.0.0, 있으면 그 값 (전에는 늘 label 이 붙었다)
        $this->assertSame('1.0.0', $this->item(['type' => 'text', 'subtype' => 'cleave-version'])['attributes']['placeholder']);
        $own = $this->item(['type' => 'text', 'subtype' => 'cleave-version', 'attributes' => ['placeholder' => 'v.x.y']]);
        $this->assertNotSame('1.0.0', $own['attributes']['placeholder']);
    }

    public function testYearMonthFlatpickrAddsAsset(): void
    {
        $this->item(['type' => 'year_month', 'subtype' => 'flatpickr']);
        $this->assertContains('flatpickr', FieldHtmlFakeCi::$ci->assets);
    }

    public function testSelect2InsideRepeaterGetsRepeaterClass(): void
    {
        if (!isset(FieldHtmlFakeCi::$ci)) FieldHtmlFakeCi::$ci = new FieldHtmlFakeCi();
        $config = [];
        include APPPATH.'config/extra/builder/builder_form_config.php';
        $item = array_merge($config['builder_form_base'], [
            'field' => 'sample_field', 'type' => 'select', 'subtype' => 'select2', 'group' => 'g1',
            'group_attributes' => array_merge($config['builder_form_base_group_attributes'], ['group_repeater' => true]),
            'options' => ['a' => 'A'],
        ]);
        $item['form_attributes'] = $config['builder_form_base_form_attributes'];
        $item['id'] = 'form_side-sample_field';
        $item['name'] = $item['field'];

        $item = get_admin_form_attributes($item, 'side');
        $classes = explode(' ', $item['attributes']['class']);

        $this->assertContains('select2-repeater', $classes);
        $this->assertNotContains('select2', $classes, '리피터 안에서는 일반 select2 로 먼저 초기화하지 않는다');
        $this->assertEmpty(preg_grep('/^\d+-repeater$/', $classes), '번호로 만든 클래스가 남으면 안 됨');
    }
}

if (!class_exists('FieldHtmlFakeCi')) {
    /** get_instance() 대역 (v4 FieldComponentHtmlTest 와 같은 모양): 언어 줄·에셋 기록·POST 없음·뷰 그리기만 */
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
                    return ob_get_clean();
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
