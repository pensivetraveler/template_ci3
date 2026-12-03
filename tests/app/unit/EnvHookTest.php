<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'hooks/MY_Hooks.php';

/**
 * MY_Hooks 의 .env 읽기·점검 허용 IP (histable-1, 2026-12-03)
 */
class EnvHookTest extends TestCase
{
    public function testBrokenEnvFileReportsError(): void
    {
        // 편집 중 일부만 저장된 파일처럼 문법이 깨지면 오류를 돌려줘야 loadEnv 가 503 으로 멈춘다(점검 모드가 꺼진 채 열리지 않음)
        $path = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($path, "SYSTEM_INSPECTION=true\nBROKEN LINE WITHOUT EQUALS\n");
        $error = MY_Hooks::loadEnvFile(new Symfony\Component\Dotenv\Dotenv(), $path);
        unlink($path);
        $this->assertNotNull($error);
    }

    public function testValidEnvFileLoads(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($path, "ENV_HOOK_TEST_VALUE=ok\n");
        $this->assertNull(MY_Hooks::loadEnvFile(new Symfony\Component\Dotenv\Dotenv(), $path));
        unlink($path);
        $this->assertSame('ok', $_ENV['ENV_HOOK_TEST_VALUE'] ?? null);
    }

    public function testAllowedIpsFormats(): void
    {
        $this->assertSame(['1.2.3.4', '5.6.7.8'], MY_Hooks::parseAllowedIps('["1.2.3.4","5.6.7.8"]'));
        // 따옴표 없이 적어 Dotenv 가 큰따옴표를 지운 값 — 전에는 json_decode 실패로 빈 목록(아무도 못 들어감)
        $this->assertSame(['1.2.3.4', '5.6.7.8'], MY_Hooks::parseAllowedIps('[1.2.3.4,5.6.7.8]'));
        $this->assertSame(['1.2.3.4', '5.6.7.8'], MY_Hooks::parseAllowedIps('1.2.3.4, 5.6.7.8'));
        $this->assertSame([], MY_Hooks::parseAllowedIps(''));
    }
}
