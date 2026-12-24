<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'libraries/Page_draft.php';

/**
 * module/cli resource_export (빌더-214, docs/builder/resources.md 10장). 표준 출력에는 JSON 만, 나머지는 표준 오류로 나온다.
 */
class ResourceExportCliTest extends TestCase
{
    use DemoResource;

    private const KINDS = ['form', 'list', 'filter', 'view', 'excel', 'tabs', 'public'];

    /** 시험이 바꾼 설정 파일의 원래 내용 */
    private array $backup = [];

    protected function tearDown(): void
    {
        self::removeDemo();
        foreach ($this->backup as $file => $content) file_put_contents($file, $content);
        foreach (array_diff(glob(APPPATH.'config/extra/web/*.php'), array_keys($this->backup)) as $file) if($this->backup) unlink($file);
        $this->backup = [];
    }

    /** @return array [종료 코드, 표준 출력, 표준 오류] */
    private static function cli(string $command, array $env = []): array
    {
        $process = proc_open('exec php index.php module/cli '.$command, [1 => ['pipe', 'w'], 2 => ['file', $errorFile = tempnam(sys_get_temp_dir(), 'export'), 'w']], $pipes, FCPATH, ['DB_DATABASE' => TestDb::name()] + $env + getenv());
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $code = proc_close($process);
        $errors = file_get_contents($errorFile);
        unlink($errorFile);
        return [$code, $output, $errors];
    }

    private function export(string $arguments): array
    {
        [$code, $output, $errors] = self::cli('resource_export '.$arguments);
        $this->assertSame(0, $code, $arguments.$errors);
        return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    }

    /** 분할형 파일을 그대로 읽은 값 */
    private static function splitConfig(string $flag): array
    {
        $all = [];
        foreach (glob(APPPATH."config/extra/{$flag}/*_config.php") as $file) {
            $config = [];
            include $file;
            $all = array_merge($all, $config);
        }
        return $all;
    }

    /** 템플릿의 모든 리소스와 화면: 내보내고 다시 읽은 값이 파일을 바로 읽은 값과 같다 (글자·숫자·키 순서까지) */
    public function testEveryResourceReadsBackTheSame(): void
    {
        $screens = 0;
        foreach (['admin', 'web'] as $flag) {
            $config = self::splitConfig($flag);
            $resources = [];
            foreach ($config['route_config'] as $class => $route) {
                $resources[$class] = ['route' => $route];
                $name = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $class));
                foreach (self::KINDS as $kind) if(isset($config["{$kind}_{$name}_config"])) $resources[$class][$kind] = $config["{$kind}_{$name}_config"];
            }
            foreach (glob(APPPATH."config/extra/{$flag}/resources/*.php") as $file) $resources[basename($file, '.php')] = include $file;

