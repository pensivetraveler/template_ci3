<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'libraries/Resource_checker.php';

/**
 * 스타일 토큰 (빌더-196, docs/builder/components.md 7-14). 그릴 때의 검사가 마지막이다 — 설정 검사기를 돌리지 않아도 나쁜 값은 나가지 않는다
 */
class ThemeTest extends TestCase
{
    private const BAD = [
        'color.primary' => ['red', '#12', '#12345', '#ffffff80', "#fff\n", '#fff;}body{display:none', 'url(//evil.test/a)', 'var(--x)', 'rgb(0,0,0)', '</style><script>', '', ' #fff', 3, true, ['base' => '#fff'], ['#fff']],
        'font.family' => ['a;b', 'a{b', 'a}b', '</style>', 'url(x)', 'a\\b', '"a', "a'b", 'a"b"', 'a,,b', '', 'a/*b', '@import', "a\nb", "\xff", ['base' => 'Arial']],
        'font.h1' => ['0', '0px', '2', '2em', '-1rem', '1e3px', 'calc(1px)', '2rem;', "2rem\n", ['lg' => '2rem'], ['base' => '2rem', 'md' => '3rem'], ['base' => '2rem', 'lg' => 'x{'], ['base' => ['2rem']], []],
        'space.lg' => ['1000px', '100rem', '10vw', '-1px', '1px 2px', '1px/*', 5, 'px'],
        'radius.base' => ['50%', '1px;', '}'],
    ];

    private static function theme(string $path, $value): array
    {
        [$group, $name] = explode('.', $path);
        return [$group => [$name => $value]];
    }

    private static function vars(string $css): array
    {
        preg_match_all('/(--[a-z0-9-]+):([^;]*);/', explode('@media', $css)[0], $m);
        return array_combine($m[1], $m[2]);
    }

    public function testBadValuesNeverReachThePage(): void
    {
        $default = get_theme_css([]);
        foreach (self::BAD as $path => $values) {
            foreach ($values as $value) {
                $theme = self::theme($path, $value);
                $label = $path.' '.var_export($value, true);
                $this->assertSame($default, get_theme_css($theme), $label);
                $issues = get_theme_issues($theme);
                $this->assertSame([['error', $path]], array_map(function ($issue) { return [$issue['level'], $issue['path']]; }, $issues), $label);
            }
        }
        $this->assertSame($default, get_theme_css(self::theme('font.family', str_repeat('a', 301))));
        // 이름도 믿지 않는다. 모양이 틀린 설정도 기본값이다
        foreach ([['color' => ['x:red;}body{' => '#fff']], ['x}' => ['a' => '#fff']], ['color' => '#fff'], 'x', null, 1] as $theme) {
            $this->assertSame($default, get_theme_css($theme));
            $this->assertSame('error', get_theme_issues($theme)[0]['level']);
        }
        $this->assertSame([], get_theme_issues([]));
    }

    public function testValuesBecomeVariables(): void
    {
        $css = get_theme_css([
            'color' => ['primary' => '#0A5', 'dark' => '#FFEE00'], 'font' => ['family' => "'맑은 고딕', Noto Sans KR,-apple-system, sans-serif", 'h1' => ['base' => '20px', 'lg' => '3.5rem']],
            'space' => ['gutter' => '0', 'lg' => '12.5px'], 'radius' => ['button' => '0'],
        ]);
        $vars = self::vars($css);
        $this->assertSame(['#00aa55', '#00aa55', '0, 170, 85', '#ffee00'], [$vars['--b-color-primary'], $vars['--bs-primary'], $vars['--bs-primary-rgb'], $vars['--bs-dark']]);
        $this->assertSame(['"맑은 고딕", "Noto Sans KR", -apple-system, sans-serif', '20px'], [$vars['--bs-body-font-family'], $vars['--b-font-h1']]);
        // calc()·max() 안에서 단위 없는 0 은 길이가 아니다
        $this->assertSame(['0px', '0px', '12.5px'], [$vars['--b-space-gutter'], $vars['--b-radius-button'], $vars['--b-space-lg']]);
        $this->assertStringContainsString('@media (min-width:992px){:root{', $css);
        $this->assertStringContainsString('--b-font-h1:3.5rem;', explode('@media', $css)[1]);
        $this->assertStringNotContainsString('--b-space-lg', explode('@media', $css)[1], '값 하나는 모든 폭에 같다');
        $this->assertDoesNotMatchRegularExpression('/[<>@\\\\]|url\(/', str_replace('@media', '', $css));
    }

