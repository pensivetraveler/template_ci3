<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Shop_product.php';

/**
 * 회원의 장바구니 (docs/builder/components.md 7-20). 화면(web/Cart·web/Shop)과 API(api/MemberCart)가 함께 쓴다.
 *  - 저장하는 것은 옵션 번호와 수량뿐이다. 가격·이름·품절은 볼 때마다 상품에서 다시 읽는다(findLines)
 *  - 상품이 보이는지는 Public_reader 가, 가격과 품절은 Shop_product 가 정한다
 *  - 재고를 줄이거나 예약하지 않는다. 상품과 옵션도 잠그지 않는다 — 주문할 때 잠그고 다시 본다(Member_order)
 *  - $userId 는 세션의 회원이다. 로그인을 확인한 뒤에만 부른다
 */
class Member_cart
{
    /** 한 줄에 담는 수량 */
    public const MAX_QUANTITY = 99;
    /** 회원 한 명이 담는 줄 */
    public const MAX_ITEMS = 100;

    /** @var CI_Controller */
    protected $CI;

    public function __construct()
    {
        $this->CI =& get_instance();
        $this->CI->load->library('public_reader', null, 'publicReader');
        $this->CI->load->library('shop_product', null, 'shopProduct');
    }

    /** 상품과 장바구니 표가 모두 있는 프로젝트인지 (docs/migrations 의 product-tables, cart-item) */
    public static function isEnabled(): bool
    {
        return Shop_product::hasTables() && get_instance()->db->table_exists('cart_item');
    }

    /**
     * 담는다. 이미 담은 옵션이면 수량을 더한다.
     * @return array {id} 또는 {error: 'quantity' 틀린 수량 | 'not_found' 없거나 닫힌 옵션 | 'max' 합한 수량이 넘침 | 'full' 줄이 넘침 | 'sold_out' | 'short' 재고가 합한 수량보다 적음}
     */
    public function add(string $userId, $variantId, $quantity): array
    {
        $quantity = self::parseQuantity($quantity);
        if($quantity === null) return ['error' => 'quantity'];
        $variantId = Public_reader::parseKey($variantId, true);
        if($variantId === null || !$this->lockMember($userId)) return ['error' => 'not_found'];

        $item = $this->query("SELECT cart_item_id, quantity FROM {$this->table()} WHERE user_id = ? AND variant_id = ?", [$userId, $variantId])[0] ?? null;
        $total = $quantity + (int)($item['quantity'] ?? 0);
        $problem = $this->findLines([$variantId => $total])[$variantId]['problem'];
        // 닫힌 상품은 다른 까닭보다 먼저, 없는 번호와 같은 답으로
        if($problem === 'closed' || $problem === 'removed') return ['error' => 'not_found'];
        if($problem === 'sold_out') return ['error' => 'sold_out'];
        if($total > self::MAX_QUANTITY) return ['error' => 'max'];
        if($problem !== '') return ['error' => $problem];

        if($item !== null) {
            $this->write("UPDATE {$this->table()} SET quantity = ?, updated_dt = ? WHERE cart_item_id = ?", [$total, date('Y-m-d H:i:s'), $item['cart_item_id']]);
            return ['id' => (string)$item['cart_item_id']];
        }
        if((int)$this->query("SELECT COUNT(*) AS cnt FROM {$this->table()} WHERE user_id = ?", [$userId])[0]['cnt'] >= self::MAX_ITEMS) return ['error' => 'full'];
        $this->write("INSERT INTO {$this->table()} (user_id, variant_id, quantity, created_dt) VALUES (?, ?, ?, ?)", [$userId, $variantId, $total, date('Y-m-d H:i:s')]);
        return ['id' => (string)$this->CI->db->insert_id()];
    }

    /** 자기 줄의 수량을 바꾼다. 재고가 모자라도 저장하고 까닭은 화면이 그 줄에 보인다. @return array {id} 또는 {error: 'quantity' | 'not_found'} */
    public function setQuantity(string $userId, $itemId, $quantity): array
    {
        $quantity = self::parseQuantity($quantity);
        if($quantity === null) return ['error' => 'quantity'];
        $itemId = $this->findOwn($userId, $itemId);
        if($itemId === null) return ['error' => 'not_found'];
        $this->write("UPDATE {$this->table()} SET quantity = ?, updated_dt = ? WHERE cart_item_id = ?", [$quantity, date('Y-m-d H:i:s'), $itemId]);
        return ['id' => $itemId];
    }

    /** 자기 줄을 지운다. 살 수 없게 된 줄도 지울 수 있다. @return array {id} 또는 {error: 'not_found'} */
    public function remove(string $userId, $itemId): array
    {
        $itemId = $this->findOwn($userId, $itemId);
        if($itemId === null) return ['error' => 'not_found'];
        $this->write("DELETE FROM {$this->table()} WHERE cart_item_id = ?", [$itemId]);
        return ['id' => $itemId];
    }

