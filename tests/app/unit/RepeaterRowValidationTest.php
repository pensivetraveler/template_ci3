<?php
use PHPUnit\Framework\TestCase;

defined('ENVIRONMENT') or define('ENVIRONMENT', 'testing');
if (!class_exists('RestController')) {
    class RestController { const HTTP_BAD_REQUEST = 400; const HTTP_UNPROCESSABLE_ENTITY = 422; }
}
require_once APPPATH.'helpers/MY_form_helper.php';
require_once APPPATH.'helpers/builder/builder_form_helper.php';
require_once BASEPATH.'libraries/Form_validation.php';
require_once APPPATH.'libraries/MY_Form_validation.php';
require_once APPPATH.'traits/BuilderApiValidationTrait.php';

/**
 * 반복 묶음(group_repeater)의 칸 검사: 행마다 따로, 빈 줄은 건너뛰고 일부만 채운 줄은 검사 (빌더-279)
 */
class RepeaterRowValidationTest extends TestCase
{
    protected function tearDown(): void
    {
        $_FILES = [];
    }

    /** 묶음 items 하나를 가진 폼으로 검사해 ['param:규칙', …] 을 돌려준다 */
    private function errors(array $items, array $data, bool $enveloped = true): array
    {
        $config = array_map(function ($field, $item) use ($enveloped) {
            return $item + ['field' => $field, 'label' => $field, 'type' => 'text', 'default' => '', 'group' => 'items',
                'group_attributes' => ['envelope_name' => $enveloped, 'group_repeater' => true]];
        }, array_keys($items), $items);

        $ci = new class {
            public $validationMode = 'add';
            public $input;
            public $lang;
            public $josa;
            public function __construct()
            {
                $this->input = new class { public function method() { return 'post'; } public function post() { return []; } };
                $this->lang = new class { public function load($name) {} public function line($line) { return $line; } };
                $this->josa = new class { public function __conv($line) { return $line; } };
            }
        };
        $validation = new class($ci) extends MY_Form_validation {
            public function __construct($ci) { $this->CI = $ci; }
            protected function _build_error_msg($line, $field = '', $param = '') { return $line; }
            public function get_error_msg($rule, $field = '', $param = '', $user_errors = []) { return $rule; }
        };
        $api = new class($config, $ci->input, $validation) {
            use BuilderApiValidationTrait;
            public $formConfig;
            public $input;
            public $form_validation;
            public $config;
            public $errors = [];
            public function __construct($formConfig, $input, $validation)
            {
                $this->formConfig = $formConfig;
                $this->input = $input;
                $this->form_validation = $validation;
                $this->config = new class {
                    public function get($name, $default = null, $trigger = true)
                    {
                        return $name === 'builder_form_base_group_attributes' ? ['envelope_name' => false, 'group_repeater' => false] : $default;
                    }
                    public function item($name) { return []; }
                };
            }
            public function run(array $data): void { $this->validateFormRules('', $data); }
            protected function responseError($errors, $response = [], $code = 0) { $this->errors = $errors; }
        };
        $api->run($data);
        return array_map(function ($error) { return $error['param'].':'.$error['type']; }, $api->errors);
    }

    private const ITEMS = [
        'item_id' => ['type' => 'hidden'],
        'name' => ['rules' => 'trim|required|max_length[5]'],
        'price' => ['rules' => 'trim|required|is_natural', 'type' => 'number', 'default' => '0'],
        'use_yn' => ['rules' => 'trim|required', 'type' => 'select', 'options' => ['Y' => 'Y', 'N' => 'N']],
        'memo' => ['rules' => 'trim|max_length[3]'],
    ];

    public function testFilledRowsPass(): void
    {
        $row = ['item_id' => '', 'name' => 'a', 'price' => '0', 'use_yn' => 'N', 'memo' => ''];
        $this->assertSame([], $this->errors(self::ITEMS, ['items' => [$row, ['name' => 'b', 'memo' => 'm'] + $row]]));
    }

    public function testErrorStaysInItsRow(): void
    {
        $row = ['item_id' => '1', 'name' => 'a', 'price' => '1', 'use_yn' => 'Y', 'memo' => 'm'];
        $errors = $this->errors(self::ITEMS, ['items' => [['name' => 'too long'] + $row, $row, ['price' => '-1'] + $row]]);
        $this->assertSame(['items[0][name]:max_length', 'items[2][price]:is_natural'], $errors);
    }

    public function testMissingFieldDoesNotUsePreviousRow(): void
    {
        $row = ['item_id' => '1', 'name' => 'a', 'price' => '1', 'use_yn' => 'Y', 'memo' => 'm'];
        $missing = $row;
        unset($missing['name']);
        $this->assertSame(['items[1][name]:required'], $this->errors(self::ITEMS, ['items' => [$row, $missing]]));
    }

