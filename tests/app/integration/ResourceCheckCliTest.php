<?php
use PHPUnit\Framework\TestCase;

/**
 * 템플릿 자체 설정이 schema 검사를 통과한다 (빌더-131, docs/builder/resources.md 6장).
 * CLI 를 그대로 부르되 DB 이름만 시험 DB 로 준다(.env 보다 환경 변수가 먼저다) — 화면 요청과 같은 순서로 분할형·통합형 설정을 읽는다. warning 은 통과(종료 0)다.
 */
class ResourceCheckCliTest extends TestCase
{
    private function runCheck(string $flag): array
    {
        exec('cd '.escapeshellarg(FCPATH).' && DB_DATABASE='.escapeshellarg(TestDb::name()).' php index.php module/cli resource_check '.escapeshellarg($flag).' 2>&1', $output, $code);
        return [$code, $output];
    }

    public function testAdminConfigPasses(): void
    {
        [$code, $output] = $this->runCheck('admin');
        $errors = array_values(preg_grep('/^error /', $output));
        $this->assertSame([], $errors, implode("\n", $output));
        $this->assertSame(0, $code, implode("\n", $output));
        $this->assertMatchesRegularExpression('/^OK: 0 errors, \d+ warnings$/', end($output));
        // 템플릿 설정은 새 mode 말을 쓴다 (예전 add·edit 경고 없음)
        $this->assertSame([], array_values(preg_grep('/legacy value/', $output)));
    }

    /**
     * 개발 환경 화면 경고(MY_Builder_WEB::checkScreenConfig): 템플릿 화면은 설정이 맞으므로 알림이 없다.
     * 운영에서는 검사하지 않는다. (틀린 설정에서 알림이 뜨는 것은 빌더-131 작업 때 손으로 확인)
     */
    public function testScreenHasNoConfigIssues(): void
    {
        $response = (new ApiClient())->request('GET', '/admin/auth/login');
        $this->assertSame(200, $response->status, '로그인 화면이 그려짐');
        $this->assertStringNotContainsString('data-config-issues', $response->body);
    }
}
