<?php
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 회원 API: api_method_config 의 permission.web 'member' 는 /api/* 에서 로그인한 회원에게만, 적은 엔드포인트만 연다.
 * 사용자 페이지의 회원이 관리자 주소로 권한 검사를 피하지 못한다 (빌더-197, docs/builder/v5-web-pages.md 2-5)
 */
class MemberApiTest extends ApiTestCase
{
    use DemoResource;

    private static string $configFile = APPPATH.'config/extra/api/api_method_config.php';
    private static string $config = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $list = ['category' => 'list', 'type' => 'table', 'subtype' => 'datatable'];
        $stat = function (string $resource, string $method = ''): array {
            return [['id' => 's1', 'component' => 'block.stat', 'settings' => ['resource' => $resource] + ($method === '' ? [] : ['method' => $method])]];
        };
        self::makeDemo('memberitem', ['route' => [
            'category' => 'page', 'type' => 'page', 'subtype' => 'base', 'properties' => ['baseMethod' => 'items'],
            'methods' => [
                'items' => $list + ['access' => 'member'],
                'closed' => $list + ['access' => ['USR000']],
                'open' => ['category' => 'blank', 'access' => 'public', 'widgets' => $stat('memberitem')],
                'grade' => ['category' => 'blank', 'access' => ['USR000'], 'widgets' => $stat('memberitem')],
                'deep' => ['category' => 'blank', 'access' => 'public', 'widgets' => $stat('memberitem', 'closed')],
                'plain' => ['category' => 'blank', 'access' => 'public', 'widgets' => [['id' => 's1', 'component' => 'block.stat', 'settings' => ['resource' => 'memberbase', 'method' => 'plain', 'api' => 'memberitem']]]],
                'filled' => ['category' => 'blank', 'access' => 'public', 'widgets' => [['id' => 's1', 'component' => 'block.stat', 'settings' => ['resource' => 'memberbase', 'api' => 'memberitem']]]],
            ],
        ]], '', 'web');
        // 기준 메서드를 적지 않은 리소스: 종류의 기본값(route_page_memberdemo_config, 아래)이 고른다
        self::writeDemo('config/extra/web/resources/memberbase.php', '<?php
return '.var_export(['route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'memberdemo', 'methods' => [
            'open' => $list + ['access' => 'member'],
            'restricted' => $list + ['access' => ['USR000']],
            // access 를 적지 않으면 회원 화면이다. 기본값의 access 는 화면도 읽지 않는다
            'plain' => $list,
        ]]], true).';
