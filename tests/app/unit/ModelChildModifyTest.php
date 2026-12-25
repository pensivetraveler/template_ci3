<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'traits/BuilderApiCrudTrait.php';
if (!class_exists('RestController')) {
    class RestController { const HTTP_BAD_REQUEST = 400; const HTTP_UNPROCESSABLE_ENTITY = 422; }
}

/**
 * Model_Child(메인 행 뒤에 저장하는 자식 표)의 등록·수정·삭제 경로 (template-ci3-40: 쓰는 엔티티가 없어 미검증이던 경로).
 * 실제 화면 설정 없이 임시 메인·자식 모델로 파이프라인이 각 표에 무엇을 보내는지 본다.
 */
class ModelChildModifyTest extends TestCase
{
    /** 메인 표: 자동 증가 company_id */
    private function mainModel(array $row)
    {
        return new class($row) {
            public string $table = 'company';
            public string $identifier = 'company_id';
            public array $primaryKeyList = ['company_id'];
            public array $uniqueKeyList = [];
            public array $foreignKeyList = [];
            public array $notNullList = ['company_id', 'name'];
            public array $nullList = [];
            public array $strList = ['name'];
            public array $intList = ['company_id'];
            public array $multilineList = [];
            public bool $isAutoIncrement = true;
            public bool $isDelYn = false;
            public bool $isUseYn = false;
            public array $writes = [];
            private array $row;
            public function __construct(array $row) { $this->row = $row; }
            public function getDataWhere($select, $where) { return (object)$this->row; }
            public function addData($set, $bool) { $this->writes[] = ['add', $set]; return 7; }
            public function modData($set, $where, $bool) { $this->writes[] = ['mod', $set, $where]; return true; }
            public function delData($where, $bool) { $this->writes[] = ['del', $where]; return true; }
        };
    }

    /**
     * 자식 표: company_id 로 메인을 가리킨다.
     * $autoIncrement=false 면 1:1 확장 표(PK = company_id), true 면 자기 키(detail_id)를 따로 가진 표
     */
    private function childModel(bool $autoIncrement)
    {
        return new class($autoIncrement) {
            public string $table = 'company_detail';
            public string $identifier;
            public array $primaryKeyList;
            public array $uniqueKeyList = [];
            public array $foreignKeyList = ['company_id' => ['table' => 'company', 'column' => 'company_id', 'model' => 'Model_Company']];
            public array $notNullList;
            public array $nullList = ['memo'];
            public array $strList = ['memo'];
            public array $intList;
            public array $multilineList = ['memo'];
            public bool $isAutoIncrement;
            public bool $isDelYn = false;
            public bool $isUseYn = false;
            public array $writes = [];
            public function __construct(bool $ai)
            {
                $this->isAutoIncrement = $ai;
                $this->identifier = $ai ? 'detail_id' : 'company_id';
                $this->primaryKeyList = [$this->identifier];
                $this->notNullList = $ai ? ['detail_id', 'company_id'] : ['company_id'];
                $this->intList = $this->notNullList;
            }
            public function addData($set, $bool) { $this->writes[] = ['add', $set]; return 30; }
            public function modData($set, $where, $bool) { $this->writes[] = ['mod', $set, $where]; return true; }
            public function delData($where, $bool) { $this->writes[] = ['del', $where]; return true; }
        };
    }

    private function api($main, $child)
    {
        $api = new class {
            use BuilderApiCrudTrait;
            public array $formConfig = [];
            public array $idData = [];
            public $Model;
            public $Model_Child;
            public function modify(array $dto) { return $this->executeModify(null, $dto, false); }
            public function add(array $dto) { return $this->executeAdd($dto, false); }
            public function remove() { return $this->executeRemove(null, [], false); }
            protected function responseError($error, $data = [], $status = null) { throw new RuntimeException($error['msg'].' '.json_encode($error['param'])); }
            protected function response($data, $status = null) { throw new RuntimeException('response '.json_encode($data)); }
            protected function keyNotExist() { throw new RuntimeException('keyNotExist'); }
        };
        $api->Model = $main;
        $api->Model_Child = $child;
        return $api;
    }

    public function testAddFillsChildForeignKeyFromMain(): void
    {
        $main = $this->mainModel([]);
        $child = $this->childModel(true);
        $this->api($main, $child)->add(['name' => '회사', 'memo' => "첫 줄\r\n둘째 줄"]);

        $this->assertSame([['add', ['name' => '회사']]], $main->writes);
        $this->assertSame([['add', ['memo' => "첫 줄\n둘째 줄", 'company_id' => 7]]], $child->writes, '메인이 만든 company_id 가 자식 표에 들어감');
    }

