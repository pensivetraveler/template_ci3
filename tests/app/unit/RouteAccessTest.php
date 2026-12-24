<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'helpers/builder/builder_route_helper.php';

/**
 * 사용자 페이지 화면을 누가 여는지 (빌더-190, docs/builder/v5-web-pages.md 2-4). 적지 않았거나 틀린 값은 닫힌 쪽이다
 */
class RouteAccessTest extends TestCase
{
    public function testAccessValue(): void
    {
        $route = ['methods' => [
            'open' => ['access' => 'public'], 'grade' => ['access' => ['USR010', 5]], 'none' => [], 'typo' => ['access' => 'publik'], 'code' => ['access' => 'USR010'], 'null' => ['access' => null],
        ]];
        $this->assertSame('public', get_route_access($route, 'open'));
        $this->assertSame(['USR010'], get_route_access($route, 'grade'));
        $this->assertSame('member', get_route_access($route, 'none'));
        $this->assertSame('member', get_route_access($route, 'missing'));
        foreach (['typo', 'code', 'null'] as $method) $this->assertSame([], get_route_access($route, $method), $method);

        // 예전 allowNoLogin 은 access 를 적지 않은 메서드만 연다
        $route['properties'] = ['allowNoLogin' => true];
        $route['methods']['closed'] = ['access' => 'member'];
        $this->assertSame('public', get_route_access($route, 'none'));
        $this->assertSame('member', get_route_access($route, 'closed'));
        $this->assertSame([], get_route_access($route, 'typo'));
        $this->assertSame('member', get_route_access($route, 'missing'));
    }

    public function testWhoIsAllowed(): void
    {
        $expected = [
            // access, 비로그인, USR010, USR000
            ['public', true, true, true],
            ['guest', true, false, false],
            ['member', false, true, true],
            [['USR010'], false, true, false],
            [[], false, false, false],
        ];
        foreach ($expected as [$access, $guest, $member, $admin]) {
            $name = json_encode($access);
            $this->assertSame($guest, is_route_access_allowed($access, null), $name);
            $this->assertSame($member, is_route_access_allowed($access, 'USR010'), $name);
            $this->assertSame($admin, is_route_access_allowed($access, 'USR000'), $name);
        }
    }
}
