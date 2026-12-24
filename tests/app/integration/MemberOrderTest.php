<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * 회원의 주문 만들기 (빌더-248, docs/builder/components.md 7-21): 금액은 서버가 잠근 뒤 다시 계산하고, 동시에 주문해도 재고가 음수가 되지 않는다.
 * 같은 주문서로 두 번 주문되지 않고, 실패하면 주문·재고·장바구니가 모두 그대로다. 만료·탈퇴는 뺀 재고만 한 번 되돌린다
 */
class MemberOrderTest extends ApiTestCase
{
    private const ENV = ['APP_URL' => 'https://site.example.test', 'WEB_AUTH_API' => 'TRUE', 'WEB_ORDER' => 'TRUE'];
    private const RECEIVER = ['receiver_name' => '받는이비밀', 'receiver_tel' => '010-9876-1234', 'zipcode' => '04524', 'address' => '서울 비밀로 77', 'address_detail' => '9층 <b>', 'order_memo' => '문앞비밀'];
    /** 회원에게 나가지 않는 값 */
    private const SECRETS = ['SKU-SECRET', '7654321', '메모비밀', 'user_id', 'order_id', 'stock_', 'A PHP Error', '<b>'];
    private const TABLES = ['tbl_order_log', 'tbl_order_item', 'tbl_order', 'tbl_cart_item', 'tbl_product_image', 'tbl_product_variant', 'tbl_product'];

