<?php
require_once __DIR__.'/../support/ApiTestCase.php';

/**
 * 화면별 asset(<클래스>[_<메서드>]_preset.js·_onload.js)은 파일이 있을 때만 붙고, 없으면 만들지 않는다
 * (histable 요청 #collab-erp-1, 사용자 결정 2026-12-07 — 전에는 개발 환경에서 빈 파일을 자동 생성해 파생 프로젝트에 쌓였다)
 */
class PlatformAssetTest extends ApiTestCase
{
    public function testMissingScreenAssetIsNotCreated(): void
    {
        $preset = FCPATH.'public/assets/admin/js/auth_find_id_preset.js';
        $onload = FCPATH.'public/assets/admin/js/auth_find_id_onload.js';
        if (file_exists($preset) || file_exists($onload)) $this->markTestSkipped('시험용으로 고른 화면에 asset 파일이 이미 있다');

        $headers = 'X-Test-Env: '.base64_encode(json_encode(['SYS_USER_FIND_ID_MODE' => 'show']));
        $body = file_get_contents(ApiClient::base().'/admin/auth/findId', false, stream_context_create(['http' => ['ignore_errors' => true, 'header' => $headers]]));
        $response = new ApiResponse($http_response_header ?? [], (string)$body);
        try {
            if ($response->status !== 200) $this->markTestSkipped('아이디 찾기 화면이 이 설정에서 닫혀 있다: '.$response->status);
            $this->assertFileDoesNotExist($preset, '없는 화면 asset 을 만들면 안 된다');
            $this->assertFileDoesNotExist($onload);
            $this->assertStringNotContainsString('auth_find_id_preset.js', $response->body, '없는 파일을 붙이면 404 요청이 생긴다');
        } finally {
            @unlink($preset);
            @unlink($onload);
        }
    }
}
