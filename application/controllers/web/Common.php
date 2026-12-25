<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once APPPATH.'traits/BuilderWebPublicBlockTrait.php';
require_once APPPATH.'traits/BuilderWebDraftTrait.php';

/**
 * 사용자 페이지(web) 바탕 클래스 (docs/builder/v5-web-pages.md 2-4)
 *  - 화면을 여는 기준은 메뉴 권한이 아니라 route 메서드의 access 다. tbl_menu 와 메뉴 캐시는 읽지도 만들지도 않는다(관리자 메뉴와 같은 자리를 쓴다)
 *  - route 의 methods 에 적은 화면만 주소로 열린다. 나머지는 404
 */
class Common extends MY_Builder_WEB
{
    use BuilderWebPublicBlockTrait;
    use BuilderWebDraftTrait;

    /** 컨트롤러가 다시 만들지 않아도 methods 에 적으면 열리는 빌더의 화면 함수 */
    private const BUILDER_SCREENS = ['blank', 'list', 'view', 'add', 'edit'];

    /** 없는 함수 이름. 바탕 클래스의 _remap 이 설정(widgets·perform·redirectUri)으로 처리한다 */
    private const CONFIG_SCREEN = '-config';

    /** @var string|array 지금 화면을 누가 여는지 (get_route_access) */
    protected $access = [];

    /** 화면 컨트롤러가 정한 제목·검색 정보 (setSeo). 메서드 설정의 seo 위에 덮는다 */
    private array $seo = [];

    /** 이 화면의 대표 경로 (getCanonicalPath) */
    private string $canonicalPath = '/';

    function __construct()
    {
        $this->flag = 'web';
        $this->apiFlag = 'api';

        parent::__construct();

        $this->defaultController = 'home';
        $this->baseViewPath = 'web/layout/index';
        $this->load->helper(['builder/builder_page', 'builder/builder_site']);
        // 사용자 페이지의 API 는 /api/* 다
        $this->apiUri = base_url($this->apiFlag.'/');
        $this->addJsVars(['API_BASE_URI' => $this->apiUri]);
        $this->output->enable_profiler(false);
        if(!static::isEnabled()) show_404();

        if(empty($this->routeConfig)) return;

        $this->access = get_route_access($this->resourceLoader->routeEntry($this->router->class), $this->blockScreenMethod());
        // 바탕 클래스(checkLoggedIn·index)는 이 값으로 로그인이 필요한 화면인지 본다
        $isOpen = in_array($this->access, ['public', 'guest'], true);
        $this->routeConfig['properties']['allowNoLogin'] = $isOpen;

        // 다른 곳에서 로그인해 끊긴 회원에게도 로그인 없이 여는 화면은 보여 준다 (회원 화면은 checkLoggedIn 이 이유를 알린다)
        if($isOpen && $this->session->userdata('token') && !$this->isSessionTokenCurrent()) $this->destroyUserData();
    }

    /** 이 컨트롤러의 화면을 여는 프로젝트인지(.env 값 등). false 면 모두 404 이고 사이트맵에서도 빠진다 */
    public static function isEnabled(): bool
    {
        return true;
    }

    /** 칸 이름은 관리자 화면·API 와 같은 것(admin/form)을 쓴다. language/{언어}/web/ 에 적은 묶음('company' 등)은 묶음째로 이긴다 */
    protected function loadConfigs($builderConfigs = []): void
    {
        $this->lang->load('admin/form', $this->config->item('language'));
        parent::loadConfigs($builderConfigs);
    }

    public function _remap($method, $params = [])
    {
        if($this->router->class === 'common') {
            if($this->router->method !== 'index' || $this->fragment !== null) $this->denyUnknownScreen();
            $query = (string)($_SERVER['QUERY_STRING'] ?? '');
            redirect($this->defaultController.($query === '' ? '' : '?'.$query));
        }
        // methodNotInRoute 는 공통 메서드(downloader)를 세지 않으므로 직접 본다
        if(empty($this->routeConfig) || !isset($this->routeConfig['methods'][$this->blockScreenMethod()])) $this->denyUnknownScreen();

        if($this->fragment === null) {
            // 블록이 하나도 없는 초안도 widgets 로 그리는 화면이다
            $config = $this->draftId === null ? $this->methodConfig : ['widgets' => [[]]] + $this->methodConfig;
            $method = static::findScreenFunction($method, $this->router->class, $this->routeConfig['properties'], $config);
            if($method === '') $this->denyUnknownScreen();
            $this->canonicalPath = $this->getCanonicalPath($method, $params);
        }

        parent::_remap($method, $params);
    }

