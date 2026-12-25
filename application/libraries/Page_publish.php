<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Page_draft.php';

/**
 * 고객사 단계(PAGE_EDITOR=publish)의 덮어쓰기: 초안의 화면 → 바뀐 값만 → 게시 → 파일 위에 덮기 (빌더-290, docs/builder/v6-visual-builder.md 3-6).
 *
 *   overrides = [widget id => [settings 키 => ['value' => 고객사가 적은 값, 'base' => 고칠 때의 파일 값. 파일에 없던 키는 null]]]
 *
 * - 바꿀 수 있는 것은 파일에 있는 블록의 overridable 인 값뿐이다. seo·구역·블록의 차례와 수·access 같은 것은 fromScreen 이 거절한다
 * - 파일에서 없어진 블록과 지금 정의에 맞지 않는 값은 그리지 않지만 저절로 지우지도 않는다. findDrift 가 알리고 사람이 고른 것을 resolve 가 옮긴다
 * - lock 을 적은 블록도 같다: 덮지 않고, 앞서 게시한 값은 남겨 두었다가 lock 을 빼면 다시 그린다
 * - 이 객체는 화면 하나의 값을 덮어쓰기 층(Resource_loader::applyOverrides)에 주는 공급자다. DB 와 권한은 여기서 보지 않는다
 */
class Page_publish implements Resource_override_provider
{
    private array $screen;

    public function __construct(string $class, string $method, array $overrides)
    {
        $values = array_map(function (array $entries): array { return self::valuesOf($entries); }, $overrides);
        $this->screen = count($values) ? [$class => [$method => $values]] : [];
    }

    public function overrides(string $flag): array
    {
        return $flag === 'web' ? $this->screen : [];
    }

