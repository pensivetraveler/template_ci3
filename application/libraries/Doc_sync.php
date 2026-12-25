<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'traits/BuilderCommonTrait.php';
require_once APPPATH.'traits/BuilderColumnsTrait.php';
require_once APPPATH.'traits/BuilderWebPlatformTrait.php';
require_once APPPATH.'libraries/Resource_checker.php';
require_once APPPATH.'libraries/Public_reader.php';

/**
 * 개발 문서(docs/ 의 .md)의 표시 자리를 설정에서 만든 표로 채운다 (빌더-265, docs/builder/resources.md 15장). module/cli doc_sync 가 쓴다.
 *
 *   <!-- builder:fields admin/boards -->
 *   (여기만 바뀐다. 자리 밖은 바이트까지 그대로)
 *   <!-- /builder -->
 *
 * - 방향은 설정 → 문서 하나다. DB 는 읽지 않으므로 같은 설정이면 같은 표가 나온다
 * - 설정의 기본값, 메뉴 권한, 목록 칸은 화면이 쓰는 함수(trait)로 읽는다. 여기서 다시 해석하지 않는다
 */
class Doc_sync
{
    use BuilderCommonTrait, BuilderColumnsTrait, BuilderWebPlatformTrait;

    private const NAME = '[A-Za-z][A-Za-z0-9_]*';
    /** 자리의 종류 => 대상의 모양 */
    private const KINDS = [
        'menu' => '[a-z]+',
        'screens' => '[a-z]+(?:/'.self::NAME.')?',
        'fields' => '[a-z]+/'.self::NAME,
        'public' => self::NAME,
    ];

    private const ACCESS_NAMES = ['public' => '누구나', 'guest' => '비로그인만', 'member' => '로그인한 회원'];
    private const MODE_NAMES = ['create' => '등록', 'read' => '상세', 'update' => '수정', 'delete' => '삭제', 'export' => '내보내기', 'import' => '가져오기'];
    private const LENGTH_NAMES = ['max_length' => '자까지', 'min_length' => '자부터', 'exact_length' => '자'];

    /** trait 가 화면 컨트롤러의 것으로 읽는 값. isSystemAdmin 이 false 라 메뉴 함수는 등급을 가진 관리자로 본다 */
    protected $config;
    protected $router;
    protected $resourceLoader;
    protected string $flag = '';
    protected array $allowedMethods = [];
    protected bool $isSystemAdmin = false;

    private $CI;
    /** @var callable (플랫폼 이름) 그 플랫폼의 설정을 읽는다 (Cli::loadBuilderPlatform) */
    private $loadPlatform;
    /** 플랫폼을 읽기 전의 설정과 언어 */
    private ?array $initial = null;
    /** 쓰는 메뉴 (기본값을 채운 것) */
    private array $menus = [];

    public function __construct(callable $loadPlatform)
    {
        $this->CI =& get_instance();
        $this->config = $this->CI->config;
        $this->router = $this->CI->router;
        $this->loadPlatform = $loadPlatform;
    }

