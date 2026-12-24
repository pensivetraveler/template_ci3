<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';

/**
 * 가입 승인 API (빌더-107). 승인을 기다리는 회원만 다룬다
 *  - GET   /admin/api/userApprovals              목록
 *  - PATCH /admin/api/userApprovals/approve/{id} 승인
 * 시스템 관리자·관리자(can_approve_signup)만. 메뉴 권한(CACHING_MENU)과 관계없이 등급으로 본다.
 * 빌더의 나머지 엔드포인트(등록·수정·삭제·복제·내보내기 등)는 열지 않는다.
 */
class UserApprovals extends Common
{
    function __construct()
    {
        parent::__construct();

        $this->routeTitle = '가입 승인';

        $this->load->model('Model_User', 'Model');

        $this->setProperties($this->Model);
    }

    protected function checkApiPermission(string $http, string $object, array $arguments): void
    {
        parent::checkApiPermission($http, $object, $arguments);

        if(!can_approve_signup($this->session->userdata('user_cd'))) $this->denyApiPermission('grade');

        $isApprove = $http === 'patch' && $object === 'approve';
        if(!$isApprove && !($http === 'get' && $object === 'index' && !count($arguments))) $this->denyApiPermission('endpoint');
        // ?user_id= 를 주면 빌더가 목록 대신 회원 하나를 대기 조건 없이 준다
        if(!$isApprove && $this->input->get($this->Model->identifier) !== null) $this->denyApiPermission('endpoint');
    }

    protected function beforeList($data): array
    {
        $data['where'] = array_merge($data['where'] ?? [], $this->Model->approvalPendingWhere);

        return parent::beforeList($data);
    }

    public function approve_patch($key = 0)
    {
        $user = $this->Model->getDataWhere([], array_merge($this->Model->approvalPendingWhere, ['user_id' => (int)$key]));
        // 없는 회원, 탈퇴·삭제한 회원, 이미 승인한 회원
        if(!is_object($user)) $this->response(['code' => DATA_NOT_EXIST], RestController::HTTP_NOT_FOUND);

        // 자기보다 높은 등급은 승인할 수 없다. 가입 등급이 시스템 코드에 없을 수 있어 checkUserGradeTarget 대신 순서만 본다
        if(strcmp((string)$user->user_cd, (string)$this->session->userdata('user_cd')) < 0) $this->denyApiPermission('grade');

        $this->idData = ['user_id' => $user->user_id];
        $this->modData(['approve_yn' => 'Y'], $this->idData, true);
        $this->loggingUserlog();

        $this->response([
            'code' => DATA_PROCESSED,
            'data' => $this->idData,
        ]);
    }
}
