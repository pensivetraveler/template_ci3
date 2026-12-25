<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 메뉴·페이지 권한과 플랫폼별 화면 준비 (MY_Builder_WEB)
 */
trait BuilderWebPlatformTrait
{
    /** 화면의 제목(경로 표시·폼 카드·엑셀 올리기)으로 메뉴 이름을 쓴다. resource_create 가 만든 컨트롤러가 켜고, titleList 에 제목을 적는 컨트롤러는 켜지 않는다 */
    protected bool $isMenuTitle = false;

    protected function setupPlatform()
    {
        $this->menuList = $this->setupPlatformMenu();

        $this->setupPlatformRedirect();

        $this->setupPlatformPage();

        // 화면 함수가 titleList 에 '목록' 같은 이름을 더하기 전이다
        if($this->isMenuTitle) $this->titleList[] = $this->getMenuTitle();

        // fragment 는 요청한 블록의 설정만 만든다 (viewFragment)
        if($this->fragment === null) $this->setJSVariables();
    }

    /** 이 화면을 가리키는 메뉴의 title. 시스템 관리자가 아니면 화면을 열게 한 메뉴(currentMenu)다 — 볼 수 없는 메뉴의 이름을 보이지 않는다. 뷰가 왼쪽 메뉴처럼 __('nav.'…) 로 읽는다. 그 메뉴가 없으면 기준 화면의 메뉴, 저장된 메뉴에 아직 없으면 설정의 메뉴, 그것도 없으면 클래스 이름 */
    protected function getMenuTitle(): string
    {
        if($this->isLoggedIn && !$this->isSystemAdmin && ($this->currentMenu['title'] ?? '') !== '') return $this->currentMenu['title'];

        $class = $this->router->class;
        $baseMethod = $this->routeConfig['properties']['baseMethod'];
        $method = $this->router->method === 'index' ? $baseMethod : $this->router->method;
        foreach ([$this->fullMenuList, $this->config->item("{$this->flag}_nav_menu") ?: []] as $menus) {
            foreach ([$method, $baseMethod] as $name) {
                $title = $this->findPageMenus($menus, $name, $baseMethod, $class)[0]['title'] ?? '';
                if($title !== '') return $title;
            }
        }
        return ucfirst($class);
    }

    protected function setupPlatformMenu(): array
    {
        $menuList = $this->setMenuList();
        $this->fullMenuList = $menuList;

        if($this->isLoggedIn){
            // 메뉴 DB·권한을 쓰지 않는 모드: 현재 메뉴만 정하고 권한은 전체 허용(setupPlatformPage가 INIT_AUTH_CHAR 사용)
            if(!env('CACHING_MENU')) return $this->setupPlatformMenuWithoutAuth($menuList);

            if(!$this->isSystemAdmin) {
                $authList = $this->Model_Menu_Auth->getList([], [
                    'where' => [
                        'grade_cd' => $this->sessionData['user_cd'],
                        'is_show' => 1,
                    ],
                ]);

                $menuList = $this->setupPlatformMenuAuth($menuList, $authList);
            }
        }

        return $menuList;
    }

    /**
     * CACHING_MENU=false 일 때 메뉴 처리.
     * 메뉴 권한 데이터(menu_auth)가 없으므로 시스템 관리자가 아니면 isSuper 메뉴만 빼고,
     * 현재 메뉴(currentMenu)를 정해 setupPlatformPage()가 로그인 사용자를 계속 리다이렉트하지 않게 한다.
     */
    protected function setupPlatformMenuWithoutAuth($menuList): array
    {
        return array_values(array_reduce($menuList ?: [], function($acc, $item) {
            if(!$this->isSystemAdmin && !empty($item['isSuper'])) return $acc;

            if($item['isSubMenu'] && !empty($item['subMenu'])) {
                $item['subMenu'] = $this->setupPlatformMenuWithoutAuth($item['subMenu']);
            }

            $this->setCurrentMenu($item);
            $acc[] = $item;

            return $acc;
        }, []));
    }

