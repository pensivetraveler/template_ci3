<?php
/**
 * 비공개 업로드 다운로드 권한. 파일 행과 파일을 직접 만들어 시험한다 (업로드 설정을 바꾸지 않게).
 */
class PrivateFileTest extends ApiTestCase
{
    private string $dir;
    private string $file;
    private int $fileId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = FCPATH.'application/uploads/articles/test/';
        if (!is_dir($this->dir)) mkdir($this->dir, 0777, true);
        $name = uniqid('f').'.txt';
        $this->file = $this->dir.$name;
        file_put_contents($this->file, 'secret-body');
        $key = 'application/uploads/articles/test/'.$name;
        TestDb::exec("INSERT INTO tbl_file (file_name, file_type, file_link, file_path, full_path, raw_name, orig_name, client_name, file_ext, file_size, is_image, created_id) VALUES ('$name', 'text/plain', '$key', 'application/uploads/articles/test/', '$key', 'f', '$name', '$name', '.txt', 1, 0, 1)");
        $this->fileId = (int)TestDb::conn()->insert_id;
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        @rmdir($this->dir);
        @rmdir(dirname($this->dir));
        @rmdir(dirname($this->dir, 2));
    }

    private function download(ApiClient $client, string $class = 'articles'): string
    {
        return $client->request('GET', "/admin/$class/downloader/{$this->fileId}")->body;
    }

    public function testReadersDownloadOthersDoNot(): void
    {
        self::grant('USR001', 'articles');
        TestDb::exec("DELETE FROM tbl_menu_auth WHERE grade_cd = 'USR002'");
        self::grant('USR002', 'articles', '001000');

        [$reader] = self::makeUser('USR001');
        [$noRead] = self::makeUser('USR002');
        $readerClient = $this->login($reader);

        $this->assertSame('secret-body', $this->download($readerClient));
        $this->assertSame('secret-body', $this->download($this->systemAdmin()));
        $this->assertStringNotContainsString('secret-body', $this->download(new ApiClient()), '비로그인');
        $this->assertStringNotContainsString('secret-body', $this->download($this->login($noRead)), '읽기 권한 없음');
        $this->assertStringNotContainsString('secret-body', $this->download($this->systemAdmin(), 'boards'), '다른 화면 주소');
        $this->assertStringNotContainsString('secret-body', $this->download(new ApiClient(), 'auth'), '로그인 전 화면 주소');
    }

    public function testDirectUrlIsBlockedByWebServer(): void
    {
        // php -S 는 .htaccess 를 읽지 않으므로 Apache 로 확인한다
        $key = str_replace(FCPATH, '', $this->file);
        $headers = @get_headers('http://127.0.0.1/'.$key);
        $this->assertNotFalse($headers);
        $this->assertStringContainsString('403', $headers[0]);
    }

    /** 바탕 클래스의 공통 함수는 주소로 불리지 않는다. 비공개가 아닌 업로드도 로그인 없이 번호로 받을 수 없다 */
    public function testInheritedMethodsAreNotRoutes(): void
    {
        $dir = FCPATH.'public/uploads/articles/test/';
        if (!is_dir($dir)) mkdir($dir, 0777, true);
        $name = uniqid('p').'.txt';
        file_put_contents($dir.$name, 'public-body');
        $key = 'public/uploads/articles/test/'.$name;
        TestDb::exec("INSERT INTO tbl_file (file_name, file_type, file_link, file_path, full_path, raw_name, orig_name, client_name, file_ext, file_size, is_image, created_id) VALUES ('$name', 'text/plain', '$key', 'public/uploads/articles/test/', '$key', 'p', '$name', '$name', '.txt', 1, 0, 1)");
        $id = (int)TestDb::conn()->insert_id;
        try {
            $guest = new ApiClient();
            $this->assertSame(200, $guest->request('GET', '/home')->status);
            foreach (["downloader/$id", 'logging/x', 'getAttachCd/a.png', 'switchLang', 'web_sendmail/a/b/c', 'response', 'setResponseData', '__construct', '_remap/index', 'getCodeName/x', 'none'] as $path) {
                $response = $guest->request('GET', "/home/$path");
                $this->assertSame(404, $response->status, $path);
                $this->assertStringNotContainsString('public-body', $response->body, $path);
            }
            foreach (["auth/downloader/$id", "articles/downloader/$id"] as $path) {
                $this->assertStringNotContainsString('public-body', $guest->request('GET', "/admin/$path")->body, "$path 비로그인");
            }
            foreach (['logging/x', 'getAttachCd/a.png', 'web_sendmail/a/b/c', 'switchLang'] as $path) {
                $response = $guest->request('GET', "/admin/auth/$path");
                $this->assertNotSame(500, $response->status, "admin/auth/$path");
            }
            $this->assertStringContainsString('public-body', $this->systemAdmin()->request('GET', "/admin/articles/downloader/$id")->body);
        } finally {
            @unlink($dir.$name);
            @rmdir($dir);
        }
    }
}
