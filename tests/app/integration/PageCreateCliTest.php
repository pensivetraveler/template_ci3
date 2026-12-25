<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/PageCli.php';
require_once APPPATH.'libraries/Page_draft.php';
require_once APPPATH.'libraries/Page_creator.php';

/**
 * module/cli page_create (빌더-236, docs/builder/resources.md 13장): 쓸 수 없는 이름은 까닭과 함께 거부하고, 만든 페이지는 시스템 관리자만 연다
 */
class PageCreateCliTest extends ApiTestCase
{
    use PageCli;

    private const FILES = [APPPATH.'config/extra/web/resources/demoNew.php', APPPATH.'controllers/web/DemoNew.php'];
    private const APPLY_FILES = [APPPATH.'config/extra/web/resources/apply.php', APPPATH.'controllers/web/Apply.php'];
    private const FOLDERS = [APPPATH.'config/extra/web/resources', APPPATH.'controllers/web'];

    protected function tearDown(): void
    {
        $left = self::temporaryFiles();
        foreach (array_merge(self::FILES, self::APPLY_FILES) as $file) if(is_file($file)) unlink($file);
        TestDb::exec('DELETE FROM tbl_page_draft');
        $this->assertSame([], $left, '임시 파일이 남았다');
    }

    private static function files(): array
    {
        return array_map('scandir', self::FOLDERS);
    }

    private function assertRefused(string $message, string $arguments, string $env = 'development'): void
    {
        $before = self::files();
        [$code, $output] = self::cli('page_create '.$arguments, $env);
        $this->assertSame(1, $code, $arguments.$output);
        $this->assertStringContainsString($message, $output, $arguments);
        $this->assertSame($before, self::files(), $arguments);
    }

    /** 설정 파일을 쓰는 다른 명령이 도는 동안에는 기다리다 그만둔다 */
    public function testAnotherCommandIsRunning(): void
    {
        $other = fopen(APPPATH.'controllers/module/Cli.php', 'r');
        $this->assertTrue(flock($other, LOCK_EX | LOCK_NB));
        try {
            $this->assertRefused('another command is changing the config files', 'web demoNew 이름');
        } finally {
            fclose($other);
        }
    }

    /** 만들고, 검사하고, 관리자만 열고, 편집기에서 열어 미리보고 저장한다 */
    public function testCreateAndOpen(): void
    {
        $title = "우리 '서비스' / <b>소개</b> <?php exit(9); ?> \$x \\";
        [$code, $output] = self::cli('page_create web demoNew '.escapeshellarg($title));
        $this->assertSame(0, $code, $output);
        foreach (['USR000', "'public'", '메뉴에는 넣지 않았다', '/admin/pageEditor?class=demoNew&method=index'] as $text) $this->assertStringContainsString($text, $output);
        $method = (include self::FILES[0])['route']['methods']['index'];
        $this->assertSame([['USR000'], ['title' => $title], $title], [$method['access'], $method['seo'], $method['widgets'][0]['settings']['title']]);
        $this->assertStringNotContainsString('소개', file_get_contents(self::FILES[1]), '컨트롤러에는 제목이 없다');
        foreach (self::FILES as $file) $this->assertSame(0644, fileperms($file) & 07777);

        [$code, $output] = self::cli('resource_check web');
        $this->assertSame(0, $code, $output);
        $this->assertStringNotContainsString('demoNew', $output);
        $this->assertRefused('already exists', 'web demoNew 다시');
        $this->assertRefused('already exist', 'web demonew 다시');
        $this->assertRefused("the settings of 'demoNew' already exist", 'web demo_new 다시');

        $get = function (ApiClient $client, string $path): ApiResponse { return $client->request('GET', $path, [], ['PAGE_EDITOR' => 'file'], ['X-Requested-With: none']); };
        $member = $this->login(self::makeUser('USR010')[0]);
        foreach ([new ApiClient(), $member] as $visitor) {
            $page = $get($visitor, '/demoNew');
            $this->assertNotSame(200, $page->status);
            $this->assertStringNotContainsString('서비스', $page->body);
        }
        $this->assertStringNotContainsString('/demoNew', $get(new ApiClient(), '/')->body, '메뉴에 넣지 않는다');
        $admin = $this->systemAdmin();
        $page = $get($admin, '/demoNew');
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString(html_escape($title).'</h1>', $page->body);
        $this->assertStringNotContainsString('<b>소개</b>', $page->body);

        if(!self::devMode()) return;
        $this->assertStringContainsString('class=demoNew&amp;method=index', $get($admin, '/admin/pageEditor')->body);
        $editor = $get($admin, '/admin/pageEditor?class=demoNew&method=index');
        $this->assertSame(200, $editor->status);
        $this->assertStringContainsString('"isPublic":true', $editor->body, '첫 저장 전에도 미리보기가 나온다');
        $draft = $admin->request('GET', '/api/pageDrafts?class=demoNew&method=index', [], ['PAGE_EDITOR' => 'file']);
        $this->assertSame([200, $title], [$draft->status, $draft->json['data'][0]['screen']['seo']['title']]);
    }