    protected function setupPlatformMenuAuth($menuList, $authList = [])
    {
        $menuIdList = array_column($authList, 'menu_id');

        return array_reduce($menuList, function($acc, $item) use($authList, $menuIdList) {
            // isSuper 메뉴는 권한 행이 있어도 시스템 관리자만 (API checkApiPermission 과 같은 기준)
            if(!$this->isSystemAdmin && !empty($item['isSuper'])) return $acc;

            $valid = false;
            if($item['isAuth']) {
                if(in_array($item['menuId'], $menuIdList)) {
                    $idx = array_search($item['menuId'], $menuIdList);
                    $item['menuAuth'] = $authList[$idx]->menu_auth;
                    $item['scopeCd'] = $authList[$idx]->scope_cd;
                    if($item['isSubMenu']) {
                        $item['subMenu'] = $this->setupPlatformMenuAuth($item['subMenu'], $authList);
                    }
                    $valid = true;
                }
            }else{
                // 부모가 권한을 보지 않아도 하위 메뉴는 자기 권한으로 거른다
                if($item['isSubMenu']) $item['subMenu'] = $this->setupPlatformMenuAuth($item['subMenu'], $authList);
                $valid = true;
            }

            if($valid) {
                $this->setCurrentMenu($item);
                $acc[] = $item;
            }

            return $acc;
        }, []);
    }

    protected function setCurrentMenu($menuData)
    {
        if(
            $this->router->class === $menuData['class']
        ) {
            $exact = $this->router->method === $menuData['method'];
            if(
                $exact
                ||
                $this->router->method === $this->routeConfig['properties']['baseMethod']
                ||
                in_array($this->router->method, array_keys($this->routeConfig['methods']))
                ||
                in_array($this->router->method, $this->commonMethods, true)
            ) {
                // 같은 class 메뉴가 여럿이면(frameLogs/summary·traffics 등) method 가 같은 메뉴를 우선 (권한 행이 메뉴마다 다름)
                $currentExact = !empty($this->currentMenu) && $this->router->method === ($this->currentMenu['method'] ?? null);
                if($exact || !$currentExact) $this->currentMenu = $menuData;
            }
        }
    }

    protected function setupPlatformPage()
    {
        if($this->isLoggedIn && !$this->isSystemAdmin) {
            if(empty($this->currentMenu)) {
                $this->denyScreen('', base_url($this->loggedInRedirect), 403);
            }

            $baseMethod = $this->routeConfig['properties']['baseMethod'];
            $currMethod = $this->router->method === 'index' ? $baseMethod : $this->router->method;

            // 이 화면을 가리키는 메뉴가 따로 있으면 그 메뉴를 볼 수 있어야 한다 (같은 class 의 다른 메뉴로 대신하지 않음)
            if(count($this->findPageMenus($this->fullMenuList, $currMethod, $baseMethod))) {
                $ownMenus = $this->findPageMenus($this->menuList, $currMethod, $baseMethod);
                if(!count($ownMenus)) $this->denyScreen('Not Authorized', base_url($this->loggedInRedirect), 403);
                $this->currentMenu = $ownMenus[0];
            }

            $this->pageAuth = $this->currentMenu['menuAuth'] ?? INIT_AUTH_CHAR;
            $this->scope = $this->currentMenu['scopeCd'] ?? '';

            // 메뉴가 가리키는 화면(메뉴의 method 또는 기준 화면)은 메뉴 표시만 확인 — 표시 = 첫 화면 열람
            $menuMethod = $this->currentMenu['method'] ?? '';
            if(in_array($menuMethod, ['', 'index'], true)) $menuMethod = $baseMethod;
            if($currMethod === $baseMethod || $currMethod === $menuMethod) return;

            // 그 안에서 여는 등록·수정·상세 등은 API 권한 검사(MY_Builder_API::checkApiPermission)와 같은 기준. 'a|b' 는 하나만 켜져 있어도 통과
            $mode = $this->getPageAuthMode($currMethod);
            if($mode === '') return;
            foreach (explode('|', $mode) as $item) {
                if(is_auth_avaliable($item, $this->pageAuth)) return;
            }

            $this->denyScreen('Not Authorized', $this->href . DIRECTORY_SEPARATOR . $baseMethod, 403);
        }
    }

