<?php
use PHPUnit\Framework\TestCase;

/**
 * Resource_applier::write() 의 중간 실패 (빌더-219): 하나라도 실패하면 모든 파일이 바이트·권한까지 원래대로고 임시 파일이 남지 않는다.
 * ENVIRONMENT 상수와 실행 사용자를 바꾸므로 따로 띄운 프로세스에서 돈다.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class ResourceApplyWriteTest extends TestCase
{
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
        $code = $setup.'define("ENVIRONMENT", '.var_export($env, true).'); define("BASEPATH", '.var_export(BASEPATH, true).'); define("APPPATH", '.var_export(APPPATH, true).');'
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
}
