<?php
defined('BASEPATH') OR exit('No direct script access allowed');

$route['default_platform'] = 'web';
$route['default_controller'] = 'common';
$route['except_folders'] = ['app', 'adm', 'admin', 'module', 'web', 'api'];
$route['api_folders'] = ['api'];
$route['except_routes'] = '';

$route['default_controller_filename'] = preg_replace('/' . preg_quote(substr($route['default_controller'],0,1), '/') . '/', strtoupper(substr($route['default_controller'],0,1)), $route['default_controller'], 1).'.php';
foreach ($route['except_folders'] as $name) {
    if(!file_exists(APPPATH.'controllers'.DIRECTORY_SEPARATOR.$name.DIRECTORY_SEPARATOR.$route['default_controller_filename'])){
        $route[$name] = function() {
            show_404();
        };
    }else{
        if(!in_array($name, $route['api_folders'])){
            $route[$name] = $name.DIRECTORY_SEPARATOR.$route['default_controller'];

            foreach ($route['api_folders'] as $api) {
                // {플랫폼}/{API 폴더}/... 요청을 그 API 폴더 컨트롤러로 보냄
                // 컨트롤러/메서드/파라미터 (숫자) 지원
                $route["$name/$api/(:any)/(:any)/(:num)"] = "$api/$1/$2/$3";
                $route["$name/$api/(:any)/(:num)"] = "$api/$1/index/$2";
                // 컨트롤러/메서드 구조 지원
                $route["$name/$api/(:any)/(:any)"] = "$api/$1/$2";
                $route["$name/$api/(:any)"] = "$api/$1";
            }

            if($name !== $route['default_platform']) {
                // 컨트롤러/메서드/파라미터 (숫자) 지원
                $route["$name/(:any)/(:any)/(:num)"] = "$name/$1/$2/$3";
                $route["$name/(:any)/(:num)"] = "$name/$1/index/$2";
                // 컨트롤러/메서드 구조 지원
                $route["$name/(:any)/(:any)"] = "$name/$1/$2";
                $route["$name/(:any)"] = "$name/$1";
            }
        }else{
            $route[$name] = $name.DIRECTORY_SEPARATOR.$route['default_controller'];
            // 컨트롤러/메서드/파라미터 (숫자) 지원
            $route["$name/(:any)/(:any)/(:num)"] = "$name/$1/$2/$3";
            $route["$name/(:any)/(:num)"] = "$name/$1/index/$2";
            // 컨트롤러/메서드 구조 지원
            $route["$name/(:any)/(:any)"] = "$name/$1/$2";
            $route["$name/(:any)"] = "$name/$1";
        }
    }
}

// `default_platform`을 `except_folders`에서 안전하게 제거
if (($key = array_search($route['default_platform'], $route['except_folders'])) !== false) {
    unset($route['except_folders'][$key]);
}

// 검색 엔진이 읽는 파일 (controllers/Crawler_files.php). 아래의 포괄 규칙보다 먼저 적는다
$route['sitemap\.xml'] = 'crawler_files/sitemap';
$route['robots\.txt'] = 'crawler_files/robots';

/*
|--------------------------------------------------------------------------
| Default Platform
|--------------------------------------------------------------------------
 */
if($route['default_platform']) {
    // 폴더 이름과 같은 것만 뺀다. 앞부분만 보면 /apply(app)·/administrators(admin) 같은 화면의 번호 주소가 404 였다 (빌더-194)
    $route['except_routes'] = $except_routes = '(?:'.join('|', $route['except_folders']).')(?:/|$)';
    // 숫자와 매칭되는 웹 경로
    $route["^(?!{$except_routes})([^/]+)/(:num)$"]         = $route['default_platform'].'/$1/index/$2';
    // 3세그먼트 (문자)
    $route["^(?!{$except_routes})([^/]+)/(:any)/(:any)$"]  = $route['default_platform'].'/$1/$2/$3';
    // 🔧 추가: 2세그먼트 (문자) — /apply/submit 같은 케이스
    $route["^(?!{$except_routes})([^/]+)/(:any)$"]         = $route['default_platform'].'/$1/$2';
    // 🔧 수정: 포괄(캐치올) — $0 → $1
    $route["^(?!{$except_routes})(.+)$"]                   = $route['default_platform'].'/$1';

//    // 숫자와 매칭되는 웹 경로
//    $route["(?!{$except_routes})([^/]+)/(:num)"] = $route['default_platform'].'/$1/index/$2';
//    $route["(?!{$except_routes})([^/]+)/(:any)/(:any)"] = $route['default_platform'].'/$1/$2/$3';
//    // 포괄적인 웹 경로 (마지막에 선언)
//    $route["(?!{$except_routes}).*"] = $route['default_platform'].'/$0';
    $route['default_controller'] = $route['default_platform'].DIRECTORY_SEPARATOR.$route['default_controller'];
}

/*
|--------------------------------------------------------------------------
| WEB
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| API
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| ADMIN
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| APP
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| MODULE
|--------------------------------------------------------------------------
*/
