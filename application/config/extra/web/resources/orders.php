<?php
/**
 * 회원의 주문 목록과 상세 (controllers/web/Orders.php). 표(tbl_order)가 없으면 404 다. 링크는 내 정보와 주문한 뒤의 화면에 있다.
 * 메뉴에는 넣지 않는다
 */
return [
    'route' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'methods' => [
            // /orders?page=2
            'index' => [
                'category' => 'blank',
                'access' => 'member',
                'seo' => ['title' => 'lang:order.list_title', 'noindex' => true],
            ],
            // /orders/detail/261225-XXXXXXXXXXXX
            'detail' => [
                'category' => 'blank',
                'access' => 'member',
                'seo' => ['title' => 'lang:order.complete_title', 'noindex' => true],
            ],
        ],
    ],
];
