<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 편집 화면에 보이는 블록과 칸의 이름 (controllers/admin/PageEditor.php). 블록 패널은 여기 적은 차례로 나온다.
 *   블록 => ['title', 'description', 'props' => [칸 => ['label', 'help', 'options' => [값 => 이름], 'error', 'item' => 목록 항목의 이름, 'props' => 안의 칸들]], 'sample' => [칸 => 새로 넣을 때의 글]]
 * 적지 않은 것은 블록 정의의 영어 title·prop 이름·값으로 보인다. error 는 서버가 그 칸의 값을 거절했을 때의 안내다.
 * 파생 프로젝트의 이름은 이 파일 대신 component_web_lang.php 에 같은 모양으로 적는다 (docs/builder/components.md 7-13)
 */
$align = ['start' => '왼쪽', 'center' => '가운데', 'end' => '오른쪽'];

// 위 메뉴·바닥글의 링크 하나 (편집 화면의 "사이트 모양")
$siteLink = ['text' => ['label' => '글자'], 'url' => ['label' => '갈 주소'], 'new_tab' => ['label' => '새 창에서 열기'], 'access' => ['label' => '보일 사람']];

$lang['component'] = [
    'block.text' => [
        'title' => '글',
        'description' => '제목과 문단',
        'props' => [
            'title' => ['label' => '제목'],
            'html' => ['label' => '본문'],
            'align' => ['label' => '정렬', 'options' => $align],
            'level' => ['label' => '제목 크기', 'help' => '가장 큰 제목은 한 페이지에 하나만 두세요.', 'options' => ['h1' => '가장 크게', 'h2' => '크게', 'h3' => '작게']],
        ],
        'sample' => ['title' => '새 제목', 'html' => '<p>여기에 글을 적습니다.</p>'],
    ],
    'block.image' => [
        'title' => '이미지',
        'description' => '사진이나 그림 한 장',
        'props' => [
            'src' => ['label' => '이미지 주소', 'help' => '올리거나 고르면 저절로 채워집니다. 직접 적을 때는 https:// 나 / 로 시작합니다.'],
            'alt' => ['label' => '이미지 설명', 'help' => '이미지를 볼 수 없는 사람에게 읽어 주는 글입니다. 읽을 내용이 없는 꾸밈 이미지만 비워 두세요.', 'error' => '링크가 있는 이미지는 설명을 비울 수 없습니다. 어디로 가는 링크인지 적으세요.'],
            'link' => ['label' => '눌렀을 때 갈 주소', 'help' => '예: https://example.com, /about. 비우면 눌러도 움직이지 않습니다.'],
            'new_tab' => ['label' => '새 창에서 열기'],
            'ratio' => ['label' => '자르는 비율', 'help' => '고르면 칸의 폭을 채우고, 비율에서 벗어난 부분은 잘립니다.', 'options' => ['' => '자르지 않음', '1x1' => '1:1 (정사각형)', '4x3' => '4:3', '16x9' => '16:9 (가로로 넓게)', '21x9' => '21:9 (아주 넓게)']],
            'width' => ['label' => '원본 가로 크기', 'help' => '이미지 파일의 가로 픽셀 수입니다. 세로와 함께 적으면 이미지가 늦게 떠도 아래 글이 밀리지 않습니다. 자르는 비율을 골랐으면 필요 없습니다.'],
            'height' => ['label' => '원본 세로 크기', 'help' => '이미지 파일의 세로 픽셀 수입니다.'],
        ],
        'sample' => ['alt' => '예시 이미지'],
    ],
    'block.button' => [
        'title' => '버튼',
        'description' => '누르면 다른 곳으로 가는 버튼',
        'props' => [
            'text' => ['label' => '버튼 글자'],
            'url' => ['label' => '눌렀을 때 갈 주소', 'help' => '예: https://example.com, /about, mailto:help@example.com, tel:02-123-4567'],
            'new_tab' => ['label' => '새 창에서 열기'],
            'style' => ['label' => '버튼 모양', 'options' => ['primary' => '채운 색', 'outline-primary' => '테두리만', 'label-primary' => '옅은 색']],
            'align' => ['label' => '놓는 쪽', 'options' => $align],
        ],
        'sample' => ['text' => '버튼'],
    ],
    'block.repeat' => [
        'title' => '카드 목록',
        'description' => '같은 모양의 카드 여러 장',
        'props' => [
            'items' => ['label' => '카드', 'item' => '카드', 'props' => [
                'title' => ['label' => '카드 제목'],
                'text' => ['label' => '설명', 'help' => '줄을 바꾸면 화면에서도 바뀝니다.'],
                'image' => ['label' => '이미지 주소', 'help' => '올리거나 고르면 저절로 채워집니다. 직접 적을 때는 https:// 나 / 로 시작합니다. 비우면 글만 나옵니다.'],
                'alt' => ['label' => '이미지 설명', 'help' => '이미지를 볼 수 없는 사람에게 읽어 주는 글입니다. 읽을 내용이 없는 꾸밈 이미지면 비워 두세요.'],
                'url' => ['label' => '눌렀을 때 갈 주소', 'help' => '비우면 눌러도 움직이지 않습니다.'],
                'new_tab' => ['label' => '새 창에서 열기'],
            ]],
            'resource' => ['label' => '카드로 보일 자료'],
            'bind' => ['label' => '카드에 넣을 항목', 'props' => [
                'title' => ['label' => '제목', 'help' => '이 항목이 비어 있는 자료는 나오지 않습니다.'],
                'text' => ['label' => '설명', 'help' => '꾸밈 없이 글자만 나옵니다.'],
                'image' => ['label' => '이미지', 'help' => '이미지 주소가 들어 있는 항목만 고르세요.'],
                'alt' => ['label' => '이미지 설명'],
                'key' => ['label' => '번호'],
            ]],
            'link' => ['label' => '카드를 눌렀을 때 열 페이지'],
            'filter' => ['label' => '주소의 값으로 거를 항목'],
            'limit' => ['label' => '한 번에 보일 카드 수'],
            'paging' => ['label' => '쪽 번호와 검색 보이기', 'help' => '한 페이지에서 카드 목록 하나만 켤 수 있습니다.'],
            'columns' => ['label' => '한 줄의 카드 수', 'help' => 'PC 에서의 수입니다. 태블릿은 많아야 2장, 휴대폰은 1장입니다.', 'options' => [1 => '1장', 2 => '2장', 3 => '3장', 4 => '4장']],
            'card' => ['label' => '카드 모양', 'options' => ['card' => '상자', 'plain' => '상자 없이']],
            'ratio' => ['label' => '카드 이미지의 비율', 'options' => ['1x1' => '1:1', '4x3' => '4:3', '16x9' => '16:9']],
            'level' => ['label' => '카드 제목의 단계', 'help' => '화면 낭독기와 검색이 읽는 순서입니다. 위에 "크게" 제목이 있으면 그 아래 단계로 둡니다.', 'options' => ['h2' => '큰 제목', 'h3' => '큰 제목의 아래']],
        ],
        'sample' => ['items' => [
            ['title' => '항목 제목', 'text' => '항목의 설명을 적습니다.'],
            ['title' => '항목 제목', 'text' => '항목의 설명을 적습니다.'],
            ['title' => '항목 제목', 'text' => '항목의 설명을 적습니다.'],
        ]],
    ],

    // 정의에 controls 가 없어 새로 넣을 수는 없는 블록. 페이지에 이미 있으면 이 이름으로 보인다
    'block.record' => [
        'title' => '자료 한 건',
        'props' => [
            'resource' => ['label' => '보일 자료'],
            'bind' => ['label' => '보일 항목'],
            'level' => ['label' => '제목 크기', 'options' => ['h1' => '가장 크게', 'h2' => '크게', 'h3' => '작게']],
            'files' => ['label' => '첨부를 받는 주소'],
            'back' => ['label' => '목록으로 돌아가는 링크'],
        ],
    ],
    'block.site-menu' => [
        'title' => '위 메뉴',
        'props' => [
            'logo' => ['label' => '로고 이미지', 'help' => '비우면 사이트 이름이 글자로 나옵니다.'],
            'align' => ['label' => '링크의 자리', 'help' => '넓은 화면에서만 다릅니다. 좁은 화면에서는 "메뉴" 버튼 안에 있습니다.', 'options' => $align],
            'links' => ['label' => '링크', 'help' => '방문자가 열 수 없는 페이지의 링크는 그 방문자에게 보이지 않습니다. 예: 로그인한 사람에게는 로그인 링크가 없습니다. 로그인이나 가입을 쓰지 않는 사이트에서는 그 링크가 나오지 않습니다.', 'item' => '링크', 'props' => $siteLink],
        ],
    ],
    'block.footer' => [
        'title' => '바닥글',
        'props' => [
            'html' => ['label' => '글', 'help' => '상호, 대표자, 주소, 연락처처럼 모든 페이지에 보일 글입니다.'],
            'links' => ['label' => '링크', 'help' => '방문자가 열 수 없는 페이지의 링크는 그 방문자에게 보이지 않습니다. 예: 로그인한 사람에게는 로그인 링크가 없습니다. 로그인이나 가입을 쓰지 않는 사이트에서는 그 링크가 나오지 않습니다.', 'item' => '링크', 'props' => $siteLink],
        ],
    ],
    'block.list' => ['title' => '목록 표'],
    'block.filter' => ['title' => '검색 조건'],
    'block.form' => ['title' => '입력 폼'],
    'block.tabs' => ['title' => '탭이 있는 입력 폼'],
    'block.view' => ['title' => '상세 내용'],
    'block.comments' => ['title' => '댓글'],
    'block.calendar' => ['title' => '달력'],
    'block.chart' => ['title' => '차트'],
    'block.stat' => ['title' => '숫자 카드'],
    'block.modal-trigger' => ['title' => '창을 여는 버튼'],
    'block.excel-import' => ['title' => '엑셀 가져오기'],
    'block.log-list' => ['title' => '로그 목록'],
    'block.menu-list' => ['title' => '메뉴 관리'],
    'block.menu-auth' => ['title' => '메뉴 권한'],
    'block.system-config' => ['title' => '시스템 설정'],
    'block.system-code' => ['title' => '시스템 코드'],
];
