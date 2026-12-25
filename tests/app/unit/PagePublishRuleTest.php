<?php
use PHPUnit\Framework\TestCase;

defined('ENVIRONMENT') or define('ENVIRONMENT', 'testing');
require_once APPPATH.'libraries/Page_publish.php';

/**
 * 고객사가 바꾼 값만 뽑고 다시 덮는 규칙 (빌더-290, docs/builder/v6-visual-builder.md 3-6). 권한·표·화면은 integration/PagePublishTest
 */
class PagePublishRuleTest extends TestCase
{
    private const FILE = [
        'seo' => ['title' => '소개'],
        'sections' => [['id' => 'top']],
        'widgets' => [
            ['id' => 't000001', 'component' => 'block.text', 'section' => 'top', 'settings' => ['title' => '파일', 'level' => 'h1', 'html' => '<p>글</p>']],
            ['id' => '1234567', 'component' => 'block.button', 'settings' => ['text' => '누름', 'url' => '/a']],
            ['id' => 'i000001', 'component' => 'block.image', 'settings' => ['src' => '/a.png', 'alt' => '사진', 'link' => '/a']],
            ['id' => 'text-4', 'component' => 'block.text', 'settings' => ['title' => '이름 없는 블록']],
        ],
    ];

    /** @param array $change [블록 차례 => [키 => 값, null 이면 뺀다]] */
    private static function screen(array $change, array $screen = self::FILE): array
    {
        foreach ($change as $index => $settings) {
            $screen['widgets'][$index]['settings'] = array_filter(array_merge($screen['widgets'][$index]['settings'], $settings), function ($value) { return $value !== null; });
        }
        return $screen;
    }

    private static function pick(array $screen, array $previous = [], array $file = self::FILE, array $positionIds = ['text-4']): array
    {
        [$overrides, $errors] = Page_publish::fromScreen($file, $screen, $previous, new Resource_checker(null, null, 'web'), $positionIds);
        return [$overrides, array_column($errors, 'path')];
    }

    private static function merge(array $overrides, array $file = self::FILE): array
    {
        return Page_publish::merge($file, $overrides, new Resource_checker(null, null, 'web'));
    }

    public function testKeepsOnlyChangedValuesWithTheirBase(): void
    {
        $this->assertSame([[], []], self::pick(self::FILE));
        $screen = self::screen([0 => ['title' => '고침', 'align' => 'center'], 1 => ['text' => '눌러요']]);
        [$overrides, $errors] = self::pick($screen);
        $this->assertSame([], $errors);
        $this->assertSame(['t000001' => ['title' => ['value' => '고침', 'base' => '파일'], 'align' => ['value' => 'center', 'base' => null]], 1234567 => ['text' => ['value' => '눌러요', 'base' => '누름']]], $overrides);
        $this->assertSame($screen, self::merge($overrides));
        $this->assertSame(3, Page_publish::count($overrides));

        // 숫자로 된 id 도 저장했다 읽으면 같다
        $this->assertSame($overrides, Page_publish::decode(Page_publish::encode($overrides, self::FILE)));
        $this->assertSame($overrides, Page_publish::decodeDraft(Page_publish::encodeDraft($screen, $overrides)));
        $this->assertSame(['block.button' => 1, 'block.text' => 1], array_map(function () { return 1; }, json_decode(Page_publish::encode($overrides, self::FILE), true)['versions']));
        // 파일 값으로 돌려 놓으면 덮은 것이 없어진다
        $this->assertSame([[], []], self::pick(self::FILE, $overrides));
        $this->assertNull(Page_publish::encode([], self::FILE));
    }

    /** 고객사 값이 이기고, base 는 고칠 때의 파일 값으로 남는다 */
    public function testFileChangedAfterPublish(): void
    {
        [$overrides] = self::pick(self::screen([0 => ['title' => '고객']]));
        $file = self::screen([0 => ['title' => '개발자', 'html' => '<p>새 글</p>']]);
        $merged = self::merge($overrides, $file);
        $this->assertSame(['고객', '<p>새 글</p>'], [$merged['widgets'][0]['settings']['title'], $merged['widgets'][0]['settings']['html']]);
        [$next] = self::pick(self::screen([0 => ['align' => 'end']], $merged), $overrides, $file);
        $this->assertSame(['value' => '고객', 'base' => '파일'], $next['t000001']['title']);
        $this->assertSame(['value' => 'end', 'base' => null], $next['t000001']['align']);
        // 그 칸을 다시 고치면 지금 파일 값이 base 다
        $this->assertSame(['value' => '또', 'base' => '개발자'], self::pick(self::screen([0 => ['title' => '또']], $merged), $overrides, $file)[0]['t000001']['title']);
    }

