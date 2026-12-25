<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * 저장 요청의 칸 검사: 빈칸만 보낸 필수 칸(빌더-276), min·max 범위(빌더-269), 이미 저장된 선택지 값(빌더-277)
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

    /** 앞뒤 공백은 다듬은 값으로 검사하고 보낸 그대로 저장해, 검사한 값과 저장한 값이 달랐다 (빌더-209) */
    public function testPasswordWithOuterSpacesIsRejected(): void
    {
        [$id, $userId, $adminId] = self::makeAdministrator();
        $hash = self::passwordHash($userId);
        $body = ['administrator_id' => $adminId, 'user_id' => $userId, 'id' => $id, 'name' => '이름', 'tel' => '01000000001'];
        $newId = self::uniqueId('space');
        $new = ['id' => $newId, 'name' => '공백', 'email' => $newId.'@example.test', 'tel' => '01000000000'];

        foreach ([' Abcd12345', 'Abcd12345 ', "\tAbcd12345"] as $password) {
            $passwords = ['password' => $password, 'password_confirm' => $password];
            foreach ([['POST', '', $new], ['POST', "/$adminId", $body], ['PUT', "/$adminId", $body], ['PATCH', "/$adminId", []]] as [$method, $key, $data]) {
                $response = $this->systemAdmin()->request($method, '/admin/api/administrators'.$key, $data + $passwords);
                $this->assertSame(422, $response->status, $method.$key.' '.$response->body);
                $this->assertSame(['password:strong_password'], $response->errorTypes());
                $this->assertStringContainsString('비밀번호', $response->json['errors'][0]['msg']);
                $this->assertNoPlainPassword('Abcd12345', $response);
            }
        }
        $this->assertSame($hash, self::passwordHash($userId));
        $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM tbl_user WHERE id = '$newId'"));
    }

    /** 첫 시스템 관리자도 빈칸 비밀번호로는 만들지 않는다. 만들어지면 로그인할 수 없고 설치 화면도 닫힌다 */
    public function testSetupRejectsBlankPassword(): void
    {
        if(!self::devMode()) $this->markTestSkipped('설치 API 는 개발 환경에서만 연다');

        $ids = array_map('intval', array_column(TestDb::conn()->query("SELECT user_id FROM tbl_user WHERE user_cd = 'USR000'")->fetch_all(MYSQLI_ASSOC), 'user_id'));
        if($ids) TestDb::exec("UPDATE tbl_user SET user_cd = 'USR0T0' WHERE user_id IN (".implode(',', $ids).')');
        $id = self::uniqueId('setup');
        $data = ['id' => $id, 'name' => '설치', 'email' => $id.'@example.test', 'tel' => '01000000000'];
        try {
            foreach ([[], ['password' => ''], ['password' => '    '], ['password' => ' Abcd12345'], ['password' => "Abcd12345\t"]] as $password) {
                $response = (new ApiClient())->request('POST', '/api/setup/addSystemUser', $data + $password);
                $this->assertSame(400, $response->status, $response->body);
                $this->assertSame('0', (string)TestDb::value("SELECT COUNT(*) FROM tbl_user WHERE id = '$id'"));
            }
            $response = (new ApiClient())->request('POST', '/api/setup/addSystemUser', $data + ['password' => 'Abcd12345']);
            $this->assertSame(201, $response->status, $response->body);
        } finally {
            TestDb::exec("DELETE FROM tbl_user WHERE user_cd = 'USR000'");
            if($ids) TestDb::exec("UPDATE tbl_user SET user_cd = 'USR000' WHERE user_id IN (".implode(',', $ids).')');
        }
    }

    public function testMinMaxAreCheckedOnServer(): void
    {
        TestDb::exec("INSERT INTO tbl_category (parent_id, depth, category_name, category_nick, category_srt, use_yn) VALUES (987654, 1, '시험', '시험', 1, 'Y')");
        $categoryId = (int)TestDb::conn()->insert_id;
        $patch = function (array $data) use ($categoryId) {
            return $this->systemAdmin()->request('PATCH', "/admin/api/categories/$categoryId", $data);
        };

        foreach ([[['depth' => '9'], 'depth:max'], [['depth' => '0'], 'depth:min'], [['category_srt' => 'abc'], 'category_srt:min'], [['category_srt' => '-1'], 'category_srt:min']] as [$data, $error]) {
            $response = $patch($data);
            $this->assertSame(422, $response->status, $response->body);
            $this->assertSame([$error], $response->errorTypes());
            $this->assertStringNotContainsString('에러메시지가 설정', $response->body);
        }
        foreach (['1', '3'] as $depth) {
            $response = $patch(['depth' => $depth]);
            $this->assertSame(200, $response->status, $response->body);
            $this->assertSame($depth, (string)TestDb::value("SELECT depth FROM tbl_category WHERE category_id = $categoryId"));
        }
    }

    /** 선택지에서 빠진 값이라도 지금 저장된 값이면 수정은 받는다 (POST 도 PUT·PATCH 와 같게). 등록과 다른 값은 거부 */
    public function testPostModifyAcceptsStoredOptionValue(): void
    {
        $code = str_pad((string)(getmypid() % 900000 + 50000), 6, '0', STR_PAD_LEFT);
        TestDb::exec("DELETE FROM tbl_company WHERE company_code = '$code'");
        TestDb::exec("INSERT INTO tbl_company (company_name, company_cd, company_code, created_id) VALUES ('옛 구분', 'COM009', '$code', 1)");
        $id = (int)TestDb::conn()->insert_id;
        $body = ['company_id' => $id, 'company_cd' => 'COM009', 'company_code' => $code, 'company_name' => '새 이름'];

        foreach (['PUT', 'POST'] as $method) {
            $response = $this->systemAdmin()->request($method, "/admin/api/companies/$id", ['company_name' => $method] + $body);
            $this->assertSame(200, $response->status, $method.' '.$response->body);
            $this->assertSame($method, TestDb::value("SELECT company_name FROM tbl_company WHERE company_id = $id"));

            $response = $this->systemAdmin()->request($method, "/admin/api/companies/$id", ['company_cd' => 'COM008'] + $body);
            $this->assertSame(422, $response->status, $method.' '.$response->body);
            $this->assertSame(['company_cd:in_list'], $response->errorTypes());
        }

        unset($body['company_id']);
        $response = $this->systemAdmin()->request('POST', '/admin/api/companies', ['company_code' => 'Z'.substr($code, 1)] + $body);
        $this->assertSame(422, $response->status, $response->body);
        $this->assertSame(['company_cd:in_list'], $response->errorTypes());
    }
}
