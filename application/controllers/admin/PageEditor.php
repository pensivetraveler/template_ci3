<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__.'/Common.php';
require_once APPPATH.'libraries/Resource_checker.php';
require_once APPPATH.'libraries/Page_image.php';
require_once APPPATH.'libraries/Page_publish.php';
require_once APPPATH.'traits/PageEditorChoiceTrait.php';
require_once APPPATH.'traits/PageEditorSiteTrait.php';

/**
 * 시각 빌더의 편집 화면 (빌더-220, docs/builder/v6-visual-builder.md 2장·3-9)
 *  - /admin/pageEditor                          고칠 수 있는 사용자 페이지 목록
 *  - /admin/pageEditor?class=about&method=index 편집 화면. 초안은 브라우저가 /api/pageDrafts 로 읽고 저장한다
 *  - /admin/pageEditor?class=_site             사이트 공통 모양: 토큰, 위 메뉴·바닥글 (traits/PageEditorSiteTrait.php)
 * 고객사 단계(PAGE_EDITOR=publish)에서는 블록의 바꿀 수 있는 값만 보이고 "적용" 대신 게시·이력이 있다(js/editor/EditorPublish.js, /api/pagePublishes)
 * 편집 권한(canEditPage·canEditSite)이 없거나 편집기를 닫은 곳에서는 없는 주소와 같은 404 다. 로그인 화면으로 옮기지 않는다.
 */
class PageEditor extends Common
{
    use PageEditorChoiceTrait;
    use PageEditorSiteTrait;

    private const PLATFORM = 'web';

    /** @var array 컨트롤러가 있는 사용자 페이지의 route 설정 [class => 항목] */
    private array $routes = [];
    /** @var array 고칠 수 있는 화면 ['class/method' => 메서드 설정] */
    private array $screens = [];
    /** 고칠 화면 'class/method'. 목록이면 '' */
    private string $screen = '';
    /** 사이트 공통 모양을 고치는지 */
    private bool $isSite = false;

    /** 관리자 설정·상수를 읽기 전에 본다. 뒤에서 끝내면 관리자 모양의 404 가 나와 없는 주소와 구별된다 */
    protected function loadConfigs($builderConfigs = []): void
    {
        $this->screens = $this->findScreens();
        $class = $this->input->get('class');
        $method = $this->input->get('method');
        $isList = $class === null && $method === null;
        $this->screen = $isList || !is_string($class) || !is_string($method) ? '' : "{$class}/{$method}";

        $this->isSite = $class === Site_draft::NAME && $method === null;

        $target = $isList || $this->isSite ? (string)array_key_first($this->screens) : $this->screen;
        if($this->isSite && (!$this->canEditSite() || !count($this->findPreviewScreens()))) $this->denyEditor();
        if($this->router->method !== 'index' || $this->uri->total_rsegments() > 2 || !isset($this->screens[$target]) || !$this->canEditPage(self::PLATFORM, ...explode('/', $target))) $this->denyEditor();

        // 사용자 페이지의 번역 이름(lang:shop.title)을 글로 보이려고 읽는다. 겹치는 이름은 뒤에 읽는 관리자 것이 이긴다
        foreach (glob(APPPATH."language/{$this->config->item('language')}/".self::PLATFORM.'/[!.]*_lang.php') ?: [] as $file) {
            $this->lang->load(self::PLATFORM.'/'.basename($file, '_lang.php'), $this->config->item('language'));
        }
        parent::loadConfigs($builderConfigs);
        $this->lang->load('builder/editor', $this->config->item('language'));
    }

    /** 처음 온 사람에게는 세션도 만들지 않는다. 없는 주소의 404 에는 세션 쿠키가 없다 */
    private function denyEditor(): void
    {
        if(!count($_COOKIE) && session_status() === PHP_SESSION_ACTIVE) {
            session_abort();
            foreach (['Set-Cookie', 'Expires', 'Pragma', 'Cache-Control'] as $name) header_remove($name);
        }
        show_404();
    }

    /** widgets 를 적은 사용자 페이지. 초안 API 가 여는 화면과 같은 기준이다. 관리자 설정과 같은 키를 쓰므로 config 에 넣지 않고 파일에서 바로 읽는다 */
    private function findScreens(): array
    {
        $config = [];
        include APPPATH.'config/extra/'.self::PLATFORM.'/'.self::PLATFORM.'_route_config.php';
        $routes = $config['route_config'] ?? [];
        foreach (glob(APPPATH.'config/extra/'.self::PLATFORM.'/resources/[!.]*.php') ?: [] as $file) {
            $data = include $file;
            if(is_array($data['route'] ?? null)) $routes[basename($file, '.php')] = $data['route'];
        }
        $controllers = array_map(function ($file) { return strtolower(basename($file, '.php')); }, glob(APPPATH.'controllers/'.self::PLATFORM.'/[!.]*.php') ?: []);

        $screens = [];
        foreach ($routes as $class => $route) {
            if(!in_array(strtolower($class), $controllers, true)) continue;
            $this->routes[$class] = $route;
            foreach (is_array($route['methods'] ?? null) ? $route['methods'] : [] as $method => $item) {
                if(is_array($item['widgets'] ?? null) && $this->canEditScreen($item)) $screens["{$class}/{$method}"] = $item;
            }
        }
        return $screens;
    }

