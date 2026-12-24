<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'libraries/Site_draft.php';

/**
 * 사이트 공통 모양의 초안 검사 (빌더-232, docs/builder/v6-visual-builder.md 9장 V7b)
 */
class SiteDraftTest extends TestCase
{
    private static function site(): array
    {
        return [
            'theme' => ['color' => ['primary' => '#5055d8'], 'font' => ['h1' => ['base' => '2rem', 'lg' => '3rem']]],
            'nav' => [
                'menu' => ['logo' => '', 'align' => 'end', 'links' => [
                    ['text' => '홈', 'url' => '/home'],
                    ['text' => '회원', 'url' => '/home?m=1', 'access' => 'member'],
                    ['text' => '등급', 'url' => '/home?g=1', 'access' => ['USR010']],
                ]],
                'footer' => ['html' => '<p>글</p>', 'links' => []],
            ],
        ];
    }

    private static function config(): array
    {
        return ['route_config' => ['home' => ['category' => 'page', 'methods' => ['index' => ['category' => 'blank', 'access' => 'public']]]]];
    }

    /** 틀린 칸의 위치 */
    private static function errors(array $site, ?array $file = null): array
    {
        $file = $file ?? self::site();
        $issues = array_filter(Site_draft::check($site, $file, self::config()), function ($issue) { return $issue['level'] === 'error'; });
        return array_column(count($refused = Site_draft::refuse($site, $file)) ? $refused : array_values($issues), 'path');
    }

    /** @param mixed $value null 이면 지운다 */
    private static function with(string $path, $value): array
    {
        $site = self::site();
        $target = &$site;
        $keys = explode('.', $path);
        $last = array_pop($keys);
        foreach ($keys as $key) $target = &$target[$key];
        if($value === null) unset($target[$last]);
        else $target[$last] = $value;
        return $site;
    }

    public function testFileValuesPass(): void
    {
        $this->assertSame([], self::errors(self::site()));
    }

    /** 모르는 키, 빠진 키, 지나친 개수. 어느 칸인지 알린다 */
    public function testRefusesShape(): void
    {
        $cases = [
            'route' => self::with('route', []),
            'theme' => self::with('theme', 'x'),
            'nav' => self::with('nav', null),
            'nav.footer' => self::with('nav.footer', null),
            'nav.menu' => self::with('nav.menu', 'x'),
            'theme.color' => self::with('theme.color', null),
            'theme.color.primary' => self::with('theme.color.primary', null),
            'theme.color.primry' => self::with('theme.color.primry', '#fff'),
            'theme.colour' => self::with('theme.colour', []),
            'nav.menu.links' => self::with('nav.menu.links', array_fill(0, Site_draft::MAX_LINKS + 1, ['text' => 'a', 'url' => '/home'])),
            'nav.menu.logo' => self::with('nav.menu.logo', null),
        ];
        foreach ($cases as $path => $site) $this->assertSame([$path], self::errors($site), $path);
        foreach (['nav.menu.extra' => 1, 'nav.menu.links' => 'x', 'nav.menu.align' => 'left', 'nav.side' => []] as $path => $value) $this->assertSame([$path], self::errors(self::with($path, $value)), $path);
        $this->assertCount(1, Site_draft::refuse([], self::site(), true));
    }

    /** 토큰은 CSS 로, 주소는 속성으로 나간다 */
    public function testDangerousValues(): void
    {
        foreach (['#fff;}body{display:none', '</style><script>', 'url(//evil.test)', 'red', "#fff\n", ['base' => '#fff']] as $value) $this->assertSame(['theme.color.primary'], self::errors(self::with('theme.color.primary', $value)), json_encode($value));
        foreach (['1rem;}', 'calc(1px)', 'x', ['lg' => '1rem'], ['base' => '1rem', 'xl' => '2rem']] as $value) $this->assertSame(['theme.font.h1'], self::errors(self::with('theme.font.h1', $value)), json_encode($value));
        foreach (['a;b', 'url(x)', '</style>', 'a}b'] as $value) $this->assertSame(['theme.font.family'], self::errors(self::with('theme.font.family', $value)), $value);
        foreach (['javascript:alert(1)', '//evil.test', 'data:image/png;base64,AA', 'logo.png'] as $value) $this->assertSame(['nav.menu.logo'], self::errors(self::with('nav.menu.logo', $value)), $value);
        foreach (['javascript:alert(1)', '//evil.test', 'home', '/none'] as $value) $this->assertSame(['nav.menu.links[0].url'], self::errors(self::with('nav.menu.links.0.url', $value)), $value);
        $this->assertSame('<p>a</p>', Site_draft::clean(self::with('nav.footer.html', '<p onclick="x()">a</p><script>1</script>'))['nav']['footer']['html']);
    }