            foreach ($resources as $class => $resource) {
                $doc = $this->export("{$flag} {$class}");
                $this->assertSame(['format', 'platform', 'class', 'base_hash', 'resource'], array_keys($doc));
                $this->assertSame([1, $flag, $class, Page_draft::hashValue($resource)], [$doc['format'], $doc['platform'], $doc['class'], $doc['base_hash']]);
                $this->assertSame($resource, $doc['resource'], "{$flag}/{$class}");

                foreach ($resource['route']['methods'] ?? [] as $method => $methodConfig) {
                    if(empty($methodConfig['widgets'])) continue;
                    $screens++;
                    $this->assertSame([
                        'format' => 1, 'platform' => $flag, 'class' => $class, 'method' => $method, 'base_hash' => Page_draft::hash($methodConfig),
                        'screen' => ['seo' => $methodConfig['seo'] ?? [], 'sections' => $methodConfig['sections'] ?? [], 'widgets' => $methodConfig['widgets']],
                    ], $this->export("{$flag} {$class} {$method}"));
                }
            }
        }
        $this->assertGreaterThanOrEqual(3, $screens);
    }

    /** 통합형을 분할형으로 옮겨도 같은 JSON 이다. 어느 파일인지는 표준 오류에만 나온다 */
    public function testMergedAndSplitExportTheSameJson(): void
    {
        foreach (glob(APPPATH.'config/extra/web/*.php') as $file) $this->backup[$file] = file_get_contents($file);
        self::writeDemo('config/extra/web/resources/demoExport.php', "<?php\nreturn ".var_export([
            'model' => 'Model_Article',
            'methods' => ['edit' => ['view' => [['field' => 'b']], 'form' => [['field' => 'a']]], 'list' => ['form' => []]],
            'nav' => ['title' => '메뉴', 'order' => 1],
            'form' => [['field' => 'subject', 'options' => [2 => '둘', 1 => '하나'], 'default' => 1.0, 'icon' => null, 'attributes' => []]],
            'route' => ['methods' => ['list' => ['category' => 'blank', 'widgets' => [['component' => 'block.text', 'settings' => ['html' => '<p>가/나</p>']]]], 'edit' => ['category' => 'form']]],
        ], true).";\n");

        $before = [self::cli('resource_export web demoExport'), self::cli('resource_export web demoExport list')];
        $this->assertSame([0, 0], array_column($before, 0), $before[0][2].$before[1][2]);
        $this->assertSame(['route', 'nav', 'form', 'methods', 'model'], array_keys(json_decode($before[0][1], true)['resource']));
        $this->assertSame(0, self::cli('resource_to_split web demoExport apply')[0]);
        $after = [self::cli('resource_export web demoExport'), self::cli('resource_export web demoExport list')];

        $this->assertSame(array_column($before, 1), array_column($after, 1));
        $this->assertStringContainsString('source: form - application/config/extra/web/resources/demoExport.php:', $before[0][2]);
        $this->assertStringContainsString('source: form - application/config/extra/web/web_form_config.php:', $after[0][2]);
        $this->assertStringContainsString('source: nav - application/config/extra/web/resources/demoExport.php:', $after[0][2]);
        $this->assertStringContainsString('"html": "<p>가/나</p>"', $after[1][1]);
        $this->assertStringContainsString('"seo": {}', $after[1][1]);
    }

    /** 메서드 설정이 통합형과 분할형에 나뉘어 있어도 빠지지 않는다 */
    public function testMethodsInBothFormatsAreExported(): void
    {
        self::writeDemo('config/extra/web/resources/demoExport.php', "<?php\nreturn ['route' => ['methods' => ['list' => ['category' => 'list', 'access' => 'member'], 'edit' => ['category' => 'form', 'access' => 'member']]], 'methods' => ['edit' => ['form' => [['field' => 'subject']]]]];\n");
        foreach (glob(APPPATH.'config/extra/web/*.php') as $path) $this->backup[$path] = file_get_contents($path);
        $file = APPPATH.'config/extra/web/web_list_config.php';
        file_put_contents($file, $this->backup[$file]."\n\$config['list_demo_export_list_config'] = [['field' => 'a']];\n\$config['tabs_demo_export_edit_config'] = ['one' => ['label' => 'b']];\n");

        $this->assertSame([
            'list' => ['list' => [['field' => 'a']]],
            'edit' => ['form' => [['field' => 'subject']], 'tabs' => ['one' => ['label' => 'b']]],
        ], $this->export('web demoExport')['resource']['methods']);
    }

    /** 실행할 때 정해지는 값이 든 곳은 값을 내지 않고 위치만 알린다. 그 값이 없는 화면은 같은 파일이어도 나간다 */
    public function testComputedValuesAreNotExported(): void
    {
        self::writeDemo('config/extra/web/resources/demoComputed.php', <<<'PHP'
<?php
return [
    'route' => ['methods' => [
        'index' => ['seo' => ['title' => getenv('DEMO_EXPORT_SECRET')], 'widgets' => []],
        'plain' => ['access' => ENVIRONMENT, 'seo' => ['title' => '글']],
    ]],
];
PHP);
        foreach (['', ' index'] as $method) {
            [$code, $output, $errors] = self::cli('resource_export web demoComputed'.$method, ['DEMO_EXPORT_SECRET' => 'hidden-value-1']);
            $this->assertSame([1, ''], [$code, $output]);
            $this->assertStringContainsString('resources/demoComputed.php:4: ', $errors);
            $this->assertStringContainsString('getenv', $errors);
            $this->assertStringNotContainsString('hidden-value-1', $errors);
        }
        $this->assertSame('글', $this->export('web demoComputed plain')['screen']['seo']['title']);
    }

    /** 적힌 값과 읽은 값이 다르거나 어느 값인지 정할 수 없으면 내보내지 않는다 */
    public function testValuesChangedByOtherCodeAreNotExported(): void
    {
        $file = APPPATH.'config/extra/web/web_route_config.php';
        foreach (glob(APPPATH.'config/extra/web/*.php') as $path) $this->backup[$path] = file_get_contents($path);
        $entry = "\$config['route_config']['demoChanged'] = ['methods' => ['index' => ['seo' => ['title' => 'a']]]];\n";
        foreach ([
            'changed by other code' => $entry."\$config['route_config']['demoChanged']['methods']['index']['seo']['title'] = 'b';\n",
            'not written once' => 'if(ENVIRONMENT) '.$entry,
            'is not written once' => $entry.$entry,
            'is not written' => 'if(ENVIRONMENT) { '.$entry.' }',
        ] as $message => $code) {
            file_put_contents($file, rtrim($this->backup[$file])."\n".$code);
            foreach (['', ' index'] as $method) {
                [$exit, $output, $errors] = self::cli('resource_export web demoChanged'.$method);
                $this->assertSame([1, ''], [$exit, $output], $code);
                $this->assertStringContainsString($message, $errors);
            }
        }
    }

    public function testWrongNamesFail(): void
    {
        foreach (['', 'web', 'web nope', 'web home nope', 'nope home', 'builder home', 'web ho-me'] as $arguments) {
            [$code, $output, $errors] = self::cli('resource_export '.$arguments);
            $this->assertSame([1, ''], [$code, $output], $arguments);
            $this->assertStringContainsString('ERROR: ', $errors);
        }
    }

    /** 설정을 읽다가 나온 글은 JSON 에 섞이지 않는다 */
    public function testOtherOutputGoesToStderr(): void
    {
        self::writeDemo('config/extra/web/resources/demoNoisy.php', "<?php\necho 'demo-noise';\nreturn ['model' => 'Model_Article'];\n");
        [$code, $output, $errors] = self::cli('resource_export web demoNoisy');
        $this->assertSame(0, $code, $errors);
        $this->assertSame(['model' => 'Model_Article'], json_decode($output, true)['resource'] ?? null);
        $this->assertStringContainsString('demo-noise', $errors);
    }
}
