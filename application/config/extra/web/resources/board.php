<?php
/**
 * 게시판 화면 (controllers/web/Board.php). 관리자가 게시판의 "사용자 페이지 읽기"를 열기 전에는 모든 주소가 404 다.
 * 메뉴에 넣으려면 web_nav_config.php 의 links 에 ['text' => '공지', 'url' => '/board/1'] 을 더한다(회원 게시판이면 'access' => 'member' 도)
 * access 를 등급 목록으로 좁히면 쓰기 API(controllers/api/MemberArticles.php·MemberComments.php)도 함께 좁힌다. API 는 이 설정을 보지 않는다 (components.md 7-19)
 */
return [
    'route' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'methods' => [
            // /board/3, /board/3?page=2, /board/3?search=…
            'index' => [
                'category' => 'blank',
                'access' => 'public',
                'seo' => ['title' => 'lang:board.board_id', 'bind' => ['title' => 'board_name']],
                'widgets' => [
                    ['id' => 'd4k7m1s', 'component' => 'block.record', 'settings' => ['resource' => 'boards', 'bind' => ['title' => 'board_name']]],
                    ['id' => 'd9p2x6h', 'component' => 'block.repeat', 'settings' => [
                        'resource' => 'articles', 'filter' => 'board_id', 'paging' => true,
                        'bind' => ['title' => 'subject', 'key' => 'article_id'], 'link' => '/board/article',
                        'card' => 'plain', 'columns' => 1, 'level' => 'h2',
                    ]],
                ],
            ],
            // /board/article/12
            'article' => [
                'category' => 'blank',
                'access' => 'public',
                'seo' => ['title' => 'lang:article.article_id', 'bind' => ['title' => 'subject']],
                'widgets' => [
                    ['id' => 'd6w3c8t', 'component' => 'block.record', 'settings' => [
                        'resource' => 'articles',
                        'bind' => ['title' => 'subject', 'text' => ['field' => 'content', 'format' => 'html']],
                        'files' => '/board/file',
                        'back' => ['link' => '/board', 'key' => 'board_id'],
                    ]],
                ],
            ],
            // /board/file/12/34. 위 article 의 access 를 좁히면 여기도 같게 적는다
            'file' => [
                'category' => 'blank',
                'access' => 'public',
                'seo' => ['noindex' => true],
            ],
            // /board/write/3, /board/modify/12. 쓰기가 열린 게시판에서만(tbl_board.write_access), 고치기는 본인 글만. 저장은 /api/memberArticles/*
            'write' => [
                'category' => 'blank',
                'access' => 'member',
                'seo' => ['title' => 'lang:post.write', 'noindex' => true],
            ],
            'modify' => [
                'category' => 'blank',
                'access' => 'member',
                'seo' => ['title' => 'lang:post.edit', 'noindex' => true],
            ],
        ],
    ],
];