    /**
     * methods 에 있는 화면을 그릴 함수 이름. 그 이름의 함수가 화면이 아니면(물려받은 도우미) ''.
     * 함수가 없어도 widgets·perform·redirectUri 를 적은 화면은 바탕 클래스가 처리한다. 기준 메서드 index 는 함수 없이 뷰 파일(views/web/{class}/index.php)만 있어도 된다.
     * 사이트맵(controllers/Crawler_files.php)도 컨트롤러를 만들지 않고 부른다
     * @param array $properties route 의 properties (기본값을 채운 것)
     * @param array $config 메서드 설정 (기본값을 채운 것)
     */
    public static function findScreenFunction(string $method, string $class, array $properties, array $config): string
    {
        if($method === 'index') {
            $baseMethod = $properties['baseMethod'];
            // 바탕 클래스의 index 는 기준 메서드로 옮기거나 그 함수를 부른다. 기준 메서드가 index 면 자기를 끝없이 부른다
            if(static::isScreenFunction('index')) return 'index';
            if($baseMethod === 'index') {
                if(self::hasConfigScreen($config)) return self::CONFIG_SCREEN;
                return is_file(VIEWPATH."web/{$class}/index.php") ? 'blank' : '';
            }
            if($properties['noIndex']) return 'index';
            $method = $baseMethod;
        }

        if(method_exists(static::class, $method)) return in_array($method, self::BUILDER_SCREENS, true) || static::isScreenFunction($method) ? $method : '';
        return self::hasConfigScreen($config) ? $method : '';
    }

    /** 함수 없이 설정만으로 그리거나 옮기는 화면인지 */
    private static function hasConfigScreen(array $config): bool
    {
        $properties = $config['properties'];
        return (!empty($config['widgets']) && is_array($config['widgets'])) || !empty($properties['perform']) || !empty($properties['redirectUri']);
    }

    /** 화면 컨트롤러(이 클래스 말고)에 적은 함수인지 */
    private static function isScreenFunction(string $name): bool
    {
        return static::isControllerMethod($name) && (new ReflectionMethod(static::class, $name))->getDeclaringClass()->getName() !== self::class;
    }

    private function denyUnknownScreen(): void
    {
        if($this->fragment !== null) $this->sendFragmentError(404, lang('Incorrect Access'));
        show_404();
    }

    protected function checkLoggedIn()
    {
        parent::checkLoggedIn();

        // 초안은 access 대신 편집 권한으로 연다 (applyDraft 가 보았다)
        if($this->draftId !== null) return;
        if(is_route_access_allowed($this->access, $this->getUserCd())) return;

        // 비로그인 전용 화면(로그인 등)에 온 회원은 안내 없이 옮긴다
        $this->denyScreen($this->access === 'guest' ? '' : lang('Not Authorized'), base_url($this->loggedInRedirect), 403);
    }

    /** 이 access 로 여는 화면을 지금 보는 사람이 열 수 있는지. 초안에서는 편집자가 아니라 그 화면의 방문자로 본다 */
    private function isOpenToViewer($access): bool
    {
        foreach ($this->draftId === null ? [$this->getUserCd()] : $this->getDraftViewers() as $userCd) {
            if(!is_route_access_allowed($access, $userCd)) return false;
        }
        return true;
    }

    private function getUserCd(): ?string
    {
        return $this->isLoggedIn ? (string)($this->sessionData['user_cd'] ?? '') : null;
    }

