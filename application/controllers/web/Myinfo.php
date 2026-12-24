<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';

/**
 * 회원의 내 정보·비밀번호 변경·탈퇴 화면 (docs/builder/api-hooks.md 8-5). 처리는 /api/auth/{profile·changePassword·withdraw} 가 한다.
 * 보여 주는 것은 언제나 세션의 회원이고 주소로 번호를 받지 않는다. .env WEB_AUTH_API 를 켠 프로젝트만 연다
 */
class Myinfo extends Common
{
    public static function isEnabled(): bool
    {
        return web_auth_enabled();
    }

    public function __construct()
    {
        parent::__construct();
        // 이 화면의 요청은 세션으로 확인하므로 API 토큰을 HTML 에 넣지 않는다
        $this->addJsVars(['HOOK_PHPTOJS_VAR_TOKEN' => '']);
    }

    public function index()
    {
        $user = $this->Model_User->getDataWhere([], ['user_id' => $this->session->userdata('user_id')]);
        if(!is_object($user)) show_404();
        $fields = filter_auth_form($this->config->item('form_myinfo_config') ?: [], 'myinfo');
        // 뷰에는 화면에 낼 값만 넘긴다
        $this->viewForm('index', 'profile', [
            'fields' => $fields,
            'values' => array_intersect_key((array)$user, array_flip(array_column($fields, 'field'))),
            'loginId' => (string)$user->id,
            'email' => (string)$user->email,
            'canWithdraw' => $this->canWithdraw(),
        ]);
    }

    public function password()
    {
        $this->viewForm('password', 'changePassword', ['fields' => $this->config->item('form_change_password_config') ?: []]);
    }

    public function withdraw()
    {
        if(!$this->canWithdraw()) show_404();
        $this->viewForm('withdraw', 'withdraw', ['fields' => $this->config->item('form_withdraw_config') ?: []]);
    }

    /** 관리자 화면에 들어가는 계정은 여기서 탈퇴하지 못한다 (API 도 거부한다) */
    private function canWithdraw(): bool
    {
        return !is_admin_screen_grade((string)$this->session->userdata('user_cd'));
    }

    private function viewForm(string $view, string $endpoint, array $data): void
    {
        $this->addJS['tail'][] = [base_url(PLATFORM_ASSET_JS_URI.'auth.js')];
        $this->viewApp($data + [
            'subPage' => "web/myinfo/{$view}",
            'action' => $this->apiUri."auth/{$endpoint}",
        ]);
    }
}
