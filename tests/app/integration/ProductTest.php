<?php
/**
 * 관리자 상품 (빌더-237, docs/builder/v5-web-pages.md 의 W17): 옵션·가격·재고 규칙, 주문이 줄인 재고를 덮지 않기, 되돌리기, 권한
 */
class ProductTest extends ApiTestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
    private const API = '/admin/api/products';
    /** W20 이 쓸 차감 (v5-web-pages.md 의 W17). ? 자리는 순서대로 수량·옵션·수량 */
    private const TAKE = "UPDATE tbl_product_variant SET stock_qty = IF(stock_yn = 'Y', stock_qty - %d, stock_qty) WHERE variant_id = %d AND del_yn = 'N' AND (stock_yn = 'N' OR stock_qty >= %d)";

    public static function tearDownAfterClass(): void
    {
        $files = 'SELECT thumbnail FROM tbl_product WHERE thumbnail IS NOT NULL UNION SELECT file_id FROM tbl_product_image';
        foreach (TestDb::conn()->query("SELECT file_id, full_path FROM tbl_file WHERE file_id IN ($files)")->fetch_all() as [$id, $path]) {
            @unlink(FCPATH.$path);
            TestDb::exec("DELETE FROM tbl_file WHERE file_id = $id");
        }
        foreach (['tbl_product_image', 'tbl_product_variant', 'tbl_product'] as $table) TestDb::exec("DELETE FROM $table");
        parent::tearDownAfterClass();
    }

    private function send(string $path, array $data, array $files = [], string $method = 'POST'): ApiResponse
    {
        return $this->systemAdmin()->request($method, self::API.$path, $data, [], [], $files);
    }

    /** 상품을 만들고 번호를 돌려준다 */
    private function add(array $data = [], array $files = []): int
    {
        $response = $this->send('', $data + ['product_name' => '상품', 'price' => '10000'], $files);
        $this->assertSame(201, $response->status, $response->body);
        return (int)$response->json['data'][0]['product_id'];
    }

    /** 폼처럼 필수 칸을 늘 함께 보낸다 */
    private function save(int $id, array $data, array $files = []): ApiResponse
    {
        return $this->send("/$id", $data + TestDb::row("SELECT product_id, product_name, price FROM tbl_product WHERE product_id = $id"), $files);
    }

    private static function variants(int $productId, bool $withDeleted = false): array
    {
        return TestDb::conn()->query("SELECT * FROM tbl_product_variant WHERE product_id = $productId".($withDeleted ? '' : " AND del_yn = 'N'").' ORDER BY variant_id')->fetch_all(MYSQLI_ASSOC);
    }

    private static function images(int $productId): array
    {
        return TestDb::conn()->query("SELECT i.*, f.full_path FROM tbl_product_image i JOIN tbl_file f ON f.file_id = i.file_id WHERE product_id = $productId ORDER BY i.sort_order")->fetch_all(MYSQLI_ASSOC);
    }

    private static function countRows(string $table): int
    {
        return (int)TestDb::value("SELECT COUNT(*) FROM $table");
    }

    private static function savedFiles(): array
    {
        return glob(FCPATH.'public/uploads/products/*/*') ?: [];
    }

    private static function png(string $field = 'images[0][image]', string $name = 'a.png'): array
    {
        return [$field, $name, base64_decode(self::PNG)];
    }

    private function assertDenied(ApiResponse $response, string $param, int $status = 422): void
    {
        $this->assertSame($status, $response->status, $response->body);
        $this->assertContains($param, array_column($response->json['errors'], 'param'), $response->body);
    }

    public function testProductWithoutOptions(): void
    {
        $id = $this->add(['content' => '<p>설명</p><script>alert(1)</script>', 'memo' => "한 줄\n두 줄"]);
        $row = TestDb::row("SELECT * FROM tbl_product WHERE product_id = $id");
        // 정하지 않으면 방문자에게 보이지 않는 상태, 비운 분류·원가는 0 이 아니라 없음
        $this->assertSame(['ready', null, null, 'N'], [$row['sale_status'], $row['category_id'], $row['cost_price'], $row['del_yn']]);
        $this->assertStringNotContainsString('script', $row['content']);

        $variants = self::variants($id);
        $this->assertCount(1, $variants);
        $this->assertSame(['', null, '0', 'Y', '0'], [$variants[0]['option_name'], $variants[0]['sku'], $variants[0]['price_add'], $variants[0]['stock_yn'], $variants[0]['stock_qty']]);

        $list = $this->systemAdmin()->request('GET', self::API)->json['data'];
        $this->assertSame('품절', array_column($list, 'stock', 'product_id')[$id]);
    }

    public function testOptionsAreReadBackInOrder(): void
    {
        $id = $this->add(['variants' => [
            ['option_name' => ' 빨강 /  L ', 'sku' => self::uniqueId('R'), 'price_add' => '-500', 'stock_qty' => '3', 'sort_order' => '2'],
            ['option_name' => '파랑 / M', 'sku' => '', 'price_add' => '', 'stock_qty' => '', 'stock_yn' => 'N', 'sort_order' => '1'],
        ]]);
        $data = $this->systemAdmin()->request('GET', self::API."/$id?_mode=form")->json['data'][0];
        $this->assertSame(['파랑 / M', '빨강 / L'], array_column($data['variants'], 'option_name'));
        $this->assertEquals([0, 3], array_column($data['variants'], 'stock_read'));
        $this->assertEquals([0, -500], array_column($data['variants'], 'price_add'));
        $list = $this->systemAdmin()->request('GET', self::API)->json['data'];
        $this->assertSame('무제한', array_column($list, 'stock', 'product_id')[$id]);
    }

    /** @dataProvider wrongValues */
    public function testWrongValues(string $param, array $data): void
    {
        $before = [self::countRows('tbl_product'), self::countRows('tbl_product_variant')];
        $this->assertDenied($this->send('', $data + ['product_name' => '상품', 'price' => '10000']), $param);
        $this->assertSame($before, [self::countRows('tbl_product'), self::countRows('tbl_product_variant')]);
    }

    public function wrongValues(): array
    {
        $row = function (array ...$rows): array { return ['variants' => $rows]; };
        return [
            '0원' => ['price', ['price' => '0']],
            '음수' => ['price', ['price' => '-1']],
            '소수' => ['price', ['price' => '10.5']],
            '지수' => ['price', ['price' => '1e3']],
            '너무 큼' => ['price', ['price' => '1000000000']],
            '원가' => ['cost_price', ['cost_price' => '-1']],
            '없는 분류' => ['category_id', ['category_id' => '99999999']],
            '합계 0원' => ['variants[0][price_add]', $row(['price_add' => '-10000'])],
            '차이가 소수' => ['variants[0][price_add]', $row(['price_add' => '0.5'])],
            '재고 음수' => ['variants[0][stock_qty]', $row(['stock_qty' => '-1'])],
            '재고 소수' => ['variants[0][stock_qty]', $row(['stock_qty' => '1.5'])],
            '재고 관리' => ['variants[0][stock_yn]', $row(['stock_yn' => 'X'])],
            '코드 글자' => ['variants[0][sku]', $row(['sku' => '빨강'])],
            '이름 없음' => ['variants[1][option_name]', $row(['option_name' => 'A'], ['option_name' => ' '])],
            '이름 중복' => ['variants[1][option_name]', $row(['option_name' => 'Red'], ['option_name' => 'red '])],
            '코드 중복' => ['variants[1][sku]', $row(['option_name' => 'A', 'sku' => 'same'], ['option_name' => 'B', 'sku' => 'SAME'])],
            '남의 옵션' => ['variants[0][variant_id]', $row(['variant_id' => '1'])],
            '옵션이 글자' => ['variants', ['variants' => 'x']],
            '너무 많은 옵션' => ['variants', $row(...array_map(function ($i) { return ['option_name' => "o$i"]; }, range(1, 101)))],
        ];
    }

    public function testSkuOfDeletedRowsStaysUsed(): void
    {
        [$first, $second] = [self::uniqueId('S'), self::uniqueId('S')];
        $id = $this->add(['variants' => [['option_name' => 'A', 'sku' => $first], ['option_name' => 'B', 'sku' => $second]]]);
        [$a, $b] = array_column(self::variants($id), 'variant_id');

        // 두 옵션의 코드를 맞바꾼다
        $this->assertSame(200, $this->save($id, ['variants' => [['variant_id' => $a, 'sku' => $second], ['variant_id' => $b, 'sku' => $first]]])->status);
        $this->assertSame([$second, $first], array_column(self::variants($id), 'sku'));

        $this->assertSame(200, $this->send("/deleteRepeater/$id", ['variant_id' => $b], [], 'PATCH')->status);
        $this->assertDenied($this->save($id, ['variants' => [['option_name' => 'C', 'sku' => strtolower($first)]]]), 'variants[0][sku]');

        $this->assertSame(200, $this->send("/$id", [], [], 'DELETE')->status);
        $this->assertDenied($this->send('', ['product_name' => 'x', 'price' => '1', 'variants' => [['sku' => $second]]]), 'variants[0][sku]');
        // 상품을 지워도 주문이 가리킬 행은 남는다
        $this->assertSame('Y', TestDb::value("SELECT del_yn FROM tbl_product WHERE product_id = $id"));
        $this->assertCount(2, self::variants($id, true));
    }

    public function testStockTakenByAnOrderIsNotOverwritten(): void
    {
        $id = $this->add(['variants' => [['stock_qty' => '5']]]);
        $variant = self::variants($id)[0]['variant_id'];
        $row = ['variant_id' => $variant, 'stock_read' => '5', 'stock_qty' => '5', 'option_name' => '', 'price_add' => '0'];
        // 폼을 연 사이에 두 개가 팔렸다
        TestDb::exec(sprintf(self::TAKE, 2, $variant, 2));
        $this->assertSame(1, TestDb::conn()->affected_rows);

        // 재고 칸을 만지지 않은 저장은 되고, 재고는 팔린 대로 남는다
        $this->assertSame(200, $this->save($id, ['product_name' => '새 이름', 'variants' => [$row]])->status);
        $this->assertSame('3', self::variants($id)[0]['stock_qty']);

        // 재고를 고친 저장은 거부하고 아무것도 바꾸지 않는다
        $response = $this->save($id, ['product_name' => '안 됨', 'variants' => [['stock_qty' => '10'] + $row]]);
        $this->assertDenied($response, 'variants[0][stock_qty]', 409);
        $this->assertStringContainsString('3개', $response->json['msg']);
        $this->assertDenied($this->save($id, ['variants' => [['variant_id' => $variant, 'stock_qty' => '10']]]), 'variants[0][stock_qty]');
        $this->assertSame(['3', '새 이름'], [self::variants($id)[0]['stock_qty'], TestDb::value("SELECT product_name FROM tbl_product WHERE product_id = $id")]);

        $this->assertSame(200, $this->save($id, ['variants' => [['stock_read' => '3', 'stock_qty' => '10'] + $row]])->status);
        $this->assertSame('10', self::variants($id)[0]['stock_qty']);
    }

    /** 주문이 아직 끝나지 않은 순간의 저장은 기다렸다가 줄어든 재고로 판정한다 */
    public function testSaveWaitsForTheOrder(): void
    {
        $id = $this->add(['variants' => [['stock_qty' => '5']]]);
        $variant = self::variants($id)[0]['variant_id'];
        $body = http_build_query(['product_id' => $id, 'product_name' => '상품', 'price' => '10000', 'variants' => [['variant_id' => $variant, 'stock_read' => '5', 'stock_qty' => '10']]]);
        $client = $this->systemAdmin();
        $cookies = implode('; ', array_map(function ($name, $value) { return "$name=$value"; }, array_keys($client->cookies), $client->cookies));

        TestDb::exec('START TRANSACTION');
        TestDb::exec(sprintf(self::TAKE, 1, $variant, 1));
        $socket = stream_socket_client('tcp://'.substr(ApiClient::base(), 7), $code, $message, 5);
        fwrite($socket, 'POST '.self::API."/$id HTTP/1.0\r\nHost: 127.0.0.1\r\nX-Requested-With: XMLHttpRequest\r\nAuthorization: {$client->token}\r\nCookie: $cookies"
            ."\r\nContent-Type: application/x-www-form-urlencoded\r\nContent-Length: ".strlen($body)."\r\n\r\n$body");
        $wait = [$socket];
        $none = null;
        $this->assertSame(0, stream_select($wait, $none, $none, 1), 'did not wait');
        TestDb::exec('COMMIT');
        stream_set_timeout($socket, 30);
        $this->assertMatchesRegularExpression('#^HTTP/\S+ 409#', stream_get_contents($socket));
        fclose($socket);
        $this->assertSame('4', self::variants($id)[0]['stock_qty']);
    }

    public function testStockCannotGoBelowZero(): void
    {
        $id = $this->add(['variants' => [['option_name' => 'A', 'stock_qty' => '2'], ['option_name' => 'B', 'stock_yn' => 'N']]]);
        [$counted, $unlimited] = array_column(self::variants($id), 'variant_id');
        foreach ([[$counted, 2, 1], [$counted, 1, 0], [$unlimited, 500, 0]] as [$variant, $qty, $changed]) {
            TestDb::exec(sprintf(self::TAKE, $qty, $variant, $qty));
            // 무제한은 행이 바뀌지 않아 0 이다. 주문 가능 여부는 찾은 행 수로 본다
            $this->assertSame($changed, TestDb::conn()->affected_rows);
        }
        $this->assertSame(['0', '0'], array_column(self::variants($id), 'stock_qty'));

        // 조건을 빠뜨려도 DB 가 막는다
        $this->expectException(Throwable::class);
        TestDb::exec("UPDATE tbl_product_variant SET stock_qty = stock_qty - 1 WHERE variant_id = $counted");
    }

    public function testRowsNotSentAreKept(): void
    {
        $id = $this->add(['category_id' => '', 'cost_price' => '100', 'variants' => [['option_name' => 'A', 'stock_qty' => '1'], ['option_name' => 'B']]]);
        $before = self::variants($id);
        $this->assertSame(200, $this->save($id, ['price' => '20000', 'cost_price' => ''])->status);
        $this->assertSame($before, self::variants($id));
        $this->assertNull(TestDb::value("SELECT cost_price FROM tbl_product WHERE product_id = $id"));

        // 기본 가격만 내려도 옵션 합계가 0원 아래로 가면 거부
        $this->assertSame(200, $this->save($id, ['variants' => [['variant_id' => $before[0]['variant_id'], 'price_add' => '-15000']]])->status);
        $this->assertDenied($this->save($id, ['price' => '15000']), 'price');
    }

    public function testDeleteRepeater(): void
    {
        $id = $this->add(['variants' => [['option_name' => 'A'], ['option_name' => 'B']]], [self::png()]);
        $other = $this->add();
        [$a, $b] = array_column(self::variants($id), 'variant_id');
        $delete = function (int $productId, array $row): int { return $this->send("/deleteRepeater/$productId", $row, [], 'PATCH')->status; };

        $this->assertSame(404, $delete($other, ['variant_id' => $a]));
        $this->assertSame(404, $delete($other, ['file_id' => self::images($id)[0]['file_id']]));
        $this->assertSame(200, $delete($id, ['variant_id' => $a]));
        $this->assertSame(409, $delete($id, ['variant_id' => $b]), '마지막 옵션');
        $this->assertSame(['Y', 'N'], array_column(self::variants($id, true), 'del_yn'));

        $image = self::images($id)[0];
        $this->assertFileExists(FCPATH.$image['full_path']);
        $this->assertSame(200, $delete($id, ['file_id' => $image['file_id']]));
        $this->assertSame([], self::images($id));
        $this->assertFileDoesNotExist(FCPATH.$image['full_path']);
        // 지운 옵션을 폼이 다시 보내도 되살아나지 않는다
        $this->assertDenied($this->save($id, ['variants' => [['variant_id' => $a, 'option_name' => 'A']]]), 'variants[0][variant_id]');
    }

    public function testImages(): void
    {
        $id = $this->add(['images' => [['alt_text' => '앞'], ['alt_text' => '']]], [self::png(), self::png('thumbnail', 't.png')]);
        $images = self::images($id);
        $this->assertSame(['앞'], array_column($images, 'alt_text'));
        $this->assertNotNull(TestDb::value("SELECT thumbnail FROM tbl_product WHERE product_id = $id"));

        // 있던 줄에 새 파일을 고르면 바뀌고 옛 파일은 지워진다
        $this->assertSame(200, $this->save($id, ['images' => [['file_id' => $images[0]['file_id'], 'alt_text' => '뒤']]], [self::png('images[0][image]', 'b.png')])->status);
        $new = self::images($id);
        $this->assertSame(['뒤'], array_column($new, 'alt_text'));
        $this->assertNotSame($images[0]['file_id'], $new[0]['file_id']);
        $this->assertFileDoesNotExist(FCPATH.$images[0]['full_path']);
        $this->assertFileExists(FCPATH.$new[0]['full_path']);

        $this->assertDenied($this->save($id, ['images' => [['alt_text' => '파일 없음']]]), 'images[0][image]');
        // 남의 파일 번호로 다른 자료의 파일을 붙이지 못한다
        $this->assertDenied($this->save($this->add(), ['images' => [['file_id' => $new[0]['file_id']]]]), 'images[0][file_id]');
    }

    public function testNothingRemainsWhenTheLastImageFails(): void
    {
        $id = $this->add(['variants' => [['stock_qty' => '1']]], [self::png()]);
        $tables = ['tbl_product', 'tbl_product_variant', 'tbl_product_image', 'tbl_file'];
        $before = [array_map([self::class, 'countRows'], $tables), self::savedFiles(), self::variants($id), self::images($id)];
        $bad = ['images[1][image]', 'x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'];

        $this->assertDenied($this->send('', ['product_name' => '실패', 'price' => '1', 'variants' => [['sku' => self::uniqueId('F')]]], [self::png('thumbnail'), self::png(), $bad]), 'images[1][image]');
        $this->assertDenied($this->save($id, [
            'product_name' => '실패',
            'variants' => [['variant_id' => $before[2][0]['variant_id'], 'stock_read' => '1', 'stock_qty' => '9']],
            'images' => [['file_id' => $before[3][0]['file_id']]],
        ], [self::png(), $bad]), 'images[1][image]');

        $this->assertSame($before, [array_map([self::class, 'countRows'], $tables), self::savedFiles(), self::variants($id), self::images($id)]);
        $this->assertSame('상품', TestDb::value("SELECT product_name FROM tbl_product WHERE product_id = $id"));
    }

    public function testMenuAuthAndClosedDoors(): void
    {
        $id = $this->add(['sale_status' => 'sale']);
        self::grant('USR002', 'products', '010000');
        [$login] = self::makeUser('USR002');
        $client = $this->login($login);
        $this->assertSame(200, $client->request('GET', self::API)->status);
        $this->assertSame(403, $client->request('POST', self::API, ['product_name' => 'x', 'price' => '1'])->status);
        $this->assertSame(403, $client->request('PATCH', self::API."/deleteRepeater/$id", ['variant_id' => self::variants($id)[0]['variant_id']])->status);
        TestDb::exec('DELETE FROM tbl_menu_auth WHERE menu_id = '.self::menuId('products')." AND grade_cd = 'USR002'");
        $this->assertSame(403, $client->request('GET', self::API)->status);

        // 규칙을 지나지 않는 입구와 사용자 페이지 쪽 API 는 닫혀 있다
        foreach (["/duplicate/$id", '/uploadExcel', '/validateExcel'] as $path) $this->assertSame(404, $this->send($path, ['x' => '1'])->status, $path);
        $this->assertSame(404, $this->send('/deleteExcelFile', ['x' => '1'], [], 'PATCH')->status);
        foreach (['/api/products', "/api/products/$id"] as $path) $this->assertNotSame(200, (new ApiClient())->request('GET', $path)->status, $path);
    }

    public function testScreens(): void
    {
        $id = $this->add();
        foreach (['', '/add', "/edit/$id"] as $path) {
            $response = $this->systemAdmin()->request('GET', "/admin/products$path", [], [], ['X-Requested-With: none']);
            $this->assertContains($response->status, [200, 302], $path);
            if ($path) $this->assertStringContainsString('name="variants[0][stock_read]"', $response->body);
        }
    }

    /** 만든 표가 schema.sql 과 같고, 다시 실행해도 되고, 표가 없는 프로젝트의 다른 화면은 그대로 돈다 */
    public function testMigration(): void
    {
        $tables = ['tbl_product', 'tbl_product_variant', 'tbl_product_image'];
        $create = function () use ($tables): array {
            return array_map(function ($table) { return preg_replace('/ AUTO_INCREMENT=\d+/', '', TestDb::row("SHOW CREATE TABLE $table")['Create Table']); }, $tables);
        };
        $run = function (): void {
            TestDb::conn()->multi_query(file_get_contents(FCPATH.'docs/migrations/2026-12-25-product-tables.sql'));
            do { if ($result = TestDb::conn()->store_result()) $result->free(); } while (TestDb::conn()->more_results() && TestDb::conn()->next_result());
            $this->assertSame('', TestDb::conn()->error);
        };
        $id = $this->add();
        $expected = $create();
        $run();
        $this->assertCount(1, self::variants($id), '다시 실행해도 자료가 남는다');

        self::tearDownAfterClass();
        foreach ($tables as $table) TestDb::exec("DROP TABLE $table");
        try {
            foreach (['/admin/api/categories', '/admin/api/articles'] as $path) $this->assertSame(200, $this->systemAdmin()->request('GET', $path)->status, $path);
            $this->assertSame(200, $this->systemAdmin()->request('GET', '/admin/categories', [], [], ['X-Requested-With: none'])->status);
        } finally {
            $run();
        }
        $this->assertSame($expected, $create());
    }
}
