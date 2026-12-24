<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Page_draft.php';
require_once __DIR__.'/Site_draft.php';

/**
 * 리소스 설정을 JSON 으로 내보내기 (빌더-214, docs/builder/resources.md 10장). module/cli resource_export 가 쓴다.
 * 파일에 **적힌 값**만 낸다. 실행해서 정해지는 값(상수·함수·.env)이 든 곳은 값 대신 위치를 알리고 멈춘다.
 * 통합형을 넣기(loadMergedResources) 전의 설정을 받는다.
 */
class Resource_exporter
{
    public const FORMAT = 1;

    /** 내보낸 뒤 알릴 것: 값이 적힌 파일과 줄, 내보내지 않은 설정 */
    public array $notes = [];
    /** 마지막으로 내보낸 화면들의 메서드 설정 (Resource_catalog::describeLinks) */
    public array $methods = [];

    private Resource_loader $loader;
    private Resource_converter $converter;
    private array $config;

    /** @param array $config 플랫폼 설정 전체 (config->config) */
    public function __construct(Resource_loader $loader, Resource_converter $converter, array $config)
    {
        $this->loader = $loader;
        $this->converter = $converter;
        $this->config = $config;
    }

    /** 리소스 전체: {format, platform, class, base_hash, resource}. resource 는 통합형 파일이 돌려주는 배열과 같은 모양이다 */
    public function exportResource(string $flag, string $class): array
    {
        $settings = $this->findSettings($flag, $class);
        $this->requireWritten($settings);

        $resource = [];
        foreach ($settings as $setting) {
            if($setting['path'][0] === 'methods' && isset($setting['path'][2])) $resource['methods'][$setting['path'][1]][$setting['path'][2]] = $setting['value'];
            elseif($setting['path'] === ['methods'] && is_array($setting['value'])) {
                // 다른 메서드의 설정이 분할형에도 있을 수 있다 (같은 설정이 둘이면 findSettings 가 멈춘다)
                foreach ($setting['value'] as $method => $kinds) $resource['methods'][$method] = is_array($kinds) ? $kinds + ($resource['methods'][$method] ?? []) : $kinds;
            }
            else $resource[$setting['path'][0]] = $setting['value'];
        }

        // 두 형식의 결과가 같도록 맨 위와 methods 의 순서만 정한다. 그 안은 파일에 적힌 순서다
        $sort = function (array $values, array $order) { return array_replace(array_intersect_key(array_flip($order), $values), $values); };
        $resource = $sort($resource, Resource_loader::MERGED_KEYS);
        if(is_array($resource['methods'] ?? null)) {
            $resource['methods'] = $sort($resource['methods'], array_keys($resource['route']['methods'] ?? []));
            foreach ($resource['methods'] as $method => $kinds) if(is_array($kinds)) $resource['methods'][$method] = $sort($kinds, Resource_loader::METHOD_KINDS);
        }

        $this->methods = $resource['route']['methods'] ?? [];
        return ['format' => self::FORMAT, 'platform' => $flag, 'class' => $this->loader->routeKey($class) ?: $class, 'base_hash' => Page_draft::hashValue($resource), 'resource' => $resource];
    }

    /** 화면 하나: {format, platform, class, method, base_hash, screen: {seo, sections, widgets}}. 파일에 없는 키는 빈 값 */
    public function exportScreen(string $flag, string $class, string $method): array
    {
        $route = array_values(array_filter($this->findSettings($flag, $class), function ($setting) { return $setting['path'] === ['route']; }))[0] ?? null;
        $config = $route['value']['methods'][$method] ?? null;
        if(!is_array($config)) throw new RuntimeException("no such screen: {$flag}/{$class}/{$method} (not in the methods of its route)");

        $screen = $parts = [];
        foreach (Page_draft::KEYS as $key) {
            $screen[$key] = $config[$key] ?? [];
            if(!is_array($screen[$key])) throw new RuntimeException("{$key} must be an array");
            if(!isset($config[$key])) continue;
            $range = $route['range'] === null ? null : $this->converter->findValue($route['code'], $route['range'], ['methods', $method, $key]);
            $parts[] = ['path' => array_merge($route['path'], ['methods', $method, $key]), 'value' => $config[$key], 'range' => $range] + $route;
        }
        $this->requireWritten($parts);

        $this->methods = [$method => $config];
        return ['format' => self::FORMAT, 'platform' => $flag, 'class' => $this->loader->routeKey($class) ?: $class, 'method' => $method, 'base_hash' => Page_draft::hash($config), 'screen' => $screen];
    }

