<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';

/**
 * 로그인·가입·로그아웃(docs/builder/api-hooks.md 8-4)과 아이디·비밀번호 찾기, 재설정(8-6) 화면. 처리는 모두 /api/auth/* 가 하고 화면은 폼만 그린다.
 * .env WEB_AUTH_API 를 켠 프로젝트만 연다
 */
class Auth extends Common
{
    public static function isEnabled(): bool
    {
        return web_auth_enabled();
    }

    public function login()
    {
        $this->viewAuth('login', [
            'fields' => $this->getFields('form_login_config'),
            'signupUrl' => $this->isSignupOpen() ? $this->getAuthUrl('signup') : '',
            'findUrls' => web_find_enabled() ? ['find_id' => $this->getAuthUrl('findId'), 'find_password' => $this->getAuthUrl('findPassword')] : [],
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

    public function findId()
    {
        $this->viewFind('findId', 'find_id', 'find_password');
    }

    public function findPassword()
    {
        $this->viewFind('findPassword', 'find_password', 'find_id');
    }

    private function viewFind(string $endpoint, string $form, string $other): void
    {
        if(!web_find_enabled()) show_404();
        $this->viewAuth($endpoint, [
            'subPage' => 'web/auth/find',
            'name' => $form,
            'fields' => filter_auth_form($this->getFields("form_{$form}_config"), $form),
            'links' => ['login' => $this->getAuthUrl('login'), $other => $this->getAuthUrl($other === 'find_id' ? 'findId' : 'findPassword')],
        ]);
    }

    /** 메일의 링크로 여는 화면. 여는 것만으로는 토큰을 쓰지 않는다(메일 검사기가 먼저 열어 본다). 쓰는 것은 /api/auth/resetPassword 다 */
    public function resetPassword()
    {
        if(!web_find_enabled()) show_404();
        // 주소에 토큰이 있다 → 이 화면에서 나가는 요청에 주소를 싣지 않는다
        $this->output->set_header('Referrer-Policy: no-referrer');

        $this->load->model('Model_Password_Reset');
        $token = $this->input->get('token');
        $isValid = is_string($token) && $this->Model_Password_Reset->findValid($token);
        $this->viewAuth('resetPassword', [
            'subPage' => 'web/auth/reset_password',
            'token' => $isValid ? $token : '',
            'fields' => $this->getFields('form_reset_password_config'),
            'findUrl' => base_url('auth/findPassword'),
            'loginUrl' => base_url('auth/login'),
        ]);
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
