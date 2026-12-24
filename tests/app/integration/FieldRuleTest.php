<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * 저장 요청의 칸 검사: 빈칸만 보낸 필수 칸(빌더-276)
 */
class FieldRuleTest extends ApiTestCase
{
    private static function makeAdministrator(): array
    {
        [$id, $userId] = self::makeUser('USR001');
        TestDb::exec("INSERT INTO tbl_administrator (user_id) VALUES ($userId)");
        return [$id, $userId, (int)TestDb::conn()->insert_id];
    }

    private static function passwordHash(int $userId): string
    {
        return (string)TestDb::value("SELECT password FROM tbl_user WHERE user_id = $userId");
    }

    public function testBlankPasswordIsRejectedOnAdd(): void
    {
        $id = self::uniqueId('blank');
        $data = ['id' => $id, 'name' => '빈칸', 'email' => $id.'@example.test', 'tel' => '01000000000', 'password' => '    ', 'password_confirm' => '    '];
        $response = $this->systemAdmin()->request('POST', '/admin/api/administrators', $data);
        $this->assertSame(422, $response->status, $response->body);
        $this->assertSame(['password:required_mod', 'password_confirm:required_mod'], $response->errorTypes());
        $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM tbl_user WHERE id = '$id'"));
    }

    /** 수정에서 빈칸만 보낸 비밀번호는 빈 값과 같이 "바꾸지 않음". 예전에는 빈칸의 해시가 저장돼 로그인할 수 없었다 */
    public function testBlankPasswordKeepsStoredPasswordOnModify(): void
    {
        [$id, $userId, $adminId] = self::makeAdministrator();
        $hash = self::passwordHash($userId);
        $body = ['administrator_id' => $adminId, 'user_id' => $userId, 'id' => $id, 'name' => '이름', 'tel' => '01000000001'];

        foreach (['    ', ''] as $blank) {
            foreach (['POST', 'PUT'] as $method) {
                $response = $this->systemAdmin()->request($method, "/admin/api/administrators/$adminId", $body + ['password' => $blank, 'password_confirm' => $blank]);
                $this->assertSame(200, $response->status, $method.' '.$response->body);
                $this->assertSame($hash, self::passwordHash($userId), "$method '$blank'");
            }
            $response = $this->systemAdmin()->request('PATCH', "/admin/api/administrators/$adminId", ['name' => '이름2', 'password' => $blank]);
            $this->assertSame(200, $response->status, $response->body);
            $this->assertSame($hash, self::passwordHash($userId), "PATCH '$blank'");
        }

        $response = $this->systemAdmin()->request('POST', "/admin/api/administrators/$adminId", $body + ['password' => 'Abcd12345', 'password_confirm' => '    ']);
        $this->assertSame(422, $response->status, $response->body);
        $this->assertSame(['password_confirm:password_matches'], $response->errorTypes());

        $response = $this->systemAdmin()->request('POST', "/admin/api/administrators/$adminId", $body + ['password' => 'Abcd12345', 'password_confirm' => 'Abcd12345']);
        $this->assertSame(200, $response->status, $response->body);
        $this->assertTrue(password_verify('Abcd12345', self::passwordHash($userId)));
    }
}
