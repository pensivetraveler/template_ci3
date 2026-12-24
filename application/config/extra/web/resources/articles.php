<?php
/** 사용자 페이지에 여는 게시글. 글이 열려 있고(open_yn) 그 게시판도 열려 있어야 나온다. 작성자는 내지 않는다. 화면은 resources/board.php */
return [
    'public' => [
        'model' => 'Model_Article',
        'where' => ['open_yn' => 'Y'],
        'access' => ['model' => 'Model_Board', 'key' => 'board_id', 'column' => 'read_access'],
        'fields' => ['article_id', 'board_id', 'subject', 'content', 'created_dt'],
        'files' => ['model' => 'Model_Article_Attachment', 'key' => 'article_id'],
        'sort' => ['created_dt' => 'desc'],
        'search' => ['subject'],
        'limit' => 20,
    ],
];
