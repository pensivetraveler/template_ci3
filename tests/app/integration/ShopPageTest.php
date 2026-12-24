<?php
require_once __DIR__.'/../support/DemoResource.php';

/**
 * 사용자 페이지 상품 (빌더-240, docs/builder/components.md 7-20): 판매 중인 상품만 목록·분류·상세·블록 요청·사이트맵에 똑같이 나오고,
 * 원가·메모·재고 수량·SKU·만든 사람은 어디에도 나가지 않는다
 */
class ShopPageTest extends ApiTestCase
{
    use DemoResource;

    private const ENV = ['APP_URL' => 'https://site.example.test'];
    private const X = '"></h1></script><script>alert(1)</script>';
    /** 응답 어디에도 없어야 하는 값 */
    private const SECRETS = ['7654321', '메모비밀', '8765432', 'SKU-SECRET', '3456789', '준비상품', '중지상품', '지운상품', '숨은분류', '빈분류', '준비분류', '지운옵션', 'w18private', 'A PHP Error', '<script>alert'];
    private const TABLES = ['tbl_product_image', 'tbl_product_variant', 'tbl_product'];

    /** @var array [이름 => 번호] */
    private static array $ids = [];
    private static array $categories = [];
    private static array $files = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        foreach (self::TABLES as $table) TestDb::exec("DELETE FROM $table");
        foreach (['top' => ['상의 <b>', 'Y', 2], 'bottom' => ['하의', 'Y', 1], 'unused' => ['숨은분류', 'N', 3], 'empty' => ['빈분류', 'Y', 4], 'ready' => ['준비분류', 'Y', 5]] as $name => [$title, $use, $order]) {
            TestDb::exec("INSERT INTO tbl_category (category_name, use_yn, category_srt) VALUES ('$title', '$use', $order)");
            self::$categories[$name] = (int)TestDb::conn()->insert_id;
        }
        foreach (['main' => 'public/uploads/w18/main.png', 'second' => 'public/uploads/w18/second.png', 'third' => 'public/uploads/w18/third.png', 'private' => 'application/uploads/w18private/x.png'] as $name => $link) {
            TestDb::exec("INSERT INTO tbl_file (file_name, file_type, file_link, file_path, full_path, raw_name, orig_name, client_name, file_ext, file_size, created_id) VALUES ('x', 'image/png', '$link', 'x', 'x', 'x', 'x', 'x', '.png', 1, 1)");
            self::$files[$name] = (int)TestDb::conn()->insert_id;
        }

        $html = '<h2>소재</h2><p onclick="alert(1)">면 &amp; 마</p><script>alert(1)</script><p><b>세</b>탁</p>';
        // 이름 => [상품명, 분류, 상태, 삭제, 이미지, 대체 글, [[옵션, 차이, 재고 관리, 수량, 순서], …]]
        foreach ([
            'shirt' => ['셔츠', 'top', 'sale', 'N', 'main', '앞면 "', [['검정', 2000, 'N', 0, 3], ['파랑', -1000, 'Y', 0, 1], ['흰색 <i>', 0, 'Y', 8765432, 2]]],
            'single' => ['모자', 'bottom', 'sale', 'N', null, null, [['', 500, 'Y', 8765432, 1]]],
            'soldout' => ['품절양말', 'bottom', 'sale', 'N', 'private', null, [['하나', 0, 'Y', 0, 1], ['둘', 100, 'Y', 0, 2]]],
            'evil' => [self::X, 'unused', 'sale', 'N', 'second', self::X, [['', 0, 'Y', 1, 1]]],
            'nocategory' => ['분류없음', null, 'sale', 'N', null, null, [['', 0, 'Y', 1, 1]]],
            'ready' => ['준비상품', 'ready', 'ready', 'N', null, null, [['', 0, 'Y', 1, 1]]],
            'stop' => ['중지상품', 'top', 'stop', 'N', null, null, [['', 0, 'Y', 1, 1]]],
            'deleted' => ['지운상품', 'top', 'sale', 'Y', null, null, [['', 0, 'Y', 1, 1]]],
        ] as $name => [$title, $category, $status, $deleted, $file, $alt, $variants]) {
            TestDb::exec("INSERT INTO tbl_product (product_name, category_id, content, price, cost_price, memo, thumbnail, thumbnail_alt, sale_status, del_yn, created_id) VALUES ('".TestDb::esc($title)."', ".(self::$categories[$category] ?? 'NULL').", '".TestDb::esc($html)."', 10000, 7654321, '메모비밀', ".(self::$files[$file] ?? 'NULL').', '.($alt === null ? 'NULL' : "'".TestDb::esc($alt)."'").", '$status', '$deleted', 3456789)");
            $id = self::$ids[$name] = (int)TestDb::conn()->insert_id;
            foreach ($variants as $i => [$option, $add, $counted, $stock, $order]) {
                TestDb::exec("INSERT INTO tbl_product_variant (product_id, option_name, sku, price_add, stock_yn, stock_qty, sort_order, created_id) VALUES ($id, '$option', 'SKU-SECRET-$id-$i', $add, '$counted', $stock, $order, 3456789)");
            }
        }
        // 가장 싼 지운 옵션은 가격에도 표에도 나오지 않는다
        TestDb::exec('INSERT INTO tbl_product_variant (product_id, option_name, price_add, stock_qty, del_yn, created_id) VALUES ('.self::$ids['shirt'].", '지운옵션', -9000, 5, 'Y', 1)");
        foreach ([['third', "''", 2], ['second', "'뒷면'", 1], ['private', "'x'", 3]] as [$file, $alt, $order]) {
            TestDb::exec('INSERT INTO tbl_product_image (product_id, file_id, alt_text, sort_order) VALUES ('.self::$ids['shirt'].', '.self::$files[$file].", $alt, $order)");
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::removeDemo();
        foreach (self::TABLES as $table) TestDb::exec("DELETE FROM $table");
        TestDb::exec('DELETE FROM tbl_category WHERE category_id IN ('.implode(',', self::$categories).')');
        TestDb::exec('DELETE FROM tbl_file WHERE file_id IN ('.implode(',', self::$files).')');
        @unlink(APPPATH.'cache/sitemap_xml');
        parent::tearDownAfterClass();
    }

