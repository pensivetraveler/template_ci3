<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';

/**
 * 게시판: 목록 /board/{게시판}, 글 /board/article/{글}, 첨부 /board/file/{글}/{파일} (docs/builder/components.md 7-19).
 * 목록과 글은 config/extra/web/resources/board.php 의 widgets 가 그린다. 무엇이 열리는지는 public 섹션(resources/boards.php·articles.php)이 정한다
 */
class Board extends Common
{
    /** 글을 거쳐서만 받는다. 파일 번호만으로 받는 주소는 없다 */
    public function file($articleId = '', $fileId = '')
    {
        $this->sendRecordFile('articles', $articleId, $fileId);
    }
}
