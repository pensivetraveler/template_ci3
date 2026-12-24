<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 블록이 어느 메뉴의 권한을 쓰는지 (v4.0 감사)
 */
class BlockMenuTest extends ApiTestCase
{
    use DemoResource;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $list = ['category' => 'list', 'type' => 'table', 'subtype' => 'datatable', 'properties' => ['formExist' => false]];
        $fields = [['field' => 'demo_id', 'type' => 'hidden', 'subtype' => 'identifier'], ['field' => 'name', 'label' => 'lang:company.company_name']];
        $resource = function (array $methods) use ($fields): array {
            return ['route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'properties' => ['baseMethod' => 'list'], 'methods' => $methods], 'list' => $fields, 'form' => $fields];
        };
        self::makeDemo('menuchild', $resource(['list' => $list]));
        self::makeDemo('menusplit', $resource([
            'list' => $list,
            'other' => $list,
            'board' => ['category' => 'blank', 'widgets' => [
                ['id' => 'same', 'component' => 'block.list', 'settings' => ['resource' => 'menusplit', 'method' => 'list']],
                ['id' => 'split', 'component' => 'block.list', 'settings' => ['resource' => 'menusplit', 'method' => 'other']],
                ['id' => 'child', 'component' => 'block.list', 'settings' => ['resource' => 'menuchild']],
            ]],
        ]));
        self::addDemoMenu('menusplit');
        self::addDemoMenu('menusplit', 'other');
        self::addDemoMenu('menuchild', 'index', true);
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDemo();
        parent::tearDownAfterClass();
    }

    private function blocks(ApiClient $client): array
    {
        $response = $client->request('GET', '/admin/menusplit/board');
        $this->assertSame(200, $response->status);
        preg_match_all('/data-widget="([a-z]+)"/', $response->body, $m);
        return $m[1];
    }

    public function testBlockUsesTheMenuOfItsScreen(): void
    {
        [$id] = self::makeUser('USR002');
        self::grant('USR002', 'menusplit');
        $this->assertSame(['same'], $this->blocks($this->login($id)), '자기 메뉴가 따로 있는 같은 class 의 화면, 권한을 보지 않는 상위 메뉴 아래의 메뉴');
        self::grant('USR002', 'menusplit', '111111', 'other');
        $this->assertSame(['same', 'split'], $this->blocks($this->login($id)));
        self::grant('USR002', 'menuchild');
        $this->assertSame(['same', 'split', 'child'], $this->blocks($this->login($id)));
        $this->assertSame(['same', 'split', 'child'], $this->blocks($this->systemAdmin()));
    }
}
