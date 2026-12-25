<?php
use PHPUnit\Framework\TestCase;

// log_message 가 설정 파일을 읽는다 (단위 시험 bootstrap 에는 ENVIRONMENT 가 없다)
defined('ENVIRONMENT') or define('ENVIRONMENT', 'testing');

/**
 * 커밋한 뒤로 미룬 일(afterCommit): 커밋되면 한 번 하고, 롤백·커밋 실패면 버리고, 거기서 난 오류는 결과를 바꾸지 않는다 (빌더-234 감사)
 */
class AfterCommitTest extends TestCase
{
    private function finish(bool $isCommitted, int $status, bool $isQueryOk = true): array
    {
        $api = (new ReflectionClass(MY_Controller_API::class))->newInstanceWithoutConstructor();
        $api->db = new class($isCommitted, $isQueryOk) {
            public bool $db_debug = true;
            private bool $isCommitted;
            private bool $isQueryOk;
            public function __construct(bool $isCommitted, bool $isQueryOk) { $this->isCommitted = $isCommitted; $this->isQueryOk = $isQueryOk; }
            public function trans_status() { return $this->isQueryOk; }
            public function trans_begin() { return true; }
            public function trans_commit() { return $this->isCommitted; }
            public function trans_rollback() { return true; }
        };
        $done = [];
        $call = Closure::bind(function (string $method, ...$args) { return $this->$method(...$args); }, $api, MY_Controller_API::class);
        $call('beginRequestTransaction');
        $call('afterCommit', function () { throw new RuntimeException('test'); });
        $call('afterCommit', function () use (&$done, $api) { $done[] = $api->db->db_debug; });
        $this->assertSame([], $done);
        $result = $call('finishRequestTransaction', $status);
        $this->assertTrue($api->db->db_debug);
        $count = count($done);
        $call('finishRequestTransaction', 200);
        $this->assertCount($count, $done, '두 번 하지 않음');
        $call('afterCommit', function () use (&$done) { $done[] = 'now'; });
        $this->assertSame('now', end($done), '트랜잭션이 없으면 바로');
        return [$result, array_slice($done, 0, $count)];
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testTasksRunOnlyAfterCommit(): void
    {
        require_once BASEPATH.'core/Controller.php';
        require_once APPPATH.'core/MY_Controller.php';

        $this->assertSame([true, [false]], $this->finish(true, 200));
        $this->assertSame([true, []], $this->finish(true, 422));
        $this->assertSame([false, []], $this->finish(false, 200));
        $this->assertSame([false, []], $this->finish(true, 200, false), '쿼리 실패');
    }
}
