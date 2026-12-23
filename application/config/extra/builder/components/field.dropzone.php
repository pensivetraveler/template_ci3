<?php
/**
 * 끌어놓기 파일 칸 (Dropzone). docs/builder/components.md
 * 고른 파일은 자동 업로드하지 않고 폼 저장 때 getFormData() 가 Dropzone 인스턴스에서 {field} 로 함께 보낸다(등록표 read).
 * 저장은 일반 파일 칸과 같다(API uploadFileInList, 모델 fileList) — save 는 그 사실의 표시일 뿐 판정에 쓰지 않는다.
 *   custom.dropzone-single  페이지 폼(base·grid), 파일 하나
 *   custom.dropzone-full    페이지 폼(base), 넓은 영역
 *   file.dropzone           목록 사이드 폼
 *   file.dropzone-full      부분 구현 — 숨긴 일반 파일 입력만 그린다
 * file.* 는 저장된 파일을 드롭존에 미리보기로 넣지 않으므로 js 가 null 이다(플러그인 걸기·읽기는 화면에 .dropzone-wrapper 가 있으면 된다).
 */
return [
    'name' => 'field.dropzone',
    'title' => 'File (dropzone)',
    'description' => 'Drag-and-drop file input. Files are sent together when the form is saved.',
    'category' => 'file',
    'version' => 1,
    'props' => [],
    'assets' => ['dropzone'],
    'variants' => [
        'custom.dropzone-single' => ['class' => ['form-input_custom']],
        'custom.dropzone-full' => [
            'class' => ['form-input_custom'],
            'render' => ['path' => 'view', 'view' => 'dropzone', 'form_types' => ['base']],
        ],
        'file.dropzone' => [
            'render' => ['path' => 'view', 'view' => 'dropzone', 'form_types' => ['side']],
            'js' => null,
        ],
        'file.dropzone-full' => [
            'class' => ['input-dropzone', 'd-none'],
            'render' => ['path' => 'input'],
            'js' => null,
        ],
    ],
    'render' => ['path' => 'view', 'view' => 'dropzone', 'form_types' => ['base', 'grid']],
    'js' => 'field.dropzone',
    'save' => ['file' => true],
];
