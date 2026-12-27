<?php
use PHPUnit\Framework\TestCase;

require_once BASEPATH.'core/Log.php';
require_once APPPATH.'core/MY_Log.php';

/** 실패한 쿼리를 로그에 남길 때 값을 뺀다 (v3.5 감사) */
class QueryLogMaskTest extends TestCase
{
    /** @dataProvider messages */
    public function testMask(string $message, string $expected): void
    {
        $this->assertSame($expected, MY_Log::maskQueryValues($message));
    }

    public function messages(): array
    {
        return [
            '값만 빼고 모양은 남긴다' => [
                "Query error: Unknown column 'x' in 'field list' - Invalid query: UPDATE `t` SET `cfg_val` = 'se\\'cr\"et', `b` = 'it''s 한글' WHERE `id` = 3",
                "Query error: Unknown column 'x' in 'field list' - Invalid query: UPDATE `t` SET `cfg_val` = '?', `b` = '?' WHERE `id` = 3",
            ],
            '중복 값' => [
                "Query error: Duplicate entry 'a'b@x.com' for key 'uk_id' - Invalid query: INSERT INTO t VALUES ('a\\'b@x.com', NULL, 'c\\\\')",
                "Query error: Duplicate entry '?' for key 'uk_id' - Invalid query: INSERT INTO t VALUES ('?', NULL, '?')",
            ],
            '형이 다른 값' => [
                "Query error: Incorrect integer value: 'pw' for column `c` at row 1 - Invalid query: SELECT 1",
                "Query error: Incorrect integer value: '?' for column `c` at row 1 - Invalid query: SELECT 1",
            ],
            '문법 오류와 짝이 없는 따옴표' => [
                "Query error: You have an error near 'secret' , 1' at line 1 - Invalid query: SELECT 'abc",
                "Query error: You have an error near '?' at line 1 - Invalid query: (생략)",
            ],
            '잘린 오류 글' => ["Query error: Duplicate entry 'secr", "Query error: Duplicate entry '?'"],
            '값에 구분 글이 있음' => [
                "Query error: x - Invalid query: UPDATE t SET a='q - Invalid query: z'",
                "Query error: x - Invalid query: UPDATE t SET a='?'",
            ],
            '긴 값' => [
                'Query error: x - Invalid query: UPDATE t SET a=\''.str_repeat("가\\'나", 200000).'\'',
                "Query error: x - Invalid query: UPDATE t SET a='?'",
            ],
        ];
    }

    public function testWrittenFileHasNoValue(): void
    {
        $log = (new ReflectionClass('MY_Log'))->newInstanceWithoutConstructor();
        $dir = sys_get_temp_dir().'/query-log-'.getmypid().'/';
        mkdir($dir);
        foreach (['_log_path' => $dir, '_log_filename' => 'a.log', '_threshold' => 1, '_enabled' => true] as $name => $value) {
            $property = new ReflectionProperty('CI_Log', $name);
            $property->setAccessible(true);
            $property->setValue($log, $value);
        }
        $config =& get_config();
        $config['sentry_log'] = false;
        $log->write_log('error', "Query error: x - Invalid query: UPDATE t SET cfg_val = 'mySecret'");
        $written = (string)file_get_contents($dir.'a.log');
        unlink($dir.'a.log');
        rmdir($dir);
        $this->assertStringContainsString('UPDATE t SET cfg_val', $written);
        $this->assertStringNotContainsString('mySecret', $written);
    }
}
