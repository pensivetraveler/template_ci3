<?php
/**
 * 내 주문과 관리자 주문 관리 (빌더-252, docs/builder/components.md 7-21·7-22): 남의 주문은 404, 상태는 열어 둔 이동만,
 * 결제한 주문은 취소할 수 없음, 메뉴 권한, 닫은 공통 엔드포인트, 로그에 남지 않는 배송지, 메뉴 migration
 */
class OrderManageTest extends ApiTestCase
{
    private const ENV = ['APP_URL' => 'https://site.example.test', 'WEB_AUTH_API' => 'TRUE', 'WEB_ORDER' => 'TRUE'];
    private const API = '/admin/api/orders';
    /** 회원에게 나가지 않는 값 */
    private const SECRETS = ['SKU-SECRET', '관리자비밀', 'user_id', 'order_id', 'stock_', 'A PHP Error', '<b>'];
    private const TABLES = ['tbl_order_log', 'tbl_order_item', 'tbl_order', 'tbl_product_variant', 'tbl_product'];

    private static int $seq = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::clear();
    }

    public static function tearDownAfterClass(): void
    {
        self::clear();
        TestDb::exec('DELETE FROM tbl_menu_auth WHERE menu_id = '.self::menuId('orders'));
        parent::tearDownAfterClass();
    }

    protected function tearDown(): void
    {
        TestDb::exec('DROP TRIGGER IF EXISTS w21_fail');
    }

    private static function clear(): void
    {
        foreach (self::TABLES as $table) TestDb::exec("DELETE FROM $table");
    }

    /** @return array [클라이언트, user_id] */
    private function member(string $grade = 'USR010'): array
    {
        [$id, $userId] = self::makeUser($grade);
        $client = new ApiClient();
        $this->assertSame(200, $client->request('POST', '/api/auth/login', ['id' => $id, 'password' => self::PASSWORD], self::ENV)->status);
        TestDb::exec('DELETE FROM tbl_user_limits');
        return [$client, $userId];
    }

    /** 재고 5개에서 2개를 뺀 주문을 직접 넣는다 @return array [주문 번호, order_id, variant_id] */
    private static function order(int $userId, string $status = 'pending', array $columns = []): array
    {
        TestDb::exec("INSERT INTO tbl_product (product_name, price, sale_status, created_id) VALUES ('지금 이름', 1, 'sale', 1)");
        $productId = TestDb::conn()->insert_id;
        TestDb::exec("INSERT INTO tbl_product_variant (product_id, option_name, price_add, stock_yn, stock_qty, sort_order, created_id) VALUES ($productId, '', 0, 'Y', 3, 0, 1)");
        $variantId = (int)TestDb::conn()->insert_id;
        $row = $columns + [
            'order_no' => '261225-'.strtr(str_pad((string)(++self::$seq), 12, '0', STR_PAD_LEFT), '01', 'AB'), 'request_key' => md5('w21'.self::$seq), 'user_id' => $userId, 'status' => $status,
            'item_amount' => 21000, 'shipping_fee' => 3000, 'total_amount' => 24000, 'receiver_name' => '받는이비밀', 'receiver_tel' => '01098761234', 'zipcode' => '04524',
            'address' => '서울 비밀로 77', 'address_detail' => '9층 <b>', 'order_memo' => '문앞비밀', 'expires_dt' => date('Y-m-d H:i:s', time() + 3600), 'status_dt' => date('Y-m-d H:i:s'), 'created_dt' => date('Y-m-d H:i:s'),
        ];
        TestDb::exec('INSERT INTO tbl_order ('.implode(',', array_keys($row)).") VALUES ('".implode("','", array_map(function ($value) { return TestDb::esc((string)$value); }, $row))."')");
        $orderId = (int)TestDb::conn()->insert_id;
        TestDb::exec("INSERT INTO tbl_order_item (order_id, product_id, variant_id, product_name, option_name, sku, unit_price, quantity, amount, stock_taken_yn) VALUES
            ($orderId, $productId, $variantId, '주문한 셔츠', '빨강', 'SKU-SECRET-1', 10000, 2, 20000, 'Y'), ($orderId, 999999, 999999, '지운 상품', '', NULL, 1000, 1, 1000, 'N')");
        return [$row['order_no'], $orderId, $variantId];
    }

    private function open(string $path, ?ApiClient $client = null, array $env = []): ApiResponse
    {
        $page = ($client ?? new ApiClient())->request('GET', $path, [], $env + self::ENV, ['X-Requested-With: none']);
        foreach (self::SECRETS as $word) $this->assertStringNotContainsString($word, $page->body, "$path $word");
        return $page;
    }

    private function cancel(?ApiClient $client, $orderNo, array $env = [], array $headers = []): ApiResponse
    {
        $response = ($client ?? new ApiClient())->request('POST', '/api/memberOrders/cancel', ['order_no' => $orderNo], $env + self::ENV, $headers);
        foreach (array_merge(self::SECRETS, ['비밀로']) as $word) $this->assertStringNotContainsString($word, json_encode($response->json, JSON_UNESCAPED_UNICODE).$response->body, $word);
        return $response;
    }

    private function move(ApiClient $client, int $orderId, $from, $to): ApiResponse
    {
        return $client->request('PATCH', self::API."/move/$orderId", ['from' => $from, 'to' => $to]);
    }

    private function list(array $query = [], array $headers = []): ApiResponse
    {
        $response = $this->systemAdmin()->request('GET', self::API.'?'.http_build_query($query + ['_mode' => 'list', 'format' => 'datatable', 'limit' => 100]), [], [], $headers);
        $this->assertSame(200, $response->status, $response->body);
        return $response;
    }

    private static function status(int $orderId): string
    {
        return (string)TestDb::value("SELECT status FROM tbl_order WHERE order_id = $orderId");
    }

    private static function stock(int $variantId): int
    {
        return (int)TestDb::value("SELECT stock_qty FROM tbl_product_variant WHERE variant_id = $variantId");
    }

    private static function logs(int $orderId): array
    {
        return TestDb::conn()->query("SELECT from_status, to_status, actor, user_id FROM tbl_order_log WHERE order_id = $orderId ORDER BY order_log_id")->fetch_all();
    }

    private static function values(ApiResponse $page, string $query): array
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$page->body);
        $values = [];
        foreach ((new DOMXPath($dom))->query($query) as $node) $values[] = trim(preg_replace('/\s+/', ' ', $node->nodeValue));
        return $values;
    }

    /* ---------- 회원 ---------- */

    /** 완료 기준: 남의 주문 번호는 404. 없는 번호·틀린 번호와 같은 답이다(읽기와 취소) */
    public function testOnlyOwnOrders(): void
    {
        [$owner, $ownerId] = $this->member();
        [$other] = $this->member();
        [$orderNo, $orderId, $variantId] = self::order($ownerId);
        $pages = $answers = [];
        foreach ([$orderNo, '261225-ZZZZZZZZZZZZ', (string)$orderId, strtolower($orderNo), $orderNo.' ', $orderNo.'%0A', "'", ''] as $value) {
            $page = $this->open('/orders/detail/'.str_replace('%250A', '%0A', rawurlencode($value)), $other);
            $this->assertGreaterThanOrEqual(400, $page->status, $value);
            $this->assertStringNotContainsString('비밀로', $page->body);
            $pages[] = [$page->status, preg_replace('/nonce="[^"]*"/', '', str_replace(rawurlencode($value), '', $page->body))];
            $response = $this->cancel($other, $value);
            $answers[] = [$response->status, $response->body];
        }
        $this->assertSame(404, $pages[0][0]);
        $this->assertSame($pages[0], $pages[1], '남의 주문과 없는 주문의 화면이 같다');
        $this->assertSame([[404, $answers[1][1]]], array_values(array_unique($answers, SORT_REGULAR)), '취소의 답이 모두 같다');
        TestDb::exec('DELETE FROM tbl_user_limits');
        $this->assertSame(404, $this->cancel($other, ['x'])->status);
        foreach ([(string)$orderId, strtolower($orderNo)] as $value) $this->assertSame([404, 404], [$this->open("/orders/detail/$value", $owner)->status, $this->cancel($owner, $value)->status]);
        $this->assertStringNotContainsString($orderNo, $this->open('/orders', $other)->body);
        foreach (['/orders', "/orders/detail/$orderNo"] as $path) $this->assertSame(401, $this->open($path)->status);
        $this->assertSame([401, 'pending', 3, []], [$this->cancel(null, $orderNo)->status, self::status($orderId), self::stock($variantId), self::logs($orderId)]);
        $this->assertSame(403, $this->cancel($owner, $orderNo, [], ['Origin: https://evil.test'])->status);
        $this->assertSame(404, $this->systemAdmin()->request('POST', '/admin/api/memberOrders/cancel', ['order_no' => $orderNo], self::ENV)->status);
        $this->assertSame('pending', self::status($orderId));
    }

    public function testListAndDetail(): void
    {
        [$client, $userId] = $this->member();
        $this->assertStringContainsString('주문한 것이 없습니다', $this->open('/orders', $client)->body);
        for ($i = 0; $i < 21; $i++) $numbers[] = self::order($userId, 'paid')[0];
        $numbers = array_reverse($numbers);
        foreach (['' => [0, 10], '?page=2' => [10, 10], '?page=3' => [20, 1], '?page=99' => [20, 1], '?page=-1' => [0, 10], '?page[]=2' => [0, 10]] as $query => [$offset, $size]) {
            $page = $this->open('/orders'.$query, $client);
            $this->assertSame(array_slice($numbers, $offset, $size), array_map(function ($url) { return basename($url); }, self::values($page, '//ul[@role="list"]/li//h2/a/@href')), $query);
        }
        $page = $this->open('/orders?page=2', $client);
        $this->assertSame(['2'], self::values($page, '//nav//a[@aria-current="page"]'));
        $this->assertSame('주문한 셔츠 외 1건', self::values($page, '//h2')[0]);
        $this->assertSame(['noindex'], self::values($page, '//meta[@name="robots"]/@content'));
        $this->assertStringContainsString('no-store', implode("\n", preg_grep('/^Cache-Control:/i', $page->headers)));
        $this->assertStringNotContainsString('받는이비밀', $page->body);

        // 지금의 상품이 아니라 주문할 때의 값
        $page = $this->open('/orders/detail/'.$numbers[0], $client);
        $this->assertSame(200, $page->status);
        foreach (['주문한 셔츠', '지운 상품', '24,000원', '결제 완료', '9층 &lt;b&gt;', '01098761234'] as $word) $this->assertStringContainsString($word, $page->body);
        foreach (['지금 이름', 'data-order-cancel', '주문을 받았습니다'] as $word) $this->assertStringNotContainsString($word, $page->body);
        $this->assertSame(['noindex'], self::values($page, '//meta[@name="robots"]/@content'));
        $this->assertStringContainsString('no-store', implode("\n", preg_grep('/^Cache-Control:/i', $page->headers)));
        $this->assertStringContainsString('/orders"', $this->open('/myinfo', $client)->body);
    }

    public function testMemberCancel(): void
    {
        [$client, $userId] = $this->member();
        [$orderNo, $orderId, $variantId] = self::order($userId);
        $this->assertCount(1, self::values($this->open("/orders/detail/$orderNo", $client), '//form[@data-order-cancel]//button'));
        $this->assertSame(200, $this->cancel($client, $orderNo)->status);
        $this->assertSame(['cancelled', 5, [['pending', 'cancelled', 'member', (string)$userId]]], [self::status($orderId), self::stock($variantId), self::logs($orderId)]);
        $page = $this->open("/orders/detail/$orderNo", $client);
        $this->assertStringContainsString('취소됨', $page->body);
        $this->assertStringNotContainsString('data-order-cancel', $page->body);

        // 결제한 주문과 끝난 주문은 취소하지 못한다
        $response = $this->cancel($client, $orderNo);
        $this->assertSame(409, $response->status);
        $this->assertStringContainsString('상태가 바뀌어', $response->json['msg']);
        foreach (['paid', 'preparing', 'shipped', 'completed', 'expired'] as $status) {
            [$orderNo, $orderId, $variantId] = self::order($userId, $status);
            $this->assertSame([409, $status, 3, []], [$this->cancel($client, $orderNo)->status, self::status($orderId), self::stock($variantId), self::logs($orderId)], $status);
            $this->assertStringNotContainsString('data-order-cancel', $this->open("/orders/detail/$orderNo", $client)->body, $status);
        }
    }

    /** 기록이나 재고를 저장하지 못하면 상태도 그대로다 */
    public function testCancelIsAllOrNothing(): void
    {
        [$client, $userId] = $this->member();
        [$orderNo, $orderId, $variantId] = self::order($userId);
        foreach (['INSERT ON tbl_order_log', 'UPDATE ON tbl_product_variant'] as $event) {
            TestDb::exec("CREATE TRIGGER w21_fail BEFORE $event FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'w21 test'");
            $statuses = [$client->request('POST', '/api/memberOrders/cancel', ['order_no' => $orderNo], self::ENV)->status, $this->move($this->systemAdmin(), $orderId, 'pending', 'cancelled')->status];
            TestDb::exec('DROP TRIGGER w21_fail');
            $this->assertSame([[500, 500], 'pending', 3, []], [$statuses, self::status($orderId), self::stock($variantId), self::logs($orderId)], $event);
        }
        $this->assertSame(200, $this->cancel($client, $orderNo)->status);
    }

    /** 주문 받기를 끈 뒤에도 이미 만든 주문은 보고 취소할 수 있다. 새 주문만 막힌다 */
    public function testAfterClosing(): void
    {
        $off = ['WEB_ORDER' => 'FALSE'];
        [$client, $userId] = $this->member();
        [$stranger] = $this->member();
        [$orderNo, $orderId] = self::order($userId);
        $this->assertSame([200, 200, 404], [$this->open('/orders', $client, $off)->status, $this->open("/orders/detail/$orderNo", $client, $off)->status, $this->open('/order', $client, $off)->status]);
        $this->assertSame(404, $client->request('POST', '/api/memberOrders/add', [], $off + self::ENV)->status);
        $this->assertSame([200, 'cancelled'], [$this->cancel($client, $orderNo, $off)->status, self::status($orderId)]);
        $this->assertStringContainsString('/orders"', $this->open('/myinfo', $client, $off)->body);
        // 주문한 적이 없는 회원에게는 없는 화면이다
        $this->assertSame(404, $this->open('/orders', $stranger, $off)->status);
        $this->assertStringNotContainsString('/orders"', $this->open('/myinfo', $stranger, $off)->body);

        TestDb::exec('RENAME TABLE tbl_order_log TO tbl_order_log_off');
        try {
            foreach (['/orders', "/orders/detail/$orderNo"] as $path) $this->assertSame(404, $this->open($path, $client)->status);
            $this->assertSame(404, $this->cancel($client, $orderNo)->status);
            $this->assertStringNotContainsString('/orders"', $this->open('/myinfo', $client)->body);
            $this->assertSame(404, $this->systemAdmin()->request('GET', self::API)->status);
            foreach (['', "/view/$orderId"] as $path) {
                $page = $this->systemAdmin()->request('GET', "/admin/orders$path", [], [], ['X-Requested-With: none']);
                $this->assertSame(200, $page->status);
                $this->assertStringContainsString('주문 표가 없습니다', $page->body);
                $this->assertStringNotContainsString('A PHP Error', $page->body);
            }
        } finally {
            TestDb::exec('RENAME TABLE tbl_order_log_off TO tbl_order_log');
        }
    }

    /* ---------- 관리자 ---------- */

    /** 완료 기준: 상태는 허용된 이동만 된다. 결제 완료로 옮기기와 결제한 주문의 취소는 관리자도 못 한다 */
    public function testAdminMoves(): void
    {
        [, $userId] = $this->member();
        $admin = $this->systemAdmin();
        $adminId = TestDb::value('SELECT MAX(user_id) FROM tbl_user WHERE user_cd = \'USR000\'');
        require_once APPPATH.'libraries/Shop_order.php';
        $statuses = array_keys(Shop_order::MOVES);
        $allowed = ['pending' => ['cancelled'], 'paid' => ['preparing'], 'preparing' => ['shipped'], 'shipped' => ['completed']];
        foreach ($statuses as $from) {
            [, $orderId, $variantId] = self::order($userId, $from);
            foreach (array_merge(array_diff($statuses, $allowed[$from] ?? []), ['nothing', '', ['x'], null]) as $to) {
                $this->assertSame([422, $from], [$this->move($admin, $orderId, $from, $to)->status, self::status($orderId)], $from.' -> '.json_encode($to));
            }
            $this->assertSame([3, []], [self::stock($variantId), self::logs($orderId)]);
            $detail = $admin->request('GET', self::API."/$orderId?_mode=view")->json['data'][0];
            $this->assertSame($allowed[$from] ?? [], array_column($detail['moves'], 'to'), $from);
            foreach ($allowed[$from] ?? [] as $to) {
                // 화면이 본 상태가 지금과 다르면 409. 상태를 속여도 다른 이동이 되지 않는다
                foreach (array_diff(array_keys($allowed), [$from]) as $wrong) $this->assertSame([409, $from], [$this->move($admin, $orderId, $wrong, $allowed[$wrong][0])->status, self::status($orderId)]);
                $this->assertSame([200, $to], [$this->move($admin, $orderId, $from, $to)->status, self::status($orderId)]);
                $this->assertSame([$to === 'cancelled' ? 5 : 3, 1], [self::stock($variantId), count(self::logs($orderId))]);
                $this->assertSame([$from, $to, 'admin'], array_slice(self::logs($orderId)[0], 0, 3));
                $this->assertSame('USR000', TestDb::value('SELECT user_cd FROM tbl_user WHERE user_id = '.(int)self::logs($orderId)[0][3]));
                $this->assertSame(409, $this->move($admin, $orderId, $from, $to)->status, '두 번 누름');
            }
        }
        foreach ([0, 99999999] as $id) $this->assertSame(404, $this->move($admin, $id, 'pending', 'cancelled')->status);
        foreach (['', '/abc', "/{$orderId}x", '/-1'] as $path) $this->assertSame(404, $admin->request('PATCH', self::API.'/move'.$path, ['from' => 'pending', 'to' => 'cancelled'])->status, $path);
        $this->assertSame(403, $admin->request('PATCH', self::API."/move/$orderId", ['from' => 'pending', 'to' => 'cancelled'], [], ['Origin: https://evil.test'])->status);
    }

    public function testAdminDetail(): void
    {
        [$client, $userId] = $this->member();
        [$orderNo, $orderId] = self::order($userId, 'paid');
        $this->move($this->systemAdmin(), $orderId, 'paid', 'preparing');
        $data = $this->systemAdmin()->request('GET', self::API."/$orderId?_mode=view")->json['data'][0];
        $this->assertSame([$orderNo, '상품 준비 중', '21,000원', '3,000원', '24,000원', '받는이비밀', '01098761234', '서울 비밀로 77'],
            [$data['order_no'], $data['status_text'], $data['item_amount'], $data['shipping_fee'], $data['total_amount'], $data['receiver_name'], $data['receiver_tel'], $data['address']]);
        // 상품을 지웠어도 베낀 값으로
        $this->assertSame([['주문한 셔츠', '빨강', 'SKU-SECRET-1', '10,000원', '20,000원'], ['지운 상품', '', null, '1,000원', '1,000원']],
            array_map(function ($item) { return [$item['product_name'], $item['option_name'], $item['sku'], $item['unit_price'], $item['amount']]; }, $data['items']));
        $this->assertSame('결제 완료 → 상품 준비 중', $data['logs'][0]['text']);
        $this->assertStringStartsWith('관리자 시험 (', $data['logs'][0]['actor']);
        $this->assertArrayNotHasKey('request_key', $data);

        $this->assertSame(200, $client->request('POST', '/api/auth/withdraw', ['current_password' => self::PASSWORD], self::ENV)->status);
        $this->assertStringEndsWith('(탈퇴)', $this->systemAdmin()->request('GET', self::API."/$orderId?_mode=view")->json['data'][0]['buyer']);
        $this->assertContains($orderNo, array_column($this->list()->json['data'], 'order_no'));
        $page = $this->systemAdmin()->request('GET', "/admin/orders/view/$orderId", [], [], ['X-Requested-With: none']);
        $this->assertSame(200, $page->status);
        foreach (['btn-view-edit', 'btn-view-delete', 'A PHP Error', '비밀로'] as $word) $this->assertStringNotContainsString($word, $page->body);
    }

    public function testAdminList(): void
    {
        self::clear();
        [, $userId] = $this->member();
        foreach ([['paid', '홍길동', '2026-03-01 00:00:00'], ['paid', '홍길순', '2026-03-01 23:59:59'], ['pending', '김홍길', '2026-03-02 00:00:00'], ['pending', '100%', '2026-03-03 12:00:00']] as $i => [$status, $name, $created]) {
            $numbers[$i] = self::order($userId, $status, ['receiver_name' => $name, 'created_dt' => $created])[0];
        }
        $find = function (array $filters = [], array $headers = [], array $query = []) use ($numbers): array {
            $json = $this->list(['filters' => $filters] + $query, $headers)->json;
            $this->assertSame([4, count($json['data'])], [(int)$json['recordsTotal'], (int)$json['recordsFiltered']]);
            return array_map(function ($row) use ($numbers) { return array_search($row['order_no'], $numbers, true); }, $json['data']);
        };
        $name = function (string $value): array { return ['X-Order-Receiver: '.rawurlencode($value)]; };
        $this->assertSame([3, 2, 1, 0], $find());
        $this->assertSame([1, 0], $find(['where' => ['status' => 'paid']]));
        $this->assertSame([2], $find(['where' => ['order_no' => $numbers[2]]]));
        $this->assertSame([1, 0], $find(['date' => ['start_date' => '2026-03-01', 'end_date' => '2026-03-01']]));
        $this->assertSame([3, 2], $find(['date' => ['start_date' => '2026-03-02']]));
        $this->assertSame([], $find(['date' => ['start_date' => 'x']]));
        $this->assertSame([1, 0], $find([], $name('홍길')));
        $this->assertSame([0], $find(['where' => ['status' => 'paid']], $name(' 홍길동 ')));
        $this->assertSame([], $find([], $name('%')), 'LIKE 글자를 그대로 찾는다');
        $this->assertSame([3], $find([], $name('100%')));
        $this->assertSame([3, 2, 1, 0], $find([], [], ['select' => 'receiver_tel,address']));

        // 연락처와 주소는 목록에 없고, 주소로 찾을 수도 없다
        $response = $this->list(['receiver_tel' => '000', 'address' => 'x', 'filters' => ['where' => ['receiver_name' => 'x', 'zipcode' => 'x'], 'like' => [['field' => 'address', 'value' => 'x'], ['field' => 'receiver_name', 'value' => 'x']]]]);
        $this->assertCount(4, $response->json['data']);
        foreach (['01098761234', '비밀로', '문앞비밀', 'request_key', 'SKU-SECRET'] as $word) $this->assertStringNotContainsString($word, json_encode($response->json, JSON_UNESCAPED_UNICODE));
        // 목록에 쓰는 칸만 나간다
        $this->assertSame(['order_id', 'order_no', 'status', 'receiver_name', 'total_amount', 'created_dt', 'recent_dt', 'status_text'], array_keys($response->json['data'][0]));
    }

    /** 찾은 이름과 배송지는 요청 로그·오류 로그·사용자 로그에 남지 않는다 */
    public function testNothingPersonalInLogs(): void
    {
        [$client, $userId] = $this->member();
        [$orderNo, $orderId] = self::order($userId, 'paid');
        $admin = $this->systemAdmin();
        $header = ['X-Order-Receiver: '.rawurlencode('받는이비밀')];
        $this->list([], $header);
        $admin->request('GET', self::API."/$orderId?_mode=view");
        $this->move($admin, $orderId, 'paid', 'preparing');
        $this->open("/orders/detail/$orderNo", $client);
        TestDb::exec('ALTER TABLE tbl_order RENAME COLUMN receiver_name TO receiver_name_off');
        try {
            $response = $admin->request('GET', self::API.'?format=datatable&limit=10', [], [], $header);
        } finally {
            TestDb::exec('ALTER TABLE tbl_order RENAME COLUMN receiver_name_off TO receiver_name');
        }
        $this->assertSame(500, $response->status);
        $this->assertStringNotContainsString('비밀', json_encode($response->json, JSON_UNESCAPED_UNICODE).$response->body);

        $logs = '';
        foreach (glob(APPPATH.'logs/*.php') ?: [] as $file) $logs .= file_get_contents($file);
        $this->assertNotFalse(strpos($logs, 'Model_Order: query failed'), '로그를 읽었는지');
        $rows = json_encode(TestDb::conn()->query("SELECT * FROM tbl_rest_logs WHERE uri LIKE '%rders%'")->fetch_all(), JSON_UNESCAPED_UNICODE).json_encode(TestDb::conn()->query("SELECT * FROM tbl_user_logs WHERE user_id = $userId")->fetch_all(), JSON_UNESCAPED_UNICODE);
        $this->assertNotFalse(stripos($rows, 'order-receiver'), '요청 헤더를 저장하는지');
        $logs .= $rows;
        foreach (['받는이비밀', rawurlencode('받는이비밀'), trim(json_encode('받는이비밀'), '"'), '98761234', '비밀로', '문앞비밀'] as $word) $this->assertFalse(strpos($logs, $word), $word);
    }

    /** 권한 없는 등급은 화면·목록·상세·상태 바꾸기가 모두 403. 읽기만 있으면 바꾸지 못한다 */
    public function testMenuAuth(): void
    {
        [, $userId] = $this->member();
        [$orderNo, $orderId] = self::order($userId);
        [$id] = self::makeUser('USR002');
        $client = $this->login($id);
        $try = function () use ($client, $orderId): array {
            return [$client->request('GET', self::API)->status, $client->request('GET', self::API."/$orderId")->status, $client->request('GET', self::API."?order_id=$orderId")->status, $this->move($client, $orderId, 'pending', 'cancelled')->status];
        };
        TestDb::exec('DELETE FROM tbl_menu_auth WHERE menu_id = '.self::menuId('orders'));
        $this->assertSame([403, 403, 403, 403], $try());
        foreach (['', "/view/$orderId"] as $path) {
            $page = $client->request('GET', "/admin/orders$path", [], [], ['X-Requested-With: none']);
            // 화면은 기존 관리자 화면과 같게 대시보드로 보낸다
            $this->assertSame([302, ''], [$page->status, $page->body], $path);
            $this->assertCount(1, preg_grep('#^Location: .*/admin/dashboard$#', $page->headers));
        }
        self::grant('USR002', 'orders', '000000');
        $this->assertSame([403, 403, 403, 403], $try());
        // 수정 권한만으로는 배송지를 읽지 못한다
        self::grant('USR002', 'orders', '001000');
        foreach (['', "/$orderId", "?order_id=$orderId"] as $path) $this->assertSame(403, $client->request('GET', self::API.$path)->status, $path);
        self::grant('USR002', 'orders', '010000');
        $this->assertSame([200, 200, 200, 403], $try());
        $this->assertStringContainsString('"canMove":false', $client->request('GET', "/admin/orders/view/$orderId", [], [], ['X-Requested-With: none'])->body);
        $this->assertSame(['pending', []], [self::status($orderId), self::logs($orderId)]);
        self::grant('USR002', 'orders', '011000');
        $this->assertStringContainsString('"canMove":true', $client->request('GET', "/admin/orders/view/$orderId", [], [], ['X-Requested-With: none'])->body);
        $this->assertSame([200, 200, 200, 200], $try());
        TestDb::exec('DELETE FROM tbl_menu_auth WHERE menu_id = '.self::menuId('orders'));

        // 메뉴 migration 을 아직 실행하지 않은 프로젝트: 시스템 관리자만
        $menuId = self::menuId('orders');
        TestDb::exec("UPDATE tbl_menu SET class = 'orders_off' WHERE menu_id = $menuId");
        try {
            $this->assertSame([403, 403, 403, 403], $try());
            $this->assertSame(200, $this->systemAdmin()->request('GET', self::API."/$orderId")->status);
        } finally {
            TestDb::exec("UPDATE tbl_menu SET class = 'orders' WHERE menu_id = $menuId");
        }

        // 회원과 로그인하지 않은 사람, 사용자 페이지의 주소
        [$member] = $this->member();
        foreach ([$member, new ApiClient()] as $reader) {
            foreach ([self::API, self::API."/$orderId", '/api/orders', "/api/orders/$orderId"] as $path) $this->assertContains($reader->request('GET', $path, [], self::ENV)->status, [401, 403, 404], $path);
            $this->assertContains($reader->request('PATCH', "/api/orders/move/$orderId", ['from' => 'pending', 'to' => 'cancelled'], self::ENV)->status, [401, 403, 404]);
        }
    }

    /** 주문은 고치거나 지우지 못한다. 시스템 관리자에게도 읽기와 상태 바꾸기 말고는 열리지 않는다 */
    public function testClosedDoors(): void
    {
        [, $userId] = $this->member();
        [$orderNo, $orderId] = self::order($userId);
        $before = TestDb::row("SELECT * FROM tbl_order WHERE order_id = $orderId");
        $count = TestDb::value('SELECT COUNT(*) FROM tbl_order');
        $admin = $this->systemAdmin();
        $body = ['order_id' => $orderId, 'order_no' => 'X', 'status' => 'paid', 'total_amount' => 1, 'user_id' => 1, 'address' => 'x', 'receiver_name' => 'x'];
        // 공통에 엔드포인트가 새로 생겨도 이 시험이 본다
        $source = '';
        foreach (array_merge([APPPATH.'core/MY_Builder_API.php', APPPATH.'core/MY_Controller_API.php', APPPATH.'controllers/api/Common.php'], glob(APPPATH.'traits/*.php')) as $file) $source .= file_get_contents($file);
        preg_match_all('/function ([a-zA-Z]\w*_(?:get|post|put|patch|delete))\b/', $source, $match);
        $endpoints = array_diff(array_unique($match[1]), ['index_get']);
        $this->assertGreaterThan(15, count($endpoints));
        foreach ($endpoints as $endpoint) {
            [$name, $http] = [substr($endpoint, 0, strrpos($endpoint, '_')), substr($endpoint, strrpos($endpoint, '_') + 1)];
            foreach ($name === 'index' ? ['', "/$orderId"] : ["/$name", "/$name/$orderId"] as $path) {
                $response = $admin->request(strtoupper($http), self::API.$path, $http === 'get' ? [] : $body);
                $this->assertSame(404, $response->status, "$http $path");
            }
        }
        $this->assertSame([$before, $count], [TestDb::row("SELECT * FROM tbl_order WHERE order_id = $orderId"), TestDb::value('SELECT COUNT(*) FROM tbl_order')]);
        $page = $admin->request('GET', '/admin/orders', [], [], ['X-Requested-With: none']);
        $this->assertSame(200, $page->status);
        $this->assertStringNotContainsString('/admin/orders/add', $page->body);
        $this->assertSame(1, preg_match('/"LIST_ACTIONS":(\[[^\]]*\]|\{[^}]*\})/', $page->body, $match), 'LIST_ACTIONS');
        $this->assertStringContainsString('view', $match[1]);
        foreach (['edit', 'delete', 'duplicate'] as $word) $this->assertStringNotContainsString("\"$word\"", $match[1]);
    }

    /* ---------- 메뉴 ---------- */

    /** 메뉴 migration 은 설치할 때 설정으로 만드는 줄과 같고, 두 번 실행해도 한 줄이다. 메뉴가 비어 있으면 넣지 않는다 */
    public function testMenuMigration(): void
    {
        $columns = 'parent_id, title, icon, class, method, attr, depth, params, auth_params, is_sub_menu, is_login, is_auth, is_super, is_use, base_auth';
        $run = function (): void {
            TestDb::conn()->multi_query(file_get_contents(FCPATH.'docs/migrations/2026-12-25-order-menu.sql'));
            do { if ($result = TestDb::conn()->store_result()) $result->free(); } while (TestDb::conn()->more_results() && TestDb::conn()->next_result());
            $this->assertSame('', TestDb::conn()->error);
        };
        $installed = TestDb::row("SELECT $columns FROM tbl_menu WHERE class = 'orders'");
        $this->assertSame('011000', $installed['base_auth']);
        TestDb::exec('START TRANSACTION');
        try {
            $run();
            $this->assertSame('1', (string)TestDb::value("SELECT COUNT(*) FROM tbl_menu WHERE class = 'orders'"));
            TestDb::exec("DELETE FROM tbl_menu WHERE class = 'orders'");
            $run();
            $run();
            $this->assertSame('1', (string)TestDb::value("SELECT COUNT(*) FROM tbl_menu WHERE class = 'orders'"));
            $this->assertEquals($installed, TestDb::row("SELECT $columns FROM tbl_menu WHERE class = 'orders'"));
            $this->assertSame('orders', TestDb::value('SELECT class FROM tbl_menu WHERE depth = 1 ORDER BY srt DESC LIMIT 1'));
            TestDb::exec('DELETE FROM tbl_menu');
            $run();
            $this->assertSame('0', (string)TestDb::value('SELECT COUNT(*) FROM tbl_menu'));
        } finally {
            TestDb::exec('ROLLBACK');
        }
        $this->assertSame('1', (string)TestDb::value("SELECT COUNT(*) FROM tbl_menu WHERE class = 'orders'"));
    }
}
