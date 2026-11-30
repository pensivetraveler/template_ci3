<?php
/**
 * v3.0 감사 영역 3: 파일 칸은 요청 본문 값으로 저장되지 않는다, 로그 날짜 형식, 보안 헤더가 API 응답에도 붙는다
 */
class FileFieldTest extends ApiTestCase
{
    private function makeArticleAndFile(): array
    {
        TestDb::exec("INSERT INTO tbl_board (board_name, board_cd, created_id) VALUES ('시험', 'BRD001', 1)");
        $board = (int)TestDb::conn()->insert_id;
        TestDb::exec("INSERT INTO tbl_article (board_id, subject, content, created_id) VALUES ($board, '글', '내용', 1)");
        $article = (int)TestDb::conn()->insert_id;
        $key = 'public/uploads/other/'.uniqid('v').'.png';
        TestDb::exec("INSERT INTO tbl_file (file_name, file_type, file_link, file_path, full_path, raw_name, orig_name, client_name, file_ext, file_size, is_image, created_id) VALUES ('v.png', 'image/png', '$key', 'public/uploads/other/', '$key', 'v', 'v.png', 'v.png', '.png', 1, 1, 1)");
        $fileId = (int)TestDb::conn()->insert_id;
        return [$board, $article, $fileId];
    }

    public function testFileColumnIgnoresBodyValue(): void
    {
        [, $article, $fileId] = $this->makeArticleAndFile();
        $sys = $this->systemAdmin();

        $sys->request('PATCH', "/admin/api/articles/$article", ['thumbnail' => (string)$fileId, 'subject' => '바꿈']);
        $this->assertSame('바꿈', TestDb::value("SELECT subject FROM tbl_article WHERE article_id = $article"));
        $this->assertNotEquals((string)$fileId, (string)TestDb::value("SELECT thumbnail FROM tbl_article WHERE article_id = $article"), '본문 file_id 가 저장되면 안 됨');

        $res = $sys->request('PATCH', "/admin/api/articles/deleteFile/$article?type=thumbnail", ['file_id' => (string)$fileId]);
        $this->assertSame(404, $res->status);
        $this->assertSame(1, (int)TestDb::value("SELECT COUNT(*) FROM tbl_file WHERE file_id = $fileId"), '남의 파일 행이 지워지면 안 됨');
    }

    public function testLogDateMustBeDate(): void
    {
        $sys = $this->systemAdmin();
        $res = $sys->request('GET', '/admin/api/logs/errors?'.http_build_query(['filters' => ['date' => ['on_date' => '../../config/database']]]));
        $this->assertSame(400, $res->status);
    }

    public function testSecurityHeadersOnEarlyExitResponses(): void
    {
        $sys = $this->systemAdmin();
        foreach (['/admin/api/users', '/admin/api/auth/1.json', '/no-such-route/x'] as $path) {
            $res = $sys->request('GET', $path);
            $this->assertNotEmpty(preg_grep('/^X-Content-Type-Options:\s*nosniff/i', $res->headers), $path);
            $this->assertNotEmpty(preg_grep('/^X-Frame-Options:/i', $res->headers), $path);
        }
        $this->assertSame(404, $sys->request('GET', '/admin/api/auth/1.json')->status, '생성자 전 차단이 500 이 되면 안 됨 (bizsoft-1)');
    }
}
