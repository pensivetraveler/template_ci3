<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Model_Common.php';

/**
 * 시각 빌더의 화면 초안. 화면 하나에 행 하나 (docs/builder/v6-visual-builder.md 3-4).
 * 저장과 버리기는 연 초안의 번호와 row_version 이 모두 같을 때만 한다. 버리고 새로 만든 초안의 row_version 은 다시 1 이라 번호도 본다
 */
class Model_Page_Draft extends Model_Common
{
    public string  $table = 'page_draft';
    public string  $identifier = 'draft_id';
    public array   $primaryKeyList = ['draft_id'];
    public array   $uniqueKeyList = [];
    public array   $notNullList = ['draft_id','platform','class','method','doc','base_hash','row_version'];
    public array   $nullList = [];
    public array   $strList = ['platform','class','method','doc','base_hash'];
    public array   $intList = ['draft_id','row_version'];
    public array   $fileList = [];

    public bool    $isAutoIncrement = true;
    public bool    $isCreatedDt = true;
    public bool    $isCreatedId = true;
    public bool    $isUpdatedDt = true;

    public function findScreen(string $platform, string $class, string $method): ?object
    {
        $row = $this->db->get_where($this->table, ['platform' => $platform, 'class' => $class, 'method' => $method])->row();
        // DB 비교는 대소문자를 가리지 않는다
        return $row && $row->class === $class && $row->method === $method ? $row : null;
    }

    /** 번호로 찾되 이 화면의 초안일 때만 */
    public function findDraft(int $draftId, string $platform, string $class, string $method): ?object
    {
        $row = $this->findScreen($platform, $class, $method);
        return $row && (int)$row->draft_id === $draftId ? $row : null;
    }

    /** 번호만으로 찾는다. 권한을 볼 화면이 없는 명령(module/cli page_apply)에서만 쓴다 */
    public function findById(int $draftId): ?object
    {
        return $this->db->get_where($this->table, ['draft_id' => $draftId])->row();
    }

    /** 화면의 첫 초안. 다른 사람이 먼저 만들었으면 덮지 않고 false */
    public function insertDraft(array $screen, string $doc, string $baseHash, int $userId): bool
    {
        $sql = $this->db->insert_string($this->table, $screen + ['doc' => $doc, 'base_hash' => $baseHash, 'row_version' => 1, 'created_dt' => date('Y-m-d H:i:s'), 'created_id' => $userId]);
        // 이미 있으면 아무것도 바꾸지 않는다(affected_rows 0). INSERT IGNORE 는 다른 오류까지 숨긴다
        return $this->db->query($sql.' ON DUPLICATE KEY UPDATE `draft_id` = `draft_id`') && $this->db->affected_rows() === 1;
    }

    /** @param string|null $baseHash 파일에 적용한 초안을 이어 고칠 때 지금 파일의 해시 */
    public function updateDraft(array $screen, int $draftId, int $rowVersion, string $doc, int $userId, ?string $baseHash = null): bool
    {
        return $this->db->set('row_version', 'row_version + 1', false)
            ->update($this->table, ($baseHash === null ? [] : ['base_hash' => $baseHash]) + ['doc' => $doc, 'updated_dt' => date('Y-m-d H:i:s'), 'updated_id' => $userId], $screen + ['draft_id' => $draftId, 'row_version' => $rowVersion])
            && $this->db->affected_rows() === 1;
    }

    public function deleteDraft(array $screen, int $draftId, int $rowVersion): bool
    {
        return $this->db->delete($this->table, $screen + ['draft_id' => $draftId, 'row_version' => $rowVersion]) && $this->db->affected_rows() === 1;
    }
}