    public function testModifyOneToOneChildUsesMainRowKey(): void
    {
        $main = $this->mainModel(['company_id' => 7, 'name' => '회사']);
        $child = $this->childModel(false);
        $api = $this->api($main, $child);
        $api->idData = ['company_id' => 7];

        // 본문의 company_id(남의 행)는 무시하고 메인 행이 가리키는 자식 행만 고친다
        $api->modify(['company_id' => 99, 'name' => '바꿈', 'memo' => '메모']);

        $this->assertSame([['mod', ['name' => '바꿈'], ['company_id' => 7]]], $main->writes);
        $this->assertSame([['mod', ['memo' => '메모'], ['company_id' => 7]]], $child->writes);
    }

    public function testRemoveOneToOneChildFirst(): void
    {
        $main = $this->mainModel(['company_id' => 7, 'name' => '회사']);
        $child = $this->childModel(false);
        $api = $this->api($main, $child);
        $api->idData = ['company_id' => 7];
        $api->remove();

        $this->assertSame([['del', ['company_id' => 7]]], $child->writes);
        $this->assertSame([['del', ['company_id' => 7]]], $main->writes);
    }

    /**
     * 자식 표가 자기 자동 증가 키를 가지면 메인 행(SELECT company)에는 그 키가 없어 수정 대상을 정하지 못한다.
     * 지금은 400(식별자 없음)으로 멈춘다 — 본문 키로 엉뚱한 행을 고치지 않는 것까지가 보장 범위.
     */
    public function testModifyAutoIncrementChildWithoutJoinStops(): void
    {
        $main = $this->mainModel(['company_id' => 7, 'name' => '회사']);
        $child = $this->childModel(true);
        $api = $this->api($main, $child);
        $api->idData = ['company_id' => 7];

        try {
            $api->modify(['name' => '바꿈', 'memo' => '메모', 'detail_id' => 31]);
            $this->fail('식별자 없이 자식 표를 수정하면 안 됨');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Identifier value is missing', $e->getMessage());
        }
        $this->assertSame([], $child->writes, '본문의 detail_id 로 다른 자식 행을 고치지 않음');
    }

    /**
     * 자식 표가 자기 AI 키를 가지고 메인 행에 그 키가 없어도(join 없음), 삭제는 메인을 가리키는 FK 로 자식 행을 모두 지운다
     * (사용자 결정 2026-12-03 — 전에는 자식 행을 건너뛰어 남았다)
     */
    public function testRemoveAutoIncrementChildByForeignKey(): void
    {
        $main = $this->mainModel(['company_id' => 7, 'name' => '회사']);
        $child = $this->childModel(true);
        $api = $this->api($main, $child);
        $api->idData = ['company_id' => 7];
        $api->remove();

        $this->assertSame([['del', ['company_id' => 7]]], $child->writes, '자식 행은 FK company_id 로');
        $this->assertSame([['del', ['company_id' => 7]]], $main->writes);
    }

    public function testRemoveAutoIncrementChildJoinedStillUsesForeignKey(): void
    {
        // join 으로 detail_id 가 있어도 그 한 행이 아니라 메인에 딸린 자식 행 전부
        $main = $this->mainModel(['company_id' => 7, 'name' => '회사', 'detail_id' => 30]);
        $child = $this->childModel(true);
        $api = $this->api($main, $child);
        $api->idData = ['company_id' => 7];
        $api->remove();

        $this->assertSame([['del', ['company_id' => 7]]], $child->writes);
    }

    public function testRemoveCompositeForeignKeyWithMissingValueDoesNotNarrow(): void
    {
        // 자식이 (tenant_id, company_id) 로 메인을 가리키는데 메인 행에 tenant_id 가 없으면,
        // company_id 만으로(또는 tenant_id 만으로) 지우지 않고 식별자 방식으로 돌아간다 (v3.1 감사)
        $main = $this->mainModel(['company_id' => 7, 'name' => '회사', 'detail_id' => 30]);
        $main->primaryKeyList = ['tenant_id', 'company_id'];
        $child = $this->childModel(true);
        $child->foreignKeyList = [
            'tenant_id'  => ['table' => 'company', 'column' => 'tenant_id'],
            'company_id' => ['table' => 'company', 'column' => 'company_id'],
        ];
        $api = $this->api($main, $child);
        $api->idData = ['company_id' => 7];
        $api->remove();

        $this->assertSame([['del', ['detail_id' => 30]]], $child->writes);
    }

