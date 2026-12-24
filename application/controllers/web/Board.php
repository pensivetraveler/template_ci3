<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';

/**
 * 게시판: 목록 /board/{게시판}, 글 /board/article/{글}, 첨부 /board/file/{글}/{파일}, 글쓰기 /board/write/{게시판}, 수정 /board/modify/{글} (docs/builder/components.md 7-19).
 * 목록과 글은 config/extra/web/resources/board.php 의 widgets 가 그린다. 무엇이 열리는지는 public 섹션(resources/boards.php·articles.php)이 정한다.
 * 누가 쓰고 고치는지는 libraries/Member_article.php 가 정하고, 저장은 api/MemberArticles 가 같은 판정으로 한다. 댓글은 libraries/Member_comment.php 와 api/MemberComments
 */
class Board extends Common
{
    /** 글을 거쳐서만 받는다. 파일 번호만으로 받는 주소는 없다 */
    public function file($articleId = '', $fileId = '')
    {
        $this->sendRecordFile('articles', $articleId, $fileId);
    }

    public function write($boardId = '')
    {
        $this->load->library('member_article', null, 'memberArticle');
        $board = $this->memberArticle->getWritableBoard($boardId);
        if($board === null) show_404();
        $this->viewForm($board, "add/{$board['board_id']}", '/board/'.$board['board_id']);
    }

    public function modify($articleId = '')
    {
        $this->load->library('member_article', null, 'memberArticle');
        $article = $this->memberArticle->getEditableArticle($articleId, $this->session->userdata('user_id'));
        if($article === null) show_404();
        $this->viewForm($article['board'], "edit/{$article['article_id']}", '/board/article/'.$article['article_id'], [
            'subject' => (string)$article['subject'],
            'content' => sanitize_member_html((string)$article['content']),
            'files' => $this->memberArticle->getFiles((string)$article['article_id']),
        ]);
    }

    private function viewForm(array $board, string $endpoint, string $cancel, array $article = ['subject' => '', 'content' => '', 'files' => []]): void
    {
        // 저장 요청은 세션으로 확인하므로 API 토큰을 HTML 에 넣지 않는다
        $this->addJsVars(['HOOK_PHPTOJS_VAR_TOKEN' => '']);
        $upload = $this->memberArticle->getUploadConfig();
        $this->addJS['tail'][] = [base_url('public/assets/builder/vendor/libs/quill/quill.js'), base_url(PLATFORM_ASSET_JS_URI.'board.js')];
        $this->viewApp([
            'subPage' => 'web/board/form',
            'heading' => $article['subject'] === '' ? lang('post.write') : lang('post.edit'),
            'action' => $this->apiUri.'memberArticles/'.$endpoint,
            // 저장한 뒤 갈 글 주소의 앞부분. 번호는 응답의 것을 붙인다
            'redirect' => base_url('board/article'),
            'cancel' => base_url(ltrim($cancel, '/')),
            'board' => $board,
            'article' => $article,
            'types' => $upload['allowed_types'],
            // 서버가 한 파일에 받는 크기(KB → byte)와 한 요청에 받는 파일 수·크기
            'maxSize' => min((int)($upload['max_size'] ?? 0) * 1024 ?: UPLOAD_MAX_FILESIZE, UPLOAD_MAX_FILESIZE),
            'maxPost' => POST_MAX_SIZE,
            'maxUploads' => (int)ini_get('max_file_uploads') ?: 20,
        ]);
    }

    /** 글 화면에는 글쓴이와 본인의 수정·삭제 버튼과 댓글을, 목록 화면에는 글쓰기 버튼을 더한다 */
    protected function prepareBlockRecord(array $settings, string $id): array
    {
        $block = parent::prepareBlockRecord($settings, $id);
        $key = (string)$this->getAddressKey();
        $this->load->library('member_article', null, 'memberArticle');
        $actions = [];

        if($settings['resource'] === 'boards') {
            if($this->isLoggedIn && $this->memberArticle->getWritableBoard($key) !== null) $actions['write'] = base_url('board/write/'.$key);
        }elseif($settings['resource'] === 'articles') {
            $author = $this->memberArticle->getAuthor($key);
            $block['record']['author'] = $author['name'];
            // 관리자의 글은 색·이미지 같은 서식을 그대로 둔다. 회원의 글은 예전에 저장한 것도 좁은 기준으로 그린다
            if(!$author['isAdmin']) $block['record']['html'] = sanitize_member_html($block['record']['html']);
            $userId = $this->session->userdata('user_id');
            if($this->isLoggedIn && ($article = $this->memberArticle->getOwnArticle($key, $userId)) !== null) {
                $actions = ['remove' => $this->apiUri.'memberArticles/remove/'.$key, 'list' => base_url('board/'.$article['board_id'])];
                if($this->memberArticle->getEditableArticle($key, $userId) !== null) $actions['edit'] = base_url('board/modify/'.$key);
            }
            $comments = $this->getComments($key);
            if($comments !== null) $block['record']['comments'] = $this->load->view('web/board/comments', ['boardComments' => $comments], true);
            if(count($actions) || ($comments['isMember'] ?? false)) $this->addJS['tail'][] = [base_url(PLATFORM_ASSET_JS_URI.'board.js')];
        }
        $block['record']['actions'] = count($actions) ? $this->load->view('web/board/actions', ['actions' => $actions], true) : '';
        return $block;
    }

    /** 글 화면의 댓글 (views/web/board/comments.php). 댓글을 보이지 않는 게시판이면 null. 주소의 comments 는 쪽, comment 는 그 댓글이 있는 쪽 */
    private function getComments(string $articleId): ?array
    {
        $this->load->library('member_comment', null, 'memberComment');
        $access = $this->memberComment->getAccess($articleId);
        if($access === 'none') return null;

        $isWritable = $access === 'member' && $this->isLoggedIn;
        $userId = $this->isLoggedIn ? (string)$this->session->userdata('user_id') : null;
        $path = '/board/article/'.$articleId;
        return $this->memberComment->getPage($articleId, $userId, $this->input->get('comments'), $this->input->get('comment')) + [
            'isWritable' => $isWritable,
            // 쓰기를 닫은 게시판에서도 자기 댓글은 지운다
            'isMember' => $this->isLoggedIn,
            'login' => $access === 'member' && !$this->isLoggedIn && web_auth_enabled() ? base_url('auth?return='.rawurlencode($path)) : '',
            'view' => base_url(ltrim($path, '/')),
            'api' => $this->apiUri.'memberComments/',
            'articleId' => $articleId,
        ];
    }
}