    /** 없어진 블록·칸의 값은 그리지 않지만 다음 게시에도 남는다. 버리는 것은 사람이 고른다(resolve) */
    public function testValuesThatNoLongerFitAreKeptButNotDrawn(): void
    {
        $previous = ['gone001' => ['title' => ['value' => 'x', 'base' => 'y']], 't000001' => ['old' => ['value' => 1, 'base' => 2], 'level' => ['value' => 'h9', 'base' => 'h1']]];
        $this->assertSame(self::FILE, self::merge($previous));
        [$overrides, $errors] = self::pick(self::screen([0 => ['title' => '고침']]), $previous);
        $this->assertSame([], $errors);
        $previous['t000001']['title'] = ['value' => '고침', 'base' => '파일'];
        $this->assertSame($previous, $overrides);
    }

    private static function drift(array $overrides, array $file = self::FILE, array $positionIds = ['text-4']): array
    {
        return Page_publish::findDrift($file, $overrides, new Resource_checker(null, null, 'web'), $positionIds);
    }

    /** @return array [블록.칸 => type] */
    private static function driftTypes(array $overrides, array $file = self::FILE, array $positionIds = ['text-4']): array
    {
        $list = self::drift($overrides, $file, $positionIds);
        return array_combine(array_map(function ($item) { return "{$item['id']}.{$item['name']}"; }, $list), array_column($list, 'type'));
    }

    private static function resolve(array $overrides, string $id, string $name, string $action, array $file = self::FILE): array
    {
        [$next, $errors] = Page_publish::resolve($file, $overrides, ['id' => $id, 'name' => $name, 'action' => $action], new Resource_checker(null, null, 'web'), ['text-4']);
        return [$next, array_column($errors, 'path')];
    }

    /** 문서 3-6 의 표 전부 */
    public function testDriftOfEverySituation(): void
    {
        [$overrides] = self::pick(self::screen([0 => ['title' => '고객', 'align' => 'center'], 1 => ['text' => '눌러요']]));
        $this->assertSame([], self::drift([]));
        $this->assertSame([], self::drift($overrides), '파일이 그대로');
        // 개발자가 다른 값만 고침
        $this->assertSame([], self::drift($overrides, self::screen([0 => ['html' => '<p>새 글</p>', 'level' => 'h2'], 1 => ['url' => '/b']])));
        // 같은 값을 개발자도 고침: 바꿈, 지움, 없던 칸을 적음
        $this->assertSame([['id' => 't000001', 'name' => 'title', 'type' => 'changed', 'value' => '고객', 'base' => '파일', 'file' => '개발자', 'message' => '']], self::drift($overrides, self::screen([0 => ['title' => '개발자']])));
        $this->assertSame(['t000001.title' => 'changed', '1234567.text' => 'changed'], self::driftTypes($overrides, self::screen([0 => ['title' => null], 1 => ['text' => '클릭']])));
        $this->assertSame(['t000001.align' => 'changed'], self::driftTypes($overrides, self::screen([0 => ['align' => 'end']])));
        // 블록이 사라짐, 화면의 블록이 모두 사라짐
        $file = self::FILE;
        array_splice($file['widgets'], 0, 2);
        $this->assertSame(['t000001.title' => 'gone', 't000001.align' => 'gone', '1234567.text' => 'gone'], self::driftTypes($overrides, $file));
        $this->assertSame(['gone', 'gone', 'gone'], array_values(self::driftTypes($overrides, ['widgets' => []] + self::FILE)));
        // 지금 정의에 맞지 않음, 없어진 칸, 바꿀 수 없게 된 칸, 개발자가 다른 블록으로 바꿈
        $wrong = ['t000001' => ['level' => ['value' => 'h9', 'base' => 'h1'], 'old' => ['value' => 1, 'base' => 1], 'resource' => ['value' => 'users', 'base' => null]], '1234567' => ['url' => ['value' => '/b', 'base' => '/a']]];
        $this->assertSame(['t000001.level' => 'invalid', 't000001.old' => 'closed', 't000001.resource' => 'closed', '1234567.url' => 'closed'], self::driftTypes($wrong));
        $this->assertNotSame('', self::drift($wrong)[0]['message']);
        // id 가 순서로 붙은 것이 됨. 파일에 적힌 같은 글자의 id 는 아니다
        $position = ['text-4' => ['title' => ['value' => '고객', 'base' => '이름 없는 블록']]];
        $this->assertSame(['text-4.title' => 'position'], self::driftTypes($position));
        $this->assertSame([], self::driftTypes($position, self::FILE, []));
    }