    /**
     * 메인 PK 를 가리키는 FK 가 둘(소유 company_id, 다른 뜻 ref_company_id)이면 이름이 같은 company_id 만 소유로 본다.
     * 'owner' => true 로 명시하면 그 FK 로 지운다 (v3.1 감사·재감사)
     */
    public function testRemoveAmbiguousForeignKeysNeedOwner(): void
    {
        $fks = [
            'company_id'     => ['table' => 'company', 'column' => 'company_id'],
            'ref_company_id' => ['table' => 'company', 'column' => 'company_id'],
        ];
        $main = $this->mainModel(['company_id' => 7, 'name' => '회사', 'detail_id' => 30]);
        $child = $this->childModel(true);
        $child->foreignKeyList = $fks;
        $api = $this->api($main, $child);
        $api->idData = ['company_id' => 7];
        $api->remove();
        $this->assertSame([['del', ['company_id' => 7]]], $child->writes, '표시가 없으면 메인 키와 이름이 같은 FK(company_id)만 소유');

        $fks['company_id']['owner'] = true;
        $main = $this->mainModel(['company_id' => 7, 'name' => '회사']);
        $child = $this->childModel(true);
        $child->foreignKeyList = $fks;
        $api = $this->api($main, $child);
        $api->idData = ['company_id' => 7];
        $api->remove();
        $this->assertSame([['del', ['company_id' => 7]]], $child->writes, 'owner 로 명시한 FK');
    }

    public function testRemoveNeedsOwnerForDifferentlyNamedForeignKey(): void
    {
        // AI 자식에 이름이 다른 FK 하나(recommender 같은 뜻일 수 있음)만 있으면 FK 로 지우지 않는다 (v3.1 재감사)
        $main = $this->mainModel(['company_id' => 7, 'name' => '회사', 'detail_id' => 30]);
        $child = $this->childModel(true);
        $child->foreignKeyList = ['ref_company_id' => ['table' => 'company', 'column' => 'company_id']];
        $api = $this->api($main, $child);
        $api->idData = ['company_id' => 7];
        $api->remove();
        $this->assertSame([['del', ['detail_id' => 30]]], $child->writes);
    }

    public function testRemoveOwnerMustCoverCompositeKey(): void
    {
        // 메인 PK 가 (tenant_id, company_id) 인데 owner 가 company_id 하나뿐이면 FK 로 지우지 않는다 (v3.1 재감사)
        $main = $this->mainModel(['tenant_id' => 1, 'company_id' => 7, 'name' => '회사', 'detail_id' => 30]);
        $main->primaryKeyList = ['tenant_id', 'company_id'];
        $child = $this->childModel(true);
        $child->foreignKeyList = [
            'tenant_id'  => ['table' => 'company', 'column' => 'tenant_id'],
            'company_id' => ['table' => 'company', 'column' => 'company_id', 'owner' => true],
        ];
        $api = $this->api($main, $child);
        $api->idData = ['company_id' => 7];
        $api->remove();
        $this->assertSame([['del', ['detail_id' => 30]]], $child->writes);

        $child = $this->childModel(true);
        $child->foreignKeyList = [
            'tenant_id'  => ['table' => 'company', 'column' => 'tenant_id', 'owner' => true],
            'company_id' => ['table' => 'company', 'column' => 'company_id', 'owner' => true],
        ];
        $main = $this->mainModel(['tenant_id' => 1, 'company_id' => 7, 'name' => '회사']);
        $main->primaryKeyList = ['tenant_id', 'company_id'];
        $api = $this->api($main, $child);
        $api->idData = ['company_id' => 7];
        $api->remove();
        $this->assertSame([['del', ['tenant_id' => 1, 'company_id' => 7]]], $child->writes, '둘 다 owner 면 둘 다로');
    }

    public function testRemoveOneToOneChildIgnoresNonOwnerForeignKey(): void
    {
        // 1:1 확장 표(PK = company_id)에 다른 뜻의 FK(ref_company_id → company.company_id)만 선언돼 있어도 PK 로 지운다
        $main = $this->mainModel(['company_id' => 7, 'name' => '회사']);
        $child = $this->childModel(false);
        $child->foreignKeyList = ['ref_company_id' => ['table' => 'company', 'column' => 'company_id']];
        $api = $this->api($main, $child);
        $api->idData = ['company_id' => 7];
        $api->remove();

        $this->assertSame([['del', ['company_id' => 7]]], $child->writes);
    }

    public function testModifyAutoIncrementChildJoinedIntoMainRow(): void
    {
        // 메인 모델 getData 가 자식 표를 join 해 detail_id 를 같이 돌려주는 경우
        $main = $this->mainModel(['company_id' => 7, 'name' => '회사', 'detail_id' => 30]);
        $child = $this->childModel(true);
        $api = $this->api($main, $child);
        $api->idData = ['company_id' => 7];
        $api->modify(['name' => '바꿈', 'memo' => '메모', 'detail_id' => 31, 'company_id' => 99]);

        $this->assertSame([['mod', ['memo' => '메모'], ['detail_id' => 30]]], $child->writes, '본문 detail_id·company_id 는 무시, 앞 모델 키는 SET 에서 뺌');
    }
}
