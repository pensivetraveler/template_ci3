<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'libraries/Builder_contract.php';

/** 문제를 알린 코드의 줄을 모으는 검사기. 자료에 없는 규칙을 찾는 데 쓴다 */
class ContractRecordingChecker extends Resource_checker
{
    /** @var array ['파일:줄' => true] */
    public static array $lines = [];

    protected function addIssue(string $level, string $path, string $message, array $extra = []): void
    {
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];
        self::$lines[basename($caller['file']).':'.$caller['line']] = true;
        parent::addIssue($level, $path, $message, $extra);
    }
}

/**
 * 언어 사이의 공통 시험 자료 tests/contract/*.json 의 PHP 실행기 (빌더-271, docs/builder/v7-docs-and-languages.md 3-4).
 * draft.json 은 PageDraftTest, rules.json 은 CI 가 있어야 하므로 integration/ContractCliTest 가 돌린다
 */
class ContractTest extends TestCase
{
    /**
     * 화면과 함께 쓰는 함수가 돌려주지만 검사기에서는 schema 가 같은 자리를 먼저 알려 나오지 않는 문구, PHP 파일의 유무라 계약이 아닌 문구.
     * 그 자리의 나쁜 예는 type·enum·pattern·required·range 에 있다
     */
    private const NOT_REACHED = [
        'must be an array', 'unknown key', 'must be a model class name (Model_Xxx)', 'must be {', 'must be a column name', 'must be a column name of the model',
        'must be {column: asc|desc} or {name: {column: asc|desc}}', "direction of '", "' must be asc or desc", 'must be 1..',
        "view file of '", "' is missing: ", '/layout/',
        'must be a column name of the resource', 'colours must be one of: ', 'must be one ri-... class', 'must be line, bar or donut', 'must be count, sum or avg', 'must be day or month',
    ];

    private static function read(string $name): array
    {
        return json_decode(file_get_contents(FCPATH."tests/contract/{$name}.json"), true, 512, JSON_THROW_ON_ERROR);
    }

    /** 다른 언어 구현과 같이 contract_export 의 JSON 만 읽어 만든 검사기로 본다 @return array 문제 목록 */
    private static function check(array $case): array
    {
        static $contract = null;
        $contract = $contract ?? json_decode(Builder_contract::toJson(Builder_contract::export()), true);
        $callables = [];
        foreach (Builder_contract::CALLABLE_NAMES as $kind => $name) $callables[$kind] = $contract['project'][$name];

        $components = array_merge($contract['components']['builder'], $contract['components'][$case['platform']] ?? [], $case['components'] ?? []);
        $checker = new ContractRecordingChecker($components, $contract['schemas'], $case['platform'], $callables);
        if(isset($case['resource'])) return $checker->checkMergedFile($case['class'], $case['resource']);
        return $checker->checkPlatform($case['config'] + ['regexp' => $contract['names']['regexp']], $case['platform']);
    }

    /** 견주는 것: [수준, 설정, 위치] 의 집합 */
    private static function asSet(array $issues): array
    {
        $set = array_values(array_unique(array_map('json_encode', $issues)));
        sort($set);
        return $set;
    }

    public function testCheck(): void
    {
        $data = self::read('check');
        foreach ($data['models'] as $model) $this->assertFileExists(APPPATH."models/{$model}.php");
        foreach ($data['server_functions'] as $name) $this->assertTrue(function_exists($name), $name);

        $messages = '';
        $good = $bad = [];
        foreach ($data['cases'] as $case) {
            $issues = self::check($case);
            $messages .= implode("\n", array_column($issues, 'message'))."\n";
            $this->assertSame(self::asSet($case['expect']), self::asSet(array_map(function (array $issue): array { return [$issue['level'], $issue['config'], $issue['path']]; }, $issues)),
                "{$case['rule']} - {$case['name']}\n".implode("\n", array_map('Resource_checker::format', $issues)));
            if(count($case['expect'])) $bad[$case['rule']] = true;
            else $good[$case['rule']] = true;
        }
        ksort($good);
        ksort($bad);
        $this->assertSame(array_keys($bad), array_keys($good), '규칙마다 좋은 예와 나쁜 예가 있어야 한다');

        foreach (self::read('draft')['bad'] as $case) $this->assertTrue(isset($bad[$case['rule']]) || strpos($case['rule'], 'draft_') === 0, "draft.json: {$case['rule']}");

        $this->assertSame([], self::missingRules($messages), '나쁜 예가 없는 규칙이 있다. tests/contract/check.json 에 더한다');
    }

