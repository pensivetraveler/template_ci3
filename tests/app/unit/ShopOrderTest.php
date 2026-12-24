<?php
use PHPUnit\Framework\TestCase;

/** 주문 상태표 (빌더-248): 적은 이동만 되고, 끝난 주문은 움직이지 않으며, 상태마다 화면에 보일 이름이 있다 */
class ShopOrderTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once APPPATH.'libraries/Shop_order.php';
    }

    private static function make(): Shop_order
    {
        return (new ReflectionClass(Shop_order::class))->newInstanceWithoutConstructor();
    }

    public function testMoves(): void
    {
        $this->assertSame([
            'pending' => ['paid', 'cancelled', 'expired'], 'paid' => ['preparing', 'cancelled'], 'preparing' => ['shipped'], 'shipped' => ['completed'],
            'completed' => [], 'cancelled' => [], 'expired' => [],
        ], Shop_order::MOVES);
        foreach (['korean', 'english'] as $language) {
            $lang = [];
            include APPPATH."language/$language/web/order_lang.php";
            foreach (array_keys(Shop_order::MOVES) as $status) $this->assertNotEmpty($lang['order']['status_'.$status] ?? '', "$language $status");
            $keys[] = array_keys($lang['order']);
        }
        $this->assertSame($keys[0], $keys[1]);
    }

    /** 사람과 자동 처리가 할 수 있는 이동. 결제 완료로 옮기기(W22)와 결제한 주문의 취소(W23)는 아무에게도 열려 있지 않다 */
    public function testAllowed(): void
    {
        $this->assertSame([
            'member' => ['pending' => ['cancelled']],
            'admin' => ['pending' => ['cancelled'], 'paid' => ['preparing'], 'preparing' => ['shipped'], 'shipped' => ['completed']],
            'system' => ['pending' => ['expired']],
        ], Shop_order::ALLOWED);
        foreach (Shop_order::ALLOWED as $moves) foreach ($moves as $from => $list) $this->assertSame([], array_diff($list, Shop_order::MOVES[$from]));
        $this->assertSame(['cancelled'], Shop_order::getMoves('admin', 'pending'));
        foreach ([['member', 'paid'], ['admin', 'cancelled'], ['admin', 'nothing'], ['nobody', 'pending']] as [$by, $from]) $this->assertSame([], Shop_order::getMoves($by, $from));
    }

    /** DB 에 가기 전에 거절한다(여기에는 DB 가 없다) */
    public function testOtherMovesAreRefused(): void
    {
        $statuses = array_merge(array_keys(Shop_order::MOVES), ['nothing', '']);
        foreach (['member', 'admin', 'system', 'nobody'] as $by) foreach ($statuses as $from) foreach (array_diff($statuses, Shop_order::ALLOWED[$by][$from] ?? []) as $to) {
            try {
                self::make()->move('1', $from, $to, $by, '1');
                $this->fail("$by $from -> $to");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString("from $from to $to", $e->getMessage());
            }
        }
    }

    /** 관리자 화면의 상태 이름은 회원 화면과 같고, 옮길 때마다 버튼과 확인 글이 있다 */
    public function testAdminTexts(): void
    {
        foreach (['korean', 'english'] as $language) {
            $texts = [];
            foreach (['web', 'admin'] as $flag) {
                $lang = [];
                include APPPATH."language/$language/$flag/order_lang.php";
                $texts[$flag] = $lang['order'];
            }
            foreach (array_keys(Shop_order::MOVES) as $status) $this->assertSame($texts['web']['status_'.$status], $texts['admin']['status_'.$status]);
            foreach (Shop_order::ALLOWED['admin'] as $list) foreach ($list as $to) foreach (['', '_confirm'] as $end) $this->assertNotEmpty($texts['admin']["move_$to$end"]);
            foreach (array_keys(Shop_order::ALLOWED) as $by) $this->assertNotEmpty($texts['admin']['actor_'.$by]);
            $keys[] = array_keys($texts['admin']);
        }
        $this->assertSame($keys[0], $keys[1]);
    }
}
