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

    /** 사용자 페이지(web) 설정도 error 가 없고, 로그인 전후에 보내는 곳은 있는 화면이다 (빌더-190) */
    public function testWebConfigPasses(): void
    {
        [$code, $output] = $this->runCheck('web');
        $this->assertSame([], array_values(preg_grep('/^error /', $output)), implode("\n", $output));
        $this->assertSame(0, $code, implode("\n", $output));

        $config = [];
        include APPPATH.'config/extra/web/web_base_config.php';
        include APPPATH.'config/extra/web/web_route_config.php';
        foreach (['loggedInRedirect', 'noLoginRedirect'] as $key) {
            $class = explode('/', $config['platform_config'][$key])[0];
            // 화면은 web_route_config 나 자기 파일(resources/{class}.php)에 적는다
            $this->assertTrue(isset($config['route_config'][$class]) || is_file(APPPATH."config/extra/web/resources/{$class}.php"), $key);
            $this->assertFileExists(APPPATH.'controllers/web/'.ucfirst($class).'.php', $key);
        }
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

    /** 허용 목록 밖의 값은 동작하므로 화면에 알리지 않고, 틀린 설정은 알린다 (개발 환경만) */
    public function testScreenShowsOnlyRealIssues(): void
    {
        if((getenv('TEST_CI_ENV') ?: 'development') !== 'development') $this->markTestSkipped('개발 환경에서만 검사한다');
        $file = APPPATH.'config/extra/builder/builder_form_config.php';
        $source = file_get_contents($file);
        $screen = function (string $line) use ($file, $source): string {
            file_put_contents($file, $source."\n\$config['form_login_config'][0]".$line.";\n");
            return (new ApiClient())->request('GET', '/admin/auth/login')->body;
        };
        try {
            $this->assertStringNotContainsString('data-config-issues', $screen("['form_text'] = '<a href=\"/help\">help</a>'"));
            $this->assertStringContainsString('data-config-issues', $screen("['no_such_key'] = 1"));
        } finally {
            file_put_contents($file, $source);
        }
    }
}
