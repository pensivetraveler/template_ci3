<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 주문의 상태와 설정 (docs/builder/components.md 7-21). 상태를 바꾸는 곳은 move() 하나다.
 *  - 주문을 만들 때 재고를 빼고(Member_order), 취소·만료로 옮길 때 여기서 되돌린다
 *  - 상태는 조건부 UPDATE 로 바꾼다. 두 곳에서 동시에 옮겨도 한 번만 되고 재고도 한 번만 돌아온다
 *  - 누가 어디로 옮길 수 있는지는 ALLOWED 하나가 정하고, 옮길 때마다 tbl_order_log 에 남긴다
 */
class Shop_order
{
    public const PENDING = 'pending';
    public const PAID = 'paid';
    public const PREPARING = 'preparing';
    public const SHIPPED = 'shipped';
    public const COMPLETED = 'completed';
    public const CANCELLED = 'cancelled';
    public const EXPIRED = 'expired';

    /** [지금 상태 => 옮길 수 있는 상태]. 화면의 이름은 language/{언어}/web/order_lang.php 의 status_{상태} */
    public const MOVES = [
        self::PENDING => [self::PAID, self::CANCELLED, self::EXPIRED],
        self::PAID => [self::PREPARING, self::CANCELLED],
        self::PREPARING => [self::SHIPPED],
        self::SHIPPED => [self::COMPLETED],
        self::COMPLETED => [],
        self::CANCELLED => [],
        self::EXPIRED => [],
    ];

    /** 옮기는 쪽. tbl_order_log.actor 의 값 */
    public const BY_MEMBER = 'member';
    public const BY_ADMIN = 'admin';
    public const BY_SYSTEM = 'system';

    /**
     * 지금 열어 둔 이동 [옮기는 쪽 => [지금 상태 => 옮길 상태]]. 버튼과 move() 가 함께 본다. MOVES 에 있어도 여기 없으면 아무도 옮기지 못한다.
     *  - 결제 완료로 옮기는 것은 결제 승인(W22)만 한다: BY_SYSTEM 의 결제 대기에 PAID 를 더한다
     *  - 결제한 주문의 취소는 환불(W23)과 함께 연다. 지금 열면 돈은 받은 채 주문만 취소된다
     */
    public const ALLOWED = [
        self::BY_MEMBER => [self::PENDING => [self::CANCELLED]],
        self::BY_ADMIN => [
            self::PENDING => [self::CANCELLED],
            self::PAID => [self::PREPARING],
            self::PREPARING => [self::SHIPPED],
            self::SHIPPED => [self::COMPLETED],
        ],
        self::BY_SYSTEM => [self::PENDING => [self::EXPIRED]],
    ];

    /** .env 의 값 [기본값, 최소, 최대] */
    private const SETTINGS = [
        'ORDER_SHIPPING_FEE' => [0, 0, 999999999],
        'ORDER_FREE_SHIPPING_OVER' => [0, 0, 999999999],
        'ORDER_EXPIRE_MINUTES' => [30, 1, 10080],
        'ORDER_PENDING_MAX' => [3, 1, 100],
    ];
    /** 한 번에 읽는 만료할 주문 */
    private const EXPIRE_CHUNK = 500;

    /** @var CI_Controller */
    protected $CI;

    public function __construct()
    {
        $this->CI =& get_instance();
    }

    /** 주문을 받는 프로젝트인지. 기본은 받지 않는다(.env WEB_ORDER) */
    public static function isEnabled(): bool
    {
        if(!filter_var(getenv('WEB_ORDER'), FILTER_VALIDATE_BOOLEAN) || !self::hasTables()) return false;
        $db = get_instance()->db;
        return $db->table_exists('product') && $db->table_exists('cart_item');
    }

    /** 주문 표가 있는지 (docs/migrations 의 order-tables). 주문 받기를 끈 뒤에도 남은 주문은 보고, 취소하고, 만료시킨다 */
    public static function hasTables(): bool
    {
        $db = get_instance()->db;
        return $db->table_exists('order') && $db->table_exists('order_item') && $db->table_exists('order_log');
    }

    /** 이 쪽이 지금 상태에서 옮길 수 있는 상태. 모르는 상태면 [] @return string[] */
    public static function getMoves(string $by, string $from): array
    {
        return array_values(array_intersect(self::MOVES[$from] ?? [], self::ALLOWED[$by][$from] ?? []));
    }

    /** 잘못 적은 값을 0원이나 기본값으로 읽지 않는다 → 500 */
    public static function getSetting(string $name): int
    {
        [$default, $min, $max] = self::SETTINGS[$name];
        $value = trim((string)getenv($name));
        if($value === '') return $default;
        if(!preg_match('/^\d{1,9}$/D', $value) || (int)$value < $min || (int)$value > $max) throw new RuntimeException(".env {$name} must be a number from {$min} to {$max}");
        return (int)$value;
    }

    public static function getShippingFee(int $itemAmount): int
    {
        $freeOver = self::getSetting('ORDER_FREE_SHIPPING_OVER');
        return $freeOver > 0 && $itemAmount >= $freeOver ? 0 : self::getSetting('ORDER_SHIPPING_FEE');
    }