    /** @var resource[] 동시 요청용 서버 (시험 서버는 한 번에 하나만 처리한다) */
    private static array $servers = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::clear();
    }

    public static function tearDownAfterClass(): void
    {
        self::clear();
        foreach (self::$servers as $server) proc_terminate($server);
        self::$servers = [];
        parent::tearDownAfterClass();
    }

    protected function tearDown(): void
    {
        TestDb::exec('ROLLBACK');
        TestDb::exec('DROP TRIGGER IF EXISTS w20_fail');
    }

    private static function clear(): void
    {
        foreach (self::TABLES as $table) TestDb::exec("DELETE FROM $table");
    }

    /** @return int[] [상품 번호, 옵션 번호, …]. 옵션은 [이름, 차이, 재고(null 이면 세지 않음)] */
    private static function product(string $name, array $variants = [['', 0, 10]], int $price = 10000): array
    {
        TestDb::exec("INSERT INTO tbl_product (product_name, price, cost_price, memo, sale_status, created_id) VALUES ('".TestDb::esc($name)."', $price, 7654321, '메모비밀', 'sale', 1)");
        $ids = [(int)TestDb::conn()->insert_id];
        foreach ($variants as $i => [$option, $add, $stock]) {
            TestDb::exec("INSERT INTO tbl_product_variant (product_id, option_name, sku, price_add, stock_yn, stock_qty, sort_order, created_id) VALUES ({$ids[0]}, '".TestDb::esc($option)."', 'SKU-SECRET-{$ids[0]}-$i', $add, '".($stock === null ? 'N' : 'Y')."', ".(int)$stock.", $i, 1)");
            $ids[] = (int)TestDb::conn()->insert_id;
        }
        return $ids;
    }

    /** @return array [클라이언트, user_id] */
    private function member(): array
    {
        [$id, $userId] = self::makeUser('USR010');
        $client = new ApiClient();
        $this->assertSame(200, $client->request('POST', '/api/auth/login', ['id' => $id, 'password' => self::PASSWORD], self::ENV)->status);
        TestDb::exec('DELETE FROM tbl_user_limits');
        return [$client, $userId];
    }

    private static function fill(int $userId, array $items): void
    {
        foreach ($items as $variantId => $quantity) TestDb::exec("INSERT INTO tbl_cart_item (user_id, variant_id, quantity) VALUES ($userId, $variantId, $quantity)");
    }

    private function open(string $path, ?ApiClient $client = null, array $env = []): ApiResponse
    {
        $page = ($client ?? new ApiClient())->request('GET', $path, [], $env + self::ENV, ['X-Requested-With: none']);
        foreach (self::SECRETS as $word) $this->assertStringNotContainsString($word, $page->body, "$path $word");
        return $page;
    }

    private function post(?ApiClient $client, array $data, array $env = [], array $headers = []): ApiResponse
    {
        $response = ($client ?? new ApiClient())->request('POST', '/api/memberOrders/add', $data, $env + self::ENV, $headers);
        foreach (array_merge(self::SECRETS, ['비밀로', '98761234']) as $word) $this->assertStringNotContainsString($word, json_encode($response->json, JSON_UNESCAPED_UNICODE).$response->body, $word);
        return $response;
    }

    private static function values(ApiResponse $page, string $query): array
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$page->body);
        $values = [];
        foreach ((new DOMXPath($dom))->query($query) as $node) $values[] = trim(preg_replace('/\s+/', ' ', $node->nodeValue));
        return $values;
    }

    /** 주문서를 열어 보낼 값을 만든다 */
    private function sheet(ApiClient $client, array $env = []): array
    {
        $page = $this->open('/order', $client, $env);
        $this->assertSame(200, $page->status);
        $data = [];
        foreach (['request_key', 'quote'] as $name) $data[$name] = self::values($page, "//input[@name='$name']/@value")[0] ?? '';
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $data['request_key'], $page->body);
        return $data + self::RECEIVER;
    }

    private function order(ApiClient $client, array $env = []): string
    {
        $response = $this->post($client, $this->sheet($client, $env), $env);
        $this->assertSame(201, $response->status, $response->body);
        $this->assertSame(['order_no'], array_keys($response->json['data'][0]));
        return $response->json['data'][0]['order_no'];
    }

    private static function stock(int $variantId): int
    {
        return (int)TestDb::value("SELECT stock_qty FROM tbl_product_variant WHERE variant_id = $variantId");
    }

    private static function countRows(string $table, int $userId): int
    {
        return (int)TestDb::value("SELECT COUNT(*) FROM $table WHERE user_id = $userId");
    }

    private static function status(string $orderNo): string
    {
        return (string)TestDb::value("SELECT status FROM tbl_order WHERE order_no = '$orderNo'");
    }

    /** @return array [[전, 뒤, 바꾼 쪽, 바꾼 사람], …] */
    private static function logs(string $orderNo): array
    {
        return array_map(function (array $row): array { return [$row[0], $row[1], $row[2], $row[3] === null ? null : (int)$row[3]]; },
            TestDb::conn()->query("SELECT from_status, to_status, actor, l.user_id FROM tbl_order_log l JOIN tbl_order o ON o.order_id = l.order_id WHERE order_no = '$orderNo' ORDER BY order_log_id")->fetch_all());
    }

    /** @return array [종료 코드, 출력] */
    private static function expire(): array
    {
        exec('cd '.escapeshellarg(FCPATH).' && DB_DATABASE='.escapeshellarg(TestDb::name()).' php index.php module/cli order_expire 2>&1', $output, $code);
        return [$code, implode("\n", $output)];
    }

    private static function makeOverdue(string $orderNo): void
    {
        TestDb::exec("UPDATE tbl_order SET expires_dt = '2020-01-01 00:00:00' WHERE order_no = '$orderNo'");
    }

    /** 답을 기다리지 않고 보낸다 @return resource */
    private static function send(ApiClient $client, string $method, string $path, array $data, ?int $port = null, array $headers = [])
    {
        $body = http_build_query($data);
        $socket = stream_socket_client('tcp://127.0.0.1:'.($port ?? (getenv('TEST_PORT') ?: '8081')), $code, $message, 5);
        $cookies = implode('; ', array_map(function ($name, $value) { return "$name=$value"; }, array_keys($client->cookies), $client->cookies));
        if ($client->token) $headers[] = 'Authorization: '.$client->token;
        fwrite($socket, "$method $path HTTP/1.0\r\nHost: 127.0.0.1\r\nX-Requested-With: XMLHttpRequest\r\nCookie: $cookies\r\nX-Test-Env: ".base64_encode(json_encode(self::ENV))
            ."\r\n".implode('', array_map(function ($line) { return "$line\r\n"; }, $headers))."Content-Type: application/x-www-form-urlencoded\r\nContent-Length: ".strlen($body)."\r\n\r\n$body");
        stream_set_timeout($socket, 60);
        return $socket;
    }

    private static function receive($socket): array
    {
        $answer = stream_get_contents($socket);
        fclose($socket);
        preg_match('#^HTTP/\S+ (\d+)#', $answer, $match);
        return [(int)($match[1] ?? 0), $answer];
    }

    private function assertWaits($socket): void
    {
        $wait = [$socket];
        $none = null;
        $this->assertSame(0, stream_select($wait, $none, $none, 1), 'did not wait');
    }

    /** 요청을 정말 동시에 처리하도록 같은 DB 를 쓰는 서버를 더 띄운다 @return int[] 포트 */
    private static function servers(int $count): array
    {
        $ports = [];
        for ($i = 0; $i < $count; $i++) {
            $ports[] = $port = (int)(getenv('TEST_PORT') ?: 8081) + 100 + $i * 10;
            if (isset(self::$servers[$port])) continue;
            self::$servers[$port] = proc_open('exec php -S 127.0.0.1:'.$port.' '.escapeshellarg(FCPATH.'tests/app/router.php'), [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes, FCPATH);
            for ($try = 0; $try < 50 && !($socket = @fsockopen('127.0.0.1', $port)); $try++) usleep(100000);
            fclose($socket);
        }
        return $ports;
    }

    /** 완료 기준: 요청에 금액·상품·회원·상태를 넣어도 무시한다. 주문할 때의 이름과 가격을 베껴 적는다 */
    public function testCreateIgnoresAmounts(): void
    {
        [$client, $userId] = $this->member();
        [$shirtId, $red] = self::product('셔츠', [['빨강 "', 500, 5]]);
        [$hatId, $hat] = self::product('모자', [['', 0, null]], 2000);
        [, $other] = self::product('안 산 것');
        self::fill($userId, [$red => 2, $hat => 3]);

        $cart = $this->open('/cart', $client);
        $this->assertCount(1, self::values($cart, '//a[substring(@href, string-length(@href) - 5) = "/order"]'));
        $page = $this->open('/order', $client);
        $this->assertSame(['상품 합계27,000원', '배송비0원', '총액27,000원'], array_map(function ($text) { return str_replace(' ', '', $text) === '상품합계27,000원' ? '상품 합계27,000원' : str_replace(' ', '', $text); }, self::values($page, '//dl[@class="web-order-amounts"]/div')));
        $this->assertStringContainsString('no-store', implode("\n", preg_grep('/^Cache-Control:/i', $page->headers)));
        $this->assertSame(['noindex'], self::values($page, '//meta[@name="robots"]/@content'));
        $this->assertSame(['시험'], self::values($page, '//input[@name="receiver_name"]/@value'));
        $this->assertSame(['shipping name', 'shipping tel', 'shipping postal-code', 'shipping address-line1', 'shipping address-line2', 'off'], self::values($page, '//fieldset//input/@autocomplete'));
        $this->assertCount(6, self::values($page, '//fieldset//label[@for = following-sibling::input/@id]'));

        $fake = ['price' => 1, 'unit_price' => 1, 'item_amount' => 1, 'total_amount' => 1, 'shipping_fee' => 9999, 'amount' => 1, 'total' => 1, 'user_id' => 1, 'status' => 'paid', 'order_no' => 'X', 'order_id' => 1, 'variant_id' => $other, 'quantity' => 1,
            'items' => [['variant_id' => $other, 'unit_price' => 1, 'quantity' => 1]], 'product_name' => '가짜', 'expires_dt' => '2099-01-01', 'stock_taken_yn' => 'N'];
        $response = $this->post($client, $this->sheet($client) + $fake);
        $this->assertSame(201, $response->status, $response->body);
        $orderNo = $response->json['data'][0]['order_no'];
        $this->assertMatchesRegularExpression('/^\d{6}-[2-9A-HJKMNP-TV-Z]{12}$/', $orderNo);

        $order = TestDb::row("SELECT * FROM tbl_order WHERE order_no = '$orderNo'");
        $this->assertSame([(string)$userId, 'pending', '27000', '0', '27000', '받는이비밀', '01098761234', '04524', '서울 비밀로 77', '9층 <b>', '문앞비밀'],
            array_map('strval', array_values(array_intersect_key($order, array_flip(['user_id', 'status', 'item_amount', 'shipping_fee', 'total_amount', 'receiver_name', 'receiver_tel', 'zipcode', 'address', 'address_detail', 'order_memo'])))));
        $this->assertSame(1800, strtotime($order['expires_dt']) - strtotime($order['created_dt']));
        $items = TestDb::conn()->query("SELECT product_id, variant_id, product_name, option_name, sku, unit_price, quantity, amount, stock_taken_yn FROM tbl_order_item WHERE order_id = {$order['order_id']} ORDER BY variant_id")->fetch_all();
        $this->assertSame([
            [$shirtId, $red, '셔츠', '빨강 "', "SKU-SECRET-$shirtId-0", 10500, 2, 21000, 'Y'],
            [$hatId, $hat, '모자', '', "SKU-SECRET-$hatId-0", 2000, 3, 6000, 'N'],
        ], array_map(function ($row) { return array_map(function ($value) { return ctype_digit((string)$value) ? (int)$value : $value; }, $row); }, $items));
        $this->assertSame([3, 0, 10, 0], [self::stock($red), self::stock($hat), self::stock($other), self::countRows('tbl_cart_item', $userId)]);

        // 관리자가 상품을 지우고 바꿔도 주문은 그대로 보인다
        TestDb::exec("UPDATE tbl_product SET product_name = '바뀐 이름', price = 1, del_yn = 'Y' WHERE product_id = $shirtId");
        TestDb::exec("DELETE FROM tbl_product WHERE product_id = $hatId");
        $page = $this->open("/order/complete/$orderNo", $client);
        $this->assertSame(200, $page->status);
        foreach (['셔츠', '모자', '10,500원', '27,000원', $orderNo, '결제 대기', '9층 &lt;b&gt;', '01098761234'] as $word) $this->assertStringContainsString($word, $page->body);
        $this->assertStringNotContainsString('바뀐 이름', $page->body);
        $this->assertSame(['noindex'], self::values($page, '//meta[@name="robots"]/@content'));
        $this->assertStringContainsString('no-store', implode("\n", preg_grep('/^Cache-Control:/i', $page->headers)));
        $this->assertStringNotContainsString((string)$client->token ?: 'Bearer ', $page->body);
        $this->assertStringContainsString('장바구니가 비어 있습니다', $this->open('/order', $client)->body);
    }

    /** 주문서를 연 뒤 바뀐 것이 있으면 저장하지 않고 다시 보게 한다. 총액이 같아도 상품이 다르면 바뀐 것이다 */
    public function testChangedAfterOpening(): void
    {
        [$client, $userId] = $this->member();
        [$id, $a, $b] = self::product('바뀜', [['가', 0, 9], ['나', 0, 9]]);
        self::fill($userId, [$a => 2]);
        $undo = "UPDATE tbl_product p JOIN tbl_product_variant v ON v.product_id = p.product_id SET p.price = 10000, p.product_name = '바뀜', v.option_name = IF(v.variant_id = $a, '가', '나') WHERE p.product_id = $id";
        foreach ([
            "UPDATE tbl_product SET price = 10001 WHERE product_id = $id",
            "UPDATE tbl_product SET price = 9999 WHERE product_id = $id",
            "UPDATE tbl_product SET product_name = '다른 것' WHERE product_id = $id",
            "UPDATE tbl_product_variant SET option_name = '다' WHERE variant_id = $a",
            "UPDATE tbl_cart_item SET quantity = 3 WHERE user_id = $userId",
            "UPDATE tbl_cart_item SET variant_id = $b, quantity = 2 WHERE user_id = $userId",
        ] as $sql) {
            $data = $this->sheet($client);
            TestDb::exec($sql);
            $response = $this->post($client, $data);
            $this->assertSame([409, 'cart'], [$response->status, $response->json['errors'][0]['param'] ?? null], $sql.$response->body);
            $this->assertStringContainsString('바뀌었습니다', $response->json['msg']);
            TestDb::exec($undo);
        }
        // 요약값이나 주문서 값이 없거나 틀리면 같은 답이다
        $data = $this->sheet($client);
        foreach (['quote', 'request_key'] as $name) foreach ([null, '', 'x', ['x'], strtoupper($data[$name]).'x'] as $value) {
            $this->assertSame(409, $this->post($client, [$name => $value] + $data)->status, $name);
        }
        $this->assertSame([0, 1, 9, 9], [self::countRows('tbl_order', $userId), self::countRows('tbl_cart_item', $userId), self::stock($a), self::stock($b)]);
        // 배송비 설정이 바뀐 것도 알린다
        $this->assertSame(409, $this->post($client, $this->sheet($client), ['ORDER_SHIPPING_FEE' => '3000'])->status);
        TestDb::exec("DELETE FROM tbl_cart_item WHERE user_id = $userId");
        $response = $this->post($client, $data);
        $this->assertSame(409, $response->status);
        $this->assertStringContainsString('비어 있습니다', $response->json['msg']);
    }

    /** 한 줄이라도 살 수 없으면 아무것도 저장하지 않고 어느 줄인지 알린다 */
    public function testNothingIsSavedWhenALineCannotBeBought(): void
    {
        [$client, $userId] = $this->member();
        [, $good] = self::product('좋은 것');
        $env = [];
        foreach (['부족' => "UPDATE tbl_product_variant SET stock_qty = 1 WHERE variant_id = %2\$d", '품절' => "UPDATE tbl_product_variant SET stock_qty = 0 WHERE variant_id = %2\$d",
            '옵션삭제' => "UPDATE tbl_product_variant SET del_yn = 'Y' WHERE variant_id = %2\$d", '중지' => "UPDATE tbl_product SET sale_status = 'stop' WHERE product_id = %1\$d",
            '삭제' => "UPDATE tbl_product SET del_yn = 'Y' WHERE product_id = %1\$d", '없음' => "DELETE FROM tbl_product_variant WHERE variant_id = %2\$d"] as $name => $sql) {
            TestDb::exec("DELETE FROM tbl_cart_item WHERE user_id = $userId");
            [$id, $variantId] = self::product("이름$name", [['옵', 0, 5]]);
            self::fill($userId, [$good => 1, $variantId => 2]);
            $data = $this->sheet($client);
            TestDb::exec(sprintf($sql, $id, $variantId));
            $itemId = TestDb::value("SELECT cart_item_id FROM tbl_cart_item WHERE user_id = $userId AND variant_id = $variantId");
            $response = $this->post($client, $data);
            $this->assertSame([409, ["cart_item_$itemId"]], [$response->status, array_column($response->json['errors'], 'param')], $response->body);
            $isHidden = in_array($name, ['중지', '삭제', '없음'], true);
            $this->assertStringContainsString($isHidden ? '판매하지 않는 상품' : "이름$name", $response->json['msg']);
            if ($isHidden) $this->assertStringNotContainsString("이름$name", $response->body);
            $this->assertSame([0, 2, 10], [self::countRows('tbl_order', $userId), self::countRows('tbl_cart_item', $userId), self::stock($good)], $name);

            // 주문서에는 폼이 없고 장바구니에는 버튼이 없다
            $page = $this->open('/order', $client);
            $this->assertSame([[], 1], [self::values($page, '//form[@data-order-form]'), count(self::values($page, '//*[@role="alert"]//li'))]);
            $cart = $this->open('/cart', $client);
            $this->assertSame([], self::values($cart, '//a[substring(@href, string-length(@href) - 5) = "/order"]'));
            $this->assertStringContainsString('지우거나 수량을 줄이면', $cart->body);
        }
    }

    /** 버튼 두 번, 새로 고침, 답이 끊긴 뒤 다시 보내기 */
    public function testSameSheetMakesOneOrder(): void
    {
        [$client, $userId] = $this->member();
        [$other, $otherId] = $this->member();
        [, $variantId] = self::product('한 번만');
        self::fill($userId, [$variantId => 2]);
        $data = $this->sheet($client);
        $first = $this->post($client, $data);
        $this->assertSame(201, $first->status);
        $this->assertSame($first->json['data'], $this->post($client, $data)->json['data']);
        // 그 사이에 똑같이 다시 담아도 같은 주문서로는 새 주문이 되지 않는다
        self::fill($userId, [$variantId => 2]);
        $this->assertSame($first->json['data'], $this->post($client, $data)->json['data']);
        $this->assertSame([1, 1, 8], [self::countRows('tbl_order', $userId), self::countRows('tbl_cart_item', $userId), self::stock($variantId)]);

        // 남의 주문서 값으로는 남의 주문 번호를 알 수 없다
        self::fill($otherId, [$variantId => 1]);
        $response = $this->post($other, ['request_key' => $data['request_key']] + $this->sheet($other));
        $this->assertSame([409, 0], [$response->status, self::countRows('tbl_order', $otherId)]);
        $this->assertStringNotContainsString($first->json['data'][0]['order_no'], $response->body);
        // 새 주문서는 새 주문이다
        $this->assertNotSame($first->json['data'][0]['order_no'], $this->order($client));
    }

    /** 같은 주문서를 서로 다른 세션에서 정말 동시에 보낸다(세션 잠금이 줄을 세우지 않게) */
    public function testSameSheetAtTheSameTime(): void
    {
        $ports = self::servers(4);
        [$id, $userId] = self::makeUser('USR010');
        [, $variantId] = self::product('동시 한 번');
        self::fill($userId, [$variantId => 1]);
        $first = new ApiClient();
        $first->request('POST', '/api/auth/login', ['id' => $id, 'password' => self::PASSWORD], self::ENV);
        $data = $this->sheet($first);
        $token = TestDb::value("SELECT token FROM tbl_user_token WHERE user_id = $userId");
        $this->assertNotEmpty($token);
        $sockets = array_map(function (int $port) use ($first, $data) { return self::send($first, 'POST', '/api/memberOrders/add', $data, $port); }, $ports);
        $answers = array_map([self::class, 'receive'], $sockets);
        $this->assertSame([201, 201, 201, 201], array_column($answers, 0), json_encode($answers));
        $this->assertSame([1, 9], [self::countRows('tbl_order', $userId), self::stock($variantId)]);
    }

    /** 완료 기준: 여러 회원이 동시에 주문해도 재고만큼만 팔린다 */
    public function testStockNeverGoesBelowZero(): void
    {
        $ports = self::servers(6);
        for ($round = 0; $round < 4; $round++) {
            // 두 상품을 서로 반대 차례로 담는다(교착)
            [, $a] = self::product('마지막', [['', 0, 5]]);
            [, $b] = self::product('둘째', [['', 0, 5]]);
            $buyers = [];
            foreach ($ports as $i => $port) {
                [$client, $userId] = $this->member();
                self::fill($userId, $i % 2 ? [$a => 2, $b => 2] : [$b => 2, $a => 2]);
                $buyers[] = [$client, $this->sheet($client), $port];
            }
            $sockets = array_map(function (array $buyer) { return self::send($buyer[0], 'POST', '/api/memberOrders/add', $buyer[1], $buyer[2]); }, $buyers);
            $codes = array_column(array_map([self::class, 'receive'], $sockets), 0);
            sort($codes);
            $this->assertSame([201, 201, 409, 409, 409, 409], $codes);
            $this->assertSame([1, 1], [self::stock($a), self::stock($b)]);
            $this->assertSame('4', (string)TestDb::value("SELECT SUM(quantity) FROM tbl_order_item WHERE variant_id = $a"));
        }
    }

    /** 관리자의 저장이 끝나기를 기다렸다가 바뀐 가격과 재고로 판정한다. 잠그기 전의 값으로 팔지 않는다 */
    public function testWaitsForTheAdminAndReadsAgain(): void
    {
        [$client, $userId] = $this->member();
        [$id, $variantId] = self::product('기다림', [['', 0, 5]]);
        self::fill($userId, [$variantId => 2]);
        foreach ([
            ["UPDATE tbl_product SET price = 20000 WHERE product_id = $id", 409, '바뀌었습니다', "UPDATE tbl_product SET price = 10000 WHERE product_id = $id"],
            ["UPDATE tbl_product SET sale_status = 'stop' WHERE product_id = $id", 409, '판매하지', "UPDATE tbl_product SET sale_status = 'sale' WHERE product_id = $id"],
            ["UPDATE tbl_product_variant SET stock_qty = 1 WHERE variant_id = $variantId", 409, '재고가', "UPDATE tbl_product_variant SET stock_qty = 5 WHERE variant_id = $variantId"],
            ["UPDATE tbl_product_variant SET stock_qty = 2 WHERE variant_id = $variantId", 201, 'order_no', 'DO 1'],
        ] as [$sql, $status, $word, $undo]) {
            $data = $this->sheet($client);
            TestDb::exec('START TRANSACTION');
            TestDb::exec($sql);
            $socket = self::send($client, 'POST', '/api/memberOrders/add', $data);
            $this->assertWaits($socket);
            TestDb::exec('COMMIT');
            [$code, $answer] = self::receive($socket);
            $this->assertSame($status, $code, $answer);
            $this->assertStringContainsString($word, json_encode(json_decode(explode("\r\n\r\n", $answer, 2)[1], true), JSON_UNESCAPED_UNICODE));
            TestDb::exec($undo);
        }
        $this->assertSame([0, 1], [self::stock($variantId), self::countRows('tbl_order', $userId)]);
    }

    /** 주문·관리자 저장·만료·담기가 뒤섞여도 교착이나 500 이 없고 재고가 맞는다 */
    public function testNoDeadlockWithOtherWriters(): void
    {
        $ports = self::servers(6);
        $products = [self::product('교착1', [['가', 0, 500], ['나', 0, 500]]), self::product('교착2', [['가', 0, 500], ['나', 0, 500]])];
        $variants = [$products[0][1], $products[0][2], $products[1][1], $products[1][2]];
        $admin = $this->systemAdmin();
        for ($round = 0; $round < 5; $round++) {
            [$late, $lateId] = $this->member();
            self::fill($lateId, array_fill_keys($variants, 1));
            self::makeOverdue($this->order($late));
            $sockets = [];
            foreach (array_slice($ports, 0, 3) as $i => $port) {
                [$client, $userId] = $this->member();
                self::fill($userId, array_fill_keys($i % 2 ? array_reverse($variants) : $variants, 1));
                $jobs[] = [$client, $this->sheet($client), $port];
            }
            foreach ($jobs as [$client, $data, $port]) $sockets[] = self::send($client, 'POST', '/api/memberOrders/add', $data, $port);
            foreach ($products as $i => [$id, $first, $second]) {
                $sockets[] = self::send($admin, 'PATCH', "/admin/api/products/$id", ['memo' => "메모$round", 'variants' => [['variant_id' => $second, 'sort_order' => $round + 1], ['variant_id' => $first, 'sort_order' => $round]]], $ports[3 + $i]);
            }
            $sockets[] = self::send($late, 'POST', '/api/memberCart/add', ['variant_id' => $variants[0], 'quantity' => 1], $ports[5]);
            $this->assertSame([0, 'expired: 1, failed: 0'], self::expire());
            $answers = array_map([self::class, 'receive'], $sockets);
            $this->assertSame([201, 201, 201, 200, 200, 201], array_column($answers, 0), json_encode($answers, JSON_UNESCAPED_UNICODE));
            $jobs = [];
        }
        $this->assertSame([485, 485, 485, 485], array_map([self::class, 'stock'], $variants));
    }

    /** 중간에 실패하면 모두 그대로이고, 오류 로그와 요청 로그에 배송지가 없다. 다시 보내면 주문된다 */
    public function testFailureRollsBackEverything(): void
    {
        [$client, $userId] = $this->member();
        [, $variantId] = self::product('실패');
        self::fill($userId, [$variantId => 2]);
        $data = $this->sheet($client);
        foreach (['INSERT ON tbl_order', 'INSERT ON tbl_order_item', 'DELETE ON tbl_cart_item'] as $event) {
            TestDb::exec("CREATE TRIGGER w20_fail BEFORE $event FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'w20 test'");
            // 개발 환경의 DB 오류 응답에는 실패한 문장이 들어간다
            $response = $client->request('POST', '/api/memberOrders/add', $data, self::ENV);
            $this->assertSame(500, $response->status, $event);
            foreach (self::devMode() ? ['비밀로'] : array_merge(self::SECRETS, ['비밀로', 'w20', 'Member_order']) as $word) $this->assertStringNotContainsString($word, $response->body);
            TestDb::exec('DROP TRIGGER w20_fail');
            $this->assertSame([0, 1, 10], [self::countRows('tbl_order', $userId), self::countRows('tbl_cart_item', $userId), self::stock($variantId)], $event);
        }
        $this->assertSame('0', (string)TestDb::value('SELECT COUNT(*) FROM tbl_order_item WHERE variant_id = '.$variantId));
        $this->assertSame(201, $this->post($client, $data)->status);

        $logs = '';
        foreach (glob(APPPATH.'logs/*.php') ?: [] as $file) $logs .= file_get_contents($file);
        $this->assertTrue(strpos($logs, 'order was not saved') !== false, '로그를 읽었는지');
        $logs .= json_encode(TestDb::conn()->query("SELECT * FROM tbl_rest_logs WHERE uri LIKE '%rder%'")->fetch_all(), JSON_UNESCAPED_UNICODE);
        foreach (['받는이비밀', '98761234', '9876-1234', '비밀로', '문앞비밀'] as $word) $this->assertFalse(strpos($logs, $word), $word);
    }

    /** 시간이 지난 결제 대기 주문만 만료되고, 뺀 재고만 한 번 돌아온다 */
    public function testExpire(): void
    {
        [$client, $userId] = $this->member();
        [$id, $counted, $endless, $deleted] = self::product('만료', [['센다', 0, 5], ['안 센다', 0, null], ['지움', 0, 5]]);
        self::fill($userId, [$counted => 2, $endless => 3, $deleted => 1]);
        $old = $this->order($client);
        self::fill($userId, [$counted => 1]);
        $new = $this->order($client);
        self::fill($userId, [$counted => 1]);
        $paid = $this->order($client);
        TestDb::exec("UPDATE tbl_order SET status = 'paid' WHERE order_no = '$paid'");
        $this->assertSame([1, 0, 4], [self::stock($counted), self::stock($endless), self::stock($deleted)]);
        $this->assertSame([0, 'expired: 0, failed: 0'], self::expire());

        self::makeOverdue($old);
        self::makeOverdue($paid);
        // 주문한 뒤에 재고를 세기 시작한 옵션에는 되돌리지 않고, 지운 옵션에는 되돌린다
        TestDb::exec("UPDATE tbl_product_variant SET stock_yn = 'Y', stock_qty = 7 WHERE variant_id = $endless");
        TestDb::exec("UPDATE tbl_product_variant SET del_yn = 'Y' WHERE variant_id = $deleted");

        // 재고를 되돌리지 못하면 상태도 그대로다
        TestDb::exec("CREATE TRIGGER w20_fail BEFORE UPDATE ON tbl_product_variant FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'w20 test'");
        [$code, $output] = self::expire();
        TestDb::exec('DROP TRIGGER w20_fail');
        $this->assertSame([1, 'pending'], [$code, self::status($old)]);
        $this->assertStringContainsString('expired: 0, failed: 1', $output);

        $this->assertSame([0, 'expired: 1, failed: 0'], self::expire());
        $this->assertSame([0, 'expired: 0, failed: 0'], self::expire());
        $this->assertSame([3, 7, 5], [self::stock($counted), self::stock($endless), self::stock($deleted)]);
        $this->assertSame(['expired', 'pending', 'paid'], array_map([self::class, 'status'], [$old, $new, $paid]));
        // 되돌린 시도의 기록은 남지 않는다
        $this->assertSame([[['pending', 'expired', 'system', null]], []], [self::logs($old), self::logs($new)]);
        $page = $this->open("/order/complete/$old", $client);
        $this->assertStringContainsString('결제 시간이 지나 취소됨', $page->body);
        $this->assertStringNotContainsString('까지 결제하지 않으면', $page->body);
    }

    /** 만료가 두 곳에서 동시에 돌거나 그 사이에 결제되어도 재고는 한 번만 돌아온다 */
    public function testExpireLosesToAnotherChange(): void
    {
        [$client, $userId] = $this->member();
        [, $variantId] = self::product('경쟁');
        foreach (['paid' => 8, 'expired' => 8] as $status => $stock) {
            TestDb::exec("UPDATE tbl_product_variant SET stock_qty = 10 WHERE variant_id = $variantId");
            self::fill($userId, [$variantId => 2]);
            $orderNo = $this->order($client);
            self::makeOverdue($orderNo);
            TestDb::exec('START TRANSACTION');
            TestDb::exec("UPDATE tbl_order SET status = '$status' WHERE order_no = '$orderNo'");
            $process = proc_open('cd '.escapeshellarg(FCPATH).' && DB_DATABASE='.escapeshellarg(TestDb::name()).' php index.php module/cli order_expire', [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            sleep(1);
            $this->assertTrue(proc_get_status($process)['running'], 'did not wait');
            TestDb::exec('COMMIT');
            $this->assertStringContainsString('expired: 0, failed: 0', stream_get_contents($pipes[1]));
            proc_close($process);
            $this->assertSame([$status, $stock], [self::status($orderNo), self::stock($variantId)]);
        }
    }

    /** 회원의 취소, 관리자의 취소, 만료가 정말 동시에 와도 하나만 되고 재고와 기록은 한 번이다 */
    public function testCancelsAtTheSameTime(): void
    {
        $ports = self::servers(3);
        $admin = $this->systemAdmin();
        [, $variantId] = self::product('겹친 취소');
        for ($round = 0; $round < 6; $round++) {
            [$client, $userId] = $this->member();
            self::fill($userId, [$variantId => 2]);
            $orderNo = $this->order($client);
            self::makeOverdue($orderNo);
            $orderId = TestDb::value("SELECT order_id FROM tbl_order WHERE order_no = '$orderNo'");
            $jobs = [
                [$client, 'POST', '/api/memberOrders/cancel', ['order_no' => $orderNo], $ports[0]],
                [$admin, 'PATCH', "/admin/api/orders/move/$orderId", ['from' => 'pending', 'to' => 'cancelled'], $ports[1]],
            ];
            if ($round % 2) $jobs = array_reverse($jobs);
            // 주문 행을 잡아 두어 모두 같은 자리에서 기다리게 한다
            TestDb::exec('START TRANSACTION');
            TestDb::exec("SELECT 1 FROM tbl_order WHERE order_id = $orderId FOR UPDATE");
            $sockets = array_map(function (array $job) { return self::send(...$job); }, $jobs);
            $process = proc_open('cd '.escapeshellarg(FCPATH).' && DB_DATABASE='.escapeshellarg(TestDb::name()).' php index.php module/cli order_expire', [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            foreach ($sockets as $socket) $this->assertWaits($socket);
            TestDb::exec('COMMIT');
            $codes = array_column(array_map([self::class, 'receive'], $sockets), 0);
            $expired = strpos(stream_get_contents($pipes[1]), 'expired: 1') !== false ? 1 : 0;
            proc_close($process);
            $this->assertSame([], array_diff($codes, [200, 409]), json_encode($codes));
            $this->assertSame(1, count(array_keys($codes, 200)) + $expired);
            $this->assertSame([10, 1], [self::stock($variantId), count(self::logs($orderNo))]);
        }
    }

    public function testOnlyOwnOrders(): void
    {
        [$owner, $ownerId] = $this->member();
        [$other] = $this->member();
        [, $variantId] = self::product('내 주문');
        self::fill($ownerId, [$variantId => 1]);
        $orderNo = $this->order($owner);
        $orderId = TestDb::value("SELECT order_id FROM tbl_order WHERE order_no = '$orderNo'");
        $bodies = [];
        foreach ([$orderNo, '261225-AAAAAAAAAAAA', $orderId, strtolower($orderNo), $orderNo.'x', '%27', ''] as $value) {
            $page = $this->open("/order/complete/$value", $other);
            $this->assertSame(404, $page->status, (string)$value);
            $this->assertStringNotContainsString('비밀로', $page->body);
            $bodies[] = preg_replace('/nonce="[^"]*"/', '', str_replace((string)$value ?: '-', '', $page->body));
        }
        $this->assertSame($bodies[0], $bodies[1], '남의 주문과 없는 주문의 답이 같다');
        foreach ([$orderId, strtolower($orderNo)] as $value) $this->assertSame(404, $this->open("/order/complete/$value", $owner)->status);
        $this->assertSame(200, $this->open("/order/complete/$orderNo", $owner)->status);
        $guest = $this->open("/order/complete/$orderNo");
        $this->assertSame(401, $guest->status);
        $this->assertStringNotContainsString('비밀로', $guest->body);
    }

    public function testReceiverRules(): void
    {
        [$client, $userId] = $this->member();
        [, $variantId] = self::product('칸');
        self::fill($userId, [$variantId => 1]);
        $data = $this->sheet($client);
        foreach ([
            ['receiver_name', ['', ' ', "\u{200B}", str_repeat('가', 51), ['x'], str_repeat('가', 100000)]],
            ['receiver_tel', ['', '1234', '010-1234-567890123', '+821012345678', '010-abcd-1234', "010\n12345678x", str_repeat('0', 21)]],
            ['zipcode', ['', '1234', '123456', '1234a', '１２３４５', '123-456']],
            ['address', ['', str_repeat('a', 201), "\xff\xfe"]],
            ['address_detail', [str_repeat('a', 101)]],
            ['order_memo', [str_repeat('a', 201)]],
        ] as [$field, $values]) {
            foreach ($values as $value) {
                TestDb::exec('DELETE FROM tbl_user_limits');
                $response = $this->post($client, [$field => $value] + $data);
                $this->assertSame([422, [$field]], [$response->status, array_column($response->json['errors'], 'param')], $field.' '.json_encode($value, JSON_INVALID_UTF8_SUBSTITUTE));
                $this->assertArrayNotHasKey('value', array_filter($response->json['errors'][0]));
            }
        }
        $response = $this->post($client, ['request_key' => $data['request_key'], 'quote' => $data['quote']]);
        $this->assertSame(['receiver_name', 'receiver_tel', 'zipcode', 'address'], array_column($response->json['errors'], 'param'));
        $this->assertSame([0, 1], [self::countRows('tbl_order', $userId), self::countRows('tbl_cart_item', $userId)]);

        $response = $this->post($client, ['receiver_name' => " 홍\u{202E} \n길동 ", 'receiver_tel' => '02 123 4567', 'address' => str_repeat('가', 200), 'address_detail' => ' ', 'order_memo' => "a?'\"\\"] + $data);
        $this->assertSame(201, $response->status, $response->body);
        $this->assertSame(['홍 길동', '021234567', str_repeat('가', 200), '', "a?'\"\\"], array_values(TestDb::row("SELECT receiver_name, receiver_tel, address, address_detail, order_memo FROM tbl_order WHERE user_id = $userId")));
    }

    public function testShippingFee(): void
    {
        [$client, $userId] = $this->member();
        [, $variantId] = self::product('배송비', [['', 0, null]]);
        foreach ([[4, 3000, '43000'], [5, 0, '50000']] as [$quantity, $fee, $total]) {
            self::fill($userId, [$variantId => $quantity]);
            $orderNo = $this->order($client, ['ORDER_SHIPPING_FEE' => '3000', 'ORDER_FREE_SHIPPING_OVER' => '50000', 'ORDER_EXPIRE_MINUTES' => '5']);
            $row = TestDb::row("SELECT shipping_fee, total_amount, TIMESTAMPDIFF(MINUTE, created_dt, expires_dt) AS wait FROM tbl_order WHERE order_no = '$orderNo'");
            $this->assertSame([(string)$fee, $total, '5'], array_map('strval', array_values($row)));
        }
        // 잘못 적은 값을 0원으로 읽지 않는다
        self::fill($userId, [$variantId => 1]);
        $data = $this->sheet($client);
        foreach (['3,000', '-1', '무료', '1.5'] as $value) $this->assertSame(500, $this->post($client, $data, ['ORDER_SHIPPING_FEE' => $value])->status, $value);
        $this->assertSame(2, self::countRows('tbl_order', $userId));
    }

    /** 가장 큰 금액: 999,999,999원 x 99개 x 100줄 + 배송비 */
    public function testLargestAmount(): void
    {
        [$client, $userId] = $this->member();
        $ids = self::product('비싼 것', array_map(function (int $i): array { return ["옵션$i", 0, null]; }, range(1, 100)), 999999999);
        self::fill($userId, array_fill_keys(array_slice($ids, 1), 99));
        $env = ['ORDER_SHIPPING_FEE' => '999999999'];
        $orderNo = $this->order($client, $env);
        $this->assertSame(['9899999990100', '9900999990099'], array_map('strval', array_values(TestDb::row("SELECT item_amount, total_amount FROM tbl_order WHERE order_no = '$orderNo'"))));
        $this->assertSame('9899999990100', (string)TestDb::value('SELECT SUM(i.amount) FROM tbl_order_item i JOIN tbl_order o ON o.order_id = i.order_id WHERE o.order_no = \''.$orderNo.'\''));
        $page = $this->open("/order/complete/$orderNo", $client);
        foreach (['9,900,999,990,099원', '98,999,999,901원'] as $word) $this->assertStringContainsString($word, $page->body);
        $this->assertSame(0, self::countRows('tbl_cart_item', $userId));
    }

    public function testPendingLimit(): void
    {
        [$client, $userId] = $this->member();
        [, $variantId] = self::product('한도');
        for ($i = 0; $i < 3; $i++) {
            self::fill($userId, [$variantId => 1]);
            $orders[] = $this->order($client);
        }
        self::fill($userId, [$variantId => 1]);
        $data = $this->sheet($client);
        $response = $this->post($client, $data);
        $this->assertSame(422, $response->status);
        $this->assertStringContainsString('3건까지', $response->json['errors'][0]['msg']);
        $this->assertSame([3, 1, 7], [self::countRows('tbl_order', $userId), self::countRows('tbl_cart_item', $userId), self::stock($variantId)]);
        self::makeOverdue($orders[0]);
        self::expire();
        $this->assertSame(201, $this->post($client, $data)->status);
    }

    public function testWhoCanUse(): void
    {
        [$client, $userId] = $this->member();
        [, $variantId] = self::product('권한');
        self::fill($userId, [$variantId => 1]);
        $data = $this->sheet($client);
        $this->assertSame(401, $this->post(null, $data)->status);
        $this->assertSame(403, $this->post($client, $data, [], ['Origin: https://evil.test'])->status);
        $this->assertSame(404, $this->systemAdmin()->request('POST', '/admin/api/memberOrders/add', $data, self::ENV)->status);
        foreach (['', '/index', '/1', '/add'] as $path) $this->assertGreaterThanOrEqual(400, $client->request('GET', "/api/memberOrders$path", [], self::ENV)->status, $path);
        foreach (['/index', '/1', ''] as $path) $this->assertGreaterThanOrEqual(400, $client->request('POST', "/api/memberOrders$path", $data, self::ENV)->status, $path);
        $guest = $this->open('/order');
        $this->assertSame(401, $guest->status);
        $this->assertStringContainsString('return=%2Forder', $guest->body);
        $this->assertSame(0, self::countRows('tbl_order', $userId));

        TestDb::exec('DELETE FROM tbl_user_limits');
        for ($i = 0; $i < 20; $i++) $this->assertSame(422, $this->post($client, [])->status);
        $limited = $this->post($client, $data);
        $this->assertSame(401, $limited->status);
        $this->assertCount(1, preg_grep('/^Retry-After: \d+/i', $limited->headers));
    }

    /** 결제하지 않은 주문은 탈퇴하면 취소되고 재고가 돌아온다. 결제한 주문은 그대로 남는다 */
    public function testWithdraw(): void
    {
        [$client, $userId] = $this->member();
        [$other, $otherId] = $this->member();
        [, $variantId] = self::product('탈퇴');
        foreach ([[$client, $userId], [$client, $userId], [$other, $otherId]] as [$buyer, $buyerId]) {
            self::fill($buyerId, [$variantId => 1]);
            $orders[] = $this->order($buyer);
        }
        TestDb::exec("UPDATE tbl_order SET status = 'paid' WHERE order_no = '{$orders[0]}'");
        $this->assertSame(200, $client->request('POST', '/api/auth/withdraw', ['current_password' => self::PASSWORD], self::ENV)->status);
        $this->assertSame(['paid', 'cancelled', 'pending'], array_map([self::class, 'status'], $orders));
        $this->assertSame([["pending", "cancelled", "member", $userId]], self::logs($orders[1]));
        $this->assertSame(8, self::stock($variantId));

        // 취소하지 못해도 탈퇴는 된다. 남은 주문은 만료로 처리된다
        TestDb::exec("CREATE TRIGGER w20_fail BEFORE UPDATE ON tbl_order FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'w20 test'");
        $response = $other->request('POST', '/api/auth/withdraw', ['current_password' => self::PASSWORD], self::ENV);
        TestDb::exec('DROP TRIGGER w20_fail');
        $this->assertSame('Y', TestDb::value("SELECT withdraw_yn FROM tbl_user WHERE user_id = $otherId"));
        if (!self::devMode()) $this->assertSame(200, $response->status);
        self::makeOverdue($orders[2]);
        self::expire();
        $this->assertSame(['expired', 9], [self::status($orders[2]), self::stock($variantId)]);
    }

    /** 탈퇴를 기다리던 주문은 만들어지지 않는다 */
    public function testOrderWaitsForWithdraw(): void
    {
        [$client, $userId] = $this->member();
        [, $variantId] = self::product('탈퇴 중');
        self::fill($userId, [$variantId => 1]);
        $data = $this->sheet($client);
        TestDb::exec('START TRANSACTION');
        TestDb::exec("UPDATE tbl_user SET withdraw_yn = 'Y' WHERE user_id = $userId");
        $socket = self::send($client, 'POST', '/api/memberOrders/add', $data);
        $this->assertWaits($socket);
        TestDb::exec('COMMIT');
        $this->assertContains(self::receive($socket)[0], [401, 403, 404]);
        $this->assertSame([0, 10], [self::countRows('tbl_order', $userId), self::stock($variantId)]);
    }

    /** 기본은 꺼짐. 꺼졌거나 표가 없으면 주문 주소만 404 이고 나머지는 그대로다 */
    public function testClosed(): void
    {
        [$client, $userId] = $this->member();
        [$id, $variantId] = self::product('꺼짐');
        self::fill($userId, [$variantId => 1]);
        $data = $this->sheet($client);
        $check = function (array $env) use ($client, $id, $data): void {
            foreach ([$client, null] as $reader) {
                foreach (['/order', '/order/complete/261225-AAAAAAAAAAAA'] as $path) $this->assertSame(404, $this->open($path, $reader, $env)->status, $path);
                foreach (["/shop/product/$id", '/home'] as $path) $this->assertSame(200, $this->open($path, $reader, $env)->status, $path);
            }
            $this->assertSame(404, $this->post($client, $data, $env)->status);
            $cart = $this->open('/cart', $client, $env);
            $this->assertSame(200, $cart->status);
            $this->assertStringNotContainsString('주문하기', $cart->body);
            @unlink(APPPATH.'cache/sitemap_xml');
            $map = $this->open('/sitemap.xml', null, $env);
            @unlink(APPPATH.'cache/sitemap_xml');
            $this->assertSame(200, $map->status);
            $this->assertStringNotContainsString('/order', $map->body);
        };
        foreach (['', 'FALSE', 'on1'] as $value) $check(['WEB_ORDER' => $value]);

        [$leaver] = $this->member();
        // 세 표가 다 있어야 열린다. 기록 표만 없어도 상태를 바꾸다 실패하는 대신 닫혀 있다
        $off = [];
        try {
            foreach ([['tbl_order_log'], ['tbl_order', 'tbl_order_item']] as $tables) {
                foreach ($tables as $table) {
                    TestDb::exec("RENAME TABLE $table TO {$table}_off");
                    $off[] = $table;
                }
                $check([]);
                $this->assertSame([0, 'no order tables - nothing to do'], self::expire());
            }
            $this->assertSame(200, $leaver->request('POST', '/api/auth/withdraw', ['current_password' => self::PASSWORD], self::ENV)->status);
            foreach ($off as $table) TestDb::exec("RENAME TABLE {$table}_off TO $table");
            $off = ['tbl_product_image'];
            TestDb::exec('RENAME TABLE tbl_product_image TO tbl_product_image_off');
            foreach (['/order', '/orders', '/cart'] as $path) $this->assertSame(404, $this->open($path, $client)->status, $path);
        } finally {
            foreach ($off as $table) TestDb::exec("RENAME TABLE {$table}_off TO $table");
        }
        $this->assertSame(0, self::countRows('tbl_order', $userId));
    }

    /** 두 번 실행해도 되고 새 DB 와 같은 표가 된다 */
    public function testMigration(): void
    {
        $create = function (): array {
            return array_map(function (string $table): string { return preg_replace('/ AUTO_INCREMENT=\d+/', '', TestDb::row("SHOW CREATE TABLE $table")['Create Table']); }, ['tbl_order', 'tbl_order_item', 'tbl_order_log']);
        };
        $run = function (): void {
            TestDb::conn()->multi_query(file_get_contents(FCPATH.'docs/migrations/2026-12-25-order-tables.sql'));
            do { if ($result = TestDb::conn()->store_result()) $result->free(); } while (TestDb::conn()->more_results() && TestDb::conn()->next_result());
            $this->assertSame('', TestDb::conn()->error);
        };
        $expected = $create();
        $count = TestDb::value('SELECT COUNT(*) FROM tbl_order');
        $run();
        $this->assertSame($count, TestDb::value('SELECT COUNT(*) FROM tbl_order'), '다시 실행해도 자료가 남는다');
        TestDb::exec('DROP TABLE tbl_order_log, tbl_order_item, tbl_order');
        $run();
        $this->assertSame($expected, $create());
    }
}
