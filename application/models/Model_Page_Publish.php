<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Model_Common.php';

/**
 * 시각 빌더에서 게시한 것. 화면마다 마지막 행이 지금 값이다 (docs/builder/v6-visual-builder.md 3-4).
 * 읽지 못하면(표가 없음 등) 예외를 낸다. 운영은 쿼리 오류가 화면에 나오지 않아(db_debug) 없는 것과 섞이면 "게시한 것이 없음"으로 답하게 된다.
 * 더하기만 한다. 행을 고치거나 지우는 함수는 만들지 않는다 - 되돌리기도 옛 내용을 새 행으로 더한다
 */
class Model_Page_Publish extends Model_Common
{
    public string  $table = 'page_publish';
    public string  $identifier = 'publish_id';
    public array   $primaryKeyList = ['publish_id'];
    public array   $uniqueKeyList = [];
    public array   $notNullList = ['publish_id','platform','class','method'];
    public array   $nullList = ['doc','memo'];
    public array   $strList = ['platform','class','method','doc','memo'];
    public array   $intList = ['publish_id'];
    public array   $fileList = [];

    public bool    $isAutoIncrement = true;
    public bool    $isCreatedDt = true;
    public bool    $isCreatedId = true;

    /**
     * 화면의 지금 게시. 없으면 null
     * @param array $screen ['platform' => , 'class' => , 'method' => ]
     * @param bool $isLocked 게시·되돌리기가 겹치지 않게 잡는다 (트랜잭션 안에서)
     */
    public function findLatest(array $screen, bool $isLocked = false): ?object
    {
        $this->whereScreen($screen);
        $sql = $this->db->order_by('publish_id', 'DESC')->limit(1)->get_compiled_select($this->table);
        return $this->readRow($this->db->query($sql.($isLocked ? ' FOR UPDATE' : '')));
    }

    /** 플랫폼의 화면마다 지금 게시. 설정에서 사라진 화면의 것도 있다. 화면 요청에서는 쓰지 않는다(module/cli page_overrides) */
    public function findAllLatest(string $platform): array
    {
        $table = $this->db->dbprefix($this->table);
        return $this->needResult($this->db->query("SELECT p.* FROM {$table} p JOIN (SELECT MAX(publish_id) AS publish_id FROM {$table} WHERE platform = ? GROUP BY BINARY class, BINARY method) latest ON latest.publish_id = p.publish_id ORDER BY p.class, p.method", [$platform]))->result();
    }

    /** 이 화면의 게시 하나. 다른 화면의 번호면 null */
    public function findVersion(array $screen, int $publishId): ?object
    {
        $this->whereScreen($screen);
        return $this->readRow($this->db->where('publish_id', $publishId)->get($this->table));
    }

    /** 이력. 새것부터. $before 는 앞쪽의 마지막 번호, 0 이면 처음부터 */
    public function findHistory(array $screen, int $before, int $limit): array
    {
        $this->whereScreen($screen, 'p.');
        if($before > 0) $this->db->where('p.publish_id <', $before);
        $result = $this->db->select('p.publish_id, p.doc, p.memo, p.created_dt, u.name')->from("{$this->table} p")->join('user u', 'u.user_id = p.created_id', 'left')
            ->order_by('p.publish_id', 'DESC')->limit($limit)->get();
        return $this->needResult($result)->result();
    }

    public function addVersion(array $screen, ?string $doc, ?string $memo, int $userId): bool
    {
        return (bool)$this->db->insert($this->table, $screen + ['doc' => $doc, 'memo' => $memo, 'created_dt' => date('Y-m-d H:i:s'), 'created_id' => $userId]);
    }

    /** DB 비교는 대소문자를 가리지 않는다. 앞의 조건은 색인을 쓰고 뒤의 조건이 글자 그대로인지 본다 */
    private function whereScreen(array $screen, string $prefix = ''): void
    {
        foreach ($screen as $name => $value) $this->db->where($prefix.$name, $value)->where("BINARY {$prefix}{$name} = ".$this->db->escape($value), null, false);
    }

    private function readRow($result): ?object
    {
        return $this->needResult($result)->row() ?: null;
    }

    private function needResult($result): CI_DB_result
    {
        if(!$result) throw new RuntimeException('tbl_page_publish cannot be read');
        return $result;
    }
}
