<?php
require_once __DIR__.'/../support/ApiTestCase.php';
require_once __DIR__.'/../support/ImageFiles.php';
require_once APPPATH.'libraries/Page_image.php';

/**
 * 시각 빌더의 이미지 API /api/pageImages (빌더-224, docs/builder/v6-visual-builder.md 9장 V5). 파일 내용의 검사는 unit/PageImageTest
 */
class PageImageApiTest extends ApiTestCase
{
    use ImageFiles;

    private const ENV = ['PAGE_EDITOR' => 'file'];
    private const ABOUT = '?class=about&method=index';

    protected function setUp(): void
    {
        parent::setUp();
        self::clean();
    }

    protected function tearDown(): void
    {
        self::clean();
    }

    private static function clean(): void
    {
        foreach (self::files() as $file) unlink($file);
        TestDb::exec("DELETE FROM tbl_file WHERE file_link LIKE 'public/uploads/%'");
        TestDb::exec('DELETE FROM tbl_page_draft');
    }

    private static function files(): array
    {
        return glob(FCPATH.Page_image::DIR.'*/*') ?: [];
    }

    private function needsOpenEditor(): void
    {
        if (!self::devMode()) $this->markTestSkipped('운영에서는 닫혀 있다');
    }

    /** @param array $parts [[칸 이름, 파일 이름, 내용, 브라우저가 말한 형식]] */
    private static function post(ApiClient $client, array $parts, ?array $headers = null, string $query = self::ABOUT, array $env = self::ENV): ApiResponse
    {
        $line = '----test'.uniqid();
        $body = '';
        foreach ($parts as [$field, $name, $bytes, $type]) $body .= "--$line\r\nContent-Disposition: form-data; name=\"$field\"; filename=\"$name\"\r\nContent-Type: $type\r\n\r\n$bytes\r\n";
        $headers = $headers ?? ['Origin: '.ApiClient::base()];
        return $client->request('POST', '/api/pageImages'.$query, [], $env, array_merge($headers, ["Content-Type: multipart/form-data; boundary=$line"]), "$body--$line--\r\n");
    }

    private static function upload(ApiClient $client, string $name, string $bytes, string $type = 'image/png'): ApiResponse
    {
        return self::post($client, [['image', $name, $bytes, $type]]);
    }

    private static function images(ApiClient $client, string $more = ''): array
    {
        $response = $client->request('GET', '/api/pageImages'.self::ABOUT.$more, [], self::ENV);
        self::assertSame(200, $response->status, $response->body);
        return $response->json['data'][0];
    }

    private function assertNothingSaved(string $message = ''): void
    {
        $this->assertSame([[], '0'], [self::files(), (string)TestDb::value("SELECT COUNT(*) FROM tbl_file WHERE file_link LIKE 'public/uploads/%'")], $message);
    }

    /** 올리고, 고르고, 페이지에 넣어 로그인 없이 연다 */
    public function testUploadChooseAndShow(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $response = self::upload($admin, '우리 회사 <b>.JPG', self::jpeg(6, 'SECRET-GPS'), 'image/jpeg');
        $this->assertSame(201, $response->status, $response->body);
        $image = $response->json['data'][0];
        $this->assertSame(['url', 'name', 'width', 'height'], array_keys($image), '번호와 저장 경로는 주지 않는다');
        $this->assertSame([5, 8, '우리 회사 <b>.JPG'], [$image['width'], $image['height'], $image['name']]);
        $this->assertMatchesRegularExpression('~^/public/uploads/pageImages/\d{4}/[0-9a-f]{32}\.jpg$~D', $image['url']);

        $visitor = new ApiClient();
        $file = $visitor->request('GET', $image['url']);
        $this->assertSame([200, 1], [$file->status, count(preg_grep('#^Content-Type: image/jpeg#i', $file->headers))]);
        $this->assertStringNotContainsString('SECRET-GPS', $file->body);

        $row = TestDb::row("SELECT * FROM tbl_file WHERE file_link = '".TestDb::esc(ltrim($image['url'], '/'))."'");
        $this->assertSame(['1', '5', '8', ltrim($image['url'], '/')], [$row['is_image'], $row['image_width'], $row['image_height'], $row['full_path']]);
        $this->assertNotEmpty($row['created_id']);

        $again = self::upload($admin, '우리 회사 <b>.JPG', self::jpeg(6), 'image/jpeg')->json['data'][0];
        $this->assertNotSame($image['url'], $again['url'], '같은 이름을 덮어쓰지 않는다');
        $this->assertSame(['images' => [$again, $image], 'next' => null], self::images($admin));

        // 저장할 때의 주소 검사와 그리기를 지난다
        $drafts = '/api/pageDrafts'.self::ABOUT;
        $opened = $admin->request('GET', $drafts, [], self::ENV)->json['data'][0];
        $widgets = [['id' => 'a5k1t9w', 'component' => 'block.image', 'settings' => ['src' => $image['url'], 'alt' => '', 'width' => 5, 'height' => 8]]];
        $saved = $admin->request('PUT', $drafts, ['screen' => ['widgets' => $widgets] + $opened['screen']] + array_intersect_key($opened, array_flip(['draft_id', 'row_version', 'base_hash'])), self::ENV, ['Origin: '.ApiClient::base(), 'Content-Type: application/json']);
        $this->assertSame(200, $saved->status, $saved->body);
        $page = $admin->request('GET', '/about?draft='.$saved->json['data'][0]['draft_id'], [], self::ENV, ['X-Requested-With: none']);
        $this->assertStringContainsString('src="'.ApiClient::base().$image['url'].'"', $page->body);
    }

