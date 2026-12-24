<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 글 상세의 댓글 블록 block.comments 와 상세 블록의 열람 기록·본문 HTML (빌더-172, docs/builder/components.md 7-7):
 * 그 글의 화면을 볼 수 없으면 어디에 놓아도 HTML·설정이 나가지 않고, 다른 리소스에 게시글 댓글이 붙지 않는다
 */
class CommentBlockTest extends ApiTestCase
{
    use DemoResource;

    private const CLASS_NAME = 'commentdemo';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::menuId('articles');

        $block = function (string $id, string $component, array $settings): array {
            return ['id' => $id, 'component' => "block.{$component}", 'settings' => $settings];
        };
        $fields = [
            ['field' => 'demo_id', 'type' => 'hidden', 'subtype' => 'identifier'],
            ['field' => 'name', 'label' => 'lang:company.company_name'],
        ];
        self::makeDemo(self::CLASS_NAME, [
            'route' => [
                'category' => 'page', 'type' => 'page', 'subtype' => 'base',
                'properties' => ['baseMethod' => 'board'],
                'methods' => [
                    'board' => ['category' => 'blank', 'widgets' => [
                        $block('c1', 'comments', ['resource' => 'articles', 'key' => 7, 'title' => 'lang:<b>Talk']),
                        $block('v1', 'view', ['resource' => 'articles', 'key' => 8, 'isComments' => true, 'readApi' => 'articleRead']),
                        // 상세의 댓글이 쓰는 이름
                        $block('v1-comments', 'comments', ['resource' => 'articles', 'key' => 8]),
                        // 화면 설정(댓글·열람 기록)을 저절로 물려받지 않는다
                        $block('v2', 'view', ['resource' => 'articles', 'key' => 9]),
                        // 레코드 없음
                        $block('c2', 'comments', ['resource' => 'articles']),
                    ]],
                    // 이 화면이 연 레코드의 댓글. 게시글이 아니므로 자기 댓글 API 가 있어야 한다
                    'view' => ['category' => 'view', 'widgets' => [
                        $block('own', 'comments', ['commentApi' => 'demoComments']),
                        $block('wrong1', 'comments', []),
                        $block('wrong2', 'comments', ['commentApi' => 'Comments']),
                    ]],
                ],
            ],
            'list' => $fields,
            'form' => $fields,
        ]);

        // 게시글 틀이 아닌 상세 화면에 딸린 댓글: API 를 적은 것과 적지 않은 것
        foreach ([self::CLASS_NAME.'a' => ['commentApi' => 'demoComments'], self::CLASS_NAME.'b' => []] as $class => $more) {
            self::makeDemo($class, [
                'route' => [
                    'category' => 'page', 'type' => 'page', 'subtype' => 'base', 'properties' => ['baseMethod' => 'view'],
                    'methods' => ['view' => ['category' => 'view', 'properties' => ['isComments' => true] + $more]],
                ],
                'list' => $fields,
                'form' => $fields,
            ]);
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDemo();
        parent::tearDownAfterClass();
    }

    /** 화면의 [본문(프로파일러 제외), data-widget 목록, common.WIDGETS] */
    private function open(ApiClient $client, string $path): array
    {
        $response = $client->request('GET', "/admin/$path");
        $this->assertSame(200, $response->status, $path.' '.substr($response->body, 0, 300));
        $body = (string)preg_replace('/<div id="codeigniter_profiler".*/s', '', $response->body);
        preg_match_all('/\sdata-widget="([^"]*)"/', $body, $ids);
        preg_match_all('/common\.WIDGETS = (.*?);(?=common\.|\s*<\/script>)/s', $body, $m);
        sort($ids[1]);
        return [$body, $ids[1], json_decode((string)end($m[1]), true) ?? []];
    }

    private function assertDenied(int $status, ApiClient $client, string $path): void
    {
        $response = $client->request('GET', "/admin/$path");
        $this->assertSame($status, $response->status, $path.' '.substr($response->body, 0, 300));
        $this->assertSame(['msg'], array_keys($response->json ?? []), $path);
    }

    private function setArticleGrant(?string $auth): void
    {
        if ($auth !== null) self::grant('USR002', 'articles', $auth);
        else TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = 'USR002' AND menu_id = ".self::menuId('articles'));
    }