    /**
     * 문서를 읽어 바꿀 내용을 만든다. 파일은 바꾸지 않는다. 하나라도 만들 수 없으면 까닭을 모두 담은 예외.
     * @param string $path 저장소 폴더에서 본 경로 (docs/spec/boards.md)
     * @return array {file, before, after, report: [출력할 줄, …]}
     */
    public function plan(string $path): array
    {
        if(!is_cli() || ENVIRONMENT !== 'development') throw new RuntimeException('개발 환경의 명령줄에서만 쓴다');
        $file = self::findFile($path);
        $before = file_get_contents($file);
        if($before === false) throw new RuntimeException("읽을 수 없다: {$path}");

        $after = '';
        $end = 0;
        $report = $problems = [];
        foreach (self::findPlaces($before) as $place) {
            // 틀린 설정의 PHP 경고도 까닭으로 알린다. 넘기면 반쯤 빈 표가 문서에 들어간다
            set_error_handler(function (int $level, string $message, string $source, int $line): bool {
                if(error_reporting() & $level) throw new ErrorException($message, 0, $level, $source, $line);
                return true;
            });
            try {
                $lines = $this->render($place['kind'], $place['target']);
            } catch (Throwable $e) {
                $problems[] = "{$place['line']}번째 줄: ".$e->getMessage().($e instanceof RuntimeException ? '' : ' ('.basename($e->getFile()).":{$e->getLine()})");
                continue;
            } finally {
                restore_error_handler();
            }
            $old = substr($before, $place['start'], $place['length']);
            $new = implode($place['eol'], $lines).$place['eol'];
            $after .= substr($before, $end, $place['start'] - $end).$new;
            $end = $place['start'] + $place['length'];

            $report[] = ($old === $new ? '  same   : ' : '  change : ')."{$place['line']}번째 줄 {$place['kind']} {$place['target']}";
            if($old === $new) continue;
            $oldLines = $old === '' ? [] : preg_split('/\r?\n/', preg_replace('/\r?\n$/D', '', $old));
            $changes = array_merge(preg_replace('/^/', '    - ', array_diff($oldLines, $lines)), preg_replace('/^/', '    + ', array_diff($lines, $oldLines)));
            array_push($report, ...($changes ?: ['    줄의 차례·개수나 줄바꿈 글자만 다르다']));
        }
        if(count($problems)) throw new RuntimeException(implode("\n  ", $problems));
        return ['file' => $file, 'before' => $before, 'after' => $after.substr($before, $end), 'report' => $report];
    }

    /** 옆에 다 쓴 다음 이름을 바꾼다. 중간에 실패하거나 죽어도 문서는 처음 그대로이거나 다 바뀐 것이다 */
    public function write(array $plan): void
    {
        $file = $plan['file'];
        $temporary = @tempnam(dirname($file), '.doc_sync.');
        try {
            // 폴더에 쓸 수 없으면 tempnam 은 시스템의 임시 폴더에 만든다. 거기서는 한 번에 바꿀 수 없다
            if($temporary === false || dirname($temporary) !== dirname($file)) throw new RuntimeException('문서의 폴더에 쓸 수 없다');
            if(file_put_contents($temporary, $plan['after']) !== strlen($plan['after']) || !chmod($temporary, fileperms($file) & 0777)) throw new RuntimeException('문서를 쓸 수 없다');
            // 컨테이너의 root 로 불러도 호스트에서 고칠 수 있게 한다. root 가 아니면 바꾸지 못하고 부른 사람의 파일이 된다
            @chown($temporary, fileowner($file));
            @chgrp($temporary, filegroup($file));
            if(file_get_contents($file) !== $plan['before']) throw new RuntimeException('그 사이 문서가 바뀌었다. 다시 실행한다');
            if(!rename($temporary, $file)) throw new RuntimeException('문서를 바꿀 수 없다');
        } finally {
            if($temporary !== false && is_file($temporary)) unlink($temporary);
        }
    }

    /** docs/ 아래의 있는 .md 만. realpath 가 적은 경로와 다르면 .. 이나 심볼릭 링크를 지난 것이다 */
    private static function findFile(string $path): string
    {
        if(!preg_match('~^docs/.+\.md$~D', $path)) throw new RuntimeException("docs/ 아래의 .md 만 쓸 수 있다: {$path}");
        $file = realpath(FCPATH).'/'.$path;
        if(!is_file($file)) throw new RuntimeException("없는 파일: {$path}");
        if(realpath($file) !== $file) throw new RuntimeException("..·심볼릭 링크를 지나는 경로는 쓸 수 없다: {$path}");
        return $file;
    }

