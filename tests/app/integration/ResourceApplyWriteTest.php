<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../support/ImageFiles.php';

/**
 * Resource_applier::write() 의 중간 실패 (빌더-219): 하나라도 실패하면 모든 파일이 바이트·권한까지 원래대로고 임시 파일이 남지 않는다.
 * ENVIRONMENT 상수와 실행 사용자를 바꾸므로 따로 띄운 프로세스에서 돈다.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class ResourceApplyWriteTest extends TestCase
{
    use ImageFiles;

    private const IMAGE = FCPATH.'public/assets/web/img/pages/0123456789abcdef0123456789abcdef.png';
    private const CONTROLLER = APPPATH.'controllers/web/DemoWrite.php';
    private const BEFORE = "<?php\nreturn ['a' => 1];\n";
    private const AFTER = "<?php\nreturn ['a' => 2];\n";

    private string $dir;

    protected function setUp(): void
    {
        define('ENVIRONMENT', 'development');
        require_once APPPATH.'libraries/Resource_applier.php';
        $this->dir = APPPATH.'config/extra/demo_apply/';
        mkdir($this->dir);
        foreach (['one', 'two'] as $name) {
            file_put_contents($this->dir.$name.'.php', self::BEFORE);
            chmod($this->dir.$name.'.php', 0640);
        }
    }

    protected function tearDown(): void
    {
        posix_seteuid(0);
        foreach (glob($this->dir.'{,.}[!.]*', GLOB_BRACE) as $file) unlink($file);
        foreach ([self::IMAGE, self::CONTROLLER] as $file) if(is_file($file)) unlink($file);
        rmdir($this->dir);
    }

    private function changes(array $names, string $after = self::AFTER): array
    {
        $files = [];
        foreach ($names as $name) $files[$this->dir.$name.'.php'] = ['before' => $name === 'new' ? null : self::BEFORE, 'after' => $name === 'two' ? $after : self::AFTER, 'sets' => [[[], ['a' => 2]]]];
        return $files;
    }

    private function applier(?callable $beforeReplace = null): Resource_applier
    {
        $applier = new class extends Resource_applier {
            public $beforeReplace = null;
            public function __construct() {}
            protected function replaceFile(string $temporary, string $file): bool
            {
                if($this->beforeReplace) ($this->beforeReplace)($temporary, $file);
                return parent::replaceFile($temporary, $file);
            }
        };
        $applier->beforeReplace = $beforeReplace;
        return $applier;
    }

    private function assertNothingChanged(string $message, array $files, ?Resource_applier $applier = null): void
    {
        try {
            ($applier ?? $this->applier())->write($files);
            $this->fail('실패해야 한다: '.$message);
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
        clearstatcache();
        $this->assertSame(['one.php', 'two.php'], array_values(array_diff(scandir($this->dir), ['.', '..'])));
        foreach (['one', 'two'] as $name) {
            $this->assertSame(self::BEFORE, file_get_contents($this->dir.$name.'.php'));
            $this->assertSame(0640, fileperms($this->dir.$name.'.php') & 07777);
        }
    }

    /** 다른 프로세스에서 쓰기: 'written' 이나 거절한 까닭 */
    private function writeInProcess(string $env, string $setup = ''): string
    {
        $code = $setup.'define("ENVIRONMENT", '.var_export($env, true).'); define("BASEPATH", '.var_export(BASEPATH, true).'); define("APPPATH", '.var_export(APPPATH, true).'); define("FCPATH", '.var_export(FCPATH, true).');'
            .'require BASEPATH."core/Common.php"; require APPPATH."libraries/Resource_applier.php";'
            .'$applier = (new ReflectionClass("Resource_applier"))->newInstanceWithoutConstructor();'
            .'try { $applier->write('.var_export($this->changes(['one', 'two']), true).'); echo "written"; } catch (RuntimeException $e) { echo $e->getMessage(); }';
        return (string)shell_exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg($code).' 2>&1');
    }

    /** 명령이 아닌 코드가 라이브러리를 바로 불러도 운영에서는 거절한다 */
    public function testProductionIsRefused(): void
    {
        $this->assertStringContainsString('cannot be changed in production', $this->writeInProcess('production'));
        $this->assertSame(self::BEFORE, file_get_contents($this->dir.'one.php'));
        $this->assertSame('written', $this->writeInProcess('development'));
    }

    public function testWrite(): void
    {
        $this->applier()->write($this->changes(['one', 'two', 'new']));
        clearstatcache();
        foreach (['one' => 0640, 'two' => 0640, 'new' => 0644] as $name => $mode) {
            $this->assertSame(self::AFTER, file_get_contents($this->dir.$name.'.php'));
            $this->assertSame($mode, fileperms($this->dir.$name.'.php') & 07777);
        }
        $this->assertCount(5, scandir($this->dir));
    }

    public function testSyntaxError(): void
    {
        $this->assertNothingChanged('syntax check failed for application/config/extra/demo_apply/two.php', $this->changes(['one', 'two'], "<?php\nreturn ['a' => 2;\n"));
    }

    public function testUnexpectedValue(): void
    {
        $this->assertNothingChanged('does not read back as expected', $this->changes(['one', 'two'], "<?php\nreturn ['a' => 2, 'b' => 1];\n"));
    }

    /** 첫 파일은 이미 바뀌었고 둘째 파일의 rename 이 실패한다 */
    public function testSecondFileFails(): void
    {
        $this->assertNothingChanged('cannot replace', $this->changes(['one', 'new', 'two']), $this->applier(function (string $temporary, string $file) {
            if(basename($file) !== 'two.php') return;
            $this->assertSame(self::AFTER, file_get_contents($this->dir.'one.php'));
            unlink($temporary);
        }));
    }

    /** 확인한 뒤 바꾸기 전에 다른 사람이 고친 파일은 덮지 않는다 */
    public function testFileChangedMeanwhile(): void
    {
        try {
            $this->applier(function (string $temporary, string $file) {
                if(basename($file) === 'one.php') file_put_contents($this->dir.'two.php', 'other');
            })->write($this->changes(['one', 'two']));
            $this->fail();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('changed by someone else', $e->getMessage());
        }
        $this->assertSame([self::BEFORE, 'other'], [file_get_contents($this->dir.'one.php'), file_get_contents($this->dir.'two.php')]);
    }

    /** 내가 쓴 뒤 다른 사람이 고친 파일은 되돌리지 않고, 원래 내용이 어디 있는지 알린다. 새로 만든 파일도 지우지 않는다 */
    public function testFileChangedAfterItWasWritten(): void
    {
        try {
            $this->applier(function (string $temporary, string $file) {
                if(basename($file) !== 'two.php') return;
                foreach (['one', 'new'] as $name) file_put_contents($this->dir.$name.'.php', $name.' by someone');
                unlink($temporary);
            })->write($this->changes(['one', 'new', 'two']));
            $this->fail();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('could NOT restore', $e->getMessage());
            $this->assertSame(1, preg_match('~one\.php \(changed by someone else after this command wrote it, original: application/(\S+?)\)~', $e->getMessage(), $match), $e->getMessage());
        }
        $this->assertSame(['one by someone', 'new by someone', self::BEFORE], array_map(function (string $name): string { return file_get_contents($this->dir.$name.'.php'); }, ['one', 'new', 'two']));
        $this->assertSame(self::BEFORE, file_get_contents(APPPATH.$match[1]));
    }

    /** root 가 아닌 사용자: 읽기 전용 파일이나 폴더에는 쓰지 않는다. is_writable 은 실제 사용자(real uid)로 보므로 프로세스째 바꾼다 */
    public function testNotWritable(): void
    {
        if(posix_getuid() !== 0) $this->markTestSkipped('root 로 돌 때만');
        $write = function (): string { return $this->writeInProcess('development', 'posix_setgid(33); posix_setuid(33);'); };

        foreach (['', 'one.php', 'two.php'] as $name) chown($this->dir.$name, 33);
        foreach (['one.php', 'two.php'] as $name) chgrp($this->dir.$name, 33);
        chmod($this->dir.'two.php', 0440);
        $this->assertStringContainsString('two.php is not writable', $write());
        chmod($this->dir.'two.php', 0640);
        chmod($this->dir, 0555);
        $this->assertStringContainsString('one.php is not writable', $write());
        foreach (['one', 'two'] as $name) $this->assertSame(self::BEFORE, file_get_contents($this->dir.$name.'.php'));
        $this->assertCount(4, scandir($this->dir));

        chmod($this->dir, 0755);
        $this->assertSame('written', $write());
    }

    /** 소유자를 지킬 수 없으면 바꾸지 않는다 (rename 은 남의 파일도 자기 것으로 바꿔 놓는다) */
    public function testOwnerIsKept(): void
    {
        if(posix_getuid() !== 0) $this->markTestSkipped('root 로 돌 때만');
        chown($this->dir, 33);
        foreach (['one.php', 'two.php'] as $name) chown($this->dir.$name, 34);
        $this->applier()->write($this->changes(['one']));
        clearstatcache();
        $this->assertSame(34, fileowner($this->dir.'one.php'));

        file_put_contents($this->dir.'one.php', self::BEFORE);
        foreach (['one.php', 'two.php'] as $name) chmod($this->dir.$name, 0666);
        posix_seteuid(33);
        try {
            $this->applier()->write($this->changes(['one']));
            $this->fail();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('cannot keep the owner', $e->getMessage());
        }
        $this->assertSame(self::BEFORE, file_get_contents($this->dir.'one.php'));
    }

    public function testPlacesOutsideConfig(): void
    {
        mkdir($outside = APPPATH.'cache/demo_apply');
        file_put_contents($target = $outside.'/outside.php', self::BEFORE);
        symlink($outside, $this->dir.'link');
        foreach (['link/outside' => 'symbolic link', '../../../cache/demo_apply/outside' => 'not a config file'] as $name => $message) {
            try {
                $this->applier()->write([$this->dir.$name.'.php' => ['before' => self::BEFORE, 'after' => self::AFTER, 'sets' => [[[], ['a' => 2]]]]]);
                $this->fail();
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
        $this->assertSame(self::BEFORE, file_get_contents($target));
        unlink($target);
        rmdir($outside);
    }

    /** 페이지의 이미지와 컨트롤러 (빌더-236): 함께 쓰고, 어느 것이 실패해도 새로 만든 것이 모두 사라진다 */
    private function pageChanges(array $over = []): array
    {
        return array_replace([
            self::IMAGE => ['before' => null, 'after' => Page_image::read(self::png(), 'png')['bytes']],
            self::CONTROLLER => ['before' => null, 'after' => "<?php\nclass DemoWrite {}\n"],
        ], $over) + $this->changes(['one', 'two']);
    }

    private function assertNoPageFiles(string $message, array $files, ?Resource_applier $applier = null): void
    {
        $this->assertNothingChanged($message, $files, $applier);
        foreach ([self::IMAGE, self::CONTROLLER] as $file) {
            $this->assertFileDoesNotExist($file, $message);
            $this->assertSame([], glob(dirname($file).'/.resource_apply.*'), $message);
        }
    }

    public function testPageFiles(): void
    {
        $this->applier()->write($this->pageChanges());
        clearstatcache();
        foreach ($this->pageChanges() as $file => $change) $this->assertSame($change['after'], file_get_contents($file));
        foreach ([self::IMAGE, self::CONTROLLER] as $file) {
            $this->assertSame([0644, 1, fileowner(dirname($file))], [fileperms($file) & 07777, stat($file)['nlink'], fileowner($file)]);
            $this->assertSame([], glob(dirname($file).'/.resource_apply.*'));
        }
    }

    public function testPageFilesAreRemovedOnFailure(): void
    {
        // 설정 쓰기 실패: 이미지와 컨트롤러는 이미 놓였다
        $this->assertNoPageFiles('cannot replace', $this->pageChanges(), $this->applier(function (string $temporary, string $file) {
            if(basename($file) !== 'two.php') return;
            $this->assertFileExists(self::IMAGE);
            $this->assertFileExists(self::CONTROLLER);
            unlink($temporary);
        }));
        // 새 파일을 놓지 못함
        foreach ([self::IMAGE, self::CONTROLLER] as $broken) {
            $applier = new class extends Resource_applier {
                public string $broken = '';
                public function __construct() {}
                protected function addFile(string $temporary, string $file): bool { return $file !== $this->broken && parent::addFile($temporary, $file); }
            };
            $applier->broken = $broken;
            // 설정을 먼저 두어 되돌릴 것이 있게 한다
            $this->assertNoPageFiles('cannot replace', array_reverse($this->pageChanges(), true), $applier);
        }
        $this->assertNoPageFiles('syntax check failed', $this->pageChanges([self::CONTROLLER => ['before' => null, 'after' => '<?php class {']]));
        foreach (['<?php echo 1;', '<svg/>', self::png()] as $bytes) $this->assertNoPageFiles('is not a clean image', $this->pageChanges([self::IMAGE => ['before' => null, 'after' => $bytes]]));
    }

    /** 확인한 뒤에 다른 사람이 만든 같은 이름의 파일은 덮지도, 되돌리며 지우지도 않는다 */
    public function testFileAddedMeanwhile(): void
    {
        $applier = new class extends Resource_applier {
            public function __construct() {}
            protected function addFile(string $temporary, string $file): bool
            {
                file_put_contents($file, 'other');
                return parent::addFile($temporary, $file);
            }
        };
        try {
            $applier->write($this->pageChanges());
            $this->fail();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('cannot replace', $e->getMessage());
        }
        $this->assertSame('other', file_get_contents(self::IMAGE));
        $this->assertFileDoesNotExist(self::CONTROLLER);
    }

    /** 이미지와 컨트롤러는 정한 폴더의 정한 이름에, 새 파일로만 */
    public function testPlacesOfPageFiles(): void
    {
        file_put_contents(self::CONTROLLER, 'x');
        $folder = dirname(self::IMAGE);
        foreach ([
            [self::CONTROLLER, 'x', 'already exists'],
            // 화면이 있는 플랫폼의 컨트롤러만 (resource_create 는 admin 에도 만든다)
            [APPPATH.'controllers/admin/demoWrite.php', null, 'is not a config file'],
            [APPPATH.'controllers/api/DemoWrite.php', null, 'is not a config file'],
            [APPPATH.'controllers/module/DemoWrite.php', null, 'is not a config file'],
            [APPPATH.'controllers/DemoWrite.php', null, 'is not a config file'],
            [APPPATH.'controllers/web/../admin/DemoWrite.php', null, 'is not a config file'],
            ["{$folder}/a.php", null, 'is not a config file'],
            ["{$folder}/a.svg", null, 'is not a config file'],
            ["{$folder}/a.php.png", null, 'is not a config file'],
            ["{$folder}/../a.png", null, 'is not a config file'],
            [FCPATH.'public/uploads/a.png', null, 'is not a config file'],
        ] as [$file, $before, $message]) {
            try {
                $this->applier()->write([$file => ['before' => $before, 'after' => 'y']]);
                $this->fail($file);
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($message, $e->getMessage(), $file);
            }
        }
    }
}
