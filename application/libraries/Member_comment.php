<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 게시글 댓글의 판정과 조회 (docs/builder/components.md 7-19). 화면(web/Board)과 API(api/MemberComments)가 함께 쓴다.
 * 글이 보이는지는 Public_reader 가, 댓글을 여는지는 tbl_board.comment_access 가 정한다. 내용은 글자다 — 화면이 이스케이프한다
 */
class Member_comment
{
    public const MAX_CONTENT = 1000;
    /** 한 쪽에 보이는 댓글과 답글의 수 */
    public const PAGE_SIZE = 50;

    /** @var CI_Controller */
    protected $CI;

    public function __construct()
    {
        $this->CI =& get_instance();
        $this->CI->load->library('member_article', null, 'memberArticle');
    }

    /** 이 글의 댓글: 'none' 보이지 않음(글이 보이지 않을 때도) | 'read' 보이기만 | 'member' 회원이 씀. 보는 사람은 publicReader->setMember() 로 정한다 */
    public function getAccess($articleId): string
    {
        $article = $this->CI->publicReader->getRecord('articles', $articleId);
        if($article === null) return 'none';
        $access = $this->query("SELECT comment_access FROM {$this->table('board')} WHERE board_id = ?", [$article['board_id']])[0]['comment_access'] ?? '';
        return in_array($access, ['read', 'member'], true) ? $access : 'none';
    }

    /** 회원이 이 글에 댓글을 쓸 수 있는지. 로그인을 확인한 뒤에만 부른다 */
    public function isWritable($articleId): bool
    {
        $this->CI->publicReader->setMember(true);
        return $this->getAccess($articleId) === 'member';
    }

    /** 회원에게 이 글의 댓글이 보이는지. 보이면 쓰기를 닫았어도 자기 댓글을 지울 수 있다. 로그인을 확인한 뒤에만 부른다 */
    public function isReadable($articleId): bool
    {
        $this->CI->publicReader->setMember(true);
        return $this->getAccess($articleId) !== 'none';
    }

    /**
     * 고치거나 지울 자기 댓글과 그 글을 판정부터 저장까지 잠그고 글 번호를 돌려준다(없거나 남의 것이면 null). 요청의 첫 조회여야 한다(Member_article::lock).
     * 차례는 회원 → 댓글(공유) → 글 → 게시판. 답글 쓰기는 글을 잠근 뒤 부모 댓글을 공유로 잠그므로 서로 막지 않는다.
     * 남의 요청은 글을 기다리지 않는다. 댓글을 잠근 채 기다리면 글을 잠근 주인의 저장과 교착된다
     */
    public function lockComment($userId, $commentId): ?string
    {
        $this->CI->memberArticle->lock($userId, null);
        $commentId = Public_reader::parseKey($commentId, true);
        $row = $commentId === null ? null : $this->query("SELECT article_id, created_id FROM {$this->table('comment')} WHERE comment_id = ? LOCK IN SHARE MODE", [$commentId])[0] ?? null;
        if($row === null || (string)$row['created_id'] !== (string)$userId) return null;
        $this->CI->memberArticle->lock($userId, (string)$row['article_id']);
        return (string)$row['article_id'];
    }

    /** 이 회원이 쓴, 지금 화면에 보이는 댓글인지. 글은 따로 isWritable()·isReadable() 로 본다 */
    public function isOwn(string $articleId, string $commentId, $userId): bool
    {
        [$from, $binds] = $this->getVisible($articleId);
        return count($this->query("SELECT c.comment_id {$from} AND c.comment_id = ? AND c.created_id = ? AND c.del_yn = 'N'", array_merge($binds, [$commentId, (string)$userId]))) > 0;
    }

    /** 답글을 달 수 있는 댓글이면 번호, 아니면 null: 같은 글의 지워지지 않은 댓글이고 그 자신이 답글이 아니다. 저장할 때까지 지워지지 않게 잠근다 */
    public function findParent(string $articleId, $commentId): ?string
    {
        $commentId = Public_reader::parseKey($commentId, true);
        if($commentId === null) return null;
        $rows = $this->query("SELECT comment_id FROM {$this->table('comment')} WHERE comment_id = ? AND article_id = ? AND parent_id = 0 AND del_yn = 'N' LOCK IN SHARE MODE", [$commentId, $articleId]);
        return count($rows) ? $commentId : null;
    }

