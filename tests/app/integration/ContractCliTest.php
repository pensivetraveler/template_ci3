<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'libraries/Builder_contract.php';

/**
 * 언어 사이의 계약 가운데 CI 를 띄워야 보는 것 (빌더-271, docs/builder/v7-docs-and-languages.md 3-2·3-4): module/cli contract_export, 칸의 검사 규칙(rules.json)
 */
class ContractCliTest extends TestCase
{
    use DemoResource;

    protected function tearDown(): void
    {
        self::removeDemo();
    }

    private function cli(string $command): string
    {
        $process = proc_open('exec php index.php '.$command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, FCPATH, ['DB_DATABASE' => TestDb::name()] + getenv());
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        $this->assertSame(0, proc_close($process), $command.$errors.$output);
        return $output;
    }

    /** 이 시험은 .env 와 DB 를 읽지 않고 만든다. CI 를 띄운 명령의 결과가 같으면 환경의 값이 들어가지 않은 것이다 */
    public function testExportDoesNotDependOnTheEnvironment(): void
    {
        $this->assertSame(Builder_contract::toJson(Builder_contract::export()).PHP_EOL, $this->cli('module/cli contract_export'));
    }

    /** 실제 Form_validation 으로 본다 */
    public function testRules(): void
    {
        self::writeDemo('controllers/module/DemoRules.php', <<<'PHP'
<?php
require_once __DIR__.'/Common.php';
class DemoRules extends Common
{
    public ?string $validationMode = null;
    public function __construct() { $this->accessWays = ['cli']; parent::__construct(); }
    public function index()
    {
        $this->load->library('form_validation');
        $results = [];
        foreach (json_decode(file_get_contents(FCPATH.'tests/contract/rules.json'), true)['cases'] as $case) {
            $this->validationMode = $case['mode'] ?? 'create';
            $data = $case['data'];
            $this->form_validation->reset_validation();
            $this->form_validation->set_data($data ?: ['_' => '']);
            foreach (array_diff(array_keys($data), ['a']) as $field) $this->form_validation->set_rules($field, $field, 'do_nothing');
            $this->form_validation->set_rules('a', 'a', $case['rules']);
            $this->form_validation->run(null, $data);
            $results[] = [!in_array('a', array_column($this->form_validation->error_array(), 'field'), true), $data['a'] ?? null];
        }
        echo 'RESULT'.json_encode($results);
    }
}
PHP
        );
        $data = json_decode(file_get_contents(FCPATH.'tests/contract/rules.json'), true, 512, JSON_THROW_ON_ERROR);
        $results = json_decode(explode('RESULT', $this->cli('module/demoRules'))[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(count($data['cases']), $results);

        $good = $bad = [];
        foreach ($data['cases'] as $index => $case) {
            $name = "{$case['rule']} - {$case['name']}";
            $this->assertSame($case['ok'], $results[$index][0], $name);
            if($case['ok']) $this->assertSame($case['value'] ?? $case['data']['a'] ?? null, $results[$index][1], $name);
            if($case['ok']) $good[$case['rule']] = true;
            else $bad[$case['rule']] = true;
        }

        // 템플릿의 설정이 쓰는 규칙은 모두 좋은 예와 나쁜 예가 있거나, 빼는 까닭이 있다
        $used = [];
        foreach (array_merge(glob(APPPATH.'config/extra/*/*_config.php'), glob(APPPATH.'config/extra/*/resources/*.php')) as $file) {
            preg_match_all("/'rules' *=> *'([^']+)'/", file_get_contents($file), $matches);
            foreach ($matches[1] as $rules) foreach (preg_split('/\|(?![^\[]*\])/', $rules) as $rule) $used[explode('[', $rule)[0]] = true;
        }
        $this->assertGreaterThan(15, count($used));
        $this->assertSame([], array_keys(array_diff_key($used, array_intersect_key($good, $bad), $data['not_covered'])));
        $this->assertSame([], array_diff(array_merge(array_keys($good), array_keys($data['not_covered'])), Resource_checker::CALLABLES['rules']));
    }
}
