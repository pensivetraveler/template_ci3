<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 사용자 페이지의 스타일 토큰 (docs/builder/v5-web-pages.md 2-2, components.md 7-14). 프로젝트는 값만 바꾼다.
 * - color: #rgb·#rrggbb. 버튼 글자색과 마우스를 올린 색은 여기서 계산한다
 * - 길이: 0 또는 px·rem. ['base' => 좁은 폭, 'lg' => 992px 이상] 으로 나눌 수 있다
 * - font.family: 글꼴 이름을 쉼표로. 글꼴 파일은 프로젝트 CSS(public/assets/web/css/style.css)의 @font-face 로 싣는다
 * 빼거나 틀린 값은 기본값(THEME_TOKENS)으로 나간다. 확인: php index.php module/cli resource_check web
 */
$config['web_theme_config'] = [
    'color' => [
        'primary' => '#5055d8',
        'primary-soft' => '#ebebff',
        'background' => '#ffffff',
        'muted' => '#f4f5f9',
        'dark' => '#262b43',
        'heading' => '#3b4056',
        'text' => '#5b5f70',
        'border' => '#e5e6e8',
    ],
    'font' => [
        'family' => 'Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", "Apple SD Gothic Neo", "Malgun Gothic", "Noto Sans KR", sans-serif',
        'base' => '1rem',
        'h1' => ['base' => '2rem', 'lg' => '2.875rem'],
        'h2' => ['base' => '1.625rem', 'lg' => '2.25rem'],
        'h3' => ['base' => '1.375rem', 'lg' => '1.75rem'],
    ],
    // gutter 는 화면 좌우 여백, 나머지는 구역(sections)의 space 이름
    'space' => [
        'gutter' => ['base' => '1rem', 'lg' => '1.5rem'],
        'sm' => ['base' => '1.5rem', 'lg' => '2rem'],
        'base' => ['base' => '2.5rem', 'lg' => '4rem'],
        'lg' => ['base' => '4rem', 'lg' => '7rem'],
    ],
    'radius' => [
        'base' => '0.625rem',
        'button' => '0.5rem',
    ],
];