    /** 조금 전에 같은 회원이 같은 자리에 쓴 똑같은 댓글의 번호. 이중 제출이면 새로 만들지 않고 이것을 돌려준다 */
    public function findRepeated($userId, string $articleId, string $parentId, string $content): ?string
    {
        $rows = $this->query("SELECT comment_id FROM {$this->table('comment')} WHERE article_id = ? AND parent_id = ? AND created_id = ? AND del_yn = 'N' AND created_dt >= ? AND BINARY content = ? ORDER BY comment_id DESC LIMIT 1",
            [$articleId, $parentId, (string)$userId, date('Y-m-d H:i:s', time() - 60), $content]);
        return isset($rows[0]) ? (string)$rows[0]['comment_id'] : null;
    }

    /**
     * 댓글의 한 쪽. 쓴 차례로, 답글은 그 댓글 바로 뒤에. 댓글과 답글을 함께 세어 나누므로 답글이 아무리 많아도 한 쪽은 PAGE_SIZE 줄이다.
     * 답글로 시작하는 쪽에는 그 댓글을 앞에 한 번 더 보인다
     * @param string|null $userId 보는 회원(isMine). 비로그인이면 null
     * @param mixed $page 요청의 쪽 번호. 끝을 넘으면 마지막 쪽(지워서 쪽이 줄었을 때)
     * @param mixed $commentId 요청의 댓글 번호. 보이는 댓글이면 그것이 있는 쪽을 연다
     * @return array {count, page, pages, threads: [댓글 + {replies: [댓글]}]}. 댓글 {id, isDeleted, author, created_dt, content, isMine}, 지운 댓글은 앞의 둘뿐
     */
    public function getPage(string $articleId, ?string $userId, $page = null, $commentId = null): array
    {
        [$from, $binds] = $this->getVisible($articleId);
        $counts = $this->query("SELECT COUNT(*) AS total, COALESCE(SUM(c.del_yn = 'N'), 0) AS live {$from}", $binds)[0];
        $pages = max(1, (int)ceil((int)$counts['total'] / self::PAGE_SIZE));
        $page = min($pages, $this->findPage($articleId, $commentId) ?? Public_reader::parsePage($page));

        $rows = [];
        if((int)$counts['total'] > 0) {
            $rows = $this->getRows("{$from} ORDER BY {$this->root()}, c.parent_id, c.comment_id LIMIT ".(($page - 1) * self::PAGE_SIZE).', '.self::PAGE_SIZE, $binds);
            if(count($rows) && (int)$rows[0]['parent_id'] > 0) $rows = array_merge($this->getRows("{$from} AND c.comment_id = ?", array_merge($binds, [(string)$rows[0]['parent_id']])), $rows);
        }

        $threads = [];
        foreach ($rows as $row) {
            $comment = $this->toComment($row, $userId);
            if((int)$row['parent_id'] === 0) $threads[(string)$row['comment_id']] = $comment + ['replies' => []];
            elseif(isset($threads[(string)$row['parent_id']])) $threads[(string)$row['parent_id']]['replies'][] = $comment;
        }
        return ['count' => (int)$counts['live'], 'page' => $page, 'pages' => $pages, 'threads' => array_values($threads)];
    }

    /** 저장하고 보일 글자. 줄바꿈은 남기고 제어 문자와 글자 방향을 뒤집는 문자를 뺀다. 빈 줄은 하나까지. 깨진 글자는 '' */
    public static function cleanContent(string $value): string
    {
        if(!mb_check_encoding($value, 'UTF-8')) return '';
        $value = preg_replace(Member_article::DIRECTION_MARKS, '', $value);
        $value = preg_replace('/\r\n?|[\x{85}\x{2028}\x{2029}]/u', "\n", $value);
        $lines = array_map('rtrim', explode("\n", preg_replace('/[^\P{Cc}\n]/u', ' ', $value)));
        $kept = [];
        foreach ($lines as $line) if($line !== '' || (count($kept) && end($kept) !== '')) $kept[] = $line;
        return trim(implode("\n", $kept));
    }

