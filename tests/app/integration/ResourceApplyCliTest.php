<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'libraries/Page_draft.php';

/**
 * module/cli resource_apply (빌더-219, docs/builder/resources.md 11장). 받은 JSON 에서 바뀐 값만 파일에 쓰고, 못 하면 파일은 바이트까지 그대로다.
 * 운영에서는 거부하므로 명령은 언제나 개발 환경으로 부른다(운영 거부 시험만 빼고).
 */
class ResourceApplyCliTest extends TestCase
{
    use DemoResource;

    private const FILE = 'config/extra/web/resources/demoApply.php';
    private const CODE = <<<'PHP'
<?php
// 파일 설명
return [
    'model' => 'Model_Article', // 모델
    'route' => [
        'category' => 'page',

        'methods' => [
            'index' => [
                'category' => 'blank',
                'access' => ['USR000'],   // 아직 닫아 둔다
                'seo' => ['title' => '제목', 'description' => '설명'],
                'widgets' => [
                    // 첫 블록
                    ['id' => 'aaaaaaa', 'component' => 'block.text', 'settings' => ['title' => '하나', 'html' => '<p>글</p>']],
                    ['id' => 'bbbbbbb', 'component' => 'block.text', 'settings' => ['title' => '둘']],
                ],
            ],
            'noid' => ['category' => 'blank', 'access' => 'member', 'widgets' => [
                ['component' => 'block.text', 'settings' => ['title' => '하나', 'html' => '<p onclick="x()">예전 글</p>']],
            ]],
        ],
    ],
];

PHP;

    /** 시험이 바꾼 설정 파일의 원래 내용 */
    private array $backup = [];

    protected function setUp(): void
    {
        foreach (glob(APPPATH.'config/extra/web/*.php') as $file) $this->backup[$file] = file_get_contents($file);
    }

    protected function tearDown(): void
    {
        self::removeDemo();
        foreach ($this->backup as $file => $content) if(file_get_contents($file) !== $content) file_put_contents($file, $content);
        foreach (array_diff(glob(APPPATH.'config/extra/web/*.php'), array_keys($this->backup)) as $file) unlink($file);
        $this->assertSame([], glob(APPPATH.'config/extra/{web,web/resources}/.resource_apply.*', GLOB_BRACE), '임시 파일이 남았다');
    }

    /** @return array [종료 코드, 출력] */
    private static function cli(string $command, string $input = '', string $env = 'development'): array
    {
        file_put_contents($inputFile = tempnam(sys_get_temp_dir(), 'apply'), $input);
        // 운영은 .env.development 를 읽지 않으므로 시험 서버(router.php)처럼 값을 넘긴다
        $values = $env === 'production' ? (new Symfony\Component\Dotenv\Dotenv())->parse(file_get_contents(FCPATH.'.env.development')) : [];
        $process = proc_open('exec php index.php module/cli '.$command, [['file', $inputFile, 'r'], ['pipe', 'w'], ['file', '/dev/null', 'w']], $pipes, FCPATH, ['DB_DATABASE' => TestDb::name(), 'CI_ENV' => $env] + $values + getenv());
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $code = proc_close($process);
        unlink($inputFile);
        return [$code, $output];
    }

    private static function export(string $arguments): array
    {
        [$code, $output] = self::cli('resource_export '.$arguments);
        self::assertSame(0, $code, $arguments);
        return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    }

