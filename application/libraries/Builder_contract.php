<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Resource_checker.php';
require_once __DIR__.'/Page_draft.php';

/**
 * 다른 언어 구현이 읽는 계약: 컴포넌트 정의·schema·이름 목록 (빌더-271, docs/builder/v7-docs-and-languages.md 3장). module/cli contract_export 가 쓴다.
 * PHP 파일과 상수가 원본이고 여기에 옮겨 적지 않는다. 읽는 것은 정의 파일, 상수, custom_callables.php, regexp_config.php 뿐이라
 * 환경(.env)·DB·시각과 관계없이 같은 커밋이면 같은 값이다.
 */
class Builder_contract
{
    /** schema 의 키나 그 뜻이 바뀌면 올린다. 블록·prop·이름을 더하는 것은 올리지 않는다 (문서 3-3) */
    public const VERSION = 1;

    /** 허용 목록(Resource_checker::CALLABLES)의 이름 => 계약의 이름 */
    public const CALLABLE_NAMES = [
        'rules' => 'rules', 'functions' => 'option_functions', 'model_methods' => 'model_methods', 'controller_methods' => 'controller_methods',
        'tables' => 'option_tables', 'models' => 'option_models', 'web_models' => 'web_option_models', 'public_models' => 'public_models',
        'rule_columns' => 'rule_columns', 'read_apis' => 'read_apis', 'onclick_kinds' => 'onclick_kinds', 'onchange_functions' => 'onchange_functions',
        'screen_functions' => 'screen_functions',
    ];

    /** @return array {contract, hash, schemas, components: {builder, 플랫폼…}, names, project}. hash 는 나머지 전부를 Page_draft::hashValue 규칙으로 */
    public static function export(): array
    {
        $extra = APPPATH.'config/extra/';
        $platforms = array_values(array_filter(array_map('basename', glob($extra.'*', GLOB_ONLYDIR) ?: []), function (string $name) use ($extra): bool {
            return $name !== 'builder' && is_file("{$extra}{$name}/{$name}_route_config.php");
        }));

        $components = ['builder' => Resource_checker::readComponents(Resource_checker::componentDirs())];
        foreach ($platforms as $platform) {
            $own = Resource_checker::readComponents(["{$extra}{$platform}/components/"]);
            if(count($own)) $components[$platform] = $own;
        }

        $config = [];
        include $extra.'regexp_config.php';
        $file = $extra.'custom_callables.php';
        $doc = [
            'contract' => self::VERSION,
            'schemas' => Resource_checker::readDefinitionFiles([$extra.'builder/schemas/']),
            'components' => $components,
            'names' => [
                'platforms' => $platforms,
                'access_platforms' => Resource_checker::ACCESS_PLATFORMS,
                'entity_schemas' => Resource_checker::ENTITY_SCHEMAS,
                'tokens' => THEME_TOKENS,
                'sections' => SECTION_OPTIONS,
                'breakpoints' => array_keys(WIDGET_BREAKPOINTS),
                'block_kinds' => BLOCK_KINDS,
                'site_blocks' => SITE_BLOCKS,
                'data_fields' => WIDGET_DATA_FIELDS,
                'denied_data_fields' => WIDGET_DATA_DENIED_FIELDS,
                'regexp' => $config['regexp'],
            ] + self::callables(Resource_checker::CALLABLES),
            // 이 프로젝트가 더한 이름. 검사기는 names 와 합쳐서 본다. 빼면 그 프로젝트의 맞는 설정을 다른 언어의 검사기가 거부한다
            'project' => self::callables(is_file($file) ? include $file : []),
        ];
        return ['contract' => $doc['contract'], 'hash' => Page_draft::hashValue($doc)] + $doc;
    }

    /** 다시 읽어 같은 값인지 본 JSON. 정의에 JSON 으로 옮길 수 없는 값이 있으면 예외 */
    public static function toJson(array $doc): string
    {
        $json = json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
        if(json_decode($json, true) !== $doc) throw new RuntimeException('a definition changes when it is written as JSON');
        return $json;
    }

    private static function callables(array $lists): array
    {
        $names = [];
        foreach (self::CALLABLE_NAMES as $kind => $name) $names[$name] = array_values($lists[$kind] ?? []);
        return $names;
    }
}
