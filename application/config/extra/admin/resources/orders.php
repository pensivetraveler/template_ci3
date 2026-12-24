<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// 관리자 주문 (docs/builder/components.md 7-22). 주문을 받지 않는 프로젝트는 이 파일을 지우면 화면과 메뉴가 함께 빠진다.
// 등록·수정·삭제·내보내기는 없다. 상태 바꾸기만 있고 API(api/Orders::move_patch)가 한다
return [
    'route' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'properties' => ['baseMethod' => 'list'],
        'methods' => [
            'list' => [
                'category' => 'list',
                'type' => 'table',
                'subtype' => 'datatable',
                'buttons' => ['add' => false, 'excel' => false],
                'actions' => ['view' => true, 'edit' => false, 'delete' => false],
                'properties' => ['formExist' => false],
            ],
            'view' => ['category' => 'view', 'type' => 'base', 'subtype' => 'base', 'actions' => ['list' => true, 'edit' => false, 'delete' => false]],
            // 화면이 없는 메서드. 메뉴 권한 화면에 수정(U) 자리를 연다
            'move' => ['category' => 'action', 'mode' => 'update'],
        ],
    ],

    'nav' => [
        'icon' => 'ri-file-list-3-line',
        'title' => 'Orders Management',
        'order' => 5,
    ],

    'list' => [
        ['field' => 'order_id', 'label' => 'lang:order.order_no', 'type' => 'hidden', 'subtype' => 'identifier'],
        ['field' => 'order_no', 'label' => 'lang:order.order_no', 'orderable' => false, 'onclick' => ['kind' => 'view']],
        // api/Orders::transformView 가 붙인다
        ['field' => 'status_text', 'label' => 'lang:order.status', 'orderable' => false],
        ['field' => 'receiver_name', 'label' => 'lang:order.receiver_name', 'orderable' => false],
        ['field' => 'total_amount', 'label' => 'lang:order.total_amount'],
        ['field' => 'created_dt', 'label' => 'lang:order.created_dt'],
    ],

    'filter' => [
        'filters' => [
            ['field' => 'order_no', 'label' => 'lang:order.order_no', 'type' => 'text', 'filter_attributes' => ['type' => 'where']],
            [
                'field' => 'status',
                'label' => 'lang:order.status',
                'type' => 'select',
                'subtype' => 'select2',
                'option_attributes' => [
                    'option_type' => 'custom',
                    'option_data' => ['method' => 'get_lang_options', 'params' => ['order.status', ['pending', 'paid', 'preparing', 'shipped', 'completed', 'cancelled', 'expired']]],
                ],
                'filter_attributes' => ['type' => 'where'],
            ],
            // 이름은 orders_preset.js 가 주소에서 빼고 요청 머리글로 보낸다
            ['field' => 'receiver_name', 'label' => 'lang:order.receiver_starts', 'type' => 'text', 'attributes' => ['maxlength' => 50, 'autocomplete' => 'off'], 'filter_attributes' => ['type' => 'like']],
            ['field' => 'start_date', 'label' => 'lang:order.start_date', 'type' => 'date', 'filter_attributes' => ['type' => 'date']],
            ['field' => 'end_date', 'label' => 'lang:order.end_date', 'type' => 'date', 'filter_attributes' => ['type' => 'date']],
        ],
    ],

    // items·logs·moves 는 orders_view_preset.js 가 그린다
    'view' => [
        ['field' => 'order_id', 'label' => 'lang:order.order_no', 'type' => 'hidden', 'subtype' => 'identifier'],
        ['field' => 'order_no', 'label' => 'lang:order.order_no', 'type' => 'view'],
        ['field' => 'status_text', 'label' => 'lang:order.status', 'type' => 'view'],
        ['field' => 'moves', 'label' => 'lang:order.moves', 'type' => 'view'],
        ['field' => 'created_dt', 'label' => 'lang:order.created_dt', 'type' => 'view'],
        ['field' => 'buyer', 'label' => 'lang:order.buyer', 'type' => 'view'],
        ['field' => 'items', 'label' => 'lang:order.items', 'type' => 'view'],
        ['field' => 'item_amount', 'label' => 'lang:order.item_amount', 'type' => 'view'],
        ['field' => 'shipping_fee', 'label' => 'lang:order.shipping_fee', 'type' => 'view'],
        ['field' => 'total_amount', 'label' => 'lang:order.total_amount', 'type' => 'view'],
        ['field' => 'receiver_name', 'label' => 'lang:order.receiver_name', 'type' => 'view'],
        ['field' => 'receiver_tel', 'label' => 'lang:order.receiver_tel', 'type' => 'view'],
        ['field' => 'zipcode', 'label' => 'lang:order.zipcode', 'type' => 'view'],
        ['field' => 'address', 'label' => 'lang:order.address', 'type' => 'view'],
        ['field' => 'address_detail', 'label' => 'lang:order.address_detail', 'type' => 'view'],
        ['field' => 'order_memo', 'label' => 'lang:order.order_memo', 'type' => 'view'],
        ['field' => 'logs', 'label' => 'lang:order.logs', 'type' => 'view'],
    ],

    'model' => 'Model_Order',
];
