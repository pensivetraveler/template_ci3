<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Common extends MY_Controller_APP
{
    function __construct()
    {
        parent::__construct();

        $this->load->library('Jwt_token', ['config' => 'extra/jwt_config']);
    }

    /**
     * 앱 로그인(토큰 발급) 예시. 인증 없이 요청의 userId 로 토큰을 만들어 user_refresh_token 에 쓰므로 기본은 닫혀 있다 (빌더-256).
     * 쓰는 프로젝트는 아이디·비밀번호 확인을 넣은 뒤 custom_config 의 app_login_example 을 켠다
     */
    public function index()
    {
        if(!$this->config->item('app_login_example')) show_404();

        $userId = $this->input->post('userId');
        $role = 'admin';
        $deviceId = $this->input->post('device_id');

        if (empty($deviceId)) {
            $deviceId = generate_uuid_v4();
        }

        $accessToken = $this->jwt_token->generateAccessToken([
            'user_id' => $userId,
            'role'    => $role,
        ]);

        $refreshToken = $this->opaque_token->generateBase64Url(64);
        $refreshTokenHash = $this->opaque_token->hash($refreshToken);

        $this->db->insert('user_refresh_token', [
            'user_id'      => $userId,
            'token_hash'   => $refreshTokenHash,
            'token_family' => generate_uuid_v4(),
            'device_id'    => $deviceId,
            'device_name'  => $this->input->post('device_name'),
            'platform'     => $this->input->post('platform'),
            'user_agent'   => $this->input->user_agent(),
            'ip_address'   => $this->input->ip_address(),
            'expires_at'   => date('Y-m-d H:i:s', strtotime('+30 days')),
            'created_dt'   => date('Y-m-d H:i:s'),
        ]);
    }
}
