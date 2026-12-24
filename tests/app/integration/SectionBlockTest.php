<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 구역(sections)·반응형 칸·정의의 platforms·정의 파일과 뷰만으로 더한 블록 (빌더-193, docs/builder/components.md 7-12)
 */
class SectionBlockTest extends ApiTestCase
{
    use DemoResource;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $widget = function (string $id, string $component, array $settings = [], array $more = []): array {
            return ['id' => $id, 'component' => "block.$component", 'settings' => $settings] + $more;
        };
        $screen = function (array $widgets, array $sections = []): array {
            return ['category' => 'blank', 'access' => 'public', 'widgets' => $widgets] + ($sections ? ['sections' => $sections] : []);
        };
        $note = function (string $id, array $more = [], string $text = ''): array {
            return ['id' => $id, 'component' => 'block.demo-note', 'settings' => ['text' => $text ?: "note <$id>"]] + $more;
        };
        $page = ['category' => 'page', 'type' => 'page', 'subtype' => 'base'];
        $fields = [['field' => 'demo_id', 'type' => 'hidden', 'subtype' => 'identifier'], ['field' => 'name', 'label' => 'lang:company.company_name']];

        // 새 블록: 정의 파일과 뷰만 더한다. demo-list 는 컨트롤러의 준비 함수를 하나 쓴다
        $definition = ['title' => 'Demo', 'description' => 'Demo.', 'category' => 'data', 'version' => 1, 'kind' => 'static', 'save' => []];
        self::writeDemo('config/extra/web/components/block.demo-note.php', '<?php return '.var_export(['name' => 'block.demo-note', 'props' => ['text' => ['type' => 'string'], 'view' => ['type' => 'string']], 'render' => ['path' => 'block', 'view' => 'block_demo_note']] + $definition, true).';');
        self::writeDemo('config/extra/web/components/block.demo-list.php', '<?php return '.var_export(['name' => 'block.demo-list', 'props' => ['count' => ['type' => 'int']], 'prepare' => 'demo_list', 'render' => ['path' => 'block', 'view' => 'block_demo_list']] + $definition, true).';');
        self::writeDemo('views/web/layout/block_demo_note.php', '<p data-widget="<?=$blockId?>"><?=html_escape($settings["text"] ?? "")?>|<?=implode(",", array_keys($settings))?></p>');
        self::writeDemo('views/web/layout/block_demo_list.php', '<ul data-widget="<?=$blockId?>"><?php foreach ($rows as $row): ?><li><?=$row?></li><?php endforeach; ?></ul>');

