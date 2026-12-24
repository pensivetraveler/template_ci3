<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'traits/BuilderCommonTrait.php';
require_once __DIR__.'/Resource_exporter.php';

/**
 * 화면이 쓰는 설정의 이름 (빌더-272, docs/builder/resources.md 10장). module/cli resource_export 의 _list 와 "linked" 알림이 쓴다.
 * 설정에 적힌 것만 본다. 컨트롤러가 코드에서 바로 읽는 설정(web 의 로그인·가입 폼 등)은 알 수 없다.
 */
class Resource_catalog
{
    use BuilderCommonTrait;

    /** 블록의 settings.config 가 가리키는 종류. 나머지 블록은 목록의 것을 쓴다 */
    private const BLOCK_KINDS = ['block.form' => 'form', 'block.tabs' => 'form', 'block.view' => 'view', 'block.filter' => 'filter'];
    private const NAME_KEYS = ['formConfig' => 'form', 'filterConfig' => 'filter', 'viewConfig' => 'view', 'tabsConfig' => 'tabs'];

    /** trait 가 화면 컨트롤러의 것으로 읽는 값 */
    protected CI_Config $config;
    private Resource_loader $loader;

    public function __construct(Resource_loader $loader, CI_Config $config)
    {
        $this->loader = $loader;
        $this->config = $config;
    }

    /** 플랫폼의 리소스·화면·설정 이름: {format, platform, resources: [{class, source, configs, screens}, …]}. 통합형을 넣은 뒤에 부른다 */
    public function exportList(string $flag): array
    {
        $resources = [];
        // route 없이 공개 데이터만 있는 통합형도 리소스다
        $classes = array_merge(array_keys($this->config->item('route_config') ?: []), array_keys($this->loader->mergedResources));
        foreach (array_unique(array_map('strval', $classes)) as $class) {
            [$data, $configKeys] = $this->loader->splitResource($class);
            $screens = [];
            foreach ($data['route']['methods'] ?? [] as $method => $config) $screens[] = $this->describeScreen($class, (string)$method, $config);
            $resources[] = ['class' => $class, 'source' => $this->loader->resourceSource($class), 'configs' => array_keys($configKeys), 'screens' => $screens];
        }
        return ['format' => Resource_exporter::FORMAT, 'platform' => $flag, 'resources' => $resources];
    }

    /** configs 는 화면이 찾는 차례대로 찾은 설정, resources 는 블록이 가리키는 리소스(그 설정은 그 리소스의 것이다) */
    private function describeScreen(string $class, string $method, array $config): array
    {
        $config = $this->fillMethodConfigProperties($config);
        $configs = [];
        foreach ($this->findNames($config) as [$kind, $name]) {
            $names = $this->loader->entityConfigNames($kind, $class, $method, $name);
            // 블록은 이름을 적은 것만 본다. 나머지는 resources 의 화면을 따른다
            $this->loader->entityConfig(empty($config['widgets']) ? $names : $names[0]);
            $configs[] = $this->loader->lastConfigName;
        }
        return [
            'method' => $method, 'category' => $config['category'],
            'configs' => array_values(array_unique(array_filter($configs))), 'resources' => $this->findBlockResources($config),
        ];
    }

    /**
     * 내보내는 화면이 다른 이름으로 가리키는 설정과 리소스. 내보낸 JSON 에는 이름만 있고 값은 없다
     * @return string[] 알릴 줄
     */
    public function describeLinks(string $class, array $methods): array
    {
        $links = [];
        foreach ($methods as $method => $config) {
            if(!is_array($config)) continue;
            $config = $this->fillMethodConfigProperties($config);
            foreach ($this->findNames($config) as [$kind, $name]) {
                if($name === '') continue;
                $links[$name]['screens'][$method] = $method;
                $key = "{$kind}_{$name}_config";
                if($this->config->item($key) !== null) $links[$name]['configs'][$key] = $key;
            }
            foreach ($this->findBlockResources($config) as $name) $links[$name]['screens'][$method] = $method;
        }
        $lines = [];
        foreach ($links as $name => $link) {
            if(builder_config_name((string)$name) === builder_config_name($class)) continue;
            $lines[] = "linked: {$name}".(isset($link['configs']) ? ' ('.implode(', ', $link['configs']).')' : '').' - used by '.implode(', ', $link['screens']).', not in this JSON';
        }
        return $lines;
    }

    /** 화면(메서드 설정에 기본값을 채운 것)이 찾는 [종류, 먼저 찾는 이름(적지 않았으면 '')]. 찾는 규칙은 BuilderWeb{List,Form,Excel}Trait 와 같다 */
    private function findNames(array $config): array
    {
        $names = [];
        $add = function (string $kind, $name) use (&$names): void { $names[] = [$kind, is_string($name) ? $name : '']; };

        if(!empty($config['widgets'])) {
            foreach ($config['widgets'] as $widget) {
                $settings = $widget['settings'] ?? [];
                if(!empty($settings['config'])) $add(self::BLOCK_KINDS[$widget['component'] ?? ''] ?? 'list', $settings['config']);
                foreach (self::NAME_KEYS as $key => $kind) if(is_string($settings[$key] ?? null)) $add($kind, $settings[$key]);
            }
            return array_values(array_filter($names, function (array $name): bool { return $name[1] !== ''; }));
        }

        $properties = $config['properties'] ?? [];
        switch ($config['category']) {
            case 'list' :
                $add('list', $config['resourceConfig']);
                $add('form', $properties['formConfig'] ?? '');
                $add('filter', $properties['filterConfig'] ?? '');
                if(!empty($properties['viewConfig'])) $add('view', $properties['viewConfig']);
                break;
            case 'form' : $add('form', $config['resourceConfig']); break;
            case 'view' :
            case 'excel' :
                $add($config['category'], $config['resourceConfig']);
                $add('form', $properties['formConfig'] ?? '');
                break;
        }
        if(($config['type'] ?? '') === 'tabs') $add('tabs', ($properties['tabsConfig'] ?? '') ?: $config['resourceConfig']);
        return $names;
    }

    /** 블록의 settings 에 적힌 리소스: resource, 모달 버튼은 source({클래스}/{메서드}) */
    private function findBlockResources(array $config): array
    {
        $resources = [];
        foreach ($config['widgets'] ?? [] as $widget) {
            $settings = $widget['settings'] ?? [];
            $resources[] = ($settings['resource'] ?? '') ?: explode('/', $settings['source'] ?? '')[0];
        }
        return array_values(array_unique(array_filter($resources)));
    }
}
