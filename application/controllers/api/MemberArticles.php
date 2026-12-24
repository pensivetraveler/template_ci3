<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';

/**
 * 회원의 글쓰기·수정·삭제 (docs/builder/components.md 7-19). 화면은 controllers/web/Board.php.
 *  - 관리자 게시글 API(Articles)와 따로 둔다. 응답은 글 번호뿐이다
 *  - 요청에서 받는 것은 제목·본문·새 첨부·뺄 첨부뿐이다. 게시판과 글은 주소에서, 글쓴이는 세션에서 정한다
 *  - 수정·삭제도 POST 다. PHP 는 PUT 의 multipart(첨부)를 읽지 않는다
 */
class MemberArticles extends Common
{
    protected bool $noIndexMethod = true;

    /** @var string[] 이 요청이 저장소에 올린 파일. 저장이 끝나기 전에 요청이 끝나면 지운다 */
    private array $uploadedFiles = [];

    function __construct()
    {
        parent::__construct();

        // 회원 화면의 API 다. 관리자 주소로는 받지 않는다
        if($this->flag !== 'web') show_404();
        $this->load->library('member_article', null, 'memberArticle');
        foreach (['Model_Article', 'Model_Article_Attachment'] as $model) $this->load->model($model);
    }

    public function add_post($boardId = '')
    {
        $boardId = Public_reader::parseKey($boardId, true);
        $this->memberArticle->lock($this->getUserId(), null, $boardId);
        $board = $this->memberArticle->getWritableBoard($boardId);
        if($board === null) $this->denyArticle();

        [$data, $files] = $this->getForm($board['attach_max'], []);
        $articleId = $this->memberArticle->findRepeated($this->getUserId(), $board['board_id'], $data['subject'], $data['content'], array_column($files, 'name'));
        if($articleId === null) {
            $articleId = $this->Model_Article->addData($data + ['board_id' => $board['board_id'], 'created_id' => $this->getUserId(), 'open_yn' => 'Y', 'del_yn' => 'N']);
            if(!$articleId) $this->response(['code' => INTERNAL_SERVER_ERROR]);
            $this->saveFiles((string)$articleId, $files);
        }
        $this->finish(DATA_CREATED, (string)$articleId);
    }

    public function edit_post($articleId = '')
    {
        $article = $this->lockArticle($articleId, true);
        $articleId = (string)$article['article_id'];
        $current = array_column($this->memberArticle->getFiles($articleId), 'file_id');
        // 이 글에 달린 것만 뺀다. 다른 번호는 보내도 쓰지 않는다
        $requested = $this->input->post('delete_files');
        $removed = array_values(array_intersect($current, array_filter(is_array($requested) ? $requested : [], 'is_string')));

        [$data, $files] = $this->getForm($article['board']['attach_max'], array_diff($current, $removed));
        if($this->Model_Article->modData($data, $this->getArticleWhere($article)) === false) $this->response(['code' => INTERNAL_SERVER_ERROR]);
        $removedPaths = $this->detachFiles($articleId, $removed);
        $this->saveFiles($articleId, $files);
        $this->finish(DATA_EDITED, $articleId, $removedPaths);
    }

    /** 쓰기를 닫은 게시판에서도 보이는 자기 글은 지운다. 관리자 화면의 삭제와 같다: 글만 del_yn 이 되고 댓글과 첨부는 남는다. 첨부는 비공개라 글이 없으면 받을 수 없다 */
    public function remove_post($articleId = '')
    {
        $article = $this->lockArticle($articleId, false);
        if($this->Model_Article->modData(['del_yn' => 'Y'], $this->getArticleWhere($article)) === false) $this->response(['code' => INTERNAL_SERVER_ERROR]);
        $this->finish(DATA_DELETED, (string)$article['article_id']);
    }

    private function getUserId(): string
    {
        return (string)$this->session->userdata('user_id');
    }

    /** 고치거나($isEditing) 지울 수 있는 자기 글을 잠그고 돌려준다 */
    private function lockArticle($articleId, bool $isEditing): array
    {
        $articleId = Public_reader::parseKey($articleId, true);
        $this->memberArticle->lock($this->getUserId(), $articleId);
        $article = $isEditing ? $this->memberArticle->getEditableArticle($articleId, $this->getUserId()) : $this->memberArticle->getOwnArticle($articleId, $this->getUserId());
        if($article === null) $this->denyArticle();
        return $article;
    }

