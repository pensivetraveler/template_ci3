<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/PageCli.php';
require_once __DIR__.'/../support/DemoResource.php';

/**
 * module/cli resource_create (빌더-291, docs/builder/resources.md 16장): 새 리소스의 JSON 으로 통합형 파일과 컨트롤러를 만든다.
 * 있는 이름은 거부하고, JSON 이 무엇을 적어도 시스템 관리자만 열고, 실패하면 아무 파일도 남지 않는다
 */
class ResourceCreateCliTest extends ApiTestCase
{
    use PageCli;
    use DemoResource;

    private const FOLDERS = ['config/extra/admin', 'config/extra/admin/resources', 'config/extra/web', 'config/extra/web/resources', 'controllers/admin', 'controllers/web', 'controllers/api', 'models'];

    private array $before = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->before = self::files();
    }

    protected function tearDown(): void
    {
        self::removeDemo();
        $left = self::temporaryFiles();
        foreach (self::files() as $folder => $files) foreach (array_diff($files, $this->before[$folder]) as $file) unlink(APPPATH."{$folder}/{$file}");
        $this->assertSame([], $left, '임시 파일이 남았다');
    }

    private static function files(): array
    {
        clearstatcache();
        return array_combine(self::FOLDERS, array_map(function (string $folder): array { return scandir(APPPATH.$folder); }, self::FOLDERS));
    }

    private static function create(string $flag, string $class, array $resource, string $mode = 'apply', array $doc = [], string $env = 'development'): array
    {
        $doc += ['format' => 1, 'platform' => $flag, 'class' => $class, 'resource' => $resource];
        return self::cli(trim("resource_create {$flag} {$class} {$mode}"), $env, [], json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    private function assertRefused(string $message, array $result, string $name = ''): void
    {
        [$code, $output] = $result;
        $this->assertSame(1, $code, $name.$message.$output);
        $this->assertStringContainsString($message, $output, $name);
        $this->assertSame($this->before, self::files(), $name);
    }

    private static function export(string $flag, string $class): array
    {
        [$code, $output] = self::cli("resource_export {$flag} {$class}");
        self::assertSame(0, $code, $class);
        return json_decode($output, true, 512, JSON_THROW_ON_ERROR)['resource'];
    }

    private static function adminResource(): array
    {
        return [
            'route' => [
                'category' => 'page', 'type' => 'page', 'subtype' => 'base',
                'properties' => ['baseMethod' => 'list'],
                'methods' => [
                    'list' => ['category' => 'list', 'type' => 'table', 'subtype' => 'datatable', 'properties' => ['formExist' => false]],
                    'add' => ['category' => 'form', 'type' => 'base', 'subtype' => 'base', 'mode' => 'create'],
                    'edit' => ['category' => 'form', 'type' => 'base', 'subtype' => 'base', 'mode' => 'update'],
                ],
            ],
            'nav' => ['icon' => 'ri-file-line', 'title' => '계약 관리', 'order' => 2],
            'form' => [
                ['field' => 'demo_id', 'label' => '번호', 'rules' => 'trim|required_mod[update]', 'type' => 'hidden', 'subtype' => 'identifier'],
                ['field' => 'title', 'label' => '제목', 'rules' => 'trim|required|max_length[50]', 'type' => 'text', 'subtype' => 'base'],
            ],
            'list' => [['field' => 'title', 'label' => '제목', 'type' => 'text']],
            'filter' => [],
            'methods' => ['add' => ['form' => [['field' => 'title', 'label' => '제목', 'rules' => 'trim|required', 'type' => 'text', 'subtype' => 'base']]]],
            'model' => 'Model_Demo_New',
        ];
    }

    private static function webResource($access = 'public'): array
    {
        return ['route' => [
            'category' => 'page', 'type' => 'page', 'subtype' => 'base',
            'methods' => ['index' => [
                'category' => 'blank', 'access' => $access, 'seo' => ['title' => '행사'],
                'widgets' => [['id' => 'a1', 'component' => 'block.text', 'settings' => ['title' => '행사 안내', 'level' => 'h1']]],
            ]],
        ]];
    }

    private static function get(ApiClient $client, string $path): ApiResponse
    {
        return $client->request('GET', $path, [], [], ['X-Requested-With: none']);
    }

    public function testAdminResource(): void
    {
        $resource = self::adminResource();
        [$code, $dry] = self::create('admin', 'demoNew', $resource, '');
        $this->assertSame(0, $code, $dry);
        $this->assertStringContainsString('dry run', $dry);
        $this->assertSame($this->before, self::files(), '쓰라고 하지 않으면 만들지 않는다');

        [$code, $output] = self::create('admin', 'demoNew', $resource);
        $this->assertSame(0, $code, $output);
        $this->assertStringStartsWith(explode('dry run', $dry)[0], $output, '만들 때의 알림은 미리 본 것과 같다');
        foreach ([
            '!! ACCESS : nav.isSuper: the JSON does not say it - written as true', '!! ACCESS : model: none -> "Model_Demo_New"',
            'create : application/controllers/admin/DemoNew.php', 'create : application/config/extra/admin/resources/demoNew.php',
            'application/models/Model_Demo_New.php', 'application/controllers/api/DemoNew.php', "'isSuper' 를 지우고",
        ] as $text) $this->assertStringContainsString($text, $output);
        $files = [APPPATH.'config/extra/admin/resources/demoNew.php', APPPATH.'controllers/admin/DemoNew.php'];
        foreach ($files as $file) $this->assertSame(0644, fileperms($file) & 07777);
        $this->assertStringNotContainsString('제목', file_get_contents($files[1]), '컨트롤러에는 JSON 의 글자가 없다');

        $resource['nav']['isSuper'] = true;
        $this->assertSame($resource, include $files[0]);
        $this->assertSame($resource, self::export('admin', 'demoNew'));
        [$code, $check] = self::cli('resource_check admin');
        $this->assertSame(0, $code, $check);
        $this->assertStringNotContainsString('controllers/admin/DemoNew.php not found', $check);
        $this->assertDoesNotMatchRegularExpression('/^error/m', $check);

        // 시스템 관리자만 연다. 메뉴를 DB 에 넣고 권한을 주기 전에는 다른 관리자도 못 연다
        $page = self::get($this->systemAdmin(), '/admin/demoNew/list');
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString('/admin/api/demoNew', str_replace('\\/', '/', $page->body));
        $visitors = [new ApiClient()];
        foreach (['USR001', 'USR002', 'USR010'] as $grade) $visitors[] = $this->login(self::makeUser($grade)[0]);
        foreach ($visitors as $index => $visitor) foreach (['', '/list', '/add', '/fragment/list'] as $path) {
            $page = self::get($visitor, '/admin/demoNew'.$path);
            $this->assertStringNotContainsString('/api/demoNew', str_replace('\\/', '/', $page->body), $index.$path);
        }

        // 다시 만들 수 없다
        $this->before = self::files();
        $this->assertRefused('already exists', self::create('admin', 'demoNew', $resource));
        $this->assertRefused('already exists', self::create('admin', 'demonew', $resource));
        $this->assertRefused("the settings of 'demoNew' already exist", self::create('admin', 'demo_new', $resource));
        $this->before = array_map(function (array $files): array { return array_values(array_diff($files, ['demoNew.php', 'DemoNew.php'])); }, $this->before);
    }

    /** 화면의 제목은 메뉴 이름이다(경로 표시·폼 카드·엑셀 올리기). 이름은 컨트롤러에 적히지 않고 화면에서 이스케이프된다 */
    public function testTitleComesFromTheMenu(): void
    {
        $resource = self::adminResource();
        $resource['nav']['title'] = '계약 <b>관리';
        $resource['route']['methods']['excel'] = ['category' => 'excel'];
        [$code, $output] = self::create('admin', 'demoNew', $resource);
        $this->assertSame(0, $code, $output);
        $code = file_get_contents(APPPATH.'controllers/admin/DemoNew.php');
        $this->assertStringNotContainsString('계약', $code);
        $this->assertStringNotContainsString('titleList', $code);

        $admin = $this->systemAdmin();
        foreach (['list' => '', 'add' => '계약 &lt;b&gt;관리 등록</h5>', 'excel' => '계약 &lt;b&gt;관리 엑셀 업로드</h5>'] as $method => $heading) {
            $page = self::get($admin, "/admin/demoNew/{$method}");
            $this->assertSame(200, $page->status, $method);
            preg_match('/<ol class="breadcrumb.*?<\/ol>/s', $page->body, $trail);
            $this->assertStringContainsString("<a href='#' class='pe-2'>계약 &lt;b&gt;관리</a>", $trail[0] ?? '', $method);
            $this->assertStringContainsString($heading, $page->body, $method);
            $this->assertStringNotContainsString('계약 <b>', $page->body, $method);
        }

        // 볼 수 없는 기준 화면의 메뉴 이름 대신, 이 화면을 열게 한 메뉴의 이름
        self::$demoClasses[] = 'demoNew';
        self::addDemoMenu('demoNew');
        self::addDemoMenu('demoNew', 'excel');
        // 화면은 메뉴의 이름을 파일 캐시에서 읽는다 (addDemoMenu)
        $cache = unserialize(file_get_contents(APPPATH.'cache/menu_done'));
        foreach ($cache['data'] as &$menu) if($menu['class'] === 'demoNew') $menu['title'] = $menu['method'] === 'index' ? '숨은 메뉴' : '보이는 메뉴';
        unset($menu);
        file_put_contents(APPPATH.'cache/menu_done', serialize($cache));
        self::grant('USR002', 'demoNew', '111111', 'excel');
        TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = 'USR002' AND menu_id = ".self::menuId('demoNew'));
        [$id] = self::makeUser('USR002');
        $page = self::get($this->login($id), '/admin/demoNew/add');
        $this->assertSame(200, $page->status, substr($page->body, 0, 300));
        $this->assertStringContainsString('보이는 메뉴 등록</h5>', $page->body);
        $this->assertStringNotContainsString('숨은 메뉴', $page->body);

        // 메뉴가 없는 리소스는 클래스 이름, 제목을 적은 컨트롤러는 그 제목
        unset($resource['nav']);
        $this->assertSame(0, self::create('admin', 'demoOther', $resource)[0]);
        $this->assertStringContainsString("class='pe-2'>DemoOther</a>", self::get($admin, '/admin/demoOther/list')->body);
        self::makeDemo('demoOld', ['nav' => ['title' => '새 이름']] + self::adminResource());
        $page = self::get($admin, '/admin/demoOld/list')->body;
        $this->assertStringContainsString("class='pe-2'>Demo</a>", $page);
        $this->assertStringNotContainsString("class='pe-2'>새 이름", $page);
    }

    /** 통계 카드의 조건은 표에 있는 칸만. 만들 때도 적용할 때도 쓰기 전에 거부한다 */
    public function testWidgetWhereNeedsARealColumn(): void
    {
        $with = function (array $where): array {
            $resource = self::adminResource();
            $resource['route']['methods']['board'] = ['category' => 'blank', 'widgets' => [['id' => 'a1', 'component' => 'block.stat', 'settings' => ['resource' => 'articles', 'where' => $where]]]];
            return $resource;
        };
        $this->assertRefused("where.open: 'open' is not a column of Model_Article", self::create('admin', 'demoNew', $with(['open' => 'Y'])));
        $this->assertRefused('cannot be a condition', self::create('admin', 'demoNew', $with(['password' => 'Y'])));
        [$code, $output] = self::create('admin', 'demoNew', $with(['open_yn' => 'Y']));
        $this->assertSame(0, $code, $output);

        $doc = json_decode(self::cli('resource_export admin demoNew')[1], true, 512, JSON_THROW_ON_ERROR);
        $file = APPPATH.'config/extra/admin/resources/demoNew.php';
        $before = file_get_contents($file);
        foreach (['open' => 1, 'parent_id' => 1, 'subject' => 0, 'password' => 1] as $field => $expected) {
            $doc['resource']['route']['methods']['board']['widgets'][0]['settings']['where'] = [$field => 'Y'];
            [$code, $output] = self::cli('resource_apply admin demoNew', 'development', [], json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
            $this->assertSame($expected, $code, $field.$output);
        }
        $this->assertSame($before, file_get_contents($file));
    }

    /** 문서의 보기는 그대로 만들 수 있다 */
    public function testDocumentExample(): void
    {
        preg_match('/^## 15\..*?```json\n(.*?)```/ms', file_get_contents(FCPATH.'docs/builder/resources.md'), $example);
        [$code, $output] = self::cli('resource_create admin contracts', 'development', [], $example[1]);
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('application/models/Model_Contract.php', $output);
    }

    /** 공개라고 적어도 닫고, 바꾼 것을 알린다 */
    public function testWebResourceIsClosed(): void
    {
        $resource = self::webResource();
        // 코드 같은 글자도 값일 뿐이다
        $title = "'];} exit(9); /* \"\$x\" <?php exit(9); ?> <b>\\";
        $resource['route']['methods']['index']['seo']['title'] = $title;
        $resource['route']['properties'] = ['allowNoLogin' => true];
        $resource['route']['methods']['more'] = ['category' => 'blank', 'widgets' => $resource['route']['methods']['index']['widgets']];
        [$code, $output] = self::create('web', 'demoNew', $resource);
        $this->assertSame(0, $code, $output);
        foreach ([
            '!! ACCESS : route.methods.index.access: the JSON asks for "public" - written as ["USR000"]',
            '!! ACCESS : route.methods.more.access: the JSON does not say it - written as ["USR000"]',
            '!! ACCESS : route.properties.allowNoLogin: the JSON asks for true - written as false',
        ] as $text) $this->assertStringContainsString($text, $output);

        $resource['route']['properties']['allowNoLogin'] = false;
        $resource['route']['methods']['index']['access'] = $resource['route']['methods']['more']['access'] = ['USR000'];
        $this->assertSame($resource, self::export('web', 'demoNew'));
        $this->assertSame(0, self::cli('resource_check web')[0]);
        $this->assertStringNotContainsString('exit(9)', file_get_contents(APPPATH.'controllers/web/DemoNew.php'));

        $visitors = [new ApiClient()];
        foreach (['USR001', 'USR010'] as $grade) $visitors[] = $this->login(self::makeUser($grade)[0]);
        foreach ($visitors as $visitor) foreach (['/demoNew', '/demoNew/more', '/demoNew/add'] as $path) {
            $page = self::get($visitor, $path);
            $this->assertNotSame(200, $page->status, $path);
            $this->assertStringNotContainsString('행사 안내', $page->body);
        }
        foreach (['/demoNew', '/demoNew/more'] as $path) {
            $page = self::get($this->systemAdmin(), $path);
            $this->assertSame(200, $page->status, $path);
            $this->assertStringContainsString('행사 안내', $page->body);
        }
    }

    public function testEveryAccessValueIsClosed(): void
    {
        foreach (['guest', 'member', ['USR000', 'USR010'], [], null] as $access) {
            $output = self::create('web', 'demoNew', self::webResource($access), '')[1];
            $this->assertStringContainsString('route.methods.index: opens to no screen -> ["USR000"]', $output);
        }
        $this->assertStringNotContainsString('the JSON', self::create('web', 'demoNew', self::webResource(['USR000']), '')[1], '이미 닫힌 값은 그대로다');
    }

    /** 알림에는 접근에 관한 것만 남는다. 이름의 기본값과 다른 mode 와 화면을 여는 다른 키는 남는다 */
    public function testAccessLinesAreOnlyAboutAccess(): void
    {
        $resource = self::adminResource();
        $resource['route']['properties'] += ['noIndex' => true, 'allows' => ['list', 'add', 'edit', 'send']];
        $resource['route']['methods']['list'] += ['layout' => ['allowed' => ['modal']], 'actions' => ['view' => false]];
        $resource['route']['methods']['list']['properties']['checkOwner'] = true;
        $resource['route']['methods']['send'] = ['category' => 'action', 'mode' => 'delete', 'properties' => ['perform' => 'getClassList']];
        $resource['route']['methods']['view'] = ['category' => 'view', 'type' => 'page', 'mode' => 'read'];
        // 화면 이름이 layout 이어도 배치로 보지 않는다
        $resource['route']['methods']['layout'] = ['category' => 'blank', 'actions' => ['view' => false]];
        // 등록 화면을 읽기 권한으로 여는 것
        $resource['route']['methods']['write'] = ['category' => 'form', 'type' => 'base', 'mode' => 'read'];
        [$code, $output] = self::create('admin', 'demoNew', $resource, '');
        $this->assertSame(0, $code, $output);
        preg_match_all('/^  !! ACCESS : (\S+?):/m', $output, $lines);
        $names = $lines[1];
        sort($names);
        $this->assertSame(['model', 'nav.isSuper', 'nav.isSuper', 'route.methods.layout', 'route.methods.list.actions', 'route.methods.list.properties.checkOwner', 'route.methods.send.mode', 'route.methods.send.properties.perform', 'route.methods.write.mode', 'route.properties.allows'], $names, $output);
        $this->assertStringContainsString('change : route.methods.add: added', $output, '뺀 값은 change 줄에 있다');
    }

    /** 관리자 화면을 로그인 없이 여는 길: allowNoLogin 과 그 기본값(subtype auth) */
    public function testAdminScreenNeedsLogin(): void
    {
        $resource = self::adminResource();
        unset($resource['nav']);
        $resource['route']['subtype'] = 'auth';
        [$code, $output] = self::create('admin', 'demoNew', $resource);
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('allowNoLogin: the JSON does not say it - written as false', $output);
        $this->assertStringContainsString('메뉴가 없어 시스템 관리자', $output);
        $page = self::get(new ApiClient(), '/admin/demoNew/add');
        $this->assertStringNotContainsString('/api/demoNew', str_replace('\\/', '/', $page->body));

        $resource['route']['subtype'] = 'base';
        $resource['route']['properties']['allowNoLogin'] = true;
        $this->assertStringContainsString('allowNoLogin: the JSON asks for true - written as false', self::create('admin', 'demoOther', $resource, '')[1]);
    }

    /** 화면은 닫지만 이미 있는 API 는 닫지 않는다. 새 설정을 바로 읽으므로 알린다 */
    public function testExistingApiIsTold(): void
    {
        [$code, $output] = self::create('admin', 'comments', self::adminResource(), 'dry');
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('!! ACCESS : application/controllers/api/Comments.php already exists', $output);
    }

    /** 새 리소스의 메뉴로 다른 화면의 메뉴나 권한을 바꾸지 못한다 */
    public function testMenuPointsOnlyToTheResource(): void
    {
        $with = function (array $nav): array { return self::create('admin', 'demoNew', ['nav' => $nav] + self::adminResource()); };
        $this->assertRefused('nav.class: leave it out', $with(['title' => 'a', 'class' => 'administrators', 'isAuth' => false]));
        // 빈 값도 거부한다. 빈 class 는 메뉴가 이 리소스를 가리키지 않게 한다 (Codex 감사 지적)
        $this->assertRefused('nav.class: leave it out', $with(['title' => 'a', 'class' => '']));
        $this->assertRefused('nav.class: leave it out', $with(['title' => 'a', 'class' => null]));
        $this->assertRefused('nav.subMenu: leave it out', $with(['title' => 'a', 'subMenu' => [['title' => 'b', 'class' => 'system', 'isAuth' => false]]]));

        foreach (['administrators', 'Nothing', ['a']] as $parent) $this->assertRefused('nav.parent: no such group', $with(['title' => 'a', 'parent' => $parent]));

        // 넣을 때는 앞에서부터 처음 맞는 항목에 넣는다. 화면인 메뉴가 묶음이 되면 그 링크가 사라진다
        self::writeDemo('config/extra/admin/resources/demoEarly.php', "<?php\nreturn ['route' => ['methods' => ['index' => ['category' => 'blank']]], 'nav' => ['title' => 'Logs', 'order' => 0]];\n");
        $before = $this->before;
        $this->before = self::files();
        $this->assertRefused('nav.parent: no such group', $with(['title' => 'a', 'parent' => 'Logs']));
        unlink(APPPATH.'config/extra/admin/resources/demoEarly.php');
        $this->before = $before;

        [$code, $output] = $with(['title' => 'a', 'parent' => 'Logs', 'isAuth' => false, 'isSuper' => false]);
        $this->assertSame(0, $code, $output);
        $this->assertSame(['title' => 'a', 'parent' => 'Logs', 'isAuth' => true, 'isSuper' => true], self::export('admin', 'demoNew')['nav']);
        $this->assertStringContainsString('nav.isAuth: the JSON asks for false - written as true', $output);
        $this->assertStringContainsString('nav.isSuper: the JSON asks for false - written as true', $output);
    }

    public function testRefusedNames(): void
    {
        foreach ([
            'must start with a lowercase letter' => ['admin DemoNew', 'web DemoNew', 'admin '.str_repeat('a', 65)],
            'reserved word of PHP' => ['admin class', 'web list'],
            'CodeIgniter uses it' => ['admin index', 'web ci_Controller'],
            'already exists' => ['admin administrators', 'admin aDministrators', 'admin common', 'web about', 'web aBout'],
            'already exist' => ['admin projects', 'web articles'],
            'a PHP class has this name' => ['admin dateTime'],
            'has this class name' => ['admin youtube'],
            '.htaccess' => ['web images', 'web logs'],
            'custom_routes.php' => ['web admin', 'web api', 'admin api'],
            'invalid class name' => ['admin a-b', 'admin _list', 'web 1a'],
        ] as $message => $names) foreach ($names as $name) {
            [$flag, $class] = explode(' ', $name);
            $this->assertRefused($message, self::create($flag, $class, $flag === 'web' ? self::webResource() : self::adminResource()), $name);
        }
        // 웹 서버가 막는 것은 첫 플랫폼의 주소뿐이다
        [$code, $output] = self::create('admin', 'images', self::adminResource(), '');
        $this->assertSame(0, $code, $output);
    }

    /** 메뉴, 저장된 메뉴, 다른 리소스의 설정 이름과 겹치는 것 */
    public function testNamesUsedElsewhere(): void
    {
        self::writeDemo('config/extra/web/demo_config.php', "<?php\n\$config['web_nav_menu'] = [['title' => 'a', 'subMenu' => [['title' => 'b', 'class' => 'demonew']]]];\n");
        $this->before = self::files();
        $this->assertRefused('the menu (web_nav_menu) already uses it', self::create('web', 'demoNew', self::webResource()));

        $link = APPPATH.'config/extra/web/web_nav_config.php';
        $code = file_get_contents($link);
        file_put_contents($link, $code."\n\$config['web_nav_config']['menu']['links'][] = ['text' => 'a', 'url' => '/demoLink?a=1'];\n");
        try {
            $this->assertRefused('the menu (web_nav_config) already uses it', self::create('web', 'demoLink', self::webResource()));
        } finally {
            file_put_contents($link, $code);
        }

        TestDb::exec("INSERT INTO tbl_menu (class, method, title, code, depth, srt) VALUES ('demoNew', 'index', 'a', 'a', 1, 99)");
        $this->assertRefused('the menu list (tbl_menu) already has it', self::create('admin', 'demoNew', self::adminResource()));
        TestDb::exec("DELETE FROM tbl_menu WHERE class = 'demoNew'");

        self::makeDemo('demo', ['route' => ['methods' => ['list' => ['category' => 'list']]], 'list' => [['field' => 'a', 'label' => 'a']], 'methods' => ['add' => ['form' => [['field' => 'a', 'label' => 'a']]]]]);
        $this->before = self::files();
        $this->assertRefused('the setting form_demo_add_config already exists', self::create('admin', 'demo_add', self::adminResource()));
        $this->assertRefused('the screen demo/list would read its setting form_demo_list_config', self::create('admin', 'demo_list', self::adminResource()));
        // 이름이 없는 화면이 마지막에 찾는 {kind}_{method}_config
        $this->assertRefused('would read its setting form_add_config', self::create('admin', 'add', self::adminResource()));
    }

    public function testRefusedJson(): void
    {
        $admin = self::adminResource();
        foreach ([
            'base_hash is for changing a file' => ['base_hash' => str_repeat('a', 64)],
            'path: unknown key' => ['path' => '../../evil.php'],
            'format: must be 1' => ['format' => 2],
            'the JSON is for web demoNew' => ['platform' => 'web'],
            'the JSON is for admin demoOther' => ['class' => 'demoOther'],
            'class: invalid name' => ['class' => '../demoNew'],
            'resource: must be an object' => ['resource' => 'a'],
            'route.methods: at least one screen' => ['resource' => ['model' => 'Model_Demo']],
            'controller: unknown key' => ['resource' => ['controller' => 'phpinfo();'] + $admin],
            'model: must be a string' => ['resource' => ['model' => ['a']] + $admin],
            'model must be a model class name' => ['resource' => ['model' => '../a'] + $admin],
            'methods.nothing.form: no such method in the route' => ['resource' => ['methods' => ['nothing' => ['form' => []]]] + $admin],
            "access is not read on 'admin'" => ['resource' => array_replace_recursive($admin, ['route' => ['methods' => ['list' => ['access' => 'public']]]])],
        ] as $message => $doc) {
            $this->assertRefused($message, self::create('admin', 'demoNew', $admin, 'apply', $doc));
        }
        $this->assertRefused('cannot read the JSON', self::cli('resource_create admin demoNew apply', 'development', [], '<?php'));
        $this->assertRefused('usage:', self::cli('resource_create admin'));
        $this->assertRefused('usage:', self::cli('resource_create admin demoNew write'));
        foreach (['api', 'module', 'app'] as $flag) $this->assertRefused($flag, self::create($flag, 'demoNew', $admin));
        $this->assertRefused('no such platform', self::create('builder', 'demoNew', $admin));
        $this->assertRefused('in production', self::create('admin', 'demoNew', $admin, 'apply', [], 'production'));
        // 바꾸는 명령은 base_hash 없는 JSON 을 받지 않는다
        $doc = ['format' => 1, 'platform' => 'admin', 'class' => 'products', 'resource' => $admin];
        $this->assertRefused('base_hash: required key is missing', self::cli('resource_apply admin products apply', 'development', [], json_encode($doc)));
    }

    /** 허용 목록에 없는 이름과 코드 */
    public function testCallablesOutsideTheListAreRefused(): void
    {
        $form = function (array $item): array { return ['form' => [$item + ['field' => 'title', 'label' => 'a', 'type' => 'text', 'subtype' => 'base']]] + self::adminResource(); };
        foreach ([
            "'phpversion' is not in the allowed rules" => $form(['rules' => 'trim|phpversion']),
            "'phpversion' is not in the allowed functions" => $form(['option_attributes' => ['option_type' => 'custom', 'option_data' => ['method' => 'phpversion', 'params' => []]]]),
            "'user_token' is not in the allowed tables" => $form(['option_attributes' => ['option_type' => 'db', 'option_data' => ['table' => 'user_token']]]),
            "onload: 'eval' is not in the allowed screen_functions" => $form(['option_attributes' => ['onload' => 'eval']]),
            "perform: 'delFileData' is not in the allowed controller_methods" => array_replace_recursive(self::adminResource(), ['route' => ['methods' => ['list' => ['properties' => ['perform' => 'delFileData']]]]]),
        ] as $message => $resource) {
            $this->assertRefused($message, self::create('admin', 'demoNew', $resource, ''));
            $this->assertRefused($message, self::create('admin', 'demoNew', $resource));
        }
    }

    /** 공개 데이터의 칸이 표에 없으면 resource_check 가 실패하므로 만들기 전에 거부한다 */
    public function testPublicColumnsAreChecked(): void
    {
        $public = (include APPPATH.'config/extra/web/resources/articles.php')['public'] ?? null;
        if($public === null) $this->markTestSkipped('이 프로젝트에 공개 게시글이 없다');
        $wrong = ['fields' => array_merge($public['fields'], ['nothing_here'])] + $public;
        $this->assertRefused('nothing_here', self::create('web', 'demoNew', self::webResource() + ['public' => $wrong]));
        [$code, $output] = self::create('web', 'demoNew', self::webResource() + ['public' => $public]);
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('!! ACCESS : public.model: none -> ', $output);
        $this->assertSame(0, self::cli('resource_check web')[0]);
    }

    /** 둘째 파일을 놓을 자리가 틀리면 첫 파일도 남지 않는다. 놓는 도중의 실패는 ResourceApplyWriteTest 가 본다 */
    public function testNoFileIsLeftOnFailure(): void
    {
        $folder = APPPATH.'config/extra/web/resources';
        rename($folder, "{$folder}_real");
        symlink("{$folder}_real", $folder);
        [$code, $output] = self::create('web', 'demoNew', self::webResource());
        unlink($folder);
        rename("{$folder}_real", $folder);
        $this->assertRefused('behind a symbolic link', [$code, $output]);
    }
}