    /**
     * 고친 화면에서 파일과 다른 값만 뽑는다: [overrides, 거절할 것 [['path' => , 'message' => ], …]]
     * @param array $file 지금 파일의 화면 (Page_draft::fromMethod)
     * @param array $screen 받은 화면. Page_draft 의 refuse 와 clean 을 지난 것
     * @param array $previous 이 화면을 열 때 덮여 있던 overrides (초안의 것, 없으면 게시한 것)
     * @param string[] $positionIds 파일에 id 가 없어 순서로 붙인 id (Resource_loader::$positionIds)
     */
    public static function fromScreen(array $file, array $screen, array $previous, Resource_checker $checker, array $positionIds): array
    {
        $errors = [];
        foreach (['seo', 'sections'] as $key) {
            if(!Page_draft::isSame($file[$key], $screen[$key])) $errors[] = ['path' => $key, 'message' => 'cannot be changed here - only the content of blocks'];
        }
        if(array_column($file['widgets'], 'id') !== array_column($screen['widgets'], 'id') || count($file['widgets']) !== count($screen['widgets'])) {
            return [[], array_merge($errors, [['path' => 'widgets', 'message' => 'blocks cannot be added, removed or moved here']])];
        }

        // 고치지 않은 HTML 도 정화를 지나면 글자가 달라질 수 있다. 파일 값을 정화한 것도 파일 값이다
        $cleaned = Page_draft::clean($file);
        $now = self::merge($file, $previous, $checker);
        $overrides = $previous;
        foreach ($file['widgets'] as $index => $widget) {
            $sent = $screen['widgets'][$index];
            $id = $widget['id'];
            $path = "widgets[{$index}]";
            if(!Page_draft::isSame(self::withoutSettings($widget), self::withoutSettings($sent)) || !is_array($sent['settings'] ?? [])) {
                $errors[] = ['path' => $path, 'message' => 'only settings can be changed here'];
                continue;
            }

            $old = self::settingsOf($widget);
            $clean = self::settingsOf($cleaned['widgets'][$index]);
            $shown = self::settingsOf($now['widgets'][$index]);
            $new = self::settingsOf($sent);
            // 전에 게시한 값은 그리지 않을 뿐 남긴다
            if(!empty($widget['lock'])) {
                if(!Page_draft::isSame($old, $new) && !Page_draft::isSame($clean, $new)) $errors[] = ['path' => $path, 'message' => 'this block is locked'];
                continue;
            }
            $props = $checker->getBlockProps($widget['component'] ?? '');
            $changed = [];
            foreach (array_keys($old + $shown + $new) as $name) {
                // 열었을 때 그대로면 앞의 것을 그대로 둔다. base 도 그때의 파일 값이고, 지금 그리지 못하는 값도 남는다
                if(self::isSameKey($shown, $new, $name)) continue;
                if(self::isSameKey($old, $new, $name) || self::isSameKey($clean, $new, $name)) {
                    unset($overrides[$id][$name]);
                    continue;
                }
                $prop = $props[$name] ?? [];
                if(!$checker->isOverridable($prop)) {
                    $errors[] = ['path' => "{$path}.settings.{$name}", 'message' => 'this value cannot be changed here'];
                    continue;
                }
                // 순서로 붙은 id 는 개발자가 블록을 옮기면 다른 블록을 가리킨다
                if(in_array($id, $positionIds, true)) {
                    $errors[] = ['path' => "{$path}.settings.{$name}", 'message' => 'this block has no id in the file - a developer must write one first'];
                    continue;
                }
                $value = $new[$name] ?? self::emptyValue($prop);
                if($value === null) {
                    $errors[] = ['path' => "{$path}.settings.{$name}", 'message' => 'required key is missing'];
                    continue;
                }
                // 이미 비워 둔 칸을 다시 비운 것
                if(isset($previous[$id][$name]) && Page_draft::isSame([$previous[$id][$name]['value']], [$value])) continue;
                // 보이던 고객사 값을 또 고친 것이면 base 는 처음 고칠 때의 것이다. 원본이 바뀐 알림은 사람이 고를 때(resolve)만 끝난다. 원본이 그 값과 같아졌으면 고를 것이 없었으니 지금 파일 값이다
                $isShown = isset($previous[$id][$name]) && Page_draft::isSame([$previous[$id][$name]['value']], [$shown[$name] ?? null]) && !self::isSameKey($old, $shown, $name);
                $overrides[$id][$name] = ['value' => $value, 'base' => $isShown ? $previous[$id][$name]['base'] ?? null : $old[$name] ?? null];
                $changed[$name] = true;
            }
            if(!count($changed)) continue;

            // 덮을 때 버려질 값을 받으면 저장됐다고 답하고 화면에는 나오지 않는다. 앞에서부터 있던 값의 문제로는 막지 않는다
            [, $rejected, $problems] = Resource_loader::overrideWidget($widget, self::valuesOf($overrides[$id]), $checker);
            $rejected = array_intersect_key($rejected, $changed);
            foreach (array_keys($rejected) as $name) {
                $issues = $checker->findValueIssues($overrides[$id][$name]['value'], $props[$name], "{$path}.settings.{$name}");
                if(count($issues)) unset($rejected[$name]);
                $errors = array_merge($errors, $issues);
            }
            // 남은 것은 값 하나하나는 맞지만 칸끼리 맞지 않은 것이다. 고칠 칸은 바꾼 칸이 아닐 수 있다(링크를 넣으면 이미지의 설명)
            if(count($rejected)) foreach ($problems as $name => $message) $errors[] = ['path' => "{$path}.settings.{$name}", 'message' => $message];
        }
        return [array_filter($overrides), $errors];
    }

    /** 파일의 화면에 덮은 것. 그릴 때와 같은 규칙으로 쓸 수 없는 값은 버린다 */
    public static function merge(array $file, array $overrides, Resource_checker $checker): array
    {
        foreach ($file['widgets'] as $index => $widget) {
            $entries = $overrides[$widget['id'] ?? ''] ?? [];
            if(count($entries)) $file['widgets'][$index] = Resource_loader::overrideWidget($widget, self::valuesOf($entries), $checker)[0];
        }
        return $file;
    }