    /** 검사기의 규칙 목록은 문제를 알리는 코드 자체다: addIssue 를 부르는 줄, 화면과 함께 쓰는 함수가 돌려주는 문구. 자료가 지나지 않은 것을 돌려준다 */
    private static function missingRules(string $messages): array
    {
        $missing = [];
        foreach (['libraries/Resource_checker.php', 'traits/ResourceWidgetCheckTrait.php'] as $path) {
            foreach (file(APPPATH.$path) as $index => $line) {
                if(strpos($line, '$this->addIssue(') !== false && !isset(ContractRecordingChecker::$lines[basename($path).':'.($index + 1)])) $missing[] = basename($path).':'.($index + 1);
            }
        }
        foreach (['Public_reader::getSectionErrors', 'Public_reader::getWhereErrors', 'get_widget_data_errors', 'get_bind_errors', 'get_theme_issues', 'get_block_definition_error'] as $name) {
            $function = strpos($name, '::') ? new ReflectionMethod($name) : new ReflectionFunction($name);
            $lines = array_slice(file($function->getFileName()), $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1);
            foreach ($lines as $line) {
                if(!preg_match('/(?:\$errors\[[^=]*\] =|\'message\' =>|\$message =|return \[\'\' =>|return(?= ")) (.+)$/', $line, $match)) continue;
                // 문구에서 값이 들어가지 않는 부분 (7자부터)
                preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"|\'((?:[^\'\\\\]|\\\\.)*)\'/', $match[1], $literals, PREG_SET_ORDER);
                foreach ($literals as $literal) foreach (preg_split('/\{\$.*?\}|%\S+/', end($literal)) as $text) {
                    if(strlen($text) > 6 && strpos($messages, $text) === false && !in_array($text, self::NOT_REACHED, true)) $missing[] = "{$name}: {$text}";
                }
            }
        }
        return $missing;
    }

    /** 화면을 누가 여는지: access 값 × 방문자 */
    public function testAccess(): void
    {
        foreach (self::read('access')['cases'] as $case) {
            foreach ($case['open'] as $visitor => $isOpen) {
                $this->assertSame($isOpen, is_route_access_allowed(get_route_access($case['route'], $case['method']), $visitor === 'anonymous' ? null : $visitor), "{$case['rule']} - {$case['name']}: {$visitor}");
            }
        }
    }

    /** 1.0 은 PHP 에서는 소수, JS 에서는 정수라 같은 결과를 낼 수 없다. 자료에는 적지 않는다 */
    public function testDataHasNoWholeFractions(): void
    {
        foreach (glob(FCPATH.'tests/contract/*.json') as $file) {
            $data = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            array_walk_recursive($data, function ($value) use ($file): void { $this->assertFalse(is_float($value) && floor($value) === $value, basename($file).": {$value}"); });
        }
    }

