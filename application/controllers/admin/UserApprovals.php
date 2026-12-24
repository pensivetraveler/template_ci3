<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';

/**
 * 가입 승인을 기다리는 회원 목록. 승인은 api/UserApprovals
 */
class UserApprovals extends Common
{
    public function __construct()
    {
        parent::__construct();

        $this->titleList[] = 'Signup Approvals';
        $this->addJsVars([
            'API_URI' => $this->apiUri.'userApprovals',
        ]);
    }

    /**
     * 메뉴 권한이 아니라 등급(USR000·USR001)으로 연다. 메뉴에 넣지 않아도 되게 메뉴 검사를 하지 않는다
     */
    protected function setupPlatformPage()
    {
        if($this->isLoggedIn && !can_approve_signup($this->sessionData['user_cd'] ?? null)) {
            $this->denyScreen('Not Authorized', base_url($this->loggedInRedirect), 403);
        }
    }
}