    /** 댓글이 있는 쪽. 이 글에 보이는 댓글이 아니면 null */
    private function findPage(string $articleId, $commentId): ?int
    {
        $commentId = Public_reader::parseKey($commentId, true);
        if($commentId === null) return null;
        [$from, $binds] = $this->getVisible($articleId);
        $row = $this->query("SELECT c.comment_id, c.parent_id {$from} AND c.comment_id = ?", array_merge($binds, [$commentId]))[0] ?? null;
        if($row === null) return null;

        // DB 가 돌려준 번호다. 계산한 값과 견주므로 글자가 아니라 숫자로 넣는다
        $id = (int)$row['comment_id'];
        $parentId = (int)$row['parent_id'];
        $root = $parentId ?: $id;
        $before = $this->query("SELECT COUNT(*) AS cnt {$from} AND ({$this->root()} < ? OR ({$this->root()} = ? AND (c.parent_id < ? OR (c.parent_id = ? AND c.comment_id < ?))))", array_merge($binds, [$root, $root, $parentId, $parentId, $id]));
        return intdiv((int)$before[0]['cnt'], self::PAGE_SIZE) + 1;
    }

    /**
     * 화면에 보이는 줄 [FROM … WHERE …, 값]: 지우지 않은 댓글, 보이는 답글이 남은 지운 댓글, 지우지 않은 답글.
     * 부모가 없거나 다른 글의 것이거나 답글인 답글은 관리자 화면처럼 보이지 않는다
     */
    private function getVisible(string $articleId): array
    {
        $table = $this->table('comment');
        return ["FROM {$table} c LEFT JOIN {$table} p ON p.comment_id = c.parent_id AND p.article_id = c.article_id AND p.parent_id = 0"
            ." WHERE c.article_id = ? AND ((c.parent_id = 0 AND (c.del_yn = 'N' OR EXISTS (SELECT 1 FROM {$table} r WHERE r.article_id = c.article_id AND r.parent_id = c.comment_id AND r.del_yn = 'N')))"
            ." OR (c.parent_id > 0 AND c.del_yn = 'N' AND p.comment_id IS NOT NULL))", [$articleId]];
    }

    /** 답글이면 부모, 아니면 자기 번호 */
    private function root(): string
    {
        return 'IF(c.parent_id = 0, c.comment_id, c.parent_id)';
    }

    /** 쪽을 고른 다음에 이름을 붙인다. 회원 표를 모든 댓글과 잇지 않게 */
    private function getRows(string $from, array $binds): array
    {
        $rows = $this->query("SELECT c.comment_id, c.parent_id, c.content, c.del_yn, c.created_dt, c.created_id {$from}", $binds);
        $ids = array_values(array_unique(array_map('strval', array_column($rows, 'created_id'))));
        $users = count($ids) ? array_column($this->query("SELECT user_id, user_cd, name, withdraw_yn, del_yn FROM {$this->table('user')} WHERE user_id IN (".implode(', ', array_fill(0, count($ids), '?')).')', $ids), null, 'user_id') : [];
        foreach ($rows as &$row) $row['user'] = $users[$row['created_id']] ?? null;
        return $rows;
    }

    /** 화면에 넘기는 값. 지운 댓글의 내용·이름과 회원 번호는 여기서 끝난다 */
    private function toComment(array $row, ?string $userId): array
    {
        $comment = ['id' => (string)$row['comment_id'], 'isDeleted' => $row['del_yn'] !== 'N'];
        return $comment['isDeleted'] ? $comment : $comment + [
            'author' => $this->CI->memberArticle->getUserLabel($row['user']),
            'created_dt' => (string)$row['created_dt'],
            'content' => self::cleanContent((string)$row['content']),
            'isMine' => $userId !== null && (string)$row['created_id'] === $userId,
        ];
    }

    private function table(string $name): string
    {
        return $this->CI->db->escape_identifiers($this->CI->db->dbprefix($name));
    }

    /** 실패를 "없음"으로 답하지 않는다 (Member_article::query) */
    private function query(string $sql, array $binds): array
    {
        $result = $this->CI->db->query($sql, $binds);
        if(!$result) throw new RuntimeException('Member_comment: query failed');
        return $result->result_array();
    }
}
