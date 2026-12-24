<?php
/**
 * 사용자 페이지에 여는 상품: 판매 중이고 지우지 않은 것만. 화면은 resources/shop.php.
 * 원가(cost_price)·메모(memo)는 적지 않는다. 가격은 옵션의 차이를 더해 보여야 하므로 여기에 두지 않고 libraries/Shop_product.php 가 읽는다
 */
return [
    'public' => [
        'model' => 'Model_Product',
        'where' => ['sale_status' => 'sale'],
        'fields' => ['product_id', 'category_id', 'product_name', 'content', 'thumbnail', 'thumbnail_alt'],
        'sort' => ['product_id' => 'desc'],
        'limit' => 24,
    ],
];