    /**
     * 표시 자리 [{line, kind, target, eol, start, length}, …]. start·length 는 표시 두 줄 사이의 바이트 자리.
     * 코드 블록(```) 안의 표시는 보기이므로 지나친다. 틀린 표시가 하나라도 있으면 모두 담은 예외
     */
    public static function findPlaces(string $text): array
    {
        $places = $problems = [];
        $open = null;
        $fence = '';
        $offset = 0;
        foreach (preg_split('/(?<=\n)/', $text) as $index => $line) {
            $number = $index + 1;
            $start = $offset;
            $offset += strlen($line);
            $content = rtrim($line, "\r\n");

            if($open === null && preg_match('/^ {0,3}(`{3,}(?=[^`]*$)|~{3,})(.*)$/D', $content, $match)) {
                if($fence === '') $fence = $match[1];
                elseif(strpos($match[1], $fence) === 0 && trim($match[2]) === '') $fence = '';
                continue;
            }
            if($fence !== '' || !preg_match('~^\s*<!--\s*/?\s*builder\b~i', $content)) continue;

            if($content === '<!-- /builder -->') {
                if($open === null) $problems[] = "{$number}번째 줄: 여는 표시가 없는 <!-- /builder -->";
                else $places[] = $open + ['length' => $start - $open['start']];
                $open = null;
                continue;
            }
            if($open !== null) $problems[] = "{$open['line']}번째 줄: 닫는 표시 <!-- /builder --> 가 없다";
            $open = ['line' => $number, 'kind' => '', 'target' => '', 'eol' => substr($line, -2) === "\r\n" ? "\r\n" : "\n", 'start' => $offset];
            if(!preg_match('~^<!-- builder:(\S+) (\S+) -->$~D', $content, $match)) {
                $problems[] = "{$number}번째 줄: 표시의 모양이 틀렸다. <!-- builder:종류 대상 --> 을 한 줄에 그대로 적는다";
            }elseif(!isset(self::KINDS[$match[1]])) {
                $problems[] = "{$number}번째 줄: 모르는 종류 '{$match[1]}' (".implode(', ', array_keys(self::KINDS)).')';
            }elseif(!preg_match('~^'.self::KINDS[$match[1]].'$~D', $match[2])) {
                $problems[] = "{$number}번째 줄: {$match[1]} 의 대상이 틀렸다: {$match[2]}";
            }else{
                [, $open['kind'], $open['target']] = $match;
            }
        }
        if($open !== null) $problems[] = "{$open['line']}번째 줄: 닫는 표시 <!-- /builder --> 가 없다";
        if(count($problems)) throw new RuntimeException(implode("\n  ", $problems));
        return $places;
    }

    /** @return string[] 자리에 넣을 줄 */
    private function render(string $kind, string $target): array
    {
        if($kind === 'public') {
            $this->usePlatform('web');
            return $this->renderPublic($target);
        }
        [$flag, $class] = explode('/', $target) + [1 => ''];
        $this->usePlatform($flag);
        if($kind === 'menu') return $flag === 'web' ? $this->renderSiteMenu() : $this->renderMenu();
        if($kind === 'fields') return $this->renderFields($class);

        $classes = $class === '' ? array_keys($this->config->item('route_config') ?: []) : [$class];
        return self::table(['화면', '주소', '제목', '종류', '할 수 있는 것', '여는 사람'], array_merge([], ...array_map([$this, 'listScreens'], array_map('strval', $classes))));
    }

    /* --------------------------------------------------------------- */
    /* 설정 읽기                                                         */
    /* --------------------------------------------------------------- */