    public function testArticleScreen(): void
    {
        [$body, $ids, $widgets] = $this->open($this->systemAdmin(), 'articles/view/5');
        $this->assertSame(['view-detail', 'view-detail-comments'], $ids);

        $view = $widgets['view-detail'];
        $this->assertSame(['content'], $view['VIEW_HTML'], '저장 때 정화하는 칸만 HTML');
        $this->assertStringEndsWith('/admin/api/articleRead', $view['READ_API_URI']);

        $comments = $widgets['view-detail-comments'];
        $this->assertStringEndsWith('/admin/api/comments', $comments['COMMENT_API_URI']);
        $this->assertSame(['view-detail', 'article_id'], [$comments['owner'], $comments['COMMENT_FIELD']]);
        $this->assertStringContainsString("common.KEY = '5'", $body);
        $this->assertStringContainsString('<input type="hidden" name="article_id" value="" />', $body);
        $this->assertStringContainsString('<h6 class="mb-0">'.'댓글</h6>', $body);
        foreach (['class/BuilderComments.js', '@form-validation/popular.js'] as $file) $this->assertSame(1, substr_count($body, $file), $file);
    }

    public function testBlocksOnAnotherScreen(): void
    {
        [$body, $ids, $widgets] = $this->open($this->systemAdmin(), 'commentdemo/board');
        $this->assertSame(['c1', 'v1', 'v1-comments', 'v2'], $ids);
        $keys = array_keys($widgets);
        sort($keys);
        $this->assertSame($ids, $keys);

        $this->assertSame([7, 8], [$widgets['c1']['CONTEXT']['KEY'], $widgets['v1']['CONTEXT']['KEY']]);
        $this->assertSame('v1', $widgets['v1-comments']['owner']);
        $this->assertArrayNotHasKey('owner', $widgets['c1']);
        $this->assertArrayHasKey('READ_API_URI', $widgets['v1']);
        $this->assertArrayNotHasKey('READ_API_URI', $widgets['v2']);

        $this->assertStringContainsString('<h6 class="mb-0">&lt;b&gt;Talk</h6>', $body);
        // 요소 id 는 폼뿐이고 겹치지 않는다
        foreach (['c1-form', 'v1-form', 'v1-comments-form'] as $id) $this->assertSame(1, substr_count($body, " id=\"$id\""), $id);
    }

    /** 게시글이 아닌 레코드: 댓글 API 를 정해야 하고, 게시글 댓글(comments)로는 부르지 않는다 (모르는 조건은 API 가 버리고 모든 댓글을 준다) */
    public function testOtherResources(): void
    {
        [$body, $ids, $widgets] = $this->open($this->systemAdmin(), 'commentdemo/view/3');
        $this->assertSame(['own'], $ids);
        $this->assertSame(['own'], array_keys($widgets));
        $this->assertStringEndsWith('/admin/api/demoComments', $widgets['own']['COMMENT_API_URI']);
        $this->assertSame('demo_id', $widgets['own']['COMMENT_FIELD']);
        $this->assertStringContainsString('<input type="hidden" name="demo_id" value="" />', $body);

        [, $ids, $widgets] = $this->open($this->systemAdmin(), 'commentdemoa/view/3');
        $this->assertSame(['view-detail', 'view-detail-comments'], $ids, '게시글 틀이 아닌 상세(base)에도 붙는다');
        $this->assertSame('demo_id', $widgets['view-detail-comments']['COMMENT_FIELD']);
        $this->assertArrayNotHasKey('VIEW_HTML', $widgets['view-detail']);

        [$body, $ids, $widgets] = $this->open($this->systemAdmin(), 'commentdemob/view/3');
        $this->assertSame([['view-detail'], ['view-detail']], [$ids, array_keys($widgets)]);
        $this->assertStringNotContainsString('data-comment=', $body);
    }

    /** 다른 화면의 widgets 에 놓아도 게시글 메뉴의 read 로 본다 */
    public function testBlocksNeedPermissionOfTheArticleMenu(): void
    {
        self::addDemoMenu(self::CLASS_NAME);
        self::grant('USR002', self::CLASS_NAME);
        [$id] = self::makeUser('USR002');

        // 메뉴 없음, 읽기 없음(등록·수정만)
        foreach ([null, '000000', '101000'] as $auth) {
            $this->setArticleGrant($auth);
            $client = $this->login($id);
            [$body, $ids, $widgets] = $this->open($client, 'commentdemo/board');
            $this->assertSame([[], []], [$ids, $widgets], json_encode($auth));
            $this->assertStringNotContainsString('data-comment=', $body);
            $this->assertDoesNotMatchRegularExpression('~api\\\\?/(comments|articleRead)~', $body);
            foreach (['c1', 'v1'] as $widget) $this->assertDenied(403, $client, "commentdemo/fragment/board/$widget?layout=modal");
        }

        $this->setArticleGrant('010000');
        [, $ids] = $this->open($this->login($id), 'commentdemo/board');
        $this->assertSame(['c1', 'v1', 'v1-comments', 'v2'], $ids);
    }

