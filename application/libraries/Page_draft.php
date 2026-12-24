<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Resource_loader.php';

/**
 * 화면 설정의 {seo, sections, widgets} 와 그 해시 (빌더-214, docs/builder/v6-visual-builder.md 3-5).
 * v6 의 같은 이름의 파일(빌더-213, 초안의 검사·저장까지 있음)에서 해시에 드는 부분만 가져왔다. v5 를 v6 에 합칠 때는 v6 쪽을 남기고 hashValue 만 더한다.
 */
class Page_draft
{
    /** 초안이 바꿀 수 있는 화면 설정의 키. access·category·public·route 는 언제나 파일 값이다 */
    public const KEYS = ['seo', 'sections', 'widgets'];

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

    private static function sortKeys(array $value): array
    {
        if(array_keys($value) !== array_keys(array_keys($value))) ksort($value, SORT_STRING);
        foreach ($value as $key => $item) if(is_array($item)) $value[$key] = self::sortKeys($item);
        return $value;
    }

    private static function toJson($value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR);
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
