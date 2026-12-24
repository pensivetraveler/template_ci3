<?php
use PHPUnit\Framework\TestCase;

/**
 * 메일을 보내다 끊겨도 본문(재설정 링크)이 오류 문구에 남지 않는다. 문구는 tbl_log_email 에 저장된다 (빌더-207)
 */
class EmailDebugTest extends TestCase
{
    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testBodyIsNotKeptWhenSendingBreaks(): void
    {
        eval('function &get_instance() { static $ci; if (!$ci) $ci = (object)["lang" => new class { public function load() {} public function line($line) { return "$line: %s"; } }]; return $ci; }');
        require_once BASEPATH.'libraries/Email.php';
        require_once APPPATH.'libraries/MY_Email.php';

        $email = (new ReflectionClass('MY_Email'))->newInstanceWithoutConstructor();
        // 쓸 수 없는 연결 → fwrite 가 false
        $socket = new ReflectionProperty('CI_Email', '_smtp_connect');
        $socket->setAccessible(true);
        $socket->setValue($email, fopen('php://memory', 'r'));
        $send = new ReflectionMethod('CI_Email', '_send_data');
        $send->setAccessible(true);
        $this->assertFalse(@$send->invoke($email, 'https://site.test/auth/resetPassword?token=SECRET'));

        $message = $email->print_debugger([]);
        $this->assertStringContainsString('email_smtp_data_failure', $message);
        $this->assertStringNotContainsString('SECRET', $message);
    }
}