    /**
     * 게시한(또는 초안의) 값 가운데 파일이 바뀌어 사람이 볼 것 (빌더-301, 문서 3-6 의 표). 편집기·화면 목록·module/cli page_overrides 가 함께 쓴다.
     * 값마다 하나씩, 까닭이 여럿이면 앞의 것:
     *   gone     블록이 파일에서 없어졌다. 나오지 않는다
     *   closed   블록에 lock 을 적었거나, 칸이 없어졌거나 고객사가 바꿀 수 없는 칸이 됐다. 파일 값이 나온다
     *   position 파일에서 id 를 지워 순서로 붙은 id 가 됐다. 고객사 값이 나오지만 블록을 옮기면 다른 블록에 덮인다
     *   invalid  지금 정의에 맞지 않는다. 파일 값이 나온다
     *   changed  같은 값을 개발자도 고쳤다(지금 파일 값 ≠ base). 고객사 값이 나온다. 개발자가 고객사 값과 같게 고친 것은 고를 것이 없어 뺀다
     * @param array $file 지금 파일의 화면 (Page_draft::fromMethod). 화면이 없어졌으면 widgets 가 []
     * @return array [['id' => 블록, 'name' => 칸, 'type' => , 'value' => 고객사 값, 'base' => 고칠 때의 파일 값, 'file' => 지금 파일 값. 없으면 null, 'message' => invalid 의 까닭], …]
     */
    public static function findDrift(array $file, array $overrides, Resource_checker $checker, array $positionIds): array
    {
        $widgets = array_column($file['widgets'], null, 'id');
        $cleaned = array_column(Page_draft::clean($file)['widgets'], null, 'id');
        $list = [];
        foreach ($overrides as $id => $entries) {
            $widget = $widgets[$id] ?? null;
            $settings = self::settingsOf($widget ?? []);
            $props = $checker->getBlockProps($widget['component'] ?? '');
            $rejected = $widget === null ? [] : Resource_loader::overrideWidget($widget, self::valuesOf($entries), $checker)[1];
            foreach ($entries as $name => $entry) {
                $now = $settings[$name] ?? null;
                $base = $entry['base'] ?? null;
                if($widget === null) $type = 'gone';
                elseif(!empty($widget['lock']) || !$checker->isOverridable($props[$name] ?? [])) $type = 'closed';
                elseif(in_array((string)$id, $positionIds, true)) $type = 'position';
                elseif(isset($rejected[$name])) $type = 'invalid';
                elseif(!Page_draft::isSame([$now], [$base]) && !in_array($entry['value'], [$now, self::settingsOf($cleaned[$id])[$name] ?? null], true)) $type = 'changed';
                else continue;
                $list[] = ['id' => (string)$id, 'name' => (string)$name, 'type' => $type, 'value' => $entry['value'], 'base' => $base, 'file' => $now, 'message' => $type === 'invalid' ? $rejected[$name] : ''];
            }
        }
        return $list;
    }

    /**
     * 어긋난 값 하나에 사람이 고른 것을 옮긴다: [overrides, 거절할 것]. keep 은 지금 파일 값을 새 base 로 적어 같은 알림을 끝내고, discard 는 그 값을 버린다.
     * 새 base 는 여기서 파일을 보고 정한다. 어긋나지 않은 값은 받지 않는다 - 보통의 고치기는 fromScreen 이다
     * @param array $choice ['id' => , 'name' => , 'action' => keep|discard]
     */
    public static function resolve(array $file, array $overrides, array $choice, Resource_checker $checker, array $positionIds): array
    {
        ['id' => $id, 'name' => $name, 'action' => $action] = $choice;
        foreach (self::findDrift($file, $overrides, $checker, $positionIds) as $item) {
            if([$item['id'], $item['name']] !== [$id, $name]) continue;
            if($action === 'discard') unset($overrides[$id][$name]);
            elseif($item['type'] === 'changed') $overrides[$id][$name]['base'] = $item['file'];
            else return [$overrides, [['path' => 'choice.action', 'message' => 'this value cannot be kept - only discarded']]];
            return [array_filter($overrides), []];
        }
        return [$overrides, [['path' => 'choice', 'message' => 'there is nothing to choose for this value']]];
    }

