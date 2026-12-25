<?php
/**
 * DB 커밋이 실패하면 성공으로 답하지 않고, 첨부 파일은 커밋한 뒤에만 지운다 (빌더-234).
 * 커밋만 실패하게 하려고 그 요청의 DB 연결을 중계기(tests/app/db_proxy.php)로 보낸다
 */
class CommitFailureTest extends ApiTestCase
{
    const PORT = '2527';

    private static $proxy;
    private array $files = [];

    public static function setUpBeforeClass(): void
    {
        $env = (new Symfony\Component\Dotenv\Dotenv())->parse(file_get_contents(FCPATH.'.env.development'));
        $command = [PHP_BINARY, FCPATH.'tests/app/db_proxy.php', self::PORT, $env['DB_HOST'], $env['DB_PORT'] ?: '3306'];
        self::$proxy = proc_open($command, [], $pipes);
        for ($i = 0; $i < 50 && !($socket = @fsockopen('127.0.0.1', (int)self::PORT)); $i++) usleep(100000);
        if(!empty($socket)) fclose($socket);
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$proxy);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) @unlink(FCPATH.$file);
        @rmdir(FCPATH.'public/uploads/commit-test');
    }

    private function failingRequest(string $method, string $path, array $data = []): ApiResponse
    {
        return $this->systemAdmin()->request($method, $path, $data, ['DB_HOST' => '127.0.0.1', 'DB_PORT' => self::PORT]);
    }

    private function assertNotSaved(ApiResponse $response, string $label): void
    {
        $this->assertSame(500, $response->status, $label.' '.$response->body);
        // 개발 환경은 끊긴 연결로 세션을 저장하다 난 경고를 본문 뒤에 덧붙이므로 앞부분만 본다
        $this->assertMatchesRegularExpression('/^\{\s*"status": false,\s*"code": 5000,\s*"msg": "[^"]*",\s*"data": \[\],/', $response->body, $label);
    }

    private function makeArticle(): int
    {
        TestDb::exec("INSERT INTO tbl_board (board_name, board_cd, created_id) VALUES ('시험', 'BRD001', 1)");
        $board = (int)TestDb::conn()->insert_id;
        TestDb::exec("INSERT INTO tbl_article (board_id, subject, content, created_id) VALUES ($board, '글', '내용', 1)");
        return (int)TestDb::conn()->insert_id;
    }

    private function makeFile(): array
    {
        $dir = 'public/uploads/commit-test/';
        if(!is_dir(FCPATH.$dir)) mkdir(FCPATH.$dir, 0777, true);
        $key = $this->files[] = $dir.uniqid('c').'.txt';
        file_put_contents(FCPATH.$key, 'x');
        TestDb::exec("INSERT INTO tbl_file (file_name, file_type, file_link, file_path, full_path, raw_name, orig_name, client_name, file_ext, file_size, is_image, created_id) VALUES ('c.txt', 'text/plain', '$key', '$dir', '$key', 'c', 'c.txt', 'c.txt', '.txt', 1, 0, 1)");
        return [(int)TestDb::conn()->insert_id, FCPATH.$key];
    }

    public function testWritesAreNotReportedAsSaved(): void
    {
        $article = $this->makeArticle();
        $url = "/admin/api/articles/$article";

        $this->assertNotSaved($this->failingRequest('PATCH', $url, ['subject' => '바꿈']), '수정');
        $this->assertSame('글', TestDb::value("SELECT subject FROM tbl_article WHERE article_id = $article"));

        $this->assertNotSaved($this->failingRequest('DELETE', $url), '삭제');
        $this->assertSame('N', TestDb::value("SELECT del_yn FROM tbl_article WHERE article_id = $article"));

        $id = self::uniqueId('commit');
        $admin = ['user_cd' => 'USR001', 'id' => $id, 'password' => 'Abcd12345', 'password_confirm' => 'Abcd12345', 'name' => '시험', 'email' => $id.'@example.test', 'tel' => '01000000000'];
        $this->assertNotSaved($this->failingRequest('POST', '/admin/api/administrators', $admin), '등록');
        $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM tbl_user WHERE id = '$id'"));

        // 거절한 요청의 응답은 그대로다
        $this->assertSame(404, $this->failingRequest('PATCH', '/admin/api/articles/999999999', ['subject' => '바꿈'])->status);

        $saved = $this->systemAdmin()->request('PATCH', $url, ['subject' => '바꿈']);
        $this->assertSame(200, $saved->status, $saved->body);
        $this->assertSame('바꿈', TestDb::value("SELECT subject FROM tbl_article WHERE article_id = $article"));
    }

    /** 파일 칸과 첨부 표 양쪽 */
    public function testAttachmentFileIsDeletedOnlyAfterCommit(): void
    {
        $article = $this->makeArticle();
        [$thumbnail, $thumbnailPath] = $this->makeFile();
        [$attachment, $attachmentPath] = $this->makeFile();
        TestDb::exec("UPDATE tbl_article SET thumbnail = $thumbnail WHERE article_id = $article");
        TestDb::exec("INSERT INTO tbl_article_attachment (article_id, file_id, sort_order) VALUES ($article, $attachment, 1)");

        foreach (['thumbnail' => [$thumbnail, $thumbnailPath], 'attachment' => [$attachment, $attachmentPath]] as $type => [$fileId, $path]) {
            $url = "/admin/api/articles/deleteFile/$article?type=$type";
            $this->assertNotSaved($this->failingRequest('PATCH', $url, ['file_id' => (string)$fileId]), $type);
            $this->assertFileExists($path, $type);
            $this->assertSame('1', (string)TestDb::value("SELECT COUNT(*) FROM tbl_file WHERE file_id = $fileId"), $type);

            $deleted = $this->systemAdmin()->request('PATCH', $url, ['file_id' => (string)$fileId]);
            $this->assertSame(200, $deleted->status, $deleted->body);
            clearstatcache();
            $this->assertFileDoesNotExist($path, $type);
            $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM tbl_file WHERE file_id = $fileId"), $type);
        }
    }
}
