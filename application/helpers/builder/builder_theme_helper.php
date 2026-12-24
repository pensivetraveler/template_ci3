<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 사용자 페이지의 스타일 토큰 → CSS 변수 (docs/builder/components.md 7-14).
 * 값이 어디서 왔든(설정 파일, v6 의 고객사 편집) get_theme_css() 가 형식을 보고 맞는 것만 다시 적는다 — 이 검사가 마지막이다.
 * 라우터에서 난 404 도 쓰므로 CI 에 기대지 않는다.
 */

/** 토큰 이름과 기본값. 여기 없는 이름은 받지 않는다. 기본값은 WCAG AA 대비를 지킨다(ThemeTest) */
const THEME_TOKENS = [
    'color' => [
        'primary' => '#5055d8', 'primary-soft' => '#ebebff', 'background' => '#ffffff', 'muted' => '#f4f5f9', 'dark' => '#262b43',
        'heading' => '#3b4056', 'text' => '#5b5f70', 'border' => '#e5e6e8',
    ],
    'font' => [
        'family' => 'Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", "Apple SD Gothic Neo", "Malgun Gothic", "Noto Sans KR", sans-serif',
        'base' => '1rem', 'h1' => ['base' => '2rem', 'lg' => '2.875rem'], 'h2' => ['base' => '1.625rem', 'lg' => '2.25rem'], 'h3' => ['base' => '1.375rem', 'lg' => '1.75rem'],
    ],
    'space' => [
        'gutter' => ['base' => '1rem', 'lg' => '1.5rem'],
        'sm' => ['base' => '1.5rem', 'lg' => '2rem'], 'base' => ['base' => '2.5rem', 'lg' => '4rem'], 'lg' => ['base' => '4rem', 'lg' => '7rem'],
    ],
    'radius' => ['base' => '0.625rem', 'button' => '0.5rem'],
];

/** 읽을 만한 글자와 배경의 최소 대비 (WCAG AA, 보통 크기 글자) */
const THEME_MIN_CONTRAST = 4.5;

/** 그 묶음에 있는 토큰 이름인지. 블록 props 의 token_ref 검사와 블록 뷰가 함께 쓴다 */
function is_theme_token(string $group, $name): bool
{
    return is_string($name) && isset(THEME_TOKENS[$group][$name]);
}

/** 값 하나를 CSS 에 적을 모양으로. 형식이 틀리면 null. 받은 글자를 그대로 돌려주지 않고 확인한 조각으로 다시 만든다 */
function normalize_theme_value(string $group, string $name, $value): ?string
{
    if(!is_string($value)) return null;

    if($group === 'color') {
        if(!preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/iD', $value)) return null;
        $hex = strtolower(substr($value, 1));
        return '#'.(strlen($hex) === 3 ? preg_replace('/./', '$0$0', $hex) : $hex);
    }

    if("$group.$name" === 'font.family') {
        if(strlen($value) > 300) return null;
        $fonts = [];
        foreach (explode(',', $value) as $font) {
            $font = trim($font, ' ');
            if(preg_match('/^(["\'])(.*)\1$/D', $font, $m)) $font = $m[2];
            if(preg_match('/^-?[a-z][a-z0-9-]*$/iD', $font)) $fonts[] = $font;
            elseif(preg_match('/^[\p{L}\p{N}][\p{L}\p{N} _-]*$/uD', $font)) $fonts[] = "\"$font\"";
            else return null;
        }
        return implode(', ', $fonts);
    }

    if(!preg_match('/^(?:0|\d{1,3}(?:\.\d{1,4})?px|\d{1,2}(?:\.\d{1,4})?rem)$/D', $value)) return null;
    if($group === 'font' && (float)$value <= 0) return null;
    // 단위 없는 0 은 calc()·max() 안에서 길이가 아니다
    return $value === '0' ? '0px' : $value;
}

/** 토큰 값 → {base, lg?} (확인한 값). 틀리면 null. 색과 글꼴 이름은 폭마다 나누지 않는다 */
function parse_theme_token(string $group, string $name, $value): ?array
{
    if(!is_array($value)) {
        $value = normalize_theme_value($group, $name, $value);
        return $value === null ? null : ['base' => $value];
    }
    if($group === 'color' || $name === 'family' || !isset($value['base']) || array_diff_key($value, ['base' => 1, 'lg' => 1])) return null;
    $parsed = [];
    foreach ($value as $width => $item) {
        $parsed[$width] = normalize_theme_value($group, $name, $item);
        if($parsed[$width] === null) return null;
    }
    return $parsed;
}

/** 토큰 전부 [묶음 => [이름 => {base, lg?}]]. 없거나 틀린 값은 기본값, 모르는 이름은 버린다 */
function resolve_theme($theme): array
{
    $resolved = [];
    foreach (THEME_TOKENS as $group => $tokens) {
        foreach ($tokens as $name => $default) {
            $value = is_array($theme) && is_array($theme[$group] ?? null) ? $theme[$group][$name] ?? $default : $default;
            $resolved[$group][$name] = parse_theme_token($group, $name, $value) ?? parse_theme_token($group, $name, $default);
        }
    }
    return $resolved;
}

/** 두 색(#rrggbb)의 대비 1~21 (WCAG 2) */
function get_contrast_ratio(string $a, string $b): float
{
    $light = array_map(function (string $hex): float {
        $rgb = array_map(function ($part) {
            $value = hexdec($part) / 255;
            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));
        return 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2];
    }, [$a, $b]);
    return (max($light) + 0.05) / (min($light) + 0.05);
}