    /** 거부한 화면은 상태 코드도 준다(검색 엔진·캐시). 옮길 곳이 지금 화면이면 되풀이되므로 옮기지 않는다 */
    protected function denyScreen(string $message, ?string $url, int $status): void
    {
        if($this->fragment === null) {
            if($url !== null && rtrim($url, '/') === rtrim(current_url(), '/')) {
                $url = null;
                if($message === '') $message = lang('Not Authorized');
            }elseif($status === 401 && web_auth_enabled()) {
                $path = $this->getReturnPath($this->getCurrentPath());
                if($path !== '') $url .= '?return='.rawurlencode($path);
            }
            if($message !== '') set_status_header($status);
        }
        parent::denyScreen($message, $url, $status);
    }

    /** 로그인 뒤 돌아갈 수 있는 사용자 페이지의 경로면 그대로, 아니면 '' (get_return_path) */
    protected function getReturnPath($path): string
    {
        return get_return_path($path, array_merge(['auth', 'web', 'index.php'], array_values($this->router->routes['except_folders'])));
    }

    /** 지금 화면의 경로와 쿼리. 주소를 연 것(GET)이 아니면 '' */
    private function getCurrentPath(): string
    {
        if($this->input->method() !== 'get') return '';
        $query = (string)($_SERVER['QUERY_STRING'] ?? '');
        return '/'.$this->uri->uri_string().($query === '' ? '' : '?'.$query);
    }

    /* 제목·검색 정보와 바깥 틀 (views/web/layout/index.php) */

    /** 화면 함수에서 제목·설명·이미지·noindex 를 정한다(레코드 제목 등). 적은 키만 설정의 seo 를 덮는다 */
    protected function setSeo(array $seo): void
    {
        $this->seo = array_merge($this->seo, $seo);
    }

    /**
     * 같은 화면을 여는 여러 주소(/home, /home/index, ?utm=…, 뒤에 붙인 아무 값) 가운데 검색 엔진에 알릴 하나.
     * 뒤의 값은 화면 함수가 받는 것만 넣는다
     */
    protected function getCanonicalPath(string $method, array $params): string
    {
        $class = $this->resourceLoader->routeKey($this->router->class);
        $count = method_exists($this, $method) ? (new ReflectionMethod($this, $method))->getNumberOfParameters() : 0;
        // 주소의 키로 그리는 화면은 함수가 받지 않아도 키마다 다른 화면이다
        if($this->hasWidgets() && count(array_filter($this->methodConfig['widgets'], 'is_address_key_block'))) $count = max(1, $count);
        // CI 는 주소의 값을 풀지 않고 준다
        $params = array_map(function ($value) { return rawurldecode((string)$value); }, array_slice($params, 0, $count));

        return implode('/', array_merge([self::getScreenLink($class, $this->blockScreenMethod(), $this->routeConfig['properties'], $params)], array_map('rawurlencode', $params)));
    }

    /** 화면의 대표 경로에서 뒤의 값 앞까지 ('/class' 또는 '/class/method'). 사이트맵도 쓴다 */
    public static function getScreenLink(string $class, string $name, array $properties, array $params = []): string
    {
        // 기준 메서드는 클래스 주소로 연다(값이 있으면 숫자일 때만, /class/글자 는 메서드 이름으로 읽힌다). noIndex 화면은 클래스 주소가 기준 메서드로 옮겨진다
        $isBase = $name === $properties['baseMethod'] && !$properties['noIndex'] && (!count($params) || ($name === 'index' && ctype_digit($params[0])));
        return "/{$class}".($isBase ? '' : "/{$name}");
    }

    protected function getSiteName(): string
    {
        $isKorean = $this->config->item('language') === 'korean';
        return (string)(($isKorean ? APP_NAME_KR : APP_NAME) ?: (APP_NAME ?: APP_NAME_KR));
    }

    /**
     * 빌더의 화면 스크립트(jQuery·Bootstrap·BuilderWidgets …)가 필요한 화면인지. 필요 없으면 CSS 만 붙는다.
     * 블록은 정의(components/block.*.php)의 js 로 안다. widgets 없이 목록·폼 화면을 쓰면 준비한 설정(WIDGETS)이 있다
     */
    protected function needsBuilderScripts(): bool
    {
        if(!$this->hasWidgets()) return !empty($this->jsVars['WIDGETS']);
        foreach ($this->blocks as $block) {
            if(!empty($this->getBlockDefinition($block['component'])['js'])) return true;
        }
        return false;
    }