    public function testLowContrastIsOnlyAWarning(): void
    {
        $site = self::with('theme.color.text', '#cccccc');
        $this->assertSame([], self::errors($site));
        $warnings = Site_draft::check($site, self::site(), self::config());
        $this->assertSame(['warning', 'theme.color.text'], [$warnings[0]['level'], $warnings[0]['path']]);
    }

    /** 링크를 옮기고 지우고 복제해도 되지만 누구에게 보일지는 바꿀 수 없다 */
    public function testAccessStaysWithItsLink(): void
    {
        [$home, $member, $grade] = self::site()['nav']['menu']['links'];
        $links = function (array $list): array { return self::errors(self::with('nav.menu.links', $list)); };
        $new = ['text' => '새', 'url' => '/home#a'];
        foreach ([[$grade, $home, $member], [$home, $grade], [], [$member, $member, $home, $grade], [$new, $home, $member, $grade], [$home, ['text' => '이름 바꿈'] + $member, ['url' => '/home#b'] + $grade]] as $index => $list) $this->assertSame([], $links($list), "$index");

        $open = array_diff_key($member, ['access' => 1]);
        $this->assertSame(['nav.menu.links[1]'], $links([$home, $open, $grade]), '좁힌 것을 푼다');
        $this->assertSame(['nav.menu.links[1]'], $links([$home, ['access' => 'guest'] + $member, $grade]), '파일에 없던 값');
        $this->assertSame(['nav.menu.links[1]', 'nav.menu.links[2]'], $links([$home, ['access' => ['USR010']] + $member, ['access' => 'member'] + $grade]), '서로 바꾼다');
        $this->assertSame(['nav.menu.links[0]'], $links([['access' => 'member'] + $home, $member, $grade]), '없던 링크에 붙인다');
        $this->assertSame(['nav.menu.links[3]'], $links([$home, $member, $grade, $new + ['access' => 'guest']]), '새 링크');
        $this->assertSame(['nav.footer.links[0]'], self::errors(self::with('nav.footer.links', [$member])), '다른 목록의 값');
    }

    /** 계산하는 설정은 초안이 되지 않는다. 저장한 뒤에 바뀌었어도 */
    public function testComputedSettings(): void
    {
        $site = self::site();
        $file = ['theme' => $site['theme']];
        $this->assertSame(['nav'], self::errors($site, $file));
        $this->assertSame([], self::errors($file, $file));
        $this->assertSame(['theme'], array_keys(Site_draft::decode(Site_draft::encode($site), $file)));
        $this->assertSame($site, Site_draft::decode(Site_draft::encode($site), $site));
        $this->assertNull(Site_draft::decode('{', $site));
        $this->assertStringContainsString('"footer":{}', Site_draft::encode(['nav' => ['footer' => []]]));
    }

    public function testReadParts(): void
    {
        $original = ['theme' => file_get_contents($themeFile = APPPATH.'config/extra/web/web_theme_config.php'), 'nav' => file_get_contents($navFile = APPPATH.'config/extra/web/web_nav_config.php')];
        $read = function (): array {
            $config = [];
            foreach (glob(APPPATH.'config/extra/web/web_{theme,nav}_config.php', GLOB_BRACE) as $file) include $file;
            return Site_draft::readParts(new Resource_loader(), $config);
        };
        try {
            $this->assertSame([[], []], array_values(array_column($read(), 'problems')));
            file_put_contents($navFile, "<?php\n\$logo = '';\n\$config['web_nav_config'] = ['menu' => ['links' => [\n  ['text' => PHP_VERSION, 'url' => '/home'],\n]]];\n");
            $parts = $read();
            $this->assertSame(['application/config/extra/web/web_nav_config.php:4: web_nav_config has a computed value: PHP_VERSION'], $parts['nav']['problems']);
            $this->assertSame(['theme'], array_keys(Site_draft::fromParts($parts)));
            file_put_contents($navFile, "<?php\n\$config['web_nav_config'] = ['menu' => []];\nif(1) \$config['web_nav_config']['menu'] = ['links' => []];\n");
            $this->assertCount(1, $read()['nav']['problems']);
            unlink($themeFile);
            $this->assertSame([], Site_draft::fromParts($read()));
        } finally {
            file_put_contents($themeFile, $original['theme']);
            file_put_contents($navFile, $original['nav']);
        }
    }
}
