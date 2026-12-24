<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Page_draft.php';
require_once __DIR__.'/Resource_converter.php';
require_once __DIR__.'/Resource_exporter.php';
require_once APPPATH.'helpers/builder/builder_theme_helper.php';
require_once APPPATH.'helpers/builder/builder_site_helper.php';

/**
 * 사이트 공통 모양의 초안 {theme, nav} (빌더-232, docs/builder/v6-visual-builder.md 9장 V7b): 스타일 토큰(web_theme_config)과 위 메뉴·바닥글(web_nav_config).
 * 화면 초안(Page_draft)과 같은 규칙이다 — 믿지 않는 자료라 refuse → clean → check 를 지난 것만 저장하고, 그릴 때 다시 본다.
 * 값으로 적힌 설정만 초안이 된다. 계산하는 설정(상수·함수·.env)은 보기만 한다(readParts 의 problems).
 */
class Site_draft
{
    /** 초안의 키 => 플랫폼 설정 web_{키}_config */
    public const KEYS = ['theme', 'nav'];
    /** 명령과 주소에서 부르는 이름. route 의 class 와 화면 초안 API 의 이름은 영문자로 시작하므로 화면과 겹치지 않는다 */
    public const NAME = '_site';
    /** tbl_page_draft 의 자리 */
    public const PLACE = ['platform' => 'web', 'class' => self::NAME, 'method' => self::NAME];
    /** 메뉴와 바닥글 각각의 링크 수 */
    public const MAX_LINKS = 100;

    /** 설정마다 {value, file, code, range, problems}. problems 가 비어야 초안이 된다 (Resource_exporter::findSite) */
    public static function readParts(Resource_loader $loader, array $config): array
    {
        return (new Resource_exporter($loader, new Resource_converter(), $config))->findSite('web');
    }

    /** 초안이 되는 설정의 파일 값 */
    public static function fromParts(array $parts): array
    {
        return array_map(function (array $part): array { return $part['value']; }, array_filter($parts, function (array $part): bool { return !count($part['problems']); }));
    }

    /**
     * 내용을 보기 전에 거절할 것: 모르는 키, 고칠 수 없는 설정, 빠진 키, 너무 많은 링크. [['path' => , 'message' => ], …]
     * 파일에 있는 토큰·칸이 빠진 초안은 적용할 때 그 값을 지우게 되므로 받지 않는다
     * @param array $file 고칠 수 있는 설정의 파일 값 (fromParts)
     * @param bool $isPartial 설정 가운데 일부만 와도 되는지 (resource_apply)
     */
    public static function refuse(array $site, array $file, bool $isPartial = false): array
    {
        $errors = [];
        foreach (array_map('strval', array_keys($site)) as $key) {
            if(!in_array($key, self::KEYS, true)) $errors[] = ['path' => $key, 'message' => 'a site draft holds only '.implode(', ', self::KEYS)];
            elseif(!isset($file[$key])) $errors[] = ['path' => $key, 'message' => "web_{$key}_config is not written as plain values in its file - it can be changed only there"];
            elseif(!is_array($site[$key])) $errors[] = ['path' => $key, 'message' => 'must be an object'];
        }
        if(!count($site)) $errors[] = ['path' => '', 'message' => 'nothing to change'];
        if(count($errors)) return $errors;

        foreach ($file as $key => $groups) {
            if(!isset($site[$key])) {
                if(!$isPartial) $errors[] = ['path' => $key, 'message' => 'required key is missing'];
                continue;
            }
            foreach ($groups as $group => $values) {
                if(!is_array($site[$key][$group] ?? null)) {
                    $errors[] = ['path' => "{$key}.{$group}", 'message' => 'required key is missing or not an object'];
                    continue;
                }
                foreach (array_diff_key(is_array($values) ? $values : [], $site[$key][$group]) as $name => $value) $errors[] = ['path' => "{$key}.{$group}.{$name}", 'message' => 'required key is missing'];
            }
        }
        foreach (array_keys(SITE_BLOCKS) as $block) {
            $links = $site['nav'][$block]['links'] ?? [];
            if(is_array($links) && count($links) > self::MAX_LINKS) $errors[] = ['path' => "nav.{$block}.links", 'message' => 'no more than '.self::MAX_LINKS];
        }
        return $errors;
    }

