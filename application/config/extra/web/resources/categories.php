<?php
/** 사용자 페이지에 여는 분류: 사용 중이고 판매 중인 상품이 있는 것만. 다른 데 쓰는 분류의 이름은 나가지 않는다. 화면은 resources/shop.php */
return [
    'public' => [
        'model' => 'Model_Category',
        'has' => ['resource' => 'products', 'key' => 'category_id'],
        'fields' => ['category_id', 'category_name', 'category_srt'],
        'sort' => ['category_srt' => 'asc'],
        'limit' => 100,
    ],
];