    /** 플랫폼끼리 같은 이름(route_config 등)을 쓰므로 다른 플랫폼을 읽기 전에 처음으로 되돌린다. 언어는 늘 한국어다 */
    private function usePlatform(string $flag): void
    {
        if($this->flag === $flag) return;
        if(!is_file(APPPATH."config/extra/{$flag}/{$flag}_base_config.php") || !is_dir(APPPATH."controllers/{$flag}")) throw new RuntimeException("없는 플랫폼: {$flag}");

        $lang = $this->CI->lang;
        $this->initial = $this->initial ?? [$this->config->config, $this->config->is_loaded, $lang->language, $lang->is_loaded];
        [$this->config->config, $this->config->is_loaded, $lang->language, $lang->is_loaded] = $this->initial;
        ($this->loadPlatform)($flag);
        $this->flag = $flag;
        $this->resourceLoader = $this->CI->resourceLoader;
        $this->CI->load->helper(['form', 'language', 'builder/builder_auth', 'builder/builder_menu', 'builder/builder_site']);

        $this->config->set_item('language', 'korean');
        // 사용자 페이지도 칸 이름은 관리자 것을 쓴다 (web/Common::loadConfigs)
        $names = array_merge(['builder/base', 'admin/form'], array_map(function (string $file) use ($flag): string {
            return $flag.'/'.basename($file, '_lang.php');
        }, glob(APPPATH."language/korean/{$flag}/[!.]*_lang.php") ?: []));
        foreach ($names as $name) $lang->load($name, 'korean');

        $this->menus = $flag === 'web' ? [] : self::findUsedMenus($this->getMenuList());
    }

    /** route 설정 [이름, 기본값을 채우기 전, 채운 것] */
    private function getRoute(string $class): array
    {
        $key = $this->resourceLoader->routeKey($class);
        $entry = $this->resourceLoader->routeEntry($class);
        if(empty($entry['methods'])) throw new RuntimeException("없는 리소스이거나 화면(route)이 없다: {$this->flag}/{$class}");
        $route = $this->fillRouteConfigProperties($key, $entry);
        $route['methods'] = array_map([$this, 'fillMethodConfigProperties'], $route['methods']);
        return [$key, $entry, $route];
    }

    private static function findUsedMenus(array $menus): array
    {
        $used = [];
        foreach ($menus as $menu) {
            if(!$menu['isUse']) continue;
            $menu['subMenu'] = self::findUsedMenus($menu['subMenu']);
            // 권한 행의 menu_id 와 견주는 값. 여기서는 권한 행을 넣지 않는다
            $used[] = ['menuId' => 0] + $menu;
        }
        return $used;
    }

    /* --------------------------------------------------------------- */
    /* 메뉴·화면                                                         */
    /* --------------------------------------------------------------- */

    private function renderMenu(): array
    {
        $rows = [];
        $add = function (array $menus, string $parent) use (&$add, &$rows): void {
            foreach ($menus as $menu) {
                $title = $parent.$this->getMenuTitle($menu);
                $screen = $access = '';
                if($menu['class'] !== '') {
                    [$class, $entry, $route] = $this->getRoute($menu['class']);
                    $method = $menu['method'] === 'index' ? $route['properties']['baseMethod'] : $menu['method'];
                    $screen = "{$this->flag}/{$class}/{$method}";
                    $access = $this->getAccess($class, $method, $entry, $route);
                }
                $rows[] = [$title, $screen, $access];
                $add($menu['subMenu'], "{$title} / ");
            }
        };
        $add($this->menus, '');
        return self::table(['메뉴', '화면', '여는 사람'], $rows);
    }

    /** 사용자 페이지의 위 메뉴와 바닥글. 링크가 여는 화면은 화면과 같은 함수(find_site_screen)로 찾는다 */
    private function renderSiteMenu(): array
    {
        $routes = $this->config->item('route_config') ?: [];
        $rows = [];
        foreach (['menu' => '위 메뉴', 'footer' => '바닥글'] as $place => $name) {
            foreach ($this->config->item('web_nav_config')[$place]['links'] ?? [] as $link) {
                $screen = find_site_screen($link['url'] ?? '', $routes);
                $access = [];
                if($screen !== null) $access[] = self::nameAccess(get_route_access($routes[$screen[0]], $screen[1]));
                if(array_key_exists('access', $link)) $access[] = '링크는 '.self::nameAccess(get_route_access(['methods' => ['link' => $link]], 'link'));
                $rows[] = [$name, get_block_text($link['text'] ?? ''), $link['url'] ?? '', $screen === null ? '' : "web/{$screen[0]}/{$screen[1]}", implode(', ', $access)];
            }
        }
        return self::table(['자리', '글자', '주소', '화면', '여는 사람'], $rows);
    }

