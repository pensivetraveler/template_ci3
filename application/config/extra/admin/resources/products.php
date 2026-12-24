<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// 관리자 상품 (docs/builder/v5-web-pages.md 의 W17). 상품을 팔지 않는 프로젝트는 이 파일을 지우면 화면과 메뉴가 함께 빠진다.
// 값은 모두 글자 그대로 적는다(resource_export).
// 옵션·이미지 줄의 칸은 바꾸지 않아도 늘 보낸다(detect_changed) — 한 줄이 통째로 가야 한다.
// 화면 검사(form_validation)는 이름이 같은 칸을 한 칸으로 보아 다른 줄에 오류를 표시하므로 끈다. 서버가 몇 번째 줄인지 적어 알린다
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
                'buttons' => ['excel' => false],
                'actions' => ['view' => false, 'excel' => false],
                'properties' => ['formExist' => false],
            ],
            'add' => ['category' => 'form', 'type' => 'base', 'subtype' => 'base', 'mode' => 'create'],
            'edit' => ['category' => 'form', 'type' => 'base', 'subtype' => 'base', 'mode' => 'update'],
        ],
    ],

    'nav' => [
        'icon' => 'ri-shopping-bag-3-line',
        'title' => 'Products Management',
        'order' => 4,
    ],

    'form' => [
        ['field' => 'product_id', 'label' => 'lang:product.product_id', 'rules' => 'trim|required_mod[update]', 'type' => 'hidden', 'subtype' => 'identifier'],
        [
            'field' => 'sale_status',
            'label' => 'lang:product.sale_status',
            'rules' => 'trim',
            'type' => 'select',
            'subtype' => 'selectpicker',
            'default' => 'ready',
            'form_text' => 'Product sale_status',
            'option_attributes' => [
                'option_type' => 'custom',
                'option_data' => ['method' => 'get_lang_options', 'params' => ['product.sale_status', ['ready', 'sale', 'stop']]],
            ],
        ],
        [
            'field' => 'category_id',
            'label' => 'lang:product.category_id',
            'rules' => 'trim',
            'type' => 'select',
            'subtype' => 'selectpicker',
            'option_attributes' => [
                'option_type' => 'model',
                'option_data' => ['model' => 'Model_Category', 'method' => 'getList', 'params' => ['orderBy' => ['category_srt' => 'ASC']]],
                'render' => ['id' => 'category_id', 'text' => 'category_name'],
            ],
        ],
        ['field' => 'product_name', 'label' => 'lang:product.product_name', 'rules' => 'trim|required|max_length[200]', 'type' => 'text'],
        [
            'field' => 'price',
            'label' => 'lang:product.price',
            'rules' => 'trim|required|is_natural_no_zero',
            'type' => 'number',
            'form_text' => 'Product price',
            'attributes' => ['min' => 1, 'max' => 999999999, 'step' => 1],
        ],
        [
            'field' => 'variant_id', 'label' => 'lang:product.variants', 'type' => 'hidden',
            'group' => 'variants',
            'group_attributes' => ['label' => 'lang:product.variants', 'form_text' => 'Product variants', 'type' => 'repeater_manual', 'envelope_name' => true, 'group_repeater' => true, 'repeater_type' => 'manual', 'repeater_id' => 'variant_id'],
        ],
        // 폼을 열 때의 재고. 저장할 때 그 사이 주문으로 바뀌었는지 본다
        [
            'field' => 'stock_read', 'label' => 'lang:product.stock_qty', 'type' => 'hidden',
            'group' => 'variants',
            'group_attributes' => ['label' => 'lang:product.variants', 'form_text' => 'Product variants', 'type' => 'repeater_manual', 'envelope_name' => true, 'group_repeater' => true, 'repeater_type' => 'manual', 'repeater_id' => 'variant_id'],
        ],
        [
            'field' => 'option_name', 'label' => 'lang:product.option_name', 'rules' => 'trim|max_length[100]', 'type' => 'text', 'icon' => 'none', 'form_attributes' => ['detect_changed' => false, 'form_validation' => false],
            'group' => 'variants',
            'group_attributes' => ['label' => 'lang:product.variants', 'form_text' => 'Product variants', 'type' => 'repeater_manual', 'envelope_name' => true, 'group_repeater' => true, 'repeater_type' => 'manual', 'repeater_id' => 'variant_id'],
        ],
        [
            'field' => 'sku', 'label' => 'lang:product.sku', 'rules' => 'trim|max_length[50]', 'type' => 'text', 'icon' => 'none', 'form_attributes' => ['detect_changed' => false, 'form_validation' => false],
            'group' => 'variants',
            'group_attributes' => ['label' => 'lang:product.variants', 'form_text' => 'Product variants', 'type' => 'repeater_manual', 'envelope_name' => true, 'group_repeater' => true, 'repeater_type' => 'manual', 'repeater_id' => 'variant_id'],
        ],
        [
            'field' => 'price_add', 'label' => 'lang:product.price_add', 'rules' => 'trim', 'type' => 'number', 'icon' => 'none', 'default' => '0', 'attributes' => ['step' => 1], 'form_attributes' => ['detect_changed' => false, 'form_validation' => false],
            'group' => 'variants',
            'group_attributes' => ['label' => 'lang:product.variants', 'form_text' => 'Product variants', 'type' => 'repeater_manual', 'envelope_name' => true, 'group_repeater' => true, 'repeater_type' => 'manual', 'repeater_id' => 'variant_id'],
        ],
        [
            'field' => 'stock_qty', 'label' => 'lang:product.stock_qty', 'rules' => 'trim', 'type' => 'number', 'icon' => 'none', 'default' => '0', 'attributes' => ['min' => 0, 'step' => 1], 'form_attributes' => ['detect_changed' => false, 'form_validation' => false],
            'group' => 'variants',
            'group_attributes' => ['label' => 'lang:product.variants', 'form_text' => 'Product variants', 'type' => 'repeater_manual', 'envelope_name' => true, 'group_repeater' => true, 'repeater_type' => 'manual', 'repeater_id' => 'variant_id'],
        ],
        [
            'field' => 'stock_yn',
            'label' => 'lang:product.stock_yn',
            'rules' => 'trim',
            'type' => 'select',
            'subtype' => 'selectpicker',
            'icon' => 'none',
            'default' => 'Y',
            'form_attributes' => ['detect_changed' => false, 'form_validation' => false],
            'option_attributes' => [
                'option_type' => 'custom',
                'option_data' => ['method' => 'get_lang_options', 'params' => ['product.stock_yn', ['Y', 'N']]],
            ],
            'group' => 'variants',
            'group_attributes' => ['label' => 'lang:product.variants', 'form_text' => 'Product variants', 'type' => 'repeater_manual', 'envelope_name' => true, 'group_repeater' => true, 'repeater_type' => 'manual', 'repeater_id' => 'variant_id'],
        ],
        [
            'field' => 'sort_order', 'label' => 'lang:product.sort_order', 'rules' => 'trim', 'type' => 'number', 'icon' => 'none', 'attributes' => ['min' => 0, 'step' => 1], 'form_attributes' => ['detect_changed' => false, 'form_validation' => false],
            'group' => 'variants',
            'group_attributes' => ['label' => 'lang:product.variants', 'form_text' => 'Product variants', 'type' => 'repeater_manual', 'envelope_name' => true, 'group_repeater' => true, 'repeater_type' => 'manual', 'repeater_id' => 'variant_id'],
        ],
        [
            'field' => 'thumbnail',
            'label' => 'lang:product.thumbnail',
            'rules' => 'trim',
            'type' => 'custom',
            'subtype' => 'dropzone-single',
            // 서버 허용 형식(custom_upload_config thumbnail_upload_config)과 같게
            'attributes' => ['accept' => 'image/jpeg,image/png,image/gif'],
        ],
        ['field' => 'thumbnail_alt', 'label' => 'lang:product.thumbnail_alt', 'rules' => 'trim|max_length[255]', 'type' => 'text', 'form_text' => 'Product alt_text'],
        [
            'field' => 'file_id', 'label' => 'lang:product.images', 'type' => 'hidden',
            'group' => 'images',
            'group_attributes' => ['label' => 'lang:product.images', 'form_text' => 'Product images', 'type' => 'repeater_manual', 'envelope_name' => true, 'group_repeater' => true, 'repeater_type' => 'manual', 'repeater_id' => 'file_id'],
        ],
        [
            'field' => 'image',
            'label' => 'lang:product.image',
            'type' => 'file',
            'icon' => 'none',
            'attributes' => ['accept' => 'image/jpeg,image/png,image/gif'],
            'form_attributes' => ['with_list' => true, 'list_type' => 'thumbnail', 'form_validation' => false],
            'group' => 'images',
            'group_attributes' => ['label' => 'lang:product.images', 'form_text' => 'Product images', 'type' => 'repeater_manual', 'envelope_name' => true, 'group_repeater' => true, 'repeater_type' => 'manual', 'repeater_id' => 'file_id'],
        ],
        [
            'field' => 'alt_text', 'label' => 'lang:product.alt_text', 'rules' => 'trim|max_length[255]', 'type' => 'text', 'icon' => 'none', 'form_attributes' => ['detect_changed' => false, 'form_validation' => false],
            'group' => 'images',
            'group_attributes' => ['label' => 'lang:product.images', 'form_text' => 'Product images', 'type' => 'repeater_manual', 'envelope_name' => true, 'group_repeater' => true, 'repeater_type' => 'manual', 'repeater_id' => 'file_id'],
        ],
        [
            'field' => 'sort_order', 'label' => 'lang:product.sort_order', 'rules' => 'trim', 'type' => 'number', 'icon' => 'none', 'attributes' => ['min' => 0, 'step' => 1], 'form_attributes' => ['detect_changed' => false, 'form_validation' => false],
            'group' => 'images',
            'group_attributes' => ['label' => 'lang:product.images', 'form_text' => 'Product images', 'type' => 'repeater_manual', 'envelope_name' => true, 'group_repeater' => true, 'repeater_type' => 'manual', 'repeater_id' => 'file_id'],
        ],
        // 저장 때 서버가 HTML 을 정화한다 (sanitize_rich_html)
        ['field' => 'content', 'label' => 'lang:product.content', 'rules' => 'trim', 'type' => 'textarea', 'subtype' => 'quill'],
        ['field' => 'cost_price', 'label' => 'lang:product.cost_price', 'rules' => 'trim|is_natural', 'type' => 'number', 'form_text' => 'Product internal', 'attributes' => ['min' => 0, 'max' => 999999999, 'step' => 1]],
        ['field' => 'memo', 'label' => 'lang:product.memo', 'rules' => 'trim|max_length[5000]', 'type' => 'textarea', 'form_text' => 'Product internal'],
    ],

    'list' => [
        ['field' => 'product_id', 'label' => 'lang:product.product_id', 'type' => 'hidden', 'subtype' => 'identifier'],
        ['field' => 'thumbnail', 'label' => 'lang:product.thumbnail', 'type' => 'img', 'orderable' => false],
        ['field' => 'product_name', 'label' => 'lang:product.product_name'],
        // 이름과 재고는 api/Products::transformList 가 붙인다
        ['field' => 'category_name', 'label' => 'lang:product.category_id', 'orderable' => false],
        ['field' => 'price', 'label' => 'lang:product.price'],
        ['field' => 'stock', 'label' => 'lang:product.stock', 'orderable' => false],
        ['field' => 'sale_status', 'label' => 'lang:product.sale_status'],
        ['field' => 'created_dt', 'label' => 'lang:common.created_dt'],
    ],

    'filter' => [
        'filters' => [
            [
                'field' => 'category_id',
                'label' => 'lang:product.category_id',
                'type' => 'select',
                'subtype' => 'select2',
                'option_attributes' => [
                    'option_type' => 'model',
                    'option_data' => ['model' => 'Model_Category', 'method' => 'getList', 'params' => ['orderBy' => ['category_srt' => 'ASC']]],
                    'render' => ['id' => 'category_id', 'text' => 'category_name'],
                ],
                'filter_attributes' => ['type' => 'where'],
            ],
            [
                'field' => 'sale_status',
                'label' => 'lang:product.sale_status',
                'type' => 'select',
                'subtype' => 'select2',
                'option_attributes' => [
                    'option_type' => 'custom',
                    'option_data' => ['method' => 'get_lang_options', 'params' => ['product.sale_status', ['ready', 'sale', 'stop']]],
                ],
                'filter_attributes' => ['type' => 'where'],
            ],
            [
                'field' => 'product_name',
                'label' => 'lang:product.product_name',
                'type' => 'text',
                'filter_attributes' => ['type' => 'like'],
            ],
        ],
    ],

    'model' => 'Model_Product',
];
