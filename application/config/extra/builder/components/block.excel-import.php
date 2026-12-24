<?php
/**
 * 엑셀 가져오기 (BuilderExcelImport): 샘플 내려받기, 파일 미리보기·수정, 검증과 저장. docs/builder/components.md 7-9
 * 바탕은 리소스의 excel 메서드(excel_{class}_config, 없으면 form 설정)이고, 그 메뉴의 import 권한이 있어야 그린다.
 * 받을 필드는 API 가 class 이름으로 정하므로 헤더 설정(config)을 따로 고르는 자리는 두지 않는다.
 */
return [
    'name' => 'block.excel-import',
    'title' => 'Excel import',
    'description' => 'Upload an Excel file, check and edit the rows, then insert them through the API of the resource.',
    'category' => 'data',
    'version' => 1,
    'kind' => 'excel',
    'platforms' => ['admin'],
    'props' => [
        'resource' => ['type' => 'string', 'ref' => 'url_name', 'route_ref' => true, 'description' => 'route_config class with an excel method. Empty: the resource of the screen. Checked against the import permission of its menu.'],
        'method' => ['type' => 'string', 'ref' => 'url_name', 'description' => 'Excel method of the resource. Empty: first excel method.'],
        'title' => ['type' => 'lang', 'overridable' => true, 'description' => 'Card title.'],
        'api' => ['type' => 'string', 'pattern' => '^[A-Za-z][A-Za-z0-9_/]*$', 'structure' => true, 'description' => 'API path when it differs from the class name.'],
    ],
    'render' => ['path' => 'block', 'view' => 'block_excel'],
    'js' => 'block.excel-import',
    'save' => [],
];
