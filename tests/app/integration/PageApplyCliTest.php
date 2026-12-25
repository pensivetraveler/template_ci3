<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../support/ImageFiles.php';
require_once __DIR__.'/../support/PageCli.php';
require_once APPPATH.'libraries/Page_draft.php';
require_once APPPATH.'libraries/Site_draft.php';

/**
 * module/cli page_apply (빌더-236, docs/builder/resources.md 12장): 초안과 그 이미지를 파일에 적용하고, 못 하면 아무것도 남기지 않는다.
 * 운영에서는 거부하므로 명령은 언제나 개발 환경으로 부른다(운영 거부 시험만 빼고). 쓰는 도중의 실패는 ResourceApplyWriteTest
 */
class PageApplyCliTest extends TestCase
{
    use DemoResource;
    use ImageFiles;
    use PageCli;

    private const FILE = 'config/extra/web/resources/demoApply.php';
    private const CODE = <<<'PHP'
<?php
return [
    'route' => [
        'category' => 'page',
        'methods' => [
            'index' => [
                'category' => 'blank',
                'access' => ['USR000'], // 닫아 둔다
                'seo' => ['title' => '제목'],
                'widgets' => [['id' => 'aaaaaaa', 'component' => 'block.text', 'settings' => ['title' => '하나']]],
            ],
        ],
    ],
];

PHP;
    private const NAV = APPPATH.'config/extra/web/web_nav_config.php';
    private const THEME = APPPATH.'config/extra/web/web_theme_config.php';

    /** @var string[] 시험 전 [파일 => 내용] */
    private array $before = [];
    /** @var string[] 시험이 만든 다른 파일 */
    private array $made = [];

    protected function setUp(): void
    {
        $this->clean();
        self::writeDemo(self::FILE, self::CODE);
        foreach ([self::NAV, self::THEME] as $file) $this->before[$file] = file_get_contents($file);
    }

    protected function tearDown(): void
    {
        foreach ($this->before as $file => $code) if(file_get_contents($file) !== $code) file_put_contents($file, $code);
        $left = self::temporaryFiles();
        $this->clean();
        self::removeDemo();
        $this->assertSame([], $left, '임시 파일이 남았다');
    }

    private function clean(): void
    {
        foreach (array_merge(self::copied(), $this->made, glob(FCPATH.Page_image::DIR.'2026/'.str_repeat('?', 32).'.*') ?: []) as $file) if(is_file($file) || is_link($file)) unlink($file);
        TestDb::exec('DELETE FROM tbl_page_draft');
    }

    private static function copied(): array
    {
        return glob(FCPATH.Page_image::PAGE_DIR.'*') ?: [];
    }

    /** 편집기에서 올린 것과 같은 자리에 둔다. 주소를 준다 */
    private static function upload(string $letter, string $bytes, string $extension = 'png'): string
    {
        $name = Page_image::DIR.'2026/'.str_repeat($letter, 32).'.'.$extension;
        if(!is_dir(dirname(FCPATH.$name))) mkdir(dirname(FCPATH.$name), 0777, true);
        file_put_contents(FCPATH.$name, $bytes);
        return '/'.$name;
    }

    private static function pageAddress(string $letter, string $extension = 'png'): string
    {
        return '/'.Page_image::PAGE_DIR.str_repeat($letter, 32).'.'.$extension;
    }

    private static function file(): array
    {
        return (include APPPATH.self::FILE)['route']['methods']['index'];
    }

    /** @return int 초안 번호 */
    private static function draft(array $value, array $row = []): int
    {
        $row += ['platform' => 'web', 'class' => 'demoApply', 'method' => 'index', 'doc' => json_encode($value, JSON_UNESCAPED_UNICODE), 'base_hash' => Page_draft::hash(self::file()), 'created_dt' => '2026-12-25 00:00:00', 'created_id' => 1];
        TestDb::exec('DELETE FROM tbl_page_draft');
        TestDb::exec('INSERT INTO tbl_page_draft (`'.implode('`,`', array_keys($row)).'`) VALUES (\''.implode("','", array_map(function ($item) { return TestDb::esc((string)$item); }, $row)).'\')');
        return (int)TestDb::value('SELECT draft_id FROM tbl_page_draft');
    }