    private function open(string $path, int $status = 200, array $env = self::ENV): ApiResponse
    {
        $page = (new ApiClient())->request('GET', $path, [], $env, ['X-Requested-With: none']);
        $this->assertSame($status, $page->status, $path.substr($page->body, 0, 500));
        $this->assertNoSecrets($page, $path);
        return $page;
    }

    private function assertNoSecrets(ApiResponse $page, string $path): void
    {
        $all = implode("\n", $page->headers).$page->body.json_encode($page->json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        foreach (self::SECRETS as $word) $this->assertStringNotContainsString($word, $all, "$path $word");
    }

    /** 운영의 출력 훅은 줄바꿈을 빈칸으로 바꾼다 → 빈칸을 하나로 */
    private static function values(ApiResponse $page, string $query): array
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$page->body);
        $values = [];
        foreach ((new DOMXPath($dom))->query($query) as $node) $values[] = preg_replace(['~^https?://127[^/]+~', '/\s+/'], ['', ' '], trim($node->nodeValue));
        return $values;
    }

    private static function product(string $name): string
    {
        return '/shop/product/'.self::$ids[$name];
    }

    private static function category(string $name): string
    {
        return '/shop/category/'.self::$categories[$name];
    }

    public function testList(): void
    {
        $page = $this->open('/shop');
        $this->assertSame(['상품'], self::values($page, '//h1'));
        $this->assertSame(['분류없음', self::X, '품절양말', '모자', '셔츠'], self::values($page, '//li//h2'));
        $this->assertSame(array_map([self::class, 'product'], ['nocategory', 'evil', 'soldout', 'single', 'shirt']), self::values($page, '//h2/a/@href'));
        // 품절인 9,000원 옵션으로 "부터"를 만들지 않는다. 모두 품절이면 전체에서 고른다
        $this->assertSame(['10,000원', '10,000원', '10,000원부터 품절', '10,500원', '10,000원부터'], self::values($page, '//li//p'));
        // 비공개 폴더의 파일은 이미지가 없는 것과 같다
        $this->assertSame(['/public/uploads/w18/second.png', '/public/uploads/w18/main.png'], self::values($page, '//main//img/@src'));
        $this->assertSame([self::X, '앞면 "'], self::values($page, '//main//img/@alt'));
        $this->assertCount(3, self::values($page, '//*[@class="builder-no-image"]'));
        // 첫 줄의 이미지는 바로, 나머지는 보일 때 받는다
        $this->assertSame(['/public/uploads/w18/main.png'], self::values($page, '//main//img[@loading="lazy"]/@src'));

        // 판매 중인 상품이 있는 분류만, 관리자가 정한 순서로
        $this->assertSame(['전체', '하의', '상의 <b>'], self::values($page, '//nav//ul[@class="web-shop-categories"]//a'));
        $this->assertSame(['전체'], self::values($page, '//ul[@class="web-shop-categories"]//a[@aria-current="page"]'));
        $this->assertSame([], self::values($page, '//header//a[contains(@href, "/shop")]'), '메뉴에 저절로 넣지 않는다');
        $this->assertSame([], self::values($page, '//input'), '검색칸은 없다');
        $this->assertSame(['https://site.example.test/shop'], self::values($page, '//link[@rel="canonical"]/@href'));
        $this->open('/shop?page=2', 404);
    }

    public function testCategory(): void
    {
        $page = $this->open(self::category('bottom'));
        $this->assertSame(['하의'], self::values($page, '//h1'));
        $this->assertSame(['품절양말', '모자'], self::values($page, '//li//h2'));
        $this->assertSame(['하의'], self::values($page, '//ul[@class="web-shop-categories"]//a[@aria-current="page"]'));
        $this->assertSame(['https://site.example.test'.self::category('bottom')], self::values($page, '//link[@rel="canonical"]/@href'));
        $this->assertStringContainsString('<title>하의', $page->body);

        // 쓰지 않는·상품이 없는·판매 중인 상품이 없는·없는·이상한 분류는 모두 같은 404
        foreach ([self::category('unused'), self::category('empty'), self::category('ready'), '/shop/category', '/shop/category/99999999', '/shop/category/0', '/shop/category/-1', '/shop/category/x', self::category('bottom').'x'] as $path) $this->open($path, 404);
        foreach (['s8c4r2m', 's3t9w5e'] as $block) {
            $this->assertSame(404, (new ApiClient())->request('GET', "/shop/fragment/category/$block?key=".self::$categories['empty'])->status);
        }

        // 마지막 상품을 멈추면 분류도 닫힌다
        TestDb::exec("UPDATE tbl_product SET sale_status = 'stop' WHERE product_id = ".self::$ids['shirt']);
        try {
            $this->open(self::category('top'), 404);
            $this->assertStringNotContainsString('상의', $this->open('/shop')->body);
        } finally {
            TestDb::exec("UPDATE tbl_product SET sale_status = 'sale' WHERE product_id = ".self::$ids['shirt']);
        }
    }

    public function testPages(): void
    {
        TestDb::exec('INSERT INTO tbl_product (product_name, category_id, price, sale_status, created_id) SELECT \'많음\', '.self::$categories['bottom'].", 5000, 'sale', 1 FROM seq_1_to_24");
        try {
            $page = $this->open('/shop?page=3&category_id=1&sort=price&search=x');
            $this->assertCount(5, self::values($page, '//li//h2'));
            $this->assertSame('/shop?page=2', self::values($page, '//a[@rel="prev"]/@href')[0]);
            $this->assertSame(['https://site.example.test/shop?page=3'], self::values($page, '//link[@rel="canonical"]/@href'));
            $page = $this->open(self::category('bottom').'?page=2');
            $this->assertSame(self::category('bottom').'?page=3', self::values($page, '//a[@rel="next"]/@href')[0]);
            // 옵션 줄이 없는 상품은 살 수 없다
            $this->assertSame(['품절'], array_unique(self::values($page, '//li//p')));
        } finally {
            TestDb::exec("DELETE FROM tbl_product WHERE product_name = '많음'");
        }
    }

    public function testProduct(): void
    {
        $page = $this->open(self::product('shirt'));
        $this->assertSame(['셔츠'], self::values($page, '//h1'));
        $this->assertSame(['10,000원부터'], self::values($page, '//p[@class="web-shop-price"]'));
        $this->assertSame(['파랑 9,000원 품절', '흰색 <i> 10,000원 판매 중', '검정 12,000원 판매 중'], array_map(function ($row) { return trim($row); }, self::rows($page)));
        $this->assertSame([self::category('top')], self::values($page, '//div[@class="web-shop-offer"]//a/@href'));
        $this->assertSame(['/public/uploads/w18/main.png', '/public/uploads/w18/second.png', '/public/uploads/w18/third.png'], self::values($page, '//main//img/@src'));
        $this->assertSame(['앞면 "', '뒷면', '셔츠 이미지 3'], self::values($page, '//main//img/@alt'));
        $this->assertStringNotContainsString('onclick', $page->body);
        $this->assertSame([], self::values($page, '//main//button|//main//form'));

        $this->assertStringContainsString('<title>셔츠 - ', $page->body);
        $this->assertSame(['소재 면 & 마 세탁'], self::values($page, '//meta[@name="description"]/@content'));
        $this->assertSame(['https://site.example.test/public/uploads/w18/main.png'], self::values($page, '//meta[@property="og:image"]/@content'));
        $this->assertSame(['https://site.example.test'.self::product('shirt')], self::values($page, '//link[@rel="canonical"]/@href'));

        // 옵션이 없는 상품은 표가 없다. 이미지가 없어도 자리는 있다
        $page = $this->open(self::product('single'));
        $this->assertSame([[], ['10,500원'], ['이미지 없음']], [self::rows($page), self::values($page, '//p[@class="web-shop-price"]'), self::values($page, '//*[@class="builder-no-image"]')]);
        $page = $this->open(self::product('soldout'));
        $this->assertSame([['하나 10,000원 품절', '둘 10,100원 품절'], ['10,000원부터 품절']], [self::rows($page), self::values($page, '//p[@class="web-shop-price"]')]);

        // 쓰지 않는 분류의 상품은 보이고 분류만 빠진다
        $this->assertSame([], self::values($this->open(self::product('evil')), '//div[@class="web-shop-offer"]//a'));
        $this->assertSame([], self::values($this->open(self::product('nocategory')), '//div[@class="web-shop-offer"]//a'));
    }

    private static function rows(ApiResponse $page): array
    {
        $cells = self::values($page, '//tbody/tr/th|//tbody/tr/td');
        return array_map(function ($row) { return implode(' ', $row); }, array_chunk($cells, 3));
    }

    public function testClosedProducts(): void
    {
        $id = self::$ids['shirt'];
        $bodies = [];
        foreach ([self::product('ready'), self::product('stop'), self::product('deleted'), '/shop/product/99999999', '/shop/product/0', '/shop/product/-1', "/shop/product/0$id", "/shop/product/{$id}x", '/shop/product/x', '/shop/product', '/shop/none'] as $path) {
            $bodies[] = preg_replace(['/nonce="[^"]*"/', '~/shop/[\w/-]+~'], '', $this->open($path, 404)->body);
        }
        $this->assertCount(1, array_unique($bodies), '어느 것인지 알 수 없다');
        foreach (['s6g3p8i', 's1b7o4f', 's9d5t2x'] as $block) {
            foreach (['ready', 'stop', 'deleted'] as $name) $this->assertSame(404, (new ApiClient())->request('GET', "/shop/fragment/product/$block?key=".self::$ids[$name])->status);
            $page = (new ApiClient())->request('GET', "/shop/fragment/product/$block?key=$id");
            $this->assertSame(200, $page->status, $page->body);
            $this->assertNoSecrets($page, $block);
        }
        $page = (new ApiClient())->request('GET', '/shop/fragment/index/s5n1x7c');
        $this->assertNoSecrets($page, 'fragment');
        $this->assertStringContainsString('10,500원', $page->json['html']);
    }

    public function testStructuredData(): void
    {
        $data = json_decode(self::values($this->open(self::product('shirt')), '//script[@type="application/ld+json"]')[0], true);
        $this->assertSame(['@context' => 'https://schema.org', '@type' => 'Product', 'name' => '셔츠', 'description' => '소재 면 & 마 세탁',
            'image' => array_map(function ($name) { return "https://site.example.test/public/uploads/w18/$name.png"; }, ['main', 'second', 'third']),
            'offers' => ['@type' => 'AggregateOffer', 'lowPrice' => 10000, 'highPrice' => 12000, 'offerCount' => 3, 'priceCurrency' => 'KRW', 'availability' => 'https://schema.org/InStock', 'url' => 'https://site.example.test'.self::product('shirt')]], $data);

        // 이름이 태그를 닫지 못한다
        $page = $this->open(self::product('evil'));
        $scripts = self::values($page, '//script');
        $this->assertCount(1, $scripts);
        $this->assertSame(self::X, json_decode($scripts[0], true)['name']);
        $this->assertSame('https://schema.org/OutOfStock', json_decode(self::values($this->open(self::product('soldout')), '//script')[0], true)['offers']['availability']);
        // 사이트 주소를 모르면 요청의 Host 로 만들지 않고 뺀다
        $this->assertSame([], self::values($this->open(self::product('shirt'), 200, ['APP_URL' => '']), '//script'));
    }

    public function testSitemap(): void
    {
        @unlink(APPPATH.'cache/sitemap_xml');
        preg_match_all('~<loc>https://site\.example\.test(/shop[^<]*)</loc>~', $this->open('/sitemap.xml')->body, $m);
        $expected = array_merge(['/shop', self::category('top'), self::category('bottom')], array_map([self::class, 'product'], ['shirt', 'single', 'soldout', 'evil', 'nocategory']));
        $this->assertEqualsCanonicalizing($expected, $m[1]);
        foreach ($m[1] as $path) $this->assertStringContainsString('<link rel="canonical" href="https://site.example.test'.$path.'">', $this->open($path)->body);
    }

    /** 상품 migration 을 하지 않은 프로젝트: 상품 화면만 404 이고 상품 카드를 놓은 화면과 사이트맵은 열린다 */
    /** 딸린 리소스의 has 도 지킨다: 닫힌 상품만 있는 분류는 닫히고, 서로를 가리키면 끝없이 돌지 않고 닫힌다 (빌더-240 감사) */
    public function testNestedHas(): void
    {
        $product = ['model' => 'Model_Product', 'where' => ['sale_status' => 'sale'], 'fields' => ['product_id', 'product_name']];
        $category = ['model' => 'Model_Category', 'fields' => ['category_id', 'category_name']];
        foreach ([
            'hasvariant' => ['model' => 'Model_Product_Variant', 'where' => ['option_name' => '검정'], 'fields' => ['variant_id']],
            'hasopen' => $product + ['has' => ['resource' => 'hasvariant', 'key' => 'product_id']],
            'hasclosed' => $product + ['has' => ['resource' => 'hasnothing', 'key' => 'product_id']],
            'hasloop' => $product + ['has' => ['resource' => 'looptop', 'key' => 'category_id']],
            'opentop' => $category + ['has' => ['resource' => 'hasopen', 'key' => 'category_id']],
            'closedtop' => $category + ['has' => ['resource' => 'hasclosed', 'key' => 'category_id']],
            'looptop' => $category + ['has' => ['resource' => 'hasloop', 'key' => 'category_id']],
        ] as $name => $section) self::writeDemo("config/extra/web/resources/{$name}.php", "<?php\nreturn ".var_export(['public' => $section], true).";\n");
        self::makeDemo('hasdemo', ['route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'methods' => ['index' => ['category' => 'blank', 'access' => 'public', 'widgets' => array_map(function (string $name): array {
            return ['id' => $name, 'component' => 'block.repeat', 'settings' => ['resource' => $name, 'bind' => ['title' => 'category_name']]];
        }, ['opentop', 'closedtop', 'looptop'])]]]], '', 'web');

        $page = $this->open('/hasdemo');
        foreach (['opentop' => ['상의 <b>'], 'closedtop' => [], 'looptop' => []] as $name => $titles) {
            $this->assertSame($titles, self::values($page, "//*[@data-widget='$name']//h3"), $name);
        }
    }

    public function testWithoutTables(): void
    {
        self::makeDemo('shopless', ['route' => ['category' => 'page', 'type' => 'page', 'subtype' => 'base', 'methods' => ['index' => ['category' => 'blank', 'access' => 'public', 'widgets' => [
            ['id' => 't', 'component' => 'block.text', 'settings' => ['title' => '다른 글']],
            ['id' => 'p', 'component' => 'block.repeat', 'settings' => ['resource' => 'products', 'bind' => ['title' => 'product_name']]],
            ['id' => 'c', 'component' => 'block.repeat', 'settings' => ['resource' => 'categories', 'bind' => ['title' => 'category_name']]],
        ]]]]], '', 'web');
        $this->assertSame(['분류없음'], array_slice(self::values($this->open('/shopless'), '//h3'), 0, 1));

        foreach (self::TABLES as $table) TestDb::exec("RENAME TABLE $table TO {$table}_off");
        try {
            @unlink(APPPATH.'cache/sitemap_xml');
            foreach (['/shop', self::category('top'), self::product('shirt')] as $path) $this->open($path, 404);
            $page = $this->open('/shopless');
            $this->assertStringContainsString('다른 글', $page->body);
            $this->assertStringNotContainsString('상의', $page->body);
            $sitemap = $this->open('/sitemap.xml')->body;
            $this->assertStringContainsString('/shopless</loc>', $sitemap);
            $this->assertStringNotContainsString('/shop<', $sitemap);
            exec('cd '.escapeshellarg(FCPATH).' && DB_DATABASE='.escapeshellarg(TestDb::name()).' php index.php module/cli resource_check web 2>&1', $output, $code);
            $this->assertSame(0, $code, implode("\n", $output));
            $this->assertCount(1, preg_grep("/^warning public_products_config: .*table 'product' not found/", $output), implode("\n", $output));
        } finally {
            foreach (self::TABLES as $table) TestDb::exec("RENAME TABLE {$table}_off TO $table");
            @unlink(APPPATH.'cache/sitemap_xml');
        }
    }
}