        self::makeDemo('sectiondemo', [
            'route' => $page + [
                'properties' => ['baseMethod' => 'page'],
                'methods' => [
                    'page' => $screen([
                        $note('n1', ['colspan' => ['base' => 12, 'lg' => 7]]),
                        $note('n2', ['section' => 'low', 'colspan' => 4, 'hide' => ['base']]),
                        $note('n3', ['section' => 'top', 'hide' => ['md', 'lg']]),
                        $note('n4', ['section' => 'gone']),
                        $widget('m1', 'list', ['resource' => 'sectiondemo', 'method' => 'closed'], ['section' => 'members']),
                    ], [
                        ['id' => 'top', 'width' => 'full', 'background' => 'primary-soft', 'space' => 'lg'],
                        ['id' => 'members', 'background' => 'dark'],
                        ['id' => 'low', 'hide' => ['lg']],
                    ]),
                    'empty' => $screen([$widget('e1', 'list', ['resource' => 'sectiondemo', 'method' => 'closed'])], [['id' => 'only']]),
                    'closed' => ['category' => 'list', 'type' => 'table', 'subtype' => 'datatable', 'access' => 'member'],
                    'prepared' => $screen([$widget('p1', 'demo-list', ['count' => 2]), $widget('p2', 'demo-list', ['count' => 0]), $widget('p3', 'demo-list')]),
                    // 쓸 수 없는 블록과 뷰 이름을 바꾸려는 설정
                    'denied' => $screen([
                        $note('ok'), $widget('d1', 'menu-list'), $widget('d2', 'system-config'), $widget('d3', 'log-list', ['resource' => 'sectiondemo', 'method' => 'logs']),
                        $widget('d4', 'excel-import', ['resource' => 'sectiondemo']), $widget('d5', 'menu-auth'), $widget('d6', 'system-code'),
                        $widget('d7', 'view', ['resource' => 'sectiondemo', 'key' => 1, 'subtype' => 'modal']),
                        ['id' => 'd8', 'component' => 'block.demo-note/../../page/home'], ['id' => 'd9', 'component' => 'block._base'], ['id' => 'd10', 'component' => 'field.quill'],
                        ['id' => 'd11', 'component' => 'block.demo-note', 'kind' => 'list', 'render' => ['view' => 'block_list'], 'settings' => ['text' => 'x', 'view' => 'block_list', 'kind' => 'list']],
                    ]),
                    'logs' => ['category' => 'list', 'type' => 'log', 'subtype' => 'access', 'access' => 'public'],
                    'list' => ['category' => 'list', 'type' => 'log', 'subtype' => 'access', 'access' => 'public'],
                    'excel' => ['category' => 'excel', 'access' => 'public'],
                ],
            ],
            'list' => $fields, 'form' => $fields,
        ], '    protected function prepareBlockDemoList(array $settings, string $id): ?array { $n = $settings["count"] ?? 1; return $n ? ["rows" => range(1, $n), "blockId" => "stolen"] : null; }
    public function logs() { echo "screen:logs"; }', 'web');

        // 관리자 화면에서도 같다. 차트는 정의를 바꿔 web 에서만 쓰게 한다
        $chart = include APPPATH.'config/extra/builder/components/block.chart.php';
        self::writeDemo('config/extra/admin/components/block.chart.php', '<?php return '.var_export(['platforms' => ['web']] + $chart, true).';');
        $list = ['resource' => 'articles', 'limit' => 5];
        self::makeDemo('sectionadmin', ['route' => $page + ['properties' => ['baseMethod' => 'page'], 'methods' => ['page' => ['category' => 'blank',
            'sections' => [['id' => 'a'], ['id' => 'b', 'background' => 'muted']],
            'widgets' => [
                $widget('l1', 'list', $list + ['filter' => 'f1'], ['section' => 'b', 'colspan' => ['base' => 6]]), $widget('f1', 'filter', [], ['section' => 'a']),
                $widget('s1', 'stat', ['resource' => 'articles'], ['section' => 'b']), $widget('g1', 'stat', ['resource' => 'articles'], ['section' => 'gone']), $widget('c1', 'chart', ['resource' => 'articles', 'type' => 'bar', 'group' => 'open_yn']),
            ]]]]]);
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDemo();
        parent::tearDownAfterClass();
    }