    /**
     * 메뉴 목록에서 지금 class 의 이 화면을 가리키는 항목 (메뉴 method 가 비었거나 index 면 기준 화면)
     * $class 를 주면 그 class 의 메뉴 (route 키와 대소문자가 다를 수 있다: myInfo ↔ myinfo)
     */
    protected function findPageMenus(array $menus, string $method, string $baseMethod, ?string $class = null): array
    {
        $found = [];
        foreach ($menus as $menu) {
            if(!empty($menu['subMenu'])) $found = array_merge($found, $this->findPageMenus($menu['subMenu'], $method, $baseMethod, $class));
            if($class === null ? ($menu['class'] ?? '') !== $this->router->class : strcasecmp($menu['class'] ?? '', $class) !== 0) continue;
            $menuMethod = $menu['method'] ?? '';
            if(($menuMethod === '' || $menuMethod === 'index' ? $baseMethod : $menuMethod) === $method) $found[] = $menu;
        }
        return $found;
    }

    /**
     * 화면을 여는 데 필요한 권한 자리. '' 는 메뉴 표시만 확인 (메뉴가 가리키는 화면은 이 함수 전에 통과)
     *  - 목록: '' (API 목록 GET 과 같음)
     *  - 상세(category view): 'read|update' (API 단건 GET 과 같음)
     *  - 그 밖: method 설정의 mode, 없으면 $pageAuthMethodModes. mode 'read' 는 상세 전용 자리라 '' 로 봄
     */
    protected function getPageAuthMode(string $method, ?array $config = null): string
    {
        $config = $config ?? $this->methodConfig;
        $category = $config['category'] ?? '';
        if($category === 'list') return '';

        $mode = (string)($config['mode'] ?? '');
        if($category === 'view' && in_array($mode, ['', 'read'], true)) return 'read|update';
        if($mode === 'read') return '';
        if($mode !== '') return $mode;

        return $this->pageAuthMethodModes[$method] ?? '';
    }

    protected function setupPlatformRedirect()
    {
        if($this->isLoggedIn) {
            // menuList는 isUse 필터로 키가 비어 있을 수 있고 첫 항목이 하위 메뉴 묶음일 수 있음 → class 있는 첫 메뉴, 없으면 설정값 유지
            $firstMenu = null;
            foreach ($this->menuList as $menu) {
                foreach ($menu['isSubMenu'] ? ($menu['subMenu'] ?? []) : [$menu] as $candidate) {
                    if(!empty($candidate['class'])) {
                        $firstMenu = $candidate;
                        break 2;
                    }
                }
            }
            if($firstMenu) {
                $class = $firstMenu['class'];
                $method = $firstMenu['method'] === 'index' ? '' : $firstMenu['method'];
                $this->loggedInRedirect = $this->baseUri . DIRECTORY_SEPARATOR . $class . ($method ? DIRECTORY_SEPARATOR . $method : '');
            }

//            switch ($this->sessionData['user_cd']) {
//                case 'USR001':
//                    $this->loggedInRedirect = 'admin/administrators';
//                    break;
//                case 'USR002':
//                    $this->loggedInRedirect = 'admin/frames';
//                    break;
//            }
        }

        if(in_array(
            $this->router->class,
            $this->config->get('platform_config.notAllowAccess', [])
        )) {
            $this->denyScreen('', base_url($this->isLoggedIn?$this->loggedInRedirect:$this->noLoginRedirect), 403);
        }

        $this->addJsVars([
            'LOGGED_IN_REDIRECT' => base_url($this->loggedInRedirect),
            'NO_LOGIN_REDIRECT' => base_url($this->noLoginRedirect),
        ]);
    }
}
