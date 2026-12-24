<?php
/**
 * 상품 화면 (controllers/web/Shop.php). 어떤 상품이 보이는지는 resources/products.php·categories.php 가 정한다.
 * 메뉴에 넣으려면 web_nav_config.php 의 links 에 ['text' => '상품', 'url' => '/shop'] 을 더한다.
 * 팔지 않는 프로젝트가 빼는 법: docs/builder/components.md 7-20
 */
return [
    'route' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'methods' => [
            // /shop, /shop?page=2
            'index' => [
                'category' => 'blank',
                'access' => 'public',
                'seo' => ['title' => 'lang:shop.title'],
                'widgets' => [
                    ['id' => 's2h6k9a', 'component' => 'block.text', 'settings' => ['title' => 'lang:shop.title', 'level' => 'h1']],
                    ['id' => 's5n1x7c', 'component' => 'block.repeat', 'settings' => [
                        'resource' => 'products', 'paging' => true, 'limit' => 12,
                        'bind' => ['title' => 'product_name', 'image' => 'thumbnail', 'alt' => 'thumbnail_alt', 'key' => 'product_id'],
                        'link' => '/shop/product', 'columns' => 4, 'level' => 'h2', 'ratio' => '1x1',
                    ]],
                ],
            ],
            // /shop/category/3
            'category' => [
                'category' => 'blank',
                'access' => 'public',
                'seo' => ['title' => 'lang:shop.title', 'bind' => ['title' => 'category_name']],
                'widgets' => [
                    ['id' => 's8c4r2m', 'component' => 'block.record', 'settings' => ['resource' => 'categories', 'bind' => ['title' => 'category_name']]],
                    ['id' => 's3t9w5e', 'component' => 'block.repeat', 'settings' => [
                        'resource' => 'products', 'filter' => 'category_id', 'paging' => true, 'limit' => 12,
                        'bind' => ['title' => 'product_name', 'image' => 'thumbnail', 'alt' => 'thumbnail_alt', 'key' => 'product_id'],
                        'link' => '/shop/product', 'columns' => 4, 'level' => 'h2', 'ratio' => '1x1',
                    ]],
                ],
            ],
            // /shop/product/12. 이미지 | 이름·가격·옵션 | 설명
            'product' => [
                'category' => 'blank',
                'access' => 'public',
                'seo' => ['title' => 'lang:shop.title', 'bind' => ['title' => 'product_name', 'image' => 'thumbnail']],
                'widgets' => [
                    ['id' => 's6g3p8i', 'component' => 'block.record', 'colspan' => 6, 'settings' => ['resource' => 'products', 'bind' => ['image' => 'thumbnail', 'alt' => 'thumbnail_alt']]],
                    ['id' => 's1b7o4f', 'component' => 'block.record', 'colspan' => 6, 'settings' => ['resource' => 'products', 'bind' => ['title' => 'product_name']]],
                    ['id' => 's9d5t2x', 'component' => 'block.record', 'settings' => ['resource' => 'products', 'bind' => ['text' => ['field' => 'content', 'format' => 'html']]]],
                    ['id' => 's4l8b6k', 'component' => 'block.button', 'settings' => ['text' => 'lang:shop.list', 'url' => '/shop', 'style' => 'outline-primary']],
                ],
            ],
        ],
    ],
];