    private static function screen(array $change = []): array
    {
        return $change + Page_draft::fromMethod(self::file());
    }

    /** 거부하고, 설정도 이미지도 그대로 */
    private function assertRefused(string $message, $id, string $mode = ' apply'): void
    {
        $before = [file_get_contents(APPPATH.self::FILE), self::copied()];
        [$code, $output] = self::cli('page_apply '.$id.$mode);
        $this->assertSame(1, $code, $message.$output);
        $this->assertStringContainsString($message, $output);
        $this->assertSame($before, [file_get_contents(APPPATH.self::FILE), self::copied()], $message);
    }

    /** 이미지가 있는 모든 자리: 블록의 칸, 목록 안, 글의 HTML, 공유 이미지(전체 주소) */
    public function testScreenWithImages(): void
    {
        $a = self::upload('a', self::png('SECRET'));
        $b = self::upload('b', self::jpeg(6, 'SECRET'), 'jpg');
        $c = self::upload('c', self::gif('SECRET'), 'gif');
        $d = self::upload('d', self::png());
        $id = self::draft(self::screen([
            'seo' => ['title' => '새 제목', 'image' => 'https://dev.example.com'.$d],
            'widgets' => [
                ['id' => 'aaaaaaa', 'component' => 'block.text', 'lock' => true, 'settings' => ['title' => '하나', 'html' => '<p>글 <img src="'.$c.'" alt="a src=&quot;"/> <img src="https://other.example.com/x.png" alt=""/></p>']],
                ['id' => 'bbbbbbb', 'component' => 'block.image', 'settings' => ['src' => $a, 'alt' => '그림', 'link' => $a]],
                ['id' => 'ccccccc', 'component' => 'block.repeat', 'settings' => ['items' => [['title' => '첫째', 'image' => $b, 'alt' => ''], ['title' => '둘째', 'image' => $a, 'alt' => ''], ['title' => '셋째', 'image' => '/public/assets/web/img/sample.svg', 'alt' => '']]]],
            ],
        ]));

        [$code, $output] = self::cli("page_apply {$id}");
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('dry run', $output);
        foreach (['b' => 'jpg', 'c' => 'gif', 'a' => 'png', 'd' => 'png'] as $letter => $extension) $this->assertStringContainsString('create : '.ltrim(self::pageAddress($letter, $extension), '/'), $output);
        $this->assertStringContainsString('write  : application/'.self::FILE, $output);
        // 링크는 이미지 칸이 아니라 바꾸지 않고 알린다
        $this->assertStringContainsString('not copied - public/uploads is not in git', $output);
        $this->assertSame([self::CODE, []], [file_get_contents(APPPATH.self::FILE), self::copied()], 'dry run 은 아무것도 쓰지 않는다');

        [$code, $output] = self::cli("page_apply {$id} apply");
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString("'access' => ['USR000'], // 닫아 둔다", file_get_contents(APPPATH.self::FILE));
        $file = self::file();
        $this->assertSame(['title' => '새 제목', 'image' => self::pageAddress('d')], $file['seo']);
        $this->assertSame([true], array_column($file['widgets'], 'lock'), '잠근 블록은 적용한 뒤에도 잠겨 있다');
        [$text, $image, $cards] = array_column($file['widgets'], 'settings');
        $this->assertStringContainsString('<img src="'.self::pageAddress('c', 'gif').'"', $text['html']);
        $this->assertStringContainsString('<img src="https://other.example.com/x.png"', $text['html']);
        $this->assertSame([self::pageAddress('a'), $a], [$image['src'], $image['link']]);
        $this->assertSame([self::pageAddress('b', 'jpg'), self::pageAddress('a'), '/public/assets/web/img/sample.svg'], array_column($cards['items'], 'image'));
        $this->assertCount(4, self::copied());
        foreach (self::copied() as $copy) {
            $this->assertStringNotContainsString('SECRET', file_get_contents($copy), '올릴 때의 정리를 다시 지난다');
            $this->assertSame(0644, fileperms($copy) & 07777);
        }
        foreach ([$a, $b, $c, $d] as $original) $this->assertFileExists(FCPATH.$original);
        $this->assertSame('1', (string)TestDb::value('SELECT COUNT(*) FROM tbl_page_draft'), '초안은 남는다');

        // 다시 적용하면 할 일이 없다. 복사한 것이 사라졌으면 그것만 다시 놓는다
        $written = file_get_contents(APPPATH.self::FILE);
        $this->assertStringContainsString('nothing to change', self::cli("page_apply {$id} apply")[1]);
        unlink(FCPATH.self::pageAddress('a'));
        [$code, $output] = self::cli("page_apply {$id} apply");
        $this->assertSame([0, 4, $written], [$code, count(self::copied()), file_get_contents(APPPATH.self::FILE)], $output);
    }