    /** 고칠 수 없는 블록과 까닭 [id => lock | no_id]. 고칠 칸이 없는 블록은 정의로 안다 */
    public static function findClosed(array $file, array $positionIds): array
    {
        $closed = [];
        foreach ($file['widgets'] as $widget) {
            if(!empty($widget['lock'])) $closed[$widget['id']] = 'lock';
            elseif(in_array($widget['id'], $positionIds, true)) $closed[$widget['id']] = 'no_id';
        }
        return $closed;
    }

    /**
     * 비운 칸: 정의의 기본값, 글이면 빈 글자, 목록이면 항목 없음. 파일에 적힌 값을 빼는 것은 층이 하지 못하므로 값으로 적는다.
     * 비울 수 없으면 null (꼭 있어야 하는 칸, 기본값이 없는 수)
     */
    private static function emptyValue(array $prop)
    {
        if(!empty($prop['required'])) return null;
        if(array_key_exists('default', $prop)) return $prop['default'];
        if(($prop['type'] ?? '') === 'list') return [];
        return in_array($prop['type'] ?? '', ['string', 'lang'], true) && !isset($prop['enum']) ? '' : null;
    }

    /** 게시 표의 doc. 덮은 것이 없으면 null (파일 그대로) */
    public static function encode(array $overrides, array $file): ?string
    {
        if(!count($overrides)) return null;
        $components = array_column(array_filter($file['widgets'], function (array $widget) use ($overrides): bool { return isset($overrides[$widget['id']]); }), 'component');
        return Page_draft::toJson(['widgets' => (object)$overrides, 'versions' => (object)Page_draft::getVersions($components, 'web')]);
    }

    /** 게시 표의 doc → overrides. 읽을 수 없으면 null */
    public static function decode(?string $doc): ?array
    {
        if($doc === null) return [];
        $data = json_decode($doc, true);
        return is_array($data) ? self::readOverrides($data['widgets'] ?? null) : null;
    }

    /** 고객사 단계에서 저장한 초안의 doc. 화면 세 키도 함께 적어 개발자 단계에서도 읽힌다 */
    public static function encodeDraft(array $screen, array $overrides): string
    {
        return Page_draft::encode($screen, 'web', ['overrides' => (object)$overrides]);
    }

    /** 초안의 doc → overrides. 개발자 단계에서 저장한 것(overrides 가 없음)이면 null */
    public static function decodeDraft(string $doc): ?array
    {
        $data = json_decode($doc, true);
        return is_array($data) ? self::readOverrides($data['overrides'] ?? null) : null;
    }

    /** 바꾼 값의 수 */
    public static function count(array $overrides): int
    {
        return array_sum(array_map('count', $overrides));
    }

    /** 표에서 읽은 것도 모양을 본다. 값 자체는 덮을 때 정의로 검사한다 */
    private static function readOverrides($widgets): ?array
    {
        if(!is_array($widgets)) return null;
        foreach ($widgets as $entries) {
            if(!is_array($entries)) return null;
            foreach ($entries as $entry) if(!is_array($entry) || !array_key_exists('value', $entry)) return null;
        }
        return $widgets;
    }

    /** [키 => ['value' => , 'base' => ]] → [키 => 값] */
    private static function valuesOf(array $entries): array
    {
        return array_map(function (array $entry) { return $entry['value']; }, $entries);
    }

    private static function settingsOf(array $widget): array
    {
        return is_array($widget['settings'] ?? null) ? $widget['settings'] : [];
    }

    private static function withoutSettings(array $widget): array
    {
        return array_diff_key($widget, ['settings' => 1]);
    }

    private static function isSameKey(array $one, array $other, $name): bool
    {
        return array_key_exists($name, $one) === array_key_exists($name, $other) && Page_draft::isSame([$one[$name] ?? null], [$other[$name] ?? null]);
    }
}
