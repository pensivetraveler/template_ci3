<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once APPPATH.'libraries/Public_reader.php';

/**
 * 편집 화면에서 고르는 것: 링크로 열 페이지, 카드로 보일 공개 자료 (controllers/admin/PageEditor.php, docs/builder/v6-visual-builder.md 3-7).
 * 목록은 여기서만 만든다. 공개하지 않은 자료와 칸은 이름도 보내지 않고, 공개한 자료도 모델·조건·접근 칸은 보내지 않는다.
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

    /**
     * 카드로 보일 수 있는 자료 [이름 => {title, fields: [{name, label}], key, links: [{path, title}]}].
     * public 섹션이 방문자 화면에서 쓰는 검사(Public_reader)를 모두 지난 것만. key 는 번호 칸(내보내지 않으면 ''), links 는 그 자료 한 건을 보이는 페이지
     */
    private function getPublicResources(): array
    {
        $this->load->library('public_reader', null, 'publicReader');
        $list = [];
        foreach ($this->findPublicSections() as $name => $section) {
            if(count(Public_reader::getSectionErrors($section)) || count($this->publicReader->getModelErrors($section))) continue;
            $model = $section['model'];
            $this->load->model($model);
            $key = $this->{$model}->identifier;
            $group = strtolower(substr($model, strlen('Model_')));
            $fields = [];
            foreach (array_values($section['fields']) as $field) {
                // 다른 표의 번호(board_id)는 그 표의 이름으로
                $owners = array_unique([$group, 'common', preg_replace('/_id$/', '', $field)]);
                $label = current(array_filter(array_map(function ($owner) use ($field) { return $this->translate("lang:{$owner}.{$field}"); }, $owners))) ?: $field;
                $fields[] = ['name' => $field, 'label' => $field === $key ? str_replace('{name}', $label, $this->lang->line('editor')['source_key']) : $label];
            }
            $list[$name] = [
                'title' => $this->translate("lang:{$group}.{$key}") ?: $name,
                'fields' => $fields,
                'key' => in_array($key, $section['fields'], true) ? $key : '',
                'links' => $this->getRecordPages($name),
            ];
        }
        return $list;
    }

    /** 통합형(resources/articles.php 의 public)과 분리형(public_articles_config) */
    private function findPublicSections(): array
    {
        $sections = [];
        $directory = APPPATH.'config/extra/'.self::PLATFORM;
        foreach (glob("{$directory}/*_config.php") ?: [] as $file) {
            $config = [];
            include $file;
            foreach ($config as $key => $value) {
                if(preg_match('/^public_(\w+)_config$/D', $key, $m)) $sections[$m[1]] = $value;
            }
        }
        foreach (glob("{$directory}/resources/[!.]*.php") ?: [] as $file) {
            $data = include $file;
            if(isset($data['public'])) $sections[basename($file, '.php')] = $data['public'];
        }
        ksort($sections);
        return $sections;
    }

    private function getRecordPages(string $resource): array
    {
        $pages = [];
        foreach ($this->screens as $screen => $config) {
            [$class, $method] = explode('/', $screen);
            if($this->getVisitorAccess($this->routes[$class], $method) === '') continue;
            foreach ($config['widgets'] as $widget) {
                if(($widget['component'] ?? '') !== 'block.record' || ($widget['settings']['resource'] ?? '') !== $resource) continue;
                $path = $this->getScreenPath($screen);
                $pages[$path] = ['path' => $path, 'title' => $this->getPageTitle($config, $path)];
            }
        }
        return array_values($pages);
    }
}
