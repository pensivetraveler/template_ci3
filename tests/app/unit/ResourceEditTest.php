<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'libraries/Resource_converter.php';

/**
 * 파일에 적힌 값에서 바뀐 곳만 고치기 (빌더-219, Resource_converter::findEdits, docs/builder/resources.md 11장)
 */
class ResourceEditTest extends TestCase
{
    /** @return array [고친 코드, 사라지는 주석의 줄 번호] */
    private static function change(string $code, callable $change): array
    {
        $converter = new Resource_converter();
        $range = $converter->findReturnValue($code);
        $old = eval(substr($code, 5));
        $new = $change($old);
        $edits = $converter->findEdits($code, $range, $old, $new);
        $result = $converter->applyEdits($code, $edits);
        self::assertSame($new, eval(substr($result, 5)), $result);
        return [$result, array_merge(...array_map(function ($edit) { return array_column($edit['comments'], 'line'); }, $edits ?: [['comments' => []]]))];
    }

    private const CODE = <<<'PHP'
<?php
// 머리 주석
return [
    'a' => ['x' => 1, 'y' => 'b'],   // a 설명

    /* b 설명 */
    'b' => [
        'list' => [1, 2], // 목록
        'only' => true // 마지막
    ],
    'items' => [
        // 첫째
        ['id' => 'one', 'text' => '하나'],
        ['id' => 'two', 'text' => '둘'],   // 둘째
    ],
];

PHP;

    public function testOnlyTheChangedValueIsRewritten(): void
    {
        [$code, $comments] = self::change(self::CODE, function ($v) { $v['a']['y'] = "c'\\"; $v['items'][1]['text'] = '두 번째'; return $v; });
        $this->assertSame(strtr(self::CODE, ["'y' => 'b'" => "'y' => 'c\\'\\\\'", "'둘'" => "'두 번째'"]), $code);
        $this->assertSame([], $comments);
        $this->assertSame(self::CODE, self::change(self::CODE, function ($v) { return $v; })[0]);
    }

    public function testKeysAreAddedAndRemoved(): void
    {
        [$code] = self::change(self::CODE, function ($v) { $v['b']['new'] = ['k' => null]; $v['a'] = ['w' => 0] + $v['a'] + ['z' => 2]; return $v; });
        $this->assertSame(strtr(self::CODE, [
            "['x' => 1, 'y' => 'b']" => "['w' => 0, 'x' => 1, 'y' => 'b', 'z' => 2]",
            "'only' => true // 마지막\n" => "'only' => true, // 마지막\n        'new' => [\n            'k' => null,\n        ],\n",
        ]), $code);

        [$code, $comments] = self::change(self::CODE, function ($v) { unset($v['a']); return ['first' => 1] + $v; });
        $this->assertSame(strtr(self::CODE, ["    'a' => ['x' => 1, 'y' => 'b'],   // a 설명\n" => "    'first' => 1,\n"]), $code);
        $this->assertSame([4], $comments);
    }

    /** 다른 항목이 그 자리에 오면 안쪽을 고치지 않고 목록을 새로 적는다. 사라지는 주석을 알린다 */
    public function testListWithOtherItemsIsRewritten(): void
    {
        foreach (['array_reverse', function ($items) { return array_slice($items, 0, 1); }, function ($items) { return []; }] as $change) {
            [$code, $comments] = self::change(self::CODE, function ($v) use ($change) { $v['items'] = $change($v['items']); return $v; });
            $this->assertSame([12, 14], $comments);
            $this->assertStringStartsWith(strstr(self::CODE, "'items'", true), $code);
        }
    }

    /** 계산하는 값은 옆에 있어도 그대로 두고, 그 값 자체나 그것이 든 배열은 새로 적지 않는다 */
    public function testComputedValues(): void
    {
        $code = "<?php\nreturn ['a' => PHP_VERSION, 'b' => 1, 'c' => [strtoupper('x'), 2]];";
        $this->assertSame(strtr($code, ["'b' => 1" => "'b' => 2, 'd' => 3"]), self::change($code, function ($v) {
            return ['a' => $v['a'], 'b' => 2, 'd' => 3, 'c' => $v['c']];
        })[0]);

        foreach ([
            function ($v) { $v['a'] = 'x'; return $v; },
            function ($v) { $v['c'] = []; return $v; },
            function ($v) { return array_reverse($v); },
        ] as $change) {
            try {
                self::change($code, $change);
                $this->fail('계산하는 값을 새로 적었다');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('is computed in the file', $e->getMessage());
            }
        }
    }

