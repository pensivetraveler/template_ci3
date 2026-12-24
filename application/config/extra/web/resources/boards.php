<?php
/** 사용자 페이지에 여는 게시판. 화면은 resources/board.php */
return [
    'public' => [
        'model' => 'Model_Board',
        // 관리자 게시판 화면의 "사용자 페이지 읽기": none(기본) | public | member
        'access' => ['column' => 'read_access'],
        'fields' => ['board_id', 'board_name'],
        'sort' => ['board_id' => 'asc'],
    ],
];