    /**
     * 사이트 공통 모양: {format, platform, base_hash, site: {theme, nav}}. 값으로 적히지 않은 설정은 빼고 까닭을 알린다. 둘 다 그러면 예외.
     * base_hash 는 내보내는 설정 전체의 해시다. 초안의 base_hash 와 같다
     */
    public function exportSite(string $flag): array
    {
        $parts = $this->findSite($flag);
        $site = Site_draft::fromParts($parts);
        if(!count($site)) throw new RuntimeException("cannot export values that are not written in the file\n  ".implode("\n  ", array_merge(...array_column($parts, 'problems'))));
        foreach ($parts as $key => $part) {
            if(isset($site[$key])) $this->notes[] = "source: {$key} - ".$this->relative($part['file']).':'.$this->converter->valueLine($part['code'], $part['range']);
            foreach ($part['problems'] as $problem) $this->notes[] = "not exported: {$problem}";
        }
        return ['format' => self::FORMAT, 'platform' => $flag, 'base_hash' => Page_draft::hashValue($site), 'site' => $site];
    }

    /**
     * 메뉴: {format, platform, config, menu}. menu 는 파일에 적힌 값 그대로다. 사용자 페이지는 링크 목록(web_nav_config), 나머지는 메뉴 트리({플랫폼}_nav_menu)다.
     * 트리에는 tree 가 더 있다: 통합형의 nav 를 넣은, 화면이 읽는 트리
     */
    public function exportMenu(string $flag): array
    {
        $isSite = $flag === Site_draft::PLACE['platform'];
        $name = $isSite ? "{$flag}_nav_config" : "{$flag}_nav_menu";
        $menu = $this->config[$name] ?? null;
        $setting = is_array($menu) ? $this->findSplitSetting($flag, [$name], [$name], $menu) : null;
        if($setting === null) throw new RuntimeException("no menu in this platform: {$name}");
        $doc = ['format' => self::FORMAT, 'platform' => $flag, 'config' => $name, 'menu' => $menu];
        $settings = [$setting];
        if(!$isSite) {
            $doc['tree'] = $menu;
            foreach (glob(APPPATH."config/extra/{$flag}/resources/[!.]*.php") ?: [] as $file) {
                $class = basename($file, '.php');
                if(!isset($this->loader->readMergedFile($file)['nav'])) continue;
                foreach ($this->findSettings($flag, $class) as $nav) {
                    if($nav['path'] !== ['nav']) continue;
                    $doc['tree'] = $this->loader->injectNavItem($doc['tree'], $class, $nav['value']);
                    $settings[] = ['path' => [$class, 'nav']] + $nav;
                }
            }
        }
        // 리소스의 다른 설정에 대한 알림은 메뉴와 상관없다
        $this->notes = [];
        $this->requireWritten($settings);
        return $doc;
    }

    /** 사이트 공통 모양의 설정(Site_draft::KEYS)과 적힌 자리. problems 가 있으면 값으로 적힌 것이 아니라 고칠 수 없다 */
    public function findSite(string $flag): array
    {
        $parts = [];
        foreach (Site_draft::KEYS as $key) {
            $name = "{$flag}_{$key}_config";
            $value = $this->config[$name] ?? null;
            $part = ['path' => [$name], 'value' => $value, 'file' => APPPATH."config/extra/{$flag}/{$name}.php", 'code' => '', 'range' => null];
            if($value !== null) $part = $this->findSplitSetting($flag, [$name], [$name], $value) ?? $part;
            $part['problems'] = $this->findProblems($part);
            if(!count($part['problems']) && !is_array($value)) $part['problems'][] = $this->relative($part['file']).": {$name} is not an array";
            $parts[$key] = $part;
        }
        return $parts;
    }