    public function index()
    {
        $this->titleList[] = 'Page Editor';
        if($this->isSite) $this->viewSite();
        elseif($this->screen === '') $this->viewScreens();
        else $this->viewEditor();
    }

    private function viewScreens(): void
    {
        $this->load->model('Model_Page_Draft');
        $isPublish = page_editor_mode() === 'publish';
        if($isPublish) $this->load->model('Model_Page_Publish');
        $checker = $isPublish ? new Resource_checker(null, null, self::PLATFORM) : null;
        $list = [];
        foreach ($this->screens as $screen => $config) {
            [$class, $method] = explode('/', $screen);
            $row = $this->Model_Page_Draft->findScreen(self::PLATFORM, $class, $method);
            $latest = $isPublish ? $this->Model_Page_Publish->findLatest(['platform' => self::PLATFORM, 'class' => $class, 'method' => $method]) : null;
            $list[] = ['title' => $this->getScreenTitle($screen), 'path' => $this->getScreenPath($screen), 'href' => $this->href.'?'.http_build_query(['class' => $class, 'method' => $method]), 'saved' => $row ? ($row->updated_dt ?? $row->created_dt) : null,
                'published' => $latest->created_dt ?? null, 'drift' => $isPublish ? $this->countDrift($config, $row, $latest, $checker) : 0];
        }
        $row = $this->Model_Page_Draft->findScreen(...array_values(Site_draft::PLACE));
        $site = ['href' => $this->href.'?'.http_build_query(['class' => Site_draft::NAME]), 'saved' => $row ? ($row->updated_dt ?? $row->created_dt) : null];
        $this->viewApp(['subPage' => 'builder/editor/screens', 'screens' => $list, 'site' => $this->canEditSite() && count($this->findPreviewScreens()) ? $site : null, 'text' => $this->getText()]);
    }

    /** 파일이 바뀌어 고를 값의 수. 편집 화면을 열면 보일 것(초안, 없으면 게시한 것)에서 센다 */
    private function countDrift(array $config, ?object $draft, ?object $latest, Resource_checker $checker): int
    {
        $overrides = ($draft ? Page_publish::decodeDraft($draft->doc) : null) ?? ($latest ? Page_publish::decode($latest->doc) : null) ?? [];
        return count(Page_publish::findDrift(Page_draft::fromMethod($config), $overrides, $checker, Resource_loader::findPositionIds(array_values($config['widgets']))));
    }

    /** 틀에 쓰는 문구. 고객사 단계에서 다른 것은 묶음 publish 가 덮는다 (JS 도 같다) */
    private function getText(): array
    {
        $text = $this->lang->line('editor');
        return page_editor_mode() === 'publish' ? array_merge($text, $text['publish']) : $text;
    }

    private function viewEditor(): void
    {
        [$class, $method] = explode('/', $this->screen);
        $isPublish = page_editor_mode() === 'publish';
        $this->viewEditorFrame([
            'class' => $class,
            'method' => $method,
            'api' => base_url('api/pageDrafts'),
            'sample' => $this->getPreviewSample($this->screens[$this->screen]),
            'isPublic' => $this->isShownWithoutDraft($this->screens[$this->screen]),
            'blocks' => $this->getBlockDefinitions(),
            'fields' => $isPublish ? ['seo' => [], 'section' => []] : $this->getScreenFields(),
        ] + ($isPublish ? ['publishes' => base_url('api/pagePublishes')] : []), $isPublish ? ['EditorPublish'] : [], ['isPublish' => $isPublish, 'screenTitle' => $this->getScreenTitle($this->screen), 'screenPath' => $this->getScreenPath($this->screen)]);
    }

    /** 첫 저장 전에 파일 화면을 띄울지. 편집자가 방문자와 다르게 보는 화면(비로그인 전용 등)은 띄우지 않는다. 시스템 관리자만 여는 화면(page_create 가 만든 것)의 방문자는 편집자다 */
    private function isShownWithoutDraft(array $config): bool
    {
        return in_array($config['access'] ?? null, ['public', ['USR000']], true);
    }