    /** 새로 더한 빈 줄: 화면은 기본값(price 0)과 첫 선택지(use_yn Y)를 담아 보낸다. 행 번호는 보낸 그대로 알린다 */
    public function testUntouchedRowIsSkipped(): void
    {
        $blank = ['item_id' => '', 'name' => '', 'price' => '0', 'use_yn' => 'Y', 'memo' => ''];
        $this->assertSame([], $this->errors(self::ITEMS, ['items' => [$blank, []]]));
        $bad = ['name' => 'too long', 'price' => '1'] + $blank;
        $this->assertSame(['items[3][name]:max_length'], $this->errors(self::ITEMS, ['items' => [0 => $blank, 3 => $bad]]));
    }

    public function testUntouchedRowWithGroupedOptionsIsSkipped(): void
    {
        $items = ['name' => ['rules' => 'trim|required'], 'kind' => ['type' => 'select', 'options' => ['빈 묶음' => [], '분류' => ['A' => 'a', 'B' => 'b']]]];
        $this->assertSame([], $this->errors($items, ['items' => [['name' => '', 'kind' => 'A']]]));
        $this->assertSame(['items[0][name]:required'], $this->errors($items, ['items' => [['name' => '', 'kind' => 'B']]]));
    }

    public function testRowThatIsNotAnArray(): void
    {
        $this->assertSame(['items[0][name]:required'], $this->errors(['name' => ['rules' => 'trim|required']], ['items' => ['x']]));
    }

    /** 묶음을 글자로 보내 검사를 건너뛰지 못한다. 빈 값은 행이 없는 것이다 */
    public function testGroupThatIsNotAnArray(): void
    {
        $items = ['name' => ['rules' => 'trim|required']];
        $this->assertSame(['items[0][name]:required'], $this->errors($items, ['items' => 'x']));
        foreach ([null, '', []] as $empty) $this->assertSame([], $this->errors($items, ['items' => $empty]));
    }

    public function testPartlyFilledRowIsChecked(): void
    {
        $blank = ['item_id' => '', 'name' => '', 'price' => '0', 'use_yn' => 'Y', 'memo' => ''];
        foreach ([['item_id' => '7'], ['price' => '100'], ['use_yn' => 'N'], ['memo' => 'm']] as $filled) {
            $this->assertSame(['items[0][name]:required'], $this->errors(self::ITEMS, ['items' => [$filled + $blank]]), json_encode($filled));
        }
        // 선택 칸을 비워도 다른 칸은 검사한다
        $this->assertSame(['items[0][price]:is_natural'], $this->errors(self::ITEMS, ['items' => [['name' => 'a', 'price' => 'x'] + $blank]]));
    }

    public function testRowWithOnlyFileIsChecked(): void
    {
        $_FILES = ['items' => ['name' => [['photo' => ''], ['photo' => 'a.png']]]];
        $items = ['name' => ['rules' => 'trim|required'], 'photo' => ['type' => 'file']];
        $this->assertSame(['items[1][name]:required'], $this->errors($items, ['items' => [['name' => ''], ['name' => '']]]));
    }

    public function testCheckboxListInRowPasses(): void
    {
        $items = ['name' => ['rules' => 'trim|required'], 'tags' => ['rules' => 'required', 'type' => 'checkbox']];
        $this->assertSame([], $this->errors($items, ['items' => [['name' => 'a', 'tags' => ['x', 'y']]]]));
        $this->assertSame(['items[0][tags]:required'], $this->errors($items, ['items' => [['name' => 'a']]]));
        $this->assertSame([], $this->errors($items, ['items' => [['name' => '', 'tags' => ['']]]]), '모두 해제한 체크박스만 온 빈 줄');
    }

    /** 묶음 이름 없이 field[행 번호] 로 온 값: 지운 행의 번호가 비어도, 어느 칸이 덜 와도 모든 행을 검사한다 */
    public function testRowsWithoutEnvelope(): void
    {
        $items = ['name' => ['rules' => 'trim|required'], 'memo' => ['rules' => 'trim|max_length[3]']];
        $this->assertSame([], $this->errors($items, ['name' => [0 => 'a', 2 => 'b'], 'memo' => [0 => '', 2 => 'm']], false));
        $this->assertSame(['name[2]:required', 'memo[2]:max_length'], $this->errors($items, ['name' => [0 => 'a'], 'memo' => [0 => '', 2 => 'long']], false));
        $this->assertSame(['name[0]:required'], $this->errors($items, ['name' => [''], 'memo' => ['']], false));
    }
}
