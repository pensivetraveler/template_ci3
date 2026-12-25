<?php
use PHPUnit\Framework\TestCase;

/**
 * resource_check 가 틀린 입력에서 멈추거나 통과로 답하지 않는다 (빌더-273·275)
 */
class ResourceCheckFailureTest extends TestCase
{
    private static function runCheck(string $flag): array
    {
        exec('cd '.escapeshellarg(FCPATH).' && DB_DATABASE='.escapeshellarg((string)getenv('TEST_DB_NAME')).' php index.php module/cli resource_check '.escapeshellarg($flag).' 2>&1', $output, $code);
        return [$code, implode("\n", $output)];
    }

    public function testUnknownPlatformFails(): void
    {
        // builder 는 설정 폴더만 있고 화면이 없다
        foreach (['nope', 'builder', '..'] as $flag) {
            [$code, $output] = self::runCheck($flag);
            $this->assertSame(1, $code, $output);
            $this->assertStringContainsString('no such platform', $output);
        }
    }

    /** 통합형 파일이 예외·문법 오류를 내거나 분할형과 겹쳐도 그 파일만 알리고 나머지를 검사한다 */
    public function testBrokenMergedFilesAreReported(): void
    {
        $dir = APPPATH.'config/extra/admin/resources';
        $isNewDir = !is_dir($dir);
        if ($isNewDir) mkdir($dir);
        $files = [
            'zzThrows' => "<?php throw new RuntimeException('zz boom');",
            'zzSyntax' => '<?php return [',
            'administrators' => "<?php return ['form' => [['field' => 'zz']]];",
            'zzNav' => "<?php return ['nav' => ['title' => 'zz']];",
        ];
        try {
            foreach ($files as $class => $source) {
                $this->assertFileDoesNotExist("$dir/$class.php");
                file_put_contents("$dir/$class.php", $source);
            }
            [$code, $output] = self::runCheck('admin');
        } finally {
            foreach ($files as $class => $source) @unlink("$dir/$class.php");
            if ($isNewDir) rmdir($dir);
        }

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('zz boom', $output);
        $this->assertStringContainsString('zzSyntax', $output);
        $this->assertMatchesRegularExpression('/administrators.*also defined in split config/', $output);
        $this->assertMatchesRegularExpression('/zzNav.*has no route_config entry/', $output, '메뉴 검사까지 가야 함');
    }
}