    public function testExport(): void
    {
        $doc = Builder_contract::export();
        $this->assertSame(['contract', 'hash', 'schemas', 'components', 'names', 'project'], array_keys($doc));
        $json = Builder_contract::toJson($doc);
        $read = json_decode($json, true);
        $this->assertSame($json, Builder_contract::toJson(Builder_contract::export()));

        // 다시 읽은 값이 파일·상수와 같다
        foreach (glob(APPPATH.'config/extra/builder/schemas/*.php') as $file) $this->assertSame(include $file, $read['schemas'][basename($file, '.php')]);
        foreach (['builder', 'web'] as $place) {
            $files = glob(APPPATH."config/extra/{$place}/components/*.php");
            $this->assertCount(count($files), $read['components'][$place]);
            foreach ($files as $file) $this->assertSame(include $file, $read['components'][$place][basename($file, '.php')]);
        }
        $this->assertSame([['admin', 'web'], THEME_TOKENS, SECTION_OPTIONS, BLOCK_KINDS, Resource_checker::CALLABLES['rules'], ['get_lang_options']],
            [$read['names']['platforms'], $read['names']['tokens'], $read['names']['sections'], $read['names']['block_kinds'], $read['names']['rules'], $read['names']['option_functions']]);

        unset($read['hash']);
        $this->assertSame($doc['hash'], Page_draft::hashValue($read));
        $this->assertStringNotContainsString(FCPATH, $json);
    }

    /** 계약 문서(docs/builder/contract.md)의 한 장(## N.)에서 첫 칸이 `이름` 하나인 표의 줄 @return array [이름 => 둘째 칸] */
    private static function documented(int $chapter): array
    {
        preg_match("/^## {$chapter}\\. .*?(?=^## |\\z)/ms", file_get_contents(FCPATH.'docs/builder/contract.md'), $text);
        preg_match_all('/^\| `([a-z_]+)` \| (.+?) \|/m', $text[0] ?? '', $rows);
        self::assertSame(array_unique($rows[1]), $rows[1], "contract.md {$chapter}장에 두 번 적은 이름이 있다");
        $list = array_combine($rows[1], $rows[2]);
        ksort($list);
        return $list;
    }

    /** 정의 하나와 그 안의 정의가 쓰는 키를 모은다 */
    private static function collectKeys($schema, array &$keys): void
    {
        if(!is_array($schema)) return;
        $keys += array_fill_keys(array_keys($schema), true);
        foreach ($schema['props'] ?? [] as $prop) self::collectKeys($prop, $keys);
        foreach (['items', 'values'] as $name) self::collectKeys($schema[$name] ?? null, $keys);
    }

    /** 계약 문서의 이름이 schema 의 키, 자료의 규칙과 하나씩 맞는다. 다르면 docs/builder/contract.md 를 고친다 */
    public function testDocument(): void
    {
        $keys = [];
        $doc = Builder_contract::export();
        foreach (array_merge(array_values($doc['schemas']), ...array_values(array_map('array_values', $doc['components']))) as $definition) {
            self::collectKeys($definition['root'] ?? null, $keys);
            foreach (array_merge(array_values($definition['definitions'] ?? []), array_values($definition['props'] ?? [])) as $schema) self::collectKeys($schema, $keys);
        }
        ksort($keys);
        $this->assertSame(array_keys($keys), array_keys(self::documented(2)), 'schema 의 키');

        $levels = [];
        foreach (self::read('check')['cases'] as $case) foreach ($case['expect'] as [$level]) $levels[$case['rule']][$level] = $level;
        foreach ($levels as &$level) { sort($level); $level = implode('·', $level); }
        unset($level);
        ksort($levels);
        $this->assertSame($levels, self::documented(3), 'check.json 의 규칙과 수준');

        $drafts = array_filter(array_column(self::read('draft')['bad'], 'rule'), function (string $rule): bool { return strpos($rule, 'draft_') === 0; });
        foreach ([4 => $drafts, 5 => array_column(self::read('access')['cases'], 'rule'), 6 => array_column(self::read('rules')['cases'], 'rule')] as $chapter => $rules) {
            $rules = array_values(array_unique($rules));
            sort($rules);
            $this->assertSame($rules, array_keys(self::documented($chapter)), "{$chapter}장의 규칙");
        }
    }
}