    /** 폴더 이름(app)으로 시작하는 이름도 만들고 연다 (빌더-194) */
    public function testNameThatStartsLikeAFolder(): void
    {
        [$code, $output] = self::cli('page_create web apply 신청');
        $this->assertSame(0, $code, $output);
        $page = $this->systemAdmin()->request('GET', '/apply', [], [], ['X-Requested-With: none']);
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString('신청</h1>', $page->body);
    }

    public function testRefusedNames(): void
    {
        foreach ([
            'must start with a lowercase letter' => ['Services', '1page', '_page', 'our-team', '../evil', 'a.b', '서비스', "''", str_repeat('a', 65)],
            'reserved word of PHP' => ['class', 'list', 'echo', 'abstract', 'self', 'string', 'match', 'enum', 'never'],
            'CodeIgniter uses it' => ['index', 'default', 'ci_Controller'],
            'already exists' => ['about', 'aBout', 'common', 'auth', 'board'],
            "the settings of 'articles' already exist" => ['articles'],
            'a PHP class has this name' => ['closure', 'dateTime', 'exception', 'mY_Router'],
            'has this class name' => ['youtube', 'model_Page_Draft'],
            '.htaccess' => ['images', 'publications', 'json', 'cssguide', 'logs'],
            'custom_routes.php' => ['app', 'aDmin', 'adm', 'module', 'api', 'web', 'default_platform'],
            'of the project has this address' => ['application', 'tests'],
        ] as $message => $names) foreach ($names as $name) $this->assertRefused($name === 'tests' ? 'the web server refuses' : $message, "web {$name} 제목");
    }

    public function testRefusedArguments(): void
    {
        foreach (['', 'web', 'web demoNew', 'web demoNew 회사 소개'] as $arguments) $this->assertRefused('usage:', $arguments);
        foreach (['admin', 'api', '../web'] as $flag) $this->assertRefused('only in web', "{$flag} demoNew 제목");
        $this->assertRefused('the title is empty', "web demoNew ' '");
        $this->assertRefused('cannot be shown', "web demoNew \"\$(printf 'a\\033b')\"");
        $this->assertRefused('longer than 100', 'web demoNew '.str_repeat('가', 101));
        $this->assertRefused('translation', 'web demoNew lang:common.title');
        $this->assertRefused('in production', 'web demoNew 제목', 'production');
    }

    /** 이름 목록은 .htaccess 를 따라간다 */
    public function testServerNamesFollowHtaccess(): void
    {
        $rules = file_get_contents(FCPATH.'.htaccess');
        preg_match('/^\s*RewriteCond \$1 !\^\(index\\\\\.php\|(.+)\)$/m', $rules, $prefixes);
        $this->assertSame(Page_creator::SERVER_PREFIXES, explode('|', $prefixes[1]));
        preg_match('/^\s*RewriteRule \^\((docs\|.+)\)\(\/\|\$\) - \[F/m', $rules, $names);
        $this->assertSame(Page_creator::SERVER_NAMES, array_values(array_diff(explode('|', $names[1]), ['graphify-out'])));
    }
}