    protected function afterViewApp($data = []): array
    {
        $data = parent::afterViewApp($data);

        // 플랫폼 이름('Web')만 있는 경로 표시는 내지 않는다. 화면 제목은 seo 로 정한다
        if(count($this->titleList) < 2) $this->titleList = [];

        // 구역은 배경이 화면 끝까지 간다. 그려진 구역이 없으면(보일 블록이 없음) 가운데 폭 그대로
        if($this->hasWidgets() && !isset($data['isFullWidth'])) {
            $data['isFullWidth'] = count(array_filter(array_column($data['sections'] ?? [], 'id'), 'strlen')) > 0;
        }

        $seo = $this->methodConfig['seo'] ?? [];
        $data['meta'] = get_page_meta(array_merge(is_array($seo) ? $seo : [], $this->seo), $this->getSiteName(), get_site_url(), $this->canonicalPath, $this->access === 'public' && $this->draftId === null);
        $data['isDraft'] = $this->draftId !== null;

        $data['hasBuilderScripts'] = $this->needsBuilderScripts();
        if(!$data['hasBuilderScripts']) {
            // viewWidgets() 가 늘 붙이는 블록 시작 스크립트. jQuery·BuilderWidgets 가 없으면 오류가 난다
            $script = base_url('public/assets/builder/js/app-page-widgets.js');
            $this->addJS['tail'] = array_values(array_diff(unravel_list($this->addJS['tail']), [$script]));
        }

        $data['siteMenu'] = $this->getSiteBlock('menu');
        $data['siteFooter'] = $this->getSiteBlock('footer');
        if($this->isSiteDraft) {
            // 없으면 head 가 파일의 토큰을 읽는다
            $data['draftTheme'] = $this->config->item('web_theme_config');
            // 흐린 색은 편집기가 그 칸에서 알린다. 개발 환경의 검사 표시가 고치는 모양을 가리지 않게 한다
            $data['configIssues'] = [];
        }

        $this->phptojs->put($this->getPageVars());
        return $data;
    }

    /** 위 메뉴·바닥글의 HTML (web_nav_config). 메서드 설정 layout 의 menu·footer 를 false 로 적은 화면은 '' */
    private function getSiteBlock(string $name): string
    {
        if(($this->methodConfig['layout'][$name] ?? true) === false) return '';
        $config = $this->config->item('web_nav_config');
        $settings = is_array($config[$name] ?? null) ? $config[$name] : [];
        $render = function () use ($name, $settings): string {
            return render_site_block($name, $settings, $this->prepareBlockSiteLinks($settings)['links'], $this->getSiteName());
        };
        return $this->isSiteDraft ? $this->runDraftBlock($render) ?? $this->renderDraftNotice('error', $this->skipReason) : $render();
    }

    /** block.site-menu·block.footer 를 화면의 widgets 로 놓아도 링크는 같은 규칙으로 고른다 (정의의 prepare) */
    protected function prepareBlockSiteLinks(array $settings): array
    {
        $links = get_site_links($settings['links'] ?? [], $this->config->item('route_config') ?: [], function ($access): bool {
            return $this->isOpenToViewer($access);
        }, $this->canonicalPath, $this->config->item('web_closed_screens'));
        return ['links' => $links, 'siteName' => $this->getSiteName()];
    }

    /**
     * 화면 스크립트의 common 변수. 훅(MY_Hooks::setPHPVars)이 넣은 값은 언어 파일 전체와 관리자 도구 주소까지 있어 여기 적은 것으로 바꾼다.
     * 로그인하지 않은 사람에게도 나가므로 화면이 addJsVars() 로 더하는 값도 공개해도 되는 것이어야 한다
     */
    private function getPageVars(): array
    {
        $vars = array_diff_key($this->jsVars, ['MODULE_URI' => true]);
        return array_merge([
            'HOST_URI' => base_url(),
            // 첫 플랫폼의 주소에는 플랫폼 이름이 없다 (/web/home 은 404)
            'BASE_URI' => base_url($this->baseUri),
            'CURRENT_URI' => $this->href,
            'HOOK_PHPTOJS_VAR_ISLOGIN' => $this->isLoggedIn,
            // 본인 세션의 API 토큰. 비로그인은 빈 값
            'HOOK_PHPTOJS_VAR_TOKEN' => $this->isLoggedIn ? ltrim(($this->config->item('token_prefix') ?: '').' '.$this->session->userdata('token')) : '',
            'LOCALE' => get_page_locale($this->lang->language, $vars['WIDGETS'] ?? []),
            'ERRORS' => [],
        ], $vars);
    }