    private static function apply(string $arguments, array $doc): array
    {
        return self::cli('resource_apply '.$arguments, json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    private static function code(): string
    {
        return file_get_contents(APPPATH.self::FILE);
    }

    /** 거부하고 파일은 그대로 */
    private function assertRefused(string $message, array $doc, string $arguments = 'web demoApply apply'): void
    {
        $before = self::code();
        [$code, $output] = self::apply($arguments, $doc);
        $this->assertSame(1, $code, $message.$output);
        $this->assertStringContainsString($message, $output);
        $this->assertSame($before, self::code());
    }

    /** 템플릿의 모든 리소스와 화면: 내보낸 그대로 적용하면 바뀌는 파일이 없다 */
    public function testApplyingAnExportChangesNothing(): void
    {
        $read = function () {
            $files = [];
            foreach (glob(APPPATH.'config/extra/{admin,web}/{,resources/}*.php', GLOB_BRACE) as $file) $files[$file] = [md5_file($file), fileinode($file)];
            return $files;
        };
        self::writeDemo(self::FILE, self::CODE);
        $before = $read();
        $targets = ['web home', 'web home index', 'web about', 'web about index', 'web demoApply', 'web demoApply index', 'web demoApply noid', 'admin administrators', 'admin articles', 'admin dashboard', 'admin dashboard view', 'admin boards list'];
        foreach ($targets as $target) {
            [$code, $output] = self::cli('resource_apply '.implode(' ', array_slice(explode(' ', $target), 0, 2)).' apply', self::cli('resource_export '.$target)[1]);
            $this->assertSame(0, $code, $target.$output);
            $this->assertStringContainsString('nothing to change', $output, $target);
        }
        $this->assertSame($before, $read());
    }

    /** 관리자 화면에는 seo 가 없다. 내보낸 빈 seo 는 없는 것이고, 값을 넣으면 거부한다 (빌더-294) */
    public function testAdminScreenHasNoSeo(): void
    {
        $doc = self::export('admin dashboard view');
        $this->assertSame([], $doc['screen']['seo']);
        $doc['screen']['widgets'][0]['colspan'] = 4;
        [$code, $output] = self::apply('admin dashboard', $doc);
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('route.methods.view.widgets[0].colspan: 3 -> 4', $output);
        $this->assertStringNotContainsString('seo', $output);

        $doc['screen']['seo'] = ['title' => 'x'];
        [$code, $output] = self::apply('admin dashboard', $doc);
        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString("seo is not read on 'admin'", $output);
    }

    public function testScreenChangesOnlyItsKeys(): void
    {
        self::writeDemo(self::FILE, self::CODE);
        chmod(APPPATH.self::FILE, 0640);
        $doc = self::export('web demoApply index');
        $doc['screen']['seo'] = ['title' => "새 '제목' <?php exit(1); ?>", 'description' => '설명'];
        $doc['screen']['sections'] = [['id' => 'intro']];
        $doc['screen']['widgets'][1]['settings']['html'] = '<p>글<script>alert(1)</script></p>';
        $expected = strtr(self::CODE, [
            "'title' => '제목'" => "'title' => '새 \\'제목\\' <?php exit(1); ?>'",
            "'title' => '둘'" => "'title' => '둘', 'html' => '<p>글</p>'",
            "                ],\n            ],\n            'noid'" => "                ],\n                'sections' => [\n                    [\n                        'id' => 'intro',\n                    ],\n                ],\n            ],\n            'noid'",
        ]);

        [$code, $output] = self::apply('web demoApply', $doc);
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('dry run', $output);
        $this->assertStringContainsString('route.methods.index.seo.title: "제목" -> ', $output);
        $this->assertStringContainsString('widgets[1].settings.html: not allowed HTML was removed', $output);
        $this->assertStringNotContainsString('comment lost', $output);
        $this->assertSame(self::CODE, self::code());

        $this->assertSame(0, self::apply('web demoApply apply', $doc)[0]);
        $this->assertSame($expected, self::code());
        clearstatcache();
        $this->assertSame(0640, fileperms(APPPATH.self::FILE) & 07777);

        // 같은 JSON 을 다시 적용하면 이미 같은 값이라 아무것도 하지 않는다. 그 뒤 파일이 바뀌면 멈춘다
        [$code, $output] = self::apply('web demoApply apply', $doc);
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('nothing to change', $output);
        file_put_contents(APPPATH.self::FILE, strtr($expected, ["'title' => '하나', 'html' => '<p>글</p>'" => "'title' => '셋', 'html' => '<p>글</p>'"]));
        $this->assertRefused('widgets[0].settings.title: "셋" -> "하나"', $doc);
        $this->assertRefused('base_hash does not match', $doc);
    }

    /** 목록을 새로 적으면 그 안의 주석이 사라진다고 줄 번호로 알린다. 새 블록은 id 를 얻는다 */
    public function testLostCommentsAreReported(): void
    {
        self::writeDemo(self::FILE, self::CODE);
        $doc = self::export('web demoApply index');
        array_unshift($doc['screen']['widgets'], ['component' => 'block.text', 'settings' => ['title' => '새 블록']]);
        [$code, $output] = self::apply('web demoApply apply', $doc);
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('comment lost : application/'.self::FILE.':14: // 첫 블록', $output);
        $widgets = (include APPPATH.self::FILE)['route']['methods']['index']['widgets'];
        $this->assertSame(['새 블록', '하나', '둘'], array_column(array_column($widgets, 'settings'), 'title'));
        $this->assertMatchesRegularExpression('/^[a-z][a-z0-9]{6}$/', $widgets[0]['id']);
        foreach (['// 파일 설명', '// 모델', '// 아직 닫아 둔다'] as $comment) $this->assertStringContainsString($comment, self::code());
    }

    /** id 없는 블록과 예전 HTML 은 그 화면의 다른 키를 고칠 때 건드리지 않고, 파일에 없던 키가 빈 값이면 적지 않는다 */
    public function testUnchangedKeysAreNotTouched(): void
    {
        self::writeDemo(self::FILE, self::CODE);
        $doc = self::export('web demoApply noid');
        $doc['screen']['seo'] = ['title' => 'x'];
        $this->assertSame(0, self::apply('web demoApply apply', $doc)[0]);
        $added = "]],\n            ], 'seo' => [\n                'title' => 'x',\n            ]],\n";
        $this->assertSame(strtr(self::CODE, ["]],\n            ]],\n" => $added]), self::code());

        // 블록을 고쳐도 손대지 않은 HTML 은 파일 값 그대로
        $doc = self::export('web demoApply noid');
        $doc['screen']['widgets'][0]['settings']['title'] = '바뀜';
        $this->assertSame(0, self::apply('web demoApply apply', $doc)[0]);
        $this->assertStringContainsString('<p onclick="x()">예전 글</p>', self::code());
    }

    public function testWrongJsonIsRefused(): void
    {
        self::writeDemo(self::FILE, self::CODE);
        $doc = self::export('web demoApply index');
        $doc['screen']['seo']['title'] = '바뀜';
        $with = function (array $over) use ($doc) { return array_replace_recursive($doc, $over); };

        foreach ([
            'format: must be' => $with(['format' => 2]),
            'file: unknown key' => $with(['file' => '/etc/passwd']),
            'base_hash: must be' => $with(['base_hash' => null]),
            'base_hash does not match' => $with(['base_hash' => str_repeat('0', 64)]),
            'platform: invalid name' => $with(['platform' => '../web']),
            'class: invalid name' => $with(['class' => '../resources/demoApply']),
            'method: invalid name' => $with(['method' => "index\n"]),
            'the JSON is for web about' => $with(['class' => 'about']),
            'no such screen' => $with(['method' => 'nope']),
            'access: a draft holds only' => $with(['screen' => ['access' => 'public']]),
            'widgets[0].component' => $with(['screen' => ['widgets' => [['component' => 'block.nope']]]]),
            'seo.title' => $with(['screen' => ['seo' => ['title' => ['a']]]]),
            'cannot be written as plain PHP' => $with(['screen' => ['seo' => ['title' => "a\0b"]]]),
        ] as $message => $wrong) $this->assertRefused($message, $wrong);

        unset($doc['base_hash']);
        $this->assertRefused('base_hash: required key is missing', $doc);
        foreach (['', '{', '[]', '"a"', "\xFF"] as $json) $this->assertSame(1, self::cli('resource_apply web demoApply apply', $json)[0], $json);
        foreach (['', 'web', 'web demoApply index', 'nope demoApply apply', 'web demo-apply apply'] as $arguments) $this->assertSame(1, self::cli('resource_apply '.$arguments, '{}')[0], $arguments);
        $this->assertSame(self::CODE, self::code());
    }

    /** 제어 문자로 화면의 글을 꾸며 내지 못한다 */
    public function testOutputIsPrintable(): void
    {
        self::writeDemo(self::FILE, self::CODE);
        $doc = self::export('web demoApply index');
        $doc['screen']["\x1b[2J\nOK"] = 1;
        $output = self::apply('web demoApply', $doc)[1];
        $this->assertStringContainsString('?[2J?OK', $output);
        $doc = self::export('web demoApply index');
        $doc['screen']['seo']['title'] = "a\x1b[2J\u{202E}\u{9B}b";
        $output = self::apply('web demoApply', $doc)[1];
        $this->assertStringContainsString('change : ', $output);
        $this->assertSame(0, preg_match('/[\x00-\x09\x0B-\x1F\x{7F}-\x{9F}\x{202E}]/u', $output));
    }

    public function testProductionIsRefused(): void
    {
        self::writeDemo(self::FILE, self::CODE);
        $doc = self::export('web demoApply index');
        $doc['screen']['seo']['title'] = '바뀜';
        foreach ([' apply', ''] as $mode) {
            [$code, $output] = self::cli('resource_apply web demoApply'.$mode, json_encode($doc), 'production');
            $this->assertSame(1, $code);
            $this->assertStringContainsString('cannot be changed in production', $output);
        }
        $this->assertSame(self::CODE, self::code());
    }

    /** 계산하는 값은 바꾸지 않는다. 다른 키의 계산하는 값은 그대로 남는다 */
    public function testComputedValues(): void
    {
        self::writeDemo(self::FILE, strtr(self::CODE, ["['USR000']" => "ENVIRONMENT ? ['USR000'] : 'public'", "'<p>글</p>'" => "'<p>'.'글</p>'"]));
        $screen = Page_draft::fromMethod((include APPPATH.self::FILE)['route']['methods']['index']);
        $doc = ['format' => 1, 'platform' => 'web', 'class' => 'demoApply', 'method' => 'index', 'base_hash' => Page_draft::hash($screen), 'screen' => ['seo' => ['title' => '바뀜']] + $screen];
        $this->assertRefused('widgets has a computed value', $doc);

        file_put_contents(APPPATH.self::FILE, $code = strtr(self::CODE, ["['USR000']" => "ENVIRONMENT ? ['USR000'] : 'public'"]));
        $doc = self::export('web demoApply index');
        $doc['screen']['seo']['title'] = '바뀜';
        $this->assertSame(0, self::apply('web demoApply apply', $doc)[0]);
        $this->assertSame(strtr($code, ["'제목'" => "'바뀜'"]), self::code());
    }

    /** 키 하나만 고칠 수 없게 적힌 화면은 화면 전체를 새로 적지 않고 거부한다 */
    public function testScreenIsNeverRewrittenAsAWhole(): void
    {
        self::writeDemo(self::FILE, strtr(self::CODE, ["'access' => ['USR000'],   //" => "'access' => 'public', 'access' => ['USR000'],   //"]));
        $doc = self::export('web demoApply index');
        $doc['screen']['seo']['title'] = '바뀜';
        $this->assertRefused('route.methods.index is written in a form that cannot be changed key by key', $doc);
    }

    /** 심볼릭 링크 너머의 파일은 바꾸지 않는다 */
    public function testSymbolicLinkIsRefused(): void
    {
        self::writeDemo('cache/demo_apply_target.php', self::CODE);
        symlink(APPPATH.'cache/demo_apply_target.php', APPPATH.self::FILE);
        self::$demoFiles[] = APPPATH.self::FILE;
        $doc = self::export('web demoApply index');
        $doc['screen']['seo']['title'] = '바뀜';
        $this->assertRefused('is behind a symbolic link', $doc);
        $this->assertTrue(is_link(APPPATH.self::FILE));
    }

    /** 접근 변화는 뒤쪽 값만 달라도, 탭의 등급 제한이어도 알린다 */
    public function testAccessChangesAreNotMissed(): void
    {
        $grades = array_map(function ($n) { return sprintf('USR%03d', $n); }, range(0, 19));
        self::writeDemo(self::FILE, "<?php\nreturn ".var_export([
            'route' => ['methods' => ['index' => ['category' => 'form', 'type' => 'page', 'access' => $grades]]],
            'form' => [['field' => 'subject', 'label' => 'a', 'tab' => 'private']],
            'tabs' => ['private' => ['label' => '관리', 'user_cd' => ['USR000']]],
            'methods' => ['index' => ['tabs' => ['private' => ['label' => '관리', 'user_cd' => ['USR000']]]]],
        ], true).";\n");
        $doc = self::export('web demoApply');
        $doc['resource']['route']['methods']['index']['access'][19] = 'USR099';
        $doc['resource']['tabs']['private']['user_cd'] = [];
        unset($doc['resource']['methods']['index']['tabs']['private']['user_cd']);
        [, $output] = self::apply('web demoApply', $doc);
        $this->assertStringContainsString('!! ACCESS : route.methods.index: opens to changed', $output);
        $this->assertStringContainsString('!! ACCESS : tabs.private.user_cd: ["USR000"] -> []', $output);
        $this->assertStringContainsString('!! ACCESS : methods.index.tabs.private.user_cd: ["USR000"] -> none', $output);
    }

    /** 리소스 전체: 바뀐 설정만 고치고, JSON 에 없는 설정은 남기고, 접근이 달라지면 눈에 띄게 알린다 */
    public function testResource(): void
    {
        self::writeDemo(self::FILE, self::CODE);
        $doc = self::export('web demoApply');
        unset($doc['resource']['model']);
        $doc['resource']['route']['methods']['index']['access'] = 'public';
        $doc['resource']['route']['methods']['edit'] = ['category' => 'form', 'type' => 'page', 'access' => 'member'];
        $doc['resource']['form'] = [];
        $doc['resource']['methods'] = ['edit' => ['form' => [['field' => 'subject', 'label' => 'a']]]];
        $expected = strtr(self::CODE, [
            "['USR000']" => "'public'",
            "            ]],\n        ],\n    ],\n" => "            ]],\n            'edit' => [\n                'category' => 'form',\n                'type' => 'page',\n                'access' => 'member',\n            ],\n        ],\n    ],\n"
                ."    'methods' => [\n        'edit' => [\n            'form' => [\n                [\n                    'field' => 'subject',\n                    'label' => 'a',\n                ],\n            ],\n        ],\n    ],\n",
        ]);
        foreach (['', ' apply'] as $mode) {
            [$code, $output] = self::apply('web demoApply'.$mode, $doc);
            $this->assertSame(0, $code, $output);
            $this->assertStringContainsString('!! ACCESS : route.methods.index: opens to ["USR000"] -> "public"', $output);
            $this->assertStringContainsString('!! ACCESS : route.methods.edit: opens to no screen -> "member"', $output);
            $this->assertStringContainsString('form: empty and not in the file - not written', $output);
            $this->assertStringContainsString('model: not in the JSON - left as it is', $output);
        }
        $this->assertSame($expected, self::code());

        $doc = self::export('web demoApply');
        foreach ([
            'nope: unknown key' => ['nope' => []],
            'route: must be an array' => ['route' => 'x'],
            'methods.edit.public: unknown key' => ['methods' => ['edit' => ['public' => []]]],
            'methods.gone.form: no such method in the route' => ['methods' => ['gone' => ['form' => [['field' => 'a']]]]],
            'the result has errors' => ['public' => ['model' => 'Model_Article', 'fields' => 'x']],
        ] as $message => $over) $this->assertRefused($message, ['resource' => array_replace($doc['resource'], $over)] + $doc);
    }

    /** 받은 JSON 의 함수·규칙 이름은 허용 목록에 있는 것만 적는다 (빌더-264, resources.md 6-1장). 목록은 JSON 으로 바꿀 수 없고 프로젝트 파일에 적는다 */
    public function testCallablesOutsideTheListAreRefused(): void
    {
        $option = function (string $type, string $method, array $params = []): array { return ['option_type' => $type, 'option_data' => ['model' => 'Model_Article', 'method' => $method, 'params' => $params], 'render' => ['id' => 'article_id', 'text' => 'subject']]; };
        self::writeDemo(self::FILE, "<?php\nreturn ".var_export([
            'route' => ['methods' => ['index' => ['category' => 'form', 'type' => 'page', 'access' => ['USR000']]]],
            'form' => [['field' => 'subject', 'label' => 'a', 'rules' => 'trim|required', 'option_attributes' => $option('custom', 'get_lang_options', ['a', ['Y']])]],
        ], true).";\n");
        $doc = self::export('web demoApply');
        $with = function (array $over) use ($doc): array { return array_replace_recursive($doc, ['resource' => $over]); };
        foreach ([
            "'phpversion' is not in the allowed functions" => $with(['form' => [['option_attributes' => ['option_data' => ['method' => 'phpversion']]]]]),
            "'PhpVersion' is not in the allowed rules" => $with(['form' => [['rules' => 'trim|PhpVersion']]]),
            "'phpversion' is not in the allowed rules" => $with(['form' => [['rules' => 'trim|phpversion']]]),
            "'requird' is not in the allowed rules" => $with(['form' => [['rules' => 'trim|requird']]]),
            "'callback_logging' is not in the allowed rules" => $with(['form' => [['rules' => 'callback_logging[a]']]]),
            "'set_rules' is not in the allowed rules" => $with(['form' => [['rules' => 'set_rules']]]),
            "invalid rule '\\phpversion'" => $with(['form' => [['rules' => '\\phpversion']]]),
            "invalid rule 'do_nothing[?phpversion[x]'" => $with(['form' => [['rules' => "do_nothing[\nphpversion[x]"]]]),
            "'truncate' is not in the allowed model_methods" => $with(['form' => [['option_attributes' => $option('model', 'truncate')]]]),
            "'delFileData' is not in the allowed controller_methods" => $with(['form' => [['option_attributes' => $option('method', 'delFileData')]]]),
            "perform: 'delFileData' is not in the allowed controller_methods" => $with(['route' => ['methods' => ['index' => ['properties' => ['perform' => 'delFileData']]]]]),
            "form_demo_apply_index_config [0].rules: 'phpversion'" => $with(['methods' => ['index' => ['form' => [['field' => 'subject', 'rules' => 'phpversion']]]]]),
            // 표·모델·칸과 화면 함수 (빌더-270)
            "'user_token' is not in the allowed tables" => $with(['form' => [['option_attributes' => ['option_type' => 'db', 'option_data' => ['table' => 'user_token']]]]]),
            "'Model_User' is not in the allowed web_models" => $with(['form' => [['option_attributes' => ['option_type' => 'model', 'option_data' => ['model' => 'Model_User', 'method' => 'getList', 'params' => null]]]]]),
            "'join' is not allowed in params" => $with(['form' => [['option_attributes' => $option('model', 'getList', ['join' => ['table' => 'user', 'matches' => ['user_id' => 'user_id']]])]]]),
            "'(select 1)' is not a plain column name" => $with(['form' => [['option_attributes' => $option('model', 'getList', ['where' => ['(select 1)' => 1]])]]]),
            "'user.password' looks like personal or secret data" => $with(['form' => [['option_attributes' => ['render' => ['text' => 'user.password']] + $option('model', 'getList')]]]),
            "'user_token.token' is not in the allowed rule_columns" => $with(['form' => [['rules' => 'is_unique[user_token.token]']]]),
            "'Model_Order' is not in the allowed public_models" => $with(['public' => ['model' => 'Model_Order', 'where' => ['order_id' => 1], 'fields' => ['order_id']]]),
            "onload: 'eval' is not in the allowed screen_functions" => $with(['form' => [['option_attributes' => ['onload' => 'eval']]]]),
            "'data-option-onload' is written by the builder" => $with(['form' => [['attributes' => ['data-option-onload' => 'eval']]]]),
            "buttons.x.action: 'fetch' is not in the allowed screen_functions" => $with(['route' => ['methods' => ['index' => ['buttons' => ['x' => ['action' => 'fetch']]]]]]),
            // 화면이 부르거나 여는 주소 (빌더-281)
            'option_data.method: only get is allowed' => $with(['form' => [['option_attributes' => ['option_type' => 'api', 'option_data' => ['url' => 'api/users', 'method' => 'post']]]]]),
            '"https://example.com/a" is not allowed as a request address' => $with(['form' => [['form_attributes' => ['change_after' => ['callback' => 'onChangeTriggerSelect', 'params' => ['target' => 'subject', 'url' => 'https://example.com/a']]]]]]),
            "onload: 'afterSelectColumnChange' is not in the allowed screen_functions" => $with(['form' => [['option_attributes' => ['onload' => 'afterSelectColumnChange']]]]),
            "readApi: 'users' is not in the allowed read_apis" => $with(['route' => ['methods' => ['index' => ['properties' => ['readApi' => 'users']]]]]),
            '"javascript:alert(1)" is not allowed as a link' => $with(['list' => [['field' => 'subject', 'onclick' => ['kind' => 'view', 'attrs' => ['href' => 'javascript:alert(1)']]]]]),
            "'formaction' is not allowed" => $with(['form' => [['attributes' => ['formaction' => '/a']]]]),
            'form_text: becomes HTML as it is' => $with(['form' => [['form_text' => '<a href="/admin/auth/logout">a</a>']]]),
            'custom_callables: unknown key' => $with(['custom_callables' => ['functions' => ['phpversion']]]),
        ] as $message => $wrong) {
            $this->assertRefused($message, $wrong, 'web demoApply');
            $this->assertRefused($message, $wrong);
        }

        // 개발자가 적어 둔 이름은 resource_check 를 실패시키지 않지만, JSON 이 그 인자를 바꾸는 것도 막는다
        file_put_contents(APPPATH.self::FILE, strtr(self::code(), ["'get_lang_options'" => "'get_demo_options'"]));
        $check = self::cli('resource_check web')[1];
        $this->assertMatchesRegularExpression("/^warning form_demo_apply_config .*'get_demo_options' is not in the allowed functions/m", $check);
        $this->assertDoesNotMatchRegularExpression('/^error .*demo_?apply/mi', $check);
        $doc = self::export('web demoApply');
        $doc['resource']['form'][0]['option_attributes']['option_data']['params'] = ['b', ['N']];
        $this->assertRefused("'get_demo_options' is not in the allowed functions", $doc);
        // 화면 하나의 JSON 은 폼을 바꿀 수 없으므로 그 이름에 막히지 않는다
        $screen = self::export('web demoApply index');
        $screen['screen']['seo'] = ['title' => '바뀜'];
        [$code, $output] = self::apply('web demoApply', $screen);
        $this->assertSame(0, $code, $output);

        // 프로젝트의 목록에 적으면 받는다
        $file = APPPATH.'config/extra/custom_callables.php';
        $this->backup[$file] = file_get_contents($file);
        file_put_contents($file, str_replace("'functions' => []", "'functions' => ['get_demo_options']", $this->backup[$file]));
        [$code, $output] = self::apply('web demoApply apply', $doc);
        $this->assertSame(0, $code, $output);
        $this->assertSame(['b', ['N']], (include APPPATH.self::FILE)['form'][0]['option_attributes']['option_data']['params']);
    }

    /** 분할형: 여러 파일을 고치고, 없던 설정은 종류별 파일 끝에 적는다(파일이 없으면 만든다). 다른 리소스와 주석은 그대로다 */
    public function testSplitResource(): void
    {
        $route = APPPATH.'config/extra/web/web_route_config.php';
        $form = APPPATH.'config/extra/web/web_form_config.php';
        $filter = APPPATH.'config/extra/web/web_filter_config.php';
        $this->assertFileDoesNotExist($filter);
        $routeCode = $this->backup[$route]."\n\$config['route_config']['demoApply'] = [\n    'methods' => [\n        'list' => ['category' => 'list', 'type' => 'table', 'access' => 'member'], // 목록\n    ],\n];\n";
        $formCode = $this->backup[$form]."\n// 폼\n\$config['form_demo_apply_config'] = [\n    ['field' => 'subject', 'label' => 'a'], // 제목\n];\n";
        file_put_contents($route, $routeCode);
        file_put_contents($form, $formCode);

        $doc = self::export('web demoApply');
        $doc['resource']['route']['methods']['list']['access'] = ['USR000'];
        $doc['resource']['form'][0]['label'] = 'b';
        $doc['resource']['filter'] = ['filters' => [['field' => 'subject', 'type' => 'text']]];
        $doc['resource']['methods'] = ['list' => ['form' => [['field' => 'content']]]];
        [$code, $output] = self::apply('web demoApply apply', $doc);
        $this->assertSame(0, $code, $output);
        $this->assertSame(strtr($routeCode, ["'access' => 'member'], // 목록" => "'access' => [\n            'USR000',\n        ]], // 목록"]), file_get_contents($route));
        $this->assertSame(strtr($formCode, ["'label' => 'a'], // 제목" => "'label' => 'b'], // 제목"])
            ."\n// demoApply: resource_apply 로 더함\n\$config['form_demo_apply_list_config'] = [\n    [\n        'field' => 'content',\n    ],\n];\n", file_get_contents($form));
        $this->assertFileExists($filter);
        $after = self::export('web demoApply');
        $this->assertSame($doc['resource']['filter'], $after['resource']['filter']);
        $this->assertSame($doc['resource']['methods'], $after['resource']['methods']);

        // 화면 하나도 route 문장 안의 그 자리만 고친다
        $before = file_get_contents($route);
        $screen = self::export('web demoApply list');
        $screen['screen']['seo'] = ['title' => '목록'];
        $this->assertSame(0, self::apply('web demoApply apply', $screen)[0]);
        $this->assertSame(strtr($before, ["            'USR000',\n        ]]" => "            'USR000',\n        ], 'seo' => [\n            'title' => '목록',\n        ]]"]), file_get_contents($route));

        $after = self::export('web demoApply');
        $after['resource']['nav'] = ['title' => 'x'];
        [$code, $output] = self::apply('web demoApply apply', $after);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('nav can be written only in a merged file', $output);
    }

    /** 사이트 공통 모양(_site, 빌더-232): 바뀐 값만 두 파일에. 주석과 나머지는 바이트까지 그대로다 */
    public function testSiteLook(): void
    {
        $files = ['theme' => APPPATH.'config/extra/web/web_theme_config.php', 'nav' => APPPATH.'config/extra/web/web_nav_config.php'];
        $codes = array_map('file_get_contents', $files);
        $read = function () use ($files): array { return array_map('file_get_contents', $files); };
        $doc = self::export('web _site');
        $this->assertSame(['format', 'platform', 'base_hash', 'site'], array_keys($doc));
        [$code, $output] = self::apply('web _site apply', $doc);
        $this->assertSame([0, true, $codes], [$code, strpos($output, 'nothing to change') !== false, $read()], $output);

        $doc['site']['theme']['color']['primary'] = '#aa3300';
        $doc['site']['nav']['menu']['align'] = 'start';
        [$code, $output] = self::apply('web _site', $doc);
        $this->assertSame([0, $codes], [$code, $read()], $output);
        $this->assertStringContainsString('theme.color.primary: "#5055d8" -> "#aa3300"', $output);
        [$code, $output] = self::apply('web _site apply', $doc);
        $this->assertSame(0, $code, $output);
        $this->assertSame(['theme' => str_replace("'primary' => '#5055d8'", "'primary' => '#aa3300'", $codes['theme']), 'nav' => str_replace("'align' => 'end'", "'align' => 'start'", $codes['nav'])], $read());

        // 파일이 그 뒤에 바뀌었다
        $doc['site']['theme']['color']['text'] = '#111111';
        [$code, $output] = self::apply('web _site apply', $doc);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('base_hash does not match', $output);

        // 한 설정만 받으면 다른 것은 두고, 대비가 모자라면 알리기만 한다
        $doc = self::export('web _site');
        unset($doc['site']['nav']);
        $doc['site']['theme']['color']['text'] = '#cccccc';
        [$code, $output] = self::apply('web _site apply', $doc);
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('new warning: theme.color.text: contrast', $output);
        $this->assertStringContainsString("'align' => 'start'", $read()['nav']);
    }

    public function testSiteLookRefusals(): void
    {
        $file = APPPATH.'config/extra/web/web_nav_config.php';
        $code = str_replace("['text' => '소개', 'url' => '/about'],\n            ['text' => '로그인'", "['text' => '소개', 'url' => '/about', 'access' => 'member'],\n            ['text' => '로그인'", file_get_contents($file));
        file_put_contents($file, $code);
        $doc = self::export('web _site');
        $change = function (callable $edit) use ($doc): array { $edit($doc); return $doc; };
        foreach ([
            'theme.color.primary' => $change(function (&$d) { $d['site']['theme']['color']['primary'] = '#fff;}</style>'; }),
            'nav.menu.links[1]: access' => $change(function (&$d) { unset($d['site']['nav']['menu']['links'][1]['access']); }),
            'theme.color.text: required key is missing' => $change(function (&$d) { unset($d['site']['theme']['color']['text']); }),
            'route: a site draft holds only' => $change(function (&$d) { $d['site']['route'] = []; }),
            'class: unknown key' => $change(function (&$d) { $d['class'] = 'home'; }),
        ] as $message => $bad) {
            [$status, $output] = self::apply('web _site apply', $bad);
            $this->assertSame([1, $code], [$status, file_get_contents($file)], $message);
            $this->assertStringContainsString($message, $output);
        }
        $this->assertSame(1, self::apply('web home apply', $doc)[0], '다른 이름으로 적용');
        $this->assertSame(1, self::cli('resource_apply web _site apply', json_encode($doc), 'production')[0]);

        // 계산하는 설정: 내보내기에서 빠지고, 보내면 자리와 함께 거부한다. 토큰은 된다
        file_put_contents($file, $code = "<?php\n\$config['web_nav_config'] = ['menu' => ['logo' => getenv('X') ?: '']];\n");
        [$status, $output] = self::apply('web _site apply', $doc);
        $this->assertSame([1, $code], [$status, file_get_contents($file)]);
        $this->assertStringContainsString('web_nav_config.php:2: web_nav_config has a computed value', $output);
        $doc = self::export('web _site');
        $this->assertSame(['theme'], array_keys($doc['site']));
        $doc['site']['theme']['color']['primary'] = '#aa3300';
        $this->assertSame([0, $code], [self::apply('web _site apply', $doc)[0], file_get_contents($file)]);
    }
}