    /** 다시 읽어 같은 값인지 본 JSON. 옮길 수 없는 값(UTF-8 이 아닌 글자, 무한대)이면 예외 */
    public function toJson(array $doc): string
    {
        $output = $doc;
        if(isset($output['screen'])) $output['screen'] = Page_draft::keepObjects($output['screen']);
        if(isset($output['site'])) $output['site'] = Site_draft::keepObjects($output['site']);
        if(($output['config'] ?? '') === 'web_nav_config') $output['menu'] = Site_draft::keepObjects(['nav' => $output['menu']])['nav'];
        $json = json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
        if(json_decode($json, true) !== $doc) throw new RuntimeException('the value changes when it is written as JSON');
        return $json;
    }

    /**
     * 리소스의 설정과 그 값이 적힌 자리. 통합형은 파일의 맨 위 키마다, 분할형은 설정 키마다 하나.
     * range 는 code 안의 값의 토큰 범위(Resource_converter). 찾지 못하면 null
     * @return array [['path' => ['methods', 'add', 'form'], 'value' => , 'file' => , 'code' => , 'range' => ], …]
     */
    public function findSettings(string $flag, string $class): array
    {
        $settings = [];

        $file = APPPATH."config/extra/{$flag}/resources/{$class}.php";
        $merged = is_file($file) ? $this->loader->readMergedFile($file) : null;
        [$data, $configKeys] = $this->loader->splitResource($class, array_keys($merged['route']['methods'] ?? []));
        if(isset($data['route'])) $settings[] = $this->findSplitSetting($flag, ['route'], ['route_config', $this->loader->routeKey($class)], $data['route']);
        foreach ($configKeys as $key => $path) $settings[] = $this->findSplitSetting($flag, $path, [$key], $this->config[$key]);
        $settings = array_values(array_filter($settings));

        if($merged !== null) {
            $conflicts = $this->loader->findSplitConflicts($class, $merged);
            if(count($conflicts)) throw new RuntimeException("{$class} is defined in both its merged file and split config: ".implode(', ', $conflicts));
            $code = file_get_contents($file);
            $return = $this->converter->findReturnValue($code);
            foreach ($merged as $name => $value) {
                $range = $return === null ? null : $this->converter->findValue($code, $return, [$name]);
                $settings[] = ['path' => [$name], 'value' => $value, 'file' => $file, 'code' => $code, 'range' => $range];
            }
        }

        if(!count($settings)) throw new RuntimeException("no such resource: {$flag}/{$class}");
        $this->noteUnknownMethods($class, $merged['route'] ?? $data['route'] ?? [], array_keys($configKeys));
        return $settings;
    }

    /** 분할형 설정 하나가 적힌 자리. 플랫폼의 파일에 이름이 없으면 빌더 기본값(builder/)이고 이 리소스에 적힌 값이 아니므로 null */
    private function findSplitSetting(string $flag, array $path, array $keys, $value): ?array
    {
        $found = $this->findStatements($flag, $keys);
        if(!count($found) && !$this->isMentioned($flag, end($keys))) {
            $this->notes[] = "not exported: {$keys[0]} (builder default, not written in config/extra/{$flag}/)";
            return null;
        }
        // 두 곳에 적혔거나 조건이 붙었으면 어느 값을 고쳐야 하는지 정할 수 없다
        $place = count($found) === 1 && !$found[0]['isConditional'] ? $found[0] : ['range' => null] + ($found[0] ?? ['file' => APPPATH."config/extra/{$flag}/", 'code' => '']);
        return ['path' => $path, 'value' => $value, 'file' => $place['file'], 'code' => $place['code'], 'range' => $place['range']];
    }