    /** 링크가 있는 이미지의 빈 설명: 값 하나씩은 맞지만 개발자가 링크를 더해 블록이 틀리게 됐다 */
    public function testDriftWhenTheBlockWouldBreak(): void
    {
        $alt = ['i000001' => ['alt' => ['value' => '', 'base' => '사진']]];
        $this->assertSame(['i000001.alt' => 'invalid'], self::driftTypes($alt));
        $this->assertSame([], self::driftTypes($alt, self::screen([2 => ['link' => null]])));
    }

    /** 개발자가 고객사 값을 파일에 옮겨 적었으면 고를 것이 없다. HTML 은 정화한 것과 견준다 */
    public function testNoDriftWhenTheFileTookTheValue(): void
    {
        $overrides = ['t000001' => ['title' => ['value' => '고객', 'base' => '파일'], 'html' => ['value' => '<p>고객</p>', 'base' => '<p>글</p>']]];
        $this->assertSame([], self::driftTypes($overrides, self::screen([0 => ['title' => '고객', 'html' => '<p onclick="x">고객</p>']])));
        $this->assertSame(['t000001.html' => 'changed'], self::driftTypes($overrides, self::screen([0 => ['title' => '고객', 'html' => '<p>개발자</p>']])));
    }

    public function testResolve(): void
    {
        $overrides = ['t000001' => ['title' => ['value' => '고객', 'base' => '파일'], 'level' => ['value' => 'h9', 'base' => 'h1']], 'gone001' => ['title' => ['value' => 'x', 'base' => 'y']], 'text-4' => ['title' => ['value' => 'z', 'base' => null]]];
        $file = self::screen([0 => ['title' => '개발자']]);

        // 유지: 값은 그대로, base 는 지금 파일 값. 같은 알림은 끝나고 다음에 또 바뀌면 다시 알린다
        [$kept, $errors] = self::resolve($overrides, 't000001', 'title', 'keep', $file);
        $this->assertSame([[], ['value' => '고객', 'base' => '개발자']], [$errors, $kept['t000001']['title']]);
        $this->assertSame(array_diff_key($overrides, ['t000001' => 1]), array_diff_key($kept, ['t000001' => 1]));
        $this->assertArrayNotHasKey('t000001.title', self::driftTypes($kept, $file));
        $this->assertSame('changed', self::driftTypes($kept, self::screen([0 => ['title' => '또 바꿈']]))['t000001.title']);

        // 버리기: 그 값 하나만
        [$next, $errors] = self::resolve($overrides, 't000001', 'title', 'discard', $file);
        $this->assertSame([[], ['level']], [$errors, array_keys($next['t000001'])]);
        $this->assertSame('개발자', self::merge($next, $file)['widgets'][0]['settings']['title']);
        $this->assertSame(['t000001', 'text-4'], array_keys(self::resolve($overrides, 'gone001', 'title', 'discard', $file)[0]), '빈 블록은 남지 않는다');
        $this->assertSame([[], []], self::resolve(['1234567' => ['url' => ['value' => '/b', 'base' => '/a']]], '1234567', 'url', 'discard'), '숫자로 된 id');

        // 나오지 않거나 어디에 나올지 모르는 값은 유지할 수 없다
        foreach ([['t000001', 'level'], ['gone001', 'title'], ['text-4', 'title']] as [$id, $name]) $this->assertSame([$overrides, ['choice.action']], self::resolve($overrides, $id, $name, 'keep', $file), $id);
        // 어긋나지 않은 값, 고치지 않은 값, 없는 블록
        foreach (['keep', 'discard'] as $action) {
            $this->assertSame([$kept, ['choice']], self::resolve($kept, 't000001', 'title', $action, $file));
            foreach ([['t000001', 'html'], ['t000001', 'resource'], ['nothing', 'title']] as [$id, $name]) $this->assertSame([$overrides, ['choice']], self::resolve($overrides, $id, $name, $action, $file));
        }
    }

    public function testClearedValues(): void
    {
        [$overrides, $errors] = self::pick($screen = self::screen([0 => ['title' => null, 'level' => null]]));
        $this->assertSame([], $errors);
        $this->assertSame([['value' => '', 'base' => '파일'], ['value' => 'h2', 'base' => 'h1']], [$overrides['t000001']['title'], $overrides['t000001']['level']]);
        // 다시 비워 보내도 처음의 base 를 지킨다
        $this->assertSame($overrides, self::pick($screen, $overrides)[0]);
        $this->assertSame(['widgets[1].settings.text'], self::pick(self::screen([1 => ['text' => null]]))[1]);
    }

