<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'libraries/Resource_converter.php';
require_once APPPATH.'libraries/Resource_exporter.php';

/**
 * 파일에 적힌 값 찾기·계산하는 값 판정·해시·JSON (빌더-214, docs/builder/resources.md 10장)
 */
class ResourceExportTest extends TestCase
{
    private static function computed(string $value): array
    {
        $converter = new Resource_converter();
        $code = "<?php\nreturn {$value};";
        return array_column($converter->findComputed($code, $converter->findReturnValue($code)), 'text');
    }

    public function testLiteralValues(): void
    {
        $converter = new Resource_converter();
        foreach (["[]", "'a'", '-1', '[1, -2.5, TRUE, null, array("b\n" => false,),]', "[ // getenv('A')\n 'a' => [1], /* X */ ]", "<<<'T'\n\$a\nT", "['a' => 1 // 끝\n]"] as $value) {
            $this->assertSame([], self::computed($value), $value);
            $code = "<?php\nreturn {$value};";
            $this->assertSame(eval("return {$value};"), $converter->readLiteral($code, $converter->findReturnValue($code)), $value);
        }
    }

    public function testComputedValues(): void
    {
        foreach (["getenv('A')", "['a' => \$_ENV['A']]", 'ENVIRONMENT', "['a' => A::B]", "['a' => function () {}]", "[fn() => 1]", "[new stdClass]", '["a{$b}"]', "'a'.'b'", '1 + 2', '1 - 2', '[1] + [2]',
            "[1, 2][0]", "'abc'[0]", '!true', '(int)"1"', '[...[1]]', '`id`', "['a' => true ? 1 : 2]", "include 'a.php'", "<<<T\n\$a\nT"] as $value) {
            $this->assertNotSame([], self::computed($value), $value);
        }
        $this->expectException(LogicException::class);
        (new Resource_converter())->readLiteral($code = '<?php return PHP_VERSION;', (new Resource_converter())->findReturnValue($code));
    }

    public function testFindValue(): void
    {
        $converter = new Resource_converter();
        $find = function (string $code, array $path) use ($converter) {
            $range = $converter->findReturnValue($code);
            $range = $range === null ? null : $converter->findValue($code, $range, $path);
            return $range === null ? null : [$converter->readLiteral($code, $range), $converter->valueLine($code, $range)];
        };
        $code = "<?php\ndefined('BASEPATH') OR exit('x');\nreturn [\n 'b' => ['a' => 0],\n 'a' => array('c' => 'a', 'a' => /* 주석 */\n  [1, [2]]),\n 'last' => 3];\n";
        $this->assertSame([[1, [2]], 6], $find($code, ['a', 'a']));
        $this->assertSame([3, 7], $find($code, ['last']));
        $this->assertSame(['a', 5], $find($code, ['a', 'c']));
        $this->assertNull($find($code, ['c']));
        $this->assertNull($find($code, ['last', 'a']));
        $this->assertSame([2, 1], $find("<?php return ['a' => 1, 'a' => 2];", ['a']), '같은 키는 뒤의 것');
        $this->assertNull($find("<?php return ['a' => 1] + ['b' => 2];", ['a']));
        $this->assertNull($find("<?php return merge(['a' => 1]);", ['a']));
        $this->assertNull($find("<?php if(X) return ['a' => 1];", ['a']));
        $this->assertNull($find("<?php if(X) { return ['a' => 1]; } return ['a' => 1];", ['a']));
    }

    /** 해시 값은 v6 의 Page_draft(빌더-213, tests/app/fixtures/page_draft/examples.json)와 같은 예제다 */
    public function testHashRule(): void
    {
        $method = ['access' => 'public', 'seo' => ['title' => '소개/About', 'description' => "\u{2028}"], 'sections' => [['id' => 'intro', 'width' => 'narrow']],
            'widgets' => [['id' => 'a5k1t9w', 'component' => 'block.text', 'section' => 'intro', 'settings' => ['title' => '가', 'level' => 'h1']]]];
        $this->assertSame('60202ebfd4975c047eab821c9f6c30850f4ebc659da53ff35e7b9d109ebc199a', Page_draft::hash($method));
        $this->assertSame('eec318cb6b4a93946e275eb72979c15234269b0f8099ea4c0abcd89d55492cb8', Page_draft::hash(['widgets' => [['component' => 'block.text']]]));

        $this->assertSame(Page_draft::hashValue(['b' => 1, 'a' => ['d' => 1, 'c' => []]]), Page_draft::hashValue(['a' => ['c' => [], 'd' => 1], 'b' => 1]), '키 순서는 보지 않는다');
        $this->assertNotSame(Page_draft::hashValue(['a' => [1, 2]]), Page_draft::hashValue(['a' => [2, 1]]), '목록의 순서는 본다');
        $this->assertNotSame(Page_draft::hashValue(['a' => 1]), Page_draft::hashValue(['a' => '1']), '숫자와 글자는 다르다');
    }

    public function testJson(): void
    {
        $exporter = (new ReflectionClass(Resource_exporter::class))->newInstanceWithoutConstructor();
        $doc = ['a' => ['가/나', "\u{2028}", 1.0, 1, '1', 0.1, null, false, []], 'b' => [2 => 'x', 1 => 'y'], 'c' => ['' => 1, '0' => 2]];
        $this->assertSame($doc, json_decode($exporter->toJson($doc), true));

        $screen = ['screen' => ['seo' => [], 'sections' => [], 'widgets' => [['id' => 'a', 'settings' => []]]]];
        $json = $exporter->toJson($screen);
        $this->assertSame($screen, json_decode($json, true));
        $this->assertSame('{"screen":{"seo":{},"sections":[],"widgets":[{"id":"a","settings":{}}]}}', json_encode(json_decode($json)));

        foreach (["\xFF", INF] as $value) {
            try {
                $exporter->toJson(['a' => $value]);
                $this->fail('JSON 으로 옮길 수 없는 값');
            } catch (JsonException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
