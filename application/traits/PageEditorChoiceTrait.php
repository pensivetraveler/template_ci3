<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 편집 화면에서 고르는 것: 링크로 열 페이지 (controllers/admin/PageEditor.php, docs/builder/v6-visual-builder.md 3-7).
 * 고른 값이 쓸 수 있는 것인지는 저장할 때 검사기(Resource_checker)가 다시 본다
 */
trait PageEditorChoiceTrait
{
    /**
     * 방문자가 주소만으로 여는 페이지 [{path, title, access, alias?}].
     * 번호가 있어야 열리는 화면(/board/article/12)은 넣지 않는다: 어느 번호인지는 고를 수 없어 주소를 직접 적는다
     */
    private function getLinkPages(): array
    {
        $names = $this->getMenuNames();
        $pages = [];
        foreach ($this->routes as $class => $route) {
            foreach (array_keys($route['methods'] ?? []) as $method) {
                $access = $this->getVisitorAccess($route, $method);
                if($access === '' || !$this->isOpenScreen($class, $method, $route['methods'][$method]) || $this->needsKey($class, $method, $route['methods'][$method])) continue;
                $path = $this->getScreenPath("{$class}/{$method}");
                $page = ['path' => $path, 'title' => $names[$path] ?? $this->getPageTitle($route['methods'][$method], $path), 'access' => $access];
                // 첫 페이지는 / 로도 연다
                if($path === '/home') $page['alias'] = '/';
                $pages[] = $page;
            }
        }
        return $pages;
    }

    /** 'public' | 'guest' | 'member' | 'grade'(정한 등급만). 관리자 등급만 열거나 아무도 못 여는 화면은 '' */
    private function getVisitorAccess(array $route, string $method): string
    {
        $access = get_route_access($route, $method);
        if(is_string($access)) return $access;
        return count(array_diff($access, ['USR000', 'USR001', 'USR002'])) ? 'grade' : '';
    }

    /** 컨트롤러를 불러 볼 수 없어(관리자와 클래스 이름이 겹친다) 파일의 글로 본다. 로그인을 쓰지 않는 프로젝트의 로그인·내 정보 화면은 닫혀 있다 */
    private function isOpenScreen(string $class, string $method, array $config): bool
    {
        $code = $this->readController($class);
        if($code === '' || (preg_match('~function\s+isEnabled\s*\(~i', $code) && !web_auth_enabled())) return false;
        return !empty($config['widgets']) || !empty($config['properties']['redirectUri']) || in_array($method, ['blank', 'list', 'add'], true) || preg_match('~public\s+function\s+'.preg_quote($method, '~').'\s*\(~i', $code);
    }

    private function needsKey(string $class, string $method, array $config): bool
    {
        if(in_array($method, ['view', 'edit'], true) || preg_match('~function\s+'.preg_quote($method, '~').'\s*\(\s*[^\s)]~i', $this->readController($class))) return true;
        foreach (is_array($config['widgets'] ?? null) ? $config['widgets'] : [] as $widget) {
            if(($widget['component'] ?? '') === 'block.record' || isset($widget['settings']['filter'])) return true;
        }
        return false;
    }

    private function readController(string $class): string
    {
        foreach (glob(APPPATH.'controllers/'.self::PLATFORM.'/[!.]*.php') ?: [] as $file) {
            if(strcasecmp(basename($file, '.php'), $class) === 0) return (string)file_get_contents($file);
        }
        return '';
    }

    /** 위 메뉴와 바닥글이 부르는 이름 [경로 => 이름]. 화면의 제목보다 알아보기 쉽다 */
    private function getMenuNames(): array
    {
        $config = [];
        include APPPATH.'config/extra/'.self::PLATFORM.'/'.self::PLATFORM.'_nav_config.php';
        $links = array_merge($config['web_nav_config']['menu']['links'] ?? [], $config['web_nav_config']['footer']['links'] ?? []);
        $names = [];
        foreach ($links as $link) $names[$link['url'] ?? ''] = $names[$link['url'] ?? ''] ?? get_block_text($link['text'] ?? '');
        return array_filter($names);
    }

    private function getPageTitle(array $config, string $path): string
    {
        return $this->translate($config['seo']['title'] ?? '') ?: $path;
    }

    /** 번역이 없으면 '' */
    private function translate($text): string
    {
        if(!is_string($text)) return '';
        if(strpos($text, 'lang:') !== 0) return $text;
        $value = $this->lang->line_exists(substr($text, 5), [], false);
        return is_string($value) ? $value : '';
    }
}