    private function listScreens(string $class): array
    {
        [$class, $entry, $route] = $this->getRoute($class);
        $properties = $route['properties'];

        // 주소는 컨트롤러 이름을 따른다 (route 의 myinfo → /admin/myInfo)
        $name = $class;
        foreach (glob(APPPATH."controllers/{$this->flag}/[!.]*.php") ?: [] as $file) {
            if(strcasecmp(basename($file, '.php'), $class) === 0) $name = lcfirst(basename($file, '.php'));
        }
        $link = ($this->flag === $this->router->routes['default_platform'] ? '' : "/{$this->flag}")."/{$name}";

        $rows = [];
        foreach ($route['methods'] as $method => $config) {
            $isBase = $method === $properties['baseMethod'] && !$properties['noIndex'];
            $menu = $this->findPageMenus($this->menus, $method, $properties['baseMethod'], $class)[0] ?? null;
            $rows[] = [
                "{$this->flag}/{$class}/{$method}",
                $config['category'] === 'action' ? '' : $link.($isBase ? '' : "/{$method}"),
                $menu !== null ? $this->getMenuTitle($menu) : get_block_text($config['seo']['title'] ?? ''),
                self::nameScreen($config),
                implode('·', self::findActions($config, $route)),
                $this->getAccess($class, $method, $entry, $route),
            ];
        }
        return $rows;
    }

    private static function nameScreen(array $config): string
    {
        if(!empty($config['widgets'])) return '블록';
        switch ($config['category']) {
            case 'list' : return $config['type'] === 'log' ? '로그' : '목록'.($config['properties']['formExist'] ? ' + 옆 폼' : '');
            case 'form' : return '폼';
            case 'view' : return '상세';
            case 'excel' : return '엑셀 가져오기';
            case 'blank' : return '전용 화면';
            case 'action' : return '동작(화면 없음)';
            default : return (string)$config['category'];
        }
    }

    /** 목록은 메뉴 권한의 자리를 정하는 함수로 본다. 옆 폼도 화면도 없는 버튼은 목록이 숨기므로 뺀다 (prepareListData) */
    private static function findActions(array $config, array $route): array
    {
        if($config['category'] === 'form') return array_filter([self::MODE_NAMES[$config['mode']] ?? '']);
        $modes = auth_to_array(make_base_auth_from_method($config, $route['methods']));
        if($config['category'] === 'list') {
            foreach (['create' => ['add', 'formExist'], 'update' => ['edit', 'formExist'], 'read' => ['view', 'viewConfig']] as $mode => [$screen, $property]) {
                if(empty($config['properties'][$property]) && !in_array($screen, $route['properties']['allows'], true)) $modes[$mode] = false;
            }
        }
        return array_values(array_intersect_key(self::MODE_NAMES, array_filter($modes)));
    }

    /** 화면을 여는 사람. web 은 get_route_access(), 관리자는 메뉴를 거르는 함수에 등급의 권한 행이 없을 때와 다 있을 때를 넣어 본다 */
    private function getAccess(string $class, string $method, array $entry, array $route): string
    {
        if(in_array($this->flag, Resource_checker::ACCESS_PLATFORMS, true)) return self::nameAccess(get_route_access($entry, $method));
        if($route['properties']['allowNoLogin']) return '누구나 (로그인 전 화면)';

        // 이 화면을 가리키는 메뉴가 없으면 같은 class 의 다른 메뉴로 연다 (setupPlatformPage)
        $isIn = function (array $menus, array $methods) use ($class, $route): bool {
            foreach ($methods as $name) if(count($this->findPageMenus($menus, (string)$name, $route['properties']['baseMethod'], $class))) return true;
            return false;
        };
        $methods = $isIn($this->menus, [$method]) ? [$method] : array_keys($route['methods']);
        if($isIn($this->setupPlatformMenuAuth($this->menus, []), $methods)) return '로그인한 관리자';
        if($isIn($this->setupPlatformMenuWithoutAuth($this->menus), $methods)) return '등급별 (운영 화면에서 정함)';
        return $isIn($this->menus, $methods) ? '시스템 관리자' : '시스템 관리자 (메뉴 없음, 컨트롤러가 달리 정할 수 있음)';
    }

