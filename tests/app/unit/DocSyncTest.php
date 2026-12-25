<?php
use PHPUnit\Framework\TestCase;

require_once APPPATH.'libraries/Doc_sync.php';

/**
 * 문서의 표시 자리 찾기, 표 한 칸의 글자, 한 번에 바꾸기 (빌더-265, docs/builder/resources.md 15장)
 */
class DocSyncTest extends TestCase
{
    private static function problems(string $text): string
    {
        try {
            Doc_sync::findPlaces($text);
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }
        return '';
    }

    public function testPlacesAreByteRanges(): void
    {
        $text = "한글\xFF\r\n<!-- builder:menu admin -->\r\n옛 표\r\n<!-- /builder -->\r\n글\n<!-- builder:fields web/board -->\n<!-- /builder -->";
        $places = Doc_sync::findPlaces($text);
        $this->assertSame([[2, 'menu', 'admin', "\r\n", "옛 표\r\n"], [6, 'fields', 'web/board', "\n", '']], array_map(function (array $place) use ($text): array {
            return [$place['line'], $place['kind'], $place['target'], $place['eol'], substr($text, $place['start'], $place['length'])];
        }, $places));
        $this->assertSame([], Doc_sync::findPlaces(''));
    }

    /** 코드 블록과 글 가운데의 표시는 보기다 */
    public function testExamplesAreNotPlaces(): void
    {
        $place = "<!-- builder:menu admin -->\n<!-- /builder -->\n";
        $this->assertCount(1, Doc_sync::findPlaces("````markdown\n```\n{$place}````\n~~~\n<!-- builder:nope\n~~~\n`<!-- builder:nope x -->` 처럼 적는다\n```한 줄 코드```\n{$place}"));
    }

    public function testWrongMarksAreToldWithLines(): void
    {
        $open = '<!-- builder:menu admin -->';
        $close = '<!-- /builder -->';
        foreach ([
            "글\n{$close}\n" => '2번째 줄: 여는 표시가 없는',
            "글\n{$open}\n표\n" => '2번째 줄: 닫는 표시',
            "{$open}\n글\n{$open}\n{$close}\n" => '1번째 줄: 닫는 표시',
            "{$open}\n <!-- /builder -->\n{$close}\n" => '2번째 줄: 표시의 모양',
            "<!-- builder:menu  admin -->\n{$close}\n" => '1번째 줄: 표시의 모양',
            "<!--builder:menu admin-->\n{$close}\n" => '1번째 줄: 표시의 모양',
            "{$open} 글\n{$close}\n" => '1번째 줄: 표시의 모양',
            "<!-- builder:form admin/boards -->\n{$close}\n" => "1번째 줄: 모르는 종류 'form'",
            "<!-- builder:fields admin -->\n{$close}\n" => '1번째 줄: fields 의 대상',
            "<!-- builder:menu ../admin -->\n{$close}\n" => '1번째 줄: menu 의 대상',
            "<!-- builder:public web/boards -->\n{$close}\n" => '1번째 줄: public 의 대상',
        ] as $text => $message) $this->assertStringContainsString($message, self::problems($text), $text);

        $this->assertStringContainsString('3번째 줄', self::problems("{$close}\n\n<!-- builder:nope x -->\n{$close}\n"), '틀린 것을 모두 알린다');
    }

    public function testCellKeepsTheTable(): void
    {
        $this->assertSame('a b \\| c', Doc_sync::cell(" a\r\n\tb | c\n"));
        $this->assertSame('&lt;!-- /builder --&gt; &amp;amp;', Doc_sync::cell('<!-- /builder --> &amp;'));
        $this->assertSame('\\\\\\| \\*\\*x\\*\\* \\`y\\`', Doc_sync::cell('\\| **x** `y`'));
        $this->assertSame('board_id', Doc_sync::cell('board_id'));
        $this->assertSame('\\[안내](/help) \\_필수\\_ \\_\\_x\\_\\_ \\~\\~y\\~\\~', Doc_sync::cell('[안내](/help) _필수_ __x__ ~~y~~'), '링크·강조가 되지 않는다');
        $this->assertNotSame('', Doc_sync::cell("깨진 \xFF 글자"));
    }

    /** 읽은 뒤 바뀐 문서는 덮지 않고, 임시 파일도 남지 않는다 */
    public function testWriteReplacesTheWholeFileOrNothing(): void
    {
        $directory = sys_get_temp_dir().'/doc_sync_'.uniqid();
        mkdir($directory);
        $file = $directory.'/a.md';
        file_put_contents($file, '남이 고친 글');
        chmod($file, 0640);
        $sync = (new ReflectionClass(Doc_sync::class))->newInstanceWithoutConstructor();
        try {
            $sync->write(['file' => $file, 'before' => '처음 글', 'after' => '새 글']);
            $this->fail('덮어썼다');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('그 사이', $e->getMessage());
        }
        $this->assertSame([['.', '..', 'a.md'], '남이 고친 글'], [scandir($directory), file_get_contents($file)]);

        $sync->write(['file' => $file, 'before' => '남이 고친 글', 'after' => '새 글']);
        clearstatcache();
        $this->assertSame([['.', '..', 'a.md'], '새 글', 0640], [scandir($directory), file_get_contents($file), fileperms($file) & 0777]);
        unlink($file);
        rmdir($directory);
    }
}
