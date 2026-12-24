<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 회원이 쓰는 게시글의 판정 (docs/builder/components.md 7-19). 화면(web/Board)과 API(api/MemberArticles)가 함께 쓴다.
 * 읽을 수 있는지는 Public_reader 가 정하고, 여기서는 쓰기(tbl_board.write_access)와 글쓴이만 더 본다. 못 쓰는 것은 모두 null → 같은 404.
 * 로그인을 확인한 뒤에만 부른다
 */
class Member_article
{
    public const MAX_SUBJECT = 300;
    public const MAX_CONTENT = 100000;
    /** 게시판에 첨부 한도(attach_max)가 없을 때. 관리자는 제한이 없지만 회원은 있다 */
    public const DEFAULT_ATTACH_MAX = 10;
    /** 글자 방향을 뒤집는 문자 */
    public const DIRECTION_MARKS = '/[\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';
    /** 업로드 설정에서 허용해도 회원에게는 받지 않는 형식: 브라우저나 서버가 실행하는 것 */
    private const CLOSED_TYPES = ['svg', 'svgz', 'htm', 'html', 'xhtml', 'xht', 'shtml', 'xml', 'xsl', 'swf', 'js', 'mjs', 'css', 'php', 'php3', 'php4', 'php5', 'php7', 'phtml', 'phar', 'phps', 'cgi', 'pl', 'py', 'asp', 'aspx', 'jsp', 'htaccess', 'exe', 'msi', 'bat', 'cmd', 'com', 'scr', 'vbs', 'ps1', 'sh', 'jar', 'hta', 'lnk'];

    /** @var CI_Controller */
    protected $CI;

    public function __construct()
    {
        $this->CI =& get_instance();
        $this->CI->load->library('public_reader', null, 'publicReader');
    }

    /** 회원이 글을 쓸 수 있는 게시판 {board_id, board_name, attach_max}. 읽기와 쓰기가 둘 다 열려 있어야 한다 */
    public function getWritableBoard($boardId): ?array
    {
        $this->CI->publicReader->setMember(true);
        $board = $this->CI->publicReader->getRecord('boards', $boardId);
        if($board === null) return null;
        $row = $this->query("SELECT attach_max FROM {$this->table('board')} WHERE board_id = ? AND write_access = 'member'", [$board['board_id']])[0] ?? null;
        if($row === null) return null;
        return ['board_id' => (string)$board['board_id'], 'board_name' => (string)$board['board_name'], 'attach_max' => (int)$row['attach_max'] ?: self::DEFAULT_ATTACH_MAX];
    }

    /** 지금 보이는 자기 글 {article_id, board_id, subject, content}. 지울 수 있다(쓰기를 닫은 게시판에서도). 남의 글·닫힌 글·지운 글·읽기를 닫은 게시판은 null */
    public function getOwnArticle($articleId, $userId): ?array
    {
        $this->CI->publicReader->setMember(true);
        $article = $this->CI->publicReader->getRecord('articles', $articleId);
        if($article === null) return null;
        $isOwn = count($this->query("SELECT article_id FROM {$this->table('article')} WHERE article_id = ? AND created_id = ?", [$article['article_id'], (string)$userId])) > 0;
        return $isOwn ? $article : null;
    }

    /** 고칠 수 있는 자기 글 {getOwnArticle() 의 것, board}. 쓰기가 열려 있어야 하고, 관리자 등급의 글은 회원 편집기가 그대로 담을 수 있어야 한다 */
    public function getEditableArticle($articleId, $userId): ?array
    {
        $article = $this->getOwnArticle($articleId, $userId);
        $board = $article === null ? null : $this->getWritableBoard((string)$article['board_id']);
        if($board === null) return null;
        // 관리자 화면에서 넣은 색·이미지·정렬이 저장할 때 사라지지 않게. 그런 글은 관리자 화면에서 고친다
        if(!self::fitsMemberEditor((string)$article['content']) && $this->getAuthor((string)$article['article_id'])['isAdmin']) return null;
        return $article + ['board' => $board];
    }

    /** 본문에 회원 편집기(board.js 의 formats)가 담는 서식만 있는지. 정화한 결과의 글자와 속성 값의 < 는 모두 &lt; 다 */
    public static function fitsMemberEditor(string $html): bool
    {
        $html = sanitize_rich_html($html);
        if(preg_match('~<(?!/|(?:p|br|strong|b|em|i|u|s|strike|h[2-4]|ul|ol|li|blockquote)\s*/?>|a (?![^>]*="data:))~', $html)) return false;
        // 편집기는 목록·인용 안의 목록·제목·인용을 한 겹으로 편다
        $block = '(?:[uo]l|h[2-4]|blockquote)>';
        return preg_match("~<(?:li|blockquote)>(?:[^<]++|<(?!/(?:li|blockquote)>|{$block}))*+<{$block}~", $html) === 0;
    }

    /**
     * 판정부터 저장까지 글과 게시판이 바뀌지 않게 잠근다. 요청 트랜잭션의 첫 조회여야 한다 — 그 뒤의 조회가 잠근 다음의 상태를 본다.
     * 회원 행을 먼저 잠가 같은 회원의 요청은 차례로 처리된다(두 번 누르기)
     */
    public function lock($userId, ?string $articleId, ?string $boardId = null): void
    {
        $this->query("SELECT user_id FROM {$this->table('user')} WHERE user_id = ? FOR UPDATE", [(string)$userId]);
        if($articleId !== null) $boardId = $this->query("SELECT board_id FROM {$this->table('article')} WHERE article_id = ? FOR UPDATE", [$articleId])[0]['board_id'] ?? null;
        if($boardId !== null) $this->query("SELECT board_id FROM {$this->table('board')} WHERE board_id = ? LOCK IN SHARE MODE", [(string)$boardId]);
    }