    /**
     * 주문을 $from 에서 $to 로 옮기고 기록을 남긴다. 취소·만료면 뺐던 재고를 되돌린다.
     * 잠그는 차례는 주문 → 옵션(번호가 작은 것부터)이다. 바깥 트랜잭션 안에서 불렀으면 예외를 삼키지 말고 바깥도 되돌린다
     * @param string $by 옮기는 쪽(BY_*). 열어 두지 않은 이동(getMoves)이면 InvalidArgumentException
     * @param string|null $userId 옮기는 사람. BY_SYSTEM 이면 null
     * @return bool 옮겼는지. 그 사이에 $from 이 아니게 되었거나 아직 만료할 때가 아니면 false
     */
    public function move(string $orderId, string $from, string $to, string $by, ?string $userId = null): bool
    {
        if(!in_array($to, self::getMoves($by, $from), true)) throw new InvalidArgumentException("{$by} cannot move an order from {$from} to {$to}");

        $db = $this->CI->db;
        $now = date('Y-m-d H:i:s');
        if(!$db->trans_begin()) throw new RuntimeException('Shop_order: transaction failed');
        try {
            // 상태의 색인으로 찾으면 색인을 먼저 잠가, 겹친 취소·만료와 서로 기다리다 하나가 실패한다(교착)
            $this->write("UPDATE {$this->table('order')} FORCE INDEX (PRIMARY) SET status = ?, status_dt = ? WHERE order_id = ? AND status = ?".($to === self::EXPIRED ? ' AND expires_dt <= ?' : ''),
                array_merge([$to, $now, $orderId, $from], $to === self::EXPIRED ? [$now] : []));
            $isMoved = $db->affected_rows() === 1;
            if($isMoved) {
                $this->write("INSERT INTO {$this->table('order_log')} (order_id, from_status, to_status, actor, user_id, created_dt) VALUES (?, ?, ?, ?, ?, ?)", [$orderId, $from, $to, $by, $userId, $now]);
                if(in_array($to, [self::CANCELLED, self::EXPIRED], true)) $this->returnStock($orderId);
            }
            if(!$db->trans_commit()) throw new RuntimeException('Shop_order: commit failed');
        } catch (Throwable $e) {
            $db->trans_rollback();
            throw $e;
        }
        return $isMoved;
    }

    /** 결제하지 않고 시간이 지난 주문을 만료시킨다. 하나가 실패해도 나머지는 계속한다 @return array {expired, failed} */
    public function expireOverdue(): array
    {
        $result = ['expired' => 0, 'failed' => 0];
        $lastId = 0;
        do {
            // 잠그지 않고 번호만 읽는다. 범위를 잠그면 새 주문이 기다린다. 만료할 것인지는 move() 가 다시 본다
            $rows = $this->query("SELECT order_id FROM {$this->table('order')} WHERE status = ? AND expires_dt <= ? AND order_id > ? ORDER BY order_id LIMIT ".self::EXPIRE_CHUNK, [self::PENDING, date('Y-m-d H:i:s'), $lastId]);
            foreach ($rows as $row) {
                $lastId = (int)$row['order_id'];
                try {
                    if($this->move((string)$lastId, self::PENDING, self::EXPIRED, self::BY_SYSTEM)) $result['expired']++;
                } catch (Throwable $e) {
                    $result['failed']++;
                    log_message('error', "order {$lastId}: not expired - ".$e->getMessage());
                }
            }
        } while (count($rows) === self::EXPIRE_CHUNK);
        return $result;
    }

    /** 탈퇴한 회원의 결제하지 않은 주문을 취소한다. 탈퇴를 커밋한 뒤에 부른다 — 그 뒤로는 이 회원의 새 주문이 생기지 않는다 */
    public function cancelPending(string $userId): void
    {
        foreach ($this->query("SELECT order_id FROM {$this->table('order')} WHERE user_id = ? AND status = ? ORDER BY order_id", [$userId, self::PENDING]) as $row) {
            $this->move((string)$row['order_id'], self::PENDING, self::CANCELLED, self::BY_MEMBER, $userId);
        }
    }

    /** 주문할 때 뺀 줄만. 그 뒤에 지운 옵션이나 재고를 세지 않게 바꾼 옵션에도 되돌린다 — 다시 쓸 때 수량이 맞게 */
    private function returnStock(string $orderId): void
    {
        foreach ($this->query("SELECT variant_id, quantity FROM {$this->table('order_item')} WHERE order_id = ? AND stock_taken_yn = 'Y' ORDER BY variant_id", [$orderId]) as $row) {
            $this->write("UPDATE {$this->table('product_variant')} SET stock_qty = stock_qty + ? WHERE variant_id = ?", [(int)$row['quantity'], $row['variant_id']]);
        }
    }

    private function table(string $name): string
    {
        return $this->CI->db->escape_identifiers($this->CI->db->dbprefix($name));
    }

    private function query(string $sql, array $binds): array
    {
        $result = $this->CI->db->query($sql, $binds);
        if(!$result) throw new RuntimeException('Shop_order: query failed');
        return $result->result_array();
    }

    private function write(string $sql, array $binds): void
    {
        if(!$this->CI->db->query($sql, $binds)) throw new RuntimeException('Shop_order: write failed');
    }
}
