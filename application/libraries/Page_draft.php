<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Resource_loader.php';
require_once __DIR__.'/Resource_checker.php';
require_once __DIR__.'/Page_image.php';

/**
 * 시각 빌더의 화면 초안 {seo, sections, widgets} (빌더-213, docs/builder/v6-visual-builder.md 3-3·3-4·3-5).
 * 초안은 믿지 않는 자료다: refuse → clean → check 를 지난 것만 저장한다. DB 와 권한은 여기서 보지 않는다(Model_Page_Draft, canEditPage).
 */
class Page_draft
{
    /** 초안이 바꿀 수 있는 화면 설정의 키. access·category·public·route 는 언제나 파일 값이다 */
    public const KEYS = ['seo', 'sections', 'widgets'];
    /** 요청 본문과 저장하는 JSON 의 한도(바이트) */
    public const MAX_BYTES = 262144;
    /** 블록 수의 한도. 구역도 같은 수까지 */
    public const MAX_ITEMS = 100;

    /** 메서드 설정에서 초안이 되는 부분. 없는 키는 [] 이고, id 없는 블록은 화면과 같은 위치 id 를 갖는다 */
    public static function fromMethod(array $method): array
    {
        $screen = [];
        foreach (self::KEYS as $key) $screen[$key] = is_array($method[$key] ?? null) ? $method[$key] : [];
        $screen['sections'] = array_values($screen['sections']);
        $screen['widgets'] = Resource_loader::fillWidgetIds(array_values($screen['widgets']));
        return $screen;
    }

    /**
     * 화면 설정 값의 해시(base_hash). 파일에서 읽은 값이면 로더가 정리하기 전이든 뒤든 같다.
     * 규칙(다른 언어 구현도 같게): fromMethod 의 세 키 → 객체의 키를 바이트 순서로 정렬(목록의 순서는 그대로) → 공백 없는 JSON(유니코드·/ 를 바꾸지 않음) → SHA-256
     */
    public static function hash(array $method): string
    {
        return self::hashValue(self::fromMethod($method));
    }

    /** 같은 규칙(정렬 → JSON → SHA-256)의 값 전체 해시. 리소스 전체를 내보낼 때 쓴다 */
    public static function hashValue(array $value): string
    {
        return hash('sha256', self::toJson(self::sortKeys($value)));
    }

    /**
     * 초안과 파일의 값이 같은지(적용한 초안). page_apply 가 복사한 이미지는 초안과 파일의 주소가 달라도 같은 것이다
     * @param object $storage libraries/Storage.php
     */
    public static function isApplied($storage, array $draft, array $file): bool
    {
        $read = function (array $value) use ($storage): string { return Page_image::toPageAddresses($storage, self::toJson(self::sortKeys($value))); };
        return $read($draft) === $read($file);
    }

    private static function sortKeys(array $value): array
    {
        if(array_keys($value) !== array_keys(array_keys($value))) ksort($value, SORT_STRING);
        foreach ($value as $key => $item) if(is_array($item)) $value[$key] = self::sortKeys($item);
        return $value;
    }