    /** 적힌 값과 읽은 값이 다르면 읽은 값을 굳히지 않는다 */
    public function testValueChangedElsewhereIsNotWritten(): void
    {
        $converter = new Resource_converter();
        $code = "<?php\nreturn ['a' => [1]];";
        $this->expectExceptionMessage('changed by other code');
        $converter->findEdits($code, $converter->findReturnValue($code), ['a' => [1, 2]], ['a' => [3]]);
    }

    /** 값과 키가 문자열 밖으로 나가 코드가 되지 않는다 */
    public function testValuesStayData(): void
    {
        $converter = new Resource_converter();
        foreach (["'.exit(1).'", "\\", "\\'", "'", "?><?php exit(1);", "\n';exit(1);//", '${exit(1)}', '{$a}', "\r\n\t", '/* */ // #', '<<<A', "\u{2028}\u{202E}", ''] as $text) {
            $value = [$text => $text, 'list' => [[$text]]];
            $this->assertSame($value, eval('return '.$converter->literal($value).';'));
        }
        foreach (["a\0b", INF, NAN, PHP_INT_MIN, new stdClass, ["\0" => 1], [[INF]]] as $value) {
            try {
                $converter->literal($value);
                $this->fail('적을 수 없는 값: '.var_export($value, true));
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('cannot be written as plain PHP', $e->getMessage());
            }
        }
    }

    /** 여러 모양으로 적은 배열을 아무렇게나 바꿔도 결과는 언제나 바꾼 값이고, 주석은 남거나 알려진다 */
    public function testRandomChanges(): void
    {
        mt_srand(219);
        for($round = 0; $round < 1500; $round++) {
            $number = 0;
            $code = "<?php\nreturn ".self::randomCode(3, $number).";\n";
            $before = $number;
            [$result, $lost] = self::change($code, function ($value) { return self::randomChange($value); });
            $this->assertSame($before - count($lost), preg_match_all('~/\*c\*/|//c~', $result), $code.$result);
        }
    }

    private static function randomCode(int $depth, int &$comments): string
    {
        if($depth === 0 || mt_rand(0, 3) === 0) return ["1", "'a,]'", "\"b\\n\"", 'null', '-2.5', 'true', "<<<'T'\n]x\nT\n"][mt_rand(0, 6)];
        $isMultiLine = mt_rand(0, 1);
        $isList = mt_rand(0, 2) === 0;
        $count = mt_rand(0, 4);
        $code = '[';
        for($i = 0; $i < $count; $i++) {
            if($isMultiLine) $code .= "\n    ";
            if(mt_rand(0, 5) === 0) { $code .= '/*c*/ '; $comments++; }
            $code .= ($isList ? '' : ["'k{$i}' => ", "{$i}{$i} => ", "\"k{$i}\"=>"][mt_rand(0, 2)]).self::randomCode($depth - 1, $comments);
            if($i < $count - 1 || mt_rand(0, 1)) $code .= ', ';
            if($isMultiLine && mt_rand(0, 3) === 0) { $code .= '//c'; $comments++; if($i === $count - 1) $code .= "\n"; }
        }
        return $code.($isMultiLine ? "\n" : '').']';
    }

    private static function randomChange($value)
    {
        if(!is_array($value) || mt_rand(0, 9) === 0) return mt_rand(0, 2) ? $value : ['new', ['n' => 1], [], 7][mt_rand(0, 3)];
        $result = [];
        foreach ($value as $key => $item) {
            if(mt_rand(0, 7) === 0) continue;
            if(mt_rand(0, 7) === 0) $result['added'.count($result)] = ['x' => [1, "it's"]];
            $result[$key] = self::randomChange($item);
        }
        if(mt_rand(0, 7) === 0) $result = array_reverse($result, true);
        return mt_rand(0, 3) === 0 ? array_values($result) : $result;
    }
}
