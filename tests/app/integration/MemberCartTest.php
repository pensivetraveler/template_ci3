<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * 회원 장바구니 (빌더-243, docs/builder/components.md 7-20): 옵션 번호와 수량만 저장하고 가격·이름·품절은 볼 때마다 상품에서 읽는다.
 * 자기 줄만 보고 고치고 지우며, 닫힌 상품은 없는 번호와 같고, 재고 수량·원가·SKU 는 어디에도 나가지 않는다
 */
class MemberCartTest extends ApiTestCase
{
    private const ENV = ['APP_URL' => 'https://site.example.test', 'WEB_AUTH_API' => 'TRUE'];
    /** 응답 어디에도 없어야 하는 값 */
    private const SECRETS = ['7654321', '메모비밀', '8765432', 'SKU-SECRET', '3456789', 'user_id', 'stock_', 'A PHP Error', '<script>alert', 'w19private'];
    private const TABLES = ['tbl_cart_item', 'tbl_product_image', 'tbl_product_variant', 'tbl_product'];
    private const STOCK = 8765432;

    private static int $fileId = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::clear();
        TestDb::exec("INSERT INTO tbl_file (file_name, file_type, file_link, file_path, full_path, raw_name, orig_name, client_name, file_ext, file_size, created_id) VALUES ('x', 'image/png', 'public/uploads/w19/main.png', 'w19private', 'w19private', 'x', 'x', 'x', '.png', 1, 1)");
        self::$fileId = (int)TestDb::conn()->insert_id;
    }

    public static function tearDownAfterClass(): void
    {
        self::clear();
        TestDb::exec('DELETE FROM tbl_file WHERE file_id = '.self::$fileId);
        parent::tearDownAfterClass();
    }

    protected function tearDown(): void
    {
        TestDb::exec('ROLLBACK');
    }

    private static function clear(): void
    {
        foreach (self::TABLES as $table) TestDb::exec("DELETE FROM $table");
    }

    /** @return int[] [상품 번호, 옵션 번호, …]. 옵션은 [이름, 차이, 재고(null 이면 세지 않음)] */
    private static function product(string $name, array $variants = [['', 0, self::STOCK]], int $price = 10000, string $status = 'sale'): array
    {
        TestDb::exec("INSERT INTO tbl_product (product_name, price, cost_price, memo, thumbnail, sale_status, created_id) VALUES ('".TestDb::esc($name)."', $price, 7654321, '메모비밀', ".self::$fileId.", '$status', 3456789)");
        $ids = [(int)TestDb::conn()->insert_id];
        foreach ($variants as $i => [$option, $add, $stock]) {
            TestDb::exec("INSERT INTO tbl_product_variant (product_id, option_name, sku, price_add, stock_yn, stock_qty, sort_order, created_id) VALUES ({$ids[0]}, '".TestDb::esc($option)."', 'SKU-SECRET-{$ids[0]}-$i', $add, '".($stock === null ? 'N' : 'Y')."', ".(int)$stock.", $i, 3456789)");
            $ids[] = (int)TestDb::conn()->insert_id;
        }
        return $ids;
    }

    /** @return array [세션 쿠키만 쓰는 클라이언트, user_id, 로그인 id] */
    private function member(): array
    {
        [$id, $userId] = self::makeUser('USR010');
        $client = new ApiClient();
        $this->assertSame(200, $client->request('POST', '/api/auth/login', ['id' => $id, 'password' => self::PASSWORD], self::ENV)->status);
        return [$client, $userId, $id];
    }

    private function post(?ApiClient $client, string $path, array $data = [], array $headers = []): ApiResponse
    {
        $response = ($client ?? new ApiClient())->request('POST', "/api/memberCart/$path", $data, self::ENV, $headers);
        $this->assertNoSecrets($response, $path);
        return $response;
    }

    private function open(string $path, ?ApiClient $client = null, array $env = self::ENV): ApiResponse
    {
        $page = ($client ?? new ApiClient())->request('GET', $path, [], $env, ['X-Requested-With: none']);
        $this->assertNoSecrets($page, $path);
        return $page;
    }

    private function assertNoSecrets(ApiResponse $page, string $path): void
    {
        $all = implode("\n", $page->headers).$page->body.json_encode($page->json, JSON_UNESCAPED_UNICODE);
        foreach (self::SECRETS as $word) $this->assertStringNotContainsString($word, $all, "$path $word");
    }

    /** 담고 줄 번호를 돌려준다 */
    private function add(ApiClient $client, int $variantId, $quantity = 1, array $extra = []): int
    {
        $response = $this->post($client, 'add', ['variant_id' => $variantId, 'quantity' => $quantity] + $extra);
        $this->assertSame(201, $response->status, $response->body);
        $this->assertSame(['cart_item_id'], array_keys($response->json['data'][0]));
        return (int)$response->json['data'][0]['cart_item_id'];
    }

    private static function rows(int $userId): array
    {
        $result = TestDb::conn()->query("SELECT variant_id, quantity FROM tbl_cart_item WHERE user_id = $userId ORDER BY cart_item_id");
        return array_map(function (array $row): array { return [(int)$row['variant_id'], (int)$row['quantity']]; }, $result->fetch_all(MYSQLI_ASSOC));
    }

    private static function values(ApiResponse $page, string $query): array
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$page->body);
        $values = [];
        foreach ((new DOMXPath($dom))->query($query) as $node) $values[] = preg_replace(['~^https?://127[^/]+~', '/\s+/'], ['', ' '], trim($node->nodeValue));
        return $values;
    }

    /** 장바구니의 줄마다 보이는 글자(버튼 빼고), 합계 */
    private function cart(ApiClient $client): array
    {
        $page = $this->open('/cart', $client);
        $this->assertSame(200, $page->status, $page->body);
        $lines = [];
        foreach (self::values($page, '//li[starts-with(@id, "cart-item-")]/@id') as $id) {
            $lines[] = implode(' | ', self::values($page, "//li[@id='$id']//h2|//li[@id='$id']//p|//li[@id='$id']//dl/div"));
        }
        return [$lines, self::values($page, '//*[@class="web-cart-total"]//strong')[0] ?? null];
    }

    public function testAddShowChangeAndRemove(): void
    {
        [$client, $userId, $loginId] = $this->member();
        [$shirtId, $red, $blue] = self::product('셔츠 <b>', [['빨강 "', 500, self::STOCK], ['파랑', 0, null]]);
        [, $hat] = self::product('모자', [['', 0, 3]], 2000);
        $empty = $this->open('/cart', $client);
        $this->assertStringContainsString('장바구니가 비어 있습니다', $empty->body);

        // 요청의 가격·이름·회원·줄 번호는 쓰지 않는다
        $first = $this->add($client, $red, 2, ['price' => 1, 'product_name' => '가짜', 'user_id' => 1, 'cart_item_id' => 1, 'created_id' => 1]);
        $second = $this->add($client, $hat, 3);
        $this->assertSame($first, $this->add($client, $red, '1'), '같은 옵션은 수량을 더한다');
        $this->assertSame([[$red, 3], [$hat, 3]], self::rows($userId));

        $page = $this->open('/cart', $client);
        $this->assertSame([['모자 | 가격2,000원 | 수량3 | 소계6,000원', '셔츠 <b> | 옵션: 빨강 " | 가격10,500원 | 수량3 | 소계31,500원'], '37,500원'], $this->cart($client));
        $this->assertSame("/shop/product/$shirtId", self::values($page, '//li//h2/a/@href')[1]);
        $this->assertSame(['/public/uploads/w19/main.png'], array_unique(self::values($page, '//li//img/@src')));
        $this->assertSame(['모자 수량', '셔츠 <b> 빨강 " 수량'], self::values($page, '//li//input/@aria-label'));
        $this->assertStringNotContainsString($loginId, $page->body);
        // 캐시·색인되지 않는다
        $this->assertStringContainsString('no-store', implode("\n", preg_grep('/^Cache-Control:/i', $page->headers)));
        $this->assertSame([['noindex'], []], [self::values($page, '//meta[@name="robots"]/@content'), self::values($page, '//link[@rel="canonical"]')]);
        $this->assertSame([], self::values($page, '//script[contains(@src, "jquery")]/@src'));

        $response = $this->post($client, "edit/$first", ['quantity' => '1', 'variant_id' => $blue, 'price' => 1, 'user_id' => 1]);
        $this->assertSame([200, $first], [$response->status, $response->json['data'][0]['cart_item_id']]);
        $this->assertSame(200, $this->post($client, "edit/$first", ['quantity' => '1'])->status, '같은 수량');
        $this->assertSame(200, $this->post($client, "remove/$second")->status);
        $this->assertSame([[$red, 1]], self::rows($userId));
        $this->assertSame(404, $this->post($client, "remove/$second")->status);
    }

    /** 완료 기준: 담은 뒤 바뀐 가격·이름·옵션이 바로 보인다 */
    public function testPriceIsReadEveryTime(): void
    {
        [$client] = $this->member();
        [$productId, $variantId] = self::product('가방', [['큰 것', 1000, null]]);
        $this->add($client, $variantId, 2);
        $this->assertSame([['가방 | 옵션: 큰 것 | 가격11,000원 | 수량2 | 소계22,000원'], '22,000원'], $this->cart($client));
        TestDb::exec("UPDATE tbl_product SET price = 20000, product_name = '새 가방' WHERE product_id = $productId");
        TestDb::exec("UPDATE tbl_product_variant SET price_add = -500, option_name = '작은 것' WHERE variant_id = $variantId");
        $this->assertSame([['새 가방 | 옵션: 작은 것 | 가격19,500원 | 수량2 | 소계39,000원'], '39,000원'], $this->cart($client));
        $columns = array_column(TestDb::conn()->query('SHOW COLUMNS FROM tbl_cart_item')->fetch_all(MYSQLI_ASSOC), 'Field');
        $this->assertSame(['cart_item_id', 'user_id', 'variant_id', 'quantity', 'created_dt', 'updated_dt'], $columns);
    }

    /** 살 수 없는 줄은 까닭을 보이고 합계에서 빼며, 지울 수 있다. 닫힌 상품의 이름은 상세처럼 나오지 않는다 */
    public function testLinesThatCannotBeBought(): void
    {
        [$client, $userId] = $this->member();
        $items = [];
        foreach (['열림', '중지', '준비', '삭제', '옵션삭제', '품절', '부족', '없는상품', '없는옵션'] as $name) {
            $ids[$name] = self::product("이름$name", [["옵션$name", 0, 10]]);
            $items[$name] = $this->add($client, $ids[$name][1], 5);
        }
        TestDb::exec("UPDATE tbl_product SET sale_status = 'stop' WHERE product_id = {$ids['중지'][0]}");
        TestDb::exec("UPDATE tbl_product SET sale_status = 'ready' WHERE product_id = {$ids['준비'][0]}");
        TestDb::exec("UPDATE tbl_product SET del_yn = 'Y' WHERE product_id = {$ids['삭제'][0]}");
        TestDb::exec("UPDATE tbl_product_variant SET del_yn = 'Y' WHERE variant_id = {$ids['옵션삭제'][1]}");
        TestDb::exec("UPDATE tbl_product_variant SET stock_qty = 0 WHERE variant_id = {$ids['품절'][1]}");
        TestDb::exec("UPDATE tbl_product_variant SET stock_qty = 4 WHERE variant_id = {$ids['부족'][1]}");
        TestDb::exec("DELETE FROM tbl_product WHERE product_id = {$ids['없는상품'][0]}");
        TestDb::exec("DELETE FROM tbl_product_variant WHERE variant_id = {$ids['없는옵션'][1]}");

        $closed = '판매하지 않는 상품 | 지금은 판매하지 않습니다. 합계에서 뺐습니다. | 수량5';
        [$lines, $total] = $this->cart($client);
        $this->assertSame([
            $closed, $closed,
            '이름부족 | 옵션: 옵션부족 | 재고가 담은 수량보다 적습니다. 수량을 줄여 주세요. 합계에서 뺐습니다. | 가격10,000원 | 수량5',
            '이름품절 | 옵션: 옵션품절 | 품절입니다. 합계에서 뺐습니다. | 가격10,000원 | 수량5',
            '이름옵션삭제 | 담은 옵션이 없어졌습니다. 상품에서 다시 골라 주세요. 합계에서 뺐습니다. | 수량5',
            $closed, $closed, $closed,
            '이름열림 | 옵션: 옵션열림 | 가격10,000원 | 수량5 | 소계50,000원',
        ], $lines);
        $this->assertSame('50,000원', $total);
        $page = $this->open('/cart', $client);
        foreach (['이름중지', '이름준비', '이름삭제', '옵션중지', '옵션옵션삭제', '/shop/product/'.$ids['중지'][0].'"'] as $word) $this->assertStringNotContainsString($word, $page->body);
        // 수량은 살 수 있거나 줄이면 살 수 있는 줄에서만 바꾼다. 지우기는 모든 줄에
        $this->assertCount(2, self::values($page, '//form[@data-cart-form="edit"]'));
        $this->assertCount(9, self::values($page, '//form[@data-cart-form="remove"]'));

        // 줄이면 다시 합계에 들어간다
        $this->assertSame(200, $this->post($client, "edit/{$items['부족']}", ['quantity' => 4])->status);
        $this->assertSame('90,000원', $this->cart($client)[1]);
        foreach ($items as $name => $id) $this->assertSame(200, $this->post($client, "remove/$id")->status, $name);
        $this->assertSame([], self::rows($userId));
    }

    /** 닫힌 상품의 옵션은 없는 번호와 같은 답이다 */
    public function testCannotAddClosedOnes(): void
    {
        [$client, $userId] = $this->member();
        $ready = self::product('준비', [['', 0, 0]], 10000, 'ready');
        $stop = self::product('중지', [['', 0, 9]], 10000, 'stop');
        $deleted = self::product('삭제');
        TestDb::exec("UPDATE tbl_product SET del_yn = 'Y' WHERE product_id = {$deleted[0]}");
        $removed = self::product('옵션', [['가', 0, 9], ['나', 0, 9]]);
        TestDb::exec("UPDATE tbl_product_variant SET del_yn = 'Y' WHERE variant_id = {$removed[1]}");

        $bodies = [];
        foreach ([$ready[1], $stop[1], $deleted[1], $removed[1], 99999999, 0, '', 'abc', '0'.$removed[2], $removed[2].'x', [$removed[2]]] as $variantId) {
            $response = $this->post($client, 'add', ['variant_id' => $variantId, 'quantity' => 1]);
            $this->assertSame(404, $response->status, json_encode($variantId));
            $bodies[] = $response->body;
        }
        $bodies[] = $this->post($client, 'add', ['quantity' => 1])->body;
        // 담은 뒤에 닫힌 것을 더 담을 때도, 합한 수량이 넘칠 때도
        TestDb::exec("INSERT INTO tbl_cart_item (user_id, variant_id, quantity) VALUES ($userId, {$stop[1]}, 99)");
        $bodies[] = $this->post($client, 'add', ['variant_id' => $stop[1], 'quantity' => 1])->body;
        $this->assertCount(1, array_unique($bodies));
        $this->assertSame([[$stop[1], 99]], self::rows($userId));
    }

    public function testStockAndQuantity(): void
    {
        [$client, $userId] = $this->member();
        [, $soldOut, $few, $endless] = self::product('양말', [['품절', 0, 0], ['조금', 0, 3], ['무제한', 0, null]]);
        $fail = function (string $path, array $data, string $param, string $message) use ($client): void {
            $response = $this->post($client, $path, $data);
            $this->assertSame([422, $param], [$response->status, $response->json['errors'][0]['param'] ?? null], $response->body);
            $this->assertStringContainsString($message, $response->json['errors'][0]['msg']);
        };
        $fail('add', ['variant_id' => $soldOut, 'quantity' => 1], 'variant_id', '품절');
        $fail('add', ['variant_id' => $few, 'quantity' => 4], 'quantity', '재고가 모자랍니다');
        $id = $this->add($client, $few, 2);
        $fail('add', ['variant_id' => $few, 'quantity' => 2], 'quantity', '재고가 모자랍니다');
        $this->add($client, $endless, 99);
        $fail('add', ['variant_id' => $endless, 'quantity' => 1], 'quantity', '99개까지');

        foreach ([null, 0, -1, 100, '1.0', '1.5', '01', ' 1', '1e1', 'abc', '', [1], '99999999999999999999'] as $quantity) {
            $fail('add', ['variant_id' => $few, 'quantity' => $quantity], 'quantity', '1부터 99까지');
            $fail("edit/$id", ['quantity' => $quantity], 'quantity', '1부터 99까지');
        }
        $this->assertSame([[$few, 2], [$endless, 99]], self::rows($userId));

        // JSON 으로 보내도 같다
        $json = ['Content-Type: application/json'];
        foreach ([true, 1.5, '1 '] as $quantity) $this->assertSame(422, $this->post($client, "edit/$id", ['quantity' => $quantity], $json)->status);
        $this->assertSame(200, $this->post($client, "edit/$id", ['quantity' => 1], $json)->status);
        // 재고는 줄지 않는다
        $this->assertSame('3', (string)TestDb::value("SELECT stock_qty FROM tbl_product_variant WHERE variant_id = $few"));
    }

    public function testItemLimit(): void
    {
        [$client, $userId] = $this->member();
        $ids = self::product('많은 옵션', array_map(function (int $i): array { return ["옵션$i", 0, null]; }, range(1, 101)));
        array_shift($ids);
        foreach (array_slice($ids, 0, 99) as $id) TestDb::exec("INSERT INTO tbl_cart_item (user_id, variant_id, quantity) VALUES ($userId, $id, 1)");
        $this->add($client, $ids[99]);
        $response = $this->post($client, 'add', ['variant_id' => $ids[100], 'quantity' => 1]);
        $this->assertSame(422, $response->status);
        $this->assertStringContainsString('100가지까지', $response->json['errors'][0]['msg']);
        $this->add($client, $ids[0]);
        $this->assertCount(100, self::rows($userId));
        $this->assertSame('1,010,000원', $this->cart($client)[1]);
    }

    /** 남의 줄은 없는 줄과 같다 */
    public function testOnlyOwnItems(): void
    {
        [$owner, $ownerId] = $this->member();
        [$other, $otherId] = $this->member();
        [, $variantId] = self::product('내 것');
        $id = $this->add($owner, $variantId, 2);
        $bodies = [];
        foreach ([$id, 99999999, 0, 'abc', "0$id", "{$id}x", ''] as $itemId) foreach (['edit', 'remove'] as $method) {
            $response = $this->post($other, "$method/$itemId", ['quantity' => 9, 'user_id' => $ownerId]);
            $this->assertSame(404, $response->status, "$method/$itemId");
            $bodies[] = $response->body;
        }
        $this->assertCount(1, array_unique($bodies));
        $this->assertSame([[$variantId, 2]], self::rows($ownerId));
        $this->assertSame([[], null], $this->cart($other));
        // 같은 옵션을 담아도 저마다 한 줄이다
        $this->add($other, $variantId, 1, ['user_id' => $ownerId]);
        $this->assertSame([[[$variantId, 2]], [[$variantId, 1]]], [self::rows($ownerId), self::rows($otherId)]);
        // 주소에 회원을 적어도 자기 것이다
        $this->assertStringContainsString('10,000원', $this->open("/cart?user_id=$ownerId", $other)->body);
        $this->assertStringNotContainsString('20,000원', $this->open("/cart?user_id=$ownerId", $other)->body);
    }

    public function testWhoCanUse(): void
    {
        [$client, $userId] = $this->member();
        [, $variantId] = self::product('권한');
        $id = $this->add($client, $variantId);
        $data = ['variant_id' => $variantId, 'quantity' => 1];
        foreach (["add", "edit/$id", "remove/$id", 'edit/99999999'] as $path) {
            $this->assertSame(401, $this->post(null, $path, $data)->status, $path);
            $this->assertSame(403, $this->post($client, $path, $data, ['Origin: https://evil.test'])->status, $path);
            $this->assertSame(404, $this->systemAdmin()->request('POST', "/admin/api/memberCart/$path", $data, self::ENV)->status, $path);
            $this->assertGreaterThanOrEqual(400, $client->request('GET', "/api/memberCart/$path", [], self::ENV)->status, $path);
        }
        foreach (['', '/index', "/$id"] as $path) $this->assertGreaterThanOrEqual(400, $client->request('GET', "/api/memberCart$path", [], self::ENV)->status, $path);
        $this->assertSame([[$variantId, 1]], self::rows($userId));

        $guest = $this->open('/cart');
        $this->assertSame(401, $guest->status);
        $this->assertStringContainsString('return=%2Fcart', $guest->body);

        TestDb::exec('DELETE FROM tbl_user_limits');
        for ($i = 0; $i < 60; $i++) $this->assertSame(422, $this->post($client, 'add')->status);
        $limited = $this->post($client, 'add', $data);
        $this->assertSame(401, $limited->status);
        $this->assertCount(1, preg_grep('/^Retry-After: \d+/i', $limited->headers));
    }

    /** 같은 옵션을 동시에 담으면 앞 요청이 끝나기를 기다렸다가 그 줄에 더한다. 줄이 둘 생기거나 500 이 나지 않는다 */
    public function testAddWaitsForTheSameMember(): void
    {
        [$client, $userId] = $this->member();
        [$other] = $this->member();
        [, $variantId] = self::product('동시');
        TestDb::exec('START TRANSACTION');
        TestDb::exec("SELECT user_id FROM tbl_user WHERE user_id = $userId FOR UPDATE");
        TestDb::exec("INSERT INTO tbl_cart_item (user_id, variant_id, quantity) VALUES ($userId, $variantId, 2)");
        $socket = $this->send($client, '/api/memberCart/add', ['variant_id' => $variantId, 'quantity' => 3]);
        $wait = [$socket];
        $none = null;
        $this->assertSame(0, stream_select($wait, $none, $none, 1), 'did not wait');
        TestDb::exec('COMMIT');
        $answer = stream_get_contents($socket);
        fclose($socket);
        $this->assertMatchesRegularExpression('#^HTTP/\S+ 201#', $answer);
        $this->assertSame([[$variantId, 5]], self::rows($userId));

        // 관리자가 그 상품을 저장하는 동안에도 담을 수 있다(상품과 옵션을 잠그지 않는다)
        TestDb::exec('START TRANSACTION');
        TestDb::exec("UPDATE tbl_product_variant SET stock_qty = 1 WHERE variant_id = $variantId");
        $this->add($other, $variantId, 2);
        TestDb::exec('ROLLBACK');
    }

    /** 답을 기다리지 않고 보낸다 @return resource */
    private function send(ApiClient $client, string $path, array $data)
    {
        $body = http_build_query($data);
        $socket = stream_socket_client('tcp://'.substr(ApiClient::base(), 7), $code, $message, 5);
        $cookies = implode('; ', array_map(function ($name, $value) { return "$name=$value"; }, array_keys($client->cookies), $client->cookies));
        fwrite($socket, "POST $path HTTP/1.0\r\nHost: 127.0.0.1\r\nX-Requested-With: XMLHttpRequest\r\nCookie: $cookies\r\nX-Test-Env: ".base64_encode(json_encode(self::ENV))
            ."\r\nContent-Type: application/x-www-form-urlencoded\r\nContent-Length: ".strlen($body)."\r\n\r\n$body");
        stream_set_timeout($socket, 30);
        return $socket;
    }

    /** 탈퇴하면 그 회원의 것만 지우고, 탈퇴를 기다리던 담기는 다시 넣지 않는다 */
    public function testWithdraw(): void
    {
        [$client, $userId] = $this->member();
        [$other, $otherId] = $this->member();
        [, $variantId] = self::product('탈퇴');
        $this->add($client, $variantId);
        $this->add($other, $variantId);
        $this->assertSame(200, $client->request('POST', '/api/auth/withdraw', ['current_password' => self::PASSWORD], self::ENV)->status);
        $this->assertSame([[], [[$variantId, 1]]], [self::rows($userId), self::rows($otherId)]);

        TestDb::exec('START TRANSACTION');
        TestDb::exec("UPDATE tbl_user SET withdraw_yn = 'Y' WHERE user_id = $otherId");
        TestDb::exec("DELETE FROM tbl_cart_item WHERE user_id = $otherId");
        $socket = $this->send($other, '/api/memberCart/add', ['variant_id' => $variantId, 'quantity' => 1]);
        $wait = [$socket];
        $none = null;
        $this->assertSame(0, stream_select($wait, $none, $none, 1), 'did not wait');
        TestDb::exec('COMMIT');
        $this->assertMatchesRegularExpression('#^HTTP/\S+ 40[134]#', stream_get_contents($socket));
        fclose($socket);
        $this->assertSame([], self::rows($otherId));
    }

    public function testProductPage(): void
    {
        [$client] = $this->member();
        [$id, $red, $blue] = self::product('셔츠', [['빨강', 0, 0], ['파랑', 500, self::STOCK], ['검정', 0, null]]);
        $page = $this->open("/shop/product/$id", $client);
        $this->assertSame(['/api/memberCart/add'], self::values($page, '//form[@data-cart-form="add"]/@action'));
        $this->assertSame([(string)$red, (string)$blue, (string)($blue + 1)], self::values($page, '//form//fieldset[legend]//input[@type="radio" and @name="variant_id" and @required]/@value'));
        $this->assertSame([(string)$red], self::values($page, '//form//input[@disabled]/@value'));
        $this->assertSame([], self::values($page, '//form//input[@checked]/@value'));
        $this->assertSame(['빨강', '파랑', '검정', '수량'], self::values($page, '//form//label[@for]'));
        $this->assertSame([['1'], ['99']], [self::values($page, '//input[@name="quantity"]/@min'), self::values($page, '//input[@name="quantity"]/@max')]);
        $this->assertCount(1, self::values($page, '//form//*[@role="status"]'));
        $this->assertCount(1, self::values($page, '//script[contains(@src, "web/js/cart.js")]/@src'));

        // 비로그인: 옵션 번호와 폼 없이 로그인으로 가는 길만. 로그인하면 이 상품으로 돌아온다
        $page = $this->open("/shop/product/$id");
        $this->assertSame(['/auth?return=%2Fshop%2Fproduct%2F'.$id], self::values($page, '//*[@class="web-cart-login"]/a/@href'));
        foreach (['variant_id', 'memberCart', 'cart.js'] as $word) $this->assertStringNotContainsString($word, $page->body);
        $login = $this->open("/auth/login?return=%2Fshop%2Fproduct%2F$id");
        $this->assertStringContainsString("/shop/product/$id", $login->body);
        $this->assertStringNotContainsString('web-cart-login', $this->open("/shop/product/$id", null, ['WEB_AUTH_API' => 'FALSE'])->body);

        // 옵션이 없는 상품은 숨은 칸, 살 수 있는 옵션이 하나면 골라 둔다, 모두 품절이면 폼이 없다
        [$id, $variantId] = self::product('모자');
        $this->assertSame([(string)$variantId], self::values($this->open("/shop/product/$id", $client), '//form//input[@type="hidden" and @name="variant_id"]/@value'));
        [$id, , $open] = self::product('하나', [['가', 0, 0], ['나', 0, 5]]);
        $this->assertSame([(string)$open], self::values($this->open("/shop/product/$id", $client), '//form//input[@checked]/@value'));
        [$id] = self::product('품절', [['가', 0, 0], ['나', 0, 0]]);
        foreach ([$client, null] as $reader) {
            $page = $this->open("/shop/product/$id", $reader);
            $this->assertSame([200, [], []], [$page->status, self::values($page, '//main//form'), self::values($page, '//*[@class="web-cart-login"]')]);
        }
    }

    /** 표가 없는 프로젝트: 장바구니만 없고 다른 화면은 그대로다 */
    public function testWithoutTables(): void
    {
        [$client] = $this->member();
        [$leaver] = $this->member();
        [$id, $variantId] = self::product('표 없음');
        $check = function (array $tables, int $productStatus) use ($client, $id, $variantId): void {
            foreach ($tables as $table) TestDb::exec("RENAME TABLE $table TO {$table}_off");
            try {
                @unlink(APPPATH.'cache/sitemap_xml');
                foreach ([$client, null] as $reader) {
                    $this->assertSame(404, $this->open('/cart', $reader)->status);
                    $page = $this->open("/shop/product/$id", $reader);
                    $this->assertSame($productStatus, $page->status);
                    foreach (['memberCart', 'cart.js', 'web-cart-login'] as $word) $this->assertStringNotContainsString($word, $page->body);
                    foreach (['/home', '/sitemap.xml'] as $path) $this->assertSame(200, $this->open($path, $reader)->status, $path);
                }
                foreach (['add', 'edit/1', 'remove/1'] as $path) $this->assertSame(404, $this->post($client, $path, ['variant_id' => $variantId, 'quantity' => 1])->status, $path);
            } finally {
                foreach ($tables as $table) TestDb::exec("RENAME TABLE {$table}_off TO $table");
                @unlink(APPPATH.'cache/sitemap_xml');
            }
        };
        $check(['tbl_product', 'tbl_product_variant', 'tbl_product_image'], 404);
        // 상품 표를 만들다 멈춘 DB: 오류 화면 대신 닫혀 있다
        foreach (['tbl_product_variant', 'tbl_product_image'] as $table) $check([$table], 404);
        $check(['tbl_cart_item'], 200);
        $check(self::TABLES, 404);

        TestDb::exec('RENAME TABLE tbl_cart_item TO tbl_cart_item_off');
        try {
            $this->assertSame(200, $leaver->request('POST', '/api/auth/withdraw', ['current_password' => self::PASSWORD], self::ENV)->status);
        } finally {
            TestDb::exec('RENAME TABLE tbl_cart_item_off TO tbl_cart_item');
        }
        $this->assertStringNotContainsString('/cart<', $this->open('/sitemap.xml')->body);
    }

    /** 관리자가 상품과 옵션을 지워도 장바구니가 막지 않고, 장바구니도 열린다 */
    public function testAdminDeletesProduct(): void
    {
        [$client] = $this->member();
        [$id, $variantId] = self::product('지울 상품');
        $this->add($client, $variantId);
        $this->assertLessThan(300, $this->systemAdmin()->request('DELETE', "/admin/api/products/$id")->status);
        $this->assertSame('Y', TestDb::value("SELECT del_yn FROM tbl_product WHERE product_id = $id"));
        $this->assertStringStartsWith('판매하지 않는 상품', $this->cart($client)[0][0]);
    }

    /** 두 번 실행해도 되고 새 DB 와 같은 표가 된다 */
    public function testMigration(): void
    {
        $create = function (): string { return preg_replace('/ AUTO_INCREMENT=\d+/', '', TestDb::row('SHOW CREATE TABLE tbl_cart_item')['Create Table']); };
        $run = function (): void {
            TestDb::conn()->multi_query(file_get_contents(FCPATH.'docs/migrations/2026-12-25-cart-item.sql'));
            do { if ($result = TestDb::conn()->store_result()) $result->free(); } while (TestDb::conn()->more_results() && TestDb::conn()->next_result());
            $this->assertSame('', TestDb::conn()->error);
        };
        $expected = $create();
        TestDb::exec('INSERT INTO tbl_cart_item (user_id, variant_id, quantity) VALUES (1, 1, 1)');
        $run();
        $this->assertSame('1', (string)TestDb::value('SELECT COUNT(*) FROM tbl_cart_item WHERE user_id = 1'), '다시 실행해도 자료가 남는다');
        TestDb::exec('DROP TABLE tbl_cart_item');
        $run();
        $this->assertSame($expected, $create());
    }
}