    /** 기본 토큰은 WCAG AA. 버튼·진한 구역의 글자색은 어떤 색을 골라도 4.5 를 넘는다 */
    public function testContrast(): void
    {
        $this->assertSame([], get_theme_issues(THEME_TOKENS));
        $this->assertEqualsWithDelta(21, get_contrast_ratio('#000000', '#ffffff'), 0.001);
        $this->assertEqualsWithDelta(4.54, get_contrast_ratio('#767676', '#ffffff'), 0.01);
        foreach (['#5055d8', '#ffcc00', '#767676', '#777777', '#00aa55', '#000000', '#ffffff', '#ff0000'] as $color) {
            $vars = self::vars(get_theme_css(['color' => ['primary' => $color, 'dark' => $color]]));
            foreach (['--b-color-primary', '--b-color-primary-hover'] as $background) {
                $this->assertGreaterThanOrEqual(4.5, get_contrast_ratio($vars['--b-color-on-primary'], $vars[$background]), "$color $background");
            }
            $this->assertGreaterThanOrEqual(4.5, get_contrast_ratio($vars['--b-color-on-dark'], $color), $color);
        }
        $issues = get_theme_issues(['color' => ['text' => '#aaaaaa']]);
        $this->assertSame(['warning', 'color.text'], [$issues[0]['level'], $issues[0]['path']]);
        $this->assertStringContainsString('color.background is 2.32', $issues[0]['message']);
    }

    public function testCheckerReadsThemeOfThePlatform(): void
    {
        $checker = new Resource_checker(null, null, 'web');
        $config = ['web_theme_config' => ['color' => ['primary' => 'red;', 'primry' => '#fff']]];
        $lines = array_map(['Resource_checker', 'format'], $checker->checkPlatform($config, 'web'));
        $this->assertSame(['error   web_theme_config color.primary: must be #rgb or #rrggbb', 'error   web_theme_config color.primry: unknown key'], $lines);
        $this->assertCount(2, $checker->checkResource($config, 'web', '', []), '개발 화면의 경고');
        $this->assertSame([], $checker->checkPlatform($config, 'admin'));
    }

    /** 블록 props 는 토큰 이름만 받는다 (ref: token) */
    public function testTokenProp(): void
    {
        $components = Resource_checker::readDefinitionFiles(Resource_checker::componentDirs());
        $components['block.demo'] = ['name' => 'block.demo', 'kind' => 'static', 'render' => ['path' => 'block', 'view' => 'block_stat'],
            'props' => ['color' => ['ref' => 'token'], 'gap' => ['ref' => 'token', 'token_ref' => 'space']]];
        $check = function (array $settings) use ($components): array {
            $config = ['route_config' => ['demo' => ['methods' => ['page' => ['category' => 'blank', 'access' => 'public', 'widgets' => [['id' => 'a', 'component' => 'block.demo', 'settings' => $settings]]]]]]];
            return array_column((new Resource_checker($components))->checkPlatform($config, 'web'), 'message');
        };
        $this->assertSame([], $check(['color' => 'primary-soft', 'gap' => 'lg']));
        foreach (['#fff', 'red', 'lg', 'color.primary', 'primary;', 'var(--b-color-primary)'] as $value) {
            $this->assertStringContainsString('is not a color token', implode("\n", $check(['color' => $value])), $value);
        }
        $this->assertStringContainsString('is not a space token', implode("\n", $check(['gap' => 'primary'])));
        $this->assertStringContainsString('expected string', implode("\n", $check(['color' => ['base' => 'primary']])));
        $this->assertSame([true, false, false, false], [is_theme_token('color', 'dark'), is_theme_token('color', '#fff'), is_theme_token('x', 'dark'), is_theme_token('color', ['dark'])]);
    }

    /** 고를 수 있는 구역 이름과 쓰는 변수가 theme.css·토큰에 모두 있다 */
    public function testStylesheetCoversSectionsAndTokens(): void
    {
        $css = file_get_contents(FCPATH.'public/assets/web/css/theme.css');
        foreach (SECTION_OPTIONS as $key => $options) {
            // 첫 폭(base)과 배경 없음은 기본 모양 그대로다
            foreach (array_diff($options, ['width' => ['base'], 'background' => ['none']][$key] ?? []) as $name) {
                $this->assertMatchesRegularExpression("/\\.builder-section-$key-$name\\b(?!-)/", $css);
            }
        }
        preg_match_all('/var\((--b-(?:color|font|space|radius)-[a-z0-9-]+)\)/', $css, $m);
        $this->assertSame([], array_values(array_diff(array_unique($m[1]), array_keys(self::vars(get_theme_css([]))))));
        // 관리자 화면은 읽지 않는다
        foreach (glob(APPPATH.'views/builder/includes/*.php') as $file) $this->assertStringNotContainsString('theme.css', file_get_contents($file), $file);
    }
}