    /**
     * 편집 화면의 틀. 화면 편집과 사이트 공통 모양이 함께 쓴다
     * @param array $info 브라우저의 common.EDITOR 에 더할 것 (class·method 는 미리보기로 띄우고 이미지를 올릴 화면)
     * @param string[] $scripts 더 실을 js/editor 의 파일
     */
    private function viewEditorFrame(array $info, array $scripts, array $data): void
    {
        $this->output->enable_profiler(false);
        $this->routeConfig['properties']['includes'] = ['header' => false, 'footer' => false, 'modalPrepend' => false, 'modalAppend' => false] + $this->routeConfig['properties']['includes'];

        $upload = $this->config->item('page_image_upload_config') ?: $this->config->item('thumbnail_upload_config');
        $this->addJsVars(['EDITOR' => [
            'platform' => self::PLATFORM,
            'images' => base_url('api/pageImages'),
            'image' => ['max_bytes' => Page_image::maxBytes($upload), 'extensions' => Page_image::extensions($upload)],
            'site' => rtrim(base_url(), '/'),
        ] + $info + [
            // 고객사 단계는 아직 링크와 자료를 바꾸지 않는다 (V10). 쓰지 않는 주소와 자료의 이름은 보내지 않는다
            'choices' => page_editor_mode() === 'publish' ? ['pages' => [], 'resources' => (object)[]] : ['pages' => $this->getLinkPages(), 'resources' => (object)$this->getPublicResources()],
        ]]);
        $this->addCSS[] = base_url('public/assets/builder/css/editor.css');
        $this->addJS['tail'][] = base_url('public/assets/builder/vendor/libs/quill/quill.js');
        foreach (['EditorDraft', 'EditorTree', 'EditorPreview', 'EditorDrag', 'EditorImage', 'EditorList', 'EditorRichText', 'EditorLink', 'EditorData', 'EditorPanel', ...$scripts] as $name) $this->addJS['tail'][] = base_url("public/assets/builder/js/editor/{$name}.js");

        $this->viewApp(['subPage' => 'builder/editor/index', 'text' => $this->getText()] + $data);
    }

    /** 화면의 제목, 없으면 메뉴가 부르는 이름. 어느 화면인지는 옆의 주소로 안다 */
    private function getScreenTitle(string $screen): string
    {
        return $this->getPageTitle($this->screens[$screen], $this->getMenuNames()[$this->getScreenPath($screen)] ?? $this->lang->line('editor')['untitled']);
    }

    private function getScreenPath(string $screen): string
    {
        return '/'.preg_replace('~/index$~D', '', $screen);
    }

    /**
     * 편집기가 쓰는 블록 정의 [이름 => {title, description, props, labels, controls, sample}].
     * 정의에 controls 가 있는 블록만 넣을 수 있고, 그 블록만 sample(처음 값)이 있다.
     * 고객사 단계는 블록을 넣지 않으므로 sample 이 없고, props 는 덮어쓸 수 있는 칸만 보낸다
     */
    private function getBlockDefinitions(): array
    {
        $files = Resource_checker::readDefinitionFiles(Resource_checker::componentDirs(self::PLATFORM));
        $checker = page_editor_mode() === 'publish' ? new Resource_checker($files, [], self::PLATFORM) : null;
        $labels = $this->getBlockLabels();
        $list = [];
        // 블록 패널의 차례는 이름을 적은 차례다. 이름이 없는 블록은 그 뒤에 온다
        foreach (array_replace(array_intersect_key($labels, $files), $files) as $name => $item) {
            if(strpos($name, 'block.') !== 0 || $name === 'block._base') continue;
            $label = $labels[$name] ?? [];
            $controls = $item['controls'] ?? null;
            $props = array_merge($files[$item['extends'] ?? '']['props'] ?? [], $item['props'] ?? []);
            $list[$name] = [
                'title' => $label['title'] ?? $item['title'] ?? $name,
                'description' => $label['description'] ?? $item['description'] ?? '',
                'props' => $checker === null ? $props : (object)array_filter($props, [$checker, 'isOverridable']),
                'labels' => $label['props'] ?? [],
                'controls' => $controls,
                'sample' => $checker === null && $controls !== null && get_block_definition_error($item, self::PLATFORM) === '' ? array_merge($controls['sample'] ?? [], $label['sample'] ?? []) : null,
            ];
        }
        return $list;
    }

    /** 블록과 칸의 이름. component_{플랫폼}_lang.php 는 파생 프로젝트가 더하는 파일이고, 칸마다 템플릿의 이름을 덮는다 (docs/builder/components.md 7-13) */
    private function getBlockLabels(): array
    {
        $language = $this->config->item('language');
        $labels = [];
        foreach (['component', 'component_'.self::PLATFORM] as $name) {
            if(!is_file(APPPATH."language/{$language}/builder/{$name}_lang.php")) continue;
            $labels = array_replace_recursive($labels, $this->lang->load("builder/{$name}", $language, true)['component'] ?? []);
        }
        return $labels;
    }

    /** 화면(seo)과 구역의 칸 정의 */
    private function getScreenFields(): array
    {
        $definitions = (include APPPATH.'config/extra/builder/schemas/route.php')['definitions'];
        return ['seo' => $definitions['method_entry']['props']['seo']['props'], 'section' => $definitions['section']['props']];
    }
}