    /** 설정 이름이 플랫폼의 파일에 나오는지. 나오는데 findStatements 가 못 찾으면 읽을 수 없는 모양으로 적힌 것이다 */
    private function isMentioned(string $flag, string $name): bool
    {
        foreach (glob(APPPATH."config/extra/{$flag}/[!.]*_config.php") ?: [] as $file) {
            if(strpos(file_get_contents($file), $name) !== false) return true;
        }
        return false;
    }

    private function findStatements(string $flag, array $keys): array
    {
        $found = [];
        foreach (glob(APPPATH."config/extra/{$flag}/[!.]*_config.php") ?: [] as $file) {
            $code = file_get_contents($file);
            foreach ($this->converter->findConfigStatements($code) as $statement) {
                if(array_slice($keys, 0, count($statement['keys'])) !== $statement['keys']) continue;
                $range = $this->converter->findValue($code, $statement, array_slice($keys, count($statement['keys'])));
                if($range !== null) $found[] = ['file' => $file, 'code' => $code, 'range' => $range, 'isConditional' => $statement['isConditional']];
            }
        }
        return $found;
    }

    /** 모든 값이 파일에 글자·숫자·배열로 적혀 있는지. 아니면 값은 빼고 위치만 적은 예외 */
    private function requireWritten(array $settings): void
    {
        $problems = [];
        foreach ($settings as $setting) {
            $found = $this->findProblems($setting);
            $problems = array_merge($problems, $found);
            if(!count($found)) $this->notes[] = 'source: '.implode('.', $setting['path']).' - '.$this->relative($setting['file']).':'.$this->converter->valueLine($setting['code'], $setting['range']);
        }
        if(count($problems)) throw new RuntimeException("cannot export values that are not written in the file\n  ".implode("\n  ", $problems));
    }

    /** 설정 하나가 파일에 값으로 적혀 있지 않은 까닭과 위치. 값으로 적혀 있으면 [] */
    private function findProblems(array $setting): array
    {
        $name = implode('.', $setting['path']);
        $file = $this->relative($setting['file']);
        if($setting['range'] === null) return ["{$file}: {$name} is not written once as a plain array"];

        $computed = $this->converter->findComputed($setting['code'], $setting['range']);
        $lines = $problems = [];
        // 한 줄에 하나만 (getenv( 는 토큰이 둘이다)
        foreach (array_reverse($computed) as $token) $lines[$token['line']] = $token['text'];
        foreach (array_reverse($lines, true) as $line => $text) $problems[] = "{$file}:{$line}: {$name} has a computed value: {$text}";
        if(count($computed)) return $problems;

        if($this->converter->readLiteral($setting['code'], $setting['range']) === $setting['value']) return [];
        return ["{$file}:{$this->converter->valueLine($setting['code'], $setting['range'])}: {$name} is changed by other code after this line"];
    }

    /** route 에 없는 메서드의 분할형 설정은 이름만으로 주인을 알 수 없어 내보내지 않는다. 조용히 빠지지 않게 알린다 */
    private function noteUnknownMethods(string $class, array $route, array $exported): void
    {
        $name = builder_config_name($class);
        $others = array_diff(array_map('builder_config_name', array_map('strval', array_keys($this->config['route_config'] ?? []))), [$name]);
        foreach (array_keys($this->config) as $key) {
            if(in_array($key, $exported, true) || !preg_match('/^(?:'.implode('|', Resource_loader::METHOD_KINDS).")_({$name}_.+)_config$/D", (string)$key, $match)) continue;
            foreach ($others as $other) if(strpos($match[1].'_', $other.'_') === 0) continue 2;
            $this->notes[] = "not exported: {$key} (no such method in the route)";
        }
    }

    private function relative(string $file): string
    {
        return str_replace(APPPATH, 'application/', $file);
    }
}
