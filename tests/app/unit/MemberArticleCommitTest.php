<?php
use PHPUnit\Framework\TestCase;

// log_message 가 설정 파일을 읽는다 (단위 시험 bootstrap 에는 ENVIRONMENT 가 없다)
defined('ENVIRONMENT') or define('ENVIRONMENT', 'testing');

/**
 * 커밋이 실패하면 첨부 파일을 지우지 않는다 (빌더-226 감사). DB 가 되돌아가 글에 파일이 그대로 달려 있을 수 있다.
 * 실제 DB 로는 커밋만 실패하게 할 수 없어 컨트롤러의 끝부분만 부른다
 */
class MemberArticleCommitTest extends TestCase
{
    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testFilesStayWhenTheCommitFails(): void
    {
        define('DATA_EDITED', 2001);
        define('INTERNAL_SERVER_ERROR', 5000);
        require_once BASEPATH.'core/Controller.php';
        require_once APPPATH.'core/MY_Controller.php';
        require_once APPPATH.'controllers/api/MemberArticles.php';

        eval('class MemberArticlesProbe extends MemberArticles {
            public $db; public $load; public $storage;
            public function response($data = null, $http_code = null, $exit = true) { throw new DomainException("", $data["code"]); }
            public function run(): int {
                $this->requestTransactionOpen = true;
                $finish = new ReflectionMethod(MemberArticles::class, "finish");
                $finish->setAccessible(true);
                try { $finish->invoke($this, DATA_EDITED, "1", ["application/uploads/articles/old.txt"]); } catch (DomainException $end) { return $end->getCode(); }
            }
        }');

        $this->assertSame([5000, []], $this->finish(false));
        $this->assertSame([2001, ['application/uploads/articles/old.txt']], $this->finish(true));
    }

    /** @return array [응답 code, 지운 파일] */
    private function finish(bool $isCommitted): array
    {
        $controller = (new ReflectionClass(MemberArticlesProbe::class))->newInstanceWithoutConstructor();
        $controller->db = new class($isCommitted) {
            private bool $isCommitted;
            public function __construct(bool $isCommitted) { $this->isCommitted = $isCommitted; }
            public function trans_status(): bool { return true; }
            public function trans_commit(): bool { return $this->isCommitted; }
            public function trans_rollback(): bool { return true; }
        };
        $controller->load = new class { public function library(): void {} };
        $controller->storage = new class {
            public array $deleted = [];
            public function keyFromUri(string $path): string { return $path; }
            public function delete(string $key): bool { $this->deleted[] = $key; return true; }
        };
        return [$controller->run(), $controller->storage->deleted];
    }
}
