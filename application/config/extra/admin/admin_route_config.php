<?php defined('BASEPATH') OR exit('No direct script access allowed');

$config['admin_route_config_loaded'] = true;

$config['route_config'] = [
    'auth' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'properties' => [
            'baseMethod' => 'login',
            'allowNoLogin' => true,
            'includes' => [
                'head' => true,
                'header' => false,
                'modalPrepend' => true,
                'modalAppend' => false,
                'footer' => false,
                'tail' => true,
            ],
        ],
        'methods' => [
            'login' => [
                'category' => 'form',
                'type' => 'auth',
                'subtype' => 'login',
            ],
            'findId' => [
                'category' => 'form',
                'type' => 'auth',
                'subtype' => 'find_id',
            ],
            'findPassword' => [
                'category' => 'form',
                'type' => 'auth',
                'subtype' => 'find_password',
            ],
            'resetPassword' => [
                'category' => 'form',
                'type' => 'auth',
                'subtype' => 'reset_password',
            ],
        ],
    ],
	'dashboard' => [
		'category' => 'page',
        'type' => 'page',
		'subtype' => 'base',
		'properties' => [
			'baseMethod' => 'view',
			'allows' => ['view'],
            'noIdentifier' => true,
		],
        'methods' => [
            'view' => [
                'category' => 'blank',
                // 볼 권한이 없는 블록은 서버가 뺀다 (docs/builder/components.md 7장)
                'widgets' => [
                    [
                        'id' => 'n5d8v1x',
                        'component' => 'block.stat',
                        'colspan' => 3,
                        'settings' => [
                            'resource' => 'articles',
                            'title' => 'lang:New Articles',
                            'icon' => 'ri-quill-pen-line',
                            'date' => 'created_dt',
                            'unit' => 'day',
                            'period' => 30,
                        ],
                    ],
                    [
                        'id' => 'a2h7j4s',
                        'component' => 'block.stat',
                        'colspan' => 3,
                        'settings' => [
                            'resource' => 'articles',
                            'title' => 'lang:All Articles',
                            'icon' => 'ri-article-line',
                        ],
                    ],
                    [
                        'id' => 'b6y3g9e',
                        'component' => 'block.stat',
                        'colspan' => 3,
                        'settings' => [
                            'resource' => 'companies',
                            'title' => 'lang:Companies',
                            'icon' => 'ri-building-line',
                        ],
                    ],
                    [
                        'id' => 'u8z1f5k',
                        'component' => 'block.stat',
                        'colspan' => 3,
                        'settings' => [
                            'resource' => 'administrators',
                            'title' => 'lang:Administrators',
                            'icon' => 'ri-team-line',
                        ],
                    ],
                    [
                        'id' => 'q4w7c2h',
                        'component' => 'block.chart',
                        'settings' => [
                            'resource' => 'articles',
                            'title' => 'lang:Articles by Date',
                            'type' => 'line',
                            'group' => 'created_dt',
                            'unit' => 'day',
                            'period' => 30,
                        ],
                    ],
                    [
                        'id' => 'r4m8t2q',
                        'component' => 'block.list',
                        'colspan' => 7,
                        'settings' => [
                            'resource' => 'articles',
                            'title' => 'lang:Recent Articles',
                            'limit' => 5,
                            'paging' => false,
                            'isCheckbox' => false,
                            'buttons' => false,
                            'actions' => ['view' => true, 'edit' => false, 'delete' => false],
                        ],
                    ],
                    [
                        'id' => 'c9w3k6p',
                        'component' => 'block.list',
                        'colspan' => 5,
                        'settings' => [
                            'resource' => 'companies',
                            'title' => 'lang:Recent Companies',
                            'limit' => 5,
                            'paging' => false,
                            'isCheckbox' => false,
                            'formExist' => false,
                            'buttons' => false,
                            'actions' => false,
                        ],
                    ],
                ],
            ],
        ]
	],
    'administrators' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'properties' => [
            'baseMethod' => 'list',
        ],
        'methods' => [
            'list' => [
                'category' => 'list',
                'type' => 'table',
                'subtype' => 'datatable',
                'buttons' => [
                    'excel' => false,
                ],
                'actions' => [
                    'view' => false,
                    'excel' => false,
                ],
                'properties' => [
                    'formExist' => true,
                ],
            ],
        ],
    ],
    // 시각 빌더의 편집 화면. 편집기를 연 곳에서 편집 권한이 있을 때만 열린다 (controllers/admin/PageEditor.php)
    'pageEditor' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'methods' => [
            'index' => [
                'category' => 'blank',
            ],
            // 화면이 아니다(주소로 열면 404). 메뉴 권한 화면에 수정(U) 자리를 켠다: 고객사 단계에서 고치고 게시하는 권한
            'edit' => [
                'category' => 'action',
                'mode' => 'update',
            ],
        ],
    ],
    // 가입 승인: 승인을 기다리는 회원 목록. 메뉴 없이 머리글 알림으로 들어오고, 등급은 컨트롤러와 API 가 본다
    'userApprovals' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'properties' => [
            'baseMethod' => 'list',
        ],
        'methods' => [
            'list' => [
                'category' => 'list',
                'type' => 'table',
                'subtype' => 'datatable',
                'buttons' => [
                    'add' => false,
                    'excel' => false,
                ],
                'actions' => [
                    'view' => false,
                    'edit' => false,
                    'delete' => false,
                    'excel' => false,
                ],
                'properties' => [
                    'formExist' => false,
                ],
            ],
        ],
    ],
    'partners' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'properties' => [
            'baseMethod' => 'list',
        ],
        'methods' => [
            'list' => [
                'category' => 'list',
                'type' => 'table',
                'subtype' => 'datatable',
                'buttons' => [
                    'excel' => false,
                ],
                'actions' => [
                    'view' => false,
                    'excel' => false,
                ],
                'properties' => [
                    'formExist' => true,
                ],
            ],
        ],
    ],
    'partnerAuth' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'properties' => [
            'baseMethod' => 'list',
        ],
        'methods' => [
            'list' => [
                'category' => 'list',
                'type' => 'table',
                'subtype' => 'datatable',
                'buttons' => [
                    'add' => false,
                    'excel' => false,
                    'fillDefault' => [
                        'text' => 'Fill Default Auth',
                        'classes' => ['btn','btn-outline-primary','waves-effect','waves-light','my-5','me-2'],
                        'action' => 'fillDefaultAuth',
                        'params' => ['field' => 'partner_id'],
                    ],
                    'resetDB' => [
                        'text' => 'DB 초기화',
                        'classes' => ['btn','btn-warning','waves-effect','waves-light','my-5'],
                        'action' => 'resetMenuAuthDB',
                    ],
                ],
                'actions' => [
                    'view' => false,
                    'edit' => false,
                    'delete' => false,
                ],
                'properties' => [
                    'formExist' => false,
                ],
            ],
        ],
    ],
    'categories' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'properties' => [
            'baseMethod' => 'list',
        ],
        'methods' => [
            'list' => [
                'category' => 'list',
                'type' => 'table',
                'subtype' => 'datatable',
                'buttons' => [
                    'excel' => false,
                ],
                'actions' => [
                    'view' => false,
                    'excel' => false,
                ],
                'properties' => [
                    'formExist' => true,
                ],
            ],
        ],
    ],
    // 게시판 관리: 게시판(tbl_board) 목록 + 옆 폼으로 등록·수정 (카테고리와 같은 방식), 조회는 모달 상세
    'boards' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'properties' => [
            'baseMethod' => 'list',
        ],
        'methods' => [
            'list' => [
                'category' => 'list',
                'type' => 'table',
                'subtype' => 'datatable',
                'buttons' => [
                    'excel' => false,
                ],
                'actions' => [
                    'view' => true,
                    'excel' => false,
                ],
                'properties' => [
                    'formExist' => true,
                    // view 설정이 없으면 폼 설정의 필드를 읽기 전용으로 보여 준다
                    'viewConfig' => true,
                ],
            ],
        ],
    ],
    // 게시글 관리: 목록(게시판 필터) → 등록·수정 페이지, 상세(본문 + 댓글)
    'articles' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'properties' => [
            'baseMethod' => 'list',
        ],
        'methods' => [
            'list' => [
                'category' => 'list',
                'type' => 'table',
                'subtype' => 'datatable',
                'buttons' => [
                    'excel' => false,
                ],
                'actions' => [
                    'view' => true,
                    'excel' => false,
                ],
                'properties' => [
                    'formExist' => false,
                ],
            ],
            'add' => [
                'category' => 'form',
                'type' => 'base',
                'subtype' => 'base',
                'mode' => 'create',
            ],
            'edit' => [
                'category' => 'form',
                'type' => 'base',
                'subtype' => 'base',
                'mode' => 'update',
            ],
            'view' => [
                'category' => 'view',
                'type' => 'base',
                'subtype' => 'article',
                'properties' => [
                    'isComments' => true,
                    // 상세를 열 때 조회수·읽음 기록 (api/ArticleRead)
                    'readApi' => 'articleRead',
                ],
            ],
        ],
    ],
    'companies' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'properties' => [
            'baseMethod' => 'list',
        ],
        'methods' => [
            'list' => [
                'category' => 'list',
                'type' => 'table',
                'subtype' => 'datatable',
                'resourceConfig' => 'company',
                'buttons' => [
                    'excel' => false,
                ],
                'actions' => [
                    'view' => false,
                    'excel' => false,
                ],
                'properties' => [
                    'formExist' => true,
                    'formConfig' => 'company',
                ]
            ]
        ]
    ],
    'projects' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'properties' => [
            'baseMethod' => 'list',
            'allows' => ['list','add','edit'],
        ],
        'methods' => [
            'list' => [
                'category' => 'list',
                'type' => 'table',
                'subtype' => 'datatable',
                'buttons' => [
                    'excel' => false,
                ],
                'actions' => [
                    'view' => false,
                    'excel' => false,
                ],
                'properties' => [
                    'formExist' => false,
                ],
            ],
            'add' => [
                'category' => 'form',
                'type' => 'base',
                'subtype' => 'grid',
                'mode' => 'create',
            ],
            'edit' => [
                'category' => 'form',
                'type' => 'base',
                'subtype' => 'grid',
                'mode' => 'update',
            ],
        ],
    ],
    'myinfo' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'properties' => [
            'baseMethod' => 'edit',
        ],
        'methods' => [
            'edit' => [
                'category' => 'form',
                'type' => 'base',
                'subtype' => 'base',
                'resourceConfig' => 'myinfo',
                'mode' => 'update',
            ],
        ],
    ],
    'visitors' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'properties' => [
            'noIndex' => true,
            'noIdentifier' => true,
        ],
        'methods' => [
            'list' => [
                'category' => 'list',
                'type' => 'table',
                'subtype' => 'datatable',
                'buttons' => [
                    'excel' => false,
                    'add' => false,
                ],
                'actions' => [
                    'edit' => false,
                    'view' => false,
                    'excel' => false,
                    'delete' => false,
                ],
                'properties' => [
                    'formExist' => true,
                ],
            ],
        ]
    ],
    'logs' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'properties' => [
            'noIndex' => true,
            'noIdentifier' => true,
        ],
        'methods' => [
            'userAccess' => [
                'category' => 'list',
                'type' => 'log',
                'subtype' => 'access',
                'buttons' => [
                    'excel' => false,
                    'add' => false,
                ],
                'actions' => [
                    'edit' => false,
                    'view' => false,
                    'excel' => false,
                    'delete' => false,
                ],
            ],
            'errors' => [
                'category' => 'list',
                'type' => 'log',
                'subtype' => 'error',
            ]
        ]
    ],
    'system' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'properties' => [
            'noIndex' => true,
            'noIdentifier' => true,
            'baseMethod' => 'sysCfg',
        ],
        'methods' => [
            'sysCfg' => [
                'category' => 'form',
                'type' => 'base',
                'subtype' => 'side',
                'resourceConfig' => 'sys_cfg',
                'mode' => 'update',
                // 안에 옆 폼(오프캔버스)이 있어 모달·오프캔버스 틀에는 담지 않는다 (sysCode 도 같다)
                'layout' => ['allowed' => ['page', 'fragment']],
            ],
            'sysCode' => [
                'category' => 'list',
                'type' => 'table',
                'subtype' => 'datatable',
                'resourceConfig' => 'sys_code',
                'actions' => [
                    'edit' => true,
                ],
                'buttons' => [
                    'add' => true,
                    'excel' => false,
                    'editBigCd' => [
                        'text' => 'Edit Big Cd',
                        'classes' => 'edit-big-cd btn btn-outline-primary waves-effect waves-light me-4',
                    ],
                    'deleteBigCd' => [
                        'text' => 'Delete Big Cd',
                        'classes' => 'delete-big-cd btn btn-outline-danger waves-effect waves-light me-4',
                    ],
                ],
                'properties' => [
                    'formExist' => true,
                    'formConfig' => 'sys_code'
                ],
                'layout' => ['allowed' => ['page', 'fragment']],
            ],
            'menuList' => [
                'category' => 'form',
                'type' => 'menu',
                'subtype' => 'menu_list',
                'resourceConfig' => 'menu_list',
                // 안에 옆 폼(오프캔버스)이 있어 모달·오프캔버스 틀에는 담지 않는다
                'layout' => ['allowed' => ['page', 'fragment']],
            ],
            'menuAuth' => [
                'category' => 'list',
                'type' => 'table',
                'subtype' => 'datatable',
                'actions' => [
                    'view' => false,
                    'edit' => false,
                    'delete' => false,
                ],
                'buttons' => [
                    'add' => false,
                    'excel' => false,
                    'fillDefault' => [
                        'text' => 'Fill Default Auth',
                        'classes' => ['btn','btn-outline-primary','waves-effect','waves-light','me-2'],
                        'action' => 'fillDefaultAuth',
                        'params' => ['field' => 'grade_cd'],
                    ],
                    'resetDB' => [
                        'text' => 'DB 초기화',
                        'classes' => ['btn','btn-warning','waves-effect','waves-light'],
                        'action' => 'resetMenuAuthDB',
                    ],
                ],
                'properties' => [
                    'filterConfig' => 'menu_auth',
                    'isRowNumber' => false,
                ],
                'resourceConfig' => 'menu_auth',
            ],
        ],
    ],
];
