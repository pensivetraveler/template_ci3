<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * 관리자에 허용되지 않은 등급(platform_config.allowedUserCds)의 자동 로그인 쿠키로 관리자 주소를 연 경우 (빌더-261)
 */
class AutologinGradeTest extends ApiTestCase
{
    /** 자동 로그인을 켜고 로그인한 브라우저. $isFresh 면 자동 로그인 쿠키만 남은(세션이 끝난) 브라우저 */
    private function browserWithAutologin(string $grade, bool $isFresh = true): array
    {
        [$id, $userId] = self::makeUser($grade);
        $client = new ApiClient();
        $client->request('GET', '/admin/auth');
        $response = $client->request('POST', '/admin/api/auth/login', ['id' => $id, 'password' => self::PASSWORD, 'autologin' => 1]);
        $this->assertSame(200, $response->status, $response->body);
        $this->assertNotEmpty($client->cookies['autologin'] ?? '', '자동 로그인 쿠키');
        if ($isFresh) $client->cookies = ['autologin' => $client->cookies['autologin']];
        return [$client, $userId];
    }

    /** 브라우저처럼 이동을 따라간다. 돌려주는 값은 [마지막 응답, 지나온 주소] */
    private function follow(ApiClient $client, string $path): array
    {
        $trail = [];
        do {
            $trail[] = $path;
            $response = $client->request('GET', $path);
            $location = '';
            foreach ($response->headers as $line) if (preg_match('/^Location:\s*(\S+)/i', $line, $m)) $location = $m[1];
            $path = (string)parse_url($location, PHP_URL_PATH);
        } while ($location !== '' && count($trail) < 8);
        return [$response, $trail];
    }

    /** 세션과 함께 자동 로그인 행·쿠키도 지우므로(BuilderCommonTrait::destroyUserData) 로그인 화면에 머문다 */
    public function testDisallowedGradeStopsAtLogin(): void
    {
        foreach (['/admin/dashboard', '/admin/auth', '/admin'] as $path) {
            foreach ([true, false] as $isFresh) {
                [$client, $userId] = $this->browserWithAutologin('USR003', $isFresh);
                [$response, $trail] = $this->follow($client, $path);
                $this->assertLessThan(8, count($trail), '이동이 끝나지 않음: '.implode(' > ', $trail));
                $this->assertSame(200, $response->status, implode(' > ', $trail));
                $this->assertSame('/admin/auth', end($trail));
                $this->assertArrayNotHasKey('autologin', $client->cookies);
                $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM tbl_user_autologin WHERE user_id = $userId"));
            }
        }
    }

    public function testAllowedGradeStillLogsIn(): void
    {
        [$client] = $this->browserWithAutologin('USR001');
        [$response, $trail] = $this->follow($client, '/admin/myInfo');
        $this->assertSame(['/admin/myInfo'], $trail);
        $this->assertSame(200, $response->status);
    }
}