    public static function toJson($value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR);
    }

    /**
     * 내용을 보기 전에 거절할 것: 모르는 키, 빠진 키, 배열이 아닌 값, 너무 많은 블록. [['path' => , 'message' => ], …]
     * 모르는 키를 조용히 버리지 않는다. access 를 보낸 쪽이 저장된 줄 알게 되기 때문이다
     */
    public static function refuse(array $screen): array
    {
        $errors = [];
        foreach (array_diff(array_map('strval', array_keys($screen)), self::KEYS) as $key) $errors[] = ['path' => $key, 'message' => 'a draft holds only '.implode(', ', self::KEYS)];
        foreach (self::KEYS as $key) {
            if(!array_key_exists($key, $screen)) $errors[] = ['path' => $key, 'message' => 'required key is missing'];
            elseif(!is_array($screen[$key])) $errors[] = ['path' => $key, 'message' => $key === 'seo' ? 'must be an object' : 'must be a list'];
            elseif($key !== 'seo' && count($screen[$key]) > self::MAX_ITEMS) $errors[] = ['path' => $key, 'message' => 'no more than '.self::MAX_ITEMS];
        }
        return $errors;
    }

    /** id 가 없거나 빈 블록에 id 를 주고 block.text 의 HTML 을 정화한다. 그릴 때도 다시 정화한다 */
    public static function clean(array $screen): array
    {
        $screen = array_merge(array_flip(self::KEYS), $screen);
        $used = array_column(array_filter($screen['widgets'], 'is_array'), 'id');
        foreach ($screen['widgets'] as $index => $widget) {
            if(!is_array($widget)) continue;
            if(($widget['id'] ?? '') === '') {
                do $id = self::newWidgetId(); while(in_array($id, $used, true));
                $used[] = $id;
                $widget = ['id' => $id] + $widget;
            }
            if(($widget['component'] ?? '') === 'block.text' && is_array($widget['settings'] ?? null) && is_string($widget['settings']['html'] ?? null)) {
                $widget['settings']['html'] = sanitize_rich_html($widget['settings']['html']);
            }
            $screen['widgets'][$index] = $widget;
        }
        return $screen;
    }

    /** 영소문자·숫자 7자. 숫자로만 된 id 는 PHP 배열의 키에서 정수가 되므로 영문자로 시작한다 */
    private static function newWidgetId(): string
    {
        $chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
        $id = $chars[random_int(0, 25)];
        while(strlen($id) < 7) $id .= $chars[random_int(0, 35)];
        return $id;
    }

    /**
     * 초안을 그 화면의 설정에 끼운 배열을 검사기로 본다. 초안 안의 문제만 돌려준다 — 화면의 다른 키나 다른 설정의 문제는 초안으로 고칠 수 없다.
     * @param array $config 플랫폼 설정 전체 (config->config)
     * @return array [['level' => error|warning, 'path' => 'widgets[0].settings.url', 'message' => ], …]
     */
    public static function check(array $screen, array $config, string $flag, string $class, string $method): array
    {
        $config['route_config'][$class]['methods'][$method] = array_merge($config['route_config'][$class]['methods'][$method], $screen);

        $prefix = "{$class}.methods.{$method}.";
        $issues = [];
        foreach ((new Resource_checker(null, null, $flag))->checkResource($config, $flag, $class, []) as $issue) {
            if($issue['config'] !== 'route_config' || strpos($issue['path'], $prefix) !== 0) continue;
            $path = substr($issue['path'], strlen($prefix));
            if(preg_match('/^(?:'.implode('|', self::KEYS).')(?:[.\[]|$)/D', $path)) $issues[] = ['level' => $issue['level'], 'path' => $path, 'message' => $issue['message']];
        }
        return $issues;
    }

    /** 저장할 JSON: 초안과, 쓴 블록의 정의 버전(versions, 문서 3-8) */
    public static function encode(array $screen, string $flag): string
    {
        $versions = [];
        $definitions = Resource_checker::readDefinitionFiles(Resource_checker::componentDirs($flag));
        foreach (array_column($screen['widgets'], 'component') as $name) $versions[$name] = $definitions[$name]['version'] ?? 1;
        ksort($versions, SORT_STRING);
        return self::toJson(self::keepObjects($screen) + ['versions' => (object)$versions]);
    }

    /** encode 한 JSON → 초안. 읽을 수 없으면 null */
    public static function decode(string $doc): ?array
    {
        $data = json_decode($doc, true);
        return is_array($data) ? self::fromMethod($data) : null;
    }

    /** 빈 seo·settings 가 JSON 에서 [] 가 되지 않게 한다. JS 의 배열에 넣은 이름 있는 값은 JSON 으로 나갈 때 사라진다 */
    public static function keepObjects(array $screen): array
    {
        if(($screen['seo']['bind'] ?? null) === []) $screen['seo']['bind'] = new stdClass();
        $screen['seo'] = (object)$screen['seo'];
        foreach ($screen['widgets'] as $index => $widget) {
            if(($widget['settings'] ?? null) === []) $screen['widgets'][$index]['settings'] = new stdClass();
        }
        return $screen;
    }
}
