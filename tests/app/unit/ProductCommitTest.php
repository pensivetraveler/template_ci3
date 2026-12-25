<?php
use PHPUnit\Framework\TestCase;

// log_message 가 설정 파일을 읽는다 (단위 시험 bootstrap 에는 ENVIRONMENT 가 없다)
defined('ENVIRONMENT') or define('ENVIRONMENT', 'testing');

/**
 * 상품 저장의 커밋이 실패하면 올린 이미지도 뺀 이미지도 지우지 않고 500 으로 답한다 (빌더-237).
 * 실제 DB 로는 커밋만 실패하게 할 수 없어 컨트롤러의 끝부분만 부른다
 */
class ProductCommitTest extends TestCase
{
    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testFilesStayWhenTheCommitFails(): void
    {
        define('INTERNAL_SERVER_ERROR', 5000);
        require_once BASEPATH.'core/Controller.php';
        require_once APPPATH.'core/MY_Controller.php';
        require_once APPPATH.'controllers/api/Products.php';

        eval('class ProductsProbe extends Products {
            public $db; public $load; public $storage;
            public function response($data = null, $http_code = null, $exit = true) { throw new DomainException("", $data["code"]); }
            public function run(int $status): int {
                $this->requestTransactionOpen = true;
                foreach (["uploadedPaths" => ["new.png"], "removedPaths" => ["old.png"]] as $name => $value) {
                    $property = new ReflectionProperty(Products::class, $name);
                    $property->setAccessible(true);
                    $property->setValue($this, $value);
                }
                try { $this->finishRequestTransaction($status); } catch (DomainException $end) { return $end->getCode(); }
                return $status;
            }
        }');

        $this->assertSame([5000, []], $this->finish(false, 200));
        $this->assertSame([200, ['old.png']], $this->finish(true, 200));
        $this->assertSame([422, ['new.png']], $this->finish(true, 422));
    }

    /** @return array [응답, 지운 파일] */
    private function finish(bool $isCommitted, int $status): array
    {
        $controller = (new ReflectionClass(ProductsProbe::class))->newInstanceWithoutConstructor();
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
        return [$controller->run($status), $controller->storage->deleted];
    }
}
