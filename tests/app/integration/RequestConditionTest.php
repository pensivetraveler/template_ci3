<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * 요청 조건으로 숨긴 칸을 찾거나 단건 제한을 건너뛰지 못한다 (v3.0 감사 2영역)
 */
class RequestConditionTest extends ApiTestCase
{
    public function testFullTextLikeSkipsSecretColumns(): void
    {
        $secret = 'zzkey'.bin2hex(random_bytes(6));
        [$id, $userId] = self::makeUser('USR003', ['name' => '전체검색'.$secret]);
        [$other, $otherId] = self::makeUser('USR003');
        TestDb::exec("UPDATE tbl_user SET user_api_key = '$secret' WHERE user_id = $otherId");
        $sys = $this->systemAdmin();

        $search = function (string $value, array $extra = []) use ($sys) {
            return $sys->request('GET', '/admin/api/users?'.http_build_query(['filters' => ['like' => [array_merge(['field' => '', 'value' => $value], $extra)]]]));
        };
        $byName = $search($secret);
        $this->assertSame(200, $byName->status, $byName->body);
        $this->assertStringContainsString($id, $byName->body, '이름은 전체 검색 대상');
        $this->assertStringNotContainsString($other, $byName->body, 'API 키 칸으로 찾으면 안 됨');
        $this->assertStringNotContainsString($other, $search($secret, ['fields' => ['user_api_key']])->body, '요청의 fields 는 쓰지 않음');
    }

    public function testOptionsDoesNotReturnSingleRow(): void
    {
        [$other, $otherId] = self::makeUser('USR003');
        $secret = 'zzkey'.bin2hex(random_bytes(6));
        TestDb::exec("UPDATE tbl_user SET user_api_key = '$secret' WHERE user_id = $otherId");
        [$me] = self::makeUser('USR003');

        $response = $this->login($me)->request('GET', '/admin/api/users/options?user_id='.$otherId);
        $this->assertStringNotContainsString($secret, $response->body, '단건 view 로 가면 숨긴 칸까지 나옴');
    }

    public function testColumnsOutsideFormAreNotSaved(): void
    {
        // administrators 는 form 설정이 있는 엔티티 (users 는 form 이 없고 시스템 관리자가 상태 칸을 직접 다룬다)
        $sys = $this->systemAdmin();
        $id = self::uniqueId('ad');
        $pw = 'Qq7!plainPw1';
        $created = $sys->request('POST', '/admin/api/administrators', [
            'user_cd' => 'USR001', 'id' => $id, 'password' => $pw, 'password_confirm' => $pw,
            'name' => '관리', 'email' => $id.'@example.test', 'tel' => '01000001111',
        ]);
        $this->assertSame(201, $created->status, $created->body);
        $userId = (int)TestDb::value("SELECT user_id FROM tbl_user WHERE id = '$id'");

        $adminId = (int)TestDb::value("SELECT administrator_id FROM tbl_administrator WHERE user_id = $userId");
        $response = $sys->request('PATCH', '/admin/api/administrators/'.$adminId, ['name' => '바꿈', 'del_yn' => 'Y', 'withdraw_yn' => 'Y', 'user_api_key' => 'zzinjected']);
        $this->assertSame(200, $response->status, $response->body);
        $row = TestDb::row("SELECT name, del_yn, withdraw_yn, user_api_key FROM tbl_user WHERE user_id = $userId");
        $this->assertSame('바꿈', $row['name']);
        $this->assertSame('N', $row['del_yn'], '수정 요청으로 삭제 표시를 바꾸면 안 됨');
        $this->assertSame('N', $row['withdraw_yn']);
        $this->assertNotSame('zzinjected', $row['user_api_key']);
    }

    public function testJsonBodyKeysAreChecked(): void
    {
        $sys = $this->systemAdmin();
        $id = self::uniqueId('ad');
        $pw = 'Qq7!plainPw1';
        $data = ['user_cd' => 'USR001', 'id' => $id, 'password' => $pw, 'password_confirm' => $pw, 'name' => '관리', 'email' => $id.'@example.test', 'tel' => '01000001111'];
        $this->assertSame(201, $sys->request('POST', '/admin/api/administrators', $data)->status);
        $userId = (int)TestDb::value("SELECT user_id FROM tbl_user WHERE id = '$id'");
        $adminId = (int)TestDb::value("SELECT administrator_id FROM tbl_administrator WHERE user_id = $userId");
        [, $otherUserId] = self::makeUser('USR003');

        $response = $sys->request('POST', '/admin/api/administrators/'.$adminId, ['user_id' => $otherUserId] + $data, [], ['Content-Type: application/json']);
        $this->assertSame(403, $response->status, '본문의 부모 키가 수정 대상과 다르면 JSON 이어도 거절: '.$response->body);
    }

    public function testCreateModeIsDecidedByServer(): void
    {
        $sys = $this->systemAdmin();
        $id = self::uniqueId('ad');
        $data = ['user_cd' => 'USR001', 'id' => $id, 'name' => '관리', 'email' => $id.'@example.test', 'tel' => '01000001111'];
        foreach (['edit', ''] as $mode) {
            $response = $sys->request('POST', '/admin/api/administrators', $data + ['_mode' => $mode]);
            $this->assertSame(422, $response->status, "_mode=$mode 로 등록 때 필수 비밀번호를 건너뛰면 안 됨: ".$response->body);
        }
        $this->assertSame(0, (int)TestDb::value("SELECT COUNT(*) FROM tbl_user WHERE id = '$id'"));
    }

