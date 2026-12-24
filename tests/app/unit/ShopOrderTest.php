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

    /** DB 에 가기 전에 거절한다(여기에는 DB 가 없다) */
    public function testOtherMovesAreRefused(): void
    {
        foreach (Shop_order::MOVES as $from => $allowed) foreach (array_merge(array_diff(array_keys(Shop_order::MOVES), $allowed), ['nothing']) as $to) {
            try {
                self::make()->move('1', $from, $to);
                $this->fail("$from -> $to");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString($to, $e->getMessage());
            }
        }
        $this->expectException(InvalidArgumentException::class);
        self::make()->move('1', 'nothing', Shop_order::PAID);
    }
}
