<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * 중복 확인 API 의 칸 이름은 WHERE 의 키로 들어가므로 고유 칸만 받는다 (v3.0 감사 1·2 영역).
 * 칸 이름에 연산자·조건을 넣으면 비밀번호 해시 등을 한 글자씩 알아낼 수 있었다.
 */
class DuplicateCheckTest extends ApiTestCase
{
    const DATA_AVAILABLE = 2002;
    const DATA_ALREADY_EXIST = 4090;

    public function testAuthDupCheckAcceptsOnlyUniqueColumns(): void
    {
        [$id] = self::makeUser('USR003');
        $client = new ApiClient();
        $this->assertSame(self::DATA_ALREADY_EXIST, $client->request('GET', '/admin/api/auth/dupCheck?key=id&value='.urlencode($id))->code());
        $this->assertSame(self::DATA_AVAILABLE, $client->request('GET', '/admin/api/auth/dupCheck?key=id&value=nobody-'.uniqid())->code());

        foreach (['password LIKE', "id = '".$id."' AND password LIKE", 'password', 'user_api_key'] as $key) {
            $response = $client->request('GET', '/admin/api/auth/dupCheck?'.http_build_query(['key' => $key, 'value' => '%']));
            $this->assertSame(400, $response->status, $key.' '.$response->body);
        }
    }

    public function testBuilderCheckDuplicateAcceptsOnlyUniqueColumns(): void
    {
        [$id] = self::makeUser('USR003');
        $admin = $this->systemAdmin();
        $this->assertSame(self::DATA_ALREADY_EXIST, $admin->request('GET', '/admin/api/users/checkDuplicate?field=id&value='.urlencode($id))->code());

        foreach (['password LIKE', "id = '".$id."' AND password LIKE", 'password', 'name'] as $field) {
            $response = $admin->request('GET', '/admin/api/users/checkDuplicate?'.http_build_query(['field' => $field, 'value' => '%']));
            $this->assertSame(400, $response->status, $field.' '.$response->body);
        }
    }
}