    /**
     * 화면에 보일 장바구니, 나중에 담은 것부터. 값은 이스케이프 전이다
     * @return array {items: [{id, variant_id, quantity, subtotal} + findLines 의 줄], count: 살 수 있는 줄의 수, total: 그 합계}
     */
    public function getCart(string $userId): array
    {
        $rows = $this->query("SELECT cart_item_id, variant_id, quantity FROM {$this->table()} WHERE user_id = ? ORDER BY cart_item_id DESC", [$userId]);
        $lines = $this->findLines(array_map('intval', array_column($rows, 'quantity', 'variant_id')));

        $cart = ['items' => [], 'count' => 0, 'total' => 0];
        foreach ($rows as $row) {
            $line = $lines[$row['variant_id']];
            $isOpen = $line['problem'] === '';
            $subtotal = $isOpen ? $line['price'] * (int)$row['quantity'] : null;
            $cart['items'][] = ['id' => (string)$row['cart_item_id'], 'variant_id' => (string)$row['variant_id'], 'quantity' => (int)$row['quantity'], 'subtotal' => $subtotal] + $line;
            $cart['count'] += $isOpen ? 1 : 0;
            $cart['total'] += (int)$subtotal;
        }
        return $cart;
    }

    /** 1 부터 MAX_QUANTITY 까지의 정수를 한 가지 모양으로만 받는다('01', '1.0', ' 1' 은 아니다). 틀리면 null */
    public static function parseQuantity($value): ?int
    {
        $value = Public_reader::parseKey($value, true);
        return $value !== null && strlen($value) < 10 && (int)$value <= self::MAX_QUANTITY ? (int)$value : null;
    }

    /**
     * 옵션마다 지금 보일 것과 살 수 없는 까닭. 담을 때와 보일 때 모두 이것으로 판정한다.
     * problem: '' 살 수 있음 | 'closed' 팔지 않는 상품(없거나 지웠거나 준비 중) | 'removed' 지운 옵션 | 'sold_out' | 'short' 재고가 수량보다 적음.
     * 팔지 않는 상품은 상세도 404 이므로 이름도 돌려주지 않는다. 지운 옵션도 옵션 이름과 가격은 뺀다
     * @param array $quantities [variant_id => 수량]
     * @return array [variant_id => {problem, product_id, name, option, image, price}]
     */
    private function findLines(array $quantities): array
    {
        $states = $this->CI->shopProduct->getVariantStates($quantities);
        $this->CI->publicReader->setMember(true);
        $products = array_column($this->CI->publicReader->getRecords('products', array_values(array_unique(array_column($states, 'product_id'))), ['product_id', 'product_name', 'thumbnail']), null, 'product_id');

        $lines = [];
        foreach (array_keys($quantities) as $variantId) {
            $state = $states[$variantId] ?? null;
            $product = $state === null ? null : $products[$state['product_id']] ?? null;
            $line = ['problem' => 'closed', 'product_id' => '', 'name' => '', 'option' => '', 'image' => '', 'price' => null];
            if($product !== null) {
                $line = ['problem' => 'removed', 'product_id' => (string)$product['product_id'], 'name' => (string)$product['product_name'], 'image' => (string)$product['thumbnail']] + $line;
                if(!$state['isDeleted']) {
                    $problem = $state['isSoldOut'] ? 'sold_out' : ($state['isShort'] ? 'short' : '');
                    $line = ['problem' => $problem, 'option' => $state['name'], 'price' => $state['price']] + $line;
                }
            }
            $lines[$variantId] = $line;
        }
        return $lines;
    }

    /**
     * 같은 회원의 쓰기를 차례로 세운다. 요청 트랜잭션의 첫 조회여야 한다 — 그 뒤의 조회가 앞 요청이 저장한 것을 본다(Member_article::lock 과 같음).
     * 그래서 동시에 담아도 줄이 하나이고 수량과 줄 수가 맞는다. 그 사이에 탈퇴한 회원이면 false.
     * 주문(Member_order::create)도 이것으로 시작한다
     */
    public function lockMember(string $userId): bool
    {
        $user = $this->CI->db->escape_identifiers($this->CI->db->dbprefix('user'));
        return count($this->query("SELECT user_id FROM {$user} WHERE user_id = ? AND withdraw_yn = 'N' AND del_yn = 'N' FOR UPDATE", [$userId])) > 0;
    }

    /** 이 회원의 줄이면 번호, 없거나 남의 것이면 null. 남의 줄을 잠그지 않게 확인한 다음에 고친다 */
    private function findOwn(string $userId, $itemId): ?string
    {
        $itemId = Public_reader::parseKey($itemId, true);
        if($itemId === null || !$this->lockMember($userId)) return null;
        return count($this->query("SELECT cart_item_id FROM {$this->table()} WHERE cart_item_id = ? AND user_id = ?", [$itemId, $userId])) ? $itemId : null;
    }

    private function table(): string
    {
        return $this->CI->db->escape_identifiers($this->CI->db->dbprefix('cart_item'));
    }

    /** 실패를 "없음"으로 답하지 않는다 (Member_article::query) */
    private function query(string $sql, array $binds): array
    {
        $result = $this->CI->db->query($sql, $binds);
        if(!$result) throw new RuntimeException('Member_cart: query failed');
        return $result->result_array();
    }

    private function write(string $sql, array $binds): void
    {
        if(!$this->CI->db->query($sql, $binds)) throw new RuntimeException('Member_cart: write failed');
    }
}
