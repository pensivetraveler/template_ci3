<?php
use PHPUnit\Framework\TestCase;

/**
 * REST 기본 설정에 쓸 수 있는 기본 계정·자동 허용 IP 가 없다 (v3.0 감사 1영역)
 */
class RestDefaultsTest extends TestCase
{
    public function testNoDefaultBasicLogin(): void
    {
        // rest_config.php 는 ENVIRONMENT 등 실행 환경이 있어야 읽혀 원문으로 본다
        $source = (string)file_get_contents(APPPATH.'config/extra/rest_config.php');
        $this->assertSame(1, preg_match("/^\\\$config\\['rest_valid_logins'\\]\\s*=\\s*\\[\\s*\\];/m", $source));
    }

    public function testWhitelistDoesNotAddZeroAddress(): void
    {
        $source = (string)file_get_contents(APPPATH.'traits/RestAuthTrait.php');
        $this->assertSame(0, preg_match("/array_push\\(\\\$whitelist[^;]*0\\.0\\.0\\.0/", $source));
    }
}
