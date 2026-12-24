<?php
/**
 * 회원의 장바구니 화면 (controllers/web/Cart.php). 표(tbl_cart_item)가 없으면 404 다.
 * 메뉴에 넣으려면 web_nav_config.php 의 links 에 ['text' => '장바구니', 'url' => '/cart'] 를 더한다. 회원에게만 보인다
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
                'seo' => ['title' => 'lang:cart.title', 'noindex' => true],
            ],
        ],
    ],
];