    /** @param string|array $access get_route_access() 의 값 */
    private static function nameAccess($access): string
    {
        if(is_array($access)) return count($access) ? implode(', ', $access).' 등급' : '아무도 못 엶';
        return self::ACCESS_NAMES[$access];
    }

    private function getMenuTitle(array $menu): string
    {
        $title = $this->CI->lang->line_exists('nav.'.$menu['title'], [], false);
        return is_string($title) ? $title : $menu['title'];
    }

    /* --------------------------------------------------------------- */
    /* 칸                                                               */
    /* --------------------------------------------------------------- */

    /** 화면마다 쓰는 설정을 화면과 같은 차례로 찾아(다른 이름의 설정도) 폼 설정이 같은 것끼리 표 하나로 만든다 */
    private function renderFields(string $class): array
    {
        [$class, , $route] = $this->getRoute($class);
        $sets = [];
        foreach ($route['methods'] as $method => $config) {
            if(!empty($config['widgets']) || !in_array($config['category'], ['list', 'form', 'view'], true)) continue;
            $properties = $config['properties'];
            $isList = $config['category'] === 'list';
            $find = function (string $kind, $name) use ($class, $method): array {
                $value = $this->resourceLoader->entityConfig($this->resourceLoader->entityConfigNames($kind, $class, (string)$method, is_string($name) ? $name : null), [], false);
                return is_array($value) ? $value : [];
            };

            $form = $find('form', $config['category'] === 'form' ? $config['resourceConfig'] : ($properties['formConfig'] ?? ''));
            $name = $this->resourceLoader->lastConfigName;
            $formFields = array_filter($form, function ($item): bool { return $item['form'] ?? true; });
            $parts = [];
            if($config['category'] === 'form' || ($isList && $properties['formExist'])) $parts['폼'] = $formFields;
            if($isList) {
                $parts['목록'] = $find('list', $config['resourceConfig']) ?: $this->getListConfigFromForm($form);
                $name = $name ?: $this->resourceLoader->lastConfigName;
                $filter = $find('filter', $properties['filterConfig'] ?? '');
                $parts['검색'] = $filter['filters'] ?? $filter;
            }
            // 상세 설정이 없으면 폼의 칸을 보인다 (setViewColumns)
            if(!$isList && $config['category'] === 'view') $parts['상세'] = $find('view', $config['resourceConfig']) ?: $formFields;
            elseif($isList && !empty($properties['viewConfig'])) $parts['상세'] = $find('view', $properties['viewConfig']) ?: $formFields;

            $set = &$sets[preg_replace('/^[a-z]+_(.+)_config$/', '$1', $name)];
            $set['screens'][] = "{$this->flag}/{$class}/{$method}";
            foreach ($parts as $place => $items) $set['parts'][$place][] = $items;
            unset($set);
        }
        foreach ($sets as &$set) {
            // 종류·필수·선택지는 폼에 적혀 있으므로 폼부터 읽는다
            $set['fields'] = [];
            foreach (['폼', '상세', '목록', '검색'] as $place) {
                foreach (array_merge([], ...($set['parts'][$place] ?? [])) as $item) $this->addField($set['fields'], $place, $item, $class);
            }
        }
        unset($set);
        $sets = array_filter($sets, function (array $set): bool { return count($set['fields']) > 0; });
        if(!count($sets)) throw new RuntimeException("폼도 목록도 없어 칸이 없다: {$this->flag}/{$class}");

        $lines = [];
        foreach ($sets as $name => $set) {
            if(count($sets) > 1) array_push($lines, ...(count($lines) ? [''] : []), ...['**'.self::cell((string)$name).'**: '.self::cell(implode(', ', $set['screens'])), '']);
            $rows = array_map(function (array $field): array {
                $field['places'] = implode('·', array_keys($field['places']));
                return array_values($field);
            }, array_values($set['fields']));
            array_push($lines, ...self::table(['칸', '이름', '종류', '필수', '규칙', '선택지', '기본값', '나오는 곳'], $rows));
        }
        return $lines;
    }