    /** 권한이 없으면 올리기도 목록도 초안 API 와 같은 404 이고 아무것도 남지 않는다 */
    public function testOnlySystemAdministratorCanUploadAndList(): void
    {
        $clients = ['비로그인' => new ApiClient()];
        foreach (['USR001', 'USR002', 'USR010'] as $grade) $clients[$grade] = $this->login(self::makeUser($grade)[0]);
        [$id] = self::makeUser('USR000');
        $clients['밀려난 세션'] = $this->login($id);
        $this->login($id);
        foreach ($clients as $name => $client) {
            $missing = $client->request('GET', '/api/pageDrafts'.self::ABOUT, [], self::ENV);
            foreach ([null, [], ['Origin: http://evil.example']] as $headers) {
                foreach ([['a.png', self::png()], ['a.svg', '<svg/>']] as [$file, $bytes]) {
                    $response = self::post($client, [['image', $file, $bytes, 'image/png']], $headers);
                    $this->assertSame([404, 'API_NOT_EXIST'], [$response->status, $response->json['errors'][0]['type'] ?? ''], "$name ".$response->body);
                }
            }
            $response = $client->request('GET', '/api/pageImages'.self::ABOUT, [], self::ENV);
            $this->assertSame([404, str_replace('pageDrafts', 'pageImages', $missing->body)], [$response->status, $response->body], $name);
        }
        $this->assertNothingSaved();
    }

    public function testClosedByDefaultAndInProduction(): void
    {
        $admin = $this->systemAdmin();
        $values = self::devMode() ? ['', 'publish', 'true'] : ['', 'publish', 'true', 'file'];
        foreach ($values as $value) {
            $env = ['PAGE_EDITOR' => $value];
            $this->assertSame(404, self::post($admin, [['image', 'a.png', self::png(), 'image/png']], null, self::ABOUT, $env)->status, $value);
            $this->assertSame(404, $admin->request('GET', '/api/pageImages'.self::ABOUT, [], $env)->status, $value);
        }
        $this->assertNothingSaved();
    }

    public function testOtherSitesCannotUpload(): void
    {
        $this->needsOpenEditor();
        $part = [['image', 'a.png', self::png(), 'image/png']];
        foreach ([[], ['Origin: http://evil.example'], ['Origin: null'], ['Referer: http://evil.example/a'], ['Origin: http://evil.example', 'Referer: '.ApiClient::base().'/']] as $headers) {
            $this->assertSame(403, self::post($this->systemAdmin(), $part, $headers)->status, implode(' ', $headers));
        }
        $this->assertNothingSaved();
        $this->assertSame(201, self::post($this->systemAdmin(), $part, ['Referer: '.ApiClient::base().'/admin'])->status);
    }

    public function testRefusesOtherPathsAndMethods(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        foreach (['PUT /', 'PATCH /', 'DELETE /', 'DELETE /1', 'GET /1', 'GET /options', 'POST /duplicate', 'PATCH /deleteFile/1', 'GET /downloader/1', 'GET /widgetData'] as $call) {
            [$method, $path] = explode(' ', $call);
            $this->assertSame(404, $admin->request($method, '/api/pageImages'.rtrim($path, '/').self::ABOUT, [], self::ENV, ['Origin: '.ApiClient::base()])->status, $call);
        }
        $this->assertSame(404, $admin->request('GET', '/admin/api/pageImages'.self::ABOUT, [], self::ENV)->status);
        foreach (['', '?class=about', '?class[]=about&method=index', self::ABOUT.'&platform=admin'] as $query) $this->assertSame(404, self::post($admin, [['image', 'a.png', self::png(), 'image/png']], null, $query)->status, $query);
        $this->assertNothingSaved();
    }