    /** 없는 것, 남의 것, 닫힌 것을 구별하지 않는다 */
    private function denyArticle(): void
    {
        $this->response(['code' => DATA_NOT_EXIST, 'msg' => lang('post.not_found')], RestController::HTTP_NOT_FOUND);
    }

    /** 판정(잠금)과 같은 조건을 저장하는 문장에도 건다. open_yn 은 조건일 뿐 저장하지 않는다 → 닫힌 글을 스스로 열 수 없다 */
    private function getArticleWhere(array $article): array
    {
        return ['article_id' => $article['article_id'], 'board_id' => $article['board_id'], 'created_id' => $this->getUserId(), 'open_yn' => 'Y', 'del_yn' => 'N'];
    }

    /**
     * 저장할 제목·본문과 올린 파일. 틀리면 422 로 끝난다
     * @param string[] $kept 글에 남는 첨부
     * @return array [[subject, content], [{name, …$_FILES 의 한 줄}]]
     */
    private function getForm(int $attachMax, array $kept): array
    {
        // PHP 는 post_max_size 를 넘은 본문을 통째로 버린다. "제목을 적으세요"로 답하지 않게 먼저 본다
        if(!count($_POST) && !count($_FILES) && (int)$this->input->server('CONTENT_LENGTH') > POST_MAX_SIZE) {
            $this->denyForm(['uploads' => lang('post.too_large')]);
        }

        $body = $this->getRequestBody('post');
        $subject = is_string($body['subject'] ?? null) ? Member_article::cleanText($body['subject']) : '';
        $content = is_string($body['content'] ?? null) && mb_check_encoding($body['content'], 'UTF-8') ? $body['content'] : '';

        $errors = [];
        if(!Member_article::hasVisibleText($subject)) $errors['subject'] = lang('post.subject_required');
        elseif(mb_strlen($subject, 'UTF-8') > Member_article::MAX_SUBJECT) $errors['subject'] = sprintf(lang('post.subject_max'), Member_article::MAX_SUBJECT);

        // 정화는 길이에 따라 오래 걸리므로 먼저 자른다
        if(mb_strlen($content, 'UTF-8') > Member_article::MAX_CONTENT) $errors['content'] = sprintf(lang('post.content_max'), number_format(Member_article::MAX_CONTENT));
        else{
            $content = sanitize_member_html($content);
            if(!Member_article::hasVisibleText(html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8'))) $errors['content'] = lang('post.content_required');
        }

        $files = $this->getPostedFiles();
        if(count($files) && count($kept) + count($files) > $attachMax) $errors['uploads'] = sprintf(lang('post.files_max'), $attachMax);

        if(count($errors)) $this->denyForm($errors);
        return [['subject' => $subject, 'content' => $content], $files];
    }

    private function denyForm(array $errors): void
    {
        $this->responseError(array_map(function ($field, $message) {
            return ['location' => 'memberArticles', 'param' => $field, 'type' => 'invalid', 'msg' => $message];
        }, array_keys($errors), $errors), [], RestController::HTTP_UNPROCESSABLE_ENTITY);
    }

    /** uploads[] 로 올린 파일을 한 줄씩. 고르지 않은 칸은 뺀다 */
    private function getPostedFiles(): array
    {
        $posted = $_FILES['uploads'] ?? null;
        if(!is_array($posted)) return [];
        $files = [];
        foreach ((array)$posted['name'] as $i => $name) {
            // uploads[a][b] 처럼 더 깊은 배열
            if(!is_string($name)) $this->denyForm(['uploads' => lang('post.failed')]);
            $file = ['name' => $this->shortenFileName(Public_reader::cleanFileName($name))];
            foreach (['type', 'tmp_name', 'error', 'size'] as $key) $file[$key] = ((array)$posted[$key])[$i];
            if($file['error'] !== UPLOAD_ERR_NO_FILE) $files[] = $file;
        }
        return $files;
    }

    private function shortenFileName(string $name): string
    {
        if(mb_strlen($name, 'UTF-8') <= 200) return $name;
        $extension = mb_substr((string)pathinfo($name, PATHINFO_EXTENSION), 0, 20, 'UTF-8');
        return mb_substr($name, 0, 170, 'UTF-8').($extension === '' ? '' : '.'.$extension);
    }

    /**
     * 비공개 폴더에 저장하고 글에 단다. 폴더 이름(articles)은 관리자 게시글 화면의 받기가 여는 이름이다 (canAccessPrivateFile).
     * 파일 번호를 요청에서 받지 않으므로 남의 파일을 자기 글에 달 수 없다
     */
    private function saveFiles(string $articleId, array $files): void
    {
        if(!count($files)) return;
        $path = 'application/uploads/articles/'.date('Y').'/';
        make_directory($path);
        if(!is_dir(FCPATH.$path)) {
            log_message('error', "member attachment: cannot create {$path}");
            $this->response(['code' => INTERNAL_SERVER_ERROR]);
        }
        // response()·예외·치명적 오류 어느 쪽으로 끝나도 지운다
        register_shutdown_function(function () { $this->dropFiles($this->uploadedFiles); });

        $rows = $this->db->select_max('sort_order')->get_where($this->Model_Article_Attachment->table, ['article_id' => $articleId])->row_array();
        // 순서가 없는 예전 첨부보다 뒤에 오지는 않는다(관리자 화면도 같다)
        $order = max((int)($rows['sort_order'] ?? 0), count($this->memberArticle->getFiles($articleId)));
        foreach ($files as $file) {
            $_FILES = ['member_upload' => $file];
            $this->upload->initialize(array_merge($this->memberArticle->getUploadConfig(), ['upload_path' => $path]));
            if(!$this->upload->do_upload('member_upload')) {
                $this->denyForm(['uploads' => $file['name'].' - '.strip_tags($this->upload->display_errors('', ' '))]);
            }
            $data = $this->upload->data();
            $this->uploadedFiles[] = $data['full_path'];
            $fileId = $this->Model_File->addData($data);
            $isAttached = $fileId && $this->Model_Article_Attachment->addData([
                'article_id' => $articleId, 'file_id' => $fileId, 'attach_cd' => $this->getAttachCd($data['file_name']), 'sort_order' => ++$order,
            ], true) !== false;
            if(!$isAttached) $this->response(['code' => INTERNAL_SERVER_ERROR]);
        }
    }

    /** 글에서 뺀 파일의 행을 지우고 저장 위치를 돌려준다. 파일은 커밋한 뒤에 지운다 — 되돌리면 파일이 남아 있어야 한다 */
    private function detachFiles(string $articleId, array $fileIds): array
    {
        $paths = [];
        foreach ($fileIds as $fileId) {
            $file = $this->Model_File->getDataWhere([], ['file_id' => $fileId]);
            $this->db->delete($this->Model_Article_Attachment->table, ['article_id' => $articleId, 'file_id' => $fileId]);
            // 다른 글에도 달린 파일이면 남긴다
            if(!is_object($file) || $this->Model_Article_Attachment->getCntWhere(['file_id' => $fileId])) continue;
            $this->db->delete($this->Model_File->table, ['file_id' => $fileId]);
            $paths[] = $file->full_path;
        }
        return $paths;
    }

    /** 커밋하고 답한다. 응답에는 글 번호만 */
    private function finish(int $code, string $articleId, array $removedPaths = []): void
    {
        if($this->db->trans_status() === false) $this->response(['code' => INTERNAL_SERVER_ERROR]);
        $isSaved = $this->finishRequestTransaction(RestController::HTTP_OK);
        $this->uploadedFiles = [];
        // 연결이 끊겨 실패하면 DB 에 반영됐는지 알 수 없다. 글에 달린 파일이 사라지지 않게 새 파일도 뺀 파일도 지우지 않는다
        if(!$isSaved) {
            log_message('error', "member article {$articleId}: commit failed, attachment files are kept");
            $this->response(['code' => INTERNAL_SERVER_ERROR]);
        }
        $this->dropFiles($removedPaths);
        $this->response(['code' => $code, 'data' => ['article_id' => (int)$articleId]]);
    }

    private function dropFiles(array $paths): void
    {
        $this->load->library('storage');
        foreach ($paths as $path) {
            if(!$this->storage->delete($this->storage->keyFromUri($path))) log_message('error', "member attachment was not deleted: {$path}");
        }
    }
}
