<?php
/**
 * 회원의 주문서와 주문한 뒤의 화면 (controllers/web/Order.php). .env WEB_ORDER 를 켜고 표(tbl_order)가 있어야 열린다. 아니면 404 다.
 * 주문서로 가는 버튼은 장바구니에 있다. 메뉴에는 넣지 않는다
 */
return [
    'route' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'methods' => [
            'index' => [
                'category' => 'blank',
                'access' => 'member',
                'seo' => ['title' => 'lang:order.title', 'noindex' => true],
            ],
            // /order/complete/261225-XXXXXXXXXXXX
            'complete' => [
                'category' => 'blank',
                'access' => 'member',
                'seo' => ['title' => 'lang:order.complete_title', 'noindex' => true],
            ],
        ],
    ],
];
