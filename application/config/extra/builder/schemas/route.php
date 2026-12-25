<?php
/**
 * route_config 항목과 그 methods 항목의 schema (빌더-131, docs/builder/resources.md 6장, route-method-nav.md 3·4장).
 * 형식은 칸 컴포넌트 props schema(components.md 3장)와 같다. 읽는 곳: Resource_checker(검사만 — 런타임 기본값은 builder_route_config·builder_method_config).
 * 쓰이지 않는 키(route-method-nav.md 의 "미구현")도 알려진 키로 적어 둔다 — 지우지 않는 확장 지점.
 */
return [
    'name' => 'schema.route',
    'description' => 'route_config[{class}] entry and its methods (route-method-nav.md sections 3 and 4).',

    'definitions' => [
        // route_config 의 키(클래스 URL 이름)·methods 의 키(URL 세그먼트)
        'url_name' => ['type' => 'string', 'pattern' => '^[A-Za-z][A-Za-z0-9_]*$', 'structure' => true],
        // {kind}_{값}_config 의 가운데가 되는 설정 이름
        'config_name' => ['type' => 'string', 'pattern' => '^[a-z0-9_]*$', 'structure' => true],

        'route_entry' => [
            'type' => 'object',
            'props' => [
                'category' => ['type' => 'string', 'ref' => 'structure_name', 'description' => 'Not read (page/api intent).'],
                'type' => ['type' => 'string', 'ref' => 'structure_name', 'description' => 'Selects route_{type}_* defaults.'],
                'subtype' => ['type' => 'string', 'ref' => 'structure_name'],
                'methods' => ['type' => 'object', 'required' => true, 'not_empty' => true, 'key_ref' => 'url_name', 'values' => 'method_entry'],
                'properties' => [
                    'type' => 'object',
                    'props' => [
                        'baseMethod' => ['type' => 'string', 'ref' => 'url_name', 'method_ref' => true],
                        'allows' => ['type' => 'list', 'items' => ['ref' => 'url_name', 'method_ref' => true]],
                        'noIndex' => ['type' => 'bool'],
                        'allowNoLogin' => ['type' => 'bool'],
                        'includes' => [
                            'type' => 'object',
                            'props' => [
                                'head' => ['type' => 'bool'], 'header' => ['type' => 'bool'], 'modalPrepend' => ['type' => 'bool'],
                                'modalAppend' => ['type' => 'bool'], 'footer' => ['type' => 'bool'], 'tail' => ['type' => 'bool'],
                            ],
                        ],
                        'identifier' => ['type' => 'list', 'items' => 'field_name'],
                        'noIdentifier' => ['type' => 'bool'],
                        'formExist' => ['type' => 'bool', 'description' => 'Not read at route level.'],
                    ],
                ],
            ],
        ],

        'method_entry' => [
            'type' => 'object',
            'props' => [
                'category' => ['type' => 'string', 'enum' => ['base', 'list', 'form', 'view', 'excel', 'action', 'blank'], 'description' => 'blank: no resource or record, every widget picks its own.'],
                'type' => ['type' => 'string', 'ref' => 'structure_name', 'description' => 'form: layout/form_{type}.php.'],
                'subtype' => ['type' => 'string', 'ref' => 'structure_name', 'description' => 'view: layout/view_{subtype}.php.'],
                // 화면 권한 자리 (route-method-nav.md "mode와 메뉴 권한"). 칸 규칙 mode(field._base)와 다른 enum
                'mode' => ['type' => 'string', 'enum' => ['', 'read', 'create', 'update', 'delete', 'export', 'import', 'authenticate', 'process']],
                // web 플랫폼만: 누가 여는지 (v5-web-pages.md 2-4). 등급은 목록으로 적는다. 플랫폼·빠진 값은 Resource_checker::checkAccess
                'access' => ['type' => 'mixed', 'accepts' => ['string', 'list'], 'enum' => ['public', 'guest', 'member'], 'items' => 'user_code', 'description' => 'web only: public | guest | member | list of user_cd.'],
                // web 플랫폼만: 제목·검색 정보 (v5-web-pages.md 2-6). properties.seo(미구현 불 값)와 다른 키다
                'seo' => [
                    'type' => 'object',
                    'description' => 'web only: page title, description, share image (site path or http(s) URL), noindex.',
                    'props' => [
                        'title' => ['type' => 'lang'],
                        'description' => ['type' => 'lang'],
                        'image' => ['type' => 'string', 'pattern' => '^(https?://[A-Za-z0-9._:/?#@!$&()*+,;=%-]+|/?[A-Za-z0-9_.%-][A-Za-z0-9_./%-]*)$'],
                        'noindex' => ['type' => 'bool'],
                        'bind' => [
                            'type' => 'object', 'description' => 'Screen with a block.record: public columns of its record that replace the values above.',
                            'props' => ['title' => ['ref' => 'public_field'], 'description' => ['ref' => 'public_field'], 'image' => ['ref' => 'public_field']],
                        ],
                    ],
                ],
                'resourceConfig' => ['type' => 'string', 'ref' => 'config_name', 'config_ref' => ['form', 'list', 'view', 'excel', 'filter', 'tabs']],
                'layout' => [
                    'type' => 'object',
                    'description' => 'allowed: frames in which /{class}/fragment/{method} may return the blocks of this screen (fragment, modal, offcanvas). default is not read.',
                    'props' => [
                        'default' => ['type' => 'string', 'enum' => ['base', 'page', 'modal', 'offcanvas', 'fragment']],
                        'allowed' => ['type' => 'list', 'items' => 'layout_name'],
                        'menu' => ['type' => 'bool', 'description' => 'web only: false leaves out the site menu (web_nav_config).'],
                        'footer' => ['type' => 'bool', 'description' => 'web only: false leaves out the footer.'],
                    ],
                ],
                'actions' => ['type' => 'object', 'key_ref' => 'url_name', 'values' => 'bool_value'],
                'buttons' => ['type' => 'object', 'key_ref' => 'url_name', 'values' => 'method_button'],
                'exports' => [
                    'type' => 'object',
                    'props' => [
                        'print' => ['type' => 'bool'], 'csv' => ['type' => 'bool'], 'excel' => ['type' => 'bool'],
                        'pdf' => ['type' => 'bool'], 'copy' => ['type' => 'bool'],
                    ],
                ],
                'properties' => [
                    'type' => 'object',
                    'props' => [
                        'identifier' => ['type' => 'list', 'items' => 'field_name'],
                        'noIdentifier' => ['type' => 'bool'],
                        'paging' => ['type' => 'bool'],
                        'plugin' => ['type' => 'string', 'enum' => ['', 'datatable']],
                        'isCheckbox' => ['type' => 'bool'],
                        'isRowNumber' => ['type' => 'bool'],
                        'formExist' => ['type' => 'bool'],
                        'formConfig' => ['type' => 'string', 'ref' => 'config_name', 'config_ref' => ['form']],
                        'formType' => ['type' => 'string', 'ref' => 'structure_name'],
                        'formSubType' => ['type' => 'string', 'ref' => 'structure_name'],
                        'formStyle' => ['type' => 'string', 'ref' => 'structure_name'],
                        'filterConfig' => ['type' => 'string', 'ref' => 'config_name', 'config_ref' => ['filter']],
                        'viewConfig' => ['type' => 'mixed', 'accepts' => ['bool', 'string'], 'string_ref' => 'config_name', 'config_ref' => ['view', 'form']],
                        'tabsConfig' => ['type' => 'string', 'ref' => 'config_name', 'config_ref' => ['tabs']],
                        'checkOwner' => ['type' => 'bool'],
                        'isComments' => ['component_prop' => 'block.view.isComments'],
                        'commentApi' => ['component_prop' => 'block.view.commentApi'],
                        'readApi' => ['component_prop' => 'block.view.readApi'],
                        // type log (block.log-list)
                        'display' => ['component_prop' => 'block.log-list.display'],
                        'badge' => ['component_prop' => 'block.log-list.badge'],
                        'details' => ['component_prop' => 'block.log-list.details'],
                        'limit' => ['component_prop' => 'block.log-list.limit'],
                        'interval' => ['component_prop' => 'block.log-list.interval'],
                        // 컨트롤러에 메서드가 없을 때 대신 부를 PHP 메서드 이름 (_remap)
                        'perform' => ['type' => 'string', 'ref' => 'function_name', 'callable' => 'controller_methods'],
                        'redirectUri' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_/-]*$', 'structure' => true],
                        // method_form_article_config·method_excel_base_config 의 미구현 키
                        'editor' => ['type' => 'object', 'props' => ['type' => ['type' => 'string', 'ref' => 'structure_name'], 'imageUpload' => ['type' => 'bool']]],
                        'thumbnail' => ['type' => 'bool'],
                        'attachments' => ['type' => 'bool'],
                        'seo' => ['type' => 'bool'],
                        'preview' => ['type' => 'bool'],
                        'templateDownload' => ['type' => 'bool'],
                        'validateBeforeImport' => ['type' => 'bool'],
                    ],
                ],
                'sections' => ['type' => 'list', 'items' => 'section', 'description' => 'Bands of the screen, top to bottom. A widget picks one with its section key. Read only with widgets.'],
                'widgets' => ['type' => 'list', 'items' => 'widget', 'description' => 'Blocks drawn instead of the preset screen (components.md section 7).'],
            ],
        ],

        'layout_name' => ['type' => 'string', 'enum' => ['base', 'page', 'modal', 'offcanvas', 'fragment']],
        'bool_value' => ['type' => 'bool'],
        'field_name' => ['type' => 'field'],

        // list: add·excel = bool, 그 밖의 키 = 사용자 버튼 {text, classes, action, params} (window[action](this, params))
        // form·view: {key: {text}}
        'method_button' => [
            'type' => 'object',
            'accepts' => ['bool', 'object'],
            'props' => [
                'text' => ['type' => 'lang'],
                'icon' => ['type' => 'string'],
                'classes' => ['type' => 'list', 'accepts' => ['string', 'list'], 'items' => 'css_class', 'separator' => ' '],
                'action' => ['type' => 'string', 'ref' => 'screen_function'],
                'params' => ['type' => 'mixed'],
            ],
        ],
        'css_class' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9_:/.-]+$'],

        // 폭 구간: base 768px 미만, md 768~991px, lg 992px 이상
        'breakpoint' => ['type' => 'string', 'enum' => ['base', 'md', 'lg']],
        // 화면의 구역 (v5-web-pages.md 2-1). 이름만 고르고 색·여백 값은 플랫폼 CSS 가 정한다. enum 은 builder_widget_helper.php 의 SECTION_OPTIONS 와 같다
        'section' => [
            'type' => 'object',
            'props' => [
                'id' => ['type' => 'string', 'pattern' => '^[a-z0-9][a-z0-9-]*$', 'structure' => true, 'required' => true],
                'width' => ['type' => 'string', 'enum' => ['base', 'narrow', 'full'], 'default' => 'base'],
                'background' => ['type' => 'string', 'enum' => ['none', 'primary', 'primary-soft', 'muted', 'dark'], 'default' => 'none'],
                'space' => ['type' => 'string', 'enum' => ['base', 'none', 'sm', 'lg'], 'default' => 'base'],
                'hide' => ['type' => 'list', 'items' => 'breakpoint', 'description' => 'Widths at which the section is not shown. Not a permission.'],
            ],
        ],

        // 화면 위 블록 (componentization-review.md 5-2·5-3). id 는 영소문자·숫자·- (새로 적을 때는 영소문자·숫자 7자), 없으면 로더가 위치 id 를 붙이고 경고.
        // settings 는 컴포넌트의 props 로 본다 (ResourceWidgetCheckTrait)
        'widget' => [
            'type' => 'object',
            'props' => [
                'id' => ['type' => 'string', 'pattern' => '^[a-z0-9][a-z0-9-]*$', 'structure' => true, 'widget_id' => true],
                'component' => ['type' => 'string', 'pattern' => '^block\.[a-z0-9_][a-z0-9_-]*$', 'structure' => true, 'component_ref' => true, 'required' => true],
                'section' => ['type' => 'string', 'pattern' => '^[a-z0-9][a-z0-9-]*$', 'structure' => true, 'description' => 'id of a section of this screen. Empty: the first section.'],
                'colspan' => [
                    'type' => 'mixed', 'accepts' => ['int', 'object'], 'min' => 1, 'max' => 12, 'not_empty' => true,
                    'props' => [
                        'base' => ['type' => 'int', 'min' => 1, 'max' => 12],
                        'md' => ['type' => 'int', 'min' => 1, 'max' => 12],
                        'lg' => ['type' => 'int', 'min' => 1, 'max' => 12],
                    ],
                    'description' => 'Bootstrap columns. int: md and up, one row below. Object: per width, a missing one follows the narrower one. Default 12.',
                ],
                'hide' => ['type' => 'list', 'items' => 'breakpoint', 'description' => 'Widths at which the block is not shown. Looks only: the HTML is still sent, so it is not a permission.'],
                'lock' => ['type' => 'bool', 'description' => 'true: the customer stage of the page editor (PAGE_EDITOR=publish) cannot change this block, and values published before are not drawn.'],
                'settings' => ['type' => 'object'],
            ],
        ],
    ],

    // 이 schema 가 보는 설정: route_config = {클래스: route_entry}
    'root' => ['type' => 'object', 'key_ref' => 'url_name', 'values' => 'route_entry'],
];
