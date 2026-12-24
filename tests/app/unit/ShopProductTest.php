<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'libraries/Shop_product.php';

/** 목록의 가격은 상품이 몇이든 조회 한 번이고, 조회 실패를 "품절"로 보이지 않는다 (빌더-240). 규칙은 통합 시험 ShopPageTest */
class ShopProductTest extends TestCase
{
    private function reader($result): array
    {
        $db = new class($result) {
            public array $queries = [];
            private $result;
            public function __construct($result) { $this->result = $result; }
            public function dbprefix(string $name): string { return "tbl_$name"; }
            public function escape_identifiers(string $name): string { return "`$name`"; }
            public function query(string $sql, array $binds) { $this->queries[] = [$sql, $binds]; return $this->result; }
        };
        $class = new ReflectionClass(Shop_product::class);
        $reader = $class->newInstanceWithoutConstructor();
        $property = $class->getProperty('CI');
        $property->setAccessible(true);
        $property->setValue($reader, (object)['db' => $db]);
        return [$reader, $db];
    }

    public function testOneQueryForManyProducts(): void
    {
        [$reader, $db] = $this->reader(new class { public function result_array(): array { return [['product_id' => '3', 'price' => '100', 'cnt' => '2', 'low' => '-10', 'high' => '5', 'open_low' => null, 'open_high' => null]]; } });
        $ids = array_map('strval', range(1, 100));
        $this->assertSame([3 => ['low' => 90, 'high' => 105, 'isSoldOut' => true, 'count' => 2]], $reader->getOffers($ids));
        $this->assertCount(1, $db->queries);
        $this->assertSame($ids, $db->queries[0][1]);
        $this->assertSame([], $reader->getOffers([]));
        $this->assertCount(1, $db->queries);
    }

    public function testFailedQueryIsNotSoldOut(): void
    {
        $this->expectException(RuntimeException::class);
        $this->reader(false)[0]->getOffers(['1']);
    }
}