    public function testFormModeMustMatchServerDecision(): void
    {
        $sys = $this->systemAdmin();
        $name = '대조'.bin2hex(random_bytes(3));
        $data = ['board_name' => $name, 'board_cd' => 'BRD001'];
        $count = function () use ($name) { return (int)TestDb::value("SELECT COUNT(*) FROM tbl_board WHERE board_name = '$name'"); };
        $type = function ($response) { return json_decode($response->body, true)['errors'][0]['type'] ?? null; };

        // 수정 화면인데 식별자가 빠진 요청: 새 행을 만들지 않는다
        $response = $sys->request('POST', '/admin/api/boards', $data + ['_mode' => 'update']);
        $this->assertSame(422, $response->status, $response->body);
        $this->assertSame('mode_mismatch', $type($response));
        $this->assertSame(0, $count());

        $this->assertSame(201, $sys->request('POST', '/admin/api/boards', $data + ['_mode' => 'create'])->status);
        $boardId = (int)TestDb::value("SELECT board_id FROM tbl_board WHERE board_name = '$name'");

        // 등록 폼인데 식별자가 섞인 요청: 있던 행을 고치지 않는다
        foreach (['POST', 'PUT', 'PATCH'] as $method) {
            $response = $sys->request($method, '/admin/api/boards/'.$boardId, ['board_id' => $boardId, 'board_name' => '바뀌면 안 됨', '_mode' => 'create'] + $data);
            $this->assertSame(422, $response->status, $method.' '.$response->body);
            $this->assertSame('mode_mismatch', $type($response));
        }
        $this->assertSame(1, $count());

        // 맞는 mode, mode 를 보내지 않는 외부 호출, 예전 말은 그대로 저장된다
        foreach (['update', null, 'edit', 'add'] as $mode) {
            $response = $sys->request('POST', '/admin/api/boards/'.$boardId, ['board_id' => $boardId] + $data + ($mode === null ? [] : ['_mode' => $mode]));
            $this->assertSame(200, $response->status, var_export($mode, true).' '.$response->body);
        }
    }

    public function testOptionModeWriteIsLogged(): void
    {
        $sys = $this->systemAdmin();
        $id = self::uniqueId('ad');
        $pw = 'Qq7!plainPw1';
        $this->assertSame(201, $sys->request('POST', '/admin/api/administrators', ['user_cd' => 'USR001', 'id' => $id, 'password' => $pw, 'password_confirm' => $pw, 'name' => '관리', 'email' => $id.'@example.test', 'tel' => '01000001111'])->status);
        $adminId = (int)TestDb::value("SELECT a.administrator_id FROM tbl_administrator a JOIN tbl_user u ON u.user_id = a.user_id WHERE u.id = '$id'");
        $count = function () { return (int)TestDb::value('SELECT COUNT(*) FROM tbl_user_logs'); };

        // 운영 모드는 시스템 관리자의 로그를 남기지 않으므로 관리자 등급으로 고친다
        self::grant('USR001', 'administrators');
        $admin = $this->login($id, $pw);
        $before = $count();
        $response = $admin->request('PATCH', '/admin/api/administrators/'.$adminId.'?_mode=option', ['name' => '바꿈']);
        $this->assertSame(200, $response->status, $response->body);
        $this->assertGreaterThan($before, $count(), '_mode=option 을 붙인 쓰기도 사용자 로그를 남김');
    }

    public function testReadonlyAddressFieldIsSaved(): void
    {
        $sys = $this->systemAdmin();
        $cd = (string)TestDb::value("SELECT cmb_cd FROM tbl_sys_code WHERE big_cd = 'COM' AND sml_cd <> '000' LIMIT 1");
        TestDb::exec("INSERT INTO tbl_company (company_name, company_cd, created_id) VALUES ('주소시험', '".TestDb::esc($cd)."', 1)");
        $companyId = (int)TestDb::conn()->insert_id;
        $addr = '새기본주소'.bin2hex(random_bytes(3));
        $response = $sys->request('PATCH', '/admin/api/companies/'.$companyId, ['company_addr1' => $addr]);
        $this->assertSame(200, $response->status, $response->body);
        $this->assertSame($addr, TestDb::value("SELECT company_addr1 FROM tbl_company WHERE company_id = $companyId"), '주소 검색이 채우는 readonly 칸은 저장');
    }

    public function testStringKeyWithTrailingSpaceUsesStoredKey(): void
    {
        // 하위 코드가 있는 카테고리(USR000)는 지울 수 없다 — 끝 공백·소문자로 보내도 같다
        $sys = $this->systemAdmin();
        foreach (['USR000 ', 'usr000'] as $code) {
            $response = $sys->request('DELETE', '/admin/api/sysCode?'.http_build_query(['cmb_cd' => $code]));
            $this->assertNotSame(200, $response->status, "'$code' : ".$response->body);
        }
        $this->assertSame(1, (int)TestDb::value("SELECT COUNT(*) FROM tbl_sys_code WHERE cmb_cd = 'USR000'"));
    }
}