    /** 칸 하나를 표에 더한다. 이미 있으면 나오는 곳만 더한다 */
    private function addField(array &$fields, string $place, $item, string $class): void
    {
        if($place === '폼' && is_array($item)) $item += ['type' => $this->config->item('builder_form_base')['type']];
        if(!is_array($item) || !isset($item['field']) || ($item['type'] ?? '') === 'common') return;
        // 묶어 보내는 칸은 이름이 같아도 다른 줄의 값이다 (상품의 images.sort_order 와 variants.sort_order)
        $field = (empty($item['group_attributes']['envelope_name']) ? '' : ($item['group'] ?? '').'.').$item['field'];
        $isHidden = ($item['type'] ?? '') === 'hidden' || ($place === '상세' && ($item['subtype'] ?? '') === 'identifier');
        if($isHidden && $place !== '폼') return;

        if(!isset($fields[$field])) {
            $rules = array_filter(preg_split('/\|(?![^\[]*\])/', (string)($item['rules'] ?? '')), 'strlen');
            $required = in_array('required', $rules, true) ? ['○'] : [];
            $others = [];
            foreach ($rules as $rule) {
                preg_match('/^(\w+)(?:\[(.*)\])?$/s', $rule, $match);
                $rule = [$rule, $match[1] ?? '', $match[2] ?? ''];
                if($rule[1] === 'required_mod') $required = array_map(function (string $mode): string { return self::MODE_NAMES[$mode] ?? $mode; }, explode('|', $rule[2]));
                elseif(isset(self::LENGTH_NAMES[$rule[1]])) $others[] = $rule[2].self::LENGTH_NAMES[$rule[1]];
                elseif(!in_array($rule[0], ['required', 'trim'], true)) $others[] = $rule[0];
            }
            $fields[$field] = [
                'field' => $field,
                'label' => get_block_text(($item['label'] ?? '') ?: "lang:{$class}.{$item['field']}"),
                'type' => implode('/', array_diff(array_unique(array_filter([$item['type'] ?? '', $item['subtype'] ?? ''])), ['base'])),
                'required' => implode('·', $required),
                'rules' => implode(', ', $others),
                'options' => $this->describeOptions($item),
                'default' => self::describeValue($item['default'] ?? ''),
                'places' => [],
            ];
        }
        $fields[$field]['places'][$place.($isHidden ? '(숨김)' : '')] = true;
    }

    /** 선택지. 설정에 적힌 것은 값과 이름을, 실행할 때 정해지는 것은 어디서 오는지만 (읽는 차례는 MY_Controller::getOptions) */
    private function describeOptions(array $item): string
    {
        $attributes = $item['option_attributes'] ?? [];
        // 폼이 하는 대로(BuilderColumnsTrait) 적은 것이 있을 때만 기본값을 채운다
        if(count($attributes)) $attributes += $this->config->item('builder_form_base_option_attributes') ?: [];
        $type = $attributes['option_type'] ?? '';
        if($type === '' || in_array($type, ['none', 'blank'], true)) return '';
        $data = $attributes['option_data'] ?? [];
        $method = $data['method'] ?? '';

        if($type === 'static') $options = $data;
        elseif($type === 'field') $options = form_options_by_field($attributes['option_field'] ?? $item['field']);
        elseif(in_array($type, ['api', 'script'], true)) return '화면이 불러옴';
        elseif(isset($this->config->item('options')[$type])) $options = form_options_by_field($type);
        elseif($type === 'custom' && $method === 'get_lang_options') $options = get_lang_options(...$data['params']);
        elseif(in_array($type, ['model', 'db', 'code'], true)) {
            $where = self::describeWhere($type === 'model' ? $data['params']['where'] ?? [] : (array)($data['params'] ?? []));
            return 'DB '.($data['model'] ?? $data['table'] ?? 'Model_Sys_Code').($where === '' ? '' : " ({$where})");
        }
        else return "함수 {$method}";

        $list = [];
        foreach ($options as $value => $text) $list[] = is_scalar($text) && (string)$text !== (string)$value ? "{$value} {$text}" : (string)$value;
        return implode(', ', $list);
    }

