<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once APPPATH.'libraries/Public_reader.php';
require_once APPPATH.'libraries/Member_cart.php';
require_once APPPATH.'libraries/Shop_order.php';

/**
 * 편집 화면에서 고르는 것: 링크로 열 페이지, 카드로 보일 공개 자료, 미리보기의 견본 번호 (controllers/admin/PageEditor.php, docs/builder/v6-visual-builder.md 3-7).
 * 목록은 여기서만 만든다. 공개하지 않은 자료와 칸은 이름도 보내지 않고, 공개한 자료도 모델·조건·접근 칸은 보내지 않는다.
 * 고른 값이 쓸 수 있는 것인지는 저장할 때 검사기(Resource_checker)가 다시 본다
 */
trait PageEditorChoiceTrait
{
    /**
     * 방문자가 주소만으로 여는 페이지 [{path, title, access, alias?}].
     * 번호가 있어야 열리는 화면(/board/article/12)은 넣지 않는다: 어느 번호인지는 고를 수 없어 주소를 직접 적는다.
     * 개발자 단계에서는 아직 방문자에게 닫힌 화면도 이름에 '(닫힘)' 을 붙여 넣는다(access 는 closed). 새 화면은 닫힌 채로 만들어 서로 잇기 때문이다.
     * 고객사 단계에서는 닫힌 화면의 이름과 주소를 보내지 않는다
     */
    private function getLinkPages(): array
    {
        $names = $this->getMenuNames();
        $pages = [];
        foreach ($this->routes as $class => $route) {
            foreach (array_keys($route['methods'] ?? []) as $method) {
                $access = $this->getVisitorAccess($route, $method) ?: $this->getClosedAccess();
                if($access === '' || !$this->isOpenScreen($class, $method, $route['methods'][$method]) || $this->needsKey($class, $method, $route['methods'][$method])) continue;
                $path = $this->getScreenPath("{$class}/{$method}");
                $page = ['path' => $path, 'title' => $this->markClosed($names[$path] ?? $this->getPageTitle($route['methods'][$method], $path), $access), 'access' => $access];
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

    /** 방문자가 못 여는 화면을 목록에 넣을 때의 access. 넣지 않는 단계(고객사)면 '' */
    private function getClosedAccess(): string
    {
        return page_editor_mode() === 'file' ? 'closed' : '';
    }

    private function markClosed(string $title, string $access): string
    {
        return $access === 'closed' ? $title.' '.$this->lang->line('editor')['closed'] : $title;
    }

    /** 컨트롤러를 불러 볼 수 없어(관리자와 클래스 이름이 겹친다) 파일의 글로 본다 */
    private function isOpenScreen(string $class, string $method, array $config): bool
    {
        $code = $this->readController($class);
        if($code === '' || (preg_match('~function\s+isEnabled\s*\(~i', $code) && !$this->isEnabledScreen($class, $method))) return false;
        return !empty($config['widgets']) || !empty($config['properties']['redirectUri']) || in_array($method, ['blank', 'list', 'add'], true) || preg_match('~public\s+function\s+'.preg_quote($method, '~').'\s*\(~i', $code);
    }

    /** 설정이나 표가 없어 404 인 화면을 뺀다. 템플릿 화면의 isEnabled() 와 화면마다의 조건을 옮겨 적은 것이라 그쪽을 고치면 여기도 고친다. 모르는 화면은 로그인을 쓰는 프로젝트에서만 넣는다 */
    private function isEnabledScreen(string $class, string $method): bool
    {
        if($class === 'shop') return Shop_product::hasTables();
        if(!web_auth_enabled()) return false;
        switch ($class) {
            case 'cart' : return Member_cart::isEnabled();
            case 'order' :
            case 'orders' : return Shop_order::isEnabled();
            case 'auth' :
                if(in_array($method, ['findId', 'findPassword'], true)) return web_find_enabled();
                $this->config->load('extra/api/api_method_config', false, true);
                return $method !== 'signup' || (bool)$this->config->item('signup_user_cd');
        }
        return true;
    }

    /** 주소에 번호나 재설정 토큰이 있어야 열리는 화면 */
    private function needsKey(string $class, string $method, array $config): bool
    {
        if($class === 'auth' && $method === 'resetPassword') return true;
        if(in_array($method, ['view', 'edit'], true) || preg_match('~function\s+'.preg_quote($method, '~').'\s*\(\s*[^\s)]~i', $this->readController($class))) return true;
        foreach (is_array($config['widgets'] ?? null) ? $config['widgets'] : [] as $widget) {
            if(($widget['component'] ?? '') === 'block.record' || isset($widget['settings']['filter'])) return true;
        }
        return false;
    }

    /**
     * 주소의 번호로 그리는 화면(/board/3)의 미리보기에 쓸 번호 {key, name}. 번호가 없어도 열리는 화면은 null.
     * 비로그인 방문자에게 열리는 자료에서만 고른다(회원 화면도 같다). 편집자는 번호를 보낼 수 없고, 열 때마다 새로 고른다.
     * 어느 자료인지는 화면의 블록(block.record 의 resource, block.repeat 의 filter)에서 안다. key 가 null 이면 쓸 자료가 없는 것이고, name 은 그 자료의 이름이다
     */
    private function getPreviewSample(array $config): ?array
    {
        $blocks = array_values(array_filter($config['widgets'], 'is_address_key_block'));
        if(!count($blocks)) return null;

        $settings = array_map(function (array $block): array { return is_array($block['settings'] ?? null) ? $block['settings'] : []; }, $blocks);
        $lists = array_filter($settings, function (array $item): bool { return isset($item['filter']); });
        $records = array_diff_key($settings, $lists);
        $sections = $this->findPublicSections();
        $names = array_map(function ($items): array { return array_column($items, 'resource'); }, [$records, $lists]);
        $sample = ['key' => null, 'name' => $this->getResourceName($sections, (string)(array_merge(...$names)[0] ?? ''))];

        // 표에 칸이 없는 등으로 조회가 실패해도 편집 화면은 열린다
        $debug = $this->db->db_debug;
        $this->db->db_debug = false;
        try {
            $this->load->library('public_reader', null, 'publicReader');
            $this->publicReader->setSections($sections);
            $sample['key'] = $this->findSampleKey($records, $lists);
        } catch (Throwable $e) {
            log_message('error', "page editor: no preview sample for {$this->screen} - ".$e->getMessage());
        } finally {
            $this->db->db_debug = $debug;
        }
        return $sample;
    }

    /** @param array $records block.record 의 settings 들. @param array $lists filter 를 적은 block.repeat 의 settings 들. 한 번호로 모두 열려야 한다 */
    private function findSampleKey(array $records, array $lists): ?string
    {
        // 여러 자료가 같은 번호를 써야 하는 화면에서 끝없이 찾지 않는다
        $max = 50;
        $keys = [];
        // 목록이 비지 않는 번호를 먼저
        foreach ($lists as $item) {
            $rows = $this->publicReader->getList((string)($item['resource'] ?? ''), [], null, [], [(string)$item['filter']])['rows'] ?? [];
            foreach (array_column($rows, (string)$item['filter']) as $key) $keys[(string)$key] = true;
        }
        foreach ($records as $item) {
            foreach ($this->publicReader->getKeys((string)($item['resource'] ?? ''), $max) ?? [] as $key) $keys[(string)$key] = true;
        }

        foreach (array_slice(array_keys($keys), 0, $max * 2) as $key) {
            $key = (string)$key;
            // 주소 한 마디로 보낼 수 없는 번호
            if(get_record_path('/x', $key) === '') continue;
            foreach ($lists as $item) if($this->publicReader->parseFilter((string)($item['resource'] ?? ''), (string)$item['filter'], $key) === null) continue 2;
            foreach ($records as $item) if($this->publicReader->getRecord((string)($item['resource'] ?? ''), $key) === null) continue 2;
            return $key;
        }
        return null;
    }

    /** 자료의 이름(번호 칸의 번역). 없으면 관리자 메뉴의 이름, 그것도 없으면 리소스 이름 */
    private function getResourceName(array $sections, string $name): string
    {
        $model = $sections[$name]['model'] ?? '';
        if(!is_string($model) || !preg_match('/^Model_\w+$/D', $model) || !is_file(APPPATH."models/{$model}.php")) return $name;
        $this->load->model($model);
        return $this->translate('lang:'.strtolower(substr($model, strlen('Model_'))).'.'.$this->{$model}->identifier) ?: $this->findAdminTitle($this->config->item('admin_nav_menu') ?: [], $name) ?: $name;
    }

    /** 같은 이름의 관리자 메뉴(nav.title). resource_create 로 만든 자료는 언어 파일에 줄이 없다. 없으면 '' */
    private function findAdminTitle(array $menus, string $name): string
    {
        foreach ($menus as $menu) {
            if(strcasecmp((string)($menu['class'] ?? ''), $name) === 0 && is_string($menu['title'] ?? null) && $menu['title'] !== '') return (string)__('nav.'.$menu['title']);
            $title = is_array($menu['subMenu'] ?? null) ? $this->findAdminTitle($menu['subMenu'], $name) : '';
            if($title !== '') return $title;
        }
        return '';
    }

    /** 같은 이름의 관리자 설정(form, 없으면 list)에 적은 칸의 이름. 없으면 '' */
    private function findAdminLabel(string $name, string $field): string
    {
        foreach (['form', 'list'] as $kind) {
            foreach ($this->config->item($kind.'_'.builder_config_name($name).'_config') ?: [] as $item) {
                $label = is_array($item) && ($item['field'] ?? '') === $field ? $this->translate($item['label'] ?? '') : '';
                if($label !== '') return $label;
            }
        }
        return '';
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
            $title = $this->getResourceName([$name => $section], $name);
            $fields = [];
            foreach (array_values($section['fields']) as $field) {
                // 다른 표의 번호(board_id)는 그 표의 이름으로
                $owners = array_unique([$group, 'common', preg_replace('/_id$/', '', $field)]);
                $label = current(array_filter(array_map(function ($owner) use ($field) { return $this->translate("lang:{$owner}.{$field}"); }, $owners))) ?: ($field === $key ? $title : $this->findAdminLabel($name, $field)) ?: $field;
                $fields[] = ['name' => $field, 'label' => $field === $key ? str_replace('{name}', $label, $this->lang->line('editor')['source_key']) : $label];
            }
            $list[$name] = [
                'title' => $title,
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
            $access = $this->getVisitorAccess($this->routes[$class], $method) ?: $this->getClosedAccess();
            if($access === '') continue;
            foreach ($config['widgets'] as $widget) {
                if(($widget['component'] ?? '') !== 'block.record' || ($widget['settings']['resource'] ?? '') !== $resource) continue;
                $path = $this->getScreenPath($screen);
                $pages[$path] = ['path' => $path, 'title' => $this->markClosed($this->getPageTitle($config, $path), $access)];
            }
        }
        return array_values($pages);
    }
}
