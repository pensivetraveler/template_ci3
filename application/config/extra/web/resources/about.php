<?php
/**
 * 예시: 소개(/about). 글자와 링크만 바꿔 쓴다. 쓰지 않으면 이 파일과 controllers/web/About.php 를 지우고 web_nav_config.php·home.php 의 '/about' 링크를 뺀다
 */
return [
    'route' => [
        'category' => 'page',
        'type' => 'page',
        'subtype' => 'base',
        'methods' => [
            'index' => [
                'category' => 'blank',
                'access' => 'public',
                'seo' => ['title' => '소개', 'description' => '어떤 곳인지 한두 문장으로 적습니다.'],
                'sections' => [
                    ['id' => 'intro', 'width' => 'narrow', 'background' => 'primary-soft'],
                    ['id' => 'story'],
                    ['id' => 'values', 'background' => 'muted'],
                    ['id' => 'place', 'width' => 'narrow'],
                ],
                'widgets' => [
                    ['id' => 'a5k1t9w', 'component' => 'block.text', 'section' => 'intro', 'settings' => [
                        'title' => '소개', 'level' => 'h1', 'align' => 'center', 'html' => '<p>무엇을 위해 시작했는지 한 문장으로 적습니다.</p>',
                    ]],

                    ['id' => 'a8d4m2f', 'component' => 'block.text', 'section' => 'story', 'colspan' => ['base' => 12, 'lg' => 6], 'settings' => [
                        'title' => '걸어온 길', 'html' => '<p>시작한 때와 까닭, 지금까지 한 일을 적습니다.</p><p>숫자나 사례가 있으면 함께 적습니다.</p>',
                    ]],
                    ['id' => 'a2v6x0r', 'component' => 'block.text', 'section' => 'story', 'colspan' => ['base' => 12, 'lg' => 6], 'settings' => [
                        'title' => '연혁', 'html' => '<ul><li>셋째 해: 있었던 일</li><li>둘째 해: 있었던 일</li><li>첫해: 시작</li></ul>',
                    ]],

                    ['id' => 'v7n3c8j', 'component' => 'block.text', 'section' => 'values', 'settings' => ['title' => '중요하게 여기는 것', 'align' => 'center']],
                    ['id' => 'v1g9b5z', 'component' => 'block.repeat', 'section' => 'values', 'settings' => ['columns' => 3, 'items' => [
                        ['title' => '첫째 기준', 'text' => '일할 때 지키는 것을 적습니다.'],
                        ['title' => '둘째 기준', 'text' => '일할 때 지키는 것을 적습니다.'],
                        ['title' => '셋째 기준', 'text' => '일할 때 지키는 것을 적습니다.'],
                    ]]],

                    ['id' => 'l4q2h7e', 'component' => 'block.text', 'section' => 'place', 'settings' => ['title' => '오시는 길', 'align' => 'center', 'html' => '<p>주소와 가까운 역, 주차 안내를 적습니다.</p>']],
                    ['id' => 'l9s6y3p', 'component' => 'block.button', 'section' => 'place', 'settings' => ['text' => '문의하기', 'url' => 'mailto:contact@example.com', 'align' => 'center']],
                ],
            ],
        ],
    ],
];
