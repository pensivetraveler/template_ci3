<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';

/**
 * 회원의 댓글 쓰기·수정·삭제 (docs/builder/components.md 7-19). 읽기는 화면(web/Board)이 서버에서 그린다.
 *  - 관리자 댓글 API(Comments)와 따로 둔다. 응답은 댓글 번호뿐이다
 *  - 요청에서 받는 것은 내용과, 쓸 때의 부모 댓글(parent_id)뿐이다. 글과 댓글은 주소에서, 글쓴이는 세션에서 정한다
 */
class MemberComments extends Common
{
    protected bool $noIndexMethod = true;

    function __construct()
    {
        parent::__construct();

        // 회원 화면의 API 다. 관리자 주소로는 받지 않는다
        if($this->flag !== 'web') show_404();
        $this->load->library('member_comment', null, 'memberComment');
        $this->load->model('Model_Comment');
    }

    public function add_post($articleId = '')
    {
        $articleId = Public_reader::parseKey($articleId, true);
        $this->memberArticle->lock($this->getUserId(), $articleId);
        if($articleId === null || !$this->memberComment->isWritable($articleId)) $this->denyComment();

        $body = $this->getRequestBody('post');
        // 틀린 부모를 못 본 척하면 답글이 댓글이 된다
        $parentId = array_key_exists('parent_id', $body) ? $this->memberComment->findParent($articleId, $body['parent_id']) : '0';
        if($parentId === null) $this->denyComment();
        $content = $this->getContent($body);

        $commentId = $this->memberComment->findRepeated($this->getUserId(), $articleId, $parentId, $content);
        if($commentId === null) {
            $commentId = $this->Model_Comment->addData([
                'article_id' => $articleId, 'parent_id' => $parentId, 'depth' => $parentId === '0' ? 0 : 1,
                'content' => $content, 'created_id' => $this->getUserId(), 'del_yn' => 'N',
            ]);
            if(!$commentId) $this->response(['code' => INTERNAL_SERVER_ERROR]);
        }
        $this->finish(DATA_CREATED, (string)$commentId);
    }

    public function edit_post($commentId = '')
    {
        $where = $this->getOwnWhere($commentId, true);
        $this->save(['content' => $this->getContent($this->getRequestBody('post'))], $where);
        $this->finish(DATA_EDITED, $where['comment_id']);
    }

    /** 쓰기를 닫은 게시판에서도 보이는 자기 댓글은 지운다. 행은 del_yn 이 되고 답글은 남는다 */
    public function remove_post($commentId = '')
    {
        $where = $this->getOwnWhere($commentId, false);
        $this->save(['del_yn' => 'Y'], $where);
        $this->finish(DATA_DELETED, $where['comment_id']);
    }

    private function getUserId(): string
    {
        return (string)$this->session->userdata('user_id');
    }

    /** 고치거나($isWriting) 지울 수 있는 자기 댓글을 잠그고, 저장하는 문장에도 걸 같은 조건을 돌려준다 */
    private function getOwnWhere($commentId, bool $isWriting): array
    {
        $articleId = $this->memberComment->lockComment($this->getUserId(), $commentId);
        $isOpen = $articleId !== null && ($isWriting ? $this->memberComment->isWritable($articleId) : $this->memberComment->isReadable($articleId));
        if(!$isOpen || !$this->memberComment->isOwn($articleId, (string)$commentId, $this->getUserId())) $this->denyComment();
        return ['comment_id' => (string)$commentId, 'article_id' => $articleId, 'created_id' => $this->getUserId(), 'del_yn' => 'N'];
    }

    private function save(array $data, array $where): void
    {
        if($this->Model_Comment->modData($data, $where) === false) $this->response(['code' => INTERNAL_SERVER_ERROR]);
    }

    /** 없는 것, 남의 것, 닫힌 것을 구별하지 않는다 */
    private function denyComment(): void
    {
        $this->response(['code' => DATA_NOT_EXIST, 'msg' => lang('post.comment_not_found')], RestController::HTTP_NOT_FOUND);
    }

    /** 저장할 내용. 틀리면 422 로 끝난다 */
    private function getContent(array $body): string
    {
        $content = is_string($body['content'] ?? null) ? $body['content'] : '';
        // 줄바꿈이 두 글자(CRLF)로 오므로 두 배까지는 정리한 다음에 센다
        $isLong = strlen($content) > Member_comment::MAX_CONTENT * 8;
        if(!$isLong) {
            $content = Member_comment::cleanContent($content);
            $isLong = mb_strlen($content, 'UTF-8') > Member_comment::MAX_CONTENT;
        }
        if(!$isLong && Member_article::hasVisibleText($content)) return $content;

        $this->responseError([[
            'location' => 'memberComments', 'param' => 'content', 'type' => 'invalid',
            'msg' => $isLong ? sprintf(lang('post.comment_max'), number_format(Member_comment::MAX_CONTENT)) : lang('post.comment_required'),
        ]], [], RestController::HTTP_UNPROCESSABLE_ENTITY);
    }

    /** 커밋한 뒤에 답한다. 커밋이 실패했으면 저장했다고 답하지 않는다 */
    private function finish(int $code, string $commentId): void
    {
        if($this->db->trans_status() === false || !$this->finishRequestTransaction(RestController::HTTP_OK)) $this->response(['code' => INTERNAL_SERVER_ERROR]);
        $this->response(['code' => $code, 'data' => ['comment_id' => (int)$commentId]]);
    }
}