    /* 메뉴 권한 대신 access */

    protected function setupPlatformMenu(): array
    {
        return [];
    }

    /** 화면을 여는 권한은 checkLoggedIn 이 access 로 보았다. 목록은 딸린 화면의 access 도 본다 */
    protected function setupPlatformPage()
    {
        if($this->methodConfig['category'] !== 'list') return;
        $this->pageAuth = $this->getListAuth($this->router->class);
        $this->limitListChildren();
    }

    private function canOpen(string $class, string $method): bool
    {
        return $this->isOpenToViewer(get_route_access($this->resourceLoader->routeEntry($class), $method));
    }

    /** 목록의 버튼·옆 폼 권한: 등록은 add, 수정·삭제는 edit 화면의 access. 적지 않은 화면은 회원만 */
    private function getListAuth(string $class): string
    {
        $auth = INIT_AUTH_CHAR;
        foreach (['create' => 'add', 'update' => 'edit', 'delete' => 'edit'] as $mode => $method) {
            if(!$this->canOpen($class, $method)) $auth = modify_auth_char($mode, $auth, 0);
        }
        return $auth;
    }

    /** 열 수 없는 옆 폼(add·edit 둘 다)과 모달 상세(view)는 목록에 붙이지 않는다. 폼 설정이 HTML 에 함께 나가기 때문이다 */
    private function limitListChildren(): void
    {
        $properties = &$this->methodConfig['properties'];
        if(!is_auth_avaliable('create', $this->pageAuth) && !is_auth_avaliable('update', $this->pageAuth)) {
            $properties['formExist'] = false;
            // 목록의 열은 계속 이 폼 설정에서 읽는다 (getListColumns)
            $properties['listFormConfig'] ??= $properties['formConfig'];
            $properties['formConfig'] = '';
        }
        if(!$this->canOpen($this->router->class, 'view')) {
            $properties['viewConfig'] = '';
            $this->methodConfig['actions']['view'] = false;
        }
    }

    /** 모달로 쌓는 목록과 달력도 열 수 없는 폼·상세의 주소를 내려 주지 않는다 */
    protected function hasListChild(array $list, string $role): bool
    {
        $isOpen = $role === 'modal' ? $this->canOpen($list['class'], 'view') : $this->canOpen($list['class'], 'add') || $this->canOpen($list['class'], 'edit');
        return $isOpen && parent::hasListChild($list, $role);
    }

    protected function dropBlockSideForm(): void
    {
        $this->limitListChildren();
        parent::dropBlockSideForm();
    }

    /** 다른 화면의 블록은 그 화면을 열 수 있는 사람에게만 보인다 */
    protected function getResourceAuth(string $class, string $method, string $baseMethod): ?string
    {
        if(!$this->canOpen($class, $method)) return null;
        $category = $this->resourceLoader->routeEntry($class)['methods'][$method]['category'] ?? '';
        return $category === 'list' ? $this->getListAuth($class) : INIT_AUTH_CHAR;
    }

    /** 같은 class 라도 화면마다 access 가 다르다 */
    protected function hasSameMenu(string $class, string $method, string $baseMethod): bool
    {
        return false;
    }

    /** 메뉴의 읽기 권한이 없으므로 비공개 파일은 닫아 둔다. 여는 화면은 자기 컨트롤러에서 글의 공개 여부를 보고 재정의한다 */
    protected function canAccessPrivateFile($file, string $class): bool
    {
        return false;
    }

    /* 설치 화면은 관리자 쪽에서만 연다 */

    protected function setupBuilderDB()
    {
        redirect('admin');
    }

    public function addSystemUser()
    {
        redirect('admin');
    }
}