    public function testRefusesEverythingElse(): void
    {
        $change = function (callable $run): array {
            $screen = self::FILE;
            $run($screen);
            return $screen;
        };
        foreach ([
            'seo' => $change(function (&$s) { $s['seo']['title'] = 'x'; }),
            'sections' => $change(function (&$s) { $s['sections'][0]['background'] = 'dark'; }),
            'widgets' => $change(function (&$s) { $s['widgets'] = array_reverse($s['widgets']); }),
            'widgets ' => $change(function (&$s) { array_pop($s['widgets']); }),
            'widgets  ' => $change(function (&$s) { $s['widgets'][] = ['id' => 'n000001', 'component' => 'block.text']; }),
            'widgets   ' => $change(function (&$s) { $s['widgets'][0]['id'] = 'n000001'; }),
            'widgets[0]' => $change(function (&$s) { $s['widgets'][0]['component'] = 'block.public-list'; }),
            'widgets[0] ' => $change(function (&$s) { unset($s['widgets'][0]['section']); }),
            'widgets[0]  ' => $change(function (&$s) { $s['widgets'][0]['hide'] = ['base']; }),
            'widgets[0]   ' => $change(function (&$s) { $s['widgets'][0]['access'] = 'public'; }),
            'widgets[0].settings.resource' => self::screen([0 => ['resource' => 'users']]),
            'widgets[0].settings.nothing' => self::screen([0 => ['nothing' => 1]]),
            'widgets[1].settings.url' => self::screen([1 => ['url' => '/b']]),
            'widgets[1].settings.url ' => self::screen([1 => ['url' => null]]),
            'widgets[3].settings.title' => self::screen([3 => ['title' => '차례로 붙은 id']]),
        ] as $path => $screen) {
            [$overrides, $errors] = self::pick($screen);
            $this->assertSame([[], [trim($path)]], [$overrides, $errors], $path);
        }
    }

    /** 값 하나씩은 맞아도 블록이 틀리게 되면 덮지 않는다 */
    public function testBlockThatWouldBreakKeepsTheFile(): void
    {
        $alt = ['i000001' => ['alt' => ['value' => '', 'base' => '사진'], 'ratio' => ['value' => '1x1', 'base' => null]]];
        $this->assertSame(self::FILE, self::merge($alt));
        $this->assertSame('새 설명', self::merge(['i000001' => ['alt' => ['value' => '새 설명', 'base' => '사진']]])['widgets'][2]['settings']['alt']);
    }

    /** 그릴 때 버려질 값은 저장할 때 거절한다. 전부터 있던 값의 문제로는 막지 않는다 */
    public function testRefusesValuesThatWouldNotBeDrawn(): void
    {
        $this->assertSame(['widgets[0].settings.level'], self::pick(self::screen([0 => ['level' => 'h9', 'title' => '고침']]))[1]);
        $this->assertSame(['widgets[0].settings.title'], self::pick(self::screen([0 => ['title' => ['x']]]))[1]);
        // 링크가 있는 이미지의 빈 설명
        $this->assertSame(['widgets[2].settings.alt'], self::pick(self::screen([2 => ['alt' => '']]))[1]);
        $this->assertSame([], self::pick(self::screen([0 => ['title' => '고침']]), ['t000001' => ['level' => ['value' => 'h9', 'base' => 'h1']]])[1]);
    }

    /** 고치지 않은 HTML 이 정화로 달라진 것은 고객사가 바꾼 값이 아니다 */
    public function testCleanedFileHtmlIsNotAChange(): void
    {
        $file = self::screen([0 => ['html' => '<p onclick="x">글</p>']]);
        $this->assertSame([[], []], self::pick(Page_draft::clean($file), [], $file));
    }

    public function testUnreadableRows(): void
    {
        $this->assertSame([], Page_publish::decode(null));
        foreach (['', '{', '1', '[]', '{"widgets":1}', '{"widgets":{"a":1}}', '{"widgets":{"a":{"title":"x"}}}', '{"widgets":{"a":{"title":{"base":1}}}}'] as $doc) $this->assertNull(Page_publish::decode($doc), $doc);
        $this->assertNull(Page_publish::decodeDraft(Page_draft::encode(self::FILE, 'web')), '개발자 단계의 초안');
        $this->assertSame([], Page_publish::decodeDraft(Page_publish::encodeDraft(self::FILE, [])));
    }
}