    /** 이름을 쓰고 있는 다른 파일과 심볼릭 링크는 덮지 않고, 내용이 같으면 다시 쓴다 */
    public function testExistingImagesAreKept(): void
    {
        $src = self::upload('a', self::png());
        $target = FCPATH.self::pageAddress('a');
        $id = self::draft(self::screen(['widgets' => [['id' => 'bbbbbbb', 'component' => 'block.image', 'settings' => ['src' => $src, 'alt' => '']]]]));
        file_put_contents($target, 'other');
        [$code, $output] = self::cli("page_apply {$id} apply");
        $this->assertSame(0, $code, $output);
        $this->assertSame('other', file_get_contents($target));
        $used = self::file()['widgets'][0]['settings']['src'];
        $this->assertMatchesRegularExpression('~^/public/assets/web/img/pages/a{32}-[0-9a-f]{16}\.png$~D', $used);

        // 두 이름이 모두 막혔다. 링크 너머에 같은 내용이 있어도 쓰지 않는다
        file_put_contents(APPPATH.self::FILE, self::CODE);
        $this->made[] = $outside = APPPATH.'cache/demo_apply.png';
        rename(FCPATH.$used, $outside);
        symlink($outside, FCPATH.$used);
        $this->assertRefused('another file already has its name', $id);

        unlink(FCPATH.$used);
        file_put_contents($target, Page_image::read(self::png(), 'png')['bytes']);
        $this->assertSame(0, self::cli("page_apply {$id} apply")[0]);
        $this->assertSame([self::pageAddress('a'), 1], [self::file()['widgets'][0]['settings']['src'], count(self::copied())]);
    }

    public function testBadImagesStopEverything(): void
    {
        $with = function (string $address): int {
            return self::draft(self::screen(['widgets' => [
                ['id' => 'bbbbbbb', 'component' => 'block.image', 'settings' => ['src' => self::upload('a', self::png()), 'alt' => '']],
                ['id' => 'ccccccc', 'component' => 'block.image', 'settings' => ['src' => $address, 'alt' => '']],
            ]]));
        };
        $missing = '/'.Page_image::DIR.'2026/'.str_repeat('e', 32).'.png';
        foreach ([' apply', ''] as $mode) $this->assertRefused('may be from another server', $with($missing), $mode);
        $this->assertRefused('(type)', $with(self::upload('f', '<svg xmlns="http://www.w3.org/2000/svg"/>')));
        $this->assertRefused('(type)', $with(self::upload('f', "<?php echo 1;")));
        $this->assertRefused('larger than', $with(self::upload('f', self::png().str_repeat('x', 6 * 1024 * 1024))));
    }

