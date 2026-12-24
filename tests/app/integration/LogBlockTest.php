<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 로그 목록 블록 block.log-list (빌더-169, docs/builder/components.md 7-5):
 * 로그 화면을 볼 수 없으면 어디에 놓아도 HTML·설정·내용이 나가지 않고, 읽을 파일은 요청이나 설정으로 고를 수 없다
 */
class LogBlockTest extends ApiTestCase
{
    use DemoResource;

    private const CLASS_NAME = 'logdemo';
    private const DATE = '2001-02-03';
    private const ATTACK = '<img src=x onerror=alert(1)>"\'{level}';

    private static string $logFile = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::menuId('logs', 'errors');
        self::menuId('logs', 'userAccess');

        $log = function (string $id, array $settings): array {
            return ['id' => $id, 'component' => 'block.log-list', 'settings' => $settings];
        };
        $method = ['category' => 'list', 'type' => 'log', 'subtype' => 'error', 'properties' => ['filterConfig' => 'logs_errors']];
        self::makeDemo(self::CLASS_NAME, [
            'route' => [
                'category' => 'page', 'type' => 'page', 'subtype' => 'base',
                'properties' => ['baseMethod' => 'board', 'noIdentifier' => true],
                'methods' => [
                    'board' => ['category' => 'blank', 'widgets' => [
                        $log('g1', ['resource' => 'logs', 'method' => 'errors', 'title' => 'lang:<b>Errors', 'api' => 'users', 'log_path' => '/etc/', 'file' => 'passwd']),
                        $log('g2', ['resource' => 'logs', 'method' => 'userAccess', 'display' => 'list', 'limit' => 25, 'interval' => 9000, 'details' => ['class', '"><b>', 'method']]),
                        // 검색 폼이 쓰는 이름, 로그가 아닌 리소스
                        $log('g2-filter', ['resource' => 'logs', 'method' => 'userAccess']),
                        $log('g3', ['resource' => 'articles']),
                    ]],
                    // 자기 리소스: 지금 화면의 로그와, 메뉴가 없는 다른 로그
                    'history' => $method + ['widgets' => [$log('h1', []), $log('h2', ['method' => 'secret'])]],
                    'secret' => $method,
                ],
            ],
        ]);

