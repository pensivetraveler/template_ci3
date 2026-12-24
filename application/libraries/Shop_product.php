<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 방문자에게 보일 상품의 가격·옵션·품절·추가 이미지 (docs/builder/components.md 7-20).
 *  - 상품이 보이는지는 보지 않는다. Public_reader 가 돌려준 상품의 번호만 넘긴다
 *  - 재고 수량·SKU·원가는 읽어서 돌려주지 않는다. 재고는 살 수 있는지만
 *  - 가격은 늘 상품의 기본 가격 + 옵션의 차이다. 값은 이스케이프 전이다
 */
class Shop_product
{
    /** 지금 살 수 있는 옵션 (v 는 옵션 표) */
    private const IS_OPEN = "(v.stock_yn = 'N' OR v.stock_qty > 0)";

    /** @var CI_Controller */
    protected $CI;

    public function __construct()
    {
        $this->CI =& get_instance();
    }

    /** 상품 표가 모두 있는 프로젝트인지 (docs/migrations 의 product-tables). 하나라도 없으면 상품·장바구니·주문을 모두 닫는다 */
    public static function hasTables(): bool
    {
        $db = get_instance()->db;
        return $db->table_exists('product') && $db->table_exists('product_variant') && $db->table_exists('product_image');
    }

    /**
     * 상품마다 대표 가격. 상품이 몇이든 조회는 한 번이다.
     * 살 수 있는 옵션이 있으면 그 가운데서, 모두 품절이면 전체에서 고른다 — 살 수 없는 값을 "부터"로 보이지 않는다
     * @param string[] $productIds
     * @return array [product_id => {low, high, isSoldOut, count}]
     */
    public function getOffers(array $productIds): array
    {
        if(!count($productIds)) return [];
        $open = 'IF('.self::IS_OPEN.', v.price_add, NULL)';
        $rows = $this->query("SELECT p.product_id, p.price, COUNT(*) AS cnt, MIN(v.price_add) AS low, MAX(v.price_add) AS high, MIN({$open}) AS open_low, MAX({$open}) AS open_high"
            ." FROM {$this->table('product')} p JOIN {$this->table('product_variant')} v ON v.product_id = p.product_id AND v.del_yn = 'N'"
            .' WHERE p.product_id IN ('.implode(', ', array_fill(0, count($productIds), '?')).') GROUP BY p.product_id, p.price', array_values($productIds));

        $offers = [];
        foreach ($rows as $row) {
            $isSoldOut = $row['open_low'] === null;
            $offers[$row['product_id']] = [
                'low' => (int)$row['price'] + (int)$row[$isSoldOut ? 'low' : 'open_low'],
                'high' => (int)$row['price'] + (int)$row[$isSoldOut ? 'high' : 'open_high'],
                'isSoldOut' => $isSoldOut,
                'count' => (int)$row['cnt'],
            ];
        }
        return $offers;
    }

    /** 한 상품의 옵션 [{variant_id, name, price, isSoldOut}], 관리자가 정한 순서로. 옵션이 없는 상품은 이름이 빈 한 줄 */
    public function getVariants(string $productId): array
    {
        return array_map(function (array $row): array {
            return ['variant_id' => (string)$row['variant_id'], 'name' => (string)$row['option_name'], 'price' => (int)$row['price'] + (int)$row['price_add'], 'isSoldOut' => !$row['is_open']];
        }, $this->query('SELECT v.variant_id, v.option_name, v.price_add, p.price, '.self::IS_OPEN.' AS is_open'
            ." FROM {$this->table('product')} p JOIN {$this->table('product_variant')} v ON v.product_id = p.product_id AND v.del_yn = 'N'"
            .' WHERE p.product_id = ? ORDER BY v.sort_order, v.variant_id', [$productId]));
    }

    /**
     * 번호를 아는 옵션 여럿의 지금 상태(장바구니). 조회는 한 번이고, 없는 번호는 빠진다.
     * 지운 옵션도 돌려주고 상품이 보이는지도 보지 않는다 → 부르는 쪽이 isDeleted 와 Public_reader 로 거른다
     * @param array $quantities [variant_id => 사려는 수량]
     * @return array [variant_id => {product_id, name, price, isDeleted, isSoldOut, isShort}]. isShort 는 팔고 있지만 재고가 그 수량보다 적은 것
     */
    public function getVariantStates(array $quantities): array
    {
        if(!count($quantities)) return [];
        $states = [];
        foreach ($this->query('SELECT v.variant_id, v.product_id, v.option_name, v.price_add, v.stock_yn, v.stock_qty, v.del_yn, p.price, '.self::IS_OPEN.' AS is_open'
            ." FROM {$this->table('product_variant')} v JOIN {$this->table('product')} p ON p.product_id = v.product_id"
            .' WHERE v.variant_id IN ('.implode(', ', array_fill(0, count($quantities), '?')).')', array_map('strval', array_keys($quantities))) as $row) {
            $states[$row['variant_id']] = [
                'product_id' => (string)$row['product_id'],
                'name' => (string)$row['option_name'],
                'price' => (int)$row['price'] + (int)$row['price_add'],
                'isDeleted' => $row['del_yn'] !== 'N',
                'isSoldOut' => !$row['is_open'],
                'isShort' => $row['is_open'] && $row['stock_yn'] === 'Y' && (int)$row['stock_qty'] < (int)$quantities[$row['variant_id']],
            ];
        }
        return $states;
    }

    /** 대표 이미지 말고 더 보일 이미지 [{url, alt}]. 비공개·없는 파일은 뺀다 */
    public function getImages(string $productId): array
    {
        $images = [];
        foreach ($this->query("SELECT i.alt_text, f.file_link FROM {$this->table('product_image')} i JOIN {$this->table('file')} f ON f.file_id = i.file_id"
            .' WHERE i.product_id = ? ORDER BY i.sort_order, i.file_id', [$productId]) as $row) {
            $url = private_file_class($row['file_link']) === null ? get_file_url($row['file_link']) : '';
            if($url !== '') $images[] = ['url' => $url, 'alt' => (string)$row['alt_text']];
        }
        return $images;
    }

    public static function formatPrice(int $price, bool $isFrom = false): string
    {
        return sprintf(lang($isFrom ? 'shop.price_from' : 'shop.price'), number_format($price));
    }

    private function table(string $name): string
    {
        return $this->CI->db->escape_identifiers($this->CI->db->dbprefix($name));
    }

    private function query(string $sql, array $binds): array
    {
        $result = $this->CI->db->query($sql, $binds);
        // 조회 실패를 "옵션 없음"으로 보이지 않는다 → 500
        if(!$result) throw new RuntimeException('Shop_product: query failed');
        return $result->result_array();
    }
}