    /** 글 상세를 fragment 로: 화면 함수가 하던 일을 블록이 모두 하므로 컨트롤러에 함수가 없다. 권한은 화면과 같다 */
    public function testFragment(): void
    {
        $client = $this->systemAdmin();
        $response = $client->request('GET', '/admin/articles/fragment/view?layout=modal&key=5&m=1');
        $this->assertSame(200, $response->status, substr($response->body, 0, 300));
        $data = $response->json;
        $this->assertSame('view-detail--m1', $data['main']);
        $this->assertSame(['view-detail--m1', 'view-detail--m1-comments'], array_keys($data['widgets']));
        $this->assertSame('5', $data['widgets']['view-detail--m1']['CONTEXT']['KEY']);
        $this->assertSame('view-detail--m1', $data['widgets']['view-detail--m1-comments']['owner']);
        $this->assertStringEndsWith('/api/articleRead', $data['widgets']['view-detail--m1']['READ_API_URI']);
        $this->assertStringContainsString('data-widget="view-detail--m1-comments"', $data['html']);
        $this->assertDoesNotMatchRegularExpression('/<script|\son[a-z]+=/i', $data['html']);
        $this->assertNotEmpty(preg_grep('/BuilderComments\.js$/', $data['assets']));

        // 요청으로 API 를 고를 수 없다
        $forged = $client->request('GET', '/admin/articles/fragment/view?layout=modal&key=5&m=1&commentApi=users&settings[commentApi]=users&readApi=users')->body;
        $this->assertSame($response->body, $forged);
        $this->assertDenied(400, $client, 'articles/fragment/view');

        // 혼자 놓은 댓글
        $data = $client->request('GET', '/admin/commentdemo/fragment/board/c1?layout=modal&m=2')->json;
        $this->assertSame(['c1--m2', ['c1--m2'], 7], [$data['main'], array_keys($data['widgets']), $data['widgets']['c1--m2']['CONTEXT']['KEY']]);

        // 목록의 모달 상세는 전과 같이 댓글도 열람 기록도 없다
        $data = $client->request('GET', '/admin/articles/fragment/list/list-view?layout=modal&key=5&m=3')->json;
        $this->assertSame(['list-view--m3'], array_keys($data['widgets']));
        $this->assertArrayNotHasKey('READ_API_URI', $data['widgets']['list-view--m3']);

        [$id] = self::makeUser('USR002');
        $this->assertDenied(401, new ApiClient(), 'articles/fragment/view?key=5');
        foreach ([null, '000000', '100000'] as $auth) {
            $this->setArticleGrant($auth);
            $denied = $this->login($id);
            $this->assertDenied(403, $denied, 'articles/fragment/view?key=5');
            // 화면도 같다
            $this->assertStringNotContainsString('data-comment=', $denied->request('GET', '/admin/articles/view/5')->body);
        }
        $this->setArticleGrant('010000');
        $this->assertSame(200, $this->login($id)->request('GET', '/admin/articles/fragment/view?key=5')->status);
    }

    /** 댓글 내용은 쓴 그대로 저장·응답하고(화면이 이스케이프), 서버가 그린 화면에는 나오지 않는다 */
    public function testCommentTextIsNotInTheScreen(): void
    {
        $client = $this->systemAdmin();
        $attack = '<img src=x onerror=alert(172)>';
        $response = $client->request('POST', '/admin/api/comments/0', ['_mode' => 'add', '_event' => 'submit', 'comment_id' => 0, 'article_id' => 5, 'depth' => 0, 'parent_id' => 0, 'content' => $attack]);
        $this->assertSame(201, $response->status, $response->body);

        $list = $client->request('GET', '/admin/api/comments?article_id=5');
        $this->assertSame([$attack], array_column($list->json['data'], 'content'));
        $this->assertNotEmpty(preg_grep('#^Content-Type: application/json#i', $list->headers));
        $this->assertSame([], $client->request('GET', '/admin/api/comments?article_id=6')->json['data']);
        $this->assertStringNotContainsString('alert(172)', $client->request('GET', '/admin/articles/view/5')->body);
    }
}