    /** 이미지는 읽었지만 설정이 거절되면 이미지도 남지 않는다 */
    public function testWrongDrafts(): void
    {
        $src = self::upload('a', self::png());
        $image = ['id' => 'bbbbbbb', 'component' => 'block.image', 'settings' => ['src' => $src, 'alt' => '']];
        $good = self::screen(['widgets' => [$image]]);
        $this->assertRefused('widgets[0].settings.nope', self::draft(self::screen(['widgets' => [['settings' => $image['settings'] + ['nope' => 1]] + $image]])));
        $this->assertRefused('base_hash does not match', self::draft($good, ['base_hash' => str_repeat('0', 64)]));
        $this->assertRefused('drafts can be applied only to web pages', self::draft($good, ['platform' => 'admin']));
        $this->assertRefused('drafts can be applied only to web pages', self::draft($good, ['platform' => '../web']));
        $this->assertRefused('class: invalid name', self::draft($good, ['class' => '../resources/demoApply']));
        $this->assertRefused('class: invalid name', self::draft($good, ['class' => Site_draft::NAME]));
        $this->assertRefused('method: invalid name', self::draft($good, ['method' => "index\n"]));
        $this->assertRefused('no such screen', self::draft($good, ['method' => 'nope']));
        $this->assertRefused('the draft cannot be read', self::draft([], ['doc' => '{']));
        $id = self::draft($good);
        $this->assertRefused('no such draft', $id + 1);
        foreach (["{$id}x", "0{$id}", '-1', '0', '', '1.5', str_repeat('9', 30), "{$id} aply"] as $wrong) $this->assertRefused('usage:', $wrong, '');
    }

    /** 운영에서는 dry run 도 하지 않는다 */
    public function testProductionIsRefused(): void
    {
        $id = self::draft(self::screen(['seo' => ['title' => '바뀜']]));
        foreach (['', ' apply'] as $mode) {
            [$code, $output] = self::cli("page_apply {$id}{$mode}", 'production');
            $this->assertSame(1, $code);
            $this->assertStringContainsString('cannot be changed in production', $output);
            $this->assertStringNotContainsString('바뀜', $output);
        }
        $this->assertSame(self::CODE, file_get_contents(APPPATH.self::FILE));
    }

    /** 사이트 모양: 로고와 바닥글 HTML 의 이미지 */
    public function testSiteLook(): void
    {
        $config = [];
        include self::NAV;
        include self::THEME;
        $site = ['theme' => $config['web_theme_config'], 'nav' => $config['web_nav_config']];
        $place = ['class' => Site_draft::NAME, 'method' => Site_draft::NAME, 'base_hash' => Page_draft::hashValue($site)];
        $site['nav']['menu']['logo'] = self::upload('a', self::png());
        $site['nav']['footer']['html'] = '<p><img src="'.self::upload('b', self::png()).'" alt="" /></p>';
        $id = self::draft($site, $place);
        [$code, $output] = self::cli("page_apply {$id}");
        $this->assertSame(0, $code, $output);
        $this->assertSame([[], $this->before[self::NAV]], [self::copied(), file_get_contents(self::NAV)]);
        [$code, $output] = self::cli("page_apply {$id} apply");
        $this->assertSame(0, $code, $output);
        $config = [];
        include self::NAV;
        $this->assertSame(self::pageAddress('a'), $config['web_nav_config']['menu']['logo']);
        $this->assertStringContainsString('src="'.self::pageAddress('b').'"', $config['web_nav_config']['footer']['html']);
        $this->assertCount(2, self::copied());
        $this->assertSame($this->before[self::THEME], file_get_contents(self::THEME));
    }

    /** 웹 요청에서는 열리지 않는다 */
    public function testNotReachableFromTheWeb(): void
    {
        $id = self::draft(self::screen(['seo' => ['title' => '바뀜']]));
        foreach (["/module/cli/page_apply/{$id}/apply", "/module/cli/page_apply/{$id}", '/module/cli/page_create/web/demoNew'] as $path) {
            foreach ([['X-Requested-With: none'], ['X-Requested-With: XMLHttpRequest']] as $headers) $this->assertSame(404, (new ApiClient())->request('GET', $path, [], ['PAGE_EDITOR' => 'file'], $headers)->status, $path);
        }
        $this->assertSame(self::CODE, file_get_contents(APPPATH.self::FILE));
    }
}
