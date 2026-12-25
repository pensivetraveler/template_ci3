<?php
/**
 * /app 예시(controllers/app/Common.php)는 로그인 없이 user_refresh_token 에 쓰므로 닫혀 있다 (빌더-256)
 */
class AppExampleTest extends ApiTestCase
{
    public function testAppExampleIsClosed(): void
    {
        [, $userId] = self::makeUser('USR000');
        foreach (['/app', '/app/common', '/app/common/index', '/app/Common/index/1'] as $path) {
            foreach (['GET', 'POST'] as $method) {
                $response = (new ApiClient())->request($method, $path, $method === 'POST' ? ['userId' => $userId] : []);
                $this->assertSame(404, $response->status, "$method $path ".substr($response->body, 0, 300));
            }
        }
        $this->assertSame('0', (string)TestDb::value('SELECT COUNT(*) FROM tbl_user_refresh_token'));
    }
}