    /* --------------------------------------------------------------- */
    /* 공개 데이터                                                       */
    /* --------------------------------------------------------------- */

    private function renderPublic(string $class): array
    {
        $section = $this->config->item($this->resourceLoader->entityConfigName('public', $class));
        if($section === null) throw new RuntimeException("공개 데이터(public)가 없는 리소스: web/{$class}");
        $errors = Public_reader::getSectionErrors($section);
        if(count($errors)) throw new RuntimeException("web/{$class} 의 public 이 틀려 닫혀 있다. resource_check web 으로 본다: ".implode(', ', array_keys($errors)));

        $access = '누구나';
        if(isset($section['access'])) {
            $values = [Public_reader::ACCESS_PUBLIC => self::ACCESS_NAMES['public'], Public_reader::ACCESS_MEMBER => self::ACCESS_NAMES['member']];
            $access = ($section['access']['model'] ?? $section['model'])." 의 {$section['access']['column']} 값대로: ".self::describePairs($values, ' ').', 그 밖은 닫힘';
        }
        $sorts = [];
        foreach ($section['sort'] ?? [] as $name => $sort) $sorts[] = is_array($sort) ? "{$name} (".self::describePairs($sort, ' ').')' : "{$name} {$sort}";
        $rows = [
            ['나가는 칸', implode(', ', $section['fields'])],
            ['읽는 사람', $access],
            ['조건', self::describeWhere($section['where'] ?? [])],
            ['딸린 공개 행이 있을 때만', $section['has']['resource'] ?? ''],
            ['딸린 파일', $section['files']['model'] ?? ''],
            ['검색하는 칸', implode(', ', $section['search'] ?? [])],
            ['정렬', implode(', ', $sorts)],
            ['한 쪽의 줄 수', (string)($section['limit'] ?? Public_reader::DEFAULT_LIMIT)],
        ];
        return self::table(['항목', '내용'], array_values(array_filter($rows, function (array $row): bool { return $row[1] !== ''; })));
    }

    /* --------------------------------------------------------------- */
    /* 글자                                                             */
    /* --------------------------------------------------------------- */

    private static function describeWhere(array $where): string
    {
        return self::describePairs($where, ' = ');
    }

    private static function describePairs(array $pairs, string $glue): string
    {
        $list = [];
        foreach ($pairs as $name => $value) $list[] = $name.$glue.self::describeValue($value);
        return implode(', ', $list);
    }

    private static function describeValue($value): string
    {
        if(is_string($value)) return get_block_text($value);
        return is_array($value) && is_list_type($value) && $value === array_filter($value, 'is_scalar') ? implode('/', $value) : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return string[] */
    private static function table(array $head, array $rows): array
    {
        $line = function (array $cells): string { return '| '.implode(' | ', array_map([self::class, 'cell'], $cells)).' |'; };
        return array_merge([$line($head), '|'.str_repeat('---|', count($head))], array_map($line, $rows));
    }

    /** 표 한 칸. 줄바꿈은 빈칸으로, HTML·표·Markdown 으로 읽히는 글자는 글자 그대로 보이게 */
    public static function cell(string $text): string
    {
        $text = trim(preg_replace('/[\x00-\x20\x7F]+/', ' ', $text));
        $text = strtr(htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8'), ['\\' => '\\\\', '|' => '\\|', '`' => '\\`', '*' => '\\*', '[' => '\\[', '~' => '\\~']);
        // 이름 가운데의 밑줄(board_id)은 강조가 되지 않는다
        return preg_replace_callback('/(?<![\p{L}\p{N}_])_+|_+(?![\p{L}\p{N}_])/u', function (array $match): string { return str_repeat('\\_', strlen($match[0])); }, $text);
    }
}