    public function testRefusesFilesThatAreNotImages(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
        foreach ([['a.svg', $svg, 'image/svg+xml'], ['a.png', $svg, 'image/png'], ['a.jpg', '<?php echo 1;', 'image/jpeg'], ['a.php', self::gif(), 'image/gif'], ['a.png.php', self::png(), 'image/png'], ['a', self::png(), 'image/png'], ['a.webp', self::png(), 'image/webp'], ['a.jpg', self::png(), 'image/jpeg'], ['a.html', '<b>', 'text/html']] as [$name, $bytes, $type]) {
            $response = self::upload($admin, $name, $bytes, $type);
            $this->assertSame([422, 'type'], [$response->status, $response->json['errors'][0]['type'] ?? ''], $name.$response->body);
        }
        $this->assertSame('broken', self::upload($admin, 'a.png', substr(self::png(), 0, -20))->json['errors'][0]['type']);
        $this->assertNothingSaved();
    }

    public function testOneFileWithinTheLimit(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        $png = self::png();
        foreach ([[], [['file', 'a.png', $png, 'image/png']], [['image[]', 'a.png', $png, 'image/png']], [['image', 'a.png', $png, 'image/png'], ['other', 'b.png', $png, 'image/png']], [['image', '', '', 'image/png']]] as $parts) {
            $response = self::post($admin, $parts);
            $this->assertSame(422, $response->status, $response->body);
        }
        // 업로드 설정의 5MB, 그 다음은 PHP 의 업로드 한도(20MB)
        foreach ([5120 * 1024 + 1, 21 * 1024 * 1024] as $size) {
            $response = self::upload($admin, 'a.png', str_pad($png, $size, "\0"));
            $this->assertSame([413, 'too_large'], [$response->status, $response->json['errors'][0]['type'] ?? ''], (string)$size);
        }
        $this->assertNothingSaved();
    }

    /** 게시글 첨부·썸네일·비공개 파일은 이름도 주소도 나오지 않는다 */
    public function testListShowsOnlyEditorUploads(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        self::upload($admin, 'mine.png', self::png());
        foreach (['public/uploads/articles/2026/a.png', 'application/uploads/members/2026/a.png', 'public/uploads/other/public/uploads/pageImages/a.png', 'public/uploads/PageImages/2026/a.png', 'https://old.example/public/uploads/pageImages/a.png'] as $key) {
            TestDb::exec("INSERT INTO tbl_file (file_name, file_type, file_link, file_path, full_path, raw_name, orig_name, client_name, file_ext, file_size, is_image, created_id) VALUES ('a.png', 'image/png', '$key', 'x', '$key', 'a', 'a.png', 'private.png', '.png', 1, 1, 1)");
        }
        $this->assertSame(['mine.png'], array_column(self::images($admin)['images'], 'name'));
        TestDb::exec("DELETE FROM tbl_file WHERE client_name = 'private.png'");
    }

    public function testListIsPaged(): void
    {
        $this->needsOpenEditor();
        $admin = $this->systemAdmin();
        for ($i = 1; $i <= 30; $i++) {
            $key = Page_image::DIR.'2026/'.md5((string)$i).'.png';
            TestDb::exec("INSERT INTO tbl_file (file_name, file_type, file_link, file_path, full_path, raw_name, orig_name, client_name, file_ext, file_size, is_image, created_id) VALUES ('a.png', 'image/png', '$key', 'x', '$key', 'a', 'a.png', 'n$i', '.png', 1, 1, 1)");
        }
        $first = self::images($admin);
        $second = self::images($admin, '&before='.$first['next']);
        $this->assertSame(array_map(function (int $i): string { return "n$i"; }, range(30, 1)), array_merge(array_column($first['images'], 'name'), array_column($second['images'], 'name')));
        $this->assertSame([24, null], [count($first['images']), $second['next']]);
        foreach (['a', '-1', '1 OR 1=1', '1.5'] as $wrong) $this->assertSame(422, $admin->request('GET', '/api/pageImages'.self::ABOUT.'&before='.urlencode($wrong), [], self::ENV)->status, $wrong);
    }

    /** 공개 주소를 만들 수 없는 S3 설정이면 올리지 않는다 */
    public function testS3WithoutHttpsAddressIsRefused(): void
    {
        $this->needsOpenEditor();
        $env = self::ENV + ['STORAGE_DRIVER' => 's3', 'STORAGE_BUCKET' => 'test', 'STORAGE_REGION' => 'ap-northeast-2', 'AWS_SUPPRESS_PHP_DEPRECATION_WARNING' => 'true'];
        foreach (['', 'http://cdn.example.com'] as $url) {
            $response = self::post($this->systemAdmin(), [['image', 'a.png', self::png(), 'image/png']], null, self::ABOUT, $env + ['STORAGE_URL' => $url]);
            $this->assertSame([500, 'storage'], [$response->status, $response->json['errors'][0]['type'] ?? ''], $response->body);
        }
        $this->assertNothingSaved();
    }
}
