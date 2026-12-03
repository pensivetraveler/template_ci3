<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * 요청 제한과 요청 로그 (v3.0 감사 1영역)
 */
class RestLimitLogTest extends ApiTestCase
{
    public function testLimitCannotBeSplitByUrlSuffix(): void
    {
        $statuses = [];
        for ($i = 1; $i <= 11; $i++) {
            $statuses[] = (new ApiClient())->request('POST', '/admin/api/auth/login/'.$i, ['id' => 'nobody', 'password' => 'x'])->status;
        }
        // 제한을 넘으면 RestController 는 401 로 답한다(로그인 실패는 LOGIN_FAILED)
        $this->assertNotSame(401, $statuses[0], implode(',', $statuses));
        $this->assertSame(401, end($statuses), '60초 10회를 넘으면 주소 끝 숫자와 관계없이 막혀야 함: '.implode(',', $statuses));
    }

    public function testLogHidesSessionCookieAndKey(): void
    {
        [$id] = self::makeUser('USR003');
        $client = $this->login($id);
        $this->assertSame(200, $client->request('GET', '/admin/api/users')->status);
        $row = TestDb::row('SELECT params, api_key FROM tbl_rest_logs ORDER BY id DESC LIMIT 1');
        $this->assertNotEmpty($row);
        foreach ($client->cookies as $value) {
            $this->assertStringNotContainsString($value, (string)$row['params'], '세션 쿠키 값이 로그에 남으면 안 됨');
        }
        if ($client->token !== '') {
            $this->assertStringNotContainsString($client->token, (string)$row['params']);
            $this->assertNotSame($client->token, $row['api_key']);
        }
    }
}
