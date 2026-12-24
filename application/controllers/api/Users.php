<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';

/**
 * 회원 API. 관리자 화면에서는 내 정보(myInfo)가 쓴다.
 * 시스템 관리자가 아니면
 *  - 목록·이름 있는 GET(옵션·중복 확인 등): 허용. 관리자 화면에 들어갈 수 없는 등급(사용자 페이지의 회원)은 자기 행만
 *  - 단건 조회·수정: 본인만, 수정 때 $selfProtectedFields 는 저장하지 않음(등급·상태·아이디·API 키)
 *  - 등록·삭제·이름 있는 쓰기 엔드포인트: 403
 *  - 관리자 화면에 들어갈 수 없는 등급은 자기 행도 고치지 못한다. 회원의 수정·비밀번호 변경은 api/Auth(profile·changePassword)만 한다 —
 *    여기로 바꾸면 현재 비밀번호를 묻지 않고 다른 기기의 로그인과 재설정 링크도 남는다 (v5 감사)
 * 계정 생성·관리는 administrators·partners API 가 맡는다.
 */
class Users extends Common
{
    // email 은 내 정보 화면에서 읽기 전용 — 재설정 메일 주소라 본인 요청으로도 바꾸지 않는다 (v3.0 재감사)
    protected array $selfProtectedFields = ['user_cd', 'id', 'email', 'del_yn', 'withdraw_yn', 'withdraw_dt', 'user_api_key', 'approve_yn'];

	function __construct()
	{
		parent::__construct();

        $this->routeTitle = '사용자';

		$this->load->model('Model_User', 'Model');

		$this->setProperties($this->Model);
	}

    protected function checkApiPermission(string $http, string $object, array $arguments): void
    {
        parent::checkApiPermission($http, $object, $arguments);

        if(!$this->isSelfScoped()) return;
        if($http !== 'get' && !$this->isPlatformGrade()) $this->denyApiPermission('grade');

        if($object !== 'index' && method_exists($this, "{$object}_{$http}")) {
            if($http !== 'get') $this->denyApiPermission('self');
            return;
        }

        $key = $object !== 'index' ? $object : ($arguments[0] ?? 0);
        $idData = $this->checkIdentifierExist($key);
        $targetId = $idData[$this->Model->identifier] ?? null;

        if($http === 'get' && $targetId === null) return;
        if($http === 'delete' || $targetId === null) $this->denyApiPermission('self');
        if((string)$targetId !== (string)$this->session->userdata('user_id')) $this->denyApiPermission('self');
    }

    /** 가입한 회원이 관리자 주소로 회원 목록·내보내기를 읽지 못하게 자기 행으로 좁힌다 */
    protected function getDataScope(): array
    {
        $scope = parent::getDataScope();
        if($this->session->userdata('user_id') && !$this->isPlatformGrade()) $scope['user_id'] = [$this->session->userdata('user_id')];
        return $scope;
    }

    protected function beforePost($key = 0, $model = null): array
    {
        list($key, $data) = parent::beforePost($key, $model);
        return [$key, $this->removeSelfProtectedFields($data)];
    }

    protected function beforePut($key = 0, $model = null): array
    {
        list($key, $data) = parent::beforePut($key, $model);
        return [$key, $this->removeSelfProtectedFields($data)];
    }

    protected function beforePatch($key = 0, $model = null): array
    {
        list($key, $data) = parent::beforePatch($key, $model);
        return [$key, $this->removeSelfProtectedFields($data)];
    }

    /**
     * 본인 데이터만 다루는 요청자인지 (로그인했고 시스템 관리자가 아님)
     */
    protected function isSelfScoped(): bool
    {
        return $this->session->userdata('user_id') && !$this->session->userdata('is_sys_admin');
    }

    protected function removeSelfProtectedFields($data)
    {
        if(!is_array($data) || !$this->isSelfScoped()) return $data;
        foreach ($this->selfProtectedFields as $field) unset($data[$field]);
        return $data;
    }
}