/** 배경색 위의 글자색: 흰색이 읽을 만하면 흰색, 아니면 흰색과 검정 가운데 더 잘 보이는 것(둘 중 하나는 늘 4.5 를 넘는다) */
function get_theme_text_on(string $background): string
{
    return get_contrast_ratio('#ffffff', $background) >= THEME_MIN_CONTRAST ? '#ffffff' : '#000000';
}

/** 마우스를 올린 색: 글자색에서 멀어지는 쪽으로 15%. 그래서 글자와의 대비가 줄지 않는다 */
function get_theme_hover(string $color): string
{
    $target = get_theme_text_on($color) === '#ffffff' ? 0 : 255;
    return '#'.implode('', array_map(function ($part) use ($target) {
        return sprintf('%02x', (int)round(hexdec($part) * 0.85 + $target * 0.15));
    }, str_split(substr($color, 1), 2)));
}

/**
 * 토큰 설정의 문제 [['level' =>, 'path' =>, 'message' =>], …]. 형식이 틀리면 error(화면에는 기본값이 나간다), 글자가 배경에 묻히면 warning
 */
function get_theme_issues($theme): array
{
    if(!is_array($theme)) return [['level' => 'error', 'path' => '', 'message' => 'must be an array of '.implode(', ', array_keys(THEME_TOKENS))]];

    $issues = [];
    foreach ($theme as $group => $tokens) {
        if(!isset(THEME_TOKENS[$group])) {
            $issues[] = ['level' => 'error', 'path' => (string)$group, 'message' => 'unknown key'];
        }elseif(!is_array($tokens)) {
            $issues[] = ['level' => 'error', 'path' => $group, 'message' => 'expected object'];
        }else{
            $formats = ['color' => '#rgb or #rrggbb', 'font' => 'a size (px, rem), one or {base, lg}'];
            foreach ($tokens as $name => $value) {
                if(!isset(THEME_TOKENS[$group][$name])) $message = 'unknown key';
                elseif(parse_theme_token($group, $name, $value) !== null) continue;
                else $message = 'must be '.($name === 'family' ? 'font names separated by commas' : $formats[$group] ?? 'a length (0, px, rem), one or {base, lg}');
                $issues[] = ['level' => 'error', 'path' => "$group.$name", 'message' => $message];
            }
        }
    }

    $colors = array_map('current', resolve_theme($theme)['color']);
    // primary 는 밝은 배경 위의 링크·외곽선 버튼 글자다. 버튼 위의 글자색은 계산하므로 보지 않는다
    foreach (['text', 'heading', 'primary'] as $text) {
        foreach (['background', 'muted', 'primary-soft'] as $background) {
            $ratio = get_contrast_ratio($colors[$text], $colors[$background]);
            if($ratio < THEME_MIN_CONTRAST) $issues[] = ['level' => 'warning', 'path' => "color.$text", 'message' => sprintf('contrast on color.%s is %.2f, under %.1f (WCAG AA)', $background, floor($ratio * 100) / 100, THEME_MIN_CONTRAST)];
        }
    }
    return $issues;
}

/** head 의 <style> 안에 넣을 CSS 변수. 토큰은 --b-{묶음}-{이름}, Bootstrap 변수에도 잇는다. 그 변수를 쓰는 모양은 public/assets/web/css/theme.css */
function get_theme_css($theme): string
{
    $tokens = resolve_theme($theme);
    $base = $large = [];
    foreach ($tokens as $group => $values) {
        foreach ($values as $name => $value) {
            $base["--b-$group-$name"] = $value['base'];
            if(isset($value['lg'])) $large["--b-$group-$name"] = $value['lg'];
        }
    }

    $color = array_map('current', $tokens['color']);
    $rgb = function (string $hex): string { return implode(', ', array_map('hexdec', str_split(substr($hex, 1), 2))); };
    $hover = get_theme_hover($color['primary']);
    $base += [
        '--b-color-on-primary' => get_theme_text_on($color['primary']), '--b-color-on-dark' => get_theme_text_on($color['dark']), '--b-color-primary-hover' => $hover,
        '--bs-primary' => $color['primary'], '--bs-primary-rgb' => $rgb($color['primary']), '--bs-primary-bg-subtle' => $color['primary-soft'],
        '--bs-link-color' => $color['primary'], '--bs-link-color-rgb' => $rgb($color['primary']), '--bs-link-hover-color' => $hover, '--bs-link-hover-color-rgb' => $rgb($hover),
        '--bs-dark' => $color['dark'], '--bs-dark-rgb' => $rgb($color['dark']),
        '--bs-body-bg' => $color['background'], '--bs-body-bg-rgb' => $rgb($color['background']),
        '--bs-body-color' => $color['text'], '--bs-body-color-rgb' => $rgb($color['text']), '--bs-secondary-color' => $color['text'],
        '--bs-heading-color' => $color['heading'], '--bs-border-color' => $color['border'],
        '--bs-body-font-family' => $tokens['font']['family']['base'], '--bs-body-font-size' => 'var(--b-font-base)', '--bs-border-radius' => 'var(--b-radius-base)',
    ];

    $write = function (array $vars): string {
        $css = '';
        foreach ($vars as $name => $value) $css .= "$name:$value;";
        return ":root{{$css}}";
    };
    return $write($base).($large ? '@media (min-width:992px){'.$write($large).'}' : '');
}

/** 이 사이트의 토큰 설정. 라우터에서 난 404 에서는 플랫폼 설정을 읽기 전이라 파일을 직접 읽는다 */
function get_site_theme()
{
    $config = [];
    $file = APPPATH.'config/extra/web/web_theme_config.php';
    if(is_file($file)) include $file;
    return $config['web_theme_config'] ?? [];
}