        // 시험용 로그 (컨테이너 안 복사본)
        self::$logFile = APPPATH.'logs/log-'.self::DATE.'.php';
        if (is_file(self::$logFile)) throw new RuntimeException('이미 있는 파일: '.self::$logFile);
        file_put_contents(self::$logFile, "<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>\n\nERROR - ".self::DATE.' 04:05:06 --> '.self::ATTACK."\n");
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDemo();
        if (self::$logFile !== '') @unlink(self::$logFile);
        parent::tearDownAfterClass();
    }

    /** 화면의 [본문(프로파일러 제외), data-widget 목록, common.WIDGETS] */
    private function open(ApiClient $client, string $path): array
    {
        $response = $client->request('GET', $path);
        $this->assertSame(200, $response->status, $path.' '.substr($response->body, 0, 300));
        $body = (string)preg_replace('/<div id="codeigniter_profiler".*/s', '', $response->body);
        preg_match_all('/\sdata-widget="([^"]*)"/', $body, $ids);
        preg_match_all('/common\.WIDGETS = (.*?);(?=common\.|\s*<\/script>)/s', $body, $m);
        $widgets = json_decode((string)end($m[1]), true) ?? [];
        sort($ids[1]);
        return [$body, $ids[1], $widgets];
    }

    private function assertDenied(int $status, ApiClient $client, string $path): void
    {
        $response = $client->request('GET', "/admin/$path");
        $this->assertSame($status, $response->status, $path.' '.substr($response->body, 0, 300));
        $this->assertSame(['msg'], array_keys($response->json ?? []), $path);
    }

    private function setGrant(string $method, ?string $auth): void
    {
        if ($auth !== null) self::grant('USR002', 'logs', $auth, $method);
        else TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = 'USR002' AND menu_id = ".self::menuId('logs', $method));
    }

    public function testScreensShareTheBlock(): void
    {
        foreach (['errors' => [10, 'list-group', '{level}', true], 'userAccess' => [50, 'timeline', '{type}', false]] as $method => [$limit, $class, $badge, $details]) {
            [$body, $ids, $widgets] = $this->open($this->systemAdmin(), "/admin/logs/$method");
            $this->assertSame(['list-filter', 'list-log'], $ids);
            $this->assertSame(['component' => 'block.log-list', 'filter' => 'list-filter', 'LOG_LIMIT' => $limit, 'LOG_INTERVAL' => 5000], $widgets['list-log']);
            $this->assertMatchesRegularExpression('/<ul class="'.$class.' [^"]*" data-log="list">/', $body);
            $this->assertStringContainsString("text-uppercase\">$badge</span>", $body);
            $this->assertSame($details, strpos($body, '{location}') !== false);
            $this->assertStringContainsString("/api/logs/$method'", $body, 'common.API_URI');
            $this->assertSame(1, substr_count($body, 'js/class/BuilderLogList.js'));
        }
    }

    public function testBlocksOnAnotherScreen(): void
    {
        [$body, $ids, $widgets] = $this->open($this->systemAdmin(), '/admin/logdemo/board');
        $this->assertSame(['g1', 'g1-filter', 'g2', 'g2-filter'], $ids);
        $keys = array_keys($widgets);
        sort($keys);
        $this->assertSame($ids, $keys);

        // API 는 그 로그 화면의 것. 설정에 적은 주소·경로는 쓰지 않는다
        $this->assertStringEndsWith('/api/logs/errors', $widgets['g1']['CONTEXT']['API_URI']);
        $this->assertStringEndsWith('/api/logs/userAccess', $widgets['g2']['CONTEXT']['API_URI']);
        $this->assertStringNotContainsString('passwd', $body);
        $this->assertSame(['g1-filter', 'g1'], [$widgets['g1']['filter'], $widgets['g1-filter']['owner']]);
        $this->assertSame([25, 9000], [$widgets['g2']['LOG_LIMIT'], $widgets['g2']['LOG_INTERVAL']]);

        $this->assertStringContainsString('<h5 class="card-header">&lt;b&gt;Errors</h5>', $body);
        // 필드 이름이 아닌 것은 항목 템플릿에 들어가지 않는다
        $this->assertStringContainsString('{class}', $body);
        $this->assertStringNotContainsString('{"><b>}', $body);
        $this->assertSame(1, substr_count($body, 'js/class/BuilderLogList.js'));
        // 요소 id 는 검색 폼의 것뿐이고 겹치지 않는다
        $this->assertStringContainsString('id="g1-filter-on_date"', $body);
        $this->assertStringContainsString('id="g2-filter-on_date"', $body);
    }

    /** 다른 화면의 widgets 에 놓아도 그 로그 화면의 메뉴 권한으로 본다 */
    public function testBlocksNeedPermissionOfTheLogScreen(): void
    {
        self::addDemoMenu(self::CLASS_NAME);
        self::grant('USR002', self::CLASS_NAME);
        [$id] = self::makeUser('USR002');

        // 오류 로그는 isSuper — 권한 행이 있어도 시스템 관리자만
        $this->setGrant('errors', '111111');
        $this->setGrant('userAccess', '010000');
        $client = $this->login($id);
        [$body, $ids, $widgets] = $this->open($client, '/admin/logdemo/board');
        $this->assertSame(['g2', 'g2-filter'], $ids);
        $this->assertSame([], array_diff(array_keys($widgets), $ids));
        $this->assertDoesNotMatchRegularExpression('~api\\\\?/logs\\\\?/errors~', $body);
        $this->assertDenied(403, $client, 'logdemo/fragment/board/g1');

        foreach ([null, '000000'] as $auth) {
            $this->setGrant('userAccess', $auth);
            $client = $this->login($id);
            [$body, $ids, $widgets] = $this->open($client, '/admin/logdemo/board');
            $this->assertSame([[], []], [$ids, $widgets]);
            $this->assertStringNotContainsString('data-log=', $body);
            foreach (['g1', 'g2'] as $widget) $this->assertDenied(403, $client, "logdemo/fragment/board/$widget?layout=modal");
        }
    }

    /** 같은 class 의 화면을 볼 수 있어도 다른 로그의 블록은 그 로그의 메뉴가 있어야 한다 */
    public function testOtherLogOfTheSameClass(): void
    {
        self::addDemoMenu(self::CLASS_NAME);
        self::grant('USR002', self::CLASS_NAME);
        [$id] = self::makeUser('USR002');
        $client = $this->login($id);
        [, $ids, $widgets] = $this->open($client, '/admin/logdemo/history');
        $this->assertSame(['h1', 'h1-filter'], $ids);
        $this->assertSame([], array_diff(array_keys($widgets), $ids));
        $this->assertDenied(403, $client, 'logdemo/fragment/history/h2');

        [, $ids, $widgets] = $this->open($this->systemAdmin(), '/admin/logdemo/history');
        $this->assertSame(['h1', 'h1-filter', 'h2', 'h2-filter'], $ids);
        $this->assertStringEndsWith('/api/logdemo/history', $widgets['h1']['CONTEXT']['API_URI']);
        $this->assertStringEndsWith('/api/logdemo/secret', $widgets['h2']['CONTEXT']['API_URI']);
    }

    public function testFragment(): void
    {
        $client = $this->systemAdmin();
        $response = $client->request('GET', '/admin/logs/fragment/errors?layout=modal&m=1');
        $this->assertSame(200, $response->status, substr($response->body, 0, 300));
        $data = $response->json;
        $this->assertSame('list-log--m1', $data['main']);
        $this->assertSame(['list-log--m1', 'list-log--m1-filter'], array_keys($data['widgets']));
        $this->assertStringEndsWith('/api/logs/errors', $data['widgets']['list-log--m1']['CONTEXT']['API_URI']);
        $this->assertStringContainsString('data-widget="list-log--m1-filter"', $data['html']);
        $this->assertDoesNotMatchRegularExpression('/<script|\son[a-z]+=/i', $data['html']);
        $this->assertNotEmpty(preg_grep('/BuilderLogList\.js$/', $data['assets']));

        $forged = $client->request('GET', '/admin/logs/fragment/errors?layout=modal&m=1&settings[method]=userAccess&api=users&log_path=/etc/&file=passwd&date=../../x')->body;
        $this->assertSame($response->body, $forged);

        [$id] = self::makeUser('USR002');
        $this->setGrant('errors', null);
        $this->setGrant('userAccess', null);
        $denied = $this->login($id);
        $this->assertDenied(401, new ApiClient(), 'logs/fragment/errors');
        foreach (['errors', 'userAccess', 'errors/list-log'] as $path) $this->assertDenied(403, $denied, "logs/fragment/$path");

        $this->setGrant('userAccess', '010000');
        $client = $this->login($id);
        $this->assertSame(200, $client->request('GET', '/admin/logs/fragment/userAccess')->status);
        $this->assertDenied(403, $client, 'logs/fragment/errors');
        // 화면도 같다
        $this->assertStringNotContainsString('data-log=', $client->request('GET', '/admin/logs/errors')->body);
    }

    /** 읽을 파일은 날짜로만 정해진다 */
    public function testApiReadsOnlyDatedLogFile(): void
    {
        $client = $this->systemAdmin();
        $get = function (ApiClient $client, $date, string $more = ''): ApiResponse {
            return $client->request('GET', '/admin/api/logs/errors?format=log&pageNo=0&limit=10&'.http_build_query(['filters' => ['date' => ['on_date' => $date]]]).$more);
        };
        $response = $get($client, self::DATE);
        $this->assertSame(200, $response->status, $response->body);
        $this->assertSame([self::ATTACK], array_column($response->json['data'], 'message'), '내용은 그대로 주고 화면이 이스케이프한다');
        $this->assertNotEmpty(preg_grep('#^Content-Type: application/json#i', $response->headers));

        $this->assertSame($response->json['data'], $get($client, self::DATE, '&log_path=/etc/&log_filename=passwd&file=passwd&path=../config')->json['data']);
        foreach (['../../config/config', self::DATE.'/../../config/config', self::DATE."\0", [self::DATE], '*'] as $date) {
            $this->assertSame(400, $get($client, $date)->status, json_encode($date));
        }

        [$id] = self::makeUser('USR002');
        $this->setGrant('errors', '111111');
        $denied = $get($this->login($id), self::DATE);
        $this->assertSame(403, $denied->status);
        $this->assertStringNotContainsString('onerror', $denied->body);
    }
}