    /**
     * 조금 전에 같은 회원이 같은 게시판에 올린 똑같은 글(제목·본문·첨부 이름)의 번호. 이중 제출이면 새로 만들지 않고 이것을 돌려준다
     * @param string[] $fileNames
     */
    public function findRepeated($userId, string $boardId, string $subject, string $content, array $fileNames): ?string
    {
        $rows = $this->query("SELECT article_id FROM {$this->table('article')} WHERE created_id = ? AND board_id = ? AND del_yn = 'N' AND created_dt >= ? AND BINARY subject = ? AND BINARY content = ? ORDER BY article_id DESC LIMIT 1",
            [(string)$userId, $boardId, date('Y-m-d H:i:s', time() - 60), $subject, $content]);
        if(!count($rows)) return null;

        $articleId = (string)$rows[0]['article_id'];
        // 업로드 라이브러리는 이름 안의 점을 밑줄로 바꿔 저장한다
        $normalize = function (array $names): array {
            $names = array_map(function ($name) { return str_replace('.', '_', $name); }, $names);
            sort($names);
            return $names;
        };
        return $normalize(array_column($this->getFiles($articleId), 'name')) === $normalize($fileNames) ? $articleId : null;
    }

    /** 글에 달린 파일 [{file_id, name}] */
    public function getFiles(string $articleId): array
    {
        return $this->CI->publicReader->getFiles('articles', $articleId) ?? [];
    }

    /** 첨부 업로드 설정. 형식·크기는 관리자 게시글과 같은 설정이고, 늘 비공개 폴더에 둔다 */
    public function getUploadConfig(): array
    {
        $config = $this->CI->config->item('uploads_upload_config');
        $types = $config['allowed_types'] ?? '';
        $types = is_array($types) ? $types : explode('|', (string)$types);
        // '*'(모두 허용)로는 받지 않는다
        $types = array_diff(array_map(function ($type) { return strtolower(trim((string)$type, " .\t")); }, $types), self::CLOSED_TYPES, ['', '*']);
        return array_merge($config, ['private' => true, 'encrypt_name' => true, 'overwrite' => false, 'allowed_types' => implode('|', $types)]);
    }

    /**
     * 글쓴이 {name, isAdmin}. 이름은 보여도 되는 것이다: 관리자 등급은 "운영자", 회원은 가린 이름, 탈퇴·삭제한 회원은 "탈퇴한 회원".
     * 로그인 id·회원 번호·이메일은 돌려주지 않는다
     */
    public function getAuthor(string $articleId): array
    {
        $user = $this->query("SELECT u.user_cd, u.name, u.withdraw_yn, u.del_yn FROM {$this->table('article')} a LEFT JOIN {$this->table('user')} u ON u.user_id = a.created_id WHERE a.article_id = ?", [$articleId])[0] ?? null;
        return ['name' => $this->getUserLabel($user), 'isAdmin' => $user !== null && is_admin_screen_grade((string)$user['user_cd'])];
    }

    /** 화면에 낼 회원 이름. $user 는 {user_cd, name, withdraw_yn, del_yn} 또는 null */
    public function getUserLabel(?array $user): string
    {
        if($user === null || $user['user_cd'] === null || $user['withdraw_yn'] === 'Y' || $user['del_yn'] === 'Y') return lang('post.left_member');
        return is_admin_screen_grade((string)$user['user_cd']) ? lang('post.operator') : self::maskName((string)$user['name']);
    }

    /** 홍길동 → 홍*동, 두 글자는 홍*, 한 글자는 *. 긴 이름의 길이는 알리지 않는다(별은 세 개까지) */
    public static function maskName(string $name): string
    {
        $name = trim(self::cleanText($name));
        // 결합 문자·이모지를 한 글자로 센다
        if(!preg_match_all('/\X/u', $name, $matches)) return '*';
        $letters = $matches[0];
        $count = count($letters);
        if($count === 1) return '*';
        if($count === 2) return $letters[0].'*';
        return $letters[0].str_repeat('*', min(3, $count - 2)).$letters[$count - 1];
    }

    /** 한 줄 글(제목·이름)에서 제어 문자와 글자 방향을 뒤집는 문자를 빼고 공백을 하나로 줄인다. 깨진 글자는 '' */
    public static function cleanText(string $value): string
    {
        if(!mb_check_encoding($value, 'UTF-8')) return '';
        $value = preg_replace(self::DIRECTION_MARKS, '', $value);
        return trim(preg_replace('/[\p{Cc}\p{Z}]+/u', ' ', $value));
    }

    /** 보이는 글자가 있는지. 공백과 폭 없는 문자만 있으면 false */
    public static function hasVisibleText(string $value): bool
    {
        return (bool)preg_match('/[^\p{C}\p{Z}\x{034F}\x{115F}\x{1160}\x{2800}\x{3164}\x{FE00}-\x{FE0F}\x{FFA0}]/u', $value);
    }

    private function table(string $name): string
    {
        return $this->CI->db->escape_identifiers($this->CI->db->dbprefix($name));
    }

    /** 쿼리 빌더에 남은 조건이 섞이지 않게 SQL 을 직접 쓴다. 실패를 "없음"(404)으로 답하지 않는다 */
    private function query(string $sql, array $binds): array
    {
        $result = $this->CI->db->query($sql, $binds);
        if(!$result) throw new RuntimeException('Member_article: query failed');
        return $result->result_array();
    }
}