    private function xpath(string $body): DOMXPath
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$body);
        return new DOMXPath($dom);
    }

    /** [구역 id => [블록 id => 칸 클래스]] */
    private function layout(string $body): array
    {
        $xpath = $this->xpath($body);
        $layout = [];
        foreach ($xpath->query('//section[@data-section]') as $section) {
            foreach ($xpath->query('./div/div', $section) as $column) {
                $id = $xpath->evaluate('string(.//@data-widget)', $column);
                $layout[$section->getAttribute('data-section')][$id] = $column->getAttribute('class');
            }
        }
        return $layout;
    }

    public function testSectionsOnWebPage(): void
    {
        $response = (new ApiClient())->request('GET', '/sectiondemo/page');
        $this->assertSame(200, $response->status, substr($response->body, 0, 300));
        // 적지 않으면 첫 구역, 없는 구역을 가리키는 블록과 보일 블록이 없는 구역은 그리지 않는다
        $this->assertSame([
            'top' => ['n1' => 'col-12 col-lg-7', 'n3' => 'col-md-12 d-md-none'],
            'low' => ['n2' => 'col-md-4 d-none d-md-block'],
        ], $this->layout($response->body));
        $this->assertStringContainsString('class="builder-section builder-section-width-full builder-section-background-primary-soft builder-section-space-lg"', $response->body);
        $this->assertStringContainsString('builder-section-space-base d-lg-none"', $response->body);
        $this->assertStringContainsString('note &lt;n1&gt;|text', $response->body);

        [$member] = self::makeUser('USR010');
        $this->assertSame(['top', 'members', 'low'], array_keys($this->layout($this->login($member)->request('GET', '/sectiondemo/page')->body)));
    }

    /** 구역을 그린 화면만 전체 폭 틀이다 (빌더-196) */
    public function testSectionScreenIsFullWidth(): void
    {
        $guest = new ApiClient();
        $this->assertStringContainsString('<main id="content" class="builder-full-width">', $guest->request('GET', '/sectiondemo/page')->body);
        $this->assertStringContainsString('<main id="content" class="container-xxl py-6">', $guest->request('GET', '/sectiondemo/prepared')->body);
        // 구역이 있어도 보일 블록이 없으면 안내 문구가 가운데 폭에 나온다
        $empty = $guest->request('GET', '/sectiondemo/empty')->body;
        $this->assertStringContainsString('data-widgets-empty', $empty);
        $this->assertStringContainsString('class="container-xxl py-6"', $empty);
        $this->assertStringNotContainsString('data-section', $empty);
    }

    public function testSectionsDoNotChangeFragmentFilterAndData(): void
    {
        $client = $this->systemAdmin();
        $body = $client->request('GET', '/admin/sectionadmin/page')->body;
        $this->assertSame(['a' => ['f1' => 'col-md-12'], 'b' => ['l1' => 'col-6', 's1' => 'col-md-12']], $this->layout($body));
        $this->assertMatchesRegularExpression('/"l1":\{.*"filter":"f1"/s', $body);
        $this->assertStringContainsString('"s1":{', $body);
        $this->assertStringNotContainsString('"g1":{', $body, '없는 구역의 블록은 설정(common.WIDGETS)도 없다');

        $fragment = $client->request('GET', '/admin/sectionadmin/fragment/page/l1');
        $this->assertSame([200, 'l1'], [$fragment->status, $fragment->json['main'] ?? null]);
        $this->assertStringNotContainsString('data-section', $fragment->json['html']);
        $this->assertSame(200, $client->request('GET', '/admin/api/articles/widgetData?source=sectionadmin/page/s1')->status);

        $fragment = (new ApiClient())->request('GET', '/sectiondemo/fragment/page/n2?m=1');
        $this->assertSame(['n2--m1', 'Demo', ['n2--m1' => ['component' => 'block.demo-note']]], [$fragment->json['main'], $fragment->json['title'], $fragment->json['widgets']]);
        $this->assertStringContainsString('data-widget="n2--m1"', $fragment->json['html']);
    }

    /** 준비 함수의 값은 뷰로만 가고 blockId 를 바꾸지 못한다. null 이면 HTML 도 설정도 없다 */
    public function testPreparedBlock(): void
    {
        $guest = new ApiClient();
        $xpath = $this->xpath($guest->request('GET', '/sectiondemo/prepared')->body);
        $this->assertSame([2, 0, 1, 0], array_map(function ($id) use ($xpath) { return $xpath->query("//ul[@data-widget='$id']/li")->length; }, ['p1', 'p2', 'p3', 'stolen']));
        $this->assertSame(0, $xpath->query("//*[@data-widget='p2']")->length);
        $this->assertSame(403, $guest->request('GET', '/sectiondemo/fragment/prepared/p2')->status);
        $this->assertSame(404, $guest->request('GET', '/sectiondemo/prepareBlockDemoList')->status);
    }

    public function testForbiddenBlocksAreRefused(): void
    {
        foreach (['비로그인' => new ApiClient(), '관리자' => $this->systemAdmin()] as $who => $client) {
            $response = $client->request('GET', '/sectiondemo/denied');
            $this->assertSame(200, $response->status, substr($response->body, 0, 300));
            $ids = [];
            foreach ($this->xpath($response->body)->query('//@data-widget') as $node) $ids[] = $node->nodeValue;
            $this->assertSame(['ok', 'd11'], $ids, $who);
            $this->assertStringContainsString('x|text,view</p>', $response->body, '정의에 없는 settings 는 버리고, 있는 것도 뷰를 바꾸지 못한다');

            foreach (['d1', 'd2', 'd3', 'd4', 'd5', 'd6', 'd7', 'd9', 'd10'] as $id) {
                $fragment = $client->request('GET', "/sectiondemo/fragment/denied/$id");
                $this->assertSame([403, ['msg']], [$fragment->status, array_keys($fragment->json)], "$id $who");
            }
            // widgets 를 적지 않고 그 블록으로 그리는 화면
            foreach (['logs', 'list', 'excel'] as $method) $this->assertSame(404, $client->request('GET', "/sectiondemo/$method")->status, "$method $who");
            $this->assertSame(403, $client->request('GET', '/sectiondemo/fragment/list')->status, $who);
        }
    }

    public function testForbiddenDataIsRefused(): void
    {
        $client = $this->systemAdmin();
        $this->assertStringNotContainsString('data-widget="c1"', $client->request('GET', '/admin/sectionadmin/page')->body);
        $this->assertSame(403, $client->request('GET', '/admin/sectionadmin/fragment/page/c1')->status);
        $this->assertSame(404, $client->request('GET', '/admin/api/articles/widgetData?source=sectionadmin/page/c1')->status);
    }
}
