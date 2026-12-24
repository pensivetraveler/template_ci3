<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'helpers/MY_form_helper.php';
require_once BASEPATH.'libraries/Form_validation.php';
require_once APPPATH.'libraries/MY_Form_validation.php';

/**
 * 서버 칸 규칙: 빈 값도 보는 규칙은 trim 뒤의 값으로 (빌더-276), min·max 는 범위로 (빌더-269)
 */
class FormValidationRuleTest extends TestCase
{
    /** 칸 하나 이상을 검사해 [칸 => 실패한 규칙] 과 바뀐 값을 돌려준다 */
    private function check(array $rules, array $data, string $mode = 'add'): array
    {
        $ci = new class($mode) {
            public $validationMode;
            public $input;
            public $lang;
            public $josa;
            public function __construct($mode)
            {
                $this->validationMode = $mode;
                $this->input = new class { public function method() { return 'post'; } };
                $this->lang = new class { public function load($name) {} public function line($line) { return $line; } };
                $this->josa = new class { public function __conv($line) { return $line; } };
            }
        };
        $validation = new class($ci) extends MY_Form_validation {
            public function __construct($ci) { $this->CI = $ci; }
            protected function _build_error_msg($line, $field = '', $param = '') { return $line; }
            public function get_error_msg($rule, $field = '', $param = '', $user_errors = []) { return $rule; }
            public function postdata($field) { return $this->_field_data[$field]['postdata']; }
        };
        $validation->set_data($data);
        foreach ($rules as $field => $rule) $validation->set_rules($field, $field, $rule);
        $validation->run();

        $values = [];
        foreach (array_keys($rules) as $field) $values[$field] = $validation->postdata($field);
        return [array_column($validation->error_array(), 'rule', 'field'), $values];
    }

    private function assertRule(?string $expected, string $rule, $value, string $mode = 'add', array $others = []): void
    {
        $rules = array_fill_keys(array_keys($others), 'trim') + ['f' => $rule];
        [$errors] = $this->check($rules, $others + ['f' => $value], $mode);
        $this->assertSame($expected === null ? [] : ['f' => $expected], $errors, $rule.' ← '.var_export($value, true)." ($mode)");
    }

    public function testBlankValueIsEmptyAfterTrim(): void
    {
        foreach (['', '   ', "\t\r\n"] as $blank) {
            $this->assertRule('required_mod', 'trim|required_mod[add]', $blank);
            $this->assertRule(null, 'trim|required_mod[edit]', $blank);
            $this->assertRule('required_mod', 'trim|required_mod[add]|min_length[4]', $blank);
            $this->assertRule('password_matches', 'trim|password_matches[p]', $blank, 'add', ['p' => 'abcd1']);
            $this->assertRule('password_matches', 'trim|password_matches[p]', $blank, 'edit', ['p' => 'abcd1']);
            $this->assertRule(null, 'trim|password_matches[p]', $blank, 'edit', ['p' => '   ']);
            $this->assertRule('concat', 'trim|concat[a,b]', $blank, 'edit', ['a' => 'X', 'b' => '1']);
            $this->assertRule('required_if_value', 'trim|required_if_value[a|Y]', $blank, 'add', ['a' => 'Y']);
            $this->assertRule(null, 'trim|required_if_value[a|Y]', $blank, 'add', ['a' => 'N']);
        }
        // 빈 값을 보지 않는 규칙은 지금처럼 건너뛴다 (선택 칸)
        $this->assertRule(null, 'trim|min_length[4]', '   ');
    }

    public function testFilledValuesPassAsBefore(): void
    {
        $this->assertRule(null, 'trim|required_mod[add]', ' a ');
        $this->assertRule(null, 'trim|required_mod[add]', '0');
        $this->assertRule(null, 'trim|password_matches[p]', ' abcd1 ', 'add', ['p' => 'abcd1']);
        $this->assertRule(null, 'trim|concat[a,b]', 'X1', 'edit', ['a' => 'X', 'b' => '1']);
    }

    /** trim 을 적지 않은 칸은 값을 바꾸지 않는다. required_mod 는 스스로 빈칸을 떼고 본다 */
    public function testWithoutTrimKeepsValue(): void
    {
        $this->assertRule('required_mod', 'required_mod[add]', '   ');
        [$errors, $values] = $this->check(['p' => 'required_mod[edit]', 'f' => 'password_matches[p]'], ['p' => '   ', 'f' => '   ']);
        $this->assertSame([], $errors);
        $this->assertSame('   ', $values['f']);
    }

    public function testArrayFieldChecksEachValue(): void
    {
        [$errors] = $this->check(['f[]' => 'trim|required_mod[add]'], ['f' => ['a', '   ']]);
        $this->assertSame(['f[]' => 'required_mod'], $errors);
        [$errors, $values] = $this->check(['f[]' => 'trim|required_mod[add]'], ['f' => [' a ', 'b']]);
        $this->assertSame([], $errors);
        $this->assertSame(['a', 'b'], $values['f[]']);
        // 이름에 [] 가 없는 칸에 온 배열(다중 select)은 지금처럼 통과
        [$errors] = $this->check(['f' => 'trim|required_mod[add]'], ['f' => ['1', '2']]);
        $this->assertSame([], $errors);
    }

    /** 화면(greaterThan·lessThan)과 같이 경계를 포함하고 빈 값은 보지 않는다. 값은 바꾸지 않는다 */
    public function testMinMaxCheckRange(): void
    {
        foreach (['1', '3', '2.5', 2, '01', ''] as $value) $this->assertRule(null, 'trim|min[1]|max[3]', $value);
        foreach (['0', '-1', '0.9', 'abc', '2x'] as $value) $this->assertRule('min', 'trim|min[1]|max[3]', $value);
        foreach (['9', '3.1', 10] as $value) $this->assertRule('max', 'trim|min[1]|max[3]', $value);
        $this->assertRule('max', 'max[3]', 'abc');
        $this->assertRule(null, 'trim|min[0]|numeric', '0');
        $this->assertRule('min', 'trim|min[0]|numeric', 'abc');

        [$errors, $values] = $this->check(['f' => 'trim|min[1]|max[10]'], ['f' => ' 5 ']);
        $this->assertSame([], $errors);
        $this->assertSame('5', $values['f']);
        [$errors] = $this->check(['f[]' => 'trim|max[3]'], ['f' => ['1', '9']]);
        $this->assertSame(['f[]' => 'max'], $errors);
    }
}
