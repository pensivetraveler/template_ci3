<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'config/extra/custom_constants.php';
require_once APPPATH.'traits/BuilderApiPermissionTrait.php';

/**
 * $checkOwner 가 켜진 엔티티는 시스템 관리자가 아니면 자기가 만든 행만 수정·삭제한다 (v3.0 감사 영역 5: 화면 checkOwner 는 버튼만 숨겼다)
 */
class CheckOwnerTest extends TestCase
{
    private function api(bool $checkOwner, $sessionUser, bool $sysAdmin, $owner, bool $isCreatedId = true)
    {
        $api = new class {
            use BuilderApiPermissionTrait;
            public bool $checkOwner = false;
            public array $idData = ['article_id' => 1];
            public $session;
            public $Model;
            public ?string $denied = null;
            protected function denyApiPermission(string $reason): void { $this->denied = $reason; }
            public function run(): ?string { $this->checkOwnerTarget(); return $this->denied; }
        };
        $api->checkOwner = $checkOwner;
        $api->session = new class($sessionUser, $sysAdmin) {
            private array $d;
            public function __construct($u, $s) { $this->d = ['user_id' => $u, 'is_sys_admin' => $s]; }
            public function userdata($k) { return $this->d[$k] ?? null; }
        };
        // 실제 모델(Model_Article 등)처럼 created_id 는 목록에 없고 isCreatedId 로 관리한다
        $api->Model = new class($owner, $isCreatedId) {
            public array $notNullList = ['subject'];
            public array $nullList = [];
            public bool $useUseYnAsBase = true;
            public bool $isCreatedId;
            private $owner;
            public function __construct($o, $c) { $this->owner = $o; $this->isCreatedId = $c; }
            public function getDataWhere($select, $where) { return $this->owner === null ? null : (object)['created_id' => $this->owner]; }
        };
        return $api;
    }

    public function testOwnerOnly(): void
    {
        $this->assertNull($this->api(true, 5, false, '5')->run(), '본인 글(DB 문자열·세션 정수)');
        $this->assertSame('owner', $this->api(true, 5, false, '6')->run(), '남의 글');
        $this->assertSame('owner', $this->api(true, 5, false, null)->run(), '없는 행');
        $this->assertNull($this->api(true, 5, true, '6')->run(), '시스템 관리자');
        $this->assertNull($this->api(false, 5, false, '6')->run(), '꺼져 있으면 검사 안 함');
        $this->assertSame('owner', $this->api(true, 5, false, '5', false)->run(), '작성자 칸이 없는 엔티티에 켜면 막는다');
    }
}
