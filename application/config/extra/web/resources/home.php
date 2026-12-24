<?php
/**
 * 예시: 첫 화면(/). 글자와 링크만 바꿔 쓴다. 구역은 sections, 내용은 widgets (docs/builder/components.md 7-12·7-15·7-16)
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
                'seo' => ['title' => '홈', 'description' => '무엇을 하는 곳인지 한두 문장으로 적습니다.'],
                'sections' => [
                    ['id' => 'hero', 'width' => 'narrow', 'background' => 'primary-soft', 'space' => 'lg'],
                    ['id' => 'services'],
                    ['id' => 'steps', 'background' => 'muted'],
                    ['id' => 'faq', 'width' => 'narrow'],
                    ['id' => 'contact', 'width' => 'narrow', 'background' => 'primary'],
                ],
                'widgets' => [
                    ['id' => 'h4t8k2m', 'component' => 'block.text', 'section' => 'hero', 'settings' => [
                        'title' => '한 문장으로 소개하는 자리', 'level' => 'h1', 'align' => 'center',
                        'html' => '<p>누구에게 무엇을 주는지 두 줄 안쪽으로 적습니다.</p>',
                    ]],
                    ['id' => 'b1n6c3x', 'component' => 'block.button', 'section' => 'hero', 'colspan' => ['base' => 6], 'settings' => ['text' => '소개 보기', 'url' => '/about', 'align' => 'end']],
                    ['id' => 'b9f2v7q', 'component' => 'block.button', 'section' => 'hero', 'colspan' => ['base' => 6], 'settings' => ['text' => '문의하기', 'url' => 'mailto:contact@example.com', 'style' => 'outline-primary']],

                    ['id' => 's5r1w8d', 'component' => 'block.text', 'section' => 'services', 'settings' => ['title' => '하는 일', 'align' => 'center']],
                    ['id' => 's7y3p0g', 'component' => 'block.repeat', 'section' => 'services', 'settings' => ['columns' => 3, 'items' => [
                        ['title' => '서비스 하나', 'text' => '고객이 얻는 것을 한두 문장으로 적습니다.'],
                        ['title' => '서비스 둘', 'text' => '고객이 얻는 것을 한두 문장으로 적습니다.'],
                        ['title' => '서비스 셋', 'text' => '고객이 얻는 것을 한두 문장으로 적습니다.'],
                    ]]],

                    ['id' => 'p2j9z4a', 'component' => 'block.text', 'section' => 'steps', 'settings' => ['title' => '진행 순서', 'align' => 'center']],
                    ['id' => 'p6m0e5u', 'component' => 'block.repeat', 'section' => 'steps', 'settings' => ['columns' => 4, 'items' => [
                        ['title' => '1. 문의', 'text' => '필요한 것을 알려 줍니다.'],
                        ['title' => '2. 상담', 'text' => '범위와 일정을 정합니다.'],
                        ['title' => '3. 진행', 'text' => '중간 결과를 함께 봅니다.'],
                        ['title' => '4. 완료', 'text' => '결과를 전하고 사용법을 안내합니다.'],
                    ]]],

                    ['id' => 'q3x7d1b', 'component' => 'block.text', 'section' => 'faq', 'settings' => ['title' => '자주 묻는 질문', 'align' => 'center']],
                    ['id' => 'q8k5h2n', 'component' => 'block.repeat', 'section' => 'faq', 'settings' => ['columns' => 1, 'card' => 'plain', 'items' => [
                        ['title' => '비용은 어떻게 정하나요?', 'text' => '답을 짧게 적습니다.'],
                        ['title' => '기간은 얼마나 걸리나요?', 'text' => '답을 짧게 적습니다.'],
                    ]]],

                    ['id' => 'c4w9g6s', 'component' => 'block.text', 'section' => 'contact', 'settings' => ['title' => '궁금한 점이 있으신가요?', 'align' => 'center', 'html' => '<p>언제 답을 받을 수 있는지 적어 두면 좋습니다.</p>']],
                    ['id' => 'c0t3r8y', 'component' => 'block.button', 'section' => 'contact', 'settings' => ['text' => '메일 보내기', 'url' => 'mailto:contact@example.com', 'align' => 'center']],
                ],
            ],
        ],
    ],
];
