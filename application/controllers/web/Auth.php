<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';

/**
 * 로그인·가입·로그아웃 화면 (docs/builder/api-hooks.md 8-4). 처리는 모두 /api/auth/* 가 하고 화면은 폼만 그린다.
 * .env WEB_AUTH_API 를 켠 프로젝트만 연다
 */
class Auth extends Common
{
    public function __construct()
    {
        parent::__construct();
        if(!web_auth_enabled()) show_404();
    }

    public function login()
    {
        $this->viewAuth('login', [
            'fields' => $this->getFields('form_login_config'),
            'signupUrl' => $this->isSignupOpen() ? $this->getAuthUrl('signup') : '',
        ]);
    }

    public function signup()
    {
        if(!$this->isSignupOpen()) show_404();
        $this->viewAuth('signup', [
            'fields' => filter_auth_form($this->getFields('form_signup_config'), 'signup'),
            'loginUrl' => $this->getAuthUrl('login'),
        ]);
    }

    /** 로그아웃은 POST 로만 한다. 메뉴는 이 화면을 링크로 열면 된다 (링크만으로 로그아웃되면 남이 시킬 수 있다) */
    public function logout()
    {
        $this->viewAuth('logout', []);
    }

    private function viewAuth(string $name, array $data): void
    {
        $this->addJS['tail'][] = [base_url(PLATFORM_ASSET_JS_URI.'auth.js')];
        $this->viewApp($data + [
            'subPage' => "web/auth/{$name}",
            'action' => $this->apiUri."auth/{$name}",
            'redirectUrl' => $name === 'logout' ? base_url($this->loggedInRedirect) : $this->getReturnUrl(),
        ]);
    }

    private function getReturnUrl(): string
    {
        $path = $this->getReturnPath($this->input->get('return'));
        return $path === '' ? base_url($this->loggedInRedirect) : rtrim(base_url(), '/').$path;
    }

    /** 로그인과 가입 사이를 오가도 돌아갈 주소를 잇는다 */
    private function getAuthUrl(string $method): string
    {
        $path = $this->getReturnPath($this->input->get('return'));
        return base_url("auth/{$method}").($path === '' ? '' : '?return='.rawurlencode($path));
    }

    private function getFields(string $configName): array
    {
        return $this->config->item($configName) ?: [];
    }

    private function isSignupOpen(): bool
    {
        $this->config->load('extra/api/api_method_config', false, true);
        return (bool)$this->config->item('signup_user_cd');
    }
}
