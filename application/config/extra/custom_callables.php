<?php
/**
 * 빌더 설정에 적을 수 있는 이름 가운데 이 프로젝트가 더하는 것 (빌더-264, docs/builder/resources.md 6-1장).
 * 템플릿의 이름은 Resource_checker::CALLABLES 에 있다. $config 가 아니라 검사기가 이 파일을 직접 읽으므로 resource_apply 의 JSON 으로는 바꿀 수 없다.
 * 여기 적은 이름은 바깥에서 만든 JSON 도 인자를 정해 부르거나 읽을 수 있다. 파일·명령·메일·저장을 하는 함수와 개인 정보·토큰·결제의 표는 적지 않는다.
 */
return [
    // 칸의 rules: MY_Form_validation 에 더한 메서드, 화면 JS 에만 있는 규칙, callback_{컨트롤러 함수}, 값을 받는 PHP 함수
    'rules' => [],
    // option_type custom 의 method (전역 함수)
    'functions' => [],
    // option_type model 의 method (모델 메서드)
    'model_methods' => [],
    // option_type method 의 method, 메서드 설정의 properties.perform (컨트롤러 메서드)
    'controller_methods' => [],
    // option_type db 의 table
    'tables' => [],
    // 관리자의 option_type model 과 레코드 고르기 칸의 model. 'Model_Xxx' 또는 한 메서드만 'Model_Xxx::getList'
    'models' => [],
    // 사용자 페이지의 같은 자리. 방문자가 보게 되고, 공개하지 않은 행도 나간다
    'web_models' => [],
    // 공개 데이터(public)의 model·access.model·files.model
    'public_models' => [],
    // is_unique·edit_unique·check_conditions·required_if_empty_data·required_if_empty_file·max_files 가 보는 '표.칸'
    'rule_columns' => [],
    // 상세를 열 때 PUT 하는 API 이름 (readApi). 열람 기록만 하는 API 를 적는다
    'read_apis' => [],
    // 화면 JS 의 전역 함수: render.callback, onclick.kind, onchange, onload, change_after, option_type script, 버튼 action
    'screen_functions' => [],
];