    /** 바닥글 HTML 을 정화한다. 그릴 때도 다시 정화한다 */
    public static function clean(array $site): array
    {
        foreach (array_keys(SITE_BLOCKS) as $block) {
            if(is_string($site['nav'][$block]['html'] ?? null)) $site['nav'][$block]['html'] = sanitize_rich_html($site['nav'][$block]['html']);
        }
        return $site;
    }

    /**
     * 방문자 화면·resource_check 와 같은 검사기로 본다. 토큰 값은 CSS 에 그대로 나가므로 형식이 맞는 것만 지난다.
     * @param array $file 고칠 수 있는 설정의 파일 값
     * @param array $config 플랫폼 설정 전체 (config->config)
     * @return array [['level' => error|warning, 'path' => 'nav.menu.links[0].url', 'message' => ], …]
     */
    public static function check(array $site, array $file, array $config): array
    {
        $names = [];
        foreach ($site as $key => $value) {
            $config["web_{$key}_config"] = $value;
            $names["web_{$key}_config"] = $key;
        }
        $issues = [];
        foreach ((new Resource_checker(null, null, 'web'))->checkResource($config, 'web', '', []) as $issue) {
            if(isset($names[$issue['config']])) $issues[] = ['level' => $issue['level'], 'path' => rtrim("{$names[$issue['config']]}.{$issue['path']}", '.'), 'message' => $issue['message']];
        }
        return array_merge($issues, isset($site['nav']) ? self::checkAccess($site['nav'], $file['nav'] ?? []) : []);
    }

    /**
     * 링크를 누구에게 보일지(access)는 파일에서만 바꾼다. 있던 값을 지닌 채 옮기거나 복제하거나 지우는 것은 된다.
     * 그 목록에 없던 값이거나, 글자와 주소가 파일의 링크와 같은데 값이 다르면 error
     */
    private static function checkAccess(array $nav, array $written): array
    {
        $read = function ($link): array {
            if(!is_array($link)) return ['', ''];
            return [json_encode([$link['text'] ?? '', $link['url'] ?? '']), array_key_exists('access', $link) ? json_encode($link['access']) : ''];
        };
        $issues = [];
        foreach (array_keys(SITE_BLOCKS) as $block) {
            $known = $own = [];
            foreach (is_array($written[$block]['links'] ?? null) ? $written[$block]['links'] : [] as $link) {
                [$name, $access] = $read($link);
                $known[$access] = $own[$name][$access] = true;
            }
            foreach (is_array($nav[$block]['links'] ?? null) ? array_values($nav[$block]['links']) : [] as $index => $link) {
                [$name, $access] = $read($link);
                if(isset($own[$name]) ? isset($own[$name][$access]) : ($access === '' || isset($known[$access]))) continue;
                $issues[] = ['level' => 'error', 'path' => "nav.{$block}.links[{$index}]", 'message' => 'access (who sees the link) can be changed only in the config file'];
            }
        }
        return $issues;
    }

    /** 저장할 JSON: 초안과, 메뉴·바닥글 블록의 정의 버전 */
    public static function encode(array $site): string
    {
        $versions = [];
        $definitions = Resource_checker::readDefinitionFiles(Resource_checker::componentDirs('web'));
        foreach (SITE_BLOCKS as $name) $versions[$name] = $definitions[$name]['version'] ?? 1;
        return Page_draft::toJson(self::keepObjects($site) + ['versions' => $versions]);
    }

    /**
     * encode 한 JSON → 초안. 읽을 수 없으면 null.
     * 저장한 뒤에 계산하는 설정으로 바뀐 것은 버리고, 값으로 바뀐 것은 파일 값을 넣는다
     */
    public static function decode(string $doc, array $file): ?array
    {
        $data = json_decode($doc, true);
        if(!is_array($data)) return null;
        $site = [];
        foreach ($file as $key => $value) $site[$key] = is_array($data[$key] ?? null) ? $data[$key] : $value;
        return $site;
    }

    /** 빈 묶음이 JSON 에서 [] 가 되지 않게 한다 */
    public static function keepObjects(array $site): array
    {
        foreach ($site as $key => $groups) {
            foreach (is_array($groups) ? $groups : [] as $group => $values) if($values === []) $site[$key][$group] = new stdClass();
            $site[$key] = (object)$site[$key];
        }
        return $site;
    }
}
