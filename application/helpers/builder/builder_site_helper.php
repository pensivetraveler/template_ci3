<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'helpers/builder/builder_route_helper.php';
require_once APPPATH.'helpers/builder/builder_widget_helper.php';
require_once APPPATH.'helpers/builder/builder_form_helper.php';
require_once APPPATH.'helpers/builder/builder_api_helper.php';

/**
 * 모든 사용자 페이지의 위 메뉴와 바닥글 (config/extra/web/web_nav_config.php, docs/builder/components.md 7-16).
 * 라우터에서 난 404 도 쓰므로 CI 객체·세션·DB 에 기대지 않는다. DB 메뉴(tbl_menu)는 읽지 않는다.
 */

/** web_nav_config 의 키 => 그 값(settings)의 블록 */
const SITE_BLOCKS = ['menu' => 'block.site-menu', 'footer' => 'block.footer'];

/**
 * 사이트 안 주소가 여는 화면 [class, method, 뒤의 값, …]. 화면의 주소가 아니면(다른 사이트, 파일, 관리자, 없는 class) null.
 * method 는 methods 에 없을 수도 있다. 이름을 찾는 규칙은 Resource_loader::routeKey()·custom_routes.php 와 같다
 * @param array $routes route_config (기본값을 채우기 전)
 */
function find_site_screen($url, array $routes): ?array
{
    if(!is_string($url) || !is_block_url($url) || $url[0] !== '/') return null;
    $parts = array_values(array_filter(explode('/', preg_replace('/[?#].*$/s', '', $url)), 'strlen'));
    $class = $parts[0] ?? 'home';
    if(!empty($routes[strtolower($class)])) $class = strtolower($class);
    $route = $routes[$class] ?? null;
    if(empty($route['methods']) || !is_array($route['methods'])) return null;

    // /class/12 는 index 의 값이다
    $params = array_slice($parts, 1);
    $method = count($params) && !ctype_digit($params[0]) ? array_shift($params) : 'index';
    if($method === 'index') {
        $isAuth = ($route['subtype'] ?? '') === 'auth' && isset($route['methods']['login']);
        $method = ($route['properties']['baseMethod'] ?? '') ?: ($isAuth ? 'login' : (string)array_key_first($route['methods']));
    }
    return array_merge([$class, $method], $params);
}

/**
 * 설정의 links 가운데 이 방문자에게 보일 것 [['text', 'url', 'new_tab', 'isCurrent'], …]. 열 수 없는 화면, 틀린 주소, 글자가 없는 것은 뺀다
 * @param callable $isOpen (access) => bool. access 는 get_route_access() 의 값
 * @param string $current 지금 화면의 경로. 없으면 ''
 * @param mixed $closed 이 프로젝트가 쓰지 않는 화면 ['class', 'class/method', …] (web_route_config.php 의 web_closed_screens)
 */
function get_site_links($links, array $routes, callable $isOpen, string $current = '', $closed = []): array
{
    $list = [];
    $closed = is_array($closed) ? $closed : [];
    $currentScreen = $current === '' ? null : find_site_screen($current, $routes);
    foreach (is_array($links) ? $links : [] as $link) {
        if(!is_array($link)) continue;
        $text = get_block_text($link['text'] ?? '');
        $url = get_block_url($link['url'] ?? '');
        if($text === '' || $url === '') continue;
        if(array_key_exists('access', $link) && !$isOpen(get_route_access(['methods' => ['link' => ['access' => $link['access']]]], 'link'))) continue;

        $screen = find_site_screen($link['url'], $routes);
        if($screen !== null) {
            [$class, $method] = $screen;
            if(in_array($class, $closed, true) || in_array("$class/$method", $closed, true)) continue;
            if(!isset($routes[$class]['methods'][$method]) || !$isOpen(get_route_access($routes[$class], $method))) continue;
        }
        $list[] = [
            'text' => $text, 'url' => $url, 'new_tab' => $link['new_tab'] ?? false,
            // 같은 화면을 조건만 바꿔 여는 링크(?·#)는 지금 화면이라고 하지 않는다
            'isCurrent' => $screen !== null && $screen === $currentScreen && !preg_match('/[?#]/', $link['url']),
        ];
    }
    return $list;
}

/** 바깥 틀이 그리는 블록 하나의 HTML. $links 는 get_site_links() 의 값 */
function render_site_block(string $name, array $settings, array $links, string $siteName): string
{
    $blockId = '';
    ob_start();
    try {
        include VIEWPATH.'web/layout/'.get_builder_components()[SITE_BLOCKS[$name]]['render']['view'].'.php';
    } finally {
        $html = ob_get_clean();
    }
    return $html;
}

/**
 * 오류 화면(404·500)의 메뉴·바닥글. 컨트롤러가 없어 누가 보는지 모르므로 누구나 여는 화면만 넣는다.
 * 여기서 또 오류가 나면 오류 화면까지 잃으므로 '' 로 넘어간다(경고도 멈춘다 — 설정 파일이 컨트롤러가 있을 때만 있는 상수를 쓸 수 있다)
 */
function render_error_site_block(string $name, string $siteName): string
{
    set_error_handler(function ($severity, $message, $file, $line) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    try {
        // 블록 정의(config/extra/web/components)를 찾는 이름. 라우터에서 난 404 에는 플랫폼 상수가 아직 없다
        defined('PLATFORM_NAME') || define('PLATFORM_NAME', 'web');
        $config = [];
        include APPPATH.'config/extra/web/web_nav_config.php';
        include APPPATH.'config/extra/web/web_route_config.php';
        $routes = $config['route_config'] ?? [];
        foreach (glob(APPPATH.'config/extra/web/resources/[!.]*.php') ?: [] as $file) {
            $route = (include $file)['route'] ?? null;
            if($route !== null) $routes[basename($file, '.php')] = $route;
        }
        $settings = $config['web_nav_config'][$name] ?? [];
        return render_site_block($name, $settings, get_site_links($settings['links'] ?? [], $routes, function ($access): bool { return $access === 'public'; }, '', $config['web_closed_screens'] ?? []), $siteName);
    } catch (Throwable $e) {
        log_message('error', "site {$name} of the error page : ".$e->getMessage());
        return '';
    } finally {
        restore_error_handler();
    }
}