');
        foreach (['memberitem', 'memberwild', 'membertypo'] as $class) {
            self::writeDemo('controllers/api/'.ucfirst($class).'.php', '<?php
require_once __DIR__."/Common.php";
class '.ucfirst($class).' extends Common
{
    function __construct() { parent::__construct(); $this->validateModel("Model_Article", "Model"); $this->setProperties($this->Model); }
    public function mine_get() { $this->response(["code" => DATA_RETRIEVED, "data" => ["who" => $this->session->userdata("user_id")]]); }
    public function mine_post() { $this->mine_get(); }
    public function loose_get() { $this->mine_get(); }
}
');
        }

        $member = ['permission' => ['web' => 'member']];
        $add = [
            'memberitem' => [
                'mine' => ['get' => $member],
                'loose' => ['get' => ['auth' => 'none', 'key' => false] + $member],
                'widgetData' => ['get' => $member],
            ],
            'memberwild' => ['*' => ['*' => $member], 'mine' => ['*' => $member], 'loose' => ['get' => ['log' => false]]],
            'membertypo' => ['*' => ['*' => ['auth' => 'none', 'key' => false, 'permission' => ['public' => true, 'web' => 'membr']]]],
        ];
        self::$config = file_get_contents(self::$configFile);
        file_put_contents(self::$configFile, self::$config."\n\$config['api_method_config'] += ".var_export($add, true).";\n"
            ."\$config['route_page_memberdemo_config'] = ['properties' => ['baseMethod' => 'restricted'], 'methods' => ['restricted' => ['access' => 'guest'], 'plain' => ['access' => 'guest']]];\n");
    }

    public static function tearDownAfterClass(): void
    {
        file_put_contents(self::$configFile, self::$config);
        self::removeDemo();
        parent::tearDownAfterClass();
    }

    private function member(): array
    {
        [$id, $userId] = self::makeUser('USR010');
        return [$this->login($id), $userId];
    }

    public function testOnlyMembersOnWebApi(): void
    {
        [$client, $userId] = $this->member();
        $response = $client->request('GET', '/api/memberitem/mine');
        $this->assertSame(200, $response->status, $response->body);
        $this->assertStringContainsString((string)$userId, $response->body);

        foreach (['mine', 'loose'] as $name) $this->assertSame(401, (new ApiClient())->request('GET', "/api/memberitem/$name")->status, $name);
        $this->assertSame(200, $client->request('GET', '/api/memberitem/loose')->status);
        // 다른 플랫폼의 주소로는 열리지 않는다
        foreach (['app', 'module'] as $platform) $this->assertSame(404, $client->request('GET', "/$platform/api/memberitem/mine")->status, $platform);
    }

    /** auth none 이어도 다른 곳에서 로그인해 끊긴 세션은 회원이 아니다 */
    public function testReplacedSessionIsNotMember(): void
    {
        [$id] = self::makeUser('USR010');
        $old = $this->login($id);
        $this->login($id);
        $this->assertSame(401, $old->request('GET', '/api/memberitem/loose')->status);
    }

    /** 적지 않은 엔드포인트·HTTP 메서드와 물려받은 것은 닫혀 있다 */
    public function testOnlyWrittenEndpoints(): void
    {
        [$client] = $this->member();
        $paths = ['', '/1', '/options', '/checkDuplicate?field=subject&value=a', '/isMyData/1', '/prepareExports', '/downloadExports', '/getMethodList?class=home'];
        foreach ($paths as $path) $this->assertSame(404, $client->request('GET', "/api/memberitem$path")->status, $path);
        foreach (['POST' => ['/mine', '', '/duplicate/1'], 'PATCH' => ['/1'], 'DELETE' => ['/1']] as $http => $items) {
            foreach ($items as $path) $this->assertSame(404, $client->request($http, "/api/memberitem$path", ['subject' => 'x'])->status, "$http $path");
        }
        // '*' 로 적은 것과 모르는 값
        foreach (['/api/memberwild', '/api/memberwild/mine', '/api/memberwild/loose', '/api/memberwild/1', '/api/membertypo/mine'] as $path) $this->assertSame(404, $client->request('GET', $path)->status, $path);
        $this->assertSame(404, (new ApiClient())->request('GET', '/api/membertypo/mine')->status);
        foreach (['articles', 'users', 'administrators', 'menuAuth'] as $class) $this->assertSame(404, $client->request('GET', "/api/$class")->status, $class);
    }

    /** 관리자 주소의 검사는 그대로다 */
    public function testAdminAddressStaysClosed(): void
    {
        [$client] = $this->member();
        foreach (['memberitem/mine', 'memberitem', 'memberwild/mine', 'articles', 'administrators', 'sysCfg', 'partnerAuth', 'comments'] as $path) {
            $this->assertSame(403, $client->request('GET', "/admin/api/$path")->status, $path);
        }
        $this->assertSame(200, $this->systemAdmin()->request('GET', '/admin/api/memberitem/mine')->status);
    }

    /** 메뉴 권한을 쓰지 않는 설정에서도 관리자 화면에 못 들어가는 등급은 관리자 API 를 쓰지 못한다 */
    public function testMemberIsNotAdminWithoutMenuAuth(): void
    {
        [$client] = $this->member();
        [$adminId] = self::makeUser('USR001');
        $admin = $this->login($adminId);
        $env = ['CACHING_MENU' => ''];
        foreach (['articles', 'administrators', 'companies'] as $class) {
            $this->assertSame(403, $client->request('GET', "/admin/api/$class", [], $env)->status, $class);
            $this->assertSame(200, $admin->request('GET', "/admin/api/$class", [], $env)->status, $class);
        }
    }

    /** 회원 목록은 관리자 등급에게만 모두 보인다. 가입한 회원은 자기 행만 */
    public function testMemberSeesOnlyOwnUserRow(): void
    {
        [$client, $userId] = $this->member();
        [$other, $otherId] = self::makeUser('USR010');
        foreach (['', '/options', "/options?user_id=$otherId", '?where[user_id]='.$otherId] as $path) {
            $response = $client->request('GET', "/admin/api/users$path");
            $this->assertStringNotContainsString($other, $response->body, $path);
            $this->assertStringNotContainsString('USR000', $response->body, $path);
        }
        $rows = $client->request('GET', '/admin/api/users')->json['data'];
        $this->assertSame([(string)$userId], array_map('strval', array_column($rows, 'user_id')));
        $this->assertSame(403, $client->request('GET', "/admin/api/users/$otherId")->status);

        // 자기 행도 여기서는 고치지 못한다. 비밀번호를 현재 비밀번호 없이 바꾸는 길이 된다
        $before = TestDb::row("SELECT * FROM tbl_user WHERE user_id = $userId");
        foreach (['PATCH', 'PUT', 'POST'] as $method) {
            $response = $client->request($method, "/admin/api/users/$userId", ['name' => '바꿈', 'password' => 'Changed123!', 'password_confirm' => 'Changed123!']);
            $this->assertSame(403, $response->status, $method);
        }
        $this->assertSame($before, TestDb::row("SELECT * FROM tbl_user WHERE user_id = $userId"));

        [$adminId, $adminUserId] = self::makeUser('USR001');
        $this->assertSame(200, $this->login($adminId)->request('PATCH', "/admin/api/users/$adminUserId", ['name' => '관리자 이름'])->status, '관리자 등급의 내 정보는 그대로');
        $this->assertStringContainsString($other, $this->login($adminId)->request('GET', '/admin/api/users')->body);
    }

    /** 데이터 블록: API 를 열어도 블록이 놓인 화면과 리소스 화면을 열 수 있는 회원에게만 준다 */
    public function testWidgetDataFollowsScreenAccess(): void
    {
        [$client] = $this->member();
        $path = '/api/memberitem/widgetData?source=memberitem/';
        foreach (['open', 'plain'] as $method) $this->assertSame(200, $client->request('GET', $path.$method.'/s1')->status, $method);
        foreach (['grade', 'deep', 'filled'] as $method) $this->assertSame(404, $client->request('GET', $path.$method.'/s1')->status, $method);
        $this->assertSame(200, $this->systemAdmin()->request('GET', $path.'grade/s1')->status);
        $this->assertSame(200, $this->systemAdmin()->request('GET', $path.'deep/s1')->status);
        $this->assertSame(200, $this->systemAdmin()->request('GET', $path.'filled/s1')->status);
        $this->assertSame(401, (new ApiClient())->request('GET', $path.'open/s1')->status);
    }
}
